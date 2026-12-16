import { describe, expect, it } from "vitest";
import { tokenizeSpoilers } from "./spoilerTokens";

describe("tokenizeSpoilers", () => {
  it("leaves plain text untouched when no spoiler markers exist", () => {
    expect(tokenizeSpoilers("No spoilers here!")).toEqual([
      { spoiler: false, text: "No spoilers here!" },
    ]);
  });

  it("parses both ||Discord|| and >!Reddit!< inline spoiler syntax", () => {
    expect(
      tokenizeSpoilers("Wait until ||the final vault|| and >!the second crown!< appear."),
    ).toEqual([
      { spoiler: false, text: "Wait until " },
      { spoiler: true, text: "the final vault" },
      { spoiler: false, text: " and " },
      { spoiler: true, text: "the second crown" },
      { spoiler: false, text: " appear." },
    ]);
  });
});
