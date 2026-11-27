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
 * Sample RGB from a PNG screenshot buffer (pngjs).
 * @param {Buffer} buf
 * @param {number} x
 * @param {number} y
 */
function samplePngRgb(buf, x, y) {
  // Lazy require so missing pngjs fails only these tests.
  // eslint-disable-next-line global-require
  const { PNG } = require("pngjs");
  const png = PNG.sync.read(buf);
  const sx = Math.max(0, Math.min(png.width - 1, Math.round(x)));
  const sy = Math.max(0, Math.min(png.height - 1, Math.round(y)));
  const i = (png.width * sy + sx) << 2;
  return { r: png.data[i], g: png.data[i + 1], b: png.data[i + 2], x: sx, y: sy };
}

/** @param {{r:number,g:number,b:number}} a @param {{r:number,g:number,b:number}} b */
function rgbDist(a, b) {
  return Math.abs(a.r - b.r) + Math.abs(a.g - b.g) + Math.abs(a.b - b.b);
}

/**
 * Explore page canvas must be one continuous surface (no inset band).
 * Samples real screenshot pixels at gutter, centre, and just below the header.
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

  const meta = await page.evaluate(() => {
    const app = document.querySelector(".hw-explore-app");
    const cs = app ? getComputedStyle(app) : null;
    const nav = document.querySelector(".hw-global-nav__link, .hw-global-nav a");
    const lane = document.querySelector(".hw-e7-lanes button:not(.is-on)");
    const filter = document.querySelector(".hw-e7-fbtn");
    const header = document.querySelector(".hw-site-header, .hw-global-nav");
    const hr = header ? header.getBoundingClientRect() : { bottom: 68 };
    const glow = document.querySelector(".hw-e7-glow, .hw-e7-grain, .hw-e7-page > .grain, .hw-h3 > .grain");
    let glowPaint = false;
    if (glow) {
      const gcs = getComputedStyle(glow);
      glowPaint = gcs.display !== "none" && parseFloat(gcs.opacity || "1") > 0.01;
    }
    return {
      padL: cs ? cs.paddingLeft : null,
      padR: cs ? cs.paddingRight : null,
      navColor: nav ? getComputedStyle(nav).color : null,
      laneColor: lane ? getComputedStyle(lane).color : null,
      filterColor: filter ? getComputedStyle(filter).color : null,
      headerBottom: Math.round(hr.bottom),
      grain: glowPaint,
    };
  });

  // Hide shelves/toolbars and mute legal body::before noise so samples are the solid canvas.
  await page.addStyleTag({
    content:
      "body::before,html::before{opacity:0!important;background:none!important}.hw-e7-ctl,.hw-e7-tools,.hw-e7-sel,.hw-e7-grid,.hw-e7-shelf,.hw-e7-books,.hw-e7-promos,.hw-e7-pager,.bk,.plank,.cap,select,input,label{visibility:hidden!important}",
  });
  await page.waitForTimeout(100);

  const shot = await page.screenshot({ type: "png" });
  const H = 900;
  const belowHeaderY = Math.min(H - 2, Math.max(meta.headerBottom + 24, 100));
  const midY = Math.floor(H / 2);
  const gutter = samplePngRgb(shot, 10, midY);
  const center = samplePngRgb(shot, Math.floor(width / 2), midY);
  const belowHeader = samplePngRgb(shot, Math.floor(width / 2), belowHeaderY);
  const gutterTop = samplePngRgb(shot, 10, belowHeaderY);

  expect(
    meta.padL,
    `explore-app pad-left must be 0 (was stage-pad inset): ${JSON.stringify(meta)}`,
  ).toBe("0px");
  expect(meta.padR).toBe("0px");
  expect(meta.grain, "page grain band must be removed").toBe(false);

  // Solid canvas: gutter == centre (body::before muted above). Inset bands were 15–18 ΔRGB.
  expect(
    rgbDist(gutter, center),
    `pixel gutter vs centre @${width} ${theme}: ${JSON.stringify({ gutter, center })}`,
  ).toBeLessThanOrEqual(2);
  expect(
    rgbDist(gutterTop, belowHeader),
    `pixel below-header gutter vs centre @${width} ${theme}: ${JSON.stringify({ gutterTop, belowHeader })}`,
  ).toBeLessThanOrEqual(2);

  // Dark / ember: nav + inactive chips must not be near-black on dark canvas.
  if (theme === "dark" || theme === "ember") {
    const parseRgb = (c) => {
      const m = String(c || "").match(/(\d+)[,\s]+(\d+)[,\s]+(\d+)/);
      return m ? [Number(m[1]), Number(m[2]), Number(m[3])] : [0, 0, 0];
    };
    const lum = (c) => {
      const [r, g, b] = parseRgb(c);
      return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    expect(lum(meta.navColor), `nav ink too dark @${theme}: ${meta.navColor}`).toBeGreaterThan(140);
    expect(lum(meta.laneColor), `lane ink too dark @${theme}: ${meta.laneColor}`).toBeGreaterThan(100);
    expect(lum(meta.filterColor), `filter ink too dark @${theme}: ${meta.filterColor}`).toBeGreaterThan(140);
  }
}

test.describe("Explore continuous page canvas", () => {
  for (const theme of ["dark", "ember", "light", "sepia"]) {
    for (const width of [1440, 1920]) {
      test(`screenshot pixels continuous @${width} ${theme}`, async ({ page }) => {
        await assertExploreCanvasContinuous(page, theme, width);
      });
    }
  }
});
