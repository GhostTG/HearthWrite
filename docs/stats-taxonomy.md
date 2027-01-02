# HearthWrite stats taxonomy

Presentation contract: **keep deep facts, show a small public family.**

Related: [discovery-ranking.md](discovery-ranking.md), [tracking-system.md](tracking-system.md), [discovery-event-catalog.md](discovery-event-catalog.md), [author-dashboard.md](author-dashboard.md).

## Layers

| Layer | Role | Audience |
|-------|------|----------|
| **L0 Facts** | Table/meta counters (opens, uniques, likes, …) | Engineers; author Reflect |
| **L1 Rates** | Ratios from facts | Author Reflect |
| **L2 Public family** | Five 0–100 composites + Consistency beside them | Readers + author At a glance / Analytics |

## L2 public score family (owners)

| ID | Label | Meta | Writer |
|----|-------|------|--------|
| momentum | Momentum | `hw_momentum_score` | `hw_tracking_recalc_discovery` |
| popular | Popular | `hw_popularity_score` | Homepage/collections snapshot |
| hidden_gem | Hidden Gem | `hw_hidden_gem_score` | Tracking only (MetricsEngine does **not** write) |
| bingeable | Bingeable | `hw_bingeability_score` | Tracking |
| acclaim | Critically Acclaimed | `hw_critical_score` | Tracking |

**Consistency / Consistently Updated** (`hw_consistency_score`) = last-update recency (~55-day half-life, 55%) plus recent opens/completions relative to audience size (45%) — **not** publish cadence. Surfaced on Collections / Explore / rankings category defs (public replacement for Rising). Exposed via `hw_stats_public_summary()` → `rising_alias` and Studio Analytics placement tiles.

**Rising** (`hw_rising_score`) remains computed internally as **Momentum × 150-day publish-age fade** for benchmarks but is **not** shown on public discovery surfaces.

**Fandom / Strongest Fans** (`hw_fandom_score`) is live on Collections: snapshot `strongest_fandom_ids`, H3 rail, React hub shelf, and archive `/collections/strongest-fans/` (legacy `strongest-fandoms` / `fandom` slugs resolve to the same archive). Not an Explore lane key. Reader criteria: Guidebook `strongest-fans` / `how-discovery-decides`.

**Chapter locals:** likes, comments — not discovery ranks. Chapter emoji reactions are retired.

## Fan Score vs Dedication

| Concept | Scope | Surface | Notes |
|---------|-------|---------|--------|
| **Fan Score** | Story | Studio Analytics (Overview + Reception breakdown) | Composite: ~35% loyalty / 30% strength / 20% community / **15% strong-fan share**. Share = strong fans ÷ unique readers (null until ≥ ~10 readers). |
| **Dedication** | Reader × story | Story community + chapter discussion badges | Tiers (D7 shipped 2027-01-01): **New Reader → Regular → Devoted → Hearthsworn → Chronicler** (`new-reader`, `regular`, `devoted`, `hearthsworn`, `chronicler`). Never labeled “Fan Score.” Dedication is **not** gamification and never reads XP. Accompanied by optional **Founding Reader** indicator (`HearthWriteEarlyReaders.php`, `first_read_chapter_num <= 10` or within 30 days of story debut). |
| Strong-fan share | Story input | Feeds Fan Score | `hw_story_strong_fan_share()` / meta `hw_strong_fan_share` |

## PHP helpers

[`HearthWriteStatsTaxonomy.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStatsTaxonomy.php):

- `hw_stats_public_summary($story_id)`
- `hw_stats_author_reflect($story_id)`
- `hw_stats_render_at_a_glance_html` / `hw_stats_render_reflect_html`

Fan Score: `hw_ad_calculate_fan_score_composite`, `hw_story_strong_fan_share` in OverviewExtended.

Dedication: `hw_chapter_discussion_reader_fan_profile`, `hw_reader_dedication_tier_from_score` in ChapterDiscussion. Score = `0.50×activity + 0.35×progress + 0.15×patronage` (reader×story signals only; **never** story Fan Score / `hw_fan_*` meta).

## Shelf mapping

| Shelf | Score |
|-------|-------|
| Trending | Momentum |
| Popular | Popular |
| Hidden Gems | Hidden Gem |
| Bingeable | Bingeable |
| Most Recommended | `recommend_percent` |
| Critically Acclaimed | Critically Acclaimed |
| New & Noteworthy | `hw_new_noteworthy_score` |
| Consistently Updated | Consistency |
| Strongest Fans | `hw_fandom_score` (`strongest_fandom_ids`) |

## Public ranked shelves (Collections)

| Item | Detail |
|------|--------|
| Route | `/collections/` (legacy `/rankings/` → 301 redirect) |
| Shell | `templates/collections-react-shell.php` + `frontend` island `CollectionsH3` (`flags.layout: h3_9c`) |
| Payload | `GET /wp-json/hw/v1/collections` → `h3` (trending 756/48/540 lead + ranks 2–5, CapStats rails, genre spotlight) via `hw_collections_build_h3_payload()` in `PHP/HearthWriteCollectionsH3.php` |
| Test content | Hydration skips probe / `[LOCAL TEST]` stories via `hw_collections_h3_skip_card()` (delegates to Home O3 helpers when loaded; self-contained title regex otherwise); see [collections-architecture.md](collections-architecture.md) |
| Trending | `CollectionsTrending` — #1 lead (Views + chapters, no numeral above the title; 80×76 deboss at the bottom-right) + ranks 2–5 (PHP still hydrates up to `HW_COLLECTIONS_H3_TRENDING_MAX` = 8); snapshot `trending_ids` + Explore hydrate backfill; real stats only |
| H3 rails | Popular, Most Readers, Most Views, Bingeable, Critically Acclaimed, Hidden Gems, Consistently Updated — homepage H3 shelf/card DTOs |
| Stat leaders row | Up to **four** distinct single-card segments (target `HW_COLLECTIONS_H3_LEADERS_TARGET` = 4: Most Boosted, Most Followed, Highest Rated, Most Recommended + fallbacks) via `hw_collections_h3_build_leaders_row()`; omitted when empty; one shared kit `Plank` whose **visible** left/right match Critically Acclaimed; desktop keeps all four columns in view; covers use `H3_CLOTH_FALLBACK` when no image |
| Genre spotlight | Serif tab row per genre (`spot8a`); featured cover `overlay={false}` + kit-sized genre rail (`explore` genre sorts); empty sections omitted |
| Scoring | `PHP/HearthWriteRankings.php` + snapshot ID lists; cached meta `ORDER BY` fallback — no per-request full-catalog recompute |
| Explore parity | Same L1/L2 stat keys as Explore sort chips; zero stats hidden in UI |

## Author surfaces

- **At a glance:** public L2 tiles (+ Consistency where wired)
- **Reflect:** Reach / Reading / Community / Loyalty
- **Analytics:** Overview · Readers · Reading · Reception (see author-dashboard.md)
- **Story health:** publishing checklist only (separate from scores)
