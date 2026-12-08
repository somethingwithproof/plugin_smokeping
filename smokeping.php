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

chdir('../../');
include('./include/auth.php');
include_once('./plugins/smokeping/setup.php');

if (!smokeping_page_start()) {
	exit;
}

$smokeping_settings = smokeping_settings();
$smokeping_devices  = array();

foreach (get_allowed_devices() as $smokeping_device) {
	$smokeping_devices[(int) $smokeping_device['id']] = $smokeping_device['description'];
}

// The graph button links here with the device whose graph was open. The filter
// only narrows the devices the user may already see.
$smokeping_host_id = 0;

if (isset_request_var('host_id')) {
	$smokeping_only    = (int) get_filter_request_var('host_id');
	$smokeping_host_id = $smokeping_only;

	$smokeping_devices = array_intersect_key($smokeping_devices, array($smokeping_only => true));
}

$smokeping_search = isset_request_var('filter') ? (string) get_nfilter_request_var('filter') : '';
$smokeping_probe  = isset_request_var('probe') ? (string) get_nfilter_request_var('probe') : '';
$smokeping_state  = isset_request_var('state') ? (string) get_nfilter_request_var('state') : 'all';
$smokeping_pnum   = isset_request_var('page') ? (int) get_nfilter_request_var('page') : 1;
$smokeping_rows   = isset_request_var('rows') ? (int) get_nfilter_request_var('rows') : 0;
$smokeping_action = isset_request_var('action') ? (string) get_nfilter_request_var('action') : '';

$smokeping_filter = new \Somethingwithproof\Smokeping\TargetFilter(
	$smokeping_search,
	$smokeping_probe,
	'all',
	'all',
	$smokeping_state,
	$smokeping_pnum,
	$smokeping_rows,
	isset_request_var('target_id') ? (int) get_filter_request_var('target_id') : 0,
	section: isset_request_var('section') ? (string) get_nfilter_request_var('section') : ''
);

$smokeping_clock = new \Somethingwithproof\Smokeping\SystemClock();
$smokeping_page  = new \Somethingwithproof\Smokeping\ViewPage(
	new \Somethingwithproof\Smokeping\TargetRepository(false),
	new \Somethingwithproof\Smokeping\ObservationRepository(false),
	new \Somethingwithproof\Smokeping\FreshnessEvaluator($smokeping_clock, $smokeping_settings->freshnessAllowance),
	new \Somethingwithproof\Smokeping\MaintMaintenance(),
	$smokeping_clock,
	$config['url_path'] ?? '../../',
	$config['base_path'] ?? ''
);

if ($smokeping_action === 'export_csv') {
	$smokeping_csv = \Somethingwithproof\Smokeping\CsvExporter::exportTargets($smokeping_page->rows($smokeping_devices, $smokeping_filter));
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="smokeping-targets.csv"');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: no-store');
	print $smokeping_csv;
	exit;
}

$smokeping_root = null;
if (is_readable($smokeping_settings->configFile)) {
	try {
		$smokeping_root = (new \Somethingwithproof\Smokeping\SmokepingConfigParser())->parseFile($smokeping_settings->configFile);
	} catch (\Somethingwithproof\Smokeping\SmokepingConfigError $e) {
		// Stored measurements remain available if the poller's configuration is unavailable.
	}
}
if ($smokeping_action === 'compare') {
	include_once($config['library_path'] . '/rrd.php');
	$smokeping_window = isset_request_var('window') ? (int) get_filter_request_var('window') : 0;
	$smokeping_png = \Somethingwithproof\Smokeping\ObserverGraph::image(
		$smokeping_filter->targetId, $smokeping_window, $smokeping_devices, $smokeping_root, $config['rra_path'], $smokeping_clock->now()
	);
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	if ($smokeping_png === null) {
		http_response_code(404);
	} else {
		header('Content-Type: image/png');
		print $smokeping_png;
	}
	exit;
}

$smokeping_refresh = (int) read_user_setting('page_refresh');
if ($smokeping_refresh > 0) {
	set_page_refresh(['seconds' => $smokeping_refresh, 'page' => $_SERVER['REQUEST_URI'], 'logout' => false]);
}

$smokeping_plugin_url = ($config['url_path'] ?? '../../') . 'plugins/smokeping/';
$smokeping_viewer_url = $smokeping_plugin_url . 'smokeping.php';
$smokeping_is_charts = $smokeping_action === 'charts';
$smokeping_charts = $smokeping_root?->child('Presentation')?->child('charts');
$smokeping_chart = isset_request_var('chart') ? (string) get_nfilter_request_var('chart') : '';
$smokeping_menu_filter = isset_request_var('menu_filter') ? (string) get_nfilter_request_var('menu_filter') : '';
$smokeping_mapped = (new \Somethingwithproof\Smokeping\TargetRepository(false))->mappedTo(array_keys($smokeping_devices));

top_graph_header();
?>
<link rel="stylesheet" href="<?php print html_escape($smokeping_plugin_url . 'include/viewer.css'); ?>">
<div class="smokeping-viewer">
	<details class="smokeping-sidebar" open>
		<summary><?php print html_escape(__('SmokePing', 'smokeping')); ?></summary>
		<nav id="smokeping-navigation" aria-label="<?php print html_escape(__('SmokePing', 'smokeping')); ?>">
			<label for="smokeping-menu-filter"><?php print html_escape(__('Filter menu', 'smokeping')); ?></label>
			<input type="search" id="smokeping-menu-filter" maxlength="200" value="<?php print html_escape($smokeping_menu_filter); ?>">
			<?php
			print \Somethingwithproof\Smokeping\TargetNavigation::render($smokeping_root?->child('Targets'), $smokeping_mapped,
				$smokeping_filter, $smokeping_host_id, $smokeping_viewer_url, !$smokeping_is_charts);
			print \Somethingwithproof\Smokeping\SorterCharts::navigation($smokeping_charts, $smokeping_viewer_url,
				$smokeping_host_id, $smokeping_is_charts, $smokeping_chart);
			?>
			<p id="smokeping-menu-empty" role="status" hidden><?php print html_escape(__('No matching menu entries.', 'smokeping')); ?></p>
		</nav>
	</details>
	<div class="smokeping-viewer-content">
<?php
if (api_plugin_user_realm_auth('smokeping_operator.php')) {
	print '<p><a href="smokeping_operator.php">' . html_escape(__('SmokePing Operations', 'smokeping')) . '</a></p>';
}
if ($smokeping_is_charts) {
	\Somethingwithproof\Smokeping\SorterCharts::render(
		$smokeping_charts, $smokeping_chart, $smokeping_root, array_keys($smokeping_devices),
		$smokeping_settings, (int) ($config['poller_id'] ?? 1), $config['rra_path'], $config['url_path'] ?? '../../', $smokeping_clock->now()
	);
} else {
	$smokeping_page->render($smokeping_devices, $smokeping_filter, $smokeping_host_id, $smokeping_root, $smokeping_mapped);
}
?>
	</div>
</div>
<script <?php print CactiSecureHeaders::getNonceAttribute(); ?> src="<?php print html_escape($smokeping_plugin_url . 'include/viewer.js'); ?>"></script>
<?php
// Cacti's footer gives guest sessions a long logout timer. As on the Graphs tab,
// use its graph refresh timer after the footer initializes the session variables.
if ($smokeping_refresh > 0) {
	?>
	<script <?php print CactiSecureHeaders::getNonceAttribute(); ?>>
	$(function() {
		refreshIsLogout = false;
		refreshMSeconds = <?php print $smokeping_refresh * 1000; ?>;
		setupPageTimeout();
	});
	</script>
	<?php
}
bottom_footer();
