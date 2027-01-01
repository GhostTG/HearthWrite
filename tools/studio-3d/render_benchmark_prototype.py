"""
HearthWrite Studio 3D — Flagship Cycles OptiX + AgX Benchmark Prototype
("Ember Forge Sanctum" — Backdrop 1920x1080 + Alpha Avatar Frame 512x512)

Demonstrates the Studio 3D pipeline on RTX 2060 SUPER + Blender 5.3:
- Loaded directly on top of HearthWrite-Studio-Master.blend (Cycles OptiX + AgX)
- True 3D volumetric fire plumes (Principled Volume + animated 4D noise advection + blackbody)
- Volumetric atmospheric mist with motivated warm key + cool moonlit rim god rays
- Chased aged-brass + carved obsidian-basalt + SSS molten ember core PBR materials
- Shallow cinematic depth-of-field bokeh + 3D drifting volumetric embers
- Profile Panel Safe-Zone composition (hero architecture & braziers frame the 1140px card)
- Seamless 48-frame (24 fps, 2.0s) or 72-frame (24 fps, 3.0s) loop using periodic 4D/trig motion

Modes:
  --mode lookdev-backdrop   Fast single hero frame (1280x720, 48 samples) for visual inspection
  --mode backdrop           Full 1920x1080 seamless PNG sequence
  --mode lookdev-frame      Fast single 512x512 RGBA alpha frame for visual inspection
  --mode frame              Full 512x512 RGBA seamless PNG sequence (for VP9-alpha .webm)
"""

import argparse
import math
import os
import random
import sys
import bpy
import bmesh
from mathutils import Vector, Euler


def parse_args():
    argv = sys.argv
    if "--" in argv:
        argv = argv[argv.index("--") + 1:]
    else:
        argv = []
    parser = argparse.ArgumentParser()
    parser.add_argument(
        "--mode",
        choices=["lookdev-backdrop", "backdrop", "lookdev-frame", "frame"],
        default="lookdev-backdrop",
    )
    parser.add_argument("--frames", type=int, default=48)
    parser.add_argument("--samples", type=int, default=64)
    parser.add_argument(
        "--out-dir",
        default="/home/tre/hw-work/studio-3d/prototype",
    )
    return parser.parse_args(argv)


def link_to_col(obj, col):
    for c in list(obj.users_collection):
        c.objects.unlink(obj)
    col.objects.link(obj)
    return obj


def set_smooth(obj):
    if obj.type == "MESH" and obj.data.polygons:
        obj.data.polygons.foreach_set("use_smooth", [True] * len(obj.data.polygons))
        obj.data.update()


def add_bevel_and_subsurf(obj, bevel_w=0.015, bevel_seg=3, subsurf_lvl=1):
    if bevel_w > 0:
        bv = obj.modifiers.new("Bevel", "BEVEL")
        bv.width = bevel_w
        bv.segments = bevel_seg
        bv.limit_method = "ANGLE"
        bv.angle_limit = math.radians(28.0)
    if subsurf_lvl > 0:
        ss = obj.modifiers.new("Subsurf", "SUBSURF")
        ss.levels = subsurf_lvl
        ss.render_levels = subsurf_lvl
    set_smooth(obj)


def make_animated_volumetric_fire_material(name="HW_Proto_VolFire"):
    """True 3D Principled Volume flame shader with smooth spherical falloff + 4D animated rising turbulence."""
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    out.location = (920, 0)

    vol = nt.nodes.new("ShaderNodeVolumePrincipled")
    vol.location = (620, 0)
    vol.inputs["Color"].default_value = (0.09, 0.06, 0.055, 1.0)
    vol.inputs["Anisotropy"].default_value = 0.55
    vol.inputs["Blackbody Tint"].default_value = (1.0, 0.54, 0.18, 1.0)

    # Object coordinates in [-1, 1] inside unit sphere/teardrop volume mesh
    tc = nt.nodes.new("ShaderNodeTexCoord")
    tc.location = (-1040, 0)

    # Gradient sphere falloff (strong at center/base, zero cleanly at outer shell -> zero hard box edges!)
    grad = nt.nodes.new("ShaderNodeTexGradient")
    grad.gradient_type = "QUADRATIC_SPHERE"
    grad.location = (-680, 260)
    nt.links.new(tc.outputs["Object"], grad.inputs["Vector"])

    # Rising turbulent displacement via animated Mapping Z + 4D Noise W
    mp = nt.nodes.new("ShaderNodeMapping")
    mp.location = (-780, -140)
    mp.inputs["Scale"].default_value = (2.1, 2.1, 1.05)
    mp.name = "FireMapping"
    nt.links.new(tc.outputs["Object"], mp.inputs["Vector"])

    noise = nt.nodes.new("ShaderNodeTexNoise")
    noise.noise_dimensions = "4D"
    noise.location = (-500, -140)
    noise.inputs["Scale"].default_value = 2.8
    noise.inputs["Detail"].default_value = 6.0
    noise.inputs["Roughness"].default_value = 0.65
    noise.inputs["Distortion"].default_value = 2.1
    noise.name = "FireNoise4D"
    nt.links.new(mp.outputs["Vector"], noise.inputs["Vector"])

    # Taper width toward top of flame (tall natural tongues!)
    sep = nt.nodes.new("ShaderNodeSeparateXYZ")
    sep.location = (-720, 420)
    nt.links.new(tc.outputs["Object"], sep.inputs["Vector"])

    z_fade = nt.nodes.new("ShaderNodeMapRange")
    z_fade.location = (-460, 420)
    z_fade.inputs["From Min"].default_value = -0.95
    z_fade.inputs["From Max"].default_value = 0.95
    z_fade.inputs["To Min"].default_value = 1.15
    z_fade.inputs["To Max"].default_value = 0.08
    nt.links.new(sep.outputs["Z"], z_fade.inputs["Value"])

    # Multiply radial falloff by turbulent flame wisps and vertical taper
    mul_d = nt.nodes.new("ShaderNodeMath")
    mul_d.operation = "MULTIPLY"
    mul_d.location = (-180, 140)
    nt.links.new(grad.outputs["Fac"], mul_d.inputs[0])
    nt.links.new(noise.outputs["Fac"], mul_d.inputs[1])

    mul_t = nt.nodes.new("ShaderNodeMath")
    mul_t.operation = "MULTIPLY"
    mul_t.location = (-20, 140)
    nt.links.new(mul_d.outputs["Value"], mul_t.inputs[0])
    nt.links.new(z_fade.outputs["Result"], mul_t.inputs[1])

    ramp_d = nt.nodes.new("ShaderNodeValToRGB")
    ramp_d.location = (120, 220)
    ramp_d.color_ramp.elements[0].position = 0.08
    ramp_d.color_ramp.elements[0].color = (0.0, 0.0, 0.0, 1.0)
    ramp_d.color_ramp.elements[1].position = 0.36
    ramp_d.color_ramp.elements[1].color = (1.0, 1.0, 1.0, 1.0)
    nt.links.new(mul_t.outputs["Value"], ramp_d.inputs["Fac"])

    scale_d = nt.nodes.new("ShaderNodeMath")
    scale_d.operation = "MULTIPLY"
    scale_d.location = (380, 220)
    scale_d.inputs[1].default_value = 14.0
    nt.links.new(ramp_d.outputs["Color"], scale_d.inputs[0])
    nt.links.new(scale_d.outputs["Value"], vol.inputs["Density"])

    # Blackbody intensity: fiery glowing orange-gold volumetric core
    ramp_bb = nt.nodes.new("ShaderNodeValToRGB")
    ramp_bb.location = (120, -80)
    ramp_bb.color_ramp.elements[0].position = 0.10
    ramp_bb.color_ramp.elements[0].color = (0.0, 0.0, 0.0, 1.0)
    ramp_bb.color_ramp.elements[1].position = 0.38
    ramp_bb.color_ramp.elements[1].color = (1.0, 1.0, 1.0, 1.0)
    nt.links.new(mul_t.outputs["Value"], ramp_bb.inputs["Fac"])

    scale_bb = nt.nodes.new("ShaderNodeMath")
    scale_bb.operation = "MULTIPLY"
    scale_bb.location = (380, -80)
    scale_bb.inputs[1].default_value = 12.0
    nt.links.new(ramp_bb.outputs["Color"], scale_bb.inputs[0])
    nt.links.new(scale_bb.outputs["Value"], vol.inputs["Blackbody Intensity"])

    # Temperature gradient (deep crimson-amber outer licks -> incandescent golden heart)
    map_temp = nt.nodes.new("ShaderNodeMapRange")
    map_temp.location = (360, -280)
    map_temp.inputs["From Min"].default_value = 0.08
    map_temp.inputs["From Max"].default_value = 0.50
    map_temp.inputs["To Min"].default_value = 1550.0
    map_temp.inputs["To Max"].default_value = 3600.0
    nt.links.new(mul_t.outputs["Value"], map_temp.inputs["Value"])
    nt.links.new(map_temp.outputs["Result"], vol.inputs["Temperature"])

    nt.links.new(vol.outputs["Volume"], out.inputs["Volume"])
    return m, mp, noise


def make_ember_particle_material():
    m = bpy.data.materials.new("HW_Proto_EmberSpark")
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()
    out = nt.nodes.new("ShaderNodeOutputMaterial")
    em = nt.nodes.new("ShaderNodeEmission")
    em.inputs["Color"].default_value = (1.0, 0.44, 0.10, 1.0)
    em.inputs["Strength"].default_value = 26.0
    nt.links.new(em.outputs["Emission"], out.inputs["Surface"])
    return m


def build_fluted_pillar_and_brazier(col, x_sign, mat_basalt, mat_brass, mat_obsidian, mat_ember, mat_fire):
    """Build a hero sculpted dark-basalt gothic pillar + dragon-claw forged brass brazier + real volumetric flame."""
    x_pos = x_sign * 3.65

    # 1. Stepped octagonal plinth
    bpy.ops.mesh.primitive_cylinder_add(vertices=8, radius=0.82, depth=0.55, location=(x_pos, 0.55, 0.275))
    plinth = link_to_col(bpy.context.active_object, col)
    plinth.name = f"Plinth_{'R' if x_sign > 0 else 'L'}"
    plinth.data.materials.append(mat_basalt)
    add_bevel_and_subsurf(plinth, 0.035, 3, 1)

    # 2. Fluted monumental gothic column shaft (crafted in bmesh with real concave flutes)
    bm = bmesh.new()
    flutes = 16
    rings = 14
    seg_per_flute = 4
    total_ang = flutes * seg_per_flute
    height = 6.2
    z0 = 0.55
    r_base = 0.52

    ring_verts = []
    for rz in range(rings + 1):
        t = rz / rings
        z = z0 + t * height
        # Subtle classical entasis taper
        taper = 1.0 - 0.12 * t + 0.025 * math.sin(t * math.pi)
        row = []
        for a_i in range(total_ang):
            ang = (a_i / total_ang) * math.tau
            flute_phase = (a_i % seg_per_flute) / seg_per_flute
            flute_dip = -0.048 * math.sin(flute_phase * math.pi) if 0.08 < t < 0.92 else 0.0
            r = (r_base + flute_dip) * taper
            row.append(bm.verts.new((x_pos + r * math.cos(ang), 0.55 + r * math.sin(ang), z)))
        ring_verts.append(row)

    for rz in range(rings):
        for a_i in range(total_ang):
            na = (a_i + 1) % total_ang
            bm.faces.new((
                ring_verts[rz][a_i],
                ring_verts[rz][na],
                ring_verts[rz + 1][na],
                ring_verts[rz + 1][a_i],
            ))
    me = bpy.data.meshes.new(f"Column_{'R' if x_sign > 0 else 'L'}")
    bm.to_mesh(me)
    bm.free()
    col_obj = bpy.data.objects.new(me.name, me)
    col.objects.link(col_obj)
    col_obj.data.materials.append(mat_basalt)
    set_smooth(col_obj)

    # 3. Chased brass decorative collar bands around the column
    for z_band, rad in [(0.75, 0.58), (2.45, 0.54), (4.65, 0.51), (6.55, 0.58)]:
        bpy.ops.mesh.primitive_torus_add(
            major_radius=rad,
            minor_radius=0.055,
            major_segments=48,
            minor_segments=16,
            location=(x_pos, 0.55, z_band),
        )
        band = link_to_col(bpy.context.active_object, col)
        band.data.materials.append(mat_brass)
        set_smooth(band)

    # 4. Foreground Forged Brass & Obsidian Dragon-Claw Brazier Altar (framing lower-left & lower-right!)
    bx = x_sign * 2.95
    by = -1.35
    bz = 0.0

    # Tripod splayed obsidian legs
    for i in range(3):
        ang = i * (math.tau / 3.0) + (0.35 if x_sign > 0 else -0.35)
        bpy.ops.mesh.primitive_cone_add(
            vertices=12,
            radius1=0.08,
            radius2=0.045,
            depth=1.18,
            location=(bx + 0.28 * math.cos(ang), by + 0.28 * math.sin(ang), bz + 0.52),
            rotation=(0.24 * math.sin(ang), -0.24 * math.cos(ang), 0.0),
        )
        leg = link_to_col(bpy.context.active_object, col)
        leg.data.materials.append(mat_obsidian)
        add_bevel_and_subsurf(leg, 0.01, 2, 1)

    # Hammered brass cauldron bowl
    bpy.ops.mesh.primitive_uv_sphere_add(segments=48, ring_count=24, radius=0.52, location=(bx, by, bz + 1.18))
    bowl = link_to_col(bpy.context.active_object, col)
    bowl.scale = (1.0, 1.0, 0.58)
    bpy.ops.object.transform_apply(scale=True)
    # Trim top half cleanly via bmesh
    bm = bmesh.new()
    bm.from_mesh(bowl.data)
    to_del = [v for v in bm.verts if v.co.z > 0.06]
    bmesh.ops.delete(bm, geom=to_del, context="VERTS")
    bm.to_mesh(bowl.data)
    bm.free()
    sol = bowl.modifiers.new("Solidify", "SOLIDIFY")
    sol.thickness = 0.055
    bowl.data.materials.append(mat_brass)
    add_bevel_and_subsurf(bowl, 0.012, 2, 1)

    # Chased rim ring + 8 upward dragon-scale collar prongs
    bpy.ops.mesh.primitive_torus_add(
        major_radius=0.53,
        minor_radius=0.045,
        major_segments=48,
        minor_segments=16,
        location=(bx, by, bz + 1.24),
    )
    rim = link_to_col(bpy.context.active_object, col)
    rim.data.materials.append(mat_brass)
    set_smooth(rim)

    for k in range(8):
        ang = (k / 8.0) * math.tau
        bpy.ops.mesh.primitive_cone_add(
            vertices=6,
            radius1=0.075,
            radius2=0.008,
            depth=0.34,
            location=(bx + 0.52 * math.cos(ang), by + 0.52 * math.sin(ang), bz + 1.38),
            rotation=(-0.22 * math.sin(ang), 0.22 * math.cos(ang), ang),
        )
        prong = link_to_col(bpy.context.active_object, col)
        prong.data.materials.append(mat_obsidian if k % 2 == 0 else mat_brass)
        add_bevel_and_subsurf(prong, 0.008, 2, 1)

    # Glowing molten ember coal mound inside the brazier
    bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=3, radius=0.40, location=(bx, by, bz + 1.18))
    coals = link_to_col(bpy.context.active_object, col)
    coals.scale = (1.0, 1.0, 0.44)
    disp = coals.modifiers.new("CoalDisplace", "DISPLACE")
    tex = bpy.data.textures.new("CoalTex", "CLOUDS")
    tex.noise_scale = 0.22
    disp.texture = tex
    disp.strength = 0.14
    coals.data.materials.append(mat_ember)
    set_smooth(coals)

    # TRUE 3D VOLUMETRIC FIRE PLUME (tall billowing teardrop shaded with Principled Volume blackbody!)
    bpy.ops.mesh.primitive_uv_sphere_add(segments=32, ring_count=20, radius=1.0, location=(bx, by, bz + 2.15))
    fvol = link_to_col(bpy.context.active_object, col)
    fvol.name = f"VolFire_{'R' if x_sign > 0 else 'L'}"
    fvol.scale = (0.64, 0.64, 1.25)
    fvol.data.materials.append(mat_fire)
    set_smooth(fvol)

    # Motivated real flickering fire Point Light right inside the brazier flame
    ld = bpy.data.lights.new(f"FireLight_{'R' if x_sign > 0 else 'L'}", type="POINT")
    ld.energy = 320.0
    ld.color = (1.0, 0.42, 0.10)
    ld.shadow_soft_size = 0.42
    lobj = bpy.data.objects.new(ld.name, ld)
    lobj.location = (bx, by, bz + 2.05)
    col.objects.link(lobj)
    return lobj


def build_celestial_hearth_crown(col, mat_brass, mat_obsidian, mat_ember):
    """Build an articulated multi-ring chased-brass celestial armillary + floating obsidian-ember core above the profile card."""
    cx, cy, cz = 0.0, 0.9, 4.45
    rings = []

    # 3 nested rotating gimbal rings with sculpted degree studs
    specs = [
        ("CrownRing_Outer", 1.28, 0.052, (0.35, 0.12, 0.0), mat_brass),
        ("CrownRing_Mid", 0.98, 0.044, (-0.42, 0.55, 0.2), mat_obsidian),
        ("CrownRing_Inner", 0.72, 0.036, (0.65, -0.35, 0.4), mat_brass),
    ]
    for name, maj, minr, rot, mat in specs:
        bpy.ops.mesh.primitive_torus_add(
            major_radius=maj,
            minor_radius=minr,
            major_segments=72,
            minor_segments=20,
            location=(cx, cy, cz),
            rotation=rot,
        )
        r_obj = link_to_col(bpy.context.active_object, col)
        r_obj.name = name
        r_obj.data.materials.append(mat)
        set_smooth(r_obj)
        rings.append(r_obj)

        # Add 12 riveted brass nodes around the outer ring
        if name == "CrownRing_Outer":
            for i in range(12):
                ang = (i / 12.0) * math.tau
                bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=2, radius=0.072, location=(maj * math.cos(ang), maj * math.sin(ang), 0.0))
                stud = link_to_col(bpy.context.active_object, col)
                stud.parent = r_obj
                stud.data.materials.append(mat_ember if i % 3 == 0 else mat_brass)
                set_smooth(stud)

    # Sculpted molten obsidian hearthstone crystal suspended in the center
    bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=4, radius=0.38, location=(cx, cy, cz))
    core = link_to_col(bpy.context.active_object, col)
    core.name = "HearthCore_Crystal"
    core.scale = (0.85, 0.85, 1.25)
    disp = core.modifiers.new("CrystalDisplace", "DISPLACE")
    tex = bpy.data.textures.new("CoreTex", "VORONOI")
    tex.noise_scale = 0.32
    disp.texture = tex
    disp.strength = 0.08
    core.data.materials.append(mat_ember)
    set_smooth(core)

    # Motivated crown core light casting dramatic downward glow across the gothic arches
    ld = bpy.data.lights.new("CrownCore_Light", type="POINT")
    ld.energy = 380.0
    ld.color = (1.0, 0.56, 0.22)
    ld.shadow_soft_size = 0.45
    lobj = bpy.data.objects.new(ld.name, ld)
    lobj.location = (cx, cy - 0.2, cz)
    col.objects.link(lobj)

    return rings, core, lobj


def build_gothic_vault_backdrop(col, mat_basalt, mat_brass, mat_obsidian):
    """Deep architectural dark-basalt sanctuary chamber behind the profile card."""
    # Deep rear sculpted stone wall with pointed gothic arch recess
    bpy.ops.mesh.primitive_plane_add(size=18.0, location=(0.0, 5.2, 3.6), rotation=(math.pi * 0.5, 0.0, 0.0))
    wall = link_to_col(bpy.context.active_object, col)
    wall.name = "Sanctum_RearWall"
    wall.data.materials.append(mat_basalt)

    # Floor slab catching warm brazier bounce reflections
    bpy.ops.mesh.primitive_plane_add(size=18.0, location=(0.0, 1.0, 0.0))
    floor = link_to_col(bpy.context.active_object, col)
    floor.name = "Sanctum_Floor"
    floor.data.materials.append(mat_obsidian)

    # Vaulted pointed stone ribs spanning the upper frame (dramatic silhouette against moonlight rim)
    for y_off, r_arch, thick in [(1.2, 4.15, 0.22), (3.1, 4.55, 0.28)]:
        bpy.ops.mesh.primitive_torus_add(
            major_radius=r_arch,
            minor_radius=thick,
            major_segments=64,
            minor_segments=12,
            location=(0.0, y_off, 2.35),
            rotation=(math.pi * 0.5, 0.0, 0.0),
        )
        arch = link_to_col(bpy.context.active_object, col)
        arch.data.materials.append(mat_basalt)
        set_smooth(arch)

        # Inlaid thin chased-brass rib accent inside the arch
        bpy.ops.mesh.primitive_torus_add(
            major_radius=r_arch - thick * 0.92,
            minor_radius=0.042,
            major_segments=64,
            minor_segments=12,
            location=(0.0, y_off - 0.06, 2.35),
            rotation=(math.pi * 0.5, 0.0, 0.0),
        )
        trim = link_to_col(bpy.context.active_object, col)
        trim.data.materials.append(mat_brass)
        set_smooth(trim)


def build_drifting_embers(col, mat_spark, count=42):
    """3D embers that drift seamlessly upward in a periodic loop (with foreground bokeh depth!)."""
    rng = random.Random(20261231)
    embers = []
    for i in range(count):
        side = -1.0 if i % 2 == 0 else 1.0
        # Concentrate embers rising around both braziers & drifting softly across upper arch
        x0 = side * rng.uniform(1.6, 4.1) if i < 32 else rng.uniform(-2.6, 2.6)
        y0 = rng.uniform(-3.2, 1.4)
        z0 = rng.uniform(1.2, 5.2)
        rad = rng.uniform(0.010, 0.024)
        phase = rng.uniform(0.0, math.tau)
        speed_z = rng.uniform(0.85, 1.85)
        sway = rng.uniform(0.12, 0.36)

        bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=2, radius=rad, location=(x0, y0, z0))
        em = link_to_col(bpy.context.active_object, col)
        em.data.materials.append(mat_spark)
        set_smooth(em)
        embers.append((em, x0, y0, z0, phase, speed_z, sway))
    return embers


def animate_backdrop_scene(scene, total_frames, fire_mp, fire_noise, fire_lights, rings, core, crown_light, embers):
    scene.frame_start = 1
    scene.frame_end = total_frames

    for f in range(1, total_frames + 1):
        t = (f - 1) / float(total_frames)
        ang = t * math.tau

        # Seamless periodic 4D volumetric flame turbulence (exact loop at frame 1 == frame N+1)
        fire_mp.inputs["Location"].default_value = (0.18 * math.cos(ang), 0.18 * math.sin(ang), -1.8 * math.sin(ang * 0.5))
        fire_mp.inputs["Location"].keyframe_insert(data_path="default_value", frame=f)

        # Smooth circular loop in W + Z offset via trig for seamless fire flickering
        fire_noise.inputs["W"].default_value = 0.65 * math.sin(ang) + 0.35 * math.cos(2.0 * ang)
        fire_noise.inputs["W"].keyframe_insert(data_path="default_value", frame=f)

        # Live organic firelight flicker
        for idx, fl in enumerate(fire_lights):
            ph = idx * 1.9
            fl.data.energy = 265.0 + 48.0 * math.sin(ang * 2.0 + ph) + 22.0 * math.cos(ang * 3.0 - ph)
            fl.data.keyframe_insert(data_path="energy", frame=f)

        # Smooth counter-rotating celestial armillary rings (exact full rotations / harmonic loop)
        rings[0].rotation_euler = Euler((0.35, 0.12 + 0.14 * math.sin(ang), ang), "XYZ")
        rings[1].rotation_euler = Euler((-0.42 + 0.18 * math.cos(ang), 0.55, -ang), "XYZ")
        rings[2].rotation_euler = Euler((0.65, -0.35 + 0.22 * math.sin(ang), ang * 2.0), "XYZ")
        for r in rings:
            r.keyframe_insert(data_path="rotation_euler", frame=f)

        # Floating breathing hearth core + warm pulse
        core.location.z = 4.45 + 0.08 * math.sin(ang)
        core.rotation_euler = Euler((0.25 * math.sin(ang), 0.25 * math.cos(ang), ang), "XYZ")
        core.keyframe_insert(data_path="location", frame=f)
        core.keyframe_insert(data_path="rotation_euler", frame=f)

        crown_light.data.energy = 380.0 + 65.0 * math.sin(ang)
        crown_light.data.keyframe_insert(data_path="energy", frame=f)

        # Periodic wrapping rising embers (scale smoothly to 0 at wrap boundaries for invisible loop!)
        for em, x0, y0, z0, phase, speed_z, sway in embers:
            u = (t + phase / math.tau) % 1.0
            z = 1.15 + u * 4.4
            x = x0 + sway * math.sin(u * math.tau + phase)
            y = y0 + sway * 0.5 * math.cos(u * math.tau + phase)
            em.location = (x, y, z)
            # Smooth fade in/out via scale at bottom/top of cycle
            s = math.sin(u * math.pi) ** 0.65
            em.scale = (s, s, s)
            em.keyframe_insert(data_path="location", frame=f)
            em.keyframe_insert(data_path="scale", frame=f)


def build_alpha_avatar_frame(scene, total_frames):
    """Build a sculpted Cycles OptiX AgX Forged Obsidian & Chased-Brass Dragon-Crest Avatar Frame (512x512 RGBA)."""
    # Clear backdrop objects if any, keep master materials & rig
    col = bpy.data.collections.new("HW_Proto_Frame")
    scene.collection.children.link(col)

    mat_brass = bpy.data.materials["HW_PBR_AgedBrass_Chased"]
    mat_obsidian = bpy.data.materials["HW_PBR_ObsidianScale"]
    mat_ember = bpy.data.materials["HW_PBR_EmberCore_SSS"]
    mat_spark = make_ember_particle_material()

    # Use AvatarFrame camera + transparent film (zero background!)
    cam = bpy.data.objects["Cam_AvatarFrame_1x1"]
    scene.camera = cam
    cam.location = (0.0, -5.2, 0.0)
    cam.rotation_euler = (math.pi * 0.5, 0.0, 0.0)
    cam.data.lens = 85.0

    # Hide atmosphere volume cube so film_transparent stays 100% pure alpha!
    if "HW_Atmosphere_Volume" in bpy.data.objects:
        bpy.data.objects["HW_Atmosphere_Volume"].hide_render = True

    scene.render.film_transparent = True
    scene.render.resolution_x = 512
    scene.render.resolution_y = 512

    # Concentric sculpted bezel (inner avatar core leaves exact circular opening r=0.58m!)
    bpy.ops.mesh.primitive_torus_add(
        major_radius=0.66, minor_radius=0.048, major_segments=96, minor_segments=24,
        location=(0, 0, 0), rotation=(math.pi * 0.5, 0, 0),
    )
    inner_bezel = link_to_col(bpy.context.active_object, col)
    inner_bezel.data.materials.append(mat_brass)
    set_smooth(inner_bezel)

    # Outer forged obsidian armored ring
    bpy.ops.mesh.primitive_torus_add(
        major_radius=0.77, minor_radius=0.068, major_segments=96, minor_segments=24,
        location=(0, 0.03, 0), rotation=(math.pi * 0.5, 0, 0),
    )
    outer_ring = link_to_col(bpy.context.active_object, col)
    outer_ring.data.materials.append(mat_obsidian)
    set_smooth(outer_ring)

    # Tune rich molten ruby-amber cabochon emission so gems glow crimson-gold instead of blowing out white
    for n in mat_ember.node_tree.nodes:
        if n.type == "BSDF_PRINCIPLED":
            n.inputs["Emission Strength"].default_value = 3.2
            n.inputs["Base Color"].default_value = (0.35, 0.03, 0.01, 1.0)
            n.inputs["Roughness"].default_value = 0.14

    # Delicate 72-bead milgrain antique-gold inner filigree around the avatar edge
    for i in range(72):
        ang = (i / 72.0) * math.tau
        bpy.ops.mesh.primitive_ico_sphere_add(
            subdivisions=2, radius=0.022,
            location=(0.615 * math.cos(ang), -0.045, 0.615 * math.sin(ang)),
        )
        bead = link_to_col(bpy.context.active_object, col)
        bead.data.materials.append(mat_brass)
        set_smooth(bead)

    # 36 sculpted tapered dragon-crest blades with alternating chased brass & obsidian armor plates
    for i in range(36):
        ang = (i / 36.0) * math.tau
        rad = 0.81
        x = rad * math.cos(ang)
        z = rad * math.sin(ang)
        is_major = (i % 3 == 0)
        bpy.ops.mesh.primitive_cone_add(
            vertices=6,
            radius1=0.068 if is_major else 0.052,
            radius2=0.004,
            depth=0.26 if is_major else 0.17,
            location=(x, 0.02 + (0.012 if is_major else -0.01), z),
            rotation=(0.0, -(ang - math.pi * 0.5) + (0.14 if not is_major else 0.0), 0.0),
        )
        scale = link_to_col(bpy.context.active_object, col)
        scale.scale = (1.0, 0.38, 1.0)
        scale.data.materials.append(mat_brass if is_major else mat_obsidian)
        add_bevel_and_subsurf(scale, 0.008, 2, 1)

    # 8 glowing molten ember cabochons recessed around the cardinal & diagonal points
    gems = []
    for i in range(8):
        ang = (i / 8.0) * math.tau
        rad = 0.72
        bpy.ops.mesh.primitive_ico_sphere_add(
            subdivisions=3, radius=0.048 if i % 2 == 0 else 0.034,
            location=(rad * math.cos(ang), -0.055, rad * math.sin(ang)),
        )
        gem = link_to_col(bpy.context.active_object, col)
        gem.scale = (1.0, 0.55, 1.0)
        gem.data.materials.append(mat_ember)
        set_smooth(gem)
        gems.append(gem)

    # Sweeping golden hearth-sheen orbit light (makes the chased metal gleam dynamically around the ring!)
    ld = bpy.data.lights.new("FrameSheen_Light", type="POINT")
    ld.energy = 140.0
    ld.color = (1.0, 0.68, 0.30)
    ld.shadow_soft_size = 0.35
    sheen_light = bpy.data.objects.new(ld.name, ld)
    sheen_light.location = (1.1, -1.2, 0.6)
    col.objects.link(sheen_light)

    # Subtle rising 3D alpha embers floating around outer ring (strictly outside inner avatar circle!)
    rng = random.Random(777)
    embers = []
    for i in range(14):
        ang = rng.uniform(0.0, math.tau)
        r0 = rng.uniform(0.84, 1.02)
        phase = rng.uniform(0.0, 1.0)
        bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=1, radius=rng.uniform(0.012, 0.024), location=(r0 * math.cos(ang), -0.15, r0 * math.sin(ang)))
        em = link_to_col(bpy.context.active_object, col)
        em.data.materials.append(mat_spark)
        embers.append((em, ang, r0, phase))

    scene.frame_start = 1
    scene.frame_end = total_frames
    for f in range(1, total_frames + 1):
        t = (f - 1) / float(total_frames)
        a = t * math.tau
        sheen_light.location = (1.25 * math.cos(a), -1.15, 1.25 * math.sin(a))
        sheen_light.keyframe_insert(data_path="location", frame=f)

        for idx, g in enumerate(gems):
            s = 1.0 + 0.14 * math.sin(a * 2.0 + idx * 0.78)
            g.scale = (s, 0.55 * s, s)
            g.keyframe_insert(data_path="scale", frame=f)

        for em, a0, r0, ph in embers:
            u = (t + ph) % 1.0
            r = r0 + 0.14 * u
            em.location = (r * math.cos(a0 + 0.25 * u), -0.15, r * math.sin(a0 + 0.25 * u) + 0.18 * u)
            sc = math.sin(u * math.pi) ** 0.7
            em.scale = (sc, sc, sc)
            em.keyframe_insert(data_path="location", frame=f)
            em.keyframe_insert(data_path="scale", frame=f)


def enable_optix_gpu(scene):
    """Explicitly activate RTX OptiX GPU on every headless Blender invocation (userprefs are not stored in .blend)."""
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
    print("[Studio3D] Active Cycles devices:", used or ["CPU fallback"])


def main():
    args = parse_args()
    os.makedirs(args.out_dir, exist_ok=True)
    scene = bpy.context.scene
    enable_optix_gpu(scene)

    scene.cycles.samples = args.samples
    scene.cycles.adaptive_threshold = 0.03
    # Single-scatter volumetrics: crisp cinema light shafts + 6x faster RTX OptiX render!
    scene.cycles.volume_bounces = 0
    scene.cycles.volume_step_rate = 1.5
    scene.cycles.volume_max_steps = 128

    if args.mode in ("lookdev-backdrop", "backdrop"):
        col = bpy.data.collections.new("HW_Proto_Backdrop")
        scene.collection.children.link(col)

        mat_brass = bpy.data.materials["HW_PBR_AgedBrass_Chased"]
        mat_obsidian = bpy.data.materials["HW_PBR_ObsidianScale"]
        mat_basalt = bpy.data.materials["HW_PBR_CarvedBasalt"]
        mat_ember = bpy.data.materials["HW_PBR_EmberCore_SSS"]
        for n in mat_ember.node_tree.nodes:
            if n.type == "BSDF_PRINCIPLED":
                n.inputs["Emission Strength"].default_value = 5.5
        mat_fire, fire_mp, fire_noise = make_animated_volumetric_fire_material()
        mat_spark = make_ember_particle_material()

        # Deepen world & studio fill so braziers + cool moonlight rim carve dramatic high-contrast chiaroscuro!
        if scene.world and scene.world.use_nodes:
            for n in scene.world.node_tree.nodes:
                if n.type == "BACKGROUND":
                    n.inputs["Strength"].default_value = 0.14
        if "Key_WarmEmber" in bpy.data.objects:
            bpy.data.objects["Key_WarmEmber"].data.energy = 140.0
        if "Fill_HearthBounce" in bpy.data.objects:
            bpy.data.objects["Fill_HearthBounce"].data.energy = 28.0
        if "Rim_CoolMoon" in bpy.data.objects:
            bpy.data.objects["Rim_CoolMoon"].data.energy = 950.0
            bpy.data.objects["Rim_CoolMoon"].data.color = (0.32, 0.58, 1.0)
            bpy.data.objects["Rim_CoolMoon"].location = (5.5, 4.5, 6.2)

        build_gothic_vault_backdrop(col, mat_basalt, mat_brass, mat_obsidian)
        fl_l = build_fluted_pillar_and_brazier(col, -1.0, mat_basalt, mat_brass, mat_obsidian, mat_ember, mat_fire)
        fl_r = build_fluted_pillar_and_brazier(col, 1.0, mat_basalt, mat_brass, mat_obsidian, mat_ember, mat_fire)
        rings, core, crown_light = build_celestial_hearth_crown(col, mat_brass, mat_obsidian, mat_ember)
        embers = build_drifting_embers(col, mat_spark, count=42)

        # Pull back to 35mm cinema lens so BOTH blazing braziers + gothic arches + full spinning crown frame cleanly!
        cam = bpy.data.objects["Cam_Backdrop_16x9"]
        scene.camera = cam
        cam.location = (0.0, -10.8, 3.05)
        cam.rotation_euler = (math.radians(88.0), 0.0, 0.0)
        cam.data.lens = 35.0
        cam.data.dof.use_dof = True
        cam.data.dof.focus_distance = 10.2
        cam.data.dof.aperture_fstop = 3.2

        # Fine volumetric mist (crisp god rays without washing out dark shadows!)
        if "HW_Atmosphere_Mist" in bpy.data.materials:
            for n in bpy.data.materials["HW_Atmosphere_Mist"].node_tree.nodes:
                if n.type == "VOLUME_SCATTER":
                    n.inputs["Density"].default_value = 0.0042
                    n.inputs["Anisotropy"].default_value = 0.72

        animate_backdrop_scene(scene, args.frames, fire_mp, fire_noise, [fl_l, fl_r], rings, core, crown_light, embers)

        if args.mode == "lookdev-backdrop":
            scene.render.resolution_x = 1280
            scene.render.resolution_y = 720
            scene.frame_set(12)
            out_png = os.path.join(args.out_dir, "lookdev_backdrop.png")
            scene.render.filepath = out_png
            bpy.ops.render.render(write_still=True)
            print(f"[Studio3D] Look-dev backdrop saved: {out_png}")
        else:
            scene.render.resolution_x = 1920
            scene.render.resolution_y = 1080
            seq_dir = os.path.join(args.out_dir, "backdrop_seq")
            os.makedirs(seq_dir, exist_ok=True)
            scene.render.filepath = os.path.join(seq_dir, "frame_")
            bpy.ops.render.render(animation=True)
            print(f"[Studio3D] Backdrop sequence complete in {seq_dir}")

    else:
        build_alpha_avatar_frame(scene, args.frames)
        if args.mode == "lookdev-frame":
            scene.frame_set(12)
            out_png = os.path.join(args.out_dir, "lookdev_frame.png")
            scene.render.filepath = out_png
            bpy.ops.render.render(write_still=True)
            print(f"[Studio3D] Look-dev frame saved: {out_png}")
        else:
            seq_dir = os.path.join(args.out_dir, "frame_seq")
            os.makedirs(seq_dir, exist_ok=True)
            scene.render.filepath = os.path.join(seq_dir, "frame_")
            bpy.ops.render.render(animation=True)
            print(f"[Studio3D] Alpha frame sequence complete in {seq_dir}")


if __name__ == "__main__":
    main()
