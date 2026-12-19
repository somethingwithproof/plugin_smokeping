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

// The version INFO declares, which Cacti records as the installed version.
define('SMOKEPING_VERSION', (string) (parse_ini_file(dirname(__DIR__, 2) . '/INFO', true)['info']['version'] ?? ''));

const SMOKEPING_TABLES = [
	'plugin_smokeping_health',
	'plugin_smokeping_mapping',
	'plugin_smokeping_object',
	'plugin_smokeping_observation',
	'plugin_smokeping_relink',
	'plugin_smokeping_target',
];

const SMOKEPING_HOOKS = ['abilities_register', 'api_device_save', 'api_register_resources', 'auth_alternate_realms', 'casc_register_providers', 'config_arrays', 'config_settings', 'data_source_remove', 'device_action_array', 'device_action_execute', 'device_action_prepare', 'device_remove', 'doctor_register_checks', 'doctor_register_debug_info', 'draw_navigation_text', 'graph_buttons', 'graph_buttons_thumbnails', 'poller_bottom', 'poller_finishing', 'poller_top', 'replicate_out', 'top_graph_header_tabs', 'top_graph_jquery_function', 'top_header_tabs'];

beforeEach(function () {
	lifecycle('reset');
});

afterEach(function () {
	lifecycle('show_templates');
});

afterAll(function () {
	lifecycle('reset');
});

it('installs fresh with tracked tables, hooks, and three realms, leaving the plugin disabled', function () {
	$state = lifecycle('install');

	expect($state['plugin']['status'])->toEqual('4')
		->and($state['plugin']['version'])->toEqual(SMOKEPING_VERSION)
		->and($state['schema'])->toEqual('7')
		->and(array_keys($state['tables']))->toBe(SMOKEPING_TABLES)
		->and($state['tracked'])->toBe(SMOKEPING_TABLES)
		->and(array_keys($state['hooks']))->toBe(SMOKEPING_HOOKS)
		->and($state['realms'])->toEqual([
			'smokeping.php' => 'SmokePing View',
			'smokeping_inventory.php,smokeping_health.php,smokeping_config.php,smokeping_import.php' => 'SmokePing Admin',
			'smokeping_operator.php' => 'SmokePing Operator',
		])
		->and($state['admin'])->toBe(2);

	// Only Cacti's configuration hooks are live before the plugin is enabled.
	expect($state['hooks']['poller_bottom'])->toEqual('0')
		->and($state['hooks']['draw_navigation_text'])->toEqual('0');
});

it('enables and disables through core, stopping the poller hook on disable', function () {
	lifecycle('install');

	$enabled = lifecycle('enable');
	expect($enabled['plugin']['status'])->toEqual('1')
		->and(array_values(array_unique(array_map('strval', $enabled['hooks']))))->toBe(['1']);

	$disabled = lifecycle('disable');
	expect($disabled['plugin']['status'])->toEqual('4')
		->and($disabled['hooks']['poller_bottom'])->toEqual('4');
});

it('passes core\'s remote-collector gate for every poller hook, so the reader can start there', function () {
	// Cacti runs poller_bottom on a poller other than 1 only for plugins
	// whose INFO declares remote_poller:1 (#86). Without it the reader never
	// starts on a remote collector.
	lifecycle('install');
	lifecycle('enable');

	$remote = lifecycle('remote_hooks', '2');

	expect($remote['result'])->toBe(['poller_top' => true, 'poller_bottom' => true, 'poller_finishing' => true]);
});

it('upgrades from an older recorded version and is idempotent on repeated runs', function () {
	lifecycle('install');
	lifecycle('seed');
	lifecycle('set_version', '0.0');

	$first = lifecycle('upgrade');
	expect($first['result'])->toBeTrue()
		->and($first['plugin']['version'])->toEqual(SMOKEPING_VERSION);

	$second = lifecycle('upgrade');
	$third  = lifecycle('upgrade');

	foreach ([$second, $third] as $run) {
		expect($run['result'])->toBeTrue()
			->and($run['tables'])->toBe($first['tables'])
			->and($run['hooks'])->toBe($first['hooks'])
			->and($run['realms'])->toBe($first['realms'])
			->and($run['tracked'])->toBe(SMOKEPING_TABLES);
	}

	expect($first['tables']['plugin_smokeping_target'])->toBe(1);
});

it('imports the templates once, and install, upgrade, and re-import leave one copy of each', function () {
	lifecycle('remove_templates');

	$first = lifecycle('install');

	// One device template; a graph and a data template for each of 5, 10, 20, and 30 pings.
	// The device template lists no graph template: Cacti would create a graph
	// with no data source for each one on every new SmokePing device.
	expect($first['templates']['host'])->toBe(1)
		->and($first['templates']['graph'])->toBe(8)
		->and($first['templates']['data'])->toBe(4)
		->and($first['templates']['linked'])->toBe(0)
		->and($first['templates']['version'])->toEqual('5');

	// An upgrade removes the links an earlier template file left.
	lifecycle('link_templates');
	$upgraded = lifecycle('forget_templates');
	$again    = lifecycle('upgrade');

	expect($again['result'])->toBeTrue()
		->and($again['templates'])->toBe($first['templates']);

	// Re-importing with nothing forgotten changes nothing either.
	$third = lifecycle('upgrade');
	expect($third['templates'])->toBe($first['templates']);
});

it('records a failed template import once instead of retrying it on every request', function () {
	lifecycle('remove_templates');
	lifecycle('hide_templates');

	$first = lifecycle('install');
	$errors = $first['templates']['import_errors'];

	expect($first['templates']['host'])->toBe(0)
		->and(json_decode($first['templates']['failure'], true)['message'])->toContain('missing or empty')
		->and($first['plugin']['version'])->toEqual(SMOKEPING_VERSION);

	// Many later requests neither retry nor log again.
	for ($i = 0; $i < 5; $i++) {
		$run = lifecycle('upgrade');
	}

	expect($run['result'])->toBeTrue()
		->and($run['templates']['import_errors'])->toBe($errors);

	// The file is back, but the same plugin version does not retry by itself.
	lifecycle('show_templates');
	$still = lifecycle('upgrade');
	expect($still['templates']['host'])->toBe(0);

	// A different plugin version retries.
	$failure = json_decode($still['templates']['failure'], true);
	$failure['plugin'] = '0.0';
	lifecycle('set_setting', 'smokeping_templates_failure=' . json_encode($failure));
	$upgraded = lifecycle('upgrade');
	expect($upgraded['templates']['host'])->toBe(1)
		->and($upgraded['templates']['failure'])->toBe('');
});

it('retries a failed template import on an explicit request and clears the record', function () {
	lifecycle('remove_templates');
	lifecycle('hide_templates');

	lifecycle('install');
	lifecycle('show_templates');

	$retried = lifecycle('retry_templates');

	expect($retried['templates']['host'])->toBe(1)
		->and($retried['templates']['failure'])->toBe('');
});

it('keeps the imported templates through uninstall and restores them when an operator removed them', function () {
	$installed = lifecycle('install');
	$after     = lifecycle('uninstall');

	expect($after['templates']['graph'])->toBe(8);

	lifecycle('remove_templates');
	$state = lifecycle('install');

	expect($state['templates'])->toBe($installed['templates']);
});

it('finishes an upgrade that was interrupted after creating only some tables', function () {
	lifecycle('install');
	lifecycle('seed');
	lifecycle('drop_table', 'plugin_smokeping_health');
	lifecycle('drop_table', 'plugin_smokeping_relink');
	lifecycle('set_schema', '0');
	lifecycle('set_version', '0.0');

	$state = lifecycle('upgrade');

	expect($state['result'])->toBeTrue()
		->and(array_keys($state['tables']))->toBe(SMOKEPING_TABLES)
		->and($state['tables']['plugin_smokeping_target'])->toBe(1)
		->and($state['schema'])->toEqual('7')
		->and($state['plugin']['version'])->toEqual(SMOKEPING_VERSION);
});

it('removes the Perl settings of schema 2 on upgrade and keeps the others', function () {
	lifecycle('install');
	lifecycle('set_setting', 'smokeping_perl_binary=/usr/bin/perl');
	lifecycle('set_setting', 'smokeping_lib_dir=/usr/share/smokeping');
	lifecycle('set_setting', 'smokeping_config_file=/etc/smokeping/config-kept');
	lifecycle('set_schema', '2');

	$state = lifecycle('upgrade');
	$left  = lifecycle('query', "SELECT name FROM settings WHERE name IN ('smokeping_perl_binary', 'smokeping_lib_dir', 'smokeping_config_file') ORDER BY name");

	expect($state['result'])->toBeTrue()
		->and($state['schema'])->toEqual('7')
		->and(array_column(array_filter($left, 'is_array'), 'name'))->toBe(['smokeping_config_file']);
});

it('adds the sizing columns on upgrade from schema 3 and adopts each smoke graph\'s limit', function () {
	lifecycle('install');
	lifecycle('seed');
	lifecycle('seed_sized_graph');
	lifecycle('set_schema', '3');

	$state = lifecycle('upgrade');
	$rows  = lifecycle('query', 'SELECT state, sized_limit, sized_at FROM plugin_smokeping_object WHERE local_graph_id = 990001 ORDER BY state');

	expect($state['result'])->toBeTrue()
		->and($state['schema'])->toEqual('7')
		->and(array_values(array_filter($rows, 'is_array')))->toEqual([
			['state' => 'active', 'sized_limit' => '0.25', 'sized_at' => '0'],
			['state' => 'summary', 'sized_limit' => '', 'sized_at' => '0'],
		]);
});

it('adds the probe description and template version and failure columns on upgrade from schema 4', function () {
	lifecycle('install');
	lifecycle('seed');
	lifecycle('seed_sized_graph');
	lifecycle('drop_column', 'plugin_smokeping_target:probe_desc');
	lifecycle('drop_column', 'plugin_smokeping_object:template_version');
	lifecycle('drop_column', 'plugin_smokeping_object:template_failed');
	lifecycle('set_schema', '4');

	$state   = lifecycle('upgrade');
	$columns = lifecycle('query', "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('probe_desc', 'template_version', 'template_failed') ORDER BY TABLE_NAME, COLUMN_NAME");
	$rows    = lifecycle('query', 'SELECT state, template_version, template_failed FROM plugin_smokeping_object WHERE local_graph_id = 990001 ORDER BY state');

	// Graphs made before schema 5 are behind every template version, so the
	// poller brings them to the installed templates.
	expect($state['result'])->toBeTrue()
		->and($state['schema'])->toEqual('7')
		->and(array_values(array_filter($columns, 'is_array')))->toEqual([
			['t' => 'plugin_smokeping_object', 'c' => 'template_failed'],
			['t' => 'plugin_smokeping_object', 'c' => 'template_version'],
			['t' => 'plugin_smokeping_target', 'c' => 'probe_desc'],
		])
		->and(array_values(array_filter($rows, 'is_array')))->toEqual([
			['state' => 'active', 'template_version' => '0', 'template_failed' => '0'],
			['state' => 'summary', 'template_version' => '0', 'template_failed' => '0'],
		]);
});

it('adds the alerts column on upgrade from schema 5', function () {
	lifecycle('install');
	lifecycle('seed');
	lifecycle('drop_column', 'plugin_smokeping_target:alerts');
	lifecycle('set_schema', '5');

	$state   = lifecycle('upgrade');
	$columns = lifecycle('query', "SELECT COLUMN_NAME AS c, COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'plugin_smokeping_target' AND COLUMN_NAME = 'alerts'");

	expect($state['result'])->toBeTrue()
		->and($state['schema'])->toEqual('7')
		->and(array_values(array_filter($columns, 'is_array')))->toEqual([['c' => 'alerts', 'd' => "''"]]);
});

it('adds the SmokePing version column on upgrade from schema 6, and keeps graphs of templates version 3 current', function () {
	lifecycle('install');
	lifecycle('seed');
	lifecycle('seed_sized_graph');
	lifecycle('drop_column', 'plugin_smokeping_health:smokeping_version');
	lifecycle('set_schema', '6');
	lifecycle('set_template_version', '990001:3');

	$state   = lifecycle('upgrade');
	$columns = lifecycle('query', "SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'plugin_smokeping_health' AND COLUMN_NAME = 'smokeping_version'");
	$rows    = lifecycle('query', 'SELECT DISTINCT template_version FROM plugin_smokeping_object WHERE local_graph_id = 990001');

	expect($state['result'])->toBeTrue()
		->and($state['schema'])->toEqual('7')
		->and(array_values(array_filter($columns, 'is_array')))->toEqual([['c' => 'smokeping_version']])
		->and(array_values(array_filter($rows, 'is_array')))->toEqual([['template_version' => '4']]);
});

it('refuses a schema newer than the code and leaves the recorded version alone', function () {
	lifecycle('install');
	lifecycle('set_schema', '99');
	lifecycle('set_version', '0.0');

	$state = lifecycle('upgrade');

	expect($state['result'])->toBeFalse()
		->and($state['plugin']['version'])->toEqual('0.0')
		->and($state['schema'])->toEqual('99');
});

it('drops tracked tables on uninstall by default, and keeps them when configured', function () {
	lifecycle('install');
	lifecycle('seed');

	$dropped = lifecycle('uninstall');
	expect($dropped['plugin'])->toBeEmpty()
		->and($dropped['tables'])->toBe([])
		->and($dropped['hooks'])->toBe([])
		->and($dropped['realms'])->toBe([])
		->and($dropped['schema'])->toBeEmpty();

	lifecycle('install');
	lifecycle('seed');
	lifecycle('set_setting', 'smokeping_uninstall_keep_tables=on');

	$kept = lifecycle('uninstall');
	expect(array_keys($kept['tables']))->toBe(SMOKEPING_TABLES)
		->and($kept['tables']['plugin_smokeping_target'])->toBe(1)
		->and($kept['tracked'])->toBe([])
		->and($kept['realms'])->toBe([]);

	// A reinstall reuses the kept tables and their rows.
	$reinstalled = lifecycle('install');
	expect($reinstalled['plugin']['status'])->toEqual('4')
		->and($reinstalled['tables']['plugin_smokeping_target'])->toBe(1);
});

it('leaves SmokePing RRD files byte-identical across install, uninstall, and reinstall', function () {
	$cacti = rtrim((string) getenv('CACTI_PATH'), '/');
	$dir   = $cacti . '/rra/smokeping-lifecycle-' . getmypid();
	$rrd   = $dir . '/Fixture/target.rrd';

	mkdir(dirname($rrd), 0755, true);
	exec('rrdtool create ' . escapeshellarg($rrd) . ' --step 300 --start 1700000000 DS:loss:GAUGE:600:0:20 DS:median:GAUGE:600:0:180 RRA:AVERAGE:0.5:1:10', $out, $rc);
	expect($rc)->toBe(0);

	$before = hash_file('sha256', $rrd);

	lifecycle('install');
	lifecycle('set_setting', 'smokeping_mount_path=' . $dir);
	lifecycle('enable');
	lifecycle('disable');
	lifecycle('uninstall');
	lifecycle('install');
	lifecycle('uninstall');

	expect(hash_file('sha256', $rrd))->toBe($before);

	unlink($rrd);
	rmdir(dirname($rrd));
	rmdir($dir);
});

it('preserves old grants and resolves the three roles through Cacti including groups', function () {
	lifecycle('install');
	lifecycle('enable');
	$roles = lifecycle('operator_roles')['result'];
	expect($roles['ids_preserved'])->toBeTrue()
		->and($roles['viewer_grants'])->toBe([$roles['expected_view']])
		->and($roles['hook_enabled'])->toBe(1)
		->and($roles['viewer'])->toBe([true, false, false])
		->and($roles['operator'])->toBe([true, true, false])
		->and($roles['admin'])->toBe([true, true, true])
		->and($roles['revoked'])->toBe([false, false, false])
		->and($roles['group_operator'])->toBe([true, true, false])
		->and($roles['disabled_group'])->toBe([false, false, false])
		->and($roles['first_request']['viewer'])->toBe([[true, true, true], [true, false, true], [false, false, true]])
		->and($roles['first_request']['operator'])->toBe([[true, true, true], [true, true, true], [false, false, true]])
		->and($roles['first_request']['admin'])->toBe([[true, true, true], [true, true, true], [false, true, true]])
		->and($roles['first_request']['revoked'])->toBe([false, false, false])
		->and($roles['disabled_user'])->toBe([false, false, false]);
});
