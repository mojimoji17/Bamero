import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const script = await readFile(new URL('../../wp-content/themes/bamero/assets/js/bamero-a11y.js', import.meta.url), 'utf8');

/**
 * Minimal DOM double for the drawer script: one element whose aria-hidden can
 * change, one MutationObserver recording its registration, and the sync
 * callback the script hands to the observer.
 */
function mountDrawer({ ariaHidden = 'true', supportInert = true } = {}) {
	const drawer = {
		attributes: {},
		inert: false,
		getAttribute(name) {
			return this.attributes[name] ?? null;
		},
	};

	if (ariaHidden !== null) {
		drawer.attributes['aria-hidden'] = ariaHidden;
	}
	if (!supportInert) {
		delete drawer.inert;
	}

	const registrations = [];
	class MutationObserver {
		constructor(callback) {
			this.callback = callback;
		}
		observe(target, options) {
			registrations.push({ observer: this, target, options });
		}
	}

	const document = {
		querySelector: (selector) => (selector === '.wc-block-mini-cart__drawer' ? drawer : null),
	};

	vm.runInNewContext(script, { document, MutationObserver });

	return { drawer, registrations };
}

test('closed drawer becomes inert and an observer watches aria-hidden only', () => {
	const { drawer, registrations } = mountDrawer({ ariaHidden: 'true' });
	assert.equal(drawer.inert, true, 'aria-hidden="true" must mirror to inert so its links leave the tab order');
	assert.equal(registrations.length, 1, 'exactly one observer must be attached');
	const registration = registrations[0];
	assert.equal(registration.target, drawer, 'the observer must watch the drawer node the Interactivity API mutates');
	assert.equal(registration.options.attributes, true);
	assert.equal(registration.options.attributeFilter.length, 1);
	assert.equal(registration.options.attributeFilter[0], 'aria-hidden');
});

test('open drawer stays interactive and closing it again restores inert', () => {
	const { drawer, registrations } = mountDrawer({ ariaHidden: 'true' });
	// WooCommerce's Interactivity API flips aria-hidden on the same node.
	drawer.attributes['aria-hidden'] = 'false';
	registrations[0].observer.callback();
	assert.equal(drawer.inert, false, 'an open drawer must not be inert: focus has to enter it');

	drawer.attributes['aria-hidden'] = 'true';
	registrations[0].observer.callback();
	assert.equal(drawer.inert, true, 'closing the drawer must restore inert');
});

test('a drawer that starts open is never marked inert', () => {
	const { drawer } = mountDrawer({ ariaHidden: 'false' });
	assert.equal(drawer.inert, false);
});

test('script stays a no-op without a drawer or without inert support', () => {
	// No drawer on the page: nothing may throw, nothing observed.
	const registrations = [];
	const emptyDocument = { querySelector: () => null };
	assert.doesNotThrow(() =>
		vm.runInNewContext(script, {
			document: emptyDocument,
			MutationObserver: class {
				observe() {
					registrations.push({});
				}
			},
		})
	);
	assert.equal(registrations.length, 0);

	// Legacy browser without inert support: behavior must stay unchanged.
	const legacy = mountDrawer({ ariaHidden: 'true', supportInert: false });
	assert.equal('inert' in legacy.drawer, false);
	assert.equal(legacy.registrations.length, 0, 'without inert support no observer may be attached');
});
