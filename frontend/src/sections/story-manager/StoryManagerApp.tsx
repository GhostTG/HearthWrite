import { useMemo, useState } from "react";
import type { StoryManagerBoot, StoryManagerShell } from "../../islands/story-manager/bootstrap";
import { ChapterEditor } from "./ChapterEditor";
import { postManager } from "./api";
import "./story-manager.css";
import { chapterStatusLabel, flattenChapters, publicationLabel, storyStatusLabel } from "./format";
import type { CreateKind, EntityRow, FocusSection, NoteRow, SearchHit, StoryManagerPayload, WorkspaceView } from "./types";
import { FOCUS_NAV, NAV } from "./types";
import { CreatePanel } from "./views/CreatePanel";
import { ChaptersView, type StructureDraft } from "./views/ChaptersView";
import { FocusStructureCanvas } from "./views/FocusStructureCanvas";
import { DetailsView } from "./views/DetailsView";
import { ImportPanel } from "./views/ImportPanel";
import { OutlineView } from "./views/OutlineView";
import { Overview } from "./views/Overview";
import { CharacterGrid, EntityDetail, LocationGrid, NoteDetail, NotesGrid, WorldIndex } from "./views/Records";
import { StoryMapView, markerAttrs, type MarkerDraft, type LinkTarget, type AxisTick } from "./views/StoryMapView";

type StoryManagerAppProps = {
  boot: StoryManagerBoot;
  initial: StoryManagerPayload;
};

function saveLabel(state: "saved" | "unsaved" | "saving" | "failed") {
  if (state === "saving") return "Saving…";
  if (state === "unsaved") return "Unsaved";
  if (state === "failed") return "Save failed";
  return "Saved";
}

export function StoryManagerApp({ boot, initial }: StoryManagerAppProps) {
  const shell: StoryManagerShell = boot.shell || "embedded";
  const focusEnabled = boot.focusEnabled !== false;
  const storyIdForFocus = boot.storyId || initial.story?.id || 0;
  const focusUrl =
    boot.focusUrl ||
    initial.exits.focus ||
    (focusEnabled && storyIdForFocus > 0 ? `/studio/write/?story_id=${storyIdForFocus}` : "");
  const manageUrl = boot.manageUrl || initial.exits.manage || "";
  const isFocusShell = shell === "focus";
  const [payload, setPayload] = useState(initial);
  const [view, setView] = useState<WorkspaceView>(isFocusShell ? "chapters" : "overview");
  const [focusSection, setFocusSection] = useState<FocusSection>("structure");
  const [writing, setWriting] = useState(false);
  const [binderOpen, setBinderOpen] = useState(() => {
    if (typeof window === "undefined") return true;
    return !window.matchMedia("(max-width: 720px)").matches;
  });
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [sectionsOpen, setSectionsOpen] = useState(false);
  const [codexTab, setCodexTab] = useState<"characters" | "locations" | "threads" | "world" | "notes">("characters");
  const [recordsTab, setRecordsTab] = useState<"characters" | "locations" | "threads" | "world" | "notes">("characters");
  const [codexEntityId, setCodexEntityId] = useState<number | null>(null);
  const [codexNoteId, setCodexNoteId] = useState<number | null>(null);
  const [chapterId, setChapterId] = useState<number | null>(null);
  const [chapterHtml, setChapterHtml] = useState("");
  const [loadedChapter, setLoadedChapter] = useState<number | null>(null);
  const [saveState, setSaveState] = useState<"saved" | "unsaved" | "saving" | "failed">("saved");
  const [entityId, setEntityId] = useState<number | null>(null);
  const [noteId, setNoteId] = useState<number | null>(null);
  const [creating, setCreating] = useState<CreateKind | null>(null);
  const [worldCategory, setWorldCategory] = useState("");
  const [categories, setCategories] = useState(initial.world_categories || []);
  const [mapMode, setMapMode] = useState<"relations" | "timeline">("relations");
  const [mapFocus, setMapFocus] = useState("");
  const [mapFocusToken, setMapFocusToken] = useState(0);
  const [query, setQuery] = useState("");
  const [kind, setKind] = useState("");
  const [hits, setHits] = useState<SearchHit[]>([]);
  const [searching, setSearching] = useState(false);
  const [previewHtml, setPreviewHtml] = useState("");
  const [notice, setNotice] = useState("");
  const [importing, setImporting] = useState(false);

  const chapters = useMemo(() => flattenChapters(payload.tree), [payload.tree]);
  const characters = payload.entities.filter((entity) => entity.entity_type === "character");
  const locations = payload.entities.filter((entity) => entity.entity_type === "location");
  const threads = payload.entities.filter((entity) => entity.entity_type === "plot_thread");
  const stages = payload.entities.filter((entity) => entity.entity_type === "outline_stage");
  const outlineItems = payload.entities
    .filter((entity) => entity.entity_type === "outline_item")
    .slice()
    .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name));
  const worldEntries = payload.entities.filter((entity) => entity.entity_type === "world_entry");
  const events = payload.entities.filter((entity) => entity.entity_type === "timeline_event" && entity.attrs?.kind !== "axis_scale");
  const chapter = chapters.find((row) => row.id === chapterId) || null;
  const entity = payload.entities.find((row) => row.id === entityId) || null;
  const note = payload.notes.find((row) => row.id === noteId) || null;
  const storyState = storyStatusLabel(payload.story.story_status);

  async function refresh() {
    const data = await postManager(boot, "hw_story_manager_bootstrap", {});
    const next = data as unknown as StoryManagerPayload;
    setPayload(next);
    setCategories(next.world_categories || []);
    return next;
  }

  function fail(err: unknown) {
    setNotice(err instanceof Error ? err.message : "Something went wrong.");
  }

  function syncFocusSectionFromView(next: WorkspaceView) {
    if (!isFocusShell) return;
    if (next === "chapters") setFocusSection("structure");
    else if (next === "characters" || next === "locations" || next === "world" || next === "notes") {
      setFocusSection("records");
      setRecordsTab(
        next === "characters" ? "characters"
          : next === "locations" ? "locations"
            : next === "world" ? "world"
              : "notes",
      );
    } else if (next === "outline" || next === "map" || next === "details") {
      setFocusSection(next);
    } else if (next === "overview") {
      setFocusSection("structure");
    }
  }

  function show(next: WorkspaceView) {
    setView(next);
    setWriting(false);
    setPreviewHtml("");
    setCreating(null);
    setSearching(false);
    setEntityId(null);
    setNoteId(null);
    setImporting(false);
    setDrawerOpen(false);
    setSectionsOpen(false);
    syncFocusSectionFromView(next);
  }

  function goFocusSection(next: FocusSection) {
    setFocusSection(next);
    setWriting(false);
    setPreviewHtml("");
    setCreating(null);
    setSearching(false);
    setEntityId(null);
    setNoteId(null);
    setImporting(false);
    setDrawerOpen(false);
    setSectionsOpen(false);
    if (next === "structure") setView("chapters");
    else if (next === "records") {
      setView(
        recordsTab === "notes" ? "notes"
          : recordsTab === "locations" ? "locations"
            : recordsTab === "world" ? "world"
              : recordsTab === "threads" ? "map"
                : "characters",
      );
    } else if (next === "map") {
      setMapFocus("");
      setMapMode("relations");
      setView("map");
    } else {
      setView(next);
    }
    closePhoneBinder();
  }

  function startCreateChapter() {
    setCreating("chapter");
    setWriting(false);
    setFocusSection("structure");
    setView("chapters");
    setSearching(false);
    setImporting(false);
    setEntityId(null);
    setNoteId(null);
    setPreviewHtml("");
    setDrawerOpen(false);
    setSectionsOpen(false);
    setBinderOpen(true);
  }

  function reorderBinderChapter(id: number, direction: -1 | 1) {
    const order = chapters.map((row) => row.id);
    const from = order.indexOf(id);
    const to = from + direction;
    if (from < 0 || to < 0 || to >= order.length) return;
    const next = order.slice();
    next.splice(from, 1);
    next.splice(to, 0, id);
    void postManager(boot, "hw_ad_chapter_reorder", { order: next.map(String) }, "chapters")
      .then(() => refresh())
      .catch(fail);
  }

  async function openChapter(id: number) {
    setChapterId(id);
    setView("chapters");
    setFocusSection("structure");
    setWriting(true);
    setPreviewHtml("");
    setCreating(null);
    setEntityId(null);
    setNoteId(null);
    setImporting(false);
    setSectionsOpen(false);
    if (loadedChapter === id && chapterHtml) return;
    setChapterHtml("");
    setLoadedChapter(null);
    const data = await postManager(boot, "hw_ad_chapter_get", { chapter_id: String(id) }, "chapters");
    setChapterHtml(String(data.content || ""));
    setLoadedChapter(id);
  }

  const codexEntity = payload.entities.find((row) => row.id === codexEntityId) || null;
  const codexNote = payload.notes.find((row) => row.id === codexNoteId) || null;
  const chromeTitle = [
    payload.story.title || "Untitled story",
    writing && chapter ? (chapter.title || "Untitled chapter") : "",
  ].filter(Boolean).join(" Â· ");

  function closePhoneBinder() {
    if (typeof window !== "undefined" && window.matchMedia("(max-width: 720px)").matches) {
      setBinderOpen(false);
    }
  }

  function openCodex() {
    setCodexEntityId(null);
    setCodexNoteId(null);
    setDrawerOpen(true);
  }

  function openRecord(recordKind: string, id: number) {
    setCreating(null);
    setSearching(false);
    setWriting(false);
    setPreviewHtml("");
    if (recordKind === "chapter") {
      void openChapter(id);
      return;
    }
    if (recordKind === "note") {
      setView("notes");
      setNoteId(id);
      setEntityId(null);
      if (isFocusShell) {
        setFocusSection("records");
        setRecordsTab("notes");
      }
      return;
    }
    setEntityId(id);
    setNoteId(null);
    if (recordKind === "character") {
      setView("characters");
      if (isFocusShell) { setFocusSection("records"); setRecordsTab("characters"); }
    } else if (recordKind === "location") {
      setView("locations");
      if (isFocusShell) { setFocusSection("records"); setRecordsTab("locations"); }
    } else if (recordKind === "world_entry") {
      setView("world");
      if (isFocusShell) { setFocusSection("records"); setRecordsTab("world"); }
    } else if (recordKind === "outline_item" || recordKind === "outline_stage") {
      setView("outline");
      if (isFocusShell) setFocusSection("outline");
    } else if (recordKind === "plot_thread") {
      setView("map");
      if (isFocusShell) { setFocusSection("records"); setRecordsTab("threads"); }
    } else {
      setView("map");
      if (isFocusShell) setFocusSection("map");
    }
  }

  async function createChapter(title: string, position: "start" | "end" | number) {
    const data = await postManager(
      boot,
      "hw_ad_chapter_save",
      { chapter_id: "0", title, content: "<p></p>", status: "draft", autosave: "1" },
      "chapters",
    );
    const id = Number(data.chapter_id || 0);
    const order = chapters.map((row) => String(row.id));
    if (position === "start") order.unshift(String(id));
    else if (position === "end") order.push(String(id));
    else {
      const index = order.indexOf(String(position));
      order.splice(index < 0 ? order.length : index + 1, 0, String(id));
    }
    if (id && order.length) {
      await postManager(boot, "hw_ad_chapter_reorder", { order }, "chapters");
    }
    await refresh();
    setCreating(null);
    if (id) await openChapter(id);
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
      window.alert(`${trimmed} has no entries to delete.`);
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

  async function saveNote(next: Partial<NoteRow> & { title: string }) {
    const data = await postManager(boot, "hw_story_manager_note_save", {
      id: String(next.id || 0),
      title: next.title,
      body: next.body || "",
      category: next.category || "general",
      note_state: next.note_state || "open",
      base_updated_at: next.updated_at || "",
    });
    const saved = data.note as NoteRow | undefined;
    await refresh();
    if (saved?.id) openRecord("note", saved.id);
  }



  const rootClass = [
    "hw-sm",
    `hw-sm--${shell}`,
    writing ? "hw-sm--writing" : "",
    isFocusShell && !writing ? "hw-sm--planning" : "",
    isFocusShell && focusSection === "structure" && !writing ? "hw-sm--structure" : "",
    isFocusShell && !binderOpen ? "hw-sm--binder-collapsed" : "",
    isFocusShell && binderOpen ? "hw-sm--binder-open" : "",
    isFocusShell && sectionsOpen ? "hw-sm--sections-open" : "",
  ].filter(Boolean).join(" ");

  const identity = writing ? null : (
        <>
          <header className="hw-sm-identity">
        <div className="hw-sm-cover" aria-hidden={!payload.story.cover_url}>
          {payload.story.cover_url ? <img src={payload.story.cover_url} alt="" /> : <span>Cover</span>}
        </div>
        <div className="hw-sm-identity-copy">
          <h1>{payload.story.title || "Untitled story"}</h1>
          {payload.story.author ? <p className="hw-sm-by">by {payload.story.author}</p> : null}
          <p className="hw-sm-meta">
            {publicationLabel(payload.story.status)}
            {storyState ? ` Â· ${storyState}` : ""}
            {` Â· ${payload.story.chapter_count} chapter${payload.story.chapter_count === 1 ? "" : "s"}`}
            {payload.story.genres.length ? ` Â· ${payload.story.genres.join(" Â· ")}` : ""}
          </p>
          <div className="hw-sm-identity-bar">
            <div className="hw-sm-inline">
              {!isFocusShell && focusEnabled && focusUrl ? (
                <a className="hw-sm-btn hw-sm-btn--ember" href={focusUrl}>Open focus</a>
              ) : null}
              {payload.exits.public ? <a className="hw-sm-btn" href={payload.exits.public}>View story</a> : null}
              <button type="button" className="hw-sm-btn" onClick={() => show("details")}>Edit details</button>
              <details className="hw-sm-menu">
                <summary>More</summary>
                <div>
                  {payload.exits.stories ? <a href={payload.exits.stories}>My stories</a> : null}
                  <button type="button" onClick={() => { setMapMode("timeline"); show("map"); }}>Open timeline</button>
                </div>
              </details>
            </div>
            <div className="hw-sm-identity-stats" aria-label="Story structure">
              <button type="button" onClick={() => show("characters")}>
                <span>Characters</span>
                <strong>{characters.length}</strong>
              </button>
              <button type="button" onClick={() => { setMapMode("relations"); setMapFocus("plot_thread"); setMapFocusToken((token) => token + 1); show("map"); }}>
                <span>Plot threads</span>
                <strong>{threads.length}</strong>
              </button>
              <button type="button" onClick={() => show("locations")}>
                <span>Locations</span>
                <strong>{locations.length}</strong>
              </button>
              <button type="button" onClick={() => { setMapMode("timeline"); show("map"); }}>
                <span>Timeline</span>
                <strong>{events.length}</strong>
              </button>
            </div>
          </div>
        </div>
        <form
          className="hw-sm-search"
          onSubmit={(event) => {
            event.preventDefault();
            void postManager(boot, "hw_story_manager_search", { q: query, kind })
              .then((data) => {
                setHits((data.results as SearchHit[]) || []);
                setSearching(true);
                setWriting(false);
              })
              .catch(fail);
          }}
        >
          <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search this story" aria-label="Search this story" />
          <select value={kind} onChange={(event) => setKind(event.target.value)} aria-label="Result type">
            <option value="">All</option>
            <option value="chapter">Chapters</option>
            <option value="character">Characters</option>
            <option value="location">Locations</option>
            <option value="plot_thread">Plot threads</option>
            <option value="world_entry">World</option>
            <option value="timeline_event">Timeline</option>
            <option value="outline_item">Outline</option>
            <option value="note">Notes</option>
          </select>
          <button type="submit" className="hw-sm-btn">Search</button>
        </form>
      </header>

      <nav className="hw-sm-nav" aria-label="Story">
        {NAV.map((item) => (
          <button key={item.id} type="button" className={view === item.id ? "is-active" : ""} onClick={() => { if (item.id === "map") { setMapFocus(""); setMapMode("relations"); } show(item.id); }}>
            {item.label}
          </button>
        ))}
      </nav>
        </>
  );

  const work = (
      <div className="hw-sm-work">
        {searching ? (
          <section>
            <h2>Search</h2>
            {hits.length === 0 ? <p className="hw-sm-meta">No matches.</p> : null}
            <ul className="hw-sm-plan">
              {hits.map((hit) => (
                <li key={`${hit.kind}-${hit.id}`}>
                  <button type="button" className="hw-sm-plan-title" onClick={() => openRecord(hit.kind, hit.id)}>
                    <span>{hit.kind.replace("_", " ")}</span>
                    <strong>{hit.title}</strong>
                    {hit.snippet ? <small>{hit.snippet}</small> : null}
                  </button>
                </li>
              ))}
            </ul>
          </section>
        ) : null}

        {!searching && creating ? (
          <CreatePanel
            kind={creating}
            chapters={chapters}
            stages={stages}
            categories={worldCategory ? [worldCategory, ...categories.filter((name) => name !== worldCategory)] : categories}
            onCancel={() => setCreating(null)}
            onChapter={(title, position) => void createChapter(title, position).catch(fail)}
            onEntity={(fields) => void saveEntity(fields).catch(fail)}
            onNote={(title, body) => void saveNote({ title, body }).catch(fail)}
          />
        ) : null}

        {!searching && writing && chapter && loadedChapter === chapter.id ? (
          <div className={isFocusShell ? "hw-sm-paper" : undefined}>
            {!isFocusShell ? (
              <button type="button" className="hw-sm-btn hw-sm-back" onClick={() => { setWriting(false); setPreviewHtml(""); }}>Back to chapters</button>
            ) : null}
            {previewHtml ? (
              <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: previewHtml }} />
            ) : (
              <ChapterEditor
                key={chapter.id}
                boot={boot}
                chapter={chapter}
                content={chapterHtml}
                onState={setSaveState}
                onSaved={() => void refresh()}
                onCapture={(name, type) => void saveEntity({ entity_type: type, name }).catch(fail)}
                onPreview={() => {
                  void postManager(boot, "hw_story_manager_preview", { chapter_id: String(chapter.id) })
                    .then((data) => setPreviewHtml(String(data.html || "")))
                    .catch(fail);
                }}
              />
            )}
          </div>
        ) : null}

        {!searching && writing && chapter && loadedChapter !== chapter.id ? (
          <p className="hw-sm-meta">Opening the chapter…</p>
        ) : null}

        {!searching && !writing && !creating && view === "overview" && !isFocusShell ? (
          <Overview
            story={payload.story}
            attention={payload.attention || []}
            recent={payload.recent || []}
            onAttention={(item) => {
              if (item.target === "chapter" && item.target_id) void openChapter(item.target_id).catch(fail);
              else show("details");
            }}
            onRecent={(item) => openRecord(item.kind, item.id)}
            onCreate={(next) => setCreating(next)}
          />
        ) : null}

        {!searching && !writing && !creating && view === "chapters" && importing ? (
          <ImportPanel
            boot={boot}
            onClose={() => setImporting(false)}
            onDone={async () => {
              await refresh();
              setImporting(false);
            }}
          />
        ) : null}

        {!searching && !writing && !creating && view === "chapters" && !importing && isFocusShell && focusSection === "structure" ? (
          <FocusStructureCanvas
            tree={payload.tree}
            chapters={chapters}
            creatingChapterActive={creating === "chapter"}
            onWrite={(id) => void openChapter(id).catch(fail)}
            onNewChapter={() => setCreating("chapter")}
            onReorderChapter={(id, direction) => reorderBinderChapter(id, direction)}
            onMoveChapter={(row, volumeId, arcId) => {
              void postManager(boot, "hw_ad_chapter_assign_structure", {
                chapter_id: String(row.id),
                volume_id: String(volumeId),
                arc_id: String(arcId),
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onSaveVolume={(draft: StructureDraft) => {
              void postManager(boot, "hw_ad_volume_save", {
                volume_id: String(draft.id),
                title: draft.title,
                number: String(draft.number || 1),
                description: draft.description,
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onSaveArc={(draft: StructureDraft) => {
              void postManager(boot, "hw_ad_arc_save", {
                arc_id: String(draft.id),
                volume_id: String(draft.volumeId),
                title: draft.title,
                number: String(draft.number || 1),
                description: draft.description,
              }, "chapters").then(() => refresh()).catch(fail);
            }}
          />
        ) : null}

        {!searching && !writing && !creating && view === "chapters" && !importing && !isFocusShell ? (
          <ChaptersView
            tree={payload.tree}
            chapters={chapters}
            onNew={() => setCreating("chapter")}
            onImport={() => setImporting(true)}
            onEdit={(id) => void openChapter(id).catch(fail)}
            onReorder={(ids) => {
              void postManager(boot, "hw_ad_chapter_reorder", { order: ids.map(String) }, "chapters").then(() => refresh()).catch(fail);
            }}
            onDuplicate={(id) => {
              void postManager(boot, "hw_ad_chapter_duplicate", { chapter_id: String(id) }, "chapters").then(() => refresh()).catch(fail);
            }}
            onDelete={(row) => {
              if (!window.confirm(`Delete “${row.title || "this chapter"}”?`)) return;
              void postManager(boot, "hw_ad_chapter_delete", { chapter_id: String(row.id) }, "chapters").then(() => refresh()).catch(fail);
            }}
            onStatus={(row, status) => {
              const verb = status === "publish" ? "Publish" : "Unpublish";
              if (!window.confirm(`${verb} “${row.title || "this chapter"}”?`)) return;
              void postManager(boot, "hw_ad_chapter_get", { chapter_id: String(row.id) }, "chapters")
                .then((data) => postManager(boot, "hw_ad_chapter_save", {
                  chapter_id: String(row.id),
                  title: String(data.title || row.title || "Untitled chapter"),
                  content: String(data.content || "<p></p>"),
                  summary: String(data.summary || ""),
                  purpose: String(data.purpose || ""),
                  status,
                  autosave: "0",
                }, "chapters"))
                .then(() => refresh())
                .catch(fail);
            }}
            onMove={(row, volumeId, arcId) => {
              void postManager(boot, "hw_ad_chapter_assign_structure", {
                chapter_id: String(row.id),
                volume_id: String(volumeId),
                arc_id: String(arcId),
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onMoveChapters={(ids, volumeId, arcId) => {
              void (async () => {
                for (const id of ids) {
                  await postManager(boot, "hw_ad_chapter_assign_structure", {
                    chapter_id: String(id),
                    volume_id: String(volumeId),
                    arc_id: String(arcId),
                  }, "chapters");
                }
                await refresh();
              })().catch(fail);
            }}
            onMoveArc={(arc, volumeId) => {
              void postManager(boot, "hw_ad_arc_save", {
                arc_id: String(arc.id),
                volume_id: String(volumeId),
                title: arc.title,
                number: String(arc.number || 1),
                description: arc.description || "",
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onSchedule={(id, when) => {
              void postManager(boot, "hw_ad_chapter_release", {
                op: "set",
                chapter_id: String(id),
                schedule: when,
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onClearSchedule={(id) => {
              void postManager(boot, "hw_ad_chapter_release", {
                op: "clear",
                chapter_id: String(id),
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onCadence={(everyDays, time) => {
              void postManager(boot, "hw_ad_chapter_release", {
                op: "cadence",
                every_days: String(everyDays),
                time,
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            release={payload.release}
            onSaveVolume={(draft: StructureDraft) => {
              void postManager(boot, "hw_ad_volume_save", {
                volume_id: String(draft.id),
                title: draft.title,
                number: String(draft.number || 1),
                description: draft.description,
              }, "chapters").then(() => refresh()).catch(fail);
            }}
            onSaveArc={(draft: StructureDraft) => {
              void postManager(boot, "hw_ad_arc_save", {
                arc_id: String(draft.id),
                volume_id: String(draft.volumeId),
                title: draft.title,
                number: String(draft.number || 1),
                description: draft.description,
              }, "chapters").then(() => refresh()).catch(fail);
            }}
          />
        ) : null}

        {!searching && !writing && !creating && view === "outline" && !entity && (!isFocusShell || focusSection === "outline") ? (
          <OutlineView
            stages={stages}
            items={outlineItems}
            chapters={chapters}
            notes={payload.notes}
            links={payload.links}
            onOpen={(id) => openRecord("outline_item", id)}
            onNewStage={() => setCreating("outline_stage")}
            onNewItem={() => setCreating("outline_item")}
            onReorder={(id, direction) => {
              const item = outlineItems.find((row) => row.id === id);
              if (!item) return;
              const siblings = outlineItems.filter((row) => row.parent_id === item.parent_id);
              const index = siblings.findIndex((row) => row.id === id);
              const nextIndex = index + direction;
              if (nextIndex < 0 || nextIndex >= siblings.length) return;
              const reordered = siblings.slice();
              const [moved] = reordered.splice(index, 1);
              reordered.splice(nextIndex, 0, moved);
              void (async () => {
                for (let position = 0; position < reordered.length; position += 1) {
                  await saveEntity({ ...reordered[position], sort_order: position + 1 }, false);
                }
              })().catch(fail);
            }}
          />
        ) : null}

        {!searching && !writing && !creating && view === "map" && !entity && (!isFocusShell || focusSection === "map") ? (
                    <StoryMapView
            chapters={chapters}
            entities={payload.entities}
            notes={payload.notes}
            links={payload.links}
            mode={mapMode}
            onMode={setMapMode}
            listFocus={mapFocus}
            listFocusToken={mapFocusToken}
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
                attrs: {
                  kind: "axis_scale",
                  ticks: JSON.stringify(ticks),
                },
              }, false).catch(fail);
            }}
          />
          
        ) : null}

        {!searching && !writing && !creating && view === "characters" && !entity && (!isFocusShell || focusSection !== "records") ? (
          <CharacterGrid rows={characters} chapters={chapters} entities={payload.entities} links={payload.links} onOpen={(id) => openRecord("character", id)} onCreate={() => setCreating("character")} />
        ) : null}
        {!searching && !writing && !creating && view === "locations" && !entity && (!isFocusShell || focusSection !== "records") ? (
          <LocationGrid rows={locations} chapters={chapters} entities={payload.entities} links={payload.links} onOpen={(id) => openRecord("location", id)} onCreate={() => setCreating("location")} />
        ) : null}
        {!searching && !writing && !creating && view === "world" && !entity && (!isFocusShell || focusSection !== "records") ? (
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
        ) : null}
        {!searching && !writing && !creating && view === "notes" && !note && (!isFocusShell || focusSection !== "records") ? (
          <NotesGrid notes={payload.notes} onOpen={(id) => openRecord("note", id)} onCreate={() => setCreating("note")} />
        ) : null}
        {!searching && !writing && !creating && isFocusShell && focusSection === "records" && !entity && !(note && recordsTab === "notes") ? (
          <section className="hw-sm-focus-records" aria-label="Records">
            <div className="hw-sm-group-head">
              <div>
                <h2>Records</h2>
                <p className="hw-sm-meta">Story bible — characters, places, threads, world, and notes. Same records as Manage.</p>
              </div>
            </div>
            <div className="hw-sm-codex-tabs" role="tablist" aria-label="Record type">
              {(
                [
                  ["characters", "Characters"],
                  ["locations", "Locations"],
                  ["threads", "Threads"],
                  ["world", "World"],
                  ["notes", "Notes"],
                ] as const
              ).map(([id, label]) => (
                <button
                  key={id}
                  type="button"
                  role="tab"
                  aria-selected={recordsTab === id}
                  className={recordsTab === id ? "is-active" : ""}
                  onClick={() => {
                    setRecordsTab(id);
                    setEntityId(null);
                    setNoteId(null);
                    if (id === "notes") setView("notes");
                    else if (id === "locations") setView("locations");
                    else if (id === "world") setView("world");
                    else if (id === "threads") setView("map");
                    else setView("characters");
                  }}
                >
                  {label}
                </button>
              ))}
            </div>
            {recordsTab === "characters" ? (
              <CharacterGrid rows={characters} chapters={chapters} entities={payload.entities} links={payload.links} onOpen={(id) => openRecord("character", id)} onCreate={() => setCreating("character")} />
            ) : null}
            {recordsTab === "locations" ? (
              <LocationGrid rows={locations} chapters={chapters} entities={payload.entities} links={payload.links} onOpen={(id) => openRecord("location", id)} onCreate={() => setCreating("location")} />
            ) : null}
            {recordsTab === "threads" ? (
              <div className="hw-sm-focus-threads">
                <div className="hw-sm-inline" style={{ marginBottom: "0.75rem" }}>
                  <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setCreating("plot_thread")}>New plot thread</button>
                </div>
                {threads.length === 0 ? <p className="hw-sm-meta">No plot threads yet.</p> : (
                  <ul className="hw-sm-plan">
                    {threads.map((row) => (
                      <li key={row.id}>
                        <button type="button" className="hw-sm-plan-title" onClick={() => openRecord("plot_thread", row.id)}>
                          <strong>{row.name || "Untitled thread"}</strong>
                          {row.summary ? <small>{row.summary}</small> : <small>{row.status || "open"}</small>}
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            ) : null}
            {recordsTab === "world" ? (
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
            ) : null}
            {recordsTab === "notes" ? (
              <NotesGrid notes={payload.notes} onOpen={(id) => openRecord("note", id)} onCreate={() => setCreating("note")} />
            ) : null}
          </section>
        ) : null}

        {!searching && !writing && !creating && view === "details" && (!isFocusShell || focusSection === "details") ? (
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
                  setNotice("Details saved.");
                })
                .catch(fail);
            }}
          />
        ) : null}

        {!searching && !writing && !creating && entity && view !== "details" && view !== "overview" && view !== "chapters" ? (
          <EntityDetail
            entity={entity}
            chapters={chapters}
            entities={payload.entities}
            notes={payload.notes}
            links={payload.links}
            stages={stages}
            onBack={() => setEntityId(null)}
            onOpen={openRecord}
            onSave={(next) => void saveEntity(next).catch(fail)}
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
            onUpload={(file) => {
              void postManager(boot, "hw_story_manager_media_upload", { file })
                .then((data) => saveEntity({ ...entity, media_id: Number(data.media_id || 0) }))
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
        ) : null}

        {!searching && !writing && !creating && note && view === "notes" ? (
          <NoteDetail
            note={note}
            onBack={() => setNoteId(null)}
            onSave={(next) => void saveNote(next).catch(fail)}
            onDelete={() => {
              if (!window.confirm(`Delete “${note.title}”?`)) return;
              void postManager(boot, "hw_story_manager_note_delete", { id: String(note.id) })
                .then(() => refresh())
                .then(() => setNoteId(null))
                .catch(fail);
            }}
          />
        ) : null}
      </div>
  );

  const focusSeg = writing ? null : (
    <nav className="hw-sm-focus-seg" aria-label="Story Manager sections">
      {FOCUS_NAV.map((item) => (
        <button
          key={item.id}
          type="button"
          className={focusSection === item.id ? "is-active" : ""}
          aria-current={focusSection === item.id ? "page" : undefined}
          onClick={() => goFocusSection(item.id)}
        >
          {item.label}
        </button>
      ))}
    </nav>
  );

  const chrome = (
    <div className="hw-sm-chrome-stack" role="region" aria-label="Story Manager focus chrome">
      <div className="hw-sm-chrome">
        <a className="hw-sm-btn hw-sm-btn--exit" href={manageUrl || "#"} aria-label="Exit to Studio manage">Exit</a>
        {writing ? (
          <button
            type="button"
            className="hw-sm-btn hw-sm-btn--ghost"
            onClick={() => {
              setWriting(false);
              setPreviewHtml("");
              setFocusSection("structure");
              setView("chapters");
            }}
          >
            ← Structure
          </button>
        ) : null}
        <p className="hw-sm-chrome__title">{chromeTitle}</p>
        <div className="hw-sm-chrome__actions">
          <p className={`hw-sm-save${saveState === "failed" ? " is-failed" : ""}${saveState === "unsaved" ? " is-unsaved" : ""}`} role="status">
            {saveLabel(saveState)}
          </p>
          <button type="button" className="hw-sm-btn" onClick={() => setBinderOpen((open) => !open)} aria-pressed={binderOpen}>
            {binderOpen ? "Hide binder" : "Binder"}
          </button>
          {writing ? (
            <button type="button" className="hw-sm-btn" onClick={() => (drawerOpen ? setDrawerOpen(false) : openCodex())} aria-pressed={drawerOpen}>
              Codex
            </button>
          ) : null}
        </div>
      </div>
      {focusSeg}
    </div>
  );

  const binderBackdrop = isFocusShell ? (
    <button
      type="button"
      className={`hw-sm-binder-backdrop${binderOpen ? " is-open" : ""}`}
      aria-label="Close binder"
      hidden={!binderOpen}
      onClick={() => setBinderOpen(false)}
    />
  ) : null;

  const renderBinderChapter = (row: (typeof chapters)[number]) => (
    <div key={row.id} className={`hw-sm-binder__row${chapterId === row.id && writing ? " is-active" : ""}`}>
      <button
        type="button"
        className="hw-sm-binder__chapter"
        onClick={() => {
          void openChapter(row.id).catch(fail);
          closePhoneBinder();
        }}
      >
        <span className="hw-sm-binder__chapter-title">{row.title || "Untitled chapter"}</span>
        <small className="hw-sm-binder__chapter-meta">{chapterStatusLabel(row.status)}</small>
      </button>
      <div className="hw-sm-binder__moves">
        <button type="button" className="hw-sm-binder__move" aria-label={`Move ${row.title || "chapter"} up`} onClick={() => reorderBinderChapter(row.id, -1)}>↑</button>
        <button type="button" className="hw-sm-binder__move" aria-label={`Move ${row.title || "chapter"} down`} onClick={() => reorderBinderChapter(row.id, 1)}>↓</button>
      </div>
    </div>
  );

  const binder = isFocusShell ? (
    <aside className="hw-sm-binder" aria-label="Story structure binder">
      <div className="hw-sm-binder__head">
        <span className="hw-sm-binder__label">Binder</span>
        <button type="button" className="hw-sm-btn hw-sm-binder__close" onClick={() => setBinderOpen(false)}>
          Close
        </button>
      </div>
      <nav className="hw-sm-binder__tree" aria-label="Volumes, arcs, and chapters">
        {(payload.tree.volumes || []).map((volume) => (
          <div key={volume.id} className="hw-sm-binder__group">
            <p className="hw-sm-binder__group-label">{volume.title || "Volume"}</p>
            {(volume.arcs || []).map((arc) => (
              <div key={arc.id} className="hw-sm-binder__subgroup">
                <p className="hw-sm-binder__group-label hw-sm-binder__group-label--arc">{arc.title || "Arc"}</p>
                {(arc.chapters || []).map(renderBinderChapter)}
              </div>
            ))}
            {(volume.volume_only || []).map(renderBinderChapter)}
          </div>
        ))}
        {(payload.tree.ungrouped || []).length ? (
          <div className="hw-sm-binder__group">
            <p className="hw-sm-binder__group-label">Chapters</p>
            {(payload.tree.ungrouped || []).map(renderBinderChapter)}
          </div>
        ) : null}
        {!chapters.length && !(payload.tree.volumes || []).length ? (
          <div className="hw-sm-binder__empty">
            <p>Start your storyline</p>
            <small>Add a chapter to write, or open Structure to add volumes and arcs.</small>
          </div>
        ) : null}
      </nav>
      <div className="hw-sm-binder__foot">
        <button type="button" className={`hw-sm-btn${creating === "chapter" ? " is-active" : ""}`} onClick={() => { startCreateChapter(); closePhoneBinder(); }}>
          Add chapter
        </button>
        <button
          type="button"
          className="hw-sm-btn"
          onClick={() => {
            goFocusSection("structure");
            closePhoneBinder();
          }}
        >
          Plan structure
        </button>
      </div>
    </aside>
  ) : null;

  const codexRows =
    codexTab === "characters" ? characters
    : codexTab === "locations" ? locations
    : codexTab === "threads" ? threads
    : codexTab === "world" ? worldEntries
    : [];

  const drawer = isFocusShell ? (
    <div className={`hw-sm-drawer${drawerOpen ? " is-open" : ""}`} hidden={!drawerOpen}>
      <button type="button" className="hw-sm-drawer__backdrop" aria-label="Close records" onClick={() => setDrawerOpen(false)} />
      <div className="hw-sm-drawer__panel" role="dialog" aria-label="Records and notes">
        <div className="hw-sm-drawer__head">
          <strong>Records</strong>
          <button type="button" className="hw-sm-btn" onClick={() => setDrawerOpen(false)}>Close</button>
        </div>
        {codexEntity || codexNote ? (
          <div className="hw-sm-codex-detail">
            <button
              type="button"
              className="hw-sm-btn hw-sm-back"
              onClick={() => {
                setCodexEntityId(null);
                setCodexNoteId(null);
              }}
            >
              Back to list
            </button>
            {codexEntity ? (
              <>
                <p className="hw-sm-codex-detail__kind">{codexEntity.entity_type.replace(/_/g, " ")}</p>
                <h3>{codexEntity.name}</h3>
                {codexEntity.summary ? <p className="hw-sm-meta">{codexEntity.summary}</p> : null}
                {codexEntity.body ? (
                  <div className="hw-sm-codex-detail__body" dangerouslySetInnerHTML={{ __html: codexEntity.body }} />
                ) : null}
              </>
            ) : null}
            {codexNote ? (
              <>
                <p className="hw-sm-codex-detail__kind">Note Â· {codexNote.category}</p>
                <h3>{codexNote.title}</h3>
                {codexNote.body ? (
                  <div className="hw-sm-codex-detail__body" dangerouslySetInnerHTML={{ __html: codexNote.body }} />
                ) : (
                  <p className="hw-sm-meta">No note body yet.</p>
                )}
              </>
            ) : null}
          </div>
        ) : (
          <>
            <div className="hw-sm-codex-tabs" role="tablist" aria-label="Record type">
              {(
                [
                  ["characters", "Characters"],
                  ["locations", "Locations"],
                  ["threads", "Threads"],
                  ["world", "World"],
                  ["notes", "Notes"],
                ] as const
              ).map(([id, label]) => (
                <button
                  key={id}
                  type="button"
                  role="tab"
                  aria-selected={codexTab === id}
                  className={codexTab === id ? "is-active" : ""}
                  onClick={() => setCodexTab(id)}
                >
                  {label}
                </button>
              ))}
            </div>
            <ul className="hw-sm-codex-list">
              {codexTab === "notes"
                ? (payload.notes.length ? payload.notes.map((row) => (
                    <li key={row.id}>
                      <button type="button" onClick={() => { setCodexNoteId(row.id); setCodexEntityId(null); }}>
                        <strong>{row.title || "Untitled note"}</strong>
                        <small>{row.category}{row.note_state ? ` Â· ${row.note_state}` : ""}</small>
                      </button>
                    </li>
                  )) : <li className="hw-sm-meta">No notes yet.</li>)
                : (codexRows.length ? codexRows.map((row) => (
                    <li key={row.id}>
                      <button type="button" onClick={() => { setCodexEntityId(row.id); setCodexNoteId(null); }}>
                        <strong>{row.name || "Untitled"}</strong>
                        {row.summary ? <small>{row.summary}</small> : <small>{row.status || row.entity_type.replace(/_/g, " ")}</small>}
                      </button>
                    </li>
                  )) : <li className="hw-sm-meta">Nothing here yet. Add records in Manage.</li>)}
            </ul>
          </>
        )}
      </div>
    </div>
  ) : null;

  const sectionsSheet = isFocusShell ? (
    <div className={`hw-sm-sections-sheet${sectionsOpen ? " is-open" : ""}`} hidden={!sectionsOpen}>
      <button type="button" className="hw-sm-sections-sheet__backdrop" aria-label="Close sections" onClick={() => setSectionsOpen(false)} />
      <div className="hw-sm-sections-sheet__panel" role="dialog" aria-label="Story Manager sections">
        <div className="hw-sm-sections-sheet__head">
          <strong>Sections</strong>
          <button type="button" className="hw-sm-btn" onClick={() => setSectionsOpen(false)}>Close</button>
        </div>
        <div className="hw-sm-sections-sheet__list">
          {FOCUS_NAV.map((item) => (
            <button
              key={item.id}
              type="button"
              className={!writing && focusSection === item.id ? "is-active" : ""}
              onClick={() => goFocusSection(item.id)}
            >
              {item.label}
            </button>
          ))}
        </div>
      </div>
    </div>
  ) : null;

  const phoneBar = isFocusShell ? (
    <div className="hw-sm-phone-bar" role="toolbar" aria-label="Focus actions">
      <button type="button" className="hw-sm-btn" onClick={() => { setSectionsOpen(false); setBinderOpen(true); }}>Binder</button>
      <button type="button" className="hw-sm-btn" onClick={() => { setBinderOpen(false); setSectionsOpen(true); }} aria-pressed={sectionsOpen}>Sections</button>
      <button type="button" className="hw-sm-btn" onClick={() => { setSectionsOpen(false); if (writing) openCodex(); else goFocusSection("records"); }}>
        {writing ? "Codex" : "Records"}
      </button>
      <a className="hw-sm-btn" href={manageUrl || "#"}>Exit</a>
    </div>
  ) : null;

  const body = isFocusShell ? (
    <>
      {chrome}
      {binderBackdrop}
      <div className="hw-sm-focus-layout">
        {binder}
        <div className="hw-sm-hero">
          {notice ? <p className="hw-sm-notice" role="status">{notice}</p> : null}
          {saveState === "failed" ? <p className="hw-sm-notice">The last save did not stick.</p> : null}
          {work}
        </div>
      </div>
      {drawer}
      {sectionsSheet}
      {phoneBar}
    </>
  ) : (
    <>
      {identity}
      {notice ? <p className="hw-sm-notice" role="status">{notice}</p> : null}
      {saveState === "failed" ? <p className="hw-sm-notice">The last save did not stick.</p> : null}
      {work}
    </>
  );

  return <div className={rootClass}>{body}</div>;
}
