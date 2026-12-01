# HearthWrite dead-code and layout leftovers

**Reviewed:** `GhostTG/HearthWrite` `develop` at `5af231c315f518f9497bdd331204d31662632812`  
**Method:** Traced frontend production entrypoints and static imports, excluding Storybook stories when deciding whether a component is shipped. Items below are inventory candidates, not deletions.

## High-confidence unused production components

| Component / files | Evidence |
|---|---|
| **Pre-H3 Home r14:** `frontend/src/sections/home/content-r14/ContentHome.tsx`, `content-home.css`, `genreSymbols.tsx`, `hearth.svg`, and the two local font files | `HomeApp.tsx` renders only `HomeH3`. The Home island imports `HomeApp`; no production source imports `ContentHome`. `main.tsx:9` mentions r14 only in a stale comment. The CSS is imported only by `ContentHome`. |
| **Old Home desk:** `frontend/src/sections/home/EveningDesk.tsx` and `evening-desk.css` | No production component imports `EveningDesk`; the CSS is imported only by that component. A Storybook expectation and a selector in `home-app.css` still mention the old section, but neither mounts it. |
| **Pre-H3 Collections shelves:** `frontend/src/sections/collections/CollectionsShelves.tsx` and `collections-shelves.css` | `CollectionsApp.tsx` renders `CollectionsH3` by default and `CollectionsRoom` when Room is enabled; it does not import `CollectionsShelves`. No production importer of `CollectionsShelves` was found. The current catalog already lists H3 sections instead. |
| **Pre-H3 Collections sections:** `BestStoryPanel.tsx`, `CollectionsPhone.tsx` / `CollectionsPhoneArt.tsx`, `GenreSpotlight.tsx`, `PopularRankList.tsx`, and `WantToReadCarousel.tsx`, with their matching CSS files | No production source imports these old standalone sections. `CollectionsPhoneArt` is only used inside the otherwise-unmounted `CollectionsPhone`; the H3 implementation uses `CollectionsH3` instead. |
| **Old Home Room wall:** `frontend/src/sections/home/RoomWall.tsx`, `room-wall.css`, `RoomClassicsShelf.tsx`, and `RoomStoryLedge.tsx` | `RoomWall` and `RoomClassicsShelf` have no production importer. `RoomWallLevel` is only defined in `RoomWall`; the sole provider of `RoomWallContext` is therefore unmounted. `RoomStoryLedge` is only rendered in `StorySpineShelf` when that context is true, so that old wall-specific branch is unreachable from current production roots. |
| **Room home slot:** `frontend/src/sections/home/room/HomeRoomSlot.tsx` | No production importer or story mounts the slot. The related `HomeRoomHero` is dynamically imported only by `HomeRoom.stories.tsx`, so that hero is Storybook-only rather than a shipped Home layout. |

## Dormant is not the same as dead

The Room forks are still selected by `roomUiEnabled()` and must not be described as unreachable: `ExploreApp.tsx` can render `ExploreRoom`; `CollectionsApp.tsx` can render `CollectionsRoom`; and Home's `PopularRail`, `LatestUpdates`, and `HiddenGems` wrappers conditionally render Room variants. Keep these out of the dead-code list unless the Room feature is retired and those gates are removed.

`BookshelfRow` is also still used by `LibraryApp.tsx`; it is not an unused H3/Explore component. `ExploreRoomModal` is shared by the H3 Home, H3 Collections, Room Explore, and Room Collections views.

## Suggested cleanup sequence

1. Remove the pre-H3 Collections section group only after confirming no external consumer relies on those modules.
2. Remove r14 Home and EveningDesk only after deleting the stale Storybook expectation and CSS selector, then verify Home's first-fold behavior.
3. Remove the unmounted Room wall and its unreachable context branch together; keep the Room variants selected by `roomUiEnabled()` while that feature gate remains supported.

No files were deleted as part of this inventory.
