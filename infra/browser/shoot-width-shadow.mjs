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

async function assertShotUser(page) {
  await page.goto(`${SITE}/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
  const info = await page.evaluate(() => {
    const logged = document.body.classList.contains("logged-in");
    const cookies = document.cookie || "";
    // LOGGED_IN_COOKIE is httpOnly — not readable from JS. Prefer body class + nav cue.
    const nav = document.querySelector(".hw-global-nav, #wpadminbar");
    return { logged, hasNav: !!nav, bodyClass: document.body.className.slice(0, 120) };
  });
  if (!info.logged) {
    throw new Error(`Refusing to shoot: not logged in as ${SHOT_USER}. ${JSON.stringify(info)}`);
  }
  // Confirm cookie username from storageState after save (Playwright can read httpOnly).
  return info;
}

async function loginShotUser(browser) {
  const statePath = path.join(OUT, ".shot-auth.json");
  // Prefer CLI-minted cookie (infra/bin style) when present and still valid.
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
      console.log("auth reuse", uname || SHOT_USER, "→", statePath);
      return statePath;
    } catch (err) {
      console.warn("auth reuse failed, logging in via wp-login.php:", err.message);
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
  } else {
    await page.goto(`${SITE}/login/`, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector("#hw-auth-user", { timeout: 60_000 });
    await page.fill("#hw-auth-user", SHOT_USER);
    await page.fill("#hw-auth-pass", SHOT_PASS);
    await page.click("#hw-auth-submit");
    await page.waitForURL((url) => !/\/login\/?$/.test(url.pathname), { timeout: 60_000 }).catch(() => {});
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
  console.log("auth login", uname, "→", statePath);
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
  // Let ShelfRail / Explore ResizeObserver distribute --sg / --grid-gap.
  await page.waitForTimeout(700);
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
    const partiallyClipped = (cover, track) => {
      const c = cover.getBoundingClientRect();
      const t = track.getBoundingClientRect();
      const overlaps = c.right > t.left + 1 && c.left < t.right - 1 && c.bottom > t.top + 1 && c.top < t.bottom - 1;
      if (!overlaps) return false;
      const fullyInside = c.left >= t.left - 0.75 && c.right <= t.right + 0.75;
      return !fullyInside;
    };
    const coverProbe = (track, coverSel) => {
      if (!track) return { firstCover: null, lastCover: null, clipped: null };
      const covers = [...track.querySelectorAll(coverSel)];
      const visible = covers.filter((el) => {
        const c = el.getBoundingClientRect();
        const t = track.getBoundingClientRect();
        return c.right > t.left + 1 && c.left < t.right - 1;
      });
      const clipped = covers.some((el) => partiallyClipped(el, track));
      const first = visible[0] || null;
      const last = visible.length ? visible[visible.length - 1] : null;
      return { firstCover: rect(first), lastCover: rect(last), clipped, visibleCount: visible.length };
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
      // Row 1 covers (listitems wrapping .bk)
      const row1 = books ? [...books.querySelectorAll(":scope > [role='listitem'], :scope > .bk")].slice(0, 12) : [];
      const cols = parseInt(getComputedStyle(books || document.documentElement).getPropertyValue("--cols") || "0", 10) || row1.length;
      const firstRow = row1.slice(0, cols);
      const track = books;
      out.exploreRow1 = {
        cols,
        firstCover: rect(firstRow[0]?.querySelector?.(".bk, .cov") || firstRow[0]),
        lastCover: rect(
          firstRow[firstRow.length - 1]?.querySelector?.(".bk, .cov") || firstRow[firstRow.length - 1]
        ),
        clipped: firstRow.some((el) => {
          const face = el.querySelector?.(".bk, .cov") || el;
          return track ? partiallyClipped(face, track) : false;
        }),
      };
    }
    if (pageId === "home" || pageId === "collections") {
      // Book-cover carousels only (not Author Collections stacks or Story-shelf spines).
      const sections = [...document.querySelectorAll(".rail-sec, .sec, .hw-h3 .shelf")].filter((el) =>
        el.querySelector(".rail .books > .bk, .rail-sec .books > .bk")
      );
      const seen = new Set();
      out.carousels = sections
        .map((sec) => {
          const title = sec.querySelector(".st, h2, h3")?.textContent?.trim() || sec.getAttribute("aria-label") || null;
          const rail = sec.querySelector(".rail");
          if (!rail || !rail.querySelector(".books > .bk")) return null;
          const key = `${title || ""}:${Math.round(rail.getBoundingClientRect().top)}`;
          if (seen.has(key)) return null;
          seen.add(key);
          const plank = sec.querySelector(".rail-track > .plank, .plank");
          const probe = coverProbe(rail, ".books > .bk");
          return {
            title,
            rail: rect(rail),
            plank: rect(plank),
            ...probe,
          };
        })
        .filter(Boolean);
      const popular =
        out.carousels.find((c) => /popular|recently updated|trending|critically/i.test(c.title || "")) ||
        out.carousels[0];
      if (popular) {
        out.carouselSection = popular.title;
        out.carouselRail = popular.rail;
        out.carouselPlank = popular.plank;
        out.firstCover = popular.firstCover;
        out.lastCover = popular.lastCover;
        out.clipped = popular.clipped;
      }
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
    const clipFails = [];
    for (const [w, pages] of Object.entries(widths)) {
      for (const [pid, m] of Object.entries(pages)) {
        if (m?.clipped === true) clipFails.push(`${w}/${pid}`);
        if (m?.exploreRow1?.clipped === true) clipFails.push(`${w}/${pid}:exploreRow1`);
        for (const c of m?.carousels || []) {
          if (c.clipped === true) clipFails.push(`${w}/${pid}:${c.title || "?"}`);
        }
      }
    }
    if (clipFails.length) {
      throw new Error(`Cover clip detected (must be false): ${clipFails.join(", ")}`);
    }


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
      shadowSamples[palette] = {
        steps: falloff.steps,
        // Clean probe rows (dy6/dy12). dy20 often intersects caption ink.
        falloff: {
          dy6: falloff.samples.dy6.map((p) => ({ dx: p.dx, luma: p.luma })),
          dy12: falloff.samples.dy12.map((p) => ({ dx: p.dx, luma: p.luma })),
          dy20: falloff.samples.dy20.map((p) => ({ dx: p.dx, luma: p.luma })),
        },
      };
    }
    fs.writeFileSync(path.join(OUT, "plank-shadow-samples.json"), JSON.stringify(shadowSamples, null, 2) + "\n");

    await ctx.close();
  } finally {
    await browser.close();
    for (const name of [".shot-auth.json", "mint-auth.php", "_mint_tmp.php", "admin.json", "probe-plank.mjs"]) {
      const p = path.join(OUT, name);
      if (fs.existsSync(p)) {
        try {
          fs.unlinkSync(p);
        } catch {
          /* ignore */
        }
      }
    }
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
