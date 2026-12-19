import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const script = await readFile(new URL('../../wp-content/themes/bamero/assets/js/bamero-commerce-ux.js', import.meta.url), 'utf8');

function mountCalculator({ coverage = '10', packageSize = '4', unit = 'لیتر' } = {}) {
	const listeners = {};
	const input = {
		value: '',
		addEventListener: ( name, callback ) => { listeners[ name ] = callback; },
	};
	const result = { textContent: '' };
	const box = {
		getAttribute: ( name ) => ( { 'data-coverage': coverage, 'data-package': packageSize, 'data-unit': unit } )[ name ] ?? null,
		querySelector: ( selector ) => selector === '.bamero-coverage-input' ? input : selector === '.bamero-coverage-result' ? result : null,
	};
	const document = {
		readyState: 'complete',
		querySelectorAll: () => [ box ],
	};
	vm.runInNewContext( script, { document, Intl, isFinite, parseFloat, Math } );
	return { input, result, listeners };
}

test('coverage calculator gives an approximate need and rounds package count upward', () => {
	const { input, result, listeners } = mountCalculator();
	input.value = '45';
	listeners.input();
	assert.match( result.textContent, /۴٫۵/ );
	assert.match( result.textContent, /۲ بسته/ );
});

test('coverage calculator clears empty input and rejects nonpositive or overflowing results', () => {
	const { input, result, listeners } = mountCalculator({ coverage: '0.000000000000000000001' });
	input.value = '';
	listeners.input();
	assert.equal( result.textContent, '' );
	input.value = '0';
	listeners.input();
	assert.match( result.textContent, /متراژ معتبر/ );
	input.value = '1e308';
	listeners.input();
	assert.match( result.textContent, /قابل محاسبه نیست/ );
});

test('calculator does not initialize when its element or product data is missing', () => {
	const noBoxDocument = { readyState: 'complete', querySelectorAll: () => [] };
	assert.doesNotThrow( () => vm.runInNewContext( script, { document: noBoxDocument, Intl, isFinite, parseFloat, Math } ) );
	const { listeners } = mountCalculator({ coverage: '0' });
	assert.equal( listeners.input, undefined );
	const invalid = mountCalculator({ coverage: 'abc' });
	assert.equal( invalid.listeners.input, undefined );
});

test('calculator rejects package counts beyond precise JavaScript integer range', () => {
	const { input, result, listeners } = mountCalculator({ coverage: '1', packageSize: '1' });
	input.value = '1e20';
	listeners.input();
	assert.match( result.textContent, /قابل محاسبه نیست/ );
});

test('calculator writes untrusted unit text literally through textContent', () => {
	const unit = '<img src=x onerror=alert(1)>';
	const { input, result, listeners } = mountCalculator({ unit });
	input.value = '10';
	listeners.input();
	assert.ok( result.textContent.includes( unit ) );
	assert.equal( result.innerHTML, undefined );
});

test('every calculator on the page is initialized independently', () => {
	const attrs = ( coverage, packageSize, unit ) => ( name ) => ( { 'data-coverage': coverage, 'data-package': packageSize, 'data-unit': unit } )[ name ] ?? null;
	const boxA = {
		getAttribute: attrs( '10', '4', 'لیتر' ),
		querySelector: ( selector ) => selector === '.bamero-coverage-input' ? inputA : selector === '.bamero-coverage-result' ? resultA : null,
	};
	const inputA = { value: '', addEventListener: ( n, c ) => { listenersA[ n ] = c; } };
	const resultA = { textContent: '' };
	const listenersA = {};
	const boxB = {
		getAttribute: attrs( '5', '4', 'لیتر' ),
		querySelector: ( selector ) => selector === '.bamero-coverage-input' ? inputB : selector === '.bamero-coverage-result' ? resultB : null,
	};
	const inputB = { value: '', addEventListener: ( n, c ) => { listenersB[ n ] = c; } };
	const resultB = { textContent: '' };
	const listenersB = {};
	const document = {
		readyState: 'complete',
		querySelectorAll: () => [ boxA, boxB ],
	};
	vm.runInNewContext( script, { document, Intl, isFinite, parseFloat, Math } );
	assert.ok( listenersA.input, 'first calculator must be wired up' );
	assert.ok( listenersB.input, 'second calculator must be wired up' );
	inputA.value = '45';
	listenersA.input();
	assert.match( resultA.textContent, /۲ بسته/ );
	inputB.value = '10';
	listenersB.input();
	assert.match( resultB.textContent, /۱ بسته/ );
});
