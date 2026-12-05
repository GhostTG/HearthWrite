#!/usr/bin/env python3
"""Compare a rebuilt Room dist directory to the committed tree.

P0-10 committed scene tokens only. A full ``dist_build.py`` rebuild also
emits covers, the scene partial, and hw-defs, which land in later slices.
Files the rebuild produces but that are not committed yet are not a failure.
A committed file the rebuild does not produce is a failure. Every committed
file other than manifest.json must match the rebuild byte for byte.

manifest.json is compared, ignoring timestamp-like keys, only when the
committed file set equals the rebuild. A tokens-only manifest is not the
full-kit manifest.

A missing or empty committed directory passes. Exit 1 on drift.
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
    only_rebuilt = sorted(set(left) - set(right))
    only_committed = sorted(set(right) - set(left))
    if only_committed:
        print("compare-room-dist: FAIL committed files are not in the rebuild")
        print("  only in committed:", ", ".join(only_committed[:12]))
        return 1
    if only_rebuilt:
        print(
            f"compare-room-dist: {len(only_rebuilt)} rebuild file(s) are not committed yet"
        )
    same_set = not only_rebuilt and not only_committed
    for rel in right:
        rebuilt_file = rebuilt / rel
        committed_file = committed / rel
        if rel.endswith("manifest.json"):
            if not same_set:
                continue
            rebuilt_manifest = strip_stamps(json.loads(rebuilt_file.read_text()))
            committed_manifest = strip_stamps(json.loads(committed_file.read_text()))
            if rebuilt_manifest != committed_manifest:
                print(f"compare-room-dist: FAIL {rel} (ignoring timestamp keys)")
                return 1
            continue
        if rebuilt_file.read_bytes() != committed_file.read_bytes():
            print(f"compare-room-dist: FAIL {rel}")
            return 1
    print(f"compare-room-dist: PASS ({len(right)} committed file(s) match)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
