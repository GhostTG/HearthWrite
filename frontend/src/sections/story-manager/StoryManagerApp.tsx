import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { StoryManagerBoot, StoryManagerShell } from "../../islands/story-manager/bootstrap";
import { ChapterEditor } from "./ChapterEditor";
import { NotesSheet } from "./NotesSheet";
import { StructureTree, type MoveTarget } from "./StructureTree";
import { postManager } from "./api";
import "./story-manager.css";
import { CHAPTER_NOTE_ROLE, chapterNoteIds, flattenChapters, noteChapterId, noteTitle } from "./format";
import { chapterSlot, moveChapter, type Slot } from "./treeOps";
import type { ChapterRow, CreateKind, DeskMode, EntityRow, IndexCategory, NoteRow, SaveState, StoryManagerPayload } from "./types";
import { DESK_MODES } from "./types";
import { Overview } from "./views/Overview";
import { SmCoach } from "./SmCoach";
import { CreatePanel } from "./views/CreatePanel";
import { DetailsView } from "./views/DetailsView";
import { ImportPanel } from "./views/ImportPanel";
import { EntityDetail, NoteDetail, WorldIndex } from "./views/Records";
import { IndexCategoryContents, IndexCategoryForm } from "./views/IndexCategories";
import { StoryMapView, markerAttrs, type MarkerDraft, type LinkTarget, type AxisTick } from "./views/StoryMapView";

type StoryManagerAppProps = {
  boot: StoryManagerBoot;
  initial: StoryManagerPayload;
};

type Utility = "details" | "publishing" | "import" | null;
type RecordsTab = "characters" | "locations" | "notes" | "threads" | "world" | "outline";

const PHONE_QUERY = "(max-width: 720px)";

function saveLabel(state: SaveState) {
  if (state === "saving") return "Saving…";
  if (state === "unsaved") return "Editing";
  if (state === "failed") return "Not saved";
  return "Saved";
}

function lastChapterKey(storyId: number) {
  return `hw-sm-last-chapter-${storyId}`;
}

function notePreview(body: string) {
  if (typeof DOMParser === "undefined") return "";
  const parsed = new DOMParser().parseFromString(body, "text/html");
  parsed.querySelectorAll("script, style").forEach((node) => node.remove());
  return (parsed.body.textContent || "").trim().slice(0, 140);
}

function usePhone() {
  const [phone, setPhone] = useState(() => typeof window !== "undefined" && window.matchMedia(PHONE_QUERY).matches);
  useEffect(() => {
    const query = window.matchMedia(PHONE_QUERY);
    const sync = () => setPhone(query.matches);
    query.addEventListener("change", sync);
    return () => query.removeEventListener("change", sync);
  }, []);
  return phone;
}

/** One sentence and one button. The button opens one field with one verb. */
function DeskEmpty({ sentence, verb, placeholder, onAdd }: { sentence: string; verb: string; placeholder: string; onAdd: (title: string) => Promise<void> }) {
  const [open, setOpen] = useState(false);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  return (
    <div className="hw-sm-desk-empty">
      <p>{sentence}</p>
      {open ? (
        <form
          className="hw-sm-tree-addform"
          onSubmit={(event) => {
            event.preventDefault();
            const title = value.trim();
            if (!title || busy) return;
            setBusy(true);
            void onAdd(title).finally(() => {
              setBusy(false);
              setOpen(false);
              setValue("");
            });
          }}
        >
          <input autoFocus value={value} placeholder={placeholder} aria-label={placeholder} onChange={(event) => setValue(event.target.value)} />
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !value.trim()}>{verb}</button>
        </form>
      ) : (
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setOpen(true)}>{verb}</button>
      )}
    </div>
  );
}

export function StoryManagerApp({ boot, initial }: StoryManagerAppProps) {
  const shell: StoryManagerShell = boot.shell || "embedded";
  const isFocusShell = shell === "focus";
  const focusEnabled = boot.focusEnabled !== false;
  const storyId = boot.storyId || initial.story?.id || 0;
  const focusUrl =
    boot.focusUrl ||
    initial.exits.focus ||
    (focusEnabled && storyId > 0 ? `/studio/write/?story_id=${storyId}` : "");
  const manageUrl = boot.manageUrl || initial.exits.manage || "";
  const phone = usePhone();

  const [payload, setPayload] = useState(initial);
  const [mode, setMode] = useState<DeskMode>("overview");
  const [utility, setUtility] = useState<Utility>(null);
  const [binderOpen, setBinderOpen] = useState(() => typeof window === "undefined" || !window.matchMedia(PHONE_QUERY).matches);
  const [notesOpen, setNotesOpen] = useState(false);
  const [notesAddToken, setNotesAddToken] = useState(0);
  const [notesFocusId, setNotesFocusId] = useState<number | null>(null);
  const [zen, setZen] = useState(false);
  const [chapterId, setChapterId] = useState<number | null>(null);
  const [chapterHtml, setChapterHtml] = useState("");
  const [loadedChapter, setLoadedChapter] = useState<number | null>(null);
  const [saveState, setSaveState] = useState<SaveState>("saved");
  const [saveError, setSaveError] = useState("");
  const [notice, setNotice] = useState("");
  const [previewHtml, setPreviewHtml] = useState("");
  const [recordsTab, setRecordsTab] = useState<RecordsTab>("characters");
  const [indexCategoryId, setIndexCategoryId] = useState<string | null>(null);
  const [entityId, setEntityId] = useState<number | null>(null);
  const [recordNoteId, setRecordNoteId] = useState<number | null>(null);
  const [creating, setCreating] = useState<CreateKind | null>(null);
  const [worldCategory, setWorldCategory] = useState("");
  const [categories, setCategories] = useState(initial.world_categories || []);
  const storyMenu = useRef<HTMLDetailsElement | null>(null);
  const wasPhone = useRef(phone);
  const landed = useRef(false);

  const chapters = useMemo(() => flattenChapters(payload.tree), [payload.tree]);
  const characters = payload.entities.filter((row) => row.entity_type === "character");
  const locations = payload.entities.filter((row) => row.entity_type === "location");
  const threads = payload.entities.filter((row) => row.entity_type === "plot_thread");
  const stages = payload.entities.filter((row) => row.entity_type === "outline_stage");
  const outlineItems = payload.entities
    .filter((row) => row.entity_type === "outline_item" || row.entity_type === "outline_stage")
    .slice()
    .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name));
  const worldEntries = payload.entities.filter((row) => row.entity_type === "world_entry");
  const chapter = chapters.find((row) => row.id === chapterId) || null;
  const entity = payload.entities.find((row) => row.id === entityId) || null;
  const recordNote = payload.notes.find((row) => row.id === recordNoteId) || null;
  const storyTitle = payload.story.title || "Untitled story";
  const chapterNoteCount = chapter ? chapterNoteIds(payload.links, chapter.id).size : 0;
  const noChapters = chapters.length === 0;

  async function refresh() {
    const data = await postManager(boot, "hw_story_manager_bootstrap", {});
    const next = data as unknown as StoryManagerPayload;
    setPayload(next);
    setCategories(next.world_categories || []);
    return next;
  }

  function fail(err: unknown) {
    setNotice(err instanceof Error && err.message ? err.message : "Something went wrong. Try again.");
  }

  useEffect(() => {
    if (!notice) return;
    const timer = window.setTimeout(() => setNotice(""), 6000);
    return () => window.clearTimeout(timer);
  }, [notice]);

  function closeStoryMenu() {
    if (storyMenu.current) storyMenu.current.open = false;
  }

  function closePhoneSheets() {
    if (phone) setBinderOpen(false);
  }

  function goMode(next: DeskMode) {
    setMode(next);
    setUtility(null);
    setCreating(null);
    setEntityId(null);
    setRecordNoteId(null);
    setIndexCategoryId(null);
    setPreviewHtml("");
    if (next !== "write") setNotesOpen(false);
    if (phone) setBinderOpen(false);
  }

  async function openChapter(id: number, opts: { keepMode?: boolean } = {}) {
    setChapterId(id);
    if (!opts.keepMode) {
      setMode("write");
      setUtility(null);
      setCreating(null);
      setEntityId(null);
    }
    setPreviewHtml("");
    setSaveError("");
    try {
      window.localStorage.setItem(lastChapterKey(storyId), String(id));
    } catch {
      /* private mode; landing falls back to the most recent chapter */
    }
    if (loadedChapter === id && chapterHtml) return;
    setChapterHtml("");
    setLoadedChapter(null);
    const data = await postManager(boot, "hw_ad_chapter_get", { chapter_id: String(id) }, "chapters");
    setChapterHtml(String(data.content || ""));
    setLoadedChapter(id);
  }

  // Bare story open lands on Overview. Deep links with chapter_id open that chapter in Write.
  useEffect(() => {
    if (landed.current) return;
    landed.current = true;
    let deep = 0;
    try {
      deep = Number(new URLSearchParams(window.location.search).get("chapter_id") || 0);
    } catch {
      deep = 0;
    }
    if (deep > 0 && chapters.some((row) => row.id === deep)) {
      void openChapter(deep).catch(fail);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const exitZen = useCallback(() => setZen(false), []);

  // Crossing into phone width turns the binder column into a closed sheet.
  useEffect(() => {
    if (phone && !wasPhone.current) setBinderOpen(false);
    wasPhone.current = phone;
  }, [phone]);

  // The Story menu closes on any click outside it.
  useEffect(() => {
    const onDown = (event: PointerEvent) => {
      const menu = storyMenu.current;
      if (menu?.open && event.target instanceof Node && !menu.contains(event.target)) menu.open = false;
    };
    document.addEventListener("pointerdown", onDown);
    return () => document.removeEventListener("pointerdown", onDown);
  }, []);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || event.defaultPrevented) return;
      if (notesOpen) setNotesOpen(false);
      else if (phone && binderOpen) setBinderOpen(false);
      else if (zen) exitZen();
      else return;
      event.preventDefault();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [notesOpen, phone, binderOpen, zen, exitZen]);

  async function reorder(tree = payload.tree) {
    await postManager(boot, "hw_ad_chapter_reorder", { order: flattenChapters(tree).map((row) => String(row.id)) }, "chapters");
  }

  async function assign(id: number, slot: Slot) {
    await postManager(boot, "hw_ad_chapter_assign_structure", {
      chapter_id: String(id),
      volume_id: String(slot.volumeId),
      arc_id: String(slot.arcId),
    }, "chapters");
  }

  /** Drag or Alt+Arrow in the binder. Optimistic, so the row lands where it was dropped. */
  async function moveChapterTo(id: number, target: MoveTarget) {
    const before = payload.tree;
    const next = moveChapter(before, id, target);
    if (!next) return;
    const from = chapterSlot(before, id);
    const to = chapterSlot(next, id);
    setPayload((current) => ({ ...current, tree: next }));
    try {
      if (to && (!from || from.volumeId !== to.volumeId || from.arcId !== to.arcId)) await assign(id, to);
      await reorder(next);
      await refresh();
    } catch (err) {
      setPayload((current) => ({ ...current, tree: before }));
      fail(err);
    }
  }

  async function addChapter(title: string, slot: Slot | null) {
    const data = await postManager(
      boot,
      "hw_ad_chapter_save",
      { chapter_id: "0", title, content: "<p></p>", status: "draft", autosave: "1" },
      "chapters",
    );
    const id = Number(data.chapter_id || 0);
    if (!id) return;
    const row: ChapterRow = { id, title, status: "draft" };
    const seeded = { ...payload.tree, ungrouped: [...(payload.tree.ungrouped || []), row] };
    // Binder add goes right after the chapter you are on; Outline add goes where you clicked.
    const target: MoveTarget | null = slot
      ? { slot }
      : chapter
        ? { afterId: chapter.id }
        : null;
    const placed = target ? moveChapter(seeded, id, target) || seeded : seeded;
    const landing = chapterSlot(placed, id);
    if (landing && (landing.volumeId || landing.arcId)) await assign(id, landing);
    await reorder(placed);
    await refresh();
    await openChapter(id, { keepMode: mode === "outline" });
  }

  async function addVolume(title: string) {
    await postManager(boot, "hw_ad_volume_save", {
      volume_id: "0",
      title,
      number: String((payload.tree.volumes || []).length + 1),
      description: "",
    }, "chapters");
    await refresh();
  }

  async function addArc(volumeId: number, title: string) {
    const volume = (payload.tree.volumes || []).find((row) => row.id === volumeId);
    await postManager(boot, "hw_ad_arc_save", {
      arc_id: "0",
      volume_id: String(volumeId),
      title,
      number: String(((volume?.arcs || []).length || 0) + 1),
      description: "",
    }, "chapters");
    await refresh();
  }

  async function renameGroup(kind: "volume" | "arc", id: number, title: string) {
    for (const volume of payload.tree.volumes || []) {
      if (kind === "volume" && volume.id === id) {
        await postManager(boot, "hw_ad_volume_save", {
          volume_id: String(id),
          title,
          number: String(volume.number || 1),
          description: volume.description || "",
        }, "chapters");
      }
      const arc = kind === "arc" ? (volume.arcs || []).find((row) => row.id === id) : undefined;
      if (arc) {
        await postManager(boot, "hw_ad_arc_save", {
          arc_id: String(id),
          volume_id: String(volume.id),
          title,
          number: String(arc.number || 1),
          description: arc.description || "",
        }, "chapters");
      }
    }
    await refresh();
  }


  function openRecord(kind: string, id: number) {
    if (kind === "chapter") {
      void openChapter(id).catch(fail);
      return;
    }
    if (kind === "note") {
      const home = noteChapterId(payload.links, id);
      if (home) void openChapter(home).catch(fail);
      else setMode("write");
      setNotesFocusId(id);
      setNotesOpen(true);
      return;
    }
    const row = payload.entities.find((item) => item.id === id);
    if (row?.entity_type === "timeline_event") {
      // Markers belong to the timeline; their sheet is already open on the canvas.
      setMode("timeline");
      return;
    }
    setMode("records");
    setUtility(null);
    setCreating(null);
    setRecordNoteId(null);
    setIndexCategoryId(null);
    if (row) {
      setRecordsTab(
        row.entity_type === "location" ? "locations"
          : row.entity_type === "plot_thread" ? "threads"
            : row.entity_type === "world_entry" ? "world"
              : row.entity_type === "outline_item" || row.entity_type === "outline_stage" ? "outline"
                : "characters",
      );
    }
    setEntityId(id);
  }

  async function saveEntity(next: Partial<EntityRow> & { entity_type: string; name: string }, focus = true) {
    const data = await postManager(boot, "hw_story_manager_entity_save", {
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
    const saved = data.entity as EntityRow | undefined;
    await refresh();
    if (focus && saved?.id) openRecord(saved.entity_type, saved.id);
    return saved;
  }

  async function deleteWorldEntries(name: string) {
    const trimmed = name.trim();
    const rows = worldEntries.filter((row) => (row.attrs.category || "") === trimmed);
    if (!rows.length) {
      setNotice(`${trimmed} has no entries to delete.`);
      return;
    }
    const noun = rows.length === 1 ? "entry" : "entries";
    if (!window.confirm(`Delete ${rows.length} ${noun} in ${trimmed}? The shelf stays. This cannot be undone.`)) return;
    for (const row of rows) {
      await postManager(boot, "hw_story_manager_entity_delete", { id: String(row.id) });
    }
    await refresh();
  }

  async function changeWorldCategory(name: string, op: "add" | "delete") {
    const trimmed = name.trim();
    if (!trimmed) return;
    if (op === "delete") {
      const count = worldEntries.filter((row) => (row.attrs.category || "") === trimmed).length;
      const prompt = count
        ? `Delete ${trimmed}? ${count} ${count === 1 ? "entry stays" : "entries stay"} in the story, without this category.`
        : `Delete ${trimmed}?`;
      if (!window.confirm(prompt)) return;
      setCategories((current) => current.filter((item) => item !== trimmed));
      if (worldCategory === trimmed) setWorldCategory("");
    } else {
      setCategories((current) => (current.includes(trimmed) ? current : [...current, trimmed]));
      setWorldCategory(trimmed);
    }

    await postManager(boot, "hw_story_manager_world_category", { name: trimmed, op });
    await refresh();
  }

  async function changeIndexCategory(fields: Record<string, string>) {
    try {
      const data = await postManager(boot, "hw_story_manager_index_category", fields);
      const next = data.categories as IndexCategory[];
      setPayload((current) => ({ ...current, index_categories: next }));
      return next;
    } catch (error) {
      fail(error);
      throw error;
    }
  }

  async function addPlotForCharacter(name: string) {
    if (!entity) return;
    const saved = await saveEntity({ entity_type: "plot_thread", name, status: "open", summary: "" }, false);
    if (!saved?.id) return;
    await postManager(boot, "hw_story_manager_link_set", {
      from_kind: "entity",
      from_id: String(entity.id),
      to_kind: "entity",
      to_id: String(saved.id),
      link_role: "plot",
    });
    await refresh();
    setNotice(`Plot thread “${name}” is attached to ${entity.name}.`);
  }

  /** Save a note, optionally linking a new note to a chapter. */
  async function saveChapterNote(next: Partial<NoteRow> & { title: string; body: string }, onChapterId: number | null) {
    const data = await postManager(boot, "hw_story_manager_note_save", {
      id: String(next.id || 0),
      title: next.title,
      body: next.body,
      category: next.category || "general",
      note_state: next.note_state || "open",
      ...(next.id ? { base_updated_at: next.updated_at || "" } : {}),
    });
    const saved = data.note as NoteRow | undefined;
    if (saved?.id && !next.id && onChapterId) {
      await postManager(boot, "hw_story_manager_link_set", {
        from_kind: "chapter",
        from_id: String(onChapterId),
        to_kind: "note",
        to_id: String(saved.id),
        link_role: CHAPTER_NOTE_ROLE,
      });
    }
    await refresh();
    return saved;
  }

  function deleteNote(row: NoteRow) {
    if (!window.confirm(`Delete “${noteTitle(row)}”?`)) return;
    void postManager(boot, "hw_story_manager_note_delete", { id: String(row.id) })
      .then(() => refresh())
      .catch(fail);
  }

  function addNote() {
    if (!chapter) return;
    setNotesFocusId(null);
    setNotesAddToken((token) => token + 1);
    setNotesOpen(true);
    if (phone) setBinderOpen(false);
  }


  function release(body: Record<string, string>) {
    void postManager(boot, "hw_ad_chapter_release", body, "chapters").then(() => refresh()).catch(fail);
  }

  // ---------- center surfaces ----------

  const writeSurface = noChapters ? (
    <DeskEmpty sentence="No chapters yet." verb="Add chapter" placeholder="Chapter title" onAdd={(title) => addChapter(title, null).catch(fail)} />
  ) : !chapterId ? (
    <div className="hw-sm-desk-empty">
      <p>Pick a chapter from Overview or the binder to write.</p>
      <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => goMode("overview")}>Back to Overview</button>
    </div>
  ) : !chapter || loadedChapter !== chapter.id ? (
    <p className="hw-sm-page-loading" role="status">Opening the chapter…</p>
  ) : previewHtml ? (
    <div className="hw-sm-page-preview">
      <button type="button" className="hw-sm-textbtn" onClick={() => setPreviewHtml("")}>Back to editing</button>
      <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: previewHtml }} />
    </div>
  ) : (
    <ChapterEditor
      key={chapter.id}
      boot={boot}
      chapter={chapter}
      content={chapterHtml}
      onState={setSaveState}
      onError={setSaveError}
      onSaved={(id, modifiedGmt, _wordCount, title, html) => {
        setChapterHtml(html);
        setPayload((prev) => {
          const patchChapter = (row: ChapterRow): ChapterRow =>
            row.id === id ? { ...row, title, modified_gmt: modifiedGmt } : row;
          return {
            ...prev,
            tree: {
              volumes: (prev.tree.volumes || []).map((volume) => ({
                ...volume,
                arcs: (volume.arcs || []).map((arc) => ({
                  ...arc,
                  chapters: (arc.chapters || []).map(patchChapter),
                })),
                volume_only: (volume.volume_only || []).map(patchChapter),
              })),
              ungrouped: (prev.tree.ungrouped || []).map(patchChapter),
            },
          };
        });
      }}
      onCapture={(name, type) => void saveEntity({ entity_type: type, name }).catch(fail)}
      onPreview={() => {
        void postManager(boot, "hw_story_manager_preview", { chapter_id: String(chapter.id) })
          .then((data) => setPreviewHtml(String(data.html || "")))
          .catch(fail);
      }}
    />
  );

  const outlineSurface = (
      <StructureTree
        tree={payload.tree}
        variant="outline"
        currentId={chapterId}
        onOpen={(id) => void openChapter(id).catch(fail)}
        onMove={(id, target) => void moveChapterTo(id, target)}
        onAddChapter={(title, slot) => addChapter(title, slot).catch(fail)}
        onAddVolume={(title) => addVolume(title).catch(fail)}
        onAddArc={(volumeId, title) => addArc(volumeId, title).catch(fail)}
        onRename={(kind, id, title) => renameGroup(kind, id, title).catch(fail)}
      />
    );

  const timelineSurface = (
    <StoryMapView
      canvasOnly
      chapters={chapters}
      entities={payload.entities}
      notes={payload.notes}
      links={payload.links}
      mode="timeline"
      onMode={() => undefined}
      onOpen={openRecord}
      onSaveMarker={(marker: MarkerDraft) => {
        void saveEntity({
          id: marker.id,
          entity_type: "timeline_event",
          name: marker.name,
          summary: marker.summary,
          body: marker.body || "",
          sort_order: marker.sort_order,
          updated_at: marker.updated_at,
          attrs: markerAttrs(marker),
        }, false).catch(fail);
      }}
      onLinkMarker={(markerId: number, target: LinkTarget, role = "timeline") => {
        void postManager(boot, "hw_story_manager_link_set", {
          from_kind: "entity",
          from_id: String(markerId),
          to_kind: target.kind === "entity" ? "entity" : target.kind,
          to_id: String(target.id),
          link_role: role,
        }).then(() => refresh()).catch(fail);
      }}
      onUnlink={(linkId: number) => {
        void postManager(boot, "hw_story_manager_link_unset", { id: String(linkId) }).then(() => refresh()).catch(fail);
      }}
      onMigrateMarkers={(markers: MarkerDraft[]) => {
        void (async () => {
          for (const marker of markers) {
            await saveEntity({
              id: marker.id,
              entity_type: "timeline_event",
              name: marker.name,
              summary: marker.summary,
              body: marker.body || "",
              sort_order: marker.sort_order,
              updated_at: marker.updated_at,
              attrs: markerAttrs(marker),
            }, false);
          }
        })().catch(fail);
      }}
      onSaveAxisTicks={(ticks: AxisTick[], existingId?: number) => {
        const existing = payload.entities.find((row) => row.id === existingId);
        void saveEntity({
          id: existingId,
          entity_type: "timeline_event",
          name: "Axis scale",
          summary: "Story-relative axis scale labels",
          body: "",
          sort_order: 0,
          updated_at: existing?.updated_at,
          attrs: { kind: "axis_scale", ticks: JSON.stringify(ticks) },
        }, false).catch(fail);
      }}
    />
  );

  const recordTabs: { id: RecordsTab; label: string; rows: EntityRow[]; create: CreateKind; noun: string; empty: string }[] = [
    { id: "characters", label: "Characters", rows: characters, create: "character", noun: "character", empty: "No characters yet." },
    { id: "locations", label: "Places", rows: locations, create: "location", noun: "place", empty: "No places yet." },
    { id: "notes", label: "Notes", rows: [], create: "note", noun: "note", empty: "No notes yet." },
    { id: "threads", label: "Threads", rows: threads, create: "plot_thread", noun: "thread", empty: "No plot threads yet." },
    { id: "world", label: "World", rows: worldEntries, create: "world_entry", noun: "world entry", empty: "No world entries yet." },
  ];
  // Outline items are older records; list them only where they already exist.
  if (outlineItems.length) {
    recordTabs.push({ id: "outline", label: "Outline notes", rows: outlineItems, create: "outline_item", noun: "outline note", empty: "No outline notes." });
  }
  const activeTab = recordTabs.find((tab) => tab.id === recordsTab) || recordTabs[0];
  const indexCategories = payload.index_categories || [];
  const activeCategory = indexCategories.find((category) => category.id === indexCategoryId);

  const recordsSurface = creating ? (
    <CreatePanel
      kind={creating}
      chapters={chapters}
      stages={stages}
      categories={worldCategory ? [worldCategory, ...categories.filter((name) => name !== worldCategory)] : categories}
      onCancel={() => setCreating(null)}
      onChapter={(title) => void addChapter(title, null).catch(fail)}
      onEntity={(fields) => void (async () => {
        const category = activeCategory?.feature_type === fields.entity_type ? activeCategory : undefined;
        const saved = await saveEntity(fields, !category);
        setCreating(null);
        if (saved && category) {
          await changeIndexCategory({ op: "include", category_id: category.id, item_id: String(saved.id) });
          setEntityId(saved.id);
        }
      })().catch(fail)}
      onNote={(title, body) => {
        void (async () => {
          const saved = await saveChapterNote({ title, body }, null);
          setCreating(null);
          if (saved && activeCategory?.feature_type === "note") {
            await changeIndexCategory({ op: "include", category_id: activeCategory.id, item_id: String(saved.id) });
            setRecordNoteId(saved.id);
          }
        })().catch(fail);
      }}
    />
  ) : recordNote ? (
    <NoteDetail
      key={recordNote.id}
      note={recordNote}
      onBack={() => setRecordNoteId(null)}
      onSave={async (next) => {
        try {
          await saveChapterNote(next, null);
        } catch (err) {
          fail(err);
          throw err;
        }
      }}
      onDelete={() => {
        if (!window.confirm(`Delete “${noteTitle(recordNote)}”?`)) return;
        void postManager(boot, "hw_story_manager_note_delete", { id: String(recordNote.id) })
          .then(() => refresh())
          .then(() => setRecordNoteId(null))
          .catch(fail);
      }}
    />
  ) : entity ? (
    <EntityDetail
      entity={entity}
      chapters={chapters}
      entities={payload.entities}
      notes={payload.notes}
      links={payload.links}
      stages={stages}
      onBack={() => setEntityId(null)}
      onOpen={openRecord}
      onSave={(next) => void saveEntity(next, !activeCategory).catch(fail)}
      onDelete={() => {
        if (!window.confirm(`Delete “${entity.name}”?`)) return;
        void postManager(boot, "hw_story_manager_entity_delete", { id: String(entity.id) })
          .then(() => refresh())
          .then(() => setEntityId(null))
          .catch(fail);
      }}
      onLink={(toKind, toId, role) => {
        const fromIsChapter = toKind === "chapter";
        void postManager(boot, "hw_story_manager_link_set", {
          from_kind: fromIsChapter ? "chapter" : "entity",
          from_id: String(fromIsChapter ? toId : entity.id),
          to_kind: fromIsChapter ? "entity" : toKind,
          to_id: String(fromIsChapter ? entity.id : toId),
          link_role: role,
        }).then(() => refresh()).catch(fail);
      }}
      onUnlink={(id) => {
        void postManager(boot, "hw_story_manager_link_unset", { id: String(id) }).then(() => refresh()).catch(fail);
      }}
      onUpload={(file, draft) => {
        void postManager(boot, "hw_story_manager_media_upload", { file })
          .then((data) => saveEntity({ ...draft, media_id: Number(data.media_id || 0) }, !activeCategory))
          .catch(fail);
      }}
      onAddPlot={(name) => void addPlotForCharacter(name).catch(fail)}
      onConvert={() => {
        void (async () => {
          const data = await postManager(boot, "hw_ad_chapter_save", {
            chapter_id: "0",
            title: entity.name,
            content: entity.summary ? `<p>${entity.summary.replace(/[<>]/g, "")}</p>` : "<p></p>",
            status: "draft",
            autosave: "1",
          }, "chapters");
          const id = Number(data.chapter_id || 0);
          if (id) {
            await postManager(boot, "hw_story_manager_link_set", {
              from_kind: "entity",
              from_id: String(entity.id),
              to_kind: "chapter",
              to_id: String(id),
              link_role: "drafted",
            });
            await refresh();
            await openChapter(id);
          }
        })().catch(fail);
      }}
    />
  ) : (
    <section className="hw-sm-desk-records" aria-label="Index">
      <div className="hw-sm-records-tabs" role="tablist" aria-label="Index category">
        {recordTabs.map((tab) => (
          <button
            key={tab.id}
            type="button"
            role="tab"
            aria-selected={!activeCategory && activeTab.id === tab.id}
            className={!activeCategory && activeTab.id === tab.id ? "is-active" : ""}
            onClick={() => { setIndexCategoryId(null); setRecordsTab(tab.id); }}
          >
            {tab.label}
          </button>
        ))}
        {indexCategories.map((category) => (
          <button key={category.id} type="button" role="tab" aria-selected={activeCategory?.id === category.id}
            className={activeCategory?.id === category.id ? "is-active" : ""} onClick={() => setIndexCategoryId(category.id)}>
            {category.name}
          </button>
        ))}
      </div>
      <IndexCategoryForm onAdd={async (name, type) => {
        const next = await changeIndexCategory({ op: "add", name, feature_type: type });
        setIndexCategoryId(next[next.length - 1].id);
      }} />
      {activeCategory ? (
        <IndexCategoryContents
          key={activeCategory.id}
          category={activeCategory}
          items={activeCategory.feature_type === "note"
            ? payload.notes.map((row) => ({ id: row.id, title: noteTitle(row), description: notePreview(row.body) }))
            : payload.entities.filter((row) => row.entity_type === activeCategory.feature_type)
              .map((row) => ({ id: row.id, title: row.name || "Untitled", description: row.summary }))}
          onOpen={(id) => activeCategory.feature_type === "note" ? setRecordNoteId(id) : setEntityId(id)}
          onCreate={() => setCreating(activeCategory.feature_type)}
          onMembership={async (id, include) => {
            await changeIndexCategory({ op: include ? "include" : "exclude", category_id: activeCategory.id, item_id: String(id) });
          }}
          onDelete={async () => {
            await changeIndexCategory({ op: "delete", category_id: activeCategory.id });
            setIndexCategoryId(null);
          }}
        />
      ) : activeTab.id === "world" ? (
        <WorldIndex
          categories={categories}
          entries={worldEntries}
          category={worldCategory}
          onCategory={setWorldCategory}
          onOpen={(id) => openRecord("world_entry", id)}
          onCreate={() => setCreating("world_entry")}
          onCustom={(name) => void changeWorldCategory(name, "add").catch(fail)}
          onDelete={(name) => void changeWorldCategory(name, "delete").catch(fail)}
          onDeleteEntries={(name) => void deleteWorldEntries(name).catch(fail)}
        />
      ) : activeTab.id === "notes" ? (
        <>
          {payload.notes.length === 0 ? <p className="hw-sm-meta">No notes yet.</p> : (
            <ul className="hw-sm-records-list">
              {payload.notes.map((row) => (
                <li key={row.id}>
                  <button type="button" onClick={() => setRecordNoteId(row.id)}>
                    <strong>{noteTitle(row)}</strong>
                    <span>{notePreview(row.body)}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
          <button type="button" className="hw-sm-btn hw-sm-btn--primary hw-sm-records-add" onClick={() => setCreating("note")}>Add note</button>
        </>
      ) : activeTab.rows.length === 0 ? (
        <div className="hw-sm-desk-empty">
          <p>{activeTab.empty}</p>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setCreating(activeTab.create)}>Add {activeTab.noun}</button>
        </div>
      ) : (
        <>
          <ul className="hw-sm-records-list">
            {activeTab.rows.map((row) => (
              <li key={row.id}>
                <button type="button" onClick={() => setEntityId(row.id)}>
                  <strong>{row.name || "Untitled"}</strong>
                  <span>{row.summary || row.attrs?.role || row.attrs?.kind || row.status || ""}</span>
                </button>
              </li>
            ))}
          </ul>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary hw-sm-records-add" onClick={() => setCreating(activeTab.create)}>
            Add {activeTab.noun}
          </button>
        </>
      )}
    </section>
  );

  const utilitySurface =
    utility === "details" ? (
      <DetailsView
        details={payload.details}
        publicUrl={payload.exits.public}
        onSave={(fields) => {
          const body: Record<string, string | string[] | File> = {
            title: fields.title,
            synopsis: fields.synopsis,
            story_status: fields.storyStatus,
            content_rating: fields.contentRating,
            content_warnings: fields.warnings,
            genre_ids: fields.genreIds.map(String),
            tag_ids: fields.tagIds.map(String),
            publication: fields.publication,
            confirm_publication: fields.confirmPublication ? "1" : "0",
            remove_cover: fields.removeCover ? "1" : "0",
          };
          if (fields.cover) body.cover = fields.cover;
          void postManager(boot, "hw_story_manager_details_save", body)
            .then((data) => {
              setPayload(data as unknown as StoryManagerPayload);
              setNotice("Story details saved.");
            })
            .catch(fail);
        }}
      />
    ) : utility === "import" ? (
      <ImportPanel
        boot={boot}
        onClose={() => setUtility(null)}
        onDone={async () => {
          await refresh();
          setUtility(null);
        }}
      />
    ) : utility === "publishing" ? (
      <PublishingCadence
        release={payload.release}
        onCadence={(everyDays, time) => release({ op: "cadence", every_days: String(everyDays), time })}
        onBackToOverview={() => {
          setUtility(null);
          setMode("overview");
        }}
      />
    ) : null;

  let lastChapterId: number | null = null;
  try {
    lastChapterId = Number(window.localStorage.getItem(lastChapterKey(storyId)) || 0) || null;
  } catch {
    lastChapterId = null;
  }

  const overviewSurface = (
    <Overview
      storyTitle={storyTitle}
      coverUrl={payload.story.cover_url || payload.details.cover_url || ""}
      synopsis={payload.story.synopsis || payload.details.synopsis || ""}
      tree={payload.tree}
      chapters={chapters}
      continueChapter={payload.continue_chapter}
      lastChapterId={lastChapterId}
      release={payload.release}
      onOpenChapter={(id) => void openChapter(id).catch(fail)}
      onAddChapter={(title, slot) => addChapter(title, slot)}
      onMode={(next) => goMode(next)}
      onMove={(id, target) => void moveChapterTo(id, target)}
      onAddVolume={(title) => addVolume(title)}
      onAddArc={(volumeId, title) => addArc(volumeId, title)}
      onRename={(kind, id, title) => renameGroup(kind, id, title)}
      onSchedule={(id, when) => release({ op: "set", chapter_id: String(id), schedule: when })}
      onClearSchedule={(id) => release({ op: "clear", chapter_id: String(id) })}
      onCadence={(everyDays, time) => release({ op: "cadence", every_days: String(everyDays), time })}
    />
  );

  const center = utility ? utilitySurface
    : mode === "overview" ? overviewSurface
      : mode === "outline" ? outlineSurface
        : mode === "timeline" ? timelineSurface
          : mode === "records" ? recordsSurface
            : writeSurface;

  const writing = mode === "write" && !utility;
  const chipName = chapter ? chapter.title || "Untitled chapter" : storyTitle;
  const chipError = saveError || (saveState === "failed" ? "The last save did not reach the server. Your text is kept on this device." : "") || notice;

  // ---------- chrome ----------

  const chip = (
    <div className="hw-sm-chip-wrap">
      <p className={`hw-sm-chip${saveState === "failed" ? " is-failed" : ""}`} role="status" aria-live="polite">
        <span className="hw-sm-chip-name">{chipName}</span>
        {chapter ? <span className="hw-sm-chip-state">{saveLabel(saveState)}</span> : null}
      </p>
      {chipError ? <p className="hw-sm-chip-error" role="alert">{chipError}</p> : null}
    </div>
  );

  const bar = (
    <header className="hw-sm-bar" aria-label="Story Manager">
      <button
        type="button"
        className="hw-sm-iconbtn hw-sm-iconbtn--binder"
        aria-label={binderOpen ? "Close binder" : "Open binder"}
        aria-expanded={binderOpen}
        onClick={() => setBinderOpen((open) => !open)}
      />
      <span className="hw-sm-bar-story" title={storyTitle}>{storyTitle}</span>
      <nav className="hw-sm-modes" aria-label="Mode">
        {DESK_MODES.map((item) => (
          <button
            key={item.id}
            type="button"
            className={mode === item.id && !utility ? "is-active" : ""}
            aria-current={mode === item.id && !utility ? "page" : undefined}
            onClick={() => goMode(item.id)}
          >
            {item.label}
          </button>
        ))}
      </nav>
      {chip}
      <div className="hw-sm-bar-end">
        <button type="button" className="hw-sm-textbtn" onClick={() => { setZen(true); setNotesOpen(false); if (phone) setBinderOpen(false); }}>
          Focus
        </button>
        <details className="hw-sm-storymenu" ref={storyMenu}>
          <summary>Story</summary>
          <div className="hw-sm-storymenu-list" onClick={closeStoryMenu}>
            <button type="button" onClick={() => setUtility("details")}>Story details</button>
            <button type="button" onClick={() => setUtility("publishing")}>Release rhythm</button>
            <button type="button" onClick={() => setUtility("import")}>Import chapters</button>
            {payload.exits.public ? <a href={payload.exits.public}>View story</a> : null}
            {!isFocusShell && focusEnabled && focusUrl ? <a href={focusUrl}>Full-screen desk</a> : null}
            {isFocusShell && manageUrl ? <a href={manageUrl}>Exit to Studio</a> : null}
            {payload.exits.stories ? <a href={payload.exits.stories}>My stories</a> : null}
          </div>
        </details>
      </div>
    </header>
  );

  const binder = (
    <aside className={`hw-sm-binder2${binderOpen ? " is-open" : " is-closed"}`} aria-label="Binder">
      {binderOpen ? (
        <>
          <div className="hw-sm-binder2-head">
            <span>Binder</span>
            {phone ? <button type="button" className="hw-sm-iconbtn hw-sm-iconbtn--close" aria-label="Close binder" onClick={() => setBinderOpen(false)} /> : null}
          </div>
          <StructureTree
            tree={payload.tree}
            variant="binder"
            currentId={chapterId}
            onOpen={(id) => {
              void openChapter(id).catch(fail);
              closePhoneSheets();
            }}
            onMove={(id, target) => void moveChapterTo(id, target)}
            onAddChapter={(title) => addChapter(title, null).then(closePhoneSheets).catch(fail)}
          />
        </>
      ) : (
        <button type="button" className="hw-sm-binder2-edge" aria-label="Open binder" onClick={() => setBinderOpen(true)}>
          <span>Binder</span>
        </button>
      )}
    </aside>
  );

  const paperEdge = writing && chapter && loadedChapter === chapter.id && !previewHtml ? (
    <div className="hw-sm-paper-edge">
      <button type="button" className="hw-sm-btn" onClick={addNote}>Add note</button>
      {chapterNoteCount > 0 && !notesOpen ? (
        <button type="button" className="hw-sm-textbtn" onClick={() => { setNotesFocusId(null); setNotesOpen(true); }}>
          {chapterNoteCount} {chapterNoteCount === 1 ? "note" : "notes"}
        </button>
      ) : null}
    </div>
  ) : null;

  const notesSheet = notesOpen ? (
    <NotesSheet
      chapter={chapter}
      chapters={chapters}
      notes={payload.notes}
      links={payload.links}
      addToken={notesAddToken}
      focusNoteId={notesFocusId}
      onSave={saveChapterNote}
      onDelete={deleteNote}
      onJump={(id, noteId) => {
        setNotesFocusId(noteId);
        void openChapter(id).catch(fail);
      }}
      onClose={() => setNotesOpen(false)}
    />
  ) : null;

  const rootClass = [
    "hw-sm",
    "hw-sm-desk",
    `hw-sm--${shell}`,
    `hw-sm-desk--${utility ? "utility" : mode}`,
    binderOpen ? "has-binder" : "no-binder",
    notesOpen ? "has-notes" : "",
    zen ? "is-zen" : "",
    phone ? "is-phone" : "",
  ].filter(Boolean).join(" ");

  return (
    <div className={rootClass}>
      <SmCoach />
      {zen ? (
        <>
          <button type="button" className="hw-sm-zen-edge" onClick={exitZen} aria-label="Show binder and modes (Esc)">
            Show tools
          </button>
          <div className="hw-sm-zen-chip">{chip}</div>
        </>
      ) : bar}
      <div className="hw-sm-desk-body">
        {zen ? null : binder}
        {phone && binderOpen && !zen ? (
          <button type="button" className="hw-sm-sheet-scrim" aria-label="Close binder" onClick={() => setBinderOpen(false)} />
        ) : null}
        <main className="hw-sm-paper2" aria-label={writing ? "Chapter page" : "Story"}>
          {utility ? (
            <button type="button" className="hw-sm-textbtn hw-sm-paper2-back" onClick={() => setUtility(null)}>
              Back to {mode === "write" ? "the page" : mode === "overview" ? "overview" : DESK_MODES.find((item) => item.id === mode)?.label.toLowerCase()}
            </button>
          ) : null}
          <div className={`hw-sm-paper2-col${writing ? " is-page" : ""}${mode === "timeline" && !utility ? " is-wide" : ""}`}>{center}</div>
          {paperEdge}
        </main>
        {notesOpen && phone ? (
          <button type="button" className="hw-sm-sheet-scrim hw-sm-sheet-scrim--right" aria-label="Close notes" onClick={() => setNotesOpen(false)} />
        ) : null}
        {notesSheet}
      </div>
    </div>
  );
}

function PublishingCadence({
  release,
  onCadence,
  onBackToOverview,
}: {
  release?: { every_days: number; time: string };
  onCadence: (everyDays: number, time: string) => void;
  onBackToOverview: () => void;
}) {
  const [everyDays, setEveryDays] = useState(release?.every_days || 7);
  const [releaseTime, setReleaseTime] = useState(release?.time || "09:00");
  return (
    <section className="hw-sm-home-publish" aria-label="Release rhythm">
      <div className="hw-sm-home-structure-head">
        <h3>Release rhythm</h3>
        <p className="hw-sm-home-structure-hint">
          Apply a repeating cadence to unpublished chapters. Per-chapter dates are edited on Overview Structure — click Released, Slated, or Unscheduled on a row.
        </p>
      </div>
      <form
        className="hw-sm-home-cadence"
        onSubmit={(event) => {
          event.preventDefault();
          onCadence(everyDays, releaseTime);
        }}
      >
        <p className="hw-sm-home-cadence-line">
          <span className="hw-sm-home-cadence-text">Every</span>
          <input
            className="hw-sm-home-cadence-days"
            type="number"
            min={1}
            max={90}
            value={everyDays}
            aria-label="Days between releases"
            onChange={(event) => setEveryDays(Number(event.target.value))}
          />
          <span className="hw-sm-home-cadence-text">days at</span>
          <input
            className="hw-sm-home-cadence-time"
            type="time"
            value={releaseTime}
            aria-label="Release time"
            onChange={(event) => setReleaseTime(event.target.value)}
          />
          <button type="submit" className="hw-sm-btn hw-sm-home-cadence-apply">
            Apply to unpublished
          </button>
        </p>
      </form>
      <p className="hw-sm-home-structure-hint" style={{ marginTop: "1rem" }}>
        <button type="button" className="hw-sm-textbtn" onClick={onBackToOverview}>
          Back to Overview Structure
        </button>
      </p>
    </section>
  );
}
