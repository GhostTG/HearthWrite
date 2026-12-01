/**
 * Measure Home page + split-row geometry. hw_shot_test only; stub mutating AJAX.
 * Usage: node infra/browser/measure-home-split.mjs [before|after]
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://127.0.0.1:8082";
const OUT = process.env.HW_HOME_SPLIT_OUT || "C:\\Users\\Tre\\hw-ui-packs\\home-split-row";
const LABEL = process.argv[2] || "measure";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";
const WIDTHS = [1440, 1920, 2560, 1100, 390];

fs.mkdirSync(OUT, { recursive: true });

async function stubAjax(ctx) {
  await ctx.route("**/wp-admin/admin-ajax.php*", (route) => {
    const req = route.request();
    if (req.method() === "POST" && !/action=(hw_)?(get|fetch|load|read|list)_/i.test(req.postData() || "")) {
      return route.fulfill({
        status: 200,
        contentType: "application/json",
        body: '{"success":true,"data":{}}',
      });
    }
    return route.continue();
  });
}

async function mintAuthState() {
  const { execFileSync } = await import("node:child_process");
  const statePath = path.join(OUT, `.shot-auth-${LABEL}.json`);
  const mint = path.resolve("C:/hw-work/home-split-row-1c19/.tmp-mint-auth.php");
  const php = process.env.HW_PHP || "C:/xampp/php/php.exe";
  const host = new URL(SITE).hostname;
  execFileSync(php, [mint, statePath, host], { stdio: "inherit" });
  // Verify cookie user without writing to DB.
  const raw = JSON.parse(fs.readFileSync(statePath, "utf8"));
  const li = (raw.cookies || []).find((c) => c.name.startsWith("wordpress_logged_in_"));
  const uname = li?.value ? decodeURIComponent(String(li.value).split("|")[0]) : "";
  if (uname !== SHOT_USER) throw new Error(`Minted auth user ${uname || "?"}, expected ${SHOT_USER}`);
  return statePath;
}

async function measure(page) {
  return page.evaluate(() => {
    const box = (el) => {
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return {
        x: Math.round(r.left),
        y: Math.round(r.top),
        w: Math.round(r.width),
        h: Math.round(r.height),
      };
    };
    const pageEl = document.querySelector(".hw-h3 .page") || document.querySelector(".hw-h3");
    const split = document.querySelector(".cin-split, .cin-updates");
    const prompt = document.querySelector(".cin-split__prompt, .pband");
    const updates = document.querySelector(".cin-split__updates, .ublk");
    const pband = document.querySelector(".pband");
    const ublk = document.querySelector(".ublk");
    return {
      scrollHeight: document.documentElement.scrollHeight,
      page: box(pageEl),
      split: box(split),
      promptCol: box(prompt),
      updatesCol: box(updates),
      pband: box(pband),
      ublk: box(ublk),
      hasSplit: !!document.querySelector(".cin-split"),
      hasOldUpdates: !!document.querySelector(".cin-updates"),
    };
  });
}

const browser = await chromium.launch({ headless: true });
let statePath;
try {
  statePath = await mintAuthState();
  const results = {};
  for (const w of WIDTHS) {
    const h = w <= 390 ? 844 : w <= 1100 ? 900 : Math.round((w * 9) / 16);
    const ctx = await browser.newContext({
      storageState: statePath,
      viewport: { width: w, height: h },
    });
    await stubAjax(ctx);
    const page = await ctx.newPage();
    await page.goto(`${SITE}/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".hw-h3 .W", { timeout: 90_000 });
    await page.waitForTimeout(800);
    await page.evaluate(() => {
      document.documentElement.setAttribute("data-hw-palette", "dark");
      document.documentElement.setAttribute("data-hw-scheme", "dark");
    });
    await page.waitForTimeout(200);
    results[w] = await measure(page);
    console.log(LABEL, w, JSON.stringify(results[w]));
    await ctx.close();
  }
  const outFile = path.join(OUT, `metrics-${LABEL}.json`);
  fs.writeFileSync(outFile, JSON.stringify(results, null, 2));
  console.log("wrote", outFile);
} finally {
  await browser.close();
  if (statePath && fs.existsSync(statePath)) {
    fs.unlinkSync(statePath);
    console.log("deleted auth", statePath);
  }
}
