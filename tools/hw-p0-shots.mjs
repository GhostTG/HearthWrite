/**
 * P0 pixel baseline: Home + Collections, 4 themes, 1440 + 390.
 * Usage: node tools/hw-p0-shots.mjs <before|after>
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const infraPkg =
  process.env.HW_BROWSER_PKG || "C:/xampp/htdocs/WordPressWebsite/infra/browser/package.json";
const require = createRequire(infraPkg);
const { chromium } = require("playwright");

const phase = process.argv[2] || "before";
const OUT = path.join("C:/Users/Tre/hw-p0", phase);
fs.mkdirSync(OUT, { recursive: true });

const PAGES = [
  { name: "home", url: "http://localhost/WordPressWebsite/" },
  { name: "collections", url: "http://localhost/WordPressWebsite/collections/" },
];
const THEMES = ["dark", "ember", "light", "sepia"];

async function setTheme(page, theme) {
  await page.evaluate((t) => {
    try {
      const ember = t === "ember" ? "hw-reader-theme-ember" : t === "light" || t === "sepia" ? "hw-reader-theme-light" : "";
      localStorage.setItem("hw:readerTheme", ember);
      const st = { paper: t === "sepia" ? "sepia" : "" };
      localStorage.setItem("hw:roomReader:v1", JSON.stringify(st));
    } catch {
      /* ignore */
    }
    document.documentElement.setAttribute("data-hw-palette", t);
    document.documentElement.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    document.querySelectorAll(".hw-h3-themes button").forEach((btn) => {
      const label = (btn.getAttribute("aria-label") || "").toLowerCase();
      if (label === t) btn.click();
    });
  }, theme);
  await page.waitForTimeout(1200);
}

async function shot(page, file) {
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
  await page.waitForTimeout(800);
  await page.screenshot({ path: file, fullPage: false });
  console.log(file);
}

const browser = await chromium.launch();
for (const p of PAGES) {
  for (const theme of THEMES) {
    for (const [w, h, tag] of [
      [1440, 900, "1440"],
      [390, 844, "390"],
    ]) {
      const phone = w < 600;
      const ctx = await browser.newContext({
        viewport: { width: w, height: h },
        isMobile: phone,
        hasTouch: phone,
      });
      const page = await ctx.newPage();
      await page.goto(p.url, { waitUntil: "networkidle", timeout: 120000 });
      await page.waitForSelector(".hw-h3, .hw-explore-app, #hw-explore-root", { timeout: 60000 }).catch(() => {});
      await setTheme(page, theme);
      if (phone) {
        await page.addStyleTag({ content: ".hw-phone-tabbar{display:none!important}" });
      }
      const file = path.join(OUT, `${p.name}-${theme}-${tag}.png`);
      await shot(page, file);
      await ctx.close();
    }
  }
}
await browser.close();
console.log("done", phase);