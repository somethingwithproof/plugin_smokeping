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
 * Filter and pagination parameters for the inventory and target view tables.
 * Values are validated and clamped at construction so repositories and pages
 * never receive arbitrary sort, state, or unbounded page sizes.
 */
final readonly class TargetFilter {
	/** Default rows constant. */
	public const DEFAULT_ROWS     = 0;
	/** Default paged constant. */
	public const DEFAULT_PAGED    = 50;
	/** Max rows constant. */
	public const MAX_ROWS         = 500;
	/** Page size labels constant. */
	public const PAGE_SIZE_LABELS = [0 => 'All', 25 => '25', 50 => '50', 100 => '100', 200 => '200'];

	/** Presences constant. */
	public const PRESENCES = ['all', 'present', 'gone'];
	/** Mappings constant. */
	public const MAPPINGS  = ['all', 'mapped', 'unmapped'];
	/** States constant. */
	public const STATES    = ['all', 'current', 'delayed', 'stale', 'never'];

	/** Search property. */
	public string $search;
	/** Probe property. */
	public string $probe;
	/** Presence property. */
	public string $presence;
	/** Mapping property. */
	public string $mapping;
	/** State property. */
	public string $state;
	/** Page property. */
	public int $page;
	/** Rows property. */
	public int $rows;

	/**
	 * Create a new TargetFilter instance.
	 *
	 * @param string $search Search.
	 * @param string $probe Probe.
	 * @param string $presence Presence.
	 * @param string $mapping Mapping.
	 * @param string $state State.
	 * @param int $page Page.
	 * @param int $rows Rows.
	 */
	public function __construct(
		string $search = '',
		string $probe = '',
		string $presence = 'all',
		string $mapping = 'all',
		string $state = 'all',
		int $page = 1,
		int $rows = self::DEFAULT_ROWS,
		public int $targetId = 0,
		public string $section = '',
	) {
		$this->search   = mb_substr(trim($search), 0, 200);
		$this->probe    = mb_substr(trim($probe), 0, 64);
		$this->presence = in_array($presence, self::PRESENCES, true) ? $presence : 'all';
		$this->mapping  = in_array($mapping, self::MAPPINGS, true) ? $mapping : 'all';
		$this->state    = in_array($state, self::STATES, true) ? $state : 'all';
		$clampedPage    = max(1, $page);

		if ($rows <= 0) {
			$resolvedRows = $clampedPage > 1 ? self::DEFAULT_PAGED : 0;
		} else {
			$resolvedRows = min(self::MAX_ROWS, $rows);
		}

		if ($resolvedRows > 0) {
			$maxPageOffset = intdiv(PHP_INT_MAX, $resolvedRows);
			$maxPage       = $maxPageOffset < PHP_INT_MAX ? $maxPageOffset + 1 : PHP_INT_MAX;
			$clampedPage   = min($clampedPage, $maxPage);
		}

		$this->rows = $resolvedRows;
		$this->page = $clampedPage;
	}

	/**
	 * Offset.
	 *
	 * @return int
	 */
	public function offset(): int {
		return $this->rows > 0 ? ($this->page - 1) * $this->rows : 0;
	}

	/**
	 * Page-size selector options, preserving the active normalized row limit
	 * when it is not one of the preset labels.
	 *
	 * @return array<int, string>
	 */
	public function pageSizeOptions(): array {
		$options = self::PAGE_SIZE_LABELS;

		if ($this->rows > 0 && !isset($options[$this->rows])) {
			$options[$this->rows] = (string) $this->rows;
			ksort($options, SORT_NUMERIC);
		}

		return $options;
	}

	/**
	 * Is filtered.
	 *
	 * @return bool
	 */
	public function isFiltered(): bool {
		return $this->section !== '' || $this->targetId > 0 || $this->search !== ''
			|| $this->probe !== ''
			|| $this->presence !== 'all'
			|| $this->mapping !== 'all'
			|| $this->state !== 'all';
	}

	/**
	 * Query parameters carrying active filter selections for pagination and export links.
	 *
	 * @return array<string, int|string>
	 */
	public function queryParams(bool $includePage = false): array {
		$params = $this->targetId > 0 ? ['target_id' => $this->targetId] : [];

		if ($this->section !== '') {
			$params['section'] = $this->section;
		}

		if ($this->search !== '') {
			$params['filter'] = $this->search;
		}

		if ($this->probe !== '') {
			$params['probe'] = $this->probe;
		}

		if ($this->presence !== 'all') {
			$params['presence'] = $this->presence;
		}

		if ($this->mapping !== 'all') {
			$params['mapping'] = $this->mapping;
		}

		if ($this->state !== 'all') {
			$params['state'] = $this->state;
		}

		if ($this->rows > 0) {
			$params['rows'] = $this->rows;
		}

		if ($includePage && $this->page > 1) {
			$params['page'] = $this->page;
		}

		return $params;
	}
}
