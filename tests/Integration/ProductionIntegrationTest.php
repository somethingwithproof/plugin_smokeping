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

beforeEach(function () {
	lifecycle('reset');
	lifecycle('install');
	lifecycle('enable');
});

afterAll(function () {
	lifecycle('reset');
});

it('executes SQL filtering, ESCAPE wildcards, pagination, and device visibility against real MariaDB', function () {
	$res = lifecycle('integration_checks', 'sql_filtering')['result'];

	expect($res['scoped_total'])->toBe(4)
		->and($res['scoped_probes'])->toBe(['FPing'])
		->and($res['scoped_paths'])->toBe(['Filter/alpha', 'Filter/disabled', 'Filter/gone', 'Filter/unmapped'])
		->and($res['mapped_total'])->toBe(1)
		->and($res['mapped_paths'])->toBe(['Filter/alpha'])
		->and($res['unmapped_total'])->toBe(3)
		->and($res['gone_paths'])->toBe(['Filter/gone'])
		->and($res['escaped_paths'])->toBe(['Filter/alpha'])
		->and($res['page2_total'])->toBe(4)
		->and($res['page2_paths'])->toBe(['Filter/gone', 'Filter/unmapped'])
		->and($res['huge_total'])->toBe(4)
		->and($res['huge_count'])->toBe(0)
		->and($res['dns_paths'])->toBe(['Filter/beta'])
		->and($res['dns_probes'])->toBe(['DNS', 'FPing'])
		->and($res['present_paths'])->toContain('Filter/disabled')
		->and($res['present_paths'])->not->toContain('Filter/gone')
		->and($res['readable_paths'])->not->toContain('Filter/disabled')
		->and($res['readable_paths'])->not->toContain('Filter/gone');
});

it('executes Abilities, Doctor, CasC, and AIP API hooks against real Cacti database tables', function () {
	$res = lifecycle('integration_checks', 'ecosystem_hooks')['result'];

	expect($res['abilities_viewer_perm'])->toBeTrue()
		->and($res['abilities_denied_perm'])->toBeFalse()
		->and($res['abilities_list_paths'])->toContain('Eco/live')
		->and($res['abilities_list_paths'])->not->toContain('Eco/disabled')
		->and($res['abilities_health']['poller_id'])->toBe(1)
		->and($res['abilities_health']['status'])->toBe('ok')
		->and($res['abilities_health']['stale_series'])->toBe(0)
		->and($res['abilities_health']['freshness_breaches'])->toBe(0)
		->and($res['doctor_orphan_status'])->toBe('warn')
		->and($res['doctor_orphan_details'])->toContain('Eco/orphan.rrd')
		->and($res['doctor_orphan_details'])->not->toContain('Eco/disabled.rrd')
		->and($res['doctor_orphan_details'])->not->toContain('__cgi')
		->and($res['doctor_stale_status'])->toBe('ok')
		->and($res['debug_config_redacted'])->toBe('[redacted]')
		->and($res['debug_mount_redacted'])->toBe('[redacted]')
		->and($res['casc_validate_errors'])->toBe([])
		->and($res['casc_plan_count'])->toBeGreaterThan(0)
		->and($res['casc_apply_ok'])->toBeTrue()
		->and($res['casc_after_allowance'])->toBe('95')
		->and($res['api_list_paths'])->toContain('Eco/live')
		->and($res['api_get_path'])->toBe('Eco/live');
});

it('scopes RemoteReplication payloads by poller and reconciles swapped or colliding observation target IDs in MariaDB', function () {
	$res = lifecycle('integration_checks', 'remote_replication')['result'];

	expect($res['poller1_payload'])->toBe([])
		->and($res['poller2_paths'])->toBe(['Remote/alpha', 'Remote/beta', 'Remote/retired'])
		->and($res['poller2_counts'])->toBe([
			'plugin_smokeping_target'  => 3,
			'plugin_smokeping_mapping' => 1,
			'plugin_smokeping_object'  => 1,
			'plugin_smokeping_relink'  => 1,
		])
		->and($res['replicated_tables'])->toBe([
			'plugin_smokeping_target'  => 3,
			'plugin_smokeping_mapping' => 1,
			'plugin_smokeping_object'  => 1,
			'plugin_smokeping_relink'  => 1,
		])
		->and($res['reconciled'])->toBeTrue()
		->and($res['obs_after_at_idA'])->toEqual(['loss' => 4.0, 'median' => 0.022, 'revision' => 'beta'])
		->and($res['obs_after_at_idB'])->toEqual(['loss' => 2.0, 'median' => 0.011, 'revision' => 'alpha'])
		->and($res['obs_after_at_idR'])->toBeNull()
		->and($res['pruned'])->toBeTrue()
		->and($res['remaining_ids'])->toEqual([['target_id' => $res['idB']]]);
});
