"""Story preview modal + shelf hover/focus state mockups.
usage: python3 build_modal.py <modal|hover|phone> <day|dusk> [pack]  -> html/modal-<kind>-<time>.html  (render with shot_clip.py)"""
import sys,os,re
from build_home_v2 import *
import build_phone as BP
from build_shelf_detail import BOOKS
W=1440; RB0=1310; SEL=2
FOLLOW='<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="8" r="3.6"/><path d="M3.5 20c.4-3.6 3.1-5.8 6.5-5.8 1.3 0 2.4.3 3.4.8M18 14v6M15 17h6"/></svg>'
FOLLOWING='<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="8" r="3.6"/><path d="M3.5 20c.4-3.6 3.1-5.8 6.5-5.8 1.3 0 2.4.3 3.4.8M15 17.5l2.4 2.4L21.5 15"/></svg>'
HEART='<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2z"/></svg>'
SHARE='<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 13v5.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V13"/></svg>'
CLOSE='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M5 5l14 14M19 5 5 19"/></svg>'
CSSM=r'''
.dim{filter:brightness(.46) saturate(.7)}
svg[style*="z-index:12"]{filter:brightness(.5) saturate(.8)}
svg[style*="z-index:13"]{opacity:.25}
.bk.lift{transform:translateY(-12px);filter:brightness(1.14) drop-shadow(0 14px 12px rgba(0,0,0,.45)) drop-shadow(0 0 18px color-mix(in srgb,var(--hw-room-glow) 38%,transparent))}
.scrim{position:absolute;left:0;z-index:100;background:color-mix(in srgb,var(--hw-room-near) 58%,transparent);-webkit-backdrop-filter:blur(9px) saturate(.9);backdrop-filter:blur(9px) saturate(.9)}
.mdl{position:absolute;z-index:110;display:flex;overflow:hidden;border-radius:22px;color:var(--ink);
 background:linear-gradient(160deg,color-mix(in srgb,var(--hw-room-wall-a) 94%,var(--hw-room-near)),color-mix(in srgb,var(--hw-room-wall-b) 96%,var(--hw-room-near)));
 box-shadow:0 40px 90px rgba(0,0,0,.55),0 0 0 1px color-mix(in srgb,var(--hw-room-wood-hi) 38%,transparent),inset 0 1px 0 rgba(255,255,255,.28)}
.mdl>i{position:absolute;inset:0;background:#fff;filter:url(#hw-f-plaster);mix-blend-mode:soft-light;opacity:.45;pointer-events:none}
.niche{position:relative;flex:none;width:360px;overflow:hidden;
 background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-back) 50%,#000),var(--hw-room-back) 30%,color-mix(in srgb,var(--hw-room-back) 78%,#000));box-shadow:inset -14px 0 30px rgba(0,0,0,.35),inset 0 12px 40px rgba(0,0,0,.45)}
.niche::before{content:"";position:absolute;inset:0;background:radial-gradient(60% 75% at 50% 4%,color-mix(in srgb,var(--hw-room-glow) 52%,transparent),transparent 72%);mix-blend-mode:screen}
.fix{position:absolute;left:50%;top:0;width:150px;margin-left:-75px;height:34px}
.ledge{position:absolute;left:30px;right:30px;bottom:60px;height:26px;border-radius:3px;z-index:3;
 background:linear-gradient(180deg,var(--hw-room-wood-hi) 0,var(--hw-room-wood-hi) 2px,var(--hw-room-wood) 8px,color-mix(in srgb,var(--hw-room-wood) 55%,#000));box-shadow:0 1px 0 rgba(0,0,0,.6),0 18px 22px rgba(0,0,0,.5)}
.ledge::after{content:"";position:absolute;left:50%;top:11px;width:70px;height:8px;margin-left:-35px;border-radius:1px;background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-glow) 70%,#fff 15%),color-mix(in srgb,var(--hw-room-glow) 50%,var(--hw-room-wood)))}
.mcov{position:absolute;left:50%;margin-left:-122px;bottom:86px;width:244px;height:380px;z-index:2}
.mcov .bookobj{filter:drop-shadow(0 10px 16px rgba(0,0,0,.55)) drop-shadow(0 0 22px color-mix(in srgb,var(--hw-room-glow) 28%,transparent))}
.mcov .rim{position:absolute;inset:0;border-radius:2px 4px 4px 2px;pointer-events:none;background:linear-gradient(98deg,transparent 62%,color-mix(in srgb,var(--hw-room-glow) 42%,transparent) 96%,color-mix(in srgb,#fff 40%,var(--hw-room-glow)) 100%);mix-blend-mode:screen}
.mcov .cs{position:absolute;left:-12px;right:-22px;bottom:-8px;height:18px;background:radial-gradient(closest-side,rgba(0,0,0,.7),transparent);z-index:-1}
.mcov .bookobj .pg{width:9px;right:-9px}
.mbody{position:relative;flex:1;padding:40px 52px 38px 46px}
.mx{position:absolute;right:18px;top:18px;width:44px;height:44px;border-radius:50%;display:grid;place-items:center;color:var(--ink);background:color-mix(in srgb,var(--ink) 10%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--ink) 22%,transparent)}
.chips{display:flex;gap:8px;align-items:center;padding-right:56px}
.mc{display:inline-flex;align-items:center;gap:7px;height:28px;padding:0 13px;border-radius:999px;font:600 10.5px var(--ui);letter-spacing:.12em;text-transform:uppercase;color:var(--ink);background:color-mix(in srgb,var(--ink) 9%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--ink) 20%,transparent)}
.mc i{width:7px;height:7px;border-radius:50%;background:var(--hw-room-cta);box-shadow:0 0 8px var(--hw-room-cta)}
.mbody h2{font:600 62px/1 var(--head);letter-spacing:-.012em;margin:20px 0 4px;color:var(--ink)}
.mbody .by{font:italic 500 26px var(--head);color:var(--ink2)}
.stats{display:flex;gap:34px;margin:22px 0 18px;padding:14px 0;border-top:1px solid color-mix(in srgb,var(--ink) 16%,transparent);border-bottom:1px solid color-mix(in srgb,var(--ink) 16%,transparent)}
.stats b{display:block;font:600 30px/1 var(--head);color:var(--ink)}
.stats span{display:block;margin-top:5px;font:600 10px var(--ui);letter-spacing:.16em;text-transform:uppercase;color:var(--ink3)}
.tags{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.tags span{font:italic 600 18px var(--head);color:var(--ink2);padding:0 4px;border-bottom:1px dotted color-mix(in srgb,var(--ink2) 55%,transparent)}
.syn{font:400 18px/1.55 var(--body);color:var(--ink);max-width:560px}
.acts{display:flex;align-items:center;gap:12px;margin-top:24px}
.btn2{white-space:nowrap;display:inline-flex;align-items:center;height:50px;padding:0 24px;border-radius:999px;font:600 13px var(--ui);letter-spacing:.1em;text-transform:uppercase;color:var(--ink);box-shadow:inset 0 0 0 1.5px color-mix(in srgb,var(--ink) 40%,transparent)}
.fbtn{white-space:nowrap;display:inline-flex;align-items:center;gap:9px;height:50px;padding:0 20px 0 17px;border-radius:999px;font:600 13px var(--ui);letter-spacing:.1em;text-transform:uppercase;color:var(--ink);background:color-mix(in srgb,var(--ink) 9%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--ink) 26%,transparent)}
.fbtn.on{background:color-mix(in srgb,var(--hw-room-cta) 22%,transparent);box-shadow:inset 0 0 0 1.5px var(--hw-room-accent)}
.ib{width:46px;height:46px;border-radius:50%;display:grid;place-items:center;color:var(--ink);background:color-mix(in srgb,var(--ink) 9%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--ink) 22%,transparent)}
.vlink{white-space:nowrap;margin-left:auto;font:600 12px var(--ui);letter-spacing:.12em;text-transform:uppercase;color:var(--acc);border-bottom:1px solid color-mix(in srgb,var(--acc) 60%,transparent);padding-bottom:3px}
/* phone sheet */
.sheet{position:absolute;left:0;right:0;z-index:110;border-radius:24px 24px 0 0;color:var(--ink);overflow:hidden;
 background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-wall-a) 94%,var(--hw-room-near)),color-mix(in srgb,var(--hw-room-wall-b) 96%,var(--hw-room-near)));box-shadow:0 -24px 60px rgba(0,0,0,.5),0 -1px 0 color-mix(in srgb,var(--hw-room-wood-hi) 45%,transparent),inset 0 1px 0 rgba(255,255,255,.28)}
.sheet>i{position:absolute;inset:0;background:#fff;filter:url(#hw-f-plaster);mix-blend-mode:soft-light;opacity:.45;pointer-events:none}
.grab{width:42px;height:5px;border-radius:3px;margin:9px auto 0;background:color-mix(in srgb,var(--ink) 38%,transparent)}
.sheet .mx{top:12px;right:12px;width:44px;height:44px}
.shead{display:flex;gap:16px;padding:18px 18px 0 20px;position:relative}
.sniche{position:relative;flex:none;width:132px;height:190px;border-radius:10px;overflow:hidden;background:linear-gradient(180deg,color-mix(in srgb,var(--hw-room-back) 50%,#000),color-mix(in srgb,var(--hw-room-back) 78%,#000));box-shadow:inset 0 8px 24px rgba(0,0,0,.45),inset 0 0 0 1px color-mix(in srgb,var(--hw-room-wood-hi) 30%,transparent)}
.sniche::before{content:"";position:absolute;inset:0;background:radial-gradient(70% 70% at 50% 0%,color-mix(in srgb,var(--hw-room-glow) 48%,transparent),transparent 75%);mix-blend-mode:screen}
.sniche .ledge{left:8px;right:8px;bottom:12px;height:14px}.sniche .ledge::after{display:none}
.sniche .mcov{width:100px;height:156px;margin-left:-50px;bottom:24px}
.shead .t{padding-top:10px;min-width:0}
.sheet h2{font:600 34px/1 var(--head);margin:10px 0 3px;letter-spacing:-.01em;padding-right:36px}
.sheet .by{font:italic 500 19px var(--head);color:var(--ink2)}
.sheet .mc{height:26px;font-size:9.5px;padding:0 10px}
.sstats{display:flex;justify-content:space-between;margin:14px 20px 0;padding:11px 0;border-top:1px solid color-mix(in srgb,var(--ink) 16%,transparent);border-bottom:1px solid color-mix(in srgb,var(--ink) 16%,transparent)}
.sstats b{display:block;font:600 22px/1 var(--head)}.sstats span{display:block;margin-top:4px;font:600 8.5px var(--ui);letter-spacing:.14em;text-transform:uppercase;color:var(--ink3)}
.sheet .tags{margin:12px 20px 10px;gap:4px 8px}.sheet .tags span{font-size:16px}
.sheet .syn{font-size:15.5px;line-height:1.45;margin:0 20px;max-width:none;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.sheet .acts{margin:14px 20px 0;gap:10px}.sheet .btn{flex:1;justify-content:center;height:50px;padding:0}
.sheet .btn2{height:50px;padding:0 16px}.sheet .ib{width:50px;height:50px}
.sheet .vlink{display:block;text-align:center;margin:14px auto 0;width:max-content}
'''
SYN='A clockmaker’s apprentice finds a watch that runs an hour ahead of the world, and learns what it costs to be early. When the hour begins to bleed into tomorrow, the whole town of Brasswick has to decide whether it wants to know.'
def focus_books(html,n,sel=SEL):
    parts=html.split('<div class="bk ')
    for i in range(1,n+1):
        parts[i]=('lift' if i-1==sel else 'dim')+parts[i][parts[i].index('"'):] if False else parts[i]
    out=parts[0]
    for i,p in enumerate(parts[1:],start=1):
        if i<=n:
            cls='lift' if i-1==sel else 'dim'
            p=cls+p[p.index('"'):]   # replace existing class value (empty or 'lift')
        out+='<div class="bk '+p
    return out
def light(lx,RB,aw,x0=36,hw=60):
    return (f'<svg style="position:absolute;left:0;top:0;width:100%;height:100%;z-index:11;pointer-events:none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="cone" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{V("glow")}" stop-opacity=".85"/><stop offset="1" stop-color="{V("glow")}" stop-opacity=".14"/></linearGradient><clipPath id="alc"><rect x="{x0}" y="{RB-232}" width="{aw}" height="246"/></clipPath></defs>'
        f'<g clip-path="url(#alc)"><polygon points="{lx-26},{RB-218} {lx+26},{RB-218} {lx+hw*1.1:.0f},{RB} {lx-hw*1.1:.0f},{RB}" fill="url(#cone)" style="mix-blend-mode:screen"/></g>'
        f'<path d="M{lx},{RB-232} V{RB-222} Q{lx},{RB-214} {lx+10},{RB-214}" stroke="{S.mx(V("glow"),V("wood"),.55)}" stroke-width="3" fill="none"/>'
        f'<rect x="{lx-52}" y="{RB-219}" width="104" height="9" rx="4.5" fill="{S.mx(V("glow"),V("wood"),.5)}"/><rect x="{lx-52}" y="{RB-219}" width="104" height="2" rx="1" fill="#fff" opacity=".5"/><ellipse cx="{lx}" cy="{RB-209}" rx="46" ry="3" fill="{V("lamp-mid")}"/></svg>')
def fixture():
    g=S.mx(V("glow"),V("wood"),.5)
    return (f'<svg class="fix" viewBox="0 0 150 34" xmlns="http://www.w3.org/2000/svg"><path d="M75 0V12" stroke="{g}" stroke-width="3"/><rect x="26" y="12" width="98" height="9" rx="4.5" fill="{g}"/><rect x="26" y="12" width="98" height="2" rx="1" fill="#fff" opacity=".5"/><ellipse cx="75" cy="22" rx="44" ry="3" fill="{V("lamp-mid")}"/></svg>')
def cover(cid,w,h):
    return (f'<div class="mcov"><div class="cs"></div><div class="bookobj" style="width:{w}px;height:{h}px;transform:rotate(-1deg)"><div class="pg"></div><div class="cv">{cover_html(SEL,cid,"hero")}</div><div class="tint"></div><div class="lit"></div><div class="rim"></div></div></div>')
def inject(html,css,markup):
    html=html.replace('</style>',css+'</style>',1)
    i=html.rindex('</div></body>'); return html[:i]+markup+html[i:]
def build(kind,time,pack='ember'):
    if kind in('modal','hover'):
        h=desktop(time,pack,'blender',label=False,focus=True)
        h=focus_books(h,9)
        bx,bw,bh=BOOKS[SEL]; lx=int(bx+bw/2)
        mk=light(lx,RB0,1368)
        if kind=='hover':
            y0=960; return inject(h,CSSM,mk),y0
        y0=860
        body=(f'<div class="scrim" style="top:{y0}px;width:1440px;height:900px"></div>'
          f'<div class="mdl" role="dialog" aria-modal="true" aria-labelledby="mt" style="left:190px;top:{y0+140}px;width:1060px;height:620px"><i></i>'
          f'<div class="niche">{fixture()}{cover("mc",244,380)}<div class="ledge"></div></div>'
          f'<div class="mbody"><span class="mx" role="button" aria-label="Close">{CLOSE}</span>'
          f'<div class="chips"><span class="mc" data-probe>Fantasy</span><span class="mc" data-probe><i></i>Ongoing</span><span class="mc" data-probe>Teen+</span></div>'
          f'<h2 id="mt" data-probe>The Gilded Hour</h2><div class="by" data-probe>by R. Okafor</div>'
          f'<div class="stats"><div><b data-probe>4.7 ★</b><span data-probe>2.1k ratings</span></div><div><b data-probe>42</b><span data-probe>Chapters</span></div><div><b data-probe>18k</b><span data-probe>Readers</span></div><div><b data-probe>2 days</b><span data-probe>Last updated</span></div></div>'
          f'<div class="tags"><span data-probe>cozy mystery</span><span data-probe>slow burn</span><span data-probe>found family</span><span data-probe>clockwork</span></div>'
          f'<p class="syn" data-probe>{SYN}</p>'
          f'<div class="acts"><span class="btn" data-probe>Read</span><span class="btn2" data-probe>Add to shelf</span><span class="fbtn{" on" if time=="day" else ""}" role="button" aria-pressed="{"true" if time=="day" else "false"}" data-probe>{FOLLOWING if time=="day" else FOLLOW}{"Following" if time=="day" else "Follow"}</span><span class="ib" aria-label="Share">{SHARE}</span></div><span class="vlink" data-probe style="display:inline-block;margin-top:20px">View story page &rarr;</span></div></div>')
        return inject(h,CSSM,mk+body),y0
    # phone
    h=BP.phone(time,pack,'blender'); h=focus_books(h,4)
    px=22+2*112+50; RB=1180
    y0=1000
    mk=(f'<svg style="position:absolute;left:0;top:0;width:100%;height:100%;z-index:11;pointer-events:none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="cone" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{V("glow")}" stop-opacity=".6"/><stop offset="1" stop-color="{V("glow")}" stop-opacity=".05"/></linearGradient><clipPath id="alc"><rect x="0" y="{RB-188}" width="390" height="202"/></clipPath></defs>'
        f'<g clip-path="url(#alc)"><polygon points="{px-22},{RB-176} {px+22},{RB-176} {px+60},{RB} {px-60},{RB}" fill="url(#cone)" style="mix-blend-mode:screen"/></g>'
        f'<rect x="{px-40}" y="{RB-182}" width="80" height="7" rx="3.5" fill="{S.mx(V("glow"),V("wood"),.5)}"/><rect x="{px-40}" y="{RB-182}" width="80" height="1.6" fill="#fff" opacity=".5"/></svg>')
    top=y0+236
    body=(f'<div class="scrim" style="top:{y0}px;width:390px;height:844px"></div>'
      f'<div class="sheet" role="dialog" aria-modal="true" aria-labelledby="mt" style="top:{top}px;height:608px"><i></i><div class="grab"></div><span class="mx" role="button" aria-label="Close">{CLOSE}</span>'
      f'<div class="shead"><div class="sniche"><div class="mcov">{""}<div class="cs"></div><div class="bookobj" style="width:100px;height:156px;transform:rotate(-1deg)"><div class="pg"></div><div class="cv">{cover_html(SEL,"mc","hero")}</div><div class="tint"></div><div class="lit"></div><div class="rim"></div></div></div><div class="ledge"></div></div>'
      f'<div class="t"><div class="chips" style="padding-right:0;flex-wrap:wrap;gap:6px"><span class="mc" data-probe>Fantasy</span><span class="mc" data-probe><i></i>Ongoing</span></div><h2 id="mt" data-probe>The Gilded Hour</h2><div class="by" data-probe>by R. Okafor</div></div></div>'
      f'<div class="sstats"><div><b data-probe>4.7 ★</b><span data-probe>Rating</span></div><div><b data-probe>42</b><span data-probe>Chapters</span></div><div><b data-probe>18k</b><span data-probe>Readers</span></div><div><b data-probe>2d</b><span data-probe>Updated</span></div></div>'
      f'<div class="tags"><span data-probe>cozy mystery</span><span data-probe>slow burn</span><span data-probe>found family</span></div>'
      f'<p class="syn" data-probe>{SYN}</p>'
      f'<div class="acts" style="flex-wrap:wrap"><span class="btn" data-probe style="flex:1 1 100%">Read</span><span class="btn2" data-probe style="flex:1">Add to shelf</span><span class="fbtn" role="button" aria-pressed="false" data-probe>{FOLLOW}Follow</span><span class="ib" aria-label="Share">{SHARE}</span></div>'
      f'<span class="vlink" data-probe>View story page &rarr;</span></div>')
    return inject(h,CSSM,mk+body),y0
if __name__=='__main__':
    kind,time=sys.argv[1:3]; pack=sys.argv[3] if len(sys.argv)>3 else 'ember'
    h,y0=build(kind,time,pack); out=os.path.join(HTML_DIR,f'modal-{kind}-{time}.html'); open(out,'w').write(h); print(out,y0)
