# Site speed plan

Plain-language plan and progress log for making hearthwrite.com faster.

Live shape (Tre, 2026-10-12): WordPress and Kadence on a DigitalOcean droplet, PHP 8.3.6 with OPcache already on, MariaDB 10.11.14, Cloudflare in front of the domain. `SCRIPT_DEBUG` is off, so the child theme serves `.min.css` / `.min.js` siblings (`kchw_hw_serve_minified_asset` in `functions.php`).

## Completed in the responsiveness & hygiene pass

The repo-side and local-parity performance pass has been implemented and verified locally (`160/160` PHPUnit, `18/18` `hw-infra.php perf` checks, `0` live HTTP `debug.log` errors, ~3×–10× faster local TTFBs):

- **Guest & CDN cache restoration (`PHP/core/*`, `PHP/discovery/*`):**
  - Added read-only `hw_peek_user_or_guest_key()` and updated rate-limiting and homepage continue-reading checks so passive public `GET` REST calls never mint `Set-Cookie: hw_guest_key`.
  - Added `Cache-Control: public, max-age=60, stale-while-revalidate=300` (300s/600s on `/explore/filters`, 30s/60s on public social `GET`s) and `X-HW-Cache: HIT` on anonymous `/hw/v1/home`, `/hw/v1/explore/stories`, and `/hw/v1/collections` (`private, no-store` for logged-in/personalized responses).
  - Skipped `wp_options` transient rate-limit writes on public cacheable discovery `GET`/`HEAD` routes when no external object cache is active.
  - Consolidated legacy non-autoloaded `init` flags into autoloaded `hw_boot_flags`, guarded `*_ensure_page()` checks to admin/missing-ID paths, and memoized `hw_table_exists()` — cutting `wp-load.php` boot queries from `108` down to `~60` (theme portion `54 -> 15`).
- **Home, Library, Tracking, Explore, Collections & Social SQL fixes:**
  - **Home:** Batch-primed stories, postmeta, terms, thumbnails, and authors (`hw_discovery_prime_story_caches()`) across H3, O3, Rising Writers, and Most Boosted; warm `GET /hw/v1/home` dropped from `338q` to `0–2q` (`4–9ms`).
  - **Chapter Tracking & Reader:** Decoupled synchronous bounce/discovery recalculations from chapter open/scroll/complete/time pings into a dirty-story queue processed on a 15-min cron; raised reader heartbeat `15s -> 45s` with `navigator.sendBeacon` + `fetch(keepalive)` and `document.prerendering` guards; shared `hw_story_get_chapter_meta_rows()` (without `post_content`) across Story Hero, Clay TOC, and Chapter Reader.
  - **Library:** Replaced chapter `post_content` word-count N+1 loops with `SUM(CAST(pm.meta_value AS UNSIGNED))` over `hw_chapter_word_count`, added 5-min per-reader weekly-stats caching, and batch-primed cards/activity history.
  - **Explore & Collections:** Replaced correlated `wp_postmeta` sort subqueries with `LEFT JOIN` + `GROUP BY`, added 90s guest transient caching on `/hw/v1/explore/stories` and 120s public catalog caching + H3 batch priming on `/hw/v1/collections`, and added lightweight REST/AJAX module skipping in `functions.php`.
  - **Social, GlobalNav & Cosmetics:** Added `IN (...)` batch preloading (`HearthWriteSocialPostsBatch.php`), added `/hw/v1/social/feed-sidebar` to collapse the 6-request Feed sidebar waterfall (with `AbortController` + SWR caches across Feed, Explore, and Messages), and added 60s/5-min caching for GlobalNav bell/creator counts and equipped cosmetics.
- **CSS `@import` bundling, assets & paint/compositing:**
  - Switched `frontend/scripts/minify-theme.mjs` to `esbuild` CSS bundling so all `90/90` top-level `CSS/*.min.css` files ship with `0` runtime `@import` waterfall chains.
  - Removed the `IBMPlexSans` `"DM Sans"` font hijack, dequeued `kadence-google-fonts`, removed `via.placeholder.com` fallbacks, added `priority` + explicit `width`/`height` on above-the-fold covers, added `content-visibility: auto` on long shelves/lists, and toned down fixed mobile `backdrop-filter` blur.
- **Lazy `reader-atlas`, `modulepreload`, INP & responsive unification (`720px -> 767px`):**
  - Switched `reader-atlas` on Story/Chapter pages to on-demand lazy loading and split `AtlasCanvas` into dynamic per-preset `import()` chunks (cutting eager `reader-atlas` JS by `77.4%`, `336 KB -> 76 KB`).
  - Added `<link rel="modulepreload" crossorigin>` emission for Vite island entries and transitive static chunks in `HearthWriteFrontendAssets.php`.
  - Deferred and route-scoped Badge JS, eliminated Story Manager keystroke full-editor re-renders (`useEditorState` + debounced word count), removed permanent `200ms` idle polling in `HearthWriteChapterReader.js`, and consolidated scroll listeners.
  - Unified phone breakpoints from `720px` to `767px` across theme CSS, React islands, and JS, and added `>=44px` mobile touch hit aprons.
- **Database Migration `0019`:**
  - Added idempotent `infra/migrations/0019-drop-redundant-indexes.php` (and synced installer DDL) to drop confirmed duplicate and redundant leftmost-prefix indexes across `wp_hw_*` tables without altering core WordPress tables.
- **HTTP compression, static caching & local XAMPP/DB hygiene:**
  - Updated `.htaccess` with `<IfModule mod_deflate.c>` + `<IfModule mod_filter.c>` compression (HTML, CSS, JS, JSON, SVG, XML, fonts) and `<IfModule mod_expires.c>` + `<IfModule mod_headers.c>` `Cache-Control: public, max-age=31536000, immutable, no-transform` for versioned static assets (preserving `# BEGIN WordPress`).
  - Added guarded `WP_MEMORY_LIMIT` (`'256M'`) and `WP_POST_REVISIONS` (`5`) in `wp-config.php`.
  - Enabled `deflate_module`, `expires_module`, and `filter_module` in local XAMPP `httpd.conf` (takes effect on next Apache restart) and raised `max_allowed_packet` `1M -> 32M` in `my.ini` (leaving `innodb_log_file_size` untouched while MariaDB is running).
  - Deactivated unused WPCode Lite (`insert-headers-and-footers`, verified `0` published `wpcode` posts), dropped `27` confirmed orphan plugin tables (`wp_wf*`, `wp_wfls*`, `wp_e_events`, `wp_post_views`, freeing `8.50 MB`), deleted `8` orphan `wp_options`, and purged `237` expired transients locally after taking a verified `mysqldump` backup.

## Production Droplet / Cloudflare Ops Checklist (Remaining)

> **Automation:** Steps 2–5 below are scripted in [`infra/scripts/prod-speed-ops.sh`](../../infra/scripts/prod-speed-ops.sh) (supports `--dry-run` and `--apply` with automatic `mysqldump` backup first).

These server-side items require Tre’s DigitalOcean droplet or Cloudflare dashboard access and were intentionally **not** touched from the local workspace:

1. **Cloudflare static asset caching & image optimization:**
   - Add Cloudflare cache rules for versioned static files under `/wp-content/themes/`, `/wp-content/uploads/`, and `/wp-includes/` (do **not** cache HTML or `admin-ajax.php` in this step).
   - Confirm origin serves `.htaccess` `Cache-Control: public, max-age=31536000, immutable, no-transform` and `gzip`/`Brotli` compression (`mod_deflate`, `mod_expires`, `mod_headers`, `mod_filter` enabled on Apache, or equivalent nginx config).
   - Enable Cloudflare Polish / Image Resizing for WebP/AVIF delivery on uploaded covers (Imagick is not installed on the droplet).
2. **Enable Redis persistent object cache (`WP_CACHE=true`):**
   - Install/verify Redis + drop-in `object-cache.php` on the droplet and set `WP_CACHE=true` in production `wp-config.php` so transients (`hw_home_snapshot_v1`, discovery/social guest caches, platform stats) and autoloaded options stay in RAM.
   - Verify snapshot build locks still behave atomically under Redis (`docs/wordpress-architecture.md`).
3. **Disable visitor-triggered WP-Cron (`DISABLE_WP_CRON=true`):**
   - Set `define( 'DISABLE_WP_CRON', true );` in production `wp-config.php` and configure a system crontab every 1–5 minutes running `wp cron event run --due-now` (or `curl -s https://hearthwrite.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1`) so dirty-story tracking rollups and snapshot jobs never delay reader requests.
4. **Deactivate WPCode Lite & prune orphan DB bloat on production:**
   - Take a verified `mysqldump` backup on the droplet first.
   - Verify `0` published `wpcode` posts in production `wp_posts`, then deactivate `insert-headers-and-footers/ihaf.php`.
   - Drop confirmed orphan tables (`wp_wf*`, `wp_wfls*`, `wp_e_events`, `wp_post_views`), remove confirmed orphan `wp_options` (`elementor_remote_info_library`, `simpletags`, `taxopress_*`, `fs_accounts`, `ogma_blog_google_font`), and purge expired transients.
5. **Apply Migration `0019` & production runtime config:**
   - Run HearthWrite’s migration runner on production to apply `infra/migrations/0019-drop-redundant-indexes.php` (re-run once to confirm clean no-op).
   - Confirm production `wp-config.php` sets `WP_MEMORY_LIMIT` (`256M`) and `WP_POST_REVISIONS` (`5`), and schedule `innodb_log_file_size` tuning (e.g. `64M`) only during a clean MariaDB cold restart window (never edit redo log size on a hot server without clean shutdown).
6. **Live measurement & Room perf gate (`ROOM_PERF_MODE=enforced`):**
   - Run Lighthouse (logged out, mobile + desktop) on `/`, `/explore/`, a story page, and a chapter page, plus the Room Playwright harness against production/staging with `ROOM_PERF_MODE=enforced` to close the perf half of G-P0.
   - Use those live traces to decide whether follow-up font-weight splitting or nonce-audited logged-out HTML edge caching is still warranted.

## Historical baseline & architecture reference (2026-10-12)

Sizes below are uncompressed bytes on disk in this repo, measured 2026-10-12 before the pass above. Gzip or Brotli on the wire is smaller. Kadence’s parent `style.css` and the React production bundles were measured separately on build/droplet.

## What the XAMPP run is, and is not

On `d97ec6cc` the local harness was 42 pass / 26 fail. Every failure was LCP between 2540 ms and 12900 ms. Three story looks also had CLS 0.06. Contrast, focus, axe, and reduced-transparency blur passed. Flag-off was 28/28 against the `724d4bd1` baselines.

Those LCP numbers are a local PHP box with no CDN and a cold browser. They are not hearthwrite.com. After this PR, LCP (≤ 2500 ms) and CLS (≤ 0.05) **warn and record** on localhost, 127.0.0.1, and ::1. They **fail the run** on any other host. `ROOM_PERF_MODE=advisory` or `enforced` overrides the host. DOM-node and filtered-element budgets always fail.

The production-like run (same matrix, `ROOM_PERF_MODE=enforced`, which is the default off localhost) is the follow-up that closes the perf half of G-P0.

## Do this before changing the site

Real LCP and CLS come from a browser that loads the live URL, not from XAMPP.

1. **Lighthouse on the live site**, logged out, in a private window, mobile and desktop. Pages: `/` (home), one story, `/explore/` (or the Explore page), one chapter. Run each twice. Record LCP element, LCP time, CLS, TTFB, and the transfer size of CSS, JS, fonts, and images. Do one pass with `?hw_room=1` and one without, as an admin, the way the Room plan’s §6.3 describes.
2. **Harness on a non-localhost URL.** Point the Room Playwright base URL at staging or production and leave `ROOM_PERF_MODE` unset (enforced). Advisory warnings from XAMPP are the record; this run is the gate.
3. **Query counts.** `php infra/bin/hw-infra.php perf` against `infra/baselines/query-budgets.json`. The ceilings are loose (homepage shortcode 250, explore 200, story hero 250, chapter reader payload 150). A passing probe does not mean the page is cheap. Record the actual counts.
4. **What the browser actually downloads.** View-source or the Network panel on home, story, and explore. Count stylesheets and scripts. Note which font files transferred (a `@font-face` rule does not download until something paints that family, unless it is preloaded). Note `Cache-Control` on the HTML document versus on `/wp-content/themes/...`.

OPcache is already on. Do not spend a pass “turning OPcache on.”

## What every front page already ships

`functions.php` (priority 5 and the shared enqueue) plus `hw_global_nav_enqueue_assets()` load these on any page that renders the global nav. Live serves the `.min` size.

| Asset | Min size | Role |
|---|---:|---|
| Kadence parent `style.css` | not in this repo | Parent theme. Measure on the droplet. |
| `HearthWriteDesignTokens.min.css` | 14.6 KB | Tokens |
| `HearthWriteFrontendTokens.min.css` | 2.1 KB | Frontend tokens |
| `HearthWriteThemePacks.min.css` | 27.4 KB | Packs |
| `HearthWriteControls.min.css` | 10.4 KB | Buttons, chips, inputs |
| `HearthWriteFonts.min.css` | 7.8 KB | 24 `@font-face` rules, all `font-display: swap` |
| `HearthWriteGlobalNav.min.css` | 75.1 KB | Nav |
| `HearthWritePhone.min.css` | 34.7 KB | Phone layout, on every nav page |
| `HearthWriteGlobalNav.min.js` | 19.9 KB | Nav, footer |
| `HearthWriteToast.min.js` | 2.8 KB | Toast |
| `HearthWriteTextareaAutogrow.min.js` | 1.3 KB | Autogrow |

Child CSS that is always on is about **172 KB** minified before Kadence and before the page sheet. Child JS that is always on is about **24 KB** minified. The child theme holds 112 CSS files (3455 KB source+min) and 68 JS files (1136 KB). Most of that is not on a given page. The problem is the shared set plus one heavy page sheet.

Fonts on disk: 14 woff2 files, 531 KB. Families in `HearthWriteFonts.css`: DM Sans, Lora, Playfair Display, Source Serif 4, and Cormorant Garamond. The largest single file is Source Serif 4 at 119.5 KB. Cormorant is not painted until `html[data-hw-room="1"]`, and `hw_room_preload_cormorant()` preloads only the 600 Latin file when the Room flag is on. Kadence’s Google Fonts handles are dequeued, and any leftover `fonts.googleapis.com` stylesheet is switched to `media="print"` so it does not block first paint.

Page sheets (minified, only on that surface):

| Page | Extra CSS | Extra JS | Extra requests |
|---|---:|---:|---|
| Home, PHP shortcode | Homepage 98.5 KB, plus side panels 2.2 KB when the hearth plate is on | — | HTML is `Cache-Control: no-store` while side panels are active |
| Home, React flag | Shell 2.1 KB. The app bundle is **not in this checkout** (`frontend/dist` and `app/` are absent) | Boot script | `GET hw/v1/home` and `GET hw/v1/home/spine`. PHP homepage CSS is dequeued |
| Explore, PHP | Homepage 98.5 KB + Explore 55.2 KB | Explore 41.1 KB | `GET hw/v1/explore/filters`, `GET hw/v1/explore/stories`, `admin-ajax.php` for interactions |
| Story | Story page 118.3 KB | Story frontend 30.1 KB, **in the head** with `defer` | `admin-ajax.php` (`hw_story_nonce`) for lists and art |
| Chapter | Reader 69.5 KB | Reader 85.4 KB + discussion 5.1 KB, in the footer | `admin-ajax.php` plus `hearthwrite/v1/chapter-reader/` |

Explore filters send `Cache-Control: public, max-age=300`. Explore stories send `public, max-age=60` for guests and `private, no-store` when logged in (`HearthWriteExplore.php`). The homepage list is the option `hw_home_snapshot_v1`, not an `ORDER BY` on each view (`docs/homepage-architecture.md`). Card HTML still hydrates each id through `hw_home_get_story_card_data()` at request time. Platform stats use the transient `hw_home_platform_stats_v2` (15 minutes).

There is no critical-CSS build. Stylesheets in the head are render-blocking. There is no Redis or Memcached in the repo; `docs/wordpress-architecture.md` says an object cache is not assumed, so transients land in MariaDB `wp_options`. Cloudflare APO is not configured in this repo.

Images: many covers use `loading="lazy"`. Three are eager and can become the LCP element: the hearth flanks plate (`functions.php`, `loading="eager"`), the welcome hearth (`fetchpriority="high"`), and the continue-reading cover (`HearthWriteHomepageRender.php`). No sitewide WebP or AVIF pipeline is in the theme.

## Prioritized work

Impact is on real-user LCP / TTFB for logged-out readers of home, story, explore, and chapter. Effort is the size of the change, not a calendar. “Tre” means the droplet, Cloudflare, or `wp-config.php` on the server.

### 1. Measure, then stop guessing

- **What:** Do the four checks above and write the numbers next to this list. Until that exists, later items are ordered by what the repo makes likely, not by a proven bottleneck.
- **Impact:** None by itself. It decides which of the items below are worth doing.
- **Effort:** Small. One Lighthouse pass and one `hw-infra.php perf` run.
- **Risk:** Low. Read-only.
- **Tre:** Yes for anything on the droplet (query probe, parent CSS size, React `app/` bundle size). Lighthouse against the public URL does not need SSH.

### 2. Cache static files at Cloudflare

- **What:** Long cache for versioned files under `/wp-content/themes/`, `/wp-content/uploads/` images, and `/wp-includes/` static assets. The child theme already cache-busts with `filemtime` on the `.min` file, so a long TTL is safe. Do **not** cache HTML in this step.
- **Impact:** High for repeat views and for every CSS, JS, and font request. First visit still pays the bytes; later visits and other pages should not.
- **Effort:** Small. Cloudflare cache rules. Confirm the origin sends a cacheable `Cache-Control` on those file types (nginx/Apache, not WordPress).
- **Risk:** Low if HTML and `admin-ajax.php` are excluded. A stale CSS file is fixed by the query string already on the URL.
- **Tre:** Yes. Cloudflare dashboard and the droplet’s web server.

### 3. Cut the font download to what the first screen uses

- **What:** On home, story, and explore, record which woff2 files the browser actually fetches. Stop the first paint from waiting on families that only appear below the fold or in a pack the user has not selected. Keep `font-display: swap`. Do not preload Cormorant except when the Room flag is on (that preload already exists). If several weights of Playfair, Lora, and Source Serif 4 all transfer on a logged-out home view, drop the unused weights from the stylesheet that every page loads, or split faces so a page only declares the ones it paints.
- **Impact:** High when more than one large face is on the critical path. Source Serif’s Latin file alone is 119.5 KB. Low if the Network panel shows only one small face.
- **Effort:** Small to medium. CSS split plus a check that packs still resolve.
- **Risk:** Medium. A missing face falls back to Georgia or the next stack and can shift text (CLS). Measure CLS after the change.
- **Tre:** No, unless the live Network panel is the only way to see which faces transfer.

### 4. Stop shipping desktop-unused and below-the-fold CSS on the first paint

- **What:** `HearthWritePhone.min.css` (34.7 KB) is enqueued on every nav page, including desktop. Story pages add 118.3 KB of render-blocking CSS. Explore adds homepage + explore (about 154 KB min) on top of the shared 172 KB. There is no critical-CSS step in the repo.
- **First cut:** Load the phone sheet with a `media` query (or equivalent) so desktop does not block on it. Confirm the story sheet is not pulled onto pages that are not stories.
- **Second cut:** Inline the small set of rules that paint the header and the LCP element, and load the rest without blocking. Do this only after item 1 names the LCP element.
- **Impact:** High on LCP if CSS is what Lighthouse calls out. Medium if the wait is TTFB or an image.
- **Effort:** Medium. The phone-sheet change is smaller than a critical-CSS pipeline.
- **Risk:** Medium. A late phone sheet can flash the desktop layout on a real phone. Critical CSS that drifts from the full sheet causes a flash of unstyled content.
- **Tre:** No for the theme change. Yes to confirm Cloudflare still caches the split files (item 2).

### 5. Make the LCP image intentional

- **What:** Lighthouse will name the LCP element. Likely candidates already in markup: the hearth flanks plate (`loading="eager"`), the welcome hearth (`fetchpriority="high"`), or a story cover. Give that one image explicit width and height, a compressed size, and `fetchpriority="high"`. Leave other covers on `loading="lazy"`.
- **Formats:** The theme does not generate WebP or AVIF. Prefer Cloudflare image resizing / Polish for uploads, so authors keep uploading the files they already upload. Imagick is **not** installed on the droplet (gd is). A PHP conversion pipeline would be GD-only and is the worse option.
- **Impact:** High when LCP is an image. The local CLS 0.06 on three story looks is a reason to check width/height on the story hero, on the production-like run, before restyling.
- **Effort:** Small for attributes and Cloudflare. Medium if covers need new sizes stored in WordPress.
- **Risk:** Low for lazy-load and dimensions. Medium if a transform strips a cover the reader expects.
- **Tre:** Yes for Cloudflare images. No for markup attributes.

### 6. Logged-out HTML cache, only after nonces are safe

- **What:** PHP home, Explore, and Collections send `Cache-Control: no-store` from `template_redirect` while `kchw_hw_side_panels_active()` is true. React home turns that path off, so React HTML is not forced to `no-store` by this hook. A full-page cache of either kind is unsafe while the HTML contains `hw_story_nonce`, a `wp_rest` nonce, or the guest cookie `hw_guest_key`. The Room lamp also varies by time of day (plan R-24), so a cached Room page can show the wrong hour.
- **Safe shape:** Cache anonymous HTML only for routes whose HTML has no nonce and no per-user block. Everything else stays dynamic. Cloudflare APO is a product that caches HTML at the edge; do not turn it on until this split exists. Caching `admin-ajax.php` or personalized `hw/v1/explore/stories` responses would serve one reader’s library state to another.
- **Impact:** High on TTFB for the pages that qualify, because PHP would not run. Zero for logged-in readers, who must bypass it.
- **Effort:** Medium to large. Inventory every nonce printed on home, story, explore, and chapter.
- **Risk:** High. A cached nonce fails interactions. A cached personalized rail leaks or lies.
- **Tre:** Yes to enable the cache rule. The inventory is a repo change.

### 7. Object cache for transients and options that every page reads

- **What:** Without Redis or Memcached, `get_transient()` and autoloaded options hit MariaDB. Home already avoids catalog `ORDER BY` via `hw_home_snapshot_v1`. The remaining request-time work is card hydration, platform stats, discovery benchmarks (`hw_discovery_benchmarks`), and whatever else `hw-infra.php perf` shows.
- **Do this only after item 1’s query log.** Adding Redis and then calling it the speedup, without a before count, hides a slow query.
- **Impact:** Medium on TTFB. It does not shrink CSS.
- **Effort:** Medium. A drop-in object cache plus a check that snapshot locks still hold (`docs/wordpress-architecture.md`).
- **Risk:** Medium. A cache that serves a stale lock or a stale snapshot is worse than MariaDB.
- **Tre:** Yes. Redis on the droplet and `wp-config.php`.

### 8. Shrink request-time work on home, explore, and story

- **What:** `hw_home_get_story_card_data()` runs per id when a snapshot section renders (`docs/homepage-architecture.md`). Explore’s story REST response is personalized for logged-in Want-to-Read, which is why it is `no-store` for them; guests already get 60 seconds. Story hero work is capped at 250 queries by the budget file, which is a high ceiling for one page.
- **What to change, after the query log:** batch the card meta for a rail into one prime (`update_meta_cache` / `update_object_term_cache` if a caller does not already), and keep the snapshot job as the only place that sorts the catalog. Do not add a second ranking query on the request.
- **Impact:** Medium on TTFB if the log shows dozens of repeated meta reads. Low if the log is already a handful of queries.
- **Effort:** Medium. Stay inside the snapshot helpers. Do not fork a new cache table.
- **Risk:** Medium. A batch that drops a field changes cards. Cover with the existing homepage and story query probes.
- **Tre:** No, except to capture the slow query log on the droplet.

### 9. Page JavaScript that is heavier than the nav

- **What:** Chapter reader is 85.4 KB minified, in the footer, plus a REST stream. Story frontend is 30.1 KB in the head (deferred). Explore is 41.1 KB. The React islands’ production JS is not in this checkout; measure `app/` on the server or `npm run build` locally and record the entry size for home, explore, and collections.
- **Impact:** Medium. JS rarely is LCP unless a script is parser-blocking. The story script is deferred, so it should not block HTML parsing. A large React entry can delay the hydrated LCP element.
- **Effort:** Medium, and only after the build size is known. Do not rewrite the reader to save bytes that are not on the critical path.
- **Risk:** Medium. Splitting the reader can break the stream.
- **Tre:** Yes to read the deployed `app/` sizes if the build artifact is not in git.

### 10. Database indexes

- **What:** Do not add indexes from this document. The schema doc and the query log (item 1 and item 8) have to name a query that is actually slow. Snapshot jobs are allowed to be heavy; page views are not.
- **Impact:** High only for a query the log shows examining a large table. Otherwise none.
- **Effort:** Small once the query is known. A wrong index is still a migration.
- **Risk:** Medium. A new index slows writes on tracking tables.
- **Tre:** Yes to run `EXPLAIN` on the droplet. The migration itself can ship in git.

## Suggested order

1. Measure (item 1). This is the G-P0 production-like run plus Lighthouse.
2. Cloudflare static cache (item 2) and the LCP image (item 5). Both are reversible and do not change PHP behavior.
3. Fonts (item 3) and the phone stylesheet (item 4), if the trace shows CSS or fonts on the critical path.
4. Query-log follow-ups (items 8, 7, 10), if TTFB is the wait.
5. Logged-out HTML cache (item 6) last. It is the largest TTFB win and the easiest way to break nonces.

Items 2, 5 (Cloudflare images), 6, 7, and 10 need Tre’s server or Cloudflare access. Items 3, 4, 8, and 9 can start in the repo once the measurements exist.
