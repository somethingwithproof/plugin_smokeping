<?php
// SPDX-FileCopyrightText: 2026 Thomas Vincent
// SPDX-License-Identifier: GPL-2.0-or-later

// Preloaded only in the disposable CLI and HTTP fixtures. Record executed lines per request.
$reportDir = getenv('SP_COVERAGE_DIR');
$source = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
if (!$reportDir || !is_dir($reportDir) || !function_exists('pcov\\collect')) {
	throw new RuntimeException('The application coverage fixture requires PCOV and a report directory.');
}
\pcov\start();
register_shutdown_function(static function () use ($source, $reportDir): void {
	\pcov\stop();
	$hits = [];
	foreach (\pcov\collect() as $file => $lines) {
		if (str_starts_with($file, $source) && !str_starts_with($file, $source . 'tests/')) {
			$hits[substr($file, strlen($source))] = $lines;
		}
	}
	if ($hits !== []) {
		file_put_contents(tempnam($reportDir, PHP_SAPI === 'cli-server' ? 'pcov-http-' : 'pcov-cli-'), json_encode($hits, JSON_THROW_ON_ERROR));
	}
});
