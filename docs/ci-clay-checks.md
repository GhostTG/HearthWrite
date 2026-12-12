# Clay CI checks

Workflow: [`.github/workflows/clay-checks.yml`](../.github/workflows/clay-checks.yml). It runs on every pull request into `develop`. It does not change the ESLint ratchet, the buildup baselines, or the room-guard allow-list. Nothing in this workflow is a required status check.

Job names, as GitHub reports them, if they are marked required later:

| Job | Status check name |
| --- | --- |
| `style-lint` | `HearthWrite clay checks / style-lint` |
| `bundle-budget` | `HearthWrite clay checks / bundle-budget` |
| `visual-clay` | `HearthWrite clay checks / visual-clay` |
| `route-manifest` | `HearthWrite clay checks / route-manifest` |
| `retired-tokens` | `HearthWrite clay checks / retired-tokens` |
| `visual-clay-routes` (matrix) | `HearthWrite clay checks / visual-clay-routes (1440)` |
| | `HearthWrite clay checks / visual-clay-routes (1920)` |
| | `HearthWrite clay checks / visual-clay-routes (2560)` |

None of these checks are required. The workflow does not edit branch protection.

## style-lint

`node infra/scripts/ci/style-lint.mjs`

Baseline: [`infra/baselines/style-lint.json`](../infra/baselines/style-lint.json). Counts may shrink. A growth fails. `--record` rewrites the colour and font counts and does not add version-suffix allowlist entries.

| Gate | Ratchet on current develop |
| --- | --- |
| Hex literals in component CSS | **2,911** across 90 files |
| `rgb()` / `rgba()` in component CSS | **2,062** across those files (4,973 colour literals in total) |
| Disallowed `font-family` names | **200** hits in 31 files |
| Version-suffixed paths | **6** allowlisted paths, listed below |

Component CSS is `frontend/src/**/*.css` and `wp-content/themes/kadence-child/CSS/**/*.css`, excluding `*.min.css`. Token files are excluded from the colour count: `frontend/src/tokens/`, `frontend/src/theme/packs.css`, `frontend/src/shared/h3/h3-tokens.css`, `CSS/tokens/`, `assets/room/dist/`, and the design-token, frontend-token, theme-pack, room-token, and reader-palette stylesheets. Fonts are counted in those token files too, because a disallowed family can hide behind a variable. Allowed families are Cormorant Garamond, Lora, and DM Sans, plus generic CSS fallbacks (`serif`, `sans-serif`, `monospace`, `system-ui`, `ui-serif`, `ui-sans-serif`, `ui-monospace`, `emoji`, `math`, and the other CSS generic keywords) and `var(--token)`.

The design handoff is `~/hw-design` (outside git on Tre's Linux PC) and is not in this scan.

Version-suffix allowlist (a new `-v2`, `-v3`, `_old`, `.bak`, `-old`, `-copy`, or `.orig` path fails):

| Path | Why it stays |
| --- | --- |
| `wp-content/themes/kadence-child/assets/design-kit-v2/` | Live author-dashboard atmosphere art. The directory name is the current kit. |
| `frontend/src/sections/collections/h3/collections-h3-v8.css` | Current Collections H3 stylesheet. |
| `infra/bin/hw-arena-migrate-v11.php` | Existing arena schema migration. |
| `infra/browser/shoot-collections-hover-v2.mjs` | Existing browser shoot helper. |
| `infra/browser/shoot-collections-hover-v3.mjs` | Existing browser shoot helper. |
| `design/assets/pipeline/py/build_home_v2.py` | Existing design-asset pipeline script. |

## bundle-budget

`node infra/scripts/ci/bundle-budget.mjs` after `npm run build` in `frontend/`.

Baseline: [`infra/baselines/island-gzip-budget.json`](../infra/baselines/island-gzip-budget.json). Gzip is Node `zlib.gzipSync` level 9. JS, CSS and the total cover the first-load graph (static imports, shared chunks counted once per island). `lazy` covers files reachable only through dynamic `import()`, so code-splitting shows up as its own number instead of disappearing into the total. All four are capped. A new island with no budget fails. Shrinks pass.

| Island | JS gzip | CSS gzip | Total | Lazy gzip |
| --- | ---: | ---: | ---: | ---: |
| collections | 85,460 | 26,837 | 112,297 | 0 |
| communities | 82,324 | 33,997 | 116,321 | 0 |
| explore | 97,482 | 39,047 | 136,529 | 0 |
| feed | 71,994 | 27,929 | 99,923 | 0 |
| home | 87,812 | 27,085 | 114,897 | 0 |
| library | 91,089 | 35,275 | 126,364 | 0 |
| messages | 68,360 | 26,339 | 94,699 | 0 |
| notifications | 64,030 | 12,087 | 76,117 | 0 |
| story-manager | 74,208 | 25,747 | 99,955 | 140,195 |
| weekly-prompt | 20 | 3,918 | 3,938 | 0 |

These are the island graphs only. The global child-theme CSS/JS stack is not in this budget.

## visual-clay

`node tests/visual/compare-clay.mjs`

Reference shots: `tests/visual/reference/`, three 1440×900 dark JPGs, **206,978 bytes** (about 202 KiB):

| File | Page |
| --- | --- |
| `login-dark-1440.jpg` | Log in |
| `about-dark-1440.jpg` | About |
| `404-dark-1440.jpg` | 404 |

The deterministic source is `tests/visual/fixtures/` (the easy clay HTML plus the stylesheets those pages link, 141,291 bytes). The job does not read `~/hw-design` (outside git on Tre's Linux PC) and does not boot WordPress. Locked shots are `tests/visual/reference/`. React islands (home, explore, library, and the rest) are not rendered here: they need a WordPress REST payload. Storybook is not a stand-in for the locked full-page shots, which include the nav and footer.

`shiny_home_r6_shared.css` sets `.wnav-logo svg` width only inside `max-width: 767px`. The harness injects `.wnav-logo svg{width:20px;height:auto}` and fails if the logo is not about 20px wide. Chromium also stretches any other viewBox SVG with no CSS width to its containing block, and these pages never set `.wnav-inner` to flex, so the harness pins the other nav marks and lays the bar out in one row. Theme woff2 files supply DM Sans, Cormorant Garamond, and Lora. Labels drawn with `--report` use DM Sans, then DejaVu Sans.

Mismatch is the fraction of 8×8 blocks whose mean per-channel delta exceeds 28, against a Playwright raster of the reference JPEG. Locked ratios, which may only shrink:

| Page | Mismatch |
| --- | ---: |
| login | 0.05 |
| about | 0.1392 |
| not-found | 0.0496 |

These three numbers are the GitHub-hosted runner's measurement of the current fixtures (Ubuntu font raster). A local run sits a few thousandths under them.

About is the loose ratio: the body matches the locked shot, and the remaining blocks are type edges against the JPEG. The logo width check is not part of that ratio.

## route-manifest

`node infra/scripts/ci/check-route-manifest.mjs`

The manifest is [`infra/baselines/route-manifest.json`](../infra/baselines/route-manifest.json). One entry per public, account, and Studio route: id, a concrete path, kind, the roles it renders for (`guest`, `reader`, `creator`), a mockup path relative to `docs/design/clay-handoff/shots` or a `noMockup` reason, and a frame (`standard` is the 1344 centred band; `fluid` names why, which today is the Explore shelf). `checks` lists `route-manifest` and either `visual-clay-routes` or `skipVisual`.

The script does not boot WordPress. It reads page slugs out of the theme: `post_name` literals, the slug lists inside `hw_auth_ensure_pages`, `hw_launch_pages_catalog`, `hw_launch_retired_slug_redirects`, and `hw_legal_ensure_pages`, `$hw_page_slugs` in `functions.php`, the collections rewrite, and the `story` and `chapter` post types, plus home, explore, and 404. It fails when a source slug is missing from the manifest, a manifest slug is gone from source, an entry has neither a mockup nor a `noMockup` reason, or (when `docs/design/clay-handoff` is present) a mockup file is missing. When that directory is absent the file check is skipped and the script says so. `--list` prints the slugs it found.

`node --test infra/scripts/ci/check-route-manifest.test.mjs` covers the enumerator.

Contests and for-authors stay in the manifest with `noMockup` and `skipVisual` set to `product decision pending (Tre)`. The visual job does not open them.

## retired-tokens

`node infra/scripts/ci/lint-retired-tokens.mjs`

Baseline: [`infra/baselines/retired-tokens.json`](../infra/baselines/retired-tokens.json). This is a new baseline of the tree on the day the guard was added, not a raised cap. Counts may only shrink. A file that is not listed may not introduce a count. A category that was already at zero has no row; any hit fails. `--record` rewrites the counts. Do not use it to hide a regression. `style-lint.mjs` keeps its own font ratchet and is not part of this file.

Scanned: child-theme CSS, PHP, and JS except `*.min.*`, `assets/fonts`, and the gitignored Vite build in `app/`, plus `frontend/src`. `app/` is produced by `npm run build` and is already covered as source.

| Category | On the day the guard was added |
| --- | ---: |
| `--hw-fe-*` custom properties | 585 across 51 files |
| Playfair Display as the first family | 27 |
| IBM Plex as the first family | 12 |
| System font as the first family (`-apple-system`, `BlinkMacSystemFont`, `Segoe UI`, `Roboto`, `Helvetica`, `Arial`, `system-ui`) | 0 (any hit fails) |
| `hw-story-book*` | 135 |
| `hw-stories-shelf-*` | 11 |
| `hw-room-lamp*` | 1 |
| `hw-lamp*` | 0 (any hit fails) |
| `hw-room` | 283 |
| `hw-room-root` | 6 |
| `hw-room-owned` | 0 (any hit fails) |

Only the first family of a `font-family` or `font` shorthand counts. A later fallback does not. CSS variables such as `--hw-room-lamp-*` are not classes. The class list is in the script header.

## visual-clay-routes

`node tests/visual/clay-routes.mjs` after `bash infra/scripts/ci/boot-clay-ci-wp.sh`.

This job boots a disposable WordPress and walks every manifest route that is not `skipVisual`. It does not diff pixels against the handoff. The checks, per route, role, scheme (`dark` and `light` via `localStorage` `hw:sitePalette`), and viewport (1440×900, 1920×1080, 2560×1440, one viewport per matrix job):

- HTTP status is below 400, or the manifest `expectedStatus` (the 404 route, `/quest-board/`, and `/creators/`).
- The chapter reader paints from `hw:readerTheme`, not `hw:sitePalette` (ember, the default, is the dark scheme). The walker sets `hw-reader-theme-dark` or `hw-reader-theme-light` to match the scheme under test. Other pages still read `hw:sitePalette`.
- The browser did not land on `/login/` or `/register/` unless that is the route.
- No uncaught page error.
- `document.scrollWidth` is at most the viewport width.
- Every visible text node's first font-family is DM Sans, Cormorant Garamond, or Lora. The only exclusions are `#wpadminbar`, `.skip-link`, and the chapter reader's font-picker samples `.hw-rd-font__aa`.
- No visible Kadence entry title (`h1.entry-title` or `.entry-header`).
- Page ground is flat: the PNG pixel at x=2 and y in {200, 600, height−200} matches computed `--room` for that scheme, within 6 codes per channel. One code is Chromium's PNG of a flat CSS color versus `getComputedStyle`. A few more are the clay tray drop shadow (`--raised`, 40px blur), which reaches x=2 and the bottom sample on a short page. A wrong canvas (white, the old espresso body, Kadence's gray) is still tens of codes away and fails. Samples that fall inside a profile banner (`.pf-banner`, `.pf-scene`, `.pf3-banner`, `.hw-profile__banner`) are skipped. The PNG is sampled before the JPEG is written.
- The 1344 centred frame is not asserted. `--gx` paints that band as padding on different elements per page (`.W` on Home, a padded shell on Settings and Studio). Kadence's `main.wrap` is the full viewport, Library has no 1344 box, and Story's columns sit nearer 1308. Measuring the widest direct child of `[data-hw-page]` or `main` reports the viewport, so the check is omitted rather than widened.

Non-GET requests are aborted. One browser covers the viewport. Each role and scheme gets a new context, and each route gets a new page that is closed when the route finishes. A transport error (closed target, `net::ERR_*`, connection reset, navigation timeout) is retried once. A failed check is not. Screenshots are uploaded as JPEG quality 60, kept 7 days (`clay-routes-1440`, `clay-routes-1920`, `clay-routes-2560`). The job uses no repository secret. It downloads WordPress, the Kadence parent, Pods, and wp-cli from their public hosts, then runs `npm run build` so island CSS (the Weekly Prompt shell among them) is present. `app/` is gitignored and is produced on the runner.

Build the frontend first (`npm run build` in `frontend/`) so `app/` exists. Local rehearsal uses the same boot script against a throwaway MariaDB, not the site database:

```bash
bash infra/scripts/ci/boot-clay-ci-wp.sh
bash infra/scripts/ci/boot-clay-ci-wp.sh --serve
```

Set `HW_CI_DB_PORT` (3399 on a local rehearsal; the Actions service uses 3306), `HW_CI_WP_DIR`, and `HW_CI_SITE_URL=http://127.0.0.1:8080`. Outside GitHub Actions the script refuses port 3306. Then, with `HW_CI_AUTH_DIR` pointing at the directory the boot printed:

```bash
HW_CLAY_VIEWPORT=1440 node tests/visual/clay-routes.mjs
```

`HW_CLAY_VIEWPORT` is 1440, 1920, or 2560. `--serve` is a foreground `php -S` and belongs in the same shell step as the walker.
