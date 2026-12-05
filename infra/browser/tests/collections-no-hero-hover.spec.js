// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;

/**
 * Trending #1 and Genre spotlight feature covers must not mount hover detail reveals.
 * Trending #1 keeps Hover A lift + ember shadow (details already sit beside the cover).
 * Side-rail / list cards keep overlays.
 */
test.describe("Collections hero covers have no hover reveal", () => {
  test("trending #1 and spotlight feature stay overlay-free on hover", async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".hw-coll-trending__cov .bk, .gfeat .bk", { timeout: 60_000 });

    const before = await page.evaluate(() => {
      const leadOv = document.querySelector(".hw-coll-trending__cov .ov");
      const featOv = document.querySelector(".gfeat .bk .ov");
      const railOv = document.querySelector(".gshelf .bk .ov, .rail-sec .bk .ov");
      return {
        leadHasOv: !!leadOv,
        featHasOv: !!featOv,
        railHasOv: !!railOv,
      };
    });

    expect(before.leadHasOv, "trending #1 must not mount .ov").toBe(false);
    expect(before.featHasOv, "spotlight feature must not mount .ov").toBe(false);
    expect(before.railHasOv, "rail cards keep .ov").toBe(true);

    await page.hover(".hw-coll-trending__cov .bk");
    await page.waitForTimeout(120);
    const leadAfter = await page.evaluate(() => {
      const ov = document.querySelector(".hw-coll-trending__cov .ov");
      const cov = document.querySelector(".hw-coll-trending__cov .cov");
      if (!cov) return null;
      const cs = getComputedStyle(cov);
      return {
        hasOv: !!ov,
        transform: cs.transform,
        shadow: cs.boxShadow,
      };
    });
    expect(leadAfter?.hasOv).toBe(false);
    // Hover A: lift + ember cast (not a frozen identity transform).
    expect(leadAfter?.transform === "none" || leadAfter?.transform === "matrix(1, 0, 0, 1, 0, 0)").toBe(false);
    expect(String(leadAfter?.shadow || "")).toMatch(/rgba?\(/i);

    await page.hover(".gfeat .bk");
    await page.waitForTimeout(120);
    const featAfter = await page.evaluate(() => {
      const ov = document.querySelector(".gfeat .bk .ov");
      return { hasOv: !!ov };
    });
    expect(featAfter.hasOv).toBe(false);
  });
});
