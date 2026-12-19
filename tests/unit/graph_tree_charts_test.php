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

use Somethingwithproof\Smokeping\SmokepingImportRepository;
use Somethingwithproof\Smokeping\SmokepingImportPlanner;

it('recognizes exact direct and nested mirrored target branches under their Cacti root', function () {
	$labels = SmokepingImportPlanner::distinctTreeLabels([
		'Regions' => 'Regions', 'Regions/east' => 'East coast', 'Regions/east/ny' => 'New York', 'local' => 'Local',
		'Regions/asia' => 'Asia', 'Regions/asia/sg' => 'Duplicate', 'Regions/asia/sy' => 'Duplicate',
	]);
	$headers = [
		1 => ['title' => 'Regions', 'parent' => 0], 2 => ['title' => 'East coast', 'parent' => 1],
		3 => ['title' => 'New York', 'parent' => 2], 4 => ['title' => 'Local', 'parent' => 0],
		5 => ['title' => 'New York', 'parent' => 1], 6 => ['title' => 'sg', 'parent' => 8],
		7 => ['title' => 'Local', 'parent' => 1], 8 => ['title' => 'Asia', 'parent' => 1],
	];
	expect(SmokepingImportRepository::matchesTreePath('Regions/east/ny', 3, $labels, $headers))->toBeTrue()
		->and(SmokepingImportRepository::matchesTreePath('local', 4, $labels, $headers))->toBeTrue()
		->and(SmokepingImportRepository::matchesTreePath('Regions/asia/sg', 6, $labels, $headers))->toBeTrue()
		->and(SmokepingImportRepository::matchesTreePath('Regions/east/ny', 5, $labels, $headers))->toBeFalse()
		->and(SmokepingImportRepository::matchesTreePath('local', 7, $labels, $headers))->toBeFalse()
		->and(SmokepingImportRepository::matchesTreePath('Regions/removed', 3, $labels, $headers))->toBeFalse();
});
