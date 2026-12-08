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

/** Rankings of the latest native probe round, matching SmokePing's four built-in sorters. */
final class SorterCharts {
	/**
	 * Load master measurements for the device and raw graph grants of this viewer.
	 *
	 * @param list<int> $hostIds
	 */
	public static function render(?SmokepingSection $charts, string $selected, ?SmokepingSection $root, array $hostIds, Settings $settings, int $localPoller, string $rraPath, string $urlPath, int $now): void {
		$definitions = self::definitions($charts);
		if (!$definitions || ($selected !== '' && !isset($definitions[$selected]))) {
			print '<p>' . html_escape(__('No matching chart is configured.', 'smokeping')) . '</p>';
			return;
		}

		$targets = (new TargetRepository(false))->mappedTo($hostIds);
		$objects = new ObjectRepository(false);
		$masters = [];
		foreach ($targets as $mapped) {
			$target = $mapped['target'];
			$id = (int) $target->id?->value;
			if ($target->noMasterPoll || $localPoller !== $settings->pollerId || $target->pollerId !== $localPoller) {
				continue;
			}
			$source = $objects->visibleMedianSources($id, $mapped['host_id'])[''] ?? null;
			if ($source === null || $source['state'] !== ObjectRepository::ACTIVE) {
				continue;
			}
			$file = get_data_source_path($source['local_data_id'], true);
			if (is_string($file)) {
				$masters[$id] = ['graph' => $source['local_graph_id'], 'file' => $file];
			}
		}
		$reader = $settings->pollerId === $localPoller ? smokeping_rrd_reader() : null;
		$step = (int) ($root?->child('Database')?->value('step') ?? '300');
		try {
			$rounds = self::rounds(array_column($targets, 'target'), $masters, $root?->child('Targets'), $reader, $settings, $rraPath, $now, $step);
		} finally {
			$reader?->close();
		}

		foreach ($definitions as $name => [$section, $sorter]) {
			if ($selected !== '' && $selected !== $name) {
				continue;
			}
			[$kind, $limit] = $sorter;
			$rows = [];
			$ranks = self::rank($rounds, $kind, $selected === '' ? 1 : $limit);
			foreach ($ranks as $i => $entry) {
				$target = $entry['target'];
				$id = (int) $target->id?->value;
				$targetLink = Html::link('smokeping.php', ['target_id' => $id], $target->displayName());
				$image = $urlPath . 'graph_image.php?' . http_build_query([
					'local_graph_id' => $entry['graph'], 'graph_start' => $now - 3600, 'graph_end' => $now,
				]);
				$rows[] = [(string) ($i + 1), $targetLink, self::format($section->value('format'), $entry['value']),
					new RawHtml('<a href="smokeping.php?target_id=' . $id . '"><img loading="lazy" src="' . html_escape($image)
						. '" alt="' . html_escape(__('Last hour for %s', $target->displayName(), 'smokeping')) . '"></a>')];
			}
			Html::table($section->value('title') ?? $name, [__('Rank', 'smokeping'), __('Target', 'smokeping'),
				__('Value', 'smokeping'), __('Master history', 'smokeping')], $rows, __('No targets returned by the sorter.', 'smokeping'));
		}
	}

	/** @return array<string,array{SmokepingSection,array{string,int}}> */
	private static function definitions(?SmokepingSection $charts): array {
		$definitions = [];
		foreach ($charts->children ?? [] as $name => $section) {
			$sorter = self::sorter($section->value('sorter') ?? '');
			if ($sorter !== null) {
				$definitions[$name] = [$section, $sorter];
			}
		}
		return $definitions;
	}

	/** Configured name of the charts branch with a localized default. */
	public static function menuTitle(SmokepingSection $charts): string {
		return $charts->value('menu') ?? __('Charts', 'smokeping');
	}

	/** @return array<string, string> Supported chart keys and labels in native menu order. */
	public static function menuLabels(?SmokepingSection $charts): array {
		$labels = [];
		foreach (self::definitions($charts) as $key => [$section]) {
			$labels[$key] = $section->value('menu') ?? (string) $key;
		}
		ksort($labels, SORT_STRING);
		return $labels;
	}

	/** Render the configured chart links in the same key order as the native menu. */
	public static function navigation(?SmokepingSection $charts, string $viewerUrl, int $hostId, bool $active, string $selected): string {
		$labels = self::menuLabels($charts);
		if (!$labels || $charts === null) {
			return '';
		}

		$query = ['action' => 'charts'];
		if ($hostId > 0) {
			$query['host_id'] = $hostId;
		}
		$label = self::menuTitle($charts);
		$menu = '<ul><li>' . Html::link($viewerUrl, $query, $label, $active && $selected === '')->html
			. '<button type="button" class="smokeping-tree-toggle" aria-label="' . html_escape($label)
			. '" aria-expanded="true" aria-controls="smokeping-chart-links">▾</button><ul id="smokeping-chart-links">';
		foreach ($labels as $name => $menuLabel) {
			$menu .= '<li>' . Html::link($viewerUrl, $query + ['chart' => $name], $menuLabel, $active && $name === $selected)->html . '</li>';
		}
		return $menu . '</ul></li></ul>';
	}

	/**
	 * SmokePing 2.8.2 discards sorter cache keys outside its Targets tree,
	 * including slave keys suffixed with "~observer". Keep the same provenance.
	 *
	 * @param list<Target> $targets
	 * @param array<int,array{graph:int,file:string}> $masters Paths of the authorized raw master graph’s median data source.
	 * @return list<array{target:Target,graph:int,update:RrdLastUpdate}>
	 */
	public static function rounds(array $targets, array $masters, ?SmokepingSection $tree, ?RrdReader $reader, Settings $settings, string $rraPath, int $now, int $step): array {
		$rounds = [];
		if ($reader === null || $tree === null || $step < 1) {
			return $rounds;
		}
		foreach ($targets as $target) {
			$id = (int) $target->id?->value;
			if ($target->noMasterPoll || $target->pollerId !== $settings->pollerId || !$target->present || !isset($masters[$id])) {
				continue;
			}
			$file = $masters[$id]['file'];
			if ($file !== $target->path->rrdFile($settings->mountPath) || MountCheck::withinRra($file, $rraPath) !== null) {
				continue;
			}
			$section = $tree;
			foreach (explode('/', $target->path->value) as $part) {
				$section = $section?->child($part);
			}
			if ($section === null || $section->value('nomasterpoll') === 'yes') {
				continue;
			}
			try {
				$update = $reader->lastUpdate($file);
			} catch (\RuntimeException) {
				continue;
			}
			if ($update !== null && !$update->allUnknown() && $update->time >= $now - 2 * $step) {
				$rounds[] = ['target' => $target, 'graph' => $masters[$id]['graph'], 'update' => $update];
			}
		}
		return $rounds;
	}

	/** @return array{string,int}|null */
	public static function sorter(string $config): ?array {
		if (!preg_match('/^(Max|Loss|Median|StdDev)\(entries=>([0-9]+)\)$/D', $config, $match)) {
			return null;
		}
		return [$match[1], (int) $match[2] ?: 3];
	}

	/**
	 * @param list<array{target:Target,graph:int,update:RrdLastUpdate}> $rounds
	 * @return list<array{target:Target,graph:int,value:float}>
	 */
	public static function rank(array $rounds, string $kind, int $limit): array {
		$ranks = [];
		foreach ($rounds as $entry) {
			$ranks[] = ['target' => $entry['target'], 'graph' => $entry['graph'], 'value' => self::value($entry['update'], $kind)];
		}
		usort($ranks, static fn (array $a, array $b): int => ($b['value'] <=> $a['value'])
			?: strcmp($a['target']->path->value, $b['target']->path->value));
		return array_slice($ranks, 0, $limit);
	}

	/** Apply the native sorter to one round of raw ping values, in seconds. */
	public static function value(RrdLastUpdate $update, string $kind): float {
		if ($kind === 'Loss' || $kind === 'Median') {
			return $update->value(strtolower($kind)) ?: -1.0;
		}
		$pings = $update->pingSamples();
		if ($pings === []) {
			return -1.0;
		}
		if ($kind === 'Max') {
			return max($pings) ?: -1.0;
		}
		$mean = array_sum($pings) / count($pings);
		$sum = 0.0;
		foreach ($pings as $ping) {
			$sum += ($ping - $mean) ** 2;
		}
		return sqrt($sum / count($pings));
	}

	/** Apply the configured numeric printf conversion without unbounded field widths. */
	public static function format(?string $format, float $value): string {
		if ($format === null || !preg_match('/^(?:[^%]|%%)*%[-+ 0]?[0-9]{0,2}(?:\.[0-9]{1,2})?[fFeEgGdi](?:[^%]|%%)*$/D', $format)) {
			return sprintf('%f', $value);
		}
		return sprintf($format, $value);
	}
}
