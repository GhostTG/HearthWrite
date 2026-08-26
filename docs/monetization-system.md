# Hearthwrite Monetization System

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

Planned platform revenue sources include:

- premium subscriptions
- external advertisements
- internal promotions
- digital currency purchases
- paid chapter systems
- creator promotion tools
- premium creator tooling
- optional marketplace fees

No single monetization source should dominate the platform experience.

---

# Reader Monetization

# Premium Subscription

Premium subscriptions are intended to enhance immersion and quality-of-life rather than simply remove annoyances.

Potential premium benefits:
- ad-free external experience
- enhanced reading customization
- profile cosmetics
- expanded library tools
- enhanced reading tools
- advanced organization features
- premium UI themes
- early-access capabilities
- enhanced analytics/history features

Premium should feel:
- cleaner
- more immersive
- more refined

NOT:
- mandatory
- exploitative
- required for basic enjoyment

---

# Digital Currency System

Hearthwrite plans to implement an internal digital currency ecosystem.

Primary purposes:
- unlock premium content
- support creators
- participate in events
- internal promotions
- ecosystem rewards
- optional purchases

---

# Two-Currency Philosophy

The system may distinguish between:

## Premium Currency
Purchased directly with real money.

Used for:
- direct creator support
- premium unlocks
- promotions
- marketplace systems

---

## Earned Currency
Acquired through ecosystem participation.

Potential earn sources:
- reading
- completing stories
- reviews
- events
- engagement streaks
- community participation

Earned currency may contain restrictions to:
- prevent abuse
- prevent extraction farming
- preserve ecosystem sustainability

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

The system should reward:
- genuine engagement
- retention
- quality participation

NOT:
- low-quality farming behavior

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

The platform should prioritize ecosystem integrity over raw engagement metrics.

---

# Creator Monetization

# Direct Creator Support

Potential systems:
- tips/donations
- paid chapters
- supporter tiers
- subscriptions
- premium content
- event participation

The goal is to allow creators to monetize without requiring predatory practices.

---

# Creator Discovery Monetization

Creators may optionally invest into visibility systems.

Potential systems:
- promoted placements
- featured story campaigns
- event boosts
- collection placements
- homepage visibility boosts

Core principle:
Visibility systems should improve exposure opportunities without completely overriding organic discovery.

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

# Internal Promotions

Internal promotions are considered part of the Hearthwrite ecosystem.

Examples:
- promoted stories
- featured creators
- discovery boosts
- seasonal collections
- ecosystem campaigns

These should feel native to the platform experience.

---

# External Advertising

External ads should be visually integrated into Hearthwrite’s UI system.

Potential strategies:
- themed containers
- blended backgrounds
- cinematic framing
- controlled spacing
- immersive styling
- consistent typography hierarchy
- visual masking of generic ad layouts where policy-compliant

Goal:
External advertisements should feel as close as possible to native Hearthwrite content without misleading users.

---

# Subscription and Ads Relationship

Premium subscriptions remove most or all third-party external ads.

Internal discovery promotions may remain because they are considered ecosystem features rather than immersion-breaking advertisements.

Ad-free subscriptions should feel like:
- a premium reading environment
- enhanced immersion
- enhanced focus
- enhanced customization

NOT merely:
- paying to remove annoyances

---

# Long-Term Ecosystem Goals

Hearthwrite’s monetization systems should ultimately reinforce:
- creator retention
- reader retention
- ecosystem trust
- discovery fairness
- immersive presentation
- sustainable platform growth

The platform should feel premium even while monetized.

Long-term success depends more on:
- retention
- ecosystem quality

---

## Shipped scaffold (Wave 5)

**No payment processor.** External support links only:

| Item | Detail |
|------|--------|
| Meta | `hw_support_url` on `story` posts (https URLs) |
| Code | [`HearthWriteMonetizationScaffold.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMonetizationScaffold.php) |
| Public | “Support the author” link on story hero when meta set |
| Studio | Support URL field on Chapters panel (`hw_save_support_url` AJAX) |
| Opt-out | Empty URL deletes meta |

Paywalls, tips, and platform checkout remain **planned only** (see above).

---

## Future HearthCoin touchpoints (design-only — no ledger)

When a platform currency ships, evolve **`HearthWriteMonetizationScaffold.php`** into the single port — do **not** add parallel point wallets.

| May consume HearthCoins (future) | Must never be purchasable |
|----------------------------------|---------------------------|
| Quest reward bonuses | Commons Trust |
| Community prize pools / tips | Dual-track XP / tiers |
| Discovery boost slots (capped) | Arena votes / placement |
| Author support checkout | Review helpfulness / star ratings |
| Cosmetic profile frames (optional) | Fake reviews or vote bundles |

**Identity firewall:** Trust, XP, Arena applause, Studio Fan Score, and Dedication stay separate products (see [`progression-system.md`](progression-system.md), [`stats-taxonomy.md`](stats-taxonomy.md)). Any future ledger write must go through scaffold helpers with explicit guards — no grants from progression or community recalc paths.

**Audit tools (dev):** `tools/hw-snapshot-progression-state.php`, `tools/hw-audit-trust-scores.php`.

- creator loyalty
- reader trust

than aggressive short-term monetization extraction.