"""Flame geometry from geo.py (round-2). teardrop(): closed cubic path, base at `by`, tip at by-h."""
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

