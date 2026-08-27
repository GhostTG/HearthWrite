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

See [`writing-arena.md`](writing-arena.md). Phase 2 (guest voting, Story promotion, email fanout, Studio analytics) remains planned.

## Community (in progress / v1 scaffold shipped)

**Goal:** Fans connect around stories and genres — not a second chapter-comment system.

| Surface | Behavior |
|---------|----------|
| Story page **Community** tab | Compact topic list + weekly pulse (topics/replies this week, hot topic) + create topic; links to full story space |
| `/communities/` hub | Discord-style Explore: left genre filters + search, center community cards; **Your communities** joined strip for logged-in members |
| Data | `hw_community_topics`, `hw_community_replies`, `hw_community_votes`, `hw_community_reactions`, `hw_community_members` |
| Engagement | Reddit-like up/down + emoji reactions; **per-community** scores in `hw_community_reputation` table; **profile total** user meta `hw_community_reputation` feeds review weight (**Commons trust**) |
| Profile | `[hearthwrite_profile]` + `/profile/` — dual-track RPG (Wanderer + Emberwright), seals, tiered badges, showcase; Commons trust (reputation) stays separate from XP and from Dedication |
| Moderation | Report AJAX + soft-hide (story authors / admins); `status` on topics/replies |
| Studio | `/studio/?hw_dashboard=community` — heat (hot/unanswered topics) + open report queue |
| Code | `HearthWriteCommunity.php`; shortcodes `[hearthwrite_story_community]`, `[hearthwrite_communities]` |

**Later (P2 — not shipped):** author announcements / pinned topic type, fan-activity analytics that count topics/replies (not WP comments), digest polish.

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

**Later (P2):** staff status chips (Planned / Shipped), duplicate detection, email notify on high-score items.

## Community Wave C (shipped)

| Item | Behavior |
|------|----------|
| Topic tags | Catalog tags on topics; filter chips on community lists |
| Studio report queue | `/studio/?hw_dashboard=community` — open reports, hide+resolve / dismiss |
| Profile bios | Editable bio + opt-in weekly digest on `/profile/` |
| Email digest | Weekly cron (`hw_community_weekly_digest`) for opted-in users |

**Later (P2):** richer announcement tools, fan-activity analytics that count topics/replies (not chapter likes), digest polish.

## Discovery label: Strongest Fans

Public UI for `hw_fandom_score` shelves/sorts is labeled **Strongest Fans** (not “Fandom”). Meta key unchanged.

## Rankings board (shipped)

| Item | Detail |
|------|--------|
| Route | `/rankings/` · `[hearthwrite_rankings]` |
| UI | Vertical animated list + sticky category switcher bar |
| Boards | Momentum, Popular, Rising, Hidden Gem, Bingeable, Critically Acclaimed, Strongest Fans |
| Data | Collections/home snapshot IDs first; cached meta sort fallback |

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

- expanded monetization
- advanced author dashboard
- improved recommendation systems
- branch foundations
- enhanced collections/discovery
- community moderation + genre depth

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
