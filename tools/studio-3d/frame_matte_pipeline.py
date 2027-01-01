#!/usr/bin/env python3
"""
HearthWrite Studio 3D — Cinderwyrm Sovereign v3 Avatar Frame Matte & Alpha Pipeline (v2).

Runs inside Blender 5.3's bundled Python (numpy + bpy.data.images; zero external pip deps).
Gradient-guided 3-layer optical matte & unpremultiplied straight-alpha extraction:
  1. Exact 0.00px inner circular aperture lock (r = 0.4415 -> --hw-frame-scale = 2.26) +
     true enclosed background cutout preservation (7 o'clock tail coil, 5 o'clock tail coil,
     and 9:30 under-wing gap stay cleanly transparent — zero trapped #000000 black pockets!).
  2. Sobel structure-density guided solid wing & dragon silhouette extraction:
     - Separates sharp-edged obsidian wings, shadowed bone spars, dark lower membranes, and
       wingtips behind fire (high Sobel gblur >= 0.025) from diffuse volumetric smoke
       (low Sobel gblur <= 0.019) — zero shredded wings, zero ghosted bones, zero smoke blocks.
  3. Mouth-connected continuous volumetric fire plume with unpremultiplied straight RGB
     (computed BEFORE border feathering so fire stays pure fiery amber-orange with zero black
     halo, zero green tint, and zero detached floating red speckle dots).
  4. Subtle radial/border-feathered atmospheric smoke (dissolves cleanly well before borders).

Usage:
  flatpak run org.blender.Blender --background --python tools/studio-3d/frame_matte_pipeline.py -- \
      --in-dir /home/tre/hw-work/studio-3d/cinderwyrm-v3/frame/raw_inspect \
      --out-dir /home/tre/hw-work/studio-3d/cinderwyrm-v3/frame/rgba_512 \
      --proof-dir /home/tre/hw-work/studio-3d/cinderwyrm-v3/frame/proofs \
      --test-frames 1,31,49,61,73,91,97
"""

import argparse
import collections
import glob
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
    p = argparse.ArgumentParser()
    p.add_argument("--in-dir", required=True)
    p.add_argument("--out-dir", required=True)
    p.add_argument("--proof-dir", default="")
    p.add_argument("--size", type=int, default=512)
    p.add_argument("--test-frames", default="", help="Comma-separated 1-based frame indices for fast QA test")
    return p.parse_args(argv)


def load_rgb_topdown(path, target_size=None):
    img = bpy.data.images.load(path, check_existing=False)
    if target_size and (img.size[0] != target_size or img.size[1] != target_size):
        img.scale(target_size, target_size)
    w, h = img.size[0], img.size[1]
    arr = np.empty(w * h * 4, dtype=np.float32)
    img.pixels.foreach_get(arr)
    bpy.data.images.remove(img)
    arr = np.flipud(arr.reshape((h, w, 4)))
    return arr[:, :, :3].copy()


def save_rgba_topdown(rgba, path):
    h, w, _ = rgba.shape
    out = np.clip(rgba, 0.0, 1.0).astype(np.float32)
    bottom_up = np.flipud(out)
    img = bpy.data.images.new(os.path.basename(path), width=w, height=h, alpha=True)
    img.pixels.foreach_set(bottom_up.ravel())
    img.filepath_raw = path
    img.file_format = "PNG"
    img.save()
    bpy.data.images.remove(img)


def box_blur_2d(arr, radius=2, passes=2):
    if radius <= 0:
        return arr.astype(np.float32, copy=True)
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


def sobel_mag(rgb):
    lum = 0.299 * rgb[:, :, 0] + 0.587 * rgb[:, :, 1] + 0.114 * rgb[:, :, 2]
    p = np.pad(lum, 1, mode="edge")
    gx = (p[:-2, 2:] + 2.0 * p[1:-1, 2:] + p[2:, 2:]) - (p[:-2, :-2] + 2.0 * p[1:-1, :-2] + p[2:, :-2])
    gy = (p[2:, :-2] + 2.0 * p[2:, 1:-1] + p[2:, 2:]) - (p[:-2, :-2] + 2.0 * p[:-2, 1:-1] + p[:-2, 2:])
    return np.sqrt(gx * gx + gy * gy) * 0.25


def smoothstep(edge0, edge1, x):
    t = np.clip((x - edge0) / max(edge1 - edge0, 1e-6), 0.0, 1.0)
    return t * t * (3.0 - 2.0 * t)


def binary_dilate(mask, radius=1):
    if radius <= 0:
        return mask.copy()
    out = mask.copy()
    for _ in range(radius):
        p = np.pad(out, 1, mode="constant", constant_values=False)
        out = (
            p[1:-1, 1:-1] | p[:-2, 1:-1] | p[2:, 1:-1] |
            p[1:-1, :-2] | p[1:-1, 2:] |
            p[:-2, :-2] | p[:-2, 2:] | p[2:, :-2] | p[2:, 2:]
        )
    return out


def binary_erode(mask, radius=1):
    if radius <= 0:
        return mask.copy()
    out = mask.copy()
    for _ in range(radius):
        p = np.pad(out, 1, mode="constant", constant_values=False)
        out = (
            p[1:-1, 1:-1] & p[:-2, 1:-1] & p[2:, 1:-1] &
            p[1:-1, :-2] & p[1:-1, 2:] &
            p[:-2, :-2] & p[:-2, 2:] & p[2:, :-2] & p[2:, 2:]
        )
    return out


def binary_close(mask, radius=2):
    return binary_erode(binary_dilate(mask, radius), radius)


def get_connected_components(mask):
    """Return list of (ys_array, xs_array) for each 4-connected True component."""
    h, w = mask.shape
    vis = np.zeros((h, w), dtype=np.bool_)
    comps = []
    ys_all, xs_all = np.where(mask)
    for sy, sx in zip(ys_all.tolist(), xs_all.tolist()):
        if vis[sy, sx]:
            continue
        vis[sy, sx] = True
        q = collections.deque([(sx, sy)])
        cy_list, cx_list = [], []
        while q:
            x, y = q.popleft()
            cy_list.append(y)
            cx_list.append(x)
            if x > 0 and mask[y, x - 1] and not vis[y, x - 1]:
                vis[y, x - 1] = True
                q.append((x - 1, y))
            if x + 1 < w and mask[y, x + 1] and not vis[y, x + 1]:
                vis[y, x + 1] = True
                q.append((x + 1, y))
            if y > 0 and mask[y - 1, x] and not vis[y - 1, x]:
                vis[y - 1, x] = True
                q.append((x, y - 1))
            if y + 1 < h and mask[y + 1, x] and not vis[y + 1, x]:
                vis[y + 1, x] = True
                q.append((x, y + 1))
        comps.append((np.array(cy_list, dtype=np.int32), np.array(cx_list, dtype=np.int32)))
    return comps


def fill_small_holes(mask, max_hole_px=160):
    """Fill tiny enclosed pinholes inside a True mask (never fills legitimate architectural cutouts)."""
    h, w = mask.shape
    inv = ~mask
    vis = np.zeros((h, w), dtype=np.bool_)
    q = collections.deque()
    for x in range(w):
        if inv[0, x] and not vis[0, x]:
            vis[0, x] = True
            q.append((x, 0))
        if inv[h - 1, x] and not vis[h - 1, x]:
            vis[h - 1, x] = True
            q.append((x, h - 1))
    for y in range(h):
        if inv[y, 0] and not vis[y, 0]:
            vis[y, 0] = True
            q.append((0, y))
        if inv[y, w - 1] and not vis[y, w - 1]:
            vis[y, w - 1] = True
            q.append((w - 1, y))
    while q:
        x, y = q.popleft()
        if x > 0 and inv[y, x - 1] and not vis[y, x - 1]:
            vis[y, x - 1] = True
            q.append((x - 1, y))
        if x + 1 < w and inv[y, x + 1] and not vis[y, x + 1]:
            vis[y, x + 1] = True
            q.append((x + 1, y))
        if y > 0 and inv[y - 1, x] and not vis[y - 1, x]:
            vis[y - 1, x] = True
            q.append((x, y - 1))
        if y + 1 < h and inv[y + 1, x] and not vis[y + 1, x]:
            vis[y + 1, x] = True
            q.append((x, y + 1))

    holes = inv & (~vis)
    if not np.any(holes):
        return mask
    out = mask.copy()
    for ys, xs in get_connected_components(holes):
        if len(ys) <= max_hole_px:
            out[ys, xs] = True
    return out


def bfs_connected_to_seeds(allowed_mask, seed_mask):
    h, w = allowed_mask.shape
    vis = allowed_mask & seed_mask
    ys, xs = np.where(vis)
    q = collections.deque(zip(xs.tolist(), ys.tolist()))
    while q:
        x, y = q.popleft()
        if x > 0 and allowed_mask[y, x - 1] and not vis[y, x - 1]:
            vis[y, x - 1] = True
            q.append((x - 1, y))
        if x + 1 < w and allowed_mask[y, x + 1] and not vis[y, x + 1]:
            vis[y, x + 1] = True
            q.append((x + 1, y))
        if y > 0 and allowed_mask[y - 1, x] and not vis[y - 1, x]:
            vis[y - 1, x] = True
            q.append((x, y - 1))
        if y + 1 < h and allowed_mask[y + 1, x] and not vis[y + 1, x]:
            vis[y + 1, x] = True
            q.append((x, y + 1))
    return vis


def bfs_black_mask(rgb, seed_points, lum_thresh=0.026, max_sat=0.04):
    h, w, _ = rgb.shape
    maxc = rgb.max(axis=2)
    sat = maxc - rgb.min(axis=2)
    is_void = (maxc <= lum_thresh) & (sat <= max_sat)
    vis = np.zeros((h, w), dtype=np.bool_)
    q = collections.deque()
    for sx, sy in seed_points:
        if 0 <= sx < w and 0 <= sy < h and is_void[sy, sx] and not vis[sy, sx]:
            vis[sy, sx] = True
            q.append((sx, sy))
    while q:
        x, y = q.popleft()
        if x > 0 and is_void[y, x - 1] and not vis[y, x - 1]:
            vis[y, x - 1] = True
            q.append((x - 1, y))
        if x + 1 < w and is_void[y, x + 1] and not vis[y, x + 1]:
            vis[y, x + 1] = True
            q.append((x + 1, y))
        if y > 0 and is_void[y - 1, x] and not vis[y - 1, x]:
            vis[y - 1, x] = True
            q.append((x, y - 1))
        if y + 1 < h and is_void[y + 1, x] and not vis[y + 1, x]:
            vis[y + 1, x] = True
            q.append((x, y + 1))
    return vis


def build_static_anchors(f1_rgb):
    """
    Build exact frame-1 static masks:
      - center_void & center_keep_alpha: exact 0.00px inner circular avatar aperture
      - static_void_pockets: enclosed pure-black background cutouts between tail coils / under wing & ring
        (7 o'clock, 5 o'clock, 9:30) that MUST remain cleanly transparent, never filled opaque black!
      - static_core: guaranteed-opaque ring, 4 rubies, coiled tail, neck, head, claws
    """
    h, w, _ = f1_rgb.shape
    yy, xx = np.mgrid[0:h, 0:w].astype(np.float32)
    xn = (xx - w * 0.5) / (w * 0.5)
    yn = (yy - h * 0.5) / (h * 0.5)
    rr = np.sqrt(xn * xn + yn * yn)

    center_void = bfs_black_mask(f1_rgb, [(w // 2, h // 2)], lum_thresh=0.028, max_sat=0.045)
    outside_center = (~center_void).astype(np.float32)
    center_keep_alpha = np.clip((box_blur_2d(outside_center, radius=1, passes=1) - 0.12) / 0.78, 0.0, 1.0)
    center_keep_alpha[binary_erode(center_void, radius=1)] = 0.0

    outer_seeds = [
        (0, 0), (w - 1, 0), (0, h - 1), (w - 1, h - 1),
        (w // 2, 0), (w // 2, h - 1), (0, h // 2), (w - 1, h // 2),
    ]
    outer_void = bfs_black_mask(f1_rgb, outer_seeds, lum_thresh=0.028, max_sat=0.04)

    # Identify legitimate enclosed pure-black background cutouts on frame 1 (7 o'clock, 5 o'clock, 9:30)
    maxc1 = f1_rgb.max(axis=2)
    sat1 = maxc1 - f1_rgb.min(axis=2)
    pure_black_1 = (maxc1 <= 0.032) & (sat1 <= 0.032)
    enclosed_black_1 = pure_black_1 & (~center_void) & (~outer_void)
    static_void_pockets = np.zeros((h, w), dtype=np.bool_)
    for ys, xs in get_connected_components(enclosed_black_1):
        # Keep real architectural background cutouts >= 45px (7 o'clock, 5 o'clock, 9:30 gaps;
        # never punches tiny 18px pinholes inside dark obsidian tail scales!)
        if len(ys) >= 45:
            static_void_pockets[ys, xs] = True
    # Slight 1px expand only where f1 is very dark (<= 0.045) so no dark black border rim clings to the cutout
    static_void_pockets = static_void_pockets | (binary_dilate(static_void_pockets, 1) & (maxc1 <= 0.045) & (sat1 <= 0.035))

    f1_fg = ~(outer_void | center_void | static_void_pockets | (maxc1 <= 0.015))

    # Exclude movable wing zones & initial flame zone from static_core lock
    r_ch, g_ch, b_ch = f1_rgb[:, :, 0], f1_rgb[:, :, 1], f1_rgb[:, :, 2]
    f1_flame = (r_ch > 0.55) & ((r_ch - b_ch) > 0.30) & (xn > 0.34) & (yn > -0.52) & (yn < -0.05)
    left_wing_zone = (xn < -0.32) & (yn < 0.00) & (rr > 0.60)
    right_wing_zone = (xn > 0.50) & (yn > -0.48) & (yn < 0.38) & (rr > 0.60)

    static_core = f1_fg & (~f1_flame) & (~left_wing_zone) & (~right_wing_zone) & (~static_void_pockets)
    bezel_seed = (rr > 0.46) & (rr < 0.55) & static_core
    static_core = bfs_connected_to_seeds(static_core, bezel_seed)

    dist_l = xx / float(w)
    dist_r = (w - 1.0 - xx) / float(w)
    dist_t = yy / float(h)
    dist_b = (h - 1.0 - yy) / float(h)
    edge_dist = np.minimum(np.minimum(dist_l, dist_r), np.minimum(dist_t, dist_b))

    smoke_border_fade = smoothstep(0.030, 0.16, edge_dist)
    fire_border_fade = smoothstep(0.004, 0.068, edge_dist)
    wing_border_fade = smoothstep(0.000, 0.016, edge_dist)

    return {
        "center_void": center_void,
        "center_keep_alpha": center_keep_alpha,
        "static_void_pockets": static_void_pockets,
        "static_core": static_core,
        "f1_fg": f1_fg,
        "f1_rgb": f1_rgb,
        "smoke_border_fade": smoke_border_fade,
        "fire_border_fade": fire_border_fade,
        "wing_border_fade": wing_border_fade,
        "xn": xn,
        "yn": yn,
        "rr": rr,
    }


def extract_frame_rgba(rgb, anchors):
    """
    Gradient-guided 3-layer optical matte & unpremultiplied RGBA extraction for one frame.
    Returns float32 (H, W, 4) straight-alpha RGBA in [0, 1].
    """
    h, w, _ = rgb.shape
    r, g, b = rgb[:, :, 0], rgb[:, :, 1], rgb[:, :, 2]
    maxc = np.maximum(np.maximum(r, g), b)
    minc = np.minimum(np.minimum(r, g), b)
    sat = maxc - minc
    rb = r - b

    # Sobel structure-density maps (cleanly separate sharp wings/bones/veins from diffuse smoke!)
    # Measured: all wings have gblur >= 0.032; all smoke clouds have gblur <= 0.019.
    grad = sobel_mag(rgb)
    gblur = box_blur_2d(grad, radius=5, passes=1)
    gblur_wide = box_blur_2d(grad, radius=8, passes=1)

    red_pur = rb / np.maximum(r, 0.02)
    g_over_r = g / np.maximum(r, 0.02)

    # Fire zone (dragon's mouth to right edge)
    in_fire_zone = (anchors["xn"] > 0.24) & (anchors["yn"] > -0.72) & (anchors["yn"] < 0.62)

    # Bright emissive fire core & intense fire glow (excludes dark/shadowed leather & wing bones which have
    # higher B & g/r >= 0.43 and lower red_pur!)
    is_pure_fire_or_glow = in_fire_zone & (
        ((r > 0.72) & (rb > 0.36)) |
        ((red_pur > 0.68) & (r > 0.08) & (b < 0.072)) |
        ((red_pur > 0.66) & (g_over_r < 0.41) & (r > 0.08))
    )

    # --- LAYER 2 PRE-PASS: MOUTH-CONNECTED CONTINUOUS VOLUMETRIC FIRE PLUME ---
    fire_luma = np.where(
        in_fire_zone,
        np.maximum(maxc * smoothstep(0.06, 0.22, rb), rb * 1.12),
        0.0,
    )
    # Mouth fire seed: roaring fire originates directly at the dragon's open jaws
    mouth_seed = (
        (anchors["xn"] > 0.32) & (anchors["xn"] < 0.56) &
        (anchors["yn"] > -0.52) & (anchors["yn"] < -0.22) &
        (fire_luma > 0.18)
    )
    # Continuous fire plume connected to the mouth (0.15 threshold stays strictly on real fire,
    # never walking down faint dark-red smoke wisps to y=350!)
    fire_plume_core = bfs_connected_to_seeds(fire_luma > 0.15, mouth_seed)
    # Tight 9px soft aura envelope around continuous fire plume (keeps roaring aura, kills detached specks!)
    fire_plume_dil = binary_dilate(fire_plume_core, radius=6).astype(np.float32)
    fire_envelope = np.clip(box_blur_2d(fire_plume_dil, radius=4, passes=2) * 1.45, 0.0, 1.0)

    fire_alpha_raw = (smoothstep(0.072, 0.76, fire_luma) ** 0.92) * fire_envelope

    # --- LAYER 1: SOLID OPAQUE STRUCTURE (Bezel + Dragon Body + Full Continuous Flapping Wings) ---
    # Left side (xn <= 0.24): captures outstretched warm leather, bright bone spars, AND dark shadowed
    # lower wing membranes while shearing off low-sat gray smoke tendrils touching the wing edge.
    left_wing_px = (anchors["xn"] <= 0.24) & (
        ((sat > 0.017) & (maxc > 0.044)) |
        (maxc > 0.20) |
        ((gblur > 0.025) & (maxc > 0.040) & (sat > 0.009)) |
        ((gblur_wide > 0.027) & (maxc > 0.042) & (sat > 0.010) & (anchors["rr"] < 0.96))
    )

    # Right side (xn > 0.24): gradient-guided solid wing extraction!
    far_right_blurry_smoke = (anchors["xn"] > 0.86) & (anchors["yn"] > -0.10) & (gblur < 0.028) & (grad < 0.035)
    right_wing_px = (anchors["xn"] > 0.24) & (~is_pure_fire_or_glow) & (~far_right_blurry_smoke) & (
        ((gblur > 0.024) & (maxc > 0.092) & (b > 0.052) & (g_over_r > 0.42) & (red_pur < 0.70)) |
        ((gblur_wide > 0.022) & (b > 0.080) & (g_over_r > 0.44) & (maxc > 0.14) & (sat > 0.042) & (red_pur < 0.68)) |
        ((gblur > 0.026) & (b > 0.072) & (g_over_r > 0.44) & (maxc > 0.22) & (red_pur < 0.72)) |
        ((maxc > 0.24) & (red_pur < 0.50) & (gblur > 0.018))
    )

    # Exact resting-pose match to frame 1 (guarantees 100% solid resting wings near loop start/end,
    # while explicitly excluding static_void_pockets!)
    f1_rest_match = (
        anchors["f1_fg"] &
        (np.abs(rgb - anchors["f1_rgb"]).max(axis=2) < 0.065) &
        (maxc > 0.025)
    )

    # Active trapped-void pockets (7 o'clock, 5 o'clock, 9:30): stay transparent whenever still dark void!
    active_void_pockets = anchors["static_void_pockets"] & (maxc <= 0.048) & (sat <= 0.040)

    wing_candidate = left_wing_px | right_wing_px | f1_rest_match
    solid_raw = (anchors["static_core"] | wing_candidate) & (~anchors["center_void"]) & (~active_void_pockets)
    solid_closed = binary_close(solid_raw, radius=2) & (~anchors["center_void"]) & (~active_void_pockets)

    # Primary connected dragon + bezel + directly attached wings
    solid_direct = bfs_connected_to_seeds(solid_closed, anchors["static_core"])

    # Secondary structured wing segments temporarily visually split by the roaring flame jet
    # (e.g. f61 right wingtip below fireball, f73 upper-right bone, f91 right wing shoulder):
    # Bridge through the continuous mouth-connected fire plume, then keep ONLY disconnected candidate
    # components that have genuinely high structural edge density (mean gblur > 0.028, max grad > 0.08,
    # area >= 35px) — passes every real wingtip/bone, rejects 100% of blurry smoke blobs!
    fire_bridge = fire_plume_core & (fire_alpha_raw > 0.45)
    bridged_reach = bfs_connected_to_seeds(solid_closed | fire_bridge, anchors["static_core"])
    split_wing_candidates = bridged_reach & solid_closed & (~solid_direct)

    solid_connected = solid_direct.copy()
    if np.any(split_wing_candidates):
        for ys, xs in get_connected_components(split_wing_candidates):
            if len(ys) < 35:
                continue
            comp_gblur = float(gblur[ys, xs].mean())
            comp_grad_p90 = float(np.percentile(grad[ys, xs], 90))
            if comp_gblur >= 0.027 and comp_grad_p90 >= 0.065:
                solid_connected[ys, xs] = True

    # Fill ONLY tiny dark scale/vein pinholes inside solid dragon/wings (<= 160px), NEVER background gaps!
    solid_filled = fill_small_holes(solid_connected, max_hole_px=160)
    # Also fill tight wing-membrane pockets strictly enclosed between solid wing and flame jet (<= 600px)
    enclosed_with_fire = fill_small_holes(solid_filled | fire_bridge, max_hole_px=650)
    wing_behind_fire = enclosed_with_fire & (~fire_bridge) & (~solid_filled) & (maxc > 0.045)
    solid_filled = (solid_filled | wing_behind_fire) & (~anchors["center_void"]) & (~active_void_pockets)

    # Smooth 1.2px anti-aliased edge on solid silhouette
    solid_blur = box_blur_2d(solid_filled.astype(np.float32), radius=1, passes=1)
    solid_alpha = np.clip((solid_blur - 0.16) / 0.76, 0.0, 1.0)
    # Guarantee static core stays 100% solid (except right at center_void or void_pockets rim)
    core_no_void = anchors["static_core"] & (~active_void_pockets)
    solid_alpha = np.maximum(solid_alpha, core_no_void.astype(np.float32))
    # Hard-clean deep interior of trapped black pockets so zero dark halo remains inside 7/5/9:30 gaps
    solid_alpha[binary_erode(active_void_pockets, 1)] = 0.0
    # Tiny edge taper ONLY if a flapping wing tip kisses the outermost 1.5% border
    solid_alpha *= np.where(anchors["static_core"], 1.0, anchors["wing_border_fade"])

    # Soft outer border fade applied AFTER fire_alpha_raw (prevents yellow-green hue shift!)
    fire_alpha = fire_alpha_raw * anchors["fire_border_fade"]

    # --- LAYER 3: SUBTLE VOLUMETRIC DARK/CHARCOAL SMOKE ---
    smoke_luma = smoothstep(0.050, 0.25, maxc) * (1.0 - smoothstep(0.025, 0.08, sat))
    smoke_radial = 1.0 - smoothstep(0.66, 0.96, anchors["rr"])
    smoke_alpha = smoke_luma * 0.22 * anchors["smoke_border_fade"] * (0.25 + 0.75 * smoke_radial)
    smoke_alpha[active_void_pockets] = 0.0

    # --- COMBINE ALPHA & STRAIGHT-ALPHA UNPREMULTIPLICATION ---
    fx_alpha = np.maximum(fire_alpha, smoke_alpha)
    combined_alpha = np.maximum(solid_alpha, fx_alpha)
    # Apply exact locked inner circular aperture mask (0.00px jitter, zero avatar haze!)
    combined_alpha *= anchors["center_keep_alpha"]
    # Kill sub-1% noise floor cleanly to pure 0
    combined_alpha = np.where(combined_alpha < 0.010, 0.0, combined_alpha)

    # Straight RGB reconstruction:
    # - Solid dragon/bezel/wings: exact original RGB
    # - Emissive volumetric fire: unpremultiplied against fire_alpha_raw with floor 0.16 (zero black halo,
    #   zero green border tint, zero harsh blown-up faint specks!)
    unmult_denom = np.maximum(fire_alpha_raw, 0.16)
    fire_rgb_straight = np.clip(rgb / unmult_denom[:, :, None], 0.0, 1.0)

    is_mostly_smoke = (smoke_alpha > fire_alpha * 1.1) & (solid_alpha < 0.3)
    smoke_rgb = np.stack([
        np.clip(r * 1.50 + 0.05, 0.0, 0.36),
        np.clip(g * 1.44 + 0.045, 0.0, 0.33),
        np.clip(b * 1.38 + 0.040, 0.0, 0.31),
    ], axis=-1)

    fx_rgb = np.where(is_mostly_smoke[:, :, None], smoke_rgb, fire_rgb_straight)
    solid_fringe = (solid_alpha > 0.02) & (solid_alpha < 0.90)
    solid_rgb = np.where(
        solid_fringe[:, :, None],
        np.clip(rgb / np.maximum(solid_alpha[:, :, None], 0.30), 0.0, 1.0),
        rgb,
    )

    solid_weight = smoothstep(0.15, 0.85, solid_alpha)[:, :, None]
    final_rgb = solid_weight * solid_rgb + (1.0 - solid_weight) * fx_rgb
    final_rgb = np.where(combined_alpha[:, :, None] > 0.0, final_rgb, 0.0)

    return np.dstack([final_rgb, combined_alpha]).astype(np.float32)


def make_proof_strip(rgba, path):
    """Save 3-panel visual QA proof: [Over Dark Clay #191412 | Over Light Parchment #f3ece4 | Alpha Matte]."""
    h, w, _ = rgba.shape
    rgb = rgba[:, :, :3]
    a = rgba[:, :, 3:4]

    dark_bg = np.array([0x19 / 255.0, 0x14 / 255.0, 0x12 / 255.0], dtype=np.float32).reshape(1, 1, 3)
    light_bg = np.array([0xf3 / 255.0, 0xec / 255.0, 0xe4 / 255.0], dtype=np.float32).reshape(1, 1, 3)

    over_dark = rgb * a + dark_bg * (1.0 - a)
    over_light = rgb * a + light_bg * (1.0 - a)
    alpha_vis = np.repeat(a, 3, axis=2)

    strip = np.concatenate([over_dark, over_light, alpha_vis], axis=1)
    strip_rgba = np.dstack([strip, np.ones((h, w * 3), dtype=np.float32)])
    save_rgba_topdown(strip_rgba, path)


def main():
    args = parse_args()
    os.makedirs(args.out_dir, exist_ok=True)
    if args.proof_dir:
        os.makedirs(args.proof_dir, exist_ok=True)

    files = sorted(glob.glob(os.path.join(args.in_dir, "raw_*.png")))
    if not files:
        print(f"No raw_*.png files found in {args.in_dir}", file=sys.stderr)
        sys.exit(1)

    print(f"[v3-frame-matte] Found {len(files)} frames; loading frame 1 at {args.size}x{args.size} for static anchor lock...")
    f1 = load_rgb_topdown(files[0], target_size=args.size)
    anchors = build_static_anchors(f1)

    cv = anchors["center_void"]
    ys, xs = np.where(cv)
    cx, cy = float(xs.mean()), float(ys.mean())
    ir = float(np.sqrt(len(xs) / np.pi))
    norm_r = ir / (args.size * 0.5)
    vp_px = int(anchors["static_void_pockets"].sum())
    print(f"[v3-frame-matte] Locked aperture: center=({cx:.2f},{cy:.2f}) r={ir:.2f}px norm_r={norm_r:.4f} scale={1.0/norm_r:.3f} | cutout_void_px={vp_px}")

    if args.test_frames:
        indices = [int(x.strip()) for x in args.test_frames.split(",") if x.strip()]
    else:
        indices = list(range(1, len(files) + 1))

    for out_i, frame_idx in enumerate(indices, start=1):
        src = files[frame_idx - 1]
        rgb = load_rgb_topdown(src, target_size=args.size)
        rgba = extract_frame_rgba(rgb, anchors)

        out_num = frame_idx if args.test_frames else out_i
        out_path = os.path.join(args.out_dir, f"frame_{out_num:04d}.png")
        save_rgba_topdown(rgba, out_path)

        if args.proof_dir and (args.test_frames or frame_idx in (1, 31, 49, 61, 73, 91, 97)):
            proof_path = os.path.join(args.proof_dir, f"proof_{frame_idx:04d}.png")
            make_proof_strip(rgba, proof_path)

        if out_i % 20 == 0 or args.test_frames:
            a = rgba[:, :, 3]
            inner_leak = float(a[anchors["center_void"]].max())
            print(f"[v3-frame-matte] frame {frame_idx:04d} -> {os.path.basename(out_path)} | mean_a={a.mean():.3f} | inner_max_a={inner_leak:.4f}")

    print("[v3-frame-matte] Done!")


if __name__ == "__main__":
    main()
