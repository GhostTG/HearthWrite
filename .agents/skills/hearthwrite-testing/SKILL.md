---
name: hearthwrite-testing
description: >-
  Actionable testing, quality gate, and Playwright/browser visual verification
  procedures for HearthWrite. Covers tsc, eslint, vite build, hw-quality-gate,
  PHPUnit, 1440 dark/light + 390 phone live captures, and native browser subagent
  QA. Activate before verifying or signing off on any change.
---

# HearthWrite Testing & Verification

## 1. Deterministic Quality Gates (Tier 0 — Run Every Time)
```bash
# Fast Clay, retired-token, and route-manifest ratchets (<1s)
/home/tre/.local/bin/hw-quality-gate --quick

# Full frontend verification
cd frontend && npx tsc --noEmit && npx eslint <changed-ts-tsx-files> && npm run build

# PHP syntax & test suite (when PHP changed)
php -l <changed-php-files>
vendor/bin/phpunit
```
- Note: `bundle-budget.mjs` has known pre-existing failures on untouched islands on `develop`; report the exact gzip delta for any island you modified.

## 2. Deterministic Browser Verification (Playwright against Local Site)
For any UI/CSS/layout change, capture the **live local WordPress route** (`http://localhost/WordPressWebsite/<route>/`) after `npm run build` at:
1. **`1440×900` Dark** (`data-theme="dark"`, `data-hw-palette="dark"`, `data-hw-scheme="dark"`)
2. **`1440×900` Light** (`data-theme="light"`, `data-hw-palette="light"`, `data-hw-scheme="light"`)
3. **`390×844` Phone** (Dark, checking zero horizontal overflow and touch target spacing)

Using Node + local Playwright (`createRequire("/home/tre/dev/HearthWrite/frontend/package.json")`):
- Assert zero console errors and zero failed network requests (`status >= 400`).
- Exercise interactive states (tab switches, modal opens, filter selections, AJAX toggles) and assert DOM state transitions.
- Inspect every saved full-size screenshot with `read_file` — never assume CSS worked without visually checking against Kadence/global resets.
- For Tre mockup reviews: `1440` Dark only, individual full-size images (no contact sheets). For PR/ship verification: `1440` Dark + Light + `390` Phone.

## 3. Interactive Exploratory QA (Antigravity Native `browser` Subagent)
When verifying multi-step authenticated flows (login, reading progress, Story Manager interactions, form submissions), delegate to the built-in `browser` subagent (`Model: "flash"`) with a clear completion condition and verify its claims against `BROWSER_HOST_FACTS`.
