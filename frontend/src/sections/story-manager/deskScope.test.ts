import { afterEach, describe, expect, it, vi } from "vitest";
import { readLastChapter, rememberSitePalette, saveLabel } from "./deskScope";

function stubDomAndStorage(palette: string | null, initial: Record<string, string> = {}) {
  const store = new Map<string, string>(Object.entries(initial));
  const localStorage = {
    getItem: vi.fn((key: string) => store.get(key) ?? null),
    setItem: vi.fn((key: string, value: string) => {
      store.set(key, value);
    }),
  };
  vi.stubGlobal("document", {
    documentElement: {
      getAttribute: vi.fn((attr: string) => (attr === "data-hw-palette" ? palette : null)),
    },
  });
  vi.stubGlobal("window", { localStorage });
  return { store, localStorage };
}

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("saveLabel", () => {
  it("maps every SaveState to its status copy", () => {
    expect(saveLabel("saving")).toBe("Saving…");
    expect(saveLabel("unsaved")).toBe("Unsaved changes");
    expect(saveLabel("failed")).toBe("Not saved");
    expect(saveLabel("saved")).toBe("Saved");
  });
});

describe("rememberSitePalette", () => {
  it("persists light for light and sepia palettes", () => {
    const light = stubDomAndStorage("light");
    rememberSitePalette();
    expect(light.store.get("hw:sitePalette")).toBe("light");

    const sepia = stubDomAndStorage("sepia");
    rememberSitePalette();
    expect(sepia.store.get("hw:sitePalette")).toBe("light");
  });

  it("persists dark for dark, empty, unknown, or missing palettes", () => {
    for (const raw of ["dark", "", "midnight", null]) {
      const { store } = stubDomAndStorage(raw);
      rememberSitePalette();
      expect(store.get("hw:sitePalette")).toBe("dark");
    }
  });

  it("swallows storage errors silently when localStorage is blocked", () => {
    const { localStorage } = stubDomAndStorage("light");
    localStorage.setItem.mockImplementation(() => {
      throw new Error("QuotaExceededError");
    });
    expect(() => rememberSitePalette()).not.toThrow();
  });
});

describe("readLastChapter", () => {
  it("returns the numeric chapter id scoped by storyId", () => {
    stubDomAndStorage("dark", {
      "hw-sm-last-chapter-10": "305",
      "hw-sm-last-chapter-20": "77",
    });

    expect(readLastChapter(10)).toBe(305);
    expect(readLastChapter(20)).toBe(77);
  });

  it("returns null for missing, zero, empty, or non-numeric stored values", () => {
    stubDomAndStorage("dark", {
      "hw-sm-last-chapter-1": "0",
      "hw-sm-last-chapter-2": "",
      "hw-sm-last-chapter-3": "not-a-number",
    });

    expect(readLastChapter(999)).toBeNull();
    expect(readLastChapter(1)).toBeNull();
    expect(readLastChapter(2)).toBeNull();
    expect(readLastChapter(3)).toBeNull();
  });

  it("returns null when localStorage access throws", () => {
    const { localStorage } = stubDomAndStorage("dark");
    localStorage.getItem.mockImplementation(() => {
      throw new Error("SecurityError");
    });

    expect(readLastChapter(10)).toBeNull();
  });
});
