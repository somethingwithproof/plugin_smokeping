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
 * Plugin tables, their migrations, and the plugin's registration records.
 *
 * Tables are created through api_plugin_db_table_create() so Cacti tracks them
 * in plugin_db_changes and drops them on uninstall. The schema version is kept
 * in its own setting because api_plugin_install() writes plugin_config.version
 * before the plugin's install function runs, so that column cannot tell us
 * whether the tables exist.
 */
final class Schema {
	/** Version constant. */
	public const VERSION = 7;

	/** Settings removed by schema 3, when the plugin stopped running Perl. */
	private const RETIRED_SETTINGS = ['smokeping_perl_binary', 'smokeping_lib_dir'];


	/** Hook registrations managed by plugin_smokeping. */
	public const HOOKS = [
		'abilities_register'         => 'smokeping_abilities_register',
		'api_register_resources'     => 'smokeping_api_register_resources',
		'auth_alternate_realms'      => 'smokeping_auth_alternate_realms',
		'casc_register_providers'    => 'smokeping_casc_register_providers',
		'config_arrays'              => 'smokeping_config_arrays',
		'config_settings'            => 'smokeping_config_settings',
		'doctor_register_checks'     => 'smokeping_doctor_register_checks',
		'doctor_register_debug_info' => 'smokeping_doctor_register_debug_info',
		'draw_navigation_text'       => 'smokeping_draw_navigation_text',
		'poller_top'                 => 'smokeping_purge_sweep',
		'poller_finishing'           => 'smokeping_purge_sweep',
		'poller_bottom'              => 'smokeping_poller_bottom',
		'replicate_out'              => 'smokeping_replicate_out',
		'data_source_remove'         => 'smokeping_data_source_remove',
		'device_remove'              => 'smokeping_device_remove',
		'device_action_array'        => 'smokeping_device_action_array',
		'device_action_prepare'      => 'smokeping_device_action_prepare',
		'device_action_execute'      => 'smokeping_device_action_execute',
		'api_device_save'            => 'smokeping_api_device_save',
		'graph_buttons'              => 'smokeping_graph_buttons',
		'graph_buttons_thumbnails'   => 'smokeping_graph_buttons',
		'top_graph_jquery_function'  => 'smokeping_graph_tree_charts',
		'top_header_tabs'            => 'smokeping_show_tab',
		'top_graph_header_tabs'      => 'smokeping_show_tab',
	];

	/** Plugin constant. */
	private const PLUGIN  = 'smokeping';
	/** Setting constant. */
	private const SETTING = 'smokeping_schema_version';

	/**
	 * Create a new Schema instance.
	 *
	 * @param \PDO|false $connection Connection.
	 */
	public function __construct(private readonly \PDO|false $connection) {
	}

	/**
	 * Stored version.
	 *
	 * @return int
	 */
	public function storedVersion(): int {
		$value = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', [self::SETTING], '', true, $this->connection);

		return is_numeric($value) ? (int) $value : 0;
	}

	/**
	 * Is current.
	 *
	 * @return bool
	 */
	public function isCurrent(): bool {
		return $this->storedVersion() === self::VERSION;
	}

	/**
	 * Apply every pending migration.
	 *
	 * Table creation is idempotent and runs on every call, so a run interrupted
	 * between two tables is completed by the next one. The stored version moves
	 * only after all tables are confirmed present.
	 */
	public function migrate(): bool {
		$from = $this->storedVersion();

		if ($from > self::VERSION) {
			Log::error(sprintf('Schema version %d is newer than this code (%d); refusing to downgrade', $from, self::VERSION));

			return false;
		}

		foreach (self::tables() as $table => $definition) {
			api_plugin_db_table_create(self::PLUGIN, $table, $definition);

			if (!$this->tableExists($table)) {
				Log::error(sprintf('Unable to create table %s; schema left at version %d', $table, $from));

				return false;
			}
		}

		// Schema 4: the object table gains the sizing columns. Cacti 1.2.31
		// creates missing tables but never adds columns to an existing one.
		$sizing = self::sizingColumns();

		foreach ($sizing as $column) {
			db_add_column('plugin_smokeping_object', $column, true, $this->connection);
		}

		$present = (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (?, ?)', array_merge(['plugin_smokeping_object'], array_column($sizing, 'name')), '', true, $this->connection);

		if ($present !== count($sizing)) {
			Log::error(sprintf('Unable to add the sizing columns to plugin_smokeping_object; schema left at version %d', $from));

			return false;
		}

		// Schema 5: the target table gains SmokePing's probe description, for
		// the graph's probe line, which the next inventory import fills; the
		// object table records which template version each graph follows, 0
		// for graphs made before, which the poller brings to the current
		// templates (SmokeProvisioner::retemplateDue()), and the version a
		// graph failed to upgrade to, which the poller does not retry.
		foreach ([['plugin_smokeping_target', self::probeDescColumn()], ['plugin_smokeping_object', self::templateVersionColumn()], ['plugin_smokeping_object', self::templateFailedColumn()]] as [$table, $column]) {
			db_add_column($table, $column, true, $this->connection);

			if ((int) db_fetch_cell_prepared('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column['name']], '', true, $this->connection) !== 1) {
				Log::error(sprintf('Unable to add the %s column to %s; schema left at version %d', $column['name'], $table, $from));

				return false;
			}
		}

		// Schema 6: the target table gains SmokePing's alerts, for the health
		// page's list of targets that alert in both SmokePing and Thold, which
		// the next inventory import fills.
		db_add_column('plugin_smokeping_target', self::alertsColumn(), true, $this->connection);

		if ((int) db_fetch_cell_prepared('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['plugin_smokeping_target', 'alerts'], '', true, $this->connection) !== 1) {
			Log::error(sprintf('Unable to add the alerts column to plugin_smokeping_target; schema left at version %d', $from));

			return false;
		}

		// Schema 7: the health table gains the SmokePing version the reader
		// found, which picks the smoke graphs' loss colors (LossColors).
		db_add_column('plugin_smokeping_health', self::smokepingVersionColumn(), true, $this->connection);

		if ((int) db_fetch_cell_prepared('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['plugin_smokeping_health', 'smokeping_version'], '', true, $this->connection) !== 1) {
			Log::error(sprintf('Unable to add the smokeping_version column to plugin_smokeping_health; schema left at version %d', $from));

			return false;
		}

		// Templates version 4 only adds templates, so a graph that follows
		// version 3 follows version 4 and need not be re-templated.
		if ($from > 0 && $from < 7 && db_execute_prepared('UPDATE plugin_smokeping_object SET template_version = 4 WHERE template_version = 3', [], true, $this->connection) === false) {
			Log::error(sprintf('Unable to record templates version 4 on existing graphs; schema left at version %d', $from));

			return false;
		}

		// Nothing recorded who set the limits of graphs made before schema 4,
		// and size-graphs replaced hand-set limits until then, so the plugin
		// takes each current limit as its own. sized_at stays 0, which makes
		// every adopted graph due for re-sizing.
		if ($from > 0 && $from < 4) {
			$adopt = "UPDATE plugin_smokeping_object AS o
				INNER JOIN graph_templates_graph AS g ON g.local_graph_id = o.local_graph_id
				SET o.sized_limit = g.upper_limit
				WHERE o.sized_limit = '' AND o.local_graph_id > 0 AND o.state IN (?, ?)";

			// A failed adoption leaves the version below 4, so the next run retries it.
			if (db_execute_prepared($adopt, [ObjectRepository::ACTIVE, ObjectRepository::ARCHIVED], true, $this->connection) === false) {
				Log::error(sprintf('Unable to record the limits of existing smoke graphs; schema left at version %d', $from));

				return false;
			}
		}

		// Schema 3: the plugin reads SmokePing's configuration itself, so the Perl settings go.
		db_execute_prepared('DELETE FROM settings WHERE name IN (?, ?)', self::RETIRED_SETTINGS, true, $this->connection);

		db_execute_prepared('REPLACE INTO settings (name, value) VALUES (?, ?)', [self::SETTING, (string) self::VERSION], true, $this->connection);

		if ($from !== self::VERSION) {
			Log::info(sprintf('Schema migrated from version %d to %d', $from, self::VERSION));
		}

		return true;
	}

	/**
	 * Recorded plugin version.
	 *
	 * @return string
	 */
	public function recordedPluginVersion(): string {
		return (string) db_fetch_cell_prepared('SELECT version FROM plugin_config WHERE directory = ?', [self::PLUGIN], '', true, $this->connection);
	}

	/**
	 * Record plugin version.
	 *
	 * @param string $version Version.
	 * @param string $author Author.
	 * @param string $homepage Homepage.
	 */
	public function recordPluginVersion(string $version, string $author, string $homepage): void {
		db_execute_prepared('UPDATE plugin_config SET version = ?, author = ?, webpage = ? WHERE directory = ?', [$version, $author, $homepage, self::PLUGIN], true, $this->connection);
	}

	/**
	 * Plugin enabled.
	 *
	 * @return bool
	 */
	public function pluginEnabled(): bool {
		return (int) db_fetch_cell_prepared('SELECT status FROM plugin_config WHERE directory = ?', [self::PLUGIN], '', true, $this->connection) === 1;
	}

	/**
	 * Hooks registered.
	 *
	 * @return bool
	 */
	public function hooksRegistered(): bool {
		$placeholders = implode(', ', array_fill(0, count(self::HOOKS), '?'));

		$hooks = (int) db_fetch_cell_prepared("SELECT COUNT(DISTINCT hook) FROM plugin_hooks WHERE name = ? AND hook IN ($placeholders)", array_merge([self::PLUGIN], array_keys(self::HOOKS)), '', true, $this->connection);
		$realms = (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_realms WHERE plugin = ?', [self::PLUGIN], '', true, $this->connection);

		return $hooks === count(self::HOOKS) && $realms === count(Pages::realms());
	}

	/**
	 * Stop Cacti from dropping the plugin tables on uninstall, and keep the
	 * schema version so a reinstall reuses them.
	 */
	public function untrackTables(): void {
		db_execute_prepared("DELETE FROM plugin_db_changes WHERE plugin = ? AND method = 'create'", [self::PLUGIN], true, $this->connection);
	}

	/** Forget version. */
	public function forgetVersion(): void {
		db_execute_prepared('DELETE FROM settings WHERE name = ?', [self::SETTING], true, $this->connection);
	}

	/**
	 * Check this connection directly. Cacti 1.2.31's db_table_exists()
	 * cache can share results between different collectors' PDO handles.
	 *
	 * @param string $table Table.
	 * @return bool|null null if the lookup failed
	 */
	public function tableExists(string $table): ?bool {
		$count = db_fetch_cell_prepared('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table], '', true, $this->connection);

		return match ($count) {
			0, '0' => false,
			1, '1' => true,
			default => null,
		};
	}

	/**
	 * The columns schema 4 adds to plugin_smokeping_object: the upper limit
	 * the plugin last set on the graph, and when it last sized the graph. A
	 * graph whose limit differs from sized_limit was sized by hand.
	 *
	 * @return list<array{name: string, type: string, NULL: bool, default: string, unsigned?: bool}>
	 */
	private static function sizingColumns(): array {
		return [
			['name' => 'sized_limit', 'type' => 'varchar(32)', 'NULL' => false, 'default' => ''],
			['name' => 'sized_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
		];
	}

	/**
	 * SmokePing's description of a target's probe (ProbeDescription), '' when
	 * the plugin cannot know it.
	 *
	 * @return array{name: string, type: string, NULL: bool, default: string}
	 */
	private static function probeDescColumn(): array {
		return ['name' => 'probe_desc', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	}

	/**
	 * @return array{name: string, type: string, NULL: bool, default: string}
	 */
	private static function alertsColumn(): array {
		return ['name' => 'alerts', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	}

	/**
	 * The SmokePing version the reader found, such as 2.007003; '' when it
	 * found none.
	 *
	 * @return array{name: string, type: string, NULL: bool, default: string}
	 */
	private static function smokepingVersionColumn(): array {
		return ['name' => 'smokeping_version', 'type' => 'varchar(16)', 'NULL' => false, 'default' => ''];
	}

	/**
	 * The TemplateInstaller version a graph's items follow.
	 *
	 * @return array{name: string, type: string, unsigned: bool, NULL: bool, default: string}
	 */
	private static function templateVersionColumn(): array {
		return ['name' => 'template_version', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'];
	}

	/**
	 * The TemplateInstaller version a graph failed to upgrade to, 0 for none.
	 *
	 * @return array{name: string, type: string, unsigned: bool, NULL: bool, default: string}
	 */
	private static function templateFailedColumn(): array {
		return ['name' => 'template_failed', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'];
	}

	/**
	 * Table definitions in api_plugin_db_table_create() format.
	 *
	 * State values are stored as varchar enum values, never list positions.
	 * Times are Unix seconds, matching rrdtool and the plugin's Clock.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function tables(): array {
		$innodb = ['type' => 'InnoDB', 'charset' => 'utf8mb4', 'collate' => 'utf8mb4_unicode_ci', 'row_format' => 'Dynamic'];

		return [
			// One row per SmokePing target node, identified by tree path on its poller.
			'plugin_smokeping_target' => $innodb + [
				'comment' => 'SmokePing targets read from inventory',
				'columns' => [
					['name' => 'id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true],
					['name' => 'poller_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '1'],
					['name' => 'path', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''],
					['name' => 'host', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''],
					['name' => 'probe', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''],
					self::probeDescColumn(),
					self::alertsColumn(),
					['name' => 'menu', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''],
					['name' => 'title', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''],
					['name' => 'slaves', 'type' => 'varchar(1024)', 'NULL' => false, 'default' => ''],
					['name' => 'nomasterpoll', 'type' => 'tinyint(1)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'step', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'pings', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'mode', 'type' => 'varchar(16)', 'NULL' => false, 'default' => 'observed'],
					['name' => 'admin_state', 'type' => 'varchar(16)', 'NULL' => false, 'default' => 'enabled'],
					['name' => 'present', 'type' => 'tinyint(1)', 'unsigned' => true, 'NULL' => false, 'default' => '1'],
					['name' => 'first_seen', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'last_seen', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
				],
				'primary'     => 'id',
				'unique_keys' => [['name' => 'poller_path', 'columns' => ['poller_id', 'path']]],
				'keys'        => [['name' => 'host_probe', 'columns' => ['host', 'probe']]],
			],
			// Operator-confirmed link between a target and a Cacti device.
			'plugin_smokeping_mapping' => $innodb + [
				'comment' => 'SmokePing target to Cacti device mappings',
				'columns' => [
					['name' => 'target_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'host_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'mapped_by', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'mapped_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
				],
				'primary' => 'target_id',
				'keys'    => [['name' => 'host_id', 'columns' => ['host_id']]],
			],
			// Smoke data sources and graphs created for targets. The removal hooks
			// read it to find which doomed data sources are the plugin's.
			'plugin_smokeping_object' => $innodb + [
				'comment' => 'Cacti data sources and graphs created for SmokePing targets',
				'columns' => [
					['name' => 'id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true],
					['name' => 'target_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'location', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''],
					['name' => 'host_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'local_data_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'local_graph_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'rrd_path', 'type' => 'varchar(512)', 'NULL' => false, 'default' => ''],
					['name' => 'state', 'type' => 'varchar(16)', 'NULL' => false, 'default' => 'active'],
					['name' => 'created_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					...self::sizingColumns(),
					self::templateVersionColumn(),
					self::templateFailedColumn(),
				],
				'primary'     => 'id',
				'unique_keys' => [['name' => 'local_data_id', 'columns' => ['local_data_id']]],
				'keys'        => [['name' => 'target_location', 'columns' => ['target_id', 'location', 'state']], ['name' => 'host_id', 'columns' => ['host_id']]],
			],
			// A disappeared path and a new path with the same host and probe.
			'plugin_smokeping_relink' => $innodb + [
				'comment' => 'SmokePing re-link proposals awaiting operator confirmation',
				'columns' => [
					['name' => 'id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true],
					['name' => 'old_target_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'new_target_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'status', 'type' => 'varchar(16)', 'NULL' => false, 'default' => 'proposed'],
					['name' => 'proposed_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'decided_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'decided_by', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
				],
				'primary'     => 'id',
				'unique_keys' => [['name' => 'old_new', 'columns' => ['old_target_id', 'new_target_id']]],
			],
			// Latest reading per target and location. Freshness is derived at read
			// time from observed_at, never stored, so a stale row cannot look current.
			'plugin_smokeping_observation' => $innodb + [
				'comment' => 'Latest SmokePing observation per target and location',
				'columns' => [
					['name' => 'target_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'location', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''],
					['name' => 'observed_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'ingested_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'expected_interval', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'pings', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'loss', 'type' => 'double', 'NULL' => true],
					['name' => 'median', 'type' => 'double', 'NULL' => true],
					['name' => 'file_present', 'type' => 'tinyint(1)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'revision', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''],
				],
				'primary' => 'target_id`,`location',
				'keys'    => [['name' => 'ingested_at', 'columns' => ['ingested_at']]],
			],
			// Reader and inventory status per poller, for the health page.
			'plugin_smokeping_health' => $innodb + [
				'comment' => 'SmokePing reader and inventory health per poller',
				'columns' => [
					['name' => 'poller_id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false],
					['name' => 'run_started', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'run_finished', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'run_duration', 'type' => 'double', 'NULL' => false, 'default' => '0'],
					['name' => 'series_total', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'series_read', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'budget_overruns', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'last_overrun', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'inventory_at', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					['name' => 'inventory_status', 'type' => 'varchar(16)', 'NULL' => false, 'default' => 'never'],
					['name' => 'inventory_error', 'type' => 'varchar(1024)', 'NULL' => false, 'default' => ''],
					['name' => 'inventory_targets', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => '0'],
					self::smokepingVersionColumn(),
				],
				'primary' => 'poller_id',
			],
		];
	}
}
