import type { Dispatch } from "react";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "./api";
import { asLinks, asPayload, asTree } from "./deskPatch";
import type { DeskAction, DeskFlags, DeskState } from "./deskState";
import type { Slot } from "./treeOps";
import type { ChapterMetaExtras, ChapterRow, DeskMode, EntityRow, IndexCategory, NoteRow, StoryBrief } from "./types";
import type { MoveTarget } from "./StructureTree";

export type OpenChapterOptions = { keepMode?: boolean };
export type IndexChange =
  | { op: "add"; name: string; feature_type: IndexCategory["feature_type"] }
  | { op: "delete"; category_id: string }
  | { op: "include" | "exclude"; category_id: string; item_id: string };

export type DeskApi = {
  fail: (err: unknown) => void;
  refresh: () => Promise<void>;
  goMode: (next: DeskMode, extra?: Partial<Pick<DeskState, "entityId" | "railTab">>) => void;
  openChapter: (id: number, opts?: OpenChapterOptions) => Promise<void>;
  openInitialChapter: () => Promise<void>;
  moveChapterTo: (id: number, target: MoveTarget) => Promise<void>;
  addChapter: (title: string, slot: Slot | null) => Promise<void>;
  addVolume: (title: string) => Promise<void>;
  addArc: (volumeId: number, title: string) => Promise<void>;
  renameGroup: (kind: "volume" | "arc", id: number, title: string) => Promise<void>;
  openRecord: (kind: string, id: number, known?: EntityRow) => void;
  saveEntity: (next: Partial<EntityRow> & { entity_type: string; name: string }, focus?: boolean) => Promise<EntityRow | undefined>;
  saveEntities: (rows: Array<Partial<EntityRow> & { entity_type: string; name: string }>) => Promise<EntityRow[]>;
  deleteEntity: (id: number) => Promise<void>;
  deleteWorldEntries: (name: string) => Promise<void>;
  changeWorldCategory: (name: string, op: "add" | "delete") => Promise<void>;
  changeIndexCategory: (change: IndexChange) => Promise<void>;
  addPlotForCharacter: (name: string) => Promise<void>;
  saveChapterNote: (next: Partial<NoteRow> & { title: string; body: string }, onChapterId?: number) => Promise<NoteRow | undefined>;
  saveChapterMeta: (id: number, summary: string, purpose?: string, extras?: ChapterMetaExtras) => Promise<void>;
  linkPair: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => Promise<void>;
  unlink: (id: number) => Promise<void>;
  captureSelection: (name: string, type: "character" | "location") => Promise<void>;
  deleteNote: (row: NoteRow) => void;
  addNote: () => void;
  release: (body: Record<string, string>) => void;
  saveBrief: (brief: StoryBrief) => void;
  replacePayload: (data: Record<string, unknown>) => void;
  setLinks: (data: Record<string, unknown>) => void;
  rememberChapter: (row: ChapterRow) => void;
  patchChapterRow: (id: number, row: Partial<ChapterRow>) => void;
  patch: (patch: Partial<DeskFlags>) => void;
};

export type DeskLive = {
  state: DeskState;
  boot: StoryManagerBoot;
  phone: boolean;
};

const DESK_LIVE_KEY = Symbol.for("hw.storyManager.deskLive");

export function bindDesk(live: DeskLive | null) {
  (globalThis as Record<symbol, DeskLive | null | undefined>)[DESK_LIVE_KEY] = live;
}

export function getLive() {
  const mounted = (globalThis as Record<symbol, DeskLive | null | undefined>)[DESK_LIVE_KEY];
  if (!mounted) throw new Error("Story Manager desk is not mounted.");
  return mounted;
}

export type Runtime = {
  dispatch: Dispatch<DeskAction>;
};

export function lastChapterKey(storyId: number) {
  return `hw-sm-last-chapter-${storyId}`;
}

export function isConflict(err: unknown) {
  return err instanceof ManagerRequestError && (err.status === 409 || err.code === "conflict");
}

export type DeskCtx = {
  dispatch: Dispatch<DeskAction>;
  patch: (next: Partial<DeskFlags>) => void;
  fail: (err: unknown) => void;
  refresh: () => Promise<void>;
  refreshAfterConflict: (err: unknown) => Promise<void>;
  takeLinks: (data: Record<string, unknown>) => void;
  applyStructure: (data: Record<string, unknown>) => boolean;
};

export function createDeskCtx({ dispatch }: Runtime): DeskCtx {
  function patch(next: Partial<DeskFlags>) {
    dispatch({ type: "patch", patch: next });
  }

  function fail(err: unknown) {
    dispatch({
      type: "patch",
      patch: { notice: err instanceof Error && err.message ? err.message : "Something went wrong. Try again." },
    });
  }

  async function refresh() {
    const data = await postManager(getLive().boot, "hw_story_manager_bootstrap", {});
    const next = asPayload(data);
    if (next) dispatch({ type: "payload", payload: next });
  }

  async function refreshAfterConflict(err: unknown) {
    if (!isConflict(err)) return;
    try {
      await refresh();
    } catch {
      /* the caller still reports the conflict */
    }
  }

  function takeLinks(data: Record<string, unknown>) {
    const links = asLinks(data);
    if (links) dispatch({ type: "links", links });
  }

  function applyStructure(data: Record<string, unknown>) {
    const tree = asTree(data.structure);
    if (!tree) return false;
    dispatch({ type: "structure", tree });
    return true;
  }

  return { dispatch, patch, fail, refresh, refreshAfterConflict, takeLinks, applyStructure };
}
