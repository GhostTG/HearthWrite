/**
 * v3 shots + visible plank measurements → C:\Users\Tre\hw-collections-hover\
 * Guest only. Filenames use -v3 suffix.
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

/** Painted Critically Acclaimed plank = plank ∩ rail clip. Leaders plank is the track plank. */
async function measureVisiblePlanks(page) {
  return page.evaluate(() => {
    const crit = [...document.querySelectorAll(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    );
    const kit = crit?.querySelector(".rail-track > .plank");
    const rail = kit?.closest(".rail, .ssclip, .aclip");
    const leaders = document.querySelector(".leaders-track > .plank");
    if (!kit || !rail || !leaders) {
      return { error: "missing plank", critFound: !!crit, viewport: window.innerWidth };
    }
    crit.scrollIntoView({ block: "center" });
    const pr = kit.getBoundingClientRect();
    const rr = rail.getBoundingClientRect();
    const kitL = Math.max(pr.left, rr.left);
    const kitR = Math.min(pr.right, rr.right);
    const lr = leaders.getBoundingClientRect();
    const segs = [...document.querySelectorAll(".leaders .lseg")].map((el) => {
      const r = el.getBoundingClientRect();
      return {
        label: el.getAttribute("aria-label") || "",
        left: r.left,
        right: r.right,
        inView: r.left >= -1 && r.right <= window.innerWidth + 1,
      };
    });
    return {
      viewport: window.innerWidth,
      kit: { left: kitL, right: kitR, width: kitR - kitL },
      leaders: { left: lr.left, right: lr.right, width: lr.width },
      deltaL: Math.abs(lr.left - kitL),
      deltaR: Math.abs(lr.right - kitR),
      kitWithinVp: kitR <= window.innerWidth + 1,
      leadersWithinVp: lr.right <= window.innerWidth + 1,
      snavsHidden: [...crit.querySelectorAll(".snav")].every((el) => el.hidden),
      segs,
    };
  });
}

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
    return { scrollY: Math.max(0, top - 24), height: Math.ceil(bottom - top + 48) };
  });
  if (!metrics) throw new Error("missing leaders/crit");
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
    const segs = [...document.querySelectorAll(".leaders .lseg")].map((el) => el.getAttribute("aria-label"));
    return {
      y: Math.max(0, top - 16),
      h: Math.ceil(bottom - top + 32),
      labels: { leaders: leaders.getAttribute("aria-label"), crit: crit.getAttribute("aria-label"), segs },
    };
  });
  return { width, box };
}

async function shotPairFull(page, outPath) {
  const { width, box } = await frameLeadersAndCrit(page);
  const vp = page.viewportSize();
  const y = Math.floor(box.y);
  const height = Math.min((vp?.height ?? 1080) - y, Math.max(120, Math.ceil(box.h)));
  await page.screenshot({ path: outPath, clip: { x: 0, y, width, height } });
  console.log("wrote", outPath, "labels", JSON.stringify(box.labels));
}

const browser = await chromium.launch({ channel: "chrome" });
const page = await browser.newPage();
const measures = {};

try {
  for (const width of [1440, 1920, 390]) {
    const height = width === 390 ? 844 : 900;
    for (const palette of ["dark", "light"]) {
      await page.setViewportSize({ width, height });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".leaders-track > .plank, .hw-coll-trending", { timeout: 60_000 });
      await hideFixedChrome(page);
      await setPalette(page, palette);
      await page.waitForTimeout(350);

      await shotPairFull(page, path.join(OUT, `guest-${width}-${palette}-leaders-vs-critically-v3.png`));
      await page.setViewportSize({ width, height });
    }
  }

  for (const width of [1920, 1600, 1440, 1366, 390]) {
    const height = width <= 390 ? 844 : 1100;
    await page.setViewportSize({ width, height });
    await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".leaders-track > .plank", { timeout: 60_000 });
    await hideFixedChrome(page);
    await setPalette(page, "dark");
    await page.waitForTimeout(400);

    const m = await measureVisiblePlanks(page);
    measures[String(width)] = m;
    console.log("measure", width, JSON.stringify(m));
    if (m.error) throw new Error(`measure failed @${width}: ${m.error}`);
    if (!m.kitWithinVp || !m.leadersWithinVp) {
      throw new Error(`plank past viewport @${width}: ${JSON.stringify(m)}`);
    }
    if (m.deltaL > 2 || m.deltaR > 2) {
      throw new Error(`plank mismatch @${width}: ${JSON.stringify(m)}`);
    }
  }

  fs.writeFileSync(path.join(OUT, "plank-measures-v3.json"), JSON.stringify(measures, null, 2));
  console.log("wrote", path.join(OUT, "plank-measures-v3.json"));
} finally {
  await browser.close();
}

console.log("done →", OUT);
