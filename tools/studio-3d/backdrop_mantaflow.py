"""
HearthWrite Studio 3D — Citadel of the Cinderwyrm v3 (Pure Blender 5.3 Mantaflow OpenVDB + Cycles OptiX AgX).

Architecture:
  - Simulates TWO independent Mantaflow GAS/BOTH (Fire + Smoke) domains at ideal native
    2.2m x 1.8m x 4.4m physical scale (res=128, CFL-stable -> zero checkerboard ringing,
    silky cohesive roaring flame tongues + curling dark rising smoke!).
  - Imports both baked OpenVDB sequences as Cycles Volume objects scaled precisely (0.165x)
    and seated INSIDE the cleaned left and right carved stone dragon gargoyle braziers,
    behind a shadow-free curved stone bowl lip occluder.
  - Continuous dual-phase downward-flowing molten lava strictly inside outer basalt fissures,
    subtle ruby keystone pulse, live flickering Cycles firelight bounce, 100% locked tripod
    camera (0.0px drift), ZERO floating orb/dot spheres, ZERO painted fire underneath!
  - Renders frames 41..160 (120 frames), then applies a mathematically seamless 24-frame
    cosine temporal crossfade -> 96 seamless loop frames (4.0s @ 24 fps).
"""

import argparse
import math
import os
import shutil
import sys
import time
import bpy
import bmesh
import numpy as np


def parse_args():
    argv = sys.argv
    if "--" in argv:
        argv = argv[argv.index("--") + 1:]
    else:
        argv = []
    parser = argparse.ArgumentParser()
    parser.add_argument("--studio-blend", default="/home/tre/hw-work/studio-3d/HearthWrite-Studio-Master.blend")
    parser.add_argument("--pbr-dir", default="/home/tre/hw-work/studio-3d/cinderwyrm-sovereign/pbr")
    parser.add_argument("--prep-dir", default="/home/tre/hw-work/studio-3d/cinderwyrm-v3/backdrop/prep")
    parser.add_argument("--work-dir", default="/home/tre/hw-work/studio-3d/cinderwyrm-v3/backdrop")
    parser.add_argument("--res", type=int, default=128, help="Native-scale Mantaflow max resolution")
    parser.add_argument("--samples", type=int, default=32, help="Cycles OptiX samples per frame")
    parser.add_argument("--bake-end", type=int, default=160)
    parser.add_argument("--loop-start", type=int, default=41)
    parser.add_argument("--loop-frames", type=int, default=96)
    parser.add_argument("--blend-frames", type=int, default=24)
    parser.add_argument("--skip-bake", action="store_true", help="Reuse existing native OpenVDB caches")
    parser.add_argument("--test-only", action="store_true", help="Render 4 diagnostic frames only")
    parser.add_argument("--crossfade-only", action="store_true", help="Run seamless temporal crossfade only")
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
    print("[CitadelV3] Active Cycles devices:", used or ["CPU fallback"])


def bake_one_native_vdb(side, cache_dir, res, bake_end, seed_offset):
    """
    Bake one clean, CFL-stable native-scale (2.2m x 1.8m x 4.4m) Mantaflow GAS/BOTH
    simulation to OpenVDB files (`cache_dir/data/fluid_data_####.vdb`).
    """
    bpy.ops.wm.read_factory_settings(use_empty=True)
    scene = bpy.context.scene
    scene.frame_start = 1
    scene.frame_end = bake_end
    scene.render.fps = 24

    shutil.rmtree(cache_dir, ignore_errors=True)
    os.makedirs(cache_dir, exist_ok=True)

    # Native 2.2m x 1.8m x 4.4m domain centered horizontally at (0, 0), base at z=0
    bpy.ops.mesh.primitive_cube_add(size=1.0, location=(0.0, 0.0, 2.2))
    dom = bpy.context.active_object
    dom.name = f"Manta_Native_{side}"
    dom.scale = (2.2, 1.8, 4.4)
    bpy.ops.object.transform_apply(scale=True)

    md = dom.modifiers.new("Fluid", "FLUID")
    md.fluid_type = "DOMAIN"
    ds = md.domain_settings
    ds.domain_type = "GAS"
    ds.resolution_max = res
    ds.use_adaptive_domain = True
    ds.adapt_margin = 4
    ds.time_scale = 0.92
    ds.cfl_condition = 2.0
    ds.timesteps_min = 2
    ds.timesteps_max = 6
    ds.alpha = -0.001
    ds.beta = 1.25
    ds.vorticity = 0.38
    ds.burning_rate = 0.72
    ds.flame_smoke = 1.45
    ds.flame_vorticity = 0.65
    ds.flame_max_temp = 3.2
    ds.flame_ignition = 1.05
    ds.flame_smoke_color = (0.10, 0.09, 0.09)
    ds.use_dissolve_smoke = True
    ds.dissolve_speed = 28
    ds.use_dissolve_smoke_log = True
    ds.use_noise = False  # Native res=128 is razor-crisp & avoids 5.3 up-res voxel static!
    ds.cache_type = "ALL"
    ds.cache_data_format = "OPENVDB"
    ds.cache_frame_start = 1
    ds.cache_frame_end = bake_end
    ds.cache_directory = cache_dir

    # Organic coal-bed fuel emitter seated at z = 0.32 inside domain base
    bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=2, radius=1.0, location=(0.0, 0.0, 0.32))
    em = bpy.context.active_object
    em.name = f"Manta_Emitter_{side}"
    em.scale = (0.46, 0.36, 0.16)
    em.rotation_euler = (0.0, 0.0, 0.45 * seed_offset)
    bpy.ops.object.transform_apply(scale=True, rotation=True)

    mf = em.modifiers.new("Fluid", "FLUID")
    mf.fluid_type = "FLOW"
    fs = mf.flow_settings
    fs.flow_type = "BOTH"
    fs.flow_behavior = "INFLOW"
    fs.fuel_amount = 1.95
    fs.temperature = 2.35
    fs.density = 0.85
    fs.smoke_color = (0.10, 0.09, 0.09)
    fs.surface_distance = 1.5
    fs.use_initial_velocity = True
    fs.velocity_factor = 1.0
    fs.velocity_normal = 0.45
    fs.velocity_coord = (0.0, 0.0, 1.45)

    for f in range(1, bake_end + 1, 6):
        ph = (f / 24.0) * math.tau + seed_offset
        fs.fuel_amount = 1.95 + 0.45 * math.sin(ph * 0.85) + 0.25 * math.cos(ph * 1.55)
        fs.keyframe_insert(data_path="fuel_amount", frame=f)

    # Organic animated Turbulence force field (dances flame tongues vigorously without shredding!)
    bpy.ops.object.effector_add(type="TURBULENCE", location=(0.0, 0.0, 1.35))
    turb = bpy.context.active_object
    turb.field.strength = 2.1
    turb.field.size = 0.78
    turb.field.flow = 0.25
    turb.field.noise = 0.40
    turb.field.seed = 101 if side == "L" else 207
    for f in range(1, bake_end + 1, 8):
        ph = (f / 32.0) * math.tau + seed_offset
        turb.location = (
            0.45 * math.sin(ph),
            0.35 * math.cos(ph * 1.3),
            1.35 + 0.35 * math.sin(ph * 0.7),
        )
        turb.keyframe_insert(data_path="location", frame=f)

    # Subtle inward draft so rising dark smoke curls gracefully toward the cathedral arch
    bpy.ops.object.effector_add(type="WIND", location=(0.0, 0.0, 1.8))
    wind = bpy.context.active_object
    wind.field.strength = 0.38
    wind.field.noise = 0.25
    # Point wind slightly inward (+X for Left brazier, -X for Right brazier) and upward
    wind.rotation_euler = (0.0, math.radians(16.0 if side == "L" else -16.0), 0.0)

    bpy.ops.object.select_all(action="DESELECT")
    dom.select_set(True)
    bpy.context.view_layer.objects.active = dom
    t0 = time.time()
    print(f"[CitadelV3] Baking native-scale OpenVDB {side} (res={res}, frames 1..{bake_end})...")
    bpy.ops.fluid.bake_all()
    print(f"[CitadelV3] Native VDB {side} baked in {time.time() - t0:.1f}s -> {cache_dir}")


def load_img(path, colorspace="sRGB"):
    img = bpy.data.images.load(path, check_existing=False)
    try:
        img.colorspace_settings.name = colorspace
    except Exception:
        pass
    return img


def make_uv_plane(name, width, height, y_pos=0.0):
    bm = bmesh.new()
    uv = bm.loops.layers.uv.new("UVMap")
    hw, hh = width * 0.5, height * 0.5
    v0 = bm.verts.new((-hw, y_pos, -hh))
    v1 = bm.verts.new((hw, y_pos, -hh))
    v2 = bm.verts.new((hw, y_pos, hh))
    v3 = bm.verts.new((-hw, y_pos, hh))
    f = bm.faces.new((v0, v1, v2, v3))
    for loop, coord in zip(f.loops, ((0.0, 0.0), (1.0, 0.0), (1.0, 1.0), (0.0, 1.0))):
        loop[uv].uv = coord
    me = bpy.data.meshes.new(name)
    bm.to_mesh(me)
    bm.free()
    return bpy.data.objects.new(name, me)


def build_wall_material(pbr_dir, prep_dir):
    mat = bpy.data.materials.new("Citadel_Wall_V3")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.inputs["Roughness"].default_value = 0.46
    bsdf.inputs["Specular IOR Level"].default_value = 0.58

    t_alb = nt.nodes.new("ShaderNodeTexImage")
    t_alb.image = load_img(os.path.join(prep_dir, "backdrop_albedo_clean.png"), "sRGB")
    t_alb.extension = "EXTEND"

    t_met = nt.nodes.new("ShaderNodeTexImage")
    t_met.image = load_img(os.path.join(pbr_dir, "backdrop_metallic.png"), "Non-Color")
    t_met.extension = "EXTEND"

    t_hgt = nt.nodes.new("ShaderNodeTexImage")
    t_hgt.image = load_img(os.path.join(prep_dir, "backdrop_height_clean.png"), "Non-Color")
    t_hgt.extension = "EXTEND"

    t_lava = nt.nodes.new("ShaderNodeTexImage")
    t_lava.image = load_img(os.path.join(prep_dir, "backdrop_lava_mask.png"), "Non-Color")
    t_lava.extension = "EXTEND"

    t_ruby = nt.nodes.new("ShaderNodeTexImage")
    t_ruby.image = load_img(os.path.join(prep_dir, "backdrop_ruby_mask.png"), "Non-Color")
    t_ruby.extension = "EXTEND"

    alb_base_em = nt.nodes.new("ShaderNodeHueSaturation")
    alb_base_em.inputs["Value"].default_value = 0.72
    nt.links.new(t_alb.outputs["Color"], alb_base_em.inputs["Color"])

    # Dual-phase continuous downward-flowing molten lava (never reverses, never stalls!)
    tc = nt.nodes.new("ShaderNodeTexCoord")
    mp_a = nt.nodes.new("ShaderNodeMapping")
    mp_a.inputs["Scale"].default_value = (14.0, 7.5, 1.0)
    nt.links.new(tc.outputs["UV"], mp_a.inputs["Vector"])

    noise_a = nt.nodes.new("ShaderNodeTexNoise")
    noise_a.noise_dimensions = "3D"
    noise_a.inputs["Scale"].default_value = 2.6
    noise_a.inputs["Detail"].default_value = 7.0
    noise_a.inputs["Roughness"].default_value = 0.62
    noise_a.inputs["Distortion"].default_value = 1.65
    nt.links.new(mp_a.outputs["Vector"], noise_a.inputs["Vector"])

    mp_b = nt.nodes.new("ShaderNodeMapping")
    mp_b.inputs["Scale"].default_value = (14.0, 7.5, 1.0)
    mp_b.inputs["Location"].default_value = (1.73, 0.0, 3.17)
    nt.links.new(tc.outputs["UV"], mp_b.inputs["Vector"])

    noise_b = nt.nodes.new("ShaderNodeTexNoise")
    noise_b.noise_dimensions = "3D"
    noise_b.inputs["Scale"].default_value = 2.6
    noise_b.inputs["Detail"].default_value = 7.0
    noise_b.inputs["Roughness"].default_value = 0.62
    noise_b.inputs["Distortion"].default_value = 1.65
    nt.links.new(mp_b.outputs["Vector"], noise_b.inputs["Vector"])

    lava_blend = nt.nodes.new("ShaderNodeMix")
    lava_blend.data_type = "FLOAT"
    lava_blend.inputs["Factor"].default_value = 0.5
    nt.links.new(noise_a.outputs["Fac"], lava_blend.inputs["A"])
    nt.links.new(noise_b.outputs["Fac"], lava_blend.inputs["B"])

    lava_ramp = nt.nodes.new("ShaderNodeValToRGB")
    lava_ramp.color_ramp.elements[0].position = 0.34
    lava_ramp.color_ramp.elements[0].color = (0.14, 0.008, 0.001, 1.0)
    e1 = lava_ramp.color_ramp.elements.new(0.50)
    e1.color = (0.85, 0.11, 0.003, 1.0)
    e2 = lava_ramp.color_ramp.elements.new(0.67)
    e2.color = (1.0, 0.38, 0.018, 1.0)
    lava_ramp.color_ramp.elements[1].position = 0.85
    lava_ramp.color_ramp.elements[1].color = (1.0, 0.74, 0.12, 1.0)
    nt.links.new(lava_blend.outputs["Result"], lava_ramp.inputs["Fac"])

    lava_masked = nt.nodes.new("ShaderNodeMix")
    lava_masked.data_type = "RGBA"
    lava_masked.blend_type = "MULTIPLY"
    lava_masked.inputs["Factor"].default_value = 1.0
    nt.links.new(lava_ramp.outputs["Color"], lava_masked.inputs["A"])
    nt.links.new(t_lava.outputs["Color"], lava_masked.inputs["B"])

    lava_gain = nt.nodes.new("ShaderNodeHueSaturation")
    lava_gain.inputs["Value"].default_value = 1.75
    nt.links.new(lava_masked.outputs["Result"], lava_gain.inputs["Color"])

    ruby_col = nt.nodes.new("ShaderNodeRGB")
    ruby_col.outputs["Color"].default_value = (0.85, 0.03, 0.025, 1.0)
    ruby_masked = nt.nodes.new("ShaderNodeMix")
    ruby_masked.data_type = "RGBA"
    ruby_masked.blend_type = "MULTIPLY"
    ruby_masked.inputs["Factor"].default_value = 1.0
    nt.links.new(ruby_col.outputs["Color"], ruby_masked.inputs["A"])
    nt.links.new(t_ruby.outputs["Color"], ruby_masked.inputs["B"])

    ruby_gain = nt.nodes.new("ShaderNodeHueSaturation")
    ruby_gain.inputs["Value"].default_value = 0.95
    nt.links.new(ruby_masked.outputs["Result"], ruby_gain.inputs["Color"])

    add_lava = nt.nodes.new("ShaderNodeMix")
    add_lava.data_type = "RGBA"
    add_lava.blend_type = "ADD"
    add_lava.inputs["Factor"].default_value = 1.0
    nt.links.new(alb_base_em.outputs["Color"], add_lava.inputs["A"])
    nt.links.new(lava_gain.outputs["Color"], add_lava.inputs["B"])

    add_ruby = nt.nodes.new("ShaderNodeMix")
    add_ruby.data_type = "RGBA"
    add_ruby.blend_type = "ADD"
    add_ruby.inputs["Factor"].default_value = 1.0
    nt.links.new(add_lava.outputs["Result"], add_ruby.inputs["A"])
    nt.links.new(ruby_gain.outputs["Color"], add_ruby.inputs["B"])

    bump = nt.nodes.new("ShaderNodeBump")
    bump.inputs["Strength"].default_value = 0.42
    bump.inputs["Distance"].default_value = 0.035

    nt.links.new(t_alb.outputs["Color"], bsdf.inputs["Base Color"])
    nt.links.new(t_met.outputs["Color"], bsdf.inputs["Metallic"])
    nt.links.new(t_hgt.outputs["Color"], bump.inputs["Height"])
    nt.links.new(bump.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(add_ruby.outputs["Result"], bsdf.inputs["Emission Color"])
    bsdf.inputs["Emission Strength"].default_value = 1.0
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])

    return mat, mp_a, mp_b, lava_blend, ruby_gain


def build_bowl_fg_material(pbr_dir, prep_dir):
    mat = bpy.data.materials.new("Citadel_BowlFG_V3")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.inputs["Roughness"].default_value = 0.50
    bsdf.inputs["Specular IOR Level"].default_value = 0.55

    t_alb = nt.nodes.new("ShaderNodeTexImage")
    t_alb.image = load_img(os.path.join(prep_dir, "backdrop_albedo_clean.png"), "sRGB")
    t_alb.extension = "EXTEND"

    t_fg = nt.nodes.new("ShaderNodeTexImage")
    t_fg.image = load_img(os.path.join(prep_dir, "backdrop_bowl_fg_mask.png"), "Non-Color")
    t_fg.extension = "EXTEND"

    t_hgt = nt.nodes.new("ShaderNodeTexImage")
    t_hgt.image = load_img(os.path.join(prep_dir, "backdrop_height_clean.png"), "Non-Color")
    t_hgt.extension = "EXTEND"

    alb_em = nt.nodes.new("ShaderNodeHueSaturation")
    alb_em.inputs["Value"].default_value = 0.72
    nt.links.new(t_alb.outputs["Color"], alb_em.inputs["Color"])

    bump = nt.nodes.new("ShaderNodeBump")
    bump.inputs["Strength"].default_value = 0.42
    bump.inputs["Distance"].default_value = 0.035

    nt.links.new(t_alb.outputs["Color"], bsdf.inputs["Base Color"])
    nt.links.new(t_fg.outputs["Color"], bsdf.inputs["Alpha"])
    nt.links.new(t_hgt.outputs["Color"], bump.inputs["Height"])
    nt.links.new(bump.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(alb_em.outputs["Color"], bsdf.inputs["Emission Color"])
    bsdf.inputs["Emission Strength"].default_value = 1.0
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    return mat


def build_vdb_fire_material():
    """
    Studio VFX Pyro shader on native OpenVDB Volume objects (`density` + `flame` grids):
      - Calibrated for Blender object-space volume integration under AgX so flames stay
        100% rich volcanic crimson -> blazing orange -> molten amber -> golden core (NEVER clipped white!)
      - Multiplies Mantaflow fluid flame with upward-advected 3D curl turbulence to carve
        razor-sharp licking medieval brazier flame tongues + curling dark atmospheric smoke!
    """
    mat = bpy.data.materials.new("Citadel_VDB_FireSmoke")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    vinfo = nt.nodes.new("ShaderNodeVolumeInfo")
    tc = nt.nodes.new("ShaderNodeTexCoord")

    # Isotropic curling 4D turbulence (subtractive carving turns rounded VDB envelope into
    # razor-sharp, pointed, licking medieval brazier flame tongues!)
    f_mp = nt.nodes.new("ShaderNodeMapping")
    f_mp.name = "FireDetailMap"
    f_mp.inputs["Scale"].default_value = (0.85, 0.85, 0.65)
    nt.links.new(tc.outputs["Object"], f_mp.inputs["Vector"])

    f_noise = nt.nodes.new("ShaderNodeTexNoise")
    f_noise.noise_dimensions = "4D"
    f_noise.name = "FireDetailNoise"
    f_noise.inputs["Scale"].default_value = 2.0
    f_noise.inputs["Detail"].default_value = 6.0
    f_noise.inputs["Roughness"].default_value = 0.64
    f_noise.inputs["Distortion"].default_value = 3.0
    nt.links.new(f_mp.outputs["Vector"], f_noise.inputs["Vector"])

    # Height-aware taper: carve pointed flickering flame tongues from bowl lip all the way to tips!
    sep_obj = nt.nodes.new("ShaderNodeSeparateXYZ")
    nt.links.new(tc.outputs["Object"], sep_obj.inputs["Vector"])

    z_taper = nt.nodes.new("ShaderNodeMapRange")
    z_taper.inputs["From Min"].default_value = 0.22
    z_taper.inputs["From Max"].default_value = 2.15
    z_taper.inputs["To Min"].default_value = 0.30
    z_taper.inputs["To Max"].default_value = 0.96
    z_taper.clamp = True
    nt.links.new(sep_obj.outputs["Z"], z_taper.inputs["Value"])

    # Erode flame with curling turbulence weighted by height -> pointed dancing fire tips!
    erode_amt = nt.nodes.new("ShaderNodeMath")
    erode_amt.operation = "MULTIPLY"
    nt.links.new(f_noise.outputs["Fac"], erode_amt.inputs[0])
    nt.links.new(z_taper.outputs["Result"], erode_amt.inputs[1])

    carved_flame = nt.nodes.new("ShaderNodeMath")
    carved_flame.operation = "SUBTRACT"
    carved_flame.use_clamp = True
    nt.links.new(vinfo.outputs["Flame"], carved_flame.inputs[0])
    nt.links.new(erode_amt.outputs["Value"], carved_flame.inputs[1])

    # 1. Rising dark atmospheric gothic smoke strictly where flame has cooled!
    flame_sub = nt.nodes.new("ShaderNodeMath")
    flame_sub.operation = "MULTIPLY"
    flame_sub.inputs[1].default_value = 1.6
    nt.links.new(carved_flame.outputs["Value"], flame_sub.inputs[0])

    smoke_only = nt.nodes.new("ShaderNodeMath")
    smoke_only.operation = "SUBTRACT"
    smoke_only.use_clamp = True
    nt.links.new(vinfo.outputs["Density"], smoke_only.inputs[0])
    nt.links.new(flame_sub.outputs["Value"], smoke_only.inputs[1])

    # Visible wispy dark gothic smoke curling up into the moonlit arches above the fire
    smoke_dens = nt.nodes.new("ShaderNodeMapRange")
    smoke_dens.inputs["From Min"].default_value = 0.04
    smoke_dens.inputs["From Max"].default_value = 0.80
    smoke_dens.inputs["To Min"].default_value = 0.0
    smoke_dens.inputs["To Max"].default_value = 1.65
    smoke_dens.clamp = True
    nt.links.new(smoke_only.outputs["Value"], smoke_dens.inputs["Value"])

    vol_smoke = nt.nodes.new("ShaderNodeVolumePrincipled")
    vol_smoke.inputs["Color"].default_value = (0.09, 0.085, 0.095, 1.0)
    vol_smoke.inputs["Anisotropy"].default_value = 0.25
    vol_smoke.inputs["Emission Strength"].default_value = 0.0
    vol_smoke.inputs["Blackbody Intensity"].default_value = 0.0
    vol_smoke.inputs["Density Attribute"].default_value = ""
    vol_smoke.inputs["Temperature Attribute"].default_value = ""
    nt.links.new(smoke_dens.outputs["Result"], vol_smoke.inputs["Density"])

    # 2. TRUE LINEAR-RGB AgX VOLCANIC FIRE PALETTE (blazing deep orange-red & molten gold, ZERO lemon-yellow!)
    flame_norm = nt.nodes.new("ShaderNodeMapRange")
    flame_norm.inputs["From Min"].default_value = 0.04
    flame_norm.inputs["From Max"].default_value = 0.72
    flame_norm.inputs["To Min"].default_value = 0.0
    flame_norm.inputs["To Max"].default_value = 1.0
    flame_norm.clamp = True
    nt.links.new(carved_flame.outputs["Value"], flame_norm.inputs["Value"])

    col_ramp = nt.nodes.new("ShaderNodeValToRGB")
    col_ramp.color_ramp.elements[0].position = 0.0
    col_ramp.color_ramp.elements[0].color = (0.38, 0.002, 0.000, 1.0)    # deep crimson outer licks
    e1 = col_ramp.color_ramp.elements.new(0.32)
    e1.color = (1.00, 0.022, 0.000, 1.0)                                 # rich fiery volcanic red-orange
    e2 = col_ramp.color_ramp.elements.new(0.62)
    e2.color = (1.00, 0.085, 0.001, 1.0)                                 # blazing hearth orange
    e3 = col_ramp.color_ramp.elements.new(0.86)
    e3.color = (1.00, 0.220, 0.004, 1.0)                                 # hot molten amber-orange
    col_ramp.color_ramp.elements[1].position = 1.0
    col_ramp.color_ramp.elements[1].color = (1.00, 0.440, 0.025, 1.0)    # vivid golden-amber inner core
    nt.links.new(flame_norm.outputs["Result"], col_ramp.inputs["Fac"])

    flame_pow = nt.nodes.new("ShaderNodeMath")
    flame_pow.operation = "POWER"
    flame_pow.inputs[1].default_value = 1.65
    nt.links.new(flame_norm.outputs["Result"], flame_pow.inputs[0])

    flame_str = nt.nodes.new("ShaderNodeMath")
    flame_str.operation = "MULTIPLY"
    flame_str.inputs[1].default_value = 3.2
    nt.links.new(flame_pow.outputs["Value"], flame_str.inputs[0])

    vol_fire = nt.nodes.new("ShaderNodeEmission")
    nt.links.new(col_ramp.outputs["Color"], vol_fire.inputs["Color"])
    nt.links.new(flame_str.outputs["Value"], vol_fire.inputs["Strength"])

    add_vol = nt.nodes.new("ShaderNodeAddShader")
    nt.links.new(vol_smoke.outputs["Volume"], add_vol.inputs[0])
    nt.links.new(vol_fire.outputs["Emission"], add_vol.inputs[1])
    nt.links.new(add_vol.outputs["Shader"], out.inputs["Volume"])
    return mat, f_mp, f_noise


def mount_vdb_sequence(col, side, vdb_dir, cx, y_pos, z_bowl_base, scale_xyz, bake_end, fire_mat):
    """Import a baked Mantaflow OpenVDB sequence centered accurately inside a brazier bowl."""
    first_vdb = os.path.join(vdb_dir, "data", "fluid_data_0001.vdb")
    if not os.path.exists(first_vdb):
        raise FileNotFoundError(f"Missing OpenVDB cache: {first_vdb}")
    vol = bpy.data.volumes.new(f"Citadel_FireVDB_{side}")
    vol.filepath = first_vdb
    vol.is_sequence = True
    vol.frame_duration = bake_end
    vol.frame_start = 1
    vol.frame_offset = 0
    vol.sequence_mode = "CLIP"

    sx, sy, sz = scale_xyz
    obj = bpy.data.objects.new(f"Citadel_FireVDB_{side}", vol)
    # Measured Mantaflow OpenVDB local grid bounds: x in [0..4.4], y in [0..3.84], z in [0..4.4]
    # Center the VDB origin accurately onto (cx, y_pos, z_bowl_base)!
    obj.scale = (sx, sy, sz)
    obj.location = (cx - 2.20 * sx, y_pos - 1.92 * sy, z_bowl_base - 0.16 * sz)
    obj.data.materials.append(fire_mat)
    # Clean camera-only volume so ZERO Monte-Carlo fireflies hit the stone wall (point lights illuminate stone!)
    obj.visible_diffuse = False
    obj.visible_glossy = False
    obj.visible_transmission = False
    obj.visible_shadow = False
    col.objects.link(obj)
    return obj


def load_png_rgba(path):
    img = bpy.data.images.load(path, check_existing=False)
    w, h = img.size[0], img.size[1]
    arr = np.empty(w * h * 4, dtype=np.float32)
    img.pixels.foreach_get(arr)
    bpy.data.images.remove(img)
    return arr.reshape((h, w, 4)).copy()


def save_png_rgba(arr, path):
    h, w, _ = arr.shape
    img = bpy.data.images.new(os.path.basename(path), width=w, height=h, alpha=True)
    img.pixels.foreach_set(np.clip(arr, 0.0, 1.0).ravel())
    img.filepath_raw = path
    img.file_format = "PNG"
    img.save()
    bpy.data.images.remove(img)


def run_seamless_crossfade(raw_dir, loop_dir, loop_start, loop_frames, blend_frames):
    os.makedirs(loop_dir, exist_ok=True)
    print(f"[Crossfade] Blending {blend_frames} seam frames -> {loop_frames} seamless loop frames...")
    for i in range(loop_frames):
        dst = os.path.join(loop_dir, f"frame_{i + 1:04d}.png")
        main_src = os.path.join(raw_dir, f"frame_{loop_start + i:04d}.png")
        if i < blend_frames:
            tail_src = os.path.join(raw_dir, f"frame_{loop_start + loop_frames + i:04d}.png")
            w = 0.5 - 0.5 * math.cos(math.pi * (i + 0.5) / float(blend_frames))
            a_main = load_png_rgba(main_src)
            a_tail = load_png_rgba(tail_src)
            save_png_rgba(a_tail * (1.0 - w) + a_main * w, dst)
        else:
            shutil.copy2(main_src, dst)
    print(f"[Crossfade] Complete -> {loop_dir} ({loop_frames} frames)")


def main():
    args = parse_args()
    raw_dir = os.path.join(args.work_dir, "raw_seq")
    loop_dir = os.path.join(args.work_dir, "loop_seq")
    test_dir = os.path.join(args.work_dir, "test_frames")
    kf_dir = os.path.join(args.work_dir, "keyframes")
    vdb_l_dir = os.path.join(args.work_dir, "vdb_native_L")
    vdb_r_dir = os.path.join(args.work_dir, "vdb_native_R")
    for d in (raw_dir, loop_dir, test_dir, kf_dir):
        os.makedirs(d, exist_ok=True)

    if args.crossfade_only:
        run_seamless_crossfade(raw_dir, loop_dir, args.loop_start, args.loop_frames, args.blend_frames)
        return

    # 1. Bake BOTH native-scale Mantaflow OpenVDB caches unless --skip-bake
    if not args.skip_bake:
        bake_one_native_vdb("L", vdb_l_dir, args.res, args.bake_end, 0.0)
        bake_one_native_vdb("R", vdb_r_dir, args.res, args.bake_end, 2.35)

    # 2. Load studio master template for Cycles OptiX AgX render assembly
    bpy.ops.wm.open_mainfile(filepath=args.studio_blend)
    scene = bpy.context.scene
    enable_optix_gpu(scene)

    # Clean compositor & world (zero blurry haze or fog bloom!)
    scene.use_nodes = False
    try:
        scene.compositing_node_group = None
    except Exception:
        pass
    for obj in list(bpy.data.objects):
        if obj.name != "Cam_Backdrop_16x9":
            obj.hide_render = True
    if scene.world and scene.world.node_tree:
        wnt = scene.world.node_tree
        for n in wnt.nodes:
            if n.type == "BACKGROUND":
                n.inputs["Color"].default_value = (0.06, 0.06, 0.08, 1.0)
                n.inputs["Strength"].default_value = 0.28
            elif n.type == "OUTPUT_WORLD":
                for lnk in list(n.inputs["Volume"].links):
                    wnt.links.remove(lnk)

    scene.render.film_transparent = False
    scene.render.use_persistent_data = True
    scene.render.resolution_x = 1920
    scene.render.resolution_y = 1080
    scene.render.resolution_percentage = 100
    scene.render.fps = 24
    scene.render.image_settings.file_format = "PNG"
    scene.render.image_settings.color_mode = "RGBA"
    scene.cycles.samples = args.samples
    scene.cycles.use_adaptive_sampling = True
    scene.cycles.adaptive_threshold = 0.045
    scene.cycles.use_denoising = True
    scene.cycles.denoiser = "OPENIMAGEDENOISE"
    scene.cycles.denoising_input_passes = "RGB_ALBEDO_NORMAL"
    try:
        scene.cycles.denoising_use_gpu = True
    except Exception:
        pass
    scene.cycles.max_bounces = 2
    scene.cycles.diffuse_bounces = 1
    scene.cycles.glossy_bounces = 1
    scene.cycles.transmission_bounces = 0
    scene.cycles.volume_bounces = 0
    scene.cycles.volume_step_rate = 0.65
    scene.cycles.volume_max_steps = 128
    scene.cycles.transparent_max_bounces = 4
    scene.view_settings.view_transform = "AgX"
    try:
        scene.view_settings.look = "AgX - Medium High Contrast"
    except Exception:
        pass
    scene.view_settings.exposure = 0.05

    col = bpy.data.collections.new("Citadel_V3_Stage")
    scene.collection.children.link(col)

    # 100% LOCKED ROCK-STEADY TRIPOD CAMERA (ZERO keyframes!)
    cam = bpy.data.objects["Cam_Backdrop_16x9"]
    scene.camera = cam
    cam.data.type = "PERSP"
    cam.data.lens = 50.0
    cam.data.sensor_width = 36.0
    cam.location = (0.0, -5.56, 0.0)
    cam.rotation_euler = (math.pi * 0.5, 0.0, 0.0)
    cam.data.dof.use_dof = False

    def plane_dims_at_y(y_plane):
        d = y_plane - cam.location.y
        w = d * (cam.data.sensor_width / cam.data.lens)
        h = w * (1080.0 / 1920.0)
        return w, h

    def px_to_world_at_y(px, py, y_plane):
        w, h = plane_dims_at_y(y_plane)
        x = ((px / 1920.0) * 2.0 - 1.0) * (w * 0.5)
        z = (1.0 - (py / 1080.0) * 2.0) * (h * 0.5)
        return x, z

    # 1. Exact 1:1 planar obsidian hall wall at y = 0.0
    w_wall, h_wall = plane_dims_at_y(0.0)
    wall = make_uv_plane("Citadel_Wall", w_wall, h_wall, y_pos=0.0)
    col.objects.link(wall)
    wall_mat, mp_a, mp_b, lava_blend, ruby_gain = build_wall_material(args.pbr_dir, args.prep_dir)
    wall.data.materials.append(wall_mat)

    # 2. Foreground curved stone bowl lip occluder at y = -0.58 (casts zero shadow!)
    w_fg, h_fg = plane_dims_at_y(-0.58)
    bowl_fg = make_uv_plane("Citadel_BowlLipFG", w_fg, h_fg, y_pos=-0.58)
    col.objects.link(bowl_fg)
    bowl_fg.visible_shadow = False
    bowl_fg.visible_diffuse = False
    bowl_fg.visible_glossy = False
    bowl_fg.data.materials.append(build_bowl_fg_material(args.pbr_dir, args.prep_dir))

    # 3. Mount BOTH native-scale baked OpenVDB fire+smoke braziers at y = -0.30!
    y_fire = -0.30
    x_l, z_l = px_to_world_at_y(354.0, 594.0, y_fire)
    x_r, z_r = px_to_world_at_y(1566.0, 594.0, y_fire)
    fire_scale = (0.060, 0.060, 0.135)
    fire_mat, f_mp, f_noise = build_vdb_fire_material()
    mount_vdb_sequence(col, "L", vdb_l_dir, x_l, y_fire, z_l, fire_scale, args.bake_end, fire_mat)
    mount_vdb_sequence(col, "R", vdb_r_dir, x_r, y_fire, z_r, fire_scale, args.bake_end, fire_mat)
    print(f"[CitadelV3] Mounted VDB braziers @ L=({x_l:.4f}, {y_fire}, {z_l:.4f}), R=({x_r:.4f}, {y_fire}, {z_r:.4f}), scale={fire_scale}")

    # 4. Silky-smooth dynamic Cycles firelight bounce + cool upper clerestory moonbeams
    def add_pt(name, loc, energy, color, rad, vol_scatter=False):
        ld = bpy.data.lights.new(name, type="POINT")
        ld.energy = energy
        ld.color = color
        ld.shadow_soft_size = rad
        o = bpy.data.objects.new(name, ld)
        o.location = loc
        o.visible_volume_scatter = vol_scatter
        col.objects.link(o)
        return o

    fl_l = add_pt("CitadelFireLight_L", (x_l, -0.58, z_l + 0.16), 14.0, (1.0, 0.36, 0.04), 0.28, vol_scatter=False)
    fl_r = add_pt("CitadelFireLight_R", (x_r, -0.58, z_r + 0.16), 14.0, (1.0, 0.36, 0.04), 0.28, vol_scatter=False)
    lava_l = add_pt("CitadelLavaLight_L", (-1.45, -0.55, -0.82), 12.0, (1.0, 0.22, 0.02), 0.36, vol_scatter=False)
    lava_r = add_pt("CitadelLavaLight_R", (1.45, -0.55, -0.82), 12.0, (1.0, 0.22, 0.02), 0.36, vol_scatter=False)
    ruby_pt = add_pt("CitadelRubyLight", (0.0, -0.52, 0.78), 4.0, (1.0, 0.10, 0.08), 0.24, vol_scatter=False)
    # Subtle cool upper vault bounce (keeps rising dark gothic smoke dark & atmospheric, never milky white!)
    add_pt("CitadelMoon_L", (-0.95, -0.85, 1.15), 14.0, (0.52, 0.72, 1.0), 0.65, vol_scatter=True)
    add_pt("CitadelMoon_R", (0.95, -0.85, 1.15), 14.0, (0.52, 0.72, 1.0), 0.65, vol_scatter=True)

    # 5. Keyframe cyclic lights & continuous dual-phase downward lava over EXACT loop_frames period (96f)!
    scene.frame_start = 1
    scene.frame_end = args.bake_end
    for f in range(1, args.bake_end + 1):
        t = ((f - args.loop_start) % args.loop_frames) / float(args.loop_frames)
        a = t * math.tau

        p_a = t
        p_b = (t + 0.5) % 1.0
        w_b = 1.0 - abs(2.0 * p_b - 1.0)
        mp_a.inputs["Location"].default_value = (0.0, p_a * 2.4, 0.0)
        mp_a.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)
        mp_b.inputs["Location"].default_value = (1.73, p_b * 2.4, 3.17)
        mp_b.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)
        lava_blend.inputs["Factor"].default_value = w_b
        lava_blend.inputs["Factor"].keyframe_insert(data_path="default_value", frame=f)

        fl_l.data.energy = 14.0 + 6.0 * math.sin(a * 3.0) + 3.2 * math.cos(a * 5.0 + 0.4) + 1.8 * math.sin(a * 7.0)
        fl_r.data.energy = 14.0 + 6.0 * math.sin(a * 3.0 + 1.7) + 3.2 * math.cos(a * 5.0 - 0.9) + 1.8 * math.sin(a * 7.0 + 2.1)
        lava_l.data.energy = 12.0 + 4.0 * math.sin(a * 2.0 + 0.3)
        lava_r.data.energy = 12.0 + 4.0 * math.cos(a * 2.0 + 0.3)
        ruby_pt.data.energy = 4.0 + 2.0 * math.sin(a)
        for lo in (fl_l, fl_r, lava_l, lava_r, ruby_pt):
            lo.data.keyframe_insert(data_path="energy", frame=f)

        # Periodic 4D upward flame-tongue detail advection (strictly periodic over 96f!)
        f_mp.inputs["Location"].default_value = (0.25 * math.cos(a * 2.0), 0.25 * math.sin(a * 2.0), -1.8 * math.sin(a))
        f_mp.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)
        f_noise.inputs["W"].default_value = 0.85 * math.cos(a * 2.0) + 0.45 * math.sin(a * 3.0)
        f_noise.inputs["W"].keyframe_insert(data_path="default_value", frame=f)

        ruby_gain.inputs["Value"].default_value = 0.95 + 0.35 * math.sin(a)
        ruby_gain.inputs["Value"].keyframe_insert(data_path="default_value", frame=f)

    blend_out = os.path.join(args.work_dir, "citadel_v3_vdb_stage.blend")
    bpy.ops.wm.save_as_mainfile(filepath=blend_out)
    print(f"[CitadelV3] Saved VDB render stage -> {blend_out}")

    if args.test_only:
        for tf in (75,):
            scene.frame_set(tf)
            out_p = os.path.join(test_dir, f"test_f{tf:04d}.png")
            scene.render.filepath = out_p
            bpy.ops.render.render(write_still=True)
            print(f"[CitadelV3] Diagnostic frame rendered -> {out_p}")
        return

    render_start = args.loop_start
    render_end = args.loop_start + args.loop_frames + args.blend_frames - 1
    scene.frame_start = render_start
    scene.frame_end = render_end
    scene.render.filepath = os.path.join(raw_dir, "frame_")
    t1 = time.time()
    print(f"[CitadelV3] Rendering Cycles OptiX frames {render_start}..{render_end} ({render_end - render_start + 1} frames @ {args.samples} samples)...")
    bpy.ops.render.render(animation=True)
    print(f"[CitadelV3] Raw render complete in {time.time() - t1:.1f}s!")

    run_seamless_crossfade(raw_dir, loop_dir, args.loop_start, args.loop_frames, args.blend_frames)

    for kf in (1, 24, 48, 72):
        shutil.copy2(os.path.join(loop_dir, f"frame_{kf:04d}.png"), os.path.join(kf_dir, f"keyframe_{kf:04d}.png"))
    print(f"[CitadelV3] Saved 4 keyframes (1, 24, 48, 72) -> {kf_dir}")


if __name__ == "__main__":
    main()
