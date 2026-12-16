/**
 * No-visual-change matrix: develop vs P0b, full-page, no token experiment.
 * Usage: node tools/hw-p0b-nochange.mjs <develop|p0b>
 */
import { createHash } from "node:crypto";
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const infraPkg =
  process.env.HW_BROWSER_PKG || "C:/xampp/htdocs/WordPressWebsite/infra/browser/package.json";
const require = createRequire(infraPkg);
const { chromium } = require("playwright");

const phase = process.argv[2] || "develop";
const OUT = path.join("C:/Users/Tre/hw-p0b/nochange", phase);
fs.mkdirSync(OUT, { recursive: true });

const BASE = "http://localhost/WordPressWebsite";
const PAGES = [
  { name: "home", url: `${BASE}/`, sel: ".hw-h3" },
  { name: "explore", url: `${BASE}/explore/`, sel: ".hw-explore-app, #hw-explore-root, .hw-h3" },
  { name: "collections", url: `${BASE}/collections/`, sel: ".hw-h3, #hw-collections-root" },
];
const THEMES = ["dark", "ember", "light", "sepia"];

function sha256(file) {
  return createHash("sha256").update(fs.readFileSync(file)).digest("hex");
}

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
    document.querySelectorAll(".hw-h3-themes button, .hw-e7-themes button").forEach((btn) => {
      const label = (btn.getAttribute("aria-label") || "").toLowerCase();
      if (label === t) btn.click();
    });
  }, theme);
  await page.waitForTimeout(1200);
}

async function prepare(page) {
  await page.evaluate(async () => {
    document.querySelectorAll("img[loading=lazy]").forEach((img) => {
      img.loading = "eager";
    });
    await Promise.all(
      [...document.images].map((img) =>
        img.complete ? null : new Promise((r) => { img.onload = img.onerror = r; }),
      ),
    );
  });
  await page.waitForTimeout(600);
}

const browser = await chromium.launch();
const manifest = { phase, shots: [] };

for (const p of PAGES) {
  for (const theme of THEMES) {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(p.url, { waitUntil: "networkidle", timeout: 120000 });
    await page.waitForSelector(p.sel, { timeout: 60000 }).catch(() => {});
    await setTheme(page, theme);
    await prepare(page);
    const file = path.join(OUT, `${p.name}-${theme}-1440-full.png`);
    await page.screenshot({ path: file, fullPage: true });
    manifest.shots.push({ id: `${p.name}-${theme}-1440`, file, sha256: sha256(file) });
    await ctx.close();
  }
}

{
  const p = PAGES[0];
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const page = await ctx.newPage();
  await page.goto(p.url, { waitUntil: "networkidle", timeout: 120000 });
  await page.waitForSelector(p.sel, { timeout: 60000 }).catch(() => {});
  await setTheme(page, "dark");
  await page.addStyleTag({ content: ".hw-phone-tabbar{display:none!important}" });
  await prepare(page);
  const file = path.join(OUT, `${p.name}-dark-390-full.png`);
  await page.screenshot({ path: file, fullPage: true });
  manifest.shots.push({ id: "home-dark-390", file, sha256: sha256(file) });
  await ctx.close();
}

for (const p of PAGES.slice(1)) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const page = await ctx.newPage();
  await page.goto(p.url, { waitUntil: "networkidle", timeout: 120000 });
  await page.waitForSelector(p.sel, { timeout: 60000 }).catch(() => {});
  await setTheme(page, "dark");
  await prepare(page);
  const file = path.join(OUT, `${p.name}-dark-390-full.png`);
  await page.screenshot({ path: file, fullPage: true });
  manifest.shots.push({ id: `${p.name}-dark-390`, file, sha256: sha256(file) });
  await ctx.close();
}

await browser.close();
fs.writeFileSync(path.join(OUT, "manifest.json"), JSON.stringify(manifest, null, 2));
console.log("ok", phase, manifest.shots.length, "shots");