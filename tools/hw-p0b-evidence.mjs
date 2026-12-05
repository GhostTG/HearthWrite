/**
 * P0b full-page token experiment evidence @ 1440 (Home, Explore, Collections).
 * Usage: node tools/hw-p0b-evidence.mjs baseline|experiment
 */
import { createHash } from "node:crypto";
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const infraPkg =
  process.env.HW_BROWSER_PKG || "C:/xampp/htdocs/WordPressWebsite/infra/browser/package.json";
const require = createRequire(infraPkg);
const { chromium } = require("playwright");

const phase = process.argv[2] || "baseline";
const OUT = path.join("C:/Users/Tre/hw-p0b", phase);
fs.mkdirSync(OUT, { recursive: true });

const BASE = "http://localhost/WordPressWebsite";
const PAGES = [
  { name: "home", url: `${BASE}/` },
  { name: "explore", url: `${BASE}/explore/` },
  { name: "collections", url: `${BASE}/collections/` },
];

function sha256(file) {
  return createHash("sha256").update(fs.readFileSync(file)).digest("hex");
}

async function setDark(page) {
  await page.evaluate(() => {
    try {
      localStorage.setItem("hw:readerTheme", "");
      localStorage.setItem("hw:roomReader:v1", JSON.stringify({ paper: "" }));
    } catch {
      /* ignore */
    }
    document.documentElement.setAttribute("data-hw-palette", "dark");
    document.documentElement.setAttribute("data-hw-scheme", "dark");
    document.querySelectorAll(".hw-h3-themes button, .hw-e7-themes button").forEach((btn) => {
      const label = (btn.getAttribute("aria-label") || "").toLowerCase();
      if (label === "dark" || label.includes("dark")) btn.click();
    });
  });
  await page.waitForTimeout(1500);
}

async function prepare(page) {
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
}

const browser = await chromium.launch();
const meta = { phase, viewport: "1440x900", theme: "dark", shots: [] };

for (const p of PAGES) {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await page.goto(p.url, { waitUntil: "networkidle", timeout: 120000 });
  await page
    .waitForSelector(".hw-h3, .hw-explore-app, #hw-explore-root, #hw-collections-root", {
      timeout: 60000,
    })
    .catch(() => {});
  await setDark(page);
  await prepare(page);
  const file = path.join(OUT, `${p.name}-dark-1440-full.png`);
  await page.screenshot({ path: file, fullPage: true });
  meta.shots.push({ page: p.name, file, sha256: sha256(file) });
  console.log(file, meta.shots.at(-1).sha256);
  await ctx.close();
}
await browser.close();

fs.writeFileSync(path.join(OUT, "summary.json"), JSON.stringify(meta, null, 2));
console.log("ok", phase);