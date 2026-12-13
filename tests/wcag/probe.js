/**
 * WCAG 2.2 measurement probe - the half of the audit that runs IN the page.
 *
 * Run: this file is evaluated inside a document by tests/wcag/browser-audit.mjs.
 *      To run it by hand, paste `probeImpl` (or the whole file minus the
 *      export) into a DevTools console on the page under audit and read the
 *      object it returns.
 *
 * Returns { viewport, url, title, controls[], text[] } where every control
 * carries its own-boundary ratio against the surface it is drawn on, and
 * every text node carries its ratio against its effective background.
 *
 * Self-contained on purpose: it closes over nothing, so serializing it with
 * Function.prototype.toString() and evaluating it in a page cannot drag a
 * module variable in with it. That is also what makes it runnable by hand.
 *
 * Thresholds are inlined (4.5 / 3.0) rather than imported for the same
 * reason - there is no import to carry them.
 *
 * Why the two awkward-looking tests are here:
 *   - effBg() walks ancestors and composites translucent layers. Reading
 *     only the element's own background produced the T-040 footer
 *     false-positive (a note reported against pure white it never sits on).
 *   - visible() rejects off-canvas boxes in BOTH axes. An axes-only-
 *     vertical filter counted WooCommerce's `position:absolute; left:20187px`
 *     address_2 field as visible and reported a 1.45:1 border on a control
 *     no user can see.
 *
 * @package Bamero
 */

function probeImpl() {
  // --- colour parsing -----------------------------------------------------
  function pc(s) {
    if (!s) return null;
    let m = s.match(
      /color\(\s*srgb\s+([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)\s*(?:\/\s*([\d.]+))?\s*\)/i
    );
    if (m) {
      return {
        r: Math.round(parseFloat(m[1]) * 255),
        g: Math.round(parseFloat(m[2]) * 255),
        b: Math.round(parseFloat(m[3]) * 255),
        a: m[4] !== undefined ? parseFloat(m[4]) : 1,
      };
    }
    m = s.match(/rgba?\(([^)]+)\)/);
    if (!m) return null;
    const p = m[1].split(/[,/\s]+/).filter(Boolean).map(Number);
    if (p.length < 3 || p.some(isNaN)) return null;
    return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 };
  }

  // --- WCAG arithmetic ----------------------------------------------------
  function ch(v) {
    v /= 255;
    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
  }
  function lum(c) {
    return 0.2126 * ch(c.r) + 0.7152 * ch(c.g) + 0.0722 * ch(c.b);
  }
  function ratio(a, b) {
    let l1 = lum(a);
    let l2 = lum(b);
    if (l1 < l2) {
      const t = l1;
      l1 = l2;
      l2 = t;
    }
    return (l1 + 0.05) / (l2 + 0.05);
  }
  function blend(fg, bg) {
    if (fg.a >= 0.999) return { r: fg.r, g: fg.g, b: fg.b, a: 1 };
    const a = fg.a;
    return {
      r: fg.r * a + bg.r * (1 - a),
      g: fg.g * a + bg.g * (1 - a),
      b: fg.b * a + bg.b * (1 - a),
      a: 1,
    };
  }
  function hex(c) {
    const h = (v) => {
      const s = Math.round(v).toString(16);
      return s.length < 2 ? '0' + s : s;
    };
    return '#' + h(c.r) + h(c.g) + h(c.b);
  }

  /**
   * Effective background: walk ancestors, collect every opaque-or-translucent
   * fill, stop at the first fully opaque one (or fall back to white), then
   * composite from the bottom up. Reading only the element's own
   * backgroundColor is what produced the T-040 footer false-positive.
   */
  function effBg(el) {
    const layers = [];
    let cur = el;
    let opaque = null;
    while (cur) {
      const c = pc(getComputedStyle(cur).backgroundColor);
      if (c && c.a > 0) {
        layers.push(c);
        if (c.a >= 0.999) {
          opaque = c;
          break;
        }
      }
      cur = cur.parentElement;
    }
    let res = opaque || { r: 255, g: 255, b: 255, a: 1 };
    for (let i = layers.length - 1; i >= 0; i--) res = blend(layers[i], res);
    return res;
  }

  function sel(el) {
    let s = el.tagName.toLowerCase();
    if (el.id) s += '#' + el.id;
    if (el.className && typeof el.className === 'string') {
      s += '.' + el.className.trim().split(/\s+/).slice(0, 3).join('.');
    }
    return s.slice(0, 90);
  }

  /**
   * Visibility in BOTH axes plus an ancestor walk.
   *
   * The both-axes test is not pedantry: WooCommerce hides the optional
   * address_2 field with `position:absolute; left:20187px`, so an
   * axes-only-vertical filter counted an off-canvas input as visible and
   * reported a 1.45:1 border on a control no user can see.
   */
  function visible(el, vw, vh) {
    const r = el.getBoundingClientRect();
    if (r.width <= 0 || r.height <= 0) return false;
    if (!(r.right > 0 && r.left < vw && r.bottom > 0 && r.top < vh)) return false;
    let cur = el;
    while (cur) {
      const s = getComputedStyle(cur);
      if (s.display === 'none' || s.visibility === 'hidden' || parseFloat(s.opacity) === 0) {
        return false;
      }
      if (
        s.position === 'absolute' &&
        (r.left > vw + 100 || r.top > vh + 1000 || r.right < -100 || r.bottom < -1000)
      ) {
        return false;
      }
      cur = cur.parentElement;
    }
    return true;
  }

  // Declared HERE, not at module scope. Function.prototype.toString() carries
  // only this function's own source, so anything closed over would arrive in
  // the page as an undeclared identifier and throw - which would fail every
  // page as "probe-failed" and never measure anything. The four names below
  // were exactly that bug before they were moved inside.
  const AA_NORMAL_TEXT = 4.5;
  const AA_LARGE_TEXT = 3.0;
  const LARGE_SIZE_PX = 24;
  const LARGE_BOLD_PX = 18.66;

  // --- measurement --------------------------------------------------------
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  const controls = [];
  const text = [];
  const seenControl = {};
  const seenText = {};

  const controlNodes = document.querySelectorAll(
    'input, select, textarea, button, a.wp-block-button__link, .wp-element-button, ' +
      '.wp-block-search__inside-wrapper'
  );

  for (const el of controlNodes) {
    if (!visible(el, vw, vh)) continue;
    const cs = getComputedStyle(el);
    const bg = effBg(el);

    let boundary = null;
    for (const [side, prop] of [
      ['top', 'borderTop'],
      ['right', 'borderRight'],
      ['bottom', 'borderBottom'],
      ['left', 'borderLeft'],
    ]) {
      if (boundary) break;
      const w = parseFloat(cs[prop + 'Width']);
      if (w <= 0 || cs[prop + 'Style'] === 'none') continue;
      const bc = pc(cs[prop + 'Color']);
      if (!bc || bc.a <= 0.05) continue;
      const flat = blend(bc, bg);
      const cr = ratio(flat, bg);
      boundary = {
        side,
        width: Math.round(w * 100) / 100,
        raw: cs[prop + 'Color'].slice(0, 60),
        color: hex(flat),
        ratio: Math.round(cr * 100) / 100,
        pass: cr >= 3.0,
      };
    }

    const key = sel(el) + '|' + (boundary ? boundary.color : 'none');
    if (seenControl[key]) continue;
    seenControl[key] = 1;

    controls.push({
      selector: sel(el),
      tag: el.tagName.toLowerCase(),
      bg: hex(bg),
      boundary,
      // Only "required" information counts under SC 1.4.11, so a control
      // with no border of its own is reported as unbordered rather than as a
      // failure - the caller decides whether an ancestor carries the edge.
      hasOwnBoundary: boundary !== null,
      boxShadow: cs.boxShadow !== 'none',
      onScreen: true,
    });
  }

  // Text: leaf nodes that carry their own visible string.
  for (const el of document.querySelectorAll('body *')) {
    if (el.children.length > 0) continue;
    const t = (el.textContent || '').trim();
    if (!t || t.length < 2) continue;
    if (!visible(el, vw, vh)) continue;

    const cs = getComputedStyle(el);
    const fg = pc(cs.color);
    if (!fg) continue;
    const bg = effBg(el);
    const flat = blend(fg, bg);
    const cr = ratio(flat, bg);

    const px = parseFloat(cs.fontSize);
    const weight = parseInt(cs.fontWeight, 10) || 400;
    const large = px >= LARGE_SIZE_PX || (px >= LARGE_BOLD_PX && weight >= 700);
    const need = large ? AA_LARGE_TEXT : AA_NORMAL_TEXT;

    const key = sel(el) + '|' + hex(flat) + '|' + hex(bg);
    if (seenText[key]) continue;
    seenText[key] = 1;

    text.push({
      selector: sel(el),
      sample: t.slice(0, 40),
      fg: hex(flat),
      bg: hex(bg),
      fontSize: px,
      fontWeight: weight,
      large,
      ratio: Math.round(cr * 100) / 100,
      pass: cr >= need,
      required: need,
    });
  }

  return {
    viewport: { w: vw, h: vh },
    url: location.href,
    title: document.title,
    controls,
    text,
    controlCount: controls.length,
    textCount: text.length,
  };
}
export { probeImpl };
