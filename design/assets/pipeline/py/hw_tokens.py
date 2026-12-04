"""HearthWrite Room token generator.
Time palettes (day/dusk/night, ember reference values) + pack scene seeds (ember/cinder/midnight/parchment)
-> room-tokens.css.  Scene/page markup references ONLY these CSS vars (no hex).  Hex lives here and in the CSS this writes.
"""
import math, colorsys

# ---------------- colour helpers (sRGB hex <-> OKLCH)
def _h2rgb(c):
    c=c.lstrip('#'); c=''.join(x*2 for x in c) if len(c)==3 else c
    return [int(c[i:i+2],16)/255 for i in (0,2,4)]
def _lin(v): return v/12.92 if v<=.04045 else ((v+.055)/1.055)**2.4
def _gam(v): v=max(0,min(1,v)); return 12.92*v if v<=.0031308 else 1.055*v**(1/2.4)-.055
def to_oklch(hexc):
    r,g,b=[_lin(x) for x in _h2rgb(hexc)]
    l=.4122214708*r+.5363325363*g+.0514459929*b; m=.2119034982*r+.6806995451*g+.1073969566*b; s=.0883024619*r+.2817188376*g+.6299787005*b
    l,m,s=[x**(1/3) for x in (l,m,s)]
    L=.2104542553*l+.793617785*m-.0040720468*s; a=1.9779984951*l-2.428592205*m+.4505937099*s; b_=.0259040371*l+.7827717662*m-.808675766*s
    return L,math.hypot(a,b_),math.degrees(math.atan2(b_,a))%360
def from_oklch(L,C,h):
    a=C*math.cos(math.radians(h)); b=C*math.sin(math.radians(h))
    l=(L+.3963377774*a+.2158037573*b)**3; m=(L-.1055613458*a-.0638541728*b)**3; s=(L-.0894841775*a-1.291485548*b)**3
    r=4.0767416621*l-3.3077115913*m+.2309699292*s; g=-1.2684380046*l+2.6097574011*m-.3413193965*s; bb=-.0041960863*l-.7034186147*m+1.707614701*s
    return '#%02x%02x%02x'%tuple(round(_gam(_x)*255) for _x in (r,g,bb))
def lum(hexc):
    r,g,b=[_lin(x) for x in _h2rgb(hexc)]; return .2126*r+.7152*g+.0722*b
def contrast(a,b):
    la,lb=lum(a),lum(b); hi,lo=max(la,lb),min(la,lb); return (hi+.05)/(lo+.05)

# ---------------- time palettes (ember reference). kinds: S struct, L light, K sky, N neutral(keep)
KIND={'wall_a':'S','wall_b':'S','wood':'S','back':'S','stone_a':'S','stone_b':'S','floor_a':'S','floor_b':'S','desk_top':'S','desk_front':'S','desk_body':'S','near':'S','haze':'S','seat':'S',
      'pat':'L','wood_hi':'L','stone_edge':'L','shaft_col':'L','glow':'L','paper':'P',
      'sky0':'K','sky1':'K','sky2':'K','sky3':'K','hill0':'K','hill1':'K','hill2':'K'}
TIME={
 'day':dict(sky0='#8fbfd2',sky1='#cfe3dc',sky2='#f7e3b2',sky3='#f9cb86',hill0='#d6c3a0',hill1='#b3ae88',hill2='#8a9068',
  wall_a='#f0dfbc',wall_b='#d6bc92',pat='#8a5a38',wood='#8a5a38',wood_hi='#e8b87a',back='#9d7c58',stone_a='#c6ae92',stone_b='#a58e76',stone_edge='#e8d2b0',
  floor_a='#b98c5c',floor_b='#7b5638',desk_top='#c58e58',desk_front='#6b4630',desk_body='#4a3022',near='#35241a',shaft_col='#ffd98a',haze='#fff0cf',glow='#ffcf7a',paper='#fff6e0',seat='#3d7a80',
  vig_col='#6a3a0c',topf_col='#fff4dc',
  num=dict(glass_a=.93,glass_b=.95,vig_o=.22,topf_o=.55,shaft_s=0,shaft_n=.95,lamp=0,fire=.18,shaft=.95,stars=0,moon=0,sun=1,haze_o=.22,vig=.14,motes=.55,pat_o=.10,spmix=.22,book_tint='#fffaf0',prop_b=1.0),
  spmix='#f3e8d2'),
 'dusk':dict(sky0='#150f38',sky1='#3c2358',sky2='#9a4852',sky3='#e68a4c',hill0='#8a4560',hill1='#4a2a50',hill2='#1c1226',
  wall_a='#2e2018',wall_b='#150d0a',pat='#f2b45a',wood='#4a2d1b',wood_hi='#b07a44',back='#120b08',stone_a='#4a3528',stone_b='#2a1d16',stone_edge='#8a6240',
  floor_a='#2f1f15',floor_b='#0b0705',desk_top='#6a3f26',desk_front='#1a110c',desk_body='#0f0a07',near='#060403',shaft_col='#5fb4bc',haze='#4a2a1c',glow='#f2b45a',paper='#f3e8d2',seat='#1f4a52',
  vig_col='#000000',topf_col='#000000',
  num=dict(glass_a=.62,glass_b=.74,vig_o=.8,topf_o=.5,shaft_s=.9,shaft_n=0,lamp=1,fire=1,shaft=.9,stars=1,moon=1,sun=0,haze_o=.28,vig=.35,motes=.8,pat_o=.07,spmix=.34,book_tint='#e9d2b2',prop_b=.78),
  spmix='#1a0f0a'),
 'night':dict(sky0='#04050d',sky1='#0a1230',sky2='#18295a',sky3='#2f4d80',hill0='#1c2c50',hill1='#101a34',hill2='#080c1a',
  wall_a='#192033',wall_b='#0b0e18',pat='#78b8c8',wood='#2e1f1a',wood_hi='#7a5a50',back='#06070b',stone_a='#33333f',stone_b='#1a1a24',stone_edge='#5a6070',
  floor_a='#161620',floor_b='#040406',desk_top='#3e2a20',desk_front='#0b0809',desk_body='#060506',near='#020203',shaft_col='#7fc4d0',haze='#16203a',glow='#f2b45a',paper='#efe2c8',seat='#1c3a48',
  vig_col='#000000',topf_col='#000000',
  num=dict(glass_a=.62,glass_b=.74,vig_o=.9,topf_o=.5,shaft_s=1.1,shaft_n=0,lamp=1.1,fire=1.15,shaft=1.1,stars=1.7,moon=1.6,sun=0,haze_o=.35,vig=.45,motes=.9,pat_o=.06,spmix=.38,book_tint='#9ea8c4',prop_b=.55),
  spmix='#05060c'),
}
SPINES=['#a14a2c','#2e6f73','#c18a3a','#5b3a5e','#8a2f2a','#3c4f6b','#8a6a3a','#2f5a4a','#b9a27a','#6b3a28','#d0702f','#4a6a5a']

# ---------------- pack scene seeds (the ONLY per-pack data the scene needs)
PACKS={
 'ember':    dict(S=None),
 'cinder':   dict(S=(45,.95,.032,1.08,0.0),   L=(40,.9), K=(None,.6,-14,1.15), SP=(-22,.75), glow='#e8895a', flame=('#7a1e10','#b4401e','#e07034','#f0a060','#ffd9a8'), fgl=('#e8743a','#b8502a'), prop=(0.93,.85,-10),
                  ink='#f1e3d6', ink2='#d9c6b4', accent='#ef9468', page='#17110e', bookt='#e6cfbd'),
 'midnight': dict(S=(262,1.6,.045,1.5,0.0), L=(240,.55), K=(262,.9,0,1.4), SP=(172,.9), glow='#cfdcf5', flame=('#1f3a8a','#3f6fd0','#7fb0f0','#bfe0ff','#f2fbff'), fgl=('#6aa0f0','#3a64c0'), prop=(0.8,.7,160),
                  ink='#e8eefb', ink2='#c4cfe6', accent='#b9cff4', page='#0c111f', bookt='#a9b6d6'),
 'parchment':dict(S=(84,1.2,.04,1.8,.0), L=(88,.75), K=(82,.55,0,1.3), SP=(14,.7), glow='#ecd59a', flame=('#9a6a1c','#d29a38','#eec468','#f8e19a','#fff8e0'), fgl=('#e8c070','#c8964a'), prop=(1.0,.8,0),
                  ink='#f7eed8', ink2='#efe4c6', accent='#ecd08a', page='#1c160d', bookt='#e8dcc0'),
}
def recolor(name,hexc,seed):
    k=KIND.get(name)
    L,C,h=to_oklch(hexc)
    if seed.get('S') is None: return hexc
    if k=='S':
        H,cm,cf,lm,la=seed['S']; return from_oklch(min(.98,L*lm+la),max(C*cm,cf*min(1,L*4)),H)
    if k=='L':
        H,cm=seed['L']; return from_oklch(L,C*cm,H)
    if k=='K':
        H,cm,rot,lm=seed['K']; return from_oklch(min(.97,L*lm),C*cm,H if H is not None else (h+rot)%360)
    if k=='P': H=seed['S'][0]; return from_oklch(L,C*.8,H)
    return hexc
def spine_colors(seed):
    if seed.get('S') is None: return SPINES
    rot,cm=seed['SP']; out=[]
    for c in SPINES:
        L,C,h=to_oklch(c); out.append(from_oklch(L,C*cm,(h+rot)%360))
    return out
def hexmix(a,b,t):
    A,B=_h2rgb(a),_h2rgb(b); return '#%02x%02x%02x'%tuple(round((A[i]+(B[i]-A[i])*t)*255) for i in range(3))

def block(time,pack):
    T=TIME[time]; P=PACKS[pack]; V={}
    for k,v in T.items():
        if k in ('num','spmix'): continue
        V[k]=recolor(k,v,P)
    V['spmix']=recolor('wall_b',T['spmix'],P)
    num=dict(T['num']); 
    V['book_tint']=num.pop('book_tint') if pack=='ember' else hexmix(num.pop('book_tint'),P['bookt'],.55)
    glow=P.get('glow') if pack!='ember' else None
    if glow and time!='day': V['glow']=glow
    if glow and time=='day': V['glow']=hexmix(V['glow'],glow,.5)
    # lamp/light colours
    V['lamp_hi']='#fff0cf'; V['lamp_mid']=hexmix(V['glow'],'#ffffff',.25)
    if pack=='ember': V['flame']=['#9a2f1c','#c04a28','#dd6a2c','#e8a24a','#f6c466']; V['fg0']='#ffb050'; V['fg1']='#e8743a'
    else: V['flame']=list(P['flame']); V['fg0']=P['fgl'][0]; V['fg1']=P['fgl'][1]
    V['ember_dot']=V['flame'][4]; V['paper_ink']='#2a1608'; V['paper_ink2']='#5a3a22'; V['paper_acc']='#9a4220'; V['paper_cta']='#8a3416'
    # page-level
    if time=='day':
        V.update(ink='#2a1608',ink2='#4a2e18',ink3='#412a14',accent='#74390b',accent_ink='#fff6e8',cta='#8f4027',page=V['wall_b'])
        if pack!='ember': pass   # packs are always dark scheme; day is only requested with ember
    else:
        if pack=='ember':
            # Original Ember dark from ThemePacks (origin/main). Page, accent and
            # glow stay off the Room amber and the extra dusk browns.
            V.update(ink='#fff4e8',ink2='#ead6c2',ink3='#b89c84',accent='#e7b08a',accent_ink='#1a0f08',cta='#c9724f',page='#1f140f')
            V['glow']='#c9724f'
            V['lamp_mid']=hexmix(V['glow'],'#ffffff',.25)
            if time=='dusk':
                V['pat']='#b85c3a'
                V.update(wall_a='#2e1d15',wall_b='#1f140f',wood='#3c261b',wood_hi='#e7b08a',back='#160f0c',stone_a='#3c261b',stone_b='#2a1810',stone_edge='#5c4a32',floor_a='#2a1810',floor_b='#160f0c',desk_top='#5c4a32',desk_front='#2e1d15',desk_body='#160f0c',near='#160f0c',spmix='#1f140f')
            else:
                V['wall_b']='#1f140f'
        else: V.update(ink=P['ink'],ink2=P['ink2'],ink3=hexmix(P['ink2'],P['page'],.1),accent=P['accent'],accent_ink='#1a120a',cta=P['accent'],page=P['page'])
    pr=P.get('prop',(1,1,0)); V['prop_b']=num.pop('prop_b'); V['_prop']=pr
    return V,num
def css_vars(time,pack):
    V,num=block(time,pack); o=[]
    for k,v in V.items():
        if k=='flame':
            o+= [f'--hw-room-flame-{i}:{c}' for i,c in enumerate(v)]
        elif k=='_prop': pass
        else: o.append(f'--hw-room-{k.replace("_","-")}:{v}')
    sp=spine_colors(PACKS[pack]); o+=[f'--hw-spine-{i}:{c}' for i,c in enumerate(sp)]
    for k,v in num.items(): o.append(f'--hw-{k.replace("_","-")}:{v}')
    pr=V['_prop']; o.append(f'--hw-prop-filter:brightness({V["prop_b"]*pr[0]:.2f}) saturate({pr[1]:.2f}) hue-rotate({pr[2]}deg)')
    return ';'.join(o)
def token_css(times=('day','dusk','night'),packs=('ember','cinder','midnight','parchment')):
    # Boot stamps data-hw-room, data-hw-theme and data-hw-time on <html>.
    # body carries class hw-room, so a .hw-room[data-hw-*] selector never matches.
    out=['/* GENERATED by hw_tokens.py: do not edit. :root[data-hw-room][data-hw-theme][data-hw-time] scene tokens. */']
    for p in packs:
        for t in times:
            out.append(f':root[data-hw-room="1"][data-hw-theme="{p}"][data-hw-time="{t}"]{{{css_vars(t,p)}}}')
    return '\n'.join(out)+'\n'
def write_scene_tokens(dest=None):
    """Write room-tokens.css and manifest.json. dest defaults to $HW_DIST.
    With no destination, write room-tokens.css in the cwd (mockup builds)."""
    import os, hashlib, json, gzip
    css=token_css()
    dest=(dest if dest is not None else os.environ.get('HW_DIST') or '').strip()
    if not dest:
        open('room-tokens.css','w').write(css)
        print(len(css.encode('utf-8')),'bytes')
        return ''
    dest=os.path.abspath(dest)
    os.makedirs(dest, exist_ok=True)
    open(os.path.join(dest,'room-tokens.css'),'w').write(css)
    version=hashlib.sha1(css.encode('utf-8')).hexdigest()[:10]
    man_path=os.path.join(dest,'manifest.json')
    prev={}
    if os.path.isfile(man_path):
        try:
            loaded=json.load(open(man_path))
            if isinstance(loaded, dict):
                prev=loaded
        except (OSError, ValueError, json.JSONDecodeError):
            prev={}
    files={}
    if isinstance(prev.get('files'), dict):
        files={k:v for k,v in prev['files'].items() if isinstance(k, str) and not k.endswith('.css')}
    out=dict(prev)
    out['version']=version
    out['files']=files
    with open(man_path,'w') as fh:
        json.dump(out, fh, indent=1)
        fh.write('\n')
    gz=len(gzip.compress(css.encode('utf-8'), 9))
    blocks=css.count(':root[data-hw-room="1"]')
    print('dist', dest, 'bytes', len(css.encode('utf-8')), 'gzip', gz, 'blocks', blocks, 'version', version)
    return dest
if __name__=='__main__':
    write_scene_tokens()
