# Batch 2 — Public discovery: Home, Explore, Collections, Story modal

Paste this whole file to Code N Dev. Implement only this batch. Depends on batch 1 tokens, nav and pills. Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`.

## Scope

Restain and layout-match the locked public discovery surfaces.

- **Home (W1c r6)** — resume hero with spines and pager 1/9 at bottom-right of the spine column, Latest updates + Weekly Prompt split, New this week (including Sponsored), Trending, Story shelf, footer. Title+stats captions, no author. Hero plank edge-to-edge with the hero tray. Latest updates pills actually fit their labels (~32px Follow, All/Following, See all). Weekly Prompt is a solid ember slab with cream type and a white "Write to this prompt" button (dark text).
- **Explore** — compact tool, not a catalogue. Hero A: title + 42px search + Filters + Search (ember primary). Lanes bar (Trending / New / Popular / Bingeable / Hidden Gems / More). Results grid ~8 covers per row at 1440, title + CapStats only (no author), rank tabs, planks. Filters open as a **centered modal** (panel D groups), not a dropdown or sheet.
- **Collections** — locked r3 option A. No page title, no Best Story, no Today/This week/All time switch. Section order: Trending (#1 lead + #2–5 list), Want to Read, Popular, Most Readers, Most Views, Bingeable, Critically Acclaimed, Leaders (4 segments), Hidden Gems, Consistently Updated, Genre spotlight. No hover reveal and no resting drop shadow on the Trending #1 cover.
- **Story modal (M1c)** — wire the locked modal on cover clicks (Home rails, Explore, Collections, later Library). Do not redesign it.

Out of scope: the full story page (batch 3), Weekly Prompt hub page (batch 4), group chats.

## Files (live)

- Home: `PHP/HearthWriteHomepage.php`, `HearthWriteHomepageRender.php`, `HearthWriteHomeH3.php`, `HearthWriteHomepageReact.php`, `HearthWriteHomeSpine.php`, island `frontend/src/islands/home/`
- Explore: `PHP/HearthWriteExplore.php`, `HearthWriteExploreRender.php`, `HearthWriteExploreReact.php`, `CSS/HearthWriteExplore*.css`, island `frontend/src/islands/explore/`
- Collections: `PHP/HearthWriteCollections.php`, `HearthWriteCollectionsH3.php`, `HearthWriteCollectionsRender.php`, `HearthWriteCollectionsReact.php`, island `frontend/src/islands/collections/`
- Modal: story-page overlay already used on those surfaces; visual source `story-modal/r3/`

## Shots to match

- `docs/design/clay-handoff/shots/shiny-home/r6/shots/w1c-dark-{1440,full,390}.jpg`, `w1c-light-{1440,full}.jpg`
- `docs/design/clay-handoff/shots/w1-pages/explore/shots/explore-dark-{1440,full,390}.jpg`, `explore-filters-dark-{1440,390}.jpg`, `explore-light-1440.jpg`, `explore-filters-light-1440.jpg`
- `docs/design/clay-handoff/shots/w1-pages/collections/shots/collections-dark-{1440,full,390}.jpg`, `collections-light-1440.jpg`
- `docs/design/clay-handoff/shots/story-modal/r3/shots/m1c-*`

## Acceptance

- Desktop 1440 side-by-side against each dark (and light, where locked) shot. `scrollWidth === 1440`. Rail arrows sit just outside the clay well and must not clip or widen the page. Hidden at 390; swipe still works.
- Dark and light tokens both match the locked light shots for Home, Explore and Collections.
- No section captions, no scene hero, Follow never Like, white text on ember buttons, no mid-page gradient washes, no Trending wall glow.
- Explore is a search-and-filter tool only — no curated shelves invented on that page.
- Collections #1 lead has no hover reveal and no resting drop shadow. Want to Read shows a 26px × remove at top-left, visible at rest. Do not use a filled orange bookmark as a second toggle.
- 390: designed phone layout, `scrollWidth === 390`, no horizontal overflow.

## Carried decisions

- W1c r6 is treated as the locked Home (see plan ambiguities if Tre names a different home).
- Streak is not used on Explore or Collections.
- Content and section order come from the locked/live pages, restained — not new inventions.
