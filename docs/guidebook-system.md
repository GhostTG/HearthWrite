# HearthWrite Guidebook

User-facing knowledge base (not engineering `docs/`). Replaces the old Help destination.

## Surfaces

| Route | Role |
|-------|------|
| `/guidebook/` | Hub with `[hearthwrite_guidebook]` — Almanac-like dense section catalogs + Lexicon/Almanac CTAs + search (`?hw_gb_q=`) |
| `/guidebook/section/{slug}/` | Section taxonomy archive (`hw_guide_section`) |
| `/guidebook/topic/{slug}/` | Single guide article (`hw_guide` CPT) |
| `/studio/?hw_dashboard=almanac` | **Author’s Almanac** — Studio-only author guides (Analytics Pulse + Studio Desk); topic reader via `hw_almanac_topic` |
| `/help/` | **301 → `/guidebook/`** |

**Search:** `hw_guidebook_search` / `hw_guidebook_search_grouped` match article title/content **and** section titles/slugs/blurbs. A query like `Ledger` expands to the full **The Ledger** folio (all guides in that `hw_guide_section`), not only articles whose body mentions the word. On the hub, `JS/HearthWriteGuidebook.js` filters the catalog **as you type** (section-aware); form submit / `?hw_gb_q=` remain for no-JS and shareable URLs.

## Product split (one CPT)

| Surface | Job |
|---------|-----|
| **Guidebook** (main nav) | How to read, follow, use communities, Explore/Collections language; full Lexicon / sections |
| **Author’s Almanac** (Studio) | Author-audience Studio literacy only — what Analytics + Desk tools mean when publishing |

Same `hw_guide` articles — do **not** fork a second wiki. Almanac does **not** dump Guidebook sections (`the-lexicon`, reader Hearth/Library/Commons, etc.). It curates two Studio pillars via slug allowlist + `hw_guide_audience = author`.

### Almanac pillars

| Pillar | Topics |
|--------|--------|
| **Analytics Pulse** | One definition page per concept — slugs match term keys: `fan-score`, `fan-loyalty`, `fan-strength`, `strong-fan-share`, `dedication`, `momentum`, `retention`, `drop-off`, `bingeable`, `story-health`, `consistency`, `popular`, `hidden-gem`, `confidence`, `snapshots` |
| **Studio Desk** | `author-dashboard`, `creating-a-story`, `importing-a-story`, `creating-and-scheduling-chapters`, `managing-a-story`, `understanding-analytics` |

`hw_almanac_term($key)` opens `/studio/?hw_dashboard=almanac&hw_almanac_topic={key}` — **not** a comparative Lexicon roundup.

Assets: `assets/almanac/` (hero atmosphere + crest).

## Glossary terms (Studio)

`hw_almanac_term($key)` in [`HearthWriteStudioAlmanac.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStudioAlmanac.php):

- **Hover:** one-sentence blurb (`data-blurb`)
- **Click:** Almanac topic for that term
- Wired on Analytics headlines only (Fan Score, Momentum, Retention, drop-off, Story Health, loyalty/strength/share) — not every KPI
- Index shows a **compact chip strip** of Studio pulse terms (not the full Lexicon / discovery shelf terms)

## Sections (Guidebook hub)

The Hearth · The Library · The Workshop · The Commons · The Ledger · The Almanac · **The Lexicon** (what scores and site words mean).

**Process deep-dives (Lexicon):** `how-ratings-work`, `how-discovery-decides` — plain-language ingredient lists for ratings and shelves.

**Newer Commons / Hearth topics:** `social-activity`, `daily-and-weekly-goals`, `reporting-content`.

## Code

| File | Role |
|------|------|
| `PHP/HearthWriteGuidebook.php` | CPT/tax/meta, `/help/` redirect, topic URLs, Almanac body formatter, `hw_guidebook_load_seed()` / `hw_guidebook_load_render()` |
| `PHP/HearthWriteGuidebookRender.php` | Hub shortcode, search, article/section HTML, enqueue — loaded on `/guidebook/` |
| `PHP/HearthWriteGuidebookSeed.php` | Seed definitions and guarded v14 migration — loaded on admin seed bootstrap and CLI, not every front request |
| `PHP/HearthWriteStudioAlmanac.php` | Studio Almanac panel, pillars, term registry |
| `CSS/HearthWriteStudioAlmanac.css` | Almanac hero / chips / folios + dotted term tooltips |
| `PHP/templates/guidebook-shell.php` | Singular + section template |
| `CSS/HearthWriteGuidebook.css` | Scoped `.hw-gb` styles |
| `JS/HearthWriteGuidebook.js` | Light sidebar/search polish |

## Content rules

- **Human voice first.** Write like a helpful host, not a schema dump. Short sentences. Everyday words.
- **Explain outcomes.** When a score, shelf, badge, or currency decides something on the site, say what feeds it and what waits for a bigger sample — in plain language. Prefer “mostly recent opens and new readers” over formula dumps; a light ordered list of ingredients is fine after a human sentence.
- **One page per term** in The Lexicon (Momentum, Follow, Dedication…). Roundups may *link* to those pages; they must not be the only definition. Process deep-dives (`how-ratings-work`, `how-discovery-decides`) may exist alongside one-term pages.
- Prefer **non-obvious** help (why scores stay quiet early; Follow vs Favorite vs Library) — skip “X is not Y” when Y is already obvious from the UI.
- Avoid engineering asides (`hw_*` meta, SQL, snapshot job names) unless the reader is an author who needs that calm explanation in plain English.
- Document **shipped** behavior only. Keep naming current (Weekly Prompts, not Writing Arena; Embers vs Wisps; Social feed vs Communities).
- Draft guides stay private; only `publish` appears in hub/search.
- Engineering docs stay in `docs/` — Guidebook is the product-facing layer.
- On a `manage_options` admin request, a missing `hw_guidebook_seeded_v13` flag now creates missing seed articles without refreshing existing ones. The v14 migration then runs once, recording `hw_guidebook_seeded_v14` after it completes. Existing v13 installations get the same migration; no flag reset or CLI command is needed.
- V14 targets only `lexicon-how-to-read-scores`, `how-discovery-decides`, `what-is-momentum`, `hidden-gem-bingeable-acclaim`, `popular-vs-rising`, `confidence-and-snapshots`, `momentum`, `popular`, `hidden-gem`, `confidence`, `discovery-and-shelves`, `using-explore`, `using-rankings`, `creating-a-story`, `importing-a-story`, `creating-and-scheduling-chapters`, `managing-a-story`, `author-dashboard`, and `understanding-analytics`. Missing articles are not created by the migration itself.
- Each candidate must match a frozen SHA-256 fingerprint of the complete previous shipped v13 seed definition, including title, body, subtitle/excerpt, order, audience, section, and feature link/label. The site root in URLs is normalized before hashing; a URL or permalink that cannot match the original seed shape is skipped. The eleven previously revised discovery articles also accept the exact local v13 variant. Only published, unparented, unpassworded articles with the expected single section, no tags, and no extra post metadata (apart from WordPress edit locks) qualify. Any difference, including an edited title, draft status, thumbnail, or metadata, leaves the entire article untouched. Successful matches update body and, when needed, subtitle/excerpt; other metadata and terms are not rewritten.
- Missing, already changed, or otherwise unmatched articles are skipped permanently for this migration and need editorial review if they should receive the new copy. Database write or taxonomy errors leave the v14 flag unset for another admin request; a partially written article may no longer match and must then be reviewed manually. The explicit CLI command `php infra/bin/hw-guidebook-seed.php` still **force-refreshes** seeded slugs and can overwrite edits; do not use it to apply this migration.

## Voice anti-patterns (do not ship)

- Dense colon-stacks: “On X, authors and readers see Y (A → B) — Z for W, not Q.”
- Pointing at nav chrome as if it were a definition (“Weekly Prompts (nav: Weekly Prompts)…”).
- Formula dumps without a human sentence first (no raw `0.28 * clamp01` in product copy).
- Sending readers to Almanac instead of defining the word on the Lexicon page.
- Claiming money can buy organic rankings, Trust, or review weight.

## Chrome

Body class `hw-hide-entry-title` (via `functions.php` + GlobalNav CSS) removes Kadence’s white page-title banner on Guidebook and other HW nav shells.

**Visual:** Guidebook uses warm ivory editorial via `--hw-fe-*` ([`HearthWriteFrontendTokens.css`](../wp-content/themes/kadence-child/CSS/HearthWriteFrontendTokens.css)), cinematic stage width (`--hw-stage-content` / `--hw-stage-pad`). No dark atmosphere hero plate on the hub.
