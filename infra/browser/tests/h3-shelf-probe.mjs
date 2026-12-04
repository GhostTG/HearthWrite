import { chromium } from "playwright";

const base = process.env.HW_BASE_URL || "http://localhost/WordPressWebsite";
const browser = await chromium.launch({ channel: "chrome" });
const page = await browser.newPage({ viewport: { width: 1920, height: 1080 } });
const errs = [];
page.on("pageerror", (e) => errs.push(e.message));
await page.goto(`${base}/`, { waitUntil: "networkidle", timeout: 60000 });
const info = await page.evaluate(() => {
  const rail = document.querySelector(".hw-h3 .sec.first .rail");
  const next = document.querySelector(".hw-h3 .sec.first .snav--next");
  const prev = document.querySelector(".hw-h3 .sec.first .snav--prev");
  if (!rail) return { error: "no rail" };
  const host = rail.querySelector(".books");
  const bks = host ? [...host.children].filter((n) => n.classList.contains("bk")).length : 0;
  return {
    scrollLeft: rail.scrollLeft,
    scrollWidth: rail.scrollWidth,
    clientWidth: rail.clientWidth,
    max: rail.scrollWidth - rail.clientWidth,
    books: bks,
    nextHidden: next?.hidden,
    nextDisabled: (next)?.disabled,
    prevHidden: prev?.hidden,
    console: [],
  };
});
console.log(JSON.stringify({ errs, info }, null, 2));
if (info.scrollWidth > info.clientWidth + 4 && info.nextHidden) {
  console.error("BUG: next hidden while overflow");
}
const next = page.locator(".hw-h3 .sec.first .snav--next");
if (!(await next.isHidden())) {
  await next.click();
  await page.waitForTimeout(600);
  const after = await page.evaluate(() => document.querySelector(".hw-h3 .sec.first .rail")?.scrollLeft);
  console.log("after click scrollLeft", after);
}
await browser.close();