#!/usr/bin/env node
/**
 * Verifies that HearthWrite's canonical Clay dark tokens in
 * wp-content/themes/kadence-child/CSS/tokens/hw-clay.css stay in sync
 * with frontend/src/tokens/clay.css so sitewide color updates never drift.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, "../..");
const wpClayPath = path.join(root, "wp-content/themes/kadence-child/CSS/tokens/hw-clay.css");
const feClayPath = path.join(root, "frontend/src/tokens/clay.css");

const WATCHED_TOKENS = [
  "--room",
  "--surface",
  "--well",
  "--control",
  "--ledge",
  "--ledge-edge",
  "--ledge-shade",
  "--ledge-drop",
  "--text",
  "--muted",
  "--faint",
  "--clink",
  "--rank-rest",
];

function extractFirstBlock(css, keys) {
  const out = {};
  for (const key of keys) {
    const re = new RegExp(`${key}\\s*:\\s*([^;]+);`);
    const m = css.match(re);
    out[key] = m ? m[1].trim() : null;
  }
  return out;
}

const wpTokens = extractFirstBlock(fs.readFileSync(wpClayPath, "utf8"), WATCHED_TOKENS);
const feTokens = extractFirstBlock(fs.readFileSync(feClayPath, "utf8"), WATCHED_TOKENS);

const drifts = [];
for (const key of WATCHED_TOKENS) {
  if (wpTokens[key] !== feTokens[key]) {
    drifts.push(`  ${key}: hw-clay.css=${wpTokens[key]} vs clay.css=${feTokens[key]}`);
  }
}

if (drifts.length > 0) {
  console.error("Clay token drift detected between hw-clay.css and frontend/src/tokens/clay.css:");
  console.error(drifts.join("\n"));
  process.exit(1);
}

console.log(`Clay token sync OK (${WATCHED_TOKENS.length} core dark tokens match across WP + React).`);
