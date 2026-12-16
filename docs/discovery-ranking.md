# Hearthwrite discovery and ranking systems

Engineering reference for **how stories get scored**, **how those scores are normalized against the rest of the catalog**, and **how lists (homepage, collections, hero) consume them** without expensive per-request global ranking queries.

| Layer | Primary code |
|--------|----------------|
| **Per-story score writers** | [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) — `hw_tracking_recalc_discovery()` |
| **Site benchmarks + list composites** | [`HearthWriteRankingBenchmarks.php`](../wp-content/themes/kadence-child/PHP/HearthWriteRankingBenchmarks.php) |
| **Popularity recompute in snapshots** | [`HearthWriteCoreSystems.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCoreSystems.php) — `hw_home_compute_popularity_score()`, `hw_collections_build_snapshot_v1()` |

Related: [`tracking-system.md`](tracking-system.md) (event → meta pipeline), [`homepage-architecture.md`](homepage-architecture.md) (snapshot consumption, gates), [`stats-taxonomy.md`](stats-taxonomy.md) (public score family vs raw facts), [`quest-board-system.md`](quest-board-system.md) (Callings discovery quarantine).

**Public discovery policy:** Consistently Updated (`hw_consistency_score`) replaces Rising on rankings/Collections/Explore. Rising (`hw_rising_score`) remains computed as **Momentum × 150-day publish-age fade** for benchmarks/internal use — not a competing public board. Strongest Fans (`hw_fandom_score`) is a **live** Collections rail and archive (`snapshot_key` `strongest_fandom_ids` on hub shelves + `/collections/strongest-fans/`). Story **Fan Score** (Studio) and reader **Dedication** badges (community) are documented in stats-taxonomy.md. Reader-facing criteria live only in the Guidebook (`how-discovery-decides`); retired launch pages `/how-rankings-work/` and `/migrate-from-royal-road/` 301 to Guidebook topics.

**Callings / Job Board quarantine (shipped):** Board page traffic, prize-pool size, boost spend, and **calling-attributed** product actions must **not** feed `hw_tracking_recalc_discovery()`, snapshot popularity, or ranking-facing story counters. Writers consult `hw_calling_score_quarantine(user, story)` / `hw_discovery_ingest_allowed()` (claim-active + 24h cooldown). Organic-only inputs remain the SoT for rankings. Board boosts are capped **overlay placement** only — never rewrite score meta. See [`quest-board-system.md`](quest-board-system.md).

## Document titles (SEO)

Unique `<title>` parts for discovery facets — see [`HearthWriteSeoTitles.php`](../wp-content/themes/kadence-child/PHP/HearthWriteSeoTitles.php). Site name stays the WordPress `site` title segment.

| Surface | Identity in URL | Example title part |
|---------|-----------------|--------------------|
| Rankings | `?hw_rank=` | `Momentum Rankings`, `Popular Web Serials` |
| Explore | `?genre=` + `?sort_by=` (+ optional `?search=`) | `Horror Trending Web Serials`, `Explore Web Serials` |
| Communities | `?hw_genre=` | `Horror Communities` |
| Collections hub | `/collections/` | `Story Collections` |
| Collection shelf | `/collections/{slug}/` | `Hidden Gem Web Serials` |

Explore syncs **shareable** params (`genre`, `sort_by`, `search`) to the address bar via `history.replaceState` when filters run (not every tag). Rankings and Communities already sync facet params; JS also updates `document.title` on tab/genre change without reload.

---

## Ranking philosophy

1. **Write scores to post meta on change:** Discovery metrics are **materialized** (`hw_momentum_score`, `hw_hidden_gem_score`, …) when tracking events run, not recomputed from raw tables on every page load.
2. **Separate “absolute skill” from “list order”:** Stored scores are **0–100** (see `hw_score_to_stored()`). **Ordered lists** (Trending, Popular, Hidden Gems, collection shelves) often use **`hw_ranking_composite_for_metric_slug()`**, which blends the **stored score** with the story’s **percentile rank among all stories** for that metric—so outliers do not permanently dominate purely from scale.
3. **Site-relative baselines:** Two mechanisms provide **p50…p99 style baselines**: (a) transient **`hw_discovery_benchmarks`** from **`hw_tracking_recompute_discovery_benchmarks()`** (hourly), and (b) option **`hw_ranking_site_benchmarks_v1`** from snapshot jobs via **`hw_ranking_persist_site_benchmarks_option()`**.
4. **Confidence dampening:** Several headline scores multiply a **base formula** by a **confidence factor** derived from how the story compares to site p75 unique readers and recent-readership baselines—reducing **noise from tiny samples**.
5. **Popularity is snapshot-owned:** **`hw_popularity_score`** is written during **homepage / collections snapshot builds** (`hw_home_compute_popularity_score`), blending empirical percentile ranks—distinct from tracking’s momentum/hidden/binge scores.
6. **Explore REST sorts:** `hw_explore_sort_map()` exposes public-family keys: `momentum`, `consistency`, `popularity`, `hidden_gem`, `bingeability`, `critical`/`acclaim`, `new` → `hw_new_noteworthy_score` (with the shared New & Noteworthy publish-age gate via `hw_new_noteworthy_shelf_max_age_days()`, default **90** days — same as Collections primary and thin-list fallback), plus catalog sorts (`title_az` / `title_za`, `word_count` / `word_count_asc`, `chapters`, `oldest`/`published`, legacy counters). Public `rising` Explore sort is not a lane key; `fandom` / Strongest Fans is Collections-only (not an Explore lane). No new score inventors at query time — meta only. Explore UI: **ranking lanes** under search (`hw_explore_suggested_lanes()` / `simple_sort_options`) for discovery lists; **Sort by** uses `catalog_sort_options` (title, word count, etc.) with a shared **Asc/Desc** toggle (`?sort_dir=`), not duplicate high/low options. Lane and catalog Sort by are independent (`?lane=` + `?sort_by=`). Empty Sort by = ranking order for the active lane.

---

## Ranking categories (metric slugs)

`hw_ranking_benchmark_metric_slugs()` defines the **full benchmark surface**: readers, follows, recent 7d uniques/opens, rating_count / rating_weighted / rating_quality, **momentum**, **popularity_stored**, **hidden_gem**, **bingeability**, fandom, consistency, critical, rising, new_noteworthy, completion_rate, retention_3, fan_loyalty, fan_strength, community, follow_conversion, recommend_percent, return_7d, bounce_rate.

**List composites** (via `hw_ranking_composite_for_metric_slug`) map slugs to stored meta fields for:

| Slug | Meta field |
|------|------------|
| `momentum` | `hw_momentum_score` |
| `popularity_stored` | `hw_popularity_score` |
| `hidden_gem` | `hw_hidden_gem_score` |
| `bingeability` | `hw_bingeability_score` |
| `critical` | `hw_critical_score` |
| `rising` | `hw_rising_score` (internal / benchmarks; not a public Explore sort) |
| `fandom` | `hw_fandom_score` (Strongest Fans Collections shelf + archive) |
| `consistency` | `hw_consistency_score` (public cadence surface) |
| `new_noteworthy` | `hw_new_noteworthy_score` |

Other slugs still participate in **distribution profiles** and **optional percentile meta** (`hw_ranking_row_percentile_ranks`) even when they do not have a dedicated list-composite slug.

---

## Score calculation philosophy

### Base vs stored (confidence weighting)

`hw_tracking_recalc_discovery()` computes **base** scores and persists them as `*_base_score`, then **final** scores as the base × confidence:

| Output meta | Base meta | Confidence multiplier |
|-------------|-----------|------------------------|
| `hw_hidden_gem_score` | `hw_hidden_gem_base_score` | `hw_unique_reader_confidence` (`conf_unique`) |
| `hw_bingeability_score` | `hw_bingeability_base_score` | `conf_unique` |
| `hw_momentum_score` | `hw_momentum_base_score` | `hw_recent_activity_confidence` (`conf_recent`) |

So **hidden gem** and **bingeability** trust signals more when **lifetime unique readership** is strong relative to the site; **momentum** trusts more when **recent 7d unique readership** is strong relative to the site.

### Supporting rates (inputs)

For story with unique readers `u`, follows `f`, ratings `r`, completed readers `c`, chapter-3 retention rate `ret3` (0–1 scale as stored):

- `hw_follow_conversion_rate = f / u` (0 if `u ≤ 0`)
- `hw_review_conversion_rate = r / u`
- `hw_story_completion_rate = c / u`

(`hw_tracking_rate` rounds to 4 decimal places.)

---

## Confidence dampening (explicit formulas)

Let:

- `P_u` = site baseline for “many” unique readers (prefer **`hw_ranking_site_metric_percentile_value('readers','p75')`** when snapshot benchmarks exist; else `unique_readers_p75` from **`hw_tracking_get_discovery_benchmarks()`**).
- `P_r` = same for recent 7d uniques (**`recent_unique_7d`** / `recent_readers_p75` in the transient).

Then:

```
conf_unique = P_u > 0 ? clamp01(u / P_u) : clamp01(u / (u + 10))
conf_recent = P_r > 0 ? clamp01(u7 / P_r) : clamp01(u7 / (u7 + 10))
```

where `u7 = hw_recent_unique_reader_count_7d` and `clamp01(x) = min(1, max(0, x))`.

These are stored as `hw_unique_reader_confidence` and `hw_recent_activity_confidence` (rounded to 4 decimals).

**Interpretation:** Until a story’s readership (or recent activity) approaches the **site’s p75-ish band**, its **damped** scores stay depressed even if raw engagement ratios look good—classic **anti–small-sample** behavior.

---

## Anti-noise systems

1. **Hard caps inside base formulas:** Raw counters feed terms like `min(1, o7/400)`, `min(1, u7/250)`, etc., bounding each channel before weighting.
2. **Confidence multipliers** on hidden gem, bingeability, momentum (above).
3. **Idempotent marks:** `INSERT IGNORE` on `hw_tracking_marks` prevents double-counting reader facts.
4. **Recent-window meta:** 7d counters (`hw_recent_open_count_7d`, `hw_recent_unique_reader_count_7d`, …) come from bounded rolling queries in **`hw_tracking_recent()`** and related paths—momentum is explicitly **recent-activity** driven.
5. **Popularity blend compression:** `hw_ranking_compress_percentile_blend()` applies a **square-root mapping** to reduce top-end saturation after percentile blending.
6. **Homepage / snapshot gates** (see [`homepage-architecture.md`](homepage-architecture.md)): e.g. trending requires **recent** thresholds **and** `hw_momentum_score > 0`; popular requires minimum uniques and rating count—so low-evidence stories do not surface in primary rails even if nonzero scores exist.

---

## Eligibility thresholds (illustrative)

| Surface | Rule of thumb (from homepage snapshot builder) |
|---------|-----------------------------------------------|
| **Trending rail** | (`hw_recent_unique_reader_count_7d ≥ 5` **or** `hw_recent_open_count_7d ≥ 10`) **and** `hw_momentum_score > 0` |
| **Most popular rail** | `hw_story_unique_reader_count ≥ 25` **and** `rating_count ≥ 5` **and** `hw_popularity_score > 0` |
| **Hidden gems rail** | `hw_hidden_gem_score > 0` (then composite sort) |
| **Hero “Binge Worthy”** | `hw_bingeability_score ≥ 80` (story hero shortcode) |

Collections / Explore may apply **different** shelf logic while reusing the same benchmark pack—see collections snapshot in Core Systems.

---

## Important formulas (`hw_tracking_recalc_discovery`)

Variables: `o7` opens 7d, `u7` unique readers 7d, `c7` completions 7d, `f7` follows 7d, `r7` reviews 7d, `u` lifetime uniques, `rw` rating_weighted (stars scale ~0–5), `ret3` chapter-3 retention (0–1), `avg` = `hw_avg_chapters_per_session`, `cr` = `hw_story_completion_rate`.

**Bingeability base (`b`), 0–100 scale**

```
b = 100 * ( 0.45 * clamp01(avg / 5)
          + 0.35 * cr
          + 0.20 * max(0, ret3) )
```

**Hidden gem base (`hidden`), 0–100 scale**

```
hidden = 100 * ( 0.45 * clamp01(rw / 5)
               + 0.35 * clamp01(ret3)
               + 0.20 * (1 - clamp01(u / 5000)) )
```

The `u/5000` term rewards **lower absolute reach** (underdog signal) while clamping.

**Momentum base (`mom`), 0–100 scale**

```
mom = 100 * ( 0.28 * clamp01(o7 / 400)
            + 0.24 * clamp01(u7 / 250)
            + 0.18 * clamp01(c7 / 200)
            + 0.16 * clamp01(f7 / 120)
            + 0.14 * clamp01(r7 / 120) )
```

**Final damped scores**

```
hw_hidden_gem_score    = hidden * conf_unique
hw_bingeability_score  = b * conf_unique
hw_momentum_score      = mom * conf_recent
```

(all passed through `hw_score_to_stored` on write.)

### Other discovery scores in the same function

**Critical acclaim** (`hw_critical_score`): let `rw_cl = clamp01(rw/5)`, `rc_conf = clamp01(r/12)`, `rec_n = clamp01(recommend_percent/100)`:

```
critical_raw = 100 * (0.55 * rw_cl * rc_conf + 0.45 * rec_n)
```

**Rising** (`hw_rising_score`) — alias policy, not a parallel board. Let `days_p` = days since publish (GMT), `age_f = max(0, 1 - min(1, days_p/150))`, and `mom_final` = stored `hw_momentum_score`:

```
rising_raw = mom_final * age_f
```

**Critical / Rising / Fandom / Consistency / New & Noteworthy** are all written in `hw_tracking_recalc_discovery()` (`HearthWriteTracking1.php`).

**Fandom** (`hw_fandom_score`): blend of fan strength, fan loyalty, community activity, fan counter, follows+favorites vs audience, recommend percent, 7d return rate, and completion rate:

```
fandom_raw = 100 * (
  0.17*clamp01(fs/100) + 0.17*clamp01(fl/100) + 0.15*clamp01(ca/100)
+ 0.10*clamp01(fc/250) + 0.12*ff_n + 0.12*rec_n
+ 0.09*clamp01(ret7) + 0.08*clamp01(cr)
)
```

where `ff_n = clamp01((follows + favorites) / max(1, log(1 + uniques)))`.

**Consistency** (`hw_consistency_score`) — **not** publish cadence. Let `days` = days since last update (`last_updated` meta or post modified), `rec_w = exp(-days/55)`, and `freq = clamp01((o7 + c7) / max(25, log(1 + uniques)))`:

```
cons_raw = 100 * (0.55 * rec_w + 0.45 * freq)
```

**New & Noteworthy** (`hw_new_noteworthy_score`): same `age_f` (150-day publish fade) as Rising, times an engagement mix of recent uniques, Momentum, and rating count:

```
eng = 0.38*clamp01(u7/100) + 0.32*clamp01(mom_final/100) + 0.30*clamp01(rating_count/5)
new_raw = 100 * age_f * eng
```

Collections primary shelf for New & Noteworthy skips stories older than `hw_new_noteworthy_shelf_max_age_days()` (**90** by default). Thin-list fallback fill uses the **same** max-age helper (no wider 365-day window). The score formula still uses the shared **150-day** publish-age fade (`age_f`); shelves/Explore simply never surface titles past the 90-day eligibility gate.

---

## `hw_popularity_score` (snapshot path)

Popularity is **not** produced inside `hw_tracking_recalc_discovery()`. During **`hw_home_build_snapshot_v1`** / collections snapshot, **`hw_home_compute_popularity_score()`** chooses:

1. **`hw_ranking_popularity_from_benchmarks()`** when a full benchmark pack exists, else  
2. **`hw_ranking_popularity_fallback_norm()`** (log / p90 style norms from the snapshot’s row set).

### Popularity from benchmarks

Let `u_pct`, `f_pct`, `rq_pct` be **`hw_ranking_percentile_rank_0_100`** of uniques, follows, and **rating quality** `rq = rw * min(1, rc/12)` against site sorted arrays.

Rating confidence: `conf = min(1, rc / max(1, rc_p90))` where `rc_p90` is from the **rating_count** distribution profile (default floor 20).

`rating_track = (rw / 5) * 100 * conf`.

**Blend** (filterable):

```
blend = 0.40*u_pct + 0.28*f_pct + 0.22*rq_pct + 0.10*rating_track
```

Then **`hw_ranking_compress_percentile_blend(blend)`**:

```
out = 99 * sqrt(clamp0100(blend) / 100)
```

(with filter `hw_ranking_compress_percentile_blend`).

### Fallback norm (no benchmark pack)

Uses log norms vs p90-style targets from snapshot-derived `norm`:

```
score = 100 * (0.45*u_norm + 0.30*f_norm + 0.25*(r_norm * c_conf))
```

with `u_norm = min(1, log(1+u)/log(1+u_p90))`, analogous for follows, `r_norm = rw/5`, `c_conf = min(1, rc/c_target)`.

---

## Important meta fields

### Written by `hw_tracking_recalc_discovery`

**Inputs (non-exhaustive):** `hw_story_unique_reader_count`, `follow_count`, `rating_count`, `rating_weighted`, `recommend_percent`, `hw_avg_chapters_per_session`, `hw_retention_chapter_3_rate`, `hw_recent_open_count_7d`, `hw_recent_unique_reader_count_7d`, `hw_recent_completion_count_7d`, `hw_recent_follow_count_7d`, `hw_recent_review_count_7d`, fan / community fields, `hw_return_7d_rate`, `last_updated`, publish time, etc.

**Outputs:**  
`hw_hidden_gem_base_score`, `hw_bingeability_base_score`, `hw_momentum_base_score`,  
`hw_unique_reader_confidence`, `hw_recent_activity_confidence`,  
`hw_hidden_gem_score`, `hw_bingeability_score`, `hw_momentum_score`,  
`hw_critical_score`, `hw_rising_score`, `hw_fandom_score`, `hw_consistency_score`, `hw_new_noteworthy_score`,  
plus conversion rates `hw_follow_conversion_rate`, `hw_review_conversion_rate`, `hw_story_completion_rate`.

### Written by snapshot popularity

- **`hw_popularity_score`** — updated per story during snapshot builds.

### Optional percentile mirror meta

If `HW_RANKING_PERSIST_PERCENTILES` is true **or** filter `hw_ranking_persist_story_percentile_meta` returns true, **`hw_ranking_persist_story_percentile_meta()`** writes keys such as `hw_percentile_momentum`, `hw_percentile_hidden_gem`, `hw_percentile_bingeability`, `hw_percentile_popularity`, … plus `hw_percentile_meta_generated_at`.

---

## Benchmark systems

### Transient: `hw_discovery_benchmarks`

- **Builder:** `hw_tracking_recompute_discovery_benchmarks()` — hourly cron `hw_tracking_refresh_discovery_benchmarks`.
- **Content:** Percentiles of **unique readers** and **recent 7d uniques** across all published stories (`unique_readers_p50…p99`, `recent_readers_p50…p99`, max, `generated_at`).
- **TTL:** 30 minutes on set; cron runs hourly (transient refreshed sooner if manually triggered via `admin_post_hw_refresh_discovery_benchmarks`).
- **Merge behavior:** New slice is **`array_merge($prev, $slice)`** so keys added by **`hw_ranking_sync_discovery_transient_from_profiles`** (below) are preserved until overwritten.

### Option: `hw_ranking_site_benchmarks_v1` (`HW_RANKING_SITE_BENCHMARKS_OPTION`)

- **Writer:** `hw_ranking_persist_site_benchmarks_option($profiles, $source)` during homepage / collections snapshot.
- **Reader:** `hw_ranking_get_site_benchmark_profiles()` → `hw_ranking_site_metric_percentile_value($slug, $pkey)`.
- **Purpose:** Stable **multi-metric** profiles (readers, momentum, bounce, etc.) for discovery confidence and hero threshold compares **without** scanning all stories on each `hw_tracking_recalc_discovery()` call.

### Sync from profiles to transient

`hw_ranking_sync_discovery_transient_from_profiles($profiles)` rebuilds **`hw_discovery_benchmarks`** entries (unique/recent/follow_conversion/recommend/bounce slices, `generated_at`) with TTL **7 days**—aligning hero / shortcode read paths with snapshot-era distributions.

---

## Percentile systems

### Distribution profile

`hw_ranking_distribution_profile($values)` → `p50…p99`, min, max, count using `hw_tracking_percentile()` for interpolation consistency.

### Percentile rank (0–100)

`hw_ranking_percentile_rank_0_100($value, $sorted_asc)` computes a **mid-rank** percentile:

```
less = count(x < v); le = count(x ≤ v)
percentile = 100 * ((less + le) / 2) / n
```

### Rating quality auxiliary

Used in benchmarks and popularity:

```
rq = rating_weighted * min(1, rating_count / 12)
```

(attaches star average to a **confidence-scaled** review volume.)

### List composite (ranking separation)

`hw_ranking_list_composite_score($stored, $sorted_metric_asc)`:

```
p = percentile_rank_0_100(stored, sorted_metric)
p_adj = 99 * sqrt(clamp0100(p) / 100)
return w * stored + (1 - w) * p_adj
```

Default **`w = 0.52`** from filter `hw_ranking_list_composite_stored_weight`—slightly favor the **absolute** stored score vs **where the story sits** in the current catalog distribution.

---

## Ranking update flow

```mermaid
flowchart TB
  subgraph events [Tracking / interaction events]
    E1[Chapter open / complete / time / scroll]
    E2[Recent open events → 7d counters]
    E3[hw_interaction_event follow/review]
  end
  subgraph recalc [Per-story]
    R[hw_tracking_recalc_discovery story_id]
    M[Write base + confidence + final scores to post meta]
  end
  subgraph periodic [Periodic / batch]
    B1[Hourly hw_tracking_recompute_discovery_benchmarks]
    B2[Snapshot hw_ranking_build_benchmark_pack]
    B3[Persist hw_ranking_site_benchmarks_v1 + sync transient]
    P[Recompute hw_popularity_score per story in snapshot]
  end
  E1 --> R
  E2 --> R
  E3 --> R
  R --> M
  B1 --> B2
  B2 --> B3
  B2 --> P
```

**Call sites (examples):** chapter open/complete/time handlers in `HearthWriteTracking1.php`; `hw_tracking_handle_interaction_event` on `hw_interaction_event`; optional **`hw_collections_recalc_discovery_on_build`** pass when building collections snapshot (**default off** — scores are not rebuilt on every collections cron).

---

## Important helper functions

| Function | Role |
|----------|------|
| `hw_tracking_recalc_discovery($story_id)` | Single-story discovery score regeneration. |
| `hw_tracking_recompute_discovery_benchmarks()` | Catalog-wide percentile baselines → `hw_discovery_benchmarks`. |
| `hw_tracking_get_discovery_benchmarks()` | Merged benchmark array for confidence + hero. |
| `hw_ranking_build_benchmark_pack($rows)` | Profiles + sorted arrays for all metric slugs. |
| `hw_ranking_composite_for_metric_slug($slug, $row, $sorted)` | List sort key blending stored score + percentile. |
| `hw_ranking_popularity_from_benchmarks()` / `_fallback_norm()` | Popularity scalar for `hw_popularity_score`. |
| `hw_ranking_row_percentile_ranks()` | Full percentile map for optional persistence. |
| `hw_ranking_sync_discovery_transient_from_profiles()` | Align `hw_discovery_benchmarks` with snapshot profiles. |
| `hw_home_compute_popularity_score()` | Snapshot entry point for popularity writes. |

---

## Dependencies

- **WordPress:** post meta, options, transients, cron.
- **Tracking tables:** `hw_tracking_events` powers 7d counters and follow/review recency meta that feed momentum.
- **Score storage helper:** `hw_score_to_stored()` (defined in Core Systems / Tracking / Metrics—first load wins).
- **Snapshots:** Homepage and collections rebuilds expect `hw_ranking_*` to be loadable (Core Systems `require`s `HearthWriteRankingBenchmarks.php` when readable).

---

## Scalability considerations

1. **`hw_tracking_recalc_discovery` per event:** Work is **O(1)** per story per request but runs on **hot paths** (chapter open, etc.). Avoid adding heavy global queries inside it; prefer reading meta + small aggregates already maintained elsewhere.
2. **`hw_tracking_recompute_discovery_benchmarks`:** **O(n)** over all stories hourly—acceptable at moderate scale; watch runtime if catalogs grow into six figures.
3. **Snapshot benchmark pack:** **O(n)** over stories with multiple sort arrays—same concern; already batched in cron, not per visitor.
4. **Optional `hw_percentile_*` meta:** When enabled, snapshot persistence does **many `update_post_meta` calls**—impacts build time and DB write volume.
5. **Transient vs option TTL mismatch:** Tracking benchmarks refresh hourly with a 30-minute transient cap; ranking sync may set a **7-day** `hw_discovery_benchmarks`—operators should understand which keys are **authoritative** for a given read path (site option vs merged transient).

---

## Future ranking expansion considerations

- **New public score:** Add base + confidence in `hw_tracking_recalc_discovery()`, extend `hw_ranking_benchmark_metric_slugs()` + collectors, map a slug in `hw_ranking_composite_for_metric_slug()` if list-ranked.
- **Tune without forks:** Filters already exist for blend weights, composite stored weight, compression, discovery transient payload, and optional percentile persistence.
- **Separate concerns:** Keep **event-driven** scores in tracking; keep **catalog-relative** normalization and **popularity** in ranking/snapshot layers to avoid duplicating business logic.
- **Personalized ranking:** Global scores remain in meta; per-reader reranking should be an **overlay** (small candidate set + cached)—avoid recomputing global percentiles per user.

---

*Last reviewed against `HearthWriteTracking1.php` (`hw_tracking_recalc_discovery`, benchmarks) and `HearthWriteRankingBenchmarks.php` (composites, popularity, persistence).*
