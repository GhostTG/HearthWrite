import { createRequire } from "node:module";
import fs from "node:fs";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = "http://localhost/WordPressWebsite/collections/";
const MOCK = "http://localhost/hw-collections-v9/collections-9c.html";
const OUT = "C:/Users/Tre/hw-coll9c-build";
fs.mkdirSync(OUT, { recursive: true });

async function open(browser, url, w, h, theme = "dark") {
  const phone = w < 600;
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, isMobile: phone, hasTouch: phone });
  await ctx.route("**/wp-admin/admin-ajax.php*", (route) => {
    const req = route.request();
    if (req.method() === "POST" && !/action=(hw_)?(get|fetch|load|read|list)_/i.test(req.postData() || "")) {
      return route.fulfill({ status: 200, contentType: "application/json", body: '{"success":true,"data":{}}' });
    }
    return route.continue();
  });
  const page = await ctx.newPage();
  await page.goto(url, { waitUntil: "networkidle", timeout: 120000 });
  await page.waitForSelector(".hw-h3", { timeout: 60000 });
  await page.evaluate((t) => document.querySelector(`.hw-h3-themes button[data-theme="${t}"]`)?.click(), theme);
  await page.evaluate(async () => {
    document.querySelectorAll("img[loading=lazy]").forEach((img) => {
      img.loading = "eager";
    });
    await Promise.all(
      [...document.images].map((img) => (img.complete ? null : new Promise((r) => {
        img.onload = img.onerror = r;
      }))),
    );
  });
  await page.waitForTimeout(1800);
  if (phone) await page.addStyleTag({ content: ".hw-phone-tabbar{display:none!important}" });
  return { ctx, page };
}

async function crop(page, sel, path, pad = 24) {
  const r = await page.evaluate((s) => {
    const el = document.querySelector(s);
    if (!el) return null;
    const b = el.getBoundingClientRect();
    if (b.width < 2 || b.height < 2) return null;
    return { x: b.left, y: b.top + scrollY, w: b.width, h: b.height };
  }, sel);
  if (!r) {
    console.warn("skip crop (missing)", sel, path);
    return;
  }
  const width = await page.evaluate(() => document.documentElement.clientWidth);
  const x = Math.max(0, r.x - pad);
  await page.screenshot({
    path,
    fullPage: true,
    clip: { x, y: Math.max(0, r.y - pad), width: Math.min(width - x, r.w + 2 * pad), height: r.h + 2 * pad },
  });
  console.log(path);
}

const browser = await chromium.launch();
const { ctx, page } = await open(browser, SITE, 1920, 1080, "dark");
await page.screenshot({ path: `${OUT}/dark-first.png` });
await page.screenshot({ path: `${OUT}/dark-full.png`, fullPage: true });
await crop(page, ".tr8", `${OUT}/trending-dark.png`);
await ctx.close();

const light = await open(browser, SITE, 1920, 1080, "light");
await light.page.screenshot({ path: `${OUT}/light-full.png`, fullPage: true });
await light.ctx.close();

const phone = await open(browser, SITE, 390, 844, "dark");
await phone.page.screenshot({ path: `${OUT}/phone-dark-full.png`, fullPage: true });
await phone.ctx.close();

const build = await open(browser, SITE, 1920, 1080, "dark");
const mock = await open(browser, MOCK, 1920, 1080, "dark");
await crop(build.page, ".tr8", `${OUT}/build-trending-crop.png`);
await crop(mock.page, ".tr8", `${OUT}/mockup-trending-crop.png`);
await crop(build.page, ".leaders", `${OUT}/build-leaders-crop.png`);
await crop(mock.page, ".leaders", `${OUT}/mockup-leaders-crop.png`);
await crop(build.page, ".spot8", `${OUT}/build-spotlight-crop.png`);
await crop(mock.page, ".spot8", `${OUT}/mockup-spotlight-crop.png`);
await build.ctx.close();
await mock.ctx.close();

await browser.close();
console.log("done", OUT);