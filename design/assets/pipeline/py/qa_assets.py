"""Asset QA gate.   python3 qa_assets.py budget   [dist_dir]     size / filter / element / literal-hex / var checks on built SVG partials
                   python3 qa_assets.py diff     [dist_dir]     svgo'd partial must render pixel-identical (<0.3% mean diff) to the raw one
                   python3 qa_assets.py perf  page.html [w]     Chrome LCP/FCP, DOM nodes, filter elements, reduced-motion check
                   python3 qa_assets.py raster [dir]            Blender webp/avif size + pixel-width budget
Exit code 1 on any FAIL (wire into CI / `make qa`)."""
import os,sys,json,re,gzip,io
CHROME=os.environ.get('HW_CHROME','/usr/bin/google-chrome')
HERE=os.path.dirname(os.path.abspath(__file__)); B=json.load(open(os.path.join(HERE,'budgets.json')))
DIST=os.path.abspath(sys.argv[2] if len(sys.argv)>2 and not sys.argv[2].endswith('.html') and sys.argv[1] in('budget','diff') else os.path.join(HERE,'..','build','dist'))
fails=[]
def chk(ok,msg,quiet=False):
    if not (quiet and ok): print(('  ok   ' if ok else '  FAIL ')+msg)
    if not ok: fails.append(msg)
def kb(n): return round(n/1024,1)
def read(f,minimal=True):
    m=os.path.join(DIST,f.replace('.svg','.min.svg')); p=m if (minimal and os.path.exists(m)) else os.path.join(DIST,f); return open(p).read()
def asset_kind(path):
    stem=os.path.basename(path).replace('.min.svg','').replace('.svg','')
    spec=B.get(stem)
    if isinstance(spec, dict) and 'gzip_kb' in spec:
        return stem
    if 'scene-home' in path: return 'scene-home'
    if 'hw-defs' in path: return 'hw-defs'
    if '/paper-' in path or path.startswith('paper-'): return 'paper'
    if '/mark-' in path or path.startswith('mark-'): return 'mark'
    return 'cover-shelf'
def boxes_overlap(a,b):
    return a['x']<b['x']+b['w'] and b['x']<a['x']+a['w'] and a['y']<b['y']+b['h'] and b['y']<a['y']+a['h']
def reserved_clear(man):
    """Reserved text rects must miss the busy objects (window, hourglass, lamp shade, firebox)."""
    reserved=man.get('reserved') or {}
    busy=man.get('busy') or {}
    clear=0
    for scene in ('scene-home','scene-home-phone'):
        chk(bool(reserved.get(scene)) and bool(busy.get(scene)), f'manifest.reserved and manifest.busy list {scene}')
        for text in reserved.get(scene) or []:
            for art in busy.get(scene) or []:
                hit=boxes_overlap(text, art)
                if hit:
                    chk(False, f'{scene}: reserved {text.get("id")} overlaps busy {art.get("id")}')
                else:
                    clear+=1
        svg_name='partials/'+scene+'.svg'
        if os.path.exists(os.path.join(DIST, svg_name)):
            svg=read(svg_name)
            for art in busy.get(scene) or []:
                token=f'{art["x"]},{art["y"]},{art["w"]},{art["h"]}'
                chk(f'data-hw-box="{token}"' in svg, f'{scene}: busy {art.get("id")} box {token} is on the layer')
    chk(clear>0, f'reserved text rects clear of busy art ({clear} pairs)')
def budget():
    allowed=set(x.lower() for x in B['allowed_literal_hex'])
    man=json.load(open(os.path.join(DIST,'manifest.json')))
    print('version',man['version'],' covers checked:',sum('covers/' in f for f in man['files']))
    for f in man['files']:
        kind=asset_kind(f)
        bud=B[kind]; s=read(f); gz=len(gzip.compress(s.encode(),9))
        if kind!='cover-shelf': print(f'{f}  raw {kb(len(s))}KB  gzip {kb(gz)}KB  [{kind}]')
        chk(gz/1024<=bud['gzip_kb'],f'{f}: gzip {kb(gz)}KB <= {bud["gzip_kb"]}KB',quiet=kind=='cover-shelf')
        chk(len(s)/1024<=bud['raw_kb'],f'{f}: raw {kb(len(s))}KB <= {bud["raw_kb"]}KB',quiet=kind=='cover-shelf')
        if 'max_filter_refs' in bud:
            n=len(re.findall(r'filter[=:]\s*"?\(?url\(#hw-f-',s)); chk(n<=bud['max_filter_refs'],f'{f}: {n} filter refs <= {bud["max_filter_refs"]}',quiet=kind=='cover-shelf')
        if 'max_elements' in bud:
            n=len(re.findall(r'<(?:rect|path|circle|ellipse|polygon|line|g|use|image)\b',s)); chk(n<=bud['max_elements'],f'{f}: {n} elements <= {bud["max_elements"]}')
        if kind=='mark':
            dims=re.findall(r'\b(?:width|height)="([0-9.]+)"', s)
            cap=bud.get('max_px', 64)
            chk(len(dims)>=2 and all(float(n)<=cap for n in dims), f'{f}: width and height <= {cap}px')
            chk('viewBox="0 0 64 64"' in s, f'{f}: viewBox is 0 0 64 64')
            chk('aria-hidden="true"' in s, f'{f}: aria-hidden')
            chk('<animate' not in s and 'animation' not in s and '<text' not in s, f'{f}: static, no text')
            chk('book' not in s.lower(), f'{f}: no book geometry')
        if kind=='hw-defs': continue
        hexes=[h.lower() for h in re.findall(r'#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b',s) if not h.lower().startswith('#hw')]
        # ignore url(#id) refs: they start with # followed by non-hex ids; hex regex would also match ids like #rcg -> only 3-hex words; filter by known ids
        hexes=[h for h in hexes if not re.search(r'url\(%s\)|href="%s"|id="%s"'%(re.escape(h),re.escape(h),re.escape(h[1:])),s)]
        bad=sorted(set(h for h in hexes if h not in allowed))
        if 'cover' in kind: bad=[]   # covers ARE art: their own palette is allowed (story palette comes from LIB/pal)
        chk(not bad,f'{f}: literal hex outside allow-list: {bad[:8]}{"..." if len(bad)>8 else ""}',quiet=kind=='cover-shelf')
        if kind=='scene-home' or kind=='scene-home-phone':
            v=len(re.findall(r'var\(--hw-',s)); floor=200 if kind=='scene-home' else 80
            chk(v>floor,f'{f}: {v} var(--hw-*) references (colour comes from tokens)')
            chk('<animate' not in s and 'animation' not in s,f'{f}: no SMIL/CSS animation inside the static scene')
    reserved_clear(man)
    css=open(os.path.join(DIST,'room-tokens.css')).read(); chk(len(gzip.compress(css.encode()))<9000,f'room-tokens.css gzip {kb(len(gzip.compress(css.encode())))}KB < 8.8KB (full 12 blocks)')
def diff():
    man=json.load(open(os.path.join(DIST,'manifest.json')))
    reserved_clear(man)
    from playwright.sync_api import sync_playwright
    from PIL import Image, ImageChops
    import numpy as np, hw_tokens, hw_filters
    css=hw_tokens.token_css(times=('dusk',),packs=('ember',))
    def page(svg): return f'<!doctype html><meta charset=utf-8><style>{css}html,body{{margin:0;background:#000}}.hw-room{{position:relative;width:1440px;height:900px;overflow:hidden}}</style><div class="hw-room" data-hw-theme="ember" data-hw-time="dusk">{hw_filters.hw_defs()}{svg}</div>'
    shots=[]
    with sync_playwright() as p:
        b=p.chromium.launch(executable_path=CHROME,args=['--no-sandbox']); pg=b.new_page(viewport={'width':1440,'height':900})
        for mini in (False,True):
            html=os.path.join(DIST,'_diff-%s.html'%('min' if mini else 'raw')); open(html,'w').write(page(read('partials/scene-home.svg',mini)))
            pg.goto('file://'+html); pg.wait_for_timeout(500); shots.append(Image.open(io.BytesIO(pg.screenshot())).convert('RGB'))
        b.close()
    d=np.abs(np.asarray(shots[0],float)-np.asarray(shots[1],float)).mean()/255*100
    chk(d<0.3,f'svgo scene render differs from raw by {d:.3f}% mean (limit 0.3%)')
def perf(page,w=1440):
    from playwright.sync_api import sync_playwright
    with sync_playwright() as p:
        b=p.chromium.launch(executable_path=CHROME,args=['--no-sandbox']); pg=b.new_page(viewport={'width':int(w),'height':900})
        pg.add_init_script("window.__lcp=0;new PerformanceObserver(l=>{for(const e of l.getEntries())window.__lcp=e.startTime}).observe({type:'largest-contentful-paint',buffered:true})")
        pg.goto('file://'+os.path.abspath(page)); pg.wait_for_timeout(1500)
        m=pg.evaluate("""()=>({lcp:window.__lcp,fcp:(performance.getEntriesByName('first-contentful-paint')[0]||{}).startTime||0,nodes:document.getElementsByTagName('*').length,
          filt:[...document.querySelectorAll('svg *')].filter(e=>(e.getAttribute('filter')||'').includes('url')||(e.getAttribute('style')||'').includes('filter')).length+document.querySelectorAll('[style*="filter"],.rail,.alcove i,.note,.grain').length,
          anim:document.getAnimations().length})""")
        pg.emulate_media(reduced_motion='reduce'); pg.wait_for_timeout(200); anim2=pg.evaluate('document.getAnimations().filter(a=>a.playState==="running").length'); b.close()
    P=B['page']; print(m)
    chk(m['lcp']<=P['lcp_ms'],f"LCP {m['lcp']:.0f}ms <= {P['lcp_ms']}ms (file:// headless; indicative only)")
    chk(m['nodes']<=P['dom_nodes'],f"DOM nodes {m['nodes']} <= {P['dom_nodes']}")
    chk(m['filt']<=P['svg_filter_elements'],f"filtered elements {m['filt']} <= {P['svg_filter_elements']}")
    chk(anim2==0,f'running animations under prefers-reduced-motion: {anim2} (must be 0)')
def raster(d='.'):
    from PIL import Image
    R=B['raster-prop']; tot=0; files=[f for f in os.listdir(d) if f.endswith('.webp')]
    for f in files:
        p=os.path.join(d,f); s=os.path.getsize(p); tot+=s; im=Image.open(p)
        chk(s/1024<=R['webp_kb'],f'{f}: {kb(s)}KB <= {R["webp_kb"]}KB'); chk(im.width<=R['max_px_w'],f'{f}: {im.width}px wide <= {R["max_px_w"]}')
        a=p.replace('.webp','.avif')
        if os.path.exists(a): chk(os.path.getsize(a)/1024<=R['avif_kb'],f'{f[:-5]}.avif: {kb(os.path.getsize(a))}KB <= {R["avif_kb"]}KB')
    chk(len(files)<=R['max_per_page'],f'{len(files)} raster props <= {R["max_per_page"]} per page'); chk(tot/1024<=R['max_total_kb'],f'raster total {kb(tot)}KB <= {R["max_total_kb"]}KB')
if __name__=='__main__':
    c=sys.argv[1]
    if c=='budget': budget()
    elif c=='diff': diff()
    elif c=='perf': perf(sys.argv[2],*(sys.argv[3:4]))
    elif c=='raster': raster(sys.argv[2] if len(sys.argv)>2 else '.')
    print('\nRESULT:', 'FAIL (%d)'%len(fails) if fails else 'PASS'); sys.exit(1 if fails else 0)
