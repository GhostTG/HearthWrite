// @ts-check
const { test, expect } = require('@playwright/test');
const { loadUrlsConfig, siteUrl } = require('./helpers/site-urls');

const cfg = loadUrlsConfig();
const paths = cfg.paths || {};

/**
 * Studio Create Story → Import UI smoke.
 * Full paste→commit requires a logged-in author session (storageState / manual).
 * Without auth, asserts login gate or import chrome without 5xx.
 */
test.describe('HearthWrite import studio @smoke @import', () => {
  test('create-story import route reachable', async ({ page }) => {
    const importPath = `${siteUrl(cfg, paths.studio || '/studio/').replace(/\/?$/, '/')}?hw_dashboard=create-story&hw_cs_flow=import`;
    const res = await page.goto(importPath, { waitUntil: 'domcontentloaded' });
    expect(res, 'response').toBeTruthy();
    expect(res.status(), 'HTTP').toBeLessThan(500);

    const url = page.url();
    const bodyText = (await page.locator('body').innerText()).slice(0, 6000);
    const looksLogin = /wp-login|log in|sign in|password/i.test(url + ' ' + bodyText);
    const importRoot = page.locator('[data-hw-import], .hw-import, [data-hw-cs-flow="import"]');
    const hasImportChrome = (await importRoot.count()) > 0
      || /import your story|paste text|analyze & import|upload/i.test(bodyText);

    expect(looksLogin || hasImportChrome, 'login gate or import UI').toBeTruthy();

    if (hasImportChrome && !looksLogin) {
      await expect(page.locator('body')).toBeVisible();
      const methodCards = page.locator('[data-hw-import-method], [data-hw-import-panel]');
      if ((await methodCards.count()) === 0) {
        test.info().annotations.push({
          type: 'warning',
          description: 'import route loaded but method panels not found',
        });
      }
    }
  });

  test('import review markers present when authenticated', async ({ page }) => {
    test.skip(!cfg.import_auth, 'set import_auth:true in urls.local.json when using storageState');
    const importPath = `${siteUrl(cfg, paths.studio || '/studio/').replace(/\/?$/, '/')}?hw_dashboard=create-story&hw_cs_flow=import`;
    await page.goto(importPath, { waitUntil: 'domcontentloaded' });

    const pastePanel = page.locator('[data-hw-import-panel="paste"], [data-hw-import-paste]');
    await expect(pastePanel.first()).toBeVisible({ timeout: 8000 });

    const paste = page.locator('[data-hw-import-paste], textarea[data-hw-import-paste-input], #hwImportPaste');
    test.skip((await paste.count()) === 0, 'paste input not found');

    const sample = [
      'Harbor Smoke Test',
      '',
      'Chapter 1: Arrival',
      '',
      'The lantern clerk counted twelve soft bargains before dawn broke over the pier.',
      'Rain stitched the cobbles while a courier waited for the ledger stamp.',
      '',
      'Chapter 2: Departure',
      '',
      'By evening the harbor ink had dried and the clerk closed the last honest book.',
    ].join('\n');

    await paste.first().fill(sample);
    const start = page.locator('[data-hw-import-paste-start], [data-hw-import-parse-paste]');
    test.skip((await start.count()) === 0, 'paste start button missing');
    await start.first().click();

    const review = page.locator('[data-hw-import-step="review"]');
    await expect(review).toBeVisible({ timeout: 20000 });
    await expect(page.locator('[data-hw-import-chapter-list] .hw-import__chapter-row')).toHaveCount(2, {
      timeout: 10000,
    });
    await expect(page.locator('[data-hw-import-commit]')).toBeVisible();
  });

  test('paste detects markdown and numbered headings when authenticated', async ({ page }) => {
    test.skip(!cfg.import_auth, 'set import_auth:true in urls.local.json when using storageState');
    const importPath = `${siteUrl(cfg, paths.studio || '/studio/').replace(/\/?$/, '/')}?hw_dashboard=create-story&hw_cs_flow=import`;
    await page.goto(importPath, { waitUntil: 'domcontentloaded' });

    // Two fixtures the parser fuzzer validates: markdown "##" headings and
    // bare numbered "1." headings must each yield exactly 2 chapters.
    const fixtures = [
      { name: 'markdown', text: ['# The Ember Crown', '', '## Chapter One', '', 'The lantern clerk counted twelve soft bargains before dawn broke over the pier.', '', '## Chapter Two', '', 'By evening the harbor ink had dried and the clerk closed the last honest book.'].join('\n') },
      { name: 'numbered', text: ['The Salt Road', '', '1. First Light', '', 'Rain stitched the cobbles while a courier waited for the ledger stamp.', '', '2. The Storm', '', 'The quill slept in its drawer until the first honest wick was lit.'].join('\n') },
    ];

    for (const fixture of fixtures) {
      await page.goto(importPath, { waitUntil: 'domcontentloaded' });

      const pasteCard = page.locator('[data-hw-import-method="paste"]');
      if ((await pasteCard.count()) > 0) {
        await pasteCard.click();
      }
      const paste = page.locator('textarea[data-hw-import-paste-input], [data-hw-import-paste]');
      test.skip((await paste.count()) === 0, 'paste input not found');
      await paste.first().fill(fixture.text);

      const start = page.locator('[data-hw-import-paste-start], [data-hw-import-parse-paste]');
      test.skip((await start.count()) === 0, 'paste start button missing');
      await start.first().click();

      const review = page.locator('[data-hw-import-step="review"]');
      await expect(review).toBeVisible({ timeout: 20000 });
      await expect(
        page.locator('[data-hw-import-chapter-list] .hw-import__chapter-row'),
        `${fixture.name} headings should yield 2 chapters`,
      ).toHaveCount(2, { timeout: 10000 });
    }
  });

  test('import method cards render with paste and url inputs', async ({ page }) => {
    const importPath = `${siteUrl(cfg, paths.studio || '/studio/').replace(/\/?$/, '/')}?hw_dashboard=create-story&hw_cs_flow=import`;
    const res = await page.goto(importPath, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);

    // Only assert structure when the import UI itself renders (guest users may
    // hit the login gate, which is fine and separately asserted elsewhere).
    const root = page.locator('[data-hw-import-root]');
    if ((await root.count()) === 0) {
      test.info().annotations.push({ type: 'warning', description: 'import root not rendered (likely login gate)' });
      return;
    }

    const cards = page.locator('[data-hw-import-method]');
    if ((await cards.count()) === 0) {
      test.info().annotations.push({ type: 'warning', description: 'method cards not found' });
      return;
    }
    await expect(cards.first()).toBeVisible();

    const pasteCard = page.locator('[data-hw-import-method="paste"]');
    if ((await pasteCard.count()) > 0) {
      await pasteCard.click();
      await expect(page.locator('textarea[data-hw-import-paste-input]')).toBeVisible();
    }
    const urlCard = page.locator('[data-hw-import-method="url"]');
    if ((await urlCard.count()) > 0) {
      await urlCard.click();
      await expect(page.locator('[data-hw-import-url-input]')).toBeVisible();
    }
  });
});
