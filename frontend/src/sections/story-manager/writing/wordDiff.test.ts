import { describe, expect, it } from "vitest";
import { diffWords, htmlToPlainText } from "./wordDiff";

describe("wordDiff", () => {
  it("strips HTML tags and decodes entities", () => {
    expect(htmlToPlainText("<p>Mara &amp; <em>Kael</em> arrived.</p><p>Night fell.</p>")).toBe(
      "Mara & Kael arrived.\nNight fell.",
    );
  });

  it("produces minimal word-level add/del/same chunks", () => {
    const result = diffWords("The dark gate opened slowly", "The iron gate opened fast");
    expect(result).toEqual([
      { type: "same", text: "The" },
      { type: "del", text: "dark" },
      { type: "add", text: "iron" },
      { type: "same", text: "gate opened" },
      { type: "del", text: "slowly" },
      { type: "add", text: "fast" },
    ]);
  });
});
