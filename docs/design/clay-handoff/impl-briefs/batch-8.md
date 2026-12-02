# Batch 8 — Story Manager v3 and Focus Write v3

Paste this whole file to Code N Dev. Implement only this batch. Depends on batch 7 (Studio shell, Almanac links, Create Story / import endpoints). Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`. Desktop **1440 only**, dark only — there are no locked 390 shots. Do not invent a phone design; a simple collapse of the desktop layout is enough if a narrow viewport must not overflow.

## Scope

Rebuild the live Story Manager island to match the v3 clay shots, keeping **all live-code inventory items** (see `set-b/SET-B-PARITY.md`). Pages / modes:

- Overview, Write, Outline, Timeline, Records, Story menu utilities (Story details, Release rhythm, Import).
- Focus Write: the same app in `shell=focus` on `/studio/write/`, filling the 1440×900 viewport, slim chrome, Story menu **closed**, no global nav, no Studio rail, no footer.

Visual language: Studio v8 clay (raised `lib-slab` cards, recessed fields, clay `cbtn` pills, Studio `lib-tabs` for the modes, Cormorant section titles) at a slim ~30px control scale. At most one filled primary button per section. Binder and structure trees are 28–30px outline rows with small chevrons and hover-only icon actions.

Overview must **not** repeat Outline / Timeline / Records buttons next to Add chapter (the mode tabs already cover them). Overview includes the compact **Import chapters** section (drop strip, URL, paste, detected list, Add as drafts) plus a small Import control next to Add chapter. Live import accepts `.txt`, `.docx`, `.epub`, pasted text and a URL — not `.md` and not Google Docs paste in this surface (author onboarding is the place that also lists MD). Do not invent a recent-imports list.

Records is the reoriented layout: left index (search, New type-picker menu, collapsible groups with counts; Characters open, Locations/Threads collapsed, World with collapsible shelves), centre detail with breadcrumb and collapsible Plot threads / Relationships / Chapters and links, compact create form under the index.

## Files (live)

- React: `frontend/src/sections/story-manager/` — especially `StoryManagerApp.tsx`, `ChapterEditor.tsx`, `FormatBar.tsx`, `NotesSheet.tsx`, `StructureTree.tsx`, `SmCoach.tsx`, `views/Overview.tsx`, `ChaptersView.tsx` (unmounted — see fixes), `CreatePanel.tsx`, `DetailsView.tsx`, `ImportPanel.tsx`, `Records.tsx`, `StoryMapView.tsx`, `story-manager.css`
- Island: `frontend/src/islands/story-manager/`
- PHP: `PHP/HearthWriteStoryManager.php`, `HearthWriteStoryManagerWorkspace.php`
- Focus CSS: `CSS/HearthWriteStoryFocus.css` (today it forces an ivory canvas and hides chrome)
- Inventory: `docs/design/clay-handoff/shots/w1-pages/hard/set-b/SET-B-PARITY.md` and `set-b/inv/*.md`

Routes: Manage Story `?hw_dashboard=manage&story_id=` (`shell=embedded`); Focus `/studio/write/?story_id=` (`shell=focus`, shortcode `[hearthwrite_story_focus]`).

## Shots to match (desktop 1440 full only)

All under `docs/design/clay-handoff/shots/w1-pages/hard/set-b/shots-v3/`:

- `story-manager-dark-full.jpg` (Overview)
- `story-manager-write-dark-full.jpg`
- `story-manager-outline-dark-full.jpg`
- `story-manager-timeline-dark-full.jpg`
- `story-manager-records-dark-full.jpg`
- `story-manager-story-dark-full.jpg` (Story menu utilities)
- `focus-write-dark-full.jpg` (must fill a 1440×900 frame)

Do not use `shots-v1/` or `shots-v2/` for Story Manager or Focus Write. Almanac stays at v1 and was handled in batch 7.

## Acceptance

- Desktop 1440 side-by-side against each v3 shot. Focus Write document height is the 900px frame (editor scrolls inside). `scrollWidth === 1440`.
- Controls are content-sized (~28–30px), not filling their containers. One filled primary per section.
- Sections read as distinct Studio clay cards with clear headers, not a hairline-band wireframe.
- Binder / outline trees are slim and readable. Records is searchable and grouped; creating a new record goes through the New type picker, not a wall of forms.
- Every live inventory item that is not marked UNFINISHED / unmounted / DEMO remains present (including FormatBar tools, notes sheet, cadence, details, import, coach, world shelves, etc.).
- Dark clay only in the mockup. If Tre confirmed dark Focus Write, remove the ivory canvas on the focus route; if not, flag and wait.
- No gradients, captions, drawers-as-design, or scenes. "?" Guidebook links replace section help sentences. Empty-state copy may stay.

## Carried decisions — half-finished live items to fix in this batch

- **Timeline "Open record"** — the live callback currently re-selects Timeline and never opens a marker record. Make "Open record" open the marker's record (or hide the control if a record view should not exist). Do not leave a no-op.
- **Relationships view** — `StoryMapView` still contains a Relationships branch that is unmounted because `canvasOnly` is fixed. Either mount it as specified in the inventory or delete the dead branch; do not leave a hidden half-UI.
- **Create-form entry** — "New chapter", "New note", "New stage", "New timeline event" variants and the chapter Position field are declared but have no live launcher (chapters, notes and markers are created on their own surfaces). Wire the New menu to the create variants that should exist, and do not show unmounted fields.
- **Delete unused `ChaptersView`** — it is not imported or routed. Remove it (and its unique leftover flows) or formally remount it. Do not leave a second manuscript UI in the tree.
- Records search and "Open all notes" are **not in live code** but are drawn in v3. Implement them as in the shot unless Tre cuts them (see plan ambiguities).

Do not draw unmounted legacy rows as if they were live UI. Do not add stats or charts to Story Manager (the payload has unused analytics fields; the current UI does not render them). Do not add volume/arc/storyline/scene lanes on the Timeline.
