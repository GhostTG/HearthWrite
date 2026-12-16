"""Build the shippable asset kit into DIST (default ../build/dist):
  room-tokens.css        generated tokens (time x pack)           <- hw_tokens.py
  hw-defs.svg            shared filter/gradient library (sprite)  <- hw_filters.py
  partials/paper-*.svg   note, ticket, tag (text stays HTML)       <- hw_filters.paper_partials()
  partials/mark-*.svg    Set 4b tint-only marks, 64 px             <- hw_marks.mark_partials()
  partials/scene-home.svg   desktop room scene (layers, all colour = vars) <- hw_scene.py
  partials/scene-home-phone.svg  390 phone scene, same layer functions
  partials/layer-*.svg   desktop kit layers (wall, floor, window, shelf, fire, desk, lamp, hourglass, dust, foreground)
  partials/prop-bookstack.svg  SVG fallback for the one raster prop (books are not baked into the scene)
  props/bookstack.webp .avif    copied only when a render is present and inside the raster budget
  manifest.json          sizes plus reserved / busy text rects and props.bookstack
  covers/<n>.svg         enhanced covers (shelf tier)              <- hw_covers.py + booklib.LIB
  manifest.json          sizes (raw / svgo / gzip), version hash
then svgo (config: svgo.config.mjs; ids/filters preserved).   usage: python3 dist_build.py [--no-svgo]"""
import os,sys,json,gzip,hashlib,subprocess,shutil,re,shlex
HERE=os.path.dirname(os.path.abspath(__file__)); DIST=os.environ.get('HW_DIST',os.path.join(HERE,'..','build','dist')); DIST=os.path.abspath(DIST)
def svgo_argv():
    """run.sh exports SVGO as `npx --yes svgo@<pin>`. A single token still works for a local binary."""
    raw=os.environ.get('SVGO','').strip()
    if raw: return shlex.split(raw, posix=True)
    legacy='/workspace/toolchain/bin/svgo'
    if os.path.exists(legacy): return [legacy]
    return ['svgo']
import hw_tokens, hw_filters, hw_covers, hw_marks, hw_scene, explore_room, collections_room
from booklib import LIB

def adopt_bookstack(dist):
    """Copy the Blender book stack into dist/props when it passes the raster budget. Otherwise SVG only."""
    src_dir=os.path.join(HERE,'..','build','html','blender')
    webp=os.path.join(src_dir,'bookstack.webp')
    if not os.path.isfile(webp):
        return None
    bud=json.load(open(os.path.join(HERE,'budgets.json')))['raster-prop']
    try:
        from PIL import Image
    except ImportError:
        print('bookstack: Pillow missing, SVG only')
        return None
    im=Image.open(webp)
    wbytes=os.path.getsize(webp)
    if wbytes>bud['webp_kb']*1024 or im.width>bud['max_px_w']:
        print('bookstack webp over budget (%d B, %d px), SVG only'%(wbytes,im.width))
        return None
    avif=os.path.join(src_dir,'bookstack.avif')
    abytes=os.path.getsize(avif) if os.path.isfile(avif) else 0
    if os.path.isfile(avif) and abytes>bud['avif_kb']*1024:
        print('bookstack avif over budget (%d B), SVG only'%abytes)
        return None
    if wbytes+abytes>bud['max_total_kb']*1024:
        print('bookstack raster total over budget, SVG only')
        return None
    out=os.path.join(dist,'props')
    os.makedirs(out,exist_ok=True)
    shutil.copyfile(webp,os.path.join(out,'bookstack.webp'))
    rel_avif=''
    if os.path.isfile(avif):
        shutil.copyfile(avif,os.path.join(out,'bookstack.avif'))
        rel_avif='props/bookstack.avif'
    box=hw_scene.BOOKSTACK_RASTER
    return {'webp':'props/bookstack.webp','avif':rel_avif,'x':box['x'],'y':box['y'],'w':box['w'],'h':box['h'],'width':int(im.width),'height':int(im.height)}

for d in ('partials','covers'): os.makedirs(os.path.join(DIST,d),exist_ok=True)
def w(rel,s): open(os.path.join(DIST,rel),'w').write(s); return rel
files=[]
w('room-tokens.css',hw_tokens.token_css())
w('hw-defs.svg',hw_filters.hw_defs()); files.append('hw-defs.svg')
for paper_name, paper_svg in hw_filters.paper_partials():
    rel=f'partials/{paper_name}.svg'; w(rel, paper_svg); files.append(rel)
for mark_name, mark_svg in hw_marks.mark_partials():
    rel=f'partials/{mark_name}.svg'; w(rel, mark_svg); files.append(rel)
scene,_=hw_scene.desktop_scene(props='slot'); w('partials/scene-home.svg',scene); files.append('partials/scene-home.svg')
w('partials/scene-home-phone.svg',hw_scene.phone_scene()); files.append('partials/scene-home-phone.svg')
for layer_name, layer_svg in hw_scene.layer_partials():
    rel=f'partials/layer-{layer_name}.svg'; w(rel, layer_svg); files.append(rel)
prop_svg,_box=hw_scene.prop_bookstack_svg(); w('partials/prop-bookstack.svg',prop_svg); files.append('partials/prop-bookstack.svg')
# Explore (Room r8 v1 "One wall"): ONE full-width backdrop per breakpoint (window, niches, sconces, floor).
for room_name, room_fn in explore_room.PARTIALS:
    rel=f'partials/{room_name}.svg'; w(rel, room_fn()); files.append(rel)
# Collections Room r6b "Reading Chair": hero corner, side-wall vignettes, floor, plaster, phone band.
for part_name, part_fn in collections_room.PARTIALS:
    rel=f'partials/{part_name}.svg'; w(rel, part_fn()); files.append(rel)
bookstack_raster=adopt_bookstack(DIST)
for i,(k,t,a,p) in enumerate(LIB):
    slug=re.sub(r'[^a-z0-9]+','-',t.lower().replace('|',' ')).strip('-')
    w(f'covers/{i:02d}-{k}-{slug}.svg',hw_covers.enhanced(k,f'c{i:02d}',t,a,p,tier='shelf')); files.append(f'covers/{i:02d}-{k}-{slug}.svg')
raw={f:os.path.getsize(os.path.join(DIST,f)) for f in files}
opt={}
if '--no-svgo' not in sys.argv:
    for f in files:
        src=os.path.join(DIST,f); dst=src.replace('.svg','.min.svg')
        cmd=svgo_argv()+['--config',os.path.join(HERE,'svgo.config.mjs'),src,'-o',dst]
        r=subprocess.run(cmd,capture_output=True,text=True,shell=(os.name=='nt'))
        if r.returncode: print('svgo failed',f,r.stderr[:200]); continue
        opt[f]=os.path.getsize(dst)
man={'version':hashlib.sha1(b''.join(open(os.path.join(DIST,f),'rb').read() for f in sorted(files))).hexdigest()[:10],'files':{},
     'reserved':hw_scene.RESERVED,'busy':hw_scene.BUSY,'props':hw_scene.bookstack_manifest(bookstack_raster)}
for f in files:
    m=os.path.join(DIST,f.replace('.svg','.min.svg')); data=open(m if os.path.exists(m) else os.path.join(DIST,f),'rb').read()
    man['files'][f]={'raw':raw[f],'svgo':opt.get(f),'gzip':len(gzip.compress(data,9))}
json.dump(man,open(os.path.join(DIST,'manifest.json'),'w'),indent=1)
tot=sum(v['gzip'] for v in man['files'].values()); print('dist',DIST,'files',len(files),'version',man['version'],'total gzip',tot)
for f in ('hw-defs.svg','partials/paper-note.svg','partials/paper-ticket.svg','partials/paper-tag.svg','partials/mark-vessel.svg','partials/mark-lamp.svg','partials/mark-shelf.svg','partials/scene-home.svg'): print(' ',f,man['files'][f])
