---
name: hearthwrite-cosmetics
description: HearthWrite v2 Cosmetics art direction, asset pipeline, Recraft/Nano Banana style locks, CSS flair hooks, and live Playwright verification checklist. Activate before designing, generating, or wiring any HearthWrite cosmetic pack or modular item.
---

# HearthWrite Cosmetics Craft & Pipeline Skill

Use this skill whenever creating cosmetic packs, avatar frames, profile badges, banners, chapter reader dividers, shelf materials, window scenes, or ledge props for HearthWrite.

## 1. Anti-Hyperrealism & Cohesive Style Lock (Non-Negotiable)

Never generate hyperrealistic 3D CGI, glossy plastic metal, photorealistic renders, or generic neon game-shop clutter. Every cosmetic must belong inside HearthWrite's **sunken walnut clay, bookbinder's brass, and warm editorial storybook** world.

### Two Approved HearthWrite Cosmetic Art Styles

1. **Style A — Bookbinder Gold-Foil Vector (`Recraft V4.1 Vector` / `Recraft V4.1 Pro Vector`)**
   - **Primary flagship style** (locked by Tre for **First Hearth** via Design 3).
   - Recraft `input_style_id`:
     - `a6a46543-fc32-4411-b3a7-59ce29850b16` (`Recraft V4.1 Vector`) — clean minimalist editorial vector craft.
     - `9b93d447-7660-4dfc-8877-ee4ae2903b96` (`Recraft V4.1 Pro Vector`) — richer layered vector ornament.
   - Output is a **true SVG** (`recraftv4_1_vector`), infinitely sharp from `128px` profile hero down to `32px` comment avatars.
   - Always strip `<metadata>` C2PA blobs and full-bleed background `<path fill="rgb(...)" d="M 0 0 L ... z"/>` rects so the SVG is 100% transparent.

2. **Style B — Editorial Bookplate Illustration (`image-generator` / Nano Banana)**
   - **Preserved secondary style** (locked by Tre from Design 1 for future heirloom / illustrated packs, window scenes, ledge props, and ornate banners).
   - Reference asset saved in repo: `wp-content/themes/kadence-child/assets/cosmetics/style-refs/editorial-bookplate-laurel.png`.
   - Visual recipe: 2D editorial storybook / fine gilded bookbinding illustration (like *Hades* or *Pentiment* UI ornaments), matte-satin brushed antique brass (`#d8a25e`, `#f0d3a0`, `#8a6434`) with crisp dark walnut ink linework, warm terracotta ember (`#b85c3a`) accents, isolated on flat `#1a1411` with empty center.
   - Extract transparent PNG via BFS flood-fill from outer corners + empty circle center with 2px feathered anti-aliasing (preserves dark interior ink lines without eating them), then center-crop into a square canvas with ~8% uniform margin.

### Prompt Hygiene
- **Homepage Hero window scenes & ledge props MUST be pure sculpted vector SVG** matching the default rainy-night window's crisp geometric/gradient style — **NEVER** put painterly AI raster illustrations inside the Hero window (they break the Clay/vector page cohesion).
- **Never write "6 o'clock" or "12 o'clock"** in raster image prompts (models draw literal clock hands!). Write `"bottom center"` and `"top center"` instead.
- Always specify `"completely empty solid flat #1a1411 circle in the center, zero text, zero portrait, not 3D, not photorealistic"`.
- Keep avatar frame silhouettes **balanced 360°** — avoid tall lopsided top spikes or scattered floating dots that look tacky at small sizes.

## 2. Asset Locations & Budgets

- Store cosmetic assets under `wp-content/themes/kadence-child/assets/cosmetics/`:
  - `frames/` — transparent `.svg` or `.webp`/`.png` circular avatar frames (`<= 120KB` SVG, `<= 80KB` raster)
  - `badges/` — crisp `.svg` profile/comment badges (`<= 24KB`)
  - `dividers/` — `.svg` chapter reader scene dividers (`<= 24KB`)
  - `banners/` — `.svg` or `.webp` profile banners (`<= 150KB`)
  - `style-refs/` — preserved style references (not served directly to users)

## 3. Circular Avatar Frame Safe-Zone & Scaling

Every avatar frame MUST be verified at **two scales**:
1. **Profile Hero (`102–112px` circular avatar core):** frame overlay `180–204px` centered over the avatar (`position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); pointer-events: none; z-index: 3`).
2. **Comments / Communities (`32–36px` circular avatar core):** frame overlay `54–60px` centered — silhouette must remain crisp and legible without obscuring adjacent author text.

## 4. Wiring into HearthWrite v2 Cosmetics Architecture

- **Pack & Item Definitions:** `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmeticPacks.php` and `HearthWriteCosmetics.php` (12 v2 modular slot categories: `theme_pack`, `shelf_material`, `bg_texture`, `window_scene`, `ledge_prop`, `reader_divider`, `reader_paper`, `typing_fx`, `profile_banner`, `avatar_frame`, `username_fx`, `action_fx`, plus `badge` / `pack` support).
- **Flair CSS:** `wp-content/themes/kadence-child/CSS/HearthWriteCosmeticsFlair.css` — ensure both **Dark** and **Light** themes have high contrast (e.g. light-mode gilded username uses deeper burnished bronze/ember gradient so it stays legible on cream parchment).
- **Seeding:** Bump `hw_cosmetics_seed_version` or run `hw_cosmetics_seed_defaults(true)` via WP-CLI when adding new packs so local/staging DBs pick them up cleanly.
- **Visual Verification:** Capture `1440px` Dark + Light on `/cosmetics/` and `/profile/` (with pack equipped) and inspect every screenshot via `read_file` before reporting completion.
