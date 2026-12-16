import { afterEach, describe, expect, it, vi } from "vitest";
import type { CommunityRoomPayload, PostDTO } from "../../types/social";
import {
  applyVote,
  patchDiscussion,
  readPostIdFromUrl,
  syncCommunityUrl,
} from "./communitiesUrl";

function makePost(id: number, overrides: Partial<PostDTO> = {}): PostDTO {
  return {
    id,
    author: { id: 10, name: "Author", url: "/u/author", avatar: "" },
    body: `Post ${id}`,
    post_type: "discussion",
    audience: "community",
    community: null,
    created_at: "2026-12-10T12:00:00Z",
    reason: "",
    reason_code: "community",
    my_vote: 0,
    score: 0,
    up_count: 0,
    down_count: 0,
    ...overrides,
  };
}

function stubBrowserUrl(href: string) {
  const pushState = vi.fn();
  const replaceState = vi.fn();
  const parsed = new URL(href);
  vi.stubGlobal("window", {
    location: {
      href: parsed.href,
      search: parsed.search,
    },
    history: {
      pushState,
      replaceState,
    },
  });
  return { pushState, replaceState };
}

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("applyVote", () => {
  it("patches vote fields immutably when row id matches", () => {
    const original = makePost(7, { score: 2, up_count: 2, down_count: 0, my_vote: 0 });
    const updated = applyVote(original, 7, { mine: 1, score: 3, up_count: 3, down_count: 0 });

    expect(updated).not.toBe(original);
    expect(updated.my_vote).toBe(1);
    expect(updated.score).toBe(3);
    expect(updated.up_count).toBe(3);
    expect(updated.down_count).toBe(0);
    expect(original.score).toBe(2);
  });

  it("returns the exact same reference when row id does not match", () => {
    const original = makePost(7);
    const result = applyVote(original, 99, { mine: -1, score: -1, up_count: 0, down_count: 1 });
    expect(result).toBe(original);
  });
});

describe("patchDiscussion", () => {
  it("updates both focus and matching discussion row", () => {
    let focus: PostDTO | null = makePost(2, { body: "Before" });
    let room: CommunityRoomPayload | null = {
      discussion: [makePost(1, { body: "Keep" }), makePost(2, { body: "Before" })],
    } as CommunityRoomPayload;

    patchDiscussion(
      (fn) => {
        focus = fn(focus);
      },
      (fn) => {
        room = fn(room);
      },
      2,
      (post) => ({ ...post, body: "After" }),
    );

    expect(focus?.body).toBe("After");
    expect(room?.discussion[0]?.body).toBe("Keep");
    expect(room?.discussion[1]?.body).toBe("After");
  });

  it("leaves null state and non-matching focus untouched", () => {
    let focus: PostDTO | null = makePost(5, { body: "Other" });
    let room: CommunityRoomPayload | null = null;

    patchDiscussion(
      (fn) => {
        focus = fn(focus);
      },
      (fn) => {
        room = fn(room);
      },
      2,
      (post) => ({ ...post, body: "Changed" }),
    );

    expect(focus?.body).toBe("Other");
    expect(room).toBeNull();
  });
});

describe("readPostIdFromUrl", () => {
  it("parses positive integers and floors positive floats", () => {
    stubBrowserUrl("https://hearthwrite.test/communities/?hw_post=42");
    expect(readPostIdFromUrl()).toBe(42);

    stubBrowserUrl("https://hearthwrite.test/communities/?hw_post=42.9");
    expect(readPostIdFromUrl()).toBe(42);
  });

  it("returns 0 for missing, zero, negative, or non-numeric query values", () => {
    for (const query of ["", "?hw_post=0", "?hw_post=-5", "?hw_post=abc", "?hw_post=Infinity"]) {
      stubBrowserUrl(`https://hearthwrite.test/communities/${query}`);
      expect(readPostIdFromUrl()).toBe(0);
    }
  });

  it("returns 0 safely when window is unavailable", () => {
    vi.unstubAllGlobals();
    expect(readPostIdFromUrl()).toBe(0);
  });
});

describe("syncCommunityUrl", () => {
  it("sets hw_community with replaceState by default and preserves unrelated params and hash", () => {
    const { pushState, replaceState } = stubBrowserUrl(
      "https://hearthwrite.test/communities/?foo=bar#top",
    );

    syncCommunityUrl("fantasy-writers");

    expect(pushState).not.toHaveBeenCalled();
    expect(replaceState).toHaveBeenCalledWith(
      {},
      "",
      "/communities/?foo=bar&hw_community=fantasy-writers#top",
    );
  });

  it("sets room_tab for non-discussion tabs when no post is focused and supports push mode", () => {
    const { pushState, replaceState } = stubBrowserUrl("https://hearthwrite.test/communities/");

    syncCommunityUrl("fantasy-writers", "prompts", "push");

    expect(replaceState).not.toHaveBeenCalled();
    expect(pushState).toHaveBeenCalledWith(
      {},
      "",
      "/communities/?hw_community=fantasy-writers&room_tab=prompts",
    );
  });

  it("clears room_tab for discussion tab or when focusing a post", () => {
    const { replaceState: r1 } = stubBrowserUrl(
      "https://hearthwrite.test/communities/?hw_community=fantasy-writers&room_tab=events",
    );
    syncCommunityUrl("fantasy-writers", "discussion");
    expect(r1).toHaveBeenCalledWith({}, "", "/communities/?hw_community=fantasy-writers");

    const { replaceState: r2 } = stubBrowserUrl(
      "https://hearthwrite.test/communities/?hw_community=fantasy-writers&room_tab=prompts",
    );
    syncCommunityUrl("fantasy-writers", "prompts", "replace", 88);
    expect(r2).toHaveBeenCalledWith({}, "", "/communities/?hw_community=fantasy-writers&hw_post=88");
  });

  it("removes community, tab, and post params when slug is empty and postId is 0", () => {
    const { replaceState } = stubBrowserUrl(
      "https://hearthwrite.test/communities/?hw_community=fantasy-writers&room_tab=events&hw_post=12",
    );

    syncCommunityUrl("", "events", "replace", 0);

    expect(replaceState).toHaveBeenCalledWith({}, "", "/communities/");
  });
});
