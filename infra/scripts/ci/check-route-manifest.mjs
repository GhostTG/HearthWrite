/**
 * Route manifest check (plain Node, no WordPress).
 *
 * Enumerates public page slugs from the theme and fails when the manifest in
 * infra/baselines/route-manifest.json drifts from that source:
 *
 *   1. A slug the theme creates is not represented by any manifest route.
 *   2. A manifest route's slug is no longer created by the theme.
 *   3. A manifest entry has neither a mockup nor a noMockup reason.
 *   4. When docs/design/clay-handoff exists, a mockup path is missing under
 *      shots/. When that directory is absent (it is leaving the repo), this
 *      file check is skipped and the skip is printed.
 *
 *   node infra/scripts/ci/check-route-manifest.mjs
 *   node infra/scripts/ci/check-route-manifest.mjs --list
 *
 * Slug sources, as named by the clay audit:
 *   post_name string literals and slug-list keys in the page modules
 *   (Auth, LaunchPages, Legal, Library, Messages, Notifications, QuestBoard,
 *   StoryManager, Suggestions, Premium, SocialReact, Arena, CreatorOnboarding,
 *   AuthorDashboard, Guidebook, Community, CosmeticsRender, Settings, Wallet),
 *   Collections rewrite rules, functions.php $hw_page_slugs, the story and
 *   chapter post types, plus home, explore, and 404.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../..");

const MODULES = {
  Auth: "wp-content/themes/kadence-child/PHP/core/HearthWriteAuth.php",
  LaunchPages: "wp-content/themes/kadence-child/PHP/content/HearthWriteLaunchPages.php",
  Legal: "wp-content/themes/kadence-child/PHP/content/HearthWriteLegal.php",
  Library: "wp-content/themes/kadence-child/PHP/story-reader/HearthWriteLibrary.php",
  Messages: "wp-content/themes/kadence-child/PHP/social/HearthWriteMessages.php",
  Notifications: "wp-content/themes/kadence-child/PHP/social/HearthWriteNotifications.php",
  QuestBoard: "wp-content/themes/kadence-child/PHP/content/HearthWriteQuestBoard.php",
  StoryManager: "wp-content/themes/kadence-child/PHP/studio/HearthWriteStoryManager.php",
  Suggestions: "wp-content/themes/kadence-child/PHP/social/HearthWriteSuggestions.php",
  Premium: "wp-content/themes/kadence-child/PHP/monetization/HearthWritePremium.php",
  SocialReact: "wp-content/themes/kadence-child/PHP/social/HearthWriteSocialReact.php",
  Arena: "wp-content/themes/kadence-child/PHP/content/HearthWriteArena.php",
  CreatorOnboarding: "wp-content/themes/kadence-child/PHP/studio/HearthWriteCreatorOnboarding.php",
  AuthorDashboard: "wp-content/themes/kadence-child/PHP/studio/HearthWriteAuthorDashboard.php",
  Guidebook: "wp-content/themes/kadence-child/PHP/content/HearthWriteGuidebook.php",
  Community: "wp-content/themes/kadence-child/PHP/social/HearthWriteCommunity.php",
  CosmeticsRender: "wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmeticsRender.php",
  Settings: "wp-content/themes/kadence-child/PHP/core/HearthWriteSettings.php",
  Wallet: "wp-content/themes/kadence-child/PHP/monetization/HearthWriteWallet.php",
  Collections: "wp-content/themes/kadence-child/PHP/discovery/HearthWriteCollections.php",
};

const POST_TYPES_FILE = "wp-content/themes/kadence-child/PHP/core/HearthWritePostTypes.php";
const FUNCTIONS_FILE = "wp-content/themes/kadence-child/functions.php";

const ROLES = new Set(["guest", "reader", "creator"]);
const KINDS = new Set(["public", "account", "studio"]);

/** Nested array keys that are field names, not page slugs. */
const SKIP_KEYS = new Set([
  "title",
  "content",
  "shortcode",
  "tag",
  "label",
  "icon",
  "name",
  "type",
  "slug",
  "path",
  "fallback",
  "href",
  "id",
  "status",
  "view",
  "key",
  "url",
  "text",
  "html",
  "class",
  "role",
  "method",
  "action",
]);

/**
 * @param {string} php
 * @returns {string[]}
 */
export function extractPostNameLiterals(php) {
  const slugs = [];
  const re = /['"]post_name['"]\s*=>\s*['"]([a-z0-9]+(?:-[a-z0-9]+)*)['"]/g;
  let match;
  while ((match = re.exec(php))) slugs.push(match[1]);
  return slugs;
}

/**
 * Functions whose array keys are page slugs (the value is a definition or a
 * redirect target). Other arrays in those files — form fields, error codes —
 * are not slug lists.
 */
const SLUG_LIST_FUNCTIONS = [
  "hw_auth_ensure_pages",
  "hw_launch_pages_catalog",
  "hw_launch_retired_slug_redirects",
  "hw_legal_ensure_pages",
];

/**
 * @param {string} php
 * @param {string} name
 * @returns {string}
 */
export function functionBody(php, name) {
  const start = php.indexOf(`function ${name}`);
  if (start < 0) return "";
  const brace = php.indexOf("{", start);
  if (brace < 0) return "";
  let depth = 0;
  for (let i = brace; i < php.length; i += 1) {
    if (php[i] === "{") depth += 1;
    else if (php[i] === "}") {
      depth -= 1;
      if (depth === 0) return php.slice(brace + 1, i);
    }
  }
  return "";
}

/**
 * Keys of the slug lists those functions own (`'login' => [...]`,
 * `'how-rankings-work' => $target`).
 *
 * @param {string} php
 * @returns {string[]}
 */
export function extractSlugListKeys(php) {
  const slugs = [];
  for (const name of SLUG_LIST_FUNCTIONS) {
    const body = functionBody(php, name);
    if (!body) continue;
    const re = /['"]([a-z0-9]+(?:-[a-z0-9]+)*)['"]\s*=>/g;
    let match;
    while ((match = re.exec(body))) {
      if (!SKIP_KEYS.has(match[1])) slugs.push(match[1]);
    }
  }
  return slugs;
}

/**
 * @param {string} php
 * @returns {string[]}
 */
export function extractPageSlugList(php) {
  const block = php.match(/\$hw_page_slugs\s*=\s*\[([\s\S]*?)\];/);
  if (!block) return [];
  const slugs = [];
  const re = /['"]([a-z0-9]+(?:-[a-z0-9]+)*)['"]/g;
  let match;
  while ((match = re.exec(block[1]))) slugs.push(match[1]);
  return slugs;
}

/**
 * @param {string} php
 * @returns {string[]}
 */
export function extractRewriteSlugs(php) {
  const slugs = [];
  if (/add_rewrite_rule\(\s*['"]\^collections\//.test(php)) slugs.push("collections");
  return slugs;
}

/**
 * @param {string} php
 * @returns {string[]}
 */
export function extractContentPostTypes(php) {
  const slugs = [];
  for (const name of ["story", "chapter"]) {
    const re = new RegExp(`register_post_type\\(\\s*['"]${name}['"]`);
    if (re.test(php)) slugs.push(name);
  }
  return slugs;
}

/**
 * Primary slug a manifest route stands for.
 *
 * @param {{id?: string, path?: string}} route
 * @returns {string}
 */
export function routeSlug(route) {
  if (route.id === "404") return "404";
  const pathOnly = String(route.path || "").split("?")[0];
  if (pathOnly === "/" || pathOnly === "") return "home";
  const parts = pathOnly.split("/").filter(Boolean);
  if (parts[0] === "story") return "story";
  if (parts[0] === "chapter") return "chapter";
  if (parts[0] === "studio" && parts[1] === "write") return "write";
  return parts[0] || "";
}

/**
 * @param {string} routePath
 * @returns {boolean}
 */
export function isCollectionSinglePath(routePath) {
  const pathOnly = String(routePath || "").split("?")[0];
  return /^\/collections\/[^/]+\/?$/.test(pathOnly);
}

/**
 * @param {string} root
 * @returns {{slug: string, source: string}[]}
 */
export function enumerateSource(root) {
  /** @type {Map<string, string>} */
  const found = new Map();
  const add = (slug, source) => {
    if (!slug || found.has(slug)) return;
    found.set(slug, source);
  };

  for (const [name, rel] of Object.entries(MODULES)) {
    const php = fs.readFileSync(path.join(root, rel), "utf8");
    for (const slug of extractPostNameLiterals(php)) add(slug, name);
    for (const slug of extractSlugListKeys(php)) add(slug, name);
    if (name === "Collections") {
      for (const slug of extractRewriteSlugs(php)) add(slug + "#rewrite", name + " rewrite");
    }
  }

  const functionsPhp = fs.readFileSync(path.join(root, FUNCTIONS_FILE), "utf8");
  for (const slug of extractPageSlugList(functionsPhp)) add(slug, "functions.php $hw_page_slugs");

  const postTypes = fs.readFileSync(path.join(root, POST_TYPES_FILE), "utf8");
  for (const slug of extractContentPostTypes(postTypes)) add(slug, "HearthWritePostTypes.php");

  add("home", "front page");
  add("explore", "explore");
  add("404", "404 template");

  return [...found.entries()]
    .map(([slug, source]) => ({ slug, source }))
    .sort((a, b) => a.slug.localeCompare(b.slug));
}

/**
 * @param {unknown} manifest
 * @param {{slug: string, source: string}[]} source
 * @param {{handoffShots: string | null}} options
 * @returns {string[]}
 */
export function validateManifest(manifest, source, options) {
  const problems = [];
  if (!Array.isArray(manifest)) {
    return ["manifest is not an array"];
  }

  const sourceSlugs = new Set(source.filter((row) => !row.slug.endsWith("#rewrite")).map((row) => row.slug));
  const wantsRewrite = source.some((row) => row.slug === "collections#rewrite");
  /** @type {Map<string, {id: string}[]>} */
  const covered = new Map();
  const ids = new Set();
  let sawCollectionSingle = false;

  manifest.forEach((route, index) => {
    const where = route && typeof route === "object" && route.id ? String(route.id) : `#${index}`;
    if (!route || typeof route !== "object") {
      problems.push(`${where}: entry is not an object`);
      return;
    }
    if (!route.id || typeof route.id !== "string") problems.push(`${where}: missing id`);
    else if (ids.has(route.id)) problems.push(`${route.id}: duplicate id`);
    else ids.add(route.id);

    if (!route.path || typeof route.path !== "string" || !route.path.startsWith("/")) {
      problems.push(`${where}: path must be an absolute example`);
    }
    if (!KINDS.has(route.kind)) problems.push(`${where}: kind must be public, account, or studio`);
    if (!Array.isArray(route.roles) || route.roles.length === 0 || route.roles.some((role) => !ROLES.has(role))) {
      problems.push(`${where}: roles must list guest, reader, and/or creator`);
    }

    const hasMockup = typeof route.mockup === "string" && route.mockup !== "";
    const hasReason = typeof route.noMockup === "string" && route.noMockup.trim() !== "";
    if (hasMockup === hasReason) {
      problems.push(`${where}: needs a mockup path or a noMockup reason, not both and not neither`);
    }
    if (hasMockup && (route.mockup.startsWith("/") || route.mockup.includes(".."))) {
      problems.push(`${where}: mockup must be relative to docs/design/clay-handoff/shots`);
    }
    if (hasMockup && options.handoffShots) {
      const shot = path.join(options.handoffShots, route.mockup);
      if (!fs.existsSync(shot)) problems.push(`${where}: mockup missing (${route.mockup})`);
    }

    if (route.frame === "standard") {
      if (route.frameReason) problems.push(`${where}: standard frame has no reason field`);
    } else if (route.frame === "fluid") {
      if (typeof route.frameReason !== "string" || route.frameReason.trim() === "") {
        problems.push(`${where}: fluid frame needs a reason`);
      }
    } else {
      problems.push(`${where}: frame must be "standard" or "fluid"`);
    }

    if (!Array.isArray(route.checks) || !route.checks.includes("route-manifest")) {
      problems.push(`${where}: checks must include route-manifest`);
    }
    const skip = typeof route.skipVisual === "string" ? route.skipVisual.trim() : "";
    const inVisual = Array.isArray(route.checks) && route.checks.includes("visual-clay-routes");
    if (skip && inVisual) problems.push(`${where}: skipVisual routes are not in the visual check`);
    if (!skip && !inVisual) problems.push(`${where}: missing visual-clay-routes or a skipVisual reason`);
    if (route.expectedStatus !== undefined && route.expectedStatus !== null) {
      const code = Number(route.expectedStatus);
      if (!Number.isInteger(code) || code < 200 || code > 599) {
        problems.push(`${where}: expectedStatus must be an HTTP status`);
      }
    }

    const slug = routeSlug(route);
    if (!covered.has(slug)) covered.set(slug, []);
    covered.get(slug).push(route);
    if (isCollectionSinglePath(route.path)) sawCollectionSingle = true;
  });

  for (const slug of sourceSlugs) {
    if (!covered.has(slug)) problems.push(`source slug not in manifest: ${slug} (${source.find((row) => row.slug === slug)?.source || ""})`);
  }
  for (const [slug, routes] of covered) {
    if (!sourceSlugs.has(slug)) {
      const idsFor = routes.map((route) => route.id).join(", ");
      problems.push(`manifest slug not in source: ${slug} (${idsFor})`);
    }
  }
  if (wantsRewrite && !sawCollectionSingle) {
    problems.push("source rewrite collections/{slug}/ has no manifest route");
  }

  return problems;
}

function handoffShotsDir(root) {
  const dir = path.join(root, "docs/design/clay-handoff");
  if (!fs.existsSync(dir)) return null;
  return path.join(dir, "shots");
}

function printTable(problems) {
  const width = Math.max(...problems.map((line) => line.length), 8);
  console.error("route-manifest FAIL");
  console.error("-".repeat(Math.min(width, 120)));
  for (const line of problems) console.error(line);
  console.error("-".repeat(Math.min(width, 120)));
  console.error(`${problems.length} problem${problems.length === 1 ? "" : "s"}`);
}

function main() {
  const list = process.argv.includes("--list");
  const source = enumerateSource(repoRoot);
  if (list) {
    for (const row of source) console.log(`${row.slug}\t${row.source}`);
    return;
  }
  const manifestPath = path.join(repoRoot, "infra/baselines/route-manifest.json");
  let manifest;
  try {
    manifest = JSON.parse(fs.readFileSync(manifestPath, "utf8"));
  } catch (error) {
    console.error(`route-manifest: cannot read ${manifestPath} (${error.message}).`);
    process.exit(2);
  }
  const shots = handoffShotsDir(repoRoot);
  if (!shots) {
    console.log("route-manifest: docs/design/clay-handoff is absent; mockup file check skipped.");
  }
  const problems = validateManifest(manifest, source, { handoffShots: shots });
  if (problems.length) {
    printTable(problems);
    process.exit(1);
  }
  const visual = manifest.filter((route) => !route.skipVisual).length;
  console.log(`route-manifest OK routes=${manifest.length} visual=${visual} source-slugs=${source.length}`);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  main();
}
