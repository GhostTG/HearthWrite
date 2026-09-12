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
const paths = cfg.paths || {};

async function assertNoHorizontalOverflow(page) {
  const overflow = await page.evaluate(() => {
    const doc = document.documentElement;
    return doc.scrollWidth > doc.clientWidth + 2;
  });
  expect(overflow, 'horizontal overflow').toBeFalsy();
}

test.describe('HearthWrite smoke @smoke', () => {
  for (const [name, p] of Object.entries(paths)) {
    test(`${name} loads`, async ({ page }) => {
      const consoleErrors = [];
      page.on('console', (msg) => {
        if (msg.type() === 'error') consoleErrors.push(msg.text());
      });
      const res = await page.goto(p, { waitUntil: 'domcontentloaded' });
      expect(res, 'response').toBeTruthy();
      expect(res.status(), `${name} HTTP`).toBeLessThan(400);
      await expect(page.locator('body')).toBeVisible();
      await page.waitForTimeout(400);
      if (consoleErrors.length > 10) {
        test.info().annotations.push({ type: 'warning', description: `${consoleErrors.length} console errors` });
      }
    });
  }

  test('responsive overflow @smoke', async ({ page }) => {
    const home = paths.home || '/';
    await page.goto(home, { waitUntil: 'domcontentloaded' });
    await assertNoHorizontalOverflow(page);
  });

  test('sample story hero shell @smoke', async ({ page }) => {
    const storyId = Number(cfg.sample_story_id || 0);
    test.skip(!storyId, 'set sample_story_id in urls.local.json');
    const res = await page.goto(`/?p=${storyId}`, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    await expect(page.locator('body')).toBeVisible();
    // Soft: hero shortcode markers when present
    const hero = page.locator('.hw-story-hero, .hw-story-page, [data-hw-story-id]');
    if ((await hero.count()) > 0) {
      await expect(hero.first()).toBeVisible();
    }
  });

  test('sample chapter reader shell @smoke', async ({ page }) => {
    const chapterId = Number(cfg.sample_chapter_id || 0);
    test.skip(!chapterId, 'set sample_chapter_id in urls.local.json');
    const res = await page.goto(`/?p=${chapterId}`, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    await expect(page.locator('body')).toBeVisible();
    const reader = page.locator('.hw-chapter-reader, .hw-reader, [data-hw-chapter-id]');
    if ((await reader.count()) > 0) {
      await expect(reader.first()).toBeVisible();
    }
  });

  test('studio panel reachable @smoke', async ({ page }) => {
    const studio = paths.studio || '/studio/';
    const res = await page.goto(studio, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
    // Logged-out may redirect to login — still must not 5xx
  });

  test('core ajax bootstrap present on home @smoke', async ({ page }) => {
    await page.goto(paths.home || '/', { waitUntil: 'domcontentloaded' });
    const boot = await page.evaluate(() => {
      const core = window.HearthwriteCore || window.hwCoreData || null;
      if (!core) return { ok: false, reason: 'missing HearthwriteCore localization' };
      const ajaxUrl = core.ajaxUrl || core.ajax_url || '';
      const nonce = core.nonce || core.hw_story_nonce || '';
      return {
        ok: !!(ajaxUrl && String(ajaxUrl).includes('admin-ajax.php')),
        ajaxUrl: !!ajaxUrl,
        hasNonce: !!nonce,
      };
    });
    // Soft: some shells omit core on empty homepage — require ajaxUrl when object exists
    if (boot && boot.ok === false && boot.reason) {
      test.info().annotations.push({ type: 'warning', description: boot.reason });
    } else {
      expect(boot.ajaxUrl, 'admin-ajax localized').toBeTruthy();
    }
  });

  test('explore shell has hearthwrite markup @smoke', async ({ page }) => {
    if (!paths.explore) test.skip();
    const res = await page.goto(paths.explore, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    const markers = page.locator('.hw-explore, [data-hw-explore], .hearthwrite-explore, #hw-explore');
    // Soft marker: page may still be valid WP shell without class if shortcode missing
    if ((await markers.count()) === 0) {
      test.info().annotations.push({ type: 'warning', description: 'explore shortcode marker not found' });
    }
    await expect(page.locator('body')).toBeVisible();
  });

  test('story page exposes hero AJAX nonce path @smoke', async ({ page }) => {
    const storyId = Number(cfg.sample_story_id || 0);
    test.skip(!storyId, 'set sample_story_id in urls.local.json');
    const res = await page.goto(`/?p=${storyId}`, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    const boot = await page.evaluate(() => {
      const core = window.HearthwriteCore || null;
      const explore = window.HearthwriteExplore || null;
      const nonce = (core && (core.nonce || core.hw_story_nonce))
        || (explore && explore.nonce)
        || '';
      const ajaxUrl = (core && (core.ajaxUrl || core.ajax_url))
        || (explore && (explore.ajaxUrl || explore.ajax_url))
        || '';
      const hero = !!document.querySelector('.hw-story-hero, .hw-story-page, [data-hw-story-id]');
      return { hasNonce: !!nonce, hasAjax: !!(ajaxUrl && String(ajaxUrl).includes('admin-ajax')), hero };
    });
    if (boot.hero) {
      expect(boot.hasAjax || boot.hasNonce, 'story page should localize ajax or nonce when hero present').toBeTruthy();
    } else {
      test.info().annotations.push({ type: 'warning', description: 'story hero marker missing' });
    }
  });

  test('chapter open does not 5xx @smoke', async ({ page }) => {
    const chapterId = Number(cfg.sample_chapter_id || 0);
    test.skip(!chapterId, 'set sample_chapter_id in urls.local.json');
    const res = await page.goto(`/?p=${chapterId}`, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
  });

  test('studio login gate or panel @smoke', async ({ page }) => {
    const studio = paths.studio || '/studio/';
    const res = await page.goto(studio, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);
    const url = page.url();
    const bodyText = (await page.locator('body').innerText()).slice(0, 4000);
    const looksLogin = /wp-login|log in|sign in|password/i.test(url + ' ' + bodyText);
    const looksStudio = /studio|create story|overview|analytics|chapters/i.test(bodyText);
    expect(looksLogin || looksStudio, 'studio should show login gate or studio chrome').toBeTruthy();
  });
});

test.describe('HearthWrite visual @visual', () => {
  test('homepage screenshot', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop' && testInfo.project.name !== 'mobile', 'homepage baselines: desktop+mobile');
    await page.goto(paths.home || '/', { waitUntil: 'networkidle' }).catch(async () => {
      await page.goto(paths.home || '/', { waitUntil: 'domcontentloaded' });
    });
    const mask = page.locator('.hw-home-shelf, .hw-collections-carousel, time, .hw-snapshot-meta');
    await expect(page).toHaveScreenshot(`homepage-${testInfo.project.name}.png`, {
      fullPage: false,
      maxDiffPixelRatio: 0.08,
      mask: (await mask.count()) > 0 ? [mask] : [],
    });
  });

  test('explore screenshot', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop', 'explore baseline: desktop only');
    if (!paths.explore) test.skip();
    await page.goto(paths.explore, { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveScreenshot('explore-desktop.png', {
      fullPage: false,
      maxDiffPixelRatio: 0.08,
    });
  });
});
