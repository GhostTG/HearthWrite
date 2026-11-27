/**
 * Layout width + plank shadow shots → C:\Users\Tre\hw-width-shadow\
 * Login as hw_shot_test (43) only; stub non-read admin-ajax POSTs.
 * Fresh browser context (no persistent profile).
 *
 *   node infra/browser/shoot-width-shadow.mjs after
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";
import { PNG } from "pngjs";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const OUT = process.env.HW_WIDTH_SHADOW_OUT || "C:\\Users\\Tre\\hw-width-shadow";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";

const PAGES = [
  { id: "home", path: "/" },
  { id: "explore", path: "/explore/" },
  { id: "collections", path: "/collections/" },
  { id: "library", path: "/library/" },
];

fs.mkdirSync(OUT, { recursive: true });

function siteRestMe() {
  try {
    const u = new URL(SITE);
    const base = u.pathname.replace(/\/$/, "");
    return `${u.origin}${base}/wp-json/wp/v2/users/me`;
  } catch {
    return `${SITE.replace(/\/$/, "")}/wp-json/wp/v2/users/me`;
  }
}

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

async function setPalette(page, palette) {
  await page.evaluate((p) => {
    document.documentElement.setAttribute("data-hw-palette", p);
    document.documentElement.setAttribute(
      "data-hw-scheme",
      p === "light" || p === "sepia" ? "light" : "dark"
    );
  }, palette);
}

async function loginShotUser(browser) {
  const ctx = await browser.newContext();
  await stubAjax(ctx);
  const page = await ctx.newPage();
  await page.goto(`${SITE}/login/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.waitForSelector("#hw-auth-user", { timeout: 60_000 });
  await page.fill("#hw-auth-user", SHOT_USER);
  await page.fill("#hw-auth-pass", SHOT_PASS);
  await page.click("#hw-auth-submit");
  await page.waitForURL((url) => !/\/login\/?$/.test(url.pathname), { timeout: 60_000 }).catch(() => {});
  const meUrl = siteRestMe();
  const uid = await page.evaluate(async (url) => {
    try {
      const r = await fetch(url, { credentials: "include" });
      if (!r.ok) return null;
      const j = await r.json();
      return j?.id ?? null;
    } catch {
      return null;
    }
  }, meUrl);
  if (uid !== 43) {
    throw new Error(`Refusing to shoot: expected hw_shot_test id 43, got ${uid}. me=${meUrl}`);
  }
  const statePath = path.join(OUT, ".shot-auth.json");
  await ctx.storageState({ path: statePath });
  await ctx.close();
  console.log("auth uid", uid, "→", statePath);
  return statePath;
}

async function waitPage(page, id) {
  if (id === "home") {
    await page.waitForSelector(".hw-h3 .W .plank", { timeout: 90_000 });
  } else if (id === "explore") {
    await page.waitForSelector(".hw-e7-w", { timeout: 90_000 });
    await page.waitForFunction(
      () => {
        const empty = document.querySelector(".hw-e7-empty");
        const books = document.querySelectorAll(".hw-e7-books .bk, .hw-e7-books [role='listitem']");
        const loading = document.querySelector(".hw-e7-loading");
        if (loading) return false;
        return books.length > 0 || !!empty;
      },
      { timeout: 90_000 }
    );
    const n = await page.locator(".hw-e7-books [role='listitem'], .hw-e7-books .bk").count();
    if (n < 1) throw new Error("Explore loaded with 0 stories — refusing empty shot");
  } else if (id === "collections") {
    await page.waitForSelector(".hw-h3 .W .plank, .rail-sec .plank", { timeout: 90_000 });
  } else {
    await page.waitForSelector(".hw-library-app__stage, .hw-library-app", { timeout: 90_000 });
  }
  await page.waitForTimeout(400);
}

async function measurePage(page, id) {
  return page.evaluate((pageId) => {
    const rect = (el) => {
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return {
        left: Math.round(r.left * 100) / 100,
        right: Math.round(r.right * 100) / 100,
        width: Math.round(r.width * 100) / 100,
        top: Math.round(r.top * 100) / 100,
        bottom: Math.round(r.bottom * 100) / 100,
      };
    };
    const contentSel =
      pageId === "explore"
        ? ".hw-e7-w"
        : pageId === "library"
          ? ".hw-library-app__stage"
          : ".hw-h3 .W";
    const content = document.querySelector(contentSel);
    const out = { content: rect(content), contentSelector: contentSel };

    if (pageId === "explore") {
      const shelf = document.querySelector(".hw-e7-shelf-rail");
      const plank = shelf?.querySelector(".plank");
      const books = shelf?.querySelector(".hw-e7-books");
      out.exploreShelf = rect(shelf);
      out.explorePlank = rect(plank);
      out.exploreBooks = rect(books);
    }
    if (pageId === "home" || pageId === "collections") {
      const popular =
        [...document.querySelectorAll(".rail-sec, .sec")].find((el) =>
          /popular|recently updated|critically acclaimed/i.test(el.querySelector(".st, h2, h3")?.textContent || "")
        ) || document.querySelector(".rail-sec, .sec .shelf");
      const rail = popular?.querySelector(".rail, .ssclip, .aclip");
      const plank = popular?.querySelector(".rail-track > .plank, .plank");
      out.carouselSection = popular?.querySelector(".st, h2, h3")?.textContent?.trim() || null;
      out.carouselRail = rect(rail);
      out.carouselPlank = rect(plank);
    }
    return out;
  }, id);
}

async function findVisiblePlank(page) {
  return page.evaluate(() => {
    const planks = [...document.querySelectorAll(".hw-h3 .rail-track > .plank, .hw-e7-shelf-rail .plank, .hw-h3 .plank")];
    for (const p of planks) {
      p.scrollIntoView({ block: "center", inline: "nearest" });
      const r = p.getBoundingClientRect();
      if (r.width > 400 && r.top >= 40 && r.bottom <= window.innerHeight - 20) {
        return { x: r.left, y: r.top, w: r.width, h: r.height };
      }
    }
    const any = planks.find((p) => p.getBoundingClientRect().width > 200);
    if (!any) return null;
    any.scrollIntoView({ block: "center" });
    const r = any.getBoundingClientRect();
    return { x: r.left, y: r.top, w: r.width, h: r.height };
  });
}

function samplePngFalloff(pngBuf, { plankLocalX, plankBottomY, plankW }) {
  const png = PNG.sync.read(pngBuf);
  const rows = [6, 12, 20];
  const samples = {};
  for (const dy of rows) {
    const y = Math.min(png.height - 1, Math.max(0, Math.round(plankBottomY + dy)));
    const row = [];
    for (let dx = -60; dx <= 60; dx += 5) {
      const x = Math.min(png.width - 1, Math.max(0, Math.round(plankLocalX + plankW + dx)));
      const i = (png.width * y + x) << 2;
      const r = png.data[i];
      const g = png.data[i + 1];
      const b = png.data[i + 2];
      // Darkness vs cream: lower luma = more shadow
      const luma = Math.round(0.2126 * r + 0.7152 * g + 0.0722 * b);
      row.push({ dx, x, y, r, g, b, luma });
    }
    samples[`dy${dy}`] = row;
  }
  // Detect hard step: max |Δluma| between adjacent samples near the end (dx -10..10)
  const steps = {};
  for (const dy of rows) {
    const row = samples[`dy${dy}`];
    let maxStep = 0;
    let at = null;
    for (let i = 1; i < row.length; i++) {
      if (row[i].dx < -15 || row[i].dx > 15) continue;
      const step = Math.abs(row[i].luma - row[i - 1].luma);
      if (step > maxStep) {
        maxStep = step;
        at = row[i].dx;
      }
    }
    steps[`dy${dy}`] = { maxStep, at };
  }
  return { samples, steps };
}

async function shotPlankEnd(page, outPath, samplePath) {
  const box = await findVisiblePlank(page);
  if (!box) throw new Error("no plank for crop");
  const vp = page.viewportSize() || { width: 1440, height: 900 };
  const clipW = 480;
  const clipH = 160;
  let x = Math.floor(box.x + box.w - 180);
  let y = Math.floor(box.y - 40);
  x = Math.max(0, Math.min(x, vp.width - clipW));
  y = Math.max(0, Math.min(y, vp.height - clipH));
  const buf = await page.screenshot({
    path: outPath,
    type: "png",
    clip: { x, y, width: Math.min(clipW, vp.width - x), height: Math.min(clipH, vp.height - y) },
  });
  console.log("wrote", outPath, { x, y, box });

  const plankLocalX = box.x - x;
  const plankBottomY = box.y + box.h - y;
  const falloff = samplePngFalloff(buf, { plankLocalX, plankBottomY, plankW: box.w });
  fs.writeFileSync(samplePath, JSON.stringify({ crop: outPath, box, clip: { x, y, clipW, clipH }, ...falloff }, null, 2) + "\n");
  console.log("wrote", samplePath, "steps", falloff.steps);
  return falloff;
}

async function main() {
  const browser = await chromium.launch({ headless: true });
  let authPath;
  try {
    authPath = await loginShotUser(browser);
    const ctx = await browser.newContext({ storageState: authPath });
    await stubAjax(ctx);
    const page = await ctx.newPage();

    const widths = {};
    for (const width of [1366, 1440, 1600, 1920]) {
      widths[width] = {};
      await page.setViewportSize({ width, height: 1100 });
      for (const p of PAGES) {
        await page.goto(`${SITE}${p.path}`, { waitUntil: "domcontentloaded", timeout: 120_000 });
        await waitPage(page, p.id);
        await setPalette(page, "light");
        await page.waitForTimeout(200);
        widths[width][p.id] = await measurePage(page, p.id);
        console.log(width, p.id, widths[width][p.id].content, widths[width][p.id].explorePlank || widths[width][p.id].carouselPlank);
      }
    }
    fs.writeFileSync(path.join(OUT, "widths.json"), JSON.stringify(widths, null, 2) + "\n");
    console.log("wrote widths.json");

    for (const width of [1440, 1920]) {
      for (const palette of ["light", "dark"]) {
        await page.setViewportSize({ width, height: 1100 });
        for (const p of PAGES) {
          await page.goto(`${SITE}${p.path}`, { waitUntil: "domcontentloaded", timeout: 120_000 });
          await waitPage(page, p.id);
          await setPalette(page, palette);
          await page.waitForTimeout(250);
          const out = path.join(OUT, `${p.id}-${width}-${palette}.png`);
          await page.screenshot({ path: out, fullPage: true });
          console.log("wrote", out);
        }
      }
    }

    const shadowSamples = {};
    for (const palette of ["light", "sepia", "ember", "dark"]) {
      await page.setViewportSize({ width: 1440, height: 1100 });
      await page.goto(`${SITE}/collections/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await waitPage(page, "collections");
      await setPalette(page, palette);
      await page.evaluate(() => {
        const secs = [...document.querySelectorAll(".rail-sec, .sec, .hw-h3 .sh")];
        const hit = secs.find((el) => /author collections|popular|critically/i.test(el.textContent || ""));
        hit?.scrollIntoView({ block: "center" });
      });
      await page.waitForTimeout(300);
      const falloff = await shotPlankEnd(
        page,
        path.join(OUT, `plank-end-after-1440-${palette}.png`),
        path.join(OUT, `plank-shadow-samples-${palette}.json`)
      );
      shadowSamples[palette] = falloff.steps;
    }
    fs.writeFileSync(path.join(OUT, "plank-shadow-samples.json"), JSON.stringify(shadowSamples, null, 2) + "\n");

    await ctx.close();
  } finally {
    await browser.close();
    const auth = path.join(OUT, ".shot-auth.json");
    if (fs.existsSync(auth)) fs.unlinkSync(auth);
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
