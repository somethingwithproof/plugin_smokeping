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

/** Render the median of each permitted observer on one destination graph. */
final class ObserverGraph {
	/** SmokePing detail windows when the imported presentation is unavailable. */
	public const DETAIL = [['3h', '3h'], ['30h', '30h'], ['10d', '10d'], ['360d', '360d']];

	/**
	 * Generate a PNG from configured history windows and the viewer's current graph permissions.
	 *
	 * @param array<int,string> $devices Allowed device IDs and descriptions.
	 */
	public static function image(int $targetId, int $window, array $devices, ?SmokepingSection $config, string $rraPath, int $end): ?string {
		$targets = new TargetRepository(false);
		$hostId = $targets->mappedHost($targetId);
		if ($targetId < 1 || !isset($devices[$hostId])) {
			return null;
		}

		$presentation = $config?->child('Presentation');
		$detail = $presentation?->child('detail');
		$windows = $detail?->table ?: self::DETAIL;
		$section = $window === 0 ? $presentation?->child('overview') : $detail;
		$range = $window === 0 ? ($section?->value('range') ?? '3h') : ($windows[$window - 1][1] ?? '');
		$seconds = ViewPage::duration($range);
		if ($seconds < 1) {
			return null;
		}

		$sources = (new ObjectRepository(false))->visibleMedianSources($targetId, $hostId);
		$width = max(32, min(1600, (int) ($section?->value('width') ?? ($window === 0 ? 300 : 600))));
		$height = max(24, min(600, (int) ($section?->value('height') ?? ($window === 0 ? 72 : 160))));
		$args = ['-', '--imgformat', 'PNG', '--start', (string) max(1, $end - $seconds), '--end', (string) $end,
			'--width', (string) $width, '--height', (string) $height, '--lower-limit', '0', '--vertical-label', 'RTT (ms)'];
		$colors = ['0072B2', 'D55E00', '009E73', 'CC79A7', 'E69F00', '56B4E9'];
		$i = 0;
		// Native SmokePing puts the master first, then the target's configured slaves.
		foreach ($sources === [] ? [] : ($targets->byId($targetId)?->locations() ?? []) as $location) {
			$source = $sources[$location] ?? null;
			if ($source === null) {
				continue;
			}
			$path = get_data_source_path($source['local_data_id'], true);
			if (!is_string($path) || MountCheck::withinRra($path, $rraPath) !== null || !is_readable($path)) {
				continue;
			}
			$slave = $config?->child('Slaves')?->child($location);
			$label = ViewPage::observerName($location, $config);
			$color = $location === '' ? $presentation?->child('overview')?->value('median_color') : $slave?->value('color');
			if (!preg_match('/^[a-f0-9]{6}$/iD', $color ?? '')) {
				$color = $colors[$i % count($colors)];
			}

			// lastupdate reports the actual DS names even before the first known round.
			// A summary file and a raw file have different median and loss units.
			$header = rrdtool_execute('lastupdate ' . cacti_escapeshellarg($path), false, RRDTOOL_OUTPUT_STDOUT);
			$columns = is_string($header) ? (preg_split('/\s+/', trim(strtok(trim($header), "\n") ?: ''), -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
			array_push($args, ...self::series($i, $path, $label, (string) $color, $source['state'] === ObjectRepository::ACTIVE, $columns));
			$i++;
		}
		if ($i === 0) {
			return null;
		}

		$png = rrdtool_execute('graph ' . implode(' ', array_map('cacti_escapeshellarg', $args)), false, RRDTOOL_OUTPUT_GRAPH_DATA);
		return is_string($png) && str_starts_with($png, "\x89PNG\r\n\x1a\n") ? $png : null;
	}

	/**
	 * RRDtool expressions for one observer of a regional comparison. Raw median and ping
	 * slots are seconds. Cacti's summary median is already ms and its loss is already %.
	 *
	 * @param list<string> $columns Data source names of this authorized RRD.
	 * @return list<string>
	 */
	public static function series(int $i, string $path, string $label, string $color, bool $raw, array $columns): array {
		$file = self::field($path);
		$args = ["DEF:v$i=$file:median:AVERAGE"];
		$line = "v$i";
		if ($raw) {
			$line = "ms$i";
			$args[] = "CDEF:$line=v$i,1000,*";
		}
		$args[] = 'LINE2:' . $line . '#' . $color . ':' . self::field($label);
		$seconds = "v$i";
		if (!$raw) {
			$seconds = "sec$i";
			$args[] = "CDEF:$seconds=v$i,1000,/";
		}
		$args[] = "VDEF:avmed$i=$seconds,AVERAGE";
		$args[] = "GPRINT:avmed$i:%5.1lf %ss av md";

		$pings = 0;
		if ($raw) {
			$slots = preg_grep('/^ping[1-9][0-9]*$/D', $columns) ?: [];
			$count = count($slots);
			if ($count > 0 && $count <= max(TemplateInstaller::PINGS)) {
				$expected = array_map(static fn (int $n): string => 'ping' . $n, range(1, $count));
				$pings = array_diff($expected, $slots) === [] ? $count : 0;
			}
		}
		$hasLoss = $raw ? $pings > 0 && in_array('loss', $columns, true) : in_array('loss_pct', $columns, true);
		if ($hasLoss && $raw) {
			$args[] = "DEF:loss$i=$file:loss:AVERAGE";
			$args[] = "CDEF:pct$i=loss$i,$pings,/,100,*";
		} elseif ($hasLoss) {
			$args[] = "DEF:pct$i=$file:loss_pct:AVERAGE";
		}
		$args[] = $hasLoss
			? "GPRINT:pct$i:AVERAGE:%5.1lf %% av ls" : 'COMMENT:n/a av ls';

		if ($pings === 0) {
			$args[] = 'COMMENT:n/a av sd   n/a am/as\l';
			return $args;
		}
		// SmokePing 2.8.2 calc_stddev zero-fills an unknown ping before computing the
		// population mean and SD. Its grouped legend averages the per-round SDs.
		$samples = [];
		$squares = [];
		for ($n = 1; $n <= $pings; $n++) {
			$args[] = "DEF:raw{$i}p$n=$file:ping$n:AVERAGE";
			$sample = "p{$i}n$n";
			$args[] = "CDEF:$sample=raw{$i}p$n,UN,0,raw{$i}p$n,IF";
			$samples[] = $sample;
			$squares[] = "$sample,mean$i,-,DUP,*";
		}
		$args[] = "CDEF:mean$i=" . implode(',', $samples) . str_repeat(',+', $pings - 1) . ",$pings,/";
		$args[] = "CDEF:sd$i=" . implode(',', $squares) . str_repeat(',+', $pings - 1) . ",$pings,/,SQRT";
		$args[] = "VDEF:avsd$i=sd$i,AVERAGE";
		$args[] = "CDEF:ratio$i=$line,POP,avsd$i,0,EQ,UNKN,avmed$i,avsd$i,/,IF";
		$args[] = "GPRINT:avsd$i:%5.1lf %ss av sd";
		$args[] = "GPRINT:ratio$i:AVERAGE:%5.1lf am/as\\l";
		return $args;
	}

	/** Escape a single RRDtool graph field before the whole argument is quoted for Cacti. */
	private static function field(string $value): string {
		return str_replace(['\\', ':', "\r", "\n"], ['\\\\', '\\:', '', ''], $value);
	}
}
