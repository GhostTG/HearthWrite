"""Shared SVG filter + gradient library (named, reusable).  Include ONCE per page via hw_defs().
Every id is prefixed hw-f- (filters) / hw-g- (gradients) / hw-c- (clipPaths) and uses objectBoundingBox
regions + userSpace turbulence, so they work on any element.  Colours are neutral (greys/white/black) or
foil-gold; scene colour always comes from CSS vars on the element that uses them (blend modes)."""

def _f(id,body,region='x="0" y="0" width="100%" height="100%"'):
    return f'<filter id="hw-f-{id}" {region} color-interpolation-filters="sRGB">{body}</filter>'

FILTERS=[
# --- materials (apply to a rect; blend: soft-light / overlay / multiply)
_f('linen','''<feTurbulence type="fractalNoise" baseFrequency="0.3 2.4" numOctaves="2" seed="11" result="h"/>
<feTurbulence type="fractalNoise" baseFrequency="2.4 0.3" numOctaves="2" seed="23" result="v"/>
<feComposite in="h" in2="v" operator="arithmetic" k1="0" k2=".5" k3=".5" k4="0" result="w"/>
<feDiffuseLighting in="w" surfaceScale="1.1" diffuseConstant=".62" lighting-color="#fff"><feDistantLight azimuth="235" elevation="55"/></feDiffuseLighting>'''),
_f('linen-spec','''<feTurbulence type="fractalNoise" baseFrequency="0.3 2.4" numOctaves="2" seed="11" result="h"/>
<feTurbulence type="fractalNoise" baseFrequency="2.4 0.3" numOctaves="2" seed="23" result="v"/>
<feComposite in="h" in2="v" operator="arithmetic" k2=".5" k3=".5" result="w"/>
<feSpecularLighting in="w" surfaceScale="2" specularConstant=".55" specularExponent="16" lighting-color="#ffe6bd"><fePointLight x="30" y="-40" z="85"/></feSpecularLighting>'''),
_f('tooth','''<feTurbulence type="fractalNoise" baseFrequency="2.3" numOctaves="3" seed="5"/>
<feColorMatrix type="matrix" values=".33 .33 .33 0 0  .33 .33 .33 0 0  .33 .33 .33 0 0  0 0 0 0 1"/>'''),
_f('wood','''<feTurbulence type="fractalNoise" baseFrequency="0.006 0.35" numOctaves="4" seed="7" result="n"/>
<feColorMatrix in="n" type="matrix" values="0 0 0 0 .5  0 0 0 0 .5  0 0 0 0 .5  1.9 0 0 0 -.45" result="g"/>
<feDiffuseLighting in="n" surfaceScale="1.4" diffuseConstant=".9" lighting-color="#fff" result="d"><feDistantLight azimuth="250" elevation="62"/></feDiffuseLighting>
<feBlend in="d" in2="g" mode="multiply"/>'''),
_f('stone','''<feTurbulence type="fractalNoise" baseFrequency="0.045" numOctaves="4" seed="3" result="n"/>
<feDiffuseLighting in="n" surfaceScale="2.6" diffuseConstant="1" lighting-color="#fff"><feDistantLight azimuth="230" elevation="50"/></feDiffuseLighting>'''),
_f('plaster','''<feTurbulence type="fractalNoise" baseFrequency="0.012 0.02" numOctaves="3" seed="2" result="n"/>
<feDiffuseLighting in="n" surfaceScale="1.2" diffuseConstant="1" lighting-color="#fff"><feDistantLight azimuth="220" elevation="60"/></feDiffuseLighting>'''),
_f('paper','''<feTurbulence type="fractalNoise" baseFrequency="0.9 0.7" numOctaves="3" seed="4" result="n"/>
<feDiffuseLighting in="n" surfaceScale=".6" diffuseConstant="1.05" lighting-color="#fff"><feDistantLight azimuth="225" elevation="65"/></feDiffuseLighting>'''),
_f('leather','''<feTurbulence type="fractalNoise" baseFrequency="0.55" numOctaves="3" seed="8" result="n"/>
<feDiffuseLighting in="n" surfaceScale="1.6" diffuseConstant=".95" lighting-color="#fff"><feDistantLight azimuth="235" elevation="50"/></feDiffuseLighting>'''),
# --- edge / bevel / foil (apply to a filled element; uses SourceAlpha)
_f('rim','''<feGaussianBlur in="SourceAlpha" stdDeviation="1.5" result="b"/>
<feSpecularLighting in="b" surfaceScale="6" specularConstant="1.25" specularExponent="26" lighting-color="#fff2d6" result="s"><feDistantLight azimuth="225" elevation="34"/></feSpecularLighting>
<feComposite in="s" in2="SourceAlpha" operator="in"/>''','x="-5%" y="-5%" width="110%" height="110%"'),
_f('rim-fine','''<feGaussianBlur in="SourceAlpha" stdDeviation=".7" result="b"/>
<feSpecularLighting in="b" surfaceScale="3" specularConstant="1" specularExponent="30" lighting-color="#fff2d6" result="s"><feDistantLight azimuth="225" elevation="34"/></feSpecularLighting>
<feComposite in="s" in2="SourceAlpha" operator="in"/>''','x="-5%" y="-5%" width="110%" height="110%"'),
_f('foil','''<feTurbulence type="fractalNoise" baseFrequency="1.6" numOctaves="2" seed="9" result="n"/>
<feColorMatrix in="n" type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 -16 11.4" result="holes"/>
<feComposite in="SourceGraphic" in2="holes" operator="in" result="foil"/>
<feGaussianBlur in="SourceAlpha" stdDeviation=".45" result="b"/>
<feSpecularLighting in="b" surfaceScale="1.6" specularConstant="1.1" specularExponent="22" lighting-color="#fffbe6" result="sp"><feDistantLight azimuth="225" elevation="42"/></feSpecularLighting>
<feComposite in="sp" in2="foil" operator="in" result="spc"/>
<feDropShadow in="foil" dx=".25" dy=".55" stdDeviation=".35" flood-color="#000" flood-opacity=".75" result="sh"/>
<feMerge><feMergeNode in="sh"/><feMergeNode in="spc"/></feMerge>''','x="-10%" y="-20%" width="120%" height="150%"'),
_f('emboss','''<feGaussianBlur in="SourceAlpha" stdDeviation=".6" result="b"/>
<feSpecularLighting in="b" surfaceScale="2" specularConstant=".8" specularExponent="18" lighting-color="#fff" result="s"><feDistantLight azimuth="225" elevation="45"/></feSpecularLighting>
<feComposite in="s" in2="SourceAlpha" operator="in" result="sc"/>
<feMerge><feMergeNode in="SourceGraphic"/><feMergeNode in="sc"/></feMerge>''','x="-5%" y="-5%" width="110%" height="110%"'),
# --- light + shadow (blur only; tint comes from fill)
*[f'<filter id="hw-f-blur{n}" x="-60%" y="-60%" width="220%" height="220%"><feGaussianBlur stdDeviation="{n}"/></filter>' for n in (1,2,4,8,16,30,50)],
'<filter id="hw-f-bloom" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="9"/></filter>',
'<filter id="hw-f-soft-shadow" x="-30%" y="-20%" width="160%" height="150%"><feGaussianBlur stdDeviation="9"/></filter>',
'<filter id="hw-f-contact-shadow" x="-20%" y="-10%" width="140%" height="130%"><feGaussianBlur stdDeviation="2"/></filter>',
# fire: warps edges of flame layers a touch
_f('flame-wobble','<feTurbulence type="fractalNoise" baseFrequency="0.035 0.06" numOctaves="2" seed="6" result="t"/><feDisplacementMap in="SourceGraphic" in2="t" scale="9" xChannelSelector="R" yChannelSelector="G"/>','x="-30%" y="-30%" width="160%" height="160%"'),
]
GRADIENTS='''
<linearGradient id="hw-g-foil" x1="0" y1="0" x2="1" y2="1">
 <stop offset="0" stop-color="#8d5f1d"/><stop offset=".18" stop-color="#f4d98a"/><stop offset=".34" stop-color="#b8863a"/>
 <stop offset=".5" stop-color="#fff1bd"/><stop offset=".66" stop-color="#a97426"/><stop offset=".82" stop-color="#ecc765"/><stop offset="1" stop-color="#8d5f1d"/></linearGradient>
<linearGradient id="hw-g-foil2" x1="0" y1="0" x2="1" y2="0">
 <stop offset="0" stop-color="#b98532"/><stop offset=".5" stop-color="#f7e0a0"/><stop offset="1" stop-color="#a8741f"/></linearGradient>
<linearGradient id="hw-g-spine" x1="0" x2="1" y1="0" y2="0">
 <stop offset="0" stop-color="#000" stop-opacity=".55"/><stop offset=".22" stop-color="#fff" stop-opacity=".16"/>
 <stop offset=".55" stop-color="#000" stop-opacity=".05"/><stop offset=".85" stop-color="#000" stop-opacity=".42"/><stop offset="1" stop-color="#000" stop-opacity=".62"/></linearGradient>
<radialGradient id="hw-g-vig" cx=".42" cy=".38" r=".85"><stop offset=".55" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".36"/></radialGradient>
<radialGradient id="hw-g-key" cx=".12" cy=".05" r=".9"><stop offset="0" stop-color="#fff4dc" stop-opacity=".55"/><stop offset=".5" stop-color="#fff4dc" stop-opacity=".08"/><stop offset="1" stop-color="#fff4dc" stop-opacity="0"/></radialGradient>
<linearGradient id="hw-g-sweep" x1="0" y1="0" x2="1" y2="1"><stop offset=".30" stop-color="#fff" stop-opacity="0"/><stop offset=".42" stop-color="#fff" stop-opacity=".16"/><stop offset=".5" stop-color="#fff" stop-opacity="0"/></linearGradient>
<linearGradient id="hw-g-roundx" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#000" stop-opacity=".5"/><stop offset=".25" stop-color="#fff" stop-opacity=".14"/><stop offset=".6" stop-color="#000" stop-opacity=".0"/><stop offset="1" stop-color="#000" stop-opacity=".55"/></linearGradient>
<linearGradient id="hw-g-shade-down" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#000" stop-opacity=".55"/><stop offset=".35" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".25"/></linearGradient>
<clipPath id="hw-c-board"><path d="M0 0 H196.5 A3.5 3.5 0 0 1 200 3.5 V296.5 A3.5 3.5 0 0 1 196.5 300 H0 Z"/></clipPath>
<path id="hw-p-board" d="M0 0 H196.5 A3.5 3.5 0 0 1 200 3.5 V296.5 A3.5 3.5 0 0 1 196.5 300 H0 Z"/>
'''
def hw_defs():
    # data-hw-defs marks the one sprite. Pages that inline two partials must still have a single match.
    return '<svg class="hw-defs" data-hw-defs="1" width="0" height="0" style="position:absolute;width:0;height:0" aria-hidden="true" focusable="false"><defs>'+''.join(FILTERS)+GRADIENTS+'</defs></svg>'

def _paper(name, view_w, view_h, body):
    """Decorative paper shape. Text stays in HTML. No ids, so two inlines cannot collide."""
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" class="hw-paper hw-paper-{name}" data-hw-partial="paper-{name}" '
        f'viewBox="0 0 {view_w} {view_h}" width="{view_w}" height="{view_h}" aria-hidden="true" focusable="false">{body}</svg>\n'
    )

def paper_partials():
    """Set 1 paper objects: note, ticket, tag. Colour is var(--hw-room-*) / color-mix only.

    Grain uses the shared hw-f-paper filter. Fold, pin, notches and the tag hole are geometry.
    """
    note = _paper('note', 232, 280,
        '<path fill="var(--hw-room-paper)" d="M0 0H232V258L210 280H0Z"/>'
        '<path fill="var(--hw-room-paper)" d="M0 0H232V258L210 280H0Z" filter="url(#hw-f-paper)" opacity=".42" style="mix-blend-mode:soft-light"/>'
        '<path fill="color-mix(in srgb, var(--hw-room-paper) 58%, var(--hw-room-near))" d="M210 258H232L210 280Z"/>'
        '<circle cx="116" cy="14" r="9" fill="var(--hw-room-paper-cta)"/>'
        '<circle cx="113" cy="11" r="3" fill="color-mix(in srgb, var(--hw-room-glow) 72%, var(--hw-room-paper))"/>')
    ticket = _paper('ticket', 320, 120,
        '<path fill="var(--hw-room-paper)" d="M16 8H304A8 8 0 0 1 312 16V44A12 12 0 0 0 312 68V104A8 8 0 0 1 304 112H16A8 8 0 0 1 8 104V68A12 12 0 0 0 8 44V16A8 8 0 0 1 16 8Z"/>'
        '<path fill="var(--hw-room-paper)" d="M16 8H304A8 8 0 0 1 312 16V44A12 12 0 0 0 312 68V104A8 8 0 0 1 304 112H16A8 8 0 0 1 8 104V68A12 12 0 0 0 8 44V16A8 8 0 0 1 16 8Z" filter="url(#hw-f-paper)" opacity=".42" style="mix-blend-mode:soft-light"/>'
        '<path fill="none" stroke="var(--hw-room-paper-ink)" stroke-opacity=".4" stroke-width="1.25" stroke-dasharray="3 4" d="M248 20V100"/>')
    tag = _paper('tag', 120, 36,
        '<path fill="var(--hw-room-paper)" d="M0 4H88L116 18L88 32H0Z"/>'
        '<path fill="var(--hw-room-paper)" d="M0 4H88L116 18L88 32H0Z" filter="url(#hw-f-paper)" opacity=".4" style="mix-blend-mode:soft-light"/>'
        '<circle cx="16" cy="18" r="4" fill="var(--hw-room-near)"/>')
    return (
        ('paper-note', note),
        ('paper-ticket', ticket),
        ('paper-tag', tag),
    )
