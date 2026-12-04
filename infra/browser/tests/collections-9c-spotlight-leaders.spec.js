// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;

/**
 * Click the genre tab whose panel has the most secondary rail stories.
 * @param {import('@playwright/test').Page} page
 * @param {number} minRail
 */
async function selectGenreWithEnoughRailStories(page, minRail) {
  const tabs = page.locator('.spot8a .gtabs button[role="tab"]');
  const count = await tabs.count();
  expect(count, "genre tabs").toBeGreaterThan(0);
  let best = { index: -1, n: -1, slug: "" };
  for (let i = 0; i < count; i++) {
    await tabs.nth(i).click();
    await expect(tabs.nth(i)).toHaveAttribute("aria-selected", "true");
    const n = await page.locator(".spot8a .gshelf .rail-track .books > .bk").count();
    const id = (await tabs.nth(i).getAttribute("id")) || "";
    const slug = id.replace(/^gt-/, "");
    if (n > best.n) best = { index: i, n, slug };
  }
  expect(best.n, `need a genre with ≥${minRail} rail stories (best=${best.n})`).toBeGreaterThanOrEqual(minRail);
  await tabs.nth(best.index).click();
  await expect(tabs.nth(best.index)).toHaveAttribute("aria-selected", "true");
  await page.waitForTimeout(80);
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} sel
 */
async function assertCoversUnclipped(page, sel) {
  const bad = await page.evaluate((rootSel) => {
    const root = document.querySelector(rootSel);
    if (!root) return { missing: true, clips: [] };
    const clips = [];
    root.querySelectorAll(".bk .cov img, .bk .cov .ccov").forEach((img) => {
      const cover = img.closest(".cov");
      if (!cover) return;
      const ir = img.getBoundingClientRect();
      const cr = cover.getBoundingClientRect();
      if (ir.width < cr.width * 0.92 || ir.height < cr.height * 0.92) {
        clips.push({ w: cr.width, h: cr.height, iw: ir.width, ih: ir.height });
      }
    });
    return { missing: false, clips };
  }, sel);
  expect(bad.missing, `section ${sel} should exist`).toBe(false);
  expect(bad.clips, `clipped covers in ${sel}`).toEqual([]);
}

/**
 * Feature cover must not intersect title, synopsis, stats, or Follow.
 * @param {import('@playwright/test').Page} page
 */
async function assertFeatureNoOverlap(page) {
  const hit = await page.evaluate(() => {
    const intersects = (a, b) =>
      !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);

    const cover = document.querySelector(".spot8a .gfeat .bk .cov");
    if (!cover) return { ok: false, reason: "missing cover" };
    const cr = cover.getBoundingClientRect();
    const checks = [
      [".gcopy .gt", "title"],
      [".gcopy .syn", "synopsis"],
      [".gcopy .strk", "stats"],
      [".gcopy .gact", "follow"],
      [".gcopy .who", "author"],
    ];
    const overlaps = [];
    for (const [sel, name] of checks) {
      const el = document.querySelector(`.spot8a ${sel}`);
      if (!el) continue;
      const r = el.getBoundingClientRect();
      if (r.width < 2 || r.height < 2) continue;
      if (intersects(cr, r)) {
        overlaps.push({
          name,
          cover: { l: cr.left, r: cr.right, t: cr.top, b: cr.bottom },
          el: { l: r.left, r: r.right, t: r.top, b: r.bottom },
        });
      }
    }
    const stage = document.querySelector(".spot8a .gstage");
    const disp = stage ? getComputedStyle(stage).display : "";
    return { ok: overlaps.length === 0, overlaps, stageDisplay: disp, coverW: Math.round(cr.width) };
  });
  expect(hit.ok, JSON.stringify(hit)).toBe(true);
}

/**
 * Hard lock: every rail cover that intersects the rail clip must be fully inside it.
 * No mid-cover peeks. Kit size stays fixed; rail width = N whole covers.
 * @param {import('@playwright/test').Page} page
 * @param {number} minFull
 */
async function assertSpotlightWholeCovers(page, minFull) {
  const metrics = await page.evaluate((minFull) => {
    const rail = document.querySelector(".spot8a .gshelf .rail");
    const feat = document.querySelector(".spot8a .gfeat");
    const shelf = document.querySelector(".spot8a .gshelf");
    if (!rail || !feat || !shelf) {
      return { ok: false, reason: "missing nodes", full: 0, books: 0, gapPx: 999, featPct: 0, shelfPct: 0 };
    }
    rail.scrollLeft = 0;
    const rr = rail.getBoundingClientRect();
    const books = [...rail.querySelectorAll(".rail-track .books > .bk")];
    let full = 0;
    const partial = [];
    const widths = [];
    for (const bk of books) {
      const br = bk.getBoundingClientRect();
      widths.push(Math.round(br.width));
      const overlaps = br.right > rr.left + 1 && br.left < rr.right - 1;
      if (!overlaps) continue;
      const fully = br.left >= rr.left - 1 && br.right <= rr.right + 1;
      if (fully) full += 1;
      else partial.push({ left: br.left - rr.left, right: br.right - rr.right, w: br.width });
    }
    const capsPartial = [];
    for (const cap of rail.querySelectorAll(".rail-track .caps > .cap")) {
      const cr = cap.getBoundingClientRect();
      const overlaps = cr.right > rr.left + 1 && cr.left < rr.right - 1;
      if (!overlaps) continue;
      const fully = cr.left >= rr.left - 1 && cr.right <= rr.right + 1;
      if (!fully) capsPartial.push({ left: cr.left - rr.left, right: cr.right - rr.right });
    }
    const fr = feat.getBoundingClientRect();
    const sr = shelf.getBoundingClientRect();
    const panel = document.querySelector(".spot8a .gpanel");
    const pr = panel ? panel.getBoundingClientRect() : null;
    const gapPx = sr.left - fr.right;
    const featPct = pr && pr.width ? (fr.width / pr.width) * 100 : 0;
    const shelfPct = pr && pr.width ? (sr.width / pr.width) * 100 : 0;
    const kitOk = widths.length === 0 || widths.every((w) => w >= 96 && w <= 130);
    const spotVis = parseFloat(getComputedStyle(shelf).getPropertyValue("--spot-vis")) || 0;
    return {
      ok:
        books.length >= minFull &&
        partial.length === 0 &&
        capsPartial.length === 0 &&
        full >= minFull &&
        full === Math.min(books.length, Math.floor(spotVis) || full) &&
        gapPx <= 28 &&
        featPct >= 32 &&
        featPct <= 48 &&
        shelfPct >= 50 &&
        kitOk,
      full,
      books: books.length,
      partial,
      capsPartial,
      gapPx,
      featPct: Math.round(featPct * 10) / 10,
      shelfPct: Math.round(shelfPct * 10) / 10,
      spotVis,
      widths: widths.slice(0, 8),
      minFull,
    };
  }, minFull);
  expect(metrics.ok, JSON.stringify(metrics)).toBe(true);
}

async function applyPalette(page, palette) {
  const scheme = palette === "light" || palette === "sepia" ? "light" : "dark";
  await page.evaluate(
    ({ p, s }) => {
      document.documentElement.setAttribute("data-hw-palette", p);
      document.documentElement.setAttribute("data-hw-scheme", s);
    },
    { p: palette, s: scheme },
  );
}

test.describe("Collections H3 spotlight and stat leaders", () => {
  for (const width of [1920, 1600, 1440, 390]) {
    test(`spotlight rail and leaders at ${width}px`, async ({ page }) => {
      await page.setViewportSize({
        width,
        height: width >= 1920 ? 1080 : width >= 1440 ? 900 : 844,
      });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".spot8a", { timeout: 60_000 });
      await applyPalette(page, "dark");

      if (width >= 1440) {
        const minFull = width >= 1920 ? 5 : 4;
        await selectGenreWithEnoughRailStories(page, minFull);
        await page.waitForFunction(() => {
          const shelf = document.querySelector(".spot8a .gshelf");
          if (!shelf) return false;
          const n = parseFloat(getComputedStyle(shelf).getPropertyValue("--spot-vis"));
          return Number.isFinite(n) && n >= 1;
        });
        await assertFeatureNoOverlap(page);
        await assertSpotlightWholeCovers(page, minFull);
      } else {
        await page.locator(".spot8a").scrollIntoViewIfNeeded();
      }

      await assertCoversUnclipped(page, ".spot8a");

      const localTest = await page.locator(".hw-h3").getByText(/\[LOCAL TEST\]/i).count();
      expect(localTest, "LOCAL TEST stories must not appear on Collections").toBe(0);

      await page.waitForSelector(".leaders .lseg", { timeout: 30_000 });
      const leaders = page.locator(".leaders .lgrid .lseg");
      await expect(leaders).toHaveCount(4);
      await assertCoversUnclipped(page, ".leaders");

      if (width >= 1181) {
        const cols = await page.evaluate(() => {
          const grid = document.querySelector(".leaders .lgrid");
          if (!grid) return 0;
          return getComputedStyle(grid).gridTemplateColumns.split(" ").filter(Boolean).length;
        });
        expect(cols).toBe(4);
      } else if (width <= 1180) {
        const cols = await page.evaluate(() => {
          const grid = document.querySelector(".leaders .lgrid");
          if (!grid) return 0;
          return getComputedStyle(grid).gridTemplateColumns.split(" ").filter(Boolean).length;
        });
        expect(cols).toBe(2);
      }
    });
  }

  test("trending uses semantic halves (no legacy 9c/10c chart)", async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".hw-coll-trending__split", { timeout: 60_000 });
    const state = await page.evaluate(() => ({
      hasSemantic: !!document.querySelector(".hw-coll-trending__split .hw-coll-trending__lead"),
      has9c: !!document.querySelector(".tra9c .l9c, .tr8.tr8a"),
      has10c: !!document.querySelector(".tr10c, .c10-lead"),
      ranks: document.querySelectorAll(".hw-coll-trending .bk .rk").length,
      bigNums: document.querySelectorAll(".hw-coll-trending__rn").length,
    }));
    expect(state.hasSemantic).toBe(true);
    expect(state.has9c).toBe(false);
    expect(state.has10c).toBe(false);
    expect(state.bigNums).toBe(0);
    expect(state.ranks).toBeGreaterThanOrEqual(1);
    expect(state.ranks).toBeLessThanOrEqual(5);
  });
});
