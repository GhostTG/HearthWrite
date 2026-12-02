# HearthWrite clay implementation plan

For Code N Dev (Cursor cloud agents on Tre's included usage, not on-demand). Do not start work until Tre assigns a batch. Group chats / Messages group are **deferred** — do not implement `messages-group`.

Mockups live under `docs/design/clay-handoff/shots/`. The live product is **GhostTG/HearthWrite**: WordPress theme `wp-content/themes/kadence-child/` (PHP + CSS) plus Vite React islands in `frontend/src/islands/` (and `frontend/src/sections/story-manager/`). A snapshot of `origin/develop` used for the Set B inventory is at `w1-pages/hard/set-b/src/`; implement against current `develop` and re-check if it has drifted.

This plan inventories every locked clay page, maps it to live code, and splits the work into eight PR-sized batches in dependency order. Shared tokens and components come first. Each batch has a paste-ready brief in `impl-briefs/batch-N.md`.

---

## Standing locks (every batch)

Visual system: molded walnut clay. Fonts **Cormorant Garamond / Lora / DM Sans**. Accent `#b85c3a`. Primary button shine `#c17052` → `#b85c3a` with **white** text. Dark links `#cd8a6e`. Solid fills only. **No gradients** (the button shine is the only allowed exception). **No captions or subtitles** under titles (the Guidebook is the only place for explanations). **No drawers or cabinets** as a design device, **no scenes** (hearths, lanterns, illustrated banners, pinned paper). Follow uses the **bookmark**, never Like. Social and posting surfaces show **upvote and downvote with a net score**. Dense, not minimal.

Chart rule (site-wide): labelled axes (small y ticks + x dates), very faint gridlines, the plot clipped inside the rounded card, a smooth uniform line, realistic data. Surges are real spikes only. No shaded spans, no highlighted segments, no gradient fills. An area fill is allowed only when the live chart is an area chart, and then only as one flat low-opacity fill (~.14–.34) under the line.

Semantic colour tokens (accents only, never panel backgrounds): `--ok` `#7dbf8e`, `--bad` `#e2786b`, `--info` `#6db6c8`, `--gold` `#d8b25a`, `--ember` `#e39672` (fill `#b85c3a`), `--flame` `#ef8a55`.

Acceptance for every page: desktop **1440** side-by-side against the locked shot; `scrollWidth === 1440`; fonts loaded; orange/ember buttons have white text; no overflow of pills, titles or controls. Where a locked 390 shot exists, match it too. Where a locked light shot exists, match dark and light tokens. Story Manager v3 and Focus Write v3 have **desktop 1440 only** — do not invent a phone design.

---

## Inventory of locked pages

Paths are under `docs/design/clay-handoff/shots/` unless noted. "Lock source" is the document that records the lock. Pages whose lock is ambiguous are called out in [Ambiguities](#ambiguities-for-tre) and again in the relevant batch brief.

### Public site

| Page | Lock source | Builder / CSS | Locked shots (match these) | Live repo |
|---|---|---|---|---|
| **Home (W1c r6)** | Referenced as the locked wrapper in `w1-pages/BRIEF.md`, `shiny-home/r6/BRIEF.md`. No dedicated `LOCKED.md`. | `shiny-home/r6/build_pages.py`, `shared.css`, `w1c.css` | `shiny-home/r6/shots/w1c-dark-{1440,full,390}.jpg`, `w1c-light-{1440,full}.jpg` | Theme: `PHP/HearthWriteHomepage.php`, `HearthWriteHomepageRender.php`, `HearthWriteHomeH3.php`, `HearthWriteHomepageReact.php`. Island: `frontend/src/islands/home/`. |
| **Explore** | `w1-pages/BRIEF.md` (hero A + filter D, restained in W1c) | `w1-pages/explore/` (`explore.css`); sources `explore-hero/`, `explore/gen_explore.py` | `w1-pages/explore/shots/explore-dark-{1440,full,390}.jpg`, `explore-filters-dark-{1440,390}.jpg`, `explore-light-1440.jpg`, `explore-filters-light-1440.jpg` | `PHP/HearthWriteExplore.php`, `HearthWriteExploreRender.php`, `HearthWriteExploreReact.php`. Island: `frontend/src/islands/explore/`. CSS: `CSS/HearthWriteExplore*.css`. |
| **Collections** | `w1-pages/BRIEF.md` + `BUILD-SPEC-collections.md` (r3 option A) | `w1-pages/collections/` (`collections.css`); source `collections/r3/` | `w1-pages/collections/shots/collections-dark-{1440,full,390}.jpg`, `collections-light-1440.jpg` | `PHP/HearthWriteCollections.php`, `HearthWriteCollectionsH3.php`, `HearthWriteCollectionsRender.php`, `HearthWriteCollectionsReact.php`. Island: `frontend/src/islands/collections/`. |
| **Story page (S5 latest)** | No `LOCKED.md`. Latest briefs: `w1-pages/story/BRIEF-S5.md`, `BRIEF-S5-REV.md`, `BRIEF-S5-TABS.md`, `BRIEF-S5-LIKES.md`. | `w1-pages/story/build_pages.py`, `story.css` | `w1-pages/story/shots/s5-guest-dark-{1440,full,390}.jpg`, `s5-reader-dark-1440.jpg`, `s5-tab-{about,reviews,stats,art,community}-dark-1440.jpg`, `s5-tab-{reviews,stats}-dark-390.jpg`. Guest light `s5-guest-light-1440.jpg` exists; confirm whether light is in scope. | `PHP/HearthWriteRoomStory.php`, `HearthWriteStoryHeroRender.php`, `HearthWriteStoryHeroShortcode.php`, `HearthWriteStoryArt.php`, `HearthWriteReviewStore.php`, `HearthWriteChapterDiscussion.php`. Docs: `docs/story-page-system.md`. |
| **Story modal (M1c)** | `w1-pages/BRIEF.md` (Collections wires the locked M1c modal) | `story-modal/r3/` (`m1c.css`) | `story-modal/r3/shots/m1c-*` (do not invent a new modal) | Same story-page stack; modal/overlay on Home, Explore, Collections, Library. |
| **Library L1** | `w1-pages/library/LOCKED.md` (reconfirmed t759u) | `w1-pages/library/build_pages.py`, `library.css` | `w1-pages/library/shots/l1-dark-{1440,full,390}.jpg`. L2/L3 shots exist as options — **not** the lock. | `PHP/HearthWriteLibrary.php`, `HearthWriteLibraryRender.php`, `HearthWriteLibraryReact.php`. Island: `frontend/src/islands/library/`. |
| **Reader R5e** | `w1-pages/reader/r2/LOCKED.md` (t761u). R5d and earlier are frozen history. | `w1-pages/reader/r2/build_r5e.py`, `r5e.css` | `w1-pages/reader/r2/shots/r5e-*.jpg` (includes Ember default and true-black Dark: `r5e-display-theme-dark-1440.jpg`, `r5e-truedark-{1440,390}.jpg`) | `PHP/HearthWriteChapterReaderRender.php`, `HearthWriteRoomReader.php`, `HearthWriteReaderPrefs.php`, `HearthWriteReaderStores.php`. |

### Easy batch (site + reading adjacent)

Lock: `w1-pages/easy/LOCKED.md`. Builder `w1-pages/easy/build_pages.py` + `easy.css`; batch 2 pages use `build_batch2.py` + `batch2.css`. Shots in `w1-pages/easy/shots/<slug>-dark-{1440,full,390}.jpg` (404 has no full; it matches 1440).

| Page | Live repo |
|---|---|
| Weekly Prompt (hub) | Island `frontend/src/islands/weekly-prompt/`. PHP appears to live under the Arena module: `PHP/HearthWriteArena.php`, `HearthWriteArenaRender.php`, etc. Docs: `docs/weekly-prompt.md`. |
| Guidebook (hub) | `PHP/HearthWriteGuidebook.php`, `HearthWriteGuidebookRender.php`, seed in `HearthWriteGuidebookSeed*.php`. |
| Suggestions | `PHP/HearthWriteSuggestions.php`. |
| Settings (reader appearance) | `PHP/HearthWriteSettings.php`. |
| Login | `PHP/HearthWriteAuth.php`. |
| Register | `PHP/HearthWriteAuth.php`. |
| 404, Privacy, Terms, About, Guidelines | `PHP/HearthWriteLegal.php`, `HearthWriteLaunchPages.php`. |
| Originality & Import | Public trust/import copy; Guidebook *Importing a Story* for how-to. Import parsers: `PHP/HearthWriteImportParsers.php`, `HearthWriteImportUrl.php`. |

Dropped, do not rebuild: How Rankings Work, Migrate from Royal Road (redirects are already a live-code task).

### Medium batch 1

Lock: `w1-pages/medium/LOCKED.md`.

| Page | Builder / CSS | Locked shots | Live repo |
|---|---|---|---|
| Notifications v4 | `build_notifications.py`, `md.css` (`.nt-*`) | `w1-pages/medium/shots-v4/notifications-dark-{1440,390,full}.jpg` | `PHP/HearthWriteNotifications.php`, `HearthWriteNotificationsRender.php`. Island: `frontend/src/islands/notifications/`. |
| Jobs Board J-d2 | `build_jobs.py`, `jobs_dash.py`, `jobs4.css`, `jobs5.css` (`.jd2`) | `w1-pages/medium/shots-v6/jobs-d2-dark-{1440,390,full}.jpg` | Quest Board: `PHP/HearthWriteQuestBoard.php`, `HearthWriteQuestBoardRender.php`. Docs: `docs/quest-board-system.md`. |
| Profile P2d | `build_profile_p2c.py` (`variant="d"`), `profile.css`, `profile3.css`, `profile_p2c.css` (`.md-p2d`) | `w1-pages/medium/shots-v8/p2d-reader-side-dark-1440.jpg`, `p2d-author-side-dark-1440.jpg`, `p2d-dark-{full,390}.jpg` | `PHP/HearthWriteProfile.php`, `HearthWriteProfileRender.php`, `HearthWriteProfileAjax.php`, `HearthWriteProfileBanner.php`. Later **p2e** shots exist in the same folder — not in `LOCKED.md`. See ambiguities. |

### Medium batch 2

Lock: `w1-pages/medium2/LOCKED.md`. Builders in `w1-pages/medium2/`. CSS: `m2.css`, `m2-fix.css`, `m2-guide.css`, `m2-b.css`, `m2-wallet.css`, `m2-feed.css`, `m2-onb.css`, `m2-cos.css`. Decisions also in `w1-pages/medium2/IMPLEMENTATION-NOTES.md`.

| Page | Locked shots | Live repo |
|---|---|---|
| Weekly Prompt entry / archive / results | `w1-pages/medium2/shots/wp-{entry,archive,results}-dark-*` | Same Arena / weekly-prompt island as the hub. |
| Guidebook article | `w1-pages/medium2/shots/guide-article-dark-*` | `PHP/HearthWriteGuidebookRender.php`. |
| Wallet | `shots/wallet-dark-*` | `PHP/HearthWriteWallet.php`, `HearthWriteEmbers.php`, `HearthWriteWisps.php`. |
| Premium | `shots/premium-dark-*` | `PHP/HearthWritePremium.php`. Prices `$4.99` / `$7.99` are placeholders. |
| Reader onboarding 1, 2, 4 | `shots-v2/onb-reader-{1,2,4}-dark-{1440,390}` | `PHP/HearthWriteProfileGenreOnboarding.php` (and related onboarding PHP). |
| Reader onboarding 3 (Preferred tags) | `shots-v2/onb-reader-3-dark-{1440,full,390}` | Same. No notification toggles. |
| Author onboarding 1, 2 | `shots-v2/onb-author-{1,2}-dark-{1440,390}` | `PHP/HearthWriteCreatorOnboarding.php`, Create Story render/data. |
| Author onboarding 3 + import state | `shots-v3/onb-author-3-dark-*`, `onb-author-3-import-dark-*` | Import: `hw_import_upload_file` (DOCX/EPUB/TXT/MD, 20MB), `hw_import_parse_paste`, `hw_import_parse_url`. |
| Author onboarding 4 (Draft ready) | `shots-v3/onb-author-4-dark-*` | Ends on Story Manager / Studio. **No** first-chapter / publish / schedule step. |
| Feed | `shots-v2/feed-dark-*` | Island `frontend/src/islands/feed/`. Social PHP: `HearthWriteSocial*.php`. |
| Cosmetics shop + inventory | `shots-v3/cosmetics-dark-*`, `cosmetics-inventory-dark-*` | `PHP/HearthWriteCosmetics.php`, `HearthWriteCosmeticsRender.php`, `HearthWriteCosmeticPacks.php`. Theme-pack prices are placeholders (kit may set packs to 0 WSP). Phone balances use compact `.m2-bal`, not `lib-total`. |

Carried onboarding decisions (t784u): drafts skip Subtitle/Hook and Content rating; **primary genre is required** with title and description; hook and rating stay required **to publish**. Only dismissal is "Skip for now".

### Hard — social

Tre locked these on 2026-12-02 (t806u). `w1-pages/hard/LOCKED.md` is **stale**: it still lists them as "not locked yet (held as built, t787u)". Treat the verbal lock as canonical. **Messages group is deferred** — shots exist; do not implement.

| Page | Builder / CSS | Locked shots | Live repo |
|---|---|---|---|
| Communities browse | `w1-pages/hard/build_communities.py`, `hard.css` | `w1-pages/hard/shots/communities-dark-{1440,full,390}.jpg` | `PHP/HearthWriteCommunitiesExplore.php`, `HearthWriteCommunity.php`, `HearthWriteCommunityRender.php`. Island: `frontend/src/islands/communities/`. |
| Community room | same | `w1-pages/hard/shots/community-room-dark-{1440,full,390}.jpg` | Same + `HearthWriteCommunityAjax.php`, `HearthWriteCommunityReputation.php`. |
| Messages DM | `w1-pages/hard/build_messages.py` | `w1-pages/hard/shots/messages-dm-dark-{1440,full,390}.jpg` | `PHP/HearthWriteMessages.php`, `HearthWriteMessagesRender.php`. Island: `frontend/src/islands/messages/`. Docs: `docs/social-messaging-system.md`. |

Earlier community option explorations in `docs/design/clay-handoff/shots/community/` (`cm-a/b/c.html`) are **not** the lock. The hard-batch shots above are.

### Hard — Studio

| Page | Lock source | Builder / CSS | Locked shots | Live repo |
|---|---|---|---|---|
| **Studio home (Overview)** | `w1-pages/hard/LOCKED.md` locks **v3** (`build_studio.py`, `studio3.css`, `shots-v3/studio-dark-{1440,full,390}.jpg`). Later **v4** (`build_studio_v4.py`, `shots-v4/`) and **v5** (`build_studio_v5.py`, `hard/shots-v5/studio-v5-dark-*`) exist. **Ambiguous — ask Tre.** | Theme: `PHP/HearthWriteAuthorDashboard.php`, `HearthWriteAuthorDashboardOverviewRender.php`, `HearthWriteAuthorDashboardOverviewData.php`. Route: `/studio/` (`hw_dashboard=overview`). |
| **Stories** (Shelf / List) | Built t789u–t791u, not in `LOCKED.md`. Latest tabbed shots: `w1-pages/hard/studio-pages/shots-v3/studio-stories-{shelf,list}-dark-{full,390}.jpg`. Builder: `studio-pages/build_tabs.py` + v4 accents. | `PHP/HearthWriteAuthorDashboardStoriesRender.php`, `HearthWriteAuthorDashboardStoriesData.php`. |
| **Studio Community, Art, Settings** | Same: latest `studio-pages/shots-v3/studio-{community,art,settings}-main-dark-{full,390}.jpg`. | `PHP/HearthWriteAuthorDashboardCommunity.php`, `HearthWriteAuthorDashboardArt.php`, Settings panel in the dashboard PHP. |
| **Monetization** (Overview, Earnings, Payouts, Tips, Paid chapters, Promotions) | Same: `studio-pages/shots-v3/studio-monetization-{overview,earnings,payouts,tips,paid,promotions}-dark-{full,390}.jpg`. Earnings holds the 12-month chart. | `PHP/HearthWriteAuthorDashboardMonetization.php` and monetization PHP under the same theme. |
| **Analytics v8** (Overview, Audience, Retention, Chapters, Reception) | Approved t798u after t793u–t797u. Builder: `studio-pages/build_v7.py` + `studio-v8.css` (and the v5–v7 CSS stack). Inventory: `w1-pages/hard/ANALYTICS-PARITY.md`, `ANALYTICS-CLEANUP.md`, `ANALYTICS-AUDIT.md`. | `w1-pages/hard/studio-pages/shots-v8/studio-analytics-v8-{overview,audience,retention,chapters,reception}-dark-{full,390}.jpg` | `PHP/HearthWriteAuthorDashboardAnalyticsRender.php`, `HearthWriteAuthorDashboardAnalyticsCharts.php`, `HearthWriteAuthorDashboardAnalyticsData.php`, plus Audience/Chapters render files. Route: `/studio/?hw_dashboard=analytics`. |
| **Almanac** (index + topic) | Locked t801u. Builder: `set-b/build_setb.py`, `set-b/setb.css` (Almanac part; do not use Story Manager v1). | `w1-pages/hard/set-b/shots-v1/almanac-dark-{full,390}.jpg`, `almanac-topic-dark-{full,390}.jpg` | `PHP/HearthWriteStudioAlmanac.php`, `CSS/HearthWriteStudioAlmanac.css`. Route: `/studio/?hw_dashboard=almanac`. Inventory: `set-b/SET-B-PARITY.md`. |

Studio nav (Overview, Stories, Analytics, Almanac, Community, Art, Monetization, Settings) is shared and must be reused, not forked.

### Hard — Story Manager and Focus Write

Lock: Tre approved the direction through v3 (t802u) after rejecting v1 (clunky) and v2 (off-style). **Desktop 1440 only, dark only.**

| Page | Builder / CSS | Locked shots | Live repo |
|---|---|---|---|
| Story Manager v3 — Overview, Write, Outline, Timeline, Records, Story menu | `w1-pages/hard/set-b/build_sm3.py`, `setb3.css` | `w1-pages/hard/set-b/shots-v3/story-manager-dark-full.jpg`, `story-manager-{write,outline,timeline,records,story}-dark-full.jpg` | React: `frontend/src/sections/story-manager/` (`StoryManagerApp.tsx`, views, `FormatBar`, `NotesSheet`, `StructureTree`, `StoryMapView`). Island: `frontend/src/islands/story-manager/`. PHP: `HearthWriteStoryManager.php`, `HearthWriteStoryManagerWorkspace.php`. Embedded at Manage Story (`?hw_dashboard=manage&story_id=`, `shell=embedded`). Full inventory: `set-b/SET-B-PARITY.md`. |
| Focus Write v3 | same builder (focus shell) | `w1-pages/hard/set-b/shots-v3/focus-write-dark-full.jpg` (fills 1440×900) | Same island, `shell=focus`. Route: `/studio/write/?story_id=`. Live canvas is currently **ivory**; the locked mockup is **dark**. Shortcode `[hearthwrite_story_focus]`, CSS `CSS/HearthWriteStoryFocus.css`. |

---

## Batches (dependency order)

1. **Shared tokens and components** — small/medium. Clay cards, pills, buttons, type, colours, global nav, footer, Studio shell primitives.
2. **Public discovery** — large. Home, Explore (plus filters modal), Collections, Story modal.
3. **Story, Library, Reader** — large. S5 story page (all tabs), Library L1, Reader R5e themes.
4. **Site pages and Guidebook** — medium-large. Login, Register, Settings, 404, legal, About, Guidelines, Originality, Suggestions, Guidebook hub + article, Weekly Prompt hub + entry/archive/results.
5. **Account, feed and economy** — large. Notifications, Profile, reader/author onboarding, Feed, Wallet, Premium, Jobs Board, Cosmetics.
6. **Communities and Messages DM** — medium. Browse, room, DM thread. Group chats out of scope.
7. **Studio and Almanac** — large. Studio home (once Tre confirms the version), Stories, Community, Art, Monetization, Settings, Analytics v8, Almanac. Fix Almanac CSS / hover hints and the "How shelves work" dead link.
8. **Story Manager and Focus Write** — large. v3 layouts and the live-code fixes (Open record, Relationships mount, create-form entry, delete unused `ChaptersView`).

---

## Ambiguities for Tre

1. **Studio home version.** `LOCKED.md` freezes v3. v4 (colour pass) and v5 (story-scoped overview) were built later, and Analytics is locked at v8. Which Overview shot should ship: `hard/shots-v3/studio-dark-full.jpg`, `hard/shots-v4/`, or `hard/shots-v5/studio-v5-dark-full.jpg`?
2. **Other Studio pages** (Stories, Studio Community, Art, Monetization, Settings) were never added to `LOCKED.md`. This plan treats `studio-pages/shots-v3/` (t791u, with v4 accents) as the lock. Confirm.
3. **Profile P2d vs p2e.** `LOCKED.md` names P2d; `shots-v8/` also has p2e files. Confirm P2d.
4. **Story page** has no formal `LOCKED.md`. This plan treats the latest S5 shots (REV + TABS + LIKES) as the lock, including whether `s5-guest-light-1440.jpg` is in scope.
5. **Home** has no formal `LOCKED.md`. This plan treats W1c r6 (`shiny-home/r6/shots/w1c-*`) as the lock, not the earlier cinematic `cin-s` / `cin-t` shots.
6. **Records extras in Story Manager v3** that are not in live code: the "Find a record…" search box and the "Open all notes" link. Implement as drawn, or cut them?
7. **Focus Write theme.** Live is ivory; the locked mockup is dark. Implement dark to match the mockup?
8. **Light mode scope.** Locked light shots exist for Home, Explore, Collections, and (possibly) the story guest page. Reader has Ember / Dark / Light / Sepia. Most Studio, Story Manager, and medium/easy pages were mocked dark-only. Confirm that dark-only pages should still honor existing light tokens and not regress them.
9. **`hard/LOCKED.md` is stale** for Communities and Messages (still "not locked yet") and does not mention Analytics v8, Almanac, or Story Manager v3. The inventory above is the working list; the markdown file was not edited in this pass.

---

## How to use the briefs

Paste one `impl-briefs/batch-N.md` to a Code N Dev cloud agent. One batch per PR (or a tight stack of PRs inside a batch if a page is huge — Analytics and Story Manager may need more than one PR, but they stay in the same batch). Do not start batch N+1 until N is merged, except that documentation-only or token work already landed in batch 1 may be reused.

Parity inventories to keep open while building Studio and Story Manager:

- `w1-pages/hard/ANALYTICS-PARITY.md`
- `w1-pages/hard/ANALYTICS-CLEANUP.md`
- `w1-pages/hard/set-b/SET-B-PARITY.md`
- `w1-pages/medium2/IMPLEMENTATION-NOTES.md`
