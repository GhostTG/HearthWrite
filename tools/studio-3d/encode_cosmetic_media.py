#!/usr/bin/env python3
"""
HearthWrite Studio 3D — Cosmetic Video & Alpha-Video Production Encoder.

Converts a rendered PNG sequence (from Blender Cycles OptiX) into the complete,
browser-ready HearthWrite cosmetic media bundle:

  mode = backdrop (1920x1080 opaque seamless loop):
    - <slug>.mp4   (H.264 High yuv420p, faststart, GPU-decoded everywhere)
    - <slug>.webm  (VP9 2-pass, smaller payload for Chrome/Firefox/Edge)
    - <slug>.webp  (crisp static hero poster frame for instant paint & reduced-motion)

  mode = frame (512x512 transparent RGBA seamless loop):
    - <slug>.webm  (VP9 with true Alpha yuva420p for Chrome/Firefox/Edge)
    - <slug>.webp  (crisp transparent static fallback poster & reduced-motion / 32px inline avatar)

Usage:
  python3 tools/studio-3d/encode_cosmetic_media.py \
      --mode backdrop \
      --input-pattern "/home/tre/hw-work/studio-3d/renders/obsidian-wyrm/frame_%04d.png" \
      --slug obsidian-wyrm \
      --fps 24
"""

import argparse
import os
import shutil
import subprocess
import sys
import tempfile


THEME_COSMETICS_DIR = os.path.abspath(
    os.path.join(
        os.path.dirname(__file__),
        "..",
        "..",
        "wp-content",
        "themes",
        "kadence-child",
        "assets",
        "cosmetics",
    )
)


def run(cmd):
    print("[encode]", " ".join(cmd))
    subprocess.run(cmd, check=True)


def human_size(path):
    sz = os.path.getsize(path)
    if sz >= 1024 * 1024:
        return f"{sz / (1024 * 1024):.2f} MB"
    return f"{sz / 1024:.1f} KB"


def encode_backdrop(pattern, out_dir, slug, fps, poster_frame, crf_h264, crf_vp9):
    mp4_path = os.path.join(out_dir, f"{slug}.mp4")
    webm_path = os.path.join(out_dir, f"{slug}.webm")
    webp_path = os.path.join(out_dir, f"{slug}.webp")

    # 1. H.264 MP4 (faststart, yuv420p, crisp high profile)
    run([
        "ffmpeg", "-y",
        "-framerate", str(fps),
        "-i", pattern,
        "-c:v", "libx264",
        "-profile:v", "high",
        "-level", "4.1",
        "-pix_fmt", "yuv420p",
        "-crf", str(crf_h264),
        "-preset", "slow",
        "-movflags", "+faststart",
        "-an",
        mp4_path,
    ])

    # 2. VP9 WebM (2-pass constrained quality)
    with tempfile.TemporaryDirectory() as tmpd:
        passlog = os.path.join(tmpd, "vp9pass")
        run([
            "ffmpeg", "-y",
            "-framerate", str(fps),
            "-i", pattern,
            "-c:v", "libvpx-vp9",
            "-b:v", "0",
            "-crf", str(crf_vp9),
            "-pix_fmt", "yuv420p",
            "-row-mt", "1",
            "-pass", "1",
            "-passlogfile", passlog,
            "-an",
            "-f", "null",
            "/dev/null",
        ])
        run([
            "ffmpeg", "-y",
            "-framerate", str(fps),
            "-i", pattern,
            "-c:v", "libvpx-vp9",
            "-b:v", "0",
            "-crf", str(crf_vp9),
            "-pix_fmt", "yuv420p",
            "-row-mt", "1",
            "-pass", "2",
            "-passlogfile", passlog,
            "-an",
            webm_path,
        ])

    # 3. Crisp Static WebP Poster (frame N)
    poster_src = pattern % poster_frame if "%" in pattern else pattern
    if not os.path.exists(poster_src):
        poster_src = pattern % 1 if "%" in pattern else pattern
    run([
        "ffmpeg", "-y",
        "-i", poster_src,
        "-c:v", "libwebp",
        "-quality", "88",
        "-compression_level", "6",
        webp_path,
    ])

    print("\n=== Backdrop Bundle Ready ===")
    for p in (webm_path, mp4_path, webp_path):
        print(f"  {os.path.basename(p):36s} {human_size(p)}")


def encode_frame(pattern, out_dir, slug, fps, poster_frame, crf_vp9):
    webm_path = os.path.join(out_dir, f"{slug}.webm")
    webp_path = os.path.join(out_dir, f"{slug}.webp")

    # 1. VP9 with true Alpha channel (yuva420p + auto-alt-ref 0 required for alpha!)
    run([
        "ffmpeg", "-y",
        "-framerate", str(fps),
        "-i", pattern,
        "-c:v", "libvpx-vp9",
        "-pix_fmt", "yuva420p",
        "-auto-alt-ref", "0",
        "-b:v", "0",
        "-crf", str(crf_vp9),
        "-row-mt", "1",
        "-an",
        webm_path,
    ])

    # 2. Crisp Transparent WebP Poster / Fallback
    poster_src = pattern % poster_frame if "%" in pattern else pattern
    if not os.path.exists(poster_src):
        poster_src = pattern % 1 if "%" in pattern else pattern
    run([
        "ffmpeg", "-y",
        "-i", poster_src,
        "-c:v", "libwebp",
        "-lossless", "0",
        "-quality", "90",
        "-compression_level", "6",
        webp_path,
    ])

    print("\n=== Alpha Avatar Frame Bundle Ready ===")
    for p in (webm_path, webp_path):
        print(f"  {os.path.basename(p):36s} {human_size(p)}")


def main():
    parser = argparse.ArgumentParser(description="Encode Blender PNG sequence into HearthWrite cosmetic video + poster bundle.")
    parser.add_argument("--mode", choices=["backdrop", "frame"], required=True)
    parser.add_argument("--input-pattern", required=True, help="ffmpeg printf pattern, e.g. /path/frame_%%04d.png")
    parser.add_argument("--slug", required=True, help="Cosmetic asset filename stem, e.g. obsidian-wyrm")
    parser.add_argument("--out-dir", default="", help="Override output directory (defaults to theme assets/cosmetics/{backdrops|frames})")
    parser.add_argument("--fps", type=int, default=24)
    parser.add_argument("--poster-frame", type=int, default=1)
    parser.add_argument("--crf-h264", type=int, default=21)
    parser.add_argument("--crf-vp9", type=int, default=30)
    args = parser.parse_args()

    if not shutil.which("ffmpeg"):
        print("Error: ffmpeg not found on PATH", file=sys.stderr)
        sys.exit(1)

    sub = "backdrops" if args.mode == "backdrop" else "frames"
    out_dir = os.path.abspath(args.out_dir) if args.out_dir else os.path.join(THEME_COSMETICS_DIR, sub)
    os.makedirs(out_dir, exist_ok=True)

    if args.mode == "backdrop":
        encode_backdrop(args.input_pattern, out_dir, args.slug, args.fps, args.poster_frame, args.crf_h264, args.crf_vp9)
    else:
        encode_frame(args.input_pattern, out_dir, args.slug, args.fps, args.poster_frame, args.crf_vp9)


if __name__ == "__main__":
    main()
