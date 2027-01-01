"""
HearthWrite Studio 3D — Citadel Backdrop v3 Clean Empty-Brazier Plate & Masks.

Surgically removes the painted static flames inside BOTH left and right dragon
gargoyle braziers while keeping 100% of the carved stone dragon, stone bowl,
and gothic bowl prongs intact. Also produces:
  - backdrop_albedo_clean.png  (empty braziers ready for real Mantaflow volumetric fire)
  - backdrop_emissive_clean.png (brazier zones zeroed; outer molten lava + top ruby only)
  - backdrop_lava_mask.png     (strict molten lava channel mask on outer margins)
  - backdrop_ruby_mask.png     (strict top central dragon blood-ruby keystone mask)
  - backdrop_bowl_fg_mask.png  (stone bowl front rim + gothic prongs foreground occluder)
  - prep/crop_{L,R}_clean.png  (zoomed QA verification crops)
"""

import argparse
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
    parser.add_argument(
        "--pbr-dir",
        default="/home/tre/hw-work/studio-3d/cinderwyrm-sovereign/pbr",
    )
    parser.add_argument(
        "--out-dir",
        default="/home/tre/hw-work/studio-3d/cinderwyrm-v3/backdrop/prep",
    )
    return parser.parse_args(argv)


def load_td(path):
    img = bpy.data.images.load(path, check_existing=False)
    w, h = img.size[0], img.size[1]
    arr = np.empty(w * h * 4, dtype=np.float32)
    img.pixels.foreach_get(arr)
    bpy.data.images.remove(img)
    return np.flipud(arr.reshape((h, w, 4))).copy()


def save_td(arr, path, is_data=False):
    if arr.ndim == 2:
        h, w = arr.shape
        rgba = np.ones((h, w, 4), dtype=np.float32)
        rgba[:, :, 0] = arr
        rgba[:, :, 1] = arr
        rgba[:, :, 2] = arr
    elif arr.shape[2] == 3:
        h, w, _ = arr.shape
        rgba = np.ones((h, w, 4), dtype=np.float32)
        rgba[:, :, :3] = arr
    else:
        h, w, _ = arr.shape
        rgba = arr.astype(np.float32)

    rgba = np.clip(rgba, 0.0, 1.0)
    img = bpy.data.images.new(os.path.basename(path), width=w, height=h, alpha=True)
    if is_data:
        try:
            img.colorspace_settings.name = "Non-Color"
        except Exception:
            pass
    img.pixels.foreach_set(np.flipud(rgba).ravel())
    img.filepath_raw = path
    img.file_format = "PNG"
    img.save()
    bpy.data.images.remove(img)


def box_blur(arr, radius=2, passes=2):
    if radius <= 0:
        return arr.copy()
    out = arr.astype(np.float32, copy=True)
    k = 2 * radius + 1
    for _ in range(passes):
        pad_x = np.pad(out, ((0, 0), (radius, radius)), mode="edge")
        cs_x = np.cumsum(pad_x, axis=1, dtype=np.float64)
        cs_x = np.pad(cs_x, ((0, 0), (1, 0)), mode="constant", constant_values=0.0)
        out = ((cs_x[:, k:] - cs_x[:, :-k]) / float(k)).astype(np.float32)
        pad_y = np.pad(out, ((radius, radius), (0, 0)), mode="edge")
        cs_y = np.cumsum(pad_y, axis=0, dtype=np.float64)
        cs_y = np.pad(cs_y, ((1, 0), (0, 0)), mode="constant", constant_values=0.0)
        out = ((cs_y[k:, :] - cs_y[:-k, :]) / float(k)).astype(np.float32)
    return out


def point_in_poly_mask(h, w, poly):
    """Vectorized even-odd polygon rasterizer for (H, W) bool mask."""
    yy, xx = np.mgrid[0:h, 0:w].astype(np.float32)
    inside = np.zeros((h, w), dtype=np.bool_)
    n = len(poly)
    for i in range(n):
        x1, y1 = poly[i]
        x2, y2 = poly[(i + 1) % n]
        cond = (y1 > yy) != (y2 > yy)
        x_int = x1 + (yy - y1) * (x2 - x1) / (y2 - y1 + 1e-12)
        inside ^= cond & (xx < x_int)
    return inside


def clean_one_brazier(rgb, side, rng):
    """
    Remove painted static flame inside one brazier while keeping the carved
    dragon statue, bowl rim, and 5 gothic stone prongs 100% crisp.
    Returns (cleaned_rgb, bowl_fg_occluder_mask).
    """
    h, w, _ = rgb.shape
    out = rgb.copy()
    r, g, b = rgb[:, :, 0], rgb[:, :, 1], rgb[:, :, 2]
    lum = 0.299 * r + 0.587 * g + 0.114 * b

    if side == "L":
        # Tight polygon tracing strictly around the flame pocket:
        # Left edge hugs JUST outside dragon neck/chest/claws; bottom meets top of bowl lip;
        # right edge stays strictly inside the dark vaulted stone recess (not eating column molding).
        flame_poly = [
            (352, 474),  # under dragon chin
            (395, 474),  # upper-right dark recess
            (402, 535),  # right of flame wisps (left of column capital!)
            (396, 588),  # right bowl lip corner
            (355, 593),  # bowl center lip
            (309, 590),  # left bowl lip corner
            (311, 560),  # below dragon claws
            (334, 540),  # outside dragon claws
            (337, 514),  # outside dragon chest
        ]
        # 100% pure dark vaulted stone recess to the upper-right of the dragon's snout (zero snout/molding!)
        src_x0, src_x1 = 382, 408
        src_y0, src_y1 = 455, 502
        bowl_x0, bowl_x1 = 298, 404
        bowl_cx = 351.0
    else:
        flame_poly = [
            (1568, 474),  # under dragon chin
            (1525, 474),  # upper-left dark recess
            (1518, 535),  # left of flame wisps (right of column capital!)
            (1524, 588),  # left bowl lip corner
            (1565, 593),  # bowl center lip
            (1611, 590),  # right bowl lip corner
            (1609, 560),  # below dragon claws
            (1586, 540),  # outside dragon claws
            (1583, 514),  # outside dragon chest
        ]
        src_x0, src_x1 = 1512, 1538
        src_y0, src_y1 = 455, 502
        bowl_x0, bowl_x1 = 1516, 1622
        bowl_cx = 1569.0

    poly_mask = point_in_poly_mask(h, w, flame_poly)
    yy, xx = np.mgrid[0:h, 0:w]
    warmth = r - b

    # Detect ALL painted flame pixels (bright core + orange-red wispy flames) inside poly_mask.
    is_flame = poly_mask & (
        ((r > 0.23) & (warmth > 0.12))
        | ((lum > 0.22) & (yy < 586))
        | ((r > 0.40) & (g > 0.20) & (yy <= 593))
    )

    raw_flame = is_flame.astype(np.float32)
    dilated = (box_blur(raw_flame, radius=2, passes=1) > 0.14).astype(np.float32)
    dilated[~poly_mask] = 0.0
    alpha_clean = np.clip(box_blur(dilated, radius=4, passes=2) * 1.45, 0.0, 1.0)
    # Smooth feathered stop right along the curved carved stone bowl lip
    bowl_rim_y = 593.0 - 4.0 * ((xx.astype(np.float32) - bowl_cx) / 50.0) ** 2
    rim_fade = np.clip((bowl_rim_y - yy.astype(np.float32)) / 3.0, 0.0, 1.0)
    alpha_clean *= rim_fade

    # Real smooth dark vaulted stone texture clone-fill (2x2 mirrored, zero seam, exact lighting match!)
    patch = rgb[src_y0:src_y1, src_x0:src_x1, :]
    tile_h = np.concatenate([patch, patch[:, ::-1, :]], axis=1)
    tile_2d = np.concatenate([tile_h, tile_h[::-1, :, :]], axis=0)
    th, tw, _ = tile_2d.shape

    y_idx = (yy - src_y0) % th
    x_idx = (xx - src_x0) % tw
    fill_rgb = tile_2d[y_idx, x_idx, :].copy()
    for c in range(3):
        fill_rgb[:, :, c] = box_blur(fill_rgb[:, :, c], radius=2, passes=2)
    recess_grad = 1.0 - 0.18 * np.clip((yy.astype(np.float32) - 480.0) / 115.0, 0.0, 1.0)
    fill_rgb *= recess_grad[:, :, None]

    for c in range(3):
        out[:, :, c] = out[:, :, c] * (1.0 - alpha_clean) + fill_rgb[:, :, c] * alpha_clean

    print(f"[Clean {side}] Cloned stone patch mean RGB={patch.mean(axis=(0,1)).round(4)}, cleaned pixels={int((alpha_clean > 0.5).sum())}")

    # Foreground stone bowl rim occluder strictly along the curved stone bowl silhouette
    # (elliptical contour matching the carved stone chalice so ZERO rectangular edge appears!)
    bowl_fg = np.zeros((h, w), dtype=np.float32)
    dx_b = (xx.astype(np.float32) - bowl_cx) / 48.0
    dy_b = (yy.astype(np.float32) - 592.0) / 44.0
    in_ellipse = (dx_b * dx_b + dy_b * dy_b) <= 1.0
    in_bowl = in_ellipse & (yy >= bowl_rim_y - 1.5) & (yy <= 622) & (lum > 0.08)
    bowl_fg[in_bowl] = 1.0
    bowl_fg = box_blur(bowl_fg, radius=1, passes=1)

    return out, bowl_fg


def main():
    args = parse_args()
    os.makedirs(args.out_dir, exist_ok=True)
    rng = np.random.default_rng(424242)

    albedo = load_td(os.path.join(args.pbr_dir, "backdrop_albedo.png"))[:, :, :3]
    emissive = load_td(os.path.join(args.pbr_dir, "backdrop_emissive.png"))[:, :, :3]
    height_map = load_td(os.path.join(args.pbr_dir, "backdrop_height.png"))[:, :, 0]
    h, w, _ = albedo.shape

    clean, fg_L = clean_one_brazier(albedo, "L", rng)
    clean, fg_R = clean_one_brazier(clean, "R", rng)
    bowl_fg = np.clip(fg_L + fg_R, 0.0, 1.0)

    # Also flatten ghost flame ridges inside both brazier flame pockets on the height/bump map
    h_clean = height_map.copy()
    for x0, x1 in ((306, 405), (1515, 1614)):
        sub = h_clean[474:592, x0:x1]
        h_clean[474:592, x0:x1] = box_blur(sub, radius=10, passes=2)
    save_td(h_clean, os.path.join(args.out_dir, "backdrop_height_clean.png"), is_data=True)

    # Zero out painted brazier flames completely from emissive map
    em_clean = emissive.copy()
    em_clean[420:645, 250:445, :] = 0.0
    em_clean[420:645, 1475:1670, :] = 0.0

    # Build strict outer molten lava channel mask (x < 475 or x > 1445, excluding braziers)
    yy, xx = np.mgrid[0:h, 0:w]
    r, g, b = clean[:, :, 0], clean[:, :, 1], clean[:, :, 2]
    warm_lava = np.clip((r - 0.36) * 2.5, 0.0, 1.0) * np.clip((r - b - 0.22) * 3.0, 0.0, 1.0)
    outer_zone = ((xx < 475) | (xx > 1445)) & (yy > 500)
    # Exclude both brazier bowl & dragon gargoyle regions strictly
    brazier_excl = (
        ((xx >= 240) & (xx <= 450) & (yy >= 400) & (yy <= 690))
        | ((xx >= 1470) & (xx <= 1680) & (yy >= 400) & (yy <= 690))
    )
    lava_mask = np.where(outer_zone & (~brazier_excl), warm_lava, 0.0).astype(np.float32)
    # Also boost using the original emissive map strictly inside outer lava zones
    em_lum = 0.299 * em_clean[:, :, 0] + 0.587 * em_clean[:, :, 1] + 0.114 * em_clean[:, :, 2]
    lava_mask = np.clip(np.maximum(lava_mask, np.where(outer_zone & (~brazier_excl), em_lum * 1.6, 0.0)), 0.0, 1.0)
    lava_mask = box_blur(lava_mask, radius=1, passes=1)

    # Top central blood-ruby keystone mask
    ruby_box = (xx >= 920) & (xx <= 1000) & (yy >= 120) & (yy <= 235)
    ruby_score = np.clip((r - g * 1.5) * 3.0, 0.0, 1.0) * np.clip((r - 0.22) * 3.0, 0.0, 1.0)
    ruby_mask = np.where(ruby_box, ruby_score, 0.0).astype(np.float32)
    ruby_mask = box_blur(ruby_mask, radius=1, passes=1)

    # Save all clean production textures
    save_td(clean, os.path.join(args.out_dir, "backdrop_albedo_clean.png"), is_data=False)
    save_td(em_clean, os.path.join(args.out_dir, "backdrop_emissive_clean.png"), is_data=False)
    save_td(lava_mask, os.path.join(args.out_dir, "backdrop_lava_mask.png"), is_data=True)
    save_td(ruby_mask, os.path.join(args.out_dir, "backdrop_ruby_mask.png"), is_data=True)
    save_td(bowl_fg, os.path.join(args.out_dir, "backdrop_bowl_fg_mask.png"), is_data=True)

    # Save zoomed before/after crops for visual QA inspection
    save_td(clean[380:700, 200:500, :], os.path.join(args.out_dir, "crop_L_clean.png"), is_data=False)
    save_td(clean[380:700, 1420:1720, :], os.path.join(args.out_dir, "crop_R_clean.png"), is_data=False)
    # Visualize bowl_fg mask tinted cyan over clean crop so we verify prongs!
    for side, x0, x1 in [("L", 200, 500), ("R", 1420, 1720)]:
        vis = clean[380:700, x0:x1, :].copy()
        m = bowl_fg[380:700, x0:x1]
        vis[:, :, 1] = np.clip(vis[:, :, 1] * (1.0 - 0.55 * m) + 0.9 * 0.55 * m, 0.0, 1.0)
        vis[:, :, 2] = np.clip(vis[:, :, 2] * (1.0 - 0.55 * m) + 0.9 * 0.55 * m, 0.0, 1.0)
        save_td(vis, os.path.join(args.out_dir, f"crop_{side}_fg_check.png"), is_data=False)

    print(f"[CleanPlate] Saved clean plate & masks -> {args.out_dir}")


if __name__ == "__main__":
    main()
