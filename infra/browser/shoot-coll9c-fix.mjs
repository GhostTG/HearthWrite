import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const HOME = `${SITE}/`;
const OUT = process.env.HW_COLL9C_FIX_OUT || "C:/Users/Tre/hw-coll9c-build/fix";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";

fs.mkdirSync(OUT, { recursive: true });

async function applyTheme(page, theme) {
  await page.evaluate((t) => {
    const html = document.documentElement;
    html.setAttribute("data-hw-palette", t);
    html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    const btn = document.querySelector(`.hw-h3-themes button[data-theme="${t}"]`);
    if (btn) btn.click();
  }, theme);
  await page.waitForTimeout(400);
}

async function settlePage(page) {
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
  await page.waitForTimeout(1200);
}

async function openContext(browser, w, h, storageState) {
  const phone = w < 600;
  return browser.newContext({
    viewport: { width: w, height: h },
    isMobile: phone,
    hasTouch: phone,
    storageState,
  });
}

async function loginShotUser(browser) {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  await page.goto(`${SITE}/wp-login.php`, { waitUntil: "domcontentloaded", timeout: 120000 });
  await page.fill("#user_login", SHOT_USER);
  await page.fill("#user_pass", SHOT_PASS);
  await page.click("#wp-submit");
  await page.waitForURL((url) => !url.pathname.includes("wp-login"), { timeout: 60000 }).catch(() => {});
  const statePath = path.join(OUT, ".shot-auth.json");
  await ctx.storageState({ path: statePath });
  await ctx.close();
  return statePath;
}

async function shot(browser, url, file, w, h, theme, statePath) {
  const ctx = await openContext(browser, w, h, statePath);
  const page = await ctx.newPage();
  await page.goto(url, { waitUntil: "networkidle", timeout: 120000 });
  await page.waitForSelector(".hw-h3, .hw-global-nav", { timeout: 60000 });
  if (theme) await applyTheme(page, theme);
  await settlePage(page);
  if (w < 600) {
    await page.addStyleTag({ content: ".hw-phone-tabbar{display:none!important}" });
  }
  await page.screenshot({ path: path.join(OUT, file) });
  console.log(path.join(OUT, file));
  await ctx.close();
}

const browser = await chromium.launch();
let statePath;
try {
  statePath = await loginShotUser(browser);
} catch (e) {
  console.warn("login skipped (logged-out shots)", e.message);
  statePath = undefined;
}

for (const [file, theme] of [
  ["dark-first.png", "dark"],
  ["light-first.png", "light"],
  ["ember-first.png", "ember"],
  ["sepia-first.png", "sepia"],
]) {
  await shot(browser, COLLECTIONS, file, 1920, 1080, theme, statePath);
}

await shot(browser, COLLECTIONS, "phone-dark-first.png", 390, 844, "dark", statePath);

const homeCtx = await openContext(browser, 1920, 1080, statePath);
const homePage = await homeCtx.newPage();
await homePage.goto(HOME, { waitUntil: "networkidle", timeout: 120000 });
await homePage.waitForSelector(".hw-h3", { timeout: 90000 });
await applyTheme(homePage, "dark");
await settlePage(homePage);
await homePage.screenshot({ path: path.join(OUT, "home-dark-first.png") });
console.log(path.join(OUT, "home-dark-first.png"));
await homeCtx.close();

await browser.close();
console.log("done", OUT);