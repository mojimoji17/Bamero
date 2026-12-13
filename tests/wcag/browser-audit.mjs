#!/usr/bin/env node
/**
 * WCAG 2.2 storefront contrast audit over the Chrome DevTools Protocol.
 *
 * Run:
 *   node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901
 *   node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901 \
 *        --pages=tests/wcag/pages.t040.json --json
 *   node tests/wcag/browser-audit.mjs --cdp=ws://127.0.0.1:9222/devtools/browser/<id> ...
 *
 * Exit codes - none of them is 0 unless every requested page was really
 * loaded and really measured:
 *   0  every requested page loaded and measured, no threshold breached
 *   1  every requested page loaded and measured, >=1 threshold breached
 *   2  measurement did not complete: no browser, a page failed to load, the
 *      probe threw, or a requested page produced nothing to measure
 *
 * Why this file exists: docs/TEST-EVIDENCE.md T-040 audited six pages by
 * injecting a probe through a chat-driven browser tool. That probe worked,
 * but it lived in the conversation rather than in the repository, so nobody
 * could re-run it. This is the same probe with a driver that reports, per
 * page, whether the page loaded and whether anything was measured - because
 * a six-page audit that silently measured two pages and printed PASS is the
 * same false green bin/check-coverage-floor.php refuses to print.
 *
 * Dependencies: none beyond Node >= 22 (global WebSocket) and a Chromium
 * binary. No npm install, no puppeteer, no playwright.
 *
 * ---------------------------------------------------------------------
 * Prerequisites  Node >= 22 (the global WebSocket the CDP client uses), plus
 *                either a Chromium-family binary on PATH / CHROME_PATH, or a
 *                browser already listening for DevTools passed with --cdp.
 * Dependencies   none: node: builtins plus ./probe.js inside this repository.
 *                No package.json, no npm install, no vendored library.
 * Path           page list default = tests/wcag/pages.t040.json, resolved
 *                relative to this file; pass --pages to use another.
 * Input          --base-url (required) origin under audit; --pages (optional)
 *                JSON list of {name, path}; --cdp / --viewport / --json /
 *                --keep-profile optional.
 * Output         per-page MEASURED / NOT MEASURED table plus a violation list
 *                on stdout, or JSON with --json. Exit 0 only when every
 *                requested page loaded AND produced something to measure AND
 *                nothing breached a threshold.
 * Re-run         node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901
 *                node tests/wcag/browser-audit.mjs --help
 *                php vendor/bin/phpunit --filter WcagBrowserProbeTest
 * ---------------------------------------------------------------------
 *
 * @package Bamero
 */

import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { probeImpl } from './probe.js';

const HERE = dirname(fileURLToPath(import.meta.url));
const REPO = resolve(HERE, '..', '..');
const DEFAULT_PAGES = join(HERE, 'pages.t040.json');

// WCAG 2.2 thresholds. Constants, not literals: a caller that can pass its
// own threshold is a caller that can pass a weaker one.
const AA_NORMAL_TEXT = 4.5;
const AA_LARGE_TEXT = 3.0;
const AA_NON_TEXT = 3.0;

// Large text per SC 1.4.3: >=24px, or >=18.66px at weight >=700.
const LARGE_SIZE_PX = 24;
const LARGE_BOLD_PX = 18.66;

// A page is "loaded" only after this many ms of quiet after the load event.
const LOAD_SETTLE_MS = 1200;
const NAV_TIMEOUT_MS = 30000;

// ---------------------------------------------------------------------------
// argument parsing
// ---------------------------------------------------------------------------

function usage() {
  return [
    'Usage: node tests/wcag/browser-audit.mjs --base-url=<url> [options]',
    '',
    '  --base-url=<url>     origin under audit, e.g. http://127.0.0.1:8901',
    '  --pages=<file>       JSON page list (default: tests/wcag/pages.t040.json)',
    '  --cdp=<url>          connect to an already-running Chrome instead of',
    '                       launching one; http:// and ws:// endpoints both work',
    '  --viewport=<WxH>     override the page list viewport, e.g. 1280x900',
    '  --json               machine-readable output on stdout',
    '  --keep-profile       do not delete the temporary browser profile',
    '',
    'Exit: 0 all pages measured and clean, 1 all measured with violations,',
    '      2 measurement incomplete (never reported as a pass).',
  ].join('\n');
}

function parseArgs(argv) {
  const opts = {
    base: null,
    pages: DEFAULT_PAGES,
    cdp: null,
    viewport: null,
    json: false,
    keepProfile: false,
  };

  for (const arg of argv) {
    if (arg === '--help' || arg === '-h') {
      opts.help = true;
    } else if (arg === '--json') {
      opts.json = true;
    } else if (arg === '--keep-profile') {
      opts.keepProfile = true;
    } else if (arg.startsWith('--base-url=')) {
      opts.base = arg.slice('--base-url='.length);
    } else if (arg.startsWith('--pages=')) {
      opts.pages = arg.slice('--pages='.length);
    } else if (arg.startsWith('--cdp=')) {
      opts.cdp = arg.slice('--cdp='.length);
    } else if (arg.startsWith('--viewport=')) {
      const m = arg.slice('--viewport='.length).match(/^(\d+)x(\d+)$/);
      if (!m) throw new Error(`--viewport must look like 1280x900, got "${arg}"`);
      opts.viewport = { width: +m[1], height: +m[2], mobile: false };
    } else {
      throw new Error(`Unknown argument: ${arg}`);
    }
  }

  return opts;
}

function loadPages(file) {
  let raw;
  try {
    raw = readFileSync(file, 'utf8');
  } catch (e) {
    throw new Error(`Cannot read page list ${file}: ${e.message}`);
  }
  let data;
  try {
    data = JSON.parse(raw);
  } catch (e) {
    throw new Error(`Page list ${file} is not valid JSON: ${e.message}`);
  }
  if (!data || !Array.isArray(data.pages) || data.pages.length === 0) {
    throw new Error(`Page list ${file} declares no pages. Refusing to audit nothing.`);
  }
  for (const p of data.pages) {
    if (!p || typeof p.name !== 'string' || typeof p.path !== 'string') {
      throw new Error(`Every page in ${file} needs a "name" and a "path".`);
    }
  }
  return data;
}

// ---------------------------------------------------------------------------
// browser acquisition
// ---------------------------------------------------------------------------

const CHROME_CANDIDATES = [
  process.env.CHROME_PATH,
  'google-chrome',
  'google-chrome-stable',
  'chromium',
  'chromium-browser',
  'chrome',
  'microsoft-edge',
  'brave-browser',
].filter(Boolean);

function findOnPath(binary) {
  const dirs = (process.env.PATH || '').split(':').filter(Boolean);
  for (const dir of dirs) {
    const full = join(dir, binary);
    try {
      if (existsSync(full)) return full;
    } catch {
      /* unreadable PATH entry - keep looking */
    }
  }
  return null;
}

function findChrome() {
  for (const c of CHROME_CANDIDATES) {
    if (c.includes('/')) {
      if (existsSync(c)) return c;
    } else {
      const hit = findOnPath(c);
      if (hit) return hit;
    }
  }
  return null;
}

/**
 * Resolve a CDP browser endpoint to a ws:// URL.
 * Accepts ws:// directly, or http://localhost:9222 which is answered with
 * /json/version. Any token in the URL is stripped before it is printed.
 */
async function resolveEndpoint(target) {
  if (target.startsWith('ws://') || target.startsWith('wss://')) return target;
  const base = target.replace(/\/$/, '');
  const res = await fetch(`${base}/json/version`);
  if (!res.ok) throw new Error(`CDP endpoint ${mask(target)} answered ${res.status}`);
  const body = await res.json();
  if (!body.webSocketDebuggerUrl) {
    throw new Error(`CDP endpoint ${mask(target)} did not advertise a webSocketDebuggerUrl`);
  }
  return body.webSocketDebuggerUrl;
}

/** Strip credentials and query strings so nothing sensitive is printed. */
function mask(url) {
  try {
    const u = new URL(url);
    return `${u.protocol}//${u.host}${u.pathname}`;
  } catch {
    return String(url).split('?')[0];
  }
}

async function launchChrome() {
  const binary = findChrome();
  if (!binary) {
    return {
      ok: false,
      reason:
        'No Chromium binary found (looked for CHROME_PATH, google-chrome, chromium, ' +
        'chromium-browser, chrome, microsoft-edge, brave-browser on PATH). ' +
        'Set CHROME_PATH, or pass --cdp=<url> to attach to a running browser.',
    };
  }

  const profile = mkdtempSync(join(tmpdir(), 'bamero-wcag-'));
  const child = spawn(
    binary,
    [
      '--headless=new',
      `--remote-debugging-port=0`,
      `--user-data-dir=${profile}`,
      '--no-first-run',
      '--no-default-browser-check',
      '--disable-gpu',
      '--disable-dev-shm-usage',
      '--no-sandbox',
      'about:blank',
    ],
    { stdio: ['ignore', 'ignore', 'pipe'] }
  );

  let stderr = '';
  child.stderr.on('data', (d) => {
    stderr += d.toString();
  });

  const portFile = join(profile, 'DevToolsActivePort');
  const deadline = Date.now() + 20000;
  while (Date.now() < deadline) {
    if (existsSync(portFile)) {
      const lines = readFileSync(portFile, 'utf8').split('\n');
      const port = parseInt(lines[0], 10);
      const path = (lines[1] || '').trim();
      if (port > 0 && path) {
        return {
          ok: true,
          endpoint: `ws://127.0.0.1:${port}${path}`,
          child,
          profile,
          binary,
        };
      }
    }
    if (child.exitCode !== null) break;
    await new Promise((r) => setTimeout(r, 200));
  }

  child.kill('SIGKILL');
  rmSync(profile, { recursive: true, force: true });
  return {
    ok: false,
    reason: `Chromium did not publish a DevTools endpoint within 20s (${binary}). ${
      stderr.split('\n').filter(Boolean).slice(-3).join(' | ') || 'no stderr'
    }`,
  };
}

// ---------------------------------------------------------------------------
// CDP session
// ---------------------------------------------------------------------------

class Cdp {
  constructor(ws) {
    this.ws = ws;
    this.id = 0;
    this.pending = new Map();
    this.events = [];
    ws.addEventListener('message', (ev) => {
      let msg;
      try {
        msg = JSON.parse(ev.data);
      } catch {
        return;
      }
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
    return new Promise((resolvePromise, reject) => {
      const ws = new WebSocket(url);
      const timer = setTimeout(() => {
        try {
          ws.close();
        } catch {
          /* already closed */
        }
        reject(new Error(`Could not connect to CDP at ${mask(url)} within ${timeoutMs}ms`));
      }, timeoutMs);

      ws.addEventListener('open', () => {
        clearTimeout(timer);
        resolvePromise(new Cdp(ws));
      });
      ws.addEventListener('error', () => {
        clearTimeout(timer);
        reject(new Error(`CDP connection error at ${mask(url)}`));
      });
    });
  }

  /**
   * sessionId is the flat-session id from Target.attachToTarget. Page and
   * Runtime domains do not exist on the browser target, so a command sent
   * without it comes back as -32601 "'Page.enable' wasn't found" and the
   * audit measures nothing. It must ride at the top level of the message,
   * not inside params.
   */
  send(method, params = {}, sessionId) {
    const id = ++this.id;
    return new Promise((resolvePromise, reject) => {
      this.pending.set(id, { resolve: resolvePromise, reject });
      const payload = { id, method, params };
      if (sessionId !== undefined) payload.sessionId = sessionId;
      this.ws.send(JSON.stringify(payload));
    });
  }

  close() {
    try {
      this.ws.close();
    } catch {
      /* already closed */
    }
  }
}

// ---------------------------------------------------------------------------
// page audit
// ---------------------------------------------------------------------------

function sleep(ms) {
  return new Promise((r) => setTimeout(r, ms));
}

/**
 * Navigate one page and run the probe.
 *
 * Returns { status } where status is one of:
 *   'measured'   page loaded AND the probe returned controls or text
 *   'empty'      page loaded but produced nothing to measure
 *   'not-loaded' navigation failed or errored
 *   'probe-failed' the probe threw
 *
 * Only 'measured' may contribute to a pass; the others are recorded with
 * their reason so the summary can name them.
 */
async function auditPage(cdp, sessionId, url, name, settleMs) {
  const result = { name, url, status: 'not-loaded', reason: '', measurement: null };

  let loaded = false;
  try {
    await cdp.send('Page.navigate', { url }, sessionId);
    const deadline = Date.now() + NAV_TIMEOUT_MS;
    while (Date.now() < deadline) {
      if (cdp.events.some((e) => e.method === 'Page.loadEventFired')) {
        loaded = true;
        break;
      }
      await sleep(150);
    }
    // Give the page time to finish hydration and lazy layout before reading.
    await sleep(settleMs);

    if (!loaded) {
      // A load event can be missed if the listener attached late; fall back
      // to "the document has a body and a readyState of complete".
      const state = await evaluate(
        cdp,
        sessionId,
        'document.readyState'
      ).catch(() => null);
      loaded = state === 'complete';
    }

    if (!loaded) {
      result.reason = `no load event and readyState !== "complete" within ${NAV_TIMEOUT_MS}ms`;
      return result;
    }

    const raw = await evaluate(cdp, sessionId, `(${probeImpl.toString()})()`);
    if (!raw || typeof raw !== 'object') {
      result.status = 'probe-failed';
      result.reason = 'probe returned a non-object';
      return result;
    }

    const measured = (raw.controls?.length || 0) + (raw.text?.length || 0);
    if (measured === 0) {
      result.status = 'empty';
      result.reason = 'page loaded but the probe found no visible controls or text';
      return result;
    }

    result.status = 'measured';
    result.measurement = raw;
    return result;
  } catch (e) {
    result.status = loaded ? 'probe-failed' : 'not-loaded';
    result.reason = e.message;
    return result;
  }
}

async function evaluate(cdp, sessionId, expression) {
  // The session id routes the command to the page's execution context; it is
  // not a contextId, and passing it as one makes Runtime.evaluate report
  // "Cannot find context with specified id".
  const res = await cdp.send(
    'Runtime.evaluate',
    {
      expression,
      returnByValue: true,
      awaitPromise: true,
    },
    sessionId
  );
  if (res.exceptionDetails) {
    throw new Error(
      res.exceptionDetails.exception?.description ||
        res.exceptionDetails.text ||
        'probe threw'
    );
  }
  return res.result?.value;
}

// ---------------------------------------------------------------------------
// verdict
// ---------------------------------------------------------------------------

function summarise(results, pages) {
  const measured = results.filter((r) => r.status === 'measured');
  const incomplete = results.filter((r) => r.status !== 'measured');

  const violations = [];
  for (const r of measured) {
    for (const c of r.measurement.controls || []) {
      if (c.boundary && !c.boundary.pass) {
        violations.push({
          kind: 'non-text (1.4.11)',
          page: r.name,
          selector: c.selector,
          detail: `${c.boundary.color} on ${c.bg} = ${c.boundary.ratio}:1, need 3.0`,
          ratio: c.boundary.ratio,
        });
      }
    }
    for (const t of r.measurement.text || []) {
      if (!t.pass) {
        violations.push({
          kind: t.large ? 'large text (1.4.3)' : 'normal text (1.4.3)',
          page: r.name,
          selector: t.selector,
          detail: `${t.fg} on ${t.bg} = ${t.ratio}:1, need ${t.required} (${t.sample})`,
          ratio: t.ratio,
        });
      }
    }
  }

  // Exit 2 whenever the run did not measure everything that was asked for.
  // "0 violations" over a partial run is the false green this tool exists
  // to make impossible.
  let code;
  if (incomplete.length > 0) {
    code = 2;
  } else if (violations.length > 0) {
    code = 1;
  } else {
    code = 0;
  }

  return {
    code,
    requested: pages.length,
    measured: measured.length,
    incomplete: incomplete.map((r) => ({ name: r.name, url: r.url, status: r.status, reason: r.reason })),
    violations,
    totalControls: measured.reduce((n, r) => n + (r.measurement.controlCount || 0), 0),
    totalText: measured.reduce((n, r) => n + (r.measurement.textCount || 0), 0),
    perPage: results.map((r) => ({
      name: r.name,
      url: r.url,
      status: r.status,
      controls: r.measurement?.controlCount ?? null,
      text: r.measurement?.textCount ?? null,
      reason: r.reason,
    })),
  };
}

function printHuman(summary, opts) {
  const line = (s = '') => process.stdout.write(s + '\n');

  line('=== WCAG 2.2 storefront contrast audit ===');
  line(`base       ${opts.base}`);
  line(`pages file ${opts.pages}`);
  line('');

  line('--- page coverage (a page counts only when status = measured) ---');
  for (const p of summary.perPage) {
    const mark = p.status === 'measured' ? 'MEASURED ' : 'NOT MEASURED';
    const counts =
      p.status === 'measured' ? `controls=${p.controls} text=${p.text}` : `reason: ${p.reason}`;
    line(`  ${mark}  ${p.name.padEnd(10)} ${counts}`);
  }
  line('');

  if (summary.incomplete.length > 0) {
    line(`--- INCOMPLETE: ${summary.incomplete.length} of ${summary.requested} page(s) were not measured ---`);
    for (const p of summary.incomplete) {
      line(`  ${p.name}: ${p.status} - ${p.reason}`);
    }
    line('  Not counting these as passes. Re-run once every page measures.');
    line('');
  }

  line('--- measured totals ---');
  line(`  pages measured     ${summary.measured}/${summary.requested}`);
  line(`  controls measured  ${summary.totalControls}`);
  line(`  text nodes         ${summary.totalText}`);
  line('');

  if (summary.violations.length > 0) {
    line(`--- ${summary.violations.length} threshold violation(s) ---`);
    for (const v of summary.violations) {
      line(`  [${v.kind}] ${v.page} :: ${v.selector}`);
      line(`      ${v.detail}`);
    }
    line('');
  }

  const verdict =
    summary.code === 0
      ? 'RESULT: every requested page measured, no threshold breached.'
      : summary.code === 1
        ? `RESULT: every requested page measured, ${summary.violations.length} breach(es).`
        : `RESULT: INCOMPLETE - ${summary.incomplete.length} page(s) unmeasured; no pass claimed.`;
  line(verdict);
}

// ---------------------------------------------------------------------------
// main
// ---------------------------------------------------------------------------

async function main(argv) {
  let opts;
  try {
    opts = parseArgs(argv);
  } catch (e) {
    process.stderr.write(e.message + '\n\n' + usage() + '\n');
    return 2;
  }

  if (opts.help) {
    process.stdout.write(usage() + '\n');
    return 0;
  }

  if (!opts.base) {
    process.stderr.write('--base-url is required.\n\n' + usage() + '\n');
    return 2;
  }

  let pagesFile;
  let pageData;
  try {
    pagesFile = opts.pages === DEFAULT_PAGES ? DEFAULT_PAGES : resolve(opts.pages);
    pageData = loadPages(pagesFile);
  } catch (e) {
    process.stderr.write('wcag-browser-audit: ' + e.message + '\n');
    return 2;
  }

  const viewport = opts.viewport || pageData.viewport || { width: 411, height: 690, mobile: true };

  // --- acquire a browser --------------------------------------------------
  let endpoint = opts.cdp;
  let launched = null;

  if (endpoint) {
    try {
      endpoint = await resolveEndpoint(endpoint);
    } catch (e) {
      process.stderr.write('wcag-browser-audit: ' + e.message + '\n');
      return 2;
    }
  } else {
    const found = await launchChrome();
    if (!found.ok) {
      process.stderr.write('wcag-browser-audit: cannot measure - ' + found.reason + '\n');
      process.stderr.write('No pass is claimed: zero pages were measured.\n');
      return 2;
    }
    launched = found;
    endpoint = found.endpoint;
  }

  let cdp;
  try {
    cdp = await Cdp.connect(endpoint);
  } catch (e) {
    process.stderr.write('wcag-browser-audit: ' + e.message + '\n');
    if (launched) {
      launched.child.kill('SIGKILL');
      if (!opts.keepProfile) rmSync(launched.profile, { recursive: true, force: true });
    }
    return 2;
  }

  const cleanup = () => {
    cdp.close();
    if (launched) {
      launched.child.kill('SIGKILL');
      if (!opts.keepProfile) rmSync(launched.profile, { recursive: true, force: true });
    }
  };

  let summary;
  try {
    const { targetInfos } = await cdp.send('Target.getTargets');
    const blank = targetInfos.find((t) => t.type === 'page');
    if (!blank) throw new Error('browser reported no page target');

    const { sessionId } = await cdp.send('Target.attachToTarget', {
      targetId: blank.targetId,
      flatten: true,
    });

    await cdp.send('Page.enable', {}, sessionId);
    await cdp.send('Runtime.enable', {}, sessionId);
    await cdp.send('Emulation.setDeviceMetricsOverride', {
      width: viewport.width,
      height: viewport.height,
      deviceScaleFactor: viewport.mobile ? 2 : 1,
      mobile: !!viewport.mobile,
    }, sessionId);

    // Detach any stale load events so a page cannot inherit its predecessor's.
    cdp.events.length = 0;

    const results = [];
    for (const p of pageData.pages) {
      const url = new URL(p.path, opts.base).toString();
      // A load event from the previous navigation must not satisfy this one.
      cdp.events.length = 0;
      results.push(await auditPage(cdp, sessionId, url, p.name, LOAD_SETTLE_MS));
    }

    summary = summarise(results, pageData.pages);
  } catch (e) {
    process.stderr.write('wcag-browser-audit: ' + e.message + '\n');
    process.stderr.write('No pass is claimed: the run did not complete.\n');
    cleanup();
    return 2;
  }

  cleanup();

  if (opts.json) {
    process.stdout.write(JSON.stringify({ ...summary, base: opts.base, pages: pagesFile }, null, 2) + '\n');
  } else {
    printHuman(summary, opts);
  }

  return summary.code;
}

const isMain =
  process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url);

if (isMain) {
  main(process.argv.slice(2))
    .then((code) => {
      process.exitCode = code;
    })
    .catch((e) => {
      process.stderr.write('wcag-browser-audit: unexpected failure: ' + (e.stack || e.message) + '\n');
      process.exitCode = 2;
    });
}
