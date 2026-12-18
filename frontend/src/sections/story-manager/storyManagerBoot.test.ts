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
