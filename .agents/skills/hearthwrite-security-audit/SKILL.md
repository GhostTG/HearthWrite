---
name: hearthwrite-security-audit
description: >-
  Actionable WordPress security, database integrity, authz/nonce, escaping,
  rate-limit, and secret hygiene audit checklist for HearthWrite. Activate
  before approving backend/PHP, AJAX/REST, Pods/SQL, or auth-adjacent changes.
---

# HearthWrite Database & Security Audit

## 1. Write-Path & Endpoint Checklist (Every Changed Handler)
1. **CSRF / Nonce:** Every `wp_ajax_*` write handler calls `check_ajax_referer()` with the correct action (`hw_story_nonce` or feature nonce per `docs/ajax-endpoints.md`). Every REST write route (`hw/v1/`, `hearthwrite/v1/`) has a real `permission_callback`.
2. **Authorization & Ownership:** Verify `is_user_logged_in()`, `current_user_can()`, and resource ownership checks (e.g., story/chapter author ownership, DM participant/block checks, private list visibility) — never trust client-supplied `user_id` or `author_id`.
3. **SQL Safety:** Every `$wpdb` query uses `$wpdb->prepare()` with typed placeholders (`%d`, `%s`, `%f`). Reject raw variable interpolation in `WHERE`, `IN (...)`, `ORDER BY`, or table/column names without strict allowlists.
4. **Input Sanitization & Output Escaping:** Verify `absint()`, `sanitize_text_field()`, `sanitize_key()`, `wp_kses_post()` on input; `esc_html()`, `esc_attr()`, `esc_url()`, `wp_json_encode()` on PHP output; audit any React `dangerouslySetInnerHTML`.
5. **Abuse & Rate Limits:** Verify rate limits, guest identity key handling, guest-to-user merge invariants, and gamification/tracking anti-abuse rules (`docs/security.md`, `docs/gamification.md`).

## 2. Database & Migration Safety
- Never allow destructive queries (`DROP TABLE`, `TRUNCATE`, `DELETE` without `WHERE`, `wp db reset`) without explicit Tre approval and backup plan.
- Verify custom `hw_*` table indexes cover new `WHERE`/`JOIN`/`ORDER BY` patterns to avoid full-table scans at scale.
- Run schema/config drift check when backend or DB structures change:
  ```bash
  php infra/bin/hw-infra.php drift --ci
  ```

## 3. Secrets & Environment Isolation
- Confirm zero secrets (`COPILOT_GITHUB_TOKEN`, Stripe/Supabase keys, DB credentials) in code, logs, or `.agents/` files.
- Confirm zero edits to `wp-config*.php` and zero commands targeting live droplet `143.244.175.36` or `main`.

## 4. Reporting Format
Output severity-ranked findings (`Critical` / `High` / `Medium` / `Low`) with exact `file:line`, concrete exploit/failure scenario, and minimal fix, or `PASS (0 findings)` with the exact files and queries audited.
