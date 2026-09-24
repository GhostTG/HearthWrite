// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

function loadConfig() {
  const local = path.join(__dirname, '..', '..', 'config', 'urls.local.json');
  const example = path.join(__dirname, '..', '..', 'config', 'urls.local.json.example');
  const file = fs.existsSync(local) ? local : example;
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

const cfg = loadConfig();
const base = (cfg.base_url || '').replace(/\/$/, '');

test.describe('Social surfaces @smoke', () => {
  test('communities route responds', async ({ page }) => {
    const res = await page.goto(`${base}/communities/`, { waitUntil: 'domcontentloaded' });
    expect(res, 'response').toBeTruthy();
    expect(res.status(), 'HTTP status').toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
    const shell = page.locator(
      '#hw-communities-root, [data-hw-communities], .hw-communities-explore, .hw-communities-hub',
    );
    await expect(shell.first()).toBeVisible({ timeout: 15000 });
  });

  test('social feed route responds', async ({ page }) => {
    const res = await page.goto(`${base}/social/`, { waitUntil: 'domcontentloaded' });
    expect(res, 'response').toBeTruthy();
    expect(res.status(), 'HTTP status').toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
    const shell = page.locator('#hw-feed-root, [data-hw-feed], .hw-feed-fallback');
    await expect(shell.first()).toBeVisible({ timeout: 15000 });
  });

  test('notifications route responds', async ({ page }) => {
    const res = await page.goto(`${base}/notifications/`, { waitUntil: 'domcontentloaded' });
    expect(res, 'response').toBeTruthy();
    expect(res.status(), 'HTTP status').toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
    const shell = page.locator(
      '#hw-notifications-root, [data-hw-notifications], .hw-notifications',
    );
    await expect(shell.first()).toBeVisible({ timeout: 15000 });
  });
});
