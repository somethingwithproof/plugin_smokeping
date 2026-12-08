// SPDX-FileCopyrightText: 2026 Thomas Vincent
// SPDX-License-Identifier: GPL-2.0-or-later
// Convert the graph-tree browser test's native V8 counters to LCOV.
const fs = require('node:fs/promises');
const path = require('node:path');
const v8ToIstanbul = require('v8-to-istanbul');

async function run() {
	const [raw, output] = process.argv.slice(2);
	const file = 'include/graph-tree.js';
	const [entry] = JSON.parse(await fs.readFile(raw, 'utf8'));
	const absolute = path.resolve(file);
	const source = await fs.readFile(absolute, 'utf8');
	if (!entry || entry.source !== source) throw new Error('Coverage does not match the checked-out graph tree');
	const converter = v8ToIstanbul(absolute, 0, {source});
	await converter.load();
	converter.applyCoverage(entry.functions);
	const data = converter.toIstanbul()[absolute];
	const rows = Object.entries(data.statementMap).map(([id, statement]) => 'DA:' + statement.start.line + ',' + data.s[id]);
	for (const [id, branch] of Object.entries(data.branchMap)) {
		branch.locations.forEach((location, index) => {
			rows.push('BRDA:' + [location.start.line, id, index, data.b[id][index]].join(','));
		});
	}
	await fs.writeFile(output, ['SF:' + file, ...rows, 'end_of_record', ''].join('\n'));
}
run().catch(error => { console.error(error); process.exitCode = 1; });
