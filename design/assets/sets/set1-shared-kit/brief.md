# Asset set brief — Set 1: shared kit   (copy per set; commit next to the set's src)

- **Atmosphere level served:** none | tint-only | scene   (ROLLOUT-CHECKLIST §1a)
- **Pages that consume it:** R? R? …
- **Tier per asset:** T0 CSS-only | T1 SVG procedural | T2 SVG + shared filters | T3 Blender raster (needs Tre approval)
- **Inputs (CSS vars it reads):** `--hw-…` list (must exist in `room-tokens.css`)
- **Slots/props it exposes:** names + viewBox sizes
- **Budgets (from budgets.json):** gzip __ KB / raw __ KB / filter refs __ / elements __
- **Reference:** mockup file + date; Tre sign-off: [ ] yes (date)
- **Exit checklist:** [ ] `./run.sh qa` PASS  [ ] 12 renders (or 5 for non-scene) screenshot-reviewed  [ ] reduced-motion static  [ ] no hex  [ ] manifest.json version bumped  [ ] README row added to `design/assets/README.md`
