#!/usr/bin/env bash
# HearthWrite asset pipeline runner.  usage: ./run.sh <target> [args]      (no `make` on this box, so plain bash)
# Targets:  setup | shelf-detail | modal | tokens | kit | blender | mockups | qa | qa-budget | qa-diff | qa-raster | qa-perf <html> | qa-contrast <html> | all | clean | help
# Everything generated lands in ./build/ (gitignored): build/dist (shippable kit), build/html, build/renders, build/out.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; PY="$HERE/py"; BL="$HERE/blender"; B="$HERE/build"
export HW_HTML="${HW_HTML:-$B/html}" HW_DIST="${HW_DIST:-$B/dist}" HW_OUT="${HW_OUT:-$B/out}"
export HW_FONTS="${HW_FONTS:-/workspace/hearthwrite-mockups/src/fonts}"   # Tre/CI: point at theme/assets/fonts
BLENDER="${BLENDER:-/workspace/toolchain/bin/blender-4.5}"                # needs OIDN denoise (4.5 portable)
SMP="${SMP:-160}"                                                          # Blender samples; SMP=24 for look-dev
cmd="${1:-help}"; shift || true
setup(){ mkdir -p "$B"/{html/blender,dist,renders,out}; [ -d "$B/html/fonts" ] || { mkdir -p "$B/html/fonts"; cp "$HW_FONTS"/{Playfair,Playfair-Italic,Cormorant,Cormorant-Italic,EBGaramond,EBGaramond-Italic,Inter,CourierPrime,CourierPrime-Bold}.ttf "$B/html/fonts/"; }; }
tokens(){ setup; (cd "$PY" && python3 hw_tokens.py); }
kit(){ setup; (cd "$PY" && python3 dist_build.py); }                       # tokens css + hw-defs + scene partial + covers -> svgo -> manifest
blender(){ setup
  for p in bookstack; do   # hourglass raster dropped (Tre, Oct 11): the hourglass is pure SVG
    echo "== blender $p (SMP=$SMP)"; (cd "$B/renders" && OUT="$B/renders/$p.png" SMP="$SMP" "$BLENDER" -b -P "$BL/bl_$p.py" >"$p.log" 2>&1) || { tail -5 "$B/renders/$p.log"; exit 1; }
    (cd "$PY" && python3 bl_post.py "$B/renders/$p.png" "$B/html/blender/$p" 640)
  done; }
mockups(){ setup; [ -f "$B/html/blender/bookstack.webp" ] || blender; (cd "$PY" && python3 render_all.py); }
shelf_detail(){ setup; cp -n "$HW_FONTS"/CourierPrime*.ttf "$B/html/fonts/" 2>/dev/null || true; [ -f "$B/html/blender/bookstack.webp" ] || blender; (cd "$PY" && python3 render_shelf.py); }
modal(){ setup; [ -f "$B/html/blender/bookstack.webp" ] || blender; (cd "$PY" && python3 render_modal.py); }
qa_budget(){ (cd "$PY" && python3 qa_assets.py budget "$HW_DIST"); }
qa_diff(){ (cd "$PY" && python3 qa_assets.py diff "$HW_DIST"); }
qa_raster(){ (cd "$PY" && python3 qa_assets.py raster "$B/html/blender"); }
qa_perf(){ (cd "$PY" && python3 qa_assets.py perf "${1:-$B/html/home-v2-desktop-dusk-ember-bl.html}"); }
qa_contrast(){ (cd "$PY" && python3 contrast_probe.py "${1:-$B/html/home-v2-desktop-day-ember-bl.html}" 1440 --quiet); }
qa(){ local rc=0; qa_budget || rc=1; qa_diff || rc=1; qa_raster || rc=1; qa_perf || rc=1
  for t in day dusk night; do qa_contrast "$B/html/home-v2-desktop-$t-ember-bl.html" || rc=1; done
  for p in cinder midnight parchment; do qa_contrast "$B/html/home-v2-hero-dusk-$p-bl.html" || rc=1; done
  [ $rc -eq 0 ] && echo "ALL QA PASS" || { echo "QA FAILED"; return 1; }; }
case "$cmd" in
  shelf-detail) shelf_detail;;
  modal) modal;;
  setup) setup;; tokens) tokens;; kit) kit;; blender) blender;; mockups) mockups;;
  qa-budget) qa_budget;; qa-diff) qa_diff;; qa-raster) qa_raster;; qa-perf) qa_perf "$@";; qa-contrast) qa_contrast "$@";; qa) qa;;
  all) kit; mockups; qa;;
  clean) rm -rf "$B";;
  *) sed -n 2,5p "$0";;
esac
