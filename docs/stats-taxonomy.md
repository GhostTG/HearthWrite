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

**Consistency** (`hw_consistency_score`) = publishing cadence — surfaced on rankings, collections, and Explore (public replacement for Rising). Exposed via `hw_stats_public_summary()` → `rising_alias` and Studio Analytics placement tiles.

**Rising** (`hw_rising_score`) remains computed internally (Momentum × newness) for benchmarks but is **not** shown on public discovery surfaces.

**Fandom / Strongest Fans** (`hw_fandom_score`) may still be written as an **internal** signal. It is **not** a public L2 shelf, Explore sort, or rankings board category. Legacy Strongest Fans URLs redirect to Trending.

**Chapter locals:** likes, comments — not discovery ranks. Chapter emoji reactions are retired.

## Fan Score vs Dedication

| Concept | Scope | Surface | Notes |
|---------|-------|---------|--------|
| **Fan Score** | Story | Studio Analytics (Overview + Reception breakdown) | Composite: ~35% loyalty / 30% strength / 20% community / **15% strong-fan share**. Share = strong fans ÷ unique readers (null until ≥ ~10 readers). |
| **Dedication** | Reader × story | Story community + chapter discussion badges | Tiers: New Reader → Kindling → Ember → Hearthbound → Chronicle. Never labeled “Fan Score.” |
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
| *(legacy Strongest Fans)* | → redirect Trending |

## Public ranked shelves (Collections)

| Item | Detail |
|------|--------|
| Route | `/collections/` (legacy `/rankings/` → 301 redirect) |
| Code | Shelves via Collections snapshot + React hub; scoring helpers in `PHP/HearthWriteRankings.php`; retired podium HTML in `HearthWriteRankingsRender.php` (not auto-loaded) |
| Switcher | Momentum, Popular, Consistency, Hidden Gem, Bingeable, Critically Acclaimed (on Collections / Explore) |
| Data | Prefer collections/home snapshot ID lists; cached meta `ORDER BY` fallback — no per-request full-catalog recompute |

## Author surfaces

- **At a glance:** public L2 tiles (+ Consistency where wired)
- **Reflect:** Reach / Reading / Community / Loyalty
- **Analytics:** Overview · Readers · Reading · Reception (see author-dashboard.md)
- **Story health:** publishing checklist only (separate from scores)
