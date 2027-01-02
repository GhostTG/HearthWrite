# Hearthwrite Author Dashboard

# Philosophy

The dashboard should feel like:
- a creator studio
- a publishing platform
- an analytics hub
- a growth center

NOT a generic CMS.

Goals:
- clarity
- dopamine
- actionable insights
- creator retention
- empowerment

The dashboard should answer:
1. How am I performing?
2. What are readers doing?
3. What should I do next?
4. How am I growing?
5. What content performs best?

---

# Core Dashboard Sections

- Overview
- Stories
- Analytics (Overview · Audience · Retention · Chapters · Reception)
- **Almanac** — shell title “Almanac”. The panel is Author’s Almanac: a clay intro slab (Analytics and Guidebook links, term search) and one slab each for Analytics Pulse and Studio Desk. A topic (`hw_almanac_topic`) is two slabs: title, then the guide body and its feature link. Same `hw_guide` CPT as the Guidebook. A search with no matches says to try clearing search. When no terms are published, the empty line does not mention search.
- Community
- Art
- Monetization — clay desk titled Monetization (`?hw_dashboard=monetization`, tabs `hw_mono_tab`). See the Monetization section below and [`monetization-system.md`](monetization-system.md). Modules: `HearthWriteAuthorDashboardMonetization.php`, `HearthWriteAuthorDashboardMonetizationRender.php`, `HearthWriteAdCampaigns.php`.
- Settings

Story-scoped: Manage, Chapters, Create Story.

Story Manager, the full-screen desk, and the Studio sidebar use the site theme tokens (`--hw-rp-*`, already aliased to the active theme). They do not keep a palette of their own. The Studio site header is the same clay bar as the public header (surface fill and shadow). Link and button colour does not animate when the palette changes. Home's right column is Release rhythm, then the publish checklist. Open in editor goes straight to the full-screen desk in the palette already on the page. The desk paints that ground before stylesheets and does not show the WordPress toolbar.

**Story Manager (Manage story):** `?hw_dashboard=manage&story_id=` is the workspace for one story. The first-visit coach sits in the page flow under Story Home, so it does not cover the cards. On a wide screen it stays in the corner on Write, Outline, Timeline, and Map. On a phone it sits in the page, the inspector is a bottom sheet, and the modes sit in a bar under that sheet. The manuscript rail opens as a sheet from the keyboard. On Story-menu utilities (Story details, release rhythm, import) it stays in the paper column, above the form, so it does not cover controls. Authors open it from My Stories. Manage Story is not a sidebar item. Since the SM polish pass (2026-10-03 brief) Write, Outline, Timeline, and Map on Manage and the focus route render the same **desk**: a thin manager bar (binder toggle, story title, a small **Home / Write / Outline / Timeline / Map / Pieces** mode switch, one quiet chip with the chapter name and Saving… / Saved, **Focus**, and a **Story** menu for View story, Full-screen desk, and the exit), the binder on the left, and the page in the center. There are no peer tabs (Overview, Chapters, Manuscript, Details) and no story search or stats strip. Opening a story lands on **Home**: the Studio nav, then a full-width story card, the chapter list, the publish checklist, and the release rhythm. Home does not show the manager bar, the Index rail, or the inspector. Open in editor switches to **Write**, which keeps that three-pane desk, as do Outline, Timeline, and Map. Deep links with `chapter_id` still open that chapter directly. With no chapters Overview shows one sentence and **Add chapter**. The page is full-bleed paper with a ~66ch centered column: the chapter title is type on the paper and edits in place, a hairline formatting row, the manuscript, and a quiet foot with Summary, selection to character/location, Preview, and the one ember **Publish** while the chapter is unpublished. Autosave is quiet; save errors are one line under the chip, never a modal. The binder (volumes → arcs → chapters) collapses per group and to a slim edge; the current chapter is the only ember row; dragging a chapter by its grip (or Alt+↑/↓) moves it in the manuscript (optimistic, then `hw_ad_chapter_assign_structure` when the group changes and `hw_ad_chapter_reorder`) and you stay on it; **Add chapter** is one inline field and lands after the current chapter. **Add note** on the paper's right edge opens the notes sheet on the right with a blank note focused; notes for a chapter are linked `chapter → note` with role `chapter_note`, title optional (a note needs a title or a body), hairline rows, autosave on blur, a filter only past 8 notes, and **All notes** inside the sheet (jumping to one opens its chapter). Modes swap the center only: **Outline** is the same structure as an expandable tree with drag and inline add of chapter / arc / volume at the point of insertion (double-click a volume or arc to rename); **Timeline** is the story-relative timeline canvas (points and spans) without the old relations list; **Pieces** is a grouped list of existing characters, locations, plot threads, world entries (and older outline items only when they exist), opened in the center. **Focus** hides the bar and binder; Esc or the single **Show tools** edge control brings them back. Phone ≤720: the binder is a left sheet, notes a right sheet, the mode switch one scrollable row; the site dock is unchanged. Chapters can still be scheduled one at a time or on a rhythm, duplicated, deleted, imported (paste, file, or URL) and bulk-moved from Story → Publishing and schedule. Occupied legacy world entries remain accessible in Index and Pieces. It does not show reads, follows, or charts — those stay on Studio Analytics. The manuscript stays on the existing chapter, volume, and arc posts. Private planning records — characters, locations, plot threads, outline items, world entries, timeline events, maps, map pins, and notes — live in `hw_story_manager_*` and are not printed on the public story page. `HW_STORY_MANAGER_REACT` defaults on. `?hw_ui=php` keeps the previous manage launcher. **Focus route:** when `HW_STORY_MANAGER_FOCUS` is on (default), Story → Full-screen desk opens `/studio/write/?story_id=` (same React island, `shell=focus`), which hides global header bulk and Studio side rails and fills the viewport; Story → Exit to Studio returns to Manage. Flag off → Manage only. QA: `?hw_sm_focus=0|1`. Autosave still writes `post_content` (Slice 2 draft/live later).

**Chapters (Studio):** Nested **Story structure** rail — volumes contain arcs; chapters drag to reorder globally or drop onto an arc to assign. Chapter editor includes Volume / Arc selects. Public story page mirrors grouping in the Chapters tab TOC (`HearthWriteStoryStructure.php`).

**Story Manager structure and Index (current):** Home and Outline let authors create volumes and arcs before the first chapter. Drop on the shaded upper/lower half of a chapter to insert before/after it, or on a group heading to move into that group, including an empty volume or arc. Both use the same targeting and whole chapter-main hover. The Manuscript rail contains only volumes, arcs, and chapters; its newer live-insertion drag behavior is retained. **Open in editor** uses the shared primary clay button.

**Sunken Clay studio:** The three-pane desk uses recessed clay slabs. Write has a segmented format track, recessed prose canvas, and a footer for word count, reading time, save status, Preview, and Publish. Inline Index mentions open a portrait card and link to the dossier. Pieces and dossiers surface color-coded feature tags; the Chapter Appearance Graph shows where a component appears across the manuscript. Atlas groups Temporal and Studio tools above its recessed canvas, with a floating map tool dock.

**Editorial Chronology:** The precision Timeline keeps its 0–100 saved axis, with act/chapter bands above a dedicated tick ruler, diamond milestones, compact span bars, and a draggable navigator over the full story. Linked chapters use their earliest linked event, otherwise their manuscript position. Lane filters include Characters, Places, Notes, custom Index categories, and occupied legacy lanes. Dragging previews a lane and tick and saves only on drop; selected spans show both edge guides. Causality arcs read `triggers`, `follows`, and older Flow links. Split view pairs Timeline and Atlas at the same playhead. **Show on Map** persists separately from the placement link, so hiding an event does not remove its place.

The planning rail is now **Index** (the internal persisted `codex` identifier is unchanged). Pieces category headings toggle their type/category filters. Authors can create typed character, place, or note categories; legacy records remain accessible, but empty Lore/world starter shelves are not manufactured. A selected character opens the full structured editor in the Pieces center instead of duplicating controls in the right inspector. **New character** expands the structured creation form. **Edit Chapter** opens the manuscript. Summary saves omit legacy Purpose metadata; Purpose is no longer shown in either chapter inspector.

**Timeline:** the only empty default rows are Characters, Places, and Notes. **Add row** creates an author-defined typed category. Occupied saved legacy lanes stay visible so existing events are not lost. Dragging snapshots lane geometry and keeps saved membership/packing stable until commit; cancellation does not save. The framed plot has a lane axis and a pinned **Story progress** ruler from 0% (start) to 100% (end). Vertical guides project each point and both span endpoints onto that story-relative scale; the ruler shows the exact position or range for a selected or dragged event.

`HearthWriteStoryManager.php` loads `HearthWriteStoryManagerIndexCategories.php` for custom Index category mutations; Timeline and Index share those categories.

**Atlas (Map):** New Map offers Image Upload (JPG, PNG, or WebP, up to 5 MB), Floorplan, City & Transit, Regional World, and Star Sector. Procedural maps regenerate from a saved seed; existing sketch and image maps still open. Simple Mode provides Select, Pin, Region, Route, and Label. Regions support freehand drawing or clicked vertices; routes use waypoints and a solid or dashed stroke. Studio Tools adds preset, seed, and saved layer visibility and opacity. Map and marker inspectors can create and open child maps; use the breadcrumb to return to a parent. Maps remain private to authors.

**Temporal Atlas:** Temporal is off on new maps; Simple Mode shows base markers without a scrubber or keyframe controls. Turn Temporal on to play or scrub the story-relative T0–T100 axis or jump to an event dot. Set inclusive lifespan bounds in a marker's Temporal State inspector. Drag or recolour a marker, edit its keyframe label or visibility, then select **Save Keyframe** before moving the playhead; unsaved keyframe edits are discarded on seek. Each marker supports up to 24 removable keyframes. Pins move smoothly between keyframes; regions change at the saved times. Use the Markers list to select a hidden marker. A character trail numbers events up to the playhead that link that character and a location pinned on this map, using the pin's position at each event. **Compare** holds the current time as T1 and shows it as dashed ghosts while you scrub T2. On desktop, **Split** shows Atlas and Chronology together on the same playhead.

**Continuity Radar:** The Atlas and Timeline inspectors check saved events and links locally for character overlaps across places, starts outside marker lifespans, reversed causal order, and event locations without a pin on any map. Selecting a finding opens its event or marker and seeks to the relevant tick when known. The checks do not read manuscript text or change records.

**Settings (Studio):** `?hw_dashboard=settings`. Three raised trays - Account, Studio, Profile & site - contain whole clickable anchor rows with an icon and current-value line. There is no redundant Open Settings hub action or Open/Art/Monetization action pill. Only Author Profile retains **Customize Profile**. Values come from existing getters (account email/verification, privacy and DM policy, content prefs, notification on/off, account status, art notify cadence, UI theme/scheme, unread notification count). Story boards and support links use the same story set as the Community panel (`hw_ad_community_author_story_ids()`, cap 100, no scheduled posts). Support links are one `hw_support_url` read, counted with the same http(s) check as `hw_story_support_url()`. Open reports are one prepared count of the same targets as the Community list. Creator payouts reads the stored Stripe account id only: **Not connected** when it is empty, **Status unknown** when an id is stored. Settings does not call Stripe. A row whose destination does not exist is omitted (Direct messages when messaging is off). An unverified email adds one warning tray. There is no “Coming later” note. Module: `HearthWriteAuthorDashboardSettings.php`.

**Community (Studio):** `?hw_dashboard=community`. Title is “Community Studio”. Header actions are **Browse hub** (`/communities/`) and **Create a community** (jumps to the form). KPI tiles — Topics, Replies, Unanswered, Open reports — render only when the topics table exists; a real zero still shows. Open reports is one count of the same targets as the list (topic, reply, story art, and art submissions) for the stories on the page. The left column is Story boards (cover, topics / replies / unanswered, **Open** to the discussion board, and **Room** for the existing story-room link or `hw_ad_community_open_story_room`), Hottest topics (existing vote rail, `hw_community_vote`), and Unanswered (Reply). Story boards, those topic trays, and Open reports are lists. The last-activity line is omitted when the topics table is missing. **Open discussion board** shows only when the hottest topics belong to one story. The right column is Open reports (**Dismiss** / **Hide & resolve** via `hw_ad_community_report_resolve`, which removes the report row) and My Communities plus the create form (`hw_social_community_create`, nonce `hw_story_nonce`). Deltas are omitted. Empty wells are one line. Data stays in `HearthWriteAuthorDashboardCommunity.php`; markup is `HearthWriteAuthorDashboardCommunityRender.php`.

**Art (Studio):** `?hw_dashboard=art`. Title is “Story art”. The header action is the existing notify-me select (`hw_story_art_notify_pref`: on each submission or daily digest). KPI tiles — Pending, Approved, Stories with approved art, Blocked — render when `hw_art_submissions` exists. Pending is the queue on the page (`hw_story_art_pending_for_author`, 80 cards). Stories with approved art counts stories that have an approved row. Blocked is the ban-row count. Deltas are omitted. Each story with a pending queue is a slab (count, link to that story’s Art tab) of the existing queue cards (`hw_story_art_render_queue_item`; approve, decline, report, stop submissions — same `hw_story_nonce` AJAX as the story tab). Side trays: Blocked from Art (**Allow again** is `unban_user`) and Recent decisions (reviewed approved/declined rows). Empty wells are one line. Module: `HearthWriteAuthorDashboardArt.php`.

**Monetization (Studio):** Title row is “Monetization”. Overview’s actions are Open Wallet and Start a campaign (the Promotions tab). The other tabs use Open Wallet and Buy Embers (`/wallet/#buy`). The six tabs are a recessed tray (Overview, Earnings, Payouts, Tips, Paid chapters, Promotions). Promotions shows a count only when at least one campaign status is `open`. Numbers come from `hw_author_dashboard_monetization_earnings()` (Embers ledger), wallet/Stripe helpers, `hw_ad_campaign_list_for_user()`, and `hw_ad_campaign_community_pool()`. Cash-outs are `spend` rows whose reason is `payout`; a reversed payout (idempotency key plus `:reverse`) is left out. “This month” and “Tips this month” are the site-local calendar month. Their delta is that month against the previous calendar month (“vs last month”), or “New this month” when the previous month is 0. Lifetime earned and cashed-out totals have no delta. “Impressions · 30d” is the rolling 30 days against the 30 days before that (“vs prev 30d”), or “New this window” when the previous window is 0. A delta is omitted when both sides are zero. Lifetime, source totals, cashed out, the month pair, and the 12-month chart are SQL sums (`%i` table identifiers). The tip and payout lists stay the newest 12 rows of a 400-row read. “Lifetime earnings by source” is lifetime `by_stream`. Overview’s Request payout link opens the Payouts tab. That tab’s amount defaults to the minimum, and submit stays disabled when the withdrawable balance is below the minimum. Payout history’s transfer estimate is `hw_monetization_split_amount` on the gross cents. The compact campaign Budget column is `gross_embers`. The 12-month chart reuses the Analytics axis helpers (`hw_ad_analytics_axis`). The overview chart names earned Embers only. It is one line, “No earnings in the last 12 months.”, when every month is zero. Fee matrix cells are keep/platform from the fee helpers, under the column header “You keep / platform”, with no policy notes. Tips list date, story (when the ledger meta has `story_id`), and the credited Embers. Support links use `hw_story_support_url()` and open Manage Story, which already saves `hw_support_url`. Paid chapters show the platform gate (`hw_paid_chapters_enabled`) and whether Stripe checkout is configured. Campaign create, pause, resume, cancel, Connect, and payout still post the existing AJAX actions. There is no Guidebook article for campaigns or cash-outs, so those explainers are not on the page. Earnings, tips, and paid chapters link to the existing Guidebook topic `supporting-authors`. Supporter names, payout-account last4, entitlement readiness, and a 30-day impression series (when `hw_ad_impressions` is missing) are omitted because the ledger does not store them.

**Stories:** `?hw_dashboard=stories` (Drafts is the same page with `hw_stories_status=draft`). The title row is “Your Stories”, a search well (“Search stories...”), and Create New Story. It uses the same shared 1344px Studio frame as Overview and Analytics. The KPI slab is Readers (distinct catalog readers from tracking marks), Views (sum of `total_views` when any story has that meta; otherwise all-time open events), Avg rating (mean of stories rated above 0), and Chapters (sum of chapter counts). The Views tile is omitted when no story has `total_views` and `hw_tracking_events` is missing or the count query returns null. A real count of 0 still shows 0. A tile is omitted when its source is missing. A delta is the current window against the previous window of the same length and is omitted when either side is missing or both are zero. Rating has no prior-period snapshot, so it has no delta. The readers delta counts distinct open events in each window. The views delta counts open events and is omitted when that count is null. The chapters delta counts chapter posts dated in each window. All stories has the count, a Shelf | List toggle (`hw_stories_view`, otherwise `localStorage` key `hw_stories_view`), Status (the URL filter is the first value only), and Sort. Filtering stays in the browser. Shelf mode is the studio-shelf island with `mode: "wall"`: shared kit covers at 156px, as many as the rail can hold, each row on its own plank. The wall track is the full width of the well, so the plank spans the well and a short last row keeps the full-row gap at the kit cover size. Under a cover: one-line title, the momentum chip when the score maps to one (Draft replaces it), then readers, rating, and chapters when those values exist. No cover uses the kit cloth face. Covers open the story’s Manage view. List rows are a small cover, title, meta (status, first genre, chapter count, updated time), Readers / Views / Rating, the same chip when one exists, and Manage. A row with no chip does not emit an empty cell; the chip column stays aligned by grid placement. At 720px and below, the metrics hide and the chip sits on the second row under the title. Views are `total_views` only; a missing number is an em dash. Need care lists non-draft stories with an existing attention flag. One reason, in order: no chapters, no cover, fewer than 5 chapters, or no update inside `hw_ad_stories_quiet_after_days` (default 14). Add chapter uses the existing new-chapter URL. Ready to publish is the draft with the most of these checks done (tie: most recently updated): Title & synopsis (`hw_story_synopsis_text()`, which reads `hw_story_synopsis`, then `synopsis`, then the excerpt), Primary genre, Hook (`hw_story_subtitle`), Content rating, Cover art, First chapter. Both panels are printed with `data-status` (each Need care row, and the Ready panel). Status (`hw_stories_status`, then the Status select) shows them: All shows both; Drafts shows Ready to publish and hides Need care; Published, Paused, and Completed show Need care rows of that status only and hide Ready to publish. A panel with no visible rows is omitted. An author with no stories sees “No stories yet.” and no tiles, shelf, or side panels.

**Studio shell:** One raised clay rail (Overview, Stories, Analytics, Almanac, Community, Art, Monetization, Settings) and a title row: Cormorant title on the left, actions on the right. The shell uses the same `--gx` inset as the global nav. Stories sets that inset to 48px so the shelf can grow with the window. Overview’s title is “Writing Studio”; its actions are the 30/60/90-day range, New Story, and Continue Writing. Count badges render only when a real count is above zero: Stories (the author’s story count), Community (open reports on the author’s story spaces, after the replies table is confirmed), Art (`COUNT(*)` of pending screen-pass submissions on the author’s story ids). The rail has no brand block, Emberwright card, or milestones.

**Overview:** Hero is a 2×2 of Readers, Follows, Fan Score, and Lifetime Embers. The Embers tile and the Earnings slab share one ledger pack per request (`hw_author_dashboard_monetization_earnings`, static-cached). The tile is that pack’s lifetime and is omitted when the Embers ledger table is absent. This month’s headline is the sum of the same credit-type buckets (tips, jobs, gifts, and a named remainder such as Refunds when a non-ad refund exists). A delta line is shown only when a real comparison exists. Momentum sits beside the tiles (score, status word, data-range line chart). The series does not carry real chapter-release, review, or follower events, so the chart has no event chips. Under that, a 1.5fr / 1fr grid: Your top stories, Drafts, Schedule | Earnings, Insights, Recent activity. Your top stories is the studio-shelf island (`frontend/src/islands/studio-shelf/`, Vite entry `studio-shelf`). PHP (`HearthWriteStudioTopStories.php`) prints the slab header and a JSON payload (`mode`: `top` on Overview, `wall` on Stories) plus a title-link fallback. The island mounts the shared kit covers and planks (`Book`, `Cap`, `Plank`) in one ShelfRow fitted to the rail, so the plank spans that well. The scrolling rail is not part of this island. Cover URLs are the uncropped `large` attachment (the same source as Collections), not the square `thumbnail` crop; a story with no real cover leaves the URL empty so the kit paints cloth. Covers link to the story’s Studio manage view. Recent activity text is DM Sans at 13px, and the avatar initials are the actor’s (the reader, or the author on a self event such as a publish). The caption is the momentum word (Surging, Strong, Rising, Building, Quiet) when that score exists, then readers and follows when those meta keys exist. A story with no cover uses the kit cloth face. Empty panels are one line. Insights tiles with no real value are omitted; if none remain, the slab is the line “No insights yet.” Earnings rows come from that same pack: Tips when the ledger exists; Jobs Board and Peer gifts only when this month is above zero; a remainder row only when one exists, labelled by its entry type (Refunds for a non-ad `escrow_refund`). Memberships, ad revenue, and unlock revenue have no credit source and are omitted.

**Creator onboarding** (`/creator-onboarding/`, step 1): `body.hw-creator-onboarding-page` paints the clay room canvas and hides the Kadence entry title. Later steps are not a separate page skin.

**Readers KPI validity:** Catalog “Unique readers” is **`COUNT(DISTINCT reader_key)`** across the author’s stories from `hw_tracking_marks` — **not** a sum of per-story `hw_story_unique_reader_count` (which double-counts the same person across titles). Authors reading their own work still count. Follows are the sum of `follow_count` on the author’s stories when that meta exists.

---

# Story & chapter URL import

Create Story and Chapters share one URL core (`HearthWriteImportUrl.php` + adapter registry in `PHP/import/` + `hw_import_validate_result`).

| Tier | Platforms | Behavior |
|------|-----------|----------|
| **Certified** | Royal Road, Scribble Hub, AO3, Wattpad, Inkitt, Tapas (novels), FanFiction.net / FictionPress, WebNovel, SpaceBattles, Sufficient Velocity | Dedicated TOC + chunked chapter body fetch; truncation (“Read more” / paywall stubs) flagged; fail hard on empty TOC / missing titles where applicable |
| **Assisted** | Patreon (default) | Clear export/paste guidance; optional single **public** post may import as supported+review |
| **Supported** | Soft-blocked or incomplete dedicated parses (e.g. WebNovel challenge pages, missing Wattpad parts) | Dedicated host detection; always review |
| **Best-effort** | Other public HTML | Generic TOC heuristics; always `needs_review` |

**Adapter registry:** `PHP/import/HearthWriteImportAdapterRegistry.php` + one file per platform under `PHP/import/adapters/`. Detection, host allowlists, fiction/chapter parse, and verification eligibility dispatch through the registry (adapter version `2.0.0`).

**Flow:** detect platform → fetch TOC (SSRF-safe) → session token → `hw_import_fetch_url_chunk` / `hw_ad_chapter_import_fetch_chunk` fills bodies in batches → truncation detect → review → attest/commit (Create Story) or append drafts (Chapters).

**Provenance meta:** `hw_import_source_url`, platform, quality tier, adapter version (story + per-chapter source URL when known).

**Caps:** filterable max chapters (default 300); parse URL rate ~6/hour; chunk ~20/min. Offline fixture gate: `tools/hw-test-import-suite.php` (parser + url + gate + trust + fuzz + fuzz-url + flow + scale + hostile + endpoint). The `fuzz` section is a deterministic document generator/fuzzer (`tools/hw-import-doc-fuzzer.php`) that emits TXT/MD/DOCX/EPUB with varied heading conventions, encodings (UTF-8 BOM, UTF-16 LE/BE, Windows-1252, ISO-8859-1), and hostile payloads, then asserts roundtrip invariants (title, chapter count/titles, per-chapter markers, no cross-chapter bleed, no active markup, non-ASCII encoding round-trip). The `fuzz-url` section (`tools/hw-import-url-fuzzer.php`) applies seeded DOM mutations to the offline URL fixtures (wrapping, attribute reordering, whitespace, entity encoding, chrome injection, host casing, script injection, truncation, null bytes) and asserts differential invariants: benign mutations must reproduce the untouched parse, and hostile mutations must never fatal or leak active markup. The `flow` section (`tools/hw-import-flow-fuzzer.php`) runs generated documents through parse → attest → commit → publish gate → trust fingerprint and asserts DB invariants (provenance meta, chapter posts, no cross-chapter bleed, `hw_content_sha256`/`hw_content_simhash`). The `scale` and `hostile` sections (`tools/hw-import-scale-fuzzer.php`) prove large-document correctness (1000-chapter TOC, single-chapter fallback, `HW_IMPORT_URL_MAX_CHAPTERS` cap) and graceful failure of corrupted DOCX/EPUB (non-zip, missing `document.xml`/`container.xml`/OPF, invalid XML, empty body, path traversal). Live adapter drift: `--live-smoke` with `tests/import/live-corpus.json` (see `live-corpus.json.example`); legacy `HW_IMPORT_LIVE_RR_URL` / `HW_IMPORT_LIVE_SH_URL` or `tests/import/live-urls.local.json` still work. Offline fixture gate also runs in CI via `tests/integration/ImportSuiteTest.php`; live corpus smoke via `tests/integration/ImportLiveCorpusTest.php` (`@group live`, scheduled `.github/workflows/import-live-smoke.yml`). Generate copyright-safe fixtures from saved pages with `tools/hw-generate-import-ghost-fixture.php`. Studio UI smoke: `infra/browser/tests/import-studio.spec.js`.

**Paste/TXT/DOCX:** Prologue / Epilogue / Interlude / Author's Note / Volume / `Ch.` headings split as chapters (fixture-locked). Short story titles before the first heading are preserved. DOCX Word `Title`/`Subtitle` styles map to story title/synopsis (not empty chapters). Messy RR/SH HTML fixtures cover ads, Start Reading CTAs, and noisy TOC chrome. Commit rejects all-empty included chapters; review UI surfaces `review_reason` and blocks 0-word commits.

**Non-goals:** login/CAPTCHA/headless scraping, cover download, live re-sync, Tapas comic image pipelines, Patreon patron-only session scraping.

---

# Story creation validity & trust checklist

Canonical readiness / originality contract. Code: `HearthWriteRateLimit.php` (`hw_publish_gate_story` / `hw_publish_gate_chapter`), `HearthWriteStoryTrust.php` (discovery, import ownership enforce, fingerprints, reports).

The write flow is four clay steps: Creator, Profile, Story draft, Draft ready. “Skip for now” is the only dismissal and sits in the page header. There is no first-chapter, publish, or schedule step in this UI.

`/creator-onboarding/` is step 1 (feature tiles and the reader record) and step 2 (`?hw_onboard_step=2`, author profile). A logged-in creator is sent to the Studio unless the request is step 2. The page title is “Become a creator” on that onboarding path. An already-creator opening Write uses the same layout with the title “Create a story”. The Studio rail is hidden for every create-story step, and the trays sit in the shared 1344px frame (main about two thirds, side tray about one third). `/studio/?hw_dashboard=create-story` (no flow, or `hw_cs_flow=fresh` with the identity step) is the story-draft form. `hw_cs_flow=import` is the same step with the file drop zone, paste, and the Import from URL tray. A file’s analysis stats stay hidden until a real parse returns. Draft ready is `hw_cs_flow=fresh&hw_cs_step=review-launch`. The Collections promo strip is omitted on `/creator-onboarding/` the same way other editorial shells skip it. The reader record labels finished stories as “Stories finished”. Profile banner choices are equal clay tiles (Walnut, Ember, Moss, Herringbone) and toggle locally; this screen still does not save a banner. Upload and Continue use those labels.

Normal Create Story draft saves still require the title, description (up to 2,000 characters), primary genre, subtitle/hook, and content rating. The Studio form shows hook and rating when the request has no verified onboarding nonce. Only that user-bound nonce (`hw_cs_onboarding_draft`) enables the onboarding draft mode, which relaxes the hook and rating checks; a client-supplied `context=onboarding` alone is ignored. Hook and rating stay required to publish and appear on the Draft ready checklist. Tags stay recommended. Imports use the same validation split. Saving a draft applies a posted primary genre and the tags the form sends, and keeps secondary genres the form does not edit. A successful Save draft follows the existing success payload and opens Draft ready. Completed stepper pills link back to their step. Draft ready shows the synopsis and whether the story has a cover, and its actions are Writing Studio, Edit details, Upload cover, Chapter Manager, Import chapters, My Stories, then Back and Open Story Manager. Branding, chapters, reader experience, monetization, publishing, and the import processing, review, and complete states use the same clay trays, buttons, and fields. Gap and Back links that used to target publishing now open the story-draft step.

Reader-record counts are stories finished (`hw_profile_reader_stats()['finished']`), follower meta, and the prompt streak from `hw_reader_milestones_gather_signals()`. There is no user-level comment count, so that tile is omitted. Saved-as-draft and before-you-publish rows are the story’s title, excerpt, genre, tags, cover (`hw_story_has_cover()`), and live chapter count (`hw_story_live_chapter_count()`), plus publish gaps. Import “also supported” rows come from registered adapters.

Creator onboarding reuses `hw_profile_save` for bio, display name, handle, and genre selections. Name and handle update existing WordPress user fields; selected genres use the existing `hw_profile_identity_tags` profile field and are matched against the existing genre taxonomy. Portrait upload reuses `hw_profile_upload_avatar`. The portrait and Upload portrait control sit on the profile form; Live preview repeats the saved portrait. Banner presets on step 2 show the saved preset from `hw_profile_banner_config_get()` as plain clay tiles; this screen does not save a banner. Banner controls remain in the Profile editor.

## Every story (fresh + import)

| Check | Gate | Enforcement |
|-------|------|-------------|
| Title | Block readiness | `hw_publish_gate_story` |
| Synopsis (`hw_story_synopsis` / excerpt) | Block readiness | `hw_publish_gate_story` |
| Cover | Discovery blocker (warn on health) | `hw_story_discovery_eligible` |
| ≥1 **live** chapter with body | Discovery blocker | `hw_story_live_chapter_count` |
| Chapter title + body | Hard block chapter→`publish` | `hw_publish_gate_chapter` + `hw_ad_ajax_chapter_save` |
| Content rating | Discovery blocker | `hw_story_content_rating` |
| Young-account daily caps | Soft limit | create/import/publish caps for accounts &lt; 24h |

## Imported stories (stricter)

| Check | Gate | Enforcement |
|-------|------|-------------|
| Rights attestation | Required before draft commit | Create Story import commit |
| Ownership verification (RR/SH/WP token) | Required for public chapter publish | `hw_publish_gate_import_ownership` (enforce) |
| Publish gate meta | `allow` / `review_required` / `blocked` | Wired on chapter save + discovery |
| Provenance | Audit | `hw_import_source_url`, platform, hash, adapter |
| Cross-user source-hash | Soft flag | `hw_import_find_duplicate_cross_user` |
| Content fingerprints | Quarantine on near-dup | `hw_content_sha256` / `hw_content_simhash` on publish |

## Fraud / ops

| Check | Notes |
|-------|--------|
| Report story | Story page form → `wp_hw_trust_reports` (+ moderation queue when logged in) |
| Staff lookup | AJAX `hw_story_trust_staff_lookup` (editors+) by URL / hash / title |
| New-account discovery delay | Young accounts off shelves until aged or import verified |

**Explicit non-goal:** whole-internet plagiarism APIs.

---

# Analytics Philosophy

Analytics should be:
- actionable
- visual
- creator-friendly
- emotionally motivating

## Information architecture (5 tabs)

Clay v8 layout. The Studio shell owns the “Analytics” title. Story and range sit in the header cluster; the five tabs are one full-width bar of links (`aria-current="page"` on the active link). Charts are server-rendered SVG in `HearthWriteAuthorDashboardAnalyticsCharts.php` (no Chart.js, no map library). A missing series is one line in the well. There is no demo/sample chart mode.

Overview and Audience share one range allowlist, `hw_ad_studio_range_days()` (30/60/90/All time, where `0` / `hw_range=all` represents All time). Values outside that list (`7`) and custom `hw_start` / `hw_end` are ignored on this panel, so the select and both payloads use the same rolling window (or lifetime span on All time, which omits prior-period deltas). Total Views is the lifetime read total and does not show a period delta. Followers is lifetime `follow_count` when that meta exists, also without a period delta; the period follow count is the value only when that meta is absent. Visibility bars include a public-family score only when its meta key is stored, so the empty line shows when there is no shelf placement and no stored score. The retention curve plots a stored 0% for a milestone chapter the story has, and skips a milestone the story does not have. A followers bucket above zero is enough signal to draw the overview chart. Reception includes a **Rating History** trend slab (`hw_ad_analytics_rating_history`) plotting chronological cumulative average rating across the active `30 / 60 / 90 / All time` window. Overview includes **Funnel Diagnostics** (`hw_ad_analytics_funnel_diagnostics`) and a **Share & Promote** kit (tracked UTM link builder, copyable promo snippet, and downloadable 1200×630 PNG promo card via `hw_seo_og_card_url`).

| Tab | Slug | Purpose |
|-----|------|---------|
| **Overview** | `overview` | Story hero (cover, health ring from the momentum/retention/fan average when that average exists, momentum), six KPIs, unique-readers chart with chapter / campaign / ranking marks, Visibility (shelf chips + L2 bars), Recent Activity |
| **Audience** | `readers` | Growth, Total Readers / Fans / Added to Lists, reader status, composition, new vs returning, sources, country share as ranked bars, devices, reading-time heatmap |
| **Retention** | `retention` | Retention curve, completed-story count when chapter-1 opens exist, sessions, weekday vs weekend when both samples exist, highest drop-off, length bands |
| **Chapters** | `chapters` | Lifetime ledger: number, title, opens, completion, continue-to-next, average read, comments, signal. No likes column |
| **Reception** | `reception` | Public rating, star histogram, category scores, fan score meters, written reviews |

Legacy query params (`audience`, `reading`, `engagement`, `content-performance`, `discovery`, `ratings-reviews`) normalize via `hw_ad_analytics_normalize_tab_slug()` (`content-performance` → Chapters, `reading` → Retention, `audience` → Audience).

Unfinished / noisy candidates (cohorts, Passion Index, ranking history, search A/B, NLP themes, a world map) stay **out of the DOM**. Geography is the privacy-threshold country list, drawn as bars. Community totals are still computed for the audience payload and are not a slab on this layout.

## Key metrics (author-facing)

- Fan Score (story devotion) + strong-fan share
- Retention / drop-off / session depth
- **Per-chapter ledger** (lifetime `hw_chapter_*` meta; low-sample gate at &lt;3 opens; comments, not a likes column)
- Momentum and public L2 placements (real snapshot membership)
- Return readers, follows, ratings
- Update timing (weekday vs weekend session length)

Code: `HearthWriteAuthorDashboardAnalyticsData.php`, `HearthWriteAuthorDashboardAnalyticsCharts.php`, `HearthWriteAuthorDashboardAnalyticsRender.php`, `HearthWriteAuthorDashboardAudienceData.php`, `HearthWriteAuthorDashboardAudienceRender.php`, plus Wave 2 deep analytics (`HearthWriteAnalyticsDeepData.php`, `HearthWriteAnalyticsDeepRender.php` — Schema v26 `hw_chapter_dropoff_buckets` & `hw_tracking_session_attribution` powering Chapter Drop-Off Decile Bands, Arc/Volume Rollups & Length Sweet-Spot, Binge-to-Wait Conversion, Release-Day Velocity, Silent Loyalists, UTM/Promo → Ch. 3 Retention, and Index Entity Engagement). Wave 3 Studio additions (`HW_SCHEMA_VERSION = 27`): Native Author Shout-Out Swaps (`HearthWriteShoutouts.php`), Beta Circles & Tracked Redlines (`HearthWriteBetaCircles.php` + lazy `BetaRedlinePanel.tsx`), lazy `BacklogRunwayCard.tsx` on Story Manager Home, returning-reader Arc/Chapter Recaps (`HearthWriteReaderCodex.php`), and Weekly Prompt → Story Promotion (`HearthWriteArenaPromote.php`). Styles: `CSS/HearthWriteAuthorDashboardAnalytics.css`.

---

# Discovery Philosophy

Creators should understand:
- why stories perform
- how visibility works
- what influences rankings

Goal:
Transparent discovery without revealing exploitable systems.

---

# Publishing Philosophy

Hybrid publishing model:
- low friction initially
- progressive trust systems
- quality gates over time

Publishing requirements:
- cover
- synopsis
- first chapter

---

# Future Systems

Potential additions:
- AI recommendations
- writing goals
- release scheduling
- audience segmentation
- monetization optimization
- branch analytics
- fan heatmaps