"""Procedural SVG book covers. Shapes, gradients, filters and type only.

Colour is var(--cv-0..4, <allow-listed fallback>). Coordinates that are computed
use half-away-from-zero fixed decimals. Randomness is xorshift32, never the
random module, so the PHP port can match these strings.
"""
import math, re

D = "font-family:'HW Display',serif"
U = "font-family:'HW UI',sans-serif"
# u32 <= P32 matches random() < 0.32 when the unit interval is u32/2**32.
P32 = 1374389534
NEUTRAL = ['#1a0b06', '#7a2e18', '#ffd27a', '#fff4dc', '#120a07']
_HEX6 = re.compile(r'^#[0-9a-fA-F]{6}$')


def fmt_t(n):
    """One decimal, half away from zero. Zero is never negative."""
    sign = -1 if n < 0 else 1
    v = int(math.floor(abs(float(n)) * 10 + 0.5))
    if v == 0:
        sign = 1
    whole, frac = divmod(v, 10)
    return ('-' if sign < 0 else '') + f'{whole}.{frac}'


def fmt_h(h):
    """Hundredths already rounded, formatted with two decimals."""
    neg = h < 0
    h = abs(int(h))
    return ('-' if neg else '') + f'{h // 100}.{h % 100:02d}'


def size_str(size):
    f = float(size)
    if abs(f - round(f)) < 1e-9:
        return str(int(round(f)))
    return fmt_t(f)


class Xor:
    """xorshift32. Seed 0 is replaced so the state never locks."""

    def __init__(self, seed):
        x = int(seed) & 0xFFFFFFFF
        self.x = x if x else 0x6D2B79F5

    def u32(self):
        x = self.x & 0xFFFFFFFF
        x ^= (x << 13) & 0xFFFFFFFF
        x ^= (x >> 17) & 0xFFFFFFFF
        x ^= (x << 5) & 0xFFFFFFFF
        x &= 0xFFFFFFFF
        self.x = x
        return x

    def randint(self, lo, hi):
        return lo + (self.u32() % (hi - lo + 1))

    def pick(self, seq):
        return seq[self.u32() % len(seq)]

    def lt32(self):
        return self.u32() <= P32


def esc(s):
    return (str(s).replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;').replace('"', '&quot;'))


def upper_ascii(s):
    return ''.join(ch.upper() if 'a' <= ch <= 'z' else ch for ch in str(s))


def cv(slots, i):
    return 'var(--cv-%d, %s)' % (i, slots[i])


def cols(slots):
    return [cv(slots, i) for i in range(5)]


def hex6(v):
    if isinstance(v, str) and _HEX6.match(v):
        return v.lower()
    return None


def slots_of(pal):
    """Five cover slots. A cv list wins; legacy palette keys fill the rest."""
    if isinstance(pal, dict) and isinstance(pal.get('cv'), (list, tuple)) and len(pal['cv']) >= 5:
        out = []
        for i in range(5):
            h = hex6(pal['cv'][i])
            out.append(h if h else NEUTRAL[i])
        return out
    if not isinstance(pal, dict) or not pal:
        return list(NEUTRAL)
    cs = pal.get('cs') if isinstance(pal.get('cs'), (list, tuple)) else []

    def g(*keys, default):
        for k in keys:
            h = hex6(pal.get(k))
            if h:
                return h
        return default

    def cs_at(i, default):
        if i < len(cs):
            h = hex6(cs[i])
            if h:
                return h
        return default

    return [
        g('bg', 'c0', 'c2', default=cs_at(3, NEUTRAL[0])),
        g('c1', 'bd', 'lf2', 'w', default=cs_at(0, NEUTRAL[1])),
        g('gold', 'ac', 'c3', 'lf', default=cs_at(1, NEUTRAL[2])),
        g('bg2', 'c4', default=cs_at(2, NEUTRAL[3])),
        g('ring', default=NEUTRAL[4]),
    ]


def texts(lines, y, size, fill, weight=700, ls=0, lh=1.12, style='normal', anchor='middle', x=100, op_h=100, fam=None):
    fam = fam or D
    out = ''
    for i, line in enumerate(lines):
        yy = fmt_t(y + i * float(size) * lh)
        out += (
            f'<text x="{x}" y="{yy}" text-anchor="{anchor}" '
            f'style="{fam};font-weight:{int(weight)};font-size:{size_str(size)}px;'
            f'letter-spacing:{fmt_h(int(round(ls * 100)))}em;font-style:{style}" '
            f'fill="{fill}" opacity="{fmt_h(op_h)}">{esc(line)}</text>'
        )
    return out


def author_text(name, y, fill, op_h=80):
    return texts([upper_ascii(name)], y, 7.5, fill, weight=600, ls=0.32, lh=1, op_h=op_h, fam=U)


def mono_letter(title):
    for ch in str(title).replace('|', ' '):
        if 'a' <= ch <= 'z' or 'A' <= ch <= 'Z':
            return ch.upper()
    return 'A'


def _pair(lines, author, y, size, fill, ay, af, weight=700, ls=0, lh=1.12, style='normal', aop=80):
    return texts(lines, y, size, fill, weight, ls, lh, style) + author_text(author, ay, af, aop)


def art_lantern(cid, slots, lines, author, raw, rng):
    del rng, raw
    c0, c1, c2, c3, c4 = cols(slots)
    defs = (
        f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c4}"/>'
        f'<stop offset="0.55" stop-color="{c1}"/><stop offset="1" stop-color="{c2}"/></linearGradient>'
        f'<linearGradient id="{cid}m1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c1}"/>'
        f'<stop offset="1" stop-color="{c0}"/></linearGradient>'
        f'<linearGradient id="{cid}m2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c0}"/>'
        f'<stop offset="1" stop-color="{c4}"/></linearGradient>'
        f'<linearGradient id="{cid}m3" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c4}"/>'
        f'<stop offset="1" stop-color="{c0}"/></linearGradient>'
        f'<radialGradient id="{cid}g"><stop offset="0" stop-color="{c3}" stop-opacity="0.95"/>'
        f'<stop offset="0.35" stop-color="{c2}" stop-opacity="0.45"/><stop offset="1" stop-color="{c2}" stop-opacity="0"/></radialGradient>'
        f'<filter id="{cid}b"><feGaussianBlur stdDeviation="1.4"/></filter>'
    )
    art = (
        f'<rect width="200" height="300" fill="url(#{cid}a)"/>'
        f'<circle cx="150" cy="104" r="15" fill="{c3}" opacity="0.90"/>'
        f'<path d="M0 190 L34 140 L58 168 L92 118 L128 172 L158 144 L200 188 V300 H0Z" fill="url(#{cid}m1)"/>'
        f'<path d="M0 218 L40 168 L72 204 L112 150 L150 206 L178 180 L200 204 V300 H0Z" fill="url(#{cid}m2)"/>'
        f'<path d="M0 252 L46 206 L86 240 L126 196 L168 240 L200 222 V300 H0Z" fill="url(#{cid}m3)"/>'
        f'<path d="M86 300 L114 300 L103 214 L97 214Z" fill="{c2}" opacity="0.42"/>'
        f'<circle cx="100" cy="176" r="62" fill="url(#{cid}g)"/>'
        f'<g transform="translate(100 168)"><path d="M-5 -24 a5 5 0 0 1 10 0" fill="none" stroke="{c4}" stroke-width="2.4"/>'
        f'<rect x="-9" y="-19" width="18" height="4" rx="1" fill="{c4}"/>'
        f'<path d="M-9 -15 H9 L11 12 H-11Z" fill="{c3}"/>'
        f'<path d="M-9 -15 H9 L11 12 H-11Z" fill="{c2}" opacity="0.60"/>'
        f'<path d="M0 -8 C4 -2 5 2 0 7 C-5 2 -4 -2 0 -8Z" fill="{c1}"/>'
        f'<path d="M-9 -15 V12 M0 -15 V12 M9 -15 V12" stroke="{c4}" stroke-width="1.5"/>'
        f'<rect x="-12" y="12" width="24" height="4" rx="1" fill="{c4}"/></g>'
        f'<g fill="{c3}"><circle cx="30" cy="40" r="0.9"/><circle cx="62" cy="58" r="0.7"/>'
        f'<circle cx="118" cy="30" r="1"/><circle cx="46" cy="90" r="0.7"/><circle cx="176" cy="60" r="0.8"/></g>'
    )
    txt = _pair(lines, author, 56, 29, c3, 282, c3, ls=0, lh=1.1, aop=85)
    return defs, art, txt


def art_sunburst(cid, slots, lines, author, raw, rng):
    del raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    rays = ''
    for i in range(18):
        a0 = math.pi + i * math.pi / 18
        a1 = a0 + math.pi / 36
        rays += '<path d="M100 220 L%s %s L%s %sZ" fill="%s" opacity="0.55"/>' % (
            fmt_t(100 + 300 * math.cos(a0)), fmt_t(220 + 300 * math.sin(a0)),
            fmt_t(100 + 300 * math.cos(a1)), fmt_t(220 + 300 * math.sin(a1)), c2)
    defs = (
        f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1">'
        f'<stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{c0}"/></linearGradient>'
    )
    arches = ''
    for r, col in ((78, c3), (62, c2), (46, c1), (30, c3), (14, c3)):
        arches += f'<path d="M{100 - r} 220 A{r} {r} 0 0 1 {100 + r} 220Z" fill="{col}"/>'
    art = (
        f'<rect width="200" height="300" fill="url(#{cid}a)"/>{rays}{arches}'
        f'<rect y="220" width="200" height="80" fill="{c4}"/><path d="M0 220H200" stroke="{c3}" stroke-width="1"/>'
    )
    txt = _pair(lines, author, 244, 19, c3, 288, c2, ls=0.04, lh=1.12)
    return defs, art, txt


def art_deco(cid, slots, lines, author, raw, rng):
    del raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    arcs = ''
    for i, r in enumerate(range(150, 20, -16)):
        sw = '1.2' if i % 2 else '2.2'
        arcs += (
            f'<path d="M{100 - r} 300 A{r} {r} 0 0 1 {100 + r} 300" fill="none" stroke="{c2}" '
            f'stroke-width="{sw}" opacity="{fmt_h(95 - i * 7)}"/>'
        )
    ribs = ''
    for i in range(1, 12):
        x = fmt_t(100 + 170 * math.cos(math.pi * (i / 12)))
        y = fmt_t(300 - 170 * math.sin(math.pi * (i / 12)))
        ribs += f'<path d="M100 300 L{x} {y}" stroke="{c2}" stroke-width="0.7" opacity="0.55"/>'
    defs = (
        f'<radialGradient id="{cid}a" cx="0.5" cy="1" r="1"><stop offset="0" stop-color="{c1}"/>'
        f'<stop offset="1" stop-color="{c0}"/></radialGradient>'
    )
    art = (
        f'<rect width="200" height="300" fill="url(#{cid}a)"/>{ribs}{arcs}'
        f'<rect x="8" y="8" width="184" height="284" fill="none" stroke="{c2}" stroke-width="1"/>'
        f'<rect x="12" y="12" width="176" height="276" fill="none" stroke="{c2}" stroke-width="0.4" opacity="0.70"/>'
        f'<path d="M100 22 l6 8 -6 8 -6 -8z" fill="{c2}"/>'
    )
    del c3, c4
    txt = _pair(lines, author, 66, 21, c2, 276, c2, weight=600, ls=0.12, lh=1.2, aop=90)
    return defs, art, txt


def art_monogram(cid, slots, lines, author, raw, rng):
    del rng
    c0, c1, c2, c3, c4 = cols(slots)
    defs = (
        f'<filter id="{cid}cl" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" '
        f'baseFrequency="0.9 0.6" numOctaves="2" seed="3"/><feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 0.5 0"/></filter>'
    )
    art = (
        f'<rect width="200" height="300" fill="{c0}"/>'
        f'<rect width="200" height="300" filter="url(#{cid}cl)" opacity="0.55"/>'
        f'<rect x="14" y="14" width="172" height="272" fill="none" stroke="{c2}" stroke-width="1.6"/>'
        f'<rect x="19" y="19" width="162" height="262" fill="none" stroke="{c2}" stroke-width="0.6"/>'
        f'<circle cx="100" cy="126" r="48" fill="none" stroke="{c2}" stroke-width="1.4"/>'
        f'<circle cx="100" cy="126" r="42" fill="none" stroke="{c2}" stroke-width="0.5"/>'
    )
    del c1, c4
    txt = (
        texts([mono_letter(raw)], 152, 70, c2, weight=700, ls=0, lh=1, style='italic')
        + texts(lines, 214, 15, c3, weight=600, ls=0.1, lh=1.3)
        + author_text(author, 262, c2)
    )
    return defs, art, txt


def art_constellation(cid, slots, lines, author, raw, rng):
    del raw
    c0, c1, c2, c3, c4 = cols(slots)
    pts = [(34, 70), (70, 50), (104, 84), (142, 60), (168, 104), (130, 134), (84, 126), (52, 162)]
    lines_svg = ''.join(
        f'<line x1="{pts[i][0]}" y1="{pts[i][1]}" x2="{pts[i + 1][0]}" y2="{pts[i + 1][1]}" stroke="{c1}" stroke-width="0.6" opacity="0.60"/>'
        for i in range(len(pts) - 1)
    )
    dots = ''.join(
        f'<circle cx="{x}" cy="{y}" r="{"2.2" if i == 2 else "1.5"}" fill="{c3}"/>'
        for i, (x, y) in enumerate(pts)
    )
    small = ''
    for _ in range(46):
        cx = rng.randint(8, 192)
        cy = rng.randint(8, 200)
        rr = rng.pick((0.5, 0.7, 0.9))
        op = rng.pick((40, 70))
        small += f'<circle cx="{cx}" cy="{cy}" r="{fmt_t(rr)}" fill="{c1}" opacity="{fmt_h(op)}"/>'
    defs = (
        f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c0}"/>'
        f'<stop offset="1" stop-color="{c4}"/></linearGradient>'
        f'<radialGradient id="{cid}g"><stop offset="0" stop-color="{c3}" stop-opacity="0.90"/>'
        f'<stop offset="1" stop-color="{c1}" stop-opacity="0"/></radialGradient>'
    )
    art = (
        f'<rect width="200" height="300" fill="url(#{cid}a)"/>{small}{lines_svg}'
        f'<circle cx="104" cy="84" r="16" fill="url(#{cid}g)"/>{dots}'
        f'<path d="M0 300 V262 Q50 244 100 262 T200 256 V300Z" fill="{c4}"/>'
    )
    del c2
    txt = _pair(lines, author, 236, 20, c3, 286, c1, weight=500, ls=0.02, lh=1.15, style='italic', aop=70)
    return defs, art, txt


def art_split(cid, slots, lines, author, raw, rng):
    del cid, raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    del c0, c1
    art = (
        f'<rect width="200" height="300" fill="{c4}"/>'
        f'<path d="M0 0 H200 V150 L0 230Z" fill="{c3}"/>'
        f'<circle cx="100" cy="190" r="26" fill="{c2}"/>'
        f'<path d="M0 230 L200 150" stroke="{c2}" stroke-width="2"/>'
    )
    txt = _pair(lines, author, 62, 30, c4, 278, c3, weight=800, ls=-0.01, lh=1.05, aop=85)
    return '', art, txt


def art_bauhaus(cid, slots, lines, author, raw, rng):
    del cid, raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    art = f'<rect width="200" height="300" fill="{c0}"/>'
    shapes = (
        ('<path d="M20 20 H100 V100 A80 80 0 0 1 20 20Z" fill="{}"/>', c1),
        ('<circle cx="140" cy="60" r="40" fill="{}"/>', c2),
        ('<path d="M20 180 H100 A80 80 0 0 0 20 100Z" fill="{}"/>', c3),
        ('<path d="M100 100 H180 V180 Z" fill="{}"/>', c2),
    )
    for sh, col in shapes:
        art += sh.format(col)
    art += f'<circle cx="60" cy="140" r="10" fill="{c0}"/><rect x="100" y="100" width="80" height="4" fill="{c0}" opacity="0.50"/>'
    del c4
    txt = _pair(lines, author, 236, 22, c3, 284, c2, ls=0, lh=1.12)
    return '', art, txt


def art_moonwave(cid, slots, lines, author, raw, rng):
    del raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    waves = ''
    for i in range(6):
        y0 = 170 + i * 16
        y1 = 160 + i * 16
        waves += (
            f'<path d="M0 {y0} Q25 {y1} 50 {y0} T100 {y0} T150 {y0} T200 {y0} V300 H0Z" '
            f'fill="{c1}" opacity="{fmt_h(20 + i * 10)}"/>'
        )
    defs = (
        f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c0}"/>'
        f'<stop offset="1" stop-color="{c4}"/></linearGradient>'
        f'<radialGradient id="{cid}g"><stop offset="0" stop-color="{c2}" stop-opacity="0.50"/>'
        f'<stop offset="1" stop-color="{c2}" stop-opacity="0"/></radialGradient>'
    )
    art = (
        f'<rect width="200" height="300" fill="url(#{cid}a)"/>'
        f'<circle cx="100" cy="120" r="78" fill="url(#{cid}g)"/>'
        f'<circle cx="100" cy="120" r="44" fill="{c3}"/>{waves}'
    )
    txt = _pair(lines, author, 252, 19, c3, 286, c2, weight=600, ls=0.02, lh=1.15)
    return defs, art, txt


def art_skyline(cid, slots, lines, author, raw, rng):
    del raw
    c0, c1, c2, c3, c4 = cols(slots)
    b = ''
    x = 0
    while x < 200:
        w = rng.randint(14, 30)
        h = rng.randint(50, 150)
        b += f'<rect x="{x}" y="{250 - h}" width="{w}" height="{h + 50}" fill="{c4}"/>'
        yy = 250 - h + 8
        while yy < 248:
            xx = x + 4
            limit = x + w - 4
            while xx < limit:
                if rng.lt32():
                    b += f'<rect x="{xx}" y="{yy}" width="3" height="4" fill="{c2}" opacity="0.90"/>'
                xx += 8
            yy += 12
        x += w + rng.randint(0, 3)
    defs = (
        f'<linearGradient id="{cid}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{c0}"/>'
        f'<stop offset="0.70" stop-color="{c1}"/><stop offset="1" stop-color="{c2}"/></linearGradient>'
    )
    art = f'<rect width="200" height="300" fill="url(#{cid}a)"/><circle cx="148" cy="92" r="20" fill="{c3}" opacity="0.90"/>{b}'
    txt = _pair(lines, author, 54, 21, c3, 284, c3, ls=0.04, lh=1.15, aop=70)
    return defs, art, txt


def art_leaf(cid, slots, lines, author, raw, rng):
    del cid, raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    leaves = ''
    for i, a in enumerate((-70, -45, -20, 20, 45, 70)):
        col = c2 if i % 2 else c1
        leaves += (
            f'<g transform="translate(100 230) rotate({a})"><path d="M0 0 C-22 -40 -20 -90 0 -128 C20 -90 22 -40 0 0Z" '
            f'fill="{col}" opacity="0.92"/><path d="M0 0 V-120" stroke="{c0}" stroke-width="1.2"/></g>'
        )
    art = (
        f'<rect width="200" height="300" fill="{c0}"/>'
        f'<circle cx="100" cy="150" r="96" fill="{c4}"/>{leaves}'
        f'<rect x="94" y="226" width="12" height="30" fill="{c2}"/>'
    )
    del c3
    txt = _pair(lines, author, 40, 20, c2, 284, c2, weight=600, ls=0, lh=1.15, style='italic')
    return '', art, txt


def art_arch(cid, slots, lines, author, raw, rng):
    del cid, raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    arches = ''
    for w, col in zip((70, 54, 38, 22), (c1, c2, c3, c3)):
        arches += f'<path d="M{100 - w} 250 V150 A{w} {w} 0 0 1 {100 + w} 150 V250Z" fill="{col}"/>'
    art = (
        f'<rect width="200" height="300" fill="{c0}"/>'
        f'<rect y="250" width="200" height="50" fill="{c4}"/>{arches}'
        f'<path d="M0 250H200" stroke="{c2}" stroke-width="0.8"/>'
    )
    txt = _pair(lines, author, 40, 19, c2, 284, c2, weight=600, ls=0.1, lh=1.2)
    return '', art, txt


def art_tri(cid, slots, lines, author, raw, rng):
    del cid, raw, rng
    c0, c1, c2, c3, c4 = cols(slots)
    tri = ''
    band = (c0, c1, c2)
    for r in range(6):
        for k in range(5):
            x = k * 40 + (20 if r % 2 else 0)
            y = r * 34
            op = 55 + ((r * k) % 3) * 20
            tri += f'<path d="M{x} {y + 34} L{x + 20} {y} L{x + 40} {y + 34}Z" fill="{band[(r + k) % 3]}" opacity="{fmt_h(op)}"/>'
    art = f'<rect width="200" height="300" fill="{c4}"/>{tri}<rect y="196" width="200" height="104" fill="{c4}"/>'
    txt = _pair(lines, author, 236, 21, c3, 284, c2, ls=0.04, lh=1.12)
    return '', art, txt


_KINDS = {
    'lantern': art_lantern,
    'sunburst': art_sunburst,
    'deco': art_deco,
    'monogram': art_monogram,
    'constellation': art_constellation,
    'split': art_split,
    'bauhaus': art_bauhaus,
    'moonwave': art_moonwave,
    'skyline': art_skyline,
    'leaf': art_leaf,
    'arch': art_arch,
    'tri': art_tri,
}


def cover(kind, cid, title, author, pal=None, body=True, rng_seed=None):
    """Inner cover SVG (viewBox 0 0 200 300). cid must be unique on the page."""
    slots = slots_of(pal)
    raw = str(title or '')
    lines = [ln for ln in raw.split('|') if ln != ''] or ['Untitled']
    seed = int(rng_seed) if rng_seed is not None else (sum(ord(c) for c in str(cid)) or 1)
    rng = Xor(seed)
    fn = _KINDS.get(kind, art_tri)
    defs, art, txt = fn(str(cid), slots, lines, author or '', raw, rng)
    svg = (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 300" '
        'preserveAspectRatio="xMidYMid slice" width="100%" height="100%">'
        f'<defs>{defs}</defs>{art}'
    )
    if body:
        svg += txt
    return svg + '</svg>'
