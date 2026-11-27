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
 * Desktop: phone tabbar / Studio FAB / pseudos must not paint (display:none, zero box).
 * @param {import('@playwright/test').Page} page
 * @param {string} theme
 * @param {number} width
 */
async function assertDesktopTabbarHidden(page, theme, width) {
  await page.setViewportSize({ width, height: 900 });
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
        const box = r.width > 0.5 || r.height > 0.5;
        const painted = cs.display !== "none" || box;
        const beforePaint =
          before.content !== "none" &&
          before.display !== "none" &&
          (parseFloat(before.width) > 0.5 || parseFloat(before.height) > 0.5);
        const afterPaint =
          after.content !== "none" &&
          after.display !== "none" &&
          (parseFloat(after.width) > 0.5 || parseFloat(after.height) > 0.5);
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

  expect(report, `desktop tabbar paint @${width} ${theme}: ${JSON.stringify(report)}`).toMatchObject({
    ok: true,
    offenders: [],
  });
}

test.describe("Desktop phone tabbar hidden", () => {
  for (const theme of ["dark", "ember", "light", "sepia"]) {
    for (const width of [1440, 1920]) {
      test(`no tabbar/FAB paint @${width} ${theme}`, async ({ page }) => {
        await assertDesktopTabbarHidden(page, theme, width);
      });
    }
  }
});

/**
 * Explore page canvas must be one continuous surface (no inset band / glow wash).
 * Samples the opaque page background at gutter vs centre; equal in all 4 themes.
 * @param {import('@playwright/test').Page} page
 * @param {string} theme
 * @param {number} width
 */
async function assertExploreCanvasContinuous(page, theme, width) {
  await page.setViewportSize({ width, height: 900 });
  await page.goto(`${base}/explore/`, { waitUntil: "networkidle" });
  await page.waitForSelector(".hw-explore-app, #hw-explore-root, .hw-e7-page, .hw-h3", {
    timeout: 20000,
  });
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
  await page.waitForTimeout(500);

  const report = await page.evaluate(() => {
    const W = window.innerWidth;
    const H = window.innerHeight;
    /** Content paint (covers, planks, chrome widgets) is not the page canvas. */
    const isContent = (el) => {
      if (!(el instanceof Element)) return true;
      return Boolean(
        el.closest(
          [
            ".bk",
            ".plank",
            ".cap",
            ".hw-e7-shelf",
            ".hw-e7-books",
            ".hw-e7-grid",
            ".hw-e7-head",
            ".hw-e7-qbar",
            ".hw-e7-lanes",
            ".hw-e7-meta",
            ".hw-h3-themes",
            ".hw-global-nav",
            ".hw-site-header",
            ".hw-phone-tabbar",
            "#wpadminbar",
            "img",
            "button",
            "a",
            "input",
            "select",
          ].join(","),
        ),
      );
    };
    /** @param {number} x @param {number} y */
    const pageCanvasBg = (x, y) => {
      const stack = document.elementsFromPoint(x, y);
      for (const el of stack) {
        if (isContent(el)) continue;
        const cs = getComputedStyle(el);
        const bg = cs.backgroundColor;
        if (bg && bg !== "rgba(0, 0, 0, 0)" && bg !== "transparent") {
          return { bg, tag: el.tagName, cls: String(el.className || "").slice(0, 60) };
        }
      }
      const body = getComputedStyle(document.body).backgroundColor;
      return { bg: body, tag: "BODY", cls: "fallback" };
    };
    const glow = document.querySelector(".hw-e7-page > .glow, .glow, .hw-e7-glow");
    let glowPaint = false;
    if (glow) {
      const cs = getComputedStyle(glow);
      const r = glow.getBoundingClientRect();
      glowPaint =
        cs.display !== "none" &&
        cs.visibility !== "hidden" &&
        parseFloat(cs.opacity || "1") > 0.01 &&
        (cs.backgroundImage || "") !== "none" &&
        (r.width > 0.5 || r.height > 0.5);
    }
    const gutter = pageCanvasBg(16, Math.floor(H * 0.42));
    const center = pageCanvasBg(Math.floor(W / 2), Math.floor(H * 0.42));
    const html = getComputedStyle(document.documentElement);
    const body = getComputedStyle(document.body);
    const h3 = html.getPropertyValue("--h3-bg").trim();
    const chrome = html.getPropertyValue("--hw-chrome-canvas").trim();
    const feBg = html.getPropertyValue("--hw-fe-bg").trim();
    const feCanvas = html.getPropertyValue("--hw-fe-canvas").trim();
    return {
      gutter,
      center,
      equal: gutter.bg === center.bg,
      glowPaint,
      bodyBg: body.backgroundColor,
      htmlBg: html.backgroundColor,
      tokensAligned:
        Boolean(h3) &&
        chrome === h3 &&
        feBg === h3 &&
        // fe-canvas must be solid page token (no radial gradient wash)
        feCanvas === h3,
    };
  });

  expect(report, `explore canvas @${width} ${theme}: ${JSON.stringify(report)}`).toMatchObject({
    equal: true,
    glowPaint: false,
    tokensAligned: true,
  });
  expect(report.gutter.bg).toBe(report.center.bg);
  expect(report.bodyBg).toBe(report.htmlBg);
}

test.describe("Explore continuous page canvas", () => {
  for (const theme of ["dark", "ember", "light", "sepia"]) {
    for (const width of [1440, 1920]) {
      test(`gutter == centre bg @${width} ${theme}`, async ({ page }) => {
        await assertExploreCanvasContinuous(page, theme, width);
      });
    }
  }
});
