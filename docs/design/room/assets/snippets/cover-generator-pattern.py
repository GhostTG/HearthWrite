"""Cover generator pattern (covers.py). Port to TS per section 4.2: deriveCoverSpec + renderCoverSvg. Only the sunburst kind is shown; the other 11 kinds follow the same shape."""
"""Procedural SVG book covers. No raster art: shapes, gradients, filters, type only."""
import math, random
D="font-family:'HW Display',serif"; A="font-family:'HW Accent',serif"; U="font-family:'HW UI',sans-serif"

def _t(lines,y,size,fill,fam=D,weight=700,ls=0,lh=1.12,style='normal',anchor='middle',x=100,op=1,extra=''):
    out=''
    for i,l in enumerate(lines):
        out+=f'<text x="{x}" y="{y+i*size*lh:.1f}" text-anchor="{anchor}" style="{fam};font-weight:{weight};font-size:{size}px;letter-spacing:{ls}em;font-style:{style}" fill="{fill}" opacity="{op}" {extra}>{l}</text>'
    return out

def _author(a,y,fill,op=.8):
    return f'<text x="100" y="{y}" text-anchor="middle" style="{U};font-weight:600;font-size:7.5px;letter-spacing:.32em" fill="{fill}" opacity="{op}">{a.upper()}</text>'

def cloth(cid):
    return f'<filter id="{cid}cl" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".9 .6" numOctaves="2" seed="3"/><feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 .5 0"/></filter>'

def cover(kind,cid,title,author,pal=None,body=True):
    """returns inner <svg> markup (viewBox 0 0 200 300). cid must be unique per cover on page.
    body=False omits type (used for blurred story backdrops)."""
    p=pal or {}
    g=lambda k,d:p.get(k,d)
    s=f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 300" preserveAspectRatio="xMidYMid slice" width="100%" height="100%">'
    defs='';art='';txt=''
    tl=title.split('|')
    if kind=='sunburst':
        c1,c2,c3=g('c1','#7a2e3a'),g('c2','#c8643c'),g('c3','#f2b45a')
        rays=''
        for i in range(18):
            a0=math.pi+i*math.pi/18;a1=a0+math.pi/36
            rays+=f'<path d="M100 220 L{100+300*math.cos(a0):.1f} {220+300*math.sin(a0):.1f} L{100+300*math.cos(a1):.1f} {220+300*math.sin(a1):.1f}Z" fill="{c2}" opacity=".55"/>'
        defs=f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{g("c0","#2a1220")}"/></linearGradient>'
        art=f'<rect width="200" height="300" fill="url(#{cid}a)"/>{rays}'+''.join(f'<path d="M{100-r} 220 A{r} {r} 0 0 1 {100+r} 220Z" fill="{col}"/>' for r,col in [(78,c3),(62,c2),(46,c1),(30,c3),(14,"#fff0cf")])+f'<rect y="220" width="200" height="80" fill="{g("c0","#2a1220")}"/><path d="M0 220H200" stroke="{c3}" stroke-width="1"/>'
        txt=_t(tl,244,19,'#f3e8d2',D,700,.04,1.12)+_author(author,288,c3)
    # elif kind=='deco': ... (see reference/covers.py for all 12 kinds)
    return s+f'<defs>{defs}</defs>{art}'+(txt if body else '')+'</svg>'
