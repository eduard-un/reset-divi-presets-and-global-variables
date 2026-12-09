/**
 * Shortcut helpers: canonical combo strings, formatting and event matching.
 * UMD, no dependencies: module.exports under Node, window.RDPKeys in the browser.
 */
(function (root, factory) {
	if (typeof module === 'object' && module.exports) {
		module.exports = factory();
	} else {
		root.RDPKeys = factory();
	}
})(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var MODS = ['Ctrl', 'Alt', 'Shift', 'Meta'];
	var MAC_GLYPHS = { Ctrl: '⌃', Alt: '⌥', Shift: '⇧', Meta: '⌘' };
	var MODIFIER_CODE = /^(Shift|Control|Alt|Meta|OS)/;
	var NON_TEXT_INPUTS = ['button', 'checkbox', 'radio', 'submit', 'reset'];

	var RESERVED = [];
	'SZYCVXAPFRWTNLQBIU'.split('').forEach(function (k) {
		RESERVED.push('Ctrl+' + k, 'Meta+' + k);
	});
	RESERVED.push('Ctrl+Shift+Z', 'Meta+Shift+Z', 'Ctrl+Shift+R', 'Meta+Shift+R');

	function keyFromCode(code) {
		var m;
		if ((m = /^Key([A-Z])$/.exec(code))) {
			return m[1];
		}
		if ((m = /^Digit([0-9])$/.exec(code))) {
			return m[1];
		}
		return code;
	}

	function build(mods, key) {
		return MODS.filter(function (m) { return mods[m]; }).concat(key).join('+');
	}

	function fromEvent(e) {
		var code = e && e.code ? String(e.code) : '';
		if (!code || MODIFIER_CODE.test(code)) {
			return '';
		}
		return build({ Ctrl: e.ctrlKey, Alt: e.altKey, Shift: e.shiftKey, Meta: e.metaKey }, keyFromCode(code));
	}

	function normalizeKey(token) {
		if (/^[a-z0-9]$/i.test(token)) {
			return token.toUpperCase();
		}
		if (/^f([1-9]|1[0-2])$/i.test(token)) {
			return token.toUpperCase();
		}
		if (/^[A-Za-z]{2,}$/.test(token)) {
			return /^[A-Z]/.test(token) ? token : token.charAt(0).toUpperCase() + token.slice(1);
		}
		return '';
	}

	function normalize(combo) {
		if (typeof combo !== 'string' || !combo) {
			return '';
		}
		var mods = {};
		var key = '';
		var tokens = combo.split('+');
		for (var i = 0; i < tokens.length; i++) {
			var t = tokens[i].trim();
			var mod = MODS.filter(function (m) { return m.toLowerCase() === t.toLowerCase(); })[0];
			if (mod) {
				mods[mod] = true;
			} else if (key || !(key = normalizeKey(t))) {
				return '';
			}
		}
		if (!key || !(mods.Ctrl || mods.Alt || mods.Meta)) {
			return '';
		}
		return build(mods, key);
	}

	function format(combo, isMac) {
		var parts = combo ? combo.split('+') : [];
		if (isMac) {
			return parts.map(function (p) { return MAC_GLYPHS[p] || p; }).join('');
		}
		return parts.map(function (p) { return 'Meta' === p ? 'Win' : p; }).join('+');
	}

	function isEditable(target) {
		if (!target) {
			return false;
		}
		if (target.isContentEditable) {
			return true;
		}
		var tag = String(target.tagName || '').toUpperCase();
		if ('TEXTAREA' === tag || 'SELECT' === tag) {
			return true;
		}
		if ('INPUT' === tag) {
			return NON_TEXT_INPUTS.indexOf(String(target.type || 'text').toLowerCase()) === -1;
		}
		if (typeof target.getAttribute === 'function') {
			var attr = target.getAttribute('contenteditable');
			return null !== attr && undefined !== attr && 'false' !== attr;
		}
		return false;
	}

	function shouldHandle(e, combo) {
		if (!combo || fromEvent(e) !== combo) {
			return false;
		}
		if (!isEditable(e.target)) {
			return true;
		}
		var parts = combo.split('+');
		return parts.indexOf('Alt') !== -1 && (parts.indexOf('Ctrl') !== -1 || parts.indexOf('Meta') !== -1);
	}

	function isReserved(combo) {
		return RESERVED.indexOf(combo) !== -1;
	}

	return {
		fromEvent: fromEvent,
		normalize: normalize,
		format: format,
		isEditable: isEditable,
		shouldHandle: shouldHandle,
		isReserved: isReserved,
		RESERVED: RESERVED
	};
});
