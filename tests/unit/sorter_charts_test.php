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

use Somethingwithproof\Smokeping\RrdLastUpdate;
use Somethingwithproof\Smokeping\RrdReader;
use Somethingwithproof\Smokeping\Settings;
use Somethingwithproof\Smokeping\SmokepingSection;
use Somethingwithproof\Smokeping\SorterCharts;
use Somethingwithproof\Smokeping\Target;

it('calculates each native sorter from the latest probe round in seconds', function () {
	$round = new RrdLastUpdate(1200, ['loss' => 0.0, 'median' => 0.24, 'ping1' => 0.1, 'ping2' => null, 'ping3' => 0.3]);
	expect(SorterCharts::value($round, 'Loss'))->toBe(-1.0)
		->and(SorterCharts::value($round, 'Median'))->toBe(0.24)
		->and(SorterCharts::value($round, 'Max'))->toBe(0.3)
		->and(SorterCharts::value($round, 'StdDev'))->toEqualWithDelta(0.1, 1e-12);
	$lost = new RrdLastUpdate(1200, ['loss' => 3.0, 'median' => null, 'ping1' => null]);
	expect(SorterCharts::value($lost, 'Loss'))->toBe(3.0)
		->and(SorterCharts::value($lost, 'Median'))->toBe(-1.0)
		->and(SorterCharts::value($lost, 'Max'))->toBe(-1.0)
		->and(SorterCharts::value($lost, 'StdDev'))->toBe(-1.0)
		->and(SorterCharts::value(new RrdLastUpdate(1200, ['ping1' => 0.0]), 'StdDev'))->toBe(0.0);
});

it('ranks only native masters with an authorized raw graph and current measurement', function () {
	$settings = Settings::fromRow(['smokeping_mount_path' => sys_get_temp_dir() . '/data'], sys_get_temp_dir());
	$tree = new SmokepingSection('Targets', 'Targets', 'Targets', 0);
	$tree->children['Sites'] = $sites = new SmokepingSection('Sites', 'Targets/*', 'Targets/Sites', 1);
	$targets = [];
	$graphs = [];
	foreach (['open', 'hidden', 'remote', 'otherPoller', 'old', 'new', 'deleted', 'tie', 'top', 'relinked'] as $i => $name) {
		$id = $i + 1;
		$targets[] = Target::fromRow(['id' => $id, 'path' => 'Sites/' . $name, 'present' => 1,
			'nomasterpoll' => (int) ($name === 'remote'), 'poller_id' => $name === 'otherPoller' ? 2 : 1]);
		if ($name !== 'deleted') {
			$sites->children[$name] = new SmokepingSection($name, 'Targets/*', 'Targets/Sites/' . $name, 2);
		}
		if ($name !== 'hidden') {
			$graphs[$id] = ['graph' => $id, 'file' => $settings->mountPath . '/Sites/' . ($name === 'relinked' ? 'another' : $name) . '.rrd'];
		}
	}
	$reader = new class implements RrdReader {
		/** @var list<string> */
		public array $files = [];
		public function lastUpdate(string $file): ?RrdLastUpdate {
			$this->files[] = $file;
			$name = basename($file, '.rrd');
			return new RrdLastUpdate($name === 'old' ? 599 : 1000, ['median' => match ($name) {
				'new' => null, 'top' => 2.0, default => 1.0,
			}]);
		}
		public function maxMedian(string $file, int $seconds): ?float { return null; }
		public function close(): void {}
	};
	$rounds = SorterCharts::rounds($targets, $graphs, $tree, $reader, $settings, sys_get_temp_dir(), 1000, 200);
	expect(array_column($rounds, 'graph'))->toBe([1, 8, 9])
		->and(array_map('basename', $reader->files))->toBe(['open.rrd', 'old.rrd', 'new.rrd', 'tie.rrd', 'top.rrd'])
		->and(array_column(SorterCharts::rank($rounds, 'Median', 2), 'graph'))->toBe([9, 1]);
});

it('uses configured native entry counts and numeric labels', function () {
	expect(SorterCharts::sorter('Max(entries=>5)'))->toBe(['Max', 5])
		->and(SorterCharts::sorter('StdDev(entries=>0)'))->toBe(['StdDev', 3])
		->and(SorterCharts::sorter('Custom(entries=>4)'))->toBeNull()
		->and(SorterCharts::format('Packets Lost %f', -1))->toBe('Packets Lost -1.000000')
		->and(SorterCharts::format('RTT %.3f seconds', 0.456789))->toBe('RTT 0.457 seconds');
});

it('links only supported chart types under the configured Cacti path and preserves device scope', function () {
	$charts = new SmokepingSection('charts', 'Presentation/charts', 'Presentation/charts', 1);
	$charts->vars['menu'] = 'Charts & rankings';
	foreach (['median' => 'Median', 'loss' => 'Loss', 'custom' => 'Unknown'] as $key => $sorter) {
		$section = new SmokepingSection($key, 'Presentation/charts/*', 'Presentation/charts/' . $key, 2);
		$section->vars = ['menu' => $sorter, 'sorter' => $sorter . '(entries=>4)'];
		$charts->children[$key] = $section;
	}

	$html = SorterCharts::navigation($charts, '/cacti/plugins/smokeping/smokeping.php', 23, true, 'median');
	expect($html)->toContain('Charts &amp; rankings', '/cacti/plugins/smokeping/smokeping.php?action=charts&amp;host_id=23&amp;chart=median" aria-current="page"')
		->and($html)->not->toContain('chart=custom')
		->and(strpos($html, 'chart=loss'))->toBeLessThan(strpos($html, 'chart=median'))
		->and(SorterCharts::navigation(null, '/cacti/plugins/smokeping/smokeping.php', 0, false, ''))->toBe('');
});
