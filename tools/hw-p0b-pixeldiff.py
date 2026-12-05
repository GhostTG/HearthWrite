"""Pixel diff baseline vs experiment for C:\\Users\\Tre\\hw-p0b @ 1440."""
from __future__ import annotations

import json
import struct
import zlib
from pathlib import Path

ROOT = Path(r"C:\Users\Tre\hw-p0b")
BEFORE = ROOT / "baseline"
AFTER = ROOT / "experiment"
OUT = ROOT / "diff"


def paeth(a: int, b: int, c: int) -> int:
    p = a + b - c
    pa = abs(p - a)
    pb = abs(p - b)
    pc = abs(p - c)
    if pa <= pb and pa <= pc:
        return a
    if pb <= pc:
        return b
    return c


def read_png(path: Path) -> tuple[int, int, bytes]:
    data = path.read_bytes()
    if data[:8] != b"\x89PNG\r\n\x1a\n":
        raise ValueError(f"not png: {path}")
    w = h = None
    pos = 8
    raw = b""
    while pos < len(data):
        length = struct.unpack(">I", data[pos : pos + 4])[0]
        ctype = data[pos + 4 : pos + 8]
        body = data[pos + 8 : pos + 8 + length]
        pos += 8 + length + 4
        if ctype == b"IHDR":
            w, h = struct.unpack(">II", body[:8])
        elif ctype == b"IDAT":
            raw += body
        elif ctype == b"IEND":
            break
    if w is None or h is None:
        raise ValueError(path)
    raw_data = zlib.decompress(raw)
    stride = w * 4 + 1
    pixels = bytearray(w * h * 4)
    prev = bytearray(stride)
    off = 0
    for y in range(h):
        b = raw_data[off]
        off += 1
        scan = bytearray(raw_data[off : off + stride - 1])
        off += stride - 1
        recon = bytearray(len(scan))
        for i, v in enumerate(scan):
            left = recon[i - 1] if i >= 4 else 0
            up = prev[i] if i < len(prev) else 0
            ul = prev[i - 1] if i >= 4 else 0
            if b == 0:
                c = v
            elif b == 1:
                c = (v + left) & 255
            elif b == 2:
                c = (v + up) & 255
            elif b == 3:
                c = (v + ((left + up) // 2)) & 255
            else:
                c = (v + paeth(left, up, ul)) & 255
            recon[i] = c
        prev = recon
        for x in range(w):
            i = x * 4
            o = (y * w + x) * 4
            pixels[o : o + 4] = recon[i : i + 4]
    return w, h, bytes(pixels)


def diff_pair(before: Path, after: Path) -> dict:
    w1, h1, px1 = read_png(before)
    w2, h2, px2 = read_png(after)
    w = min(w1, w2)
    h = min(h1, h2)
    changed = 0
    total = w * h
    for y in range(h):
        for x in range(w):
            i1 = (y * w1 + x) * 4
            i2 = (y * w2 + x) * 4
            if px1[i1 : i1 + 3] != px2[i2 : i2 + 3]:
                changed += 1
    pct = (changed / total) * 100 if total else 0
    return {
        "file": before.name,
        "width": w,
        "height": h,
        "pixels_different": changed,
        "pixels_total": total,
        "pct_different": round(pct, 4),
    }


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    rows = []
    for before in sorted(BEFORE.glob("*-dark-1440-full.png")):
        after = AFTER / before.name
        if not after.is_file():
            rows.append({"file": before.name, "error": "missing experiment shot"})
            continue
        rows.append(diff_pair(before, after))
    summary = {
        "max_pct_different": max((r.get("pct_different", 0) for r in rows), default=0),
        "results": rows,
    }
    (ROOT / "pixeldiff.json").write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    main()