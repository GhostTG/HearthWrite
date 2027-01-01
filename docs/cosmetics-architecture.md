# HearthWrite Cosmetics v3 — Packaged Shop Architecture & Implementation Plan

**Status:** Locked by Tre (2026-12-23)  
**Scope:** Cosmetics Shop (`/cosmetics/`), Loadout Organizer, Profile Canvas Sandbox (`/profile/`), Site-Wide Room Atmosphere, and Reader/Studio FX.

---

## 1. Core Philosophy

1. **No nickel-and-diming (Buy Once, Toggle & Mix Freely):** Every buyable cosmetic is a generous, self-contained package (e.g., an *Avatar Frame & Aura* includes both the frame and ambient aura; a *Cursor & Interaction FX* kit includes pointer visual, trail/click, typing FX, and action micro-effects). Users can independently toggle individual sub-parts on/off or mix sub-parts across any owned items in their Loadout.
2. **Profile Canvas Sandbox (Scoped Clay Exception):** The global HearthWrite navigation bar and all non-profile site surfaces remain anchored in HearthWrite’s Clay system. Inside `.steam-backdrop` / `.steam-panel` on `/profile/`, user-equipped cosmetics (`profile_backdrop`, `container_style`, `shelf_style`, `nameplate_kit`, `sticker_pack`, `spotlight_fx`) are **explicitly permitted to break out of Clay** into contrasting aesthetics (pixel art, pastels, synthwave, bookbinder brass, etc.) and mix freely per Bento tile.
3. **Pure Flair Firewall:** Cosmetics remain strictly decorative — never conferring trust, verification, XP, discovery rank, or moderation authority (see [`docs/monetization-system.md`](monetization-system.md)).
4. **Locked Rarity & Currency Policy (2026-12-24):**
   - **`common`:** Always **Free** (`0 Wisps`, `0 Embers`). Used for starter frames and baseline account unlocks.
   - **`uncommon` (`450–750 Wisps`) & `rare` (`900–1,400 Wisps`):** Current v3 modular expansion cosmetics are distributed purposefully across `uncommon` and `rare` based on visual scope and craft, and are earnable with **Wisps** at a deliberate multi-week grind.
   - **`epic`:** Reserved for future high-craft animated kits (high Wisp grind `2,500–3,500 Wisps` or Embers).
   - **`legendary` (Highest Rarities):** **Embers-only** (flagship Grand Collection Bundles & premium editions) or permanent exclusive grants (e.g., `first-hearth` Founder pack).

---

## 2. Locked Shop & Loadout Architecture (11 Packaged Categories + Collection Packs)

### Group 1 — Identity & Profile
| Category Key | Shop Label | Included in One Purchase | Independent Toggles / Mix-and-Match |
| :--- | :--- | :--- | :--- |
| `avatar_frame` | **Avatar Frame & Aura** | Oversized avatar frame + ambient under-glow/aura | Toggle frame & aura separately; pair Frame A with Aura B |
| `nameplate_kit` | **Nameplate & Flair Kit** | Username effect + Epithet/Title pill + optional profile display font | Toggle Name FX, Title Pill, and Profile Font independently; mix across owned kits |
| `badge` | **Badges & Seals** | Standalone / earned inline seal | Equip primary inline badge + pin multiple owned badges in the profile mini-ribbon |

### Group 2 — Profile Canvas & Showcases
| Category Key | Shop Label | Included in One Purchase | Independent Toggles / Mix-and-Match |
| :--- | :--- | :--- | :--- |
| `profile_backdrop` | **Backdrop & Hover Card** | Full-bleed `1440px` profile backdrop + matching Mini-Profile Hover Card background | Toggle backdrop, veil/motion, and hover card separately; mix Backdrop A with Hover Card B |
| `container_style` | **Container & Surface Style** | Main Profile Stage frame/glass + corner ornaments/dividers + Bento tile container styling | Apply globally **or** assign different owned styles to individual Bento tiles (e.g., RPG stage + Pastel shelf + Butter quote card) |
| `shelf_style` | **Shelf & Spine Style** | Shelf plank material & end-caps + book-spine edition styling | Toggle plank vs. spines separately; optionally use a different shelf on Profile vs. Library/Home |
| `sticker_pack` | **Sticker & Pin Pack** | Set of 4–6 themed pixel/pastel/editorial pins & stamps | Pin any mix from owned packs onto the Enamel Pin Board showcase or shelf rail |
| `spotlight_fx` | **Spotlight Glow & Accent** | Unclipped Featured Spotlight cover glow + matching stat/progress-bar accent gradient | Toggle cover glow and stat-bar tint independently |

### Group 3 — Room & Atmosphere *(Site-Wide / Homepage)*
| Category Key | Shop Label | Included in One Purchase | Independent Toggles / Mix-and-Match |
| :--- | :--- | :--- | :--- |
| `room_theme` | **Room Atmosphere Kit** | Site-wide Color Palette + Wall Texture + Homepage Window Scene + Homepage Ledge Prop | Toggle or swap any of the 4 parts across any owned Room Kits |

### Group 4 — Reader & Studio
| Category Key | Shop Label | Included in One Purchase | Independent Toggles / Mix-and-Match |
| :--- | :--- | :--- | :--- |
| `interaction_fx` | **Cursor & Interaction FX** | Custom cursor visual + cursor trail/click burst + typing keystroke FX + action micro-effects | Independent toggles for Cursor Visual, Trail/Click, Typing FX, and Action FX + scope selector (`Off / Activities / Studio / Everywhere`); mix across owned kits |
| `reader_kit` | **Reader Edition Kit** | Reader paper surface + chapter scene divider + illuminated drop-cap + bookmark ribbon | Toggle Paper, Divider, Drop-Cap, and Ribbon independently |

### + Collection Bundles
| Category Key | Shop Label | Included in One Purchase | Independent Toggles / Mix-and-Match |
| :--- | :--- | :--- | :--- |
| `theme_pack` | **Collection Packs / Grand Bundles** | Discounted themed bundle (up to all 11 categories at once) | Every unlocked item is granted into the user’s inventory and can be toggled, mixed, or overridden individually |

---

## 3. Retired / Consolidated Legacy Keys

| Legacy Key(s) | v3 Replacement / Disposition |
| :--- | :--- |
| `action_fx`, `typing_fx`, `sprint_finish_fx` | Merged into **`interaction_fx`** |
| `reader_paper`, `reader_divider`, `reader_dropcap`, `reader_ribbon` | Merged into **`reader_kit`** |
| `profile_banner` | Upgraded to **`profile_backdrop`** |
| `profile_spines`, `shelf_material` | Unified under **`shelf_style`** |
| `username_fx` | Upgraded to **`nameplate_kit`** |
| `cover_glow` | Upgraded to **`spotlight_fx`** |
| `bg_texture`, `window_scene`, `ledge_prop`, `theme_palette` | Internal sub-part keys of **`room_theme`** (not separate shop tabs) |
| `desk_blotter`, `surface_finish`, `alcove_ambient`, `flair_sigil` | **Retired** (removed from active shop/loadout surface) |
| *Explicitly excluded from v3* | Studio Desk Kit (`desk_kit`), Profile Awards (`profile_awards`), Showcase Art (`showcase_art`) |

---

## 4. Phased Implementation Plan (Branches off `develop`)

### Phase 1 — Schema, Category Registry & Per-Part Toggle Storage (Backend)
**Goal:** Establish the 11 v3 categories, sub-part toggle persistence, per-tile container overrides, and backwards-compatible migration for existing `first-hearth` and 4 free `avatar_frame` items.
- **Files owned (`hw-backend`):**
  - `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmetics.php` — update `hw_cosmetics_categories()` to the 11 v3 keys + `theme_pack`; keep legacy aliases mapped in `hw_cosmetics_slot_categories()` during migration; add `hw_cosmetics_part_prefs_get/set($user_id)` (stored as compact JSON in user meta `hw_cosmetics_part_prefs` for per-subpart toggles like `interaction_fx.cursor`, `interaction_fx.typing`, `avatar_frame.aura`, etc., plus per-tile `container_style` overrides keyed by Bento box id).
  - `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmeticsAjax.php` — add nonce-verified AJAX endpoints `hw_cosmetics_toggle_part` and `hw_cosmetics_set_tile_style` (strict whitelist of box keys & owned item IDs).
  - `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmeticPacks.php` — support multi-item `theme_pack` / Grand Bundle grants that populate all included v3 category items cleanly into inventory + support partial-ownership discount display.
- **Verification:** PHPUnit `CosmeticsTest.php` extended for v3 categories, part toggles, tile overrides, and refund/grant atomicity.

### Phase 2 — Loadout Organizer & Shop UI Overhaul (Frontend / PHP Render + CSS/JS)
**Goal:** Update `/cosmetics/` Shop tabs and Loadout Organizer to reflect the 4 groups, 11 packaged categories, Grand Bundle detail view, and inline sub-part toggles.
- **Files owned:**
  - `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmeticsLoadout.php` — update `hw_cosmetics_loadout_slot_defs()` to the 4 groups and 11 slots with inline sub-part toggle switches (e.g., inside `interaction_fx`: Cursor Visual / Trail / Typing FX / Action FX + Scope).
  - `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmeticsRender.php` — update `$cat_labels`, shop filter pills, and Grand Bundle card/modal layout showing all included categories with live preview swatches.
  - `wp-content/themes/kadence-child/CSS/HearthWriteCosmetics.css`, `HearthWriteCosmeticsLoadout.css`, `JS/HearthWriteCosmetics.js` — wire live preview + toggle AJAX calls + optimistic UI updates.
- **Verification:** `1440px` Dark + Light and `390px` Phone Playwright captures on `/cosmetics/` (Shop, Grand Bundle view, Loadout, Inventory).

### Phase 3 — Profile Canvas Sandbox & Per-Tile Container Skinning
**Goal:** Enable style-breaking profile cosmetics safely inside `.steam-backdrop` / `.steam-panel` without leaking into the global Clay navigation or other pages.
- **Files owned:**
  - `wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteProfileRender.php` — emit `data-hw-backdrop`, `data-hw-stage-style`, `data-hw-shelf-style`, `data-hw-spotlight-fx`, and per-box `data-hw-tile-style="..."` attributes from resolved user loadout + part prefs; render the **Enamel Pin Board** showcase when `sticker_pack` pins are equipped; render mini-ribbon badges & epithet pill.
  - `wp-content/themes/kadence-child/CSS/HearthWriteProfileClay.css` & `CSS/HearthWriteCosmeticPacks.css` — add scoped sandbox CSS rules (`[data-hw-stage-style="..."]`, `[data-hw-tile-style="..."]`, `[data-hw-shelf-style="..."]`) and Mini-Profile Hover Card styling.
- **Verification:** Verify global top nav remains 100% unchanged Clay while profile canvas switches cleanly across mismatched styles; confirm high text contrast on both dark and pastel skins; run `hw-quality-gate` and Playwright `1440` Dark/Light + `390` Phone checks.

### Phase 4 — Unified Cursor/Interaction FX & Reader Edition Runtime
**Goal:** Wire the consolidated `interaction_fx` and `reader_kit` toggles into live pages.
- **Files owned:**
  - `wp-content/themes/kadence-child/JS/HearthWriteInteractionFx.js` (new lightweight runtime replacing fragmented cursor/typing/action hooks) — respects `Off / Activities / Studio / Everywhere`, `prefers-reduced-motion`, and per-effect toggles (`cursor`, `trail`, `typing`, `action`).
  - Chapter Reader PHP/CSS hooks — apply `reader_kit` sub-toggles (paper texture, scene divider, illuminated drop-cap, bookmark ribbon) while respecting reader Dark/Light/Ember/Sepia contrast locks.

### Phase 5 — Starter Catalog & Grand Bundle Seeding
**Goal:** Seed the first complete v3 **Grand Collection Bundle** (all 11 categories) plus standalone mix-and-match items (including at least 1 pixel-art kit, 1 pastel kit, and 1 editorial/brass kit) and verify end-to-end purchase, partial-toggle, and profile display.
- **Verification:** Full `hw-quality-gate`, PHPUnit suite, `1440` Dark/Light + `390` Phone visual QA, and docs/`graphify`/vault freshness sync.

### Flagship Grant — `first-hearth` Founding Author Bundle (2026-12-25)
- **Access & Seeding:** Granted automatically (`source_type: 'grant'`, `rarity: 'legendary'`, `price: 0`, `acquisition_badge: 'Founding Author'`) to `early_supporter` accounts across all 8 modular Founding Author slots (`hw_cosmetics_seed_v = 14`), with theme archetype `phoenix` (`--hw-cos-phoenix-*` in `assets/cosmetics/archetypes.css`).
- **Hero Animated Assets (Blender 5.3 Stylized Pipeline):**
  - **Avatar Frame (`assets/cosmetics/frames/first-hearth.webp`, `512×512` RGBA, 28 seamless frames @ 14fps, exact-centered `(0, 0)`, `frame_scale: 1.92`):** Cycles + Freestyle chased 24k antique-gold 3-tier veined Roman Imperial Laurel wreath, 72-bead milgrain inner bezel, triple berry clusters, cohesive bas-relief Phoenix emblem with glowing hearth-ember chest cabochon, beaded rosette clasp & swallowtail banners, orbiting golden hearthlight sheen, pulsing gems, and rising 3D embers.
  - **Profile Backdrop (`assets/cosmetics/backdrops/first-hearth.webp`, `1920×1080` Full HD, 28 seamless frames @ 14fps):** Blender 5.3 NPR `BLENDER_EEVEE` + `ShaderNodeShaderToRGB` + shadow ink cross-hatching + Anisotropic `CompositorNodeKuwahara` oil-brushstroke filter + `Fog Glow` + Freestyle walnut ink. Rendered via `data-cos-backdrop-key="first-hearth"` with `width: 100%; height: auto; object-fit: contain; object-position: center top`, top entablature clearance (`clamp(92px, 7.6vw, 138px)`), and `1140px` desktop stage width so the Winged Phoenix Solar frieze, 20-flute Corinthian columns, Imperial Hearth Brazier altars, 4-layer living S-wave flames, live flickering firelight, and 56 ascending embers sit cleanly above the fold on both `1440` and `1920` viewports without duplicate card-banner rendering.
- **Cosmetics Shop Card System, Foundry Rarity Hallmarks & Dynamic Sizing (2026-12-25):**
  - **Foundry Edition Rarity Hallmarks (`.m2c-rarity`):** Replaced floating frosted-blur glowing-diamond corner pills with engraved Roman-numeral bookplate stamps (`I Common`, `II Uncommon`, `III Rare`, `IV Epic`, `V Legendary`) seated cleanly above each card title with a hairline divider (tokens in `assets/cosmetics/archetypes.css`, zero artwork obstruction).
  - **Dynamic Category Box Proportions (`HearthWriteCosmetics.css` + `HearthWriteCosmeticsRender.php` + `HearthWriteCosmetics.js`):** Grand Bundles (`3-up`, `204px` showcase preview) and Backdrops (`3-up`, `184px` widescreen) are flagship-sized; Site-Wide Themes (`4-up`, `148px`), Modular Containers/Shelves/Spotlights (`4-up`, `138px`), Nameplate Kits & Reader Editions (`4-up`, `106px` editorial strips), and Cursor & Interaction FX (`4-up`, `108px`) use medium/strip geometry; Profile Borders / Avatar Frames (`6-up`, `150px` square jewel-cases with stacked action footer) and Badges (`7-up`, `112px`) stay compact.
  - **Universal Per-Card Colorway Backdrops:** `hw_cosmetics_resolve_style_key()` (PHP) and `resolveStyleKey()` (JS) resolve every card—including all 14 Profile Borders (added `kintsugi`, `phoenix`, `archive`, `cathedral`, `solstice`, `laurel`), Badges, Packs, Modular items, and Site-Wide Themes (`obsidian`, `alabaster`, `midnight`, `botanical`, `crimson`)—to a canonical `.m2c-s--<style>` colorway backdrop covering the card shell, preview stage, and colorway-matched card body.

### Studio 3D Pipeline & Multi-Source Video / Alpha-Video Delivery (2026-12-31)
- **Universal Video & Alpha-Video Renderer (`HearthWriteCosmeticsCatalog.php`):**
  - `hw_cosmetics_resolve_media_sources(string $url, bool $alpha = false)` automatically probes sibling GPU-decoded video assets next to any theme cosmetic `.webp`/`.png` poster (`.webm` + `.mp4` for opaque backdrops; `.mov` HEVC-alpha `hvc1` + `.webm` VP9-alpha `vp9` for transparent avatar frames) with `filemtime()` cache-busting and zero hardcoded slugs.
  - `hw_cosmetics_render_media_tag(string $url, array $opts = [])` emits multi-source `<video data-hw-cos-video="1">` with `poster`, `loop`, `muted`, `playsinline`, `disableRemotePlayback`, or falls back cleanly to `<img>` when no sibling video exists.
  - **Surface Behavior & Performance Hygiene:**
    - Profile Hero (`HearthWriteProfileRender.php` + `HearthWriteProfile.js`): autoplays backdrop & alpha-video frame when visible, dynamically switches video sources from wardrobe `data-*` attributes (`HearthWriteProfileClayExtras.php`), and pauses automatically on `prefers-reduced-motion` (`data-hw-motion="reduced"` / OS media query) and hidden browser tabs (`document.visibilitychange`) for both owners and visitors.
    - Cosmetics Shop (`HearthWriteCosmeticsRender.php`, `HearthWriteCosmeticsRenderCards.php`, `HearthWriteCosmetics.js`): cards rest on crisp static WebP posters (`data-hw-cos-hover-play="1"`, `preload="metadata"`) and play smoothly on hover/focus while pausing off-screen via `IntersectionObserver`.
    - Compact inline avatars (`hw_cosmetics_flair_avatar_html` / `hw_cosmetics_author_flair`): pass `$compact = true` so 32px comment/feed avatars stay lightweight `<img>` elements.
- **Blender 5.3 Cycles OptiX Studio 3D Toolchain (`tools/studio-3d/`):**
  - `tools/studio-3d/build_studio_master.py` generates `/home/tre/hw-work/studio-3d/HearthWrite-Studio-Master.blend` pre-configured for Cycles OptiX GPU (`RTX 2060 SUPER`), `AgX - Medium High Contrast`, OpenImageDenoise, calibrated 16:9 backdrop + 1:1 avatar frame cameras with safe-zone wireframe guides, reusable PBR & volumetric shader library (`HW_PBR_AgedBrass_Chased`, `HW_PBR_ObsidianScale`, `HW_PBR_CarvedBasalt`, `HW_PBR_EmberCore_SSS`, `HW_PBR_VolumetricFire`), 3-point + volumetric mist lighting, and subtle `Fog Glow` compositor.
  - `tools/studio-3d/import_and_stage.py` imports external high-poly `.glb`/`.fbx`/`.obj`/`.vdb` assets (Image-to-3D via Rodin/Tripo3D/Meshy/Hunyuan3D, or Poly Haven/BlenderKit/Fab kitbashing) into the studio rig with optional HDRI and fast look-dev preview rendering.
  - `tools/studio-3d/encode_cosmetic_media.py` encodes rendered PNG sequences via `ffmpeg` into `<slug>.webm` + `<slug>.mp4` + `<slug>.webp` (backdrops) or `<slug>.webm` (`yuva420p` VP9-alpha) + `<slug>.webp` (transparent avatar frames).
