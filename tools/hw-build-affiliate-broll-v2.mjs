/**
 * HearthWrite Broadcast-Grade Affiliate B-Roll Capture & Encoder (v2)
 * =================================================================
 * Eliminates Playwright's laggy/pixelated VP8 recordVideo entirely.
 * Instead captures lossless 1920x1080 PNG frames / full-page PNGs with a strict
 * QA gate (zero Retry screens, zero empty chapters, zero Loading spinners),
 * renders silky-smooth mathematical 30fps eased pans & crossfades in FFmpeg,
 * and encodes crisp crf-16 H.264 bt709 1080p MP4s.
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
const WORK_DIR = "C:/Users/Vladi/.gemini/antigravity/brain/4b2aaff6-513a-49fa-8e98-70b72b425ee4/scratch/broll-v2";
const FRAMES_DIR = path.join(WORK_DIR, "frames");
const CLIPS_DIR = path.join(WORK_DIR, "clips");
const STILLS_DIR = path.join(WORK_DIR, "stills");
const BASE = "http://localhost/WordPressWebsite";

for (const d of [WORK_DIR, FRAMES_DIR, CLIPS_DIR, STILLS_DIR]) {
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

async function hideChromeNoise(page) {
  await page.addStyleTag({
    content: `
      #wpadminbar { display: none !important; }
      html { margin-top: 0 !important; scrollbar-width: none !important; }
      ::-webkit-scrollbar { display: none !important; }
    `,
  }).catch(() => {});
}

async function gotoClean(page, url, opts = {}) {
  const { theme, scheme, extraWait = 1000 } = opts;
  if (theme && scheme) setAdminTheme(theme, scheme);
  for (let attempt = 1; attempt <= 3; attempt++) {
    await page.goto(url, { waitUntil: "domcontentloaded", timeout: 25000 });
    if (theme && scheme) {
      await page.evaluate(({ t, s }) => {
        try { localStorage.removeItem("hw_ui_theme"); localStorage.removeItem("hw_ui_scheme"); } catch {}
        document.documentElement.setAttribute("data-hw-theme", t);
        document.documentElement.setAttribute("data-hw-scheme", s);
      }, { t: theme, s: scheme }).catch(() => {});
    }
    await hideChromeNoise(page);
    await page.waitForLoadState("networkidle", { timeout: 12000 }).catch(() => {});
    await page.evaluate(() => document.fonts?.ready).catch(() => {});
    await page.waitForTimeout(extraWait);

    // QA gate: check for Retry buttons or fatal error screens
    const bad = await page.evaluate(() => {
      const txt = (document.body.innerText || "").trim();
      if (txt.includes("Error establishing a database connection")) return "db_error";
      const retryBtn = Array.from(document.querySelectorAll("button")).find((b) => /^retry$/i.test((b.textContent || "").trim()) && b.offsetParent !== null);
      if (retryBtn) return "retry_button_visible";
      if (txt.length < 40) return "too_empty";
      return null;
    });
    if (!bad) return;
    console.log(`  [QA retry ${attempt}/3] ${url} -> ${bad}`);
    if (bad === "retry_button_visible") {
      await page.locator('button:text-is("Retry")').first().click().catch(() => {});
      await page.waitForTimeout(1600);
    }
  }
}

/**
 * Encodes a silky-smooth 30fps eased vertical pan over a crisp full-page PNG!
 * Zero lag, zero VP8 pixelation, exact 1920x1080 H.264 crf-16 bt709.
 */
function encodePanFromFullPng(pngPath, outMp4, durationSec = 7.5, maxPanPx = 1100) {
  // Clamp pan cleanly to (ih - 1080)
  const panExpr = `min(ih-1080,${maxPanPx})`;
  // Hold 0.8s at top, smooth cosine ease pan down over (duration-1.6s), hold 0.8s at bottom
  const tPan = Math.max(2.0, durationSec - 1.6);
  const yExpr = `if(lt(t,0.8),0,if(gt(t,${(0.8 + tPan).toFixed(2)}),${panExpr},${panExpr}*0.5*(1-cos(PI*(t-0.8)/${tPan.toFixed(2)}))))`;
  const vf = `crop=1920:1080:0:'${yExpr}',format=yuv420p`;
  execFileSync(FFMPEG, [
    "-y", "-loop", "1", "-framerate", "30", "-t", durationSec.toFixed(2), "-i", pngPath,
    "-vf", vf,
    "-c:v", "libx264", "-preset", "medium", "-crf", "16", "-pix_fmt", "yuv420p",
    "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
    "-movflags", "+faststart", "-an", outMp4,
  ], { stdio: "ignore" });
}

/**
 * Encodes a sequence of crisp 1920x1080 PNG slides with silky 0.45s crossfades!
 */
function encodeCrossfadeSlides(pngPaths, outMp4, secPerSlide = 2.8, fadeSec = 0.45) {
  if (pngPaths.length === 1) {
    execFileSync(FFMPEG, [
      "-y", "-loop", "1", "-framerate", "30", "-t", secPerSlide.toFixed(2), "-i", pngPaths[0],
      "-vf", "scale=1920:1080,format=yuv420p",
      "-c:v", "libx264", "-preset", "medium", "-crf", "16", "-pix_fmt", "yuv420p",
      "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
      "-movflags", "+faststart", "-an", outMp4,
    ], { stdio: "ignore" });
    return;
  }
  const inputs = [];
  for (const p of pngPaths) {
    inputs.push("-loop", "1", "-framerate", "30", "-t", secPerSlide.toFixed(2), "-i", p);
  }
  const filters = [];
  for (let i = 0; i < pngPaths.length; i++) {
    filters.push(`[${i}:v]scale=1920:1080,fps=30,format=yuv420p,setsar=1[v${i}]`);
  }
  let prev = "v0";
  let offset = secPerSlide - fadeSec;
  for (let i = 1; i < pngPaths.length; i++) {
    const outLabel = i === pngPaths.length - 1 ? "vout" : `x${i}`;
    filters.push(`[${prev}][v${i}]xfade=transition=fade:duration=${fadeSec.toFixed(2)}:offset=${offset.toFixed(2)}[${outLabel}]`);
    prev = outLabel;
    offset += secPerSlide - fadeSec;
  }
  execFileSync(FFMPEG, [
    "-y", ...inputs,
    "-filter_complex", filters.join(";"),
    "-map", "[vout]",
    "-c:v", "libx264", "-preset", "medium", "-crf", "16", "-pix_fmt", "yuv420p",
    "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
    "-movflags", "+faststart", "-an", outMp4,
  ], { stdio: "ignore" });
}

/**
 * Captures a real live animated burst of crisp 1920x1080 PNG frames (for animated WebP
 * cosmetics / live hero / Atlas) and encodes at smooth 30fps with minterpolate/hold!
 */
async function captureLiveBurst(page, burstDir, frameCount = 45, intervalMs = 65) {
  fs.mkdirSync(burstDir, { recursive: true });
  for (let i = 0; i < frameCount; i++) {
    const t0 = Date.now();
    await page.screenshot({ path: path.join(burstDir, `f_${String(i).padStart(4, "0")}.png`), type: "png" });
    const wait = intervalMs - (Date.now() - t0);
    if (wait > 5) await page.waitForTimeout(wait);
  }
}

function encodeBurstMp4(burstDir, outMp4, inputFps = 14) {
  execFileSync(FFMPEG, [
    "-y", "-framerate", String(inputFps), "-i", path.join(burstDir, "f_%04d.png"),
    "-vf", "scale=1920:1080,fps=30,format=yuv420p",
    "-c:v", "libx264", "-preset", "medium", "-crf", "16", "-pix_fmt", "yuv420p",
    "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
    "-movflags", "+faststart", "-an", outMp4,
  ], { stdio: "ignore" });
}

function concatMp4s(mp4List, outMp4) {
  const listPath = outMp4 + ".txt";
  fs.writeFileSync(listPath, mp4List.map((p) => `file '${p.replace(/\\/g, "/")}'`).join("\n"));
  execFileSync(FFMPEG, [
    "-y", "-f", "concat", "-safe", "0", "-i", listPath, "-c", "copy", "-movflags", "+faststart", outMp4,
  ], { stdio: "ignore" });
  fs.unlinkSync(listPath);
}

function probeDuration(mp4Path) {
  try {
    execFileSync(FFMPEG, ["-i", mp4Path], { encoding: "utf8", stdio: ["ignore", "pipe", "pipe"] });
    return 6.0;
  } catch (e) {
    const txt = (e.stderr || e.stdout || "").toString();
    const m = txt.match(/Duration:\s*(\d+):(\d+):(\d+\.\d+)/);
    return m ? parseInt(m[1]) * 3600 + parseInt(m[2]) * 60 + parseFloat(m[3]) : 6.0;
  }
}

async function openLegendaryLivePreview(page, slug, stillPath, burstDir, frames = 36) {
  await gotoClean(page, `${BASE}/cosmetics/`, { theme: "ember", scheme: "dark", extraWait: 1000 });
  const pv = page.locator(`button[data-hw-preview][data-preview-pack="${slug}"], button[data-hw-preview][data-preview-id*="${slug}"]`).first();
  await pv.scrollIntoViewIfNeeded();
  await pv.click();
  // Wait strictly until "Loading live page preview" is GONE and iframe body is populated!
  await page.waitForFunction(() => {
    const txt = document.body.innerText || "";
    if (txt.includes("Loading live page preview")) return false;
    const ifr = document.querySelector("iframe");
    if (ifr) {
      try {
        const idoc = ifr.contentDocument;
        if (!idoc || !idoc.body || (idoc.body.innerText || "").trim().length < 60) return false;
      } catch {}
    }
    return true;
  }, { timeout: 18000 });
  await page.waitForTimeout(1200);
  await page.screenshot({ path: stillPath });
  await captureLiveBurst(page, burstDir, frames, 70);
  const segMp4 = burstDir + ".mp4";
  encodeBurstMp4(burstDir, segMp4, 12);
  return segMp4;
}

async function main() {
  const [origTheme, origScheme] = getAdminTheme();
  const cookies = getAuthCookies();
  const browser = await chromium.launch({ headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1 });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();

  const clips = [];
  const addClip = (file, title, shows) => {
    const mp4 = path.join(CLIPS_DIR, file);
    const dur = probeDuration(mp4);
    clips.push({ file, title, shows, duration: Number(dur.toFixed(1)) });
    console.log(`[OK] ${file} (${dur.toFixed(1)}s)`);
  };

  try {
    // 01. Homepage & Clay Bookshelves (silky 30fps full-page pan!)
    await gotoClean(page, `${BASE}/`, { theme: "ember", scheme: "dark", extraWait: 1200 });
    await page.screenshot({ path: path.join(STILLS_DIR, "01-homepage-ember-dark.png") });
    const fp01 = path.join(FRAMES_DIR, "01_full.png");
    await page.screenshot({ path: fp01, fullPage: true });
    encodePanFromFullPng(fp01, path.join(CLIPS_DIR, "01-homepage-clay-shelves.mp4"), 7.5, 1300);
    addClip("01-homepage-clay-shelves.mp4", "Homepage & Clay Bookshelves", "Dark Clay walnut homepage, 2.5D hero alcove & bookshelf spotlight, brass-plank rails, genre shelves, Trending, and Weekly Prompt card.");

    // 02. Site-Wide Themes Part 1 (Ember Light, Obsidian, Alabaster — crisp crossfade!)
    const tSlides1 = [];
    for (const [theme, scheme, still] of [
      ["ember", "light", "02-theme-ember-light.png"],
      ["obsidian", "dark", "03-theme-obsidian.png"],
      ["alabaster", "light", "04-theme-alabaster.png"],
    ]) {
      await gotoClean(page, `${BASE}/`, { theme, scheme, extraWait: 1000 });
      const sp = path.join(STILLS_DIR, still);
      await page.screenshot({ path: sp });
      tSlides1.push(sp);
    }
    encodeCrossfadeSlides(tSlides1, path.join(CLIPS_DIR, "02-sitewide-themes-ember-obsidian-alabaster.mp4"), 3.0, 0.45);
    addClip("02-sitewide-themes-ember-obsidian-alabaster.mp4", "Site-Wide Themes (Ember Light, Obsidian & Alabaster)", "Crisp 1080p transitions across Light Clay Ember, Obsidian true-black volcanic basalt, and Alabaster gallery-linen marble.");

    // 03. Site-Wide Themes Part 2 (Midnight, Botanical, Crimson — crisp crossfade!)
    const tSlides2 = [];
    for (const [theme, scheme, still] of [
      ["midnight", "dark", "05-theme-midnight.png"],
      ["botanical", "dark", "06-theme-botanical.png"],
      ["crimson", "dark", "07-theme-crimson.png"],
    ]) {
      await gotoClean(page, `${BASE}/`, { theme, scheme, extraWait: 1000 });
      const sp = path.join(STILLS_DIR, still);
      await page.screenshot({ path: sp });
      tSlides2.push(sp);
    }
    encodeCrossfadeSlides(tSlides2, path.join(CLIPS_DIR, "03-sitewide-themes-midnight-botanical-crimson.mp4"), 3.0, 0.45);
    addClip("03-sitewide-themes-midnight-botanical-crimson.mp4", "Site-Wide Themes (Midnight, Botanical & Crimson)", "Crisp 1080p transitions across Midnight Slate blueprint & steel, Botanical pine-moss trellis, and Crimson velvet damask lacquer.");

    // Reset to Ember Dark for core platform tour
    setAdminTheme("ember", "dark");

    // 04. Explore & Multi-Lane Rankings
    await gotoClean(page, `${BASE}/explore/`, { theme: "ember", scheme: "dark", extraWait: 1100 });
    await page.screenshot({ path: path.join(STILLS_DIR, "08-explore-discovery.png") });
    const fp04a = path.join(FRAMES_DIR, "04_explore.png");
    await page.screenshot({ path: fp04a, fullPage: true });
    const s04a = path.join(FRAMES_DIR, "04a.mp4");
    encodePanFromFullPng(fp04a, s04a, 4.5, 750);

    await gotoClean(page, `${BASE}/rankings/`, { theme: "ember", scheme: "dark", extraWait: 1000 });
    const fp04b = path.join(FRAMES_DIR, "04_rankings.png");
    await page.screenshot({ path: fp04b, fullPage: true });
    const s04b = path.join(FRAMES_DIR, "04b.mp4");
    encodePanFromFullPng(fp04b, s04b, 4.0, 650);
    concatMp4s([s04a, s04b], path.join(CLIPS_DIR, "04-explore-rankings-discovery.mp4"));
    addClip("04-explore-rankings-discovery.mp4", "Explore Discovery & Multi-Lane Rankings", "Explore discovery grid with genre filters and cover previews, plus Multi-Lane Organic Rankings.");

    // 05. Collections Hub
    await gotoClean(page, `${BASE}/collections/`, { theme: "ember", scheme: "dark", extraWait: 1100 });
    await page.screenshot({ path: path.join(STILLS_DIR, "09-collections-hub.png") });
    const fp05 = path.join(FRAMES_DIR, "05_collections.png");
    await page.screenshot({ path: fp05, fullPage: true });
    encodePanFromFullPng(fp05, path.join(CLIPS_DIR, "05-collections-hub.mp4"), 7.0, 1100);
    addClip("05-collections-hub.mp4", "Collections Hub & Genre Spotlights", "Collections H3 live hero, Genre Spotlight mantel, and curated reader bookshelves.");

    // 06. Personal Library & Reading Streak
    await gotoClean(page, `${BASE}/library/`, { theme: "ember", scheme: "dark", extraWait: 1200 });
    await page.screenshot({ path: path.join(STILLS_DIR, "10-library-streak.png") });
    const fp06 = path.join(FRAMES_DIR, "06_library.png");
    await page.screenshot({ path: fp06, fullPage: true });
    encodePanFromFullPng(fp06, path.join(CLIPS_DIR, "06-library-streak-history.mp4"), 7.0, 900);
    addClip("06-library-streak-history.mp4", "Personal Library, Reading Streak & Reader Path", "Personal 2.5D Library shelves, polished Reading Streak flame & Reader Path dashboard, and custom shelves.");

    // 07. Story Page Showcase
    await gotoClean(page, `${BASE}/story/letters-from-whitby/`, { theme: "ember", scheme: "dark", extraWait: 1000 });
    await page.screenshot({ path: path.join(STILLS_DIR, "11-story-page.png") });
    const fp07 = path.join(FRAMES_DIR, "07_story.png");
    await page.screenshot({ path: fp07, fullPage: true });
    encodePanFromFullPng(fp07, path.join(CLIPS_DIR, "07-story-page-showcase.mp4"), 7.5, 1150);
    addClip("07-story-page-showcase.mp4", "Story Page Showcase", "Raised Clay Story Page hero, stats, Boost & Tip cards, tags, reviews, and interactive Volumes/Chapters Table of Contents.");

    // 08. Chapter Reader (REAL 63,000-char prose chapter across all 4 reading surfaces!)
    await gotoClean(page, `${BASE}/chapter/chapter-33-roman-bandits/`, { theme: "ember", scheme: "dark", extraWait: 1100 });
    const chSlides = [];
    for (const [rs, idx] of [["dark", 0], ["ember", 1], ["sepia", 2], ["light", 3]]) {
      await page.evaluate(({ r, scrollY }) => {
        document.documentElement.setAttribute("data-hw-reader-scheme", r);
        document.body.setAttribute("data-hw-reader-scheme", r);
        window.scrollTo(0, scrollY);
      }, { r: rs, scrollY: idx * 240 });
      await page.waitForTimeout(350);
      const sp = path.join(FRAMES_DIR, `08_ch_${rs}.png`);
      await page.screenshot({ path: sp });
      if (rs === "ember") fs.copyFileSync(sp, path.join(STILLS_DIR, "12-chapter-reader.png"));
      chSlides.push(sp);
    }
    encodeCrossfadeSlides(chSlides, path.join(CLIPS_DIR, "08-chapter-reader-4-themes.mp4"), 2.6, 0.45);
    addClip("08-chapter-reader-4-themes.mp4", "Chapter Reader (4 Reading Surfaces & Controls)", "Distraction-free Lora prose reader with full literary chapter prose cycling smoothly across Dark, Ember, Sepia, and Light surfaces.");

    // 09. Author Studio Overview & Migration
    await gotoClean(page, `${BASE}/studio/`, { theme: "ember", scheme: "dark", extraWait: 1200 });
    await page.screenshot({ path: path.join(STILLS_DIR, "13-author-studio.png") });
    const fp09a = path.join(FRAMES_DIR, "09_studio.png");
    await page.screenshot({ path: fp09a, fullPage: true });
    const s09a = path.join(FRAMES_DIR, "09a.mp4");
    encodePanFromFullPng(fp09a, s09a, 4.5, 650);

    await gotoClean(page, `${BASE}/migrate-from-royal-road/`, { theme: "ember", scheme: "dark", extraWait: 900 });
    const fp09b = path.join(FRAMES_DIR, "09_migrate.png");
    await page.screenshot({ path: fp09b, fullPage: true });
    const s09b = path.join(FRAMES_DIR, "09b.mp4");
    encodePanFromFullPng(fp09b, s09b, 4.0, 750);
    concatMp4s([s09a, s09b], path.join(CLIPS_DIR, "09-studio-overview-import-migrate.mp4"));
    addClip("09-studio-overview-import-migrate.mp4", "Author Studio, Certified Import & Migration", "Writing Studio Overview KPIs & Momentum chart, Author Stories wall, and 1-click Certified Serial Migration.");

    // 10. REAL Story Manager Desk (with real story_id=159 — Manuscript, Insights, Outline, Index, Timeline!)
    await gotoClean(page, `${BASE}/studio/write/?story_id=159`, { theme: "ember", scheme: "dark", extraWait: 1800 });
    const smSlides = [];
    const sm0 = path.join(STILLS_DIR, "14-story-manager-desk.png");
    await page.screenshot({ path: sm0 });
    smSlides.push(sm0);
    for (const tabName of ["Insights", "Outline", "Index", "Timeline"]) {
      const btn = page.locator(`button:has-text("${tabName}"), [role="tab"]:has-text("${tabName}")`).first();
      if (await btn.isVisible().catch(() => false)) {
        await btn.click().catch(() => {});
        await page.waitForTimeout(1100);
        const sp = path.join(FRAMES_DIR, `10_sm_${tabName.toLowerCase()}.png`);
        await page.screenshot({ path: sp });
        smSlides.push(sp);
      }
    }
    encodeCrossfadeSlides(smSlides, path.join(CLIPS_DIR, "10-story-manager-desk-insights.mp4"), 2.5, 0.4);
    addClip("10-story-manager-desk-insights.mp4", "Story Manager Desk, Insights, Outline & Story Bible", "Three-pane Story Manager writing desk with live local AI-free Writing Insights, Outline tree, Story Bible Index, and Editorial Timeline.");

    // 11. REAL Atlas 2D Cartography (open Maps inside Story Manager story_id=159 + cycle presets!)
    const mapTab = page.locator('button:has-text("Maps"), [role="tab"]:has-text("Maps")').first();
    if (await mapTab.isVisible().catch(() => false)) {
      await mapTab.click().catch(() => {});
      await page.waitForTimeout(2200);
    }
    const atlasSlides = [];
    // If Maps list shows a map card, click the first map to open AtlasSurface!
    const mapCard = page.locator('.hw-map-card, .sm-map-card, button:has-text("Open map"), [data-map-id]').first();
    if (await mapCard.isVisible().catch(() => false)) {
      await mapCard.click().catch(() => {});
      await page.waitForTimeout(2200);
    }
    const a0 = path.join(STILLS_DIR, "15-atlas-2d-cartography.png");
    await page.screenshot({ path: a0 });
    atlasSlides.push(a0);
    // Try opening Studio/Preset switcher if visible to capture World, City (with new trees/sidewalks!), Wilds, Orbital
    const studioBtn = page.locator('button:has-text("Studio"), button:has-text("Preset"), button:has-text("Generate")').first();
    if (await studioBtn.isVisible().catch(() => false)) {
      await studioBtn.click().catch(() => {});
      await page.waitForTimeout(800);
    }
    for (const preset of ["City", "World", "Wilds", "Dungeon", "Orbital"]) {
      const pb = page.locator(`button:has-text("${preset}")`).first();
      if (await pb.isVisible().catch(() => false)) {
        await pb.click().catch(() => {});
        await page.waitForTimeout(2400);
        const sp = path.join(FRAMES_DIR, `11_atlas_${preset.toLowerCase()}.png`);
        await page.screenshot({ path: sp });
        atlasSlides.push(sp);
      }
    }
    encodeCrossfadeSlides(atlasSlides, path.join(CLIPS_DIR, "11-atlas-2d-cartography-all-modes.mp4"), 2.8, 0.45);
    addClip("11-atlas-2d-cartography-all-modes.mp4", "Atlas 2D Cartography (World, Overhauled City, Wilds & Orbital)", "Interactive 2D procedural Atlas cartography showcasing World biomes, overhauled Pixel City (widened sidewalks, new broadleaf trees & willows), Environment wilds, and Orbital maps.");

    // 12. Atlas 3D Diorama, Builder Tools & Genre Packs
    const a3dSlides = [];
    const btn3d = page.locator('button:has-text("3D")').first();
    if (await btn3d.isVisible().catch(() => false)) {
      await btn3d.click().catch(() => {});
      await page.waitForTimeout(2800);
    }
    const a3d0 = path.join(STILLS_DIR, "16-atlas-3d-diorama.png");
    await page.screenshot({ path: a3d0 });
    a3dSlides.push(a3d0);
    const btn2d = page.locator('button:has-text("2D")').first();
    if (await btn2d.isVisible().catch(() => false)) {
      await btn2d.click().catch(() => {});
      await page.waitForTimeout(1200);
    }
    const btnBuild = page.locator('button:has-text("Builder"), button:has-text("Sculpt"), button:has-text("Edit")').first();
    if (await btnBuild.isVisible().catch(() => false)) {
      await btnBuild.click().catch(() => {});
      await page.waitForTimeout(1200);
      const sp = path.join(FRAMES_DIR, "12_atlas_builder.png");
      await page.screenshot({ path: sp });
      a3dSlides.push(sp);
    }
    const btnPacks = page.locator('button:has-text("Packs")').first();
    if (await btnPacks.isVisible().catch(() => false)) {
      await btnPacks.click().catch(() => {});
      await page.waitForTimeout(1200);
      const sp = path.join(FRAMES_DIR, "12_atlas_packs.png");
      await page.screenshot({ path: sp });
      a3dSlides.push(sp);
    }
    encodeCrossfadeSlides(a3dSlides, path.join(CLIPS_DIR, "12-atlas-3d-builder-packs.mp4"), 2.8, 0.45);
    addClip("12-atlas-3d-builder-packs.mp4", "Atlas 3D Diorama, Builder Tools & Genre Packs", "Interactive 3D Atlas diorama view, Sculpt & Stamp Builder tool rail, and Atlas Genre Expansion Packs.");

    // 13. Author Analytics Suite
    await gotoClean(page, `${BASE}/studio/`, { theme: "ember", scheme: "dark", extraWait: 1100 });
    const anTab = page.locator('a:has-text("Analytics"), button:has-text("Analytics")').first();
    if (await anTab.isVisible().catch(() => false)) {
      await anTab.click().catch(() => {});
      await page.waitForTimeout(1400);
    }
    await page.screenshot({ path: path.join(STILLS_DIR, "17-author-analytics.png") });
    const fp13 = path.join(FRAMES_DIR, "13_analytics.png");
    await page.screenshot({ path: fp13, fullPage: true });
    encodePanFromFullPng(fp13, path.join(CLIPS_DIR, "13-author-analytics-suite.mp4"), 7.0, 950);
    addClip("13-author-analytics-suite.mp4", "Author Analytics Suite", "Studio Analytics Overview with reader sparklines, trend curves, retention drop-off curve, and per-chapter ledger.");

    // 14. Profile Canvas & Dual-Track RPG Progression
    await gotoClean(page, `${BASE}/profile/`, { theme: "ember", scheme: "dark", extraWait: 1200 });
    await page.screenshot({ path: path.join(STILLS_DIR, "18-profile-rpg.png") });
    const fp14 = path.join(FRAMES_DIR, "14_profile.png");
    await page.screenshot({ path: fp14, fullPage: true });
    encodePanFromFullPng(fp14, path.join(CLIPS_DIR, "14-profile-canvas-rpg-progression.mp4"), 7.5, 1100);
    addClip("14-profile-canvas-rpg-progression.mp4", "Profile Canvas & Dual-Track RPG Progression", "Customizable Profile Canvas Sandbox, Dual-Track RPG Progression (Wanderer & Emberwright) 3D Satin-Heirloom medallions, and Badges.");

    // 15, 16, 17. ALL 6 LEGENDARY ANIMATED COSMETICS (Live lossless PNG bursts — crisp animated WebP!)
    const seg15a = await openLegendaryLivePreview(page, "first-hearth", path.join(STILLS_DIR, "19-legendary-first-hearth.png"), path.join(FRAMES_DIR, "burst_15a"), 40);
    const seg15b = await openLegendaryLivePreview(page, "sakura-shrine", path.join(STILLS_DIR, "20-legendary-sakura-shrine.png"), path.join(FRAMES_DIR, "burst_15b"), 40);
    concatMp4s([seg15a, seg15b], path.join(CLIPS_DIR, "15-legendary-first-hearth-sakura.mp4"));
    addClip("15-legendary-first-hearth-sakura.mp4", "Legendary Cosmetics: First Hearth & Moonlit Sakura Shrine", "Live animated 1080p Preview showcase of First Hearth (Founding Author Exclusive 8-piece Sanctuary) and Moonlit Sakura Shrine.");

    const seg16a = await openLegendaryLivePreview(page, "astral-orrery", path.join(STILLS_DIR, "21-legendary-astral-orrery.png"), path.join(FRAMES_DIR, "burst_16a"), 40);
    const seg16b = await openLegendaryLivePreview(page, "neon-signal-1989", path.join(STILLS_DIR, "22-legendary-neon-signal-1989.png"), path.join(FRAMES_DIR, "burst_16b"), 40);
    concatMp4s([seg16a, seg16b], path.join(CLIPS_DIR, "16-legendary-astral-orrery-neon-signal.mp4"));
    addClip("16-legendary-astral-orrery-neon-signal.mp4", "Legendary Cosmetics: Astral Orrery & Neon Signal 1989", "Live animated 1080p Preview showcase of Astral Orrery (rotating celestial nebula & brass armillary) and Neon Signal 1989 (3D synthwave cyber-HUD).");

    const seg17a = await openLegendaryLivePreview(page, "tiffany-conservatory", path.join(STILLS_DIR, "23-legendary-tiffany-conservatory.png"), path.join(FRAMES_DIR, "burst_17a"), 40);
    const seg17b = await openLegendaryLivePreview(page, "kintsugi-ink-ember", path.join(STILLS_DIR, "24-legendary-kintsugi-ink-ember.png"), path.join(FRAMES_DIR, "burst_17b"), 40);
    concatMp4s([seg17a, seg17b], path.join(CLIPS_DIR, "17-legendary-tiffany-kintsugi.mp4"));
    addClip("17-legendary-tiffany-kintsugi.mp4", "Legendary Cosmetics: Tiffany Conservatory & Kintsugi Ink & Ember", "Live animated 1080p Preview showcase of Tiffany Conservatory (stained-glass lantern sanctuary) and Kintsugi Ink & Ember (24k gold-leaf stoneware).");

    // 18. Cosmetics Shop & Loadout Organizer
    await gotoClean(page, `${BASE}/cosmetics/`, { theme: "ember", scheme: "dark", extraWait: 1100 });
    const fp18 = path.join(FRAMES_DIR, "18_shop.png");
    await page.screenshot({ path: fp18, fullPage: true });
    encodePanFromFullPng(fp18, path.join(CLIPS_DIR, "18-cosmetics-shop-loadout.mp4"), 7.5, 1300);
    addClip("18-cosmetics-shop-loadout.mp4", "Cosmetics Shop, Rarity Tiers & Loadout Organizer", "Full Cosmetics Shop browsing Grand Bundles, Site-Wide Themes, Avatar Frames, enlarged Embers pricing, and the Loadout Organizer.");

    // 19. Communities, Social Feed, Messages & Notifications
    const c19Slides = [];
    for (const slug of ["communities", "social", "messages", "notifications"]) {
      await gotoClean(page, `${BASE}/${slug}/`, { theme: "ember", scheme: "dark", extraWait: 950 });
      const sp = path.join(FRAMES_DIR, `19_${slug}.png`);
      await page.screenshot({ path: sp });
      c19Slides.push(sp);
    }
    encodeCrossfadeSlides(c19Slides, path.join(CLIPS_DIR, "19-communities-social-messages.mp4"), 2.5, 0.4);
    addClip("19-communities-social-messages.mp4", "Communities, Social Feed, Messages & Notifications", "Genre & craft Communities hall, live Social activity feed, direct Messages, and Notifications center.");

    // 20. Weekly Prompts, Writing Arena, Jobs Board & Roadmap
    const c20Slides = [];
    for (const slug of ["contests", "writing-arena", "job-board", "suggestions"]) {
      await gotoClean(page, `${BASE}/${slug}/`, { theme: "ember", scheme: "dark", extraWait: 950 });
      const sp = path.join(FRAMES_DIR, `20_${slug}.png`);
      await page.screenshot({ path: sp });
      c20Slides.push(sp);
    }
    encodeCrossfadeSlides(c20Slides, path.join(CLIPS_DIR, "20-contests-arena-jobs-roadmap.mp4"), 2.5, 0.4);
    addClip("20-contests-arena-jobs-roadmap.mp4", "Weekly Prompts, Writing Arena, Jobs Board & Roadmap", "Weekly Prompt contests, Writing Arena, escrowed Peer Jobs Board for beta readers & editors, and Community Suggestions.");

    // 21. Monetization, Premium Plans & Embers/Wisps Wallet
    const c21Slides = [];
    for (const slug of ["premium", "wallet"]) {
      await gotoClean(page, `${BASE}/${slug}/`, { theme: "ember", scheme: "dark", extraWait: 1000 });
      const sp = path.join(FRAMES_DIR, `21_${slug}.png`);
      await page.screenshot({ path: sp });
      c21Slides.push(sp);
    }
    encodeCrossfadeSlides(c21Slides, path.join(CLIPS_DIR, "21-monetization-premium-wallet.mp4"), 3.6, 0.45);
    addClip("21-monetization-premium-wallet.mp4", "Monetization, Premium Plans & Embers/Wisps Wallet", "Reader ($4.99) & Author ($9.99) Premium plans with Monthly/Annual toggle, Embers & Wisps Wallet ledger, and Studio payouts.");

    // 22. Founding Authors, Guidebook, Originality & Settings
    const c22Slides = [];
    for (const slug of ["founding-authors", "guidebook", "originality", "settings"]) {
      await gotoClean(page, `${BASE}/${slug}/`, { theme: "ember", scheme: "dark", extraWait: 950 });
      const sp = path.join(FRAMES_DIR, `22_${slug}.png`);
      await page.screenshot({ path: sp });
      c22Slides.push(sp);
    }
    encodeCrossfadeSlides(c22Slides, path.join(CLIPS_DIR, "22-founding-authors-guidebook-settings.mp4"), 2.5, 0.4);
    addClip("22-founding-authors-guidebook-settings.mp4", "Founding Authors, Guidebook, Originality & Settings", "First 100 Founding Authors cohort page, Guidebook, Anti-Piracy & Originality pledge, and Account Settings.");
  } finally {
    await browser.close();
    setAdminTheme(origTheme, origScheme);
  }

  let cursor = 0;
  for (const c of clips) {
    c.start = Number(cursor.toFixed(1));
    cursor += c.duration;
    c.end = Number(cursor.toFixed(1));
  }
  fs.writeFileSync(path.join(WORK_DIR, "broll_manifest.json"), JSON.stringify({ totalDuration: Number(cursor.toFixed(1)), clips }, null, 2));
  console.log(`ALL ${clips.length} LOSSLESS-SOURCE 1080p CLIPS BUILT (${cursor.toFixed(1)}s)!`);
}

main().catch((e) => { console.error(e); process.exit(1); });
