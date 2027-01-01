import { describe, expect, it } from "vitest";
import { compileManuscript, htmlToMarkdown, htmlToPlain, safeFilename } from "./manuscriptExport";

describe("manuscriptExport", () => {
  it("converts chapter HTML to clean Markdown", () => {
    expect(htmlToMarkdown("<p>Mara saw <strong>the gate</strong>.</p><hr /><p><em>Silence.</em></p>")).toBe(
      "Mara saw **the gate**.\n\n***\n\n*Silence.*",
    );
  });

  it("renders LitRPG callout and spoiler blocks in Markdown, Plain Text, and Print HTML", () => {
    const sample =
      '<aside class="hw-chapter-callout" data-hw-callout="system"><p>Level Up: <strong>Arcanist 4</strong></p></aside>' +
      '<details class="hw-chapter-spoiler"><summary>Hidden truth</summary><p>The key was hollow.</p></details>';
    const md = htmlToMarkdown(sample);
    expect(md).toContain("> **[SYSTEM]**");
    expect(md).toContain("> Level Up: **Arcanist 4**");
    expect(md).toContain("> **Spoiler — Hidden truth**");
    expect(md).toContain("> The key was hollow.");

    const txt = htmlToPlain(sample);
    expect(txt).toContain("[SYSTEM]");
    expect(txt).toContain("[/SYSTEM]");
    expect(txt).toContain("[SPOILER: Hidden truth]");
    expect(txt).toContain("[/SPOILER]");

    const html = compileManuscript(
      {
        title: "The Northern Gate",
        author: "Tre",
        synopsis: "",
        chapters: [{ id: 1, title: "Ch 1", status: "publish", html: sample, word_count: 8 }],
      },
      "html",
    );
    expect(html).toContain('data-hw-callout="system"');
    expect(html).toContain('class="hw-chapter-spoiler"');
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
