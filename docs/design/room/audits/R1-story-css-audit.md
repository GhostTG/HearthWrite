# R1 story legacy-CSS audit

**Slice:** P1B-01 · docs only · no CSS or PHP changed
**Date:** 2026-10-13
**Depends on:** P0-03 (WPCode #445 is not active) and P0-16 (flag-off baselines recorded). This slice is exempt from the phase gate.

Catalogue of legacy rules that beat Room story CSS. Later R1 slices guard one batch each, in the same PR as the Room rules for that region. This file is the input named by P1B-02 through P1B-08 and by P5-03.

## What counts as a conflict

A rule conflicts when all of these hold:

1. It still matches the story page after `hw-story-page--room` is added on `.hw-story-page.hw-story-page--quiet-stage`.
2. It declares `!important`.
3. It is not already excluded when the Room flag is on, and it is not one of the kept rules in [Kept on purpose](#kept-on-purpose).

`HearthWriteRoomStory.css` must not add `!important` to win. A later sheet cannot beat `!important`. Non-important rules in `HearthWriteStoryPageCSS.css` are not conflicts under the enqueue contract below: swap the page class for `.hw-story-page--room`, keep the rest of the selector, and print the Room sheet after `kchw-hw-story-page`.

The live story page is Quiet Stage (`.hw-story-page--quiet-stage`, from line 6498). P1B-02 adds `hw-story-page--room` beside that class. Quiet Stage rules with `!important` are in the hero and tabs batches. Quiet Stage rules without `!important` lose to an equal Room selector in the later sheet. The hero slice still has to set the properties those rules set today (cover width, three-column hero grid, title size, action dock), or the Room selector must be at least as specific as `.hw-story-page--quiet-stage …`.

## Guard patterns

Add the guard on the legacy selector. Do not raise flag-off specificity. `:not(:where(.hw-story-page--room))` and `:not(:has(:where(.hw-story-page--room)))` add zero specificity.

| Code | Use when | Edit |
|---|---|---|
| `page` | Every comma-separated selector already contains `.hw-story-page` or `.hw-story-page--quiet-stage` | Append `:not(:where(.hw-story-page--room))` to the whole class. `.hw-story-page--quiet-stage` becomes `.hw-story-page--quiet-stage:not(:where(.hw-story-page--room))`. Do not insert the `:not()` before `--quiet-stage`. Both classes are on the same `<section>`. |
| `body` | Story-only sheet, and the node may sit outside `.hw-story-page` (Kadence chrome, portaled menus, fixed layers) | `body.single-story:not(:has(:where(.hw-story-page--room)))` in front of the selector, or on the existing `body.single-story` |
| `shared` | `HearthWriteCommunity.css`, which also styles Suggestions and other compact hosts | `body:not(:has(:where(.hw-story-page--room)))` in front of the selector. Do not prefix `.hw-story-page`. That would drop the rule on the other hosts while the flag is off. |

Do not guard a new story rule with `body:not(.hw-room)`. `body.hw-room` is set for every page whenever `hw_room_ui_enabled()` is true. `hw-story-page--room` is set only when `hw_room_surface_enabled('story')` is true. An allow-list in `HW_ROOM_SURFACES` that omits `story` would strip legacy story CSS if the guard were `body:not(.hw-room)`.

`:not()` drops the whole rule. Restate any declaration the Room slice still needs. A comma-separated selector that the table marks `split` names elements in more than one batch. Guard only this batch's selectors. Leave the other selectors for their slice.

## Cascade

On a singular story, the relevant order today is:

1. `HearthWriteCommunity.css`, `HearthWriteStoryBoost.css`, and `HearthWriteStoryTrust.css` enqueue at priority 40. The story-page handle is not registered yet at that priority, so community does not depend on it.
2. `kchw-hw-story-page` (`HearthWriteStoryPageCSS.css`) enqueues at priority 100.
3. P1B-02 enqueues `HearthWriteRoomStory.css` with dependency `kchw-hw-story-page`, so it prints last.

`!important` in steps 1 and 2 still beats step 3. Equal specificity without `!important` does not.

Do not redefine legacy pack tokens. Room colour is `--hw-pg-*`. `HearthWriteThemePacks.css` has no `.hw-story-page` selector.

Guards are edited in the unminified file. The slice that edits it regenerates the `.min.css` sibling. This audit does not.

## WPCode

P0-03 (2026-10-12, recorded in `PROGRESS.md` §Environment): live inventory is snippets 105 and 106, both draft, no overlap with a Room file. `#432`–`#445`, `#568`, and `#574`–`#589` are not in that inventory. **#445 is not active.**

`ACTIVE_SNIPPETS.md` (2026-08-21) lists #445 "Hearthwrite Story Page CSS v2" as draft, with no theme-file overlap. The snippet body is not in git. WPCode stores it in the database. There is no active WPCode CSS overlap to guard.

#434 "Hearthwrite Story Frontend JS" is also draft. It is not CSS.

If a later promote publishes #445, it would paint the story page from outside this file and outside these guards. Re-run `php wp-content/themes/kadence-child/tools/hw-wpcode-inventory.php` before P1B-02 if snippets change. Nothing is filed against P1B-02 or P1B-09 from the current inventory.

## Counts

| Source | `!important` declarations | Conflict rules | Conflict declarations |
|---|---:|---:|---:|
| `HearthWriteStoryPageCSS.css` | 937 text matches, 936 declarations (one match is inside a comment at line 2832) | 269 | 906 |
| already excluded by P1A-09 (`:where(body:not(.hw-room))`) | | 4 | 26 |
| kept: reduced motion | | 2 | 3 |
| kept: `[hidden]` chapter rows | | 1 | 1 |
| `HearthWriteCommunity.css` rules that match the story tab | 883 in the whole file | 112 | 381 |
| `HearthWriteStoryTrust.css` | | 1 | 9 |
| `HearthWriteStoryBoost.css` | 0 | 0 | 0 |
| `HearthWriteStoryAdsMock.css` | 0 | 0 | 0 |

Story-file conflicts by batch:

| Batch | Rules | `!important` |
|---|---:|---:|
| P1B-02 hero | 39 | 113 |
| P1B-03 tabs and chapters | 80 | 286 |
| P1B-04 overview and stats | 7 | 13 |
| P1B-05 reviews and art | 137 | 464 |
| P1B-06 community (story file only) | 6 | 30 |

P1B-06 also guards the community-file and trust rows below. P1B-07 does not have its own unguarded rules in the story sheet. See [Compact bar](#compact-bar).

## How to read a row

`file:line` is the first line of the selector. The count is `!important` declarations in that rule. `Guard` is the pattern above. The selector is the full comma-separated list. Properties are only the ones marked `!important`.

## Hero

**Slice:** P1B-02. File: `CSS/HearthWriteStoryPageCSS.css`.

Fights the single background, the one glow, the dye-void hero, the Quiet Stage cover and grid, and the action dock. Kadence wrappers (`body.single-story` header, footer, `#page`, `.entry-content`) pin their own background with `!important`, so a background on `.hw-story-page` alone still leaves a seam. Spec §9 retires dye-void, `.hw-hero-bg`, glass on the hero, and the hero action dock. Dropdowns portaled as `.hw-dropdown-fixed` use `z-index: 2147483647 !important` and will also cover the compact bar until this batch guards them.

**Room selector:** `.hw-story-page--room, .hw-story-page--room::before, .hw-story-page--room .hw-hero`

**This batch:** 39 rules, 113 `!important`.

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteStoryPageCSS.css:82` | 4 | body | width, max-width, margin, padding | `body.single-story, body.single-story #page, body.single-story .site, body.single-story .site-content, body.single-story .content-area, body.single-story .entry-content, body.single-story main, body.single-story article` |
| `HearthWriteStoryPageCSS.css:96` | 1 | body | display | `body.single-story .entry-header, body.single-story .entry-title, body.single-story .post-thumbnail, body.single-story .entry-footer` |
| `HearthWriteStoryPageCSS.css:103` | 4 | body | width, max-width, padding-left, padding-right | `body.single-story .content-container, body.single-story .site-container, body.single-story .container, body.single-story .wrap, body.single-story .content-wrap, body.single-story .entry-content-wrap, body.single-story .wp-site-blocks` |
| `HearthWriteStoryPageCSS.css:116` | 5 | body | background, background-color, background-image, border-bottom, box-shadow | `body.single-story .entry-content-wrap, body.single-story .entry-content.single-content, body.single-story .content-bg` |
| `HearthWriteStoryPageCSS.css:126` | 4 | page | width, max-width, margin-left, margin-right | `body.single-story .hw-story-page` |
| `HearthWriteStoryPageCSS.css:138` | 4 | page | width, max-width, margin-left, margin-right | `body.single-story .hw-story-page` <br>@media (min-width: 721px) |
| `HearthWriteStoryPageCSS.css:149` | 3 | body | background, background-color, background-image | `body.single-story` |
| `HearthWriteStoryPageCSS.css:174` | 3 | body | background, background-color, background-image | `body.single-story #wrapper, body.single-story #inner-wrap, body.single-story .content-bg, body.single-story #page, body.single-story .site` |
| `HearthWriteStoryPageCSS.css:211` | 1 | body | overflow | `body.single-story .hw-hero` |
| `HearthWriteStoryPageCSS.css:238` | 10 | body | position, inset, z-index, background, background-color, background-image, box-shadow, border, backdrop-filter, -webkit-backdrop-filter | `body.single-story header:not(.hw-site-header):not(.hw-global-nav), body.single-story .site-header:not(.hw-site-header):not(.hw-global-nav), body.single-story #masthead:not(.hw-site-header)` |
| `HearthWriteStoryPageCSS.css:253` | 8 | body | background, background-color, background-image, border, border-bottom, box-shadow, backdrop-filter, -webkit-backdrop-filter | `body.single-story #main-header.site-header-wrap, body.single-story .site-header-wrap, body.single-story .site-main-header-wrap, body.single-story .site-header-row-container, body.single-story .site-header-row-container-inner` |
| `HearthWriteStoryPageCSS.css:268` | 1 | body | color | `body.single-story header:not(.hw-site-header):not(.hw-global-nav) a, body.single-story .site-header:not(.hw-site-header):not(.hw-global-nav) a, body.single-story #masthead:not(.hw-site-header) a, body.single-story .main-navigation a` |
| `HearthWriteStoryPageCSS.css:275` | 1 | body | color | `body.single-story header:not(.hw-site-header):not(.hw-global-nav) a:hover, body.single-story .site-header:not(.hw-site-header):not(.hw-global-nav) a:hover, body.single-story #masthead:not(.hw-site-header) a:hover, body.single-story .main-navigation a:hover` |
| `HearthWriteStoryPageCSS.css:283` | 8 | body | margin-top, color, background, background-color, background-image, border-top, border-bottom, box-shadow | `body.single-story.hw-global-nav-active footer, body.single-story.hw-global-nav-active .site-footer, body.single-story.hw-global-nav-active #colophon, body.single-story.hw-global-nav-active .site-footer-wrap, body.single-story.hw-global-nav-active .site-top-footer-wrap, body.single-story.hw-global-nav-active .site-middle-footer-wrap, body.single-story.hw-global-nav-active .site-bottom-footer-wrap, body.single-story.hw-global-nav-active .site-footer-row-container, body.single-story.hw-global-nav-active .site-footer-row-container-inner, body.single-story.hw-global-nav-active .site-bottom-footer-inner-wrap, body.single-story footer, body.single-story .site-footer, body.single-story #colophon, body.single-story .site-footer-wrap, body.single-story .site-top-footer-wrap, body.single-story .site-middle-footer-wrap, body.single-story .site-bottom-footer-wrap, body.single-story .site-footer-row-container, body.single-story .site-footer-row-container-inner, body.single-story .site-bottom-footer-inner-wrap` |
| `HearthWriteStoryPageCSS.css:313` | 1 | body | border-top | `body.single-story #colophon, body.single-story .site-footer` |
| `HearthWriteStoryPageCSS.css:318` | 1 | body | color | `body.single-story.hw-global-nav-active footer a, body.single-story.hw-global-nav-active .site-footer a, body.single-story.hw-global-nav-active #colophon a, body.single-story footer a, body.single-story .site-footer a, body.single-story #colophon a` |
| `HearthWriteStoryPageCSS.css:327` | 1 | body | color | `body.single-story.hw-global-nav-active footer a:hover, body.single-story.hw-global-nav-active .site-footer a:hover, body.single-story.hw-global-nav-active #colophon a:hover, body.single-story footer a:hover, body.single-story .site-footer a:hover, body.single-story #colophon a:hover` |
| `HearthWriteStoryPageCSS.css:349` | 2 | body | fill, stroke | `.hw-icon svg` |
| `HearthWriteStoryPageCSS.css:541` | 3 | body | background, background-image, box-shadow | `body.single-story .hw-hero::before, body.single-story .hw-hero-overlay, body.single-story .hw-hero-progress` |
| `HearthWriteStoryPageCSS.css:549` | 1 | body | background | `body.single-story .hw-hero--dye-void .hw-hero-overlay` |
| `HearthWriteStoryPageCSS.css:559` | 2 | body | background, background-image | `body.single-story .hw-hero::after` |
| `HearthWriteStoryPageCSS.css:896` | 1 | body | color | `.hw-primary-btn` |
| `HearthWriteStoryPageCSS.css:1530` | 6 | body | background, background-color, background-image, box-shadow, border-top, border-bottom | `body.single-story .hw-hero-progress, .hw-hero-progress` |
| `HearthWriteStoryPageCSS.css:4246` | 6 | body | position, display, z-index, visibility, opacity, pointer-events | `.hw-dropdown-fixed` |
| `HearthWriteStoryPageCSS.css:4370` | 1 | body | max-width | `.hw-dropdown-fixed` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:4383` | 1 | body | pointer-events | `body.single-story .hw-story-page::before, body.single-story .hw-story-page::after, body.single-story .hw-hero::before, body.single-story .hw-hero::after, body.single-story .hw-hero-bg, body.single-story .hw-hero-overlay` |
| `HearthWriteStoryPageCSS.css:4412` | 11 | body | position, display, z-index, visibility, opacity, pointer-events, max-height, overflow, background, border, box-shadow | `.hw-dropdown-fixed` |
| `HearthWriteStoryPageCSS.css:4483` | 2 | body | padding-top, padding-bottom | `.hw-hero` |
| `HearthWriteStoryPageCSS.css:4488` | 2 | body | align-items, transform | `.hw-hero-inner` |
| `HearthWriteStoryPageCSS.css:4493` | 2 | body | position, z-index | `.hw-hero-progress` |
| `HearthWriteStoryPageCSS.css:4839` | 1 | body | padding-top | `.hw-hero` <br>@media (max-width: 900px) |
| `HearthWriteStoryPageCSS.css:4843` | 1 | body | transform | `.hw-hero-inner` <br>@media (max-width: 900px) |
| `HearthWriteStoryPageCSS.css:4849` | 2 | body | padding-top, padding-bottom | `.hw-hero` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:4854` | 1 | body | transform | `.hw-hero-inner` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:6527` | 2 | page | padding-top, padding-bottom | `.hw-story-page--quiet-stage .hw-hero` |
| `HearthWriteStoryPageCSS.css:6533` | 2 | page | align-items, transform | `.hw-story-page--quiet-stage .hw-hero-inner` |
| `HearthWriteStoryPageCSS.css:6810` | 1 | page | padding-top | `.hw-story-page--quiet-stage .hw-hero` <br>@media (max-width: 900px) |
| `HearthWriteStoryPageCSS.css:6845` | 2 | page | padding-top, padding-bottom | `.hw-story-page--quiet-stage .hw-hero` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:6850` | 1 | page | transform | `.hw-story-page--quiet-stage .hw-hero-inner` <br>@media (max-width: 720px) |

## Tabs and chapters

**Slice:** P1B-03. File: `CSS/HearthWriteStoryPageCSS.css`.

Fights the sticky underline tab bar, chapter rows (the late passes paint them as cards with `display: grid !important`), and the volume list. `.hw-tabs { overflow-y: hidden !important }` is the rule that can clip the compact clusters inside the tab bar. Guard it here. P1B-07 relies on that guard and must not guard it again. The chapter search note at line 2832 is real: `display: grid !important` on `.hw-chapter-item` overrides the UA `[hidden] { display: none }`. The keep rule below restores the hide. Do not put `:not(:where(.hw-story-page--room))` on that keep rule. After guarding the grid rules, keep a Room `[hidden]` rule with the same effect.

**Room selector:** `.hw-story-page--room .hw-tabs, .hw-story-page--room .hw-tab-panel[data-panel="chapters"]`

**This batch:** 80 rules, 286 `!important`.

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteStoryPageCSS.css:2888` | 1 | body | color | `.hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:4437` | 2 | body | overflow-y, scrollbar-width | `.hw-tabs` |
| `HearthWriteStoryPageCSS.css:4442` | 1 | body | display | `.hw-tabs::-webkit-scrollbar` |
| `HearthWriteStoryPageCSS.css:4758` | 2 | body | display, gap | `.hw-chapter-list` |
| `HearthWriteStoryPageCSS.css:4763` | 11 | body | display, grid-template-columns, align-items, gap, min-height, padding, border-radius, overflow, background, border, box-shadow | `.hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:4783` | 2 | body | transform, border-color | `.hw-chapter-item:hover` |
| `HearthWriteStoryPageCSS.css:4788` | 3 | body | display, gap, min-width | `.hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:4794` | 5 | body | color, font-size, font-weight, letter-spacing, text-transform | `.hw-chapter-number` |
| `HearthWriteStoryPageCSS.css:4802` | 7 | body | color, font-size, line-height, white-space, overflow, text-overflow, overflow-wrap | `.hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:4813` | 3 | body | color, font-size, overflow-wrap | `.hw-chapter-main small` |
| `HearthWriteStoryPageCSS.css:4819` | 7 | body | min-width, height, align-self, border-radius, background, border, color | `.hw-chapter-like-btn` |
| `HearthWriteStoryPageCSS.css:4831` | 3 | body | color, background, border-color | `.hw-chapter-like-btn:hover, .hw-chapter-like-btn.is-active` |
| `HearthWriteStoryPageCSS.css:4858` | 1 | body, split | grid-template-columns | `.hw-review-head, .hw-chapter-item` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:4863` | 1 | body, split | justify-self | `.hw-review-score, .hw-chapter-like-btn` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:4935` | 1 | body | align-items | `.hw-tab-panel[data-panel="chapters"] .hw-section-head` |
| `HearthWriteStoryPageCSS.css:4939` | 5 | body | display, align-items, flex-wrap, gap, min-width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-tools` |
| `HearthWriteStoryPageCSS.css:4947` | 3 | body | width, min-width, flex | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-tools input` |
| `HearthWriteStoryPageCSS.css:4953` | 1 | body | flex | `.hw-tab-panel[data-panel="chapters"] .hw-sort-dropdown` |
| `HearthWriteStoryPageCSS.css:4957` | 1 | body | width | `.hw-tab-panel[data-panel="chapters"] .hw-sort-button` |
| `HearthWriteStoryPageCSS.css:4961` | 2 | body | grid-template-columns, align-items | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:4966` | 1 | body | min-width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:4970` | 2 | body | white-space, overflow-wrap | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong, .hw-tab-panel[data-panel="chapters"] .hw-chapter-main small` |
| `HearthWriteStoryPageCSS.css:4977` | 2 | body | min-width, width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-tools` <br>@media (max-width: 820px) |
| `HearthWriteStoryPageCSS.css:4982` | 3 | body | width, min-width, flex | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-tools input` <br>@media (max-width: 820px) |
| `HearthWriteStoryPageCSS.css:4990` | 2 | body | width, flex | `.hw-tab-panel[data-panel="chapters"] .hw-sort-dropdown` <br>@media (max-width: 820px) |
| `HearthWriteStoryPageCSS.css:5056` | 4 | body | border-radius, padding, gap, align-items | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:5063` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:5068` | 3 | body | min-width, height, padding | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-like-btn` |
| `HearthWriteStoryPageCSS.css:5509` | 1 | body | gap | `.hw-chapter-list-volumes` |
| `HearthWriteStoryPageCSS.css:5637` | 1 | body | grid-template-columns | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:5641` | 1 | body | left | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item::before` |
| `HearthWriteStoryPageCSS.css:5700` | 1 | body | grid-template-columns | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` <br>@media (max-width: 900px) |
| `HearthWriteStoryPageCSS.css:5743` | 1 | body | overflow | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:5797` | 2 | body | border-color, box-shadow | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item[data-last-read="1"]` |
| `HearthWriteStoryPageCSS.css:5844` | 7 | body | grid-template-columns, align-items, column-gap, row-gap, padding, border-radius, background | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:5856` | 3 | body | grid-template-columns, align-items, row-gap | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:5862` | 2 | body | color, font-size | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-number` |
| `HearthWriteStoryPageCSS.css:5868` | 3 | body | font-size, line-height, font-family | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:5875` | 1 | body | color | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main small` |
| `HearthWriteStoryPageCSS.css:5943` | 5 | body | grid-template-columns, align-items, gap, min-height, padding | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:5951` | 7 | body | grid-column, display, grid-template-columns, align-items, column-gap, row-gap, min-width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:5961` | 3 | body | grid-column, font-size, letter-spacing | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-number` |
| `HearthWriteStoryPageCSS.css:5967` | 5 | body | grid-column, font-size, line-height, white-space, overflow-wrap | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:5975` | 2 | body | grid-column, white-space | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main small` |
| `HearthWriteStoryPageCSS.css:5980` | 3 | body | grid-column, min-width, text-align | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-read-state` |
| `HearthWriteStoryPageCSS.css:5986` | 1 | body | grid-column | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-like-btn` |
| `HearthWriteStoryPageCSS.css:5990` | 1 | body | grid-column | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-go` |
| `HearthWriteStoryPageCSS.css:6065` | 1 | body | grid-template-columns | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` <br>@media (max-width: 760px) |
| `HearthWriteStoryPageCSS.css:6068` | 2 | body | grid-column, justify-self | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-read-state` <br>@media (max-width: 760px) |
| `HearthWriteStoryPageCSS.css:6072` | 1 | body | grid-column | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-like-btn` <br>@media (max-width: 760px) |
| `HearthWriteStoryPageCSS.css:6075` | 1 | body | display | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-go` <br>@media (max-width: 760px) |
| `HearthWriteStoryPageCSS.css:6085` | 4 | body | grid-template-columns, min-height, padding, border-radius | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:6092` | 14 | body | grid-column, grid-row, width, height, display, align-items, justify-content, border-radius, border, color, font-size, letter-spacing, font-weight, text-transform | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-number` |
| `HearthWriteStoryPageCSS.css:6109` | 3 | body | grid-column, grid-template-columns, row-gap | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:6115` | 1 | body | font-size | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:6119` | 3 | body | display, align-items, gap | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main small` |
| `HearthWriteStoryPageCSS.css:6125` | 2 | body | font-size, color | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main small .hw-icon` |
| `HearthWriteStoryPageCSS.css:6131` | 2 | body | grid-column, min-width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-read-state` |
| `HearthWriteStoryPageCSS.css:6136` | 1 | body | grid-column | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-like-btn` |
| `HearthWriteStoryPageCSS.css:6140` | 1 | body | grid-column | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-go` |
| `HearthWriteStoryPageCSS.css:6218` | 2 | body | color, font-weight | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-read-state-last_read` |
| `HearthWriteStoryPageCSS.css:6225` | 9 | body | grid-column, grid-template-columns, column-gap, row-gap, align-items, justify-items, justify-self, width, min-width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:6237` | 3 | body | grid-column, grid-row, align-self | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-number` |
| `HearthWriteStoryPageCSS.css:6243` | 9 | body | grid-column, grid-row, justify-self, text-align, width, min-width, white-space, overflow-wrap, word-break | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:6255` | 9 | body | grid-column, grid-row, justify-self, text-align, width, min-width, white-space, overflow-wrap, word-break | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main small` |
| `HearthWriteStoryPageCSS.css:6320` | 7 | body | display, grid-template-columns, align-items, column-gap, row-gap, min-height, padding | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` |
| `HearthWriteStoryPageCSS.css:6330` | 8 | body | display, flex-direction, flex-wrap, align-items, gap, grid-column, min-width, width | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-main` |
| `HearthWriteStoryPageCSS.css:6341` | 17 | body | flex, display, align-items, justify-content, width, height, margin, border-radius, border, background, color, font-size, font-weight, letter-spacing, text-transform, grid-column, grid-row | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-number` |
| `HearthWriteStoryPageCSS.css:6361` | 6 | body | display, flex-direction, align-items, gap, min-width, flex | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-copy` |
| `HearthWriteStoryPageCSS.css:6370` | 11 | body | display, width, max-width, margin, font-size, line-height, white-space, overflow-wrap, word-break, grid-column, grid-row | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-title, .hw-tab-panel[data-panel="chapters"] .hw-chapter-main strong` |
| `HearthWriteStoryPageCSS.css:6385` | 8 | body | display, flex-direction, flex-wrap, align-items, gap, width, color, font-size | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-meta` |
| `HearthWriteStoryPageCSS.css:6396` | 6 | body | display, flex-direction, flex-wrap, align-items, gap, white-space | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-meta__item` |
| `HearthWriteStoryPageCSS.css:6405` | 3 | body | width, height, flex | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-meta__item svg` |
| `HearthWriteStoryPageCSS.css:6411` | 13 | body | display, align-items, gap, min-width, height, padding, border-radius, border, background, color, font-size, font-weight, pointer-events | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-heart-count` |
| `HearthWriteStoryPageCSS.css:6427` | 3 | body | width, height, fill | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-heart-count svg` |
| `HearthWriteStoryPageCSS.css:6433` | 1 | body | display | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-like-btn` |
| `HearthWriteStoryPageCSS.css:6438` | 1 | body | grid-template-columns | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:6442` | 1 | body | display | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-go` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:6446` | 1 | body | white-space | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-meta__item` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:6870` | 1 | body | min-height | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item` <br>@media (max-width: 720px) |

## Overview and stats

**Slice:** P1B-04. File: `CSS/HearthWriteStoryPageCSS.css`.

The base About and Stats sections (about line 2090 and line 2378) barely use `!important`. The conflicts are icon sizing inside `.hw-about-stat` and `.hw-stat-icon`, plus one achievements cleanup. Spec §3.4 retires `.hw-about-stat` tiles. Their layout rules are not `!important`, so they lose to an equal Room selector. Guard the rows below so icon `!important` cannot pin the old tiles.

**Room selector:** `.hw-story-page--room .hw-tab-panel[data-panel="overview"], .hw-story-page--room .hw-tab-panel[data-panel="stats"]`

**This batch:** 7 rules, 13 `!important`.

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteStoryPageCSS.css:2163` | 2 | body | width, height | `.hw-about-stat__icon .hw-icon` |
| `HearthWriteStoryPageCSS.css:2170` | 2 | body | width, height | `.hw-about-stat__icon .hw-icon svg` |
| `HearthWriteStoryPageCSS.css:2444` | 2 | body | width, height | `.hw-stat-icon .hw-icon` |
| `HearthWriteStoryPageCSS.css:2451` | 2 | body | width, height | `.hw-stat-icon .hw-icon svg` |
| `HearthWriteStoryPageCSS.css:2552` | 2 | body | width, height | `.hw-fan-grid .hw-stat-icon .hw-icon` |
| `HearthWriteStoryPageCSS.css:2559` | 2 | body | width, height | `.hw-fan-grid .hw-stat-icon .hw-icon svg` |
| `HearthWriteStoryPageCSS.css:4309` | 1 | body | display | `.hw-stats-side .hw-achievements` |

## Reviews and art

**Slice:** P1B-05. File: `CSS/HearthWriteStoryPageCSS.css`.

Most of the file's `!important` count sits in the review override passes from line 4499. Featured cards, review cards, and vote rows are locked there. Art masonry in the base Art section (line 3333) has no `!important`. `.hw-cover-modal`, `.hw-review-modal`, and `.hw-story-art__lightbox` are `position: fixed` at `z-index: 2147483000` without `!important` (lines 1612, 3054, 3566). P1A-09 already wraps a higher `!important` z-index in `:where(body:not(.hw-room))`, so that layer is off when the flag is on. The non-important fixed rules remain. They are portaled, so a descendant of `.hw-story-page--room` misses them. Override `.hw-cover-modal`, `.hw-review-modal`, and `[data-hw-art-lightbox]` with `body:has(.hw-story-page--room) …` in the Room sheet. No legacy guard is required for those three unless a row below already lists them.

**Room selector:** `.hw-story-page--room .hw-tab-panel[data-panel="reviews"], .hw-story-page--room .hw-story-art, .hw-story-page--room .hw-cover-modal`

**This batch:** 137 rules, 464 `!important`.

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteStoryPageCSS.css:4260` | 1 | body | box-shadow | `.hw-review-votes, .hw-featured-review-footer .hw-review-votes, .hw-review-footer .hw-review-votes` |
| `HearthWriteStoryPageCSS.css:4266` | 5 | body | background, background-color, background-image, outline, box-shadow | `.hw-featured-review-footer, .hw-review-footer` |
| `HearthWriteStoryPageCSS.css:4319` | 1 | body | display | `.hw-featured-review-card.is-active` |
| `HearthWriteStoryPageCSS.css:4323` | 1 | body | display | `.hw-featured-review-top` |
| `HearthWriteStoryPageCSS.css:4327` | 2 | body | position, transform | `.hw-featured-reviewer, .hw-featured-rating, .hw-featured-review-body, .hw-featured-review-footer` |
| `HearthWriteStoryPageCSS.css:4335` | 2 | body | position, transform | `.hw-featured-reviewer img, .hw-featured-reviewer > span` |
| `HearthWriteStoryPageCSS.css:4374` | 1 | body | grid-template-columns | `.hw-featured-review-card.is-active` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:4505` | 1 | body | display | `.hw-featured-review-card, .hw-featured-review-card.is-active` |
| `HearthWriteStoryPageCSS.css:4510` | 13 | body | display, grid-template-columns, grid-template-areas, gap, width, min-height, margin, padding, border-radius, overflow, background, border, box-shadow | `.hw-featured-review-card.is-active` |
| `HearthWriteStoryPageCSS.css:4535` | 9 | body | grid-area, display, align-items, flex-wrap, justify-content, gap, width, padding, margin | `.hw-featured-review-top` |
| `HearthWriteStoryPageCSS.css:4549` | 9 | body | display, align-items, gap, min-width, flex, max-width, padding, margin, overflow | `.hw-featured-reviewer` |
| `HearthWriteStoryPageCSS.css:4563` | 9 | body | width, height, flex, margin, padding, border-radius, overflow, background, border | `.hw-featured-reviewer img, .hw-featured-reviewer > span` |
| `HearthWriteStoryPageCSS.css:4579` | 7 | body | display, max-width, color, font-size, line-height, white-space, overflow-wrap | `.hw-featured-reviewer strong` |
| `HearthWriteStoryPageCSS.css:4591` | 4 | body | display, margin-top, color, font-size | `.hw-featured-reviewer small` |
| `HearthWriteStoryPageCSS.css:4600` | 13 | body | position, display, justify-items, align-items, gap, min-width, padding, margin, border-radius, background, border, box-shadow, flex | `.hw-featured-rating` |
| `HearthWriteStoryPageCSS.css:4619` | 3 | body | color, font-size, line-height | `.hw-featured-rating > strong` |
| `HearthWriteStoryPageCSS.css:4625` | 1 | body | font-size | `.hw-featured-rating .hw-star-text` |
| `HearthWriteStoryPageCSS.css:4630` | 8 | body | grid-area, display, width, padding, margin, background, border, box-shadow | `.hw-featured-review-body` |
| `HearthWriteStoryPageCSS.css:4644` | 11 | body | display, margin, padding, max-width, color, font-size, line-height, background, border, box-shadow, overflow-wrap | `.hw-featured-review-body p, .hw-featured-review-card p` |
| `HearthWriteStoryPageCSS.css:4665` | 1 | body | display | `.hw-featured-review-card .hw-featured-review-footer, .hw-featured-review-card .hw-review-votes` |
| `HearthWriteStoryPageCSS.css:4671` | 1 | body | margin-top | `.hw-featured-dots` |
| `HearthWriteStoryPageCSS.css:4678` | 8 | body | display, gap, padding, border-radius, background, border, box-shadow, overflow | `.hw-review-card` |
| `HearthWriteStoryPageCSS.css:4695` | 5 | body | display, grid-template-columns, align-items, gap, min-width | `.hw-review-head` |
| `HearthWriteStoryPageCSS.css:4703` | 4 | body | display, align-items, gap, min-width | `.hw-reviewer-mini` |
| `HearthWriteStoryPageCSS.css:4710` | 5 | body | width, height, flex, border-radius, overflow | `.hw-reviewer-mini img, .hw-reviewer-mini > span` |
| `HearthWriteStoryPageCSS.css:4719` | 1 | body | object-fit | `.hw-reviewer-mini img` |
| `HearthWriteStoryPageCSS.css:4723` | 4 | body | display, justify-items, gap, min-width | `.hw-review-score` |
| `HearthWriteStoryPageCSS.css:4730` | 3 | body | color, font-size, line-height | `.hw-review-score strong` |
| `HearthWriteStoryPageCSS.css:4736` | 4 | body | margin, color, line-height, overflow-wrap | `.hw-review-card p` |
| `HearthWriteStoryPageCSS.css:4743` | 1 | body | overflow-wrap | `.hw-reviewer-mini strong, .hw-reviewer-mini small` |
| `HearthWriteStoryPageCSS.css:4748` | 3 | body | background, border, box-shadow | `.hw-review-footer, .hw-review-footer .hw-review-votes` |
| `HearthWriteStoryPageCSS.css:4874` | 1 | body | overflow | `.hw-tab-panel[data-panel="reviews"] .hw-review-card` |
| `HearthWriteStoryPageCSS.css:4878` | 5 | body | display, grid-template-columns, align-items, column-gap, min-width | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:4886` | 1 | body | min-width | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini` |
| `HearthWriteStoryPageCSS.css:4890` | 1 | body | overflow | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini img, .hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini > span` |
| `HearthWriteStoryPageCSS.css:4895` | 1 | body | object-fit | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini img` |
| `HearthWriteStoryPageCSS.css:4899` | 1 | body | overflow-wrap | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini strong, .hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini small, .hw-tab-panel[data-panel="reviews"] .hw-review-card p` |
| `HearthWriteStoryPageCSS.css:4905` | 2 | body | min-width, justify-items | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:4911` | 2 | body | grid-template-areas, gap | `.hw-featured-reviews .hw-featured-review-card.is-active` |
| `HearthWriteStoryPageCSS.css:4918` | 4 | body | display, grid-template-columns, align-items, column-gap | `.hw-featured-reviews .hw-featured-review-top` |
| `HearthWriteStoryPageCSS.css:4925` | 1 | body | max-width | `.hw-featured-reviews .hw-featured-reviewer` |
| `HearthWriteStoryPageCSS.css:4929` | 2 | body | white-space, overflow-wrap | `.hw-featured-reviews .hw-featured-reviewer strong` |
| `HearthWriteStoryPageCSS.css:5001` | 3 | body | display, grid-template-columns, grid-template-areas | `.hw-featured-reviews .hw-featured-review-card.is-active` |
| `HearthWriteStoryPageCSS.css:5009` | 5 | body | display, align-items, justify-content, gap, flex-wrap | `.hw-featured-reviews .hw-featured-review-top` |
| `HearthWriteStoryPageCSS.css:5017` | 4 | body | flex, min-width, max-width, margin | `.hw-featured-reviews .hw-featured-reviewer` |
| `HearthWriteStoryPageCSS.css:5024` | 4 | body | position, margin, flex, min-width | `.hw-featured-reviews .hw-featured-rating` |
| `HearthWriteStoryPageCSS.css:5032` | 4 | body | display, align-items, justify-content, gap | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:5039` | 2 | body | flex, min-width | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini` |
| `HearthWriteStoryPageCSS.css:5044` | 3 | body | flex, min-width, padding | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:5050` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-review-score strong` |
| `HearthWriteStoryPageCSS.css:5075` | 2 | body | overflow, padding | `.hw-tab-panel[data-panel="reviews"] .hw-review-card` |
| `HearthWriteStoryPageCSS.css:5080` | 1 | body | padding-right | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:5084` | 3 | body | min-width, justify-items, text-align | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:5090` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-review-score strong` |
| `HearthWriteStoryPageCSS.css:5095` | 3 | body | justify-content, letter-spacing, font-size | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:5101` | 1 | body | padding-left | `.hw-tab-panel[data-panel="reviews"] .hw-review-card p, .hw-tab-panel[data-panel="reviews"] .hw-review-footer` |
| `HearthWriteStoryPageCSS.css:5111` | 5 | body | padding, border-radius, overflow, background, border | `.hw-tab-panel[data-panel="reviews"] .hw-review-card` |
| `HearthWriteStoryPageCSS.css:5121` | 3 | body | display, grid-template-columns, gap | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:5127` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini strong` |
| `HearthWriteStoryPageCSS.css:5132` | 3 | body | margin-top, font-size, color | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini small` |
| `HearthWriteStoryPageCSS.css:5138` | 4 | body | margin, padding, color, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-review-card p` |
| `HearthWriteStoryPageCSS.css:5145` | 6 | body | margin-top, padding, border-top, display, align-items, gap | `.hw-tab-panel[data-panel="reviews"] .hw-review-footer` |
| `HearthWriteStoryPageCSS.css:5154` | 3 | body | color, font-size, font-weight | `.hw-tab-panel[data-panel="reviews"] .hw-review-footer > span` |
| `HearthWriteStoryPageCSS.css:5160` | 10 | body | display, flex-direction, align-items, gap, padding, margin, background, border, border-radius, box-shadow | `.hw-tab-panel[data-panel="reviews"] .hw-review-footer .hw-review-votes` |
| `HearthWriteStoryPageCSS.css:5174` | 5 | body | padding, overflow, border-radius, border, background | `.hw-featured-reviews .hw-featured-review-card` |
| `HearthWriteStoryPageCSS.css:5185` | 1 | body | overflow | `.hw-featured-reviews .hw-featured-review-card:has(.hw-flair-avatar.hw-cosmetic-pack), .hw-featured-reviews .hw-featured-layout:has(.hw-flair-avatar.hw-cosmetic-pack), .hw-featured-reviews .hw-featured-profile:has(.hw-flair-avatar.hw-cosmetic-pack)` |
| `HearthWriteStoryPageCSS.css:5191` | 10 | body | display, align-items, gap, padding, border-bottom, color, text-transform, letter-spacing, font-weight, font-size | `.hw-featured-reviews .hw-featured-kicker` |
| `HearthWriteStoryPageCSS.css:5204` | 4 | body | display, grid-template-columns, gap, padding | `.hw-featured-reviews .hw-featured-layout` |
| `HearthWriteStoryPageCSS.css:5211` | 8 | body | display, justify-items, text-align, gap, padding, border-radius, background, border | `.hw-featured-reviews .hw-featured-profile` |
| `HearthWriteStoryPageCSS.css:5223` | 6 | body | width, height, border-radius, overflow, border, object-fit | `.hw-featured-reviews .hw-featured-profile > img, .hw-featured-reviews .hw-featured-profile .hw-flair-avatar > img.hw-profile__avatar, .hw-featured-reviews .hw-featured-profile-fallback` |
| `HearthWriteStoryPageCSS.css:5234` | 1 | body | border | `.hw-featured-reviews .hw-featured-profile .hw-flair-avatar.hw-cosmetic-pack > img.hw-profile__avatar` |
| `HearthWriteStoryPageCSS.css:5238` | 7 | body | width, height, max-width, border-radius, overflow, border, object-fit | `.hw-featured-reviews .hw-featured-profile .hw-cosmetic-frame, .hw-featured-reviews .hw-featured-profile .hw-cosmetic-frame__img, .hw-featured-reviews .hw-featured-profile .hw-cosmetic-badge, .hw-featured-reviews .hw-featured-profile .hw-cosmetic-badge__img` |
| `HearthWriteStoryPageCSS.css:5251` | 5 | body | width, height, display, align-items, justify-content | `.hw-featured-reviews .hw-featured-profile .hw-cosmetic-badge` |
| `HearthWriteStoryPageCSS.css:5259` | 2 | body | width, height | `.hw-featured-reviews .hw-featured-profile .hw-cosmetic-badge__img` |
| `HearthWriteStoryPageCSS.css:5264` | 5 | body | display, align-items, justify-content, color, background | `.hw-featured-reviews .hw-featured-profile-fallback` |
| `HearthWriteStoryPageCSS.css:5272` | 4 | body | min-width, display, align-content, gap | `.hw-featured-reviews .hw-featured-main` |
| `HearthWriteStoryPageCSS.css:5279` | 2 | body | color, font-size | `.hw-featured-reviews .hw-featured-stars` |
| `HearthWriteStoryPageCSS.css:5284` | 5 | body | margin, color, font-size, line-height, font-family | `.hw-featured-reviews .hw-featured-quote` |
| `HearthWriteStoryPageCSS.css:5292` | 3 | body | margin, color, line-height | `.hw-featured-reviews .hw-featured-detail` |
| `HearthWriteStoryPageCSS.css:5298` | 7 | body | display, gap, align-content, padding, border-radius, background, border | `.hw-featured-reviews .hw-featured-breakdown` |
| `HearthWriteStoryPageCSS.css:5308` | 5 | body | margin, color, text-transform, letter-spacing, font-size | `.hw-featured-reviews .hw-featured-breakdown h4` |
| `HearthWriteStoryPageCSS.css:5316` | 6 | body | display, align-items, justify-content, gap, color, font-size | `.hw-featured-reviews .hw-featured-breakdown > div` |
| `HearthWriteStoryPageCSS.css:5325` | 2 | body | letter-spacing, font-size | `.hw-featured-reviews .hw-featured-breakdown .hw-star-text` |
| `HearthWriteStoryPageCSS.css:5330` | 8 | body | display, align-items, justify-content, gap, padding, margin, border-top, background | `.hw-featured-reviews .hw-featured-review-footer` |
| `HearthWriteStoryPageCSS.css:5341` | 4 | body | display, align-items, gap, flex-wrap | `.hw-featured-reviews .hw-featured-helpful` |
| `HearthWriteStoryPageCSS.css:5348` | 3 | body | color, font-size, font-weight | `.hw-featured-reviews .hw-featured-helpful > span` |
| `HearthWriteStoryPageCSS.css:5354` | 4 | body | display, flex-direction, align-items, gap | `.hw-featured-reviews .hw-featured-review-card .hw-review-votes` |
| `HearthWriteStoryPageCSS.css:5361` | 7 | body | min-height, padding, border-radius, border, color, background, font-weight | `.hw-featured-reviews .hw-featured-view-all` |
| `HearthWriteStoryPageCSS.css:5372` | 1 | body | grid-template-columns | `.hw-featured-reviews .hw-featured-layout` <br>@media (max-width: 1120px) |
| `HearthWriteStoryPageCSS.css:5382` | 1 | body | display | `.hw-featured-reviews .hw-featured-review-card.is-active` |
| `HearthWriteStoryPageCSS.css:5386` | 3 | body | position, width, max-width | `.hw-featured-reviews .hw-featured-kicker, .hw-featured-reviews .hw-featured-layout, .hw-featured-reviews .hw-featured-review-footer` |
| `HearthWriteStoryPageCSS.css:5394` | 2 | body | justify-content, white-space | `.hw-featured-reviews .hw-featured-kicker` |
| `HearthWriteStoryPageCSS.css:5399` | 2 | body | white-space, letter-spacing | `.hw-featured-reviews .hw-featured-kicker span` |
| `HearthWriteStoryPageCSS.css:5404` | 2 | body | display, flex-wrap | `.hw-featured-reviews .hw-featured-review-footer` |
| `HearthWriteStoryPageCSS.css:5409` | 2 | body | margin-left, white-space | `.hw-featured-reviews .hw-featured-view-all` |
| `HearthWriteStoryPageCSS.css:5414` | 5 | body | margin-top, color, font-style, font-size, line-height | `.hw-featured-reviews .hw-featured-profile em` |
| `HearthWriteStoryPageCSS.css:5423` | 1 | body | min-width | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini > div` |
| `HearthWriteStoryPageCSS.css:5427` | 7 | body | display, margin-top, color, font-style, font-size, line-height, overflow-wrap | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini em` |
| `HearthWriteStoryPageCSS.css:5437` | 1 | body | margin-top | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini small` |
| `HearthWriteStoryPageCSS.css:5441` | 2 | body | align-content, padding-top | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:5446` | 1 | body | justify-content | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:5672` | 1 | body | grid-template-columns | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:5676` | 2 | body | justify-items, text-align | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:5681` | 1 | body | justify-content | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:5803` | 1 | body | grid-template-columns | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:5807` | 3 | body | min-width, justify-items, text-align | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:5814` | 1 | body | justify-content | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:5901` | 2 | body | border-radius, padding | `.hw-tab-panel[data-panel="reviews"] .hw-review-card` |
| `HearthWriteStoryPageCSS.css:5906` | 2 | body | grid-template-columns, align-items | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:5911` | 6 | body | order, min-width, justify-items, text-align, align-content, gap | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:5920` | 1 | body | justify-content | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:5924` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-review-score strong` |
| `HearthWriteStoryPageCSS.css:5995` | 2 | body | border-radius, padding | `.hw-tab-panel[data-panel="reviews"] .hw-review-card` |
| `HearthWriteStoryPageCSS.css:6000` | 6 | body | display, grid-template-columns, align-items, gap, padding-bottom, border-bottom | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:6009` | 2 | body | align-items, gap | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini` |
| `HearthWriteStoryPageCSS.css:6014` | 3 | body | width, height, flex | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini img, .hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini > span` |
| `HearthWriteStoryPageCSS.css:6021` | 5 | body | display, align-items, flex-wrap, gap, font-size | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini strong` |
| `HearthWriteStoryPageCSS.css:6029` | 1 | body | margin-left | `.hw-tab-panel[data-panel="reviews"] .hw-review-verified` |
| `HearthWriteStoryPageCSS.css:6033` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini em, .hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini small` |
| `HearthWriteStoryPageCSS.css:6039` | 4 | body | min-width, justify-items, text-align, gap | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:6046` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-review-score strong` |
| `HearthWriteStoryPageCSS.css:6051` | 1 | body | justify-content | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:6055` | 1 | body | margin | `.hw-tab-panel[data-panel="reviews"] .hw-review-card p` |
| `HearthWriteStoryPageCSS.css:6059` | 2 | body | margin-top, padding-top | `.hw-tab-panel[data-panel="reviews"] .hw-review-footer` |
| `HearthWriteStoryPageCSS.css:6145` | 1 | body | align-items | `.hw-review-controls` |
| `HearthWriteStoryPageCSS.css:6209` | 1 | body | display | `.hw-review-controls label` |
| `HearthWriteStoryPageCSS.css:6213` | 1 | body | margin-top | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini em` |
| `HearthWriteStoryPageCSS.css:6268` | 2 | body | padding, border-radius | `.hw-tab-panel[data-panel="reviews"] .hw-review-card` |
| `HearthWriteStoryPageCSS.css:6273` | 4 | body | display, align-items, justify-content, gap | `.hw-tab-panel[data-panel="reviews"] .hw-review-head` |
| `HearthWriteStoryPageCSS.css:6280` | 1 | body | align-items | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini` |
| `HearthWriteStoryPageCSS.css:6284` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini strong` |
| `HearthWriteStoryPageCSS.css:6289` | 2 | body | font-size, line-height | `.hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini em, .hw-tab-panel[data-panel="reviews"] .hw-reviewer-mini small` |
| `HearthWriteStoryPageCSS.css:6295` | 8 | body | display, flex-direction, align-items, justify-content, gap, min-width, text-align, margin-top | `.hw-tab-panel[data-panel="reviews"] .hw-review-score` |
| `HearthWriteStoryPageCSS.css:6306` | 2 | body | order, justify-content | `.hw-tab-panel[data-panel="reviews"] .hw-review-score .hw-star-text` |
| `HearthWriteStoryPageCSS.css:6311` | 3 | body | font-size, line-height, order | `.hw-tab-panel[data-panel="reviews"] .hw-review-score strong` |
| `HearthWriteStoryPageCSS.css:6474` | 2 | body | gap, padding | `.hw-featured-reviews .hw-featured-layout` <br>@media (max-width: 720px) |
| `HearthWriteStoryPageCSS.css:6479` | 1 | body | padding | `.hw-featured-reviews .hw-featured-profile` <br>@media (max-width: 720px) |

## Community (story stylesheet)

**Slice:** P1B-06. File: `CSS/HearthWriteStoryPageCSS.css`.

These rules exist to beat absolute positioning from `HearthWriteCommunity.css` on the story tab (`compact => true` in `HearthWriteStoryHeroRender.php`). The tab root is `hw-community hw-community--polished hw-community--compact`. It does not get `hw-community--story` (that class is the full board, `!$compact`). `data-panel="community"` occurs only on the story page. Guard these so they do not lock the story tab after the Room sheet. Leave community pages, the full `--story` board, and Suggestions alone.

**Room selector:** `.hw-story-page--room .hw-tab-panel[data-panel="community"] .hw-community--compact`

**This batch:** 6 rules, 30 `!important`.

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteStoryPageCSS.css:3942` | 5 | body | display, flex-direction, align-items, gap, position | `.hw-tab-panel[data-panel="community"] .hw-community--compact.hw-community--polished` |
| `HearthWriteStoryPageCSS.css:3951` | 9 | body | position, inset, top, left, right, bottom, transform, float, clear | `.hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__hero, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__stage, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__pulse, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__trustbar, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__list-wrap, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__composer, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__title, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__lede, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__links, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__rep, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__hero-copy` |
| `HearthWriteStoryPageCSS.css:3973` | 7 | body | position, display, flex-direction, min-height, height, align-items, justify-content | `.hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__hero` |
| `HearthWriteStoryPageCSS.css:3983` | 4 | body | position, display, flex-direction, gap | `.hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__hero-copy` |
| `HearthWriteStoryPageCSS.css:3990` | 3 | body | display, flex-direction, gap | `.hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__stage` |
| `HearthWriteStoryPageCSS.css:3996` | 2 | body | display, grid-template-columns | `.hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__pulse` |

## Community (community stylesheet)

**Slice:** P1B-06. File: `CSS/HearthWriteCommunity.css` (883 `!important` in the whole file).

Only rules that match the story tab are listed. A rule matches when at least one comma-separated selector can match inside `.hw-tab-panel[data-panel="community"] .hw-community.hw-community--polished.hw-community--compact`.

Excluded, because they do not match that tab: `.hw-communities-explore`, `.hw-cex__*`, `body.hw-communities-page`, `.hw-communities-hub`, `.hw-profile__*`, `.hw-community--story` (full board), `.hw-community--space`, `.hw-community--thread`, and `:not(.hw-community--compact)`. Those stay as they are. P1B-06's acceptance is that `/communities/` does not change.

`.hw-community--compact` is shared with other compact hosts. Use the `shared` guard, not a `.hw-story-page` prefix. A `split` mark means the selector list also names a host that is not the story tab (the hub, explore, or the full `--space` board). Putting the `shared` guard on the whole rule leaves those hosts alone, because they are not inside a document that contains `.hw-story-page--room`. Do not delete the other selectors.

**This batch:** 112 rules, 381 `!important`.

**Room selector:** `.hw-story-page--room .hw-tab-panel[data-panel="community"] .hw-community--compact`

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteCommunity.css:27` | 3 | shared, split | display, color, text-align | `.hw-community, .hw-communities-hub` |
| `HearthWriteCommunity.css:51` | 7 | shared | display, flex-direction, align-items, gap, margin, padding, position | `.hw-community__header, .hw-community__hero-copy` |
| `HearthWriteCommunity.css:64` | 2 | shared | margin, padding | `.hw-community__hero` |
| `HearthWriteCommunity.css:122` | 3 | shared | margin, font-size, color | `.hw-community__kicker` |
| `HearthWriteCommunity.css:131` | 3 | shared | display, margin, padding | `.hw-community__trustbar` |
| `HearthWriteCommunity.css:145` | 3 | shared | margin, font-size, color | `.hw-community__trustbar .hw-community__rep` |
| `HearthWriteCommunity.css:152` | 4 | shared | color, font-size, font-weight, text-decoration | `.hw-community__trust-link` |
| `HearthWriteCommunity.css:164` | 1 | shared | font-size | `.hw-community--compact .hw-community__title` |
| `HearthWriteCommunity.css:168` | 7 | shared, split | position, margin, line-height, color, font-family, font-size, transform | `.hw-community__title, .hw-community__header h2, .hw-community__hero-copy .hw-community__title, .hw-community__topic-heading, .hw-community__form-title, .hw-communities-hub h1, .hw-communities-hub h2` |
| `HearthWriteCommunity.css:184` | 1 | shared | font-size | `.hw-community--compact .hw-community__title, .hw-community__hero-copy .hw-community__title` |
| `HearthWriteCommunity.css:189` | 6 | shared, split | position, margin, color, line-height, opacity, transform | `.hw-community__lede, .hw-community__links, .hw-community__rep, .hw-community__hint, .hw-community__empty, .hw-community__author, .hw-community__topic-meta, .hw-community__thread-label, .hw-community__copy, .hw-community__reply-target, .hw-communities-hub > p, .hw-communities-hub li` |
| `HearthWriteCommunity.css:209` | 1 | shared | color | `.hw-community__lede, .hw-community__empty, .hw-community__hint` |
| `HearthWriteCommunity.css:215` | 1 | shared | display | `.hw-community__links` |
| `HearthWriteCommunity.css:222` | 1 | shared, split | color | `.hw-community__links a, .hw-community__topic-main a, .hw-communities-hub a` |
| `HearthWriteCommunity.css:233` | 7 | shared | list-style, margin, padding, display, flex-direction, gap, position | `.hw-community__topics, .hw-community__replies` |
| `HearthWriteCommunity.css:251` | 2 | shared | margin, padding-left | `.hw-community__replies--nested` |
| `HearthWriteCommunity.css:257` | 10 | shared | display, grid-template-columns, gap, align-items, padding, margin, border, border-radius, background, position | `.hw-community__topic-row, .hw-community__post` |
| `HearthWriteCommunity.css:272` | 1 | shared | border-color | `.hw-community__topic-row.is-hot` |
| `HearthWriteCommunity.css:279` | 4 | shared | margin, font-size, line-height, color | `.hw-community__topic-preview` |
| `HearthWriteCommunity.css:286` | 1 | shared | text-decoration | `.hw-community__topic-title` |
| `HearthWriteCommunity.css:290` | 3 | shared | color, font-size, font-weight | `.hw-community__topic-title strong` |
| `HearthWriteCommunity.css:296` | 5 | shared | display, flex-wrap, gap, align-items, font-size | `.hw-community__topic-meta` |
| `HearthWriteCommunity.css:304` | 1 | shared | color | `.hw-community__tag` |
| `HearthWriteCommunity.css:319` | 1 | shared | margin-left | `.hw-community__reply` |
| `HearthWriteCommunity.css:323` | 3 | shared | border-color, padding, margin-bottom | `.hw-community__post--op` |
| `HearthWriteCommunity.css:329` | 2 | shared | margin, padding-left | `.hw-community__replies--nested` |
| `HearthWriteCommunity.css:335` | 4 | shared | display, flex-direction, gap, position | `.hw-community__topic-main, .hw-community__post-body` |
| `HearthWriteCommunity.css:344` | 3 | shared | font-size, color, font-weight | `.hw-community__thread-label` |
| `HearthWriteCommunity.css:352` | 1 | shared | color | `.hw-community__copy` |
| `HearthWriteCommunity.css:365` | 1 | shared | color | `.hw-community-votes__btn` |
| `HearthWriteCommunity.css:376` | 1 | shared | color | `.hw-community-votes__btn.is-active, .hw-community-votes__btn:hover` |
| `HearthWriteCommunity.css:381` | 1 | shared | color | `.hw-community-votes__score` |
| `HearthWriteCommunity.css:450` | 1 | shared | color | `.hw-community-react__btn` |
| `HearthWriteCommunity.css:470` | 1 | shared | color | `.hw-community-react__btn em` |
| `HearthWriteCommunity.css:476` | 1 | shared | color | `.hw-community__reply-to:not(.hw-btn)` |
| `HearthWriteCommunity.css:493` | 8 | shared | display, gap, margin-top, padding, border, border-radius, background, position | `.hw-community__new-topic, .hw-community__reply-form, .hw-community__composer` |
| `HearthWriteCommunity.css:507` | 4 | shared | display, gap, font-size, color | `.hw-community__new-topic label, .hw-community__reply-form label` |
| `HearthWriteCommunity.css:515` | 3 | shared | background, border, color | `.hw-community__new-topic input, .hw-community__new-topic textarea, .hw-community__new-topic select, .hw-community__reply-form textarea` |
| `HearthWriteCommunity.css:530` | 1 | shared | color | `.hw-community__new-topic input::placeholder, .hw-community__new-topic textarea::placeholder, .hw-community__reply-form textarea::placeholder` |
| `HearthWriteCommunity.css:536` | 3 | shared | background, border, color | `.hw-community__new-topic button:not(.hw-btn), .hw-community__reply-form button[type="submit"]:not(.hw-btn)` |
| `HearthWriteCommunity.css:561` | 1 | shared | color | `.hw-community__reply-cancel:not(.hw-btn)` |
| `HearthWriteCommunity.css:578` | 1 | shared | color | `.hw-community__report:not(.hw-btn), .hw-community__mod:not(.hw-btn)` |
| `HearthWriteCommunity.css:590` | 1 | shared | color | `.hw-community__mod:not(.hw-btn)` |
| `HearthWriteCommunity.css:646` | 2 | shared | color, text-decoration | `.hw-community__tag-chip` |
| `HearthWriteCommunity.css:658` | 1 | shared | color | `.hw-community__tag-chip.is-active, .hw-community__tag-chip:hover` |
| `HearthWriteCommunity.css:665` | 1 | shared | color | `.hw-community__tag` |
| `HearthWriteCommunity.css:674` | 3 | shared | background, border, color | `.hw-community__new-topic select` |
| `HearthWriteCommunity.css:1177` | 10 | shared | list-style, margin, padding, display, flex-wrap, gap, width, background, border, border-radius | `.hw-community__pulse` |
| `HearthWriteCommunity.css:1190` | 8 | shared | display, flex-direction, gap, min-width, padding, border-radius, border, background | `.hw-community__pulse-chip, .hw-community__pulse li` |
| `HearthWriteCommunity.css:1203` | 4 | shared | font-size, font-weight, color, line-height | `.hw-community__pulse strong` |
| `HearthWriteCommunity.css:1210` | 4 | shared | font-size, letter-spacing, text-transform, color | `.hw-community__pulse span` |
| `HearthWriteCommunity.css:1217` | 2 | shared | min-width, flex | `.hw-community__pulse-hot` |
| `HearthWriteCommunity.css:1222` | 6 | shared | color, text-decoration, font-size, font-weight, text-transform, letter-spacing | `.hw-community__pulse-hot a` |
| `HearthWriteCommunity.css:1231` | 1 | shared | text-decoration | `.hw-community__pulse-hot a:hover, .hw-community__pulse-hot a:focus-visible` |
| `HearthWriteCommunity.css:1236` | 3 | shared | color, font-weight, text-decoration | `.hw-community__cta-primary:not(.hw-btn)` |
| `HearthWriteCommunity.css:1250` | 2 | shared | color, text-decoration | `.hw-community__cta-primary:not(.hw-btn):hover, .hw-community__cta-primary:not(.hw-btn):focus-visible` |
| `HearthWriteCommunity.css:1257` | 3 | shared | color, font-weight, text-decoration | `.hw-community__cta-ghost:not(.hw-btn)` |
| `HearthWriteCommunity.css:1270` | 1 | shared | color | `.hw-community__cta-ghost:not(.hw-btn):hover, .hw-community__cta-ghost:not(.hw-btn):focus-visible` |
| `HearthWriteCommunity.css:1281` | 6 | shared | text-align, padding, border-radius, border, background, margin | `.hw-community__empty-state` |
| `HearthWriteCommunity.css:1290` | 6 | shared | margin, font-size, font-weight, letter-spacing, text-transform, color | `.hw-community__empty-kicker` |
| `HearthWriteCommunity.css:1299` | 1 | shared | margin | `.hw-community__empty-cta` |
| `HearthWriteCommunity.css:1403` | 2 | shared | color, text-decoration | `.hw-community__tag-chip` |
| `HearthWriteCommunity.css:1417` | 1 | shared | color | `.hw-community__tag-chip.is-active, .hw-community__tag-chip:hover` |
| `HearthWriteCommunity.css:1425` | 1 | shared, split | padding | `.hw-community__hero, .hw-cex__hero` |
| `HearthWriteCommunity.css:1906` | 2 | shared | min-height, align-items | `.hw-community--compact.hw-community--polished .hw-community__hero, .hw-community--compact .hw-community__hero` |
| `HearthWriteCommunity.css:1923` | 4 | shared | min-width, padding, background, border-color | `.hw-community--polished .hw-community__pulse-chip` |
| `HearthWriteCommunity.css:1930` | 3 | shared | grid-template-columns, padding, border-radius | `.hw-community--polished .hw-community__topic-row` |
| `HearthWriteCommunity.css:1936` | 2 | shared | font-family, font-size | `.hw-community--polished .hw-community__topic-title strong` |
| `HearthWriteCommunity.css:1946` | 6 | shared | display, flex-direction, align-items, gap, position, max-width | `.hw-tab-panel[data-panel="community"] .hw-community--compact.hw-community--polished, .hw-community--compact.hw-community--polished` |
| `HearthWriteCommunity.css:1961` | 13 | shared | position, inset, top, right, bottom, left, float, clear, transform, width, max-width, margin-left, margin-right | `.hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__hero, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__stage, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__pulse, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__trustbar, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__list-wrap, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__composer, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__hero-copy, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__title, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__lede, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__links, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__kicker, .hw-tab-panel[data-panel="community"] .hw-community--compact .hw-community__rep` |
| `HearthWriteCommunity.css:1988` | 10 | shared | display, flex-direction, align-items, justify-content, position, margin, min-height, height, padding, overflow | `.hw-community--compact.hw-community--polished .hw-community__hero, .hw-community--compact.hw-community--polished .hw-community__hero--quiet, .hw-community--compact.hw-community--polished .hw-community__intro` |
| `HearthWriteCommunity.css:2012` | 1 | shared | display | `.hw-community--compact.hw-community--polished .hw-community__hero-media, .hw-community--compact.hw-community--polished .hw-community__hero-veil, .hw-community--compact.hw-community--polished .hw-community__hero-grain` |
| `HearthWriteCommunity.css:2018` | 2 | shared | position, inset | `.hw-community--compact.hw-community--polished .hw-community__intro-glow` |
| `HearthWriteCommunity.css:2028` | 10 | shared | display, flex-direction, align-items, gap, position, z-index, max-width, width, margin, padding | `.hw-community--compact.hw-community--polished .hw-community__hero-copy` |
| `HearthWriteCommunity.css:2041` | 4 | shared | display, margin, color, letter-spacing | `.hw-community--compact.hw-community--polished .hw-community__kicker` |
| `HearthWriteCommunity.css:2048` | 4 | shared | display, margin, font-size, line-height | `.hw-community--compact.hw-community--polished .hw-community__title` |
| `HearthWriteCommunity.css:2057` | 6 | shared | display, margin, color, font-size, line-height, font-style | `.hw-community--compact.hw-community--polished .hw-community__lede` |
| `HearthWriteCommunity.css:2067` | 4 | shared | display, flex-wrap, gap, margin | `.hw-community--compact.hw-community--polished .hw-community__links` |
| `HearthWriteCommunity.css:2074` | 1 | shared | font-size | `.hw-community--compact.hw-community--polished .hw-community__cta-primary, .hw-community--compact.hw-community--polished .hw-community__cta-ghost` |
| `HearthWriteCommunity.css:2081` | 9 | shared | display, flex-direction, align-items, gap, position, z-index, margin, padding, width | `.hw-community--compact.hw-community--polished .hw-community__stage` |
| `HearthWriteCommunity.css:2093` | 9 | shared | display, grid-template-columns, gap, margin, padding, list-style, width, background, border | `.hw-community--compact.hw-community--polished .hw-community__pulse` |
| `HearthWriteCommunity.css:2105` | 10 | shared | display, flex-direction, gap, position, min-width, margin, padding, border-radius, border, background | `.hw-community--compact.hw-community--polished .hw-community__pulse-chip, .hw-community--compact.hw-community--polished .hw-community__pulse > li` |
| `HearthWriteCommunity.css:2122` | 4 | shared | font-family, font-size, color, line-height | `.hw-community--compact.hw-community--polished .hw-community__pulse-chip strong` |
| `HearthWriteCommunity.css:2129` | 5 | shared | display, font-size, letter-spacing, text-transform, color | `.hw-community--compact.hw-community--polished .hw-community__pulse-chip span` |
| `HearthWriteCommunity.css:2141` | 4 | shared | color, font-family, font-size, line-height | `.hw-community--compact.hw-community--polished .hw-community__pulse-hot a` |
| `HearthWriteCommunity.css:2148` | 10 | shared | display, flex-direction, flex-wrap, align-items, justify-content, gap, margin, color, font-size, font-weight | `.hw-community--compact.hw-community--polished .hw-community__trustbar` |
| `HearthWriteCommunity.css:2164` | 1 | shared | color | `.hw-community--compact.hw-community--polished .hw-community__trustbar .hw-community__rep, .hw-community--compact.hw-community--polished .hw-community__trustbar *` |
| `HearthWriteCommunity.css:2169` | 2 | shared | display, margin | `.hw-community--compact.hw-community--polished .hw-community__list-wrap` |
| `HearthWriteCommunity.css:2189` | 4 | shared | margin, font-family, font-size, color | `.hw-community--compact.hw-community--polished .hw-community__section-title` |
| `HearthWriteCommunity.css:2202` | 2 | shared | color, text-decoration | `.hw-community--compact.hw-community--polished .hw-community__tag-chip` |
| `HearthWriteCommunity.css:2213` | 1 | shared | color | `.hw-community--compact.hw-community--polished .hw-community__tag-chip.is-active, .hw-community--compact.hw-community--polished .hw-community__tag-chip:hover` |
| `HearthWriteCommunity.css:2220` | 5 | shared | display, gap, margin, padding, list-style | `.hw-community--compact.hw-community--polished .hw-community__topics` |
| `HearthWriteCommunity.css:2228` | 3 | shared | margin, border, background | `.hw-community--compact.hw-community--polished .hw-community__topic-row` |
| `HearthWriteCommunity.css:2237` | 1 | shared | border-color | `.hw-community--compact.hw-community--polished .hw-community__topic-row:hover` |
| `HearthWriteCommunity.css:2242` | 1 | shared | border-color | `.hw-community--compact.hw-community--polished .hw-community__topic-row.is-hot` |
| `HearthWriteCommunity.css:2249` | 4 | shared | margin, color, font-size, line-height | `.hw-community--compact.hw-community--polished .hw-community__topic-preview` |
| `HearthWriteCommunity.css:2256` | 4 | shared | margin-top, gap, color, font-size | `.hw-community--compact.hw-community--polished .hw-community__topic-meta` |
| `HearthWriteCommunity.css:2263` | 5 | shared | margin, border-radius, border, border-style, background | `.hw-community--compact.hw-community--polished .hw-community__empty-state` |
| `HearthWriteCommunity.css:2271` | 2 | shared | font-style, font-family | `.hw-community--compact.hw-community--polished .hw-community__empty, .hw-community--compact.hw-community--polished .hw-community__empty-kicker` |
| `HearthWriteCommunity.css:2277` | 6 | shared | color, font-family, font-size, letter-spacing, text-transform, font-weight | `.hw-community--compact.hw-community--polished .hw-community__empty-kicker` |
| `HearthWriteCommunity.css:2286` | 3 | shared | color, font-size, line-height | `.hw-community--compact.hw-community--polished .hw-community__empty` |
| `HearthWriteCommunity.css:2292` | 4 | shared | background, border, color, caret-color | `.hw-community--compact.hw-community--polished .hw-community__new-topic textarea, .hw-community--compact.hw-community--polished .hw-community__new-topic input, .hw-community--compact.hw-community--polished .hw-community__new-topic select` |
| `HearthWriteCommunity.css:2309` | 1 | shared | color | `.hw-community--compact.hw-community--polished .hw-community__new-topic label` |
| `HearthWriteCommunity.css:2313` | 5 | shared | display, margin, border-radius, border, background | `.hw-community--compact.hw-community--polished .hw-community__composer--new` |
| `HearthWriteCommunity.css:2323` | 2 | shared | font-size, color | `.hw-community--compact.hw-community--polished .hw-community__form-title` |
| `HearthWriteCommunity.css:2335` | 1 | shared | grid-template-columns | `.hw-community--compact.hw-community--polished .hw-community__pulse` |
| `HearthWriteCommunity.css:2532` | 4 | shared | margin, font-size, font-weight, color | `.hw-community__rail-title` |
| `HearthWriteCommunity.css:2576` | 2 | shared | text-decoration, color | `.hw-community__member-link` |
| `HearthWriteCommunity.css:2692` | 1 | shared | display | `.hw-community__members-modal[hidden]` |
| `HearthWriteCommunity.css:2726` | 4 | shared | margin, font-size, font-weight, color | `.hw-community__members-modal__head h3` |
| `HearthWriteCommunity.css:3278` | 1 | shared, split | color | `.hw-community--space .hw-community__kicker, .hw-community--polished .hw-community__kicker` |
| `HearthWriteCommunity.css:3283` | 2 | shared | background, border-color | `.hw-community--polished .hw-community__pulse-chip` |

## Boost and Trust

**Slice:** P1B-06. Spec §9 names `HearthWriteStoryBoost.css`, `HearthWriteStoryTrust.css`, and `HearthWriteStoryAdsMock.css`.

**Boost.** `HearthWriteStoryBoost.css` has no `!important`. Selectors are `.hw-story-page .hw-story-boost` (and descendants), enqueued at priority 40 on singular story only. A Room selector `.hw-story-page--room .hw-story-boost` printed after `kchw-hw-story-page` wins. Do not guard this file.

**Ads mock.** `HearthWriteStoryAdsMock.css` has no `!important`. It loads only with `body.hw-story-ads-mock`. Do not guard it. Confirm the mock cards still sit in the rail when that body class is on.

**Trust.** The report panel portals to `body`. An ancestor guard on `.hw-story-page` would miss `.hw-trust-report-panel--portal`. The sheet loads only on singular story. Guard with `body`.

**Room selector:** `.hw-story-page--room .hw-trust-report-panel`, and `body:has(.hw-story-page--room) .hw-trust-report-panel--portal` for the portaled node.

| Rule | !important | Guard | Properties | Selector |
|---|---:|---|---|---|
| `HearthWriteStoryTrust.css:115` | 9 | body | position, z-index, display, max-width, max-height, overflow, visibility, opacity, pointer-events | `.hw-trust-report-panel--portal` |

## Compact bar

**Slice:** P1B-07. The legacy sheet has no `position: sticky` and no phone pinned bar. The compact bar and the phone bar are new markup.

P1B-07's file list does not include `HearthWriteStoryPageCSS.css`. It does not need a new guard batch if the earlier slices guard the rows below. Do not guard them twice.

| Rule | Why it fights the bar | Guarded in |
|---|---|---|
| `HearthWriteStoryPageCSS.css:4437` `.hw-tabs { overflow-y: hidden !important }` | Clips clusters inside the 64px tab bar | P1B-03 (tabs batch) |
| `HearthWriteStoryPageCSS.css:4442` `.hw-tabs::-webkit-scrollbar` | Hides the tab scroller the phone tab row still uses | P1B-03 |
| `HearthWriteStoryPageCSS.css:4246` and `:4412` `.hw-dropdown-fixed` at `z-index: 2147483647 !important` | Paints over the bar and the phone pinned bar | P1B-02 (hero batch) |
| `HearthWriteStoryTrust.css` `.hw-trust-report-panel--portal` at the same z-index | Paints over the bar while the report panel is open. That is correct for a modal layer. Room restyle still cannot beat `!important` until P1B-06 guards it. | P1B-06 |

The phone bar's `bottom: var(--hw-phone-tab-h)` fight, if any, is in the phone-nav sheet (P1A-05), not in the story sheet.

## Kept on purpose

These `!important` rules match the Room page and must stay in effect when the flag is on. Do not add `:not(:where(.hw-story-page--room))`.

### Reduced motion

Spec §8 removes transitions under `prefers-reduced-motion`. Guarding these would allow Room transitions to run for people who asked for none, unless the Room sheet repeats them.

| Selector | !important | Properties | |
|---|---:|---|---|
| `HearthWriteStoryPageCSS.css:448` | 1 | animation | `.hw-cover-wrap, .hw-card, .hw-stat-card, .hw-fan-metrics, .hw-featured-review-card` |
| `HearthWriteStoryPageCSS.css:456` | 2 | transition, scroll-behavior | `.hw-story-page *` |

### Chapter `[hidden]`

Line 2832 documents this. `display: grid !important` on chapter rows beats the user-agent `[hidden]` rule, so search would leave filtered chapters on screen. This rule puts `display: none !important` back. Guard the grid rules in the tabs batch. Leave this rule unguarded, and give the Room chapter row the same `[hidden]` exception.

| Selector | !important | Properties | |
|---|---:|---|---|
| `HearthWriteStoryPageCSS.css:2838` | 1 | display | `.hw-tab-panel[data-panel="chapters"] .hw-chapter-item[hidden], .hw-chapter-list .hw-chapter-item[hidden]` |

## Already excluded when the flag is on

P1A-09 wrapped these in `:where(body:not(.hw-room))` so flag-off specificity stays the same. When `body.hw-room` is present they do not match, and they do not fight Room story CSS. Do not guard them again.

Caveat: `body.hw-room` follows `hw_room_ui_enabled()`, not the story surface. If `HW_ROOM_SURFACES` omits `story`, these menus and modals already lose their `!important` paint while the story page is still the legacy page. Production has no `HW_ROOM_SURFACES` constant (P0-03). No change in this slice.

| Selector | !important | Properties | |
|---|---:|---|---|
| `HearthWriteStoryPageCSS.css:4427` | 1 | z-index | `:where(body:not(.hw-room)) :is( .hw-review-modal, .hw-cover-modal, [data-hw-description-modal], [data-hw-rating-modal], [data-hw-art-lightbox] )` |
| `HearthWriteStoryPageCSS.css:4447` | 16 | position, display, z-index, min-width, max-width, max-height, overflow, gap, padding, border-radius, background, border, box-shadow, visibility, opacity, pointer-events | `:where(body:not(.hw-room)) .hw-body-dropdown` |
| `HearthWriteStoryPageCSS.css:4466` | 8 | display, width, padding, color, background, border, border-radius, text-align | `:where(body:not(.hw-room)) .hw-body-dropdown button` |
| `HearthWriteStoryPageCSS.css:4477` | 1 | background | `:where(body:not(.hw-room)) .hw-body-dropdown button:hover, :where(body:not(.hw-room)) .hw-body-dropdown button.is-active` |

## Checked, no guard

| File | Result |
|---|---|
| `CSS/HearthWriteThemePacks.css` | No `.hw-story-page` selector. Do not redefine its `!important` pack tokens. |
| `CSS/HearthWriteControls.css` | `.hw-tabs` / `.hw-tabs__btn` has one `!important`, on an unrelated `display: none`. Story tabs are `nav.hw-tabs > button`, not `.hw-tabs__btn`. The controls tab rules have no `!important` and lose to the story sheet, then to the Room sheet. |
| `CSS/HearthWriteStoryBoost.css` | No `!important`. See Boost and Trust. |
| `CSS/HearthWriteStoryAdsMock.css` | No `!important`. |
| WPCode #445 | Not active. See WPCode. |

## Reconciliation

Story-file `!important` declarations: 936 = 906 conflicts + 26 already excluded + 3 reduced motion + 1 hidden-keep.

Text matches of `!important` in the story file: 937. The extra match is the comment at line 2832, not a declaration.
