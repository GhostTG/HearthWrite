# PR #329 request checklist

Branch: `integrate/pr-329-develop`, based on local `develop` at `701c00c6`. Initial integration: `ed577ad0`; the follow-up is uncommitted. The checkout was clean before this work. Local verification used `http://localhost/WordPressWebsite/`, an existing author's private verification session, and a disposable draft story; no real manuscript was edited.

**Complete** means implemented or already present, with source/browser/test evidence. **Partial** means the core work is done but the broader stated scope is not fully covered. **Missing** means absent at the baseline. **Unverified** means insufficient runtime evidence. Baseline is the initial integrated branch before this follow-up.

## Every original request

| # | Request | Baseline | Final | Evidence and limits |
|---|---|---|---|---|
| 1 | Stable timeline dragging; Characters, Places, Notes defaults; custom rows | Missing | Complete | Live cross-row drag keeps lane geometry stable and persists; span resizing and typed custom-row creation persist. Empty starter lanes removed; occupied legacy lanes retained. Cancellation is covered in Storybook. |
| 2 | Intuitive map creation and crisp zoom-out grid | Missing | Complete | Region is drag-to-create, including over existing regions. Polygon remains explicit. Non-scaling grid plus viewport grid; no fabricated land. Authenticated region creation and zoom-out checks passed. |
| 3 | Useful map time navigation and visible region details | Missing | Complete | Readable event buttons highlight linked places without leaving Map; Show all resets. Pins & regions, clickable labels, editable names/details, and Save details persist. Mobile starts with the region list. This is linked-event focus, not historical map-layer generation. |
| 4 | Remove redundant Purpose | Partial | Complete | Removed from chapter inspectors. Actual Summary-only save preserved all three fixture manuscripts and legacy Purpose values. |
| 5 | Whole chapter-main hover; accurate shared Home/Outline dragging; no orange line | Partial | Complete | Whole-main hover and shaded destination halves replace split hover/orange strokes. Actual before-chapter move committed the exact order; Home/Outline share targeting. Manuscript's newer live-insertion behavior remains unchanged. |
| 6 | Restore Home arcs and volumes | Complete | Complete | Home renders both, including empty groups; creation controls retained. |
| 7 | Theme-consistent Open in editor | Partial | Complete | Uses shared `cbtn pri`; authenticated Home and editor navigation verified. |
| 8 | Drop chapters into empty arcs/volumes | Partial | Complete | Live empty-volume Home drop and empty-arc Outline drop both persisted after reload. |
| 9 | Stronger Pieces category hierarchy and clickable filters | Missing | Complete | Stronger headers toggle type/category filters; covered in Storybook and authenticated Pieces. |
| 10 | Better selected Pieces display | Partial | Complete | Accented selected reader; selected characters use one full central editor instead of duplicate inspector tools. |
| 11 | Remove default Lore clutter; custom typed categories | Partial | Complete | Empty world starter shelves are not generated; occupied legacy entries retained. Typed custom character/place/note categories appear in Pieces and can supply timeline rows. Persistence covered by PHP and live custom-row tests. |
| 12 | Timeline visual refinement and span-end vertical guides | Partial | Complete | Clearer lane/axis tint and grid; existing endpoint guides retained and rendered; live span resizing persists. |
| 13 | Manuscript only chapters, arcs, volumes | Complete | Complete | Separate Manuscript and Index rails retained; no planning entries inserted into the manuscript tree. |
| 14 | Edit Chapter label | Missing | Complete | Actual Pieces Edit Chapter button opens manuscript. |
| 15 | Codex renamed Index | Missing | Complete | Visible rail/search/mention/timeline/inspector labels changed; internal persisted identifiers retained. Live Index tab verified. |
| 16 | Structured, unified character creation/editing | Partial | Complete | Structured New character form and full central editor share existing fields/tools. Actual creation, motivation editing, and reload persistence passed; no duplicate right inspector. |
| 17 | Account Settings clickable rows without Open pills | Missing | Complete | Authenticated rows are anchors with valid destinations; redundant Open pills removed. |
| 18 | Remove redundant Studio Settings labels | Missing | Complete | Art/Monetization/other action pills removed; destinations and existing values retained. |
| 19 | Only Author Profile keeps Customize Profile | Partial | Complete | Authenticated Settings has exactly that one labeled pill; redundant header action also removed. |
| 20 | Hide Guidebook TOC scrollbar | Partial | Complete | TOC and navigation drawer remain scrollable with hidden scrollbars; actual article checked at four widths. |
| 21 | Substantial, concrete Guidebook language/content update | Partial | Partial | Eight approved article bodies now explain real controls, ranking inputs, progress, scheduling, Index/Map, and Momentum. All 80 checksums were compared: only those eight changed; titles/excerpts/meta preserved. A complete editorial rewrite of the remaining 72 is not claimed or authorized. |
| 22 | Remove Spendable from both Wallet balances | Missing | Complete | Actual authenticated Embers/Wisps balance panel verified. |
| 23 | Remove italics from all story descriptions | Partial | Partial | Actual story and preview, shared H3 overlays, recommendations, and legacy cinematic hero copy fixed. Byline/manuscript emphasis preserved. Every inactive/alternate-layout description has not been browser-verified. |
| 24 | More vibrant palette on a couple of pages | Partial | Complete | Explore/Collections Ember-light now use stronger ember plus cool-information accent washes and accent headings. Live screenshots captured; washes are disabled in dark mode and other theme packs are retained. Aesthetic preference remains subjective. |
| 25 | Condense/revise Explore filters | Partial | Complete | Tray capped at 940px with reduced column padding; actual filter entrance and viewport bounds passed at 1440/768/390/320px. |
| 26 | Existing-author Write to Studio; new-author Write to Create Story | Complete | Complete | Existing-author live navigation and isolated routing tests passed. No real new account created; new-author path is verified by integration tests. |
| 27 | Collections leader covers do not overlap details | Unverified | Complete | Existing responsive grid preserved. Actual cover/copy bounding boxes do not overlap at 1440/768/390/320px. |
| 28 | Story titles at most two lines with truncation | Partial | Partial | Shared H3/fallback/modal/hero/leader/list/genre-feature titles fixed; existing one-line ellipsis retained. Long-title DOM probes passed on active Home/Collections/story/modal surfaces. Inactive layouts and every rare widget are not exhaustively browser-verified. |

Final: **25 complete, 3 partial; no known missing core behavior in the tested active surfaces.** The partial rows explicitly retain broader editorial/verification limits rather than claiming an all-site sweep.

## Verification

| Check | Result |
|---|---|
| Vite production build and served manifest/assets | Pass |
| Existing ESLint ratchet | Pass: 41 errors, below baseline 68; the pre-existing standalone lint backlog is not declared fixed |
| Focused PHP integration, private socket-only database | 22 tests / 117 assertions passed |
| Guidebook unit tests | 9 tests / 50 assertions passed |
| Focused Story Manager Storybook/Chromium | 4 tests passed, including stable lane drag/cancel and category toggles |
| Actual authenticated desktop Story Manager | 15 checks passed, including exact chapter order, empty groups, timeline saves, overlapping region creation/details, time-focus visuals, character creation/editing, and Summary-only save |
| Public/affected page matrix | 21 checks passed: Home/Explore/Collections/Guidebook at four widths, story/modal typography, authenticated Settings/Wallet/Write |
| Authenticated phone planning | Map, Timeline, Pieces, Write load without viewport overflow at 390px; mobile region details open |
| Preservation | All 80 Guidebook checksums compared; only eight approved bodies changed. Protected Guidebook fields/meta and fixture manuscript/Purpose values unchanged |
| Local AST graph | Refreshed with `graphify update .`; no LLM labeling |
| Diff integrity | `git diff --check` passed |

## Blockers and boundaries

The unchanged Clay guard passes self-test, hex, minified siblings, token mirror, and kicker checks, but **contracts fails with 15 findings** against `origin/develop`. These include the Index-category AJAX/meta contract and Guidebook metadata migration/test literals. No waiver, allowlist change, environment bypass, or checker modification was used. Contract approval/resolution is required before promotion.

The seven Guidebook replacements and the separate Studio Momentum replacement were explicitly approved after backups. Originals remain in the session files `guidebook-originals.json` and `guidebook-momentum-original.json`; verification results and screenshots are retained there too. No other Guidebook body was overwritten.

The disposable story/posts/planning rows, private authentication token, and private test database are removed after verification. No push or merge was performed. The Windows decision vault is unavailable on this Linux machine; decisions are documented here and in the updated engineering manuals.
