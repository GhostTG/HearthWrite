/**
 * Home split-row shot matrix → C:\Users\Tre\hw-ui-packs\home-split-row\
 * Dark first then light. hw_shot_test (43) only; stub non-read admin-ajax POSTs.
 * Scrolls through images and waits for load (no blank lazy thumbs).
 * Requires worktree vhost with kadence parent + uploads + plugins junctions.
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

const WIDTHS = [1440, 1920, 2560, 1100, 390];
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
  if (!fs.existsSync(MINT)) {
    throw new Error(`Missing ${MINT} — recreate mint helper for hw_shot_test`);
  }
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

/** Scroll every in-page image into view and wait until decode/load (or error→cloth). */
async function waitCoversLoaded(page) {
  await page.evaluate(async () => {
    const imgs = [...document.querySelectorAll(".hw-h3 img")];
    for (const img of imgs) {
      img.scrollIntoView({ block: "center", inline: "nearest" });
      if (img.complete && img.naturalWidth > 0) continue;
      await new Promise((resolve) => {
        const done = () => resolve();
        img.addEventListener("load", done, { once: true });
        img.addEventListener("error", done, { once: true });
        // Force eager decode attempt for lazy images that skipped.
        if (img.loading === "lazy") {
          try {
            img.loading = "eager";
          } catch {
            /* ignore */
          }
        }
        if (img.complete) resolve();
        setTimeout(resolve, 4000);
      });
    }
    window.scrollTo(0, 0);
  });
  // ClothFace paints after onError — brief settle.
  await page.waitForTimeout(400);
}

async function assertRealNav(page) {
  const info = await page.evaluate(() => {
    // Live chrome is wood `.wnav-bar` (body.hw-global-nav-active); legacy `.hw-global-nav` may be absent.
    const nav = document.querySelector(".wnav-bar, .hw-global-nav");
    const fallbackOnly = !nav && !!document.querySelector(".site-branding .site-title, .wp-block-site-title");
    const styles = nav ? getComputedStyle(nav) : null;
    return {
      hasNav: !!nav,
      fallbackOnly,
      navClass: nav?.className?.slice(0, 40) || null,
      navDisplay: styles?.display || null,
      navH: nav ? Math.round(nav.getBoundingClientRect().height) : 0,
      cssNav: [...document.querySelectorAll('link[rel="stylesheet"]')].some((l) =>
        /GlobalNav|hw-nav-clay/i.test(l.href)
      ),
    };
  });
  if (!info.hasNav || info.fallbackOnly || info.navH < 40 || !info.cssNav) {
    throw new Error(`Refusing shot: HearthWrite nav missing/collapsed. ${JSON.stringify(info)}`);
  }
  return info;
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
    const imgs = [...document.querySelectorAll(".hw-h3 .cin-split img, .hw-h3 .books img, .hw-h3 .books--cin img")];
    const loaded = imgs.filter((i) => i.complete && i.naturalWidth > 0).length;
    const broken = imgs.filter((i) => i.complete && i.naturalWidth === 0).length;
    const cloth = document.querySelectorAll(".hw-h3 .cin-split .uth .ccov, .hw-h3 .bk .ccov").length;
    return {
      scrollHeight: document.documentElement.scrollHeight,
      split: box(document.querySelector(".cin-split")),
      promptCol: box(document.querySelector(".cin-split__prompt")),
      updatesCol: box(document.querySelector(".cin-split__updates")),
      pband: box(document.querySelector(".pband")),
      ublk: box(document.querySelector(".ublk")),
      promptTitle: box(document.querySelector(".cin-split__prompt > .sh")),
      updatesTitle: box(document.querySelector(".cin-split__updates > .sh")),
      contentW: box(document.querySelector(".hw-h3 .W"))?.w ?? null,
      imgs: { total: imgs.length, loaded, broken, cloth },
    };
  });
}

const browser = await chromium.launch({ headless: true });
let statePath;
const metrics = {};
try {
  statePath = mintAuth();
  for (const palette of PALETTES) {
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
      await page.waitForSelector(".cin-split", { timeout: 90_000 });
      await page.waitForTimeout(500);
      await setPalette(page, palette);
      await assertRealNav(page);
      await waitCoversLoaded(page);

      const m = await measure(page);
      metrics[`${palette}-${w}`] = m;
      console.log(palette, w, JSON.stringify(m));
      if (m.imgs.broken > 0) {
        console.warn(`WARN ${palette}@${w}: ${m.imgs.broken} broken img(s) (should be cloth-fallbacked)`);
      }

      const tag = `${palette}-${w}`;
      await page.screenshot({
        path: path.join(OUT, `home-full-${tag}.png`),
        fullPage: true,
      });

      const split = page.locator(".cin-split");
      await split.scrollIntoViewIfNeeded();
      await page.waitForTimeout(150);
      await split.screenshot({
        path: path.join(OUT, `home-split-crop-${tag}.png`),
      });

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
  for (const p of [
    "C:/hw-work/home-split-row-1c19/.tmp-auth-43.json",
    path.join(OUT, ".shot-auth-temp.json"),
  ]) {
    if (fs.existsSync(p)) fs.unlinkSync(p);
  }
}
