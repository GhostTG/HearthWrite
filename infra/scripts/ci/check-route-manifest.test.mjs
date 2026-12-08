import assert from "node:assert/strict";
import test from "node:test";
import {
  extractContentPostTypes,
  extractPageSlugList,
  extractPostNameLiterals,
  extractRewriteSlugs,
  extractSlugListKeys,
  functionBody,
  isCollectionSinglePath,
  routeSlug,
  validateManifest,
} from "./check-route-manifest.mjs";

const AUTH = `
function hw_auth_ensure_pages() {
    $defs = [
        'login' => ['title' => 'Log in', 'shortcode' => '[hearthwrite_login]'],
        'register' => ['title' => 'Create account', 'shortcode' => '[hearthwrite_register]'],
    ];
    foreach ($defs as $slug => $def) {
        wp_insert_post(['post_name' => $slug]);
    }
}
function hw_auth_fields() {
    return ['email' => 'Email', 'password' => 'Password'];
}
`;

const LAUNCH = `
function hw_launch_pages_catalog() {
    return [
        'about' => ['title' => 'About', 'content' => ''],
        'guidelines' => ['title' => 'Guidelines', 'content' => ''],
    ];
}
function hw_launch_retired_slug_redirects() {
    return [
        'how-rankings-work' => $discovery,
        'migrate-from-royal-road' => $import,
    ];
}
`;

test("slug lists stay inside the page-definition functions", () => {
  assert.deepEqual(extractSlugListKeys(AUTH).sort(), ["login", "register"]);
  assert.equal(functionBody(AUTH, "hw_auth_fields").includes("email"), true);
  assert.deepEqual(extractSlugListKeys(LAUNCH).sort(), [
    "about",
    "guidelines",
    "how-rankings-work",
    "migrate-from-royal-road",
  ]);
});

test("post_name literals, page slug list, rewrites, and post types", () => {
  assert.deepEqual(extractPostNameLiterals(`'post_name' => 'studio', "post_name" => "wallet"`), [
    "studio",
    "wallet",
  ]);
  assert.deepEqual(
    extractPageSlugList(`$hw_page_slugs = [\n        'studio', 'explore', 'job-board',\n    ];`),
    ["studio", "explore", "job-board"],
  );
  assert.deepEqual(
    extractRewriteSlugs(`add_rewrite_rule('^collections/([^/]+)/?$', 'index.php?hw_collection_slug=$matches[1]', 'top');`),
    ["collections"],
  );
  assert.deepEqual(extractContentPostTypes(`register_post_type('story', []); register_post_type('chapter', []);`), [
    "story",
    "chapter",
  ]);
});

test("route slugs and collection singles", () => {
  assert.equal(routeSlug({ id: "home", path: "/" }), "home");
  assert.equal(routeSlug({ id: "404", path: "/no-such-page-ci/" }), "404");
  assert.equal(routeSlug({ id: "story", path: "/story/ci-lantern/" }), "story");
  assert.equal(routeSlug({ id: "chapter-reader", path: "/chapter/ci-first-light/" }), "chapter");
  assert.equal(routeSlug({ id: "write", path: "/studio/write/" }), "write");
  assert.equal(routeSlug({ id: "studio-stories", path: "/studio/?hw_dashboard=stories" }), "studio");
  assert.equal(isCollectionSinglePath("/collections/strongest-fans/"), true);
  assert.equal(isCollectionSinglePath("/collections/"), false);
});

test("validate reports the four manifest failures", () => {
  const source = [
    { slug: "about", source: "LaunchPages" },
    { slug: "studio", source: "AuthorDashboard" },
    { slug: "collections", source: "functions.php" },
    { slug: "collections#rewrite", source: "Collections rewrite" },
    { slug: "home", source: "front page" },
    { slug: "404", source: "404 template" },
  ];
  const manifest = [
    {
      id: "about",
      path: "/about/",
      kind: "public",
      roles: ["guest"],
      mockup: "missing.jpg",
      noMockup: null,
      frame: "standard",
      checks: ["route-manifest", "visual-clay-routes"],
    },
    {
      id: "ghost",
      path: "/gone/",
      kind: "public",
      roles: ["guest"],
      mockup: null,
      noMockup: null,
      frame: "standard",
      checks: ["route-manifest", "visual-clay-routes"],
    },
  ];
  const problems = validateManifest(manifest, source, { handoffShots: "/no/such/shots" });
  assert.ok(problems.some((line) => line.includes("source slug not in manifest: studio")));
  assert.ok(problems.some((line) => line.includes("manifest slug not in source: gone")));
  assert.ok(problems.some((line) => line.includes("needs a mockup path or a noMockup reason")));
  assert.ok(problems.some((line) => line.includes("mockup missing")));
  assert.ok(problems.some((line) => line.includes("collections/{slug}")));
});

test("missing handoff directory does not check mockup files", () => {
  const source = [{ slug: "about", source: "LaunchPages" }];
  const manifest = [
    {
      id: "about",
      path: "/about/",
      kind: "public",
      roles: ["guest", "reader", "creator"],
      mockup: "not-on-disk.jpg",
      noMockup: null,
      frame: "standard",
      checks: ["route-manifest", "visual-clay-routes"],
    },
  ];
  const problems = validateManifest(manifest, source, { handoffShots: null });
  assert.equal(problems.some((line) => line.includes("mockup missing")), false);
  assert.deepEqual(problems, []);
});
