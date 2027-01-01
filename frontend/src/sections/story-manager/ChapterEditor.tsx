import { memo, useEffect, useRef, useState, type CSSProperties } from "react";
import { EditorContent, useEditor, useEditorState, type Editor } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import HorizontalRule from "@tiptap/extension-horizontal-rule";
import { mergeAttributes } from "@tiptap/core";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { postManager } from "./api";
import { FormatBar, type ProsePrefs } from "./FormatBar";
import { DocHighlight, DocIndent, DocSubscript, DocSuperscript, DocTextAlign } from "./writing/docExtensions";
import {
  DocCallout,
  DocChart,
  DocFontFamily,
  DocImage,
  DocSpoiler,
  DocSpoilerSummary,
  DocTable,
  DocTableCell,
  DocTableHeader,
  DocTableRow,
  DocTextColor,
} from "./writing/docRichExtensions";
import { diffWords, htmlToPlainText } from "./writing/wordDiff";
import { CodexMention } from "./mention";
import { MentionCard, MentionMenu, type QuickCreateKind } from "./mention-ui";
import { countWords } from "./format";
import type { ChapterRow, EntityRow, SaveState, StoryLink } from "./types";
import { FindReplaceBar } from "./writing/FindReplaceBar";
import { ChapterEditorFooter, SelectionCapturePopover } from "./writing/ChapterEditorChrome";
import { TextAreaField, TextField } from "../../shared/h3/FieldSet";
import { useChapterMentions } from "./writing/useChapterMentions";
import { useChapterSave } from "./writing/useChapterSave";
import { InsightsHighlight } from "./writing/insightsHighlight";
import "./writing/writing-studio.css";

type ChapterEditorProps = {
  boot: StoryManagerBoot;
  chapter: ChapterRow;
  zen?: boolean;
  restorePayload?: { key: number; title: string; html: string } | null;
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
  onCreateEntry: (name: string, type: QuickCreateKind) => Promise<EntityRow | undefined>;
  onPreview: (html: string, title: string) => void;
  /** Live count of the text in the editor, same rules as the chapter list. */
  onWords?: (count: number) => void;
  /** One quiet line under the save chip; never a modal. */
  onError?: (message: string) => void;
  /** Expose Tiptap editor instance for read-only Writing Insights decorations. */
  onEditorReady?: (editor: Editor | null) => void;
};

function countPlainWords(text: string): number {
  return text.match(/[A-Za-z]+(?:['’-][A-Za-z]+)*/g)?.length ?? 0;
}

const SubscribedFormatBar = memo(function SubscribedFormatBar({
  editor,
  onLink,
  prosePrefs,
  onProsePrefsChange,
  onUploadImage,
}: {
  editor: Editor | null;
  onLink: () => void;
  prosePrefs: ProsePrefs;
  onProsePrefsChange: (next: ProsePrefs) => void;
  onUploadImage: (file: File) => Promise<void>;
}) {
  useEditorState({
    editor,
    selector: ({ editor: ed }) => {
      if (!ed) return null;
      return {
        h1: ed.isActive("heading", { level: 1 }),
        h2: ed.isActive("heading", { level: 2 }),
        h3: ed.isActive("heading", { level: 3 }),
        h4: ed.isActive("heading", { level: 4 }),
        bold: ed.isActive("bold"),
        italic: ed.isActive("italic"),
        underline: ed.isActive("underline"),
        strike: ed.isActive("strike"),
        highlight: ed.isActive("highlight"),
        bulletList: ed.isActive("bulletList"),
        orderedList: ed.isActive("orderedList"),
        blockquote: ed.isActive("blockquote"),
        callout: ed.isActive("docCallout"),
        spoiler: ed.isActive("docSpoiler"),
        link: ed.isActive("link"),
        align:
          (ed.getAttributes("paragraph")?.textAlign as string | undefined) ||
          (ed.getAttributes("heading")?.textAlign as string | undefined) ||
          "left",
      };
    },
  });

  return (
    <FormatBar
      editor={editor}
      onLink={onLink}
      prosePrefs={prosePrefs}
      onProsePrefsChange={onProsePrefsChange}
      onUploadImage={onUploadImage}
    />
  );
});

export function ChapterEditor({
  boot,
  chapter,
  zen = false,
  restorePayload = null,
  content,
  entities,
  saveLabel,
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
  onEditorReady,
}: ChapterEditorProps) {
  const [title, setTitle] = useState(chapter.title || "");
  const titleRef = useRef(title);
  const rootRef = useRef<HTMLDivElement | null>(null);
  const canvasRef = useRef<HTMLDivElement | null>(null);
  const [findOpen, setFindOpen] = useState(false);
  const [typewriter, setTypewriter] = useState(() => {
    try { return window.localStorage.getItem("hw-sm-typewriter") === "1"; } catch { return false; }
  });
  const [prosePrefs, setProsePrefs] = useState<ProsePrefs>(() => {
    try {
      const raw = JSON.parse(window.localStorage.getItem("hw-sm-prose-prefs") || "{}");
      return {
        font: raw.font === "sans" || raw.font === "display" ? raw.font : "lora",
        size: Number.isFinite(raw.size) ? Math.max(14, Math.min(22, Number(raw.size))) : 16,
        leading: Number.isFinite(raw.leading) ? Math.max(1.3, Math.min(2.3, Number(raw.leading))) : 1.85,
        bookIndent: Boolean(raw.bookIndent),
      };
    } catch {
      return { font: "lora", size: 16, leading: 1.85, bookIndent: false };
    }
  });
  function updateProsePrefs(next: ProsePrefs) {
    setProsePrefs(next);
    try { window.localStorage.setItem("hw-sm-prose-prefs", JSON.stringify(next)); } catch { /* ignore */ }
  }
  const [wordGoal, setWordGoal] = useState(() => {
    try { return Number(window.localStorage.getItem(`hw-sm-goal-${chapter.id}`) || 0) || 0; } catch { return 0; }
  });
  const [editingGoal, setEditingGoal] = useState(false);
  const [goalInput, setGoalInput] = useState(() => (wordGoal ? String(wordGoal) : ""));
  const [sessionBase] = useState(() => chapter.word_count ?? countWords(content));
  const [selection, setSelection] = useState<{ text: string; top: number; left: number } | null>(null);
  const [linkOpen, setLinkOpen] = useState(false);
  const [href, setHref] = useState("https://");
  const [compareOpen, setCompareOpen] = useState(false);
  const [readerBetaOpen, setReaderBetaOpen] = useState(false);
  const [readerBetaTab, setReaderBetaTab] = useState<"notes" | "poll" | "beta">("notes");
  const [preNote, setPreNote] = useState(chapter.pre_note || "");
  const [postNote, setPostNote] = useState(chapter.post_note || "");
  const [pollQuestion, setPollQuestion] = useState(chapter.poll_question || "");
  const [pollOptions, setPollOptions] = useState(chapter.poll_options || "");
  const [metaSaving, setMetaSaving] = useState(false);
  const [metaSavedMsg, setMetaSavedMsg] = useState("");
  const [betaLinks, setBetaLinks] = useState<Array<{ id: number; label: string; url?: string }>>([]);
  const [betaNotes, setBetaNotes] = useState<Array<{ id: number; paragraph_index: number; reviewer_name: string; note_text: string; status: string }>>([]);
  const [betaLabel, setBetaLabel] = useState("");
  const [mintedUrl, setMintedUrl] = useState("");
  const [betaBusy, setBetaBusy] = useState(false);
  const chapterMetaSyncKey = `${chapter.id}|${chapter.pre_note || ""}|${chapter.post_note || ""}|${chapter.poll_question || ""}|${chapter.poll_options || ""}`;
  const [prevChapterMetaSyncKey, setPrevChapterMetaSyncKey] = useState(chapterMetaSyncKey);

  if (prevChapterMetaSyncKey !== chapterMetaSyncKey) {
    setPrevChapterMetaSyncKey(chapterMetaSyncKey);
    setPreNote(chapter.pre_note || "");
    setPostNote(chapter.post_note || "");
    setPollQuestion(chapter.poll_question || "");
    setPollOptions(chapter.poll_options || "");
    setMintedUrl("");
    setMetaSavedMsg("");
  }

  useEffect(() => {
    if (!chapter.id) return;
    let cancelled = false;
    void postManager(boot, "hw_beta_link_list", { chapter_id: String(chapter.id) }, "story")
      .then((data) => {
        if (cancelled) return;
        setBetaLinks(Array.isArray(data.links) ? (data.links as Array<{ id: number; label: string; url?: string }>) : []);
        setBetaNotes(Array.isArray(data.notes) ? (data.notes as Array<{ id: number; paragraph_index: number; reviewer_name: string; note_text: string; status: string }>) : []);
      })
      .catch(() => {
        /* ignore */
      });
    return () => {
      cancelled = true;
    };
  }, [boot, chapter.id]);

  async function saveReaderExtras() {
    if (metaSaving || !chapter.id) return;
    setMetaSaving(true);
    setMetaSavedMsg("");
    try {
      await postManager(
        boot,
        "hw_ad_chapter_save",
        {
          chapter_id: String(chapter.id),
          meta_only: "1",
          summary: chapter.summary || "",
          purpose: chapter.purpose || "",
          pre_note: preNote,
          post_note: postNote,
          poll_question: pollQuestion,
          poll_options: pollOptions,
        },
        "chapters",
      );
      setMetaSavedMsg("Saved");
    } catch (err) {
      setMetaSavedMsg(err instanceof Error ? err.message : "Could not save.");
    } finally {
      setMetaSaving(false);
    }
  }

  async function mintBetaLink() {
    if (betaBusy || !chapter.id) return;
    setBetaBusy(true);
    try {
      const data = await postManager(
        boot,
        "hw_beta_link_create",
        { chapter_id: String(chapter.id), label: betaLabel.trim() || "Beta Review" },
        "story",
      );
      const created = data.link as { id: number; label: string; url?: string } | undefined;
      if (created) {
        setBetaLinks((prev) => [created, ...prev]);
        setMintedUrl(created.url || "");
        setBetaLabel("");
      }
    } finally {
      setBetaBusy(false);
    }
  }

  async function revokeBetaLink(id: number) {
    await postManager(boot, "hw_beta_link_revoke", { link_id: String(id) }, "story");
    setBetaLinks((prev) => prev.filter((item) => item.id !== id));
  }

  async function resolveBetaNote(id: number) {
    await postManager(boot, "hw_beta_note_resolve", { note_id: String(id), status: "resolved" }, "story");
    setBetaNotes((prev) => prev.map((item) => (item.id === id ? { ...item, status: "resolved" } : item)));
  }

  const openBetaNotes = betaNotes.filter((n) => n.status === "open");
  const readerBetaCount =
    (preNote.trim() || postNote.trim() ? 1 : 0) +
    (pollQuestion.trim() || pollOptions.trim() ? 1 : 0) +
    openBetaNotes.length;
  const syncRef = useRef<(ed: Editor) => void>(() => undefined);
  const onUpdateRef = useRef<(ed: Editor) => void>(() => undefined);
  const wordTimerRef = useRef<number | null>(null);
  const quietRef = useRef(false);
  const onEditorKeyRef = useRef<(event: KeyboardEvent) => boolean>(() => false);

  const editor = useEditor({
    shouldRerenderOnTransaction: false,
    extensions: [
      StarterKit.configure({ heading: { levels: [1, 2, 3, 4] }, horizontalRule: false, link: { openOnClick: false } }),
      HorizontalRule.extend({
        renderHTML({ HTMLAttributes }) {
          return ["hr", mergeAttributes(this.options.HTMLAttributes, HTMLAttributes, { class: "hw-scene-break" })];
        },
      }),
      DocTextAlign,
      DocIndent,
      DocSubscript,
      DocSuperscript,
      DocHighlight,
      DocFontFamily,
      DocTextColor,
      DocImage,
      DocTable,
      DocTableRow,
      DocTableHeader,
      DocTableCell,
      DocChart,
      DocCallout,
      DocSpoilerSummary,
      DocSpoiler,
      CodexMention,
      InsightsHighlight,
    ],
    editorProps: {
      attributes: { class: "hw-sm-prose", "aria-label": "Chapter manuscript" },
      handleKeyDown: (_view, event) => onEditorKeyRef.current(event),
    },
    content: content || "<p></p>",
    onSelectionUpdate: ({ editor: ed }) => {
      syncRef.current(ed);
    },
    onUpdate: ({ editor: ed }) => onUpdateRef.current(ed),
  });

  useEffect(() => {
    onEditorReady?.(editor);
    return () => onEditorReady?.(null);
  }, [editor, onEditorReady]);

  const {
    liveWords,
    setLiveWords,
    ready,
    dirty,
    timer,
    reportedWords,
    onWordsRef,
    saveRef,
    save,
    markDirty,
    workingDraft,
    liveSnapshot,
    draftBusy,
    publishWorkingDraft,
    discardWorkingDraft,
  } = useChapterSave({
    boot,
    chapter,
    content,
    restorePayload,
    editor,
    titleRef,
    setTitle,
    onSaved,
    onLinks,
    onState,
    onWords,
    onError,
  });

  const {
    choices,
    query: mentionQuery,
    canCreate: canQuickCreate,
    creating: creatingMention,
    menuOpen,
    activeIndex,
    menuAt,
    setMentionIndex,
    pickMention,
    quickCreate,
    card,
    setCard,
    cardTimer,
  } = useChapterMentions({
    editor,
    entities,
    quietRef,
    onEditorKeyRef,
    onOpenEntry,
    onCreateEntry,
    onCreatedEntity: async (saved) => {
      if (!saved.id || !chapter.id) return;
      try {
        const linked = await postManager(boot, "hw_story_manager_link_set", {
          from_kind: "chapter",
          from_id: String(chapter.id),
          to_kind: "entity",
          to_id: String(saved.id),
          link_role: "appears",
        });
        if (Array.isArray(linked.links)) onLinks?.(linked.links as StoryLink[]);
      } catch {
        /* chapter autosave will also sync mention links */
      }
    },
  });

  useEffect(() => {
    return () => {
      if (wordTimerRef.current) {
        window.clearTimeout(wordTimerRef.current);
        wordTimerRef.current = null;
      }
    };
  }, [chapter.id]);

  useEffect(() => {
    titleRef.current = title;
    onUpdateRef.current = (ed) => {
      if (!ready.current || quietRef.current) return;
      if (!dirty.current) {
        dirty.current = true;
        onState("unsaved");
      }
      if (wordTimerRef.current) window.clearTimeout(wordTimerRef.current);
      wordTimerRef.current = window.setTimeout(() => {
        wordTimerRef.current = null;
        if (ed.isDestroyed || !ready.current) return;
        const text = ed.state.doc.textBetween(0, ed.state.doc.content.size, " ", " ");
        const count = countPlainWords(text);
        setLiveWords(count);
        if (reportedWords.current !== count) {
          reportedWords.current = count;
          onWordsRef.current?.(count);
        }
      }, 350);
      if (timer.current) window.clearTimeout(timer.current);
      timer.current = window.setTimeout(() => {
        saveRef.current("autosave");
      }, 1500);
    };
    syncRef.current = (ed) => {
      if (ed.isDestroyed) return;
      const { from, to } = ed.state.selection;
      if (from === to) {
        setSelection((prev) => (prev ? null : prev));
        return;
      }
      const text = ed.state.doc.textBetween(from, to, " ").trim();
      const box = rootRef.current?.getBoundingClientRect();
      if (!text || !box) {
        setSelection((prev) => (prev ? null : prev));
        return;
      }
      const coords = ed.view.coordsAtPos(from);
      setSelection({
        text,
        top: Math.max(8, coords.top - box.top - 48),
        left: Math.max(8, Math.min(coords.left - box.left, box.width - 280)),
      });
    };
  });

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

  async function handleUploadImage(file: File) {
    try {
      const data = await postManager(boot, "hw_story_manager_upload_image", { image: file });
      const url = String(data.url || "").trim();
      if (!url) {
        onError?.("Image upload returned no URL.");
        return;
      }
      editor?.chain().focus().insertDocImage({ src: url, alt: file.name.replace(/\.[^.]+$/, "") }).run();
    } catch (err) {
      onError?.(err instanceof Error ? err.message : "Could not upload image.");
    }
  }

  useEffect(() => {
    if (!typewriter || !editor || editor.isDestroyed) return;
    const centerCaret = () => {
      const scroller = canvasRef.current;
      if (!scroller) return;
      try {
        const coords = editor.view.coordsAtPos(editor.state.selection.head);
        const box = scroller.getBoundingClientRect();
        const target = scroller.scrollTop + (coords.top - box.top) - box.height * 0.45;
        if (Math.abs(target - scroller.scrollTop) > 24) {
          scroller.scrollTo({ top: Math.max(0, target), behavior: "smooth" });
        }
      } catch {
        /* position outside viewport */
      }
    };
    editor.on("selectionUpdate", centerCaret);
    return () => { editor.off("selectionUpdate", centerCaret); };
  }, [typewriter, editor]);

  function toggleTypewriter() {
    setTypewriter((prev) => {
      const next = !prev;
      try { window.localStorage.setItem("hw-sm-typewriter", next ? "1" : "0"); } catch { /* ignore */ }
      return next;
    });
  }

  function saveGoal(raw: string) {
    const parsed = Math.min(200000, Math.max(0, Math.round(Number(raw) || 0)));
    setWordGoal(parsed);
    setGoalInput(parsed ? String(parsed) : "");
    setEditingGoal(false);
    try {
      if (parsed > 0) window.localStorage.setItem(`hw-sm-goal-${chapter.id}`, String(parsed));
      else window.localStorage.removeItem(`hw-sm-goal-${chapter.id}`);
    } catch { /* ignore */ }
    void postManager(boot, "hw_story_manager_chapter_goal_save", {
      chapter_id: String(chapter.id),
      word_goal: String(parsed),
    }).catch(() => { /* local fallback kept */ });
  }

  const published = chapter.status === "publish";
  const words = liveWords;
  const sessionDelta = words - sessionBase;
  const goalRatio = wordGoal > 0 ? Math.min(1, words / wordGoal) : 0;
  const ringCircumference = 2 * Math.PI * 9;
  const ringOffset = ringCircumference * (1 - goalRatio);

  return (
    <div
      ref={rootRef}
      className="hw-sm-editor hw-sm-page-editor"
      onKeyDown={(event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "s") {
          event.preventDefault();
          if (timer.current) window.clearTimeout(timer.current);
          void save("autosave");
        } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "f") {
          event.preventDefault();
          setFindOpen(true);
        }
      }}
    >
      {!zen ? (
        <div className="hw-sm-page-tools">
          <SubscribedFormatBar editor={editor} onLink={setLink} prosePrefs={prosePrefs} onProsePrefsChange={updateProsePrefs} onUploadImage={handleUploadImage} />
          <div className="hw-sm-editor-toggles">
            <button
              type="button"
              className={`hw-sm-tool${findOpen ? " is-active" : ""}`}
              aria-label="Find and replace"
              title="Find and replace"
              aria-pressed={findOpen}
              onClick={() => setFindOpen((v) => !v)}
            >
              <svg className="hw-sm-editor-ico" viewBox="0 0 16 16" aria-hidden="true"><circle cx="7" cy="7" r="4.5" /><path d="M10.5 10.5 14 14" /></svg>
            </button>
            <button
              type="button"
              className={`hw-sm-tool${typewriter ? " is-active" : ""}`}
              aria-label="Typewriter scrolling"
              title="Typewriter scrolling"
              aria-pressed={typewriter}
              onClick={toggleTypewriter}
            >
              <svg className="hw-sm-editor-ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 8h12M5 4h6M5 12h6" /></svg>
            </button>
          </div>
        </div>
      ) : null}
      {!zen && wordGoal > 0 ? (
        <div className={`hw-sm-goal-hairline${words >= wordGoal ? " is-met" : ""}`} aria-hidden="true">
          <i style={{ transform: `scaleX(${goalRatio})` }} />
        </div>
      ) : null}
      {!zen && findOpen ? <FindReplaceBar editor={editor} onClose={() => setFindOpen(false)} /> : null}
      {!zen && published && workingDraft ? (
        <div className="hw-sm-page-tools" role="status" aria-live="polite">
          <div className="hw-sm-snap-actions">
            <span className="pill">
              <i className="dot" />
              Draft changes
            </span>
            <button
              type="button"
              className="hw-sm-btn hw-sm-btn--primary"
              disabled={draftBusy}
              onClick={() => void publishWorkingDraft()}
            >
              {draftBusy ? "Updating…" : "Update live"}
            </button>
            <button
              type="button"
              className="hw-sm-btn"
              disabled={draftBusy}
              onClick={() => setCompareOpen(true)}
            >
              Compare live
            </button>
            <button
              type="button"
              className="hw-sm-btn"
              disabled={draftBusy}
              onClick={() => {
                setCompareOpen(false);
                void discardWorkingDraft();
              }}
            >
              Discard
            </button>
          </div>
        </div>
      ) : null}
      {compareOpen && published && workingDraft ? (
        <div
          className="hw-sm-snap-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-label="Compare live and draft changes"
          onClick={() => setCompareOpen(false)}
        >
          <div className="hw-sm-snap-modal" onClick={(event) => event.stopPropagation()}>
            <div className="hw-sm-snap-modal-head">
              <div className="hw-sm-snap-modal-title">
                <h4>Compare live</h4>
                <small>{liveSnapshot.title || chapter.title || "Untitled chapter"}</small>
              </div>
              <div className="hw-sm-snap-actions">
                <button
                  type="button"
                  className="hw-sm-btn hw-sm-btn--primary"
                  disabled={draftBusy}
                  onClick={() => {
                    setCompareOpen(false);
                    void publishWorkingDraft();
                  }}
                >
                  Update live
                </button>
                <button type="button" className="hw-sm-btn" onClick={() => setCompareOpen(false)}>
                  Close
                </button>
              </div>
            </div>
            <div className="hw-sm-snap-modal-body">
              <div className="hw-sm-diff is-expanded">
                {diffWords(
                  htmlToPlainText(liveSnapshot.content),
                  htmlToPlainText(editor?.getHTML() || workingDraft.content),
                ).map((chunk, idx) =>
                  chunk.type === "add" ? (
                    <ins key={idx}>{chunk.text} </ins>
                  ) : chunk.type === "del" ? (
                    <del key={idx}>{chunk.text} </del>
                  ) : (
                    <span key={idx}>{chunk.text} </span>
                  ),
                )}
              </div>
            </div>
          </div>
        </div>
      ) : null}
      <div
        ref={canvasRef}
        className={`hw-sm-prose-canvas${typewriter ? " is-typewriter" : ""}${prosePrefs.bookIndent ? " is-book-indent" : ""}`}
        style={{
          "--sm-prose-size": `${prosePrefs.size}px`,
          "--sm-prose-leading": String(prosePrefs.leading),
          "--sm-prose-font": prosePrefs.font === "sans" ? "var(--ui)" : prosePrefs.font === "display" ? "var(--disp)" : "var(--acc)",
        } as CSSProperties}
        onScroll={() => setCard(null)}
      >
        <input
          className="hw-sm-page-title"
          value={title}
          placeholder="Untitled chapter"
          aria-label="Chapter title"
          onChange={(event) => {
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
          query={mentionQuery}
          canCreate={canQuickCreate}
          creating={creatingMention}
          onHover={setMentionIndex}
          onPick={(item) => void pickMention(item)}
          onCreate={(kind) => void quickCreate(kind)}
        />
      ) : null}
      {card ? (
        <MentionCard
          entity={card.entity}
          rect={card.rect}
          onEnter={() => window.clearTimeout(cardTimer.current)}
          onLeave={() => setCard(null)}
          onOpen={async () => {
            if (dirty.current) {
              if (timer.current) window.clearTimeout(timer.current);
              const before = editor?.getHTML();
              const named = titleRef.current;
              if (!await save("autosave") || editor?.getHTML() !== before || titleRef.current !== named) return;
            }
            setCard(null);
            onOpenDossier(card.entity.entity_type, card.entity.id);
          }}
        />
      ) : null}
      {!zen && selection && !menuOpen ? (
        <SelectionCapturePopover
          editor={editor}
          selection={selection}
          linkOpen={linkOpen}
          href={href}
          onHrefChange={setHref}
          onCapture={onCapture}
          onSetLink={setLink}
          onApplyLink={applyLink}
        />
      ) : null}
      <ChapterEditorFooter
        zen={zen}
        words={words}
        wordGoal={wordGoal}
        sessionDelta={sessionDelta}
        ringCircumference={ringCircumference}
        ringOffset={ringOffset}
        editingGoal={editingGoal}
        goalInput={goalInput}
        onGoalInputChange={setGoalInput}
        onOpenGoal={(toggle) => {
          setGoalInput(wordGoal ? String(wordGoal) : "");
          setEditingGoal((v) => (toggle ? !v : true));
        }}
        onCloseGoal={() => setEditingGoal(false)}
        onSaveGoal={saveGoal}
        typewriter={typewriter}
        saveLabel={saveLabel}
        linkOpen={linkOpen}
        hasSelection={Boolean(selection)}
        href={href}
        onHrefChange={setHref}
        onApplyLink={applyLink}
        published={published}
        onPreview={() => onPreview(editor?.getHTML() || content || "", titleRef.current)}
        onPublish={() => void save("publish")}
        readerBetaCount={readerBetaCount}
        onOpenReaderBeta={() => setReaderBetaOpen(true)}
      />
      {readerBetaOpen ? (
        <div
          className="hw-sm-snap-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-label="Reader and Beta"
          onClick={() => setReaderBetaOpen(false)}
        >
          <div className="hw-sm-snap-modal hw-sm-rb-modal" onClick={(event) => event.stopPropagation()}>
            <div className="hw-sm-snap-modal-head">
              <div className="hw-sm-snap-modal-title">
                <h4>Reader &amp; Beta</h4>
                <small>{title || chapter.title || "Untitled chapter"}</small>
              </div>
              <div className="hw-sm-snap-actions">
                {metaSavedMsg ? <span className="hw-sm-rb-status">{metaSavedMsg}</span> : null}
                {readerBetaTab !== "beta" ? (
                  <button
                    type="button"
                    className="hw-sm-btn hw-sm-btn--primary"
                    disabled={metaSaving}
                    onClick={() => void saveReaderExtras()}
                  >
                    {metaSaving ? "Saving…" : "Save"}
                  </button>
                ) : null}
                <button type="button" className="hw-sm-btn" onClick={() => setReaderBetaOpen(false)}>
                  Close
                </button>
              </div>
            </div>
            <div className="hw-sm-rb-tabs" role="tablist" aria-label="Reader and Beta sections">
              <button
                type="button"
                role="tab"
                aria-selected={readerBetaTab === "notes"}
                className={readerBetaTab === "notes" ? "is-on" : ""}
                onClick={() => setReaderBetaTab("notes")}
              >
                Author Notes
              </button>
              <button
                type="button"
                role="tab"
                aria-selected={readerBetaTab === "poll"}
                className={readerBetaTab === "poll" ? "is-on" : ""}
                onClick={() => setReaderBetaTab("poll")}
              >
                Reader Poll
              </button>
              <button
                type="button"
                role="tab"
                aria-selected={readerBetaTab === "beta"}
                className={readerBetaTab === "beta" ? "is-on" : ""}
                onClick={() => setReaderBetaTab("beta")}
              >
                Beta Preview{openBetaNotes.length > 0 ? ` (${openBetaNotes.length})` : ""}
              </button>
            </div>
            <div className="hw-sm-snap-modal-body hw-sm-rb-panel">
              {readerBetaTab === "notes" ? (
                <div className="hw-sm-rb-fields">
                  <TextAreaField label="Before chapter" value={preNote} onChange={setPreNote} />
                  <TextAreaField label="After chapter" value={postNote} onChange={setPostNote} />
                </div>
              ) : null}
              {readerBetaTab === "poll" ? (
                <div className="hw-sm-rb-fields">
                  <TextField label="Question" value={pollQuestion} onChange={setPollQuestion} />
                  <TextAreaField label="Options" value={pollOptions} onChange={setPollOptions} />
                </div>
              ) : null}
              {readerBetaTab === "beta" ? (
                <div className="hw-sm-rb-fields">
                  <TextField label="Link label" value={betaLabel} onChange={setBetaLabel} />
                  <div className="hw-sm-snap-actions">
                    <button
                      type="button"
                      className="hw-sm-btn hw-sm-btn--primary"
                      disabled={betaBusy}
                      onClick={() => void mintBetaLink()}
                    >
                      {betaBusy ? "Creating…" : "Create link"}
                    </button>
                    {mintedUrl ? (
                      <button
                        type="button"
                        className="hw-sm-btn"
                        onClick={() => void navigator.clipboard?.writeText(mintedUrl)}
                      >
                        Copy link
                      </button>
                    ) : null}
                  </div>
                  {mintedUrl ? (
                    <input className="hw-sm-rb-url" readOnly aria-label="Beta preview URL" value={mintedUrl} />
                  ) : null}
                  {betaLinks.length > 0 ? (
                    <ul className="hw-sm-rb-list">
                      {betaLinks.map((item) => (
                        <li key={item.id} className="hw-sm-rb-row">
                          <span>{item.label}</span>
                          <button type="button" className="hw-sm-btn" onClick={() => void revokeBetaLink(item.id)}>
                            Revoke
                          </button>
                        </li>
                      ))}
                    </ul>
                  ) : null}
                  {openBetaNotes.length > 0 ? (
                    <ul className="hw-sm-rb-list">
                      {openBetaNotes.map((note) => (
                        <li key={note.id} className="hw-sm-rb-row">
                          <span>
                            {note.paragraph_index > 0 ? `¶${note.paragraph_index} ` : ""}
                            <strong>{note.reviewer_name}:</strong> {note.note_text}
                          </span>
                          <button type="button" className="hw-sm-btn" onClick={() => void resolveBetaNote(note.id)}>
                            Resolve
                          </button>
                        </li>
                      ))}
                    </ul>
                  ) : null}
                </div>
              ) : null}
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
