import { Mark, Node, mergeAttributes } from "@tiptap/core";

export type InlineFontKey = "lora" | "display" | "sans" | "mono";
export type TextColorKey = "ember" | "gold" | "sage" | "slate" | "crimson" | "violet" | "muted";
export type CalloutTone = "system" | "lore" | "letter" | "notice";

export type ChartItem = { label: string; value: number };

declare module "@tiptap/core" {
  interface Commands<ReturnType> {
    docFontFamily: {
      setDocFont: (font: InlineFontKey) => ReturnType;
      unsetDocFont: () => ReturnType;
    };
    docTextColor: {
      setDocColor: (color: TextColorKey) => ReturnType;
      unsetDocColor: () => ReturnType;
    };
    docImage: {
      insertDocImage: (attrs: { src: string; alt?: string; caption?: string }) => ReturnType;
    };
    docTable: {
      insertDocTable: (opts?: { rows?: number; cols?: number }) => ReturnType;
      addDocTableRow: () => ReturnType;
      deleteDocTable: () => ReturnType;
    };
    docChart: {
      insertDocChart: (attrs: { title: string; items: ChartItem[] }) => ReturnType;
    };
    docCallout: {
      insertDocCallout: (tone?: CalloutTone) => ReturnType;
      setDocCalloutTone: (tone: CalloutTone) => ReturnType;
      unsetDocCallout: () => ReturnType;
    };
    docSpoiler: {
      insertDocSpoiler: (summary?: string) => ReturnType;
      unsetDocSpoiler: () => ReturnType;
    };
  }
}

/* ============================================================================
   1. INLINE FONT FAMILY MARK
============================================================================ */
export const DocFontFamily = Mark.create({
  name: "docFontFamily",
  addAttributes() {
    return {
      font: {
        default: null,
        parseHTML: (el) => el.getAttribute("data-hw-font") || null,
        renderHTML: (attrs) => (attrs.font ? { "data-hw-font": String(attrs.font) } : {}),
      },
    };
  },
  parseHTML() {
    return [{ tag: "span[data-hw-font]" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["span", mergeAttributes(HTMLAttributes), 0];
  },
  addCommands() {
    return {
      setDocFont:
        (font: InlineFontKey) =>
        ({ commands }) =>
          commands.setMark(this.name, { font }),
      unsetDocFont:
        () =>
        ({ commands }) =>
          commands.unsetMark(this.name),
    };
  },
});

/* ============================================================================
   2. INLINE TEXT COLOR MARK (CLAY TOKEN PALETTE)
============================================================================ */
export const DocTextColor = Mark.create({
  name: "docTextColor",
  addAttributes() {
    return {
      color: {
        default: null,
        parseHTML: (el) => el.getAttribute("data-hw-color") || null,
        renderHTML: (attrs) => (attrs.color ? { "data-hw-color": String(attrs.color) } : {}),
      },
    };
  },
  parseHTML() {
    return [{ tag: "span[data-hw-color]" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["span", mergeAttributes(HTMLAttributes), 0];
  },
  addCommands() {
    return {
      setDocColor:
        (color: TextColorKey) =>
        ({ commands }) =>
          commands.setMark(this.name, { color }),
      unsetDocColor:
        () =>
        ({ commands }) =>
          commands.unsetMark(this.name),
    };
  },
});

/* ============================================================================
   3. INLINE IMAGE FIGURE NODE
============================================================================ */
export const DocImage = Node.create({
  name: "docImage",
  group: "block",
  atom: true,
  draggable: true,
  addAttributes() {
    return {
      src: { default: "" },
      alt: { default: "" },
      caption: { default: "" },
    };
  },
  parseHTML() {
    return [
      {
        tag: "figure.hw-chapter-figure",
        getAttrs: (el) => {
          const dom = el as HTMLElement;
          const img = dom.querySelector("img");
          const cap = dom.querySelector("figcaption");
          return {
            src: img?.getAttribute("src") || "",
            alt: img?.getAttribute("alt") || "",
            caption: cap?.textContent || "",
          };
        },
      },
      {
        tag: "img[src]",
        getAttrs: (el) => {
          const img = el as HTMLImageElement;
          return { src: img.getAttribute("src") || "", alt: img.getAttribute("alt") || "", caption: "" };
        },
      },
    ];
  },
  renderHTML({ HTMLAttributes }) {
    const src = String(HTMLAttributes.src || "");
    const alt = String(HTMLAttributes.alt || "");
    const caption = String(HTMLAttributes.caption || "");
    const children: unknown[] = [["img", { src, alt, loading: "lazy" }]];
    if (caption) children.push(["figcaption", {}, caption]);
    return ["figure", { class: "hw-chapter-figure" }, ...children] as never;
  },
  addCommands() {
    return {
      insertDocImage:
        (attrs) =>
        ({ commands }) =>
          commands.insertContent({ type: this.name, attrs }),
    };
  },
});

/* ============================================================================
   4. EDITABLE TABLE NODES (table / tr / th / td)
============================================================================ */
export const DocTableCell = Node.create({
  name: "docTableCell",
  content: "inline*",
  isolating: true,
  parseHTML() {
    return [{ tag: "td" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["td", mergeAttributes(HTMLAttributes), 0];
  },
});

export const DocTableHeader = Node.create({
  name: "docTableHeader",
  content: "inline*",
  isolating: true,
  parseHTML() {
    return [{ tag: "th" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["th", mergeAttributes(HTMLAttributes), 0];
  },
});

export const DocTableRow = Node.create({
  name: "docTableRow",
  content: "(docTableCell | docTableHeader)+",
  parseHTML() {
    return [{ tag: "tr" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["tr", mergeAttributes(HTMLAttributes), 0];
  },
});

export const DocTable = Node.create({
  name: "docTable",
  group: "block",
  content: "docTableRow+",
  isolating: true,
  parseHTML() {
    return [{ tag: "table" }];
  },
  renderHTML({ HTMLAttributes }) {
    return ["table", mergeAttributes(HTMLAttributes, { class: "hw-chapter-table" }), ["tbody", 0]];
  },
  addCommands() {
    return {
      insertDocTable:
        ({ rows = 3, cols = 3 } = {}) =>
        ({ commands }) => {
          const rCount = Math.max(2, Math.min(12, rows));
          const cCount = Math.max(2, Math.min(8, cols));
          const tableRows = [];
          for (let r = 0; r < rCount; r++) {
            const cells = [];
            for (let c = 0; c < cCount; c++) {
              cells.push({
                type: r === 0 ? "docTableHeader" : "docTableCell",
                content: [{ type: "text", text: r === 0 ? `Header ${c + 1}` : "—" }],
              });
            }
            tableRows.push({ type: "docTableRow", content: cells });
          }
          return commands.insertContent({ type: this.name, content: tableRows });
        },
      addDocTableRow:
        () =>
        ({ state, tr, dispatch }) => {
          const { $from } = state.selection;
          for (let depth = $from.depth; depth > 0; depth--) {
            const node = $from.node(depth);
            if (node.type.name === "docTable") {
              const firstRow = node.firstChild;
              const cols = firstRow ? firstRow.childCount : 3;
              const cells = Array.from({ length: cols }, () =>
                state.schema.nodes.docTableCell.create(null, state.schema.text("—")),
              );
              const newRow = state.schema.nodes.docTableRow.create(null, cells);
              const insertPos = $from.end(depth);
              if (dispatch) dispatch(tr.insert(insertPos, newRow));
              return true;
            }
          }
          return false;
        },
      deleteDocTable:
        () =>
        ({ state, tr, dispatch }) => {
          const { $from } = state.selection;
          for (let depth = $from.depth; depth > 0; depth--) {
            if ($from.node(depth).type.name === "docTable") {
              if (dispatch) dispatch(tr.delete($from.before(depth), $from.after(depth)));
              return true;
            }
          }
          return false;
        },
    };
  },
});

/* ============================================================================
   5. INLINE EDITORIAL BAR CHART NODE (RENDERS IN EDITOR + READER)
============================================================================ */
export function parseChartItems(raw: string): ChartItem[] {
  return raw
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => {
      const sep = line.includes(":") ? ":" : line.includes(",") ? "," : "=";
      const parts = line.split(sep);
      const label = (parts[0] || "").trim().slice(0, 40);
      const val = Number((parts[1] || "").trim().replace(/[^0-9.-]/g, ""));
      return { label, value: Number.isFinite(val) ? Math.max(0, val) : 0 };
    })
    .filter((item) => item.label.length > 0)
    .slice(0, 12);
}

export const DocChart = Node.create({
  name: "docChart",
  group: "block",
  atom: true,
  draggable: true,
  addAttributes() {
    return {
      title: { default: "Chart" },
      itemsJson: { default: "[]" },
    };
  },
  parseHTML() {
    return [
      {
        tag: "figure.hw-chapter-chart",
        getAttrs: (el) => {
          const dom = el as HTMLElement;
          return {
            title: dom.getAttribute("data-chart-title") || "Chart",
            itemsJson: dom.getAttribute("data-chart-items") || "[]",
          };
        },
      },
    ];
  },
  renderHTML({ HTMLAttributes }) {
    const title = String(HTMLAttributes.title || "Chart");
    const rawJson = String(HTMLAttributes.itemsJson || "[]");
    let items: ChartItem[] = [];
    try {
      const parsed = JSON.parse(rawJson);
      if (Array.isArray(parsed)) items = parsed;
    } catch {
      items = [];
    }
    const maxVal = Math.max(1, ...items.map((it) => Number(it.value || 0)));
    const rows = items.map((it) => {
      const pct = Math.max(2, Math.min(100, Math.round((Number(it.value || 0) / maxVal) * 100)));
      return [
        "div",
        { class: "hw-chart-row" },
        ["span", { class: "hw-chart-label" }, String(it.label || "")],
        ["span", { class: "hw-chart-track" }, ["span", { class: "hw-chart-fill", style: `width:${pct}%` }]],
        ["strong", { class: "hw-chart-val" }, String(it.value ?? 0)],
      ];
    });
    return [
      "figure",
      {
        class: "hw-chapter-chart",
        "data-chart-title": title,
        "data-chart-items": rawJson,
      },
      ["figcaption", { class: "hw-chart-title" }, title],
      ["div", { class: "hw-chart-bars" }, ...rows],
    ] as never;
  },
  addCommands() {
    return {
      insertDocChart:
        ({ title, items }) =>
        ({ commands }) =>
          commands.insertContent({
            type: this.name,
            attrs: {
              title: title.trim() || "Chart",
              itemsJson: JSON.stringify(items.slice(0, 12)),
            },
          }),
    };
  },
});

/* ============================================================================
   6. LITRPG / WEB-SERIAL CALLOUT BLOCK (<aside data-hw-callout="...">)
============================================================================ */
const VALID_CALLOUT_TONES: ReadonlySet<string> = new Set(["system", "lore", "letter", "notice"]);

function normalizeCalloutTone(raw: string | null | undefined): CalloutTone {
  const key = (raw || "").trim().toLowerCase();
  return (VALID_CALLOUT_TONES.has(key) ? key : "system") as CalloutTone;
}

export const DocCallout = Node.create({
  name: "docCallout",
  group: "block",
  content: "block+",
  defining: true,
  addAttributes() {
    return {
      tone: {
        default: "system",
        parseHTML: (el) => normalizeCalloutTone(el.getAttribute("data-hw-callout")),
        renderHTML: (attrs) => ({ "data-hw-callout": normalizeCalloutTone(String(attrs.tone || "system")) }),
      },
    };
  },
  parseHTML() {
    return [
      { tag: "aside.hw-chapter-callout" },
      { tag: "aside[data-hw-callout]" },
    ];
  },
  renderHTML({ HTMLAttributes }) {
    return ["aside", mergeAttributes(HTMLAttributes, { class: "hw-chapter-callout" }), 0];
  },
  addCommands() {
    return {
      insertDocCallout:
        (tone: CalloutTone = "system") =>
        ({ state, commands }) => {
          const clean = normalizeCalloutTone(tone);
          if (!state.selection.empty && commands.wrapIn(this.name, { tone: clean })) {
            return true;
          }
          return commands.insertContent({
            type: this.name,
            attrs: { tone: clean },
            content: [{ type: "paragraph" }],
          });
        },
      setDocCalloutTone:
        (tone: CalloutTone) =>
        ({ commands }) =>
          commands.updateAttributes(this.name, { tone: normalizeCalloutTone(tone) }),
      unsetDocCallout:
        () =>
        ({ commands }) =>
          commands.lift(this.name),
    };
  },
});

/* ============================================================================
   7. SPOILER DISCLOSURE BLOCK (<details class="hw-chapter-spoiler">)
============================================================================ */
export const DocSpoilerSummary = Node.create({
  name: "docSpoilerSummary",
  content: "inline*",
  defining: true,
  isolating: true,
  parseHTML() {
    return [
      { tag: "details.hw-chapter-spoiler > summary" },
      { tag: "summary" },
    ];
  },
  renderHTML({ HTMLAttributes }) {
    return ["summary", mergeAttributes(HTMLAttributes), 0];
  },
});

export const DocSpoiler = Node.create({
  name: "docSpoiler",
  group: "block",
  content: "docSpoilerSummary block+",
  defining: true,
  parseHTML() {
    return [
      { tag: "details.hw-chapter-spoiler" },
      { tag: "details" },
    ];
  },
  renderHTML({ HTMLAttributes }) {
    return ["details", mergeAttributes(HTMLAttributes, { class: "hw-chapter-spoiler" }), 0];
  },
  addNodeView() {
    return () => {
      const dom = document.createElement("details");
      dom.className = "hw-chapter-spoiler";
      dom.open = true;
      return { dom, contentDOM: dom };
    };
  },
  addCommands() {
    return {
      insertDocSpoiler:
        (summary = "Spoiler") =>
        ({ commands }) =>
          commands.insertContent({
            type: this.name,
            content: [
              {
                type: "docSpoilerSummary",
                content: [{ type: "text", text: summary.trim() || "Spoiler" }],
              },
              { type: "paragraph" },
            ],
          }),
      unsetDocSpoiler:
        () =>
        ({ state, tr, dispatch }) => {
          const { $from } = state.selection;
          for (let depth = $from.depth; depth > 0; depth--) {
            const node = $from.node(depth);
            if (node.type.name === this.name) {
              const kept = [];
              for (let i = 0; i < node.childCount; i++) {
                const child = node.child(i);
                if (child.type.name !== "docSpoilerSummary") {
                  kept.push(child);
                }
              }
              if (dispatch) {
                tr.replaceWith($from.before(depth), $from.after(depth), kept);
              }
              return true;
            }
          }
          return false;
        },
    };
  },
});
