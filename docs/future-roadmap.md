# Hearthwrite Future Roadmap

# Core Long-Term Vision

Hearthwrite aims to become:
- a creator-first web serial ecosystem
- a discovery-focused reading platform
- an analytics-driven publishing platform
- a collaborative storytelling platform

---

# V1 Priorities

- polished story experience
- discovery systems
- analytics foundation
- interaction systems
- immersive UI
- scalable architecture

---

# Near-launch additions (post Wave 0–5)

These extend the quality-gated launch roadmap without rewriting prior waves. **Do not edit the Cursor plan file**; track here.

## Weekly Prompts — **shipped (v1)**

See [`weekly-prompt.md`](weekly-prompt.md). Phase 2 (guest voting, Story promotion, email fanout, Studio analytics) remains planned.

## Community (legacy discussion + first-class rebuild)

**Canonical contract:** [`social-system.md`](social-system.md) — first-class `hw_communities`, posts/feeds, React islands.

| Surface | Behavior |
|---------|----------|
| Story page **Community** tab | Compact topic list + weekly pulse; story-scoped boards kept |
| `/communities/` hub | React discovery + room when `HW_COMMUNITIES_REACT`; PHP explore hub is fallback only |
| `/social/` | Social activity feed island (For You / Following / Communities); never `/` or `/feed/` |
| Data (legacy boards) | `hw_community_topics`, replies, votes, reactions, members + Commons Trust |
| Data (social v2) | `hw_communities`, memberships, invites, `hw_social_posts`, appreciations, topic follows |
| Engagement | Appreciate (posts); board votes remain for topics; Commons Trust unchanged as sole reputation |
| Profile | Posts tab + joined first-class communities; Commons trust separate from XP |
| Code | `HearthWriteCommunity.php`, `HearthWriteSocial*.php`; shortcodes `[hearthwrite_communities]`, `[hearthwrite_feed]` |

**Later (P2):** author announcements, digest polish, full profile React island.

## Community Wave B (shipped)

- Per-community vs profile-total reputation
- Soft moderation (report + hide/unhide)
- Profile reputation surface

## Platform suggestions (shipped)

| Surface | Behavior |
|---------|----------|
| `/suggestions/` | `[hearthwrite_suggestions]` — public feedback board (post, upvote, reply) |
| Data | Reuses `hw_community_topics` with `scope_type=platform`, `scope_id=0` |
| Categories | Feature, Bug, UI/UX, Discovery, General (`hw_cat` filter) |
| Sort | Top (score) / New (`hw_sort`) |
| Code | `HearthWriteSuggestions.php`; UI via `hw_community_render_topics_panel()` platform variant |
| Visual | Ivory `--hw-fe-*` + cinematic stage (`HearthWriteSuggestions.css`) |

**Later (P2):** staff status chips (Planned / Shipped), duplicate detection, email notify on high-score items.

## Community Wave C (shipped)

| Item | Behavior |
|------|----------|
| Topic tags | Catalog tags on topics; filter chips on community lists |
| Studio report queue | `/studio/?hw_dashboard=community` — open reports, hide+resolve / dismiss |
| Profile bios | Editable bio + opt-in weekly digest on `/profile/` |
| Email digest | Weekly cron (`hw_community_weekly_digest`) for opted-in users |

**Later (P2):** richer announcement tools, fan-activity analytics that count topics/replies (not chapter likes), digest polish.

## Discovery label: Strongest Fans (retired)

Public **Strongest Fans** shelves/sorts are **retired**. Legacy Collections slug `strongest-fandoms` redirects to Trending. Meta `hw_fandom_score` may still be computed internally — do not re-expose as a public L2 shelf. See [`discovery-ranking.md`](discovery-ranking.md) and [`stats-taxonomy.md`](stats-taxonomy.md).

## Rankings board (retired → Collections)

Standalone `/rankings/` is retired. Ranked shelves live on **Collections**; legacy URLs 301 to `/collections/`. Scoring helpers in `HearthWriteRankings.php` remain for snapshots. Retired podium HTML is in `HearthWriteRankingsRender.php` (not auto-loaded).

## Author dashboard integrity

Low-data mode (`HW_AUTHOR_DASHBOARD_LOW_DATA_MODE`) must **only** show N/A banners — never invent metrics. Seeded numbers belong exclusively to explicit **demo mode**.

## Studio: demo catalog, manage hub, milestones (v1)

| Piece | Behavior |
|-------|----------|
| Demo story seed | Admin link on Analytics: `hw_seed_demo=1` creates **Emberlight Preview (Demo)** with seeded chapter/story meta; selecting it (or `hw_demo=1`) enables demo charts |
| Community studio | Per-story cards with topics/replies/open reports; focus via `?story_id=` |
| Manage hub | `/studio/?hw_dashboard=manage&story_id=` — story hub linking Chapters / Analytics / Community |
| Chapters UI | Story-scoped list + editor first visual pass |
| Author tiers | `HearthWriteAuthorMilestones.php` — XP from publish/readers/follows/ratings/community; tiers Ember Spark → Legend of the Ember; milestones stored in user meta + tiered badge families via progression |
| Dual-track profile RPG | `HearthWriteProgression.php` + `HearthWriteReaderMilestones.php` + `HearthWriteProfile.php` — Wanderer/Emberwright XP, tiered badges, quests, streaks |

## Guidebook (shipped)

User-facing handbook at `/guidebook/` (`hw_guide` CPT + `[hearthwrite_guidebook]`). Help (`/help/`) redirects here. Seed covers shipped features only — see `docs/guidebook-system.md`.

---

# V2 Priorities

- **expanded monetization** — Stripe-live Premium, paid chapters, artist market revival (wallet/Wisps/Embers/Studio ads already shipped; see [`monetization-system.md`](monetization-system.md))
- improved recommendation systems
- branch foundations (Writing Tree V1)
- enhanced collections/discovery depth
- community moderation Phases 2–3 + genre depth

> **Shipped (do not re-list as V2):** Jobs Board Phases 1–3 ([`quest-board-system.md`](quest-board-system.md)); Author Studio ([`author-dashboard.md`](author-dashboard.md)).

---

# V3 Priorities

- Writing Tree expansion
- recursive branching
- advanced recommendation engines
- ecosystem-scale analytics
- creator economy maturity

---

# Long-Term Strategic Goals

- creator retention
- fair discovery
- reader immersion
- sustainable monetization
- collaborative storytelling
- analytics leadership
