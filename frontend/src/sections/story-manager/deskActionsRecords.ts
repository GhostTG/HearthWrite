import { postManager } from "./api";
import { asEntity, asNote, asPayload } from "./deskPatch";
import { tabFor } from "./deskState";
import { CHAPTER_NOTE_ROLE, noteChapterId, noteTitle } from "./format";
import type { EntityRow, NoteRow } from "./types";
import { getLive, type DeskCtx, type IndexChange, type OpenChapterOptions } from "./deskActionsCore";

/** Records, notes, links, world/index categories and story brief actions. */
export function createRecordActions(
  { dispatch, refresh, takeLinks, refreshAfterConflict, fail }: DeskCtx,
  openChapter: (id: number, opts?: OpenChapterOptions) => Promise<void>,
) {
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

  function replacePayload(data: Record<string, unknown>) {
    const next = asPayload(data);
    if (next) dispatch({ type: "payload", payload: next });
  }

  return {
    openRecord,
    saveEntity,
    saveEntities,
    deleteEntity,
    deleteWorldEntries,
    changeWorldCategory,
    changeIndexCategory,
    addPlotForCharacter,
    saveChapterNote,
    linkPair,
    unlink,
    captureSelection,
    deleteNote,
    addNote,
    saveBrief,
    replacePayload,
  };
}
