import type { Dispatch, SetStateAction } from "react";
import type { Editor } from "@tiptap/react";
import type { useDesk } from "./deskContext";
import type { ChapterRow, EntityRow, SaveState } from "./types";
import type { TemporalDraft } from "./views/atlas/temporal";

export function rememberSitePalette() {
  const raw = document.documentElement.getAttribute("data-hw-palette") || "";
  const site = raw === "light" || raw === "sepia" ? "light" : "dark";
  try {
    window.localStorage.setItem("hw:sitePalette", site);
  } catch {
    /* storage blocked */
  }
}

export function saveLabel(state: SaveState) {
  if (state === "saving") return "Saving…";
  if (state === "unsaved") return "Unsaved changes";
  if (state === "failed") return "Not saved";
  return "Saved";
}

function lastChapterKey(storyId: number) {
  return `hw-sm-last-chapter-${storyId}`;
}

export function readLastChapter(storyId: number) {
  try {
    return Number(window.localStorage.getItem(lastChapterKey(storyId)) || 0) || null;
  } catch {
    return null;
  }
}

export type DeskScope = Pick<ReturnType<typeof useDesk>, "boot" | "payload" | "mode" | "utility" | "chapterId" | "zen" | "chapterHtml" | "loadedChapter" | "saveState" | "previewHtml" | "notice" | "notesAddToken" | "notesFocusId" | "phone"> & {
  desk: ReturnType<typeof useDesk>;
  chapters: ChapterRow[];
  stages: EntityRow[];
  chapter: ChapterRow | null;
  entity: EntityRow | null;
  storyTitle: string;
  storyId: number;
  focusUrl: string;
  noChapters: boolean;
  restorePayload: { key: number; title: string; html: string } | null;
  setRestorePayload: Dispatch<SetStateAction<{ key: number; title: string; html: string } | null>>;
  scheduleEditId: number | null;
  setScheduleEditId: Dispatch<SetStateAction<number | null>>;
  isSplit: boolean;
  canSplit: boolean;
  toggleSplit: () => void;
  playhead: number;
  seek: (t: number) => void;
  enterFocus: () => void;
  temporalDraft: TemporalDraft | null;
  setTemporalDraft: Dispatch<SetStateAction<TemporalDraft | null>>;
  setPlaybackEpoch: Dispatch<SetStateAction<number>>;
  spatialMode: boolean;
  activeUtility: ReturnType<typeof useDesk>["utility"];
  writeTab: "chapter" | "reference" | "insights";
  setWriteTab: Dispatch<SetStateAction<"chapter" | "reference" | "insights">>;
  chapterEditor: Editor | null;
  setChapterEditor: Dispatch<SetStateAction<Editor | null>>;
  initialChapterHtml: string;
};
