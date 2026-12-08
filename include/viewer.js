/* SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later */
(function () {
	const summary = document.querySelector('details.smokeping-summary');
	if (summary) {
		try {
			summary.open = sessionStorage.getItem('smokeping-summary-open') === '1';
			summary.addEventListener('toggle', function () {
				try {
					sessionStorage.setItem('smokeping-summary-open', summary.open ? '1' : '0');
				} catch (error) {
					// Native details still works when browser storage is restricted.
				}
			});
		} catch (error) {
			// The first visit and browsers without storage start with a collapsed summary.
		}
	}
	const nav = document.getElementById('smokeping-navigation');
	const input = document.getElementById('smokeping-menu-filter');
	const empty = document.getElementById('smokeping-menu-empty');
	if (!nav || !input || !empty) {
		return;
	}

	function expand(button, list, open) {
		button.setAttribute('aria-expanded', String(open));
		list.hidden = !open;
	}

	nav.addEventListener('click', function (event) {
		const button = event.target.closest('button.smokeping-tree-toggle');
		if (button) {
			const list = document.getElementById(button.getAttribute('aria-controls'));
			const open = button.getAttribute('aria-expanded') !== 'true';
			button.dataset.collapsed = String(!open);
			expand(button, list, open);
		}
	});

	function filterItem(item, query, parentMatches) {
		const link = item.querySelector(':scope > a');
		const matches = parentMatches || link.textContent.toLocaleLowerCase().includes(query);
		const list = item.querySelector(':scope > ul');
		let visible = matches;
		if (list) {
			for (const child of list.children) {
				if (filterItem(child, query, matches)) {
					visible = true;
				}
			}
			const button = item.querySelector(':scope > .smokeping-tree-toggle');
			expand(button, list, query ? visible : button.dataset.collapsed !== 'true');
		}
		item.hidden = !visible;
		return visible;
	}

	function filterMenu() {
		const term = input.value.trim();
		const query = term.toLocaleLowerCase();
		let visible = false;
		for (const item of nav.querySelectorAll(':scope > ul > li')) {
			if (filterItem(item, query, false)) {
				visible = true;
			}
		}
		empty.hidden = visible;
		for (const link of nav.querySelectorAll('a')) {
			const url = new URL(link.href);
			if (term) {
				url.searchParams.set('menu_filter', term);
			} else {
				url.searchParams.delete('menu_filter');
			}
			link.setAttribute('href', url.pathname + url.search);
		}
	}

	input.addEventListener('input', filterMenu);
	if (input.value) {
		filterMenu();
	}
}());
