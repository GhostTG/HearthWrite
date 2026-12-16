"""Hero prop: stack of three cloth-bound books, spines to camera. Transparent PNG. env: OUT,W,H,SMP"""
import sys,os,time,math; sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)))
from bl_common import *
t0=time.time()
W=int(os.environ.get('W','768')); H=int(os.environ.get('H','512')); SMP=int(os.environ.get('SMP','160'))
sc=reset(W,H,samples=SMP); sc.render.film_transparent=True; sc.render.image_settings.color_mode='RGBA'
world(sc,top=(0.5,0.45,0.4),horizon=(0.6,0.45,0.32),strength=0.7); sc.view_settings.exposure=-0.8

def cloth(name,col):
    m,nt,b=mat(name);b.inputs['Base Color'].default_value=(*col,1);set_in(b,'Roughness',0.7)
    tc=nt.nodes.new('ShaderNodeTexCoord');nz=nt.nodes.new('ShaderNodeTexNoise');nz.inputs['Scale'].default_value=500;nz.inputs['Detail'].default_value=6
    mp=nt.nodes.new('ShaderNodeMapping');mp.inputs['Scale'].default_value=(1,1,0.1)
    nt.links.new(tc.outputs['Object'],mp.inputs[0]);nt.links.new(mp.outputs[0],nz.inputs['Vector'])
    bp=nt.nodes.new('ShaderNodeBump');bp.inputs['Strength'].default_value=0.6;bp.inputs['Distance'].default_value=0.003
    nt.links.new(nz.outputs['Fac'],bp.inputs['Height']);nt.links.new(bp.outputs[0],b.inputs['Normal']);return m
def foil(name='foil'):
    m,nt,b=mat(name);set_in(b,'Metallic',1.0);b.inputs['Base Color'].default_value=(0.92,0.68,0.27,1);set_in(b,'Roughness',0.28);return m
def paper():
    m,nt,b=mat('paper');b.inputs['Base Color'].default_value=(0.8,0.7,0.5,1);set_in(b,'Roughness',0.9)
    tc=nt.nodes.new('ShaderNodeTexCoord');wv=nt.nodes.new('ShaderNodeTexWave');wv.wave_type='BANDS';wv.bands_direction='Z';wv.inputs['Scale'].default_value=120;wv.inputs['Distortion'].default_value=1.2
    nt.links.new(tc.outputs['Object'],wv.inputs['Vector'])
    rp=nt.nodes.new('ShaderNodeValToRGB');rp.color_ramp.elements[0].color=(0.5,0.4,0.27,1);rp.color_ramp.elements[1].color=(0.86,0.76,0.56,1)
    nt.links.new(wv.outputs['Fac'],rp.inputs[0]);nt.links.new(rp.outputs['Color'],b.inputs['Base Color'])
    bp=nt.nodes.new('ShaderNodeBump');bp.inputs['Strength'].default_value=0.5;bp.inputs['Distance'].default_value=0.004;nt.links.new(wv.outputs['Fac'],bp.inputs['Height']);nt.links.new(bp.outputs[0],b.inputs['Normal'])
    return m
PM=paper(); FM=foil()
def box(name,size,loc,mat_,bevel=0.012):
    bpy.ops.mesh.primitive_cube_add(size=1,location=loc);o=bpy.context.object;o.name=name;o.scale=size
    bpy.ops.object.transform_apply(location=False,rotation=False,scale=True)
    o.data.materials.append(mat_)
    if bevel:
        b=o.modifiers.new('b','BEVEL');b.width=bevel;b.segments=3
    return o
def book(w,d,t,col,z0,rot,dx=0,spine_front=True):
    """w along X, d depth (Y), t thickness (Z). spine at -Y (toward camera). returns root empty"""
    cm=cloth('cl',col); root=bpy.data.objects.new('bk',None);sc.collection.objects.link(root); parts=[]
    bd=0.035
    # boards
    parts.append(box('bt',(w,d,bd),(0,0,z0+t-bd/2),cm,0.01)); parts.append(box('bb',(w,d,bd),(0,0,z0+bd/2),cm,0.01))
    # page block (inset on the three open sides)
    parts.append(box('pg',(w-0.1,d-0.07,t-2*bd+0.01),(0.04,0.03,z0+t/2),PM,0.004))
    # spine (rounded: half cylinder along X at y=-d/2)
    bpy.ops.mesh.primitive_cylinder_add(radius=t/2,depth=w-0.01,location=(0,-d/2+0.02,z0+t/2),vertices=40,rotation=(0,math.radians(90),0));sp=bpy.context.object
    sp.scale=(1,0.45,1);bpy.ops.object.transform_apply(location=False,rotation=False,scale=True);sp.data.materials.append(cm);bpy.ops.object.shade_smooth();parts.append(sp)
    # raised bands + title label (foil)
    for xx in (-w*0.36,-w*0.30,w*0.30,w*0.36):
        bpy.ops.mesh.primitive_cylinder_add(radius=t/2+0.012,depth=0.025,location=(xx,-d/2+0.02,z0+t/2),vertices=40,rotation=(0,math.radians(90),0));bd_=bpy.context.object
        bd_.scale=(1,0.45,1);bpy.ops.object.transform_apply(location=False,rotation=False,scale=True);bd_.data.materials.append(FM);bpy.ops.object.shade_smooth();parts.append(bd_)
    lab=box('lab',(w*0.34,0.02,t*0.5),(0,-d/2-0.045,z0+t/2),FM,0.006); parts.append(lab)
    for p in parts: p.parent=root
    root.rotation_euler=(0,0,math.radians(rot)); root.location=(dx,0,0)
    return root
palette=[(0.045,0.17,0.18),(0.22,0.06,0.06),(0.4,0.26,0.08)]
z=0.0
for i,(w,d,t,rot,dx) in enumerate([(3.1,2.2,0.46,-3,0),(2.8,2.05,0.38,5,0.12),(2.5,1.85,0.3,-2,-0.08)]):
    book(w,d,t,palette[i],z,rot,dx); z+=t
# little brass bookmark ribbon hanging out? keep minimal.
def area(name,loc,tgt,energy,size,color):
    l=bpy.data.lights.new(name,'AREA');l.energy=energy;l.size=size;l.color=color
    o=bpy.data.objects.new(name,l);sc.collection.objects.link(o);o.location=loc
    o.rotation_euler=(Vector(tgt)-Vector(loc)).to_track_quat('-Z','Y').to_euler()
area('key',(-5,-6,7),(0,0,0.6),1300,4.5,(1.0,0.88,0.7))
area('rim',(5,4,4),(0,0,0.6),700,3,(0.85,0.9,1.0))
area('fill',(3,-8,2),(0,0,0.6),300,6,(1,0.95,0.9))
camera(sc,(0.5,-9.0,2.9),(0,0,0.5),lens=62)
# shadow catcher not baked: SVG draws contact shadows
sc.render.filepath=os.environ.get('OUT',os.path.join(os.getcwd(),'bookstack.png'))
bpy.ops.render.render(write_still=True)
print('RENDER_SECONDS',round(time.time()-t0,1))
