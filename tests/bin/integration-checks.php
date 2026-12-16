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

// Executed only by lifecycle.php in a disposable Cacti database.
if (PHP_SAPI !== 'cli') {
	exit(1);
}

if (getenv('SMOKEPING_TEST_DATABASE') !== 'disposable') {
	exit(2);
}

require_once $config['library_path'] . '/auth.php';
require_once $config['library_path'] . '/api_device.php';
require_once $config['library_path'] . '/api_graph.php';
require_once $config['library_path'] . '/api_data_source.php';
require_once $config['library_path'] . '/utility.php';
require_once $config['base_path'] . '/plugins/smokeping/setup.php';
smokeping_boot();

$removeDevices = static function (array $ids): void {
	$ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

	if ($ids !== []) {
		api_device_remove_multi($ids, 2);
	}
};

$removeTree = static function (string $dir): void {
	if (!is_dir($dir)) {
		return;
	}

	$it = new \RecursiveIteratorIterator(
		new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
		\RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ($it as $entry) {
		if ($entry->isDir() && !$entry->isLink()) {
			@rmdir($entry->getPathname());
		} else {
			@unlink($entry->getPathname());
		}
	}

	@rmdir($dir);
};

switch ($argument) {
	case 'sql_filtering':
		$devA = (int) api_device_save(0, 0, 'SmokePing Int Device A', 'int-a.example', '', 0, '', '', 161, 500, '', AVAIL_NONE, 0, 23, 400, 1, '', 'MD5', '', 'DES', '', '', 5, 1, 1);
		$devB = (int) api_device_save(0, 0, 'SmokePing Int Device B', 'int-b.example', '', 0, '', '', 161, 500, '', AVAIL_NONE, 0, 23, 400, 1, '', 'MD5', '', 'DES', '', '', 5, 1, 1);

		try {
			$rows = [
				['Filter/alpha', 'alpha.example', 'Alpha 100%_edge', 'FPing', 'enabled', 1],
				['Filter/beta', 'beta.example', 'Beta', 'DNS', 'enabled', 1],
				['Filter/unmapped', 'unmapped.example', 'Unmapped', 'FPing', 'enabled', 1],
				['Filter/gone', 'gone.example', 'Gone', 'FPing', 'enabled', 0],
				['Filter/disabled', 'disabled.example', 'Disabled', 'FPing', 'disabled', 1],
			];

			$ids = [];

			foreach ($rows as [$path, $host, $title, $probe, $adminState, $present]) {
				db_execute_prepared(
					'INSERT INTO plugin_smokeping_target (poller_id, path, host, title, probe, step, pings, admin_state, present, first_seen, last_seen) VALUES (1, ?, ?, ?, ?, 300, 20, ?, ?, 100, 200)',
					[$path, $host, $title, $probe, $adminState, $present]
				);
				$ids[$path] = (int) db_fetch_cell_prepared('SELECT id FROM plugin_smokeping_target WHERE poller_id = 1 AND path = ?', [$path]);
			}

			db_execute_prepared('REPLACE INTO plugin_smokeping_mapping (target_id, host_id, mapped_by, mapped_at) VALUES (?, ?, 1, 100)', [$ids['Filter/alpha'], $devA]);
			db_execute_prepared('REPLACE INTO plugin_smokeping_mapping (target_id, host_id, mapped_by, mapped_at) VALUES (?, ?, 1, 100)', [$ids['Filter/beta'], $devB]);

			$repo       = new \Somethingwithproof\Smokeping\TargetRepository(false);
			$scopedAll  = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter(), [$devA]);
			$mappedOnly = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('', '', 'all', 'mapped'), [$devA]);
			$unmapped   = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('', '', 'all', 'unmapped'), [$devA]);
			$goneOnly   = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('', '', 'gone', 'all'), [$devA]);
			$escaped    = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('100%_'), [$devA]);
			$page2      = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('', '', 'all', 'all', 'all', 2, 2), [$devA]);
			$hugePage   = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('', '', 'all', 'all', 'all', PHP_INT_MAX, 50), [$devA]);
			$dnsBoth    = $repo->filteredForPoller(1, new \Somethingwithproof\Smokeping\TargetFilter('', 'DNS'), [$devA, $devB]);
			$present    = $repo->presentForPoller(1);
			$readable   = $repo->readable(1);

			$paths = static fn (array $targets): array => array_map(static fn ($t): string => $t->path->value, $targets);

			$result = [
				'scoped_total'  => $scopedAll['total'],
				'scoped_probes' => $scopedAll['probes'],
				'scoped_paths'  => $paths($scopedAll['targets']),
				'mapped_total'  => $mappedOnly['total'],
				'mapped_paths'  => $paths($mappedOnly['targets']),
				'unmapped_total' => $unmapped['total'],
				'gone_paths'    => $paths($goneOnly['targets']),
				'escaped_paths' => $paths($escaped['targets']),
				'page2_total'   => $page2['total'],
				'page2_paths'   => $paths($page2['targets']),
				'huge_total'    => $hugePage['total'],
				'huge_count'    => count($hugePage['targets']),
				'dns_paths'     => $paths($dnsBoth['targets']),
				'dns_probes'    => $dnsBoth['probes'],
				'present_paths' => $paths($present),
				'readable_paths' => $paths($readable),
			];
		} finally {
			$removeDevices([$devA, $devB]);
		}

		break;

	case 'ecosystem_hooks':
		$devA  = (int) api_device_save(0, 0, 'SmokePing Eco Device A', 'eco-a.example', '', 0, '', '', 161, 500, '', AVAIL_NONE, 0, 23, 400, 1, '', 'MD5', '', 'DES', '', '', 5, 1, 1);
		$mount = rtrim($config['rra_path'], '/') . '/smokeping-int-eco-' . getmypid();
		$conf  = sys_get_temp_dir() . '/smokeping-int-eco-' . getmypid() . '.conf';
		$users = [];

		try {
			mkdir($mount . '/Eco', 0755, true);
			mkdir($mount . '/__cgi', 0755, true);
			touch($mount . '/Eco/live.rrd');
			touch($mount . '/Eco/disabled.rrd');
			touch($mount . '/Eco/orphan.rrd');
			touch($mount . '/__cgi/skip.rrd');

			file_put_contents(
				$conf,
				"*** General ***\nowner = o\ncontact = o@example.net\ncgiurl = http://localhost/\nimgcache = /c\nimgurl = c\ndatadir = $mount\npiddir = /run\nsmokemail = /m\n"
				. "*** Database ***\nstep = 300\npings = 20\n"
				. "*** Presentation ***\ntemplate = /t\n+ overview\nwidth = 600\nheight = 50\n+ detail\nwidth = 600\nheight = 200\n"
				. "*** Probes ***\n+ FPing\nbinary = /usr/bin/fping\n"
				. "*** Targets ***\nprobe = FPing\nmenu = Top\ntitle = Top\n+ Eco\nmenu = Eco\ntitle = Eco\n++ live\nhost = eco-a.example\n"
			);

			db_execute_prepared("REPLACE INTO settings (name, value) VALUES ('smokeping_poller_id', '1')");
			db_execute_prepared("REPLACE INTO settings (name, value) VALUES ('smokeping_mount_path', ?)", [$mount]);
			db_execute_prepared("REPLACE INTO settings (name, value) VALUES ('smokeping_config_file', ?)", [$conf]);
			db_execute_prepared("REPLACE INTO settings (name, value) VALUES ('smokeping_freshness_allowance', '60')");
			unset($config['config_options_array']);

			$now = time();
			db_execute_prepared(
				"REPLACE INTO plugin_smokeping_health (poller_id, run_started, run_finished, run_duration, series_total, series_read, budget_overruns, last_overrun, inventory_at, inventory_status, inventory_error, inventory_targets, smokeping_version)
				VALUES (1, ?, ?, 0.5, 1, 1, 0, 0, ?, 'ok', '', 2, '2.008002')",
				[$now - 35, $now - 30, $now - 35]
			);

			db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, admin_state, present, first_seen, last_seen) VALUES (1, 'Eco/live', 'eco-a.example', 'FPing', 300, 20, 'enabled', 1, ?, ?)", [$now - 600, $now - 30]);
			$liveId = (int) db_fetch_cell("SELECT id FROM plugin_smokeping_target WHERE poller_id = 1 AND path = 'Eco/live'");

			db_execute_prepared("REPLACE INTO poller (id, name, hostname) VALUES (3, 'Remote Poller 3', 'remote3.example')");
			db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, admin_state, present, first_seen, last_seen) VALUES (1, 'Eco/disabled', 'eco-dis.example', 'FPing', 300, 20, 'disabled', 1, ?, ?)", [$now - 600, $now - 30]);
			db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, admin_state, present, first_seen, last_seen) VALUES (3, 'Eco/remote_stale', 'eco-rem.example', 'FPing', 300, 20, 'enabled', 1, ?, ?)", [$now - 9000, $now - 9000]);
			$remoteId = (int) db_fetch_cell("SELECT id FROM plugin_smokeping_target WHERE poller_id = 3 AND path = 'Eco/remote_stale'");

			db_execute_prepared('REPLACE INTO plugin_smokeping_mapping (target_id, host_id, mapped_by, mapped_at) VALUES (?, ?, 1, ?)', [$liveId, $devA, $now]);
			db_execute_prepared('REPLACE INTO plugin_smokeping_mapping (target_id, host_id, mapped_by, mapped_at) VALUES (?, ?, 1, ?)', [$remoteId, $devA, $now]);

			db_execute_prepared(
				"REPLACE INTO plugin_smokeping_observation (target_id, location, observed_at, ingested_at, expected_interval, pings, loss, median, file_present, revision)
				VALUES (?, '', ?, ?, 300, 20, 0, 0.012, 1, 'r1')",
				[$liveId, $now - 30, $now - 25]
			);
			db_execute_prepared(
				"REPLACE INTO plugin_smokeping_observation (target_id, location, observed_at, ingested_at, expected_interval, pings, loss, median, file_present, revision)
				VALUES (?, '', ?, ?, 300, 20, 5, 0.05, 1, 'r1')",
				[$remoteId, $now - 7200, $now - 7100]
			);

			// Real Cacti users: viewer granted SmokePing View + Device A; norealm granted no SmokePing realm.
			$viewRealm = (int) db_fetch_cell("SELECT id + 100 FROM plugin_realms WHERE plugin = 'smokeping' AND file = 'smokeping.php'");
			db_execute("INSERT INTO user_auth (username, password, realm, full_name, policy_graphs, policy_trees, policy_hosts, policy_graph_templates, enabled) VALUES ('sp_int_viewer', '', 0, 'Int Viewer', 2, 1, 2, 2, 'on')");
			$viewerId = (int) db_fetch_insert_id();
			$users[]  = $viewerId;
			db_execute_prepared('INSERT INTO user_auth_realm (user_id, realm_id) VALUES (?, ?)', [$viewerId, $viewRealm]);
			db_execute_prepared('INSERT INTO user_auth_perms (user_id, item_id, type) VALUES (?, ?, 3)', [$viewerId, $devA]);

			db_execute("INSERT INTO user_auth (username, password, realm, full_name, policy_graphs, policy_trees, policy_hosts, policy_graph_templates, enabled) VALUES ('sp_int_norealm', '', 0, 'Int NoRealm', 1, 1, 1, 1, 'on')");
			$noRealmId = (int) db_fetch_insert_id();
			$users[]   = $noRealmId;

			// 1. abilities_register
			$abilitiesReg = new class {
				/** @var array<string, array<string, mixed>> */
				public array $abilities = [];

				public function registerCategory(string $id, string $label): void {
				}

				/** @param array<string, mixed> $def */
				public function register(string $id, array $def): void {
					$this->abilities[$id] = $def;
				}
			};
			smokeping_abilities_register($abilitiesReg);
			$viewerList   = ($abilitiesReg->abilities['smokeping-list-targets']['execute'])($viewerId, new \stdClass());
			$viewerHealth = ($abilitiesReg->abilities['smokeping-get-health']['execute'])($viewerId, new \stdClass());
			$deniedPerm   = ($abilitiesReg->abilities['smokeping-list-targets']['permission'])($noRealmId);
			$viewerPerm   = ($abilitiesReg->abilities['smokeping-list-targets']['permission'])($viewerId);

			// 2. doctor_register_checks + doctor_register_debug_info
			$doctorChecks = smokeping_doctor_register_checks(['mode' => 'run', 'plugin' => 'smokeping']);
			$doctorById   = array_column($doctorChecks, null, 'id');
			$debugInfo    = smokeping_doctor_register_debug_info(['plugin' => 'smokeping']);

			// 3. casc_register_providers (real export -> validate -> plan -> apply on MariaDB)
			$cascReg = new class {
				/** @var list<array<string, mixed>> */
				public array $providers = [];

				/** @param array<string, mixed> $desc */
				public function register(array $desc): void {
					$this->providers[] = $desc;
				}
			};
			$cascDesc = smokeping_casc_register_providers($cascReg);
			$exported = ($cascDesc['export'])([]);
			$validErr = ($cascDesc['validate'])($exported);
			$desired  = $exported['config'];
			$desired['settings']['smokeping_freshness_allowance'] = 95;
			$plan        = ($cascDesc['plan'])($desired, []);
			$planHash    = (string) ($plan[0]['plan_hash'] ?? '');
			$applyResult = ($cascDesc['apply'])($desired, $planHash, ['user_id' => 1]);
			$afterAllow  = (string) db_fetch_cell("SELECT value FROM settings WHERE name = 'smokeping_freshness_allowance'");

			// 4. api_register_resources (real list + get handlers against MariaDB)
			$apiResources = smokeping_api_register_resources([]);
			$apiList      = ($apiResources[0]['handlers']['list'])(['user_id' => 1]);
			$apiGet       = ($apiResources[0]['handlers']['get'])((string) $liveId, ['user_id' => 1]);

			$result = [
				'abilities_viewer_perm'   => $viewerPerm,
				'abilities_denied_perm'   => $deniedPerm,
				'abilities_list_paths'    => array_column($viewerList['targets'], 'path'),
				'abilities_health'        => $viewerHealth,
				'doctor_orphan_status'    => $doctorById['smokeping.orphan_rrds']['status'] ?? '',
				'doctor_orphan_details'   => $doctorById['smokeping.orphan_rrds']['details'] ?? '',
				'doctor_stale_status'     => $doctorById['smokeping.stale_targets']['status'] ?? '',
				'debug_config_redacted'   => $debugInfo[0]['fields']['config_path']['value'] ?? '',
				'debug_mount_redacted'    => $debugInfo[0]['fields']['mount_path']['value'] ?? '',
				'casc_validate_errors'    => $validErr,
				'casc_plan_count'         => count($plan),
				'casc_apply_ok'           => $applyResult['ok'],
				'casc_after_allowance'    => $afterAllow,
				'api_list_paths'          => array_column($apiList, 'path'),
				'api_get_path'            => $apiGet['path'] ?? null,
			];
		} finally {
			foreach ($users as $uid) {
				db_execute_prepared('DELETE FROM user_auth_realm WHERE user_id = ?', [$uid]);
				db_execute_prepared('DELETE FROM user_auth_perms WHERE user_id = ?', [$uid]);
				db_execute_prepared('DELETE FROM user_auth WHERE id = ?', [$uid]);
			}

			$removeDevices([$devA]);
			db_execute('DELETE FROM poller WHERE id = 3');
			@unlink($conf);
			$removeTree($mount);
		}

		break;

	case 'remote_replication':
		$now = time();
		db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, present, first_seen, last_seen) VALUES (1, 'Local/one', 'local.example', 'FPing', 300, 20, 1, ?, ?)", [$now, $now]);
		db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, present, first_seen, last_seen) VALUES (2, 'Remote/alpha', 'alpha.example', 'FPing', 300, 20, 1, ?, ?)", [$now, $now]);
		db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, present, first_seen, last_seen) VALUES (2, 'Remote/beta', 'beta.example', 'FPing', 300, 20, 1, ?, ?)", [$now, $now]);
		db_execute_prepared("INSERT INTO plugin_smokeping_target (poller_id, path, host, probe, step, pings, present, first_seen, last_seen) VALUES (2, 'Remote/retired', 'retired.example', 'FPing', 300, 20, 0, ?, ?)", [$now, $now]);

		$idA = (int) db_fetch_cell("SELECT id FROM plugin_smokeping_target WHERE poller_id = 2 AND path = 'Remote/alpha'");
		$idB = (int) db_fetch_cell("SELECT id FROM plugin_smokeping_target WHERE poller_id = 2 AND path = 'Remote/beta'");
		$idR = (int) db_fetch_cell("SELECT id FROM plugin_smokeping_target WHERE poller_id = 2 AND path = 'Remote/retired'");

		db_execute_prepared('REPLACE INTO plugin_smokeping_mapping (target_id, host_id, mapped_by, mapped_at) VALUES (?, 1, 1, ?)', [$idA, $now]);
		db_execute_prepared("REPLACE INTO plugin_smokeping_object (target_id, location, host_id, local_data_id, local_graph_id, rrd_path, state, created_at) VALUES (?, '', 1, 991001, 991001, 'smokeping/Remote/alpha.rrd', 'active', ?)", [$idA, $now]);
		db_execute_prepared("INSERT IGNORE INTO plugin_smokeping_relink (old_target_id, new_target_id, status, proposed_at) VALUES (?, ?, 'proposed', ?)", [$idR, $idA, $now]);

		db_execute_prepared(
			"REPLACE INTO plugin_smokeping_observation (target_id, location, observed_at, ingested_at, expected_interval, pings, loss, median, file_present, revision)
			VALUES (?, '', ?, ?, 300, 20, 2.0, 0.011, 1, 'alpha'),
			       (?, '', ?, ?, 300, 20, 4.0, 0.022, 1, 'beta'),
			       (?, '', ?, ?, 300, 20, 9.0, 0.099, 1, 'retired')",
			[$idA, $now - 10, $now - 5, $idB, $now - 10, $now - 5, $idR, $now - 10, $now - 5]
		);

		$targetsRepo = new \Somethingwithproof\Smokeping\TargetRepository(false);
		$obsRepo     = new \Somethingwithproof\Smokeping\ObservationRepository(false);
		$replication = new \Somethingwithproof\Smokeping\RemoteReplication($targetsRepo, new \Somethingwithproof\Smokeping\ObjectRepository(false));

		$payloadPoller1 = $replication->payloadForPoller(1);
		$payloadPoller2 = $replication->payloadForPoller(2);
		$identityMap    = $targetsRepo->identityMap();

		// Matching-ID replication via handle() runs all 4 tables without touching observations.
		$replicatedTables = [];
		$replication->handle(
			['remote_poller_id' => 2, 'rcnn_id' => 'sim', 'class' => 'all'],
			static function ($rcnnId, array $rows, string $table, int $pollerId) use (&$replicatedTables): void {
				$replicatedTables[$table] = count($rows);
			},
			$targetsRepo,
			$obsRepo
		);

		// Simulate swapped IDs (idA <-> idB) and colliding/dropped idR against real MariaDB observation rows.
		$incomingSwapped = [
			['id' => $idA, 'poller_id' => 2, 'path' => 'Remote/beta'],
			['id' => $idB, 'poller_id' => 2, 'path' => 'Remote/alpha'],
			['id' => $idR, 'poller_id' => 2, 'path' => 'Remote/gamma'],
		];
		$remoteOnlyPoller2 = array_filter($identityMap ?? [], static fn (array $ident): bool => $ident['poller_id'] === 2);
		$plan              = \Somethingwithproof\Smokeping\RemoteReplication::planTargetReconciliation($remoteOnlyPoller2, $incomingSwapped);
		$reconciled        = $obsRepo->reconcileTargetIds($plan['remap'], $plan['drop']);

		$afterObs = db_fetch_assoc_prepared(
			'SELECT target_id, loss, median, revision FROM plugin_smokeping_observation WHERE target_id IN (?, ?, ?) ORDER BY target_id',
			[$idA, $idB, $idR]
		);
		$byId = [];

		foreach ($afterObs as $obsRow) {
			$byId[(int) $obsRow['target_id']] = [
				'loss'     => (float) $obsRow['loss'],
				'median'   => (float) $obsRow['median'],
				'revision' => (string) $obsRow['revision'],
			];
		}

		// After an empty sync, the collector has no identities for the cached readings.
		$returning = \Somethingwithproof\Smokeping\RemoteReplication::planTargetReconciliation([], [
			['id' => $idA, 'poller_id' => 2, 'path' => 'Remote/replacement'],
		]);
		$pruned = $obsRepo->reconcileTargetIds($returning['remap'], $returning['drop']);

		$result = [
			'poller1_payload'   => $payloadPoller1,
			'poller2_paths'     => array_column($payloadPoller2['plugin_smokeping_target'], 'path'),
			'poller2_counts'    => array_map('count', $payloadPoller2),
			'replicated_tables' => $replicatedTables,
			'reconcile_plan'    => $plan,
			'reconciled'        => $reconciled,
			'idA'               => $idA,
			'idB'               => $idB,
			'idR'               => $idR,
			'obs_after_at_idA'  => $byId[$idA] ?? null,
			'obs_after_at_idB'  => $byId[$idB] ?? null,
			'obs_after_at_idR'  => $byId[$idR] ?? null,
			'pruned'            => $pruned,
			'remaining_ids'     => db_fetch_assoc_prepared(
				'SELECT target_id FROM plugin_smokeping_observation WHERE target_id IN (?, ?)',
				[$idA, $idB]
			),
		];

		break;

	default:
		fwrite(STDERR, "Unknown integration check: $argument\n");
		exit(2);
}
