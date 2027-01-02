#!/usr/bin/env python3
"""
Linux-Native Canonical Pixel Atlas Repacker (`frontend/scripts/repack-pixel-atlases.py`)
========================================================================================
Uses Python stdlib + ImageMagick (`/usr/bin/magick`) with zero external pip dependencies.

For all 8 HearthWrite pixel sprite atlases in `frontend/public/atlas-pixel-atlases/`:
  1. Normalizes all manifest entries:
     - Converts raw pixel-integer `anchorX`/`anchorY` (> 1) to `[0..1]` floats by dividing
       by sprite `(w, h)` and fills missing dungeon/cavern anchors (`0.5, 0.5` for flat
       tiles/decals/hazards; `0.5, 0.85` for grounded vertical structures/props).
     - Enforces valid `PixelAtlasShadowKind` (`building | foliage | vehicle | silhouette | none`):
       maps `"tree"` -> `"foliage"` and classifies all undefined dungeon/cavern sprites.
  2. Extracts every active sprite verbatim from its current lossless WebP sheet(s) and
     tightly MaxRects-repacks them onto clean transparent canvases with >= 2px transparent
     gutter padding and even `(x, y)` coordinates (for bleed-free exact `0.5x` mobile sheets),
     eliminating all ghost pixels and blank bottom shelves.
  3. Writes lossless exact WebP (`-define webp:lossless=true -define webp:exact=true`),
     updates `*_atlas.json` + `master_manifest.json`, mirrors to `kadence-child/app/` if
     present, and reports before-vs-after dimensions, ghost pixels removed, and byte weights.
"""

from __future__ import annotations

import argparse
import json
import shutil
import subprocess
import sys
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[2]
PUBLIC_DIR = REPO_ROOT / "frontend" / "public" / "atlas-pixel-atlases"
APP_DIR = REPO_ROOT / "wp-content" / "themes" / "kadence-child" / "app" / "atlas-pixel-atlases"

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

VALID_SHADOW_KINDS: frozenset[str] = frozenset(
    {"building", "foliage", "vehicle", "silhouette", "none"}
)

MAX_SHEET_DIM = 4096
OUTER_PAD = 2
GUTTER = 2
CANDIDATE_WIDTHS: tuple[int, ...] = (1024, 1536, 2048, 2560, 3072, 4096)
# Genres exceeding this packed sprite area (pixels) split into 2 balanced pages
# so every 0.5x mobile sheet stays crisp and strictly < 500 KB.
MULTI_PAGE_AREA_THRESHOLD = 6_800_000

# Slugs in dungeon/cavern heroes that lie flat on the floor (no directional shadow, centered anchor)
FLAT_HERO_KEYWORDS: tuple[str, ...] = (
    "rune-circle",
    "spike-trap",
    "stepping-stones",
    "spiderweb",
)

VEHICLE_KEYWORDS: tuple[str, ...] = (
    "minecart",
    "rowboat",
)

BUILDING_KEYWORDS: tuple[str, ...] = (
    "boss-altar",
    "portcullis",
    "door-",
    "prison-bars",
    "explorer-tent",
    "cave-shrine",
    "mine-timber",
)

FOLIAGE_KEYWORDS: tuple[str, ...] = (
    "mushroom",
)


def align_even(n: int) -> int:
    return n if (n & 1) == 0 else n + 1


def clamp01(val: float) -> float:
    return round(max(0.0, min(1.0, float(val))), 4)


def infer_missing_shadow_kind(sprite: dict[str, Any]) -> str:
    slug = str(sprite.get("slug", "")).lower()
    cat = str(sprite.get("category", "")).lower()
    if cat in ("core", "decals") or slug.startswith("dec-"):
        return "none"
    if any(k in slug for k in FLAT_HERO_KEYWORDS):
        return "none"
    if any(k in slug for k in VEHICLE_KEYWORDS):
        return "vehicle"
    if any(k in slug for k in BUILDING_KEYWORDS):
        return "building"
    if any(k in slug for k in FOLIAGE_KEYWORDS):
        return "foliage"
    return "silhouette"


def normalize_sprite_metadata(sprite: dict[str, Any]) -> tuple[bool, bool]:
    """Normalizes `shadowKind`, `anchorX`, and `anchorY` in place.
    Returns `(anchor_fixed, shadow_fixed)`.
    """
    anchor_fixed = False
    shadow_fixed = False

    raw_sk = sprite.get("shadowKind")
    if raw_sk == "tree":
        sprite["shadowKind"] = "foliage"
        shadow_fixed = True
    elif raw_sk not in VALID_SHADOW_KINDS:
        sprite["shadowKind"] = infer_missing_shadow_kind(sprite)
        shadow_fixed = True

    sk = sprite["shadowKind"]
    w = max(1, int(sprite["w"]))
    h = max(1, int(sprite["h"]))
    ax = sprite.get("anchorX")
    ay = sprite.get("anchorY")

    if ax is None or ay is None:
        sprite["anchorX"] = 0.5
        sprite["anchorY"] = 0.5 if sk == "none" else 0.85
        anchor_fixed = True
    else:
        ax_f = float(ax)
        ay_f = float(ay)
        if ax_f > 1.0 or ay_f > 1.0:
            sprite["anchorX"] = clamp01(ax_f / w)
            sprite["anchorY"] = clamp01(ay_f / h)
            anchor_fixed = True
        elif ax_f < 0.0 or ay_f < 0.0:
            sprite["anchorX"] = clamp01(ax_f)
            sprite["anchorY"] = clamp01(ay_f)
            anchor_fixed = True

    return anchor_fixed, shadow_fixed


def decode_rgba(img_path: Path) -> tuple[int, int, bytes]:
    dims = subprocess.check_output(
        ["magick", "identify", "-format", "%w %h", str(img_path)],
        text=True,
    ).strip().split()
    w, h = int(dims[0]), int(dims[1])
    raw = subprocess.check_output(
        ["magick", str(img_path), "-alpha", "on", "-depth", "8", "RGBA:-"]
    )
    expected = w * h * 4
    if len(raw) != expected:
        raise RuntimeError(f"RGBA decode mismatch for {img_path}: got {len(raw)}, expected {expected}")
    return w, h, raw


def encode_lossless_webp(w: int, h: int, rgba: bytes | bytearray, dst_path: Path) -> None:
    tmp_path = dst_path.with_suffix(".tmp.webp")
    proc = subprocess.run(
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
            "webp:method=6",
            str(tmp_path),
        ],
        input=rgba,
        check=True,
    )
    if proc.returncode != 0:
        raise RuntimeError(f"magick failed for {dst_path}")
    tmp_path.replace(dst_path)


def count_ghost_pixels(
    page_buffers: list[tuple[int, int, bytes]],
    sprites: list[dict[str, Any]],
) -> int:
    masks = [bytearray(w * h) for (w, h, _) in page_buffers]
    for s in sprites:
        p = int(s.get("page", 0))
        w, _, _ = page_buffers[p]
        mask = masks[p]
        x0, y0, sw, sh = int(s["x"]), int(s["y"]), int(s["w"]), int(s["h"])
        ones = b"\x01" * sw
        for yy in range(y0, y0 + sh):
            idx = yy * w + x0
            mask[idx : idx + sw] = ones
    ghost = 0
    for (w, h, raw), mask in zip(page_buffers, masks):
        alphas = raw[3::4]
        for a, c in zip(alphas, mask):
            if a and not c:
                ghost += 1
    return ghost


def extract_sprite_rgba(
    raw: bytes, sheet_w: int, x: int, y: int, w: int, h: int
) -> bytes:
    row_stride = sheet_w * 4
    w_bytes = w * 4
    out = bytearray(w_bytes * h)
    src_off = y * row_stride + x * 4
    dst_off = 0
    for _ in range(h):
        out[dst_off : dst_off + w_bytes] = raw[src_off : src_off + w_bytes]
        src_off += row_stride
        dst_off += w_bytes
    return bytes(out)


def blit_sprite_rgba(
    canvas: bytearray, canvas_w: int, sprite_rgba: bytes, x: int, y: int, w: int, h: int
) -> None:
    row_stride = canvas_w * 4
    w_bytes = w * 4
    dst_off = y * row_stride + x * 4
    src_off = 0
    for _ in range(h):
        canvas[dst_off : dst_off + w_bytes] = sprite_rgba[src_off : src_off + w_bytes]
        dst_off += row_stride
        src_off += w_bytes


def maxrects_pack(
    items: list[tuple[int, int, int]],
    bin_w: int,
    bin_h: int,
) -> tuple[int, int, dict[int, tuple[int, int]]] | None:
    """Packs `(index, w, h)` items into `(bin_w, bin_h)` using MaxRects-BSSF.
    Every placed `(x, y)` is strictly even with >= GUTTER transparent margin
    and >= OUTER_PAD border margin on all four sides.
    """
    inner_w = align_even(bin_w - 2 * OUTER_PAD)
    inner_h = align_even(bin_h - 2 * OUTER_PAD)
    if inner_w <= 0 or inner_h <= 0:
        return None
    if not items:
        return OUTER_PAD * 2, OUTER_PAD * 2, {}

    min_dim = min(min(align_even(w + GUTTER), align_even(h + GUTTER)) for _, w, h in items)
    free_rects: list[tuple[int, int, int, int]] = [(0, 0, inner_w, inner_h)]
    placements: dict[int, tuple[int, int]] = {}
    max_x = 0
    max_y = 0

    for idx, w, h in items:
        rw = align_even(w + GUTTER)
        rh = align_even(h + GUTTER)

        best_score: tuple[int, int] | None = None
        best_pos: tuple[int, int] | None = None

        for fx, fy, fw, fh in free_rects:
            if rw <= fw and rh <= fh:
                score = (fy + rh, fx)
                if best_score is None or score < best_score:
                    best_score = score
                    best_pos = (fx, fy)

        if best_pos is None:
            return None

        px, py = best_pos
        placements[idx] = (px + OUTER_PAD, py + OUTER_PAD)
        if px + OUTER_PAD + w > max_x:
            max_x = px + OUTER_PAD + w
        if py + OUTER_PAD + h > max_y:
            max_y = py + OUTER_PAD + h

        # Split intersecting free rects into kept (untouched) + newly split candidates
        px2 = px + rw
        py2 = py + rh
        kept: list[tuple[int, int, int, int]] = []
        splits: list[tuple[int, int, int, int]] = []
        for fx, fy, fw, fh in free_rects:
            fx2 = fx + fw
            fy2 = fy + fh
            if px >= fx2 or px2 <= fx or py >= fy2 or py2 <= fy:
                kept.append((fx, fy, fw, fh))
                continue
            if py > fy and (py - fy) >= min_dim:
                splits.append((fx, fy, fw, py - fy))
            if py2 < fy2 and (fy2 - py2) >= min_dim:
                splits.append((fx, py2, fw, fy2 - py2))
            if px > fx and (px - fx) >= min_dim:
                splits.append((fx, fy, px - fx, fh))
            if px2 < fx2 and (fx2 - px2) >= min_dim:
                splits.append((px2, fy, fx2 - px2, fh))

        # Fast pruning: `kept` rects are already mutually non-contained;
        # only check each split rect against `kept` and against other `splits`.
        for i, (ax, ay, aw, ah) in enumerate(splits):
            ax2 = ax + aw
            ay2 = ay + ah
            contained = False
            for bx, by, bw, bh in kept:
                if bx <= ax and by <= ay and bx + bw >= ax2 and by + bh >= ay2:
                    contained = True
                    break
            if contained:
                continue
            for j, (bx, by, bw, bh) in enumerate(splits):
                if i == j:
                    continue
                if bx <= ax and by <= ay and bx + bw >= ax2 and by + bh >= ay2:
                    if (bx, by, bw, bh) != (ax, ay, aw, ah) or j < i:
                        contained = True
                        break
            if not contained:
                kept.append((ax, ay, aw, ah))
        free_rects = kept

    used_w = align_even(max_x + OUTER_PAD)
    used_h = align_even(max_y + OUTER_PAD)
    if used_w > MAX_SHEET_DIM or used_h > MAX_SHEET_DIM:
        return None
    return used_w, used_h, placements


def find_optimal_packing_subset(
    indexed_subset: list[tuple[int, int, int, str]],
    forced_width: int | None = None,
) -> tuple[int, int, dict[int, tuple[int, int]]]:
    total_area = sum(align_even(w + GUTTER) * align_even(h + GUTTER) for _, w, h, _ in indexed_subset)
    orderings = [
        [(i, w, h) for i, w, h, _ in sorted(indexed_subset, key=lambda t: (-t[2], -t[1], t[3]))],
        [(i, w, h) for i, w, h, _ in sorted(indexed_subset, key=lambda t: (-(t[1] * t[2]), -t[2], -t[1], t[3]))],
    ]

    widths = (forced_width,) if forced_width is not None else tuple(
        cw for cw in CANDIDATE_WIDTHS if cw * MAX_SHEET_DIM >= total_area
    )
    best: tuple[int, int, int, dict[int, tuple[int, int]]] | None = None
    for cand_w in widths:
        for order in orderings:
            res = maxrects_pack(order, cand_w, MAX_SHEET_DIM)
            if res is None:
                continue
            used_w, used_h, placements = res
            area = used_w * used_h
            if best is None or area < best[0] or (area == best[0] and max(used_w, used_h) < max(best[1], best[2])):
                best = (area, used_w, used_h, placements)

    if best is None:
        raise RuntimeError("Failed to pack sprites within 4096x4096 WebGL limit")
    _, used_w, used_h, placements = best
    return used_w, used_h, placements


def partition_two_pages(
    sprites: list[dict[str, Any]],
) -> tuple[list[tuple[int, int, int, str]], list[tuple[int, int, int, str]]]:
    """Splits sprites into 2 balanced pages by area while pinning all core tiles,
    bridges, roads, and decals to Page 0 so tile/bridge helpers share one page."""
    page0: list[tuple[int, int, int, str]] = []
    flexible: list[tuple[int, int, int, str]] = []
    area0 = 0
    for i, s in enumerate(sprites):
        w, h, slug = int(s["w"]), int(s["h"]), str(s["slug"])
        cat = str(s.get("category", "")).lower()
        item = (i, w, h, slug)
        if cat in ("core", "decals") or slug.startswith("dec-") or "bridge" in slug:
            page0.append(item)
            area0 += align_even(w + GUTTER) * align_even(h + GUTTER)
        else:
            flexible.append(item)

    # Greedy LPT balancing by sprite area
    flexible.sort(key=lambda t: (-(t[1] * t[2]), -t[2], t[3]))
    page1: list[tuple[int, int, int, str]] = []
    area1 = 0
    for item in flexible:
        a = align_even(item[1] + GUTTER) * align_even(item[2] + GUTTER)
        if area0 <= area1:
            page0.append(item)
            area0 += a
        else:
            page1.append(item)
            area1 += a
    return page0, page1


def find_optimal_packing(
    sprites: list[dict[str, Any]],
) -> tuple[int, int, list[dict[int, tuple[int, int]]]]:
    indexed = [(i, int(s["w"]), int(s["h"]), str(s["slug"])) for i, s in enumerate(sprites)]
    total_area = sum(align_even(w + GUTTER) * align_even(h + GUTTER) for _, w, h, _ in indexed)

    if total_area > MULTI_PAGE_AREA_THRESHOLD:
        p0_items, p1_items = partition_two_pages(sprites)
        best_multi: tuple[int, int, int, list[dict[int, tuple[int, int]]]] | None = None
        for cand_w in (2048, 2560, 3072):
            w0, h0, pl0 = find_optimal_packing_subset(p0_items, forced_width=cand_w)
            w1, h1, pl1 = find_optimal_packing_subset(p1_items, forced_width=cand_w)
            shared_w = align_even(max(w0, w1))
            shared_h = align_even(max(h0, h1))
            total_px = shared_w * shared_h * 2
            if best_multi is None or total_px < best_multi[0]:
                best_multi = (total_px, shared_w, shared_h, [pl0, pl1])
        assert best_multi is not None
        _, shared_w, shared_h, page_placements = best_multi
        return shared_w, shared_h, page_placements

    used_w, used_h, placements = find_optimal_packing_subset(indexed)
    return used_w, used_h, [placements]


def verify_placements(
    sprites: list[dict[str, Any]],
    page_placements: list[dict[int, tuple[int, int]]],
    sheet_w: int,
    sheet_h: int,
) -> None:
    covered = 0
    for p_idx, placements in enumerate(page_placements):
        boxes: list[tuple[int, int, int, int, str]] = []
        for i, (x, y) in placements.items():
            s = sprites[i]
            w, h = int(s["w"]), int(s["h"])
            if x % 2 != 0 or y % 2 != 0:
                raise AssertionError(f"Non-even coordinate ({x}, {y}) for {s['slug']} on page {p_idx}")
            if x < OUTER_PAD or y < OUTER_PAD or x + w + OUTER_PAD > sheet_w or y + h + OUTER_PAD > sheet_h:
                raise AssertionError(
                    f"Out of bounds rect for {s['slug']}: ({x},{y},{w},{h}) in {sheet_w}x{sheet_h} (page {p_idx})"
                )
            boxes.append((x, y, x + w, y + h, str(s["slug"])))
            covered += 1

        boxes.sort(key=lambda b: (b[0], b[1]))
        for i in range(len(boxes)):
            ax1, ay1, ax2, ay2, asl = boxes[i]
            for j in range(i + 1, len(boxes)):
                bx1, by1, bx2, by2, bsl = boxes[j]
                if bx1 >= ax2 + GUTTER:
                    break
                if not (by2 + GUTTER <= ay1 or by1 >= ay2 + GUTTER):
                    raise AssertionError(
                        f"Gutter/overlap violation on page {p_idx} between {asl} ({ax1},{ay1},{ax2},{ay2}) "
                        f"and {bsl} ({bx1},{by1},{bx2},{by2})"
                    )
    if covered != len(sprites):
        raise AssertionError(f"Placement count mismatch: {covered} != {len(sprites)}")


def repack_genre(
    genre: str,
    dry_run: bool = False,
    inject_entries: list[tuple[dict[str, Any], Path]] | None = None,
) -> dict[str, Any]:
    json_path = PUBLIC_DIR / f"{genre}_atlas.json"
    if not json_path.is_file():
        raise FileNotFoundError(f"Missing manifest: {json_path}")

    manifest = json.loads(json_path.read_text(encoding="utf-8"))
    sprites: list[dict[str, Any]] = manifest["sprites"]
    old_page_files: list[str] = manifest.get("pages") or [manifest["atlasImage"]]

    page_buffers: list[tuple[int, int, bytes]] = []
    old_bytes = 0
    for pname in old_page_files:
        p = PUBLIC_DIR / pname
        old_bytes += p.stat().st_size
        page_buffers.append(decode_rgba(p))

    old_w, old_h = int(manifest["width"]), int(manifest["height"])
    old_pages = len(old_page_files)
    ghost_before = count_ghost_pixels(page_buffers, sprites)

    # Extract every active sprite RGBA pixel-identically
    extracted: list[bytes] = []
    anchors_fixed = 0
    shadows_fixed = 0
    for s in sprites:
        p_idx = int(s.get("page", 0))
        pw, _, raw = page_buffers[p_idx]
        extracted.append(extract_sprite_rgba(raw, pw, int(s["x"]), int(s["y"]), int(s["w"]), int(s["h"])))
        af, sf = normalize_sprite_metadata(s)
        if af:
            anchors_fixed += 1
        if sf:
            shadows_fixed += 1

    # Optionally inject/replace staged external sprites (e.g. modular wall kits)
    if inject_entries:
        by_slug = {str(s["slug"]): idx for idx, s in enumerate(sprites)}
        for meta, img_path in inject_entries:
            iw, ih, iraw = decode_rgba(img_path)
            entry = {
                "slug": str(meta["slug"]),
                "category": str(meta.get("category", "heroes")),
                "shadowKind": str(meta.get("shadowKind", "none")),
                "x": 0,
                "y": 0,
                "w": iw,
                "h": ih,
                "anchorX": float(meta.get("anchorX", 0.5)),
                "anchorY": float(meta.get("anchorY", 0.5)),
            }
            normalize_sprite_metadata(entry)
            existing_idx = by_slug.get(entry["slug"])
            if existing_idx is not None:
                sprites[existing_idx] = entry
                extracted[existing_idx] = iraw
            else:
                by_slug[entry["slug"]] = len(sprites)
                sprites.append(entry)
                extracted.append(iraw)

    new_w, new_h, page_placements = find_optimal_packing(sprites)
    verify_placements(sprites, page_placements, new_w, new_h)

    num_pages = len(page_placements)
    new_page_files = (
        [f"{genre}_atlas.webp"]
        if num_pages == 1
        else [f"{genre}_atlas.webp"] + [f"{genre}_atlas_p{i + 1}.webp" for i in range(1, num_pages)]
    )

    canvases = [bytearray(new_w * new_h * 4) for _ in range(num_pages)]
    for p_idx, placements in enumerate(page_placements):
        canvas = canvases[p_idx]
        for i, (nx, ny) in placements.items():
            s = sprites[i]
            blit_sprite_rgba(canvas, new_w, extracted[i], nx, ny, int(s["w"]), int(s["h"]))
            s["x"] = nx
            s["y"] = ny
            if num_pages > 1:
                s["page"] = p_idx
            else:
                s.pop("page", None)

    manifest["width"] = new_w
    manifest["height"] = new_h
    manifest["count"] = len(sprites)
    manifest["atlasImage"] = new_page_files[0]
    if num_pages > 1:
        manifest["pages"] = new_page_files
    else:
        manifest.pop("pages", None)

    new_bytes = 0
    if not dry_run:
        for p_idx, pname in enumerate(new_page_files):
            dst_webp = PUBLIC_DIR / pname
            encode_lossless_webp(new_w, new_h, canvases[p_idx], dst_webp)
            new_bytes += dst_webp.stat().st_size
            if APP_DIR.is_dir():
                shutil.copy2(dst_webp, APP_DIR / dst_webp.name)
        # Clean up any removed extra pages
        for old_p in old_page_files:
            if old_p not in new_page_files:
                stale = PUBLIC_DIR / old_p
                if stale.exists():
                    stale.unlink()
        json_path.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
        if APP_DIR.is_dir():
            shutil.copy2(json_path, APP_DIR / json_path.name)
    else:
        new_bytes = old_bytes

    return {
        "genre": genre,
        "count": len(sprites),
        "old_w": old_w,
        "old_h": old_h,
        "old_pages": old_pages,
        "new_w": new_w,
        "new_h": new_h,
        "new_pages": num_pages,
        "page_files": new_page_files,
        "old_bytes": old_bytes,
        "new_bytes": new_bytes,
        "ghost_before": ghost_before,
        "anchors_fixed": anchors_fixed,
        "shadows_fixed": shadows_fixed,
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Repack and normalize all 8 HearthWrite pixel sprite atlases.")
    parser.add_argument("--dry-run", action="store_true", help="Compute pack layout without writing files.")
    parser.add_argument("--genre", choices=GENRES, help="Repack only a single genre.")
    parser.add_argument(
        "--inject",
        type=Path,
        help="Optional staged sprite manifest JSON (e.g. frontend/scripts/wall-kit-sprites/wall_kits_manifest.json) to inject/replace before repacking.",
    )
    args = parser.parse_args()

    if shutil.which("magick") is None:
        print("ERROR: ImageMagick `magick` binary not found in PATH.", file=sys.stderr)
        sys.exit(1)

    inject_by_genre: dict[str, list[tuple[dict[str, Any], Path]]] = {}
    if args.inject:
        inject_path = args.inject.resolve()
        inject_manifest = json.loads(inject_path.read_text(encoding="utf-8"))
        base_dir = inject_path.parent
        for item in inject_manifest.get("sprites", []):
            g = str(item["genre"])
            img_path = base_dir / str(item["file"])
            if not img_path.is_file():
                raise FileNotFoundError(f"Injected sprite missing: {img_path}")
            inject_by_genre.setdefault(g, []).append((item, img_path))

    target_genres = (args.genre,) if args.genre else GENRES
    results: list[dict[str, Any]] = []
    for g in target_genres:
        results.append(repack_genre(g, dry_run=args.dry_run, inject_entries=inject_by_genre.get(g)))

    # Update master_manifest.json
    master_path = PUBLIC_DIR / "master_manifest.json"
    if not args.dry_run and master_path.is_file():
        master = json.loads(master_path.read_text(encoding="utf-8"))
        for r in results:
            entry = master.get("atlases", {}).get(r["genre"])
            if entry is not None:
                entry["width"] = r["new_w"]
                entry["height"] = r["new_h"]
                entry["count"] = r["count"]
                entry["image"] = r["page_files"][0]
                if r["new_pages"] > 1:
                    entry["pages"] = r["page_files"]
                else:
                    entry.pop("pages", None)
        master["totalSprites"] = sum(
            int(v["count"]) for v in master.get("atlases", {}).values()
        )
        master_path.write_text(json.dumps(master, indent=2) + "\n", encoding="utf-8")
        if APP_DIR.is_dir():
            shutil.copy2(master_path, APP_DIR / master_path.name)

    print(
        f"\n{'Genre':<13} {'Sprites':>7} {'Before':>13} {'After':>15} "
        f"{'Mpx Saved':>10} {'Ghosts':>7} {'Before KB':>10} {'After KB':>9} {'Delta':>8}"
    )
    print("-" * 102)
    tot_sprites = 0
    tot_old_px = 0
    tot_new_px = 0
    tot_ghost = 0
    tot_old_b = 0
    tot_new_b = 0
    tot_af = 0
    tot_sf = 0
    for r in results:
        old_px = r["old_w"] * r["old_h"] * r["old_pages"]
        new_px = r["new_w"] * r["new_h"] * r["new_pages"]
        saved_mpx = (old_px - new_px) / 1e6
        delta_pct = ((r["new_bytes"] - r["old_bytes"]) / max(1, r["old_bytes"])) * 100.0
        tot_sprites += r["count"]
        tot_old_px += old_px
        tot_new_px += new_px
        tot_ghost += r["ghost_before"]
        tot_old_b += r["old_bytes"]
        tot_new_b += r["new_bytes"]
        tot_af += r["anchors_fixed"]
        tot_sf += r["shadows_fixed"]
        b_dim = f"{r['old_w']}x{r['old_h']}" + (f"x{r['old_pages']}" if r["old_pages"] > 1 else "")
        a_dim = f"{r['new_w']}x{r['new_h']}" + (f"x{r['new_pages']}" if r["new_pages"] > 1 else "")
        print(
            f"{r['genre']:<13} {r['count']:>7} "
            f"{b_dim:>13} {a_dim:>15} "
            f"{saved_mpx:>+9.2f}M {r['ghost_before']:>7} "
            f"{r['old_bytes'] / 1024:>9.1f} {r['new_bytes'] / 1024:>9.1f} {delta_pct:>+7.1f}%"
        )

    tot_saved_mpx = (tot_old_px - tot_new_px) / 1e6
    tot_delta_pct = ((tot_new_b - tot_old_b) / max(1, tot_old_b)) * 100.0
    print("-" * 102)
    print(
        f"{'TOTAL':<13} {tot_sprites:>7} "
        f"{tot_old_px / 1e6:>11.2f}Mp {tot_new_px / 1e6:>13.2f}Mp "
        f"{tot_saved_mpx:>+9.2f}M {tot_ghost:>7} "
        f"{tot_old_b / 1024:>9.1f} {tot_new_b / 1024:>9.1f} {tot_delta_pct:>+7.1f}%"
    )
    print(f"Normalized anchors fixed: {tot_af} | shadowKinds fixed: {tot_sf}")


if __name__ == "__main__":
    main()
