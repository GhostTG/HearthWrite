import { Extension, Mark, mergeAttributes } from "@tiptap/core";

export type TextAlignValue = "left" | "center" | "right" | "justify";
export type HighlightTone = "amber" | "ember" | "sage" | "slate";

declare module "@tiptap/core" {
  interface Commands<ReturnType> {
    docTextAlign: {
      setDocTextAlign: (align: TextAlignValue) => ReturnType;
      unsetDocTextAlign: () => ReturnType;
    };
    docIndent: {
      indentBlock: () => ReturnType;
      outdentBlock: () => ReturnType;
    };
    docSubscript: {
      toggleDocSubscript: () => ReturnType;
    };
    docSuperscript: {
      toggleDocSuperscript: () => ReturnType;
    };
    docHighlight: {
      setDocHighlight: (tone: HighlightTone) => ReturnType;
      unsetDocHighlight: () => ReturnType;
    };
  }
}

export const DocTextAlign = Extension.create({
  name: "docTextAlign",
  addGlobalAttributes() {
    return [
      {
        types: ["paragraph", "heading"],
        attributes: {
          textAlign: {
            default: null,
            parseHTML: (element) => {
              const raw = element.style.textAlign || element.getAttribute("data-align") || "";
              return ["left", "center", "right", "justify"].includes(raw) ? raw : null;
            },
            renderHTML: (attributes) => {
              if (!attributes.textAlign || attributes.textAlign === "left") return {};
              return {
                style: `text-align: ${attributes.textAlign}`,
                "data-align": attributes.textAlign,
              };
            },
          },
        },
      },
    ];
  },
  addCommands() {
    return {
      setDocTextAlign:
        (align: TextAlignValue) =>
        ({ commands }) => {
          const val = align === "left" ? null : align;
          return ["paragraph", "heading"].some((type) => commands.updateAttributes(type, { textAlign: val }));
        },
      unsetDocTextAlign:
        () =>
        ({ commands }) =>
          ["paragraph", "heading"].some((type) => commands.resetAttributes(type, "textAlign")),
    };
  },
});

export const DocIndent = Extension.create({
  name: "docIndent",
  addGlobalAttributes() {
    return [
      {
        types: ["paragraph", "heading"],
        attributes: {
          indent: {
            default: 0,
            parseHTML: (element) => {
              const n = Number(element.getAttribute("data-indent") || 0);
              return Number.isFinite(n) ? Math.max(0, Math.min(4, Math.round(n))) : 0;
            },
            renderHTML: (attributes) => {
              const n = Number(attributes.indent || 0);
              if (!n) return {};
              return { "data-indent": String(Math.max(1, Math.min(4, n))) };
            },
          },
        },
      },
    ];
  },
  addCommands() {
    return {
      indentBlock:
        () =>
        ({ state, tr, dispatch }) => {
          const { from, to } = state.selection;
          let changed = false;
          state.doc.nodesBetween(from, to, (node, pos) => {
            if (node.type.name === "paragraph" || node.type.name === "heading") {
              const cur = Number(node.attrs.indent || 0);
              if (cur < 4) {
                tr.setNodeMarkup(pos, undefined, { ...node.attrs, indent: cur + 1 });
                changed = true;
              }
            }
          });
          if (changed && dispatch) dispatch(tr);
          return changed;
        },
      outdentBlock:
        () =>
        ({ state, tr, dispatch }) => {
          const { from, to } = state.selection;
          let changed = false;
          state.doc.nodesBetween(from, to, (node, pos) => {
            if (node.type.name === "paragraph" || node.type.name === "heading") {
              const cur = Number(node.attrs.indent || 0);
              if (cur > 0) {
                tr.setNodeMarkup(pos, undefined, { ...node.attrs, indent: cur - 1 });
                changed = true;
              }
            }
          });
          if (changed && dispatch) dispatch(tr);
          return changed;
        },
    };
  },
});

export const DocSubscript = Mark.create({
  name: "subscript",
  excludes: "superscript",
  parseHTML() {
    return [{ tag: "sub" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["sub", mergeAttributes(HTMLAttributes), 0];
  },
  addCommands() {
    return {
      toggleDocSubscript:
        () =>
        ({ commands }) =>
          commands.toggleMark(this.name),
    };
  },
});

export const DocSuperscript = Mark.create({
  name: "superscript",
  excludes: "subscript",
  parseHTML() {
    return [{ tag: "sup" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["sup", mergeAttributes(HTMLAttributes), 0];
  },
  addCommands() {
    return {
      toggleDocSuperscript:
        () =>
        ({ commands }) =>
          commands.toggleMark(this.name),
    };
  },
});

export const DocHighlight = Mark.create({
  name: "highlight",
  addAttributes() {
    return {
      tone: {
        default: "amber",
        parseHTML: (el) => el.getAttribute("data-hw-hl") || "amber",
        renderHTML: (attrs) => ({ "data-hw-hl": attrs.tone || "amber" }),
      },
    };
  },
  parseHTML() {
    return [{ tag: "mark" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["mark", mergeAttributes(HTMLAttributes), 0];
  },
  addCommands() {
    return {
      setDocHighlight:
        (tone: HighlightTone) =>
        ({ commands }) =>
          commands.setMark(this.name, { tone }),
      unsetDocHighlight:
        () =>
        ({ commands }) =>
          commands.unsetMark(this.name),
    };
  },
});
