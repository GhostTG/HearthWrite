import { mergeAttributes, Node } from "@tiptap/core";
import { ReactNodeViewRenderer, type Editor } from "@tiptap/react";
import { kindLabel } from "./format";
import { MentionChip } from "./mention-ui";
import type { EntityRow } from "./types";

const MENTIONABLE = new Set(["character", "location", "plot_thread", "world_entry"]);

export function mentionable(row: EntityRow) {
  return MENTIONABLE.has(row.entity_type) && row.attrs?.kind !== "axis_scale";
}

export type MentionChoice = {
  id: string;
  label: string;
  kind: string;
  entityId?: number;
  create?: "character" | "location";
};

export type MentionOptions = {
  entities: () => EntityRow[];
  onOpen: (kind: string, id: number) => void;
  onPreview: (entity: EntityRow | null, rect: DOMRect | null) => void;
};

export const CodexMention = Node.create<MentionOptions>({
  name: "mention",
  inline: true,
  group: "inline",
  atom: true,
  selectable: true,

  addOptions() {
    return {
      entities: () => [],
      onOpen: () => undefined,
      onPreview: () => undefined,
    };
  },

  addAttributes() {
    return {
      id: {
        default: null,
        parseHTML: (element) => element.getAttribute("data-hw-mention"),
        renderHTML: (attributes) => (attributes.id ? { "data-hw-mention": attributes.id } : {}),
      },
      label: {
        default: "",
        parseHTML: (element) => (element.textContent || "").replace(/^@/, "").trim(),
      },
      kind: {
        default: "",
        parseHTML: (element) => element.getAttribute("data-hw-kind") || "",
        renderHTML: (attributes) => (attributes.kind ? { "data-hw-kind": attributes.kind } : {}),
      },
    };
  },

  parseHTML() {
    return [{ tag: "span[data-hw-mention]" }];
  },

  renderHTML({ node, HTMLAttributes }) {
    return ["span", mergeAttributes(HTMLAttributes, { class: "mention" }), node.attrs.label || ""];
  },

  addNodeView() {
    return ReactNodeViewRenderer(MentionChip);
  },
});

export function mentionRange(editor: Editor | null) {
  if (!editor || editor.isDestroyed || !editor.state.selection.empty) return null;
  const { from } = editor.state.selection;
  const $from = editor.state.doc.resolve(from);
  if (!$from.parent.isTextblock) return null;
  const text = $from.parent.textBetween(0, $from.parentOffset, "\n", "\0");
  const match = /(?:^|[\s\u00a0])@([^\s@]{0,60})$/.exec(text);
  if (!match) return null;
  const query = match[1];
  return { from: from - query.length - 1, to: from, query };
}

export function mentionChoices(entities: EntityRow[], query: string): MentionChoice[] {
  const q = query.trim().toLowerCase();
  const rows = entities.filter(mentionable);
  const matched = rows
    .filter((row) => !q || (row.name || "").toLowerCase().includes(q))
    .slice(0, 8);
  const items: MentionChoice[] = matched.map((row) => ({
    id: `e-${row.id}`,
    label: row.name || "Untitled",
    kind: row.entity_type === "location" ? "Place" : kindLabel(row.entity_type),
    entityId: row.id,
  }));
  if (!q) return items;
  const exact = rows.some((row) => (row.name || "").trim().toLowerCase() === q);
  if (!exact) {
    items.push({ id: "create-character", label: query.trim(), kind: "New character", create: "character" });
    items.push({ id: "create-location", label: query.trim(), kind: "New place", create: "location" });
  }
  return items;
}
