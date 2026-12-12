# HearthWrite Guidebook

User-facing knowledge base (not engineering `docs/`). Replaces the old Help destination.

## Surfaces

| Route | Role |
|-------|------|
| `/guidebook/` | Hub with `[hearthwrite_guidebook]` — section catalogs in one column count per breakpoint (3 / 2 / 1), cards at content height, plus Lexicon/Almanac CTAs and search (`?hw_gb_q=`) |
| `/guidebook/section/{slug}/` | Section taxonomy archive (`hw_guide_section`) |
| `/guidebook/topic/{slug}/` | Single guide article (`hw_guide` CPT) |
| `/studio/?hw_dashboard=almanac` | **Almanac** — Studio shell title. The panel is Author’s Almanac (Analytics Pulse + Studio Desk). Topic reader via `hw_almanac_topic` |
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

The Almanac panel is clay slabs (intro, then one slab per pillar). It does not paint the old atmosphere or crest. `assets/almanac/hw-almanac-hero-atmosphere.webp` is removed. `assets/almanac/hw-almanac-crest.svg` is still unused. A search with no matches says to try clearing search. When no terms are published, the empty line does not mention search.

## Glossary terms (Studio)

`hw_almanac_term($key)` in [`HearthWriteStudioAlmanac.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStudioAlmanac.php):

- **Hover:** one-sentence blurb (`data-blurb`)
- **Click:** Almanac topic for that term
- `hw_almanac_term()` builds the dotted link (hover blurb, click opens the topic). The hint CSS is enqueued on the Almanac and Analytics panels. Analytics headlines do not call it yet.
- The index lists every published topic in Analytics Pulse and Studio Desk (not a short chip strip, and not the public Lexicon)

## Sections (Guidebook hub)

The Hearth · The Library · The Workshop · The Commons · The Ledger · The Almanac · **The Lexicon** (what scores and site words mean).

**Process deep-dives (Lexicon):** `how-ratings-work`, `how-discovery-decides` — plain-language ingredient lists for ratings and shelves.

**Newer Commons / Hearth topics:** `social-activity`, `daily-and-weekly-goals`, `reporting-content`.

## Code

| File | Role |
|------|------|
| `PHP/HearthWriteGuidebook.php` | CPT/tax/meta, `/help/` redirect, topic URLs, Almanac body formatter, `hw_guidebook_load_seed()` / `hw_guidebook_load_render()` |
| `PHP/HearthWriteGuidebookRender.php` | Hub shortcode, search, article/section HTML, enqueue — loaded on `/guidebook/` |
| `PHP/HearthWriteGuidebookSeed.php` | Idempotent v15 seed and fingerprint-guarded v13 copy migration — loaded on admin seed bootstrap and CLI, not every front request |
| `PHP/HearthWriteGuidebookSeedBodies.php` | Core article bodies keyed by slug, evaluated with the seed's resolved links |
| `PHP/HearthWriteGuidebookSeedDiscovery.php` | Discovery Lexicon/Almanac article bodies merged into the seed defs |
| `PHP/HearthWriteStudioAlmanac.php` | Studio Almanac panel, pillars, term registry |
| `CSS/HearthWriteStudioAlmanac.css` | Almanac clay slabs and dotted term tooltips |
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
- An admin visit with no `hw_guidebook_seeded_v15` flag inserts missing articles without overwriting existing posts. The copy migration runs once under `hw_guidebook_v13_copy_migrated`, even on sites that had already recorded the older v14 flag.
- The migration updates only published articles on the explicit v13 allowlist that match a frozen SHA-256 fingerprint of the title, body, subtitle/excerpt, order, audience, section, and feature link/label. The site root is normalized before hashing. Edited, draft, or unmatched articles stay as-is; write and taxonomy errors leave the migration pending for another admin visit.
- `php infra/bin/hw-guidebook-seed.php` is an explicit force-refresh that overwrites the seeded slugs. It is not part of the automatic migration.

### PR #329 reviewed copy

The seed now gives concrete instructions for Using Explore, Using Collections, Your Library, Creating a Story, Chapters & Scheduling, Managing a Story, Writing Studio, and Studio Momentum. It explains ranking inputs and sample limits, filters versus sorts, reader progress, publishing/scheduling, Index categories, map time-focus semantics, and actual character editing. Momentum is not an author's publishing rhythm.

`hw_guidebook_migrate_reviewed_copy()` is an explicitly invoked, exact-fingerprint migration for seven previously shipped articles. It has no automatic hook and skips editorially changed bodies/metadata. The v15 seed and existing migration remain intact; do not force-refresh to publish this copy.

For this local integration, the user separately approved replacing seven backed-up bodies and the backed-up Studio Momentum body. Only those eight bodies were published; titles, excerpts, and metadata were preserved. Original bodies are in the session's private `guidebook-originals.json` and `guidebook-momentum-original.json`. Other edited articles are not authorized for replacement. Both article TOC and navigation-drawer scrollbars are hidden without disabling scrolling.

## Voice anti-patterns (do not ship)

- Dense colon-stacks: “On X, authors and readers see Y (A → B) — Z for W, not Q.”
- Pointing at nav chrome as if it were a definition (“Weekly Prompts (nav: Weekly Prompts)…”).
- Formula dumps without a human sentence first (no raw `0.28 * clamp01` in product copy).
- Sending readers to Almanac instead of defining the word on the Lexicon page.
- Claiming money can buy organic rankings, Trust, or review weight.

## Chrome

Body class `hw-hide-entry-title` (via `functions.php` + GlobalNav CSS) removes Kadence’s white page-title banner on Guidebook and other HW nav shells.

**Visual (clay):** hub title is "The Guidebook" with no caption; section cards are `md-slab` with ordinal, live count, and article list. A View all CTA appears only on The Almanac and The Lexicon (locked shot). Article layout is crumbs + title/search row, then Sections & topics slab (open on desktop, collapsed by JS under 860px), the article slab, and a sticky "On this page" slab. `hw_guidebook_toc_from_html` lists the article's `h2`/`h3` headings. A paragraph whose whole content is one `<strong>` or `<b>` becomes an `h2` only when that text has no `.?!`, is at most 80 characters, and the paragraph is not inside `li`, `td`, `th`, or `blockquote`. Heading ids are unique, including ids already in the HTML. The current On this page link sets `aria-current="location"` and a `:focus-visible` ring on `--clink`. Stat tiles render only on Weekly Prompts (`post_name` `weekly-prompt`) from `hw_arena_config()`: “Votes per user” (`votes_per_user_per_prompt`, “Unlimited” when 0), “Max words”, and “1st place XP” (`xp_first`). Any other article renders nothing. When tiles exist they are inserted before the first top-level block; an empty body gets nothing. Tokens only from `CSS/tokens/hw-clay.css`.
