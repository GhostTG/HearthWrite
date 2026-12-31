import { describe, expect, it } from "vitest";
import { getSchema } from "@tiptap/core";
import StarterKit from "@tiptap/starter-kit";
import { DocCallout, DocSpoiler, DocSpoilerSummary } from "./docRichExtensions";

describe("docRichExtensions LitRPG blocks", () => {
  const schema = getSchema([StarterKit, DocCallout, DocSpoilerSummary, DocSpoiler]);

  it("registers DocCallout with valid tone attributes and renders <aside class='hw-chapter-callout'>", () => {
    const nodeType = schema.nodes.docCallout;
    expect(nodeType).toBeDefined();
    const node = nodeType.create({ tone: "lore" }, schema.nodes.paragraph.create(null, schema.text("Ancient text")));
    const domSpec = nodeType.spec.toDOM?.(node) as unknown[];
    expect(domSpec[0]).toBe("aside");
    expect(domSpec[1]).toMatchObject({
      class: "hw-chapter-callout",
      "data-hw-callout": "lore",
    });

    // Invalid tone normalizes to system
    const fallbackNode = nodeType.create({ tone: "invalid" }, schema.nodes.paragraph.create());
    const fallbackSpec = nodeType.spec.toDOM?.(fallbackNode) as unknown[];
    expect(fallbackSpec[1]).toMatchObject({ "data-hw-callout": "system" });
  });

  it("registers DocSpoiler and DocSpoilerSummary closed by default for readers", () => {
    const spoilerType = schema.nodes.docSpoiler;
    const summaryType = schema.nodes.docSpoilerSummary;
    expect(spoilerType).toBeDefined();
    expect(summaryType).toBeDefined();

    const summary = summaryType.create(null, schema.text("Plot twist"));
    const body = schema.nodes.paragraph.create(null, schema.text("She knew all along."));
    const spoiler = spoilerType.create(null, [summary, body]);

    const spoilerDom = spoilerType.spec.toDOM?.(spoiler) as unknown[];
    expect(spoilerDom[0]).toBe("details");
    expect(spoilerDom[1]).toMatchObject({ class: "hw-chapter-spoiler" });
    expect((spoilerDom[1] as Record<string, unknown>).open).toBeUndefined();

    const summaryDom = summaryType.spec.toDOM?.(summary) as unknown[];
    expect(summaryDom[0]).toBe("summary");
  });
});
