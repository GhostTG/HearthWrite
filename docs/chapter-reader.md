# Hearthwrite chapter reader system

Engineering reference for the **singular `chapter` reading experience**: cinematic layout v1, optional **multi-chapter streaming**, **scroll/time tracking**, **session state**, **typography tools**, and **per-chapter discussion / reactions**.

| Layer | Primary files |
|--------|----------------|
| Reader UI + streaming + progress chrome | [`HearthWriteChapterReader.js`](../wp-content/themes/kadence-child/JS/HearthWriteChapterReader.js) |
| Reader + layout shell (PHP, REST payload) | [`HearthWriteChapterReaderRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterReaderRender.php) (`hw_chapter_layout_v1_*`, `hw_chapter_reader_payload_for_id`); chrome markup helpers (dock, Contents, Display accordion, next card, boot script, enqueue) in [`HearthWriteReaderChrome.php`](../wp-content/themes/kadence-child/PHP/HearthWriteReaderChrome.php); chrome behavior in [`HearthWriteReaderChrome.js`](../wp-content/themes/kadence-child/JS/HearthWriteReaderChrome.js). Prefs persistence: [`HearthWriteReaderPrefs.php`](../wp-content/themes/kadence-child/PHP/HearthWriteReaderPrefs.php). |
| Scoped CSS | [`HearthWriteChapterReader.css`](../wp-content/themes/kadence-child/CSS/HearthWriteChapterReader.css) (page shell, discussion body), [`HearthWriteReaderClay.css`](../wp-content/themes/kadence-child/CSS/HearthWriteReaderClay.css) (clay stream, chapter head and foot, next card), [`HearthWriteReaderDock.css`](../wp-content/themes/kadence-child/CSS/HearthWriteReaderDock.css) (pill, sheets, accordion), theme hex in [`tokens/hw-reader-clay.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-reader-clay.css) |
| **First-party tracking** (opens, milestones, time, complete) | [`HearthWriteTracking1.php`](../wp-content/themes/kadence-child/PHP/HearthWriteTracking1.php) (AJAX handlers + **inline** `hw-chapter-tracking` bootstrap) |
| Discussion drawer (lightweight client + AJAX) | [`HearthWriteChapterDiscussionReader.js`](../wp-content/themes/kadence-child/JS/HearthWriteChapterDiscussionReader.js), [`HearthWriteChapterDiscussion.php`](../wp-content/themes/kadence-child/PHP/HearthWriteChapterDiscussion.php) |
| Enqueues / config merge | [`functions.php`](../wp-content/themes/kadence-child/functions.php) |

Related: [`tracking-system.md`](tracking-system.md), [`interaction-system.md`](interaction-system.md), [`database-schema.md`](database-schema.md), [`story-page-system.md`](story-page-system.md).

---

## Reader philosophy

1. **Immersive, low-chrome reading:** Layout v1 wraps chapter content in a **`.hw-chapter-reader.hw-rd[data-hw-chapter-layout-v1]`** shell: a top progress strip (`.hw-rd-top`), the stream, and a bottom pill (`.hw-rd-pill`) with three buttons — Contents, Distraction-free, Display. Scoped CSS avoids polluting non-reader templates (`body.single-chapter` patterns in CSS).
2. **Server-rendered first chapter:** Initial HTML comes from PHP (`hw_chapter_layout_v1_render`); subsequent chapters can be **hydrated from REST** for seamless reading without full page loads.
3. **Truth on the server for engagement:** Opens, scroll milestones, dwell time, and completion hit **WordPress AJAX** (`admin-ajax.php`) so tracking tables and post meta stay authoritative.
4. **Client conveniences:** Typography, distraction-free mode, auto-advance, and **scroll position bookmarks** are **localStorage/sessionStorage**–backed UX—**not** the canonical substitute for `chapter_progress` Pods meta (but `hw:readingProgress:{storyId}` tracks farthest chapter for TOC chrome).

---

## Immersive reading design

- **Distraction-free:** the pill button (`[data-hw-distraction-toggle]`) toggles `hw:readerDistractionFree` and `body.hw-distraction-free`; the top strip and the site nav tuck away and Escape exits.
- **Themes:** four tiles, in order Ember (default when `hw:readerTheme` is unset), Dark, Light, Sepia — no sun or moon icons or labels. `hw:readerTheme` stores the class name (`hw-reader-theme-ember|dark|light|sepia`); anything else means Ember. `applyReaderTheme` sets the class on the reader root and stamps `html[data-hw-reader-scheme]` (the slug) plus `html[data-hw-scheme|data-hw-palette|data-theme]` (`light` for Light and Sepia, `dark` otherwise); the `hw-reader-boot` inline script in `<head>` does the same before first paint. All reader hex lives in `CSS/tokens/hw-reader-clay.css`: Ember is the sitewide dark clay set, Dark overrides to true black (near-black page, neutral light-grey text), Sepia overrides to a warm paper set, Light is the sitewide light clay set. `HearthWriteChapterReader.setThemeFromSiteScheme` still maps the nav day/night switch onto Ember/Light. The Discussion palette (`--hw-disc-*`) and legacy `--hw-reader-ui-*` are derived from the clay tokens in the same file, so every theme reskins them.
- **Display sheet:** the Display pill opens a sheet with an accordion (Text, Layout, Theme, Reading behavior; one section open at a time, Text open first) and a Reset to defaults footer with an inline confirm. CSS variables `--hw-reader-font-scale`, `--hw-reader-line-height`, `--hw-reader-width` are driven by the controls (`data-reader-font`, `data-reader-line-height`, `data-hw-reader-width-preset`); width presets narrow 640 / comfortable 820 / wide 1200, line spacing compact 1.2 / comfortable 1.75 / spacious 2.25. Font decrease/increase support **hold-to-repeat**. Persisted under `hw:readerFontScale`, `hw:readerLineHeight`, `hw:readerWidth`, `hw:readerWidthPreset`. `HearthWriteReaderChrome.js` owns font family, paragraph spacing, alignment and brightness (`hw:readerDisplay:v1`; `data-hw-rd-font|para|align` on the root and `--rd-bright`), the sheet open/close, Reset (through `HearthWriteChapterReader.getToolDefaults` / `setToolSettings` / `applyReaderTheme` / `setAutoAdvance`), and syncs theme, size and line height to the account (`hw_save_reader_prefs`, user meta `hw_reader_prefs_v1`). After editing reader CSS/JS, run `npm run minify:theme` in `frontend/` — production serves `.min.*` siblings when `SCRIPT_DEBUG` is off.
- **Scene breaks:** an `<hr class="hw-scene-break">` inside `.hw-chapter-body` renders as a centered break. Chapter summary, purpose, and the story brief are author-only meta and are not part of this HTML.
- **Codex mentions:** a chapter span with `data-hw-mention` is the entry's current name as plain text. `hw_chapter_mentions_plain` runs on `the_content` at priority 8 and again inside `hw_chapter_reader_payload_for_id` before that filter. Readers do not see a chip or a leading @.
- **Modals / drawers:** Discussion can open in animated panels (`toggleDiscussion`). Chapter emoji picker is retired (stubbed AJAX; UI removed from discussion shell).

---

## Chapter navigation flow

1. **Initial load:** `the_content` filter `hw_chapter_layout_v1_filter_content` replaces raw chapter post content with **`hw_chapter_layout_v1_render()`** when the body does not already include `data-hw-chapter-layout-v1`.
2. **In-page stream:** `[data-hw-reader-stream]` holds one or more **`[data-hw-stream-chapter]`** sections (`.hw-reader-chapter`). The first section matches the requested chapter; **Continue** / scroll prefetch can **append** more sections.
3. **Active chapter:** `IntersectionObserver` + viewport-center heuristics pick the dominant section; **`updateActiveChapter`** updates TOC highlight, footer prev/next `href`s, **`history.replaceState`** to the active chapter permalink, `document.title`, and `data-hw-active-chapter-id`.
4. **Bottom nav:** `[data-hw-footer-prev]` / `[data-hw-footer-next]` stay in sync with the **active section’s** `data-prev-permalink` / `data-next-permalink`.

---

## Tracking integration (two client layers)

### A) Inline chapter tracking (`HearthwriteChapter`)

Loaded from **`hw_enqueue_chapter_tracking_script()`** in `HearthWriteTracking1.php` as an **inline script** on `hw-chapter-tracking` (empty handle), localized as `HearthwriteChapter`:

| Behavior | Mechanism |
|----------|-----------|
| **Session id** | `localStorage` key `hw_story_session_{storyId}` — JSON `{ id, last_activity, chapters_opened_this_session, seconds_spent_this_session }`; 30 min idle → new id. |
| **Open** | On bootstrap: `post('hw_track_chapter_open', { session_id })`. |
| **Scroll milestones** | **Document-level** progress: `scrollY / (scrollHeight - innerHeight)`; at 25/50/75/90% posts `hw_track_scroll_milestone`; at 90% also `hw_complete_chapter`. |
| **Time** | Every 5s: accumulate seconds; flush batches ≥15s via `hw_track_chapter_time` (capped 300s server-side). |
| **Short chapters** | If `scrollHeight` is small (`hasMeaningfulScroll()` false), **auto-complete** after `autoCompleteDelaySeconds` (from word-count estimate). |

### B) Reader stream JS (`HearthWriteChapterReader.js`)

| Behavior | Mechanism |
|----------|-----------|
| **Per-section progress** | `sectionProgressPct` / `getChapterProgress` measure read position **inside the active chapter DOM**, not necessarily the whole document—supports **tall multi-chapter** pages. |
| **Completion** | `COMPLETE_THRESHOLD` **99.4%** section progress **or** **dwell path**: if `meaningfulScrollChapter` is false, a **~2.8s** timer (`SHORT_CHAPTER_DWELL_MS`) marks completed, reveals end-of-chapter UI, and **appends the next chapter** into the stream when available. |
| **Prefetch** | At **42%** (`PREFETCH_THRESHOLD`) begins `fetchChapterPayload` for `next_chapter_id`; at **58%** (`PRELOAD_NEXT_AT`) **appends** the next section into the stream for seamless scroll. |

**Engineering note:** On layout v1 pages, **both** scripts can run. The inline tracker’s milestones are tied to **window scroll vs entire `document` height** (grows as chapters append), while the reader’s **UI completion** is section-scoped. Operators should treat **server-side** `hw_track_*` handlers as source of truth for analytics; if duplicate or skewed milestone behavior is observed in long streams, consider gating the inline tracker when `data-hw-reader-stream` is present (future change).

**Server handlers** (all `check_ajax_referer('hw_story_nonce', 'nonce')`, logged-in + `nopriv`): `hw_track_chapter_open`, `hw_track_scroll_milestone`, `hw_complete_chapter`, `hw_track_chapter_time` — see [`tracking-system.md`](tracking-system.md).

---

## Progress systems

| Concern | Client | Server / meta |
|---------|--------|----------------|
| **Scroll % in chrome** | `sectionProgressPct`, `updateAllReaderProgress`, `[data-hw-focus-progress-status]` | — |
| **“Farthest chapter” for TOC** | `hw:readingProgress:{storyId}` JSON `{ id, index }` — only moves forward (`updateReadingProgress`) | Does not replace `chapter_progress` interaction |
| **Scroll bookmark** | `hw:scrollBookmark:{storyId}` — `{ chapterId, scrollY, index, savedAt }`; resume prompt uses **`sessionStorage`** dismiss key | — |
| **Book bar** | `[data-hw-book-progress]` fill width from computed chapter index / total | Initial value from PHP |
| **Canonical last read** | — | `chapter_progress` interaction + `hw_get_last_read_chapter_id` (updated on open in tracking handlers) |

---

## Session behavior

- **Tracking session:** `HearthwriteChapter` localStorage session id passed to every `hw_track_*` POST as `session_id`.
- **Reader session timer:** `sessionStorage` keys **`hw:readerSessionStart:{storyId}`** + **`hw:readerSessionLastActive:{storyId}`** drive the sidebar **`[data-hw-time-spent]`** label (`initSessionTimeSpent`). A gap of **5 minutes** away from the chapter page (navigate away / hide tab) starts a new UI session.
- **Server session rows:** `hw_tracking_sessions` updated from PHP when chapter open/time handlers run (`hw_tracking_session()`).

---

## Discussion / reaction systems

### Split responsibilities

- **Rich drawer (stream):** `HearthWriteChapterDiscussionReader.js` injects **`[data-chapter-discussion]`** into `[data-hw-discussion-drawer]` when a section is appended or opened; uses **`discussionActions`** map from `HearthWriteChapterReader` localized config (`hw_get_chapter_comments`, `hw_submit_chapter_comment`, `hw_vote_chapter_comment`). Emoji actions are stubbed server-side — do not treat as live product.
- **Inline discussion in reader markup:** PHP `hw_chapter_reader_render_discussion_section()` is the default paint path; `HearthWriteChapterReader.js` mirrors it for stream injects (forms, replies, votes, optimistic local comments when AJAX fails, `pendingCommentVotes` dedupe). Same nonce/ajax surface. The panel **starts collapsed** (`aria-expanded="false"`, panel `hidden`). Visual owner: `.hw-reader-discussion--hearth` with `--hw-disc-*` tokens remapped under dark / ember / light (filled Post Comment, toolbar + sort, horizontal vote rail, composer label). Do not alias ivory hub `hw-seg` / `hw-btn` onto reader tools or discussion. Failures surface via `hwToast` when available.
- **Auto-advance and the Next chapter card:** the card (`.hw-rd-next`) is rendered on chapter pages only. `[data-autoadvance="on"]` on the reader root (set by `refreshAutoToggle`, mirrored to `html[data-hw-autoadvance]` by the boot script) hides it in CSS; with Auto-advance on, the next chapter streams in by itself, otherwise the card (or the Contents sheet) opens it. The Discussion panel starts collapsed on a fresh tab; `hw:readerDiscussionOpen` in sessionStorage reopens it when the reader left it open earlier in the same tab (`HearthWriteReaderChrome.js`).

### Backend

- Custom tables: `hw_chapter_comments`, `hw_chapter_comment_votes`, `hw_chapter_emoji_reactions` — see [`database-schema.md`](database-schema.md).
- **Emoji reactions (retired):** AJAX handlers remain registered but are **stubbed** — get returns empty success; set returns `"Chapter emoji reactions are no longer available."` Table may retain historical rows. See [`interaction-system.md`](interaction-system.md).

### Reactions UI

- **Removed from the live discussion shell.** Reader JS comments note `/* emoji reactions removed */`. Leftover modal helpers/CSS may still exist as dead code until cleanup — do not document them as product UI.

---

## Scroll behavior

- **Passive listener:** `window.addEventListener('scroll', requestProgressTick, { passive: true })` batches work in `requestAnimationFrame`.
- **IntersectionObserver** on each `[data-hw-stream-chapter]` with thresholds `[0.1, 0.25, 0.4, 0.6, 0.8]` maintains `state.visibleRatios` for dominant chapter resolution.
- **Chrome flash:** `flashChrome` briefly shows top progress when chapter changes.
- **Desktop bars (min-width 721px), including on a chapter page:** `HearthWriteGlobalNav.js` tucks the site header on scroll down and brings it back on scroll up (`body.hw-nav-tucked`). The reader progress bar (`.hw-chapter-progress-chrome.hw-reader-progress-sticky`) is docked under the nav and translates off with it. It does not tuck while distraction-free is on (that mode uses the focus toolbar, which has its own hide-on-scroll). Reduced motion drops the transition.
- **Phone chapter page (max-width 720px):** the site nav auto-hide does not run. Phone reader chrome uses `body.hw-phone-reader-chrome-off` and collapses the progress bar on scroll down, and restores both on scroll up. Distraction-free on a phone hides the focus toolbar at the top and while scrolling down, and shows it on an upward scroll.

---

## localStorage usage (reader JS)

| Key | Purpose |
|-----|---------|
| `hw_reader_auto_advance` | `'1'` / absent — auto-append next chapter when section completes. |
| `hw:readerDistractionFree` | Distraction-free toggle. |
| `hw:readerDisplay:v1` | Display sheet settings owned by `HearthWriteReaderChrome.js`: `{ font, para, align, bright }`. Falls back to the retired `hw:roomReader:v1` once. |
| `hw:readerTheme` | Theme class string. |
| `hw:readerFontScale` | Typography. |
| `hw:readerLineHeight` | Typography. |
| `hw:readerWidth` | Pixel width (snapped). |
| `hw:readerWidthPreset` | `narrow` / `comfortable` / `wide`. |
| `hw:readingProgress:{storyId}` | Farthest `{ id, index }` for TOC completed styling. |
| `hw:scrollBookmark:{storyId}` | Optional deep return point. |

**Tracking script (separate):** `hw_story_session_{storyId}` — session blob for AJAX `session_id`.

All `localStorage` writes are wrapped in `try/catch` where implemented (auto-advance read/write pattern).

---

## Frontend JS behavior (summary)

- **Entry:** DOM ready initializer finds `.hw-chapter-reader[data-hw-chapter-layout-v1]`, resolves `restBase` + `storyId` from `window.HearthWriteChapterReader`, wires tools, bookmarks, TOC, scroll observer, click delegation (likes, theme, auto-advance, distraction, width presets, **stream continue** button). If the first `[data-hw-stream-chapter]` already has article HTML, it **skips** `renderChapterSection` and only wires observers / `setActiveChapter`.
- **`fetchChapterPayload`:** `GET {restBase}{chapter_id}` → JSON must match `story_id` or rejected.
- **`appendChapter`:** Inserts new section, registers observer, updates `state.loadedChapters`, calls **`HearthWriteChapterDiscussionReader.mountDiscussionInDrawer`** when present.
- **Chapter like:** `POST` `hw_toggle_chapter_like` with `likeNonce` / `ajaxUrl` from localized config (merged with `HearthwriteCore` when available in `functions.php`). The like control and comment count sit in `.hw-chapter-end-actions`, centered under the chapter body and above the discussion panel. Read time and date stay centered in `.hw-chapter-main__meta`. Streamed chapters rebuild the same row in `makeSectionHtml()`.

---

## Backend dependencies

- **WordPress:** `register_rest_route('hearthwrite/v1', '/chapter-reader/(?P<chapter_id>\\d+)', …)` — **`permission_callback` => `__return_true`** (public read of published chapter payload—ensure only safe fields in JSON).
- **`hw_chapter_reader_payload_for_id`:** Builds title, filtered HTML (`apply_filters('the_content', …)`), prev/next ids, TOC rows via `hw_chapter_layout_v1_get_toc_rows` (prefers stored `hw_story_chapter_ids`), like counts, `liked` via `hw_find_chapter_like`. Read time uses `hw_chapter_word_count` meta.
- **Layout filter:** `hw_chapter_layout_v1_filter_content` on `the_content` priority 21.

---

## AJAX dependencies (reader-facing)

| Action | Role |
|--------|------|
| `hw_toggle_chapter_like` | Heart button / meta like. |
| `hw_track_chapter_open` | Tracking bootstrap. |
| `hw_track_scroll_milestone` | 25 / 50 / 75 / 90 % document milestones (inline tracker). |
| `hw_track_chapter_time` | Dwell seconds batches. |
| `hw_complete_chapter` | Completion mark + discovery recalc. |
| `hw_get_chapter_comments` / `hw_submit_chapter_comment` / `hw_vote_chapter_comment` / `hw_delete_chapter_comment` | Threaded discussion (⋯ menu: report via `hw_moderation_report`, delete if yours). |
| `hw_get_chapter_emoji_reactions` / `hw_set_chapter_emoji_reaction` | Stubbed / retired — do not wire UI. |

Shared nonce: **`hw_story_nonce`** (localized as `likeNonce` / `discussionNonce` on chapter singular).

---

## REST dependencies

- **`GET /wp-json/hearthwrite/v1/chapter-reader/{id}`** — JSON payload for streaming; consumed by `fetch(restBase + chapterId)`.

---

## Important functions (PHP)

| Function | Role |
|----------|------|
| `hw_chapter_layout_v1_render` | Full reader HTML shell for current chapter. |
| `hw_chapter_layout_v1_filter_content` | Auto-wrap post content. |
| `hw_chapter_reader_payload_for_id` | REST JSON builder. |
| `hw_chapter_reader_register_rest_routes` | Registers REST endpoint. |
| `hw_chapter_reader_enqueue_frontend_script` | Alternate enqueue path from hero PHP (priority 19). |
| `hw_ajax_track_chapter_open` / `_scroll_milestone` / `_complete_chapter` / `_time` | Tracking pipeline. |

---

## Important functions / concepts (JS)

| Symbol | Role |
|--------|------|
| `initReaderStream` (internal init block) | Observer, scroll wiring, initial `renderChapterSection`. |
| `updateProgress` | Section %, prefetch, dwell completion, `updateReadingProgress`. |
| `appendChapter` / `fetchChapterPayload` | Streaming. |
| `updateActiveChapter` / `setActiveChapter` | URL bar + TOC + progress. |
| `sectionProgressPct` / `meaningfulScrollChapter` | Completion gating. |
| `readToolSettings` / `saveToolSettings` | localStorage persistence. |
| `mountDiscussionInDrawer` (discussion reader) | Lazy inject discussion panel into appended chapters. |

---

## Important CSS systems

| Asset | Notes |
|-------|--------|
| `HearthWriteChapterReader.css` | Large scoped sheet; **ember** default, **light** variant class on reader root; distraction-free overrides `body.hw-distraction-free`. |
| Inline `<style id="hw-chapter-reader-css">` | Fallback only when child handle `kchw-hw-chapter-reader` is not already enqueued. |

---

## Dependencies (ecosystem)

- **Pods / CPT:** `chapter` posts, `story` relationship meta, `chapter_progress` interactions.
- **Tables:** `hw_tracking_*`, `hw_chapter_likes`, discussion tables.
- **Theme enqueue:** `is_singular('chapter')` loads `kchw-hw-chapter-reader` + `kchw-hw-chapter-discussion`; **`window.HearthwriteCore`** merged inline for `ajaxUrl` + `nonce` when CoreSystems is not loaded via WPCode.
- **Icons:** `hw_icon()` in localized payload for meta row glyphs.

---

## Architectural principles

1. **Do not strip tracking nonces** from localized scripts—guest readers rely on `nopriv` hooks.
2. **REST payload must stay cache-friendly** — avoid per-user secrets in JSON; `liked` is resolved server-side per request.
3. **Prefer `fetch` + `FormData` / `URLSearchParams`** over jQuery for new code paths in reader bundles.
4. **Scope DOM queries** under `.hw-chapter-reader[data-hw-chapter-layout-v1]` when adding features to avoid colliding with admin or other shortcodes.

---

## Mobile / responsive considerations

- Bottom nav and TOC collapse patterns live in CSS (reader-specific breakpoints).
- Touch: passive scroll listeners help main-thread jank; large tap targets for like / discussion toggles.
- **Viewport-based chapter detection** uses a ~22% reading line and treats the **last chapter whose title has crossed that line** as current. Progress ticks listen on `window` / `document` / `body` scroll (capture) plus a **200ms poll**; next-chapter payloads are warmed on init.
- **Reader chrome:** Right tools/book-progress sidebar is `position: sticky` on desktop. Left TOC stays in normal document flow (no nested scroll) so it moves with the page. Theme/ancestor `overflow: clip` is forced `visible` on `body.single-chapter` so sticky tools are not disabled while scrolling the multi-chapter stream. The sidebar kicker and TOC structure line use the volume title once (`hw_story_chapter_structure_label`), then the arc title and chapter number.

---

## Shipped Scalability & Reader Expansion (2027-01-01, Waves 1–4)

1. **Unified stream tracker & sliding-window virtualization:** When `[data-hw-reader-stream]` is present, inline document-level milestone listeners are skipped and `HearthWriteChapterReader.js` coordinates per-section opens, 25/50/75/90% milestones, completions, dwell flushes, and decile drop-off beacons (`hw_track_chapter_dropoff`). Streams over 5 chapters collapse sections outside `active ± 2` into height-preserving placeholders.
2. **Edge-cache REST split:** `GET /wp-json/hearthwrite/v1/chapter-reader/{id}?static=1` emits `Cache-Control: public, max-age=300` with neutralized viewer fields only for public readable chapters; per-user state hydrates from `GET /wp-json/hearthwrite/v1/chapter-reader/{id}/state` (`Cache-Control: private, no-store`).
3. **Paginated discussion & quote share cards:** `hw_get_chapter_comments` supports `page` / `per_page` (default 25) with nested reply preservation; `JS/HearthWriteQuoteCard.js` adds 1-click Quote-to-Comment and client-side `1200×675` Clay Canvas2D quote share cards with spoiler veil.
4. **Spoiler-safe Reader Codex & returning-reader recaps (`HearthWriteReaderCodex.php`):** Author-marked `reader_visible` Index entries unlock strictly up to the reader's completed chapter; returning readers away `> 14 days` see an optional dismissible "Previously on…" recap card.
5. **Founding Readers & Shout-Out footer:** `HearthWriteEarlyReaders.php` stamps `first_read_chapter_num` write-once (`<= 10` or within 30 days of debut) and surfaces a Founding Reader chip beside the D7 Dedication tier; `HearthWriteShoutouts.php` renders quarantined mutual-consent "Author recommends" footer cards.

---

## Related documentation

- [`tracking-system.md`](tracking-system.md) — marks, sessions, events, `hw_tracking_recent`.
- [`story-page-system.md`](story-page-system.md) — story hero vs chapter reader split.
- [`database-schema.md`](database-schema.md) — physical tables touched by tracking and discussion.

---

*Last reviewed against `HearthWriteChapterReader.js`, `HearthWriteChapterDiscussionReader.js`, `HearthWriteTracking1.php` (`hw_enqueue_chapter_tracking_script`), `HearthWriteStoryHeroRender.php` (layout v1 + payload), `HearthWriteStoryHeroShortcode.php` (REST register), and `functions.php` chapter enqueues.*
