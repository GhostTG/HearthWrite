# Hearthwrite visual and CSS system

Engineering reference for **how Hearthwrite looks and how styles are organized**—design tokens, surfaces, motion, responsiveness, and rules for safe change. This complements [`.cursor/rules/Hearthwrite-CSS-Standards.mdc`](../.cursor/rules/Hearthwrite-CSS-Standards.mdc) (always-on agent guidance).

**Primary stylesheets**

| Surface | File | Scope / entry |
|---------|------|----------------|
| Story hero + tabs | [`HearthWriteStoryPageCSS.css`](../wp-content/themes/kadence-child/CSS/HearthWriteStoryPageCSS.css) | `.hw-story-page`, `body.single-story` bleed |
| Chapter reader | [`HearthWriteChapterReader.css`](../wp-content/themes/kadence-child/CSS/HearthWriteChapterReader.css) | `body.single-chapter`, `.hw-chapter-reader` |
| Homepage / discovery chrome | [`HearthWriteHomepage.css`](../wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css) | `.hw-homepage-shell` (often inlined from PHP) |
| Rankings board | [`HearthWriteRankings.css`](../wp-content/themes/kadence-child/CSS/HearthWriteRankings.css) | `.hw-rk`, `/rankings/` |
| RPG Profile | [`HearthWriteProfile.css`](../wp-content/themes/kadence-child/CSS/HearthWriteProfile.css) | `.hw-profile-shell`, `/profile/` |
| Notifications inbox | [`HearthWriteNotifications.css`](../wp-content/themes/kadence-child/CSS/HearthWriteNotifications.css) | `body.hw-notifications-page`, `/notifications/` |
| Progression v2 | [`HearthWriteProgression.css`](../wp-content/themes/kadence-child/CSS/HearthWriteProgression.css) | `.hw-prog-*`, profile Progress tab when v2 enabled |
| Other | `HearthWriteExplore.css`, `HearthWriteCollections.css`, `HearthWriteGuidebook.css`, `HearthWriteCommunity.css`, … | Feature-specific shells |

**Inline / dynamic CSS**

- Story hero may ship **`<style id="hw-inline-polish-v2">`** from [`HearthWriteStoryHeroShortcode.php`](../wp-content/themes/kadence-child/PHP/HearthWriteStoryHeroShortcode.php) for rapid layout polish scoped under `.hw-story-page`.
- Chapter layout v1 may embed reader CSS in PHP for WPCode portability; the child theme also enqueues `HearthWriteChapterReader.css` on singular `chapter`.

---

## Visual philosophy

1. **Immersive, warm, cinematic** — UI reads as **embers on parchment**: deep brown/black voids, soft cream text, amber/orange **flame** accents—not clinical white cards or flat Material gray. (“Parchment” here is **color warmth**, not aged-paper chrome on cards.)
2. **Layered depth** — Backgrounds stack **radial hotspots + vertical washes** so pages feel lit from within (hearth glow) rather than flat `#222`. Illustration atmosphere follows **Hearth Wash** — see [`art-direction.md`](art-direction.md).
3. **Typography-led hierarchy** — Display moments use **Playfair**; long reading and body UI use **Lora** (or system serif fallbacks). Scale with **`clamp()`** so hero titles survive phones without separate HTML per breakpoint.
4. **Restraint on chrome** — Borders are often **low-alpha gold** (`rgba(253,186,116,0.14)`); shadows deepen space (`--hw-shadow-*`) instead of hard outlines. Interactive panels stay **modern glass**; watercolor is atmosphere behind UI.
5. **Additive polish** — Prefer small motion (fade-lift, shimmer) and token tweaks over redesigns that churn selectors.

---

## Ember / parchment theme (tokens)

`HearthWriteStoryPageCSS.css` defines **`:root` tokens** reused across the story surface (homepage uses a parallel set inside `.hw-homepage-shell` for similar semantics).

| Token group | Examples | Role |
|-------------|-----------|------|
| **Backgrounds** | `--hw-bg`, `--hw-bg-deep`, `--hw-bg-soft` | Page void; stepping darker reads as “stage floor.” |
| **Surfaces / panels** | `--hw-panel`, `--hw-panel-solid`, `--hw-panel-soft`, `--hw-panel-light` | Cards, modals—**translucent browns**, not white panels. |
| **Text** | `--hw-text`, `--hw-text-strong`, `--hw-text-soft`, `--hw-muted`, `--hw-muted-2` | Parchment ladder; muted lines for meta. |
| **Accent** | `--hw-flame`, `--hw-flame-light`, `--hw-gold`, `--hw-red`, `--hw-cinder` | CTAs, links, danger; **gold** for links/default emphasis, **flame** for heat/active. |
| **Borders** | `--hw-border`, `--hw-border-strong` | Hairline vs emphasized edge. |
| **Shadows** | `--hw-shadow-sm/md/lg`, `--hw-shadow-fire` | Elevation + **ember underglow** on key actions. |
| **Radius** | `--hw-radius-sm` … `--hw-radius-2xl` | Consistent rounding (10–30px). |
| **Layout** | `--hw-content-width`, `--hw-page-pad` | Max content width + responsive gutters (`5vw` on story page; homepage may use `clamp`). |

**Chapter reader** adds **reader-specific variables** on `.hw-chapter-reader`:

- `--hw-reader-font-scale`, `--hw-reader-line-height`, `--hw-reader-width` — driven by JS for accessibility without reloading.

**Anti-pattern (explicit standard):** Avoid large **#fff** or **#f5f5f5** fills that break immersion; if a light surface is required, use **controlled parchment tints** (`rgba(255,244,232,0.04)` style) or the dedicated **light reader theme** class path, not default WP blocks styling.

---

## Typography hierarchy

| Role | Typical stack | Notes |
|------|----------------|------|
| **Display / titles** | `"Playfair Display", Georgia, serif` | Hero story title, major headings; often `clamp()`-sized. |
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

- **Cover path:** `background-image: var(--hw-cover-image)` on `.hw-hero-bg` with **blur + saturate + scale** for cinematic backdrop separation.
- **Vignette stack:** Multiple **linear + radial** layers on `::before` / overlay divs to pull focus to title row and keep edges dark.

**Chapter reader:**

- Near-black **`#050201`** base; header blends with **linear-gradient** into transparent; progress bars use **multi-stop linear** gold/orange fills.

**Principle:** Gradients are **stacked, low-contrast steps**—never one harsh band from `#000` to `#fff`.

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
2. **Breakpoint ladders** in story CSS (e.g. **1180px**, **900px**, **720px**) adjust tab padding, hero density, and featured rails—not one “mobile” cut.
3. **Avoid `100vw` on bleed layouts where possible** — chapter reader comments note **`100vw` scrollbar shift**; prefer **`100%`** + parent width normalization.
4. **Touch targets** — Tab buttons get **min-height ~50px** on small screens; bottom nav and tools sized for thumbs.

---

## Interaction styling

- **Links:** Default `var(--hw-gold)` → hover `var(--hw-flame-light)` with **short color/opacity transition** (~0.18s).
- **Buttons:** Inherit font; cursor pointer inside `.hw-story-page`; **focus-visible** ring: **2px** gold outline, **3px** offset (explicit block in story CSS).
- **Active / selected:** `is-active`, `is-selected`, `aria-pressed` mirrored in class toggles for chips, tools, review votes.
- **Micro-feedback:** `hw-action-pop` keyframes (tiny lift + scale) for successful toggles; JS may add **`hw-action-pulse-inline`** (story hero inline) for the same idea—keep duration **&lt; 250ms**.

---

## Animation philosophy

- **Entrance:** `hwFadeLift` — opacity + **12px translateY**, ~0.45s ease—used on cover, cards, stat blocks.
- **Ambient:** Shimmer + glow pulses on progress/chapter rows—**slow, low-amplitude**, pointer-events none.
- **Reduced motion:** `@media (prefers-reduced-motion: reduce)` disables those animations and **all transitions** inside `.hw-story-page`, forces **`scroll-behavior: auto`**. New animations **must** be hooked here if they affect comprehension or vestibular comfort.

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

- `HearthWriteStoryPageCSS.css` is **very large** (multi-thousand lines) by design—**part comments** (`Part 1/8`, …) mark regions. Prefer **editing the documented section** or the polish pass block over scattering one-off rules.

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

*Last reviewed against `HearthWriteStoryPageCSS.css` (tokens, hero, motion, focus, responsive), `HearthWriteChapterReader.css` (scoped shell, variables), `HearthWriteHomepage.css` (shell tokens), and `.cursor/rules/Hearthwrite-CSS-Standards.mdc`.*
