---
name: hearthwrite-wordpress
description: >-
  Actionable WordPress, Kadence-child PHP, Pods, custom table, and AJAX/REST
  development and debugging procedures for HearthWrite. Activate before editing
  PHP handlers, shortcodes, Pods/DB queries, or diagnosing failed WordPress
  interactions.
---

# HearthWrite WordPress & PHP Development

## 1. Authoring Standards
- **Loader & Modularity:** Register new modules through the child theme's thin loader (`wp-content/themes/kadence-child/functions.php` / `PHP/HearthWriteCoreSystems.php`). Never duplicate handlers in WPCode snippets.
- **AJAX & REST Contracts:**
  - Always verify nonces with `check_ajax_referer('<nonce_action>', 'nonce')` (`hw_story_nonce` for story interactions, or the feature's specialized nonce per `docs/ajax-endpoints.md`).
  - For REST routes (`hw/v1/`, `hearthwrite/v1/`), always define an explicit `permission_callback` (never `__return_true` for write endpoints).
  - Return structured `wp_send_json_success()` / `wp_send_json_error()` payloads.
- **Database & Pods:**
  - Use `$wpdb->prepare()` for **every** dynamic SQL value. Never interpolate user input into table/column/ORDER BY clauses without a strict allowlist.
  - Prefer custom `hw_*` tables for high-volume stats/tracking/interactions (`docs/database-schema.md`) over postmeta bloat.
  - Never modify `wp-config.php` or run destructive SQL (`DROP`, `TRUNCATE`, `DELETE` without `WHERE`, `wp db reset`).
- **Sanitization & Escaping:** Sanitize on ingress (`absint`, `sanitize_text_field`, `sanitize_key`, `wp_kses_post`) and escape on egress (`esc_html`, `esc_attr`, `esc_url`, `wp_json_encode`).

## 2. Debugging Failed WordPress Interactions (Order of Operations)
1. **Reproduce & record:** Page URL, user action, logged-in vs. guest state, expected vs. actual behavior.
2. **Inspect console & network:** Filter DevTools / Playwright network for `admin-ajax.php` and `/wp-json/`.
3. **Decode AJAX response:**
   - `0` / empty → fatal PHP error, unregistered `wp_ajax_*` hook, or wrong `action`.
   - `-1` → nonce mismatch or missing `wp_ajax_nopriv_*` for guests.
   - `403` → capability check or REST `permission_callback` rejection.
   - `500` → PHP exception (check `wp-content/debug.log`).
   - `200` + `success: false` → handler ran; inspect `data.message`.
4. **Trace PHP handler:** `rg "wp_ajax_<action>" wp-content/themes/kadence-child/PHP/` and verify JS localized nonce matches PHP `check_ajax_referer()`.
5. **Check duplicate listeners & DB state:** Confirm no duplicate event bindings fire twice and verify table write succeeded.

## 3. Verification Commands
```bash
# Syntax check every edited PHP file
php -l wp-content/themes/kadence-child/PHP/<File>.php

# PHPCS ratchet & schema drift (when applicable)
php infra/scripts/ci/hw-phpcs-ratchet.php
php infra/bin/hw-infra.php drift --ci

# Unit/integration tests
vendor/bin/phpunit
```
