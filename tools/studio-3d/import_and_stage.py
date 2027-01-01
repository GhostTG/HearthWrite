"""
HearthWrite Studio 3D — External High-Poly Asset Importer & 4-Pass Look-Dev Helper.

Imports sculpted / Image-to-3D (.glb / .gltf / .fbx / .obj) or volumetric (.vdb)
assets from Rodin, Tripo3D, Meshy, Hunyuan3D, Poly Haven, or Sketchfab directly
into HearthWrite-Studio-Master.blend, normalizes scale/pivot, optionally loads an
HDRI environment (.exr/.hdr), and renders a fast clay + look-dev inspection pass
so every Epic/Legendary cosmetic is visually verified before full animation render.

Usage:
  flatpak run org.blender.Blender --background /home/tre/hw-work/studio-3d/HearthWrite-Studio-Master.blend \
      --python tools/studio-3d/import_and_stage.py -- \
      --asset /path/to/dragon.glb \
      --hdri /path/to/night_sky.exr \
      --target-height 3.2 \
      --out-blend /home/tre/hw-work/studio-3d/scenes/dragon_staged.blend \
      --preview-out /home/tre/hw-work/studio-3d/previews/dragon_lookdev.png
"""

import argparse
import os
import sys
import bpy
from mathutils import Vector


def parse_args():
    argv = sys.argv
    if "--" in argv:
        argv = argv[argv.index("--") + 1:]
    else:
        argv = []
    parser = argparse.ArgumentParser()
    parser.add_argument("--asset", required=True, help="Path to .glb, .gltf, .fbx, .obj, or .vdb")
    parser.add_argument("--hdri", default="", help="Optional Poly Haven .exr/.hdr world environment")
    parser.add_argument("--hdri-strength", type=float, default=0.65)
    parser.add_argument("--target-height", type=float, default=3.2, help="Normalized Z height in meters")
    parser.add_argument("--location", default="0,0,0", help="Target world position x,y,z")
    parser.add_argument("--samples", type=int, default=48, help="Preview Cycles samples")
    parser.add_argument("--out-blend", default="", help="Optional path to save staged .blend")
    parser.add_argument("--preview-out", default="", help="Optional path to render look-dev PNG")
    return parser.parse_args(argv)


def import_asset(path):
    ext = os.path.splitext(path)[1].lower()
    before = set(bpy.data.objects)
    if ext in (".glb", ".gltf"):
        bpy.ops.import_scene.gltf(filepath=path)
    elif ext == ".fbx":
        bpy.ops.import_scene.fbx(filepath=path)
    elif ext == ".obj":
        bpy.ops.wm.obj_import(filepath=path)
    elif ext == ".vdb":
        bpy.ops.object.volume_import(filepath=path)
    else:
        raise ValueError(f"Unsupported asset format: {ext}")
    return [obj for obj in bpy.data.objects if obj not in before]


def normalize_group(objs, target_height, loc):
    if not objs:
        return None
    parent = bpy.data.objects.new("HW_Imported_Hero", None)
    bpy.context.scene.collection.objects.link(parent)

    mins = Vector((1e9, 1e9, 1e9))
    maxs = Vector((-1e9, -1e9, -1e9))
    for obj in objs:
        if obj.type == "MESH":
            for corner in obj.bound_box:
                wc = obj.matrix_world @ Vector(corner)
                mins.x, mins.y, mins.z = min(mins.x, wc.x), min(mins.y, wc.y), min(mins.z, wc.z)
                maxs.x, maxs.y, maxs.z = max(maxs.x, wc.x), max(maxs.y, wc.y), max(maxs.z, wc.z)

    size_z = max(1e-4, maxs.z - mins.z)
    scale = target_height / size_z
    center_xy = Vector(((mins.x + maxs.x) * 0.5, (mins.y + maxs.y) * 0.5, mins.z))

    for obj in objs:
        if obj.parent is None:
            obj.parent = parent
            obj.location -= center_xy

    parent.scale = (scale, scale, scale)
    parent.location = loc
    return parent


def apply_hdri(scene, hdri_path, strength):
    if not hdri_path or not os.path.exists(hdri_path):
        return
    world = scene.world or bpy.data.worlds.new("HW_HDRI_World")
    scene.world = world
    world.use_nodes = True
    nt = world.node_tree
    nt.nodes.clear()
    out = nt.nodes.new("ShaderNodeOutputWorld")
    bg = nt.nodes.new("ShaderNodeBackground")
    bg.inputs["Strength"].default_value = strength
    env = nt.nodes.new("ShaderNodeTexEnvironment")
    env.image = bpy.data.images.load(hdri_path)
    nt.links.new(env.outputs["Color"], bg.inputs["Color"])
    nt.links.new(bg.outputs["Background"], out.inputs["Surface"])


def enable_optix_gpu(scene):
    scene.render.engine = "CYCLES"
    scene.cycles.device = "GPU"
    prefs = bpy.context.preferences.addons["cycles"].preferences
    prefs.compute_device_type = "OPTIX"
    prefs.refresh_devices()
    for d in prefs.devices:
        d.use = (d.type == "OPTIX")


def main():
    args = parse_args()
    scene = bpy.context.scene
    enable_optix_gpu(scene)
    loc = tuple(float(v) for v in args.location.split(","))
    objs = import_asset(args.asset)
    normalize_group(objs, args.target_height, loc)
    if args.hdri:
        apply_hdri(scene, args.hdri, args.hdri_strength)

    if args.out_blend:
        os.makedirs(os.path.dirname(os.path.abspath(args.out_blend)), exist_ok=True)
        bpy.ops.wm.save_as_mainfile(filepath=os.path.abspath(args.out_blend))
        print(f"[Studio3D] Saved staged scene: {args.out_blend}")

    if args.preview_out:
        os.makedirs(os.path.dirname(os.path.abspath(args.preview_out)), exist_ok=True)
        scene.cycles.samples = args.samples
        scene.render.resolution_percentage = 50
        scene.render.filepath = os.path.abspath(args.preview_out)
        bpy.ops.render.render(write_still=True)
        print(f"[Studio3D] Rendered look-dev preview: {args.preview_out}")


if __name__ == "__main__":
    main()
