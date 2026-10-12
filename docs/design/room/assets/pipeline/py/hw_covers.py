"""Enhanced cover treatment.  Takes any procedural cover (covers.cover) and adds: linen weave, paper tooth, key light,
board vignette, spine hinge groove, rim-lit bevel and gold-foil type.  Pure SVG; uses the shared hw-f-*/hw-g-* defs.
tier: 'hero' (all layers) | 'shelf' (no tooth/sheen/sweep: cheaper) | 'thumb' (weave + vignette + groove only)."""
import re
from covers import cover
from hw_tokens import lum

def _foilify(svg):
    def sub(m):
        tag=m.group(0)
        f=re.search(r'fill="(#[0-9a-fA-F]{3,6})"',tag)
        if not f or lum(f.group(1))<.18: return tag
        ui="HW UI" in tag
        return re.sub(r'fill="#[0-9a-fA-F]{3,6}"',f'fill="url(#hw-g-foil{"2" if ui else ""})"',tag)
    svg=re.sub(r'<text [^>]*>',sub,svg)
    # group every text element into one foil-filtered group
    texts=re.findall(r'<text .*?</text>',svg,flags=re.S)
    if not texts: return svg
    for t in texts: svg=svg.replace(t,'',1)
    return svg.replace('</svg>','<g filter="url(#hw-f-foil)">'+''.join(texts)+'</g></svg>')

def enhanced(kind,cid,title,author,pal=None,tier='shelf',body=True):
    s=cover(kind,cid,title,author,pal,body=body)
    s=_foilify(s) if body else s
    m=re.match(r'<svg[^>]*>',s); inner=s[m.end():].rsplit('</svg>',1)[0]
    # move foil group out of the clipped art? keep inside: it is clipped to the board anyway
    L=[f'<g clip-path="url(#hw-c-board)" style="isolation:isolate"><g>{inner}</g>']
    L.append('<rect width="200" height="300" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light" opacity=".7"/>')
    if tier=='hero':
        L.append('<rect width="200" height="300" filter="url(#hw-f-tooth)" style="mix-blend-mode:overlay" opacity=".28"/>')
        L.append('<rect width="200" height="300" filter="url(#hw-f-linen-spec)" style="mix-blend-mode:screen" opacity=".3"/>')
    if tier!='thumb':
        L.append('<rect width="200" height="300" fill="url(#hw-g-key)" style="mix-blend-mode:soft-light"/>')
    if tier=='hero':
        L.append('<rect width="200" height="300" fill="url(#hw-g-sweep)" style="mix-blend-mode:screen"/>')
    L.append('<rect width="200" height="300" fill="url(#hw-g-vig)" style="mix-blend-mode:multiply"/>')
    L.append('<rect x="0" y="0" width="10" height="300" fill="url(#hw-g-spine)"/><rect x="10.2" y="0" width="1.5" height="300" fill="#000" opacity=".5"/><rect x="11.7" y="0" width=".9" height="300" fill="#fff" opacity=".2"/><rect x="12.6" y="0" width="5" height="300" fill="#000" opacity=".1"/>')
    if tier!='thumb':
        rim,ro=('rim',.5) if tier=='hero' else ('rim-fine',.4)
        L.append(f'<use href="#hw-p-board" fill="#000" filter="url(#hw-f-{rim})" style="mix-blend-mode:screen" opacity="{ro}"/>')
    L.append('</g>')
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 300" preserveAspectRatio="xMidYMid slice" width="100%" height="100%" style="display:block">{"".join(L)}</svg>'
