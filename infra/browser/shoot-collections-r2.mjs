/**
 * Collections PR2 r2 shot pack — pin on rails + Trending lead; simulated WTR shelf;
 * scroll-load covers before full-page captures. hw_shot_test (43) only.
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const OUT = process.env.HW_R2_OUT || "C:\\Users\\Tre\\hw-ui-packs\\collections-build";
const ART = process.env.HW_R2_ART || "C:\\opt\\cursor\\artifacts";
const AUTH = path.join(OUT, ".shot-auth-wtr-r2.json");

fs.mkdirSync(OUT, { recursive: true });
fs.mkdirSync(ART, { recursive: true });

const SAMPLE_TITLES = [
  ["Ember Harbor", "Mira Cole"],
  ["Glass Orchard", "Jonah Reed"],
  ["Night Ledger", "Ava Quinn"],
  ["Copper Reliquary", "Silas Park"],
  ["Soft Barricade", "Len Torres"],
  ["Ashen Compass", "Rae Holt"],
  ["Verdant Signal", "Kim Ori"],
];

async function stubMutations(ctx) {
  const ok = (route) =>
    route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, data: { status: "want_to_read", want_to_read_count: 1 } }),
    });
  await ctx.route("**/wp-admin/admin-ajax.php*", (route) => {
    if (route.request().method() !== "POST") return route.continue();
    const body = route.request().postData() || "";
    if (/hw_set_reader_status/i.test(body)) return ok(route);
    if (!/action=(hw_)?(get|fetch|load|read|list)_/i.test(body)) {
      return route.fulfill({ status: 200, contentType: "application/json", body: '{"success":true,"data":{}}' });
    }
    return route.continue();
  });
  await ctx.route("**/hearthwrite/v1/ajax/**", (route) => {
    if (route.request().method() !== "POST") return route.continue();
    if (/hw_set_reader_status/i.test(route.request().url())) return ok(route);
    return route.fulfill({ status: 200, contentType: "application/json", body: '{"success":true,"data":{}}' });
  });
}

/** Inject a distinct simulated Want to Read shelf (no ranks) for logged-in shots. */
async function injectSimulatedWtr(ctx) {
  await ctx.route("**/hw/v1/collections**", async (route) => {
    const res = await route.fetch();
    const ct = res.headers()["content-type"] || "";
    if (!ct.includes("json")) return route.fulfill({ response: res });
    const json = await res.json();
    const pool = [];
    const push = (c) => {
      if (!c || !(c.id > 0) || c.is_dummy) return;
      if (pool.some((p) => p.id === c.id)) return;
      pool.push(c);
    };
    for (const c of json?.h3?.trending || []) push(c);
    for (const sec of json?.h3?.sections || []) {
      for (const c of sec.stories || []) push(c);
      for (const seg of sec.segments || []) for (const c of seg.stories || []) push(c);
    }
    const items = SAMPLE_TITLES.map(([title, author], i) => {
      const base = pool[i % Math.max(1, pool.length)] || {
        id: 9000 + i,
        url: `${SITE}/`,
        cover: "",
        genre: "Drama",
        rating: 4.2,
        readers: 100,
        views: 1200,
        excerpt: "A simulated Want to Read sample for screenshots.",
        chapters: 12,
      };
      return {
        ...base,
        id: 9100 + i,
        title,
        author,
        // Shared-kit cloth imprint — title matches caption; never blank brown.
        cover: "",
        cloth: undefined,
        rank: undefined,
        is_dummy: false,
      };
    });
    json.want_to_read = {
      count: items.length,
      items,
      ids: items.map((c) => c.id),
      view_all_url: `${SITE}/library/?shelf=want_to_read`,
    };
    await route.fulfill({
      status: res.status(),
      headers: { ...res.headers(), "content-type": "application/json" },
      body: JSON.stringify(json),
    });
  });
}

async function hideFixedChrome(page) {
  // Drop admin-bar first so sticky `top: var(--hw-admin-bar-live)` rules release.
  await page.evaluate(() => {
    document.documentElement.classList.remove("admin-bar");
    document.body.classList.remove("admin-bar");
    document.documentElement.style.setProperty("--hw-admin-bar-live", "0px");
    document.documentElement.style.marginTop = "0px";
  });
  await page.addStyleTag({
    content: `
      .hw-phone-tabbar,
      .hw-phone-more,
      #wpadminbar {
        display: none !important;
        visibility: hidden !important;
        pointer-events: none !important;
      }
      /* WP core paints html { margin-top: 32px !important } for the admin bar. */
      html {
        margin-top: 0 !important;
      }
      .wnav.wnav--c.hw-site-header,
      .hw-site-header.hw-global-nav,
      .wnav {
        top: 0 !important;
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
          "box-shadow:0 0 0 1px rgba(255,244,232,.35);pointer-events:none;",
      );
      document.body.appendChild(el);
    }
    el.textContent = t;
  }, text);
}

async function clearLabel(page) {
  await page.evaluate(() => document.getElementById("hw-shot-label")?.remove());
}

async function setPalette(page, palette) {
  await page.evaluate((p) => {
    document.documentElement.setAttribute("data-hw-palette", p);
    document.documentElement.setAttribute("data-hw-scheme", p === "light" || p === "sepia" ? "light" : "dark");
  }, palette);
}

async function waitCollections(page) {
  await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.waitForSelector(".hw-h3[data-hw-collections='h3-9c']", { timeout: 90_000 });
  await page.waitForTimeout(500);
}

/** Scroll every rail / spotlight cover into view so lazy images decode; wait for load/error. */
async function scrollLoadCovers(page) {
  await page.evaluate(async () => {
    const imgs = [...document.querySelectorAll(".hw-h3 .cov img, .hw-h3 .cimg img")];
    for (const img of imgs) {
      img.scrollIntoView({ block: "center", inline: "nearest" });
      if (!img.complete) {
        await new Promise((resolve) => {
          const done = () => resolve();
          img.addEventListener("load", done, { once: true });
          img.addEventListener("error", done, { once: true });
          setTimeout(done, 2500);
        });
      }
    }
    window.scrollTo(0, 0);
  });
  await page.waitForTimeout(300);
}

async function save(page, name, fullPage = false) {
  const out = path.join(OUT, name);
  await page.screenshot({ path: out, fullPage });
  fs.copyFileSync(out, path.join(ART, name));
  console.log("wrote", out);
}

async function saveClip(page, sel, name, pad = 12) {
  const el = page.locator(sel).first();
  await el.scrollIntoViewIfNeeded();
  await page.waitForTimeout(120);
  const box = await el.boundingBox();
  if (!box) throw new Error(`no box ${sel}`);
  const out = path.join(OUT, name);
  await page.screenshot({
    path: out,
    clip: {
      x: Math.max(0, Math.floor(box.x - pad)),
      y: Math.max(0, Math.floor(box.y - pad)),
      width: Math.ceil(box.width + pad * 2),
      height: Math.ceil(box.height + pad * 2),
    },
  });
  fs.copyFileSync(out, path.join(ART, name));
  console.log("wrote", out);
}

async function measureGap(page) {
  return page.evaluate(() => {
    const nav = document.querySelector(".hw-site-header.hw-global-nav");
    const trending = document.querySelector(".hw-coll-trending");
    const pageEl = document.querySelector(".hw-h3 .page, .hw-h3 .W");
    const navBox = nav?.getBoundingClientRect();
    const trBox = trending?.getBoundingClientRect();
    const pageBox = pageEl?.getBoundingClientRect();
    const cs = getComputedStyle(document.querySelector(".hw-h3 .W") || document.body);
    return {
      palette: document.documentElement.getAttribute("data-hw-palette"),
      navBottom: navBox ? Math.round(navBox.bottom) : null,
      trendingTop: trBox ? Math.round(trBox.top) : null,
      gap: navBox && trBox ? Math.round(trBox.top - navBox.bottom) : null,
      WpadTop: cs.paddingTop,
      pageTop: pageBox ? Math.round(pageBox.top) : null,
      bodyBg: getComputedStyle(document.body).backgroundColor,
      h3Bg: getComputedStyle(document.querySelector(".hw-h3") || document.body).backgroundColor,
    };
  });
}

async function measure390Chrome(page) {
  return page.evaluate(() => {
    const nav = document.querySelector(".hw-site-header.hw-global-nav");
    const hump = document.querySelector(".hw-phone-tabbar__hump, .hw-phone-tabbar");
    const band = document.querySelector(".hw-h3 .W, .hw-h3 .page");
    const navBox = nav?.getBoundingClientRect();
    const humpBox = hump?.getBoundingClientRect();
    return {
      nav: navBox
        ? { top: Math.round(navBox.top), bottom: Math.round(navBox.bottom), h: Math.round(navBox.height) }
        : null,
      hump: humpBox
        ? {
            top: Math.round(humpBox.top),
            bottom: Math.round(humpBox.bottom),
            h: Math.round(humpBox.height),
            visible: getComputedStyle(hump).visibility,
            display: getComputedStyle(hump).display,
          }
        : null,
      bodyPadTop: getComputedStyle(document.body).paddingTop,
      htmlClasses: document.documentElement.className,
      bodyClasses: document.body.className.slice(0, 200),
      underNavColor: (() => {
        const y = (navBox?.bottom || 56) + 8;
        const el = document.elementFromPoint(195, y);
        return el ? { tag: el.tagName, cls: el.className?.toString?.().slice(0, 80), bg: getComputedStyle(el).backgroundColor } : null;
      })(),
    };
  });
}

const browser = await chromium.launch({ channel: "chrome" });

const viewports = [
  { w: 1440, h: 900, tag: "1440" },
  { w: 1024, h: 900, tag: "1024" },
  { w: 390, h: 844, tag: "390" },
];

try {
  // --- Logged out pack ---
  for (const vp of viewports) {
    for (const palette of vp.tag === "1440" ? ["dark", "light"] : ["dark"]) {
      if (vp.tag === "1024" && palette === "light") continue;
      const ctx = await browser.newContext({ viewport: { width: vp.w, height: vp.h } });
      await stubMutations(ctx);
      const page = await ctx.newPage();
      await waitCollections(page);
      await setPalette(page, palette);
      await hideFixedChrome(page);
      await scrollLoadCovers(page);
      if (vp.tag === "1440") {
        const m = await measureGap(page);
        console.log("OUT gap", palette, m);
      }
      if (vp.tag === "390") {
        console.log("OUT 390 chrome", await measure390Chrome(page));
      }
      const suffix = palette === "light" ? "light" : "dark";
      await save(page, `coll-r3a-out-${vp.tag}-${suffix}-r2.png`);
      if (vp.tag === "1440" && palette === "dark") {
        await save(page, `coll-r3a-out-${vp.tag}-${suffix}-full-r2.png`, true);
      }
      await ctx.close();
    }
  }

  // --- Logged in + simulated WTR ---
  if (!fs.existsSync(AUTH)) throw new Error(`Missing auth ${AUTH}`);

  for (const vp of viewports) {
    const palettes = vp.tag === "1440" ? ["dark", "light"] : ["dark"];
    for (const palette of palettes) {
      const ctx = await browser.newContext({
        viewport: { width: vp.w, height: vp.h },
        storageState: AUTH,
      });
      await stubMutations(ctx);
      await injectSimulatedWtr(ctx);
      const page = await ctx.newPage();
      await waitCollections(page);
      await page.waitForSelector(".wtr-sec .wtr-x", { timeout: 60_000 });
      await setPalette(page, palette);
      await hideFixedChrome(page);
      await scrollLoadCovers(page);

      // Assert WTR shelf shape
      const wtrInfo = await page.evaluate(() => {
        const sec = document.querySelector(".wtr-sec");
        const ranks = sec ? sec.querySelectorAll(".rk").length : -1;
        const xs = sec ? sec.querySelectorAll(".wtr-x").length : -1;
        const pins = sec ? sec.querySelectorAll(".wtr-pin.is-on").length : -1;
        const titles = [...(sec?.querySelectorAll(".bk .ccov b, .bk img") || [])].length;
        return { ranks, xs, pinsOn: pins, covers: titles };
      });
      console.log("WTR assert", vp.tag, palette, wtrInfo);

      if (vp.tag === "1440") console.log("IN gap", palette, await measureGap(page));
      if (vp.tag === "390") console.log("IN 390 chrome", await measure390Chrome(page));

      await labelPage(page, "simulated: Want to Read shelf");
      const suffix = palette === "light" ? "light" : "dark";
      await save(page, `coll-r3a-in-${vp.tag}-${suffix}-simulated-wtr-r2.png`);
      if (vp.tag === "1440" && palette === "dark") {
        await save(page, `coll-r3a-in-${vp.tag}-${suffix}-simulated-wtr-full-r2.png`, true);
        await clearLabel(page);
        await saveClip(page, ".wtr-sec", "coll-wtr-shelf-simulated-r2.png", 16);
        await labelPage(page, "simulated: Want to Read shelf");
        await saveClip(page, ".leaders-row, .block.leaders, [aria-label*='Critically']", "coll-r3a-leaders-1440-dark-r2.png", 12).catch(
          async () => {
            // Leaders block varies; fall back to section near critically
            const h = page.locator("text=Critically Acclaimed").first();
            if (await h.count()) {
              await h.scrollIntoViewIfNeeded();
              await page.waitForTimeout(200);
              await save(page, "coll-r3a-leaders-1440-dark-r2.png");
            }
          },
        );
      }
      await ctx.close();
    }
  }

  // Pin detail shots (logged in)
  {
    const ctx = await browser.newContext({
      viewport: { width: 1440, height: 900 },
      storageState: AUTH,
    });
    await stubMutations(ctx);
    await injectSimulatedWtr(ctx);
    const page = await ctx.newPage();
    await waitCollections(page);
    await setPalette(page, "dark");
    await hideFixedChrome(page);
    await scrollLoadCovers(page);

    await page.evaluate(() => {
      document.querySelectorAll(".rail-sec:not(.wtr-sec) .wtr-pin.is-on").forEach((btn) => {
        btn.classList.remove("is-on");
        btn.setAttribute("aria-pressed", "false");
      });
    });

    await labelPage(page, "default: + (Want to Read)");
    await saveClip(page, ".rail-sec:not(.wtr-sec) .books .bk", "coll-wtr-pin-default-rail-1440-dark-r2.png", 20);

    const pin = page.locator(".rail-sec:not(.wtr-sec) .books .bk .wtr-pin").first();
    await pin.hover();
    await labelPage(page, "simulated: hover");
    await saveClip(page, ".rail-sec:not(.wtr-sec) .books .bk", "coll-wtr-pin-hover-rail-1440-dark-r2.png", 20);

    await page.evaluate(() => {
      const btn = document.querySelector(".rail-sec:not(.wtr-sec) .books .bk .wtr-pin");
      if (!btn) return;
      btn.classList.add("is-on");
      btn.setAttribute("aria-pressed", "true");
      btn.innerHTML =
        '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M3.4 8.2 6.6 11.4 12.6 4.6"></path></svg>';
    });
    await labelPage(page, "simulated: added (check)");
    await saveClip(page, ".rail-sec:not(.wtr-sec) .books .bk", "coll-wtr-pin-added-rail-1440-dark-r2.png", 20);

    await page.evaluate(() => {
      const btn = document.querySelector(".rail-sec:not(.wtr-sec) .books .bk .wtr-pin");
      if (!btn) return;
      btn.classList.remove("is-on");
      btn.setAttribute("aria-pressed", "false");
      btn.innerHTML =
        '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M8 3.2v9.6M3.2 8h9.6"></path></svg>';
    });
    await page.locator(".rail-sec:not(.wtr-sec) .books .bk").first().hover();
    await page.waitForTimeout(250);
    await labelPage(page, "placement: + top-right · Follow overlay-bottom (.fo)");
    await saveClip(page, ".rail-sec:not(.wtr-sec) .books .bk", "coll-wtr-pin-placement-follow-1440-dark-r2.png", 24);

    await labelPage(page, "Trending lead: + top-right · rank top-left");
    await saveClip(page, ".hw-coll-trending__cov .bk, .hw-coll-trending__lead .bk", "coll-wtr-pin-trending-lead-1440-dark-r2.png", 20);

    await labelPage(page, "Trending thumbs: rank only (no pin)");
    await saveClip(page, ".hw-coll-trending__list", "coll-wtr-pin-trending-thumbs-1440-dark-r2.png", 16);

    // Guest + on lead
    await ctx.close();
  }

  {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await stubMutations(ctx);
    const page = await ctx.newPage();
    await waitCollections(page);
    await setPalette(page, "dark");
    await hideFixedChrome(page);
    await labelPage(page, "simulated: logged-out (+ → login)");
    await saveClip(page, ".hw-coll-trending__cov .bk, .hw-coll-trending__lead .bk", "coll-wtr-pin-loggedout-lead-1440-dark-r2.png", 24);
    await saveClip(page, ".rail-sec:not(.wtr-sec) .books .bk", "coll-wtr-pin-loggedout-rail-1440-dark-r2.png", 20);
    await ctx.close();
  }
} finally {
  await browser.close();
}

console.log("r2 done →", OUT);
