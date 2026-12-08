// SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
// SPDX-License-Identifier: GPL-2.0-or-later
// Use the Debian-style import fixture in an isolated, installed Cacti with
// the SmokePing tree applied and the Paris target polled.
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';

const require = createRequire(import.meta.url);
const {chromium} = require(process.env.PLAYWRIGHT_PATH || '@playwright/test');
const base = (process.env.CACTI_URL || '').replace(/\/$/, '');
const {SP_ADMIN_PASSWORD, SP_TREE_ID, SP_GRAPH_ID, SP_TARGET_ID} = process.env;
assert.ok(base && SP_ADMIN_PASSWORD);
assert.ok([SP_TREE_ID, SP_GRAPH_ID, SP_TARGET_ID].every(id => /^[1-9]\d*$/.test(id)));

const browser = await chromium.launch();
try {
	const page = await browser.newPage();
	await page.goto(base + '/index.php');
	await page.fill('input[name=login_username]', 'admin');
	await page.fill('input[name=login_password]', SP_ADMIN_PASSWORD);
	await Promise.all([page.waitForLoadState('networkidle'), page.click('input[type=submit], button[type=submit]')]);

	async function visit(path) {
		const response = await page.goto(base + '/' + path, {waitUntil: 'networkidle'});
		assert.equal(response.status(), 200, path);
	}
	await visit('graph_view.php?action=tree&node=tree_anchor-' + SP_TREE_ID);
	assert.ok((await page.locator('body').innerText()).includes('Graphs'));
	await visit('plugins/smokeping/smokeping.php?action=charts');
	await visit('plugins/smokeping/smokeping.php?action=charts&chart=stddev');
	const rankings = await page.locator('body').innerText();
	assert.ok(rankings.includes('Top Standard Deviation'));
	assert.ok(rankings.includes('Paris gateway'));
	await visit('plugins/smokeping/smokeping.php?target_id=' + SP_TARGET_ID);
	const detail = await page.locator('body').innerText();
	assert.ok(detail.includes('Last 3 Hours') && detail.includes('Boston'));
	const image = await page.request.get(base + '/plugins/smokeping/smokeping.php?action=compare&target_id=' + SP_TARGET_ID + '&window=0');
	assert.equal(image.status(), 200);
	assert.equal(image.headers()['content-type'], 'image/png');
	assert.deepEqual((await image.body()).subarray(0, 8), Buffer.from('89504e470d0a1a0a', 'hex'));
	await visit('graph.php?action=view&local_graph_id=' + SP_GRAPH_ID + '&rra_id=0');
	assert.ok(await page.locator('a[href*="smokeping.php?host_id="]').count() > 0);
	console.log('Imported tree, ranked targets, observer detail, PNG, and native graph link passed.');
} finally {
	await browser.close();
}
