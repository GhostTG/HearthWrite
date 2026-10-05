import { useEffect, useRef, useState } from "react";
import { EditorContent, useEditor } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import Underline from "@tiptap/extension-underline";
import Link from "@tiptap/extension-link";
import HorizontalRule from "@tiptap/extension-horizontal-rule";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "./api";
import { FormatBar } from "./FormatBar";
import type { ChapterRow, SaveState } from "./types";

type ChapterEditorProps = {
  boot: StoryManagerBoot;
  chapter: ChapterRow;
  content: string;
  onSaved: (chapterId: number, modifiedGmt: string, wordCount: number, title: string) => void;
  onState: (state: SaveState) => void;
  onCapture: (name: string, type: "character" | "location") => void;
  onPreview: () => void;
  /** One quiet line under the save chip; never a modal. */
  onError?: (message: string) => void;
};

function draftKey(id: number) {
  return `hw-sm-chapter-${id}`;
}

export function ChapterEditor({ boot, chapter, content, onSaved, onState, onCapture, onPreview, onError }: ChapterEditorProps) {
  const modified = useRef(chapter.modified_gmt || "");
  const timer = useRef<number | null>(null);
  const [title, setTitle] = useState(chapter.title || "");
  const [summary, setSummary] = useState(chapter.summary || "");
  const [purpose, setPurpose] = useState(chapter.purpose || "");
  const titleRef = useRef(title);
  const summaryRef = useRef(summary);
  const purposeRef = useRef(purpose);
  const hydrated = useRef(false);
  titleRef.current = title;
  summaryRef.current = summary;
  purposeRef.current = purpose;
  const [, setTick] = useState(0);

  const editor = useEditor({
    extensions: [
      StarterKit.configure({ heading: { levels: [2, 3] }, horizontalRule: false }),
      HorizontalRule.extend({
        renderHTML() {
          return ["hr", { class: "hw-scene-break" }];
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
      if (!hydrated.current) return;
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
  }, [chapter.id]);

  useEffect(() => {
    if (!editor) return;
    hydrated.current = false;
    const server = content && content.trim() !== "" ? content : "<p></p>";
    let html = server;
    const raw = window.localStorage.getItem(draftKey(chapter.id));
    if (raw) {
      try {
        const stored = JSON.parse(raw) as { html?: string; base?: string; title?: string };
        const storedHtml = stored.html || "";
        const emptyDraft = storedHtml === "" || storedHtml === "<p></p>" || storedHtml === "<p><br></p>";
        const serverHasText = server !== "<p></p>";
        if (storedHtml && stored.base === (chapter.modified_gmt || "") && storedHtml !== server && !(emptyDraft && serverHasText)) {
          html = storedHtml;
          if (stored.title) setTitle(stored.title);
          onState("unsaved");
        }
      } catch {
        window.localStorage.removeItem(draftKey(chapter.id));
      }
    }
    editor.commands.setContent(html, { emitUpdate: false });
    hydrated.current = true;
  }, [chapter.id, chapter.modified_gmt, content, editor]);

  useEffect(() => {
    const flush = () => {
      if (timer.current) {
        window.clearTimeout(timer.current);
        void save("autosave");
      }
    };
    const onHide = () => {
      if (document.visibilityState === "hidden") flush();
    };
    window.addEventListener("visibilitychange", onHide);
    return () => window.removeEventListener("visibilitychange", onHide);
  }, [editor, chapter.id]);

  async function save(mode: "autosave" | "publish") {
    if (!editor || !hydrated.current) return;
    const html = editor.getHTML();
    const named = titleRef.current.trim() || "Untitled chapter";
    window.localStorage.setItem(
      draftKey(chapter.id),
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
          chapter_id: String(chapter.id),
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
      modified.current = String(data.modified_gmt || modified.current);
      window.localStorage.removeItem(draftKey(chapter.id));
      onSaved(chapter.id, modified.current, Number(data.word_count || 0), named);
      onState("saved");
      onError?.("");
    } catch (err) {
      onState("failed");
      if (err instanceof ManagerRequestError && err.status === 409) {
        onError?.(err.message || "This chapter changed in another tab. Reload to see it; your text is kept here.");
      } else {
        onError?.(err instanceof Error && err.message ? err.message : "Could not save. Your text is kept on this device.");
      }
    }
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
          onState("unsaved");
        }}
        onKeyDown={(event) => {
          if (event.key === "Enter") {
            event.preventDefault();
            editor?.commands.focus("start");
          }
        }}
        onBlur={() => void save("autosave")}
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
                  onState("unsaved");
                }}
                onBlur={() => void save("autosave")}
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
                  onState("unsaved");
                }}
                onBlur={() => void save("autosave")}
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
