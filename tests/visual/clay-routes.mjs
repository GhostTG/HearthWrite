/**
 * Invariant walk of the clay route manifest against a disposable WordPress.
 *
 * Not a pixel diff. The existing visual-clay job keeps the fixture pixel
 * comparison. This script checks each manifest route that is not skipVisual:
 *
 *   HTTP status is below 400, or the manifest expectedStatus
 *   the final URL did not bounce to /login/ or /register/ unless that is the route
 *   no uncaught page error
 *   document scrollWidth is at most the viewport width
 *   visible text's first font-family is DM Sans, Cormorant Garamond, or Lora
 *   no visible Kadence entry title (h1.entry-title, .entry-header)
 *   page ground at x=2 matches computed --room, sampled from the PNG
 *   the 1344 frame is not asserted (see the file header)
 *
 * Font exclusions are structural: #wpadminbar, .skip-link, and the chapter
 * reader font-picker samples .hw-rd-font__aa (those exist to show other faces).
 * Ground samples that fall inside a profile banner (.pf-banner, .pf-scene,
 * .pf3-banner, .hw-profile__banner) are skipped. The banner is a plate, not
 * the page ground.
 *
 * The 1344 frame is not checked. --gx centres that band as padding, and the
 * element that carries it is not the same on every standard route. The
 * widest child of [data-hw-page] or main is Kadence's full-viewport wrap.
 * Library has no 1344 box. Story's columns are nearer 1308. The check is
 * omitted instead of accepting a wider band.
 *
 * Schemes are localStorage hw:sitePalette (dark, light), set before paint.
 * The chapter reader ignores that key and paints from hw:readerTheme (ember
 * defaults to the dark scheme). The walker sets the matching reader theme so
 * the chapter actually renders in the scheme under test.
 * Non-GET requests are aborted. One browser per viewport process. Each
 * role/scheme gets a new context. Each route gets a new page, closed in
 * finally. A transport error (closed target, net::ERR_*, connection reset,
 * navigation timeout) is retried once. A check failure is not.
 *
 * Ground samples accept a per-channel delta of 6. Headless Chromium's PNG of
 * a flat CSS color is often one code away from getComputedStyle, and a clay
 * tray's drop shadow (--raised, 40px blur) reaches x=2 and the bottom sample
 * on a short page, which darkens that pixel by a few more codes. A wrong
 * canvas (white, espresso, Kadence gray) is still tens of codes away and
 * fails. One viewport per process (HW_CLAY_VIEWPORT).
 *
 *   HW_CI_SITE_URL=http://127.0.0.1:8080 \
 *   HW_CI_AUTH_DIR=... HW_CLAY_VIEWPORT=1440 \
 *   node tests/visual/clay-routes.mjs
 */
import { createRequire } from "node:module";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const require = createRequire(new URL("../../frontend/package.json", import.meta.url));
const { chromium } = require("playwright");
const { PNG } = require("pngjs");

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const manifestPath = path.join(repoRoot, "infra/baselines/route-manifest.json");
const jpgScript = path.join(repoRoot, "tests/visual/png-to-jpg.php");

const site = (process.env.HW_CI_SITE_URL || "http://127.0.0.1:8080").replace(/\/$/, "");
const authDir = process.env.HW_CI_AUTH_DIR || "";
const viewportWidth = Number(process.env.HW_CLAY_VIEWPORT || "1440");
const heights = { 1440: 900, 1920: 1080, 2560: 1440 };
const viewportHeight = Number(process.env.HW_CLAY_HEIGHT || heights[viewportWidth] || 900);
const outDir = process.env.HW_CLAY_OUT || path.join(repoRoot, "tests/visual/out/clay-routes");
const schemes = (process.env.HW_CLAY_SCHEMES || "dark,light").split(",").map((s) => s.trim()).filter(Boolean);

const siteUrl = new URL(site);
if (siteUrl.hostname !== "127.0.0.1" || siteUrl.port !== "8080") {
  console.error(`Refusing site ${site}. The clay route walk uses http://127.0.0.1:8080.`);
  process.exit(2);
}
if (!authDir || !heights[viewportWidth]) {
  console.error("Set HW_CI_AUTH_DIR and HW_CLAY_VIEWPORT to 1440, 1920, or 2560.");
  process.exit(2);
}

const ALLOWED_FONTS = new Set(["dm sans", "cormorant garamond", "lora"]);
const ROLES = ["guest", "reader", "creator"];

function parseCssColor(value) {
  const text = String(value || "").trim();
  const rgb = text.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i);
  if (rgb) return [Number(rgb[1]), Number(rgb[2]), Number(rgb[3])];
  const hex = text.match(/^#([0-9a-f]{6})$/i);
  if (hex) {
    const n = Number.parseInt(hex[1], 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  const short = text.match(/^#([0-9a-f]{3})$/i);
  if (short) {
    const s = short[1];
    return [
      Number.parseInt(s[0] + s[0], 16),
      Number.parseInt(s[1] + s[1], 16),
      Number.parseInt(s[2] + s[2], 16),
    ];
  }
  return null;
}

function nearColor(a, b) {
  if (!a || !b) return false;
  return Math.abs(a[0] - b[0]) <= 6 && Math.abs(a[1] - b[1]) <= 6 && Math.abs(a[2] - b[2]) <= 6;
}

function colorText(rgb) {
  return rgb ? `rgb(${rgb[0]},${rgb[1]},${rgb[2]})` : "none";
}

const manifest = JSON.parse(fs.readFileSync(manifestPath, "utf8"));
const routes = manifest.filter((route) => !route.skipVisual);

const failures = [];
function fail(route, role, scheme, check, detail) {
  failures.push({ id: route.id, role, scheme, check, detail });
  console.log(`FAIL ${route.id} ${role} ${scheme} ${check}: ${detail}`);
}

function isTransportError(err) {
  const msg = String(err && err.message ? err.message : err);
  return /has been closed|Target closed|Target page|net::ERR_|ECONNRESET|ECONNREFUSED|ETIMEDOUT|socket hang up|Navigation timeout|Timeout \d+ms exceeded|Browser closed/i.test(msg);
}

function artifactBytes(dir) {
  let total = 0;
  let count = 0;
  if (!fs.existsSync(dir)) return { total, count };
  const stack = [dir];
  while (stack.length) {
    const current = stack.pop();
    for (const name of fs.readdirSync(current)) {
      const full = path.join(current, name);
      const stat = fs.statSync(full);
      if (stat.isDirectory()) stack.push(full);
      else if (name.endsWith(".jpg")) {
        total += stat.size;
        count += 1;
      }
    }
  }
  return { total, count };
}

const started = Date.now();
let browser = await chromium.launch({ headless: true });

async function ensureBrowser() {
  if (browser && browser.isConnected()) return browser;
  try {
    if (browser) await browser.close();
  } catch (err) {
    /* the process already exited */
  }
  browser = await chromium.launch({ headless: true });
  return browser;
}

async function openContext(authPath, scheme) {
  const live = await ensureBrowser();
  const context = await live.newContext({
    viewport: { width: viewportWidth, height: viewportHeight },
    deviceScaleFactor: 1,
    storageState: authPath,
  });
  await context.addInitScript((value) => {
    try {
      localStorage.setItem("hw:sitePalette", value);
      localStorage.setItem(
        "hw:readerTheme",
        value === "light" ? "hw-reader-theme-light" : "hw-reader-theme-dark"
      );
    } catch (err) {
      /* storage can be unavailable; the scheme check reports it */
    }
  }, scheme);
  await context.route("**/*", (route) => {
    if (route.request().method() !== "GET") return route.abort();
    return route.continue();
  });
  return context;
}

async function walkRoute(page, route, role, scheme) {
  const errors = [];
  page.on("pageerror", (err) => errors.push(String(err).slice(0, 240)));
  const target = site + route.path;
  let response = null;
  response = await page.goto(target, { waitUntil: "domcontentloaded", timeout: 25000 });
  await page.evaluate(() => Promise.race([
        document.fonts.ready,
        new Promise((resolve) => setTimeout(resolve, 2000)),
      ]));
      await page.evaluate(() => window.scrollTo(0, 0));

      const status = response ? response.status() : 0;
      const expected = Number.isInteger(route.expectedStatus) ? route.expectedStatus : null;
      if (expected !== null) {
        if (status !== expected) fail(route, role, scheme, "status", `got ${status}, expected ${expected}`);
      } else if (status >= 400 || status === 0) {
        fail(route, role, scheme, "status", `got ${status}`);
      }

      const landed = new URL(page.url());
      const routePath = new URL(route.path, site).pathname;
      const landedPath = landed.pathname;
      const authBounce = landedPath === "/login/" || landedPath === "/register/" || landedPath === "/login" || landedPath === "/register" || landedPath === "/wp-login.php";
      const routeIsAuth = routePath === "/login/" || routePath === "/register/";
      if (authBounce && !routeIsAuth) {
        fail(route, role, scheme, "redirect", `landed on ${landed.pathname}`);
      }

      if (errors.length) fail(route, role, scheme, "pageerror", errors[0]);

      const measured = await page.evaluate(({ checkFrame, allowedFonts }) => {
        function shown(el) {
          const cs = getComputedStyle(el);
          if (cs.display === "none" || cs.visibility === "hidden" || Number(cs.opacity) === 0) return false;
          const rect = el.getBoundingClientRect();
          return rect.width > 0 && rect.height > 0;
        }
        const allowed = new Set(allowedFonts);
        const offenders = [];
        const seen = new Set();
        for (const el of document.querySelectorAll("body *")) {
          if (el.closest("#wpadminbar, .skip-link, .hw-rd-font__aa")) continue;
          const text = [...el.childNodes]
            .filter((node) => node.nodeType === 3 && node.textContent.trim())
            .map((node) => node.textContent.trim())
            .join(" ");
          if (!text || !shown(el)) continue;
          const family = getComputedStyle(el).fontFamily.split(",")[0].replace(/["']/g, "").trim().toLowerCase();
          if (allowed.has(family) || seen.has(family)) continue;
          seen.add(family);
          if (offenders.length < 6) {
            const cls = typeof el.className === "string" ? el.className.split(/\s+/).slice(0, 2).join(".") : "";
            offenders.push(`${family} <${el.tagName.toLowerCase()}${cls ? "." + cls : ""}> "${text.slice(0, 40)}"`);
          }
        }
        const titles = [...document.querySelectorAll("h1.entry-title, .entry-header")].filter(shown);
        const room = getComputedStyle(document.documentElement).getPropertyValue("--room").trim();
        const banners = [...document.querySelectorAll(".pf-banner, .pf-scene, .pf3-banner, .hw-profile__banner, [data-hw-profile-banner]")]
          .filter(shown)
          .map((el) => {
            const rect = el.getBoundingClientRect();
            return { top: rect.top + window.scrollY, bottom: rect.bottom + window.scrollY };
          });
        let frame = null;
        if (checkFrame) {
          const shell = document.querySelector("[data-hw-page]") || document.querySelector("main") || document.body;
          const kids = [shell, ...shell.children].filter((el) => el.nodeType === 1 && shown(el) && el.getBoundingClientRect().height >= 80);
          let best = null;
          for (const el of kids) {
            const rect = el.getBoundingClientRect();
            const cs = getComputedStyle(el);
            const padL = Number.parseFloat(cs.paddingLeft) || 0;
            const padR = Number.parseFloat(cs.paddingRight) || 0;
            const box = {
              width: rect.width - padL - padR,
              left: rect.left + padL,
              cls: typeof el.className === "string" ? el.className.slice(0, 80) : el.tagName.toLowerCase(),
            };
            if (!best || box.width > best.width) best = box;
          }
          const vw = document.documentElement.clientWidth;
          frame = best
            ? {
                width: Math.round(best.width * 100) / 100,
                centre: Math.round(Math.abs(best.left - (vw - best.width) / 2) * 100) / 100,
                cls: best.cls,
                vw,
              }
            : { width: 0, centre: 999, cls: "none", vw };
        }
        return {
          scrollWidth: document.documentElement.scrollWidth,
          offenders,
          title: titles.length ? (titles[0].innerText || titles[0].tagName).slice(0, 80) : "",
          room,
          banners,
          scheme: document.documentElement.getAttribute("data-hw-scheme") || "",
          frame,
        };
      }, {
        width: viewportWidth,
        checkFrame: false,
        allowedFonts: [...ALLOWED_FONTS],
      });

      if (measured.scrollWidth > viewportWidth) {
        fail(route, role, scheme, "scrollWidth", `${measured.scrollWidth} > ${viewportWidth}`);
      }
      if (measured.offenders.length) {
        fail(route, role, scheme, "font", measured.offenders.join(" | "));
      }
      if (measured.title) fail(route, role, scheme, "entry-title", measured.title);
      if (measured.scheme !== scheme) {
        fail(route, role, scheme, "scheme", `data-hw-scheme=${measured.scheme || "missing"}`);
      }
      const pngPath = path.join(outDir, route.id, `${role}-${scheme}-${viewportWidth}.png`);
      const jpgPath = pngPath.replace(/\.png$/, ".jpg");
      fs.mkdirSync(path.dirname(pngPath), { recursive: true });
      await page.screenshot({ path: pngPath, fullPage: true, type: "png" });
      const png = PNG.sync.read(fs.readFileSync(pngPath));
      const room = parseCssColor(measured.room);
      const points = [200, 600, png.height - 200].filter((y, index, all) => all.indexOf(y) === index);
      const samples = [];
      for (const y of points) {
        if (y < 0 || y >= png.height) continue;
        const inBanner = measured.banners.some((band) => y >= band.top && y < band.bottom);
        if (inBanner) continue;
        const pixel = [png.data[(png.width * y + 2) * 4], png.data[(png.width * y + 2) * 4 + 1], png.data[(png.width * y + 2) * 4 + 2]];
        samples.push({ y, pixel });
      }
      if (!room) {
        fail(route, role, scheme, "ground", `--room unreadable (${measured.room || "empty"})`);
      } else if (!samples.length) {
        fail(route, role, scheme, "ground", "no sample outside the profile banner");
      } else {
        const mismatch = samples.find((sample) => !nearColor(sample.pixel, room));
        if (mismatch) {
          fail(route, role, scheme, "ground", `y=${mismatch.y} ${colorText(mismatch.pixel)} != --room ${colorText(room)}`);
        }
      }
      const converted = spawnSync("php", [jpgScript, pngPath, jpgPath, "60"], { encoding: "utf8" });
      if (converted.status !== 0) {
        fail(route, role, scheme, "jpeg", (converted.stderr || "php GD failed").slice(0, 160));
      } else {
        fs.unlinkSync(pngPath);
      }
  if (!failures.some((row) => row.id === route.id && row.role === role && row.scheme === scheme)) {
    console.log(`ok ${route.id} ${role} ${scheme} ${viewportWidth}`);
  }
}

for (const role of ROLES) {
  const authPath = path.join(authDir, `${role}.json`);
  if (!fs.existsSync(authPath)) {
    console.error(`Missing storage state ${authPath}`);
    process.exit(1);
  }
  const roleRoutes = routes.filter((route) => Array.isArray(route.roles) && route.roles.includes(role));
  for (const scheme of schemes) {
    let context = null;
    try {
      context = await openContext(authPath, scheme);
    } catch (err) {
      console.log(`relaunch browser after context failure: ${String(err).slice(0, 160)}`);
      try {
        if (browser) await browser.close();
      } catch (closeErr) {
        /* already closed */
      }
      browser = null;
      try {
        context = await openContext(authPath, scheme);
      } catch (err2) {
        fail({ id: "context" }, role, scheme, "context", String(err2).slice(0, 200));
        continue;
      }
    }

    for (const route of roleRoutes) {
      for (let attempt = 1; attempt <= 2; attempt++) {
        let page = null;
        const mark = failures.length;
        try {
          if (!context || !browser || !browser.isConnected()) {
            try {
              if (context) await context.close();
            } catch (closeErr) {
              /* context died with the browser */
            }
            context = await openContext(authPath, scheme);
          }
          page = await context.newPage();
          page.setDefaultTimeout(25000);
          await walkRoute(page, route, role, scheme);
          break;
        } catch (err) {
          if (attempt === 1 && isTransportError(err)) {
            failures.splice(mark);
            console.log(`retry ${route.id} ${role} ${scheme}: ${String(err).slice(0, 160)}`);
            if (!browser || !browser.isConnected()) {
              try {
                if (context) await context.close();
              } catch (closeErr) {
                /* context died with the browser */
              }
              context = null;
            }
            continue;
          }
          fail(route, role, scheme, isTransportError(err) ? "goto" : "route", String(err).slice(0, 200));
          break;
        } finally {
          if (page) {
            try {
              await page.close();
            } catch (closeErr) {
              /* page already closed */
            }
          }
        }
      }
    }

    try {
      if (context) await context.close();
    } catch (err) {
      /* context already closed */
    }
  }
}

try {
  if (browser) await browser.close();
} catch (err) {
  /* browser already closed */
}

const elapsed = ((Date.now() - started) / 1000).toFixed(1);
const shots = artifactBytes(outDir);
console.log(`clay-routes shots jpg=${shots.count} bytes=${shots.total} seconds=${elapsed}`);

if (failures.length) {
  console.log("\nroute  role  scheme  check  detail");
  for (const row of failures) {
    console.log(`${row.id}\t${row.role}\t${row.scheme}\t${row.check}\t${row.detail}`);
  }
  console.error(`clay-routes FAILED ${failures.length} at ${viewportWidth}`);
  process.exit(1);
}
console.log(`clay-routes OK viewport=${viewportWidth} routes=${routes.length} seconds=${elapsed}`);
