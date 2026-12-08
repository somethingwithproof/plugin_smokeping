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

use Somethingwithproof\Smokeping\DeviceMaintenance;
use Somethingwithproof\Smokeping\FixedClock;
use Somethingwithproof\Smokeping\FreshnessEvaluator;
use Somethingwithproof\Smokeping\ObservationRepository;
use Somethingwithproof\Smokeping\ObserverGraph;
use Somethingwithproof\Smokeping\TargetFilter;
use Somethingwithproof\Smokeping\SmokepingSection;
use Somethingwithproof\Smokeping\TargetRepository;
use Somethingwithproof\Smokeping\ViewPage;

require_once dirname(__DIR__) . '/Support/OperatorStubs.php';

it('compares observers in the overview and groups authorized individual graphs by detail period', function () {
	$target = ['id' => 1, 'poller_id' => 1, 'path' => 'Regions/paris', 'host' => 'paris.example',
		'probe' => 'FPing', 'title' => 'Paris', 'step' => 60, 'pings' => 5, 'slaves' => 'north south',
		'nomasterpoll' => 1, 'present' => 1, 'first_seen' => 1700000000, 'mapped_host_id' => 10];
	$GLOBALS['__smokeping_db_assoc'] = static function (string $sql) use ($target): array {
		if (str_contains($sql, 'FROM plugin_smokeping_object AS o')) {
			return [['target_id' => 1, 'location' => 'north', 'local_graph_id' => 91],
				['target_id' => 1, 'location' => 'south', 'local_graph_id' => 92],
				['target_id' => 1, 'location' => 'retired', 'local_graph_id' => 93]];
		}
		return str_contains($sql, 'plugin_smokeping_mapping') ? [$target] : [];
	};
	$clock = new FixedClock(1700001000);
	$maintenance = new class implements DeviceMaintenance {
		public function inMaintenance(int $hostId): bool {
			return false;
		}
	};
	$page = new ViewPage(new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), $maintenance, $clock, '/cacti/');
	$config = new SmokepingSection('', '', '', 0);
	$presentation = $config->children['Presentation'] = new SmokepingSection('Presentation', '', '', 1);
	$detail = $presentation->children['detail'] = new SmokepingSection('detail', '', '', 2);
	$detail->vars = ['width' => '720', 'height' => '180'];
	foreach ([[[91, 92], 0, 1], [[91, 92], 1, 0], [[91], 0, 0], [[91, 93], 1, 0], [[], 1, 0]] as [$graphs, $targetId, $count]) {
		$GLOBALS['__smokeping_visible_graphs'] = array_map(static fn (int $id) => ['local_graph_id' => $id], $graphs);
		ob_start();
		$page->render([10 => 'Edge'], new TargetFilter(rows: 1, targetId: $targetId), configuration: $config);
		$html = (string) ob_get_clean();
		expect(substr_count($html, 'src="/cacti/plugins/smokeping/smokeping.php?action=compare'))->toBe($count);
		if (in_array(92, $graphs, true)) {
			if ($targetId === 1) {
				preg_match_all('~src="/cacti/graph_image\.php\?([^"]+)"~', $html, $matches);
				$periods = [];
				foreach ($matches[1] as $query) {
					parse_str(html_entity_decode($query), $parameters);
					expect([$parameters['graph_width'], $parameters['graph_height']])->toBe(['720', '180']);
					$periods[] = [(int) $parameters['local_graph_id'], (int) $parameters['graph_end'] - (int) $parameters['graph_start']];
				}
				expect($periods)->toBe([[91, 10800], [92, 10800], [91, 108000], [92, 108000],
					[91, 864000], [92, 864000], [91, 31104000], [92, 31104000]]);
			}
		} else {
			expect($html)->not->toContain('local_graph_id=92', 'local_graph_id=93');
			if ($graphs === [91, 93]) {
				expect(substr_count($html, 'graph_image.php?local_graph_id=91'))->toBe(4);
			}
		}
	}
	$GLOBALS['__smokeping_db_cell'] = 10;
	$GLOBALS['__smokeping_visible_graphs'] = [];
	expect(ObserverGraph::image(1, 0, [11 => 'Other'], null, '/rra', $clock->now()))->toBeNull()
		->and(ObserverGraph::image(1, 5, [10 => 'Edge'], null, '/rra', $clock->now()))->toBeNull()
		->and(ObserverGraph::image(1, 0, [10 => 'Edge'], null, '/rra', $clock->now()))->toBeNull();
	unset($GLOBALS['__smokeping_visible_graphs']);
	$GLOBALS['__smokeping_db_assoc'] = [];
	$GLOBALS['__smokeping_db_cell'] = 0;
});

it('selects only current observer data sources bound to graphs the viewer may read', function () {
	$GLOBALS['__smokeping_db_row'] = ['id' => 7, 'poller_id' => 1, 'path' => 'Regions/paris', 'slaves' => 'north south', 'nomasterpoll' => 1];
	$rows = [
		['target_id' => 7, 'location' => 'north', 'local_graph_id' => 11, 'local_data_id' => 21, 'state' => 'active'],
		['target_id' => 7, 'location' => 'south', 'local_graph_id' => 12, 'local_data_id' => 22, 'state' => 'active'],
		['target_id' => 7, 'location' => 'south', 'local_graph_id' => 13, 'local_data_id' => 23, 'state' => 'summary'],
		['target_id' => 7, 'location' => 'retired', 'local_graph_id' => 14, 'local_data_id' => 24, 'state' => 'active'],
	];
	$GLOBALS['__smokeping_db_assoc'] = static function (string $sql, array $params) use ($rows): array {
		if (str_contains($sql, 'graph_templates_item')) {
			expect($params)->toBe([7, 10, 'median', 'active', 'summary']);
		}
		return $rows;
	};
	$GLOBALS['__smokeping_visible_graphs'] = [['local_graph_id' => 11], ['local_graph_id' => 13], ['local_graph_id' => 14]];
	$repository = new \Somethingwithproof\Smokeping\ObjectRepository(false);
	expect($repository->visibleMedianSources(7, 10))->toBe([
		'north' => ['local_graph_id' => 11, 'local_data_id' => 21, 'state' => 'active'],
		'south' => ['local_graph_id' => 13, 'local_data_id' => 23, 'state' => 'summary'],
	]);
	$GLOBALS['__smokeping_visible_graphs'] = [];
	expect($repository->visibleMedianSources(7, 10))->toBe([]);
	$GLOBALS['__smokeping_db_row'] = [];
	$GLOBALS['__smokeping_db_assoc'] = [];
	unset($GLOBALS['__smokeping_visible_graphs']);
});
