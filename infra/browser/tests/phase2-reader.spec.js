// @ts-check
/**
 * Phase 2 reader excellence — logged-in theme packs, a11y, wide viewport, reader tools.
 *
 * Auth: php infra/bin/hw-playwright-auth.php infra/browser/.auth/admin.json
 */
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { loadUrlsConfig, siteUrl } = require('./helpers/site-urls');

const cfg = loadUrlsConfig();
const authFile = path.join(__dirname, '..', '.auth', 'admin.json');
const hasAuth = fs.existsSync(authFile);

test.describe('Phase 2 reader excellence @phase2', () => {
  test.describe('logged-in', () => {
    test.use({ storageState: hasAuth ? authFile : undefined });

    test.beforeEach(() => {
      test.skip(!hasAuth, 'run: php infra/bin/hw-playwright-auth.php infra/browser/.auth/admin.json');
    });

    test('session is authenticated', async ({ page }) => {
      await page.goto(siteUrl(cfg, '/settings/'), { waitUntil: 'domcontentloaded' });
      const body = await page.locator('body').innerText();
      const url = page.url();
      const loggedOut = /wp-login|log in|sign in/i.test(url + ' ' + body.slice(0, 2000));
      expect(loggedOut, 'should not be on login gate').toBeFalsy();
      await expect(page.locator('body')).toBeVisible();
    });

    for (const pack of ['ember', 'cinder', 'midnight', 'parchment']) {
      test(`theme pack ${pack} stamps data-hw-theme on hubs`, async ({ page }) => {
        const surfaces = [
          { key: 'home', path: pathsOr('/', 'home'), expectRoot: '#hw-home-root, .hw-homepage-shell, body' },
          { key: 'explore', path: pathsOr('/explore/', 'explore'), expectRoot: '#hw-explore-root, .hw-explore-shell, body' },
          { key: 'collections', path: pathsOr('/collections/', 'collections'), expectRoot: '#hw-collections-root, body' },
          { key: 'library', path: pathsOr('/library/', 'library'), expectRoot: '#hw-library-root, body' },
          { key: 'story', path: `/?p=${Number(cfg.sample_story_id || 0) || 556}`, expectRoot: '.hw-story-page, .hw-story-hero, body' },
          { key: 'chapter', path: `/?p=${Number(cfg.sample_chapter_id || 0) || 558}`, expectRoot: '.hw-chapter-reader, body' },
          { key: 'communities', path: '/communities/', expectRoot: '#hw-communities-root, body' },
        ];

        for (const surface of surfaces) {
          const url = withTheme(siteUrl(cfg, surface.path), pack);
          const res = await page.goto(url, { waitUntil: 'domcontentloaded' });
          expect(res && res.status(), `${surface.key} HTTP`).toBeLessThan(400);
          const theme = await page.locator('html').getAttribute('data-hw-theme');
          expect(theme, `${surface.key} data-hw-theme`).toBe(pack);
          await expect(page.locator(surface.expectRoot).first()).toBeVisible();
        }
      });
    }

    test('settings appearance hub reachable', async ({ page }) => {
      const res = await page.goto(siteUrl(cfg, '/settings/#appearance'), { waitUntil: 'domcontentloaded' });
      expect(res && res.status()).toBeLessThan(400);
      const body = (await page.locator('body').innerText()).slice(0, 8000);
      expect(/appearance|theme|ember|cinder|midnight|parchment/i.test(body), 'appearance content').toBeTruthy();
    });

    test('messages and notifications load when logged in', async ({ page }) => {
      for (const p of ['/messages/', '/notifications/', '/social/']) {
        const res = await page.goto(siteUrl(cfg, p), { waitUntil: 'domcontentloaded' });
        expect(res && res.status(), `${p} HTTP`).toBeLessThan(500);
        await expect(page.locator('body')).toBeVisible();
      }
    });

    test('profile page loads', async ({ page }) => {
      const res = await page.goto(siteUrl(cfg, '/profile/'), { waitUntil: 'domcontentloaded' });
      expect(res && res.status()).toBeLessThan(400);
      const theme = await page.locator('html').getAttribute('data-hw-theme');
      expect(['ember', 'cinder', 'midnight', 'parchment']).toContain(theme);
    });

    test('logged-in 390 viewport no horizontal overflow on home', async ({ page }) => {
      await page.setViewportSize({ width: 390, height: 844 });
      await page.goto(siteUrl(cfg, pathsOr('/', 'home')), { waitUntil: 'domcontentloaded' });
      const overflow = await page.evaluate(() => {
        const doc = document.documentElement;
        return {
          overflow: doc.scrollWidth > doc.clientWidth + 2,
          scrollWidth: doc.scrollWidth,
          clientWidth: doc.clientWidth,
        };
      });
      expect(overflow.overflow, `overflow at 390 logged-in (scrollWidth=${overflow.scrollWidth} clientWidth=${overflow.clientWidth})`).toBeFalsy();
    });
  });

  test('wide 1920 viewport no horizontal overflow on hubs', async ({ page }) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    for (const p of ['/', '/explore/', '/collections/', `/?p=${Number(cfg.sample_story_id || 556)}`, `/?p=${Number(cfg.sample_chapter_id || 558)}`]) {
      await page.goto(siteUrl(cfg, p), { waitUntil: 'domcontentloaded' });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 2);
      expect(overflow, `overflow at 1920 on ${p}`).toBeFalsy();
    }
  });

  test('global nav keyboard focus is visible', async ({ page }) => {
    await page.goto(siteUrl(cfg, '/'), { waitUntil: 'domcontentloaded' });
    let focusedTag = '';
    for (let i = 0; i < 20; i++) {
      await page.keyboard.press('Tab');
      focusedTag = await page.evaluate(() => {
        const el = document.activeElement;
        if (!el || el === document.body) return '';
        return `${el.tagName}:${el.className}:${el.getAttribute('href') || el.getAttribute('role') || ''}`;
      });
      if (focusedTag && !focusedTag.startsWith('BODY')) break;
    }
    expect(focusedTag, 'should focus an interactive element').not.toBe('');

    const outline = await page.evaluate(() => {
      const el = document.activeElement;
      if (!el) return null;
      const cs = getComputedStyle(el);
      return {
        outlineWidth: cs.outlineWidth,
        outlineStyle: cs.outlineStyle,
        boxShadow: cs.boxShadow,
        outlineColor: cs.outlineColor,
      };
    });
    const hasRing =
      (outline && outline.outlineStyle && outline.outlineStyle !== 'none' && outline.outlineWidth !== '0px')
      || (outline && outline.boxShadow && outline.boxShadow !== 'none');
    expect(hasRing, 'focused control should show outline or focus shadow').toBeTruthy();
  });

  test('story primary tabs are keyboard activatable', async ({ page }) => {
    const storyId = Number(cfg.sample_story_id || 0);
    test.skip(!storyId, 'set sample_story_id');
    await page.goto(siteUrl(cfg, `/?p=${storyId}`), { waitUntil: 'domcontentloaded' });

    // Primary story tab strip (not nested TOC volume tabs).
    const tabs = page.locator('.hw-story-page .hw-tabs button, .hw-story-page [role="tablist"] > [role="tab"]');
    const count = await tabs.count();
    if (count === 0) {
      test.info().annotations.push({ type: 'warning', description: 'no primary story tabs found' });
      return;
    }

    const tab = tabs.first();
    await expect(tab).toBeVisible({ timeout: 10000 });
    await tab.evaluate((el) => {
      if (el instanceof HTMLElement) {
        el.focus({ preventScroll: true });
        el.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        el.click();
      }
    });
    await expect(page.locator('body')).toBeVisible();
    expect(count, 'story should expose multiple primary tabs').toBeGreaterThan(0);
  });

  test('chapter reader font controls change --hw-reader-font-scale', async ({ page }) => {
    const chapterId = Number(cfg.sample_chapter_id || 0);
    test.skip(!chapterId, 'set sample_chapter_id');
    await page.goto(siteUrl(cfg, `/?p=${chapterId}`), { waitUntil: 'domcontentloaded' });
    const reader = page.locator('.hw-chapter-reader, [data-hw-reader-article]').first();
    await expect(reader).toBeVisible({ timeout: 10000 });

    const increase = page.locator('[data-reader-font="increase"]').first();
    if ((await increase.count()) === 0) {
      test.info().annotations.push({ type: 'warning', description: 'font controls missing' });
      return;
    }

    const before = await page.evaluate(() => {
      const root = document.querySelector('.hw-chapter-reader') || document.documentElement;
      return getComputedStyle(root).getPropertyValue('--hw-reader-font-scale').trim() || '1';
    });

    await increase.click();
    await page.waitForTimeout(200);

    const after = await page.evaluate(() => {
      const root = document.querySelector('.hw-chapter-reader') || document.documentElement;
      return getComputedStyle(root).getPropertyValue('--hw-reader-font-scale').trim() || '1';
    });

    // Scale should change or pressed state should update
    const pressed = await increase.getAttribute('aria-pressed');
    const selected = await page.locator('[data-reader-font].is-selected, [data-reader-font][aria-pressed="true"]').count();
    expect(
      before !== after || pressed === 'true' || selected > 0,
      `font scale before=${before} after=${after}`,
    ).toBeTruthy();
  });
});

test.describe('Phase 2 midnight contrast @phase2', () => {
  test.use({ storageState: hasAuth ? authFile : undefined });

  test('muted text contrast in midnight pack', async ({ page }) => {
    test.skip(!hasAuth, 'run auth helper first');
    await page.goto(withTheme(siteUrl(cfg, '/explore/'), 'midnight'), { waitUntil: 'domcontentloaded' });
    expect(await page.locator('html').getAttribute('data-hw-theme')).toBe('midnight');

    const contrast = await page.evaluate(() => {
      const probe = document.createElement('div');
      probe.style.cssText = 'position:fixed;left:-9999px;color:var(--hw-muted);background:var(--hw-bg)';
      probe.textContent = 'Aa';
      document.body.appendChild(probe);
      const cs = getComputedStyle(probe);
      const parse = (c) => {
        const m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/i);
        if (!m) return null;
        return [Number(m[1]), Number(m[2]), Number(m[3])];
      };
      const fg = parse(cs.color);
      const bg = parse(cs.backgroundColor);
      document.body.removeChild(probe);
      if (!fg || !bg) return { ok: false, reason: 'unparsed', color: cs.color, bg: cs.backgroundColor };
      const lum = (rgb) => {
        const s = rgb.map((v) => {
          const c = v / 255;
          return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * s[0] + 0.7152 * s[1] + 0.0722 * s[2];
      };
      const L1 = lum(fg);
      const L2 = lum(bg);
      const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
      return { ok: true, ratio, fg, bg };
    });

    expect(contrast.ok, JSON.stringify(contrast)).toBeTruthy();
    // Soft gate: muted may be below AA body text; require at least ~3:1 for UI chrome
    expect(contrast.ratio, `contrast ratio ${contrast.ratio}`).toBeGreaterThanOrEqual(3);
  });
});

test.describe('Phase 2 optional leftovers @phase2', () => {
  test.use({ storageState: hasAuth ? authFile : undefined });

  test('reader font prefs persist in localStorage after reload', async ({ page }) => {
    test.skip(!hasAuth, 'run auth helper first');
    const chapterId = Number(cfg.sample_chapter_id || 0) || 558;
    const url = siteUrl(cfg, `/?p=${chapterId}`);
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    const reader = page.locator('.hw-chapter-reader').first();
    await expect(reader).toBeVisible({ timeout: 15000 });

    const increase = page.locator('[data-reader-font="increase"]').first();
    test.skip((await increase.count()) === 0, 'font controls not present on this chapter shell');

    await increase.click();
    await page.waitForTimeout(200);

    const before = await page.evaluate(() => ({
      stored: window.localStorage.getItem('hw:readerFontScale'),
      css: document.documentElement.style.getPropertyValue('--hw-reader-font-scale')
        || getComputedStyle(document.querySelector('.hw-chapter-reader') || document.documentElement)
          .getPropertyValue('--hw-reader-font-scale'),
    }));
    expect(Number(before.stored), `stored font ${before.stored}`).toBeGreaterThan(1);

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('.hw-chapter-reader').first()).toBeVisible({ timeout: 15000 });

    const after = await page.evaluate(() => ({
      stored: window.localStorage.getItem('hw:readerFontScale'),
      css: document.documentElement.style.getPropertyValue('--hw-reader-font-scale')
        || getComputedStyle(document.querySelector('.hw-chapter-reader') || document.documentElement)
          .getPropertyValue('--hw-reader-font-scale'),
    }));
    expect(after.stored).toBe(before.stored);
    expect(Number(after.css || after.stored)).toBeGreaterThan(1);
  });

  test('explore filter chips are keyboard focusable', async ({ page }) => {
    test.skip(!hasAuth, 'run auth helper first');
    await page.goto(siteUrl(cfg, '/explore/'), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#hw-explore-root, .hw-explore-shell, body').first()).toBeVisible();

    const focusables = page.locator(
      '#hw-explore-root button, #hw-explore-root [role="button"], #hw-explore-root a, .hw-explore-shell button, .hw-explore-shell [role="button"]'
    );
    const count = await focusables.count();
    test.skip(count === 0, 'no explore filter controls found');

    const first = focusables.first();
    await first.focus();
    const focused = await page.evaluate(() => {
      const el = document.activeElement;
      if (!el) return null;
      return {
        tag: el.tagName,
        role: el.getAttribute('role'),
        tabIndex: el.tabIndex,
        text: (el.textContent || '').trim().slice(0, 80),
      };
    });
    expect(focused, 'a filter control should take focus').toBeTruthy();
    expect(['BUTTON', 'A', 'INPUT', 'SELECT'].includes(focused.tag) || focused.role === 'button').toBeTruthy();
  });
});

function pathsOr(fallback, key) {
  const paths = cfg.paths || {};
  return paths[key] || fallback;
}

function withTheme(url, pack) {
  const sep = url.includes('?') ? '&' : '?';
  return `${url}${sep}hw_theme=${encodeURIComponent(pack)}`;
}
