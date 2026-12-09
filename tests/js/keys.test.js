const test = require('node:test');
const assert = require('node:assert/strict');
const K = require('../../assets/js/rdp-keys.js');

test('fromEvent builds canonical combos', () => {
	assert.equal(K.fromEvent({ code: 'KeyR', altKey: true, shiftKey: true }), 'Alt+Shift+R');
	assert.equal(K.fromEvent({ code: 'Digit1', ctrlKey: true }), 'Ctrl+1');
	assert.equal(K.fromEvent({ code: 'ShiftLeft', shiftKey: true }), '');
	assert.equal(K.fromEvent({ code: 'Slash', metaKey: true }), 'Meta+Slash');
	assert.equal(K.fromEvent({ code: 'F5', altKey: true }), 'Alt+F5');
});

test('normalize canonicalizes and rejects invalid', () => {
	assert.equal(K.normalize('shift+alt+r'), 'Alt+Shift+R');
	assert.equal(K.normalize('Shift+R'), '');
	assert.equal(K.normalize('Alt'), '');
	assert.equal(K.normalize('Alt+R+T'), '');
	assert.equal(K.normalize('ctrl+meta+slash'), 'Ctrl+Meta+Slash');
});

test('format', () => {
	assert.equal(K.format('Alt+Shift+R', true), '⌥⇧R');
	assert.equal(K.format('Ctrl+Meta+K', false), 'Ctrl+Win+K');
});

test('shouldHandle ignores editable targets', () => {
	const ev = (target, extra) => Object.assign({ code: 'KeyR', altKey: true, shiftKey: true, target }, extra);
	assert.equal(K.shouldHandle(ev({ tagName: 'TEXTAREA' }), 'Alt+Shift+R'), false);
	assert.equal(K.shouldHandle(ev({ tagName: 'TEXTAREA' }, { ctrlKey: true, shiftKey: false }), 'Ctrl+Alt+R'), true);
	assert.equal(K.shouldHandle(ev({ tagName: 'DIV', isContentEditable: true }), 'Alt+Shift+R'), false);
	assert.equal(K.shouldHandle(ev({ tagName: 'DIV' }), 'Alt+Shift+R'), true);
	assert.equal(K.shouldHandle(ev({ tagName: 'DIV' }), ''), false);
});

test('isEditable', () => {
	assert.equal(K.isEditable({ tagName: 'INPUT', type: 'checkbox' }), false);
	assert.equal(K.isEditable({ tagName: 'INPUT', type: 'text' }), true);
	assert.equal(K.isEditable({ tagName: 'SELECT' }), true);
	assert.equal(K.isEditable(null), false);
});

test('isReserved', () => {
	assert.equal(K.isReserved('Meta+S'), true);
	assert.equal(K.isReserved('Ctrl+Shift+Z'), true);
	assert.equal(K.isReserved('Alt+Shift+R'), false);
});
