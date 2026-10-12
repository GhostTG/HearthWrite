"""Home v2 builder.  python3 build_home_v2.py <time> <pack> <desktop|phone> [svg|blender] -> home-v2-<...>.html
Scene = hw_scene (one SVG for all times/packs), page chrome = CSS vars only, covers = hw_covers (enhanced)."""
import sys, random, os
HTML_DIR=os.environ.get('HW_HTML',os.path.join(os.path.dirname(os.path.abspath(__file__)),'html'))
from hw_tokens import token_css
from hw_filters import hw_defs
from hw_covers import enhanced
import hw_scene as S
from hw_scene import V, mx, lamp, books_row, bookend, flat_stack
from booklib import LIB
from common import FLAME, SEARCH
from hw_tokens import spine_colors

FONTS='''@font-face{font-family:"HW Display";src:url(fonts/Playfair.ttf);font-weight:400 900}
@font-face{font-family:"HW Display";src:url(fonts/Playfair-Italic.ttf);font-weight:400 900;font-style:italic}
@font-face{font-family:"HW Head";src:url(fonts/Cormorant.ttf);font-weight:300 700}
@font-face{font-family:"HW Head";src:url(fonts/Cormorant-Italic.ttf);font-weight:300 700;font-style:italic}
@font-face{font-family:"HW Accent";src:url(fonts/Cormorant.ttf);font-weight:300 700}
@font-face{font-family:"HW Accent";src:url(fonts/Cormorant-Italic.ttf);font-weight:300 700;font-style:italic}
@font-face{font-family:"HW Body";src:url(fonts/EBGaramond.ttf);font-weight:400 800}
@font-face{font-family:"HW Body";src:url(fonts/EBGaramond-Italic.ttf);font-weight:400 800;font-style:italic}
@font-face{font-family:"HW UI";src:url(fonts/Inter.ttf);font-weight:100 900}'''
CSS='''
:root{--head:"HW Head",serif;--display:"HW Display",serif;--accent:"HW Accent",serif;--body:"HW Body",serif;--ui:"HW UI",sans-serif}
.hw-room{--ink:var(--hw-room-ink);--ink2:var(--hw-room-ink2);--ink3:var(--hw-room-ink3);--acc:var(--hw-room-accent)}
*{box-sizing:border-box;margin:0;padding:0}
html,body{background:var(--hw-room-page);-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}
.hw-room{position:relative;overflow:hidden;background:var(--hw-room-page);color:var(--ink);font-family:var(--body)}
.abs{position:absolute}
.glass{background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-wall-a) calc(var(--hw-glass-a)*100%),transparent),color-mix(in srgb,var(--hw-room-wall-b) calc(var(--hw-glass-b)*100%),transparent));
 backdrop-filter:blur(18px) saturate(1.15);-webkit-backdrop-filter:blur(18px) saturate(1.15);
 box-shadow:inset 0 1px 0 color-mix(in srgb,#fff 24%,transparent),inset 0 0 0 1px color-mix(in srgb,var(--hw-room-wood-hi) 22%,transparent),0 18px 44px color-mix(in srgb,#000 calc(14% + var(--hw-vig-o)*22%),transparent)}
/* nav */
.nav{position:absolute;z-index:50;top:20px;left:40px;right:40px;height:62px;border-radius:20px;display:flex;align-items:center;padding:0 12px 0 26px}
.wordmark{font:600 29px var(--head);color:var(--ink);display:flex;align-items:center;gap:10px;margin-right:46px;letter-spacing:.005em}
.wordmark svg{width:18px;height:22px;filter:drop-shadow(0 0 calc(var(--hw-lamp)*8px) color-mix(in srgb,var(--hw-room-glow) 80%,transparent))}
.wordmark svg path:first-child{fill:var(--hw-room-accent)}
.links{display:flex;gap:34px;font:500 12.5px var(--ui);letter-spacing:.07em;text-transform:uppercase;color:var(--ink2)}
.links .on{color:var(--ink)}
.nav .right{margin-left:auto;display:flex;align-items:center;gap:12px}
.write{font:600 12.5px var(--ui);letter-spacing:.12em;text-transform:uppercase;color:var(--acc);margin-right:6px}
.icon-btn{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;color:var(--ink2);background:color-mix(in srgb,var(--ink) 7%,transparent)}
.icon-btn svg{width:18px;height:18px}
.avatar{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;font:600 18px var(--head);color:var(--hw-room-accent-ink);background:var(--hw-room-cta)}
/* hero text */
.greet{position:absolute;left:62px;top:116px;z-index:20}
.greet h1{font:600 78px/1 var(--head);letter-spacing:-.012em;color:var(--ink);text-shadow:0 2px 26px color-mix(in srgb,var(--hw-room-wall-a) 85%,transparent)}
.greet p{margin-top:14px;font:italic 500 26px/1.25 var(--head);color:var(--ink2);max-width:390px;text-shadow:0 1px 16px color-mix(in srgb,var(--hw-room-wall-a) 90%,transparent)}
/* paper objects */
.note{position:absolute;z-index:20;width:232px;padding:20px;transform:rotate(2.2deg);color:var(--hw-room-paper-ink);
 background:linear-gradient(160deg,var(--hw-room-paper),color-mix(in srgb,var(--hw-room-paper) 78%,var(--hw-room-glow)));
 clip-path:polygon(0 0,100% 0,100% calc(100% - 22px),calc(100% - 22px) 100%,0 100%);filter:drop-shadow(0 16px 14px rgba(0,0,0,.4))}
.note::before{content:"";position:absolute;inset:0;filter:url(#hw-f-paper);mix-blend-mode:soft-light;opacity:.55;background:#fff}
.note::after{content:"";position:absolute;right:0;bottom:0;width:22px;height:22px;background:linear-gradient(135deg,color-mix(in srgb,var(--hw-room-paper) 60%,#000) 50%,transparent 50%)}
.note .pin{position:absolute;left:50%;top:-8px;width:18px;height:18px;margin-left:-9px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#ff9a6a,var(--hw-room-paper-cta) 55%,#7a2e18);box-shadow:0 6px 8px rgba(0,0,0,.5);z-index:2}
.note .k{font:600 10px var(--ui);letter-spacing:.2em;text-transform:uppercase;color:var(--hw-room-paper-acc)}
.note h3{font:700 27px/1.05 var(--head);margin:9px 0 12px}
.note .rule{height:1px;background:linear-gradient(90deg,rgba(120,70,30,.5),transparent);margin-bottom:11px}
.note .ends{font:italic 600 18px var(--head);color:var(--hw-room-paper-ink2);display:flex;align-items:center;gap:8px;margin-bottom:14px}
.note .cta{display:inline-block;white-space:nowrap;font:700 10px var(--ui);letter-spacing:.12em;text-transform:uppercase;color:#fff3e0;padding:10px 15px;border-radius:999px;background:var(--hw-room-paper-cta);box-shadow:0 6px 14px rgba(120,40,10,.35),inset 0 1px 0 rgba(255,220,180,.5)}
/* standing hero book */
.stand{position:absolute;z-index:18}
.bookobj{position:relative;transform-origin:50% 100%}
.bookobj .cv{position:absolute;inset:0;border-radius:2px 4px 4px 2px;overflow:hidden}
.bookobj .pg{position:absolute;right:-6px;top:4px;bottom:2px;width:6px;background:repeating-linear-gradient(180deg,#f3e6c6 0 1px,#b9a278 1px 2px);border-radius:0 2px 2px 0;transform:skewY(-6deg);transform-origin:left;box-shadow:inset -2px 0 3px rgba(0,0,0,.35)}
.bookobj .tint{position:absolute;inset:0;border-radius:2px 4px 4px 2px;background:var(--hw-room-book-tint);mix-blend-mode:multiply;pointer-events:none}
.bookobj .lit{position:absolute;inset:0;border-radius:2px 4px 4px 2px;pointer-events:none;background:radial-gradient(120% 90% at 100% 20%,color-mix(in srgb,var(--hw-room-glow) calc(var(--hw-lamp)*38%),transparent),transparent 60%);mix-blend-mode:screen}
.stand::before{content:"";position:absolute;left:-60px;right:-60px;top:-40px;bottom:-10px;background:radial-gradient(closest-side,color-mix(in srgb,#000 calc(var(--hw-vig-o)*60%),transparent),transparent);z-index:-1}
/* plaque */
.plaque{position:absolute;z-index:30;border-radius:20px;padding:22px 30px;display:flex;align-items:center;justify-content:space-between}
.plaque .eyebrow{font:600 10.5px var(--ui);letter-spacing:.22em;text-transform:uppercase;color:var(--acc)}
.plaque h2{font:600 42px/1.02 var(--head);margin:7px 0 4px;color:var(--ink)}
.plaque .ch{font:italic 500 22px var(--head);color:var(--ink2)}
.plaque .right{display:flex;flex-direction:column;align-items:flex-end;gap:12px}
.btn{display:inline-flex;align-items:center;padding:0 30px;height:50px;border-radius:999px;font:600 13px var(--ui);letter-spacing:.1em;text-transform:uppercase;color:var(--hw-room-accent-ink);background:var(--hw-room-cta);
 box-shadow:inset 0 1px 0 rgba(255,255,255,.35),0 0 calc(var(--hw-lamp)*40px) color-mix(in srgb,var(--hw-room-cta) 45%,transparent),0 10px 20px color-mix(in srgb,#000 30%,transparent)}
.prog{width:190px;height:3px;border-radius:3px;background:color-mix(in srgb,var(--ink) 18%,transparent);position:relative}
.prog i{position:absolute;left:0;top:0;bottom:0;border-radius:3px;background:var(--hw-room-cta)}
.ribbon{position:absolute;top:-1px;width:28px;height:54px;background:linear-gradient(90deg,var(--hw-room-paper-cta),color-mix(in srgb,var(--hw-room-paper-cta) 75%,#fff) 45%,var(--hw-room-paper-cta));clip-path:polygon(0 0,100% 0,100% 100%,50% 82%,0 100%)}
.ribbon b{position:absolute;top:10px;left:0;right:0;text-align:center;font:600 11px var(--head);color:#ffe8cf;letter-spacing:.05em}
/* streak + coals */
.streak{position:absolute;z-index:30;border-radius:18px;padding:12px 20px}
.streak .t{display:flex;justify-content:space-between;align-items:baseline}
.streak .t b{font:600 22px var(--head);color:var(--ink)}
.streak .t span{font:600 9.5px var(--ui);letter-spacing:.18em;text-transform:uppercase;color:var(--ink3)}
.coals{display:flex;gap:11px;margin:9px 0 6px}
.coalw{position:relative;width:34px;height:30px}
.coal{width:34px;height:30px;position:relative;clip-path:polygon(14% 18%,45% 0,82% 10%,100% 48%,86% 88%,48% 100%,10% 84%,0 46%);background:radial-gradient(60% 60% at 50% 55%,var(--hw-room-flame-4) 0%,var(--hw-room-fg0) 30%,var(--hw-room-fg1) 60%,var(--hw-room-flame-0) 100%)}
.coal::after{content:"";position:absolute;inset:0;background:linear-gradient(135deg,rgba(255,255,255,.28),transparent 40%,rgba(0,0,0,.35))}
.coal.off{background:radial-gradient(60% 60% at 40% 35%,color-mix(in srgb,var(--hw-room-stone-a) 70%,#fff 0%),color-mix(in srgb,var(--hw-room-stone-b) 90%,#000) 70%,var(--hw-room-near))}
.coalw.on::before{content:"";position:absolute;inset:-12px;background:radial-gradient(circle,color-mix(in srgb,var(--hw-room-fg0) calc(var(--hw-fire)*45%),transparent),transparent 66%);mix-blend-mode:screen}
.streak .cap{font:italic 600 19px var(--head);color:var(--acc)}
.hint{position:absolute;left:0;right:0;top:850px;text-align:center;z-index:30;font:600 10px var(--ui);letter-spacing:.24em;text-transform:uppercase;color:var(--ink3)}
.hint i{display:block;margin:0 auto 6px;width:1px;height:18px;background:linear-gradient(transparent,var(--acc))}
.fade{position:absolute;left:0;right:0;z-index:25;pointer-events:none;background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-wall-b) 0%,transparent),color-mix(in srgb,var(--hw-room-wall-b) 80%,transparent) 55%,var(--hw-room-wall-b) 90%)}
/* shelves */
.shtitle{position:absolute;left:64px;z-index:20}
.shtitle h2{font:600 42px/1 var(--head);color:var(--ink);letter-spacing:-.005em}
.shtitle p{font:italic 500 21px var(--head);color:var(--ink2);margin-top:6px}
.seeall{position:absolute;right:64px;z-index:20;font:600 11px var(--ui);letter-spacing:.16em;text-transform:uppercase;color:var(--acc)}
.alcove{position:absolute;left:36px;right:36px;border-radius:6px;overflow:hidden;
 background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-back) 55%,#000),var(--hw-room-back) 26%,color-mix(in srgb,var(--hw-room-back) 86%,#000));
 box-shadow:inset 0 14px 46px rgba(0,0,0,.45),inset 0 0 0 1px color-mix(in srgb,var(--hw-room-wood-hi) 18%,transparent),inset 0 -20px 40px color-mix(in srgb,var(--hw-room-glow) calc(var(--hw-lamp)*7%),transparent)}
.alcove i{position:absolute;inset:0;background:#fff;filter:url(#hw-f-plaster);mix-blend-mode:soft-light;opacity:.5}
.alcove b{position:absolute;inset:0;background:radial-gradient(60% 120% at 50% 100%,color-mix(in srgb,var(--hw-room-glow) calc(var(--hw-lamp)*16%),transparent),transparent 70%)}
.rail{position:absolute;left:30px;right:30px;height:20px;z-index:6;border-radius:3px;
 background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-wood-hi) 85%,var(--hw-room-wood)) 0,var(--hw-room-wood-hi) 2px,var(--hw-room-wood) 8px,color-mix(in srgb,var(--hw-room-wood) 60%,#000) 75%,color-mix(in srgb,var(--hw-room-wood) 40%,#000));
 box-shadow:0 1px 0 rgba(0,0,0,.5),0 22px 28px color-mix(in srgb,#000 calc(25% + var(--hw-vig-o)*35%),transparent)}
.rail::after{content:"";position:absolute;inset:0;background:#fff;filter:url(#hw-f-wood);mix-blend-mode:soft-light;opacity:.7;border-radius:3px}
.rail::before{content:"";position:absolute;left:0;right:0;top:0;height:1px;background:linear-gradient(90deg,color-mix(in srgb,#fff 30%,transparent),#fff2d0 80%,#fff);opacity:.8;z-index:2}
.bk{position:absolute;z-index:8}
.binner{position:absolute;inset:0;transform-origin:50% 100%}
.bcv{position:absolute;inset:0;border-radius:2px 3px 3px 2px;overflow:hidden;box-shadow:0 0 0 .5px rgba(0,0,0,.55)}
.btint{position:absolute;inset:0;border-radius:2px 3px 3px 2px;background:var(--hw-room-book-tint);mix-blend-mode:multiply;pointer-events:none}
.bpg{position:absolute;right:-5px;top:3px;bottom:1px;width:5px;background:repeating-linear-gradient(180deg,#f0e2c2 0 1px,#b8a07a 1px 2px);border-radius:0 2px 2px 0;transform:skewY(-5deg);transform-origin:left;box-shadow:inset -2px 0 3px rgba(0,0,0,.4)}
.bsh{position:absolute;left:-4px;right:-10px;bottom:-5px;height:12px;background:radial-gradient(closest-side,rgba(0,0,0,.75),transparent);z-index:-1;filter:blur(2px)}
.bwall{position:absolute;left:8px;right:-14px;top:10px;bottom:0;background:rgba(0,0,0,.5);filter:blur(7px);z-index:-2;border-radius:3px}
.lift{transform:translateY(-14px);filter:drop-shadow(0 14px 12px rgba(0,0,0,.45));z-index:12}
.plate{position:absolute;z-index:14;width:330px;padding:20px 22px 18px;border-radius:3px 3px 8px 8px;background:linear-gradient(180deg,var(--hw-room-paper),color-mix(in srgb,var(--hw-room-paper) 80%,var(--hw-room-glow)));
 box-shadow:0 18px 30px rgba(0,0,0,.34),0 0 0 1px rgba(140,90,30,.35),inset 0 0 0 4px var(--hw-room-paper),inset 0 0 0 5px rgba(140,90,30,.25);color:var(--hw-room-paper-ink)}
.plate:before,.plate:after{content:"";position:absolute;top:-9px;width:3px;height:10px;background:linear-gradient(90deg,#8a6a2a,#e0c070,#8a6a2a)}
.plate:before{left:44px}.plate:after{right:44px}
.plate .k{display:flex;justify-content:space-between;font:600 10px var(--ui);letter-spacing:.18em;text-transform:uppercase;color:var(--hw-room-paper-acc)}
.plate h3{font:700 30px/1.05 var(--head);margin:8px 0 2px}
.plate .au{font:italic 600 19px var(--head);color:var(--hw-room-paper-ink2);margin-bottom:9px}
.plate .rl{height:1px;background:linear-gradient(90deg,transparent,rgba(120,70,30,.5),transparent);margin-bottom:10px}
.plate p{font:400 15px/1.45 var(--body);margin-bottom:12px}
.plate .f{display:flex;justify-content:space-between;align-items:center;font:600 10.5px var(--ui);letter-spacing:.08em;text-transform:uppercase;color:var(--hw-room-paper-ink2)}
.plate .btn{height:32px;padding:0 18px;font-size:10.5px;background:var(--hw-room-paper-cta);color:#fff3e0;box-shadow:none}
.grain{position:absolute;inset:0;z-index:90;pointer-events:none;opacity:calc(.05 + (1 - min(1,var(--hw-lamp)))*.0);mix-blend-mode:soft-light;background:#fff;filter:url(#hw-f-paper)}
.vig{position:absolute;left:0;right:0;top:0;pointer-events:none;z-index:80;background:radial-gradient(120% 100% at 50% 45%,transparent 60%,color-mix(in srgb,var(--hw-room-vig-col) calc(var(--hw-vig-o)*40%),transparent))}
.concept{position:absolute;right:22px;z-index:95;font:500 10px var(--ui);letter-spacing:.14em;text-transform:uppercase;color:var(--ink3)}
'''
def HW(): return FLAME.replace('#f2b45a','#c8702a').replace('#fff0cf','#fff3d8')
HOURG='<svg width="13" height="17" viewBox="0 0 13 17" fill="none" stroke="currentColor" stroke-width="1.3"><path d="M1.5 1.5h10M1.5 15.5h10M2.5 1.5c0 4 3.5 5 4 7 .5-2 4-3 4-7M2.5 15.5c0-4 3.5-5 4-7 .5 2 4 3 4 7"/></svg>'
def coals(n=5,total=7): return ''.join(f'<div class="coalw {"on" if i<n else ""}"><div class="coal {"" if i<n else "off"}"></div></div>' for i in range(total))
def nav(compact=False):
    l=''.join(f'<span class="{"on" if x=="Discover" else ""}">{x}</span>' for x in ['Discover','Collections','Challenges','Community'])
    return f'<div class="nav glass"><div class="wordmark">{HW()}Hearthwrite</div><div class="links">{l}</div><div class="right"><span class="write">Write</span><div class="icon-btn">{SEARCH}</div><div class="avatar">T</div></div></div>'

def cover_html(i,cid,tier='shelf'):
    k,t,a,p=LIB[i%len(LIB)]; return enhanced(k,cid,t,a,p,tier=tier)
def book_html(i,w,h,cid,lean=0,style='',cls='',tier='shelf'):
    return (f'<div class="bk {cls}" style="width:{w}px;height:{h}px;{style}"><div class="bwall"></div><div class="binner" style="transform:rotate({lean}deg)">'
            f'<div class="bsh"></div><div class="bpg"></div><div class="bcv">{cover_html(i,cid,tier)}</div><div class="btint"></div></div></div>')

def shelves(W,RB,TT,rows_meta,per_row,width_scale,x0,props,gap=(14,20),plate=True,lamp_row=True,heights=(1.5,1.6)):
    html='';rnd=random.Random(21);xs_all=[]
    for si,(t,sub,st) in enumerate(rows_meta):
        rb=RB[si]
        html+=f'<div class="alcove" style="top:{rb-232}px;height:246px"><i></i><b></b></div><div class="shtitle" style="top:{TT[si]}px"><h2>{t}</h2><p>{sub}</p></div><div class="seeall" style="top:{TT[si]+18}px">See all &rsaquo;</div>'
        x=x0; widths=[118,126,112,124,130,116,122,120,114,124]; xs=[]
        for k in range(per_row):
            w=int(widths[(k+si*3)%10]*width_scale); h=int(w*rnd.uniform(*heights)); lean=0
            if si==0 and k==6: lean=-3.5
            if si==1 and k==5: lean=4
            cls='lift' if (plate and si==0 and k==2) else ''
            html+=book_html(st+k,w,h,f'b{si}x{k}',lean,f'left:{x}px;top:{rb-h}px',cls); xs.append((x,w,h)); x+=w+rnd.randint(*gap)
        xs_all.append(xs); html+=f'<div class="rail" style="top:{rb}px"></div>'
    return html,xs_all

def shelf_props(W,PH,RB,props):
    """SVG overlay: lamp on shelf 1, bookends + stacks (shared scene vocabulary)"""
    lb,ll,hd=lamp(1352,RB[0],.9,34,u='sl')
    o=f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{PH}" style="position:absolute;inset:0;z-index:12;pointer-events:none"><defs>{S.BC_DEFS().replace("id=\"rao\"","id=\"rao2\"").replace("id=\"rsl\"","id=\"rsl2\"").replace("id=\"rsr\"","id=\"rsr2\"").replace("id=\"rcg\"","id=\"rcg2\"")}</defs>'
    o+=lb
    # bookend + stack on shelf 2 right, bookend at right of shelf 3, leaning spine books on shelf 3 left? (kept minimal)
    o+=bookend(1300,RB[1],-1,46)
    if props=='blender': o+=f'<ellipse cx="1356" cy="{RB[1]-2}" rx="46" ry="5" fill="#000" opacity=".5" filter="url(#hw-f-blur4)"/><image href="blender/bookstack.webp" x="1306" y="{RB[1]-48}" width="100" height="49" style="filter:var(--hw-prop-filter)" data-hw-prop="blender"/>'
    else: o+=flat_stack(1356,RB[1],72)
    rnd=random.Random(5); q=''
    x=1316
    q=books_row(1300,1404,RB[2]-0,96,77,candle=0,pad_end=True)
    o+=f'<g>{q}</g>'
    o+=bookend(1408,RB[2],-1,50)
    o+='</svg>'
    # the lamp light layer sits above books
    o+=f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{PH}" style="position:absolute;inset:0;z-index:13;pointer-events:none">{ll}</svg>'
    return o

def desktop(time='dusk',pack='ember',props='svg',label=True,hero_only=False,focus=False):
    W=1440; HERO=900
    RB=[1310,1930,2440]; TT=[990,1610,2120]; PH=2620
    scene,fi=S.desktop_scene(W,HERO,props,prop_href='blender/')
    hero=f'<div style="position:absolute;left:0;top:0;width:{W}px;height:{HERO}px;overflow:hidden">{scene}</div>'
    day=(time=='day')
    greeting={'day':'Good morning.','dusk':'Good evening.','night':'Still up?'}[time]
    sub={'day':'The window is open, and your story is waiting on the desk.','dusk':'The lamp is lit, and your story is waiting on the desk.','night':'The fire is low, and your story is waiting on the desk.'}[time]
    hero+=f'''<div class="greet"><h1 data-probe>{greeting}</h1><p data-probe>{sub}</p></div>
<div class="note" style="left:898px;top:126px"><span class="pin"></span><div class="k" data-probe>Weekly prompt</div><h3 data-probe>The Thing They Left Behind</h3><div class="rule"></div><div class="ends" data-probe>{HOURG} Ends in 2 days</div><span class="cta" data-probe>Write your response</span></div>
<div class="stand" style="left:566px;top:394px"><div class="bookobj" style="width:158px;height:246px;transform:rotate(-1.5deg);filter:drop-shadow(0 12px 12px rgba(0,0,0,.42))">
<div class="pg"></div><div class="cv">{cover_html(0,'hb','hero')}</div><div class="tint"></div><div class="lit"></div></div></div>
<div class="plaque glass" style="left:508px;top:700px;width:580px;height:134px"><div class="ribbon" style="right:196px"><b>VII</b></div>
<div><div class="eyebrow" data-probe>On the desk</div><h2 data-probe>The Lantern Road</h2><div class="ch" data-probe>Chapter VII · The Long Way Down</div></div>
<div class="right"><span class="btn" data-probe>Continue</span><div class="prog"><i style="width:14%"></i></div></div></div>
<div class="streak glass" style="left:62px;top:778px;width:330px"><div class="t"><b data-probe>5-night streak</b><span data-probe>This week</span></div><div class="coals">{coals()}</div><div class="cap" data-probe>Light a coal tonight</div></div>
<div class="hint" data-probe><i></i>The shelves</div><div class="fade" style="top:770px;height:{HERO-770+10}px"></div>'''
    if hero_only:
        body=f'<div style="position:relative;width:{W}px;height:{HERO}px;overflow:hidden">{hero}{nav()}<div class="vig" style="height:{HERO}px"></div></div>'
        H=HERO
    else:
        # shelf wall below the hero: same wall tokens, pattern + plaster, no seam (hero fades into it)
        wall=(f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{PH-HERO}" style="position:absolute;left:0;top:{HERO-1}px"><defs><pattern id="spat" width="56" height="56" patternUnits="userSpaceOnUse"><g fill="none" stroke="{V("pat")}" stroke-width="1" style="opacity:var(--hw-pat-o)"><path d="M28 2 L54 28 L28 54 L2 28Z"/><circle cx="28" cy="28" r="2" fill="{V("pat")}"/></g></pattern></defs>'
              f'<rect width="{W}" height="{PH-HERO}" fill="{V("wall-b")}"/><rect width="{W}" height="{PH-HERO}" fill="url(#spat)"/><rect width="{W}" height="{PH-HERO}" fill="#fff" filter="url(#hw-f-plaster)" style="mix-blend-mode:soft-light;opacity:.5"/>'
              f'<rect y="{PH-HERO-70}" width="{W}" height="70" fill="{S.mx(V("wall-b"),V("near"),.35)}"/><rect y="{PH-HERO-70}" width="{W}" height="1.5" fill="{V("wood-hi")}" opacity=".35"/></svg>')
        meta=[('Popular this week','What the hearth is reading tonight',0),('Hidden gems','Quiet ones worth finding',9),('Fresh from the community','New voices, first chapters',17)]
        sh,xs=shelves(W,RB,TT,meta,9,.93,66,props,plate=not focus)
        x2,w2,h2=xs[0][2]
        plate=f'''<div class="plate" style="left:{x2-60}px;top:{RB[0]+30}px"><div class="k"><span>Fantasy · Ongoing</span><span>No. 0417</span></div><h3 data-probe>The Gilded Hour</h3><div class="au">by R. Okafor</div><div class="rl"></div><p>A clockmaker’s apprentice finds a watch that runs an hour ahead of the world, and learns what it costs to be early.</p><div class="f"><span>4.7 ★ · 18k readers · 42 ch.</span><span class="btn">Read</span></div></div>'''
        plate='' if focus else plate
        body=(f'<div style="position:relative;width:{W}px;height:{PH}px;overflow:hidden">{wall}{sh}{shelf_props(W,PH,RB,props)}{plate}{hero}{nav()}<div class="vig" style="height:{HERO}px;-webkit-mask-image:linear-gradient(#000 62%,transparent 98%)"></div>'
              f'<div class="grain"></div>'+(f'<div class="concept" style="top:{PH-30}px">Concept mockup · placeholder content · {time} · {pack}{" · Blender props" if props=="blender" else ""}</div>' if label else '')+'</div>')
        H=PH
    return page(body,time,pack,W)

def page(body,time,pack,W):
    return (f'<!doctype html><html><head><meta charset="utf-8"><title>Home v2 {time} {pack}</title><style>{FONTS}{token_css(packs=(pack,),times=(time,))}{CSS}html,body{{width:{W}px}}</style></head>'
            f'<body><div class="hw-room hw-home" data-hw-theme="{pack}" data-hw-time="{time}">{hw_defs()}{body}</div></body></html>')

if __name__=='__main__':
    time,pack,dev=sys.argv[1:4]; props=sys.argv[4] if len(sys.argv)>4 else 'svg'
    out=f'home-v2-{dev}-{time}-{pack}{"-bl" if props=="blender" else ""}.html'
    if dev=='desktop': h=desktop(time,pack,props)
    elif dev=='hero': h=desktop(time,pack,props,hero_only=True); out=f'home-v2-hero-{time}-{pack}{"-bl" if props=="blender" else ""}.html'
    else:
        import build_phone; h=build_phone.phone(time,pack,props)
    open(os.path.join(HTML_DIR,out),'w').write(h); print(os.path.join(HTML_DIR,out),len(h))
