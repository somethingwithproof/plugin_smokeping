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
use Somethingwithproof\Smokeping\SmokepingSection;
use Somethingwithproof\Smokeping\Target;
use Somethingwithproof\Smokeping\TargetFilter;
use Somethingwithproof\Smokeping\TargetNavigation;
use Somethingwithproof\Smokeping\TargetRepository;
use Somethingwithproof\Smokeping\ViewPage;

require_once dirname(__DIR__) . '/Support/OperatorStubs.php';

it('renders native menu order and linked, expanded sections only for permitted destinations', function () {
	$root = new SmokepingSection('Targets', 'Targets', '', 0);
	$root->vars['menu'] = 'Top';
	$regions = new SmokepingSection('Regions', 'target', 'Regions', 1);
	$regions->vars['menu'] = 'Regions & sites';
	$root->children['Regions'] = $regions;
	foreach (['West' => 'West <city>', 'Hidden' => 'Restricted site', 'East' => 'East'] as $key => $menu) {
		$regions->children[$key] = new SmokepingSection($key, 'target', 'Regions/' . $key, 2);
		$regions->children[$key]->vars['menu'] = $menu;
	}

	$mapped = [];
	foreach ([[1, 'East', 10], [2, 'Hidden', 99], [3, 'West', 10]] as [$id, $name, $host]) {
		$mapped[] = ['target' => Target::fromRow(['id' => $id, 'path' => 'Regions/' . $name]), 'host_id' => $host];
	}

	$url = '/cacti/plugins/smokeping/smokeping.php';
	$filter = new TargetFilter(section: 'Regions');
	$html = TargetNavigation::render($root, $mapped, $filter, 10, $url);
	$doc = new DOMDocument();
	$doc->loadHTML($html);
	$xpath = new DOMXPath($doc);
	$labels = array_map(static fn ($a) => $a->textContent, iterator_to_array($xpath->query('//li/a')));
	expect($labels)->toBe(['Top', 'Regions & sites', 'West <city>', 'East'])
		->and($xpath->evaluate('count(//ul[@class="smokeping-target-tree"]/li)'))->toBe(2.0)
		->and($xpath->evaluate('count(//li[1]/a[text()="Top"]/../button)'))->toBe(0.0)
		->and($xpath->evaluate('string(//a[@aria-current="page"])'))->toBe('Regions & sites')
		->and($xpath->evaluate('string(//a[@aria-current="page"]/@href)'))->toBe($url . '?section=Regions&host_id=10')
		->and($xpath->evaluate('string(//button/@aria-controls)'))->toBe($xpath->evaluate('string(//button/following-sibling::ul/@id)'))
		->and($xpath->evaluate('string(//button/@aria-expanded)'))->toBe('true')
		->and($html)->toContain('West &lt;city&gt;')
		->and($html)->not->toContain('Restricted', 'target_id=2');

	expect(TargetNavigation::render($root, $mapped, $filter, 10, $url, false))->not->toContain('aria-current');
	$detail = TargetNavigation::render($root, $mapped, new TargetFilter(targetId: 3), 10, $url);
	expect($detail)->toContain('target_id=3&amp;host_id=10" aria-current="page">West &lt;city&gt;');
	expect(TargetNavigation::render($root, [], $filter))->not->toContain('Regions', 'Restricted');
});

it('scopes subsection reports, filters and export to permitted descendants with complete path boundaries', function () {
	$rows = [
		['id' => 10, 'path' => 'Regions/US/a', 'menu' => 'One', 'mapped_host_id' => 7],
		['id' => 11, 'path' => 'Regions/USA/b', 'menu' => 'Neighbor', 'mapped_host_id' => 7],
		['id' => 12, 'path' => 'Regions/US/nested/c', 'menu' => 'Two', 'mapped_host_id' => 7],
		['id' => 13, 'path' => 'Regions/US/private', 'menu' => 'Private', 'mapped_host_id' => 9],
	];
	$GLOBALS['__smokeping_db_assoc'] = static fn (string $sql): array => str_contains($sql, 'plugin_smokeping_mapping') ? $rows : [];
	try {
		$clock = new FixedClock(1700001000);
		$maintenance = new class implements DeviceMaintenance {
			public function inMaintenance(int $hostId): bool {
				return false;
			}
		};
		$page = new ViewPage(new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), $maintenance, $clock, '/cacti/');
		$filter = new TargetFilter(rows: 1, section: 'Regions/US');
		expect(array_column($page->rows([7 => 'Edge'], $filter), 'path'))->toBe(['Regions/US/a', 'Regions/US/nested/c'])
			->and($page->rows([7 => 'Edge'], new TargetFilter(section: 'Regions/Missing')))->toBe([]);
		ob_start();
		$page->render([7 => 'Edge'], $filter, 7);
		$html = (string) ob_get_clean();
		expect($html)->toContain('name="section" value="Regions/US"', 'section=Regions%2FUS', '>Next</a>', 'Export CSV', '>Two</option>', '/cacti/plugins/smokeping/smokeping.php?target_id=10&amp;host_id=7')
			->and($html)->not->toContain('Neighbor', 'Private');
	} finally {
		unset($GLOBALS['__smokeping_db_assoc']);
	}
});
