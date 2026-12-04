/**
 * Collections Want to Read +/check pin shots (Q1).
 * hw_shot_test (43) only; stub mutating AJAX so shots stay local.
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const OUT = process.env.HW_WTR_PIN_OUT || "C:\\Users\\Tre\\hw-ui-packs\\collections-build";
const ART = process.env.HW_WTR_PIN_ART || "C:\\opt\\cursor\\artifacts";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";

fs.mkdirSync(OUT, { recursive: true });
fs.mkdirSync(ART, { recursive: true });

async function stubMutations(ctx) {
  const fulfillOk = (route) =>
    route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        data: { status: "want_to_read", want_to_read_count: 1 },
      }),
    });

  await ctx.route("**/wp-admin/admin-ajax.php*", (route) => {
    const req = route.request();
    if (req.method() !== "POST") return route.continue();
    const body = req.postData() || "";
    if (/action=hw_set_reader_status/i.test(body)) return fulfillOk(route);
    if (!/action=(hw_)?(get|fetch|load|read|list)_/i.test(body)) {
      return route.fulfill({
        status: 200,
        contentType: "application/json",
        body: '{"success":true,"data":{}}',
      });
    }
    return route.continue();
  });

  await ctx.route("**/hearthwrite/v1/ajax/**", (route) => {
    if (route.request().method() !== "POST") return route.continue();
    const url = route.request().url();
    if (/hw_set_reader_status/i.test(url)) return fulfillOk(route);
    return route.fulfill({
      status: 200,
      contentType: "application/json",
      body: '{"success":true,"data":{}}',
    });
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

async function labelPage(page, text) {
  await page.evaluate((t) => {
    let el = document.getElementById("hw-shot-label");
    if (!el) {
      el = document.createElement("div");
      el.id = "hw-shot-label";
      el.setAttribute(
        "style",
        "position:fixed;left:12px;bottom:12px;z-index:99999;padding:8px 12px;border-radius:8px;" +
          "font:700 13px/1.2 system-ui,sans-serif;background:rgb(26,18,12);color:rgb(245,235,224);" +
          "box-shadow:0 0 0 1px rgba(255,244,232,.35),0 8px 24px rgba(0,0,0,.45);pointer-events:none;",
      );
      document.body.appendChild(el);
    }
    el.textContent = t;
  }, text);
}

async function waitCollections(page) {
  await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.waitForSelector(".hw-h3[data-hw-collections='h3-9c']", { timeout: 90_000 });
  await page.waitForSelector(".wtr-pin", { timeout: 60_000 });
  await page.waitForTimeout(400);
}

async function loginShotUser(browser) {
  const statePath = path.join(OUT, ".shot-auth-wtr-pin.json");
  if (!fs.existsSync(statePath)) {
    throw new Error(
      `Missing ${statePath} — mint with C:\\xampp\\php\\php.exe (hw_shot_test cookie), not wp-login.`,
    );
  }
  const ctx = await browser.newContext({ storageState: statePath });
  await stubMutations(ctx);
  const page = await ctx.newPage();
  await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
  const info = await page.evaluate(async () => {
    const logged = document.body.classList.contains("logged-in");
    let uid = null;
    try {
      const r = await fetch("/WordPressWebsite/wp-json/wp/v2/users/me", { credentials: "include" });
      if (r.ok) {
        const j = await r.json();
        uid = j?.id ?? null;
      }
    } catch {
      /* ignore */
    }
    const boot = window.HearthwriteCollections || {};
    return { logged, uid, bootLogged: Boolean(boot.loggedIn) };
  });
  await ctx.close();
  if (info.uid === 1) throw new Error("Refusing to shoot as user 1 (admin). Use hw_shot_test (43).");
  if (!info.logged && !info.bootLogged) {
    throw new Error(`Not logged in as hw_shot_test. ${JSON.stringify(info)}`);
  }
  if (info.uid != null && info.uid !== 43) {
    throw new Error(`Expected uid 43, got ${info.uid}`);
  }
  console.log("auth", info, "→", statePath);
  return statePath;
}

async function shotClip(page, sel, outPath, pad = 16) {
  const el = page.locator(sel).first();
  await el.scrollIntoViewIfNeeded();
  await page.waitForTimeout(150);
  const box = await el.boundingBox();
  if (!box) throw new Error(`no box for ${sel}`);
  const clip = {
    x: Math.max(0, Math.floor(box.x - pad)),
    y: Math.max(0, Math.floor(box.y - pad)),
    width: Math.ceil(box.width + pad * 2),
    height: Math.ceil(box.height + pad * 2),
  };
  await page.screenshot({ path: outPath, clip });
  const artPath = path.join(ART, path.basename(outPath));
  fs.copyFileSync(outPath, artPath);
  console.log("wrote", outPath);
}

async function viewportShot(page, outPath) {
  await page.screenshot({ path: outPath });
  fs.copyFileSync(outPath, path.join(ART, path.basename(outPath)));
  console.log("wrote", outPath);
}

const browser = await chromium.launch({ channel: "chrome" });

try {
  // --- Logged out ---
  {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await stubMutations(ctx);
    const page = await ctx.newPage();
    await waitCollections(page);
    await hideFixedChrome(page);
    await page.evaluate(() => {
      document.documentElement.setAttribute("data-hw-palette", "dark");
      document.documentElement.setAttribute("data-hw-scheme", "dark");
    });
    await labelPage(page, "simulated: logged-out (+ → login)");
    await shotClip(
      page,
      ".hw-coll-trending__lead .bk, .hw-coll-trending__cov .bk",
      path.join(OUT, "coll-wtr-pin-loggedout-lead-1440-dark.png"),
      24,
    );
    await shotClip(page, ".rail-sec .books .bk", path.join(OUT, "coll-wtr-pin-loggedout-rail-1440-dark.png"), 20);
    await viewportShot(page, path.join(OUT, "coll-wtr-pin-loggedout-1440-dark.png"));
    await ctx.close();
  }

  const auth = await loginShotUser(browser);

  // --- Logged in: default +, hover, added (forced), placement vs Follow ---
  {
    const ctx = await browser.newContext({
      viewport: { width: 1440, height: 900 },
      storageState: auth,
    });
    await stubMutations(ctx);
    const page = await ctx.newPage();
    await waitCollections(page);
    await hideFixedChrome(page);
    await page.evaluate(() => {
      document.documentElement.setAttribute("data-hw-palette", "dark");
      document.documentElement.setAttribute("data-hw-scheme", "dark");
    });

    // Ensure first rail pin is + (not already saved) for default/hover shots
    await page.evaluate(() => {
      document.querySelectorAll(".rail-sec:not(.wtr-sec) .wtr-pin.is-on").forEach((btn) => {
        btn.classList.remove("is-on");
        btn.setAttribute("aria-pressed", "false");
      });
    });

    await labelPage(page, "default: + (Want to Read)");
    await shotClip(page, ".rail-sec:not(.wtr-sec) .books .bk", path.join(OUT, "coll-wtr-pin-default-rail-1440-dark.png"), 20);

    const pin = page.locator(".rail-sec:not(.wtr-sec) .books .bk .wtr-pin").first();
    await pin.scrollIntoViewIfNeeded();
    await pin.hover();
    await labelPage(page, "simulated: hover");
    await shotClip(page, ".rail-sec:not(.wtr-sec) .books .bk", path.join(OUT, "coll-wtr-pin-hover-rail-1440-dark.png"), 20);

    // Force added (check) state without relying on live library contents
    await page.evaluate(() => {
      const btn = document.querySelector(".rail-sec:not(.wtr-sec) .books .bk .wtr-pin");
      if (btn) {
        btn.classList.add("is-on");
        btn.setAttribute("aria-pressed", "true");
        btn.setAttribute("aria-label", (btn.getAttribute("aria-label") || "").replace(/^Add/, "Remove"));
        btn.innerHTML =
          '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M3.4 8.2 6.6 11.4 12.6 4.6"></path></svg>';
      }
    });
    await labelPage(page, "simulated: added (check)");
    await shotClip(page, ".rail-sec:not(.wtr-sec) .books .bk", path.join(OUT, "coll-wtr-pin-added-rail-1440-dark.png"), 20);

    // Placement: Follow (overlay bottom) vs + (top-right) — hover cover to reveal Follow
    await page.evaluate(() => {
      const btn = document.querySelector(".rail-sec:not(.wtr-sec) .books .bk .wtr-pin");
      if (btn) {
        btn.classList.remove("is-on");
        btn.setAttribute("aria-pressed", "false");
      }
    });
    const cover = page.locator(".rail-sec:not(.wtr-sec) .books .bk").first();
    await cover.hover();
    await page.waitForTimeout(250);
    await labelPage(page, "placement: + top-right · Follow overlay-bottom (.fo)");
    await shotClip(page, ".rail-sec:not(.wtr-sec) .books .bk", path.join(OUT, "coll-wtr-pin-placement-follow-1440-dark.png"), 24);

    // Trending lead + thumbs
    await labelPage(page, "Trending lead: + top-right · rank top-left");
    await shotClip(page, ".hw-coll-trending__cov .bk, .hw-coll-trending__lead .bk", path.join(OUT, "coll-wtr-pin-trending-lead-1440-dark.png"), 20);
    await labelPage(page, "Trending thumbs: + top-right · rank top-left");
    await shotClip(page, ".hw-coll-trending__list", path.join(OUT, "coll-wtr-pin-trending-thumbs-1440-dark.png"), 16);

    await viewportShot(page, path.join(OUT, "coll-wtr-pin-in-1440-dark.png"));
    await ctx.close();
  }
} finally {
  await browser.close();
}

console.log("done →", OUT);
