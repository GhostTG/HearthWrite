/**
 * Layout width + plank shadow shots → C:\Users\Tre\hw-width-shadow\
 * Login as hw_shot_test (43) only; stub non-read admin-ajax POSTs.
 * Fresh browser context (no persistent profile).
 *
 * Usage:
 *   node infra/browser/shoot-width-shadow.mjs before   # plank-end crops only (develop)
 *   node infra/browser/shoot-width-shadow.mjs after    # full matrix + widths.json
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const OUT = process.env.HW_WIDTH_SHADOW_OUT || "C:\\Users\\Tre\\hw-width-shadow";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";
const PHASE = process.argv[2] || "after";

const PAGES = [
  { id: "home", path: "/" },
  { id: "explore", path: "/explore/" },
  { id: "collections", path: "/collections/" },
  { id: "library", path: "/library/" },
];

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
  const uid = await page.evaluate(async () => {
    try {
      const r = await fetch("/WordPressWebsite/wp-json/wp/v2/users/me", { credentials: "include" });
      if (!r.ok) return null;
      const j = await r.json();
      return j?.id ?? null;
    } catch {
      return null;
    }
  });
  if (uid === 1) throw new Error("Refusing to shoot as user 1 (admin). Use hw_shot_test (43).");
  if (uid != null && uid !== 43) console.warn("shot user id is", uid, "(expected 43)");
  const statePath = path.join(OUT, ".shot-auth.json");
  await ctx.storageState({ path: statePath });
  await ctx.close();
  console.log("auth uid", uid, "→", statePath);
  return statePath;
}

async function measureContent(page) {
  return page.evaluate(() => {
    const pick = [
      ".hw-h3 .W",
      ".hw-e7-w",
      ".hw-library-app__stage",
      ".hw-stage--wide",
      ".hw-stage--content",
      "[data-hw-layout-content]",
    ];
    let el = null;
    for (const sel of pick) {
      const found = document.querySelector(sel);
      if (found) {
        const r = found.getBoundingClientRect();
        if (r.width > 200) {
          el = found;
          break;
        }
      }
    }
    if (!el) {
      return { selector: null, left: null, right: null, width: null };
    }
    const r = el.getBoundingClientRect();
    const sel = pick.find((s) => el.matches(s)) || el.className;
    return {
      selector: typeof sel === "string" ? sel : el.className,
      left: Math.round(r.left * 100) / 100,
      right: Math.round(r.right * 100) / 100,
      width: Math.round(r.width * 100) / 100,
    };
  });
}

async function findPlankForCrop(page) {
  return page.evaluate(() => {
    const planks = [...document.querySelectorAll(".hw-h3 .rail-track > .plank, .hw-h3 .plank")];
    let best = null;
    for (const p of planks) {
      p.scrollIntoView({ block: "center", inline: "nearest" });
      const r = p.getBoundingClientRect();
      if (r.width < 300) continue;
      best = { x: r.left, y: r.top, w: r.width, h: r.height };
      if (r.top >= 40 && r.bottom <= window.innerHeight - 10) break;
    }
    return best;
  });
}

async function shotPlankEnd(page, outPath) {
  const box = await findPlankForCrop(page);
  if (!box) throw new Error("no plank for crop");
  const vp = page.viewportSize() || { width: 1440, height: 900 };
  const clipW = 240;
  const clipH = Math.min(120, Math.max(80, Math.ceil(box.h + 60)));
  let x = Math.floor(box.x + box.w - clipW);
  let y = Math.floor(box.y - 12);
  x = Math.max(0, Math.min(x, vp.width - clipW));
  y = Math.max(0, Math.min(y, vp.height - clipH));
  await page.screenshot({
    path: outPath,
    clip: { x, y, width: Math.min(clipW, vp.width - x), height: Math.min(clipH, vp.height - y) },
  });
  console.log("wrote", outPath, { x, y, box });
}

async function waitPage(page, id) {
  if (id === "home") {
    await page.waitForSelector(".hw-h3 .W, .hw-h3 .plank", { timeout: 90_000 });
  } else if (id === "explore") {
    await page.waitForSelector(".hw-e7-w, .hw-h3 .plank", { timeout: 90_000 });
  } else if (id === "collections") {
    await page.waitForSelector(".hw-h3 .W, .leaders-track, .plank", { timeout: 90_000 });
  } else {
    await page.waitForSelector(".hw-library-app__stage, .hw-library-app", { timeout: 90_000 });
  }
  await page.waitForTimeout(350);
}

async function main() {
  const browser = await chromium.launch({ headless: true });
  let authPath;
  try {
    authPath = await loginShotUser(browser);
    const ctx = await browser.newContext({ storageState: authPath });
    await stubAjax(ctx);
    const page = await ctx.newPage();

    if (PHASE === "before") {
      for (const palette of ["light", "sepia"]) {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(`${SITE}/collections/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
        await waitPage(page, "collections");
        await setPalette(page, palette);
        await page.waitForTimeout(200);
        // Prefer Author Collections shelf if present
        await page.evaluate(() => {
          const secs = [...document.querySelectorAll(".rail-sec, .sec, .hw-h3 .sh")];
          const hit = secs.find((el) => /author collections/i.test(el.textContent || ""));
          hit?.scrollIntoView({ block: "center" });
        });
        await page.waitForTimeout(200);
        await shotPlankEnd(page, path.join(OUT, `plank-end-before-1440-${palette}.png`));
      }
      await ctx.close();
      return;
    }

    const widths = {};
    for (const width of [1366, 1440, 1600, 1920]) {
      widths[width] = {};
      await page.setViewportSize({ width, height: 900 });
      for (const p of PAGES) {
        await page.goto(`${SITE}${p.path}`, { waitUntil: "domcontentloaded", timeout: 120_000 });
        await waitPage(page, p.id);
        await setPalette(page, "light");
        await page.waitForTimeout(150);
        widths[width][p.id] = await measureContent(page);
        console.log(width, p.id, widths[width][p.id]);
      }
    }
    fs.writeFileSync(path.join(OUT, "widths.json"), JSON.stringify(widths, null, 2) + "\n");
    console.log("wrote widths.json");

    for (const width of [1440, 1920]) {
      for (const palette of ["light", "dark"]) {
        await page.setViewportSize({ width, height: 900 });
        for (const p of PAGES) {
          await page.goto(`${SITE}${p.path}`, { waitUntil: "domcontentloaded", timeout: 120_000 });
          await waitPage(page, p.id);
          await setPalette(page, palette);
          await page.waitForTimeout(200);
          const out = path.join(OUT, `${p.id}-${width}-${palette}.png`);
          await page.screenshot({ path: out, fullPage: false });
          console.log("wrote", out);
        }
      }
    }

    for (const palette of ["light", "sepia"]) {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`${SITE}/collections/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await waitPage(page, "collections");
      await setPalette(page, palette);
      await page.evaluate(() => {
        const secs = [...document.querySelectorAll(".rail-sec, .sec, .hw-h3 .sh")];
        const hit = secs.find((el) => /author collections/i.test(el.textContent || ""));
        hit?.scrollIntoView({ block: "center" });
      });
      await page.waitForTimeout(200);
      await shotPlankEnd(page, path.join(OUT, `plank-end-after-1440-${palette}.png`));
    }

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
