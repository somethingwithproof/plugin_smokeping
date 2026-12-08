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

use Somethingwithproof\Smokeping\ObserverGraph;

it('preserves the median and labels unavailable raw statistics when the bound file lacks round samples', function () {
	$args = ObserverGraph::series(0, '/file.rrd', 'North: East', '112233', true, ['median', 'loss', 'ping1', 'ping3']);
	expect($args)->toContain('LINE2:ms0#112233:North\\: East', 'COMMENT:n/a av ls', 'COMMENT:n/a av sd   n/a am/as\l');
	expect(implode(' ', $args))->not->toContain(':ping3:AVERAGE', 'GPRINT:ratio');
});

it('computes native grouped-window values from two real RRD rounds, including a lost sample', function () {
	$tool = trim((string) shell_exec('command -v rrdtool'));
	if ($tool === '') {
		$this->markTestSkipped('RRDtool is required for the graph calculation.');
	}
	$dir = sys_get_temp_dir() . '/observer-legend-' . bin2hex(random_bytes(6));
	mkdir($dir);
	$run = static function (array $args) use ($tool): array {
		$output = [];
		exec(implode(' ', array_map('escapeshellarg', [$tool, ...$args])) . ' 2>&1', $output, $status);
		expect($status)->toBe(0, implode("\n", $output));
		return $output;
	};
	$start = 1700000040;
	try {
		$cols = ['median', 'loss', 'ping1', 'ping2', 'ping3', 'ping4', 'ping5'];
		$summary = ['median', 'loss_pct'];
		foreach ([['raw', $cols], ['summary', $summary]] as [$name, $columns]) {
			$rrd = "$dir/$name.rrd";
			$run(['create', $rrd, '--start', (string) $start, '--step', '60',
				...array_map(fn ($column) => "DS:$column:GAUGE:120:0:U", $columns), 'RRA:AVERAGE:0.5:1:20']);
		}
		$run(['update', "$dir/raw.rrd", ($start + 60) . ':0.003:0:0.001:0.002:0.003:0.004:0.005', ($start + 120) . ':0.005:1:0.002:0.004:0.006:0.008:U']);
		$run(['update', "$dir/summary.rrd", ($start + 60) . ':3:0', ($start + 120) . ':5:20']);
		$raw = ObserverGraph::series(0, "$dir/raw.rrd", 'Raw', '2255AA', true, $cols);
		$limited = ObserverGraph::series(1, "$dir/summary.rrd", 'Summary', 'AA5522', false, $summary);
		expect($limited)->toContain('COMMENT:n/a av sd   n/a am/as\l');
		$results = $run(['graph', "$dir/comparison.png", '--start', (string) $start, '--end', (string) ($start + 120),
			...$raw, ...$limited, 'PRINT:avmed0:%.6lf', 'PRINT:pct0:AVERAGE:%.6lf', 'PRINT:avsd0:%.6lf',
			'PRINT:ratio0:AVERAGE:%.6lf', 'PRINT:avmed1:%.6lf', 'PRINT:pct1:AVERAGE:%.6lf']);
		expect(file_get_contents("$dir/comparison.png", false, null, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
		// [1,2,3,4,5] and [2,4,6,8,0] ms. Native zero-fills the lost slot in the latter round.
		// RRDtool includes the unknown guard sample at the graph boundary. Native
		// zero-fills its five slots as well, so the displayed mean SD includes a third, zero SD.
		$sd = (sqrt(2) + sqrt(8)) / 3;
		$actual = array_map('floatval', array_slice($results, 1));
		expect($actual)->toHaveCount(6);
		foreach ([0.004, 10, $sd / 1000, 4 / $sd, 0.004, 10] as $index => $expected) {
			expect(abs($actual[$index] - $expected))->toBeLessThan(0.000001);
		}
	} finally {
		foreach (glob("$dir/*") ?: [] as $file) {
			unlink($file);
		}
		rmdir($dir);
	}
});
