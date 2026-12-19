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

  await page.setContent(`
    <style>
      html, body { margin: 0; --hw-global-nav-h: 50px }
      header { height: 61px }
      .hw-phone-tabbar { position: fixed; bottom: 0; height: 60px; width: 100%; display: flex; background: white }
      .hw-phone-tab { width: 78px; height: 44px }
      .hw-phone-tab__studio-orb { display: block; width: 20px; height: 20px }
      .tiny { width: 20px; height: 20px }
      .warn { width: 30px; height: 30px }
      .text { width: 20px; overflow: hidden; white-space: nowrap }
      .ellipsis { text-overflow: ellipsis }
      .last { position: fixed; bottom: 5px }
    </style>
    <header data-hw-global-nav></header>
    <main><button class="tiny"></button><button class="warn"></button>
      <div class="text">clipped long text</div><div class="text ellipsis">intentional ellipsis</div>
      <p class="last">Covered content</p>
    </main>
    <nav class="hw-phone-tabbar">
      <button class="hw-phone-tab">1</button><button class="hw-phone-tab">2</button>
      <button class="hw-phone-tab"><span class="hw-phone-tab__studio-orb" aria-hidden="true"></span></button>
      <button class="hw-phone-tab">4</button><button class="hw-phone-tab">5</button>
    </nav>
  `);
  const second = await page.evaluate(auditMobile, { scheme: "dark" });
  assert(second.failures.some((s) => s.includes("header") && s.includes("> 60")), second.failures.join("\n"));
  assert(second.failures.some((s) => s.includes("header-height-token")), second.failures.join("\n"));
  assert(second.failures.some((s) => s.includes("tabbar-background")), second.failures.join("\n"));
  assert(!second.failures.some((s) => s.includes("studio-orb")), second.failures.join("\n"));
  assert(second.failures.some((s) => s.includes("tap-target") && s.includes(".tiny")), second.failures.join("\n"));
  assert(second.warnings.some((s) => s.includes("tap-target") && s.includes(".warn")), second.warnings.join("\n"));
  assert(second.failures.some((s) => s.includes("text-clipping") && !s.includes("ellipsis")), second.failures.join("\n"));
  assert(!second.failures.some((s) => s.includes("text-clipping") && s.includes("ellipsis")), second.failures.join("\n"));
  const bottom = await page.evaluate(auditMobile, { scheme: "dark", bottom: true });
  assert(bottom.failures.some((s) => s.includes("dock-overlap") && s.includes(".last")), bottom.failures.join("\n"));
  await page.evaluate(() => document.body.classList.add("single-chapter"));
  const reader = await page.evaluate(auditMobile, { scheme: "dark" });
  assert(!reader.failures.some((s) => s.startsWith("tabbar ")), reader.failures.join("\n"));
  assert(reader.failures.some((s) => s.startsWith("reader-dock ")), reader.failures.join("\n"));
  console.log("mobile detector self-test passed: clipping, scrollers, nav, targets, ellipsis and dock overlap");
} finally {
  await browser.close();
}
