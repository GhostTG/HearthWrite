import fs from "node:fs";
import path from "node:path";
import { chromium } from "playwright";

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const OUT = process.env.HW_COLL_SHOT_OUT || "C:\\Users\\Tre\\hw-coll-fix";
const COLLECTIONS = `${SITE}/collections/`;

fs.mkdirSync(OUT, { recursive: true });

const shots = [
  { name: "spotlight-1920-dark", width: 1920, height: 1080, palette: "dark", section: ".spot8a" },
  { name: "leaders-1920-dark", width: 1920, height: 1080, palette: "dark", section: ".leaders" },
  { name: "trending-1920-dark", width: 1920, height: 1080, palette: "dark", section: ".tr8.tr8a" },
  { name: "spotlight-1440-dark", width: 1440, height: 900, palette: "dark", section: ".spot8a" },
  { name: "leaders-1440-dark", width: 1440, height: 900, palette: "dark", section: ".leaders" },
  { name: "trending-1440-dark", width: 1440, height: 900, palette: "dark", section: ".tr8.tr8a" },
  { name: "spotlight-1440-light", width: 1440, height: 900, palette: "light", section: ".spot8a" },
  { name: "leaders-1440-light", width: 1440, height: 900, palette: "light", section: ".leaders" },
  { name: "trending-1440-light", width: 1440, height: 900, palette: "light", section: ".tr8.tr8a" },
  { name: "spotlight-390-dark", width: 390, height: 844, palette: "dark", section: ".spot8a" },
  { name: "leaders-390-dark", width: 390, height: 844, palette: "dark", section: ".leaders" },
  { name: "trending-390-dark", width: 390, height: 844, palette: "dark", section: ".tr8.tr8a" },
];

const browser = await chromium.launch({ channel: "chrome" });
const page = await browser.newPage();
await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
await page.waitForSelector(".spot8a", { timeout: 60_000 });
await page.waitForSelector(".tra9c", { timeout: 60_000 });

for (const job of shots) {
  await page.setViewportSize({ width: job.width, height: job.height });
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
  const file = path.join(OUT, `${job.name}.png`);
  if (job.width >= 1101) {
    const box = await el.boundingBox();
    const y = Math.max(0, Math.floor((box?.y ?? 0) - 8));
    const h = Math.min(job.height - y, Math.ceil((box?.height ?? job.height) + 16));
    await page.screenshot({
      path: file,
      clip: { x: 0, y, width: job.width, height: h },
    });
  } else {
    await el.screenshot({ path: file });
  }
  console.log("wrote", file);
}

await browser.close();