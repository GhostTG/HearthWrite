"""Home v2, phone (390 wide).  Same scene vocabulary + same tokens as desktop."""
import random
import hw_scene as S
from hw_scene import V, mx, lg, rgb, rr, texture, lamp, OP, SCREEN, NEAR, HI
from build_home_v2 import *

def phone_scene(W=390,H=844,props='svg'):
    FY=560
    o=f'<svg class="hw-scene" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}" style="position:absolute;inset:0"><defs>{S.BC_DEFS()}</defs>'
    o+=f'<defs>{lg("rwl",0,0,0,1,[(0,V("wall_a"),1),(1,V("wall_b"),1)])}<pattern id="rpat" width="48" height="48" patternUnits="userSpaceOnUse"><g fill="none" stroke="{V("pat")}" stroke-width="1" style="opacity:var(--hw-pat-o)"><path d="M24 2 L46 24 L24 46 L2 24Z"/><circle cx="24" cy="24" r="2" fill="{V("pat")}"/></g></pattern></defs>'
    o+=rr(0,0,W,H,'url(#rwl)')+rr(0,0,W,FY+40,'url(#rpat)')+texture(0,0,W,FY+40,'plaster','soft-light',.5)
    wx,wy,ww,wh=212,150,150,262
    o+=S.window(wx,wy,ww,wh)
    o+=(f'<defs>{lg("rshf",0,0,1,1,[(0,V("shaft_col"),.42),(.6,V("shaft_col"),.14),(1,V("shaft_col"),0)])}<clipPath id="rshc"><rect width="{W}" height="{FY+40}"/></clipPath>{lg("rshf2",1,0,0,1,[(0,"#fffbe6",.8),(.7,"#fff2c0",.25),(1,"#fff2c0",0)])}</defs><g clip-path="url(#rshc)">'
        f'<g style="{SCREEN};opacity:min(1,var(--hw-shaft-s))"><polygon points="{wx+8},{wy+120} {wx+ww-8},{wy+60} {wx-70},{FY+40} {wx-210},{FY+40}" fill="url(#rshf)" filter="url(#hw-f-blur16)"/></g>'
        f'<g style="opacity:min(1,var(--hw-shaft-n))"><polygon points="{wx+8},{wy+130} {wx+ww-8},{wy+70} {wx-50},{FY+30} {wx-230},{FY+30}" fill="url(#rshf2)" filter="url(#hw-f-blur30)"/></g></g>')
    o+=rr(wx-24,wy+wh,W-wx+24,14,V('stone_a'))+texture(wx-24,wy+wh,W-wx+24,14,'stone','soft-light',.7)+rr(wx-24,wy+wh,W-wx+24,1.8,V('stone_edge'),'opacity=".9"')
    o+=rr(wx-18,wy+wh+14,W-wx+18,FY-wy-wh-14,mx(V('wall_b'),NEAR,.35))
    o+=S.bookcase(18,320,160,264,2,2,17)
    o+=f'<defs>{lg("rshd",0,0,1,0,[(0,"#000",.5),(1,"#000",0)])}</defs><rect x="0" y="290" width="200" height="300" fill="url(#rshd)"/>'
    base=wy+wh+7
    hg=S.hourglass_svg(258,base,.78,shadow=False)   # pure SVG
    o+=S.sill_props(258,base,hg,330,.72,14,uid='psl')
    o+=f'<ellipse cx="195" cy="{FY+70}" rx="260" ry="16" fill="#000" opacity=".5" filter="url(#hw-f-blur8)"/>'
    d,yb=S.desk(-10,W+10,FY,34,H,fx=10); o+=d
    o+=S.open_book(112,FY+22,.62)
    lb,ll,hd=lamp(308,FY+24,.78,34); o+=lb
    o+=f'<defs>{rgb("rwlg",[(0,V("glow"),.32),(.5,V("glow"),.1),(1,V("glow"),0)])}{rgb("rpool",[(0,V("lamp-mid"),.55),(1,V("lamp-mid"),0)])}{rgb("rcl",[(0,V("fg0"),.5),(1,V("fg1"),0)])}</defs>'
    o+=(f'<g style="{SCREEN}"><g style="{OP("lamp")}"><ellipse cx="250" cy="330" rx="300" ry="260" fill="url(#rwlg)"/><ellipse cx="170" cy="{FY+20}" rx="140" ry="14" fill="url(#rpool)"/></g>'
        f'<g style="{OP("fire")}"><ellipse cx="90" cy="740" rx="220" ry="120" fill="url(#rcl)"/></g></g>')
    o+=ll
    o+=S.motes((150,270,430,560),16,3,(.7,1,1.2))+S.motes((60,200,150,360),20,4,(.7,1,1.2))
    o+=S.curtain(W-26,W,FY)
    o+=f'<defs><radialGradient id="rvg" cx=".5" cy=".42" r=".8"><stop offset=".5" stop-color="#000" stop-opacity="0"/><stop offset="1" style="stop-color:{V("vig-col")}"/></radialGradient>{lg("rtf",0,0,0,1,[(0,V("topf-col"),1),(1,V("topf-col"),0)])}</defs><rect width="{W}" height="{H}" fill="url(#rvg)" style="opacity:var(--hw-vig-o)"/><rect width="{W}" height="150" fill="url(#rtf)" style="opacity:var(--hw-topf-o)"/>'
    return o+'</svg>'

def phone(time='dusk',pack='ember',props='svg'):
    W=390; HERO=844
    rows=[('Popular this week','What the hearth is reading tonight',0),('Hidden gems','Quiet ones worth finding',9),('Fresh from the community','New voices, first chapters',17)]
    RB=[1180,1540,1900]; TT=[888,1248,1608]; PH=1990
    greeting={'day':'Good morning.','dusk':'Good evening.','night':'Still up?'}[time]
    sub={'day':'Your story is waiting on the desk.','dusk':'The lamp is lit. Your story is waiting.','night':'The fire is low. Your story is waiting.'}[time]
    scene=phone_scene(W,HERO,props)
    nv=f'<div class="pnav glass"><div class="wordmark">{HW()}Hearthwrite</div><div class="right"><div class="icon-btn">{SEARCH}</div><div class="avatar">T</div></div></div>'
    hero=(f'<div style="position:absolute;left:0;top:0;width:{W}px;height:{HERO}px;overflow:hidden">{scene}</div>{nv}'
          f'<div class="pgreet"><h1 data-probe>{greeting}</h1><p data-probe>{sub}</p></div>'
          f'<div class="pstreak glass"><b data-probe>5-night streak</b><div class="coals">{coals(5,7)}</div></div>'
          f'<div class="stand" style="left:44px;top:300px"><div class="bookobj" style="width:112px;height:174px;transform:rotate(-1.5deg);filter:drop-shadow(0 10px 10px rgba(0,0,0,.42))"><div class="pg"></div><div class="cv">{cover_html(0,"hb","hero")}</div><div class="tint"></div><div class="lit"></div></div></div>'
          f'<div class="pplaque glass"><div class="ribbon" style="right:128px;transform:scale(.8);transform-origin:top"><b>VII</b></div><div><div class="eyebrow" data-probe>On the desk</div><h2 data-probe>The Lantern Road</h2><div class="ch" data-probe>Ch. VII · The Long Way Down</div></div><span class="btn" data-probe>Continue</span></div>'
          f'<div class="fade" style="top:700px;height:{HERO-700+10}px"></div>')
    wall=(f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{PH-HERO}" style="position:absolute;left:0;top:{HERO-1}px"><defs><pattern id="spat" width="48" height="48" patternUnits="userSpaceOnUse"><g fill="none" stroke="{V("pat")}" stroke-width="1" style="opacity:var(--hw-pat-o)"><path d="M24 2 L46 24 L24 46 L2 24Z"/><circle cx="24" cy="24" r="2" fill="{V("pat")}"/></g></pattern></defs><rect width="{W}" height="{PH-HERO}" fill="{V("wall-b")}"/><rect width="{W}" height="{PH-HERO}" fill="url(#spat)"/><rect width="{W}" height="{PH-HERO}" fill="#fff" filter="url(#hw-f-plaster)" style="mix-blend-mode:soft-light;opacity:.5"/></svg>')
    html='';rnd=random.Random(21)
    for si,(t,sub_,st) in enumerate(rows):
        rb=RB[si]
        html+=f'<div class="alcove" style="left:0;right:0;border-radius:0;top:{rb-188}px;height:202px"><i></i><b></b></div><div class="shtitle" style="left:20px;top:{TT[si]}px"><h2>{t}</h2><p>{sub_}</p></div><div class="seeall" style="right:20px;top:{TT[si]+8}px">All &rsaquo;</div>'
        x=22
        for k in range(4):
            w=100; h=int(w*rnd.uniform(1.5,1.58)); lean=-3 if (si==0 and k==2) else 0
            html+=book_html(st+k,w,h,f'p{si}x{k}',lean,f'left:{x}px;top:{rb-h}px'); x+=w+12
        html+=f'<div class="rail" style="left:0;right:0;border-radius:0;top:{rb}px;height:16px"></div>'
    body=(f'<div style="position:relative;width:{W}px;height:{PH}px;overflow:hidden">{wall}{html}{hero}<div class="vig" style="height:{HERO}px;-webkit-mask-image:linear-gradient(#000 62%,transparent 98%)"></div><div class="grain"></div>'
          f'<div class="concept" style="right:12px;top:{PH-26}px;font-size:8px">Concept mockup · {time} · {pack}</div></div>')
    pcss='''.pnav{position:absolute;z-index:50;top:12px;left:14px;right:14px;height:50px;border-radius:16px;display:flex;align-items:center;padding:0 8px 0 16px}
.pnav .wordmark{font-size:24px;margin:0}.pnav .right{margin-left:auto;display:flex;gap:8px}.pnav .icon-btn,.pnav .avatar{width:34px;height:34px}
.pgreet{position:absolute;left:22px;top:92px;z-index:20;width:300px}.pgreet h1{font:600 46px/1 var(--head);color:var(--ink);text-shadow:0 2px 20px color-mix(in srgb,var(--hw-room-wall-a) 85%,transparent)}
.pgreet p{margin-top:8px;font:italic 500 21px/1.25 var(--head);color:var(--ink2);text-shadow:0 1px 14px color-mix(in srgb,var(--hw-room-wall-a) 90%,transparent)}
.pstreak{position:absolute;left:22px;top:222px;z-index:30;border-radius:16px;padding:9px 14px 8px;width:250px}.pstreak b{font:600 17px var(--head);color:var(--ink)}
.pstreak .coals{gap:7px;margin:6px 0 2px}.pstreak .coalw,.pstreak .coal{width:25px;height:22px}
.pplaque{position:absolute;left:14px;right:14px;top:690px;z-index:30;border-radius:18px;padding:16px 18px;display:flex;align-items:center;justify-content:space-between;gap:10px;height:118px}
.pplaque h2{font:600 28px/1.02 var(--head);margin:5px 0 3px;color:var(--ink)}.pplaque .ch{font:italic 500 17px var(--head);color:var(--ink2)}.pplaque .btn{height:42px;padding:0 20px;font-size:11.5px}
.pplaque .eyebrow{font:600 9.5px var(--ui);letter-spacing:.2em;text-transform:uppercase;color:var(--acc)}
.shtitle h2{font-size:28px}.shtitle p{font-size:18px}'''
    return (f'<!doctype html><html><head><meta charset="utf-8"><title>Home v2 phone {time}</title><style>{FONTS}{token_css(packs=(pack,),times=(time,))}{CSS}{pcss}html,body{{width:{W}px}}</style></head>'
            f'<body><div class="hw-room hw-home" data-hw-theme="{pack}" data-hw-time="{time}">{hw_defs()}{body}</div></body></html>')
