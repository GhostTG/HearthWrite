# Clay CI checks

Workflow: [`.github/workflows/clay-checks.yml`](../.github/workflows/clay-checks.yml). It runs on every pull request into `develop`. It does not change the ESLint ratchet, the buildup baselines, or the room-guard allow-list. Nothing in this workflow is a required status check.

Job names, as GitHub reports them, if they are marked required later:

| Job | Status check name |
| --- | --- |
| `style-lint` | `HearthWrite clay checks / style-lint` |
| `bundle-budget` | `HearthWrite clay checks / bundle-budget` |
| `visual-clay` | `HearthWrite clay checks / visual-clay` |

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

`docs/design` is not scanned. It is leaving the repo.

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

The deterministic source is `tests/visual/fixtures/` (the easy clay HTML plus the stylesheets those pages link, 141,291 bytes). The job does not read `docs/design` and does not boot WordPress. React islands (home, explore, library, and the rest) are not rendered here: they need a WordPress REST payload. Storybook is not a stand-in for the locked full-page shots, which include the nav and footer.

`shiny_home_r6_shared.css` sets `.wnav-logo svg` width only inside `max-width: 767px`. The harness injects `.wnav-logo svg{width:20px;height:auto}` and fails if the logo is not about 20px wide. Chromium also stretches any other viewBox SVG with no CSS width to its containing block, and these pages never set `.wnav-inner` to flex, so the harness pins the other nav marks and lays the bar out in one row. Theme woff2 files supply DM Sans, Cormorant Garamond, and Lora. Labels drawn with `--report` use DM Sans, then DejaVu Sans.

Mismatch is the fraction of 8×8 blocks whose mean per-channel delta exceeds 28, against a Playwright raster of the reference JPEG. Locked ratios, which may only shrink:

| Page | Mismatch |
| --- | ---: |
| login | 0.05 |
| about | 0.1392 |
| not-found | 0.0496 |

These three numbers are the GitHub-hosted runner's measurement of the current fixtures (Ubuntu font raster). A local run sits a few thousandths under them.

About is the loose ratio: the body matches the locked shot, and the remaining blocks are type edges against the JPEG. The logo width check is not part of that ratio.
