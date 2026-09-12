import re
from pathlib import Path

base = Path(__file__).resolve().parents[1] / "assets/icons/recraft-genres-ranks"


def strip_bg(svg: str) -> str:
    svg = re.sub(
        r'<path transform="translate\(0,0\)" fill="rgb\(11,11,11\)" d="M 0 0 L 2048 0 L 2048 2048 L 0 2048 L 0 0 z"/>',
        "",
        svg,
    )
    svg = re.sub(
        r'<path transform="translate\(0,0\)" fill="rgb\(250,250,250\)" d="M 0 0 L 2048 0 L 2048 2048 L 0 2048 L 0 0 z"/>',
        "",
        svg,
    )
    svg = re.sub(
        r'<path transform="translate\(0,0\)" fill="rgb\(231,230,230\)" d="M 0 0 L 2048 0 L 2048 2048 L 0 2048 L 0 0 z"/>',
        "",
        svg,
    )
    return svg


def clean_bronze(svg: str) -> str:
    # Bottom curved wordmark band + letter glyphs (keep central serif "3").
    patterns = [
        r'<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 879 1841\.6[^"]*"/>',
        r'<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 681\.585 1780\.97[^"]*"/>',
        r'<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 1033\.51 1856\.73[^"]*"/>',
        r'<path transform="translate\(0,0\)" fill="rgb\(235,169,142\)" d="M 879\.154 1757\.03[^"]*"/>',
        r'<path transform="translate\(0,0\)" fill="rgb\(235,169,142\)" d="M 815\.072 1742\.12[^"]*"/>',
        r'<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 1297\.07 1714\.07[^"]*"/>',
    ]
    for pattern in patterns:
        svg = re.sub(pattern, "", svg)

    letter_re = re.compile(
        r'<path transform="translate\(0,0\)" fill="rgb\(43,20,5\)" d="M (?:876|745|1292|811|1111|1016|1182|932|1208|1202|1241|980)[^"]*"/>'
    )
    svg = letter_re.sub("", svg)
    return svg


for name in ("rank-gold.svg", "rank-silver.svg", "rank-bronze.svg"):
    path = base / name
    text = path.read_text(encoding="utf-8")
    text = strip_bg(text)
    if name == "rank-bronze.svg":
        text = clean_bronze(text)
    path.write_text(text, encoding="utf-8")
    print(f"{name}: paths={text.count('<path')}, wordmark={('879 1841' in text)}")
