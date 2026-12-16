"""Geometric room diorama: pure SVG components (no raster)."""
import math, random

def hx(c):
    c=c.lstrip('#')
    if len(c)==3: c=''.join(ch*2 for ch in c)
    return tuple(int(c[i:i+2],16) for i in (0,2,4))
def mix(a,b,t):
    A,B=hx(a),hx(b); return '#%02x%02x%02x'%tuple(round(A[i]+(B[i]-A[i])*t) for i in range(3))

SPINES=['#a14a2c','#2e6f73','#c18a3a','#5b3a5e','#8a2f2a','#3c4f6b','#8a6a3a','#2f5a4a','#b9a27a','#6b3a28','#d0702f','#4a6a5a']

MODES={
 'dusk':dict(name='Dusk',sky=[(0,'#150f38'),(.38,'#3c2358'),(.72,'#9a4852'),(1,'#e68a4c')],hills=['#8a4560','#4a2a50','#1c1226'],stars=1,moon=1,sun=0,
  wall_a='#2e2018',wall_b='#150d0a',pat='#f2b45a',pat_o=.07,wood='#4a2d1b',wood_hi='#b07a44',back='#120b08',
  stone_a='#4a3528',stone_b='#2a1d16',stone_edge='#8a6240',floor_a='#2f1f15',floor_b='#0b0705',desk_top='#6a3f26',desk_front='#1a110c',desk_body='#0f0a07',
  near='#060403',spmix=('#1a0f0a',0.34),lamp=1,fire=1,shaft=.9,shaft_col='#5fb4bc',haze='#4a2a1c',haze_o=.28,glow='#f2b45a',paper='#f3e8d2',seat='#1f4a52'),
 'morning':dict(name='Morning',sky=[(0,'#8fbfd2'),(.45,'#cfe3dc'),(.8,'#f7e3b2'),(1,'#f9cb86')],hills=['#d6c3a0','#b3ae88','#8a9068'],stars=0,moon=0,sun=1,
  wall_a='#f0dfbc',wall_b='#d6bc92',pat='#8a5a38',pat_o=.10,wood='#8a5a38',wood_hi='#e8b87a',back='#9d7c58',
  stone_a='#c6ae92',stone_b='#a58e76',stone_edge='#e8d2b0',floor_a='#b98c5c',floor_b='#7b5638',desk_top='#c58e58',desk_front='#6b4630',desk_body='#4a3022',
  near='#35241a',spmix=('#f3e8d2',.22),lamp=.0,fire=.1,shaft=.95,shaft_col='#ffd98a',haze='#fff0cf',haze_o=.22,glow='#ffcf7a',paper='#fff6e0',seat='#3d7a80'),
 'night':dict(name='Night',sky=[(0,'#04050d'),(.4,'#0a1230'),(.75,'#18295a'),(1,'#2f4d80')],hills=['#1c2c50','#101a34','#080c1a'],stars=1.7,moon=1.6,sun=0,
  wall_a='#192033',wall_b='#0b0e18',pat='#78b8c8',pat_o=.06,wood='#2e1f1a',wood_hi='#7a5a50',back='#06070b',
  stone_a='#33333f',stone_b='#1a1a24',stone_edge='#5a6070',floor_a='#161620',floor_b='#040406',desk_top='#3e2a20',desk_front='#0b0809',desk_body='#060506',
  near='#020203',spmix=('#05060c',.38),lamp=1.1,fire=1.15,shaft=1.1,shaft_col='#7fc4d0',haze='#16203a',haze_o=.35,glow='#f2b45a',paper='#efe2c8',seat='#1c3a48'),
}

def filters(u):
    return rgb(u+'cg',[(0,'#ffd98a',.9),(1,'#ffb050',0)])+''.join(f'<filter id="{u}b{n}" x="-60%" y="-60%" width="220%" height="220%"><feGaussianBlur stdDeviation="{n}"/></filter>' for n in (1,2,4,8,16,30,50))

def rg(id,cx,cy,r,stops,units='userSpaceOnUse'):
    s=''.join(f'<stop offset="{o}" stop-color="{c}" stop-opacity="{a}"/>' for o,c,a in stops)
    return f'<radialGradient id="{id}" gradientUnits="{units}" cx="{cx}" cy="{cy}" r="{r}">{s}</radialGradient>'
def rgb(id,stops):
    s=''.join(f'<stop offset="{o}" stop-color="{c}" stop-opacity="{a}"/>' for o,c,a in stops)
    return f'<radialGradient id="{id}" cx=".5" cy=".5" r=".5">{s}</radialGradient>'
def lg(id,x1,y1,x2,y2,stops):
    s=''.join(f'<stop offset="{o}" stop-color="{c}" stop-opacity="{a}"/>' for o,c,a in stops)
    return f'<linearGradient id="{id}" gradientUnits="objectBoundingBox" x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}">{s}</linearGradient>'

def teardrop(cx,by,h,w,lean=0):
    tx=cx+lean
    return (f'M{tx:.1f},{by-h:.1f} C{tx+.12*w:.1f},{by-.66*h:.1f} {cx+.58*w:.1f},{by-.46*h:.1f} {cx+.5*w:.1f},{by-.2*h:.1f} '
            f'C{cx+.46*w:.1f},{by+.03*h:.1f} {cx-.46*w:.1f},{by+.03*h:.1f} {cx-.5*w:.1f},{by-.2*h:.1f} '
            f'C{cx-.58*w:.1f},{by-.46*h:.1f} {tx-.14*w:.1f},{by-.68*h:.1f} {tx:.1f},{by-h:.1f}Z')

def flame(u,cx,by,s,m,intensity=1,rect=True):
    """Layered teardrop flame. s = overall height scale. Returns (defs,markup)."""
    def L(h,w,lean,col,op=1,blur=0): 
        f=f' filter="url(#{u}b{blur})"' if blur else ''
        return f'<path d="{teardrop(cx,by,h*s,w*s,lean*s/100)}" fill="{col}" opacity="{op*min(1,intensity)}"{f}/>'
    o=''
    # glow underlay
    o+=f'<g style="mix-blend-mode:screen">{L(1.0,.9,0,"#e8743a",.55,16)}{L(.8,.6,0,"#f2b45a",.5,8)}</g>'
    o+=L(1.0,.62,10,'#9a2f1c',1,1)+L(.82,.5,-14,'#c04a28',1,1)+L(.9,.46,4,'#dd6a2c',1,1)
    o+=L(.7,.4,8,'#e8a24a',1,1)+L(.6,.36,-8,'#f2a040',1,1)
    o+=L(.5,.28,2,'#f6c466',1)+L(.34,.2,0,'#fff0cf',.95,1)
    return o

# ------------------------------------------------------------------ components
def wall(u,M,W,H,floor_y=690):
    return f'''<defs>{lg(u+'wl',0,0,0,1,[(0,M['wall_a'],1),(1,M['wall_b'],1)])}
<pattern id="{u}pat" width="56" height="56" patternUnits="userSpaceOnUse"><path d="M28 2 L54 28 L28 54 L2 28Z" fill="none" stroke="{M['pat']}" stroke-width="1" opacity="{M['pat_o']}"/><circle cx="28" cy="28" r="2" fill="{M['pat']}" opacity="{M['pat_o']*1.3}"/><path d="M0 0 L8 0 M0 0 L0 8 M56 0 L48 0 M56 0 L56 8 M0 56 L8 56 M0 56 L0 48 M56 56 L48 56 M56 56 L56 48" stroke="{M['pat']}" stroke-width="1" opacity="{M['pat_o']*.8}"/></pattern>
{lg(u+'fl',0,0,0,1,[(0,M['floor_a'],1),(1,M['floor_b'],1)])}</defs>
<rect width="{W}" height="{H}" fill="url(#{u}wl)"/><rect width="{W}" height="{floor_y}" fill="url(#{u}pat)"/>
<rect y="{floor_y-18}" width="{W}" height="18" fill="{mix(M['wall_b'],M['near'],.35)}"/><rect y="{floor_y-18}" width="{W}" height="1.5" fill="{M['wood_hi']}" opacity=".35"/>
<rect y="{floor_y}" width="{W}" height="{H-floor_y}" fill="url(#{u}fl)"/>'''

def floorboards(u,M,vx,vy,W,H,floor_y=690,n=18):
    o=f'<g opacity=".5" stroke="{M["near"]}" stroke-width="1.4">'
    for i in range(-n,n+1):
        x=vx+i*(W/n*.55)
        # line from vanishing point projected: start at floor_y near vx + (x-vx)*0.35 to bottom x
        x0=vx+(x-vx)*.38; o+=f'<line x1="{x0:.0f}" y1="{floor_y}" x2="{x:.0f}" y2="{H}"/>'
    return o+'</g>'

def window(u,M,x,y,w,h,sill=None):
    """arched window: sky, moon/sun, stars, 3 hill layers, mullions, frame. returns markup."""
    r=w/2; sky=''.join(f'<stop offset="{o}" stop-color="{c}"/>' for o,c in M['sky'])
    path=f'M{x},{y+h} V{y+r} A{r},{r} 0 0 1 {x+w},{y+r} V{y+h}Z'
    rnd=random.Random(5); stars=''
    if M['stars']:
        for _ in range(34):
            sx=x+rnd.uniform(8,w-8);sy=y+rnd.uniform(10,h*.55)
            if sy<y+r and (sx-x-r)**2+(sy-y-r)**2>(r-8)**2: continue
            stars+=f'<circle cx="{sx:.0f}" cy="{sy:.0f}" r="{rnd.choice([.7,.9,1.2,1.6])}" fill="#fff4dc" opacity="{min(1,rnd.uniform(.4,.95)*M["stars"]):.2f}"/>'
    def ridge(base,amp,seed,col,k=6):
        rr=random.Random(seed); pts=[(x-10,base)]
        for i in range(k+1): pts.append((x-10+(w+20)*i/k, base-rr.uniform(.2,1)*amp))
        d=f'M{pts[0][0]},{y+h+4} L'+' L'.join(f'{a:.0f},{b:.0f}' for a,b in pts)+f' L{x+w+10},{y+h+4}Z'
        return f'<path d="{d}" fill="{col}"/>'
    hy=y+h
    hills=ridge(hy-120,56,1,M['hills'][0],5)+ridge(hy-84,56,2,M['hills'][1],6)+ridge(hy-44,40,3,M['hills'][2],5)
    # tiny village lights on mid ridge
    lights=''.join(f'<rect x="{x+30+i*38+rnd.randint(0,8)}" y="{hy-62+rnd.randint(0,10)}" width="3" height="4" fill="#ffd98a" opacity="{.95*(1 if M["moon"] else .0)}"/>' for i in range(5))
    celestial=''
    if M['moon']:
        mx,my=x+w*.68,y+r*.9
        celestial=f'''<circle cx="{mx}" cy="{my}" r="64" fill="url(#{u}mg)" opacity="{min(1,.7*M['moon'])}"/>
<mask id="{u}mm"><rect x="{mx-40}" y="{my-40}" width="80" height="80" fill="#000"/><circle cx="{mx}" cy="{my}" r="21" fill="#fff"/><circle cx="{mx+9}" cy="{my-5}" r="19" fill="#000"/></mask>
<circle cx="{mx}" cy="{my}" r="21" fill="#f6e8c0" mask="url(#{u}mm)"/>'''
    if M['sun']:
        sx,sy=x+w*.5,y+h-92
        celestial=f'<circle cx="{sx}" cy="{sy}" r="120" fill="url(#{u}sg)"/><circle cx="{sx}" cy="{sy}" r="26" fill="#fff4cf"/>'
    glass_gl=f'<path d="M{x+w*.12},{y+h} L{x+w*.62},{y+r*.6} L{x+w*.78},{y+r*.6} L{x+w*.28},{y+h}Z" fill="#fff" opacity=".05"/>'
    frame=f'<path d="{path}" fill="none" stroke="{M["near"]}" stroke-width="12"/><path d="{path}" fill="none" stroke="{M["wood_hi"]}" stroke-width="1.5" opacity=".55" transform="translate(0 0)"/>'
    mull=f'<g stroke="{M["near"]}" stroke-width="5"><line x1="{x+r}" y1="{y}" x2="{x+r}" y2="{y+h}"/><line x1="{x}" y1="{y+r+36}" x2="{x+w}" y2="{y+r+36}"/><line x1="{x}" y1="{y+r+190}" x2="{x+w}" y2="{y+r+190}"/></g>'
    defs=f'''<defs><linearGradient id="{u}sk" x1="0" y1="0" x2="0" y2="1">{sky}</linearGradient><clipPath id="{u}wc"><path d="{path}"/></clipPath>
{rgb(u+'mg',[(0,'#cdb8ff',.5),(1,'#cdb8ff',0)])}
{rgb(u+'sg',[(0,'#fff0b0',.95),(.35,'#ffd27a',.4),(1,'#ffd27a',0)])}</defs>'''
    return defs+f'<g clip-path="url(#{u}wc)"><rect x="{x-5}" y="{y-5}" width="{w+10}" height="{h+10}" fill="url(#{u}sk)"/>{stars}{celestial}{hills}{lights}{glass_gl}</g>{mull}{frame}'

def hourglass(u,M,x,y,s=1,glow=True):
    """base at (x,y) bottom center; height 100*s"""
    gl=f'<ellipse cx="0" cy="-52" rx="46" ry="62" fill="url(#{u}hg)" style="mix-blend-mode:screen"/>' if glow else ''
    return f'''<g transform="translate({x} {y}) scale({s})">
<defs>{rg(u+'hg',0,-52,60,[(0,M['glow'],.45),(1,M['glow'],0)])}{lg(u+'hs',0,0,0,1,[(0,'#ffe2a0',1),(1,'#d9812f',1)])}</defs>{gl}
<ellipse cx="0" cy="1" rx="32" ry="4" fill="#000" opacity=".5" filter="url(#{u}b2)"/>
<path d="M-20,-92 H20 C20,-62 3,-54 3,-48 C3,-42 20,-34 20,-8 H-20 C-20,-34 -3,-42 -3,-48 C-3,-54 -20,-62 -20,-92Z" fill="{M['paper']}" opacity=".12"/>
<path d="M-14,-84 H14 C12,-70 4,-62 1.5,-56 H-1.5 C-4,-62 -12,-70 -14,-84Z" fill="url(#{u}hs)" opacity=".15"/>
<path d="M-17,-18 C-14,-26 -8,-30 0,-31 C8,-30 14,-26 17,-18 Z" fill="url(#{u}hs)"/>
<path d="M-12,-84 H12 C11,-74 6,-66 2,-60 H-2 C-6,-66 -11,-74 -12,-84Z" fill="url(#{u}hs)" opacity=".9"/>
<line x1="0" y1="-60" x2="0" y2="-30" stroke="#ffe2a0" stroke-width="1.3"/>
<path d="M-20,-92 H20 C20,-62 3,-54 3,-48 C3,-42 20,-34 20,-8 H-20 C-20,-34 -3,-42 -3,-48 C-3,-54 -20,-62 -20,-92Z" fill="none" stroke="{M['paper']}" stroke-width="1.6" opacity=".75"/>
<path d="M-17,-90 C-17,-64 -2,-56 -2,-48" fill="none" stroke="#fff" stroke-width="1.2" opacity=".6"/>
<rect x="-28" y="-100" width="56" height="9" rx="2" fill="{M['near']}"/><rect x="-28" y="-100" width="56" height="1.6" fill="{M['wood_hi']}" opacity=".7"/>
<rect x="-28" y="-9" width="56" height="9" rx="2" fill="{M['near']}"/><rect x="-28" y="-9" width="56" height="1.6" fill="{M['wood_hi']}" opacity=".6"/>
<line x1="-24" y1="-91" x2="-24" y2="-9" stroke="{M['near']}" stroke-width="3"/><line x1="24" y1="-91" x2="24" y2="-9" stroke="{M['near']}" stroke-width="3"/>
<line x1="-24.8" y1="-91" x2="-24.8" y2="-9" stroke="{M['wood_hi']}" stroke-width=".8" opacity=".5"/></g>'''

def books_row(u,M,x0,x1,ybase,hmax,seed,candle_p=.06,lean=True,pal=None):
    rnd=random.Random(seed); x=x0; o='';cand=''
    sp=pal or SPINES
    while x<x1-14:
        if rnd.random()<candle_p and x1-x>60:  # candle gap
            cx=x+9; ch=rnd.randint(14,22)
            cand+=f'<rect x="{cx-4}" y="{ybase-ch}" width="8" height="{ch}" fill="{mix(M["paper"],M["near"],.35)}"/><ellipse cx="{cx}" cy="{ybase-ch-4}" rx="2.4" ry="4.2" fill="#ffd98a"/><circle cx="{cx}" cy="{ybase-ch-6}" r="16" fill="url(#{u}cg)" style="mix-blend-mode:screen" opacity="{min(1,M["lamp"]+.3 if M["lamp"] else .15)}"/>'
            x+=24; continue
        w=rnd.choice([9,10,11,12,13,15,17,20]); h=rnd.uniform(.62,1)*hmax
        col=mix(rnd.choice(sp),*M['spmix']) if M['spmix'][1] else rnd.choice(sp)
        dark=mix(col,'#000000',.38); lite=mix(col,'#ffffff',.18)
        tilt=''
        if lean and x1-x-w<32 and rnd.random()<.5: tilt=f' transform="rotate(-9 {x+w} {ybase})"'
        o+=f'<g{tilt}><rect x="{x:.1f}" y="{ybase-h:.1f}" width="{w}" height="{h:.1f}" fill="{col}"/><rect x="{x:.1f}" y="{ybase-h:.1f}" width="{w*.28:.1f}" height="{h:.1f}" fill="{dark}" opacity=".55"/><rect x="{x+w-1.6:.1f}" y="{ybase-h:.1f}" width="1.6" height="{h:.1f}" fill="{lite}" opacity=".7"/>'
        # spine bands
        by=ybase-h+h*rnd.uniform(.12,.22); o+=f'<rect x="{x:.1f}" y="{by:.1f}" width="{w}" height="2" fill="{mix(M["paper"],col,.3)}" opacity=".7"/>'
        if rnd.random()<.6: o+=f'<rect x="{x:.1f}" y="{ybase-h*rnd.uniform(.25,.4):.1f}" width="{w}" height="2" fill="{mix(M["paper"],col,.3)}" opacity=".55"/>'
        o+='</g>'
        x+=w+rnd.choice([0,0,.6,1.2])
    return o+cand

def shelf_unit(u,M,x,y,w,h,rows,seed,bays=2):
    """tall bookcase with rows & cabinet base"""
    rh=(h-110)/rows
    o=f'<rect x="{x-14}" y="{y-14}" width="{w+28}" height="{h+14}" fill="{M["near"]}"/>'
    o+=f'<rect x="{x}" y="{y}" width="{w}" height="{h-110}" fill="{M["back"]}"/>'
    o+=f'<rect x="{x}" y="{y}" width="{w}" height="{h-110}" fill="url(#{u}shin)"/>'
    for r in range(rows):
        yb=y+(r+1)*rh
        for b in range(bays):
            bx0=x+b*w/bays+4;bx1=x+(b+1)*w/bays-4
            o+=books_row(u,M,bx0,bx1,yb-7,rh-14,seed+r*7+b*3,candle_p=.07 if r in(1,3) else .02)
        o+=f'<rect x="{x}" y="{yb-7}" width="{w}" height="9" fill="{M["wood"]}"/><rect x="{x}" y="{yb-7}" width="{w}" height="1.6" fill="{M["wood_hi"]}" opacity=".8"/><rect x="{x}" y="{yb+2}" width="{w}" height="10" fill="#000" opacity=".35" filter="url(#{u}b4)"/>'
    for b in range(1,bays): o+=f'<rect x="{x+b*w/bays-3}" y="{y}" width="6" height="{h}" fill="{M["near"]}"/><rect x="{x+b*w/bays-3}" y="{y}" width="1" height="{h}" fill="{M["wood_hi"]}" opacity=".35"/>'
    cy=y+h-110
    o+=f'<rect x="{x-6}" y="{cy}" width="{w+12}" height="110" fill="{mix(M["wood"],M["near"],.45)}"/><rect x="{x-6}" y="{cy}" width="{w+12}" height="2" fill="{M["wood_hi"]}" opacity=".7"/>'
    for b in range(bays):
        bx=x+b*w/bays+10;bw=w/bays-20
        o+=f'<rect x="{bx}" y="{cy+14}" width="{bw}" height="82" fill="none" stroke="{M["wood_hi"]}" stroke-width="1" opacity=".3"/><circle cx="{bx+bw-12}" cy="{cy+55}" r="3" fill="{M["wood_hi"]}" opacity=".7"/>'
    # crown
    o+=f'<rect x="{x-20}" y="{y-24}" width="{w+40}" height="12" fill="{M["near"]}"/><rect x="{x-20}" y="{y-24}" width="{w+40}" height="1.6" fill="{M["wood_hi"]}" opacity=".6"/>'
    return f'<defs>{lg(u+"shin",0,0,0,1,[(0,"#000",.55),(.25,"#000",0),(1,"#000",.2)])}{rgb(u+"cg",[(0,"#ffd98a",.9),(1,"#ffb050",0)])}</defs>'+o

def fireplace(u,M,x,y,w,h,seed=3):
    """x,y = top-left of mantel; stone surround w x h; floor at y+h"""
    rnd=random.Random(seed); cx=x+w/2; opw=w*.56; ox=cx-opw/2; r=opw/2
    top=y+28; floor=y+h; spring=top+120
    blocks=''
    yy=top;row=0
    while yy<floor:
        bh=36; xx=x+(0 if row%2==0 else -34)
        while xx<x+w:
            bw=rnd.choice([58,70,82,92]); x0=max(x,xx); x1=min(x+w,xx+bw)
            if x1-x0>6:
                t=rnd.random(); col=mix(M['stone_a'],M['stone_b'],t*.8)
                blocks+=f'<rect x="{x0:.1f}" y="{yy:.1f}" width="{x1-x0-2:.1f}" height="{bh-2}" fill="{col}"/><rect x="{x0:.1f}" y="{yy:.1f}" width="{x1-x0-2:.1f}" height="1.4" fill="{M["stone_edge"]}" opacity=".45"/>'
            xx+=bw
        yy+=bh; row+=1
    arch=f'M{ox},{floor-24} V{spring} A{r},{r} 0 0 1 {ox+opw},{spring} V{floor-24}Z'
    inner=f'M{ox+14},{floor-24} V{spring} A{r-14},{r-14} 0 0 1 {ox+opw-14},{spring} V{floor-24}Z'
    # firebox
    fb=f'''<defs>{lg(u+'fbx',0,0,0,1,[(0,'#050302',1),(.55,'#1a0b06',1),(1,'#4a1c0c',1)])}
<clipPath id="{u}fc"><path d="{inner}"/></clipPath>{rg(u+'ff',cx,floor-50,170,[(0,'#ff9a40',.95),(.35,'#d8602c',.55),(1,'#9a3a1c',0)])}</defs>'''
    o=fb+f'<rect x="{x}" y="{top}" width="{w}" height="{h-28}" fill="{M["stone_b"]}"/>{blocks}'
    o+=f'<defs>{lg(u+"sl",0,0,1,0,[(0,"#000",.6),(1,"#000",0)])}{lg(u+"sr",0,0,1,0,[(0,"#000",0),(1,"#000",.6)])}</defs><rect x="{x}" y="{top}" width="{ox-x}" height="{h-28}" fill="url(#{u}sl)"/><rect x="{ox+opw}" y="{top}" width="{x+w-ox-opw}" height="{h-28}" fill="url(#{u}sr)"/>'
    # arch ring (voussoirs)
    o+=f'<path d="{arch}" fill="{M["near"]}"/><path d="M{ox-8},{floor-24} V{spring} A{r+8},{r+8} 0 0 1 {ox+opw+8},{spring} V{floor-24}" fill="none" stroke="{M["stone_edge"]}" stroke-width="2.5" opacity=".55"/>'
    for i in range(1,9):
        a=math.pi+i*math.pi/9; o+=f'<line x1="{cx+(r-2)*math.cos(a):.1f}" y1="{spring+(r-2)*math.sin(a):.1f}" x2="{cx+(r+16)*math.cos(a):.1f}" y2="{spring+(r+16)*math.sin(a):.1f}" stroke="{M["near"]}" stroke-width="2.2" opacity=".7"/>'
    o+=f'<path d="M{cx-14},{spring-r-18} L{cx+14},{spring-r-18} L{cx+10},{spring-r+1} L{cx-10},{spring-r+1}Z" fill="{M["stone_edge"]}" opacity=".7"/>'
    o+=f'<path d="{inner}" fill="url(#{u}fbx)"/>'
    f=M['fire']
    o+=f'<g clip-path="url(#{u}fc)"><rect x="{ox}" y="{spring-r}" width="{opw}" height="{h}" fill="url(#{u}ff)" opacity="{min(1,f)}"/>'
    # back brick lines inside
    o+=f'<g stroke="#000" stroke-width="1" opacity=".35">'+''.join(f'<line x1="{ox}" y1="{floor-24-i*28}" x2="{ox+opw}" y2="{floor-24-i*28}"/>' for i in range(1,8))+'</g>'
    by=floor-34
    k=(60+140*min(f,1.2))
    fl=f'<g clip-path="url(#{u}fc)">'+flame(u,cx-34,by,k*.62,M,f)+flame(u,cx+36,by,k*.7,M,f)+flame(u,cx,by,k*1.0,M,f)
    fl+=f'<g><rect x="{cx-70}" y="{by-6}" width="140" height="18" rx="9" fill="#1c0e08" transform="rotate(-4 {cx} {by})"/><rect x="{cx-64}" y="{by+4}" width="130" height="16" rx="8" fill="#140a06" transform="rotate(5 {cx} {by})"/><path d="M{cx-60},{by+8} H{cx+60}" stroke="#e8743a" stroke-width="2" opacity="{.8*min(1,f)}" filter="url(#{u}b1)"/></g></g>'
    o+='</g>'
    # andirons
    o+=f'<rect x="{ox+6}" y="{floor-48}" width="6" height="26" fill="{M["near"]}"/><rect x="{ox+opw-12}" y="{floor-48}" width="6" height="26" fill="{M["near"]}"/>'
    # hearth slab + mantel
    o+=f'<rect x="{x-24}" y="{floor-26}" width="{w+48}" height="30" fill="{mix(M["stone_b"],M["near"],.3)}"/><rect x="{x-24}" y="{floor-26}" width="{w+48}" height="3" fill="{M["stone_edge"]}" opacity=".8"/>'
    o+=f'<rect x="{x-22}" y="{y}" width="{w+44}" height="14" fill="{mix(M["wood"],M["near"],.3)}"/><rect x="{x-22}" y="{y}" width="{w+44}" height="2" fill="{M["wood_hi"]}" opacity=".9"/><rect x="{x-12}" y="{y+14}" width="{w+24}" height="14" fill="{mix(M["wood"],M["near"],.55)}"/>'
    return o, dict(cx=cx,floor=floor,spring=spring,r=r,ox=ox,opw=opw,mantel=y,flame=fl)

def mantel_items(u,M,x,y,w):
    """silhouettes on mantel top (y = mantel top)"""
    n=M['near']; o=''
    # candle pair left, vase, frame, vase right
    o+=f'<rect x="{x+16}" y="{y-6}" width="22" height="6" fill="{n}"/><rect x="{x+25}" y="{y-34}" width="4" height="28" fill="{n}"/><rect x="{x+20}" y="{y-58}" width="14" height="24" fill="{mix(M["paper"],n,.25)}"/><ellipse cx="{x+27}" cy="{y-66}" rx="3" ry="6" fill="#ffd98a"/><circle cx="{x+27}" cy="{y-66}" r="30" fill="url(#{u}cg)" style="mix-blend-mode:screen" opacity="{.5+.5*min(1,M["fire"])}"/>'
    o+=f'<path d="M{x+80},{y} C{x+66},{y-24} {x+74},{y-40} {x+80},{y-62} H{x+98} C{x+104},{y-40} {x+112},{y-24} {x+98},{y} Z" fill="{n}"/>'
    o+=f'<g transform="translate({x+w/2-34} {y-76})"><rect width="68" height="76" fill="{n}"/><rect x="5" y="5" width="58" height="66" fill="{mix(M["wall_b"],M["glow"],.1)}"/><circle cx="34" cy="38" r="17" fill="none" stroke="{M["glow"]}" stroke-width="1.4" opacity=".75"/><circle cx="34" cy="38" r="8" fill="{M["glow"]}" opacity=".7"/><path d="M34 14V62M10 38H58" stroke="{M["glow"]}" stroke-width=".8" opacity=".5"/></g>'
    o+=f'<path d="M{x+w-110},{y} C{x+w-118},{y-18} {x+w-96},{y-26} {x+w-96},{y-48} H{x+w-86} C{x+w-86},{y-26} {x+w-64},{y-18} {x+w-72},{y} Z" fill="{n}"/><path d="M{x+w-91},{y-48} C{x+w-110},{y-72} {x+w-122},{y-80} {x+w-126},{y-96}" stroke="{n}" stroke-width="2" fill="none"/><ellipse cx="{x+w-126}" cy="{y-98}" rx="6" ry="4" fill="{n}"/>'
    return o

def lamp(u,M,x,y,s=1,face=35,on=None):
    """banker/articulated lamp, base center (x,y). returns (body, light) markup."""
    on=M['lamp'] if on is None else on
    n=M['near']
    bx,by=x,y
    p1=(x-14*s,y-92*s); p2=(x-52*s,y-150*s)   # joint, head pivot
    body=f'''<g>
<ellipse cx="{x+6*s}" cy="{y+4*s}" rx="46*0" ry="0" fill="none"/>
<path d="M{x-34*s},{y} Q{x-30*s},{y-14*s} {x},{y-16*s} Q{x+30*s},{y-14*s} {x+34*s},{y}Z" fill="{n}"/><rect x="{x-34*s}" y="{y-1*s}" width="{68*s}" height="{3*s}" fill="{M['wood_hi']}" opacity=".35"/>
<path d="M{x},{y-14*s} L{p1[0]},{p1[1]}" stroke="{n}" stroke-width="{4.5*s}" stroke-linecap="round"/><circle cx="{p1[0]}" cy="{p1[1]}" r="{5.5*s}" fill="{n}"/>
<path d="M{p1[0]},{p1[1]} L{p2[0]},{p2[1]}" stroke="{n}" stroke-width="{4*s}" stroke-linecap="round"/>
<path d="M{x-1.8*s},{y-14*s} L{p1[0]-1.8*s},{p1[1]}" stroke="{M['wood_hi']}" stroke-width="{.9*s}" opacity=".5"/>
<g transform="translate({p2[0]} {p2[1]}) rotate({face})">
<path d="M{-48*s},{14*s} A{48*s},{36*s} 0 0 1 {48*s},{14*s}Z" fill="{mix(M['wood'],n,.25)}"/>
<path d="M{-48*s},{14*s} A{48*s},{36*s} 0 0 1 {-8*s},{-21*s}" fill="none" stroke="{M['glow']}" stroke-width="{1.6*s}" opacity=".85"/>
<ellipse cx="0" cy="{14*s}" rx="{48*s}" ry="{4.5*s}" fill="#fff0cf" opacity="{.25+.75*min(1,on)}"/>
<ellipse cx="0" cy="{16*s}" rx="{32*s}" ry="{4*s}" fill="#fff" opacity="{.9*min(1,on)}" filter="url(#{u}b2)"/>
<circle cx="0" cy="{8*s}" r="{7*s}" fill="#fff0cf" opacity="{.35+.65*min(1,on)}"/></g></g>'''
    # light: cone + glow in local->global
    light=''
    if on>0.05:
        light=f'''<g style="mix-blend-mode:screen" opacity="{min(1,on)}">
<g transform="translate({p2[0]} {p2[1]}) rotate({face})"><path d="M{-44*s},{16*s} L{44*s},{16*s} L{150*s},{300*s} L{-180*s},{300*s}Z" fill="url(#{u}cone)" filter="url(#{u}b8)"/></g>
<circle cx="{p2[0]+(-8)*s}" cy="{p2[1]+18*s}" r="{190*s}" fill="url(#{u}lg)"/><circle cx="{p2[0]}" cy="{p2[1]+8*s}" r="{44*s}" fill="url(#{u}lg2)"/></g>'''
    defs=f'<defs>{lg(u+"cone",0,0,0,1,[(0,"#ffe2a0",.62),(.55,"#f2b45a",.2),(1,"#f2b45a",0)])}{rgb(u+"lg",[(0,M["glow"],.55),(.4,M["glow"],.18),(1,M["glow"],0)])}{rgb(u+"lg2",[(0,"#fff0cf",.9),(.3,"#ffd98a",.4),(1,"#ffd98a",0)])}</defs>'
    return defs+body, light, p2

def desk(u,M,x0,x1,ytop,depth=52,body_to=900,fx=20):
    """trapezoid slab top + front edge + dark body"""
    yb=ytop+depth
    o=f'''<defs>{lg(u+'dt',0,0,0,1,[(0,mix(M['desk_top'],'#000',.35),1),(1,M['desk_top'],1)])}</defs>
<polygon points="{x0+fx},{ytop} {x1-fx},{ytop} {x1},{yb} {x0},{yb}" fill="url(#{u}dt)"/>
<polygon points="{x0+fx},{ytop} {x1-fx},{ytop} {x1-fx-3},{ytop+3} {x0+fx+3},{ytop+3}" fill="{M['wood_hi']}" opacity=".25"/>
<rect x="{x0}" y="{yb}" width="{x1-x0}" height="20" fill="{mix(M['desk_top'],'#000',.5)}"/><rect x="{x0}" y="{yb}" width="{x1-x0}" height="2" fill="{M['wood_hi']}" opacity=".85"/>
<rect x="{x0+16}" y="{yb+20}" width="{x1-x0-32}" height="{body_to-yb-20}" fill="{M['desk_body']}"/>
<rect x="{x0+16}" y="{yb+20}" width="{x1-x0-32}" height="{body_to-yb-20}" fill="url(#{u}db)"/>
<rect x="{x0+30}" y="{yb+40}" width="{x1-x0-60}" height="{body_to-yb-60}" fill="none" stroke="{M['wood_hi']}" stroke-width="1" opacity=".16"/>
<rect x="{x0+30}" y="{yb+40}" width="{x1-x0-60}" height="1.5" fill="{M['wood_hi']}" opacity=".3"/>'''
    return o+f'<defs>{lg(u+"db",0,0,0,1,[(0,"#000",.5),(.35,"#000",0),(1,"#000",.3)])}</defs>', yb

def open_book(u,M,cx,y,s=1):
    p=M['paper']
    def ln(side):
        o=''
        for i in range(7):
            t=(i+1)/8
            xa=cx+side*(6*s); xb=cx+side*(72*s)
            ya=y-(4+22*(t))*s+0*s; yb_=y-(2+22*(t))*s-(side*0)*s
            o+=f'<line x1="{xa:.1f}" y1="{y-(26*t+2)*s:.1f}" x2="{xb:.1f}" y2="{y-(26*t+8)*s:.1f}" stroke="#7a5a3c" stroke-width="{.9*s}" opacity=".5"/>'
        return o
    return f'''<g>
<ellipse cx="{cx}" cy="{y+4*s}" rx="{92*s}" ry="{8*s}" fill="#000" opacity=".5" filter="url(#{u}b4)"/>
<polygon points="{cx-84*s},{y-5*s} {cx},{y+4*s} {cx+84*s},{y-5*s} {cx+84*s},{y-1*s} {cx},{y+8*s} {cx-84*s},{y-1*s}" fill="{M['near']}"/>
<polygon points="{cx-80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx-76*s},{y-34*s}" fill="{p}"/>
<polygon points="{cx+80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx+76*s},{y-34*s}" fill="{mix(p,'#e8a24a',.2)}"/>
{ln(-1)}{ln(1)}
<polygon points="{cx-80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx-76*s},{y-34*s}" fill="url(#{u}pg)"/>
<line x1="{cx}" y1="{y+2*s}" x2="{cx}" y2="{y-26*s}" stroke="#4a2f1c" stroke-width="{1.4*s}" opacity=".7"/>
<line x1="{cx-76*s}" y1="{y-34*s}" x2="{cx}" y2="{y-26*s}" stroke="#fff" stroke-width="{1*s}" opacity=".6"/><line x1="{cx+76*s}" y1="{y-34*s}" x2="{cx}" y2="{y-26*s}" stroke="#fff" stroke-width="{1*s}" opacity=".6"/>
</g><defs>{lg(u+'pg',0,0,1,0,[(0,'#7a4a2a',.45),(.7,'#ffe9bd',0),(1,'#fff',.0)])}</defs>'''

def plant_fg(u,M,x,y,s=1):
    n=M['near']; o=f'<g transform="translate({x} {y}) scale({s})">'
    for a,L,w in [(-62,230,26),(-38,290,30),(-14,330,32),(10,310,32),(34,270,30),(58,220,26),(-82,150,20),(80,160,20)]:
        o+=f'<g transform="rotate({a})"><path d="M0 0 C{-w} {-L*.3} {-w*.8} {-L*.8} 0 {-L} C{w*.8} {-L*.8} {w} {-L*.3} 0 0Z" fill="{n}"/><path d="M0 -6 V{-L*.9}" stroke="{mix(n,M["shaft_col"],.25)}" stroke-width="1.4" opacity=".65"/><path d="M0 0 C{-w} {-L*.3} {-w*.8} {-L*.8} 0 {-L}" fill="none" stroke="{M["shaft_col"]}" stroke-width="1.6" opacity=".35"/></g>'
    o+=f'<path d="M-52 -4 H52 L40 96 H-40Z" fill="{n}" transform="translate(0 -4)"/><rect x="-54" y="-10" width="108" height="8" fill="{n}"/><rect x="-54" y="-10" width="108" height="1.6" fill="{M["wood_hi"]}" opacity=".5"/></g>'
    return o

def rug(u,M,cx,cy,rx,ry):
    o=f'<ellipse cx="{cx}" cy="{cy}" rx="{rx}" ry="{ry}" fill="{mix(M["floor_a"],"#7a2e1c",.45)}"/>'
    for i,(f,c) in enumerate([(.92,M['glow']),(.8,'#c8643c'),(.62,M['glow']),(.4,'#c8643c')]):
        o+=f'<ellipse cx="{cx}" cy="{cy}" rx="{rx*f}" ry="{ry*f}" fill="none" stroke="{c}" stroke-width="{2.2 if i%2==0 else 1.2}" opacity=".45"/>'
    for k in range(20):
        a=k/20*2*math.pi; o+=f'<path d="M{cx+rx*.93*math.cos(a):.0f} {cy+ry*.93*math.sin(a):.0f} L{cx+rx*.8*math.cos(a+.06):.0f} {cy+ry*.8*math.sin(a+.06):.0f}" stroke="{M["glow"]}" stroke-width="1.5" opacity=".4"/>'
    return o
