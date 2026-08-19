---
name: debug-wordpress-interaction-issues
description: >-
  Debug WordPress front-end interaction failures (clicks, toggles, AJAX, REST).
  Traces console errors, network/AJAX responses, PHP handlers, JS triggers,
  nonces, and database writes. Use when interactions fail silently, AJAX returns
  -1/403/500, likes/votes/comments/tracking do not persist, or duplicate handlers
  fire on Hearthwrite.
---

# Debug WordPress Interaction Issues

Follow this workflow in order. Do not skip ahead to code changes until steps 1–9 identify a root cause.

## Workflow

When debugging interaction issues:

1. Identify the exact failing interaction.
2. Inspect browser console errors.
3. Inspect network requests.
4. Inspect AJAX responses.
5. Identify the PHP handler involved.
6. Identify the JS trigger involved.
7. Verify nonce validation.
8. Verify database writes.
9. Check for conflicting event listeners.
10. Implement minimal fixes.
11. Re-test the interaction.
12. Check for regressions elsewhere.

---

## Step details

### 1. Identify the exact failing interaction

Record:

- Page URL and post type (`story`, `chapter`, explore, collections, etc.)
- User action (click, submit, scroll milestone, toggle)
- Expected vs actual behavior
- Logged-in vs logged-out
- Whether it fails always, once, or intermittently

Reproduce before editing code.

### 2. Inspect browser console errors

Look for:

- Uncaught exceptions (undefined config, missing `HearthwriteCore` / `HearthWriteChapterReader`)
- Script load failures (404, wrong handle/version)
- CSP or CORS blocks
- Deprecation warnings that break strict mode

### 3. Inspect network requests

Filter DevTools Network for:

- `admin-ajax.php` — classic WordPress AJAX
- `/wp-json/` — REST routes (`hw/v1/`, `hearthwrite/v1/`)

Confirm: method, status, payload (`action`, `nonce`, IDs), timing (blocked vs sent).

### 4. Inspect AJAX responses

| Response | Likely cause |
|----------|----------------|
| `0` or empty body | Fatal PHP error, handler not registered, wrong `action` |
| `-1` | Nonce failure or not logged in when required |
| `403` | Capability check, REST permission callback |
| `500` | PHP exception; check `wp-content/debug.log` if `WP_DEBUG_LOG` |
| `200` + `success: false` | Handler ran; read `data.message` in JSON |

Parse JSON body; do not assume HTTP 200 means success.

### 5. Identify the PHP handler involved

Trace from POST `action` value:

```text
action=hw_toggle_interaction  →  wp_ajax_hw_toggle_interaction  →  hw_ajax_toggle_interaction()
```

Search the child theme:

```bash
rg "wp_ajax_{action}" wp-content/themes/kadence-child
rg "function hw_ajax_" wp-content/themes/kadence-child/PHP
```

Primary handler files:

- `PHP/HearthWriteCoreSystems.php` — likes, lists, reviews, reader status, story views
- `PHP/HearthWriteChapterDiscussion.php` — comments, votes, emoji reactions
- `PHP/HearthWriteTracking1.php` — chapter open, scroll, complete, time
- `PHP/HearthWriteMetricsEngine.php` — metrics recalculation

Also check WPCode snippets if handlers are duplicated or overridden outside the theme.

### 6. Identify the JS trigger involved

Search for the `action` string and event binding:

```bash
rg "hw_[a-z_]+" wp-content/themes/kadence-child/JS
rg "addEventListener|\.on\(|click" wp-content/themes/kadence-child/JS/<relevant-file>.js
```

Note localized config objects (`HearthwriteCore`, `HearthWriteChapterReader`, `HearthwriteExplore`, `HearthwriteChapter`) from `functions.php` and handler `wp_localize_script` calls. Mismatched property names (`nonce` vs `likeNonce`) are a common failure mode.

### 7. Verify nonce validation

Hearthwrite standard:

- Created: `wp_create_nonce('hw_story_nonce')`
- Verified: `check_ajax_referer('hw_story_nonce', 'nonce')`
- Sent in POST as `nonce` (must match parameter name in PHP)

Confirm JS sends the same nonce the page localized, and that cached HTML is not serving a stale nonce. Logged-out actions require `wp_ajax_nopriv_*` hooks in addition to `wp_ajax_*`.

### 8. Verify database writes

After a successful AJAX response:

- Identify target table or post meta (interaction tables, custom list tables, comment tables — not only `wp_posts`)
- Confirm row insert/update/delete with the same IDs sent in the request
- Check for early-exit branches that return `wp_send_json_success` without writing
- Use existing debug logs (`hw_tracking_debug_log`, etc.) when present — do not remove logging unless asked

Avoid fixing UI-only when the handler never persisted data.

### 9. Check for conflicting event listeners

Look for:

- Duplicate `wp_enqueue_script` / WPCode vs child theme (e.g. `hw-chapter-reader` vs `kchw-hw-chapter-reader`)
- Same selector bound in multiple files
- Capture-phase vs bubble-phase double handlers
- Inline `onclick` plus delegated listeners
- Disabled buttons still receiving programmatic clicks

Use `getEventListeners(element)` in DevTools or temporary logging to confirm single handler paths.

### 10. Implement minimal fixes

- Fix root cause, not symptoms
- Reuse existing AJAX helpers and handlers; do not duplicate business logic
- Preserve nonce verification and backward compatibility
- Prefer incremental edits in the identified PHP/JS pair only
- Follow project rules: `.cursor/rules/WordPress-Architecture-Standards.mdc`, `Hearthwrite-CSS-Standards.mdc`

### 11. Re-test the interaction

Verify:

- Original reproduction steps pass
- Guest and logged-in paths if both exist
- Response JSON shape unchanged for dependent UI
- No new console or network errors

### 12. Check for regressions elsewhere

Smoke-test related interactions sharing the same handler, nonce, script handle, or CSS scope:

- Other buttons on the same page
- Same action on story vs chapter templates
- Shortcodes that enqueue the same assets

---

## Investigation report (optional)

When reporting findings to the user:

```markdown
## Interaction debug summary

**Interaction:** [what failed]
**Root cause:** [one sentence]
**Evidence:** [console / network / handler / DB]
**Fix:** [files changed, minimal scope]
**Regression check:** [what else was tested]
```

---

## Hearthwrite quick reference

See [hearthwrite-reference.md](hearthwrite-reference.md) for common actions, config objects, and file map.
