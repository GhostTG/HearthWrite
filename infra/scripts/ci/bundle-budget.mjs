/**
 * Per-island JS+CSS gzip budget.
 *
 * Measures the static Vite import graph for each island entry (the files the
 * entry pulls in, including shared chunks, each file counted once per island).
 * Gzip is Node zlib.gzipSync level 9. Budgets live in
 * infra/baselines/island-gzip-budget.json and are the measured sizes on the
 * build this file was locked against. js, css and total are the first-load
 * graph (static imports only). lazy is the gzip of files reachable only through
 * dynamic import(), budgeted on its own so code-splitting is visible instead of
 * hidden inside total. Any value that grows fails. Shrinks pass. An island with
 * no budget fails; an island with lazy files and no lazy budget fails.
 *
 * Build first: cd frontend && npm ci && npm run build
 *
 *   node infra/scripts/ci/bundle-budget.mjs
 *   node infra/scripts/ci/bundle-budget.mjs --record
 *
 * --record rewrites the budgets from the current app/ build. Do not use it
 * to hide a growth.
 */
import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath } from "node:url";

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../..");
const appDir = path.join(repoRoot, "wp-content/themes/kadence-child/app");
const baselinePath = path.join(repoRoot, "infra/baselines/island-gzip-budget.json");
const record = process.argv.includes("--record");

function readManifest() {
  const candidates = [
    path.join(appDir, ".vite/manifest.json"),
    path.join(appDir, "manifest.json"),
  ];
  const found = candidates.find((file) => fs.existsSync(file));
  if (!found) {
    console.error("bundle-budget: no Vite manifest. Run npm run build in frontend/.");
    process.exit(2);
  }
  return JSON.parse(fs.readFileSync(found, "utf8"));
}

function gzipSize(rel) {
  const file = path.join(appDir, rel);
  const buf = fs.readFileSync(file);
  return zlib.gzipSync(buf, { level: 9 }).length;
}

function collect(manifest, key, seen, follow) {
  if (!key || seen.has(key)) return;
  seen.add(key);
  const item = manifest[key];
  if (!item) return;
  if (item.file) seen.add("file:" + item.file);
  for (const css of item.css || []) seen.add("file:" + css);
  for (const dep of item.imports || []) collect(manifest, dep, seen, follow);
  if (follow) for (const dep of item.dynamicImports || []) collect(manifest, dep, seen, follow);
}

function sizes(markers) {
  let js = 0;
  let css = 0;
  let files = 0;
  for (const marker of markers) {
    if (!marker.startsWith("file:")) continue;
    const rel = marker.slice(5);
    const size = gzipSize(rel);
    files += 1;
    if (rel.endsWith(".css")) css += size;
    else js += size;
  }
  return { js, css, files };
}

function measure(manifest) {
  const islands = {};
  for (const [key, item] of Object.entries(manifest)) {
    if (!item.isEntry) continue;
    const first = new Set();
    collect(manifest, key, first, false);
    const everything = new Set();
    collect(manifest, key, everything, true);
    const lazyOnly = [...everything].filter((marker) => marker.startsWith("file:") && !first.has(marker));
    const initial = sizes(first);
    const lazy = sizes(lazyOnly);
    islands[item.name || key] = {
      js: initial.js,
      css: initial.css,
      total: initial.js + initial.css,
      lazy: lazy.js + lazy.css,
      files: initial.files + lazy.files,
    };
  }
  return islands;
}

const islands = measure(readManifest());
const names = Object.keys(islands).sort();

if (record) {
  const payload = {
    note: "Per-island Vite graph, gzip byte budgets (Node zlib.gzipSync level 9). js, css and total are the first-load graph (static imports); lazy is the gzip of files reachable only via dynamic import(). A measured value may shrink, never grow. An entry with no budget fails. Recorded from frontend npm run build on Node 20, the CI runtime. --record rewrites every island; do not use it to hide a growth.",
    islands: Object.fromEntries(names.map((name) => [name, { js: islands[name].js, css: islands[name].css, total: islands[name].total, lazy: islands[name].lazy }])),
  };
  fs.mkdirSync(path.dirname(baselinePath), { recursive: true });
  fs.writeFileSync(baselinePath, JSON.stringify(payload, null, 2) + "\n");
  for (const name of names) {
    const row = islands[name];
    console.log(`${name} js=${row.js} css=${row.css} total=${row.total} lazy=${row.lazy} files=${row.files}`);
  }
  console.log(`bundle-budget: recorded ${names.length} islands.`);
  process.exit(0);
}

let baseline;
try {
  baseline = JSON.parse(fs.readFileSync(baselinePath, "utf8"));
} catch (error) {
  console.error(`bundle-budget: cannot read ${baselinePath} (${error.message}).`);
  process.exit(2);
}

const budgets = baseline.islands || {};
const problems = [];
for (const name of names) {
  const row = islands[name];
  const budget = budgets[name];
  if (!budget) {
    problems.push(`${name} has no budget (js=${row.js} css=${row.css} total=${row.total})`);
    continue;
  }
  if (row.js > budget.js) problems.push(`${name} js ${row.js} > ${budget.js}`);
  if (row.css > budget.css) problems.push(`${name} css ${row.css} > ${budget.css}`);
  if (row.total > budget.total) problems.push(`${name} total ${row.total} > ${budget.total}`);
  const lazyBudget = typeof budget.lazy === "number" ? budget.lazy : 0;
  if (row.lazy > lazyBudget) problems.push(`${name} lazy ${row.lazy} > ${lazyBudget}`);
  console.log(`${name} js=${row.js}/${budget.js} css=${row.css}/${budget.css} total=${row.total}/${budget.total} lazy=${row.lazy}/${lazyBudget}`);
}

if (problems.length) {
  console.error("bundle-budget FAIL:\n" + problems.map((line) => `  - ${line}`).join("\n"));
  process.exit(1);
}
console.log(`bundle-budget OK ${names.length} islands`);
