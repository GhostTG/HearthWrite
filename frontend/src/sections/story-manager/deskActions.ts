import type { Dispatch } from "react";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "./api";
import { applyChapterFields, asEntity, asLinks, asNote, asPayload, asTree } from "./deskPatch";
import type { DeskAction, DeskFlags, DeskState } from "./deskState";
import { pickChapterId, tabFor } from "./deskState";
import { CHAPTER_NOTE_ROLE, countWords, flattenChapters, noteChapterId, noteTitle } from "./format";
import { chapterSlot, moveChapter, type Slot } from "./treeOps";
import type { ChapterRow, DeskMode, EntityRow, IndexCategory, NoteRow, StoryBrief } from "./types";
import type { MoveTarget } from "./StructureTree";

export type OpenChapterOptions = { keepMode?: boolean };
type IndexChange =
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
  saveChapterMeta: (id: number, summary: string, purpose?: string) => Promise<void>;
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

let mounted: DeskLive | null = null;

export function bindDesk(live: DeskLive | null) {
  mounted = live;
}

function getLive() {
  if (!mounted) throw new Error("Story Manager desk is not mounted.");
  return mounted;
}

type Runtime = {
  dispatch: Dispatch<DeskAction>;
};

function lastChapterKey(storyId: number) {
  return `hw-sm-last-chapter-${storyId}`;
}

function isConflict(err: unknown) {
  return err instanceof ManagerRequestError && (err.status === 409 || err.code === "conflict");
}

export function createDeskApi({ dispatch }: Runtime): DeskApi {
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

  async function reorder(tree = getLive().state.payload.tree) {
    const data = await postManager(getLive().boot, "hw_ad_chapter_reorder", {
      order: flattenChapters(tree).map((row) => String(row.id)),
    }, "chapters");
    return applyChapterFields(tree, data.chapters);
  }

  async function assign(id: number, slot: Slot) {
    await postManager(getLive().boot, "hw_ad_chapter_assign_structure", {
      chapter_id: String(id),
      volume_id: String(slot.volumeId),
      arc_id: String(slot.arcId),
    }, "chapters");
  }

  function goMode(next: DeskMode, extra?: Partial<Pick<DeskState, "entityId" | "railTab">>) {
    const live = getLive();
    const chapterId = next === "write" ? (live.state.chapterId || pickChapterId(live.state.payload, live.boot.storyId)) : live.state.chapterId;
    dispatch({
      type: "patch",
      patch: {
        mode: next,
        atlasDraft: null,
        utility: null,
        creating: null,
        entityId: null,
        previewHtml: "",
        ...(next === "write" ? { chapterId } : {}),
        ...(next === "map" || next === "timeline" ? { railTab: "codex" as const } : {}),
        ...extra,
        ...(live.phone ? { railCollapsed: true } : {}),
      },
    });
    if ((live.boot.shell || "embedded") === "focus" && next === "write" && chapterId && live.state.loadedChapter !== chapterId) {
      void openChapter(chapterId, { keepMode: true });
    }
  }

  async function openChapter(id: number, opts: OpenChapterOptions = {}) {
    const live = getLive();
    const embedded = (live.boot.shell || "embedded") !== "focus";
    if (embedded && !opts.keepMode && live.boot.focusEnabled !== false && (live.boot.focusUrl || live.state.payload.exits.focus)) {
      dispatch({
        type: "patch",
        patch: { mode: "write", chapterId: id, utility: null, creating: null, entityId: null, previewHtml: "" },
      });
      return;
    }
    const snap = live.state;
    dispatch({
      type: "patch",
      patch: {
        chapterId: id,
        previewHtml: "",
        saveError: "",
        ...(opts.keepMode ? {} : { mode: "write", utility: null, creating: null, entityId: null }),
      },
    });
    try {
      window.localStorage.setItem(lastChapterKey(getLive().boot.storyId), String(id));
    } catch {
      /* private mode; landing falls back to the most recent chapter */
    }
    if (snap.loadedChapter === id && snap.chapterHtml) return;
    dispatch({ type: "patch", patch: { chapterHtml: "", loadedChapter: null } });
    const data = await postManager(getLive().boot, "hw_ad_chapter_get", { chapter_id: String(id) }, "chapters");
    if (getLive().state.chapterId !== id) return;
    const html = String(data.content || "");
    dispatch({
      type: "patch",
      patch: { chapterHtml: html, loadedChapter: id },
    });
    dispatch({ type: "chapter", id, patch: { word_count: countWords(html) } });
  }

  async function openInitialChapter() {
    const chapterId = getLive().state.chapterId;
    if (!chapterId) return;
    await openChapter(chapterId, { keepMode: true });
  }

  async function moveChapterTo(id: number, target: MoveTarget) {
    const before = getLive().state.payload.tree;
    const next = moveChapter(before, id, target);
    if (!next) return;
    const from = chapterSlot(before, id);
    const to = chapterSlot(next, id);
    dispatch({ type: "tree", tree: next });
    try {
      if (to && (!from || from.volumeId !== to.volumeId || from.arcId !== to.arcId)) await assign(id, to);
      dispatch({ type: "tree", tree: await reorder(next) });
    } catch (err) {
      dispatch({ type: "tree", tree: before });
      throw err;
    }
  }

  async function addChapter(title: string, slot: Slot | null) {
    const snap = getLive().state;
    try {
      const data = await postManager(getLive().boot, "hw_ad_chapter_save", {
        chapter_id: "0",
        title,
        content: "<p></p>",
        status: "draft",
        autosave: "1",
      }, "chapters");
      const id = Number(data.chapter_id || 0);
      if (!id) return;
      const row: ChapterRow = { id, title, status: "draft" };
      const seeded = { ...snap.payload.tree, ungrouped: [...(snap.payload.tree.ungrouped || []), row] };
      const current = flattenChapters(snap.payload.tree).find((item) => item.id === snap.chapterId) || null;
      const moveTarget: MoveTarget | null = slot ? { slot } : current ? { afterId: current.id } : null;
      const placed = moveTarget ? moveChapter(seeded, id, moveTarget) || seeded : seeded;
      const landing = chapterSlot(placed, id);
      if (landing && (landing.volumeId || landing.arcId)) await assign(id, landing);
      dispatch({ type: "tree", tree: await reorder(placed) });
      await openChapter(id, { keepMode: snap.mode === "outline" });
    } catch (err) {
      try {
        await refresh();
      } catch {
        /* the thrown error is the one the caller shows */
      }
      throw err;
    }
  }

  async function addVolume(title: string) {
    const data = await postManager(getLive().boot, "hw_ad_volume_save", {
      volume_id: "0",
      title,
      number: String((getLive().state.payload.tree.volumes || []).length + 1),
      description: "",
    }, "chapters");
    if (!applyStructure(data)) await refresh();
  }

  async function addArc(volumeId: number, title: string) {
    const volume = (getLive().state.payload.tree.volumes || []).find((row) => row.id === volumeId);
    const data = await postManager(getLive().boot, "hw_ad_arc_save", {
      arc_id: "0",
      volume_id: String(volumeId),
      title,
      number: String(((volume?.arcs || []).length || 0) + 1),
      description: "",
    }, "chapters");
    if (!applyStructure(data)) await refresh();
  }

  async function renameGroup(kind: "volume" | "arc", id: number, title: string) {
    const snap = getLive().state;
    let data: Record<string, unknown> | null = null;
    for (const volume of snap.payload.tree.volumes || []) {
      if (kind === "volume" && volume.id === id) {
        data = await postManager(getLive().boot, "hw_ad_volume_save", {
          volume_id: String(id),
          title,
          number: String(volume.number || 1),
          description: volume.description || "",
        }, "chapters");
      }
      const arc = kind === "arc" ? (volume.arcs || []).find((row) => row.id === id) : undefined;
      if (arc) {
        data = await postManager(getLive().boot, "hw_ad_arc_save", {
          arc_id: String(id),
          volume_id: String(volume.id),
          title,
          number: String(arc.number || 1),
          description: arc.description || "",
        }, "chapters");
      }
    }
    if (!data || !applyStructure(data)) await refresh();
  }

  function openRecord(kind: string, id: number, known?: EntityRow) {
    const snap = getLive().state;
    const phoneRail = getLive().phone ? { railCollapsed: true } : {};
    if (kind === "chapter") {
      dispatch({ type: "patch", patch: { entityId: null, inspectorCollapsed: false, ...phoneRail } });
      void openChapter(id, { keepMode: true }).catch(fail);
      return;
    }
    if (kind === "note") {
      const home = noteChapterId(snap.payload.links, id);
      if (home) void openChapter(home, { keepMode: true }).catch(fail);
      dispatch({ type: "patch", patch: { notesFocusId: id, entityId: null, inspectorCollapsed: false, railTab: "codex", ...phoneRail } });
      return;
    }
    const row = known || snap.payload.entities.find((item) => item.id === id);
    dispatch({
      type: "patch",
      patch: {
        utility: null,
        creating: null,
        recordsTab: tabFor(row),
        railTab: "codex",
        entityId: id,
        inspectorCollapsed: false,
        ...phoneRail,
      },
    });
  }

  async function saveEntity(next: Partial<EntityRow> & { entity_type: string; name: string }, focus = true) {
    try {
      const data = await postManager(getLive().boot, "hw_story_manager_entity_save", {
        id: String(next.id || 0),
        entity_type: next.entity_type,
        name: next.name,
        summary: next.summary || "",
        body: next.body || "",
        status: next.status || "",
        parent_id: String(next.parent_id || 0),
        media_id: String(next.media_id || 0),
        sort_order: String(next.sort_order || 0),
        attrs: JSON.stringify(next.attrs || {}),
        ...(next.updated_at ? { base_updated_at: next.updated_at } : {}),
      });
      const saved = asEntity(data);
      if (!saved) return undefined;
      dispatch({ type: "entity", entity: saved });
      if (focus) openRecord(saved.entity_type, saved.id, saved);
      return saved;
    } catch (err) {
      await refreshAfterConflict(err);
      throw err;
    }
  }

  async function saveEntities(rows: Array<Partial<EntityRow> & { entity_type: string; name: string }>) {
    try {
      const data = await postManager(getLive().boot, "hw_story_manager_entity_batch_save", {
        entities: JSON.stringify(rows.map((row) => ({
          id: row.id || 0,
          entity_type: row.entity_type,
          name: row.name,
          summary: row.summary || "",
          body: row.body || "",
          status: row.status || "",
          parent_id: row.parent_id || 0,
          media_id: row.media_id || 0,
          sort_order: row.sort_order || 0,
          attrs: row.attrs || {},
          ...(row.updated_at ? { base_updated_at: row.updated_at } : {}),
        }))),
      });
      const list = Array.isArray(data.entities) ? data.entities as EntityRow[] : [];
      list.forEach((entity) => {
        if (entity && typeof entity.id === "number" && entity.id > 0) dispatch({ type: "entity", entity });
      });
      return list;
    } catch (err) {
      await refreshAfterConflict(err);
      throw err;
    }
  }

  async function deleteEntity(id: number) {
    const data = await postManager(getLive().boot, "hw_story_manager_entity_delete", { id: String(id) });
    const ids = Array.isArray(data.deleted_ids)
      ? data.deleted_ids.map((item) => Number(item)).filter((item) => item > 0)
      : [id];
    (ids.length ? ids : [id]).forEach((item) => dispatch({ type: "dropEntity", id: item }));
  }

  async function deleteWorldEntries(name: string) {
    const trimmed = name.trim();
    const rows = getLive().state.payload.entities.filter(
      (row) => row.entity_type === "world_entry" && (row.attrs.category || "") === trimmed,
    );
    if (!rows.length) {
      dispatch({ type: "patch", patch: { notice: `${trimmed} has no entries to delete.` } });
      return;
    }
    const noun = rows.length === 1 ? "entry" : "entries";
    if (!window.confirm(`Delete ${rows.length} ${noun} in ${trimmed}? The shelf stays. This cannot be undone.`)) return;
    for (const row of rows) {
      await postManager(getLive().boot, "hw_story_manager_entity_delete", { id: String(row.id) });
      dispatch({ type: "dropEntity", id: row.id });
    }
  }

  async function changeWorldCategory(name: string, op: "add" | "delete") {
    const trimmed = name.trim();
    if (!trimmed) return;
    const snap = getLive().state;
    if (op === "delete") {
      const count = snap.payload.entities.filter(
        (row) => row.entity_type === "world_entry" && (row.attrs.category || "") === trimmed,
      ).length;
      const prompt = count
        ? `Delete ${trimmed}? ${count} ${count === 1 ? "entry stays" : "entries stay"} in the story, without this category.`
        : `Delete ${trimmed}?`;
      if (!window.confirm(prompt)) return;
      dispatch({
        type: "categories",
        categories: snap.categories.filter((item) => item !== trimmed),
        worldCategory: snap.worldCategory === trimmed ? "" : snap.worldCategory,
      });
      dispatch({ type: "clearCategory", name: trimmed });
    } else {
      dispatch({
        type: "categories",
        categories: snap.categories.includes(trimmed) ? snap.categories : [...snap.categories, trimmed],
        worldCategory: trimmed,
      });
    }
    try {
      await postManager(getLive().boot, "hw_story_manager_world_category", { name: trimmed, op });
    } catch (err) {
      try {
        await refresh();
      } catch {
        /* show the original error */
      }
      throw err;
    }
  }

  async function addPlotForCharacter(name: string) {
    const entityId = getLive().state.entityId;
    const entity = getLive().state.payload.entities.find((item) => item.id === entityId);
    if (!entity) return;
    const saved = await saveEntity({ entity_type: "plot_thread", name, status: "open", summary: "" }, false);
    if (!saved?.id) return;
    const data = await postManager(getLive().boot, "hw_story_manager_link_set", {
      from_kind: "entity",
      from_id: String(entity.id),
      to_kind: "entity",
      to_id: String(saved.id),
      link_role: "plot",
    });
    takeLinks(data);
    dispatch({ type: "patch", patch: { notice: `Plot thread “${name}” is attached to ${entity.name}.` } });
  }

  async function changeIndexCategory(change: IndexChange) {
    const data = await postManager(getLive().boot, "hw_story_manager_index_category", change);
    if (!Array.isArray(data.categories)) throw new Error("The Index category response was incomplete.");
    dispatch({ type: "indexCategories", categories: data.categories });
  }

  async function saveChapterNote(next: Partial<NoteRow> & { title: string; body: string }, onChapterId?: number) {
    try {
      const data = await postManager(getLive().boot, "hw_story_manager_note_save", {
        id: String(next.id || 0),
        title: next.title,
        body: next.body,
        category: next.category || "general",
        note_state: next.note_state || "open",
        ...(next.id ? { base_updated_at: next.updated_at || "" } : {}),
      });
      const saved = asNote(data);
      if (saved) dispatch({ type: "note", note: saved });
      if (saved?.id && !next.id && onChapterId) {
        const linked = await postManager(getLive().boot, "hw_story_manager_link_set", {
          from_kind: "chapter",
          from_id: String(onChapterId),
          to_kind: "note",
          to_id: String(saved.id),
          link_role: CHAPTER_NOTE_ROLE,
        });
        takeLinks(linked);
      }
      return saved ?? undefined;
    } catch (err) {
      await refreshAfterConflict(err);
      throw err;
    }
  }

  async function saveChapterMeta(id: number, summary: string, purpose?: string) {
    const previous = flattenChapters(getLive().state.payload.tree).find((row) => row.id === id);
    dispatch({ type: "chapter", id, patch: { summary, ...(purpose === undefined ? {} : { purpose }) } });
    try {
      await postManager(getLive().boot, "hw_ad_chapter_save", {
        chapter_id: String(id),
        meta_only: "1",
        summary,
        ...(purpose === undefined ? {} : { purpose }),
      }, "chapters");
    } catch (err) {
      if (previous) dispatch({ type: "chapter", id, patch: { summary: previous.summary || "", purpose: previous.purpose || "" } });
      await refreshAfterConflict(err);
      throw err;
    }
  }

  async function linkPair(fromKind: string, fromId: number, toKind: string, toId: number, role: string) {
    const data = await postManager(getLive().boot, "hw_story_manager_link_set", {
      from_kind: fromKind,
      from_id: String(fromId),
      to_kind: toKind,
      to_id: String(toId),
      link_role: role,
    });
    takeLinks(data);
  }

  async function unlink(id: number) {
    const data = await postManager(getLive().boot, "hw_story_manager_link_unset", { id: String(id) });
    takeLinks(data);
  }

  async function captureSelection(name: string, type: "character" | "location") {
    const saved = await saveEntity({ entity_type: type, name, summary: "" }, true);
    const chapterId = getLive().state.chapterId;
    if (!saved?.id || !chapterId) return;
    await linkPair("chapter", chapterId, "entity", saved.id, "appears");
  }

  function deleteNote(row: NoteRow) {
    if (!window.confirm(`Delete “${noteTitle(row)}”?`)) return;
    void postManager(getLive().boot, "hw_story_manager_note_delete", { id: String(row.id) })
      .then(() => dispatch({ type: "dropNote", id: row.id }))
      .catch(fail);
  }

  function addNote() {
    if (!getLive().state.chapterId) return;
    dispatch({ type: "addNote", phone: getLive().phone });
  }

  function saveBrief(brief: { premise: string; promise: string; ending: string }) {
    void postManager(getLive().boot, "hw_story_manager_brief_save", brief)
      .then((data) => {
        const next = data.brief;
        if (next && typeof next === "object") {
          const row = next as { premise?: string; promise?: string; ending?: string };
          dispatch({
            type: "brief",
            brief: {
              premise: String(row.premise || ""),
              promise: String(row.promise || ""),
              ending: String(row.ending || ""),
            },
          });
        }
      })
      .catch(fail);
  }

  function release(body: Record<string, string>) {
    void postManager(getLive().boot, "hw_ad_chapter_release", body, "chapters").then((data) => {
      if (body.op === "cadence") {
        const count = Number(data.scheduled || 0);
        dispatch({
          type: "release",
          release: {
            every_days: Number(data.every_days || body.every_days || 0),
            time: String(data.time || body.time || ""),
          },
        });
        dispatch({ type: "tree", tree: applyChapterFields(getLive().state.payload.tree, data.chapters) });
        dispatch({
          type: "patch",
          patch: { notice: count > 0 ? `Scheduled ${count}.` : "None to schedule." },
        });
        return;
      }
      const id = Number(body.chapter_id || data.chapter_id || 0);
      if (!id) return;
      if (body.op === "clear") dispatch({ type: "chapter", id, patch: { status: "draft", scheduled: "" } });
      if (body.op === "set") {
        dispatch({ type: "chapter", id, patch: { status: "future", scheduled: String(data.scheduled || "") } });
      }
    }).catch(fail);
  }

  function replacePayload(data: Record<string, unknown>) {
    const next = asPayload(data);
    if (next) dispatch({ type: "payload", payload: next });
  }

  return {
    fail,
    refresh,
    goMode,
    openChapter,
    openInitialChapter,
    moveChapterTo,
    addChapter,
    addVolume,
    addArc,
    renameGroup,
    openRecord,
    saveEntity,
    saveEntities,
    deleteEntity,
    deleteWorldEntries,
    changeWorldCategory,
    changeIndexCategory,
    addPlotForCharacter,
    saveChapterNote,
    saveChapterMeta,
    linkPair,
    unlink,
    captureSelection,
    deleteNote,
    addNote,
    release,
    saveBrief,
    replacePayload,
    setLinks: takeLinks,
    rememberChapter: (row) => dispatch({ type: "seedChapter", row }),
    patchChapterRow: (id, row) => dispatch({ type: "chapter", id, patch: row }),
    patch,
  };
}
