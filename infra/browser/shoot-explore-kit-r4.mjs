/**
 * Explore kit-token r4 shots — hw_shot_test (43) only.
 * Outputs: panel 390 dark / 1440 light, plus 1440 dark grid + search.
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const EXPLORE = `${SITE}/explore/`;
const ART = process.env.HW_R4_ART || "C:\\opt\\cursor\\artifacts";
const OUT = process.env.HW_R4_OUT || "C:\\Users\\Tre\\hw-ui-packs\\explore-build\\kit-r4";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";

fs.mkdirSync(ART, { recursive: true });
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

async function login(browser) {
  const statePath = path.join(OUT, ".shot-auth.json");
  const ctx = await browser.newContext();
  await stubAjax(ctx);
  const page = await ctx.newPage();
  await page.goto(`${SITE}/login/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.fill("#hw-auth-user", SHOT_USER);
  await page.fill("#hw-auth-pass", SHOT_PASS);
  await page.click("#hw-auth-submit");
  await page.waitForURL((url) => !url.pathname.includes("/login"), { timeout: 60_000 }).catch(() => {});
  await page.goto(`${SITE}/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  const logged = await page.evaluate(() => document.body.classList.contains("logged-in"));
  if (!logged) throw new Error("login failed — not logged-in");
  const cookies = await ctx.cookies();
  const loggedCookie = cookies.find((c) => c.name.startsWith("wordpress_logged_in_"));
  const uname = loggedCookie?.value ? decodeURIComponent(loggedCookie.value.split("|")[0]) : "";
  if (uname && uname !== SHOT_USER) throw new Error(`logged in as ${uname}, expected ${SHOT_USER}`);
  await ctx.storageState({ path: statePath });
  await ctx.close();
  console.log("auth ok", uname || SHOT_USER);
  return statePath;
}

async function setPalette(page, palette) {
  await page.evaluate((p) => {
    document.documentElement.setAttribute("data-hw-palette", p);
    document.documentElement.setAttribute(
      "data-hw-scheme",
      p === "light" || p === "sepia" ? "light" : "dark"
    );
    try {
      localStorage.setItem("hw-explore-palette", p);
      localStorage.setItem("hw-home-palette", p);
    } catch (_) {}
  }, palette);
}

async function hardGoto(page, url) {
  await page.goto(url, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.reload({ waitUntil: "networkidle", timeout: 120_000 }).catch(() =>
    page.waitForLoadState("networkidle", { timeout: 30_000 }).catch(() => {})
  );
  await page.waitForSelector(".hw-e7-page, #hw-explore-root", { timeout: 60_000 });
  await page.waitForTimeout(800);
}

async function openPanel(page) {
  const btn = page.locator(".hw-e7-fbtn, button.hw-e7-fbtn").first();
  await btn.click({ timeout: 15_000 });
  await page.waitForSelector(".hw-e7-panel", { state: "visible", timeout: 15_000 });
  // Seed a couple of genres so the panel shows actives like prior shots.
  const horror = page.locator(".hw-e7-panel__gen").filter({ hasText: /Horror/i }).first();
  const mystery = page.locator(".hw-e7-panel__gen").filter({ hasText: /Mystery/i }).first();
  if (await horror.count()) await horror.click().catch(() => {});
  if (await mystery.count()) await mystery.click().catch(() => {});
  await page.waitForTimeout(400);
}

async function save(page, name) {
  const destArt = path.join(ART, name);
  const destOut = path.join(OUT, name);
  await page.screenshot({ path: destArt, fullPage: false });
  fs.copyFileSync(destArt, destOut);
  const st = fs.statSync(destArt);
  console.log("shot", name, st.size, "B");
  return st.size;
}

async function run() {
  const browser = await chromium.launch({ headless: true });
  const auth = await login(browser);

  // 390 dark panel
  {
    const ctx = await browser.newContext({
      storageState: auth,
      viewport: { width: 390, height: 844 },
      deviceScaleFactor: 2,
      isMobile: true,
      hasTouch: true,
    });
    await stubAjax(ctx);
    const page = await ctx.newPage();
    await hardGoto(page, EXPLORE);
    await setPalette(page, "dark");
    await page.reload({ waitUntil: "networkidle", timeout: 60_000 }).catch(() => {});
    await page.waitForSelector(".hw-e7-page", { timeout: 60_000 });
    await openPanel(page);
    await save(page, "build-390-panel-dark-r4.png");
    await ctx.close();
  }

  // 1440 light panel
  {
    const ctx = await browser.newContext({
      storageState: auth,
      viewport: { width: 1440, height: 900 },
      deviceScaleFactor: 1,
    });
    await stubAjax(ctx);
    const page = await ctx.newPage();
    await hardGoto(page, EXPLORE);
    await setPalette(page, "light");
    await page.reload({ waitUntil: "networkidle", timeout: 60_000 }).catch(() => {});
    await page.waitForSelector(".hw-e7-page", { timeout: 60_000 });
    await openPanel(page);
    await save(page, "build-1440-panel-light-r4.png");
    await ctx.close();
  }

  // 1440 dark grid + search (closed panel)
  {
    const ctx = await browser.newContext({
      storageState: auth,
      viewport: { width: 1440, height: 900 },
      deviceScaleFactor: 1,
    });
    await stubAjax(ctx);
    const page = await ctx.newPage();
    await hardGoto(page, EXPLORE);
    await setPalette(page, "dark");
    await page.reload({ waitUntil: "networkidle", timeout: 60_000 }).catch(() => {});
    await page.waitForSelector(".hw-e7-page", { timeout: 60_000 });
    // Apply a couple filters via URL so search chips show, then closed view.
    await page.goto(`${EXPLORE}?genres=horror,mystery&match=any`, {
      waitUntil: "networkidle",
      timeout: 120_000,
    }).catch(() => {});
    await setPalette(page, "dark");
    await page.waitForSelector(".hw-e7-qbar", { timeout: 60_000 });
    await page.waitForTimeout(600);
    await save(page, "build-1440-search-dark-r4.png");
    // Scroll to grid
    await page.locator(".hw-e7-grid, .hw-e7-shelf").first().scrollIntoViewIfNeeded().catch(() => {});
    await page.waitForTimeout(400);
    await save(page, "build-1440-grid-dark-r4.png");
    await ctx.close();
  }

  await browser.close();
  console.log("done →", ART);
}

run().catch((err) => {
  console.error(err);
  process.exit(1);
});
