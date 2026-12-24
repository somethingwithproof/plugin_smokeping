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
 * The Cacti data sources and graphs the plugin created for targets.
 *
 * One row per smoke data source. A row is "active" while its data source is
 * the live one for a target and location, and "archived" when a re-link left
 * it pointing at a file that no longer belongs to the target.
 */
final class ObjectRepository {
	/** Graphs behind the template version (bound twice) and not failed at it, in the given states. */
	private const BEHIND_TEMPLATES = 'o.template_version < ? AND o.template_failed < ? AND o.local_graph_id > 0 AND o.state IN (?, ?, ?) AND gl.graph_template_id > 0';

	/** Active constant. */
	public const ACTIVE   = 'active';
	/** Archived constant. */
	public const ARCHIVED = 'archived';

	/**
	 * A polled summary data source. It has no SmokePing file, so the purge
	 * protection leaves it to Cacti.
	 */
	public const SUMMARY  = 'summary';

	/**
	 * Create a new ObjectRepository instance.
	 *
	 * @param \PDO|false $connection Connection.
	 */
	public function __construct(private readonly \PDO|false $connection) {
	}

	/**
	 * Devices that hold any data source of a target.
	 *
	 * @return list<int>
	 */
	public function hostsOf(int $targetId): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT DISTINCT host_id FROM plugin_smokeping_object WHERE target_id = ?', [$targetId], true, $this->connection));

		return array_map(static fn (array $row): int => Row::int($row, 'host_id'), $rows);
	}

	/**
	 * @return array{local_data_id: int, local_graph_id: int}|null
	 */
	public function active(int $targetId, string $location): ?array {
		$row = db_fetch_row_prepared('SELECT local_data_id, local_graph_id FROM plugin_smokeping_object WHERE target_id = ? AND location = ? AND state = ?', [$targetId, $location, self::ACTIVE], true, $this->connection);

		return is_array($row) && $row !== [] ? ['local_data_id' => Row::int($row, 'local_data_id'), 'local_graph_id' => Row::int($row, 'local_graph_id')] : null;
	}

	/**
	 * The archive that already keeps this file for a target.
	 *
	 * @param int $targetId Target id.
	 * @param string $location Location.
	 * @param string $rrdPath Rrd path.
	 *
	 * @return array{local_data_id: int, local_graph_id: int}|null
	 */
	public function archived(int $targetId, string $location, string $rrdPath): ?array {
		$row = db_fetch_row_prepared('SELECT local_data_id, local_graph_id FROM plugin_smokeping_object WHERE target_id = ? AND location = ? AND state = ? AND rrd_path = ?', [$targetId, $location, self::ARCHIVED, $rrdPath], true, $this->connection);

		return is_array($row) && $row !== [] ? ['local_data_id' => Row::int($row, 'local_data_id'), 'local_graph_id' => Row::int($row, 'local_graph_id')] : null;
	}

	/**
	 * Graphs for the visible page, keyed by target and observer. Prefer raw
	 * history, falling back to a summary when the user can only see that graph.
	 *
	 * @param list<int> $targetIds
	 * @return array<int, array<string, int>>
	 */
	public function visibleHistory(array $targetIds): array {
		if ($targetIds === []) {
			return [];
		}

		$slots = implode(', ', array_fill(0, count($targetIds), '?'));
		$rows = Row::rows(db_fetch_assoc_prepared("SELECT o.target_id, o.location, o.local_graph_id
			FROM plugin_smokeping_object AS o
			INNER JOIN plugin_smokeping_mapping AS m ON m.target_id=o.target_id AND m.host_id=o.host_id
			INNER JOIN graph_local AS gl ON gl.id=o.local_graph_id AND gl.host_id=m.host_id
			WHERE o.target_id IN ($slots) AND o.state IN (?, ?)
			ORDER BY o.state = ? DESC", array_merge($targetIds, [self::ACTIVE, self::SUMMARY, self::ACTIVE]), true, $this->connection));

		if ($rows === []) {
			return [];
		}

		$ids = array_map(static fn (array $row): int => Row::int($row, 'local_graph_id'), $rows);
		$allowed = array_flip(array_column(get_allowed_graphs('gl.id IN (' . implode(',', $ids) . ')'), 'local_graph_id'));
		$history = [];

		foreach ($rows as $row) {
			$id = Row::int($row, 'local_graph_id');
			if (isset($allowed[$id])) {
				$history[Row::int($row, 'target_id')][Row::string($row, 'location')] ??= $id;
			}
		}

		return $history;
	}

	/**
	 * Median data sources bound to the viewer's actual observer graphs on this target and host.
	 *
	 * @return array<string,array{local_graph_id:int,local_data_id:int,state:string}> Sources keyed by observer.
	 */
	public function visibleMedianSources(int $targetId, int $hostId): array {
		$allowed = $this->visibleHistory([$targetId])[$targetId] ?? [];
		if ($allowed === []) {
			return [];
		}
		$locations = array_flip((new TargetRepository($this->connection))->byId($targetId)?->locations() ?? []);
		// Match the graph item's median DS as well as the inventory record. A graph may
		// have been edited or reassigned since the plugin provisioned its data source.
		$sources = Row::rows(db_fetch_assoc_prepared('SELECT DISTINCT o.location, o.local_graph_id, o.local_data_id, o.state
			FROM plugin_smokeping_object AS o
			INNER JOIN plugin_smokeping_mapping AS m ON m.target_id=o.target_id AND m.host_id=o.host_id
			INNER JOIN graph_local AS gl ON gl.id=o.local_graph_id AND gl.host_id=m.host_id
			INNER JOIN graph_templates_item AS gi ON gi.local_graph_id=gl.id
			INNER JOIN data_template_rrd AS dtr ON dtr.id=gi.task_item_id AND dtr.local_data_id=o.local_data_id
			INNER JOIN data_local AS dl ON dl.id=dtr.local_data_id AND dl.host_id=m.host_id
			WHERE o.target_id=? AND m.host_id=? AND dtr.data_source_name=? AND o.state IN (?, ?)
			ORDER BY o.location', [$targetId, $hostId, 'median', self::ACTIVE, self::SUMMARY], true, $this->connection));

		$result = [];
		foreach ($sources as $source) {
			$location = Row::string($source, 'location');
			$id = Row::int($source, 'local_graph_id');
			if (isset($locations[$location]) && ($allowed[$location] ?? null) === $id) {
				$result[$location] = ['local_graph_id' => $id, 'local_data_id' => Row::int($source, 'local_data_id'), 'state' => Row::string($source, 'state')];
			}
		}
		return $result;
	}

	/**
	 * @return array{local_data_id: int, local_graph_id: int}|null
	 */
	public function summary(int $targetId, string $location): ?array {
		$row = db_fetch_row_prepared('SELECT local_data_id, local_graph_id FROM plugin_smokeping_object WHERE target_id = ? AND location = ? AND state = ?', [$targetId, $location, self::SUMMARY], true, $this->connection);

		return is_array($row) && $row !== [] ? ['local_data_id' => Row::int($row, 'local_data_id'), 'local_graph_id' => Row::int($row, 'local_graph_id')] : null;
	}

	/**
	 * The summary data sources of a target, one per location.
	 *
	 * @return list<array{location: string, local_data_id: int}>
	 */
	public function summariesOf(int $targetId): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT location, local_data_id FROM plugin_smokeping_object WHERE target_id = ? AND state = ? ORDER BY location', [$targetId, self::SUMMARY], true, $this->connection));

		return array_values(array_map(fn (array $row) => ['location' => Row::string($row, 'location'), 'local_data_id' => Row::int($row, 'local_data_id')], $rows));
	}

	/**
	 * Summary data sources of a target including host_id, for Thold threshold generation.
	 *
	 * @return list<array{local_data_id: int, host_id: int, location: string}>
	 */
	public function summaryDataSourcesForTarget(int $targetId): array {
		$rows = Row::rows(db_fetch_assoc_prepared(
			'SELECT local_data_id, host_id, location
			FROM plugin_smokeping_object
			WHERE target_id = ? AND state = ?
			ORDER BY location, local_data_id',
			[$targetId, self::SUMMARY],
			true,
			$this->connection
		));

		return array_values(array_map(static fn (array $row): array => [
			'local_data_id' => Row::int($row, 'local_data_id'),
			'host_id'       => Row::int($row, 'host_id'),
			'location'      => Row::string($row, 'location'),
		], $rows));
	}

	/**
	 * Raw object rows scoped to targets on $pollerId, for remote collector replication.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function forPollerRows(int $pollerId): array {
		return Row::rows(db_fetch_assoc_prepared(
			'SELECT o.*
			FROM plugin_smokeping_object AS o
			INNER JOIN plugin_smokeping_target AS t ON t.id = o.target_id
			WHERE t.poller_id = ?
			ORDER BY o.id',
			[$pollerId],
			true,
			$this->connection
		));
	}

	/**
	 * Every smoke graph, live or archived, with its file relative to rra_path
	 * and the limit the plugin last set on it.
	 *
	 * @return list<array{local_graph_id: int, rrd_path: string, sized_limit: string}>
	 */
	public function smokeGraphs(): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT local_graph_id, rrd_path, sized_limit FROM plugin_smokeping_object WHERE state IN (?, ?) AND local_graph_id > 0 ORDER BY local_graph_id', [self::ACTIVE, self::ARCHIVED], true, $this->connection));

		return self::graphRows($rows);
	}

	/**
	 * Smoke graphs of a poller's targets last sized at or before a time, the
	 * longest waiting first, at most $limit of them. A graph deleted in Cacti
	 * without its data source is left out, so it cannot hold a batch's places.
	 *
	 * @return list<array{local_graph_id: int, rrd_path: string, sized_limit: string}>
	 */
	public function smokeGraphsDue(int $pollerId, int $sizedBefore, int $limit): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT o.local_graph_id, o.rrd_path, o.sized_limit
			FROM plugin_smokeping_object AS o
			INNER JOIN plugin_smokeping_target AS t ON t.id = o.target_id
			INNER JOIN graph_templates_graph AS g ON g.local_graph_id = o.local_graph_id
			WHERE t.poller_id = ? AND o.state IN (?, ?) AND o.local_graph_id > 0 AND o.sized_at <= ?
			ORDER BY o.sized_at, o.local_graph_id
			LIMIT ' . max(0, $limit), [$pollerId, self::ACTIVE, self::ARCHIVED, $sizedBefore], true, $this->connection));

		return self::graphRows($rows);
	}

	/**
	 * Write each smoke graph's probe line, or one graph's: the graph item made
	 * from the template's probe line item gets its target's text (see
	 * ProbeDescription::line()). Importing the templates again resets the
	 * item to the template's text, and a target's probe can change, so the
	 * poller runs this every cycle; only items whose text differs are written.
	 *
	 * @return int the number of graph items written
	 */
	public function syncProbeLines(?int $localGraphId = null): int {
		$params = [ProbeDescription::PLACEHOLDER, self::ACTIVE, self::ARCHIVED];
		$where  = '';

		if ($localGraphId !== null) {
			$where    = ' AND o.local_graph_id = ?';
			$params[] = $localGraphId;
		}

		$rows = Row::rows(db_fetch_assoc_prepared('SELECT gi.id, gi.text_format, t.pings, t.step, t.probe, t.probe_desc
			FROM plugin_smokeping_object AS o
			INNER JOIN plugin_smokeping_target AS t ON t.id = o.target_id
			INNER JOIN graph_templates_item AS gi ON gi.local_graph_id = o.local_graph_id
			INNER JOIN graph_templates_item AS ti ON ti.id = gi.local_graph_template_item_id AND ti.local_graph_id = 0
			WHERE ti.graph_type_id = 1 AND ti.text_format = ? AND o.state IN (?, ?) AND o.local_graph_id > 0' . $where, $params, true, $this->connection));

		$written = 0;

		foreach ($rows as $row) {
			$text = ProbeDescription::line(Row::int($row, 'pings'), Row::string($row, 'probe_desc'), Row::string($row, 'probe'), Row::int($row, 'step'));

			if ($text === Row::string($row, 'text_format')) {
				continue;
			}

			if (db_execute_prepared('UPDATE graph_templates_item SET text_format = ? WHERE id = ?', [$text, Row::int($row, 'id')], true, $this->connection) !== false) {
				$written++;
			}
		}

		return $written;
	}

	/**
	 * Record a sizing of a graph: the limit the plugin set, or null to keep
	 * the recorded limit and only move the time.
	 */
	public function recordSizing(int $localGraphId, ?string $limit, int $now): bool {
		if ($limit === null) {
			return db_execute_prepared('UPDATE plugin_smokeping_object SET sized_at = ? WHERE local_graph_id = ?', [$now, $localGraphId], true, $this->connection) !== false;
		}

		return db_execute_prepared('UPDATE plugin_smokeping_object SET sized_limit = ?, sized_at = ? WHERE local_graph_id = ?', [$limit, $now, $localGraphId], true, $this->connection) !== false;
	}

	/**
	 * @param list<array<string, mixed>> $rows
	 *
	 * @return list<array{local_graph_id: int, rrd_path: string, sized_limit: string}>
	 */
	private static function graphRows(array $rows): array {
		return array_values(array_map(fn (array $row) => ['local_graph_id' => Row::int($row, 'local_graph_id'), 'rrd_path' => Row::string($row, 'rrd_path'), 'sized_limit' => Row::string($row, 'sized_limit')], $rows));
	}

	/**
	 * Add.
	 *
	 * @param int $targetId Target id.
	 * @param string $location Location.
	 * @param int $hostId Host id.
	 * @param int $localDataId Local data id.
	 * @param int $localGraphId Local graph id.
	 * @param string $rrdPath Rrd path.
	 * @param string $state State.
	 * @param int $now Now.
	 */
	public function add(int $targetId, string $location, int $hostId, int $localDataId, int $localGraphId, string $rrdPath, string $state, int $now): void {
		// A new graph has the items of the templates installed now, whichever
		// version that is; the setting is the installed one, not this code's.
		db_execute_prepared('INSERT INTO plugin_smokeping_object (target_id, location, host_id, local_data_id, local_graph_id, rrd_path, state, created_at, template_version)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, COALESCE((SELECT CAST(value AS UNSIGNED) FROM settings WHERE name = ?), 0))',
			[$targetId, $location, $hostId, $localDataId, $localGraphId, $rrdPath, $state, $now, TemplateInstaller::SETTING], true, $this->connection);
	}

	/**
	 * The plugin's graphs whose items follow templates older than $version,
	 * at most $limit of them, in id order from the first id above $after. A
	 * graph deleted in Cacti is left out.
	 *
	 * @return list<int> local graph ids
	 */
	public function graphsBehindTemplates(int $version, int $limit, int $after = 0): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT o.local_graph_id
			FROM plugin_smokeping_object AS o
			INNER JOIN graph_local AS gl ON gl.id = o.local_graph_id
			WHERE ' . self::BEHIND_TEMPLATES . ' AND o.local_graph_id > ?
			ORDER BY o.local_graph_id
			LIMIT ' . max(0, $limit), [$version, $version, self::ACTIVE, self::ARCHIVED, self::SUMMARY, $after], true, $this->connection));

		return array_map(fn (array $row) => Row::int($row, 'local_graph_id'), $rows);
	}

	/**
	 * Smoke graphs, live or archived, made from one of the given graph
	 * templates, in graph order after $after, leaving out graphs whose last
	 * template change failed (recordTemplateFailure()).
	 *
	 * @param list<int> $templateIds
	 * @return list<array{local_graph_id: int, graph_template_id: int}>
	 */
	public function graphsOnTemplates(array $templateIds, int $limit, int $after = 0): array {
		if ($templateIds === []) {
			return [];
		}

		$rows = Row::rows(db_fetch_assoc_prepared('SELECT o.local_graph_id, gl.graph_template_id
			FROM plugin_smokeping_object AS o
			INNER JOIN graph_local AS gl ON gl.id = o.local_graph_id
			WHERE gl.graph_template_id IN (' . implode(', ', array_fill(0, count($templateIds), '?')) . ')
				AND o.state IN (?, ?) AND o.template_failed = 0 AND o.local_graph_id > ?
			ORDER BY o.local_graph_id
			LIMIT ' . max(0, $limit), array_merge($templateIds, [self::ACTIVE, self::ARCHIVED, $after]), true, $this->connection));

		return array_map(fn (array $row) => ['local_graph_id' => Row::int($row, 'local_graph_id'), 'graph_template_id' => Row::int($row, 'graph_template_id')], $rows);
	}

	/**
	 * Record template version.
	 *
	 * @param int $localGraphId Local graph id.
	 * @param int $version Version.
	 * @return bool
	 */
	public function recordTemplateVersion(int $localGraphId, int $version): bool {
		return db_execute_prepared('UPDATE plugin_smokeping_object SET template_version = ?, template_failed = 0 WHERE local_graph_id = ?', [$version, $localGraphId], true, $this->connection) !== false;
	}

	/**
	 * Mark a graph whose upgrade to $version failed. It keeps its version, so
	 * it is still behind, but the poller passes over it until upgrade-graphs
	 * clears the mark or a newer template version arrives.
	 */
	public function recordTemplateFailure(int $localGraphId, int $version): bool {
		return db_execute_prepared('UPDATE plugin_smokeping_object SET template_failed = ? WHERE local_graph_id = ?', [$version, $localGraphId], true, $this->connection) !== false;
	}

	/**
	 * Make the graphs whose upgrade failed eligible again; returns how many.
	 */
	public function clearTemplateFailures(): int {
		if (db_execute_prepared('UPDATE plugin_smokeping_object SET template_failed = 0 WHERE template_failed > 0', [], true, $this->connection) === false) {
			return 0;
		}

		return (int) db_affected_rows($this->connection);
	}

	/**
	 * Host of.
	 *
	 * @param int $localDataId Local data id.
	 * @return int
	 */
	public function hostOf(int $localDataId): int {
		return (int) db_fetch_cell_prepared('SELECT host_id FROM plugin_smokeping_object WHERE local_data_id = ?', [$localDataId], '', true, $this->connection);
	}

	/**
	 * Repoint.
	 *
	 * @param int $localDataId Local data id.
	 * @param int $targetId Target id.
	 * @param string $rrdPath Rrd path.
	 *
	 * @return bool Whether the database accepted the change.
	 */
	public function repoint(int $localDataId, int $targetId, string $rrdPath): bool {
		return db_execute_prepared('UPDATE plugin_smokeping_object SET target_id = ?, rrd_path = ? WHERE local_data_id = ?', [$targetId, $rrdPath, $localDataId], true, $this->connection) !== false;
	}

	/**
	 * Which of these data sources the plugin owns.
	 *
	 * @param list<int> $localDataIds
	 * @return list<int>
	 */
	public function owned(array $localDataIds): array {
		$localDataIds = array_values(array_filter(array_map('intval', $localDataIds), fn (int $id) => $id > 0));

		if ($localDataIds === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($localDataIds), '?'));
		$rows         = Row::rows(db_fetch_assoc_prepared("SELECT local_data_id FROM plugin_smokeping_object WHERE local_data_id IN ($placeholders) AND state <> ?", array_merge($localDataIds, [self::SUMMARY]), true, $this->connection));

		return array_values(array_map(fn (array $row) => Row::int($row, 'local_data_id'), $rows));
	}

	/**
	 * @param list<int> $localDataIds
	 */
	public function forget(array $localDataIds): void {
		$localDataIds = array_values(array_filter(array_map('intval', $localDataIds), fn (int $id) => $id > 0));

		if ($localDataIds === []) {
			return;
		}

		$placeholders = implode(', ', array_fill(0, count($localDataIds), '?'));

		db_execute_prepared("DELETE FROM plugin_smokeping_object WHERE local_data_id IN ($placeholders)", $localDataIds, true, $this->connection);
	}

	/**
	 * Map a target to a device. An existing mapping is never replaced: a
	 * target belongs to one device until it is unmapped.
	 *
	 * @return bool true when the target is now mapped to this device
	 */
	public function mapTarget(int $targetId, int $hostId, int $userId, int $now): bool {
		db_execute_prepared('INSERT IGNORE INTO plugin_smokeping_mapping (target_id, host_id, mapped_by, mapped_at) VALUES (?, ?, ?, ?)', [$targetId, $hostId, $userId, $now], true, $this->connection);

		return (int) db_fetch_cell_prepared('SELECT host_id FROM plugin_smokeping_mapping WHERE target_id = ?', [$targetId], '', true, $this->connection) === $hostId;
	}

	/**
	 * @param list<int> $hostIds
	 */
	public function unmapDevices(array $hostIds): void {
		$hostIds = array_values(array_filter(array_map('intval', $hostIds), fn (int $id) => $id > 0));

		if ($hostIds === []) {
			return;
		}

		$placeholders = implode(', ', array_fill(0, count($hostIds), '?'));

		db_execute_prepared("DELETE FROM plugin_smokeping_mapping WHERE host_id IN ($placeholders)", $hostIds, true, $this->connection);
	}

	/**
	 * Data sources of the plugin on these devices.
	 *
	 * @param list<int> $hostIds
	 * @return list<int>
	 */
	public function ownedOnDevices(array $hostIds): array {
		$hostIds = array_values(array_filter(array_map('intval', $hostIds), fn (int $id) => $id > 0));

		if ($hostIds === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($hostIds), '?'));
		$rows         = Row::rows(db_fetch_assoc_prepared("SELECT local_data_id FROM plugin_smokeping_object WHERE host_id IN ($placeholders) AND state <> ?", array_merge($hostIds, [self::SUMMARY]), true, $this->connection));

		return array_values(array_map(fn (array $row) => Row::int($row, 'local_data_id'), $rows));
	}
}
