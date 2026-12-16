import { describe, expect, it } from "vitest";
import type { SocialUserCard } from "../../types/social";
import {
  CAP_LABELS,
  DELEGATABLE_CAPS,
  TIMEOUT_PRESETS,
  canModerateMember,
  emptyPerms,
} from "./manage-shared";

function makeMember(id: number, role?: string): SocialUserCard {
  return {
    id,
    name: `User ${id}`,
    url: `/u/user-${id}`,
    avatar: "",
    role,
  };
}

describe("manage-shared constants", () => {
  it("excludes owner-only capabilities from DELEGATABLE_CAPS and labels every delegatable cap", () => {
    expect(DELEGATABLE_CAPS).not.toContain("manage_roles");
    expect(DELEGATABLE_CAPS).not.toContain("transfer_ownership");
    for (const cap of DELEGATABLE_CAPS) {
      expect(CAP_LABELS[cap]).toBeTruthy();
    }
  });

  it("orders TIMEOUT_PRESETS in strictly increasing duration", () => {
    const minutes = TIMEOUT_PRESETS.map((preset) => preset.minutes);
    expect(minutes).toEqual([10, 60, 1440, 10080]);
  });
});

describe("emptyPerms", () => {
  it("returns all eight capabilities set to false by default", () => {
    expect(emptyPerms()).toEqual({
      edit_settings: false,
      manage_roles: false,
      transfer_ownership: false,
      invite: false,
      moderate_posts: false,
      kick_ban: false,
      manage_prompts: false,
      manage_events: false,
    });
  });

  it("merges partial overrides without mutating subsequent calls", () => {
    const modPerms = emptyPerms({ moderate_posts: true, kick_ban: true });
    expect(modPerms.moderate_posts).toBe(true);
    expect(modPerms.kick_ban).toBe(true);
    expect(modPerms.manage_roles).toBe(false);

    modPerms.edit_settings = true;
    expect(emptyPerms().edit_settings).toBe(false);
  });
});

describe("canModerateMember", () => {
  it("denies self-moderation and invalid actor or target IDs", () => {
    expect(canModerateMember(0, "owner", makeMember(2, "member"))).toBe(false);
    expect(canModerateMember(1, "owner", makeMember(0, "member"))).toBe(false);
    expect(canModerateMember(5, "owner", makeMember(5, "member"))).toBe(false);
  });

  it("enforces strict role hierarchy across owner, moderator, member, and unknown roles", () => {
    expect(canModerateMember(1, "owner", makeMember(2, "moderator"))).toBe(true);
    expect(canModerateMember(1, "owner", makeMember(2, "member"))).toBe(true);
    expect(canModerateMember(1, "owner", makeMember(2, undefined))).toBe(true);
    expect(canModerateMember(1, "owner", makeMember(2, "owner"))).toBe(false);

    expect(canModerateMember(1, "moderator", makeMember(2, "member"))).toBe(true);
    expect(canModerateMember(1, "moderator", makeMember(2, ""))).toBe(true);
    expect(canModerateMember(1, "moderator", makeMember(2, "moderator"))).toBe(false);
    expect(canModerateMember(1, "moderator", makeMember(2, "owner"))).toBe(false);

    expect(canModerateMember(1, "member", makeMember(2, "member"))).toBe(false);
    expect(canModerateMember(1, "member", makeMember(2, "moderator"))).toBe(false);
    expect(canModerateMember(1, "member", makeMember(2, "owner"))).toBe(false);
    expect(canModerateMember(1, "member", makeMember(2, undefined))).toBe(true);
  });

  it("compares roles case-insensitively", () => {
    expect(canModerateMember(1, "OWNER", makeMember(2, "Moderator"))).toBe(true);
    expect(canModerateMember(1, "Moderator", makeMember(2, "MODERATOR"))).toBe(false);
  });
});
