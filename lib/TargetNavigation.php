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

/** The configured menu restricted to destinations on devices visible to this viewer. */
final class TargetNavigation {
	/**
	 * @param list<array{target: Target, host_id: int}> $mapped Permitted target mappings.
	 */
	public static function render(?SmokepingSection $targetsSection, array $mapped, TargetFilter $filter, int $hostId = 0, string $viewerUrl = 'smokeping.php', bool $active = true): string {
		$children = [];
		$leaves = [];
		foreach ($mapped as $entry) {
			$target = $entry['target'];
			if ($target->id === null || ($hostId > 0 && $entry['host_id'] !== $hostId)) {
				continue;
			}

			$parent = '';
			foreach (explode('/', $target->path->value) as $name) {
				$path = $parent === '' ? $name : $parent . '/' . $name;
				$children[$parent][$name] = $path;
				$parent = $path;
			}
			$leaves[$parent][$target->id->value] = $target->menu !== '' ? $target->menu : $target->displayName();
		}

		$host = $hostId > 0 ? ['host_id' => $hostId] : [];
		$link = static function (array $query, string $label, bool $current) use ($host, $viewerUrl, $active): string {
			return Html::link($viewerUrl, $query + $host, $label, $active && $current)->html;
		};

		$top = $targetsSection?->value('menu') ?: 'SmokePing';
		return '<ul class="smokeping-target-tree"><li>' . $link([], $top, $filter->targetId === 0 && $filter->section === '') . '</li>'
			. self::branch('', $top, $targetsSection, $children, $leaves, $filter, $link) . '</ul>';
	}

	/**
	 * @param array<string,array<string,string>> $children Child path by parent and segment.
	 * @param array<string,array<int,string>> $leaves Permitted target labels by path and ID.
	 * @param callable(array<string,int|string>,string,bool):string $link
	 */
	private static function branch(string $parent, string $parentLabel, ?SmokepingSection $section, array $children, array $leaves, TargetFilter $filter, callable $link): string {
		$html = '';
		foreach ($leaves[$parent] ?? [] as $id => $targetLabel) {
			$html .= '<li>' . $link(['target_id' => $id], $targetLabel, $id === $filter->targetId) . '</li>';
		}
		$nodes = $children[$parent] ?? [];
		// Only permitted paths participate in the native menu order. Mapped
		// history remains reachable when the local configuration is unavailable.
		$ordered = array_intersect_key($section->children ?? [], $nodes);
		foreach (array_keys($ordered + $nodes) as $name) {
			$path = $nodes[$name];
			$child = $section?->child((string) $name);
			$targets = $leaves[$path] ?? [];
			$label = $child?->value('menu') ?? '';
			if (!isset($children[$path]) && count($targets) === 1) {
				$id = array_key_first($targets);
				$html .= '<li>' . $link(['target_id' => $id], $label === '' ? $targets[$id] : $label, $id === $filter->targetId) . '</li>';
				continue;
			}

			$label = $label === '' ? (string) $name : $label;
			$html .= '<li>' . $link(['section' => $path], $label, $filter->targetId === 0 && $path === $filter->section)
				. self::branch($path, $label, $child, $children, $leaves, $filter, $link) . '</li>';
		}
		if ($parent === '' || $html === '') {
			return $html;
		}
		$id = 'smokeping-branch-' . bin2hex($parent);
		return '<button type="button" class="smokeping-tree-toggle" aria-expanded="true" aria-controls="' . $id . '" aria-label="'
			. html_escape($parentLabel) . '"><span aria-hidden="true">▾</span></button><ul id="' . $id . '">' . $html . '</ul>';
	}
}
