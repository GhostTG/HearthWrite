import { createRequire } from "node:module";
import fs from "node:fs";

const require = createRequire("C:/xampp/htdocs/WordPressWebsite/infra/browser/package.json");
const { chromium } = require("playwright");
const OUT = "C:/Users/Tre/hw-p0/experiment";
fs.mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
await page.goto("http://localhost/WordPressWebsite/", { waitUntil: "networkidle", timeout: 120000 });
await page.waitForSelector(".hw-h3", { timeout: 60000 });
await page.screenshot({ path: `${OUT}/home-dark-1440-token-experiment.png` });
await ctx.close();
await browser.close();
console.log("experiment shot ok");