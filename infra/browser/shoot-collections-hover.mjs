/**
 * Collections hover/plank shots → C:\Users\Tre\hw-collections-hover\
 * Login as hw_shot_test (43) only; stub non-read admin-ajax POSTs.
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const OUT = process.env.HW_COLLECTIONS_HOVER_OUT || "C:\\Users\\Tre\\hw-collections-hover";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";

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

async function hideFixedChrome(page) {
  await page.addStyleTag({
    content: `
      .hw-phone-tabbar,
      .hw-phone-more,
      .hw-site-header.hw-global-nav {
        visibility: hidden !important;
        pointer-events: none !important;
      }
    `,
  });
}

async function setPalette(page, palette) {
  await page.evaluate((p) => {
    document.documentElement.setAttribute("data-hw-palette", p);
    document.documentElement.setAttribute("data-hw-scheme", p === "light" ? "light" : "dark");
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

async function shotClip(page, selector, outPath, pad = 12) {
  const el = page.locator(selector).first();
  await el.scrollIntoViewIfNeeded();
  await page.waitForTimeout(180);
  const box = await el.boundingBox();
  if (!box) throw new Error(`no box for ${selector}`);
  const vp = page.viewportSize();
  const x = Math.max(0, Math.floor(box.x - pad));
  const y = Math.max(0, Math.floor(box.y - pad));
  const width = Math.min((vp?.width ?? 1440) - x, Math.ceil(box.width + pad * 2));
  const height = Math.min((vp?.height ?? 900) - y, Math.ceil(box.height + pad * 2));
  await page.screenshot({ path: outPath, clip: { x, y, width: Math.max(80, width), height: Math.max(80, height) } });
  console.log("wrote", outPath);
}

async function shootSession(browser, { auth, label }) {
  const ctx = await browser.newContext(auth ? { storageState: auth } : {});
  await stubAjax(ctx);
  const page = await ctx.newPage();

  for (const width of [1440, 390]) {
    const height = width === 390 ? 844 : 900;
    for (const palette of ["dark", "light"]) {
      await page.setViewportSize({ width, height });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".hw-coll-trending, .leaders-track, .gfeat", { timeout: 60_000 });
      await hideFixedChrome(page);
      await setPalette(page, palette);
      await page.waitForTimeout(250);

      const base = `${label}-${width}-${palette}`;
      await shotClip(page, ".hw-coll-trending", path.join(OUT, `${base}-trending.png`));
      await shotClip(page, ".gfeat", path.join(OUT, `${base}-spotlight-feat.png`));

      // Full-width leaders + Critically Acclaimed for plank alignment
      await page.evaluate(() => {
        const leaders = document.querySelector(".leaders");
        const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
          /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
        );
        leaders?.scrollIntoView({ block: "center" });
        crit?.scrollIntoView({ block: "center" });
      });
      await page.waitForTimeout(200);
      const pair = await page.evaluate(() => {
        const leaders = document.querySelector(".leaders");
        const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
          /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
        );
        if (!leaders || !crit) return null;
        const a = leaders.getBoundingClientRect();
        const b = crit.getBoundingClientRect();
        const top = Math.min(a.top, b.top);
        const bottom = Math.max(a.bottom, b.bottom);
        return { y: Math.max(0, top - 16), h: bottom - top + 32 };
      });
      if (pair) {
        const vp = page.viewportSize();
        await page.screenshot({
          path: path.join(OUT, `${base}-leaders-vs-critically.png`),
          clip: {
            x: 0,
            y: Math.floor(pair.y),
            width: vp?.width ?? width,
            height: Math.min((vp?.height ?? height) - Math.floor(pair.y), Math.ceil(pair.h)),
          },
        });
        console.log("wrote", path.join(OUT, `${base}-leaders-vs-critically.png`));
      }

      // Hover-state shots (desktop only — prove no reveal)
      if (width === 1440) {
        await page.locator(".hw-coll-trending__cov .bk").first().hover();
        await page.waitForTimeout(200);
        await shotClip(page, ".hw-coll-trending__lead", path.join(OUT, `${base}-trending-1-hover.png`));
        await page.locator(".gfeat .bk").first().hover();
        await page.waitForTimeout(200);
        await shotClip(page, ".gfeat", path.join(OUT, `${base}-spotlight-feat-hover.png`));
      }
    }
  }

  await ctx.close();
}

const browser = await chromium.launch({ channel: "chrome" });
try {
  console.log("guest shots…");
  await shootSession(browser, { auth: null, label: "guest" });
  console.log("login hw_shot_test…");
  const auth = await loginShotUser(browser);
  console.log("logged-in shots…");
  await shootSession(browser, { auth, label: "user43" });
} finally {
  await browser.close();
}
console.log("done →", OUT);
