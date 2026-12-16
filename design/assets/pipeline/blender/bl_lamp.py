import sys,time,os; sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)))
from bl_common import *
t0=time.time()
import os
LIGHT=float(os.environ.get('LIGHT','4000')); RES=int(os.environ.get('RES','1200')); SMP=int(os.environ.get('SMP','192'))
sc=reset(RES,RES,samples=SMP)
world(sc,top=(0.05,0.06,0.09),horizon=(0.22,0.13,0.07),strength=1.0)

def catmull(pts,n=10):
    out=[]
    P=[pts[0]]+pts+[pts[-1]]
    for i in range(1,len(P)-2):
        p0,p1,p2,p3=P[i-1],P[i],P[i+1],P[i+2]
        for k in range(n):
            t=k/n; t2=t*t; t3=t2*t
            out.append(tuple(.5*((2*p1[j])+(-p0[j]+p2[j])*t+(2*p0[j]-5*p1[j]+4*p2[j]-p3[j])*t2+(-p0[j]+3*p1[j]-3*p2[j]+p3[j])*t3) for j in (0,1)))
    out.append(pts[-1]); return out

def lathe(name,runs,steps=96,close=False):
    pts=[]
    for r in runs: pts+=catmull(r) if len(r)>2 else r
    me=bpy.data.meshes.new(name); me.from_pydata([(max(x,0.0),0,z) for x,z in pts],[(i,i+1) for i in range(len(pts)-1)],[])
    o=bpy.data.objects.new(name,me); sc.collection.objects.link(o)
    m=o.modifiers.new('screw','SCREW'); m.axis='Z'; m.steps=steps; m.render_steps=steps; m.angle=math.tau; m.use_merge_vertices=True; m.merge_threshold=1e-4
    return o

# ---- brass body: foot, stem, knop, reservoir, collar, gallery
run1=[(0,0),(1.0,0),(1.06,0.03),(1.06,0.09)]                       # foot rim (sharp start)
run2=[(1.06,0.09),(1.0,0.15),(0.82,0.2),(0.5,0.28),(0.3,0.42)]       # foot dome
run3=[(0.3,0.42),(0.22,0.6),(0.2,0.78),(0.27,0.9),(0.36,0.96),(0.28,1.04),(0.21,1.12)]  # stem + knop
run4=[(0.21,1.12),(0.5,1.18),(0.82,1.38),(0.92,1.62),(0.8,1.9),(0.5,2.08),(0.3,2.16)]    # reservoir
run5=[(0.3,2.16),(0.3,2.2),(0.42,2.24),(0.5,2.3),(0.5,2.38),(0.4,2.42),(0.34,2.42)]       # collar/gallery
body=lathe('body',[run1,[ (1.06,0.09),(1.06,0.09)] ,run2,run3,run4,run5] if False else [run1,run2,run3,run4,run5])
# collar ring accents
ring=lathe('ring',[[(0.3,0.0),(0.36,0.0),(0.36,0.03),(0.3,0.03)]],steps=64); ring.location=(0,0,0.98)
ring2=lathe('ring2',[[(0.88,0.0),(0.96,0.0),(0.97,0.04),(0.88,0.045)]],steps=96); ring2.location=(0,0,1.98); ring2.scale=(0.93,0.93,1)

# ---- glass chimney
chim=lathe('chimney',[[(0.40,2.42),(0.52,2.55),(0.62,2.85),(0.52,3.25),(0.36,3.55),(0.34,4.0),(0.4,4.45)]],steps=96)
s=chim.modifiers.new('solid','SOLIDIFY'); s.thickness=0.022; s.offset=0
# ---- wick + flame
bpy.ops.mesh.primitive_cylinder_add(radius=0.1,depth=0.3,location=(0,0,2.5),vertices=32); wick=bpy.context.object; wick.scale=(1,0.22,1)
bpy.ops.mesh.primitive_uv_sphere_add(radius=1,location=(0,0,2.97),segments=48,ring_count=24); fl=bpy.context.object
fl.scale=(0.11,0.045,0.33)
# teardrop: pull top verts
for v in fl.data.vertices:
    if v.co.z>0: v.co.x*=max(0.05,1-v.co.z*0.8); v.co.y*=max(0.05,1-v.co.z*0.8)
for o in (wick,fl): bpy.context.view_layer.objects.active=o
bpy.ops.object.shade_smooth()

# ---- materials
def brass(name,rough=0.24,tint=1.0):
    m,nt,b=mat(name); set_in(b,'Metallic',1.0); b.inputs['Base Color'].default_value=(0.93,0.66,0.26,1)
    tc=nt.nodes.new('ShaderNodeTexCoord'); nz=nt.nodes.new('ShaderNodeTexNoise'); nz.inputs['Scale'].default_value=7; nz.inputs['Detail'].default_value=8
    nt.links.new(tc.outputs['Object'],nz.inputs['Vector'])
    mr=nt.nodes.new('ShaderNodeMapRange'); mr.inputs['To Min'].default_value=rough-0.08; mr.inputs['To Max'].default_value=rough+0.18
    nt.links.new(nz.outputs['Fac'],mr.inputs['Value']); nt.links.new(mr.outputs[0],b.inputs['Roughness'])
    cr=nt.nodes.new('ShaderNodeValToRGB'); cr.color_ramp.elements[0].color=(0.55,0.3,0.1,1); cr.color_ramp.elements[1].color=(1.0,0.76,0.34,1)
    nt.links.new(nz.outputs['Fac'],cr.inputs[0]); nt.links.new(cr.outputs[0],b.inputs['Base Color'])
    # fine machining marks (stretched noise) as bump
    nz2=nt.nodes.new('ShaderNodeTexNoise'); nz2.inputs['Scale'].default_value=260; nz2.inputs['Detail'].default_value=3
    mp=nt.nodes.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value=(0.05,0.05,1.0)  # rings around Z
    nt.links.new(tc.outputs['Object'],mp.inputs[0]); nt.links.new(mp.outputs[0],nz2.inputs['Vector'])
    bp=nt.nodes.new('ShaderNodeBump'); bp.inputs['Strength'].default_value=0.25; bp.inputs['Distance'].default_value=0.003
    nt.links.new(nz2.outputs['Fac'],bp.inputs['Height']); nt.links.new(bp.outputs[0],b.inputs['Normal'])
    return m
bm=brass('brass')
for o in (body,ring,ring2): o.data.materials.append(bm); smooth(o,math.radians(32))
# glass with shadow-ray bypass so the inner light escapes
gm=bpy.data.materials.new('glass'); gm.use_nodes=True; nt=gm.node_tree
for n in list(nt.nodes): nt.nodes.remove(n)
g=nt.nodes.new('ShaderNodeBsdfGlass'); g.inputs['IOR'].default_value=1.45; g.inputs['Roughness'].default_value=0.02; g.inputs['Color'].default_value=(1,0.97,0.93,1)
tr=nt.nodes.new('ShaderNodeBsdfTransparent'); lp=nt.nodes.new('ShaderNodeLightPath'); mx=nt.nodes.new('ShaderNodeMixShader'); out=nt.nodes.new('ShaderNodeOutputMaterial')
nt.links.new(lp.outputs['Is Shadow Ray'],mx.inputs[0]); nt.links.new(g.outputs[0],mx.inputs[1]); nt.links.new(tr.outputs[0],mx.inputs[2]); nt.links.new(mx.outputs[0],out.inputs[0])
chim.data.materials.append(gm); smooth(chim,math.radians(60))
# flame
fm=bpy.data.materials.new('flame'); fm.use_nodes=True; nt=fm.node_tree
for n in list(nt.nodes): nt.nodes.remove(n)
em=nt.nodes.new('ShaderNodeEmission'); em.inputs['Strength'].default_value=40
cr=nt.nodes.new('ShaderNodeValToRGB'); tc=nt.nodes.new('ShaderNodeTexCoord'); sp=nt.nodes.new('ShaderNodeSeparateXYZ')
nt.links.new(tc.outputs['Generated'],sp.inputs[0]); nt.links.new(sp.outputs['Z'],cr.inputs[0])
cr.color_ramp.elements[0].color=(1.0,0.34,0.05,1); cr.color_ramp.elements[1].color=(1.0,0.82,0.45,1); cr.color_ramp.elements[0].position=0.25; cr.color_ramp.elements[1].position=0.8
nt.links.new(cr.outputs[0],em.inputs['Color']); out=nt.nodes.new('ShaderNodeOutputMaterial'); nt.links.new(em.outputs[0],out.inputs[0])
fl.data.materials.append(fm)
wm,nt,wb=mat('wick'); wb.inputs['Base Color'].default_value=(0.12,0.09,0.06,1); set_in(wb,'Roughness',0.95); wick.data.materials.append(wm)

# ---- set dressing: floor + back wall
bpy.ops.mesh.primitive_plane_add(size=60,location=(0,0,0)); fl_=bpy.context.object; fl_.data.materials.append(wood_floor(sc))
bpy.ops.mesh.primitive_plane_add(size=60,location=(0,9,0),rotation=(math.radians(90),0,0)); wl=bpy.context.object
wm2,nt,wb2=mat('wall'); wb2.inputs['Base Color'].default_value=(0.10,0.075,0.06,1); set_in(wb2,'Roughness',0.9); wl.data.materials.append(wm2)

# ---- ONE warm light inside the chimney (+ extremely dim cool world ambient)
pl=bpy.data.lights.new('flame','POINT'); pl.energy=LIGHT; pl.shadow_soft_size=0.07; pl.color=(1.0,0.62,0.30)
po=bpy.data.objects.new('flame',pl); sc.collection.objects.link(po); po.location=(0,0,2.97)

camera(sc,(1.2,-10.4,3.2),(0,0,2.25),lens=62)
sc.render.filepath=os.environ.get('OUT',os.path.join(os.getcwd(),'lamp.png'))
bpy.ops.render.render(write_still=True)
print('RENDER_SECONDS',round(time.time()-t0,1))
