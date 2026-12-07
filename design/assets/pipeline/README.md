# design/assets/pipeline

Generators, QA and runner for HearthWrite Room art. Full explanation: `~/hw-design/room/ASSET-PIPELINE.md` (outside git on Tre's Linux PC).

Moved here from `~/hw-design/room/assets/pipeline/` in P0-09. That copy now lives outside git on Tre's Linux PC.

```
./run.sh tokens     # $HW_DIST/room-tokens.css + manifest.json (default build/dist; Python 3.10+; no fonts, no Blender)
./run.sh qa-budget  # size / filter / hex gate against $HW_DIST (default build/dist)
./run.sh kit        # tokens + hw-defs + scene + covers -> svgo -> build/dist (+ manifest.json)
./run.sh blender    # book stack only (hourglass is pure SVG) -> build/html/blender/*.webp/.avif
./run.sh qa         # all gates; exit 1 on failure
```

Needs:
- Python 3.10+ (`python3`, or the Windows `py -3` launcher). Tokens, `qa-budget` and `dist_build.py --no-svgo` need nothing else.
- `SVGO` for `kit`. `run.sh` pins `npx --yes svgo@3.3.5`. Override with `SVGO=` for a local binary.
- `HW_CHROME` for screenshot QA (default `/usr/bin/google-chrome`).
- `HW_FONTS` for HTML renders (environment-only; the runner errors if a render target needs it and it is unset).
- `BLENDER` for the book-stack prop (environment-only; Blender 4.5 with OIDN). The hourglass is SVG.

`build/` is generated and gitignored. No `make` needed.
