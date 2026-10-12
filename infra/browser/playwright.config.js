// @ts-check
const { defineConfig, devices } = require('@playwright/test');

const baseURL = process.env.HW_BASE_URL || 'http://localhost/WordPressWebsite';

/**
 * Bundled Chromium download (npx playwright install) often fails when cdn.playwright.dev
 * is blocked or slow. On local Windows, default to installed Google Chrome instead.
 * CI sets CI=true and installs browsers in the workflow.
 *
 * Tablet/mobile use Chrome + device viewports (not WebKit iPhone/iPad presets), so
 * channel:chrome works without Playwright's bundled browsers.
 */
const ci = process.env.CI === 'true' || process.env.CI === '1';
const browserChannel =
  process.env.PLAYWRIGHT_CHANNEL ||
  (!ci && process.platform === 'win32' ? 'chrome' : undefined);

function chromeProject(name, viewport, userAgent) {
  /** @type {import('@playwright/test').Devices[string]} */
  const use = {
    ...devices['Desktop Chrome'],
    viewport,
  };
  if (userAgent) {
    use.userAgent = userAgent;
  }
  if (browserChannel) {
    use.channel = browserChannel;
  }
  // Drop webkit-only device defaults if any leaked from a mobile preset
  delete use.defaultBrowserType;
  return { name, use };
}

function roomProject(name, viewport, extra) {
  const project = chromeProject(name, viewport, extra && extra.userAgent);
  project.testMatch = /room-.*\.spec\.js/;
  if (extra && extra.hasTouch) {
    project.use.hasTouch = true;
  }
  return project;
}

function roomSha() {
  const sha = process.env.HW_ROOM_BASE_SHA || '';
  return /^[A-Za-z0-9._-]{4,80}$/.test(sha) ? sha : '';
}

function roomRun() {
  const life = process.env.npm_lifecycle_event || '';
  if (life.startsWith('test:room')) return true;
  return process.argv.some((arg) => String(arg).includes('room-'));
}

const phoneUA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1';

module.exports = defineConfig({
  testDir: './tests',
  timeout: 60_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: [
    ['list'],
    ['html', { open: 'never', outputFolder: 'playwright-report' }],
    ...(roomRun() ? [['./helpers/room-matrix.js', { sliceId: process.env.HW_ROOM_SLICE || 'P0-13' }]] : []),
  ],
  ...(roomSha() && roomRun()
    ? {
        snapshotPathTemplate: [
          '..',
          'reports',
          'room-baselines',
          roomSha(),
          '{platform}',
          '{projectName}',
          '{testFileName}',
          '{arg}{ext}',
        ].join('/'),
      }
    : {}),
  use: {
    baseURL,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },
  projects: [
    chromeProject('desktop', { width: 1440, height: 900 }),
    chromeProject(
      'tablet',
      { width: 768, height: 1024 },
      'Mozilla/5.0 (iPad; CPU OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1',
    ),
    chromeProject(
      'mobile',
      { width: 390, height: 844 },
      'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1',
    ),
    roomProject('room-360', { width: 360, height: 780 }),
    roomProject('room-390', { width: 390, height: 844 }, { hasTouch: true, userAgent: phoneUA }),
    roomProject('room-768', { width: 768, height: 1024 }),
    roomProject('room-1024', { width: 1024, height: 768 }),
    roomProject('room-1440', { width: 1440, height: 900 }),
    roomProject('room-1920', { width: 1920, height: 1080 }),
    roomProject('room-2560', { width: 2560, height: 1440 }),
  ],
});
