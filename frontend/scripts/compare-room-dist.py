#!/usr/bin/env python3
"""Compare a rebuilt Room dist directory to the committed tree.

Manifest keys whose names look like timestamps are ignored. A missing or
empty committed directory passes: P0-10 is the first slice that commits
assets/room/dist. Exit 1 when file bytes drift.
"""
import json
import sys
from pathlib import Path

STAMP_PARTS = ("time", "date", "stamp", "mtime", "generated", "built")


def strip_stamps(value):
    if isinstance(value, dict):
        return {
            key: strip_stamps(item)
            for key, item in value.items()
            if not any(part in key.lower() for part in STAMP_PARTS)
        }
    if isinstance(value, list):
        return [strip_stamps(item) for item in value]
    return value


def file_list(root: Path):
    return sorted(
        path.relative_to(root).as_posix()
        for path in root.rglob("*")
        if path.is_file()
    )


def main() -> int:
    if len(sys.argv) != 3:
        print("usage: compare-room-dist.py <rebuilt-dir> <committed-dir>", file=sys.stderr)
        return 2
    rebuilt = Path(sys.argv[1])
    committed = Path(sys.argv[2])
    if not committed.is_dir() or not any(path.is_file() for path in committed.rglob("*")):
        print("compare-room-dist: no committed dist; diff check skipped")
        return 0
    left = file_list(rebuilt)
    right = file_list(committed)
    if left != right:
        only_rebuilt = sorted(set(left) - set(right))
        only_committed = sorted(set(right) - set(left))
        print("compare-room-dist: FAIL file list differs")
        if only_rebuilt:
            print("  only in rebuild:", ", ".join(only_rebuilt[:12]))
        if only_committed:
            print("  only in committed:", ", ".join(only_committed[:12]))
        return 1
    for rel in left:
        rebuilt_file = rebuilt / rel
        committed_file = committed / rel
        if rel.endswith("manifest.json"):
            rebuilt_manifest = strip_stamps(json.loads(rebuilt_file.read_text()))
            committed_manifest = strip_stamps(json.loads(committed_file.read_text()))
            if rebuilt_manifest != committed_manifest:
                print(f"compare-room-dist: FAIL {rel} (ignoring timestamp keys)")
                return 1
            continue
        if rebuilt_file.read_bytes() != committed_file.read_bytes():
            print(f"compare-room-dist: FAIL {rel}")
            return 1
    print(f"compare-room-dist: PASS ({len(left)} files)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
