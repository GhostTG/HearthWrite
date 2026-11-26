// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;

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
      const tol = 1.5;
      if (ir.width < cr.width - tol || ir.height < cr.height - tol) {
        if (ir.width < cr.width * 0.92 || ir.height < cr.height * 0.92) {
          clips.push({ w: cr.width, h: cr.height, iw: ir.width, ih: ir.height });
        }
      }
    });
    return { missing: false, clips };
  }, sel);
  expect(bad.missing, `section ${sel} should exist`).toBe(false);
  expect(bad.clips, `clipped covers in ${sel}`).toEqual([]);
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {number} minFull
 */
async function assertSpotlightWholeCovers(page, minFull) {
  const metrics = await page.evaluate((minFull) => {
    const rail = document.querySelector(".spot8a .gshelf .rail");
    if (!rail) return { ok: false, reason: "no rail", full: 0, partial: [], gapPx: 999 };
    rail.scrollLeft = 0;
    const rr = rail.getBoundingClientRect();
    const books = [...rail.querySelectorAll(".rail-track .books > .bk")];
    let full = 0;
    const partial = [];
    for (const bk of books) {
      const br = bk.getBoundingClientRect();
      const overlaps = br.right > rr.left + 2 && br.left < rr.right - 2;
      if (!overlaps) continue;
      const fully = br.left >= rr.left - 1 && br.right <= rr.right + 1;
      if (fully) full += 1;
      else partial.push({ leftGap: br.left - rr.left, rightGap: rr.right - br.right });
    }
    const stage = document.querySelector(".spot8a .gstage");
    const shelf = document.querySelector(".spot8a .gshelf");
    const gapPx = stage && shelf ? shelf.getBoundingClientRect().left - stage.getBoundingClientRect().right : 999;
    const need = Math.min(minFull, books.length);
    return {
      ok: partial.length === 0 && full >= need && gapPx <= 36,
      full,
      partial,
      gapPx,
      need,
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
  for (const width of [1920, 1440, 390]) {
    test(`spotlight rail and leaders at ${width}px`, async ({ page }) => {
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".spot8a", { timeout: 60_000 });
      const height = width === 1920 ? 1080 : width === 1440 ? 900 : 844;
      await page.setViewportSize({ width, height });
      await applyPalette(page, "dark");

      await assertCoversUnclipped(page, ".spot8a");
      if (width >= 1440) {
        await assertSpotlightWholeCovers(page, width >= 1920 ? 5 : 4);
      }

      const localTest = await page.locator(".hw-h3").getByText(/\[LOCAL TEST\]/i).count();
      expect(localTest, "LOCAL TEST stories must not appear on Collections").toBe(0);

      await page.waitForSelector(".leaders .lseg", { timeout: 30_000 });
      const leaders = page.locator(".leaders .lgrid .lseg");
      await expect(leaders).toHaveCount(4);
      await assertCoversUnclipped(page, ".leaders");

      if (width >= 1101) {
        const cols = await page.evaluate(() => {
          const grid = document.querySelector(".leaders .lgrid");
          if (!grid) return 0;
          return getComputedStyle(grid).gridTemplateColumns.split(" ").filter(Boolean).length;
        });
        expect(cols).toBe(4);
      }
    });
  }

  test("trending unchanged (develop 9c chart markup present)", async ({ page }) => {
    await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".tra9c .l9c", { timeout: 60_000 });
    const legacy = await page.evaluate(() => ({
      has9c: !!document.querySelector(".tra9c .l9c"),
      has10c: !!document.querySelector(".tr10c, .c10-lead"),
    }));
    expect(legacy.has9c).toBe(true);
    expect(legacy.has10c).toBe(false);
  });
});