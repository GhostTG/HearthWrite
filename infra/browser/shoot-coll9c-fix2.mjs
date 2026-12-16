import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const OUT = process.env.HW_COLL9C_FIX2_OUT || "C:/Users/Tre/hw-coll9c-build/fix2";
fs.mkdirSync(OUT, { recursive: true });

async function applyTheme(page, theme) {
  await page.evaluate((t) => {
    const html = document.documentElement;
    html.setAttribute("data-hw-palette", t);
    html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    document.querySelector(`.hw-h3-themes button[data-theme="${t}"]`)?.click();
  }, theme);
  await page.waitForTimeout(500);
}

async function shot(url, file, w, h, theme) {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: w, height: h } });
  const page = await ctx.newPage();
  await page.goto(url, { waitUntil: "networkidle", timeout: 120_000 });
  await page.waitForSelector(".hw-h3 .tra-lead.l9c", { timeout: 120_000 });
  await applyTheme(page, theme);
  await page.waitForTimeout(1400);
  const out = path.join(OUT, file);
  await page.screenshot({ path: out });
  console.log(out);
  await browser.close();
}

await shot(COLLECTIONS, "dark-first.png", 1920, 1080, "dark");
await shot(COLLECTIONS, "light-first.png", 1920, 1080, "light");
await shot(COLLECTIONS, "dark-1366.png", 1366, 768, "dark");
console.log("done", OUT);