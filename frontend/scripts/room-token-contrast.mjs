/**
 * Room page-palette contrast (P0-08). No dependencies.
 *
 * Parses the React token sheet and the PHP mirror, checks they match,
 * and prints contrast for the five D1 looks. Exits 1 on a miss.
 *
 *   node frontend/scripts/room-token-contrast.mjs
 */
import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..", "..");
const reactPath = join(root, "frontend/src/tokens/room.css");
const phpPath = join(root, "wp-content/themes/kadence-child/CSS/HearthWriteRoomTokens.css");

const LOOKS = [
  { id: "Ember Day", theme: "ember", scheme: "light", day: true },
  { id: "Ember Dark", theme: "ember", scheme: "dark", day: false },
  { id: "Cinder", theme: "cinder", scheme: "dark", day: false },
  { id: "Midnight", theme: "midnight", scheme: "dark", day: false },
  { id: "Parchment", theme: "parchment", scheme: "dark", day: false },
];

const FAINT_FLOOR = { day: 0.66, dark: 0.55 };

function lin(channel) {
  const v = channel / 255;
  return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
}

function luminance(rgb) {
  return 0.2126 * lin(rgb[0]) + 0.7152 * lin(rgb[1]) + 0.0722 * lin(rgb[2]);
}

function contrast(a, b) {
  const l1 = luminance(a);
  const l2 = luminance(b);
  const [hi, lo] = l1 > l2 ? [l1, l2] : [l2, l1];
  return (hi + 0.05) / (lo + 0.05);
}

function hexToRgb(hex) {
  const n = hex.replace("#", "");
  return [0, 2, 4].map((i) => parseInt(n.slice(i, i + 2), 16));
}

function mix(a, b, t) {
  return a.map((v, i) => Math.round(v * (1 - t) + b[i] * t));
}

function composite(fg, bg, alpha) {
  return fg.map((v, i) => Math.round(v * alpha + bg[i] * (1 - alpha)));
}

function srgbToOklch(rgb) {
  const toLin = (v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
  let r = toLin(rgb[0] / 255);
  let g = toLin(rgb[1] / 255);
  let b = toLin(rgb[2] / 255);
  let l = 0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b;
  let m = 0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b;
  let s = 0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b;
  const cbrt = (x) => Math.sign(x) * Math.abs(x) ** (1 / 3);
  l = cbrt(l);
  m = cbrt(m);
  s = cbrt(s);
  const A = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
  const B = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
  const C = Math.hypot(A, B);
  let H = (Math.atan2(B, A) * 180) / Math.PI;
  if (H < 0) H += 360;
  return { C, H };
}

function parseRules(css) {
  const src = css.replace(/\/\*[\s\S]*?\*\//g, "");
  const rules = [];
  let i = 0;
  while (i < src.length) {
    const open = src.indexOf("{", i);
    if (open < 0) break;
    const prelude = src.slice(i, open).trim();
    let depth = 1;
    let j = open + 1;
    while (j < src.length && depth) {
      if (src[j] === "{") depth += 1;
      else if (src[j] === "}") depth -= 1;
      j += 1;
    }
    const body = src.slice(open + 1, j - 1);
    if (prelude.startsWith("@")) rules.push(...parseRules(body));
    else if (prelude) rules.push({ selector: prelude, body });
    i = j;
  }
  return rules;
}

function declarations(body) {
  const out = new Map();
  for (const match of body.matchAll(/(--[a-z0-9-]+)\s*:\s*([^;]+);/g)) {
    out.set(match[1], match[2].trim().replace(/\s+/g, " "));
  }
  return out;
}

function channels(value) {
  return value.split(",").map((part) => Number(part.trim()));
}

function alphaOf(value) {
  const match = value.match(/rgba\(\s*var\(--hw-pg-text-rgb\)\s*,\s*([0-9.]+)\s*\)/);
  return match ? Number(match[1]) : null;
}

function fmt(n) {
  return n.toFixed(2);
}

const react = readFileSync(reactPath, "utf8");
const php = readFileSync(phpPath, "utf8");
const failures = [];

if (react !== php) {
  failures.push("React room.css and PHP HearthWriteRoomTokens.css are not byte-identical.");
}

if (react.includes("#cdb8ff") || php.includes("#cdb8ff")) {
  failures.push("D5: moon glow #cdb8ff must not ship in the page palette.");
}

const rules = parseRules(react);
for (const rule of rules) {
  if (!rule.selector.includes('html[data-hw-room="1"]')) {
    failures.push(`Selector is not Room-gated: ${rule.selector}`);
  }
  for (const name of declarations(rule.body).keys()) {
    if (!name.startsWith("--hw-pg-")) {
      failures.push(`Legacy or non-page token set in the Room sheet: ${name}`);
    }
  }
}

for (const rule of rules) {
  if (/data-hw-theme="(?:cinder|midnight|parchment)"/.test(rule.selector) && rule.selector.includes('data-hw-scheme="light"')) {
    failures.push(`D1: light twin is not a Room look: ${rule.selector}`);
  }
}

for (const hex of react.match(/#[0-9a-fA-F]{6}\b/g) ?? []) {
  const { C, H } = srgbToOklch(hexToRgb(hex));
  if (H >= 280 && H <= 330 && C > 0.04) {
    failures.push(`D5: ${hex} is hue ${H.toFixed(1)}° at C ${C.toFixed(3)} (cap 0.04).`);
  }
}

const rows = [];
for (const look of LOOKS) {
  const rule = rules.find(
    (item) =>
      item.selector.includes(`[data-hw-theme="${look.theme}"]`) &&
      item.selector.includes(`[data-hw-scheme="${look.scheme}"]`),
  );
  if (!rule) {
    failures.push(`Missing ${look.id} block.`);
    continue;
  }
  const decl = declarations(rule.body);
  const need = ["bg", "tint", "accent", "on-accent", "text"];
  const rgb = {};
  for (const key of need) {
    const name = key === "on-accent" ? "--hw-pg-on-accent" : `--hw-pg-${key}`;
    const hex = decl.get(name);
    const twin = decl.get(`${name}-rgb`);
    if (!hex || !/^#[0-9a-fA-F]{6}$/.test(hex)) {
      failures.push(`${look.id} ${name} is missing a 6-digit hex.`);
      continue;
    }
    const fromHex = hexToRgb(hex);
    const fromTwin = twin ? channels(twin) : [];
    if (!twin || fromTwin.length !== 3 || fromTwin.some((n, i) => n !== fromHex[i])) {
      failures.push(`${look.id} ${name}-rgb does not match ${hex}.`);
    }
    rgb[key] = fromHex;
  }
  if (!rgb.bg || !rgb.text || !rgb.accent || !rgb["on-accent"] || !rgb.tint) continue;

  const faintAlpha = alphaOf(decl.get("--hw-pg-faint") ?? "");
  const mutedAlpha = alphaOf(decl.get("--hw-pg-muted") ?? "");
  const floor = look.day ? FAINT_FLOOR.day : FAINT_FLOOR.dark;
  if (faintAlpha == null || faintAlpha < floor) {
    failures.push(`${look.id} faint alpha ${faintAlpha} is below ${floor}.`);
  }
  if (mutedAlpha == null || mutedAlpha < floor) {
    failures.push(`${look.id} muted alpha ${mutedAlpha} is below ${floor}.`);
  }

  const glowBg = mix(rgb.bg, rgb.tint, 0.14);
  const text = contrast(rgb.text, rgb.bg);
  const muted = contrast(composite(rgb.text, rgb.bg, mutedAlpha ?? 1), rgb.bg);
  const faint = contrast(composite(rgb.text, rgb.bg, faintAlpha ?? 1), rgb.bg);
  const faintGlow = contrast(composite(rgb.text, glowBg, faintAlpha ?? 1), glowBg);
  const accent = contrast(rgb.accent, rgb.bg);
  const accentGlow = contrast(rgb.accent, glowBg);
  const onAccent = contrast(rgb["on-accent"], rgb.accent);
  const focus = decl.get("--hw-pg-focus") === "var(--hw-pg-accent)" ? accent : 0;

  const checks = [
    [text, 7, "text/bg"],
    [muted, 4.5, "muted/bg"],
    [faint, 4.5, "faint/bg"],
    [faintGlow, 4.5, "faint/glow"],
    /* Fill accent is origin/main --hw-accent (a control), so 3:1 non-text is the floor. */
    [accent, 3, "accent/bg"],
    [accentGlow, 3, "accent/glow"],
    [onAccent, 4.5, "on-accent"],
    [focus, 3, "focus"],
  ];
  for (const [value, min, label] of checks) {
    if (value < min) failures.push(`${look.id} ${label} ${fmt(value)} < ${min}`);
  }
  rows.push({ id: look.id, text, muted, faint, faintGlow, accent, onAccent, focus });
}

const header = "| Look | text | muted | faint | faint/glow | accent | on-accent | focus |";
const rule = "|---|---:|---:|---:|---:|---:|---:|---:|";
console.log(header);
console.log(rule);
for (const row of rows) {
  console.log(
    `| ${row.id} | ${fmt(row.text)} | ${fmt(row.muted)} | ${fmt(row.faint)} | ${fmt(row.faintGlow)} | ${fmt(row.accent)} | ${fmt(row.onAccent)} | ${fmt(row.focus)} |`,
  );
}
console.log("");
console.log(`Mirrors byte-identical: ${react === php ? "yes" : "no"}`);
console.log(`Rules: ${rules.length}. Hex checked for D5 chroma cap (280–330°, C ≤ 0.04).`);
console.log("#cdb8ff absent.");

if (failures.length) {
  console.error("\nFAIL");
  for (const failure of failures) console.error(`- ${failure}`);
  process.exit(1);
}
console.log("PASS");
