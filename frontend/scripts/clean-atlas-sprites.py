#!/usr/bin/env python3
"""
HearthWrite Pixel Atlas Sprite Cleaner & Restorer (`frontend/scripts/clean-atlas-sprites.py`)
=============================================================================================
Uses ONLY Python stdlib + ImageMagick (`/usr/bin/magick`) — zero external pip dependencies.

Performs two surgical pixel-quality upgrades across all 8 HearthWrite pixel sprite atlases
in `frontend/public/atlas-pixel-atlases/`:

  1. Surgically restores the 12 sprites damaged by Wave 3's naive corner flood-fill directly
     from pre-Wave-3 git commit `3a32393ab`:
       - `postApoc/p20-vault-bunker`
       - `postApoc/p22-ruined-skyscraper`
       - `postApoc/p24-crashed-airliner`
       - `interiors/i70-modern-sofa`
       - `dungeon/d101-stone-golem-dormant` (and all 7 directional variants: e, n, ne, nw, se, sw, w)
     while preserving 100% of genuinely improved Wave 3 assets (genre-authentic roads,
     basalt lava & banks, carved cavern rock bridges, faceted crystals, biolum tree/mushrooms,
     Rev 8 evergreens, and non-symmetric broadleaf groves).

  2. Applies a true edge-preserving pixel-art despeckle & clean-cluster polish across all
     eligible hero buildings, vehicles, and props in all 8 genres (skipping ground tiles,
     decals, roads, water, nature/evergreens, FX overlays, and Wave 3 custom-repainted tiles):
       - Pass C (pre/post): Crisp binary alpha (`alpha < 128 -> 0`, `>= 128 -> 255`) with
         zeroed RGB on transparent pixels (0% semi-alpha halo fringes on non-decal sprites).
       - Pass A1 (Isolated 1px Speckle Removal): Interior opaque pixels (all 8 neighbors
         opaque, protecting 1px exterior silhouettes and thin masts) whose 8 neighbors form a
         tight cluster (`>= 6` within channel spread `<= 32` of median), center deviates
         strongly (`RGB distance >= 28`), `0` neighbors match center (protecting 1px lines,
         mullions, and corners), and center is not a bright saturated emissive pixel.
       - Pass A2 (Isolated 2px Speckle Pair Removal): Strictly isolated 2-pixel noise pairs
         completely enclosed by a flat opaque interior perimeter (`>= len(perim) - 1` within
         spread `<= 28`, `0` perimeter pixels matching the pair, `RGB distance >= 32`), with
         emissive light protection.
       - Pass B (Gentle Micro-Cluster Consolidation + Subtle Clarity): Two light passes of
         edge-preserving selective bilateral smoothing (strictly preserving edges with
         `RGB delta >= 26`, only consolidating flat/noisy patches with `>= 3` similar
         neighbors) followed by crisp `+6%` saturation and mild S-curve highlight/shadow
         separation.

Run `--verify-only` to generate 3x side-by-side Before vs After visual QA boards in
`/tmp/clean_verify/` before modifying atlas sheets, or run normally to update all sheets
(followed by `repack-pixel-atlases.py` and `build-atlas-mobile-sheets.py`).
"""

from __future__ import annotations

import argparse
import concurrent.futures
import json
import math
import os
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[2]
PUBLIC_DIR = REPO_ROOT / "frontend" / "public" / "atlas-pixel-atlases"
VERIFY_DIR = Path("/tmp/clean_verify")
RESTORE_COMMIT = "3a32393ab"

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

# Exact 12 Wave-3-mangled sprites to restore cleanly from commit 3a32393ab
RESTORE_TARGETS: dict[str, frozenset[str]] = {
    "postApoc": frozenset(
        {
            "p20-vault-bunker",
            "p22-ruined-skyscraper",
            "p24-crashed-airliner",
        }
    ),
    "interiors": frozenset(
        {
            "i70-modern-sofa",
        }
    ),
    "dungeon": frozenset(
        {
            "d101-stone-golem-dormant",
            "d101-stone-golem-dormant-e",
            "d101-stone-golem-dormant-n",
            "d101-stone-golem-dormant-ne",
            "d101-stone-golem-dormant-nw",
            "d101-stone-golem-dormant-se",
            "d101-stone-golem-dormant-sw",
            "d101-stone-golem-dormant-w",
        }
    ),
}

# Wave 3 custom-repainted hero sprites to preserve verbatim (skip denoising)
WAVE3_CUSTOM_HEROES: dict[str, frozenset[str]] = {
    "cavern": frozenset(
        {
            "c37-crystal-cyan",
            "c37b-crystal-amethyst",
            "c37c-crystal-amber",
            "c37d-crystal-ruby",
            "c44-mushroom-teal",
            "c44b-mushroom-violet",
            "c44c-mushroom-amber",
            "c55-giant-crystal-spire-cyan",
            "c56-giant-crystal-spire-amethyst",
            "c57-giant-crystal-spire-amber",
            "c61-biolum-tree-teal",
        }
    ),
}

# Flat overlays, decals, water/FX tiles that should NOT be denoised or hard-alpha-thresholded
SKIP_SLUG_KEYWORDS: tuple[str, ...] = (
    "dec-",
    "mist",
    "fog",
    "glow",
    "ripple",
    "aura",
    "light-beam",
    "lighting",
    "rune-circle",
    "spiderweb",
    "waterfall-pool",
    "lily-pool",
    "rug-",
)

# Precomputed mild S-curve LUT for crisp highlight/shadow separation without clipping
SCURVE_LUT: tuple[int, ...] = tuple(
    max(
        0,
        min(
            255,
            int(
                ((v / 255.0) - 0.018 * math.sin(2.0 * math.pi * (v / 255.0))) * 255.0
                + 0.5
            ),
        ),
    )
    for v in range(256)
)


# ---------------------------------------------------------------------------
# ImageMagick & RGBA Buffer Primitives
# ---------------------------------------------------------------------------

def decode_rgba_path(img_path: Path) -> tuple[int, int, bytes]:
    dims = subprocess.check_output(
        ["magick", "identify", "-format", "%w %h", str(img_path)],
        text=True,
    ).strip().split()
    w, h = int(dims[0]), int(dims[1])
    raw = subprocess.check_output(
        ["magick", str(img_path), "-alpha", "on", "-depth", "8", "RGBA:-"]
    )
    if len(raw) != w * h * 4:
        raise RuntimeError(f"RGBA decode mismatch for {img_path}: {len(raw)} != {w * h * 4}")
    return w, h, raw


def decode_rgba_bytes(webp_bytes: bytes) -> tuple[int, int, bytes]:
    with tempfile.NamedTemporaryFile(suffix=".webp") as tf:
        tf.write(webp_bytes)
        tf.flush()
        return decode_rgba_path(Path(tf.name))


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


def extract_rgba(raw: bytes, sheet_w: int, x: int, y: int, w: int, h: int) -> bytearray:
    out = bytearray(w * h * 4)
    rs = sheet_w * 4
    wb = w * 4
    for row in range(h):
        so = (y + row) * rs + x * 4
        out[row * wb : (row + 1) * wb] = raw[so : so + wb]
    return out


def blit_rgba(canvas: bytearray, cw: int, buf: bytes | bytearray, x: int, y: int, w: int, h: int) -> None:
    rs = cw * 4
    wb = w * 4
    for row in range(h):
        do = (y + row) * rs + x * 4
        canvas[do : do + wb] = buf[row * wb : (row + 1) * wb]


def crop_tight_opaque(buf: bytearray, w: int, h: int, pad: int = 0) -> tuple[bytearray, int, int]:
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


def is_decal_or_skip_sprite(genre: str, sprite: dict[str, Any]) -> bool:
    """Returns True if sprite should be skipped (ground tile, road, water, decal, nature, FX, or Wave 3 custom)."""
    cat = str(sprite.get("category", "")).lower()
    slug = str(sprite.get("slug", "")).lower()
    if cat in ("core", "decals", "nature"):
        return True
    if slug in WAVE3_CUSTOM_HEROES.get(genre, frozenset()):
        return True
    if any(kw in slug for kw in SKIP_SLUG_KEYWORDS):
        return True
    # Also skip foliage category sprites (Rev 8 harmonized bushes/mushrooms/groves)
    if str(sprite.get("shadowKind", "")) == "foliage":
        return True
    return False


def count_semi_alpha(buf: bytes | bytearray) -> int:
    semi = 0
    for i in range(3, len(buf), 4):
        a = buf[i]
        if 0 < a < 255:
            semi += 1
    return semi


# ---------------------------------------------------------------------------
# Step 1: Load Clean Pre-Wave-3 Pixels for the 12 Restored Sprites
# ---------------------------------------------------------------------------

def load_restored_sprites_from_git(commit: str = RESTORE_COMMIT) -> dict[tuple[str, str], tuple[bytearray, int, int, float, float]]:
    """Extracts the 12 pre-Wave-3 sprites directly from git commit `3a32393ab`,
    applies crisp binary alpha thresholding and tight opaque cropping so there are
    zero baked-shadow halos or clipped limbs."""
    restored: dict[tuple[str, str], tuple[bytearray, int, int, float, float]] = {}
    for genre, target_slugs in RESTORE_TARGETS.items():
        manifest_bytes = subprocess.check_output(
            ["git", "show", f"{commit}:frontend/public/atlas-pixel-atlases/{genre}_atlas.json"],
            cwd=REPO_ROOT,
        )
        manifest = json.loads(manifest_bytes.decode("utf-8"))
        page_files: list[str] = manifest.get("pages") or [manifest["atlasImage"]]
        page_buffers: list[tuple[int, int, bytes]] = []
        for pf in page_files:
            webp_bytes = subprocess.check_output(
                ["git", "show", f"{commit}:frontend/public/atlas-pixel-atlases/{pf}"],
                cwd=REPO_ROOT,
            )
            page_buffers.append(decode_rgba_bytes(webp_bytes))

        by_slug = {str(s["slug"]): s for s in manifest["sprites"]}
        for slug in sorted(target_slugs):
            if slug not in by_slug:
                raise RuntimeError(f"Missing {genre}/{slug} in git commit {commit}")
            s = by_slug[slug]
            pw, _, praw = page_buffers[int(s.get("page", 0))]
            w, h = int(s["w"]), int(s["h"])
            buf = extract_rgba(praw, pw, int(s["x"]), int(s["y"]), w, h)

            # Crisp binary alpha (removes soft drop-shadow halos while keeping 100% of solid sprite pixels)
            for i in range(0, len(buf), 4):
                a = buf[i + 3]
                if a < 128:
                    buf[i] = 0
                    buf[i + 1] = 0
                    buf[i + 2] = 0
                    buf[i + 3] = 0
                elif a < 255:
                    buf[i + 3] = 255

            cbuf, cw, ch = crop_tight_opaque(buf, w, h, pad=0)
            ax = float(s.get("anchorX", 0.5))
            ay = float(s.get("anchorY", 0.85))
            if ax > 1.0:
                ax = round(max(0.0, min(1.0, ax / max(1, w))), 4)
            if ay > 1.0:
                ay = round(max(0.0, min(1.0, ay / max(1, h))), 4)
            restored[(genre, slug)] = (cbuf, cw, ch, ax, ay)
    return restored


# ---------------------------------------------------------------------------
# Step 2: True Edge-Preserving Pixel-Art Despeckle & Clean-Cluster Polish
# ---------------------------------------------------------------------------

def clean_sprite_rgba(
    raw_bytes: bytes,
    w: int,
    h: int,
) -> tuple[bytes, int, int, int]:
    """Runs Pass C (crisp alpha) + Pass A1 (isolated 1px speckle removal) +
    Pass A2 (isolated 2px speckle pair removal) + Pass B (edge-preserving
    micro-cluster bilateral consolidation + gentle saturation/contrast polish).

    Returns `(cleaned_rgba_bytes, speckles_1px, speckles_2px, semi_alpha_removed)`.
    """
    buf = bytearray(raw_bytes)
    n = w * h
    semi_removed = 0

    # Pass C: Clean crisp binary alpha & zero RGB on transparent pixels
    for i in range(0, n * 4, 4):
        a = buf[i + 3]
        if a == 0:
            if buf[i] or buf[i + 1] or buf[i + 2]:
                buf[i] = 0
                buf[i + 1] = 0
                buf[i + 2] = 0
        elif a < 128:
            buf[i] = 0
            buf[i + 1] = 0
            buf[i + 2] = 0
            buf[i + 3] = 0
            semi_removed += 1
        elif a < 255:
            buf[i + 3] = 255
            semi_removed += 1

    if w < 5 or h < 5:
        return bytes(buf), 0, 0, semi_removed

    R = [buf[i * 4] for i in range(n)]
    G = [buf[i * 4 + 1] for i in range(n)]
    B = [buf[i * 4 + 2] for i in range(n)]
    A = [buf[i * 4 + 3] for i in range(n)]

    # Interior mask: center + all 8 neighbors strictly opaque (protects exterior 1px outlines & masts)
    interior = [False] * n
    for y in range(1, h - 1):
        row = y * w
        for x in range(1, w - 1):
            idx = row + x
            if (
                A[idx] == 255
                and A[idx - w - 1] == 255
                and A[idx - w] == 255
                and A[idx - w + 1] == 255
                and A[idx - 1] == 255
                and A[idx + 1] == 255
                and A[idx + w - 1] == 255
                and A[idx + w] == 255
                and A[idx + w + 1] == 255
            ):
                interior[idx] = True

    speckles_1px = 0
    speckles_2px = 0

    # Pass A1: Isolated 1px speckle removal (up to 2 passes)
    for _ in range(2):
        nR = R[:]
        nG = G[:]
        nB = B[:]
        changed = 0
        for y in range(1, h - 1):
            row = y * w
            for x in range(1, w - 1):
                idx = row + x
                if not interior[idx]:
                    continue
                k0 = idx - w - 1
                k1 = idx - w
                k2 = idx - w + 1
                k3 = idx - 1
                k4 = idx + 1
                k5 = idx + w - 1
                k6 = idx + w
                k7 = idx + w + 1
                n_idxs = (k0, k1, k2, k3, k4, k5, k6, k7)

                rs = sorted((R[k0], R[k1], R[k2], R[k3], R[k4], R[k5], R[k6], R[k7]))
                gs = sorted((G[k0], G[k1], G[k2], G[k3], G[k4], G[k5], G[k6], G[k7]))
                bs = sorted((B[k0], B[k1], B[k2], B[k3], B[k4], B[k5], B[k6], B[k7]))
                mr = (rs[3] + rs[4]) >> 1
                mg = (gs[3] + gs[4]) >> 1
                mb = (bs[3] + bs[4]) >> 1

                cr = R[idx]
                cg = G[idx]
                cb = B[idx]
                dr = cr - mr
                dg = cg - mg
                db = cb - mb
                if dr * dr + dg * dg + db * db < 784:  # < 28^2
                    continue

                # Protect bright saturated 1px emissive lights / lanterns / gems
                chroma = max(cr, cg, cb) - min(cr, cg, cb)
                c_luma = 0.299 * cr + 0.587 * cg + 0.114 * cb
                m_luma = 0.299 * mr + 0.587 * mg + 0.114 * mb
                if chroma >= 65 and c_luma > m_luma + 35.0:
                    continue

                in_cluster = 0
                near_center = 0
                for k in n_idxs:
                    kr = R[k]
                    kg = G[k]
                    kb = B[k]
                    if abs(kr - mr) <= 32 and abs(kg - mg) <= 32 and abs(kb - mb) <= 32:
                        in_cluster += 1
                    cdr = kr - cr
                    cdg = kg - cg
                    cdb = kb - cb
                    if cdr * cdr + cdg * cdg + cdb * cdb <= 900:  # <= 30^2
                        near_center += 1

                # Strict line/feature guard: zero neighbors close to center + >=6 in tight cluster
                if in_cluster >= 6 and near_center == 0:
                    nR[idx] = mr
                    nG[idx] = mg
                    nB[idx] = mb
                    changed += 1
        R, G, B = nR, nG, nB
        speckles_1px += changed
        if changed == 0:
            break

    # Pass A2: Strictly isolated 2px noise pairs completely surrounded by a uniform interior surface
    if w >= 32 and h >= 32:
        nR = R[:]
        nG = G[:]
        nB = B[:]
        pair_dirs = ((1, 0), (0, 1), (1, 1), (-1, 1))
        for y in range(2, h - 2):
            for x in range(2, w - 2):
                idx1 = y * w + x
                if not interior[idx1]:
                    continue
                r1 = R[idx1]
                g1 = G[idx1]
                b1 = B[idx1]
                # Fast pre-filter: pixel must differ noticeably from at least one 4-neighbor
                if (
                    abs(r1 - R[idx1 - 1]) + abs(g1 - G[idx1 - 1]) + abs(b1 - B[idx1 - 1]) < 36
                    and abs(r1 - R[idx1 + 1]) + abs(g1 - G[idx1 + 1]) + abs(b1 - B[idx1 + 1]) < 36
                    and abs(r1 - R[idx1 - w]) + abs(g1 - G[idx1 - w]) + abs(b1 - B[idx1 - w]) < 36
                    and abs(r1 - R[idx1 + w]) + abs(g1 - G[idx1 + w]) + abs(b1 - B[idx1 + w]) < 36
                ):
                    continue
                for dx, dy in pair_dirs:
                    x2 = x + dx
                    y2 = y + dy
                    if not (2 <= x2 < w - 2 and 2 <= y2 < h - 2):
                        continue
                    idx2 = y2 * w + x2
                    if not interior[idx2]:
                        continue
                    perim: list[int] = []
                    seen = {idx1, idx2}
                    all_opaque = True
                    for px, py in ((x, y), (x2, y2)):
                        for oy in (-1, 0, 1):
                            prow = (py + oy) * w
                            for ox in (-1, 0, 1):
                                k = prow + px + ox
                                if k in seen:
                                    continue
                                seen.add(k)
                                if A[k] != 255:
                                    all_opaque = False
                                    break
                                perim.append(k)
                            if not all_opaque:
                                break
                        if not all_opaque:
                            break
                    if not all_opaque or len(perim) < 10:
                        continue

                    prs = sorted(R[k] for k in perim)
                    pgs = sorted(G[k] for k in perim)
                    pbs = sorted(B[k] for k in perim)
                    mid = len(perim) >> 1
                    mr = (prs[mid - 1] + prs[mid]) >> 1
                    mg = (pgs[mid - 1] + pgs[mid]) >> 1
                    mb = (pbs[mid - 1] + pbs[mid]) >> 1

                    d1 = (r1 - mr) ** 2 + (g1 - mg) ** 2 + (b1 - mb) ** 2
                    if d1 < 1024:  # < 32^2
                        continue
                    r2 = R[idx2]
                    g2 = G[idx2]
                    b2 = B[idx2]
                    d2 = (r2 - mr) ** 2 + (g2 - mg) ** 2 + (b2 - mb) ** 2
                    if d2 < 1024:
                        continue

                    # Protect bright saturated 2px emissive lights / lanterns / jewels
                    m_luma = 0.299 * mr + 0.587 * mg + 0.114 * mb
                    l1 = 0.299 * r1 + 0.587 * g1 + 0.114 * b1
                    l2 = 0.299 * r2 + 0.587 * g2 + 0.114 * b2
                    if (
                        (max(r1, g1, b1) - min(r1, g1, b1) >= 55 and l1 > m_luma + 25.0)
                        or (max(r2, g2, b2) - min(r2, g2, b2) >= 55 and l2 > m_luma + 25.0)
                    ):
                        continue

                    in_cluster = 0
                    near_pair = 0
                    for k in perim:
                        kr = R[k]
                        kg = G[k]
                        kb = B[k]
                        if abs(kr - mr) <= 28 and abs(kg - mg) <= 28 and abs(kb - mb) <= 28:
                            in_cluster += 1
                        if (
                            (kr - r1) ** 2 + (kg - g1) ** 2 + (kb - b1) ** 2 <= 900
                            or (kr - r2) ** 2 + (kg - g2) ** 2 + (kb - b2) ** 2 <= 900
                        ):
                            near_pair += 1
                    if near_pair == 0 and in_cluster >= len(perim) - 1:
                        nR[idx1] = mr
                        nG[idx1] = mg
                        nB[idx1] = mb
                        nR[idx2] = mr
                        nG[idx2] = mg
                        nB[idx2] = mb
                        speckles_2px += 2
        R, G, B = nR, nG, nB

    # Pass B1: 2 gentle iterations of edge-preserving selective bilateral consolidation
    # Strictly preserves edges with Euclidean RGB delta >= 26
    edge_sq = 676  # 26^2
    inv_edge_sq = 1.0 / edge_sq
    for _ in range(2):
        bR = R[:]
        bG = G[:]
        bB = B[:]
        for y in range(1, h - 1):
            row = y * w
            for x in range(1, w - 1):
                idx = row + x
                if not interior[idx]:
                    continue
                cr = R[idx]
                cg = G[idx]
                cb = B[idx]
                w_sum = 2.0
                sr = cr * 2.0
                sg = cg * 2.0
                sb = cb * 2.0
                similar_n = 0

                # 4-connected neighbors (spatial weight 1.0)
                for k in (idx - w, idx - 1, idx + 1, idx + w):
                    dr = R[k] - cr
                    dg = G[k] - cg
                    db = B[k] - cb
                    d2 = dr * dr + dg * dg + db * db
                    if d2 < edge_sq:
                        similar_n += 1
                        rw = 1.0 - d2 * inv_edge_sq
                        w_sum += rw
                        sr += R[k] * rw
                        sg += G[k] * rw
                        sb += B[k] * rw

                # Diagonal neighbors (spatial weight 0.7)
                for k in (idx - w - 1, idx - w + 1, idx + w - 1, idx + w + 1):
                    dr = R[k] - cr
                    dg = G[k] - cg
                    db = B[k] - cb
                    d2 = dr * dr + dg * dg + db * db
                    if d2 < edge_sq:
                        similar_n += 1
                        rw = 0.7 * (1.0 - d2 * inv_edge_sq)
                        w_sum += rw
                        sr += R[k] * rw
                        sg += G[k] * rw
                        sb += B[k] * rw

                if similar_n >= 3:
                    bR[idx] = int(sr / w_sum + 0.5)
                    bG[idx] = int(sg / w_sum + 0.5)
                    bB[idx] = int(sb / w_sum + 0.5)
        R, G, B = bR, bG, bB

    # Pass B2: Crisp gentle clarity (+6% saturation, subtle highlight/shadow separation)
    out = bytearray(n * 4)
    lut = SCURVE_LUT
    for i in range(n):
        if A[i] == 0:
            continue
        r = R[i]
        g = G[i]
        b = B[i]
        luma = 0.299 * r + 0.587 * g + 0.114 * b
        rr = int(luma + (r - luma) * 1.06 + 0.5)
        gg = int(luma + (g - luma) * 1.06 + 0.5)
        bb = int(luma + (b - luma) * 1.06 + 0.5)
        rr = 0 if rr < 0 else (255 if rr > 255 else rr)
        gg = 0 if gg < 0 else (255 if gg > 255 else gg)
        bb = 0 if bb < 0 else (255 if bb > 255 else bb)
        off = i * 4
        out[off] = lut[rr]
        out[off + 1] = lut[gg]
        out[off + 2] = lut[bb]
        out[off + 3] = 255

    return bytes(out), speckles_1px, speckles_2px, semi_removed


def _worker_clean(job: tuple[int, bytes, int, int]) -> tuple[int, bytes, int, int, int]:
    idx, raw_bytes, w, h = job
    cleaned, sp1, sp2, semi = clean_sprite_rgba(raw_bytes, w, h)
    return idx, cleaned, sp1, sp2, semi


# ---------------------------------------------------------------------------
# Visual Verification Board Renderer (`/tmp/clean_verify/`)
# ---------------------------------------------------------------------------

def render_side_by_side_tile(
    before_rgba: bytes,
    bw: int,
    bh: int,
    after_rgba: bytes,
    aw: int,
    ah: int,
    label: str,
    out_path: Path,
    scale: int = 3,
) -> None:
    gap = 6
    pad = 4
    max_h = max(bh, ah)
    cw = bw + aw + gap + pad * 2
    ch = max_h + pad * 2
    comb = bytearray(cw * ch * 4)

    # Neutral mid-grey checkerboard so transparency & crisp silhouettes stand out clearly
    for y in range(ch):
        for x in range(cw):
            c = 152 if ((x // 4) + (y // 4)) % 2 == 0 else 132
            i = (y * cw + x) * 4
            comb[i] = c
            comb[i + 1] = c
            comb[i + 2] = c
            comb[i + 3] = 255

    def over_blit(src: bytes, sw: int, sh: int, ox: int, oy: int) -> None:
        for y in range(sh):
            for x in range(sw):
                si = (y * sw + x) * 4
                a = src[si + 3]
                if a == 0:
                    continue
                di = ((oy + y) * cw + (ox + x)) * 4
                if a == 255:
                    comb[di : di + 4] = src[si : si + 4]
                else:
                    inv = 255 - a
                    comb[di] = (src[si] * a + comb[di] * inv) // 255
                    comb[di + 1] = (src[si + 1] * a + comb[di + 1] * inv) // 255
                    comb[di + 2] = (src[si + 2] * a + comb[di + 2] * inv) // 255
                    comb[di + 3] = 255

    over_blit(before_rgba, bw, bh, pad, pad + (max_h - bh) // 2)
    over_blit(after_rgba, aw, ah, pad + bw + gap, pad + (max_h - ah) // 2)

    subprocess.run(
        [
            "magick",
            "-size",
            f"{cw}x{ch}",
            "-depth",
            "8",
            "RGBA:-",
            "-filter",
            "Point",
            "-resize",
            f"{scale * 100}%",
            "-gravity",
            "South",
            "-background",
            "#1f2228",
            "-splice",
            "0x22",
            "-fill",
            "#e8ecf2",
            "-pointsize",
            "14",
            "-annotate",
            "+0+4",
            label,
            str(out_path),
        ],
        input=bytes(comb),
        check=True,
    )


def render_verification_boards(
    before_snaps: dict[tuple[str, str], tuple[bytes, int, int]],
    after_snaps: dict[tuple[str, str], tuple[bytes, int, int]],
) -> tuple[Path, Path]:
    VERIFY_DIR.mkdir(parents=True, exist_ok=True)

    board1_specs = [
        ("contemporary", "05-suburban"),
        ("contemporary", "06-apartment"),
        ("contemporary", "07-cafe"),
        ("contemporary", "08-gas-station"),
        ("contemporary", "09-office"),
        ("contemporary", "m20-glass-skyscraper"),
        ("contemporary", "m70-colonial-house"),
        ("contemporary", "m80-modern-library"),
        ("contemporary", "01-sedan"),
        ("contemporary", "03-bus"),
    ]
    board2_specs = [
        ("postApoc", "p20-vault-bunker"),
        ("postApoc", "p22-ruined-skyscraper"),
        ("postApoc", "p24-crashed-airliner"),
        ("interiors", "i70-modern-sofa"),
        ("dungeon", "d101-stone-golem-dormant"),
        ("dungeon", "d101-stone-golem-dormant-e"),
        ("fantasy", "f01-tavern"),
        ("historical", "h20-gothic-cathedral"),
        ("scifi", "s20-starport-hangar"),
        ("scifi", "s23-cyber-arcology"),
    ]

    def build_board(specs: list[tuple[str, str]], out_name: str, cols: int) -> Path:
        tiles: list[str] = []
        for genre, slug in specs:
            key = (genre, slug)
            if key not in before_snaps or key not in after_snaps:
                continue
            bb, bw, bh = before_snaps[key]
            ab, aw, ah = after_snaps[key]
            tile_path = VERIFY_DIR / f"tile_{genre}_{slug}.png"
            render_side_by_side_tile(
                bb,
                bw,
                bh,
                ab,
                aw,
                ah,
                f"{genre}/{slug}  BEFORE ({bw}x{bh}) -> AFTER ({aw}x{ah})",
                tile_path,
                scale=3,
            )
            tiles.append(str(tile_path))
        rows = math.ceil(len(tiles) / cols)
        board_path = VERIFY_DIR / out_name
        subprocess.run(
            [
                "magick",
                "montage",
                *tiles,
                "-tile",
                f"{cols}x{rows}",
                "-geometry",
                "+10+10",
                "-background",
                "#15181d",
                str(board_path),
            ],
            check=True,
        )
        return board_path

    b1 = build_board(board1_specs, "board1_contemporary_heroes.png", cols=2)
    b2 = build_board(board2_specs, "board2_restored_and_genre_heroes.png", cols=2)
    return b1, b2


# ---------------------------------------------------------------------------
# Temporary Shelf Packer (repack-pixel-atlases.py performs final canonical pack)
# ---------------------------------------------------------------------------

def shelf_pack_temp(
    buffers: list[tuple[bytes, int, int]],
    max_w: int = 3072,
) -> tuple[int, int, list[tuple[int, int]]]:
    pad = 4
    order = sorted(range(len(buffers)), key=lambda i: (-buffers[i][2], -buffers[i][1]))
    cx, cy, rh = pad, pad, 0
    pos: list[tuple[int, int]] = [(0, 0)] * len(buffers)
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


# ---------------------------------------------------------------------------
# Genre Pipeline
# ---------------------------------------------------------------------------

BOARD_CAPTURE_SLUGS: frozenset[tuple[str, str]] = frozenset(
    {
        ("contemporary", "05-suburban"),
        ("contemporary", "06-apartment"),
        ("contemporary", "07-cafe"),
        ("contemporary", "08-gas-station"),
        ("contemporary", "09-office"),
        ("contemporary", "m20-glass-skyscraper"),
        ("contemporary", "m70-colonial-house"),
        ("contemporary", "m80-modern-library"),
        ("contemporary", "01-sedan"),
        ("contemporary", "03-bus"),
        ("postApoc", "p20-vault-bunker"),
        ("postApoc", "p22-ruined-skyscraper"),
        ("postApoc", "p24-crashed-airliner"),
        ("interiors", "i70-modern-sofa"),
        ("dungeon", "d101-stone-golem-dormant"),
        ("dungeon", "d101-stone-golem-dormant-e"),
        ("fantasy", "f01-tavern"),
        ("historical", "h20-gothic-cathedral"),
        ("scifi", "s20-starport-hangar"),
        ("scifi", "s23-cyber-arcology"),
    }
)


def process_genre(
    genre: str,
    restored_map: dict[tuple[str, str], tuple[bytearray, int, int, float, float]],
    before_snaps: dict[tuple[str, str], tuple[bytes, int, int]],
    after_snaps: dict[tuple[str, str], tuple[bytes, int, int]],
    workers: int,
    dry_run: bool = False,
) -> dict[str, Any]:
    json_path = PUBLIC_DIR / f"{genre}_atlas.json"
    manifest = json.loads(json_path.read_text(encoding="utf-8"))
    sprites: list[dict[str, Any]] = manifest["sprites"]
    page_files: list[str] = manifest.get("pages") or [manifest["atlasImage"]]
    page_buffers = [decode_rgba_path(PUBLIC_DIR / pf) for pf in page_files]

    extracted: list[tuple[bytes, int, int]] = []
    clean_jobs: list[tuple[int, bytes, int, int]] = []

    stats: dict[str, Any] = {
        "genre": genre,
        "total": len(sprites),
        "restored": 0,
        "cleaned": 0,
        "skipped": 0,
        "speckles_1px": 0,
        "speckles_2px": 0,
        "semi_removed": 0,
        "semi_after": 0,
    }

    for idx, s in enumerate(sprites):
        slug = str(s["slug"])
        p_idx = int(s.get("page", 0))
        pw, _, praw = page_buffers[p_idx]
        w, h = int(s["w"]), int(s["h"])
        cur_bytes = bytes(extract_rgba(praw, pw, int(s["x"]), int(s["y"]), w, h))

        if (genre, slug) in BOARD_CAPTURE_SLUGS:
            before_snaps[(genre, slug)] = (cur_bytes, w, h)

        # Step 1: Restore the 12 Wave-3-mangled sprites from 3a32393ab
        if (genre, slug) in restored_map:
            rbuf, rw, rh, rax, ray = restored_map[(genre, slug)]
            s["w"] = rw
            s["h"] = rh
            s["anchorX"] = rax
            s["anchorY"] = ray
            stats["restored"] += 1
            extracted.append((bytes(rbuf), rw, rh))
            clean_jobs.append((idx, bytes(rbuf), rw, rh))
            continue

        if is_decal_or_skip_sprite(genre, s):
            stats["skipped"] += 1
            extracted.append((cur_bytes, w, h))
            continue

        extracted.append((cur_bytes, w, h))
        clean_jobs.append((idx, cur_bytes, w, h))

    # Step 2: Parallel edge-preserving pixel-art despeckle & polish
    if clean_jobs:
        with concurrent.futures.ProcessPoolExecutor(max_workers=workers) as pool:
            for idx, cleaned_bytes, sp1, sp2, semi_rem in pool.map(_worker_clean, clean_jobs, chunksize=16):
                _, w, h = extracted[idx]
                extracted[idx] = (cleaned_bytes, w, h)
                stats["cleaned"] += 1
                stats["speckles_1px"] += sp1
                stats["speckles_2px"] += sp2
                stats["semi_removed"] += semi_rem

    # Post-pass audit & verification board capture
    for idx, s in enumerate(sprites):
        slug = str(s["slug"])
        buf, w, h = extracted[idx]
        if (genre, slug) in BOARD_CAPTURE_SLUGS:
            after_snaps[(genre, slug)] = (buf, w, h)
        if not is_decal_or_skip_sprite(genre, s):
            stats["semi_after"] += count_semi_alpha(buf)

    if not dry_run:
        if len(page_files) > 1:
            pages_items: list[list[int]] = [[] for _ in page_files]
            for idx, s in enumerate(sprites):
                pages_items[int(s.get("page", 0))].append(idx)
            new_w = 0
            new_h = 0
            layouts: list[tuple[int, int, list[tuple[int, int]], list[int]]] = []
            for p_idxs in pages_items:
                sub_b = [extracted[i] for i in p_idxs]
                pw, ph, ppos = shelf_pack_temp(sub_b, max_w=3072)
                new_w = max(new_w, pw)
                new_h = max(new_h, ph)
                layouts.append((pw, ph, ppos, p_idxs))
            for p_idx, (_, _, ppos, p_idxs) in enumerate(layouts):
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
            new_w, new_h, pos = shelf_pack_temp(extracted, max_w=3072)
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
    parser = argparse.ArgumentParser(
        description="Restore 12 Wave-3-mangled sprites and run edge-preserving pixel-art despeckle across all 8 atlases."
    )
    parser.add_argument(
        "--verify-only",
        action="store_true",
        help="Run full restoration + cleaning in memory and write /tmp/clean_verify/ boards without writing atlas sheets.",
    )
    parser.add_argument("--genre", choices=GENRES, help="Process only a single genre.")
    parser.add_argument(
        "--workers",
        type=int,
        default=max(1, min(12, os.cpu_count() or 4)),
        help="Worker process count.",
    )
    args = parser.parse_args()

    if shutil.which("magick") is None:
        print("ERROR: ImageMagick `magick` binary not found in PATH.", file=sys.stderr)
        sys.exit(1)

    print(f"Loading 12 pre-Wave-3 sprites from git commit {RESTORE_COMMIT}...")
    restored_map = load_restored_sprites_from_git(RESTORE_COMMIT)
    print(f"  Loaded {len(restored_map)} intact sprites from {RESTORE_COMMIT}.")

    target_genres = (args.genre,) if args.genre else GENRES
    before_snaps: dict[tuple[str, str], tuple[bytes, int, int]] = {}
    after_snaps: dict[tuple[str, str], tuple[bytes, int, int]] = {}
    results: list[dict[str, Any]] = []

    for g in target_genres:
        print(f"Cleaning {g}...")
        results.append(
            process_genre(
                g,
                restored_map,
                before_snaps,
                after_snaps,
                workers=args.workers,
                dry_run=args.verify_only,
            )
        )

    print(
        f"\n{'Genre':<13} {'Total':>6} {'Restored':>8} {'Cleaned':>8} {'Skipped':>8} "
        f"{'1px Specks':>11} {'2px Specks':>11} {'Semi Rem':>9} {'Semi Aft':>9}"
    )
    print("-" * 92)
    t_tot = t_res = t_cln = t_skp = t_sp1 = t_sp2 = t_sr = t_sa = 0
    for r in results:
        t_tot += r["total"]
        t_res += r["restored"]
        t_cln += r["cleaned"]
        t_skp += r["skipped"]
        t_sp1 += r["speckles_1px"]
        t_sp2 += r["speckles_2px"]
        t_sr += r["semi_removed"]
        t_sa += r["semi_after"]
        print(
            f"{r['genre']:<13} {r['total']:>6} {r['restored']:>8} {r['cleaned']:>8} {r['skipped']:>8} "
            f"{r['speckles_1px']:>11} {r['speckles_2px']:>11} {r['semi_removed']:>9} {r['semi_after']:>9}"
        )
    print("-" * 92)
    print(
        f"{'TOTAL':<13} {t_tot:>6} {t_res:>8} {t_cln:>8} {t_skp:>8} "
        f"{t_sp1:>11} {t_sp2:>11} {t_sr:>9} {t_sa:>9}"
    )

    if not args.genre:
        b1, b2 = render_verification_boards(before_snaps, after_snaps)
        print(f"\nVerification boards written:\n  - {b1}\n  - {b2}")


if __name__ == "__main__":
    main()
