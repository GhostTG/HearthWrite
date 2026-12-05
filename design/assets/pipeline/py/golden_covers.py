"""Write the Room cover golden files the PHP port must match.

Usage (from this directory, or anywhere):
    python3 design/assets/pipeline/py/golden_covers.py

Writes tests/fixtures/room-covers/*.svg and inputs.json. Exits non-zero if a
cover breaks its tier budget or contains hex outside var(--cv-*, #fallback).
"""
import gzip, json, os, re, sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, '..', '..', '..', '..'))
OUT = os.path.join(ROOT, 'tests', 'fixtures', 'room-covers')
sys.path.insert(0, HERE)

from hw_covers import room_cover  # noqa: E402

PALETTE = {
    'v': 2,
    'tint': '#ffd27a',
    'bg_dark': '#0a1030',
    'bg_light': '#fff4dc',
    'accents': {
        'ember_dark': '#e0c070',
        'cinder': '#ff9a6a',
        'midnight': '#b9a278',
        'parchment': '#8a6a2a',
    },
}

INPUTS = [
    ('01-fantasy-shelf-ember.svg', 101, 'shelf', 'The Lantern Road', 'M. Ashgrove', 'fantasy', 'ember', None),
    ('02-fantasy-hero-cinder.svg', 102, 'hero', 'Ash & Ember', 'J. Veloso', 'fantasy', 'cinder', None),
    ('03-scifi-shelf-midnight.svg', 203, 'shelf', 'Stars Over Ninefold', 'T. Lindqvist', 'science-fiction', 'midnight', None),
    ('04-scifi-hero-parchment.svg', 204, 'hero', 'A Quiet Kingdom', 'E. Marlowe', 'sci-fi', 'parchment', None),
    ('05-romance-shelf-parchment.svg', 305, 'shelf', "The Herbalist's Daughter", 'I. Fenn', 'romance', 'parchment', None),
    ('06-romance-hero-ember.svg', 306, 'hero', 'Half Light', 'C. Dray', 'romance', 'ember', None),
    ('07-mystery-shelf-cinder.svg', 407, 'shelf', 'Paper Cities', 'N. Haas', 'mystery', 'cinder', None),
    ('08-thriller-hero-midnight.svg', 508, 'hero', 'The Tide Keeper', 'S. Imani', 'thriller', 'midnight', None),
    ('09-horror-shelf-ember.svg', 609, 'shelf', 'Neon Parish', 'V. Corbin', 'horror', 'ember', None),
    ('10-comedy-hero-cinder.svg', 710, 'hero', 'Fault Lines', 'D. Aoki', 'comedy', 'cinder', None),
    ('11-adventure-shelf-midnight.svg', 811, 'shelf', 'The Open Door', 'L. Marchetti', 'adventure', 'midnight', None),
    ('12-historical-hero-ember-palette.svg', 912, 'hero', 'Where the Doors Go', 'U. Lang', 'historical', 'ember', PALETTE),
]

_HEX = re.compile(r'#[0-9a-fA-F]{3,8}(?![A-Za-z0-9_])')
_CV = re.compile(r'var\(--cv-[0-9]+, #[0-9a-fA-F]{6}\)')
_FILTER = re.compile(r'filter="url\(#hw-f-')


def budget_for(tier):
    raw = json.load(open(os.path.join(HERE, 'budgets.json'), encoding='utf-8'))
    key = 'cover-hero' if tier == 'hero' else 'cover-shelf'
    return raw[key]


def stray_hex(svg):
    return _HEX.findall(_CV.sub('var(--cv)', svg))


def main():
    os.makedirs(OUT, exist_ok=True)
    records = []
    failed = False
    for name, story_id, tier, title, author, genre, pack, palette in INPUTS:
        svg = room_cover(story_id, tier, title, author, genre, pack, palette)
        if svg != room_cover(story_id, tier, title, author, genre, pack, palette):
            print('FAIL', name, 'not deterministic')
            failed = True
        bud = budget_for(tier)
        raw_b = len(svg.encode('utf-8'))
        gz_b = len(gzip.compress(svg.encode('utf-8'), 9))
        refs = len(_FILTER.findall(svg))
        bad = stray_hex(svg)
        ok = (
            gz_b <= bud['gzip_kb'] * 1024
            and raw_b <= bud['raw_kb'] * 1024
            and refs <= bud['max_filter_refs']
            and not bad
        )
        print(('ok  ' if ok else 'FAIL'), name, 'raw', raw_b, 'gzip', gz_b, 'filters', refs, 'hex', bad[:4])
        if not ok:
            failed = True
        open(os.path.join(OUT, name), 'w', encoding='utf-8', newline='\n').write(svg)
        records.append({
            'file': name,
            'story_id': story_id,
            'tier': tier,
            'title': title,
            'author': author,
            'genre': genre,
            'pack': pack,
            'palette': palette,
        })
    payload = json.dumps({'inputs': records}, indent=2, ensure_ascii=False) + '\n'
    open(os.path.join(OUT, 'inputs.json'), 'w', encoding='utf-8', newline='\n').write(payload)
    print('wrote', OUT, 'inputs', len(records))
    return 1 if failed else 0


if __name__ == '__main__':
    raise SystemExit(main())
