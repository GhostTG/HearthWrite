import { useEffect, useRef, useState, type MutableRefObject } from "react";
import type { Editor } from "@tiptap/react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "../api";
import { countWords } from "../format";
import type { ChapterRow, SaveState, StoryLink } from "../types";

export function draftKey(id: number) {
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

type UseChapterSaveParams = {
  boot: StoryManagerBoot;
  chapter: ChapterRow;
  content: string;
  restorePayload: { key: number; title: string; html: string } | null;
  editor: Editor | null;
  titleRef: MutableRefObject<string>;
  setTitle: (next: string) => void;
  onSaved: (chapterId: number, modifiedGmt: string, wordCount: number, title: string, html: string) => void;
  onLinks?: (links: StoryLink[]) => void;
  onState: (state: SaveState) => void;
  onWords?: (count: number) => void;
  onError?: (message: string) => void;
};

export function useChapterSave({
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
}: UseChapterSaveParams) {
  const modified = useRef(chapter.modified_gmt || "");
  const timer = useRef<number | null>(null);
  const saveGen = useRef(0);
  const [liveWords, setLiveWords] = useState<number>(() => chapter.word_count ?? countWords(content));
  const [liveWordsId, setLiveWordsId] = useState<number>(chapter.id);
  if (chapter.id !== liveWordsId) {
    setLiveWordsId(chapter.id);
    setLiveWords(chapter.word_count ?? countWords(content));
  }
  const lastRestoreKey = useRef(0);
  /** Load finished and editor shows server (or recovered) body. */
  const ready = useRef(false);
  /** User changed title or body since the last successful load or save. */
  const dirty = useRef(false);
  /** Non-empty body present when this chapter finished loading; blocks empty overwrites. */
  const loadedHadBody = useRef(false);
  const chapterIdRef = useRef(chapter.id);
  const saveRef = useRef<(mode: "autosave" | "publish") => void>(() => undefined);
  const reportedWords = useRef<number | null>(null);
  const onWordsRef = useRef(onWords);

  useEffect(() => {
    onWordsRef.current = onWords;
  }, [onWords]);

  useEffect(() => {
    setTitle(chapter.title || "");
    modified.current = chapter.modified_gmt || "";
    // eslint-disable-next-line react-hooks/exhaustive-deps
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
      ready.current = false;
    };
  }, [editor, chapter.id]);

  useEffect(() => {
    chapterIdRef.current = chapter.id;
  });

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
      const counted = countWords(html);
      reportedWords.current = counted;
      onSaved(savingId, modified.current, counted, named, html);
      if (Array.isArray(data.links)) onLinks?.(data.links as StoryLink[]);
      onState("saved");
      onError?.("");
      return true;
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

  useEffect(() => {
    if (!restorePayload || restorePayload.key === lastRestoreKey.current || !editor || editor.isDestroyed) return;
    lastRestoreKey.current = restorePayload.key;
    titleRef.current = restorePayload.title;
    editor.commands.setContent(restorePayload.html || "<p></p>");
    const nextCount = countWords(restorePayload.html || "");
    setLiveWords(nextCount);
    reportedWords.current = nextCount;
    onWordsRef.current?.(nextCount);
    markDirty();
    setTitle(restorePayload.title);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [restorePayload, editor]);

  return {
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
  };
}
