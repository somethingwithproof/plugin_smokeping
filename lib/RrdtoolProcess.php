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
 * One `rrdtool -` process shared by every read in a reader run.
 *
 * Cacti 1.2.31's rrd_init() opens its pipe write-only, with rrdtool's output
 * sent to the terminal or /dev/null, so it cannot return lastupdate or fetch
 * results. This class keeps the same one-process-per-run model with a
 * bidirectional pipe, using Cacti's configured rrdtool binary.
 */
final class RrdtoolProcess implements RrdReader {
	/** @var resource|null */
	private $process = null;

	/** @var array<int, resource> */
	private array $pipes = [];

	/**
	 * Create a new RrdtoolProcess instance.
	 *
	 * @param string $rrdtool Rrdtool.
	 * @param int $timeout Timeout.
	 */
	public function __construct(private readonly string $rrdtool, private readonly int $timeout = 30) {
	}

	/**
	 * Last update.
	 *
	 * @param string $file File.
	 * @return RrdLastUpdate|null
	 */
	public function lastUpdate(string $file): ?RrdLastUpdate {
		$this->checkPath($file);

		if (!is_file($file)) {
			return null;
		}

		return RrdLastUpdate::parse($this->execute('lastupdate ' . $file));
	}

	/**
	 * Max median.
	 *
	 * @param string $file File.
	 * @param int $seconds Seconds.
	 * @return float|null
	 */
	public function maxMedian(string $file, int $seconds): ?float {
		$this->checkPath($file);

		// A DEF separates its fields with colons.
		if (str_contains($file, ':')) {
			throw new \RuntimeException(sprintf('Refusing RRD path with a colon: %s', $file));
		}

		if (!is_file($file)) {
			return null;
		}

		return GraphScale::parseMaximum($this->execute(sprintf('graph /dev/null --start -%d --end now DEF:m=%s:median:AVERAGE VDEF:x=m,MAXIMUM PRINT:x:%%le', $seconds, $file)));
	}

	/**
	 * rrdtool's pipe mode splits arguments on whitespace, and the paths come
	 * from validated tree paths under the configured mount.
	 */
	private function checkPath(string $file): void {
		if (preg_match('/[\s"\'\\\\]/', $file) === 1) {
			throw new \RuntimeException(sprintf('Refusing RRD path with whitespace or quotes: %s', $file));
		}
	}

	/** Close. */
	public function close(): void {
		if ($this->process === null) {
			return;
		}

		$status = proc_get_status($this->process);

		if ($status['running'] && isset($this->pipes[0]) && is_resource($this->pipes[0])) {
			@fwrite($this->pipes[0], "quit\n");
		}

		foreach ($this->pipes as $pipe) {
			if (is_resource($pipe)) {
				fclose($pipe);
			}
		}

		// A child stuck on an RRD can ignore both quit and EOF. proc_close()
		// waits for it indefinitely, even after the command's read timeout.
		$deadline = hrtime(true) + 250_000_000;
		while (proc_get_status($this->process)['running']) {
			if (hrtime(true) >= $deadline) {
				proc_terminate($this->process, 9);
				break;
			}
			usleep(10_000);
		}
		proc_close($this->process);

		$this->process = null;
		$this->pipes   = [];
	}

	/** Destruct. */
	public function __destruct() {
		$this->close();
	}

	/**
	 * Execute.
	 *
	 * @param string $command Command.
	 * @return string
	 */
	private function execute(string $command): string {
		$this->start();

		fwrite($this->pipes[0], $command . "\n");
		fflush($this->pipes[0]);

		$output = '';
		$pending = '';
		$deadline = hrtime(true) + $this->timeout * 1_000_000_000;
		while (($remaining = $deadline - hrtime(true)) > 0) {
			$read = [$this->pipes[1]];
			$write = $except = null;
			$ready = stream_select($read, $write, $except, intdiv($remaining, 1_000_000_000), intdiv($remaining % 1_000_000_000, 1000));
			if ($ready !== 1) {
				break;
			}
			$chunk = fread($this->pipes[1], 8192);
			if ($chunk === false || $chunk === '') {
				break;
			}
			$pending .= $chunk;
			while (($newline = strpos($pending, "\n")) !== false) {
				$line = substr($pending, 0, $newline + 1);
				$pending = substr($pending, $newline + 1);
				if (str_starts_with($line, 'OK ')) {
					return $output;
				}
				if (str_starts_with($line, 'ERROR')) {
					throw new \RuntimeException(trim($line));
				}
				$output .= $line;
			}
		}

		$timedOut = hrtime(true) >= $deadline || ($ready ?? null) === 0;
		$this->close();
		throw new \RuntimeException($timedOut ? 'rrdtool did not answer in time' : 'rrdtool exited unexpectedly');
	}

	/** Start. */
	private function start(): void {
		if ($this->process !== null) {
			return;
		}

		if (!is_file($this->rrdtool) || !is_executable($this->rrdtool)) {
			throw new \RuntimeException(sprintf('rrdtool binary %s is not an executable file', $this->rrdtool));
		}

		// LC_ALL=C keeps the decimal separator a dot, as Cacti does for fetch.
		$pipes   = [];
		$process = proc_open([$this->rrdtool, '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['LC_ALL' => 'C', 'PATH' => '/usr/bin:/bin']);

		if (!is_resource($process) || !isset($pipes[0], $pipes[1]) || !is_resource($pipes[0]) || !is_resource($pipes[1])) {
			foreach ($pipes as $pipe) {
				if (is_resource($pipe)) {
					fclose($pipe);
				}
			}

			if (is_resource($process)) {
				proc_close($process);
			}

			throw new \RuntimeException('Unable to start rrdtool');
		}

		stream_set_blocking($pipes[1], false);

		$this->process = $process;
		$this->pipes   = $pipes;
	}
}
