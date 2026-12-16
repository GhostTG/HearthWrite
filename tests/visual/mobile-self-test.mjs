import assert from "node:assert/strict";
import { createRequire } from "node:module";
import { auditMobile } from "./mobile-audit.mjs";

const require = createRequire(new URL("../../frontend/package.json", import.meta.url));
const { chromium } = require("playwright");
const browser = await chromium.launch({
  headless: true,
  ...(process.env.PLAYWRIGHT_EXECUTABLE_PATH ? { executablePath: process.env.PLAYWRIGHT_EXECUTABLE_PATH } : {}),
});
try {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await page.setContent(`
    <style>
      html, body { margin: 0; width: 100%; overflow-x: hidden; --hw-global-nav-h: 50px }
      header { height: 50px }
      .clip { overflow: hidden; width: 390px }
      .collections { width: 700px }
      .jobs { width: 536px }
      .scroller { width: 200px; overflow-x: auto }
      .scroller div { width: 800px }
      .hw-phone-tabbar { display: none }
    </style>
    <header data-hw-global-nav></header>
    <main>
      <div class="clip"><div class="collections">Collections</div></div>
      <div class="clip"><div class="jobs">Jobs</div></div>
      <div class="scroller"><div class="intentional">Scrollable</div></div>
      <div hidden><div style="width: 900px">Hidden</div></div>
    </main>
    <nav class="hw-phone-tabbar"></nav>
  `);
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 390);
  const { failures } = await page.evaluate(auditMobile, { scheme: "dark" });
  assert(failures.some((s) => s.includes("viewport-edge") && s.includes(".collections")), failures.join("\n"));
  assert(failures.some((s) => s.includes("viewport-edge") && s.includes(".jobs")), failures.join("\n"));
  assert(failures.some((s) => s.includes("tabbar") && s.includes("hidden")), failures.join("\n"));
  assert(!failures.some((s) => s.includes(".intentional")), failures.join("\n"));
  console.log("mobile detector self-test passed: clipped Collections/Jobs analogues, hidden tabs, intentional scroller");
} finally {
  await browser.close();
}
