# assets/pipeline

Generators, QA and runner for HearthWrite Room art. Full explanation: `../../ASSET-PIPELINE.md`.

```
./run.sh all        # kit + mockups + qa  (~80 s; SMP=40 ./run.sh all for a quick Blender)
./run.sh kit        # tokens + hw-defs + scene + covers -> svgo -> build/dist (+ manifest.json)
./run.sh blender    # bookstack only (hourglass is pure SVG) -> build/html/blender/*.webp/.avif
./run.sh qa         # all gates; exit 1 on failure
```
Needs: python3 + Pillow + numpy + playwright, `/usr/bin/google-chrome`, `/workspace/toolchain/bin/{svgo,blender-4.5}` (override with `SVGO=`, `BLENDER=`), fonts in `HW_FONTS` (default `/workspace/hearthwrite-mockups/src/fonts`). No `make` needed.
Only `py/`, `blender/`, `templates/`, `run.sh`, `README.md` are source; `build/` is generated and gitignored.
