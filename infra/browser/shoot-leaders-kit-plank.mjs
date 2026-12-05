/**
 * 1440 dark: leaders row + Critically Acclaimed side-by-side clip
 * → C:\Users\Tre\hw-trending-12b\leaders-vs-critically-1440-dark.png
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const OUT = process.env.HW_TRENDING_SHOT_OUT || "C:\\Users\\Tre\\hw-trending-12b";
fs.mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch({ channel: "chrome" });
const ctx = await browser.newContext({ viewport: { width: 1440, height: 1600 } });
await ctx.route("**/wp-admin/admin-ajax.php*", (route) => {
  const req = route.request();
  if (req.method() === "POST" && !/action=(hw_)?(get|fetch|load|read|list)_/i.test(req.postData() || "")) {
    return route.fulfill({ status: 200, contentType: "application/json", body: '{"success":true,"data":{}}' });
  }
  return route.continue();
});
const page = await ctx.newPage();
await page.goto(`${SITE}/collections/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
await page.waitForSelector(".leaders", { timeout: 60_000 });
await page.waitForSelector(".rail-sec", { timeout: 60_000 });
await page.evaluate(() => {
  document.documentElement.setAttribute("data-hw-palette", "dark");
  document.documentElement.setAttribute("data-hw-scheme", "dark");
  document.querySelector('.hw-h3-themes button[data-theme="dark"]')?.click();
});
await page.addStyleTag({
  content: `.hw-phone-tabbar,.hw-site-header.hw-global-nav{visibility:hidden!important;pointer-events:none!important}`,
});
await page.waitForTimeout(400);

const leaders = page.locator(".leaders").first();
await leaders.scrollIntoViewIfNeeded();
await page.waitForTimeout(200);

const clip = await page.evaluate(() => {
  const leadersEl = document.querySelector(".leaders");
  const rails = [...document.querySelectorAll(".rail-sec")];
  const crit =
    rails.find((el) => /critically/i.test(el.getAttribute("aria-label") || "")) ||
    rails.find((el) => /critically/i.test(el.querySelector(".st")?.textContent || "")) ||
    rails[0];
  if (!leadersEl || !crit) return null;
  const a = leadersEl.getBoundingClientRect();
  const b = crit.getBoundingClientRect();
  const top = Math.min(a.top, b.top) - 8;
  const bottom = Math.max(a.bottom, b.bottom) + 16;
  const y = Math.max(0, Math.floor(top));
  const maxH = window.innerHeight - y;
  return {
    x: 0,
    y,
    width: 1440,
    height: Math.max(120, Math.min(maxH, Math.ceil(bottom - top))),
  };
});

const file = path.join(OUT, "leaders-vs-critically-1440-dark.png");
if (clip && clip.height > 40) {
  await page.screenshot({ path: file, clip });
} else {
  await page.screenshot({ path: file, fullPage: false });
}
console.log("wrote", file, clip);
await browser.close();
