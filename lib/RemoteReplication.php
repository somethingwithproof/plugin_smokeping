<?php
/*
 * SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * This file is part of plugin_smokeping, a plugin for Cacti.
 * https://github.com/somethingwithproof/plugin_smokeping
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option)
 * any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

namespace Somethingwithproof\Smokeping;

/**
 * Poller-scoped replication of SmokePing configuration tables to Cacti remote
 * data collectors through the replicate_out hook.
 *
 * Only configuration rows belonging to the target remote poller are replicated
 * (plugin_smokeping_target, plugin_smokeping_mapping, plugin_smokeping_object,
 * plugin_smokeping_relink). Local-mode poller 1 is never overwritten, and the
 * collector's own observation cache and health rows stay local to the collector.
 */
final class RemoteReplication {
	/**
	 * Create a new RemoteReplication instance.
	 *
	 * @param TargetRepository $targets Targets.
	 * @param ObjectRepository $objects Objects.
	 */
	public function __construct(
		private readonly TargetRepository $targets,
		private readonly ObjectRepository $objects,
	) {
	}

	/**
	 * Build poller-scoped table payloads for replication to $remotePollerId.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	public function payloadForPoller(int $remotePollerId): array {
		if ($remotePollerId <= 1) {
			return [];
		}

		return [
			'plugin_smokeping_target'  => $this->targets->forPollerRows($remotePollerId),
			'plugin_smokeping_mapping' => $this->targets->mappingsForPollerRows($remotePollerId),
			'plugin_smokeping_object'  => $this->objects->forPollerRows($remotePollerId),
			'plugin_smokeping_relink'  => $this->targets->relinkForPollerRows($remotePollerId),
		];
	}

	/**
	 * Compute how existing remote target IDs map onto incoming replicated
	 * target rows by logical identity (poller_id, path).
	 *
	 * @param array<int, array{poller_id: int, path: string}> $remoteIdentities
	 * @param list<array<string, mixed>>                      $incomingTargets
	 * @return array{remap: array<int, int>, drop: list<int>}
	 */
	public static function planTargetReconciliation(array $remoteIdentities, array $incomingTargets): array {
		$incomingById  = [];
		$incomingByKey = [];

		foreach ($incomingTargets as $row) {
			$id       = Row::int($row, 'id');
			$pollerId = Row::int($row, 'poller_id');
			$path     = Row::string($row, 'path');

			if ($id <= 0 || $path === '') {
				continue;
			}

			$key                 = $pollerId . "\0" . $path;
			$incomingById[$id]   = $key;
			$incomingByKey[$key] = $id;
		}

		$remap = [];
		$drop  = [];

		foreach ($remoteIdentities as $remoteId => $identity) {
			$key = $identity['poller_id'] . "\0" . $identity['path'];

			if (isset($incomingById[$remoteId]) && $incomingById[$remoteId] === $key) {
				continue;
			}

			if (isset($incomingByKey[$key])) {
				$remap[$remoteId] = $incomingByKey[$key];
			} else {
				$drop[] = $remoteId;
			}
		}

		// An empty sync can leave cached readings without a target row. Only
		// a known identity or a remap can establish who owns those readings.
		$unknownIds = array_diff_key($incomingById, $remoteIdentities, array_flip($remap));

		return ['remap' => $remap, 'drop' => array_merge($drop, array_keys($unknownIds))];
	}

	/**
	 * Execute the replicate_out hook payload using the supplied table replicator
	 * callable (defaults to Cacti's replicate_out_table()).
	 *
	 * Before replacing plugin_smokeping_target on a remote collector, target
	 * identities (poller_id, path) are reconciled against the remote collector's
	 * existing rows so cached observations keyed by target_id are remapped or
	 * pruned rather than silently attributed to a different target.
	 *
	 * @param array<string, mixed>                                                       $data
	 * @param (\Closure(mixed, array<int, array<string, mixed>>, string, int): void)|null $replicator
	 * @param TargetRepository|null                                                      $remoteTargets
	 * @param ObservationRepository|null                                                 $remoteObservations
	 * @return array<string, mixed>
	 */
	public function handle(
		array $data,
		?\Closure $replicator = null,
		?TargetRepository $remoteTargets = null,
		?ObservationRepository $remoteObservations = null,
	): array {
		$pollerId = isset($data['remote_poller_id']) && is_numeric($data['remote_poller_id'])
			? (int) $data['remote_poller_id']
			: (isset($data['poller_id']) && is_numeric($data['poller_id']) ? (int) $data['poller_id'] : 0);
		$rcnnId = $data['rcnn_id'] ?? false;
		$class  = isset($data['class']) && is_string($data['class']) ? $data['class'] : 'all';

		if ($pollerId <= 1 || $rcnnId === false || ($class !== 'all' && $class !== 'plugins')) {
			return $data;
		}

		$payload = $this->payloadForPoller($pollerId);

		if ($remoteTargets === null && $rcnnId instanceof \PDO) {
			$remoteTargets = new TargetRepository($rcnnId);
		}

		if ($remoteObservations === null && $rcnnId instanceof \PDO) {
			$remoteObservations = new ObservationRepository($rcnnId);
		}

		$incomingTargets = $payload['plugin_smokeping_target'] ?? [];

		if ($incomingTargets !== [] && $remoteTargets !== null) {
			$remoteIdentities = $remoteTargets->identityMap();

			if ($remoteIdentities === null) {
				Log::error(sprintf('Refusing remote replication for poller %d: could not read existing remote target identities.', $pollerId));

				return $data;
			}

			$plan = self::planTargetReconciliation($remoteIdentities, $incomingTargets);

			if ($plan['remap'] !== [] || $plan['drop'] !== []) {
				if ($remoteObservations === null || !$remoteObservations->reconcileTargetIds($plan['remap'], $plan['drop'])) {
					Log::error(sprintf('Refusing remote replication for poller %d: could not reconcile conflicting remote target identities.', $pollerId));

					return $data;
				}
			}
		}

		foreach ($payload as $table => $rows) {
			if ($replicator !== null) {
				$replicator($rcnnId, $rows, $table, $pollerId);
			} elseif (is_object($rcnnId) && function_exists('replicate_out_table')) {
				replicate_out_table($rcnnId, $rows, $table, $pollerId);
			}
		}

		return $data;
	}
}
