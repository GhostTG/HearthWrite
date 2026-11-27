import fs from "node:fs";
import path from "node:path";
import { chromium } from "playwright";

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const OUT = process.env.HW_COLL_SHOT_OUT || "C:\\Users\\Tre\\hw-coll-fix";
const COLLECTIONS = `${SITE}/collections/`;

fs.mkdirSync(OUT, { recursive: true });

/** Spotlight reshoot set: 1440/1600/1920 dark + 1440 light + 390. Keep leaders/trending for folder completeness. */
const shots = [
  { name: "spotlight-1920-dark", width: 1920, height: 1080, palette: "dark", section: ".spot8a" },
  { name: "spotlight-1600-dark", width: 1600, height: 900, palette: "dark", section: ".spot8a" },
  { name: "spotlight-1440-dark", width: 1440, height: 900, palette: "dark", section: ".spot8a" },
  { name: "spotlight-1440-light", width: 1440, height: 900, palette: "light", section: ".spot8a" },
  { name: "spotlight-390-dark", width: 390, height: 844, palette: "dark", section: ".spot8a" },
  { name: "leaders-1920-dark", width: 1920, height: 1080, palette: "dark", section: ".leaders" },
  { name: "leaders-1440-dark", width: 1440, height: 900, palette: "dark", section: ".leaders" },
  { name: "leaders-1440-light", width: 1440, height: 900, palette: "light", section: ".leaders" },
  { name: "leaders-390-dark", width: 390, height: 844, palette: "dark", section: ".leaders" },
  { name: "trending-1920-dark", width: 1920, height: 1080, palette: "dark", section: ".tr8.tr8a" },
  { name: "trending-1440-dark", width: 1440, height: 900, palette: "dark", section: ".tr8.tr8a" },
  { name: "trending-1440-light", width: 1440, height: 900, palette: "light", section: ".tr8.tr8a" },
  { name: "trending-390-dark", width: 390, height: 844, palette: "dark", section: ".tr8.tr8a" },
];

/** Phone dock is ≤720 only; hide fixed chrome for clean section clips (capture artifact guard). */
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

async function pickRichestGenre(page) {
  await page.evaluate(() => {
    const root = document.querySelector(".spot8a");
    if (!root) return;
    const tabs = [...root.querySelectorAll('.gtabs button[role="tab"]')];
    let best = { el: null, n: -1 };
    for (const tab of tabs) {
      tab.click();
      const n = root.querySelectorAll(".gshelf .rail-track .books > .bk").length;
      if (n > best.n) best = { el: tab, n };
    }
    best.el?.click();
  });
}

const browser = await chromium.launch({ channel: "chrome" });
const page = await browser.newPage();

for (const job of shots) {
  await page.setViewportSize({ width: job.width, height: job.height });
  await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
  await page.waitForSelector(".spot8a", { timeout: 60_000 });
  await page.waitForSelector(".tra9c", { timeout: 60_000 });
  await hideFixedChrome(page);
  if (job.section === ".spot8a") {
    await pickRichestGenre(page);
  }
  const scheme = job.palette === "light" || job.palette === "sepia" ? "light" : "dark";
  await page.evaluate(
    ({ palette, scheme }) => {
      document.documentElement.setAttribute("data-hw-palette", palette);
      document.documentElement.setAttribute("data-hw-scheme", scheme);
    },
    { palette: job.palette, scheme },
  );
  const el = page.locator(job.section).first();
  await el.scrollIntoViewIfNeeded();
  await page.waitForTimeout(200);
  const file = path.join(OUT, `${job.name}.png`);
  if (job.width >= 1101) {
    const box = await el.boundingBox();
    const y = Math.max(0, Math.floor((box?.y ?? 0) - 8));
    const h = Math.min(job.height - y, Math.ceil((box?.height ?? job.height) + 16));
    await page.screenshot({
      path: file,
      clip: { x: 0, y, width: job.width, height: Math.max(120, h) },
    });
  } else {
    await el.screenshot({ path: file });
  }
  console.log("wrote", file);
}

await browser.close();
