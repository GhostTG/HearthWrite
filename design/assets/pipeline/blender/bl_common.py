import bpy, math, bmesh
from mathutils import Vector

def reset(w=1200,h=1200,samples=128):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    sc=bpy.context.scene
    sc.render.engine='CYCLES'; sc.cycles.device='CPU'; sc.cycles.samples=samples
    sc.cycles.use_denoising=True; sc.cycles.denoiser='OPENIMAGEDENOISE'
    sc.cycles.max_bounces=10; sc.cycles.glossy_bounces=8; sc.cycles.transmission_bounces=10
    sc.cycles.sample_clamp_indirect=6
    sc.render.resolution_x=w; sc.render.resolution_y=h; sc.render.resolution_percentage=100
    sc.render.image_settings.file_format='PNG'; sc.render.image_settings.color_depth='8'
    try:
        sc.view_settings.view_transform='AgX'; sc.view_settings.look='AgX - Medium High Contrast'
    except Exception as e: print('view transform',e)
    sc.render.threads_mode='AUTO'
    return sc

def mat(name):
    m=bpy.data.materials.new(name); m.use_nodes=True
    nt=m.node_tree; 
    return m, nt, nt.nodes['Principled BSDF']

def set_in(bsdf,name,val):
    if name in bsdf.inputs: bsdf.inputs[name].default_value=val

def world(sc,top=(0.05,0.05,0.07),horizon=(0.12,0.08,0.05),strength=1.0):
    w=bpy.data.worlds.new('W'); sc.world=w; w.use_nodes=True; nt=w.node_tree
    for n in list(nt.nodes): nt.nodes.remove(n)
    tc=nt.nodes.new('ShaderNodeTexCoord'); sep=nt.nodes.new('ShaderNodeSeparateXYZ'); mp=nt.nodes.new('ShaderNodeMapRange')
    ramp=nt.nodes.new('ShaderNodeValToRGB'); bg=nt.nodes.new('ShaderNodeBackground'); out=nt.nodes.new('ShaderNodeOutputWorld')
    nt.links.new(tc.outputs['Generated'],sep.inputs[0]); nt.links.new(sep.outputs['Z'],ramp.inputs[0])
    ramp.color_ramp.elements[0].position=0.35; ramp.color_ramp.elements[0].color=(*horizon,1)
    ramp.color_ramp.elements[1].position=0.75; ramp.color_ramp.elements[1].color=(*top,1)
    bg.inputs['Strength'].default_value=strength
    nt.links.new(ramp.outputs['Color'],bg.inputs['Color']); nt.links.new(bg.outputs[0],out.inputs[0])

def smooth(obj,angle=math.radians(35)):
    bpy.context.view_layer.objects.active=obj; obj.select_set(True)
    bpy.ops.object.shade_smooth()
    try: bpy.ops.object.shade_auto_smooth(angle=angle)
    except Exception as e:
        try: obj.data.use_auto_smooth=True; obj.data.auto_smooth_angle=angle
        except Exception: pass
    obj.select_set(False)

def camera(sc,loc,target,lens=70):
    cam=bpy.data.cameras.new('Cam'); cam.lens=lens
    o=bpy.data.objects.new('Cam',cam); sc.collection.objects.link(o); o.location=loc
    d=Vector(target)-Vector(loc); o.rotation_euler=d.to_track_quat('-Z','Y').to_euler(); sc.camera=o
    return o

def add(sc,o): sc.collection.objects.link(o); return o

def wood_floor(sc,y_extent=40):
    m,nt,b=mat('wood'); 
    tc=nt.nodes.new('ShaderNodeTexCoord'); mp=nt.nodes.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value=(0.7,0.05,1.0)
    wv=nt.nodes.new('ShaderNodeTexWave'); wv.wave_type='BANDS'; wv.inputs['Scale'].default_value=3.5; wv.inputs['Distortion'].default_value=14; wv.inputs['Detail'].default_value=4
    ramp=nt.nodes.new('ShaderNodeValToRGB'); ramp.color_ramp.elements[0].color=(0.035,0.017,0.009,1); ramp.color_ramp.elements[1].color=(0.11,0.055,0.025,1)
    nt.links.new(tc.outputs['Object'],mp.inputs[0]); nt.links.new(mp.outputs[0],wv.inputs['Vector']); nt.links.new(wv.outputs['Fac'],ramp.inputs[0])
    nt.links.new(ramp.outputs['Color'],b.inputs['Base Color'])
    bump=nt.nodes.new('ShaderNodeBump'); bump.inputs['Strength'].default_value=.06; nt.links.new(wv.outputs['Fac'],bump.inputs['Height']); nt.links.new(bump.outputs[0],b.inputs['Normal'])
    set_in(b,'Roughness',0.42)
    return m
