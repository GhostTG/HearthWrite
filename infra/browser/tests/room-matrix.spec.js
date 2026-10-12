// @ts-check
const { test, expect } = require('@playwright/test');
const matrix = require('../helpers/room-matrix');
const routes = require('../helpers/room-routes');
const probes = require('../helpers/room-probes');

const cfg = routes.loadUrlsConfig();
const inventory = routes.routeInventory(cfg);
const privacy = routes.byId(inventory, 'privacy');
const home = routes.byId(inventory, 'home');
const story = routes.byId(inventory, 'story');
const adminState = matrix.adminStoragePath();

if (adminState) {
  test.use({ storageState: adminState });
}

/**
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {number[]} widths
 * @param {string} label
 */
function skipWidth(testInfo, widths, label) {
  const width = matrix.projectWidth(testInfo);
  test.skip(!widths.includes(width), `${label} uses ${widths.join('/')} (this project is ${width || 'unknown'})`);
}

test.describe('room projects', () => {
  test.beforeEach(({ }, testInfo) => {
    test.skip(!String(testInfo.project.name).startsWith('room-'), 'Room matrix runs in the room-* projects');
  });

  test.describe('@room-blank', () => {
    test.beforeEach(({ }, testInfo) => {
      skipWidth(testInfo, matrix.BLANK_WIDTHS, '@room-blank');
    });

    for (const look of matrix.LOOKS) {
      test(`/privacy/ ${look.id}`, async ({ page, context, baseURL }, testInfo) => {
        await matrix.runLook(page, context, testInfo, expect, {
          cfg,
          route: privacy,
          look,
          tag: '@room-blank',
          baseURL: baseURL || '',
        });
      });
    }

    test('/privacy/ flag off omits Room stamps', async ({ page, context, baseURL }, testInfo) => {
      await matrix.runFlagOff(page, context, testInfo, expect, {
        cfg,
        route: privacy,
        tag: '@room-blank',
        baseURL: baseURL || '',
      });
    });

    for (const look of matrix.LOOKS) {
      test(`/privacy/ guest flag-off baseline ${look.id}`, async ({ browser }, testInfo) => {
        test.skip(!matrix.baselineMode(), 'baseline scripts only');
        skipWidth(testInfo, matrix.BASELINE_WIDTHS, 'flag-off baseline');
        await matrix.runGuestBaseline(browser, testInfo, expect, {
          cfg,
          route: privacy,
          look,
          baseURL: testInfo.project.use.baseURL || '',
        });
      });
    }

    test('/privacy/ admin flag-off baseline', async ({ browser }, testInfo) => {
      test.skip(!matrix.baselineMode(), 'baseline scripts only');
      skipWidth(testInfo, matrix.BASELINE_WIDTHS, 'flag-off baseline');
      await matrix.runAdminBaseline(browser, testInfo, expect, { cfg, route: privacy });
    });
  });

  test.describe('@room-probes', () => {
    test.beforeEach(({ }, testInfo) => {
      skipWidth(testInfo, [390], '@room-probes');
    });

    test('low-contrast node fails the probe', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.lowContrast, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(message, 'probe must throw, not report-only').toMatch(/Room probe failed/);
      expect(message).toMatch(/text contrast/);
      expect(result.minTextContrast).toBeLessThan(4.5);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:low-contrast',
        look: 'low-contrast',
        room: false,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('readable fixture passes and records numbers', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.pass, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      probes.assertPassing(result);
      expect(result.probeScope).toBe('document');
      expect(result.axeSerious).toBe(0);
      expect(result.axeCritical).toBe(0);
      expect(result.minTextContrast).toBeGreaterThanOrEqual(4.5);
      expect(result.domNodes).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:pass',
        look: 'pass',
        room: false,
        pass: true,
        ...probes.publicSummary(result),
      });
    });

    test('unnamed button fails axe', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.axeSerious, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(message).toMatch(/axe serious|axe .*critical/);
      expect(result.axeSerious + result.axeCritical).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:axe',
        look: 'axe-serious',
        room: false,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('animation that ignores reduced motion fails', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.motion, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(message).toMatch(/reduced motion/);
      expect(result.runningAnimations).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:motion',
        look: 'motion',
        room: false,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('blur that ignores reduced transparency fails', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.blur, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(message).toMatch(/reduced transparency/);
      expect(result.reducedTransparencyBlurs).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:blur',
        look: 'blur',
        room: false,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('flag-on page with no Room surface ignores legacy chrome', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.legacyOutside, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      probes.assertPassing(result);
      expect(result.probeScope).toBe('empty');
      expect(result.reducedTransparencyBlurs).toBe(0);
      expect(result.runningAnimations).toBe(0);
      expect(result.axeSerious + result.axeCritical).toBe(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:legacy-outside',
        look: 'legacy-outside',
        room: true,
        pass: true,
        ...probes.publicSummary(result),
      });
    });

    test('legacy chrome beside a Room root is not gated', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.legacyBesideRoom, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      probes.assertPassing(result);
      expect(result.probeScope).toBe('room');
      expect(result.minTextContrast).toBeGreaterThanOrEqual(4.5);
      expect(result.minTextWhere || '').toMatch(/Readable Room/);
      expect(result.minTextWhere || '').not.toMatch(/Terms of Service/);
      expect(result.reducedTransparencyBlurs).toBe(0);
      expect(result.runningAnimations).toBe(0);
      expect(result.axeSerious + result.axeCritical).toBe(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:legacy-beside-room',
        look: 'legacy-beside-room',
        room: true,
        pass: true,
        ...probes.publicSummary(result),
      });
    });

    test('low contrast inside the Room root fails', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomLowContrast, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/text contrast/);
      expect(result.minTextContrast).toBeLessThan(4.5);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-low-contrast',
        look: 'room-low-contrast',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('unnamed button inside the Room root fails axe', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomAxe, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/axe serious|axe .*critical/);
      expect(result.axeSerious + result.axeCritical).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-axe',
        look: 'room-axe',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('blur inside the Room root fails reduced transparency', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomBlur, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/reduced transparency/);
      expect(result.reducedTransparencyBlurs).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-blur',
        look: 'room-blur',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('animation inside the Room root fails reduced motion', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomMotion, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/reduced motion/);
      expect(result.runningAnimations).toBeGreaterThan(0);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-motion',
        look: 'room-motion',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('missing focus ring inside the Room root fails', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomFocusMissing, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/focus ring missing/);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-focus',
        look: 'room-focus',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('Room-owned selector outside a root is still gated', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomOwnedFaint, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/text contrast/);
      expect(result.minTextWhere || '').toMatch(/Owned faint/);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-owned',
        look: 'room-owned',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });

    test('Room root with no measurable text fails', async ({ page }, testInfo) => {
      await page.setContent(probes.FIXTURES.roomNoText, { waitUntil: 'load' });
      const result = await probes.collect(page, { scheme: 'light' });
      let message = '';
      try {
        probes.assertPassing(result);
      } catch (err) {
        message = err && err.message ? err.message : String(err);
      }
      expect(result.probeScope).toBe('room');
      expect(message).toMatch(/no text sample/);
      await probes.attach(testInfo, {
        tag: '@room-probes',
        project: testInfo.project.name,
        routeId: 'probe-fixture',
        path: 'setContent:room-no-text',
        look: 'room-no-text',
        room: true,
        pass: true,
        expectedProbeFailure: true,
        probeError: message,
        ...probes.publicSummary(result),
      });
    });
  });

  test.describe('@room-boot', () => {
    test.beforeEach(({ }, testInfo) => {
      skipWidth(testInfo, matrix.BOOT_WIDTHS, '@room-boot');
    });

    for (const route of [home, privacy]) {
      for (const look of matrix.T3_LOOKS) {
        test(`${route.id} ${look.id}`, async ({ page, context, baseURL }, testInfo) => {
          await matrix.runLook(page, context, testInfo, expect, {
            cfg,
            route,
            look,
            tag: '@room-boot',
            baseURL: baseURL || '',
          });
        });
      }

      test(`${route.id} flag off omits the boot script`, async ({ page, context, baseURL }, testInfo) => {
        await matrix.runFlagOff(page, context, testInfo, expect, {
          cfg,
          route,
          tag: '@room-boot',
          baseURL: baseURL || '',
        });
      });
    }

    if (!story) {
      test('story page', () => {
        test.skip(true, 'Set sample_story_id in infra/config/urls.local.json or HW_ROOM_STORY_ID so @room-boot can open a story.');
      });
    } else {
      for (const look of matrix.T3_LOOKS) {
        test(`story ${look.id}`, async ({ page, context, baseURL }, testInfo) => {
          await matrix.runLook(page, context, testInfo, expect, {
            cfg,
            route: story,
            look,
            tag: '@room-boot',
            baseURL: baseURL || '',
          });
        });
      }

      test('story flag off omits the boot script', async ({ page, context, baseURL }, testInfo) => {
        await matrix.runFlagOff(page, context, testInfo, expect, {
          cfg,
          route: story,
          tag: '@room-boot',
          baseURL: baseURL || '',
        });
      });
    }

    for (const route of [home].concat(story ? [story] : [])) {
      for (const look of matrix.T3_LOOKS) {
        test(`${route.id} guest flag-off baseline ${look.id}`, async ({ browser }, testInfo) => {
          test.skip(!matrix.baselineMode(), 'baseline scripts only');
          skipWidth(testInfo, matrix.BASELINE_WIDTHS, 'flag-off baseline');
          await matrix.runGuestBaseline(browser, testInfo, expect, {
            cfg,
            route,
            look,
            baseURL: testInfo.project.use.baseURL || '',
          });
        });
      }

      test(`${route.id} admin flag-off baseline`, async ({ browser }, testInfo) => {
        test.skip(!matrix.baselineMode(), 'baseline scripts only');
        skipWidth(testInfo, matrix.BASELINE_WIDTHS, 'flag-off baseline');
        await matrix.runAdminBaseline(browser, testInfo, expect, { cfg, route });
      });
    }
  });
});
