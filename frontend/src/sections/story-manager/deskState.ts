import {
  clearWorldCategory,
  insertChapter,
  keepChapterLinks,
  linksWithout,
  patchChapter,
  upsertById,
  normalizePayload,
  withoutId,
} from "./deskPatch";
import { flattenChapters } from "./format";
import { parseDeskLocation, readPanes } from "./deskUrl";
import type { ChapterRow, CreateKind, DeskMode, EntityRow, IndexCategory, NoteRow, SaveState, StoryBrief, StoryLink, StoryManagerPayload, StoryTree } from "./types";

export type Utility = "details" | "publishing" | "import" | "export" | "library" | null;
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
  atlasMapId: number | null;
  atlasDraft: { parentId?: number; portalId?: number; locationId?: number } | null;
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
  | { type: "indexCategories"; categories: IndexCategory[] }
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

export function pickChapterId(payload: StoryManagerPayload, storyId: number): number | null {
  const chapters = flattenChapters(payload.tree);
  if (typeof window !== "undefined" && storyId > 0) {
    try {
      const saved = Number(window.localStorage.getItem(`hw-sm-last-chapter-${storyId}`) || 0);
      if (chapters.some((row) => row.id === saved)) return saved;
    } catch {
      /* private mode keeps the visit on the first chapter */
    }
  }
  const cont = payload.continue_chapter?.id || 0;
  if (cont && chapters.some((row) => row.id === cont)) return cont;
  return chapters[0]?.id ?? null;
}

export function initDeskState(rawInitial: StoryManagerPayload, phone: boolean, embedded = false): DeskState {
  const initial = normalizePayload(rawInitial);
  const storyId = initial.story?.id || 0;
  const panes = readPanes(storyId, phone, embedded);
  const loc = typeof window === "undefined"
    ? { mode: "overview" as DeskMode, chapterId: null, entryId: null, utility: null, modeExplicit: false, openCodex: false }
    : parseDeskLocation(window.location.search);
  const chapters = flattenChapters(initial.tree);
  const chapterOk = loc.chapterId != null && chapters.some((row) => row.id === loc.chapterId);
  const entry = loc.entryId != null ? initial.entities.find((row) => row.id === loc.entryId) : undefined;
  const mode: DeskMode = !loc.modeExplicit && !chapterOk ? "overview" : loc.mode;
  let chapterId = chapterOk ? loc.chapterId : null;
  if (!embedded && mode === "write" && !chapterId) chapterId = pickChapterId(initial, storyId);
  const noteParam = typeof window === "undefined" ? 0 : Number(new URLSearchParams(window.location.search).get("note") || 0);
  const noteId = initial.notes.some((row) => row.id === noteParam) ? noteParam : null;
  return {
    payload: initial,
    categories: initial.world_categories || [],
    mode,
    utility: loc.utility,
    ...panes,
    inspectorCollapsed: noteId ? false : panes.inspectorCollapsed,
    notesAddToken: 0,
    zen: false,
    chapterId,
    chapterHtml: "",
    loadedChapter: null,
    saveState: "saved",
    saveError: "",
    notice: "",
    previewHtml: "",
    railTab: loc.openCodex || mode === "map" || mode === "timeline" || noteId ? "codex" : "manuscript",
    recordsTab: tabFor(entry),
    entityId: entry?.id ?? null,
    atlasMapId: entry?.entity_type === "map" ? entry.id : entry?.entity_type === "map_marker" ? entry.parent_id : null,
    atlasDraft: null,
    notesFocusId: noteId,
    creating: null,
    worldCategory: "",
  };
}

function withPayload(state: DeskState, payload: StoryManagerPayload): DeskState {
  return { ...state, payload, categories: payload.world_categories || [] };
}

export function deskReducer(state: DeskState, action: DeskAction): DeskState {
  switch (action.type) {
    case "patch": {
      const patch = action.patch;
      let derivedAtlasMapId: number | null | undefined;
      let hasDerivedAtlas = false;
      if (patch.entityId != null) {
        const row = state.payload.entities.find(({ id }) => id === patch.entityId);
        if (row?.entity_type === "map") {
          derivedAtlasMapId = row.id;
          hasDerivedAtlas = true;
        } else if (row?.entity_type === "map_marker") {
          derivedAtlasMapId = row.parent_id;
          hasDerivedAtlas = true;
        }
      }
      let changed = false;
      for (const key of Object.keys(patch) as Array<keyof DeskFlags>) {
        if (!Object.is(state[key], patch[key])) {
          changed = true;
          break;
        }
      }
      if (!changed && (!hasDerivedAtlas || Object.is(state.atlasMapId, derivedAtlasMapId))) {
        return state;
      }
      const next = { ...state, ...patch };
      if (hasDerivedAtlas) {
        next.atlasMapId = derivedAtlasMapId ?? null;
      }
      return next;
    }
    case "payload":
      return withPayload(state, action.payload);
    case "entity":
      return { ...state, payload: { ...state.payload, entities: upsertById(state.payload.entities, action.entity) } };
    case "dropEntity":
      return {
        ...state,
        entityId: state.entityId === action.id ? null : state.entityId,
        atlasMapId: state.atlasMapId === action.id ? null : state.atlasMapId,
        payload: {
          ...state.payload,
          entities: withoutId(state.payload.entities, action.id).map((row) =>
            row.entity_type === "map" && row.parent_id === action.id ? { ...row, parent_id: 0 } : row),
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
    case "indexCategories":
      return { ...state, payload: { ...state.payload, index_categories: action.categories } };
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
