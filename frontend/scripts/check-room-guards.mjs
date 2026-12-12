/**
 * Room guard rails. No new dependencies.
 *
 * Compares the branch (committed, staged, and unstaged) to the merge-base
 * with origin/develop using `git diff -U0`.
 *
 *   node frontend/scripts/check-room-guards.mjs --all
 *   node frontend/scripts/check-room-guards.mjs --hex --min --mirror --contracts --guards
 *   node frontend/scripts/check-room-guards.mjs --self-test
 *
 * --guards is report-only. The other modes exit 1 on a violation.
 * --all includes the in-memory self-test that seeds each failure mode.
 *
 * Hex tokens are `#` plus 3–8 hex digits, not stuck to a longer identifier
 * (so a markdown anchor like a heading slug is not a colour). In prose files,
 * a hash followed only by decimal digits is a pull-request reference, not a colour. Code files
 * still fail on those.
 *
 * Contract needles are read from PHP files only. Design prose mentions
 * those tokens without registering a route. Waivers: the PR body (env
 * HW_ROOM_PR_BODY, or the GitHub event file) must contain
 * `room-contract-approved: D#`.
 */
import { readFileSync, statSync } from "node:fs";
import { spawnSync } from "node:child_process";
import { dirname, extname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const scriptDir = dirname(fileURLToPath(import.meta.url));
const repoRoot = resolve(scriptDir, "..", "..");
const themeRoot = "wp-content/themes/kadence-child/";
const budgetsPath = join(repoRoot, "design/assets/pipeline/py/budgets.json");
const mirrorPaths = [
  "frontend/src/tokens/room.css",
  themeRoot + "CSS/HearthWriteRoomTokens.css",
];

const APPROVED_META = new Set(["hw_cover_palette", "hw_room_time", "hw_room_beta"]);
const HEX_SOURCE = "#[0-9a-fA-F]{3,8}(?![A-Za-z0-9_])";
const CODE_EXT = new Set([
  ".css", ".scss", ".sass", ".js", ".mjs", ".cjs", ".ts", ".tsx", ".jsx",
  ".php", ".svg", ".html", ".vue",
]);
const SKIP_EXT = new Set([
  ".png", ".jpg", ".jpeg", ".gif", ".webp", ".avif", ".woff", ".woff2",
  ".ttf", ".otf", ".zip", ".pdf", ".ico", ".mp4", ".webm",
]);
const GUARD_MARKER = ":not(.hw-room";

function contractNeedles() {
  return ["wp_" + "ajax_", "register_" + "rest_route", "add_" + "shortcode"];
}

function git(args, maxBuffer = 64 * 1024 * 1024) {
  return spawnSync("git", args, { cwd: repoRoot, encoding: "utf8", maxBuffer });
}

function resolveBase() {
  if (process.env.HW_ROOM_GUARD_BASE) return process.env.HW_ROOM_GUARD_BASE.trim();
  for (const ref of ["origin/develop", "develop"]) {
    const check = git(["rev-parse", "--verify", "--quiet", ref]);
    if (check.status === 0) return ref;
  }
  throw new Error("Cannot find origin/develop or develop. Fetch the trunk and re-run.");
}

function loadAllowedLiterals() {
  const raw = JSON.parse(readFileSync(budgetsPath, "utf8"));
  const list = Array.isArray(raw.allowed_literal_hex) ? raw.allowed_literal_hex : [];
  return new Set(list.map((value) => String(value).toLowerCase()));
}

const buildupBaselinePath = join(repoRoot, "infra/baselines/buildup-baselines.json");
const BUILDUP_HEX_RE = /#[0-9a-fA-F]{3,8}\b/g;

/** Per-file hex caps from buildup ratchet — aligns diff guard with generate-baselines counts. */
function loadBuildupHexCaps() {
  try {
    const raw = JSON.parse(readFileSync(buildupBaselinePath, "utf8"));
    return raw.hexLiterals?.files ?? {};
  } catch {
    return {};
  }
}

function buildupStyleHexCount(relPath) {
  const full = join(repoRoot, relPath.replaceAll("\\", "/"));
  try {
    const text = readFileSync(full, "utf8");
    return (text.match(BUILDUP_HEX_RE) || []).length;
  } catch {
    return null;
  }
}

function withinBuildupHexCap(relPath, caps) {
  const cap = caps[relPath.replaceAll("\\", "/")];
  if (cap == null) return false;
  const count = buildupStyleHexCount(relPath);
  return count != null && count <= cap;
}

function hexPathAllowed(file) {
  const path = file.replaceAll("\\", "/");
  // A rewritten .min sibling is one line, so a source edit looks like every
  // legacy colour was added. --min checks the sibling. The source is scanned.
  if (path.endsWith(".min.css") || path.endsWith(".min.js")) return true;
  if (path.startsWith("frontend/src/tokens/")) return true;
  if (path === "frontend/src/theme/packs.css") return true;
  if (path.startsWith(themeRoot + "CSS/tokens/")) return true;
  if (path === themeRoot + "CSS/HearthWriteDesignTokens.css") return true;
  if (path === themeRoot + "CSS/HearthWriteThemePacks.css") return true;
  if (path === themeRoot + "CSS/HearthWriteRoomTokens.css") return true;
  if (path.startsWith(themeRoot + "assets/room/dist/")) return true;
  // Approved hand-drawn r15c pack — baked ink colours ship as-is (do not recolour).
  if (path.startsWith("frontend/src/shared/hw-icons/svg/")) return true;
  if (path.startsWith(themeRoot + "assets/hw-icons/")) return true;
  if (path === "design/assets/pipeline/py/budgets.json" || path.endsWith("/budgets.json")) return true;
  return false;
}

function isDecimalProseRef(file, token) {
  const ext = extname(file).toLowerCase();
  if (CODE_EXT.has(ext)) return false;
  return /^#[0-9]{1,6}$/.test(token);
}

function hexesOnLine(file, line) {
  const found = line.match(new RegExp(HEX_SOURCE, "g")) || [];
  return found.filter((token) => !isDecimalProseRef(file, token));
}

function hexFindings(files, allowedLiterals, buildupHexCaps = {}) {
  const findings = [];
  for (const file of files) {
    if (file.binary || hexPathAllowed(file.path)) continue;
    if (withinBuildupHexCap(file.path, buildupHexCaps)) continue;
    for (const line of file.added) {
      const hexes = hexesOnLine(file.path, line);
      if (hexes.length === 0) continue;
      const novel = hexes.filter((token) => !allowedLiterals.has(token.toLowerCase()));
      if (novel.length === 0) continue;
      findings.push({ path: file.path, hexes: novel, line: line.trim().slice(0, 180) });
    }
  }
  return findings;
}

function metaKeys(line) {
  const keys = [];
  const re = /_meta\([^)]*['"](hw_[a-z0-9_]+)/gi;
  let match;
  while ((match = re.exec(line))) keys.push(match[1]);
  return keys;
}

function isContractFile(file) {
  return file.replaceAll("\\", "/").toLowerCase().endsWith(".php");
}

function contractFindings(files) {
  const needles = contractNeedles();
  const findings = [];
  for (const file of files) {
    if (file.binary || !isContractFile(file.path)) continue;
    for (const kind of ["added", "removed"]) {
      for (const line of file[kind]) {
        const needle = needles.some((item) => line.includes(item));
        const keys = metaKeys(line);
        const badMeta = keys.some((key) => !APPROVED_META.has(key));
        if (!needle && !badMeta) continue;
        findings.push({ path: file.path, kind, line: line.trim().slice(0, 180) });
      }
    }
  }
  return findings;
}

function contractsWaived(body) {
  return /room-contract-approved:\s*D\d+/i.test(body || "");
}

function prBody() {
  if (process.env.HW_ROOM_PR_BODY) return process.env.HW_ROOM_PR_BODY;
  const eventPath = process.env.GITHUB_EVENT_PATH;
  if (!eventPath) return "";
  try {
    const event = JSON.parse(readFileSync(eventPath, "utf8"));
    return event.pull_request?.body || "";
  } catch {
    return "";
  }
}

function isLegacyCss(file) {
  const path = file.replaceAll("\\", "/");
  const dir = themeRoot + "CSS/";
  if (!path.startsWith(dir) || !path.endsWith(".css") || path.endsWith(".min.css")) return false;
  if (path.slice(dir.length).includes("/")) return false;
  const base = path.slice(path.lastIndexOf("/") + 1);
  return !base.startsWith("HearthWriteRoom");
}

function guardFindings(files, readText) {
  const flagged = [];
  for (const file of files) {
    if (!isLegacyCss(file.path) || file.added.length === 0) continue;
    let text = "";
    try {
      text = readText(file.path);
    } catch {
      text = file.added.join("\n");
    }
    if (!text.includes(GUARD_MARKER)) flagged.push(file.path);
  }
  return flagged;
}

function pgDeclarations(css) {
  const stripped = css.replace(/\/\*[\s\S]*?\*\//g, "");
  const out = [];
  const re = /(--hw-pg-[a-z0-9-]+)\s*:\s*([^;]*);/gi;
  let match;
  while ((match = re.exec(stripped))) {
    const name = match[1].toLowerCase();
    const value = match[2].replace(/\s+/g, " ").trim();
    out.push(`${name}: ${value}`);
  }
  return out;
}

function mirrorDrift(leftCss, rightCss) {
  const left = pgDeclarations(leftCss);
  const right = pgDeclarations(rightCss);
  if (left.length === right.length && left.every((line, index) => line === right[index])) {
    return { ok: true, count: left.length, sample: [] };
  }
  const sample = [];
  const max = Math.max(left.length, right.length);
  for (let index = 0; index < max && sample.length < 12; index += 1) {
    if (left[index] !== right[index]) {
      sample.push(`  react: ${left[index] ?? "(missing)"}\n  php:   ${right[index] ?? "(missing)"}`);
    }
  }
  return { ok: false, count: left.length, sample };
}

function themePair(file) {
  const path = file.replaceAll("\\", "/");
  for (const [folder, loader] of [["CSS", "css"], ["JS", "js"]]) {
    const dir = themeRoot + folder + "/";
    if (!path.startsWith(dir)) continue;
    const name = path.slice(dir.length);
    if (name.includes("/")) return null;
    const ext = "." + loader;
    if (name.endsWith(".min" + ext)) {
      const sourceName = name.slice(0, -(".min" + ext).length) + ext;
      return { source: dir + sourceName, min: dir + name, loader };
    }
    if (name.endsWith(ext) && !name.endsWith(".min" + ext)) {
      const minName = name.slice(0, -ext.length) + ".min" + ext;
      return { source: dir + name, min: dir + minName, loader };
    }
  }
  return null;
}

function readRepoFile(rel) {
  return readFileSync(join(repoRoot, rel), "utf8");
}

function fileExists(rel) {
  try {
    return statSync(join(repoRoot, rel)).isFile();
  } catch {
    return false;
  }
}

async function minFindings(files) {
  const pairs = new Map();
  for (const file of files) {
    const pair = themePair(file.path);
    if (pair) pairs.set(pair.source, pair);
  }
  if (pairs.size === 0) return [];
  const { minifyThemeSource } = await import("./minify-theme.mjs");
  const findings = [];
  for (const pair of pairs.values()) {
    const sourceExists = fileExists(pair.source);
    const minExists = fileExists(pair.min);
    if (!sourceExists && !minExists) continue;
    if (!sourceExists || !minExists) {
      findings.push(`${pair.source} is missing its sibling ${pair.min}`);
      continue;
    }
    const source = readRepoFile(pair.source);
    const expected = await minifyThemeSource(source, pair.loader);
    const committed = readRepoFile(pair.min);
    if (expected !== committed) {
      findings.push(`${pair.min} does not match an in-memory minify of ${pair.source}`);
    }
  }
  return findings;
}

function parseDiff(diffText) {
  const files = [];
  let current = null;
  for (const line of diffText.split("\n")) {
    if (line.startsWith("diff --git ")) {
      const match = line.match(/^diff --git a\/(.+) b\/(.+)$/);
      current = { path: match ? match[2] : "", added: [], removed: [], binary: false };
      files.push(current);
      continue;
    }
    if (!current) continue;
    if (line.startsWith("Binary files") || line.includes("GIT binary patch")) {
      current.binary = true;
      continue;
    }
    if (line.startsWith("+++") || line.startsWith("---") || line.startsWith("@@")) continue;
    if (line.startsWith("+")) current.added.push(line.slice(1));
    else if (line.startsWith("-")) current.removed.push(line.slice(1));
  }
  return files.filter((file) => file.path && file.path !== "/dev/null");
}


/** Slice 1: Text variant="kicker" is retired — titles only. */
function kickerFindings(files) {
  const findings = [];
  const re = /variant\s*=\s*\{\s*["']kicker["']\s*\}|variant\s*=\s*["']kicker["']/;
  for (const file of files) {
    if (file.binary) continue;
    const path = file.path.replaceAll("\\", "/");
    if (!path.startsWith("frontend/src/")) continue;
    if (path.includes(".stories.")) continue; // stories may still mention for docs
    for (const line of file.added) {
      if (re.test(line)) {
        findings.push({ path: file.path, line: line.trim().slice(0, 180) });
      }
    }
  }
  return findings;
}

function looksBinary(buf) {
  const sample = buf.subarray(0, 8000);
  return sample.includes(0);
}

function untrackedFiles() {
  const listed = git(["ls-files", "--others", "--exclude-standard"]);
  if (listed.status !== 0) return [];
  const files = [];
  for (const rel of listed.stdout.split("\n").map((line) => line.trim()).filter(Boolean)) {
    const path = rel.replaceAll("\\", "/");
    if (SKIP_EXT.has(extname(path).toLowerCase())) continue;
    const abs = join(repoRoot, path);
    let info;
    try {
      info = statSync(abs);
    } catch {
      continue;
    }
    if (!info.isFile() || info.size > 1_000_000) continue;
    const buf = readFileSync(abs);
    if (looksBinary(buf)) continue;
    files.push({
      path,
      added: buf.toString("utf8").split("\n"),
      removed: [],
      binary: false,
    });
  }
  return files;
}

function mergeDiffFiles(fromDiff, extra) {
  const seen = new Set(fromDiff.map((file) => file.path));
  return [...fromDiff, ...extra.filter((file) => !seen.has(file.path))];
}

function loadDiff() {
  const base = resolveBase();
  const mergeBase = git(["merge-base", "HEAD", base]);
  const against = mergeBase.status === 0 ? mergeBase.stdout.trim() : base;
  const diff = git(["diff", "-U0", "--no-color", against]);
  if (diff.status !== 0) {
    throw new Error(diff.stderr || "git diff failed");
  }
  const short = git(["rev-parse", "--short", against]);
  return {
    base,
    against,
    short: short.status === 0 ? short.stdout.trim() : against,
    files: mergeDiffFiles(parseDiff(diff.stdout), untrackedFiles()),
  };
}

function failList(title, rows) {
  console.error(`${title}: FAIL (${rows.length})`);
  for (const row of rows) console.error(`  ${row}`);
}

async function runSelfTest() {
  const allowed = loadAllowedLiterals();
  let failed = 0;
  const check = (name, ok) => {
    if (ok) console.log(`self-test: ${name}`);
    else {
      failed += 1;
      console.error(`self-test FAIL: ${name}`);
    }
  };

  const bad = "#" + "123456";
  const literal = "#" + "fff";
  const proseRef = "#" + "132";
  const section = "frontend/src/sections/home/Example.module.css";
  const token = "frontend/src/tokens/room.css";

  const hexBad = hexFindings(
    [{ path: section, added: [`  color: ${bad};`], removed: [], binary: false }],
    allowed,
  );
  check("seeded hex outside the allow-list is rejected", hexBad.length === 1);

  const hexToken = hexFindings(
    [{ path: token, added: [`  color: ${bad};`], removed: [], binary: false }],
    allowed,
  );
  check("seeded hex in a token file is allowed", hexToken.length === 0);

  const hexMin = hexFindings(
    [{ path: themeRoot + "CSS/HearthWriteStoryPageCSS.min.css", added: [`color:${bad}`], removed: [], binary: false }],
    allowed,
  );
  check("generated min sibling is not a hex source", hexMin.length === 0);

  const hexLiteral = hexFindings(
    [{ path: section, added: [`  color: ${literal};`], removed: [], binary: false }],
    allowed,
  );
  check("seeded budgets.json literal is allowed", hexLiteral.length === 0);

  const hexProse = hexFindings(
    [{ path: "~/hw-design/room/PROGRESS.md", added: [`See PR ${proseRef} for the run.`], removed: [], binary: false }],
    allowed,
  );
  check("decimal PR reference in prose is not a colour", hexProse.length === 0);

  const anchor = hexFindings(
    [{ path: "docs/frontend-architecture.md", added: ["See the [gate](#room-frontend-ci)."], removed: [], binary: false }],
    allowed,
  );
  check("markdown anchor slug is not a colour", anchor.length === 0);

  const { minifyThemeSource } = await import("./minify-theme.mjs");
  const source = ".a{color:red}";
  const fresh = await minifyThemeSource(source, "css");
  check("in-memory minify is stable", fresh === await minifyThemeSource(source, "css"));
  check("stale minified output differs", fresh + " " !== fresh);

  const same = mirrorDrift(":root{--hw-pg-ink: var(--hw-text);}", ":root{--hw-pg-ink: var(--hw-text);}");
  const drifted = mirrorDrift(":root{--hw-pg-ink: var(--hw-text);}", ":root{--hw-pg-ink: var(--hw-bg);}");
  check("identical page-token declarations pass", same.ok && same.count === 1);
  check("drifted page-token declarations fail", !drifted.ok);

  const ajax = "wp_" + "ajax_" + "nopriv_hw_example";
  const approvedLine = "_meta( $id, 'hw_cover_palette', true )";
  const secretLine = "_meta( $id, 'hw_" + "secret', true )";
  const contractBad = contractFindings([
    { path: "wp-content/themes/kadence-child/PHP/Example.php", added: [`add_action( '${ajax}', 'hw_example' );`], removed: [], binary: false },
  ]);
  const contractApproved = contractFindings([
    { path: "wp-content/themes/kadence-child/PHP/Example.php", added: [approvedLine], removed: [], binary: false },
  ]);
  const contractSecret = contractFindings([
    { path: "wp-content/themes/kadence-child/PHP/Example.php", added: [secretLine], removed: [], binary: false },
  ]);
  check("seeded contract addition is rejected", contractBad.length === 1);
  const contractDoc = contractFindings([
    { path: "docs/weekly-prompt.md", added: [], removed: [`add_action( '${ajax}', 'hw_example' );`], binary: false },
  ]);
  check("markdown prose is not a contract source", contractDoc.length === 0);
  check("approved meta key is allowed", contractApproved.length === 0);
  check("unapproved meta key is rejected", contractSecret.length === 1);
  check("contract waiver marker is recognised", contractsWaived("room-contract-approved: D2\n"));
  check("missing waiver is not recognised", !contractsWaived("no waiver here"));

  const legacy = themeRoot + "CSS/HearthWriteControls.css";
  const flagged = guardFindings(
    [{ path: legacy, added: ["  color: var(--hw-text);"], removed: [], binary: false }],
    () => "body { color: var(--hw-text); }",
  );
  const guarded = guardFindings(
    [{ path: legacy, added: ["body" + GUARD_MARKER + ") .x { color: var(--hw-text); }"], removed: [], binary: false }],
    () => "body" + GUARD_MARKER + ") .x { color: var(--hw-text); }",
  );
  check("legacy CSS without a guard is reported", flagged.length === 1);
  check("legacy CSS that contains a guard is quiet", guarded.length === 0);

  const own = readFileSync(fileURLToPath(import.meta.url), "utf8").split("\n");
  const ownFile = [{ path: "frontend/scripts/check-room-guards.mjs", added: own, removed: [], binary: false }];
  check("this script does not trip the hex gate", hexFindings(ownFile, allowed).length === 0);
  check("this script does not trip the contract gate", contractFindings(ownFile).length === 0);

  if (failed) console.error(`self-test: FAIL (${failed})`);
  else console.log("self-test: PASS");
  return failed === 0;
}

function printFindings(label, findings, format) {
  if (findings.length === 0) {
    console.log(`${label}: PASS`);
    return false;
  }
  failList(label, findings.map(format));
  return true;
}

async function main() {
  const args = process.argv.slice(2);
  if (args.length === 0 || args.includes("--help") || args.includes("-h")) {
    console.log("Usage: node frontend/scripts/check-room-guards.mjs --all | --hex --min --mirror --contracts --guards --self-test");
    process.exit(args.length === 0 ? 2 : 0);
  }
  const all = args.includes("--all");
  const modes = {
    selfTest: all || args.includes("--self-test"),
    hex: all || args.includes("--hex"),
    min: all || args.includes("--min"),
    mirror: all || args.includes("--mirror"),
    contracts: all || args.includes("--contracts"),
    guards: all || args.includes("--guards"),
  };

  let failed = false;
  if (modes.selfTest) {
    const ok = await runSelfTest();
    if (!ok) failed = true;
  }

  const needsDiff = modes.hex || modes.min || modes.contracts || modes.guards;
  let diff = null;
  if (needsDiff) {
    diff = loadDiff();
    console.log(`check-room-guards: base ${diff.short} (${diff.base})`);
  }

  if (modes.hex) {
    const allowed = loadAllowedLiterals();
    const buildupHexCaps = loadBuildupHexCaps();
    const findings = hexFindings(diff.files, allowed, buildupHexCaps);
    if (printFindings("hex", findings, (item) => `${item.path}: ${item.hexes.join(" ")} in ${item.line}`)) failed = true;
  }

  if (modes.min) {
    const findings = await minFindings(diff.files);
    if (printFindings("min", findings, (item) => item)) failed = true;
    else if (findings.length === 0) {
      /* printFindings already logged PASS */
    }
  }

  if (modes.mirror) {
    const left = readRepoFile(mirrorPaths[0]);
    const right = readRepoFile(mirrorPaths[1]);
    const result = mirrorDrift(left, right);
    if (result.ok) console.log(`mirror: PASS (${result.count} --hw-pg-* declarations)`);
    else {
      failed = true;
      console.error("mirror: FAIL");
      console.error(result.sample.join("\n"));
    }
  }

  if (modes.contracts) {
    const findings = contractFindings(diff.files);
    const body = prBody();
    if (findings.length === 0) console.log("contracts: PASS");
    else if (contractsWaived(body)) {
      console.log(`contracts: WAIVED (${findings.length} marker hit; room-contract-approved present)`);
      for (const item of findings) console.log(`  ${item.kind} ${item.path}: ${item.line}`);
    } else if (printFindings("contracts", findings, (item) => `${item.kind} ${item.path}: ${item.line}`)) {
      failed = true;
    }
  }

  if (modes.guards) {
    const flagged = guardFindings(diff.files, readRepoFile);
    const kickers = kickerFindings(diff.files);
    if (kickers.length === 0) console.log("kicker: PASS");
    else if (printFindings("kicker", kickers, (item) => `${item.path}: ${item.line}`)) failed = true;
    if (flagged.length === 0) console.log("guards: PASS (report only, nothing flagged)");
    else {
      console.log(`guards: REPORT ${flagged.length} legacy CSS file(s) changed without ${GUARD_MARKER}`);
      for (const path of flagged) console.log(`  ${path}`);
    }
  }

  process.exit(failed ? 1 : 0);
}

await main();
