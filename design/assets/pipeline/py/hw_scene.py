"""Home room scene v2: ONE inline SVG for every time-of-day and pack.  All colour = CSS vars (see hw_tokens.py),
all intensities = numeric CSS vars (--hw-lamp, --hw-fire, ...).  Textures/light use the shared hw-f-* filters."""
import math, random
from hw_tokens import TIME
def V(k): return f'var(--hw-room-{k.replace("_","-")})'
def mx(a,b,t): return f'color-mix(in srgb,{a},{b} {round(t*100)}%)'
def OP(v,k=1,cap=1,extra=''): return f'opacity:min({cap},calc(var(--hw-{v})*{k}));{extra}'
SCREEN='mix-blend-mode:screen'
def st(stops):  # (offset,color,opacity)
    return ''.join(f'<stop offset="{o}" style="stop-color:{c}" stop-opacity="{a}"/>' for o,c,a in stops)
def lg(id,x1,y1,x2,y2,stops,units='objectBoundingBox'): return f'<linearGradient id="{id}" gradientUnits="{units}" x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}">{st(stops)}</linearGradient>'
def rgb(id,stops): return f'<radialGradient id="{id}" cx=".5" cy=".5" r=".5">{st(stops)}</radialGradient>'
def rgu(id,cx,cy,r,stops): return f'<radialGradient id="{id}" gradientUnits="userSpaceOnUse" cx="{cx}" cy="{cy}" r="{r}">{st(stops)}</radialGradient>'
def rr(x,y,w,h,fill,extra=''): return f'<rect x="{x:.1f}" y="{y:.1f}" width="{w:.1f}" height="{h:.1f}" fill="{fill}" {extra}/>'
def texture(x,y,w,h,f,blend='soft-light',o=.4,clip=''): return f'<rect x="{x}" y="{y}" width="{w}" height="{h}" filter="url(#hw-f-{f})" style="mix-blend-mode:{blend};opacity:{o}" {clip}/>'
def SP(i): return f'var(--hw-spine-{i%12})'
HI=V('wood-hi'); NEAR=V('near')

# --------------------------------------------------------------- spines & bookcase
def spine(x,ybase,w,h,rnd,mood):
    """one spine-out book. returns markup. mood: dict(candle,leaf)"""
    i=rnd.randrange(12); base=mx(SP(i),V('spmix'),.30)
    kind=rnd.choices(['cloth','leather','paper','worn'],[4,3,2,2])[0]
    top=ybase-h; o=f'<g>'
    o+=rr(x,top,w,h,base)
    if kind=='leather': o+=rr(x,top,w,h,mx(base,'#000',.15),'opacity=".55"')
    if kind=='paper': o+=rr(x,top,w,h*.62,mx(base,V('paper'),.35))
    o+=f'<rect x="{x}" y="{top}" width="{w}" height="{h}" fill="url(#hw-g-roundx)"/>'
    paper=V('paper'); gold=mx(V('glow'),V('paper'),.35)
    if kind in('cloth','leather','worn'):
        nb=3 if kind=='leather' else 2
        for b in range(nb):
            by=top+h*(.1+.18*b+rnd.uniform(0,.03)); 
            o+=rr(x,by,w,2.4,mx(base,'#000',.25),'opacity=".75"')+rr(x,by+.2,w,.9,mx(base,'#fff',.35),'opacity=".7"')
            o+=rr(x,by+1.2,w,.7,gold,'opacity=".75"')
        if w>=12:
            ly=top+h*(.28+.18*(nb-2)+.05); lh=min(h*.2,16)
            o+=rr(x+1.4,ly,w-2.8,lh,gold if kind!='worn' else mx(paper,base,.2),'opacity=".92"')
            o+=rr(x+3,ly+lh*.3,w-6,1,mx(base,'#000',.5),'opacity=".55"')+(rr(x+3.5,ly+lh*.6,w-7,.8,mx(base,'#000',.5),'opacity=".4"') if lh>9 else '')
        o+=rr(x,top+h*.78,w,1.2,gold,'opacity=".6"')+rr(x,top+h*.86,w,.8,gold,'opacity=".45"')
    elif kind=='paper':
        o+=rr(x+1.5,top+h*.12,w-3,h*.4,mx(paper,base,.1),'opacity=".92"')+rr(x+3,top+h*.2,w-6,1.2,mx(base,'#000',.55),'opacity=".6"')+rr(x+3,top+h*.3,w-6,1.2,mx(base,'#000',.55),'opacity=".45"')
    if kind=='worn':
        for _ in range(3): o+=rr(x+rnd.uniform(0,w-2),top+rnd.uniform(0,h-6),1.4,rnd.uniform(3,8),mx(base,'#fff',.35),'opacity=".35"')
    o+=rr(x,top,w,1.6,mx(base,'#fff',.45),'opacity=".55"')           # lit top edge
    o+=rr(x+w-1.2,top,1.2,h,mx(base,'#fff',.4),'opacity=".4"')         # right edge catch-light
    return o+'</g>'

def books_row(x0,x1,ybase,hmax,seed,candle=.05,pad_end=None):
    rnd=random.Random(seed); x=x0; o='';cand=''
    while x<x1-14:
        if rnd.random()<candle and x1-x>60:
            cx=x+9; ch=rnd.randint(14,22)
            cand+=(rr(cx-4,ybase-ch,8,ch,mx(V('paper'),NEAR,.2))+rr(cx-4,ybase-ch,2,ch,'#fff','opacity=".25"')
                   +f'<ellipse cx="{cx}" cy="{ybase-ch-4}" rx="2.4" ry="4.2" fill="{V("lamp-mid")}"/>'
                   +f'<circle cx="{cx}" cy="{ybase-ch-6}" r="20" fill="url(#rcg)" style="{SCREEN};opacity:min(1,calc(var(--hw-lamp)*.7 + .25))"/>')
            x+=24; continue
        w=rnd.choice([9,10,11,12,13,15,17,20]); h=rnd.uniform(.62,1)*hmax
        tilt=''
        if pad_end and x1-x-w<34 and rnd.random()<.5:
            o+=f'<g transform="rotate(-8 {x} {ybase})">{spine(x,ybase,w,h,rnd,{})}</g>'
        else: o+=spine(x,ybase,w,h,rnd,{})
        x+=w+rnd.choice([0,0,.6,1.2])
    return o+cand

def bookend(x,ybase,flip=1,h=38):
    """brass L bookend, plate at x (vertical), foot extending flip*26 toward the books"""
    b=mx(V('glow'),V('wood'),.45)
    f=flip
    return (f'<g><path d="M{x},{ybase} v{-h} h{3*f} v{h-3} h{26*f} v3 z" fill="{b}"/>'
            f'<path d="M{x},{ybase-h} h{3*f} v{h-3}" stroke="{mx(b,"#fff",.6)}" stroke-width=".9" fill="none" opacity=".85"/>'
            f'<rect x="{min(x,x+26*f)}" y="{ybase-3}" width="26" height="1" fill="#000" opacity=".35"/>'
            f'<circle cx="{x+1.5*f}" cy="{ybase-h*.62}" r="2.3" fill="{mx(b,"#fff",.4)}" opacity=".7"/></g>')

def flat_stack(cx,ybase,w=64):
    """2-3 flat books (SVG fallback of the Blender stack)"""
    o='';y=ybase;rnd=random.Random(4)
    for i,(wd,t) in enumerate([(w,11),(w-8,9),(w-16,8)]):
        col=mx(SP([1,4,2][i]),V('spmix'),.25); x=cx-wd/2+rnd.uniform(-3,3)
        o+=rr(x,y-t,wd,t,col)+rr(x,y-t,wd,t,'url(#hw-g-shade-down)','')
        o+=rr(x+wd-3,y-t+1.5,3,t-3,mx(V('paper'),'#000',.15))+rr(x,y-t,wd,1.4,mx(col,'#fff',.5),'opacity=".6"')
        o+=rr(x+5,y-t+3.5,wd*.22,t-7,mx(V('glow'),V('paper'),.3),'opacity=".85"')
        o+=rr(x+wd*.7,y-t,1.8,t,mx(V('glow'),V('paper'),.3),'opacity=".7"')
        y-=t
    return o

# Home desk stack. The composed scene keeps the contact shadow; the books are the HTML prop.
BOOKSTACK_CX,BOOKSTACK_Y,BOOKSTACK_W=1050,634,70
# Blender frame used when the raster exists: 84×41, centred on the same spot as the SVG shadow.
BOOKSTACK_RASTER={'x':1008,'y':597,'w':84,'h':41}

def bookstack_frame(cx=BOOKSTACK_CX,ybase=BOOKSTACK_Y,w=BOOKSTACK_W):
    """Scene-pixel box of flat_stack. Same Random(4) sequence as that function."""
    rnd=random.Random(4); y=float(ybase); minx=1e9; maxx=-1e9; miny=1e9; maxy=-1e9
    for wd,t in ((w,11),(w-8,9),(w-16,8)):
        x=cx-wd/2+rnd.uniform(-3,3); top=y-t
        minx=min(minx,x); maxx=max(maxx,x+wd); miny=min(miny,top); maxy=max(maxy,y); y=top
    x0=math.floor(minx); y0=math.floor(miny)
    return {'x':int(x0),'y':int(y0),'w':int(math.ceil(maxx)-x0),'h':int(math.ceil(maxy)-y0)}

def prop_bookstack_svg(cx=BOOKSTACK_CX,ybase=BOOKSTACK_Y,w=BOOKSTACK_W):
    """Standalone SVG fallback. Tokens come from the page; hw-defs supplies the shade."""
    box=bookstack_frame(cx,ybase,w)
    body=flat_stack(cx,ybase,w)
    svg=(f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{box["x"]} {box["y"]} {box["w"]} {box["h"]}" '
         f'width="{box["w"]}" height="{box["h"]}" style="display:block;width:100%;height:100%" aria-hidden="true">{body}</svg>')
    return svg, box

def bookstack_manifest(raster=None):
    """manifest.json props.bookstack. raster is None until a file passes the budget."""
    _svg, box=prop_bookstack_svg()
    return {'bookstack':{
        'scene':'home','layer':'desk','fallback':'partials/prop-bookstack.svg',
        'svg':box,'raster':raster,
    }}

def bookcase(x,y,w,h,rows=6,bays=2,seed=11):
    rh=(h-110)/rows
    o=lg('rbc',0,0,0,1,[(0,mx(V('wood'),NEAR,.25),1),(1,mx(V('wood'),NEAR,.6),1)])  # unused placeholder to keep ids stable
    o=''
    o+=rr(x-14,y-14,w+28,h+14,NEAR)+texture(x-14,y-14,w+28,h+14,'wood','soft-light',.6)
    o+=rr(x,y,w,h-110,V('back'))+texture(x,y,w,h-110,'plaster','multiply',.35)
    for r in range(rows):
        yt=y+r*rh; yb=y+(r+1)*rh
        # per-row ambient occlusion under the shelf above + soft back-wall light
        o+=f'<rect x="{x}" y="{yt}" width="{w}" height="{rh}" fill="url(#rao)"/>'
        for b in range(bays):
            bx0=x+b*w/bays+4;bx1=x+(b+1)*w/bays-4
            o+=books_row(bx0,bx1,yb-7,rh-16,seed+r*7+b*3,candle=.06 if r in(1,3) else .015,pad_end=True)
        # bookends / stack on a couple of rows
        if r==2: o+=bookend(x+w/bays-9,yb-7,-1,36)
        if r==4: o+=bookend(x+5,yb-7,1,34)
        # shelf board with front bevel + wood grain, cast shadow onto next row
        o+=rr(x,yb-7,w,9,V('wood'))+texture(x,yb-7,w,9,'wood','multiply',.55)+rr(x,yb-7,w,1.6,HI,'opacity=".85"')+rr(x,yb+1,w,2,'#000','opacity=".4"')
        o+=f'<rect x="{x}" y="{yb+2}" width="{w}" height="10" fill="#000" opacity=".4" filter="url(#hw-f-blur4)"/>'
    # row-level cloth/leather grain over all spines (single filter pass each)
    o+=texture(x,y,w,h-110,'linen','soft-light',.55)+texture(x,y,w,h-110,'leather','overlay',.22)
    for b in range(1,bays): o+=rr(x+b*w/bays-3,y,6,h,NEAR)+rr(x+b*w/bays-3,y,1,h,HI,'opacity=".35"')
    cy=y+h-110
    o+=rr(x-6,cy,w+12,110,mx(V('wood'),NEAR,.45))+texture(x-6,cy,w+12,110,'wood','soft-light',.6)+rr(x-6,cy,w+12,2,HI,'opacity=".7"')
    for b in range(bays):
        bx=x+b*w/bays+10;bw=w/bays-20
        o+=f'<rect x="{bx}" y="{cy+14}" width="{bw}" height="82" fill="none" stroke="{HI}" stroke-width="1" opacity=".3"/><rect x="{bx+4}" y="{cy+18}" width="{bw-8}" height="74" fill="none" stroke="#000" stroke-width="1" opacity=".25"/><circle cx="{bx+bw-12}" cy="{cy+55}" r="3.2" fill="{HI}" opacity=".8"/><circle cx="{bx+bw-12.8}" cy="{cy+54.2}" r="1" fill="#fff" opacity=".6"/>'
    # crown: stacked mouldings
    o+=rr(x-26,y-30,w+52,8,NEAR)+rr(x-22,y-24,w+44,6,mx(V('wood'),NEAR,.3))+rr(x-20,y-24,w+40,12,NEAR)
    o+=rr(x-26,y-30,w+52,1.5,HI,'opacity=".55"')+rr(x-20,y-24,w+40,1.4,HI,'opacity=".5"')+texture(x-26,y-30,w+52,20,'wood','soft-light',.6)
    # inner side shading (reveal)
    o+=f'<rect x="{x}" y="{y}" width="26" height="{h-110}" fill="url(#rsl)"/><rect x="{x+w-26}" y="{y}" width="26" height="{h-110}" fill="url(#rsr)"/>'
    return o
BC_DEFS=lambda: (lg('rao',0,0,0,1,[(0,'#000',.5),(.22,'#000',0),(1,'#000',.12)])+lg('rsl',0,0,1,0,[(0,'#000',.5),(1,'#000',0)])+lg('rsr',0,0,1,0,[(0,'#000',0),(1,'#000',.5)])
                 +rgb('rcg',[(0,V('lamp-mid'),.9),(1,V('fg0'),0)]))

# --------------------------------------------------------------- window
def window(x,y,w,h):
    r=w/2; path=f'M{x},{y+h} V{y+r} A{r},{r} 0 0 1 {x+w},{y+r} V{y+h}Z'
    rnd=random.Random(5)
    stars=''.join(f'<circle cx="{x+rnd.uniform(8,w-8):.0f}" cy="{y+rnd.uniform(12,h*.5):.0f}" r="{rnd.choice([.7,.9,1.2,1.6])}" fill="#fff4dc" opacity="{rnd.uniform(.4,.95):.2f}"/>' for _ in range(40))
    def ridge(base,amp,seed,fill,k=6):
        q=random.Random(seed); pts=[(x-10,base)]
        for i in range(k+1): pts.append((x-10+(w+20)*i/k, base-q.uniform(.2,1)*amp))
        d=f'M{pts[0][0]},{y+h+4} L'+' L'.join(f'{a:.0f},{b:.0f}' for a,b in pts)+f' L{x+w+10},{y+h+4}Z'
        return f'<path d="{d}" fill="{fill}"/>'
    hy=y+h
    hills=ridge(hy-130,58,1,V('hill0'),5)+f'<rect x="{x}" y="{hy-130}" width="{w}" height="130" fill="url(#rhz)" />'+ridge(hy-90,58,2,V('hill1'),6)+f'<rect x="{x}" y="{hy-90}" width="{w}" height="90" fill="url(#rhz)" opacity=".6"/>'+ridge(hy-46,42,3,V('hill2'),5)
    lights=''.join(f'<rect x="{x+30+i*38+rnd.randint(0,8)}" y="{hy-62+rnd.randint(0,10)}" width="3" height="4" fill="{V("lamp-mid")}"/>' for i in range(5))
    mxx,myy=x+w*.68,y+r*.9
    moon=(f'<g style="{OP("moon",1)}"><circle cx="{mxx}" cy="{myy}" r="66" fill="url(#rmg)"/><mask id="rmm"><rect x="{mxx-40}" y="{myy-40}" width="80" height="80" fill="#000"/><circle cx="{mxx}" cy="{myy}" r="21" fill="#fff"/><circle cx="{mxx+9}" cy="{myy-5}" r="19" fill="#000"/></mask>'
          f'<circle cx="{mxx}" cy="{myy}" r="21" fill="#f6e8c0" mask="url(#rmm)"/></g>')
    sx,sy=x+w*.5,y+h-100
    sun=f'<g style="{OP("sun",1)}"><circle cx="{sx}" cy="{sy}" r="130" fill="url(#rsg)"/><circle cx="{sx}" cy="{sy}" r="26" fill="#fff4cf"/></g>'
    clouds=''.join(f'<ellipse cx="{cx}" cy="{cy}" rx="{rx}" ry="{ry}" fill="{V("paper")}" opacity="{o}" filter="url(#hw-f-blur8)"/>' for cx,cy,rx,ry,o in [(x+70,y+r+40,70,10,.28),(x+170,y+r+90,60,8,.22),(x+110,y+r-20,50,7,.2)])
    glass=(f'<path d="M{x+w*.10},{y+h} L{x+w*.60},{y+r*.55} L{x+w*.76},{y+r*.55} L{x+w*.26},{y+h}Z" fill="#fff" opacity=".07"/>'
           f'<path d="M{x+w*.30},{y+h} L{x+w*.80},{y+r*.7} L{x+w*.84},{y+r*.7} L{x+w*.34},{y+h}Z" fill="#fff" opacity=".05"/>')
    defs=(f'<linearGradient id="rsk" x1="0" y1="0" x2="0" y2="1">'+''.join(f'<stop offset="{o}" style="stop-color:{V("sky"+str(i))}"/>' for i,o in enumerate([0,.45,.8,1]))+'</linearGradient>'
          f'<clipPath id="rwc"><path d="{path}"/></clipPath>'+rgb('rmg',[(0,'#cdb8ff',.5),(1,'#cdb8ff',0)])+rgb('rsg',[(0,'#fff0b0',.95),(.35,'#ffd27a',.4),(1,'#ffd27a',0)])
          +lg('rhz',0,0,0,1,[(0,V('haze'),0),(1,V('haze'),.55)])
          +lg('rrev',0,0,1,1,[(0,'#000',.55),(.12,'#000',0),(1,'#000',0)]))
    inner=f'<g clip-path="url(#rwc)"><rect x="{x-5}" y="{y-5}" width="{w+10}" height="{h+10}" fill="url(#rsk)"/><g style="{OP("stars",1)}">{stars}</g>{sun}{moon}{clouds}{hills}<g style="{OP("moon",1)}">{lights}</g>{glass}<path d="{path}" fill="url(#rrev)"/></g>'
    mull=(f'<g stroke="{NEAR}" stroke-width="5"><line x1="{x+r}" y1="{y}" x2="{x+r}" y2="{y+h}"/><line x1="{x}" y1="{y+r+36}" x2="{x+w}" y2="{y+r+36}"/><line x1="{x}" y1="{y+r+190}" x2="{x+w}" y2="{y+r+190}"/></g>'
          f'<g stroke="{HI}" stroke-width="1" opacity=".5"><line x1="{x+r-2.2}" y1="{y}" x2="{x+r-2.2}" y2="{y+h}"/><line x1="{x}" y1="{y+r+33.6}" x2="{x+w}" y2="{y+r+33.6}"/><line x1="{x}" y1="{y+r+187.6}" x2="{x+w}" y2="{y+r+187.6}"/></g>')
    # architrave (stone/wood surround) + frame bevel
    fr=(f'<path d="{path}" fill="none" stroke="{mx(V("stone_a"),NEAR,.3)}" stroke-width="30" opacity=".9"/>'
        f'<path d="{path}" fill="none" stroke="{V("stone_edge")}" stroke-width="1.6" opacity=".55" transform="translate(0 0)"/>'
        f'<path d="{path}" fill="none" stroke="{NEAR}" stroke-width="13"/><path d="{path}" fill="none" stroke="{HI}" stroke-width="1.4" opacity=".6"/>')
    arch_tex=f'<path d="{path}" fill="none" stroke="#fff" stroke-width="30" filter="url(#hw-f-stone)" style="mix-blend-mode:soft-light;opacity:.45"/>'
    # keystone
    ks=f'<path d="M{x+r-13},{y-28} h26 l-4,26 h-18z" fill="{mx(V("stone_a"),NEAR,.2)}"/><path d="M{x+r-13},{y-28} h26" stroke="{V("stone_edge")}" stroke-width="1.5" opacity=".8"/>'
    latch=f'<rect x="{x+r-9}" y="{y+r+30}" width="18" height="7" rx="2" fill="{mx(V("glow"),V("wood"),.4)}"/><rect x="{x+r-9}" y="{y+r+30}" width="18" height="1.6" fill="#fff" opacity=".5"/>'
    return f'<defs>{defs}</defs>{fr}{arch_tex}{ks}{inner}{mull}{latch}'

def curtain(x0,W,h):
    o=''; n=7; wcell=(W-x0)/n
    col=mx(V('seat'),NEAR,.45)
    o+=rr(x0,0,W-x0,h,col)
    for i in range(n):
        cx=x0+i*wcell
        o+=f'<rect x="{cx:.1f}" y="0" width="{wcell:.1f}" height="{h}" fill="url(#rfold)"/>'
    o+=rr(x0-3,0,W-x0+3,16,NEAR)+rr(x0-3,0,W-x0+3,1.5,HI,'opacity=".6"')
    o+=f'<path d="M{x0},{h*.62} q{(W-x0)*.5},26 {W-x0},0" stroke="{mx(V("glow"),V("wood"),.4)}" stroke-width="5" fill="none"/>'
    return f'<defs>{lg("rfold",0,0,1,0,[(0,"#000",.5),(.28,"#fff",.1),(.55,"#000",.0),(1,"#000",.55)])}</defs>'+o+f'<rect x="{x0}" y="0" width="{W-x0}" height="{h}" fill="#fff" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light;opacity:.5"/>'

def sill_and_seat(wx,wy,ww,wh,W,FY):
    o=rr(wx-44,wy+wh,W-wx+44,22,V('stone_a'))+texture(wx-44,wy+wh,W-wx+44,22,'stone','soft-light',.7)+rr(wx-44,wy+wh,W-wx+44,2.4,V('stone_edge'),'opacity=".9"')+rr(wx-44,wy+wh+22,W-wx+44,3,'#000','opacity=".35"')
    o+=rr(wx-30,wy+wh+22,W-wx+30,FY-wy-wh-22,mx(V('wall_b'),NEAR,.35))
    o+=rr(wx-30,FY-60,W-wx+30,60,V('seat'))+texture(wx-30,FY-60,W-wx+30,60,'linen','soft-light',.7)+rr(wx-30,FY-60,W-wx+30,3,'#fff','opacity=".2"')
    o+=''.join(f'<rect x="{wx-10+i*36}" y="{FY-60}" width="2" height="60" fill="#000" opacity=".22"/>' for i in range(11))
    o+=f'<rect x="{wx-30}" y="{FY-60}" width="{W-wx+30}" height="60" fill="url(#rseatsh)"/>'
    return f'<defs>{lg("rseatsh",0,0,0,1,[(0,"#000",0),(1,"#000",.45)])}</defs>'+o

# --------------------------------------------------------------- fireplace
def flame_layers(cx,by,s):
    f=[V(f'flame-{i}') for i in range(5)]
    def tear(cx,by,h,w,lean=0):
        tx=cx+lean
        return (f'M{tx:.1f},{by-h:.1f} C{tx+.12*w:.1f},{by-.66*h:.1f} {cx+.58*w:.1f},{by-.46*h:.1f} {cx+.5*w:.1f},{by-.2*h:.1f} C{cx+.46*w:.1f},{by+.03*h:.1f} {cx-.46*w:.1f},{by+.03*h:.1f} {cx-.5*w:.1f},{by-.2*h:.1f} C{cx-.58*w:.1f},{by-.46*h:.1f} {tx-.14*w:.1f},{by-.68*h:.1f} {tx:.1f},{by-h:.1f}Z')
    def L(h,w,lean,col,op=1,blur=0):
        fl=f' filter="url(#hw-f-blur{blur})"' if blur else ''
        return f'<path d="{tear(cx,by,h*s,w*s,lean*s/100)}" fill="{col}" opacity="{op}"{fl}/>'
    o=f'<g style="{SCREEN}">{L(1.0,.9,0,V("fg1"),.55,16)}{L(.8,.6,0,f[3],.5,8)}</g>'
    o+='<g filter="url(#hw-f-blur1)">'+L(1.0,.62,10,f[0],1)+L(.82,.5,-14,f[1],1)+L(.9,.46,4,f[2],1)+L(.7,.4,8,f[3],1)+L(.6,.36,-8,mx(f[3],f[2],.3),1)+L(.5,.28,2,f[4],1)+L(.34,.2,0,V('lamp-hi'),.95)+'</g>'
    return o

def fireplace(x,y,w,h,seed=3):
    rnd=random.Random(seed); cx=x+w/2; opw=w*.56; ox=cx-opw/2; r=opw/2
    top=y+28; floor=y+h; spring=top+120
    blocks=''; yy=top; row=0
    while yy<floor:
        bh=36; xx=x+(0 if row%2==0 else -34)
        while xx<x+w:
            bw=rnd.choice([58,70,82,92]); x0=max(x,xx); x1=min(x+w,xx+bw)
            if x1-x0>6:
                t=rnd.random(); col=mx(V('stone_a'),V('stone_b'),t*.8)
                blocks+=(rr(x0,yy,x1-x0-2,bh-2,col)+rr(x0,yy,x1-x0-2,1.6,V('stone_edge'),'opacity=".5"')+rr(x0,yy+bh-4,x1-x0-2,2,'#000','opacity=".22"')+rr(x0,yy,1.2,bh-2,V('stone_edge'),'opacity=".22"'))
            xx+=bw
        yy+=bh; row+=1
    arch=f'M{ox},{floor-24} V{spring} A{r},{r} 0 0 1 {ox+opw},{spring} V{floor-24}Z'
    inner=f'M{ox+14},{floor-24} V{spring} A{r-14},{r-14} 0 0 1 {ox+opw-14},{spring} V{floor-24}Z'
    d=(f'<defs>{lg("rfbx",0,0,0,1,[(0,"#050302",1),(.55,mx("#1a0b06",NEAR,.3),1),(1,mx(V("fg1"),"#000",.65),1)])}<clipPath id="rfc"><path d="{inner}"/></clipPath>'
       +rgu('rff',cx,floor-50,170,[(0,V('fg0'),.95),(.35,V('fg1'),.55),(1,V('fg1'),0)])+lg('rsl',0,0,1,0,[(0,'#000',.6),(1,'#000',0)])+lg('rsr',0,0,1,0,[(0,'#000',0),(1,'#000',.6)])
       +lg('rsoot',0,0,0,1,[(0,'#000',.85),(.5,'#000',.25),(1,'#000',0)])+'</defs>')
    o=d+rr(x,top,w,h-28,V('stone_b'))+blocks
    o+=texture(x,top,w,h-28,'stone','soft-light',.75)
    o+=f'<rect x="{x}" y="{top}" width="{ox-x}" height="{h-28}" fill="url(#rsl)"/><rect x="{ox+opw}" y="{top}" width="{x+w-ox-opw}" height="{h-28}" fill="url(#rsr)"/>'
    o+=f'<path d="M{ox-8},{floor-24} V{spring} A{r+8},{r+8} 0 0 1 {ox+opw+8},{spring} V{floor-24}" fill="none" stroke="{V("stone_edge")}" stroke-width="2.5" opacity=".55"/>'
    for i in range(1,9):
        a=math.pi+i*math.pi/9
        o+=f'<line x1="{cx+(r-2)*math.cos(a):.1f}" y1="{spring+(r-2)*math.sin(a):.1f}" x2="{cx+(r+16)*math.cos(a):.1f}" y2="{spring+(r+16)*math.sin(a):.1f}" stroke="{NEAR}" stroke-width="2.2" opacity=".7"/>'
    o+=f'<path d="M{cx-14},{spring-r-18} L{cx+14},{spring-r-18} L{cx+10},{spring-r+1} L{cx-10},{spring-r+1}Z" fill="{V("stone_edge")}" opacity=".7"/>'
    o+=f'<path d="{inner}" fill="url(#rfbx)"/>'
    # firebox interior
    o+=f'<g clip-path="url(#rfc)"><rect x="{ox}" y="{spring-r}" width="{opw}" height="{h}" fill="url(#rff)" style="{OP("fire",1)}"/>'
    o+='<g stroke="#000" stroke-width="1" opacity=".38">'+''.join(f'<line x1="{ox}" y1="{floor-24-i*28}" x2="{ox+opw}" y2="{floor-24-i*28}"/>' for i in range(1,8))+'</g>'
    o+=f'<rect x="{ox}" y="{spring-r}" width="{opw}" height="{r}" fill="url(#rsoot)"/>'
    by=floor-34
    # ash bed + embers
    o+=f'<ellipse cx="{cx}" cy="{by+14}" rx="{opw*.42}" ry="9" fill="#120a07"/>'
    # fire (flames + logs), opacity from --hw-fire
    fl=f'<g style="{OP("fire",1)}">'+flame_layers(cx-34,by,60*.62*1.9)+flame_layers(cx+36,by,60*.7*1.9)+flame_layers(cx,by,60*2.1)+'</g>'
    logs=''
    for (lx,ly,ang,lw,lh_) in [(cx,by-6,-4,150,19),(cx+2,by+5,5,140,17),(cx-10,by-14,10,92,14)]:
        logs+=(f'<g transform="rotate({ang} {lx} {ly})"><rect x="{lx-lw/2}" y="{ly}" width="{lw}" height="{lh_}" rx="{lh_/2}" fill="#1c0e08"/>'
               f'<rect x="{lx-lw/2}" y="{ly}" width="{lw}" height="{lh_}" rx="{lh_/2}" fill="#fff" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.5"/>'
               f'<rect x="{lx-lw/2+8}" y="{ly+lh_*.62}" width="{lw-16}" height="2.2" rx="1.1" fill="{V("fg1")}" style="{OP("fire",1)}" filter="url(#hw-f-blur1)"/>'
               f'<ellipse cx="{lx+lw/2-2}" cy="{ly+lh_/2}" rx="{lh_*.28}" ry="{lh_*.45}" fill="{mx(V("fg1"),"#000",.5)}"/></g>')
    emb=''.join(f'<circle cx="{cx+rnd.uniform(-60,60):.0f}" cy="{by+rnd.uniform(6,18):.0f}" r="{rnd.choice([1.6,2.2,3])}" fill="{V("fg0")}" opacity="{rnd.uniform(.5,1):.2f}"/>' for _ in range(22))
    o+=logs+f'<g style="{OP("fire",1)}"><g filter="url(#hw-f-blur1)" style="{SCREEN}">{emb}</g></g>'+fl+'</g>'
    # andirons + grate
    o+=rr(ox+6,floor-52,6,30,NEAR)+rr(ox+opw-12,floor-52,6,30,NEAR)+f'<circle cx="{ox+9}" cy="{floor-54}" r="4.5" fill="{NEAR}"/><circle cx="{ox+opw-9}" cy="{floor-54}" r="4.5" fill="{NEAR}"/>'
    o+=rr(ox+8,floor-52,2,28,HI,'opacity=".35"')
    # hearth slab + mantel with moulding
    sl=mx(V('stone_b'),NEAR,.3)
    o+=(rr(x-24,floor-26,w+48,13,mx(V('stone_a'),V('stone_b'),.35))+rr(x-24,floor-13,w+48,17,sl)+texture(x-24,floor-26,w+48,30,'stone','soft-light',.6)
        +rr(x-24,floor-26,w+48,2.4,V('stone_edge'),'opacity=".7"')+rr(x-24,floor-13.8,w+48,1.8,V('stone_edge'),'opacity=".95"')   # back edge + FRONT-EDGE HIGHLIGHT
        +f'<rect x="{x-24}" y="{floor-12}" width="{w+48}" height="16" fill="url(#hw-g-shade-down)" opacity=".5"/>'
        +rr(x-24,floor+3,w+48,1.4,'#000','opacity=".6"'))
    o+=rr(x-22,y,w+44,14,mx(V('wood'),NEAR,.3))+texture(x-22,y,w+44,14,'wood','soft-light',.7)+rr(x-22,y,w+44,2.2,HI,'opacity=".95"')
    o+=rr(x-12,y+14,w+24,10,mx(V('wood'),NEAR,.5))+rr(x-12,y+14,w+24,1.2,HI,'opacity=".5"')+rr(x-16,y+24,w+32,5,mx(V('wood'),NEAR,.4))+rr(x-16,y+29,w+32,3,'#000','opacity=".35"')
    # firelight rim on mantel underside
    o+=f'<rect x="{x-12}" y="{y+14}" width="{w+24}" height="10" fill="{V("fg0")}" style="{SCREEN};opacity:min(.5,calc(var(--hw-fire)*.35))"/>'
    return o, dict(cx=cx,floor=floor,spring=spring,r=r,ox=ox,opw=opw,mantel=y)

def mantel_items(x,y,w):
    n=NEAR; o=''
    rimc=f'stroke="{V("fg0")}" style="opacity:min(.8,calc(var(--hw-fire)*.55))"'
    o+=rr(x+16,y-6,22,6,n)+rr(x+25,y-34,4,28,n)+rr(x+20,y-58,14,24,mx(V('paper'),n,.25))+rr(x+20,y-58,3,24,'#fff','opacity=".3"')
    o+=f'<ellipse cx="{x+27}" cy="{y-66}" rx="3" ry="6" fill="{V("lamp-mid")}"/><circle cx="{x+27}" cy="{y-66}" r="34" fill="url(#rcg)" style="{SCREEN};opacity:min(1,calc(.35 + var(--hw-fire)*.5))"/>'
    o+=f'<path d="M{x+80},{y} C{x+66},{y-24} {x+74},{y-40} {x+80},{y-62} H{x+98} C{x+104},{y-40} {x+112},{y-24} {x+98},{y} Z" fill="{n}"/><path d="M{x+80},{y} C{x+66},{y-24} {x+74},{y-40} {x+80},{y-62}" fill="none" {rimc} stroke-width="1.4"/>'
    o+=f'<g transform="translate({x+w/2-34} {y-76})"><rect width="68" height="76" fill="{n}"/><rect x="5" y="5" width="58" height="66" fill="{mx(V("wall_b"),V("glow"),.12)}"/><circle cx="34" cy="38" r="17" fill="none" stroke="{V("glow")}" stroke-width="1.4" opacity=".75"/><circle cx="34" cy="38" r="8" fill="{V("glow")}" opacity=".7"/><path d="M34 14V62M10 38H58" stroke="{V("glow")}" stroke-width=".8" opacity=".5"/><rect x="5" y="5" width="58" height="66" fill="url(#rglass)"/></g>'
    o+=f'<path d="M{x+w-110},{y} C{x+w-118},{y-18} {x+w-96},{y-26} {x+w-96},{y-48} H{x+w-86} C{x+w-86},{y-26} {x+w-64},{y-18} {x+w-72},{y} Z" fill="{n}"/><path d="M{x+w-91},{y-48} C{x+w-110},{y-72} {x+w-122},{y-80} {x+w-126},{y-96}" stroke="{n}" stroke-width="2" fill="none"/><ellipse cx="{x+w-126}" cy="{y-98}" rx="6" ry="4" fill="{n}"/>'
    o+=f'<path d="M{x+w-110},{y} C{x+w-118},{y-18} {x+w-96},{y-26} {x+w-96},{y-48}" fill="none" {rimc} stroke-width="1.4"/>'
    return f'<defs>{lg("rglass",0,0,1,1,[(0,"#fff",.25),(.4,"#fff",0),(1,"#fff",.06)])}</defs>'+o

# --------------------------------------------------------------- lamp / desk / book / props
def lamp(x,y,s=1,face=36,u='r'):
    n=NEAR; br=mx(V('glow'),V('wood'),.55)
    p1=(x-14*s,y-92*s); p2=(x-52*s,y-150*s)
    body=f'''<g>
<ellipse cx="{x+4*s}" cy="{y+2*s}" rx="{44*s}" ry="{5*s}" fill="#000" opacity=".5" filter="url(#hw-f-blur4)"/>
<path d="M{x-34*s},{y} Q{x-30*s},{y-14*s} {x},{y-16*s} Q{x+30*s},{y-14*s} {x+34*s},{y}Z" fill="{br}"/><path d="M{x-34*s},{y} Q{x-30*s},{y-14*s} {x},{y-16*s}" stroke="#fff" stroke-width="{1.2*s}" fill="none" opacity=".55"/>
<rect x="{x-34*s}" y="{y-2*s}" width="{68*s}" height="{3*s}" fill="{n}" opacity=".5"/>
<path d="M{x},{y-14*s} L{p1[0]},{p1[1]}" stroke="{n}" stroke-width="{5*s}" stroke-linecap="round"/><path d="M{x-1.6*s},{y-14*s} L{p1[0]-1.6*s},{p1[1]}" stroke="{br}" stroke-width="{1.4*s}" opacity=".8"/>
<circle cx="{p1[0]}" cy="{p1[1]}" r="{6*s}" fill="{br}"/><circle cx="{p1[0]-1.5*s}" cy="{p1[1]-1.5*s}" r="{2*s}" fill="#fff" opacity=".6"/>
<path d="M{p1[0]},{p1[1]} L{p2[0]},{p2[1]}" stroke="{n}" stroke-width="{4.4*s}" stroke-linecap="round"/><path d="M{p1[0]-1.4*s},{p1[1]} L{p2[0]-1.4*s},{p2[1]}" stroke="{br}" stroke-width="{1.2*s}" opacity=".8"/>
<path d="M{p1[0]-6*s},{p1[1]-8*s} q{-6*s},{-12*s} {2*s},{-22*s}" stroke="{br}" stroke-width="{1.3*s}" fill="none" opacity=".7"/>
<g transform="translate({p2[0]} {p2[1]}) rotate({face})">
<path d="M{-48*s},{14*s} A{48*s},{36*s} 0 0 1 {48*s},{14*s}Z" fill="{mx(V('wood'),n,.3)}"/>
<path d="M{-48*s},{14*s} A{48*s},{36*s} 0 0 1 {48*s},{14*s}Z" fill="url(#rshade)"/>
<path d="M{-46*s},{12*s} A{46*s},{34*s} 0 0 1 {-6*s},{-21*s}" fill="none" stroke="{V('glow')}" stroke-width="{1.8*s}" opacity=".9"/>
<path d="M{-30*s},{-4*s} A{34*s},{22*s} 0 0 1 {-10*s},{-14*s}" fill="none" stroke="#fff" stroke-width="{1.2*s}" opacity=".5"/>
<ellipse cx="0" cy="{14*s}" rx="{48*s}" ry="{4.5*s}" fill="{V('lamp-hi')}" style="opacity:calc(.25 + .75*min(1,var(--hw-lamp)))"/>
<ellipse cx="0" cy="{16*s}" rx="{32*s}" ry="{4*s}" fill="#fff" filter="url(#hw-f-blur2)" style="{OP('lamp',.9)}"/>
<circle cx="0" cy="{8*s}" r="{7*s}" fill="{V('lamp-hi')}" style="opacity:calc(.35 + .65*min(1,var(--hw-lamp)))"/></g></g>'''
    light=f'''<g style="{SCREEN};{OP('lamp')}">
<g transform="translate({p2[0]} {p2[1]}) rotate({face})"><path d="M{-44*s},{16*s} L{44*s},{16*s} L{150*s},{300*s} L{-180*s},{300*s}Z" fill="url(#rcone)" filter="url(#hw-f-blur8)"/></g>
<circle cx="{p2[0]-8*s}" cy="{p2[1]+18*s}" r="{190*s}" fill="url(#rlg)"/><circle cx="{p2[0]}" cy="{p2[1]+8*s}" r="{44*s}" fill="url(#rlg2)"/></g>'''
    defs=(lg('rcone',0,0,0,1,[(0,V('lamp-hi'),.62),(.55,V('glow'),.2),(1,V('glow'),0)])+rgb('rlg',[(0,V('glow'),.55),(.4,V('glow'),.18),(1,V('glow'),0)])+rgb('rlg2',[(0,V('lamp-hi'),.9),(.3,V('lamp-mid'),.4),(1,V('lamp-mid'),0)])
          +lg('rshade',0,0,0,1,[(0,'#fff',.22),(.5,'#000',0),(1,'#000',.4)]))
    out=(f'<defs>{defs}</defs>'+body, light, p2)
    if u!='r':
        out=tuple(z.replace('rcone',u+'cone').replace('rlg2',u+'lg2').replace('rlg',u+'lg').replace('rshade',u+'shade') if isinstance(z,str) else z for z in out)
    return out

def desk(x0,x1,ytop,depth=52,body_to=900,fx=20):
    yb=ytop+depth
    o=f'<defs>{lg("rdt",0,0,0,1,[(0,mx(V("desk_top"),"#000",.35),1),(1,V("desk_top"),1)])}{lg("rdb",0,0,0,1,[(0,"#000",.5),(.35,"#000",0),(1,"#000",.3)])}</defs>'
    o+=f'<polygon points="{x0+fx},{ytop} {x1-fx},{ytop} {x1},{yb} {x0},{yb}" fill="url(#rdt)"/>'
    o+=f'<polygon points="{x0+fx},{ytop} {x1-fx},{ytop} {x1},{yb} {x0},{yb}" fill="#fff" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.6"/>'
    o+=f'<polygon points="{x0+fx},{ytop} {x1-fx},{ytop} {x1-fx-3},{ytop+3} {x0+fx+3},{ytop+3}" fill="{HI}" opacity=".3"/>'
    o+=rr(x0,yb,x1-x0,20,mx(V('desk_top'),'#000',.5))+texture(x0,yb,x1-x0,20,'wood','soft-light',.7)+rr(x0,yb,x1-x0,2,HI,'opacity=".9"')+rr(x0,yb+17,x1-x0,3,'#000','opacity=".3"')
    o+=rr(x0+16,yb+20,x1-x0-32,body_to-yb-20,V('desk_body'))+f'<rect x="{x0+16}" y="{yb+20}" width="{x1-x0-32}" height="{body_to-yb-20}" fill="url(#rdb)"/>'
    o+=texture(x0+16,yb+20,x1-x0-32,body_to-yb-20,'wood','soft-light',.5)
    o+=f'<rect x="{x0+30}" y="{yb+40}" width="{x1-x0-60}" height="{body_to-yb-60}" fill="none" stroke="{HI}" stroke-width="1" opacity=".18"/>'+rr(x0+30,yb+40,x1-x0-60,1.5,HI,'opacity=".3"')
    return o,yb

def open_book(cx,y,s=1):
    p=V('paper')
    ln=''
    for side in (-1,1):
        for i in range(8):
            t=(i+1)/9; xa=cx+side*6*s; xb=cx+side*(70*s)
            ln+=f'<line x1="{xa:.1f}" y1="{y-(26*t+2)*s:.1f}" x2="{xb:.1f}" y2="{y-(26*t+8)*s:.1f}" stroke="{mx(V("desk_front"),"#000",.2)}" stroke-width="{.8*s}" opacity=".42"/>'
    pages=''.join(f'<line x1="{cx-80*s}" y1="{y-6*s+k*.9*s}" x2="{cx}" y2="{y+2*s+k*.9*s}" stroke="{mx(p,"#000",.3)}" stroke-width=".6" opacity=".6"/><line x1="{cx+80*s}" y1="{y-6*s+k*.9*s}" x2="{cx}" y2="{y+2*s+k*.9*s}" stroke="{mx(p,"#000",.3)}" stroke-width=".6" opacity=".6"/>' for k in range(3))
    return f'''<g><defs>{lg("rpg",0,0,1,0,[(0,V("desk_front"),.5),(.7,"#ffe9bd",0),(1,"#fff",0)])}{lg("rpg2",0,0,1,0,[(0,"#fff",0),(.35,"#ffe9bd",0),(1,V("desk_front"),.45)])}</defs>
<ellipse cx="{cx}" cy="{y+5*s}" rx="{94*s}" ry="{9*s}" fill="#000" opacity=".5" filter="url(#hw-f-blur4)"/>
<polygon points="{cx-84*s},{y-5*s} {cx},{y+4*s} {cx+84*s},{y-5*s} {cx+84*s},{y-1*s} {cx},{y+8*s} {cx-84*s},{y-1*s}" fill="{mx(V('seat'),NEAR,.4)}"/>
{pages}
<polygon points="{cx-80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx-76*s},{y-34*s}" fill="{p}"/>
<polygon points="{cx+80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx+76*s},{y-34*s}" fill="{mx(p,V('glow'),.22)}"/>
{ln}
<polygon points="{cx-80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx-76*s},{y-34*s}" fill="url(#rpg)"/>
<polygon points="{cx+80*s},{y-6*s} {cx},{y+2*s} {cx},{y-26*s} {cx+76*s},{y-34*s}" fill="url(#rpg2)"/>
<line x1="{cx}" y1="{y+2*s}" x2="{cx}" y2="{y-26*s}" stroke="{V('desk_front')}" stroke-width="{1.4*s}" opacity=".7"/>
<line x1="{cx-76*s}" y1="{y-34*s}" x2="{cx}" y2="{y-26*s}" stroke="#fff" stroke-width="{1*s}" opacity=".6"/><line x1="{cx+76*s}" y1="{y-34*s}" x2="{cx}" y2="{y-26*s}" stroke="#fff" stroke-width="{1*s}" opacity=".6"/>
<path d="M{cx+30*s},{y-27*s} q{6*s},{14*s} {2*s},{30*s}" stroke="{V('accent')}" stroke-width="{2*s}" fill="none" opacity=".9"/></g>'''

def plant(x,y,s=1):
    n=NEAR; o=f'<g transform="translate({x} {y}) scale({s})">'
    for a,L,w in [(-62,230,26),(-38,290,30),(-14,330,32),(10,310,32),(34,270,30),(58,220,26),(-82,150,20),(80,160,20)]:
        o+=f'<g transform="rotate({a})"><path d="M0 0 C{-w} {-L*.3} {-w*.8} {-L*.8} 0 {-L} C{w*.8} {-L*.8} {w} {-L*.3} 0 0Z" fill="{n}"/><path d="M0 -6 V{-L*.9}" stroke="{mx(n,V("shaft_col"),.25)}" stroke-width="1.4" opacity=".65"/><path d="M0 0 C{-w} {-L*.3} {-w*.8} {-L*.8} 0 {-L}" fill="none" stroke="{V("shaft_col")}" stroke-width="1.6" opacity=".4"/></g>'
    o+=f'<path d="M-52 -4 H52 L40 96 H-40Z" fill="{n}" transform="translate(0 -4)"/><rect x="-54" y="-10" width="108" height="8" fill="{n}"/><rect x="-54" y="-10" width="108" height="1.6" fill="{HI}" opacity=".5"/></g>'
    return o

def hourglass_svg(x,y,s=1,shadow=True):
    gl=f'<ellipse cx="0" cy="-52" rx="46" ry="62" fill="url(#rhg)" style="{SCREEN};{OP("lamp",1,1)}"/>'
    p=V('paper'); g1=mx(V('glow'),'#fff',.2); g2=mx(V('glow'),V('wood'),.45)
    return f'''<g transform="translate({x} {y}) scale({s})"><defs>{rgu('rhg',0,-52,60,[(0,V('glow'),.45),(1,V('glow'),0)])}{lg('rhs',0,0,0,1,[(0,g1,1),(1,g2,1)])}</defs>{gl}
{'<ellipse cx="0" cy="1" rx="32" ry="4" fill="#000" opacity=".5" filter="url(#hw-f-blur2)"/>' if shadow else ''}
<path d="M-20,-92 H20 C20,-62 3,-54 3,-48 C3,-42 20,-34 20,-8 H-20 C-20,-34 -3,-42 -3,-48 C-3,-54 -20,-62 -20,-92Z" fill="{p}" opacity=".14"/>
<path d="M-17,-18 C-14,-26 -8,-30 0,-31 C8,-30 14,-26 17,-18 Z" fill="url(#rhs)"/><path d="M-12,-84 H12 C11,-74 6,-66 2,-60 H-2 C-6,-66 -11,-74 -12,-84Z" fill="url(#rhs)" opacity=".9"/>
<line x1="0" y1="-60" x2="0" y2="-30" stroke="{g1}" stroke-width="1.3"/>
<path d="M-20,-92 H20 C20,-62 3,-54 3,-48 C3,-42 20,-34 20,-8 H-20 C-20,-34 -3,-42 -3,-48 C-3,-54 -20,-62 -20,-92Z" fill="none" stroke="{p}" stroke-width="1.6" opacity=".75"/>
<path d="M-17,-90 C-17,-64 -2,-56 -2,-48" fill="none" stroke="#fff" stroke-width="1.2" opacity=".6"/>
<rect x="-28" y="-100" width="56" height="9" rx="2" fill="{NEAR}"/><rect x="-28" y="-100" width="56" height="1.6" fill="{HI}" opacity=".7"/>
<path d="M-31,-9 H31 V-1 C31,4 -31,4 -31,-1 Z" fill="{NEAR}"/><path d="M-31,-9 H31 V-1 C31,4 -31,4 -31,-1 Z" fill="url(#hw-g-shade-down)" opacity=".55"/>
<ellipse cx="0" cy="-9" rx="31" ry="3.4" fill="{mx(V('wood'),NEAR,.25)}"/><ellipse cx="0" cy="-9.4" rx="31" ry="3.4" fill="none" stroke="{HI}" stroke-width="1.1" opacity=".6"/>
<path d="M-30.4,-1.2 C-30,3.6 30,3.6 30.4,-1.2" fill="none" stroke="#000" stroke-width="1.5" opacity=".85"/>
<line x1="-24" y1="-91" x2="-24" y2="-10" stroke="{NEAR}" stroke-width="3"/><line x1="24" y1="-91" x2="24" y2="-10" stroke="{NEAR}" stroke-width="3"/></g>'''

def floorboards(vx,W,H,FY,n=18):
    o=f'<g opacity=".5" stroke="{NEAR}" stroke-width="1.4">'
    for i in range(-n,n+1):
        x=vx+i*(W/n*.55); x0=vx+(x-vx)*.38; o+=f'<line x1="{x0:.0f}" y1="{FY}" x2="{x:.0f}" y2="{H}"/>'
    return o+'</g>'
def rug(cx,cy,rx,ry):
    o=f'<ellipse cx="{cx}" cy="{cy}" rx="{rx}" ry="{ry}" fill="{mx(V("floor_a"),V("fg1"),.4)}"/>'
    for i,(f,c) in enumerate([(.92,V('glow')),(.8,V('fg1')),(.62,V('glow')),(.4,V('fg1'))]):
        o+=f'<ellipse cx="{cx}" cy="{cy}" rx="{rx*f}" ry="{ry*f}" fill="none" stroke="{c}" stroke-width="{2.2 if i%2==0 else 1.2}" opacity=".45"/>'
    for k in range(20):
        a=k/20*2*math.pi; o+=f'<path d="M{cx+rx*.93*math.cos(a):.0f} {cy+ry*.93*math.sin(a):.0f} L{cx+rx*.8*math.cos(a+.06):.0f} {cy+ry*.8*math.sin(a+.06):.0f}" stroke="{V("glow")}" stroke-width="1.5" opacity=".4"/>'
    return o+texture(cx-rx,cy-ry,2*rx,2*ry,'linen','soft-light',.6)

def motes(box,n,seed,r_choices=(.8,1,1.4,1.9)):
    q=random.Random(seed); x0,x1,y0,y1=box
    return f'<g style="{SCREEN};{OP("motes",1)}"><g filter="url(#hw-f-blur1)">'+''.join(f'<circle cx="{q.uniform(x0,x1):.0f}" cy="{q.uniform(y0,y1):.0f}" r="{q.choice(r_choices)}" fill="{V("lamp-hi")}" opacity="{q.uniform(.3,.9):.2f}"/>' for _ in range(n))+'</g></g>'

# --------------------------------------------------------------- the desktop scene

def reflect(uid,x0,x1,base,inner,depth=8,op=.16):
    """faint mirrored copy of `inner` under its base line, clipped to the sill-top band"""
    return (f'<defs><clipPath id="{uid}"><rect x="{x0}" y="{base}" width="{x1-x0}" height="{depth}"/></clipPath>{lg(uid+"g",0,0,0,1,[(0,"#fff",1),(1,"#fff",0)])}<mask id="{uid}m"><rect x="{x0}" y="{base}" width="{x1-x0}" height="{depth}" fill="url(#{uid}g)"/></mask></defs>'
            f'<g clip-path="url(#{uid})"><g mask="url(#{uid}m)" opacity="{op}"><g transform="translate(0 {2*base}) scale(1 -1)">{inner}</g></g></g>')
def contact(cx,base,rx,ry=None):
    """AO line + soft shadow for an object whose base sits on a horizontal surface at y=base (one filter ref)"""
    ry=ry or max(2,rx*.12)
    return (f'<g filter="url(#hw-f-blur2)"><ellipse cx="{cx}" cy="{base+ry*.9:.1f}" rx="{rx*1.25:.1f}" ry="{ry*1.7:.1f}" fill="#000" opacity=".3"/>'
            f'<ellipse cx="{cx}" cy="{base+.4:.1f}" rx="{rx:.1f}" ry="{ry*.55:.1f}" fill="#000" opacity=".62"/></g>')

def incense_svg(x,y,s=1,smoke=True):
    tipg=f'<defs><radialGradient id="hw-g-tip"><stop offset="0" stop-color="{V("fg0")}" stop-opacity="1"/><stop offset="1" stop-color="{V("fg0")}" stop-opacity="0"/></radialGradient></defs>'
    """incense: small ceramic dish with sand, one stick leaning, ember tip, thin static smoke wisp. origin = base of dish on the surface"""
    dish=mx(V('stone_b'),NEAR,.25); rim=mx(V('wood_hi'),V('paper'),.25); sand=mx(V('stone_edge'),V('paper'),.35)
    tipx,tipy=15,-46
    o=tipg+f'<g transform="translate({x} {y}) scale({s})">'
    o+=f'<path d="M-19 -6 C-19 0 -12 0 0 0 C12 0 19 0 19 -6 Z" fill="{dish}"/><path d="M-19 -6 C-19 0 -12 0 0 0 C12 0 19 0 19 -6 Z" fill="url(#hw-g-shade-down)" opacity=".5"/>'
    o+=f'<ellipse cx="0" cy="-6" rx="19" ry="3.2" fill="{rim}"/><ellipse cx="0" cy="-6.3" rx="16" ry="2.2" fill="{sand}"/>'
    o+=f'<path d="M-2 -6.6 L{tipx} {tipy}" stroke="{mx(V("wood"),NEAR,.35)}" stroke-width="1.5" stroke-linecap="round"/><path d="M{tipx-1.5} {tipy+4} L{tipx} {tipy}" stroke="{mx(V("glow"),"#fff",.1)}" stroke-width="1.5" stroke-linecap="round" opacity=".55"/>'
    o+=f'<circle cx="{tipx}" cy="{tipy}" r="1.5" fill="{V("fg0")}"/><circle cx="{tipx}" cy="{tipy}" r="4.5" fill="url(#hw-g-tip)" opacity=".5"/>'
    if smoke:
        w1=f'M{tipx} {tipy-1} C{tipx-9} {tipy-18} {tipx+8} {tipy-32} {tipx-1} {tipy-50} C{tipx-8} {tipy-64} {tipx+7} {tipy-76} {tipx+1} {tipy-92}'
        w2=f'M{tipx} {tipy-1} C{tipx+7} {tipy-14} {tipx-6} {tipy-30} {tipx+3} {tipy-44} C{tipx+9} {tipy-56} {tipx-2} {tipy-66} {tipx+4} {tipy-78}'
        o+=(f'<g filter="url(#hw-f-blur1)" fill="none" stroke-linecap="round">'
            f'<g style="opacity:calc(var(--hw-sun)*.5)" stroke="{mx(V("wood"),NEAR,.4)}"><path d="{w1}" stroke-width="2.4"/><path d="{w2}" stroke-width="1.4" opacity=".6"/></g>'
            f'<g style="opacity:calc((1 - var(--hw-sun))*.5)" stroke="{V("paper")}"><path d="{w1}" stroke-width="2.4"/><path d="{w2}" stroke-width="1.4" opacity=".6"/></g></g>')
    return o+'</g>'

def sill_props(wx_hg,base,hg_markup,inc_x,inc_s,t,uid='sl'):
    """hourglass + incense standing on the sill top surface (y=base)"""
    o=contact(wx_hg,base,34,4.4)+hg_markup
    o+=reflect(uid+'h',wx_hg-40,wx_hg+40,base,hg_markup,depth=t/2-1)
    ic=incense_svg(inc_x,base,inc_s,smoke=False)
    o+=contact(inc_x,base,19*inc_s+2,2.6)+incense_svg(inc_x,base,inc_s)+reflect(uid+'p',inc_x-30,inc_x+30,base,ic,depth=t/2-1,op=.14)
    return o

def corner_plant(x,base,s=.42):
    """floor plant on a low wooden stand tucked into the right-hand corner (against the curtain wall), with wall + floor contact shadows"""
    st=26; wood=mx(V('wood'),NEAR,.45); n=NEAR
    o=f'<ellipse cx="{x+6}" cy="{base-70}" rx="{70*s*1.6:.0f}" ry="{190*s:.0f}" fill="#000" opacity=".22" filter="url(#hw-f-blur16)"/>'      # shadow thrown on the wall/curtain behind
    o+=contact(x,base,34,3.6)
    pw=62*s*1.2
    o+=(f'<rect x="{x-pw/2+3}" y="{base-st+5}" width="3.4" height="{st-5}" fill="{wood}"/><rect x="{x+pw/2-6.4}" y="{base-st+5}" width="3.4" height="{st-5}" fill="{wood}"/>'
        f'<rect x="{x-pw/2}" y="{base-st}" width="{pw}" height="5" rx="1.5" fill="{wood}"/><rect x="{x-pw/2}" y="{base-st}" width="{pw}" height="1.2" fill="{HI}" opacity=".55"/>'
        f'<rect x="{x-pw/2+6}" y="{base-14}" width="{pw-12}" height="2.4" fill="{wood}"/>')
    o+=plant(x,base-st-92*s,s)
    return o

def _g(layer, inner, box=None):
    """One kit layer. `box` is the busy-art rect text must stay clear of, in scene pixels."""
    attr=''
    if box:
        x,y,w,h=box
        attr=f' data-hw-box="{int(x)},{int(y)},{int(w)},{int(h)}"'
    return f'<g data-hw-layer="{layer}"{attr}>{inner}</g>'

def _svg_doc(inner, W, H):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}" aria-hidden="true">{inner}</svg>')

def _scene_doc(inner, W, H, defs='', ratio=''):
    extra=f' preserveAspectRatio="{ratio}"' if ratio else ''
    return (f'<svg class="hw-scene" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}"{extra} '
            f'style="position:absolute;inset:0" aria-hidden="true"><defs>{defs}</defs>{inner}</svg>')

def _pin(inner, x_pct):
    """Keep a prop's aspect when the scene viewBox is stretched. Origin is a viewBox percentage."""
    return f'<g class="hw-room-pin" style="--hw-pin-x:{x_pct:.4f}%;--hw-pin-y:50%">{inner}</g>'

def _rect(i,x,y,w,h):
    return {'id':i,'x':int(x),'y':int(y),'w':int(w),'h':int(h)}

# Busy rects are the objects text must not cover (S1.9): window glass, hourglass, lamp shade, firebox.
# Spills and glows stay out of this set — the plaque sits in the lamp's cone, on the desk.
DESKTOP_BUSY={
    'window':(1146,150,236,425),
    'hourglass':(1150,472,92,124),   # glass + glow at (1196, sill 586)
    'lamp':(864,434,120,100),         # shade only, lamp(976,634)
    'fire':(129,419,202,341),         # firebox interior, fireplace(50,372,360,388)
}
PHONE_BUSY={
    'window':(208,330,164,210),
    'hourglass':(215,467,66,88),      # scale .7 on the lowered sill
    'lamp':(228,472,70,70),           # shade only, lamp(300,638,.72)
}

# Text boxes from the Home v2 mockup (build_home_v2.py / build_phone.py). Phone window sits below them.
RESERVED={
    'scene-home':[
        _rect('nav',40,20,1360,62),
        _rect('greet',62,116,470,150),
        _rect('prompt',898,118,232,220),
        _rect('plaque',508,700,580,134),
        _rect('streak',62,778,330,100),
    ],
    'scene-home-phone':[
        _rect('nav',14,12,362,50),
        _rect('greet',22,92,300,120),
        _rect('streak',22,222,250,90),
        _rect('plaque',14,690,362,118),
    ],
}
BUSY={
    'scene-home':[_rect(k,*v) for k,v in DESKTOP_BUSY.items()],
    'scene-home-phone':[_rect(k,*v) for k,v in PHONE_BUSY.items()],
}

def _paint(frags):
    return ''.join(_g(name, inner, box) for name, inner, box in frags)

def desktop_fragments(W=1440,H=900,props='svg',prop_href=None,pins=False):
    """Home layers in paint order. Two fragments can share a name when a prop is split around another.

    pins wraps side and desk props so a wider banner can stretch wall and floor
    without squashing the fireplace, shelf, desk, or window.
    """
    FY=690
    wx,wy,ww,wh=DESKTOP_BUSY['window']
    wall=(f'<defs>{lg("rwl",0,0,0,1,[(0,V("wall_a"),1),(1,V("wall_b"),1)])}<pattern id="rpat" width="56" height="56" patternUnits="userSpaceOnUse"><g fill="none" stroke="{V("pat")}" stroke-width="1" style="opacity:var(--hw-pat-o)"><path d="M28 2 L54 28 L28 54 L2 28Z"/><circle cx="28" cy="28" r="2" fill="{V("pat")}"/><path d="M0 0 L8 0 M0 0 L0 8 M56 0 L48 0 M56 0 L56 8 M0 56 L8 56 M0 56 L0 48 M56 56 L48 56 M56 56 L56 48"/></g></pattern></defs>'
          +rr(0,0,W,H,'url(#rwl)')+rr(0,0,W,FY,'url(#rpat)')+texture(0,0,W,FY,'plaster','soft-light',.5)
          +rr(0,FY-18,W,18,mx(V('wall_b'),NEAR,.35))+rr(0,FY-18,W,1.5,HI,'opacity=".35"'))
    # floor detail (grid, wood grain, rug) is drawn BEFORE every object that stands on it
    floor=(f'<defs>{lg("rfl",0,0,0,1,[(0,V("floor_a"),1),(1,V("floor_b"),1)])}</defs>'
           +rr(0,FY,W,H-FY,'url(#rfl)')
           +floorboards(720,W,H,FY)+texture(0,FY,W,H-FY,'wood','soft-light',.45))
    rug_markup=rug(262,842,330,66)
    floor+=_pin(rug_markup,0) if pins else rug_markup
    sh=(f'<defs>{lg("rshf",0,0,1,1,[(0,V("shaft_col"),.42),(.6,V("shaft_col"),.14),(1,V("shaft_col"),0)])}<clipPath id="rshc"><rect width="{W}" height="{FY+120}"/></clipPath></defs>'
        f'<g clip-path="url(#rshc)">'
        f'<g style="{SCREEN};opacity:min(1,var(--hw-shaft-s))"><polygon points="{wx+10},{wy+170} {wx+ww-10},{wy+80} {wx-170},{FY+120} {wx-440},{FY+120}" fill="url(#rshf)" filter="url(#hw-f-blur16)"/><polygon points="{wx+60},{wy+210} {wx+150},{wy+170} {wx-60},{FY+90} {wx-190},{FY+110}" fill="url(#rshf)" opacity=".7" filter="url(#hw-f-blur8)"/></g>'
        f'<g style="opacity:min(1,var(--hw-shaft-n))"><polygon points="{wx+10},{wy+190} {wx+ww-10},{wy+90} {wx-120},{FY+100} {wx-470},{FY+100}" fill="url(#rshf2)" filter="url(#hw-f-blur30)"/></g></g>'
        f'<defs>{lg("rshf2",1,0,0,1,[(0,"#fffbe6",.8),(.7,"#fff2c0",.25),(1,"#fff2c0",0)])}</defs>')
    window_layer=window(wx,wy,ww,wh)+sh+sill_and_seat(wx,wy,ww,wh,W,FY)
    shelf=bookcase(548,108,330,582,6,2,11)+f'<defs>{lg("rshd",0,0,1,0,[(0,"#000",.5),(1,"#000",0)])}</defs><rect x="534" y="84" width="358" height="606" fill="url(#rshd)"/>'
    fp,fi=fireplace(50,372,360,388)
    fire_prop=(fp+mantel_items(50,372,360)
          +f'<ellipse cx="{fi["cx"]}" cy="{fi["floor"]+9}" rx="{360/2+34}" ry="9" fill="#000" opacity=".55" filter="url(#hw-f-blur4)"/>')
    fire_haze=(f'<defs>{lg("rhz",0,0,0,1,[(0,V("haze"),0),(.7,V("haze"),1),(1,V("haze"),.6)])}</defs>'
               f'<rect x="0" y="260" width="{W}" height="{FY-260}" fill="url(#rhz)" style="opacity:calc(var(--hw-haze-o)*.55)"/>')
    fire=(_pin(fire_prop,0) if pins else fire_prop)+fire_haze
    base=wy+wh+11
    hg=hourglass_svg(1196,base,1.0,shadow=False)   # pure SVG (Blender hourglass dropped, Tre Oct 11)
    hour=sill_props(1196,base,hg,1282,1.0,22)
    d,yb=desk(480,1100,600,52,H)
    desk_body=(f'<ellipse cx="800" cy="{FY+40}" rx="420" ry="26" fill="#000" opacity=".55" filter="url(#hw-f-blur16)"/>'
               +d
               +f'<ellipse cx="620" cy="640" rx="86" ry="8" fill="#000" opacity=".6" filter="url(#hw-f-blur4)"/>'
               +open_book(812,640,1.0))
    lb,ll,hd=lamp(976,634,1.0,36)
    if props=='blender':
        bw_,bh_=BOOKSTACK_RASTER['w'],BOOKSTACK_RASTER['h']
        stack=f'<ellipse cx="1050" cy="637" rx="46" ry="4.5" fill="#000" opacity=".55" filter="url(#hw-f-blur4)"/><image href="{prop_href}bookstack.webp" x="{BOOKSTACK_RASTER["x"]}" y="{BOOKSTACK_RASTER["y"]}" width="{bw_}" height="{bh_}" style="filter:var(--hw-prop-filter)" data-hw-prop="blender"/>'
    elif props=='slot':
        # Books are the HTML prop (partials/prop-bookstack.svg or the raster picture). Shadow stays here.
        stack=f'<ellipse cx="1050" cy="636" rx="42" ry="4" fill="#000" opacity=".5" filter="url(#hw-f-blur4)"/>'
    else:
        stack=f'<ellipse cx="1050" cy="636" rx="42" ry="4" fill="#000" opacity=".5" filter="url(#hw-f-blur4)"/>'+flat_stack(BOOKSTACK_CX,BOOKSTACK_Y,BOOKSTACK_W)
    # One screen group for the pools and one for the edge spills, same as the pre-split scene.
    # Splitting those parents would blend each glow with the room separately.
    fire_glow=f'<g style="{OP("fire",1)}"><ellipse cx="{fi["cx"]}" cy="640" rx="560" ry="420" fill="url(#rfgl)"/><ellipse cx="{fi["cx"]}" cy="835" rx="360" ry="70" fill="url(#rfgl)"/></g>'
    lamp_glow=f'<g style="{OP("lamp",1)}"><ellipse cx="870" cy="330" rx="520" ry="420" fill="url(#rwlg)"/><ellipse cx="830" cy="628" rx="200" ry="22" fill="url(#rpool)"/><ellipse cx="1000" cy="610" rx="110" ry="12" fill="url(#rpool)"/></g>'
    cone=ll
    if pins:
        center=817/W*100
        fire_glow=_pin(fire_glow,0)
        lamp_glow=_pin(lamp_glow,center)
        cone=_pin(cone,center)
        window_layer=_pin(window_layer,100)
        shelf=_pin(shelf,center)
        hour=_pin(hour,100)
        desk_body=_pin(desk_body,center)
        lb=_pin(lb,center)
        stack=_pin(stack,center)
    pools=(f'<defs>{rgb("rpool",[(0,V("lamp-mid"),.6),(1,V("lamp-mid"),0)])}{rgb("rfgl",[(0,V("fg0"),.42),(.35,V("fg1"),.2),(1,V("fg1"),0)])}{rgb("rwlg",[(0,V("glow"),.34),(.5,V("glow"),.1),(1,V("glow"),0)])}</defs>'
           f'<g style="{SCREEN}">{fire_glow}{lamp_glow}</g>'
           +cone)
    edges=(f'<defs>{rgb("rfs",[(0,V("fg0"),.32),(1,V("fg0"),0)])}{rgb("rls",[(0,V("glow"),.34),(1,V("glow"),0)])}</defs><g style="{SCREEN}">'
           f'<ellipse cx="548" cy="400" rx="120" ry="300" fill="url(#rfs)" style="{OP("fire",.9)}"/><ellipse cx="878" cy="400" rx="110" ry="280" fill="url(#rls)" style="{OP("lamp",.6)}"/></g>')
    q=random.Random(9)
    em=''.join(f'<circle cx="{fi["cx"]+q.uniform(-90,90)*(1+i/30):.0f}" cy="{fi["floor"]-80-q.uniform(0,300):.0f}" r="{q.choice([1.1,1.5,2,2.6])}" fill="{V("ember-dot")}" opacity="{q.uniform(.4,.95):.2f}"/>' for i in range(18))
    dust=(motes((wx-420,wx-30,wy+200,FY+60),46,3)+motes((760,985,470,615),26,8,(.7,1,1.3))
          +f'<g style="{SCREEN};{OP("fire",1)}"><g filter="url(#hw-f-blur1)">{em}</g></g>')
    day=f'<defs>{lg("rday",1,0,0,1,[(0,"#fff2c0",.5),(1,"#fff2c0",0)])}</defs><rect width="{W}" height="{H}" fill="url(#rday)" style="mix-blend-mode:soft-light;{OP("sun",1)}"/>'
    edge=curtain(W-70,W,FY)+corner_plant(1360,726,.4)
    if pins:
        edge=_pin(edge,100)
    rest=(edge
          +f'<defs><radialGradient id="rvg" cx=".5" cy=".46" r=".78"><stop offset=".45" stop-color="#000" stop-opacity="0"/><stop offset="1" style="stop-color:{V("vig-col")}"/></radialGradient>{lg("rtf",0,0,0,1,[(0,V("topf-col"),1),(1,V("topf-col"),0)])}</defs><rect width="{W}" height="{H}" fill="url(#rvg)" style="opacity:var(--hw-vig-o)"/><rect width="{W}" height="170" fill="url(#rtf)" style="opacity:var(--hw-topf-o)"/>'
          +f'<rect width="{W}" height="{H}" fill="#0a1030" style="mix-blend-mode:multiply;opacity:calc(var(--hw-stars)*.1)"/>')
    frags=[
        ('wall',wall,None),
        ('floor',floor,None),
        ('window',window_layer,DESKTOP_BUSY['window']),
        ('shelf',shelf,None),
        ('fire',fire,DESKTOP_BUSY['fire']),
        ('hourglass',hour,DESKTOP_BUSY['hourglass']),
        ('desk',desk_body,None),
        ('lamp',lb,DESKTOP_BUSY['lamp']),
        ('desk',stack,None),
        ('lamp',pools,None),
        ('lamp',edges,None),
        ('foreground',day,None),
        ('dust',dust,None),
        ('foreground',rest,None),
    ]
    return frags, fi

def desktop_scene(W=1440,H=900,props='svg',prop_href=None):
    frags,fi=desktop_fragments(W,H,props,prop_href,pins=True)
    return _scene_doc(_paint(frags), W, H, BC_DEFS(), ratio='none'), fi

def phone_fragments(W=390,H=844,props='svg'):
    """Same layer names as the desktop kit, placed for 390 rather than cropped. props is accepted so callers match desktop_scene."""
    del props
    FY=620
    wx,wy,ww,wh=PHONE_BUSY['window']
    wall=(f'<defs>{lg("rwl",0,0,0,1,[(0,V("wall_a"),1),(1,V("wall_b"),1)])}<pattern id="rpat" width="48" height="48" patternUnits="userSpaceOnUse"><g fill="none" stroke="{V("pat")}" stroke-width="1" style="opacity:var(--hw-pat-o)"><path d="M24 2 L46 24 L24 46 L2 24Z"/><circle cx="24" cy="24" r="2" fill="{V("pat")}"/></g></pattern></defs>'
          +rr(0,0,W,H,'url(#rwl)')+rr(0,0,W,FY+40,'url(#rpat)')+texture(0,0,W,FY+40,'plaster','soft-light',.5))
    window_layer=(window(wx,wy,ww,wh)
        +(f'<defs>{lg("rshf",0,0,1,1,[(0,V("shaft_col"),.42),(.6,V("shaft_col"),.14),(1,V("shaft_col"),0)])}<clipPath id="rshc"><rect width="{W}" height="{FY+40}"/></clipPath>{lg("rshf2",1,0,0,1,[(0,"#fffbe6",.8),(.7,"#fff2c0",.25),(1,"#fff2c0",0)])}</defs><g clip-path="url(#rshc)">'
          f'<g style="{SCREEN};opacity:min(1,var(--hw-shaft-s))"><polygon points="{wx+8},{wy+120} {wx+ww-8},{wy+60} {wx-70},{FY+40} {wx-210},{FY+40}" fill="url(#rshf)" filter="url(#hw-f-blur16)"/></g>'
          f'<g style="opacity:min(1,var(--hw-shaft-n))"><polygon points="{wx+8},{wy+130} {wx+ww-8},{wy+70} {wx-50},{FY+30} {wx-230},{FY+30}" fill="url(#rshf2)" filter="url(#hw-f-blur30)"/></g></g>')
        +rr(wx-24,wy+wh,W-wx+24,14,V('stone_a'))+texture(wx-24,wy+wh,W-wx+24,14,'stone','soft-light',.7)+rr(wx-24,wy+wh,W-wx+24,1.8,V('stone_edge'),'opacity=".9"')
        +rr(wx-18,wy+wh+14,W-wx+18,FY-wy-wh-14,mx(V('wall_b'),NEAR,.35)))
    shelf=bookcase(16,328,168,250,2,2,17)+f'<defs>{lg("rshd",0,0,1,0,[(0,"#000",.5),(1,"#000",0)])}</defs><rect x="0" y="300" width="190" height="280" fill="url(#rshd)"/>'
    base=wy+wh+7
    hg=hourglass_svg(248,base,.7,shadow=False)
    hour=sill_props(248,base,hg,330,.62,14,uid='psl')
    d,yb=desk(-10,W+10,FY,34,H,fx=10)
    desk_body=f'<ellipse cx="195" cy="{FY+70}" rx="260" ry="16" fill="#000" opacity=".5" filter="url(#hw-f-blur8)"/>'+d+open_book(112,FY+22,.62)
    lb,ll,hd=lamp(300,FY+18,.72,34)
    fire=(f'<defs>{rgb("rcl",[(0,V("fg0"),.5),(1,V("fg1"),0)])}</defs>'
          f'<g style="{SCREEN}"><g style="{OP("fire")}"><ellipse cx="90" cy="760" rx="160" ry="80" fill="url(#rcl)"/></g></g>')
    lamp_spill=(f'<defs>{rgb("rwlg",[(0,V("glow"),.32),(.5,V("glow"),.1),(1,V("glow"),0)])}{rgb("rpool",[(0,V("lamp-mid"),.55),(1,V("lamp-mid"),0)])}</defs>'
                f'<g style="{SCREEN}"><g style="{OP("lamp")}"><ellipse cx="250" cy="360" rx="220" ry="180" fill="url(#rwlg)"/><ellipse cx="170" cy="{FY+20}" rx="140" ry="14" fill="url(#rpool)"/></g></g>'
                +ll)
    dust=motes((150,270,430,560),16,3,(.7,1,1.2))+motes((60,200,150,360),20,4,(.7,1,1.2))
    fore=(curtain(W-26,W,FY)
          +f'<defs><radialGradient id="rvg" cx=".5" cy=".42" r=".8"><stop offset=".5" stop-color="#000" stop-opacity="0"/><stop offset="1" style="stop-color:{V("vig-col")}"/></radialGradient>{lg("rtf",0,0,0,1,[(0,V("topf-col"),1),(1,V("topf-col"),0)])}</defs><rect width="{W}" height="{H}" fill="url(#rvg)" style="opacity:var(--hw-vig-o)"/><rect width="{W}" height="150" fill="url(#rtf)" style="opacity:var(--hw-topf-o)"/>')
    return [
        ('wall',wall,None),
        ('window',window_layer,PHONE_BUSY['window']),
        ('shelf',shelf,None),
        ('hourglass',hour,PHONE_BUSY['hourglass']),
        ('desk',desk_body,None),
        ('lamp',lb,PHONE_BUSY['lamp']),
        ('fire',fire,None),
        ('lamp',lamp_spill,None),
        ('dust',dust,None),
        ('foreground',fore,None),
    ]

def phone_scene(W=390,H=844,props='svg'):
    frags=phone_fragments(W,H,props)
    return _scene_doc(_paint(frags), W, H, BC_DEFS())

# Standalone partials need the shared candle/shelf gradients. The composed scene keeps one copy on the root.
_LAYER_PRELUDE={'shelf':BC_DEFS,'fire':BC_DEFS}

def layer_partials(W=1440,H=900):
    """Desktop kit layers, each a full-viewBox SVG so a page can stack the ones it needs."""
    frags,_=desktop_fragments(W,H,props='slot')
    grouped=[]; index={}
    for name, inner, box in frags:
        if name not in index:
            index[name]=len(grouped)
            grouped.append([name,[]])
        grouped[index[name]][1].append((inner,box))
    out=[]
    for name, parts in grouped:
        pre=_LAYER_PRELUDE[name]() if name in _LAYER_PRELUDE else ''
        body=pre+''.join(_g(name, inner, box) for inner, box in parts)
        out.append((name, _svg_doc(body, W, H)))
    return out
