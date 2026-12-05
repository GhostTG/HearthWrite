"""Compare before/after PNG pairs in C:\\Users\\Tre\\hw-p0."""
from __future__ import annotations

import json
import struct
import zlib
from pathlib import Path

ROOT = Path(r"C:\Users\Tre\hw-p0")
BEFORE = ROOT / "before"
AFTER = ROOT / "after"
OUT = ROOT / "diff"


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
        if b not in (0, 1, 2, 3, 4):
            raise ValueError(f"filter {b}")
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


def write_png(path: Path, w: int, h: int, rgba: bytes) -> None:
    def chunk(tag: bytes, body: bytes) -> bytes:
        return struct.pack(">I", len(body)) + tag + body + struct.pack(">I", zlib.crc32(tag + body) & 0xFFFFFFFF)

    rows = []
    for y in range(h):
        row = bytes([0]) + rgba[y * w * 4 : (y + 1) * w * 4]
        rows.append(row)
    compressed = zlib.compress(b"".join(rows), 9)
    ihdr = struct.pack(">IIBBBBB", w, h, 8, 6, 0, 0, 0)
    png = b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", compressed) + chunk(b"IEND", b"")
    path.write_bytes(png)


def diff_pair(before: Path, after: Path, out: Path) -> dict:
    w1, h1, px1 = read_png(before)
    w2, h2, px2 = read_png(after)
    w = min(w1, w2)
    h = min(h1, h2)
    diff_px = bytearray(w * h * 4)
    changed = 0
    total = w * h
    for y in range(h):
        for x in range(w):
            i = (y * w + x) * 4
            i1 = (y * w1 + x) * 4
            i2 = (y * w2 + x) * 4
            if px1[i1 : i1 + 3] == px2[i2 : i2 + 3]:
                diff_px[i : i + 3] = px1[i1 : i1 + 3]
                diff_px[i + 3] = 255
            else:
                changed += 1
                diff_px[i : i + 3] = (255, 0, 0)
                diff_px[i + 3] = 255
    OUT.mkdir(parents=True, exist_ok=True)
    write_png(out, w, h, bytes(diff_px))
    pct = (changed / total) * 100 if total else 0
    return {"file": before.name, "changed_pixels": changed, "total_pixels": total, "diff_percent": round(pct, 4)}


def main() -> None:
    rows = []
    for before in sorted(BEFORE.glob("*.png")):
        after = AFTER / before.name
        if not after.exists():
            rows.append({"file": before.name, "error": "missing after"})
            continue
        out = OUT / before.name.replace(".png", "-diff.png")
        rows.append(diff_pair(before, after, out))
    summary = {
        "pairs": len(rows),
        "max_diff_percent": max((r.get("diff_percent", 0) for r in rows), default=0),
        "results": rows,
    }
    (ROOT / "diff-summary.json").write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    main()