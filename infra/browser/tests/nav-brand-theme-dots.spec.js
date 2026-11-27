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

/**
 * Desktop: phone tabbar / Studio FAB / pseudos must not paint at 1440 in any palette.
 * @param {import('@playwright/test').Page} page
 * @param {string} theme
 */
async function assertDesktopTabbarHidden(page, theme) {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(`${base}/explore/`, { waitUntil: "networkidle" });
  await page.waitForSelector(".hw-explore-app, #hw-explore-root, .hw-h3, .hw-global-nav", { timeout: 20000 });
  await page.evaluate((t) => {
    document.documentElement.setAttribute("data-hw-palette", t);
    document.documentElement.setAttribute(
      "data-hw-scheme",
      t === "light" || t === "sepia" ? "light" : "dark",
    );
    document.querySelectorAll(".hw-h3-themes button, .hw-e7-themes button").forEach((btn) => {
      const label = (btn.getAttribute("aria-label") || "").toLowerCase();
      if (label === t) btn.click();
    });
  }, theme);
  await page.waitForTimeout(600);

  const report = await page.evaluate(() => {
    const sels = [".hw-phone-tabbar", ".hw-phone-tabbar__hump", ".hw-phone-tab", ".hw-phone-tab__studio-orb"];
    /** @type {Array<Record<string, unknown>>} */
    const offenders = [];
    for (const sel of sels) {
      document.querySelectorAll(sel).forEach((el, idx) => {
        const cs = getComputedStyle(el);
        const r = el.getBoundingClientRect();
        const before = getComputedStyle(el, "::before");
        const after = getComputedStyle(el, "::after");
        const painted =
          cs.display !== "none" &&
          cs.visibility !== "hidden" &&
          Number(cs.opacity) > 0 &&
          (r.width > 0 || r.height > 0);
        const beforePaint =
          before.content !== "none" &&
          before.display !== "none" &&
          before.visibility !== "hidden" &&
          Number(before.opacity || "1") > 0 &&
          before.width !== "0px" &&
          before.height !== "0px";
        const afterPaint =
          after.content !== "none" &&
          after.display !== "none" &&
          after.visibility !== "hidden" &&
          Number(after.opacity || "1") > 0 &&
          after.width !== "0px" &&
          after.height !== "0px";
        if (painted || beforePaint || afterPaint) {
          offenders.push({
            sel,
            idx,
            painted,
            beforePaint,
            afterPaint,
            display: cs.display,
            w: r.width,
            h: r.height,
          });
        }
      });
    }
    return { ok: offenders.length === 0, offenders };
  });

  expect(report, `desktop tabbar paint @1440 ${theme}: ${JSON.stringify(report)}`).toMatchObject({
    ok: true,
    offenders: [],
  });
}

test.describe("Desktop phone tabbar hidden", () => {
  for (const theme of ["dark", "ember", "light", "sepia"]) {
    test(`no tabbar/FAB paint @1440 ${theme}`, async ({ page }) => {
      await assertDesktopTabbarHidden(page, theme);
    });
  }
});
