// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;

const FIXTURE_TITLES = [
  "The Adventures of Tom Sawyer",
  "The Legend of Sleepy Hollow",
  "Frankenstein; Or, The Modern Prometheus",
];

const WIDTHS = [1920, 1440, 1366, 390];

/** @param {import('@playwright/test').Page} page @param {string} title */
async function setTrendingTitle(page, title) {
  await page.evaluate((t) => {
    const a = document.querySelector(".hw-coll-trending__title a");
    if (!a) return;
    const sr = a.querySelector(".hw-h3-sr");
    a.textContent = "";
    if (sr) a.appendChild(sr);
    a.appendChild(document.createTextNode(t));
  }, title);
}

/** @param {import('@playwright/test').Page} page */
async function assertTitleFits(page) {
  const metrics = await page.evaluate(() => {
    const a = document.querySelector(".hw-coll-trending__title a");
    if (!a) return null;
    const r = a.getBoundingClientRect();
    return {
      scrollWidth: a.scrollWidth,
      clientWidth: a.clientWidth,
      rectW: r.width,
    };
  });
  expect(metrics, "trending #1 title link should exist").not.toBeNull();
  expect(metrics.scrollWidth).toBeLessThanOrEqual(metrics.clientWidth + 1);
}

test.describe("Collections trending #1 title", () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(COLLECTIONS, { waitUntil: "networkidle", timeout: 120_000 });
    await page.waitForSelector(".hw-coll-trending__title a", { timeout: 60_000 });
    await page.evaluate(() => {
      document.documentElement.setAttribute("data-hw-palette", "dark");
      document.documentElement.setAttribute("data-hw-scheme", "dark");
    });
  });

  for (const width of WIDTHS) {
    for (const title of FIXTURE_TITLES) {
      test(`fits at ${width}px — ${title.slice(0, 32)}…`, async ({ page }) => {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 1080 });
        await setTrendingTitle(page, title);
        await assertTitleFits(page);
      });
    }
  }
});