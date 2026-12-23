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

use Somethingwithproof\Smokeping\CactiObjectRepository;
use Somethingwithproof\Smokeping\LossColors;
use Somethingwithproof\Smokeping\ObjectRepository;
use Somethingwithproof\Smokeping\Settings;
use Somethingwithproof\Smokeping\SmokeProvisioner;
use Somethingwithproof\Smokeping\TargetActions;
use Somethingwithproof\Smokeping\TargetRepository;
use Somethingwithproof\Smokeping\FixedClock;

/**
 * Confirm a proposal from target 1 to target 2, both on device 7, whose smoke
 * data source already moved and whose summary is data source 42.
 */
function summary_relink(?string $fail): Somethingwithproof\Smokeping\ActionOutcome {
	$dir = sys_get_temp_dir() . '/summary-relink-' . getmypid();

	if (!is_dir($dir)) {
		mkdir($dir);
	}

	touch($dir . '/utility.php');

	$GLOBALS['__smokeping_db_exec']    = [];
	$GLOBALS['__smokeping_pushed_out'] = [];
	$GLOBALS['__smokeping_db_fail']    = $fail;
	$GLOBALS['__smokeping_db_cell']    = 7;
	$GLOBALS['__smokeping_db_row']     = static fn (string $sql, array $params): array => match (true) {
		str_contains($sql, 'plugin_smokeping_relink') => ['old_target_id' => 1, 'new_target_id' => 2],
		str_contains($sql, 'plugin_smokeping_target') => ['id' => $params[0], 'poller_id' => 1, 'path' => 'Europe/t' . $params[0], 'host' => 't.example', 'step' => 300, 'pings' => 20, 'present' => 1],
		default                                       => [],
	};
	$GLOBALS['__smokeping_db_assoc']   = static fn (string $sql, array $params): array => match (true) {
		str_contains($sql, 'SELECT location, local_data_id') => [['location' => '', 'local_data_id' => 42]],
		str_contains($sql, 'SELECT DISTINCT host_id')        => [['host_id' => 7]],
		default                                              => [],
	};

	$settings    = Settings::fromRow(['smokeping_poller_id' => '1', 'smokeping_mount_path' => '/rra/smokeping'], '/rra');
	$objects     = new ObjectRepository(false);
	$cacti       = new CactiObjectRepository(false);
	$clock       = new FixedClock(1700001000);
	$provisioner = new SmokeProvisioner($settings, '/rra', $dir, false, $objects, $cacti, $clock, null, LossColors::Current);

	try {
		return (new TargetActions($provisioner, new TargetRepository(false), $objects, $cacti, $dir, $clock))->relink(55, 1, 1);
	} finally {
		unlink($dir . '/utility.php');
		rmdir($dir);
	}
}

/**
 * How many statements that ran contain this text.
 */
function summary_relink_ran(string $needle): int {
	return count(array_filter($GLOBALS['__smokeping_db_exec'], static fn (array $call): bool => str_contains($call['sql'], $needle)));
}

describe('Re-linking a summary data source', function () {
	afterEach(function () {
		$GLOBALS['__smokeping_db_fail']  = null;
		$GLOBALS['__smokeping_db_cell']  = 0;
		$GLOBALS['__smokeping_db_row']   = [];
		$GLOBALS['__smokeping_db_assoc'] = [];
		$GLOBALS['__smokeping_db_exec']  = [];
	});

	it('leaves the proposal open when the database refuses the change', function (string $refused) {
		$outcome = summary_relink($refused);

		expect($outcome->skipped)->toBe(['The database refused the change. Try again.'])
			->and($outcome->done)->toBe([])
			->and(summary_relink_ran($refused))->toBe(1)
			->and(summary_relink_ran('UPDATE plugin_smokeping_relink'))->toBe(0)
			->and(summary_relink_ran('DELETE FROM plugin_smokeping_mapping'))->toBe(0)
			->and($GLOBALS['__smokeping_pushed_out'])->toBe([]);

		// A summary is found again by its old target, so it must keep that
		// target until its series has changed.
		if ($refused === 'UPDATE data_input_data') {
			expect(summary_relink_ran('UPDATE plugin_smokeping_object SET target_id'))->toBe(0);
		}
	})->with([
		'its series'     => ['UPDATE data_input_data'],
		'its new target' => ['UPDATE plugin_smokeping_object SET target_id'],
	]);

	it('accepts the proposal once the summary has moved', function () {
		$outcome = summary_relink(null);

		expect($outcome->skipped)->toBe([])
			->and(summary_relink_ran('UPDATE plugin_smokeping_relink'))->toBe(1)
			->and(summary_relink_ran('DELETE FROM plugin_smokeping_mapping'))->toBe(1)
			->and($GLOBALS['__smokeping_pushed_out'])->toBe([42]);
	});
});
