# Jobs Board system

Architecture contract for Hearthwrite’s peer-first **Jobs Board** marketplace (labor / craft help).

**Legacy synonym:** “Callings” — kept in table names (`hw_calling_*`), AJAX actions, and some helper prefixes for backward compatibility. Product copy and docs use **Jobs Board** / **job**.

**Phases 1–3 shipped** (platform + escrow + peer posting hard launch). Disputes ops + anti-farm + rating quarantine closure are live; peer templates stay **hybrid / poster_confirm** (auto_hook peer deferred).

| Related | Doc / code |
|---------|------------|
| Personal daily/weekly quests | [`progression-system.md`](progression-system.md), `hw_progression_quest_state()` |
| Ledger / Embers (hard) + Wisps (soft) | [`monetization-system.md`](monetization-system.md) |
| Organic scores | [`discovery-ranking.md`](discovery-ranking.md) |
| Schema | [`database-schema.md`](database-schema.md) § Jobs Board / Callings |
| UI mockups | Archived under `tools/archive/design-kit-mockups/` (git history holds older paths). |
| Weekly Prompt (not this board) | [`weekly-prompt.md`](weekly-prompt.md) |

**Status:** Peer paid jobs **enabled by default** via option `hw_calling_peer_posting_enabled` (default true) + filter `hw_calling_peer_posting_enabled`. Disable with `update_option('hw_calling_peer_posting_enabled', 0)` or `add_filter(..., '__return_false')`.

| Phase 1–3 code | Path |
|--------------|------|
| Board bootstrap | `PHP/HearthWriteQuestBoard.php` — quarantine predicate, catalog, claim/settle hooks, URLs (always loaded) |
| Discovery ingest gate | `PHP/HearthWriteDiscoveryIngest.php` — the single chokepoint every discovery writer consults |
| Board hub UI | `PHP/HearthWriteQuestBoardRender.php` — shortcode, enqueue, `hw_calling_claim` (lazy on `/job-board/`). Detail, My Jobs, and Post render in `HearthWriteQuestBoardDetail.php`, `HearthWriteQuestBoardMine.php`, `HearthWriteQuestBoardPost.php` |
| Embers escrow | `PHP/HearthWriteHearthCoin.php` — pool hold, slot release/refund, cancel remaining-slot refund (15% platform cut at payout) |
| Standing / anti-farm | `PHP/HearthWriteCallingStanding.php` — age, reciprocal settle damp, bot gate |
| Job tables / peer CRUD | `PHP/HearthWriteCallingStore.php` — create/claim/submit/accept/reject/cancel/disputes |
| Ratings quarantine | `PHP/HearthWriteRatings.php` — exclude attributed reviews from `rating_weighted` |
| Styles / JS | `CSS/HearthWriteQuestBoard.css`, `JS/HearthWriteQuestBoard.js` |
| Shortcodes | `[hearthwrite_job_board]`, `[hearthwrite_quest_board]`, `[hearthwrite_callings]` |
| Page | Auto-ensured `/job-board/` (renames legacy `/quest-board/`) |
| Claim AJAX | `hw_calling_claim` (platform), `hw_calling_claim_peer` (peer) |
| Quarantine helper | `hw_calling_score_quarantine( $user_id, $story_id )` |
| Claims storage | User meta `hw_calling_claims_v1` (platform) + table `hw_calling_claims` (peer) |
| Board views | `/job-board/` · `?view=mine` · `?view=post` · `?calling={key}` · `?calling=peer_{id}` |
| Nav | **Social** flyout: Communities + Job Board (desktop + mobile) |

---

## Live page views (shipped)

| URL | Design | Purpose |
|-----|--------|---------|
| `/job-board/` | Clay browse (J-d2). Centered 1344px frame at every desktop width | Post / My Jobs, Your board snapshot, Tonight’s Official, search and sort, open-job list |
| `/job-board/?view=mine` | Clay My Jobs | Posted, active claims, review queue, history. Standing numbers are KPI tiles. Cancel, submit, accept, and reject stay on those rows. A rejected peer claim in History can open a dispute |
| `/job-board/?view=post` | Clay post form | One form tray (title, template, story, reward, slots, scope) and an escrow tray. Cancel, or Hold Embers & publish |
| `/job-board/?calling={key}` | Clay detail | Platform or `peer_{id}`: breadcrumb, hero tray (chips, KPIs, claim), brief, steps, claimants, and the poster’s other open jobs when those rows exist. A claimed official job’s filled button is the work link, with My Jobs beside it. A claimed peer job continues in My Jobs |

**Product name:** Jobs Board.

On phones, Open jobs appears before Tonight's Official and the personal snapshot. The snapshot uses one four-stat row, and My Jobs remains in the title row.

The hub no longer paints the explore or My Jobs atmosphere images. Ivory comps under `tools/archive/` are historical.

---

## Locked product decisions

- **Primary model:** Peer / community Jobs Board marketplace (authors, communities, later readers post work).
- **Secondary:** Platform-authored jobs (onboarding, seasonal, health) — same job object, `source=platform`.
- **Not** a second Arena; Weekly Prompts stay Challenges.
- **Not** a parallel XP engine. Official jobs pay **Wisps**; peer jobs pay **Embers**. Dual-track XP stays on reading and Progress goals.
- **Boosts / internal ads:** capped board / dedicated promo-rail overlay only — never rewrite `hw_tracking_recalc_discovery()` organic scores. Overlay boosts may use **Wisps**; cash stakes use **Embers**.
- **Discovery quarantine:** Board traffic, prize size, boost spend, and job-attributed acts do **not** feed organic discovery or ranking-facing story stats.
- **Rating quarantine:** Reviews written while score-quarantined are flagged and skipped by `hw_recalculate_story_ratings()` for public aggregates (`rating_weighted`); personal “my rating” stays intact.
- **Critique vs public review:** Jobs may request **review labor** (beta, critique packet, manuscript notes) on the job response surface. Jobs must **not** require or reward a **public story-page review / star rating** (`hw_review_submitted` is not a completion path). Engagement tasks (comments/votes/follows) are permanently excluded.
- **Poster spend caps:** Daily and/or weekly **reward budget** (Embers escrowable across all of a poster’s jobs). Split freely; never exceed the period cap.
- **Embers (hard)** via monetization scaffold: peer stakes, tips, listing fees — never buys Trust, XP/tiers, Arena votes, review stars, or organic Rankings. **Platform cut 15%** at job payout (`hw_monetization_fee_bps_jobs`).
- **Cancel safety:** `hw_calling_cancel_peer_calling` refunds **unclaimed slots only**; active claims keep escrow until settle.
- **Peer verify mode (v1 hard launch):** templates stay **hybrid / poster_confirm**; peer `auto_hook` deferred.
- **Anti-farm:** min account age (default 7d), email verified for post / paid claim, reciprocal settle damping, optional Turnstile.

Personal Progress quests remain. The board **surfaces and extends** engagement; it does not replace that checklist. Use **Jobs Board** / **job** in product copy; do not confuse with `hw_progression_quests` user meta.

---
## North star: three-party positive loop

```mermaid
flowchart LR
  poster[Poster_author_or_community]
  claimer[Claimer_reader_or_helper]
  platform[Platform]
  core[Core_actions_read_write_feedback]
  poster -->|"posts calling + stake"| board[Callings_board]
  claimer -->|"claims + does real work"| core
  core -->|"verified completion"| claimer
  claimer -->|"Wisps_or_Embers_board_standing"| claimer
  core -->|"labor_feedback_not_rank_juice"| poster
  board -->|"optional_boost_fee"| platform
  platform -->|"capped_overlay_slots_only"| board
```

| Party | Gains (legitimate) | Must not gain by |
|-------|-------------------|------------------|
| **Poster** | Craft labor: beta eyes, critique, community help | Buying Rankings, momentum, follows-as-score, fake heat |
| **Claimer** | Wisps (official) or Embers (peer), board standing | Empty clicks; spam claims |
| **Platform** | Activity quality, overlay fees, healthier loops | Pay-to-win Rankings or sold identity scores |

**Core-respect rule:** Every template resolves to a **verifiable** domain action (or structured calling-response artifact). The board pays for **work done**; it does not sell **discovery**.

**Honest poster value prop:** Hire help to improve the story — not to climb Explore/Rankings.

---

## Domain model

Do **not** overload user meta `hw_progression_quests` for peer posts. Table-backed entities (**shipped**): `hw_callings`, `hw_calling_claims`, `hw_calling_disputes`, optional board-standing counters. See [`database-schema.md`](database-schema.md).

### Calling fields (conceptual)

| Field | Purpose |
|-------|---------|
| `source` | `platform` \| `user` \| `community` |
| `template_key` | Catalog key — see templates below. **Never** `leave_public_review` |
| `poster_id` / `community_id` / `story_id` / `chapter_id` | Scope |
| `reward_spec` | Official: Wisps. Peer: Ember stake (escrow), optional tip |
| `slots` | Capacity (e.g. 5 beta readers) |
| `status` | `open` → claimed → `submitted` / `pending_settle` → `verified` \| `rejected` \| `expired` \| `cancelled` |
| `verify_mode` | `auto_hook` \| `hybrid` (poster confirm window) \| rarely `poster_confirm` |
| `boost_until` / `boost_tier` | Overlay only |
| `trust_gate` | Min standing / Trust / tier to post or claim |

### Claims

`hw_calling_claims`: user, calling, state, evidence refs, `settle_deadline`, `reject_reason`, `settled_at`, `quarantine_until`.

### Catalog taxonomy (filters)

Reader · Author · Community · Feedback · Discovery · Competition — each maps to allowed `template_key`s with fixed verify modes.

Browse also exposes a **Sort** control (default **Newest**): oldest, reward pool high/low, poster reputation high→low. See poster budgets section for fairness rules.

The browse hero lists active claims separately from the open-job catalog. Every in-progress job is excluded from both the Open jobs count and rows, not only the featured Continue job.

**Example allowed keys:** `beta_read`, `critique_packet`, `chapter_feedback`, `welcome_member`, `shelf_share`, `genre_tag`, `prompt_adjacent` (Arena pointer only).

**Banned completion:** any requirement to leave a public story-page review / star rating.

---

## Verification

```mermaid
flowchart TD
  claim[Claim]
  work[Do_scoped_action]
  auto[Auto_hook_or_response]
  confirm[Poster_confirm_optional]
  settle[Settle_rewards]
  claim --> work --> auto
  auto -->|"template_auto"| settle
  auto -->|"template_hybrid"| confirm --> settle
  auto -->|"fail_or_timeout"| expire[Expire_or_reject]
```

1. Prefer **`auto_hook`** / calling-response submit. Hooks: `hw_tracking_chapter_completed`, `hw_chapter_comment_created`, `hw_community_after_reply`, `hw_arena_submission_published`, `hw_interaction_event`, chapter publish, calling-response submitted. **Do not** wire `hw_review_submitted` as calling completion.
2. Platform settle listens on `hw_tracking_chapter_completed` **including re-reads** (not only first-time `$is_new` marks). Accepting after evidence already exists today auto-settles via `hw_calling_user_has_hook_evidence_today()`.
3. Completions / Ember payouts emit in-app notifications (`calling_complete`, `calling_payout`) under the Job Board prefs group.
4. Poster confirm is **never unlimited veto** — see Settlement.
5. No self-deal; reciprocal farming damped.
6. Feedback quality floors: rubric field mins, chapter completes for beta, min lengths. Public story reviews are never evidence.
7. Idempotent settle: one grant per `(calling_id, claimer_id, reward_kind)`.

Platform jobs: usually `auto_hook` + Wisps.

---

## Settlement and anti-withhold

**Principle:** Posters never hold claimer rewards. Stakes sit in **platform escrow**. Evidence advances settlement. Rejection is narrow, timed, and costly to abuse.

| Reward | Who releases | Rule |
|--------|--------------|------|
| **Wisps** | Platform | On evidence threshold; poster cannot block |
| **Embers stake** | Escrow | Lock at post; release on accept **or auto-release**; refund poster only on valid reject / expire-without-evidence |
| **Tip** | Poster optional | After settle; never the only promised reward |
| **Board standing / badges** | Platform | From settled claims — not Commons Trust |

### Escrow lifecycle

1. Lock stake at create — calling cannot go `open` until escrowed.
2. Evidence threshold → `pending_settle` (never via public story review).
3. Settle window (e.g. 48–72h): Accept, constrained Reject, or **silence = auto-release to claimer**.
4. Reject reasons enum only: `off_topic`, `below_min_length`, `wrong_scope`, `abuse_or_spam`. Not “advice wasn’t useful enough” unless explicitly quality-judged hybrid (still auto-releases on timeout).
5. Cancel open calling refunds **unclaimed** slots only; active submitted claims still settle.
6. Disputes (`hw_calling_disputes`): after evidence + reject, or failed auto-release. Outcomes: force-pay, force-refund, rare split, sanction.

### Free-advice extraction

Prefer on-platform Calling response / critique packets. Private Doc-only work out of catalog until stronger dispute tooling. Colloquial “review job” = critique labor, **not** public story review.

### Poster sanctions (board standing — not Trust)

Elevated reject-vs-evidence rate → warning → posting cooldown → stake multiplier → board post ban. Non-refundable listing fee. Public fulfillment rate. Low fulfillment → cannot post Feedback-category callings.

### Claimer balance

Real evidence floors; valid reject for spam; high reject-for-cause → claim cooldown; daily claim / concurrent claim caps.

---

## Reward stack

| Layer | When | What |
|-------|------|------|
| **A — Wisps** | Official platform jobs | `hw_wisps_grant` on settle (`calling_complete` ref). Bypasses the daily Wisp earn cap. |
| **B — Embers escrow** | Peer jobs (optional) | Stake, auto-release, tips, listing fees. Peer jobs do not pay XP or Wisps. |
| **C — Soft recognition** | Soon | Badges / activity — not Trust |
| **D — Boost overlay** | Later | Board / promo rail only; zero organic score weight |

**Firewall:** Cannot buy Trust, XP/tiers, Arena votes/placement, review stars/helpfulness, organic discovery/Rankings. Board boost ≠ `hw_feature_promo` ≠ score meta.

---

## Discovery quarantine

**Policy:** Labor market, not discovery pump.

| Signal | Rule |
|--------|------|
| Board page views / CTR | No story open/unique/session contribution |
| Board → story clicks (`calling_id` referrer) | No discovery-facing counters; optional `hw_calling_traffic_*` analytics only |
| Prize / stake / tip size | Never input to `hw_tracking_recalc_discovery()` or snapshot popularity |
| Boost impressions | Overlay only |
| Calling-attributed acts | Quarantined from discovery + ranking-facing counters |
| Public review as job requirement | Banned |
| Review labor (critique) | Allowed; quarantined from discovery stats |

### Active claim + 24h `(user, story)` quarantine

1. Quarantine begins at **claim** (not only submission) for story-scoped calling S.
2. While claim is `claimed` / `submitted` / `pending_settle`: no score-facing stats for `(user, S)`.
3. After terminal state: **24h** cooldown continues for `(user, S)`.
4. Applies to follows, favorites, completes, opens/uniques, story-room community reacts used in discovery.
5. Optional harden: **72h** score-ignore for follows/favorites after claim end.
6. Settlement evidence and calling-response writes still allowed; true organic activity after cooldown may count.

### Ingest chokepoint (shipped)

`PHP/HearthWriteDiscoveryIngest.php` is the single boundary. `hw_calling_score_quarantine()` remains the claim-state predicate, but no writer calls it directly any more:

| Function | Role |
|----------|------|
| `hw_discovery_ingest_allowed( $user_id, $story_id, $context )` | The gate. Memoized per request. |
| `hw_discovery_ingest_current_allowed( $story_id, $context )` | Gate for the acting reader; cron/CLI/admin have no current user and always pass. |
| `hw_discovery_ingest_evaluate( $user_id, $story_id )` | Uncached predicate: claim quarantine + `hw_calling_board_referrer_is_quarantined()`. |
| `hw_discovery_ingest_writers()` | Registry of the 14 discovery-facing writers, keyed to their context string. |
| `hw_discovery_ingest_flush_cache()` | Invalidates the memo; fires on claim settle. |

**Semantics: quarantined events are stored, not scored.** The reader keeps their follow, shelf status, reading progress, completion state, and progression XP. What they lose is the contribution to public counters and discovery-score meta. Dropping the write entirely would be unauditable and would read to the reader as data loss.

Filters: `hw_discovery_ingest_allowed`, `hw_discovery_ingest_writers`. Action: `hw_discovery_ingest_blocked( $user_id, $story_id, $context )`.

**Enforcement, not convention.** Two independent gates fail if a listed writer stops consulting it:

- `hw-infra.php drift` → `discovery_ingest_coverage` (static, no database, runs in CI)
- `tests/integration/DiscoveryIngestTest.php` (runtime behavior plus the same coverage assertion)

`hw_calling_attribution_writer_audit_list()` is retained for its filter but now derives from the registry instead of being a hand-maintained list of prose.

**Known gap:** `hw_recalculate_story_ratings()` re-aggregates `rating_weighted` / `rating_count` from all stored reviews, so a quarantined reviewer's stars still move the public rating on the next aggregation. Closing this needs an attribution flag on the review row rather than a gate at the writer, and is tracked separately. The momentum input (`hw_recent_review_count_*`) *is* gated.

Organic-only inputs feed `hw_tracking_recalc_discovery()` and homepage snapshot gates. Public hero stats prefer organic counts.

### Poster reward budgets

- Daily and/or weekly **reward spend cap** shared across all open callings (escrow sum ≤ remaining budget).
- Per-calling stake min/max inside the budget.
- Non-refundable listing fee (budget or separate).
- Unclaimed escrow returns stake **and** restores budget; paid-out stakes consume budget for the period.
- **Boost inventory is separate** from reward budgets.
- Default board sort = **recency** (newest; official platform jobs pinned above peers). Stake / reputation sorts are **explicit** user choices — never the default.
- Browse toolbar: taxonomy chips + **Sort** select (`newest` | `oldest` | `reward_high` | `reward_low` | `rep_high`). Client-side reorder via card `data-created`, `data-reward-pool`, `data-poster-rep`, `data-official`.
- Post job escrow preview and reward field show the fire/ember icon beside numeric Ember amounts.

---

## Relationship to existing systems

| System | Relationship |
|--------|----------------|
| Progression | Official settle Wisps; peer posts are **jobs**, not progression quest meta |
| Profile Progress | “Your callings” = active claims + deep-link to personal dailies |
| Arena | Competition templates may **point** at Weekly Prompt; no board-native contests/votes |
| Communities | Community-scoped callings; Trust / standing gates |
| Monetization scaffold / ledger | Sole coin/escrow/boost port |
| Discovery / Rankings | Organic-only; quarantine + overlay rules |
| Feature promo | May CTA into board; not paid story ranking |

---

## Anti-farm / fairness

- Daily claim caps; concurrent claim limits; claim rate limits; Turnstile on high-stake claims.
- Cooldown after reject / expire. Official job Wisps capped per user per week (see [`gamification.md`](gamification.md) §2.4). Jobs never grant XP. Matching Progress goals still complete through their own base action.
- Story-scoped callings require ownership or community mod role.
- Reciprocal graph damping (A↔B mutual settles).
- Min account age / activity to post or claim above dust stake.
- Boost caps per rail; never inject into Trending/Popular **formula** slots.
- Copy: callings/bounties — finishing real work, not grind clicks or buy rank. Age gate before coin post/claim.

---

## Defense playbook (summary)

| Risk | Defense |
|------|---------|
| Paid public stars | Banned as completion |
| Comment firehose pollution | Dedicated Calling response surface + badge; no helpful/top boosts |
| Attribution wash | Claim-start + 24h quarantine; optional 72h follow linger; single helper |
| Collusion rings | Reciprocal damping, listing fee, budgets, fingerprint cooldowns |
| Empty market | Currency co-launch, platform seed jobs, claimer standing |
| Junk auto-pay | Structured rubric fields; tips from leftover budget; claimer spam throttle |
| Wisp / Ember mix-up | Official = Wisps; peer = Embers |
| Wealth attention | Poster budgets; fair default sort; separate boost inventory |
| Dispute scale | Auto-release majority; rare ops queue |
| Arena bleed | Pointer-only Competition templates |

**Residual (accepted):** multi-account without payment signals; long-horizon wash after 24–72h (OK if they become real fans); ToS review for coin bounties before peer coin launch.

---

## Phased rollout

| Phase | Scope | Status |
|-------|--------|--------|
| **0** | This doc + schema sketch + cross-links | Done |
| **1** | Board shell + platform jobs (Wisps); attribution helpers stubbed | **Shipped** — see module table above |
| **2** | HearthCoin ledger port + poster daily/weekly reward budgets + escrow primitives | **Shipped** — see Phase 2 notes |
| **3** | Peer callings live (critique OK; no public-review completion); claim + 24h quarantine wired into discovery writers (**ingest chokepoint shipped**); auto_hook settle | **In progress → B-path** |
| **4** | Hybrid confirm + disputes + fulfillment standing + capped board boost overlay | **Started (hybrid confirm + standing)** |

### Phase B (peer marketplace) — mutual protections

Goal: posters and claimers both protected.

| Rule | Behavior |
|------|----------|
| **Poster-set slots** | Poster chooses how many people can accept (1–N). N capped by `hw_calling_poster_max_slots()` (reputation up, **poster reject rate** down). |
| **Poster reject rate** | `accepted / (accepted+rejected)`. High rate shrinks max slots; ≥55% over ≥8 decisions blocks new posts. |
| **Claimer capacity** | Concurrent + daily claim caps from Commons reputation **and** claimer reject-received rate (`hw_calling_claimer_max_concurrent` / `_daily`). |
| **Hybrid settle** | Claimer submits evidence → `pending_settle`. Poster **Accept** (pay) or **Reject** (enum reason, slot reopens, stake slot refunded). **Silence auto-releases** after 72h (cron). |
| **Escrow pool** | Stake = reward × slots at post; per-slot release/refund. |
| **Quarantine** | Active peer claim on story S (and 24h after) skips organic follow count bumps. |

Enable/disable peer posting: filter `hw_calling_peer_posting_enabled` (option default **true** / hard-enabled for launch; disable with `add_filter('hw_calling_peer_posting_enabled', '__return_false')` only for emergency lockout).

### Phase 2 behavior notes

- **HearthCoin module** (`HearthWriteHearthCoin.php`): balance via `hw_ledger_entries` (`account_type=hearthcoin`, `currency=HCN`); escrow table `hw_hearthcoin_escrows`.
- **Helpers:** `hw_hearthcoin_balance()`, `hw_hearthcoin_grant()`, `hw_hearthcoin_escrow_hold()`, `hw_hearthcoin_escrow_release()`, `hw_hearthcoin_escrow_refund()`, `hw_hearthcoin_escrow_held_summary()` (read-only remainder, split into hard-Ember and Wisps holds by the ledger currency), `hw_hearthcoin_wallet_summary()`.
- **Poster budgets:** user meta `hw_calling_budget_daily` / `hw_calling_budget_weekly`; caps via filters `hw_calling_poster_daily_budget_cap` (default 500), `hw_calling_poster_weekly_budget_cap` (default 2000). Escrow hold consumes budget; refund restores.
- **Stake limits:** `hw_calling_stake_min_coins` (5), `hw_calling_stake_max_coins` (200); listing fee `hw_calling_listing_fee_coins` (2, non-refundable).
- **Tables installed:** `hw_callings`, `hw_calling_claims` via `HearthWriteCallingStore.php`.
- **Peer post/claim AJAX** is live; peer posting defaults **on** via `hw_calling_peer_posting_enabled()`.
- **Settle:** `hw_calling_settle_peer_claim()` releases Ember escrow. Peer jobs do not grant XP or Wisps. Hybrid poster confirm / silence auto-release is shipped (see Phase B rules above).
- **Dev grant:** `hw_hearthcoin_dev_grant` (admin + `WP_DEBUG`) for test coins.

### Phase 1 behavior notes

- Official catalog + peer marketplace; peer posting gated by `hw_calling_peer_posting_enabled` (default **true**).
- Claim → do work → hooks settle **Wisps** via `hw_wisps_grant( …, 'calling_complete', $ref )`.
- No `hw_review_submitted` completion path.
- Quarantine helper records story scope on settle when available; discovery ingest chokepoint + rating aggregate exclusion are wired.
- Caps: reputation-scaled concurrent claims / daily accepts, one verify per calling key per day.

---

**Non-goals (current)**

- Peer `auto_hook` settle (hybrid / poster_confirm only for hard launch)
- Mutating discovery formulas for paid placement
- Completion paths that require public story-page reviews / star ratings
- Capped board boost overlay / paid discovery placement
- React island migration of Job Board (stays PHP/CSS/JS)
