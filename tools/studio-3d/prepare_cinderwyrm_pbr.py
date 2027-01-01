"""
HearthWrite Studio 3D — Cinderwyrm Sovereign PBR & Alpha Relief Extractor (Blender 5.3 Native).

Runs inside Blender 5.3's bundled Python (zero external pip dependencies — uses bpy.data.images + numpy).
Transforms the locked 2D hero concept plates into clean PBR texture sets for Cycles OptiX 3D relief:
  Frame (1:1):
    - frame_albedo.png     (centered & normalized on exact circular avatar aperture)
    - frame_alpha.png      (BFS corner + center flood-fill transparent matte with smooth AA)
    - frame_height.png     (distance-beveled + luminance 3D relief displacement map)
    - frame_metallic.png   (gold/bronze filigree metallic mask)
    - frame_roughness.png  (polished rubies/gold ridges vs satin obsidian scales)
    - frame_emissive.png   (roaring dragon fire breath, eye, and ruby core emission mask)
    - frame_cutout_rgba.png
  Backdrop (16:9):
    - backdrop_albedo.png
    - backdrop_height.png
    - backdrop_metallic.png
    - backdrop_emissive.png

Usage:
  flatpak run org.blender.Blender --background --python tools/studio-3d/prepare_cinderwyrm_pbr.py -- \
      --frame-src /path/frame.jpg --backdrop-src /path/backdrop.jpg --out-dir /path/pbr
"""

import argparse
import collections
import os
import sys
import bpy
import numpy as np


def parse_args():
    argv = sys.argv
    if "--" in argv:
        argv = argv[argv.index("--") + 1:]
    else:
        argv = []
    parser = argparse.ArgumentParser()
    parser.add_argument("--frame-src", required=True)
    parser.add_argument("--backdrop-src", required=True)
    parser.add_argument("--out-dir", default="/home/tre/hw-work/studio-3d/cinderwyrm-sovereign/pbr")
    return parser.parse_args(argv)


def load_rgba_topdown(path, target_w=None, target_h=None):
    """Load an image via Blender and return top-down float32 RGBA array in [0, 1]."""
    img = bpy.data.images.load(path, check_existing=False)
    if target_w and target_h and (img.size[0] != target_w or img.size[1] != target_h):
        img.scale(target_w, target_h)
    w, h = img.size[0], img.size[1]
    arr = np.empty(w * h * 4, dtype=np.float32)
    img.pixels.foreach_get(arr)
    bpy.data.images.remove(img)
    arr = arr.reshape((h, w, 4))
    # Blender pixels are bottom-up; flip to top-down for intuitive coordinate math
    return np.flipud(arr).copy()


def save_png_topdown(arr_topdown, path, is_data=False):
    """Save a top-down float32 (H,W) or (H,W,3) or (H,W,4) array in [0,1] to PNG via Blender."""
    if arr_topdown.ndim == 2:
        h, w = arr_topdown.shape
        rgba = np.ones((h, w, 4), dtype=np.float32)
        rgba[:, :, 0] = arr_topdown
        rgba[:, :, 1] = arr_topdown
        rgba[:, :, 2] = arr_topdown
    elif arr_topdown.shape[2] == 3:
        h, w, _ = arr_topdown.shape
        rgba = np.ones((h, w, 4), dtype=np.float32)
        rgba[:, :, :3] = arr_topdown
    else:
        h, w, _ = arr_topdown.shape
        rgba = arr_topdown.astype(np.float32)

    rgba = np.clip(rgba, 0.0, 1.0)
    bottom_up = np.flipud(rgba)
    img = bpy.data.images.new(os.path.basename(path), width=w, height=h, alpha=True)
    if is_data:
        try:
            img.colorspace_settings.name = "Non-Color"
        except Exception:
            pass
    img.pixels.foreach_set(bottom_up.ravel())
    img.filepath_raw = path
    img.file_format = "PNG"
    img.save()
    bpy.data.images.remove(img)


def box_blur_2d(arr, radius=2, passes=2):
    """Fast pure-numpy separable box blur approximating Gaussian blur."""
    if radius <= 0:
        return arr.copy()
    out = arr.astype(np.float32, copy=True)
    k = 2 * radius + 1
    for _ in range(passes):
        # Horizontal
        pad_x = np.pad(out, ((0, 0), (radius, radius)), mode="edge")
        cs_x = np.cumsum(pad_x, axis=1, dtype=np.float64)
        cs_x = np.pad(cs_x, ((0, 0), (1, 0)), mode="constant", constant_values=0.0)
        out = ((cs_x[:, k:] - cs_x[:, :-k]) / float(k)).astype(np.float32)
        # Vertical
        pad_y = np.pad(out, ((radius, radius), (0, 0)), mode="edge")
        cs_y = np.cumsum(pad_y, axis=0, dtype=np.float64)
        cs_y = np.pad(cs_y, ((1, 0), (0, 0)), mode="constant", constant_values=0.0)
        out = ((cs_y[k:, :] - cs_y[:-k, :]) / float(k)).astype(np.float32)
    return out


def bfs_black_mask(rgb_f, seed_points, lum_thresh=0.075, max_sat=0.12):
    h, w, _ = rgb_f.shape
    maxc = np.max(rgb_f, axis=2)
    minc = np.min(rgb_f, axis=2)
    sat = maxc - minc
    is_void = (maxc <= lum_thresh) & (sat <= max_sat)

    visited = np.zeros((h, w), dtype=np.bool_)
    q = collections.deque()
    for sx, sy in seed_points:
        if 0 <= sx < w and 0 <= sy < h and is_void[sy, sx] and not visited[sy, sx]:
            visited[sy, sx] = True
            q.append((sx, sy))

    while q:
        x, y = q.popleft()
        if x > 0 and not visited[y, x - 1] and is_void[y, x - 1]:
            visited[y, x - 1] = True
            q.append((x - 1, y))
        if x + 1 < w and not visited[y, x + 1] and is_void[y, x + 1]:
            visited[y, x + 1] = True
            q.append((x + 1, y))
        if y > 0 and not visited[y - 1, x] and is_void[y - 1, x]:
            visited[y - 1, x] = True
            q.append((x, y - 1))
        if y + 1 < h and not visited[y + 1, x] and is_void[y + 1, x]:
            visited[y + 1, x] = True
            q.append((x, y + 1))

    return visited


def shift_rgb(rgb, dx, dy):
    h, w, c = rgb.shape
    out = np.zeros_like(rgb)
    src_x0 = max(0, -dx)
    src_x1 = min(w, w - dx)
    dst_x0 = max(0, dx)
    dst_x1 = min(w, w + dx)
    src_y0 = max(0, -dy)
    src_y1 = min(h, h - dy)
    dst_y0 = max(0, dy)
    dst_y1 = min(h, h + dy)
    if src_x1 > src_x0 and src_y1 > src_y0:
        out[dst_y0:dst_y1, dst_x0:dst_x1] = rgb[src_y0:src_y1, src_x0:src_x1]
    return out


def process_frame(src_path, out_dir, size=1024):
    rgba = load_rgba_topdown(src_path, size, size)
    rgb = rgba[:, :, :3]
    h, w, _ = rgb.shape

    seeds = [
        (0, 0), (w - 1, 0), (0, h - 1), (w - 1, h - 1),
        (w // 2, 0), (w // 2, h - 1), (0, h // 2), (w - 1, h // 2),
        (w // 2, h // 2),
    ]
    # Strict near-black threshold (<= 6/255) preserves 100% of dark obsidian dragon scales
    center_void = bfs_black_mask(rgb, [(w // 2, h // 2)], lum_thresh=0.026, max_sat=0.04)
    ys, xs = np.where(center_void)
    if 500 < len(xs) < (w * h * 0.45):
        cx, cy = float(xs.mean()), float(ys.mean())
        inner_r = float(np.sqrt(len(xs) / np.pi))
        dx = int(round((w * 0.5) - cx))
        dy = int(round((h * 0.5) - cy))
        print(f"[PBR Frame] Measured aperture center=({cx:.1f},{cy:.1f}), r={inner_r:.1f}px (norm={inner_r / (w * 0.5):.3f}), shift=({dx},{dy})")
        if abs(dx) > 0 or abs(dy) > 0:
            rgb = shift_rgb(rgb, dx, dy)
            center_void = bfs_black_mask(rgb, [(w // 2, h // 2)], lum_thresh=0.026, max_sat=0.04)
            inner_r = float(np.sqrt(np.count_nonzero(center_void) / np.pi))
    else:
        inner_r = w * 0.25

    void_mask = bfs_black_mask(rgb, seeds, lum_thresh=0.026, max_sat=0.04)
    # Also remove pure dead-black enclosed pockets (e.g. gaps between lower tail coils and ring)
    pure_black_pockets = (np.max(rgb, axis=2) <= 0.010)
    fg = (~(void_mask | pure_black_pockets)).astype(np.float32)

    # Smooth 1.2px anti-aliased edge feathering
    alpha_blur = box_blur_2d(fg, radius=1, passes=2)
    alpha = np.clip((alpha_blur - 0.16) / 0.76, 0.0, 1.0)
    alpha[center_void] = 0.0

    rf, gf, bf = rgb[:, :, 0], rgb[:, :, 1], rgb[:, :, 2]
    lum = 0.299 * rf + 0.587 * gf + 0.114 * bf

    # PBR Channel Separation
    gold_score = np.clip((rf - bf) * 2.2, 0.0, 1.0) * np.clip((gf - bf) * 2.6, 0.0, 1.0) * np.clip((lum - 0.14) * 3.0, 0.0, 1.0)
    flame_score = np.clip((rf - 0.72) * 3.6, 0.0, 1.0) * np.clip((gf - 0.28) * 2.4, 0.0, 1.0) * np.clip((0.72 - bf) * 2.4, 0.0, 1.0)
    ruby_score = np.clip((rf - gf * 1.65) * 2.8, 0.0, 1.0) * np.clip((rf - bf * 1.65) * 2.8, 0.0, 1.0) * np.clip((rf - 0.25) * 2.4, 0.0, 1.0)

    metallic = np.clip(gold_score * (1.0 - flame_score) * (1.0 - ruby_score) * 1.15, 0.0, 0.96) * alpha
    roughness = np.clip(0.54 - 0.26 * metallic - 0.36 * ruby_score - 0.12 * lum, 0.10, 0.72)

    emissive_mask = np.clip(flame_score * 1.4 + ruby_score * 0.45, 0.0, 1.0) * alpha
    emissive_rgb = np.stack([
        np.clip(rf * emissive_mask * 1.35, 0.0, 1.0),
        np.clip(gf * emissive_mask * 1.15, 0.0, 1.0),
        np.clip(bf * emissive_mask * 0.85, 0.0, 1.0),
    ], axis=-1)

    soft_fg = box_blur_2d(fg, radius=8, passes=2)
    mid_fg = box_blur_2d(fg, radius=3, passes=2)
    height = np.clip((0.46 * soft_fg + 0.24 * mid_fg + 0.22 * lum + 0.16 * ruby_score + 0.10 * metallic) * alpha, 0.0, 1.0)
    height = box_blur_2d(height, radius=1, passes=2)

    save_png_topdown(rgb, os.path.join(out_dir, "frame_albedo.png"), is_data=False)
    save_png_topdown(alpha, os.path.join(out_dir, "frame_alpha.png"), is_data=True)
    save_png_topdown(height, os.path.join(out_dir, "frame_height.png"), is_data=True)
    save_png_topdown(metallic, os.path.join(out_dir, "frame_metallic.png"), is_data=True)
    save_png_topdown(roughness, os.path.join(out_dir, "frame_roughness.png"), is_data=True)
    save_png_topdown(emissive_rgb, os.path.join(out_dir, "frame_emissive.png"), is_data=False)

    cutout = np.dstack([rgb, alpha])
    save_png_topdown(cutout, os.path.join(out_dir, "frame_cutout_rgba.png"), is_data=False)
    # Suggested frame_scale for HearthWrite circular avatar overlay: avatar core = 1.0 / (inner_r / (w*0.5))
    frame_scale = 1.0 / max(0.35, inner_r / (w * 0.5))
    print(f"[PBR Frame] Done -> {out_dir} (recommended --hw-frame-scale={frame_scale:.2f})")


def process_backdrop(src_path, out_dir, width=1920, height=1080):
    rgba = load_rgba_topdown(src_path, width, height)
    rgb = rgba[:, :, :3]
    rf, gf, bf = rgb[:, :, 0], rgb[:, :, 1], rgb[:, :, 2]
    lum = 0.299 * rf + 0.587 * gf + 0.114 * bf

    yy, xx = np.mgrid[0:height, 0:width].astype(np.float32)
    xn = (xx / width) * 2.0 - 1.0
    yn = (yy / height)
    arch_depth = np.clip((np.abs(xn) - 0.35) * 1.4, 0.0, 1.0) * 0.65 + np.clip((0.28 - yn) * 2.6, 0.0, 1.0) * 0.45
    h_map = box_blur_2d(np.clip(arch_depth * 0.65 + lum * 0.35, 0.0, 1.0), radius=3, passes=2)

    gold = np.clip((rf - bf) * 2.4, 0.0, 1.0) * np.clip((gf - bf) * 2.5, 0.0, 1.0) * np.clip((lum - 0.14) * 3.0, 0.0, 1.0)
    fire = np.clip((rf - 0.66) * 3.4, 0.0, 1.0) * np.clip((gf - 0.20) * 2.2, 0.0, 1.0) * np.clip((0.68 - bf) * 2.4, 0.0, 1.0)
    ruby = np.clip((rf - gf * 1.6) * 2.8, 0.0, 1.0) * np.clip((rf - bf * 1.6) * 2.8, 0.0, 1.0) * np.clip((rf - 0.25) * 2.4, 0.0, 1.0)

    metallic = np.clip(gold * (1.0 - fire) * 1.15, 0.0, 0.92)
    em_mask = np.clip(fire * 1.5 + ruby * 0.85, 0.0, 1.0)
    em_rgb = np.stack([
        np.clip(rf * em_mask * 1.4, 0.0, 1.0),
        np.clip(gf * em_mask * 1.15, 0.0, 1.0),
        np.clip(bf * em_mask * 0.85, 0.0, 1.0),
    ], axis=-1)

    save_png_topdown(rgb, os.path.join(out_dir, "backdrop_albedo.png"), is_data=False)
    save_png_topdown(h_map, os.path.join(out_dir, "backdrop_height.png"), is_data=True)
    save_png_topdown(metallic, os.path.join(out_dir, "backdrop_metallic.png"), is_data=True)
    save_png_topdown(em_rgb, os.path.join(out_dir, "backdrop_emissive.png"), is_data=False)
    print(f"[PBR Backdrop] Done -> {out_dir}")


def main():
    args = parse_args()
    os.makedirs(args.out_dir, exist_ok=True)
    process_frame(args.frame_src, args.out_dir)
    process_backdrop(args.backdrop_src, args.out_dir)


if __name__ == "__main__":
    main()
