/**
 * Home split-row shot matrix → C:\Users\Tre\hw-ui-packs\home-split-row\
 * Dark first then light. hw_shot_test (43) only; stub non-read admin-ajax POSTs.
 * Fresh profile; delete temporary auth files when done.
 *
 *   node infra/browser/shoot-home-split-row.mjs
 */
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://127.0.0.1:8082";
const OUT = process.env.HW_HOME_SPLIT_OUT || "C:\\Users\\Tre\\hw-ui-packs\\home-split-row";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const PHP = process.env.HW_PHP || "C:/xampp/php/php.exe";
const MINT = "C:/hw-work/home-split-row-1c19/.tmp-mint-auth.php";

const DESKTOP = [1440, 1920, 2560];
const STACK = [1100, 390];
const PALETTES = ["dark", "light"];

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

function mintAuth() {
  const statePath = path.join(OUT, ".shot-auth-temp.json");
  const host = new URL(SITE).hostname;
  execFileSync(PHP, [MINT, statePath, host], { stdio: "inherit" });
  const raw = JSON.parse(fs.readFileSync(statePath, "utf8"));
  const li = (raw.cookies || []).find((c) => c.name.startsWith("wordpress_logged_in_"));
  const uname = li?.value ? decodeURIComponent(String(li.value).split("|")[0]) : "";
  if (uname !== SHOT_USER) throw new Error(`Expected ${SHOT_USER}, got ${uname || "?"}`);
  return statePath;
}

async function setPalette(page, palette) {
  await page.evaluate((p) => {
    document.documentElement.setAttribute("data-hw-palette", p);
    document.documentElement.setAttribute(
      "data-hw-scheme",
      p === "light" || p === "sepia" ? "light" : "dark"
    );
  }, palette);
}

async function waitHome(page) {
  await page.waitForSelector(".hw-h3 .W", { timeout: 90_000 });
  await page.waitForSelector(".cin-split, .pband, .ublk", { timeout: 90_000 }).catch(() => {});
  await page.waitForTimeout(700);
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
    return {
      scrollHeight: document.documentElement.scrollHeight,
      split: box(document.querySelector(".cin-split")),
      promptCol: box(document.querySelector(".cin-split__prompt")),
      updatesCol: box(document.querySelector(".cin-split__updates")),
      pband: box(document.querySelector(".pband")),
      ublk: box(document.querySelector(".ublk")),
      contentW: box(document.querySelector(".hw-h3 .W"))?.w ?? null,
    };
  });
}

const browser = await chromium.launch({ headless: true });
let statePath;
const metrics = {};
try {
  statePath = mintAuth();
  for (const palette of PALETTES) {
    for (const w of [...DESKTOP, ...STACK]) {
      const h = w <= 390 ? 844 : w <= 1100 ? 900 : Math.round((w * 9) / 16);
      const ctx = await browser.newContext({
        storageState: statePath,
        viewport: { width: w, height: h },
      });
      await stubAjax(ctx);
      const page = await ctx.newPage();
      await page.goto(`${SITE}/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await waitHome(page);
      await setPalette(page, palette);
      await page.waitForTimeout(250);

      const m = await measure(page);
      metrics[`${palette}-${w}`] = m;
      console.log(palette, w, JSON.stringify(m));

      const tag = `${palette}-${w}`;
      await page.screenshot({
        path: path.join(OUT, `home-full-${tag}.png`),
        fullPage: true,
      });

      const split = page.locator(".cin-split");
      if ((await split.count()) > 0) {
        await split.scrollIntoViewIfNeeded();
        await page.waitForTimeout(150);
        await split.screenshot({
          path: path.join(OUT, `home-split-crop-${tag}.png`),
        });
      }

      await ctx.close();
    }
  }
  fs.writeFileSync(path.join(OUT, "metrics-after.json"), JSON.stringify(metrics, null, 2));
  console.log("wrote metrics-after.json");
} finally {
  await browser.close();
  if (statePath && fs.existsSync(statePath)) {
    fs.unlinkSync(statePath);
    console.log("deleted auth", statePath);
  }
  const mintTmp = "C:/hw-work/home-split-row-1c19/.tmp-auth-43.json";
  if (fs.existsSync(mintTmp)) fs.unlinkSync(mintTmp);
}
