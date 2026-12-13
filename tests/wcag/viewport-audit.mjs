#!/usr/bin/env node
/**
 * 12-viewport storefront layout audit with a real screenshot per viewport.
 *
 * Run:
 *   node tests/wcag/viewport-audit.mjs --base-url=http://127.0.0.1:8901 \
 *        --cdp=http://127.0.0.1:9222 --out=/tmp/viewport-evidence
 *
 * Why this file exists: GOAL requires twelve mandatory viewports, each with a
 * real screenshot and its own independent Pass/Fail. A viewport that is only
 * eyeballed in a conversation cannot be re-checked before release, so the
 * measurement, the criteria and the PNG all live here.
 *
 * Criteria, declared before the run so the verdict cannot be shaped by the
 * result (WCAG 2.2 reference where one exists):
 *   C1 loaded      page reached readyState complete with a non-empty title
 *   C2 no-hscroll  scrollWidth <= innerWidth + 1 (no horizontal scrolling)
 *   C3 rtl         computed direction of <body> is rtl
 *   C4 min-font    smallest rendered font-size >= 12px
 *   C5 targets     every visible interactive target >= 24x24 (SC 2.5.8 AA);
 *                  the skip link is focused first because it is off-screen
 *                  until focused, which is the state SC 2.5.8 judges
 *   C6 screenshot  PNG written and >= 10 KiB (a blank frame is not evidence)
 *
 * Input    --base-url (required), --cdp (optional, else local Chrome is
 *          launched), --out (evidence dir), --path (page, default /)
 * Action   for each of the twelve viewports: emulate metrics, navigate,
 *          measure, capture a full-page PNG, score C1..C6
 * Expected one JSON summary + twelve PNGs; exit 0 only when every viewport
 *          passed every criterion, 1 when at least one failed, 2 when the
 *          run could not complete (so no pass can be claimed)
 * Re-run   node tests/wcag/viewport-audit.mjs --base-url=... --cdp=... --out=...
 *
 * @package Bamero\Tests\Wcag
 */

import { mkdirSync, writeFileSync, existsSync, statSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { spawn } from 'node:child_process';

const VIEWPORTS = [
  { name: '320-small-mobile', width: 320, height: 568, mobile: true },
  { name: '360-android', width: 360, height: 640, mobile: true },
  { name: '375-iphone8', width: 375, height: 667, mobile: true },
  { name: '390-iphone14', width: 390, height: 844, mobile: true },
  { name: '411-pixel-t040', width: 411, height: 690, mobile: true },
  { name: '430-pro-max', width: 430, height: 932, mobile: true },
  { name: '768-tablet-portrait', width: 768, height: 1024, mobile: false },
  { name: '810-ipad10', width: 810, height: 1080, mobile: false },
  { name: '1024-tablet-landscape', width: 1024, height: 768, mobile: false },
  { name: '1280-laptop', width: 1280, height: 720, mobile: false },
  { name: '1440-desktop', width: 1440, height: 900, mobile: false },
  { name: '1920-fullhd', width: 1920, height: 1080, mobile: false },
];

const MIN_FONT_PX = 12;
const MIN_TARGET_PX = 24;
const MIN_PNG_BYTES = 10 * 1024;
const LOAD_TIMEOUT_MS = 30000;
const SETTLE_MS = 1200;

function usage() {
  return [
    'Usage: node tests/wcag/viewport-audit.mjs --base-url=<url> [options]',
    '  --base-url=<url>   origin under audit, e.g. http://127.0.0.1:8901',
    '  --cdp=<url>        attach to a running Chrome (http://host:9222 or ws://...)',
    '  --out=<dir>        evidence directory (default: ./viewport-evidence)',
    '  --path=<p>         page path to audit (default: /)',
    '  --json             print the summary as JSON on stdout',
  ].join('\n');
}

function parseArgs(argv) {
  const opts = { out: 'viewport-evidence', path: '/', json: false };
  for (const arg of argv) {
    if (arg === '--help' || arg === '-h') opts.help = true;
    else if (arg === '--json') opts.json = true;
    else if (arg.startsWith('--base-url=')) opts.base = arg.slice('--base-url='.length);
    else if (arg.startsWith('--cdp=')) opts.cdp = arg.slice('--cdp='.length);
    else if (arg.startsWith('--out=')) opts.out = arg.slice('--out='.length);
    else if (arg.startsWith('--path=')) opts.path = arg.slice('--path='.length);
    else {
      process.stderr.write(`Unknown argument: ${arg}\n\n${usage()}\n`);
      process.exit(2);
    }
  }
  return opts;
}

/** Resolve an http:// CDP endpoint to the browser's ws:// URL. */
async function resolveEndpoint(target) {
  if (target.startsWith('ws://') || target.startsWith('wss://')) return target;
  const base = target.replace(/\/$/, '');
  const res = await fetch(`${base}/json/version`);
  if (!res.ok) throw new Error(`CDP endpoint answered ${res.status}`);
  const body = await res.json();
  if (!body.webSocketDebuggerUrl) throw new Error('CDP endpoint did not advertise a webSocketDebuggerUrl');
  return body.webSocketDebuggerUrl;
}

const CHROME_CANDIDATES = [process.env.CHROME_PATH, 'google-chrome', 'chromium', 'chromium-browser', 'chrome'].filter(Boolean);

function findChrome() {
  const dirs = (process.env.PATH || '').split(':').filter(Boolean);
  for (const bin of CHROME_CANDIDATES) {
    if (bin.includes('/')) { if (existsSync(bin)) return bin; continue; }
    for (const dir of dirs) {
      const full = join(dir, bin);
      if (existsSync(full)) return full;
    }
  }
  return null;
}

async function launchChrome() {
  const binary = findChrome();
  if (!binary) return { ok: false, reason: 'No Chromium on PATH and no --cdp given.' };
  const profile = mkdtempSync(join(tmpdir(), 'bamero-vp-'));
  const child = spawn(binary, [
    '--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`,
    '--no-first-run', '--no-default-browser-check', '--disable-gpu',
    '--disable-dev-shm-usage', '--no-sandbox', 'about:blank',
  ], { stdio: ['ignore', 'ignore', 'pipe'] });
  const portFile = join(profile, 'DevToolsActivePort');
  const deadline = Date.now() + 20000;
  while (Date.now() < deadline) {
    if (existsSync(portFile)) {
      const lines = readFileSync(portFile, 'utf8').split('\n');
      const port = parseInt(lines[0], 10);
      const path = (lines[1] || '').trim();
      if (port > 0 && path) return { ok: true, endpoint: `ws://127.0.0.1:${port}${path}`, child, profile };
    }
    if (child.exitCode !== null) break;
    await new Promise((r) => setTimeout(r, 200));
  }
  child.kill('SIGKILL');
  rmSync(profile, { recursive: true, force: true });
  return { ok: false, reason: 'Chromium did not publish a DevTools endpoint within 20s.' };
}

class Cdp {
  constructor(ws) {
    this.ws = ws;
    this.id = 0;
    this.pending = new Map();
    this.events = [];
    ws.addEventListener('message', (ev) => {
      let msg;
      try { msg = JSON.parse(ev.data); } catch { return; }
      if (msg.id !== undefined && this.pending.has(msg.id)) {
        const { resolve, reject } = this.pending.get(msg.id);
        this.pending.delete(msg.id);
        if (msg.error) reject(new Error(`${msg.error.code} ${msg.error.message}`));
        else resolve(msg.result);
      } else if (msg.method) {
        this.events.push(msg);
      }
    });
  }

  static connect(url, timeoutMs = 15000) {
    return new Promise((resolve, reject) => {
      const ws = new WebSocket(url);
      const timer = setTimeout(() => { try { ws.close(); } catch { /* */ } reject(new Error('Could not connect to CDP within ' + timeoutMs + 'ms')); }, timeoutMs);
      ws.addEventListener('open', () => { clearTimeout(timer); resolve(new Cdp(ws)); });
      ws.addEventListener('error', () => { clearTimeout(timer); reject(new Error('CDP connection error')); });
    });
  }

  send(method, params = {}, sessionId) {
    const id = ++this.id;
    return new Promise((resolve, reject) => {
      this.pending.set(id, { resolve, reject });
      const payload = { id, method, params };
      if (sessionId !== undefined) payload.sessionId = sessionId;
      this.ws.send(JSON.stringify(payload));
    });
  }

  close() { try { this.ws.close(); } catch { /* */ } }
}

const METRICS_EXPR = `(() => {
  const out = {};
  out.title = document.title;
  out.readyState = document.readyState;
  out.dir = getComputedStyle(document.body).direction;
  out.innerW = window.innerWidth;
  out.scrollW = document.documentElement.scrollWidth;
  out.docH = document.documentElement.scrollHeight;
  out.htmlFontPx = parseFloat(getComputedStyle(document.documentElement).fontSize);

  const header = document.querySelector('.bamero-header-inner');
  out.headerH = header ? Math.round(header.getBoundingClientRect().height) : null;

  let min = { px: Infinity, sel: '' };
  document.querySelectorAll('body *').forEach((el) => {
    const r = el.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) return;
    const cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || cs.display === 'none') return;
    const fs = parseFloat(cs.fontSize);
    if (fs > 0 && fs < min.px) {
      min = { px: fs, sel: (el.className && el.className.toString ? el.className.toString() : el.tagName).slice(0, 60) };
    }
  });
  out.minFontPx = Math.round(min.px * 100) / 100;
  out.minFontSel = min.sel;

  const small = [];
  const skip = document.getElementById('wp-skip-link') || document.querySelector('a[href^="#"]');
  const nodes = [...document.querySelectorAll('a, button, input, select, textarea, [role="button"]')];
  for (const el of nodes) {
    const r0 = el.getBoundingClientRect();
    if (r0.width === 0 && r0.height === 0) continue;
    const cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || cs.display === 'none' || +cs.opacity === 0) continue;
    if (el === skip || (skip && skip.contains(el))) { try { el.focus({ preventScroll: true }); } catch (e) {} }
    const r = el.getBoundingClientRect();
    if (r.height < ${MIN_TARGET_PX} || r.width < ${MIN_TARGET_PX}) {
      small.push({
        text: (el.textContent || el.getAttribute('aria-label') || el.tagName).trim().slice(0, 32),
        w: Math.round(r.width * 10) / 10,
        h: Math.round(r.height * 10) / 10,
        skip: !!(skip && (el === skip || skip.contains(el))),
      });
    }
    if (el === skip || (skip && skip.contains(el))) { try { el.blur(); } catch (e) {} }
  }
  out.targetsUnder24 = small.length;
  out.smallTargets = small.slice(0, 20);

  const navs = [...document.querySelectorAll('nav a, .wp-block-navigation-item a')].map((a) => a.textContent.trim()).filter(Boolean);
  out.navLabels = [...new Set(navs)].slice(0, 20);
  out.navLatinOnly = out.navLabels.length > 0 && !out.navLabels.some((t) => /[\\u0600-\\u06FF]/.test(t));

  return JSON.stringify(out);
})()`;

async function main() {
  const opts = parseArgs(process.argv.slice(2));
  if (opts.help) { process.stdout.write(usage() + '\n'); return 0; }
  if (!opts.base) { process.stderr.write('--base-url is required.\n\n' + usage() + '\n'); return 2; }

  let launched = null;
  let endpoint = opts.cdp;
  try {
    if (!endpoint) {
      const found = await launchChrome();
      if (!found.ok) { process.stderr.write(`viewport-audit: ${found.reason}\n`); return 2; }
      launched = found;
      endpoint = found.endpoint;
    }
    endpoint = await resolveEndpoint(endpoint);
  } catch (e) {
    process.stderr.write(`viewport-audit: ${e.message}\nNo pass is claimed: the run did not complete.\n`);
    if (launched) { launched.child.kill('SIGKILL'); rmSync(launched.profile, { recursive: true, force: true }); }
    return 2;
  }

  const outDir = opts.out;
  mkdirSync(outDir, { recursive: true });

  let cdp;
  try {
    cdp = await Cdp.connect(endpoint);
  } catch (e) {
    process.stderr.write(`viewport-audit: ${e.message}\nNo pass is claimed: the run did not complete.\n`);
    if (launched) { launched.child.kill('SIGKILL'); rmSync(launched.profile, { recursive: true, force: true }); }
    return 2;
  }

  const cleanup = () => {
    cdp.close();
    if (launched) { launched.child.kill('SIGKILL'); rmSync(launched.profile, { recursive: true, force: true }); }
  };

  const results = [];
  let incomplete = false;

  try {
    const { targetInfos } = await cdp.send('Target.getTargets');
    const blank = targetInfos.find((t) => t.type === 'page');
    if (!blank) throw new Error('browser reported no page target');
    const { sessionId } = await cdp.send('Target.attachToTarget', { targetId: blank.targetId, flatten: true });

    await cdp.send('Page.enable', {}, sessionId);
    await cdp.send('Runtime.enable', {}, sessionId);
    // A headless window is never activated, so :focus never matches and the
    // focused state of the skip link - the state SC 2.5.8 judges - would be
    // measured as 1x1 forever. Focus emulation makes the renderer treat the
    // document as focused, which is the state a real visitor's window is in.
    await cdp.send('Emulation.setFocusEmulationEnabled', { enabled: true }, sessionId);

    for (const vp of VIEWPORTS) {
      const row = {
        viewport: vp.name,
        width: vp.width,
        height: vp.height,
        loaded: false,
        checks: {},
        metrics: null,
        screenshot: null,
        reason: '',
      };

      try {
        await cdp.send('Emulation.setDeviceMetricsOverride', {
          width: vp.width,
          height: vp.height,
          deviceScaleFactor: vp.mobile ? 2 : 1,
          mobile: vp.mobile,
        }, sessionId);

        cdp.events.length = 0;
        const url = new URL(opts.path, opts.base).toString();
        await cdp.send('Page.navigate', { url }, sessionId);

        const deadline = Date.now() + LOAD_TIMEOUT_MS;
        let loaded = false;
        while (Date.now() < deadline) {
          if (cdp.events.some((e) => e.method === 'Page.loadEventFired')) { loaded = true; break; }
          await new Promise((r) => setTimeout(r, 150));
        }
        await new Promise((r) => setTimeout(r, SETTLE_MS));
        if (!loaded) {
          const state = await cdp.send('Runtime.evaluate', { expression: 'document.readyState', returnByValue: true }, sessionId)
            .then((r) => r.result?.value).catch(() => null);
          loaded = state === 'complete';
        }
        row.loaded = loaded;

        const evaluated = await cdp.send('Runtime.evaluate', { expression: METRICS_EXPR, returnByValue: true }, sessionId);
        if (evaluated.exceptionDetails) throw new Error(evaluated.exceptionDetails.exception?.description || 'metrics threw');
        row.metrics = JSON.parse(evaluated.result.value);

        const shot = await cdp.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }, sessionId)
          .catch(() => cdp.send('Page.captureScreenshot', { format: 'png' }, sessionId));
        const buf = Buffer.from(shot.data, 'base64');
        const pngPath = join(outDir, `${vp.name}.png`);
        writeFileSync(pngPath, buf);
        row.screenshot = { path: pngPath, bytes: buf.length, magic: buf.subarray(0, 4).toString('hex') };
      } catch (e) {
        row.reason = e.message;
      }

      const m = row.metrics;
      row.checks = {
        C1_loaded: !!row.loaded && !!(m && m.title),
        C2_no_hscroll: !!m && m.scrollW <= m.innerW + 1,
        C3_rtl: !!m && m.dir === 'rtl',
        C4_min_font: !!m && m.minFontPx >= MIN_FONT_PX,
        C5_targets_24: !!m && m.targetsUnder24 === 0,
        C6_screenshot: !!row.screenshot && row.screenshot.magic === '89504e47' && row.screenshot.bytes >= MIN_PNG_BYTES,
      };
      row.pass = Object.values(row.checks).every(Boolean);
      if (!row.pass) incomplete = incomplete || false;
      results.push(row);

      const failed = Object.entries(row.checks).filter(([, v]) => !v).map(([k]) => k);
      process.stderr.write(
        `${row.pass ? 'PASS' : 'FAIL'}  ${vp.name.padEnd(24)} ${vp.width}x${vp.height}` +
        (failed.length ? `  failed: ${failed.join(',')}` : '') +
        (row.reason ? `  (${row.reason})` : '') + '\n'
      );
    }
  } catch (e) {
    process.stderr.write(`viewport-audit: ${e.message}\nNo pass is claimed: the run did not complete.\n`);
    cleanup();
    return 2;
  }

  const summary = {
    base: opts.base,
    path: opts.path,
    criteria: {
      C1_loaded: 'readyState complete and non-empty title',
      C2_no_hscroll: 'scrollWidth <= innerWidth + 1',
      C3_rtl: 'body direction is rtl',
      C4_min_font: `smallest rendered font >= ${MIN_FONT_PX}px`,
      C5_targets_24: `every visible target >= ${MIN_TARGET_PX}x${MIN_TARGET_PX} (skip link focused first)`,
      C6_screenshot: `PNG magic ok and >= ${MIN_PNG_BYTES} bytes`,
    },
    viewportsTotal: results.length,
    viewportsPassed: results.filter((r) => r.pass).length,
    allPassed: results.length === VIEWPORTS.length && results.every((r) => r.pass),
    results,
  };

  writeFileSync(join(outDir, 'summary.json'), JSON.stringify(summary, null, 2) + '\n');

  if (opts.json) process.stdout.write(JSON.stringify(summary, null, 2) + '\n');
  else {
    process.stdout.write(`\n${summary.viewportsPassed}/${summary.viewportsTotal} viewports passed all criteria\n`);
    process.stdout.write(summary.allPassed ? 'RESULT: PASS\n' : 'RESULT: FAIL\n');
  }

  cleanup();
  return summary.allPassed ? 0 : 1;
}

main().then(
  (code) => process.exit(code),
  (e) => { process.stderr.write(`viewport-audit: ${e && e.stack ? e.stack : e}\n`); process.exit(2); }
);
