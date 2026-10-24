"""Collections Room (Room r6b "Reading Chair", approved 23 Oct 2026): one continuous plaster wall behind the whole
page. The hero is a reading corner (wingback chair, linen-shade floor lamp, tripod table, hung print) on a
floorboard band that runs edge to edge; the side walls carry asymmetric vignettes that change down the page:

  left  : moonlit arched window + curtain (hero), bracket shelf with books, clock and a candle, brass wall lamp
          lighting a nail-hung print, a woven basket on the floor
  right : big floor plant (hero), hanging planter, short shelf with Home's hourglass, standard lamp + stool

Every light (lamp shade, window, candles, sconce, standard lamp) paints one falloff twice: on the wall in the back
partial (under the shelves) and, weaker, in the matching *-lt partial that collections-room.css lays over the
content with mix-blend-mode:screen. Wall pools follow var(--hw-lamp) (0 by day, ~1 dusk/night) with a small floor.

Partials (all aria-hidden, outer <svg> 100% x 100%, pieces in nested overflow-visible <svg>s; CSS shows one cut):
  collections-room-hero / -hero-lt   1px box at the content's right edge; cuts lg (>=1600px) and sm (1024-1599)
  collections-room-side-l / -side-l-lt, collections-room-side-r / -side-r-lt
                                     one per side column; cuts lg (>=1900, anchored at the content edge),
                                     md (1600-1899) and sm (1024-1599, anchored at the page edge)
  collections-room-floor             the bottom skirting + floorboards, centred, edge to edge
  collections-room-wall              the plaster texture over the CSS wall colour
  collections-room-phone             the hero band cropped to the chair for <1024px (light inline)
Coordinates: 1 unit = 1 css px, y = 0 at the top of <main> (the mockup's page y - 64, the nav).
The furniture is vendored from the mockup in collections_props.py.

usage: python3 collections_room.py [dist_dir]   -> <dist>/partials/collections-room-*.svg"""
import os, re, sys
import hw_scene as HS
import collections_props as P

W1, W2, HI, NEAR, LAMP, COOL = P.W1, P.W2, P.HI, P.NEAR, P.LAMP, P.COOL
blur, lgr = P.blur, P.lgr

NAV = 64                    # mockup nav height: mockup page y - NAV = main y
FLOOR_H = 150               # .hw-colr__floor height (the bottom floor strip)
HB_BIG, HB_SM = 440 - NAV, 380 - NAV    # hero band height in main coords (gallery beam top = HB - 6)
SHARED = ('rao', 'rsl', 'rsr', 'rcg', 'rhg', 'rhs', 'rpg2', 'rpg')   # fixed ids inside Home's pieces


def lit(k, base):
    """opacity that follows the lamp: k at --hw-lamp 1, `base` by day."""
    return f'opacity:min(1,calc(var(--hw-lamp)*{k} + {base}))'


def uniq(svg, u):
    """make Home's fixed gradient ids unique to one cut, so every cut stands alone."""
    for i in SHARED:
        svg = svg.replace(f'id="{i}"', f'id="{u}{i}"').replace(f'url(#{i})', f'url(#{u}{i})')
    return svg


def defs(u):
    return f'<defs>{P.COMMON_DEFS(u)}{P.BRD(u)}</defs>'


class Lights(P.Lights):
    """the mockup's Lights with the wall pools tied to the lamp (the overlay layer is faded as a whole in CSS)."""
    def wall(s, u):
        o = ''
        for i, (x, y, rx, ry, a, c) in enumerate(s.L):
            o += (f'<defs><radialGradient id="{u}w{i}"><stop offset="0" style="stop-color:{c};stop-opacity:{a * .55:.3f}"/>'
                  f'<stop offset=".35" style="stop-color:{c};stop-opacity:{a * .24:.3f}"/><stop offset=".7" style="stop-color:{c};stop-opacity:{a * .07:.3f}"/>'
                  f'<stop offset="1" style="stop-color:{c};stop-opacity:0"/></radialGradient></defs>'
                  f'<ellipse cx="{x:.0f}" cy="{y:.0f}" rx="{rx:.0f}" ry="{ry:.0f}" fill="url(#{u}w{i})" style="mix-blend-mode:screen;{lit(.9, .18)}"/>')
        return o


def cut(cls, inner, x='0', y='0'):
    return f'<svg class="hw-colr-p hw-colr-p--{cls}" x="{x}" y="{y}" overflow="visible">{inner}</svg>'


# Home's texture filters fill their whole filter region (they are made for full rects). A partial is its own
# <svg>, so a soft-light texture on a single shape (chair leather, lamp linen, table top) has no wall under it to
# blend with and shows as a pale box. These copies end with an "in SourceGraphic" so the grain stays on the shape.
TEX = {
    'hw-f-linen': ('tl', '<feTurbulence type="fractalNoise" baseFrequency="0.3 2.4" numOctaves="2" seed="11" result="h"/>'
                   '<feTurbulence type="fractalNoise" baseFrequency="2.4 0.3" numOctaves="2" seed="23" result="v"/>'
                   '<feComposite in="h" in2="v" operator="arithmetic" k1="0" k2=".5" k3=".5" k4="0" result="w"/>'
                   '<feDiffuseLighting in="w" surfaceScale="1.1" diffuseConstant=".62" lighting-color="white" result="t">'
                   '<feDistantLight azimuth="235" elevation="55"/></feDiffuseLighting>'),
    'hw-f-wood': ('tw', '<feTurbulence type="fractalNoise" baseFrequency="0.006 0.35" numOctaves="4" seed="7" result="n"/>'
                  '<feColorMatrix in="n" type="matrix" values="0 0 0 0 .5  0 0 0 0 .5  0 0 0 0 .5  1.9 0 0 0 -.45" result="g"/>'
                  '<feDiffuseLighting in="n" surfaceScale="1.4" diffuseConstant=".9" lighting-color="white" result="d">'
                  '<feDistantLight azimuth="250" elevation="62"/></feDiffuseLighting><feBlend in="d" in2="g" mode="multiply" result="t"/>'),
}


def clip_tex(name, body):
    out = ''
    for fid, (k, prims) in TEX.items():
        if f'url(#{fid})' in body:
            nid = f'hw-colr-{name}-{k}'
            body = body.replace(f'url(#{fid})', f'url(#{nid})')
            out += (f'<filter id="{nid}" x="0" y="0" width="100%" height="100%" color-interpolation-filters="sRGB">'
                    f'{prims}<feComposite in="t" in2="SourceGraphic" operator="in"/></filter>')
    return (f'<defs>{out}</defs>' if out else '') + body


def doc(name, body, extra=''):
    body = clip_tex(name, body)
    return (f'<svg xmlns="http://www.w3.org/2000/svg" class="hw-colr__svg hw-colr__svg--{name}" width="100%" height="100%" '
            f'overflow="visible" aria-hidden="true" focusable="false"{extra}>{body}</svg>')


# ------------------------------------------------------------------ hero: the reading corner
def hero_scene(cx, HB, big, rail_y, u, LT, x0=-4000, x1=2400):
    """the mockup's hero_band ('shade' lamp), drawn around cx. rail_y is the picture rail; the band runs x0..x1."""
    FY = HB - (70 if big else 60); s = 1.0 if big else .86
    base = FY + 42 * s; Wd = x1 - x0
    o = P.picture_rail(x0, x1, rail_y, u)
    o += floorboards(x0, FY, Wd, HB - FY, u, cx - 60) + P.skirting(x0, Wd, FY, u, 14)
    o += (f'<rect x="{x0}" y="{HB - 6}" width="{Wd}" height="22" fill="{W2}"/><rect x="{x0}" y="{HB - 6}" width="{Wd}" height="1.6" fill="{HI}" opacity=".4"/>'
          f'<rect x="{x0}" y="{HB - 6}" width="{Wd}" height="22" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.55"/>'
          f'<rect x="{x0}" y="{HB + 16}" width="{Wd}" height="18" fill="#000" opacity=".5" {blur(8)}/>')
    o += f'<ellipse cx="{cx + 70 * s}" cy="{FY - 120 * s}" rx="{150 * s}" ry="{130 * s}" fill="#000" opacity=".28" {blur(30)}/>'
    o += HS.rug(cx - 20 * s, FY + (40 if big else 34), 270 * s, 26 * s)
    fx = cx - (318 if big else 290) * s
    o += P.hung_frame(fx, rail_y + 66, 92 * s, 118 * s, u, rail_y + 6)
    body, light, (lx, ly) = P.shade_lamp(cx - 160 * s, FY + 24 * s, s, u + 'sl', h=268)
    o += body
    o += P.wingback(cx, base, s, u) + P.throw_over(cx, base, s, u)
    o += HS.open_book(cx - 34 * s, base - 112 * s, .36 * s)
    tb, ty, sy = P.tripod_table(cx - 218 * s, FY + 34 * s, s, u); o += tb
    o += HS.contact(cx - 228 * s, ty + 1 * s, 28 * s, 3 * s) + HS.flat_stack(cx - 228 * s, ty + 1 * s, 56 * s) + P.cup(cx - 193 * s, ty + 3 * s, s, u)
    o += HS.flat_stack(cx - 272 * s, FY + 38 * s, 52 * s) + HS.flat_stack(cx - 272 * s, FY + 38 * s - 20 * s, 44 * s)
    LT.add(lx + 40 * s, ly + 20, (760 if big else 640) * s, .56, ry=440 * s)
    lt = light + HS.motes((lx - 160, lx + 200, ly - 80, FY), 22, 4)
    # top/bottom shading of the band (the mockup's hero vignette), across the band's full width
    o += (f'<defs>{lgr(u + "vg", [(0, "#000", .4), (.22, "#000", 0), (.8, "#000", 0), (1, "#000", .3)])}</defs>'
          f'<rect x="{x0}" y="0" width="{Wd}" height="{HB}" fill="url(#{u}vg)" pointer-events="none"/>')
    return o, lt


def floorboards(x, y, w, h, u, vx, n=90):
    """the mockup's floorboards with enough boards for a band wider than the page."""
    return (f'<defs>{lgr(u + "fl", [(0, P.FLOORD, 1), (.35, P.FLOOR, 1), (1, P.FLOORD, 1)])}</defs><rect x="{x}" y="{y}" width="{w}" height="{h}" fill="url(#{u}fl)"/>'
            f'<g opacity=".5" stroke="{NEAR}" stroke-width="1.2">'
            + ''.join(f'<line x1="{vx + i * 44 * .35:.0f}" y1="{y}" x2="{vx + i * 44:.0f}" y2="{y + h}"/>' for i in range(-n, n + 1)) + '</g>'
            f'<rect x="{x}" y="{y}" width="{w}" height="{h}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.55"/>')


def hero_cut(big):
    u = 'crh' if big else 'crs'
    LT = Lights()
    o, lt = hero_scene(-(400 if big else 360), HB_BIG if big else HB_SM, big, 20, u, LT)
    back = uniq(defs(u) + o + LT.wall(u + 'l'), u)
    over = uniq(lt + LT.over(u + 'l'), u + 'o')
    return back, over


def hero():
    (bl, ol), (bs, os_) = hero_cut(True), hero_cut(False)
    return doc('hero', cut('lg', bl) + cut('sm', bs)), doc('hero-lt', cut('lg', ol) + cut('sm', os_))


# ------------------------------------------------------------------ the side walls
# (name, SW the column width the cut is drawn for, big = the mockup's W>=1600 hero flag, anchored at the content
#  edge, k = object scale). Columns: >=1880px ~300-640 wide, 1600-1879 160-300, 1024-1599 120-160.
# Pieces are drawn large enough to read as objects next to the chair; in the narrow cuts each vignette keeps
# fewer pieces and lets the outer one run off the page edge rather than shrinking it.
SIDE_CUTS = (('lg', 320, True, True, 1.0), ('md', 200, True, True, .74), ('sm', 130, False, False, .6))
# vertical anchors of the two mid-wall vignettes (fraction of the page height), left and right differ
MID_L, MID_R = '44%', '61%'


def side_left(SW, big, u, k):
    """returns [(y_anchor, back, light)] in column coords x 0..SW (outer page edge at 0, content edge at SW)."""
    sc = SW / 320 if big else max(.5, SW / 320)
    narrow = SW < 160
    HB = HB_BIG if big else HB_SM; FY = HB - (70 if big else 60)
    LT, LM, LV, LF = Lights(), Lights(), Lights(), Lights()
    o = ''
    # hero: moonlit arched window, curtain tied back to the outer wall, cool light on the boards
    ww = 200 * sc; wx = SW - ww - (54 * sc if big else 10); wy = (110 if big else 104) - NAV
    win, wl = P.moon_window(wx, wy, ww, FY - wy - 34 * sc, u + 'w'); o += P.tok(win + wl)
    o += (f'<defs>{lgr(u + "mp", [(0, COOL, .16), (1, COOL, 0)])}</defs><path d="M{wx} {FY - 30 * sc} L{wx + ww} {FY - 30 * sc} L{wx + ww + 90 * sc} {HB} L{wx - 30 * sc} {HB}Z" fill="url(#{u}mp)" {P.SCR} {blur(8)}/>')
    if big:
        o += P.rod(4 * sc, wx + ww + 16 * sc, wy - 14, u) + P.curtain(4 * sc, wx - 4 * sc, wy - 12, FY + 8, u + 'c', tie=(wy + (FY - wy) * .52, -1))
    LT.add(wx + ww / 2, (wy + FY) / 2, 360 * sc, .30, COOL, ry=300 * sc)
    # 1 (under the first shelves): bracket shelf - Home's books and a bookend, a mantel clock, a lit candle
    y = HB + 820
    x0 = -24 if narrow else 22 * k; x1 = SW - 16 * k
    L = x1 - x0
    o += P.shelf_brk(x0, x1, y, u + 's1', s=1.5 * k)
    bx = x0 + L * (.62 if narrow else .5)
    o += HS.books_row(x0 + 6, bx, y, 88 * k, 13, candle=0) + HS.bookend(bx + 4, y, -1, 58 * k)
    if not narrow:
        o += P.clock(x0 + L * .7, y, 22 * k, u + 'ck')
    cx_ = x0 + L * (.88 if not narrow else .86)
    o += P.candle(cx_, y, 1.45 * k, u + 'k1')
    LT.add(cx_, y - 52 * k, 380 * k + 60, .34)
    # 2 (mid wall): brass wall lamp on a plate, lighting a nail-hung print below-right of it
    m = ''
    sx = SW * (.2 if not narrow else .2); sy = 0
    m += P.wall_sconce(sx, sy, u + 's2', 1.7 * k, 1.3)
    fw, fh = (170 * k, 215 * k) if not narrow else (88, 112)
    fx = SW - 16 * k - fw if not narrow else SW - 12 - fw
    m += P.nail_frame(fx, sy + 70 * k, fw, fh, u + 'nf', 'moon')
    LM.add(sx, sy + 20 * k, 520 * k + 80, .5)
    # 3 (on the floor, pinned to the bottom; FB = top of the floor strip): woven basket and a short stack
    FB = -FLOOR_H
    f = P.basket(SW * (.36 if not narrow else .3), FB + 30, 2.0 * k, u + 'bk')
    if not narrow:
        f += HS.flat_stack(SW * .8, FB + 30, 96 * k)
    return [('0', o + LT.wall(u + 'l'), LT.over(u + 'l')), (MID_L, m + LM.wall(u + 'm'), LM.over(u + 'm')),
            ('100%', f + LF.wall(u + 'f'), LF.over(u + 'f'))]


def side_right(SW, big, u, k):
    """column coords x 0..SW (content edge at 0, outer page edge at SW)."""
    sc = SW / 320 if big else max(.5, SW / 320)
    narrow = SW < 160
    HB = HB_BIG if big else HB_SM; FY = HB - (70 if big else 60)
    LT, LM, LF = Lights(), Lights(), Lights()
    # hero: a big floor plant in the corner and a short stack on the boards
    o = P.plant_pot(SW * .5, FY + 24, 2.3 * sc, u + 'pp', seed=9) + HS.flat_stack(SW * .84, FY + 28, 64 * sc)
    # 1 (lower than the left shelf): a bracket arm with a chained, trailing planter
    py = HB + 1180
    hx = SW - 10 * k if narrow else SW * .82
    o += P.hanging_planter(hx, py, 2.1 * k, u + 'hp', -1, seed=4)
    # 2 (mid wall): short shelf - Home's hourglass, a candle, a few books
    m = ''
    y = 0; xa = 16 * k; xb = SW + 24 if narrow else SW - 22 * k
    L = xb - xa
    m += P.shelf_brk(xa, xb, y, u + 's3', s=1.5 * k)
    m += HS.hourglass_svg(xa + L * (.22 if not narrow else .28), y, .74 * k)
    if not narrow:
        m += P.candle(xa + L * .47, y, 1.45 * k, u + 'k3') + HS.books_row(xa + L * .6, xb - 8, y, 82 * k, 21, candle=0)
        LM.add(xa + L * .47, y - 52 * k, 400 * k + 60, .36)
    else:
        m += P.candle(xa + L * .62, y, 1.2 * k, u + 'k3')
        LM.add(xa + L * .62, y - 44 * k, 300, .34)
    # 3 (on the floor): a standard lamp beside a stool with books
    FB = -FLOOR_H
    lh = 330
    ls = 1.45 * k
    lx = SW * (.66 if not narrow else .6)
    body, light = P.floor_lamp(lx, FB + 34, ls, u + 'fl', h=lh)
    f = body
    if not narrow:
        st_, ty = P.stool(SW * .26, FB + 40, 1.7 * k, u + 'st')
        f += st_ + HS.flat_stack(SW * .26, ty, 84 * k) + HS.flat_stack(SW * .26, ty - 26 * k, 70 * k)
    LF.add(lx, FB + 34 - lh * ls + 30 * ls, 600 * k + 80, .5)
    return [('0', o + LT.wall(u + 'l'), LT.over(u + 'l')), (MID_R, m + LM.wall(u + 'm'), LM.over(u + 'm')),
            ('100%', f + LF.wall(u + 'f'), light + LF.over(u + 'f'))]


def side(which):
    backs, lights = '', ''
    for name, SW, big, inner, k in SIDE_CUTS:
        u = f'cr{which}{name[0]}'
        groups = (side_left if which == 'l' else side_right)(SW, big, u, k)
        # left column: content edge on the right; right column: content edge on the left
        if which == 'l':
            x = '100%' if inner else '0'; dx = -SW if inner else 0
        else:
            x = '0' if inner else '100%'; dx = 0 if inner else -SW
        g = lambda s_: f'<g transform="translate({dx} 0)">{s_}</g>' if dx else s_
        for gi, (y, back, light) in enumerate(groups):
            ub, ul = f'{u}{gi}b', f'{u}{gi}o'
            backs += cut(name, uniq(defs(ub) + g(back), ub), x, y)
            if light:   # an unlit vignette ships no empty overlay cut
                lights += cut(name, uniq(g(light), ul), x, y)
    return doc('side-' + which, backs), doc('side-' + which + '-lt', lights)


# ------------------------------------------------------------------ floor, wall texture, phone band
def floor():
    u = 'crf'
    o = P.skirting(-4000, 8000, 0, u) + floorboards(-4000, 0, 8000, FLOOR_H, u, 0)
    return doc('floor', cut('all', o))


def wall():
    # soft-light and .32 are set on the <svg> in CSS, so the grain blends with the wall colour under it
    return doc('wall', '<rect width="100%" height="100%" filter="url(#hw-f-plaster)"/>')


PBH = 330


def phone():
    """the mockup's phone band: the same corner drawn at 720 wide, cropped to the chair, scaled into a 330px band
    pinned bottom-right; the rail, boards and beam run on to the left past the crop."""
    u = 'crp'; LT = Lights(); cw, hb, rail = 720, 610, 270
    o, lt = hero_scene(cw - 360, hb, False, rail, u, LT, -3000, cw + 400)
    vh = cw * PBH / 390; y0 = hb - vh
    body = uniq(defs(u) + o + LT.wall(u + 'l') + f'<g style="mix-blend-mode:screen">{lt}{LT.over(u + "l")}</g>', u)
    return doc('phone', body, f' viewBox="0 {y0:.1f} {cw} {vh:.1f}" preserveAspectRatio="xMaxYMax meet"')


def _parts():
    h, hl = hero(); l, ll = side('l'); r, rl = side('r')
    return {'collections-room-hero': h, 'collections-room-hero-lt': hl, 'collections-room-side-l': l,
            'collections-room-side-l-lt': ll, 'collections-room-side-r': r, 'collections-room-side-r-lt': rl,
            'collections-room-floor': floor(), 'collections-room-wall': wall(), 'collections-room-phone': phone()}


_CACHE = {}


def _get(name):
    if not _CACHE: _CACHE.update(_parts())
    return _CACHE[name]


PARTIALS = tuple((n, (lambda n=n: _get(n))) for n in (
    'collections-room-hero', 'collections-room-hero-lt', 'collections-room-side-l', 'collections-room-side-l-lt',
    'collections-room-side-r', 'collections-room-side-r-lt', 'collections-room-floor', 'collections-room-wall',
    'collections-room-phone'))

if __name__ == '__main__':
    here = os.path.dirname(os.path.abspath(__file__))
    dist = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(here, '..', 'build', 'dist'))
    os.makedirs(os.path.join(dist, 'partials'), exist_ok=True)
    for name, fn in PARTIALS:
        out = os.path.join(dist, 'partials', name + '.svg')
        svg = fn()
        open(out, 'w').write(svg)
        print(out, len(svg))
