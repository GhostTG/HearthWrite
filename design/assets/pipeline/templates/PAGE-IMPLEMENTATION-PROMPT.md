# Implementation prompt — <R? Page name>   (paste into Cursor cloud agent / Code N Dev; one PR per page)

**Repo/branch:** `develop`, new branch `feat/room-<page>`. Flag: all CSS/JS behind `body.hw-room` (flag-off must be pixel-identical).
**Read first:** `~/hw-design/room/HEARTHWRITE-DESIGN-ARCHITECTURE.md` (outside git on Tre's Linux PC; + Oct 11 principle revision), `ASSET-PIPELINE.md`, `ROLLOUT-CHECKLIST.md` entry R?, and the spec/mockup: `<path>`.
**Atmosphere level:** <none | tint-only | scene> — do NOT add scenery beyond this level.
**Consume only these built assets** (never regenerate or hand-edit them): `theme/assets/room/dist/<files>`; colours only via `var(--hw-*)`. No new hex outside the token files.
**Do:** 1) map mockup regions to existing templates/classes (list from spec §mapping) 2) inline the SVG partials via `hw_room_partial('<name>')` 3) add the page CSS block `body.hw-room.<page>` 4) states: hover/focus/active/disabled/empty/loading/error 5) responsive 360/390/768/1024/1440 6) reduced-motion = static.
**Don't:** add JS animation > 1 compositor-only transform; add raster images; touch flag-off selectors; change PHP data contracts.
**Verify (attach to PR):** screenshots from the Playwright matrix (packs × times per atmosphere level), axe report, contrast-probe output, `./run.sh qa` output if assets changed, flag-off zero-diff screenshot, LCP/CLS numbers.
**Definition of Done:** ROLLOUT-CHECKLIST §5 + the page's own DoD list.
