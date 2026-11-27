/**
 * v2 shots + plank edge measurements → C:\Users\Tre\hw-collections-hover\
 * Guest only. Filenames use -v2 suffix.
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("playwright");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;
const OUT = process.env.HW_COLLECTIONS_HOVER_OUT || "C:\\Users\\Tre\\hw-collections-hover";

fs.mkdirSync(OUT, { recursive: true });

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

function findCrit(page) {
  return page.evaluateHandle(() => {
    return (
      [...document.querySelectorAll(".rail-sec")].find((el) =>
        /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
      ) || null
    );
  });
}

async function measurePlanks(page) {
  return page.evaluate(() => {
    const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    );
    const kit = crit?.querySelector(".rail-track > .plank");
    const leaders = document.querySelector(".leaders-track > .plank");
    const leadRn = document.querySelector(".hw-coll-trending__lead > .hw-coll-trending__rn");
    const listRn = document.querySelector(".hw-coll-trending__row .hw-coll-trending__rn");
    if (!kit || !leaders) return { error: "missing plank", critFound: !!crit };
    // Scroll crit into view so layout settles; measure in viewport CSS px.
    crit.scrollIntoView({ block: "center" });
    const kr = kit.getBoundingClientRect();
    const lr = leaders.getBoundingClientRect();
    const leadCs = leadRn ? getComputedStyle(leadRn) : null;
    const listCs = listRn ? getComputedStyle(listRn) : null;
    return {
      viewport: window.innerWidth,
      kit: { left: kr.left, right: kr.right, width: kr.width, top: kr.top, bottom: kr.bottom },
      leaders: { left: lr.left, right: lr.right, width: lr.width, top: lr.top, bottom: lr.bottom },
      deltaL: Math.abs(lr.left - kr.left),
      deltaR: Math.abs(lr.right - kr.right),
      snavsHidden: crit ? [...crit.querySelectorAll(".snav")].every((el) => el.hidden) : null,
      leadRn: leadCs ? { fontSize: leadCs.fontSize, color: leadCs.color, weight: leadCs.fontWeight } : null,
      listRn: listCs ? { fontSize: listCs.fontSize, color: listCs.color, weight: listCs.fontWeight } : null,
    };
  });
}

/** Scroll so Critically Acclaimed + Leaders are both in the viewport; expand height if needed. */
async function frameLeadersAndCrit(page) {
  const metrics = await page.evaluate(() => {
    const leaders = document.querySelector(".leaders");
    const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    );
    if (!leaders || !crit) return null;
    const docTop = (el) => el.getBoundingClientRect().top + window.scrollY;
    const docBottom = (el) => el.getBoundingClientRect().bottom + window.scrollY;
    const kit = crit.querySelector(".rail-track > .plank");
    const leadP = leaders.querySelector(".leaders-track > .plank");
    const top = Math.min(docTop(crit), docTop(leaders), kit ? docTop(kit) : Infinity, leadP ? docTop(leadP) : Infinity);
    const bottom = Math.max(
      docBottom(crit),
      docBottom(leaders),
      kit ? docBottom(kit) : 0,
      leadP ? docBottom(leadP) : 0,
    );
    return {
      scrollY: Math.max(0, top - 24),
      height: Math.ceil(bottom - top + 48),
      labels: { leaders: leaders.getAttribute("aria-label"), crit: crit.getAttribute("aria-label") },
    };
  });
  if (!metrics) throw new Error("missing leaders/crit for pair shot");
  const vp = page.viewportSize();
  const width = vp?.width ?? 1440;
  const needH = Math.max(vp?.height ?? 900, metrics.height + 40);
  if (needH > (vp?.height ?? 0)) {
    await page.setViewportSize({ width, height: needH });
    await page.waitForTimeout(200);
  }
  await page.evaluate((y) => window.scrollTo(0, y), metrics.scrollY);
  await page.waitForTimeout(250);
  const box = await page.evaluate(() => {
    const leaders = document.querySelector(".leaders");
    const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    );
    const a = leaders.getBoundingClientRect();
    const b = crit.getBoundingClientRect();
    const kit = crit.querySelector(".rail-track > .plank")?.getBoundingClientRect();
    const leadP = leaders.querySelector(".leaders-track > .plank")?.getBoundingClientRect();
    const top = Math.min(a.top, b.top, kit?.top ?? a.top, leadP?.top ?? a.top);
    const bottom = Math.max(a.bottom, b.bottom, kit?.bottom ?? a.bottom, leadP?.bottom ?? a.bottom);
    return {
      y: Math.max(0, top - 16),
      h: Math.ceil(bottom - top + 32),
      labels: { leaders: leaders.getAttribute("aria-label"), crit: crit.getAttribute("aria-label") },
      planks: {
        kit: kit ? { l: kit.left, r: kit.right, b: kit.bottom } : null,
        leaders: leadP ? { l: leadP.left, r: leadP.right, b: leadP.bottom } : null,
      },
    };
  });
  return { width, box, labels: metrics.labels };
}

async function shotPairFull(page, outPath) {
  const { width, box } = await frameLeadersAndCrit(page);
  const vp = page.viewportSize();
  const y = Math.floor(box.y);
  const height = Math.min((vp?.height ?? 1080) - y, Math.max(120, Math.ceil(box.h)));
  await page.screenshot({
    path: outPath,
    clip: { x: 0, y, width, height },
  });
  console.log("wrote", outPath, "labels", JSON.stringify(box.labels), "planks", JSON.stringify(box.planks));
}

async function shotPlankEnds(page, outPath) {
  // Expand width if plank overflows so both ends are on-screen, then crop.
  const prep = await page.evaluate(() => {
    const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    );
    const kit = crit?.querySelector(".rail-track > .plank");
    const leaders = document.querySelector(".leaders-track > .plank");
    if (!kit || !leaders || !crit) return null;
    const leadersSec = document.querySelector(".leaders");
    const docTop = (el) => el.getBoundingClientRect().top + window.scrollY;
    const docBottom = (el) => el.getBoundingClientRect().bottom + window.scrollY;
    const top = Math.min(docTop(kit), docTop(leaders));
    const bottom = Math.max(docBottom(kit), docBottom(leaders));
    const kr = kit.getBoundingClientRect();
    const lr = leaders.getBoundingClientRect();
    const left = Math.min(kr.left, lr.left) + window.scrollX;
    const right = Math.max(kr.right, lr.right) + window.scrollX;
    return {
      scrollY: Math.max(0, top - 40),
      stripH: Math.ceil(bottom - top + 80),
      left,
      right,
      widthNeeded: Math.ceil(right + 24),
    };
  });
  if (!prep) throw new Error("missing planks for ends shot");

  const vp = page.viewportSize();
  const width = Math.max(vp?.width ?? 1440, prep.widthNeeded);
  const height = Math.max(vp?.height ?? 900, prep.stripH + 80);
  await page.setViewportSize({ width, height });
  await page.waitForTimeout(250);
  await page.evaluate((y) => window.scrollTo(0, y), prep.scrollY);
  await page.waitForTimeout(250);

  const clip = await page.evaluate(() => {
    const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    );
    const kit = crit?.querySelector(".rail-track > .plank");
    const leaders = document.querySelector(".leaders-track > .plank");
    if (!kit || !leaders) return null;
    const kr = kit.getBoundingClientRect();
    const lr = leaders.getBoundingClientRect();
    const top = Math.min(kr.top, lr.top) - 12;
    const bottom = Math.max(kr.bottom, lr.bottom) + 12;
    const left = Math.min(kr.left, lr.left);
    const right = Math.max(kr.right, lr.right);
    const endW = 240;
    return {
      leftEnds: {
        x: Math.max(0, left - 8),
        y: Math.max(0, top),
        w: endW,
        h: bottom - top,
      },
      rightEnds: {
        x: Math.max(0, right - endW),
        y: Math.max(0, top),
        w: endW,
        h: bottom - top,
      },
      vp: { w: window.innerWidth, h: window.innerHeight },
      kit: { l: kr.left, r: kr.right },
      leaders: { l: lr.left, r: lr.right },
    };
  });
  if (!clip) throw new Error("missing planks after expand");
  if (clip.rightEnds.x + clip.rightEnds.w > clip.vp.w + 1) {
    throw new Error(`right ends still outside viewport: ${JSON.stringify(clip)}`);
  }

  const leftBuf = await page.screenshot({
    clip: {
      x: Math.floor(clip.leftEnds.x),
      y: Math.floor(clip.leftEnds.y),
      width: Math.ceil(clip.leftEnds.w),
      height: Math.ceil(clip.leftEnds.h),
    },
  });
  const rightBuf = await page.screenshot({
    clip: {
      x: Math.floor(clip.rightEnds.x),
      y: Math.floor(clip.rightEnds.y),
      width: Math.ceil(clip.rightEnds.w),
      height: Math.ceil(clip.rightEnds.h),
    },
  });
  fs.writeFileSync(outPath.replace("-plank-ends-v2.png", "-plank-left-v2.png"), leftBuf);
  fs.writeFileSync(outPath.replace("-plank-ends-v2.png", "-plank-right-v2.png"), rightBuf);

  const stack = await page.evaluate(
    async ({ leftB64, rightB64 }) => {
      const load = (b64) =>
        new Promise((resolve, reject) => {
          const img = new Image();
          img.onload = () => resolve(img);
          img.onerror = reject;
          img.src = `data:image/png;base64,${b64}`;
        });
      const left = await load(leftB64);
      const right = await load(rightB64);
      const w = Math.max(left.width, right.width);
      const h = left.height + right.height + 8;
      const c = document.createElement("canvas");
      c.width = w;
      c.height = h;
      const ctx = c.getContext("2d");
      ctx.fillStyle = "rgb(20,16,14)";
      ctx.fillRect(0, 0, w, h);
      ctx.drawImage(left, 0, 0);
      ctx.drawImage(right, 0, left.height + 8);
      return c.toDataURL("image/png").split(",")[1];
    },
    { leftB64: leftBuf.toString("base64"), rightB64: rightBuf.toString("base64") },
  );
  fs.writeFileSync(outPath, Buffer.from(stack, "base64"));
  console.log("wrote", outPath, "kit", clip.kit, "leaders", clip.leaders);
}

async function shotClip(page, selector, outPath, pad = 12) {
  const el = page.locator(selector).first();
  await el.scrollIntoViewIfNeeded();
  await page.waitForTimeout(160);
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

const browser = await chromium.launch({ channel: "chrome" });
const page = await browser.newPage();
const measures = {};

try {
  for (const width of [1440, 390]) {
    const height = width === 390 ? 844 : 900;
    for (const palette of ["dark", "light"]) {
      await page.setViewportSize({ width, height });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".hw-coll-trending, .leaders-track, .gfeat", { timeout: 60_000 });
      await hideFixedChrome(page);
      await setPalette(page, palette);
      await page.waitForTimeout(300);

      const base = `guest-${width}-${palette}`;
      await shotClip(page, ".hw-coll-trending", path.join(OUT, `${base}-trending-v2.png`));
      await shotClip(page, ".hw-coll-trending__lead", path.join(OUT, `${base}-trending-1-v2.png`));
      await shotClip(page, ".gfeat", path.join(OUT, `${base}-spotlight-feat-v2.png`));

      if (width === 1440) {
        await page.locator(".hw-coll-trending__cov .bk").first().hover();
        await page.waitForTimeout(180);
        await shotClip(page, ".hw-coll-trending__lead", path.join(OUT, `${base}-trending-1-hover-v2.png`));
        await page.locator(".gfeat .bk").first().hover();
        await page.waitForTimeout(180);
        await shotClip(page, ".gfeat", path.join(OUT, `${base}-spotlight-feat-hover-v2.png`));
      }

      await shotPairFull(page, path.join(OUT, `${base}-leaders-vs-critically-v2.png`));
      await page.setViewportSize({ width, height });
    }
  }

  for (const width of [1920, 1600, 1440, 1366, 390]) {
    const height = width <= 390 ? 844 : 1100;
    await page.setViewportSize({ width, height });
    await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".leaders-track > .plank, .rail-sec .rail-track > .plank", { timeout: 60_000 });
    await hideFixedChrome(page);
    await setPalette(page, "dark");
    await page.waitForTimeout(400);

    const m = await measurePlanks(page);
    measures[String(width)] = m;
    console.log("measure", width, JSON.stringify(m));

    if (width === 1440 || width === 1920) {
      await shotPairFull(page, path.join(OUT, `guest-${width}-dark-leaders-vs-critically-v2.png`));
      await page.setViewportSize({ width, height });
      await page.waitForTimeout(200);
      await shotPlankEnds(page, path.join(OUT, `guest-${width}-dark-plank-ends-v2.png`));
      await page.setViewportSize({ width, height });
    }
  }

  fs.writeFileSync(path.join(OUT, "plank-measures-v2.json"), JSON.stringify(measures, null, 2));
  console.log("wrote", path.join(OUT, "plank-measures-v2.json"));
} finally {
  await browser.close();
}

console.log("done →", OUT);
