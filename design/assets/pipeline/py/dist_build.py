"""Build the shippable asset kit into DIST (default ../build/dist):
  room-tokens.css        generated tokens (time x pack)           <- hw_tokens.py
  hw-defs.svg            shared filter/gradient library (sprite)  <- hw_filters.py
  partials/paper-*.svg   note, ticket, tag (text stays HTML)       <- hw_filters.paper_partials()
  partials/mark-*.svg    Set 4b tint-only marks, 64 px             <- hw_marks.mark_partials()
  partials/scene-home.svg   desktop room scene (layers, all colour = vars) <- hw_scene.py
  partials/scene-home-phone.svg  390 phone scene, same layer functions
  partials/layer-*.svg   desktop kit layers (wall, floor, window, shelf, fire, desk, lamp, hourglass, dust, foreground)
  manifest.json          sizes plus reserved / busy text rects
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
import hw_tokens, hw_filters, hw_covers, hw_marks, hw_scene
from booklib import LIB
for d in ('partials','covers'): os.makedirs(os.path.join(DIST,d),exist_ok=True)
def w(rel,s): open(os.path.join(DIST,rel),'w').write(s); return rel
files=[]
w('room-tokens.css',hw_tokens.token_css())
w('hw-defs.svg',hw_filters.hw_defs()); files.append('hw-defs.svg')
for paper_name, paper_svg in hw_filters.paper_partials():
    rel=f'partials/{paper_name}.svg'; w(rel, paper_svg); files.append(rel)
for mark_name, mark_svg in hw_marks.mark_partials():
    rel=f'partials/{mark_name}.svg'; w(rel, mark_svg); files.append(rel)
scene,_=hw_scene.desktop_scene(props='svg'); w('partials/scene-home.svg',scene); files.append('partials/scene-home.svg')
w('partials/scene-home-phone.svg',hw_scene.phone_scene()); files.append('partials/scene-home-phone.svg')
for layer_name, layer_svg in hw_scene.layer_partials():
    rel=f'partials/layer-{layer_name}.svg'; w(rel, layer_svg); files.append(rel)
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
     'reserved':hw_scene.RESERVED,'busy':hw_scene.BUSY}
for f in files:
    m=os.path.join(DIST,f.replace('.svg','.min.svg')); data=open(m if os.path.exists(m) else os.path.join(DIST,f),'rb').read()
    man['files'][f]={'raw':raw[f],'svgo':opt.get(f),'gzip':len(gzip.compress(data,9))}
json.dump(man,open(os.path.join(DIST,'manifest.json'),'w'),indent=1)
tot=sum(v['gzip'] for v in man['files'].values()); print('dist',DIST,'files',len(files),'version',man['version'],'total gzip',tot)
for f in ('hw-defs.svg','partials/paper-note.svg','partials/paper-ticket.svg','partials/paper-tag.svg','partials/mark-vessel.svg','partials/mark-lamp.svg','partials/mark-shelf.svg','partials/scene-home.svg'): print(' ',f,man['files'][f])
