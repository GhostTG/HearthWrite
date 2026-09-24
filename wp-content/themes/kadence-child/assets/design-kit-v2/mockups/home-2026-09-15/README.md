# Homepage mockups — 2026-09-15

Geometric CSS mockups (no AI illustration).

## Palette

- **Primary (Ember):** warm ivory + clay ember — current product look (`--hw-fe-*`).
- **Secondary (Cinder):** charcoal void + cream + clay — legacy hearth; site theme pack `cinder` (Settings → Appearance). Dark reinvent comps preview that pack.

Open each `.html` in a browser (file:// or via local server).

| File | Intent |
|------|--------|
| [a-polished-coverflow.html](a-polished-coverflow.html) | **Polish** — same section stack as live React home; quieter first-view, stronger cover geometry, aligned mid-row |
| [b-polished-editorial.html](b-polished-editorial.html) | **Polish** — same inventory; hero becomes a magazine spread (no orbit peeks); denser but calmer below-fold |
| [c-reinvent-reading-desk.html](c-reinvent-reading-desk.html) | **Reinvent** — brand-led hearth stage; one featured object; “tonight’s shelf” spines; genres as seals |
| [d-reinvent-genre-theater.html](d-reinvent-genre-theater.html) | **Reinvent** — genre mosaic is the first composition; featured story as plaque; continue as ticket rail *(Cinder atmosphere)* |

Live reference layout: `frontend/src/sections/home/HomeApp.tsx` (coverflow → streak → continue|prompt → genres|latest → spine → CTA).
