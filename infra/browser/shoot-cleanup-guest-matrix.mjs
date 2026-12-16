/**
 * Guest-only pixel matrix for cleanup PRs (no login — hw_shot_test password unavailable).
 * Usage: node shoot-cleanup-guest-matrix.mjs [outDir]
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const THEMES = ["dark", "ember", "light", "sepia"];
const VIEWPORTS = [
  { w: 1440, h: 900, tag: "desk" },
  { w: 390, h: 844, tag: "phone" },
];
const ROUTES = [
  { key: "home", path: "/" },
  { key: "explore", path: "/explore/" },
  { key: "collections", path: "/collections/" },
];

const STORY =
  process.env.HW_SHOT_STORY_URL ||
  `${SITE}/story/`; // caller may set a stable permalink via env

const OUT = path.resolve(
  process.argv[2] ||
    process.env.HW_CLEANUP_SHOT_OUT ||
    "C:/Users/Tre/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-5dbed549-4b8b-5bd0-b698-3123910d44c1/files/cleanup-shots",
);

fs.mkdirSync(OUT, { recursive: true });

async function applyTheme(page, theme) {
  await page.evaluate((t) => {
    const html = document.documentElement;
    html.setAttribute("data-hw-palette", t);
    html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    const btn = document.querySelector(
      `.hw-h3-themes button[data-theme="${t}"], .hw-e7-themes button[data-theme="${t}"]`,
    );
    if (btn) btn.click();
  }, theme);
  await page.waitForTimeout(450);
}

async function settlePage(page) {
  await page.evaluate(async () => {
    document.querySelectorAll("img[loading=lazy]").forEach((img) => {
      img.loading = "eager";
    });
    await Promise.all(
      [...document.images].map((img) =>
        img.complete ? null : new Promise((r) => {
          img.onload = img.onerror = r;
        }),
      ),
    );
  });
  await page.waitForTimeout(900);
}

async function discoverStoryAndChapter(browser) {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  await page.goto(`${SITE}/`, { waitUntil: "domcontentloaded", timeout: 120000 });
  const storyHref = await page
    .locator('a[href*="/story/"]')
    .first()
    .getAttribute("href")
  .catch(() => null);
  let chapterHref = null;
  if (storyHref) {
    const storyUrl = storyHref.startsWith("http") ? storyHref : new URL(storyHref, SITE).href;
    await page.goto(storyUrl, { waitUntil: "domcontentloaded", timeout: 120000 });
    const ch = await page.locator('a[href*="/chapter/"]').first().getAttribute("href").catch(() => null);
    if (ch) chapterHref = ch.startsWith("http") ? ch : new URL(ch, SITE).href;
  }
  await ctx.close();
  return { storyUrl: storyHref ? (storyHref.startsWith("http") ? storyHref : new URL(storyHref, SITE).href) : null, chapterUrl: chapterHref };
}

async function shot(page, url, file) {
  await page.goto(url, { waitUntil: "networkidle", timeout: 120000 });
  await page.waitForSelector(".hw-global-nav", { timeout: 60000 }).catch(() => {});
  await settlePage(page);
  const full = path.join(OUT, file);
  await page.screenshot({ path: full, fullPage: false });
  const buf = fs.readFileSync(full);
  return { file, sha256: crypto.createHash("sha256").update(buf).digest("hex"), bytes: buf.length };
}

async function main() {
  const browser = await chromium.launch();
  const discovered = await discoverStoryAndChapter(browser);
  if (discovered.storyUrl) ROUTES.push({ key: "story", path: discovered.storyUrl.replace(SITE, "") });
  if (discovered.chapterUrl) ROUTES.push({ key: "reader", path: discovered.chapterUrl.replace(SITE, "") });

  const manifest = [];
  for (const vp of VIEWPORTS) {
    const ctx = await browser.newContext({
      viewport: { width: vp.w, height: vp.h },
      isMobile: vp.w < 600,
      hasTouch: vp.w < 600,
    });
    const page = await ctx.newPage();
    if (vp.w < 600) {
      await page.addInitScript(() => {
        document.documentElement.classList.add("hw-shot-phone");
      });
    }
    for (const route of ROUTES) {
      const url = route.path.startsWith("http") ? route.path : `${SITE}${route.path}`;
      for (const theme of THEMES) {
        await shot(page, url, `_preload-${route.key}-${vp.tag}.png`);
        await applyTheme(page, theme);
        const name = `${route.key}-${vp.tag}-${theme}.png`;
        const meta = await shot(page, url, name);
        manifest.push({ ...meta, route: route.key, viewport: vp.tag, theme });
        console.log(name, meta.sha256.slice(0, 12));
      }
    }
    await ctx.close();
  }
  await browser.close();
  fs.writeFileSync(path.join(OUT, "manifest.json"), JSON.stringify({ site: SITE, shots: manifest }, null, 2));
  console.log("manifest", path.join(OUT, "manifest.json"));
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});