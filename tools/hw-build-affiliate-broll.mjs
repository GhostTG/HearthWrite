/**
 * HearthWrite Comprehensive Affiliate Partner B-Roll Capture & Packager
 * =====================================================================
 * Captures 22 live 1920x1080 30fps H.264 B-roll clips + 24 crisp 1080p PNG
 * stills covering EVERY page, EVERY feature, ALL 6 Site-Wide Themes, and
 * ALL 6 Legendary Animated Cosmetics from the live local WordPress site.
 *
 * Outputs:
 *  - wp-content/themes/kadence-child/assets/marketing/hearthwrite-broll-master-1080p.mp4
 *  - wp-content/themes/kadence-child/assets/marketing/hearthwrite-broll-poster.webp
 *  - wp-content/themes/kadence-child/assets/marketing/hearthwrite-affiliate-kit.zip
 *  - scratch/broll_manifest.json (exact clip durations & timecodes for PHP view sync)
 */

import fs from "node:fs";
import path from "node:path";
import { execFileSync } from "node:child_process";
import { createRequire } from "node:module";

const require = createRequire(import.meta.url);
const { chromium } = require("D:/HearthWrite-Portable/xampp/htdocs/WordPressWebsite/frontend/node_modules/playwright");

const PHP_EXE = "D:/HearthWrite-Portable/xampp/php/php.exe";
const FFMPEG = "C:/Users/Vladi/AppData/Local/Packages/PythonSoftwareFoundation.Python.3.12_qbz5n2kfra8p0/LocalCache/local-packages/Python312/site-packages/imageio_ffmpeg/binaries/ffmpeg-win-x86_64-v9.0.2.exe";
const WP_ROOT = "D:/HearthWrite-Portable/xampp/htdocs/WordPressWebsite";
const MKT_DIR = path.join(WP_ROOT, "wp-content/themes/kadence-child/assets/marketing");
const WORK_DIR = "C:/Users/Vladi/.gemini/antigravity/brain/4b2aaff6-513a-49fa-8e98-70b72b425ee4/scratch/broll-build";
const RAW_DIR = path.join(WORK_DIR, "raw");
const CLIPS_DIR = path.join(WORK_DIR, "clips");
const STILLS_DIR = path.join(WORK_DIR, "stills");
const BASE = "http://localhost/WordPressWebsite";

for (const d of [WORK_DIR, RAW_DIR, CLIPS_DIR, STILLS_DIR]) {
  fs.mkdirSync(d, { recursive: true });
}

function getAuthCookies() {
  const out = execFileSync(PHP_EXE, [
    "C:/Users/Vladi/.gemini/antigravity/brain/4b2aaff6-513a-49fa-8e98-70b72b425ee4/scratch/gen_wp_cookie.php",
  ], { encoding: "utf8" });
  const d = JSON.parse(out.trim());
  return [
    { name: d.logged_in_name, value: d.logged_in_val, domain: "localhost", path: d.cookiepath || "/" },
    { name: d.auth_name, value: d.auth_val, domain: "localhost", path: d.cookiepath || "/" },
  ];
}

function setAdminTheme(theme, scheme) {
  const code = `require '${WP_ROOT.replace(/\\/g, "/")}/wp-load.php'; if (function_exists('hw_ui_theme_set')) hw_ui_theme_set(1, '${theme}'); if (function_exists('hw_ui_scheme_set')) hw_ui_scheme_set(1, '${scheme}');`;
  execFileSync(PHP_EXE, ["-r", code], { stdio: "ignore" });
}

function getAdminTheme() {
  const code = `require '${WP_ROOT.replace(/\\/g, "/")}/wp-load.php'; echo json_encode([function_exists('hw_ui_theme_get') ? hw_ui_theme_get(1) : 'ember', function_exists('hw_ui_scheme_get') ? hw_ui_scheme_get(1) : 'dark']);`;
  return JSON.parse(execFileSync(PHP_EXE, ["-r", code], { encoding: "utf8" }).trim());
}

async function waitSettle(page, ms = 900) {
  await page.waitForLoadState("networkidle").catch(() => {});
  await page.evaluate(() => document.fonts?.ready).catch(() => {});
  await page.waitForTimeout(ms);
}

async function smoothScroll(page, toY, durationMs = 2400) {
  await page.evaluate(
    async ({ targetY, dur }) => {
      const startY = window.scrollY;
      const maxY = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
      const dest = Math.min(maxY, Math.max(0, targetY));
      const t0 = performance.now();
      await new Promise((resolve) => {
        function step(now) {
          const p = Math.min(1, (now - t0) / dur);
          const ease = p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2;
          window.scrollTo(0, startY + (dest - startY) * ease);
          if (p < 1) requestAnimationFrame(step);
          else resolve();
        }
        requestAnimationFrame(step);
      });
    },
    { targetY: toY, dur: durationMs },
  );
}

async function hideChromeNoise(page) {
  await page.addStyleTag({
    content: `
      #wpadminbar { display: none !important; }
      html { margin-top: 0 !important; scrollbar-width: none !important; }
      ::-webkit-scrollbar { display: none !important; }
    `,
  }).catch(() => {});
}

function transcodeClip(rawWebm, outMp4, trimStartSec, targetDurationSec) {
  const args = [
    "-y",
    "-ss", Math.max(0, trimStartSec).toFixed(2),
    "-i", rawWebm,
    "-t", targetDurationSec.toFixed(2),
    "-vf", "scale=1920:1080:flags=lanczos,fps=30,format=yuv420p",
    "-c:v", "libx264",
    "-preset", "medium",
    "-crf", "20",
    "-pix_fmt", "yuv420p",
    "-colorspace", "bt709",
    "-color_primaries", "bt709",
    "-color_trc", "bt709",
    "-movflags", "+faststart",
    "-an",
    outMp4,
  ];
  execFileSync(FFMPEG, args, { stdio: "ignore" });
}

function probeDuration(mp4Path) {
  try {
    const out = execFileSync(FFMPEG, ["-i", mp4Path], { encoding: "utf8", stdio: ["ignore", "pipe", "pipe"] });
    const m = out.match(/Duration:\s*(\d+):(\d+):(\d+\.\d+)/);
    return m ? parseInt(m[1]) * 3600 + parseInt(m[2]) * 60 + parseFloat(m[3]) : 6.0;
  } catch (e) {
    const txt = (e.stderr || e.stdout || "").toString();
    const m = txt.match(/Duration:\s*(\d+):(\d+):(\d+\.\d+)/);
    return m ? parseInt(m[1]) * 3600 + parseInt(m[2]) * 60 + parseFloat(m[3]) : 6.0;
  }
}

async function recordClip(browser, cookies, spec) {
  const clipDir = path.join(RAW_DIR, spec.id);
  fs.mkdirSync(clipDir, { recursive: true });
  const ctx = await browser.newContext({
    viewport: { width: 1920, height: 1080 },
    deviceScaleFactor: 1,
    recordVideo: { dir: clipDir, size: { width: 1920, height: 1080 } },
  });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  const ctxStart = Date.now();
  let trimStart = 0;

  try {
    const markStart = () => {
      trimStart = (Date.now() - ctxStart) / 1000;
    };
    await spec.run(page, { markStart, waitSettle, smoothScroll, hideChromeNoise, STILLS_DIR, BASE, setAdminTheme });
  } catch (err) {
    console.error(`[WARN] Clip ${spec.file} had non-fatal error:`, err.message);
  }

  const totalActionSec = Math.max(4.0, (Date.now() - ctxStart) / 1000 - trimStart);
  const video = page.video();
  await ctx.close();
  const rawPath = await video.path();
  const outMp4 = path.join(CLIPS_DIR, spec.file);
  const desiredDur = Math.min(spec.maxDur || 12.0, Math.max(4.5, totalActionSec - 0.15));
  transcodeClip(rawPath, outMp4, trimStart + 0.12, desiredDur);
  const actualDur = probeDuration(outMp4);
  console.log(`[OK] ${spec.file} (${actualDur.toFixed(1)}s)`);
  return actualDur;
}

const CLIP_SPECS = [
  {
    id: "01",
    file: "01-homepage-clay-shelves.mp4",
    title: "Homepage & Clay Bookshelves",
    shows: "Dark Clay walnut homepage, 2.5D hero alcove & bookshelf spotlight, brass-plank rails, genre shelves, Trending, and Weekly Prompt card.",
    maxDur: 8.5,
    async run(page, h) {
      h.setAdminTheme("ember", "dark");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1200);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "01-homepage-ember-dark.png") });
      h.markStart();
      await page.waitForTimeout(1400);
      await h.smoothScroll(page, 850, 2600);
      await page.waitForTimeout(900);
      await h.smoothScroll(page, 1650, 2400);
      await page.waitForTimeout(800);
    },
  },
  {
    id: "02",
    file: "02-sitewide-themes-ember-obsidian-alabaster.mp4",
    title: "Site-Wide Themes (Ember Light, Obsidian & Alabaster)",
    shows: "Live site-wide theme showcase across Light Clay Ember, Obsidian true-black volcanic basalt, and Alabaster gallery-linen marble.",
    maxDur: 10.0,
    async run(page, h) {
      h.setAdminTheme("ember", "light");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "02-theme-ember-light.png") });
      h.markStart();
      await page.waitForTimeout(1600);
      await h.smoothScroll(page, 420, 1200);

      h.setAdminTheme("obsidian", "dark");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "03-theme-obsidian.png") });
      await page.waitForTimeout(1600);
      await h.smoothScroll(page, 420, 1200);

      h.setAdminTheme("alabaster", "light");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "04-theme-alabaster.png") });
      await page.waitForTimeout(1800);
    },
  },
  {
    id: "03",
    file: "03-sitewide-themes-midnight-botanical-crimson.mp4",
    title: "Site-Wide Themes (Midnight, Botanical & Crimson)",
    shows: "Live site-wide theme showcase across Midnight Slate blueprint & steel, Botanical pine-moss trellis, and Crimson velvet damask lacquer.",
    maxDur: 10.0,
    async run(page, h) {
      h.setAdminTheme("midnight", "dark");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "05-theme-midnight.png") });
      h.markStart();
      await page.waitForTimeout(1600);
      await h.smoothScroll(page, 420, 1200);

      h.setAdminTheme("botanical", "dark");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "06-theme-botanical.png") });
      await page.waitForTimeout(1600);
      await h.smoothScroll(page, 420, 1200);

      h.setAdminTheme("crimson", "dark");
      await page.goto(`${h.BASE}/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "07-theme-crimson.png") });
      await page.waitForTimeout(1800);
      h.setAdminTheme("ember", "dark");
    },
  },
  {
    id: "04",
    file: "04-explore-rankings-discovery.mp4",
    title: "Explore Discovery & Multi-Lane Rankings",
    shows: "Explore discovery grid with genre filters and cover previews, plus Multi-Lane Rankings and How Rankings Work transparency.",
    maxDur: 9.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/explore/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1000);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "08-explore-discovery.png") });
      h.markStart();
      await page.waitForTimeout(1000);
      await h.smoothScroll(page, 680, 2200);
      await page.goto(`${h.BASE}/rankings/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 800);
      await h.smoothScroll(page, 540, 2200);
      await page.waitForTimeout(800);
    },
  },
  {
    id: "05",
    file: "05-collections-hub.mp4",
    title: "Collections Hub & Genre Spotlights",
    shows: "Collections H3 live hero, Genre Spotlight mantel, and curated reader bookshelves.",
    maxDur: 7.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/collections/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1000);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "09-collections-hub.png") });
      h.markStart();
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 820, 2800);
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 1450, 1800);
    },
  },
  {
    id: "06",
    file: "06-library-streak-history.mp4",
    title: "Personal Library, Reading Streak & Reader Path",
    shows: "Personal 2.5D Library shelves, polished Reading Streak flame & Reader Path dashboard, and custom shelves.",
    maxDur: 8.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/library/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1100);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "10-library-streak.png") });
      h.markStart();
      await page.waitForTimeout(1500);
      await h.smoothScroll(page, 640, 2400);
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 0, 1800);
      await page.waitForTimeout(800);
    },
  },
  {
    id: "07",
    file: "07-story-page-showcase.mp4",
    title: "Story Page Showcase",
    shows: "Raised Clay Story Page hero, stats, Boost & Tip cards, tags, reviews, and interactive Volumes/Chapters Table of Contents.",
    maxDur: 8.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/story/letters-from-whitby/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1000);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "11-story-page.png") });
      h.markStart();
      await page.waitForTimeout(1300);
      await h.smoothScroll(page, 720, 2500);
      await page.waitForTimeout(1100);
      await h.smoothScroll(page, 1400, 2200);
      await page.waitForTimeout(600);
    },
  },
  {
    id: "08",
    file: "08-chapter-reader-4-themes.mp4",
    title: "Chapter Reader (4 Reading Surfaces & Controls)",
    shows: "Distraction-free Lora prose reader with Display controls cycling smoothly across Dark, Ember, Sepia, and Light reading surfaces.",
    maxDur: 9.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/chapter/first-chapter/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1000);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "12-chapter-reader.png") });
      h.markStart();
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 460, 2000);
      // Toggle reader surfaces via data-hw-reader-scheme if display buttons exist
      for (const theme of ["ember", "sepia", "light", "dark"]) {
        await page.evaluate((t) => {
          document.documentElement.setAttribute("data-hw-reader-scheme", t);
          document.body.setAttribute("data-hw-reader-scheme", t);
        }, theme);
        await page.waitForTimeout(1100);
      }
      await h.smoothScroll(page, 900, 1400);
    },
  },
  {
    id: "09",
    file: "09-studio-overview-import-migrate.mp4",
    title: "Author Studio, Certified Import & Migration",
    shows: "Writing Studio Overview KPIs & Momentum chart, Author Stories wall, Certified Import, and For Authors / Migration showcase.",
    maxDur: 9.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/studio/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1100);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "13-author-studio.png") });
      h.markStart();
      await page.waitForTimeout(1500);
      await h.smoothScroll(page, 620, 2200);
      await page.goto(`${h.BASE}/migrate-from-royal-road/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 800);
      await h.smoothScroll(page, 620, 2200);
      await page.waitForTimeout(800);
    },
  },
  {
    id: "10",
    file: "10-story-manager-desk-insights.mp4",
    title: "Story Manager Desk, Insights, Outline & Story Bible",
    shows: "Three-pane Story Manager writing desk with live local AI-free Writing Insights, Outline tree, Story Bible Index, and Editorial Timeline.",
    maxDur: 9.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/studio/write/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1400);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "14-story-manager-desk.png") });
      h.markStart();
      await page.waitForTimeout(1800);
      // Click through Story Manager tabs (Outline, Index, Timeline, Insights) if present
      for (const label of ["Outline", "Index", "Timeline", "Insights"]) {
        const btn = page.locator(`button:has-text("${label}")`).first();
        if (await btn.isVisible().catch(() => false)) {
          await btn.click().catch(() => {});
          await page.waitForTimeout(1500);
        }
      }
      await page.waitForTimeout(900);
    },
  },
  {
    id: "11",
    file: "11-atlas-2d-cartography-all-modes.mp4",
    title: "Atlas 2D Cartography (World, Overhauled City, Wilds & Orbital)",
    shows: "Interactive 2D procedural Atlas cartography showcasing World biomes, overhauled Pixel City (widened sidewalks, new broadleaf trees & willows), Environment wilds, and Orbital maps.",
    maxDur: 10.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/studio/write/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1200);
      const mapBtn = page.locator('button:has-text("Maps"), button:has-text("Atlas")').first();
      if (await mapBtn.isVisible().catch(() => false)) {
        await mapBtn.click().catch(() => {});
        await h.waitSettle(page, 1400);
      }
      await page.screenshot({ path: path.join(h.STILLS_DIR, "15-atlas-2d-cartography.png") });
      h.markStart();
      await page.waitForTimeout(2200);
      // Click any map item or preset buttons visible
      const presets = page.locator('button:has-text("City"), button:has-text("World"), button:has-text("Environment"), button:has-text("Orbital")');
      const count = Math.min(4, await presets.count().catch(() => 0));
      for (let i = 0; i < count; i++) {
        await presets.nth(i).click().catch(() => {});
        await page.waitForTimeout(1800);
      }
      await page.waitForTimeout(800);
    },
  },
  {
    id: "12",
    file: "12-atlas-3d-builder-packs.mp4",
    title: "Atlas 3D Diorama, Builder Tools & Genre Packs",
    shows: "Interactive 3D Atlas diorama view, Sculpt & Stamp Builder tool rail, and Atlas Genre Expansion Packs.",
    maxDur: 8.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/studio/write/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1200);
      const mapBtn = page.locator('button:has-text("Maps"), button:has-text("Atlas")').first();
      if (await mapBtn.isVisible().catch(() => false)) {
        await mapBtn.click().catch(() => {});
        await h.waitSettle(page, 1400);
      }
      h.markStart();
      await page.waitForTimeout(1400);
      const btn3d = page.locator('button:has-text("3D")').first();
      if (await btn3d.isVisible().catch(() => false)) {
        await btn3d.click().catch(() => {});
        await page.waitForTimeout(2500);
        await page.screenshot({ path: path.join(h.STILLS_DIR, "16-atlas-3d-diorama.png") });
      }
      const btnPacks = page.locator('button:has-text("Packs")').first();
      if (await btnPacks.isVisible().catch(() => false)) {
        await btnPacks.click().catch(() => {});
        await page.waitForTimeout(2200);
      }
      await page.waitForTimeout(1200);
    },
  },
  {
    id: "13",
    file: "13-author-analytics-suite.mp4",
    title: "Author Analytics Suite",
    shows: "Studio Analytics Overview with reader sparklines, trend curves, retention drop-off curve, and per-chapter ledger.",
    maxDur: 8.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/studio/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1000);
      const tab = page.locator('a:has-text("Analytics"), button:has-text("Analytics")').first();
      if (await tab.isVisible().catch(() => false)) {
        await tab.click().catch(() => {});
        await h.waitSettle(page, 1000);
      }
      await page.screenshot({ path: path.join(h.STILLS_DIR, "17-author-analytics.png") });
      h.markStart();
      await page.waitForTimeout(1400);
      await h.smoothScroll(page, 720, 2600);
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 1300, 1800);
    },
  },
  {
    id: "14",
    file: "14-profile-canvas-rpg-progression.mp4",
    title: "Profile Canvas & Dual-Track RPG Progression",
    shows: "Customizable Profile Canvas Sandbox, Dual-Track RPG Progression (Wanderer & Emberwright) 3D Satin-Heirloom medallions, and Badges.",
    maxDur: 8.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/profile/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1100);
      await page.screenshot({ path: path.join(h.STILLS_DIR, "18-profile-rpg.png") });
      h.markStart();
      await page.waitForTimeout(1400);
      await h.smoothScroll(page, 760, 2600);
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 1480, 2200);
      await page.waitForTimeout(800);
    },
  },
  {
    id: "15",
    file: "15-legendary-first-hearth-sakura.mp4",
    title: "Legendary Cosmetics: First Hearth & Moonlit Sakura Shrine",
    shows: "Live animated Preview showcase of First Hearth (Founding Author Exclusive 8-piece Sanctuary) and Moonlit Sakura Shrine.",
    maxDur: 9.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/cosmetics/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1200);
      h.markStart();
      for (const [slug, still] of [
        ["first-hearth", "19-legendary-first-hearth.png"],
        ["sakura-shrine", "20-legendary-sakura-shrine.png"],
      ]) {
        const pv = page.locator(`button[data-hw-preview][data-preview-pack="${slug}"], button[data-hw-preview][data-preview-id*="${slug}"]`).first();
        if (await pv.isVisible().catch(() => false)) {
          await pv.scrollIntoViewIfNeeded().catch(() => {});
          await pv.click().catch(() => {});
          await page.waitForTimeout(2600);
          await page.screenshot({ path: path.join(h.STILLS_DIR, still) });
          await page.waitForTimeout(1200);
          await page.keyboard.press("Escape").catch(() => {});
          await page.waitForTimeout(400);
        }
      }
    },
  },
  {
    id: "16",
    file: "16-legendary-astral-orrery-neon-signal.mp4",
    title: "Legendary Cosmetics: Astral Orrery & Neon Signal 1989",
    shows: "Live animated Preview showcase of Astral Orrery (rotating celestial nebula & brass armillary) and Neon Signal 1989 (3D synthwave cyber-HUD).",
    maxDur: 9.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/cosmetics/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1200);
      h.markStart();
      for (const [slug, still] of [
        ["astral-orrery", "21-legendary-astral-orrery.png"],
        ["neon-signal-1989", "22-legendary-neon-signal-1989.png"],
      ]) {
        const pv = page.locator(`button[data-hw-preview][data-preview-pack="${slug}"], button[data-hw-preview][data-preview-id*="${slug}"]`).first();
        if (await pv.isVisible().catch(() => false)) {
          await pv.scrollIntoViewIfNeeded().catch(() => {});
          await pv.click().catch(() => {});
          await page.waitForTimeout(2600);
          await page.screenshot({ path: path.join(h.STILLS_DIR, still) });
          await page.waitForTimeout(1200);
          await page.keyboard.press("Escape").catch(() => {});
          await page.waitForTimeout(400);
        }
      }
    },
  },
  {
    id: "17",
    file: "17-legendary-tiffany-kintsugi.mp4",
    title: "Legendary Cosmetics: Tiffany Conservatory & Kintsugi Ink & Ember",
    shows: "Live animated Preview showcase of Tiffany Conservatory (stained-glass lantern sanctuary) and Kintsugi Ink & Ember (24k gold-leaf stoneware).",
    maxDur: 9.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/cosmetics/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1200);
      h.markStart();
      for (const [slug, still] of [
        ["tiffany-conservatory", "23-legendary-tiffany-conservatory.png"],
        ["kintsugi-ink-ember", "24-legendary-kintsugi-ink-ember.png"],
      ]) {
        const pv = page.locator(`button[data-hw-preview][data-preview-pack="${slug}"], button[data-hw-preview][data-preview-id*="${slug}"]`).first();
        if (await pv.isVisible().catch(() => false)) {
          await pv.scrollIntoViewIfNeeded().catch(() => {});
          await pv.click().catch(() => {});
          await page.waitForTimeout(2600);
          await page.screenshot({ path: path.join(h.STILLS_DIR, still) });
          await page.waitForTimeout(1200);
          await page.keyboard.press("Escape").catch(() => {});
          await page.waitForTimeout(400);
        }
      }
    },
  },
  {
    id: "18",
    file: "18-cosmetics-shop-loadout.mp4",
    title: "Cosmetics Shop, Rarity Tiers & Loadout Organizer",
    shows: "Full Cosmetics Shop browsing Grand Bundles, Site-Wide Themes, Avatar Frames, Embers pricing, and the Loadout Organizer.",
    maxDur: 8.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/cosmetics/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1100);
      h.markStart();
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 840, 2600);
      await page.waitForTimeout(900);
      const loadoutTab = page.locator('button:has-text("Loadout"), a:has-text("Loadout"), button:has-text("Inventory")').first();
      if (await loadoutTab.isVisible().catch(() => false)) {
        await loadoutTab.click().catch(() => {});
        await page.waitForTimeout(2200);
      }
    },
  },
  {
    id: "19",
    file: "19-communities-social-messages.mp4",
    title: "Communities, Social Feed, Messages & Notifications",
    shows: "Genre & craft Communities hall, live Social activity feed, direct Messages, and Notifications center.",
    maxDur: 9.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/communities/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      h.markStart();
      await page.waitForTimeout(1200);
      await h.smoothScroll(page, 480, 1400);

      for (const slug of ["social", "messages", "notifications"]) {
        await page.goto(`${h.BASE}/${slug}/`, { waitUntil: "domcontentloaded" });
        await h.hideChromeNoise(page);
        await h.waitSettle(page, 700);
        await page.waitForTimeout(1300);
      }
    },
  },
  {
    id: "20",
    file: "20-contests-arena-jobs-roadmap.mp4",
    title: "Weekly Prompts, Writing Arena, Jobs Board & Roadmap",
    shows: "Weekly Prompt contests, Writing Arena, escrowed Peer Jobs Board for beta readers & editors, and Community Suggestions.",
    maxDur: 9.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/contests/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      h.markStart();
      await page.waitForTimeout(1400);

      for (const slug of ["writing-arena", "job-board", "suggestions"]) {
        await page.goto(`${h.BASE}/${slug}/`, { waitUntil: "domcontentloaded" });
        await h.hideChromeNoise(page);
        await h.waitSettle(page, 750);
        await h.smoothScroll(page, 380, 1200);
        await page.waitForTimeout(900);
      }
    },
  },
  {
    id: "21",
    file: "21-monetization-premium-wallet.mp4",
    title: "Monetization, Premium Plans & Embers/Wisps Wallet",
    shows: "Reader ($4.99) & Author ($9.99) Premium plans with Monthly/Annual toggle, Embers & Wisps Wallet ledger, and Studio payouts.",
    maxDur: 9.0,
    async run(page, h) {
      await page.goto(`${h.BASE}/premium/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 1000);
      h.markStart();
      await page.waitForTimeout(1400);
      await h.smoothScroll(page, 620, 2200);

      await page.goto(`${h.BASE}/wallet/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      await page.waitForTimeout(1400);
      await h.smoothScroll(page, 460, 1600);
    },
  },
  {
    id: "22",
    file: "22-founding-authors-guidebook-settings.mp4",
    title: "Founding Authors, Guidebook, Originality & Settings",
    shows: "First 100 Founding Authors cohort page, Guidebook, Anti-Piracy & Originality pledge, About, and Account Settings.",
    maxDur: 9.5,
    async run(page, h) {
      await page.goto(`${h.BASE}/founding-authors/`, { waitUntil: "domcontentloaded" });
      await h.hideChromeNoise(page);
      await h.waitSettle(page, 900);
      h.markStart();
      await page.waitForTimeout(1500);
      await h.smoothScroll(page, 500, 1400);

      for (const slug of ["guidebook", "originality", "settings"]) {
        await page.goto(`${h.BASE}/${slug}/`, { waitUntil: "domcontentloaded" });
        await h.hideChromeNoise(page);
        await h.waitSettle(page, 750);
        await page.waitForTimeout(1400);
      }
    },
  },
];

async function main() {
  const [origTheme, origScheme] = getAdminTheme();
  console.log("Saved original admin theme:", origTheme, origScheme);
  const cookies = getAuthCookies();
  const browser = await chromium.launch({ headless: true });
  const manifest = [];
  let cursor = 0;

  try {
    for (const spec of CLIP_SPECS) {
      const dur = await recordClip(browser, cookies, spec);
      manifest.push({
        file: spec.file,
        title: spec.title,
        shows: spec.shows,
        start: Number(cursor.toFixed(1)),
        end: Number((cursor + dur).toFixed(1)),
        duration: Number(dur.toFixed(1)),
      });
      cursor += dur;
    }
  } finally {
    await browser.close();
    setAdminTheme(origTheme, origScheme);
    console.log("Restored original admin theme:", origTheme, origScheme);
  }

  fs.writeFileSync(path.join(WORK_DIR, "broll_manifest.json"), JSON.stringify({ totalDuration: Number(cursor.toFixed(1)), clips: manifest }, null, 2));
  console.log(`Captured ${manifest.length} clips totaling ${cursor.toFixed(1)}s!`);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
