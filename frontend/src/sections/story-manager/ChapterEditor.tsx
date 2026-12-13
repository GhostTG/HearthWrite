import { useEffect, useRef, useState } from "react";
import { EditorContent, useEditor, type Editor } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import Underline from "@tiptap/extension-underline";
import Link from "@tiptap/extension-link";
import HorizontalRule from "@tiptap/extension-horizontal-rule";
import { mergeAttributes } from "@tiptap/core";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "./api";
import { FormatBar } from "./FormatBar";
import { CodexMention, mentionChoices, mentionRange, type MentionChoice } from "./mention";
import { MentionCard, MentionMenu } from "./mention-ui";
import { countWords } from "./format";
import type { ChapterRow, EntityRow, SaveState, StoryLink } from "./types";

type ChapterEditorProps = {
  boot: StoryManagerBoot;
  chapter: ChapterRow;
  content: string;
  entities: EntityRow[];
  saveLabel: string;
  onFocusMode?: () => void;
  onSaved: (chapterId: number, modifiedGmt: string, wordCount: number, title: string, html: string) => void;
  onLinks?: (links: StoryLink[]) => void;
  onState: (state: SaveState) => void;
  onCapture: (name: string, type: "character" | "location") => void;
  onOpenEntry: (kind: string, id: number) => void;
  onOpenDossier: (kind: string, id: number) => void;
  onCreateEntry: (name: string, type: "character" | "location") => Promise<EntityRow | undefined>;
  onPreview: (html: string, title: string) => void;
  /** Live count of the text in the editor, same rules as the chapter list. */
  onWords?: (count: number) => void;
  /** One quiet line under the save chip; never a modal. */
  onError?: (message: string) => void;
};

function draftKey(id: number) {
  return `hw-sm-chapter-${id}`;
}

/** True when HTML is blank or only empty paragraphs / breaks TipTap emits. */
export function isEffectivelyEmptyHtml(html: string) {
  const trimmed = (html || "").trim();
  if (!trimmed) return true;
  const text = trimmed
    .replace(/<br\s*\/?>/gi, "")
    .replace(/&nbsp;/gi, " ")
    .replace(/<[^>]+>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  return text === "";
}

export function ChapterEditor({
  boot,
  chapter,
  content,
  entities,
  saveLabel,
  onFocusMode,
  onSaved,
  onLinks,
  onState,
  onCapture,
  onOpenEntry,
  onOpenDossier,
  onCreateEntry,
  onPreview,
  onWords,
  onError,
}: ChapterEditorProps) {
  const modified = useRef(chapter.modified_gmt || "");
  const timer = useRef<number | null>(null);
  const saveGen = useRef(0);
  const inFlight = useRef<{
    chapterId: number;
    mode: "autosave" | "publish";
    html: string;
    title: string;
    promise: Promise<boolean>;
  } | null>(null);
  const [title, setTitle] = useState(chapter.title || "");
  const titleRef = useRef(title);
  const rootRef = useRef<HTMLDivElement | null>(null);
  const [selection, setSelection] = useState<{ text: string; top: number; left: number } | null>(null);
  const [linkOpen, setLinkOpen] = useState(false);
  const [href, setHref] = useState("https://");
  /** Load finished and editor shows server (or recovered) body. */
  const ready = useRef(false);
  /** User changed title or body since the last successful load or save. */
  const dirty = useRef(false);
  /** Non-empty body present when this chapter finished loading; blocks empty overwrites. */
  const loadedHadBody = useRef(false);
  const chapterIdRef = useRef(chapter.id);
  const syncRef = useRef<(ed: Editor) => void>(() => undefined);
  const saveRef = useRef<(mode: "autosave" | "publish") => void>(() => undefined);
  const [, setTick] = useState(0);
  const quiet = useRef(false);
  const [mentionIndex, setMentionIndex] = useState(0);
  const [dismissedAt, setDismissedAt] = useState<number | null>(null);
  const [card, setCard] = useState<{ entity: EntityRow; rect: DOMRect } | null>(null);
  const cardTimer = useRef(0);
  const onEditorKey = useRef<(event: KeyboardEvent) => boolean>(() => false);
  const reportedWords = useRef<number | null>(null);
  const onWordsRef = useRef(onWords);
  useEffect(() => {
    onWordsRef.current = onWords;
  }, [onWords]);

  const editor = useEditor({
    extensions: [
      StarterKit.configure({ heading: { levels: [2, 3] }, horizontalRule: false }),
      HorizontalRule.extend({
        renderHTML({ HTMLAttributes }) {
          return ["hr", mergeAttributes(this.options.HTMLAttributes, HTMLAttributes, { class: "hw-scene-break" })];
        },
      }),
      Underline,
      Link.configure({ openOnClick: false }),
      CodexMention,
    ],
    editorProps: {
      attributes: { class: "hw-sm-prose", "aria-label": "Chapter manuscript" },
      handleKeyDown: (_view, event) => onEditorKey.current(event),
    },
    content: content || "<p></p>",
    onSelectionUpdate: ({ editor: ed }) => {
      setTick((n) => n + 1);
      syncRef.current(ed);
    },
    onTransaction: () => setTick((n) => n + 1),
    onUpdate: ({ editor: ed }) => {
      if (!ready.current || quiet.current) return;
      const count = countWords(ed.getHTML());
      if (reportedWords.current !== count) {
        reportedWords.current = count;
        onWordsRef.current?.(count);
      }
      dirty.current = true;
      onState("unsaved");
      if (timer.current) window.clearTimeout(timer.current);
      timer.current = window.setTimeout(() => {
        saveRef.current("autosave");
      }, 1500);
    },
  });

  useEffect(() => {
    setTitle(chapter.title || "");
    modified.current = chapter.modified_gmt || "";
  }, [chapter.id]);

  // Hydrate once per chapter load (chapter id + content from parent). Do NOT re-setContent
  // when modified_gmt changes after our own save — that was reverting/wiping the editor.
  useEffect(() => {
    // Tiptap swaps in a fresh editor when the first one outlives its mount window
    // (a lazy reveal can commit late); hydrate the live one when it arrives.
    if (!editor || editor.isDestroyed) return;
    ready.current = false;
    dirty.current = false;
    if (timer.current) {
      window.clearTimeout(timer.current);
      timer.current = null;
    }
    const server = content && content.trim() !== "" ? content : "<p></p>";
    let html = server;
    const raw = window.localStorage.getItem(draftKey(chapter.id));
    if (raw) {
      try {
        const stored = JSON.parse(raw) as { html?: string; base?: string; title?: string };
        const storedHtml = stored.html || "";
        const emptyDraft = isEffectivelyEmptyHtml(storedHtml);
        const serverHasText = !isEffectivelyEmptyHtml(server);
        if (storedHtml && stored.base === (chapter.modified_gmt || "") && storedHtml !== server && !(emptyDraft && serverHasText)) {
          html = storedHtml;
          if (stored.title) setTitle(stored.title);
          dirty.current = true;
          onState("unsaved");
        }
      } catch {
        window.localStorage.removeItem(draftKey(chapter.id));
      }
    }
    loadedHadBody.current = !isEffectivelyEmptyHtml(server) || !isEffectivelyEmptyHtml(html);
    editor.commands.setContent(html, { emitUpdate: false });
    ready.current = true;
    const counted = countWords(html);
    if (reportedWords.current !== counted) {
      reportedWords.current = counted;
      onWordsRef.current?.(counted);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- only rehydrate on chapter/content identity
  }, [chapter.id, content, editor]);

  useEffect(() => {
    const onHide = () => {
      if (document.visibilityState !== "hidden") return;
      if (!dirty.current || !ready.current) return;
      if (timer.current) window.clearTimeout(timer.current);
      timer.current = null;
      saveRef.current("autosave");
    };
    window.addEventListener("visibilitychange", onHide);
    return () => {
      window.removeEventListener("visibilitychange", onHide);
      if (timer.current) {
        window.clearTimeout(timer.current);
        timer.current = null;
      }
      // Invalidate in-flight saves from this mount; never flush empty on unmount.
      saveGen.current += 1;
      inFlight.current = null;
      ready.current = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editor, chapter.id]);

  useEffect(() => {
    titleRef.current = title;
    chapterIdRef.current = chapter.id;
    syncRef.current = (ed) => {
      if (ed.isDestroyed) return;
      const { from, to } = ed.state.selection;
      if (from === to) {
        setSelection(null);
        return;
      }
      const text = ed.state.doc.textBetween(from, to, " ").trim();
      const box = rootRef.current?.getBoundingClientRect();
      if (!text || !box) {
        setSelection(null);
        return;
      }
      const coords = ed.view.coordsAtPos(to);
      setSelection({
        text,
        top: coords.bottom - box.top + 8,
        left: Math.max(8, Math.min(coords.left - box.left, box.width - 220)),
      });
    };
  });

  async function save(mode: "autosave" | "publish"): Promise<boolean> {
    if (!editor || editor.isDestroyed || !ready.current) return false;
    const savingId = chapterIdRef.current;
    const html = editor.getHTML();
    const named = titleRef.current.trim() || "Untitled chapter";
    const active = inFlight.current;
    if (active && active.chapterId === savingId) {
      if (active.html === html && active.title === named && (mode === "autosave" || active.mode === "publish")) {
        return active.promise;
      }
      const prevOk = await active.promise;
      if (savingId !== chapterIdRef.current || !editor || editor.isDestroyed || !ready.current) return false;
      if (!prevOk) return false;
      return save(mode);
    }
    if (mode === "autosave" && !dirty.current) return true;
    if (timer.current) {
      window.clearTimeout(timer.current);
      timer.current = null;
    }
    const emptyNow = isEffectivelyEmptyHtml(html);
    if (emptyNow && loadedHadBody.current && mode === "autosave") {
      onState("failed");
      onError?.("Save skipped: the editor looks empty, but this chapter had text. Your text is kept here — try again or reload.");
      return false;
    }
    if (emptyNow && loadedHadBody.current && mode === "publish") {
      onState("failed");
      onError?.("Cannot publish an empty chapter over existing text.");
      return false;
    }

    const gen = ++saveGen.current;
    window.localStorage.setItem(
      draftKey(savingId),
      JSON.stringify({
        html,
        base: modified.current,
        title: named,
      }),
    );
    onState("saving");
    const entry = {
      chapterId: savingId,
      mode,
      html,
      title: named,
      promise: Promise.resolve(false),
    };
    entry.promise = (async (): Promise<boolean> => {
      try {
        const data = await postManager(
          boot,
          "hw_ad_chapter_save",
          {
            chapter_id: String(savingId),
            title: named,
            content: html,
            status: mode === "publish" ? "publish" : chapter.status || "draft",
            autosave: mode === "autosave" ? "1" : "0",
            base_modified_gmt: modified.current,
            chapter_number: String(chapter.chapter_number || ""),
          },
          "chapters",
        );
        if (gen !== saveGen.current || savingId !== chapterIdRef.current) return false;
        modified.current = String(data.modified_gmt || modified.current);
        const latestHtml = editor && !editor.isDestroyed ? editor.getHTML() : html;
        const latestTitle = titleRef.current.trim() || "Untitled chapter";
        const stillCurrent = latestHtml === html && latestTitle === named;
        if (stillCurrent) {
          window.localStorage.removeItem(draftKey(savingId));
          dirty.current = false;
        }
        if (!emptyNow) loadedHadBody.current = true;
        const counted = countWords(html);
        reportedWords.current = counted;
        onSaved(savingId, modified.current, counted, named, html);
        if (Array.isArray(data.links)) onLinks?.(data.links as StoryLink[]);
        onState(stillCurrent ? "saved" : "unsaved");
        onError?.("");
        return true;
      } catch (err) {
        if (gen !== saveGen.current || savingId !== chapterIdRef.current) return false;
        // Keep editor text and local draft; never clear on failure.
        onState("failed");
        if (err instanceof ManagerRequestError && err.status === 409) {
          onError?.(err.message || "This chapter changed in another tab. Reload to see it; your text is kept here.");
        } else if (err instanceof ManagerRequestError && err.code === "refuse_empty_overwrite") {
          onError?.(err.message || "Save blocked: refusing to overwrite chapter text with an empty body.");
        } else {
          onError?.(err instanceof Error && err.message ? err.message : "Could not save. Your text is kept on this device.");
        }
        return false;
      } finally {
        if (inFlight.current === entry) inFlight.current = null;
      }
    })();
    inFlight.current = entry;
    return entry.promise;
  }

  useEffect(() => {
    saveRef.current = (mode) => {
      void save(mode);
    };
  });

  function markDirty() {
    if (!ready.current) return;
    dirty.current = true;
    onState("unsaved");
  }

  function applyLink(address: string) {
    const next = address.trim();
    if (!next) {
      editor?.chain().focus().unsetLink().run();
    } else {
      editor?.chain().focus().setLink({ href: next }).run();
    }
    setLinkOpen(false);
  }

  function setLink() {
    const previous = editor?.getAttributes("link").href as string | undefined;
    setHref(previous || "https://");
    setLinkOpen(true);
  }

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
    quiet.current = true;
    editor.view.dispatch(tr.setMeta("addToHistory", false));
    quiet.current = false;
  }, [editor, entities]);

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
  const choices = range ? mentionChoices(entities, range.query) : [];
  const menuOpen = !!range && dismissedAt !== range.from && choices.length > 0;
  const activeIndex = choices.length ? Math.min(Math.max(mentionIndex, 0), choices.length - 1) : 0;

  function mentionBox() {
    if (!editor || editor.isDestroyed || !range) return null;
    const coords = editor.view.coordsAtPos(range.to);
    return {
      top: coords.bottom + 8,
      left: Math.max(8, Math.min(coords.left, window.innerWidth - 248)),
    };
  }

  function insertMention(entity: EntityRow) {
    if (!editor || !range) return;
    editor.chain().focus().insertContentAt({ from: range.from, to: range.to }, [
      { type: "mention", attrs: { id: String(entity.id), label: entity.name, kind: entity.entity_type } },
      { type: "text", text: " " },
    ]).run();
    setMentionIndex(0);
  }

  async function pickMention(item: MentionChoice) {
    if (item.create) {
      const saved = await onCreateEntry(item.label, item.create);
      if (saved) insertMention(saved);
      return;
    }
    const entity = entities.find((row) => row.id === item.entityId);
    if (entity) insertMention(entity);
  }

  useEffect(() => {
    onEditorKey.current = (event) => {
      if (!menuOpen || !choices.length) return false;
      if (event.key === "ArrowDown") {
        event.preventDefault();
        setMentionIndex((index) => (index + 1) % choices.length);
        return true;
      }
      if (event.key === "ArrowUp") {
        event.preventDefault();
        setMentionIndex((index) => (index - 1 + choices.length) % choices.length);
        return true;
      }
      if (event.key === "Enter" || event.key === "Tab") {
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
  const published = chapter.status === "publish";
  const words = chapter.word_count ?? 0;

  return (
    <div
      ref={rootRef}
      className="hw-sm-editor hw-sm-page-editor"
      onKeyDown={(event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "s") {
          event.preventDefault();
          if (timer.current) window.clearTimeout(timer.current);
          void save("autosave");
        }
      }}
    >
      <div className="hw-sm-page-tools">
        <FormatBar editor={editor} onLink={setLink} />
        {onFocusMode && <button type="button" className="btn" onClick={onFocusMode}>Focus mode</button>}
      </div>
      <div className="hw-sm-prose-canvas" onScroll={() => setCard(null)}>
        <input
          className="hw-sm-page-title"
          value={title}
          placeholder="Untitled chapter"
          aria-label="Chapter title"
          onChange={(event) => {
            titleRef.current = event.target.value;
            setTitle(event.target.value);
            markDirty();
          }}
          onKeyDown={(event) => {
            if (event.key === "Enter") {
              event.preventDefault();
              editor?.commands.focus("start");
            }
          }}
          onBlur={() => {
            if (dirty.current) void save("autosave");
          }}
        />
        <EditorContent editor={editor} className="hw-sm-prose-wrap" />
      </div>
      {menuAt ? (
        <MentionMenu
          items={choices}
          index={activeIndex}
          top={menuAt.top}
          left={menuAt.left}
          onHover={setMentionIndex}
          onPick={(item) => void pickMention(item)}
        />
      ) : null}
      {card ? (
        <MentionCard
          entity={card.entity}
          rect={card.rect}
          onEnter={() => window.clearTimeout(cardTimer.current)}
          onLeave={() => setCard(null)}
          onOpen={async () => {
            if (dirty.current || inFlight.current?.chapterId === chapterIdRef.current) {
              if (timer.current) {
                window.clearTimeout(timer.current);
                timer.current = null;
              }
              const before = editor?.getHTML();
              const named = titleRef.current;
              if (!(await save("autosave")) || editor?.getHTML() !== before || titleRef.current !== named) return;
            }
            setCard(null);
            onOpenDossier(card.entity.entity_type, card.entity.id);
          }}
        />
      ) : null}
      {selection && !menuOpen ? (
        <div className="pop anchor" role="dialog" aria-label="Add to Index" style={{ top: selection.top, left: selection.left }}>
          <h3>Add to Index</h3>
          <div className="row">
            <button type="button" className="btn" onMouseDown={(event) => event.preventDefault()} onClick={() => onCapture(selection.text, "character")}>Character</button>
            <button type="button" className="btn" onMouseDown={(event) => event.preventDefault()} onClick={() => onCapture(selection.text, "location")}>Place</button>
            <button type="button" className="btn" onMouseDown={(event) => event.preventDefault()} onClick={setLink}>Link</button>
          </div>
          {linkOpen ? (
            <form
              onSubmit={(event) => {
                event.preventDefault();
                applyLink(href);
              }}
            >
              <label className="field">
                <span>Address</span>
                <input aria-label="Link address" value={href} onChange={(event) => setHref(event.target.value)} />
              </label>
              <button type="submit" className="btn">Apply</button>
            </form>
          ) : null}
        </div>
      ) : null}
      <div className="hw-sm-page-foot">
        <div className="hw-sm-page-stats">
          <span>{words.toLocaleString()} {words === 1 ? "word" : "words"}</span>
          <span>{Math.ceil(words / 250)} min read</span>
          <span role="status">{saveLabel}</span>
        </div>
        <div className="hw-sm-page-actions">
          {linkOpen && !selection ? (
            <form
              className="hw-sm-inline"
              onSubmit={(event) => {
                event.preventDefault();
                applyLink(href);
              }}
            >
              <input aria-label="Link address" value={href} onChange={(event) => setHref(event.target.value)} />
              <button type="submit" className="hw-sm-btn">Apply</button>
            </form>
          ) : null}
          <button type="button" className="hw-sm-btn" onClick={() => onPreview(editor?.getHTML() || content || "", titleRef.current)}>Preview</button>
          {published ? null : (
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => void save("publish")}>Publish</button>
          )}
        </div>
      </div>
    </div>
  );
}
