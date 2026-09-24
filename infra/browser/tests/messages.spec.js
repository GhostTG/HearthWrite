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

test.describe('Messages page @smoke', () => {
  test('messages route responds', async ({ page }) => {
    const url = `${base}/messages/`;
    const res = await page.goto(url, { waitUntil: 'domcontentloaded' });
    expect(res, 'response').toBeTruthy();
    expect(res.status(), 'HTTP status').toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
    const shell = page.locator(
      '#hw-messages-root, [data-hw-messages], .hw-messages__login, .hw-messages__muted, .hw-messages',
    );
    await expect(shell.first()).toBeVisible({ timeout: 10000 });
  });
});
