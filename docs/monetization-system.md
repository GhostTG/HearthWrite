# Hearthwrite Monetization System

The [Monetization Architecture Spec](monetization/MONETIZATION-SPEC.md) supersedes this doc for fees and the ledger; this doc's Wisps rules still take precedence.

# Core Philosophy

Hearthwrite’s monetization system is designed around five primary goals:

1. Sustainable platform revenue
2. Strong creator monetization
3. Reader immersion preservation
4. Fair discovery opportunities
5. Long-term ecosystem health

The platform is NOT designed around maximum short-term monetization extraction.

Instead, Hearthwrite prioritizes:
- retention
- ecosystem trust
- creator success
- immersive reading
- sustainable growth

Monetization should feel integrated into the platform ecosystem rather than hostile to the user experience.

---

# Monetization Philosophy

Hearthwrite aims to create a multi-layered ecosystem economy consisting of:

- reader economy
- creator economy
- promotion economy
- engagement economy
- discovery economy

The goal is alignment:
- readers benefit from engagement
- creators benefit from retention and quality
- the platform benefits from ecosystem growth

The platform should avoid:
- predatory monetization
- immersion-breaking advertising
- exploitative paywalls
- aggressive content locking
- excessive discovery manipulation

---

# Revenue Sources

**Shipped / scaffolded today:** Embers purchases (hard — 4 single-row `/wallet/` packs priced at `.99`: Spark `500` Embers / `$4.99`, Kindling `1,000` Embers / `$9.99`, Hearthfire `2,500` Embers / `$24.99`, Bonfire `5,000` Embers / `$49.99`), Wisps earn/spend (soft overlays + cosmetics), Studio ad marketplace v1, Premium hub shell (`/premium/` currently veiled under a blurred `Coming soon` overlay until launch enablement), Jobs Board escrow fees, tips/ledger primitives — see Locked contract below.

**Still expanding (not fully live):** Stripe-live Premium checkout, paid chapters (`hw_paid_chapters_enabled` default false), artist marketplace revival, broader internal promotions.

No single monetization source should dominate the platform experience.

---

# Locked contract (engineering SoT)

Product decisions for the dual-currency economy and revenue streams. Philosophy above still applies; this section wins on naming, fees, and spend gates.

## Currencies

| Currency | Kind | Ledger | How acquired | May spend on |
|----------|------|--------|--------------|--------------|
| **Embers** | Hard | `account_type=embers`, `currency=EMB` | Real-money purchase / verified payment webhooks only | Ad marketplace, artist marketplace, tips, Jobs Board cash stakes/payouts, any cash-backed feature |
| **Wisps** | Soft | `account_type=wisps`, `currency=WSP` | Progression / engagement earn | Visibility **overlay** boosts only (never organic discovery scores); cosmetics (seller opt-in or platform catalog) |

**Migration:** Pre-dual-wallet earned balances (`embers`/`EMB`, legacy `hearthcoin`/`HCN`) are soft-earned history → counted as **Wisps**. New Embers credits are hard only.

**Identity firewall:** Neither currency may buy Commons Trust, dual-track XP/tiers, badges, Arena votes/placement, review stars/helpfulness, or organic Rankings / discovery scores.

**One exception: streak freezes** (D2/D6, 2026-12-01). Wisps **or** Embers may buy a streak freeze, the only paid progression touchpoint. Rules: bank max 2 (earned + bought), 2 purchases per month shared across currencies, escalating price 100/200 Wisps or 50/100 Embers (decided 2026-12-01; approved exception to the Wisps÷10 ratio). A freeze only bridges one missed day and never adds a streak day, XP, badge or tier. Spend reason `streak_freeze_purchase`. Full rules: [`gamification.md`](gamification.md) §4.4. Guarded in CI by DriftCheck `gam_paid_touchpoint`.

**Cosmetic purchases:** Catalog prices only (`hw_cosmetics_purchase`). If the ledger debit succeeds and inventory insert fails, `hw_cosmetics_refund_spend()` credits the same currency (`reason` `cosmetic_refund`) so the spend cannot vanish. Paid chapters and live Stripe keys are out of scope for this path — Embers stay pack-funded.

## Fee matrix (platform share — locked v3.4)

| Stream | Creator / provider | Platform | Currency / notes |
|--------|-------------------|----------|------------------|
| Chapter-page ad revenue share (`chapter_top` + `chapter_bottom`) | 70% | 30% | Net ad revenue (zero mid-text ads) |
| Author memberships (Phase 1) | 90% | 10% | Card or Embers; buyer pays Stripe fee by default (optional author "absorb fee" toggle) |
| Tips (reader → author) | 90% | 10% | Card or Embers (`hw_monetization_fee_bps_tips` = `1000`) |
| Advance / early-access chapters | 80% | 20% | Card or Embers; optional author "absorb fee" toggle |
| Completed-arc / book downloads (Phase 2) | 90% | 10% | DRM-free EPUB/PDF; optional author "absorb fee" toggle |
| Author-tied cosmetics (Ember sales) | 70% | 30% | Embers only |
| Artist marketplace — sales | 80% | 20% | Embers only (**archived**) |
| Jobs Board payout | 85% | 15% | Embers only |
| Creator Stripe cash-out (`ember_payable`) | 100% | **0%** | Free monthly payout at $50+ (`5,000` Embers); early $20–$49.99 (`2,000` Embers) withdrawal pays flat $2.50 Stripe pass-through fee (`hw_monetization_fee_bps_payout` = `0`) |
| Peer Ember gifts | 95% | 5% | Embers only |

Helpers: `hw_monetization_fee_bps_*` filters in `HearthWriteMonetizationFees.php`. Payout policy (v3.4): free automatic monthly payout at **\$50+** (`5,000` Embers); early/on-demand withdrawal from **\$20–\$49.99** (`2,000` Embers) carries a flat **\$2.50** Stripe pass-through fee across all Stripe Connect Express supported countries (USD billing).

## Revenue streams (inventory)

| Stream | Notes |
|--------|--------|
| **Ad marketplace** | **Shipped v1.** Studio → Promotions plus story-page **Boost**. Tiered pricing (Bronze/Silver/Gold). Inventory: homepage featured, genre rail, search boost, native in-feed card. 30% of each rotation reserved organic. Sponsor pools + author self-bids. Billed on unique daily impressions. |
| **Tips** | Card (Stripe Elements) or Embers; 90/10 via ledger |
| **Jobs Board** | Product name for the peer labor marketplace (internal tables/AJAX may still use `hw_calling_*`). See [`quest-board-system.md`](quest-board-system.md). Escrow at post; 15% platform cut at payout. |
| **Artist marketplace** | **Archived.** Tables remain; no Studio/public storefront until reconsidered. |
| **Premium** | Two products: `reader_premium` and `author_premium` (`hw_subscriptions.plan_slug`). Perks JSON — must never affect organic ranking |
| **External ads** | Immersion-preserving placements; Premium removes most/all third-party ads; internal promos may remain |

## Explicitly deferred (do not build in v1)

- Artist marketplace storefront (unique/edition listings) — **archived**; tables remain, no public/Studio UX until reconsidered
- Full production services marketplace (editing/narration portfolios + milestone escrow)
- Ongoing royalty / revenue-share payment models
- Engagement tasks on Jobs Board (comments, votes, follows) — permanently excluded

## Digital Currency System

Hearthwrite runs a **two-currency** wallet on the shared append-only ledger (`hw_ledger_entries`).

Logged-in **global nav** shows both balances in one chip: flame icon = Embers, ascending soft motes (`wisp` icon) = Wisps — linking to Profile → Progress.

Peer **Wisp and Ember transfers** live on the Wallet (Progress still exposes a compact Wisp send). Look up a username, confirm identity (avatar + meta), accept a finality ToS, then send. Embers are listed first (warm/red); Wisps second (cool/blue). Wisps transfer 1:1 on the soft ledger. Embers take a platform peer-gift fee (default 5%) so cash-backed gifts stay solvent before cash-out. Transfers cannot be reversed by support. Blocked relationships cannot transfer. **Recent activity** (counterpart labels like “Sent Embers to Ada”, “Received Wisps from Kai”) is Wallet-only — not on Profile → Progress.


### Embers (hard)

Purchased with real money. Required for cash-backed marketplaces and tips so author/artist payouts stay collateralized.

### Wisps (soft)

Earned from **milestones**, not from raw activity volume. Restricted so soft currency cannot fund cash-backed marketplaces. The exact table is in [`gamification.md`](gamification.md) §2.4 (decided D5, 2026-12-01):

- first qualified read or writing goal of the day (replaces the daily visit grant)
- all daily goals done / all weekly goals done
- badge tier unlocks (Bronze → Ember)
- Weekly Prompt placements
- official Jobs Board completions (`hw_wisps_grant`, reason `calling_complete`), capped per week

**Removed:** the +1–3 Wisps drip on every XP grant. **Gates:** earning needs an account ≥ 72 h old with a verified email. Peer sends need an account ≥ 14 days old, with daily send/receive caps, and Wisps earned in the last 72 h can't be sent.

---

# Reader & Author Monetization — Locked Commercial Plan (2026-12-24)

## Premium Subscriptions (Two Products)

| Plan slug | Price | Included Perks (Locked v1 Commercial Blueprint) |
|-----------|-------|-------------------------------------------------|
| `reader_premium` | **`$4.99 / mo`** (`$49.99 / yr`, 2 months free) | Zero **external / third-party ads** sitewide (internal promos/boosted stories remain in discovery grids); **200 Embers/month stipend** (`$2.00` real creator-support value spendable on tips, advance chapters, or cosmetics); **10% off Cosmetics Shop** (Ember prices); offline / EPUB chapter reading; **1 free Streak Freeze/month** (respects 2-bank cap); 1 exclusive seasonal subscriber cosmetic/quarter; extended reading stats & unlimited custom shelves. **Decoupled from author early-access chapters.** |
| `author_premium` | **`$9.99 / mo`** (`$99.99 / yr`, 2 months free) | **Includes all `reader_premium` perks**; **All Atlas Map Expansion Packs unlocked** (Sci-Fi, Modern, Historical, Post-Apoc, Dungeon/Cave + 4K print-ready exports); **300 Embers/month Studio Credit** (`$3.00` value for Studio ad boosts, Jobs Board, or tips); Story Manager Pro Exports (typeset EPUB/PDF/DOCX with embedded Atlas maps & ornaments); deep audience drop-off & retention analytics; **lower Jobs Board platform fee (`10%` vs `15%`)**; **10% off Studio Ad Marketplace bids** (still obeys `30%` organic reserve); 1 **Author-Tied Story Cosmetic Slot** (`70/30` split). |

**Hard rule:** subscription perks must never change organic ranking or discovery placement.

## Atlas Map Expansion Packs (Hybrid Buy-Once OR Author Premium)

Free authors retain the complete core Story Manager Atlas (Regional World, Fantasy City, Fantasy Wilds, Core Interiors, Main-Sequence Solar System, and Terran Planetary Globe). Specialized genre expansions & print tooling are monetized without degrading free users:
- **Genre Tileset Packs (`500 EMB` / `$4.99` each, or `1,500 EMB` All-Genre Bundle):** *Sci-Fi & Starport*, *Modern / Contemporary*, *Historical / Victorian*, *Post-Apocalyptic Wasteland*, and *Dungeon & Cavern*.
- **Cartographer's Print & Lore Pack (`400 EMB`):** 4K high-DPI exports, parchment/blueprint export frames, and interactive map embeds inside reader chapters.
- **Included with `author_premium`:** All map packs remain unlocked while subscribed, creating a clear upgrade anchor from individual `$4.99` packs to `$9.99/mo`.

## Cosmetic Rarity & Dual-Currency Economy (Locked 2026-12-24)

- **`common` — Always Free (`0 Wisps`, `0 Embers`):** Starter frames and baseline unlocks are always free for every account.
- **`uncommon` & `rare` — Earnable in Wisps (`450–1,400 Wisps`):** All non-flagship items and current v3 archetype modular cosmetics are purchasable with **Wisps** at a deliberate long-term grind (`~1.5–6 weeks` of steady free activity per item) so free users can earn them over time without trivializing paid packs.
- **`epic` — High Wisp Grind OR Embers:** Reserved for future high-craft animated kits (`2,500–3,500 Wisps` or Embers).
- **`legendary` (Highest Rarities) — Embers-Only or Exclusive Grant:** Reserved for flagship Grand Collection Bundles (`1,200–1,800 EMB`), Author-Tied Story Flair (`200–350 EMB`, `70/30`), and Founder/Event exclusives (e.g., `first-hearth`).

## Affiliate Marketing & Self-Serve Referral Program (Shipped 2026-12-26)

Implemented in [`HearthWriteAffiliates.php`](../wp-content/themes/kadence-child/PHP/monetization/HearthWriteAffiliates.php) (schema migration `0014-affiliates.php`, tables `hw_affiliate_links` and `hw_affiliate_commissions`) and surfaced on `/affiliates/` via [`HearthWritePartnerPages.php`](../wp-content/themes/kadence-child/PHP/content/HearthWritePartnerPages.php):

- **Instant Self-Serve Access:** Any logged-in HearthWrite member can generate a permanent `?ref=<code>` link immediately from `/affiliates/#affiliate-hub` (optional custom handle `[a-z0-9_-]{3,24}` with reserved-word protection, optional platform & channel URL, live deep-link targets for Homepage / Founding Authors / Explore / Premium).
- **Locked Commission Rules:**
  - **Reader Premium (`reader_premium`, 12-month / 365-day window from signup attribution):** `20%` (`2000` bps) Standard tier, auto-upgrading to `25%` (`2500` bps) Partner tier at `25+` non-voided distinct conversions (`HW_AFF_PARTNER_THRESHOLD = 25`).
  - **Author Premium (`author_premium`, 12-month / 365-day window):** `25%` (`2500` bps) Standard tier, auto-upgrading to `30%` (`3000` bps) Partner tier at `25+` conversions.
  - **First Ember Pack Bonus (`ember_pack`):** One-time `+10%` (`1000` bps) on a referred member's first Ember pack purchase only.
- **Attribution, Fraud Defenses & Hold:** First-touch 30-day HMAC-SHA256-signed `hw_aff_ref` cookie (`HttpOnly`, `SameSite=Lax`, tamper-rejected, IP-hashed 1-hour click dedupe, self-clicks ignored); permanent signup attribution meta (`_hw_referred_by`, `_hw_referred_link_id`, `_hw_referred_code`, `_hw_referred_at`) with strict self-referral blocking on both `user_id` and normalized email; idempotent commission rows via `UNIQUE(provider_event_id)` across Stripe Checkout, Stripe Elements, and webhooks; 30-day hold (`pending` → `payable` after `available_at`); automatic voiding on refunds/chargebacks.
- **Stripe Connect Payouts & Admin:** Affiliates withdraw mature `payable` balances at `$50+` (`HW_AFF_PAYOUT_MIN_CENTS = 5000`) through Stripe Connect Express (`hw_affiliate_connect_stripe`, `hw_affiliate_request_payout`) with concurrency lock guards. Operators manage affiliates, Partner tier overrides, and suspend/reactivate kill-switches in WP Admin (`hw-affiliates`).
- **Unit Economics Headroom:** Blended net margins (`~65%` Reader Premium, `~84%` Author Premium) cleanly absorb affiliate payouts while keeping Embers collateralized.

## Partner & Marketing Pages (Shipped 2026-12-25, Upgraded 2026-12-26)

Implemented in `wp-content/themes/kadence-child/PHP/content/HearthWritePartnerPages.php` (paired with `CSS/HearthWritePartnerPages.css` / `.min.css` and `JS/HearthWritePartnerPages.js` / `.min.js`), linked from the global `More` menu and Clay footer, and registered in `infra/baselines/route-manifest.json`:

- **Founding Authors (`/founding-authors/`, `[hearthwrite_founding_authors]`):** Live animated showcase of the 8-piece First Hearth Legendary Grand Bundle (`assets/cosmetics/backdrops/first-hearth.webp` + `frames/first-hearth.webp`), consolidated 4-pillar author value proposition (**Day 1** Guaranteed Launch Discovery / guaranteed launch impressions & featured launch placement, **90/10** Unified Creator Monetization covering 90% direct support / 80% advance chapters / 70% top-bottom chapter ads & flair / 0% monthly payout fee at $50+, **100%** Non-Exclusive Rights & Anti-Scraper Defense, and **$0** All-in-One Studio, Atlas & Certified Import), a Clay comparison table (`How HearthWrite Compares`), 4 non-redundant First 100 qualification guidelines (`5,000+` words or `3+` published chapters, original human-crafted authorship with 100% non-exclusive rights, good standing & guaranteed launch placement), and direct `Start Publishing` CTA (`/studio/` or `/register/?redirect_to=/studio/`).
- **Affiliates & Creator Kit (`/affiliates/`, `[hearthwrite_affiliates]`):** Locked commission structure + interactive 12-month recurring earnings estimator, playable `1920×1080` 30fps `1:50` (`109.5s`) silent H.264 `bt709` master site-tour B-roll MP4 (`assets/marketing/hearthwrite-broll-master-1080p.mp4`) with interactive chapter-jump timecode buttons synced to playback, downloadable full creator kit ZIP (`assets/marketing/hearthwrite-affiliate-kit.zip` containing `13` pre-cut 1080p feature clips covering the full platform, `12` lossless 1080p PNG stills, `3` dark/light/flame vector SVG logos, `CLIP-INDEX.txt`, and `TALKING-POINTS.txt`), 6 one-click copyable talking-point cards synced verbatim with `TALKING-POINTS.txt`, and the instant self-serve **`#affiliate-hub`** link generator & live referral dashboard (replacing the retired manual `hw_affiliate_apply` application form and `hw_affiliate_app` CPT).

Premium should feel cleaner and more immersive — not mandatory for basic enjoyment.

---

# Engagement Reward Philosophy

Hearthwrite aims to reward healthy ecosystem participation.

Goals:
- improve retention
- encourage exploration
- reward quality engagement
- incentivize community participation

Potential reward triggers:
- reading milestones
- completion milestones
- streak systems
- review systems
- event participation
- discovery participation

The system should reward genuine engagement — not low-quality farming. Soft grants credit **Wisps**, never Embers.

---

# Anti-Abuse Philosophy

The ecosystem must resist:
- currency farming
- botting
- fake engagement
- artificial review inflation
- manipulation of visibility systems

Potential anti-abuse systems:
- cooldowns
- engagement quality weighting
- behavioral analysis
- diminishing returns
- account trust systems
- milestone verification
- anomaly detection
- centralized fraud-signal table (planned)

The platform should prioritize ecosystem integrity over raw engagement metrics.

---

# Creator Monetization

## Direct creator support

- Tips (Card or Embers, 90/10)
- External support URL scaffold (shipped)
- Paid chapters (gated off until purchase path exists)
- Premium author tooling

## Creator discovery monetization

Optional Embers spend into the ad marketplace and capped overlay boosts. Visibility must not fully override organic discovery (30% organic reserve on paid rotations).

Wisps may fund **overlay-only** visibility boosts and cosmetics — never organic score meta.

---

# Discovery Fairness Philosophy

Hearthwrite does NOT aim to guarantee success.

Instead, the platform aims to guarantee:
- fair opportunity
- meaningful visibility chances
- transparent discovery principles
- reduced algorithmic burial

Potential systems:
- rotational exposure pools
- hidden gems sections
- rising stories systems
- new creator visibility windows
- transparency indicators

The platform should avoid:
- winner-take-all visibility
- permanent burial of smaller creators
- fully pay-to-win discovery

---

# External Advertising Philosophy

Hearthwrite allows external advertising, but external ads must never destroy immersion, readability, or thematic consistency.

Advertisements should feel integrated into the ecosystem rather than visually hostile to the reading experience.

Core principles:
- preserve immersion
- preserve visual cohesion
- avoid aggressive interruption
- maintain cinematic presentation
- prioritize long-term retention over short-term ad density

---

# Ad Experience Standards

External ads should:
- visually match Hearthwrite’s ember/parchment aesthetic
- exist within themed containers
- use cohesive spacing and framing
- avoid harsh visual contrast
- avoid excessive brightness
- avoid disruptive animation
- avoid audio autoplay
- avoid fullscreen interruptions

Ads should feel like:
- sponsored discovery cards
- in-world recommendation panels
- curated placements
- ecosystem-native content blocks

NOT:
- generic banner spam
- flashing display ads
- bright white ad boxes
- low-quality clickbait containers

---

# Ad Placement Philosophy

Ads should be placed in low-disruption zones.

Preferred locations:
- between homepage content sections
- discovery feeds
- collection pages
- dashboard side panels
- optional feed insertions
- chapter transition areas
- post-chapter recommendation spaces

Avoid:
- mid-paragraph reading interruptions
- intrusive popups
- forced autoplay video
- blocking reading flow

The reading experience is the platform’s most valuable asset.

---

# Internal vs External Advertising

## Internal promotions

Internal promotions are part of the Hearthwrite ecosystem (promoted stories, featured creators, discovery boosts, seasonal collections). Embers-funded marketplace placements and Wisps overlay boosts live here.

## External advertising

External ads should be visually integrated into Hearthwrite’s UI system (themed containers, cinematic framing, controlled spacing).

**Shipped placement (immersive PromoCards only):**

| Allowed | Disallowed |
|---------|------------|
| Explore results grid (`PromoCard` via `insertPromoSlots`) | Chapter reader body / mid-paragraph |
| Collections shelf rails (first shelf mix) | Homepage **hero**, story page chrome |
| Home → New this week (Sponsored tile at slot 6 via `insertPromoSlots` + `hw_discovery_grid_promos('home')`; external units include `surfaces: ['home']`) | Empty/consent-denied frames; house ads pretending to be stories |
| | Sidebar / skyscraper / interstitial banners |

Config: `hw_external_ad_units()` / option `hw_external_ad_units` / filter same name ([`HearthWriteExternalAds.php`](../wp-content/themes/kadence-child/PHP/HearthWriteExternalAds.php)). Reader Premium suppresses `variant: external` via `hw_external_ads_suppressed_for_user()`.

---

# Subscription and Ads Relationship

Premium subscriptions remove **all external / third-party ads** (zero external chapter-page or discovery-grid ads).

**Internal discovery promotions and boosted stories remain in their places** for Reader Premium users because they are ecosystem-native discovery features rather than immersion-breaking third-party advertisements.

# Map Skins & Atlas Asset Packs (Planned Cosmetics)

Within the cosmetics catalog (Wisps or Embers, fixed visible prices, zero pay-to-win), users will be able to purchase thematic **Map Skins & Atlas Asset Packs** (e.g., *Sci-Fi / Future*, *High Fantasy*, custom terrain textures, pins/markers, compass roses, and border ornaments) to further customize their Story Manager Atlas maps. Core Atlas functionality stays free; packs are strictly visual worldbuilding customization.

---

# Long-Term Ecosystem Goals

Hearthwrite’s monetization systems should ultimately reinforce:
- creator retention
- reader retention
- ecosystem trust
- discovery fairness
- immersive presentation
- sustainable platform growth

Long-term success depends more on retention and ecosystem quality than aggressive short-term extraction.

---

## Shipped scaffold

| Item | Detail |
|------|--------|
| Support URL | Meta `hw_support_url` — external link only ([`HearthWriteMonetizationScaffold.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMonetizationScaffold.php)) |
| Ledger | [`HearthWriteMonetizationLedger.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMonetizationLedger.php) — `hw_ledger_entries`, subscriptions, entitlements |
| Fees | [`HearthWriteMonetizationFees.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMonetizationFees.php) |
| Wisps (soft) | [`HearthWriteWisps.php`](../wp-content/themes/kadence-child/PHP/HearthWriteWisps.php) — progression earn |
| Embers (hard) | [`HearthWriteEmbers.php`](../wp-content/themes/kadence-child/PHP/HearthWriteEmbers.php) — purchase / hard spends |
| Dual Premium | `hw_subscription_plans()` — `reader_premium` / `author_premium`; `hw_user_has_reader_premium` / `hw_user_has_author_premium` |
| Jobs escrow | [`HearthWriteHearthCoin.php`](../wp-content/themes/kadence-child/PHP/HearthWriteHearthCoin.php) + `hw_hearthcoin_escrows` (15% cut at payout) |
| Marketplace schema | [`HearthWriteMarketplace.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMarketplace.php) — ads / artist / archived thin cosmetics catalog / fraud tables |
| Profile cosmetics inventory | [`HearthWriteCosmetics.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCosmetics.php) + Earn/Ajax/Render — `/cosmetics/` shop + inventory; Wisps (`site_currency`) / Embers (`real_money`); earn rules. The hub uses the shared clay tokens and the compact `m2-bal` balance pill. Theme-pack cards preview the pack's catalog swatch (`hw_cosmetic_packs_catalog()` colours as three solid bars, `--hw-cp-a/b/c`), not an avatar image. The Equipped tray lists `hw_cosmetics_equipped_map()` only. | The Owned pill is absolutely positioned on the pack card (`article.m2c-pk` is `position: relative`). Identity firewall: never Trust/XP/reviews/discovery. |
| Profile cosmetic packs | [`HearthWriteCosmeticPacks.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCosmeticPacks.php) — desk/editorial starter packs + **First Flame** early-supporter exclusive; equip from `/cosmetics/` Inventory or Customize Hearth → Look; grant with `hw_cosmetic_pack_grant_early_supporter()` / meta `hw_early_supporter`; assets under `assets/profile/cosmetics/`. Equipped pack is the look unit (frame + username + badge + profile atmosphere) and is shown on comments, reviews, community posts, and social. |
| Webhooks | [`HearthWritePaymentWebhooks.php`](../wp-content/themes/kadence-child/PHP/HearthWritePaymentWebhooks.php) |
| Stripe Checkout / Connect | [`HearthWriteStripeCheckout.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStripeCheckout.php) — packs, Premium, portal, Connect payouts, `hw_payment_webhook_event_stripe` fulfillment |
| Self-serve Affiliates | [`HearthWriteAffiliates.php`](../wp-content/themes/kadence-child/PHP/monetization/HearthWriteAffiliates.php) + [`HearthWritePartnerPages.php`](../wp-content/themes/kadence-child/PHP/content/HearthWritePartnerPages.php) — `hw_affiliate_links` & `hw_affiliate_commissions` (`0014-affiliates.php`), HMAC-signed `?ref=` cookie (`hw_aff_ref`), signup attribution, Stripe Checkout/Elements/webhook commission hooks, 30-day hold, auto-Partner graduation (`25+` conversions), `$50+` Stripe Connect payouts, WP Admin (`hw-affiliates`), and `/affiliates/#affiliate-hub` dashboard |
| On-site checkout (Payment Element) | [`HearthWriteStripeElements.php`](../wp-content/themes/kadence-child/PHP/monetization/HearthWriteStripeElements.php) + [`JS/HearthWriteCheckout.js`](../wp-content/themes/kadence-child/JS/HearthWriteCheckout.js) + [`CSS/HearthWriteCheckout.css`](../wp-content/themes/kadence-child/CSS/HearthWriteCheckout.css). Wallet **Purchase** and Premium **Subscribe** open a Clay window on the same page (no redirect to stripe.com). The browser validates the Payment Element, then `hw_checkout_create` re-prices server-side and creates a PaymentIntent (Ember pack: listed price + buyer fee) or an incomplete Subscription (Premium; Price found or created by lookup key `hw_{plan}_monthly_{cents}`). Stripe.js confirms in the window; `hw_checkout_confirm` re-reads the object from Stripe, checks `metadata.user_id`, and fulfills. Webhooks `payment_intent.succeeded` and `invoice.paid` fulfill the same objects as a backstop with the same ledger keys (`stripe:pi:{id}`, `stripe:stipend:{invoice}`), so nothing credits twice. Ember buyers tick the refund terms; Premium buyers tick the monthly-renewal terms (both stored in metadata). Payment methods come from Stripe Dashboard settings. Card fields are themed from Clay tokens resolved in JS. |
| Wallet hub | `/wallet/` — [`HearthWriteWallet.php`](../wp-content/themes/kadence-child/PHP/HearthWriteWallet.php) (balances, buy Embers, ledger, Wisps **and** Embers send); the page uses the shared clay tokens and keeps all sections visible with in-page navigation. Balances include a third tray, **Held in escrow**, from `hw_embers_wallet_summary()`. `escrow_held` / `escrow_jobs` are hard Embers still on open peer-job stakes (`hw_hearthcoin_escrows` rows whose ledger hold is `EMB` / `embers`). `escrow_wisps_held` / `escrow_wisps_jobs` are the same rows whose hold is `WSP` / `wisps`. Listing fees and holds with no matching ledger row are excluded. The tray always shows the Embers figure (`0` when none). The Wisps figure is omitted entirely when held Wisps are `0`. The job caption counts both currencies. The send heading is **Send to a member**. The buy button label is **Purchase** whenever checkout is available, including `HW_EMBERS_TEST_CHECKOUT`. The page does not say "Purchase (test)" and does not print the local-test or missing-Stripe-key hints. Test checkout still credits the ledger with no card charge. |
| Premium hub | `/premium/` — [`HearthWritePremium.php`](../wp-content/themes/kadence-child/PHP/HearthWritePremium.php) (marketing + subscribe; shared clay tokens; main nav unchanged) |
| Studio Monetization | Studio → Monetization — [`HearthWriteAuthorDashboardMonetization.php`](../wp-content/themes/kadence-child/PHP/HearthWriteAuthorDashboardMonetization.php) and [`HearthWriteAuthorDashboardMonetizationRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteAuthorDashboardMonetizationRender.php) (in-page tabs: overview KPIs, earnings breakdown + monthly chart, Stripe Connect payouts + history, tips, paid-chapters gate, **live ad campaigns**). Campaign engine: [`HearthWriteAdCampaigns.php`](../wp-content/themes/kadence-child/PHP/HearthWriteAdCampaigns.php). |
| Immersive ads | [`HearthWriteExternalAds.php`](../wp-content/themes/kadence-child/PHP/HearthWriteExternalAds.php) — Explore + Collections PromoCards |

**Nav:** Main nav **Shop** → `/cosmetics/`, **More → Premium** → `/premium/`. Profile dropdown + Embers chip → `/wallet/`. Creator payouts → **Studio → Monetization** (not Wallet).

**Stripe secrets (wp-config / env — never options):** `HW_STRIPE_PUBLISHABLE_KEY`, `HW_STRIPE_SECRET_KEY`, `HW_STRIPE_WEBHOOK_SECRET`. Price maps: options `hw_stripe_subscription_price_ids`, `hw_stripe_ember_price_ids` / `hw_ember_packs`. Local QA without keys: `HW_EMBERS_TEST_CHECKOUT` (instant ledger credit; disabled automatically when Stripe keys are present).

**Reconcile before live keys:** `php infra/bin/hw-ledger-reconcile.php` → `infra/reports/ledger-reconcile.json`.

**Paid chapters:** Off until `hw_paid_chapters_enabled` is true (default **false**).

| May consume Embers (hard) | May consume Wisps (soft) | Must never be purchasable |
|---------------------------|--------------------------|---------------------------|
| Streak freezes (only paid progression item; limits in gamification.md §4.4) | Streak freezes (same shared limits) | Badges / streak days |
| Jobs Board stakes / tips / listing fees | Overlay visibility boosts | Commons Trust |
| Ad marketplace bids / community hearth pools | Platform cosmetics shop (Wisps) | Dual-track XP / tiers |
| Cosmetics shop (Embers / `real_money` price) | | Arena votes / placement |
| *(Artist marketplace archived)* | | Review stars / organic Rankings |
| Author tip checkout | | |

**Jobs Board:** Peer labor marketplace — product name **Jobs Board** (legacy synonym: Callings). Spec in [`quest-board-system.md`](quest-board-system.md). Job-attributed engagement is quarantined from organic discovery.

**Audit tools (dev):** `tools/hw-snapshot-progression-state.php`, `tools/hw-audit-trust-scores.php`.

---

## Money-path invariants

Four rules the ledger enforces in code. Soft (Wisps) and hard (Embers) both use the same primitives; spend gates differ by currency.

### 1. Every write carries an idempotency key

`hw_ledger_write()` refuses a row with an empty key. `hw_ledger_entries` has a `UNIQUE` index on the column.

Build keys with `hw_ledger_key($parts)`, anchored on something that only moves forward:

| Path | Anchor | Why |
|------|--------|-----|
| Wisps milestone grant | `{source}:{source_ref}` (badge `family_tier`, `goals_{period_key}`, `place_{prompt}`) | One grant per milestone |
| Gift / tip | pre-spend balance | Racing submits collide |
| Webhook credits | provider event id | Provider dedupe handle |

### 2. Spending is one statement

`hw_ledger_debit()` inserts the debit with `SELECT ... WHERE balance >= amount` against a derived table. Balance helpers clamp at zero for display; `hw_ledger_raw_balance()` is for audits only.

### 3. Webhooks are verified and replay-proof

[`HearthWritePaymentWebhooks.php`](../wp-content/themes/kadence-child/PHP/HearthWritePaymentWebhooks.php) — `POST /wp-json/hearthwrite/v1/payments/webhook/<provider>`. Fail closed without secrets; Stripe HMAC + `hw_payment_events` UNIQUE `(provider, event_id)`. Successful hard-currency purchases credit **Embers** only.

### 4. The paid gate withholds content, not just permission

`hw_chapter_reader_payload_for_id()` strips `chapter_html` when `can_read` is false. Locked by `tests/integration/ChapterGateTest.php`.

### Reconciliation

`php infra/bin/hw-ledger-reconcile.php` checks negative balances, empty/duplicate keys, escrow/ledger parity, dual-currency posture, gate readiness, and webhooks → `infra/reports/ledger-reconcile.json`. Run before any monetization release.

## Wave 2–4 Monetization & Marketing CDN Notes (Dec 2026)

- **Completed-Arc Downloads (90% author share):** Managed in Studio Monetization; generates DRM-free bundles after Stripe settlement.
- **Author-Tied Cosmetics (70% author share):** Authors mint story-linked cosmetics; revenue splits 70/30 automatically via the payout ledger.
- **Premium Perk Parity & Founding 100:** Reader ($4.99/mo) and Author ($9.99/mo) tiers enforce perks in PHP/REST; Founding 100 seat counter and admin 1-click grant track the first 100 qualifying creators.
- **Affiliate Marketing Kit CDN:** `hw_marketing_cdn_base_url()` in `HearthWritePartnerPagesAffiliatesView.php` serves the 94 MB B-roll/ZIP kit from `HW_MARKETING_CDN_BASE_URL` (R2/Spaces) when configured, falling back to local `assets/marketing/`.
