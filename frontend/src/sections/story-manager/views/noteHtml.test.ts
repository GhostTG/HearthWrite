import { describe, expect, it } from "vitest";
import { isNoteHtml, noteHtml } from "./noteHtml";

describe("noteHtml", () => {
  it("escapes literal angle-bracket tokens in plain-text notes", () => {
    expect(isNoteHtml("Meet <person> at dawn")).toBe(false);
    expect(noteHtml("Meet <person> at dawn")).toBe("<p>Meet &lt;person&gt; at dawn</p>");
    expect(noteHtml("<person>Mara</person>")).toBe("<p>&lt;person&gt;Mara&lt;/person&gt;</p>");
    expect(noteHtml("Use <p> for paragraphs & <hero>\r\nNext line")).toBe(
      "<p>Use &lt;p&gt; for paragraphs &amp; &lt;hero&gt;<br>Next line</p>",
    );
    expect(noteHtml("<p> is unclosed")).toBe("<p>&lt;p&gt; is unclosed</p>");
    expect(noteHtml("<p>one</p> trailing text")).toBe("<p>&lt;p&gt;one&lt;/p&gt; trailing text</p>");
    expect(noteHtml("")).toBe("<p></p>");
  });

  it("preserves structured block HTML emitted by TipTap", () => {
    const samples = [
      "<p><strong>A sealed gate</strong></p>",
      "<p>Meet &lt;person&gt; at dawn</p>",
      "<h2>Beat</h2><p>Details</p>",
      "<ul><li><p>First</p></li></ul>",
      "<blockquote><p>Quote</p></blockquote>",
      "<pre><code>a &lt; b</code></pre>",
      "<hr>",
      "<p>Before</p><hr>",
    ];
    for (const html of samples) {
      expect(isNoteHtml(html)).toBe(true);
      expect(noteHtml(html)).toBe(html);
    }
  });
});
