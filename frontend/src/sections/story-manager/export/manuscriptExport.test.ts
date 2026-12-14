import { describe, expect, it } from "vitest";
import { compileManuscript, htmlToMarkdown, safeFilename } from "./manuscriptExport";

describe("manuscriptExport", () => {
  it("converts chapter HTML to clean Markdown", () => {
    expect(htmlToMarkdown("<p>Mara saw <strong>the gate</strong>.</p><hr /><p><em>Silence.</em></p>")).toBe(
      "Mara saw **the gate**.\n\n***\n\n*Silence.*",
    );
  });

  it("compiles Markdown and safe filenames", () => {
    const md = compileManuscript(
      {
        title: "The Northern Gate",
        author: "Tre",
        synopsis: "A sealed gate opens.",
        chapters: [{ id: 1, title: "Chapter 1", status: "draft", html: "<p>Ash fell.</p>", word_count: 2 }],
      },
      "md",
    );
    expect(md).toContain("# The Northern Gate");
    expect(md).toContain("## Chapter 1");
    expect(md).toContain("Ash fell.");
    expect(safeFilename("The Northern Gate!", "md")).toBe("the-northern-gate.md");
  });
});
