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
 * Reads of Cacti's own object tables (templates, devices, data sources,
 * graphs). Writes to those tables go through Cacti's API functions, never
 * through SQL here.
 */
final class CactiObjectRepository {
	/**
	 * Create a new CactiObjectRepository instance.
	 *
	 * @param \PDO|false $connection Connection.
	 */
	public function __construct(private readonly \PDO|false $connection) {
	}

	/** Keep existing version 4 graph items when adding the five-ping templates. */
	public function adoptFivePingBundle(): bool {
		return db_execute_prepared('UPDATE plugin_smokeping_object SET template_version = ? WHERE template_version = ?', [5, 4], true, $this->connection) !== false;
	}

	/**
	 * The profile data templates import against; the stock default is id 1.
	 */
	public function defaultProfileId(): int {
		$id = (int) db_fetch_cell_prepared("SELECT id FROM data_source_profiles WHERE `default` = 'on' ORDER BY id LIMIT 1", [], '', true, $this->connection);

		return $id > 0 ? $id : 1;
	}

	/**
	 * Device template count.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function deviceTemplateCount(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM host_template WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * Graph template count.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function graphTemplateCount(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM graph_templates WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * Data template count.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function dataTemplateCount(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM data_template WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * Data input count.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function dataInputCount(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM data_input WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * The input field of a data input method, by its data name.
	 */
	public function dataInputFieldId(string $dataInputName, string $dataName): int {
		return (int) db_fetch_cell_prepared("SELECT f.id FROM data_input_fields AS f INNER JOIN data_input AS i ON i.id = f.data_input_id WHERE i.name = ? AND f.data_name = ? AND f.input_output = 'in'", [$dataInputName, $dataName], '', true, $this->connection);
	}

	/**
	 * Data template id.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function dataTemplateId(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT id FROM data_template WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * @param list<int> $hostIds
	 * @return array<int, array{description: string, hostname: string, poller_id: int}>
	 */
	public function devices(array $hostIds): array {
		$hostIds = array_values(array_unique(array_filter(array_map('intval', $hostIds), fn (int $id) => $id > 0)));

		if ($hostIds === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($hostIds), '?'));
		$rows         = Row::rows(db_fetch_assoc_prepared("SELECT id, description, hostname, poller_id FROM host WHERE id IN ($placeholders)", $hostIds, true, $this->connection));
		$devices      = [];

		foreach ($rows as $row) {
			$devices[Row::int($row, 'id')] = ['description' => Row::string($row, 'description'), 'hostname' => Row::string($row, 'hostname'), 'poller_id' => Row::int($row, 'poller_id')];
		}

		return $devices;
	}

	/**
	 * Point a summary data source at another series, the value of its input field.
	 *
	 * @return bool Whether the database accepted the change.
	 */
	public function setSummarySeries(int $localDataId, string $series): bool {
		return db_execute_prepared("UPDATE data_input_data AS v
			INNER JOIN data_template_data AS d ON d.id = v.data_template_data_id
			INNER JOIN data_input_fields AS f ON f.id = v.data_input_field_id
			SET v.value = ?
			WHERE d.local_data_id = ? AND f.data_name = 'series' AND f.input_output = 'in'", [$series, $localDataId], true, $this->connection) !== false;
	}

	/**
	 * Descriptions of the devices that have a summary data source but are
	 * polled by a poller other than the reader's, whose cache they cannot see.
	 *
	 * @return list<string>
	 */
	public function summaryDevicesOffPoller(int $pollerId): array {
		$rows = Row::rows(db_fetch_assoc_prepared("SELECT DISTINCT h.description
			FROM plugin_smokeping_object AS o
			INNER JOIN host AS h ON h.id = o.host_id
			WHERE o.state = 'summary' AND h.poller_id <> ?
			ORDER BY h.description", [$pollerId], true, $this->connection));

		return array_values(array_map(fn (array $row) => Row::string($row, 'description'), $rows));
	}

	/**
	 * How many live or archived smoke graphs are still on the templates of
	 * the loss colors other than $selected, split into those the main poller
	 * has yet to move and those whose last template change failed
	 * (template_failed), for the health page.
	 *
	 * @return array{pending: int, failed: int}
	 */
	public function graphsOnOtherLossColors(LossColors $selected): array {
		$templateIds = [];

		foreach (TemplateInstaller::PINGS as $pings) {
			$id = $this->graphTemplateId(TemplateInstaller::graphTemplateName($pings, $selected->other()));

			if ($id > 0) {
				$templateIds[] = $id;
			}
		}

		if ($templateIds === []) {
			return ['pending' => 0, 'failed' => 0];
		}

		$row = db_fetch_row_prepared('SELECT SUM(o.template_failed = 0) AS pending, SUM(o.template_failed > 0) AS failed
			FROM plugin_smokeping_object AS o
			INNER JOIN graph_local AS gl ON gl.id = o.local_graph_id
			WHERE gl.graph_template_id IN (' . implode(', ', array_fill(0, count($templateIds), '?')) . ')
				AND o.state IN (?, ?)', array_merge($templateIds, [ObjectRepository::ACTIVE, ObjectRepository::ARCHIVED]), true, $this->connection);

		return ['pending' => (int) ($row['pending'] ?? 0), 'failed' => (int) ($row['failed'] ?? 0)];
	}

	/**
	 * Whether the Thold plugin schema is present.
	 */
	public function tholdInstalled(): bool {
		return db_table_exists('thold_data', true, $this->connection);
	}

	/**
	 * Create an enabled Thold high threshold on a summary data source's
	 * loss_pct RRD item if no threshold with the same name already exists on
	 * that data source. Returns the created threshold id, or null when skipped.
	 */
	public function createTholdThreshold(int $hostId, int $localDataId, string $name, float $hiValue, int $failTrigger): ?int {
		if (!$this->tholdInstalled() || $hostId < 1 || $localDataId < 1 || $failTrigger < 1) {
			return null;
		}

		$existing = (int) db_fetch_cell_prepared(
			"SELECT id FROM thold_data WHERE local_data_id = ? AND data_source_name = 'loss_pct' AND name = ? LIMIT 1",
			[$localDataId, $name],
			'',
			true,
			$this->connection
		);

		if ($existing > 0) {
			return null;
		}

		$rrdId = (int) db_fetch_cell_prepared(
			"SELECT id FROM data_template_rrd WHERE local_data_id = ? AND data_source_name = 'loss_pct' LIMIT 1",
			[$localDataId],
			'',
			true,
			$this->connection
		);

		$graphId = (int) db_fetch_cell_prepared(
			'SELECT local_graph_id FROM plugin_smokeping_object WHERE local_data_id = ? LIMIT 1',
			[$localDataId],
			'',
			true,
			$this->connection
		);

		$ok = db_execute_prepared(
			"INSERT INTO thold_data
				(name, host_id, local_data_id, data_template_rrd_id, local_graph_id, data_source_name, thold_type, thold_hi, thold_fail_trigger, thold_enabled)
			VALUES (?, ?, ?, ?, ?, 'loss_pct', 0, ?, ?, 'on')",
			[$name, $hostId, $localDataId, $rrdId, $graphId, $hiValue, $failTrigger],
			true,
			$this->connection
		);

		if ($ok === false) {
			return null;
		}

		$createdId = (int) db_fetch_cell_prepared(
			"SELECT id FROM thold_data WHERE local_data_id = ? AND data_source_name = 'loss_pct' AND name = ? ORDER BY id DESC LIMIT 1",
			[$localDataId, $name],
			'',
			true,
			$this->connection
		);

		return $createdId > 0 ? $createdId : null;
	}

	/**
	 * Whether $userId is an enabled Cacti user granted the plugin realm for
	 * $file (either directly or through an enabled user group). Never reads
	 * session state, making it safe for bearer-token Abilities callbacks.
	 */
	public function userHasPluginRealm(int $userId, string $plugin, string $file): bool {
		if ($userId < 1 || $plugin === '' || $file === '') {
			return false;
		}

		$enabled = db_fetch_cell_prepared("SELECT enabled FROM user_auth WHERE id = ? AND enabled = 'on'", [$userId], '', true, $this->connection);

		if ($enabled !== 'on') {
			return false;
		}

		$direct = (int) db_fetch_cell_prepared(
			'SELECT COUNT(*)
			FROM user_auth_realm AS uar
			INNER JOIN plugin_realms AS pr ON pr.id + 100 = uar.realm_id
			WHERE uar.user_id = ? AND pr.plugin = ? AND FIND_IN_SET(?, pr.file) > 0',
			[$userId, $plugin, $file],
			'',
			true,
			$this->connection
		);

		if ($direct > 0) {
			return true;
		}

		if (!db_table_exists('user_auth_group_realm', true, $this->connection)) {
			return false;
		}

		$group = (int) db_fetch_cell_prepared(
			"SELECT COUNT(*)
			FROM user_auth_group_members AS uagm
			INNER JOIN user_auth_group AS uag ON uag.id = uagm.group_id AND uag.enabled = 'on'
			INNER JOIN user_auth_group_realm AS uagr ON uagr.group_id = uag.id
			INNER JOIN plugin_realms AS pr ON pr.id + 100 = uagr.realm_id
			WHERE uagm.user_id = ? AND pr.plugin = ? AND FIND_IN_SET(?, pr.file) > 0",
			[$userId, $plugin, $file],
			'',
			true,
			$this->connection
		);

		return $group > 0;
	}

	/**
	 * Paths of the poller's targets that alert in SmokePing (an alerts value
	 * in its configuration) and have an enabled Thold threshold on one of
	 * their summary data sources, so that one problem may notify twice. Null when
	 * Thold is not installed.
	 *
	 * @return list<string>|null
	 */
	public function dualAlerting(int $pollerId): ?array {
		if (!db_table_exists('thold_data', true, $this->connection)) {
			return null;
		}

		$rows = Row::rows(db_fetch_assoc_prepared("SELECT DISTINCT t.path
			FROM plugin_smokeping_target AS t
			INNER JOIN plugin_smokeping_object AS o ON o.target_id = t.id AND o.state = 'summary'
			INNER JOIN thold_data AS td ON td.local_data_id = o.local_data_id AND td.thold_enabled = 'on'
			WHERE t.poller_id = ? AND t.present = 1 AND t.alerts <> ''
			ORDER BY t.path", [$pollerId], true, $this->connection));

		return array_values(array_map(fn (array $row) => Row::string($row, 'path'), $rows));
	}

	/**
	 * Device of graph.
	 *
	 * @param int $localGraphId Local graph id.
	 * @return int
	 */
	public function deviceOfGraph(int $localGraphId): int {
		return (int) db_fetch_cell_prepared('SELECT host_id FROM graph_local WHERE id = ?', [$localGraphId], '', true, $this->connection);
	}

	/**
	 * Device poller.
	 *
	 * @param int $hostId Host id.
	 * @return int
	 */
	public function devicePoller(int $hostId): int {
		return (int) db_fetch_cell_prepared('SELECT poller_id FROM host WHERE id = ?', [$hostId], '', true, $this->connection);
	}

	/**
	 * The graph template items of the named graph templates that use a VDEF.
	 *
	 * @param list<string> $names
	 */
	public function graphTemplateVdefItems(array $names): int {
		if ($names === []) {
			return 0;
		}

		return (int) db_fetch_cell_prepared('SELECT COUNT(*)
			FROM graph_templates_item AS gti
			INNER JOIN graph_templates AS gt ON gt.id = gti.graph_template_id
			WHERE gti.local_graph_id = 0 AND gti.vdef_id > 0 AND gt.name IN (' . implode(', ', array_fill(0, count($names), '?')) . ')', $names, '', true, $this->connection);
	}

	/**
	 * Graph template id.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function graphTemplateId(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT id FROM graph_templates WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * Device template id.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public function deviceTemplateId(string $name): int {
		return (int) db_fetch_cell_prepared('SELECT id FROM host_template WHERE name = ?', [$name], '', true, $this->connection);
	}

	/**
	 * Remove every graph template from a device template, so Cacti creates no
	 * graphs of its own for a new device of that template.
	 */
	public function unlinkDeviceTemplateGraphs(int $deviceTemplateId): void {
		if ($deviceTemplateId > 0) {
			db_execute_prepared('DELETE FROM host_template_graph WHERE host_template_id = ?', [$deviceTemplateId], true, $this->connection);
		}
	}

	/**
	 * The data template a graph template draws from; the smoke templates use one.
	 */
	public function dataTemplateOfGraphTemplate(int $graphTemplateId): int {
		return (int) db_fetch_cell_prepared('SELECT dtr.data_template_id
			FROM graph_templates_item AS gti
			INNER JOIN data_template_rrd AS dtr ON dtr.id = gti.task_item_id
			WHERE gti.graph_template_id = ? AND gti.local_graph_id = 0 AND dtr.local_data_id = 0
			LIMIT 1', [$graphTemplateId], '', true, $this->connection);
	}

	/**
	 * The data sources a graph draws.
	 *
	 * @return list<int>
	 */
	public function dataSourcesOfGraph(int $localGraphId): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT DISTINCT dtr.local_data_id
			FROM graph_templates_item AS gti
			INNER JOIN data_template_rrd AS dtr ON dtr.id = gti.task_item_id
			WHERE gti.local_graph_id = ? AND dtr.local_data_id > 0
			ORDER BY dtr.local_data_id', [$localGraphId], true, $this->connection));

		return array_values(array_map(fn (array $row) => Row::int($row, 'local_data_id'), $rows));
	}

	/**
	 * Point a data source at an RRD file and give it the target's step.
	 *
	 * @param int $localDataId Local data id.
	 * @param string $dataSourcePath Data source path.
	 * @param int $step Step in seconds.
	 * @param string|null $name New name, or null to keep the current one.
	 *
	 * @return bool Whether the database accepted the change.
	 */
	public function pointDataSource(int $localDataId, string $dataSourcePath, int $step, ?string $name = null): bool {
		return db_execute_prepared('UPDATE data_template_data SET data_source_path = ?, rrd_step = ?, name = COALESCE(?, name) WHERE local_data_id = ?', [$dataSourcePath, $step, $name, $localDataId], true, $this->connection) !== false;
	}

	/**
	 * A graph's upper limit as stored, or null when the graph is gone.
	 */
	public function graphUpperLimit(int $localGraphId): ?string {
		$row = db_fetch_row_prepared('SELECT upper_limit FROM graph_templates_graph WHERE local_graph_id = ?', [$localGraphId], true, $this->connection);

		return is_array($row) && $row !== [] ? Row::string($row, 'upper_limit') : null;
	}

	/**
	 * Set a graph's upper limit only while it is still $expected. Returns
	 * whether the graph had that limit; Cacti's connection counts matched
	 * rows, so setting the same limit again counts too.
	 */
	public function replaceGraphUpperLimit(int $localGraphId, string $expected, string $upperLimit): bool {
		return db_execute_prepared('UPDATE graph_templates_graph SET upper_limit = ? WHERE local_graph_id = ? AND upper_limit = ?', [$upperLimit, $localGraphId, $expected], true, $this->connection) !== false
			&& db_affected_rows($this->connection) === 1;
	}

	/**
	 * Run $work in a transaction: commit when it returns true, roll back when
	 * it returns false or throws.
	 *
	 * @param callable(): bool $work
	 */
	public function transaction(callable $work): bool {
		db_begin_transaction($this->connection);

		try {
			$done = $work();
		} catch (\Throwable $e) {
			db_rollback_transaction($this->connection);

			throw $e;
		}

		if ($done) {
			db_commit_transaction($this->connection);
		} else {
			db_rollback_transaction($this->connection);
		}

		return $done;
	}

	/**
	 * Bring a graph to the current state of its graph template. Cacti's
	 * change_graph_template() adds the items the template gained, in the
	 * template's order, but keeps every column of the items the graph already
	 * has, and replaces the graph's title with the template's. The item
	 * columns update_graph_template_items() pushes are copied from the
	 * template here, because a legend item reads the VDEFs of others by their
	 * position, and the title is put back. The caller includes lib/template.php
	 * and runs this in a transaction.
	 *
	 * With $toTemplateId the graph moves to that graph template instead, which
	 * must draw the same data template: the loss color variants
	 * (SmokeProvisioner::restyleDue()). Cacti finds each new item's data
	 * source by name, and the check below confirms the graph matches it.
	 */
	public function retemplateGraph(int $localGraphId, int $toTemplateId = 0): bool {
		$templateId = $toTemplateId > 0 ? $toTemplateId : (int) db_fetch_cell_prepared('SELECT graph_template_id FROM graph_local WHERE id = ?', [$localGraphId], '', true, $this->connection);
		$title      = db_fetch_row_prepared('SELECT title, t_title FROM graph_templates_graph WHERE local_graph_id = ?', [$localGraphId], true, $this->connection);

		if ($templateId === 0 || !is_array($title) || $title === []) {
			return false;
		}

		if (change_graph_template($localGraphId, $templateId, true) === false) {
			return false;
		}

		$copied = db_execute_prepared('UPDATE graph_templates_item AS gi
			INNER JOIN graph_templates_item AS ti ON ti.id = gi.local_graph_template_item_id AND ti.local_graph_id = 0
			SET gi.color_id = ti.color_id, gi.alpha = ti.alpha, gi.graph_type_id = ti.graph_type_id, gi.line_width = ti.line_width,
				gi.dashes = ti.dashes, gi.dash_offset = ti.dash_offset, gi.cdef_id = ti.cdef_id, gi.vdef_id = ti.vdef_id, gi.shift = ti.shift,
				gi.consolidation_function_id = ti.consolidation_function_id, gi.textalign = ti.textalign, gi.text_format = ti.text_format,
				gi.value = ti.value, gi.hard_return = ti.hard_return, gi.gprint_id = ti.gprint_id, gi.sequence = ti.sequence
			WHERE gi.local_graph_id = ?', [$localGraphId], true, $this->connection);

		return $copied !== false
			&& db_execute_prepared('UPDATE graph_templates_graph SET title = ?, t_title = ? WHERE local_graph_id = ?', [$title['title'], $title['t_title'], $localGraphId], true, $this->connection) !== false
			&& $this->graphMatchesTemplate($localGraphId, $templateId);
	}

	/**
	 * Whether the graph has exactly one item made from each of its template's
	 * items, every VDEF its items use exists, and every item whose template
	 * item draws a data source still has one: change_graph_template() maps
	 * data sources by name and leaves an item unbound when none matches.
	 * change_graph_template()
	 * returns true even when an item insert failed, so this is the check that
	 * the upgrade happened.
	 */
	private function graphMatchesTemplate(int $localGraphId, int $templateId): bool {
		$problems = db_fetch_cell_prepared('SELECT
				(SELECT COUNT(*) FROM graph_templates_item AS ti
					WHERE ti.graph_template_id = ? AND ti.local_graph_id = 0
					AND (SELECT COUNT(*) FROM graph_templates_item AS gi WHERE gi.local_graph_id = ? AND gi.local_graph_template_item_id = ti.id) <> 1)
				+ (SELECT COUNT(*) FROM graph_templates_item AS gi
					LEFT JOIN graph_templates_item AS ti ON ti.id = gi.local_graph_template_item_id AND ti.local_graph_id = 0 AND ti.graph_template_id = ?
					WHERE gi.local_graph_id = ? AND ti.id IS NULL)
				+ (SELECT COUNT(*) FROM graph_templates_item AS gi
					LEFT JOIN vdef AS v ON v.id = gi.vdef_id
					WHERE gi.local_graph_id = ? AND gi.vdef_id > 0 AND v.id IS NULL)
				+ (SELECT COUNT(*) FROM graph_templates_item AS gi
					INNER JOIN graph_templates_item AS ti ON ti.id = gi.local_graph_template_item_id
					WHERE gi.local_graph_id = ? AND ti.task_item_id > 0 AND gi.task_item_id = 0)',
			[$templateId, $localGraphId, $templateId, $localGraphId, $localGraphId, $localGraphId], '', true, $this->connection);

		if ((int) $problems !== 0) {
			Log::warning(sprintf('Graph %d does not match its graph template %d after the upgrade (%d items differ)', $localGraphId, $templateId, (int) $problems));

			return false;
		}

		return true;
	}

	/**
	 * Set graph title.
	 *
	 * @param int $localGraphId Local graph id.
	 * @param string $title Title.
	 */
	public function setGraphTitle(int $localGraphId, string $title): void {
		db_execute_prepared("UPDATE graph_templates_graph SET title = ?, t_title = 'on' WHERE local_graph_id = ?", [$title, $localGraphId], true, $this->connection);
	}

	/**
	 * Replace the path of data sources about to be removed with one that names
	 * no file, so the purge row Cacti queues next cannot reach a SmokePing RRD.
	 *
	 * @param list<int> $localDataIds
	 */
	public function disarmPurge(array $localDataIds): void {
		$localDataIds = array_values(array_filter(array_map('intval', $localDataIds), fn (int $id) => $id > 0));

		if ($localDataIds === []) {
			return;
		}

		$placeholders = implode(', ', array_fill(0, count($localDataIds), '?'));

		db_execute_prepared("UPDATE data_template_data SET data_source_path = CONCAT('<path_rra>/smokeping-removed/', local_data_id, '.rrd') WHERE local_data_id IN ($placeholders)", $localDataIds, true, $this->connection);
	}

	/**
	 * @param list<int> $hostIds
	 * @return list<int>
	 */
	public function dataSourcesOnDevices(array $hostIds): array {
		$hostIds = array_values(array_filter(array_map('intval', $hostIds), fn (int $id) => $id > 0));

		if ($hostIds === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($hostIds), '?'));
		$rows         = Row::rows(db_fetch_assoc_prepared("SELECT id FROM data_local WHERE host_id IN ($placeholders)", $hostIds, true, $this->connection));

		return array_values(array_map(fn (array $row) => Row::int($row, 'id'), $rows));
	}

	/**
	 * Every queued purge row. The queue is small, and matching is done in PHP
	 * because one file has many spellings.
	 *
	 * @return list<array{id: int, name: string}>
	 */
	public function queuedPurges(): array {
		$rows = Row::rows(db_fetch_assoc_prepared('SELECT id, name FROM data_source_purge_action', [], true, $this->connection));

		return array_values(array_map(fn (array $row) => ['id' => Row::int($row, 'id'), 'name' => Row::string($row, 'name')], $rows));
	}

	/**
	 * @param list<int> $ids
	 */
	public function dropQueuedPurges(array $ids): void {
		foreach ($ids as $id) {
			db_execute_prepared('DELETE FROM data_source_purge_action WHERE id = ?', [$id], true, $this->connection);
		}
	}
}
