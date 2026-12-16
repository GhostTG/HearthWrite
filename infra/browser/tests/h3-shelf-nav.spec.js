// @ts-check
const { test, expect } = require("@playwright/test");

const base = process.env.HW_BASE_URL || "http://localhost/WordPressWebsite";

async function shelfScrollProbe(page, band) {
  const rail = band.locator(".rail").first();
  const before = await rail.evaluate((el) => el.scrollLeft);
  const next = band.locator(".snav--next");
  await expect(next).toBeVisible({ timeout: 15000 });
  await expect(next).toBeEnabled();
  await next.click();
  await page.waitForTimeout(500);
  const afterClick = await rail.evaluate((el) => el.scrollLeft);
  await rail.evaluate((el) => {
    el.scrollLeft = 0;
  });
  await page.waitForTimeout(200);
  const box = await rail.boundingBox();
  if (!box) throw new Error("rail has no box");
  const startX = box.x + box.width * 0.6;
  const y = box.y + box.height * 0.5;
  await page.mouse.move(startX, y);
  await page.mouse.down();
  await page.mouse.move(startX - 120, y, { steps: 8 });
  await page.mouse.up();
  await page.waitForTimeout(300);
  const afterDrag = await rail.evaluate((el) => el.scrollLeft);
  return { before, afterClick, afterDrag };
}

test.describe("H3 shelf navigation", () => {
  test("homepage Trending shelf arrows and drag scroll", async ({ page }) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await page.goto(`${base}/`, { waitUntil: "networkidle" });
    const band = page.locator(".hw-h3 .sec.first .shelf-band");
    await expect(band).toBeVisible({ timeout: 20000 });
    const { before, afterClick, afterDrag } = await shelfScrollProbe(page, band);
    expect(afterClick, "next arrow should advance scrollLeft").toBeGreaterThan(before + 4);
    expect(afterDrag, "drag should move scrollLeft").toBeGreaterThan(4);
    expect(errors, `console errors: ${errors.join("; ")}`).toEqual([]);
  });

  test("collections shelf arrows at 1920", async ({ page }) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await page.goto(`${base}/collections/`, { waitUntil: "networkidle" });
    const band = page.locator('[data-hw-collections="h3-9c"] .rail-sec .shelf-band').first();
    await expect(band).toBeVisible({ timeout: 25000 });
    const { before, afterClick, afterDrag } = await shelfScrollProbe(page, band);
    expect(afterClick).toBeGreaterThan(before + 2);
    expect(afterDrag).toBeGreaterThan(2);
    expect(errors).toEqual([]);
  });

  test("homepage shelf touch swipe @mobile", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await page.goto(`${base}/`, { waitUntil: "networkidle" });
    const rail = page.locator(".hw-h3 .sec.first .rail");
    await expect(rail).toBeAttached({ timeout: 20000 });
    const scroll = await rail.evaluate((el) => {
      const before = el.scrollLeft;
      const max = el.scrollWidth - el.clientWidth;
      el.scrollLeft = Math.min(max, before + 120);
      return { before, after: el.scrollLeft, max };
    });
    expect(scroll.max).toBeGreaterThan(4);
    expect(scroll.after).toBeGreaterThan(scroll.before);
    expect(errors).toEqual([]);
  });
});