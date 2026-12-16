/**
 * Disposable-site phone gate. Baselines in tests/visual/mobile-baselines/ are
 * approved by Tre, never recorded automatically. Missing baselines fail and
 * the actual PNGs are uploaded as CI artifacts for review.
 *
 * HW_CI_SITE_URL=http://127.0.0.1:8080 HW_CI_AUTH_DIR=.ci-auth \
 *   HW_MOBILE_WIDTH=390 node tests/visual/mobile-routes.mjs
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { auditMobile } from "./mobile-audit.mjs";

const require = createRequire(new URL("../../frontend/package.json", import.meta.url));
const { chromium } = require("playwright");
const { PNG } = require("pngjs");
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const site = process.env.HW_CI_SITE_URL || "http://127.0.0.1:8080";
const width = Number(process.env.HW_MOBILE_WIDTH || 390);
const authDir = process.env.HW_CI_AUTH_DIR;
if (site !== "http://127.0.0.1:8080" || !authDir || ![360, 390, 414].includes(width)) {
  throw new Error("Use the disposable http://127.0.0.1:8080 site, HW_CI_AUTH_DIR, and width 360, 390, or 414.");
}
const manifest = JSON.parse(fs.readFileSync(path.join(root, "infra/baselines/route-manifest.json")));
const ids = ["home-guest", "explore", "collections", "story-guest", "chapter-reader", "guidebook", "guide-article", "library", "feed", "jobs"];
const routes = ids.map((id) => {
  const route = manifest.find((entry) => entry.id === id);
  if (!route) throw new Error(`Missing route ${id} in route manifest`);
  return route;
});
const output = path.join(root, "tests/visual/out/mobile");
const baselines = path.join(root, "tests/visual/mobile-baselines");
fs.mkdirSync(output, { recursive: true });

// Pixels with a channel delta above 28 may cover at most 1% of the image.
function compare(actual, reference) {
  const a = PNG.sync.read(actual);
  const b = PNG.sync.read(reference);
  if (a.width !== b.width || a.height !== b.height) return `dimensions ${a.width}x${a.height} != ${b.width}x${b.height}`;
  let different = 0;
  for (let i = 0; i < a.data.length; i += 4) {
    if ([0, 1, 2, 3].some((channel) => Math.abs(a.data[i + channel] - b.data[i + channel]) > 28)) different++;
  }
  const ratio = different / (a.width * a.height);
  return ratio > 0.01 ? `${(ratio * 100).toFixed(2)}% pixels differ (limit 1%, channel delta 28)` : "";
}

let count = 0;
const browser = await chromium.launch({ headless: true });
try {
  for (const role of ["guest", "reader"]) {
    const state = path.join(authDir, `${role}.json`);
    if (!fs.existsSync(state)) throw new Error(`Missing ${role} auth state: ${state}`);
    for (const scheme of ["dark", "light"]) {
      const context = await browser.newContext({
        viewport: { width, height: 844 },
        deviceScaleFactor: 1,
        isMobile: true,
        hasTouch: true,
        storageState: state,
      });
      await context.addInitScript((theme) => {
        localStorage.setItem("hw:sitePalette", theme);
        localStorage.setItem("hw:readerTheme", theme === "light" ? "hw-reader-theme-light" : "hw-reader-theme-dark");
      }, scheme);
      await context.route("**/*", (request) => request.request().method() === "GET" ? request.continue() : request.abort());
      for (const route of routes) {
        const label = `${route.id} ${role} ${width}px ${scheme}`;
        const page = await context.newPage();
        const fail = (message) => { count++; console.error(`FAIL ${label}: ${message}`); };
        try {
          const response = await page.goto(site + route.path, { waitUntil: "domcontentloaded", timeout: 25000 });
          if (!response || response.status() >= 400) fail(`HTTP ${response?.status() ?? "no response"}`);
          await page.waitForLoadState("networkidle", { timeout: 5000 }).catch(() => {});
          const landed = new URL(page.url()).pathname;
          if (/^\/(?:login|register|wp-login\.php)\/?$/.test(landed) && !(role === "guest" && route.id === "library")) fail(`unexpected redirect to ${landed}`);
          await page.evaluate(() => Promise.race([document.fonts.ready, new Promise((resolve) => setTimeout(resolve, 2000))]));
          await page.addStyleTag({ content: "*,*::before,*::after{animation:none!important;transition:none!important}" });
          const result = await page.evaluate(auditMobile, { scheme });
          for (const message of result.failures) fail(message);
          for (const message of result.warnings) console.warn(`WARN ${label}: ${message}`);
          if (width === 390) {
            const name = `${route.id}-${role}-${scheme}.png`;
            const actual = await page.screenshot({ path: path.join(output, name), animations: "disabled", fullPage: true });
            const baseline = path.join(baselines, name);
            if (!fs.existsSync(baseline)) fail(`screenshot baseline missing: tests/visual/mobile-baselines/${name} (requires Tre approval)`);
            else {
              const difference = compare(actual, fs.readFileSync(baseline));
              if (difference) fail(`screenshot ${name}: ${difference}`);
            }
          }
          await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
          await page.waitForTimeout(100);
          const bottom = await page.evaluate(auditMobile, { scheme, bottom: true });
          for (const message of bottom.failures) fail(message);
          console.log(`checked ${label}`);
        } catch (error) {
          fail(`route error: ${error.message}`);
        } finally {
          await page.close();
        }
      }
      await context.close();
    }
  }
} finally {
  await browser.close();
}
console.log(`mobile-gate ${width}px: ${count} failures`);
if (count) process.exitCode = 1;
