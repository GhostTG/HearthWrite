#!/usr/bin/env python3
"""
HearthWrite Wave 3 — Single v4.5 Crisp-Studio Sprite Bible Unification Pass
===========================================================================
Uses ONLY Python stdlib + ImageMagick (`/usr/bin/magick`) — zero external pip deps.

Processes all 8 pixel atlases in `frontend/public/atlas-pixel-atlases/`:
  1. Eradicates baked drop shadows & soft alpha halos on all non-decal sprites
     (`shadowKind != "none"`, non-`dec-*`, non-lighting/mist overlays) via crisp
     binary alpha thresholding (`alpha < 128 -> 0`, `>= 128 -> 255`).
  2. Strips baked opaque ground slabs on:
       - `postApoc/p20-vault-bunker`
       - `postApoc/p22-ruined-skyscraper`
       - `postApoc/p24-crashed-airliner`
       - `interiors/i70-modern-sofa`
       - `dungeon/d101-stone-golem-dormant` (and all 8 directional variants)
  3. Unifies Gen B soft-3D renders (`h20-h68`, `m20-m79`, `s20-s79`, `p20-p73`,
     `i40-i79`, `d23-d59`, `c34-c54` with > 96 unique opaque colors) to crisp
     32-48 color indexed palettes with subtle contrast/unsharp crispness and a
     1px dark tinted silhouette outline derived from each sprite's shadow hue.
  4. Replaces genre-mismatched roads (`23-road-h`..`30-road-x` in `contemporary`,
     `scifi`, `postApoc`), repaints weak tiles (`d06-lava-deep` + lava banks,
     `c29-rock-bridge-h` + `c30-rock-bridge-v`, `c55/c56/c57`, `c61`, `c44*`,
     `c37*`), harmonizes evergreens (`41-pine-tree`, `n03-snow-pine`,
     `n04-cypress-spire`, `n56-pine-stand`, `n57-snow-pine-stand`,
     `n62-cypress-orchard`) with Rev 8 broadleaf trees, and regenerates
     non-symmetric Rev 8 broadleaf groves (`n55`, `n58`, `n59`, `n60`, `n63`).
"""

from __future__ import annotations

import argparse
import concurrent.futures
import json
import math
import random
import re
import shutil
import subprocess
import sys
from collections import deque
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[2]
PUBLIC_DIR = REPO_ROOT / "frontend" / "public" / "atlas-pixel-atlases"

GENRES: tuple[str, ...] = (
    "fantasy",
    "historical",
    "contemporary",
    "scifi",
    "postApoc",
    "dungeon",
    "cavern",
    "interiors",
)

GENB_RANGES: dict[str, tuple[str, int, int]] = {
    "historical": ("h", 20, 68),
    "contemporary": ("m", 20, 79),
    "scifi": ("s", 20, 79),
    "postApoc": ("p", 20, 73),
    "interiors": ("i", 40, 79),
    "dungeon": ("d", 23, 59),
    "cavern": ("c", 34, 54),
}

# Soft overlay keywords that only apply when shadowKind == "none" or true FX overlays
FX_OVERLAY_KEYWORDS: tuple[str, ...] = (
    "mist",
    "fog",
    "glow",
    "ripple",
    "aura",
    "light-beam",
    "lighting",
)


# ---------------------------------------------------------------------------
# ImageMagick & RGBA Buffer Primitives
# ---------------------------------------------------------------------------

def decode_rgba(img_path: Path) -> tuple[int, int, bytes]:
    dims = subprocess.check_output(
        ["magick", "identify", "-format", "%w %h", str(img_path)],
        text=True,
    ).strip().split()
    w, h = int(dims[0]), int(dims[1])
    raw = subprocess.check_output(
        ["magick", str(img_path), "-alpha", "on", "-depth", "8", "RGBA:-"]
    )
    if len(raw) != w * h * 4:
        raise RuntimeError(f"RGBA size mismatch for {img_path}")
    return w, h, raw


def encode_lossless_webp(w: int, h: int, rgba: bytes | bytearray, dst_path: Path) -> None:
    tmp_path = dst_path.with_suffix(".tmp.webp")
    subprocess.run(
        [
            "magick",
            "-size",
            f"{w}x{h}",
            "-depth",
            "8",
            "RGBA:-",
            "-define",
            "webp:lossless=true",
            "-define",
            "webp:exact=true",
            "-define",
            "webp:method=4",
            str(tmp_path),
        ],
        input=rgba,
        check=True,
    )
    tmp_path.replace(dst_path)


def extract_rgba(raw: bytes, sw: int, x: int, y: int, w: int, h: int) -> bytearray:
    out = bytearray(w * h * 4)
    rs = sw * 4
    wb = w * 4
    for row in range(h):
        src_off = (y + row) * rs + x * 4
        out[row * wb : (row + 1) * wb] = raw[src_off : src_off + wb]
    return out


def blit_rgba(canvas: bytearray, cw: int, buf: bytes | bytearray, x: int, y: int, w: int, h: int) -> None:
    rs = cw * 4
    wb = w * 4
    for row in range(h):
        dst_off = (y + row) * rs + x * 4
        canvas[dst_off : dst_off + wb] = buf[row * wb : (row + 1) * wb]


def get_px(buf: bytearray | bytes, w: int, x: int, y: int) -> tuple[int, int, int, int]:
    i = (y * w + x) * 4
    return buf[i], buf[i + 1], buf[i + 2], buf[i + 3]


def set_px(buf: bytearray, w: int, x: int, y: int, rgba: tuple[int, int, int, int]) -> None:
    i = (y * w + x) * 4
    buf[i] = rgba[0]
    buf[i + 1] = rgba[1]
    buf[i + 2] = rgba[2]
    buf[i + 3] = rgba[3]


def audit_rgba(buf: bytes | bytearray) -> tuple[int, int, int]:
    """Returns (visible_pixels, semi_alpha_pixels, unique_opaque_colors)."""
    n_vis = 0
    n_semi = 0
    cols: set[int] = set()
    mv = memoryview(buf)
    for i in range(0, len(buf), 4):
        a = mv[i + 3]
        if a:
            n_vis += 1
            if a < 255:
                n_semi += 1
            else:
                cols.add((mv[i] << 16) | (mv[i + 1] << 8) | mv[i + 2])
    return n_vis, n_semi, len(cols)


def crop_tight(buf: bytearray, w: int, h: int, pad: int = 0) -> tuple[bytearray, int, int]:
    min_x, min_y = w, h
    max_x, max_y = -1, -1
    for y in range(h):
        row_off = y * w * 4
        for x in range(w):
            if buf[row_off + x * 4 + 3] > 0:
                if x < min_x:
                    min_x = x
                if x > max_x:
                    max_x = x
                if y < min_y:
                    min_y = y
                if y > max_y:
                    max_y = y
    if max_x < min_x:
        return buf, w, h
    cw = (max_x - min_x + 1) + pad * 2
    ch = (max_y - min_y + 1) + pad * 2
    out = bytearray(cw * ch * 4)
    src_row_bytes = (max_x - min_x + 1) * 4
    for row in range(max_y - min_y + 1):
        so = ((min_y + row) * w + min_x) * 4
        do = ((row + pad) * cw + pad) * 4
        out[do : do + src_row_bytes] = buf[so : so + src_row_bytes]
    return out, cw, ch


def resize_nearest(buf: bytes | bytearray, w: int, h: int, nw: int, nh: int) -> bytearray:
    out = bytearray(nw * nh * 4)
    for y in range(nh):
        sy = min(h - 1, int(y * h / nh))
        srow = sy * w * 4
        drow = y * nw * 4
        for x in range(nw):
            sx = min(w - 1, int(x * w / nw))
            si = srow + sx * 4
            di = drow + x * 4
            out[di : di + 4] = buf[si : si + 4]
    return out


def alpha_composite_onto(dst: bytearray, dw: int, dh: int, src: bytes | bytearray, sw: int, sh: int, ox: int, oy: int) -> None:
    for y in range(sh):
        dy = oy + y
        if dy < 0 or dy >= dh:
            continue
        for x in range(sw):
            dx = ox + x
            if dx < 0 or dx >= dw:
                continue
            si = (y * sw + x) * 4
            sa = src[si + 3]
            if sa == 0:
                continue
            di = (dy * dw + dx) * 4
            if sa == 255 or dst[di + 3] == 0:
                dst[di : di + 4] = src[si : si + 4]
            else:
                inv = 255 - sa
                dst[di] = (src[si] * sa + dst[di] * inv) // 255
                dst[di + 1] = (src[si + 1] * sa + dst[di + 1] * inv) // 255
                dst[di + 2] = (src[si + 2] * sa + dst[di + 2] * inv) // 255
                dst[di + 3] = min(255, sa + (dst[di + 3] * inv) // 255)


def is_decal_or_overlay(sprite: dict[str, Any]) -> bool:
    slug = str(sprite.get("slug", "")).lower()
    cat = str(sprite.get("category", "")).lower()
    sk = str(sprite.get("shadowKind", ""))
    if sk == "none" or cat == "decals" or slug.startswith("dec-"):
        return True
    if any(kw in slug for kw in FX_OVERLAY_KEYWORDS):
        return True
    return False


def is_gen_b_slug(genre: str, slug: str) -> bool:
    spec = GENB_RANGES.get(genre)
    if spec is None:
        return False
    pref, lo, hi = spec
    m = re.match(rf"^{pref}(\d+)[a-z]?-", slug)
    if not m:
        return False
    num = int(m.group(1))
    return lo <= num <= hi


# ---------------------------------------------------------------------------
# Pass A: Crisp Alpha Thresholding
# ---------------------------------------------------------------------------

def clean_crisp_alpha(buf: bytearray) -> bool:
    changed = False
    for i in range(0, len(buf), 4):
        a = buf[i + 3]
        if 0 < a < 255:
            changed = True
            if a < 128:
                buf[i] = 0
                buf[i + 1] = 0
                buf[i + 2] = 0
                buf[i + 3] = 0
            else:
                buf[i + 3] = 255
    return changed


# ---------------------------------------------------------------------------
# Pass B: Surgical Baked Ground Slab Stripping
# ---------------------------------------------------------------------------

def _peel_orphaned_rim(buf: bytearray, w: int, h: int, removed: list[bool], is_rim_fn) -> None:
    """Removes 1-2px outer border pixels that belonged to a stripped ground slab
    without eating structure borders."""
    for _ in range(2):
        to_clear: list[tuple[int, int]] = []
        for y in range(h):
            for x in range(w):
                idx = y * w + x
                if buf[idx * 4 + 3] == 0:
                    continue
                r, g, b = buf[idx * 4], buf[idx * 4 + 1], buf[idx * 4 + 2]
                if not is_rim_fn(r, g, b):
                    continue
                touch_removed = False
                touch_trans = False
                touch_keep = 0
                for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                    nx, ny = x + dx, y + dy
                    if not (0 <= nx < w and 0 <= ny < h):
                        touch_trans = True
                        continue
                    nidx = ny * w + nx
                    if removed[nidx]:
                        touch_removed = True
                    elif buf[nidx * 4 + 3] == 0:
                        touch_trans = True
                    else:
                        nr, ng, nb = buf[nidx * 4], buf[nidx * 4 + 1], buf[nidx * 4 + 2]
                        if not is_rim_fn(nr, ng, nb):
                            touch_keep += 1
                if touch_removed and (touch_trans or touch_keep == 0):
                    to_clear.append((x, y))
        if not to_clear:
            break
        for x, y in to_clear:
            idx = y * w + x
            buf[idx * 4 : idx * 4 + 4] = b"\x00\x00\x00\x00"
            removed[idx] = True


def _clean_slab_speckles(buf: bytearray, w: int, h: int, removed: list[bool], is_fringe_fn, passes: int = 3) -> None:
    """Sweeps stray pebble/grit/rim specks that were embedded inside or along the edge
    of a stripped ground slab without biting into the main structure."""
    for _ in range(passes):
        to_clear: list[tuple[int, int]] = []
        for y in range(h):
            for x in range(w):
                idx = y * w + x
                if buf[idx * 4 + 3] == 0:
                    continue
                r, g, b = buf[idx * 4], buf[idx * 4 + 1], buf[idx * 4 + 2]
                if not is_fringe_fn(r, g, b, x, y):
                    continue
                rem_n = 0
                empty_n = 0
                for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                    nx, ny = x + dx, y + dy
                    if not (0 <= nx < w and 0 <= ny < h):
                        empty_n += 1
                    else:
                        nidx = ny * w + nx
                        if removed[nidx]:
                            rem_n += 1
                            empty_n += 1
                        elif buf[nidx * 4 + 3] == 0:
                            empty_n += 1
                if rem_n >= 1 and empty_n >= 2:
                    to_clear.append((x, y))
        if not to_clear:
            break
        for x, y in to_clear:
            idx = y * w + x
            buf[idx * 4 : idx * 4 + 4] = b"\x00\x00\x00\x00"
            removed[idx] = True


def _flood_strip_slab(
    buf: bytearray,
    w: int,
    h: int,
    is_slab_fn,
    is_rim_fn,
    y_min: int = 0,
    seed_border_depth: int = 3,
    min_island_size: int = 55,
    extra_fringe_fn=None,
) -> bool:
    """Exterior BFS flood-fill removing opaque ground slabs connected to transparent borders."""
    visited = [False] * (w * h)
    removed = [False] * (w * h)
    q: deque[tuple[int, int]] = deque()

    # Distance from transparency/canvas edge (up to seed_border_depth)
    ext = [False] * (w * h)
    for y in range(h):
        for x in range(w):
            if buf[(y * w + x) * 4 + 3] == 0:
                ext[y * w + x] = True
            elif x == 0 or y == 0 or x == w - 1 or y == h - 1:
                ext[y * w + x] = True

    near_ext = list(ext)
    for _ in range(seed_border_depth):
        nxt = list(near_ext)
        for y in range(h):
            for x in range(w):
                idx = y * w + x
                if near_ext[idx]:
                    continue
                for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                    nx, ny = x + dx, y + dy
                    if 0 <= nx < w and 0 <= ny < h and near_ext[ny * w + nx]:
                        nxt[idx] = True
                        break
        near_ext = nxt

    for y in range(y_min, h):
        for x in range(w):
            idx = y * w + x
            if buf[idx * 4 + 3] == 0 or not near_ext[idx]:
                continue
            r, g, b = buf[idx * 4], buf[idx * 4 + 1], buf[idx * 4 + 2]
            if is_slab_fn(r, g, b, x, y):
                visited[idx] = True
                q.append((x, y))

    count = 0
    while q:
        x, y = q.popleft()
        idx = y * w + x
        buf[idx * 4 : idx * 4 + 4] = b"\x00\x00\x00\x00"
        removed[idx] = True
        count += 1
        for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
            nx, ny = x + dx, y + dy
            if 0 <= nx < w and y_min <= ny < h:
                nidx = ny * w + nx
                if visited[nidx] or buf[nidx * 4 + 3] == 0:
                    continue
                r, g, b = buf[nidx * 4], buf[nidx * 4 + 1], buf[nidx * 4 + 2]
                if is_slab_fn(r, g, b, nx, ny):
                    visited[nidx] = True
                    q.append((nx, ny))

    if count > 0:
        _peel_orphaned_rim(buf, w, h, removed, is_rim_fn)
        if extra_fringe_fn is not None:
            _clean_slab_speckles(buf, w, h, removed, extra_fringe_fn, passes=4)
        remove_tiny_islands(buf, w, h, min_size=min_island_size)
    return count > 0


def strip_ground_slab(genre: str, slug: str, buf: bytearray, w: int, h: int) -> tuple[bytearray, int, int, bool]:
    """Surgically strips baked opaque ground slabs on the 5 targeted slab sprites."""
    if genre == "postApoc" and slug == "p20-vault-bunker":
        def is_tan_sand(r: int, g: int, b: int, x: int, y: int) -> bool:
            # Strip ONLY the sandy dirt wings/ears on the outer left/right flanks and bottom corners,
            # preserving the solid concrete entrance porch & yellow caution ramp in x=[18..84]!
            in_outer_flank = (x <= 10 or x >= w - 11) and y >= 18
            in_bot_ear = (y >= 88 and (x <= 20 or x >= w - 21))
            if not (in_outer_flank or in_bot_ear):
                return False
            return (r - b) >= 16 and r >= 105 and g >= 88 and b >= 62
        def is_rim(r: int, g: int, b: int) -> bool:
            return max(r, g, b) <= 95 and (r - b) <= 42
        def is_fringe(r: int, g: int, b: int, x: int, y: int) -> bool:
            return (x <= 12 or x >= w - 13 or (y >= 88 and (x <= 22 or x >= w - 23))) and (r - b) >= 12
        changed = _flood_strip_slab(
            buf, w, h, is_tan_sand, is_rim, y_min=16, seed_border_depth=4, min_island_size=55, extra_fringe_fn=is_fringe
        )
        if changed:
            buf, w, h = crop_tight(buf, w, h, pad=1)
        return buf, w, h, changed

    if genre == "postApoc" and slug == "p22-ruined-skyscraper":
        def is_tan_sand(r: int, g: int, b: int, x: int, y: int) -> bool:
            # Sandy tan slab & embedded brown grit pebbles around the lower skyscraper
            warm_sand = (r >= 112 and g >= 92 and b >= 64 and 18 <= (r - b) <= 88 and 4 <= (r - g) <= 42)
            pale_sand = (r >= 170 and g >= 152 and b >= 126 and 16 <= (r - b) <= 72 and (r - g) <= 32)
            return warm_sand or pale_sand
        def is_rim(r: int, g: int, b: int) -> bool:
            return max(r, g, b) <= 102 and (r - b) <= 46
        def is_fringe(r: int, g: int, b: int, x: int, y: int) -> bool:
            return y >= 56 and (r >= b + 12 or max(r, g, b) <= 95)
        changed = _flood_strip_slab(
            buf, w, h, is_tan_sand, is_rim, y_min=56, seed_border_depth=4, min_island_size=65, extra_fringe_fn=is_fringe
        )
        if changed:
            buf, w, h = crop_tight(buf, w, h, pad=1)
        return buf, w, h, changed

    if genre == "postApoc" and slug == "p24-crashed-airliner":
        def is_tan_sand(r: int, g: int, b: int, x: int, y: int) -> bool:
            # Flat rectangular tan ground slab (fuselage is white/silver r-b<15, tail is red r-g>70)
            warm_sand = (r >= 110 and g >= 88 and b >= 60 and 20 <= (r - b) <= 90 and 5 <= (r - g) <= 44)
            pale_sand = (r >= 168 and g >= 148 and b >= 118 and 18 <= (r - b) <= 74 and 4 <= (r - g) <= 34)
            return warm_sand or pale_sand
        def is_rim(r: int, g: int, b: int) -> bool:
            return max(r, g, b) <= 96 and (r - b) <= 46
        def is_fringe(r: int, g: int, b: int, x: int, y: int) -> bool:
            return (r - b) >= 16 and (r - g) <= 50
        changed = _flood_strip_slab(
            buf, w, h, is_tan_sand, is_rim, y_min=0, seed_border_depth=4, min_island_size=65, extra_fringe_fn=is_fringe
        )
        if changed:
            buf, w, h = crop_tight(buf, w, h, pad=1)
        return buf, w, h, changed

    if genre == "interiors" and slug == "i70-modern-sofa":
        def is_cream_slab(r: int, g: int, b: int, x: int, y: int) -> bool:
            # Cream/beige rectangular rug slab & warm tan/reddish rug border (sofa is cool grey b>=r, table is sky blue b>r)
            cream = (r >= 178 and g >= 160 and b >= 128 and 16 <= (r - b) <= 74 and (r - g) <= 34)
            rug_border = (y >= 44 or x >= 88 or x <= 8) and (r >= 118 and (r - b) >= 24)
            return cream or rug_border
        def is_rim(r: int, g: int, b: int) -> bool:
            return (r <= 88 and g <= 58 and b <= 78) or (r >= 130 and (r - g) >= 35 and (r - b) >= 25)
        def is_fringe(r: int, g: int, b: int, x: int, y: int) -> bool:
            return (y >= 42 or x >= 86) and ((r - b) >= 16 or (r <= 90 and g <= 55))
        changed = _flood_strip_slab(
            buf, w, h, is_cream_slab, is_rim, y_min=16, seed_border_depth=4, min_island_size=60, extra_fringe_fn=is_fringe
        )
        if changed:
            buf, w, h = crop_tight(buf, w, h, pad=1)
        return buf, w, h, changed

    if genre == "dungeon" and slug.startswith("d101-stone-golem-dormant"):
        # The octagonal pedestal sits cleanly below the golem's arms/shoulders (y >= ~62% of sprite height,
        # or protruding outer corners in y >= ~50% outside the central body column).
        y_cut = int(h * 0.64) if (slug == "d101-stone-golem-dormant" or slug.endswith("-n")) else int(h * 0.56)
        def is_pedestal_slab(r: int, g: int, b: int, x: int, y: int) -> bool:
            if r >= 235 and b < 110:
                return False
            # Protect the central golem body column above y_cut + 8
            if y < y_cut and (w * 0.24 <= x <= w * 0.76):
                return False
            pale_beige = (r >= 132 and g >= 132 and b >= 100 and (g - b) >= 10 and abs(r - g) <= 24)
            moss_sage = (g >= 68 and (g - b) >= 6 and (g - r) >= -6 and r < 158 and b < 132)
            return pale_beige or moss_sage
        def is_rim(r: int, g: int, b: int) -> bool:
            return r <= 60 and g <= 64 and b <= 64
        def is_fringe(r: int, g: int, b: int, x: int, y: int) -> bool:
            return y >= y_cut - 2 and ((g - b) >= 6 or max(r, g, b) <= 62)
        changed = _flood_strip_slab(
            buf, w, h, is_pedestal_slab, is_rim, y_min=int(h * 0.48), seed_border_depth=4, min_island_size=60, extra_fringe_fn=is_fringe
        )
        if changed:
            buf, w, h = crop_tight(buf, w, h, pad=1)
            buf, w, h = add_tinted_1px_outline(buf, w, h, force_outline_rgb=(20, 18, 26))
        return buf, w, h, changed

    return buf, w, h, False


def remove_tiny_islands(buf: bytearray, w: int, h: int, min_size: int = 12) -> bytearray:
    seen = [False] * (w * h)
    for y in range(h):
        for x in range(w):
            idx = y * w + x
            if seen[idx] or buf[idx * 4 + 3] == 0:
                continue
            comp: list[int] = []
            q: deque[tuple[int, int]] = deque([(x, y)])
            seen[idx] = True
            while q:
                cx, cy = q.popleft()
                cidx = cy * w + cx
                comp.append(cidx)
                for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                    nx, ny = cx + dx, cy + dy
                    if 0 <= nx < w and 0 <= ny < h:
                        nidx = ny * w + nx
                        if not seen[nidx] and buf[nidx * 4 + 3] > 0:
                            seen[nidx] = True
                            q.append((nx, ny))
            if len(comp) < min_size:
                for cidx in comp:
                    buf[cidx * 4 : cidx * 4 + 4] = b"\x00\x00\x00\x00"
    return buf


# ---------------------------------------------------------------------------
# Pass C: Gen B Palette Quantization (32-48 colors) + 1px Tinted Outline
# ---------------------------------------------------------------------------

def derive_shadow_outline_rgb(buf: bytes | bytearray, w: int, h: int) -> tuple[int, int, int]:
    """Derives a rich, non-muddy dark 1px silhouette outline color from the sprite's
    own darkest shadow hue (5th-28th luminance percentile)."""
    samples: list[tuple[float, int, int, int]] = []
    for i in range(0, len(buf), 4):
        if buf[i + 3] == 255:
            r, g, b = buf[i], buf[i + 1], buf[i + 2]
            lum = 0.299 * r + 0.587 * g + 0.114 * b
            if lum > 12.0:
                samples.append((lum, r, g, b))
    if not samples:
        return (22, 20, 26)
    samples.sort(key=lambda t: t[0])
    lo = int(len(samples) * 0.05)
    hi = max(lo + 1, int(len(samples) * 0.30))
    wr = wg = wb = wt = 0.0
    for lum, r, g, b in samples[lo:hi]:
        chroma = max(r, g, b) - min(r, g, b)
        weight = 1.0 + chroma / 28.0
        wr += r * weight
        wg += g * weight
        wb += b * weight
        wt += weight
    ar = wr / wt
    ag = wg / wt
    ab = wb / wt
    alum = max(1.0, 0.299 * ar + 0.587 * ag + 0.114 * ab)
    # Boost hue saturation slightly before darkening so outline isn't muddy grey
    mean_c = (ar + ag + ab) / 3.0
    sr = max(0.0, mean_c + (ar - mean_c) * 1.35)
    sg = max(0.0, mean_c + (ag - mean_c) * 1.35)
    sb = max(0.0, mean_c + (ab - mean_c) * 1.35)
    slum = max(1.0, 0.299 * sr + 0.587 * sg + 0.114 * sb)
    scale = 26.0 / slum
    or_ = max(12, min(42, int(round(sr * scale))))
    og_ = max(12, min(42, int(round(sg * scale))))
    ob_ = max(12, min(44, int(round(sb * scale))))
    return (or_, og_, ob_)


def add_tinted_1px_outline(
    buf: bytearray,
    w: int,
    h: int,
    force_outline_rgb: tuple[int, int, int] | None = None,
) -> tuple[bytearray, int, int]:
    """Ensures every opaque silhouette edge has a consistent 1px dark tinted outline.
    Avoids doubling already-dark 1px outlines while stroking light/medium edges cleanly."""
    outline_rgb = force_outline_rgb if force_outline_rgb is not None else derive_shadow_outline_rgb(buf, w, h)
    # Expand canvas by 1px on any side where opaque pixels touch the boundary
    pad_l = 1 if any(buf[(y * w + 0) * 4 + 3] > 0 for y in range(h)) else 0
    pad_r = 1 if any(buf[(y * w + (w - 1)) * 4 + 3] > 0 for y in range(h)) else 0
    pad_t = 1 if any(buf[(0 * w + x) * 4 + 3] > 0 for x in range(w)) else 0
    pad_b = 1 if any(buf[((h - 1) * w + x) * 4 + 3] > 0 for x in range(w)) else 0

    nw = w + pad_l + pad_r
    nh = h + pad_t + pad_b
    if nw != w or nh != h:
        expanded = bytearray(nw * nh * 4)
        blit_rgba(expanded, nw, buf, pad_l, pad_t, w, h)
        buf = expanded
        w, h = nw, nh

    out = bytearray(buf)
    or_, og_, ob_ = outline_rgb
    for y in range(h):
        for x in range(w):
            idx = (y * w + x) * 4
            if buf[idx + 3] > 0:
                # Re-tint harsh muddy-grey dark exterior pixels to our shadow hue
                r, g, b = buf[idx], buf[idx + 1], buf[idx + 2]
                lum = 0.299 * r + 0.587 * g + 0.114 * b
                if lum < 46.0 and (max(r, g, b) - min(r, g, b)) < 10:
                    touches_trans = False
                    for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                        nx, ny = x + dx, y + dy
                        if not (0 <= nx < w and 0 <= ny < h) or buf[(ny * w + nx) * 4 + 3] == 0:
                            touches_trans = True
                            break
                    if touches_trans:
                        out[idx] = or_
                        out[idx + 1] = og_
                        out[idx + 2] = ob_
                continue

            # Transparent pixel: check 4-neighbors
            has_opaque = False
            needs_stroke = False
            for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                nx, ny = x + dx, y + dy
                if 0 <= nx < w and 0 <= ny < h:
                    nidx = (ny * w + nx) * 4
                    if buf[nidx + 3] > 0:
                        has_opaque = True
                        nr, ng, nb = buf[nidx], buf[nidx + 1], buf[nidx + 2]
                        nlum = 0.299 * nr + 0.587 * ng + 0.114 * nb
                        if nlum > 48.0:
                            needs_stroke = True
            if has_opaque and needs_stroke:
                out[idx] = or_
                out[idx + 1] = og_
                out[idx + 2] = ob_
                out[idx + 3] = 255
    return out, w, h


def quantize_gen_b_sprite(buf: bytearray, w: int, h: int) -> tuple[bytearray, int, int]:
    """Quantizes a soft-3D Gen B sprite to a crisp 32-44 color indexed palette via
    ImageMagick without transparent-black edge bleeding, then adds a 1px dark tinted outline."""
    # Compute mean opaque RGB to pad transparent pixels during RGB filtering
    sr = sg = sb = cnt = 0
    for i in range(0, len(buf), 4):
        if buf[i + 3] == 255:
            sr += buf[i]
            sg += buf[i + 1]
            sb += buf[i + 2]
            cnt += 1
    if cnt == 0:
        return buf, w, h
    mr, mg, mb = sr // cnt, sg // cnt, sb // cnt

    rgb_in = bytearray(w * h * 3)
    for p in range(w * h):
        si = p * 4
        di = p * 3
        if buf[si + 3] == 255:
            rgb_in[di] = buf[si]
            rgb_in[di + 1] = buf[si + 1]
            rgb_in[di + 2] = buf[si + 2]
        else:
            rgb_in[di] = mr
            rgb_in[di + 1] = mg
            rgb_in[di + 2] = mb

    max_dim = max(w, h)
    # Reserve 1 palette slot for the 1px dark outline so total unique colors stays <= 45
    n_colors = 42 if max_dim >= 88 else (36 if max_dim >= 52 else 30)

    rgb_out = subprocess.check_output(
        [
            "magick",
            "-size",
            f"{w}x{h}",
            "-depth",
            "8",
            "RGB:-",
            "-modulate",
            "100,108,100",
            "-sigmoidal-contrast",
            "2.8x50%",
            "-unsharp",
            "0x0.75+0.55+0.02",
            "-dither",
            "None",
            "-colors",
            str(n_colors),
            "-depth",
            "8",
            "RGB:-",
        ],
        input=bytes(rgb_in),
    )

    quantized = bytearray(w * h * 4)
    for p in range(w * h):
        si = p * 4
        if buf[si + 3] == 255:
            ri = p * 3
            quantized[si] = rgb_out[ri]
            quantized[si + 1] = rgb_out[ri + 1]
            quantized[si + 2] = rgb_out[ri + 2]
            quantized[si + 3] = 255

    return add_tinted_1px_outline(quantized, w, h)


# ---------------------------------------------------------------------------
# Pass D1: Genre-Authentic Pixel Roads (contemporary, scifi, postApoc)
# ---------------------------------------------------------------------------

def _hash2(x: int, y: int, seed: int = 0) -> int:
    h = (x * 374761393 + y * 668265263 + seed * 1442695041) & 0xFFFFFFFF
    h = ((h ^ (h >> 13)) * 1274126177) & 0xFFFFFFFF
    return (h ^ (h >> 16)) & 0xFFFFFFFF


# Exact cardinal connections for each road slug (matching existing 64x64 footprint x=9..54, y=7..54)
ROAD_SLUGS: dict[str, tuple[bool, bool, bool, bool]] = {
    # slug: (has_n, has_e, has_s, has_w)
    "23-road-h": (False, True, False, True),
    "24-road-v": (True, False, True, False),
    "25-road-ne": (True, True, False, False),
    "26-road-nw": (True, False, False, True),
    "27-road-se": (False, True, True, False),
    "28-road-sw": (False, False, True, True),
    "29-road-t": (False, True, True, True),
    "30-road-x": (True, True, True, True),
}


def render_genre_road_tile(genre: str, slug: str) -> bytearray:
    """Renders a crisp 64x64 genre-authentic pixel road tile matching the exact
    canonical footprint (horizontal y=7..54, vertical x=9..54)."""
    has_n, has_e, has_s, has_w = ROAD_SLUGS[slug]
    w = h = 64
    buf = bytearray(w * h * 4)

    # Exact road mask matching canonical tiles
    x_min, x_max = 9, 54
    y_min, y_max = 7, 54

    def in_road(x: int, y: int) -> bool:
        # Center junction box always inside
        if x_min <= x <= x_max and y_min <= y <= y_max:
            return True
        if has_n and x_min <= x <= x_max and y < y_min:
            return True
        if has_s and x_min <= x <= x_max and y > y_max:
            return True
        if has_w and y_min <= y <= y_max and x < x_min:
            return True
        if has_e and y_min <= y <= y_max and x > x_max:
            return True
        return False

    # Compute exact distance from outside edge for crisp curbs & sidewalks
    dist = [[99] * w for _ in range(h)]
    q: deque[tuple[int, int]] = deque()
    for y in range(h):
        for x in range(w):
            if not in_road(x, y):
                dist[y][x] = 0
                q.append((x, y))
    while q:
        cx, cy = q.popleft()
        nd = dist[cy][cx] + 1
        if nd > 8:
            continue
        for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
            nx, ny = cx + dx, cy + dy
            if 0 <= nx < w and 0 <= ny < h and dist[ny][nx] > nd:
                dist[ny][nx] = nd
                q.append((nx, ny))

    is_straight_h = has_e and has_w and not has_n and not has_s
    is_straight_v = has_n and has_s and not has_e and not has_w
    arm_count = sum((has_n, has_e, has_s, has_w))

    if genre == "contemporary":
        ink = (26, 30, 38, 255)
        curb_hi = (170, 178, 188, 255)
        curb_mid = (138, 145, 156, 255)
        curb_alt = (124, 131, 142, 255)
        curb_seam = (82, 88, 98, 255)
        asph_base = (52, 57, 66, 255)
        asph_alt = (60, 66, 76, 255)
        asph_dark = (43, 48, 56, 255)
        asph_speck = (72, 78, 90, 255)
        lane_y = (232, 192, 74, 255)
        lane_yd = (190, 148, 46, 255)
        cross_w = (214, 220, 228, 255)
        cross_wd = (176, 184, 194, 255)

        for y in range(h):
            for x in range(w):
                if not in_road(x, y):
                    continue
                d = dist[y][x]
                hv = _hash2(x, y, 101)
                if d == 1:
                    col = ink
                elif d in (2, 3, 4):
                    # Crisp poured-concrete sidewalk curb with expansion joints every 8px
                    joint = ((x % 8 == 0) and (y < y_min + 5 or y > y_max - 5)) or ((y % 8 == 0) and (x < x_min + 5 or x > x_max - 5))
                    if joint:
                        col = curb_seam
                    elif d == 2:
                        col = curb_hi
                    elif (hv & 7) == 0:
                        col = curb_alt
                    else:
                        col = curb_mid
                elif d == 5:
                    col = (34, 38, 46, 255)  # gutter shadow line
                else:
                    # Crisp dark pixel asphalt with subtle aggregate & tire wear tracks
                    m = hv & 15
                    if m < 4:
                        col = asph_alt
                    elif m == 12:
                        col = asph_dark
                    elif m == 15 and ((x + y) & 1) == 0:
                        col = asph_speck
                    else:
                        col = asph_base
                    if is_straight_h and y in (20, 21, 41, 42):
                        col = asph_dark if (hv & 3) else asph_base
                    elif is_straight_v and x in (22, 23, 40, 41):
                        col = asph_dark if (hv & 3) else asph_base
                set_px(buf, w, x, y, col)

        # Crisp dashed centerline markings & crosswalk zebra stripes
        cx, cy = 31, 30
        if is_straight_h:
            for seg_x in (4, 24, 44):
                for dx in range(12):
                    set_px(buf, w, seg_x + dx, cy, lane_y)
                    set_px(buf, w, seg_x + dx, cy + 1, lane_yd)
        elif is_straight_v:
            for seg_y in (4, 24, 44):
                for dy in range(12):
                    set_px(buf, w, cx, seg_y + dy, lane_y)
                    set_px(buf, w, cx + 1, seg_y + dy, lane_yd)
        elif arm_count == 2:
            # Corner dashed centerline curving cleanly into both arms
            if has_n:
                for dy in range(4, 16):
                    set_px(buf, w, cx, dy, lane_y)
                    set_px(buf, w, cx + 1, dy, lane_yd)
            if has_s:
                for dy in range(44, 58):
                    set_px(buf, w, cx, dy, lane_y)
                    set_px(buf, w, cx + 1, dy, lane_yd)
            if has_w:
                for dx in range(4, 18):
                    set_px(buf, w, dx, cy, lane_y)
                    set_px(buf, w, dx, cy + 1, lane_yd)
            if has_e:
                for dx in range(44, 58):
                    set_px(buf, w, dx, cy, lane_y)
                    set_px(buf, w, dx, cy + 1, lane_yd)
            # Center corner marker dot
            for dy in range(2):
                for dx in range(2):
                    set_px(buf, w, cx + dx, cy + dy, lane_y)
        else:
            # 3-way T / 4-way X: crisp pedestrian zebra crosswalk bars on each approach
            if has_n:
                for bx in range(17, 46, 6):
                    for dy in range(6):
                        set_px(buf, w, bx, 2 + dy, cross_w)
                        set_px(buf, w, bx + 1, 2 + dy, cross_w)
                        set_px(buf, w, bx + 2, 2 + dy, cross_wd)
            if has_s:
                for bx in range(17, 46, 6):
                    for dy in range(6):
                        set_px(buf, w, bx, 56 + dy, cross_w)
                        set_px(buf, w, bx + 1, 56 + dy, cross_w)
                        set_px(buf, w, bx + 2, 56 + dy, cross_wd)
            if has_w:
                for by in range(15, 46, 6):
                    for dx in range(6):
                        set_px(buf, w, 2 + dx, by, cross_w)
                        set_px(buf, w, 2 + dx, by + 1, cross_w)
                        set_px(buf, w, 2 + dx, by + 2, cross_wd)
            if has_e:
                for by in range(15, 46, 6):
                    for dx in range(6):
                        set_px(buf, w, 56 + dx, by, cross_w)
                        set_px(buf, w, 56 + dx, by + 1, cross_w)
                        set_px(buf, w, 56 + dx, by + 2, cross_wd)
            # Subtle center intersection diamond
            for dy in (-1, 0, 1):
                for dx in (-1, 0, 1):
                    if abs(dx) + abs(dy) <= 1:
                        set_px(buf, w, cx + dx, cy + dy, (86, 94, 106, 255))

    elif genre == "scifi":
        ink = (18, 26, 36, 255)
        trim_hi = (106, 130, 152, 255)
        trim_mid = (76, 96, 116, 255)
        cyan_hi = (108, 232, 246, 255)
        cyan_mid = (46, 174, 198, 255)
        cyan_dim = (28, 108, 130, 255)
        deck_base = (58, 73, 90, 255)
        deck_alt = (66, 84, 102, 255)
        deck_hi = (88, 110, 132, 255)
        deck_seam = (34, 45, 58, 255)
        rivet = (124, 152, 176, 255)

        for y in range(h):
            for x in range(w):
                if not in_road(x, y):
                    continue
                d = dist[y][x]
                if d == 1:
                    col = ink
                elif d == 2:
                    col = trim_hi if ((x + y) % 8 != 0) else deck_seam
                elif d == 3:
                    col = trim_mid
                elif d == 4:
                    # Subtle luminous cyan edge guide trim with segmented pulse ticks
                    col = cyan_hi if ((x // 4 + y // 4) % 4 == 0) else cyan_mid
                elif d == 5:
                    col = cyan_dim if ((x // 4 + y // 4) % 4 == 0) else deck_seam
                else:
                    # Cool slate alloy modular deck panels (16x16 grid)
                    px_m = x % 16
                    py_m = y % 16
                    tile_h = _hash2(x // 16, y // 16, 207) & 3
                    if px_m == 0 or py_m == 0:
                        col = deck_seam
                    elif px_m == 1 or py_m == 1:
                        col = deck_hi
                    elif (px_m in (3, 13) and py_m in (3, 13)):
                        col = rivet
                    else:
                        col = deck_alt if tile_h == 0 else deck_base
                set_px(buf, w, x, y, col)

        cx, cy = 31, 30
        if is_straight_h:
            for seg_x in (6, 26, 46):
                for dx in range(10):
                    set_px(buf, w, seg_x + dx, cy, cyan_mid)
                    set_px(buf, w, seg_x + dx, cy + 1, cyan_hi if 2 <= dx <= 7 else cyan_dim)
        elif is_straight_v:
            for seg_y in (6, 26, 46):
                for dy in range(10):
                    set_px(buf, w, cx, seg_y + dy, cyan_mid)
                    set_px(buf, w, cx + 1, seg_y + dy, cyan_hi if 2 <= dy <= 7 else cyan_dim)
        elif arm_count >= 3:
            # Central alloy intersection hub with glowing cyan core pad
            for dy in range(-4, 6):
                for dx in range(-4, 6):
                    ad = max(abs(dx), abs(dy))
                    if ad == 5:
                        set_px(buf, w, cx + dx, cy + dy, deck_seam)
                    elif ad == 4:
                        set_px(buf, w, cx + dx, cy + dy, trim_hi)
                    elif ad <= 1:
                        set_px(buf, w, cx + dx, cy + dy, cyan_hi)
                    elif ad == 2:
                        set_px(buf, w, cx + dx, cy + dy, cyan_mid)
                    else:
                        set_px(buf, w, cx + dx, cy + dy, deck_base)

    else:  # postApoc — cracked weathered tarmac + subtle grit & cracks
        ink = (34, 30, 26, 255)
        curb_dust = (128, 114, 92, 255)
        curb_mid = (104, 94, 78, 255)
        curb_dark = (74, 66, 56, 255)
        tar_base = (74, 70, 64, 255)
        tar_alt = (86, 80, 72, 255)
        tar_dark = (58, 55, 50, 255)
        grit = (146, 130, 102, 255)
        crack = (36, 33, 29, 255)
        scrub = (84, 96, 52, 255)
        faded_lane = (162, 148, 116, 255)

        for y in range(h):
            for x in range(w):
                if not in_road(x, y):
                    continue
                d = dist[y][x]
                hv = _hash2(x, y, 313)
                if d == 1:
                    col = ink
                elif d in (2, 3, 4):
                    if (hv & 7) == 0:
                        col = curb_dark
                    elif (hv & 15) == 1 and d == 2:
                        col = scrub
                    elif (hv & 3) == 0:
                        col = curb_dust
                    else:
                        col = curb_mid
                elif d == 5:
                    col = curb_dust if (hv & 3) == 0 else tar_dark
                else:
                    m = hv & 15
                    if m < 5:
                        col = tar_alt
                    elif m in (11, 12):
                        col = tar_dark
                    elif m == 15:
                        col = grit
                    else:
                        col = tar_base
                set_px(buf, w, x, y, col)

        # Jagged weathered cracks across tarmac
        rng = random.Random(hash(slug) & 0xFFFF)
        for _ in range(5):
            px = rng.randint(14, 50)
            py = rng.randint(14, 50)
            for _step in range(rng.randint(8, 18)):
                if 0 <= px < w and 0 <= py < h and dist[py][px] >= 5:
                    set_px(buf, w, px, py, crack)
                    if py + 1 < h and dist[py + 1][px] >= 6 and rng.random() < 0.35:
                        set_px(buf, w, px, py + 1, tar_alt)
                px += rng.choice((-1, 0, 1, 1))
                py += rng.choice((-1, 0, 1))

        # Faded broken road dashes
        cx, cy = 31, 30
        if is_straight_h:
            for seg_x in (6, 26, 46):
                for dx in range(9):
                    if _hash2(seg_x + dx, cy, 409) & 3:
                        set_px(buf, w, seg_x + dx, cy, faded_lane)
                        set_px(buf, w, seg_x + dx, cy + 1, curb_mid)
        elif is_straight_v:
            for seg_y in (6, 26, 46):
                for dy in range(9):
                    if _hash2(cx, seg_y + dy, 409) & 3:
                        set_px(buf, w, cx, seg_y + dy, faded_lane)
                        set_px(buf, w, cx + 1, seg_y + dy, curb_mid)

    return buf


# ---------------------------------------------------------------------------
# Pass D2: Weak Tile Repaints (Lava, Rock Bridges, Crystals, Biolum Tree, Shrooms)
# ---------------------------------------------------------------------------

def render_lava_deep_tile() -> bytearray:
    """Renders a seamlessly periodic 64x64 volcanic lava tile: dark cooling basalt
    crust plates separated by glowing ember-orange & molten-gold fissures."""
    w = h = 64
    buf = bytearray(w * h * 4)

    # Periodic cellular basalt plate centers on 64x64 torus
    rng = random.Random(7701)
    pts: list[tuple[float, float]] = []
    for gy in range(4):
        for gx in range(4):
            pts.append((gx * 16.0 + rng.uniform(3.0, 13.0), gy * 16.0 + rng.uniform(3.0, 13.0)))

    basalt_dark = (26, 21, 24, 255)
    basalt_mid = (38, 31, 35, 255)
    basalt_hi = (54, 44, 48, 255)
    crust_hot = (86, 30, 20, 255)
    ember_deep = (146, 36, 14, 255)
    ember_mid = (206, 68, 16, 255)
    ember_bright = (242, 124, 22, 255)
    molten_gold = (255, 190, 48, 255)
    molten_core = (255, 238, 122, 255)

    for y in range(h):
        for x in range(w):
            # Subtle periodic domain warp so fissure lines feel organically fractured
            wx = x + 1.8 * math.sin(y * math.tau / 32.0 + 0.5) + 0.9 * math.cos(x * math.tau / 16.0)
            wy = y + 1.8 * math.cos(x * math.tau / 32.0 - 0.3) + 0.9 * math.sin(y * math.tau / 16.0)
            d1 = 1e9
            d2 = 1e9
            best_i = 0
            best_dx = 0.0
            best_dy = 0.0
            for i, (px, py) in enumerate(pts):
                dx = wx - px
                dy = wy - py
                if dx > 32.0:
                    dx -= 64.0
                elif dx < -32.0:
                    dx += 64.0
                if dy > 32.0:
                    dy -= 64.0
                elif dy < -32.0:
                    dy += 64.0
                dist = math.hypot(dx, dy)
                if dist < d1:
                    d2 = d1
                    d1 = dist
                    best_i = i
                    best_dx = dx
                    best_dy = dy
                elif dist < d2:
                    d2 = dist
            edge = d2 - d1  # 0 right along plate fissure crack!
            hv = _hash2(x, y, 519) & 7
            if edge < 0.72:
                # Molten hotspot junctions where cracks intersect
                col = molten_core if (d1 > 8.6 and hv < 5) else molten_gold
            elif edge < 1.55:
                col = molten_gold if hv == 0 else ember_bright
            elif edge < 2.45:
                col = ember_bright if hv < 2 else ember_mid
            elif edge < 3.25:
                col = ember_deep
            elif edge < 4.05:
                col = crust_hot
            else:
                # Faceted dark cooling basalt crust plate with subtle top-left bevel
                bevel = -(best_dx * 0.6 + best_dy * 0.6)
                if bevel > 2.2 and hv < 5:
                    col = basalt_hi
                elif bevel < -2.4 or ((best_i + hv) % 5 == 0):
                    col = basalt_dark
                else:
                    col = basalt_mid
            set_px(buf, w, x, y, col)
    return buf


def harmonize_lava_bank(orig_buf: bytearray, lava_deep: bytearray) -> bytearray:
    """Replaces old neon-wavy lava pixels inside d07..d10 lava bank tiles with the
    new basalt-crust + ember-fissure lava while keeping the carved dungeon stone bank."""
    w = h = 64
    out = bytearray(orig_buf)
    for y in range(h):
        for x in range(w):
            i = (y * w + x) * 4
            r, g, b, a = orig_buf[i], orig_buf[i + 1], orig_buf[i + 2], orig_buf[i + 3]
            if a == 255 and r >= 120 and g >= 36 and b <= 92 and (r - b) >= 55:
                out[i : i + 4] = lava_deep[i : i + 4]
    return out


def render_rock_bridge_tile(vertical: bool = False) -> bytearray:
    """Renders crisp 64x64 carved stone bridge planks with 1px dark ink bevels and
    parapet curb stones (`c29-rock-bridge-h` / `c30-rock-bridge-v`)."""
    w = h = 64
    buf = bytearray(w * h * 4)

    ink = (24, 22, 32, 255)
    curb_hi = (154, 150, 166, 255)
    curb_mid = (122, 118, 134, 255)
    curb_sh = (82, 79, 94, 255)
    plank_hi = (138, 135, 150, 255)
    plank_mid = (106, 103, 118, 255)
    plank_alt = (94, 92, 106, 255)
    plank_sh = (68, 66, 80, 255)
    mortar = (40, 38, 50, 255)
    moss = (56, 84, 62, 255)

    # Render horizontal bridge (y in 14..49), then transpose if vertical
    for y in range(14, 50):
        for x in range(w):
            hv = _hash2(x, y, 613)
            if y in (14, 49):
                col = ink
            elif y in (15, 16, 17, 18) or y in (45, 46, 47, 48):
                # Raised carved stone parapet curb blocks every 16px
                top_edge = y <= 18
                local_y = (y - 15) if top_edge else (y - 45)
                bx = x % 16
                if bx == 0:
                    col = ink
                elif local_y == 0:
                    col = curb_hi
                elif local_y == 3:
                    col = ink if not top_edge else curb_sh
                elif bx == 1:
                    col = curb_hi
                elif bx == 15:
                    col = curb_sh
                else:
                    col = curb_mid if (hv & 7) else curb_sh
                if local_y == 3 and top_edge:
                    col = ink
                if local_y == 0 and not top_edge:
                    col = curb_hi
            elif y == 19:
                col = mortar  # cast shadow under north parapet
            else:
                # Carved transverse stone bridge planks (width 8px each, staggered mid seam)
                plank_idx = x // 8
                px_m = x % 8
                mid_split = 31 + ((plank_idx & 1) * 4 - 2)
                p_tone = _hash2(plank_idx, 1 if y > mid_split else 0, 617) & 3
                if px_m == 0 or y == mid_split:
                    col = mortar
                elif px_m == 1 or y == 20 or y == mid_split + 1:
                    col = plank_hi
                elif px_m == 7 or y == 44 or y == mid_split - 1:
                    col = plank_sh
                else:
                    base = plank_alt if p_tone == 0 else plank_mid
                    if (hv & 31) == 0:
                        col = plank_sh
                    elif (hv & 63) == 1 and y in (21, 43):
                        col = moss
                    else:
                        col = base
            set_px(buf, w, x, y, col)

    if not vertical:
        return buf
    # Transpose for c30-rock-bridge-v
    vbuf = bytearray(w * h * 4)
    for y in range(h):
        for x in range(w):
            set_px(vbuf, w, y, x, get_px(buf, w, x, y))
    return vbuf


def _draw_faceted_crystal_prism(
    buf: bytearray,
    w: int,
    h: int,
    base_x: float,
    base_y: float,
    tip_x: float,
    tip_y: float,
    half_w: float,
    pal: dict[str, tuple[int, int, int, int]],
    zbuf: list[list[float]],
    z_layer: float,
) -> None:
    """Draws a crisp multi-faceted hexagonal crystal prism with left/mid/right facets,
    pyramidal tip facets, bright specular ridge bevel, and 1px dark outline."""
    vx = tip_x - base_x
    vy = tip_y - base_y
    length = max(1.0, math.hypot(vx, vy))
    ux, uy = vx / length, vy / length
    nx, ny = -uy, ux  # perpendicular right-hand normal

    # Bounding box
    xs = [base_x - nx * half_w, base_x + nx * half_w, tip_x - nx * half_w, tip_x + nx * half_w]
    ys = [base_y - ny * half_w, base_y + ny * half_w, tip_y - ny * half_w, tip_y + ny * half_w]
    x0 = max(1, int(min(xs)) - 2)
    x1 = min(w - 2, int(max(xs)) + 2)
    y0 = max(1, int(min(ys)) - 2)
    y1 = min(h - 2, int(max(ys)) + 2)

    pts_drawn: list[tuple[int, int]] = []
    for y in range(y0, y1 + 1):
        for x in range(x0, x1 + 1):
            dx = x - base_x
            dy = y - base_y
            t = (dx * ux + dy * uy) / length  # 0 at base, 1 at tip
            if t < -0.02 or t > 1.0:
                continue
            s = (dx * nx + dy * ny) / max(1.0, half_w)  # -1..+1 across width
            # Hexagonal spire profile: gently expands then tapers cleanly to crystal point above t=0.68
            if t < 0.68:
                max_s = 0.88 + 0.14 * math.sin(t / 0.68 * math.pi * 0.65)
            else:
                u = (t - 0.68) / 0.32
                max_s = max(0.0, (1.0 - u) * 0.98)
            if abs(s) > max_s:
                continue
            z = z_layer + (1.0 - abs(s) * 0.4) * 0.25
            if z <= zbuf[y][x]:
                continue
            zbuf[y][x] = z
            pts_drawn.append((x, y))

            # Determine facet plane (left sunlit facet, center core facet, right shadow facet, tip pyramid)
            ridge_s = -0.18 + 0.06 * math.sin(t * 3.0)
            in_tip = t >= 0.68
            if abs(s - ridge_s) < 0.14 and t > 0.12:
                col = pal["spec"] if (in_tip or t > 0.48) else pal["hi"]
            elif in_tip:
                col = pal["spec"] if s < ridge_s - 0.05 else (pal["hi"] if s < 0.28 else pal["mid"])
            elif s < -0.26:
                col = pal["hi"] if t > 0.30 else pal["mid"]
            elif s < 0.24:
                # Internal refraction shimmer bands
                band = math.sin(t * 14.0 - s * 4.0)
                if t < 0.18:
                    col = pal["deep"]
                elif band > 0.65:
                    col = pal["hi"]
                else:
                    col = pal["mid"]
            else:
                col = pal["dark"] if s > 0.56 or t < 0.25 else pal["deep"]
            set_px(buf, w, x, y, col)

    # 1px crisp dark crystal-tinted outline around prism pixels
    ol = pal["outline"]
    drawn_set = set(pts_drawn)
    for x, y in pts_drawn:
        for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
            qx, qy = x + dx, y + dy
            if 0 <= qx < w and 0 <= qy < h and (qx, qy) not in drawn_set and zbuf[qy][qx] < z_layer:
                set_px(buf, w, qx, qy, ol)
                zbuf[qy][qx] = z_layer - 0.01


CRYSTAL_PALETTES: dict[str, dict[str, tuple[int, int, int, int]]] = {
    "cyan": {
        "outline": (10, 26, 40, 255),
        "dark": (16, 68, 96, 255),
        "deep": (22, 108, 142, 255),
        "mid": (38, 168, 198, 255),
        "hi": (112, 228, 242, 255),
        "spec": (222, 252, 255, 255),
    },
    "amethyst": {
        "outline": (28, 12, 42, 255),
        "dark": (68, 24, 104, 255),
        "deep": (106, 40, 152, 255),
        "mid": (158, 66, 206, 255),
        "hi": (214, 134, 244, 255),
        "spec": (248, 224, 255, 255),
    },
    "amber": {
        "outline": (44, 20, 8, 255),
        "dark": (118, 54, 14, 255),
        "deep": (168, 86, 18, 255),
        "mid": (222, 138, 28, 255),
        "hi": (248, 196, 76, 255),
        "spec": (255, 244, 182, 255),
    },
    "ruby": {
        "outline": (42, 10, 18, 255),
        "dark": (114, 20, 40, 255),
        "deep": (164, 34, 60, 255),
        "mid": (216, 58, 84, 255),
        "hi": (248, 124, 142, 255),
        "spec": (255, 220, 228, 255),
    },
}


def repaint_giant_crystal_spire(orig_buf: bytearray, w: int, h: int, kind: str) -> bytearray:
    """Preserves the sculpted cavern rock base on c55/c56/c57 and repaints the flat
    blown-out blob into crisp multi-faceted crystal prisms."""
    out = bytearray(orig_buf)
    # Remove flat blown-out neon crystal pixels (high saturation/brightness), keeping dark rock base!
    for y in range(h):
        for x in range(w):
            i = (y * w + x) * 4
            r, g, b, a = out[i], out[i + 1], out[i + 2], out[i + 3]
            if a == 0:
                continue
            chroma = max(r, g, b) - min(r, g, b)
            lum = 0.299 * r + 0.587 * g + 0.114 * b
            if chroma > 48 or (lum > 145 and y < h - 18):
                out[i : i + 4] = b"\x00\x00\x00\x00"
    # Clean orphaned thin outline specks left floating above the rock base
    out = remove_tiny_islands(out, w, h, min_size=40)

    pal = CRYSTAL_PALETTES[kind]
    zbuf = [[-99.0] * w for _ in range(h)]
    # Mark rock pixels at z = 0.0 so crystals sit cleanly embedded in the rock socket
    for y in range(h):
        for x in range(w):
            if out[(y * w + x) * 4 + 3] > 0:
                zbuf[y][x] = 0.0

    # Render 4 dynamic multi-faceted crystal spires emerging from the rock base
    _draw_faceted_crystal_prism(out, w, h, w * 0.30, h * 0.66, w * 0.18, h * 0.22, 8.5, pal, zbuf, 1.0)
    _draw_faceted_crystal_prism(out, w, h, w * 0.63, h * 0.68, w * 0.84, h * 0.42, 8.0, pal, zbuf, 1.5)
    _draw_faceted_crystal_prism(out, w, h, w * 0.44, h * 0.68, w * 0.42, h * 0.06, 13.5, pal, zbuf, 2.5)
    _draw_faceted_crystal_prism(out, w, h, w * 0.26, h * 0.72, w * 0.10, h * 0.52, 6.2, pal, zbuf, 3.2)
    return out


def repaint_small_crystal_cluster(w: int, h: int, kind: str) -> bytearray:
    """Renders crisp faceted small cavern crystal clusters (`c37*`)."""
    buf = bytearray(w * h * 4)
    pal = CRYSTAL_PALETTES[kind]
    zbuf = [[-99.0] * w for _ in range(h)]

    # Compact dark cavern rock base
    cx, cy = w * 0.5, h * 0.76
    rx, ry = w * 0.42, h * 0.19
    rock_cols = [(32, 30, 42, 255), (52, 48, 64, 255), (76, 72, 92, 255), (104, 98, 120, 255)]
    for y in range(int(cy - ry - 2), min(h - 1, int(cy + ry + 3))):
        for x in range(max(1, int(cx - rx - 2)), min(w - 1, int(cx + rx + 3))):
            nx = (x - cx) / rx
            ny = (y - cy) / ry
            d = math.hypot(nx, ny) + 0.08 * math.sin(math.atan2(ny, nx) * 5.0)
            if d <= 1.0:
                lum = 0.55 - nx * 0.25 - ny * 0.35
                ti = 3 if lum > 0.72 else (2 if lum > 0.50 else (1 if lum > 0.30 else 0))
                set_px(buf, w, x, y, rock_cols[ti])
                zbuf[y][x] = 0.0
    # 1px outline on rock base
    buf, w, h = add_tinted_1px_outline(buf, w, h, force_outline_rgb=(18, 16, 26))
    if len(zbuf) != h or len(zbuf[0]) != w:
        zbuf = [[-99.0] * w for _ in range(h)]
        for y in range(h):
            for x in range(w):
                if buf[(y * w + x) * 4 + 3] > 0:
                    zbuf[y][x] = 0.0

    _draw_faceted_crystal_prism(buf, w, h, w * 0.34, h * 0.74, w * 0.16, h * 0.30, 5.2, pal, zbuf, 1.0)
    _draw_faceted_crystal_prism(buf, w, h, w * 0.65, h * 0.74, w * 0.84, h * 0.34, 4.8, pal, zbuf, 1.4)
    _draw_faceted_crystal_prism(buf, w, h, w * 0.50, h * 0.76, w * 0.49, h * 0.10, 7.0, pal, zbuf, 2.2)
    return buf


def repaint_biolum_tree(orig_buf: bytearray, w: int, h: int) -> bytearray:
    """Preserves the sculpted cavern rock base on `c61-biolum-tree-teal` and repaints
    the blown-out neon cyan dome into crisp Z-buffered layered bioluminescent tiers."""
    out = bytearray(orig_buf)
    for y in range(h):
        for x in range(w):
            i = (y * w + x) * 4
            r, g, b, a = out[i], out[i + 1], out[i + 2], out[i + 3]
            if a == 0:
                continue
            chroma = max(r, g, b) - min(r, g, b)
            if (g > r + 28 and b > r + 20) or y < int(h * 0.58):
                out[i : i + 4] = b"\x00\x00\x00\x00"
    out = remove_tiny_islands(out, w, h, min_size=40)

    outline = (10, 24, 32, 255)
    bark = [(18, 36, 46, 255), (28, 56, 68, 255), (44, 84, 96, 255), (68, 122, 134, 255)]
    leaves = [
        (12, 42, 54, 255),
        (18, 66, 80, 255),
        (26, 98, 112, 255),
        (38, 140, 148, 255),
        (64, 186, 184, 255),
        (114, 228, 218, 255),
        (192, 252, 244, 255),
    ]
    cx = w // 2

    # Gnarled luminescent trunk rooted into the rock base
    for y in range(int(h * 0.40), int(h * 0.75)):
        t = max(0.0, (y - h * 0.40) / max(1.0, h * 0.35))
        tw = 4.2 + 3.4 * (t ** 1.6)
        tx = cx + math.sin(t * 3.2) * 2.4
        for x in range(int(tx - tw - 1), int(tx + tw + 2)):
            if not (1 <= x < w - 1):
                continue
            dx = (x - tx) / tw
            if abs(dx) <= 1.0:
                lum = 0.55 - dx * 0.42 - (1.0 - t) * 0.25
                bi = 3 if lum > 0.72 else (2 if lum > 0.48 else (1 if lum > 0.26 else 0))
                set_px(out, w, x, y, bark[bi])

    # Z-buffered layered bioluminescent fungal/canopy lobes
    boughs = [
        (cx - 21, int(h * 0.43), 0.20, 20.0, 13.5, 0.45),
        (cx + 21, int(h * 0.44), 0.18, 20.0, 13.0, 0.45),
        (cx,      int(h * 0.45), 0.35, 23.0, 14.0, 0.50),
        (cx - 15, int(h * 0.31), 0.62, 19.0, 13.0, 0.56),
        (cx + 15, int(h * 0.32), 0.58, 19.0, 13.0, 0.56),
        (cx,      int(h * 0.22), 0.88, 22.0, 14.0, 0.65),
    ]
    zbuf = [[-99.0] * w for _ in range(h)]
    lbuf: list[list[float | None]] = [[None] * w for _ in range(h)]
    bid = [[-1] * w for _ in range(h)]
    lx, ly, lz = -0.52, -0.58, 0.63

    for idx, (bx, by, bz, rx, ry, rz) in enumerate(boughs):
        for y in range(max(2, int(by - ry - 3)), min(h - 2, int(by + ry + 4))):
            for x in range(max(2, int(bx - rx - 3)), min(w - 2, int(bx + rx + 4))):
                nx = (x - bx) / rx
                ny = (y - by) / ry
                ang = math.atan2(ny, nx)
                scallop = 0.07 * math.sin(ang * 7 + idx * 1.9) + 0.04 * math.cos(ang * 13 - idx)
                r_eff = math.hypot(nx, ny) / (1.0 + scallop)
                if r_eff > 1.0:
                    continue
                nz = math.sqrt(max(0.0, 1.0 - r_eff * r_eff))
                z = bz + nz * rz
                if z <= zbuf[y][x]:
                    continue
                ndotl = max(0.0, (nx * lx + ny * ly + nz * lz))
                underside = -0.34 * max(0.0, ny)
                vein = 0.09 * math.sin(ang * 10.0 + r_eff * 5.0)
                rim_glow = 0.20 if (r_eff > 0.78 and ny < 0.25) else 0.0
                zbuf[y][x] = z
                lbuf[y][x] = 0.16 + ndotl * 0.68 + underside + vein + rim_glow
                bid[y][x] = idx

    # Inter-bough cast shadows & quantized Bayer 2x2 palette mapping
    bayer = ((0, 2), (3, 1))
    thresholds = (0.16, 0.28, 0.41, 0.55, 0.69, 0.84)
    for y in range(2, h - 2):
        for x in range(2, w - 2):
            v = lbuf[y][x]
            if v is None:
                continue
            my_id = bid[y][x]
            zh = zbuf[y][x]
            sh = 0.0
            for st in (1, 2):
                if bid[y - st][x - st] >= 0 and bid[y - st][x - st] != my_id and zbuf[y - st][x - st] > zh + 0.05:
                    sh = -0.26 if st == 1 else -0.14
                    break
            vv = v + sh + (bayer[y & 1][x & 1] - 1.5) * 0.028
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            set_px(out, w, x, y, leaves[ti])

    # Delicate hanging luminous spore tendrils under canopy edges
    for sx, sy0, sy1 in ((cx - 24, int(h * 0.53), int(h * 0.61)), (cx + 22, int(h * 0.54), int(h * 0.62)), (cx - 10, int(h * 0.55), int(h * 0.60))):
        for y in range(sy0, sy1):
            if out[(y * w + sx) * 4 + 3] == 0:
                set_px(out, w, sx, y, leaves[5] if y == sy1 - 1 else leaves[3])

    # 1px crisp dark teal-black outline on canopy & trunk
    final = bytearray(out)
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if out[(y * w + x) * 4 + 3] == 0:
                if (
                    out[(y * w + x - 1) * 4 + 3] > 0
                    or out[(y * w + x + 1) * 4 + 3] > 0
                    or out[((y - 1) * w + x) * 4 + 3] > 0
                    or out[((y + 1) * w + x) * 4 + 3] > 0
                ):
                    set_px(final, w, x, y, outline)
    return final


MUSHROOM_PALETTES: dict[str, dict[str, Any]] = {
    "teal": {
        "outline": (10, 24, 30, 255),
        "cap": [(14, 52, 62, 255), (22, 86, 98, 255), (34, 134, 142, 255), (62, 188, 186, 255), (124, 232, 224, 255), (206, 252, 246, 255)],
        "stem": [(52, 46, 60, 255), (86, 78, 96, 255), (130, 122, 142, 255), (178, 172, 190, 255)],
    },
    "violet": {
        "outline": (26, 12, 36, 255),
        "cap": [(52, 22, 78, 255), (86, 36, 124, 255), (130, 56, 176, 255), (178, 94, 218, 255), (222, 152, 244, 255), (248, 222, 255, 255)],
        "stem": [(56, 46, 64, 255), (92, 78, 102, 255), (138, 122, 148, 255), (186, 172, 196, 255)],
    },
    "amber": {
        "outline": (38, 18, 10, 255),
        "cap": [(98, 40, 14, 255), (144, 66, 18, 255), (194, 104, 26, 255), (232, 152, 46, 255), (250, 202, 98, 255), (255, 242, 186, 255)],
        "stem": [(62, 46, 36, 255), (102, 80, 62, 255), (148, 124, 98, 255), (196, 174, 146, 255)],
    },
}


def repaint_cavern_mushroom(w: int, h: int, kind: str) -> bytearray:
    """Renders crisp studio-grade clustered bioluminescent cavern mushrooms (`c44*`)."""
    buf = bytearray(w * h * 4)
    pal = MUSHROOM_PALETTES[kind]
    cap_cols = pal["cap"]
    stem_cols = pal["stem"]
    outline = pal["outline"]

    shrooms = [
        # (cx, base_y, stem_h, stem_r, cap_rx, cap_ry, lean)
        (w * 0.25, h * 0.86, h * 0.28, 3.0, 9.5, 6.8, -0.20),
        (w * 0.76, h * 0.87, h * 0.24, 2.8, 8.8, 6.2, 0.22),
        (w * 0.50, h * 0.89, h * 0.42, 4.6, 16.5, 11.8, -0.06),
    ]
    lx, ly, lz = -0.52, -0.58, 0.63

    for (scx, base_y, stem_h, stem_r, cap_rx, cap_ry, lean) in shrooms:
        # Curved shaded stalk
        top_y = base_y - stem_h
        for y in range(int(top_y), int(base_y) + 1):
            t = (y - top_y) / max(1.0, stem_h)
            cx_cur = scx + lean * stem_h * (1.0 - t)
            r_cur = stem_r * (0.85 + 0.30 * t)
            for x in range(int(cx_cur - r_cur - 1), int(cx_cur + r_cur + 2)):
                if not (1 <= x < w - 1 and 1 <= y < h - 1):
                    continue
                nx = (x - cx_cur) / max(1.0, r_cur)
                if abs(nx) <= 1.0:
                    lum = (0.58 - nx * 0.45) * (0.45 + 0.55 * t)
                    si = 3 if lum > 0.66 else (2 if lum > 0.42 else (1 if lum > 0.22 else 0))
                    set_px(buf, w, x, y, stem_cols[si])

        # Domed bioluminescent cap with shaded gill rim & luminous spots
        cap_cy = top_y + 1.0
        for y in range(max(1, int(cap_cy - cap_ry - 2)), min(h - 1, int(cap_cy + cap_ry * 0.55 + 2))):
            for x in range(max(1, int(scx - cap_rx - 2)), min(w - 1, int(scx + cap_rx + 2))):
                nx = (x - scx) / cap_rx
                ny = (y - cap_cy) / cap_ry
                if ny > 0.28 + 0.14 * math.cos(nx * math.pi * 0.9):
                    continue
                dome_r = math.hypot(nx, ny * (0.95 if ny < 0 else 1.85))
                if dome_r > 1.0:
                    continue
                nz = math.sqrt(max(0.02, 1.0 - dome_r * dome_r))
                ndotl = max(0.0, nx * lx + ny * ly + nz * lz)
                gill_shadow = -0.35 if ny > 0.10 else 0.0
                lum = 0.16 + ndotl * 0.72 + gill_shadow
                # Glowing bioluminescent cap spots
                spot = False
                for spx, spy, spr in ((-0.38, -0.34, 0.18), (0.28, -0.44, 0.15), (0.04, -0.14, 0.16), (0.46, -0.12, 0.13)):
                    if math.hypot(nx - spx, ny - spy) < spr:
                        spot = True
                        break
                if spot and ny < 0.05:
                    ci = 5 if lum > 0.45 else 4
                else:
                    ci = min(5, max(0, int(lum * 5.6)))
                set_px(buf, w, x, y, cap_cols[ci])

    # 1px crisp dark tinted outline
    out = bytearray(buf)
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if buf[(y * w + x) * 4 + 3] == 0:
                if (
                    buf[(y * w + x - 1) * 4 + 3] > 0
                    or buf[(y * w + x + 1) * 4 + 3] > 0
                    or buf[((y - 1) * w + x) * 4 + 3] > 0
                    or buf[((y + 1) * w + x) * 4 + 3] > 0
                ):
                    set_px(out, w, x, y, outline)
    return out


# ---------------------------------------------------------------------------
# Pass D3: Evergreen Cohesion & Non-Symmetric Rev 8 Broadleaf Groves (Pure Python)
# ---------------------------------------------------------------------------

def _bezier2(p0, p1, p2, t):
    u = 1.0 - t
    return (
        u * u * p0[0] + 2 * u * t * p1[0] + t * t * p2[0],
        u * u * p0[1] + 2 * u * t * p1[1] + t * t * p2[1],
        u * u * p0[2] + 2 * u * t * p1[2] + t * t * p2[2],
    )


def _smin(a: float, b: float, k: float) -> float:
    h = max(k - abs(a - b), 0.0) / k
    return min(a, b) - h * h * k * 0.25


def _dist_seg_3d(px, py, pz, ax, ay, az, bx, by, bz, ra, rb):
    abx, aby, abz = bx - ax, by - ay, bz - az
    apx, apy, apz = px - ax, py - ay, pz - az
    ab2 = abx * abx + aby * aby + abz * abz
    t = 0.0 if ab2 < 1e-6 else max(0.0, min(1.0, (apx * abx + apy * aby + apz * abz) / ab2))
    cx, cy, cz = ax + abx * t, ay + aby * t, az + abz * t
    r = ra + (rb - ra) * t
    return math.sqrt((px - cx) ** 2 + (py - cy) ** 2 + (pz - cz) ** 2) - r


def _render_sdf_trunk(buf: bytearray, w: int, h: int, cx: float, base_y: float, trunk_h: float, trunk_r: float, bark, seed=1, lean=1.0, birch=False):
    lx_dir, ly_dir, lz_dir = -0.56, -0.44, 0.70
    top_y = base_y - trunk_h
    sgn = 1.0 if lean >= 0 else -1.0
    sway = 1.8 * abs(lean)
    segs = []

    def add_curve(p0, p1, p2, r_fn, n=7):
        pts = [_bezier2(p0, p1, p2, i / n) for i in range(n + 1)]
        for i in range(n):
            segs.append((pts[i][0], pts[i][1], pts[i][2], pts[i + 1][0], pts[i + 1][1], pts[i + 1][2], r_fn(i / n), r_fn((i + 1) / n)))

    p_top = (cx, top_y - 3.0, 0.0)
    p_mid = (cx + sgn * sway * 0.65, top_y + trunk_h * 0.48, 1.5)
    p_bot = (cx, base_y - 4.0, 2.0)
    add_curve(p_top, p_mid, p_bot, lambda t: trunk_r * (0.72 - 0.14 * math.sin(t * math.pi) + 0.16 * (t ** 2.4)), n=8)
    crotch = _bezier2(p_top, p_mid, p_bot, 0.25)
    add_curve(crotch, (crotch[0] - trunk_r * 1.15, crotch[1] - trunk_h * 0.16, -1.0), (crotch[0] - trunk_r * 2.10, top_y - 7.5, -3.5), lambda t: trunk_r * (0.54 * (1.0 - 0.50 * t)), n=5)
    add_curve(crotch, (crotch[0] + trunk_r * 1.15, crotch[1] - trunk_h * 0.16, -1.0), (crotch[0] + trunk_r * 2.10, top_y - 7.5, -3.5), lambda t: trunk_r * (0.54 * (1.0 - 0.50 * t)), n=5)
    r_start = _bezier2(p_top, p_mid, p_bot, 0.74)
    add_curve((r_start[0] - trunk_r * 0.22, r_start[1], r_start[2] + 0.5), (cx - trunk_r * 1.15, base_y - 2.5, 3.0), (cx - trunk_r * 2.20, base_y + 1.8, 1.2), lambda t: trunk_r * (0.42 * (1.0 - 0.80 * (t ** 0.95))), n=6)
    add_curve((r_start[0] - trunk_r * 0.08, r_start[1] + 1.0, r_start[2] + 1.5), (cx - trunk_r * 0.45, base_y - 0.5, 7.0), (cx - trunk_r * 1.05, base_y + 3.8, 8.0), lambda t: trunk_r * (0.37 * (1.0 - 0.78 * (t ** 0.95))), n=5)
    add_curve((r_start[0] + trunk_r * 0.08, r_start[1] + 1.0, r_start[2] + 1.5), (cx + trunk_r * 0.45, base_y - 0.5, 7.0), (cx + trunk_r * 1.05, base_y + 3.8, 8.0), lambda t: trunk_r * (0.37 * (1.0 - 0.78 * (t ** 0.95))), n=5)
    add_curve((r_start[0] + trunk_r * 0.22, r_start[1], r_start[2] + 0.5), (cx + trunk_r * 1.15, base_y - 2.5, 3.0), (cx + trunk_r * 2.20, base_y + 1.8, 1.2), lambda t: trunk_r * (0.42 * (1.0 - 0.80 * (t ** 0.95))), n=6)

    k_blend = trunk_r * 0.38

    def sdf(x, y, z):
        d = 999.0
        for (ax, ay, az, bx, by, bz, ra, rb) in segs:
            d = _smin(d, _dist_seg_3d(x, y, z, ax, ay, az, bx, by, bz, ra, rb), k_blend)
        ang = math.atan2(z - 1.5, x - cx)
        flute = math.sin(ang * 7.0 + math.sin(y * 0.14 + seed) * 0.85) * 0.36
        return max(d + flute, y - (base_y + 4.8))

    x0 = max(2, int(cx - trunk_r * 3.1))
    x1 = min(w - 3, int(cx + trunk_r * 3.1))
    y0 = max(2, int(top_y - 9))
    y1 = min(h - 3, int(base_y + 5))
    bayer = ((0, 2), (3, 1))
    thresholds = (0.16, 0.30, 0.45, 0.62, 0.79)
    eps = 0.65

    for y in range(y0, y1 + 1):
        for x in range(x0, x1 + 1):
            z = 16.0
            hit = False
            for _ in range(24):
                d = sdf(x, y, z)
                if d < 0.12:
                    hit = True
                    break
                z -= max(0.60, d * 0.85)
                if z < -12.0:
                    break
            if not hit:
                continue
            nx = sdf(x + eps, y, z) - sdf(x - eps, y, z)
            ny = sdf(x, y + eps, z) - sdf(x, y - eps, z)
            nz = sdf(x, y, z + eps) - sdf(x, y, z - eps)
            nlen = math.sqrt(nx * nx + ny * ny + nz * nz) or 1.0
            nx /= nlen
            ny /= nlen
            nz /= nlen
            ndotl = max(0.0, nx * lx_dir + ny * ly_dir + nz * lz_dir)
            ang = math.atan2(z - 1.5, x - cx)
            bark_grain = math.sin(ang * 13.0 + math.sin(y * 0.22 + seed) * 1.4) * 0.08
            lum = 0.08 + ndotl * 0.84 + bark_grain
            if birch and ((y + int(math.sin(x * 0.35 + seed) * 1.5)) % 7 == 0) and (abs(x - cx) < trunk_r * 0.65):
                lum *= 0.32
            canopy_line = top_y + trunk_h * (0.40 + 0.14 * ((x - cx) / max(1.0, trunk_r * 2.4)))
            if y < canopy_line:
                depth = min(1.0, (canopy_line - y) / max(1.0, trunk_h * 0.28))
                lum *= 1.0 - 0.60 * depth
            vv = lum + (bayer[y & 1][x & 1] - 1.5) * 0.025
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            set_px(buf, w, x, y, bark[ti])


EVERGREEN_PALETTES: dict[str, dict[str, Any]] = {
    "pine": {
        "outline": (16, 26, 16, 255),
        "bark": [(28, 17, 10, 255), (48, 30, 18, 255), (74, 48, 28, 255), (106, 72, 44, 255), (140, 98, 62, 255), (172, 126, 84, 255)],
        "needles": [(18, 38, 24, 255), (26, 56, 32, 255), (38, 78, 42, 255), (54, 106, 52, 255), (76, 136, 62, 255), (106, 168, 76, 255), (144, 200, 96, 255)],
    },
    "postapoc_pine": {
        "outline": (26, 24, 18, 255),
        "bark": [(26, 20, 16, 255), (44, 34, 26, 255), (66, 52, 40, 255), (92, 74, 56, 255), (118, 96, 74, 255), (144, 118, 92, 255)],
        "needles": [(30, 36, 22, 255), (44, 52, 30, 255), (64, 72, 40, 255), (86, 94, 50, 255), (110, 116, 62, 255), (138, 140, 78, 255), (168, 164, 98, 255)],
    },
    "scifi_pine": {
        "outline": (14, 28, 32, 255),
        "bark": [(24, 26, 32, 255), (40, 44, 52, 255), (62, 68, 78, 255), (86, 94, 106, 255), (114, 124, 138, 255), (144, 156, 170, 255)],
        "needles": [(16, 44, 44, 255), (24, 66, 62, 255), (34, 92, 82, 255), (48, 122, 106, 255), (68, 154, 132, 255), (98, 188, 160, 255), (138, 222, 194, 255)],
    },
    "snow_pine": {
        "outline": (18, 28, 34, 255),
        "bark": [(28, 18, 12, 255), (48, 32, 22, 255), (74, 50, 34, 255), (104, 72, 48, 255), (134, 96, 66, 255), (162, 122, 86, 255)],
        "needles": [(18, 38, 34, 255), (26, 56, 48, 255), (38, 78, 64, 255), (54, 102, 80, 255), (76, 130, 100, 255), (106, 158, 124, 255), (142, 188, 154, 255)],
        "snow": [(138, 164, 190, 255), (178, 200, 222, 255), (218, 232, 244, 255), (244, 250, 255, 255)],
    },
    "cypress": {
        "outline": (16, 28, 16, 255),
        "bark": [(28, 17, 10, 255), (48, 30, 18, 255), (74, 48, 28, 255), (106, 72, 44, 255), (140, 98, 62, 255), (172, 126, 84, 255)],
        "needles": [(18, 42, 20, 255), (28, 60, 26, 255), (42, 84, 34, 255), (58, 112, 44, 255), (82, 142, 54, 255), (114, 174, 68, 255), (154, 206, 92, 255)],
    },
}


def render_evergreen_pine(w: int, h: int, pal_key: str = "pine", seed: int = 11, snow: bool = False) -> tuple[bytearray, int, int]:
    """Renders a cohesive Rev 8-matched tiered pixel-art pine/spruce tree."""
    rng = random.Random(seed)
    buf = bytearray(w * h * 4)
    pal = EVERGREEN_PALETTES[pal_key]
    needles = pal["needles"]
    bark = pal["bark"]
    outline = pal["outline"]
    cx = w * 0.5 + rng.uniform(-0.8, 0.8)
    base_y = h - 5
    lx, ly, lz = -0.52, -0.58, 0.63

    # Warm bark trunk & roots matching Rev 8 broadleaf
    trunk_h = h * 0.24
    trunk_r = max(3.4, w * 0.068)
    for y in range(int(base_y - trunk_h), int(base_y + 2)):
        t = max(0.0, (y - (base_y - trunk_h)) / max(1.0, trunk_h))
        tr = trunk_r * (0.78 + 0.55 * (t ** 2.0))
        for x in range(max(2, int(cx - tr - 1)), min(w - 2, int(cx + tr + 2))):
            nx = (x - cx) / max(1.0, tr)
            if abs(nx) <= 1.0:
                lum = (0.56 - nx * 0.44) * (0.52 + 0.48 * t)
                bi = min(5, max(0, int(lum * 5.8)))
                set_px(buf, w, x, y, bark[bi])

    # 6 overlapping tapered conifer bough tiers from bottom up (higher z on upper tiers)
    tiers = [
        (0.76, 0.42, 0.14, 0.18),
        (0.63, 0.37, 0.13, 0.32),
        (0.50, 0.31, 0.12, 0.48),
        (0.37, 0.25, 0.11, 0.64),
        (0.25, 0.18, 0.10, 0.80),
        (0.14, 0.11, 0.09, 0.96),
    ]
    zbuf = [[-99.0] * w for _ in range(h)]
    lbuf: list[list[float | None]] = [[None] * w for _ in range(h)]
    sbuf = [[False] * w for _ in range(h)]
    tbuf = [[-1] * w for _ in range(h)]

    for tid, (yt_f, rx_f, ry_f, z_base) in enumerate(tiers):
        by = h * yt_f
        rx = w * rx_f * rng.uniform(0.95, 1.05)
        ry = h * ry_f * rng.uniform(0.94, 1.06)
        bx = cx + rng.uniform(-1.2, 1.2)
        n_fronds = 5 + (5 - tid) // 2
        phase = rng.uniform(0.0, math.tau)
        for y in range(max(2, int(by - ry - 4)), min(h - 3, int(by + ry + 5))):
            for x in range(max(2, int(bx - rx - 4)), min(w - 2, int(bx + rx + 4))):
                nx = (x - bx) / max(1.0, rx)
                ny = (y - by) / max(1.0, ry)
                # Conical downward-sweeping frond silhouette
                if ny < -1.05 or ny > 1.08:
                    continue
                cone_w = (ny + 1.08) / 2.08
                cone_w = max(0.06, cone_w ** 0.78)
                if abs(nx) > cone_w * 1.12:
                    continue
                # Drooping serrated needle frond tips along bottom edge
                frond_wave = 0.22 * math.sin(nx * n_fronds * math.pi + phase) + 0.10 * math.cos(nx * n_fronds * 2.1 - tid)
                bot_edge = 0.80 + frond_wave * (0.65 + 0.35 * abs(nx)) - 0.18 * (nx * nx)
                if ny > bot_edge:
                    continue
                r_cone = abs(nx) / max(0.08, cone_w)
                if r_cone > 1.04:
                    continue
                nz = math.sqrt(max(0.04, 1.0 - min(0.98, r_cone * r_cone)))
                z = z_base + nz * 0.22 + (0.04 * math.sin(nx * n_fronds * math.pi + phase))
                if z <= zbuf[y][x]:
                    continue
                nnx = nx * 0.85 + 0.16 * math.cos(nx * n_fronds * math.pi + phase)
                nny = -0.35 + ny * 0.45
                nlen = math.hypot(nnx, nny, nz) or 1.0
                ndotl = max(0.0, (nnx * lx + nny * ly + nz * lz) / nlen)
                g_sun = -((x - cx) / (w * 0.5)) * 0.10 - ((y - h * 0.40) / (h * 0.55)) * 0.18
                needle_tex = math.sin(x * 1.4 + y * 0.7 + seed) * 0.065
                underside = -0.24 * max(0.0, ny - 0.25)
                lum = 0.15 + ndotl * 0.74 + g_sun + needle_tex + underside
                zbuf[y][x] = z
                lbuf[y][x] = lum
                tbuf[y][x] = tid
                # Snow cap resting cleanly on upper sunlit bough ledges
                if snow:
                    snow_cut = 0.24 + 0.22 * math.sin(nx * n_fronds * 1.3 + phase) - 0.16 * max(0.0, nx)
                    sbuf[y][x] = (ny < snow_cut) and (tid >= 1 or ny < -0.10)

    # Inter-tier cast shadows
    bayer = ((0, 2), (3, 1))
    thresholds = (0.17, 0.29, 0.42, 0.56, 0.69, 0.83)
    snow_cols = pal.get("snow")
    for y in range(2, h - 2):
        for x in range(2, w - 2):
            v = lbuf[y][x]
            if v is None:
                continue
            my_t = tbuf[y][x]
            zh = zbuf[y][x]
            sh = 0.0
            for st in (1, 2):
                if tbuf[y - st][x - st] >= 0 and tbuf[y - st][x - st] != my_t and zbuf[y - st][x - st] > zh + 0.04:
                    sh = -0.26 if st == 1 else -0.14
                    break
            vv = v + sh + (bayer[y & 1][x & 1] - 1.5) * 0.028
            if snow and snow_cols and sbuf[y][x]:
                si = 3 if vv > 0.66 else (2 if vv > 0.48 else (1 if vv > 0.30 else 0))
                set_px(buf, w, x, y, snow_cols[si])
            else:
                ti = 0
                for th in thresholds:
                    if vv >= th:
                        ti += 1
                set_px(buf, w, x, y, needles[ti])

    out = bytearray(buf)
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if buf[(y * w + x) * 4 + 3] == 0:
                if (
                    buf[(y * w + x - 1) * 4 + 3] > 0
                    or buf[(y * w + x + 1) * 4 + 3] > 0
                    or buf[((y - 1) * w + x) * 4 + 3] > 0
                    or buf[((y + 1) * w + x) * 4 + 3] > 0
                ):
                    set_px(out, w, x, y, outline)
    return crop_tight(out, w, h, pad=1)


def render_cypress_spire(w: int, h: int, seed: int = 33) -> tuple[bytearray, int, int]:
    """Renders a crisp Rev 8-matched tall sculpted Mediterranean cypress spire."""
    rng = random.Random(seed)
    buf = bytearray(w * h * 4)
    pal = EVERGREEN_PALETTES["cypress"]
    needles = pal["needles"]
    bark = pal["bark"]
    outline = pal["outline"]
    cx = w * 0.5
    base_y = h - 5
    lx, ly, lz = -0.52, -0.58, 0.63

    # Short slender trunk
    for y in range(int(base_y - h * 0.14), int(base_y + 1)):
        for x in range(int(cx - 3), int(cx + 4)):
            nx = (x - cx) / 3.0
            if abs(nx) <= 1.0:
                bi = min(5, max(0, int((0.52 - nx * 0.40) * 5.2)))
                set_px(buf, w, x, y, bark[bi])

    # Flame-shaped layered cypress clusters
    clusters = [
        (cx - 2, h * 0.78, 0.25, w * 0.30, h * 0.14),
        (cx + 2, h * 0.76, 0.22, w * 0.28, h * 0.14),
        (cx,     h * 0.64, 0.44, w * 0.32, h * 0.15),
        (cx - 1, h * 0.51, 0.58, w * 0.28, h * 0.14),
        (cx + 1, h * 0.38, 0.72, w * 0.24, h * 0.13),
        (cx,     h * 0.26, 0.85, w * 0.18, h * 0.12),
        (cx,     h * 0.15, 0.96, w * 0.11, h * 0.10),
    ]
    zbuf = [[-99.0] * w for _ in range(h)]
    lbuf: list[list[float | None]] = [[None] * w for _ in range(h)]
    cid = [[-1] * w for _ in range(h)]

    for idx, (bx, by, bz, rx, ry) in enumerate(clusters):
        bx += rng.uniform(-1.0, 1.0)
        for y in range(max(2, int(by - ry - 3)), min(h - 3, int(by + ry + 3))):
            for x in range(max(2, int(bx - rx - 3)), min(w - 2, int(bx + rx + 3))):
                nx = (x - bx) / max(1.0, rx)
                ny = (y - by) / max(1.0, ry)
                ang = math.atan2(ny, nx)
                scallop = 0.08 * math.sin(ang * 6 + idx * 2.1 + seed) + 0.04 * math.cos(ang * 11)
                r_eff = math.hypot(nx, ny) / (1.0 + scallop)
                if r_eff > 1.0:
                    continue
                nz = math.sqrt(max(0.02, 1.0 - r_eff * r_eff))
                z = bz + nz * 0.35
                if z <= zbuf[y][x]:
                    continue
                ndotl = max(0.0, nx * lx + ny * ly + nz * lz)
                tuft = math.sin(x * 0.9 - y * 0.6 + idx) * 0.08
                underside = -0.22 * max(0.0, ny)
                zbuf[y][x] = z
                lbuf[y][x] = 0.16 + ndotl * 0.72 + tuft + underside - ((y - h * 0.4) / h) * 0.14
                cid[y][x] = idx

    bayer = ((0, 2), (3, 1))
    thresholds = (0.17, 0.29, 0.42, 0.56, 0.69, 0.83)
    for y in range(2, h - 2):
        for x in range(2, w - 2):
            v = lbuf[y][x]
            if v is None:
                continue
            sh = -0.20 if (cid[y - 1][x - 1] >= 0 and cid[y - 1][x - 1] != cid[y][x] and zbuf[y - 1][x - 1] > zbuf[y][x] + 0.04) else 0.0
            vv = v + sh + (bayer[y & 1][x & 1] - 1.5) * 0.028
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            set_px(buf, w, x, y, needles[ti])

    out = bytearray(buf)
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if buf[(y * w + x) * 4 + 3] == 0:
                if (
                    buf[(y * w + x - 1) * 4 + 3] > 0
                    or buf[(y * w + x + 1) * 4 + 3] > 0
                    or buf[((y - 1) * w + x) * 4 + 3] > 0
                    or buf[((y + 1) * w + x) * 4 + 3] > 0
                ):
                    set_px(out, w, x, y, outline)
    return crop_tight(out, w, h, pad=1)


def compose_nonsym_stand(
    center: tuple[bytearray, int, int],
    left: tuple[bytearray, int, int],
    right: tuple[bytearray, int, int],
    bush: tuple[bytearray, int, int] | None = None,
    w: int = 128,
    h: int = 118,
    l_scale: float = 0.85,
    r_scale: float = 0.80,
) -> tuple[bytearray, int, int]:
    """Composites a non-symmetric 3-tree stand/grove from 3 distinct seeded trees."""
    canvas = bytearray(w * h * 4)
    cb, cw, ch = center
    lb, lw, lh = left
    rb, rw, rh = right

    alpha_composite_onto(canvas, w, h, cb, cw, ch, (w - cw) // 2, 3)

    nlw, nlh = max(8, int(lw * l_scale)), max(8, int(lh * l_scale))
    nrw, nrh = max(8, int(rw * r_scale)), max(8, int(rh * r_scale))
    tl = resize_nearest(lb, lw, lh, nlw, nlh)
    tr = resize_nearest(rb, rw, rh, nrw, nrh)

    inset_l = max(2, (w - int(nlw * 1.72)) // 2)
    inset_r = max(2, (w - int(nrw * 1.72)) // 2 - 1)
    alpha_composite_onto(canvas, w, h, tl, nlw, nlh, inset_l, h - nlh - 2)
    alpha_composite_onto(canvas, w, h, tr, nrw, nrh, w - nrw - inset_r, h - nrh - 5)

    if bush is not None:
        bb, bw, bh = bush
        nbw, nbh = max(8, int(bw * 0.68)), max(8, int(bh * 0.68))
        tb = resize_nearest(bb, bw, bh, nbw, nbh)
        alpha_composite_onto(canvas, w, h, tb, nbw, nbh, (w - nbw) // 2 + 2, h - nbh - 2)
    return crop_tight(canvas, w, h, pad=1)


BROADLEAF_PALETTES: dict[str, dict[str, Any]] = {
    "oak": {
        "outline": (18, 28, 16, 255),
        "bark": [(28, 17, 10, 255), (48, 30, 18, 255), (74, 48, 28, 255), (106, 72, 44, 255), (140, 98, 62, 255), (172, 126, 84, 255)],
        "leaves": [(22, 44, 22, 255), (32, 62, 28, 255), (46, 86, 38, 255), (64, 114, 46, 255), (86, 144, 56, 255), (122, 178, 72, 255), (166, 214, 102, 255)],
    },
    "birch": {
        "outline": (24, 34, 18, 255),
        "bark": [(58, 56, 52, 255), (102, 100, 96, 255), (146, 144, 138, 255), (188, 186, 178, 255), (218, 216, 208, 255), (242, 240, 234, 255)],
        "leaves": [(32, 58, 22, 255), (48, 86, 28, 255), (72, 118, 36, 255), (104, 152, 44, 255), (138, 182, 56, 255), (174, 210, 74, 255), (212, 236, 104, 255)],
    },
    "autumn": {
        "outline": (38, 16, 12, 255),
        "bark": [(28, 16, 10, 255), (48, 28, 18, 255), (74, 46, 28, 255), (104, 68, 42, 255), (138, 94, 58, 255), (168, 120, 78, 255)],
        "leaves": [(84, 24, 18, 255), (122, 38, 22, 255), (162, 58, 26, 255), (198, 90, 32, 255), (226, 128, 40, 255), (244, 174, 60, 255), (255, 220, 106, 255)],
    },
    "maple": {
        "outline": (42, 14, 14, 255),
        "bark": [(28, 16, 12, 255), (48, 28, 20, 255), (74, 44, 30, 255), (104, 64, 44, 255), (136, 88, 60, 255), (166, 114, 80, 255)],
        "leaves": [(78, 16, 18, 255), (118, 24, 22, 255), (160, 38, 26, 255), (198, 62, 30, 255), (228, 98, 36, 255), (248, 148, 52, 255), (255, 202, 88, 255)],
    },
    "blossom": {
        "outline": (46, 22, 38, 255),
        "bark": [(32, 20, 18, 255), (54, 34, 30, 255), (82, 54, 46, 255), (114, 78, 66, 255), (146, 106, 90, 255), (176, 134, 116, 255)],
        "leaves": [(108, 52, 84, 255), (142, 74, 112, 255), (178, 104, 142, 255), (210, 138, 172, 255), (234, 176, 202, 255), (250, 212, 228, 255), (255, 240, 246, 255)],
    },
    "bush": {
        "outline": (16, 28, 16, 255),
        "bark": [(28, 17, 10, 255), (48, 30, 18, 255), (74, 48, 28, 255), (106, 72, 44, 255), (140, 98, 62, 255), (172, 126, 84, 255)],
        "leaves": [(20, 42, 20, 255), (30, 60, 28, 255), (46, 86, 38, 255), (64, 114, 46, 255), (88, 144, 56, 255), (122, 178, 74, 255), (162, 210, 102, 255)],
    },
}


def render_broadleaf_pure(w: int, h: int, pal_key: str, seed: int, style: str = "oak") -> tuple[bytearray, int, int]:
    """Pure-Python Rev 8 broadleaf tree renderer (matching tools/hw-overhaul-atlas-trees.py)."""
    rng = random.Random(seed)
    buf = bytearray(w * h * 4)
    pal = BROADLEAF_PALETTES[pal_key]
    outline = pal["outline"]
    leaves = pal["leaves"]
    cx = w // 2
    base_y = h - 8
    lx, ly, lz = -0.52, -0.58, 0.63

    if style != "bush":
        lean_val = 1.0 if seed % 2 == 0 else -1.0
        tr = max(6.2, w * (0.056 if style == "birch" else 0.068))
        _render_sdf_trunk(buf, w, h, cx, base_y, int(h * 0.39), tr, pal["bark"], seed=seed, lean=lean_val, birch=(style == "birch"))

    if style == "bush":
        boughs = [
            (cx - int(w * 0.23), int(h * 0.62), 0.22, w * 0.22, h * 0.21, 0.46),
            (cx + int(w * 0.23), int(h * 0.62), 0.20, w * 0.22, h * 0.21, 0.46),
            (cx,                 int(h * 0.64), 0.34, w * 0.27, h * 0.21, 0.52),
            (cx - int(w * 0.15), int(h * 0.48), 0.60, w * 0.21, h * 0.20, 0.56),
            (cx + int(w * 0.15), int(h * 0.48), 0.58, w * 0.21, h * 0.20, 0.56),
            (cx,                 int(h * 0.40), 0.86, w * 0.22, h * 0.18, 0.62),
        ]
    elif style == "birch":
        boughs = [
            (cx - int(w * 0.22), int(h * 0.51), 0.22, w * 0.20, h * 0.16, 0.44),
            (cx + int(w * 0.22), int(h * 0.51), 0.20, w * 0.20, h * 0.16, 0.44),
            (cx,                 int(h * 0.53), 0.32, w * 0.24, h * 0.16, 0.48),
            (cx - int(w * 0.22), int(h * 0.37), 0.54, w * 0.21, h * 0.17, 0.54),
            (cx + int(w * 0.22), int(h * 0.37), 0.52, w * 0.21, h * 0.17, 0.54),
            (cx,                 int(h * 0.39), 0.66, w * 0.24, h * 0.18, 0.58),
            (cx - int(w * 0.12), int(h * 0.24), 0.84, w * 0.20, h * 0.15, 0.62),
            (cx + int(w * 0.12), int(h * 0.24), 0.82, w * 0.20, h * 0.15, 0.62),
            (cx,                 int(h * 0.19), 0.96, w * 0.19, h * 0.13, 0.65),
        ]
    else:
        boughs = [
            (cx - int(w * 0.25), int(h * 0.53), 0.18, w * 0.21, h * 0.17, 0.44),
            (cx + int(w * 0.25), int(h * 0.53), 0.16, w * 0.21, h * 0.17, 0.44),
            (cx,                 int(h * 0.55), 0.28, w * 0.25, h * 0.16, 0.46),
            (cx - int(w * 0.24), int(h * 0.39), 0.52, w * 0.22, h * 0.18, 0.54),
            (cx + int(w * 0.24), int(h * 0.39), 0.50, w * 0.22, h * 0.18, 0.54),
            (cx,                 int(h * 0.42), 0.64, w * 0.25, h * 0.18, 0.58),
            (cx - int(w * 0.13), int(h * 0.27), 0.84, w * 0.21, h * 0.16, 0.62),
            (cx + int(w * 0.13), int(h * 0.27), 0.82, w * 0.21, h * 0.16, 0.62),
            (cx,                 int(h * 0.20), 0.98, w * 0.20, h * 0.14, 0.65),
        ]

    # Subtle seed-driven bough jitter so different seeds have organically distinct silhouettes
    jittered = [
        (bx + rng.randint(-3, 3), by + rng.randint(-2, 2), bz, rx * rng.uniform(0.95, 1.05), ry * rng.uniform(0.95, 1.05), rz)
        for (bx, by, bz, rx, ry, rz) in boughs
    ]

    zbuf = [[-999.0] * w for _ in range(h)]
    lbuf: list[list[float | None]] = [[None] * w for _ in range(h)]
    bough_id = [[-1] * w for _ in range(h)]

    for idx, (bx, by, bz, rx, ry, rz) in enumerate(jittered):
        y0, y1 = max(2, int(by - ry - 5)), min(h - 5, int(by + ry + 5))
        x0, x1 = max(2, int(bx - rx - 5)), min(w - 3, int(bx + rx + 5))
        for y in range(y0, y1 + 1):
            for x in range(x0, x1 + 1):
                nx = (x - bx) / max(1.0, rx)
                ny = (y - by) / max(1.0, ry)
                ang = math.atan2(ny, nx)
                scallop = (
                    0.065 * math.sin(ang * 9 + idx * 1.9 + seed)
                    + 0.042 * math.cos(ang * 17 - idx * 2.7)
                    + 0.022 * math.sin(ang * 27 + idx)
                )
                r_eff = math.hypot(nx, ny) / (1.0 + scallop)
                if r_eff > 1.0:
                    continue
                nz = math.sqrt(max(0.0, 1.0 - r_eff * r_eff))
                z = bz + nz * rz
                if z <= zbuf[y][x]:
                    continue
                bump_x = math.sin(x * 0.78 + y * 0.30 + idx) * 0.15
                bump_y = math.cos(y * 0.78 - x * 0.28 + idx * 1.3) * 0.15
                nnx, nny, nnz = nx + bump_x, ny + bump_y, nz
                nlen = math.sqrt(nnx * nnx + nny * nny + nnz * nnz) or 1.0
                ndotl = max(0.0, (nnx * lx + nny * ly + nnz * lz) / nlen)
                g_bias = -((x - cx) / (w * 0.5)) * 0.07 - ((y - h * 0.36) / (h * 0.45)) * 0.20
                underside = -0.20 * max(0.0, ny * 0.82 + nx * 0.15)
                rim_ao = -0.10 if (r_eff > 0.86 and (ny > 0.12 or nx > 0.30)) else 0.0
                sun_rim = 0.10 if (r_eff > 0.68 and (nx * lx + ny * ly) > 0.45) else 0.0
                zbuf[y][x] = z
                lbuf[y][x] = 0.16 + ndotl * 0.74 + g_bias + underside + rim_ao + sun_rim
                bough_id[y][x] = idx

    sh_d = [[0.0] * w for _ in range(h)]
    for y in range(3, h - 3):
        for x in range(3, w - 3):
            bid = bough_id[y][x]
            if bid < 0:
                continue
            zh = zbuf[y][x]
            for step in (1, 2, 3):
                sx, sy = x - step, y - step
                if bough_id[sy][sx] >= 0 and bough_id[sy][sx] != bid and zbuf[sy][sx] > zh + 0.05:
                    sh_d[y][x] = min(sh_d[y][x], -0.28 if step == 1 else (-0.18 if step == 2 else -0.10))
                    break

    bayer = ((0, 2), (3, 1))
    thresholds = (0.18, 0.30, 0.43, 0.56, 0.69, 0.83)
    for y in range(h):
        for x in range(w):
            v = lbuf[y][x]
            if v is None:
                continue
            vv = (v + sh_d[y][x]) + (bayer[y & 1][x & 1] - 1.5) * 0.028
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            set_px(buf, w, x, y, leaves[ti])

    out = bytearray(buf)
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if buf[(y * w + x) * 4 + 3] == 0:
                if (
                    buf[(y * w + x - 1) * 4 + 3] > 0
                    or buf[(y * w + x + 1) * 4 + 3] > 0
                    or buf[((y - 1) * w + x) * 4 + 3] > 0
                    or buf[((y + 1) * w + x) * 4 + 3] > 0
                ):
                    set_px(out, w, x, y, outline)
    return out, w, h


# ---------------------------------------------------------------------------
# Genre Processing Pipeline
# ---------------------------------------------------------------------------

def build_custom_replacements_cache() -> dict[tuple[str, str], tuple[bytearray, int, int, float | None, float | None]]:
    """Pre-generates shared studio-grade evergreen, road, lava, bridge, and grove assets."""
    cache: dict[tuple[str, str], tuple[bytearray, int, int, float | None, float | None]] = {}

    # Genre-authentic roads across contemporary, scifi, postApoc
    for g in ("contemporary", "scifi", "postApoc"):
        for slug in ROAD_SLUGS:
            cache[(g, slug)] = (render_genre_road_tile(g, slug), 64, 64, 0.5, 0.9688)

    # Weak tiles: lava deep & cavern rock bridges
    lava_deep = render_lava_deep_tile()
    cache[("dungeon", "d06-lava-deep")] = (lava_deep, 64, 64, 0.5, 0.5)
    cache[("cavern", "c29-rock-bridge-h")] = (render_rock_bridge_tile(vertical=False), 64, 64, 0.5, 0.5)
    cache[("cavern", "c30-rock-bridge-v")] = (render_rock_bridge_tile(vertical=True), 64, 64, 0.5, 0.5)

    # Cavern mushrooms & small crystal clusters
    for slug, kind in (
        ("c44-mushroom-teal", "teal"),
        ("c44b-mushroom-violet", "violet"),
        ("c44c-mushroom-amber", "amber"),
    ):
        cache[("cavern", slug)] = (repaint_cavern_mushroom(51, 45, kind), 51, 45, 0.5, 0.88)
    for slug, kind in (
        ("c37-crystal-cyan", "cyan"),
        ("c37b-crystal-amethyst", "amethyst"),
        ("c37c-crystal-amber", "amber"),
        ("c37d-crystal-ruby", "ruby"),
    ):
        buf = repaint_small_crystal_cluster(39, 42, kind)
        cbuf, cw, ch = crop_tight(buf, 39, 42, pad=1)
        cache[("cavern", slug)] = (cbuf, cw, ch, 0.5, 0.88)

    # Cohesive Rev 8-harmonized evergreens across all 5 exterior genres
    pine_std = render_evergreen_pine(60, 96, "pine", seed=41, snow=False)
    pine_post = render_evergreen_pine(60, 96, "postapoc_pine", seed=43, snow=False)
    pine_scifi = render_evergreen_pine(60, 96, "scifi_pine", seed=47, snow=False)
    for g in ("fantasy", "historical", "contemporary"):
        cache[(g, "41-pine-tree")] = (*pine_std, 0.5, 0.96)
    cache[("postApoc", "41-pine-tree")] = (*pine_post, 0.5, 0.96)
    cache[("scifi", "41-pine-tree")] = (*pine_scifi, 0.5, 0.96)

    snow_pine = render_evergreen_pine(64, 96, "snow_pine", seed=53, snow=True)
    cypress = render_cypress_spire(44, 98, seed=61)
    cache[("fantasy", "n03-snow-pine")] = (*snow_pine, 0.5, 0.96)
    cache[("fantasy", "n04-cypress-spire")] = (*cypress, 0.5, 0.96)

    # Non-symmetric 3-tree evergreen stands
    pine_l = render_evergreen_pine(60, 96, "pine", seed=141, snow=False)
    pine_r = render_evergreen_pine(60, 96, "pine", seed=241, snow=False)
    cache[("fantasy", "n56-pine-stand")] = (*compose_nonsym_stand(pine_std, pine_l, pine_r, w=118, h=110), 0.5, 0.96)

    sp_l = render_evergreen_pine(64, 96, "snow_pine", seed=153, snow=True)
    sp_r = render_evergreen_pine(64, 96, "snow_pine", seed=253, snow=True)
    cache[("fantasy", "n57-snow-pine-stand")] = (*compose_nonsym_stand(snow_pine, sp_l, sp_r, w=122, h=110), 0.5, 0.96)

    cy_l = render_cypress_spire(44, 98, seed=161)
    cy_r = render_cypress_spire(44, 98, seed=261)
    cache[("fantasy", "n62-cypress-orchard")] = (*compose_nonsym_stand(cypress, cy_l, cy_r, w=112, h=110), 0.5, 0.96)

    # Non-symmetric Rev 8 broadleaf groves (matching fixed tools/hw-overhaul-atlas-trees.py)
    ancient_oak = render_broadleaf_pure(136, 140, "oak", seed=19, style="oak")
    oak_l = render_broadleaf_pure(128, 136, "oak", seed=12, style="oak")
    oak_r = render_broadleaf_pure(128, 136, "oak", seed=113, style="oak")
    bush = render_broadleaf_pure(96, 78, "bush", seed=73, style="bush")
    bush_l = render_broadleaf_pure(96, 78, "bush", seed=173, style="bush")
    bush_r = render_broadleaf_pure(96, 78, "bush", seed=181, style="bush")
    cache[("fantasy", "n55-oak-grove")] = (*compose_nonsym_stand(ancient_oak, oak_l, oak_r, bush=bush, w=184, h=156), 0.5, 0.96)
    cache[("fantasy", "n63-woodland-thicket")] = (*compose_nonsym_stand(bush, bush_l, bush_r, bush=None, w=146, h=92), 0.5, 0.90)

    autumn = render_broadleaf_pure(128, 136, "autumn", seed=23, style="oak")
    maple = render_broadleaf_pure(128, 136, "maple", seed=29, style="oak")
    autumn_r = render_broadleaf_pure(128, 136, "autumn", seed=127, style="oak")
    cache[("fantasy", "n59-autumn-grove")] = (*compose_nonsym_stand(autumn, maple, autumn_r, bush=None, w=184, h=156), 0.5, 0.96)

    blossom = render_broadleaf_pure(128, 136, "blossom", seed=38, style="oak")
    blossom_l = render_broadleaf_pure(128, 136, "blossom", seed=139, style="oak")
    blossom_r = render_broadleaf_pure(128, 136, "blossom", seed=149, style="oak")
    cache[("fantasy", "n60-blossom-grove")] = (*compose_nonsym_stand(blossom, blossom_l, blossom_r, bush=None, w=184, h=156), 0.5, 0.96)

    birch = render_broadleaf_pure(124, 134, "birch", seed=41, style="birch")
    birch_l = render_broadleaf_pure(124, 134, "birch", seed=157, style="birch")
    birch_r = render_broadleaf_pure(124, 134, "birch", seed=167, style="birch")
    cache[("fantasy", "n58-birch-thicket")] = (*compose_nonsym_stand(birch, birch_l, birch_r, bush=bush, w=178, h=148), 0.5, 0.95)

    return cache


def shelf_pack_temp(sprites: list[dict[str, Any]], buffers: list[tuple[bytearray, int, int]], max_w: int = 3072) -> tuple[int, int, list[tuple[int, int]]]:
    """Quick temporary shelf pack (repack-pixel-atlases.py performs final canonical MaxRects packing)."""
    pad = 4
    order = sorted(range(len(sprites)), key=lambda i: (-buffers[i][2], -buffers[i][1]))
    cx, cy, rh = pad, pad, 0
    pos: list[tuple[int, int]] = [(0, 0)] * len(sprites)
    used_w = pad * 2
    for idx in order:
        _, sw, sh = buffers[idx]
        if cx + sw + pad > max_w:
            cx = pad
            cy += rh + pad
            rh = 0
        pos[idx] = (cx, cy)
        used_w = max(used_w, cx + sw + pad)
        cx += sw + pad
        rh = max(rh, sh)
    used_h = cy + rh + pad
    if used_w & 1:
        used_w += 1
    if used_h & 1:
        used_h += 1
    return used_w, used_h, pos


def process_genre(
    genre: str,
    custom_cache: dict[tuple[str, str], tuple[bytearray, int, int, float | None, float | None]],
    dry_run: bool = False,
) -> dict[str, Any]:
    json_path = PUBLIC_DIR / f"{genre}_atlas.json"
    manifest = json.loads(json_path.read_text(encoding="utf-8"))
    sprites: list[dict[str, Any]] = manifest["sprites"]
    page_files: list[str] = manifest.get("pages") or [manifest["atlasImage"]]
    page_buffers = [decode_rgba(PUBLIC_DIR / pf) for pf in page_files]

    stats: dict[str, Any] = {
        "genre": genre,
        "count": len(sprites),
        "semi2_before": 0,
        "semi2_after": 0,
        "genb_before": 0,
        "genb_after": 0,
        "slabs_stripped": 0,
        "custom_repainted": 0,
        "quantized_outlined": 0,
    }

    extracted: list[tuple[bytearray, int, int]] = []
    genb_jobs: list[tuple[int, bytearray, int, int]] = []
    lava_deep_buf = custom_cache[("dungeon", "d06-lava-deep")][0]

    for idx, s in enumerate(sprites):
        p_idx = int(s.get("page", 0))
        pw, _, raw = page_buffers[p_idx]
        w, h = int(s["w"]), int(s["h"])
        buf = extract_rgba(raw, pw, int(s["x"]), int(s["y"]), w, h)
        slug = str(s["slug"])
        non_dec = not is_decal_or_overlay(s)

        n_vis, n_semi, n_cols = audit_rgba(buf)
        semi_ratio = n_semi / max(1, n_vis)
        if non_dec and semi_ratio >= 0.02:
            stats["semi2_before"] += 1
        was_gen_b = non_dec and (semi_ratio >= 0.02 or is_gen_b_slug(genre, slug)) and n_cols > 96
        if was_gen_b:
            stats["genb_before"] += 1

        # Step 1: Custom repainted assets (roads, lava, rock bridges, crystals, biolum tree, evergreens, groves)
        if (genre, slug) in custom_cache:
            cbuf, cw, ch, ax, ay = custom_cache[(genre, slug)]
            buf = bytearray(cbuf)
            w, h = cw, ch
            if ax is not None:
                s["anchorX"] = ax
            if ay is not None:
                s["anchorY"] = ay
            stats["custom_repainted"] += 1
            extracted.append((buf, w, h))
            continue

        if genre == "dungeon" and slug in ("d07-lava-bank-n", "d08-lava-bank-s", "d09-lava-bank-w", "d10-lava-bank-e"):
            buf = harmonize_lava_bank(buf, lava_deep_buf)
            stats["custom_repainted"] += 1
            extracted.append((buf, w, h))
            continue

        if genre == "cavern" and slug in (
            "c55-giant-crystal-spire-cyan",
            "c56-giant-crystal-spire-amethyst",
            "c57-giant-crystal-spire-amber",
        ):
            kind = "cyan" if "cyan" in slug else ("amethyst" if "amethyst" in slug else "amber")
            buf = repaint_giant_crystal_spire(buf, w, h, kind)
            stats["custom_repainted"] += 1
            extracted.append((buf, w, h))
            continue

        if genre == "cavern" and slug == "c61-biolum-tree-teal":
            buf = repaint_biolum_tree(buf, w, h)
            stats["custom_repainted"] += 1
            extracted.append((buf, w, h))
            continue

        # Step 2: Crisp binary alpha thresholding on all non-decal sprites
        if non_dec:
            clean_crisp_alpha(buf)

        # Step 3: Surgical baked ground slab stripping
        buf, w, h, slab_changed = strip_ground_slab(genre, slug, buf, w, h)
        if slab_changed:
            stats["slabs_stripped"] += 1
            s["anchorX"] = 0.5
            s["anchorY"] = 0.92 if genre != "dungeon" else 0.88

        # Step 4: Queue Gen B soft-3D sprites for parallel palette quantization + 1px dark tinted outline
        if was_gen_b:
            genb_jobs.append((idx, buf, w, h))
            extracted.append((buf, w, h))  # placeholder overwritten below
        else:
            extracted.append((buf, w, h))

    # Execute Gen B ImageMagick quantization + 1px outline in parallel
    if genb_jobs:
        with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
            futs = {pool.submit(quantize_gen_b_sprite, b, w, h): i for (i, b, w, h) in genb_jobs}
            for fut in concurrent.futures.as_completed(futs):
                idx = futs[fut]
                qbuf, qw, qh = fut.result()
                extracted[idx] = (qbuf, qw, qh)
                stats["quantized_outlined"] += 1

    # Post-pass audit
    for idx, s in enumerate(sprites):
        buf, w, h = extracted[idx]
        non_dec = not is_decal_or_overlay(s)
        n_vis, n_semi, n_cols = audit_rgba(buf)
        semi_ratio = n_semi / max(1, n_vis)
        if non_dec and semi_ratio >= 0.02:
            stats["semi2_after"] += 1
        if non_dec and is_gen_b_slug(genre, str(s["slug"])) and n_cols > 96:
            stats["genb_after"] += 1
        s["w"] = w
        s["h"] = h

    if not dry_run:
        # Write temporary clean single-page sheet(s) so repack-pixel-atlases.py packs canonically
        if len(page_files) > 1:
            # Keep existing page partition so temp sheet stays comfortably under 4096x4096
            pages_items: list[list[int]] = [[] for _ in page_files]
            for idx, s in enumerate(sprites):
                pages_items[int(s.get("page", 0))].append(idx)
            new_w = 0
            new_h = 0
            page_layouts: list[tuple[int, int, list[tuple[int, int]], list[int]]] = []
            for p_idxs in pages_items:
                sub_s = [sprites[i] for i in p_idxs]
                sub_b = [extracted[i] for i in p_idxs]
                pw, ph, ppos = shelf_pack_temp(sub_s, sub_b, max_w=3072)
                new_w = max(new_w, pw)
                new_h = max(new_h, ph)
                page_layouts.append((pw, ph, ppos, p_idxs))
            for p_idx, (_, _, ppos, p_idxs) in enumerate(page_layouts):
                canvas = bytearray(new_w * new_h * 4)
                for local_i, sprite_i in enumerate(p_idxs):
                    nx, ny = ppos[local_i]
                    sb, sw, sh = extracted[sprite_i]
                    blit_rgba(canvas, new_w, sb, nx, ny, sw, sh)
                    sprites[sprite_i]["x"] = nx
                    sprites[sprite_i]["y"] = ny
                    sprites[sprite_i]["page"] = p_idx
                encode_lossless_webp(new_w, new_h, canvas, PUBLIC_DIR / page_files[p_idx])
            manifest["width"] = new_w
            manifest["height"] = new_h
        else:
            new_w, new_h, pos = shelf_pack_temp(sprites, extracted, max_w=3072)
            canvas = bytearray(new_w * new_h * 4)
            for idx, (nx, ny) in enumerate(pos):
                sb, sw, sh = extracted[idx]
                blit_rgba(canvas, new_w, sb, nx, ny, sw, sh)
                sprites[idx]["x"] = nx
                sprites[idx]["y"] = ny
            encode_lossless_webp(new_w, new_h, canvas, PUBLIC_DIR / page_files[0])
            manifest["width"] = new_w
            manifest["height"] = new_h

        json_path.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")

    return stats


def main() -> None:
    parser = argparse.ArgumentParser(description="Wave 3 v4.5 Crisp-Studio Sprite Bible Unification Pass.")
    parser.add_argument("--dry-run", action="store_true", help="Audit & simulate without writing files.")
    parser.add_argument("--genre", choices=GENRES, help="Process only a single genre.")
    args = parser.parse_args()

    if shutil.which("magick") is None:
        print("ERROR: ImageMagick `magick` binary not found in PATH.", file=sys.stderr)
        sys.exit(1)

    print("Building cohesive studio roads, lava, bridges, crystals, evergreens & non-symmetric groves...")
    custom_cache = build_custom_replacements_cache()

    target_genres = (args.genre,) if args.genre else GENRES
    results: list[dict[str, Any]] = []
    for g in target_genres:
        print(f"Processing {g}...")
        results.append(process_genre(g, custom_cache, dry_run=args.dry_run))

    print(
        f"\n{'Genre':<13} {'Sprites':>7} {'Semi>=2%':>12} {'GenB>96col':>14} "
        f"{'Quant+OL':>9} {'Slabs':>6} {'Repaint':>8}"
    )
    print("-" * 78)
    t_sp = t_sb = t_sa = t_gb = t_ga = t_qo = t_sl = t_rp = 0
    for r in results:
        t_sp += r["count"]
        t_sb += r["semi2_before"]
        t_sa += r["semi2_after"]
        t_gb += r["genb_before"]
        t_ga += r["genb_after"]
        t_qo += r["quantized_outlined"]
        t_sl += r["slabs_stripped"]
        t_rp += r["custom_repainted"]
        print(
            f"{r['genre']:<13} {r['count']:>7} "
            f"{r['semi2_before']:>4} -> {r['semi2_after']:<4} "
            f"{r['genb_before']:>5} -> {r['genb_after']:<5} "
            f"{r['quantized_outlined']:>9} {r['slabs_stripped']:>6} {r['custom_repainted']:>8}"
        )
    print("-" * 78)
    print(
        f"{'TOTAL':<13} {t_sp:>7} "
        f"{t_sb:>4} -> {t_sa:<4} "
        f"{t_gb:>5} -> {t_ga:<5} "
        f"{t_qo:>9} {t_sl:>6} {t_rp:>8}"
    )


if __name__ == "__main__":
    main()
