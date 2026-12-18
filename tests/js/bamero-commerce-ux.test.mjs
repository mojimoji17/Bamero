import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const script = await readFile(new URL('../../wp-content/themes/bamero/assets/js/bamero-commerce-ux.js', import.meta.url), 'utf8');

function mountCalculator({ coverage = '10', packageSize = '4', unit = 'لیتر' } = {}) {
	const listeners = {};
	const input = {
		value: '',
		addEventListener: (name, callback) => { listeners[name] = callback; },
	};
	const result = { textContent: '' };
	const box = {
		getAttribute: (name) => ({ 'data-coverage': coverage, 'data-package': packageSize, 'data-unit': unit })[name] ?? null,
		querySelector: (selector) => selector === '#bamero-surface-area' ? input : result,
	};
	const document = {
		readyState: 'complete',
		querySelector: (selector) => selector === '.bamero-coverage-estimator' ? box : null,
	};
	vm.runInNewContext(script, { document, Intl, isFinite, parseFloat, Math });
	return { input, result, listeners };
}

test('coverage calculator gives an approximate need and rounds package count upward', () => {
	const { input, result, listeners } = mountCalculator();
	input.value = '45';
	listeners.input();
	assert.match(result.textContent, /۴٫۵/);
	assert.match(result.textContent, /۲ بسته/);
});

test('coverage calculator clears empty input and rejects nonpositive or overflowing results', () => {
	const { input, result, listeners } = mountCalculator({ coverage: '0.000000000000000000001' });
	input.value = '';
	listeners.input();
	assert.equal(result.textContent, '');
	input.value = '0';
	listeners.input();
	assert.match(result.textContent, /متراژ معتبر/);
	input.value = '1e308';
	listeners.input();
	assert.match(result.textContent, /قابل محاسبه نیست/);
});

test('calculator does not initialize when its element or product data is missing', () => {
	const noBoxDocument = { readyState: 'complete', querySelector: () => null };
	assert.doesNotThrow(() => vm.runInNewContext(script, { document: noBoxDocument, Intl, isFinite, parseFloat, Math }));
	const { listeners } = mountCalculator({ coverage: '0' });
	assert.equal(listeners.input, undefined);
	const invalid = mountCalculator({ coverage: 'abc' });
	assert.equal(invalid.listeners.input, undefined);
});

test('calculator rejects package counts beyond precise JavaScript integer range', () => {
	const { input, result, listeners } = mountCalculator({ coverage: '1', packageSize: '1' });
	input.value = '1e20';
	listeners.input();
	assert.match(result.textContent, /قابل محاسبه نیست/);
});

test('calculator writes untrusted unit text literally through textContent', () => {
	const unit = '<img src=x onerror=alert(1)>';
	const { input, result, listeners } = mountCalculator({ unit });
	input.value = '10';
	listeners.input();
	assert.ok(result.textContent.includes(unit));
	assert.equal(result.innerHTML, undefined);
});
