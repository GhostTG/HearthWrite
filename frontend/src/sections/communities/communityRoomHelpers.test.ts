import { afterEach, describe, expect, it, vi } from "vitest";
import {
  TAB_LABELS,
  closesIn,
  eventWhen,
  initials,
  isCoverArt,
  roleWord,
  staffBadge,
} from "./communityRoomHelpers";

afterEach(() => {
  vi.useRealTimers();
});

describe("TAB_LABELS", () => {
  it("maps room tabs to display labels", () => {
    expect(TAB_LABELS).toEqual({
      discussion: "Discussion",
      prompts: "Prompts",
      events: "Events",
    });
  });
});

describe("isCoverArt", () => {
  it("accepts non-empty raster and photo cover URLs", () => {
    expect(isCoverArt("https://cdn.example.com/covers/hearth.jpg")).toBe(true);
    expect(isCoverArt("/wp-content/uploads/2026/banner.webp?w=1200")).toBe(true);
    expect(isCoverArt("/images/room.png")).toBe(true);
  });

  it("rejects empty URLs, hw-icons assets, and SVG files", () => {
    expect(isCoverArt("")).toBe(false);
    expect(isCoverArt("/wp-content/themes/kadence-child/hw-icons/book.png")).toBe(false);
    expect(isCoverArt("/assets/crest.svg")).toBe(false);
    expect(isCoverArt("/assets/CREST.SVG?v=4")).toBe(false);
  });
});

describe("initials", () => {
  it("returns question mark for empty or whitespace-only names", () => {
    expect(initials("")).toBe("?");
    expect(initials("   \t  ")).toBe("?");
  });

  it("takes up to two characters for single-word names", () => {
    expect(initials("a")).toBe("A");
    expect(initials("Merlin")).toBe("ME");
  });

  it("takes first letter of the first two words for multi-word names", () => {
    expect(initials("Jane Doe")).toBe("JD");
    expect(initials("  ada   lovelace  byron ")).toBe("AL");
  });
});

describe("roleWord and staffBadge", () => {
  it("formats known roles and blanks unknown or missing values", () => {
    expect(roleWord("owner")).toBe("Owner");
    expect(roleWord("moderator")).toBe("Moderator");
    expect(roleWord("member")).toBe("Member");
    expect(roleWord("guest")).toBe("");
    expect(roleWord(null)).toBe("");
    expect(roleWord(undefined)).toBe("");
  });

  it("returns staff badges only for owner and moderator", () => {
    expect(staffBadge("owner")).toBe("Owner");
    expect(staffBadge("moderator")).toBe("Moderator");
    expect(staffBadge("member")).toBe("");
    expect(staffBadge("")).toBe("");
    expect(staffBadge(null)).toBe("");
  });
});

describe("closesIn", () => {
  it("returns empty string for missing or unparseable timestamps", () => {
    expect(closesIn()).toBe("");
    expect(closesIn(null)).toBe("");
    expect(closesIn("not-a-date")).toBe("");
  });

  it("formats closed, minute, hour, and day horizons deterministically", () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date("2026-12-14T12:00:00Z"));

    expect(closesIn("2026-12-14T11:55:00Z")).toBe("Closed");
    expect(closesIn("2026-12-14T12:00:00Z")).toBe("Closes in 1m");
    expect(closesIn("2026-12-14T12:45:00Z")).toBe("Closes in 45m");
    expect(closesIn("2026-12-14T13:00:00Z")).toBe("Closes in 1h");
    expect(closesIn("2026-12-15T12:00:00Z")).toBe("Closes in 24h");
    expect(closesIn("2026-12-16T11:00:00Z")).toBe("Closes in 47h");
    expect(closesIn("2026-12-16T12:00:00Z")).toBe("Closes in 2d");
    expect(closesIn("2026-12-19T12:00:00Z")).toBe("Closes in 5d");
  });

  it("handles space-separated MySQL timestamps", () => {
    vi.useFakeTimers();
    const now = new Date(2026, 11, 14, 12, 0, 0);
    vi.setSystemTime(now);

    expect(closesIn("2026-12-14 14:00:00")).toBe("Closes in 2h");
  });
});

describe("eventWhen", () => {
  it("returns null for empty or invalid timestamps", () => {
    expect(eventWhen("")).toBeNull();
    expect(eventWhen("invalid-timestamp")).toBeNull();
  });

  it("extracts day, short month, and weekday/time string for ISO and SQL timestamps", () => {
    const isoResult = eventWhen("2026-12-14T18:30:00");
    expect(isoResult).not.toBeNull();
    expect(isoResult?.day).toBe("14");
    expect(isoResult?.month.length).toBeGreaterThan(0);
    expect(isoResult?.when.length).toBeGreaterThan(0);

    const sqlResult = eventWhen("2026-12-14 18:30:00");
    expect(sqlResult).toEqual(isoResult);
  });
});
