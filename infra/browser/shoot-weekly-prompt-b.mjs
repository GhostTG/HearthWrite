/**
 * Weekly Prompt B shots → C:\Users\Tre\hw-ui-packs\weekly-prompt-b\shots\
 *
 * Serves worktree static previews (infra/browser/wp-b-preview) — does NOT touch
 * C:\xampp\htdocs\WordPressWebsite. Populated hub is DOM/HTML SIMULATED (no DB).
 * Empty-state uses the real empty markup shape in correct dark mode.
 *
 *   node infra/browser/shoot-weekly-prompt-b.mjs
 */
import { createRequire } from "node:module";
import { spawn } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const require = createRequire(new URL("./package.json", import.meta.url));
const { chromium } = require("@playwright/test");

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const OUT = process.env.HW_WP_B_OUT || "C:\\Users\\Tre\\hw-ui-packs\\weekly-prompt-b\\shots";
const PORT = Number(process.env.HW_WP_B_PORT || 8765);
const BASE = `http://127.0.0.1:${PORT}/preview`;

fs.mkdirSync(OUT, { recursive: true });

function startServer() {
  const script = path.join(__dirname, "wp-b-preview", "serve.mjs");
  const child = spawn(process.execPath, [script], {
    cwd: path.resolve(__dirname, "../.."),
    env: { ...process.env, HW_WP_B_PORT: String(PORT) },
    stdio: ["ignore", "pipe", "pipe"],
  });
  return new Promise((resolve, reject) => {
    let buf = "";
    const onData = (chunk) => {
      buf += String(chunk);
      if (buf.includes("wp-b-preview")) {
        child.stdout.off("data", onData);
        resolve(child);
      }
    };
    child.stdout.on("data", onData);
    child.stderr.on("data", (c) => process.stderr.write(c));
    child.on("exit", (code) => reject(new Error(`preview server exited ${code}`)));
    setTimeout(() => reject(new Error("preview server timeout")), 15_000);
  });
}

async function shot(page, name, { full = false } = {}) {
  const dest = path.join(OUT, name);
  if (full) {
    await page.screenshot({ path: dest, fullPage: true });
  } else {
    await page.screenshot({ path: dest });
  }
  console.log("shot", name);
}

async function probeCanvas(page) {
  return page.evaluate(() => {
    const body = getComputedStyle(document.body);
    const html = getComputedStyle(document.documentElement);
    const h1 = document.querySelector(".wp2-h1");
    const tab = document.querySelector(".seg .on, .seg [aria-current='page']");
    const row = document.querySelector(".wp2-row");
    return {
      bodyBg: body.backgroundColor,
      htmlBg: html.backgroundColor,
      h3Text: html.getPropertyValue("--h3-text").trim(),
      h3Bg: html.getPropertyValue("--h3-bg").trim(),
      h1Color: h1 ? getComputedStyle(h1).color : null,
      tabBg: tab ? getComputedStyle(tab).backgroundColor : null,
      rows: document.querySelectorAll(".wp2-row").length,
      facts: document.querySelectorAll(".wp2-facts > div").length,
      lbRows: document.querySelectorAll(".wp2-list .rw").length,
      hasHourglass: !!document.querySelector(".wp2-hg, .hw-arena-hourglass"),
      firstRowHasByline: !!(row && row.querySelector(".ua")),
    };
  });
}

async function main() {
  const server = await startServer();
  const browser = await chromium.launch({ headless: true });
  try {
    // Fresh profile — no WP auth (static preview). Labels SIMULATED where applicable.
    const ctx = await browser.newContext({
      viewport: { width: 1440, height: 900 },
      deviceScaleFactor: 1,
    });
    const page = await ctx.newPage();

    // --- Dark populated SIMULATED ---
    await page.goto(`${BASE}/populated-SIMULATED.html`, { waitUntil: "networkidle", timeout: 60_000 });
    await page.evaluate(() => {
      try {
        localStorage.setItem("hw:sitePalette", "dark");
      } catch (_) {}
    });
    let probe = await probeCanvas(page);
    console.log("probe dark populated", probe);
    if (!probe.h3Bg || probe.h3Bg === "#ffffff" || probe.bodyBg === "rgb(255, 255, 255)") {
      throw new Error(`Dark canvas failed: ${JSON.stringify(probe)}`);
    }
    await shot(page, "wp-b-SIMULATED-dark-1440.png");
    await shot(page, "wp-b-SIMULATED-dark-1440-full.png", { full: true });

    // Hover first response row (SIMULATED — no shared Book hover on this surface)
    const firstRow = page.locator(".wp2-row").first();
    await firstRow.hover();
    await shot(page, "wp-b-SIMULATED-dark-1440-hover-row.png");

    // --- Dark empty (real empty markup, correct dark) ---
    await page.goto(`${BASE}/empty-dark.html`, { waitUntil: "networkidle", timeout: 60_000 });
    probe = await probeCanvas(page);
    console.log("probe dark empty", probe);
    if (probe.bodyBg === "rgb(255, 255, 255)") {
      throw new Error(`Empty dark canvas still white: ${JSON.stringify(probe)}`);
    }
    await shot(page, "wp-b-empty-dark-1440.png");
    await shot(page, "wp-b-empty-dark-1440-full.png", { full: true });

    // --- Light populated SIMULATED ---
    await page.goto(`${BASE}/populated-SIMULATED-light.html`, { waitUntil: "networkidle", timeout: 60_000 });
    await page.evaluate(() => {
      try {
        localStorage.setItem("hw:sitePalette", "light");
      } catch (_) {}
    });
    probe = await probeCanvas(page);
    console.log("probe light populated", probe);
    await shot(page, "wp-b-SIMULATED-light-1440.png");
    await shot(page, "wp-b-SIMULATED-light-1440-full.png", { full: true });
    await ctx.close();

    // --- Mobile 390 dark SIMULATED ---
    const phone = await browser.newContext({
      viewport: { width: 390, height: 844 },
      deviceScaleFactor: 1,
      isMobile: true,
      hasTouch: true,
    });
    const pp = await phone.newPage();
    await pp.goto(`${BASE}/populated-SIMULATED.html`, { waitUntil: "networkidle", timeout: 60_000 });
    await shot(pp, "wp-b-SIMULATED-dark-390.png");
    await shot(pp, "wp-b-SIMULATED-dark-390-full.png", { full: true });
    await pp.goto(`${BASE}/empty-dark.html`, { waitUntil: "networkidle", timeout: 60_000 });
    await shot(pp, "wp-b-empty-dark-390.png");
    await shot(pp, "wp-b-empty-dark-390-full.png", { full: true });
    await phone.close();

    // Caption index
    const caption = [
      "SIMULATED: populated hub (12 responses, Your week, leaderboard) via worktree static preview — no DB writes.",
      "empty-*: real empty-state markup (No active prompt) in correct dark mode.",
      "Served from C:\\hw-work\\weekly-prompt-b (not XAMPP).",
      "",
      ...fs.readdirSync(OUT).filter((f) => f.endsWith(".png")).sort(),
    ].join("\n");
    fs.writeFileSync(path.join(OUT, "SHOTS-SIMULATED.txt"), caption, "utf8");
    console.log("done", OUT);
  } finally {
    await browser.close();
    server.kill("SIGTERM");
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
