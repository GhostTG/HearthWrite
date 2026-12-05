// @ts-check
const fs = require('fs');
const path = require('path');

/**
 * Room matrix: looks, tiers (§6.2), QA URLs, guest cookies, evidence, baselines.
 * Playwright loads this file as the summary reporter. Helpers hang off the export.
 */

const PACKS = ['ember', 'cinder', 'midnight', 'parchment'];
const TIMES = ['day', 'dusk', 'night'];

/** Dates, counts, ads, avatars. Empty matches are harmless. */
const DYNAMIC_MASKS = [
  'time',
  '.hw-home-update-time',
  '.hw-home-update-metrics',
  '.hw-global-nav__avatar-btn',
  '.hw-global-nav__avatar-guest',
  '.hw-global-nav__dropdown-avatar',
  '.hw-profile__avatar',
  '.hw-profile__avatar-wrap',
  '.hw-flair-avatar',
  '.hw-discussion-avatar',
  '[data-hw-ad-slot]',
  '.hw-ad',
  'ins.adsbygoogle',
];

const GUEST_COOKIE_NAMES = ['hw_ui_theme_guest', 'hw_ui_scheme_guest', 'hw_room_time'];
const OVERFLOW_WIDTHS = [360, 390];
const BLANK_WIDTHS = [360, 390, 1440];
const BOOT_WIDTHS = [360, 390, 1440];
const BASELINE_WIDTHS = [390, 1440];

/**
 * Ember is light only by day. Every other pack is dark (D1).
 * @param {string} pack
 * @param {string} time
 */
function schemeFor(pack, time) {
  return pack === 'ember' && time === 'day' ? 'light' : 'dark';
}

/** Non-scene looks. E-Dark is ember at dusk; dusk and night collapse on those pages. */
const LOOKS = [
  { id: 'E-Day', pack: 'ember', time: 'day' },
  { id: 'E-Dark', pack: 'ember', time: 'dusk' },
  { id: 'Cinder', pack: 'cinder', time: 'day' },
  { id: 'Midnight', pack: 'midnight', time: 'day' },
  { id: 'Parchment', pack: 'parchment', time: 'day' },
].map((look) => ({ ...look, scheme: schemeFor(look.pack, look.time) }));

const T3_LOOKS = LOOKS.filter((look) => ['E-Day', 'E-Dark', 'Midnight'].includes(look.id));

/** T1/T2 scene set, other than Home's full 12. */
const SCENE_CORE = [
  { pack: 'ember', time: 'day' },
  { pack: 'ember', time: 'dusk' },
  { pack: 'ember', time: 'night' },
  { pack: 'cinder', time: 'dusk' },
  { pack: 'midnight', time: 'night' },
  { pack: 'parchment', time: 'day' },
].map((look) => ({
  id: `${look.pack}-${look.time}`,
  ...look,
  scheme: schemeFor(look.pack, look.time),
}));

function sceneCombinations() {
  return PACKS.flatMap((pack) => TIMES.map((time) => ({
    id: `${pack}-${time}`,
    pack,
    time,
    scheme: schemeFor(pack, time),
  })));
}

/**
 * @param {{id: string, atmosphere: string}} route
 * @param {string} tier
 */
function combosFor(route, tier) {
  if (tier === 'T3') return T3_LOOKS;
  if (route.atmosphere !== 'scene') return LOOKS;
  if (tier === 'T1' && route.id === 'home') return sceneCombinations();
  return SCENE_CORE;
}

/**
 * @param {{id: string, hubWide?: boolean}} route
 * @param {string} tier
 */
function breakpointsFor(route, tier) {
  if (tier === 'T1') {
    return route.hubWide ? [390, 768, 1440, 1920, 2560] : [390, 768, 1440];
  }
  return [390, 1440];
}

/**
 * @param {string} routePath
 * @param {{room?: boolean | 'omit', pack?: string, time?: string, fx?: string}} opts
 */
function buildRoomUrl(routePath, opts) {
  const url = new URL(routePath, 'http://room.local');
  if (opts.room === false) url.searchParams.set('hw_room', '0');
  else if (opts.room !== 'omit') url.searchParams.set('hw_room', '1');
  if (opts.pack) url.searchParams.set('hw_theme', opts.pack);
  if (opts.time) url.searchParams.set('hw_room_time', opts.time);
  if (opts.fx) url.searchParams.set('hw_fx', opts.fx);
  return `${url.pathname}${url.search}`;
}

/**
 * @param {import('@playwright/test').TestInfo} testInfo
 */
function projectWidth(testInfo) {
  const viewport = testInfo.project.use && testInfo.project.use.viewport;
  return viewport && typeof viewport.width === 'number' ? viewport.width : 0;
}

/**
 * Hard failure when the emulated viewport did not apply.
 * @param {number} actual
 * @param {number} expected
 * @param {string} projectName
 */
function assertEmulatedWidth(actual, expected, projectName) {
  if (actual !== expected) {
    throw new Error(
      `Viewport assertion failed: project ${projectName} expected window.innerWidth ${expected} but the emulated size did not apply (innerWidth is ${actual}).`,
    );
  }
}

function baselineMode() {
  const event = process.env.npm_lifecycle_event || '';
  if (event === 'test:room:baseline' || event === 'test:room:baseline:capture') return event;
  const flag = process.env.HW_ROOM_BASELINE || '';
  if (flag === 'capture') return 'test:room:baseline:capture';
  if (flag === 'compare') return 'test:room:baseline';
  return '';
}

function sliceId() {
  const raw = process.env.HW_ROOM_SLICE || 'P0-13';
  return /^[A-Za-z0-9._-]{1,40}$/.test(raw) ? raw : 'P0-13';
}

function evidenceDir() {
  return path.resolve(__dirname, '..', '..', 'reports', 'room-evidence', sliceId());
}

function adminStoragePath() {
  const file = path.resolve(__dirname, '..', '.auth', 'admin.json');
  return fs.existsSync(file) ? file : '';
}

function requireBaselineSha() {
  const sha = process.env.HW_ROOM_BASE_SHA || '';
  if (!/^[A-Za-z0-9._-]{4,80}$/.test(sha)) {
    throw new Error('HW_ROOM_BASE_SHA must be set to the PR base commit (plan §6.6). Refusing to write baselines without it.');
  }
  return sha;
}

const ROOM_GATE_HINT = 'QA params need an admin storage state (npm run auth:admin) or the local constant HW_ROOM_QA_ANY_VISITOR. A guest ?hw_room=1 is ignored without that constant.';

/**
 * @param {import('@playwright/test').BrowserContext} context
 * @param {string} baseURL
 * @param {{pack: string, scheme: string, time: string}} look
 */
async function applyGuestCookies(context, baseURL, look) {
  const origin = new URL(baseURL).origin;
  await context.addCookies([
    { name: 'hw_ui_theme_guest', value: look.pack, url: origin },
    { name: 'hw_ui_scheme_guest', value: look.scheme, url: origin },
    { name: 'hw_room_time', value: look.time, url: origin },
  ]);
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function readStamps(page) {
  return page.evaluate(() => {
    const el = document.documentElement;
    const body = document.body;
    return {
      hwRoom: el.dataset.hwRoom || '',
      hwTheme: el.dataset.hwTheme || '',
      hwScheme: el.dataset.hwScheme || '',
      hwTime: el.dataset.hwTime || '',
      hwFx: el.dataset.hwFx || '',
      bodyRoom: !!(body && body.classList.contains('hw-room')),
    };
  });
}

/**
 * @param {import('@playwright/test').Expect} expect
 * @param {{hwRoom: string, hwTheme: string, hwScheme: string, hwTime: string, hwFx: string, bodyRoom: boolean}} stamps
 * @param {{atmosphere: string}} route
 * @param {{pack: string, time: string, scheme: string}} look
 */
function assertRoomOn(expect, stamps, route, look) {
  expect(stamps.hwRoom, `data-hw-room. ${ROOM_GATE_HINT}`).toBe('1');
  expect(stamps.bodyRoom, 'body.hw-room').toBe(true);
  expect(stamps.hwTheme, 'data-hw-theme').toBe(look.pack);
  expect(stamps.hwScheme, 'data-hw-scheme').toBe(look.scheme);
  expect(stamps.hwFx, 'data-hw-fx').toBe('off');
  if (route.atmosphere === 'scene') {
    expect(stamps.hwTime, 'data-hw-time').toBe(look.time);
  } else {
    expect(stamps.hwTime, 'non-scene pages omit data-hw-time').toBe('');
  }
}

/**
 * @param {import('@playwright/test').Expect} expect
 * @param {{hwRoom: string, hwTime: string, hwFx: string, bodyRoom: boolean}} stamps
 */
function assertRoomOff(expect, stamps) {
  expect(stamps.hwRoom, 'flag-off data-hw-room').toBe('');
  expect(stamps.bodyRoom, 'flag-off body.hw-room').toBe(false);
  expect(stamps.hwTime, 'flag-off data-hw-time').toBe('');
  expect(stamps.hwFx, 'flag-off data-hw-fx').toBe('');
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {import('@playwright/test').Expect} expect
 * @param {boolean} roomOn
 */
async function assertStylesheetOrder(page, expect, roomOn) {
  const ids = await page.evaluate(() => [...document.querySelectorAll('link[rel="stylesheet"]')].map((link) => link.id || ''));
  const norm = ids.map((id) => id.replace(/-css$/, ''));
  const controls = norm.indexOf('kchw-hw-controls');
  const room = norm.indexOf('kchw-hw-room-tokens');
  if (roomOn) {
    expect(controls, 'kchw-hw-controls').toBeGreaterThan(-1);
    expect(room, 'kchw-hw-room-tokens after kchw-hw-controls').toBeGreaterThan(controls);
  } else {
    expect(room, 'flag-off omits kchw-hw-room-tokens').toBe(-1);
  }
  return { controls, room, ok: true };
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {import('@playwright/test').TestInfo} testInfo
 */
async function assertViewport(page, testInfo) {
  const expected = projectWidth(testInfo);
  const actual = await page.evaluate(() => window.innerWidth);
  assertEmulatedWidth(actual, expected, testInfo.project.name);
  return { expected, actual };
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function overflowMetrics(page) {
  return page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
}

/**
 * @param {string} tag
 * @param {string} project
 * @param {string} routeId
 * @param {string} lookId
 */
function evidenceFile(tag, project, routeId, lookId) {
  const safe = (value) => String(value).replace(/^@/, '').replace(/[^A-Za-z0-9._-]+/g, '-');
  return path.join(safe(tag), project, routeId, `${lookId}.png`);
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} relativeFile
 */
async function saveEvidence(page, relativeFile) {
  const file = path.join(evidenceDir(), relativeFile);
  fs.mkdirSync(path.dirname(file), { recursive: true });
  await page.screenshot({ path: file, animations: 'disabled' });
  return relativeFile.split(path.sep).join('/');
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string[]} consoleErrors
 * @param {string[]} pageErrors
 */
function watchPage(page, consoleErrors, pageErrors) {
  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });
  page.on('pageerror', (err) => {
    pageErrors.push(err && err.message ? err.message : String(err));
  });
}

/**
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {Record<string, unknown>} record
 */
async function attachRun(testInfo, record) {
  try {
    await testInfo.attach('room-run', {
      body: Buffer.from(JSON.stringify(record)),
      contentType: 'application/json',
    });
  } catch (err) {
    // The assertion error is the one that should fail the test.
  }
}

/**
 * Flag-on visit: viewport, stamps, overflow at 360/390, boot script, evidence screenshot.
 * @param {import('@playwright/test').Page} page
 * @param {import('@playwright/test').BrowserContext} context
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {import('@playwright/test').Expect} expect
 * @param {{cfg: Record<string, unknown>, route: {id: string, path: string, atmosphere: string}, look: {id: string, pack: string, time: string, scheme: string}, tag: string, baseURL: string}} opts
 */
async function runLook(page, context, testInfo, expect, opts) {
  const routes = require('./room-routes');
  const consoleErrors = [];
  const pageErrors = [];
  /** @type {Record<string, unknown>} */
  const record = {
    tag: opts.tag,
    project: testInfo.project.name,
    routeId: opts.route.id,
    path: opts.route.path,
    look: opts.look.id,
    pack: opts.look.pack,
    time: opts.look.time,
    scheme: opts.look.scheme,
    room: true,
    pass: false,
  };
  watchPage(page, consoleErrors, pageErrors);
  try {
    const target = routes.absoluteUrl(opts.cfg, buildRoomUrl(opts.route.path, {
      room: true,
      pack: opts.look.pack,
      time: opts.look.time,
      fx: 'off',
    }));
    await applyGuestCookies(context, target, opts.look);
    const response = await page.goto(target, { waitUntil: 'domcontentloaded' });
    expect(response, 'response').toBeTruthy();
    expect(response ? response.status() : 0, `${opts.route.id} HTTP`).toBeLessThan(400);
    const early = await readStamps(page);
    await page.waitForLoadState('load');
    const late = await readStamps(page);
    expect(late, 'stamps stable from domcontentloaded to load').toEqual(early);
    const viewport = await assertViewport(page, testInfo);
    assertRoomOn(expect, late, opts.route, opts.look);
    /** @type {Record<string, unknown>} */
    let overflow = { checked: false };
    if (OVERFLOW_WIDTHS.includes(viewport.actual)) {
      const metrics = await overflowMetrics(page);
      expect(metrics.scrollWidth, 'scrollWidth <= innerWidth').toBeLessThanOrEqual(metrics.innerWidth);
      overflow = { checked: true, ...metrics, ok: metrics.scrollWidth <= metrics.innerWidth };
    }
    const stylesheetOrder = await assertStylesheetOrder(page, expect, true);
    const bootScript = await page.locator('#hw-room-boot').count();
    expect(bootScript, '#hw-room-boot').toBe(1);
    const ivoryPresent = (await page.locator('#hw-ivory-hub-canvas').count()) > 0;
    if (opts.look.scheme === 'dark') {
      expect(ivoryPresent, 'dark scheme removes #hw-ivory-hub-canvas').toBe(false);
    }
    expect(pageErrors, 'uncaught page errors').toEqual([]);
    const screenshot = await saveEvidence(page, evidenceFile(opts.tag, testInfo.project.name, opts.route.id, opts.look.id));
    const roomProbes = require('./room-probes');
    const measured = await roomProbes.collect(page, { scheme: opts.look.scheme });
    Object.assign(record, roomProbes.publicSummary(measured));
    roomProbes.assertPassing(measured);
    Object.assign(record, {
      viewport,
      stamps: { early, late },
      overflow,
      stylesheetOrder,
      bootScript: true,
      ivoryPresent,
      screenshot,
      pass: true,
    });
  } catch (err) {
    record.error = err && /** @type {Error} */ (err).message ? /** @type {Error} */ (err).message : String(err);
    throw err;
  } finally {
    record.consoleErrors = consoleErrors.slice(0, 20);
    record.pageErrors = pageErrors.slice(0, 10);
    await attachRun(testInfo, record);
  }
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {import('@playwright/test').BrowserContext} context
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {import('@playwright/test').Expect} expect
 * @param {{cfg: Record<string, unknown>, route: {id: string, path: string}, tag: string, baseURL: string}} opts
 */
async function runFlagOff(page, context, testInfo, expect, opts) {
  const routes = require('./room-routes');
  const consoleErrors = [];
  const pageErrors = [];
  /** @type {Record<string, unknown>} */
  const record = {
    tag: opts.tag,
    project: testInfo.project.name,
    routeId: opts.route.id,
    path: opts.route.path,
    look: 'flag-off',
    room: false,
    pass: false,
  };
  watchPage(page, consoleErrors, pageErrors);
  try {
    const target = routes.absoluteUrl(opts.cfg, buildRoomUrl(opts.route.path, { room: 'omit' }));
    await applyGuestCookies(context, target, { pack: 'ember', scheme: 'light', time: 'day' });
    const response = await page.goto(target, { waitUntil: 'domcontentloaded' });
    expect(response, 'response').toBeTruthy();
    expect(response ? response.status() : 0, `${opts.route.id} HTTP`).toBeLessThan(400);
    await page.waitForLoadState('load');
    const viewport = await assertViewport(page, testInfo);
    const stamps = await readStamps(page);
    assertRoomOff(expect, stamps);
    await assertStylesheetOrder(page, expect, false);
    expect(await page.locator('#hw-room-boot').count(), 'flag-off omits #hw-room-boot').toBe(0);
    expect(pageErrors, 'uncaught page errors').toEqual([]);
    /** @type {Record<string, unknown>} */
    let overflow = { checked: false };
    if (OVERFLOW_WIDTHS.includes(viewport.actual)) {
      const metrics = await overflowMetrics(page);
      expect(metrics.scrollWidth, 'scrollWidth <= innerWidth').toBeLessThanOrEqual(metrics.innerWidth);
      overflow = { checked: true, ...metrics, ok: true };
    }
    const screenshot = await saveEvidence(page, evidenceFile(opts.tag, testInfo.project.name, opts.route.id, 'flag-off'));
    Object.assign(record, { viewport, stamps: { late: stamps }, overflow, bootScript: false, screenshot, pass: true });
  } catch (err) {
    record.error = err && /** @type {Error} */ (err).message ? /** @type {Error} */ (err).message : String(err);
    throw err;
  } finally {
    record.consoleErrors = consoleErrors.slice(0, 20);
    record.pageErrors = pageErrors.slice(0, 10);
    await attachRun(testInfo, record);
  }
}

/**
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 */
function projectContextOptions(testInfo) {
  const use = testInfo.project.use || {};
  return {
    viewport: use.viewport,
    hasTouch: !!use.hasTouch,
    userAgent: use.userAgent,
  };
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} name
 * @param {import('@playwright/test').Expect} expect
 */
async function compareBaseline(page, name, expect) {
  requireBaselineSha();
  await page.evaluate(() => (document.fonts && document.fonts.ready) || Promise.resolve());
  const masks = DYNAMIC_MASKS.map((selector) => page.locator(selector));
  await expect(page).toHaveScreenshot(`${name}.png`, {
    maxDiffPixelRatio: 0.002,
    mask: masks,
    animations: 'disabled',
    caret: 'hide',
  });
}

/**
 * Guest, pack by cookie, no hw_room parameter.
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {import('@playwright/test').Expect} expect
 * @param {{cfg: Record<string, unknown>, route: {id: string, path: string}, look: {id: string, pack: string, scheme: string, time: string}}} opts
 */
async function runGuestBaseline(browser, testInfo, expect, opts) {
  const routes = require('./room-routes');
  const context = await browser.newContext({
    ...projectContextOptions(testInfo),
    storageState: { cookies: [], origins: [] },
  });
  const page = await context.newPage();
  try {
    const target = routes.absoluteUrl(opts.cfg, buildRoomUrl(opts.route.path, { room: 'omit' }));
    await applyGuestCookies(context, target, opts.look);
    const response = await page.goto(target, { waitUntil: 'load' });
    expect(response ? response.status() : 0, 'guest flag-off HTTP').toBeLessThan(400);
    await assertViewport(page, testInfo);
    assertRoomOff(expect, await readStamps(page));
    await compareBaseline(page, `guest-${opts.route.id}-${opts.look.id}`, expect);
  } finally {
    await context.close();
  }
}

/**
 * Admin storage state with ?hw_room=0.
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {import('@playwright/test').Expect} expect
 * @param {{cfg: Record<string, unknown>, route: {id: string, path: string}}} opts
 */
async function runAdminBaseline(browser, testInfo, expect, opts) {
  const routes = require('./room-routes');
  const storage = adminStoragePath();
  if (!storage) {
    throw new Error('Admin flag-off baselines need infra/browser/.auth/admin.json from npm run auth:admin.');
  }
  const context = await browser.newContext({
    ...projectContextOptions(testInfo),
    storageState: storage,
  });
  const page = await context.newPage();
  try {
    const target = routes.absoluteUrl(opts.cfg, buildRoomUrl(opts.route.path, { room: false }));
    const response = await page.goto(target, { waitUntil: 'load' });
    expect(response ? response.status() : 0, 'admin flag-off HTTP').toBeLessThan(400);
    await assertViewport(page, testInfo);
    assertRoomOff(expect, await readStamps(page));
    await compareBaseline(page, `admin-${opts.route.id}-off`, expect);
  } finally {
    await context.close();
  }
}

class RoomSummaryReporter {
  /**
   * @param {{sliceId?: string}} [options]
   */
  constructor(options) {
    const requested = options && options.sliceId ? options.sliceId : sliceId();
    this.slice = /^[A-Za-z0-9._-]{1,40}$/.test(requested) ? requested : 'P0-13';
    /** @type {Array<Record<string, unknown>>} */
    this.runs = [];
  }

  /**
   * @param {import('@playwright/test').TestCase} test
   * @param {import('@playwright/test').TestResult} result
   */
  onTestEnd(test, result) {
    for (const attachment of result.attachments || []) {
      if (attachment.name !== 'room-run' || !attachment.body) continue;
      try {
        this.runs.push(JSON.parse(attachment.body.toString('utf8')));
      } catch (err) {
        this.runs.push({ pass: false, error: 'unreadable room-run attachment', title: test.title });
      }
    }
  }

  onEnd() {
    const dir = path.resolve(__dirname, '..', '..', 'reports', 'room-evidence', this.slice);
    fs.mkdirSync(dir, { recursive: true });
    const passed = this.runs.filter((run) => run.pass).length;
    const failed = this.runs.length - passed;
    const summary = {
      sliceId: this.slice,
      generatedAt: new Date().toISOString(),
      baseURL: process.env.HW_BASE_URL || '',
      passed,
      failed,
      runs: this.runs,
    };
    const file = path.join(dir, 'summary.json');
    fs.writeFileSync(file, `${JSON.stringify(summary, null, 2)}\n`);
    console.log(`Room summary: ${file} (${passed} passed, ${failed} failed)`);
  }
}

function selfCheck() {
  const routes = require('./room-routes');
  const privacyUrl = buildRoomUrl('/privacy/', { room: true, pack: 'ember', time: 'day', fx: 'off' });
  if (privacyUrl !== '/privacy/?hw_room=1&hw_theme=ember&hw_room_time=day&hw_fx=off') {
    throw new Error(`URL builder: ${privacyUrl}`);
  }
  const kept = buildRoomUrl('/login/?action=lostpassword', { room: false });
  if (!kept.includes('action=lostpassword') || !kept.includes('hw_room=0')) {
    throw new Error(`query preserve: ${kept}`);
  }
  if (buildRoomUrl('/privacy/', { room: 'omit' }) !== '/privacy/') {
    throw new Error('omit room param');
  }
  if (LOOKS.length !== 5 || T3_LOOKS.length !== 3 || SCENE_CORE.length !== 6 || sceneCombinations().length !== 12) {
    throw new Error('look counts');
  }
  const cinder = LOOKS.find((look) => look.id === 'Cinder');
  const eDark = LOOKS.find((look) => look.id === 'E-Dark');
  if (!cinder || cinder.scheme !== 'dark' || cinder.pack !== 'cinder') throw new Error('cinder look');
  if (!eDark || eDark.time !== 'dusk' || eDark.scheme !== 'dark') throw new Error('E-Dark look');
  const home = { id: 'home', atmosphere: 'scene', hubWide: true };
  const library = { id: 'library', atmosphere: 'scene' };
  const privacy = { id: 'privacy', atmosphere: 'none' };
  if (combosFor(home, 'T1').length !== 12 || combosFor(library, 'T1').length !== 6) throw new Error('scene tiers');
  if (combosFor(privacy, 'T2').length !== 5 || combosFor(privacy, 'T3').map((look) => look.id).join() !== 'E-Day,E-Dark,Midnight') {
    throw new Error('non-scene tiers');
  }
  if (breakpointsFor(home, 'T1').join() !== '390,768,1440,1920,2560') throw new Error('home breakpoints');
  if (breakpointsFor(privacy, 'T3').join() !== '390,1440') throw new Error('T3 breakpoints');
  if (GUEST_COOKIE_NAMES.join() !== 'hw_ui_theme_guest,hw_ui_scheme_guest,hw_room_time') throw new Error('cookies');
  let loud = false;
  try {
    assertEmulatedWidth(1920, 390, 'room-390');
  } catch (err) {
    loud = /did not apply/.test(/** @type {Error} */ (err).message) && /innerWidth is 1920/.test(/** @type {Error} */ (err).message);
  }
  if (!loud) throw new Error('viewport mismatch did not fail loudly');
  const prevStory = process.env.HW_ROOM_STORY_ID;
  const prevChapter = process.env.HW_ROOM_CHAPTER_ID;
  const prevBase = process.env.HW_BASE_URL;
  delete process.env.HW_ROOM_STORY_ID;
  delete process.env.HW_ROOM_CHAPTER_ID;
  delete process.env.HW_BASE_URL;
  const inventory = routes.routeInventory({
    paths: { home: '/custom-home/', extra: '/extra/' },
    sample_story_id: 42,
    sample_chapter_id: 7,
  });
  const mergedHome = routes.byId(inventory, 'home');
  const extra = routes.byId(inventory, 'extra');
  const story = routes.byId(inventory, 'story');
  const privacyRoute = routes.byId(inventory, 'privacy');
  if (!mergedHome || mergedHome.path !== '/custom-home/' || mergedHome.atmosphere !== 'scene') throw new Error('home merge');
  if (!extra || extra.path !== '/extra/' || extra.atmosphere !== 'none') throw new Error('urls.local extra');
  if (!story || story.path !== '/?p=42' || story.atmosphere !== 'none') throw new Error('story id');
  if (!routes.byId(inventory, 'chapter') || routes.byId(inventory, 'chapter').path !== '/?p=7') throw new Error('chapter id');
  if (!privacyRoute || privacyRoute.path !== '/privacy/' || privacyRoute.atmosphere !== 'none') throw new Error('privacy');
  if (routes.runnable(inventory).some((route) => route.id === 'rankings')) throw new Error('rankings retired');
  const abs = routes.absoluteUrl({ base_url: 'http://localhost/WordPressWebsite' }, privacyUrl);
  if (abs !== 'http://localhost/WordPressWebsite/privacy/?hw_room=1&hw_theme=ember&hw_room_time=day&hw_fx=off') {
    throw new Error(`absolute: ${abs}`);
  }
  if (prevStory != null) process.env.HW_ROOM_STORY_ID = prevStory;
  if (prevChapter != null) process.env.HW_ROOM_CHAPTER_ID = prevChapter;
  if (prevBase != null) process.env.HW_BASE_URL = prevBase;
  console.log('room-matrix self-check ok');
}

module.exports = RoomSummaryReporter;
module.exports.LOOKS = LOOKS;
module.exports.T3_LOOKS = T3_LOOKS;
module.exports.SCENE_CORE = SCENE_CORE;
module.exports.DYNAMIC_MASKS = DYNAMIC_MASKS;
module.exports.GUEST_COOKIE_NAMES = GUEST_COOKIE_NAMES;
module.exports.OVERFLOW_WIDTHS = OVERFLOW_WIDTHS;
module.exports.BLANK_WIDTHS = BLANK_WIDTHS;
module.exports.BOOT_WIDTHS = BOOT_WIDTHS;
module.exports.BASELINE_WIDTHS = BASELINE_WIDTHS;
module.exports.schemeFor = schemeFor;
module.exports.sceneCombinations = sceneCombinations;
module.exports.combosFor = combosFor;
module.exports.breakpointsFor = breakpointsFor;
module.exports.buildRoomUrl = buildRoomUrl;
module.exports.projectWidth = projectWidth;
module.exports.assertEmulatedWidth = assertEmulatedWidth;
module.exports.baselineMode = baselineMode;
module.exports.adminStoragePath = adminStoragePath;
module.exports.evidenceDir = evidenceDir;
module.exports.applyGuestCookies = applyGuestCookies;
module.exports.runLook = runLook;
module.exports.runFlagOff = runFlagOff;
module.exports.runGuestBaseline = runGuestBaseline;
module.exports.runAdminBaseline = runAdminBaseline;
module.exports.selfCheck = selfCheck;

if (require.main === module) {
  selfCheck();
}
