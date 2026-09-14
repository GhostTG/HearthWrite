// @ts-check
/**
 * September health QA: logged-in React soak + guest shelf/continue merge check.
 * Auth: php infra/bin/hw-playwright-auth.php infra/browser/.auth/admin.json
 */
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { loadUrlsConfig, siteUrl } = require('./helpers/site-urls');

const cfg = loadUrlsConfig();
const authFile = path.join(__dirname, '..', '.auth', 'admin.json');
const hasAuth = fs.existsSync(authFile);
const php = process.env.HW_PHP || 'C:\\xampp\\php\\php.exe';
const repoRoot = path.join(__dirname, '..', '..', '..');

const LEGACY_CSS = [
  'HearthWriteHomepage.css',
  'HearthWriteExplore.css',
  'HearthWriteLibrary.css',
  'HearthWriteCommunity.css',
];

async function htmlAndCss(page) {
  const html = await page.content();
  return {
    html,
    legacy: LEGACY_CSS.filter((name) => html.includes(name)),
  };
}

test.describe('September health @phase2', () => {
  test.describe('logged-in soak', () => {
    test.use({ storageState: hasAuth ? authFile : undefined });

    test.beforeEach(() => {
      test.skip(!hasAuth, 'run: php infra/bin/hw-playwright-auth.php infra/browser/.auth/admin.json');
    });

    test('React hubs hydrate without leftover hub CSS', async ({ page }) => {
      const steps = [
        { path: '/', root: '#hw-home-root' },
        { path: '/explore/', root: '#hw-explore-root', extra: async () => {
          const popular = page.getByRole('button', { name: /Popular/i }).first();
          if (await popular.count()) {
            await popular.click();
          }
        } },
        { path: '/story/length-test/', root: '.hw-story-page, [data-hw-story-root]' },
        { path: '/chapter/length-test-chapter-v-1/', root: '.hw-chapter-reader, [data-hw-chapter-layout-v1]' },
        { path: '/collections/', root: '#hw-collections-root', extra: async () => {
          const daily = page.getByRole('button', { name: /Daily/i }).first();
          if (await daily.count()) {
            await daily.click();
          }
        } },
        { path: '/library/', root: '#hw-library-root', extra: async () => {
          const want = page.getByRole('button', { name: /Want to read/i }).first();
          if (await want.count()) {
            await want.click();
          }
        } },
        { path: '/communities/', root: '#hw-communities-root' },
        { path: '/social/', root: '#hw-feed-root', extra: async () => {
          const following = page.getByRole('button', { name: /Following/i }).first();
          if (await following.count()) {
            await following.click();
          }
        } },
        { path: '/messages/', root: '#hw-messages-root' },
        { path: '/notifications/', root: '#hw-notifications-root' },
        { path: '/settings/#appearance', root: 'body.hw-settings-page, .hw-settings, body' },
      ];

      const findings = [];
      for (const step of steps) {
        const res = await page.goto(siteUrl(cfg, step.path), { waitUntil: 'domcontentloaded' });
        expect(res && res.status(), `${step.path} HTTP`).toBeLessThan(400);
        await expect(page.locator(step.root).first()).toBeVisible({ timeout: 15000 });
        if (step.extra) {
          await step.extra();
        }
        const { legacy } = await htmlAndCss(page);
        if (legacy.length && ['/', '/explore/', '/collections/', '/library/', '/communities/'].includes(step.path)) {
          findings.push(`${step.path} leaked ${legacy.join(', ')}`);
        }
      }

      await page.goto(siteUrl(cfg, '/'), { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#hw-home-root').first()).toBeVisible();
      expect(findings, findings.join(' | ')).toEqual([]);
    });
  });

  test('guest want-to-read + chapter then merge is visible logged-in', async ({ browser }) => {
    test.skip(!hasAuth, 'need admin storageState');

    const guestContext = await browser.newContext();
    const guest = await guestContext.newPage();
    await guest.goto(siteUrl(cfg, '/story/vivaria-second-story/'), { waitUntil: 'domcontentloaded' });
    await expect(guest.locator('[data-hw-story-root], .hw-story-page').first()).toBeVisible({ timeout: 15000 });

    const statusToggle = guest.locator('[data-hw-action="toggle-status-menu"]').first();
    await expect(statusToggle).toBeVisible({ timeout: 8000 });
    await statusToggle.click();
    const want = guest.locator('[data-hw-action="set-reader-status"][data-status="want_to_read"]').first();
    await expect(want).toBeVisible({ timeout: 8000 });
    await want.click();
    await guest.waitForTimeout(900);
    await guest.goto(siteUrl(cfg, '/chapter/length-test-chapter-v-1/'), { waitUntil: 'domcontentloaded' });
    await guest.waitForTimeout(800);

    const cookies = await guestContext.cookies();
    const guestCookie = cookies.find((c) => c.name === 'hw_guest_key');
    expect(guestCookie && guestCookie.value, 'hw_guest_key cookie').toBeTruthy();
    await guestContext.close();

    const apply = path.join(repoRoot, 'infra', 'bin', 'hw-merge-ui-apply.php');
    const out = execFileSync(php, [apply, guestCookie.value, '1', '170'], { encoding: 'utf8' });
    expect(out, 'merge apply').toMatch(/"status":"ok"/);
    const report = JSON.parse(out.trim().split('\n').pop());
    expect(report.guest_before, 'guest want-to-read row before merge').toBeGreaterThan(0);
    expect(report.guest_after, 'guest row should be gone after merge').toBe(0);
    expect(report.user_want, 'user should own want-to-read after merge').toBeGreaterThan(0);

    const userContext = await browser.newContext({ storageState: authFile });
    const page = await userContext.newPage();
    await page.goto(siteUrl(cfg, '/library/'), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#hw-library-root').first()).toBeVisible({ timeout: 15000 });
    const wantTab = page.getByRole('button', { name: /Want to read/i }).first();
    if (await wantTab.count()) {
      await wantTab.click();
      await page.waitForTimeout(400);
    }
    const body = (await page.locator('body').innerText()).slice(0, 12000);
    expect(/Vivaria Second/i.test(body), 'merged story should appear on Library want-to-read').toBeTruthy();
    await userContext.close();
  });

  test('Studio URL import reaches review for live Royal Road', async ({ browser }) => {
    test.skip(!hasAuth, 'need admin storageState');
    test.setTimeout(120000);

    const context = await browser.newContext({ storageState: authFile });
    const page = await context.newPage();
    const importPath = `${siteUrl(cfg, '/studio/').replace(/\/?$/, '/')}?hw_dashboard=create-story&hw_cs_flow=import`;
    const res = await page.goto(importPath, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);

    const urlCard = page.locator('[data-hw-import-method="url"]');
    if (await urlCard.count()) {
      await urlCard.click();
    }
    const urlInput = page.locator('[data-hw-import-url-input]');
    await expect(urlInput.first()).toBeVisible({ timeout: 15000 });
    await urlInput.first().fill('https://www.royalroad.com/fiction/21220/mother-of-learning');
    const start = page.locator('[data-hw-import-url-start]');
    await expect(start.first()).toBeEnabled({ timeout: 8000 });
    await start.first().click();

    const skip = page.locator('[data-hw-import-body-fetch-skip]');
    try {
      await skip.first().waitFor({ state: 'visible', timeout: 45000 });
      await skip.first().click();
    } catch (e) {
      // Review may already be showing if TOC-only landed first.
    }

    const review = page.locator('[data-hw-import-step="review"], .hw-import__review, [data-hw-import-chapter-list]');
    await expect(review.first()).toBeVisible({ timeout: 60000 });
    await context.close();
  });
});
