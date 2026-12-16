import { postManager } from "./api";
import { applyChapterFields } from "./deskPatch";
import { pickChapterId } from "./deskState";
import { countWords, flattenChapters } from "./format";
import { chapterSlot, moveChapter, type Slot } from "./treeOps";
import type { ChapterMetaExtras, ChapterRow, DeskMode } from "./types";
import type { MoveTarget } from "./StructureTree";
import type { DeskState } from "./deskState";
import { getLive, lastChapterKey, type DeskCtx, type OpenChapterOptions } from "./deskActionsCore";

/** Chapter, structure, scheduling and navigation actions. */
export function createChapterActions({ dispatch, refresh, applyStructure, refreshAfterConflict, fail }: DeskCtx) {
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
  async function saveChapterMeta(id: number, summary: string, purpose?: string, extras?: ChapterMetaExtras) {
    const previous = flattenChapters(getLive().state.payload.tree).find((row) => row.id === id);
    const extraPatch: ChapterMetaExtras = extras ? { ...extras } : {};
    dispatch({
      type: "chapter",
      id,
      patch: { summary, ...(purpose === undefined ? {} : { purpose }), ...extraPatch },
    });
    try {
      const body: Record<string, string> = {
        chapter_id: String(id),
        meta_only: "1",
        summary,
      };
      if (purpose !== undefined) body.purpose = purpose;
      if (extraPatch.pre_note !== undefined) body.pre_note = extraPatch.pre_note;
      if (extraPatch.post_note !== undefined) body.post_note = extraPatch.post_note;
      if (extraPatch.poll_question !== undefined) body.poll_question = extraPatch.poll_question;
      if (extraPatch.poll_options !== undefined) body.poll_options = extraPatch.poll_options;
      await postManager(getLive().boot, "hw_ad_chapter_save", body, "chapters");
    } catch (err) {
      if (previous) {
        dispatch({
          type: "chapter",
          id,
          patch: {
            summary: previous.summary || "",
            purpose: previous.purpose || "",
            pre_note: previous.pre_note || "",
            post_note: previous.post_note || "",
            poll_question: previous.poll_question || "",
            poll_options: previous.poll_options || "",
          },
        });
      }
      await refreshAfterConflict(err);
      throw err;
    }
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

  return {
    goMode,
    openChapter,
    openInitialChapter,
    moveChapterTo,
    addChapter,
    addVolume,
    addArc,
    renameGroup,
    saveChapterMeta,
    release,
  };
}
