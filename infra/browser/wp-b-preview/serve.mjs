/**
 * Static preview server for Weekly Prompt B shots — worktree only (no XAMPP).
 * Serves theme CSS + built weekly-prompt island + preview HTML.
 *
 *   node infra/browser/wp-b-preview/serve.mjs
 */
import http from "node:http";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const WT = path.resolve(__dirname, "../../..");
const THEME = path.join(WT, "wp-content/themes/kadence-child");
const PORT = Number(process.env.HW_WP_B_PORT || 8765);

const MIME = {
  ".html": "text/html; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".woff2": "font/woff2",
  ".woff": "font/woff",
  ".svg": "image/svg+xml",
  ".png": "image/png",
  ".webp": "image/webp",
};

function latestWeeklyPromptCss() {
  const dir = path.join(THEME, "app/assets");
  if (!fs.existsSync(dir)) return null;
  const hits = fs
    .readdirSync(dir)
    .filter((f) => /^weekly-prompt-.*\.css$/i.test(f))
    .map((f) => ({ f, m: fs.statSync(path.join(dir, f)).mtimeMs }))
    .sort((a, b) => b.m - a.m);
  return hits[0] ? path.join(dir, hits[0].f) : null;
}

function resolveUrl(urlPath) {
  const clean = decodeURIComponent(urlPath.split("?")[0]);
  if (clean === "/" || clean === "") return path.join(__dirname, "index.html");
  if (clean.startsWith("/preview/")) return path.join(__dirname, clean.slice("/preview/".length));
  if (clean.startsWith("/theme/")) return path.join(THEME, clean.slice("/theme/".length));
  // Stable alias so preview HTML need not hardcode the Vite content hash.
  if (clean === "/app/assets/weekly-prompt.css") {
    return latestWeeklyPromptCss() || path.join(THEME, "app/assets/missing-weekly-prompt.css");
  }
  if (clean.startsWith("/app/")) return path.join(THEME, "app", clean.slice("/app/".length));
  return path.join(__dirname, clean.replace(/^\//, ""));
}

const server = http.createServer((req, res) => {
  const file = resolveUrl(req.url || "/");
  const rootOk =
    file.startsWith(__dirname) ||
    file.startsWith(THEME);
  if (!rootOk || !fs.existsSync(file) || fs.statSync(file).isDirectory()) {
    res.writeHead(404);
    res.end("not found");
    return;
  }
  const ext = path.extname(file).toLowerCase();
  res.writeHead(200, { "Content-Type": MIME[ext] || "application/octet-stream", "Cache-Control": "no-store" });
  fs.createReadStream(file).pipe(res);
});

server.listen(PORT, "127.0.0.1", () => {
  console.log(`wp-b-preview http://127.0.0.1:${PORT}/preview/populated-SIMULATED.html`);
});
