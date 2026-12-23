import { afterEach, describe, expect, it, vi } from "vitest";
import { getStoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "./api";
import { deskShellExit } from "./deskUrl";

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe("getStoryManagerBoot", () => {
  it("falls back to data attributes when window.HearthwriteStoryManager is missing", () => {
    vi.stubGlobal("window", {});
    const fakeEl = {
      getAttribute: (name: string) =>
        name === "data-story-id" ? "42" : name === "data-shell" ? "focus" : null,
    } as unknown as HTMLElement;
    const boot = getStoryManagerBoot(fakeEl);
    expect(boot.storyId).toBe(42);
    expect(boot.shell).toBe("focus");
    expect(boot.initialPayload).toBeNull();
  });

  it("preserves hydrated initialPayload when story data is present", () => {
    const initialPayload = { story: { id: 99, title: "Test" } } as unknown as Record<string, unknown>;
    vi.stubGlobal("window", {
      HearthwriteStoryManager: { storyId: 99, shell: "focus", initialPayload },
    });
    const boot = getStoryManagerBoot(null);
    expect(boot.storyId).toBe(99);
    expect(boot.initialPayload).toBe(initialPayload);
  });
});

describe("deskShellExit", () => {
  it("returns empty string when target matches current pathname and search to prevent redirect loops", () => {
    vi.stubGlobal("window", {
      location: {
        origin: "https://hearthwrite.com",
        pathname: "/studio/write/",
        search: "?story_id=12&mode=write&chapter_id=34",
      },
    });
    const target = deskShellExit({
      shell: "embedded",
      focusEnabled: true,
      focusUrl: "https://hearthwrite.com/studio/write/?story_id=12",
      manageUrl: "https://hearthwrite.com/studio/?hw_dashboard=manage&story_id=12",
      mode: "write",
      chapterId: 34,
      entryId: null,
      utility: null,
    });
    expect(target).toBe("");
  });

  it("returns focus URL when switching from embedded manage page to write mode", () => {
    vi.stubGlobal("window", {
      location: {
        origin: "https://hearthwrite.com",
        pathname: "/studio/",
        search: "?hw_dashboard=manage&story_id=12",
      },
    });
    const target = deskShellExit({
      shell: "embedded",
      focusEnabled: true,
      focusUrl: "https://hearthwrite.com/studio/write/?story_id=12",
      manageUrl: "https://hearthwrite.com/studio/?hw_dashboard=manage&story_id=12",
      mode: "write",
      chapterId: 34,
      entryId: null,
      utility: null,
    });
    expect(target).toBe("/studio/write/?story_id=12&mode=write&chapter_id=34");
  });

  it("stays in focus shell when switching to Home (overview) so Story Details renders", () => {
    vi.stubGlobal("window", {
      location: {
        origin: "https://hearthwrite.com",
        pathname: "/studio/write/",
        search: "?story_id=12&mode=write&chapter_id=34",
      },
    });
    const target = deskShellExit({
      shell: "focus",
      focusEnabled: true,
      focusUrl: "https://hearthwrite.com/studio/write/?story_id=12",
      manageUrl: "https://hearthwrite.com/studio/?hw_dashboard=manage&story_id=12",
      mode: "overview",
      chapterId: 34,
      entryId: null,
      utility: null,
    });
    expect(target).toBe("");
  });
});

describe("postManager", () => {
  const boot = {
    ajaxUrl: "/wp-admin/admin-ajax.php",
    nonce: "n1",
    storyManagerNonce: "n2",
    storyNonce: "n3",
    storyId: 10,
    shell: "focus" as const,
    focusEnabled: true,
    focusUrl: "/studio/write/?story_id=10",
    manageUrl: "/studio/?hw_dashboard=manage&story_id=10",
  };

  it("throws ManagerRequestError with bad_json code on non-JSON server response", async () => {
    vi.stubGlobal("window", { setTimeout, clearTimeout });
    vi.stubGlobal("fetch", vi.fn(async () => ({
      ok: false,
      status: 502,
      json: async () => { throw new SyntaxError("Unexpected token <"); },
    })));
    await expect(postManager(boot, "hw_story_manager_bootstrap", {})).rejects.toMatchObject({
      name: "Error",
      code: "bad_json",
      status: 502,
    });
  });

  it("throws ManagerRequestError with timeout code when fetch aborts", async () => {
    vi.stubGlobal("window", { setTimeout, clearTimeout });
    vi.stubGlobal("fetch", vi.fn(async () => {
      throw new DOMException("Aborted", "AbortError");
    }));
    const err = await postManager(boot, "hw_story_manager_bootstrap", {}).catch((e) => e);
    expect(err).toBeInstanceOf(ManagerRequestError);
    expect((err as ManagerRequestError).code).toBe("timeout");
    expect((err as ManagerRequestError).status).toBe(408);
  });
});

describe("split-module singleton resilience", () => {
  it("shares the same DeskContext across reset module evaluations", async () => {
    const first = await import("./deskContext");
    vi.resetModules();
    const second = await import("./deskContext");
    expect(second.DeskContext).toBe(first.DeskContext);
  });

  it("shares bound desk live state across reset module evaluations", async () => {
    const first = await import("./deskActionsCore");
    const fakeLive = { state: {} as never, boot: {} as never, phone: false };
    first.bindDesk(fakeLive);
    vi.resetModules();
    const second = await import("./deskActionsCore");
    expect(second.getLive()).toBe(fakeLive);
    second.bindDesk(null);
  });
});

describe("normalizePayload and initDeskState", () => {
  it("normalizes sparse and PHP-object-encoded payloads without throwing", async () => {
    const { normalizePayload } = await import("./deskPatch");
    const { initDeskState } = await import("./deskState");
    const sparse = {
      story: { id: 7, title: "Sparse", genres: { "0": "Fantasy", "2": "Cozy" } },
      tree: { volumes: null, ungrouped: { "0": { id: 101, title: "Ch 1", status: "draft" } } },
      entities: null,
      notes: undefined,
      links: { "1": { id: 1, story_id: 7, from_kind: "chapter", from_id: 101, to_kind: "note", to_id: 2, link_role: "ref" } },
      strip: null,
      progress: undefined,
      exits: null,
    } as unknown as import("./types").StoryManagerPayload;

    const normalized = normalizePayload(sparse);
    expect(normalized.story.genres).toEqual(["Fantasy", "Cozy"]);
    expect(normalized.tree.volumes).toEqual([]);
    expect(normalized.tree.ungrouped).toHaveLength(1);
    expect(normalized.entities).toEqual([]);
    expect(normalized.notes).toEqual([]);
    expect(normalized.links).toHaveLength(1);
    expect(normalized.exits).toEqual({});

    const state = initDeskState(sparse, false, false);
    expect(state.mode).toBe("overview");
    expect(state.chapterId).toBeNull();

    vi.stubGlobal("window", {
      location: { search: "?story_id=7&chapter_id=101" },
    });
    const deepLinked = initDeskState(sparse, false, false);
    expect(deepLinked.mode).toBe("write");
    expect(deepLinked.chapterId).toBe(101);
  });
});

describe("global story guide storage", () => {
  it("persists a single global seen flag across tabs and syncs to WordPress", async () => {
    const store = new Map<string, string>();
    const fetchMock = vi.fn(async () => ({
      ok: true,
      status: 200,
      json: async () => ({ success: true, data: { guide_seen: true } }),
    }));
    vi.stubGlobal("window", {
      setTimeout,
      clearTimeout,
      localStorage: {
        getItem: (k: string) => store.get(k) ?? null,
        setItem: (k: string, v: string) => { store.set(k, v); },
      },
    });
    vi.stubGlobal("fetch", fetchMock);

    const { hasSeenStoryGuide, markStoryGuideSeen } = await import("./tabGuideStorage");
    expect(hasSeenStoryGuide(false)).toBe(false);
    expect(hasSeenStoryGuide(true)).toBe(true);
    store.clear();
    expect(hasSeenStoryGuide(false)).toBe(false);

    markStoryGuideSeen({
      ajaxUrl: "/wp-admin/admin-ajax.php",
      nonce: "n1",
      storyManagerNonce: "n2",
      storyNonce: "n3",
      storyId: 10,
      shell: "focus",
      focusEnabled: true,
      focusUrl: "",
      manageUrl: "",
    });
    expect(hasSeenStoryGuide(false)).toBe(true);
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
});
