// SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
// SPDX-License-Identifier: GPL-2.0-or-later
// Exercise the plugin's real jsTree adapter using Cacti's shipped jQuery and jsTree.
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {readFile, writeFile} from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const require = createRequire(import.meta.url);
const {chromium} = require(process.env.PLAYWRIGHT_PATH || '@playwright/test');
const plugin = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const core = process.env.CACTI_PATH;
assert.ok(core, 'CACTI_PATH must identify the checked-out Cacti release.');
const files = new Map([
	['/jquery.js', path.join(core, 'include/js/jquery.js')],
	['/jstree.js', path.join(core, 'include/js/jstree.js')],
	['/include/graph-tree.js', path.join(plugin, 'include/graph-tree.js')],
]);
const browser = await chromium.launch();
try {
	const page = await browser.newPage();
	const requests = [];
	await page.route('http://cacti.test/**', async route => {
		const url = new URL(route.request().url());
		if (files.has(url.pathname)) {
			return route.fulfill({contentType: 'text/javascript', body: await readFile(files.get(url.pathname))});
		}
		if (url.pathname === '/children') {
			const id = url.searchParams.get('id');
			requests.push(id);
			const body = id === '#' ? '<ul><li class="jstree-closed" id="tree_anchor-1"><a>Monitor</a></li></ul>' :
				'<ul><li id="ordinary"><a>Regions</a></li></ul>';
			return route.fulfill({contentType: 'text/html', body});
		}
		if (url.pathname === '/viewer') return route.fulfill({contentType:'text/html',body:'<h1>Rankings</h1>'});
		await route.fulfill({contentType: 'text/html', body: `<!doctype html><div id="jstree"></div>
			<script src="/jquery.js"></script><script src="/jstree.js"></script><script src="/include/graph-tree.js"></script>`});
	});
	await page.coverage.startJSCoverage({resetOnNavigation:false});
	await page.goto('http://cacti.test/tree?node=tree_anchor-1');
	await page.evaluate(() => {
		const menu = {viewer:'/viewer',label:'Charts',trees:[1],charts:[{key:'loss', label:'Packet loss'}]};
		const el = $('#jstree');
		el.jstree({core:{animation:0,data:{url:() => '/children',data:node => ({id:node.id})}}});
		smokePingGraphTree({...menu,viewer:'https://unrelated.test/viewer'});
		if (el.data('smokepingChartTree')) throw Error('External viewer installed handlers');
		smokePingGraphTree(menu);
		const load = el.jstree(true).settings.core.data;
		smokePingGraphTree(menu);
		if (load !== el.jstree(true).settings.core.data) throw Error('Second installation wrapped the loader twice');
	});
	const folder = page.locator('#smokeping-charts-tree_anchor-1_anchor');
	await folder.waitFor();
	assert.equal(await folder.innerText(), 'Charts');
	const region = page.locator('#ordinary_anchor');
	await region.click();
	assert.equal(await region.getAttribute('aria-selected'), 'true');
	await folder.click();
	const chart = page.locator('#smokeping-charts-tree_anchor-1-0_anchor');
	await chart.waitFor();
	assert.equal(await chart.innerText(), 'Packet loss');
	assert.equal(await chart.getAttribute('href'), 'http://cacti.test/viewer?action=charts&chart=loss');
	await page.evaluate(() => new Promise(resolve => {
		const el = $('#jstree');
		el.one('refresh_node.jstree', resolve);
		el.jstree(true).refresh_node('smokeping-charts-tree_anchor-1');
	}));
	assert.equal(await chart.count(), 1);
	const coverage = (await page.coverage.stopJSCoverage()).filter(entry => entry.url.endsWith('/include/graph-tree.js'));
	assert.equal(coverage.length, 1);
	if (process.env.BROWSER_COVERAGE_OUTPUT) {
		await writeFile(process.env.BROWSER_COVERAGE_OUTPUT, JSON.stringify(coverage));
	}
	await chart.focus();
	await Promise.all([page.waitForURL('**/viewer?action=charts&chart=loss'), page.keyboard.press('Enter')]);
	assert.equal(await page.locator('h1').innerText(), 'Rankings');
	assert.ok(requests.includes('tree_anchor-1'));
	assert.ok(!requests.some(id => id.startsWith('smokeping-charts-')));
	console.log('Passed real jsTree expansion, entries, refresh, native selection, keyboard navigation, rejected cross-origin viewer and repeat installation.');
} finally {
	await browser.close();
}
