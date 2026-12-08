// SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
// SPDX-License-Identifier: GPL-2.0-or-later
// CACTI_URL and SP_TREE_ID identify a reader-visible mirror with configured sorter charts.
import assert from 'node:assert/strict';
import {chromium} from 'playwright';

const id = process.env.SP_TREE_ID;
if (!process.env.CACTI_URL || !/^[1-9][0-9]*$/.test(id ?? '')) {
	throw new Error('Set CACTI_URL and SP_TREE_ID to a reader-accessible Cacti mirror.');
}
const base = new URL(process.env.CACTI_URL.replace(/\/?$/, '/'));
const pageUrl = new URL('graph_view.php', base);
const rootId = 'tree_anchor-' + id;
pageUrl.search = new URLSearchParams({action: 'tree', node: rootId, site_id: '-1', host_id: '-1', host_template_id: '-1', hgd: '', hyper: 'true'});
const browser = await chromium.launch({channel: process.env.CHROMIUM_CHANNEL || undefined});
try {
	const page = await browser.newPage();
	const virtualRequests = [];
	page.on('request', request => {
		const url = new URL(request.url());
		if (url.searchParams.get('action') === 'get_node' && url.searchParams.get('id')?.startsWith('smokeping-charts-')) {
			virtualRequests.push(url.pathname);
		}
	});
	await page.goto(pageUrl.href);
	const root = page.locator('#' + rootId);
	const branch = root.locator(':scope > ul > li[id^="smokeping-charts-"]');
	const toggle = branch.locator(':scope > a');
	await toggle.waitFor();
	assert.equal(await page.evaluate(root => window.jQuery('#jstree').jstree(true).is_open(root), rootId), true);
	await toggle.focus();
	await page.keyboard.press('ArrowRight');
	const first = branch.locator(':scope > ul > li > a').first();
	await first.waitFor();
	const destination = new URL(await first.getAttribute('href'), base);
	assert.equal(destination.origin, base.origin);
	assert.equal(destination.pathname, new URL('plugins/smokeping/smokeping.php', base).pathname);
	assert.equal(destination.searchParams.get('action'), 'charts');
	assert.ok(destination.searchParams.get('chart'));

	await page.evaluate(root => new Promise(resolve => {
		const element = window.jQuery('#jstree');
		element.one('refresh_node.jstree', () => resolve());
		element.jstree(true).refresh_node(root);
	}), rootId);
	assert.equal(await branch.count(), 1);
	const handle = root.locator(':scope > i');
	await handle.click();
	await toggle.waitFor({state: 'hidden'});
	await handle.click();
	await toggle.waitFor();
	if (!await first.isVisible()) {
		await toggle.focus();
		await page.keyboard.press('ArrowRight');
	}
	await first.focus();
	await Promise.all([page.waitForURL(destination.href), page.keyboard.press('Enter')]);
	await page.locator('.smokeping-viewer').waitFor();
	await page.goBack();
	await toggle.waitFor();
	assert.deepEqual(virtualRequests, []);
	console.log('Direct root, lazy refresh, keyboard ranking link and Back passed.');
} finally {
	await browser.close();
}
