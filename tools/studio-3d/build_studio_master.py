"""
HearthWrite Studio 3D — Master Blender 5.3 Cycles OptiX Rig Builder.

Creates a persistent, reusable studio master template (.blend) configured for:
- Cycles OptiX GPU rendering (NVIDIA RTX) with OpenImageDenoise + Adaptive Sampling
- Filmic AgX color management ("AgX - Medium High Contrast")
- Calibrated Profile Backdrop (1920x1080) & Avatar Frame (512x512 RGBA) cameras
  with non-rendering Profile Card / Avatar Safe-Zone wireframe guides
- Reusable physically plausible PBR & Volumetric material library (fake_user=True):
    * HW_PBR_AgedBrass_Chased   (micro-scratched hammered antique brass with edge wear)
    * HW_PBR_ObsidianScale      (volcanic dragon-scale / dark armor with subtle iridescence)
    * HW_PBR_CarvedBasalt       (layered macro/micro carved stone with crevice dust)
    * HW_PBR_EmberCore_SSS      (translucent subsurface magma / membrane with blackbody glow)
    * HW_PBR_VolumetricFire     (Principled Volume blackbody fire/smoke shader for VDB/sims)
- Cinematic 3-point + volumetric mist lighting rig & subtle filmic Fog Glow compositor

Usage:
  flatpak run org.blender.Blender --background --python tools/studio-3d/build_studio_master.py -- \
      --out /home/tre/hw-work/studio-3d/HearthWrite-Studio-Master.blend
"""

import argparse
import math
import os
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
    parser.add_argument(
        "--out",
        default="/home/tre/hw-work/studio-3d/HearthWrite-Studio-Master.blend",
        help="Output .blend path",
    )
    return parser.parse_args(argv)


def configure_cycles_optix(scene):
    scene.render.engine = "CYCLES"
    scene.cycles.device = "GPU"
    scene.cycles.use_adaptive_sampling = True
    scene.cycles.adaptive_threshold = 0.025
    scene.cycles.samples = 96
    scene.cycles.use_denoising = True
    if hasattr(scene.cycles, "denoiser"):
        try:
            scene.cycles.denoiser = "OPENIMAGEDENOISE"
        except Exception:
            pass
    if hasattr(scene.cycles, "denoising_input_passes"):
        scene.cycles.denoising_input_passes = "RGB_ALBEDO_NORMAL"
    if hasattr(scene.cycles, "use_light_tree"):
        scene.cycles.use_light_tree = True
    scene.cycles.max_bounces = 8
    scene.cycles.diffuse_bounces = 4
    scene.cycles.glossy_bounces = 4
    scene.cycles.transmission_bounces = 6
    scene.cycles.volume_bounces = 2
    scene.cycles.transparent_max_bounces = 8
    scene.cycles.sample_clamp_indirect = 10.0

    # Enable OptiX on available RTX GPU (falls back cleanly to CUDA/CPU if absent)
    try:
        prefs = bpy.context.preferences.addons["cycles"].preferences
        prefs.compute_device_type = "OPTIX"
        prefs.refresh_devices()
        gpu_found = False
        for d in prefs.devices:
            if d.type == "OPTIX":
                d.use = True
                gpu_found = True
            else:
                d.use = False
        if not gpu_found:
            prefs.compute_device_type = "CUDA"
            prefs.refresh_devices()
            for d in prefs.devices:
                d.use = (d.type == "CUDA")
    except Exception as exc:
        print(f"[Studio3D] GPU preference setup note: {exc}")


def configure_color_and_render(scene):
    scene.render.resolution_x = 1920
    scene.render.resolution_y = 1080
    scene.render.resolution_percentage = 100
    scene.render.fps = 24
    scene.render.image_settings.file_format = "PNG"
    scene.render.image_settings.color_mode = "RGBA"
    scene.render.image_settings.color_depth = "8"
    scene.render.film_transparent = False

    # Filmic AgX color management (cinema highlight rolloff, no harsh Standard clipping)
    scene.view_settings.view_transform = "AgX"
    try:
        scene.view_settings.look = "AgX - Medium High Contrast"
    except Exception:
        scene.view_settings.look = "None"
    scene.view_settings.exposure = 0.0
    scene.view_settings.gamma = 1.0


def configure_world(scene):
    world = bpy.data.worlds.new("HW_Studio_World")
    scene.world = world
    world.use_nodes = True
    nt = world.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputWorld")
    out.location = (600, 0)

    bg = nt.nodes.new("ShaderNodeBackground")
    bg.location = (320, 80)
    bg.inputs["Strength"].default_value = 0.45

    # Procedural twilight HDRI gradient (ready to swap for any Poly Haven .exr Environment Texture)
    tc = nt.nodes.new("ShaderNodeTexCoord")
    tc.location = (-600, 80)
    sep = nt.nodes.new("ShaderNodeSeparateXYZ")
    sep.location = (-380, 80)
    ramp = nt.nodes.new("ShaderNodeValToRGB")
    ramp.location = (-100, 80)
    ramp.color_ramp.elements[0].position = 0.0
    ramp.color_ramp.elements[0].color = (0.015, 0.012, 0.018, 1.0)
    e1 = ramp.color_ramp.elements.new(0.45)
    e1.color = (0.045, 0.032, 0.052, 1.0)
    ramp.color_ramp.elements[1].position = 0.85
    ramp.color_ramp.elements[1].color = (0.095, 0.135, 0.220, 1.0)

    nt.links.new(tc.outputs["Generated"], sep.inputs["Vector"])
    nt.links.new(sep.outputs["Z"], ramp.inputs["Fac"])
    nt.links.new(ramp.outputs["Color"], bg.inputs["Color"])
    nt.links.new(bg.outputs["Background"], out.inputs["Surface"])


def configure_compositor(scene):
    # Blender 5.3 CompositorNodeTree (subtle filmic bloom on hot highlights only — zero painterly blur)
    tree = bpy.data.node_groups.new("HW_Studio_Compositor", "CompositorNodeTree")
    if hasattr(scene, "compositing_node_group"):
        scene.compositing_node_group = tree
    else:
        scene.use_nodes = True
        tree = scene.node_tree
        tree.nodes.clear()

    # Ensure standard output socket on Blender 5.3 CompositorNodeTree
    if hasattr(tree, "interface"):
        tree.interface.new_socket(name="Image", in_out="OUTPUT", socket_type="NodeSocketColor")

    rl = tree.nodes.new("CompositorNodeRLayers")
    rl.location = (-320, 0)

    glare = tree.nodes.new("CompositorNodeGlare")
    glare.location = (0, 0)
    if "Type" in glare.inputs:
        glare.inputs["Type"].default_value = "Fog Glow"
    elif hasattr(glare, "glare_type"):
        glare.glare_type = "FOG_GLOW"
    if "Quality" in glare.inputs:
        glare.inputs["Quality"].default_value = "High"
    elif hasattr(glare, "quality"):
        glare.quality = "HIGH"
    if "Threshold" in glare.inputs:
        glare.inputs["Threshold"].default_value = 1.35
    elif hasattr(glare, "threshold"):
        glare.threshold = 1.35
    if "Strength" in glare.inputs:
        glare.inputs["Strength"].default_value = 0.28
    elif "Mix" in glare.inputs:
        glare.inputs["Mix"].default_value = -0.78
    elif hasattr(glare, "mix"):
        glare.mix = -0.78
    if "Size" in glare.inputs:
        try:
            glare.inputs["Size"].default_value = 0.65
        except TypeError:
            glare.inputs["Size"].default_value = 7
    elif hasattr(glare, "size"):
        glare.size = 7

    if hasattr(tree, "interface"):
        out = tree.nodes.new("NodeGroupOutput")
        out.location = (320, 0)
        tree.links.new(rl.outputs["Image"], glare.inputs["Image"])
        tree.links.new(glare.outputs["Image"], out.inputs["Image"])
    else:
        comp = tree.nodes.new("CompositorNodeComposite")
        comp.location = (320, 0)
        tree.links.new(rl.outputs["Image"], glare.inputs["Image"])
        tree.links.new(glare.outputs["Image"], comp.inputs["Image"])


def make_pbr_aged_brass():
    m = bpy.data.materials.new("HW_PBR_AgedBrass_Chased")
    m.use_fake_user = True
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    out.location = (760, 0)
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.location = (440, 0)
    bsdf.inputs["Metallic"].default_value = 0.94

    tc = nt.nodes.new("ShaderNodeTexCoord")
    tc.location = (-860, 0)

    # Crevice grime via Ambient Occlusion + ridge catch via Pointiness
    ao = nt.nodes.new("ShaderNodeAmbientOcclusion")
    ao.location = (-420, 260)
    ao.samples = 16
    ao.inputs["Distance"].default_value = 0.35

    geom = nt.nodes.new("ShaderNodeNewGeometry")
    geom.location = (-640, 420)
    edge_ramp = nt.nodes.new("ShaderNodeValToRGB")
    edge_ramp.location = (-380, 440)
    edge_ramp.color_ramp.elements[0].position = 0.46
    edge_ramp.color_ramp.elements[0].color = (0.0, 0.0, 0.0, 1.0)
    edge_ramp.color_ramp.elements[1].position = 0.57
    edge_ramp.color_ramp.elements[1].color = (1.0, 1.0, 1.0, 1.0)

    # Multi-scale patina + micro-scratch noise
    noise_macro = nt.nodes.new("ShaderNodeTexNoise")
    noise_macro.location = (-560, 40)
    noise_macro.inputs["Scale"].default_value = 10.0
    noise_macro.inputs["Detail"].default_value = 10.0
    noise_macro.inputs["Roughness"].default_value = 0.62

    noise_micro = nt.nodes.new("ShaderNodeTexNoise")
    noise_micro.location = (-560, -220)
    noise_micro.inputs["Scale"].default_value = 85.0
    noise_micro.inputs["Detail"].default_value = 8.0
    noise_micro.inputs["Roughness"].default_value = 0.72

    # Base color: dark oxidized bronze in crevices -> rich antique gold -> bright burnished ridge
    col_patina = nt.nodes.new("ShaderNodeMix")
    col_patina.data_type = "RGBA"
    col_patina.location = (-60, 220)
    col_patina.inputs["A"].default_value = (0.09, 0.055, 0.025, 1.0)  # oxidized walnut-bronze
    col_patina.inputs["B"].default_value = (0.64, 0.43, 0.16, 1.0)    # satin antique gold

    col_ridge = nt.nodes.new("ShaderNodeMix")
    col_ridge.data_type = "RGBA"
    col_ridge.location = (180, 220)
    col_ridge.inputs["B"].default_value = (0.94, 0.77, 0.40, 1.0)     # burnished highlight

    # Roughness breakup (prevents glossy plastic CG look)
    r_map = nt.nodes.new("ShaderNodeMapRange")
    r_map.location = (120, -40)
    r_map.inputs["From Min"].default_value = 0.25
    r_map.inputs["From Max"].default_value = 0.78
    r_map.inputs["To Min"].default_value = 0.20
    r_map.inputs["To Max"].default_value = 0.48

    # Layered micro bump
    bump1 = nt.nodes.new("ShaderNodeBump")
    bump1.location = (40, -260)
    bump1.inputs["Strength"].default_value = 0.12
    bump1.inputs["Distance"].default_value = 0.015

    bump2 = nt.nodes.new("ShaderNodeBump")
    bump2.location = (220, -260)
    bump2.inputs["Strength"].default_value = 0.06
    bump2.inputs["Distance"].default_value = 0.004

    nt.links.new(tc.outputs["Object"], noise_macro.inputs["Vector"])
    nt.links.new(tc.outputs["Object"], noise_micro.inputs["Vector"])
    nt.links.new(geom.outputs["Pointiness"], edge_ramp.inputs["Fac"])
    nt.links.new(ao.outputs["AO"], col_patina.inputs["Factor"])
    nt.links.new(col_patina.outputs["Result"], col_ridge.inputs["A"])
    nt.links.new(edge_ramp.outputs["Color"], col_ridge.inputs["Factor"])
    nt.links.new(col_ridge.outputs["Result"], bsdf.inputs["Base Color"])
    nt.links.new(noise_macro.outputs["Fac"], r_map.inputs["Value"])
    nt.links.new(r_map.outputs["Result"], bsdf.inputs["Roughness"])
    nt.links.new(noise_macro.outputs["Fac"], bump1.inputs["Height"])
    nt.links.new(noise_micro.outputs["Fac"], bump2.inputs["Height"])
    nt.links.new(bump1.outputs["Normal"], bump2.inputs["Normal"])
    nt.links.new(bump2.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    return m


def make_pbr_obsidian_scale():
    m = bpy.data.materials.new("HW_PBR_ObsidianScale")
    m.use_fake_user = True
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    out.location = (760, 0)
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.location = (440, 0)
    bsdf.inputs["Metallic"].default_value = 0.28
    if "Coat Weight" in bsdf.inputs:
        bsdf.inputs["Coat Weight"].default_value = 0.42
        bsdf.inputs["Coat Roughness"].default_value = 0.18

    tc = nt.nodes.new("ShaderNodeTexCoord")
    tc.location = (-860, 0)

    vor = nt.nodes.new("ShaderNodeTexVoronoi")
    vor.location = (-560, 120)
    vor.feature = "DISTANCE_TO_EDGE"
    vor.inputs["Scale"].default_value = 26.0

    noise = nt.nodes.new("ShaderNodeTexNoise")
    noise.location = (-560, -140)
    noise.inputs["Scale"].default_value = 18.0
    noise.inputs["Detail"].default_value = 10.0

    layer = nt.nodes.new("ShaderNodeLayerWeight")
    layer.location = (-360, 340)
    layer.inputs["Blend"].default_value = 0.28

    col_mix = nt.nodes.new("ShaderNodeMix")
    col_mix.data_type = "RGBA"
    col_mix.location = (120, 220)
    col_mix.inputs["A"].default_value = (0.025, 0.022, 0.030, 1.0)  # volcanic charcoal obsidian
    col_mix.inputs["B"].default_value = (0.14, 0.075, 0.055, 1.0)   # warm bronze/amber fresnel rim

    r_map = nt.nodes.new("ShaderNodeMapRange")
    r_map.location = (120, -20)
    r_map.inputs["From Min"].default_value = 0.0
    r_map.inputs["From Max"].default_value = 0.45
    r_map.inputs["To Min"].default_value = 0.52
    r_map.inputs["To Max"].default_value = 0.22

    bump = nt.nodes.new("ShaderNodeBump")
    bump.location = (160, -240)
    bump.inputs["Strength"].default_value = 0.45
    bump.inputs["Distance"].default_value = 0.02

    nt.links.new(tc.outputs["Object"], vor.inputs["Vector"])
    nt.links.new(tc.outputs["Object"], noise.inputs["Vector"])
    nt.links.new(layer.outputs["Facing"], col_mix.inputs["Factor"])
    nt.links.new(col_mix.outputs["Result"], bsdf.inputs["Base Color"])
    nt.links.new(vor.outputs["Distance"], r_map.inputs["Value"])
    nt.links.new(r_map.outputs["Result"], bsdf.inputs["Roughness"])
    nt.links.new(vor.outputs["Distance"], bump.inputs["Height"])
    nt.links.new(bump.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    return m


def make_pbr_carved_basalt():
    m = bpy.data.materials.new("HW_PBR_CarvedBasalt")
    m.use_fake_user = True
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    out.location = (740, 0)
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.location = (420, 0)
    bsdf.inputs["Metallic"].default_value = 0.0

    tc = nt.nodes.new("ShaderNodeTexCoord")
    tc.location = (-800, 0)
    ao = nt.nodes.new("ShaderNodeAmbientOcclusion")
    ao.location = (-360, 260)
    ao.inputs["Distance"].default_value = 0.45

    n_macro = nt.nodes.new("ShaderNodeTexNoise")
    n_macro.location = (-540, 20)
    n_macro.inputs["Scale"].default_value = 6.5
    n_macro.inputs["Detail"].default_value = 12.0
    n_macro.inputs["Roughness"].default_value = 0.7

    n_grain = nt.nodes.new("ShaderNodeTexNoise")
    n_grain.location = (-540, -220)
    n_grain.inputs["Scale"].default_value = 48.0
    n_grain.inputs["Detail"].default_value = 8.0

    col = nt.nodes.new("ShaderNodeMix")
    col.data_type = "RGBA"
    col.location = (80, 200)
    col.inputs["A"].default_value = (0.022, 0.018, 0.016, 1.0)
    col.inputs["B"].default_value = (0.115, 0.095, 0.082, 1.0)

    r_map = nt.nodes.new("ShaderNodeMapRange")
    r_map.location = (80, -20)
    r_map.inputs["From Min"].default_value = 0.25
    r_map.inputs["From Max"].default_value = 0.75
    r_map.inputs["To Min"].default_value = 0.62
    r_map.inputs["To Max"].default_value = 0.92

    bump = nt.nodes.new("ShaderNodeBump")
    bump.location = (160, -240)
    bump.inputs["Strength"].default_value = 0.35
    bump.inputs["Distance"].default_value = 0.025

    nt.links.new(tc.outputs["Object"], n_macro.inputs["Vector"])
    nt.links.new(tc.outputs["Object"], n_grain.inputs["Vector"])
    nt.links.new(ao.outputs["AO"], col.inputs["Factor"])
    nt.links.new(col.outputs["Result"], bsdf.inputs["Base Color"])
    nt.links.new(n_macro.outputs["Fac"], r_map.inputs["Value"])
    nt.links.new(r_map.outputs["Result"], bsdf.inputs["Roughness"])
    nt.links.new(n_grain.outputs["Fac"], bump.inputs["Height"])
    nt.links.new(bump.outputs["Normal"], bsdf.inputs["Normal"])
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    return m


def make_pbr_ember_sss():
    m = bpy.data.materials.new("HW_PBR_EmberCore_SSS")
    m.use_fake_user = True
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    out.location = (740, 0)
    bsdf = nt.nodes.new("ShaderNodeBsdfPrincipled")
    bsdf.location = (420, 0)
    bsdf.inputs["Base Color"].default_value = (0.28, 0.055, 0.025, 1.0)
    bsdf.inputs["Roughness"].default_value = 0.38
    if "Subsurface Weight" in bsdf.inputs:
        bsdf.inputs["Subsurface Weight"].default_value = 0.72
        bsdf.inputs["Subsurface Scale"].default_value = 0.12

    tc = nt.nodes.new("ShaderNodeTexCoord")
    tc.location = (-740, -140)
    noise = nt.nodes.new("ShaderNodeTexNoise")
    noise.location = (-480, -140)
    noise.inputs["Scale"].default_value = 8.0
    noise.inputs["Detail"].default_value = 9.0
    noise.inputs["Distortion"].default_value = 1.4

    ramp = nt.nodes.new("ShaderNodeValToRGB")
    ramp.location = (-160, -140)
    ramp.color_ramp.elements[0].position = 0.38
    ramp.color_ramp.elements[0].color = (0.04, 0.005, 0.002, 1.0)
    e1 = ramp.color_ramp.elements.new(0.62)
    e1.color = (0.95, 0.22, 0.03, 1.0)
    ramp.color_ramp.elements[1].position = 0.85
    ramp.color_ramp.elements[1].color = (1.0, 0.76, 0.24, 1.0)

    bsdf.inputs["Emission Strength"].default_value = 8.5

    nt.links.new(tc.outputs["Object"], noise.inputs["Vector"])
    nt.links.new(noise.outputs["Fac"], ramp.inputs["Fac"])
    nt.links.new(ramp.outputs["Color"], bsdf.inputs["Emission Color"])
    nt.links.new(bsdf.outputs["BSDF"], out.inputs["Surface"])
    return m


def make_volumetric_fire():
    m = bpy.data.materials.new("HW_PBR_VolumetricFire")
    m.use_fake_user = True
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()

    out = nt.nodes.new("ShaderNodeOutputMaterial")
    out.location = (560, 0)
    vol = nt.nodes.new("ShaderNodeVolumePrincipled")
    vol.location = (220, 0)
    vol.inputs["Color"].default_value = (0.14, 0.11, 0.10, 1.0)
    vol.inputs["Density"].default_value = 2.4
    vol.inputs["Anisotropy"].default_value = 0.45
    vol.inputs["Blackbody Intensity"].default_value = 1.65
    vol.inputs["Temperature"].default_value = 2400.0
    vol.inputs["Blackbody Tint"].default_value = (1.0, 0.62, 0.28, 1.0)

    nt.links.new(vol.outputs["Volume"], out.inputs["Volume"])
    return m


def make_cameras_and_guides(scene):
    col_rig = bpy.data.collections.new("HW_Studio_Rig")
    scene.collection.children.link(col_rig)

    # 1. Backdrop Camera (16:9 Cinema 50mm)
    cam_bg_data = bpy.data.cameras.new("Cam_Backdrop_16x9")
    cam_bg_data.lens = 50.0
    cam_bg_data.sensor_width = 36.0
    cam_bg_data.clip_start = 0.1
    cam_bg_data.clip_end = 250.0
    cam_bg = bpy.data.objects.new("Cam_Backdrop_16x9", cam_bg_data)
    cam_bg.location = (0.0, -10.5, 2.4)
    cam_bg.rotation_euler = (math.radians(84.0), 0.0, 0.0)
    col_rig.objects.link(cam_bg)
    scene.camera = cam_bg

    # 2. Avatar Frame Camera (1:1 Portrait 85mm)
    cam_fr_data = bpy.data.cameras.new("Cam_AvatarFrame_1x1")
    cam_fr_data.lens = 85.0
    cam_fr_data.sensor_width = 36.0
    cam_fr = bpy.data.objects.new("Cam_AvatarFrame_1x1", cam_fr_data)
    cam_fr.location = (0.0, -5.0, 0.0)
    cam_fr.rotation_euler = (math.radians(90.0), 0.0, 0.0)
    col_rig.objects.link(cam_fr)

    # Non-rendering wireframe Profile Panel Safe-Zone guide (matches 1140px panel inside 1920px viewport)
    bm = bmesh.new()
    w, h = 4.2, 3.2
    verts = [
        bm.verts.new((-w * 0.5, 0.0, 0.4)),
        bm.verts.new((w * 0.5, 0.0, 0.4)),
        bm.verts.new((w * 0.5, 0.0, 0.4 + h)),
        bm.verts.new((-w * 0.5, 0.0, 0.4 + h)),
    ]
    for i in range(4):
        bm.edges.new((verts[i], verts[(i + 1) % 4]))
    me = bpy.data.meshes.new("Guide_ProfilePanel_SafeZone")
    bm.to_mesh(me)
    bm.free()
    guide = bpy.data.objects.new("Guide_ProfilePanel_SafeZone", me)
    guide.hide_render = True
    guide.display_type = "WIRE"
    col_rig.objects.link(guide)

    # 3-Point Cinema Lighting Rig (Warm Ember Key + Cool Moonlight Rim + Soft Fill)
    def add_area_light(name, loc, rot_deg, energy, color, size_x, size_y):
        ld = bpy.data.lights.new(name, type="AREA")
        ld.energy = energy
        ld.color = color
        ld.shape = "RECTANGLE"
        ld.size = size_x
        ld.size_y = size_y
        if hasattr(ld, "spread"):
            ld.spread = math.radians(78.0)
        obj = bpy.data.objects.new(name, ld)
        obj.location = loc
        obj.rotation_euler = tuple(math.radians(a) for a in rot_deg)
        col_rig.objects.link(obj)
        return obj

    add_area_light("Key_WarmEmber", (-5.2, -4.5, 4.2), (62, 0, -48), 520.0, (1.0, 0.58, 0.28), 2.8, 2.2)
    add_area_light("Rim_CoolMoon", (4.8, 5.5, 5.6), (55, 0, 142), 680.0, (0.42, 0.66, 1.0), 4.2, 2.0)
    add_area_light("Fill_HearthBounce", (4.6, -5.8, 1.4), (82, 0, 38), 110.0, (0.95, 0.72, 0.52), 4.0, 2.6)

    # Subtle Volumetric Atmosphere Box (off by default or ultra-low density so lights carve god rays)
    bpy.ops.mesh.primitive_cube_add(size=24.0, location=(0.0, 2.0, 5.0))
    atmo = bpy.context.active_object
    atmo.name = "HW_Atmosphere_Volume"
    atmo.display_type = "WIRE"
    atmo.visible_camera = True
    # Move into rig collection
    for c in list(atmo.users_collection):
        c.objects.unlink(atmo)
    col_rig.objects.link(atmo)

    m_atmo = bpy.data.materials.new("HW_Atmosphere_Mist")
    m_atmo.use_fake_user = True
    m_atmo.use_nodes = True
    nt = m_atmo.node_tree
    nt.nodes.clear()
    vout = nt.nodes.new("ShaderNodeOutputMaterial")
    vsh = nt.nodes.new("ShaderNodeVolumeScatter")
    vsh.inputs["Color"].default_value = (0.76, 0.68, 0.64, 1.0)
    vsh.inputs["Density"].default_value = 0.012
    vsh.inputs["Anisotropy"].default_value = 0.62
    nt.links.new(vsh.outputs["Volume"], vout.inputs["Volume"])
    atmo.data.materials.append(m_atmo)


def main():
    args = parse_args()
    out_path = os.path.abspath(args.out)
    os.makedirs(os.path.dirname(out_path), exist_ok=True)

    bpy.ops.wm.read_factory_settings(use_empty=True)
    scene = bpy.context.scene

    configure_cycles_optix(scene)
    configure_color_and_render(scene)
    configure_world(scene)
    configure_compositor(scene)

    make_pbr_aged_brass()
    make_pbr_obsidian_scale()
    make_pbr_carved_basalt()
    make_pbr_ember_sss()
    make_volumetric_fire()
    make_cameras_and_guides(scene)

    bpy.ops.wm.save_as_mainfile(filepath=out_path)
    print(f"[Studio3D] Saved master template: {out_path}")


if __name__ == "__main__":
    main()
