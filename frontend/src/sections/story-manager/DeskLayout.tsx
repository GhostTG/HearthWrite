import { Suspense, useEffect, useMemo, useRef, useState } from "react";
import { Inspector, InspectorLinks } from "../../shared/h3/Inspector";
import { Pane } from "../../shared/h3/Pane";
import { BackIcon } from "../../shared/h3/desk-icons";
import { NotesSheet } from "./NotesSheet";
import { SmCoach } from "./SmCoach";
import { StructureTree } from "./StructureTree";
import { postManager } from "./api";
import { useDesk } from "./deskContext";
import { ChapterEditor, CreatePanel, DetailsView, EntityDetail, ImportPanel, StoryMapView, WorldIndex } from "./deskViews";
import { chapterNoteIds, chapterStatusLabel, flattenChapters, kindLabel, storyStatusLabel } from "./format";
import { DESK_MODES, type CreateKind, type EntityRow, type SaveState } from "./types";
import { markerAttrs, type AxisTick, type LinkTarget, type MarkerDraft } from "./views/storyMapMarkers";
import { Overview } from "./views/Overview";

function saveLabel(state: SaveState) {
  if (state === "saving") return "Saving…";
  if (state === "unsaved") return "Editing";
  if (state === "failed") return "Not saved";
  return "Saved";
}

function lastChapterKey(storyId: number) {
  return `hw-sm-last-chapter-${storyId}`;
}

function readLastChapter(storyId: number) {
  try {
    return Number(window.localStorage.getItem(lastChapterKey(storyId)) || 0) || null;
  } catch {
    return null;
  }
}

function DeskEmpty({
  sentence,
  verb,
  placeholder,
  onAdd,
}: {
  sentence: string;
  verb: string;
  placeholder: string;
  onAdd: (title: string) => Promise<void>;
}) {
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

export function DeskLayout() {
  const desk = useDesk();
  const {
    boot, phone, payload, categories, mode, utility, railCollapsed, inspectorCollapsed, railWidth, inspectorWidth,
    notesOpen, notesAddToken, notesFocusId, zen, chapterId, chapterHtml, loadedChapter, saveState, saveError,
    notice, previewHtml, recordsTab, entityId, creating, worldCategory,
  } = desk;
  const storyMenu = useRef<HTMLDetailsElement | null>(null);
  const shell = boot.shell || "embedded";
  const isFocusShell = shell === "focus";
  const focusEnabled = boot.focusEnabled !== false;
  const storyId = boot.storyId || payload.story?.id || 0;
  const focusUrl = boot.focusUrl || payload.exits.focus || (focusEnabled && storyId > 0 ? `/studio/write/?story_id=${storyId}` : "");
  const manageUrl = boot.manageUrl || payload.exits.manage || "";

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
  const storyTitle = payload.story.title || "Untitled story";
  const chapterNoteCount = chapter ? chapterNoteIds(payload.links, chapter.id).size : 0;
  const noChapters = chapters.length === 0;

  function closeStoryMenu() {
    if (storyMenu.current) storyMenu.current.open = false;
  }

  function closePhoneRail() {
    if (phone) desk.patch({ railCollapsed: true });
  }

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
      if (notesOpen) desk.patch({ notesOpen: false });
      else if (phone && !railCollapsed) desk.patch({ railCollapsed: true });
      else if (zen) desk.patch({ zen: false });
      else return;
      event.preventDefault();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [desk, notesOpen, phone, railCollapsed, zen]);

  const writeSurface = noChapters ? (
    <DeskEmpty sentence="No chapters yet." verb="Add chapter" placeholder="Chapter title" onAdd={(title) => desk.addChapter(title, null).catch(desk.fail)} />
  ) : !chapterId ? (
    <div className="hw-sm-desk-empty">
      <p>Pick a chapter from Home or the manuscript to write.</p>
      <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => desk.goMode("overview")}>Back to Home</button>
    </div>
  ) : !chapter || loadedChapter !== chapter.id ? (
    <p className="hw-sm-page-loading" role="status">Opening the chapter…</p>
  ) : previewHtml ? (
    <div className="hw-sm-page-preview">
      <button type="button" className="hw-sm-textbtn" onClick={() => desk.patch({ previewHtml: "" })}>Back to editing</button>
      <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: previewHtml }} />
    </div>
  ) : (
    <ChapterEditor
      key={chapter.id}
      boot={boot}
      chapter={chapter}
      content={chapterHtml}
      onState={(next) => desk.patch({ saveState: next })}
      onError={(message) => desk.patch({ saveError: message })}
      onSaved={(id, modifiedGmt, wordCount, title, html) => {
        desk.patch({ chapterHtml: html });
        desk.patchChapterRow(id, { title, modified_gmt: modifiedGmt, word_count: wordCount });
      }}
      onCapture={(name, type) => void desk.saveEntity({ entity_type: type, name }).catch(desk.fail)}
      onPreview={() => {
        void postManager(boot, "hw_story_manager_preview", { chapter_id: String(chapter.id) })
          .then((data) => desk.patch({ previewHtml: String(data.html || "") }))
          .catch(desk.fail);
      }}
    />
  );

  const outlineSurface = noChapters && !(payload.tree.volumes || []).length ? (
    <DeskEmpty sentence="Outline shows the volumes, arcs, and chapters of this story." verb="Add chapter" placeholder="Chapter title" onAdd={(title) => desk.addChapter(title, null).catch(desk.fail)} />
  ) : (
    <StructureTree
      tree={payload.tree}
      variant="outline"
      currentId={chapterId}
      onOpen={(id) => void desk.openChapter(id).catch(desk.fail)}
      onMove={(id, target) => void desk.moveChapterTo(id, target).catch(desk.fail)}
      onAddChapter={(title, slot) => desk.addChapter(title, slot).catch(desk.fail)}
      onAddVolume={(title) => desk.addVolume(title).catch(desk.fail)}
      onAddArc={(volumeId, title) => desk.addArc(volumeId, title).catch(desk.fail)}
      onRename={(kind, id, title) => desk.renameGroup(kind, id, title).catch(desk.fail)}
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
      onOpen={desk.openRecord}
      onSaveMarker={(marker: MarkerDraft) => {
        void desk.saveEntity({
          id: marker.id,
          entity_type: "timeline_event",
          name: marker.name,
          summary: marker.summary,
          body: marker.body || "",
          sort_order: marker.sort_order,
          updated_at: marker.updated_at,
          attrs: markerAttrs(marker),
        }, false).catch(desk.fail);
      }}
      onLinkMarker={(markerId: number, target: LinkTarget, role = "timeline") => {
        void postManager(boot, "hw_story_manager_link_set", {
          from_kind: "entity",
          from_id: String(markerId),
          to_kind: target.kind === "entity" ? "entity" : target.kind,
          to_id: String(target.id),
          link_role: role,
        }).then((data) => desk.setLinks(data)).catch(desk.fail);
      }}
      onUnlink={(linkId: number) => {
        void postManager(boot, "hw_story_manager_link_unset", { id: String(linkId) })
          .then((data) => desk.setLinks(data))
          .catch(desk.fail);
      }}
      onMigrateMarkers={(markers: MarkerDraft[]) => {
        void (async () => {
          for (const marker of markers) {
            await desk.saveEntity({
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
        })().catch(desk.fail);
      }}
      onSaveAxisTicks={(ticks: AxisTick[], existingId?: number) => {
        const existing = payload.entities.find((row) => row.id === existingId);
        void desk.saveEntity({
          id: existingId,
          entity_type: "timeline_event",
          name: "Axis scale",
          summary: "Story-relative axis scale labels",
          body: "",
          sort_order: 0,
          updated_at: existing?.updated_at,
          attrs: { kind: "axis_scale", ticks: JSON.stringify(ticks) },
        }, false).catch(desk.fail);
      }}
    />
  );

  const recordTabs: { id: typeof recordsTab; label: string; rows: EntityRow[]; create: CreateKind; noun: string; empty: string }[] = [
    { id: "characters", label: "Characters", rows: characters, create: "character", noun: "character", empty: "No characters yet." },
    { id: "locations", label: "Locations", rows: locations, create: "location", noun: "location", empty: "No locations yet." },
    { id: "threads", label: "Threads", rows: threads, create: "plot_thread", noun: "thread", empty: "No plot threads yet." },
    { id: "world", label: "World", rows: worldEntries, create: "world_entry", noun: "world entry", empty: "No world entries yet." },
  ];
  if (outlineItems.length) {
    recordTabs.push({ id: "outline", label: "Outline notes", rows: outlineItems, create: "outline_item", noun: "outline note", empty: "No outline notes." });
  }
  const activeTab = recordTabs.find((tab) => tab.id === recordsTab) || recordTabs[0];

  const recordsSurface = creating ? (
    <CreatePanel
      kind={creating}
      chapters={chapters}
      stages={stages}
      categories={worldCategory ? [worldCategory, ...categories.filter((name) => name !== worldCategory)] : categories}
      onCancel={() => desk.patch({ creating: null })}
      onChapter={(title) => void desk.addChapter(title, null).catch(desk.fail)}
      onEntity={(fields) => void desk.saveEntity(fields).then(() => desk.patch({ creating: null })).catch(desk.fail)}
      onNote={(title, body) => {
        if (!chapter) return;
        void desk.saveChapterNote({ title, body }, chapter.id).then(() => desk.patch({ creating: null })).catch(desk.fail);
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
      onBack={() => desk.patch({ entityId: null })}
      onOpen={desk.openRecord}
      onSave={(next) => void desk.saveEntity(next).catch(desk.fail)}
      onDelete={() => {
        if (!window.confirm(`Delete “${entity.name}”?`)) return;
        void desk.deleteEntity(entity.id).catch(desk.fail);
      }}
      onLink={(toKind, toId, role) => {
        const fromIsChapter = toKind === "chapter";
        void postManager(boot, "hw_story_manager_link_set", {
          from_kind: fromIsChapter ? "chapter" : "entity",
          from_id: String(fromIsChapter ? toId : entity.id),
          to_kind: fromIsChapter ? "entity" : toKind,
          to_id: String(fromIsChapter ? entity.id : toId),
          link_role: role,
        }).then((data) => desk.setLinks(data)).catch(desk.fail);
      }}
      onUnlink={(id) => {
        void postManager(boot, "hw_story_manager_link_unset", { id: String(id) })
          .then((data) => desk.setLinks(data))
          .catch(desk.fail);
      }}
      onUpload={(file) => {
        void postManager(boot, "hw_story_manager_media_upload", { file })
          .then((data) => desk.saveEntity({ ...entity, media_id: Number(data.media_id || 0) }))
          .catch(desk.fail);
      }}
      onAddPlot={(name) => void desk.addPlotForCharacter(name).catch(desk.fail)}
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
          if (!id) return;
          const linked = await postManager(boot, "hw_story_manager_link_set", {
            from_kind: "entity",
            from_id: String(entity.id),
            to_kind: "chapter",
            to_id: String(id),
            link_role: "drafted",
          });
          desk.setLinks(linked);
          desk.rememberChapter({ id, title: entity.name, status: "draft" });
          await desk.openChapter(id);
        })().catch(desk.fail);
      }}
    />
  ) : (
    <section className="hw-sm-desk-records" aria-label="Records">
      <div className="hw-sm-records-tabs" role="tablist" aria-label="Record type">
        {recordTabs.map((tab) => (
          <button
            key={tab.id}
            type="button"
            role="tab"
            aria-selected={activeTab.id === tab.id}
            className={activeTab.id === tab.id ? "is-active" : ""}
            onClick={() => desk.patch({ recordsTab: tab.id })}
          >
            {tab.label}
          </button>
        ))}
      </div>
      {activeTab.id === "world" ? (
        <WorldIndex
          categories={categories}
          entries={worldEntries}
          category={worldCategory}
          onCategory={(name) => desk.patch({ worldCategory: name })}
          onOpen={(id) => desk.openRecord("world_entry", id)}
          onCreate={() => desk.patch({ creating: "world_entry" })}
          onCustom={(name) => void desk.changeWorldCategory(name, "add").catch(desk.fail)}
          onDelete={(name) => void desk.changeWorldCategory(name, "delete").catch(desk.fail)}
          onDeleteEntries={(name) => void desk.deleteWorldEntries(name).catch(desk.fail)}
        />
      ) : activeTab.rows.length === 0 ? (
        <div className="hw-sm-desk-empty">
          <p>{activeTab.empty}</p>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => desk.patch({ creating: activeTab.create })}>Add {activeTab.noun}</button>
        </div>
      ) : (
        <>
          <ul className="hw-sm-records-list">
            {activeTab.rows.map((row) => (
              <li key={row.id}>
                <button type="button" onClick={() => desk.patch({ entityId: row.id })}>
                  <strong>{row.name || "Untitled"}</strong>
                  <span>{row.summary || row.attrs?.role || row.attrs?.kind || row.status || ""}</span>
                </button>
              </li>
            ))}
          </ul>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary hw-sm-records-add" onClick={() => desk.patch({ creating: activeTab.create })}>
            Add {activeTab.noun}
          </button>
        </>
      )}
    </section>
  );

  const utilitySurface = utility === "details" ? (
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
            desk.replacePayload(data);
            desk.patch({ notice: "Story details saved." });
          })
          .catch(desk.fail);
      }}
    />
  ) : utility === "import" ? (
    <ImportPanel
      boot={boot}
      onClose={() => desk.patch({ utility: null })}
      onDone={async () => {
        await desk.refresh();
        desk.patch({ utility: null });
      }}
    />
  ) : utility === "publishing" ? (
    <PublishingCadence
      release={payload.release}
      onCadence={(everyDays, time) => desk.release({ op: "cadence", every_days: String(everyDays), time })}
      onBackToOverview={() => desk.goMode("overview")}
    />
  ) : null;

  const lastChapterId = readLastChapter(storyId);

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
      onOpenChapter={(id) => void desk.openChapter(id).catch(desk.fail)}
      onAddChapter={(title, slot) => desk.addChapter(title, slot).catch(desk.fail)}
      onMode={(next) => desk.goMode(next)}
      onMove={(id, target) => void desk.moveChapterTo(id, target).catch(desk.fail)}
      onAddVolume={(title) => desk.addVolume(title).catch(desk.fail)}
      onAddArc={(volumeId, title) => desk.addArc(volumeId, title).catch(desk.fail)}
      onRename={(kind, id, title) => desk.renameGroup(kind, id, title).catch(desk.fail)}
      onSchedule={(id, when) => desk.release({ op: "set", chapter_id: String(id), schedule: when })}
      onClearSchedule={(id) => desk.release({ op: "clear", chapter_id: String(id) })}
      onCadence={(everyDays, time) => desk.release({ op: "cadence", every_days: String(everyDays), time })}
    />
  );

  const mapSurface = (
    <section className="hw-sm-desk-empty" aria-label="Map">
      <p>No maps on this story yet.</p>
    </section>
  );

  const center = utility ? utilitySurface
    : mode === "overview" ? overviewSurface
      : mode === "outline" ? outlineSurface
        : mode === "timeline" ? timelineSurface
          : mode === "records" ? recordsSurface
            : mode === "map" ? mapSurface
              : writeSurface;

  const writing = mode === "write" && !utility;
  const chipError = saveError || (saveState === "failed" ? "The last save did not reach the server. Your text is kept on this device." : "") || notice;
  const inspectorSections = !entity && chapter ? [
    chapter.summary ? { id: "summary", title: "Summary", children: <p>{chapter.summary}</p> } : null,
    chapter.purpose ? { id: "purpose", title: "Purpose", children: <p>{chapter.purpose}</p> } : null,
    chapter.links?.some((link) => link.name) ? {
      id: "links",
      title: "Links",
      children: (
        <InspectorLinks
          items={chapter.links.filter((link) => link.name).map((link) => ({
            id: `${link.kind}-${link.id}`,
            label: link.name,
            kind: kindLabel(link.kind),
          }))}
        />
      ),
    } : null,
  ].filter((section) => section != null) : entity?.summary ? [
    { id: "summary", title: "Summary", children: <p>{entity.summary}</p> },
  ] : undefined;
  const inspectorTitle = entity ? (entity.name || "Untitled") : chapter ? (chapter.title || "Untitled chapter") : storyTitle;
  const inspectorBadge = entity
    ? kindLabel(entity.entity_type)
    : chapter
      ? chapterStatusLabel(chapter.status)
      : storyStatusLabel(payload.story.story_status);

  const chip = (
    <div className="hw-sm-chip-wrap">
      <p className={`hw-sm-chip${saveState === "failed" ? " is-failed" : ""}`} role="status" aria-live="polite">
        <span className="hw-sm-chip-state">{saveLabel(saveState)}</span>
      </p>
      {chipError ? <p className="hw-sm-chip-error" role="alert">{chipError}</p> : null}
    </div>
  );

  const manuscript = (
    <StructureTree
      tree={payload.tree}
      variant="binder"
      currentId={chapterId}
      onOpen={(id) => {
        void desk.openChapter(id).catch(desk.fail);
        closePhoneRail();
      }}
      onMove={(id, target) => void desk.moveChapterTo(id, target).catch(desk.fail)}
      onAddChapter={(title) => desk.addChapter(title, null).then(closePhoneRail).catch(desk.fail)}
    />
  );

  const rootClass = [
    "hw-sm",
    "hw-sm-desk",
    "hw-desk",
    `hw-sm--${shell}`,
    `hw-sm-desk--${utility ? "utility" : mode}`,
    railCollapsed ? "no-binder" : "has-binder",
    notesOpen ? "has-notes" : "",
    zen ? "is-zen" : "",
    phone ? "is-phone" : "",
  ].filter(Boolean).join(" ");

  const modeBack = mode === "write" ? "the page" : mode === "overview" ? "home" : mode === "records" ? "records" : (DESK_MODES.find((item) => item.id === mode)?.label.toLowerCase() || "the desk");

  return (
    <div className={rootClass}>
      {zen ? (
        <>
          <button type="button" className="hw-sm-zen-edge" onClick={() => desk.patch({ zen: false })} aria-label="Show manuscript and modes">
            Show tools
          </button>
          <div className="hw-sm-zen-chip">{chip}</div>
        </>
      ) : (
        <header className="hw-sm-bar topbar" aria-label="Story Manager">
          {phone ? (
            <button
              type="button"
              className="hw-sm-iconbtn hw-sm-iconbtn--binder"
              aria-label={railCollapsed ? "Open manuscript" : "Close manuscript"}
              aria-expanded={!railCollapsed}
              onClick={() => desk.patch({ railCollapsed: !railCollapsed })}
            />
          ) : null}
          {mode !== "overview" ? (
            <button type="button" className="back" onClick={() => desk.goMode("overview")}>
              <BackIcon />
              Back to overview
            </button>
          ) : null}
          <span className="hw-sm-bar-story story-name" title={storyTitle}>{storyTitle}</span>
          <nav className="hw-sm-modes seg" role="tablist" aria-label="Modes">
            {DESK_MODES.map((item) => (
              <button
                key={item.id}
                type="button"
                role="tab"
                className={mode === item.id && !utility ? "on" : ""}
                aria-selected={mode === item.id && !utility}
                onClick={() => desk.goMode(item.id)}
              >
                {item.label}
              </button>
            ))}
          </nav>
          <span className="sp" />
          {chip}
          <div className="hw-sm-bar-end">
            <button
              type="button"
              className="btn"
              onClick={() => desk.patch({ zen: true, notesOpen: false, ...(phone ? { railCollapsed: true } : {}) })}
            >
              Focus
            </button>
            <details className="hw-sm-storymenu" ref={storyMenu}>
              <summary>Story</summary>
              <div className="hw-sm-storymenu-list" onClick={closeStoryMenu}>
                <button type="button" onClick={() => desk.patch({ utility: "details" })}>Story details</button>
                <button type="button" onClick={() => desk.patch({ utility: "publishing" })}>Release rhythm</button>
                <button type="button" onClick={() => desk.patch({ utility: "import" })}>Import chapters</button>
                {payload.exits.public ? <a href={payload.exits.public}>View story</a> : null}
                {!isFocusShell && focusEnabled && focusUrl ? <a href={focusUrl}>Full-screen desk</a> : null}
                {isFocusShell && manageUrl ? <a href={manageUrl}>Exit to Studio</a> : null}
                {payload.exits.stories ? <a href={payload.exits.stories}>My stories</a> : null}
              </div>
            </details>
          </div>
        </header>
      )}
      <div className="hw-sm-desk-body desk-body">
        {zen || phone ? null : (
          <Pane
            label="Manuscript"
            side="start"
            width={railWidth}
            collapsed={railCollapsed}
            onCollapsedChange={(next) => desk.patch({ railCollapsed: next })}
            onWidthChange={(next) => desk.patch({ railWidth: next })}
          >
            <div className="pane-b">
              <h2 className="section-label">Manuscript</h2>
              {manuscript}
            </div>
          </Pane>
        )}
        {phone && !zen ? (
          <aside className={`hw-sm-binder2${railCollapsed ? " is-closed" : " is-open"}`} aria-label="Manuscript">
            {railCollapsed ? null : (
              <>
                <div className="hw-sm-binder2-head">
                  <span>Manuscript</span>
                  <button type="button" className="hw-sm-iconbtn hw-sm-iconbtn--close" aria-label="Close manuscript" onClick={() => desk.patch({ railCollapsed: true })} />
                </div>
                {manuscript}
              </>
            )}
          </aside>
        ) : null}
        {phone && !railCollapsed && !zen ? (
          <button type="button" className="hw-sm-sheet-scrim" aria-label="Close manuscript" onClick={() => desk.patch({ railCollapsed: true })} />
        ) : null}
        <main className="hw-sm-paper2" aria-label={writing ? "Chapter page" : "Story"}>
          <SmCoach />
          {utility ? (
            <button type="button" className="hw-sm-textbtn hw-sm-paper2-back" onClick={() => desk.patch({ utility: null })}>
              Back to {modeBack}
            </button>
          ) : null}
          <div className={`hw-sm-paper2-col${writing ? " is-page" : ""}${mode === "timeline" && !utility ? " is-wide" : ""}`}>
            <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading…</p>}>{center}</Suspense>
          </div>
          {writing && chapter && loadedChapter === chapter.id && !previewHtml ? (
            <div className="hw-sm-paper-edge">
              <button type="button" className="hw-sm-btn" onClick={() => desk.addNote()}>Add note</button>
              {chapterNoteCount > 0 && !notesOpen ? (
                <button type="button" className="hw-sm-textbtn" onClick={() => desk.patch({ notesFocusId: null, notesOpen: true })}>
                  {chapterNoteCount} {chapterNoteCount === 1 ? "note" : "notes"}
                </button>
              ) : null}
            </div>
          ) : null}
        </main>
        {zen || phone ? null : (
          <Pane
            label="Inspector"
            side="end"
            width={inspectorWidth}
            collapsed={inspectorCollapsed}
            onCollapsedChange={(next) => desk.patch({ inspectorCollapsed: next })}
            onWidthChange={(next) => desk.patch({ inspectorWidth: next })}
          >
            <Inspector title={inspectorTitle} badge={inspectorBadge || undefined} sections={inspectorSections}>
              {!entity && chapter && typeof chapter.word_count === "number" ? <p>{chapter.word_count} words</p> : null}
            </Inspector>
          </Pane>
        )}
        {notesOpen && phone ? (
          <button type="button" className="hw-sm-sheet-scrim hw-sm-sheet-scrim--right" aria-label="Close notes" onClick={() => desk.patch({ notesOpen: false })} />
        ) : null}
        {notesOpen ? (
          <NotesSheet
            chapter={chapter}
            chapters={chapters}
            notes={payload.notes}
            links={payload.links}
            addToken={notesAddToken}
            focusNoteId={notesFocusId}
            onSave={desk.saveChapterNote}
            onDelete={desk.deleteNote}
            onJump={(id, noteId) => {
              desk.patch({ notesFocusId: noteId });
              void desk.openChapter(id).catch(desk.fail);
            }}
            onClose={() => desk.patch({ notesOpen: false })}
          />
        ) : null}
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
          Apply a repeating cadence to unpublished chapters. Per-chapter dates are edited on Home. Click Released, Slated, or Unscheduled on a row.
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
      <p className="hw-sm-home-structure-hint">
        <button type="button" className="hw-sm-textbtn" onClick={onBackToOverview}>
          Back to Home
        </button>
      </p>
    </section>
  );
}
