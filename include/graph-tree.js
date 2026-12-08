// SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
// SPDX-License-Identifier: GPL-2.0-or-later
function smokePingGraphTree(menu) {
	const element = $('#jstree');
	const tree = element.jstree(true);
	if (!tree || element.data('smokepingChartTree') === tree) {
		return;
	}
	const viewer = new URL(menu.viewer, location.href);
	if (viewer.origin !== location.origin) {
		return;
	}
	viewer.searchParams.set('action', 'charts');
	const roots = new Set(menu.trees.map(id => 'tree_anchor-' + id));
	const destinations = new Map();
	const folders = new Set();
	const data = tree.settings.core.data;
	element.data('smokepingChartTree', tree);

	function node(doc, id, label, url) {
		const item = doc.createElement('li');
		item.id = id;
		const anchor = doc.createElement('a');
		anchor.textContent = label;
		anchor.href = url.href;
		item.append(anchor);
		return item;
	}

	function chartList(doc, id) {
		const children = doc.createElement('ul');
		for (const [index, chart] of menu.charts.entries()) {
			const target = new URL(viewer);
			target.searchParams.set('chart', chart.key);
			const key = id + '-' + index;
			destinations.set(key, target);
			children.append(node(doc, key, chart.label, target));
		}
		return children;
	}

	// jsTree's data callback handles both first expansion and refresh. Cacti
	// owns ordinary nodes. Virtual folders have no core get_node endpoint.
	tree.settings.core.data = function (current, done) {
		if (folders.has(current.id)) {
			done(chartList(document, current.id).outerHTML);
			return;
		}
		const options = {...data};
		if (typeof data.url === 'function') {
			options.url = data.url.call(this, current);
		}
		if (typeof data.data === 'function') {
			options.data = data.data.call(this, current);
		}
		$.ajax(options).done(html => {
			if (!roots.has(current.id) || typeof html !== 'string') {
				done(html);
				return;
			}
			const doc = new DOMParser().parseFromString(html, 'text/html');
			const rootItem = doc.getElementById(current.id);
			const list = rootItem ? rootItem.querySelector(':scope > ul') : doc.body.querySelector('ul');
			const id = 'smokeping-charts-' + current.id;
			if (list && !doc.getElementById(id)) {
				const folder = node(doc, id, menu.label, viewer);
				folders.add(id);
				folder.append(chartList(doc, id));
				list.append(folder);
			}
			done(doc.body.innerHTML);
		}).fail(() => done(false));
	};

	// Core's selection handler always requests graph tree content using AJAX.
	// Only our virtual nodes navigate to a separate plugin page.
	const activate = tree.activate_node;
	tree.activate_node = function (obj, event) {
		const target = this.get_node(obj);
		if (target && folders.has(target.id)) {
			return this.toggle_node(target);
		}
		if (target && destinations.has(target.id)) {
			location.assign(destinations.get(target.id).href);
			return true;
		}
		return activate.call(this, obj, event);
	};

	const requested = new URL(location.href).searchParams.get('node');
	if (roots.has(requested)) {
		// A direct tree request also selects the root and Cacti aborts pending
		// AJAX when loading its graph content. Expand after that request settles.
		const openRoot = () => {
			const expand = retry => {
				if (!element[0].isConnected || tree.is_open(requested)) {
					return;
				}
				tree.open_node(requested, (target, opened) => {
					if (target && !opened && retry) {
						// Core can start a new content request just after the first
						// ajaxStop and cancel the tree request. Retry only this once.
						setTimeout(() => afterRequests(() => expand(false)), 100);
					}
				});
			};
			const afterRequests = callback => {
				if ($.active) {
					$(document).one('ajaxStop', callback);
				} else {
					callback();
				}
			};
			setTimeout(() => afterRequests(() => expand(true)), 0);
		};
		if (tree.settings.plugins.includes('state')) {
			element.one('state_ready.jstree', openRoot);
		} else {
			element.one('ready.jstree', openRoot);
		}
	}
}
