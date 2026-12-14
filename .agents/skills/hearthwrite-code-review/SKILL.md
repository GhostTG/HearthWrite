---
name: hearthwrite-code-review
description: >-
  Actionable diff, UI regression, and integration review checklist for
  HearthWrite branches and PRs. Checks Clay UI locks, no-buildup hygiene,
  contract stability, responsiveness, and optional independent hw-copilot review.
  Activate when reviewing PRs, diffs, or preparing a merge into develop.
---

# HearthWrite Code & UI Regression Review

## 1. Diff Inspection (`git diff origin/develop...HEAD`)
Review every changed file systematically:
1. **Branch & PR Hygiene:** Confirm base branch is `develop` (never `main`) and PR/commit includes a **`Replaces / deleted`** section (`no-buildup`).
2. **Scope & Layering:** Reject `-v2`/`_old`/`.bak` files, unused CSS/components left behind, and page-scoped forks of `frontend/src/shared/h3/`.
3. **Contract Guard:** Check whether any AJAX action, nonce, REST route, shortcode, permalink, Pods meta key, or `hw_*` column changed. Any unapproved contract break is a hard blocker.

## 2. UI & CSS Regression Criteria (When Frontend/CSS Touched)
1. **Token & Font Lock:** Zero raw hex, `rgb()`/`rgba()`, retired `--hw-fe-*`/`hw-room-owned`/`hw-lamp*` identifiers, or disallowed fonts in component/page CSS.
2. **Selector Blast Radius:** Flag unscoped global selectors (`body`, `.site-content`, `[title=Rating]`, unprefixed `button`/`a`) and unnecessary `!important`. Verify selectors are specific enough to survive Kadence / `.hw-h3 *` resets.
3. **Design Lock Compliance:** No shortcut hints (`Ctrl K`/`⌘`/`Esc`), no helper kickers/taglines, no Like/heart wording (Follow + bookmark icon except chapter likes), no boxed/clipped cover glows, no unrequested AI art.
4. **Theme & Responsive Parity:** Visually verify `1440` Dark, `1440` Light (especially `--gold` / brass contrast on light clay `--well`), and `390×844` Phone (zero horizontal overflow, intact touch targets).

## 3. Independent Second Opinion (Optional Tier 2)
For substantial multi-file branches or risky PHP+React changes, run one consolidated read-only review via Copilot Pro+:
```bash
/home/tre/.local/bin/hw-copilot --tier workhorse --read-only -p "Review git diff origin/develop...HEAD for authz, nonce, escaping, contract breaks, and HearthWrite UI lock regressions. Return one concise findings list."
```

## 4. Reporting Format
Classify every finding as **Blocker**, **Important**, or **Nit** with exact `file:line`, impact, and minimal fix. End with a clear `GO` or `NO-GO` recommendation.
