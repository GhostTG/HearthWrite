// @ts-check
const { test, expect } = require("@playwright/test");

const base = process.env.HW_BASE_URL || "http://localhost/WordPressWebsite";
const WIDTHS = [1920, 1600, 1440, 1366, 390];

/** @param {import('@playwright/test').Page} page */
async function coverBoundsErrors(page) {
  return page.evaluate(() => {
    /** @type {string[]} */
    const errs = [];
    const shelves = document.querySelectorAll(".hw-e7-shelf");
    shelves.forEach((shelf, si) => {
      const rail = shelf.querySelector(".hw-e7-shelf-rail");
      const plank = shelf.querySelector(".plank");
      if (!rail) {
        errs.push(`shelf ${si}: missing .hw-e7-shelf-rail`);
        return;
      }
      const railR = rail.getBoundingClientRect();
      const plankR = plank?.getBoundingClientRect();
      shelf.querySelectorAll(".cov").forEach((cov, ci) => {
        const r = cov.getBoundingClientRect();
        if (r.right > railR.right + 1.5) {
          errs.push(`shelf ${si} cov ${ci}: right ${r.right.toFixed(1)} > rail ${railR.right.toFixed(1)}`);
        }
        if (r.left < railR.left - 1.5) {
          errs.push(`shelf ${si} cov ${ci}: left ${r.left.toFixed(1)} < rail ${railR.left.toFixed(1)}`);
        }
        if (plankR && r.right > plankR.right + 1.5) {
          errs.push(`shelf ${si} cov ${ci}: right ${r.right.toFixed(1)} > plank ${plankR.right.toFixed(1)}`);
        }
      });
      if (plankR && plankR.right > railR.right + 1.5) {
        errs.push(`shelf ${si}: plank right ${plankR.right.toFixed(1)} > rail ${railR.right.toFixed(1)}`);
      }
    });
    return errs;
  });
}

test.describe("Explore shelf cover bounds", () => {
  for (const w of WIDTHS) {
    const mobile = w < 600;
    test(`covers stay inside rail @ ${w}px`, async ({ page }) => {
      await page.setViewportSize({ width: w, height: mobile ? 844 : 900 });
      const errors = [];
      page.on("pageerror", (e) => errors.push(e.message));
      await page.goto(`${base}/explore/`, { waitUntil: "networkidle" });
      await expect(page.locator(".hw-e7-shelf").first()).toBeVisible({ timeout: 25000 });
      await page.waitForTimeout(400);
      const bounds = await coverBoundsErrors(page);
      expect(bounds, bounds.join("\n")).toEqual([]);
      expect(errors, errors.join("; ")).toEqual([]);
    });
  }
});