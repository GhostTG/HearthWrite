# Batch 3 — Story page, Library, Reader

Paste this whole file to Code N Dev. Implement only this batch. Depends on batches 1–2 (tokens, nav, modal, rails). Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`.

## Scope

- **Story page S5** (guest and logged-in reader): hero (cover well, title, author, genre/status, badges, blurb, CTAs, stats under the cover — not inside a `.sm-well` of old layout), tab slab (Contents, Reviews, About, Stats, Art, Community). Contents: at most 20 chapter rows in the shot pattern, reading time + likes as in the LIKES brief, pager present. About: large Author's Note is the dominant left column; no "About this story" synopsis block and no "Schedule & updates" block. Reviews: up/down votes + net score, rating block, composer. Related rail: equal-height cards, title + stats only, no author, fixed 2:3 covers. Guest vs reader CTAs as in the shots.
- **Library L1** only (L2/L3 are options, not the lock).
- **Reader R5e**: Ember is the default clay reading look. Theme tiles: Ember, Dark, Light, Sepia (no sun/moon labels). True-black Dark is `#0b0b0b` with neutral light-grey text. Keep the R5 bottom-pill chrome: top progress strip, three-button pill (Contents | Distraction-free | Display), accordion Display with Reset to defaults, Discussion collapsed on load, Next chapter card hidden when Auto-advance is on.

Out of scope: Studio, Story Manager, Focus Write, Weekly Prompt pages.

## Files (live)

- Story: `PHP/HearthWriteRoomStory.php`, `HearthWriteStoryHeroRender.php`, `HearthWriteStoryHeroShortcode.php`, `HearthWriteStoryArt.php`, `HearthWriteReviewStore.php`, `HearthWriteChapterDiscussion.php`. Docs: `docs/story-page-system.md`.
- Library: `PHP/HearthWriteLibrary.php`, `HearthWriteLibraryRender.php`, `HearthWriteLibraryReact.php`, island `frontend/src/islands/library/`
- Reader: `PHP/HearthWriteChapterReaderRender.php`, `HearthWriteRoomReader.php`, `HearthWriteReaderPrefs.php`, `HearthWriteReaderStores.php`

Do not edit frozen history: `reader/r2/` R5d and earlier mock files, or Library L2/L3 generators.

## Shots to match

- `docs/design/clay-handoff/shots/w1-pages/story/shots/s5-guest-dark-{1440,full,390}.jpg`
- `docs/design/clay-handoff/shots/w1-pages/story/shots/s5-reader-dark-1440.jpg`
- `docs/design/clay-handoff/shots/w1-pages/story/shots/s5-tab-{about,reviews,stats,art,community}-dark-1440.jpg`
- `docs/design/clay-handoff/shots/w1-pages/story/shots/s5-tab-{reviews,stats}-dark-390.jpg`
- `docs/design/clay-handoff/shots/w1-pages/library/shots/l1-dark-{1440,full,390}.jpg`
- `docs/design/clay-handoff/shots/w1-pages/reader/r2/shots/r5e-*.jpg` (at least `r5e-display-theme-dark-1440.jpg`, `r5e-truedark-{1440,390}.jpg`)

If Tre confirms light is in scope: also `w1-pages/story/shots/s5-guest-light-1440.jpg`.

## Acceptance

- Desktop 1440 side-by-side against each listed dark shot. `scrollWidth === 1440`. 390 shots: `scrollWidth === 390`, pills do not overflow.
- Ember buttons have white text. Related cards are equal height. Contents does not dump the entire book as an unpaginated wall.
- Reader default is Ember; Dark is true black, not the walnut page. All four theme tiles work. Auto-advance hides the Next chapter card.
- Library matches L1, not L2/L3.
- No captions under section titles, Follow never Like, reviews use up/down + net score, no drawers or scenes.

## Carried decisions

- S5 latest (including REV, TABS, LIKES) is treated as the lock in the absence of a `LOCKED.md` — flag in the PR if you find a conflicting older story-page spec and follow S5.
- R5d remains frozen history and must not be revived as the live reader.
