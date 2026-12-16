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
 * Target, mapping, and re-link records.
 *
 * Every query takes the connection passed to the constructor. On a remote
 * data collector, CLI code uses the collector's local database by default and
 * web code the main one, so the caller decides which connection applies;
 * false means Cacti's default for the current process.
 */
final class TargetRepository {
	/**
	 * Create a new TargetRepository instance.
	 *
	 * @param \PDO|false $connection Connection.
	 */
	public function __construct(private readonly \PDO|false $connection) {
	}

	/**
	 * @return list<Target>
	 */
	public function forPoller(int $pollerId): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT * FROM plugin_smokeping_target WHERE poller_id = ? ORDER BY path', [$pollerId], true, $this->connection));

		return $this->targets($rows);
	}

	/**
	 * Filtered, paginated targets for the inventory page, applying device
	 * visibility before counting so totals never leak hidden devices.
	 *
	 * @param list<int> $allowedHostIds devices the user is allowed to view
	 * @return array{targets: list<Target>, total: int, probes: list<string>}
	 */
	public function filteredForPoller(int $pollerId, TargetFilter $filter, array $allowedHostIds): array {
		$allowedHostIds = array_values(array_unique(array_filter(array_map('intval', $allowedHostIds), static fn (int $id): bool => $id > 0)));

		$visibilitySql = 'm.host_id IS NULL';
		$visParams     = [];

		if ($allowedHostIds !== []) {
			$ph            = implode(', ', array_fill(0, count($allowedHostIds), '?'));
			$visibilitySql = "(m.host_id IS NULL OR m.host_id IN ($ph))";
			$visParams     = $allowedHostIds;
		}

		$probeRows = Row::rows(db_fetch_assoc_prepared(
			"SELECT DISTINCT t.probe
			FROM plugin_smokeping_target AS t
			LEFT JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
			WHERE t.poller_id = ? AND t.probe <> '' AND $visibilitySql
			ORDER BY t.probe",
			array_merge([$pollerId], $visParams),
			true,
			$this->connection
		));
		$probes = array_values(array_map(static fn (array $row): string => Row::string($row, 'probe'), $probeRows));

		if ($filter->mapping === 'mapped' && $allowedHostIds === []) {
			return ['targets' => [], 'total' => 0, 'probes' => $probes];
		}

		$where  = ['t.poller_id = ?', $visibilitySql];
		$params = array_merge([$pollerId], $visParams);

		if ($filter->search !== '') {
			$escaped = '%' . strtr(strtolower($filter->search), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
			$where[] = "(LOWER(t.path) LIKE ? ESCAPE '!' OR LOWER(t.title) LIKE ? ESCAPE '!' OR LOWER(t.menu) LIKE ? ESCAPE '!' OR LOWER(t.host) LIKE ? ESCAPE '!')";
			$params  = array_merge($params, [$escaped, $escaped, $escaped, $escaped]);
		}

		if ($filter->probe !== '') {
			$where[]  = 't.probe = ?';
			$params[] = $filter->probe;
		}

		if ($filter->presence === 'present') {
			$where[] = 't.present = 1';
		} elseif ($filter->presence === 'gone') {
			$where[] = 't.present = 0';
		}

		if ($filter->mapping === 'mapped') {
			$where[] = 'm.host_id IS NOT NULL';
		} elseif ($filter->mapping === 'unmapped') {
			$where[] = 'm.host_id IS NULL';
		}

		$whereSql = implode(' AND ', $where);
		$total    = (int) db_fetch_cell_prepared(
			"SELECT COUNT(*)
			FROM plugin_smokeping_target AS t
			LEFT JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
			WHERE $whereSql",
			$params,
			'',
			true,
			$this->connection
		);

		$limitSql = '';

		if ($filter->rows > 0) {
			$limit    = $filter->rows;
			$offset   = $filter->offset();
			$limitSql = "\n\t\t\tLIMIT $limit OFFSET $offset";
		}

		$rows = Row::rows(db_fetch_assoc_prepared(
			"SELECT t.*
			FROM plugin_smokeping_target AS t
			LEFT JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
			WHERE $whereSql
			ORDER BY t.path$limitSql",
			$params,
			true,
			$this->connection
		));

		return [
			'targets' => $this->targets($rows),
			'total'   => $total,
			'probes'  => $probes,
		];
	}

	/**
	 * Raw target rows for a single poller, for remote collector replication.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function forPollerRows(int $pollerId): array {
		return Row::rows(db_fetch_assoc_prepared('SELECT * FROM plugin_smokeping_target WHERE poller_id = ? ORDER BY id', [$pollerId], true, $this->connection));
	}

	/**
	 * Raw mapping rows scoped to targets owned by $pollerId, for remote replication.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function mappingsForPollerRows(int $pollerId): array {
		return Row::rows(db_fetch_assoc_prepared(
			'SELECT m.*
			FROM plugin_smokeping_mapping AS m
			INNER JOIN plugin_smokeping_target AS t ON t.id = m.target_id
			WHERE t.poller_id = ?
			ORDER BY m.target_id',
			[$pollerId],
			true,
			$this->connection
		));
	}

	/**
	 * Raw re-link proposal rows scoped to $pollerId, for remote replication.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function relinkForPollerRows(int $pollerId): array {
		return Row::rows(db_fetch_assoc_prepared(
			'SELECT r.*
			FROM plugin_smokeping_relink AS r
			INNER JOIN plugin_smokeping_target AS o ON o.id = r.old_target_id
			WHERE o.poller_id = ?
			ORDER BY r.id',
			[$pollerId],
			true,
			$this->connection
		));
	}

	/**
	 * Find.
	 *
	 * @param int $pollerId Poller id.
	 * @param string $path Path.
	 * @return Target|null
	 */
	public function find(int $pollerId, string $path): ?Target {
		$row = db_fetch_row_prepared('SELECT * FROM plugin_smokeping_target WHERE poller_id = ? AND path = ?', [$pollerId, $path], true, $this->connection);

		return is_array($row) && $row !== [] ? Target::fromRow($row) : null;
	}

	/**
	 * By id.
	 *
	 * @param int $id Id.
	 * @return Target|null
	 */
	public function byId(int $id): ?Target {
		$row = db_fetch_row_prepared('SELECT * FROM plugin_smokeping_target WHERE id = ?', [$id], true, $this->connection);

		return is_array($row) && $row !== [] ? Target::fromRow($row) : null;
	}

	/**
	 * Present, unmapped targets whose SmokePing host equals one of these
	 * device host names, compared without regard to case. One query serves a
	 * whole bulk action.
	 *
	 * @param list<string> $hostnames
	 * @return array<string, list<Target>> lower case host name => targets
	 */
	public function unmappedByHost(int $pollerId, array $hostnames): array {
		$hostnames = array_values(array_unique(array_filter(array_map(fn (string $h) => strtolower(trim($h)), $hostnames), fn (string $h) => $h !== '')));

		if ($hostnames === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($hostnames), '?'));

		$rows = Row::rows(db_fetch_assoc_prepared("SELECT t.* FROM plugin_smokeping_target AS t
			LEFT JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
			WHERE t.poller_id = ? AND t.present = 1 AND m.target_id IS NULL AND LOWER(t.host) IN ($placeholders)
			ORDER BY t.path", array_merge([$pollerId], $hostnames), true, $this->connection));

		$found = [];

		foreach ($this->targets($rows) as $target) {
			$found[strtolower($target->host)][] = $target;
		}

		return $found;
	}

	/**
	 * Whether any present target is mapped to the device.
	 */
	public function deviceHasTargets(int $hostId): bool {
		return (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_smokeping_mapping WHERE host_id = ?', [$hostId], '', true, $this->connection) > 0;
	}

	/**
	 * Mapped host.
	 *
	 * @param int $targetId Target id.
	 * @return int
	 */
	public function mappedHost(int $targetId): int {
		return (int) db_fetch_cell_prepared('SELECT host_id FROM plugin_smokeping_mapping WHERE target_id = ?', [$targetId], '', true, $this->connection);
	}

	/**
	 * Unmap.
	 *
	 * @param int $targetId Target id.
	 */
	public function unmap(int $targetId): void {
		db_execute_prepared('DELETE FROM plugin_smokeping_mapping WHERE target_id = ?', [$targetId], true, $this->connection);
	}

	/**
	 * @return array{old: Target, new: Target}|null the targets of an open proposal
	 */
	public function openProposal(int $id): ?array {
		$row = db_fetch_row_prepared("SELECT old_target_id, new_target_id FROM plugin_smokeping_relink WHERE id = ? AND status = 'proposed'", [$id], true, $this->connection);

		if (!is_array($row) || $row === []) {
			return null;
		}

		$old = $this->byId(Row::int($row, 'old_target_id'));
		$new = $this->byId(Row::int($row, 'new_target_id'));

		return $old === null || $new === null ? null : ['old' => $old, 'new' => $new];
	}

	/**
	 * Decide proposal.
	 *
	 * @param int $id Id.
	 * @param string $status Status.
	 * @param int $userId User id.
	 * @param int $now Now.
	 */
	public function decideProposal(int $id, string $status, int $userId, int $now): void {
		db_execute_prepared("UPDATE plugin_smokeping_relink SET status = ?, decided_at = ?, decided_by = ? WHERE id = ? AND status = 'proposed'", [$status, $now, $userId, $id], true, $this->connection);
	}

	/**
	 * Targets the reader should read: present in the last inventory and enabled.
	 *
	 * @return list<Target>
	 */
	public function readable(int $pollerId): array {
		$rows = Row::rows(db_fetch_assoc_prepared("SELECT * FROM plugin_smokeping_target WHERE poller_id = ? AND present = 1 AND admin_state = 'enabled' ORDER BY id", [$pollerId], true, $this->connection));

		return $this->targets($rows);
	}

	/**
	 * All targets present in the last inventory for a poller, regardless of
	 * administrative state. Used for RRD file ownership checks so disabled
	 * targets' existing RRD files are not reported as orphans.
	 *
	 * @return list<Target>
	 */
	public function presentForPoller(int $pollerId): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT * FROM plugin_smokeping_target WHERE poller_id = ? AND present = 1 ORDER BY id', [$pollerId], true, $this->connection));

		return $this->targets($rows);
	}

	/**
	 * Map of stored target id => (poller_id, path) on this connection, used to
	 * verify target identity before remote replication replaces target rows.
	 * Returns an empty array when the target table does not exist yet, or null
	 * when the lookup query fails.
	 *
	 * @return array<int, array{poller_id: int, path: string}>|null
	 */
	public function identityMap(): ?array {
		$exists = (new Schema($this->connection))->tableExists('plugin_smokeping_target');

		if ($exists !== true) {
			return $exists === false ? [] : null;
		}

		$raw = db_fetch_assoc_prepared('SELECT id, poller_id, path FROM plugin_smokeping_target', [], true, $this->connection);

		if ($raw === false) {
			return null;
		}

		$map = [];

		foreach (Row::rows($raw) as $row) {
			$id = Row::int($row, 'id');

			if ($id > 0) {
				$map[$id] = [
					'poller_id' => Row::int($row, 'poller_id'),
					'path'      => Row::string($row, 'path'),
				];
			}
		}

		return $map;
	}

	/**
	 * Mapped targets on the given devices. Unmapped targets are never returned
	 * here, which keeps them out of every non-administrative view.
	 *
	 * @param list<int> $hostIds
	 * @return list<array{target: Target, host_id: int}>
	 */
	public function mappedTo(array $hostIds): array {
		$hostIds = array_values(array_unique(array_filter(array_map('intval', $hostIds), fn (int $id) => $id > 0)));

		if ($hostIds === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($hostIds), '?'));

		$rows = Row::rows(db_fetch_assoc_prepared("SELECT t.*, m.host_id AS mapped_host_id
			FROM plugin_smokeping_target AS t
			INNER JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
			WHERE m.host_id IN ($placeholders)
			ORDER BY t.path", $hostIds, true, $this->connection));

		$mapped = [];

		foreach ($rows as $row) {
			$mapped[] = ['target' => Target::fromRow($row), 'host_id' => Row::int($row, 'mapped_host_id')];
		}

		return $mapped;
	}

	/**
	 * @return array<int, int> target id => host id
	 */
	public function mappings(): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT target_id, host_id FROM plugin_smokeping_mapping', [], true, $this->connection));

		$mappings = [];

		foreach ($rows as $row) {
			$mappings[Row::int($row, 'target_id')] = Row::int($row, 'host_id');
		}

		return $mappings;
	}

	/**
	 * @return list<array{id: int, old_id: int, old_path: string, new_path: string, host: string, probe: string, proposed_at: int}>
	 */
	public function openRelinkProposals(): array {
		$rows = Row::rows(db_fetch_assoc_prepared("SELECT r.id, r.old_target_id, o.path AS old_path, n.path AS new_path, n.host, n.probe, r.proposed_at
			FROM plugin_smokeping_relink AS r
			INNER JOIN plugin_smokeping_target AS o ON o.id = r.old_target_id
			INNER JOIN plugin_smokeping_target AS n ON n.id = r.new_target_id
			WHERE r.status = 'proposed'
			ORDER BY r.proposed_at, r.id", [], true, $this->connection));

		$proposals = [];

		foreach ($rows as $row) {
			$proposals[] = [
				'id'          => Row::int($row, 'id'),
				'old_id'      => Row::int($row, 'old_target_id'),
				'old_path'    => Row::string($row, 'old_path'),
				'new_path'    => Row::string($row, 'new_path'),
				'host'        => Row::string($row, 'host'),
				'probe'       => Row::string($row, 'probe'),
				'proposed_at' => Row::int($row, 'proposed_at'),
			];
		}

		return $proposals;
	}

	/**
	 * Apply an import plan in one transaction, so a failed or interrupted
	 * import leaves the previous inventory intact. Mappings are never touched:
	 * re-linking always waits for an operator.
	 */
	public function applyImport(ImportPlan $plan, int $pollerId, int $now): bool {
		db_begin_transaction($this->connection);

		try {
			// Every target still in the inventory was seen now, changed or not.
			$this->execute('UPDATE plugin_smokeping_target SET last_seen = ? WHERE poller_id = ? AND present = 1', [$now, $pollerId]);

			foreach ($plan->added as $target) {
				$this->insert($target, $now);
			}

			foreach ($plan->changed as $target) {
				$this->update($target, $now);
			}

			foreach ($plan->disappeared as $target) {
				$this->execute('UPDATE plugin_smokeping_target SET present = 0 WHERE id = ?', [$target->id?->value]);
			}

			foreach ($plan->proposals as $proposal) {
				$newId = db_fetch_cell_prepared('SELECT id FROM plugin_smokeping_target WHERE poller_id = ? AND path = ?', [$pollerId, $proposal['new_path']], '', true, $this->connection);

				if (!is_numeric($newId)) {
					throw new \RuntimeException(sprintf('New target %s was not stored', $proposal['new_path']));
				}

				$this->execute("INSERT IGNORE INTO plugin_smokeping_relink
					(old_target_id, new_target_id, status, proposed_at)
					VALUES (?, ?, 'proposed', ?)", [$proposal['old_id'], (int) $newId, $now]);
			}

			db_commit_transaction($this->connection);
		} catch (\Throwable $e) {
			db_rollback_transaction($this->connection);

			Log::error('Inventory import rolled back: ' . $e->getMessage());

			return false;
		}

		return true;
	}

	/**
	 * Insert.
	 *
	 * @param Target $target Target.
	 * @param int $now Now.
	 */
	private function insert(Target $target, int $now): void {
		$this->execute('INSERT INTO plugin_smokeping_target
			(poller_id, path, host, probe, probe_desc, alerts, menu, title, slaves, nomasterpoll, step, pings, mode, admin_state, present, first_seen, last_seen)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
			[
				$target->pollerId, $target->path->value, $target->host, $target->probe, $target->probeDesc, $target->alerts, $target->menu, $target->title,
				implode(' ', $target->slaves), (int) $target->noMasterPoll, $target->step, $target->pings,
				$target->mode->value, $target->adminState->value, $now, $now,
			]);
	}

	/**
	 * Update.
	 *
	 * @param Target $target Target.
	 * @param int $now Now.
	 */
	private function update(Target $target, int $now): void {
		$this->execute('UPDATE plugin_smokeping_target
			SET host = ?, probe = ?, probe_desc = ?, alerts = ?, menu = ?, title = ?, slaves = ?, nomasterpoll = ?, step = ?, pings = ?, present = 1, last_seen = ?
			WHERE id = ?',
			[
				$target->host, $target->probe, $target->probeDesc, $target->alerts, $target->menu, $target->title, implode(' ', $target->slaves),
				(int) $target->noMasterPoll, $target->step, $target->pings, $now, $target->id?->value,
			]);
	}

	/**
	 * Cacti's db helpers log and return false instead of throwing; turn that
	 * into an exception so a transaction rolls back on the first failure.
	 *
	 * @param list<mixed> $params
	 */
	private function execute(string $sql, array $params): void {
		if (!db_execute_prepared($sql, $params, true, $this->connection)) {
			throw new \RuntimeException('Query failed: ' . strtok($sql, "\n"));
		}
	}

	/**
	 * @param list<array<array-key, mixed>> $rows
	 * @return list<Target>
	 */
	private function targets(array $rows): array {
		$targets = [];

		foreach ($rows as $row) {
			try {
				$targets[] = Target::fromRow($row);
			} catch (\InvalidArgumentException $e) {
				Log::warning(sprintf('Skipping target row %s: %s', Row::string($row, 'id'), $e->getMessage()));
			}
		}

		return $targets;
	}
}
