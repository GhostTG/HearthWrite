import { afterEach, describe, expect, it } from "vitest";
import {
  computeSprintWordDelta,
  formatSprintCountdown,
  getSprintPhase,
  getSprintRemainingSeconds,
  getWpCommunitiesBootstrap,
  isCheckpointVeiled,
  isCommunitiesV2Enabled,
  parseSprintTimestamp,
  revealCheckpointId,
} from "../../islands/communities/bootstrap";

afterEach(() => {
  if (typeof window !== "undefined") {
    delete window.HearthwriteCommunities;
    delete window.HearthwriteCore;
  }
});

describe("isCommunitiesV2Enabled", () => {
  it("defaults strictly to false when boot or features are missing or false", () => {
    expect(isCommunitiesV2Enabled()).toBe(false);
    expect(isCommunitiesV2Enabled(null)).toBe(false);
    expect(isCommunitiesV2Enabled({})).toBe(false);
    expect(isCommunitiesV2Enabled({ features: undefined })).toBe(false);
    expect(isCommunitiesV2Enabled({ features: {} })).toBe(false);
    expect(isCommunitiesV2Enabled({ features: { communitiesV2: false } })).toBe(false);
  });

  it("returns true only when features.communitiesV2 is strictly true", () => {
    expect(isCommunitiesV2Enabled({ features: { communitiesV2: true } })).toBe(true);
    expect(
      isCommunitiesV2Enabled({
        features: { communitiesV2: "true" as unknown as boolean },
      }),
    ).toBe(false);
    expect(
      isCommunitiesV2Enabled({
        features: { communitiesV2: 1 as unknown as boolean },
      }),
    ).toBe(false);
  });

  it("parses window.HearthwriteCommunities with communitiesV2 defaulted to false", () => {
    if (typeof window === "undefined") return;
    window.HearthwriteCommunities = { communitySlug: "ink-guild" };
    expect(getWpCommunitiesBootstrap().features?.communitiesV2).toBe(false);

    window.HearthwriteCommunities = {
      communitySlug: "ink-guild",
      features: { communitiesV2: true },
    };
    expect(getWpCommunitiesBootstrap().features?.communitiesV2).toBe(true);
  });
});

describe("sprint phase & countdown helpers", () => {
  it("parses ISO and MySQL UTC timestamps and rejects invalid values", () => {
    expect(parseSprintTimestamp(null)).toBeNull();
    expect(parseSprintTimestamp("")).toBeNull();
    expect(parseSprintTimestamp("not-a-timestamp")).toBeNull();

    const iso = parseSprintTimestamp("2027-01-02T12:00:00Z");
    const mysql = parseSprintTimestamp("2027-01-02 12:00:00");
    expect(iso).not.toBeNull();
    expect(mysql).toBe(iso);
  });

  it("determines scheduled, active, debrief, and ended sprint phases", () => {
    const sprint = {
      status: "active",
      starts_at: "2027-01-02T12:00:00Z",
      ends_at: "2027-01-02T12:20:00Z",
      debrief_ends_at: "2027-01-02T12:35:00Z",
      duration_minutes: 20,
    };

    expect(getSprintPhase(sprint, Date.parse("2027-01-02T11:55:00Z"))).toBe("scheduled");
    expect(getSprintPhase(sprint, Date.parse("2027-01-02T12:05:00Z"))).toBe("active");
    expect(getSprintPhase(sprint, Date.parse("2027-01-02T12:25:00Z"))).toBe("debrief");
    expect(getSprintPhase(sprint, Date.parse("2027-01-02T12:40:00Z"))).toBe("ended");
    expect(
      getSprintPhase({ ...sprint, status: "cancelled" }, Date.parse("2027-01-02T12:05:00Z")),
    ).toBe("ended");
  });

  it("computes remaining seconds per sprint phase", () => {
    const sprint = {
      status: "active",
      starts_at: "2027-01-02T12:00:00Z",
      ends_at: "2027-01-02T12:20:00Z",
      debrief_ends_at: "2027-01-02T12:30:00Z",
    };

    expect(getSprintRemainingSeconds(sprint, Date.parse("2027-01-02T11:58:00Z"))).toBe(120);
    expect(getSprintRemainingSeconds(sprint, Date.parse("2027-01-02T12:15:00Z"))).toBe(300);
    expect(getSprintRemainingSeconds(sprint, Date.parse("2027-01-02T12:25:30Z"))).toBe(270);
    expect(getSprintRemainingSeconds(sprint, Date.parse("2027-01-02T12:31:00Z"))).toBe(0);
  });

  it("formats countdown strings cleanly in mm:ss and h:mm:ss", () => {
    expect(formatSprintCountdown(0)).toBe("00:00");
    expect(formatSprintCountdown(-15)).toBe("00:00");
    expect(formatSprintCountdown(Number.NaN)).toBe("00:00");
    expect(formatSprintCountdown(7)).toBe("00:07");
    expect(formatSprintCountdown(65)).toBe("01:05");
    expect(formatSprintCountdown(1200)).toBe("20:00");
    expect(formatSprintCountdown(3661)).toBe("1:01:01");
  });

  it("computes non-negative word deltas safely", () => {
    expect(computeSprintWordDelta(1200, 1685)).toBe(485);
    expect(computeSprintWordDelta(1500, 1500)).toBe(0);
    expect(computeSprintWordDelta(1500, 1200)).toBe(0);
    expect(computeSprintWordDelta(Number.NaN, 400)).toBe(400);
  });
});

describe("checkpoint spoiler-veil helpers", () => {
  it("veils locked checkpoints until manually revealed, and never veils unlocked checkpoints", () => {
    const locked = { id: 42, unlocked_by_progress: false };
    const unlocked = { id: 43, unlocked_by_progress: true };
    const implicitLocked = { id: 44 };

    expect(isCheckpointVeiled(unlocked, [])).toBe(false);
    expect(isCheckpointVeiled(locked, [])).toBe(true);
    expect(isCheckpointVeiled(implicitLocked, new Set<number>())).toBe(true);

    expect(isCheckpointVeiled(locked, [42])).toBe(false);
    expect(isCheckpointVeiled(locked, new Set([42]))).toBe(false);
    expect(isCheckpointVeiled(locked, [99])).toBe(true);
  });

  it("reveals checkpoint ids immutably and idempotently", () => {
    const initial = [10];
    const next = revealCheckpointId(initial, 42);
    expect(next).toEqual([10, 42]);
    expect(initial).toEqual([10]);
    expect(revealCheckpointId(next, 42)).toEqual([10, 42]);
    expect(revealCheckpointId(next, 0)).toEqual([10, 42]);
    expect(revealCheckpointId(next, -5)).toEqual([10, 42]);
  });
});
