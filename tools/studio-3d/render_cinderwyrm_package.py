"""
HearthWrite Studio 3D — Cinderwyrm Sovereign Cycles OptiX + AgX Full Renderer (v2).

Revision upgrades:
  1. Avatar Frame (512x512 RGBA, 48 seamless frames @ 24 fps = 2.0s smooth loop):
     - Real mesh deformation on the coiled dragon (head/neck breathing swell,
       upper-left & mid-right wing predatory flex, subtle lower tail undulation)
       while pinning the circular inner gold bezel 100% rock-solid!
     - Real animated 3D roaring fire-breath ribbon mesh erupting from the dragon's jaws
       with scrolling 4D turbulent molten-plasma shader + flickering jaw firelight!
     - Fiery amber-orange 3D embers streaming from the breath + orbiting gold sheen
       + crimson heartbeat pulse across all 4 faceted blood-rubies.
  2. Citadel Backdrop (1920x1080, 48 seamless frames @ 24 fps = 2.0s smooth loop):
     - 100% ROCK-STEADY LOCKED CAMERA (ZERO camera bouncing / bobbing!)
     - Real animated 3D dancing flame tongues rising out of both dragon gargoyle braziers
     - Real animated downward-flowing molten lava veins over both basalt cascades
     - Live flickering warm brazier bounce light + pulsing top ruby keystone
     - Lazy drifting warm orange-gold 3D shallow-DOF embers rising across outer pillars.
"""

import argparse
import math
import os
import random
import sys
import bpy
import bmesh


def parse_args():
    argv = sys.argv
    if "--" in argv:
        argv = argv[argv.index("--") + 1:]
    else:
        argv = []
    parser = argparse.ArgumentParser()
    parser.add_argument("--mode", choices=["frame", "backdrop"], required=True)
    parser.add_argument("--frames", type=int, default=48)
    parser.add_argument("--samples", type=int, default=32)
    parser.add_argument("--pbr-dir", required=True)
    parser.add_argument("--out-dir", required=True)
    return parser.parse_args(argv)


def enable_optix_gpu(scene):
    scene.render.engine = "CYCLES"
    scene.cycles.device = "GPU"
    prefs = bpy.context.preferences.addons["cycles"].preferences
    prefs.compute_device_type = "OPTIX"
    prefs.refresh_devices()
    used = []
    for d in prefs.devices:
        d.use = (d.type == "OPTIX")
        if d.use:
            used.append(f"{d.type}:{d.name}")
    if not used:
        prefs.compute_device_type = "CUDA"
        prefs.refresh_devices()
        for d in prefs.devices:
            d.use = (d.type == "CUDA")
            if d.use:
                used.append(f"{d.type}:{d.name}")
    print("[Cinderwyrm3D] Active Cycles devices:", used or ["CPU fallback"])


def link_to_col(obj, col):
    for c in list(obj.users_collection):
        c.objects.unlink(obj)
    col.objects.link(obj)
    return obj


def set_smooth(obj):
    if obj.type == "MESH" and obj.data.polygons:
        obj.data.polygons.foreach_set("use_smooth", [True] * len(obj.data.polygons))
        obj.data.update()


def make_grid_mesh(name, width, height, nx, ny):
    bm = bmesh.new()
    uv_layer = bm.loops.layers.uv.new("UVMap")
    verts = []
    for iy in range(ny + 1):
        v = iy / float(ny)
        z = (v - 0.5) * height
        row = []
        for ix in range(nx + 1):
            u = ix / float(nx)
            x = (u - 0.5) * width
            row.append(bm.verts.new((x, 0.0, z)))
        verts.append(row)
    for iy in range(ny):
        for ix in range(nx):
            f = bm.faces.new((
                verts[iy][ix],
                verts[iy][ix + 1],
                verts[iy + 1][ix + 1],
                verts[iy + 1][ix],
            ))
            u0, u1 = ix / float(nx), (ix + 1) / float(nx)
            v0, v1 = iy / float(ny), (iy + 1) / float(ny)
            uvs = ((u0, v0), (u1, v0), (u1, v1), (u0, v1))
            for loop, uv in zip(f.loops, uvs):
                loop[uv_layer].uv = uv
    me = bpy.data.meshes.new(name)
    bm.to_mesh(me)
    bm.free()
    obj = bpy.data.objects.new(name, me)
    set_smooth(obj)
    return obj


def load_img(path, colorspace="sRGB"):
    img = bpy.data.images.load(path)
    try:
        img.colorspace_settings.name = colorspace
    except Exception:
        pass
    return img


def make_amber_spark_mat():
    """Rich fiery orange-gold ember material (never blown-out white dots)."""
    m = bpy.data.materials.new("CW_AmberEmber")
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()
    out = nt.nodes.new("ShaderNodeOutputMaterial")
    lw = nt.nodes.new("ShaderNodeLayerWeight")
    lw.inputs["Blend"].default_value = 0.45
    ramp = nt.nodes.new("ShaderNodeValToRGB")
    ramp.color_ramp.elements[0].position = 0.0
    ramp.color_ramp.elements[0].color = (1.0, 0.55, 0.08, 1.0)  # golden-orange core
    ramp.color_ramp.elements[1].position = 0.85
    ramp.color_ramp.elements[1].color = (0.95, 0.14, 0.01, 1.0)  # deep crimson rim
    em = nt.nodes.new("ShaderNodeEmission")
    em.inputs["Strength"].default_value = 9.5
    nt.links.new(lw.outputs["Facing"], ramp.inputs["Fac"])
    nt.links.new(ramp.outputs["Color"], em.inputs["Color"])
    nt.links.new(em.outputs["Emission"], out.inputs["Surface"])
    return m


def make_animated_flame_material(name, intensity=7.5, stretch_v=1.6):
    """Transparent additive-style turbulent 4D scrolling flame shader for 3D fire breath & brazier tongues."""
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    mix_sh = nt.nodes.new("ShaderNodeMixShader")
    transp = nt.nodes.new("ShaderNodeBsdfTransparent")
    em = nt.nodes.new("ShaderNodeEmission")
    em.inputs["Strength"].default_value = intensity

    tc = nt.nodes.new("ShaderNodeTexCoord")
    sep = nt.nodes.new("ShaderNodeSeparateXYZ")
    nt.links.new(tc.outputs["UV"], sep.inputs["Vector"])

    # Soft elliptical mask along UV: u in [0,1] across width, v in [0,1] from mouth/base to tip
    # Width falloff: sin(u * pi) -> use |u - 0.5| * 2 mapped cleanly
    u_sub = nt.nodes.new("ShaderNodeMath")
    u_sub.operation = "SUBTRACT"
    u_sub.inputs[1].default_value = 0.5
    nt.links.new(sep.outputs["X"], u_sub.inputs[0])

    u_abs = nt.nodes.new("ShaderNodeMath")
    u_abs.operation = "ABSOLUTE"
    nt.links.new(u_sub.outputs["Value"], u_abs.inputs[0])

    u_mask = nt.nodes.new("ShaderNodeMapRange")
    u_mask.inputs["From Min"].default_value = 0.08
    u_mask.inputs["From Max"].default_value = 0.48
    u_mask.inputs["To Min"].default_value = 1.0
    u_mask.inputs["To Max"].default_value = 0.0
    nt.links.new(u_abs.outputs["Value"], u_mask.inputs["Value"])

    # Length envelope: crisp fade-in at v=0, wispy fade-out toward v=1
    v_in = nt.nodes.new("ShaderNodeMapRange")
    v_in.inputs["From Min"].default_value = 0.0
    v_in.inputs["From Max"].default_value = 0.14
    v_in.inputs["To Min"].default_value = 0.0
    v_in.inputs["To Max"].default_value = 1.0
    nt.links.new(sep.outputs["Y"], v_in.inputs["Value"])

    v_out = nt.nodes.new("ShaderNodeMapRange")
    v_out.inputs["From Min"].default_value = 0.30
    v_out.inputs["From Max"].default_value = 0.98
    v_out.inputs["To Min"].default_value = 1.0
    v_out.inputs["To Max"].default_value = 0.0
    nt.links.new(sep.outputs["Y"], v_out.inputs["Value"])

    env_uv = nt.nodes.new("ShaderNodeMath")
    env_uv.operation = "MULTIPLY"
    nt.links.new(u_mask.outputs["Result"], env_uv.inputs[0])
    nt.links.new(v_in.outputs["Result"], env_uv.inputs[1])

    env_full = nt.nodes.new("ShaderNodeMath")
    env_full.operation = "MULTIPLY"
    nt.links.new(env_uv.outputs["Value"], env_full.inputs[0])
    nt.links.new(v_out.outputs["Result"], env_full.inputs[1])

    # Seamless animated scrolling turbulent noise driven by Mapping Y + Noise 4D W
    mp = nt.nodes.new("ShaderNodeMapping")
    mp.inputs["Scale"].default_value = (2.8, stretch_v, 1.0)
    mp.name = "FlameMap"
    nt.links.new(tc.outputs["UV"], mp.inputs["Vector"])

    noise = nt.nodes.new("ShaderNodeTexNoise")
    noise.noise_dimensions = "4D"
    noise.inputs["Scale"].default_value = 3.2
    noise.inputs["Detail"].default_value = 7.0
    noise.inputs["Roughness"].default_value = 0.62
    noise.inputs["Distortion"].default_value = 1.85
    noise.name = "FlameNoise4D"
    nt.links.new(mp.outputs["Vector"], noise.inputs["Vector"])

    # Combine envelope with turbulent wisps
    flame_val = nt.nodes.new("ShaderNodeMath")
    flame_val.operation = "MULTIPLY"
    nt.links.new(env_full.outputs["Value"], flame_val.inputs[0])
    nt.links.new(noise.outputs["Fac"], flame_val.inputs[1])

    # Alpha mask (crisp wispy tongues, 0 transparency at edges -> zero hard polygon bounds!)
    alpha_ramp = nt.nodes.new("ShaderNodeValToRGB")
    alpha_ramp.color_ramp.elements[0].position = 0.14
    alpha_ramp.color_ramp.elements[0].color = (0.0, 0.0, 0.0, 1.0)
    alpha_ramp.color_ramp.elements[1].position = 0.52
    alpha_ramp.color_ramp.elements[1].color = (0.95, 0.95, 0.95, 1.0)
    nt.links.new(flame_val.outputs["Value"], alpha_ramp.inputs["Fac"])

    # Fire temperature palette: tuned for AgX so flames stay rich blazing molten amber-gold (never pale white-pink!)
    col_ramp = nt.nodes.new("ShaderNodeValToRGB")
    col_ramp.color_ramp.elements[0].position = 0.16
    col_ramp.color_ramp.elements[0].color = (0.55, 0.03, 0.002, 1.0)
    e1 = col_ramp.color_ramp.elements.new(0.42)
    e1.color = (1.0, 0.22, 0.008, 1.0)
    e2 = col_ramp.color_ramp.elements.new(0.70)
    e2.color = (1.0, 0.56, 0.04, 1.0)
    col_ramp.color_ramp.elements[1].position = 0.90
    col_ramp.color_ramp.elements[1].color = (1.0, 0.82, 0.22, 1.0)
    nt.links.new(flame_val.outputs["Value"], col_ramp.inputs["Fac"])

    nt.links.new(col_ramp.outputs["Color"], em.inputs["Color"])
    nt.links.new(alpha_ramp.outputs["Color"], mix_sh.inputs["Fac"])
    nt.links.new(transp.outputs["BSDF"], mix_sh.inputs[1])
    nt.links.new(em.outputs["Emission"], mix_sh.inputs[2])
    nt.links.new(mix_sh.outputs["Shader"], out.inputs["Surface"])
    return m, mp, noise, em


def make_curved_flame_ribbon(name, pts, widths, y_depth=-0.16):
    """Build a smooth UV-mapped curved ribbon mesh following 2D (x, z) spine points."""
    bm = bmesh.new()
    uv_layer = bm.loops.layers.uv.new("UVMap")
    n = len(pts)
    rows = []
    segs_u = 8
    for i, (px, pz) in enumerate(pts):
        v = i / float(n - 1)
        if i == 0:
            tx, tz = pts[1][0] - px, pts[1][1] - pz
        elif i == n - 1:
            tx, tz = px - pts[i - 1][0], pz - pts[i - 1][1]
        else:
            tx, tz = pts[i + 1][0] - pts[i - 1][0], pts[i + 1][1] - pts[i - 1][1]
        tlen = max(1e-5, math.hypot(tx, tz))
        nx_v, nz_v = -tz / tlen, tx / tlen
        w = widths[i]
        row = []
        for iu in range(segs_u + 1):
            u = iu / float(segs_u)
            off = (u - 0.5) * w
            # Gentle 3D camber arch forward toward camera
            arch = -0.04 * math.sin(u * math.pi)
            row.append(bm.verts.new((px + nx_v * off, y_depth + arch, pz + nz_v * off)))
        rows.append((v, row))

    for i in range(n - 1):
        v0, r0 = rows[i]
        v1, r1 = rows[i + 1]
        for iu in range(segs_u):
            u0, u1 = iu / float(segs_u), (iu + 1) / float(segs_u)
            f = bm.faces.new((r0[iu], r0[iu + 1], r1[iu + 1], r1[iu]))
            for loop, uv in zip(f.loops, ((u0, v0), (u1, v0), (u1, v1), (u0, v1))):
                loop[uv_layer].uv = uv

    me = bpy.data.meshes.new(name)
    bm.to_mesh(me)
    bm.free()
    obj = bpy.data.objects.new(name, me)
    set_smooth(obj)
    return obj


def add_dragon_shape_keys(plate):
    """
    Build organic living Shape Keys directly on the 224x224 dragon relief mesh:
      - Basis: neutral pose
      - DragonBreathe: subtle head/neck rise + wing tip predatory flare + tail sway
        (strictly weighted to 0.0 on the circular inner gold bezel so the avatar hole NEVER moves!)
    """
    sk_basis = plate.shape_key_add(name="Basis", from_mix=False)
    sk_live = plate.shape_key_add(name="DragonBreathe", from_mix=False)
    sk_wing = plate.shape_key_add(name="WingFlex", from_mix=False)

    for idx, v in enumerate(plate.data.vertices):
        x, y, z = v.co.x, v.co.y, v.co.z
        r = math.hypot(x, z)

        # Keep circular gold bezel & 4 ruby clasps (r <= 0.62) 100% PINNED!
        outer_w = max(0.0, min(1.0, (r - 0.60) / 0.16))

        # 1. DragonBreathe: dragon head & neck (upper-right x > 0.12, z > 0.28) swells & tilts slightly forward/up
        head_w = outer_w * max(0.0, min(1.0, (x - 0.08) / 0.28)) * max(0.0, min(1.0, (z - 0.22) / 0.28))
        # Lower coiled tail (z < -0.25) undulates gently sideways
        tail_w = outer_w * max(0.0, min(1.0, (-0.28 - z) / 0.30))

        dx_b = 0.018 * head_w + 0.016 * tail_w * math.sin(x * 4.5)
        dz_b = 0.026 * head_w + 0.010 * tail_w * math.cos(x * 3.5)
        dy_b = -0.024 * head_w
        sk_live.data[idx].co = (x + dx_b, y + dy_b, z + dz_b)

        # 2. WingFlex: upper-left wing (x < -0.44, z > 0.02) & right wing (x > 0.56, -0.35 < z < 0.42)
        lwing_w = outer_w * max(0.0, min(1.0, (-0.42 - x) / 0.32)) * max(0.0, min(1.0, (z + 0.04) / 0.28))
        rwing_w = outer_w * max(0.0, min(1.0, (x - 0.55) / 0.24)) * max(0.0, min(1.0, (0.45 - abs(z - 0.06)) / 0.35))
        dx_w = -0.036 * lwing_w + 0.032 * rwing_w
        dz_w = 0.030 * lwing_w - 0.022 * rwing_w
        dy_w = -0.030 * (lwing_w + rwing_w)
        sk_wing.data[idx].co = (x + dx_w, y + dy_w, z + dz_w)

    return sk_live, sk_wing


def render_avatar_frame(scene, pbr_dir, out_dir, total_frames, samples):
    col = bpy.data.collections.new("Cinderwyrm_Frame")
    scene.collection.children.link(col)

    for name in ("HW_Atmosphere_Volume", "Key_WarmEmber", "Rim_CoolMoon", "Fill_HearthBounce"):
        if name in bpy.data.objects:
            bpy.data.objects[name].hide_render = True

    if scene.world and scene.world.use_nodes:
        for n in scene.world.node_tree.nodes:
            if n.type == "BACKGROUND":
                n.inputs["Color"].default_value = (0.14, 0.11, 0.10, 1.0)
                n.inputs["Strength"].default_value = 0.72

    scene.render.film_transparent = True
    scene.render.resolution_x = 512
    scene.render.resolution_y = 512
    scene.cycles.samples = samples
    scene.cycles.adaptive_threshold = 0.025
    scene.cycles.volume_bounces = 0
    scene.view_settings.exposure = 0.12

    cam = bpy.data.objects["Cam_AvatarFrame_1x1"]
    scene.camera = cam
    cam.data.type = "ORTHO"
    cam.data.ortho_scale = 2.0
    cam.location = (0.0, -3.5, 0.0)
    cam.rotation_euler = (math.pi * 0.5, 0.0, 0.0)

    # High-density 224x224 3D displaced relief plate WITH organic dragon breathing & wing flex shape keys!
    plate = make_grid_mesh("Cinderwyrm_ReliefPlate", 2.0, 2.0, 224, 224)
    col.objects.link(plate)
    sk_breathe, sk_wing = add_dragon_shape_keys(plate)

    disp_tex = bpy.data.textures.new("CW_FrameHeight", "IMAGE")
    disp_tex.image = load_img(os.path.join(pbr_dir, "frame_height.png"), "Non-Color")
    disp = plate.modifiers.new("ReliefDisplace", "DISPLACE")
    disp.texture = disp_tex
    disp.texture_coords = "UV"
    disp.direction = "Y"
    disp.mid_level = 0.0
    disp.strength = -0.14

    mat = bpy.data.materials.new("CW_Frame_PBR")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.inputs["Specular IOR Level"].default_value = 0.65

    t_alb = nt.nodes.new("ShaderNodeTexImage")
    t_alb.image = load_img(os.path.join(pbr_dir, "frame_albedo.png"), "sRGB")
    t_alp = nt.nodes.new("ShaderNodeTexImage")
    t_alp.image = load_img(os.path.join(pbr_dir, "frame_alpha.png"), "Non-Color")
    t_met = nt.nodes.new("ShaderNodeTexImage")
    t_met.image = load_img(os.path.join(pbr_dir, "frame_metallic.png"), "Non-Color")
    t_rgh = nt.nodes.new("ShaderNodeTexImage")
    t_rgh.image = load_img(os.path.join(pbr_dir, "frame_roughness.png"), "Non-Color")
    t_hgt = nt.nodes.new("ShaderNodeTexImage")
    t_hgt.image = load_img(os.path.join(pbr_dir, "frame_height.png"), "Non-Color")
    t_emi = nt.nodes.new("ShaderNodeTexImage")
    t_emi.image = load_img(os.path.join(pbr_dir, "frame_emissive.png"), "sRGB")

    bump = nt.nodes.new("ShaderNodeBump")
    bump.inputs["Strength"].default_value = 0.54
    bump.inputs["Distance"].default_value = 0.03

    nt.links.new(t_alb.outputs["Color"], bsdf.inputs["Base Color"])
    nt.links.new(t_alp.outputs["Color"], bsdf.inputs["Alpha"])
    nt.links.new(t_met.outputs["Color"], bsdf.inputs["Metallic"])
    nt.links.new(t_rgh.outputs["Color"], bsdf.inputs["Roughness"])
    nt.links.new(t_hgt.outputs["Color"], bump.inputs["Height"])
    nt.links.new(bump.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(t_emi.outputs["Color"], bsdf.inputs["Emission Color"])
    bsdf.inputs["Emission Strength"].default_value = 3.2
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    plate.data.materials.append(mat)

    # REAL ANIMATED 3D ROARING FIRE-BREATH STREAM erupting from the dragon's open jaws (upper-right)!
    # Matches exact jaw-to-rim curve on our centered 2.0m x 2.0m plate:
    breath_pts = [
        (0.42, 0.44),
        (0.48, 0.36),
        (0.54, 0.27),
        (0.55, 0.18),
        (0.49, 0.12),
    ]
    breath_widths = [0.065, 0.12, 0.15, 0.11, 0.055]
    breath_ribbon = make_curved_flame_ribbon("CW_RoaringBreath", breath_pts, breath_widths, y_depth=-0.18)
    col.objects.link(breath_ribbon)
    breath_mat, breath_mp, breath_noise, breath_em = make_animated_flame_material("CW_BreathFlameMat", intensity=3.0, stretch_v=2.1)
    breath_ribbon.data.materials.append(breath_mat)

    # Dedicated lights
    def add_area(name, loc, rot_deg, energy, color, sx, sy):
        ld = bpy.data.lights.new(name, type="AREA")
        ld.energy = energy
        ld.color = color
        ld.shape = "RECTANGLE"
        ld.size = sx
        ld.size_y = sy
        o = bpy.data.objects.new(name, ld)
        o.location = loc
        o.rotation_euler = tuple(math.radians(a) for a in rot_deg)
        col.objects.link(o)
        return o

    add_area("CW_KeySoft", (-1.1, -2.4, 1.0), (65, 0, -24), 46.0, (1.0, 0.88, 0.72), 2.4, 2.4)
    add_area("CW_CoolRim", (1.3, -1.8, -0.9), (112, 0, 32), 24.0, (0.64, 0.76, 1.0), 2.0, 2.0)

    ld_sheen = bpy.data.lights.new("CW_OrbitSheen", type="POINT")
    ld_sheen.energy = 52.0
    ld_sheen.color = (1.0, 0.72, 0.30)
    ld_sheen.shadow_soft_size = 0.22
    sheen_obj = bpy.data.objects.new("CW_OrbitSheen", ld_sheen)
    col.objects.link(sheen_obj)

    ld_breath = bpy.data.lights.new("CW_BreathFlicker", type="POINT")
    ld_breath.energy = 32.0
    ld_breath.color = (1.0, 0.38, 0.05)
    ld_breath.shadow_soft_size = 0.14
    breath_obj = bpy.data.objects.new("CW_BreathFlicker", ld_breath)
    breath_obj.location = (0.50, -0.34, 0.32)
    col.objects.link(breath_obj)

    # 22 fiery amber-orange ember sparks streaming dynamically from the dragon's fire breath & wings
    mat_spark = make_amber_spark_mat()
    rng = random.Random(9512442)
    embers = []
    for i in range(22):
        if i < 14:
            # Stream right out of the fire breath downward & outward!
            x0 = rng.uniform(0.42, 0.66)
            z0 = rng.uniform(0.08, 0.42)
            vx = rng.uniform(0.08, 0.24)
            vz = rng.uniform(-0.18, 0.16)
        else:
            ang = rng.uniform(0.0, math.tau)
            rad = rng.uniform(0.70, 0.88)
            x0 = rad * math.cos(ang)
            z0 = rad * math.sin(ang)
            vx = rng.uniform(-0.08, 0.08)
            vz = rng.uniform(0.14, 0.26)
        ph = rng.uniform(0.0, 1.0)
        bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=2, radius=rng.uniform(0.008, 0.015), location=(x0, -0.24, z0))
        sp = link_to_col(bpy.context.active_object, col)
        sp.data.materials.append(mat_spark)
        set_smooth(sp)
        embers.append((sp, x0, z0, vx, vz, ph))

    scene.frame_start = 1
    scene.frame_end = total_frames
    em_sock = bsdf.inputs["Emission Strength"]

    for f in range(1, total_frames + 1):
        t = (f - 1) / float(total_frames)
        a = t * math.tau

        # 1. Living dragon breathing & predatory wing flex (smooth seamless loop!)
        sk_breathe.value = 0.5 - 0.5 * math.cos(a)
        sk_breathe.keyframe_insert(data_path="value", frame=f)

        sk_wing.value = 0.5 - 0.5 * math.cos(a - 0.55)
        sk_wing.keyframe_insert(data_path="value", frame=f)

        # 2. Roaring animated fire breath ribbon (continuous flow along UV + pulsing turbulent surge!)
        # Periodic 4D circle in (W, Y) so the flame flows continuously with ZERO jump at loop boundary!
        breath_mp.inputs["Location"].default_value = (0.28 * math.cos(a), -0.95 * math.sin(a), 0.0)
        breath_mp.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)
        breath_noise.inputs["W"].default_value = 0.95 * math.sin(a) + 0.45 * math.cos(2.0 * a)
        breath_noise.inputs["W"].keyframe_insert(data_path="default_value", frame=f)
        breath_em.inputs["Strength"].default_value = 3.0 + 0.95 * math.sin(a * 2.0) + 0.45 * math.cos(a * 3.0)
        breath_em.inputs["Strength"].keyframe_insert(data_path="default_value", frame=f)

        # Slight living sway on the flame ribbon tip
        breath_ribbon.rotation_euler = (0.0, 0.06 * math.sin(a * 2.0), 0.0)
        breath_ribbon.keyframe_insert(data_path="rotation_euler", frame=f)

        # 3. Bold orbiting golden metallic specular gleam around the chased gold ring
        sheen_obj.location = (1.10 * math.cos(a), -0.82, 1.10 * math.sin(a))
        sheen_obj.keyframe_insert(data_path="location", frame=f)

        # 4. Flickering jaw firelight + crimson ruby heartbeat
        ld_breath.energy = 32.0 + 16.0 * math.sin(a * 2.0) + 8.0 * math.cos(a * 3.0)
        ld_breath.keyframe_insert(data_path="energy", frame=f)

        em_sock.default_value = 2.9 + 1.35 * math.sin(a * 2.0) + 0.45 * math.cos(a * 3.0)
        em_sock.keyframe_insert(data_path="default_value", frame=f)

        # 5. Fiery amber sparks streaming continuously
        for sp, x0, z0, vx, vz, ph in embers:
            u = (t + ph) % 1.0
            sp.location = (
                x0 + vx * u + 0.03 * math.sin(u * math.tau + ph * 6.0),
                -0.24,
                z0 + vz * u,
            )
            sc = math.sin(u * math.pi) ** 0.7
            sp.scale = (sc, sc, sc)
            sp.keyframe_insert(data_path="location", frame=f)
            sp.keyframe_insert(data_path="scale", frame=f)

    seq_dir = os.path.join(out_dir, "frame_seq")
    os.makedirs(seq_dir, exist_ok=True)
    scene.render.filepath = os.path.join(seq_dir, "frame_")
    bpy.ops.render.render(animation=True)
    print(f"[Cinderwyrm3D] Frame sequence complete: {seq_dir}")


def render_backdrop(scene, pbr_dir, out_dir, total_frames, samples):
    col = bpy.data.collections.new("Cinderwyrm_Backdrop")
    scene.collection.children.link(col)

    for name in ("HW_Atmosphere_Volume", "Key_WarmEmber", "Rim_CoolMoon", "Fill_HearthBounce"):
        if name in bpy.data.objects:
            bpy.data.objects[name].hide_render = True

    if scene.world and scene.world.use_nodes:
        for n in scene.world.node_tree.nodes:
            if n.type == "BACKGROUND":
                n.inputs["Color"].default_value = (0.10, 0.09, 0.11, 1.0)
                n.inputs["Strength"].default_value = 0.55

    scene.render.film_transparent = False
    scene.render.resolution_x = 1920
    scene.render.resolution_y = 1080
    scene.cycles.samples = samples
    scene.cycles.adaptive_threshold = 0.03
    scene.cycles.volume_bounces = 0
    scene.view_settings.exposure = 0.10

    # 100% LOCKED ROCK-STEADY CINEMA CAMERA (ZERO bouncing / bobbing!)
    cam = bpy.data.objects["Cam_Backdrop_16x9"]
    scene.camera = cam
    cam.data.type = "PERSP"
    cam.data.lens = 50.0
    cam.location = (0.0, -5.56, 0.0)
    cam.rotation_euler = (math.pi * 0.5, 0.0, 0.0)
    cam.data.dof.use_dof = True
    cam.data.dof.focus_distance = 5.45
    cam.data.dof.aperture_fstop = 4.2

    wall = make_grid_mesh("Citadel_ReliefWall", 4.18, 2.35, 160, 90)
    col.objects.link(wall)

    disp_tex = bpy.data.textures.new("CW_BgHeight", "IMAGE")
    disp_tex.image = load_img(os.path.join(pbr_dir, "backdrop_height.png"), "Non-Color")
    disp = wall.modifiers.new("CitadelDisplace", "DISPLACE")
    disp.texture = disp_tex
    disp.texture_coords = "UV"
    disp.direction = "Y"
    disp.mid_level = 0.0
    disp.strength = -0.34

    mat = bpy.data.materials.new("CW_Backdrop_PBR")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.inputs["Roughness"].default_value = 0.48
    bsdf.inputs["Specular IOR Level"].default_value = 0.55

    t_alb = nt.nodes.new("ShaderNodeTexImage")
    t_alb.image = load_img(os.path.join(pbr_dir, "backdrop_albedo.png"), "sRGB")
    t_met = nt.nodes.new("ShaderNodeTexImage")
    t_met.image = load_img(os.path.join(pbr_dir, "backdrop_metallic.png"), "Non-Color")
    t_hgt = nt.nodes.new("ShaderNodeTexImage")
    t_hgt.image = load_img(os.path.join(pbr_dir, "backdrop_height.png"), "Non-Color")
    t_emi = nt.nodes.new("ShaderNodeTexImage")
    t_emi.image = load_img(os.path.join(pbr_dir, "backdrop_emissive.png"), "sRGB")

    mix_em = nt.nodes.new("ShaderNodeMix")
    mix_em.data_type = "RGBA"
    mix_em.blend_type = "ADD"
    mix_em.inputs["Factor"].default_value = 1.0

    alb_dim = nt.nodes.new("ShaderNodeHueSaturation")
    alb_dim.inputs["Value"].default_value = 0.44
    nt.links.new(t_alb.outputs["Color"], alb_dim.inputs["Color"])

    # Pixel-accurate animated molten flow & brazier flicker directly inside the emissive shader!
    # Zero misaligned ribbons: modulates ONLY the true lava veins, brazier flames, and ruby keystone!
    tc_bg = nt.nodes.new("ShaderNodeTexCoord")
    bg_flow_mp = nt.nodes.new("ShaderNodeMapping")
    bg_flow_mp.inputs["Scale"].default_value = (12.0, 9.0, 1.0)
    nt.links.new(tc_bg.outputs["UV"], bg_flow_mp.inputs["Vector"])

    bg_flow_noise = nt.nodes.new("ShaderNodeTexNoise")
    bg_flow_noise.noise_dimensions = "4D"
    bg_flow_noise.inputs["Scale"].default_value = 2.4
    bg_flow_noise.inputs["Detail"].default_value = 6.0
    bg_flow_noise.inputs["Distortion"].default_value = 1.4
    nt.links.new(bg_flow_mp.outputs["Vector"], bg_flow_noise.inputs["Vector"])

    bg_flow_range = nt.nodes.new("ShaderNodeMapRange")
    bg_flow_range.inputs["From Min"].default_value = 0.25
    bg_flow_range.inputs["From Max"].default_value = 0.78
    bg_flow_range.inputs["To Min"].default_value = 0.52
    bg_flow_range.inputs["To Max"].default_value = 1.65
    nt.links.new(bg_flow_noise.outputs["Fac"], bg_flow_range.inputs["Value"])

    emi_mod = nt.nodes.new("ShaderNodeMix")
    emi_mod.data_type = "RGBA"
    emi_mod.blend_type = "MULTIPLY"
    emi_mod.inputs["Factor"].default_value = 1.0
    nt.links.new(t_emi.outputs["Color"], emi_mod.inputs["A"])
    nt.links.new(bg_flow_range.outputs["Result"], emi_mod.inputs["B"])

    emi_boost = nt.nodes.new("ShaderNodeHueSaturation")
    emi_boost.inputs["Value"].default_value = 2.75
    emi_boost.name = "EmissiveBoost"
    nt.links.new(emi_mod.outputs["Result"], emi_boost.inputs["Color"])

    nt.links.new(alb_dim.outputs["Color"], mix_em.inputs["A"])
    nt.links.new(emi_boost.outputs["Color"], mix_em.inputs["B"])

    bump = nt.nodes.new("ShaderNodeBump")
    bump.inputs["Strength"].default_value = 0.36
    bump.inputs["Distance"].default_value = 0.04

    nt.links.new(t_alb.outputs["Color"], bsdf.inputs["Base Color"])
    nt.links.new(t_met.outputs["Color"], bsdf.inputs["Metallic"])
    nt.links.new(t_hgt.outputs["Color"], bump.inputs["Height"])
    nt.links.new(bump.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(mix_em.outputs["Result"], bsdf.inputs["Emission Color"])
    bsdf.inputs["Emission Strength"].default_value = 1.0
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    wall.data.materials.append(mat)

    # Compact, richly saturated molten-orange 3D brazier flame licks seated snugly inside each gargoyle bowl
    brazier_mat, br_mp, br_noise, br_em = make_animated_flame_material("CW_BrazierFlame", intensity=2.8, stretch_v=1.8)
    for sign, nm in [(-1.0, "BrazierFlame_L"), (1.0, "BrazierFlame_R")]:
        pts = [
            (sign * 1.32, -0.14),
            (sign * 1.31, -0.02),
            (sign * 1.33, 0.09),
            (sign * 1.31, 0.21),
        ]
        widths = [0.16, 0.20, 0.14, 0.06]
        rib = make_curved_flame_ribbon(nm, pts, widths, y_depth=-0.34)
        col.objects.link(rib)
        rib.data.materials.append(brazier_mat)

    def add_pt(name, loc, energy, color, rad):
        ld = bpy.data.lights.new(name, type="POINT")
        ld.energy = energy
        ld.color = color
        ld.shadow_soft_size = rad
        o = bpy.data.objects.new(name, ld)
        o.location = loc
        col.objects.link(o)
        return o

    fl_l = add_pt("CitadelFire_L", (-1.32, -0.58, 0.02), 54.0, (1.0, 0.42, 0.08), 0.28)
    fl_r = add_pt("CitadelFire_R", (1.32, -0.58, 0.02), 54.0, (1.0, 0.42, 0.08), 0.28)
    lava_l = add_pt("CitadelLava_L", (-1.52, -0.55, -0.82), 34.0, (1.0, 0.26, 0.04), 0.35)
    lava_r = add_pt("CitadelLava_R", (1.52, -0.55, -0.82), 34.0, (1.0, 0.26, 0.04), 0.35)
    ruby_top = add_pt("CitadelKeystone", (0.0, -0.55, 0.84), 28.0, (1.0, 0.18, 0.12), 0.25)
    add_pt("CitadelMoon_L", (-0.95, -0.95, 1.15), 24.0, (0.48, 0.68, 1.0), 0.6)
    add_pt("CitadelMoon_R", (0.95, -0.95, 1.15), 24.0, (0.48, 0.68, 1.0), 0.6)

    # 48 lazy drifting fiery amber embers (warm orange-gold, never white dots!)
    mat_spark = make_amber_spark_mat()
    rng = random.Random(2026952)
    embers = []
    for i in range(48):
        side = -1.0 if i % 2 == 0 else 1.0
        if i < 40:
            x0 = side * rng.uniform(1.08, 1.98)
            z0 = rng.uniform(-1.05, 0.72)
        else:
            x0 = rng.uniform(-0.85, 0.85)
            z0 = rng.uniform(0.60, 1.02)
        y0 = rng.uniform(-1.45, -0.45)
        ph = rng.uniform(0.0, 1.0)
        sway = rng.uniform(0.025, 0.085)
        bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=2, radius=rng.uniform(0.005, 0.013), location=(x0, y0, z0))
        sp = link_to_col(bpy.context.active_object, col)
        sp.data.materials.append(mat_spark)
        set_smooth(sp)
        embers.append((sp, x0, y0, z0, ph, sway))

    scene.frame_start = 1
    scene.frame_end = total_frames
    em_val = emi_boost.inputs["Value"]

    for f in range(1, total_frames + 1):
        t = (f - 1) / float(total_frames)
        a = t * math.tau

        # Dancing brazier fire plumes (periodic 4D flow)
        br_mp.inputs["Location"].default_value = (0.18 * math.cos(a), -0.95 * math.sin(a), 0.0)
        br_mp.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)
        br_noise.inputs["W"].default_value = 0.85 * math.sin(a) + 0.35 * math.cos(2.0 * a)
        br_noise.inputs["W"].keyframe_insert(data_path="default_value", frame=f)
        br_em.inputs["Strength"].default_value = 2.8 + 0.75 * math.sin(a * 2.0)
        br_em.inputs["Strength"].keyframe_insert(data_path="default_value", frame=f)

        # Pixel-accurate flowing molten lava & ember surge directly inside the emissive magma channels!
        bg_flow_mp.inputs["Location"].default_value = (0.15 * math.cos(a), 0.85 * math.sin(a), 0.0)
        bg_flow_mp.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)
        bg_flow_noise.inputs["W"].default_value = 0.90 * math.sin(a) + 0.35 * math.cos(2.0 * a)
        bg_flow_noise.inputs["W"].keyframe_insert(data_path="default_value", frame=f)

        # Live organic firelight bounce & slow ruby keystone breath (ZERO camera movement!)
        fl_l.data.energy = 54.0 + 18.0 * math.sin(a * 2.0) + 7.0 * math.cos(a * 3.0)
        fl_r.data.energy = 54.0 + 18.0 * math.sin(a * 2.0 + 1.3) + 7.0 * math.cos(a * 3.0 - 0.7)
        lava_l.data.energy = 34.0 + 9.0 * math.sin(a + 0.5)
        lava_r.data.energy = 34.0 + 9.0 * math.cos(a + 0.5)
        ruby_top.data.energy = 28.0 + 10.0 * math.sin(a)
        for lo in (fl_l, fl_r, lava_l, lava_r, ruby_top):
            lo.data.keyframe_insert(data_path="energy", frame=f)

        em_val.default_value = 2.8 + 0.65 * math.sin(a * 2.0)
        em_val.keyframe_insert(data_path="default_value", frame=f)

        # Lazy drifting embers
        for sp, x0, y0, z0, ph, sway in embers:
            u = (t + ph) % 1.0
            sp.location = (
                x0 + sway * math.sin(u * math.tau + ph * 6.0),
                y0,
                -1.08 + u * 2.10 if abs(x0) > 1.0 else z0 + u * 0.35,
            )
            sc = math.sin(u * math.pi) ** 0.7
            sp.scale = (sc, sc, sc)
            sp.keyframe_insert(data_path="location", frame=f)
            sp.keyframe_insert(data_path="scale", frame=f)

    seq_dir = os.path.join(out_dir, "backdrop_seq")
    os.makedirs(seq_dir, exist_ok=True)
    scene.render.filepath = os.path.join(seq_dir, "frame_")
    bpy.ops.render.render(animation=True)
    print(f"[Cinderwyrm3D] Backdrop sequence complete: {seq_dir}")


def main():
    args = parse_args()
    os.makedirs(args.out_dir, exist_ok=True)
    scene = bpy.context.scene
    enable_optix_gpu(scene)
    if args.mode == "frame":
        render_avatar_frame(scene, args.pbr_dir, args.out_dir, args.frames, args.samples)
    else:
        render_backdrop(scene, args.pbr_dir, args.out_dir, args.frames, args.samples)


if __name__ == "__main__":
    main()
