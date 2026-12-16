# Gamification — Unified Spec & Shipped Architecture (v4)

> **Status (2026-12-14): ALL 5 PHASES SHIPPED ON `develop`**
> - **Phase 1 — Brand & Visual Craft (Updated v5 Satin-Heirloom SVG):** Genre-neutral **Hearthside** (`First Light` → `Keeper of Volumes`) & **Hearthwright** (`Draftsman` → `Master of the Hearth`) tracks, **Bronze · Silver · Gold · Ember** metals, and **100% pure inline Unified Satin-Heirloom 3D SVG** medallions (geometrically exact `Circle`/`Hexagon`/`Octagon` outer frames, 5 per-line center-well engraving patterns, straightened front-on 3D centerpieces, true 4-tier structural progression, and composable FX hooks) rendered in `frontend/src/shared/h3/BadgeSeal.tsx` (`badgeSvgEngine.ts`) and `PHP/profile-rpg/HearthWriteProgressionIcons.php`. Retired and deleted the v4 ceramic WebP set (`assets/progression/ceramic/`).
> - **Phase 2 — Hardened Ledger & Daily Streaks (`0009-gamification-ledger-streaks.php`, `HW_SCHEMA_VERSION = 9`):** `hw_gam_award()` with deterministic `ref_key`, `activity` (`200`/`250` daily caps + per-reason caps) vs `lifetime` class separation, 7-day anti-demotion grace (`hw_progression_totals`), and `HearthWriteStreaks.php` (`hw_streaks`, `hw_streak_freeze_purchases`, 7-day earned graces, max 2 banked, auto 1-day bridge, `100/200 Wisps` or `50/100 Embers` max 2/month, 7-day TZ lockout).
> - **Phase 3 — LDS Craft Studies (`0010-lds-craft-studies.php`, `HW_SCHEMA_VERSION = 10`):** `HearthWriteLdsStudies.php` with 15 self-verifying Tier A literary drills (`lds_pov`, `lds_continuity`, `lds_revision`, `lds_dialogue`, `lds_form`), Tier B automated Story Manager manuscript proofs, `hw_lds_evidence` provenance/opt-in visibility, and `[hw_craft_studies]`.
> - **Phase 4 — Solo Writing Studio MVP 6 (`0011-solo-studio-activities.php`, `HW_SCHEMA_VERSION = 11`):** `HearthWriteStudioActivities.php` with **Word Match** (`piece_distiller`), **Scene Remix** (`remix_room`), **Tough Spot** (`character_crucible`), **Tighten Up** (`cut_room`), **Back & Forth** (`epistolary_desk`), and **Writing Sprint** (`flow_sprint`), private `hw_activity_outputs` archive, 1-click Story Manager export, capped discovery XP, and `[hw_solo_studio]`.
> - **Phase 5 — Jobs Board Boundary & Firewalls:** Decoupled `hw_calling_peer_claim_settled` hook (`job_first_verified`, once per role, never grants LDS proofs) and automated `GamFirewallTest` (`gam_firewall`, `gam_lds_firewall`, `gam_paid_touchpoint`).
>
> Below is the original v3 hardened reference contract & decision log (`D1–D13`) preserved for full historical traceability.

## 0. What this system is for

1. Give a reader and a writer a reason to come back **today**, even on an empty site.
2. Reward **real** reading and writing, never clicks.
3. Stay **private-first and non-competitive**. XP is personal progress. It never ranks people or stories.

### Separation contract (hard rules, enforced by tests + DriftCheck)
| Dimension | What it measures | Public? | May read XP/badges? |
|---|---|---|---|
| **Commons Trust** | Quality of contribution judged by eligible peers | **Yes — the only public reputation** | **No** |
| **XP + tiers (Wanderer / Emberwright)** | Personal activity and progress | Tier title only, opt-out **[D3]** | — |
| **Badges** | Lifetime achievements | Showcase (user chooses) | — |
| **Discovery / rankings / Collections / Explore** | Organic reader signals | Yes | **No** |
| **Review weighting, Job Board standing** | Trust only | — | **No** |
| **Wisps** | Soft currency (cosmetics, overlay boosts) | Balance private | Earned from milestones; can never buy XP/badges/Trust |
| **Embers** | Hard currency | Private | May buy **streak freezes only** (§4.4). Can never buy XP, tiers, badges, Trust, votes or rank **[D6]** |

**The only paid progression touchpoint is the streak freeze** (Wisps or Embers, §4.4). A freeze only bridges a missed day. It never adds a streak day, XP, a badge or a tier. It never feeds discovery, rankings, Collections, Explore, review weighting, Job Board standing or Commons Trust.

CI guards (DriftCheck + tests):
- `gam_firewall`: fail if any file matching `Discovery*|Ranking*|Collections*|Explore*|Ratings*|CommunityReputation*|CallingStanding*` reads `hw_reader_xp`, `hw_author_xp`, `hw_*_tier_slug`, `hw_user_badges`, `hw_streaks`, `hw_streak_freeze_purchases`, or calls `hw_gam_*` / `hw_streak_*` functions.
- `gam_paid_touchpoint`: the only Embers or Wisps debit reason allowed in gamification code is `streak_freeze_purchase`. Fail if any other `hw_ledger_debit` / `hw_wisps_spend` / Embers spend is reachable from `HearthWriteProgression*`, `*Milestones*`, `HearthWriteArenaProgress*` or `hw_gam_*`. Also fail if `hw_gam_award` or `hw_progression_award_badge` is called from a purchase path.
- `gam_read_only_render`: no writes from profile, Studio, nav or Home renders (§3.3).

---

## 1. Core building blocks

### 1.1 The award ledger (single source of truth)
Evolve `{prefix}hw_progression_log` to **DB v3** (same table name, so existing rows stay valid):

```sql
ALTER TABLE {prefix}hw_progression_log
  ADD COLUMN requested INT NOT NULL DEFAULT 0,           -- amount asked for
  ADD COLUMN status VARCHAR(12) NOT NULL DEFAULT 'granted', -- granted | capped | void | reversal
  ADD COLUMN day_key CHAR(10) NOT NULL DEFAULT '',       -- user-local Y-m-d the award counts toward
  ADD COLUMN class VARCHAR(12) NOT NULL DEFAULT 'activity', -- activity | lifetime
  ADD COLUMN source_type VARCHAR(24) NOT NULL DEFAULT '', -- chapter | story | review | prompt | comment | badge ...
  ADD COLUMN source_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN reverses_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  ADD KEY user_day_track (user_id, day_key, track),
  ADD KEY source (source_type, source_id);
-- existing: UNIQUE uniq_user_reason_ref (user_id, reason, ref_key), KEY user_created
```

New totals table (the hot counter; meta becomes a read-through mirror):
```sql
CREATE TABLE {prefix}hw_progression_totals (
  user_id BIGINT UNSIGNED NOT NULL,
  track VARCHAR(16) NOT NULL,
  xp INT UNSIGNED NOT NULL DEFAULT 0,
  day_key CHAR(10) NOT NULL DEFAULT '',
  day_activity_xp INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, track)
) ENGINE=InnoDB;
```

**One write path:** `hw_gam_award(array $e): array` replaces direct `hw_progression_grant_xp` calls (the old name stays as a thin wrapper).
```
input:  user_id, track, reason, ref (REQUIRED, non-empty, else WP_Error), source_type, source_id
amount: looked up from the award table (§2). Callers never pass raw numbers.
1. eligibility(reason, user, source)            → reject early (self-interaction, age gate, quality gate)
2. START TRANSACTION
3. SELECT … FROM totals WHERE user_id=? AND track=? FOR UPDATE  (insert row if missing)
4. if totals.day_key != today_key(user) → day_activity_xp = 0
5. class=activity: grant = min(amount, cap(track) - day_activity_xp, reason_daily_cap - reason_earned_today)
   class=lifetime: grant = amount (no daily cap; bounded by catalog)
6. INSERT log (… requested=amount, amount=grant, status=grant<amount?'capped':'granted') — UNIQUE dup → ROLLBACK, return duplicate
7. UPDATE totals SET xp=xp+grant, day_activity_xp=…, day_key=…
8. COMMIT; then mirror meta (hw_*_xp, hw_*_tier_slug); fire hw_progression_xp_granted (after commit only)
```
- **Idempotency:** every ref is deterministic (see §2 column "ref"). There are no `auto_` refs. An empty ref is a programming error, logged.
- **Reversal:** `hw_gam_reverse($log_id, $why)` inserts `status=reversal`, `amount=-x`, `reverses_id`. Totals are decremented in the same transaction. A row can only be reversed once (UNIQUE on reason `reversal` + ref `rev_{id}`).
- **Rebuild:** totals can always be recomputed as `SUM(amount) WHERE status IN ('granted','capped','reversal')`. `wp hw gam rebuild` does this.
- Badges: `hw_user_badges` stays. The badge insert and its lifetime XP row are written **in the same transaction**, so they can't be lost to the cap (fixes audit #5).

### 1.2 The "qualified" events (the anti-abuse core)
Gamification never trusts raw client signals. It consumes these server-checked events:

| Event | Qualifies when |
|---|---|
| **Qualified read** `hw_gam_qualified_read(story, chapter, user)` | completion milestone ≥ 90 **and** `active_seconds ≥ clamp(words ÷ 8, 20, 300)` (≈ 480 wpm ceiling) **and** chapter ≥ 150 words **and** reader ≠ story author or co-author **and** first time for this user+chapter. Computed server-side from `hw_tracking_state.active_seconds`. The scroll POST alone never qualifies. |
| **Qualified completion** (story finished) | shelf status `completed` **and** qualified reads ≥ max(1, ceil(80% of published chapters at that moment)) |
| **Qualified review** | not own story; ≥ 1 qualified read of that story (≥ 3 if it has ≥ 3 chapters); text ≥ 140 characters for full XP; stars-only gets the small amount |
| **Qualified comment / post** | ≥ 20 characters after trimming, not on own chapter (comments), not removed within 24 h (else reversed) |
| **Qualified publish** | chapter ≥ 500 words; first publish of this chapter ID; not a near-duplicate (`hw_story_trust_check_near_duplicate`); story is not quarantined |
| **Eligible voter** (Weekly Prompt) | account ≥ 7 days old, email verified, ≥ 1 qualified read ever, not the entry author, not blocked by either side |
| **Eligible earner of Wisps** | account ≥ 72 h old, email verified |

Guest → member merge: merged reading rows count toward badge **signals** only if they qualify (active seconds stored), at most **50** merged chapters per account lifetime. Merges never replay XP events.

### 1.3 Time and timezones
- Each user has `hw_tz` (IANA). It's captured from the browser's `Intl` on first logged-in visit, editable in Settings, and can change at most **once per 7 days** (stops "travel" streak abuse). The fallback is the site timezone.
- `today_key(user)` = the user's local `Y-m-d`. Daily caps, daily goals and reading streak days all use it.
- Weekly goals use the user-local ISO week (Mon–Sun).
- Weekly Prompt streaks use **prompt sequence**, not calendar weeks (§4.3).
- All `created_at` columns are stored in **UTC** (`current_time('mysql', true)`). `day_key` carries the local day.

---

## 2. Award table (single source of truth)
Lives in code as `hw_gam_award_table()` (one PHP array, filterable for staging only), and here.
Admin can disable any reason with the kill switch `hw_gam_reason_enabled_{reason}`.

**Philosophy [D1]:** small numbers, a few big lifetime moments. Activity XP is capped per day. Lifetime XP (badges, placements) is bounded by the catalog.

### 2.1 Wanderer (reader)
| Reason | (now) | **Decided** | Class | Per-reason daily cap | Ref | Gate |
|---|---|---|---|---|---|---|
| `read_chapter` (was `chapter_complete`) | 20 | **10** | activity | 120 (12 chapters) | `chapter_{id}` | qualified read |
| `read_day` (was `streak_tick`) | 8 / 12 | **10** | activity | 10 | `readday_{day_key}` | first qualified read of the day (**not** login or Home visit) |
| `finish_story` (was `shelf_status`) | 8 per status | **30** on qualified completion only; other statuses **0** | activity | 60 | `finish_{story}` | qualified completion |
| `review` | 35 | **25** full / **5** stars-only | activity | 50 | `review_story_{story}` | qualified review |
| `chapter_comment` | 8 (1/day) | **4** each, up to 3/day | activity | 12 | `ccomment_{comment_id}` | qualified comment |
| `community_post` | 12 (1/day) | **6** each, up to 2/day | activity | 12 | `cpost_{post_id}` | qualified post |
| `community_react` | 5 (1/day) | **0** (goal only) | — | — | — | — |
| `prompt_vote` (was `arena_vote_cast`) | 5 per submission | **3** per vote **still active at close**, ≤ vote budget (5) | activity (credited at close) | 15 | `pvote_{prompt}_{submission}` | eligible voter |
| Daily cap (track) | 250 | **200** | | | | |

### 2.2 Emberwright (writer)
| Reason | (now) | **Decided** | Class | Per-reason daily cap | Ref | Gate |
|---|---|---|---|---|---|---|
| `chapter_publish` | 35 | **30** | activity | 90 (3 chapters) | `chapter_{id}` | qualified publish; reversed if unpublished/deleted within 24 h |
| `writing_goal` (NEW) | — | **15** | activity | 15 | `wgoal_{day_key}` | daily word goal met (§4.2) |
| `prompt_submit` (was reader `arena_submit`) **[D4]** | 40 (reader) | **40** (author) | activity | 40 | `prompt_{id}_submit` | entry ≥ `min_words` (50 now) and published; reversed if disqualified |
| `prompt_votes_received` | 15 per 5 votes (reader) | **10 per 5 eligible votes**, credited at prompt close | lifetime | — | `prompt_{p}_recv_{sid}_b{n}` | eligible voters only |
| `prompt_placement` | 200 / 120 / 60 (reader) | **same** amounts, author track | lifetime | — | `prompt_{p}_place` | prompt had ≥ 5 published entries **and** ≥ 5 eligible voters; reciprocal vote pairs damped (reuse Trust logic) |
| `prompt_streak` | 25 at 3/10/25 | **25 at 3, 50 at 10, 100 at 25** | lifetime | — | `pstreak_{n}` | |
| Daily cap (track) | 400 | **250** | | | | |

### 2.3 Progress goals ("Daily goals" / "Weekly goals")
Goals pay a **small completion bonus** on top of base XP. They never pay a standalone amount larger than the base action.

| Goal | Period | (now) | **Decided** |
|---|---|---|---|
| Read a chapter | daily | 5 | **5** (qualified read) |
| Comment on a chapter | daily | 5 | **5** |
| Write today (meet word goal) — NEW, author | daily | — | **5** |
| React in community | daily | 5 | **retire** (low-value) **[D8]** |
| Post in community | daily | 5 | **5** |
| Finish a story | weekly | 15 | **15** |
| Leave a review | weekly | 10 | **10** (full review only) |
| Publish a chapter | weekly | 15 | **15** |
| Submit a Weekly Prompt | weekly | 15 or 40 | **15** flat (remove the 40 "standalone" branch) |
| Follow a story | weekly | 20 | **5**, and only for a story with ≥ 1 qualified read |

Goal state moves from the `hw_progression_quests` meta array to the ledger itself (`reason=goal_{id}`, `ref={period_key}`), with no separate store.

### 2.4 Wisps earn table (soft currency) **[D5]**
| Source | (now) | **Decided** |
|---|---|---|
| Daily visit | 5 | **remove**, replaced by the first qualified read or the writing goal of the day: **5** |
| Drip on every XP grant | +1–3 | **remove** |
| Daily goals all done | — | **5** |
| Weekly goals all done | — | **20** |
| Badge tier unlock | — | **10 / 20 / 40 / 80** (Bronze → Ember) |
| Weekly Prompt placement | — | **30 / 20 / 10** |
| Official Job Board settle | catalog (15 … 80), uncapped | keep catalog, cap **150/week** per user |
| Soft daily cap (activity sources) | 25 | **25** (badges, placements and jobs excluded, each bounded separately) |
| Peer transfer | ≤ 500 each, no daily limit | sender account ≥ 14 days; **≤ 100/day sent, ≤ 200/day received**; Wisps earned in the last 72 h are not sendable |
| **Sink: streak freeze** | — | 100 / 200 Wisps (P), see §4.4 |

---

## 3. Tiers and badges

### 3.1 Tiers (thresholds unchanged, [D1])
| Wanderer | XP (now) | Emberwright | XP (now) |
|---|---|---|---|
| Kindling | 0 | Ember Spark | 0 |
| Pathfinder | 1,000 | Rising Flame | 1,000 |
| Hearthguest | 3,000 | Established Hearth | 3,000 |
| Lorebound | 7,000 | Hearthbound | 7,000 |
| Chronicle Keeper | 15,000 | Legend of the Ember | 15,000 |

Pacing check with the decided table, for an engaged reader (~5 qualified chapters + read day + 1 goal ≈ 65 XP/day, plus badges): Pathfinder in ~2 weeks, Hearthguest ~6 weeks, Chronicle Keeper ~6–8 months. A writer publishing 3 chapters/week plus a daily word goal (≈ 245 XP/week plus badges) reaches Rising Flame in ~1 month and Legend of the Ember in ~1–1.2 years.

Tiers are never lost. Reversals can lower XP but **do not demote below a tier already displayed for > 7 days** (protects against surprise demotion; fraud is handled by an admin reset).

### 3.2 Badge catalog (exact criteria, all signals from qualified events)
Metals: T1 Bronze · T2 Silver · T3 Gold · T4 Ember. XP per tier is (now) unless noted. Wisps per tier are §2.4.

| Family | Title | Signal (P, fixed) | T1 / T2 / T3 / T4 | XP T1–T4 |
|---|---|---|---|---|
| reader_chapters | Chapter Path | qualified reads, lifetime | 10 / 50 / 200 / 1000 | 40 / 80 / 160 / 320 |
| reader_completions | Story Closer | qualified completions | 1 / 5 / 25 / 100 | 50 / 100 / 200 / 400 |
| reader_streak | Ember Streak | longest **reading** streak (qualified-read days) | 3 / 7 / 30 / 100 | 30 / 70 / 180 / 400 |
| reader_explorer | Far Wanderer **[D7 rename]** | distinct authors with ≥ 1 qualified read, excluding self | 3 / 10 / 25 / 50 | 25 / 60 / 120 / 240 |
| reader_reviewer | Thoughtful Critic | full qualified reviews | 1 / 5 / 20 / 50 | 40 / 80 / 160 / 300 |
| reader_community | Commons Voice | qualified posts + replies, net of removals | 5 / 25 / 100 / 250 | 35 / 90 / 180 / 350 |
| author_prompts (was reader_prompts) | Prompt Quill | published entries not disqualified | 1 / 5 / 10 / 25 | 40 / 80 / 160 / 320 |
| author_prompt_votes | Prompt Applause | eligible votes received | 10 / 50 / 200 / 500 | 35 / 90 / 180 / 350 |
| author_prompt_streak | Prompt Ember | longest prompt streak | 3 / 10 / 25 / 50 | 40 / 100 / 220 / 400 |
| author_prompt_place | Prompt Laurels | best placement: top 10 / top 3 / champion / **3× champion (P)** | — | 60 / 120 / 200 / **300 (P)** |
| author_chapters | Serial Cadence | live chapters passing qualified publish | 1 / 10 / 25 / 100 | 75 / 150 / 250 / 500 |
| author_readers | Gathered Flames | **distinct** member readers with ≥ 1 qualified read across the catalog (deduped, self excluded) | 100 / 1K / 10K / 50K | 120 / 300 / 600 / 1200 |
| author_followers | Loyal Circle | distinct followers across the catalog, self excluded | 50 / 250 / 1K / 5K | 140 / 280 / 500 / 900 |
| author_cadence | Publish Rhythm | **lifetime** distinct ISO weeks with a qualified publish (fix: no 90-day window) | 4 / 12 / 26 / 52 | 200 / 350 / 500 / 800 |
| author_community | Hearth Host **[D7 rename]** | posts in the communities of **own** stories (no longer shares the signal with Commons Voice) | 10 / 50 / 150 / 400 | 180 / 280 / 400 / 650 |
| author_stories | Worldsmith | stories with ≥ 1 published chapter (drafts no longer count) | 1 / 3 / 5 / 10 | 100 / 200 / 350 / 600 |
| author_writing_streak (NEW) | Daily Hearth | longest writing-goal streak | 3 / 7 / 30 / 100 | 30 / 70 / 180 / 400 |

Rules:
- Badges are **never revoked automatically**. An admin can revoke for fraud, which also reverses its XP row **[D9]**.
- Existing badges are **grandfathered** even if the new signal would not reach them.
- Lower tiers are back-filled in the same transaction (no recursion with separate grants).
- **Retire** the legacy author-milestones JSON evaluator, and replace Home pack streak keys with `badge-publish-weeks-4/-12`, using the lifetime cadence signal.

### 3.3 Evaluation timing
Badges are evaluated **only on write events** (the domain hook that changed the signal) and by the nightly cron `hw_gam_nightly`. Profile, Studio and nav renders are **read-only**. They read `hw_user_badges` and the totals table and never call `*_recalc()`.

---

## 4. Streaks

### 4.1 Reading streak
- A day counts when the user has ≥ 1 **qualified read** with that `day_key`.
- `current` is **computed on read**: if `last_day < yesterday(user)` and no freeze covers the gap, display 0. This fixes stale values.
- **Freezes [D2, D6]:** earned or bought. Full rules are in §4.4.
- Stored: `hw_streaks (user_id, kind, current, longest, last_day, freezes, freezes_earned_total, updated_at)`, PK `(user_id, kind)`, kinds `read`, `write`, `prompt`. This replaces 4–5 meta keys per kind.

### 4.2 Writing streak + daily goal (NEW, writer retention)
- Goal: words added per day, user-set. The default is **500** [D12], the minimum **100**, the maximum **5,000**.
- Measured server-side in Story Manager saves: `max(0, word_count_after - word_count_before)` per chapter per save, summed per `day_key`. Pasting > 2,000 words in one save counts only **2,000** toward the goal. A chapter deleted the same day removes its contribution.
- Meeting the goal: `writing_goal` XP, "Write today" goal, `write` streak day. A qualified publish also counts as a write day.
- Same freeze rules as reading (§4.4).

### 4.3 Weekly Prompt streak
- `next = current + 1` if the user published an entry to the **immediately previous prompt in the schedule** (by `hw_prompt_starts_at` order), else 1. Weeks without a scheduled prompt never break a streak.
- Late entries to an older prompt never change the streak.

---

### 4.4 Streak freezes (earned or bought) [D2, D6]
Applies to the `read` and `write` streaks. The Weekly Prompt streak has **no freezes**, since it's weekly and already skips weeks with no prompt.

**What a freeze does**
- Automatically covers **one** missed user-local day, so the streak stays unbroken.
- A frozen day **does not add a streak day**. `current` and `longest` don't increase, so no XP, `read_day`/`writing_goal` award, goal, badge or Wisps can come from a frozen day.
- A freeze can't cover two consecutive missed days. A 2-day gap breaks the streak even with 2 banked.
- There's no retroactive repair. Freezes only apply automatically at the day rollover. You can't buy one to restore a streak that already broke.

**Bank**
- **Max 2 banked per streak kind, regardless of source** (earned + bought). If the bank is full, an earned freeze is forfeited, and purchase is blocked.
- Earned rule: **+1 per 7 consecutive real (non-frozen) streak days** (day 7, 14, 21…), if the bank has room.

**Purchase**
- Purchase opens when the streak is active with `current ≥ 3` and the bank has room.
- **Monthly limit: 2 purchases per account per user-local calendar month**, shared across Wisps and Embers and across both streak kinds.
- **Escalating price within the month** (resets on the 1st):

| Purchase in the month | Wisps (P) | Embers (P) |
|---|---|---|
| 1st | **100 Wisps** | **50 Embers** (≈ $0.50) |
| 2nd | **200 Wisps** | **100 Embers** (≈ $1.00) |
| 3rd+ | blocked | blocked |

  Why these numbers: under D5 an engaged user earns roughly 80–100 Wisps a week, so the first freeze costs about a week of Wisps and the second about two. Ember prices (DECIDED 50/100, an approved exception to the existing rule in `docs/monetization/MONETIZATION-SPEC.md` (`cosmetics.embers_per_wisp_ratio` 0.1, i.e. Ember price = `ceil(Wisps ÷ 10)`; 100 Embers = $1). Tre chose the higher Ember price so a paid freeze feels like a real purchase. **The guards are the limits, not the price**: 2 a month, a bank of 2, no consecutive frozen days, and frozen days never counting.
  - Alternative if Tre wants money to feel meaningful: hand-set Ember prices of 50 / 100 (≈ $0.50 / $1.00). That breaks the ratio rule for this one item, so it needs a spec exception.
- At most **4 frozen days a month** from all sources (2 earned + 2 bought). That still needs 7-day real runs to earn, so streaks can't be carried by money.

**Ledger and purchase path**
- Spend reason `streak_freeze_purchase`, ledger key `hw_ledger_key(['freeze', user_id, kind, month_key, n])` where `n` is the purchase number in the month. A double-click collides and can't charge twice.
- Table `hw_streak_freeze_purchases (id, user_id, kind, month_key, n, currency, amount, ledger_key, created_at)`, UNIQUE `(user_id, month_key, n)`. The limit is enforced by that unique key inside the same transaction as the debit and the bank increment.
- If the debit succeeds but the bank insert fails, refund the same currency (`reason` `streak_freeze_refund`), like `hw_cosmetics_refund_spend()`.
- Wisps purchases use the Wisps ledger and never count toward Wisps earn caps.
- Embers purchases are hard-currency revenue with no author share. The platform account is credited and nothing goes to `ember_payable`.

**UI copy (titles only):** "Streak freezes 1 / 2", "Buy freeze · 100 Wisps", "Buy freeze · 50 Embers", "Monthly limit 1 / 2". There's no upsell, and no prompt appears after a broken streak.

## 5. Abuse model and limits (summary)
| Threat | Control |
|---|---|
| Scripted chapter "reads" | Qualified read (server active-seconds + length), per-reason daily cap, self-read exclusion |
| Status toggling for XP | Only qualified completion pays |
| Chapter spam | ≥ 500 words, 3 paid publishes/day, near-duplicate check, 24 h reversal |
| Draft shells | Worldsmith counts stories with a published chapter |
| Vote toggling / rings / alts | Vote XP at close for active votes only, eligible-voter rule, reciprocal damping, min entries/voters for placement |
| Guest merge stuffing | Qualified-only, 50-chapter lifetime merge credit, no XP replay |
| Wisps funnels | Earner age gate, transfer age gate + daily send/receive caps, 72 h settle |
| Concurrency | Row lock on totals, UNIQUE refs, single transaction |
| Write-on-read | Renders are read-only (DriftCheck rule `gam_read_only_render`) |
| Removal after reward | Reversal entries via `source_type/source_id` |
| Buying streaks | Bank 2, 2 purchases/month shared across currencies, escalating price, no consecutive frozen days, frozen days add nothing |
| Self-reads / self-reviews (confirmed gaps, audit #37–38) | Excluded by the qualified-read and qualified-review rules. The tracking unique-reader count and the review endpoint also exclude the author (§5.3). |

### 5.1 Commons Trust inputs (quality only) [D11]
Commons Trust is kept separate from gamification, but D11 changes its inputs:
- **Remove raw volume**: topics ×8, replies ×3 and reactions-received count go to **0**. Volume is rewarded by XP only.
- **Keep (quality)**: net votes on community topics/replies, review helpful net votes, and chapter-comment net votes, **counting only votes from eligible voters** (account ≥ 7 days, verified email, not self, reciprocal pairs damped by the existing policy). Also keep the account-age bonus (max 36) and Weekly Prompt participation (distinct prompts ×8, max 48; eligible votes received, max 40).
- Multipliers: community net votes ×2, review net ×2, chapter-comment net ×2 (unchanged); cap 5,000.
- Migration: recompute all scores once with `tools/hw-audit-trust-scores.php --recalc` after a dry run. Publish the before/after distribution to Tre before switching. Review weights move when Trust moves.
- Trust never reads XP, tiers, badges, streaks or freeze purchases.

### 5.2 Abuse flags

Flags are not auto-bans. They appear in the admin queue (§6):
- ≥ 3 consecutive days at the track cap
- > 40 qualified reads/hour
- > 50 % of votes received from accounts < 14 days old
- transfer graph cycles
- freezes bought in ≥ 3 consecutive months, which is fine for a real user but worth a look when it comes with cap-hitting (P)

### 5.3 Self-interaction fixes outside gamification (audit #37–38)
- `hw_tracking_unique()` (`HearthWriteTracking1.php:924`) skips the story's author and co-authors before writing unique-reader marks. This also fixes public reader counts, Collections and the Gathered Flames signal. Existing self-marks are removed by a one-time cleanup, then `hw_tracking_recount_story_unique_readers()` runs.
- `hw_ajax_submit_review()` (`HearthWriteCoreFoundation.php:1182`) rejects reviews from the story's author or co-authors with "You can't review your own story." Existing self-reviews are hidden from aggregates and recalculated with `hw_recalculate_rating_aggregates()`.

---

## 6. Admin tools and observability
- **WP-CLI** `wp hw gam`:
  - `ledger <user> [--track] [--since]`
  - `rebuild <user|--all> [--dry-run]` (totals from ledger)
  - `reverse <log_id> --why=`
  - `badge grant|revoke <user> <family> <tier> --why=`
  - `reset-user <user> --why=` (fraud)
  - `flags [--day]`
  - `audit --top-earners --day=`
  - `migrate-v3 [--dry-run]`
- **Admin screen** (Tools → Gamification, `manage_options`): per-user ledger with filters, flag queue (dismiss / reset), and the read-only award table with kill-switch toggles. Every admin action writes an audit row (`hw_gam_admin_log`).
- **Metrics** (daily cron writes `hw_gam_daily_stats`): XP issued by reason and track, % capped, distinct earners, badge unlocks by family/tier, Wisps issued vs spent by source, flags raised. Alert if any reason's issued XP is > 3× its 14-day median.
- **Logging**: `hw_gam_award` logs rejects at debug level, with reason codes (`self`, `not_qualified`, `cap`, `dup`, `age_gate`, `disabled`).

---

## 7. UI copy rules
- Titles only (HearthWrite rule). Badge and goal UI shows the **title**, metal and the number or threshold, e.g. "Chapter Path · Silver · 50". No blurbs or ledes are rendered. The criteria text in this doc goes into a Guidebook page (titles plus the criteria table).
- Daily cap UI: "Daily XP 120 / 200". No explanatory sentence.
- Never show another user's XP number (tier title only, if they opt in) **[D3]**.

---

## 8. Migration plan (from current data)
| Phase | Steps | Flag |
|---|---|---|
| **0 Snapshot** | Run `tools/hw-snapshot-progression-state.php`. Export log, meta and badge counts. Record drift `SUM(log) vs meta` per user. | — |
| **1 Schema** | DB v3 `ALTER` (§1.1), create `hw_progression_totals`, `hw_streaks`, `hw_streak_freeze_purchases`, `hw_gam_admin_log`, `hw_gam_daily_stats`. Add indexes `hw_tracking_state (reader_key, completed)` and `hw_reader_interactions (reader_key, interaction_type)`. Backfill `day_key` from `created_at` (site timezone), `class` (`badge_%`, `arena_placement` → lifetime). | `HW_GAM_V3=false` |
| **2 Totals** | `totals.xp = SUM(log.amount)` per user/track. Where meta > log (legacy JSON era), insert one `legacy_opening_balance` lifetime row for the difference, so **nobody loses XP [D10]**. | |
| **3 Dual-write** | `hw_gam_award` behind the flag, writing the ledger + totals + meta mirror. Old hooks are re-pointed to it with the decided table. Shadow mode first: log what v3 *would* grant for 7 days and compare. | `HW_GAM_V3=shadow` |
| **4 Cut-over** | Renders become read-only. Streaks move to `hw_streaks` (seeded from meta: current, longest, last_day). The prompt streak is recomputed from submissions by prompt order. Goal state is read from the ledger. | `HW_GAM_V3=true` |
| **5 Cleanup** | Delete `hw_progression_calling_xp_amount` + verb map, the legacy author-milestones evaluator, the `hw_cosmetic_chapters_complete` counter (switch the cosmetic rule to the qualified-read count), `hw_author_streak_days` (renamed `hw_author_publish_weeks`), the Wisps XP drip, and the daily-visit grant. | |
| **6 Badge re-eval** | Nightly cron evaluates the new signals. Grandfathered badges stay. Newly reachable tiers (e.g. `author_cadence` T3/T4) unlock with notifications batched into one "Badges unlocked" notification per user. | |

Rollback: flag back to `false` (the old path still writes the ledger; the totals table is ignored).

---

## 9. Test plan
Unit (`tests/unit/`, no DB):
- `GamAwardTableTest`: every reason has amount/class/ref pattern/cap; no reason grants > its cap.
- `QualifiedReadTest`: thresholds (149/150 words, 19/20 s, 480 wpm clamp), self-read, co-author.
- `StreakMathTest`: tz boundaries, DST forward/back, freeze earn/consume, 2-freeze cap across sources, no consecutive frozen days, frozen day adds nothing, display decay, tz change lockout.
- `PromptStreakTest`: skipped schedule week keeps the streak; late entry has no effect.
- `WritingGoalTest`: delta counting, paste clamp, same-day delete.

Integration (`tests/integration/`, WP test DB):
- `GamLedgerTest`: duplicate ref returns duplicate; empty ref is an error; reversal once only; rebuild equals totals.
- `GamConcurrencyTest`: two connections award against the cap (simulated with two `$wpdb` handles). Total ≤ cap, no lost increment.
- `GamLifetimeNotCappedTest`: badge at cap → full XP.
- `GamExploitTest`: scroll-only POST gives 0; vote toggle loop gives ≤ budget × 3; status toggles give 0; draft shells give no Worldsmith; stars-only review gets 5; guest merge credit is ≤ 50.
- `GamReadOnlyRenderTest`: rendering profile/Studio/nav for another user performs **0** writes (count queries via `query` filter).
- `GamFirewallTest` + DriftCheck: no XP/badge reads in discovery/ratings/Trust files.
- `WispsEarnTest`: caps per source, transfer gates, 72 h settle.
- `StreakFreezePurchaseTest`: price escalation 1st/2nd, 3rd blocked, limit shared across Wisps and Embers and across kinds, bank-full block, `current < 3` block, double-submit gives one charge, refund on bank failure, month rollover in the user's timezone.
- `GamPaidTouchpointTest` + DriftCheck `gam_paid_touchpoint`: no spend reason other than `streak_freeze_purchase` in gamification code; a purchase never calls `hw_gam_award` or badge award.
- `TrustQualityOnlyTest`: volume contributes 0; votes from ineligible voters are ignored.
- `TrackingSelfReadTest`: an author's own reads don't add to unique-reader marks or counts.
- `GamMigrationTest`: fixture users with meta > log get an opening balance, and badges are preserved.
- Extend `ReaderIdentityMergeTest`: merge does not emit XP.

Browser (`infra/browser/tests/`): `progress-panel.spec.js`, covering goals, cap meter, streak decay display and titles-only copy, at 390 and 1440.

---

## Appendix: decision log (Tre, 2026-12-01)
| # | Decision |
|---|---|
| D1 | Smaller activity XP (10/read, 30/chapter, 25/review), track caps 200/250, badges and placements ignore the cap, tier thresholds unchanged |
| D2 | Streak freezes can be **earned or bought with Wisps**. Earned 1 per 7-day run, bank max 2 from all sources, escalating price + monthly limit (§4.4) |
| D3 | Tier title public (opt-out stays), XP numbers private |
| D4 | Weekly Prompt XP moves to Emberwright; voting stays on Wanderer |
| D5 | Milestone-based Wisps economy (§2.4) |
| D6 | Embers may buy **streak freezes only**, sharing the bank cap and monthly limit with Wisps. Nothing else: no XP, badges or tiers |
| D7 | Rename minor collisions (Dedication tiers, Hearth Host, Far Wanderer, `badge-gathering`); keep tier names |
| D8 | Retire react XP and the react goal; add "Write today" |
| D9 | No automatic badge revocation; admin can revoke for fraud; existing badges grandfathered |
| D10 | Keep every existing XP point (opening-balance rows) |
| D11 | Commons Trust is quality only: raw volume removed (§5.1) |
| D12 | Default daily writing goal **500 words** (100–5,000) |
| D13 | Qualified read: ≥ 90% scroll + active time ≥ words ÷ 8 s (20–300 s) + chapter ≥ 150 words |

Freeze prices DECIDED 2026-12-01: 100/200 Wisps or 50/100 Embers (Ember price is a deliberate exception to the ceil(Wisps ÷ 10) ratio). Still (P): Prompt Laurels T4 = 3× champion, 300 XP.
