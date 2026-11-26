#!/usr/bin/env node
/**
 * Writes ratchet baselines under infra/baselines/ (line caps, assets, hex, exports).
 * Run on develop after intentional debt freezes: node infra/scripts/buildup/generate-baselines.mjs
 */
import { execSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const repoRoot = path.join(path.dirname(fileURLToPath(import.meta.url)), "../../..");
const baselineDir = path.join(repoRoot, "infra/baselines");
const LINE_CAP_DEFAULT = 800;

const GLOBS = [
  "wp-content/themes/kadence-child",
  "frontend/src",
];

const SKIP = /(?:^|\/)(node_modules|vendor|app\/|\.min\.css$|graphify-out)/;

function walk(dir, acc = [], extRe = /\.(php|css|tsx|ts)$/) {
  if (!fs.existsSync(dir)) return acc;
  for (const ent of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, ent.name);
    const rel = path.relative(repoRoot, full).replaceAll("\\", "/");
    if (SKIP.test(rel)) continue;
    if (ent.isDirectory()) walk(full, acc, extRe);
    else if (extRe.test(ent.name) && !ent.name.endsWith(".min.css")) acc.push(full);
  }
  return acc;
}

function walkAssets(dir, acc = []) {
  return walk(dir, acc, /\.(png|webp|jpe?g|svg|woff2?)$/i);
}

function lineCount(file) {
  return fs.readFileSync(file, "utf8").split(/\r?\n/).length;
}

function lineCaps() {
  const caps = {};
  for (const root of GLOBS) {
    for (const file of walk(path.join(repoRoot, root))) {
      const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
      const lines = lineCount(file);
      if (lines > LINE_CAP_DEFAULT) caps[rel] = lines;
    }
  }
  return { defaultCap: LINE_CAP_DEFAULT, files: caps };
}

function assetCaps() {
  const assetsRoot = path.join(repoRoot, "wp-content/themes/kadence-child/assets");
  const files = {};
  const maxBytes = 512000;
  for (const file of walkAssets(assetsRoot)) {
    const st = fs.statSync(file);
    if (st.size > maxBytes) {
      const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
      files[rel] = st.size;
    }
  }
  return { maxBytes, files };
}

function versionSuffixInventory() {
  const patterns = [];
  for (const root of GLOBS) {
    for (const file of walk(path.join(repoRoot, root))) {
      const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
      const base = path.basename(rel);
      if (/-v\d+\.css$/i.test(base) || /(?:^|\/)(?:.*r\d+.*|.*o3.*|content-r14)/i.test(rel)) {
        patterns.push(rel);
      }
    }
  }
  patterns.sort();
  return { frozenPaths: patterns };
}

function hexAllow(rel) {
  if (/wp-content\/themes\/kadence-child\/CSS\/tokens\//.test(rel)) return true;
  if (/wp-content\/themes\/kadence-child\/CSS\/HearthWriteReaderPalettes/.test(rel)) return true;
  if (/frontend\/src\/tokens\//.test(rel)) return true;
  if (/frontend\/src\/shared\/h3\/h3-tokens\.css$/.test(rel)) return true;
  if (/\.min\.css$/i.test(rel)) return true;
  return false;
}

function hexBaseline() {
  const re = /#[0-9a-fA-F]{3,8}\b/g;
  const files = {};
  for (const root of GLOBS) {
    for (const file of walk(path.join(repoRoot, root))) {
      const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
      if (!/\.(css|tsx|ts)$/i.test(file)) continue;
      if (/\.min\.css$/i.test(file)) continue;
      if (hexAllow(rel)) continue;
      const text = fs.readFileSync(file, "utf8");
      const matches = text.match(re);
      if (matches?.length) files[rel] = matches.length;
    }
  }
  return { files };
}

function unusedExportsBaseline() {
  const frontend = path.join(repoRoot, "frontend");
  let out = "";
  try {
    out = execSync("npx --yes ts-prune -p tsconfig.app.json", {
      cwd: frontend,
      encoding: "utf8",
      stdio: ["ignore", "pipe", "pipe"],
    });
  } catch (e) {
    out = (e.stdout || "") + (e.stderr || "");
  }
  const lines = out.split(/\r?\n/).filter((l) => l.includes(" - ") && !l.includes("(used in module)"));
  return { unusedExportLines: lines.length, sample: lines.slice(0, 50) };
}

fs.mkdirSync(baselineDir, { recursive: true });
const manifest = {
  generated: new Date().toISOString(),
  lineCaps: lineCaps(),
  assets: assetCaps(),
  versionSuffix: versionSuffixInventory(),
  hexLiterals: hexBaseline(),
  unusedExports: unusedExportsBaseline(),
};

fs.writeFileSync(path.join(baselineDir, "buildup-baselines.json"), JSON.stringify(manifest, null, 2) + "\n");
console.log("Wrote infra/baselines/buildup-baselines.json");
console.log(
  `lineCaps=${Object.keys(manifest.lineCaps.files).length} assets>${manifest.assets.maxBytes}=${Object.keys(manifest.assets.files).length} versionSuffix=${manifest.versionSuffix.frozenPaths.length} hexFiles=${Object.keys(manifest.hexLiterals.files).length}`,
);