import { describe, expect, it } from "vitest";
import { findTextMatches } from "./findReplace";

describe("findTextMatches", () => {
  const segments = [
    { text: "Mara crossed the gate at dawn.", pos: 1 },
    { text: "A gatehouse stood beyond the Gate.", pos: 40 },
  ];

  it("matches case-insensitively across text segments by default", () => {
    const matches = findTextMatches(segments, "gate");
    expect(matches).toEqual([
      { from: 18, to: 22 },
      { from: 42, to: 46 },
      { from: 69, to: 73 },
    ]);
  });

  it("respects wholeWord and caseSensitive options", () => {
    expect(findTextMatches(segments, "gate", { wholeWord: true })).toEqual([
      { from: 18, to: 22 },
      { from: 69, to: 73 },
    ]);
    expect(findTextMatches(segments, "Gate", { caseSensitive: true, wholeWord: true })).toEqual([
      { from: 69, to: 73 },
    ]);
  });

  it("returns empty array for empty query", () => {
    expect(findTextMatches(segments, "")).toEqual([]);
  });
});
