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
    if kind=='lantern':
        defs=f'''<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0b2a31"/><stop offset=".55" stop-color="#1d6a6c"/><stop offset="1" stop-color="#e8a24a"/></linearGradient>
<linearGradient id="{cid}m1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2f8a86"/><stop offset="1" stop-color="#17575a"/></linearGradient>
<linearGradient id="{cid}m2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1b6467"/><stop offset="1" stop-color="#0e3b40"/></linearGradient>
<linearGradient id="{cid}m3" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0f3e44"/><stop offset="1" stop-color="#071f24"/></linearGradient>
<radialGradient id="{cid}g"><stop offset="0" stop-color="#ffd896" stop-opacity=".95"/><stop offset=".35" stop-color="#f2b45a" stop-opacity=".45"/><stop offset="1" stop-color="#f2b45a" stop-opacity="0"/></radialGradient>
<filter id="{cid}b"><feGaussianBlur stdDeviation="1.4"/></filter>'''
        lantern_moon='<circle cx="150" cy="104" r="15" fill="#f6e6bd" opacity=".9"/>' if body else ''
        art=f'''<rect width="200" height="300" fill="url(#{cid}a)"/>
{lantern_moon}
<path d="M0 190 L34 140 L58 168 L92 118 L128 172 L158 144 L200 188 V300 H0Z" fill="url(#{cid}m1)"/>
<path d="M0 218 L40 168 L72 204 L112 150 L150 206 L178 180 L200 204 V300 H0Z" fill="url(#{cid}m2)"/>
<path d="M0 252 L46 206 L86 240 L126 196 L168 240 L200 222 V300 H0Z" fill="url(#{cid}m3)"/>
<path d="M92 300 L108 300 L104 262 L96 262Z" fill="#f2b45a" opacity=".0"/>
<path d="M86 300 L114 300 L103 214 L97 214Z" fill="#e8a24a" opacity=".42"/>
<circle cx="100" cy="176" r="62" fill="url(#{cid}g)"/>
<g transform="translate(100 168)"><path d="M-5 -24 a5 5 0 0 1 10 0" fill="none" stroke="#0a1c20" stroke-width="2.4"/><rect x="-9" y="-19" width="18" height="4" rx="1" fill="#0a1c20"/>
<path d="M-9 -15 H9 L11 12 H-11Z" fill="#fff0cf"/><path d="M-9 -15 H9 L11 12 H-11Z" fill="#f2b45a" opacity=".6"/><path d="M0 -8 C4 -2 5 2 0 7 C-5 2 -4 -2 0 -8Z" fill="#c8643c"/>
<path d="M-9 -15 V12 M0 -15 V12 M9 -15 V12" stroke="#0a1c20" stroke-width="1.5"/><rect x="-12" y="12" width="24" height="4" rx="1" fill="#0a1c20"/></g>
<g fill="#fff0cf"><circle cx="30" cy="40" r=".9"/><circle cx="62" cy="58" r=".7"/><circle cx="118" cy="30" r="1"/><circle cx="46" cy="90" r=".7"/><circle cx="176" cy="60" r=".8"/></g>'''
        txt=_t(['The Lantern','Road'],56 if body else 0,29,'#f6e6bd',D,700,.0,1.1)+_author(author,282,'#f6e6bd',.85)
    elif kind=='sunburst':
        c1,c2,c3=g('c1','#7a2e3a'),g('c2','#c8643c'),g('c3','#f2b45a')
        rays=''
        for i in range(18):
            a0=math.pi+i*math.pi/18;a1=a0+math.pi/36
            rays+=f'<path d="M100 220 L{100+300*math.cos(a0):.1f} {220+300*math.sin(a0):.1f} L{100+300*math.cos(a1):.1f} {220+300*math.sin(a1):.1f}Z" fill="{c2}" opacity=".55"/>'
        defs=f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{g("c0","#2a1220")}"/></linearGradient>'
        art=f'<rect width="200" height="300" fill="url(#{cid}a)"/>{rays}'+''.join(f'<path d="M{100-r} 220 A{r} {r} 0 0 1 {100+r} 220Z" fill="{col}"/>' for r,col in [(78,c3),(62,c2),(46,c1),(30,c3),(14,"#fff0cf")])+f'<rect y="220" width="200" height="80" fill="{g("c0","#2a1220")}"/><path d="M0 220H200" stroke="{c3}" stroke-width="1"/>'
        txt=_t(tl,244,19,'#f3e8d2',D,700,.04,1.12)+_author(author,288,c3)
    elif kind=='deco':
        gold=g('gold','#e8b866');bg=g('bg','#0d1b2e')
        arcs=''.join(f'<path d="M{100-r} 300 A{r} {r} 0 0 1 {100+r} 300" fill="none" stroke="{gold}" stroke-width="{1.2 if i%2 else 2.2}" opacity="{.95-i*.07:.2f}"/>' for i,r in enumerate(range(150,20,-16)))
        ribs=''.join(f'<path d="M100 300 L{100+170*math.cos(math.pi*(i/12)):.1f} {300-170*math.sin(math.pi*(i/12)):.1f}" stroke="{gold}" stroke-width=".7" opacity=".55"/>' for i in range(1,12))
        defs=f'<radialGradient id="{cid}a" cx=".5" cy="1" r="1"><stop offset="0" stop-color="{g("bg2","#1d3a5a")}"/><stop offset="1" stop-color="{bg}"/></radialGradient>'
        art=f'<rect width="200" height="300" fill="url(#{cid}a)"/>{ribs}{arcs}<rect x="8" y="8" width="184" height="284" fill="none" stroke="{gold}" stroke-width="1"/><rect x="12" y="12" width="176" height="276" fill="none" stroke="{gold}" stroke-width=".4" opacity=".7"/><path d="M100 22 l6 8 -6 8 -6 -8z" fill="{gold}"/>'
        txt=_t(tl,66,21,gold,D,600,.12,1.2)+_author(author,276,gold,.9)
    elif kind=='monogram':
        bg=g('bg','#6a2a2a');gold=g('gold','#e6c27a')
        defs=cloth(cid)+f'<linearGradient id="{cid}f" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff0c4"/><stop offset=".5" stop-color="{gold}"/><stop offset="1" stop-color="#a77a36"/></linearGradient>'
        art=f'<rect width="200" height="300" fill="{bg}"/><rect width="200" height="300" filter="url(#{cid}cl)" opacity=".55"/><rect x="14" y="14" width="172" height="272" fill="none" stroke="url(#{cid}f)" stroke-width="1.6"/><rect x="19" y="19" width="162" height="262" fill="none" stroke="url(#{cid}f)" stroke-width=".6"/><circle cx="100" cy="126" r="48" fill="none" stroke="url(#{cid}f)" stroke-width="1.4"/><circle cx="100" cy="126" r="42" fill="none" stroke="url(#{cid}f)" stroke-width=".5"/>'
        txt=f'<text x="100" y="152" text-anchor="middle" style="{D};font-weight:700;font-size:70px;font-style:italic" fill="url(#{cid}f)">{g("m","A")}</text>'+_t(tl,214,15,'#f3e8d2',D,600,.1,1.3)+_author(author,262,gold)
    elif kind=='constellation':
        rnd=random.Random(sum(map(ord,cid)));bg=g('bg','#0c1430');ac=g('ac','#bcd4ff')
        pts=[(34,70),(70,50),(104,84),(142,60),(168,104),(130,134),(84,126),(52,162)]
        lines=''.join(f'<line x1="{pts[i][0]}" y1="{pts[i][1]}" x2="{pts[i+1][0]}" y2="{pts[i+1][1]}" stroke="{ac}" stroke-width=".6" opacity=".6"/>' for i in range(len(pts)-1))
        dots=''.join(f'<circle cx="{x}" cy="{y}" r="{2.2 if i==2 else 1.5}" fill="#fff"/>' for i,(x,y) in enumerate(pts))
        small=''.join(f'<circle cx="{rnd.randint(8,192)}" cy="{rnd.randint(8,200)}" r="{rnd.choice([.5,.7,.9])}" fill="{ac}" opacity="{rnd.choice([.4,.7])}"/>' for _ in range(46))
        defs=f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{bg}"/><stop offset="1" stop-color="{g("bg2","#1f2f66")}"/></linearGradient><radialGradient id="{cid}g"><stop offset="0" stop-color="#fff" stop-opacity=".9"/><stop offset="1" stop-color="{ac}" stop-opacity="0"/></radialGradient>'
        art=f'<rect width="200" height="300" fill="url(#{cid}a)"/>{small}{lines}<circle cx="104" cy="84" r="16" fill="url(#{cid}g)"/>{dots}<path d="M0 300 V262 Q50 244 100 262 T200 256 V300Z" fill="#070b1c"/>'
        txt=_t(tl,236,20,'#f3e8d2',D,500,.02,1.15,'italic')+_author(author,286,ac,.7)
    elif kind=='split':
        c1,c2=g('c1','#f3e8d2'),g('c2','#1c1410');ac=g('ac','#c8643c')
        art=f'<rect width="200" height="300" fill="{c2}"/><path d="M0 0 H200 V150 L0 230Z" fill="{c1}"/><circle cx="100" cy="190" r="26" fill="{ac}"/><path d="M0 230 L200 150" stroke="{ac}" stroke-width="2"/>'
        txt=_t(tl,62,30,c2,D,800,-.01,1.05)+_author(author,278,c1,.85)
    elif kind=='bauhaus':
        cs=[g('c1','#c8643c'),g('c2','#1d6a6c'),g('c3','#e8a24a'),g('c4','#f3e8d2')];bg=g('bg','#1c1410')
        art=f'<rect width="200" height="300" fill="{bg}"/>'
        shapes=[('<path d="M20 20 H100 V100 A80 80 0 0 1 20 20Z" fill="{}"/>',0),('<circle cx="140" cy="60" r="40" fill="{}"/>',1),('<path d="M20 180 H100 A80 80 0 0 0 20 100Z" fill="{}"/>',2),('<path d="M100 100 H180 V180 Z" fill="{}"/>',3)]
        for sh,i in shapes: art+=sh.format(cs[i])
        art+=f'<circle cx="60" cy="140" r="10" fill="{bg}"/><rect x="100" y="100" width="80" height="4" fill="{bg}" opacity=".5"/>'
        txt=_t(tl,236,22,'#f3e8d2',D,700,.0,1.12)+_author(author,284,cs[2])
    elif kind=='moonwave':
        bg=g('bg','#241a4a');ac=g('ac','#f2d9a0')
        waves=''.join(f'<path d="M0 {170+i*16} Q25 {160+i*16} 50 {170+i*16} T100 {170+i*16} T150 {170+i*16} T200 {170+i*16} V300 H0Z" fill="{g("w","#7a4a8a")}" opacity="{.2+i*.1:.2f}"/>' for i in range(6))
        defs=f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{bg}"/><stop offset="1" stop-color="{g("bg2","#6a3a6a")}"/></linearGradient><radialGradient id="{cid}g"><stop offset="0" stop-color="{ac}" stop-opacity=".5"/><stop offset="1" stop-color="{ac}" stop-opacity="0"/></radialGradient>'
        art=f'<rect width="200" height="300" fill="url(#{cid}a)"/><circle cx="100" cy="120" r="78" fill="url(#{cid}g)"/><circle cx="100" cy="120" r="44" fill="{ac}"/>{waves}'
        txt=_t(tl,252,19,'#f3e8d2',D,600,.02,1.15)+_author(author,286,ac,.8)
    elif kind=='skyline':
        rnd=random.Random(len(title)*7);bg=g('bg','#2a1a44');bd=g('bd','#0f0a1e')
        b='';x=0
        while x<200:
            w=rnd.randint(14,30);h=rnd.randint(50,150);b+=f'<rect x="{x}" y="{250-h}" width="{w}" height="{h+50}" fill="{bd}"/>'
            for yy in range(250-h+8,248,12):
                for xx in range(x+4,x+w-4,8):
                    if rnd.random()<.32: b+=f'<rect x="{xx}" y="{yy}" width="3" height="4" fill="#f2b45a" opacity=".9"/>'
            x+=w+rnd.randint(0,3)
        defs=f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{bg}"/><stop offset=".7" stop-color="{g("bg2","#a24a5a")}"/><stop offset="1" stop-color="#f09a54"/></linearGradient>'
        art=f'<rect width="200" height="300" fill="url(#{cid}a)"/><circle cx="148" cy="92" r="20" fill="#ffe2a8" opacity=".9"/>{b}'
        txt=_t(tl,54,21,'#f3e8d2',D,700,.04,1.15)+_author(author,284,'#f3e8d2',.7)
    elif kind=='leaf':
        bg=g('bg','#274a3e');lf=g('lf','#d9c89a')
        leaves=''
        for i,a in enumerate([-70,-45,-20,20,45,70]):
            leaves+=f'<g transform="translate(100 230) rotate({a})"><path d="M0 0 C-22 -40 -20 -90 0 -128 C20 -90 22 -40 0 0Z" fill="{lf if i%2 else g("lf2","#c8643c")}" opacity=".92"/><path d="M0 0 V-120" stroke="{bg}" stroke-width="1.2"/></g>'
        art=f'<rect width="200" height="300" fill="{bg}"/><circle cx="100" cy="150" r="96" fill="{g("ring","#1d392f")}"/>{leaves}<rect x="94" y="226" width="12" height="30" fill="{lf}"/>'
        txt=_t(tl,40,20,lf,D,600,.0,1.15,'italic')+_author(author,284,lf,.8)
    elif kind=='arch':
        bg=g('bg','#2a1a14');cs=g('cs',['#c8643c','#e8a24a','#f2b45a','#fff0cf'])
        arches=''.join(f'<path d="M{100-w} 250 V{150-w*.0} A{w} {w} 0 0 1 {100+w} {150} V250Z" fill="{c}"/>' for w,c in zip([70,54,38,22],cs))
        art=f'<rect width="200" height="300" fill="{bg}"/><rect y="250" width="200" height="50" fill="#0e0907"/>{arches}<path d="M0 250H200" stroke="{cs[1]}" stroke-width=".8"/>'
        txt=_t(tl,40,19,cs[1],D,600,.1,1.2)+_author(author,284,cs[1],.8)
    else: # tri
        c=g('cs',['#1d6a6c','#c8643c','#e8a24a','#2a1c14']);t=''
        for r in range(6):
            for k in range(5):
                x=k*40+(20 if r%2 else 0);y=r*34
                t+=f'<path d="M{x} {y+34} L{x+20} {y} L{x+40} {y+34}Z" fill="{c[(r+k)%3]}" opacity="{.55+((r*k)%3)*.2:.2f}"/>'
        art=f'<rect width="200" height="300" fill="{c[3]}"/>{t}<rect y="196" width="200" height="104" fill="{c[3]}"/>'
        txt=_t(tl,236,21,'#f3e8d2',D,700,.04,1.12)+_author(author,284,c[2])
    return s+f'<defs>{defs}</defs>{art}'+(txt if body else '')+'</svg>'
