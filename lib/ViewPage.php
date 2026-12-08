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
 * Latest measurement state of the mapped targets on devices the user may see,
 * with filter bar, pagination, and shared structured rows for CSV export.
 */
final class ViewPage {
	/** Clock property. */
	private readonly Clock $clock;

	/** Canonical viewer entry point, including Cacti's installation prefix. */
	private readonly string $viewerUrl;

	/**
	 * Create a new ViewPage instance.
	 *
	 * @param TargetRepository $targets Targets.
	 * @param ObservationRepository $observations Observations.
	 * @param FreshnessEvaluator $evaluator Evaluator.
	 * @param DeviceMaintenance $maintenance Maintenance.
	 * @param Clock|null $clock Clock.
	 */
	public function __construct(
		private readonly TargetRepository $targets,
		private readonly ObservationRepository $observations,
		private readonly FreshnessEvaluator $evaluator,
		private readonly DeviceMaintenance $maintenance,
		?Clock $clock = null,
		private readonly string $urlPath = '../../',
		private readonly string $corePath = '',
	) {
		$this->clock = $clock ?? new SystemClock();
		$this->viewerUrl = $this->urlPath . 'plugins/smokeping/smokeping.php';
	}

	/**
	 * Build filtered, permission-checked target state rows shared between the
	 * HTML table and CSV export. Uses SummaryValues so exported numbers match
	 * polled summary data sources.
	 *
	 * @param array<int, string> $devices allowed host id => description
	 * @return list<array{
	 *     path: string,
	 *     name: string,
	 *     host: string,
	 *     probe: string,
	 *     device: string,
	 *     host_id: int,
	 *     location: string,
	 *     median_ms: ?float,
	 *     loss_pct: ?float,
	 *     age_seconds: ?int,
	 *     freshness: string,
	 *     condition: string,
	 *     in_maintenance: bool,
	 *     observation: ?Observation,
	 *     target: Target
	 * }>
	 */
	public function rows(array $devices, ?TargetFilter $filter = null): array {
		return $this->buildViewData($devices, $filter ?? new TargetFilter())['rows'];
	}

	/**
	 * Build filtered rows together with the full list of available probes from
	 * all permission-checked targets before applying active filters.
	 *
	 * @param array<int, string> $devices allowed host id => description
	 * @param list<array{target: Target, host_id: int}>|null $mapped Permitted target mappings shared with the sidebar.
	 * @return array{
	 *     rows: list<array{
	 *         path: string,
	 *         name: string,
	 *         host: string,
	 *         probe: string,
	 *         device: string,
	 *         host_id: int,
	 *         location: string,
	 *         median_ms: ?float,
	 *         loss_pct: ?float,
	 *         age_seconds: ?int,
	 *         freshness: string,
	 *         condition: string,
	 *         in_maintenance: bool,
	 *         observation: ?Observation,
	 *         target: Target
	 *     }>,
	 *     groups: array<string,array<int,string>>,
	 *     probes: list<string>
	 * }
	 */
	private function buildViewData(array $devices, TargetFilter $filter, ?array $mapped = null): array {
		$mapped ??= $this->targets->mappedTo(array_keys($devices));
		$mapped = array_filter($mapped, static function (array $entry) use ($devices, $filter): bool {
			$path = $entry['target']->path->value;
			return isset($devices[$entry['host_id']]) && ($filter->section === '' || $path === $filter->section || str_starts_with($path, $filter->section . '/'));
		});
		$observations = $this->observations->forTargets(array_values(array_map(fn (array $m) => (int) $m['target']->id?->value, $mapped)));
		$calculator   = new SummaryCalculator($this->evaluator, $this->clock);
		$searchLower  = strtolower($filter->search);
		$probes       = [];
		$groups       = [];
		$result       = [];

		foreach ($mapped as $entry) {
			$target = $entry['target'];
			$device = $devices[$entry['host_id']] ?? '';

			$folder = dirname($target->path->value);
			$groups[$folder === '.' ? '' : $folder][(int) $target->id?->value] = $target->menu !== '' ? $target->menu : $target->displayName();

			if ($filter->targetId !== 0 && $filter->targetId !== $target->id?->value) {
				continue;
			}

			if ($target->probe !== '') {
				$probes[$target->probe] = true;
			}

			if ($filter->probe !== '' && $target->probe !== $filter->probe) {
				continue;
			}

			if ($searchLower !== '') {
				$haystack = strtolower($target->path->value . ' ' . $target->displayName() . ' ' . $target->host . ' ' . $device);

				if (!str_contains($haystack, $searchLower)) {
					continue;
				}
			}

			$inMaintenance = $this->maintenance->inMaintenance($entry['host_id']);

			foreach ($target->locations() as $location) {
				$observation = null;

				foreach ($observations[$target->id?->value] ?? [] as $candidate) {
					if ($candidate->location === $location) {
						$observation = $candidate;
					}
				}

				$freshness = $observation === null ? Freshness::Never : $this->evaluator->freshness($observation);

				if ($filter->state !== 'all' && $freshness->value !== $filter->state) {
					continue;
				}

				$condition = $observation === null ? Condition::Unknown : $this->evaluator->condition($observation);
				$summary   = $calculator->compute($observation, $target->firstSeen);

				$result[] = [
					'path'           => $target->path->value,
					'name'           => $target->displayName(),
					'host'           => $target->host,
					'probe'          => $target->probe,
					'device'         => $device,
					'host_id'        => $entry['host_id'],
					'location'       => $location,
					'median_ms'      => $summary->median,
					'loss_pct'       => $summary->lossPct,
					'age_seconds'    => $summary->age,
					'freshness'      => $freshness->value,
					'condition'      => $condition->value,
					'in_maintenance' => $inMaintenance,
					'observation'    => $observation,
					'target'         => $target,
				];
			}
		}

		$probeList = array_keys($probes);
		sort($probeList);

		return ['rows' => $result, 'probes' => $probeList, 'groups' => $groups];
	}

	/**
	 * @param array<int, string> $devices allowed host id => description
	 * @param list<array{target: Target, host_id: int}>|null $mapped Permitted target mappings shared with the sidebar.
	 */
	public function render(array $devices, ?TargetFilter $filter = null, int $hostId = 0, ?SmokepingSection $configuration = null, ?array $mapped = null): void {
		$presentation = $configuration?->child('Presentation');
		$filter    = $filter ?? new TargetFilter();
		$viewData  = $this->buildViewData($devices, $filter, $mapped);
		$allRows   = $viewData['rows'];
		$probeList = $viewData['probes'];
		$total     = count($allRows);
		$paged     = $filter->rows > 0 ? array_slice($allRows, $filter->offset(), $filter->rows) : $allRows;

		$this->renderFilterBar($filter, $probeList, $total, $hostId, $viewData['groups']);

		self::summaryCards($allRows, $this->corePath);

		$targets = [];
		foreach (($filter->targetId > 0 ? $allRows : $paged) as $entry) {
			$targets[(int) $entry['target']->id?->value] = $entry['target'];
		}
		$history = (new ObjectRepository(false))->visibleHistory(array_keys($targets));
		foreach ($targets as $targetId => $target) {
			$history[$targetId] = array_intersect_key($history[$targetId] ?? [], array_flip($target->locations()));
		}
		$end = $this->clock->now();
		$overview = $presentation?->child('overview');
		$range = $overview?->value('range') ?? '3h';
		$seconds = self::duration($range) ?: 10800;
		$rows = [];
		$comparisons = [];
		$hostQuery = $hostId > 0 ? ['host_id' => $hostId] : [];

		foreach ($paged as $entry) {
			$location = self::observerName($entry['location'], $configuration);
			$row = $this->row($entry['device'], $entry['in_maintenance'], $entry['target'], $location, $entry['observation']);
			$id = $history[$entry['target']->id?->value][$entry['location']] ?? null;
			$row[1] = Html::link($this->viewerUrl, ['target_id' => (int) $entry['target']->id?->value] + $hostQuery, $entry['name']);
			$targetId = (int) $entry['target']->id?->value;
			if ($id !== null && ($filter->targetId > 0 || count($history[$targetId]) > 1)) {
				if ($filter->targetId === 0) {
					$comparisons[$targetId] = $entry['name'];
				}
				$detail = $this->urlPath . 'graph.php?' . http_build_query(['local_graph_id' => $id, 'action' => 'zoom', 'graph_start' => max(1, $end - $seconds), 'graph_end' => $end]);
				$row[] = new RawHtml('<a href="' . html_escape($detail) . '">' . html_escape(__('Observer graph', 'smokeping')) . '</a>');
			} else {
				$row[] = $id === null ? '' : $this->historyPreview($id, $end, $seconds, $entry['name'], $location, ['graph_width' => 300, 'graph_height' => 72, 'graph_nolegend' => 1]);
			}
			$rows[] = array_values($row);
		}

		if ($filter->targetId === 0 && $comparisons !== []) {
			$charts = [];
			foreach ($comparisons as $targetId => $name) {
				$charts[] = [Html::link($this->viewerUrl, ['target_id' => $targetId] + $hostQuery, $name), $this->comparisonPreview($targetId, 0, $name)];
			}
			Html::table(__('Observer comparisons', 'smokeping'), [__('Target', 'smokeping'), __('Median RTT (%s)', $range, 'smokeping')], $charts, '');
		}

		Html::table(
			__('SmokePing Targets', 'smokeping'),
			[__('Device', 'smokeping'), __('Target', 'smokeping'), __('Location', 'smokeping'), __('Freshness', 'smokeping'), __('Condition', 'smokeping'), __('Maintenance', 'smokeping'), __('Loss', 'smokeping'), __('Median', 'smokeping'), __('Last Update', 'smokeping'), __('History (%s)', $range, 'smokeping')],
			$rows,
			__('No SmokePing targets are mapped to devices you can view.', 'smokeping')
		);

		$this->renderPagination($filter, $total, $hostId);

		if ($filter->targetId > 0 && $allRows !== []) {
			$detail = $presentation?->child('detail');
			$windows = $detail?->table ?: ObserverGraph::DETAIL;
			$size = [
				'graph_width' => max(10, min(2999, (int) ($detail?->value('width') ?? 600))),
				'graph_height' => max(10, min(2999, (int) ($detail?->value('height') ?? 200))),
			];
			foreach ($windows as [$label, $range]) {
				$seconds = self::duration($range);
				if ($seconds === 0) {
					continue;
				}
				$charts = [];
				foreach ($allRows as $entry) {
					$id = $history[$filter->targetId][$entry['location']] ?? null;
					if ($id !== null) {
						$location = self::observerName($entry['location'], $configuration);
						$charts[] = [$location, $this->historyPreview($id, $end, $seconds, $entry['name'], $location, $size)];
					}
				}
				if ($charts !== []) {
					Html::table($label, [__('Location', 'smokeping'), $allRows[0]['name']], $charts, '');
				}
			}
		}
	}

	/**
	 * Render a collapsed, optional summary using the host's Card API.
	 * @param list<array{host_id:int,target:Target,in_maintenance:bool,freshness:string}> $rows
	 */
	private static function summaryCards(array $rows, string $corePath): void {
		if ($rows === [] || $corePath === '' || !function_exists('card_stat') || !is_readable($corePath . '/include/css/cards.css')
			|| !is_readable($corePath . '/include/css/card-widgets.css') || !is_readable($corePath . '/include/js/cards.js')) {
			return;
		}

		$devices = $targets = $maintenance = [];
		$never = 0;
		foreach ($rows as $row) {
			$devices[$row['host_id']] = true;
			$targets[(int) $row['target']->id?->value] = true;
			if ($row['in_maintenance']) {
				$maintenance[$row['host_id']] = true;
			}
			if ($row['freshness'] === Freshness::Never->value) {
				$never++;
			}
		}

		print '<details class="smokeping-summary"><summary>' . html_escape(__('Summary', 'smokeping'))
			. '</summary><div id="smokeping-summary-cards" class="ccGrid">';
		$cards = [
			'devices' => [__('Devices', 'smokeping'), count($devices)],
			'targets' => [__('Targets', 'smokeping'), count($targets)],
			'maintenance' => [__('In maintenance', 'smokeping'), count($maintenance)],
			'never' => [__('Never observed', 'smokeping'), $never],
		];
		foreach ($cards as $id => [$label, $count]) {
			print '<div class="ccCard ccW1" data-card="' . $id . '"><div class="ccCardBody">'
				. card_stat($count, $label) . '</div></div>';
		}
		print '</div></details>';
	}

	/** Observer label shared by the status table, detail graphs and regional legends. */
	public static function observerName(string $location, ?SmokepingSection $config): string {
		if ($location === '') {
			return $config?->child('General')?->value('display_name') ?: __('Master', 'smokeping');
		}
		return $config?->child('Slaves')?->child($location)?->value('display_name') ?: $location;
	}

	/** Build the grouped image URL without exposing data source paths or graph IDs. */
	private function comparisonPreview(int $id, int $window, string $name): RawHtml {
		$url = $this->viewerUrl . '?' . http_build_query(['action' => 'compare', 'target_id' => $id, 'window' => $window]);
		return new RawHtml('<img loading="lazy" src="' . html_escape($url) . '" alt="'
			. html_escape(__('Observer median RTT for %s', $name, 'smokeping')) . '">');
	}

	/** Convert a SmokePing presentation range to seconds. */
	public static function duration(string $range): int {
		if (!preg_match('/^([0-9]+)([smhdwy])$/D', $range, $match)) {
			return 0;
		}

		$unit = ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800, 'y' => 31536000][$match[2]];
		return min((int) $match[1], intdiv(PHP_INT_MAX, $unit)) * $unit;
	}

	/**
	 * Build a linked Cacti preview of one authorized observer graph.
	 * @param array<string,int> $options Cacti image dimensions and legend options.
	 */
	private function historyPreview(int $graphId, int $end, int $seconds, string $target, string $location, array $options): RawHtml {
		$period = ['local_graph_id' => $graphId, 'graph_start' => max(1, $end - $seconds), 'graph_end' => $end];
		$detail = $this->urlPath . 'graph.php?' . http_build_query($period + ['action' => 'zoom']);
		$image = $this->urlPath . 'graph_image.php?' . http_build_query($period + $options);
		$label = __('Latency history for %s (%s)', $target, $location, 'smokeping');

		return new RawHtml('<a href="' . html_escape($detail) . '"><img loading="lazy" src="'
			. html_escape($image) . '" alt="' . html_escape($label) . '"></a>');
	}

	/**
	 * @param list<string> $probes
	 * @param array<string,array<int,string>> $groups permitted target labels by parent section path
	 */
	private function renderFilterBar(TargetFilter $filter, array $probes, int $total, int $hostId, array $groups): void {
		$exportParams = $filter->queryParams(false) + ['action' => 'export_csv'];

		if ($hostId > 0) {
			$exportParams['host_id'] = $hostId;
		}

		print '<form method="get" action="' . html_escape($this->viewerUrl) . '" class="filterTable">';

		if ($filter->section !== '') {
			print '<input type="hidden" name="section" value="' . html_escape($filter->section) . '">';
		}

		if ($hostId > 0) {
			print '<input type="hidden" name="host_id" value="' . $hostId . '">';
		}

		print '<table class="filterTable"><tr>';
		print '<td><label for="sp_destination">' . html_escape(__('Destination', 'smokeping')) . '</label> ';
		print '<select id="sp_destination" name="target_id"><option value="0">' . html_escape(__('All', 'smokeping')) . '</option>';
		foreach ($groups as $folder => $targets) {
			if ((string) $folder !== '') {
				print '<optgroup label="' . html_escape((string) $folder) . '">';
			}
			foreach ($targets as $id => $label) {
				print '<option value="' . $id . '"' . ($id === $filter->targetId ? ' selected' : '') . '>' . html_escape($label) . '</option>';
			}
			if ((string) $folder !== '') {
				print '</optgroup>';
			}
		}
		print '</select></td>';
		print '<td><label for="sp_view_filter">' . html_escape(__('Target', 'smokeping')) . '</label> ';
		print '<input type="text" id="sp_view_filter" name="filter" size="24" value="' . html_escape($filter->search) . '"></td>';

		print '<td><label for="sp_view_probe">Probe</label> <select id="sp_view_probe" name="probe">';
		print '<option value="">' . html_escape('All') . '</option>';

		foreach ($probes as $probe) {
			$selected = $filter->probe === $probe ? ' selected' : '';
			print '<option value="' . html_escape($probe) . '"' . $selected . '>' . html_escape($probe) . '</option>';
		}

		print '</select></td>';

		print '<td><label for="sp_view_state">' . html_escape(__('Freshness', 'smokeping')) . '</label> <select id="sp_view_state" name="state">';

		foreach (['all' => 'All', 'current' => 'current', 'delayed' => 'delayed', 'stale' => 'stale', 'never' => 'never'] as $value => $label) {
			$selected = $filter->state === $value ? ' selected' : '';
			print '<option value="' . html_escape($value) . '"' . $selected . '>' . html_escape($label) . '</option>';
		}

		print '</select></td>';
		print '<td><label for="sp_view_rows">Rows</label> <select id="sp_view_rows" name="rows">';

		foreach ($filter->pageSizeOptions() as $value => $label) {
			$selected = $filter->rows === $value ? ' selected' : '';
			print '<option value="' . $value . '"' . $selected . '>' . html_escape($label) . '</option>';
		}

		print '</select></td>';
		print '<td><input type="submit" class="ui-button ui-corner-all ui-widget" value="Go"> ';
		print '<a class="ui-button ui-corner-all ui-widget" href="' . html_escape($this->viewerUrl) . '">Clear</a> ';
		print Html::link($this->viewerUrl, $exportParams, 'Export CSV')->html . '</td>';
		print '<td>' . html_escape(sprintf('%d rows', $total)) . '</td>';
		print '</tr></table></form>';
	}

	/**
	 * Render pagination.
	 *
	 * @param TargetFilter $filter Filter.
	 * @param int $total Total.
	 * @param int $hostId Host id.
	 */
	private function renderPagination(TargetFilter $filter, int $total, int $hostId): void {
		if ($filter->rows <= 0) {
			return;
		}

		$pages = (int) max(1, (int) ceil($total / $filter->rows));

		if ($pages <= 1) {
			return;
		}

		$base = $filter->queryParams(false);

		if ($hostId > 0) {
			$base['host_id'] = $hostId;
		}

		print '<div class="navBarNavigation">';
		print '<span>' . html_escape(sprintf('Page %d of %d (%d total)', $filter->page, $pages, $total)) . '</span> ';

		if ($filter->page > 1) {
			print Html::link($this->viewerUrl, $base + ['page' => $filter->page - 1], 'Previous')->html . ' ';
		}

		if ($filter->page < $pages) {
			print Html::link($this->viewerUrl, $base + ['page' => $filter->page + 1], 'Next')->html;
		}

		print '</div>';
	}

	/**
	 * @return list<string>
	 */
	private function row(string $device, bool $inMaintenance, Target $target, string $name, ?Observation $observation): array {
		$maintenance = $inMaintenance ? __('In maintenance', 'smokeping') : __('No', 'smokeping');

		if ($observation === null) {
			return [$device, $target->displayName(), $name, __('Never observed', 'smokeping'), __('Unknown', 'smokeping'), $maintenance, '', '', __('never', 'smokeping')];
		}

		return [
			$device,
			$target->displayName(),
			$name,
			$this->evaluator->freshness($observation)->value,
			$this->evaluator->condition($observation)->value,
			$maintenance,
			$observation->loss === null ? 'U' : sprintf('%d/%d', (int) $observation->loss, $observation->pings),
			$observation->median === null ? 'U' : sprintf('%.1f ms', $observation->median * 1000),
			Html::age($this->evaluator->age($observation)),
		];
	}
}
