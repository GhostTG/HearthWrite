#!/usr/bin/env node
/**
 * Ratchet checks: line caps, asset size, version-suffix paths, hex literals, unused exports growth.
 * Usage: node infra/scripts/buildup/check-buildup.mjs [--strict-diff]
 */
import { execSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const repoRoot = path.join(path.dirname(fileURLToPath(import.meta.url)), "../../..");
const baselinePath = path.join(repoRoot, "infra/baselines/buildup-baselines.json");
const strictDiff = process.argv.includes("--strict-diff");

if (!fs.existsSync(baselinePath)) {
  console.error("Missing infra/baselines/buildup-baselines.json — run generate-baselines.mjs on develop.");
  process.exit(2);
}

const baseline = JSON.parse(fs.readFileSync(baselinePath, "utf8"));
const defaultCap = baseline.lineCaps?.defaultCap ?? 800;
const frozenLines = baseline.lineCaps?.files ?? {};
const frozenAssets = baseline.assets?.files ?? {};
const maxAssetBytes = baseline.assets?.maxBytes ?? 512000;
const frozenSuffix = new Set(baseline.versionSuffix?.frozenPaths ?? []);
const frozenHex = baseline.hexLiterals?.files ?? {};
const exportBaseline = baseline.unusedExports?.unusedExportLines ?? 0;

const SKIP = /(?:^|\/)(node_modules|vendor|app\/|\.min\.css$|graphify-out|tools\/archive)/;

function walk(dir, acc = [], extRe = null) {
  if (!fs.existsSync(dir)) return acc;
  for (const ent of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, ent.name);
    const rel = path.relative(repoRoot, full).replaceAll("\\", "/");
    if (SKIP.test(rel)) continue;
    if (ent.isDirectory()) walk(full, acc, extRe);
    else {
      if (extRe && !extRe.test(ent.name)) continue;
      acc.push(full);
    }
  }
  return acc;
}

function lineCount(file) {
  return fs.readFileSync(file, "utf8").split(/\r?\n/).length;
}

function gitAddedFiles() {
  if (!strictDiff) return new Set();
  try {
  const base = process.env.GITHUB_BASE_SHA || "origin/develop";
    execSync(`git fetch origin develop --depth=1`, { cwd: repoRoot, stdio: "ignore" });
  } catch {
    /* offline */
  }
  try {
    const out = execSync("git diff --name-only --diff-filter=A HEAD", {
      cwd: repoRoot,
      encoding: "utf8",
    });
    return new Set(
      out
        .split(/\r?\n/)
        .map((s) => s.trim())
        .filter(Boolean),
    );
  } catch {
    return new Set();
  }
}

function hexAllow(rel) {
  if (/wp-content\/themes\/kadence-child\/CSS\/tokens\//.test(rel)) return true;
  if (/HearthWriteReaderPalettes/.test(rel)) return true;
  if (/frontend\/src\/tokens\//.test(rel)) return true;
  if (/frontend\/src\/shared\/h3\/h3-tokens\.css$/.test(rel)) return true;
  if (/\.min\.css$/i.test(rel)) return true;
  return false;
}

const errors = [];
const added = gitAddedFiles();
const roots = ["wp-content/themes/kadence-child", "frontend/src"];
const codeFiles = [];
for (const root of roots) {
  for (const f of walk(path.join(repoRoot, root), [], /\.(php|css|tsx|ts)$/)) {
    codeFiles.push(f);
  }
}

for (const file of codeFiles) {
  const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
  const lines = lineCount(file);
  const cap = frozenLines[rel] ?? defaultCap;
  if (lines > cap) {
    errors.push(`line-cap ${rel}: ${lines} lines (cap ${cap})`);
  }
}

const assetsRoot = path.join(repoRoot, "wp-content/themes/kadence-child/assets");
for (const file of walk(assetsRoot, [], /\.(png|webp|jpe?g|svg|woff2?)$/i)) {
  const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
  const size = fs.statSync(file).size;
  const frozen = frozenAssets[rel];
  if (frozen != null) {
    if (size > frozen) errors.push(`asset grew ${rel}: ${size} > frozen ${frozen}`);
    continue;
  }
  if (size > maxAssetBytes) {
    errors.push(`asset too large (new) ${rel}: ${size} > ${maxAssetBytes}`);
  }
}

for (const file of codeFiles) {
  const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
  const base = path.basename(rel);
  const banned =
    /-v\d+\.css$/i.test(base) ||
    /(?:^|\/).*(?:content-r14|\/o3\/)/i.test(rel) ||
    /(?:^|\/)[^/]*r\d+[^/]*\.(css|tsx)$/i.test(base);
  if (!banned) continue;
  if (!frozenSuffix.has(rel) && added.has(rel)) {
    errors.push(`version-suffix path added: ${rel}`);
  }
}

const hexRe = /#[0-9a-fA-F]{3,8}\b/g;
for (const file of codeFiles) {
  const rel = path.relative(repoRoot, file).replaceAll("\\", "/");
  if (!/\.(css|tsx|ts)$/i.test(file) || hexAllow(rel)) continue;
  const count = (fs.readFileSync(file, "utf8").match(hexRe) || []).length;
  const base = frozenHex[rel] ?? 0;
  if (count > base) errors.push(`hex literals grew ${rel}: ${count} > baseline ${base}`);
}

let exportLines = 0;
try {
  const out = execSync("npx --yes ts-prune -p tsconfig.app.json", {
    cwd: path.join(repoRoot, "frontend"),
    encoding: "utf8",
    stdio: ["ignore", "pipe", "pipe"],
  });
  exportLines = out.split(/\r?\n/).filter((l) => l.includes(" - ") && !l.includes("(used in module)")).length;
} catch (e) {
  const out = (e.stdout || "") + (e.stderr || "");
  exportLines = out.split(/\r?\n/).filter((l) => l.includes(" - ") && !l.includes("(used in module)")).length;
}
if (exportLines > exportBaseline) {
  errors.push(`unused exports grew: ${exportLines} > baseline ${exportBaseline}`);
}

for (const rel of added) {
  if (!rel.startsWith("frontend/src/sections/")) continue;
  const parts = rel.split("/");
  if (parts.length < 4) continue;
  const variant = parts[3];
  if (/^(h3|room|shelf)$/.test(variant)) continue;
  if (/^(content-r14|o3|v\d+)/i.test(variant) || /-v\d+/.test(variant)) {
    errors.push(`new variant section directory without cleanup approval: ${parts.slice(0, 4).join("/")}/`);
  }
}

if (errors.length) {
  console.error("buildup-ratchet FAIL:\n" + errors.map((e) => `  - ${e}`).join("\n"));
  process.exit(1);
}
console.log("buildup-ratchet OK");