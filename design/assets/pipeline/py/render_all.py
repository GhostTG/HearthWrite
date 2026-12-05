"""Build + screenshot every Home v2 deliverable into ../out9/.  python3 render_all.py"""
import subprocess,sys,os
HERE=os.path.dirname(os.path.abspath(__file__)); BUILD=os.path.abspath(os.path.join(HERE,'..','build')); HTML=os.environ.get('HW_HTML',BUILD+'/html'); FONTS=os.environ.get('HW_FONTS',HTML+'/fonts')
from PIL import Image, ImageDraw, ImageFont
OUT=os.environ.get('HW_OUT',os.path.join(BUILD,'out'))+'/'; os.makedirs(OUT,exist_ok=True)
def run(*a): subprocess.run(list(a),check=True)
def shot(t,p,dev,props,out,w,s=1):
    run('python3','build_home_v2.py',t,p,dev,props)
    name=HTML+f'/home-v2-{dev}-{t}-{p}{"-bl" if props=="blender" else ""}.html'
    run('python3','shot9.py',name,OUT+out,str(w),str(s))
run('python3','hw_tokens.py')
for t in ('day','dusk','night'): shot(t,'ember','desktop','blender',f'home-v2-{t}.png',1440)
shot('dusk','ember','desktop','svg','home-v2-dusk-no-blender-fallback.png',1440)
shot('dusk','ember','phone','blender','home-v2-phone-dusk.png',390,2)
tiles=[]
for p in ('cinder','midnight','parchment'):
    shot('dusk',p,'hero','blender',f'_hero-{p}.png',1440); tiles.append((p,Image.open(OUT+f'_hero-{p}.png').convert('RGB')))
tw=900; th=round(900*900/1440); pad=24; lab=64
c=Image.new('RGB',(tw*3+pad*4,th+lab+pad*2),(18,14,12)); d=ImageDraw.Draw(c)
F=ImageFont.truetype(FONTS+'/Inter.ttf',26); F.set_variation_by_axes([600]); S=ImageFont.truetype(FONTS+'/Inter.ttf',17)
sub={'cinder':'clay on deep brown, ash sky, clay-red fire','midnight':'blue-grey walls, silver lamp, cold flame','parchment':'warm paper walls, pale brass light, gold flame'}
for i,(p,im) in enumerate(tiles):
    x=pad+i*(tw+pad); c.paste(im.resize((tw,th),Image.LANCZOS),(x,pad))
    d.text((x,pad+th+10),p.upper()+'  ·  DUSK',font=F,fill=(240,228,205)); d.text((x,pad+th+42),sub[p],font=S,fill=(170,155,135))
c.save(OUT+'home-v2-packs.png'); [os.remove(OUT+f'_hero-{p}.png') for p in ('cinder','midnight','parchment')]
print('done')
