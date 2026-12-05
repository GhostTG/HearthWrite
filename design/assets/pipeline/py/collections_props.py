"""Collections Room props (Room r6b "Reading Chair"): the furniture and wall pieces the approved mockup was drawn
with (room-mockups p2r3 r3scenes / p2r4 r4scenes / p2r6 r6chair + r6scenes), vendored here unchanged so the
shipped partials match the mockup. Colour is var(--hw-room-*) / --hw-spine-* / --hw-wall-* only (the --hw-wall-*
aliases are declared on .hw-colr in collections-room.css). Literal #000/#fff are shadow/highlight masks; the
few art literals left (stars, moon) are on the budgets.json allow-list. Layout lives in collections_room.py."""
import math, random
import hw_scene as HS

def mx(a,b,t): return f'color-mix(in srgb,{a},{b} {round(t*100)}%)'
SCR='style="mix-blend-mode:screen"'
def lgr(id,stops,x2=0,y2=1,x1=0,y1=0):
    return f'<linearGradient id="{id}" x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}">'+''.join(f'<stop offset="{o}" style="stop-color:{c};stop-opacity:{a}"/>' for o,c,a in stops)+'</linearGradient>'
def rgr(id,stops):
    return f'<radialGradient id="{id}">'+''.join(f'<stop offset="{o}" style="stop-color:{c};stop-opacity:{a}"/>' for o,c,a in stops)+'</radialGradient>'
LAMP='var(--hw-wall-lamp)'
LHI='var(--hw-room-lamp-hi)'
BR,BRH,BRL='var(--hw-wall-brass)','var(--hw-wall-brass-hi)','var(--hw-wall-brass-lo)'
W0,W1,W2,W3,W4='var(--hw-wall-0)','var(--hw-wall-1)','var(--hw-wall-2)','var(--hw-wall-3)','var(--hw-wall-4)'
HI='var(--hw-wall-hi)'
NEAR='var(--hw-room-near)'
PAPER='var(--hw-room-paper)'
def glow(cx,cy,rx,ry,uid,a=.5,col=LAMP,b=.16):
    return (f'<defs>{rgr(uid,[(0,col,a),(.45,col,b),(1,col,0)])}</defs>'
            f'<ellipse cx="{cx:.1f}" cy="{cy:.1f}" rx="{rx:.1f}" ry="{ry:.1f}" fill="url(#{uid})" {SCR}/>')
def COMMON_DEFS(u):
    return (lgr(u+'pn',[(0,W2,1),(1,W1,1)])+lgr(u+'pf',[(0,W3,1),(.5,W2,1),(1,W1,1)])+lgr(u+'br',[(0,BRH,1),(.5,BR,1),(1,BRL,1)])
            +lgr(u+'brv',[(0,BRH,1),(.5,BR,1),(1,BRL,1)],x2=1,y2=0)+HS.BC_DEFS())
def sconce(cx,cy,u,s=1,reach=1):
    """Home-style brass wall sconce with a candle bulb; casts a real halo on the wall below/around."""
    return (glow(cx,cy+40*s,150*s*reach,190*s*reach,u+'g1',.42,LAMP,.14)+glow(cx,cy-4*s,40*s,46*s,u+'g2',.85,LHI,.3)
            +f'<g transform="translate({cx} {cy}) scale({s})"><path d="M-9 34 Q0 44 9 34 V22 H-9Z" fill="url(#{u}br)"/><rect x="-2" y="8" width="4" height="16" fill="{BRL}"/>'
            f'<path d="M-14 8 Q0 16 14 8 L12 4 H-12Z" fill="url(#{u}br)"/><rect x="-4" y="-12" width="8" height="16" rx="1.5" fill="{PAPER}" opacity=".92"/>'
            f'<ellipse cx="0" cy="-17" rx="3.4" ry="6" fill="{LHI}"/><ellipse cx="0" cy="-16" rx="1.6" ry="3" fill="#fff" opacity=".8"/></g>')
R=lambda k:f'var(--hw-room-{k})'
ACC='var(--hw-pg-accent)'
WALLT=mx(R('wall-b'),R('wood'),.35)
WALLB=mx(R('wall-b'),NEAR,.35)
FLOOR=mx(R('wood'),NEAR,.25)
FLOORD=mx(R('wood'),NEAR,.6)
COOL=R('shaft-col')
def blur(n): return f'filter="url(#hw-f-blur{n})"'
def vignette(w,h,u,a=.6,outer=None):
    if outer is None:   # hero: top/bottom only
        return (f'<defs>{lgr(u+"vg",[(0,"#000",a*.8),(.22,"#000",0),(.8,"#000",0),(1,"#000",a*.6)])}</defs><rect width="{w}" height="{h}" fill="url(#{u}vg)" pointer-events="none"/>')
    st=[(0,"#000",a),(.7,"#000",0),(1,"#000",0)] if outer=='L' else [(0,"#000",0),(.3,"#000",0),(1,"#000",a)]
    return f'<defs>{lgr(u+"vg",st,x2=1,y2=0)}</defs><rect width="{w}" height="{h}" fill="url(#{u}vg)" pointer-events="none"/>'
def cup(cx,base,s,u):
    """a mug standing on a surface: base = the surface line under it (contact shadow, elliptical foot and rim,
    coffee inside, handle on the right, steam)."""
    S=lambda v:v*s; top=base-S(17); body=mx(PAPER,NEAR,.25); dark=mx(PAPER,NEAR,.55)
    return (f'<defs>{lgr(u+"cu",[(0,mx(PAPER,NEAR,.12),1),(.45,body,1),(1,dark,1)],x2=1,y2=0)}</defs>'
            +HS.contact(cx+S(1),base,S(10.5),S(2.4))
            +f'<path d="M{cx+S(9)} {top+S(4)} C{cx+S(17)} {top+S(3)} {cx+S(18)} {top+S(12)} {cx+S(8.4)} {top+S(13)}" stroke="{dark}" stroke-width="{S(2.4)}" fill="none" stroke-linecap="round"/>'
            f'<path d="M{cx-S(10)} {top} L{cx-S(9)} {base-S(2)} A{S(9)} {S(2.2)} 0 0 0 {cx+S(9)} {base-S(2)} L{cx+S(10)} {top}Z" fill="url(#{u}cu)"/>'
            f'<path d="M{cx-S(9)} {base-S(2)} A{S(9)} {S(2.2)} 0 0 0 {cx+S(9)} {base-S(2)}" stroke="#000" stroke-opacity=".25" stroke-width="{S(.8)}" fill="none"/>'
            f'<ellipse cx="{cx}" cy="{top}" rx="{S(10)}" ry="{S(2.6)}" fill="{mx(PAPER,NEAR,.1)}"/>'
            f'<ellipse cx="{cx}" cy="{top+S(.5)}" rx="{S(8.4)}" ry="{S(1.9)}" fill="{mx(R("wood"),NEAR,.55)}"/>'
            f'<path d="M{cx-S(7.5)} {top+S(2)} L{cx-S(7)} {base-S(4)}" stroke="#fff" stroke-opacity=".25" stroke-width="{S(1.2)}"/>'
            f'<g fill="none" stroke="{PAPER}" stroke-linecap="round" opacity=".35" {blur(1)}><path d="M{cx-S(3)} {top-S(4)} c{-S(6)} {-S(10)} {S(6)} {-S(16)} 0 {-S(28)}" stroke-width="{S(1.8)}"/><path d="M{cx+S(4)} {top-S(4)} c{S(5)} {-S(9)} {-S(5)} {-S(14)} {S(1)} {-S(24)}" stroke-width="{S(1.2)}"/></g>')
def candle(cx,base,s,u,halo=1):
    S=lambda v:v*s
    return (glow(cx,base-S(40),S(90)*halo,S(80)*halo,u+'cg',.4,LAMP,.12)+f'<rect x="{cx-S(5)}" y="{base-S(30)}" width="{S(10)}" height="{S(30)}" rx="{S(1.5)}" fill="{mx(PAPER,NEAR,.12)}"/>'
            f'<rect x="{cx-S(8)}" y="{base-S(3)}" width="{S(16)}" height="{S(3)}" rx="1" fill="{BRL}"/>'
            f'<ellipse cx="{cx}" cy="{base-S(37)}" rx="{S(2.8)}" ry="{S(6)}" fill="{LHI}"/><ellipse cx="{cx}" cy="{base-S(36)}" rx="{S(1.3)}" ry="{S(3)}" fill="#fff"/>'
            +glow(cx,base-S(37),S(16),S(18),u+'cf',.9,LHI,.3))
def moon_window(x,y,w,h,u,moon=True,sill=True):
    """arched night window: sky, stars, crescent, far hills, mullions, deep reveal. returns (svg, light) where light is the cool spill."""
    r=w/2; path=f'M{x} {y+h} V{y+r} A{r} {r} 0 0 1 {x+w} {y+r} V{y+h}Z'
    q=random.Random(len(u)*7+int(x))
    stars=''.join(f'<circle cx="{x+q.uniform(6,w-6):.0f}" cy="{y+q.uniform(10,h*.55):.0f}" r="{q.choice([.6,.8,1.1,1.5])}" fill="#fff4dc" opacity="{q.uniform(.35,.9):.2f}"/>' for _ in range(int(w*h/1400)))
    def ridge(base,amp,seed,fill,k=6):
        g=random.Random(seed); pts=[(x-10+(w+20)*i/k, base-g.uniform(.2,1)*amp) for i in range(k+1)]
        return f'<path d="M{x-10} {y+h+4} L'+' L'.join(f'{a:.0f} {b:.0f}' for a,b in pts)+f' L{x+w+10} {y+h+4}Z" fill="{fill}"/>'
    hy=y+h; amp=min(48,h*.12)
    sky=lgr(u+'sk',[(0,R('sky0'),1),(.45,R('sky1'),1),(.8,R('sky2'),1),(1,R('sky3'),1)])
    o=f'<defs>{sky}<clipPath id="{u}wc"><path d="{path}"/></clipPath></defs>'
    o+=f'<path d="{path}" fill="none" stroke="{W0}" stroke-width="{max(10,w*.09):.0f}"/>'
    inner=f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="url(#{u}sk)"/>{stars}'
    if moon:
        mx_,my_=x+w*.66,y+r*.8; mr=max(9,w*.075)
        inner+=(glow(mx_,my_,mr*5,mr*5,u+'mg',.35,'#cdb8ff',.08)+f'<mask id="{u}mm"><rect x="{mx_-mr*2}" y="{my_-mr*2}" width="{mr*4}" height="{mr*4}" fill="#000"/><circle cx="{mx_}" cy="{my_}" r="{mr}" fill="#fff"/><circle cx="{mx_+mr*.45}" cy="{my_-mr*.25}" r="{mr*.9}" fill="#000"/></mask>'
                f'<circle cx="{mx_}" cy="{my_}" r="{mr}" fill="#f6e8c0" mask="url(#{u}mm)"/>')
    inner+=ridge(hy-amp*2.4,amp,1,R('hill0'))+ridge(hy-amp*1.4,amp,2,R('hill1'))+ridge(hy-amp*.5,amp*.8,3,R('hill2'))
    inner+=(f'<path d="M{x+w*.12} {y+h} L{x+w*.6} {y+r*.5} L{x+w*.74} {y+r*.5} L{x+w*.26} {y+h}Z" fill="#fff" opacity=".06"/>')
    o+=f'<g clip-path="url(#{u}wc)">{inner}</g>'
    mw=max(3,w*.022)
    o+=(f'<g stroke="{NEAR}" stroke-width="{mw:.1f}"><line x1="{x+r}" y1="{y}" x2="{x+r}" y2="{y+h}"/><line x1="{x}" y1="{y+r}" x2="{x+w}" y2="{y+r}"/><line x1="{x}" y1="{y+r+(h-r)*.5:.0f}" x2="{x+w}" y2="{y+r+(h-r)*.5:.0f}"/></g>'
        f'<path d="{path}" fill="none" stroke="{W2}" stroke-width="{mw*2:.1f}"/><path d="{path}" fill="none" stroke="{HI}" stroke-opacity=".3" stroke-width="1"/>')
    if sill:
        o+=(f'<rect x="{x-w*.08}" y="{y+h}" width="{w*1.16}" height="{max(8,w*.05):.0f}" fill="{W3}"/><rect x="{x-w*.08}" y="{y+h}" width="{w*1.16}" height="1.5" fill="{HI}" opacity=".45"/>'
            f'<rect x="{x-w*.08}" y="{y+h+max(8,w*.05):.0f}" width="{w*1.16}" height="8" fill="#000" opacity=".4" {blur(4)}/>')
    light=(glow(x+r,y+h*.55,w*.9,h*.6,u+'ml',.16,COOL,.05))
    return o,light
def curtain(x0,x1,y0,y1,u,tie=None,col=None):
    """heavy velvet drape with folds; tie=(y,side) gathers it toward one side at height y"""
    col=col or mx(R('seat'),NEAR,.4)
    w=x1-x0; n=max(3,int(w/16))
    if tie:
        ty,side=tie; gx=x0 if side<0 else x1
        pts_top=f'M{x0} {y0} H{x1}'
        # top falls straight, gathers at tie, flares out below
        ins=x1-w*.25 if side<0 else x0+w*.25
        d=(f'M{x0} {y0} H{x1} C{x1} {ty-40} {ins} {ty-10} {ins} {ty} C{ins} {ty+30} {x1} {y1-60} {x1+6*side*-1} {y1} H{x0-6*side} C{x0} {y1-80} {x0} {ty+20} {x0} {ty}Z' if side<0 else
           f'M{x0} {y0} H{x1} V{ty} C{x1} {ty+20} {x1} {y1-80} {x1+6} {y1} H{x0-6} C{x0} {y1-60} {ins} {ty+30} {ins} {ty} C{ins} {ty-10} {x0} {ty-40} {x0} {y0}Z')
    else:
        d=f'M{x0} {y0} H{x1} V{y1} H{x0}Z'
    o=f'<defs>{lgr(u+"fo",[(0,"#000",.55),(.3,"#fff",.08),(.55,"#000",0),(1,"#000",.5)],x2=1,y2=0)}<pattern id="{u}fp" width="{w/n:.1f}" height="10" patternUnits="userSpaceOnUse" x="{x0}"><rect width="{w/n:.1f}" height="10" fill="url(#{u}fo)"/></pattern><clipPath id="{u}cc"><path d="{d}"/></clipPath></defs>'
    o+=f'<path d="{d}" fill="{col}"/><g clip-path="url(#{u}cc)"><rect x="{x0-20}" y="{y0}" width="{w+40}" height="{y1-y0}" fill="url(#{u}fp)"/>'
    o+=f'<rect x="{x0-20}" y="{y0}" width="{w+40}" height="{y1-y0}" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light;opacity:.5"/></g>'
    if tie:
        ty,side=tie; ins=x1-w*.25 if side<0 else x0+w*.25
        a,b=(x0,ins) if side<0 else (ins,x1)
        o+=f'<path d="M{a-4} {ty-4} Q{(a+b)/2} {ty+8} {b+4} {ty-4}" stroke="{BR}" stroke-width="4" fill="none"/><circle cx="{b if side<0 else a}" cy="{ty}" r="4" fill="{BRH}"/>'
    return o
def rod(x0,x1,y,u):
    return (f'<rect x="{x0}" y="{y-3}" width="{x1-x0}" height="6" rx="3" fill="url(#{u}br)"/><circle cx="{x0}" cy="{y}" r="7" fill="url(#{u}br)"/><circle cx="{x1}" cy="{y}" r="7" fill="url(#{u}br)"/>'
            f'<rect x="{x0}" y="{y-3}" width="{x1-x0}" height="1.4" fill="{BRH}" opacity=".7"/>')
def frame(x,y,w,h,u,kind='moon'):
    o=(f'<rect x="{x+4}" y="{y+6}" width="{w}" height="{h}" fill="#000" opacity=".45" {blur(4)}/><rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{W3}"/>'
       f'<rect x="{x+6}" y="{y+6}" width="{w-12}" height="{h-12}" fill="{mx(PAPER,NEAR,.55)}"/><rect x="{x}" y="{y}" width="{w}" height="1.5" fill="{HI}" opacity=".4"/>')
    if kind=='moon':
        cx,cy,rr=x+w/2,y+h*.42,min(w,h)*.18
        o+=f'<circle cx="{cx}" cy="{cy}" r="{rr}" fill="none" stroke="{mx(PAPER,NEAR,.2)}" stroke-width="1.4"/><path d="M{x+10} {y+h-16} Q{x+w*.35} {y+h*.62} {x+w*.55} {y+h-20} T{x+w-10} {y+h-22}" stroke="{mx(PAPER,NEAR,.2)}" stroke-width="1.2" fill="none"/>'
    return o
F1=mx(ACC,NEAR,.46)
F2=mx(ACC,NEAR,.60)
F3=mx(ACC,NEAR,.74)
F4=mx(ACC,NEAR,.86)
LEG=mx(R('wood'),NEAR,.45)
def pth(cx,base,s,d):
    """tiny path DSL: numbers in local units -> page coords (pairs)."""
    out=[];toks=d.split();i=0;xy=0
    for t in toks:
        try:
            v=float(t)
            out.append(f'{(cx+v*s) if xy==0 else (base+v*s):.1f}'); xy^=1
        except ValueError:
            out.append(t); xy=0
    return ' '.join(out)
def wingback(cx,base,s,u):
    """3/4 view wingback facing front-left. base = floor line under the front legs. Light from upper-left."""
    S=lambda v:v*s; D=lambda d:pth(cx,base,s,d)
    o=(f'<defs>{lgr(u+"bk",[(0,F1,1),(.55,F2,1),(1,F3,1)],x2=1,y2=.3)}{lgr(u+"bv",[(0,"#000",0),(.7,"#000",0),(1,"#000",.35)])}'
       f'{lgr(u+"sd",[(0,F3,1),(1,F4,1)],x2=1,y2=0)}{lgr(u+"ct",[(0,F1,1),(1,F2,1)])}{lgr(u+"cf",[(0,F2,1),(1,F3,1)])}'
       f'{lgr(u+"lg",[(0,mx(R("wood-hi"),NEAR,.3),1),(.5,LEG,1),(1,mx(LEG,NEAR,.5),1)],x2=1,y2=0)}'
       f'{lgr(u+"wo",[(0,F3,1),(.6,F3,1),(1,F4,1)])}{lgr(u+"wi",[(0,F2,1),(1,F3,1)],x2=1,y2=0)}</defs>')
    # contact shadow on the floor (soft + tight core) and under each leg
    o+=f'<ellipse cx="{cx+S(-6)}" cy="{base-S(10)}" rx="{S(150)}" ry="{S(22)}" fill="#000" opacity=".5" {blur(8)}/>'
    o+=f'<ellipse cx="{cx+S(-10)}" cy="{base-S(12)}" rx="{S(118)}" ry="{S(12)}" fill="#000" opacity=".45" {blur(4)}/>'
    for lx,ly in ((-104,0),(34,0),(92,-24),(-46,-24)):
        o+=f'<ellipse cx="{cx+S(lx)}" cy="{base+S(ly)}" rx="{S(9)}" ry="{S(2.6)}" fill="#000" opacity=".7" {blur(1)}/>'
    def leg(x,y,h,dark=0):
        # turned, tapered leg with a brass ferrule
        return (f'<path d="{D(f"M {x-6} {y-h} L {x+6} {y-h} L {x+4} {y-6} L {x-4} {y-6} Z")}" fill="url(#{u}lg)" opacity="{1-dark*.3}"/>'
                f'<ellipse cx="{cx+S(x)}" cy="{base+S(y-h*.55)}" rx="{S(6.5)}" ry="{S(2.4)}" fill="{LEG}"/>'
                f'<rect x="{cx+S(x-4.5)}" y="{base+S(y-6)}" width="{S(9)}" height="{S(6)}" rx="{S(1.5)}" fill="url(#{u}br)"/>')
    o+=leg(-46,-24,30,1)+leg(92,-24,34,1)                       # back legs (further, higher on the floor)
    # ---- back (camelback), with diamond tufting clipped to it
    back="M -54 -118 L -54 -262 C -40 -300 -6 -318 24 -318 C 56 -318 88 -300 100 -268 L 100 -118 Z"
    o+=f'<clipPath id="{u}bc"><path d="{D(back)}"/></clipPath><path d="{D(back)}" fill="url(#{u}bk)"/>'
    tuft=''
    for r_ in range(6):
        for k in range(6):
            x=-46+k*26+(13 if r_%2 else 0); y=-286+r_*28
            tuft+=(f'<path d="{D(f"M {x} {y} L {x+13} {y+14} M {x} {y} L {x-13} {y+14}")}" stroke="#000" stroke-opacity=".22" stroke-width="{S(1.2)}"/>'
                   f'<circle cx="{cx+S(x)}" cy="{base+S(y)}" r="{S(2.2)}" fill="{F4}"/><circle cx="{cx+S(x-.7)}" cy="{base+S(y-.8)}" r="{S(.9)}" fill="{HI}" opacity=".35"/>')
    o+=f'<g clip-path="url(#{u}bc)">{tuft}<rect x="{cx-S(60)}" y="{base-S(320)}" width="{S(170)}" height="{S(210)}" fill="url(#{u}bv)"/></g>'
    o+=f'<path d="{D("M -50 -262 C -38 -296 -6 -314 24 -314 C 54 -314 84 -298 96 -268")}" stroke="{HI}" stroke-opacity=".25" stroke-width="{S(1.6)}" fill="none"/>'
    # ---- far (left) wing, inner face
    lw="M -54 -192 L -54 -268 C -62 -282 -84 -276 -96 -250 C -106 -228 -110 -200 -108 -176 Z"
    o+=f'<path d="{D(lw)}" fill="url(#{u}wi)"/><path d="{D("M -56 -268 C -64 -280 -84 -274 -96 -250")}" stroke="{HI}" stroke-opacity=".3" stroke-width="{S(1.4)}" fill="none"/>'
    # ---- far (left) arm inner face
    o+=f'<path d="{D("M -86 -96 L -86 -168 L -28 -192 L -28 -120 Z")}" fill="{F3}"/>'
    # ---- seat cushion top + lumbar pillow
    o+=f'<path d="{D("M -88 -104 L 18 -104 L 74 -128 L -30 -128 Z")}" fill="url(#{u}ct)"/>'
    o+=(f'<path d="{D("M -26 -128 C -30 -150 -22 -176 -8 -178 L 58 -186 C 70 -184 74 -160 70 -134 Z")}" fill="{mx(PAPER,NEAR,.42)}"/>'
        f'<path d="{D("M -26 -128 C -30 -150 -22 -176 -8 -178 L 58 -186 C 70 -184 74 -160 70 -134 Z")}" fill="#fff" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light;opacity:.5"/>'
        f'<path d="{D("M -8 -178 L 58 -186 C 70 -184 74 -160 70 -134")}" stroke="{mx(PAPER,NEAR,.65)}" stroke-width="{S(2.2)}" fill="none"/>'
        f'<path d="{D("M 2 -170 C 20 -160 40 -162 56 -172")}" stroke="#000" stroke-opacity=".18" stroke-width="{S(1.4)}" fill="none"/>'
        f'<ellipse cx="{cx+S(22)}" cy="{base-S(130)}" rx="{S(46)}" ry="{S(5)}" fill="#000" opacity=".3" {blur(2)}/>')
    # ---- seat front (skirt) and cushion front edge
    o+=f'<path d="{D("M -112 -96 L 42 -96 L 42 -34 L -112 -34 Z")}" fill="url(#{u}cf)"/>'
    o+=f'<path d="{D("M -112 -38 L 42 -38")}" stroke="{F4}" stroke-width="{S(2.4)}"/><path d="{D("M -112 -35 L 42 -35")}" stroke="{HI}" stroke-opacity=".15" stroke-width="{S(1)}"/>'
    o+=(f'<path d="{D("M -90 -104 L 20 -104 Q 26 -95 20 -86 L -90 -86 Q -96 -95 -90 -104 Z")}" fill="{F2}"/>'
        f'<path d="{D("M -90 -104 L 20 -104")}" stroke="{HI}" stroke-opacity=".3" stroke-width="{S(1.4)}"/>'
        f'<path d="{D("M -90 -86 L 20 -86")}" stroke="{F4}" stroke-width="{S(1.6)}"/>')
    # ---- near (right) wing, outer face (over the back's right edge)
    rw="M 100 -190 L 100 -272 C 92 -284 70 -272 62 -246 C 56 -226 52 -200 54 -176 Z"
    o+=f'<path d="{D(rw)}" fill="url(#{u}wo)"/><path d="{D("M 100 -272 C 92 -284 70 -272 62 -246 C 56 -226 52 -200 54 -176")}" stroke="{F1}" stroke-opacity=".7" stroke-width="{S(2.2)}" fill="none"/>'
    # ---- near (right) arm: outer side panel in the side plane, rolled top, front scroll
    o+=f'<path d="{D("M 42 -34 L 42 -166 L 100 -190 L 100 -58 Z")}" fill="url(#{u}sd)"/>'
    o+=f'<path d="{D("M 42 -40 L 100 -64")}" stroke="{F4}" stroke-width="{S(2.4)}"/>'
    o+=(f'<path d="{D("M 16 -166 C 16 -176 42 -178 44 -166 L 102 -190 C 100 -200 76 -202 74 -192 Z")}" fill="{F2}"/>'
        f'<path d="{D("M 18 -170 L 76 -195")}" stroke="{HI}" stroke-opacity=".25" stroke-width="{S(1.4)}"/>')
    # ---- far (left) arm top roll: a padded cylinder running back in depth (lit crest, shaded underside,
    #      rounded back end tucked into the wing, soft shadow cast onto the inner arm face below)
    o+=f'<defs><linearGradient id="{u}ar" x1="0" y1="0" x2=".22" y2="1"><stop offset="0" style="stop-color:{F2}"/><stop offset=".28" style="stop-color:{F1}"/><stop offset=".62" style="stop-color:{F2}"/><stop offset="1" style="stop-color:{F4}"/></linearGradient></defs>'
    o+=f'<path d="{D("M -86 -158 L -28 -182 L -28 -170 L -86 -146 Z")}" fill="#000" opacity=".35" {blur(2.5)}/>'
    roll="M -113 -164 C -114 -178 -100 -184 -88 -180 L -40 -200 C -30 -204 -22 -198 -22 -188 C -22 -180 -26 -176 -30 -175 L -84 -152 C -98 -148 -112 -152 -113 -164 Z"
    o+=f'<path d="{D(roll)}" fill="url(#{u}ar)"/>'
    o+=f'<path d="{D(roll)}" fill="#fff" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light;opacity:.35"/>'
    o+=f'<path d="{D("M -106 -176 C -100 -180 -94 -181 -88 -179 L -40 -198")}" stroke="{HI}" stroke-opacity=".38" stroke-width="{S(1.6)}" fill="none" stroke-linecap="round"/>'
    o+=f'<path d="{D("M -84 -153 L -30 -176")}" stroke="{F4}" stroke-width="{S(1.8)}" stroke-opacity=".9" fill="none"/>'
    o+=f'<path d="{D("M -34 -201 C -26 -200 -22 -194 -23 -186")}" stroke="{F4}" stroke-opacity=".7" stroke-width="{S(1.4)}" fill="none"/>'
    # piping seam where the roll meets the arm's inner face
    o+=f'<path d="{D("M -86 -150 L -28 -174")}" stroke="{F3}" stroke-width="{S(1)}" stroke-dasharray="{S(2)} {S(2.4)}" fill="none" opacity=".8"/>'
    # ---- front scrolls of both arms (front plane, lit)
    for ax,lit in ((-99,1),(29,0)):
        sc=f"M {ax-14} -34 L {ax-14} -160 C {ax-14} -180 {ax+14} -180 {ax+14} -160 L {ax+14} -34 Z"
        o+=f'<path d="{D(sc)}" fill="{F1 if lit else F2}"/><path d="{D(sc)}" fill="url(#{u}bv)"/>'
        o+=(f'<circle cx="{cx+S(ax)}" cy="{base-S(158)}" r="{S(8)}" fill="none" stroke="{F4}" stroke-opacity=".7" stroke-width="{S(1.6)}"/>'
            f'<circle cx="{cx+S(ax)}" cy="{base-S(158)}" r="{S(3)}" fill="none" stroke="{F4}" stroke-opacity=".6" stroke-width="{S(1.2)}"/>'
            f'<path d="{D(f"M {ax-12} -164 C {ax-10} -176 {ax+10} -176 {ax+12} -164")}" stroke="{HI}" stroke-opacity="{.35 if lit else .2}" stroke-width="{S(1.4)}" fill="none"/>'
            f'<path d="{D(f"M {ax-14} -38 L {ax+14} -38")}" stroke="{F4}" stroke-width="{S(2.4)}"/>')
    o+=leg(-104,0,34)+leg(34,0,34)
    # fabric texture over the upholstery
    o+=f'<g style="mix-blend-mode:soft-light;opacity:.32"><path d="{D(back)}" fill="#fff" filter="url(#hw-f-linen)"/><path d="{D("M -112 -96 L 42 -96 L 42 -34 L -112 -34 Z")}" fill="#fff" filter="url(#hw-f-linen)"/></g>'
    return o
def throw_over(cx,base,s,u):
    """knitted throw laid over the near arm: a cap wraps the front scroll, the body lies along the arm-roll crest,
    wraps the back end of the roll and hangs down the outer side panel in soft vertical folds. The hem drops
    diagonally to a point (a throw laid on the bias), with fringe; it never passes the panel's back edge (x=100),
    and a soft shadow under the hem lies on the panel."""
    S=lambda v:v*s; D=lambda d:pth(cx,base,s,d); col=R('seat')
    lit=mx(col,PAPER,.2); mid=col; sh=mx(col,NEAR,.42); deep=mx(col,NEAR,.62)
    # hem: back corner high, a bias point toward the front, front corner a little higher (local units)
    hem=[(99,-128),(92,-117),(84,-104),(76,-90),(68,-76),(62,-68),(56,-74),(50,-80),(45,-84)]
    def wave(pts,a=2.2):
        d=''
        for k in range(1,len(pts)):
            (x0,y0),(x1,y1)=pts[k-1],pts[k]; mxp,myp=(x0+x1)/2,(y0+y1)/2+(a if k%2 else -a*.4)
            d+=f' Q {mxp:.1f} {myp:.1f} {x1} {y1}'
        return d
    body=('M 44 -152 C 44 -166 40 -178 32 -180 C 50 -187 72 -196 90 -203 C 99 -206 105 -199 103 -189 '
          'C 100 -178 97 -163 99 -151 C 100 -141 98 -134 99 -128'+wave(hem)+' C 44 -100 45 -130 44 -152 Z')
    o=(f'<defs>{lgr(u+"tw",[(0,lit,1),(.3,mid,1),(1,sh,1)])}{lgr(u+"tx",[(0,"#000",0),(.7,"#000",.05),(1,"#000",.32)],x2=1,y2=0)}'
       f'{lgr(u+"tc",[(0,lit,1),(1,mid,1)])}<clipPath id="{u}tcl"><path d="{D(body)}"/></clipPath></defs>')
    # shadow the throw casts on the side panel, just under the hem and along the back edge
    o+=f'<path d="{D("M 100 -126"+wave([(99,-128)]+hem[1:]))}" stroke="#000" stroke-opacity=".45" stroke-width="{S(5)}" fill="none" transform="translate(0 {S(3)})" {blur(2)}/>'
    # cap over the front scroll top (front plane), its edge hanging a little down the scroll face
    cap='M 14 -160 C 14 -184 46 -186 48 -170 L 46 -150 C 40 -145 35 -151 29 -146 C 23 -142 17 -147 14 -151 Z'
    o+=f'<path d="{D(cap)}" fill="url(#{u}tc)"/><path d="{D(cap)}" fill="url(#{u}tx)"/>'
    o+=f'<path d="{D("M 17 -168 C 22 -180 42 -181 46 -170")}" stroke="{HI}" stroke-opacity=".3" stroke-width="{S(1.4)}" fill="none"/>'
    o+=f'<path d="{D("M 16 -150 C 22 -146 28 -148 32 -148 C 38 -150 42 -148 46 -151")}" stroke="{deep}" stroke-width="{S(1.2)}" fill="none" opacity=".8"/>'
    # body
    o+=f'<path d="{D(body)}" fill="url(#{u}tw)"/>'
    g=''
    # vertical folds: each a shaded trough with a lit ridge beside it, starting under the crest and running to the hem
    folds=((52,-186,50,-82),(61,-190,60,-71),(69,-193,70,-83),(78,-197,79,-97),(87,-200,88,-112),(95,-201,96,-124))
    for k,(x0,y0,x1,y1) in enumerate(folds):
        bend=2.5 if k%2 else -2
        g+=f'<path d="{D(f"M {x0} {y0+10} C {x0+bend} {(y0+y1)/2} {x1-bend} {(y0+y1)/2+10} {x1} {y1+2}")}" stroke="#000" stroke-opacity=".26" stroke-width="{S(3.2)}" fill="none" {blur(1)}/>'
        g+=f'<path d="{D(f"M {x0+3.4} {y0+12} C {x0+3.4+bend} {(y0+y1)/2} {x1+3.4-bend} {(y0+y1)/2+10} {x1+3.4} {y1}")}" stroke="{lit}" stroke-opacity=".22" stroke-width="{S(1.6)}" fill="none"/>'
    # knit ribs across the drape, a soft roll shadow below the crest, darker toward the back edge
    for k in range(14):
        y=-176+k*7.5
        g+=f'<path d="{D(f"M 40 {y+8} L 106 {y-16}")}" stroke="#000" stroke-opacity=".07" stroke-width="{S(.9)}"/>'
    g+=f'<path d="{D("M 34 -172 C 52 -178 72 -186 100 -196")}" stroke="#000" stroke-opacity=".22" stroke-width="{S(7)}" fill="none" transform="translate(0 {S(9)})" {blur(3)}/>'
    g+=f'<path d="{D("M 92 -210 L 110 -210 L 110 -60 L 92 -60 Z")}" fill="#000" opacity=".18" {blur(3)}/>'
    o+=f'<g clip-path="url(#{u}tcl)">{g}<path d="{D("M 40 -215 L 110 -215 L 110 -60 L 40 -60 Z")}" fill="url(#{u}tx)"/></g>'
    # the crest where it wraps the roll: lit edge from the front cap back to the roll end
    o+=f'<path d="{D("M 32 -180 C 50 -187 72 -196 90 -203 C 99 -206 105 -199 103 -189")}" stroke="{HI}" stroke-opacity=".32" stroke-width="{S(1.5)}" fill="none" stroke-linecap="round"/>'
    o+=f'<path d="{D("M 44 -152 C 45 -130 44 -100 45 -84")}" stroke="{deep}" stroke-opacity=".7" stroke-width="{S(1.2)}" fill="none"/>'
    # fringe: short twisted tassels hanging straight down from the hem
    for k in range(1,len(hem)):
        (x0,y0),(x1,y1)=hem[k-1],hem[k]
        for t in (.25,.75):
            x=x0+(x1-x0)*t; y=y0+(y1-y0)*t+1
            ln=7+((k*3+int(t*4))%3)
            o+=f'<path d="{D(f"M {x:.1f} {y:.1f} L {x+.5:.1f} {y+ln:.1f}")}" stroke="{sh}" stroke-width="{S(1.7)}" stroke-linecap="round"/>'
    o+=f'<path d="{D(body)}" fill="#fff" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light;opacity:.5"/>'
    return o
def tripod_table(cx,base,s,u):
    """round side table: top, apron, three splayed legs on the floor, a low shelf. returns (svg, top_y)"""
    S=lambda v:v*s; ty=base-S(104)
    o=f'<ellipse cx="{cx}" cy="{base-S(2)}" rx="{S(54)}" ry="{S(9)}" fill="#000" opacity=".5" {blur(4)}/>'
    for lx,ly,dark in ((-40,-6,.35),(40,-6,.2),(4,4,0)):
        o+=f'<path d="M{cx+S(lx)*.25-S(4)} {ty+S(8)} L{cx+S(lx)-S(3.2)} {base+S(ly)} L{cx+S(lx)+S(3.2)} {base+S(ly)} L{cx+S(lx)*.25+S(4)} {ty+S(8)}Z" fill="{mx(W2,NEAR,dark)}"/><path d="M{cx+S(lx)*.25-S(3)} {ty+S(8)} L{cx+S(lx)-S(2.4)} {base+S(ly)}" stroke="{HI}" stroke-opacity=".18" stroke-width="{S(1)}"/>'
        o+=f'<ellipse cx="{cx+S(lx)}" cy="{base+S(ly)}" rx="{S(5)}" ry="{S(1.6)}" fill="#000" opacity=".6"/>'
    sy=base-S(40)
    o+=f'<ellipse cx="{cx+S(1)}" cy="{sy}" rx="{S(26)}" ry="{S(4.5)}" fill="none" stroke="{W2}" stroke-width="{S(2.6)}"/>'
    o+=(f'<path d="M{cx-S(48)} {ty} v{S(9)} a{S(48)} {S(9)} 0 0 0 {S(96)} 0 v{-S(9)}Z" fill="{W1}"/>'
        f'<ellipse cx="{cx}" cy="{ty}" rx="{S(48)}" ry="{S(9)}" fill="{W3}"/><ellipse cx="{cx}" cy="{ty}" rx="{S(48)}" ry="{S(9)}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.6"/>'
        f'<path d="M{cx-S(46)} {ty-S(1)} A{S(46)} {S(8)} 0 0 1 {cx+S(30)} {ty-S(7)}" stroke="{HI}" stroke-opacity=".45" stroke-width="{S(1.2)}" fill="none"/>')
    return o,ty,sy
def picture_rail(x0,x1,y,u):
    return (f'<rect x="{x0}" y="{y}" width="{x1-x0}" height="7" fill="{W2}"/><rect x="{x0}" y="{y}" width="{x1-x0}" height="1.4" fill="{HI}" opacity=".4"/>'
            f'<rect x="{x0}" y="{y+7}" width="{x1-x0}" height="6" fill="#000" opacity=".35" {blur(2)}/>')
def hung_frame(x,y,w,h,u,hook_y,kind='moon'):
    """frame on two cords from a picture-rail hook (or a nail when hook_y is a wall point)"""
    cx=x+w/2
    o=BRD(u)+(f'<path d="M{cx} {hook_y+4} L{x+w*.18} {y+3} M{cx} {hook_y+4} L{x+w*.82} {y+3}" stroke="{BRL}" stroke-width="1.1" opacity=".85"/>'
       f'<path d="M{cx-4} {hook_y} q4 8 8 0" stroke="url(#{u}br)" stroke-width="2.4" fill="none"/><circle cx="{cx}" cy="{hook_y}" r="2.4" fill="url(#{u}br)"/>')
    o+=f'<rect x="{x+5}" y="{y+8}" width="{w}" height="{h}" fill="#000" opacity=".45" {blur(4)}/>'
    o+=frame(x,y,w,h,u,kind)
    return o
def nail_frame(x,y,w,h,u,kind='moon'):
    cx=x+w/2; ny=y-22
    return BRD(u)+(f'<path d="M{cx} {ny} L{x+w*.2} {y+3} M{cx} {ny} L{x+w*.8} {y+3}" stroke="{BRL}" stroke-width="1" opacity=".8"/><circle cx="{cx}" cy="{ny}" r="2.2" fill="url(#{u}br)"/>'
            f'<rect x="{x+5}" y="{y+8}" width="{w}" height="{h}" fill="#000" opacity=".45" {blur(4)}/>'+frame(x,y,w,h,u,kind))
def shelf_brk(x0,x1,y,u,depth=12,brk=True,s=1):
    """wall shelf: plank + two visible iron brackets with screws, cast shadow on the wall. s scales the plank
    and brackets (the shelf's length is x0..x1)."""
    w=x1-x0; S=lambda v:v*s; depth=depth*s
    o=f'<rect x="{x0+S(4)}" y="{y+S(8)}" width="{w}" height="{S(18)}" fill="#000" opacity=".4" {blur(4)}/>'
    if brk:
        for bx in (x0+w*.16,x0+w*.84):
            o+=(f'<path d="M{bx-S(2)} {y+S(8)} V{y+S(36)} L{bx+S(1)} {y+S(36)} V{y+S(12)} H{bx+S(22)} V{y+S(8)}Z" fill="{mx(BRL,NEAR,.35)}"/>'
                f'<path d="M{bx} {y+S(30)} Q{bx+S(3)} {y+S(14)} {bx+S(18)} {y+S(10)}" stroke="{mx(BRL,NEAR,.35)}" stroke-width="{S(2)}" fill="none"/>'
                f'<circle cx="{bx}" cy="{y+S(16)}" r="{S(1.2)}" fill="{HI}" opacity=".5"/><circle cx="{bx}" cy="{y+S(30)}" r="{S(1.2)}" fill="{HI}" opacity=".5"/>')
    o+=(f'<rect x="{x0}" y="{y}" width="{w}" height="{depth*.7}" fill="{W3}"/><rect x="{x0}" y="{y}" width="{w}" height="1.5" fill="{HI}" opacity=".5"/>'
        f'<rect x="{x0}" y="{y+depth*.7-1}" width="{w}" height="1.4" fill="#000" opacity=".5"/>'
        f'<rect x="{x0}" y="{y}" width="{w}" height="{depth*.7}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.6"/>')
    return o
def BRD(u): return f'<defs>{lgr(u+"br",[(0,BRH,1),(.5,BR,1),(1,BRL,1)])}{lgr(u+"brv",[(0,BRH,1),(.5,BR,1),(1,BRL,1)],x2=1,y2=0)}</defs>'
def wall_sconce(cx,cy,u,s=1,reach=1):
    """brass sconce on a visible round wall plate"""
    return BRD(u)+(f'<ellipse cx="{cx+2*s}" cy="{cy+30*s}" rx="{9*s}" ry="{13*s}" fill="#000" opacity=".45" {blur(2)}/>'
            f'<ellipse cx="{cx}" cy="{cy+28*s}" rx="{8*s}" ry="{12*s}" fill="url(#{u}br)"/><ellipse cx="{cx}" cy="{cy+28*s}" rx="{4*s}" ry="{7*s}" fill="none" stroke="{BRL}" stroke-width="{1*s}"/>'
            +sconce(cx,cy,u,s,reach))
def plant_pot(cx,base,s,u,seed=1,trail=False):
    """terracotta-free: pot in wall-brass/stoneware, leaves in the room's plant green (from Home's plant)."""
    S=lambda v:v*s; q=random.Random(seed)
    pot=mx(R('stone-a'),NEAR,.2)
    o=f'<ellipse cx="{cx}" cy="{base}" rx="{S(26)}" ry="{S(4)}" fill="#000" opacity=".55" {blur(2)}/>'
    lv=''
    for k in range(9 if not trail else 6):
        a=-150+k*(120/8)+q.uniform(-8,8); L=S(q.uniform(34,52)); r=math.radians(a)
        x2=cx+math.cos(r)*L; y2=base-S(38)+math.sin(r)*L
        lv+=f'<path d="M{cx} {base-S(36)} Q{(cx+x2)/2+S(6)} {(base-S(36)+y2)/2-S(10)} {x2:.1f} {y2:.1f} Q{(cx+x2)/2-S(4)} {(base-S(36)+y2)/2+S(4)} {cx} {base-S(36)}Z" fill="{mx(R("shaft-col"),NEAR,.62+(.25 + (k%3)*.5)*.12)}"/>'
    if trail:
        for sg in (-1,1):
            for j in range(9):
                lv+=f'<ellipse cx="{cx+sg*S(20+j*1.5)}" cy="{base-S(30)+S(j*12)}" rx="{S(5)}" ry="{S(3)}" fill="{mx(R("shaft-col"),NEAR,.62+(.3+(j%2)*.5)*.15)}" transform="rotate({sg*30} {cx+sg*S(20+j*1.5):.1f} {base-S(30)+S(j*12):.1f})"/>'
            lv+=f'<path d="M{cx+sg*S(18)} {base-S(32)} q{sg*S(6)} {S(50)} {sg*S(3)} {S(104)}" stroke="{mx(R("shaft-col"),NEAR,.62+(.4)*.5)}" stroke-width="{S(1.2)}" fill="none"/>'
    o+=lv+(f'<path d="M{cx-S(22)} {base-S(38)} L{cx+S(22)} {base-S(38)} L{cx+S(17)} {base} L{cx-S(17)} {base}Z" fill="{pot}"/>'
           f'<rect x="{cx-S(24)}" y="{base-S(42)}" width="{S(48)}" height="{S(6)}" rx="{S(2)}" fill="{mx(R("stone-a"),PAPER,.12)}"/>'
           f'<path d="M{cx-S(22)} {base-S(38)} L{cx-S(17)} {base}" stroke="{HI}" stroke-opacity=".2" stroke-width="{S(2)}"/>')
    return o
def basket(cx,base,s,u):
    """woven floor basket with a rolled blanket and a book"""
    S=lambda v:v*s
    o=f'<ellipse cx="{cx}" cy="{base}" rx="{S(52)}" ry="{S(6)}" fill="#000" opacity=".55" {blur(3)}/>'
    o+=(f'<ellipse cx="{cx-S(12)}" cy="{base-S(56)}" rx="{S(26)}" ry="{S(18)}" fill="{R("seat")}"/><ellipse cx="{cx-S(12)}" cy="{base-S(56)}" rx="{S(12)}" ry="{S(9)}" fill="none" stroke="#000" stroke-opacity=".3" stroke-width="{S(2)}"/>'
        f'<ellipse cx="{cx+S(18)}" cy="{base-S(54)}" rx="{S(22)}" ry="{S(15)}" fill="{mx(PAPER,NEAR,.45)}"/><ellipse cx="{cx+S(18)}" cy="{base-S(54)}" rx="{S(9)}" ry="{S(6)}" fill="none" stroke="#000" stroke-opacity=".25" stroke-width="{S(2)}"/>')
    bw=mx(R('wood-hi'),NEAR,.35)
    o+=f'<path d="M{cx-S(46)} {base-S(48)} L{cx+S(46)} {base-S(48)} L{cx+S(40)} {base} L{cx-S(40)} {base}Z" fill="{bw}"/>'
    for k in range(5):
        y=base-S(44)+k*S(9)
        o+=f'<path d="M{cx-S(45)+k*S(1.2)} {y} H{cx+S(45)-k*S(1.2)}" stroke="#000" stroke-opacity=".3" stroke-width="{S(1.4)}"/>'
    for k in range(12):
        x=cx-S(42)+k*S(7.6)
        o+=f'<path d="M{x} {base-S(48)} L{x+(cx-x)*.12} {base}" stroke="{HI}" stroke-opacity=".12" stroke-width="{S(1.2)}"/>'
    o+=f'<path d="M{cx-S(46)} {base-S(48)} L{cx+S(46)} {base-S(48)}" stroke="{mx(bw,PAPER,.2)}" stroke-width="{S(4)}" stroke-linecap="round"/>'
    o+=f'<path d="M{cx-S(46)} {base-S(48)} L{cx-S(40)} {base}" stroke="{HI}" stroke-opacity=".2" stroke-width="{S(2)}"/>'
    return o
def stool(cx,base,s,u):
    """three-leg wooden stool. returns (svg, top_y)"""
    S=lambda v:v*s; ty=base-S(56)
    o=f'<ellipse cx="{cx}" cy="{base-S(1)}" rx="{S(36)}" ry="{S(6)}" fill="#000" opacity=".5" {blur(3)}/>'
    for lx,ly in ((-26,-4),(26,-4),(3,3)):
        o+=f'<path d="M{cx+S(lx)*.4-S(3)} {ty+S(6)} L{cx+S(lx)-S(2.5)} {base+S(ly)} L{cx+S(lx)+S(2.5)} {base+S(ly)} L{cx+S(lx)*.4+S(3)} {ty+S(6)}Z" fill="{W1}"/>'
    o+=f'<path d="M{cx-S(20)} {base-S(22)} L{cx+S(20)} {base-S(22)}" stroke="{W1}" stroke-width="{S(2.5)}"/>'
    o+=(f'<path d="M{cx-S(32)} {ty} v{S(7)} a{S(32)} {S(6)} 0 0 0 {S(64)} 0 v{-S(7)}Z" fill="{W1}"/><ellipse cx="{cx}" cy="{ty}" rx="{S(32)}" ry="{S(6)}" fill="{W3}"/>'
        f'<ellipse cx="{cx}" cy="{ty}" rx="{S(32)}" ry="{S(6)}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.6"/>')
    return o,ty
def floor_lamp(cx,base,s,u,h=300):
    """standard lamp: weighted foot on the floor, brass pole, pleated linen shade; returns (body, light)"""
    S=lambda v:v*s; top=base-S(h); sh=S(44)
    body=BRD(u)+(f'<ellipse cx="{cx}" cy="{base}" rx="{S(30)}" ry="{S(5)}" fill="#000" opacity=".6" {blur(3)}/>'
          f'<path d="M{cx-S(22)} {base} Q{cx} {base-S(12)} {cx+S(22)} {base}Z" fill="url(#{u}br)"/>'
          f'<rect x="{cx-S(1.8)}" y="{top+sh-2}" width="{S(3.6)}" height="{base-top-sh}" fill="url(#{u}brv)"/>'
          f'<path d="M{cx-S(20)} {top} L{cx+S(20)} {top} L{cx+S(34)} {top+sh} L{cx-S(34)} {top+sh}Z" fill="{mx(PAPER,LAMP,.35)}"/>'
          +''.join(f'<path d="M{cx-S(20)+k*S(40/7)} {top} L{cx-S(34)+k*S(68/7)} {top+sh}" stroke="{mx(LAMP,NEAR,.3)}" stroke-opacity=".35" stroke-width="{S(.8)}"/>' for k in range(1,7))
          +f'<ellipse cx="{cx}" cy="{top+sh}" rx="{S(34)}" ry="{S(4)}" fill="{LHI}"/>')
    light=(glow(cx,top+sh*.5,S(150),S(170),u+'la',.5,LAMP,.14)+glow(cx,top+sh*.5,S(40),S(30),u+'lb',.8,LHI,.3)
           +f'<defs>{lgr(u+"lc",[(0,LHI,.45),(1,LHI,0)])}{lgr(u+"lu",[(0,LHI,0),(1,LHI,.35)])}</defs>'
           +f'<path d="M{cx-S(32)} {top+sh} L{cx+S(32)} {top+sh} L{cx+S(110)} {base} L{cx-S(110)} {base}Z" fill="url(#{u}lc)" {blur(8)}/>'
           +f'<path d="M{cx-S(18)} {top} L{cx+S(18)} {top} L{cx+S(40)} {top-S(80)} L{cx-S(40)} {top-S(80)}Z" fill="url(#{u}lu)" {blur(8)}/>'
           +glow(cx,base,S(110),S(14),u+'lf',.5,LHI,.18))
    return body,light
def clock(cx,cy,r,u):
    """small brass mantel clock standing on a shelf: cy = shelf top"""
    b=cy; c=b-r-6
    return BRD(u)+(HS.contact(cx,b,r+4,2)+f'<rect x="{cx-r-4}" y="{b-8}" width="{2*r+8}" height="8" rx="2" fill="{W2}"/>'
            f'<circle cx="{cx}" cy="{c}" r="{r+3}" fill="url(#{u}br)"/><circle cx="{cx}" cy="{c}" r="{r}" fill="{mx(PAPER,NEAR,.15)}"/>'
            +''.join(f'<circle cx="{cx+math.cos(math.radians(a))*r*.8:.1f}" cy="{c+math.sin(math.radians(a))*r*.8:.1f}" r=".9" fill="{NEAR}"/>' for a in range(0,360,30))
            +f'<path d="M{cx} {c} L{cx-r*.35} {c-r*.45} M{cx} {c} L{cx+r*.6} {c+r*.1}" stroke="{NEAR}" stroke-width="1.4" stroke-linecap="round"/>')
def hanging_planter(bx,by,s,u,side,seed=3):
    """wall bracket arm (screwed plate) with a chained pot and trailing vines"""
    S=lambda v:v*s; arm=S(70)*side; px=bx+arm*.8
    o=(f'<rect x="{bx-S(3)}" y="{by-S(10)}" width="{S(6)}" height="{S(32)}" rx="{S(2)}" fill="{mx(BRL,NEAR,.3)}"/>'
       f'<path d="M{bx} {by} H{bx+arm} M{bx} {by+S(18)} Q{bx+arm*.4} {by+S(16)} {bx+arm*.7} {by}" stroke="{mx(BRL,NEAR,.3)}" stroke-width="{S(2.6)}" fill="none"/>'
       f'<circle cx="{bx+arm*.45}" cy="{by+S(6)}" r="{S(4)}" fill="none" stroke="{mx(BRL,NEAR,.3)}" stroke-width="{S(1.4)}"/>')
    py=by+S(70)
    for dx in (-S(16),0,S(16)):
        o+=f'<line x1="{px}" y1="{by+S(2)}" x2="{px+dx}" y2="{py-S(26)}" stroke="{BRL}" stroke-width="{S(1)}" stroke-dasharray="{S(2)} {S(1.4)}"/>'
    o+=plant_pot(px,py+S(12),s*.8,u,seed,trail=True)
    return o
def shade_lamp(bx,base,s,u,h=330):
    """standard lamp with an empire fabric shade: weighted round base on the floor (contact shadow), turned brass stem with
    a knuckle, harp + finial, pleated linen shade lit from inside. returns (body, light, (shade_cx, shade_mid_y))."""
    S=lambda v:v*s
    st=base-S(h)                     # top of stem = harp/socket
    tw,bw_,sh=S(30),S(52),S(66)      # shade half-widths (top, bottom) and height
    t0=st-S(30); t1=t0+sh            # shade top / bottom (socket sits inside the lower third)
    fab=mx(PAPER,LAMP,.30); fab_d=mx(PAPER,NEAR,.38)
    o=BRD(u)+(f'<defs>'
       f'<linearGradient id="{u}sf" x1="0" y1="0" x2="1" y2="0"><stop offset="0" style="stop-color:{fab_d}"/><stop offset=".32" style="stop-color:{fab}"/>'
       f'<stop offset=".55" style="stop-color:{LHI}"/><stop offset=".8" style="stop-color:{fab}"/><stop offset="1" style="stop-color:{mx(fab_d,NEAR,.25)}"/></linearGradient>'
       f'<linearGradient id="{u}sv" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:#000;stop-opacity:.22"/><stop offset=".5" style="stop-color:#000;stop-opacity:0"/><stop offset="1" style="stop-color:{LHI};stop-opacity:.35"/></linearGradient>'
       f'<linearGradient id="{u}bs" x1="0" y1="0" x2="1" y2="0"><stop offset="0" style="stop-color:{BRL}"/><stop offset=".35" style="stop-color:{BRH}"/><stop offset="1" style="stop-color:{mx(BRL,NEAR,.4)}"/></linearGradient></defs>')
    # contact shadow (soft + tight core) under the base
    o+=f'<ellipse cx="{bx+S(4)}" cy="{base+S(1)}" rx="{S(42)}" ry="{S(8)}" fill="#000" opacity=".5" {blur(5)}/>'
    o+=f'<ellipse cx="{bx}" cy="{base}" rx="{S(28)}" ry="{S(4.2)}" fill="#000" opacity=".7" {blur(1.5)}/>'
    # weighted base: low dome on a flat foot ring
    o+=(f'<path d="M{bx-S(27)} {base-S(1)} L{bx+S(27)} {base-S(1)} L{bx+S(25)} {base-S(6)} L{bx-S(25)} {base-S(6)}Z" fill="{mx(BRL,NEAR,.35)}"/>'
        f'<path d="M{bx-S(24)} {base-S(6)} Q{bx-S(20)} {base-S(18)} {bx} {base-S(19)} Q{bx+S(20)} {base-S(18)} {bx+S(24)} {base-S(6)}Z" fill="url(#{u}bs)"/>'
        f'<path d="M{bx-S(18)} {base-S(10)} Q{bx-S(12)} {base-S(17)} {bx-S(2)} {base-S(18)}" stroke="{BRH}" stroke-width="{S(1.4)}" fill="none" opacity=".8"/>'
        f'<ellipse cx="{bx}" cy="{base-S(6)}" rx="{S(25)}" ry="{S(2.4)}" fill="none" stroke="#000" stroke-opacity=".35" stroke-width="{S(1)}"/>')
    # stem with a knuckle two-thirds up, lit edge on the lamp side
    o+=(f'<rect x="{bx-S(2.4)}" y="{st}" width="{S(4.8)}" height="{base-S(18)-st}" fill="url(#{u}brv)"/>'
        f'<rect x="{bx-S(1.2)}" y="{st}" width="{S(1)}" height="{base-S(18)-st}" fill="{BRH}" opacity=".6"/>'
        f'<ellipse cx="{bx}" cy="{base-S(h*.36)}" rx="{S(5.5)}" ry="{S(4)}" fill="url(#{u}bs)"/>'
        f'<rect x="{bx-S(4)}" y="{base-S(26)}" width="{S(8)}" height="{S(8)}" rx="{S(2)}" fill="url(#{u}bs)"/>')
    # harp + finial (above the shade top), socket inside the shade
    o+=(f'<path d="M{bx-S(17)} {st-S(2)} Q{bx-S(19)} {t0+S(6)} {bx} {t0-S(3)} Q{bx+S(19)} {t0+S(6)} {bx+S(17)} {st-S(2)}" stroke="{BRL}" stroke-width="{S(1.6)}" fill="none"/>'
        f'<circle cx="{bx}" cy="{t0-S(7)}" r="{S(3.6)}" fill="url(#{u}bs)"/><rect x="{bx-S(1)}" y="{t0-S(5)}" width="{S(2)}" height="{S(6)}" fill="{BRL}"/>')
    # empire shade: tapered drum, fabric lit from within, pleats, bound rims
    sp=f'M{bx-tw} {t0} L{bx+tw} {t0} L{bx+bw_} {t1} L{bx-bw_} {t1}Z'
    o+=f'<path d="{sp}" fill="url(#{u}sf)"/><path d="{sp}" fill="url(#{u}sv)"/>'
    o+=f'<path d="{sp}" fill="#fff" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light;opacity:.55"/>'
    for k in range(1,12):
        t=k/12
        o+=f'<path d="M{bx-tw+2*tw*t:.1f} {t0+S(1)} L{bx-bw_+2*bw_*t:.1f} {t1-S(1)}" stroke="{mx(LAMP,NEAR,.45)}" stroke-opacity="{.22 if 3<k<9 else .32}" stroke-width="{S(.8)}"/>'
    o+=(f'<ellipse cx="{bx}" cy="{t0}" rx="{tw}" ry="{S(3.2)}" fill="{mx(fab_d,NEAR,.3)}"/><ellipse cx="{bx}" cy="{t0}" rx="{tw*.8}" ry="{S(2)}" fill="{LHI}" opacity=".85"/>'
        f'<path d="M{bx-tw} {t0} L{bx+tw} {t0}" stroke="{mx(PAPER,NEAR,.25)}" stroke-width="{S(2)}"/>'
        f'<ellipse cx="{bx}" cy="{t1}" rx="{bw_}" ry="{S(5)}" fill="{LHI}"/><ellipse cx="{bx}" cy="{t1+S(.5)}" rx="{bw_*.7}" ry="{S(3)}" fill="#fff" {blur(2)}/>'
        f'<path d="M{bx-bw_} {t1} L{bx+bw_} {t1}" stroke="{mx(PAPER,LAMP,.2)}" stroke-width="{S(2.2)}"/>')
    # light: up-spill onto the wall, down-cone onto chair/floor, halo round the shade, floor pool at the base
    light=(f'<defs>{lgr(u+"up",[(0,LHI,0),(1,LHI,.42)])}{lgr(u+"dn",[(0,LHI,.34),(.5,R("glow"),.12),(1,R("glow"),0)])}</defs>'
           f'<path d="M{bx-tw*.9} {t0} L{bx+tw*.9} {t0} L{bx+S(92)} {t0-S(150)} L{bx-S(92)} {t0-S(150)}Z" fill="url(#{u}up)" {blur(20)}/>'
           f'<path d="M{bx-bw_} {t1} L{bx+bw_} {t1} L{bx+S(250)} {base+S(16)} L{bx-S(210)} {base+S(16)}Z" fill="url(#{u}dn)" {blur(26)}/>'
           +glow(bx,(t0+t1)/2,S(110),S(90),u+'h1',.75,LHI,.28)+glow(bx,(t0+t1)/2,S(300),S(250),u+'h2',.40,LAMP,.12)
           +glow(bx+S(30),base+S(4),S(240),S(30),u+'fp',.5,LHI,.18))
    return o,light,(bx,(t0+t1)/2)
WALLP=mx(WALLB,WALLT,.3)
def tok(svg):
    return svg.replace('#f6e8c0', PAPER)
class Lights:
    """one list of light sources; the same falloff is painted on the wall (backdrop) and, weaker, over content (overlay)."""
    def __init__(s): s.L=[]
    def add(s,x,y,r,a,col=None,ry=None): s.L.append((x,y,r,ry or r*.9,a,col or LAMP))
    def wall(s,u):
        o='';
        for i,(x,y,rx,ry,a,c) in enumerate(s.L):
            o+=(f'<defs><radialGradient id="{u}w{i}"><stop offset="0" style="stop-color:{c};stop-opacity:{a*.55:.3f}"/><stop offset=".35" style="stop-color:{c};stop-opacity:{a*.24:.3f}"/>'
                f'<stop offset=".7" style="stop-color:{c};stop-opacity:{a*.07:.3f}"/><stop offset="1" style="stop-color:{c};stop-opacity:0"/></radialGradient></defs>'
                f'<ellipse cx="{x:.0f}" cy="{y:.0f}" rx="{rx:.0f}" ry="{ry:.0f}" fill="url(#{u}w{i})" style="mix-blend-mode:screen"/>')
        return o
    def over(s,u):
        o=''
        for i,(x,y,rx,ry,a,c) in enumerate(s.L):
            o+=(f'<defs><radialGradient id="{u}o{i}"><stop offset="0" style="stop-color:{c};stop-opacity:{a*.30:.3f}"/><stop offset=".4" style="stop-color:{c};stop-opacity:{a*.11:.3f}"/>'
                f'<stop offset="1" style="stop-color:{c};stop-opacity:0"/></radialGradient></defs><ellipse cx="{x:.0f}" cy="{y:.0f}" rx="{rx*1.05:.0f}" ry="{ry*1.05:.0f}" fill="url(#{u}o{i})"/>')
        return o
def plaster(x,y,w,h,u):
    return (f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{WALLP}"/>'
            f'<rect x="{x}" y="{y}" width="{w}" height="{h}" filter="url(#hw-f-plaster)" style="mix-blend-mode:soft-light;opacity:.32"/>')
def skirting(x,w,y,u,h=16):
    return (f'<rect x="{x}" y="{y-h}" width="{w}" height="{h}" fill="{W1}"/><rect x="{x}" y="{y-h}" width="{w}" height="1.5" fill="{HI}" opacity=".3"/>'
            f'<rect x="{x}" y="{y-h+3}" width="{w}" height="1" fill="#000" opacity=".35"/><rect x="{x}" y="{y}" width="{w}" height="6" fill="#000" opacity=".45" {blur(2)}/>')
def floorboards(x,y,w,h,u,vx):
    o=(f'<defs>{lgr(u+"fl",[(0,FLOORD,1),(.35,FLOOR,1),(1,FLOORD,1)])}</defs><rect x="{x}" y="{y}" width="{w}" height="{h}" fill="url(#{u}fl)"/>'
       f'<g opacity=".5" stroke="{NEAR}" stroke-width="1.2">'+''.join(f'<line x1="{vx+i*44*.35:.0f}" y1="{y}" x2="{vx+i*44:.0f}" y2="{y+h}"/>' for i in range(-40,41))+'</g>'
       f'<rect x="{x}" y="{y}" width="{w}" height="{h}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.55"/>')
    return o
