# Hearthwrite System Overview

# Project Summary

Hearthwrite is a large-scale WordPress-based web serial platform focused on:
- advanced discovery
- fair monetization
- deep reader analytics
- strong author visibility
- immersive UI/UX
- scalable architecture

Core philosophy:
- scalable systems
- minimal regressions
- long-term maintainability
- immersive ember/parchment visual identity
- incremental improvements over rewrites

---

# Tech Stack

## Core Stack
- WordPress.org
- Kadence Theme
- Pods Framework
- WPCode
- Custom PHP systems
- Custom AJAX systems
- Table-backed interaction storage

## Local Development
- XAMPP
- Localhost WordPress environment

---

# Core Architectural Principles

- Preserve backward compatibility whenever possible.
- Prefer incremental edits over full rewrites.
- Avoid duplicate business logic.
- Prefer scalable database-backed systems.
- Preserve existing interaction systems.
- Prefer offline/snapshot calculations for expensive rankings.
- Use scoped CSS selectors.
- Preserve immersive ember/parchment design language.

---

# Major Systems

# Story System

Core features:
- story hero
- chapter system
- reviews
- follows
- favorites
- reader lists
- stats
- community/discussion
- reading progress
- recommendations

Key shortcode:
- [hearthwrite_story_hero]

---

# Tracking System

Tracks:
- chapter opens
- unique readers
- reading sessions
- scroll milestones
- completion tracking
- time spent reading
- interaction engagement

Important behaviors:
- completion triggered at 90% scroll
- tracking uses AJAX requests
- tracking includes nonce validation

Important tables:
- hw_tracking_marks
- hw_tracking_state
- hw_tracking_sessions
- hw_tracking_events
- (+ signals and related tracking installer tables — see [`database-schema.md`](database-schema.md))

---

# Interaction System

Supports:
- follows
- favorites
- likes
- reviews (`hw_story_reviews`) + review votes
- reader lists

Architecture:
- table-backed storage
- incremental updates preferred
- avoid expensive recounts

Important tables:
- hw_reader_interactions
- hw_story_reviews
- hw_review_votes
- hw_chapter_likes
- hw_reader_lists
- hw_reader_list_items

---

# Homepage Discovery System

Architecture:
- snapshot-driven homepage
- offline-generated rankings
- homepage reads only snapshot data

Sections:
- Featured
- Trending Now
- Most Popular
- Recently Updated

Snapshot key:
- hw_home_snapshot_v1

Refresh cadence:
- approximately every 15 minutes

---

# Ranking Systems

## Trending
Uses:
- hw_momentum_score

Goals:
- medium volatility
- confidence dampening
- anti-noise thresholds

## Popular
Uses:
- unique readers
- follows
- ratings
- rating confidence

Stored score:
- hw_popularity_score

---

# UI / Design Standards

Theme:
- ember/parchment aesthetic
- immersive reading environment
- warm cinematic styling

Rules:
- avoid harsh white sections
- maintain readability
- maintain spacing hierarchy
- preserve responsive layouts
- avoid generic WordPress appearance

---

# CSS Standards

- prefer scoped CSS
- avoid global overrides
- avoid !important unless necessary
- preserve component isolation
- minimize regressions

---

# WordPress Standards

- preserve shortcode compatibility
- preserve nonce validation
- preserve AJAX infrastructure
- avoid WPCode fragmentation
- prefer reusable helper functions

---

# Platform identity unification (shipped)

Engagement, progression, and profile surfaces share a **hook-first contract** (see [`progression-system.md`](progression-system.md), [`interaction-system.md`](interaction-system.md)):

- **One authoritative record per action** — domain modules write SoT tables/meta, then emit hooks.
- **Separate dimensions** — Commons Trust ≠ dual-track XP ≠ Weekly Prompt applause ≠ Studio Fan Score ≠ Dedication.
- **Profile is a consumer** — no XP grants, badge evaluation (`*_milestones_recalc`) or trust recalc on any render (profile, Studio, nav, Home). Enforced by `GamReadOnlyRenderTest` (v3; current code still recalcs on render — see `gamification.md` §3.3).
- **Gamification rules** — single source of truth in [`gamification.md`](gamification.md).
- **Phases 0–7 complete:** discussion hooks, progression SoT repair, Dedication fix, Trust quality policy, composed activity feed, profile Activity tab, expanded quest catalog, HearthCoin touchpoint docs.

Dev tools: `wp hw gam …` (ledger, rebuild, reverse, badges, flags, audit, migrate-v3); `tools/hw-snapshot-progression-state.php` (snapshots; `--reconcile` retired in v3); `tools/hw-audit-trust-scores.php` (`--recalc` for trust policy preview).

---

# Current Major Features (shipped)

- story pages + chapter reader
- homepage / explore / collections discovery (snapshots + React hubs)
- tracking, reviews (`hw_story_reviews`), favorites, follows, reader lists
- Author Studio (`/studio/`) — analytics, manage, community, art, monetization panels
- Jobs Board / Callings (`/job-board/`) — Phases 1–3 + discovery quarantine; see [`quest-board-system.md`](quest-board-system.md)
- HearthCoin wallet — Embers (hard) + Wisps (soft); Premium hub scaffold; Studio ads v1
- Communities, feeds, DMs, dual-track RPG, Weekly Prompts, Guidebook, moderation Phase 1

---

# Planned Features

- **Expanded monetization** — live Stripe Premium checkout, paid chapters (flag-gated), un-archived artist market
- internal promotions polish
- writing tree system (vision — [`writing-tree.md`](writing-tree.md))
- recommendation / discovery depth beyond current shelves
- Story / chapter React islands (later waves — [`frontend-architecture.md`](frontend-architecture.md))
- community moderation Phases 2–3

---

# Important Development Rules

- Never rewrite large systems unnecessarily.
- Preserve existing functionality.
- Explain likely regressions before editing.
- Prefer minimally invasive fixes.
- Always inspect dependencies before changing shared systems.

---

# Waves 1–4 Promise-Parity Additions (Dec 2026)

- **Wave 1 (Foundations):** Shared Stripe Connect & webhook routing, creator payout ledger, and Clay design token compliance across Studio and reader surfaces.
- **Wave 2 (Monetization & Cosmetics):**
  - Completed-arc DRM-free downloads (EPUB/PDF/HTML, 90% author share) and Studio Monetization Arc Downloads manager.
  - Author-tied cosmetics (70% author share) with Studio Cosmetics creation and Profile/Shop equip flow.
  - Certified URL/DOCX/EPUB serial import polish and monetization audit wiring.
- **Wave 3 (Premium, Founding 100 & Creator Last-Mile):**
  - Reader ($4.99/mo) & Author ($9.99/mo) Premium perk parity (ad-free reading, 2× Ember boosts, priority discovery, 50 GB art storage, analytics exports).
  - Founding 100 seat counter, eligibility evaluator, and 1-click admin grant.
  - Creator last-mile UIs: Hearth Recommendations & Author Swaps (searchable story picker), Reader Follow Digest opt-in & cadence, Subscriber CSV export & Announcement composer, KU Volume Stubs + Story TOC `Stubbed` badge, EPUB 3 & Cross-Post export buttons, and Chapter Atlas Map embed dropdown.
- **Wave 4 (Mobile PWA, TTS, Performance & Ops):**
  - Styled offline chapter reading (`sw.js` v2 caching chapter HTML + Clay CSS/JS assets with `ignoreSearch: true`), "Save next 10 chapters" batch button, offline saved counter, and PWA install prompt.
  - Sentence-chunked reader TTS with pause/resume/stop, active paragraph highlight (`.hw-tts-active`), voice & speed selectors, and Chrome 15s keepalive workaround.
  - Performance & ops: lazy-loaded `reader-atlas` on Lore Map / Atlas click (336 KB → 2.1 KB gz first-load), React-free `weekly-prompt` (60 KB → 0.5 KB gz), retired 2,501 LOC of unused `?hw_ui=php` hub fallbacks, configurable marketing CDN base URL + upload script, and Redis/system-cron ops runbook.
