"""Shelf-detail alternatives (A reading nook / B catalog-card tab / C picture-light + engraved plaque).
usage: python3 build_shelf_detail.py <A|B|C> <day|dusk> [pack]  -> html/shelf-detail-<opt>-<time>.html   (render with shot9.py, 1440 wide)"""
import sys,random,os
from build_home_v2 import *   # CSS, FONTS, token_css, hw_defs, book_html, cover_html, V, S ...
W,H=1440,760; RB=342; X0=66
EXTRA=r'''
@font-face{font-family:"HW Type";src:url(fonts/CourierPrime.ttf)}
@font-face{font-family:"HW Type";src:url(fonts/CourierPrime-Bold.ttf);font-weight:700}
.brass{background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-glow) 62%,#fff 14%),color-mix(in srgb,var(--hw-room-glow) 52%,var(--hw-room-wood)) 45%,color-mix(in srgb,var(--hw-room-glow) 38%,var(--hw-room-wood)) 100%)}
.caption{position:absolute;left:0;right:0;bottom:0;height:116px;z-index:60;padding:20px 64px;background:color-mix(in srgb,var(--hw-room-near) 62%,var(--hw-room-wall-b));border-top:1px solid color-mix(in srgb,var(--hw-room-wood-hi) 30%,transparent);display:flex;gap:30px;align-items:flex-start}
.caption .tag{flex:none;font:700 12px var(--ui);letter-spacing:.16em;text-transform:uppercase;color:var(--hw-room-near);background:var(--hw-room-wood-hi);padding:8px 14px;border-radius:999px;margin-top:2px}
.caption p{font:400 14.5px/1.5 var(--ui);color:var(--hw-room-paper);max-width:1100px}
.caption p b{color:var(--hw-room-glow);font-weight:600}
.chip{display:inline-flex;align-items:center;height:32px;padding:0 15px;border-radius:999px;font:600 10.5px var(--ui);letter-spacing:.1em;text-transform:uppercase;white-space:nowrap}
.chip.p{background:var(--hw-room-cta);color:var(--hw-room-accent-ink)}
.chip.s{color:var(--hw-room-paper);background:color-mix(in srgb,var(--hw-room-near) 80%,var(--hw-room-wall-b));box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--hw-room-paper) 38%,var(--hw-room-near))}
/* A: nook */
.nook{position:absolute;z-index:5;border-radius:8px 8px 3px 3px;background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-near) 88%,var(--hw-room-back)),color-mix(in srgb,var(--hw-room-near) 70%,var(--hw-room-back)));box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--hw-room-wood-hi) 40%,transparent),inset 0 10px 30px rgba(0,0,0,.5),0 0 40px color-mix(in srgb,var(--hw-room-glow) calc(var(--hw-lamp)*14%),transparent)}
.nook::before{content:"";position:absolute;inset:0;border-radius:inherit;background:radial-gradient(70% 90% at 22% 0%,color-mix(in srgb,var(--hw-room-glow) 34%,transparent),transparent 70%);mix-blend-mode:screen}
.nplate{position:absolute;z-index:9;height:52px;border-radius:3px;padding:0 20px;display:flex;align-items:center;box-shadow:0 2px 0 rgba(0,0,0,.35),inset 0 1px 0 rgba(255,255,255,.55),inset 0 0 0 1px rgba(60,35,10,.5)}
.nplate h3{font:700 31px/1 var(--head);color:#1c0f06;text-shadow:0 1px 0 rgba(255,235,190,.55);letter-spacing:.01em}
.ntxt{position:absolute;z-index:9;color:var(--hw-room-paper)}
.ntxt .k{font:600 10px var(--ui);letter-spacing:.2em;text-transform:uppercase;color:var(--hw-room-glow)}
.ntxt .au{font:italic 600 21px var(--head);color:var(--hw-room-paper);opacity:.92}
.ntxt p{font:400 15px/1.45 var(--body);color:var(--hw-room-paper);opacity:.95;max-width:340px}
.ntxt .st{font:600 10.5px var(--ui);letter-spacing:.08em;text-transform:uppercase;color:var(--hw-room-paper)}
/* B: card tab */
.tab{position:absolute;z-index:14;width:330px}
.tab .frame{position:relative;padding:7px;border-radius:4px;box-shadow:0 20px 28px rgba(0,0,0,.4),inset 0 1px 0 rgba(255,255,255,.55),inset 0 0 0 1px rgba(60,35,10,.55)}
.tab .card{position:relative;padding:15px 18px 14px;color:var(--hw-room-paper-ink);font:400 13.5px/22px "HW Type",monospace;background:var(--hw-room-paper);
 background-image:linear-gradient(180deg,transparent 0 34px,color-mix(in srgb,var(--hw-room-paper-acc) 70%,transparent) 34px 35px,transparent 35px),repeating-linear-gradient(180deg,transparent 0 21px,color-mix(in srgb,var(--hw-room-paper-ink) 14%,transparent) 21px 22px);background-position:0 0,0 36px;background-size:100% 100%,100% 100%}
.tab .card::before{content:"";position:absolute;inset:0;filter:url(#hw-f-paper);mix-blend-mode:soft-light;opacity:.5;background:#fff;pointer-events:none}
.tab .hd{display:flex;justify-content:space-between;font:700 11px "HW Type";letter-spacing:.06em;text-transform:uppercase;height:22px;color:var(--hw-room-paper-acc)}
.tab .tt{font:700 25px/1.05 var(--head);margin:9px 0 1px;color:var(--hw-room-paper-ink);letter-spacing:0}
.tab .tt+div{font:italic 600 18px var(--head);color:var(--hw-room-paper-ink2);line-height:22px;margin-bottom:2px}
.tab .card p{font:400 12.5px/22px "HW Type"}
.tab .row{display:flex;justify-content:space-between;align-items:center;margin-top:6px}
.tab .row .chip{height:28px;font-size:10px;background:var(--hw-room-paper-cta);color:#fff3e0}
.tab .pull{position:absolute;left:50%;bottom:-17px;width:30px;height:30px;margin-left:-15px;border-radius:50%;box-shadow:0 5px 8px rgba(0,0,0,.45),inset 0 2px 2px rgba(255,255,255,.6),inset 0 0 0 1px rgba(60,35,10,.5)}
.tab .point{position:absolute;left:var(--px,60px);top:-15px;width:30px;height:16px;margin-left:-15px;clip-path:polygon(50% 0,100% 100%,0 100%)}
.stem{position:absolute;z-index:13;width:5px}
/* C: spotlight + plaque */
.plq{position:absolute;z-index:14;padding:15px 24px 14px;border-radius:3px;box-shadow:0 14px 24px rgba(0,0,0,.4),inset 0 1px 0 rgba(255,255,255,.55),inset 0 0 0 1px rgba(60,35,10,.55),inset 0 0 0 5px transparent}
.plq::before{content:"";position:absolute;inset:6px;border-radius:2px;box-shadow:inset 0 0 0 1px rgba(60,35,10,.45),inset 0 0 0 2px rgba(255,235,190,.35);pointer-events:none}
.plq{background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-glow) 62%,#fff 30%),color-mix(in srgb,var(--hw-room-glow) 56%,#fff 12%) 55%,color-mix(in srgb,var(--hw-room-glow) 52%,var(--hw-room-wood)))}
.plq .k{font:700 10px var(--ui);letter-spacing:.2em;text-transform:uppercase;color:#140902}
.plq h3{font:700 34px/1.02 var(--head);color:#1c0f06;text-shadow:0 1px 0 rgba(255,235,190,.6);margin:5px 0 0}
.plq .au{font:italic 700 20px var(--head);color:#140902}
.plq .st{font:700 10.5px var(--ui);letter-spacing:.08em;text-transform:uppercase;color:#140902}
.plq .sc{position:absolute;top:-1px;width:7px;height:7px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#fff3c8,#8a6a2a);box-shadow:0 1px 1px rgba(0,0,0,.5)}
.dim{filter:brightness(.52) saturate(.75)}
'''
def lay():
    rnd=random.Random(21); widths=[118,126,112,124,130,116,122,120,114,124]; x=X0; out=[]
    for k in range(9):
        w=int(widths[k%10]*.93); h=int(w*rnd.uniform(1.5,1.6)); out.append((x,w,h)); x+=w+rnd.randint(14,20)
    return out
BOOKS=lay(); SEL=2
def wall():
    return (f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" style="position:absolute;left:0;top:0"><defs><pattern id="spat" width="56" height="56" patternUnits="userSpaceOnUse"><g fill="none" stroke="{V("pat")}" stroke-width="1" style="opacity:var(--hw-pat-o)"><path d="M28 2 L54 28 L28 54 L2 28Z"/><circle cx="28" cy="28" r="2" fill="{V("pat")}"/></g></pattern></defs>'
            f'<rect width="{W}" height="{H}" fill="{V("wall-b")}"/><rect width="{W}" height="{H}" fill="url(#spat)"/><rect width="{W}" height="{H}" fill="#fff" filter="url(#hw-f-plaster)" style="mix-blend-mode:soft-light;opacity:.5"/></svg>')
def head(): return f'<div class="shtitle" style="top:36px"><h2>Popular this week</h2><p>What the hearth is reading tonight</p></div><div class="seeall" style="top:54px">See all &rsaquo;</div><div class="alcove" style="top:{RB-232}px;height:246px"><i></i><b></b></div>'
def book(k,extra='',cls='',x=None,scale=1,lean=0):
    bx,bw,bh=BOOKS[k]; x=bx if x is None else x
    return book_html(k,int(bw*scale),int(bh*scale),f'sd{k}{cls}',lean,f'left:{x}px;top:{RB-int(bh*scale)}px;{extra}',cls)
def caption(tag,txt): return f'<div class="caption"><span class="tag">{tag}</span><p>{txt}</p></div>'
SYN='A clockmaker’s apprentice finds a watch that runs an hour ahead of the world, and learns what it costs to be early.'
def optA():
    bx,bw,bh=BOOKS[SEL]; s=1.4; nw=640; nx=bx-24; ny=RB-232+10; nh=232-6
    o=head()
    for k in (0,1): o+=book(k)
    o+=f'<div class="nook" style="left:{nx}px;top:{ny}px;width:{nw}px;height:{nh}px"></div>'
    bwid=int(bw*s); bhei=int(bh*s)
    o+=book_html(SEL+LIB_OFF,bwid,bhei,'nookbook',-3,f'left:{nx+30}px;top:{RB-bhei}px;z-index:9;filter:drop-shadow(0 16px 14px rgba(0,0,0,.5))','lift2')
    tx=nx+30+bwid+34
    o+=f'<div class="nplate brass" style="left:{tx-6}px;top:{ny+16}px;width:{nx+nw-tx-18}px"><h3 data-probe>The Gilded Hour</h3></div>'
    o+=(f'<div class="ntxt" style="left:{tx}px;top:{ny+76}px;width:{nx+nw-tx-24}px"><div class="k" data-probe>Fantasy · Ongoing · No. 0417</div><div class="au" data-probe>by R. Okafor</div>'
        f'<p data-probe style="margin:8px 0 8px">{SYN}</p><div class="st" data-probe>4.7 ★ · 18k readers · 42 ch.</div><div style="display:flex;gap:10px;margin-top:11px"><span class="chip p" data-probe>Read</span><span class="chip s" data-probe>Add to shelf</span></div></div>')
    for k in (6,7,8):
        bx2,bw2,bh2=BOOKS[k]; o+=book(k,x=nx+nw+24+(k-6)*(bw2+16))
    o+=f'<div class="rail" style="top:{RB}px"></div>'
    return o+caption('A · Reading nook','<b>Hover / focus:</b> the book eases out and tilts 4° into a lit recess; two neighbours slide aside; details are live text typeset on the back panel (brass title plate). <b>Tap (phone):</b> same nook as a bottom sheet, cover above, text below. <b>Keyboard:</b> ←/→ move between spines, Enter opens the nook, Esc closes it; panel is a labelled region.')
def optB():
    bx,bw,bh=BOOKS[SEL]; cx=bx+bw/2
    o=head()
    for k in range(9): o+=book(k,'' if k!=SEL else 'filter:drop-shadow(0 0 14px color-mix(in srgb,var(--hw-room-glow) 45%,transparent))')
    o+=f'<div class="rail" style="top:{RB}px"></div>'
    tw=330; tx=int(cx-tw/2+40); ty=RB+36
    o+=f'<div class="stem brass" style="left:{int(cx)-3}px;top:{RB+19}px;height:20px"></div>'
    o+=(f'<div class="tab" style="left:{tx}px;top:{ty}px;--px:{int(cx-tx)}px"><div class="point brass"></div><div class="frame brass"><div class="card">'
        f'<div class="hd"><span data-probe>Fantasy · Ongoing</span><span data-probe>No. 0417</span></div><div class="tt" data-probe>The Gilded Hour</div><div data-probe>Okafor, R.</div>'
        f'<p data-probe style="margin-top:6px">A clockmaker’s apprentice finds a watch that runs an hour ahead of the world.</p>'
        f'<div class="row"><span data-probe style="font:700 11px \'HW Type\'">4.7★ · 18k · 42 ch.</span><span class="chip" data-probe>Read</span></div></div></div><div class="pull brass"></div></div>')
    return o+caption('B · Catalog-card tab','<b>Hover / focus:</b> a brass pointer lowers from the shelf lip under the book and the index card slides down on its tab (140ms); the book gets a faint lamp glow, nothing else moves. <b>Tap (phone):</b> the card becomes a bottom sheet with the same index-card typeset. <b>Keyboard:</b> focus ring on the spine; Enter pins the card, Tab reaches Read, Esc releases. Typewriter face is a separate, self-hosted font (Courier Prime).')
def optC():
    bx,bw,bh=BOOKS[SEL]; cx=bx+bw/2
    o=head()
    for k in range(9):
        if k==SEL: continue
        o+=book(k,cls='dim',extra='')
    # picture light + cone
    lx=int(cx)
    o+=(f'<svg style="position:absolute;left:0;top:0;width:{W}px;height:{H}px;z-index:11;pointer-events:none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="cone" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{V("glow")}" stop-opacity=".62"/><stop offset="1" stop-color="{V("glow")}" stop-opacity=".05"/></linearGradient><clipPath id="al"><rect x="36" y="{RB-232}" width="1368" height="246"/></clipPath></defs>'
        f'<g clip-path="url(#al)"><polygon points="{lx-26},{RB-218} {lx+26},{RB-218} {lx+bw*1.1:.0f},{RB} {lx-bw*1.1:.0f},{RB}" fill="url(#cone)" style="mix-blend-mode:screen"/></g>'
        f'<path d="M{lx},{RB-232} V{RB-222} Q{lx},{RB-214} {lx+10},{RB-214}" stroke="{S.mx(V("glow"),V("wood"),.55)}" stroke-width="3" fill="none"/>'
        f'<rect x="{lx-52}" y="{RB-219}" width="104" height="9" rx="4.5" fill="{S.mx(V("glow"),V("wood"),.5)}"/><rect x="{lx-52}" y="{RB-219}" width="104" height="2" rx="1" fill="#fff" opacity=".5"/><ellipse cx="{lx}" cy="{RB-209}" rx="46" ry="3" fill="{V("lamp-mid")}"/></svg>')
    s=1.07; bwid=int(bw*s); bhei=int(bh*s)
    o+=book_html(SEL+LIB_OFF,bwid,bhei,'spot',0,f'left:{int(cx-bwid/2)}px;top:{RB-bhei-12}px;z-index:12;filter:drop-shadow(0 18px 14px rgba(0,0,0,.5)) drop-shadow(0 0 20px color-mix(in srgb,var(--hw-room-glow) 40%,transparent))','')
    o+=f'<div class="rail" style="top:{RB}px"></div>'
    pw=560; px=int(cx-120); py=RB+34
    o+=(f'<div class="plq" style="left:{px}px;top:{py}px;width:{pw}px"><span class="sc" style="left:9px"></span><span class="sc" style="right:9px"></span><div class="k" data-probe>Fantasy · Ongoing · No. 0417</div><h3 data-probe>The Gilded Hour</h3>'
        f'<div style="display:flex;justify-content:space-between;align-items:baseline"><span class="au" data-probe>R. Okafor</span><span class="st" data-probe>4.7 ★ · 18k readers · 42 ch.</span></div></div>')
    o+=f'<div style="position:absolute;z-index:14;left:{px+pw+20}px;top:{py+10}px;display:flex;flex-direction:column;gap:10px"><span class="chip p" data-probe>Read</span><span class="chip s" data-probe>Add to shelf</span></div>'
    return o+caption('C · Picture light + engraved plaque','<b>Hover / focus:</b> a brass picture-light fades up over the book, the book lifts 12px, the rest of the row dims to ~50%; an engraved plaque and two chips appear on the shelf edge. <b>Tap (phone):</b> first tap lights the book and shows a compact plaque + chips under the rail; second tap opens the story. <b>Keyboard:</b> focus = light on; plaque is live text; Esc restores. Respect reduced-motion (no fade, instant state).')
LIB_OFF=0
def build(opt,time,pack='ember'):
    body=f'<div style="position:relative;width:{W}px;height:{H}px;overflow:hidden">{wall()}{ {"A":optA,"B":optB,"C":optC}[opt]() }<div class="grain"></div></div>'
    return (f'<!doctype html><html><head><meta charset="utf-8"><title>Shelf detail {opt} {time}</title><style>{FONTS}{token_css(packs=(pack,),times=(time,))}{CSS}{EXTRA}html,body{{width:{W}px}}</style></head>'
            f'<body><div class="hw-room" data-hw-theme="{pack}" data-hw-time="{time}">{hw_defs()}{body}</div></body></html>')
if __name__=='__main__':
    opt,time=sys.argv[1:3]; pack=sys.argv[3] if len(sys.argv)>3 else 'ember'
    out=os.path.join(HTML_DIR,f'shelf-detail-{opt}-{time}.html'); open(out,'w').write(build(opt,time,pack)); print(out)
