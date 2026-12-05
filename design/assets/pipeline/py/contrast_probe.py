"""Contrast probe: worst-case WCAG contrast of every [data-probe] text element against what is actually rendered behind it.
usage: python3 contrast_probe.py page.html [width] [--min 4.5]   (exit 1 if any element < min)"""
import sys,io,json,os
CHROME=os.environ.get('HW_CHROME','/usr/bin/google-chrome')
from playwright.sync_api import sync_playwright
from PIL import Image
import numpy as np
def lin(c): c=c/255; return np.where(c<=.04045,c/12.92,((c+.055)/1.055)**2.4)
def rl(rgb): r,g,b=[lin(rgb[...,i].astype(float)) for i in range(3)]; return .2126*r+.7152*g+.0722*b
def main():
    a=[x for x in sys.argv[1:] if not x.startswith('--')]; src=a[0]; W=int(a[1]) if len(a)>1 else 1440
    mn=float(sys.argv[sys.argv.index('--min')+1]) if '--min' in sys.argv else 4.5
    quiet='--quiet' in sys.argv
    with sync_playwright() as p:
        b=p.chromium.launch(executable_path=CHROME,args=['--no-sandbox']); pg=b.new_page(viewport={'width':W,'height':900})
        pg.goto('file://'+os.path.abspath(src)); pg.wait_for_timeout(900)
        els=pg.evaluate('''()=>{const c=document.createElement('canvas').getContext('2d');return [...document.querySelectorAll('[data-probe]')].map(e=>{const r=e.getBoundingClientRect();const cs=getComputedStyle(e);c.fillStyle='#000';c.fillStyle=cs.color;const col=c.fillStyle;
          let hex=col; if(col[0]!='#'){const m=col.match(/[\\d.]+/g);hex='#'+m.slice(0,3).map(x=>(+x|0).toString(16).padStart(2,'0')).join('')}
          return {t:e.textContent.trim().slice(0,28),x:r.left+scrollX,y:r.top+scrollY,w:r.width,h:r.height,color:hex,size:parseFloat(cs.fontSize),weight:cs.fontWeight}})}''')
        pg.add_style_tag(content='[data-probe],[data-probe] *{color:transparent!important;text-shadow:none!important;-webkit-text-fill-color:transparent!important}.hint i{opacity:0}')
        pg.wait_for_timeout(200); img=Image.open(io.BytesIO(pg.screenshot(full_page=True))).convert('RGB'); b.close()
    arr=np.array(img); bad=0; rows=[]
    for e in els:
        ins=.2*e['h']; x0,y0,x1,y1=int(e['x']+ins),int(e['y']+ins),int(e['x']+e['w']-ins),int(e['y']+e['h']-ins)
        crop=arr[max(0,y0):y1,max(0,x0):x1]
        if crop.size==0: continue
        tc=np.array([int(e['color'][i:i+2],16) for i in (1,3,5)]); Lt=rl(tc[None,None,:])[0,0]
        Lb=rl(crop); cr=(np.maximum(Lt,Lb)+.05)/(np.minimum(Lt,Lb)+.05)
        worst=float(np.percentile(cr,3)); large=e['size']>=24 or (e['size']>=18.66 and int(e['weight'])>=700)
        need=3.0 if large and mn>=4.5 else mn
        ok=worst>=need; bad+= (not ok); rows.append((e['t'],e['color'],round(worst,2),need,'ok' if ok else 'FAIL'))
    if not quiet:
        for r in rows: print('%-30s %s  worst %5.2f  need %.1f  %s'%r)
    print(f'{src}: {len(rows)} probes, {bad} below threshold, min worst {min(r[2] for r in rows):.2f}')
    sys.exit(1 if bad else 0)
main()
