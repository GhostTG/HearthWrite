# Hearthwrite visual and CSS system

Engineering reference for **how Hearthwrite looks and how styles are organized**—design tokens, surfaces, motion, responsiveness, and rules for safe change. This complements [`.cursor/rules/Hearthwrite-CSS-Standards.mdc`](../.cursor/rules/Hearthwrite-CSS-Standards.mdc) (always-on agent guidance).

Room design handoff (not current product CSS): [The Room](design/room/README.md).

**Primary stylesheets**

| Surface | File | Scope / entry |
|---------|------|----------------|
| Self-hosted UI fonts | [`HearthWriteFonts.css`](../wp-content/themes/kadence-child/CSS/HearthWriteFonts.css) | Clay system: **Cormorant Garamond** (display) / **Lora** (body) / **DM Sans** (UI), plus Source Serif 4 and legacy Playfair faces still on disk. The Latin 600 file has no `lnum` feature, so digits at weight 600 come from `assets/fonts/cormorant-600-lnum.woff2` (same SemiBold, lining and tabular figures when `font-variant-numeric` asks). Do not enqueue Google Fonts on the critical path |
| Clay tokens | [`CSS/tokens/hw-clay.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-clay.css) | Dark/light walnut clay sets (`--surface`, `--well`, `--cbtn`, `--ok`…`--flame`) plus Room Theme pack shelf-material recipes (`obsidian`, `alabaster`, `midnight`, `botanical`). `--raised` is `--clay-shadow` (tight shadow plus a wide faint shadow). The hero tray stays raised: `--clay-highlight` plus `--clay-shadow`. Home shelf wells (New this week, Trending, Story shelf) are recessed: fill `--well`, shadow `--clay-recess` (inset top and sides, plus a 1px light bottom rim). Shared planks are a 12px board: `--ledge-top` is 1px of `--ledge-edge`, the front face is `--ledge-shade`, and `--clay-plank` is the contact shadow under the books and onto the floor. The hero plank keeps its own height (`--hero-ledge-height`) so the cover still sits on the lip. `--clay-press` is the button shadow on its own and does not include `--raised`. `--r-tray`, `--r-well`, and `--r-lip` are 14px; `--jacket` and `--r-card` are 6px. The same file maps `--hw-rp-bg`, `--hw-rp-text`, `--hw-rp-muted`, `--hw-rp-faint`, `--hw-rp-accent`, `--hw-rp-acct`, and `--h3-bg` onto the walnut set for every page except chapter-reader dark and sepia. Selected via `data-theme` / `data-hw-palette` / `data-hw-scheme`, with Room Theme pack and shelf-part overrides via `data-hw-theme` / `data-hw-theme-shelf` targeting live `.alcove-shelf .deck`/`.fascia`, `.hw-h3 .cplank .top`/`.lip`, and `.hw-library-app .cplank .top`/`.lip` selectors. Components never hard-code a theme. Trending's square shelf uses `--hct-top`, `--hct-lip`, `--hct-face`, and `--hct-cast` from this file (9px lit top, 3px lip, 16px face) so those gradients stay out of the collections island. |
| Clay components | [`CSS/tokens/hw-clay-components.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-clay-components.css) | `.lib-slab`, `.md-well`, `.lib-seg`, `.lib-tabs`, `.cbtn.pri`, `.cfol`, `.foot.cfoot` |
| Clay nav | [`CSS/tokens/hw-nav-clay.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-nav-clay.css) + [`hw-nav-clay-dd.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-nav-clay-dd.css) | Replaces wood plank nav. Imported from `HearthWriteGlobalNav.css` with glue. |
| Studio shell | [`CSS/tokens/hw-studio-shell.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-studio-shell.css) | Visual primitives for Studio left rail / `lib-top` header / tab slabs. Ember and sepia repaint the studio page from the reader palette (`--hw-rp-pg-*` and the card roles). On Story Manager the site header is the short wood bar. |
| UI theme packs | [`HearthWriteThemePacks.css`](../wp-content/themes/kadence-child/CSS/HearthWriteThemePacks.css) | `html[data-hw-theme]` remaps |
| Story hero + tabs (clay S5) | [`HearthWriteStoryPageCSS.css`](../wp-content/themes/kadence-child/CSS/HearthWriteStoryPageCSS.css) (thin `@import` of `HearthWriteStoryClay{Page,Overlays,Contents,About,Reviews}.css`) | `.hw-story-page--clay`, `body.single-story` (includes Art tab gallery/queue); clay tokens only |
| Studio Monetization | [`HearthWriteAuthorDashboardMonetization.css`](../wp-content/themes/kadence-child/CSS/HearthWriteAuthorDashboardMonetization.css) | `.hw-mono` on `/studio/?hw_dashboard=monetization` |
| Story Boost | [`HearthWriteStoryBoost.css`](../wp-content/themes/kadence-child/CSS/HearthWriteStoryBoost.css) | `.hw-story-boost` dialog on singular `story` |
| Chapter reader | [`HearthWriteChapterReader.css`](../wp-content/themes/kadence-child/CSS/HearthWriteChapterReader.css) | `body.single-chapter`, `.hw-chapter-reader` |
| Chapter reader (clay R5e) | [`HearthWriteReaderClay.css`](../wp-content/themes/kadence-child/CSS/HearthWriteReaderClay.css), [`HearthWriteReaderDock.css`](../wp-content/themes/kadence-child/CSS/HearthWriteReaderDock.css), tokens in [`tokens/hw-reader-clay.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-reader-clay.css) (imported by `HearthWriteReaderPalettes.css`) | `.hw-chapter-reader.hw-rd`, `.hw-rd-*` |
| Homepage / discovery chrome | [`HearthWriteHomepage.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css) | `.hw-homepage-shell` (often inlined from PHP) |
| React homepage shell | [`HearthWriteHomepageReactShell.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepageReactShell.css) | `body.hw-homepage-react-shell` — cinematic ivory shell (Collections-parity stage) |
| React Library shell | [`HearthWriteLibraryReactShell.css`](../wp-content/themes/kadence-child/CSS/HearthWriteLibraryReactShell.css) | `body.hw-library-react-shell` — `#hw-library-root` only |
| RPG Profile | [`HearthWriteProfile.css`](../wp-content/themes/kadence-child/CSS/HearthWriteProfile.css) (`@import` [`HearthWriteProfile-page-shell.css`](../wp-content/themes/kadence-child/CSS/HearthWriteProfile-page-shell.css)) | `body.hw-profile-page`, `.hw-profile-shell` — ivory via `--hw-fe-*` (reader + author modes) |
| Notifications inbox | [`HearthWriteNotifications.css`](../wp-content/themes/kadence-child/CSS/HearthWriteNotifications.css) | `body.hw-notifications-page`, `/notifications/` |
| Settings hub | [`HearthWriteSettings.css`](../wp-content/themes/kadence-child/CSS/HearthWriteSettings.css) | `.hw-settings`, `/settings/` — clay slabs/wells (`--surface`, `--well`, `--raised`); appearance tiles Dark / Light / Sepia |
| Auth gate | [`HearthWriteAuth.css`](../wp-content/themes/kadence-child/CSS/HearthWriteAuth.css) | `body.hw-auth-page`, `/login/` + `/register/` — clay slab form (`--surface`, `--well`, `--pri-shine`). Also enqueued for the `.hw-auth-welcome` flash when `?hw_welcome=1` |
| Collection archive | [`HearthWriteCollectionArchive.css`](../wp-content/themes/kadence-child/CSS/HearthWriteCollectionArchive.css) | `/collections/{slug}/` — clay 1344px frame, search/sort tray, cover cards on solid planks (not the Collections hub sheet, not Homepage.css) |
| Progression v2 | [`HearthWriteProgression.css`](../wp-content/themes/kadence-child/CSS/HearthWriteProgression.css) | `.hw-prog-*`, profile Progress tab when v2 enabled |
| Frontend tokens (ivory) | [`HearthWriteFrontendTokens.css`](../wp-content/themes/kadence-child/CSS/HearthWriteFrontendTokens.css) | `--hw-fe-*` for nav + light PHP hubs (Weekly Prompt, Guidebook, Suggestions, Profile); locks response textarea resize + pairs with `JS/HearthWriteTextareaAutogrow.js` |
| **Controls kit v2** | [`HearthWriteControls.css`](../wp-content/themes/kadence-child/CSS/HearthWriteControls.css) | Shared interactive chrome (`.hw-btn`, `.hw-chip`, `.hw-seg`, `.hw-tabs`, `.hw-badge`, `.hw-input`) — enqueued after ThemePacks as `kchw-hw-controls`. Archived HTML mockup: [`tools/archive/design-kit-mockups/controls-kit.html`](../tools/archive/design-kit-mockups/controls-kit.html) |
| **Room tokens** | [`HearthWriteRoomTokens.css`](../wp-content/themes/kadence-child/CSS/HearthWriteRoomTokens.css) | Page palette `--hw-pg-*`, byte-identical to `frontend/src/tokens/room.css`. Every rule is under `html[data-hw-room="1"]`. Enqueued as `kchw-hw-room-tokens` after `kchw-hw-controls` only when `hw_room_ui_enabled()` is true. Flag off does not stamp the attribute or class and does not request this file. D1: five looks (Ember Day, Ember Dark, Cinder, Midnight, Parchment). Ember is light by Day and dark at Dusk/Night; the other packs are dark only. Sticky offset is the existing `--hw-global-nav-h`. The Room alias is `--hw-nav-h`. D5: page hex stays at OKLCH C ≤ 0.04 for hues 280–330°; the moon glow is not a page token. |
| **Room kit** | [`HearthWriteRoom.css`](../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css) | Page-palette utilities (`.hw-pg-root`, one `.hw-pg-glow` layer, `.hw-pg-hairline`, `.hw-pg-section-head`, `.hw-pg-type-*`), shared controls (buttons, chips, segmented, underline tabs, Follow toggle, focus ring), the empty, loading and error block (`.hw-empty`, `.hw-vessel`, `.hw-room-mark`, `.hw-room-skeleton`), the overlay block (PHP modals, `hwConfirm`, body dropdowns, nav menus, toasts), the forms block (underline/ring inputs, selects, textareas, checkboxes, radios, helper text, error and valid marks), the footer band (`.hw-footer`, centred `.hw-footer__wordmark`, existing legal links, hairline on `--hw-pg-bg`), the cards block (2:3 cover frame, hairline, shadow, optional `--hw-card-tint` from `hw_cover_palette` on PHP, title clamp, no-cover imprint, progress, tag chip, avatar, vessel), and the desktop global nav (P1A-04, min-width 721px: solid `--hw-pg-bg` bar, hairline, Cormorant wordmark; scene frost only when `data-hw-time` is set, `data-hw-fx` is `full`, and the reader has not asked for reduced transparency). `.hw-footer--mantel` is the scene-page hook; P1A-15 supplies its art. Phone bars (P1A-05, max-width 720px) keep the edge-to-edge dock and the Studio hump: the plate and the hump share `--hw-pg-bg`, the top bar has a hairline, and the wordmark is Cormorant. Scene pages frost the top bar only, through its `::before`, when `data-hw-time` is set, `data-hw-fx` is `full`, and the reader has not asked for reduced transparency. The dock stays solid. Blur is not on the header, so the fixed dock stays on the viewport. Stacking stays 12000 on the header and 12010 on the tab bar. The header keeps `data-hw-room-owned="nav"`. `--hw-phone-top-h` stays 56px. Under the flag, `--hw-phone-tab-h` is `calc(4rem + env(safe-area-inset-bottom, 0px))` for PHP and React. The bar keeps the legacy z-index of 12000 so menus stay above the page; `--hw-pg-z-nav` is the token for new layers. Palette utilities and the footer are under `html[data-hw-room="1"]`; controls, states, overlays, forms, and cards also match `body.hw-room`. Enqueued as `kchw-hw-room` after `kchw-hw-room-tokens` only when `hw_room_ui_enabled()` is true. React twins the control declarations from `frontend/src/primitives/room-controls.css`, the state block from `frontend/src/visual/room-states.css`, the toast rules from `frontend/src/components/toast.css`, and the cards block from `frontend/src/components/room-cards.css`. The forms block lives in this file; Storybook imports it. Pack defaults stay in the token sheet. `hw_room_pg_style_attr()` may add a sanitized inline `--hw-pg-*` override on the page root. Flag off does not request the file, and those selectors do not match. |
| **Room scene tokens** | [`assets/room/dist/room-tokens.css`](../wp-content/themes/kadence-child/assets/room/dist/room-tokens.css) | Generated `--hw-room-*`, intensities (`--hw-lamp`, `--hw-fire`, and the rest of the numeric set) and `--hw-spine-0`…`11`. Twelve blocks: 4 packs × Day/Dusk/Night. Selectors are `:root[data-hw-room="1"][data-hw-theme][data-hw-time]`, matching attributes on `<html>`. `body.hw-room` is the class and is not part of the selector. There is no `--hw-room-wall`; the wall tokens are `--hw-room-wall-a` and `--hw-room-wall-b`. Enqueued as `kchw-hw-room-scene-tokens`, versioned with `assets/room/dist/manifest.json` `version`, only when the current scene surface is enabled: Home, auth, Library, Weekly Prompt. Flag-off and non-scene pages do not request the file. Do not hand-edit; regenerate with `design/assets/pipeline/run.sh tokens`. |
| **Room defs and paper partials** | [`assets/room/dist/hw-defs.svg`](../wp-content/themes/kadence-child/assets/room/dist/hw-defs.svg), [`partials/paper-*.svg`](../wp-content/themes/kadence-child/assets/room/dist/partials/) | Generated filter sprite (`svg[data-hw-defs]`), the note, ticket and tag shapes, and the Set 4b marks (`partials/mark-*.svg`, 64 px, `aria-hidden`, no hex). `hw_room_partial()` echoes a partial only while `hw_room_ui_enabled()` is true, and prints the sprite once per request. React pages use `RoomDefs` on that same flag. Nothing is enqueued when the flag is off. Do not hand-edit; regenerate with `design/assets/pipeline/py/dist_build.py`. |
| Weekly Prompt | Vite `weekly-prompt` island (`weekly-prompt.css` + `weekly-prompt-views.css`) + [`HearthWriteArena.css`](../wp-content/themes/kadence-child/CSS/HearthWriteArena.css) | `body.hw-arena-page` + `.hw-h3.wp2` — clay tokens; hub/entry/archive/results in the island; write/podium chrome in Arena.css. Panels: `HearthWriteArenaPanels.php` |
| Guidebook | [`HearthWriteGuidebook.css`](../wp-content/themes/kadence-child/CSS/HearthWriteGuidebook.css) | `body.hw-guidebook-page`, `.hw-gb` — clay slabs/wells. Hub folios are one column count per breakpoint (3 / 2 / 1) and size to their content. Article adds "On this page" rail. |
| Suggestions | [`HearthWriteSuggestions.css`](../wp-content/themes/kadence-child/CSS/HearthWriteSuggestions.css) | `body.hw-suggestions-page`, `.hw-suggestions` — clay vote-rail cards + composer. At ≥1680px the page and the topic view use the shared 1344px `--gx` frame (the ad-rail cap does not apply). |
| Legal / launch | [`HearthWriteLegal.css`](../wp-content/themes/kadence-child/CSS/HearthWriteLegal.css), [`HearthWriteLaunchPages.css`](../wp-content/themes/kadence-child/CSS/HearthWriteLaunchPages.css) | Privacy/Terms (`.hw-legal-doc`); About / Guidelines / Originality / 404 (`.hw-launch-page`) — clay slabs. While the feature promo is active, `.hw-launch` padding-top includes `--hw-feature-promo-h` so the title clears the fixed strip. |
| Feature promo strip | [`HearthWriteFeaturePromo.css`](../wp-content/themes/kadence-child/CSS/HearthWriteFeaturePromo.css) | `.hw-feature-promo-strip` under the global nav. Recessed well (`--well`, `--cline`, `--recess`). Kicker and description are DM Sans (`--ui`); the title is Cormorant (`--disp`). The CTA is the shared `.cbtn.pri`. Dismiss, catalog copy, links, and which pages show the strip are unchanged. |
| Cosmetics flair | [`HearthWriteCosmeticsFlair.css`](../wp-content/themes/kadence-child/CSS/HearthWriteCosmeticsFlair.css) | Enqueued on profile, story/chapter, communities/social, messages, arena, suggestions, `/cosmetics/` |
| Other | `HearthWriteExplore.css`, `HearthWriteCollections.css`, `HearthWriteCommunity.css`, … | Feature-specific shells |
| **React islands** | [`frontend/src/tokens/`](../frontend/src/tokens/) + built `kadence-child/app/` | Canonical tokens for **new** UI. Names match PHP `--hw-*`. See [`frontend-catalog.md`](frontend-catalog.md). Communities hub (`communities-app.css`) is a hall of hearths: no photo banner, ivory Ember canvas, featured occupancy rail, stacked room identity (banner contained, identity row below); LARGE density only at `min-width: 1921px`. |

**Room boot (only while the Room flag is on).** `HearthWriteRoom.php` stamps these on `<html>` after the UI-theme attributes, and adds class `hw-room` on `<body>`. Scene-token selectors read the attributes on `<html>` (`:root`). They do not use the body class. Flag off leaves the page source without the boot script and without these changes.

On pages other than the homepage, the Kadence copyright line stays. Under `html[data-hw-room="1"]`, `HearthWriteRoom.css` drops the floorboard scene (the brick-course planks), the skirting, the brass mark, and the repeated wordmark, so `#colophon` is a flat band with the copyright and the legal links. The homepage keeps its own `.hw-h3` footer and collapses `#colophon`.

| Attribute | Rule |
|-----------|------|
| `data-hw-scheme` | Replaced from pack + resolved time. **Ember** is `light` at Day and `dark` at Dusk and Night. **Cinder, Midnight and Parchment** are always `dark`. Their light twins remain only with the flag off. |
| `data-hw-theme` | Re-stamped to `cinder` when the stored user meta, guest cookie or QA `?hw_theme=` value is `cinder`. The legacy sanitizer still folds `cinder` into Ember dark when the flag is off. |
| `data-hw-time` | `day`, `dusk` or `night` on scene pages only: Home, auth (`/login/`, `/register/`), Library, Weekly Prompt. Story, the chapter reader and other pages do not carry it. |
| `data-hw-fx` | `full`, or QA `?hw_fx=off\|lite\|full`. A synchronous `wp_head` script (priority 0, after the ivory hub style) may set `lite` before paint for reduced motion, reduced transparency, `prefers-contrast: more`, save-data, `deviceMemory <= 2` or `hardwareConcurrency <= 2`. A QA value is left as sent. |

Time preference is `auto`, `day`, `dusk` or `night`, in this order: QA `?hw_room_time=` (same audience as `?hw_room=`), user meta `hw_room_time`, the `hw_room_time` cookie for guests, then `auto`. Signed-in users do not fall through to the guest cookie. Auto reads the `hw_tz` cookie, an IANA name accepted only when it is in `timezone_identifiers_list()`. A missing or rejected cookie boots as `dusk`. The head script re-resolves `auto` from the browser hour, writes `hw_tz` for one year (`Path=/`, `SameSite=Lax`, `Secure` on https), removes `#hw-ivory-hub-canvas` when the resolved scheme is dark, and repeats on a persisted `pageshow`. Default bounds are day 6–16, dusk 17–20 plus the hour before day (hour 5), and night otherwise, through the `hw_room_time_bounds` filter (`day`, `dusk`, `night` start hours).

Settings → Appearance no longer includes the Lamp control and does not post `room_time`. Dark, Light, and Sepia save `theme` and `scheme` through `hw_ui_theme_save`. With the Room flag on, Dark still stores Cinder, and a `room_time` posted by another caller is still stored in `hw_room_time`. Guests can still hold cookie `hw_room_time`. The header theme switch is the light/dark toggle and does not send `room_time`. Non-scene pages still do not carry `data-hw-time`: Dusk and Night share the dark scheme.

The boot script does not read or write the chapter reader's theme class or `localStorage`. The reader's own theme stays on the reader script.

**Inline / dynamic CSS**

- Story hero may ship **`<style id="hw-inline-polish-v2">`** from [`HearthWriteStoryHeroRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroRender.php) for rapid layout polish scoped under `.hw-story-page`.
- Chapter layout v1 may embed reader CSS in PHP for WPCode portability; the child theme also enqueues `HearthWriteChapterReader.css` on singular `chapter`.

---

## Visual philosophy

1. **Immersive, warm, cinematic** — Default **React light** UI reads as **warm ivory editorial** (`#F7F3ED` canvas, ember accents): a literary community space—not clinical white SaaS, not fantasy parchment chrome. PHP hubs (Weekly Prompts, Guidebook, Suggestions, **Profile**) use the same `--hw-fe-*` ivory pack as nav; other classic/dark packs remain ember-on-void where those packs apply. (“Warmth” is **color atmosphere**, not aged-paper card chrome.)
2. **Layered depth** — Backgrounds stack **soft radial light pools + very subtle paper texture** (~2–4% opacity) so pages feel lit and tactile rather than flat white. Keep product chrome clean and geometric; purposeful craft vignettes and Blender 5.3 NPR bookplate plates follow the reconciled **2026-12-26 Web & CSS Art Standard** below. React section zones use restrained ambient washes (see `frontend/src/tokens/atmosphere.css`). The Hearth Wash watercolor direction has been retired.
3. **Typography-led hierarchy** — Display moments use **Cormorant Garamond**; long reading and body UI use **Lora**; chrome UI uses **DM Sans**. Scale with **`clamp()`** so hero titles survive phones without separate HTML per breakpoint. Faces are self-hosted under `kadence-child/assets/fonts/` so first paint does not wait on `fonts.googleapis.com`. Room headings, while `html[data-hw-room="1"]` is present, also bind Cormorant through `--hw-font-heading-room` / `--hw-pg-font-display`.

**Room heading faces (P0-04).** The six WOFF2 files are subsets of the official Cormorant v4.002 static cuts (Medium, SemiBold, Italic), licensed in `assets/fonts/OFL-CormorantGaramond.txt`. Latin uses the same `unicode-range` as the other theme faces: **73,040 bytes (71.3 KB)** across the three faces, under the D6 90 KB Latin cap. Latin-Ext is a second `unicode-range` per face (**66,832 bytes**) and downloads only when those characters are painted. `font-display: swap`. Nothing preloads them in this slice. P0-05 preloads the 600 Latin file `assets/fonts/1028WKaA-XCNdzA0wmXtOf.woff2` when the Room is on.
4. **Restraint on chrome** — Borders stay soft; shadows deepen space (`--hw-shadow-*`) instead of hard outlines. Interactive panels stay **modern elevated surfaces**; keep painterly washes out of product chrome.
5. **Additive polish** — Prefer small motion (fade-lift, shimmer) and token tweaks over redesigns that churn selectors. Visual budget: mostly clean surface + whitespace, then subtle geometric atmosphere, then sparse ember accents.
6. **Occupancy** — Filled story / genre / ritual slots are **visual objects** (layered books, shelves, seals, embers — see [`visual-object-system.md`](visual-object-system.md)). Empty pads, missing rails, and leftover canvas are **geometric vessels** (type, atmosphere, CSS/SVG shapes). Do not fill empty space with fake catalog books. Home is the first surface; copy the rule outward later.

---

## Web & CSS Art Standard and Room Theme shelves (2026-12-26)

Reconciled with [`hard/LOCKED.md`](../hard/LOCKED.md) to replace the pre-Dec-15 blanket *"Never: scenes"* prohibition without weakening any Clay, token, or anti-slop lock:

- **Permitted purposeful craft vignettes:** Hero Alcove window/prop scene (`HeroWindowAlcove.tsx`), architectural shelf trims/planks/corbels (`HomeShelfSceneOverlay.tsx`, `CSS/tokens/hw-clay.css`), Library Study Niche (`LibraryStudyNiche.tsx`), Solo Studio heirloom instruments (`StudioInstruments.tsx`), Satin-Heirloom 3D SVG badges (`BadgeSeal.tsx`), and Cosmetics v3 Room Atmosphere / Profile Sandbox pieces (`first-hearth`, custom shelf/container archetypes).
- **Approved high-craft visual languages:**
  1. **Sculpted Tactile Vector / Procedural Material:** Satin-Heirloom inline SVG + Phong lighting (`feDiffuseLighting` / `feSpecularLighting`) + optical refraction (`feDisplacementMap`) + `oklch()` / `@property` material tokens + lightweight raw WebGL2 GLSL micro-shaders or offscreen Canvas2D bakes.
  2. **Blender 5.3 Stylized NPR Bookplate:** `ShaderToRGB` + shadow ink cross-hatching + Anisotropic `Kuwahara` oil brushwork + `Freestyle` walnut ink contours rendered as crisp 2× transparent `.webp` plates (optionally layered with lightweight live CSS/SVG/micro-shader FX).
- **Hard CSS & craft guardrails:** Never glossy 3D CGI, generic AI raster illustrations inside UI/Hero windows, cover-overlapping decorative clutter, or drawers/cabinets/card catalogues/pinned paper. Keep all color stops, `oklch()` palettes, and `@property` registrations in token stylesheets (`CSS/tokens/hw-clay.css`, `frontend/src/tokens/`, `assets/cosmetics/archetypes.css`); component CSS references only `var(...)` / `color-mix(...)` (zero raw hex/rgb/rgba, enforced by `style-lint.mjs`). Always provide Dark/Light parity and honor `prefers-reduced-motion: reduce` + `html[data-hw-motion="reduced"]` (plus `IntersectionObserver` pausing and static fallbacks for shaders/animated WebPs).
- **Room Theme shelf-material selectors (`CSS/tokens/hw-clay.css`):** Pack shelf styles (`obsidian` basalt, `alabaster` honed marble, `midnight` brushed observatory steel, `botanical` gilded cedar) target live DOM classes across Dark and Light schemes — `.hw-h3 .hero.cin .alcove-shelf .deck`/`.fascia`, `.hw-h3 .cplank .top`/`.lip`, and `.hw-library-app .cplank .top`/`.lip` — replacing retired non-existent `.alcove-shelf-deck`, `.shelf-deck`, `.ledge`, and `.s-ledge` selectors.
- **Mix-and-match shelf reactivity (`HomeShelfSceneOverlay.tsx`):** `HomeShelfCorners` and `HomeShelfLedgeDecor` resolve and observe `data-hw-theme-shelf` alongside `data-hw-theme` (`"0"` falls back to `"ember"`, valid theme overrides `data-hw-theme`, unset falls back to `data-hw-theme`), matching `HeroWindowAlcove.tsx`'s part-toggle contract.
- **Non-overlapping shelf corner framing (`home-shelf-scenes.css`):** `.hw-shelf-corners` renders behind `.rail` covers (never overlapping Book #1 / Book #7 at a higher z-index than `.rail`), keeping covers, titles, `StoryShelf`, and `TrendingShowcase` unobstructed in Dark and Light modes.

---

## Ember / parchment theme (tokens)

`HearthWriteStoryPageCSS.css` is now a thin `@import` aggregator for the clay S5 split files; `.hw-story-page--clay` maps the legacy `--hw-*` vars (used by Community, Trust, Boost) onto clay tokens (`--text`, `--surface`, `--well`, `--cline`, `--cbtn`). The homepage keeps its own parallel set inside `.hw-homepage-shell`.

| Token group | Examples | Role |
|-------------|-----------|------|
| **Backgrounds** | `--hw-bg`, `--hw-bg-deep`, `--hw-bg-soft` | Page void; stepping darker reads as “stage floor.” |
| **Surfaces / panels** | `--hw-panel`, `--hw-panel-solid`, `--hw-panel-soft`, `--hw-panel-light` | Cards, modals—**translucent browns**, not white panels. |
| **Text** | `--hw-text`, `--hw-text-strong`, `--hw-text-soft`, `--hw-muted`, `--hw-muted-2` | Parchment ladder; muted lines for meta. |
| **Accent** | `--hw-flame`, `--hw-flame-light`, `--hw-gold`, `--hw-red`, `--hw-cinder` | CTAs, links, danger; **gold** for links/default emphasis, **flame** for heat/active. |
| **Borders** | `--hw-border`, `--hw-border-strong` | Hairline vs emphasized edge. |
| **Shadows** | `--hw-shadow-sm/md/lg`, `--hw-shadow-fire` | Elevation + **ember underglow** on key actions. |
| **Radius** | `--hw-radius-sm` … `--hw-radius-2xl` | Consistent rounding (10–30px). |
| **Layout** | **`--hw-layout-cap` / `--hw-layout-edge` / `--hw-layout-content`**, `--hw-content-width`, `--hw-page-pad`, **`--hw-stage-*`** | Canonical page content width (= Home H3 plank); stage densities alias `--hw-layout-content` (see Responsive → Desktop stage). |

**Chapter reader** adds **reader-specific variables** on `.hw-chapter-reader`:

- `--hw-reader-font-scale`, `--hw-reader-line-height`, `--hw-reader-width` — driven by JS for accessibility without reloading.

**Anti-pattern (explicit standard):** Avoid large **#fff** or **#f5f5f5** fills that break immersion; if a light surface is required, use **controlled parchment tints** (`rgba(255,244,232,0.04)` style) or the dedicated **light reader theme** class path, not default WP blocks styling.

---

## Sitewide UI theme packs

Curated **token remaps** for logged-in users. Same `--hw-*` **and** `--hw-fe-*` names; different values under `html[data-hw-theme="{id}"]`.

| Rule | Detail |
|------|--------|
| **Mechanism** | [`HearthWriteThemePacks.css`](../wp-content/themes/kadence-child/CSS/HearthWriteThemePacks.css) after DesignTokens + FrontendTokens; [`HearthWriteControls.css`](../wp-content/themes/kadence-child/CSS/HearthWriteControls.css) after packs — **no** per-theme surface CSS forks |
| **Catalog / sanitize** | [`HearthWriteUiTheme.php`](../wp-content/themes/kadence-child/PHP/HearthWriteUiTheme.php) — `hw_ui_theme_catalog()`, `hw_ui_theme_sanitize()`, `hw_ui_theme_get()` |
| **Allowlist (v1)** | `ember` (default), `cinder`, `midnight`, `parchment` — free for all accounts |
| **Storage** | User meta `hw_ui_theme` — **separate** from profile shell `hw_profile_theme` / accent / frame |
| **Card faces** | `--hw-card-face` + `--hw-card-rgb` — **structure** color (charcoal/black), not the accent hue |
| **Ivory chrome** | `--hw-fe-*` (nav, Weekly Prompts, Profile, Settings, Studio, Guidebook, …) remaps with cinder/midnight/parchment so packs are sitewide |
| **Guests** | `ember` unless the nav light/dark switch sets cookie `hw_ui_theme_guest` to `ember` or `cinder` |
| **Boot** | `language_attributes` stamps `data-hw-theme` before paint |
| **QA** | `?hw_theme={id}` — admins, or any logged-in user when `WP_DEBUG` |
| **Picker** | Settings hub `/settings/#appearance` (`[hearthwrite_settings]`); nav account → Appearance. Nav bar switch toggles Ember (light) and Cinder (dark) on every page that shows the header |
| **Profile shell cosmetics** | Customize Hearth → Look **and** `/cosmetics/` — **cosmetic packs** (frame + badge + username effect + CSS atmosphere) via [`HearthWriteCosmeticPacks.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCosmeticPacks.php); meta `hw_cosmetic_pack`. Atmosphere is color/geometry only — pack mockups (`theme.png`) are shop/Look previews only. Pack CSS (`HearthWriteCosmeticPacks.css`) loads on the cosmetics shop and on pages where the viewer, the profile subject, or the story or chapter author has an equipped pack; every flair surface (feeds, profiles with guestbooks, story reviews, threads) also loads it when any account has a pack. Site UI packs stay in Settings → Appearance. |
| **Genre chips** | Leave `--hw-genre-*` alone — do not recolor per UI theme |
| **Chapter light reader** | Separate concern — do not merge into site packs |

**Pack role split (avoid mono-tint):**

| Role | Tokens | Ember (default) | Cinder | Midnight | Parchment |
|------|--------|-----------------|--------|----------|-----------|
| Structure | bg, card, panel, muted, subtle border | Warm ivory `--hw-fe-*` | Deep brown void | Near-black charcoal | Warm dark charcoal |
| Primary accent | flame, cta, accent, strong border | Clay terracotta | Clay terracotta | Steel blue | Brass |
| Secondary | gold (kickers, soft borders) | Amber gold | Amber gold | Silver | Cream-gold |

**Ember** is the current product look (screenshot: ivory hubs + clay CTAs). **Cinder** keeps the legacy deep-brown void as a selectable theme — not abandoned.

**Ivory hub canvas (no charcoal FOUC):** Home, Explore, Collections, and communities/feed backgrounds use `var(--hw-fe-canvas, var(--hw-fe-bg, #f7f3ed))` only. Do not fall through to `--hw-canvas-bg` or `--hw-bg` — those DesignTokens are near-black and paint before FrontendTokens. Explore and Social shells enqueue with dependency `kchw-hw-global-nav` (same as the homepage shell). On Ember only, `HearthWriteUiTheme.php` prints an early `html,body{background-color:#f7f3ed}` for those hubs. Cinder, midnight, and parchment still darken because theme packs remap `--hw-fe-*`. Library, messages, notifications, story, and chapter stay on the charcoal canvas.

Do **not** wash cards/panels/text into the accent hue. Accents light CTAs, selection, focus, and sparse atmosphere tips only.

**Tokens remapped per pack:** canvas/bg, text, panel/card, flame/gold/cta, borders/shadows, nav aliases, **and** `--hw-fe-*` / `--hw-surface` for ivory editorial surfaces. Prefer `var(--hw-*)` or `var(--hw-fe-*)`. React islands mirror packs in [`frontend/src/theme/packs.css`](../frontend/src/theme/packs.css).

**Smoke punch-list (hardcoded hex that still ignores packs):** see *Theme pack smoke notes* near the end of this doc.

---

## Typography hierarchy

| Role | Typical stack | Notes |
|------|----------------|------|
| **Display / titles** | `"Cormorant Garamond", Lora, Georgia, serif` | Hero story title, major headings; often `clamp()`-sized. |
| **Body / UI** | `Lora, Georgia, serif` | `.hw-story-page` base font; forms inherit. |
| **Meta / kickers** | Smaller sans or serif at **0.72–0.87rem**, uppercase + letter-spacing for labels | e.g. `.hw-home-kicker`, section notes. |

**Sizing philosophy:** Use **`clamp(min, preferred vw, max)`** for hero and responsive headings so one rule covers phone → desktop. Body copy stays in **rem** with comfortable line-height (reader default **1.75**).

---

## Spacing systems

- **Page gutters:** `--hw-page-pad` (story: `5vw`; homepage: `clamp(16px, 5vw, 72px)` pattern).
- **Content cap:** `--hw-content-width` (e.g. **1500px** story, **min(1600px, …)** homepage) — cards and rails align to the same optical width.
- **Vertical rhythm:** Section padding often **48px / 64px** steps; tab panels tighten on small breakpoints (see responsive section).
- **Micro spacing:** Flex **`gap`** (8–14px) for pill rows, meta rows, and card innards—prefer `gap` over margin hacks for consistency.

---

## Gradient systems

**Story page shell (`.hw-story-page`):**

- Base: **linear** wash `deep → mid → #120b08`.
- Accents: **radials** at corners (orange/red at low alpha) for “firelight in the room.”

**Hero (`.hw-hero`):**

- **Hero still:** `.hw-hero--dye-void .hw-hero-bg` paints a **geometric dye void** (cover-sampled flame/gold radials + a darkened cover void + diagonal lattice). The 2:3 cover is the `.hw-cover` object, not a blurred wallpaper. Story JS writes the sampled palette onto the page; ember tokens remain the fallback. `--hw-cover-image` remains on `.hw-hero` for later treatments.
- **Quiet Stage page:** `.hw-story-page--quiet-stage` uses `--hw-content-width` for the stage, a 210px cover object, chapters-first tabs, and a full-width tab column. Rating breakdown stays in the hero modal. Art submit is a CTA → modal.
- **Vignette stack:** Multiple **linear + radial** layers on `::before` / overlay divs to pull focus to title row and keep edges dark.

**Chapter reader:**

- Near-black **`#050201`** base; header blends with **linear-gradient** into transparent; progress bars use **multi-stop linear** gold/orange fills.

**Principle:** Gradients are **stacked, low-contrast steps**—never one harsh band from `#000` to `#fff`. On the chapter reader and the H3 homepage, gradients and glows are part of the paint (reader glow tokens, H3 `.wallglow` / `.grain`). Explore uses the same `--h3-bg` page canvas as Home/Collections edge to edge — no `.hw-explore-app` stage-pad gutters, no `.hw-e7-glow` / `.hw-e7-grain` inset wash, and no `--hw-fe-bg` remap that would break dark text tokens. Hub and account shells listed in `HearthWriteLegal.css` (including the feed, Jobs, Wallet, and a collection single), plus Messages and Notifications, paint that same flat `--room` on `body` — not the retired `--hw-canvas-bg` / `--hw-fe-canvas` radial. Playwright samples real PNG pixels (pngjs) in `nav-brand-theme-dots.spec.js`.

---

## Reader palettes (Home and Explore)

[`CSS/tokens/`](../wp-content/themes/kadence-child/CSS/tokens/) holds `hw-theme-base.css` (shared derived roles + material tokens) and one palette file per theme (`hw-theme-dark|ember|light|sepia.css`), plus `hw-buttons.css`, `hw-scale.css`, and the clay system (`hw-clay.css`, `hw-clay-components.css`, `hw-nav-clay*.css`, `hw-studio-shell.css`). `hw_enqueue_design_tokens()` enqueues ReaderPalettes (which `@import`s those files). Shared H3 paint lives in `frontend/src/shared/h3/` (`h3-tokens.css`, `h3-components.css`); React also mirrors clay in `frontend/src/tokens/clay.css`.

| Palette | Scheme | Notes |
|---------|--------|--------|
| `dark` | dark | Chapter reader: true black via `html[data-hw-reader-scheme="dark"]` in `tokens/hw-reader-clay.css` |
| `ember` | dark | Reader class `hw-reader-theme-ember`; the default reader theme (clay reading look) |
| `light` | light | Reader class `hw-reader-theme-light` |
| `sepia` | light | Reader class `hw-reader-theme-sepia`; warm paper set in `tokens/hw-reader-clay.css` |

UI type is **DM Sans**. Display type is **Cormorant Garamond**, then Lora, then Georgia. Body serif is **Lora**. **Sitewide** chrome uses `data-hw-palette` / `data-theme` / `data-hw-scheme` = **dark | light** only, driven by the clay nav day/night switch (`hw:sitePalette` / `hw_ui_scheme`). Clay token sets are selected the same way — a future true-dark theme would add another `data-theme` block with the same property names. Ember and Sepia stay available only in the **chapter reader** settings (`hw:readerTheme`). Shared clay tokens paint `--hw-rp-*` and `--h3-bg` with the walnut set on every other page, including an ember reader (R5e: ember has no colour overrides). Reader dark and sepia stay on `tokens/hw-reader-clay.css`; those selectors outrank the clay colour blocks. A one-time boot migrates a former sitewide ember/sepia preference to Light without clearing the reader key. That same boot sets `color-scheme` and `background-color: var(--room)` so the canvas uses the clay token before the stylesheets, with no copied room hex.

---

## Glow systems

- **Tokenized fire shadow:** `--hw-shadow-fire` for “warm lift” under primary actions/cards.
- **Progress / polish:** Keyframes **`hw-glow-pulse`** on progress fill trailing edge (soft **blur + orange** halo); paired with **`hw-shimmer-slide`** (specular sweep) for living progress bars and chapter rows.
- **Buttons / tools:** Inset + outer **box-shadow** combos give pressed/raised states without neon glow.

**Performance:** Glows use **small blurred pseudo-elements** or limited `box-shadow`—avoid animating large `filter: drop-shadow` on huge subtrees.

---

## Card systems

- **Generic card:** `.hw-card` — panel background, border, radius from tokens; often participates in **`hwFadeLift`** entrance.
- **Specialized:** `.hw-stat-card`, `.hw-fan-metrics`, `.hw-featured-review-card`, homepage `.hw-home-*` card bodies—same **parchment-on-ember** language: `border: 1px solid var(--hw-border)`, soft inner highlight, readable body color `var(--hw-text-soft)`.

**Dummy / placeholder cards** (homepage dev): dashed border + **very subtle** `rgba(255,255,255,.03)`—still not bright white.

---

## Responsive philosophy

1. **`clamp()` first** for padding, font sizes, and widths that must survive unknown viewports.
2. **Breakpoint ladders** in story CSS (e.g. **1180px**, **900px**, **720px**) adjust tab padding, hero density, and featured rails—not one “mobile” cut. Quiet Stage also caps the column at `min(1500px, 62.5vw)` and fluid-scales hero chrome so **1920 and below** keep ultrawide-like proportions.
3. **Avoid `100vw` on bleed layouts where possible** — chapter reader comments note **`100vw` scrollbar shift**; prefer **`100%`** + parent width normalization.
4. **Touch targets** — Tab buttons get **min-height ~50px** on small screens; bottom nav and tools sized for thumbs.
5. **Phone stage** is its own composition, not a shrink of the desktop stage. It applies at `max-width: 720px` **or** short touch landscape (`max-height: 500px` and `max-width: 960px` and `hover: none`) so a phone turned sideways (often 844×390) keeps the compact header and bottom tab bar instead of the desktop centre links. Tokens `--hw-phone-top-h`, `--hw-phone-tab-h`, and `--hw-phone-pad` are set in that query (and stay unset on laptop/desktop). Phone also overrides `--gx` to `max(16px, safe-area)` (desktop `--gx` stays `max(48px, …)`), keeps `html`/`body` `overflow-x: clip`, paints the phone tabbar with an opaque `--hw-phone-dock-fill: var(--room)` so page text does not ghost through the plate, and pins the account `.wnav-flyout` as a fixed viewport sheet so overflow ancestors cannot clip labels. Sitewide chrome is **`wnav wnav--c`** (clay bar): [`CSS/tokens/hw-nav-clay.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-nav-clay.css) + [`hw-nav-clay-dd.css`](../wp-content/themes/kadence-child/CSS/tokens/hw-nav-clay-dd.css) + production glue in [`HearthWriteGlobalNav-glue.css`](../wp-content/themes/kadence-child/CSS/HearthWriteGlobalNav-glue.css), imported from [`HearthWriteGlobalNav.css`](../wp-content/themes/kadence-child/CSS/HearthWriteGlobalNav.css). The bar is sticky and flush to the viewport top (admin-bar aware; no body pad above the plank). Height is 64px (`--hw-global-nav-h`, face only — no empty top bevel). Glue clears HomepageReactShell’s old 72px header paint/border on `.wnav` so an 8px grey strip cannot sit under the bar (Collections used to show it). Day/night is the `.wnav-switch` (dark/light sitewide only). Primary IA is Home, Explore, Collections, Library, Communities, More (wordmark/logo also links Home). Variant C hover is accent colour only (`--hw-rp-accent` / `--hw-accent`); active is full-strength text — no underlines, pills, or glow. Search focus uses a token ring (`:focus-within`), never the browser white outline; View all / form submit goes to `/explore/?search=`. Hide-on-scroll-down / show-on-scroll-up uses `is-nav-floating` / `is-nav-tucked` + transform (respects `prefers-reduced-motion`); the reader progress chrome follows `body.hw-nav-tucked`. Phone keeps bar tools plus a bottom tab bar (Home, Explore, Studio, Social, More) from the glue partial; hanging `.wnav-sheet` matches desktop primary order and a single-ring close. The phone tabbar + More sheet render as siblings **after** `</header>` (not inside `.wnav`) so `position: fixed; bottom: 0` is not trapped by the bar's tuck `transform` (which would pin the collar hump over the wordmark). **Above the phone stage the tabbar is hidden** (kill-switch: `min-width: 721px` with height/hover guards so short touch landscape still shows it). The tab bar is also hidden on the chapter reader (which uses its own dock; in short landscape the dock sits in flow under the progress strip so it does not cover title or prose). React recompositions live in [`frontend/src/phone/phone-layouts.css`](../frontend/src/phone/phone-layouts.css); PHP surfaces in [`HearthWritePhone.css`](../wp-content/themes/kadence-child/CSS/HearthWritePhone.css). `--hw-phone-tab-h` is `calc(4rem + env(safe-area-inset-bottom, 0px))` in both theme Phone.css and `frontend/src/tokens/layout.css`.

**Phone concepts** (same payloads, different layout):

- Home: poster-scale featured book, one Read, genre tiles, vertical latest list
- Explore: search and ranking tiles, then one-column story rows; filters in a bottom sheet
- Collections: stacked magazine (coverflow, best feature, numbered ranks)
- Library: sticky shelf segments and a cover grid
- Story: stacked Quiet Stage cover, sticky Read above the tab bar, scrolling tabs
- Chapter reader: prose measure, site tabs hidden, top chrome hides on scroll
- Social: segment control instead of the side rail; communities are list then room
- Messages: full-screen list, then full-screen thread
- Settings, profile, weekly prompt, guidebook, suggestions, job board, studio: single column, 44px targets, content clear of the tab bar

### Desktop stage (multi-monitor / desktop widths)

Browsers size layouts by **CSS viewport**, not physical monitor inches. Dual-monitor QA should compare similar **window widths** at the same browser zoom and OS display scaling.

Hearthwrite uses one **page content width** for Explore and the other hubs in [`HearthWriteDesignTokens.css`](../wp-content/themes/kadence-child/CSS/HearthWriteDesignTokens.css) and mirrored in [`frontend/src/tokens/layout.css`](../frontend/src/tokens/layout.css). Home is capped separately at `--home-col` (max 1344):

| Token | Default | Use |
|-------|---------|-----|
| `--hw-layout-cap` | `2560px` | Outer hero/shell frame safety (content max = cap − 2×edge → 2464) |
| `--hw-layout-content-max` | `2464px` | Hard ceiling on content column |
| `--hw-layout-edge` | `48px` (40 ≤1180, 16 ≤767) | Horizontal gutter outside the content column |
| `--hw-layout-content` | `min(100vw − 2×edge, content-max)` | **Canonical page content** for hubs other than Home — **1344 at 1440**, **1824 at 1920**, **2464 at ≥2560**. Home uses `--home-col` (max 1344) instead |
| `--hw-content-width` / `--hw-page-pad` | aliases of layout content / edge | Legacy names kept for PHP shells |
| `--hw-stage-wide` / `--content` / `--cozy` / `--rail` | `var(--hw-layout-content)` | Stage densities all resolve to the Home plank |
| `--hw-stage-max` | `1920px` | Rare full-bleed plateau (e.g. Communities commons ad-aware cap math) |
| `--hw-stage-pad` / `--hw-stage-pad-sm` | fluid `clamp` | Optional inner pad when a surface needs it (most hubs use edge-baked content) |
| `--hw-ad-rail` | `200px` | Reserved side flank for ads when viewport ≥ ~1680px |
| `--hw-bp-sm` … `--hw-bp-xxl` | `720` / `900` / `1180` / `1440` / `1680` | Breakpoint reference tokens (docs + JS); `@media` uses the same px literals |
| `--hw-section-gap` | fluid `clamp` | Vertical rhythm between homepage / hub sections |
| `--hw-grid-gap` | fluid `clamp` | Discovery grid gutters |
| `--hw-card-min` | `11.5rem` | Min track size for fluid discovery grids (`auto-fill` / `minmax`) |
| `--hw-card-rail-min` | `9.5rem` | Fixed-ish width for horizontal scroll rails |
| `--hw-card-aspect` | `2 / 3` | Cover aspect ratio |
| `--hw-measure` / `--hw-measure-wide` | `42ch` / `56ch` | Cap text-heavy columns on ultrawide |

**Behavior:** Explore (`.hw-e7-w`) and Stage hubs share `--hw-layout-content`. From 1181px up that column is **viewport − 2×48** (capped at 2464). **Home is the exception (round 6):** `.W` uses `--home-col` = `min(1344px, 100vw − 96px)` so the W1c tray stays 1382 and the shelf wells stay ~1324 above 1440. Do **not** remount per-page `*-stage: 2360px` overrides on Explore. Carousel shelves: sticky visible plank + overlay `.snav` so plank/rail L/R match the content column; Story shelf keeps horizontal inset on `.ssrow` (not the `.ssclip` scrollport); `.shelf.ssh` clips L/R to plank ends with vertically expanded `clip-path` plus solid end shade curtains (no glow/gradient blob); other shelves keep `.shelf` `overflow` + `clip-path: inset(0)`. Under-plank shadow feathers ~56px at each end; `--sg` is fit-distributed so covers are never mid-cropped at the track edge; `--pin` stays at `30px`. Explore `exploreFitRow()` keeps **8 columns at ≤1344 content** and grows columns on ultrawide so covers stay ~147–160px.

**Discovery grids:** Prefer `repeat(auto-fill, minmax(min(100%, var(--hw-card-min)), 1fr))` so column count grows with viewport while cards keep an intentional minimum width. Do **not** hard-code `repeat(6)` / `repeat(4)` ladders for story discovery. Horizontal rails (`Rail`) keep `--hw-card-rail-min` + scroll-snap.

**Ads:** On viewports `min-width: 1680px`, hub shells also cap to `100vw - 2 * --hw-ad-rail` so left/right flanks stay free for ads. Narrower desktops use the full stage column (ads typically hidden). Empty side space on a wide monitor is **intentional**, not a bug. In-feed promotions use the same grid cell as story cards (sponsored discovery cards)—see [`monetization-system.md`](monetization-system.md)—not sidebar banners.

**Do not** apply `--hw-stage-max` to chapter reader body width or long prose columns; those stay on reader tokens / `--hw-measure` for line length.

**Wired surfaces:** Homepage shell, Communities (commons + v3 stage), Explore, Profile hearth, Rankings, Library, Quest Board, Collections hero. React islands mirror tokens in [`frontend/src/tokens/layout.css`](../frontend/src/tokens/layout.css) and use `Stage` / `DiscoveryGrid` / `PromoCard`.

**QA refs:** 1024 / 1280 / 1366 / 1440 / 1600 / 1920 / 2560 / 3440 (width) at 100% zoom. Confirm Library CTAs follow **Settings → Appearance** (ember flame / midnight steel / parchment brass)—not legacy profile accent meta.

---

## Interaction styling

### Controls kit v2 (canonical chrome)

Shared interactive language lives in [`HearthWriteControls.css`](../wp-content/themes/kadence-child/CSS/HearthWriteControls.css) (PHP) and `frontend/src/primitives/{button,chip,segmented}.css` (React). Surface sheets **position and space** controls; they do not invent new button recipes.

| Role | Classes | Geometry |
|------|---------|----------|
| Primary CTA | `.hw-btn.hw-btn--primary` | 40×10px radius (48×12 hero via `--lg` / `--hero`) · solid accent · weight 600 |
| Secondary | `.hw-btn--secondary` (`.hw-btn--ghost` alias) | surface-2 fill, no border |
| Quiet / danger | `.hw-btn--quiet` / `--danger` | 36px, transparent; danger uses `--hw-control-danger` |
| Icon | `.hw-btn--icon` (+ `--primary` for circular send) | 36 default · 32 small · 40 lg |
| Chip / filter | `.hw-chip` | 32×pill; selected **inverts** to ink on canvas |
| Segmented | `.hw-seg` / `.hw-seg__btn` | pill track + surface-1 thumb |
| Tabs | `.hw-tabs` / `.hw-tabs__btn` | underline 2px accent when `.is-on` |
| Badge | `.hw-badge` | 22×6px radius · 11px 600 caps |
| Input | `.hw-input` (+ `.hw-field`) | 40×10px · hairline · focus accent ring |

**Depth tokens** (packs remap): `--hw-surface-1/2/3`, `--hw-hairline`, `--hw-accent-hover/press/ink/tint/ring`, `--hw-control-h*`, `--hw-control-radius*`.

**Rules:** one primary per view · pills only for chips/seg · weight 500/600 in chrome · shadows only on floating menus/toasts · no Unicode glyph icons in chrome · nothing interactive under 32px · `prefers-reduced-motion` honored · `:focus-visible` uses 3px `--hw-accent-ring`.

**Room flag on:** the same classes pick up [`HearthWriteRoom.css`](../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css) (PHP) and [`room-controls.css`](../frontend/src/primitives/room-controls.css) (React `Button`, `IconButton`, `Chip`, `Segmented`). Primary is an accent pill, secondary and ghost are a 1px outline pill, quiet and link stay text, tabs keep a 2px accent underline, and `.hw-toggle` is the Follow / Following switch (`aria-pressed` or a checkbox). The focus ring is a 3px `--hw-pg-focus` outline. Phone widths (`max-width: 720px`) give those controls a 44px minimum. Colour is `--hw-pg-*` only. The cards block in that same PHP file, twinned by [`room-cards.css`](../frontend/src/components/room-cards.css), frames StoryCard, PromoCard, StoryCover, BookSpine, progress, avatars, and tag chips: 2:3 cover, hairline ring, soft shadow, and an optional `--hw-card-tint` printed from `hw_cover_palette` on PHP surfaces only. A story with no cover shows its title as an imprint. Book spines recolour from `--hw-spine-0` through `--hw-spine-11` in `book-spine.css` when the flag is on (P1A-13). Dummy slots render as geometric vessels. Flag off does not match those selectors, and `HearthWriteControls.css` is not restyled. Pages reuse this kit instead of forking button recipes. The public action is Follow, not Like.

**Room empty, loading and error (P1A-11):** the same stylesheet skins `.hw-empty` and `.hw-vessel`, and defines `.hw-room-skeleton`. React uses `Vessel` (`tone` empty or error, optional `mark`) and `Skeleton`. One sentence sits in the vessel copy. One action uses the controls kit (Follow, not a second recipe). Set 4b marks (`partials/mark-*.svg`) are 64×64, `aria-hidden`, and colour from `--hw-pg-text`, `--hw-pg-accent` and `--hw-pg-line`. `hw_room_partial('mark-shelf')` prints one only while the flag is on. The skeleton sheen is `animation: none` under `prefers-reduced-motion` and `data-hw-fx="off"`. Empty slots stay vessels: the shelf mark is rails, and no mark draws a book. Flag off leaves `.hw-empty` and the existing vessel motif untouched.

**Room forms (flag on):** the same sheet skins `.hw-input` / `.hw-field`, `.hw-auth__input`, and `.hw-settings__label` inputs. Resting state is an underline on a `--hw-pg-tint` fill; `:focus-visible` adds the 3px focus ring. Error (`.is-invalid`, `[aria-invalid="true"]`, `.hw-auth__notice--err`, `.hw-settings__msg.is-error`) and valid (`.is-valid`, `:user-valid`, ok notices) each add a geometric mark, so the state is not colour alone. Helper text stays `.hw-field__help` / `.hw-settings__hint`. Labels stay visible. `:-webkit-autofill` / `:autofill` repaints with the field fill so dark schemes do not flash white. There is no React field primitive; auth, settings, and any `.hw-input` pick this up from the enqueued sheet. `HearthWriteControls.css`, `HearthWriteAuth.css`, and `HearthWriteSettings.css` are not restyled: the Room selectors outrank them, and a `:not(.hw-room)` guard would change flag-off specificity.

**Icons:** PHP `hw_icon($name)` in [`HearthWriteIconsPack.php`](../wp-content/themes/kadence-child/PHP/HearthWriteIconsPack.php); React `Icon` in `frontend/src/primitives/Icon.tsx` + `iconPaths.ts`. Control chrome uses stroke SVGs (`chevron-up/down`, `send`, `arrow-left`, …) — not Unicode ▲▼→←. Aliases: `trash`→`delete`, `upvote`→`chevron-up`, `envelope`→`mail`.

**Migration:** alias legacy classes beside kit classes (`class="hw-messages__btn hw-btn hw-btn--primary"`); retire legacy selectors in a later phase. Shortcodes, AJAX actions, nonces, and `data-hw-*` hooks stay untouched. Paint owners: React hubs when `HW_*_REACT` is on (edit `frontend/` + rebuild); PHP fallbacks only for `?hw_ui=php` / story boards / reader. **Do not** put ivory hub `hw-seg` / `hw-btn` on chapter-reader tools or discussion — those stay on reader `--hw-disc-*` / `--hw-tools-*` charcoal glass chrome (`.hw-reader-discussion--hearth`, `.hw-reader-tools--hearth`). After editing theme CSS/JS under `kadence-child`, run `npm run minify:theme` in `frontend/` — with `SCRIPT_DEBUG` off WordPress serves `.min.*` siblings. Pull requests that change those files also run `node frontend/scripts/check-room-guards.mjs --min`, which re-minifies in memory with the same esbuild options and fails if the committed `.min` sibling differs. Migrated live: React Messages, React Communities composer/toast/segmented sort, SocialPost reply composer, Feed tabs, PHP story/Suggestions composers; reader discussion + tools hearth chrome.

**Toast / confirm:** Sitewide `kchw-hw-toast` (`HearthWriteToast.js`) exposes `window.hwToast(message, { tone?, duration? })` and `window.hwConfirm(message, opts) → Promise<boolean>`. Chrome lives in Controls.css (`.hw-toast*`, `.hw-confirm*`). React mirrors via `Toast` / `useToast` (`preferGlobal` defaults on so islands share the PHP host). Prefer toast over `alert()` on high-traffic AJAX surfaces; use confirm for destructive actions.

**Room flag on:** the same hosts pick up the overlay block in [`HearthWriteRoom.css`](../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css). Panels, menus and toasts sit on `--hw-pg-bg` with a hairline and no blur (`prefers-reduced-transparency` forces `backdrop-filter: none`). Sheets use `--hw-pg-z-sheet` and toasts use `--hw-pg-z-toast`, each added to a legacy ceiling of 12100 so they stay above today's nav until that chrome moves to `--hw-pg-z-nav`. Story-page `!important` paint for `.hw-body-dropdown` and the modal stack is limited to `body:not(.hw-room)` via `:where()`, so flag-off specificity does not change. Phone body dropdowns keep the existing bottom-sheet position and gain a hairline grabber. The public action on the status menu stays Follow. No script, nonce, or `data-hw-action` changes. React toasts use the same declarations in [`toast.css`](../frontend/src/components/toast.css).

### Other interaction notes

- **Links:** Default `var(--hw-gold)` → hover `var(--hw-flame-light)` with **short color/opacity transition** (~0.18s).
- **Kadence accent remap:** Customizer defaults (`--global-palette1` / `--global-palette-highlight` / button bg) are remapped to `var(--hw-flame)` / `var(--hw-gold)` in [`HearthWriteDesignTokens.css`](../wp-content/themes/kadence-child/CSS/HearthWriteDesignTokens.css) (and theme packs) and reinforced via late `wp_add_inline_style` on `kadence-global` in `functions.php` so packs can recolor Kadence chrome without fighting Customizer blue.
- **Kadence chrome not used:** On front-end requests where `hw_global_nav_should_render()` is true, `HearthWritePublicBranding.php` removes `Kadence\header_markup` from `kadence_header` and does not print `header.min.css`. Story focus keeps the Kadence masthead because that page turns the HearthWrite nav off. `footer.min.css` and Kadence `rankmath.min.css` are dequeued everywhere on the front end; `#colophon` still renders and the clay footer is styled by `HearthWriteLegal.css`. `kadence-splide.min.css` loads only on single `post` (the related-posts carousel). `HearthWriteCommunity.css` loads for community pages (hub, a `hw_space`, profile, suggestions), not on single stories; Arena loads it only for `hw_arena_view=entry`. `HearthWriteThemePacks.css` stays global: its selectors match `html[data-hw-theme]` after the palette boot, including ember + dark chosen in `localStorage`, so the server cannot omit the file.
- **Kadence button hover fill:** Parent `global.min.css` sets `button:hover/focus/active` to `--global-palette-btn-bg-hover` (flame orange). DesignTokens resets that fill/color on generic buttons so sections and ghost controls stay transparent; `.hw-btn--primary` keeps its ember fill via Controls.css.
- **Active / selected:** `is-on`, `is-active`, `aria-pressed` / `aria-selected` mirrored for chips, tools, review votes.
- **Micro-feedback:** `hw-action-pop` keyframes (tiny lift + scale) for successful toggles; JS may add **`hw-action-pulse-inline`** (story hero inline) for the same idea—keep duration **&lt; 250ms**.

---

## Animation philosophy

- **Entrance:** `hwFadeLift` — opacity + **12px translateY**, ~0.45s ease—used on cover, cards, stat blocks.
- **Ambient:** Shimmer + glow pulses on progress/chapter rows—**slow, low-amplitude**, pointer-events none.
- **Reduced motion:** `@media (prefers-reduced-motion: reduce)` and `html[data-hw-motion="reduced"]` disable ambient/entrance animations and transitions (including `.hw-story-page`, shelf/alcove FX, shaders, and animated WebP layers, which fall back to static frames), and force **`scroll-behavior: auto`**. New animations **must** hook both checks.

---

## Accessibility considerations

- **Focus:** `:focus-visible` outlines on interactive elements in story chrome (not `:focus` alone—avoids mouse focus ring noise).
- **Contrast:** Text ladder keeps **cream on dark**; muted text reserved for non-essential meta only.
- **Motion:** `prefers-reduced-motion` block above.
- **Reader width / line height / font scale:** Exposed as CSS variables **and** persisted preferences—supports low-vision readers without breaking layout (column still `min(100%, var(--hw-reader-width))`).
- **Screen reader:** `.screen-reader-text` patterns in chapter reader CSS where applicable.

---

## CSS architecture

**Per-surface stylesheets** — Story, chapter, homepage, explore are **separate files** to reduce accidental cross-page regression and keep enqueue logic simple (`is_singular('story')`, etc.).

**Layering inside a surface:**

1. **Tokens** (`:root` or shell root).
2. **Theme / shell reset** (full-bleed `body.single-*` chains neutralizing Kadence width/padding/backgrounds).
3. **Layout regions** (hero, tabs, grids).
4. **Components** (cards, pills, modals).
5. **Polish pass** (shimmer, glow)—often in a dedicated trailing section of the file (e.g. “POLISH PASS” in story CSS).

**PHP coupling**

- **PHP coupling:** Story-page polish lives in `HearthWriteStoryPageCSS.css` (POLISH PASS). Chapter reader CSS is enqueued as `kchw-hw-chapter-reader`; the layout only inlines `#hw-chapter-reader-css` when that handle is not already queued.

---

## Selector philosophy

1. **Root scoping:** Prefer **`.hw-story-page …`**, **`.hw-chapter-reader …`**, **`.hw-homepage-shell …`** so Kadence global styles are not overridden site-wide.
2. **Body context for bleed:** `body.single-story …` and `body.single-chapter …` chains reset `#page`, `.site`, `.entry-content`, etc. These are **intentionally heavy**—they fight the parent theme layout. Treat as **frozen contracts**: changing them affects every story/chapter view.
3. **Low specificity where possible** — Single class + element; avoid deep `div div div` chains unless needed for Kadence specificity wars.
4. **`!important`:** Used on some theme overrides (full-bleed, transparent backgrounds). Standards say **avoid unless unavoidable**—here it is often **unavoidable** against Kadence. Do not spread `!important` into new component rules by habit.

---

## Component isolation philosophy

- **`isolation: isolate`** on full-bleed story wrapper creates predictable stacking for hero overlays.
- **`overflow-x: clip`** on story page and reader root reduces horizontal scroll bleed from wide children.
- **Portaled UI** (modals moved to `body` in JS) must carry **scoped class names** (`hw-body-modal`, etc.) so global CSS can target them without unscoped `div` rules.

---

## Regression prevention principles

Aligned with **Hearthwrite CSS standards**:

- **Scoped component CSS** over global edits.
- **No bright white** sections; preserve ember/parchment identity.
- **Spacing consistency** — reuse tokens and `gap` before inventing new pixel values.
- **Minimal nesting** — easier diff review and lower specificity debt.
- **Additive polish** — extend polish sections or tokens rather than rewriting hero/grid unless requested.
- **Visual review** — compare against neighbors (story vs homepage vs reader) when changing tokens—`--hw-gold` shifts propagate everywhere.

---

## Consistency systems (cross-surface)

| Concept | Story page | Homepage shell | Chapter reader |
|---------|------------|----------------|----------------|
| Deep void base | `--hw-bg-deep` stack | `--hw-ember-bg` / `--hw-bg` | `#050201` |
| Link gold | `--hw-gold` | `--hw-gold` | `#f4dec0` links in header blend |
| Flame CTA | `--hw-flame` | `--hw-accent` | Progress / heat accents |
| Radius language | `--hw-radius-md`… | `12–16px` cards | Tool panels / bars |

When adding a new surface, **start by copying the token block** and renaming only what must diverge—avoid one-off hex colors.

---

## Interaction with JS

- **Reader tools:** JS sets **`--hw-reader-*`** on `.hw-chapter-reader`; CSS never hardcodes final font size—uses `calc(1rem * var(--hw-reader-font-scale))`.
- **State classes:** `is-open`, `is-hidden`, `hw-focus-toolbar-visible`, `aria-expanded`—CSS should key off the same classes JS toggles to avoid split sources of truth.

---

## File size and maintainability

- `HearthWriteStoryPageCSS.css` is a thin `@import` list; each split `HearthWriteStoryClay*.css` file is capped at 800 lines. Edit the split file that owns the surface.

---

## Future scalability considerations

1. **Design tokens package** — Moving `:root` tokens to a single **shared partial** (build step or `@import`) would keep homepage/story/chapter in sync without copy-paste drift.
2. **Dark/light** — Reader has **theme class** hooks; story page could extend the same pattern instead of new unrelated palettes.
3. **Container queries** — Useful for card grids inside variable sidebars; not yet a baseline requirement.
4. **Inline vs file** — Story-page polish is file-based. Chapter reader inlines CSS only as a WPCode-portability fallback when the child stylesheet is not enqueued.

---

## Related documentation

- [`story-page-system.md`](story-page-system.md) — shortcode structure + file-based polish.
- [`chapter-reader.md`](chapter-reader.md) — reader layout + tool variables.
- [`homepage-architecture.md`](homepage-architecture.md) — homepage shell + enqueue.

---

## Theme pack smoke notes

Quick matrix for `ember` / `cinder` / `midnight` / `parchment` (logged-in + meta or `?hw_theme=`):

| Surface | Expectation |
|---------|-------------|
| Global nav | Canvas, CTA Write pill, search field borders follow pack (`--hw-fe-*`). Flag off stays on those tokens. Flag on, the desktop bar uses `--hw-pg-*`. |
| Weekly Prompt | Hub + entry chrome follow pack via `--hw-fe-*` |
| Homepage | H3 follows the reader palette (`data-hw-palette`), not the ivory/cinder pack, while that attribute is set. PHP fallback still follows the pack. |
| Explore / Collections / Rankings / **Library** | Shell bg + primary buttons follow pack (`--hw-flame` / React `--hw-*`) |
| Profile / Settings / Studio / Guidebook | Ivory editorial sheets follow pack via `--hw-fe-*` |
| Story hero / Chapter reader | Partial — many local hex; reader light mode stays separate |
| Communities | Follow pack via shared tokens; check panel chrome |

**Known hardcoded leftovers (punch-list, not blocking v1):**

- Painted atmosphere plates (homepage hearth wash, rankings wash) were removed with the retired Hearth Wash direction — packs now apply **hue-shift + themed veils** via CSS tokens so fire-orange art does not fight cinder/midnight/parchment chrome. Dedicated Recraft plates per pack remain a Phase 5 upgrade.
- Chapter reader **light mode** stays a separate concern by design.
- A few Studio Almanac / KPI chart accents may still use local `--hw-kpi-*` colors.
- Genre chip colors stay fixed (not remapped per UI theme).
- Surfaces that still hardcode ivory/ember hex (instead of `var(--hw-fe-*)` / `var(--hw-*)`) will ignore packs until migrated.

**Immersion fix (post–v1 hardening):** RGB channel tokens (`--hw-flame-rgb`, `--hw-gold-rgb`, …) so `rgba()` glows follow packs; Author Dashboard `--hw-ad-*` wired to `--hw-*`; bulk surface hex→token migration across high-traffic CSS.

---

*Last reviewed 2026-12-26 against `CSS/tokens/hw-clay.css`, `frontend/src/sections/home/h3/home-shelf-scenes.css`, `HomeShelfSceneOverlay.tsx`, `HearthWriteStoryPageCSS.css`, `HearthWriteChapterReader.css`, `HearthWriteHomepage.css`, `HearthWriteThemePacks.css`, `hard/LOCKED.md`, and `.cursor/rules/Hearthwrite-CSS-Standards.mdc`.*
