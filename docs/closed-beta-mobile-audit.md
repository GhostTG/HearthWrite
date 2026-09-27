# Closed-beta phone audit (390 / 430)

Read-only layout audit. No CSS or UI changes in this pass. Stripe and paid-chapter flows were not reviewed.

**Targets:** 390px and 430px CSS width.  
**Date:** 2026-09-25, branch `develop` @ `53107e6`.  
**Preview:** not run. This environment has no WordPress at `http://localhost/WordPressWebsite`, and `frontend/node_modules` is not installed, so Storybook and Playwright could not render the hubs. Classifications below are from stylesheets, phone hooks, and the existing 390px overflow sign-off in [`release-quality-checklist.md`](release-quality-checklist.md). Playwright’s mobile project is **390×844 only** (`infra/browser/playwright.config.js`); 430 is not a separate test width.

## How phone layout is already cut

390 and 430 are the same composition. The theme does not special-case either width. The phone stage is **`max-width: 720px`** (`--hw-bp-sm` in `HearthWriteDesignTokens.css`, `HW_BREAKPOINTS.sm` in `frontend/src/tokens/breakpoints.ts`, `usePhone()`).

| Cut | Where | What changes at 390 and 430 |
|-----|--------|-----------------------------|
| **720** | `frontend/src/phone/phone-layouts.css`, `CSS/HearthWritePhone.css`, `CSS/HearthWriteGlobalNav.css` phone chrome | Recomposed hubs, bottom tab bar, reader chrome, story Quiet Stage |
| **640** | Home heatmap, chapter reader bottom bar, several hub paddings | 2-column genre map; reader footer stacks to one column |
| **520** | Global nav compact block; genre-drawers grid | 40px header icons, wallet hidden; drawers (if mounted) become one column |
| **420** | Reading streak, story page polish | Extra shrink that **applies at 390 and does not apply at 430** |
| **380** | Settings theme grid | Neither 390 nor 430 |

Storybook presets already list `390x844` and `430x932` (`frontend/src/tokens/breakpoints.ts`) but they are QA labels, not CSS cuts.

React phone overrides: `frontend/src/phone/phone-layouts.css` (imported for islands). PHP phone overrides: `wp-content/themes/kadence-child/CSS/HearthWritePhone.css`. Section CSS still owns the desktop rules and adds its own `max-width` ladders (900 / 980 / 1180 and so on).

## Verdict

| Surface | 390 | 430 | Class | Figma |
|---------|-----|-----|-------|-------|
| Header / nav | Good | Good | **Good** | No |
| Home (evening desk, rails, latest) | Partial | Partial | **Partial** | Yes — first-screen controls only |
| Genre drawers | Good (unmounted) | Good (unmounted) | **Good** | No |
| Live genre entry (heatmap) | Good | Good | **Good** | No |
| Browse (Explore) | Good | Good | **Good** | No |
| Story page (Quiet Stage) | Good | Good | **Good** | No |
| Chapter reader | Good | Good | **Good** | No |
| Rankings | Good via Collections | Good via Collections | **Good** | No |
| Communities | Good | Good | **Good** | No |
| Settings (account hub) | Good | Good | **Good** | No |
| Login / register pages | Partial | Partial | **Partial** | Yes — one form, only if the live page is still a default WP/Kadence form |

Nothing in this set is **Missing** (desktop-only or broken at these widths) from the CSS that actually ships.

---

## Good

### Header / nav

`CSS/HearthWriteGlobalNav.css` plus `PHP/HearthWriteGlobalNav.php`.

At `max-width: 720px` the header becomes a fixed 56px top bar (wordmark, search, account) and a bottom tab bar (Home, Explore, Library, Social, More). Tab targets are `min-height: 44px`. The chapter reader hides the site header and the tab bar. The More sheet is a bottom dialog with 44px rows and safe-area padding.

At `max-width: 520px` (both 390 and 430) icon buttons drop to **40×40** (comment in that block: sized so the bar fits 390), the wallet chip hides, and the header clips overflow. The later 720px block wins on `--hw-global-nav-h` (56px), so the 64px token in the 520px block does not apply on phones.

Logged-in avatar opens the notification panel (fixed, inset `0.75rem`, `max-width: none`). Guests with `data-hw-phone-login` go straight to `/login/` (`JS/HearthWriteGlobalNav.js`, `isPhone()` = 720). Account menu width is `min(22.5rem, calc(100vw - 1.5rem))`.

Prior sign-off: logged-in home overflow at 390 passed (`release-quality-checklist.md`, RQ-013). 430 is wider and uses the same rules. No comp.

### Genre drawers (component)

`frontend/src/sections/home/genre-drawers.css`. Two columns by default; **one column at `max-width: 520px`**, which covers both phone widths. Cells use `minmax(0, 1fr)` and a 3.6rem glyph.

`GenreDrawers` is not imported by `HomeApp.tsx`. The live home genre surface is `GenreHeatmap`. Do not design drawers; they already collapse if they are mounted later.

### Live genre entry (heatmap)

`genre-heatmap.css` plus the 720px block in `phone-layouts.css`. At `max-width: 640px` the map is two columns, the hero cell spans the row, and tags are hidden. Range chips are `min-height: 44px`. Both 390 and 430 are inside that cut. No comp.

### Browse (Explore)

`frontend/src/sections/explore/` and the Explore block in `phone-layouts.css`.

At 720px: toolbar stacks, search is full width with a 48px field, filter / rank / search buttons are at least 44px, lanes scroll horizontally, results are one column with a 4.25–4.6rem cover. Filters sit in a bottom sheet (`explore-filters-modal.css`, `margin-bottom` clears the tab bar). A story detail modal exists for this width.

Pagination and bookmark controls are about **2.35rem** tall. Usable; not worth a comp. The page is already a phone layout.

### Story page

Quiet Stage is the shipped story hero. Phone rules live in `HearthWritePhone.css` (`body.single-story .hw-story-page--quiet-stage`) and `HearthWriteStoryPageCSS.css` (`max-width: 720px` and `420px`).

At both widths the hero is one column, the cover is `min(46vw, 10rem)` (phone file) / `min(190px, 58vw)` (story file), Read is a static 48px button, the action dock scrolls with 44px targets, tabs stick under the top bar and scroll sideways, and Boost / trust panels become bottom sheets above the tab bar. Chapter rows use `minmax(0, 1fr)`.

The **420px** block (title size, tab padding, chapter search `min-width: 0`, community pulse forced to one column) runs at 390 and not at 430. At 430 the pulse stays `repeat(2, minmax(0, 1fr))` and the chapter search keeps `min-width: 220px` inside a wrapping tools row. Both fit a ~430px column. No comp.

### Chapter reader

`CSS/HearthWriteChapterReader.css` and the reader block in `HearthWritePhone.css`.

Sidebars hide at `max-width: 1180px`. Bottom actions are two columns until **640px**, then one column with 44px targets — so 390 and 430 match. Phone tools open as a bottom sheet (`is-phone-tools`). Prose is `min(100%, 68ch)` / `max-width: 68ch`. Site tabs are `display: none` on `body.single-chapter`. Scroll adds `hw-phone-reader-chrome-off`. No comp.

### Rankings

`/rankings/` 301s to Collections (`PHP/HearthWriteRankings.php`). `HearthWriteRankings.css` is not enqueued (`docs/css-system.md`).

`CollectionsApp` swaps in `CollectionsPhone` when `usePhone()` is true (≤720). That view is a two-column tile grid (`collections-phone.css`, `grid-template-columns: 1fr 1fr`) and a full-width list. Desktop shelves and the genre spotlight are not rendered. No comp.

### Communities

`frontend/src/sections/communities/communities-app.css` plus the social block in `phone-layouts.css`.

The hall grid is one column by **960px**. The room shell (`minmax(15rem, 20rem)` aside) stacks at **960px**. At **720px** the dock, members, and media row are one column, the side nav is hidden, and manage/modals are full width above the tab bar. Featured cards scroll (`flex-basis: min(16rem, 78%)` from 1100px). 390 and 430 share this. No comp.

### Settings (account hub)

`CSS/HearthWriteSettings.css` and the settings block in `HearthWritePhone.css`.

Rail is a horizontal scroller from **820px**. At **720px** inputs are 16px (avoids iOS zoom), buttons are full width and at least 2.75rem, and the theme picker stays three columns (the 380px block does not change that). 390 is tight but it is the designed compact grid. No comp.

---

## Partial

### Home — first-screen controls

Layout of the evening desk, Popular rail, Hidden Gems, and Latest is already a phone composition (`evening-desk.css` 720px block, `phone-layouts.css`, `home-app.css`). Popular tags are hidden at 720px on purpose. Do not redesign the page.

Two controls on that first screen stay smaller than the 44px targets used on nav, Explore, and the story action dock:

| Control | Selector | 390 | 430 |
|---------|----------|-----|-----|
| Reading streak CTA | `.hw-reading-streak__cta.hw-btn` in `reading-streak-section.css` | `min-height: 1.85rem`, then the **420px** block shrinks padding and type to `0.6rem` | Same 1.85rem rule from the **900px** block. The 420px shrink does **not** run |
| Weekly prompt invite | .hw-evening-desk__prompt .hw-evening-desk__invite-link in evening-desk.css (720px block) | P-PROMPT: full-width elevated CTA min-height: 2.75rem (≥44px); theme tokens | Same |

The streak stays a single horizontal pill (`grid-template-columns: auto minmax(0, 1fr) auto`) with `white-space: nowrap` on the count. It should not overflow, but the CTA is not a thumb target.

**Figma (only this):** one 390-wide frame of the evening-desk side column (streak banner + weekly prompt), with those two controls at 44px without adding a second screen of chrome. Add a 430 variant only for the streak CTA, because the 420px shrink is off at that width. Leave the book, Popular rail, heatmap, and latest list as they are.

### Login / register

Nav URLs are `/login/` and `/register/` (`HearthWriteGlobalNav.php`). Phone chrome sends guests to **login only** (avatar `data-hw-phone-login`, Library tab, More sheet “Sign in”). There is no `login` or `register` stylesheet under `kadence-child/CSS/`, and no login markup in the child theme PHP.

Settings, once someone is in, is covered above. The signed-in account path does not need a comp.

**Figma (only if the live page is still a default WordPress or Kadence form):** one 390-wide login form (email, password, submit, link to register) in the ivory phone shell, with the bottom tab bar. 430 can reuse it; both widths are under 720. Skip the comp if that page already stacks and the controls are already ≥44px. Do not redraw Settings.

---

## Missing

None of the closed-beta surfaces above are desktop-only at 390 or 430. Retired rankings CSS is unused because `/rankings/` redirects.

## What not to put in Figma

- Global nav, tab bar, More sheet
- Explore toolbar, result rows, filter sheet
- Quiet Stage story hero, tabs, chapter list
- Chapter reader prose and bottom bar
- Collections phone tiles (rankings)
- Communities list and room
- Genre heatmap and the unmounted genre-drawers grid
- Settings hub

## Evidence limits

- `graphify` CLI is not installed here. `graphify-out/GRAPH_REPORT.md` (built at `67b2d054`) lists the hub entry points; most `.css` files are unclassified in that graph, so the breakpoint inventory came from the stylesheets named in `docs/css-system.md`.
- No screenshots. Re-check the two Partial items in a browser at 390 and 430 before any CSS change. Existing Playwright overflow coverage is home at 390, not 430, and not login.
