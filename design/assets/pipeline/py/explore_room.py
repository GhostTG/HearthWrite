"""Explore room (Room r8 variant 1, "One wall"): ONE full-width backdrop per breakpoint.

The whole Explore page is painted as a single plaster wall seen from one viewpoint (vanishing point at the
page centre, eye at the horizon `hz`), lit by one plan: moonlight from the upper left through a wide window,
plus warm brass sconces and candles. Cut into that wall, on the same head and sill lines and the same depth
rule, are the moonlit window (incense on its stone sill) and two arched niches holding Home's shelf books.
Nothing is boxed: there are no side columns, no inner panel, and every light pool falls across the window
reveal, the niches and the wall the stacks sit on.

One partial per breakpoint class (explore-room-xl|lg|md|sm). Each is a root <svg> sized 100% x 100% of the
room layer (1 unit = 1 css px, no viewBox) so it spans the full page width and height:
  xl >= 1600, lg 1280-1599, md 1024-1279, sm < 1024 (phone and tablet). explore-room.css shows one.
Fluid width: the window is a percentage of the page width (p), its glass inset is a fixed fraction of the
window (the recess depth rule k * distance-to-VP is proportional to width), so the opening is drawn in
nested svgs whose x/width are percentages; fixed-size pieces (niches, sconces, incense) are pinned to a
percentage anchor and keep their pixel size. Heights are pixels from the top of <main> (under the site nav).
The site footer (#colophon) is the room's only floor (same mantel as Home).
This backdrop paints plaster edge-to-edge and does not draw a second floor band.

Colour: var(--hw-room-*) / --hw-spine-* / --hw-wall-* (aliases defined in explore-room.css) only, so Night,
Day and every pack come from the same drawing. Warm light follows var(--hw-lamp); the moon disc and stars
follow --hw-moon / --hw-stars (gone by day).

usage: python3 explore_room.py [dist_dir]   -> <dist>/partials/explore-room-{xl,lg,md,sm}.svg"""
import os, sys, random
import hw_scene as h

mx = h.mx
def R(k): return f'var(--hw-room-{k})'
NEAR, PAPER, COOL, LHI = R('near'), R('paper'), R('shaft-col'), R('lamp-hi')
LAMP = 'var(--hw-wall-lamp)'
W1, W2, W3, W4 = (f'var(--hw-wall-{i})' for i in (1, 2, 3, 4))
HI = 'var(--hw-wall-hi)'
BR, BRH, BRL = 'var(--hw-wall-brass)', 'var(--hw-wall-brass-hi)', 'var(--hw-wall-brass-lo)'
WALL = mx(mx(R('wall-b'), NEAR, .35), mx(R('wall-b'), R('wood'), .35), .45)   # one plaster for the room
REVEAL = mx(WALL, NEAR, .30)       # recess faces in ambient shade
REVEAL_D = mx(WALL, NEAR, .55)     # recess faces turned from every light
STONE = mx(R('stone-a'), WALL, .45)
SCR = 'mix-blend-mode:screen'
FLOOR_H = 36                       # clearance above #colophon (no SVG floor)

# Breakpoint classes. W = reference width the perspective is solved at; p = window width / page width;
# y0/y1 = window head / sill (px from the top of <main>); hz = eye height; nw = niche width.
CLASSES = {
    # Slightly shorter scene (r8 follow-up): sill ~22% lower so the first story row
    # clears the fold at 1280x720 / 1366x768, composition unchanged.
    'xl': dict(W=1920, p=.60, y0=28, y1=262, hz=151, nw=140, s=.92, lights=6, mr=22, moon=.40, sconce=.92, reach=1.25, tb=296),
    'lg': dict(W=1440, p=.70, y0=25, y1=236, hz=134, nw=100, s=.74, lights=6, mr=19, moon=.44, sconce=.74, reach=1.0, tb=272),
    'md': dict(W=1152, p=.74, y0=22, y1=218, hz=124, nw=78, s=.66, lights=5, mr=17, moon=.46, sconce=.66, reach=.9, tb=255),
    'sm': dict(W=390, p=.76, y0=17, y1=190, hz=112, nw=68, s=.58, lights=3, mr=14, moon=.80, sconce=0, reach=0, tb=330),
}
K_WIN = .06                        # recess depth rule: back plane = p + k * (VP - p)


def f1(v): return f'{v:.1f}'.rstrip('0').rstrip('.') if isinstance(v, float) else str(v)
def stops(s): return ''.join(f'<stop offset="{o}" stop-color="{c}" stop-opacity="{a}"/>' for o, c, a in s)
def blur(n): return f'filter="url(#hw-f-blur{n})"'
def poly(pts, fill, extra=''): return f'<path d="M{" L".join(f"{f1(x)} {f1(y)}" for x, y in pts)}Z" fill="{fill}" {extra}/>'
def pct(v): return f'{v:.3f}'.rstrip('0').rstrip('.') + '%'


class Pen:
    """defs + unique ids for one partial."""
    def __init__(s, pre): s.pre, s.n, s.defs = pre, 0, []
    def id(s, p='g'): s.n += 1; return f'{s.pre}{p}{s.n}'
    def lg(s, st, x2=0, y2=1, x1=0, y1=0):
        u = s.id('l'); s.defs.append(f'<linearGradient id="{u}" x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}">{stops(st)}</linearGradient>'); return u
    def rg(s, st, cx=.5, cy=.5, r=.5):
        u = s.id('r'); s.defs.append(f'<radialGradient id="{u}" cx="{cx}" cy="{cy}" r="{r}">{stops(st)}</radialGradient>'); return u
    def pool(s, cx, cy, rx, ry, col, a, b=None):
        """every light paints the same way: a screen-blended falloff on whatever it lands on."""
        b = a * .32 if b is None else b
        u = s.rg([(0, col, a), (.42, col, b), (1, col, 0)])
        op = 'opacity:calc(.35 + .6*var(--hw-lamp));' if col in (LAMP, LHI) else ''
        cxs = cx if isinstance(cx, str) else f1(cx)
        return f'<ellipse cx="{cxs}" cy="{f1(cy)}" rx="{f1(rx)}" ry="{f1(ry)}" fill="url(#{u})" style="{SCR};{op}"/>'


def pin(xpct, ax, inner):
    """fixed-size piece drawn in reference px, pinned so reference x=ax lands at xpct of the page width."""
    return (f'<svg x="{pct(xpct)}" y="0" width="1" height="1" overflow="visible">'
            f'<g transform="translate({f1(-ax)} 0)">{inner}</g></svg>')


def plaster(x='0', y='0', w='100%', hh='100%', o=.38):
    return f'<rect x="{x}" y="{y}" width="{w}" height="{hh}" filter="url(#hw-f-plaster)" style="mix-blend-mode:soft-light;opacity:{o}"/>'


# ------------------------------------------------------------------------------------------- props
def candle(pen, cx, base, s=1, reach=1):
    S = lambda v: v * s
    return (pen.pool(cx, base - S(40), S(110) * reach, S(95) * reach, LAMP, .42)
            + f'<rect x="{f1(cx - S(5))}" y="{f1(base - S(30))}" width="{f1(S(10))}" height="{f1(S(30))}" rx="{f1(S(1.5))}" fill="{mx(PAPER, NEAR, .12)}"/>'
            f'<rect x="{f1(cx - S(5))}" y="{f1(base - S(30))}" width="{f1(S(3))}" height="{f1(S(30))}" fill="#fff" opacity=".22"/>'
            f'<rect x="{f1(cx - S(8))}" y="{f1(base - S(3))}" width="{f1(S(16))}" height="{f1(S(3))}" rx="1" fill="{BRL}"/>'
            f'<ellipse cx="{f1(cx)}" cy="{f1(base - S(37))}" rx="{f1(S(2.8))}" ry="{f1(S(6))}" fill="{LHI}"/>'
            f'<ellipse cx="{f1(cx)}" cy="{f1(base - S(36))}" rx="{f1(S(1.3))}" ry="{f1(S(3))}" fill="#fff"/>'
            + pen.pool(cx, base - S(37), S(16), S(18), LHI, .9, .3))


def sconce(pen, cx, cy, s=1, reach=1):
    """brass two-candle wall sconce; its pools land on the wall, the niche and the window reveal alike."""
    S = lambda v: v * s
    o = (pen.pool(cx, cy + 30 * s, 120 * s * reach, 150 * s * reach, LAMP, .45, .18)
         + pen.pool(cx, cy + 120 * s, 300 * s * reach, 440 * s * reach, LAMP, .22, .08)
         + f'<ellipse cx="{f1(cx)}" cy="{f1(cy + S(26))}" rx="{f1(S(14))}" ry="{f1(S(22))}" fill="#000" opacity=".25" {blur(4)}/>'
         f'<rect x="{f1(cx - S(7))}" y="{f1(cy + S(8))}" width="{f1(S(14))}" height="{f1(S(30))}" rx="{f1(S(3))}" fill="{BRL}"/>'
         f'<path d="M{f1(cx)} {f1(cy + S(22))} q{f1(S(-16))} 0 {f1(S(-18))} {f1(S(-16))}" stroke="{BR}" stroke-width="{f1(S(3))}" fill="none"/>'
         f'<path d="M{f1(cx)} {f1(cy + S(22))} q{f1(S(16))} 0 {f1(S(18))} {f1(S(-16))}" stroke="{BR}" stroke-width="{f1(S(3))}" fill="none"/>')
    for dx in (-18, 18):
        x = cx + S(dx); b = cy + S(6)
        o += (f'<rect x="{f1(x - S(6))}" y="{f1(b - S(2))}" width="{f1(S(12))}" height="{f1(S(3))}" rx="1" fill="{BRH}"/>'
              f'<rect x="{f1(x - S(3.5))}" y="{f1(b - S(20))}" width="{f1(S(7))}" height="{f1(S(18))}" fill="{mx(PAPER, NEAR, .1)}"/>'
              f'<ellipse cx="{f1(x)}" cy="{f1(b - S(25))}" rx="{f1(S(2.4))}" ry="{f1(S(5))}" fill="{LHI}"/>'
              + pen.pool(x, b - S(25), S(18), S(20), LHI, .85, .3))
    return o


def shelf(x0, x1, y, depth=8):
    t = mx(W3, NEAR, .1)
    return (poly([(x0 + depth * .6, y - depth), (x1 - depth * .6, y - depth), (x1, y), (x0, y)], t)
            + f'<rect x="{f1(x0)}" y="{f1(y)}" width="{f1(x1 - x0)}" height="6" fill="{W1}"/>'
            f'<rect x="{f1(x0)}" y="{f1(y)}" width="{f1(x1 - x0)}" height="1.2" fill="{HI}" opacity=".3"/>'
            f'<rect x="{f1(x0)}" y="{f1(y + 6)}" width="{f1(x1 - x0)}" height="10" fill="#000" opacity=".35" {blur(4)}/>')


def hourglass(pen, x, y, s):
    u = pen.id('hg')
    g = h.hourglass_svg(x, y, s)
    return g.replace('id="rhg"', f'id="{u}a"').replace('url(#rhg)', f'url(#{u}a)').replace('id="rhs"', f'id="{u}b"').replace('url(#rhs)', f'url(#{u}b)')


def niche_books(pen, bx0, by0, bx1, by1, seed, shelf_f=.52, candle_at=None, hour=False, s=1):
    """Home's shelf books (hw_scene.books_row) on a board and on the niche floor."""
    sy = by0 + (by1 - by0) * shelf_f
    o = shelf(bx0 - 2, bx1 + 2, sy)
    o += h.books_row(bx0 + 6, bx1 - 8, sy - 6, (sy - by0) * .42 * s + 10, seed, candle=0)
    fx1 = bx0 + (bx1 - bx0) * (.58 if candle_at else .85)
    o += h.books_row(bx0 + 6, fx1, by1 - 2, (by1 - sy) * .55, seed + 5, candle=0) + h.bookend(fx1 + 4, by1 - 2, -1, min(34, (by1 - sy) * .5))
    if hour: o += hourglass(pen, bx0 + (bx1 - bx0) * .78, by1 - 2, .28 * s)
    if candle_at: o += candle(pen, bx0 + (bx1 - bx0) * candle_at, by1 - 2, .8 * s, 1.1)
    return o


def incense(pen, cx, base, s=1):
    u = pen.id('in')
    g = h.incense_svg(cx, base, s).replace('id="hw-g-tip"', f'id="{u}"').replace('url(#hw-g-tip)', f'url(#{u})')
    return g + h.contact(cx, base, 24 * s, 3 * s) + pen.pool(cx + 15 * s, base - 46 * s, 16 * s, 16 * s, R('fg0'), .35, .1)


def arch_path(x0, y0, x1, y1):
    r = (x1 - x0) / 2
    return f'M{f1(x0)} {f1(y1)} V{f1(y0 + r)} A{f1(r)} {f1(r)} 0 0 1 {f1(x1)} {f1(y0 + r)} V{f1(y1)}Z'


def arch_niche(pen, vx, hz, x0, y0, x1, y1, k, inner_fn, light=None):
    """arched recess in the same wall, same VP and depth rule as the window."""
    back = lambda x, y: (x + k * (vx - x), y + k * (hz - y))
    (bx0, by0), (bx1, by1) = back(x0, y0), back(x1, y1)
    F, B = arch_path(x0, y0, x1, y1), arch_path(bx0, by0, bx1, by1)
    fc, bc = pen.id('fc'), pen.id('bc')
    pen.defs.append(f'<clipPath id="{fc}"><path d="{F}"/></clipPath><clipPath id="{bc}"><path d="{B}"/></clipPath>')
    j = pen.lg([(0, REVEAL_D, 1), (1, REVEAL, 1)] if x0 < vx else [(0, REVEAL, 1), (1, REVEAL_D, 1)], x2=1, y2=0)
    so = pen.lg([(0, NEAR, .45), (.35, NEAR, .12), (1, NEAR, 0)])
    bs = pen.lg([(0, NEAR, .42), (.4, NEAR, .08), (1, NEAR, .18)])
    o = f'<g clip-path="url(#{fc})"><path d="{F}" fill="url(#{j})"/>'
    o += f'<rect x="{f1(x0)}" y="{f1(y0)}" width="{f1(x1 - x0)}" height="{f1(y1 - y0)}" fill="url(#{so})"/>'
    if y1 > hz: o += poly([(bx0, by1), (bx1, by1), (x1, y1), (x0, y1)], mx(STONE, NEAR, .25))
    o += (f'<g clip-path="url(#{bc})"><rect x="{f1(bx0)}" y="{f1(by0)}" width="{f1(bx1 - bx0)}" height="{f1(by1 - by0)}" fill="{mx(WALL, NEAR, .18)}"/>'
          + plaster(f1(bx0), f1(by0), f1(bx1 - bx0), f1(by1 - by0))
          + inner_fn(bx0, by0, bx1, by1)
          + f'<rect x="{f1(bx0)}" y="{f1(by0)}" width="{f1(bx1 - bx0)}" height="{f1(by1 - by0)}" fill="url(#{bs})"/></g>')
    if light: o += pen.pool(light[0], light[1], (x1 - x0) * .9, (y1 - y0) * .55, LAMP, .34)
    o += '</g>'
    o += (f'<path d="{F}" fill="none" stroke="{NEAR}" stroke-opacity=".5" stroke-width="2"/>'
          f'<path d="M{f1(x1)} {f1(y1)} V{f1(y0 + (x1 - x0) / 2)}" stroke="{HI}" stroke-opacity=".12" stroke-width="1.2"/>')
    return o


# ------------------------------------------------------------------------------------------- window
def town_pattern(pen, TW, th, y, seed=4):
    """one tile of rooftops; repeats across any glass width without a seam."""
    r = random.Random(seed); town = ''; lit = ''; x = 0
    while x < TW:
        w = min(r.randint(30, 70), TW - x)
        if w < 14: break
        hh = r.randint(int(th * .42), int(th * .92)); roof = r.choice('ggfh')
        town += f'<rect x="{x}" y="{th - hh}" width="{w}" height="{hh}"/>'
        if roof == 'g': town += f'<path d="M{x - 3} {th - hh} L{x + w / 2:.0f} {th - hh - w * .36:.0f} L{x + w + 3} {th - hh}Z"/>'
        elif roof == 'h': town += f'<path d="M{x - 2} {th - hh} L{x + w * .25:.0f} {th - hh - 11} L{x + w * .75:.0f} {th - hh - 11} L{x + w + 2} {th - hh}Z"/>'
        if r.random() < .55:
            cxh = x + r.randint(6, max(7, w - 14)); town += f'<rect x="{cxh}" y="{th - hh - w * .28 - r.randint(4, 12):.0f}" width="6" height="{w * .28 + 14:.0f}"/>'
        for _ in range(r.choice([0, 1, 1, 2])):
            wx = x + r.randint(5, max(6, w - 11)); wy = th - hh + r.randint(5, max(6, hh - 10))
            lit += f'<rect x="{wx}" y="{wy}" width="4.5" height="6.5" fill="{R("lamp-mid")}" opacity="{r.choice([.55, .7, .85])}"/>'
        x += w + r.randint(-4, 10)
    u = pen.id('tw'); top = th + 30
    pen.defs.append(f'<pattern id="{u}" patternUnits="userSpaceOnUse" x="0" y="{f1(y - th - 30)}" width="{TW}" height="{top}">'
                    f'<g transform="translate(0 30)"><g fill="{R("hill2")}">{town}</g>{lit}</g></pattern>')
    return u, top


def window(pen, c, y0, y1, hz):
    """the moonlit window: fluid width (p of the page), recess solved at the reference width."""
    W, p, k = c['W'], c['p'], K_WIN
    WW = W * p                                   # reference window width (for px-sized details)
    by0, by1 = y0 + k * (hz - y0), y1 + k * (hz - y1)
    gi = k / 2                                   # glass inset, fraction of the window width (each side)
    GH = by1 - by0; GW = WW * (1 - k)
    n, frame, bar = c['lights'], 10, 9
    o = f'<svg x="{pct((1 - p) / 2 * 100)}" y="0" width="{pct(p * 100)}" height="{f1(y1 + 40)}" overflow="visible">'
    # cool moon halo on the wall around the opening (same source, very low)
    o += pen.pool('50%', (y0 + y1) / 2, WW * .62, (y1 - y0) * .9, COOL, .07, .025)
    # ---- glass (sky, stars, moon, hills, town, leads) -------------------------------------
    sky = pen.lg([(0, R('sky0'), 1), (.32, R('sky1'), 1), (.66, R('sky2'), 1), (1, R('sky3'), 1)])
    halo = pen.rg([(0, PAPER, .42), (.35, COOL, .14), (1, COOL, 0)])
    g = f'<svg x="{pct(gi * 100)}" y="{f1(by0)}" width="{pct((1 - 2 * gi) * 100)}" height="{f1(GH)}">'
    g += f'<rect width="100%" height="100%" fill="url(#{sky})"/>'
    r = random.Random(11)
    st = ''
    for _ in range(int(GW / 9)):
        st += f'<circle cx="{pct(r.uniform(1, 99))}" cy="{f1(r.uniform(.02, .5) * GH)}" r="{f1(.9 * r.choice([.7, 1, 1, 1.3, 1.6]))}" fill="{PAPER}" style="opacity:calc({r.uniform(.3, .9):.2f}*min(1,var(--hw-stars)))"/>'
    g += st
    mr, my = c['mr'], frame + GH * .16
    mxp = pct(c['moon'] * 100)
    mm = pen.id('mm')
    pen.defs.append(f'<mask id="{mm}" maskUnits="userSpaceOnUse" x="{f1(-mr * 2)}" y="{f1(-mr * 2)}" width="{f1(mr * 4)}" height="{f1(mr * 4)}">'
                    f'<circle r="{f1(mr)}" fill="#fff"/><circle cx="{f1(mr * .55)}" cy="{f1(-mr * .3)}" r="{f1(mr * .92)}" fill="#000"/></mask>')
    g += (f'<svg x="{mxp}" y="{f1(my)}" width="1" height="1" overflow="visible">'
          f'<circle r="{f1(mr * 4.2)}" fill="url(#{halo})"/>'
          f'<circle r="{f1(mr)}" fill="{PAPER}" mask="url(#{mm})" style="opacity:min(1,var(--hw-moon))"/></svg>')
    # hills stretch with the glass; the town tiles
    hv = f'<svg width="100%" height="{f1(GH)}" viewBox="0 0 1000 {f1(GH)}" preserveAspectRatio="none">'
    gb = GH
    hv += (f'<path d="M0 {gb - GH * .26:.0f} C150 {gb - GH * .35:.0f} 300 {gb - GH * .24:.0f} 450 {gb - GH * .3:.0f} C600 {gb - GH * .36:.0f} 750 {gb - GH * .26:.0f} 1000 {gb - GH * .32:.0f} V{gb:.0f} H0Z" fill="{R("hill0")}" opacity=".85"/>'
           f'<path d="M0 {gb - GH * .18:.0f} C200 {gb - GH * .23:.0f} 400 {gb - GH * .16:.0f} 550 {gb - GH * .2:.0f} C700 {gb - GH * .24:.0f} 860 {gb - GH * .17:.0f} 1000 {gb - GH * .21:.0f} V{gb:.0f} H0Z" fill="{R("hill1")}"/></svg>')
    g += hv
    th = max(18, GH * .16)
    tp, ttop = town_pattern(pen, 960, th, GH)
    g += f'<rect x="0" y="{f1(GH - ttop)}" width="100%" height="{f1(ttop)}" fill="url(#{tp})" transform="translate(0 0)"/>'
    # leads: thirds of each light, and two horizontal leads under the transom
    ty = frame + GH * .3
    for i in range(n):
        for f in (1 / 3, 2 / 3):
            g += f'<rect x="{pct((i + f) / n * 100)}" y="{f1(ty)}" width="1.4" height="{f1(GH - ty)}" fill="{NEAR}" opacity=".5"/>'
    for f in (1 / 3, 2 / 3):
        g += f'<rect x="0" y="{f1(ty + (GH - ty) * f)}" width="100%" height="1.4" fill="{NEAR}" opacity=".5"/>'
    g += f'<rect width="100%" height="100%" fill="{COOL}" opacity=".035" style="{SCR}"/>'
    # wood frame + mullions + transom (same wood as every frame in the room)
    mv = pen.lg([(0, W1, 1), (.45, W3, 1), (1, W1, 1)], x2=1, y2=0)
    mh = pen.lg([(0, W3, 1), (1, W1, 1)])
    g += (f'<rect width="100%" height="{frame}" fill="{W1}"/><rect y="{f1(GH - frame * .4)}" width="100%" height="{f1(frame * .4)}" fill="{W1}"/>'
          f'<rect width="{frame}" height="100%" fill="{W1}"/><rect x="100%" width="{frame}" height="100%" fill="{W1}" transform="translate({-frame} 0)"/>')
    for i in range(1, n):
        g += f'<rect x="{pct(i / n * 100)}" width="{bar}" height="100%" fill="url(#{mv})" transform="translate({-bar / 2} 0)"/>'
        if i / n > c['moon']:   # moon rim on the mullion edges facing the moon
            g += f'<rect x="{pct(i / n * 100)}" width="1.3" height="100%" fill="{PAPER}" opacity=".16" transform="translate({-bar / 2} 0)"/>'
    g += f'<rect y="{f1(ty - bar / 2)}" width="100%" height="{bar}" fill="url(#{mh})"/>'
    g += (f'<rect x="{frame}" y="{frame}" width="1.5" height="{f1(GH - frame * 1.4)}" fill="{NEAR}" opacity=".6"/>'
          f'<rect x="{frame}" y="{frame}" width="100%" height="1.5" fill="{NEAR}" opacity=".6"/>')
    g += '</svg>'
    # ---- recess faces (stretched with the window; 1000 units = the window width) ---------
    U = 1000; gx0, gx1 = gi * U, (1 - gi) * U
    sv = f'<svg width="100%" height="{f1(y1 + 40)}" viewBox="0 0 {U} {f1(y1 + 40)}" preserveAspectRatio="none" overflow="visible">'
    lj = pen.lg([(0, REVEAL_D, 1), (1, mx(REVEAL_D, NEAR, .25), 1)], x2=1, y2=0)
    sv += poly([(0, y0), (gx0, by0), (gx0, by1), (0, y1)], f'url(#{lj})')
    rj = pen.lg([(0, REVEAL, 1), (1, mx(REVEAL, COOL, .05), 1)], x2=1, y2=0)
    sv += poly([(U, y0), (gx1, by0), (gx1, by1), (U, y1)], f'url(#{rj})')
    rm = pen.lg([(0, COOL, 0), (.6, COOL, .05), (1, PAPER, .08)], x1=1, y1=0, x2=0, y2=0)
    sv += poly([(U, y0 + (y1 - y0) * .18), (gx1, by0 + (by1 - by0) * .12), (gx1, by1), (U, y1)], f'url(#{rm})', f'style="{SCR}"')
    so = pen.lg([(0, mx(REVEAL_D, NEAR, .35), 1), (1, REVEAL_D, 1)])
    sv += poly([(0, y0), (U, y0), (gx1, by0), (gx0, by0)], f'url(#{so})')
    si = pen.lg([(0, mx(STONE, COOL, .14), 1), (1, mx(STONE, NEAR, .18), 1)])
    proud = 18 / WW * U
    sv += poly([(gx0, by1), (gx1, by1), (U + proud, y1), (-proud, y1)], f'url(#{si})')
    # moonlight through each light lands on the sill, shifted down-right (one light plan)
    lwU = (gx1 - gx0) / n; sh = 22 / WW * U
    for i in range(n):
        a = gx0 + i * lwU + sh
        sv += poly([(a + lwU * .08, by1 + 1), (a + lwU * .92, by1 + 1), (a + lwU * .92 + sh * .5, y1 - 1), (a + lwU * .08 + sh * .5, y1 - 1)], PAPER, f'opacity=".16" style="{SCR}"')
    sv += '</svg>'
    o += g + sv
    # edge lines of the opening (one weight everywhere)
    o += (f'<rect x="-1" y="{y0}" width="2" height="{f1(y1 - y0)}" fill="{NEAR}" opacity=".55"/><rect x="-1" y="{y0 - 1}" width="100%" height="2" fill="{NEAR}" opacity=".55"/>'
          f'<rect x="100%" y="{y0}" width="1.2" height="{f1(y1 - y0)}" fill="{HI}" opacity=".14"/>')
    # stone sill lip, proud of the wall, and its shadow
    lip = mx(STONE, NEAR, .25)
    o += (f'<rect x="-18" y="{y1}" width="18" height="14" fill="{lip}"/><rect x="0" y="{y1}" width="100%" height="14" fill="{lip}"/><rect x="100%" y="{y1}" width="18" height="14" fill="{lip}"/>'
          f'<rect x="-18" y="{y1}" width="18" height="1.3" fill="{PAPER}" opacity=".22"/><rect x="0" y="{y1}" width="100%" height="1.3" fill="{PAPER}" opacity=".22"/><rect x="100%" y="{y1}" width="18" height="1.3" fill="{PAPER}" opacity=".22"/>'
          f'<rect x="-14" y="{y1 + 14}" width="100%" height="16" fill="#000" opacity=".35" {blur(4)}/><rect x="14" y="{y1 + 14}" width="100%" height="16" fill="#000" opacity=".35" {blur(4)}/>')
    # incense on the sill, a little right of centre
    o += pin(53, 0, incense(pen, 0, (by1 + y1) / 2 + 4, 1.15 if c['s'] >= 1 else (.85 if W < 600 else 1)))
    o += '</svg>'
    return o


# ------------------------------------------------------------------------------------------- scene
def cornice(pen, y, hh=18):
    u = pen.lg([(0, W4, 1), (.18, W2, 1), (.5, W1, 1), (.62, W3, 1), (1, W1, 1)])
    return (f'<rect x="0" y="{y}" width="100%" height="{hh}" fill="url(#{u})"/><rect x="0" y="{y + hh}" width="100%" height="14" fill="#000" opacity=".35" {blur(4)}/>'
            f'<rect x="0" y="{f1(y + hh * .55)}" width="100%" height="1" fill="{HI}" opacity=".18"/>')


def floor(pen):
    u = pen.lg([(0, mx(R('wood'), NEAR, .35), 1), (1, mx(R('wood'), NEAR, .7), 1)])
    return (f'<svg x="0" y="100%" width="100%" height="1" overflow="visible"><g transform="translate(0 -{FLOOR_H})">'
            f'<rect x="0" y="0" width="100%" height="{FLOOR_H}" fill="url(#{u})"/>'
            f'<rect x="0" y="0" width="100%" height="{FLOOR_H}" filter="url(#hw-f-wood)" style="mix-blend-mode:soft-light;opacity:.5"/>'
            f'<rect x="0" y="-16" width="100%" height="16" fill="{W1}"/><rect x="0" y="-16" width="100%" height="1.3" fill="{HI}" opacity=".25"/>'
            f'<rect x="0" y="0" width="100%" height="8" fill="#000" opacity=".4" {blur(2)}/></g></svg>')


def backdrop(cls):
    c = CLASSES[cls]; W, p = c['W'], c['p']
    pen = Pen(f'hwxr{cls}')
    y0, y1, hz = c['y0'], c['y1'], c['hz']
    phone = W < 600
    big = c['s'] >= 1
    o = f'<rect width="100%" height="100%" fill="{WALL}"/>' + plaster()
    o += cornice(pen, -2, 20 if not phone else 14)
    o += window(pen, c, y0, y1, hz)
    # two arched niches on the same head and sill lines, centred between the page edge and the window
    x0w = (1 - p) / 2 * W
    nw = c['nw']; ny0, ny1 = y0 + 6, y1
    for side in 'LR':
        if phone:
            cxp = 0 if side == 'L' else 100
        else:
            cxp = (1 - p) / 4 * 100 if side == 'L' else 100 - (1 - p) / 4 * 100
        cx = cxp / 100 * W
        nx0, nx1 = cx - nw / 2, cx + nw / 2
        lt = (cx + (nw * .18 if side == 'L' else -nw * .12), ny1 - 40)
        s = c['s']

        def inner(b0, c0, b1, c1, side=side, s=s):
            o2 = niche_books(pen, b0, c0, b1, c1, seed=41 if side == 'L' else 52, candle_at=(.74 if side == 'L' else None), hour=(side == 'R'), s=1 if big else .8)
            if side == 'R': o2 += candle(pen, b0 + (b1 - b0) * .36, c1 - 2, .7 if big else .55, 1)
            return o2
        nm = arch_niche(pen, W / 2, hz, nx0, ny0, nx1, ny1, K_WIN, inner, light=lt)
        nm += (f'<rect x="{f1(nx0 - 14)}" y="{ny1}" width="{nw + 28}" height="12" fill="{mx(STONE, NEAR, .25)}"/>'
               f'<rect x="{f1(nx0 - 14)}" y="{ny1}" width="{nw + 28}" height="1.3" fill="{PAPER}" opacity=".18"/>'
               f'<rect x="{f1(nx0 - 10)}" y="{ny1 + 12}" width="{nw + 20}" height="12" fill="#000" opacity=".35" {blur(4)}/>')
        o += pin(cxp, cx, nm)
    if c['sconce']:
        # one sconce between each niche and the window: its pool lands on the niche, the wall, the window
        # reveal and the stacks below, straddling where the old side columns ended
        for side in 'LR':
            frac = 3 * (1 - p) / 8 * 100
            xp = frac if side == 'L' else 100 - frac
            dx = nw / 4 if side == 'L' else -nw / 4
            o += pin(xp, -dx, sconce(pen, 0, y0 + 40, c['sconce'], c['reach']))
    else:
        o += pen.pool('0%', y0 + 120, 120, 220, LAMP, .22, .08) + pen.pool('100%', y0 + 120, 120, 220, LAMP, .22, .08)
    # warm ambient behind the stacks: the same lamps reaching down (no box)
    cw = min(1280, W - 240) if not phone else W
    o += pen.pool('50%', c['tb'] + 300, cw * .7, 640, LAMP, .12, .05)
    # Floor is #colophon only (Home mantel). Do not paint a second band here.
    # o += floor(pen)
    vg = pen.rg([(0, '#000', 0), (.6, '#000', .12), (1, '#000', .5)], cy=.22, r=.85)
    o += f'<rect width="100%" height="100%" fill="url(#{vg})" style="opacity:calc(var(--hw-vig)*1.6)"/>'
    return (f'<svg xmlns="http://www.w3.org/2000/svg" class="hw-exroom__svg hw-exroom__svg--{cls}" width="100%" height="100%" '
            f'aria-hidden="true" focusable="false"><defs>{"".join(pen.defs)}</defs>{o}</svg>')


PARTIALS = tuple((f'explore-room-{k}', (lambda k=k: backdrop(k))) for k in CLASSES)

if __name__ == '__main__':
    here = os.path.dirname(os.path.abspath(__file__))
    dist = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(here, '..', 'build', 'dist'))
    os.makedirs(os.path.join(dist, 'partials'), exist_ok=True)
    for name, fn in PARTIALS:
        out = os.path.join(dist, 'partials', name + '.svg')
        svg = fn()
        open(out, 'w').write(svg)
        print(out, len(svg))
