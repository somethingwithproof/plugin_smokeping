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
 * Reads the target inventory from the SmokePing configuration file with the
 * plugin's own parser. Nothing outside the configuration file's directory
 * tree, or the directories given, is read, and nothing is written.
 */
final class SmokepingConfigReader implements InventoryReader {
	/**
	 * @param list<string> $allowedDirectories
	 * @param list<string> $versionFiles where to look for Smokeping.pm (SmokepingVersion)
	 */
	public function __construct(
		private readonly string $configFile,
		private readonly array $allowedDirectories = [],
		private readonly array $versionFiles = SmokepingVersion::PATHS,
	) {
	}

	/**
	 * Read.
	 *
	 * @param int $pollerId Poller id.
	 * @return Inventory
	 */
	public function read(int $pollerId): Inventory {
		if ($this->configFile === '') {
			throw new InventoryError('No SmokePing configuration file is set');
		}

		try {
			$root = (new SmokepingConfigParser($this->allowedDirectories))->parseFile($this->configFile);
		} catch (SmokepingConfigError $e) {
			throw new InventoryError(mb_substr($e->getMessage(), 0, 900));
		}

		// The parser knows the configuration, not the SmokePing that reads it;
		// the reader runs beside that SmokePing, so it can look for it.
		return self::inventory($root, $pollerId, SmokepingVersion::detect($this->versionFiles));
	}

	/**
	 * Read a configuration given as text, such as an uploaded file. It is read
	 * on its own: an @include in it is refused, because the text has no
	 * directory the included file could be resolved against.
	 */
	public static function fromText(string $text, string $name, int $pollerId): Inventory {
		try {
			$root = (new SmokepingConfigParser())->parseString($text, $name);
		} catch (SmokepingConfigError $e) {
			throw new InventoryError(mb_substr($e->getMessage(), 0, 900));
		}

		return self::inventory($root, $pollerId, '');
	}

	/** Build the inventory and its ordered tree labels from the same parsed configuration. */
	private static function inventory(SmokepingSection $root, int $pollerId, string $version): Inventory {
		$inventory = Inventory::fromDocument(SmokepingInventory::document($root), $pollerId);
		return new Inventory($version, $inventory->datadir, $inventory->targets, $inventory->warnings, self::menuLabels($root->child('Targets')));
	}

	/** @return array<string, string> section labels keyed by native target path */
	public static function menuLabels(?SmokepingSection $targets): array {
		$labels = [];
		if ($targets !== null) {
			self::collectLabels($targets, '', $labels);
		}

		return $labels;
	}

	/**
	 * Preserve the native menu order independently of inventory path sorting.
	 *
	 * @param array<string, string> $labels
	 */
	private static function collectLabels(SmokepingSection $section, string $prefix, array &$labels): void {
		foreach ($section->children as $name => $child) {
			$path = $prefix . $name;
			$label = trim($child->value('menu') ?? '');
			$labels[$path] = $label !== '' ? $label : (string) $name;
			self::collectLabels($child, $path . '/', $labels);
		}
	}
}
