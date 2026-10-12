"""Enhanced cover treatment and the Room production entry point.

Takes any procedural cover and adds linen, tooth (hero), key light, vignette,
the spine hinge and a rim bevel. Text that is light enough is grouped under
the shared gold-foil filter. Colour stays in var(--cv-0..4).

room_cover() is the reference hw_room_cover_svg() ports. Same story id, tier,
title, genre, pack and palette must produce the same SVG in PHP.
"""
import re
from covers import cover
from hw_tokens import lum

_FILL_VAR = re.compile(r'fill="var\(--cv-(\d), (#[0-9a-fA-F]{6})\)"')
_FILL_HEX = re.compile(r'fill="(#[0-9a-fA-F]{3,6})"')
_HEX6 = re.compile(r'^#[0-9a-fA-F]{6}$')

# cv slots: 0 bg, 1 mid, 2 accent, 3 paper, 4 deep. Literals are budgets.json allow-list.
GENRE_PAL = {
    'fantasy': ['#1a0b06', '#7a2e18', '#ffd27a', '#fff4dc', '#120a07'],
    'science-fiction': ['#0a1030', '#1c0e08', '#b9a278', '#fff4cf', '#050302'],
    'romance': ['#7a2e18', '#ff9a6a', '#ffe8cf', '#fff2d0', '#1a0b06'],
    'mystery': ['#120a07', '#1c0e08', '#e0c070', '#f3e6c6', '#050302'],
    'thriller': ['#050302', '#1a0b06', '#ff9a6a', '#fff0b0', '#120a07'],
    'horror': ['#050302', '#7a2e18', '#ff9a6a', '#ffe9bd', '#1a0b06'],
    'historical': ['#1c0e08', '#8a6a2a', '#e0c070', '#f6e8c0', '#120a07'],
    'comedy': ['#7a2e18', '#ffd27a', '#fff2c0', '#fffbe6', '#1a0b06'],
    'adventure': ['#1a0b06', '#8a6a2a', '#ffd27a', '#fff3e0', '#120a07'],
    'action': ['#120a07', '#7a2e18', '#ff9a6a', '#fff0b0', '#050302'],
    'drama': ['#1c0e08', '#8a6a2a', '#b8a07a', '#f0e2c2', '#1a0b06'],
    'contemporary': ['#1a0b06', '#b9a278', '#f3e6c6', '#fff4dc', '#120a07'],
    'literary': ['#120a07', '#8a6a2a', '#f6e8c0', '#fff4cf', '#050302'],
}
KIND_BY_GENRE = {
    'fantasy': ['sunburst', 'arch', 'lantern', 'moonwave'],
    'science-fiction': ['constellation', 'skyline', 'bauhaus'],
    'romance': ['leaf', 'monogram', 'split'],
    'mystery': ['deco', 'skyline', 'tri'],
    'thriller': ['deco', 'skyline', 'tri'],
    'horror': ['tri', 'moonwave', 'deco'],
    'contemporary': ['split', 'bauhaus', 'monogram'],
    'literary': ['split', 'bauhaus', 'monogram'],
    'historical': ['deco', 'monogram', 'lantern'],
    'comedy': ['bauhaus', 'sunburst', 'tri'],
    'adventure': ['bauhaus', 'sunburst', 'tri'],
    'action': ['bauhaus', 'sunburst', 'tri'],
    'drama': ['split', 'monogram', 'deco'],
}
ALL_KINDS = ['lantern', 'sunburst', 'deco', 'monogram', 'constellation', 'split', 'bauhaus', 'moonwave', 'skyline', 'leaf', 'arch', 'tri']
PACK_PERM = {
    'ember': (0, 1, 2, 3, 4),
    'ember_dark': (0, 1, 2, 3, 4),
    'ember_light': (3, 2, 1, 0, 4),
    'cinder': (4, 0, 2, 3, 1),
    'midnight': (0, 4, 1, 3, 2),
    'parchment': (3, 2, 1, 0, 4),
}
PACK_ACCENT = {
    'ember': 'ember_dark',
    'ember_dark': 'ember_dark',
    'ember_light': 'ember_light',
    'cinder': 'cinder',
    'midnight': 'midnight',
    'parchment': 'parchment',
}


def _foilify(svg):
    def sub(m):
        tag = m.group(0)
        var = _FILL_VAR.search(tag)
        if var:
            if lum(var.group(2)) < 0.18:
                return tag
            ui = 'HW UI' in tag
            foil = 'url(#hw-g-foil2)' if ui else 'url(#hw-g-foil)'
            return _FILL_VAR.sub('fill="%s"' % foil, tag, count=1)
        hx = _FILL_HEX.search(tag)
        if not hx or lum(hx.group(1)) < 0.18:
            return tag
        ui = 'HW UI' in tag
        foil = 'url(#hw-g-foil2)' if ui else 'url(#hw-g-foil)'
        return _FILL_HEX.sub('fill="%s"' % foil, tag, count=1)

    svg = re.sub(r'<text [^>]*>', sub, svg)
    texts = re.findall(r'<text .*?</text>', svg, flags=re.S)
    if not texts:
        return svg
    for t in texts:
        svg = svg.replace(t, '', 1)
    return svg.replace('</svg>', '<g filter="url(#hw-f-foil)">' + ''.join(texts) + '</g></svg>')


def enhanced(kind, cid, title, author, pal=None, tier='shelf', body=True, rng_seed=None):
    s = cover(kind, cid, title, author, pal, body=body, rng_seed=rng_seed)
    s = _foilify(s) if body else s
    m = re.match(r'<svg[^>]*>', s)
    inner = s[m.end():].rsplit('</svg>', 1)[0]
    parts = [f'<g clip-path="url(#hw-c-board)" style="isolation:isolate"><g>{inner}</g>']
    parts.append('<rect width="200" height="300" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light" opacity="0.70"/>')
    if tier == 'hero':
        parts.append('<rect width="200" height="300" filter="url(#hw-f-tooth)" style="mix-blend-mode:overlay" opacity="0.28"/>')
        parts.append('<rect width="200" height="300" filter="url(#hw-f-linen-spec)" style="mix-blend-mode:screen" opacity="0.30"/>')
    if tier != 'thumb':
        parts.append('<rect width="200" height="300" fill="url(#hw-g-key)" style="mix-blend-mode:soft-light"/>')
    if tier == 'hero':
        parts.append('<rect width="200" height="300" fill="url(#hw-g-sweep)" style="mix-blend-mode:screen"/>')
    parts.append('<rect width="200" height="300" fill="url(#hw-g-vig)" style="mix-blend-mode:multiply"/>')
    parts.append(
        '<rect x="0" y="0" width="10" height="300" fill="url(#hw-g-spine)"/>'
        '<rect x="10.2" y="0" width="1.5" height="300" fill="var(--cv-4, #000000)" opacity="0.50"/>'
        '<rect x="11.7" y="0" width="0.9" height="300" fill="var(--cv-3, #ffffff)" opacity="0.20"/>'
        '<rect x="12.6" y="0" width="5" height="300" fill="var(--cv-4, #000000)" opacity="0.10"/>'
    )
    if tier != 'thumb':
        rim, ro = ('rim', '0.50') if tier == 'hero' else ('rim-fine', '0.40')
        parts.append(
            f'<use href="#hw-p-board" fill="var(--cv-4, #000000)" filter="url(#hw-f-{rim})" '
            f'style="mix-blend-mode:screen" opacity="{ro}"/>'
        )
    parts.append('</g>')
    return (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 300" preserveAspectRatio="xMidYMid slice" '
        'width="100%" height="100%" style="display:block" aria-hidden="true">' + ''.join(parts) + '</svg>'
    )


def norm_genre(genre):
    g = re.sub(r'[^a-z0-9 _-]+', '', str(genre or '').lower())
    g = g.replace('_', '-').replace(' ', '-')
    g = re.sub(r'-+', '-', g).strip('-')
    if g in ('sci-fi', 'scifi', 'sciencefiction'):
        return 'science-fiction'
    return g


def norm_pack(pack):
    p = str(pack or '').strip().lower()
    if p in PACK_PERM:
        return p
    return 'ember'


def hex6(v):
    if isinstance(v, str) and _HEX6.match(v):
        return v.lower()
    return None


def resolve_slots(genre, pack, palette):
    pack = norm_pack(pack)
    base = GENRE_PAL.get(norm_genre(genre), GENRE_PAL['fantasy'])
    perm = PACK_PERM[pack]
    slots = [base[i] for i in perm]
    if not isinstance(palette, dict):
        return slots
    light = pack in ('parchment', 'ember_light')
    accents = palette.get('accents') if isinstance(palette.get('accents'), dict) else {}
    bg = hex6(palette.get('bg_light') if light else palette.get('bg_dark'))
    if bg is None:
        bg = hex6(palette.get('bg_dark') if light else palette.get('bg_light'))
    tint = hex6(palette.get('tint'))
    accent = hex6(accents.get(PACK_ACCENT[pack])) or tint
    paper = hex6(palette.get('bg_light')) or slots[3]
    deep = hex6(palette.get('bg_dark')) or slots[4]
    if bg:
        slots[0] = bg
    if accent:
        slots[1] = accent
    if tint:
        slots[2] = tint
    slots[3] = paper
    slots[4] = deep
    return slots


def pick_kind(story_id, genre):
    from covers import Xor
    pool = KIND_BY_GENRE.get(norm_genre(genre), ALL_KINDS)
    rng = Xor(int(story_id) & 0xFFFFFFFF)
    return pool[rng.u32() % len(pool)]


def wrap_title(title):
    text = ' '.join(str(title or '').split())
    if text == '':
        text = 'Untitled'
    words = text.split(' ')
    lines = []
    cur = ''
    for word in words:
        piece = word[:14]
        if cur == '':
            cur = piece
            continue
        if len(lines) >= 2:
            if len(cur) + 1 + len(piece) <= 14:
                cur = cur + ' ' + piece
                continue
            break
        if len(cur) + 1 + len(piece) <= 14:
            cur = cur + ' ' + piece
        else:
            lines.append(cur)
            cur = piece
    if cur and len(lines) < 3:
        lines.append(cur)
    return lines[:3]


def room_cover(story_id, tier='shelf', title='', author='', genre='', pack='ember', palette=None):
    """Reference for hw_room_cover_svg. tier is shelf, hero or thumb."""
    story_id = max(0, int(story_id))
    if tier not in ('shelf', 'hero', 'thumb'):
        tier = 'shelf'
    title = str(title or '')[:120]
    author = str(author or '')[:80]
    kind = pick_kind(story_id, genre)
    slots = resolve_slots(genre, pack, palette)
    cid = 'q%d' % story_id
    seed = (story_id * 0x9E3779B1) & 0xFFFFFFFF
    titled = '|'.join(wrap_title(title))
    return enhanced(kind, cid, titled, author, {'cv': slots}, tier=tier, rng_seed=seed)
