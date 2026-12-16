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
 * Observation cache: the latest reading per target and location.
 *
 * Each write replaces one row by primary key, so a reader killed mid-run
 * leaves every row either at its previous reading or at its new one.
 */
final class ObservationRepository {
	/**
	 * Create a new ObservationRepository instance.
	 *
	 * @param \PDO|false $connection Connection.
	 */
	public function __construct(private readonly \PDO|false $connection) {
	}

	/**
	 * Store.
	 *
	 * @param Observation $observation Observation.
	 * @return bool
	 */
	public function store(Observation $observation): bool {
		return (bool) db_execute_prepared('REPLACE INTO plugin_smokeping_observation
			(target_id, location, observed_at, ingested_at, expected_interval, pings, loss, median, file_present, revision)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
			[
				$observation->targetId->value, $observation->location, $observation->observedAt,
				$observation->ingestedAt, $observation->expectedInterval, $observation->pings,
				$observation->loss, $observation->median, (int) $observation->filePresent, $observation->revision,
			], true, $this->connection);
	}

	/**
	 * When each series of the poller was last read, so a run can start with
	 * the series that waited longest and an interrupted run resumes there.
	 *
	 * @return array<string, int> "targetId~location" => ingested_at
	 */
	public function ingestedAt(int $pollerId): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT o.target_id, o.location, o.ingested_at
			FROM plugin_smokeping_observation AS o
			INNER JOIN plugin_smokeping_target AS t ON t.id = o.target_id
			WHERE t.poller_id = ?', [$pollerId], true, $this->connection));

		$times = [];

		foreach ($rows as $row) {
			$times[Row::int($row, 'target_id') . '~' . Row::string($row, 'location')] = Row::int($row, 'ingested_at');
		}

		return $times;
	}

	/**
	 * @param list<int> $targetIds
	 * @return array<int, list<Observation>>
	 */
	public function forTargets(array $targetIds): array {
		$targetIds = array_values(array_filter(array_map('intval', $targetIds), fn (int $id) => $id > 0));

		if ($targetIds === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($targetIds), '?'));
		$rows = Row::rows(db_fetch_assoc_prepared("SELECT * FROM plugin_smokeping_observation WHERE target_id IN ($placeholders) ORDER BY target_id, location", $targetIds, true, $this->connection));

		$observations = [];

		foreach ($rows as $row) {
			$observation = Observation::fromRow($row);
			$observations[$observation->targetId->value][] = $observation;
		}

		return $observations;
	}

	/**
	 * One cache row with the time the target was first seen, for the summary
	 * script. A primary key lookup and a primary key join.
	 *
	 * @return array{observation: Observation, firstSeen: int}|null
	 */
	public function latest(int $targetId, string $location): ?array {
		$row = db_fetch_row_prepared('SELECT o.*, t.first_seen
			FROM plugin_smokeping_observation AS o
			INNER JOIN plugin_smokeping_target AS t ON t.id = o.target_id
			WHERE o.target_id = ? AND o.location = ?', [$targetId, $location], true, $this->connection);

		if (!is_array($row) || $row === []) {
			return null;
		}

		return ['observation' => Observation::fromRow($row), 'firstSeen' => Row::int($row, 'first_seen', 0, 0)];
	}

	/**
	 * Atomically remap and prune cached observation rows on a remote collector
	 * before replicated target rows replace plugin_smokeping_target. Prevents
	 * observations cached under an old target_id from being attributed to a
	 * different target path that reused the same numeric id.
	 *
	 * @param array<int, int> $remap   old target_id => new target_id for targets whose id changed
	 * @param list<int>       $dropIds IDs whose cached readings have no matching target identity
	 * @return bool true when reconciliation succeeded or the observation table is absent
	 */
	public function reconcileTargetIds(array $remap, array $dropIds): bool {
		if ($remap === [] && $dropIds === []) {
			return true;
		}

		$exists = (new Schema($this->connection))->tableExists('plugin_smokeping_observation');

		if ($exists !== true) {
			return $exists === false;
		}

		$sourceIds = array_values(array_unique(array_filter(array_map('intval', array_keys($remap)), static fn (int $id): bool => $id > 0)));
		$deleteIds = array_values(array_unique(array_filter(
			array_map('intval', array_merge($sourceIds, array_values($remap), $dropIds)),
			static fn (int $id): bool => $id > 0
		)));

		if ($deleteIds === []) {
			return true;
		}

		$started = false;

		try {
			// Cacti 1.2.31 checks the default connection's transaction state
			// before committing. Keep the collector's transaction on its PDO.
			$started = $this->connection === false ? db_begin_transaction(false) : $this->connection->beginTransaction();

			if (!$started) {
				throw new \RuntimeException('Failed to start remote observation reconciliation.');
			}

			$preserved = [];

			if ($sourceIds !== []) {
				$srcPlaceholders = implode(', ', array_fill(0, count($sourceIds), '?'));
				$raw             = db_fetch_assoc_prepared("SELECT * FROM plugin_smokeping_observation WHERE target_id IN ($srcPlaceholders) ORDER BY target_id, location", $sourceIds, true, $this->connection);

				if ($raw === false) {
					throw new \RuntimeException('Failed to read remote observations before target reconciliation.');
				}

				foreach (Row::rows($raw) as $row) {
					$oldId = Row::int($row, 'target_id');

					if (isset($remap[$oldId]) && $remap[$oldId] > 0) {
						$row['target_id'] = $remap[$oldId];
						$preserved[]      = $row;
					}
				}
			}

			$delPlaceholders = implode(', ', array_fill(0, count($deleteIds), '?'));
			$deleted         = db_execute_prepared("DELETE FROM plugin_smokeping_observation WHERE target_id IN ($delPlaceholders)", $deleteIds, true, $this->connection);

			if ($deleted === false) {
				throw new \RuntimeException('Failed to clear stale remote observations during target reconciliation.');
			}

			foreach ($preserved as $row) {
				$inserted = db_execute_prepared(
					'REPLACE INTO plugin_smokeping_observation
						(target_id, location, observed_at, ingested_at, expected_interval, pings, loss, median, file_present, revision)
					VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
					[
						Row::int($row, 'target_id'),
						Row::string($row, 'location'),
						Row::int($row, 'observed_at'),
						Row::int($row, 'ingested_at'),
						Row::int($row, 'expected_interval'),
						Row::int($row, 'pings'),
						Row::float($row, 'loss'),
						Row::float($row, 'median'),
						(int) Row::bool($row, 'file_present'),
						Row::string($row, 'revision'),
					],
					true,
					$this->connection
				);

				if ($inserted === false) {
					throw new \RuntimeException('Failed to write remapped remote observation during target reconciliation.');
				}
			}

			$committed = $this->connection === false ? db_commit_transaction(false) : $this->connection->commit();

			if (!$committed) {
				throw new \RuntimeException('Failed to commit remote observation reconciliation.');
			}
		} catch (\Throwable $e) {
			if ($started) {
				if ($this->connection === false) {
					db_rollback_transaction(false);
				} elseif ($this->connection->inTransaction()) {
					$this->connection->rollBack();
				}
			}

			Log::error('Remote observation reconciliation failed: ' . $e->getMessage());

			return false;
		}

		return true;
	}
}
