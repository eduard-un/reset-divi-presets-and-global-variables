(function () {
	'use strict';

	var K = window.RDPKeys;
	var D = window.RDP_SETTINGS || { labels: {}, i18n: {} };
	var T = D.i18n;
	var isMac = /Mac|iPhone|iPad/.test(navigator.platform || '');
	var form = document.getElementById('rdp-shortcuts-form');
	if (!K || !form) {
		return;
	}

	var rows = Array.prototype.slice.call(form.querySelectorAll('.rdp-row'));
	var recording = null;

	function parts(row) {
		return {
			id: row.getAttribute('data-id'),
			visible: row.querySelector('.rdp-visible'),
			hidden: row.querySelector('.rdp-value'),
			warn: row.querySelector('.rdp-warning'),
			record: row.querySelector('.rdp-record'),
			clear: row.querySelector('.rdp-clear')
		};
	}

	function show(p) {
		p.visible.value = p.hidden.value ? K.format(p.hidden.value, isMac) : '';
		p.visible.placeholder = T.notAssigned;
	}

	function message(p, text, cls) {
		p.warn.textContent = text || '';
		p.warn.className = 'rdp-warning' + (cls ? ' ' + cls : '');
	}

	function duplicateOf(p, combo) {
		if (!combo) {
			return null;
		}
		for (var i = 0; i < rows.length; i++) {
			var o = parts(rows[i]);
			if (o.id !== p.id && o.hidden.value === combo) {
				return o;
			}
		}
		return null;
	}

	var blocked = false;

	function refresh() {
		blocked = false;
		rows.forEach(function (row) {
			var p = parts(row);
			var combo = p.hidden.value;
			var dup = duplicateOf(p, combo);
			if (dup) {
				blocked = true;
				message(p, T.duplicate.replace('%s', D.labels[dup.id] || dup.id), 'rdp-error');
			} else if (combo && K.isReserved(combo)) {
				message(p, T.reserved, 'rdp-warn');
			} else {
				message(p, '');
			}
		});
		form.querySelector('button[type="submit"]').disabled = blocked;
	}

	function stop() {
		if (recording) {
			recording.visible.classList.remove('rdp-recording');
			show(recording);
			window.removeEventListener('keydown', onKey, true);
			recording.visible.removeEventListener('blur', stop);
			recording = null;
			refresh();
		}
	}

	function onKey(e) {
		if (!recording) {
			return;
		}
		var p = recording;
		if ('Tab' === e.key && !e.shiftKey && !e.ctrlKey && !e.altKey && !e.metaKey) {
			stop();
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		e.stopImmediatePropagation();
		if ('Escape' === e.key) {
			stop();
			return;
		}
		if ('Backspace' === e.key && !e.ctrlKey && !e.altKey && !e.metaKey && !e.shiftKey) {
			p.hidden.value = '';
			stop();
			refresh();
			return;
		}
		var raw = K.fromEvent(e);
		if (!raw) {
			return; // Bare modifier press, keep waiting.
		}
		var combo = K.normalize(raw);
		if (!combo) {
			message(p, T.invalid, 'rdp-error');
			return;
		}
		p.hidden.value = combo;
		stop();
		refresh();
	}

	function start(p) {
		stop();
		recording = p;
		p.visible.value = '';
		p.visible.placeholder = T.recording;
		p.visible.classList.add('rdp-recording');
		window.addEventListener('keydown', onKey, true);
		p.visible.addEventListener('blur', stop);
		p.visible.focus();
	}

	rows.forEach(function (row) {
		var p = parts(row);
		show(p);
		p.record.addEventListener('mousedown', function (e) {
			e.preventDefault(); // Keep focus handling predictable.
		});
		p.record.addEventListener('click', function () {
			start(p);
		});
		p.clear.addEventListener('click', function () {
			stop();
			p.hidden.value = '';
			show(p);
			refresh();
		});
	});

	form.addEventListener('submit', function (e) {
		if (blocked) {
			e.preventDefault();
		}
	});

	refresh();
})();
