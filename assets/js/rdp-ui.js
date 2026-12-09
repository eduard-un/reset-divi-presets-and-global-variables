/**
 * Reset Divi Presets: popup (confirm, progress, result), command palette and listeners.
 * Vanilla JS. Depends on window.RDP_DATA and window.RDPKeys only.
 */
(function () {
	'use strict';

	var DATA = window.RDP_DATA;
	var Keys = window.RDPKeys;
	if (!DATA || !Keys) {
		return;
	}
	var T = DATA.i18n || {};
	var IS_VB = DATA.isVisualBuilder === true;
	var IS_MAC = /Mac|iPhone|iPad/.test(navigator.platform || '');
	var GROUPS = [
		['presets', 'groupPresets'],
		['variables', 'groupVariables'],
		['modes', 'groupModes'],
		['d4', 'groupD4']
	];

	// ---------------------------------------------------------------- helpers

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text !== undefined) {
			n.textContent = text;
		}
		return n;
	}

	function fmt(str, value) {
		return String(str || '').replace('%d', value).replace('{n}', value);
	}

	function button(label, cls, onClick) {
		var b = el('button', cls, label);
		b.type = 'button';
		b.addEventListener('click', onClick);
		return b;
	}

	// ------------------------------------------------------- host / shadow DOM

	var host = null;
	var shadow = null;
	var backdrop = null;
	var card = null;
	var state = null; // { mode, token, prevFocus, locked }
	var token = 0;
	var carriedFocus = null; // focus target handed over from the palette to the next popup

	function ensureHost() {
		if (host) {
			return;
		}
		host = document.createElement('div');
		host.id = 'rdp-host';
		host.style.display = 'none';
		shadow = host.attachShadow({ mode: 'open' });
		var link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = DATA.cssUrl;
		shadow.appendChild(link);
		backdrop = el('div', 'backdrop');
		shadow.appendChild(backdrop);
		var ready = function () { backdrop.classList.add('ready'); };
		link.addEventListener('load', ready);
		link.addEventListener('error', ready);
		// Keep keystrokes typed in the popup away from the page's (and builder's) own shortcuts.
		['keydown', 'keyup', 'keypress'].forEach(function (t) {
			host.addEventListener(t, function (e) { e.stopPropagation(); });
		});
		backdrop.addEventListener('mousedown', function (e) {
			if (e.target === backdrop && state && !state.locked) {
				dismiss();
			}
		});
		document.body.appendChild(host);
	}

	function isOpen() {
		return !!state;
	}

	function begin(mode, locked) {
		ensureHost();
		if (!state) {
			var active = document.activeElement;
			state = { prevFocus: carriedFocus || (active && active !== document.body ? active : null) };
			carriedFocus = null;
			host.style.cssText = 'position:fixed;inset:0;z-index:2147483000;display:block';
		}
		state.mode = mode;
		state.locked = !!locked;
		state.onDismiss = null;
	}

	/** Close via the user's Close/Esc/backdrop; a stage may override what that does. */
	function dismiss() {
		if (state && state.onDismiss) {
			state.onDismiss();
		} else {
			close();
		}
	}

	function close() {
		token++;
		if (!state) {
			return;
		}
		var prev = state.prevFocus;
		state = null;
		host.style.cssText = 'display:none';
		while (backdrop.firstChild) {
			backdrop.removeChild(backdrop.firstChild);
		}
		card = null;
		if (prev && typeof prev.focus === 'function' && document.contains(prev)) {
			try { prev.focus(); } catch (e) { /* element may be gone */ }
		}
	}

	/** Build the dialog card for a stage and return it. */
	function newCard(title, extraClass) {
		while (backdrop.firstChild) {
			backdrop.removeChild(backdrop.firstChild);
		}
		card = el('div', 'card' + (extraClass ? ' ' + extraClass : ''));
		card.setAttribute('role', 'dialog');
		card.setAttribute('aria-modal', 'true');
		card.tabIndex = -1;
		if (title !== null) {
			var h = el('h2', 'title', title);
			h.id = 'rdp-title';
			card.setAttribute('aria-labelledby', 'rdp-title');
			card.appendChild(h);
		}
		backdrop.appendChild(card);
		return card;
	}

	function focusables() {
		return Array.prototype.slice.call(card ? card.querySelectorAll('button, input, a[href]') : [])
			.filter(function (n) { return !n.disabled; });
	}

	function focusFirst(node) {
		(node || card).focus();
	}

	// ------------------------------------------------------------------ stages

	function loadingStage(title) {
		begin('loading', false);
		var c = newCard(title);
		var l = el('div', 'loading');
		l.appendChild(el('span', 'spinner'));
		l.appendChild(el('span', 'muted', T.loading));
		l.setAttribute('role', 'status');
		c.appendChild(l);
		c.appendChild(actions([button(T.cancel, '', close)]));
		focusFirst();
	}

	function actions(buttons) {
		var a = el('div', 'actions');
		buttons.forEach(function (b) { a.appendChild(b); });
		return a;
	}

	function errorStage(title, message) {
		begin('error', false);
		var c = newCard(title);
		var p = el('p', 'error', message);
		p.setAttribute('role', 'alert');
		c.appendChild(p);
		c.appendChild(actions([button(T.close, '', close)]));
		focusFirst(c.querySelector('button'));
	}

	function confirmStage(id, preview) {
		var action = DATA.actions[id] || {};
		var counts = preview.counts || [];
		var total = counts.reduce(function (s, c) { return s + (parseInt(c.value, 10) || 0); }, 0);
		begin('confirm', false);
		var c = newCard(preview.label || action.label);

		if (!total) {
			c.appendChild(el('p', 'muted', T.nothingToReset));
			c.appendChild(actions([button(T.close, '', close)]));
			focusFirst(c.querySelector('button'));
			return;
		}

		var dl = el('dl', 'counts');
		counts.forEach(function (row) {
			var n = parseInt(row.value, 10) || 0;
			dl.appendChild(el('dt', '', row.label));
			dl.appendChild(el('dd', n ? '' : 'none', n ? String(n) : T.none));
		});
		c.appendChild(dl);
		c.appendChild(el('p', 'warning', preview.warning || action.warning));
		if (IS_VB) {
			c.appendChild(el('p', 'vb-warning', T.warnBuilder));
		}
		var cancel = button(T.cancel, '', close);
		var go = button(T.confirm, 'danger', function () {
			runSteps(id, preview.steps || action.steps || [], 0, 0, []);
		});
		c.appendChild(actions([cancel, go]));
		focusFirst(cancel);
	}

	function iconFor(status) {
		return { pending: '○', running: '', done: '✓', failed: '✕' }[status];
	}

	function progressStage(id, steps, statuses, errorMessage, onRetry) {
		begin('running', !errorMessage);
		var action = DATA.actions[id] || {};
		var c = newCard(action.label);
		var list = el('ul', 'steps');
		var done = 0;
		steps.forEach(function (s, i) {
			var st = statuses[i] || 'pending';
			if ('done' === st) {
				done++;
			}
			var li = el('li', st);
			var icon = el('span', 'icon');
			if ('running' === st) {
				icon.appendChild(el('span', 'spinner'));
			} else {
				icon.textContent = iconFor(st);
			}
			li.appendChild(icon);
			li.appendChild(el('span', '', s.label));
			list.appendChild(li);
		});
		c.appendChild(list);
		var bar = el('div', 'bar');
		bar.setAttribute('role', 'progressbar');
		bar.setAttribute('aria-valuemin', '0');
		bar.setAttribute('aria-valuemax', String(steps.length));
		bar.setAttribute('aria-valuenow', String(done));
		var fill = el('span');
		bar.appendChild(fill);
		c.appendChild(bar);
		// Start from the previous width so the CSS transition animates.
		var prev = state.lastPct || 0;
		var pct = steps.length ? Math.round((done / steps.length) * 100) : 100;
		fill.style.width = prev + '%';
		state.lastPct = pct;
		window.requestAnimationFrame(function () {
			window.requestAnimationFrame(function () { fill.style.width = pct + '%'; });
		});

		if (errorMessage) {
			var err = el('p', 'error', errorMessage);
			err.setAttribute('role', 'alert');
			c.appendChild(err);
			var retry = button(T.retry, 'primary', onRetry);
			if (IS_VB && done > 0) {
				// Some steps already changed data, so the builder's in-memory copy is stale.
				state.onDismiss = function () { reloadStage(id); };
			}
			c.appendChild(actions([retry, button(T.close, '', dismiss)]));
			focusFirst(retry);
		} else {
			c.setAttribute('aria-busy', 'true');
			focusFirst();
		}
	}

	function scheduleReload() {
		var t = token;
		window.setTimeout(function () {
			if (t === token) {
				window.top.location.reload();
			}
		}, 1200);
	}

	/** Reload the builder after a partial failure, so it cannot save stale data back. */
	function reloadStage(id) {
		begin('done', true);
		var c = newCard((DATA.actions[id] || {}).label);
		var msg = el('p', 'muted', T.reloading);
		msg.setAttribute('role', 'status');
		c.appendChild(msg);
		focusFirst();
		scheduleReload();
	}

	function resultStage(id, removed) {
		var locked = IS_VB;
		begin('done', locked);
		var action = DATA.actions[id] || {};
		var c = newCard(action.label);
		var msg = el('p', '', removed > 0 ? fmt(T.doneRemoved, removed) : T.doneNothing);
		msg.setAttribute('role', 'status');
		c.appendChild(msg);
		if (IS_VB) {
			c.appendChild(el('p', 'muted', T.reloading));
			focusFirst();
			scheduleReload();
		} else {
			var b = button(T.close, 'primary', close);
			c.appendChild(actions([b]));
			focusFirst(b);
		}
	}

	// ------------------------------------------------------------------ runner

	function api(path, options) {
		options = options || {};
		options.headers = { 'X-WP-Nonce': DATA.nonce };
		options.credentials = 'same-origin';
		return fetch(DATA.restRoot + path, options).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (json) {
				if (!res.ok) {
					var err = new Error(json && json.message ? json.message : T.errorGeneric);
					throw err;
				}
				return json;
			});
		});
	}

	function open(id) {
		if (isOpen() || !DATA.actions || !DATA.actions[id]) {
			carriedFocus = null;
			return Promise.resolve();
		}
		var mine = ++token;
		loadingStage(DATA.actions[id].label);
		return api('actions/' + id + '/preview').then(function (preview) {
			if (mine === token) {
				confirmStage(id, preview);
			}
		}, function (err) {
			if (mine === token) {
				errorStage(DATA.actions[id].label, err.message || T.errorGeneric);
			}
		});
	}

	function runSteps(id, steps, index, removed, statuses) {
		var mine = token;
		if (index >= steps.length) {
			resultStage(id, removed);
			return;
		}
		statuses[index] = 'running';
		progressStage(id, steps, statuses);
		api('actions/' + id + '/steps/' + steps[index].id, { method: 'POST' }).then(function (res) {
			if (mine !== token) {
				return;
			}
			statuses[index] = 'done';
			runSteps(id, steps, index + 1, removed + (parseInt(res.removed, 10) || 0), statuses);
		}, function (err) {
			if (mine !== token) {
				return;
			}
			statuses[index] = 'failed';
			progressStage(id, steps, statuses, err.message || T.errorGeneric, function () {
				runSteps(id, steps, index, removed, statuses);
			});
		});
	}

	// ----------------------------------------------------------------- palette

	/** Known groups first, then any other group found on the actions (header falls back to the key). */
	function allGroups() {
		var known = GROUPS.map(function (g) { return g[0]; });
		var out = GROUPS.map(function (g) { return [g[0], T[g[1]] || g[0]]; });
		Object.keys(DATA.actions).forEach(function (id) {
			var key = DATA.actions[id].group;
			if (known.indexOf(key) === -1) {
				known.push(key);
				out.push([key, T['group' + key.charAt(0).toUpperCase() + key.slice(1)] || key]);
			}
		});
		return out;
	}

	function palette() {
		if (isOpen()) {
			return;
		}
		++token;
		begin('palette', false);
		var c = newCard(null, 'palette');
		c.setAttribute('aria-label', T.paletteTitle);
		var input = el('input', 'search');
		input.type = 'text';
		input.placeholder = T.paletteSearch;
		input.setAttribute('aria-label', T.paletteSearch);
		input.setAttribute('autocomplete', 'off');
		var list = el('div', 'list');
		list.setAttribute('role', 'listbox');
		var foot = el('div', 'foot');
		var link = el('a', '', T.customizeShortcuts);
		link.href = DATA.settingsUrl;
		foot.appendChild(link);
		c.appendChild(input);
		c.appendChild(list);
		c.appendChild(foot);

		var rows = [];
		var selected = 0;

		function choose(id) {
			var prev = state ? state.prevFocus : null;
			close();
			carriedFocus = prev;
			open(id).then(function () { carriedFocus = null; });
		}

		function mark(i) {
			if (!rows.length) {
				return;
			}
			selected = (i + rows.length) % rows.length;
			rows.forEach(function (r, n) {
				r.node.classList.toggle('selected', n === selected);
				r.node.setAttribute('aria-selected', n === selected ? 'true' : 'false');
			});
			rows[selected].node.scrollIntoView({ block: 'nearest' });
		}

		function render() {
			var q = input.value.trim().toLowerCase();
			rows = [];
			while (list.firstChild) {
				list.removeChild(list.firstChild);
			}
			allGroups().forEach(function (g) {
				var items = Object.keys(DATA.actions).filter(function (id) {
					var a = DATA.actions[id];
					return a.group === g[0] && (!q || String(a.label).toLowerCase().indexOf(q) !== -1);
				});
				if (!items.length) {
					return;
				}
				list.appendChild(el('div', 'group-head', g[1]));
				items.forEach(function (id) {
					var row = el('div', 'row');
					row.setAttribute('role', 'option');
					row.appendChild(el('span', '', DATA.actions[id].label));
					row.appendChild(el('span', 'hint', Keys.format((DATA.shortcuts || {})[id] || '', IS_MAC)));
					row.addEventListener('click', function () { choose(id); });
					row.addEventListener('mousemove', function () {
						var n = rows.map(function (r) { return r.id; }).indexOf(id);
						if (n !== selected) {
							mark(n);
						}
					});
					list.appendChild(row);
					rows.push({ id: id, node: row });
				});
			});
			if (!rows.length) {
				list.appendChild(el('div', 'group-head', T.noResults));
			}
			mark(0);
		}

		input.addEventListener('input', render);
		state.paletteKey = function (e) {
			if ('ArrowDown' === e.key || 'ArrowUp' === e.key) {
				mark(selected + ('ArrowDown' === e.key ? 1 : -1));
				return true;
			}
			if ('Enter' === e.key && shadow.activeElement === input && rows[selected]) {
				choose(rows[selected].id);
				return true;
			}
			return false;
		};
		render();
		input.focus();
	}

	// --------------------------------------------------------------- listeners

	function onKeydown(e) {
		if (isOpen()) {
			if (e.target && host && (e.target === host || host.contains(e.target))) {
				var handled = false;
				if ('Escape' === e.key) {
					if (!state.locked) {
						dismiss();
					}
					handled = true;
				} else if ('Tab' === e.key) {
					var f = focusables();
					var active = shadow.activeElement;
					if (!f.length) {
						handled = true;
					} else {
						var i = f.indexOf(active);
						var next = e.shiftKey ? (i <= 0 ? f.length - 1 : i - 1) : (i === -1 || i === f.length - 1 ? 0 : i + 1);
						f[next].focus();
						handled = true;
					}
				} else if (state.paletteKey) {
					handled = state.paletteKey(e);
				}
				if (handled) {
					e.preventDefault();
					e.stopPropagation();
				}
			}
			return;
		}
		var shortcuts = DATA.shortcuts || {};
		var ids = Object.keys(shortcuts);
		for (var n = 0; n < ids.length; n++) {
			var combo = shortcuts[ids[n]];
			if (combo && Keys.shouldHandle(e, combo)) {
				e.preventDefault();
				e.stopPropagation();
				if ('palette' === ids[n]) {
					palette();
				} else {
					open(ids[n]);
				}
				return;
			}
		}
	}

	var seenDocs = typeof WeakSet === 'function' ? new WeakSet() : null;

	function attachDoc(doc) {
		if (!doc || (seenDocs && seenDocs.has(doc))) {
			return;
		}
		if (seenDocs) {
			seenDocs.add(doc);
		}
		doc.addEventListener('keydown', onKeydown, true);
	}

	function attachFrame(frame) {
		try {
			attachDoc(frame.contentDocument); // null or throws when cross-origin
		} catch (e) { /* cross-origin: skip */ }
	}

	function watchFrame(frame) {
		if (frame.__rdpWatched) {
			return;
		}
		frame.__rdpWatched = true;
		frame.addEventListener('load', function () { attachFrame(frame); });
		attachFrame(frame);
	}

	function scanFrames(root) {
		if (root.nodeType !== 1 && root.nodeType !== 9) {
			return;
		}
		if (root.tagName === 'IFRAME') {
			watchFrame(root);
		}
		if (root.nodeType === 9 || root.getElementsByTagName('iframe').length) {
			Array.prototype.forEach.call(root.querySelectorAll('iframe'), watchFrame);
		}
	}

	function onClick(e) {
		var target = e.target && e.target.closest ? e.target.closest('#wpadminbar') : null;
		if (!target) {
			return;
		}
		var li = e.target.closest('li[id^="wp-admin-bar-rdp-"]');
		if (!li) {
			return;
		}
		e.preventDefault();
		var m = /^wp-admin-bar-rdp-action-(.+)$/.exec(li.id);
		if (m) {
			open(m[1]);
		} else if ('wp-admin-bar-rdp-root' === li.id && e.target.closest('#wp-admin-bar-rdp-root > a')) {
			palette();
		}
	}

	function fillHints() {
		Array.prototype.forEach.call(document.querySelectorAll('#wpadminbar .rdp-hint[data-rdp-shortcut]'), function (n) {
			n.textContent = Keys.format(n.getAttribute('data-rdp-shortcut'), IS_MAC);
		});
	}

	function init() {
		document.addEventListener('click', onClick, true);
		attachDoc(document);
		scanFrames(document);
		new MutationObserver(function (list) {
			list.forEach(function (m) {
				Array.prototype.forEach.call(m.addedNodes, scanFrames);
			});
		}).observe(document.documentElement, { childList: true, subtree: true });
		fillHints();
	}

	window.RDP = { open: open, palette: palette, close: close };

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
