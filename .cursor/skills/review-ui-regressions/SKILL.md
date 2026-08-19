---
name: review-ui-regressions
description: >-
  Review UI changes for visual regressions on Hearthwrite. Compares components
  against neighbors, checks ember/parchment theme consistency, spacing,
  responsiveness, contrast, and unintended global CSS. Use when reviewing CSS/UI
  diffs, polish passes, layout fixes, or when the user reports something looks
  wrong, off-brand, or broken on mobile.
---

# Review UI Regressions

Follow this workflow before approving or merging UI/CSS changes. Read the diff first, then mentally (or in-browser) compare the affected surface to its surroundings.

## Core review criteria

When reviewing UI regressions:

1. Compare current visuals against surrounding components.
2. Check theme consistency.
3. Verify spacing consistency.
4. Check responsiveness.
5. Verify contrast/readability.
6. Identify unintended global CSS overrides.
7. Preserve existing functionality.
8. Prefer localized fixes over broad rewrites.

---

## Workflow

1. **Scope the change** — List selectors, files, and templates touched (e.g. `kadence-child/CSS/`, component shortcodes, shared partials).
2. **Run the eight criteria** — Work through each item below; note pass/fail per criterion.
3. **Trace side effects** — Search for broad selectors (`body`, `.site`, `a`, `button`, `input`, Kadence/theme hooks) and new `!important` rules.
4. **Smoke-test behavior** — Clicks, toggles, AJAX-driven states, and shortcodes on the same page must still work (see [debug-wordpress-interaction-issues](../debug-wordpress-interaction-issues/SKILL.md) if interactions break).
5. **Report** — Use the template at the end; classify issues by severity.

---

## Criterion details (Hearthwrite)

### 1. Compare against surrounding components

- Match typography scale, border radius, shadow depth, and hover/focus behavior to sibling cards, rails, and buttons on the same page.
- New UI should feel like the same design system—not a one-off block.
- Check story page, chapter reader, explore, collections, and homepage snapshot sections if the selector is shared.

### 2. Theme consistency

- Preserve **ember/parchment** identity: warm neutrals, subtle borders, restrained accents.
- **Avoid bright white** backgrounds that break immersion; prefer existing parchment/surface tokens.
- Align with `.cursor/rules/Hearthwrite-CSS-Standards.mdc` (scoped CSS, minimal `!important`, additive polish).

### 3. Spacing consistency

- Compare padding/margin/gap to established patterns (section rhythm, card insets, stack gaps).
- Watch for double spacing from parent + child both adding padding.
- Preserve vertical rhythm between headings, meta rows, and actions.

### 4. Responsiveness

- Check at least: desktop (~1200px+), tablet (~768px), narrow mobile (~375px).
- No horizontal overflow, clipped text, or overlapping controls.
- Touch targets remain usable; flex/grid children should wrap or shrink predictably.

### 5. Contrast and readability

- Body and meta text remain readable on parchment/dark surfaces.
- Links, buttons, and focus states remain visible (keyboard focus included).
- Transitions stay subtle; motion must not hide state changes.

### 6. Unintended global CSS overrides

Red flags:

```css
/* High blast radius — justify or scope */
.site-content …
body …
.entry-content …
.wp-block-* … (without a Hearthwrite wrapper)
```

Prefer scoping under existing wrappers (e.g. `.hw-story-page`, `.hearthwrite-*`, component root classes). If a global rule is required, document why in the review.

### 7. Preserve existing functionality

- Do not change DOM structure unless necessary; layout-only CSS is preferred.
- Preserve shortcode output contracts and AJAX-driven class toggles.
- Ensure pseudo-states (`:hover`, `:focus`, `.is-active`, `.loading`) still match JS expectations.

### 8. Localized fixes over broad rewrites

- Fix the smallest selector set that solves the regression.
- Avoid replacing large CSS files or redesigning unrelated sections in the same change.
- Prefer additive rules over deleting working styles unless they are the root cause.

---

## Review checklist

Copy and mark while reviewing:

```text
UI regression review:
- [ ] 1. Compared to surrounding components
- [ ] 2. Theme consistency (ember/parchment, no harsh white)
- [ ] 3. Spacing consistency
- [ ] 4. Responsiveness (desktop / tablet / mobile)
- [ ] 5. Contrast and readability
- [ ] 6. No unintended global overrides
- [ ] 7. Existing functionality preserved
- [ ] 8. Fix is localized, not a broad rewrite
```

---

## Severity guide

| Level | Meaning | Examples |
|-------|---------|----------|
| **Blocker** | Breaks layout, contrast, or interactions | Overflow on mobile, invisible focus, click target covered |
| **Major** | Clear off-brand or inconsistent vs neighbors | Wrong spacing scale, bright white panel, wrong font size |
| **Minor** | Polish gap | 2–4px misalignment, slightly weaker hover state |

---

## Review report template

```markdown
## UI regression review

**Scope:** [files / selectors / pages checked]

### Criteria
| # | Criterion | Result | Notes |
|---|-----------|--------|-------|
| 1 | Surrounding components | pass/fail | |
| 2 | Theme consistency | pass/fail | |
| 3 | Spacing | pass/fail | |
| 4 | Responsiveness | pass/fail | |
| 5 | Contrast/readability | pass/fail | |
| 6 | Global overrides | pass/fail | |
| 7 | Functionality | pass/fail | |
| 8 | Localized fix | pass/fail | |

### Issues
- **[Severity]** [description] — `[file:selector]` — suggested fix

### Verdict
[ ] Approve  [ ] Approve with minor follow-ups  [ ] Request changes
```

---

## Quick search commands

When reviewing a diff, trace selector impact:

```bash
rg "SELECTOR" wp-content/themes/kadence-child/CSS
rg "^body |^\.site |\.entry-content" wp-content/themes/kadence-child/CSS
rg "!important" wp-content/themes/kadence-child/CSS/<changed-file>
```

Primary CSS locations: `wp-content/themes/kadence-child/CSS/` (story page, explore, collections, homepage, etc.).
