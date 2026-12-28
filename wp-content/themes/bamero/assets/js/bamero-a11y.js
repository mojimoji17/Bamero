/**
 * Bamero accessibility fixes: mini-cart drawer focus containment.
 *
 * WooCommerce Blocks 11.3.2 keeps the mini-cart drawer in the DOM at all
 * times. Closed, it sits off-canvas with aria-hidden="true", but pointer-events
 * is the only containment applied: its links stay in the sequential focus
 * order, so keyboard users tabbing past the footer land in invisible,
 * screen-reader-hidden controls (axe 4.10.2 "aria-hidden-focus", reproduced
 * on every header page of the 2026-12-27 production matrix).
 *
 * Mirroring aria-hidden to the standard `inert` property removes the closed
 * drawer from the tab order and from the accessibility tree while keeping its
 * transform slide animation visible (a visibility:hidden rule would skip the
 * drawer's 0.3s close animation, and replacing its `transition` would break
 * WooCommerce's own transform transition). The Interactivity API toggles
 * aria-hidden on this same node, so one MutationObserver stays attached.
 *
 * `inert` is supported by all evergreen browsers since Firefox 132 (2024);
 * where it is missing this script leaves behavior unchanged.
 */
(function () {
	'use strict';

	var drawer = document.querySelector('.wc-block-mini-cart__drawer');
	if (!drawer || !('inert' in drawer)) {
		return;
	}

	function syncInert() {
		drawer.inert = drawer.getAttribute('aria-hidden') !== 'false';
	}

	syncInert();
	new MutationObserver(syncInert).observe(drawer, {
		attributes: true,
		attributeFilter: ['aria-hidden']
	});
}());
