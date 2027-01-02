# Moderation system (Phase 1 baseline)

At-launch automation so a solo operator only reviews ambiguous or high-stakes cases. **Phase 2** (reputation-weighted reports) and **Phase 3** (volunteer mods) are deferred — this doc covers Phase 1 only.

## Architecture

| Piece | Role |
|-------|------|
| `HearthWriteMediaScreening.php` | Shared NSFW/policy/CSAM-capable provider screen for **all** image uploads |
| `HearthWriteModeration.php` | Queue, text patterns, flat reports (`weight` default **1**), UGC gates, audit |
| `HearthWriteModerationAdmin.php` | wp-admin **Moderation** menu — single operator inbox + bulk actions |
| `hw_fraud_signals` | Also written on enqueue (forward-compat signal trail) |

Schema: `HW_SCHEMA_VERSION` **4** · migration `infra/migrations/0004-moderation-baseline.php` · tables `hw_moderation_queue`, `hw_moderation_audit`.

## Screening

`hw_media_screen_file($path, $context)` — contexts: `story_art`, `avatar`, `banner`, `cover`, `marketplace`, …

Reuse Sightengine-compatible constants: `HW_ART_MODERATION_URL` / `_API_USER` / `_API_SECRET`. Without a provider, unscreened uploads are **held** unless `WP_DEBUG` (filterable).

Wired today: story art, profile avatar/banner, story cover. Marketplace listing images call the same helper when that UX ships.

Art tab wrappers `hw_story_art_screen_*` delegate here (legacy filters still fire).

## Text / pattern filter

`hw_moderation_scan_text($text)` — spam, “leave 5 stars” solicitation, promo floods, short slur list. **Flags for queue; does not auto-delete.**

Wired: art captions, peer job title+brief (post still creates; pattern hits enqueue).

## Operator queue

**Where:** WordPress admin only (not Studio / frontend).

- Sidebar: **Moderation** (shield icon), near the middle of the left menu  
- Direct URL: `/wp-admin/admin.php?page=hw-moderation`  
- Capability: **Administrator** (`manage_options`)

Sources: `screening` | `pattern` | `user_report`  
Actions: approve / remove / ban submitter / dismiss · bulk approve/remove/dismiss  
Audit: every decision → `hw_moderation_audit` (`action_key`, `actor_id`, `queue_id`, `meta_json`).

Approve held art → back to author `pending`. Remove calling → `cancelled`.

## Reports

- AJAX `hw_moderation_report` (`hw_story_nonce`, 8/300s) — flat `weight=1` (filter `hw_moderation_report_weight` for Phase 2).
- Existing `hw_community_report` still writes `hw_community_reports` **and** fans into the central queue.
- Story hero **Report** (`hw_story_trust_report`) writes `hw_trust_reports` with a reason (`stolen_work`, `hate_speech`, `harassment`, `spam`, …). Evidence URL is required only for stolen work. Logged-in filings also enqueue `user_report` on the central queue.

Schema note: trust report `reason` column ships with `HW_SCHEMA_VERSION` **5** (`0005-trust-report-reasons.php`).

## Standing / rate limits

`hw_moderation_ugc_gate_ok($user_id, $context)` — email verified + Jobs-board account age (`hw_calling_account_age_ok`, default 7 days).

Ban flag: user meta `hw_moderation_ugc_banned` (set by queue Ban action).

Burst caps remain in `HearthWriteAjaxRegistry.php` (art/jobs/profile uploads already listed).

## Phase 2 additions (shipped 2027-01-01, `HW_SCHEMA_VERSION = 25`)

- **Commons Trust priority sorting:** `hw_moderation_trust_report_weight` scales report priority `100..250` using `hw_community_user_rep_total()` (strictly Commons Trust — never XP/badges, never auto-hiding or auto-banning). `hw_moderation_list_open()` sorts `weight DESC, created_at ASC`.
- **Appeals queue:** `hw_moderation_appeals` table (`HW_MODERATION_DB_VERSION = 1.1.0`), `hw_moderation_submit_appeal` (1 appeal per queue item for subject user), `hw_moderation_resolve_appeal`, and `?hw_view=appeals` Uphold/Overturn tab in `wp-admin` (`hw-moderation`).
- **24h SLA digest:** Daily WP-Cron `hw_moderation_sla_digest` emails `admin_email` (24h transient throttle) only when open queue items or appeals age `> 24h`.

## Explicitly deferred (Phase 3)

Community volunteer mod roles · automated multi-reporter auto-hide.
