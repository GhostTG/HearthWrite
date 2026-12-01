/**
 * Weekly Prompt B shots → C:\Users\Tre\hw-ui-packs\weekly-prompt-b\shots\
 * Login as hw_shot_test (43) only; stub non-read admin-ajax POSTs.
 * Fresh browser context. Palette via hw:sitePalette.
 *
 *   node infra/browser/shoot-weekly-prompt-b.mjs
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const OUT = process.env.HW_WP_B_OUT || "C:\\Users\\Tre\\hw-ui-packs\\weekly-prompt-b\\shots";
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

async function assertShotUser(page) {
  await page.goto(`${SITE}/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  const info = await page.evaluate(() => ({
    logged: document.body.classList.contains("logged-in"),
    bodyClass: document.body.className.slice(0, 160),
  }));
  if (!info.logged) {
    throw new Error(`Refusing to shoot: not logged in as ${SHOT_USER}. ${JSON.stringify(info)}`);
  }
  return info;
}

async function loginShotUser(browser) {
  const statePath = path.join(OUT, ".shot-auth.json");
  if (fs.existsSync(statePath)) {
    try {
      const ctx = await browser.newContext({ storageState: statePath });
      await stubAjax(ctx);
      const page = await ctx.newPage();
      await assertShotUser(page);
      const cookies = await ctx.cookies();
      const logged = cookies.find((c) => c.name.startsWith("wordpress_logged_in_"));
      const uname = logged?.value ? decodeURIComponent(logged.value.split("|")[0]) : "";
      if (uname && uname !== SHOT_USER) {
        throw new Error(`storageState user is ${uname}, expected ${SHOT_USER}`);
      }
      await ctx.close();
      console.log("auth reuse", uname || SHOT_USER);
      return statePath;
    } catch (err) {
      console.warn("auth reuse failed:", err.message);
    }
  }

  const ctx = await browser.newContext();
  await stubAjax(ctx);
  const page = await ctx.newPage();
  await page.goto(`${SITE}/wp-login.php`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  if (await page.locator("#user_login").count()) {
    await page.fill("#user_login", SHOT_USER);
    await page.fill("#user_pass", SHOT_PASS);
    await page.click("#wp-submit");
    await page.waitForURL((url) => !url.pathname.includes("wp-login"), { timeout: 60_000 }).catch(() => {});
  }
  await assertShotUser(page);
  const cookies = await ctx.cookies();
  const logged = cookies.find((c) => c.name.startsWith("wordpress_logged_in_"));
  const uname = logged?.value ? decodeURIComponent(logged.value.split("|")[0]) : "";
  if (uname !== SHOT_USER) {
    throw new Error(`Refusing to shoot: logged in as ${uname || "unknown"}, expected ${SHOT_USER}`);
  }
  await ctx.storageState({ path: statePath });
  await ctx.close();
  console.log("auth login", uname);
  return statePath;
}

async function setPalette(page, palette) {
  await page.addInitScript((p) => {
    try {
      localStorage.setItem("hw:sitePalette", p);
    } catch (_) {}
  }, palette);
  await page.evaluate((p) => {
    try {
      localStorage.setItem("hw:sitePalette", p);
    } catch (_) {}
    const h = document.documentElement;
    h.setAttribute("data-hw-palette", p);
    h.setAttribute("data-hw-scheme", p);
    h.setAttribute("data-theme", p);
  }, palette);
}

async function waitHub(page) {
  await page.waitForSelector(".hw-h3.wp2 .wp2-h1, .hw-h3.wp2 .pband", { timeout: 90_000 });
  await page.waitForTimeout(600);
}

async function shot(page, name) {
  const file = path.join(OUT, name);
  await page.screenshot({ path: file, fullPage: false });
  console.log("shot", name);
}

async function shotFull(page, name) {
  const file = path.join(OUT, name);
  await page.screenshot({ path: file, fullPage: true });
  console.log("shot", name);
}

async function runPalette(browser, statePath, palette, width) {
  const ctx = await browser.newContext({
    storageState: statePath,
    viewport: { width, height: width <= 400 ? 844 : 900 },
    deviceScaleFactor: 1,
  });
  await stubAjax(ctx);
  const page = await ctx.newPage();
  await setPalette(page, palette);
  await page.goto(`${SITE}/writing-arena/`, { waitUntil: "networkidle", timeout: 120_000 });
  await setPalette(page, palette);
  await waitHub(page);

  const tag = palette === "dark" ? "dark" : "light";
  const w = String(width);
  await shot(page, `wp-b-${tag}-${w}.png`);
  await shotFull(page, `wp-b-${tag}-${w}-full.png`);

  if (palette === "dark" && width === 1440) {
    const row = page.locator(".wp2-row").first();
    if (await row.count()) {
      await row.hover();
      await page.waitForTimeout(350);
      await shot(page, `wp-b-dark-1440-hover-row.png`);
      // Label: simulated hover affordance on response row (no Book/--hw-hv-* on develop yet).
    }
  }

  await ctx.close();
}

async function main() {
  const browser = await chromium.launch({ headless: true });
  let statePath;
  try {
    statePath = await loginShotUser(browser);
    await runPalette(browser, statePath, "dark", 1440);
    await runPalette(browser, statePath, "dark", 390);
    await runPalette(browser, statePath, "light", 1440);
  } finally {
    await browser.close();
    const auth = path.join(OUT, ".shot-auth.json");
    if (fs.existsSync(auth)) {
      fs.unlinkSync(auth);
      console.log("deleted", auth);
    }
  }
  console.log("done →", OUT);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
