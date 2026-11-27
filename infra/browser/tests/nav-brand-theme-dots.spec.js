// @ts-check
const { test, expect } = require("@playwright/test");

const base = process.env.HW_BASE_URL || "http://localhost/WordPressWebsite";

/**
 * Phone chrome: theme-switcher dots must be reachable and must never intersect
 * the Hearthwrite wordmark. On ≤720 they live in an in-page row, not the brand bar.
 * @param {import('@playwright/test').Page} page
 * @param {number} width
 */
async function assertNoBrandThemeOverlap(page, width) {
  await page.setViewportSize({ width, height: 844 });
  await page.goto(`${base}/explore/`, { waitUntil: "networkidle" });
  await page.waitForSelector(".hw-global-nav__brand, .hw-global-nav__brand-text", { timeout: 20000 });
  await page.waitForSelector(".hw-h3-themes", { timeout: 20000 });

  const result = await page.evaluate(() => {
    const brand =
      document.querySelector(".hw-global-nav__brand-text") ||
      document.querySelector(".hw-global-nav__brand");
    const host = document.querySelector(".hw-h3-themes-host");
    const dots = document.querySelector(".hw-h3-themes");
    if (!brand) return { ok: false, reason: "missing brand" };
    if (!dots) return { ok: false, reason: "missing theme dots" };

    const br = brand.getBoundingClientRect();
    const dr = dots.getBoundingClientRect();
    const hostDisplay = host ? getComputedStyle(host).display : "absent";
    const dotsDisplay = getComputedStyle(dots).display;

    /** @param {DOMRect} a @param {DOMRect} b */
    const intersects = (a, b) =>
      a.width > 0 &&
      a.height > 0 &&
      b.width > 0 &&
      b.height > 0 &&
      !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);

    const overlap = intersects(br, dr);
    const visible = dotsDisplay !== "none" && dr.width > 0 && dr.height > 0;
    const inNavActions = Boolean(dots.closest(".hw-global-nav__actions, .hw-site-header__right"));

    return {
      ok: visible && !overlap && !inNavActions,
      overlap,
      visible,
      inNavActions,
      hostDisplay,
      dotsDisplay,
      brand: { x: br.x, y: br.y, w: br.width, h: br.height },
      dots: { x: dr.x, y: dr.y, w: dr.width, h: dr.height },
    };
  });

  expect(result, `brand/theme check at ${width}px: ${JSON.stringify(result)}`).toMatchObject({
    ok: true,
    overlap: false,
    visible: true,
    inNavActions: false,
  });
}

test.describe("Phone nav brand vs theme dots", () => {
  for (const width of [360, 390, 430]) {
    test(`theme dots visible, no wordmark intersection @${width}`, async ({ page }) => {
      await assertNoBrandThemeOverlap(page, width);
    });
  }
});
