import { useEffect, useRef, useState } from "react";
import { EditorContent, useEditor } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import Underline from "@tiptap/extension-underline";
import Link from "@tiptap/extension-link";
import HorizontalRule from "@tiptap/extension-horizontal-rule";
import { mergeAttributes } from "@tiptap/core";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "./api";
import { FormatBar } from "./FormatBar";
import type { ChapterRow, SaveState } from "./types";

type ChapterEditorProps = {
  boot: StoryManagerBoot;
  chapter: ChapterRow;
  content: string;
  onSaved: (chapterId: number, modifiedGmt: string, wordCount: number, title: string, html: string) => void;
  onState: (state: SaveState) => void;
  onCapture: (name: string, type: "character" | "location") => void;
  onPreview: () => void;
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

export function ChapterEditor({ boot, chapter, content, onSaved, onState, onCapture, onPreview, onError }: ChapterEditorProps) {
  const modified = useRef(chapter.modified_gmt || "");
  const timer = useRef<number | null>(null);
  const saveGen = useRef(0);
  const [title, setTitle] = useState(chapter.title || "");
  const [summary, setSummary] = useState(chapter.summary || "");
  const [purpose, setPurpose] = useState(chapter.purpose || "");
  const titleRef = useRef(title);
  const summaryRef = useRef(summary);
  const purposeRef = useRef(purpose);
  /** Load finished and editor shows server (or recovered) body. */
  const ready = useRef(false);
  /** User changed title/body/summary/purpose since the last successful load or save. */
  const dirty = useRef(false);
  /** Non-empty body present when this chapter finished loading; blocks empty overwrites. */
  const loadedHadBody = useRef(false);
  const chapterIdRef = useRef(chapter.id);
  titleRef.current = title;
  summaryRef.current = summary;
  purposeRef.current = purpose;
  chapterIdRef.current = chapter.id;
  const [, setTick] = useState(0);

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
    ],
    content: content || "<p></p>",
    editorProps: {
      attributes: { class: "hw-sm-prose", "aria-label": "Chapter manuscript" },
    },
    onSelectionUpdate: () => setTick((n) => n + 1),
    onTransaction: () => setTick((n) => n + 1),
    onUpdate: () => {
      if (!ready.current) return;
      dirty.current = true;
      onState("unsaved");
      if (timer.current) window.clearTimeout(timer.current);
      timer.current = window.setTimeout(() => {
        void save("autosave");
      }, 1500);
    },
  });

  useEffect(() => {
    setTitle(chapter.title || "");
    setSummary(chapter.summary || "");
    setPurpose(chapter.purpose || "");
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
    // eslint-disable-next-line react-hooks/exhaustive-deps -- only rehydrate on chapter/content identity
  }, [chapter.id, content, editor]);

  useEffect(() => {
    const onHide = () => {
      if (document.visibilityState !== "hidden") return;
      if (!dirty.current || !ready.current) return;
      if (timer.current) window.clearTimeout(timer.current);
      timer.current = null;
      void save("autosave");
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
      ready.current = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editor, chapter.id]);

  async function save(mode: "autosave" | "publish") {
    if (!editor || editor.isDestroyed || !ready.current) return;
    if (mode === "autosave" && !dirty.current) return;
    const html = editor.getHTML();
    const named = titleRef.current.trim() || "Untitled chapter";
    const emptyNow = isEffectivelyEmptyHtml(html);
    if (emptyNow && loadedHadBody.current && mode === "autosave") {
      onState("failed");
      onError?.("Save skipped: the editor looks empty, but this chapter had text. Your text is kept here — try again or reload.");
      return;
    }
    if (emptyNow && loadedHadBody.current && mode === "publish") {
      onState("failed");
      onError?.("Cannot publish an empty chapter over existing text.");
      return;
    }

    const gen = ++saveGen.current;
    const savingId = chapterIdRef.current;
    window.localStorage.setItem(
      draftKey(savingId),
      JSON.stringify({
        html,
        base: modified.current,
        title: named,
        summary: summaryRef.current,
        purpose: purposeRef.current,
      }),
    );
    onState("saving");
    try {
      const data = await postManager(
        boot,
        "hw_ad_chapter_save",
        {
          chapter_id: String(savingId),
          title: named,
          content: html,
          summary: summaryRef.current,
          purpose: purposeRef.current,
          status: mode === "publish" ? "publish" : chapter.status || "draft",
          autosave: mode === "autosave" ? "1" : "0",
          base_modified_gmt: modified.current,
          chapter_number: String(chapter.chapter_number || ""),
        },
        "chapters",
      );
      if (gen !== saveGen.current || savingId !== chapterIdRef.current) return;
      modified.current = String(data.modified_gmt || modified.current);
      window.localStorage.removeItem(draftKey(savingId));
      dirty.current = false;
      if (!emptyNow) loadedHadBody.current = true;
      onSaved(savingId, modified.current, Number(data.word_count || 0), named, html);
      onState("saved");
      onError?.("");
    } catch (err) {
      if (gen !== saveGen.current || savingId !== chapterIdRef.current) return;
      // Keep editor text and local draft; never clear on failure.
      onState("failed");
      if (err instanceof ManagerRequestError && err.status === 409) {
        onError?.(err.message || "This chapter changed in another tab. Reload to see it; your text is kept here.");
      } else if (err instanceof ManagerRequestError && err.code === "refuse_empty_overwrite") {
        onError?.(err.message || "Save blocked: refusing to overwrite chapter text with an empty body.");
      } else {
        onError?.(err instanceof Error && err.message ? err.message : "Could not save. Your text is kept on this device.");
      }
    }
  }

  function markDirty() {
    if (!ready.current) return;
    dirty.current = true;
    onState("unsaved");
  }

  function capture(type: "character" | "location") {
    const text = editor?.state.doc.textBetween(editor.state.selection.from, editor.state.selection.to, " ");
    const name = (text || "").trim();
    if (name) onCapture(name, type);
  }

  function setLink() {
    const previous = editor?.getAttributes("link").href as string | undefined;
    const href = window.prompt("Link address", previous || "https://");
    if (href === null) return;
    if (href.trim() === "") {
      editor?.chain().focus().unsetLink().run();
      return;
    }
    editor?.chain().focus().setLink({ href: href.trim() }).run();
  }

  const published = chapter.status === "publish";

  return (
    <div
      className="hw-sm-editor hw-sm-page-editor"
      onKeyDown={(event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "s") {
          event.preventDefault();
          if (timer.current) window.clearTimeout(timer.current);
          void save("autosave");
        }
      }}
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
      <FormatBar editor={editor} onLink={setLink} />
      <EditorContent editor={editor} />
      <div className="hw-sm-page-foot">
        <details className="hw-sm-page-details">
          <summary>Summary and purpose</summary>
          <div className="hw-sm-intent">
            <label className="hw-sm-field">
              <span>Summary</span>
              <textarea
                value={summary}
                placeholder="What happens in this chapter"
                onChange={(event) => {
                  setSummary(event.target.value);
                  markDirty();
                }}
                onBlur={() => {
                  if (dirty.current) void save("autosave");
                }}
                rows={3}
              />
            </label>
            <label className="hw-sm-field">
              <span>Purpose</span>
              <textarea
                value={purpose}
                placeholder="Why this chapter is in the story"
                onChange={(event) => {
                  setPurpose(event.target.value);
                  markDirty();
                }}
                onBlur={() => {
                  if (dirty.current) void save("autosave");
                }}
                rows={3}
              />
            </label>
          </div>
        </details>
        <div className="hw-sm-page-actions">
          <span className="hw-sm-page-capture">
            Selection to
            <button type="button" className="hw-sm-textbtn" onMouseDown={(event) => event.preventDefault()} onClick={() => capture("character")}>character</button>
            <button type="button" className="hw-sm-textbtn" onMouseDown={(event) => event.preventDefault()} onClick={() => capture("location")}>location</button>
          </span>
          <button type="button" className="hw-sm-btn" onClick={onPreview}>Preview</button>
          {published ? null : (
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => void save("publish")}>Publish</button>
          )}
        </div>
      </div>
    </div>
  );
}
