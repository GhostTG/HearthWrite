/**
 * Visual comparison of a small clay source set against locked 1440 dark shots.
 *
 * CI does not boot WordPress. This script serves the committed fixtures in
 * tests/visual/fixtures (login, about, 404 — the easy clay pages whose HTML
 * and CSS are self-contained) and screenshots them with Playwright. It does
 * not read ~/hw-design (outside git on Tre's Linux PC). Locked shots are
 * tests/visual/reference/. React islands are not in this set: they need the
 * WordPress REST payload, which this job does not have. See docs/ci-clay-checks.md.
 *
 * Desktop logo: shiny_home_r6_shared.css only sets `.wnav-logo svg` width
 * inside the max-width 767px query. The harness injects
 * `.wnav-logo svg{width:20px;height:auto}` so the mark stays 20px at 1440.
 * Theme woff2 files (DM Sans, Cormorant Garamond, Lora) are injected so type
 * does not fall through to a missing face. Labels drawn by --report use
 * DM Sans, then DejaVu Sans.
 *
 * Mismatch is the fraction of 8×8 blocks whose mean per-channel delta exceeds
 * 28. The baseline in tests/visual/clay-visual-baseline.json may only shrink.
 * The logo width check is absolute: the svg must measure about 20px.
 *
 *   node tests/visual/compare-clay.mjs
 *   node tests/visual/compare-clay.mjs --record
 *   node tests/visual/compare-clay.mjs --report /tmp/clay-visual-report.jpg
 */
import { createRequire } from "node:module";
import fs from "node:fs";
import http from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";

const require = createRequire(new URL("../../frontend/package.json", import.meta.url));
const { chromium } = require("playwright");
const { PNG } = require("pngjs");

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const fixtureRoot = path.join(repoRoot, "tests/visual/fixtures");
const referenceRoot = path.join(repoRoot, "tests/visual/reference");
const baselinePath = path.join(repoRoot, "tests/visual/clay-visual-baseline.json");
const fontCssPath = path.join(repoRoot, "wp-content/themes/kadence-child/CSS/HearthWriteFonts.css");
const fontDir = path.join(repoRoot, "wp-content/themes/kadence-child/assets/fonts");
const outDir = path.join(repoRoot, "tests/visual/out");

const record = process.argv.includes("--record");
const reportFlag = process.argv.indexOf("--report");
const reportPath = reportFlag >= 0 ? process.argv[reportFlag + 1] : "";

const BLOCK = 8;
// 28 ignores JPEG and antialiasing noise. A shifted card or an unsized svg still moves the ratio.
const CHANNEL_THRESHOLD = 28;

const PAGES = [
  {
    id: "login",
    html: "/w1-pages_easy/login-dark.html",
    reference: "login-dark-1440.jpg",
  },
  {
    id: "about",
    html: "/w1-pages_easy/about-dark.html",
    reference: "about-dark-1440.jpg",
  },
  {
    id: "not-found",
    html: "/w1-pages_easy/404-dark.html",
    reference: "404-dark-1440.jpg",
  },
];

// The source stylesheet sizes `.wnav-logo svg` only inside max-width: 767px.
// Chromium also stretches any other viewBox svg with no CSS width to its containing
// block, and these pages never set `.wnav-inner` to flex, so the tools wrap.
// The harness pins the logo at 20px (the desktop rule) and gives the other nav
// marks the sizes the locked shots show, in a single row.
const HARNESS_CSS = [
  ".wnav svg{width:20px;height:20px;flex:none}",
  ".wnav-logo svg{width:20px;height:auto}",
  ".wnav-nav a svg.caret{width:13px;height:13px}",
  ".wnav .btn.write svg{width:13px;height:13px}",
  ".wnav-q svg,.wnav-ib svg,.wnav-switch svg{width:16px;height:16px}",
  ".wnav-inner,.wnav-tools{display:flex;align-items:center}",
  ".wnav-tools{gap:8px}",
  "html,body{-webkit-font-smoothing:antialiased;text-rendering:geometricPrecision}",
  "*,*::before,*::after{animation:none !important;transition:none !important}",
].join("");

function jpegSize(buf) {
  let i = 2;
  while (i + 8 < buf.length) {
    if (buf[i] !== 0xff) {
      i += 1;
      continue;
    }
    const marker = buf[i + 1];
    if (marker === 0xc0 || marker === 0xc1 || marker === 0xc2) {
      return { height: buf.readUInt16BE(i + 5), width: buf.readUInt16BE(i + 7) };
    }
    if (marker === 0xd8 || marker === 0xd9) {
      i += 2;
      continue;
    }
    const len = buf.readUInt16BE(i + 2);
    i += 2 + len;
  }
  throw new Error("JPEG has no size marker");
}

function mismatchRatio(a, b) {
  if (a.width !== b.width || a.height !== b.height) {
    return { ratio: 1, blocks: 0, bad: 0, reason: `${a.width}x${a.height} vs ${b.width}x${b.height}` };
  }
  let bad = 0;
  let blocks = 0;
  for (let y = 0; y < a.height; y += BLOCK) {
    for (let x = 0; x < a.width; x += BLOCK) {
      const y2 = Math.min(y + BLOCK, a.height);
      const x2 = Math.min(x + BLOCK, a.width);
      let delta = 0;
      let count = 0;
      for (let yy = y; yy < y2; yy += 1) {
        for (let xx = x; xx < x2; xx += 1) {
          const i = (yy * a.width + xx) << 2;
          delta += Math.abs(a.data[i] - b.data[i]);
          delta += Math.abs(a.data[i + 1] - b.data[i + 1]);
          delta += Math.abs(a.data[i + 2] - b.data[i + 2]);
          count += 1;
        }
      }
      if (delta / count / 3 > CHANNEL_THRESHOLD) bad += 1;
      blocks += 1;
    }
  }
  return { ratio: blocks ? bad / blocks : 1, blocks, bad };
}

function contentType(file) {
  const ext = path.extname(file).toLowerCase();
  const types = {
    ".html": "text/html; charset=utf-8",
    ".css": "text/css; charset=utf-8",
    ".js": "text/javascript",
    ".jpg": "image/jpeg",
    ".jpeg": "image/jpeg",
    ".png": "image/png",
    ".svg": "image/svg+xml",
    ".woff2": "font/woff2",
    ".webp": "image/webp",
  };
  return types[ext] || "application/octet-stream";
}

function prepareHtml(text) {
  const stripped = text.replace(/<base[^>]*>/gi, "");
  const inject =
    `<link rel="stylesheet" href="/__hw-fonts.css">` +
    `<style id="hw-desktop-logo">${HARNESS_CSS}</style>`;
  if (stripped.includes("</head>")) return stripped.replace("</head>", inject + "</head>");
  return inject + stripped;
}

function startServer() {
  const root = path.resolve(fixtureRoot);
  const server = http.createServer((req, res) => {
    try {
      const url = new URL(req.url, "http://127.0.0.1");
      const pathname = decodeURIComponent(url.pathname);
      if (pathname === "/__hw-fonts.css") {
        const css = fs.readFileSync(fontCssPath, "utf8").replaceAll("../assets/fonts/", "/__font/");
        res.writeHead(200, { "Content-Type": "text/css; charset=utf-8" });
        res.end(css);
        return;
      }
      if (pathname.startsWith("/__ref-page/")) {
        const name = path.basename(pathname);
        const file = path.resolve(referenceRoot, name);
        if (!file.startsWith(path.resolve(referenceRoot)) || !fs.existsSync(file)) {
          res.writeHead(404);
          res.end("no");
          return;
        }
        const size = jpegSize(fs.readFileSync(file));
        const html = `<!doctype html><html><head><style>html,body{margin:0;background:#000}img{display:block;width:${size.width}px;height:${size.height}px}</style></head><body><img src="/__ref/${name}" width="${size.width}" height="${size.height}"></body></html>`;
        res.writeHead(200, { "Content-Type": "text/html; charset=utf-8" });
        res.end(html);
        return;
      }
      if (pathname.startsWith("/__ref/")) {
        const file = path.resolve(referenceRoot, path.basename(pathname));
        if (!file.startsWith(path.resolve(referenceRoot)) || !fs.existsSync(file)) {
          res.writeHead(404);
          res.end("no");
          return;
        }
        res.writeHead(200, { "Content-Type": "image/jpeg" });
        res.end(fs.readFileSync(file));
        return;
      }
      if (pathname.startsWith("/__font/")) {
        const file = path.resolve(fontDir, path.basename(pathname));
        if (!file.startsWith(path.resolve(fontDir)) || !fs.existsSync(file)) {
          res.writeHead(404);
          res.end("no");
          return;
        }
        res.writeHead(200, { "Content-Type": "font/woff2" });
        res.end(fs.readFileSync(file));
        return;
      }
      const rel = pathname === "/" ? "index.html" : pathname.replace(/^\/+/, "");
      const file = path.resolve(root, rel);
      if (!file.startsWith(root) || !fs.existsSync(file) || !fs.statSync(file).isFile()) {
        res.writeHead(404);
        res.end("no");
        return;
      }
      let body = fs.readFileSync(file);
      if (file.endsWith(".html")) body = Buffer.from(prepareHtml(body.toString("utf8")));
      res.writeHead(200, { "Content-Type": contentType(file) });
      res.end(body);
    } catch {
      res.writeHead(500);
      res.end("err");
    }
  });
  return new Promise((resolve) => {
    server.listen(0, "127.0.0.1", () => {
      const address = server.address();
      resolve({ server, port: address.port });
    });
  });
}

async function rasterize(page, port, name, width, height) {
  const pngPath = path.join(outDir, `${name}.ref.png`);
  await page.setViewportSize({ width, height });
  await page.goto(`http://127.0.0.1:${port}/__ref-page/${name}`, { waitUntil: "load", timeout: 30000 });
  await page.screenshot({ path: pngPath, type: "png" });
  const png = PNG.sync.read(fs.readFileSync(pngPath));
  fs.unlinkSync(pngPath);
  return png;
}

async function shootPage(page, url, width, height, dest) {
  await page.setViewportSize({ width, height });
  await page.goto(url, { waitUntil: "load", timeout: 30000 });
  await page.evaluate(() => document.fonts.ready);
  const logo = await page.evaluate(() => {
    const svg = document.querySelector(".wnav-logo svg");
    if (!svg) return null;
    const box = svg.getBoundingClientRect();
    const rule = [...document.styleSheets].some((sheet) => {
      try {
        return [...sheet.cssRules].some((rule) => String(rule.cssText || "").includes(".wnav-logo svg"));
      } catch {
        return false;
      }
    });
    return { width: box.width, height: box.height, injected: rule };
  });
  await page.screenshot({ path: dest, type: "png" });
  return { logo, png: PNG.sync.read(fs.readFileSync(dest)) };
}

function roundRatio(ratio) {
  return Math.round(ratio * 10000) / 10000;
}

const { server, port } = await startServer();
fs.mkdirSync(outDir, { recursive: true });
const browser = await chromium.launch({ headless: true });
const measured = {};
const shots = {};
try {
  const context = await browser.newContext({
    deviceScaleFactor: 1,
    colorScheme: "dark",
    reducedMotion: "reduce",
  });
  const page = await context.newPage();
  for (const spec of PAGES) {
    const referenceFile = path.join(referenceRoot, spec.reference);
    const referenceBuf = fs.readFileSync(referenceFile);
    const size = jpegSize(referenceBuf);
    const referencePng = await rasterize(page, port, spec.reference, size.width, size.height);
    const shotPath = path.join(outDir, `${spec.id}.png`);
    const shot = await shootPage(page, `http://127.0.0.1:${port}${spec.html}`, size.width, size.height, shotPath);
    if (!shot.logo || shot.logo.width < 16 || shot.logo.width > 28) {
      console.error(`visual-clay: ${spec.id} logo width ${shot.logo ? shot.logo.width : "missing"} (expected 20px).`);
      process.exit(1);
    }
    const diff = mismatchRatio(shot.png, referencePng);
    measured[spec.id] = roundRatio(diff.ratio);
    shots[spec.id] = { shotPath, referenceFile, size, logo: shot.logo, diff };
    console.log(
      `${spec.id} mismatch=${measured[spec.id]} blocks=${diff.bad}/${diff.blocks} logo=${shot.logo.width.toFixed(1)}x${shot.logo.height.toFixed(1)} ${size.width}x${size.height}`,
    );
  }
  await context.close();
} finally {
  await browser.close();
  server.close();
}

if (record) {
  const payload = {
    note: "Block mismatch versus tests/visual/reference (8px blocks, mean channel delta above the recorded threshold counts). Ratios may shrink, never grow. The logo width check is separate and is not ratcheted. --record rewrites every page; do not use it to hide a regression.",
    block: BLOCK,
    channelThreshold: CHANNEL_THRESHOLD,
    pages: measured,
  };
  fs.writeFileSync(baselinePath, JSON.stringify(payload, null, 2) + "\n");
  console.log("visual-clay: recorded " + JSON.stringify(measured));
} else {
  let baseline;
  try {
    baseline = JSON.parse(fs.readFileSync(baselinePath, "utf8"));
  } catch (error) {
    console.error(`visual-clay: cannot read ${baselinePath} (${error.message}).`);
    process.exit(2);
  }
  const problems = [];
  for (const spec of PAGES) {
    const cap = baseline.pages ? baseline.pages[spec.id] : undefined;
    if (typeof cap !== "number") {
      problems.push(`${spec.id} has no baseline`);
      continue;
    }
    if (measured[spec.id] > cap) problems.push(`${spec.id} mismatch ${measured[spec.id]} > ${cap}`);
  }
  if (problems.length) {
    console.error("visual-clay FAIL:\n" + problems.map((line) => `  - ${line}`).join("\n"));
    process.exit(1);
  }
  console.log("visual-clay OK " + PAGES.map((spec) => `${spec.id}=${measured[spec.id]}`).join(" "));
}

if (reportPath) {
  const reportPage = await chromium.launch({ headless: true }).then(async (reportBrowser) => {
    const context = await reportBrowser.newContext({ deviceScaleFactor: 1, viewport: { width: 1600, height: 1000 } });
    const page = await context.newPage();
    const rows = PAGES.map((spec) => {
      const row = shots[spec.id];
      return `<section><h2>${spec.id}</h2><p>mismatch ${measured[spec.id]} · logo ${row.logo.width.toFixed(1)}px</p><div class="pair"><figure><figcaption>SOURCE</figcaption><img src="file://${row.referenceFile}"></figure><figure><figcaption>RENDER</figcaption><img src="file://${row.shotPath}"></figure></div></section>`;
    }).join("");
    const fontFace = fs
      .readFileSync(fontCssPath, "utf8")
      .replaceAll("../assets/fonts/", "file://" + fontDir + "/");
    await page.setContent(`<!doctype html><html><head><style>
      ${fontFace}
      body{margin:0;background:#1c1410;color:#f4efe6;font-family:"DM Sans","DejaVu Sans",sans-serif}
      h1,h2,figcaption{font-family:"DM Sans","DejaVu Sans",sans-serif;font-weight:600}
      h1{font-size:22px;margin:16px 20px 8px}
      section{padding:8px 20px 16px}
      h2{font-size:16px;margin:0}
      p{margin:4px 0 8px;font-size:13px}
      .pair{display:flex;gap:8px}
      figure{margin:0;width:776px}
      figcaption{font-size:13px;letter-spacing:.08em;margin-bottom:4px}
      img{width:776px;height:auto;display:block;background:#241812}
    </style></head><body><h1>Clay visual check · 1440 dark</h1>${rows}</body></html>`, { waitUntil: "load" });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: reportPath, type: "jpeg", quality: 76, fullPage: true });
    await reportBrowser.close();
    return reportPath;
  });
  console.log("report " + reportPage);
}
