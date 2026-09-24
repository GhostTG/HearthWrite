# Account Settings (`/settings/`)

Shortcode: `[hearthwrite_settings]` · Modules: `HearthWriteSettings.php` (hub UI + AJAX + delete execution, lazy-loaded), `HearthWriteAccountSafety.php` (always: email verify, content prefs, status/privacy/orphan display)

## Sections

| Panel | Hash | Purpose |
|-------|------|---------|
| Appearance | `#appearance` | Site UI theme packs (`hw_ui_theme`: ember, cinder, midnight, parchment). Nav bar switch toggles Ember and Cinder wherever the header is shown; guests remember that pair in cookie `hw_ui_theme_guest` |
| Account | `#account` | Password; email change; email verification |
| Privacy | `#privacy` | Profile visibility, hide reading, mature/explicit Explore prefs |
| Notifications | `#notifications` | Shared prefs form (`hw_notifications_render_prefs_form` in `HearthWriteNotificationsRender.php`, loaded on `/settings/`) |
| Data & safety | `#safety` | Export JSON, pause, schedule delete |
| Public profile / Inbox | external | Customize Hearth; notification feed |

Studio → Settings deep-links into this hub (`hw_author_dashboard_render_settings`).

Guidebook: `account-settings`, `pausing-and-deleting`, `privacy-and-content-prefs`, `notification-preferences`, `member-follows-and-friends`, `direct-messages`, `dm-privacy`, `blocking-members`.

## Account status (`hw_account_status`)

| Value | Behavior |
|-------|----------|
| `active` (default) | Normal |
| `paused` | Stories stay published; author flagged `author_paused` in discovery eligibility; digests quiet |
| `pending_delete` | Cool-off until `hw_account_delete_at` (Unix); hourly cron `hw_account_process_pending_deletes` |

Cool-off days: filter `hw_account_delete_cooloff_days` (default **14**).

## Delete story policy

On schedule (`hw_settings_request_delete`), author must choose:

| `hw_account_delete_stories` | On finalize |
|-----------------------------|-------------|
| **`keep` (default / recommended)** | Reassign stories + chapters to system user **Former author** (`hw_orphan_author_id`); stamp `hw_orphaned_*` post meta; then `wp_delete_user` |
| **`unpublish`** | Set author’s stories/chapters to `draft`, then delete user |

Admins cannot self-serve delete. Cancel anytime before cool-off ends via `hw_settings_cancel_delete`.

## Privacy & content meta

| Key | Values |
|-----|--------|
| `hw_privacy_profile_visibility` | `public` \| `registered` \| `private` |
| `hw_privacy_hide_reading` | `1` hides continue-reading cues on profile from others |
| `hw_privacy_dm_policy` | `everyone` \| `followers` \| `following` \| `friends` (default) \| `nobody` — who may start DMs |
| `hw_content_prefs` | `{show_mature, show_explicit, blur_mature_covers}` — Explore excludes blocked ratings |

Guests: Explicit hidden from Explore by default. Mature shown unless opted out.

## Email verification

| Meta | Meaning |
|------|---------|
| `hw_email_verified` | `1` verified · `0` must confirm · empty = grandfathered (treated verified) |
| `hw_email_verify_token` / `hw_email_verify_sent_at` | Link `?hw_verify_email=&uid=` |

New registrations get `0` + verification email. **Gates:** Create Story import (`hw_import_check_auth`), chapter import parse, peer Job Board post (`hw_calling_create_peer`).

## Audit & rate limits

Table `{$wpdb->prefix}hw_account_audit` via `hw_account_audit_log()` — password/email/privacy/pause/delete/export/notif prefs.

Sensitive AJAX uses `hw_rate_limit_fail_json` (password, email change, verify resend, delete request, export).

## Retention note (operator / legal review)

Self-serve deletion removes the WP user after cool-off. Story policy either orphans published work or unpublishes it. Account **audit rows** and orphaned story meta (`hw_orphaned_*`) may be retained for abuse review and reader continuity. Operators should align public Privacy Policy language with this behavior before launch — this doc is engineering intent, not legal advice.

## Related AJAX

See `docs/ajax-endpoints.md` (`hw_settings_*`, `hw_ui_theme_save`, `hw_notifications_save_prefs`).
