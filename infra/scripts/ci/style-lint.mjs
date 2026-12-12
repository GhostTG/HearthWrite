/**
 * Style lint for clay CI.
 *
 * Three gates, none of which raise an existing cap:
 *
 * 1. Hard-coded hex / rgb() / rgba() in component CSS. Token stylesheets are
 *    excluded. Per-file counts are frozen in infra/baselines/style-lint.json
 *    and may only shrink. A file that is not in the baseline may not introduce
 *    a count. Generated *.min.css siblings are not scanned (the source is).
 * 2. Version-suffixed paths (-v2, -v3, _old, .bak, -old, -copy, .orig).
 *    Existing legitimate paths are allowlisted in the baseline with a comment.
 *    A new match fails. The design handoff is ~/hw-design, outside git on Tre's Linux PC, and is not in this tree.
 * 3. font-family values outside Cormorant Garamond, Lora, and DM Sans, plus
 *    generic CSS fallbacks and var(--token) references. Per-file hit counts
 *    ratchet the same way as colours. Token stylesheets are included here,
 *    because that is where a disallowed family would hide behind a variable.
 *
 *   node infra/scripts/ci/style-lint.mjs
 *   node infra/scripts/ci/style-lint.mjs --record
 *
 * --record rewrites the colour and font counts. It does not add version-suffix
 * allowlist entries. Do not use it to hide a regression.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../..");
const baselinePath = path.join(repoRoot, "infra/baselines/style-lint.json");
const record = process.argv.includes("--record");

const GENERIC = new Set([
  "serif",
  "sans-serif",
  "monospace",
  "cursive",
  "fantasy",
  "system-ui",
  "ui-serif",
  "ui-sans-serif",
  "ui-monospace",
  "ui-rounded",
  "emoji",
  "math",
  "fangsong",
  "inherit",
  "initial",
  "unset",
  "revert",
  "revert-layer",
]);
const ALLOWED_FAMILY = new Set(["cormorant garamond", "lora", "dm sans"]);

const VERSION_SUFFIX =
  /(?:^|[._-])v\d+(?:[._-]|$)|(?:^|[._-])old(?:[._-]|$)|(?:^|[._-])copy(?:[._-]|$)|[.]bak$|[.]orig$/i;

const DEFAULT_ALLOW = [
  {
    path: "wp-content/themes/kadence-child/assets/design-kit-v2",
    kind: "tree",
    comment:
      "Live author-dashboard atmosphere art. The v2 directory name is the current kit, not a leftover skin.",
  },
  {
    path: "frontend/src/sections/collections/h3/collections-h3-v8.css",
    kind: "file",
    comment: "Current Collections H3 stylesheet. A further -vN sibling is not allowed.",
  },
  {
    path: "infra/bin/hw-arena-migrate-v11.php",
    kind: "file",
    comment: "Existing one-shot arena schema migration. The number is the schema step.",
  },
  {
    path: "infra/browser/shoot-collections-hover-v2.mjs",
    kind: "file",
    comment: "Existing browser shoot helper, not a second UI.",
  },
  {
    path: "infra/browser/shoot-collections-hover-v3.mjs",
    kind: "file",
    comment: "Existing browser shoot helper, not a second UI.",
  },
  {
    path: "design/assets/pipeline/py/build_home_v2.py",
    kind: "file",
    comment: "Existing design-asset pipeline script. The v2 name is historical.",
  },
];

function relPath(full) {
  return path.relative(repoRoot, full).replaceAll("\\", "/");
}

function skipDir(parentRel, name) {
  if (
    name === "node_modules" ||
    name === "vendor" ||
    name === ".git" ||
    name === "archive" ||
    name === "graphify-out" ||
    name === "wp-admin" ||
    name === "wp-includes"
  ) {
    return true;
  }
  if (parentRel === "wp-content" && (name === "plugins" || name === "uploads")) return true;
  if (parentRel === "wp-content/themes" && name === "kadence") return true;
  if (parentRel === "wp-content/themes/kadence-child" && (name === "app" || name.startsWith("app.bak"))) {
    return true;
  }
  if (parentRel === "frontend" && (name === "storybook-static" || name === "dist")) return true;
  if (parentRel === "tests/visual" && name === "out") return true;
  return false;
}

function walk(dir, acc) {
  let entries;
  try {
    entries = fs.readdirSync(dir, { withFileTypes: true });
  } catch {
    return;
  }
  const parentRel = relPath(dir);
  for (const ent of entries) {
    if (ent.isDirectory()) {
      if (skipDir(parentRel === "" ? "" : parentRel, ent.name)) continue;
      const full = path.join(dir, ent.name);
      if (VERSION_SUFFIX.test(ent.name)) acc.push(relPath(full));
      walk(full, acc);
    } else if (ent.isFile() && VERSION_SUFFIX.test(ent.name)) {
      acc.push(relPath(path.join(dir, ent.name)));
    }
  }
}

function isTokenCss(rel) {
  if (rel.startsWith("frontend/src/tokens/")) return true;
  if (rel === "frontend/src/theme/packs.css") return true;
  if (rel === "frontend/src/shared/h3/h3-tokens.css") return true;
  if (rel.startsWith("wp-content/themes/kadence-child/CSS/tokens/")) return true;
  if (rel.startsWith("wp-content/themes/kadence-child/assets/room/dist/")) return true;
  const base = path.posix.basename(rel);
  return (
    base === "HearthWriteDesignTokens.css" ||
    base === "HearthWriteFrontendTokens.css" ||
    base === "HearthWriteThemePacks.css" ||
    base === "HearthWriteRoomTokens.css" ||
    base === "HearthWriteReaderPalettes.css"
  );
}

function inCssScope(rel) {
  if (!rel.endsWith(".css") || rel.endsWith(".min.css")) return false;
  if (rel.startsWith("frontend/src/")) return true;
  if (rel.startsWith("wp-content/themes/kadence-child/CSS/")) return true;
  return false;
}

function cssFiles() {
  const files = [];
  const roots = [
    path.join(repoRoot, "frontend/src"),
    path.join(repoRoot, "wp-content/themes/kadence-child/CSS"),
  ];
  for (const root of roots) {
    const stack = [root];
    while (stack.length) {
      const dir = stack.pop();
      let entries;
      try {
        entries = fs.readdirSync(dir, { withFileTypes: true });
      } catch {
        continue;
      }
      for (const ent of entries) {
        const full = path.join(dir, ent.name);
        if (ent.isDirectory()) {
          if (ent.name === "node_modules") continue;
          stack.push(full);
        } else if (ent.isFile()) {
          const rel = relPath(full);
          if (inCssScope(rel)) files.push(rel);
        }
      }
    }
  }
  files.sort();
  return files;
}

function stripComments(css) {
  return css.replace(/\/\*[\s\S]*?\*\//g, " ");
}

export function countColors(css) {
  const text = stripComments(css);
  let hex = 0;
  const hexRe = /#([0-9a-fA-F]{3,8})\b/g;
  let match;
  while ((match = hexRe.exec(text))) {
    const len = match[1].length;
    if (len !== 3 && len !== 4 && len !== 6 && len !== 8) continue;
    const before = match.index > 0 ? text[match.index - 1] : "";
    if (before === "&") continue;
    hex += 1;
  }
  let rgb = 0;
  const rgbRe = /rgba?\(/gi;
  while ((match = rgbRe.exec(text))) {
    let depth = 1;
    let i = match.index + match[0].length;
    const start = i;
    for (; i < text.length && depth > 0; i += 1) {
      const ch = text[i];
      if (ch === "(") depth += 1;
      else if (ch === ")") depth -= 1;
    }
    const body = text.slice(start, i - 1);
    if (/^\s*var\(/i.test(body)) continue;
    if (/\d/.test(body)) rgb += 1;
  }
  return { hex, rgb };
}

function expandVars(value) {
  let src = value;
  let guard = 0;
  while (src.includes("var(") && guard < 20) {
    guard += 1;
    let out = "";
    let i = 0;
    while (i < src.length) {
      if (src.startsWith("var(", i)) {
        let depth = 1;
        const start = i + 4;
        let j = start;
        for (; j < src.length && depth > 0; j += 1) {
          if (src[j] === "(") depth += 1;
          else if (src[j] === ")") depth -= 1;
        }
        const inner = src.slice(start, j - 1);
        const comma = topComma(inner);
        if (comma >= 0) out += inner.slice(comma + 1);
        i = j;
      } else {
        out += src[i];
        i += 1;
      }
    }
    src = out;
  }
  return src;
}

function topComma(value) {
  let depth = 0;
  let quote = "";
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
    else if (ch === "," && depth === 0) return i;
  }
  return -1;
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

const FONT_SKIP =
  /^(normal|italic|oblique|small-caps|bold|bolder|lighter|ultra-condensed|extra-condensed|condensed|semi-condensed|semi-expanded|expanded|extra-expanded|ultra-expanded|xx-small|x-small|small|medium|large|x-large|xx-large|xxx-large|smaller|larger)$/i;

function familyFromSegment(segment) {
  const quoted = [];
  const bare = segment.replace(/"([^"]+)"|'([^']+)'/g, (_, a, b) => {
    quoted.push((a || b).trim());
    return " ";
  });
  const tokens = bare
    .replace(/!important/gi, " ")
    .split(/\s+/)
    .map((token) => token.trim())
    .filter(Boolean)
    .filter((token) => !FONT_SKIP.test(token))
    .filter((token) => !/^[\d.]/.test(token))
    .filter((token) => !/^\d/.test(token))
    .filter((token) => !token.includes("("))
    .filter((token) => !token.includes("/"));
  const names = quoted.slice();
  if (tokens.length) names.push(tokens.join(" "));
  return names.map((name) => name.replace(/\s+/g, " ").trim()).filter(Boolean);
}

export function disallowedFamilies(value) {
  const expanded = expandVars(value).replace(/!important/gi, "");
  const hits = [];
  for (const segment of splitTop(expanded)) {
    for (const name of familyFromSegment(segment)) {
      const key = name.toLowerCase();
      if (GENERIC.has(key) || ALLOWED_FAMILY.has(key)) continue;
      hits.push(name);
    }
  }
  return hits;
}

function readDeclaration(css, from) {
  let depth = 0;
  let quote = "";
  let i = from;
  for (; i < css.length; i += 1) {
    const ch = css[i];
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
    else if ((ch === ";" || ch === "}") && depth === 0) break;
  }
  return css.slice(from, i);
}

export function countFonts(css) {
  const text = stripComments(css);
  const re = /(font-family|font)\s*:/gi;
  let count = 0;
  let match;
  while ((match = re.exec(text))) {
    const word = match[1].toLowerCase();
    if (word === "font") {
      const prev = text.slice(Math.max(0, match.index - 1), match.index);
      if (prev === "-") continue;
    }
    const value = readDeclaration(text, match.index + match[0].length);
    count += disallowedFamilies(value).length;
  }
  return count;
}

function allowCovers(rel, allow) {
  for (const entry of allow) {
    const root = String(entry.path || "").replace(/\/$/, "");
    if (!root) continue;
    if (entry.kind === "tree") {
      if (rel === root || rel.startsWith(root + "/")) return true;
    } else if (rel === root) return true;
  }
  return false;
}

function selfTest() {
  const problems = [];
  const colors = countColors(`
    a { color: #fff; background: #ffffff; border-color: #abcd; }
    b { color: #10203040; }
    c { color: rgb(1, 2, 3); background: rgba(4, 5, 6, .5); }
    d { color: rgba(var(--hw-flame-rgb), .12); }
    e { color: #content; }
    f { content: "&#1024"; }
  `);
  if (colors.hex !== 4) problems.push(`hex self-test ${colors.hex} expected 4`);
  if (colors.rgb !== 2) problems.push(`rgb self-test ${colors.rgb} expected 2`);
  const cases = [
    ['"DM Sans", sans-serif', 0],
    ["Lora, Georgia, serif", 1],
    ["var(--disp)", 0],
    ['var(--hw-font-ui, "DM Sans", sans-serif)', 0],
    ['"Playfair Display", Georgia, serif', 2],
    ['"Cormorant Garamond", serif', 0],
    ["600 clamp(44px, 5vw, 62px)/1 var(--disp)", 0],
    ["Cormorant Garamond, serif", 0],
  ];
  for (const [value, expected] of cases) {
    const got = disallowedFamilies(value).length;
    if (got !== expected) problems.push(`font ${JSON.stringify(value)} -> ${got} expected ${expected}`);
  }
  const sheet = 'p { font-family: Georgia, serif; font-size: 16px; font: 700 14px/1.2 "DM Sans", sans-serif; }';
  if (countFonts(sheet) !== 1) problems.push(`countFonts ${countFonts(sheet)} expected 1`);
  if (!allowCovers("wp-content/themes/kadence-child/assets/design-kit-v2/atmosphere.webp", DEFAULT_ALLOW)) {
    problems.push("design-kit-v2 tree was not allowlisted");
  }
  if (allowCovers("wp-content/themes/kadence-child/assets/design-kit-v3/x.webp", DEFAULT_ALLOW)) {
    problems.push("design-kit-v3 must not be allowlisted");
  }
  if (problems.length) {
    console.error("style-lint self-test failed:\n" + problems.map((p) => `  - ${p}`).join("\n"));
    process.exit(2);
  }
}

function sortObject(obj) {
  const out = {};
  for (const key of Object.keys(obj).sort()) out[key] = obj[key];
  return out;
}

selfTest();

const suffixHits = [];
walk(repoRoot, suffixHits);
suffixHits.sort();

const colors = {};
const fonts = {};
for (const rel of cssFiles()) {
  const css = fs.readFileSync(path.join(repoRoot, rel), "utf8");
  if (!isTokenCss(rel)) {
    const found = countColors(css);
    if (found.hex || found.rgb) colors[rel] = found;
  }
  const fontHits = countFonts(css);
  if (fontHits) fonts[rel] = fontHits;
}

if (record) {
  let prior = {};
  if (fs.existsSync(baselinePath)) {
    prior = JSON.parse(fs.readFileSync(baselinePath, "utf8"));
  }
  const payload = {
    note: "Style-lint ratchet. Colour and font counts may shrink, never grow. versionSuffixAllow is an allowlist of existing legitimate paths (with comments) and is not rewritten from the scan. Token CSS is excluded from colour counts and included for fonts. *.min.css is not scanned. The design handoff is ~/hw-design, outside git on Tre's Linux PC, and is not in this tree.",
    versionSuffixAllow: prior.versionSuffixAllow || DEFAULT_ALLOW,
    colors: sortObject(colors),
    fonts: sortObject(fonts),
  };
  fs.mkdirSync(path.dirname(baselinePath), { recursive: true });
  fs.writeFileSync(baselinePath, JSON.stringify(payload, null, 2) + "\n");
  const colorTotal = Object.values(colors).reduce((sum, row) => sum + row.hex + row.rgb, 0);
  const fontTotal = Object.values(fonts).reduce((sum, n) => sum + n, 0);
  console.log(
    `style-lint: recorded ${colorTotal} colour literals in ${Object.keys(colors).length} files, ${fontTotal} disallowed font hits in ${Object.keys(fonts).length} files, ${suffixHits.length} version-suffixed paths.`,
  );
  process.exit(0);
}

let baseline;
try {
  baseline = JSON.parse(fs.readFileSync(baselinePath, "utf8"));
} catch (error) {
  console.error(`style-lint: cannot read ${baselinePath} (${error.message}).`);
  process.exit(2);
}

const allow = Array.isArray(baseline.versionSuffixAllow) ? baseline.versionSuffixAllow : [];
const problems = [];
for (const rel of suffixHits) {
  if (!allowCovers(rel, allow)) problems.push(`version-suffix ${rel}`);
}

const baseColors = baseline.colors || {};
for (const [rel, found] of Object.entries(colors)) {
  const prior = baseColors[rel] || { hex: 0, rgb: 0 };
  if (found.hex > (prior.hex || 0)) problems.push(`hex ${rel}: ${prior.hex || 0} -> ${found.hex}`);
  if (found.rgb > (prior.rgb || 0)) problems.push(`rgb ${rel}: ${prior.rgb || 0} -> ${found.rgb}`);
}

const baseFonts = baseline.fonts || {};
for (const [rel, count] of Object.entries(fonts)) {
  const prior = baseFonts[rel] || 0;
  if (count > prior) problems.push(`font ${rel}: ${prior} -> ${count}`);
}

if (problems.length) {
  console.error("style-lint FAIL:\n" + problems.map((line) => `  - ${line}`).join("\n"));
  process.exit(1);
}

const colorTotal = Object.values(colors).reduce((sum, row) => sum + row.hex + row.rgb, 0);
const fontTotal = Object.values(fonts).reduce((sum, n) => sum + n, 0);
console.log(
  `style-lint OK colours=${colorTotal} fonts=${fontTotal} version-suffixes=${suffixHits.length} (allowlisted)`,
);
