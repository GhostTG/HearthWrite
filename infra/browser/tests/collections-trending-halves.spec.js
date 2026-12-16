// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const WIDTHS = [1440, 1920, 2560];
const TOL = 2;

/**
 * Trending tray: 1344px column, 756 | 48 | 540, 448px band,
 * #1 deboss 16px from the lead's right edge and 16px above the shelf.
 */
test.describe("Collections trending podium", () => {
  for (const width of WIDTHS) {
    test(`geometry at ${width}px`, async ({ page }) => {
      await page.setViewportSize({ width, height: 1080 });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".hct .lead", { timeout: 60_000 });
      await page.evaluate(() => {
        document.documentElement.setAttribute("data-theme", "dark");
        document.documentElement.setAttribute("data-hw-palette", "dark");
        document.documentElement.setAttribute("data-hw-scheme", "dark");
      });
      await page.waitForTimeout(200);

      const metrics = await page.evaluate(() => {
        const section = document.querySelector(".hct");
        const band = document.querySelector(".hct .band");
        const lead = document.querySelector(".hct .lead");
        const list = document.querySelector(".hct .list");
        const cov = document.querySelector(".hct .lead .cover");
        const rank = document.querySelector(".hct .lead .rank");
        const plank = document.querySelector(".hct .tray > .plank");
        const top = plank?.querySelector(".top");
        const next = section?.nextElementSibling;
        if (!section || !band || !lead || !list || !cov || !rank || !plank || !top) return null;
        const br = band.getBoundingClientRect();
        const lr = lead.getBoundingClientRect();
        const rr = list.getBoundingClientRect();
        const cr = cov.getBoundingClientRect();
        const rk = rank.getBoundingClientRect();
        const pr = plank.getBoundingClientRect();
        const tr = top.getBoundingClientRect();
        const nr = next ? next.getBoundingClientRect() : null;
        const row = document.querySelector(".hct .row");
        const rowRank = row?.querySelector(".rank");
        const thumb = row?.querySelector(".cover");
        return {
          band: { w: br.width, h: br.height },
          leadW: lr.width,
          listW: rr.width,
          gutter: rr.left - lr.right,
          cover: { w: cr.width, h: cr.height },
          panelRight: lr.right - rk.right,
          shelfGap: tr.top - rk.bottom,
          plankH: pr.height,
          topH: tr.height,
          flushL: Math.abs(pr.left - br.left),
          flushR: Math.abs(pr.right - br.right),
          rowH: row ? row.getBoundingClientRect().height : 0,
          rowRank: rowRank
            ? { w: rowRank.getBoundingClientRect().width, h: rowRank.getBoundingClientRect().height }
            : null,
          thumb: thumb
            ? { w: thumb.getBoundingClientRect().width, h: thumb.getBoundingClientRect().height }
            : null,
          nextTop: nr ? nr.top : null,
          plankBottom: pr.bottom,
          clip: getComputedStyle(top).clipPath,
        };
      });

      expect(metrics, "trending tray should render").not.toBeNull();
      expect(Math.abs(metrics.band.w - 1344)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.band.h - 448)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.leadW - 756)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.listW - 540)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.gutter - 48)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.cover.w - 268)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.cover.h - 402)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.panelRight - 16)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.shelfGap - 16)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.plankH - 28)).toBeLessThanOrEqual(TOL);
      expect(Math.abs(metrics.topH - 9)).toBeLessThanOrEqual(TOL);
      expect(metrics.flushL).toBeLessThanOrEqual(TOL);
      expect(metrics.flushR).toBeLessThanOrEqual(TOL);
      expect(metrics.clip === "none" || metrics.clip === "unset").toBe(true);
      if (metrics.rowH) expect(Math.abs(metrics.rowH - 112)).toBeLessThanOrEqual(TOL);
      if (metrics.rowRank) {
        expect(Math.abs(metrics.rowRank.w - 38)).toBeLessThanOrEqual(TOL);
        expect(Math.abs(metrics.rowRank.h - 46)).toBeLessThanOrEqual(TOL);
      }
      if (metrics.thumb) {
        expect(Math.abs(metrics.thumb.w - 64)).toBeLessThanOrEqual(TOL);
        expect(Math.abs(metrics.thumb.h - 96)).toBeLessThanOrEqual(TOL);
      }
      if (metrics.nextTop != null) {
        expect(Math.abs(metrics.nextTop - metrics.plankBottom - 30)).toBeLessThanOrEqual(TOL + 2);
      }
    });
  }
});
