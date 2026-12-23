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

use Somethingwithproof\Smokeping\SmokeProvisioner;

// Cacti 1.2.32 compares only the name and step when it decides whether to
// reuse a device's data source, so files must never share a name.
test('each RRD file has its own data source name', function () {
	$master = SmokeProvisioner::dataSourceName('smokeping/Europe/paris.rrd');
	$slave  = SmokeProvisioner::dataSourceName('smokeping/Europe/paris~boston.rrd');

	expect($master)->toBe('|host_description| - SmokePing smokeping/Europe/paris.rrd')
		->and($slave)->not->toBe($master);
});

test('an archive does not share its live data source name', function () {
	expect(SmokeProvisioner::dataSourceName('a.rrd', true))->not->toBe(SmokeProvisioner::dataSourceName('a.rrd'));
});

test('long paths keep distinct names that fit with the longest device name', function () {
	$base  = str_repeat('a', 240);
	$one   = SmokeProvisioner::dataSourceName($base . '1.rrd', true);
	$other = SmokeProvisioner::dataSourceName($base . '2.rrd', true);
	$edge  = SmokeProvisioner::dataSourceName(str_repeat('b', 92));
	$fits  = fn (string $name): bool => strlen(str_replace('|host_description|', str_repeat('d', 150), $name)) <= 255;

	expect($one)->not->toBe($other)
		->and($edge)->toContain(str_repeat('b', 92))
		->and($fits($one))->toBeTrue()
		->and($fits($other))->toBeTrue()
		->and($fits($edge))->toBeTrue();
});
