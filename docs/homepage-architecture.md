# Hearthwrite homepage and discovery architecture

Engineering reference for the **snapshot-driven homepage**, how it stays decoupled from **live ranking queries**, and how it relates to **collections / Explore** snapshots. Primary implementation: [`HearthWriteHomeSnapshot.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomeSnapshot.php) (snapshot builder), [`HearthWriteHomepage.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomepage.php) (`[hearthwrite_homepage]`, `hw_homepage_shortcode`). Supporting ranking helpers: [`HearthWriteRankingBenchmarks.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRankingBenchmarks.php). Presentation: [`HearthWriteHomepage.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css) (child theme `functions.php` enqueues `kchw-hw-homepage`; legacy inline path may still exist in `hw_homepage_enqueue_assets()`).

---

## Homepage philosophy

1. **Offline-first lists:** The homepage does **not** run `ORDER BY` discovery queries on every page view. It reads a precomputed option, **`hw_home_snapshot_v1`**, containing story ID lists and metadata computed on a schedule.
2. **Thin render path:** Request-time work is mostly `get_post_meta` / card hydration for a **small capped set** of IDs (e.g. 6–8 stories per rail), not full-catalog scans.
3. **Separation of concerns:** **Tracking / interaction systems** maintain rolling metrics on stories (`hw_momentum_score`, `hw_recent_unique_reader_count_7d`, etc.). The **snapshot builder** consumes those fields, applies **gates** and **ranking composites**, and persists **curated ID lists**.
4. **Presentation stays off the snapshot write path:** The H3 hero is a spine carousel of real stories (recent opens, then featured / popular / trending). Dev-only dummy cards may appear in the JSON; they never write the snapshot, and H3 does not paint them.
5. **Collections is parallel:** Explore / collections pages use **`hw_collections_snapshot_v1`**, rebuilt on its **own** cron hook—not the homepage option.

---

## Snapshot architecture

| Artifact | Storage | Purpose |
|----------|---------|---------|
| **`hw_home_snapshot_v1`** | Option `HW_HOME_SNAPSHOT_OPTION` | Canonical homepage payload: IDs, limits, norms, featured id, flags, `generated_at`. |
| **`hw_featured_config`** | Option `HW_HOME_FEATURED_CONFIG_OPTION` | Manual featured story list + `manual_single` / `manual_rotation` + `current_index`. |
| **Build lock** | Option `hw_lock_home_snapshot` (autoload off) | Atomic build mutex, 5-minute TTL. `hw_build_lock_acquire('home_snapshot')`. |
| **Diagnostics** | Transient `hw_home_last_snapshot_diagnostics` | Per-story gate diagnostics, environment, low-data flags (admin / ops). |
| **Last manual rebuild** | Transient `hw_home_last_rebuild_result` | Result of forced admin rebuild (short TTL). |

**Collections (separate):**

| Artifact | Storage |
|----------|---------|
| `hw_collections_snapshot_v1` | Option `HW_COLLECTIONS_SNAPSHOT_OPTION` |
| Lock / cron | `hw_lock_collections_snapshot` (option), `hw_collections_rebuild_snapshot_event` |
| Admin UI | Tools → **HW Collections snapshot** |

---

## Rendering flow

1. Page contains shortcode **`[hearthwrite_homepage]`**.
2. `hw_homepage_shortcode()` runs:
   - `hw_homepage_enqueue_assets()` — registers empty handle, inlines **file contents** of the homepage stylesheet on disk (see theme `css/` / `CSS/` path note above).
   - `hw_home_get_snapshot()` — loads `hw_home_snapshot_v1`.
   - For each section: `hw_home_get_snapshot_section_ids('trending_ids' | …)` → `hw_home_hydrate_snapshot_ids($ids, $limit)` — turns IDs into card arrays via `hw_home_get_story_card_data()` (published stories only).
3. **Featured hero ID** comes from `snapshot['featured_id']` (set during snapshot build), not a separate query.
4. **Continue reading** uses **live** reader state (`hw_reader_interactions` + `chapter_progress`, fallbacks to featured/recent) — intentional UX personalization outside the static lists.
5. **Platform stats** row uses `hw_home_get_platform_stats_row()` — **cached transient** (`hw_home_platform_stats_v2`, 15 minutes); not part of `hw_home_snapshot_v1`.

`body_class` adds `hw-homepage-bleed` when the singular page content includes `[hearthwrite_homepage]` (`hw_homepage_is_bleed_page`).

---

## Homepage sections (as implemented)

React island (`frontend/src/sections/home/HomeApp.tsx` → `HomeH3`, flag `HW_HOMEPAGE_REACT`). **Cinematic Home** merged 2026-11-30: [#200](https://github.com/GhostTG/HearthWrite/pull/200) S hero (squash `a5512dc4`) + [#201](https://github.com/GhostTG/HearthWrite/pull/201) below-fold + r15c pack (squash `6f8170ff`). `HomeApp` mounts only H3.

**What it replaced.** Earlier Evening Desk, r14, and O3 homepage layouts are not mounted (files may remain in tree). On the cinematic page, **Top genres**, **Quick reads**, and **Author Collections** are gone; Latest updates keeps kit **Following/All** `.seg` (All default; Following empty-state or login for guests). Genre mono webp/png under theme `assets/genres/icons` was deleted — marks come from the r15c SVG pack (`frontend/src/shared/hw-icons/`).

**Shared kit.** Shelf, CapStats, spine, follow-pill, and ThemeDots live in `frontend/src/shared/h3/` (`shelf.tsx`, `h3-tokens.css`, `h3-components.css`, … — P0b). Explore and Collections consume the same kit. Pack glyphs are `frontend/src/shared/hw-icons/` (`HwPackIcon`, `packNames.ts`, `svg/*`). Small-card story preview is **M1c** (`frontend/src/shared/story-modal/` + `frontend/src/tokens/hw-clay-modal.css` — clay tokens `--hw-clay-*`, `StoryModalProvider` / `StoryModalM1c`).

Paint: `HomeH3.tsx` / `HeroCinematic.tsx` / `HeroWindowAlcove.tsx` / `HomeShelfSceneOverlay.tsx` plus `sections/home/h3/home-h3.css`, `home-cinematic.css`, `home-cinematic-rails.css`, and `home-shelf-scenes.css`. **Batch 2 clay remount + Locked 44 Hero (2026-12-15):** `frontend/src/tokens/h3-home.css` aliases `--h3-*` onto Batch 1 clay tokens (`--room`, `--surface`, `--well`, `--cbtn`, `--raised`, `--recess`, … from `CSS/tokens/hw-clay.css`). **Sitewide** `html[data-hw-palette]` / `data-theme` is **dark | light** only (clay nav day/night). Ember and Sepia remain **chapter-reader settings**. Hero is a matched-height (`394px` desktop) two-card CSS grid (`minmax(0, 1fr) 596px`, `24px` gap, `18px` soft-modern container radius) with zero color-token overrides: (1) **Left frameless Story Spotlight** (`.reading`, directly on the room wall with no box/border) holding the `224px` (`238px` wide) 2:3 featured cover (`border-radius: calc(var(--jacket) + 2px)`, unclipped warm radial halo, linen spine crease), `48px` Cormorant title, italic Lora author, ultra-soft translucent metadata pills (`.hpills`), 3-line synopsis, whisper-thin inline reading progress line (`.cprog-block` when opened), borderless circular pressed-clay streak medallions (`StreakRow` when logged in), and full-pill CTAs (`.cbtn.pri` `--pri-shine` white text + secondary Library/View pill + circular Follow/Library bookmark icon button); (2) **Right recessed Sunken Clay Alcove** (`.s5` / `.u7`) holding the top-left pill pager (`.hero-pager`), up to 7 standing `42px` book spines (`.row7`), the right-flush rainy-night arched half-oval window & hand-rolled stoneware incense censer (`HeroWindowAlcove.tsx`), and a pronounced `20px` 3D brass-rimmed shelf (`.alcove-shelf`). The Home column scales fluidly up to `1600px` (`--home-col: min(1600px, calc(100vw - 96px))`; `1344px` at `1440`, `1600px` centered at `1920` and `2560`), avoiding stretched wide containers while increasing multi-column density across every rail (`14–15px` dense `New this week` gaps, 6-card `Browse by genre` strip, 3×2 `Latest updates` grid on wide viewports, and up to 10 hero spines). Every homepage section shares the locked Mockup 39 architectural geometry (`10px` well/slab radii, `8px` buttons/cards/pager, `6px` metadata tags, `1px` specular rings, overhead hearth stage wash, foreshortened 3D perspective brass-rimmed shelves, and subtle 3D cover perspective on hover) in the live Vibrant Clay Dark/Light palette. `Continue reading` is removed from the homepage so `New this week` leads immediately below the hero. Face rails sit in recessed `.clay-rail` wells with arrows outside the well. Latest updates is one `.ugrid2` well (4 rows max, 2×2, 56px covers, Follow on every row) beside the Weekly Prompt slab; their bottoms align. Page background is the W1c room (`--h3-bg` / `--room`), not the old reader ground. Wells are solid `--well` with `--clay-recess` (no backdrop blur). Guests: no streak. Type is DM Sans / Cormorant Garamond / Lora. No scene washes (`.wallglow` / `.grain` hidden on discovery). Home shelf sections (New this week, Trending, Story shelf, and the Latest updates well) port the W1c source rules from `docs/design/clay-handoff/source/home-w1c/`.

**Cap / CapStats** (under every face-out caption): title (one-line ellipsis) then CapStats — no author byline. Rating only when real `rating` / `rating_weighted` &gt; 0; **Views + Chapters always** (including 0). Glyphs 12px with cropped viewBox; values 12px. Titles Cormorant 18px.

**Breakpoints (locked):** phone ≤**720px**. From 1181px up there is one hero grid: cover fixed at 240px, sunken spine pocket fixed at `394px`. `spineCap` is how many fixed-size spines fit in `.row7`, recomputed on resize with the index clamped. Counter is always `cur+1 / n` with `n = min(stories, spineCap)` — rotation cycles only that set (fixes the 10 / 7 pager bug, 2026-11-30); the pager total never exceeds the spines shown.

| Viewport | Content width | Hero spineCap (shown / pager total) | Explore cols · per-page |
|----------|---------------|--------------------------------------|-------------------------|
| 1440 | 1344 | **7** (sunken clay alcove, 596px) | 8 · 24 |
| 1920 | 1600 Home / 1824 Explore | **10** (wide alcove, ~764px) | 10 · 30 |
| 2560 | 1600 Home / 2464 Explore | **10** (wide alcove, ~764px) | 14 · 28 |

Above 1440 the Home tray, shelf wells, and footer stay on that 1344 column. Explore still fills its own content edge with covers in the 147–160px band and a stretching gap; `per_page` fills whole rows (`ceil(24/cols)*cols`).

| Order | Section | Data | What it paints |
|-------|---------|------|----------------|
| 1 | Cinematic S hero | `h3.hero` + `h3.hero_meta` (`chapter_count`, `status`) + `reading_ritual` | Up to 10 stories: reader's **last-read story** preferred in slot 0 (when opened), followed by featured / popular / trending / most-read picks across the site. Locked 44 two-card soft-modern hero (`394px` matched height): Left shelf-free Story Card (`.reading`) with `214px` cover, title, italic author, translucent metadata pills (Genre / Chapters / **Published Mon YYYY** / Rating), 3-line synopsis, whisper-thin inline progress bar when opened, **Reading streak** medallions when logged in, and full-pill CTAs (`Start/Continue reading`, `Library`/`View story page`, circular bookmark icon); Right recessed Sunken Clay Alcove (`.u7`) with top-left pill pager, up to 7 standing spines, right-flush rainy-night arched window & stoneware incense (`HeroWindowAlcove.tsx`), and a `20px` 3D brass-rimmed shelf. |
| 2 | New this week | `new_this_week` + `promos` | Face-out rail with CapStats (Views + Chapters always; Rating first when `rating_weighted` &gt; 0). Covers are a fixed `--cw` (156px) at aspect-ratio 2/3 (`object-fit: cover`, `object-position: center top`); cloth fallback uses that same frame. Sponsored slot is the clay ad card at slot 6. Hide if fewer than 4 real stories. (`Continue reading` row removed 2026-12-15.) |
| 4 | Browse by genre | `h3.genres.items` + `h3.stories` | Horizontal serif genre tab ribbon (`Fantasy 14`, `Adventure 12`, …) with glowing ember underline on the active tab and right-aligned **`Explore <Genre> →`** (no `All genres →` CTA in section heading). Directly beneath sits a compact 1-row sunken clay strip of up to 5 horizontal story cards (`46×69` cover + title + author + real rating/chapters) switching live per tab. |
| 5 | Trending / Popular | `trending` (fallback `popular` + featured, excluding New this week ids) | Continuous single brass shelf plank inside a sunken well: oversized `#1` cover (`204×306`) + open gilded **`👑 No. 1 · <Genre>`** lockup (off cover art), title, author, blurb, real stats, and `Start reading` below the plank, standing shoulder-to-shoulder with `#2–#5` face-out covers on the same plank and lining-num ranks (`2–5`) beneath the lip. Sparse data falls back to **Popular**. |
| 6 | Latest updates + Weekly prompt | `prompt`, `followed_updates` then `latest` | Equal-height **split** (`.cin-split`, updates **2/3 LEFT** · prompt **1/3 RIGHT**). Latest updates: title + `.seg.clay` All/Following + See all pill; 2 columns × 3 rows (up to 6 real items), title, chapter, relative `updated_label`, and circular Read later toggle (`hw_set_reader_status`). Weekly Prompt: ember `.pcol` slab (`--prompt-bg`) with title, theme chip, real pulse (`N entries · X left` when available), cream **Write to this prompt** (dark ink) + View prompt. Stacks Prompt above Updates below **1180px**. |
| 7 | Story shelf | `h3.stories` / `h3.order` | Spine row. Sorts: date, readers, genre. Click opens the cover in the row. |
| 8 | Footer | theme `.foot.cfoot` | One server-rendered clay footer (flame, About, Guidelines, Help, Privacy, Terms, copyright). Home does not mount a second footer. |

**Removed from Home** (not mounted): legacy Top genres book-stacks, Quick reads, Author Collections, generic 7-up `FaceRail` for Trending, and the old hover scrim blurb overlay (click/Enter opens **M1c**). Dark and light theme tokens remain on the locked **W1c walnut** clay palette in `hw-clay.css` / `clay.css`, with calm sculpted `--control` styling on the nav `Write` CTA.

On desktop viewports `>= 1560px` (`1920×1080`, `2560×1440`, etc.), `HomeH3.tsx` sets `--cin-zoom` (`zoom: var(--cin-zoom, 1)` on `.hw-h3 .page`, clamped `1.0–1.65` from `min((vw - 96) / 1600, (vh - 64) / 915)`) so the `1600px` 8-cover / 9-spine layout scales proportionally to fill the viewport edge-to-edge with Hero + `New this week` landing cleanly at the fold. Below `1560px`, `zoom` is `1`. At scroll 0 the global nav has no fill, border, shadow, or backdrop blur, so `.wallglow` and `.grain` show through it (`html.hw-h3-home`). Past 8px (`html.hw-h3-scrolled`) the existing scroll vignette fades in and hide-on-scroll still tucks the bar. The Room scene frost (`blur(16px) saturate(1.2)`) stays on other Room pages.

**Payload.** `GET hw/v1/home` is still `hw_home_build_public_payload()`. `hw_home_h3_extend_payload()` in [`HearthWriteHomeH3.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHomeH3.php) adds `h3` (story rows, hero ids, genre stacks, author sets, follow state). The visible footer is not part of that island: `hw_legal_footer_html()` prints the clay `.foot.cfoot` in the theme footer on every front page, including Home. By default the full `hw_home_o3_extend_payload()` path is **off** (`apply_filters('hw_home_extend_o3_payload', false)`); H3 still receives slim list keys via `hw_home_h3_attach_legacy_list_keys()` (`new_this_week`, `quick_reads`, `rising_writers`). `most_boosted` and probe filtering still use r14 helpers. Opt in to the legacy O3 payload (genre tile stats, prompt entries, featured opening, `has_current_book`) with `add_filter('hw_home_extend_o3_payload', '__return_true')`. `HearthWriteHomeO3.php` lazy-loads on first H3 home request. Story rows include `hw_spine_public` when the story has a cover, otherwise a cloth colour from the slug. H3 drops dummy cards (`is_dummy` or a non-positive id) and does not invent counts: Most boosted uses real ember totals and fills the rest of the five rows with real stories at 0 boosts.

**Locks the H3 paint follows.** Section headers are the title only. Art follows the reconciled **2026-12-26 Web & CSS Art Standard** ([`hard/LOCKED.md`](../hard/LOCKED.md)): purposeful craft vignettes (`HeroWindowAlcove.tsx`, `HomeShelfSceneOverlay.tsx`) use either Sculpted Tactile Vector / Procedural Material (Satin-Heirloom SVG, Phong `feDiffuseLighting`/`feSpecularLighting`, optical `feDisplacementMap`, `oklch()`/`@property` tokens, lightweight raw WebGL2 micro-shaders) or Blender 5.3 Stylized NPR Bookplate (`ShaderToRGB` + Anisotropic `Kuwahara` + `Freestyle` ink), alongside real story covers — never glossy 3D CGI, generic AI raster art, drawers/cabinets/pinned paper, or cover-overlapping clutter. Cover hover is plain lift + WTR pin (no blurb overlay). Story Follow remains `hw_toggle_interaction` `type=follow` on other surfaces. Latest updates rows use a circular Read later control on the same Want to Read store as the cover pins (`hw_set_reader_status`, seeded from `h3.hero_meta` and `h3.saved_ids`). Face-out captions sit `--rail-inset` (14px, the well's side inset) above the well floor; the Story shelf floor under the plank uses that same inset. Shelf wells are recessed (`--clay-recess` on `--well`). The hero tray stays raised. Story shelf (`.ssclip`) keeps horizontal inset on `.ssrow` only — never as scrollport pad — so sticky plank L/R match the rail and 3D spines cannot sit in a gutter past the plank. `.shelf.ssh` clips mid-scroll spines to the plank ends via `clip-path: inset(-72px 0 -24px 0)` (L/R flush; vertical expanded so open-spine pad / hover lift / focus rings are not sheared) plus solid shade curtains on `.shelf-band` ends — not a glow or gradient blob. Face-out rails keep `.shelf` `overflow` + `clip-path: inset(0)` and the same sticky plank. A small-card cover/title click opens **M1c** (Start/Continue + Want to Read equal orange primaries with white text; View story page link; Esc/X/scrim close; focus trap + restore; body scroll lock). Empty lists render nothing; they are not filled with fake books.

**Room Theme shelves & non-overlapping framing (2026-12-26).** Custom Room Theme shelf materials (`obsidian`, `alabaster`, `midnight`, `botanical`) in [`CSS/tokens/hw-clay.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-clay.css) target the live DOM classes `.alcove-shelf .deck`/`.fascia` (Hero shelf) and `.cplank .top`/`.lip` (Home/Explore/Collections rails, plus `.hw-library-app .cplank .top`/`.lip` on Library) in both Dark and Light schemes, replacing legacy dead `.alcove-shelf-deck`/`.ledge` selectors. `HomeShelfSceneOverlay.tsx` (`HomeShelfCorners` / `HomeShelfLedgeDecor`) observes both `data-hw-theme-shelf` and `data-hw-theme` (matching `HeroWindowAlcove.tsx`'s part-toggle reactivity, with `data-hw-theme-shelf="0"` resolving to `"ember"`). In `home-shelf-scenes.css`, `.hw-shelf-corners` paints behind `.rail` covers so architectural corners frame the recessed shelf well without overlapping Book #1 / Book #7 covers or captions, while keeping `StoryShelf` and `TrendingShowcase` unobstructed and honoring `prefers-reduced-motion` / `data-hw-motion="reduced"`.

### Replaces / deleted in this PR (M1c)

| Removed | Replacement |
|---------|-------------|
| H3 `Book` Hearth scrim (`.ov` / `.ovi` blurb on large covers) | Plain lift + WTR pin; click opens M1c |
| Room `hw-exr__overlay` hover-reveal (Explore / Popular / Hidden Gems / Collections Room) | Plain lift; click opens M1c |
| Popular desk `hw-home-popular-modal` portal (legacy “ExploreRoomModal”-style preview) | Shared `StoryModalM1c` |
| StoryCard default hover-reveal blurb | `hoverReveal` defaults off |
| Planned parallel `StoryPreview.tsx` on Room `Dialog` as the Home/Explore card preview | M1c is the single story preview (Room `Dialog` remains for other sheets) |

> Snapshot still builds trending, popular, and hidden-gem ID lists for Explore, Collections, and the hero pool. Reading streak (`reading_ritual`) counts consecutive **active days** (homepage visit, login, or chapter complete) via `hw_reader_streak_touch`, with Mon–Sun `week_marks` from the day log. If `streak_days > 0` but the streak window sits outside the current Mon–Sun (empty marks), PHP fills the last N days ending today; the hero also synthesizes that row client-side so the count and lit dots cannot contradict. Lit dots use flat `--h3-streak` (flat ember) under `.hero.cin` (not the kit gradient/glow). `flags.preview_fill` may still pad list arrays on local/dev; H3 does not paint those dummies.

The live homepage is the H3 island (`frontend/src/sections/home/h3/HomeH3.tsx`). **#200** shipped the cinematic S hero (`HeroCinematic.tsx`); **#201** shipped below-the-fold rails, CapStats + r15c `HwPackIcon` pack, and Home Sponsored promos. Home content width is `--home-col` (max **1344**, tray **1382**). It does not use the sitewide 2464 cap. The featured cover stays 280px; the spine column stays 438px. Spine count follows the well (`HeroCinematic`), not a viewport scale. Layout tokens are the source of truth (`--h3-plank-w` aliases content). Nav gutter stays `--gx`. Add to Library and Latest updates Read later both post `hw_set_reader_status` (`want_to_read` / `none`). Initial saved ids come from `h3.hero_meta` status plus `h3.saved_ids` (hero, latest, and followed-update stories). Update cards show `updated_label` / `updated_title` from `hw_home_update_stamp()` (latest chapter time only). Homepage backdrop trials live in [`tools/archive/design-kit-mockups/homepage-backdrops.html`](../tools/archive/design-kit-mockups/homepage-backdrops.html) and are not on the live page.

---

## Featured system

**Config** (`hw_home_get_featured_config()`):

- `mode`: `manual_single` | `manual_rotation`
- `story_ids`: admin-curated list of story IDs
- `current_index`: cursor for rotation

**Selection** (`hw_home_select_featured_id($eligible_story_ids)`):

- Filters configured IDs to **published** stories present in the current catalog query.
- **`manual_rotation`:** picks `valid_ids[index]`, then increments `current_index` (modulo) and **persists** via `hw_home_save_featured_config` **each snapshot build** — so rotation advances on cron, not on every page hit.
- **`manual_single`:** first valid ID.

**Fallback featured id in snapshot:** If selection yields `0`, snapshot uses first available: **trending[0]** → **popular[0]** → **recent[0]**.

**Hero integration:** `hw_home_build_hero_slides` always tries **Featured Story** label first using `hw_home_get_story_card_data(featured_id)` where `featured_id` in snapshot is the resolved featured id from build.

---

## Ranking separation

**Where scores come from**

- **Discovery / momentum / hidden gem** scores (`hw_momentum_score`, `hw_hidden_gem_score`, …) are **maintained by tracking + metrics pipelines** (e.g. `hw_tracking_recalc_discovery` in [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php)), not recomputed from scratch inside the homepage render.

**What the snapshot build adds**

- **`hw_popularity_score`** is (re)written for **every published story** during `hw_home_build_snapshot_v1()` using `hw_home_compute_popularity_score()` — blending unique readers, follows, and rating confidence, optionally via `hw_ranking_popularity_from_benchmarks()` when benchmark packs exist.
- **Benchmark pack:** `hw_ranking_build_benchmark_pack($rows)` builds site-wide sort vectors; `hw_ranking_composite_for_metric_slug()` supplies normalized composites for:
  - **Trending:** metric slug **`momentum`** (after activity + momentum gates).
  - **Popular:** **`popularity_stored`** (after popularity + reader/rating gates).
  - **Hidden gems:** **`hidden_gem`**.
- **Persistence side effects:** `hw_ranking_persist_site_benchmarks_option`, `hw_ranking_sync_discovery_transient_from_profiles`, `hw_ranking_persist_story_percentile_meta` — keep site percentile context aligned (feeds discovery UI / other consumers).

**Gates (business rules in snapshot builder)**

- **Trending:** `hw_recent_unique_reader_count_7d >= 5` **OR** `hw_recent_open_count_7d >= 10`, **and** `hw_momentum_score > 0`.
- **Popular:** `hw_story_unique_reader_count >= 25` **and** `rating_count >= 5`, **and** computed popularity &gt; 0.

---

## Refresh cadence

| Job | Schedule | Function |
|-----|----------|----------|
| Homepage snapshot | **Every 15 minutes** | `hw_home_rebuild_snapshot_event` → `hw_home_cron_rebuild_snapshot()` → `hw_home_build_snapshot_v1(false)` |
| Collections snapshot | **Every 15 minutes** (offset +120s on schedule registration) | `hw_collections_rebuild_snapshot_event` → `hw_collections_build_snapshot_v1(false)` |

Custom cron interval: `fifteen_minutes` registered via `hw_home_add_cron_intervals`.

**Manual:** Administrators can POST `admin_post_hw_home_rebuild_snapshot` (nonce `hw_home_rebuild_snapshot`) to force `hw_home_build_snapshot_v1(true)`.

**Locking:** If `_lock` transient is set and `force` is false, build returns `['status' => 'locked']` quickly.

---

## Caching strategy

| Layer | Mechanism |
|-------|-----------|
| **Homepage lists** | `get_option('hw_home_snapshot_v1')` — effectively the “cache” for rails. Hydrate primes post meta + term caches for the ID batch. |
| **Chapter catalog** | Story meta `hw_story_chapter_ids`, `hw_story_published_chapter_count`, `hw_latest_chapter_id`, `hw_first_chapter_id` — written on chapter save; homepage/explore/reader prefer these over per-request `WP_Query`. |
| **Platform stats** | `get_transient('hw_home_platform_stats_v2')` — **15 minutes**; SQL sums counts (can be relatively heavy; intentionally not per-request). |
| **Discovery benchmarks** | Transient `hw_discovery_benchmarks` (from tracking module, ~30 min refresh) + sync from ranking profiles during snapshot. |
| **Page / CDN** | Standard WordPress / host caching applies; **continue reading** and **personalized** bits may differ by user/guest cookie. |

---

## Discovery systems (relationship)

1. **Event-driven meta:** Reads, interactions, and tracking events update story post meta used as **inputs** to gates and scores.
2. **Snapshot output:** Homepage (and collections) snapshots **consume** that meta once per interval and output **ordered ID lists**.
3. **Explore shortcode** (`[hearthwrite_explore]`) and **collections** page use separate query/UI patterns. Legacy Collections hub (`[hearthwrite_collections]`) shows **Critically Acclaimed**, **Hidden Gems**, and **Genre Spotlight** from `hw_collections_snapshot_v1`. When `HW_COLLECTIONS_REACT` / `hw_collections_react_enabled()` is on, the shortcode mounts the **H3 9c** React hub (Trending tray: #1 lead with a bottom-right deboss and ranks 2–5, leaders row targeting up to four desktop columns with kit-plank sync, genre spotlight feature no-hover) via `GET hw/v1/collections` → `h3` — see [`collections-architecture.md`](collections-architecture.md) and [`frontend-architecture.md`](frontend-architecture.md). Ranking lanes formerly under Collections “More Ways to Discover” (Popular, Bingeable, New & Noteworthy, Trending, etc.) are **Explore suggested lanes** that set `sort_by` via the existing Explore REST map. Inactive collections genre panels wrap inner HTML in `<template data-hw-genre-lazy>` so covers are not decoded until the tab is shown. Explore REST (`hw_explore_rest_get_stories`) batches story meta and reader-status lookups.
4. **Low-data / dev fallbacks:** `HW_HOME_LOW_DATA_MODE`, `HW_HOME_SNAPSHOT_LOW_DATA_MODE`, `HW_HOME_POPULAR_LOW_DATA_MODE`, or `local|development` + `WP_DEBUG` enable **relaxed trending/popular/hidden-gem fallbacks** inside `hw_home_build_snapshot_v1` so empty rails are unlikely on small datasets.

---

## Homepage data flow

```mermaid
flowchart TB
  subgraph offline [Snapshot build ~15 min]
    A[All published story IDs]
    B[Load meta into rows]
    C[Benchmark pack + popularity score write]
    D[Gate + sort: trending popular hidden recent]
    E[Featured selection + fallbacks]
    F[update_option hw_home_snapshot_v1]
  end
  subgraph online [Page request]
    G[hw_home_get_snapshot]
    H[hydrate IDs to cards limit 6-8]
    I[Render shortcode HTML]
  end
  A --> B --> C --> D --> E --> F
  F --> G --> H --> I
```

**Hydration** never recomputes global ranks; it only loads **per-story** fields needed for cards (`hw_home_get_story_card_data`).

---

## Snapshot generation flow (`hw_home_build_snapshot_v1`)

1. Acquire lock transient (unless `force`).
2. `WP_Query` all published **story** IDs (`fields => ids`, meta/term cache off).
3. For each story, read compact meta into `$rows` (uniques, follows, ratings, momentum, recent counters, `last_updated`, modified time → `recent_ts`).
4. Optionally extend rows via `hw_ranking_extend_story_row_benchmark_fields`.
5. Build **pre-popularity** benchmark pack; compute **fallback** p90 norms (`hw_tracking_percentile`) for unique/follow.
6. Compute **`hw_popularity_score`** per story, store on post (`update_post_meta`).
7. Build **post-popularity** benchmark pack; persist site benchmarks / discovery transient sync / per-story percentile meta when helpers exist.
8. Build candidate arrays:
   - **Trending:** gated + `hw_ranking_composite_for_metric_slug('momentum', …)` sort.
   - **Popular:** gated + `popularity_stored` composite sort.
   - **Hidden gems:** `hw_hidden_gem_score > 0`, composite sort.
   - **Recent:** sort by `recent_ts` descending (all stories).
9. Apply **low-data fallbacks** if lists empty and mode allows.
10. Resolve **featured_id** (`hw_home_select_featured_id`, then trending/popular/recent fallback).
11. Compute **`random_story_id`** from random pick in merged pool of lists.
12. Write **`hw_home_snapshot_v1`**; store **diagnostics** transient (includes per-story gate explanations); log if `hw_home_debug_logs`.
13. Release lock in `finally`.

---

## Important functions

| Function | Role |
|----------|------|
| `hw_home_build_snapshot_v1($force)` | Full homepage snapshot rebuild. |
| `hw_home_get_snapshot()` / `.get_snapshot_section_ids()` | Read `hw_home_snapshot_v1`. |
| `hw_home_get_featured_story_id()` | `featured_id` from snapshot. |
| `hw_home_select_featured_id()` / `_get_featured_config()` / `_save_featured_config()` | Curated + rotating featured. |
| `hw_home_compute_popularity_score()` | Popularity scalar for gates + `hw_popularity_score` meta. |
| `hw_home_hydrate_snapshot_ids()` / `hw_home_get_story_card_data()` | ID → card DTO. |
| `hw_home_build_hero_slides()` | Carousel composition + dummy slides in preview. |
| `hw_home_get_continue_reading_card()` | Personalized rail **only** when this reader has `chapter_progress`. |
| `hw_home_get_platform_stats_row()` | Transient-cached aggregate stats. |
| `hw_home_schedule_snapshot_rebuild()` / `hw_home_cron_rebuild_snapshot()` | Cron wiring. |
| `hw_homepage_shortcode()` | Full page assembly. |
| `hw_collections_build_snapshot_v1()` | **Separate** discovery snapshot for collections UI. |

---

## Important transients / options

| Key | Type | Role |
|-----|------|------|
| `hw_home_snapshot_v1` | **option** | Homepage snapshot payload. |
| `hw_featured_config` | **option** | Featured rotation config. |
| `hw_lock_home_snapshot` | **option** (autoload off) | Build mutex. Was a transient; the check-then-set pattern could not exclude concurrent builders. See `HearthWriteBuildLock.php`. |
| `hw_home_last_snapshot_diagnostics` | transient | Rich diagnostics (~10 min). |
| `hw_home_last_rebuild_result` | transient | Admin rebuild output. |
| `hw_home_platform_stats_v2` | transient | Platform stats row (15 min). |
| `hw_collections_snapshot_v1` | **option** | Collections / explore shelves. |
| `hw_discovery_benchmarks` | transient (from tracking) | Percentile baselines synced during build. |

---

## Important meta fields (snapshot inputs / outputs)

**Inputs (examples):** `hw_story_unique_reader_count`, `follow_count`, `rating_weighted`, `rating_count`, `hw_momentum_score`, `hw_recent_unique_reader_count_7d`, `hw_recent_open_count_7d`, `hw_hidden_gem_score`, `last_updated`, plus modified time for `recent_ts`.

**Written during snapshot:** `hw_popularity_score` (per story).

**Also used in hero/rows:** `total_views`, genre terms, cover, excerpt (via `hw_home_get_story_card_data`). When the Room home surface is on and a story has no featured image, that cover is `hw_room_cover_url($id, 'shelf')`, a cached procedural SVG. Flag off keeps the external placeholder.

---

## Dependencies

- **WordPress:** Options API, transients, cron, `WP_Query`, shortcodes.
- **Theme assets:** `HearthWriteHomepage.css` under the child theme; enqueue builds `dirname(__DIR__) . '/css/HearthWriteHomepage.css'` from `PHP/` (repository folder is often `CSS/`; verify path case on Linux deploys).
- **Ranking module:** `hw_ranking_*` functions from `HearthWriteRankingBenchmarks.php`.
- **Tracking:** Discovery scores and recent-window meta populated by [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php); homepage gates assume that pipeline is healthy.
- **Loader:** Homepage PHP loads from child `HearthWriteCoreSystems.php` → `HearthWriteHomeSnapshot.php` + `HearthWriteHomepage.php`. PHP carousel HTML (`HearthWriteHomepageRender.php`) loads only when React is off (`hw_homepage_load_php_render()`).

---

## Architectural principles

1. **No expensive realtime aggregates on read:** Rails read precomputed ID lists.
2. **Single writer for homepage lists:** Snapshot build is the authority; avoid ad-hoc patches to `hw_home_snapshot_v1` in themes without going through `hw_home_build_snapshot_v1`.
3. **Explicit gates** for trending vs popular keep semantics understandable and debuggable (`snapshot_diagnostics`).
4. **Featured is editorial, not purely algorithmic** — algorithm only fills gaps when curated picks are empty.
5. **Collections ≠ Homepage** — separate option, separate cron, separate admin tool; avoids coupling Explore experimentation to home.

---

## Scalability considerations

- **Snapshot build is O(n)** over all published stories: loads meta, may **update_post_meta** (`hw_popularity_score`) for each — acceptable at moderate catalog sizes; monitor option size and cron duration for very large sites.
- **ID lists** in `hw_home_snapshot_v1` may grow large (full ranked trending/popular/recent arrays). The UI only hydrates a **prefix**; consider **hard-capping** stored array lengths in a future change if `wp_options` size becomes an issue.
- **Latest Updates render:** Uses stored `hw_latest_chapter_id` (fallback query on miss). Display count is still small.
- **Platform stats:** Uses a **SUM over postmeta join** — cached 15 minutes; still potentially heavy on huge installs.

---

## Future extensibility considerations

- **New rails:** Add candidate arrays in `hw_home_build_snapshot_v1`, extend snapshot schema, hydrate in `hw_homepage_shortcode`, render section + CSS in `HearthWriteHomepage.css`.
- **Filters:** `hw_home_debug_logs`, `hw_home_weekly_prompt_url`, `hw_home_weekly_prompt_participants` (Arena still filters the URL/participants for other consumers; the v11 band reads `hw_arena_get_homepage_card()` directly), `hw_home_enable_carousel_placeholders` (dummy cards; default on only for local/development + `WP_DEBUG` or `HW_HOME_LOW_DATA_MODE`).
- **A/B ranking:** Swap `hw_ranking_composite_for_metric_slug` inputs or gate thresholds behind filters/constants.
- **Stronger personalization:** Keep list IDs global in snapshot; layer **per-reader reordering** in PHP or JS using lightweight signals (risk: cache fragmentation).
- **Reduce option bloat:** Persist only **top-K** IDs per list while keeping diagnostics in a separate store or logging pipeline.

---

## Related documentation

- [`tracking-system.md`](tracking-system.md) — metrics feeding `hw_momentum_score`, recent windows, discovery recomputation.
- [`interaction-system.md`](interaction-system.md) — reader keys, interactions used for continue reading.
- [`ARCHITECTURE.md`](../ARCHITECTURE.md) — platform overview.

---

*Last reviewed 2026-12-26 against `HearthWriteHomeSnapshot.php`, `HearthWriteHomepage.php`, `HearthWriteHomepageReact.php`, `HearthWriteHomeH3.php`, `CSS/tokens/hw-clay.css`, and `frontend/src/sections/home/h3/` (`HeroWindowAlcove.tsx`, `HomeShelfSceneOverlay.tsx`, `home-shelf-scenes.css`).*

## React island (default on)

`[hearthwrite_homepage]` mounts `#hw-home-root` when `hw_homepage_react_enabled()` is true (default). Kill switch: `define('HW_HOMEPAGE_REACT', false)`. QA: `?hw_ui=php` (PHP fallback) or `?hw_ui=react`. Data comes from `GET /wp-json/hw/v1/home` (`hw_home_build_public_payload()`), which reuses snapshot hydrate helpers — **no live ranking queries** — then `hw_home_h3_extend_payload()`.

**Assembled stack:** the H3 order in the sections table above. The homepage shell calls `hw_enqueue_design_tokens()`. `hw_reader_palette_boot_front()` in `HearthWriteDesignTokens.php` runs once on `wp_head` priority 0 for every front page (not admin, ajax, cron, or the chapter reader) and adds `hw-h3-home` on the homepage before first paint. See [`frontend-catalog.md`](frontend-catalog.md), [`frontend-architecture.md`](frontend-architecture.md), [`css-system.md`](css-system.md). PHP markup remains the fallback in `HearthWriteHomepageRender.php` (lazy); do not delete it until after a soak.

On local/dev (`flags.preview_fill`), the JSON may still pad featured, continue, latest, and followed with named dummy serials. Dummy IDs are negative and are never written to `hw_home_snapshot_v1`. H3 filters them out before paint. Production does not pad.
