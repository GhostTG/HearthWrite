/**
 * ESLint ratchet for frontend CI.
 *
 * `npm run lint` (`eslint .`) is already red on develop: 60 pre-existing
 * errors in 35 files (counted 2026-10-12). Failing the workflow on that
 * backlog would turn later Room pull requests red for files they did not
 * touch. This script fails only when a per-file, per-rule error count grows
 * past frontend/eslint-baseline.json, or a file that is not in the baseline
 * reports errors. Counts may shrink. After a real cleanup, lock the lower
 * numbers with `--update`.
 *
 *   node frontend/scripts/eslint-ratchet.mjs
 *   node frontend/scripts/eslint-ratchet.mjs --update
 */
import { spawnSync } from "node:child_process";
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, join, relative } from "node:path";
import { fileURLToPath } from "node:url";

const frontendRoot = join(dirname(fileURLToPath(import.meta.url)), "..");
const baselinePath = join(frontendRoot, "eslint-baseline.json");
const eslintBin = join(frontendRoot, "node_modules", "eslint", "bin", "eslint.js");

function runEslint() {
  const result = spawnSync(process.execPath, [eslintBin, ".", "--format", "json"], {
    cwd: frontendRoot,
    encoding: "utf8",
    maxBuffer: 32 * 1024 * 1024,
  });
  const stdout = result.stdout || "";
  const start = stdout.indexOf("[");
  if (start === -1) {
    process.stderr.write(result.stderr || "");
    console.error("eslint-ratchet: ESLint did not return a JSON report.");
    process.exit(2);
  }
  let report;
  try {
    report = JSON.parse(stdout.slice(start));
  } catch (error) {
    console.error(`eslint-ratchet: could not parse ESLint JSON (${error.message}).`);
    process.exit(2);
  }
  if (result.status !== 0 && result.status !== 1) {
    process.stderr.write(result.stderr || "");
    console.error(`eslint-ratchet: ESLint exited ${result.status}.`);
    process.exit(2);
  }
  return report;
}

function countsFrom(report) {
  const files = {};
  let total = 0;
  for (const file of report) {
    const rel = relative(frontendRoot, file.filePath).replaceAll("\\", "/");
    const rules = {};
    for (const message of file.messages || []) {
      if (message.severity !== 2) continue;
      const rule = message.ruleId || "unknown";
      rules[rule] = (rules[rule] || 0) + 1;
      total += 1;
    }
    if (Object.keys(rules).length) files[rel] = rules;
  }
  return { files, total };
}

function sortCounts(files) {
  const sorted = {};
  for (const file of Object.keys(files).sort()) {
    const rules = {};
    for (const rule of Object.keys(files[file]).sort()) rules[rule] = files[file][rule];
    sorted[file] = rules;
  }
  return sorted;
}

const update = process.argv.includes("--update");
const current = countsFrom(runEslint());
current.files = sortCounts(current.files);

if (update) {
  const payload = {
    generated: new Date().toISOString(),
    node: process.version,
    note: "Per-file, per-rule ESLint error counts for frontend/. npm run lint is already red on develop. CI fails only when a count grows or a new file reports errors. Counts may shrink. Refresh with: node frontend/scripts/eslint-ratchet.mjs --update",
    total: current.total,
    files: current.files,
  };
  writeFileSync(baselinePath, JSON.stringify(payload, null, 2) + "\n");
  console.log(`eslint-ratchet: recorded ${current.total} errors across ${Object.keys(current.files).length} files.`);
  process.exit(0);
}

let baseline;
try {
  baseline = JSON.parse(readFileSync(baselinePath, "utf8"));
} catch (error) {
  console.error(`eslint-ratchet: cannot read ${baselinePath} (${error.message}).`);
  process.exit(2);
}

const baseFiles = baseline.files || {};
const problems = [];
for (const [file, rules] of Object.entries(current.files)) {
  const prior = baseFiles[file] || {};
  for (const [rule, count] of Object.entries(rules)) {
    const before = prior[rule] || 0;
    if (count > before) {
      const label = before === 0 && !baseFiles[file] ? "new file" : `${before} -> ${count}`;
      problems.push(`${file} ${rule} ${label}`);
    }
  }
}

const shrinks = [];
for (const [file, rules] of Object.entries(baseFiles)) {
  const now = current.files[file] || {};
  for (const [rule, before] of Object.entries(rules)) {
    const count = now[rule] || 0;
    if (count < before) shrinks.push(`${file} ${rule} ${before} -> ${count}`);
  }
}

if (problems.length) {
  console.error(`eslint-ratchet: FAIL (${current.total} errors; baseline ${baseline.total ?? "unknown"})`);
  for (const row of problems) console.error(`  ${row}`);
  process.exit(1);
}

console.log(`eslint-ratchet: PASS (${current.total} errors, at or below baseline ${baseline.total ?? "unknown"})`);
for (const row of shrinks) console.log(`  shrink ${row}`);
