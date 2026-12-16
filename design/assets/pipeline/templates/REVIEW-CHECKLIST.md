# Asset review checklist (reviewer: Grok Bot first pass, Tre for look/feel; copy into the PR)
Look: [ ] reads as the mockup at 100% and at 50% [ ] light direction consistent (key from upper-left window / lamp; fire from below) [ ] no hard "paper border" rims [ ] depth: ≥3 layers (back/mid/front) [ ] nothing busier than the approved mockup (craft, not clutter)
Tokens: [ ] zero literal hex in partial (allow-list only) [ ] recolours correctly in cinder / midnight / parchment [ ] Day/Dusk/Night all pass (non-scene pages: Day/Dark)
Perf: [ ] within budgets.json [ ] ≤ N filter refs, no filter on > 600×600 px area without `will-change` review [ ] no SMIL/CSS animation in static art [ ] offscreen shelf rows use `content-visibility:auto`
A11y: [ ] decorative SVG `aria-hidden="true"`, meaningful art has `<title>` [ ] text ≥ 4.5:1 over the worst rendered background (contrast probe) [ ] reduced-motion static [ ] forced-colors fallback (solid surface, border)
Raster (T3 only): [ ] Tre approved this prop [ ] 1 prop, ≤ 40 KB per page (≤ 40 KB webp / 25 KB avif, ≤ 640 px wide) [ ] page works if the file 404s (SVG fallback)
