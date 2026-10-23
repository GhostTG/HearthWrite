"""Explore side walls (Room R7, variant 2 "Arched niches"): open plaster wall either side of the stacks with
one lit vignette per column, built from Home's own pieces (hw_scene.books_row / bookend / flat_stack /
hourglass_svg spines, the same textures and shading).

  left  : one tall arched niche near the header - a shelf of Home's spines, a flat stack and a candle
  right : a brass wall candle up top, and a small arched niche just above the skirting with spines,
          a bookend and the hourglass

Two partials, one per column. Each is a full-column <svg> (width/height 100%); the pieces are nested <svg>s
pinned to the column's top or bottom and centred with x="50%", so they don't stretch with the page. Each piece
comes in a large cut (columns >= 240px) and a compact cut (120-239px); explore-room.css shows one.
1 unit = 1 css px. Colour is var(--hw-room-*) / --hw-spine-* / --hw-wall-* only (the --hw-wall-* aliases are
defined in explore-room.css). Light: every glow scales with var(--hw-lamp) (0 by day, ~1 dusk/night) plus a
small floor so the candles still read as lit in the daytime.

usage: python3 explore_stacks.py [dist_dir]   -> <dist>/partials/explore-niches-{l,r}.svg"""
import os, sys, re
import hw_scene as h

V, NEAR, rr, mx = h.V, h.NEAR, h.rr, h.mx
LAMP = 'var(--hw-wall-lamp)'
LHI = V('lamp-hi')
PAPER = V('paper')
BR, BRH, BRL = 'var(--hw-wall-brass)', 'var(--hw-wall-brass-hi)', 'var(--hw-wall-brass-lo)'
W3 = 'var(--hw-wall-3)'
HI = 'var(--hw-wall-hi)'
WALL = mx(mx(V('wall-b'), NEAR, .35), mx(V('wall-b'), V('wood'), .35), .45)   # same plaster as the column
FLOOR_H = 96        # .hw-exr__floor height: the niche on the right sits on the skirting just above it


def lit(k, base):
    """opacity that follows the lamp: k at --hw-lamp 1, `base` by day."""
    return f'opacity:min(1,calc(var(--hw-lamp)*{k} + {base}))'


def stops(s): return ''.join(f'<stop offset="{o}" style="stop-color:{c}" stop-opacity="{a}"/>' for o, c, a in s)
def lgr(i, s, x2=0, y2=1): return f'<linearGradient id="{i}" x1="0" y1="0" x2="{x2}" y2="{y2}">{stops(s)}</linearGradient>'
def rgr(i, s): return f'<radialGradient id="{i}">{stops(s)}</radialGradient>'


def glow(cx, cy, rx, ry, u, a, col, b, k=1, base=.3):
    """a light pool: radial gradient, screen-blended, intensity tied to --hw-lamp."""
    return (f'<defs>{rgr(u, [(0, col, a), (.45, col, b), (1, col, 0)])}</defs>'
            f'<ellipse cx="{cx:.1f}" cy="{cy:.1f}" rx="{rx:.1f}" ry="{ry:.1f}" fill="url(#{u})" style="mix-blend-mode:screen;{lit(k, base)}"/>')


def blur(n): return f'filter="url(#hw-f-blur{n})"'


def brass_defs(u):
    return f'<defs>{lgr(u + "br", [(0, BRH, 1), (.5, BR, 1), (1, BRL, 1)])}</defs>'


def candle(cx, base, s, u):
    """church candle in a brass dish; warm halo on whatever is behind it."""
    S = lambda v: v * s
    return (glow(cx, base - S(40), S(90), S(80), u + 'cg', .4, LAMP, .12, 1, .25)
            + f'<rect x="{cx - S(5):.1f}" y="{base - S(30):.1f}" width="{S(10):.1f}" height="{S(30):.1f}" rx="{S(1.5):.1f}" fill="{mx(PAPER, NEAR, .12)}"/>'
            + f'<rect x="{cx - S(5):.1f}" y="{base - S(30):.1f}" width="{S(3):.1f}" height="{S(30):.1f}" fill="#fff" opacity=".18"/>'
            + f'<rect x="{cx - S(8):.1f}" y="{base - S(3):.1f}" width="{S(16):.1f}" height="{S(3):.1f}" rx="1" fill="{BRL}"/>'
            + f'<ellipse cx="{cx}" cy="{base - S(37):.1f}" rx="{S(2.8):.1f}" ry="{S(6):.1f}" fill="{LHI}"/>'
            + f'<ellipse cx="{cx}" cy="{base - S(36):.1f}" rx="{S(1.3):.1f}" ry="{S(3):.1f}" fill="#fff"/>'
            + glow(cx, base - S(37), S(16), S(18), u + 'cf', .9, LHI, .3, .7, .4))


def wall_sconce(cx, cy, u, s=1, reach=1.2):
    """brass wall candle on a round plate; throws a tall pool of light down and around the wall."""
    return (brass_defs(u)
            + glow(cx, cy + 40 * s, 150 * s * reach, 190 * s * reach, u + 'g1', .42, LAMP, .14, 1, .22)
            + glow(cx, cy - 4 * s, 40 * s, 46 * s, u + 'g2', .85, LHI, .3, .8, .35)
            + f'<ellipse cx="{cx + 2 * s:.1f}" cy="{cy + 30 * s:.1f}" rx="{9 * s:.1f}" ry="{13 * s:.1f}" fill="#000" opacity=".45" {blur(2)}/>'
            + f'<ellipse cx="{cx}" cy="{cy + 28 * s:.1f}" rx="{8 * s:.1f}" ry="{12 * s:.1f}" fill="url(#{u}br)"/>'
            + f'<ellipse cx="{cx}" cy="{cy + 28 * s:.1f}" rx="{4 * s:.1f}" ry="{7 * s:.1f}" fill="none" stroke="{BRL}" stroke-width="{s:.2f}"/>'
            + f'<g transform="translate({cx} {cy}) scale({s})"><path d="M-9 34 Q0 44 9 34 V22 H-9Z" fill="url(#{u}br)"/>'
            f'<rect x="-2" y="8" width="4" height="16" fill="{BRL}"/><path d="M-14 8 Q0 16 14 8 L12 4 H-12Z" fill="url(#{u}br)"/>'
            f'<rect x="-4" y="-12" width="8" height="16" rx="1.5" fill="{PAPER}" opacity=".92"/>'
            f'<ellipse cx="0" cy="-17" rx="3.4" ry="6" fill="{LHI}"/><ellipse cx="0" cy="-16" rx="1.6" ry="3" fill="#fff" opacity=".8"/></g>')


def shelf(x0, x1, y, depth=12):
    """a plank across the niche, lit top edge, cast shadow."""
    w = x1 - x0
    return (f'<rect x="{x0 + 4}" y="{y + 8}" width="{w}" height="18" fill="#000" opacity=".4" {blur(4)}/>'
            f'<rect x="{x0}" y="{y}" width="{w}" height="{depth * .7:.1f}" fill="{W3}"/><rect x="{x0}" y="{y}" width="{w}" height="1.5" fill="{HI}" opacity=".5"/>'
            f'<rect x="{x0}" y="{y + depth * .7 - 1:.1f}" width="{w}" height="1.4" fill="#000" opacity=".5"/>'
            f'<rect x="{x0}" y="{y}" width="{w}" height="{depth * .7:.1f}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.6"/>')


def niche(x, y, w, hh, u, inner):
    """arched plaster recess: darker back, inner shading, lit from inside (inner is clipped to the arch),
    a plaster surround, and a wooden sill with its shadow on the wall."""
    r = w / 2
    d = f'M{x} {y + hh} V{y + r} A{r} {r} 0 0 1 {x + w} {y + r} V{y + hh}Z'
    return (f'<defs>{lgr(u + "ni", [(0, "#000", .55), (.35, "#000", .25), (1, "#000", .1)])}'
            f'{lgr(u + "ns", [(0, "#000", .5), (.25, "#000", 0), (.75, "#000", 0), (1, "#000", .35)], x2=1, y2=0)}'
            f'<clipPath id="{u}nc"><path d="{d}"/></clipPath></defs>'
            f'<path d="{d}" fill="{mx(WALL, NEAR, .35)}"/><g clip-path="url(#{u}nc)">{inner}'
            f'<rect x="{x}" y="{y}" width="{w}" height="{hh}" fill="url(#{u}ni)"/><rect x="{x}" y="{y}" width="{w}" height="{hh}" fill="url(#{u}ns)"/></g>'
            f'<path d="M{x - 6} {y + hh} V{y + r} A{r + 6} {r + 6} 0 0 1 {x + w + 6} {y + r} V{y + hh}" fill="none" stroke="{mx(WALL, PAPER, .12)}" stroke-width="6"/>'
            f'<path d="M{x - 8} {y + hh} V{y + r} A{r + 8} {r + 8} 0 0 1 {x + w + 8} {y + r}" fill="none" stroke="{HI}" stroke-opacity=".18" stroke-width="1.2"/>'
            f'<rect x="{x - 14}" y="{y + hh}" width="{w + 28}" height="10" fill="{W3}"/><rect x="{x - 14}" y="{y + hh}" width="{w + 28}" height="1.4" fill="{HI}" opacity=".45"/>'
            f'<rect x="{x - 14}" y="{y + hh}" width="{w + 28}" height="10" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.55"/>'
            f'<rect x="{x - 10}" y="{y + hh + 10}" width="{w + 20}" height="12" fill="#000" opacity=".4" {blur(4)}/>')


def hourglass(x, y, s, u):
    """Home's hourglass with its gradient ids made unique to this partial."""
    g = h.hourglass_svg(x, y, s)
    return g.replace('id="rhg"', f'id="{u}hg"').replace('url(#rhg)', f'url(#{u}hg)').replace('id="rhs"', f'id="{u}hs"').replace('url(#rhs)', f'url(#{u}hs)')


def piece(cls, w, hh, inner, pin='top', top=0, dx=0):
    """nested svg, centred in the column (x=50%), pinned to the top (y=top) or bottom of the column."""
    y = f'{top}' if pin == 'top' else '100%'
    ty = 0 if pin == 'top' else -hh
    return (f'<svg class="{cls}" x="50%" y="{y}" width="{w}" height="{hh}" overflow="visible">'
            f'<g transform="translate({-w / 2 + dx:.1f} {ty})">{inner}</g></svg>')


def plaster():
    return '<rect width="100%" height="100%" filter="url(#hw-f-plaster)" style="mix-blend-mode:soft-light;opacity:.35"/>'


# ---- left: one tall niche near the header -------------------------------------------------------------------
def left_niche(big, u):
    w, hh, bh, s = (170, 400, 52, 1.0) if big else (92, 360, 34, .62)
    m = 24                                  # room for the surround, sill and glow spill
    x, y = m, 8
    sh = y + hh * .55
    inner = (glow(x + w * .5, y + hh * .5, w * .7, hh * .6, u + 'ig', .30, LAMP, .1, 1, .3)
             + shelf(x, x + w, sh)
             + h.books_row(x + 8, x + w - 8, sh, bh, 41, candle=0)
             + h.flat_stack(x + w * .32, y + hh, 60 * s)
             + candle(x + w * .72, y + hh, .9 * s, u + 'k'))
    # the candle's light spills out of the niche onto the sill and the wall under it
    spill = glow(x + w * .6, y + hh + 6, w * .75, 60 * s + 30, u + 'sp', .22, LAMP, .07, 1, .2)
    return piece('hw-exn__p hw-exn__p--' + ('lg' if big else 'sm'), w + 2 * m, hh + 40,
                 niche(x, y, w, hh, u, inner) + spill, top=42, dx=20 if big else 0)


# ---- right: wall candle up top, small niche on the skirting -------------------------------------------------
def right_sconce(big, u):
    s = .9 if big else .6
    W, H = 340, 420
    return piece('hw-exn__p hw-exn__p--' + ('lg' if big else 'sm'), W, H, wall_sconce(W / 2, 90 if big else 80, u, s), top=24)


def right_niche(big, u):
    w, hh, bh, s = (150, 150, 44, 1.0) if big else (92, 150, 30, .7)
    m = 24
    x, y = m, 40                            # headroom for the glow above the arch
    base = y + hh
    inner = (glow(x + w * .5, y + hh * .6, w * .7, hh * .6, u + 'ig', .22, LAMP, .08, 1, .28)
             + h.books_row(x + 10, x + w * .55, base, bh, 52, candle=0)
             + h.bookend(x + w * .55 + 4, base, -1, 30 * s)
             + hourglass(x + w * .78, base, .3 * s, u))
    spill = glow(x + w * .55, base + 6, w * .7, 46, u + 'sp', .2, LAMP, .06, 1, .18)
    # sill bottom sits 12px above the floor rail (skirting) of the floor strip
    total = base + 22 + 12
    return piece('hw-exn__p hw-exn__p--' + ('lg' if big else 'sm'), w + 2 * m, total,
                 niche(x, y, w, hh, u, inner) + spill, pin='bottom', dx=-20 if big else 0)


def _doc(side, body):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" class="hw-exn__svg hw-exn__svg--{side}" width="100%" height="100%" '
            f'aria-hidden="true" focusable="false">{plaster()}{body}</svg>')


def niches_l():
    return _doc('l', left_niche(True, 'hwxnl') + left_niche(False, 'hwxnls'))


def niches_r():
    body = (right_sconce(True, 'hwxnrs') + right_sconce(False, 'hwxnrss')
            + f'<g transform="translate(0 -{FLOOR_H})">' + right_niche(True, 'hwxnrn') + right_niche(False, 'hwxnrns') + '</g>')
    return _doc('r', body)


PARTIALS = (('explore-niches-l', niches_l), ('explore-niches-r', niches_r))

if __name__ == '__main__':
    here = os.path.dirname(os.path.abspath(__file__))
    dist = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(here, '..', 'build', 'dist'))
    os.makedirs(os.path.join(dist, 'partials'), exist_ok=True)
    for name, fn in PARTIALS:
        out = os.path.join(dist, 'partials', name + '.svg')
        svg = fn()
        open(out, 'w').write(svg)
        print(out, len(svg))
