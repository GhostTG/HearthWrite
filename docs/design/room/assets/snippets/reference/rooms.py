from geo import *

def desktop_room(u,mode='dusk',W=1440,H=900):
    M=MODES[mode]; L=M['lamp']; F=M['fire']; g=M['glow']
    o=f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}" style="position:absolute;inset:0"><defs>{filters(u)}</defs>'
    FY=690
    # ---- L1 far wall
    o+=wall(u,M,W,H,FY)
    # chimney breast panel (subtle arch frame)
    o+=f'<path d="M96,372 V150 A104,104 0 0 1 304,150 V372" fill="none" stroke="{M["wood_hi"]}" stroke-width="1.2" opacity=".18"/><path d="M110,372 V152 A90,90 0 0 1 290,152 V372" fill="{mix(M["wall_a"],M["near"],.2)}" opacity=".35"/>'
    # window (far layer)
    wx,wy,ww,wh=1146,150,236,425
    o+=window(u,M,wx,wy,ww,wh)
    # moon / sun light shafts through window (volumetric wedge)
    sc=M['shaft_col']; sh=M['shaft']
    o+=f'''<defs>{lg(u+'shf',0,0,1,1,[(0,sc,.38),(.6,sc,.12),(1,sc,0)])}<clipPath id="{u}shc"><rect x="0" y="0" width="{W}" height="{FY+120}"/></clipPath></defs>
<g clip-path="url(#{u}shc)" style="mix-blend-mode:screen" opacity="{min(1,sh)}"><polygon points="{wx+10},{wy+170} {wx+ww-10},{wy+80} {wx-170},{FY+120} {wx-440},{FY+120}" fill="url(#{u}shf)" filter="url(#{u}b16)"/>
<polygon points="{wx+60},{wy+210} {wx+150},{wy+170} {wx-60},{FY+90} {wx-190},{FY+110}" fill="url(#{u}shf)" opacity=".7" filter="url(#{u}b8)"/></g>'''
    # window seat + sill
    o+=f'<rect x="{wx-40}" y="{wy+wh}" width="{W-wx+40}" height="22" fill="{M["near"]}"/><rect x="{wx-40}" y="{wy+wh}" width="{W-wx+40}" height="2" fill="{M["wood_hi"]}" opacity=".9"/>'
    o+=f'<rect x="{wx-30}" y="{wy+wh+22}" width="{W-wx+30}" height="{FY-wy-wh-22}" fill="{mix(M["wall_b"],M["near"],.35)}"/><rect x="{wx-30}" y="{FY-60}" width="{W-wx+30}" height="60" fill="{M["seat"]}"/><rect x="{wx-30}" y="{FY-60}" width="{W-wx+30}" height="3" fill="#fff" opacity=".18"/>'
    o+=''.join(f'<rect x="{wx-10+i*36}" y="{FY-60}" width="2" height="60" fill="#000" opacity=".25"/>' for i in range(11))
    o+=f'<rect x="{wx-30}" y="{FY-60}" width="{W-wx+30}" height="60" fill="url(#{u}seatsh)"/><defs>{lg(u+"seatsh",0,0,0,1,[(0,"#000",.0),(1,"#000",.45)])}</defs>'
    # ---- L2 mid: shelves
    o+=shelf_unit(u,M,548,108,330,582,6,11)
    o+=f'<defs>{lg(u+"shd",0,0,1,0,[(0,"#000",.55),(1,"#000",.0)])}</defs><rect x="534" y="84" width="358" height="606" fill="url(#{u}shd)"/>'
    # ---- L2 mid: fireplace
    fp,fi=fireplace(u,M,50,372,360,388)
    o+=fp+mantel_items(u,M,50,372,360)
    # haze between far/mid layers
    o+=f'<defs>{lg(u+"hz",0,0,0,1,[(0,M["haze"],0),(.7,M["haze"],M["haze_o"]),(1,M["haze"],M["haze_o"]*.6)])}</defs><rect x="0" y="260" width="{W}" height="{FY-260}" fill="url(#{u}hz)" opacity=".55"/>'
    # ---- floor
    o+=floorboards(u,M,720,380,W,H,FY)
    o+=rug(u,M,262,842,330,66)
    # window shaft pooling on floor
    # ---- L3 near: desk, lamp, hourglass, plant on sill
    o+=hourglass(u,M,1196,wy+wh,1.0)
    # sill plant silhouette
    o+=plant_fg(u,M,1330,wy+wh,.33)
    # desk shadow on floor
    o+=f'<ellipse cx="800" cy="{FY+40}" rx="420" ry="26" fill="#000" opacity=".55" filter="url(#{u}b16)"/>'
    d,yb=desk(u,M,480,1100,600,52,H)
    o+=d
    o+=f'<ellipse cx="620" cy="640" rx="86" ry="8" fill="#000" opacity=".6" filter="url(#{u}b4)"/>'  # contact shadow for standing book
    o+=open_book(u,M,812,640,1.0)
    lb,ll,hd=lamp(u,M,990,634,1.0,face=36)
    o+=lb
    # book stack on desk (flat books) right of lamp
    o+=f'<g><rect x="1020" y="626" width="58" height="9" fill="#5b3a5e"/><rect x="1020" y="626" width="58" height="1.5" fill="#fff" opacity=".2"/><rect x="1024" y="617" width="50" height="9" fill="#2e6f73"/><rect x="1024" y="617" width="50" height="1.5" fill="#fff" opacity=".2"/></g>'
    # ---- light layer (screen)
    o+=f'''<defs>{rgb(u+'fgl',[(0,'#ffb050',.42*F),(.35,'#e8743a',.2*F),(1,'#c8643c',0)])}{rgb(u+'wlg',[(0,g,.34*L),(.5,g,.1*L),(1,g,0)])}{rgb(u+'pool',[(0,'#ffd98a',.55*L),(1,'#ffd98a',0)])}</defs>
<g style="mix-blend-mode:screen">
<ellipse cx="{fi['cx']}" cy="640" rx="560" ry="420" fill="url(#{u}fgl)"/>
<ellipse cx="{fi['cx']}" cy="835" rx="360" ry="70" fill="url(#{u}fgl)"/>
<ellipse cx="870" cy="330" rx="520" ry="420" fill="url(#{u}wlg)"/>
<ellipse cx="830" cy="628" rx="190" ry="20" fill="url(#{u}pool)"/>
</g>'''
    o+=ll
    o+=fi['flame']
    # sun-morning: warm daylight wash
    if M['sun']:
        o+=f'<defs>{lg(u+"day",1,0,0,1,[(0,"#fff2c0",.5),(1,"#fff2c0",0)])}</defs><rect width="{W}" height="{H}" fill="url(#{u}day)" style="mix-blend-mode:soft-light"/>'
    # embers
    rnd=random.Random(9)
    em=''
    for i in range(16):
        ex=fi['cx']+rnd.uniform(-90,90)*(1+i/30); ey=fi['floor']-80-rnd.uniform(0,300)
        r=rnd.choice([1.1,1.5,2,2.6]); em+=f'<circle cx="{ex:.0f}" cy="{ey:.0f}" r="{r}" fill="#ffc470" opacity="{rnd.uniform(.4,.95)*min(1,F):.2f}"/>'
    o+=f'<g style="mix-blend-mode:screen"><g filter="url(#{u}b1)">{em}</g></g>'
    # dust motes in lamp cone
    if L>0.1:
        mo=''.join(f'<circle cx="{rnd.uniform(740,960):.0f}" cy="{rnd.uniform(470,610):.0f}" r="{rnd.choice([.8,1,1.3])}" fill="#fff0cf" opacity="{rnd.uniform(.3,.8):.2f}"/>' for _ in range(22))
        o+=f'<g style="mix-blend-mode:screen">{mo}</g>'
    # ---- L4 foreground
    o+=plant_fg(u,M,1352,H+10,1.0)
    # right curtain silhouette
    o+=f'<defs>{lg(u+"cu",0,0,1,0,[(0,M["near"],1),(.5,mix(M["near"],M["wall_a"],.1),1),(1,M["near"],1)])}</defs><rect x="{W-52}" y="0" width="52" height="{FY}" fill="{M["near"]}"/>'+''.join(f'<rect x="{W-52+i*13}" y="0" width="1.5" height="{FY}" fill="{M["shaft_col"]}" opacity=".08"/>' for i in range(4))
    # foreground vignette (inside svg)
    o+=f'<defs><radialGradient id="{u}vg" cx=".5" cy=".46" r=".78"><stop offset=".45" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity="{.9 if mode!="morning" else .4}"/></radialGradient></defs><rect width="{W}" height="{H}" fill="url(#{u}vg)"/>'
    # top fade for nav legibility
    o+=f'<defs>{lg(u+"tf",0,0,0,1,[(0,"#000",.5 if mode!="morning" else .15),(1,"#000",0)])}</defs><rect width="{W}" height="160" fill="url(#{u}tf)"/>'
    if mode=='night': o+=f'<rect width="{W}" height="{H}" fill="#0a1030" opacity=".18" style="mix-blend-mode:multiply"/>'
    return o+'</svg>'

def phone_room(u,mode='dusk',W=390,H=844):
    M=MODES[mode]; L=M['lamp']; F=M['fire']; g=M['glow']
    o=f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}" style="position:absolute;inset:0"><defs>{filters(u)}</defs>'
    FY=560
    o+=wall(u,M,W,H,FY+40)
    wx,wy,ww,wh=212,150,150,262
    o+=window(u,M,wx,wy,ww,wh)
    sc=M['shaft']
    o+=f'<defs>{lg(u+"shf",0,0,1,1,[(0,M["shaft_col"],.4),(.6,M["shaft_col"],.12),(1,M["shaft_col"],0)])}<clipPath id="{u}shc"><rect width="{W}" height="{FY+40}"/></clipPath></defs><g clip-path="url(#{u}shc)" style="mix-blend-mode:screen" opacity="{min(1,sc)}"><polygon points="{wx+8},{wy+120} {wx+ww-8},{wy+60} {wx-70},{FY+40} {wx-210},{FY+40}" fill="url(#{u}shf)" filter="url(#{u}b16)"/></g>'
    # sill + seat
    o+=f'<rect x="{wx-24}" y="{wy+wh}" width="{W-wx+24}" height="14" fill="{M["near"]}"/><rect x="{wx-24}" y="{wy+wh}" width="{W-wx+24}" height="1.6" fill="{M["wood_hi"]}" opacity=".9"/>'
    o+=f'<rect x="{wx-18}" y="{wy+wh+14}" width="{W-wx+18}" height="{FY-wy-wh-14}" fill="{mix(M["wall_b"],M["near"],.35)}"/>'
    # shelves left
    o+=shelf_unit(u,M,18,330,160,254,2,17,bays=2)
    o+=f'<defs>{lg(u+"shd",0,0,1,0,[(0,"#000",.5),(1,"#000",.0)])}</defs><rect x="0" y="300" width="200" height="300" fill="url(#{u}shd)"/>'
    # hourglass + plant on sill
    o+=hourglass(u,M,258,wy+wh,.78)
    o+=plant_fg(u,M,334,wy+wh,.24)
    # floor
    o+=f'<ellipse cx="195" cy="{FY+70}" rx="260" ry="16" fill="#000" opacity=".5" filter="url(#{u}b8)"/>'
    d,yb=desk(u,M,-10,W+10,FY,34,H,fx=10); o+=d
    o+=open_book(u,M,112,FY+22,.62)
    lb,ll,hd=lamp(u,M,308,FY+24,.78,face=34); o+=lb
    # light
    o+=f'''<defs>{rgb(u+'wlg',[(0,g,.32*L),(.5,g,.1*L),(1,g,0)])}{rgb(u+'pool',[(0,'#ffd98a',.55*L),(1,'#ffd98a',0)])}{rgb(u+'cl',[(0,'#ff9a40',.5),(1,'#e8743a',0)])}</defs>
<g style="mix-blend-mode:screen"><ellipse cx="250" cy="330" rx="300" ry="260" fill="url(#{u}wlg)"/><ellipse cx="170" cy="{FY+20}" rx="140" ry="14" fill="url(#{u}pool)"/><ellipse cx="90" cy="740" rx="220" ry="120" fill="url(#{u}cl)" opacity="{min(1,F)}"/></g>'''
    o+=ll
    rnd=random.Random(3)
    mo=''.join(f'<circle cx="{rnd.uniform(160,260):.0f}" cy="{rnd.uniform(430,560):.0f}" r="{rnd.choice([.7,1,1.2])}" fill="#fff0cf" opacity="{rnd.uniform(.3,.8):.2f}"/>' for _ in range(14))
    o+=f'<g style="mix-blend-mode:screen">{mo}</g>'
    o+=f'<defs><radialGradient id="{u}vg" cx=".5" cy=".42" r=".8"><stop offset=".5" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".85"/></radialGradient>{lg(u+"tf",0,0,0,1,[(0,"#000",.65),(1,"#000",0)])}</defs><rect width="{W}" height="{H}" fill="url(#{u}vg)"/><rect width="{W}" height="150" fill="url(#{u}tf)"/>'
    return o+'</svg>'
