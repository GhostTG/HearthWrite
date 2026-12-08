# Account Settings (`/settings/`)

Shortcode: `[hearthwrite_settings]` · Modules: `HearthWriteSettings.php` (hub UI + AJAX + delete execution, lazy-loaded), `HearthWriteAccountSafety.php` (always: email verify, content prefs, status/privacy/orphan display)

## Sections

| Panel | Hash | Purpose |
|-------|------|---------|
| Appearance | `#appearance` | Tiles are Dark / Light / Sepia only (no Ember tile), applied on change and saved through `hw_ui_theme_save`. Mapping to live packs: Dark = `ember` + scheme `dark` (`cinder` with the Room on), Light = `ember` + scheme `light`, Sepia = `parchment` + scheme `light`; a stored `midnight` shows as Dark. Site UI theme packs (`hw_ui_theme`: ember, midnight, parchment; `cinder` is its own pack only while the Room is on). Flag off, the nav switch toggles light and dark, guests remember that pair in cookie `hw_ui_theme_guest`, and a posted `cinder` still folds to ember dark. The Settings Lamp control (Auto / Day / Dusk / Night) is removed. The header sun/moon toggle is the theme switch. Dark / Light / Sepia tiles stay and save through `hw_ui_theme_save`. With the Room flag on, Dark still maps to Cinder and `hw_ui_theme_save` can still store a posted `room_time` into `hw_room_time`, but Settings no longer sends that field. Guests write cookie `hw_room_time`. Dusk and Night share one dark look on non-scene pages (`data-hw-time` stays off those pages). There is no Effects control. |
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
| `hw_email_verify_delivery` | `sent` · `failed` · `unconfigured` — set on `user_register` |

New registrations get `hw_email_verified=0`. A verification email is sent only when outbound mail is configured (`hw_account_outbound_mail_configured()`). Otherwise delivery is `unconfigured` and the UI does not claim a message was sent.

**Soft unlock when mail is unconfigured:** `hw_account_email_is_verified()` returns true for `hw_email_verified=0` users while outbound mail is not configured, so create/import/callings gates stay usable and match the product copy that the user can keep using Hearthwrite. When mail becomes configured, those still-unverified users are hard-blocked again until they verify (meta is not permanently set to `1`).

Mail counts as configured when any of these is true:

- constant `HW_OUTBOUND_MAIL`
- filter `hw_account_outbound_mail_configured` returns non-null
- constant `HW_SMTP_HOST` or `SMTP_HOST`
- option `hw_outbound_mail` = `1`
- WP Mail SMTP (mailer other than PHP `mail`), FluentSMTP, Post SMTP, or Easy WP SMTP options are present

**Not a login gate.** Closed-beta registration (`admin-post` `hw_register` in `HearthWriteAuth.php`) signs the user in with `wp_signon` and redirects home, or to a safe front-end `redirect_to`, with `?hw_welcome=1`. If sign-on fails, `/login/?registered=1` says to log in now. The soft “check your email” line appears only when delivery is `sent`.

**Gates:** Create Story import (`hw_import_check_auth`), chapter import parse, peer Job Board post (`hw_calling_create_peer`).

## Branded auth URLs

`HearthWriteAuth.php` is loaded on every request (not only `/login/` and `/register/`).

| Filter | Guest front-end target |
|--------|------------------------|
| `login_url` | `hw_auth_login_url()` (`/login/`) |
| `register_url` | `hw_auth_register_url()` (`/register/`) |
| `lostpassword_url` | `/login/?action=lostpassword` |

`wp_login_url()` keeps the core `wp-login.php` URL when `$force_reauth` is set, when `is_admin()` (wp-admin `auth_redirect` and the interim session iframe), or when the user is already logged in. Guest GET requests to `wp-login.php` for `login`, `register`, and `lostpassword` redirect to those branded URLs. POST, logout, reset-password (`rp` / `resetpass`), `reauth`, `interim-login`, and redirects into `wp-admin` stay on core so site owners can still open `/wp-admin/`. Branded login posts to `admin-post.php?action=hw_login` and can return capable users (`edit_posts` or `manage_options`) to `wp-admin`.

`login_redirect` (`hw_auth_filter_login_redirect`, priority 99) covers stock `wp-login.php` POSTs that Apache does not turn into a GET. Users without `edit_posts` whose destination is wp-admin go to the front home (a safe front-end `redirect_to` is kept). They are not sent to `admin_url('profile.php')`. The same branch is in `hw_auth_login_destination()`.

## Audit & rate limits

Table `{$wpdb->prefix}hw_account_audit` via `hw_account_audit_log()` — password/email/privacy/pause/delete/export/notif prefs.

Sensitive AJAX uses `hw_rate_limit_fail_json` (password, email change, verify resend, delete request, export).

## Retention note (operator / legal review)

Self-serve deletion removes the WP user after cool-off. Story policy either orphans published work or unpublishes it. Account **audit rows** and orphaned story meta (`hw_orphaned_*`) may be retained for abuse review and reader continuity. Operators should align public Privacy Policy language with this behavior before launch — this doc is engineering intent, not legal advice.

## Related AJAX

See `docs/ajax-endpoints.md` (`hw_settings_*`, `hw_ui_theme_save`, `hw_notifications_save_prefs`).
