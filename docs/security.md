# Hearthwrite security

How secrets, rate limits, and input sanitization are enforced. Related:
[`ajax-endpoints.md`](ajax-endpoints.md), [`ops-runbook.md`](ops-runbook.md),
[`monetization-system.md`](monetization-system.md).

## Secrets

All provider credentials live in **`wp-config.php` constants or process env**.
They are never stored in `wp_options`, user meta, or theme files.

| Name | Browser? | Used by |
|------|----------|---------|
| `HW_STRIPE_PUBLISHABLE_KEY` | yes (`pk_`) | Checkout JS only |
| `HW_STRIPE_SECRET_KEY` | no | Server Stripe API |
| `HW_STRIPE_WEBHOOK_SECRET` | no | Webhook HMAC |
| `HW_TURNSTILE_SITE_KEY` | yes | Widget |
| `HW_TURNSTILE_SECRET_KEY` | no | Server verify |
| `HW_ART_MODERATION_*` | no | Sightengine-style screen |
| `HW_GOOGLE_CLIENT_ID` | no | Google OAuth 2.0 sign-in / sign-up |
| `HW_GOOGLE_CLIENT_SECRET` | no | Server Google OAuth token exchange |

Read them through `hw_secret( $name )` in [`HearthWriteSecurity.php`](../wp-content/themes/kadence-child/PHP/HearthWriteSecurity.php). Client-safe values go through `hw_secret_client_value()`.

Defense in depth if a payload is mis-localized or returned from REST:

- `hw_security_redact_payload()` strips secret-shaped values (`sk_live_`, `sk_test_`, `whsec_`, JWT-like strings) and keys named `secret` / `supabase` / `service_role`.
- `rest_post_dispatch` and `print_scripts_array` run that redaction on outgoing JSON and script extras.

`wp-config.php` is gitignored. `wp-config-sample.php` documents the names only.

## Rate limits

AJAX is limited **before dispatch** by `hw_ajax_registry_guard()` — every registered `hw_*` action has a bucket. See [`ajax-endpoints.md`](ajax-endpoints.md).

REST under `/hw/v1/` and `/hearthwrite/v1/` is limited by `hw_security_rest_pre_dispatch` **per guest cookie / logged-in user** (not per Cloudflare edge IP). Defaults (2026-10-07 loosen): **480/min** general, **600/min** public browse (`home`, `explore`, `library`, `collections`, `chapter-reader`), **240/min** social messages/notifications, **30/min** explore diagnostic. Override via filter `hw_security_rest_rate_limit`. Webhooks and the AJAX REST bridge keep their own buckets so they are not double-counted.

## Supabase

Hearthwrite does **not** use Supabase. There is no client SDK, no anon key in the frontend, and `hw_supabase_public_config()` always returns `[]`. If `SUPABASE_*` / `HW_SUPABASE_*` exist on the host they are treated as **server-only secrets** and are never localized. Any `supabase` / `supabase-js` script handle is dequeued.

Browsers talk to WordPress (AJAX / REST). Do not point React islands at a Supabase URL.

## Input validation

Prefer these helpers (nonce checks stay in each handler):

| Helper | Use |
|--------|-----|
| `hw_request_absint( $key )` | IDs |
| `hw_request_key( $key )` | slugs |
| `hw_request_text( $key, $max )` | short strings |
| `hw_sanitize_user_html( $html )` | `wp_kses_post` bodies |

Existing handlers already use `absint`, `sanitize_text_field`, `sanitize_key`, `sanitize_textarea_field`, and `wp_kses_post`. Keep doing that; the helpers exist so new code does not invent a fourth pattern.

## Public WordPress surfaces

| Surface | Policy |
|---------|--------|
| `/wp-json/wp/v2/users` | Hidden from logged-out scrapers |
| `?author=N` | 301 to home (author enumeration). Public profiles use `/profile/?user=ID`, never `?author=`. |
| `/author/<slug>/` | 301 to that user's `/profile/?user=ID`. Missing users, orphan authors, and imported authors (`hw_author_kind=imported`) 301 home. |
| XML-RPC | Disabled |
| Explore `/diagnostic` | `manage_options` + debug flag |

`/infra/`, `/tests/`, and `/vendor/` must stay non-2xx (ops `private_paths` check).
