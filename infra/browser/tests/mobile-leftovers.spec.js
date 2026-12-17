// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');

const root = path.resolve(__dirname, '../../..');
const theme = path.join(root, 'wp-content/themes/kadence-child/CSS');
const frontend = path.join(root, 'frontend/src');

async function styles(page, files) {
  for (const file of files) {
    await page.addStyleTag({ path: file });
  }
}

async function expectTarget(locator) {
  const box = await locator.boundingBox();
  expect(box).not.toBeNull();
  expect(box.width, `${await locator.getAttribute('class')} width`).toBeGreaterThanOrEqual(44);
  expect(box.height, `${await locator.getAttribute('class')} height`).toBeGreaterThanOrEqual(44);
}

test.describe('Mobile leftover CSS', () => {
  test('phone controls and tab rows remain usable', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.setContent(`
      <body class="single-story hw-job-board-page">
        <div class="hw-feature-promo-strip"><a class="cbtn pri hw-feature-promo-strip__cta">Open guidebook</a></div>
        <div class="hw-story-page">
          <div class="hw-story-hero__cta"><button class="hw-status-btn cbtn">Want to Read</button></div>
          <div class="hw-story-hero__links"><a class="hw-story-link">Share</a></div>
          <nav class="hw-tabs">${['Contents', 'Reviews', 'About', 'Stats', 'Art', 'Lore', 'Community'].map(label => `<button>${label}</button>`).join('')}</nav>
          <div class="hw-tab-panel is-active" data-panel="chapters"><button class="hw-chapter-heart-count">1</button></div>
        </div>
        <div class="hw-qb md-jobs"><label class="md-search"><input type="search"></label><div class="jb-body"><h3><a>Job title</a></h3></div></div>
        <div class="hw-feed-app"><div class="m2f-s"><button class="cfol">Follow</button></div><a class="section-link">All</a></div>
        <div class="hw-library-app"><div class="hw-library-app__empty"><a class="hw-btn">Browse stories</a></div></div>
        <div class="hw-h3" data-hw-collections><div class="genre-seg">${['Fantasy', 'Romance', 'Science Fiction', 'Mystery', 'Adventure'].map(label => `<button>${label}</button>`).join('')}</div><button class="ch-btn fol">Follow</button></div>
        <div class="hw-explore-app"><div class="hw-h3"><div class="bk"><button class="wtr-pin">+</button></div></div></div>
      </body>`);
    await styles(page, [
      path.join(theme, 'tokens/hw-clay.css'),
      path.join(theme, 'tokens/hw-clay-components.css'),
      path.join(theme, 'HearthWriteStoryClayPage.css'),
      path.join(theme, 'HearthWriteQuestBoard.css'),
      path.join(theme, 'HearthWriteFeaturePromo.css'),
      path.join(theme, 'HearthWritePhone.css'),
      path.join(frontend, 'shared/h3/h3-components.css'),
      path.join(frontend, 'sections/explore/shelf/explore-shelf.css'),
      path.join(frontend, 'sections/collections/h3/collections-h3-layout.css'),
      path.join(frontend, 'sections/collections/h3/collections-h3-trending.css'),
      path.join(frontend, 'sections/feed/feed-app.css'),
      path.join(frontend, 'primitives/button.css'),
      path.join(frontend, 'sections/library/library-phone.css'),
    ]);
    for (const selector of [
      '.hw-feature-promo-strip__cta', '.hw-status-btn', '.hw-story-link',
      '.hw-chapter-heart-count', '.md-search input', '.jb-body h3 a',
      '.m2f-s .cfol', 'a.section-link', '.hw-library-app__empty .hw-btn',
      '.ch-btn.fol', '.wtr-pin',
    ]) {
      await expectTarget(page.locator(selector));
    }
    for (const selector of ['.hw-tabs', '.genre-seg']) {
      const bounds = await page.locator(selector).evaluate(el => {
        const parent = el.getBoundingClientRect();
        return [...el.children].map(child => {
          const box = child.getBoundingClientRect();
          return box.left >= parent.left && box.right <= parent.right;
        });
      });
      expect(bounds.every(Boolean), selector).toBeTruthy();
    }
  });

  test('feed reserves promo space once at phone and desktop widths', async ({ page }) => {
    await page.setContent('<body class="hw-social-react-feed hw-global-nav-active hw-feature-promo-active"><div class="hw-feed-app lib md"></div></body>');
    await styles(page, [path.join(theme, 'HearthWriteFeaturePromo.css'), path.join(frontend, 'sections/feed/feed-app.css')]);
    for (const [width, padding] of [[390, '8px'], [1440, '60px']]) {
      await page.setViewportSize({ width, height: 900 });
      await expect(page.locator('.hw-feed-app')).toHaveCSS('padding-top', padding);
    }
    await page.locator('body').evaluate(el => el.classList.remove('hw-feature-promo-active'));
    await expect(page.locator('.hw-feed-app')).toHaveCSS('padding-top', '8px');
  });

  test('reader progress sticks to the phone viewport edge', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.setContent('<body class="single-chapter"><div class="hw-chapter-reader hw-rd"><div class="hw-rd-top">Progress</div><main style="height:3000px">Prose</main></div></body>');
    await styles(page, [
      path.join(theme, 'HearthWriteReaderClay.css'),
      path.join(theme, 'HearthWritePhone.css'),
    ]);
    await page.evaluate(() => window.scrollTo(0, 500));
    await expect.poll(async () => (await page.locator('.hw-rd-top').boundingBox()).y).toBe(0);
  });
});
