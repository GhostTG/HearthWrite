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
  const slug = await page.evaluate((minRail) => {
    const root = document.querySelector(".spot8a");
    if (!root) return "";
    const tabs = [...root.querySelectorAll('.gtabs button[role="tab"]')];
    let best = { slug: "", n: -1 };
    for (const tab of tabs) {
      tab.click();
      const feat = root.querySelector(".gfeat .bk");
      const featTitle = feat?.querySelector("img, .ccov b")?.getAttribute("alt")
        || feat?.querySelector(".ccov b")?.textContent
        || "";
      void featTitle;
      const books = root.querySelectorAll(".gshelf .rail-track .books > .bk");
      const n = books.length;
      const id = tab.getAttribute("id") || "";
      const s = id.replace(/^gt-/, "");
      if (n > best.n) best = { slug: s, n };
    }
    if (best.n < minRail) return "";
    const win = tabs.find((t) => (t.getAttribute("id") || "").replace(/^gt-/, "") === best.slug);
    win?.click();
    return best.slug;
  }, minRail);
  expect(slug, `need a genre with ≥${minRail} rail stories`).not.toBe("");
  await page.waitForTimeout(120);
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
 * Fully visible rail covers vs rail viewport (getBoundingClientRect).
 * @param {import('@playwright/test').Page} page
 * @param {number} minFull hard minimum — genre must supply enough stories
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
    for (const bk of books) {
      const br = bk.getBoundingClientRect();
      const overlaps = br.right > rr.left + 2 && br.left < rr.right - 2;
      if (!overlaps) continue;
      const fully = br.left >= rr.left - 1.5 && br.right <= rr.right + 1.5;
      if (fully) full += 1;
      else partial.push({ left: br.left - rr.left, right: rr.right - br.right, w: br.width });
    }
    const fr = feat.getBoundingClientRect();
    const sr = shelf.getBoundingClientRect();
    const panel = document.querySelector(".spot8a .gpanel");
    const pr = panel ? panel.getBoundingClientRect() : null;
    const gapPx = sr.left - fr.right;
    const featPct = pr && pr.width ? (fr.width / pr.width) * 100 : 0;
    const shelfPct = pr && pr.width ? (sr.width / pr.width) * 100 : 0;
    return {
      ok:
        books.length >= minFull &&
        partial.length === 0 &&
        full >= minFull &&
        gapPx <= 28 &&
        featPct >= 32 &&
        featPct <= 48 &&
        shelfPct >= 50,
      full,
      books: books.length,
      partial,
      gapPx,
      featPct: Math.round(featPct * 10) / 10,
      shelfPct: Math.round(shelfPct * 10) / 10,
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
  for (const width of [1920, 1440, 390]) {
    test(`spotlight rail and leaders at ${width}px`, async ({ page }) => {
      await page.setViewportSize({
        width,
        height: width === 1920 ? 1080 : width === 1440 ? 900 : 844,
      });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".spot8a", { timeout: 60_000 });
      await applyPalette(page, "dark");

      if (width >= 1440) {
        const minFull = width >= 1920 ? 5 : 4;
        await selectGenreWithEnoughRailStories(page, minFull);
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
    await page.setViewportSize({ width: 1440, height: 900 });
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
