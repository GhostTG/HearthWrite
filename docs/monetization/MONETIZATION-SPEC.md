# Monetization Architecture Spec

> Audience: Cursor / engineers implementing the platform's monetization layer.
> Stack: **Decided: custom WordPress plugin (Section 15, Option B)** on MySQL/MariaDB InnoDB tables, with a single `postTransaction()` class, system cron and a dedicated ledger DB user. Payments: Stripe Connect (Express) + Stripe Tax. Ads: AdSense with per-surface units (`chapter_top`, `chapter_bottom`, `browse_native`, `home_native`). Launch: USD billing, all Stripe Connect Express supported countries for payouts (W-9/1099 and W-8BEN via Stripe). The schema below is written Postgres-style; use the MySQL/MariaDB mapping in Section 15.
> Scope: All phases are designed here; each phase is built behind feature flags. Build in the order given in Section 12.

---

## 1. Product principles (these are invariants, not suggestions)

Every module must satisfy these. If an implementation choice conflicts with one, the principle wins.

1. **Authors are paid a stated percentage of actual revenue attributable to their content. Never a fixed budget.** Every payout pool must be a published percentage of revenue actually received (so it grows when revenue grows); no "we set aside $X/month and divide it" mechanisms. Attribution must be as direct as the data allows: per-story actual ad revenue where the network can report it; each subscriber's own reading time for subscription revenue (when that deferred share is enabled); proportional-by-valid-views only as a documented fallback for ad revenue. Dilution from other authors is acceptable only inside a pool sized as a percentage of real revenue.
2. **Nothing free is ever re-locked.** Early-access chapters have a guaranteed `free_release_at` set at creation. It can be moved *earlier* by the author, never later.
3. **Fixed, visible prices.** No gacha, loot boxes, mystery bundles, countdown/FOMO timers, or opaque currency bundles.
4. **Config is the single source of truth for cuts.** The public transparency page and the payout calculations read the same config rows.
5. **History is immutable.** Every transaction snapshots the rates that applied at the time. Changing a cut never rewrites past earnings.
6. **Authors can audit every cent.** Any payout figure must be traceable to itemized source events in the UI.
7. **No interruptions beyond the density rules.** Chapter pages carry at most the ad units allowed in Section 8 (at most `chapter_top` and `chapter_bottom` — zero mid-text interruptions, and zero external ads for subscribers). No popups, interstitials, or purchase prompts inside the text column.
8. **Ads are always labeled.** Native ad units must carry a clearly visible "Ad" / "Sponsored" label (FTC requirement).
9. **Buyers pay processing fees by default; authors get exactly their stated share of the listed price (with optional author-absorb toggle).** Payment-processing fees are added on top of the listed price and paid by the buyer by default, shown as a separate line at checkout before payment. Sub-\$5 micro-spends are routed primarily through Embers (fee paid once at top-up, zero per-spend checkout fee). On Author Memberships, Paid Chapters, and Book Downloads, authors may optionally enable **"absorb processing fee"** so the buyer pays the exact listed price and the actual provider processing fee is deducted from the author's share rather than added at checkout. The platform cut is always computed on the **listed price** and remains pure platform revenue. The user-paid fee is non-refundable unless the refund policy (Section 11) says otherwise.

---

## 2. System overview

```
                    ┌────────────────────────────────────────────┐
                    │                 Web / App                  │
                    └───────────────┬────────────────────────────┘
                                    │
        ┌───────────────┬───────────┼────────────┬────────────────┐
        ▼               ▼           ▼            ▼                ▼
  Access Service   Payments    Tipping     Ad Service      Cosmetics
  (chapter gate)   (checkout,  Service     (placement,     Service
                   subs)                   impression
        │               │           │        tracking)           │
        └───────┬───────┴─────┬─────┴────────────┬───────────────┘
                ▼             ▼                  ▼
          ┌──────────────────────────────────────────────┐
          │   LEDGER (immutable double-entry journal)    │
          └──────────────────┬───────────────────────────┘
                             ▼
          ┌──────────────────────────────────────────────┐
          │ Payout Service  →  Payment Provider (Connect)│
          └──────────────────────────────────────────────┘
                             ▲
          ┌──────────────────┴───────────────────────────┐
          │  Platform Config (versioned rates & rules)   │
          └──────────────────────────────────────────────┘
```

**Modules**

| Module | Responsibility | Phase |
|---|---|---|
| `config` | Versioned cut percentages, thresholds, feature flags | 1 |
| `ledger` | Immutable financial journal; the only place balances come from | 1 |
| `payments` | Provider abstraction, checkout, webhooks, refunds | 1 |
| `subscriptions` | Reader subscription lifecycle | 1 |
| `access` | Chapter lock/unlock decisions | 1 |
| `tips` | Per-author and per-chapter tips | 1 |
| `ads` | Placement rules, impression logging, native ad cards | 1 |
| `ad_revenue_share` | Period close, author share calculation | 1 |
| `payouts` | Balances, thresholds, withdrawals, tax info | 1 |
| `author_dashboard` | Itemized earnings UI/API | 1 |
| `transparency` | Public rates page | 1 |
| `author_memberships` | Per-author recurring tiers + advance-chapter gating | 1 |
| `cosmetics` | Shop, inventory, equip | 2 |
| `book_downloads` | Completed-arc / book DRM-free EPUB/PDF bundles | 2 |
| `season_pass` | Bundled advance access | 2 |
| `site_currency` | Earned/spent in-platform credits | 2–3 |
| `marketplace` | Job board / bounties | 3 |
| `promotions` | Funded ad campaigns for stories (a campaign type inside `ads`) | 3 |
| `licensing` | Translation + adaptation brokerage | 4 |
| `author_analytics` | Paid analytics tier | 4 |

---

## 3. Conventions

- **Money**: integer minor units (cents) in a `bigint`. Never floats. Every money column is paired with `currency` (ISO 4217, default `USD`).
- **IDs**: UUIDs (or ULIDs) for all tables.
- **Timestamps**: `timestamptz`, UTC.
- **Soft deletes** on user-facing entities; **never** delete ledger rows.
- **Idempotency**: every endpoint that moves money accepts an `idempotency_key`; every webhook handler dedupes on provider event ID (`processed_webhook_events` table).
- **Provider abstraction**: define `PaymentProvider` interface (`createCheckout`, `createSubscription`, `cancelSubscription`, `refund`, `createPayout`, `verifyWebhook`). Implement `StripeProvider` behind it; do not call Stripe from business logic directly.
- **Rounding (one rule everywhere, favors authors)**: for two-party splits, compute the platform share with `floor` and give the remainder to the author. For multi-recipient pool distributions, use the largest-remainder method so the full author pool is distributed to authors and no cents are left to the platform. Record both sides so ledger entries always sum to the gross.
- **Fees (user-paid)**: every cash checkout charges `listed_price + buyer_fee`, where `buyer_fee = ceil(listed_price * payments.buyer_fee.pct/100) + payments.buyer_fee.fixed_cents`. The checkout shows the fee as its own line before payment. Splits (platform cut and author share) are computed on the **listed price only**, never on the fee. The buyer fee is credited to a platform `fee_recovery` revenue account, and the actual provider fee is debited against it (Section 5), so any difference between the two shows up in the ledger. Ember-funded spends carry no per-transaction buyer fee, because the fee was paid once at Ember top-up.

---

## 4. Config module (build first)

### Tables

```
platform_config
  key              text        -- e.g. 'ad_share.author_pct'
  value_numeric    numeric     -- e.g. 50.00  (percent)
  value_json       jsonb       -- for non-numeric rules
  effective_from   timestamptz
  effective_to     timestamptz null
  changed_by       uuid
  reason           text
  PRIMARY KEY (key, effective_from)
```

### Required keys (defaults)

| Key | Default | Notes |
|---|---|---|
| `ad_share.author_pct` | 70 | Author share of **net** ad revenue from **chapter-page ad units only** (what the network actually pays out, after its own fees). Platform keeps the remaining 30, plus 100% of browse/home ad revenue. Public. |
| `tip.platform_pct` | 10 | Excludes processing (buyer pays fees on top). Author receives 90% of the listed tip. Synced in `HearthWriteMonetizationFees.php` (`hw_monetization_fee_bps_tips` = 1000). |
| `tip.min_cents` | 500 | Kept at $5 for now. The cut no longer has to cover fees, so this is a product choice, not a margin floor. The real constraint is that the fixed part of the buyer fee (about $0.30) is a large share of a small card payment, which feels bad to the buyer. Decided: keep $5. Ember-funded tips can go lower still (Section 6.7). |
| `chapter_purchase.platform_pct` | 20 | Excludes processing (buyer pays fees on top). |
| `chapter_purchase.min_cents` | 200 | Kept at $2 per card transaction for the same buyer-fee reason as tips. Decided: keep. Purchases below this amount must be bundled (Section 6.3) or paid with Embers. |
| `author_membership.platform_pct` | 10 | Phase 1. Excludes processing (buyer pays fees on top by default, or author may toggle "absorb fee"). Same 10% platform basis as Patreon. |
| `author_membership.min_tier_cents` | 500 | Kept at $5/month. No longer needed for margin; kept so the monthly buyer fee stays a small share of the charge. Decided: keep. |
| `book_download.platform_pct` | 10 | Phase 2. Completed-arc / book DRM-free EPUB/PDF one-time purchases (90% author / 10% platform; optional author "absorb fee" toggle). |
| `subscription_share.author_pct` | 0 | **DEFERRED.** Site-wide Reader Premium is decoupled from author early-access chapters and instead includes a monthly Ember stipend that readers spend directly on authors (Section 6.1). Reading-time share (Section 6.4b) remains deferred. |
| `payments.buyer_fee` | `{"pct":2.9,"fixed_cents":30}` | Fee added on top of the listed price at checkout and paid by the buyer by default (unless the author enabled the optional "absorb fee" toggle on memberships/chapters/books). Must be set at or above the provider's real fee schedule (fee guard, below). Actual provider fees are recorded from provider data. |
| `currency_exchange.fee_pct` | 0 | **0% extra cash-out cut on earned `ember_payable`** (no double-dip on top of product platform cuts). Synced in `HearthWriteMonetizationFees.php` (`hw_monetization_fee_bps_payout` = 0). |
| `ember.cents_per_ember` | 1 | Fixed public rate (100 Embers = $1.00). Used for top-up and for converting `ember_payable` to cash. |
| `ember.min_pack_cents` | 500 | Kept at $5. The buyer pays the card fee on top, so this no longer protects margin. It keeps the fixed fee a small share of the top-up. Decided: keep. |
| `cosmetics.median_daily_wisps` | derived | Median daily Wisp income of active users. Cannot exceed `hw_wisps_daily_earn_cap` (25). |
| `cosmetics.rarity_thresholds_days` | JSON | Days-to-earn cut-offs for the repo's five rarities, e.g. `{"uncommon":3,"rare":7,"epic":21,"legendary":60}`. These are example values to tune. |
| `cosmetics.embers_per_wisp_ratio` | 0.1 | 10 Wisps = 1 Ember. Ember price for any Wisp-earnable item = `ceil(price_wisps × 0.1)` = `ceil(price_wisps / 10)`. Never hand-set for those items (Section 6.8). |
| `cosmetics.author_tied_ember_share_pct` | 70 | Author share of **net** revenue (Ember cash value) from Ember sales of author-tied cosmetics, matching `ad_share.author_pct`. Credited as `ember_payable`. Public. |
| `ember.peer_gift_fee_pct` | 5 | Platform fee on Ember gifts between users; the recipient gets 95% as `ember_payable`. Matches the repo's live 5%. |
| `ember.refund_window_days` | 14 | Confirmed. Unspent Embers from a top-up can be refunded within this many days of purchase. |
| `promo.price_tiers` | JSON | Phase 3. Fixed-price tiers (e.g., `[{ "name": "Spotlight", "price_cents": 500, "impressions": 20000, "days": 7 }, ...]`). No bidding. Platform keeps 100% (less processing fees). |
| `promo.max_active_campaigns_per_story` | 1 | Phase 3. Weekly cap per story to prevent whale dominance |
| `promo.min_cpm_cents` | set from third-party RPM | Phase 3. Price floor so house campaigns never displace higher-paying ads at a loss |
| `payout.free_monthly_threshold_cents` | 5000 | **$50 free automatic monthly payout** (platform absorbs Stripe Connect Express payout cost out of its product-cut margin). |
| `payout.min_threshold_cents` | 2000 | **$20 minimum** for early / on-demand withdrawal ($20–$49.99). Synced in `HearthWriteMonetizationFees.php` (`hw_stripe_payout_min_embers` = 2000, `hw_stripe_payout_free_monthly_min_embers` = 5000, `hw_stripe_payout_early_fee_cents` = 250). |
| `payout.early_withdrawal_fee_cents` | 250 | **$2.50 flat Stripe pass-through fee** on early/on-demand withdrawals between $20 and $49.99 so the platform never loses money on Stripe Connect Express active-account + payout fees. |
| `payout.hold_days` | 14 | Earnings sit in `pending` this long |
| `payout.first_payout_hold_days` | 30 | Longer hold on an author's first payout |
| `payout.max_negative_balance_cents` | 5000 | Chargeback debt tolerance; beyond this, payouts freeze and the account is reviewed (Section 11) |
| `purchase.warn_hours` | 24 | Checkout warns when a chapter frees up within this many hours |
| `early_access.default_delay_days` | 7 | |
| `early_access.max_delay_days` | 30 | |
| `ads.max_units_per_chapter` | 2 | |

### Rules
- **Fee guard** (replaces the margin guard): the platform cut no longer has to cover fees. Instead, when `payments.buyer_fee` or the provider fee schedule changes, reject the config if the buyer fee would be less than the provider's actual fee for any allowed amount and payment method. A nightly check compares collected buyer fees to the actual provider fees in the ledger and alerts if `fee_recovery` runs negative over a rolling window (e.g., because of international cards).
- `getConfig(key, at = now())` returns the row effective at `at`.
- Changing a value inserts a new row and closes the prior one. Never update in place.
- Every ledger-producing transaction stores `config_snapshot jsonb` of the rates it used.
- The public transparency endpoint reads `getConfig()` for the keys marked public.

---

## 5. Ledger (the core)

Double-entry journal. Balances are **derived**, never stored as the source of truth (a cached `balance` column is allowed but must be reconcilable).

### Tables

```
ledger_accounts
  id, owner_type ('platform'|'author'|'reader'|'provider_clearing'|'reserve'),
  owner_id nullable, account_type ('revenue'|'expense'|'payable'|'cash'|'currency'|'reserve'),
  currency

ledger_transactions
  id, kind (enum, see below), occurred_at, idempotency_key unique,
  source_type, source_id,              -- e.g. 'tip', tip.id
  config_snapshot jsonb, metadata jsonb

ledger_entries
  id, transaction_id, account_id, direction ('debit'|'credit'),
  amount_cents bigint CHECK (amount_cents > 0), currency
  -- CONSTRAINT: for each transaction, sum(debits) = sum(credits)
```

**`kind` enum** (extensible without schema change): `tip`, `chapter_purchase`, `subscription_payment`, `subscription_share`, `processing_fee`, `ad_revenue_share`, `membership_payment`, `season_pass`, `cosmetic_purchase`, `ember_topup`, `ember_spend`, `buyer_fee`, `refund`, `chargeback`, `payout`, `payout_reversal`, `promotion_purchase`, `currency_conversion`, `adjustment`.

### Required behavior
- A single `postTransaction()` function is the only write path and enforces balanced debits/credits inside one DB transaction; where the engine supports it (Postgres), also add a deferred constraint. The daily `ledger_reconcile` job is the backstop on every engine.
- Every money-in transaction records the user-paid fee as `buyer_fee` (credit platform `fee_recovery` revenue) and also posts a `processing_fee` entry (debit platform `expense`, credit provider clearing) using the actual fee reported by the provider. True platform margin and fee recovery are always computable. Splits never include the buyer fee.
- Author "available" vs "pending" balance: entries from the last `payout.hold_days` credit a `pending` account; a nightly job moves matured amounts to `available`.
- Refunds/chargebacks post reversing transactions (never delete).
- Provide `getAuthorBalance(authorId)` → `{ pending, available, lifetime }` and `getAuthorStatement(authorId, range)` → itemized entries joined to their source records.

---

## 6. Revenue modules

### 6.1 Subscriptions (readers)

```
subscription_plans
  id, name, price_cents, interval ('month'|'year'), benefits jsonb, active

user_subscriptions
  id, user_id, plan_id, status ('active'|'past_due'|'canceled'|'expired'),
  current_period_start, current_period_end, cancel_at_period_end,
  provider_subscription_id, grace_until
```

- **Benefits**: removes all **external / third-party ads** (internal promotions / boosted stories remain in discovery grids), offline reading, seasonal cosmetics, and a **monthly Ember stipend** (cash-accounted, credited as `ember_purchased`-class so it cannot be self-cashed-out and must be spent on authors, tips, chapters, memberships, or books). **Decoupled from author early-access chapters:** site-wide Reader Premium does **not** unlock author advance chapters (which belong to Author Memberships, Season Passes, and one-off chapter unlocks), eliminating author revenue cannibalization.
- **Failed renewal**: `past_due` with a 5-day grace period before benefits stop.
- **Revenue handling**: post each payment as `subscription_payment` crediting platform revenue (with the monthly Ember stipend value reserved in `ember_liability`). When subscribers spend their monthly Ember stipend on authors, authors earn directly from the stories they read. Reading-time share (Section 6.4b) remains deferred.
- Webhooks drive state; the UI never trusts client-side status.

### 6.2 Tips

```
tips
  id, tipper_id, recipient_author_id, story_id null, chapter_id null,
  amount_cents, platform_cut_cents, author_cents,
  is_public_name bool, is_public_amount bool, ledger_transaction_id, created_at
```

- Tip creation: checkout → webhook confirms → post ledger transaction (platform cut per `tip.platform_pct`, rest to author's pending account) → insert tip row.
- Public aggregates only: `chapter_tip_counts(chapter_id, count, total_cents_bucketed)`. Individual amounts are private unless `is_public_amount`.
- Min tip: `tip.min_cents` (default 500), enforced server-side. Preset amounts in UI (e.g., $5 / $10 / $20); custom amounts at or above the minimum allowed. The buyer pays processing fees on top of the tip, shown at checkout. The author always receives exactly 90% of the listed tip amount. Ember-funded tips carry no buyer fee and are not bound by `tip.min_cents` (Section 6.7).

### 6.3 Advance chapters (early access)

```
chapter_access_rules
  chapter_id PK,
  early_access bool,
  published_at,
  free_release_at timestamptz,      -- REQUIRED when early_access = true
  one_off_price_cents null,
  membership_tier_ids jsonb null,   -- author membership tiers that unlock this chapter
  CHECK (early_access = false OR free_release_at IS NOT NULL),
  CHECK (free_release_at >= published_at)

chapter_purchases
  id, user_id, chapter_id, amount_cents, platform_cut_cents, author_cents,
  ledger_transaction_id, created_at, UNIQUE (user_id, chapter_id)
```

**Immutability rule (enforce in the service layer AND with a DB trigger):** on update of `chapter_access_rules`, reject any change where `new.free_release_at > old.free_release_at`. Authors may only shorten the window or convert to free.

**Access decision function** (single source of truth, used by API and SSR):

```
canRead(user, chapter):
  rule = rules[chapter]
  if !rule.early_access or now >= rule.free_release_at -> ALLOW (reason: 'free')
  if author or editor of story                         -> ALLOW (reason: 'author')
  if user has active author_membership covering rule   -> ALLOW (reason: 'author_membership')
  if user has active season_pass covering chapter      -> ALLOW (reason: 'season_pass')
  if chapter_purchases exists for (user, chapter)      -> ALLOW (reason: 'purchased')
  else DENY with { unlocks_at: rule.free_release_at, price_cents, membership_tiers[] }
```

- A scheduled job is NOT needed to "unlock" chapters; the time comparison in `canRead` handles it. (Avoids missed-job bugs.)
- Locked-chapter UI must show: free release date, author membership tier option(s), and one-off price (Embers or card).
- **Purchase disclosure (required)**: the checkout screen must state "This chapter becomes free for everyone on <free_release_at>." If `free_release_at` is within `purchase.warn_hours`, require an explicit confirmation ("It's free in 6 hours. Buy anyway?"). Purchases below `chapter_purchase.min_cents` must be bundled (arc/multi-chapter cart) rather than sold singly.

### 6.4 Ad revenue share

**Impression/pageview tracking**

```
chapter_view_events           -- append-only, partitioned by month
  id, occurred_at, story_id, chapter_id, author_id,
  viewer_hash,                -- salted daily hash, not raw user id
  is_valid bool,              -- bot/fraud filter result
  ad_free bool,               -- subscriber view (no ads served)
  est_read_seconds

ad_revenue_periods
  id, period_start, period_end, status ('open'|'closed'|'distributed'),
  author_pool_pct_snapshot,   -- from config
  author_pool_net_cents,      -- NET revenue from chapter-page units only
  total_valid_ad_views

ad_revenue_period_lines     -- one row per ad surface, from the network report
  period_id, surface ('chapter'|'browse'|'home'|'other'),
  gross_cents, network_fees_cents, net_cents,
  feeds_author_pool bool      -- true only for surface = 'chapter'

ad_revenue_author_shares
  id, period_id, author_id, story_id,
  valid_ad_views, share_cents, calculation jsonb,
  ledger_transaction_id
```

**Distribution algorithm (run at period close, monthly):**

1. Ingest the ad network report **split by ad unit/surface** (manual upload or API) into `ad_revenue_period_lines`. **Scope decision: the author pool is funded only by ad units shown on chapter pages (`chapter_top`, `chapter_bottom`).** Revenue from browse, home, and other discovery surfaces is platform revenue, because authors' chapter content did not earn it. The public transparency page must say "70% of net ad revenue earned on chapter pages." This requires separate ad units (or channels) per surface so the network report can be split; if the network cannot split by surface, do not launch ad-share until it can. `net = chapter-surface gross − network fees`.
2. `author_pool = floor(net * author_pool_pct / 100)`. Default `author_pool_pct` is 70 (author 70 / platform 30). The percentage always applies to **net** revenue actually received, never to gross figures the platform didn't collect.
3. Count **valid, ad-bearing** views only: `is_valid = true AND ad_free = false`.
4. For each story: `story_share = floor(author_pool * story_valid_views / total_valid_views)`.
5. Split `story_share` among co-authors per `story_author_splits` (default 100% to owner).
6. Distribute rounding remainder to authors using the largest-remainder method (Section 3), so the author pool is paid out in full and the ledger balances with no cents left over.
7. Post one ledger transaction per author-story share; store the formula inputs in `calculation` JSON so the dashboard can render "your views ÷ total views × pool".

**Important — direct-attribution refinement:** where the ad network can report revenue **per page/URL** (Ad Manager key-values or custom channels), prefer per-story actual revenue over proportional-by-views allocation. Implement `AdRevenueAttributionStrategy` with two implementations: `PerStoryActual` and `ProportionalByViews`; select per period based on data availability. `PerStoryActual` is the preferred, most direct method; `ProportionalByViews` is a documented fallback and must be disclosed as such on the transparency page whenever it is used.

**Network capability check (do before choosing a network):** confirm in writing that the network can report revenue per page/URL or per custom channel. Self-serve tools such as AdSense custom/URL channels and Ad Manager key-value reporting generally can; managed networks such as Mediavine or Raptive typically report at the site or ad-unit level, so plan on the proportional fallback with them unless they confirm otherwise.

**Decided network:** start with **AdSense**, with per-surface ad units or custom channels named `chapter_top`, `chapter_bottom` (these two feed the author pool), `browse_native` and `home_native` (platform only). Move to **Google Ad Manager** once traffic qualifies, keeping the same surface names as key-values. **Mediavine and Raptive are deferred.**

**Fraud controls:** exclude self-views by the author; rate-limit repeat views per `viewer_hash`/chapter/day; flag outlier spikes for manual review before distribution.

### 6.4b Subscriber reading-time share (DEFERRED: not in the current plan)

> Decision: leave out for now because it reduces platform margin. Keep `subscription_share.author_pct` at 0, the `.subscription_share` flag off, and do not build the tables below. The design is kept here so it can be added later without rework. While deferred, authors are not paid for subscriber reads.

Subscribers see no ads, so their reading earns authors nothing from ad-share, and they unlock early-access chapters. To keep authors paid for those reads, a fixed percentage of **net subscription revenue** is paid to authors by what each subscriber actually reads. This is a pool only in the sense Principle 1 allows: its size is a stated percentage of real revenue (default 30%), and attribution is per subscriber, not platform-wide.

```
reading_time_daily            -- subscriber reading, aggregated per day (not per event)
  user_id, day, story_id, chapter_id, valid_seconds
  -- retention: 13 months; disclose in the privacy policy. Only for subscribers.

subscription_share_periods
  id, period_start, period_end, status ('open'|'closed'|'distributed'),
  net_subscription_revenue_cents,  -- recognized in period, after processing/app-store fees;
                                   -- annual plans amortized 1/12 per month
  author_pct_snapshot, distributed_cents

subscription_author_shares
  id, period_id, author_id, story_id, valid_seconds, share_cents,
  calculation jsonb, ledger_transaction_id
```

**Algorithm (monthly, user-centric):**
1. For each subscriber active in the period: `subscriber_pool = floor(subscriber_net_revenue * author_pct / 100)`.
2. Split `subscriber_pool` across the stories that subscriber read, proportional to `valid_seconds` (largest-remainder rounding). Split each story's amount among co-authors per `story_author_splits`.
3. A subscriber with zero valid reading time contributes nothing to authors; that share stays with the platform. Document this on the transparency page.
4. Sum per author and post one `subscription_share` ledger transaction per author-story, storing the inputs in `calculation` ("your readers' time ÷ their total reading × their pool").

**Valid seconds** exclude: idle time (no scroll/visibility activity), reads under 15 seconds, time beyond 2× the chapter's expected reading time (word count ÷ 200 wpm), and anything beyond a per-subscriber daily cap (default 4 hours). Authors cannot earn from their own subscriptions or from accounts flagged by the fraud scan.

### 6.5 Author memberships (Phase 1)

```
author_membership_tiers
  id, author_id, name, price_cents, author_absorbs_fee bool default false,
  perks jsonb, active

author_memberships
  id, user_id, tier_id, status, provider_subscription_id,
  current_period_end, ...
```

- Revenue: `author_membership.platform_pct` (default 10, **excluding processing**; the buyer pays fees on top by default, or the author may toggle `author_absorbs_fee = true` so the buyer pays the exact listed price and actual processing fees are deducted from the author's share). Tier prices below `author_membership.min_tier_cents` are rejected at save time.
- Perks are metadata; enforceable perks (early chapters) integrate with `canRead` via `membership_tier_ids` on `chapter_access_rules`.
- Supporter cosmetics are granted via the cosmetics module on membership start (see 6.8).

### 6.5b Completed-arc / book downloads (Phase 2)

```
book_bundles
  id, author_id, story_id, title, description, price_cents,
  author_absorbs_fee bool default false,
  format_flags jsonb,       -- ['epub', 'pdf'] (DRM-free)
  chapter_range_json jsonb, -- chapters included in the compiled bundle
  active

book_bundle_purchases
  id, user_id, bundle_id, amount_cents, platform_cut_cents, author_cents,
  ledger_transaction_id, created_at, UNIQUE (user_id, bundle_id)
```

- One-time purchase of a clean, **DRM-free EPUB/PDF** edition of a completed arc or finished book while the web serial remains free to read on-site (Principle 2).
- Revenue: `book_download.platform_pct` (default **10%**, giving authors **90%** of the listed price; buyer pays processing fee on top by default unless `author_absorbs_fee = true`). Purchasable via card or Embers.
- Re-downloadable indefinitely from the reader's Library after purchase.

### 6.6 Season pass (Phase 2)

```
season_passes
  id, author_id, story_id, title, price_cents,
  covers_from_chapter_id, covers_until_date | covers_chapter_count,
  max_sales null, active

season_pass_purchases
  id, user_id, pass_id, amount_cents, ...
```

- `canRead` gains a branch: active pass covering this chapter → allow.
- Must disclose in UI exactly what is covered and the delivery window. Refund policy if author fails to publish the promised content by a deadline (`pass.delivery_deadline`) → automatic partial refund job.

### 6.7 Currencies: Wisps (free) and Embers (paid) (Phase 2–3)

> Source of truth for Wisps: repo `GhostTG/HearthWrite@develop` — `docs/monetization-system.md` (Locked contract) and `wp-content/themes/kadence-child/PHP/HearthWriteWisps.php`. Where this section and the repo disagree on earn rates, caps, sinks, naming or rarity, the repo wins.

Two currencies, never convertible into each other. Ledger naming follows the repo: Wisps = `account_type=wisps`, `currency=WSP`; Embers = `account_type=embers`, `currency=EMB`.

- **Wisps (soft)**: earned through participation. They cannot be bought, sold or cashed out, and cannot fund any cash-backed feature (tips, purchases, memberships, bounties/Jobs Board, ad marketplace).
  - **Sinks (only these two)**: cosmetics (Section 6.8) and **overlay-only** visibility boosts. Wisps never affect organic discovery scores.
  - **Peer transfers**: Wisps can be sent 1:1 to another member through the Wallet. The limit is `hw_wisps_transfer_max` (500 per send). Sends are final, and blocked relationships cannot transfer.
  - **Earn rates and caps (live)**: `hw_wisps_daily_earn_cap` = 25 Wisps/day across all capped sources; daily visit = 5 (`hw_wisps_daily_visit_amount`); XP-linked engagement bonus = `clamp(floor(xp/10), 1, 3)` per XP grant; official Jobs Board completions grant Wisps (`calling_complete`). All grants are idempotent.
  - **Anti-abuse**: daily cap, no rewards for self-reviews, minimum review length, one reward per story per user, cooldowns and diminishing returns.
- **Embers (hard)**: bought with cash at a fixed, public rate (`ember.cents_per_ember`, default 100 Embers = $1.00). They are credited only from verified payment webhooks. The buyer pays the processing fee on top of the pack price at top-up.
- **Identity firewall**: neither currency can buy Commons Trust, XP/tiers, Arena votes/placement, review stars/helpfulness, or organic Rankings/discovery scores.

```
currency_accounts   -- one row per user per balance type
  user_id, balance_type ('wisp'|'ember_purchased'|'ember_payable'), balance bigint,
  lifetime_earned, lifetime_spent

currency_transactions
  id, user_id, balance_type, delta bigint,
  reason ('engagement_reward'|'peer_send'|'peer_receive'|'ember_purchase'|'ember_spend'|'bounty_funding'|'bounty_payout'|'cosmetic'|'cosmetic_refund'|'cashout'|'clawback'|...),
  source_type, source_id, created_at
```

- **Balance types:**
  - `wisp`: free, earned. **Never cashable.**
  - `ember_purchased`: Embers the user bought. Spendable, but **never cashable by the person who bought them**.
  - `ember_payable`: Embers received as payment by an author or worker (see the payout rule below). **The only cashable balance.**
- **Class propagation**: Ember-funded escrow (bounties) keeps the Ember class through escrow. The worker always receives `ember_payable`. Wisps cannot fund bounties, so engagement farming has no path to cash.
- **What Embers can buy (decided)**: cosmetics (Section 6.8), tips, chapter purchases, author memberships, season passes, bounties/Jobs Board, promotion campaigns/ad marketplace, and peer Ember gifts. Peer gifts carry `ember.peer_gift_fee_pct` (5%).
- **Fees and minimums for Ember spends**: processing is paid once, by the buyer, at top-up. Ember-funded spends carry no buyer fee, and the per-card-transaction minimums (`tip.min_cents`, `chapter_purchase.min_cents`) do not apply to them. The only Ember minimums are product floors (e.g., 1 chapter, 1 tier). Each product's own platform cut still applies.

#### Ember payout rule

When Embers fund a tip, chapter purchase, membership, season pass or bounty payout to an author or worker:

1. Compute the split on the Ember amount using that product's platform cut and the standard rounding rule (platform `floor`, remainder to the recipient).
2. Credit the recipient's share to their **`ember_payable`** balance. The cash value is fixed at spend time at `ember.cents_per_ember` and snapshotted in `config_snapshot`.
3. The recipient's earnings go through the normal hold: pending for `payout.hold_days` (`payout.first_payout_hold_days` for a first payout), then available.
4. **Cash-out** of `ember_payable` requires KYC/tax verification, matured (non-pending) funds, an available balance of at least `payout.min_threshold_cents` ($20), and a non-negative balance. There is **0% extra percentage cash-out cut** (`currency_exchange.fee_pct = 0`); payout fees follow Section 7 (free monthly payout at $50+, or flat $2.50 Stripe pass-through fee for early withdrawals between $20 and $49.99).
5. The buyer's own `ember_purchased` balance is never cashable, no matter how it moves. Self-dealing detection (Section 11) blocks round-tripping through alt accounts or circular gifts.

**Ledger postings (cash ledger, Section 5):**

| Event | Debit | Credit |
|---|---|---|
| Top-up (pack price P, buyer fee F) | provider clearing P + F | platform `ember_liability` P; platform `fee_recovery` F |
| Actual processing fee | platform `expense` | provider clearing |
| Spend E Embers (cash value V) on an author product with cut c% | platform `ember_liability` V | platform `revenue` floor(V·c%); author `payable:pending` remainder (`kind`=`ember_spend`, `source` = product) |
| Spend on a platform product (cosmetic, promotion) | platform `ember_liability` V | platform `revenue` V (`kind`=`cosmetic_purchase` / `promotion_purchase`) |
| Cash-out of `ember_payable` worth V | author `payable:available` V | platform `revenue` (exchange fee); provider clearing (net payout) |

The Ember liability always equals the cash value of all unspent `ember_purchased` Embers. Recipients' `ember_payable` mirrors their author payable account. The daily reconcile checks both.

**Ember refunds (top-ups):**
- Refunds are allowed **only for unspent Embers** from that top-up, and only within `ember.refund_window_days` (14 days, confirmed) of purchase. The refund reverses the unspent `ember_purchased` against `ember_liability` and returns the matching share of the pack price. The buyer fee is non-refundable unless the platform is at fault (Section 11).
- **Once Embers are spent, they are not refunded.** Spends count first-in, first-out against the oldest top-up.
- **Checkout disclosure (required)**: before paying, the buyer sees the refund terms, e.g. "Unspent Embers can be refunded within 14 days. Spent Embers can't be refunded. The processing fee is non-refundable." The buyer must actively acknowledge this, and the acknowledgment is stored with the top-up.

**Chargebacks (top-ups):**
- Chargebacks cannot be disabled, because card networks allow them. Mitigation:
  - the checkout disclosure above, with its stored acknowledgment;
  - an itemized record of each spend (what was bought, when, from which IP/device, and delivery of the content or item), kept as dispute evidence and submitted automatically on dispute;
  - Stripe Radar rules, 3DS (forced on risky top-ups and first top-ups above a threshold), and per-account top-up velocity limits.
On a chargeback: (1) claw back any **unspent** `ember_purchased` from that top-up first (reverse it against `ember_liability`).
(2) If the Embers were already spent, the **platform `reserve` absorbs the loss**. Authors and workers are **never clawed back** for Ember-funded earnings. (3) The shortfall is recorded as debt on the buyer. **Ember spending is frozen** on the buyer's account (no Ember spends, gifts, top-ups or cash-outs) until the debt is repaid or written off under the negative-balance policy (Section 11).
(4) The buyer fee is not returned by the platform (the card network decides the dispute amount); any fee the network reverses is posted against `fee_recovery`.

- Legal flag: user-to-user value transfer and cash-out may trigger money-transmitter/licensing rules. Route all cash-out through the payment provider's marketplace product (e.g., Stripe Connect) and get legal review before launching Phase 3.

### 6.8 Cosmetics (Phase 2)

> Rules from the repo (`docs/monetization-system.md` Locked contract; `HearthWriteCosmetics.php`): cosmetics can be bought with **Wisps or Embers** at catalog prices; they never affect Trust, XP, reviews or discovery. **Rarity is derived from time-to-earn**, never hand-set and never randomized. Rarity tiers use the repo's five names: `common`, `uncommon`, `rare`, `epic`, `legendary`. Wisp purchases are engagement value with no cash revenue. Ember purchases are real cash revenue to the platform.

```
cosmetic_items
  id, slug, name, category ('border'|'banner'|'badge'|'username_effect'|'theme'|'reader_skin'|'map_skin'|'map_asset_pack'|'pack'),
  price_wisps bigint null,                 -- null = not buyable with Wisps
  price_embers bigint null,                -- null = not buyable with Embers
  est_days_to_earn numeric null,           -- price_wisps / cosmetics.median_daily_wisps (recomputed when config changes)
  rarity ('common'|'uncommon'|'rare'|'epic'|'legendary'),  -- DERIVED, never hand-set
  grant_only bool,                         -- both prices null; unlocked by a rule, author support, or admin grant
  is_seasonal bool, re_earnable bool,
  tied_author_id null, tied_story_id null,
  earn_rule_id null, asset_url, active
  -- CHECK: grant_only OR price_wisps IS NOT NULL OR price_embers IS NOT NULL
  -- CHECK: purchase_exclusive = (price_wisps IS NULL AND NOT grant_only AND price_embers IS NOT NULL)
  -- SERVICE RULE (cosmetics service, on every save and whenever the ratio changes):
  --   if price_wisps IS NOT NULL: price_embers := ceil(price_wisps * cosmetics.embers_per_wisp_ratio)  -- derived; any hand-set value is rejected
  --   if Ember-only (purchase-exclusive): price_embers is set by hand and required
  --   if grant_only: both prices must be NULL

user_inventory     (user_id, item_id, acquired_at, acquired_via ('wisps'|'embers'|'earn_rule'|'author_support'|'admin_grant'))
user_equipped      (user_id, category, item_id)  -- PK (user_id, category)
user_showcase      (user_id, slot 1..3, item_id)
cosmetic_earn_rules (id, milestone_type, threshold, item_id)
```

- **Rarity derivation**: for items with `price_wisps`, `est_days_to_earn = price_wisps / cosmetics.median_daily_wisps` (the median cannot exceed the 25/day cap), mapped through `cosmetics.rarity_thresholds_days`. For Ember-only items, the Wisp-equivalent is `price_embers / cosmetics.embers_per_wisp_ratio`, then the same mapping. Grant-only items take their tier from the earn rule's expected time to reach the threshold.
- **Ember price vs Wisp price (decided)**: an Ember-only (purchase-exclusive) item has its own hand-set `price_embers`. An item that can be earned with Wisps derives its Ember price from `price_wisps × cosmetics.embers_per_wisp_ratio`, so its Ember price is never hand-set. Changing the ratio re-derives every such price, versioned like any config change. Wisps and Embers still never convert into each other; the ratio only sets a catalog price.
- **Wisp purchase**: writes to `currency_transactions` only. No ledger revenue entry, because no cash changes hands.
- **Ember purchase**: debits the buyer's Embers (`ember_purchased` first, then `ember_payable` if the user chooses). When the Embers are recognized, post a `cosmetic_purchase` ledger transaction that debits `ember_liability` for the cash value at `ember.cents_per_ember`. For a platform item, 100% is credited to platform `revenue`. For an author-tied item, see below. If the inventory insert fails after the debit, refund the same currency (`hw_cosmetics_refund_spend()`, reason `cosmetic_refund`) and reverse the ledger entry.
- **Author-tied items**: when an author-tied item (`tied_author_id` set) is bought with Embers, the author gets `cosmetics.author_tied_ember_share_pct` (default 70%) of the net revenue: the Ember cash value, after any refund or reversal. It is posted to the author's `payable:pending` account and credited as `ember_payable`, then follows the Ember payout rule (Section 6.7). The platform keeps 30% (rounding per Section 3). Wisp purchases of author-tied items pay nothing. Existing `author_support` grants (badges unlocked by tipping, backing or following) stay as they are.

#### Rarity migration (hand-set → derived)

The repo (`HearthWriteCosmetics.php`) currently stores a hand-set `rarity` per item. Steps:
1. **Compute**: add `derived_rarity`, filled from the rules above. Set `cosmetics.embers_per_wisp_ratio` and `cosmetics.rarity_thresholds_days` first, and re-derive Ember prices for Wisp-earnable items.
2. **Report**: a dry-run script writes, for every item, the slug, old rarity, new rarity, old and new `price_embers`, and the number of current owners. Review it with Tre before cutover.
3. **Owner badge snapshot (decided)**: existing owners keep a cosmetic snapshot of the rarity they bought (`user_inventory.rarity_at_acquisition`, shown as a small "original" badge). New acquisitions show the derived rarity.
4. **Cutover**: in one release, swap `rarity` to the derived value, make the column read-only (writes only through the derivation service), write the owner rarity snapshots, and log every change to the config audit log. Rollback restores from the dry-run report.
- **Early-supporter packs** (repo: First Flame): grant-only, via `hw_cosmetic_pack_grant_early_supporter()`.
- **Map skins & Atlas asset packs** (`category` = `'map_skin'` | `'map_asset_pack'`): thematic customization packs for Story Manager's Atlas / interactive maps (e.g., *Sci-Fi / Future*, *High Fantasy*, custom terrain textures, map markers/pins, compass roses, and border styles). Purchasable with Wisps or Embers (or Ember-only curated packs) under the same fixed-price, no-gacha rules (Principle 3) and Identity Firewall (purely visual worldbuilding customization; never gates core Atlas functionality or organic discovery).
- Equip validates ownership server-side.
- Earn rules are data-driven: a job or event handler evaluates `milestone_type` events against `cosmetic_earn_rules` and grants items idempotently.
- **Constraints:** no randomization, no timers on availability, seasonal items must be re-earnable, and fixed visible prices in both currencies (Principle 3).

### 6.9 Marketplace / job board (Phase 3)

```
bounties
  id, poster_id, story_id null, kind ('beta_read'|'edit'|'cover_art'|'translation'|'other'),
  title, description, reward_credits, slots, status, expires_at

bounty_claims
  id, bounty_id, worker_id, status ('claimed'|'submitted'|'accepted'|'rejected'|'disputed'),
  submitted_at, resolved_at
```

- **Escrow**: reward credits move poster → escrow at posting, **retaining their credit class** (Section 6.7); released to the worker on acceptance as `ember_payable` (Section 6.7; bounties are Ember-funded only); auto-release after N days if poster is unresponsive; dispute path to moderators.
- Reputation: accepted-claim count and rating feed a visible trust score (not purchasable).
- Platform fee taken from escrow release (repo: 15%, `hw_monetization_fee_bps_*`). The worker's share is credited per the Ember payout rule (Section 6.7).

### 6.10 Promotion campaigns / "boosts" (Phase 3)

A boost is **not** a ranking weight. It is a funded ad campaign that buys native story-card impressions in discovery grids, using the same placement system as third-party native ads (Section 8). Organic ranking is never influenced by money.

```
promo_campaigns
  id, story_id, tier_name, price_cents, impressions_purchased, impressions_delivered,
  starts_at, ends_at, status ('funding'|'active'|'completed'|'refunded'),
  funding_goal_cents, funded_cents

promo_contributions
  id, campaign_id, user_id, amount_cents, ledger_transaction_id, created_at

promo_impressions         -- append-only, aggregated for pacing
  campaign_id, occurred_at, placement ('browse'|'genre'|'home'), viewer_hash
```

- **Funding**: anyone (readers pooling money, or the author) can contribute toward a tier's fixed price. The campaign goes live once `funded_cents >= price_cents`.
- **Revenue**: 100% platform revenue (less payment processing fees), posted as `promotion_purchase`. No author share and no `platform_pct` config key.
- **Delivery**: campaign cards fill native ad slots using the same `<StoryCard variant="ad" />` component with the persistent "Ad" label. Optional supporter line: "Promoted by N readers."
- **Pacing**: delivery is spread evenly across the campaign window (job in Section 10).
- **Price floor**: tier prices must imply a CPM at or above `promo.min_cpm_cents`. When third-party demand is thin, house campaigns may fill unsold slots.
- **Caps**: fixed-price tiers only (no bidding), at most `promo.max_active_campaigns_per_story` active per story.
- **Refunds**: contributions are refundable until the campaign starts; if impressions under-deliver, refund the undelivered portion pro rata.
- **Quality gate**: promoted stories must pass the same content standards as any ad.
- **UI copy requirement**: funding UI must state that money goes to the platform's promotion system, not to the author, and show a separate "Tip the author" button beside it.

### 6.11 Licensing & analytics (Phase 4)

- `translation_licenses`, `adaptation_inquiries`: brokered deals with `broker_fee_pct` in config; contracts handled off-platform initially, tracked as records with status.
- `author_analytics`: paid tier gated by a plan flag; read-only queries over `chapter_view_events` aggregates (retention by chapter, drop-off). No new reader-facing surface.

---

## 7. Payouts

```
author_payout_profiles
  author_id, provider_account_id, tax_form_status ('missing'|'submitted'|'verified'),
  country, payout_method, kyc_status

payouts
  id, author_id, amount_cents, status ('queued'|'processing'|'paid'|'failed'|'reversed'),
  provider_payout_id, ledger_transaction_id, requested_at, paid_at, failure_reason
```

Rules:
- Eligible when `available >= payout.min_threshold_cents` ($20), KYC/tax info verified (Stripe Connect Express across all supported countries; W-9/1099 for US, W-8BEN/local KYC for international).
- **Free monthly automatic payout at $50+ (`payout.free_monthly_threshold_cents`):** monthly `payout_run` automatically pays out all eligible balances ≥ $50 with **$0 fee to the author** (platform absorbs Stripe Connect Express costs out of its product-cut margin).
- **Early / on-demand withdrawal ($20–$49.99):** authors may request a manual withdrawal (rate-limited) starting at $20 (`payout.min_threshold_cents`) with a flat **$2.50 Stripe pass-through fee** (`payout.early_withdrawal_fee_cents`) deducted transparently before transfer.
- **0% percentage cash-out cut:** earned `ember_payable` converts 1:1 to USD at `ember.cents_per_ember` with no second percentage cut.
- Payout posts `payout` ledger transaction (author available → provider clearing, plus `fee_recovery` if early withdrawal fee applies); failure posts `payout_reversal`.
- Never pay from `pending`. Hold applies to all earning types (`payout.hold_days`; `payout.first_payout_hold_days` for an author's first payout).
- Payouts are blocked while an author's balance is negative (Section 11).
- Provide authors a CSV/JSON statement export and annual earnings summary for tax records.

---

## 8. Advertising rules

**Placement (server-side enforced, not just CSS):**

| Chapter length | Max ad units |
|---|---|
| < 1,500 words | 1 (`chapter_top` or `chapter_bottom`) |
| ≥ 1,500 words | 2 (`chapter_top` + `chapter_bottom` post-chapter, between chapter end and comments/next-chapter; hard cap — **zero mid-text ads**) |

- **Subscribers (`reader_premium`)**: **0 external / third-party ads** (always — zero chapter-page external ads and zero external native cards). **Internal promotions / boosted stories** (Section 6.10) **remain visible in their discovery grid slots** for Reader Premium members, because they are ecosystem-native story promotions rather than third-party ads (and never appear inside chapter text).
- Forbidden: **mid-chapter / mid-paragraph ads**, popups, interstitials, autoplay audio/video, full-screen overlays, between-chapter forced ads.
- Frequency cap per session (configurable).
- **Native ad cards** on browse/discovery grids only (never inside the reading column): `<StoryCard variant="ad" />` shares base styles with story cards, populated from the ad network's native data (headline, image, advertiser, CTA). Must render a persistent, high-contrast "Ad" label in a fixed position. Inject every Nth card (config `ads.native_interval`, default 9).
- **House promotion campaigns / boosted stories** (Section 6.10) fill native discovery slots, carry a clear "Sponsored" / "Ad" label, stay visible to both free and Reader Premium users, and are subject to the same frequency and density limits.
- Ad units are named by surface (`chapter_top`, `chapter_bottom`, `browse_native`, `home_native`) so network reports can be split. Only `chapter_*` revenue feeds the author pool (Section 6.4).
- Network-level controls to configure: blocked categories (gambling, dating, alcohol, political), blocked formats (autoplay, expandable, interstitial), advertiser blocklist table `ad_blocklist (type, value, reason)`.
- Ad service must degrade gracefully (no layout shift; reserve space; if ad fails, collapse the slot).

---

## 9. API surface (REST-style; adapt to your framework)

**Public**
- `GET /api/transparency/rates` — public config values

**Reader**
- `POST /api/subscriptions` · `DELETE /api/subscriptions/:id` · `GET /api/subscriptions/me`
- `GET /api/chapters/:id/access` → `{ allowed, reason, unlocks_at?, price_cents?, options[] }`
- `POST /api/chapters/:id/purchase`
- `POST /api/tips`
- `GET /api/cosmetics` · `GET /api/me/inventory` · `PUT /api/me/equipped` · `POST /api/cosmetics/:id/purchase`

**Author**
- `GET /api/author/earnings?from&to&source` — itemized statement
- `GET /api/author/earnings/export.csv`
- `GET /api/author/balance`
- `POST /api/author/payouts` · `GET /api/author/payouts`
- `PUT /api/stories/:id/chapters/:cid/access` — create/shorten early-access window (rejects extensions)
- `POST/PUT /api/author/membership-tiers` (Phase 2)

**Promotions (Phase 3)**
- `GET /api/promo/tiers` · `POST /api/promo/campaigns` (create for a story) · `POST /api/promo/campaigns/:id/contribute` · `GET /api/promo/campaigns/:id`

**Admin**
- `PUT /api/admin/config/:key` (creates a new versioned row; requires `reason`)
- `POST /api/admin/ad-periods/:id/close` · `POST .../distribute`
- `GET /api/admin/ledger/reconcile` — checks debits=credits and provider balance match
- Fraud review queue endpoints

**Webhooks**
- `POST /api/webhooks/payments` — verify signature, dedupe by event ID, then dispatch.

---

## 10. Background jobs

| Job | Schedule | Purpose |
|---|---|---|
| `mature_pending_balances` | nightly | Move entries past hold window to `available` |
| `close_ad_period` | monthly | Close, compute, distribute (admin-triggered after revenue import) |
| `subscription_grace_expiry` | hourly | Expire `past_due` subscriptions past grace |
| `payout_run` | monthly | Queue and send eligible free monthly payouts (≥ $50) |
| `earn_rule_evaluator` | event-driven | Grant earned cosmetics/credits |
| `season_pass_deadline_check` | daily | Trigger refunds on missed delivery |
| `bounty_auto_release` | daily | Release escrow on unresponsive posters |
| `view_event_fraud_scan` | hourly | Mark invalid views, flag anomalies |
| `ledger_reconcile` | daily | Alert on any imbalance |
| `promo_delivery_pacing` | hourly | Spread campaign impressions evenly across the window; close and refund under-delivery |

---

## 11. Security, compliance, and edge cases

- **Webhooks are the source of truth** for payment state; never grant entitlements from client redirects.
- **Idempotency** on all money-moving endpoints and webhook processing.
- **Authorization**: authors can only read their own earnings; admin config changes are audit-logged (who/when/why).
- **Chargebacks/refunds**: reverse the author's share from pending first, then available. Card disputes can arrive well after the 14-day hold (often up to about 120 days), so a balance can go negative. Policy: (1) a negative balance is carried as debt and nets against future earnings; (2) payouts are blocked while negative; (3) if debt exceeds `payout.max_negative_balance_cents` (default $50), freeze payouts and flag the account for review; (4) debt unrecovered after 12 months is written off by the platform, never pursued against small authors. Platform revenue also funds a `reserve` ledger account sized from observed dispute rates.
- **Refunds and the buyer fee**: the user-paid processing fee is non-refundable. A refund returns the listed price only, unless the platform is at fault (duplicate charge, failed delivery, or a season-pass delivery-deadline refund), in which case the fee is refunded too. Ember top-up refunds and chargebacks follow Section 6.7.
- **Privacy**: view events store a salted, rotating `viewer_hash`, not raw IDs; tipper identity hidden unless opted in.
- **Taxes/KYC**: collect through the payment provider's onboarding; block payouts until verified. VAT/sales-tax handling for subscriptions via the provider's tax product.
- **Minors**: if any users may be under 18, restrict purchases and payouts accordingly (consult counsel).
- **Currency/cash-out legal review** before Phase 3 (see 6.7).
- **Self-dealing**: block authors from earning ad-share on their own views and from tipping themselves; detect circular bounty/credit farming.

---

## 12. Build order

0. Scaffold the custom WordPress plugin (Section 15, Option B): InnoDB tables, the `postTransaction()` class, a dedicated ledger DB user and system cron. Set up Stripe Connect (Express, all supported countries) and Stripe Tax in test mode. Create AdSense units or custom channels `chapter_top`, `chapter_bottom`, `browse_native` and `home_native`, and confirm the per-surface revenue split (Section 6.4).
1. `config` (including the fee guard) + `ledger` + tests that debits always equal credits
2. `payments` provider abstraction + webhook pipeline (stubbed provider first)
3. `access` (chapter rules + `canRead`) with the immutability trigger
4. `subscriptions` (Reader Premium with monthly Ember stipend, decoupled from early-access)
5. `author_memberships` (recurring author tiers + advance-chapter gating)
6. `tips`
7. `chapter_purchases`
8. `ads` placement rules (`chapter_top` + `chapter_bottom`) + view event logging
9. `ad_revenue_share` period close + attribution strategies (the deferred `subscription_share`, Section 6.4b, is skipped)
10. `payouts` + author profiles (free monthly ≥ $50; early $20–$49.99 with $2.50 pass-through fee)
11. `author_dashboard` + statement export
12. `transparency` public page
13. **Phase 1 complete → ship.**
14. Phase 2: completed-arc / book downloads (DRM-free EPUB/PDF) → season pass → site currency → cosmetics (Wisps reconciliation resolved; see Sections 6.7–6.8)
15. Phase 3: marketplace → promotion campaigns → cash-out (after legal review)
16. Phase 4: analytics tier → licensing

All features ship behind flags: `monetization.subscriptions`, `.memberships`, `.tips`, `.advance_chapters`, `.book_downloads`, `.ad_share`, `.subscription_share`, `.cosmetics`, `.season_pass`, `.currency`, `.marketplace`, `.promotions`, `.native_ads`.

---

## 13. Testing requirements

- **Ledger property tests**: random sequences of transactions never produce an imbalanced journal; refunds exactly reverse originals.
- **Rounding tests**: splits always sum to gross.
- **Access tests**: table-driven `canRead` cases (free, early-access subscriber, purchased, expired window, author).
- **Immutability tests**: attempts to extend `free_release_at` are rejected at API and DB level.
- **Webhook tests**: duplicate delivery, out-of-order delivery, signature failure.
- **Ad distribution tests**: fixture period with known views/revenue → exact expected shares; fraud-filtered views excluded; both attribution strategies.
- **Config tests**: changing a rate does not alter historical ledger snapshots.
- **Fee tests**: checkout total = listed price + buyer fee, and the fee line is shown before payment; the author receives exactly (100 − cut)% of the listed price (never of price + fee); the buyer fee never enters a split; saving a `payments.buyer_fee` below the provider's actual fee is rejected (fee guard); a refund returns the listed price and keeps the buyer fee, except in platform-fault cases; the nightly fee-recovery check alerts when `fee_recovery` is negative.
- **Rounding tests (author-favoring)**: pool distributions pay out exactly the full author pool; two-party splits give the remainder to the author.
- **Ad pool scope tests**: browse/home revenue lines never enter the author pool; a period without a per-surface split cannot be distributed.
- **Subscription share tests (only when the deferred feature is enabled)**: fixture subscribers and reading logs → exact per-author amounts; zero-reading subscribers allocate nothing; self-subscription earns nothing; caps and idle filtering applied.
- **Balance-type tests**: Wisps cannot fund bounties, tips, purchases or any cash-backed spend; users cannot cash out Embers they purchased; Wisps and Embers never convert into each other; class survives escrow and dispute resolution.
- **Ember payout tests**: top-up posts cash → Ember liability; spend moves liability → platform revenue + author payable with exact amounts at the fixed rate; the recipient gets `ember_payable` and the buyer's `ember_purchased` never becomes cashable; cash-out is blocked without KYC, before hold days, or below $20, and applies the 10% `currency_exchange.fee_pct`; tips split 90/10.
- **Ember refund/chargeback tests**: a refund inside `ember.refund_window_days` returns only unspent Embers (FIFO) and keeps the buyer fee; refunds after the window, or of spent Embers, are rejected; checkout shows the refund terms and stores the acknowledgment; a chargeback claws back unspent Embers first, debits `reserve` for the spent remainder, never reverses author or worker earnings, and freezes the buyer's Ember spending until the debt is cleared; dispute evidence is assembled from spend records.
- **Cosmetic tests**: an Ember-only item requires a hand-set `price_embers`; for a Wisp-earnable item, a hand-set `price_embers` is rejected and the price equals `ceil(price_wisps × ratio)`, re-derived when the ratio changes; grant-only items have no prices and cannot be bought; a Wisp purchase posts no ledger revenue; an Ember purchase of a platform item posts 100% platform revenue; an Ember purchase of an author-tied item credits the author 70% as `ember_payable` (pending); rarity is derived and cannot be hand-set; the migration dry run lists every change and does not write.
- **Chargeback tests**: dispute after the hold produces a negative balance, blocks payouts, nets against later earnings, and freezes the account past `payout.max_negative_balance_cents`.
- **Checkout disclosure tests**: purchase UI always shows the free-release date; the confirmation step triggers inside `purchase.warn_hours`.
- **Playwright/e2E** for: subscribe → ad-free; tip → author balance; locked chapter → purchase → unlocked.

---

## 14. Open decisions (confirm before implementation)

**Decided in this revision**
- Ad share: 70% author / 30% platform of **net revenue from chapter-page ad units only**.
- Author membership cut: 10%, excluding processing (buyer pays fees on top), minimum tier $5.
- Tip minimum $5; chapter-purchase minimum $2 per card transaction; Ember pack minimum $5. These are kept for now and could be lowered. All cuts exclude processing: buyers pay fees on top, and the fee is non-refundable except in platform-fault cases.
- Wisps economy reconciled with the repo (`docs/monetization-system.md`, `HearthWriteWisps.php`, `HearthWriteCosmetics.php`): cosmetics can be bought with Wisps or Embers; rarity is derived from time-to-earn; Wisps are spent only on cosmetics and overlay boosts.
- What Embers can buy: cosmetics, tips, chapter purchases, author memberships, season passes, bounties/Jobs Board, promotion campaigns/ad marketplace, and peer gifts. Never Trust, XP, votes, reviews or organic ranking.
- Ember payout rule (Section 6.7).
- Cuts: tips 10%, cash-out 10%, minimum payout $20 (code changes needed in the repo).
- Cosmetic pricing: Ember-only items are hand-priced; Wisp-earnable items derive their Ember price from the ratio. Authors get 70% of Ember sales of author-tied items.
- Payouts weekly, $20 minimum. Peer Ember gift fee 5% (`ember.peer_gift_fee_pct`). Existing owners keep a snapshot of their old rarity badge. Minimums kept: tip $5, chapter $2, tier $5, Ember pack $5. Cosmetic ratio: 10 Wisps = 1 Ember (`cosmetics.embers_per_wisp_ratio` = 0.1).
- Ember refunds: unspent only, within 14 days (confirmed); chargebacks are absorbed by the reserve, with no author clawback and the buyer's Ember spending frozen.
- Platform: custom WordPress plugin (Section 15, Option B) with InnoDB tables, a single `postTransaction()` class, system cron and a dedicated ledger DB user. Option A (separate service) is kept as a future extraction path behind the same interface.
- Payments: Stripe Connect with Express accounts, plus Stripe Tax.
- Ads: AdSense with per-surface units or custom channels `chapter_top`, `chapter_mid`, `browse_native` and `home_native`; Ad Manager once traffic qualifies; Mediavine and Raptive deferred.
- Launch scope: USD only, US payouts only (W-9 and 1099 through Stripe). Other countries later.
- Rounding favors authors everywhere.
- Subscription revenue is **not** shared with authors for now (reading-time share deferred, Section 6.4b).
- Chargeback policy (Section 11) and purchase-time free-release disclosure (Section 6.3).

- **Decided in v3.4 (2026-12-15):**
  - **Ember cash-out & payouts:** 0% extra cash-out cut on earned `ember_payable` (`currency_exchange.fee_pct = 0`); free automatic monthly payout at $50+ (`payout.free_monthly_threshold_cents = 5000`); early/on-demand withdrawal from $20–$49.99 pays flat $2.50 Stripe pass-through fee (`payout.early_withdrawal_fee_cents = 250`). Peer Ember gift fee remains 5%.
  - **Reader Premium ad rule & decoupling:** `reader_premium` removes **only external / third-party ads** (internal promotions / boosted stories remain in discovery grids); decoupled from author early-access chapters and instead grants a monthly Ember stipend to spend directly on authors.
  - **Map skins & Atlas asset packs (Cosmetics):** added `map_skin` and `map_asset_pack` categories (e.g., future/sci-fi, fantasy map themes, pins, markers, cartography ornaments) purchasable with Wisps or Embers under fixed-price / Identity Firewall rules.
  - **Author Memberships promoted to Phase 1** alongside Tips, Paid Chapters, and Ad Share.
  - **Zero mid-chapter ads:** replaced `chapter_mid` with `chapter_bottom` (post-chapter). Max 2 units (`chapter_top` + `chapter_bottom`).
  - **Processing fees:** buyer-paid default retained; sub-$5 micro-spends routed through Embers; optional author **"absorb fee"** toggle on Author Memberships, Paid Chapters, and Book Downloads.
  - **International launch payouts:** all Stripe Connect Express supported countries at launch (USD billing, W-9/1099 & W-8BEN handled by Stripe).
  - **Completed-Arc / Book Downloads (Phase 2):** DRM-free EPUB/PDF bundles at 90% author / 10% platform (`book_download.platform_pct = 10`).

**Still open**
- None. All open decisions are resolved as of v3.4.

---

## 15. Platform and database portability

The schema above is written Postgres-style. If the site runs on WordPress/PHP with MySQL or MariaDB, choose one of the two options below before building.

**Option A (future extraction path, not built now): separate money service.** A small service with its own database (Postgres is fine) owns config, ledger, subscriptions, payouts, and the share calculations. WordPress talks to it through signed server-to-server calls and keeps only an entitlement cache. This keeps financial tables out of reach of plugins, themes, and migrations, and lets every Postgres feature in this spec be used as written. If the plugin outgrows WordPress, extract it behind the **same interface** (`postTransaction()`, `PaymentProvider`, `canRead`, balance and statement calls), so callers don't change.

**Option B (DECIDED): inside WordPress as a custom plugin.** Use custom InnoDB tables (never posts/meta or MyISAM). All money writes go through a single PHP class that wraps `postTransaction()` in a DB transaction. Ledger, payout and period-close jobs run on system cron, not WP-Cron. Ledger tables are writable only by a dedicated database user. Use the mapping below. Keep the money layer behind the interface described in Option A so it can be extracted later.

| Spec feature | Postgres | MySQL 8 / MariaDB 10.5+ |
|---|---|---|
| `timestamptz` | native | `DATETIME(6)` or `TIMESTAMP(6)`, session time zone fixed to UTC |
| `jsonb` | native | `JSON` (MariaDB stores as validated text; no GIN-style indexing, index extracted columns instead) |
| UUID keys | `uuid` | `CHAR(36)` or `BINARY(16)` |
| Partitioned event tables | declarative partitioning | `PARTITION BY RANGE`; the partition column must be in every unique key. Or skip partitioning and aggregate/archive with a job |
| `CHECK` constraints | native | enforced in MySQL 8.0.16+ and MariaDB 10.2.1+ (verify the host's version) |
| Immutability trigger (`free_release_at` can't move later) | `BEFORE UPDATE` trigger | `BEFORE UPDATE` trigger using `SIGNAL SQLSTATE '45000'` |
| Balanced debits = credits | deferred constraint possible | **not enforceable at DB level**; rely on `postTransaction()` in one transaction plus the daily reconcile job |
| Row locking for balances | `SELECT ... FOR UPDATE` | same, InnoDB only |

**WordPress-specific cautions (both options)**
- **Page caching**: chapter pages with per-user access cannot be fully page-cached; serve the shell from cache and resolve `canRead` per request (or via an authenticated fetch), or locked content can leak or paying users can be denied.
- **Scheduled jobs**: do not rely on WP-Cron for ledger, payout, or period-close jobs; use real system cron or a queue worker.
- **Webhooks**: expose as dedicated REST routes that verify provider signatures and dedupe by event ID before touching anything else.
- **Database access**: restrict write access to ledger tables to a dedicated DB user used only by the money layer.

---

## Revision notes

This revision resolved: Principle 1 wording and attribution method; ad pool scope (chapter pages only, per-surface reporting); rounding rule conflict; fee-inclusive cuts with a margin guard and raised minimums (superseded in v3); credit-class tracking through escrow; subscriber reading-time share; Principle 7 wording; purchase-then-free disclosure; chargeback tolerance; membership cut (10%); and platform portability. Platform choice resolved in v3.3.

**v3 (2026-10-12):** ad share 70/30 everywhere (§4, §14); cosmetics can be bought with Wisps or Embers, with nullable `price_embers` and a `cosmetic_purchase` ledger entry for Ember buys (§6.8); Wisps rules reconciled with the repo (daily cap, earn rates, sinks, five-tier rarity, peer transfers, no Wisp bounties), and the Wisps reconciliation is **resolved**; §6.3 changed to "below" the minimum; fees are now user-paid on top of the listed price and the margin guard is replaced by a fee guard (Principle 9, §3, §4, §5, §11, §13); minimums kept and marked as lowerable; Ember payout rule and ledger postings added (§6.7); "what Embers can buy" resolved; stale open item (30% subscription share) removed; new open items for repo fee-matrix conflicts, the Ember/Wisp price ratio, author share on Ember cosmetics, and rarity migration.

**v3.1 (2026-10-12):** tips 10%, cash-out 10% and $20 minimum payout adopted, with the repo values (80/20, 5%, 2,500 Embers) marked as needing code changes; peer-gift fee left open; Ember price rule (Ember-only items hand-priced, Wisp-earnable items derived from `cosmetics.embers_per_wisp_ratio`) with CHECK and service rule; 70% author share on Ember sales of author-tied cosmetics (`cosmetics.author_tied_ember_share_pct`); rarity migration subsection; Ember refund window (14 days, flagged), checkout disclosure, chargeback mitigation, reserve absorbs post-spend chargebacks with Ember spending frozen; tests updated; resolved open items removed.

**v3.2 (2026-10-12):** weekly payouts (§7, `payout_run`); peer Ember gift fee 5% (`ember.peer_gift_fee_pct`); owners keep a rarity snapshot through the migration; minimums kept; 14-day Ember refund window confirmed; `cosmetics.embers_per_wisp_ratio` = 0.1 (10 Wisps = 1 Ember); these items moved from open to decided.

**v3.3 (2026-10-12):** platform decided (custom WordPress plugin, Option B; Option A kept as a future extraction path); Stripe Connect Express + Stripe Tax; AdSense with per-surface units/channels (`chapter_top`, `chapter_mid`, `browse_native`, `home_native`), Ad Manager later, Mediavine and Raptive deferred; launch is USD only with US payouts (W-9/1099 via Stripe); Stack header and build-order step 0 updated; no open decisions remain.

**v3.4 (2026-12-15):** eliminated double-cut on Ember cash-out (`currency_exchange.fee_pct = 0`) and switched to free monthly payouts at $50+ with optional early withdrawal ($20–$49.99) carrying a flat $2.50 Stripe pass-through fee; decoupled site-wide Reader Premium from author early-access chapters and added a monthly Ember stipend; promoted Author Memberships to Phase 1; replaced `chapter_mid` with `chapter_bottom` (zero mid-text ads); added optional author "absorb processing fee" toggle on memberships/chapters/books and routed sub-$5 micro-spends through Embers; expanded launch payouts to all Stripe Connect Express countries (USD billing); added Completed-Arc / Book Downloads (DRM-free EPUB/PDF, 90% author / 10% platform) to Phase 2.
