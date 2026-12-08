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
 * Reads for the SmokePing configuration import, and the graph tree writes
 * Cacti has no API function for (finding and creating a tree by name).
 * Branches and leaves go through Cacti's api_tree_item_save().
 */
final class SmokepingImportRepository {
	/** A server-wide lock name of at most 64 characters, unique to the database. */
	private const LOCK_NAME = "CONCAT('smokeping_import_', LEFT(SHA1(DATABASE()), 20))";

	/**
	 * Create a new SmokepingImportRepository instance.
	 *
	 * @param \PDO|false $connection Connection.
	 */
	public function __construct(private readonly \PDO|false $connection) {
	}

	/**
	 * @param list<string> $hostnames hosts of the configuration, to find matching devices
	 */
	public function state(int $readerPollerId, bool $rrdProxy, array $hostnames, bool $summaryTemplate): SmokepingImportState {
		$targets = [];

		foreach ((new TargetRepository($this->connection))->forPoller($readerPollerId) as $target) {
			$targets[$target->path->value] = $target;
		}

		$mapped = [];

		foreach (Row::rows(db_fetch_assoc_prepared('SELECT m.target_id, m.host_id FROM plugin_smokeping_mapping AS m
			JOIN plugin_smokeping_target AS t ON t.id = m.target_id WHERE t.poller_id = ?', [$readerPollerId], true, $this->connection)) as $row) {
			$mapped[Row::int($row, 'target_id')] = Row::int($row, 'host_id');
		}

		$objects = [];

		foreach (Row::rows(db_fetch_assoc_prepared('SELECT o.target_id, o.location, o.state FROM plugin_smokeping_object AS o
			JOIN plugin_smokeping_target AS t ON t.id = o.target_id WHERE t.poller_id = ? AND o.state IN (?, ?)', [$readerPollerId, ObjectRepository::ACTIVE, ObjectRepository::SUMMARY], true, $this->connection)) as $row) {
			$kind = Row::string($row, 'state') === ObjectRepository::SUMMARY ? 'summary' : 'smoke';

			$objects[Row::int($row, 'target_id') . '~' . Row::string($row, 'location') . '~' . $kind] = true;
		}

		return new SmokepingImportState(
			$readerPollerId,
			$rrdProxy,
			$targets,
			$mapped,
			$objects,
			$this->devices($hostnames),
			$this->names('SELECT id, name FROM host_template ORDER BY name'),
			$this->names('SELECT id, name FROM sites ORDER BY name'),
			$this->names('SELECT id, name FROM graph_tree ORDER BY sequence, name'),
			$summaryTemplate,
		);
	}

	/**
	 * The choices of the import form.
	 *
	 * @return array{pollers: array<int, string>, templates: array<int, string>, sites: array<int, string>, trees: array<int, string>}
	 */
	public function choices(): array {
		return [
			'pollers'   => $this->names('SELECT id, name FROM poller ORDER BY id'),
			'templates' => $this->names('SELECT id, name FROM host_template ORDER BY name'),
			'sites'     => $this->names('SELECT id, name FROM sites ORDER BY name'),
			'trees'     => $this->names('SELECT id, name FROM graph_tree ORDER BY sequence, name'),
		];
	}

	/**
	 * Take the import lock without waiting: true when this connection holds
	 * it. The lock is per database, so two Cacti installations sharing one
	 * database server do not block each other, and the server releases it if
	 * the process dies.
	 */
	public function lock(): bool {
		return (int) db_fetch_cell_prepared('SELECT GET_LOCK(' . self::LOCK_NAME . ', 0)', [], '', true, $this->connection) === 1;
	}

	/** Unlock. */
	public function unlock(): void {
		db_fetch_cell_prepared('SELECT RELEASE_LOCK(' . self::LOCK_NAME . ')', [], '', true, $this->connection);
	}

	/**
	 * The id of the graph tree with this name, or 0.
	 */
	public function treeByName(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT id FROM graph_tree WHERE name = ? ORDER BY id LIMIT 1', [$name], '', true, $this->connection);
	}

	/** @param array<string,string> $labels Importer's disambiguated native section labels.
	 *  @param array<int,array{title:string,parent:int}> $headers Cacti headers indexed by ID.
	 */
	public static function matchesTreePath(string $path, int $header, array $labels, array $headers): bool {
		while ($path !== '') {
			if (!isset($labels[$path], $headers[$header]) || $labels[$path] !== $headers[$header]['title']) {
				return false;
			}
			$header = $headers[$header]['parent'];
			$slash = strrpos($path, '/');
			$path = $slash === false ? '' : substr($path, 0, $slash);
		}
		return $header === 0;
	}

	/** @param array<string,string> $labels
	 *  @return list<int> Allowed trees containing an allowed target graph and its paired device leaf.
	 */
	public function visibleChartTrees(int $poller, array $labels): array {
		$trees = [];
		foreach (Row::rows(get_allowed_trees()) as $tree) {
			$trees[] = Row::int($tree, 'id');
		}
		$hosts = [];
		foreach (Row::rows(get_allowed_devices()) as $host) {
			$hosts[Row::int($host, 'id')] = true;
		}
		if (!$trees || !$hosts || !$labels) {
			return [];
		}

		$headers = [];
		$found = [];
		foreach (array_chunk($trees, 500) as $chunk) {
			$slots = implode(',', array_fill(0, count($chunk), '?'));
			// A mirrored device is a sibling of its target header. A graph alone may
			// have been placed in any dashboard tree and does not identify a mirror.
			$rows = db_fetch_assoc_prepared("SELECT DISTINCT leaf.graph_tree_id, leaf.id AS header_id, t.path, m.host_id, gl.id AS graph_id
				FROM plugin_smokeping_target AS t
				JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
				JOIN plugin_smokeping_object AS o ON o.target_id = t.id AND o.host_id = m.host_id
				JOIN graph_local AS gl ON gl.id = o.local_graph_id AND gl.host_id = m.host_id
				JOIN graph_tree_items AS g ON g.local_graph_id = gl.id
				JOIN graph_tree_items AS leaf ON leaf.id = g.parent AND leaf.graph_tree_id = g.graph_tree_id
				JOIN graph_tree_items AS d ON d.graph_tree_id = leaf.graph_tree_id AND d.parent = leaf.parent AND d.host_id = m.host_id
				WHERE t.poller_id = ? AND t.present = 1 AND o.state IN (?, ?) AND leaf.graph_tree_id IN ($slots)",
				array_merge([$poller, ObjectRepository::ACTIVE, ObjectRepository::SUMMARY], $chunk), true, $this->connection);
			foreach (Row::rows($rows) as $row) {
				$tree = Row::int($row, 'graph_tree_id');
				$path = Row::string($row, 'path');
				if (isset($found[$tree]) || !isset($hosts[Row::int($row, 'host_id')], $labels[$path])) {
					continue;
				}
				if (!isset($headers[$tree])) {
					$headers[$tree] = [];
					$list = db_fetch_assoc_prepared('SELECT id, parent, title FROM graph_tree_items
						WHERE graph_tree_id = ? AND host_id = 0 AND local_graph_id = 0 AND site_id = 0', [$tree], true, $this->connection);
					foreach (Row::rows($list) as $item) {
						$headers[$tree][Row::int($item, 'id')] = ['parent' => Row::int($item, 'parent'), 'title' => is_string($item['title'] ?? null) ? $item['title'] : ''];
					}
				}
				if (self::matchesTreePath($path, Row::int($row, 'header_id'), $labels, $headers[$tree]) && is_graph_allowed(Row::int($row, 'graph_id'))) {
					$found[$tree] = true;
				}
			}
		}
		return array_keys($found);
	}

	/** Match the exact stored menu text, including case and accents. */
	public function branchId(int $treeId, int $parent, string $title): int {
		return (int) db_fetch_cell_prepared('SELECT id FROM graph_tree_items
			WHERE graph_tree_id = ? AND parent = ? AND host_id = 0 AND local_graph_id = 0
			AND site_id = 0 AND BINARY title = ? ORDER BY id LIMIT 1', [$treeId, $parent, $title], '', true, $this->connection);
	}

	/**
	 * Only live graph records still owned by the target's mapped device.
	 * Prefer raw history for the section preview. Cacti enforces the viewing
	 * user's graph permissions when it renders these native tree entries.
	 *
	 * @param list<string> $paths
	 * @return \Generator<int, array{path: string, location: string, kind: string, id: int}>
	 */
	public function treeGraphs(int $pollerId, array $paths): \Generator {
		foreach (array_chunk($paths, 500) as $chunk) {
			$slots = implode(', ', array_fill(0, count($chunk), '?'));
			$rows = db_fetch_assoc_prepared("SELECT t.path, o.location, o.state, gl.id
				FROM plugin_smokeping_target AS t
				JOIN plugin_smokeping_mapping AS m ON m.target_id = t.id
				JOIN plugin_smokeping_object AS o ON o.target_id = t.id AND o.host_id = m.host_id
				JOIN graph_local AS gl ON gl.id = o.local_graph_id AND gl.host_id = m.host_id
				WHERE t.poller_id = ? AND t.path IN ($slots) AND o.state IN (?, ?)
				ORDER BY t.id, o.state = ? DESC, o.location, gl.id",
				array_merge([$pollerId], $chunk, [ObjectRepository::ACTIVE, ObjectRepository::SUMMARY, ObjectRepository::ACTIVE]), true, $this->connection);

			foreach (Row::rows($rows) as $row) {
				yield ['path' => Row::string($row, 'path'), 'location' => Row::string($row, 'location'),
					'kind' => Row::string($row, 'state') === ObjectRepository::ACTIVE ? 'smoke' : 'summary', 'id' => Row::int($row, 'id')];
			}
		}
	}

	/**
	 * Create an enabled graph tree, last in the tree order, as Cacti's tree
	 * page does.
	 */
	public function createTree(string $name, int $userId): int {
		$sequence = (int) db_fetch_cell_prepared('SELECT MAX(sequence) FROM graph_tree', [], '', true, $this->connection) + 1;

		$ok = db_execute_prepared("INSERT INTO graph_tree (name, sort_type, enabled, sequence, user_id, last_modified, modified_by)
			VALUES (?, ?, 'on', ?, ?, NOW(), ?)", [$name, 1, $sequence, max(1, $userId), max(1, $userId)], true, $this->connection);

		return $ok ? (int) db_fetch_insert_id($this->connection) : 0;
	}

	/**
	 * @param list<string> $hostnames
	 * @return list<array{id: int, hostname: string, description: string, poller_id: int}>
	 */
	private function devices(array $hostnames): array {
		$hostnames = array_values(array_unique(array_filter(array_map(fn (string $h) => strtolower(trim($h)), $hostnames), fn (string $h) => $h !== '')));
		$devices   = [];

		foreach (array_chunk($hostnames, 500) as $chunk) {
			$placeholders = implode(', ', array_fill(0, count($chunk), '?'));

			foreach (Row::rows(db_fetch_assoc_prepared("SELECT id, hostname, description, poller_id FROM host WHERE LOWER(TRIM(hostname)) IN ($placeholders) ORDER BY id", $chunk, true, $this->connection)) as $row) {
				$devices[] = ['id' => Row::int($row, 'id'), 'hostname' => Row::string($row, 'hostname'), 'description' => Row::string($row, 'description'), 'poller_id' => Row::int($row, 'poller_id')];
			}
		}

		return $devices;
	}

	/**
	 * @return array<int, string>
	 */
	private function names(string $sql): array {
		$names = [];

		foreach (Row::rows(db_fetch_assoc_prepared($sql, [], true, $this->connection)) as $row) {
			$names[Row::int($row, 'id')] = Row::string($row, 'name');
		}

		return $names;
	}
}
