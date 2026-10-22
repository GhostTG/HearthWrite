"""Explore side bookcases (Room R6): Home's own bookcase pieces (hw_scene.books_row / bookend / shelf boards,
same textures, candles and shading) laid out as ONE vertically repeating shelf tile inside an SVG <pattern>.
The page fills each side column with the pattern, so the cases run the full page height at Home's scale
(1 unit = 1 css px, the Home hero at 1440). x=0 is the case's inner stile (the edge that meets the stacks);
the left column is mirrored in CSS. Colour is var(--hw-room-*) / --hw-spine-* only.

usage: python3 explore_stacks.py [dist_dir]   -> <dist>/partials/explore-stacks.svg"""
import os, sys
import hw_scene as h

TW = 340          # widest side column the page draws (css px)
ROWS = 6
RH = 80           # Home hero row pitch (~78.7)
TH = ROWS * RH
STILE = 14
BAYS = ((STILE + 4, 176), (190, TW + 4))   # second bay runs past the tile edge; the column never shows it whole


def tile():
    V, NEAR, HI, rr, texture = h.V, h.NEAR, h.HI, h.rr, h.texture
    o = rr(0, 0, TW, TH, V('back')) + texture(0, 0, TW, TH, 'plaster', 'multiply', .35)
    for r in range(ROWS):
        yt = r * RH
        yb = yt + RH
        o += f'<rect x="0" y="{yt}" width="{TW}" height="{RH}" fill="url(#rao)"/>'
        for b, (bx0, bx1) in enumerate(BAYS):
            o += h.books_row(bx0, bx1, yb - 7, RH - 16, 31 + r * 7 + b * 3, candle=.07 if r in (1, 4) else .015, pad_end=True)
        if r == 2:
            o += h.bookend(176 - 9, yb - 7, -1, 36)
        if r == 4:
            o += h.bookend(STILE + 5, yb - 7, 1, 34)
        o += (rr(0, yb - 7, TW, 9, V('wood')) + texture(0, yb - 7, TW, 9, 'wood', 'multiply', .55)
              + rr(0, yb - 7, TW, 1.6, HI, 'opacity=".85"'))
        # the board's cast shadow wraps to the top of the tile on the last row so the repeat is seamless
        sy = yb + 1 if r < ROWS - 1 else 1
        o += rr(0, sy, TW, 2, '#000', 'opacity=".4"')
        o += f'<rect x="0" y="{sy + 1}" width="{TW}" height="10" fill="#000" opacity=".4" filter="url(#hw-f-blur4)"/>'
    o += texture(0, 0, TW, TH, 'linen', 'soft-light', .55) + texture(0, 0, TW, TH, 'leather', 'overlay', .22)
    # bay divider
    o += rr(180, 0, 8, TH, NEAR) + rr(180, 0, 1, TH, HI, 'opacity=".35"')
    # inner stile (meets the stacks) with its reveal shadow
    o += f'<rect x="{STILE}" y="0" width="26" height="{TH}" fill="url(#rsl)"/>'
    o += rr(0, 0, STILE, TH, NEAR) + texture(0, 0, STILE, TH, 'wood', 'soft-light', .6) + rr(STILE - 1.2, 0, 1.2, TH, HI, 'opacity=".45"')
    return o


def stacks_svg():
    defs = h.BC_DEFS() + f'<pattern id="hw-ex-shelf" patternUnits="userSpaceOnUse" x="0" y="0" width="{TW}" height="{TH}">{tile()}</pattern>'
    return (f'<svg xmlns="http://www.w3.org/2000/svg" class="hw-ex-stacks__svg" width="100%" height="100%" aria-hidden="true">'
            f'<defs>{defs}</defs><rect y="0" width="100%" height="20000" fill="url(#hw-ex-shelf)"/></svg>')


if __name__ == '__main__':
    here = os.path.dirname(os.path.abspath(__file__))
    dist = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(here, '..', 'build', 'dist'))
    os.makedirs(os.path.join(dist, 'partials'), exist_ok=True)
    out = os.path.join(dist, 'partials', 'explore-stacks.svg')
    svg = stacks_svg()
    open(out, 'w').write(svg)
    print(out, len(svg))
