# HearthWrite discovery / analytics event catalog

Foundation document only — **no new collectors**. Maps existing product signals for future recommendation work.

## Event stream (`hw_tracking_events`)

| Logical name | Stored `event_type` (typical) | Source |
|--------------|-------------------------------|--------|
| `story_open` / chapter open | `open` | `HearthWriteTracking1.php` |
| `chapter_complete` | `completion` | Tracking AJAX milestones |
| `follow` | follow-related events / interaction table | Core + tracking |
| `review` | review events | Interactions |

Exact enums: see `docs/tracking-system.md`.

## Idempotent marks (`hw_tracking_marks`)

Boolean facts per reader (retention buckets, bounce, first open, etc.) via `hw_tracking_mark()` / `INSERT IGNORE`.

## Interaction facts (`hw_reader_interactions`)

Follow, favorite, reader_status, etc. — scalable table; rollups in post meta.

## Materialized discovery scores (post meta)

| Signal | Meta / slug | Notes |
|--------|-------------|-------|
| Rising | `hw_rising_score` | Already computed |
| Hidden gems | `hw_hidden_gem_score` | Already computed |
| Momentum | `hw_momentum_score` | Already computed |
| Popularity | `hw_popularity_score` | Snapshot-owned |
| Bingeability / fandom / … | see `docs/discovery-ranking.md` | |

## Product intent (future public UI — not in this program)

- Rising stories → rising score + recent opens
- Hidden gems → hidden_gem score + low exposure
- Emerging authors → aggregate rising across author stories
- Trending genres → taxonomy + recent engagement
- Reader retention → completion / return marks

Do **not** duplicate these pipelines. Extend writers in Tracking / Metrics / Ranking benchmarks only when product requires it.
