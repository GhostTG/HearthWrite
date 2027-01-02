#!/usr/bin/env python3
"""
Linux-Native 0.5x Mobile Spritesheet Builder (`frontend/scripts/build-atlas-mobile-sheets.py`)
==============================================================================================
Uses Python stdlib + ImageMagick (`/usr/bin/magick`) with zero external pip dependencies.

Generates crisp exact-0.5x mobile/reader spritesheets (`*_mobile.webp`, strictly < 500 KB)
from every page listed in `frontend/public/atlas-pixel-atlases/*_atlas.json` and mirrors
them into `wp-content/themes/kadence-child/app/atlas-pixel-atlases/` when present.

Key guarantees:
  - Scale is strictly locked to exact `0.5x` (never drops to 0.42x / 0.38x / 0.35x).
  - Uses crisp `-filter Box` (exact 2x2 area-box downsampling, zero Lanczos ringing halos).
  - Tries near-lossless WebP first, then crispest high-quality WebP under 500 KB.
  - Full-resolution source `*_atlas*.webp` and `*_atlas.json` files are NEVER modified.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]
PUBLIC_DIR = REPO_ROOT / "frontend" / "public" / "atlas-pixel-atlases"
APP_DIR = REPO_ROOT / "wp-content" / "themes" / "kadence-child" / "app" / "atlas-pixel-atlases"
MAX_MOBILE_BYTES = 500_000  # Strictly under 500 KB (< 512 KB asset cap)

GENRES: tuple[str, ...] = (
    "fantasy",
    "scifi",
    "contemporary",
    "historical",
    "postApoc",
    "interiors",
    "dungeon",
    "cavern",
)

# Ordered from crispest to smallest — ALWAYS at exact 0.5x resolution.
WEBP_PROFILES: tuple[tuple[str, list[str]], ...] = (
    (
        "near-lossless-60",
        ["-define", "webp:lossless=true", "-define", "webp:near-lossless=60", "-define", "webp:method=6"],
    ),
    (
        "q88-a92",
        ["-quality", "88", "-define", "webp:alpha-quality=92", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q84-a90",
        ["-quality", "84", "-define", "webp:alpha-quality=90", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q80-a88",
        ["-quality", "80", "-define", "webp:alpha-quality=88", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q76-a86",
        ["-quality", "76", "-define", "webp:alpha-quality=86", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q72-a82",
        ["-quality", "72", "-define", "webp:alpha-quality=82", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q68-a78",
        ["-quality", "68", "-define", "webp:alpha-quality=78", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q64-a74",
        ["-quality", "64", "-define", "webp:alpha-quality=74", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
    (
        "q60-a72",
        ["-quality", "60", "-define", "webp:alpha-quality=72", "-define", "webp:alpha-filtering=1", "-define", "webp:method=6"],
    ),
)


def identify_dims(img_path: Path) -> tuple[int, int]:
    out = subprocess.check_output(
        ["magick", "identify", "-format", "%w %h", str(img_path)],
        text=True,
    ).strip().split()
    return int(out[0]), int(out[1])


def build_half_res_sheet(src_path: Path, dst_path: Path) -> tuple[int, int, int, int, int, int, str]:
    w, h = identify_dims(src_path)
    hw = max(1, round(w * 0.5))
    hh = max(1, round(h * 0.5))
    dst_path.parent.mkdir(parents=True, exist_ok=True)
    tmp_path = dst_path.with_suffix(".tmp.webp")

    # Pre-downsample once with crisp 2x2 Box filter to raw RGBA in memory so
    # profile search avoids repeating decode/resize work.
    half_rgba = subprocess.check_output(
        [
            "magick",
            str(src_path),
            "-alpha",
            "on",
            "-filter",
            "Box",
            "-resize",
            f"{hw}x{hh}!",
            "-depth",
            "8",
            "RGBA:-",
        ]
    )

    chosen_profile = ""
    chosen_bytes = 0
    for label, webp_args in WEBP_PROFILES:
        subprocess.run(
            [
                "magick",
                "-size",
                f"{hw}x{hh}",
                "-depth",
                "8",
                "RGBA:-",
                *webp_args,
                str(tmp_path),
            ],
            input=half_rgba,
            check=True,
        )
        size = tmp_path.stat().st_size
        chosen_profile = label
        chosen_bytes = size
        if size <= MAX_MOBILE_BYTES:
            tmp_path.replace(dst_path)
            return w, h, hw, hh, src_path.stat().st_size, chosen_bytes, chosen_profile

    if tmp_path.exists():
        tmp_path.unlink()
    raise RuntimeError(
        f"{src_path.name} at exact 0.5x ({hw}x{hh}) still exceeded {MAX_MOBILE_BYTES} bytes "
        f"(smallest was {chosen_bytes} bytes with {chosen_profile}). Split this genre across "
        f"`manifest.pages` in repack-pixel-atlases.py instead of dropping scale below 0.5x."
    )


def main() -> None:
    if shutil.which("magick") is None:
        print("ERROR: ImageMagick `magick` binary not found in PATH.", file=sys.stderr)
        sys.exit(1)

    total_src = 0
    total_dst = 0
    expected_mobiles: set[str] = set()

    for genre in GENRES:
        manifest_path = PUBLIC_DIR / f"{genre}_atlas.json"
        if not manifest_path.is_file():
            raise FileNotFoundError(f"Missing manifest: {manifest_path}")
        manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
        pages = manifest.get("pages") or [manifest["atlasImage"]]
        for page_name in pages:
            src_path = PUBLIC_DIR / page_name
            if not src_path.is_file():
                raise FileNotFoundError(f"Missing atlas image: {src_path}")
            stem = page_name[:-5] if page_name.lower().endswith(".webp") else page_name
            mobile_name = f"{stem}_mobile.webp"
            expected_mobiles.add(mobile_name)
            pub_out = PUBLIC_DIR / mobile_name
            w, h, hw, hh, src_bytes, dst_bytes, profile = build_half_res_sheet(src_path, pub_out)
            total_src += src_bytes
            total_dst += dst_bytes
            if APP_DIR.is_dir():
                shutil.copy2(pub_out, APP_DIR / mobile_name)
            pct = (1.0 - (dst_bytes / max(1, src_bytes))) * 100.0
            scale_x = hw / max(1, w)
            print(
                f"{page_name:<26} ({w}x{h}, {src_bytes / 1024:>6.1f} KB) -> "
                f"{mobile_name:<32} ({hw}x{hh}, {scale_x:.2f}x, {dst_bytes / 1024:>5.1f} KB, -{pct:.1f}%, {profile})"
            )

    # Remove any orphaned *_mobile.webp pages no longer referenced by manifests
    for stale in PUBLIC_DIR.glob("*_mobile.webp"):
        if stale.name not in expected_mobiles:
            stale.unlink()

    overall = (1.0 - (total_dst / max(1, total_src))) * 100.0
    print(
        f"TOTAL: {total_src / (1024 * 1024):.2f} MB -> {total_dst / (1024 * 1024):.2f} MB (-{overall:.1f}%)"
    )


if __name__ == "__main__":
    main()
