"""
HearthWrite Atlas Broadleaf Tree Overhaul & Soft-Sprite Crispness Pass
======================================================================
Replaces low-quality metaball/blob broadleaf tree & bush sprites across all 5
exterior pixel atlases (fantasy, contemporary, historical, postApoc, scifi)
with native 128px+ pixel-art sprites featuring:
  - Unified smooth-min 3D SDF slender trunk-to-root geometry
  - Z-buffered tiered 3D boughs with inter-bough cast shadows & fine stippling
  - Wide twin-crown layered botanical pixel-art Weeping Willow
  - Cohesive multi-tree broadleaf groves composited from the new trees
Also runs a conservative contrast/sharpness normalization pass on soft legacy
building sprites (e.g., m70-colonial-house) while preserving all evergreens intact.
"""
import json, math, os, random
from pathlib import Path
from PIL import Image, ImageEnhance, ImageFilter, ImageStat

ATLAS_DIR = Path(__file__).resolve().parent.parent / "frontend" / "public" / "atlas-pixel-atlases"

def bezier2(p0, p1, p2, t):
    u = 1.0 - t
    return (
        u * u * p0[0] + 2 * u * t * p1[0] + t * t * p2[0],
        u * u * p0[1] + 2 * u * t * p1[1] + t * t * p2[1],
        u * u * p0[2] + 2 * u * t * p1[2] + t * t * p2[2],
    )

def smin(a, b, k):
    h = max(k - abs(a - b), 0.0) / k
    return min(a, b) - h * h * k * 0.25

def dist_seg_3d(px, py, pz, ax, ay, az, bx, by, bz, ra, rb):
    abx, aby, abz = bx - ax, by - ay, bz - az
    apx, apy, apz = px - ax, py - ay, pz - az
    ab2 = abx * abx + aby * aby + abz * abz
    t = 0.0 if ab2 < 1e-6 else max(0.0, min(1.0, (apx * abx + apy * aby + apz * abz) / ab2))
    cx, cy, cz = ax + abx * t, ay + aby * t, az + abz * t
    r = ra + (rb - ra) * t
    return math.sqrt((px - cx) ** 2 + (py - cy) ** 2 + (pz - cz) ** 2) - r

def render_sdf_trunk(px, w, h, cx, base_y, trunk_h, trunk_r, palette, seed=1, lean=1.0, birch=False, mangrove=False):
    bark = palette["bark"]
    lx_dir, ly_dir, lz_dir = -0.56, -0.44, 0.70
    top_y = base_y - trunk_h
    sgn = 1.0 if lean >= 0 else -1.0
    sway = 1.8 * abs(lean)
    segs = []

    def add_curve(p0, p1, p2, r_fn, n=8):
        pts = [bezier2(p0, p1, p2, i / n) for i in range(n + 1)]
        for i in range(n):
            segs.append((pts[i][0], pts[i][1], pts[i][2], pts[i+1][0], pts[i+1][1], pts[i+1][2], r_fn(i / n), r_fn((i + 1) / n)))

    p_top = (cx, top_y - 3.0, 0.0)
    p_mid = (cx + sgn * sway * 0.65, top_y + trunk_h * 0.48, 1.5)
    p_bot = (cx, base_y - (8.0 if mangrove else 4.0), 2.0)

    add_curve(p_top, p_mid, p_bot, lambda t: trunk_r * (0.72 - 0.14 * math.sin(t * math.pi) + 0.16 * (t ** 2.4)), n=9)

    crotch = bezier2(p_top, p_mid, p_bot, 0.25)
    add_curve(crotch, (crotch[0] - trunk_r * 1.15, crotch[1] - trunk_h * 0.16, -1.0), (crotch[0] - trunk_r * 2.10, top_y - 7.5, -3.5), lambda t: trunk_r * (0.54 * (1.0 - 0.50 * t)), n=6)
    add_curve(crotch, (crotch[0] + trunk_r * 1.15, crotch[1] - trunk_h * 0.16, -1.0), (crotch[0] + trunk_r * 2.10, top_y - 7.5, -3.5), lambda t: trunk_r * (0.54 * (1.0 - 0.50 * t)), n=6)

    r_start = bezier2(p_top, p_mid, p_bot, 0.62 if mangrove else 0.74)
    root_spread = 1.28 if mangrove else 1.0
    add_curve((r_start[0] - trunk_r * 0.22, r_start[1], r_start[2] + 0.5), (cx - trunk_r * 1.15 * root_spread, base_y - 2.5, 3.0), (cx - trunk_r * 2.20 * root_spread, base_y + 1.8, 1.2), lambda t: trunk_r * (0.42 * (1.0 - 0.80 * (t ** 0.95))), n=7)
    add_curve((r_start[0] - trunk_r * 0.08, r_start[1] + 1.0, r_start[2] + 1.5), (cx - trunk_r * 0.45 * root_spread, base_y - 0.5, 7.0), (cx - trunk_r * 1.05 * root_spread, base_y + 3.8, 8.0), lambda t: trunk_r * (0.37 * (1.0 - 0.78 * (t ** 0.95))), n=6)
    add_curve((r_start[0] + trunk_r * 0.08, r_start[1] + 1.0, r_start[2] + 1.5), (cx + trunk_r * 0.45 * root_spread, base_y - 0.5, 7.0), (cx + trunk_r * 1.05 * root_spread, base_y + 3.8, 8.0), lambda t: trunk_r * (0.37 * (1.0 - 0.78 * (t ** 0.95))), n=6)
    add_curve((r_start[0] + trunk_r * 0.22, r_start[1], r_start[2] + 0.5), (cx + trunk_r * 1.15 * root_spread, base_y - 2.5, 3.0), (cx + trunk_r * 2.20 * root_spread, base_y + 1.8, 1.2), lambda t: trunk_r * (0.42 * (1.0 - 0.80 * (t ** 0.95))), n=7)

    k_blend = trunk_r * (0.30 if mangrove else 0.38)

    def sdf(x, y, z):
        d = 999.0
        for (ax, ay, az, bx, by, bz, ra, rb) in segs:
            ds = dist_seg_3d(x, y, z, ax, ay, az, bx, by, bz, ra, rb)
            d = smin(d, ds, k_blend)
        ang = math.atan2(z - 1.5, x - cx)
        flute = math.sin(ang * 7.0 + math.sin(y * 0.14 + seed) * 0.85) * 0.36
        return max(d + flute, y - (base_y + 4.8))

    x0 = max(2, int(cx - trunk_r * 3.2 * root_spread))
    x1 = min(w - 3, int(cx + trunk_r * 3.2 * root_spread))
    y0 = max(2, int(top_y - 10))
    y1 = min(h - 3, int(base_y + 6))

    bayer = ((0, 2), (3, 1))
    thresholds = (0.16, 0.30, 0.45, 0.62, 0.79)
    eps = 0.65

    for y in range(y0, y1 + 1):
        for x in range(x0, x1 + 1):
            z = 18.0
            hit = False
            for _ in range(28):
                d = sdf(x, y, z)
                if d < 0.12:
                    hit = True
                    break
                z -= max(0.55, d * 0.85)
                if z < -14.0:
                    break
            if not hit:
                continue
            nx = sdf(x + eps, y, z) - sdf(x - eps, y, z)
            ny = sdf(x, y + eps, z) - sdf(x, y - eps, z)
            nz = sdf(x, y, z + eps) - sdf(x, y, z - eps)
            nlen = math.sqrt(nx * nx + ny * ny + nz * nz) or 1.0
            nx /= nlen; ny /= nlen; nz /= nlen
            ndotl = max(0.0, nx * lx_dir + ny * ly_dir + nz * lz_dir)
            ang = math.atan2(z - 1.5, x - cx)
            bark_grain = math.sin(ang * 13.0 + math.sin(y * 0.22 + seed) * 1.4) * 0.08
            ao_sample = sdf(x - lx_dir * 2.2, y - ly_dir * 2.2, z + lz_dir * 2.2)
            crevice_ao = max(0.55, min(1.0, 0.55 + ao_sample * 0.22))
            rim_bounce = 0.08 if (nx > 0.55 and nz < 0.60) else 0.0
            lum = (0.06 + ndotl * 0.88 + bark_grain + rim_bounce) * crevice_ao
            # Birch horizontal dark lenticel bands
            if birch and ((y + int(math.sin(x * 0.35 + seed) * 1.5)) % 7 == 0) and (abs(x - cx) < trunk_r * 0.65):
                lum *= 0.32
            canopy_line = top_y + trunk_h * (0.40 + 0.14 * ((x - cx) / max(1.0, trunk_r * 2.4)))
            if y < canopy_line:
                depth = min(1.0, (canopy_line - y) / max(1.0, trunk_h * 0.28))
                lum *= (1.0 - 0.60 * depth)
            if y > base_y + 1.5:
                lum *= 0.78
            vv = lum + (bayer[y & 1][x & 1] - 1.5) * 0.025
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            px[x, y] = bark[ti]

def render_pixel_willow(w, h, palette, seed=51):
    canvas = Image.new("RGBA", (w, h), (0, 0, 0, 0))
    px = canvas.load()
    outline = palette["outline"]
    leaves = palette["leaves"]
    cx = w // 2
    base_y = h - 8
    lx_dir, ly_dir, lz_dir = -0.54, -0.50, 0.67

    render_sdf_trunk(px, w, h, cx - 2, base_y, int(h * 0.46), max(7.0, w * 0.062), palette, seed=seed, lean=-1.15)

    zbuf = [[-999.0 for _ in range(w)] for _ in range(h)]
    lbuf = [[None for _ in range(w)] for _ in range(h)]
    cbuf = [[-1 for _ in range(w)] for _ in range(h)]

    cascades = [
        (0,   0, int(h * 0.30), int(h * 0.85), w * 0.24, w * 0.42, 0.14, 7.0,  0.0, 0.42),
        (1, -34, int(h * 0.32), int(h * 0.86), w * 0.13, w * 0.22, 0.56, 5.0, -5.5, 0.94),
        (2,  34, int(h * 0.34), int(h * 0.86), w * 0.13, w * 0.22, 0.48, 5.0,  5.5, 0.66),
        (3, -18, int(h * 0.22), int(h * 0.80), w * 0.15, w * 0.21, 0.74, 5.5, -2.5, 1.02),
        (4,  19, int(h * 0.24), int(h * 0.79), w * 0.15, w * 0.21, 0.68, 5.5,  2.5, 0.80),
        (5, -10, int(h * 0.15), int(h * 0.54), w * 0.16, w * 0.26, 0.92, 5.5, -1.5, 1.10),
        (6,  11, int(h * 0.18), int(h * 0.52), w * 0.15, w * 0.24, 0.86, 5.0,  1.5, 0.94),
    ]

    for (cid, cx_off, y_top, y_bot, rx_top, rx_bot, z_base, pleats, out_sweep, lum_mul) in cascades:
        bcx = cx + cx_off
        span_y = max(1.0, y_bot - y_top)
        for y in range(max(2, y_top - 3), min(h - 3, y_bot + 12)):
            t_raw = (y - y_top) / span_y
            if t_raw < 0.0:
                continue
            tc = min(1.0, t_raw)
            arch = math.sin(tc * math.pi * 0.5) ** 0.56
            cur_rx = rx_top + (rx_bot - rx_top) * arch
            if t_raw < 0.22:
                cap_u = (0.22 - t_raw) / 0.22
                cur_rx *= (0.40 + 0.60 * math.sqrt(max(0.0, 1.0 - cap_u * cap_u)))
            cur_cx = bcx + out_sweep * (tc ** 1.3)
            x0, x1 = max(2, int(cur_cx - cur_rx - 3)), min(w - 3, int(cur_cx + cur_rx + 3))
            for x in range(x0, x1 + 1):
                nx = (x - cur_cx) / max(1.0, cur_rx)
                if abs(nx) > 1.0:
                    continue
                pleat_ang = nx * pleats + math.sin(tc * 2.2 + cid * 1.4) * 0.18
                pleat_w = math.sin(pleat_ang * math.pi)
                pleat_sl = math.cos(pleat_ang * math.pi) * 0.30
                frond_wave = (
                    0.075 * math.sin(nx * pleats * 1.8 + cid * 2.1)
                    + 0.055 * math.cos(nx * pleats * 3.7 - cid * 1.3)
                    + 0.032 * math.sin(nx * pleats * 7.1 + cid)
                )
                arch_lift = 0.0
                if cid in (3, 4) and abs(x - (cx - 1)) < w * 0.12:
                    au = (x - (cx - 1)) / (w * 0.12)
                    arch_lift = math.sqrt(max(0.0, 1.0 - au * au)) * 0.24
                max_t = 0.96 + frond_wave - arch_lift
                if t_raw > max_t:
                    continue
                if t_raw > max_t - 0.18:
                    tip_p = (t_raw - (max_t - 0.18)) / 0.18
                    if math.sin((x - cur_cx) * 1.35 + cid * 1.7) < (tip_p * 1.25 - 0.52):
                        continue
                if abs(nx) > 0.94 - 0.05 * abs(math.sin(y * 0.45 + cid)):
                    continue
                nz_d = math.sqrt(max(0.02, 1.0 - nx * nx))
                ny_d = -0.72 * (1.0 - arch) + 0.16 * tc
                z = z_base + nz_d * 0.34 + pleat_w * 0.05
                if z <= zbuf[y][x]:
                    continue
                nnx = nx * 0.80 + pleat_sl * 0.38
                nny, nnz = ny_d, nz_d
                nlen = math.sqrt(nnx * nnx + nny * nny + nnz * nnz) or 1.0
                ndotl = max(0.0, (nnx * lx_dir + nny * ly_dir + nnz * lz_dir) / nlen)
                g_sun = -((x - cx) / (w * 0.55)) * 0.16 - ((y - h * 0.34) / (h * 0.55)) * 0.14
                flow_u = (x - cur_cx) * 0.55
                strand = math.sin(flow_u * 2.1 + math.sin(y * 0.22) * 0.9) * 0.08
                leaf_scale = math.sin(y * 1.05 + flow_u * 0.8) * 0.045
                fold_ao = pleat_w * 0.10
                tip_fade = -0.18 * (tc ** 1.45)
                lum = (0.12 + ndotl * 0.74 + g_sun + strand + leaf_scale + fold_ao + tip_fade) * lum_mul
                zbuf[y][x], lbuf[y][x], cbuf[y][x] = z, lum, cid

    sh_d = [[0.0 for _ in range(w)] for _ in range(h)]
    for y in range(3, h - 3):
        for x in range(3, w - 3):
            cid = cbuf[y][x]
            if cid < 0:
                continue
            zh = zbuf[y][x]
            for step in (1, 2, 3):
                sx, sy = x - step, y - step
                if sx >= 0 and sy >= 0 and cbuf[sy][sx] >= 0 and cbuf[sy][sx] != cid and zbuf[sy][sx] > zh + 0.05:
                    sh_d[y][x] = min(sh_d[y][x], -0.26 if step == 1 else (-0.15 if step == 2 else -0.08))
                    break

    bayer = ((0, 2), (3, 1))
    thresholds = (0.17, 0.29, 0.42, 0.56, 0.70, 0.84)
    for y in range(h):
        for x in range(w):
            v = lbuf[y][x]
            if v is None or (cbuf[y][x] == 0 and px[x, y][3] > 0):
                continue
            vv = (v + sh_d[y][x]) + (bayer[y & 1][x & 1] - 1.5) * 0.025
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            px[x, y] = leaves[ti]

    out = canvas.copy()
    opx = out.load()
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if px[x, y][3] == 0:
                if px[x-1, y][3] > 0 or px[x+1, y][3] > 0 or px[x, y-1][3] > 0 or px[x, y+1][3] > 0:
                    opx[x, y] = outline
    return out

def render_pixel_broadleaf(w, h, palette, seed=1, style="oak", fruit_col=None):
    if style == "willow":
        return render_pixel_willow(w, h, palette, seed=seed)

    rng = random.Random(seed)
    canvas = Image.new("RGBA", (w, h), (0, 0, 0, 0))
    px = canvas.load()
    outline = palette["outline"]
    leaves = palette["leaves"]
    cx = w // 2
    base_y = h - 8
    lx_dir, ly_dir, lz_dir = -0.52, -0.58, 0.63

    if style != "bush":
        lean_val = 1.0 if seed % 2 == 0 else -1.0
        tr = max(6.2, w * (0.056 if style == "birch" else 0.068))
        render_sdf_trunk(px, w, h, cx, base_y, int(h * 0.39), tr, palette, seed=seed, lean=lean_val, birch=(style == "birch"), mangrove=(style == "mangrove"))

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
        # Balanced, full oval-dome birch crown centered cleanly over the white trunk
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
        # Balanced full broadleaf crown centered cleanly over the trunk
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

    zbuf = [[-999.0 for _ in range(w)] for _ in range(h)]
    lbuf = [[None for _ in range(w)] for _ in range(h)]
    bough_id = [[-1 for _ in range(w)] for _ in range(h)]

    for idx, (bx, by, bz, rx, ry, rz) in enumerate(boughs):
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
                ndotl = max(0.0, (nnx * lx_dir + nny * ly_dir + nnz * lz_dir) / nlen)
                g_bias = -((x - cx) / (w * 0.5)) * 0.07 - ((y - h * 0.36) / (h * 0.45)) * 0.20
                underside = -0.20 * max(0.0, ny * 0.82 + nx * 0.15)
                rim_ao = -0.10 if (r_eff > 0.86 and (ny > 0.12 or nx > 0.30)) else 0.0
                sun_rim = 0.10 if (r_eff > 0.68 and (nx * lx_dir + ny * ly_dir) > 0.45) else 0.0
                zbuf[y][x] = z
                lbuf[y][x] = 0.16 + ndotl * 0.74 + g_bias + underside + rim_ao + sun_rim
                bough_id[y][x] = idx

    sh_d = [[0.0 for _ in range(w)] for _ in range(h)]
    for y in range(3, h - 3):
        for x in range(3, w - 3):
            bid = bough_id[y][x]
            if bid < 0:
                continue
            zh = zbuf[y][x]
            for step in (1, 2, 3):
                sx, sy = x - step, y - step
                if sx >= 0 and sy >= 0 and bough_id[sy][sx] >= 0 and bough_id[sy][sx] != bid and zbuf[sy][sx] > zh + 0.05:
                    sh_d[y][x] = min(sh_d[y][x], -0.28 if step == 1 else (-0.18 if step == 2 else -0.10))
                    break
    for y in range(h):
        for x in range(w):
            if lbuf[y][x] is not None:
                lbuf[y][x] += sh_d[y][x]

    for idx, (bx, by, bz, rx, ry, rz) in enumerate(boughs):
        tuft_n = int(rx * ry * 0.085)
        for _ in range(tuft_n):
            ang = rng.uniform(0, math.tau)
            rad = (rng.random() ** 0.62) * 0.84
            kx = int(bx + math.cos(ang) * rx * rad)
            ky = int(by + math.sin(ang) * ry * rad)
            if not (3 <= kx < w - 3 and 3 <= ky < h - 6):
                continue
            if bough_id[ky][kx] != idx or lbuf[ky][kx] is None:
                continue
            base_l = lbuf[ky][kx]
            for dy, dx, dlt in [(-1, 0, 0.10), (0, -1, 0.08), (0, 0, 0.05), (1, 0, -0.11), (1, 1, -0.12)]:
                tx, ty = kx + dx, ky + dy
                if 2 <= tx < w - 2 and 2 <= ty < h - 5 and bough_id[ty][tx] == idx and lbuf[ty][tx] is not None:
                    lbuf[ty][tx] = max(0.02, min(1.08, base_l + dlt))

    bayer = ((0, 2), (3, 1))
    thresholds = (0.18, 0.30, 0.43, 0.56, 0.69, 0.83)
    for y in range(h):
        for x in range(w):
            v = lbuf[y][x]
            if v is None:
                continue
            vv = v + (bayer[y & 1][x & 1] - 1.5) * 0.028
            ti = 0
            for th in thresholds:
                if vv >= th:
                    ti += 1
            px[x, y] = leaves[ti]

    # Optional crisp orchard apples/berries
    if fruit_col is not None:
        for _ in range(18):
            fx = rng.randint(int(w * 0.24), int(w * 0.76))
            fy = rng.randint(int(h * 0.20), int(h * 0.56))
            if bough_id[fy][fx] >= 0:
                px[fx, fy] = fruit_col[0]
                if fx + 1 < w: px[fx + 1, fy] = fruit_col[1]
                if fy + 1 < h: px[fx, fy + 1] = fruit_col[1]
                if fx + 1 < w and fy + 1 < h: px[fx + 1, fy + 1] = fruit_col[2]

    out = canvas.copy()
    opx = out.load()
    for y in range(1, h - 1):
        for x in range(1, w - 1):
            if px[x, y][3] == 0:
                if px[x-1, y][3] > 0 or px[x+1, y][3] > 0 or px[x, y-1][3] > 0 or px[x, y+1][3] > 0:
                    opx[x, y] = outline
    return out

def compose_grove(tree_main, tree_left, tree_right=None, bush=None, w=184, h=156):
    """Composites a cohesive, non-symmetric 3-tree broadleaf grove from distinct seeded trees."""
    g = Image.new("RGBA", (w, h), (0, 0, 0, 0))
    right_src = tree_right if tree_right is not None else tree_left
    # Back center tallest tree (slightly nestled so cluster reads as a balanced dome, not a pointy pyramid)
    g.alpha_composite(tree_main, ((w - tree_main.width) // 2, 4))
    # Distinct mid-left & mid-right flanking trees with subtle organic height/scale asymmetry (no clone symmetry!)
    lw, lh = int(tree_left.width * 0.85), int(tree_left.height * 0.85)
    rw, rh = int(right_src.width * 0.81), int(right_src.height * 0.81)
    t_l = tree_left.resize((lw, lh), Image.Resampling.NEAREST)
    t_r = right_src.resize((rw, rh), Image.Resampling.NEAREST)
    inset_l = max(4, (w - int(lw * 1.72)) // 2)
    inset_r = max(4, (w - int(rw * 1.72)) // 2 - 1)
    g.alpha_composite(t_l, (inset_l, h - lh - 2))
    g.alpha_composite(t_r, (w - rw - inset_r, h - rh - 5))
    if bush is not None:
        b_s = bush.resize((int(bush.width * 0.68), int(bush.height * 0.68)), Image.Resampling.NEAREST)
        g.alpha_composite(b_s, ((w - b_s.width) // 2 + 2, h - b_s.height - 2))
    bbox = g.getbbox()
    return g.crop(bbox) if bbox else g

PALETTES = {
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
    "willow": {
        "outline": (16, 32, 24, 255),
        "bark": [(26, 20, 14, 255), (44, 34, 24, 255), (68, 54, 38, 255), (96, 78, 54, 255), (128, 104, 74, 255), (156, 132, 96, 255)],
        "leaves": [(20, 48, 36, 255), (30, 68, 48, 255), (46, 94, 62, 255), (68, 124, 74, 255), (100, 156, 88, 255), (142, 192, 110, 255), (186, 226, 142, 255)],
    },
    "swamp_willow": {
        "outline": (14, 26, 20, 255),
        "bark": [(24, 22, 16, 255), (40, 36, 26, 255), (62, 56, 40, 255), (88, 78, 56, 255), (116, 104, 76, 255), (142, 130, 96, 255)],
        "leaves": [(18, 40, 28, 255), (28, 56, 38, 255), (42, 78, 48, 255), (60, 104, 58, 255), (84, 132, 68, 255), (118, 164, 86, 255), (154, 194, 112, 255)],
    },
    "bush": {
        "outline": (16, 28, 16, 255),
        "bark": [(28, 17, 10, 255), (48, 30, 18, 255), (74, 48, 28, 255), (106, 72, 44, 255), (140, 98, 62, 255), (172, 126, 84, 255)],
        "leaves": [(20, 42, 20, 255), (30, 60, 28, 255), (46, 86, 38, 255), (64, 114, 46, 255), (88, 144, 56, 255), (122, 178, 74, 255), (162, 210, 102, 255)],
    },
    "postapoc_oak": {
        "outline": (28, 24, 18, 255),
        "bark": [(26, 20, 16, 255), (44, 34, 26, 255), (66, 52, 40, 255), (92, 74, 56, 255), (118, 96, 74, 255), (144, 118, 92, 255)],
        "leaves": [(36, 40, 24, 255), (52, 56, 32, 255), (74, 78, 42, 255), (98, 100, 52, 255), (124, 122, 64, 255), (152, 146, 82, 255), (182, 172, 104, 255)],
    },
    "mutated": {
        "outline": (30, 22, 18, 255),
        "bark": [(28, 20, 22, 255), (48, 34, 36, 255), (72, 52, 52, 255), (98, 74, 70, 255), (126, 98, 90, 255), (154, 122, 110, 255)],
        "leaves": [(44, 46, 20, 255), (68, 70, 26, 255), (98, 96, 32, 255), (132, 126, 38, 255), (166, 158, 46, 255), (198, 188, 62, 255), (228, 218, 92, 255)],
    },
    "scifi_oak": {
        "outline": (14, 30, 34, 255),
        "bark": [(24, 26, 32, 255), (40, 44, 52, 255), (62, 68, 78, 255), (86, 94, 106, 255), (114, 124, 138, 255), (144, 156, 170, 255)],
        "leaves": [(18, 48, 46, 255), (26, 70, 64, 255), (38, 98, 86, 255), (54, 130, 112, 255), (76, 164, 138, 255), (108, 198, 168, 255), (148, 232, 202, 255)],
    },
}

def normalize_soft_sprite(crop):
    """Conservatively lifts contrast & sharpness on unusually soft/washed-out legacy sprites."""
    alpha = crop.split()[3]
    rgb = crop.convert("RGB")
    # Measure edge contrast strictly on opaque pixels
    edges = rgb.convert("L").filter(ImageFilter.FIND_EDGES)
    stat = ImageStat.Stat(edges, mask=alpha)
    mean_edge = stat.mean[0] if stat.mean else 40.0
    if mean_edge >= 26.0:
        return crop, False
    rgb = ImageEnhance.Contrast(rgb).enhance(1.16)
    rgb = ImageEnhance.Sharpness(rgb).enhance(1.40)
    out = rgb.convert("RGBA")
    out.putalpha(alpha)
    return out, True

def patch_atlas(genre, replacements):
    json_path = os.path.join(ATLAS_DIR, f"{genre}_atlas.json")
    webp_path = os.path.join(ATLAS_DIR, f"{genre}_atlas.webp")
    meta = json.load(open(json_path, "r", encoding="utf-8"))
    img = Image.open(webp_path).convert("RGBA")
    w, h = img.size

    # 1. Soft-sprite crispness normalization pass on non-replaced building sprites
    norm_count = 0
    for s in meta["sprites"]:
        if s["slug"] in replacements:
            continue
        if s.get("shadowKind") == "building" and s["w"] >= 48 and s["h"] >= 48:
            crop = img.crop((s["x"], s["y"], s["x"] + s["w"], s["y"] + s["h"]))
            fixed, changed = normalize_soft_sprite(crop)
            if changed:
                img.paste(fixed, (s["x"], s["y"]))
                norm_count += 1

    # 2. Pack replacement broadleaf tree sprites cleanly into a new bottom shelf (zero overlap!)
    pad = 4
    cur_x = pad
    shelf_y = h + pad
    row_h = 0
    placements = []
    by_slug = {s["slug"]: s for s in meta["sprites"]}

    for slug, sp in replacements.items():
        if slug not in by_slug:
            continue
        sw, sh = sp.size
        if cur_x + sw + pad > w:
            cur_x = pad
            shelf_y += row_h + pad
            row_h = 0
        placements.append((slug, sp, cur_x, shelf_y, sw, sh))
        cur_x += sw + pad
        row_h = max(row_h, sh)

    new_h = shelf_y + row_h + pad if placements else h
    out_img = Image.new("RGBA", (w, new_h), (0, 0, 0, 0))
    out_img.paste(img, (0, 0))

    for (slug, sp, px0, py0, sw, sh) in placements:
        out_img.paste(sp, (px0, py0), sp)
        rec = by_slug[slug]
        rec["x"] = px0
        rec["y"] = py0
        rec["w"] = sw
        rec["h"] = sh
        rec["anchorX"] = sw // 2
        rec["anchorY"] = sh - 6

    meta["height"] = new_h
    out_img.save(webp_path, "WEBP", lossless=True, method=4, exact=True)
    with open(json_path, "w", encoding="utf-8") as f:
        json.dump(meta, f, indent=2)
    print(f"[{genre}] patched {len(placements)} broadleaf tree/bush sprites, normalized {norm_count} soft buildings -> {w}x{new_h}")
    return w, new_h

def main():
    print("Generating Rev 8 broadleaf tree & bush sprites...")
    oak = render_pixel_broadleaf(128, 136, PALETTES["oak"], seed=12, style="oak")
    ancient_oak = render_pixel_broadleaf(136, 140, PALETTES["oak"], seed=19, style="oak")
    autumn = render_pixel_broadleaf(128, 136, PALETTES["autumn"], seed=23, style="oak")
    maple = render_pixel_broadleaf(128, 136, PALETTES["maple"], seed=29, style="oak")
    blossom = render_pixel_broadleaf(128, 136, PALETTES["blossom"], seed=38, style="oak")
    willow = render_pixel_willow(152, 128, PALETTES["willow"], seed=51)
    swamp_willow = render_pixel_willow(152, 128, PALETTES["swamp_willow"], seed=57)
    birch = render_pixel_broadleaf(124, 134, PALETTES["birch"], seed=41, style="birch")
    apple = render_pixel_broadleaf(124, 132, PALETTES["oak"], seed=63, style="oak", fruit_col=((238, 62, 52, 255), (192, 34, 30, 255), (124, 18, 18, 255)))
    mangrove = render_pixel_broadleaf(126, 134, PALETTES["swamp_willow"], seed=67, style="mangrove")
    bush = render_pixel_broadleaf(96, 78, PALETTES["bush"], seed=73, style="bush")

    postapoc_oak = render_pixel_broadleaf(128, 136, PALETTES["postapoc_oak"], seed=14, style="oak")
    postapoc_bush = render_pixel_broadleaf(96, 78, PALETTES["postapoc_oak"], seed=75, style="bush")
    mutated = render_pixel_broadleaf(128, 136, PALETTES["mutated"], seed=81, style="oak")
    scifi_oak = render_pixel_broadleaf(128, 136, PALETTES["scifi_oak"], seed=16, style="oak")
    scifi_bush = render_pixel_broadleaf(96, 78, PALETTES["scifi_oak"], seed=77, style="bush")

    # Distinct non-symmetric flanking tree variants so groves never mirror/clone identical side trees
    oak_right = render_pixel_broadleaf(128, 136, PALETTES["oak"], seed=113, style="oak")
    autumn_right = render_pixel_broadleaf(128, 136, PALETTES["autumn"], seed=127, style="oak")
    blossom_left = render_pixel_broadleaf(128, 136, PALETTES["blossom"], seed=139, style="oak")
    blossom_right = render_pixel_broadleaf(128, 136, PALETTES["blossom"], seed=149, style="oak")
    birch_left = render_pixel_broadleaf(124, 134, PALETTES["birch"], seed=157, style="birch")
    birch_right = render_pixel_broadleaf(124, 134, PALETTES["birch"], seed=167, style="birch")
    bush_left = render_pixel_broadleaf(96, 78, PALETTES["bush"], seed=173, style="bush")
    bush_right = render_pixel_broadleaf(96, 78, PALETTES["bush"], seed=181, style="bush")

    # Cohesive non-symmetric broadleaf groves
    oak_grove = compose_grove(ancient_oak, oak, oak_right, bush)
    autumn_grove = compose_grove(autumn, maple, autumn_right, None)
    blossom_grove = compose_grove(blossom, blossom_left, blossom_right, None)
    birch_thicket = compose_grove(birch, birch_left, birch_right, bush, w=178, h=148)
    woodland_thicket = compose_grove(bush, bush_left, bush_right, None, w=146, h=92)

    updates = {
        "fantasy": {
            "40-oak-tree": oak,
            "44-bush": bush,
            "f17-autumn-oak": autumn,
            "f18-blossom-tree": blossom,
            "f19-willow-tree": willow,
            "n01-ancient-oak": ancient_oak,
            "n02-birch-grove": birch,
            "n06-swamp-willow": swamp_willow,
            "n11-orchard-apple": apple,
            "n12-autumn-maple": maple,
            "n15-mangrove-roots": mangrove,
            "n55-oak-grove": oak_grove,
            "n58-birch-thicket": birch_thicket,
            "n59-autumn-grove": autumn_grove,
            "n60-blossom-grove": blossom_grove,
            "n63-woodland-thicket": woodland_thicket,
        },
        "contemporary": {
            "40-oak-tree": oak,
            "44-bush": bush,
        },
        "historical": {
            "40-oak-tree": oak,
            "44-bush": bush,
        },
        "postApoc": {
            "40-oak-tree": postapoc_oak,
            "44-bush": postapoc_bush,
            "p113-mutated-tree": mutated,
        },
        "scifi": {
            "40-oak-tree": scifi_oak,
            "44-bush": scifi_bush,
        },
    }

    manifest_path = os.path.join(ATLAS_DIR, "master_manifest.json")
    manifest = json.load(open(manifest_path, "r", encoding="utf-8"))
    for genre, reps in updates.items():
        nw, nh = patch_atlas(genre, reps)
        if genre in manifest.get("atlases", {}):
            manifest["atlases"][genre]["width"] = nw
            manifest["atlases"][genre]["height"] = nh

    with open(manifest_path, "w", encoding="utf-8") as f:
        json.dump(manifest, f, indent=2)
    print("Updated master_manifest.json successfully.")

if __name__ == "__main__":
    main()
