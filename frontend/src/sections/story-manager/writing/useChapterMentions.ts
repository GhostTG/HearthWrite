import { useEffect, useRef, useState, type MutableRefObject } from "react";
import type { Editor } from "@tiptap/react";
import { mentionChoices, mentionRange, mentionable, type MentionChoice } from "../mention";
import type { QuickCreateKind } from "../mention-ui";
import type { EntityRow } from "../types";

type UseChapterMentionsParams = {
  editor: Editor | null;
  entities: EntityRow[];
  quietRef: MutableRefObject<boolean>;
  onEditorKeyRef: MutableRefObject<(event: KeyboardEvent) => boolean>;
  onOpenEntry: (kind: string, id: number) => void;
  onCreateEntry: (name: string, type: QuickCreateKind) => Promise<EntityRow | undefined>;
  onCreatedEntity?: (entity: EntityRow) => Promise<void> | void;
};

export function useChapterMentions({
  editor,
  entities,
  quietRef,
  onEditorKeyRef,
  onOpenEntry,
  onCreateEntry,
  onCreatedEntity,
}: UseChapterMentionsParams) {
  const [mentionIndex, setMentionIndex] = useState(0);
  const [dismissedAt, setDismissedAt] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);
  const [card, setCard] = useState<{ entity: EntityRow; rect: DOMRect } | null>(null);
  const cardTimer = useRef(0);

  useEffect(() => {
    if (!editor || editor.isDestroyed) return;
    const tr = editor.state.tr;
    let changed = false;
    editor.state.doc.descendants((node, pos) => {
      if (node.type.name !== "mention") return;
      const live = entities.find((row) => row.id === Number(node.attrs.id));
      if (!live?.name || live.name === node.attrs.label) return;
      tr.setNodeMarkup(pos, undefined, { ...node.attrs, label: live.name, kind: live.entity_type });
      changed = true;
    });
    if (!changed) return;
    quietRef.current = true;
    editor.view.dispatch(tr.setMeta("addToHistory", false));
    quietRef.current = false;
  }, [editor, entities, quietRef]);

  useEffect(() => () => window.clearTimeout(cardTimer.current), []);

  useEffect(() => {
    if (!editor || editor.isDestroyed) return;
    const extension = editor.extensionManager.extensions.find((item) => item.name === "mention");
    if (!extension) return;
    extension.options.entities = () => entities;
    extension.options.onOpen = (kind: string, id: number) => onOpenEntry(kind, id);
    extension.options.onPreview = (entity: EntityRow | null, rect: DOMRect | null) => {
      window.clearTimeout(cardTimer.current);
      if (entity && rect) {
        setCard({ entity, rect });
        return;
      }
      cardTimer.current = window.setTimeout(() => setCard(null), 140);
    };
  }, [editor, entities, onOpenEntry]);

  const range = mentionRange(editor);
  const query = range?.query.trim() ?? "";
  const choices = range ? mentionChoices(entities, range.query).filter((item) => !item.create) : [];
  const exactMatch = query.length > 0 && entities.filter(mentionable).some(
    (row) => (row.name || "").trim().toLowerCase() === query.toLowerCase(),
  );
  const canCreate = query.length >= 2 && !exactMatch;
  const menuOpen = !!range && dismissedAt !== range.from && (choices.length > 0 || canCreate);
  const activeIndex = choices.length ? Math.min(Math.max(mentionIndex, 0), choices.length - 1) : 0;

  function mentionBox() {
    if (!editor || editor.isDestroyed || !range) return null;
    const coords = editor.view.coordsAtPos(range.to);
    return {
      top: coords.bottom + 8,
      left: Math.max(8, Math.min(coords.left, window.innerWidth - 280)),
    };
  }

  function insertMention(entity: EntityRow, atRange = range) {
    if (!editor || editor.isDestroyed || !atRange) return;
    editor.chain().focus().insertContentAt({ from: atRange.from, to: atRange.to }, [
      { type: "mention", attrs: { id: String(entity.id), label: entity.name, kind: entity.entity_type } },
      { type: "text", text: " " },
    ]).run();
    setMentionIndex(0);
  }

  async function pickMention(item: MentionChoice) {
    if (item.create) {
      await quickCreate(item.create);
      return;
    }
    const entity = entities.find((row) => row.id === item.entityId);
    if (entity) insertMention(entity);
  }

  async function quickCreate(kind: QuickCreateKind) {
    if (creating || !range || !query) return;
    const activeRange = { ...range };
    setCreating(true);
    try {
      const saved = await onCreateEntry(query, kind);
      if (saved) {
        insertMention(saved, activeRange);
        await onCreatedEntity?.(saved);
      }
    } finally {
      setCreating(false);
    }
  }

  useEffect(() => {
    onEditorKeyRef.current = (event) => {
      if (!menuOpen) return false;
      if (event.key === "ArrowDown" && choices.length > 0) {
        event.preventDefault();
        setMentionIndex((index) => (index + 1) % choices.length);
        return true;
      }
      if (event.key === "ArrowUp" && choices.length > 0) {
        event.preventDefault();
        setMentionIndex((index) => (index - 1 + choices.length) % choices.length);
        return true;
      }
      if ((event.key === "Enter" || event.key === "Tab") && choices.length > 0) {
        event.preventDefault();
        const item = choices[activeIndex] || choices[0];
        if (item) void pickMention(item);
        return true;
      }
      if (event.key === "Escape") {
        event.preventDefault();
        setDismissedAt(range?.from ?? null);
        return true;
      }
      return false;
    };
  });

  const menuAt = menuOpen ? mentionBox() : null;

  return {
    choices,
    query,
    canCreate,
    creating,
    menuOpen,
    activeIndex,
    menuAt,
    setMentionIndex,
    pickMention,
    quickCreate,
    card,
    setCard,
    cardTimer,
  };
}
