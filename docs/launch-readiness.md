# Hearthwrite launch readiness

Living checklist for the market-launch improvement program. Update phase status as work ships.

**Baseline snapshot:** branch `pre-market-launch-snapshot`, tag `pre-market-launch-2026-08-26`, DB `infra/backups/hw-db-20260827-001725.sql`.

---

## Phase 0 — Production foundation

| Item | Acceptance | Status |
|------|------------|--------|
| Loader flag true | `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` in wp-config | verify locally |
| Drift CI | `php infra/bin/hw-infra.php drift --ci` PASS | run before deploy |
| Shared helpers | `HearthWriteHelpers.php` owns `hw_score_to_stored` | shipped |
| Smoke URLs | 8+ paths in `infra/config/urls.local.json.example` | shipped |
| Browser smoke | `infra/browser/tests/smoke.spec.js` title + suggestions tests | shipped |
| Ops runbook | Smoke URL table updated | shipped |

---

## Phase 1 — Reader wedge

| Item | Acceptance | Status |
|------|------------|--------|
| Homepage genre tiles | 6–8 chips → Explore `?genre=` | shipped |
| Homepage lanes | Trending + New + Continue (+ optional Hidden Gems) | shipped |
| Explore simple mode | Default 4 sorts; advanced accordion | shipped |
| Public badges | Trending / Hidden Gem / Consistent on cards | shipped |
| Story page | Art tab shipped (author approval; screening hook) | shipped |
| Moderation baseline | Shared media screen + operator queue + pattern filter + flat reports | shipped |
| Reader prefs sync | Logged-in AJAX save/load | shipped |
| Genre onboarding | Profile genre pick (3) | shipped |

**Smoke:** homepage, explore, sample story, sample chapter — HTTP &lt; 400.

---

## Phase 2 — Author wedge

| Item | Acceptance | Status |
|------|------------|--------|
| Launch checklist | Manage hub panel with gates | shipped |
| Import copy | Create Story onboarding explains verify | shipped |
| RR migration guidance | Guidebook `/guidebook/topic/importing-a-story/` (legacy `/migrate-from-royal-road/` → 301) | shipped |

---

## Phase 3 — Trust & growth

| Item | Acceptance | Status |
|------|------------|--------|
| Originality page | `/originality/` + Guidebook seed | shipped |
| Rankings methodology | Guidebook `/guidebook/topic/how-discovery-decides/` (legacy `/how-rankings-work/` → 301) | shipped |
| Community announcements | Pinned topic type | shipped |
| Suggestions status | Planned / In progress / Shipped | shipped |
| JSON-LD | Story + chapter structured data | shipped |
| SEO titles | Communities + Arena facets | shipped |

---

## Phase 4 — Monetization

| Item | Acceptance | Status |
|------|------------|--------|
| Ledger schema | Documented in `database-schema.md` | shipped |
| Native Author Memberships (90/10), Card Tips, Advance Chapters | W2A (`HearthWriteAdvanceChapters.php`, `HearthWriteMembershipWidget.php`, Stripe Elements/Checkout) | shipped |
| Chapter Ad Revshare (70% net) | W2B (`HearthWriteChapterAdRevshare.php`, migration 0017) | shipped |
| Completed-Arc DRM-Free EPUB Downloads (90/10) | W2C (`HearthWriteArcDownloads.php`, migration 0018) | shipped |
| Author-Tied Story Cosmetics (70/30) | W2D (`HearthWriteAuthorCosmetics.php`) | shipped |
| Reader Premium 13/13 Perk Parity & Founding 100 | W3A/W3B (`HearthWritePremiumPerks.php`, `HearthWriteFoundingCohort.php`) | shipped |
| Creator Last-Mile Kit & PWA Offline + TTS | W3C/W4A (KU stubbing, EPUB3, digest/CSV, Atlas embed, offline PWA + TTS) | shipped |
| Wisps (soft currency) & Embers (hard currency) | Full wallet + ledger + Stripe Connect payout flow | shipped |
| Moderation Hardening & `/support/` Center | UGC ban enforcement across all write endpoints, full queue `Remove` actions, `[hearthwrite_support]` | shipped |

---

## Phase 5–6 — Polish

| Item | Acceptance | Status |
|------|------------|--------|
| Guest nav IA | Simpler primary links for logged-out users | shipped |
| Story Health headline | Manage hub composite score | shipped |
| Doc sync | story-page, guidebook, future-roadmap | shipped |
| Sharing SEO | Story/chapter/profile meta descriptions + Open Graph/Twitter; JSON-LD Article+Book; noindex on wallet/settings/studio/messages/notifications/cosmetics | shipped 2026-09-13 |
| Cosmetics money integrity | Spend refund on grant fail; table existence guard; no stacked pack+shop badges | shipped 2026-09-13 |

---

## Pre-deploy gate (every release)

```bash
php infra/bin/hw-infra.php drift --ci
php infra/bin/hw-infra.php report
php infra/bin/hw-uptime-check.php
php infra/bin/hw-backup-verify.php --create
```

Browser (optional): `cd infra/browser && npx playwright test --grep @smoke`

---

## Release quality program (ongoing QA)

Feature phases 0–6 above are **shipped**. Ongoing launch QA — reader polish, author journey, theme packs, migration soak, and the full release gate — lives in **[`release-quality-checklist.md`](release-quality-checklist.md)**.
