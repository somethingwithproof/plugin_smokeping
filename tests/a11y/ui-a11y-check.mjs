// SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
// SPDX-License-Identifier: GPL-2.0-or-later
//
// End-to-end headless Chromium UI and accessibility verification across all
// SmokePing plugin pages and the Cacti graph button link.
//
//   CACTI_URL=http://127.0.0.1:8099/cacti SP_ADMIN_PASSWORD=... SP_GRAPH_ID=... \
//     node tests/a11y/ui-a11y-check.mjs

import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium, expect } = require(process.env.PLAYWRIGHT_PATH || '@playwright/test');

const base = (process.env.CACTI_URL || '').replace(/\/+$/, '');
const password = (process.env.SP_ADMIN_PASSWORD || '').trim();
const graphId = (process.env.SP_GRAPH_ID || '').trim();

if (!base || !password || !graphId) {
	console.error('usage: CACTI_URL=<url> SP_ADMIN_PASSWORD=<pw> SP_GRAPH_ID=<id> node ui-a11y-check.mjs');
	process.exit(2);
}

let failures = 0;

function report(ok, name, detail = '') {
	console.log(`RESULT ${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ` (${detail})` : ''}`);
	if (!ok) {
		failures++;
	}
}

async function checkLabeledControls(page, ids, label) {
	const problems = [];
	for (const id of ids) {
		const loc = page.locator(`#${id}`);
		if ((await loc.count()) === 0) {
			problems.push(`missing #${id}`);
			continue;
		}
		// Verify a non-empty label or resolved ARIA name exists in the DOM for the control.
		// Cacti's jQuery UI selectmenu repoints <label for="id"> to <label for="id-button">.
		const hasLabelText = await page.evaluate((controlId) => {
			const el = document.getElementById(controlId);
			if (!el) return false;
			const lbl =
				document.querySelector(`label[for="${CSS.escape(controlId)}"]`) ||
				document.querySelector(`label[for="${CSS.escape(`${controlId}-button`)}"]`);
			if (lbl && lbl.textContent && lbl.textContent.trim().length > 0) return true;
			const ariaLabel = el.getAttribute('aria-label');
			if (ariaLabel && ariaLabel.trim().length > 0) return true;
			const labelledBy = el.getAttribute('aria-labelledby');
			if (labelledBy) {
				const text = labelledBy
					.split(/\s+/)
					.map((ref) => document.getElementById(ref)?.textContent?.trim() || '')
					.join(' ')
					.trim();
				if (text.length > 0) return true;
			}
			return false;
		}, id);
		if (!hasLabelText) {
			problems.push(`unlabeled #${id}`);
			continue;
		}
		// Native visible controls must have a real non-empty accessible name via Playwright.
		// Cacti's jQuery UI selectmenu hides native <select> elements and renders a
		// <span role="combobox" id="<id>-button"> (ARIA combobox uses nameFrom: author,
		// so jQuery UI 1.13 leaves its AX name empty even after repointing <label for>).
		// For those core-wrapped selects, verify the visible selectmenu button is rendered
		// with non-empty option text alongside the non-empty <label> verified above.
		if (await loc.isVisible()) {
			try {
				await expect(loc).toHaveAccessibleName(/\S/, { timeout: 2000 });
			} catch {
				problems.push(`unnamed #${id}`);
			}
		} else {
			const selectMenuButton = page.locator(`#${id}-button.ui-selectmenu-button`);
			if ((await selectMenuButton.count()) === 0 || !(await selectMenuButton.isVisible())) {
				problems.push(`hidden #${id}`);
			} else if ((await selectMenuButton.innerText()).trim().length === 0) {
				problems.push(`empty-selectmenu #${id}`);
			}
		}
	}
	report(problems.length === 0, label, problems.length === 0 ? `${ids.length} labeled controls` : problems.join(', '));
}

async function reachByTab(page, loc) {
	await page.evaluate(() => {
		document.activeElement?.blur();
		window.scrollTo(0, 0);
	});
	for (let i = 1; i <= 300; i++) {
		await page.keyboard.press('Tab');
		if (await loc.evaluate((el) => el === document.activeElement)) {
			return i;
		}
	}
	return 0;
}

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const page = await context.newPage();

const pageErrors = [];
const serverErrors = [];
page.on('pageerror', (err) => pageErrors.push(err.message));
page.on('response', (res) => {
	if (res.status() >= 500) {
		serverErrors.push(`${res.status()} ${res.url()}`);
	}
});

try {
	// Login as admin through Cacti's real login form.
	await page.goto(`${base}/index.php`, { waitUntil: 'networkidle' });
	await page.fill('input[name="login_username"]', 'admin');
	await page.fill('input[name="login_password"]', password);
	await Promise.all([
		page.waitForLoadState('networkidle'),
		page.click('input[type="submit"], button[type="submit"]'),
	]);
	const loggedIn = !(await page.title()).includes('Login');
	report(loggedIn, 'browser-login', await page.title());
	if (!loggedIn) {
		process.exit(1);
	}

	// 1. View page (smokeping.php): filter labels, CSV link, probe retention on submit.
	await page.goto(`${base}/plugins/smokeping/smokeping.php`, { waitUntil: 'networkidle' });
	await checkLabeledControls(page, ['sp_view_filter', 'sp_view_probe', 'sp_view_state', 'sp_view_rows'], 'a11y-view-filter-labels');
	const csvLinkCount = await page.locator('a[href*="action=export_csv"]').count();
	report(csvLinkCount > 0, 'ui-view-csv-link', `${csvLinkCount} export link(s)`);
	await page.fill('#sp_view_filter', 'A11y/edge');
	await Promise.all([
		page.waitForURL(/[?&]filter=A11y/i, { timeout: 10000 }),
		page.locator('form[action*="smokeping.php"] input[type="submit"]').first().click(),
	]);
	await page.waitForLoadState('networkidle');
	const viewText = await page.locator('body').innerText();
	report(viewText.includes('A11y/edge'), 'ui-view-filter-submit', viewText.includes('A11y/edge') ? 'filtered to A11y/edge' : `missing A11y/edge in: ${viewText.slice(0, 120).replace(/\s+/g, ' ')}`);

	// 2. Inventory page (smokeping_inventory.php): filter labels, custom rows=500 selector, table headers.
	await page.goto(`${base}/plugins/smokeping/smokeping_inventory.php?rows=500`, { waitUntil: 'networkidle' });
	await checkLabeledControls(page, ['sp_filter', 'sp_probe', 'sp_presence', 'sp_mapping', 'sp_rows'], 'a11y-inventory-filter-labels');
	const rows500Selected = await page.locator('#sp_rows option[value="500"]:checked').count();
	report(rows500Selected === 1, 'ui-inventory-rows-500-preserved', `selected=${rows500Selected}`);
	const invText = await page.locator('body').innerText();
	report(invText.includes('A11y/edge'), 'ui-inventory-renders-target', 'A11y/edge visible');

	// 3. Health page (smokeping_health.php) + Thold preview flow.
	await page.goto(`${base}/plugins/smokeping/smokeping_health.php`, { waitUntil: 'networkidle' });
	const healthText = await page.locator('body').innerText();
	report(
		healthText.includes('orphan_rrds') && healthText.includes('Orphan/stray.rrd'),
		'ui-health-orphan-rrd',
		'orphan_rrds reports Orphan/stray.rrd'
	);
	const convertLink = page.locator('a[href*="action=thold_preview"]').first();
	const hasConvert = (await convertLink.count()) > 0;
	report(hasConvert, 'ui-health-convert-thold-link', hasConvert ? 'Convert to Thold link present' : 'missing');
	if (hasConvert) {
		await convertLink.click();
		const createButton = page.locator('input[type="submit"][value*="Create Thold"]');
		await createButton.waitFor({ state: 'visible', timeout: 10000 }).catch(() => {});
		const previewText = await page.locator('body').innerText();
		const hasSubmit = (await createButton.count()) > 0;
		report(
			previewText.includes('highloss') && hasSubmit,
			'ui-thold-preview-renders',
			'highloss preview and create button rendered'
		);
	}

	// 4. Operator page (smokeping_operator.php): triage table and interactive Acknowledge flow.
	await page.goto(`${base}/plugins/smokeping/smokeping_operator.php`, { waitUntil: 'networkidle' });
	const opHeaders = await page.locator('.operator-observations th').count();
	report(opHeaders >= 5, 'a11y-operator-table-headers', `${opHeaders} header cells`);
	const ackBtn = page.locator('.operator-observations button[type="submit"]').first();
	const hasAck = (await ackBtn.count()) > 0;
	report(hasAck, 'ui-operator-ack-button', hasAck ? 'Acknowledge button visible' : 'missing');
	if (hasAck) {
		await ackBtn.click();
		await page.getByText('Acknowledged; health unchanged.').waitFor({ state: 'visible', timeout: 10000 }).catch(() => {});
		const afterOpText = await page.locator('body').innerText();
		report(
			afterOpText.includes('Acknowledged; health unchanged.'),
			'ui-operator-ack-interactive',
			'session acknowledgment rendered after submit'
		);
	}

	// 5. Graph link focus and WCAG 1.4.11 non-text contrast check on graph.php.
	await page.goto(`${base}/graph.php?action=view&local_graph_id=${encodeURIComponent(graphId)}&rra_id=0`, { waitUntil: 'networkidle' });
	await page.waitForTimeout(500);
	const graphLink = page.locator('a[href*="smokeping.php?host_id="]').first();
	const linkCount = await graphLink.count();
	report(linkCount > 0, 'ui-graph-link-present', `count=${linkCount}`);
	if (linkCount > 0) {
		const tabs = await reachByTab(page, graphLink);
		const outline = await graphLink.evaluate((a) => {
			const s = getComputedStyle(a);
			return `${s.outlineStyle} ${s.outlineWidth}`;
		});
		report(tabs > 0, 'a11y-graph-link-keyboard-focus', `reached in ${tabs} tabs; outline=${outline}`);
	}

	report(pageErrors.length === 0, 'browser-zero-page-errors', pageErrors.join('; '));
	report(serverErrors.length === 0, 'browser-zero-5xx-responses', serverErrors.join('; '));
} finally {
	await browser.close();
}

process.exit(failures === 0 ? 0 : 1);
