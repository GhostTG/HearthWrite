import { useEffect, useRef, useState, type MutableRefObject } from "react";
import type { Editor } from "@tiptap/react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "../api";
import { countWords } from "../format";
import type { ChapterRow, SaveState, StoryLink } from "../types";

export type WorkingDraft = {
  title: string;
  content: string;
  saved_gmt: string;
  base_modified_gmt: string;
};

function parseWorkingDraft(raw: unknown): WorkingDraft | null {
  if (!raw || typeof raw !== "object") return null;
  const obj = raw as Record<string, unknown>;
  const title = typeof obj.title === "string" ? obj.title : "";
  const content = typeof obj.content === "string" ? obj.content : "";
  if (!title && !content) return null;
  return {
    title,
    content,
    saved_gmt: typeof obj.saved_gmt === "string" ? obj.saved_gmt : "",
    base_modified_gmt: typeof obj.base_modified_gmt === "string" ? obj.base_modified_gmt : "",
  };
}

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
  const [workingDraft, setWorkingDraft] = useState<WorkingDraft | null>(null);
  const [liveSnapshot, setLiveSnapshot] = useState<{ title: string; content: string }>({
    title: chapter.title || "",
    content: content || "",
  });
  const [draftBusy, setDraftBusy] = useState(false);
  if (chapter.id !== liveWordsId) {
    setLiveWordsId(chapter.id);
    setLiveWords(chapter.word_count ?? countWords(content));
    setWorkingDraft(null);
    setLiveSnapshot({ title: chapter.title || "", content: content || "" });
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

  // For published chapters, check whether a server-buffered working draft exists.
  useEffect(() => {
    if (!editor || editor.isDestroyed || chapter.status !== "publish" || !chapter.id) return;
    let cancelled = false;
    const targetId = chapter.id;
    void postManager(boot, "hw_ad_chapter_get", { chapter_id: String(targetId) }, "chapters")
      .then((data) => {
        if (cancelled || editor.isDestroyed || chapterIdRef.current !== targetId) return;
        const liveHtml = typeof data.content === "string" ? data.content : content;
        const liveTitle = typeof data.title === "string" ? data.title : chapter.title || "";
        setLiveSnapshot({ title: liveTitle, content: liveHtml });
        const draft = parseWorkingDraft(data.working_draft);
        setWorkingDraft(draft);
        if (draft && !dirty.current) {
          const draftHtml = draft.content && draft.content.trim() !== "" ? draft.content : "<p></p>";
          ready.current = false;
          editor.commands.setContent(draftHtml, { emitUpdate: false });
          if (draft.title) {
            titleRef.current = draft.title;
            setTitle(draft.title);
          }
          ready.current = true;
          const counted = countWords(draftHtml);
          setLiveWords(counted);
          reportedWords.current = counted;
          onWordsRef.current?.(counted);
        }
      })
      .catch(() => {
        /* ignore background working-draft probe errors */
      });
    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [chapter.id, chapter.status, editor]);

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
      const buffered = parseWorkingDraft(data.working_draft);
      if (data.working_draft_saved && buffered) {
        setWorkingDraft(buffered);
        if (typeof data.live_content === "string" || typeof data.live_title === "string") {
          setLiveSnapshot({
            title: typeof data.live_title === "string" ? data.live_title : liveSnapshot.title,
            content: typeof data.live_content === "string" ? data.live_content : liveSnapshot.content,
          });
        }
      } else {
        setWorkingDraft(null);
        setLiveSnapshot({ title: named, content: html });
        onSaved(savingId, modified.current, counted, named, html);
      }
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

  async function publishWorkingDraft() {
    if (!editor || editor.isDestroyed || draftBusy) return false;
    if (timer.current) {
      window.clearTimeout(timer.current);
      timer.current = null;
    }
    const html = editor.getHTML();
    const named = titleRef.current.trim() || "Untitled chapter";
    if (isEffectivelyEmptyHtml(html) && loadedHadBody.current) {
      onState("failed");
      onError?.("Cannot publish an empty chapter over existing text.");
      return false;
    }
    const savingId = chapterIdRef.current;
    setDraftBusy(true);
    onState("saving");
    try {
      const data = await postManager(
        boot,
        "hw_ad_chapter_publish_working_draft",
        {
          chapter_id: String(savingId),
          title: named,
          content: html,
        },
        "chapters",
      );
      if (savingId !== chapterIdRef.current) return false;
      const nextMod = String(data.modified_gmt || modified.current);
      const nextTitle = String(data.title || named);
      const nextHtml = String(data.content || html);
      modified.current = nextMod;
      window.localStorage.removeItem(draftKey(savingId));
      dirty.current = false;
      setWorkingDraft(null);
      setLiveSnapshot({ title: nextTitle, content: nextHtml });
      const counted = countWords(nextHtml);
      setLiveWords(counted);
      reportedWords.current = counted;
      onWordsRef.current?.(counted);
      onSaved(savingId, nextMod, counted, nextTitle, nextHtml);
      if (Array.isArray(data.links)) onLinks?.(data.links as StoryLink[]);
      onState("saved");
      onError?.("");
      return true;
    } catch (err) {
      onState("failed");
      onError?.(err instanceof Error && err.message ? err.message : "Could not update live chapter.");
      return false;
    } finally {
      setDraftBusy(false);
    }
  }

  async function discardWorkingDraft() {
    if (!editor || editor.isDestroyed || draftBusy) return false;
    if (timer.current) {
      window.clearTimeout(timer.current);
      timer.current = null;
    }
    const savingId = chapterIdRef.current;
    setDraftBusy(true);
    try {
      const data = await postManager(
        boot,
        "hw_ad_chapter_discard_working_draft",
        { chapter_id: String(savingId) },
        "chapters",
      );
      if (savingId !== chapterIdRef.current) return false;
      const liveTitle = String(data.title || liveSnapshot.title || chapter.title || "");
      const liveHtml = String(data.content || liveSnapshot.content || "<p></p>");
      const nextMod = String(data.modified_gmt || modified.current);
      modified.current = nextMod;
      window.localStorage.removeItem(draftKey(savingId));
      dirty.current = false;
      setWorkingDraft(null);
      setLiveSnapshot({ title: liveTitle, content: liveHtml });
      ready.current = false;
      editor.commands.setContent(liveHtml || "<p></p>", { emitUpdate: false });
      titleRef.current = liveTitle;
      setTitle(liveTitle);
      ready.current = true;
      const counted = countWords(liveHtml);
      setLiveWords(counted);
      reportedWords.current = counted;
      onWordsRef.current?.(counted);
      onSaved(savingId, nextMod, counted, liveTitle, liveHtml);
      onState("saved");
      onError?.("");
      return true;
    } catch (err) {
      onError?.(err instanceof Error && err.message ? err.message : "Could not discard draft changes.");
      return false;
    } finally {
      setDraftBusy(false);
    }
  }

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
    workingDraft,
    liveSnapshot,
    draftBusy,
    publishWorkingDraft,
    discardWorkingDraft,
  };
}
