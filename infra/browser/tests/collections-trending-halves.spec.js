// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const WIDTHS = [1440, 1600, 1920];
const TOL = 2;

/**
 * Geometry locks for Collections Trending (cinematic round 3 A).
 * 7fr/5fr split, list height matches #1 cover, corner rank tabs (not numerals),
 * up to 5 stories (lead + ranks 2–5), covers 2:3.
 */
test.describe("Collections trending equal halves", () => {
  for (const width of WIDTHS) {
    test(`geometry at ${width}px`, async ({ page }) => {
      await page.setViewportSize({ width, height: 1080 });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".hw-coll-trending__split", { timeout: 60_000 });
      await page.waitForTimeout(250);

      const metrics = await page.evaluate(() => {
        const section = document.querySelector(".hw-coll-trending");
        const split = document.querySelector(".hw-coll-trending__split");
        const lead = document.querySelector(".hw-coll-trending__lead");
        const list = document.querySelector(".hw-coll-trending__list");
        const cov = document.querySelector(".hw-coll-trending__cov");
        const next = section?.nextElementSibling;
        if (!section || !split || !lead || !cov) return null;

        const sr = split.getBoundingClientRect();
        const lr = lead.getBoundingClientRect();
        const cr = cov.getBoundingClientRect();
        const listR = list ? list.getBoundingClientRect() : null;
        const nextR = next ? next.getBoundingClientRect() : null;
        const ranks = [...document.querySelectorAll(".hw-coll-trending .bk .rk")].map((el) =>
          el.textContent?.trim() || "",
        );
        const thumbs = [...document.querySelectorAll(".hw-coll-trending__row .cov")].map((el) => {
          const r = el.getBoundingClientRect();
          return { w: r.width, h: r.height };
        });
        const bigNums = document.querySelectorAll(".hw-coll-trending__rn").length;

        return {
          halfW: { left: lr.width, right: listR ? listR.width : 0, split: sr.width },
          halfH: { left: lr.height, right: listR ? listR.height : lr.height, cover: cr.height },
          cover: { w: cr.width, h: cr.height },
          listBottom: listR ? listR.bottom : lr.bottom,
          leadBottom: lr.bottom,
          coverBottom: cr.bottom,
          sectionBottom: section.getBoundingClientRect().bottom,
          nextTop: nextR ? nextR.top : null,
          ranks,
          thumbs,
          bigNums,
        };
      });

      expect(metrics, "trending split should render").not.toBeNull();

      // Cover 2:3 (~280×420)
      const coverRatio = metrics.cover.w / metrics.cover.h;
      expect(Math.abs(coverRatio - 2 / 3)).toBeLessThan(0.03);
      expect(metrics.cover.w).toBeGreaterThanOrEqual(250);

      // List height matches cover (±2px) when a list is present
      if (metrics.halfW.right > 0) {
        expect(Math.abs(metrics.halfH.right - metrics.halfH.cover)).toBeLessThanOrEqual(TOL);
        // 7fr/5fr: lead wider than list
        expect(metrics.halfW.left).toBeGreaterThan(metrics.halfW.right);
        expect(metrics.listBottom).toBeLessThanOrEqual(metrics.coverBottom + TOL);
      }

      // Next section does not intersect trending
      if (metrics.nextTop != null) {
        expect(metrics.nextTop).toBeGreaterThanOrEqual(metrics.sectionBottom - TOL);
      }

      // Corner rank tabs only — no big numerals
      expect(metrics.bigNums).toBe(0);
      expect(metrics.ranks.length).toBeGreaterThanOrEqual(1);
      expect(metrics.ranks.length).toBeLessThanOrEqual(5);
      expect(metrics.ranks[0]).toBe("1");

      // List thumbs 2:3 (~56×84)
      for (const t of metrics.thumbs) {
        expect(Math.abs(t.w / t.h - 2 / 3)).toBeLessThan(0.05);
        expect(t.w).toBeGreaterThanOrEqual(50);
        expect(t.w).toBeLessThanOrEqual(62);
      }
    });
  }
});
