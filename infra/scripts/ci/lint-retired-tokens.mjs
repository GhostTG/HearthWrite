/**
 * Retired-token lint (plain Node).
 *
 * Scans the child theme (CSS, PHP, JS; not *.min.*, not assets/fonts, and not
 * the gitignored Vite build in app/) and frontend/src. The build is generated
 * from frontend/src, which is already scanned. Fails when a retired token grows past the baseline in
 * infra/baselines/retired-tokens.json.
 *
 * Categories already at zero on the day this guard was added have no baseline
 * entry. Any hit fails. Categories above zero are a per-file shrink-only
 * ratchet: a listed file may only shrink, and a file that is not listed may
 * not introduce a count. This file is a new baseline of that day's tree, not
 * a raised cap.
 *
 *   node infra/scripts/ci/lint-retired-tokens.mjs
 *   node infra/scripts/ci/lint-retired-tokens.mjs --record
 *
 * --record rewrites the per-file counts. Do not use it to hide a regression.
 *
 * Class tokens counted here (CSS variables are not classes):
 *   hw-story-book*       legacy 3D book skin
 *   hw-stories-shelf-*   legacy shelf planks
 *   hw-room-lamp*        Room lamp object class. One hit when this guard was
 *                        added (frontend RoomLamp.tsx). --hw-room-lamp-*
 *                        custom properties are not classes.
 *   hw-lamp*             Lamp control classes. Zero when this guard was added,
 *                        so any hit fails. The --hw-lamp intensity token is
 *                        not a class.
 *   hw-room              retired Room flag body class, exact token
 *   hw-room-root         Room surface root
 *   hw-room-owned        Room-owned marker
 *
 * Fonts: only the FIRST family of a font-family (or a font shorthand) counts,
 * and only when that family is Playfair Display, IBM Plex (any), or one of
 * -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial,
 * system-ui. A later fallback in the same stack does not count.
 * style-lint.mjs keeps its own font ratchet and is not changed by this script.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../..");
const baselinePath = path.join(repoRoot, "infra/baselines/retired-tokens.json");
const record = process.argv.includes("--record");

const SYSTEM = new Set([
  "-apple-system",
  "blinkmacsystemfont",
  "segoe ui",
  "roboto",
  "helvetica",
  "arial",
  "system-ui",
]);

const CLASS_RULES = [
  ["storyBook", /(?<![\w-])hw-story-book[\w-]*/g],
  ["storiesShelf", /(?<![\w-])hw-stories-shelf-[\w-]*/g],
  ["roomLamp", /(?<![\w-])hw-room-lamp[\w-]*/g],
  ["hwLamp", /(?<![\w-])hw-lamp[\w-]*/g],
  ["hwRoom", /(?<![\w-])hw-room(?![\w-])/g],
  ["hwRoomRoot", /(?<![\w-])hw-room-root\b/g],
  ["hwRoomOwned", /(?<![\w-])hw-room-owned\b/g],
];

const KEYS = ["hwFe", "playfair", "ibmPlex", "system", ...CLASS_RULES.map(([key]) => key)];

const EXT = new Set([".css", ".php", ".js", ".mjs", ".ts", ".tsx", ".jsx"]);

function relPath(full) {
  return path.relative(repoRoot, full).replaceAll("\\", "/");
}

function stripComments(text, ext) {
  let out = text.replace(/\/\*[\s\S]*?\*\//g, " ");
  if (ext !== ".css") out = out.replace(/(^|[^:"'])\/\/[^\n]*/g, "$1 ");
  return out;
}

function splitTop(value) {
  const parts = [];
  let depth = 0;
  let quote = "";
  let start = 0;
  for (let i = 0; i < value.length; i += 1) {
    const ch = value[i];
    if (quote) {
      if (ch === "\\") {
        i += 1;
        continue;
      }
      if (ch === quote) quote = "";
      continue;
    }
    if (ch === '"' || ch === "'") {
      quote = ch;
      continue;
    }
    if (ch === "(") depth += 1;
    else if (ch === ")") depth = Math.max(0, depth - 1);
    else if (ch === "," && depth === 0) {
      parts.push(value.slice(start, i));
      start = i + 1;
    }
  }
  parts.push(value.slice(start));
  return parts;
}

function unwrap(token) {
  const t = token.trim();
  if ((t.startsWith('"') && t.endsWith('"')) || (t.startsWith("'") && t.endsWith("'"))) return t.slice(1, -1);
  return t;
}

/**
 * First family name, or null when the value starts with var().
 *
 * @param {string} list
 * @returns {string | null}
 */
export function firstFamily(list) {
  const trimmed = String(list || "").trim();
  if (!trimmed || /^var\s*\(/i.test(trimmed)) return null;
  const parts = splitTop(trimmed);
  let raw = unwrap(parts[0] || "");
  if (raw.includes(",")) raw = unwrap(splitTop(raw)[0] || raw);
  raw = raw.trim();
  if (!raw || /^var\s*\(/i.test(raw)) return null;
  return raw;
}

const LEADING =
  /^(?:normal|italic|oblique|small-caps|bold|bolder|lighter|ultra-condensed|extra-condensed|condensed|semi-condensed|semi-expanded|expanded|extra-expanded|ultra-expanded|\d{3}|[\d.]+(?:px|rem|em|%|pt|vw|vh)?(?:\/[\d.]+(?:px|rem|em|%)?)?)$/i;

function tokenize(value) {
  const tokens = [];
  let quote = "";
  let cur = "";
  for (let i = 0; i < value.length; i += 1) {
    const ch = value[i];
    if (quote) {
      cur += ch;
      if (ch === "\\") {
        i += 1;
        if (i < value.length) cur += value[i];
      } else if (ch === quote) quote = "";
      continue;
    }
    if (ch === '"' || ch === "'") {
      quote = ch;
      cur += ch;
      continue;
    }
    if (/\s/.test(ch)) {
      if (cur) tokens.push(cur);
      cur = "";
      continue;
    }
    cur += ch;
  }
  if (cur) tokens.push(cur);
  return tokens;
}

/**
 * @param {"font-family" | "font"} prop
 * @param {string} value
 * @returns {string | null}
 */
export function firstFamilyOf(prop, value) {
  if (prop === "font-family") return firstFamily(value);
  const tokens = tokenize(value);
  let i = 0;
  while (i < tokens.length && LEADING.test(unwrap(tokens[i]))) i += 1;
  if (i >= tokens.length) return null;
  return firstFamily(tokens.slice(i).join(" "));
}

/**
 * @param {string} name
 * @returns {"playfair" | "ibmPlex" | "system" | null}
 */
export function retiredFamily(name) {
  const n = String(name || "").trim().toLowerCase();
  if (!n) return null;
  if (n === "playfair display") return "playfair";
  if (n.startsWith("ibm plex")) return "ibmPlex";
  if (SYSTEM.has(n)) return "system";
  return null;
}

function readDeclValue(text, start) {
  let out = "";
  let quote = "";
  for (let i = start; i < text.length; i += 1) {
    const ch = text[i];
    if (quote) {
      out += ch;
      if (ch === "\\") {
        i += 1;
        if (i < text.length) out += text[i];
      } else if (ch === quote) quote = "";
      continue;
    }
    if (ch === '"' || ch === "'") {
      quote = ch;
      out += ch;
      continue;
    }
    if (ch === ";" || ch === "\n" || ch === "}" || ch === "{") break;
    out += ch;
  }
  return out;
}

/**
 * @param {string} text
 * @returns {Record<string, number>}
 */
export function countRetired(text) {
  /** @type {Record<string, number>} */
  const counts = {};
  const add = (key, n = 1) => {
    counts[key] = (counts[key] || 0) + n;
  };

  const fe = text.match(/--hw-fe-[a-zA-Z0-9_-]+/g);
  if (fe) add("hwFe", fe.length);

  const decl = /(?<![\w-])(font-family|fontFamily|font)\s*:/g;
  let match;
  while ((match = decl.exec(text))) {
    const rawProp = match[1].toLowerCase();
    const prop = rawProp === "fontfamily" ? "font-family" : rawProp;
    if (prop !== "font-family" && prop !== "font") continue;
    const value = readDeclValue(text, match.index + match[0].length);
    const family = firstFamilyOf(prop === "font" ? "font" : "font-family", value);
    const kind = retiredFamily(family || "");
    if (kind) add(kind);
  }

  for (const [key, re] of CLASS_RULES) {
    const found = text.match(re);
    if (found) add(key, found.length);
  }
  return counts;
}

function selfTest() {
  const problems = [];
  const expect = (label, got, want) => {
    if (got !== want) problems.push(`${label}: ${got} expected ${want}`);
  };
  expect("dm", retiredFamily(firstFamily('"DM Sans", "Segoe UI", system-ui, sans-serif') || ""), null);
  expect("playfair", retiredFamily(firstFamily('"Playfair Display", Georgia, serif') || ""), "playfair");
  expect("system", retiredFamily(firstFamily("-apple-system, BlinkMacSystemFont, sans-serif") || ""), "system");
  expect("plex", retiredFamily(firstFamily('"IBM Plex Sans", sans-serif') || ""), "ibmPlex");
  expect("var", firstFamily("var(--ui)"), null);
  expect(
    "shorthand",
    retiredFamily(firstFamilyOf("font", '700 14px/1.2 "Playfair Display", serif') || ""),
    "playfair",
  );
  const sample = `
    .a { font-family: "DM Sans", "Segoe UI", system-ui; }
    .b { font-family: "Playfair Display", serif; }
    .c { --hw-fe-canvas: var(--hw-fe-bg); }
    .d { font-family: var(--ui); }
    <div class="hw-story-book hw-stories-shelf-row hw-room">
    <i class="hw-room-root hw-room-owned"></i>
  `;
  const got = countRetired(sample);
  expect("sample playfair", got.playfair, 1);
  expect("sample fe", got.hwFe, 2);
  expect("sample book", got.storyBook, 1);
  expect("sample shelf", got.storiesShelf, 1);
  expect("sample room", got.hwRoom, 1);
  expect("sample root", got.hwRoomRoot, 1);
  expect("sample owned", got.hwRoomOwned, 1);
  expect("sample lamp", got.hwLamp, undefined);
  if (problems.length) {
    console.error("retired-tokens self-test failed:\n" + problems.map((p) => `  - ${p}`).join("\n"));
    process.exit(2);
  }
}

function walk(dir, acc) {
  let entries;
  try {
    entries = fs.readdirSync(dir, { withFileTypes: true });
  } catch {
    return;
  }
  for (const ent of entries) {
    if (ent.name === "node_modules" || ent.name === "vendor" || ent.name === "fonts") continue;
    const full = path.join(dir, ent.name);
    if (ent.isDirectory()) {
      if (ent.name === "app" && path.basename(dir) === "kadence-child") continue;
      if (ent.name === "fonts" && relPath(dir).endsWith("assets")) continue;
      walk(full, acc);
      continue;
    }
    if (!ent.isFile()) continue;
    if (ent.name.includes(".min.")) continue;
    const ext = path.extname(ent.name);
    if (!EXT.has(ext)) continue;
    const rel = relPath(full);
    if (rel.includes("/assets/fonts/")) continue;
    acc.push(rel);
  }
}

function scan() {
  const files = [];
  walk(path.join(repoRoot, "wp-content/themes/kadence-child"), files);
  walk(path.join(repoRoot, "frontend/src"), files);
  files.sort();
  /** @type {Record<string, Record<string, number>>} */
  const out = {};
  for (const rel of files) {
    const ext = path.extname(rel);
    const text = stripComments(fs.readFileSync(path.join(repoRoot, rel), "utf8"), ext);
    const counts = countRetired(text);
    const kept = {};
    for (const key of KEYS) {
      if (counts[key]) kept[key] = counts[key];
    }
    if (Object.keys(kept).length) out[rel] = kept;
  }
  return out;
}

function totals(files) {
  /** @type {Record<string, number>} */
  const sum = {};
  for (const key of KEYS) sum[key] = 0;
  for (const row of Object.values(files)) {
    for (const [key, n] of Object.entries(row)) sum[key] += n;
  }
  return sum;
}

function summary(files) {
  const sum = totals(files);
  return KEYS.map((key) => `${key}=${sum[key]}`).join(" ");
}

selfTest();

const files = scan();
if (record) {
  const payload = {
    note: "Retired-token ratchet recorded when the guard was added. This is a new baseline of that tree, not a raised cap. Per-file counts may only shrink. A file that is not listed may not introduce a count. A category with no entries is at zero, and any hit fails. Do not use --record to hide a regression. style-lint.mjs is a separate ratchet and is not updated here.",
    files,
  };
  fs.mkdirSync(path.dirname(baselinePath), { recursive: true });
  fs.writeFileSync(baselinePath, JSON.stringify(payload, null, 2) + "\n");
  console.log(`retired-tokens: recorded ${Object.keys(files).length} files. ${summary(files)}`);
  process.exit(0);
}

let baseline;
try {
  baseline = JSON.parse(fs.readFileSync(baselinePath, "utf8"));
} catch (error) {
  console.error(`retired-tokens: cannot read ${baselinePath} (${error.message}).`);
  process.exit(2);
}

const prior = baseline.files || {};
const problems = [];
for (const [rel, row] of Object.entries(files)) {
  const before = prior[rel] || {};
  for (const [key, n] of Object.entries(row)) {
    const was = before[key] || 0;
    if (n > was) problems.push(`${key} ${rel}: ${was} -> ${n}`);
  }
}

if (problems.length) {
  console.error("retired-tokens FAIL");
  for (const line of problems) console.error(`  ${line}`);
  console.error(`${problems.length} problem${problems.length === 1 ? "" : "s"}`);
  process.exit(1);
}

console.log(`retired-tokens OK files=${Object.keys(files).length} ${summary(files)}`);
