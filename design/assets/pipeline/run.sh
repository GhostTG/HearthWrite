#!/usr/bin/env bash
# HearthWrite asset pipeline runner.  usage: ./run.sh <target> [args]      (no `make` on this box, so plain bash)
# Targets:  setup | shelf-detail | modal | tokens | kit | blender | mockups | qa | qa-budget | qa-diff | qa-raster | qa-perf <html> | qa-contrast <html> | all | clean | help
# Everything generated lands in ./build/ (gitignored): build/dist (shippable kit), build/html, build/renders, build/out.
# Portability (P0-09): tokens, qa-budget and dist (--no-svgo) need only Python 3.10+.
# HW_FONTS and BLENDER are environment-only. Render targets error if HW_FONTS is unset; Blender targets error if BLENDER is unset.
# SVGO is pinned for `kit`. Override with SVGO= when a local binary should win.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; PY="$HERE/py"; BL="$HERE/blender"; B="$HERE/build"
# Python targets run inside py/. A relative HW_DIST is the caller's path (repo root in the P0-10 command).
if [ -n "${HW_DIST:-}" ]; then
  case "$HW_DIST" in
    /*) ;;
    *) HW_DIST="$PWD/$HW_DIST" ;;
  esac
fi
export HW_HTML="${HW_HTML:-$B/html}" HW_DIST="${HW_DIST:-$B/dist}" HW_OUT="${HW_OUT:-$B/out}"
# Last SVGO 3 release. py/svgo.config.mjs uses the SVGO 3 preset-default override API.
SVGO_PIN="3.3.5"
export SVGO="${SVGO:-npx --yes svgo@${SVGO_PIN}}"
SMP="${SMP:-160}"                                                          # Blender samples; SMP=24 for look-dev

hw_py(){
  if command -v python3 >/dev/null 2>&1; then
    command python3 "$@"
  elif command -v py >/dev/null 2>&1; then
    command py -3 "$@"
  else
    echo "error: python3 (or the Windows py launcher) is required." >&2
    exit 1
  fi
}

require_fonts(){
  if [ -z "${HW_FONTS:-}" ]; then
    echo "error: HW_FONTS is not set. Export it to a directory of .ttf files (Playfair, Playfair-Italic, Cormorant, Cormorant-Italic, EBGaramond, EBGaramond-Italic, Inter, CourierPrime, CourierPrime-Bold)." >&2
    exit 1
  fi
  if [ ! -d "$HW_FONTS" ]; then
    echo "error: HW_FONTS is not a directory: $HW_FONTS" >&2
    exit 1
  fi
}

require_blender(){
  if [ -z "${BLENDER:-}" ]; then
    echo "error: BLENDER is not set. Export it to the Blender 4.5 executable (OIDN denoise required). The book stack is the only Blender prop; the hourglass is SVG. Renders stay on Linux CI or with Grok Bot." >&2
    exit 1
  fi
  if [ ! -f "$BLENDER" ] && ! command -v "$BLENDER" >/dev/null 2>&1; then
    echo "error: BLENDER was not found: $BLENDER" >&2
    exit 1
  fi
}

setup(){ mkdir -p "$B"/{html/blender,dist,renders,out}; }
copy_fonts(){
  require_fonts
  if [ ! -d "$B/html/fonts" ]; then
    mkdir -p "$B/html/fonts"
    cp "$HW_FONTS"/{Playfair,Playfair-Italic,Cormorant,Cormorant-Italic,EBGaramond,EBGaramond-Italic,Inter,CourierPrime,CourierPrime-Bold}.ttf "$B/html/fonts/"
  fi
}
tokens(){ setup; (cd "$PY" && hw_py hw_tokens.py); }
kit(){ setup; (cd "$PY" && hw_py dist_build.py); }                       # tokens css + hw-defs + scene partial + covers -> svgo -> manifest
blender(){ setup
  require_blender
  for p in bookstack; do   # hourglass raster dropped (Tre, Oct 11): the hourglass is pure SVG
    echo "== blender $p (SMP=$SMP)"; (cd "$B/renders" && OUT="$B/renders/$p.png" SMP="$SMP" "$BLENDER" -b -P "$BL/bl_$p.py" >"$p.log" 2>&1) || { tail -5 "$B/renders/$p.log"; exit 1; }
    (cd "$PY" && hw_py bl_post.py "$B/renders/$p.png" "$B/html/blender/$p" 640)
  done; }
mockups(){ setup; copy_fonts; [ -f "$B/html/blender/bookstack.webp" ] || blender; (cd "$PY" && hw_py render_all.py); }
shelf_detail(){ setup; copy_fonts; cp -n "$HW_FONTS"/CourierPrime*.ttf "$B/html/fonts/" 2>/dev/null || true; [ -f "$B/html/blender/bookstack.webp" ] || blender; (cd "$PY" && hw_py render_shelf.py); }
modal(){ setup; copy_fonts; [ -f "$B/html/blender/bookstack.webp" ] || blender; (cd "$PY" && hw_py render_modal.py); }
qa_budget(){ (cd "$PY" && hw_py qa_assets.py budget "$HW_DIST"); }
qa_diff(){ (cd "$PY" && hw_py qa_assets.py diff "$HW_DIST"); }
qa_raster(){ (cd "$PY" && hw_py qa_assets.py raster "$B/html/blender"); }
qa_perf(){ (cd "$PY" && hw_py qa_assets.py perf "${1:-$B/html/home-v2-desktop-dusk-ember-bl.html}"); }
qa_contrast(){ (cd "$PY" && hw_py contrast_probe.py "${1:-$B/html/home-v2-desktop-day-ember-bl.html}" 1440 --quiet); }
qa(){ local rc=0; qa_budget || rc=1; qa_diff || rc=1; qa_raster || rc=1; qa_perf || rc=1
  for t in day dusk night; do qa_contrast "$B/html/home-v2-desktop-$t-ember-bl.html" || rc=1; done
  for p in cinder midnight parchment; do qa_contrast "$B/html/home-v2-hero-dusk-$p-bl.html" || rc=1; done
  [ $rc -eq 0 ] && echo "ALL QA PASS" || { echo "QA FAILED"; return 1; }; }
cmd="${1:-help}"; shift || true
case "$cmd" in
  shelf-detail) shelf_detail;;
  modal) modal;;
  setup) setup;; tokens) tokens;; kit) kit;; blender) blender;; mockups) mockups;;
  qa-budget) qa_budget;; qa-diff) qa_diff;; qa-raster) qa_raster;; qa-perf) qa_perf "$@";; qa-contrast) qa_contrast "$@";; qa) qa;;
  all) kit; mockups; qa;;
  clean) rm -rf "$B";;
  *) sed -n '2,8p' "$0";;
esac
