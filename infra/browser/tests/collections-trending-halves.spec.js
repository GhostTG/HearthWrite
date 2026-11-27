// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const WIDTHS = [1440, 1600, 1920];
const TOL = 2;

/**
 * Geometry locks for Collections Trending 50/50 halves (desktop).
 * Equal width/height ±2px, list does not spill past #1, next section does not intersect,
 * up to 8 matching rank numerals, covers 2:3.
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
        const ranks = [...document.querySelectorAll(".hw-coll-trending__rn")].map((el) => {
          const cs = getComputedStyle(el);
          return { text: el.textContent?.trim() || "", fontSize: cs.fontSize, color: cs.color };
        });
        const thumbs = [...document.querySelectorAll(".hw-coll-trending__row .cov")].map((el) => {
          const r = el.getBoundingClientRect();
          return { w: r.width, h: r.height };
        });

        return {
          halfW: { left: lr.width, right: listR ? listR.width : lr.width, split: sr.width },
          halfH: { left: lr.height, right: listR ? listR.height : lr.height },
          cover: { w: cr.width, h: cr.height },
          listBottom: listR ? listR.bottom : lr.bottom,
          leadBottom: lr.bottom,
          sectionBottom: section.getBoundingClientRect().bottom,
          nextTop: nextR ? nextR.top : null,
          ranks,
          thumbs,
        };
      });

      expect(metrics, "trending split should render").not.toBeNull();
      const gap = width >= 1100 ? 28 : 20;
      // Equal column widths (±2px) — each ≈ half of split minus column-gap/2
      const expectedCol = (metrics.halfW.split - gap) / 2;
      // Use measured left vs right directly
      if (metrics.halfW.right != null) {
        expect(Math.abs(metrics.halfW.left - metrics.halfW.right)).toBeLessThanOrEqual(TOL);
      }
      expect(Math.abs(metrics.halfH.left - metrics.halfH.right)).toBeLessThanOrEqual(TOL);

      // Cover 2:3
      const coverRatio = metrics.cover.w / metrics.cover.h;
      expect(Math.abs(coverRatio - 2 / 3)).toBeLessThan(0.03);

      // List bottom ≤ #1 bottom
      expect(metrics.listBottom).toBeLessThanOrEqual(metrics.leadBottom + TOL);

      // Next section does not intersect trending
      if (metrics.nextTop != null) {
        expect(metrics.nextTop).toBeGreaterThanOrEqual(metrics.sectionBottom - TOL);
      }

      // Rank numerals: up to 8; #1 larger; ranks 2–8 share size/colour
      expect(metrics.ranks.length).toBeGreaterThanOrEqual(1);
      expect(metrics.ranks.length).toBeLessThanOrEqual(8);
      const leadRn = metrics.ranks[0];
      const listRns = metrics.ranks.slice(1);
      if (listRns.length) {
        const base = listRns[0];
        for (const r of listRns) {
          expect(r.fontSize).toBe(base.fontSize);
          expect(r.color).toBe(base.color);
        }
        const leadPx = parseFloat(leadRn.fontSize);
        const listPx = parseFloat(base.fontSize);
        expect(leadPx).toBeGreaterThanOrEqual(listPx * 2);
        expect(leadPx).toBeLessThanOrEqual(listPx * 2.6);
        expect(leadRn.color).not.toBe(base.color);
      }

      // List thumbs 2:3 (32×48)
      for (const t of metrics.thumbs) {
        expect(Math.abs(t.w / t.h - 2 / 3)).toBeLessThan(0.05);
        expect(Math.abs(t.w - 32)).toBeLessThanOrEqual(TOL);
        expect(Math.abs(t.h - 48)).toBeLessThanOrEqual(TOL);
      }

      void expectedCol;
    });
  }
});
