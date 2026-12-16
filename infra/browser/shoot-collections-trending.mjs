/**
 * Collections Trending shots → C:\Users\Tre\hw-trending-12b\
 * Login as hw_shot_test only; stub non-read admin-ajax POSTs.
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const OUT = process.env.HW_TRENDING_SHOT_OUT || "C:\\Users\\Tre\\hw-trending-12b";
const MOCKUP = process.env.HW_TRENDING_MOCKUP || "C:\\hw-mockups\\collections-v12\\collections-12b.html";
const SHOT_USER = process.env.HW_SHOT_USER || "hw_shot_test";
const SHOT_PASS = process.env.HW_SHOT_PASS || "hw_shot_test";

fs.mkdirSync(OUT, { recursive: true });

const shots = [
  { name: "trending-1440-dark", width: 1440, height: 900, palette: "dark" },
  { name: "trending-1440-light", width: 1440, height: 900, palette: "light" },
  { name: "trending-1920-dark", width: 1920, height: 1080, palette: "dark" },
  { name: "trending-1920-light", width: 1920, height: 1080, palette: "light" },
  { name: "trending-390-dark", width: 390, height: 844, palette: "dark" },
  { name: "trending-390-light", width: 390, height: 844, palette: "light" },
];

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

async function loginShotUser(browser) {
  const ctx = await browser.newContext();
  await stubAjax(ctx);
  const page = await ctx.newPage();
  await page.goto(`${SITE}/wp-login.php`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.fill("#user_login", SHOT_USER);
  await page.fill("#user_pass", SHOT_PASS);
  await page.click("#wp-submit");
  await page.waitForURL((url) => !url.pathname.includes("wp-login"), { timeout: 60_000 }).catch(() => {});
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
  if (uid === 1) {
    throw new Error("Refusing to shoot as user 1 (admin). Use hw_shot_test (43).");
  }
  const statePath = path.join(OUT, ".shot-auth.json");
  await ctx.storageState({ path: statePath });
  await ctx.close();
  console.log("auth uid", uid, "→", statePath);
  return statePath;
}

async function shootSection(page, width, height, outPath) {
  const el = page.locator(".hw-coll-trending").first();
  await el.scrollIntoViewIfNeeded();
  await page.waitForTimeout(200);
  const box = await el.boundingBox();
  const y = Math.max(0, Math.floor((box?.y ?? 0) - 8));
  const h = Math.min(height - y, Math.ceil((box?.height ?? height) + 24));
  await page.screenshot({
    path: outPath,
    clip: { x: 0, y, width, height: Math.max(120, h) },
  });
  console.log("wrote", outPath);
}

const browser = await chromium.launch({ channel: "chrome" });
let statePath;
try {
  statePath = await loginShotUser(browser);
} catch (e) {
  console.warn("login skipped — logged-out shots:", e.message);
  statePath = undefined;
}

for (const job of shots) {
  const phone = job.width < 600;
  const ctx = await browser.newContext({
    viewport: { width: job.width, height: job.height },
    isMobile: phone,
    hasTouch: phone,
    storageState: statePath,
  });
  await stubAjax(ctx);
  const page = await ctx.newPage();
  await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.waitForSelector(".hw-coll-trending", { timeout: 60_000 });
  await hideFixedChrome(page);
  const scheme = job.palette === "light" || job.palette === "sepia" ? "light" : "dark";
  await page.evaluate(
    ({ palette, scheme }) => {
      document.documentElement.setAttribute("data-hw-palette", palette);
      document.documentElement.setAttribute("data-hw-scheme", scheme);
      document.querySelector(`.hw-h3-themes button[data-theme="${palette}"]`)?.click();
    },
    { palette: job.palette, scheme },
  );
  await page.evaluate(async () => {
    document.querySelectorAll("img[loading=lazy]").forEach((img) => {
      img.loading = "eager";
    });
    await Promise.all(
      [...document.images].map((img) =>
        img.complete
          ? null
          : new Promise((r) => {
              img.onload = img.onerror = r;
            }),
      ),
    );
  });
  await page.waitForTimeout(600);
  await shootSection(page, job.width, job.height, path.join(OUT, `${job.name}.png`));
  await ctx.close();
}

/* Side-by-side: 12b mockup vs build at 1440 dark */
{
  const W = 1440;
  const mockPath = path.join(OUT, "_mock-1440-dark.png");
  const prior = "C:\\Users\\Tre\\hwv12\\12b-dark-1440.png";
  if (fs.existsSync(prior)) {
    fs.copyFileSync(prior, mockPath);
  } else if (fs.existsSync(MOCKUP)) {
    const ctx = await browser.newContext({ viewport: { width: W, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(`file:///${MOCKUP.replace(/\\/g, "/")}`, { waitUntil: "domcontentloaded", timeout: 60_000 });
    await page.waitForTimeout(500);
    await page.screenshot({ path: mockPath, fullPage: false });
    await ctx.close();
  }

  const buildPath = path.join(OUT, "trending-1440-dark.png");
  const sidePath = path.join(OUT, "side-by-side-1440-dark.png");
  if (fs.existsSync(mockPath) && fs.existsSync(buildPath)) {
    const sideCtx = await browser.newContext({ viewport: { width: W * 2, height: 900 } });
    const sidePage = await sideCtx.newPage();
    const mockB64 = fs.readFileSync(mockPath).toString("base64");
    const buildB64 = fs.readFileSync(buildPath).toString("base64");
    await sidePage.setContent(`<!doctype html><html><body style="margin:0;display:flex;background:rgb(17,17,17)">
      <div style="width:50%;box-sizing:border-box;border-right:2px solid rgb(68,68,68)">
        <div style="color:rgb(204,204,204);font:12px/1.2 system-ui;padding:6px 10px">12b mockup</div>
        <img src="data:image/png;base64,${mockB64}" style="width:100%;display:block"/>
      </div>
      <div style="width:50%;box-sizing:border-box">
        <div style="color:rgb(204,204,204);font:12px/1.2 system-ui;padding:6px 10px">build</div>
        <img src="data:image/png;base64,${buildB64}" style="width:100%;display:block"/>
      </div>
    </body></html>`);
    await sidePage.waitForTimeout(200);
    await sidePage.screenshot({ path: sidePath, fullPage: true });
    console.log("wrote", sidePath);
    await sideCtx.close();
  } else {
    console.warn("side-by-side skipped — missing mock or build shot");
  }
}

await browser.close();
console.log("done →", OUT);
