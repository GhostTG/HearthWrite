---
name: hearthwrite-cosmetics
description: HearthWrite v2 Cosmetics art direction, asset pipeline, Recraft/Nano Banana style locks, CSS flair hooks, and live Playwright verification checklist. Activate before designing, generating, or wiring any HearthWrite cosmetic pack or modular item.
---

# HearthWrite Cosmetics Craft & Pipeline Skill

Use this skill whenever creating cosmetic packs, avatar frames, profile badges, banners, chapter reader dividers, shelf materials, window scenes, or ledge props for HearthWrite.

## 1. Cohesive Style Locks & Tier Split (Non-Negotiable)

Never generate glossy plastic stock-CGI, unlit primitive 3D renders, or generic neon game-shop clutter. Match the art pipeline to the surface and rarity tier:
- **Sitewide Clay UI & Common–Rare Cosmetics:** Stay strictly inside HearthWrite's **sunken walnut clay, bookbinder's brass, and warm editorial storybook** world (Style A & Style B).
- **Profile Canvas Sandbox — Epic & Legendary Flagships:** Inside `.steam-backdrop` / `.steam-panel` on `/profile/`, high-craft **Cinematic Stylized 3D** (Style C — *Arcane* / Pixar / Steam Points Shop caliber) is explicitly approved.

### Three Approved HearthWrite Cosmetic Art Styles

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

3. **Style C — Cinematic Stylized 3D (`Blender 5.3 Cycles OptiX + AgX`, Epic & Legendary Profile Canvas Only)**
   - **Never code organic hero creatures/characters vertex-by-vertex in `bmesh`.** Start with a locked 2D concept, acquire sculpted/high-poly geometry via **Image-to-3D** (Hyper3D Rodin Gen-2, Tripo3D, Meshy, Hunyuan3D 2.5 / TRELLIS) or curated CC0/licensed kitbashing (Poly Haven, BlenderKit, Fab), and use Blender Geometry Nodes / OpenVDB for particles, foliage, and volumetric fire/smoke.
   - **Studio Master Template:** Build/load `/home/tre/hw-work/studio-3d/HearthWrite-Studio-Master.blend` via `tools/studio-3d/build_studio_master.py` (Cycles OptiX RTX GPU, OpenImageDenoise, **`AgX - Medium High Contrast`**, calibrated 16:9 backdrop + 1:1 avatar frame cameras with Profile Panel safe-zone guides, reusable PBR/Volumetric material library, 3-point + volumetric mist lighting, and subtle Fog Glow).
   - **Staged Look-Dev Loop:** Import external `.glb`/`.fbx`/`.vdb` with `tools/studio-3d/import_and_stage.py` and visually inspect clay silhouette, lighting/volumetrics, PBR surface roughness/edge-wear, and seamless loop motion before rendering the full 24–30 fps sequence (4–6s seamless loop).
   - **Delivery Encoding:** Encode PNG sequences with `tools/studio-3d/encode_cosmetic_media.py`:
     - Backdrops (`1920×1080`, 24–30 fps): `<slug>.webm` (VP9) + `<slug>.mp4` (H.264 High `faststart`) + `<slug>.webp` static hero poster (`<= 200 KB`).
     - Transparent Avatar Frames (`512×512` RGBA, 24 fps): `<slug>.webm` (VP9 with Alpha `yuva420p`, `auto-alt-ref 0`) + `<slug>.mov` (optional HEVC-alpha `hvc1` for Safari) + `<slug>.webp` crisp fallback poster.
     - `hw_cosmetics_resolve_media_sources()` and `hw_cosmetics_render_media_tag()` automatically detect sibling `.webm`/`.mp4`/`.mov` files next to any `.webp` poster, serve hover-play in Shop cards, autoplay on Profile Hero, pause on `prefers-reduced-motion` and background tabs (`visibilitychange`), and keep lightweight `<img>` on compact 32px inline comment avatars.

### Prompt Hygiene
- **Homepage Hero window scenes & ledge props MUST be pure sculpted vector SVG** matching the default rainy-night window's crisp geometric/gradient style — **NEVER** put painterly AI raster illustrations inside the Hero window (they break the Clay/vector page cohesion).
- **Never write "6 o'clock" or "12 o'clock"** in raster image prompts (models draw literal clock hands!). Write `"bottom center"` and `"top center"` instead.
- Always specify `"completely empty solid flat #1a1411 circle in the center, zero text, zero portrait, not 3D, not photorealistic"`.
- Keep avatar frame silhouettes **balanced 360°** — avoid tall lopsided top spikes or scattered floating dots that look tacky at small sizes.

## 2. Asset Locations & Budgets

- Store cosmetic assets under `wp-content/themes/kadence-child/assets/cosmetics/`:
  - `frames/` — `.svg` (`<= 120 KB`), `.webp` poster/fallback (`<= 150 KB`), and optional animated alpha-video `.webm` (`yuva420p`, `<= 800 KB`) / `.mov` (`hvc1`)
  - `backdrops/` — static `.webp` hero poster (`<= 200 KB`) plus optional seamless 24–30 fps looping `.webm` (VP9) & `.mp4` (H.264, target `1.0–2.5 MB` for flagship Epic/Legendary loops)
  - `badges/` — crisp `.svg` profile/comment badges (`<= 24 KB`)
  - `dividers/` — `.svg` chapter reader scene dividers (`<= 24 KB`)
  - `banners/` — `.svg` or `.webp` profile banners (`<= 150 KB`)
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
