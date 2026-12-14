import { afterEach, describe, expect, it, vi } from "vitest";
import type { WpHomeBootstrap } from "../../../islands/home/bootstrap";
import { SHELF_VARS } from "../../../shared/h3/shelf";
import { CIN_SHELF_VARS, COVER_W, exploreUrl, homeUrl } from "./homeH3Urls";

function stubHomeBootstrap(home?: Partial<WpHomeBootstrap>) {
  vi.stubGlobal("window", {
    HearthwriteHome: home,
  });
}

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("homeH3Urls shelf constants", () => {
  it("exposes cover width and overrides shelf CSS custom properties", () => {
    expect(COVER_W).toBe(156);
    expect(CIN_SHELF_VARS).toMatchObject({
      ...SHELF_VARS,
      "--cw": "156px",
      "--sg": "24px",
    });
  });
});

describe("homeUrl", () => {
  it("falls back to root slash when bootstrap homeUrl is absent", () => {
    stubHomeBootstrap({});

    expect(homeUrl()).toBe("/");
    expect(homeUrl("explore/")).toBe("/explore/");
    expect(homeUrl("/explore/")).toBe("/explore/");
  });

  it("normalizes trailing and leading slashes without producing double slashes", () => {
    stubHomeBootstrap({ homeUrl: "https://hearthwrite.test" });
    expect(homeUrl()).toBe("https://hearthwrite.test/");
    expect(homeUrl("stories/42/")).toBe("https://hearthwrite.test/stories/42/");
    expect(homeUrl("/stories/42/")).toBe("https://hearthwrite.test/stories/42/");

    stubHomeBootstrap({ homeUrl: "https://hearthwrite.test/sub/" });
    expect(homeUrl()).toBe("https://hearthwrite.test/sub/");
    expect(homeUrl("/communities/")).toBe("https://hearthwrite.test/sub/communities/");
  });
});

describe("exploreUrl", () => {
  it("returns explicit bootstrap exploreUrl when provided", () => {
    stubHomeBootstrap({
      homeUrl: "https://hearthwrite.test/",
      exploreUrl: "https://hearthwrite.test/browse-catalog/",
    });

    expect(exploreUrl()).toBe("https://hearthwrite.test/browse-catalog/");
  });

  it("falls back to homeUrl('explore/') when exploreUrl is absent or empty", () => {
    stubHomeBootstrap({ homeUrl: "https://hearthwrite.test/app" });
    expect(exploreUrl()).toBe("https://hearthwrite.test/app/explore/");

    stubHomeBootstrap({ homeUrl: "https://hearthwrite.test/app/", exploreUrl: "" });
    expect(exploreUrl()).toBe("https://hearthwrite.test/app/explore/");

    stubHomeBootstrap({});
    expect(exploreUrl()).toBe("/explore/");
  });
});
