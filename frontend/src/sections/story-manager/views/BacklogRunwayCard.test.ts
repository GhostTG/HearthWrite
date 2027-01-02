import { describe, expect, it } from "vitest";
import { computeBacklogRunway } from "./BacklogRunwayCard";

describe("computeBacklogRunway", () => {
  const anchor = new Date("2026-01-10T12:00:00Z");

  it("reports growing pace when weekly output exceeds release burn", () => {
    const result = computeBacklogRunway({
      draftedChapters: 10,
      draftedWords: 20000,
      chaptersPerWeek: 2,
      dailyWordGoal: 1000,
      avgChapterWords: 2000,
      now: anchor,
    });

    expect(result.runwayWeeks).toBe(5);
    expect(result.runwayDays).toBe(35);
    expect(result.runwayDateLabel).toBe("Feb 14");
    expect(result.netWordsPerWeek).toBe(3000);
    expect(result.paceStatus).toBe("growing");
  });

  it("reports steady pace when weekly output closely matches release burn", () => {
    const result = computeBacklogRunway({
      draftedChapters: 6,
      draftedWords: 12000,
      chaptersPerWeek: 3,
      dailyWordGoal: 860,
      avgChapterWords: 2000,
      now: anchor,
    });

    expect(result.runwayWeeks).toBe(2);
    expect(result.runwayDateLabel).toBe("Jan 24");
    expect(result.netWordsPerWeek).toBe(20);
    expect(result.paceStatus).toBe("steady");
  });

  it("reports burning pace when release burn outpaces weekly writing output", () => {
    const result = computeBacklogRunway({
      draftedChapters: 9,
      draftedWords: 18000,
      chaptersPerWeek: 3,
      dailyWordGoal: 500,
      avgChapterWords: 2000,
      now: anchor,
    });

    expect(result.runwayWeeks).toBe(3);
    expect(result.runwayDateLabel).toBe("Jan 31");
    expect(result.netWordsPerWeek).toBe(-2500);
    expect(result.paceStatus).toBe("burning");
  });

  it("handles zero drafted chapters honestly without inventing a date", () => {
    const result = computeBacklogRunway({
      draftedChapters: 0,
      draftedWords: 0,
      chaptersPerWeek: 3,
      dailyWordGoal: 1000,
      avgChapterWords: 2000,
      now: anchor,
    });

    expect(result.runwayWeeks).toBe(0);
    expect(result.runwayDays).toBe(0);
    expect(result.runwayDateLabel).toBe("—");
    expect(result.paceStatus).toBe("none");
  });

  it("handles zero cadence honestly without division by zero or fake dates", () => {
    const result = computeBacklogRunway({
      draftedChapters: 8,
      draftedWords: 16000,
      chaptersPerWeek: 0,
      dailyWordGoal: 1000,
      avgChapterWords: 2000,
      now: anchor,
    });

    expect(result.runwayWeeks).toBe(0);
    expect(result.runwayDays).toBe(0);
    expect(result.runwayDateLabel).toBe("—");
    expect(result.netWordsPerWeek).toBe(7000);
    expect(result.paceStatus).toBe("none");
  });

  it("calculates fractional weeks accurately and infers avg chapter words when omitted", () => {
    const result = computeBacklogRunway({
      draftedChapters: 5,
      draftedWords: 12500,
      chaptersPerWeek: 3,
      dailyWordGoal: 1200,
      now: anchor,
    });

    expect(result.runwayWeeks).toBe(1.7);
    expect(result.runwayDays).toBe(12);
    expect(result.runwayDateLabel).toBe("Jan 22");
    expect(result.netWordsPerWeek).toBe(900);
    expect(result.paceStatus).toBe("growing");
  });
});
