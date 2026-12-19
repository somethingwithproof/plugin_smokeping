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

use Somethingwithproof\Smokeping\AbilitiesProvider;
use Somethingwithproof\Smokeping\ApiResources;
use Somethingwithproof\Smokeping\CascProvider;
use Somethingwithproof\Smokeping\ConfigCodec;
use Somethingwithproof\Smokeping\ConfigRepository;
use Somethingwithproof\Smokeping\ConfigService;
use Somethingwithproof\Smokeping\DoctorChecks;
use Somethingwithproof\Smokeping\FixedClock;
use Somethingwithproof\Smokeping\FreshnessEvaluator;
use Somethingwithproof\Smokeping\Health;
use Somethingwithproof\Smokeping\HealthRepository;
use Somethingwithproof\Smokeping\MountCheck;
use Somethingwithproof\Smokeping\ObjectRepository;
use Somethingwithproof\Smokeping\ObservationRepository;
use Somethingwithproof\Smokeping\OrphanRrdScanner;
use Somethingwithproof\Smokeping\RemoteReplication;
use Somethingwithproof\Smokeping\Schema;
use Somethingwithproof\Smokeping\Settings;
use Somethingwithproof\Smokeping\TargetRepository;

require_once dirname(__DIR__) . '/support/OperatorStubs.php';

describe('Ecosystem hook registrations', function () {
	afterEach(function () {
		$GLOBALS['__operator_enabled']     = true;
		$GLOBALS['__operator_devices']     = [];
		$GLOBALS['__smokeping_db_assoc']   = [];
		$GLOBALS['__smokeping_db_row']     = [];
		$GLOBALS['__smokeping_db_cell']    = 0;
		$GLOBALS['__smokeping_db_queries'] = [];
		$GLOBALS['__smokeping_options']    = [];
	});

	it('declares all ecosystem hooks in Schema::HOOKS including doctor_register_debug_info and api_register_resources', function () {
		expect(Schema::HOOKS)->toHaveKey('abilities_register', 'smokeping_abilities_register')
			->and(Schema::HOOKS)->toHaveKey('api_register_resources', 'smokeping_api_register_resources')
			->and(Schema::HOOKS)->toHaveKey('doctor_register_checks', 'smokeping_doctor_register_checks')
			->and(Schema::HOOKS)->toHaveKey('doctor_register_debug_info', 'smokeping_doctor_register_debug_info')
			->and(Schema::HOOKS)->toHaveKey('casc_register_providers', 'smokeping_casc_register_providers')
			->and(Schema::HOOKS)->toHaveKey('replicate_out', 'smokeping_replicate_out')
			->and(Schema::HOOKS)->toHaveKey('top_graph_jquery_function', 'smokeping_graph_tree_charts')
			->and(Schema::HOOKS)->toHaveCount(24);

		foreach ([
			'smokeping_abilities_register',
			'smokeping_api_register_resources',
			'smokeping_doctor_register_checks',
			'smokeping_doctor_register_debug_info',
			'smokeping_casc_register_providers',
			'smokeping_replicate_out',
		] as $fn) {
			expect(function_exists($fn))->toBeTrue($fn);
		}
	});

	it('wires setup.php hooks cleanly when enabled and returns early when disabled', function () {
		$GLOBALS['__operator_enabled']  = true;
		$GLOBALS['__operator_devices']  = [['id' => 7, 'description' => 'Edge Router']];
		$GLOBALS['__smokeping_db_cell'] = static function (string $sql): mixed {
			if (str_contains($sql, 'FROM user_auth WHERE')) {
				return 'on';
			}

			return str_contains($sql, 'user_auth_realm') ? 1 : 0;
		};
		$GLOBALS['__smokeping_db_assoc'] = [];
		$GLOBALS['__smokeping_db_row']   = [];

		$registrar = new class {
			/** @var array<string, string> */
			public array $categories = [];
			/** @var array<string, array<string, mixed>> */
			public array $abilities = [];

			public function registerCategory(string $id, string $label): void {
				$this->categories[$id] = $label;
			}

			/** @param array<string, mixed> $def */
			public function register(string $id, array $def): void {
				$this->abilities[$id] = $def;
			}
		};

		smokeping_abilities_register($registrar);
		expect($registrar->abilities)->toHaveKeys(['smokeping-list-targets', 'smokeping-get-health'])
			->and(($registrar->abilities['smokeping-list-targets']['permission'])(42))->toBeTrue()
			->and(($registrar->abilities['smokeping-list-targets']['execute'])(42, new stdClass()))->toBe(['total' => 0, 'targets' => []]);

		$doctorChecks = smokeping_doctor_register_checks(['mode' => 'run', 'plugin' => 'smokeping']);
		expect($doctorChecks)->toHaveCount(4)
			->and(array_is_list($doctorChecks))->toBeTrue();

		foreach ($doctorChecks as $check) {
			expect($check['plugin'])->toBe('smokeping')
				->and($check['id'])->toStartWith('smokeping.')
				->and($check['status'])->toBeIn(['ok', 'warn', 'fail', 'info'])
				->and($check['message'])->not->toBe('');
		}

		$listedChecks = smokeping_doctor_register_checks(['mode' => 'list', 'plugin' => 'smokeping']);
		expect($listedChecks)->toHaveCount(4);

		foreach ($listedChecks as $check) {
			expect($check['status'])->toBe('info')
				->and($check['id'])->toStartWith('smokeping.');
		}

		$debugSections = smokeping_doctor_register_debug_info(['plugin' => 'smokeping']);
		expect($debugSections)->toHaveCount(1)
			->and(array_is_list($debugSections))->toBeTrue()
			->and($debugSections[0]['id'])->toBe('smokeping.overview')
			->and($debugSections[0]['plugin'])->toBe('smokeping')
			->and($debugSections[0]['fields']['config_path']['value'])->toBe('[redacted]')
			->and($debugSections[0]['fields']['mount_path']['value'])->toBe('[redacted]')
			->and($debugSections[0]['fields']['schema_version']['value'])->toBe((string) Schema::VERSION);

		$apiResources = smokeping_api_register_resources([]);
		expect($apiResources)->toHaveCount(1)
			->and(array_is_list($apiResources))->toBeTrue()
			->and($apiResources[0]['plugin'])->toBe('smokeping')
			->and($apiResources[0]['collection'])->toBe('smokepingTargets')
			->and($apiResources[0]['collection'])->toMatch('/^[a-z][A-Za-z0-9]{2,63}$/')
			->and($apiResources[0]['realm_read'])->toBe('smokeping.php')
			->and(is_callable($apiResources[0]['handlers']['list']))->toBeTrue()
			->and(is_callable($apiResources[0]['handlers']['get']))->toBeTrue();

		$cascRegistrar = new class {
			/** @var list<array<string, mixed>> */
			public array $registered = [];

			/** @param array<string, mixed> $descriptor */
			public function register(array $descriptor): void {
				$this->registered[] = $descriptor;
			}
		};
		$cascDescriptor = smokeping_casc_register_providers($cascRegistrar);
		expect($cascRegistrar->registered)->toHaveCount(1)
			->and($cascDescriptor['slug'])->toBe('smokeping')
			->and($cascDescriptor['schemaVersion'])->toBe('1.0');

		$repOut = smokeping_replicate_out(['remote_poller_id' => 1, 'rcnn_id' => false, 'class' => 'all']);
		expect($repOut['remote_poller_id'])->toBe(1);

		// Disabled plugin short-circuits all ecosystem hooks safely without echoing context.
		$GLOBALS['__operator_enabled'] = false;
		$emptyReg                      = new stdClass();
		smokeping_abilities_register($emptyReg);
		expect(smokeping_doctor_register_checks(['mode' => 'run', 'plugin' => 'smokeping']))->toBe([])
			->and(smokeping_doctor_register_debug_info(['plugin' => 'smokeping']))->toBe([])
			->and(smokeping_api_register_resources([['collection' => 'keep']]))->toBe([['collection' => 'keep']])
			->and(smokeping_casc_register_providers(['keep']))->toBe(['keep'])
			->and(smokeping_replicate_out('not-array'))->toBe('not-array');
	});

	it('passes the resources other plugins registered through unchanged when it is disabled', function (mixed $resources) {
		$GLOBALS['__operator_enabled'] = false;

		expect(smokeping_api_register_resources($resources))->toBe($resources);
	})->with([
		'one foreign resource' => [[['plugin' => 'other', 'collection' => 'widgets']]],
		'several resources'    => [[['collection' => 'a'], ['collection' => 'b']]],
		'nothing registered'   => [[]],
	]);

	it('appends its own resource after the ones other plugins registered when it is enabled', function () {
		$GLOBALS['__operator_enabled'] = true;

		$resources = smokeping_api_register_resources([['plugin' => 'other', 'collection' => 'widgets']]);

		expect(array_column($resources, 'collection'))->toBe(['widgets', 'smokepingTargets']);
	});

	it('redacts paths in doctor_register_debug_info, serves api_register_resources handlers, and ships schema YAML with zero cross-plugin imports', function () {
		$settings = Settings::fromRow([
			'smokeping_poller_id'   => '1',
			'smokeping_config_file' => '/secret/internal/smokeping.conf',
			'smokeping_mount_path'  => '/secret/rra/smokeping',
		], '/secret/rra');
		$clock  = new FixedClock(1700001000);
		$doctor = new DoctorChecks(
			$settings,
			new TargetRepository(false),
			new ObservationRepository(false),
			new FreshnessEvaluator($clock, 60),
			new MountCheck(''),
			new OrphanRrdScanner(),
			'/secret/rra',
			false
		);

		$sections   = $doctor->registerDebugInfo(['plugin' => 'smokeping'], Health::never(1), '1.0.0', Schema::VERSION);
		$serialized = (string) json_encode($sections);
		expect($sections)->toHaveCount(1)
			->and($sections[0]['id'])->toBe('smokeping.overview')
			->and($sections[0]['plugin'])->toBe('smokeping')
			->and($serialized)->not->toContain('/secret/internal/smokeping.conf')
			->and($serialized)->not->toContain('/secret/rra/smokeping');

		$GLOBALS['__smokeping_db_assoc'] = static fn (): array => [[
			'id' => 11, 'poller_id' => 1, 'path' => 'Europe/paris', 'host' => 'paris.example',
			'probe' => 'FPing', 'title' => 'Paris', 'step' => 300, 'pings' => 20,
			'present' => 1, 'mode' => 'observed', 'admin_state' => 'enabled',
		]];
		$registered = ApiResources::register([['plugin' => 'other', 'collection' => 'otherItems']]);
		expect($registered)->toHaveCount(2)
			->and($registered[1]['collection'])->toBe('smokepingTargets');

		$listed = ($registered[1]['handlers']['list'])(['user_id' => 1]);
		expect($listed)->toHaveCount(1)
			->and($listed[0]['id'])->toBe('11')
			->and($listed[0]['name'])->toBe('smokepingTargets/11');

		$found = ($registered[1]['handlers']['get'])('11', ['user_id' => 1]);
		expect($found)->not->toBeNull()
			->and($found['path'])->toBe('Europe/paris')
			->and(($registered[1]['handlers']['get'])('999', ['user_id' => 1]))->toBeNull()
			->and(($registered[1]['handlers']['get'])('', ['user_id' => 1]))->toBeNull();

		// Verify static Drupal-style schema separates config from state cleanly.
		$schemaYaml = (string) file_get_contents(dirname(__DIR__, 2) . '/schema/smokeping.schema.yaml');
		expect($schemaYaml)->toContain('plugin: smokeping')
			->and($schemaYaml)->toContain("\nconfig:\n")
			->and($schemaYaml)->toContain("\nstate:\n")
			->and($schemaYaml)->toContain('smokeping_poller_id:')
			->and($schemaYaml)->toContain('plugin_smokeping_observation:');

		// Zero cross-plugin PHP imports in setup.php, DoctorChecks.php, or ApiResources.php.
		foreach (['setup.php', 'lib/DoctorChecks.php', 'lib/ApiResources.php'] as $rel) {
			$src = (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
			expect($src)->not->toMatch('/plugin_(doctor|api)\b/i', $rel)
				->and($src)->not->toMatch('/use\s+[^\n;]*(Doctor|ApiPlugin)\\\\/i', $rel);
		}
	});
});

describe('AbilitiesProvider (abilities_register)', function () {
	afterEach(function () {
		$GLOBALS['__smokeping_db_assoc'] = [];
		$GLOBALS['__smokeping_db_row']   = [];
	});

	it('registers strictly read-only smokeping-list-targets and smokeping-get-health gated by View realm', function () {
		$now      = 1700001000;
		$clock    = new FixedClock($now);
		$settings = Settings::fromRow(['smokeping_poller_id' => '1', 'smokeping_freshness_allowance' => '60'], '/rra');

		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql): array {
			if (str_contains($sql, 'plugin_smokeping_mapping')) {
				return [[
					'id' => 11, 'poller_id' => 1, 'path' => 'Europe/paris', 'host' => 'paris.example',
					'probe' => 'FPing', 'title' => 'Paris', 'step' => 300, 'pings' => 20,
					'present' => 1, 'first_seen' => 1700000000, 'mapped_host_id' => 7,
				]];
			}

			return [[
				'target_id' => 11, 'location' => '', 'observed_at' => 1700000950, 'ingested_at' => 1700000960,
				'expected_interval' => 300, 'pings' => 20, 'loss' => 0, 'median' => 0.012, 'file_present' => 1,
			]];
		};
		$GLOBALS['__smokeping_db_row'] = [
			'poller_id' => 1, 'run_started' => 1700000900, 'run_finished' => 1700000955,
			'run_duration' => 1.2, 'series_total' => 1, 'series_read' => 1,
			'budget_overruns' => 0, 'inventory_at' => 1700000900, 'inventory_status' => 'ok', 'inventory_targets' => 1,
		];

		$provider = new AbilitiesProvider(
			$settings,
			new TargetRepository(false),
			new ObservationRepository(false),
			new HealthRepository(false),
			new FreshnessEvaluator($clock, 60),
			$clock,
			300,
			static fn (int $userId): bool => $userId === 42,
			static fn (int $userId): array => $userId === 42 ? [7 => 'Edge Router'] : []
		);

		$registrar = new class {
			/** @var array<string, string> */
			public array $categories = [];
			/** @var array<string, array<string, mixed>> */
			public array $abilities = [];

			public function registerCategory(string $id, string $label): void {
				$this->categories[$id] = $label;
			}

			/** @param array<string, mixed> $def */
			public function register(string $id, array $def): void {
				$this->abilities[$id] = $def;
			}
		};

		$provider->register($registrar);

		expect($registrar->categories)->toBe(['smokeping' => 'SmokePing'])
			->and(array_keys($registrar->abilities))->toBe(['smokeping-list-targets', 'smokeping-get-health']);

		foreach ($registrar->abilities as $id => $def) {
			expect($def['annotations'])->toBe(['readOnly' => true, 'destructive' => false, 'idempotent' => true], $id)
				->and($def['input_schema']['additionalProperties'])->toBeFalse($id)
				->and($def['output_schema']['additionalProperties'])->toBeFalse($id)
				->and(($def['permission'])(42))->toBeTrue($id)
				->and(($def['permission'])(99))->toBeFalse($id)
				->and(($def['permission'])(0))->toBeFalse($id);
		}

		$list = ($registrar->abilities['smokeping-list-targets']['execute'])(42, (object) ['search' => 'paris', 'limit' => 10]);
		expect($list['total'])->toBe(1)
			->and($list['targets'][0]['path'])->toBe('Europe/paris')
			->and($list['targets'][0]['freshness'])->toBe('current')
			->and($list['targets'][0]['median_ms'])->toBe(12.0);

		$deniedList = ($registrar->abilities['smokeping-list-targets']['execute'])(99, new stdClass());
		expect($deniedList)->toBe(['total' => 0, 'targets' => []]);

		$health = ($registrar->abilities['smokeping-get-health']['execute'])(42, new stdClass());
		expect($health['poller_id'])->toBe(1)
			->and($health['status'])->toBe('ok')
			->and($health['freshness_breaches'])->toBe(0)
			->and($health['stale_series'])->toBe(0);

		// Probe and search non-matches, denied health, error/never/warning health states, and non-registrar object.
		expect(($registrar->abilities['smokeping-list-targets']['execute'])(42, (object) ['probe' => 'DNS']))->toBe(['total' => 0, 'targets' => []])
			->and(($registrar->abilities['smokeping-list-targets']['execute'])(42, (object) ['search' => 'nomatch']))->toBe(['total' => 0, 'targets' => []])
			->and(($registrar->abilities['smokeping-get-health']['execute'])(99, new stdClass())['status'])->toBe('unknown');

		$GLOBALS['__smokeping_db_row']['inventory_status'] = 'error';
		expect(($registrar->abilities['smokeping-get-health']['execute'])(42, new stdClass())['status'])->toBe('error');

		$GLOBALS['__smokeping_db_row']['inventory_status'] = 'never';
		expect(($registrar->abilities['smokeping-get-health']['execute'])(42, new stdClass())['status'])->toBe('unknown');

		$GLOBALS['__smokeping_db_row']['inventory_status'] = 'ok';
		$GLOBALS['__smokeping_db_row']['budget_overruns']  = 2;
		expect(($registrar->abilities['smokeping-get-health']['execute'])(42, new stdClass())['status'])->toBe('warning');

		$provider->register(new stdClass());
	});

	it('ignores targets from other pollers when computing smokeping-get-health', function () {
		$now      = 1700001000;
		$clock    = new FixedClock($now);
		$settings = Settings::fromRow(['smokeping_poller_id' => '2', 'smokeping_freshness_allowance' => '60'], '/rra');

		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql): array {
			if (str_contains($sql, 'plugin_smokeping_mapping')) {
				return [
					[
						'id' => 11, 'poller_id' => 2, 'path' => 'Poller2/ok', 'host' => 'ok.example',
						'probe' => 'FPing', 'title' => 'Ok', 'step' => 300, 'pings' => 20,
						'present' => 1, 'first_seen' => 1700000000, 'mapped_host_id' => 7,
					],
					[
						'id' => 22, 'poller_id' => 3, 'path' => 'Poller3/stale', 'host' => 'stale.example',
						'probe' => 'FPing', 'title' => 'Stale', 'step' => 300, 'pings' => 20,
						'present' => 1, 'first_seen' => 1700000000, 'mapped_host_id' => 7,
					],
				];
			}

			return [
				[
					'target_id' => 11, 'location' => '', 'observed_at' => 1700000950, 'ingested_at' => 1700000960,
					'expected_interval' => 300, 'pings' => 20, 'loss' => 0, 'median' => 0.012, 'file_present' => 1,
				],
				[
					'target_id' => 22, 'location' => '', 'observed_at' => 1700000000, 'ingested_at' => 1700000010,
					'expected_interval' => 300, 'pings' => 20, 'loss' => 0, 'median' => 0.012, 'file_present' => 1,
				],
			];
		};
		$GLOBALS['__smokeping_db_row'] = [
			'poller_id' => 2, 'run_started' => 1700000900, 'run_finished' => 1700000955,
			'run_duration' => 1.0, 'series_total' => 1, 'series_read' => 1,
			'budget_overruns' => 0, 'inventory_at' => 1700000900, 'inventory_status' => 'ok', 'inventory_targets' => 1,
		];

		$provider = new AbilitiesProvider(
			$settings,
			new TargetRepository(false),
			new ObservationRepository(false),
			new HealthRepository(false),
			new FreshnessEvaluator($clock, 60),
			$clock,
			300,
			static fn (int $userId): bool => $userId === 42,
			static fn (int $userId): array => [7 => 'Shared Device']
		);

		$health = $provider->executeGetHealth(42);
		expect($health['poller_id'])->toBe(2)
			->and($health['status'])->toBe('ok')
			->and($health['freshness_breaches'])->toBe(0)
			->and($health['stale_series'])->toBe(0);
	});
});

describe('DoctorChecks (doctor_register_checks)', function () {
	beforeEach(function () {
		$this->root = sys_get_temp_dir() . '/smokeping-doctor-' . getmypid() . '-' . random_int(0, PHP_INT_MAX);
		mkdir($this->root . '/rra/smokeping/Europe', 0755, true);
		touch($this->root . '/rra/smokeping/Europe/paris.rrd');
		touch($this->root . '/rra/smokeping/Europe/orphan.rrd');
		$this->root = (string) realpath($this->root);
	});

	afterEach(function () {
		exec('rm -rf ' . escapeshellarg($this->root));
		$GLOBALS['__smokeping_db_assoc'] = [];
	});

	it('reports stale targets, freshness breaches, orphan RRDs, and config path health', function () {
		$now      = 1700001000;
		$clock    = new FixedClock($now);
		$settings = Settings::fromRow([
			'smokeping_poller_id'           => '1',
			'smokeping_config_file'         => $this->root . '/missing.conf',
			'smokeping_mount_path'          => $this->root . '/rra/smokeping',
			'smokeping_freshness_allowance' => '60',
		], $this->root . '/rra');

		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql): array {
			if (str_contains($sql, 'plugin_smokeping_target')) {
				return [[
					'id' => 1, 'poller_id' => 1, 'path' => 'Europe/paris', 'host' => 'paris.example',
					'probe' => 'FPing', 'step' => 300, 'pings' => 20, 'present' => 1, 'admin_state' => 'enabled',
				]];
			}

			return [[
				'target_id' => 1, 'location' => '', 'observed_at' => 1700000000, 'ingested_at' => 1700000100,
				'expected_interval' => 300, 'pings' => 20, 'loss' => 0, 'median' => 0.01, 'file_present' => 1,
			]];
		};

		$doctor = new DoctorChecks(
			$settings,
			new TargetRepository(false),
			new ObservationRepository(false),
			new FreshnessEvaluator($clock, 60),
			new MountCheck(''),
			new OrphanRrdScanner(),
			$this->root . '/rra',
			true
		);

		$checks = $doctor->register(['mode' => 'run', 'plugin' => 'smokeping']);
		$byId   = [];

		foreach ($checks as $entry) {
			$byId[$entry['id']] = $entry;
		}

		expect(array_keys($byId))->toBe([
			'smokeping.stale_targets',
			'smokeping.freshness_breaches',
			'smokeping.orphan_rrds',
			'smokeping.config_path',
		])
			->and($byId['smokeping.stale_targets']['status'])->toBe('warn')
			->and($byId['smokeping.freshness_breaches']['status'])->toBe('warn')
			->and($byId['smokeping.orphan_rrds']['status'])->toBe('warn')
			->and($byId['smokeping.orphan_rrds']['details'])->toContain('Europe/orphan.rrd')
			->and($byId['smokeping.config_path']['status'])->toBe('fail');

		unlink($this->root . '/rra/smokeping/Europe/orphan.rrd');
		touch($this->root . '/smokeping.conf');
		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql): array {
			if (str_contains($sql, 'plugin_smokeping_target')) {
				return [[
					'id' => 1, 'poller_id' => 1, 'path' => 'Europe/paris', 'host' => 'paris.example',
					'probe' => 'FPing', 'step' => 300, 'pings' => 20, 'present' => 1, 'admin_state' => 'enabled',
				]];
			}

			return [[
				'target_id' => 1, 'location' => '', 'observed_at' => 1700000950, 'ingested_at' => 1700000960,
				'expected_interval' => 300, 'pings' => 20, 'loss' => 0, 'median' => 0.01, 'file_present' => 1,
			]];
		};

		$okSettings = Settings::fromRow([
			'smokeping_poller_id'           => '1',
			'smokeping_config_file'         => $this->root . '/smokeping.conf',
			'smokeping_mount_path'          => $this->root . '/rra/smokeping',
			'smokeping_freshness_allowance' => '60',
		], $this->root . '/rra');
		$okDoctor = new DoctorChecks($okSettings, new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), new MountCheck(''), new OrphanRrdScanner(), $this->root . '/rra', true);
		$okById   = array_column($okDoctor->run(), null, 'id');
		expect($okById['smokeping.stale_targets']['status'])->toBe('ok')
			->and($okById['smokeping.freshness_breaches']['status'])->toBe('ok')
			->and($okById['smokeping.orphan_rrds']['status'])->toBe('ok');

		// Non-reader host + empty targets map to canonical info status
		$GLOBALS['__smokeping_db_assoc'] = [];
		$remoteDoctor                    = new DoctorChecks($okSettings, new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), new MountCheck(''), new OrphanRrdScanner(), $this->root . '/rra', false);
		$remoteById                      = array_column($remoteDoctor->run(), null, 'id');
		expect($remoteById['smokeping.stale_targets']['status'])->toBe('info')
			->and($remoteById['smokeping.freshness_breaches']['status'])->toBe('info')
			->and($remoteById['smokeping.orphan_rrds']['status'])->toBe('info');

		// Missing mount on reader host -> fail
		$badMountSettings = Settings::fromRow([
			'smokeping_poller_id'   => '1',
			'smokeping_config_file' => $this->root . '/smokeping.conf',
			'smokeping_mount_path'  => $this->root . '/rra/missing_mount',
		], $this->root . '/rra');
		$badMountDoctor = new DoctorChecks($badMountSettings, new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), new MountCheck(''), new OrphanRrdScanner(), $this->root . '/rra', true);
		$badById        = array_column($badMountDoctor->run(), null, 'id');
		expect($badById['smokeping.orphan_rrds']['status'])->toBe('fail');

		// Non-reader host with missing mount outside rra_path must report info, never fail
		$nonReaderBadMount = new DoctorChecks(
			Settings::fromRow([
				'smokeping_poller_id'   => '2',
				'smokeping_config_file' => '/nonexistent/remote.conf',
				'smokeping_mount_path'  => '/outside/nonexistent/mount',
			], $this->root . '/rra'),
			new TargetRepository(false),
			new ObservationRepository(false),
			new FreshnessEvaluator($clock, 60),
			new MountCheck(''),
			new OrphanRrdScanner(),
			$this->root . '/rra',
			false
		);
		$nonReaderById = array_column($nonReaderBadMount->run(), null, 'id');
		expect($nonReaderById['smokeping.config_path']['status'])->toBe('info')
			->and($nonReaderById['smokeping.orphan_rrds']['status'])->toBe('info');
	});

	it('treats disabled present targets as owned RRDs and warns on incomplete orphan scans', function () {
		$now = 1700001000;
		$clock = new FixedClock($now);
		unlink($this->root . '/rra/smokeping/Europe/orphan.rrd');
		touch($this->root . '/rra/smokeping/Europe/disabled.rrd');
		touch($this->root . '/smokeping.conf');

		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql): array {
			if (str_contains($sql, 'plugin_smokeping_target') && str_contains($sql, 'admin_state')) {
				return [[
					'id' => 1, 'poller_id' => 1, 'path' => 'Europe/paris', 'host' => 'paris.example',
					'probe' => 'FPing', 'step' => 300, 'pings' => 20, 'present' => 1, 'admin_state' => 'enabled',
				]];
			}

			if (str_contains($sql, 'plugin_smokeping_target')) {
				return [
					[
						'id' => 1, 'poller_id' => 1, 'path' => 'Europe/paris', 'host' => 'paris.example',
						'probe' => 'FPing', 'step' => 300, 'pings' => 20, 'present' => 1, 'admin_state' => 'enabled',
					],
					[
						'id' => 2, 'poller_id' => 1, 'path' => 'Europe/disabled', 'host' => 'disabled.example',
						'probe' => 'FPing', 'step' => 300, 'pings' => 20, 'present' => 1, 'admin_state' => 'disabled',
					],
				];
			}

			return [[
				'target_id' => 1, 'location' => '', 'observed_at' => 1700000950, 'ingested_at' => 1700000960,
				'expected_interval' => 300, 'pings' => 20, 'loss' => 0, 'median' => 0.01, 'file_present' => 1,
			]];
		};

		$settings = Settings::fromRow([
			'smokeping_poller_id'           => '1',
			'smokeping_config_file'         => $this->root . '/smokeping.conf',
			'smokeping_mount_path'          => $this->root . '/rra/smokeping',
			'smokeping_freshness_allowance' => '60',
		], $this->root . '/rra');

		$doctor = new DoctorChecks($settings, new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), new MountCheck(''), new OrphanRrdScanner(), $this->root . '/rra', true);
		$byId   = array_column($doctor->run(), null, 'id');
		expect($byId['smokeping.orphan_rrds']['status'])->toBe('ok')
			->and($byId['smokeping.stale_targets']['status'])->toBe('ok');

		// Truncated scan with 0 orphans must warn instead of reporting clean ok
		$budgetDoctor = new DoctorChecks($settings, new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), new MountCheck(''), new OrphanRrdScanner(1, 5.0), $this->root . '/rra', true);
		$budgetById   = array_column($budgetDoctor->run(), null, 'id');
		expect($budgetById['smokeping.orphan_rrds']['status'])->toBe('warn')
			->and($budgetById['smokeping.orphan_rrds']['message'])->toContain('scan budget reached');

		// Depth-limited scan with 0 orphans must warn instead of reporting clean ok
		$depthDoctor = new DoctorChecks($settings, new TargetRepository(false), new ObservationRepository(false), new FreshnessEvaluator($clock, 60), new MountCheck(''), new OrphanRrdScanner(20000, 5.0, 0), $this->root . '/rra', true);
		$depthById   = array_column($depthDoctor->run(), null, 'id');
		expect($depthById['smokeping.orphan_rrds']['status'])->toBe('warn')
			->and($depthById['smokeping.orphan_rrds']['message'])->toContain('depth limit reached');
	});
});

describe('CascProvider (casc_register_providers)', function () {
	afterEach(function () {
		$GLOBALS['__smokeping_db_assoc'] = [];
		$GLOBALS['__smokeping_db_exec']  = [];
	});

	it('bridges export, validate, plan, and apply over array payloads via 1-argument ProviderRegistrar', function () {
		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql): array {
			if (str_contains($sql, 'FROM poller')) {
				return [['id' => 1]];
			}

			return [];
		};

		$service  = new ConfigService(new ConfigRepository(false, '/rra'));
		$provider = new CascProvider($service, new FixedClock(1700000000));

		// 1-argument ProviderRegistrar support
		$objReg = new class {
			/** @var list<array<string, mixed>> */
			public array $providers = [];

			/** @param array<string, mixed> $desc */
			public function register(array $desc): void {
				$this->providers[] = $desc;
			}
		};
		$descriptor = $provider->register($objReg);
		expect($objReg->providers)->toHaveCount(1)
			->and($descriptor['slug'])->toBe('smokeping')
			->and($descriptor['schemaVersion'])->toBe('1.0');

		// Direct return and array accumulator support
		expect($provider->register()['slug'])->toBe('smokeping')
			->and($provider->register([]))->toHaveKey('smokeping');

		$exported = ($descriptor['export'])([]);
		expect($exported['schemaVersion'])->toBe('1.0')
			->and($exported['config']['schema_version'])->toBe(1);

		expect(($descriptor['validate'])($exported))->toBe([]);
		expect(($descriptor['plan'])($exported, []))->toBe([]);

		// Desired change triggers plan item with plan_hash
		$changed                          = $exported['config'];
		$changed['settings']['smokeping_freshness_allowance'] = 120;
		$plan                                                 = ($descriptor['plan'])($changed, []);
		expect($plan)->not->toBe([])
			->and($plan[0]['operation'])->toBe('update')
			->and($plan[0]['key'])->toBe('smokeping')
			->and($plan[0]['plan_hash'])->not->toBe('');

		// Invalid payload returns non-empty list<string> and error plan/apply
		$bad = ($descriptor['validate'])(['schema_version' => 999]);
		expect($bad)->not->toBe([])
			->and(array_is_list($bad))->toBeTrue();

		$badPlan = ($descriptor['plan'])(['schema_version' => 999], []);
		expect($badPlan)->not->toBe([])
			->and($badPlan[0]['operation'])->toBe('error');

		$badApply = ($descriptor['apply'])(['schema_version' => 999], 'wrong', ['user_id' => 1]);
		expect($badApply['ok'])->toBeFalse()
			->and($badApply['applied'])->toBeFalse()
			->and($badApply['errors'])->not->toBe([]);

		$mismatchApply = ($descriptor['apply'])($exported, '0000000000000000', ['user_id' => 1]);
		expect($mismatchApply['ok'])->toBeFalse()
			->and($mismatchApply['applied'])->toBeFalse();

		$okApply = ($descriptor['apply'])($changed, $plan[0]['plan_hash'], ['user_id' => 1]);
		expect($okApply['ok'])->toBeTrue()
			->and($okApply['applied'])->toBeTrue()
			->and($okApply['errors'])->toBe([]);
	});
});

describe('RemoteReplication (replicate_out)', function () {
	afterEach(function () {
		$GLOBALS['__smokeping_db_assoc']        = [];
		$GLOBALS['__smokeping_db_queries']      = [];
		$GLOBALS['__smokeping_db_cell']         = 0;
		$GLOBALS['__smokeping_db_table_exists'] = true;
	});

	it('replicates only poller-scoped configuration tables for remote pollers and skips local poller 1', function () {
		$GLOBALS['__smokeping_db_assoc'] = static function (string $sql, array $params): array {
			expect($params)->toBe([2]);

			if (str_contains($sql, 'FROM plugin_smokeping_target')) {
				return [['id' => 5, 'poller_id' => 2, 'path' => 'Remote/node']];
			}

			if (str_contains($sql, 'FROM plugin_smokeping_mapping')) {
				return [['target_id' => 5, 'host_id' => 33]];
			}

			return [];
		};

		$replication = new RemoteReplication(new TargetRepository(false), new ObjectRepository(false));
		$captured    = [];
		$replicator  = static function ($rcnnId, array $rows, string $table, int $pollerId) use (&$captured): void {
			$captured[$table] = ['poller_id' => $pollerId, 'rows' => $rows];
		};

		// Poller 1 (local mode) must not trigger remote table replication.
		$replication->handle(['remote_poller_id' => 1, 'rcnn_id' => 'conn1', 'class' => 'all'], $replicator);
		expect($captured)->toBe([]);

		// Remote poller 2 replicates scoped configuration tables only (no observation/health tables).
		$replication->handle(['remote_poller_id' => 2, 'rcnn_id' => 'conn2', 'class' => 'all'], $replicator);
		expect(array_keys($captured))->toBe([
			'plugin_smokeping_target',
			'plugin_smokeping_mapping',
			'plugin_smokeping_object',
			'plugin_smokeping_relink',
		])
			->and($captured['plugin_smokeping_target']['rows'])->toHaveCount(1)
			->and($captured['plugin_smokeping_mapping']['rows'])->toHaveCount(1);

		expect($replication->payloadForPoller(1))->toBe([]);

		// Non-matching replication class is ignored; poller_id fallback key works.
		$captured = [];
		$replication->handle(['poller_id' => 2, 'rcnn_id' => 'conn2', 'class' => 'hosts'], $replicator);
		expect($captured)->toBe([]);
		$replication->handle(['poller_id' => 2, 'rcnn_id' => 'conn2', 'class' => 'plugins'], $replicator);
		expect(array_keys($captured))->toHaveCount(4);
	});

	it('discards untraceable readings when target IDs return after an empty sync', function () {
		expect(RemoteReplication::planTargetReconciliation([], [
			['id' => 5, 'poller_id' => 2, 'path' => 'Remote/new'],
		]))->toBe(['remap' => [], 'drop' => [5]]);

		// Known identities keep their readings, including a move to a previously unused ID.
		expect(RemoteReplication::planTargetReconciliation(
			[
				5 => ['poller_id' => 2, 'path' => 'Remote/new'],
				6 => ['poller_id' => 2, 'path' => 'Remote/moved'],
			],
			[
				['id' => 5, 'poller_id' => 2, 'path' => 'Remote/new'],
				['id' => 7, 'poller_id' => 2, 'path' => 'Remote/moved'],
				['id' => 8, 'poller_id' => 2, 'path' => 'Remote/another'],
			]
		))->toBe(['remap' => [6 => 7], 'drop' => [8]]);
	});

	it('checks both tables on the selected collector even if another collector had neither', function () {
		$empty = $this->createStub(PDO::class);
		$live  = $this->createMock(PDO::class);
		$live->expects($this->once())->method('beginTransaction')->willReturn(true);
		$live->expects($this->once())->method('commit')->willReturn(true);

		$GLOBALS['__smokeping_db_table_exists'] = false;
		$GLOBALS['__smokeping_db_cell']         = static fn (string $sql, array $params, PDO $connection): string => $connection === $live ? '1' : '0';
		$GLOBALS['__smokeping_db_assoc']        = [['id' => 5, 'poller_id' => 3, 'path' => 'Remote/same']];
		$GLOBALS['__smokeping_db_exec']         = [];

		expect((new TargetRepository($empty))->identityMap())->toBe([])
			->and((new TargetRepository($live))->identityMap())->toBe([5 => ['poller_id' => 3, 'path' => 'Remote/same']])
			->and((new ObservationRepository($empty))->reconcileTargetIds([], [7]))->toBeTrue()
			->and($GLOBALS['__smokeping_db_exec'])->toBe([])
			->and((new ObservationRepository($live))->reconcileTargetIds([], [7]))->toBeTrue()
			->and(array_column($GLOBALS['__smokeping_db_exec'], 'params'))->toContain([7]);
	});

	it('leaves an existing transaction on the collector untouched', function () {
		$remote = $this->createMock(PDO::class);
		$remote->method('beginTransaction')->willThrowException(new PDOException('Already in a transaction'));
		$remote->method('inTransaction')->willReturn(true);
		$remote->expects($this->never())->method('commit');
		$remote->expects($this->never())->method('rollBack');
		$GLOBALS['__smokeping_db_cell'] = 1;
		$GLOBALS['__smokeping_db_exec'] = [];

		expect((new ObservationRepository($remote))->reconcileTargetIds([], [7]))->toBeFalse()
			->and($GLOBALS['__smokeping_db_exec'])->toBe([]);
	});

	it('reports a failed collector commit and rolls back its own transaction', function () {
		$remote = $this->createMock(PDO::class);
		$remote->method('beginTransaction')->willReturn(true);
		$remote->method('inTransaction')->willReturn(true);
		$remote->expects($this->once())->method('commit')->willReturn(false);
		$remote->expects($this->once())->method('rollBack')->willReturn(true);
		$GLOBALS['__smokeping_db_cell'] = 1;
		$GLOBALS['__smokeping_db_exec'] = [];

		expect((new ObservationRepository($remote))->reconcileTargetIds([], [7]))->toBeFalse();
	});

	it('refuses replication when either table lookup fails', function (string $unreadable) {
		$GLOBALS['__smokeping_db_exec']  = [];
		$GLOBALS['__smokeping_db_cell']  = static fn (string $sql, array $params): int|false => $params[0] === $unreadable ? false : 1;
		$GLOBALS['__smokeping_db_assoc'] = static fn (string $sql): array => str_contains($sql, 'FROM plugin_smokeping_target WHERE')
			? [['id' => 5, 'poller_id' => 2, 'path' => 'Remote/new']]
			: [];

		$replicated  = [];
		$replication = new RemoteReplication(new TargetRepository(false), new ObjectRepository(false));
		$replication->handle(
			['remote_poller_id' => 2, 'rcnn_id' => $this->createStub(PDO::class)],
			static function ($connection, array $rows, string $table) use (&$replicated): void {
				$replicated[] = $table;
			}
		);

		expect($replicated)->toBe([])->and($GLOBALS['__smokeping_db_exec'])->toBe([]);
	})->with(['plugin_smokeping_target', 'plugin_smokeping_observation']);

	it('reconciles swapped or colliding remote target IDs before replacing remote tables and refuses on error', function () {
		// Pure planning checks
		expect(RemoteReplication::planTargetReconciliation(
			[5 => ['poller_id' => 2, 'path' => 'Remote/alpha']],
			[['id' => 5, 'poller_id' => 2, 'path' => 'Remote/alpha']]
		))->toBe(['remap' => [], 'drop' => []]);

		expect(RemoteReplication::planTargetReconciliation(
			[
				5 => ['poller_id' => 2, 'path' => 'Remote/alpha'],
				6 => ['poller_id' => 2, 'path' => 'Remote/beta'],
				7 => ['poller_id' => 2, 'path' => 'Remote/retired'],
			],
			[
				['id' => 5, 'poller_id' => 2, 'path' => 'Remote/beta'],
				['id' => 6, 'poller_id' => 2, 'path' => 'Remote/alpha'],
			]
		))->toBe(['remap' => [5 => 6, 6 => 5], 'drop' => [7]]);

		// End-to-end handle(): swapped IDs remap cached observations before calling replicator
		$GLOBALS['__smokeping_db_cell']         = 1;
		$GLOBALS['__smokeping_db_exec']         = [];
		$GLOBALS['__smokeping_db_fail']         = null;
		$GLOBALS['__smokeping_db_assoc']        = static function (string $sql, array $params): array {
			if (str_contains($sql, 'SELECT id, poller_id, path FROM plugin_smokeping_target')) {
				return [
					['id' => 5, 'poller_id' => 2, 'path' => 'Remote/alpha'],
					['id' => 6, 'poller_id' => 2, 'path' => 'Remote/beta'],
				];
			}

			if (str_contains($sql, 'FROM plugin_smokeping_target WHERE poller_id = ?')) {
				return [
					['id' => 5, 'poller_id' => 2, 'path' => 'Remote/beta'],
					['id' => 6, 'poller_id' => 2, 'path' => 'Remote/alpha'],
				];
			}

			if (str_contains($sql, 'FROM plugin_smokeping_observation WHERE target_id IN')) {
				return [
					[
						'target_id' => 5, 'location' => '', 'observed_at' => 1700000900, 'ingested_at' => 1700000910,
						'expected_interval' => 300, 'pings' => 20, 'loss' => 1.0, 'median' => 0.015, 'file_present' => 1, 'revision' => 'r1',
					],
				];
			}

			return [];
		};

		$replication = new RemoteReplication(new TargetRepository(false), new ObjectRepository(false));
		$replicated  = [];
		$replicator  = static function ($rcnnId, array $rows, string $table, int $pollerId) use (&$replicated): void {
			$replicated[$table] = $rows;
		};

		$replication->handle(
			['remote_poller_id' => 2, 'rcnn_id' => 'conn2', 'class' => 'all'],
			$replicator,
			new TargetRepository(false),
			new ObservationRepository(false)
		);

		expect($replicated)->toHaveKey('plugin_smokeping_target');
		$replaceCalls = array_values(array_filter($GLOBALS['__smokeping_db_exec'], static fn (array $q): bool => str_contains($q['sql'], 'REPLACE INTO plugin_smokeping_observation')));
		expect($replaceCalls)->toHaveCount(1)
			->and($replaceCalls[0]['params'][0])->toBe(6);

		// When observation reconciliation fails, replication is refused without calling replicator
		$replicated                    = [];
		$GLOBALS['__smokeping_db_fail'] = 'DELETE FROM plugin_smokeping_observation';
		$replication->handle(
			['remote_poller_id' => 2, 'rcnn_id' => 'conn2', 'class' => 'all'],
			$replicator,
			new TargetRepository(false),
			new ObservationRepository(false)
		);
		expect($replicated)->toBe([]);
		$GLOBALS['__smokeping_db_fail'] = null;
	});
});
