// @ts-check
const { test, expect } = require('@playwright/test');
const matrix = require('../helpers/room-matrix');
const routes = require('../helpers/room-routes');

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
