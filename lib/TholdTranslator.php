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
 * Translates SmokePing *** Alerts *** loss patterns into equivalent Thold
 * high-threshold definitions on a target's loss_pct summary data source, and
 * refuses patterns that Thold cannot represent faithfully.
 *
 * Supported shapes (type = loss):
 *   1. Uniform consecutive breach over N rounds:
 *      e.g. ">0%,>0%", ">10%,>10%,>10%", ">=20%,>=20%", "==100%,==100%"
 *   2. Exact-complement single-baseline transition followed by N consecutive uniform breaches:
 *      e.g. "==0%,>0%,>0%", "<=10%,>10%,>10%" (when edgetrigger is off or on,
 *      note that Thold high-threshold with trigger N fires on the Nth
 *      consecutive breaching round after a non-breaching state).
 *
 * Unsupported shapes (explicitly refused):
 *   - Non-loss types (e.g. rtt, matcher)
 *   - Wildcard/decay patterns (*N*) or unknown tokens (*U*, ==U, !=U)
 *   - Mixed or non-monotonic loss levels (e.g. ">10%,>20%", "<10%,>10%")
 *   - Strict equality below 100% (e.g. "==50%") since Thold hi-threshold is >= / >
 */
final class TholdTranslator {
	/**
	 * Extract alert definitions from a parsed SmokePing configuration root.
	 *
	 * @return array<string, array{name: string, type: string, pattern: string, comment: string, edgetrigger: bool}>
	 */
	public static function parseAlerts(SmokepingSection $root): array {
		$alertsSection = $root->child('Alerts');

		if ($alertsSection === null) {
			return [];
		}

		$alerts = [];

		foreach ($alertsSection->children as $name => $child) {
			$type    = strtolower(trim($child->value('type') ?? ''));
			$pattern = trim($child->value('pattern') ?? '');
			$comment = trim($child->value('comment') ?? '');
			$edge    = strtolower(trim($child->value('edgetrigger') ?? '')) === 'yes';

			$alerts[$name] = [
				'name'        => $name,
				'type'        => $type,
				'pattern'     => $pattern,
				'comment'     => $comment,
				'edgetrigger' => $edge,
			];
		}

		return $alerts;
	}

	/**
	 * Convert a SmokePing consecutive breach round count into the minimum
	 * number of consecutive Cacti polls so the Thold trigger spans at least
	 * $rounds * $step seconds (and at least $rounds distinct observed polls).
	 *
	 * @param int $rounds         Consecutive breaching SmokePing rounds.
	 * @param int $step           SmokePing target step in seconds.
	 * @param int $pollerInterval Cacti poller interval in seconds.
	 * @return int Minimum consecutive Cacti polls for thold_fail_trigger.
	 */
	public static function roundsToPolls(int $rounds, int $step, int $pollerInterval): int {
		$rounds         = max(1, $rounds);
		$step           = max(1, $step);
		$pollerInterval = max(1, $pollerInterval);

		return max($rounds, intdiv($rounds * $step + $pollerInterval - 1, $pollerInterval));
	}

	/**
	 * Translate one SmokePing alert definition into a Thold threshold spec.
	 *
	 * @param array{name: string, type: string, pattern: string, comment?: string, edgetrigger?: bool} $alert
	 * @param int $pings          Number of pings per SmokePing round.
	 * @param int $step           SmokePing target step in seconds.
	 * @param int $pollerInterval Cacti poller interval in seconds.
	 * @return array{
	 *     supported: bool,
	 *     alert_name: string,
	 *     smokeping_type: string,
	 *     smokeping_pattern: string,
	 *     reason: string,
	 *     data_source_name?: string,
	 *     thold_hi?: float,
	 *     thold_fail_trigger?: int,
	 *     breach_rounds?: int,
	 *     thold_type?: int,
	 *     comparator?: string
	 * }
	 */
	public static function translate(array $alert, int $pings = 20, int $step = 300, int $pollerInterval = 300): array {
		$name    = trim($alert['name']);
		$type    = strtolower(trim($alert['type']));
		$pattern = trim($alert['pattern']);

		if ($type !== 'loss') {
			return self::unsupported($name, $type, $pattern, sprintf('SmokePing alert type "%s" cannot be translated to a loss_pct Thold threshold; only type "loss" is supported.', $type !== '' ? $type : 'unknown'));
		}

		if ($pings < 1) {
			return self::unsupported($name, $type, $pattern, 'Target ping count must be at least 1 to derive an exact loss_pct threshold.');
		}

		if ($pattern === '') {
			return self::unsupported($name, $type, $pattern, 'The SmokePing alert has an empty pattern.');
		}

		$tokens = array_values(array_map('trim', explode(',', $pattern)));

		if (count($tokens) > 20) {
			return self::unsupported($name, $type, $pattern, 'Pattern exceeds maximum supported round length of 20.');
		}

		$parsed = [];

		foreach ($tokens as $token) {
			$entry = self::parseLossToken($token);

			if ($entry === null) {
				return self::unsupported($name, $type, $pattern, sprintf('Pattern token "%s" cannot be expressed as a Thold high threshold (wildcards, unknown-value checks, and non-percentage tokens are unsupported).', $token));
			}

			$parsed[] = $entry;
		}

		// Optional single leading baseline token (must be the exact logical
		// complement of the breach predicate on discrete ping loss_pct values)
		// followed by one or more identical high-breach tokens.
		$breachTokens = $parsed;
		$baseline     = null;

		if (count($parsed) >= 2 && self::isBaselineToken($parsed[0])) {
			$baseline     = $parsed[0];
			$breachTokens = array_slice($parsed, 1);

			if (!self::isHighBreachToken($breachTokens[0])) {
				return self::unsupported($name, $type, $pattern, 'Pattern does not represent a consecutive high-loss threshold after a healthy baseline.');
			}
		}

		if ($breachTokens === []) {
			return self::unsupported($name, $type, $pattern, 'Pattern contains no breaching rounds.');
		}

		$first = $breachTokens[0];

		if (!self::isHighBreachToken($first)) {
			return self::unsupported($name, $type, $pattern, sprintf('Token "%s%g%%" is not a high-loss threshold.', $first['op'], $first['value']));
		}

		if ($first['op'] === '==' && $first['value'] < 100.0) {
			return self::unsupported($name, $type, $pattern, sprintf('Equality loss pattern "==%g%%" cannot be expressed as a Thold high threshold.', $first['value']));
		}

		foreach ($breachTokens as $tok) {
			if ($tok['op'] !== $first['op'] || $tok['value'] !== $first['value']) {
				return self::unsupported($name, $type, $pattern, 'Pattern mixes different loss levels across rounds; Thold requires a single threshold across consecutive rounds.');
			}
		}

		// Derive the exact Thold high threshold (loss_pct > thold_hi) from the
		// discrete achievable packet-loss counts k = 0..$pings.
		$firstAccepted = null;

		for ($k = 0; $k <= $pings; $k++) {
			$pct = ($k / $pings) * 100.0;

			if (self::matchesLossToken($first, $pct)) {
				$firstAccepted = $k;

				break;
			}
		}

		if ($firstAccepted === null) {
			return self::unsupported($name, $type, $pattern, sprintf('Threshold "%s%g%%" cannot match any discrete packet loss count for %d pings.', $first['op'], $first['value'], $pings));
		}

		if ($firstAccepted === 0) {
			return self::unsupported($name, $type, $pattern, sprintf('Threshold "%s%g%%" matches 0%% loss and cannot be represented by a Thold high threshold.', $first['op'], $first['value']));
		}

		$rejectedPct = (($firstAccepted - 1) / $pings) * 100.0;
		$acceptedPct = ($firstAccepted / $pings) * 100.0;

		if ($first['op'] === '>') {
			$tholdHi = $first['value'];
		} else {
			$mid     = round(($rejectedPct + $acceptedPct) / 2.0, 3);
			$tholdHi = ($mid > $rejectedPct && $mid < $acceptedPct) ? $mid : (($rejectedPct + $acceptedPct) / 2.0);
		}

		// Verify exact equivalence over every achievable discrete loss count
		// for both the breach predicate and any leading baseline predicate.
		for ($k = 0; $k <= $pings; $k++) {
			$pct      = ($k / $pings) * 100.0;
			$breaches = $pct > $tholdHi;

			if ($breaches !== self::matchesLossToken($first, $pct)) {
				return self::unsupported($name, $type, $pattern, sprintf('Threshold "%s%g%%" cannot be represented exactly as a Thold high threshold for %d pings.', $first['op'], $first['value'], $pings));
			}

			if ($baseline !== null && (!$breaches) !== self::matchesLossToken($baseline, $pct)) {
				return self::unsupported($name, $type, $pattern, 'Leading baseline condition is not the exact complement of the breach threshold and cannot be preserved by Thold.');
			}
		}

		$breachRounds = count($breachTokens);
		$failTrigger  = self::roundsToPolls($breachRounds, $step, $pollerInterval);

		return [
			'supported'          => true,
			'alert_name'         => $name,
			'smokeping_type'     => $type,
			'smokeping_pattern'  => $pattern,
			'reason'             => $baseline !== null
				? sprintf('Fires after %d consecutive poll(s) (%d consecutive SmokePing round(s)) with loss_pct > %g%% after a non-breaching round.', $failTrigger, $breachRounds, $tholdHi)
				: sprintf('Fires after %d consecutive poll(s) (%d consecutive SmokePing round(s)) with loss_pct > %g%%.', $failTrigger, $breachRounds, $tholdHi),
			'data_source_name'   => 'loss_pct',
			'thold_hi'           => $tholdHi,
			'thold_fail_trigger' => $failTrigger,
			'breach_rounds'      => $breachRounds,
			'thold_type'         => 0,
			'comparator'         => '>',
		];
	}

	/**
	 * Evaluate a SmokePing loss pattern over a sequence of recorded round loss
	 * percentages, returning whether the SmokePing alert fires on each round.
	 *
	 * @param list<float> $lossPcts
	 * @return list<bool>
	 */
	public static function evaluateSmokepingPattern(string $pattern, array $lossPcts): array {
		$tokens = array_values(array_map('trim', explode(',', $pattern)));
		$parsed = [];

		foreach ($tokens as $token) {
			$entry = self::parseLossToken($token);

			if ($entry === null) {
				throw new \InvalidArgumentException('Unsupported SmokePing pattern token: ' . $token);
			}

			$parsed[] = $entry;
		}

		$len    = count($parsed);
		$result = [];

		foreach ($lossPcts as $i => $_value) {
			if ($i + 1 < $len) {
				$result[] = false;

				continue;
			}

			$matched = true;

			for ($offset = 0; $offset < $len; $offset++) {
				$sample = $lossPcts[$i - $len + 1 + $offset];

				if (!self::matchesLossToken($parsed[$offset], $sample)) {
					$matched = false;

					break;
				}
			}

			$result[] = $matched;
		}

		return $result;
	}

	/**
	 * Evaluate a translated Thold high-threshold spec over a sequence of round
	 * loss percentages, returning whether Thold raises a new alert on each round
	 * (edge-triggered on crossing fail_trigger) or is in breach state.
	 *
	 * @param array{thold_hi: float, thold_fail_trigger: int} $spec
	 * @param list<float> $lossPcts
	 * @return list<bool>
	 */
	public static function evaluateTholdSpec(array $spec, array $lossPcts, bool $edgeOnly = false): array {
		$consecutive = 0;
		$triggered   = false;
		$result      = [];

		foreach ($lossPcts as $loss) {
			if ($loss > $spec['thold_hi']) {
				$consecutive++;
			} else {
				$consecutive = 0;
				$triggered   = false;
			}

			if ($edgeOnly) {
				$fires = !$triggered && $consecutive >= $spec['thold_fail_trigger'];

				if ($fires) {
					$triggered = true;
				}

				$result[] = $fires;
			} else {
				$result[] = $consecutive >= $spec['thold_fail_trigger'];
			}
		}

		return $result;
	}

	/**
	 * @return array{op: string, value: float}|null
	 */
	private static function parseLossToken(string $token): ?array {
		if (preg_match('/^(==|!=|>=|<=|>|<)([0-9]+(?:\.[0-9]+)?)%$/', $token, $match) !== 1) {
			return null;
		}

		$value = (float) $match[2];

		if ($value < 0.0 || $value > 100.0 || $match[1] === '!=') {
			return null;
		}

		return ['op' => $match[1], 'value' => $value];
	}

	/**
	 * @param array{op: string, value: float} $token
	 */
	private static function isBaselineToken(array $token): bool {
		return ($token['op'] === '==' && $token['value'] === 0.0)
			|| $token['op'] === '<='
			|| $token['op'] === '<';
	}

	/**
	 * @param array{op: string, value: float} $token
	 */
	private static function isHighBreachToken(array $token): bool {
		return $token['op'] === '>'
			|| $token['op'] === '>='
			|| ($token['op'] === '==' && $token['value'] === 100.0);
	}

	/**
	 * @param array{op: string, value: float} $token
	 */
	private static function matchesLossToken(array $token, float $value): bool {
		return match ($token['op']) {
			'=='    => abs($value - $token['value']) < 0.0001,
			'>'     => $value > $token['value'],
			'>='    => $value >= $token['value'],
			'<'     => $value < $token['value'],
			'<='    => $value <= $token['value'],
			default => false,
		};
	}

	/**
	 * @return array{supported: false, alert_name: string, smokeping_type: string, smokeping_pattern: string, reason: string}
	 */
	private static function unsupported(string $name, string $type, string $pattern, string $reason): array {
		return [
			'supported'         => false,
			'alert_name'        => $name,
			'smokeping_type'    => $type,
			'smokeping_pattern' => $pattern,
			'reason'            => $reason,
		];
	}
}
