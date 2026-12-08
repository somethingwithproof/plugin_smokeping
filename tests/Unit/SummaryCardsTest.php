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

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Somethingwithproof\Smokeping\DeviceMaintenance;
use Somethingwithproof\Smokeping\FixedClock;
use Somethingwithproof\Smokeping\FreshnessEvaluator;
use Somethingwithproof\Smokeping\ObservationRepository;
use Somethingwithproof\Smokeping\Target;
use Somethingwithproof\Smokeping\TargetFilter;
use Somethingwithproof\Smokeping\TargetRepository;
use Somethingwithproof\Smokeping\ViewPage;

require_once dirname(__DIR__) . '/Support/OperatorStubs.php';

// Pest uses Composer's binary proxy, whereas PHPUnit's isolated runner
// looks for the PHPUnit executable's constant to load the same dependencies.
if (!defined('PHPUNIT_COMPOSER_INSTALL') && isset($GLOBALS['_composer_autoload_path'])) {
	define('PHPUNIT_COMPOSER_INSTALL', $GLOBALS['_composer_autoload_path']);
}

final class SummaryCardsTest extends TestCase {
	// A core helper defined in PHP cannot be unloaded. Keep this compatibility
	// test independent of both the installed core version and the rest of the suite.
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testCardsRequireEveryCoreComponentAndCountOnlyFilteredAuthorizedRowsBeforePagination(): void {
		$core = sys_get_temp_dir() . '/smokeping-cards-' . bin2hex(random_bytes(6));
		$assets = ['include/css/cards.css', 'include/css/card-widgets.css', 'include/js/cards.js'];
		mkdir($core . '/include/css', 0700, true);
		mkdir($core . '/include/js', 0700);
		try {
			foreach ($assets as $asset) {
				touch($core . '/' . $asset);
			}

			$clock = new FixedClock(1700000040);
			$maintenance = new class implements DeviceMaintenance {
				public function inMaintenance(int $hostId): bool {
					return $hostId === 10;
				}
			};
			$page = new ViewPage(new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), $maintenance, $clock, '/cacti/', $core);
			$mapped = [];
			foreach ([[1, 10, 'Regions/West/alpha', 'east'], [2, 20, 'Regions/East/beta', ''], [3, 90, 'Hidden/private', '']] as [$id, $host, $path, $slaves]) {
				$mapped[] = ['target' => Target::fromRow(['id' => $id, 'path' => $path, 'slaves' => $slaves]), 'host_id' => $host];
			}
			// Only the first target's master has reported. Its slave and the second target have not.
			$GLOBALS['__smokeping_db_assoc'] = static fn (string $sql): array => str_contains($sql, 'FROM plugin_smokeping_observation') ? [[
				'target_id' => 1, 'location' => '', 'observed_at' => $clock->now() - 20,
				'ingested_at' => $clock->now() - 15, 'expected_interval' => 60,
				'pings' => 5, 'loss' => 0, 'median' => 0.015, 'file_present' => 1,
			]] : [];

			$render = static function (TargetFilter $filter) use ($page, $mapped): DOMXPath {
				ob_start();
				$page->render([10 => 'West', 20 => 'East'], $filter, 0, null, $mapped);
				$doc = new DOMDocument();
				$doc->loadHTML((string) ob_get_clean(), LIBXML_NOERROR);
				return new DOMXPath($doc);
			};

			$filter = new TargetFilter(rows: 1, page: 2);
			self::assertSame(0.0, $render($filter)->evaluate('count(//details[@class="smokeping-summary"])'));

			if (!function_exists('card_stat')) {
				function card_stat($value, $label, $delta = null, $higher_is_better = true) {
					return '<span class="ccStatValue">' . html_escape($value) . '</span>';
				}
			}

			$counts = static function (DOMXPath $page): array {
				$result = [];
				foreach ($page->query('//*[@data-card]') as $card) {
					$result[$card->getAttribute('data-card')] = (int) $page->evaluate('string(.//*[@class="ccStatValue"])', $card);
				}
				return $result;
			};
			$full = $render($filter);
			self::assertSame(['devices' => 2, 'targets' => 2, 'maintenance' => 1, 'never' => 2], $counts($full));
			self::assertSame(0.0, $full->evaluate('count(//details[@class="smokeping-summary"][@open])'));
			self::assertSame(['devices' => 1, 'targets' => 1, 'maintenance' => 1, 'never' => 1], $counts($render(new TargetFilter(section: 'Regions/West'))));
			self::assertSame([], $counts($render(new TargetFilter(section: 'Hidden'))));
			foreach ($assets as $asset) {
				unlink($core . '/' . $asset);
				self::assertSame([], $counts($render($filter)), $asset);
				touch($core . '/' . $asset);
			}
		} finally {
			foreach ($assets as $asset) {
				if (is_file($core . '/' . $asset)) {
					unlink($core . '/' . $asset);
				}
			}
			rmdir($core . '/include/js');
			rmdir($core . '/include/css');
			rmdir($core . '/include');
			rmdir($core);
		}
	}
}
