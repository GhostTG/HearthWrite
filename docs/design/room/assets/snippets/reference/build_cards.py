import random, sys
from rooms import *
from geo import *
from booklib import book_html, LIB
from covers import cover
from common import nav, page
css=open('geo.css').read()+open('shelves.css').read()+open('cards.css').read()
M=MODES['dusk']; u='c'
K,T,AU,PAL=LIB[1]
SYN="A cartographer's apprentice inherits a map that redraws itself every time the village burns. Three winters to learn why."
ORDER=[0,2,1,3,4,5,6,7,8,9,10]; WID=[112,120,120,116,124,114,118,122,112,120,116]
HEI=[188,196,196,182,200,186,192,190,176,198,184]
ACT=2; GAP=16; X0=64

def geom():
    xs=[];x=X0
    for i,w in enumerate(WID): xs.append(x); x+=w+GAP
    return xs
XS=geom()

def scene(W,H,rb,title='Popular this week',sub='What the hearth is reading tonight',shift=None,dimf=None,extra_gap=False,lamp_on=True,next_title=True):
    """returns html for backdrop+alcove+neighbour books+rail. active book omitted (drawn by variant)"""
    shift=shift or {}
    h=f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" class="back"><defs>{filters(u)}</defs>{wall(u,M,W,H,H+200)}</svg>'
    top=rb-338
    h+=f'<div class="alcove" style="top:{top}px;height:{rb-top+14}px"></div>'
    h+=f'<div class="shtitle" style="top:{top-92}px"><h2>{title}</h2><p>{sub}</p></div><div class="seeall" style="top:{top-72}px">See all &rsaquo;</div>'
    for k in range(len(ORDER)):
        if k==ACT: continue
        w,hh=WID[k],HEI[k]; lean=-3 if k==7 else 0
        dx=shift.get(k,0)
        st=f'left:{XS[k]+dx}px;top:{rb-hh}px'
        if dimf is not None: st+=f';filter:brightness({dimf})'
        h+=book_html(ORDER[k],w,hh,f'n{k}',lean,st)
        h+=f'<div class="bgl" style="left:{XS[k]+dx-6}px;width:{w+12}px;top:{rb-10}px"></div>'
    h+=f'<div class="rail" style="top:{rb}px"></div>'
    if next_title:
        t2=rb+(290 if extra_gap else 130)
        h+=f'<div class="alcove" style="top:{t2+86}px;height:300px"></div><div class="shtitle" style="top:{t2}px"><h2>Hidden gems</h2><p>Quiet ones worth finding</p></div>'
    return h

def lampov(W,rb,x=1130):
    lb,ll,hd=lamp(u,M,x,rb,.95,face=34)
    return f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{rb+30}" style="position:absolute;inset:0;z-index:12;pointer-events:none"><defs>{filters(u)}<clipPath id="{u}clip"><rect x="0" y="0" width="{W}" height="{rb+20}"/></clipPath></defs><g clip-path="url(#{u}clip)">{lb}{ll}</g></svg>'

def active3d(x,rb,w,h,tf,z=30,extra=''):
    return f'''<div class="stage" style="left:{x}px;top:{rb-h}px;width:{w}px;height:{h}px;z-index:{z}"><div class="box" style="transform:{tf}">
<div class="spine3"><div class="t">{T.replace('|',' ').replace('&amp;','&')}</div><div class="band" style="top:10%"></div><div class="band" style="bottom:10%"></div><div class="lit"></div></div>
<div class="pgs"></div>
<div class="front"><div class="bcv" style="position:absolute;inset:0">{cover(K,'act'+str(z),T,AU,PAL)}</div><div class="bsp"></div><div class="btp"></div><div class="bev"></div></div>{extra}</div></div>'''

def plate(x,rb,w=318):
    return f'''<div class="plate" style="left:{x}px;top:{rb+16}px;width:{w}px"><div class="holder"><i style="left:12px"></i><i style="right:12px"></i></div><div class="paper">
<div class="k"><span>Fantasy · Ongoing</span><span>No. 0417</span></div><h3>Ash &amp; Ember</h3><div class="au">by J. Veloso</div>
<div class="rule"><svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><path d="M5 0l2 5-2 5-2-5z"/></svg></div>
<div class="syn">{SYN}</div>
<div class="ft"><span>4.7 ★ · 18k readers · 42 ch.</span><span class="go sm">Read</span></div></div></div>'''

def build_A(W=1200,H=920,rb=520,state='hover',cap=True):
    x=XS[ACT];w,h=WID[ACT],HEI[ACT]
    shift={0:-6,1:-12,3:16,4:10} if state in('hover','focus','pressed') else {}
    body=scene(W,H,rb,shift=shift,dimf=.82 if state!='rest' else None,extra_gap=True)+lampov(W,rb)
    if state=='rest':
        body+=active3d(x,rb,w,h,'none')
    elif state in('hover','focus'):
        body+=active3d(x-2,rb,w,h,'translateZ(80px) translateY(-8px) rotateY(30deg) scale(1.06)',z=30)
        body+=f'<div class="floor-glow" style="left:{x-30}px;width:{w+90}px;top:{rb-14}px;height:34px;z-index:31"></div>'
        body+=plate(x-96,rb)
        if state=='focus':
            body+=f'<div class="kring" style="left:{x-26}px;top:{rb-h-22}px;width:{w+78}px;height:{h+32}px;z-index:44"></div><div class="kbhint" style="left:{x-26}px;top:{rb-h-52}px">Enter · open &nbsp;·&nbsp; ← → browse</div>'
    elif state=='pressed':
        body+=active3d(x,rb,w,h,'translateZ(34px) translateY(2px) rotateY(12deg) scale(.99)',z=30)
        body+=plate(x-96,rb)
    return body

def build_B(W=1200,H=920,rb=520):
    x=XS[ACT];w,h=WID[ACT],HEI[ACT]
    body=scene(W,H,rb,dimf=.42)+lampov(W,rb)
    top=rb-338
    body+=f'<div class="dim" style="left:36px;right:36px;top:{top}px;height:{rb-top}px;background:rgba(6,3,2,.34);z-index:20"></div>'
    cx=x+w/2
    body+=f'''<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" style="position:absolute;inset:0;z-index:26;pointer-events:none"><defs>{filters(u)}{lg('spl',0,0,0,1,[(0,'#ffe2a0',.0),(.25,'#ffe2a0',.30),(1,'#ffd08a',.65)])}{rgb('spp',[(0,'#ffd98a',.8),(1,'#ffd98a',0)])}<clipPath id="spc"><rect x="36" y="{top}" width="{W-72}" height="{rb-top+4}"/></clipPath></defs>
<g clip-path="url(#spc)" style="mix-blend-mode:screen"><polygon points="{cx-22},{top} {cx+22},{top} {cx+w*.9},{rb} {cx-w*.9},{rb}" fill="url(#spl)" filter="url(#{u}b8)"/>
<ellipse cx="{cx}" cy="{rb-4}" rx="{w*1.2}" ry="18" fill="url(#spp)"/></g></svg>'''
    body+=active3d(x,rb,w,h,'translateY(-34px) scale(1.07)',z=34).replace('class="stage"','class="stage" ')
    body+=f'<div class="floor-glow" style="left:{x-10}px;width:{w+20}px;top:{rb-12}px;height:28px;z-index:33"></div>'
    cx2=x+w+46; cy=rb-h-86
    body+=f'''<div class="ccard" style="left:{cx2}px;top:{cy}px"><div class="red"></div><div class="mar"></div>
<div class="cn">FIC · VEL</div><div class="cn2">No. 0417</div><div class="ttl">ASH &amp; EMBER</div>
<div class="body">Veloso, J. — fantasy, ongoing<br>A cartographer's apprentice<br>inherits a map that redraws<br>itself whenever the village burns.<br>42 ch. · 4.7 ★ · 18k readers</div>
<div class="stamp">READ →</div><div class="hole"></div></div>'''
    return body

def flyleaf(syn=SYN):
    return f'''<div class="board"></div><div class="pg l"><svg width="100%" height="100%" viewBox="0 0 290 330" preserveAspectRatio="none" style="position:absolute;inset:0"><defs><pattern id="ep" width="34" height="34" patternUnits="userSpaceOnUse"><path d="M17 2 L32 17 L17 32 L2 17Z" fill="none" stroke="#f2c880" stroke-width="1" opacity=".5"/><circle cx="17" cy="17" r="2.4" fill="#f2c880" opacity=".6"/><path d="M0 0H34M0 34H34" stroke="#f2c880" stroke-width=".4" opacity=".25"/></pattern></defs><rect width="290" height="330" fill="url(#ep)"/></svg>
<div class="exl"><div class="e">Ex Libris</div><div class="n">Ash &amp; Ember</div><div class="s">No. 0417 · J. Veloso</div></div></div>
<div class="pg r fl"><div class="k">Fantasy · Ongoing</div><h3>Ash &amp; Ember</h3><div class="au">by J. Veloso</div>
<div class="orn2"><i></i><svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><path d="M5 0l2 5-2 5-2-5z"/></svg><i></i></div>
<div class="syn">{syn}</div>
<div class="meta"><span>4.7 ★</span><span>·</span><span>42 chapters</span><span>·</span><span>18k readers</span></div>
<div class="acts"><span class="go">Begin reading</span><span class="plus">+ Shelf</span></div><div class="stack"></div></div>'''

def build_C(W=1200,H=920,rb=520):
    x=XS[ACT];w,h=WID[ACT],HEI[ACT]
    sw=580; sh=330
    sx=x-8
    shift={}
    for k in range(len(ORDER)):
        if k<ACT: shift[k]=-4
        elif k>ACT: shift[k]=(sx+sw+GAP)-XS[ACT+1]
    body=scene(W,H,rb,shift=shift,dimf=.85)+lampov(W,rb)
    body+=f'<div class="spread" style="left:{sx}px;top:{rb-sh}px;width:{sw}px;height:{sh}px">{flyleaf()}</div>'
    body+=f'<div class="floor-glow" style="left:{sx}px;width:{sw}px;top:{rb-16}px;height:36px;z-index:43"></div>'
    return body

def wrap(name,body,W,H,capt,capsub):
    html=page(name,body+nav('')+'<div class="vig"></div>'+f'<div class="cap">{capt}<b>{capsub}</b></div>',css,W,H)
    open(f'{name}.html','w').write(html)

if __name__=='__main__':
    W,H=1200,920
    wrap('shelf-card-a',build_A(W,H),W,H,'A · Pull &amp; bookplate','book slides forward, spine lights, label hangs under the rail')
    wrap('shelf-card-b',build_B(W,H),W,H,'B · Lamp-lit lift','shelf dims, spotlight, floating catalog card')
    wrap('shelf-card-c',build_C(W,H),W,H,'C · Open to the flyleaf','book opens in place to a jacket-flap spread')
    for st in ('rest','hover','focus','pressed'):
        wrap('state-'+st,build_A(W,H,520,st),W,H,'state '+st,'')
