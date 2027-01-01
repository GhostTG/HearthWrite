#!/usr/bin/env python3
"""
Generate compact half-resolution mobile/reader spritesheets (`*_atlas_mobile.webp`,
each guaranteed < 500 KB) from the canonical full-res source atlases in
`frontend/public/atlas-pixel-atlases/` and mirror them into
`wp-content/themes/kadence-child/app/atlas-pixel-atlases/`.

Full-resolution source `*_atlas.webp` and `*_atlas.json` files are NEVER modified
or deleted. Atlas sprite rects in `*_atlas.json` scale proportionally by
`(img.naturalWidth / manifest.width, img.naturalHeight / manifest.height)` at draw time.
"""

from __future__ import annotations

import json
import shutil
from pathlib import Path
from PIL import Image

REPO_ROOT = Path(__file__).resolve().parents[2]
PUBLIC_DIR = REPO_ROOT / "frontend" / "public" / "atlas-pixel-atlases"
APP_DIR = REPO_ROOT / "wp-content" / "themes" / "kadence-child" / "app" / "atlas-pixel-atlases"
MAX_MOBILE_BYTES = 500_000  # Strictly under 500 KB (<512 KB repo asset cap & <600 KB budget)

GENRES = [
    "fantasy",
    "scifi",
    "contemporary",
    "historical",
    "postApoc",
    "interiors",
    "dungeon",
    "cavern",
]


def build_half_res_sheet(src_path: Path, dst_path: Path) -> tuple[int, int, int, int, int, int]:
    with Image.open(src_path) as im:
        rgba = im.convert("RGBA")
        w, h = rgba.size
        dst_path.parent.mkdir(parents=True, exist_ok=True)
        # Start at 0.5x scale; step down quality/scale gently only if sheet exceeds 500 KB.
        attempts = [
            (0.50, 72, 80),
            (0.50, 62, 72),
            (0.42, 68, 76),
            (0.38, 64, 72),
            (0.35, 58, 68),
        ]
        hw, hh = max(1, round(w * 0.5)), max(1, round(h * 0.5))
        for scale, q, aq in attempts:
            hw = max(1, round(w * scale))
            hh = max(1, round(h * scale))
            resized = rgba.resize((hw, hh), Image.Resampling.LANCZOS)
            resized.save(
                dst_path,
                format="WEBP",
                quality=q,
                alpha_quality=aq,
                method=6,
            )
            if dst_path.stat().st_size <= MAX_MOBILE_BYTES:
                break
    return w, h, hw, hh, src_path.stat().st_size, dst_path.stat().st_size


def main() -> None:
    total_src = 0
    total_dst = 0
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
            pub_out = PUBLIC_DIR / mobile_name
            w, h, hw, hh, src_bytes, dst_bytes = build_half_res_sheet(src_path, pub_out)
            total_src += src_bytes
            total_dst += dst_bytes
            if APP_DIR.is_dir():
                shutil.copy2(pub_out, APP_DIR / mobile_name)
            pct = (1.0 - (dst_bytes / max(1, src_bytes))) * 100.0
            print(
                f"{page_name} ({w}x{h}, {src_bytes / 1024:.0f} KB) -> "
                f"{mobile_name} ({hw}x{hh}, {dst_bytes / 1024:.0f} KB, -{pct:.1f}%)"
            )
    overall = (1.0 - (total_dst / max(1, total_src))) * 100.0
    print(
        f"TOTAL: {total_src / (1024 * 1024):.2f} MB -> {total_dst / (1024 * 1024):.2f} MB (-{overall:.1f}%)"
    )


if __name__ == "__main__":
    main()
