import {
  clearWorldCategory,
  insertChapter,
  keepChapterLinks,
  linksWithout,
  patchChapter,
  upsertById,
  withoutId,
} from "./deskPatch";
import { flattenChapters } from "./format";
import { parseDeskLocation, readPanes } from "./deskUrl";
import type { ChapterRow, CreateKind, DeskMode, EntityRow, NoteRow, SaveState, StoryBrief, StoryLink, StoryManagerPayload, StoryTree } from "./types";

export type Utility = "details" | "publishing" | "import" | null;
export type RecordsTab = "characters" | "locations" | "threads" | "world" | "outline";
export type RailTab = "manuscript" | "codex" | "boards";

export type DeskState = {
  payload: StoryManagerPayload;
  categories: string[];
  mode: DeskMode;
  utility: Utility;
  railCollapsed: boolean;
  inspectorCollapsed: boolean;
  railWidth: number;
  inspectorWidth: number;
  notesAddToken: number;
  notesFocusId: number | null;
  zen: boolean;
  chapterId: number | null;
  chapterHtml: string;
  loadedChapter: number | null;
  saveState: SaveState;
  saveError: string;
  notice: string;
  previewHtml: string;
  railTab: RailTab;
  recordsTab: RecordsTab;
  entityId: number | null;
  creating: CreateKind | null;
  worldCategory: string;
};

export type DeskFlags = Omit<DeskState, "payload" | "categories">;

export type DeskAction =
  | { type: "patch"; patch: Partial<DeskFlags> }
  | { type: "payload"; payload: StoryManagerPayload }
  | { type: "entity"; entity: EntityRow }
  | { type: "dropEntity"; id: number }
  | { type: "note"; note: NoteRow }
  | { type: "dropNote"; id: number }
  | { type: "links"; links: StoryLink[] }
  | { type: "tree"; tree: StoryTree }
  | { type: "structure"; tree: StoryTree }
  | { type: "chapter"; id: number; patch: Partial<ChapterRow> }
  | { type: "seedChapter"; row: ChapterRow }
  | { type: "categories"; categories: string[]; worldCategory: string }
  | { type: "clearCategory"; name: string }
  | { type: "release"; release: { every_days: number; time: string } }
  | { type: "brief"; brief: StoryBrief }
  | { type: "addNote"; phone: boolean };

export function tabFor(row: EntityRow | undefined): RecordsTab {
  if (row?.entity_type === "location") return "locations";
  if (row?.entity_type === "plot_thread") return "threads";
  if (row?.entity_type === "world_entry") return "world";
  if (row?.entity_type === "outline_item" || row?.entity_type === "outline_stage") return "outline";
  return "characters";
}

export function initDeskState(initial: StoryManagerPayload, phone: boolean, embedded = false): DeskState {
  const storyId = initial.story?.id || 0;
  const panes = readPanes(storyId, phone, embedded);
  const loc = typeof window === "undefined"
    ? { mode: "overview" as DeskMode, chapterId: null, entryId: null, modeExplicit: false, openCodex: false }
    : parseDeskLocation(window.location.search);
  const chapters = flattenChapters(initial.tree);
  const chapterOk = loc.chapterId != null && chapters.some((row) => row.id === loc.chapterId);
  const entry = loc.entryId != null ? initial.entities.find((row) => row.id === loc.entryId) : undefined;
  const mode = !loc.modeExplicit && !chapterOk ? "overview" : loc.mode;
  return {
    payload: initial,
    categories: initial.world_categories || [],
    mode,
    utility: null,
    ...panes,
    notesAddToken: 0,
    notesFocusId: null,
    zen: false,
    chapterId: chapterOk ? loc.chapterId : null,
    chapterHtml: "",
    loadedChapter: null,
    saveState: "saved",
    saveError: "",
    notice: "",
    previewHtml: "",
    railTab: loc.openCodex || mode === "map" ? "codex" : "manuscript",
    recordsTab: tabFor(entry),
    entityId: entry?.id ?? null,
    creating: null,
    worldCategory: "",
  };
}

function withPayload(state: DeskState, payload: StoryManagerPayload): DeskState {
  return { ...state, payload, categories: payload.world_categories || [] };
}

export function deskReducer(state: DeskState, action: DeskAction): DeskState {
  switch (action.type) {
    case "patch":
      return { ...state, ...action.patch };
    case "payload":
      return withPayload(state, action.payload);
    case "entity":
      return { ...state, payload: { ...state.payload, entities: upsertById(state.payload.entities, action.entity) } };
    case "dropEntity":
      return {
        ...state,
        entityId: state.entityId === action.id ? null : state.entityId,
        payload: {
          ...state.payload,
          entities: withoutId(state.payload.entities, action.id),
          links: linksWithout(state.payload.links, "entity", action.id),
        },
      };
    case "note":
      return { ...state, payload: { ...state.payload, notes: upsertById(state.payload.notes, action.note) } };
    case "dropNote":
      return {
        ...state,
        notesFocusId: state.notesFocusId === action.id ? null : state.notesFocusId,
        payload: {
          ...state.payload,
          notes: withoutId(state.payload.notes, action.id),
          links: linksWithout(state.payload.links, "note", action.id),
        },
      };
    case "links":
      return { ...state, payload: { ...state.payload, links: action.links } };
    case "tree":
      return { ...state, payload: { ...state.payload, tree: action.tree } };
    case "structure":
      return { ...state, payload: { ...state.payload, tree: keepChapterLinks(action.tree, state.payload.tree) } };
    case "chapter":
      return { ...state, payload: { ...state.payload, tree: patchChapter(state.payload.tree, action.id, action.patch) } };
    case "seedChapter":
      return { ...state, payload: { ...state.payload, tree: insertChapter(state.payload.tree, action.row) } };
    case "categories":
      return { ...state, categories: action.categories, worldCategory: action.worldCategory };
    case "clearCategory":
      return { ...state, payload: { ...state.payload, entities: clearWorldCategory(state.payload.entities, action.name) } };
    case "release":
      return { ...state, payload: { ...state.payload, release: action.release } };
    case "brief":
      return { ...state, payload: { ...state.payload, brief: action.brief } };
    case "addNote":
      return {
        ...state,
        notesFocusId: null,
        entityId: null,
        notesAddToken: state.notesAddToken + 1,
        inspectorCollapsed: false,
        railCollapsed: action.phone ? true : state.railCollapsed,
      };
    default:
      return state;
  }
}
