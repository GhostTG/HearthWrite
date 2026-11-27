// @ts-check
const { test, expect } = require("@playwright/test");

const base = process.env.HW_BASE_URL || "http://localhost/WordPressWebsite";

/**
 * Phone chrome: theme-switcher dots must never intersect the Hearthwrite wordmark.
 * @param {import('@playwright/test').Page} page
 * @param {number} width
 */
async function assertNoBrandThemeOverlap(page, width) {
  await page.setViewportSize({ width, height: 844 });
  await page.goto(`${base}/explore/`, { waitUntil: "networkidle" });
  await page.waitForSelector(".hw-global-nav__brand, .hw-global-nav__brand-text", { timeout: 20000 });

  const result = await page.evaluate(() => {
    const brand =
      document.querySelector(".hw-global-nav__brand-text") ||
      document.querySelector(".hw-global-nav__brand");
    const host = document.querySelector(".hw-h3-themes-host");
    const dots = document.querySelector(".hw-h3-themes");
    if (!brand) return { ok: false, reason: "missing brand" };

    const br = brand.getBoundingClientRect();
    const hostDisplay = host ? getComputedStyle(host).display : "absent";
    const dotsDisplay = dots ? getComputedStyle(dots).display : "absent";

    /** @param {DOMRect} a @param {DOMRect} b */
    const intersects = (a, b) =>
      a.width > 0 &&
      a.height > 0 &&
      b.width > 0 &&
      b.height > 0 &&
      !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);

    let overlap = false;
    if (host && hostDisplay !== "none") {
      overlap = overlap || intersects(br, host.getBoundingClientRect());
    }
    if (dots && dotsDisplay !== "none") {
      overlap = overlap || intersects(br, dots.getBoundingClientRect());
    }

    return {
      ok: !overlap && (hostDisplay === "none" || hostDisplay === "absent"),
      overlap,
      hostDisplay,
      dotsDisplay,
      brand: { x: br.x, y: br.y, w: br.width, h: br.height },
    };
  });

  expect(result, `brand/theme overlap at ${width}px: ${JSON.stringify(result)}`).toMatchObject({
    ok: true,
    overlap: false,
  });
}

test.describe("Phone nav brand vs theme dots", () => {
  for (const width of [360, 390, 430]) {
    test(`no wordmark/theme-dot intersection @${width}`, async ({ page }) => {
      await assertNoBrandThemeOverlap(page, width);
    });
  }
});
