// @ts-check
const { test, expect } = require('@playwright/test');
const { loadUrlsConfig, siteUrl } = require('./helpers/site-urls');

const cfg = loadUrlsConfig();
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
      const res = await page.goto(siteUrl(cfg, p), { waitUntil: 'domcontentloaded' });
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
    await page.goto(siteUrl(cfg, paths.home || '/'), { waitUntil: 'domcontentloaded' });
    await assertNoHorizontalOverflow(page);
  });

  test('sample story hero shell @smoke', async ({ page }) => {
    const storyId = Number(cfg.sample_story_id || 0);
    test.skip(!storyId, 'set sample_story_id in urls.local.json');
    const res = await page.goto(siteUrl(cfg, `/?p=${storyId}`), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    await expect(page.locator('body')).toBeVisible();
    const hero = page.locator('.hw-story-hero, .hw-story-page, [data-hw-story-id]');
    if ((await hero.count()) > 0) {
      await expect(hero.first()).toBeVisible();
    }
  });

  test('sample chapter reader shell @smoke', async ({ page }) => {
    const chapterId = Number(cfg.sample_chapter_id || 0);
    test.skip(!chapterId, 'set sample_chapter_id in urls.local.json');
    const res = await page.goto(siteUrl(cfg, `/?p=${chapterId}`), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    await expect(page.locator('body')).toBeVisible();
    const reader = page.locator('.hw-chapter-reader, .hw-reader, [data-hw-chapter-id]');
    if ((await reader.count()) > 0) {
      await expect(reader.first()).toBeVisible();
    }
  });

  test('studio panel reachable @smoke', async ({ page }) => {
    const res = await page.goto(siteUrl(cfg, paths.studio || '/studio/'), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
  });

  test('core ajax bootstrap present on home @smoke', async ({ page }) => {
    await page.goto(siteUrl(cfg, paths.home || '/'), { waitUntil: 'domcontentloaded' });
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
    if (boot && boot.ok === false && boot.reason) {
      test.info().annotations.push({ type: 'warning', description: boot.reason });
    } else {
      expect(boot.ajaxUrl, 'admin-ajax localized').toBeTruthy();
    }
  });

  test('home rest payload @smoke', async ({ request }) => {
    const res = await request.get(siteUrl(cfg, '/wp-json/hw/v1/home'));
    expect(res.status(), 'GET hw/v1/home').toBeLessThan(400);
    const text = (await res.text()).replace(/^\uFEFF/, '');
    const json = JSON.parse(text);
    expect(json).toHaveProperty('hero_slides');
    expect(json).toHaveProperty('trending');
    expect(json).toHaveProperty('latest');
    expect(json).toHaveProperty('cta');
    expect(json).toHaveProperty('flags');
  });

  test('react homepage island hydrates when flagged @smoke', async ({ page }) => {
    const home = siteUrl(cfg, paths.home || '/');
    const sep = home.includes('?') ? '&' : '?';
    await page.goto(`${home}${sep}hw_ui=react`, { waitUntil: 'domcontentloaded' });
    const root = page.locator('#hw-home-root');
    if ((await root.count()) === 0) {
      test.info().annotations.push({
        type: 'warning',
        description: 'react island off (default). Enable HW_HOMEPAGE_REACT or WP_DEBUG + ?hw_ui=react',
      });
      return;
    }
    await expect(root).toBeVisible();
    await page.waitForSelector('[data-hw-section="home.hero"], [data-hw-homepage="react"] .hw-home-app', {
      timeout: 8000,
    }).catch(() => {});
    const hydrated = await page.locator('[data-hw-section]').count();
    if (hydrated === 0) {
      test.info().annotations.push({ type: 'warning', description: 'island mount present but sections not hydrated' });
    }
  });

  test('explore shell has hearthwrite markup @smoke', async ({ page }) => {
    if (!paths.explore) test.skip();
    const res = await page.goto(siteUrl(cfg, paths.explore), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    const markers = page.locator('.hw-explore, [data-hw-explore], .hearthwrite-explore, #hw-explore-root');
    if ((await markers.count()) === 0) {
      test.info().annotations.push({ type: 'warning', description: 'explore shortcode marker not found' });
    }
    await expect(page.locator('body')).toBeVisible();
  });

  test('story page exposes hero AJAX nonce path @smoke', async ({ page }) => {
    const storyId = Number(cfg.sample_story_id || 0);
    test.skip(!storyId, 'set sample_story_id in urls.local.json');
    const res = await page.goto(siteUrl(cfg, `/?p=${storyId}`), { waitUntil: 'domcontentloaded' });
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
    const res = await page.goto(siteUrl(cfg, `/?p=${chapterId}`), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);
    await expect(page.locator('body')).toBeVisible();
  });

  test('studio login gate or panel @smoke', async ({ page }) => {
    const res = await page.goto(siteUrl(cfg, paths.studio || '/studio/'), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(500);
    const url = page.url();
    const bodyText = (await page.locator('body').innerText()).slice(0, 4000);
    const looksLogin = /wp-login|log in|sign in|password/i.test(url + ' ' + bodyText);
    const looksStudio = /studio|create story|overview|analytics|chapters/i.test(bodyText);
    expect(looksLogin || looksStudio, 'studio should show login gate or studio chrome').toBeTruthy();
  });

  test('suggestions board loads @smoke', async ({ page }) => {
    if (!paths.suggestions) test.skip();
    const res = await page.goto(siteUrl(cfg, paths.suggestions), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    await expect(page.locator('body')).toBeVisible();
    const title = await page.title();
    expect(title.toLowerCase()).toContain('suggestion');
  });

  test('collections page has unique title @smoke', async ({ page }) => {
    if (!paths.collections) test.skip();
    const res = await page.goto(siteUrl(cfg, paths.collections), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    const title = await page.title();
    expect(title.trim().length).toBeGreaterThan(5);
    expect(title.toLowerCase()).toContain('hearthwrite');
  });

  test('legacy rankings path redirects to collections @smoke', async ({ page }) => {
    const rankingsPath = paths.rankings || '/rankings/';
    const res = await page.goto(siteUrl(cfg, rankingsPath), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    expect(page.url().toLowerCase()).toContain('collections');
  });

  test('explore genre facet title @smoke', async ({ page }) => {
    if (!paths.explore) test.skip();
    const res = await page.goto(`${siteUrl(cfg, paths.explore)}?genre=fantasy`, { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    const title = await page.title();
    expect(title.trim().length).toBeGreaterThan(5);
  });

  test('guidebook hub loads @smoke', async ({ page }) => {
    if (!paths.guidebook) test.skip();
    const res = await page.goto(siteUrl(cfg, paths.guidebook), { waitUntil: 'domcontentloaded' });
    expect(res && res.status()).toBeLessThan(400);
    await expect(page.locator('body')).toBeVisible();
  });
});

test.describe('HearthWrite visual @visual', () => {
  test('homepage screenshot', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop' && testInfo.project.name !== 'mobile', 'homepage baselines: desktop+mobile');
    const home = siteUrl(cfg, paths.home || '/');
    await page.goto(home, { waitUntil: 'networkidle' }).catch(async () => {
      await page.goto(home, { waitUntil: 'domcontentloaded' });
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
    await page.goto(siteUrl(cfg, paths.explore), { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveScreenshot('explore-desktop.png', {
      fullPage: false,
      maxDiffPixelRatio: 0.08,
    });
  });
});
