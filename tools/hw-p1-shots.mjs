/**
 * P1 evidence: Home + Explore, 4 themes, 1440 + 390, detail crops, optional logged-in.
 * Usage: node tools/hw-p1-shots.mjs [guest|logged-in]
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire("C:/xampp/htdocs/WordPressWebsite/infra/browser/package.json");
const { chromium } = require("playwright");

const mode = process.argv[2] || "guest";
const shotPass = process.argv[3] || "guest2";
const OUT = path.join("C:/Users/Tre/hw-p1", shotPass);
fs.mkdirSync(OUT, { recursive: true });

const PAGES = [
  { name: "home", url: "http://localhost/WordPressWebsite/" },
  { name: "explore", url: "http://localhost/WordPressWebsite/explore/" },
];
const THEMES = ["dark", "ember", "light", "sepia"];

async function setTheme(page, theme) {
  await page.evaluate((t) => {
    try {
      const ember = t === "ember" ? "hw-reader-theme-ember" : t === "light" || t === "sepia" ? "hw-reader-theme-light" : "";
      localStorage.setItem("hw:readerTheme", ember);
      localStorage.setItem("hw:roomReader:v1", JSON.stringify({ paper: t === "sepia" ? "sepia" : "" }));
    } catch {
      /* ignore */
    }
    document.documentElement.setAttribute("data-hw-palette", t);
    document.documentElement.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
  }, theme);
  await page.waitForTimeout(900);
}

async function prepImages(page) {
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
  await page.waitForTimeout(600);
}

async function crop(page, sel, file, pad = 16) {
  const box = await page.locator(sel).first().boundingBox();
  if (!box) return;
  await page.screenshot({
    path: file,
    clip: {
      x: Math.max(0, box.x - pad),
      y: Math.max(0, box.y - pad),
      width: box.width + pad * 2,
      height: box.height + pad * 2,
    },
  });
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
        storageState: mode === "logged-in" ? "C:/xampp/htdocs/WordPressWebsite/infra/browser/.auth/hw_shot_test.json" : undefined,
      });
      const page = await ctx.newPage();
      await page.goto(p.url, { waitUntil: "networkidle", timeout: 120000 });
      await setTheme(page, theme);
      if (phone) await page.addStyleTag({ content: ".hw-phone-tabbar{display:none!important}" });
      await prepImages(page);
      const full = path.join(OUT, `${p.name}-${theme}-${tag}.png`);
      await page.screenshot({ path: full, fullPage: false });
      console.log(full);
      if (p.name === "explore" && theme === "dark" && tag === "1440") {
        await crop(page, ".hw-e7-books .cov", path.join(OUT, "crop-explore-cover-dark.png"));
        await crop(page, ".hw-e7-shelf .plank", path.join(OUT, "crop-explore-plank-dark.png"));
        await crop(page, ".hw-e7-caps .cap, .hw-e7-cap", path.join(OUT, "crop-explore-caption-dark.png"));
      }
      if (p.name === "home" && theme === "dark" && tag === "1440") {
        await crop(page, ".hw-h3 .books .cov, .hw-h3 .bk .cov", path.join(OUT, "crop-home-cover-dark.png"));
        await crop(page, ".hw-h3 .plank", path.join(OUT, "crop-home-plank-dark.png"));
        await crop(page, ".hw-h3 .cap", path.join(OUT, "crop-home-caption-dark.png"));
      }
      await ctx.close();
    }
  }
}
await browser.close();
console.log("done", mode);