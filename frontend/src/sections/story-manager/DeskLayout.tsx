import { lazy, Suspense, useEffect, useMemo, useRef, useState } from "react";
import { Pane } from "../../shared/h3/Pane";
import { BackIcon, SearchIcon } from "../../shared/h3/desk-icons";
import { SmCoach } from "./SmCoach";
import { StructureTree } from "./StructureTree";
import { postManager } from "./api";
import { useDesk } from "./deskContext";
import { deskShellExit, focusDeskHref } from "./deskUrl";
import { ShortcutsSheet } from "./ShortcutsSheet";
import { ChapterEditor, DeskRail, DeskSearch, DetailsView, ImportPanel, MapView, StoryMapView } from "./deskViews";
import { useDeskHotkeys } from "./deskHotkeys";
import { flattenChapters, storyStatusLabel } from "./format";
import { DeskInspector } from "./inspector/DeskInspector";
import { DESK_MODES, type SaveState } from "./types";
import { markerAttrs, type AxisTick, type MarkerDraft } from "./views/storyMapMarkers";
import { Overview } from "./views/Overview";

const DeskZoom = lazy(() => import("./DeskZoom").then((mod) => ({ default: mod.DeskZoom })));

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
    boot, phone, payload, mode, utility, chapterId, entityId, railCollapsed, inspectorCollapsed, railWidth, inspectorWidth,
    notesAddToken, notesFocusId, zen, chapterHtml, loadedChapter, saveState, saveError,
    notice, previewHtml,
  } = desk;
  const storyMenu = useRef<HTMLDetailsElement | null>(null);
  const railSheet = useRef<HTMLElement | null>(null);
  const shell = boot.shell || "embedded";
  const isFocusShell = shell === "focus";
  const focusEnabled = boot.focusEnabled !== false;
  const storyId = boot.storyId || payload.story?.id || 0;
  const focusUrl = boot.focusUrl || payload.exits.focus || (focusEnabled && storyId > 0 ? `/studio/write/?story_id=${storyId}` : "");
  const manageUrl = boot.manageUrl || payload.exits.manage || "";

  const chapters = useMemo(() => flattenChapters(payload.tree), [payload.tree]);
  const stages = payload.entities.filter((row) => row.entity_type === "outline_stage");
  const chapter = chapters.find((row) => row.id === chapterId) || null;
  const entity = payload.entities.find((row) => row.id === entityId) || null;
  const storyTitle = payload.story.title || "Untitled story";
  const noChapters = chapters.length === 0;

  const [shortcutsOpen, setShortcutsOpen] = useState(false);
  const [zoomUrl, setZoomUrl] = useState("");
  useDeskHotkeys({
    toggleShortcuts: () => setShortcutsOpen((open) => !open),
    shortcutsOpen,
    closeShortcuts: () => setShortcutsOpen(false),
  });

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
    if (!phone || railCollapsed || zen) return;
    const close = railSheet.current?.querySelector<HTMLElement>(".hw-sm-iconbtn--close");
    close?.focus();
  }, [phone, railCollapsed, zen]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || event.defaultPrevented) return;
      if (phone && !railCollapsed) desk.patch({ railCollapsed: true });
      else if (zen) desk.patch({ zen: false });
      else return;
      event.preventDefault();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [desk, phone, railCollapsed, zen]);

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
      entities={payload.entities}
      onState={(next) => desk.patch({ saveState: next })}
      onError={(message) => desk.patch({ saveError: message })}
      onSaved={(id, modifiedGmt, wordCount, title, html) => {
        desk.patch({ chapterHtml: html });
        desk.patchChapterRow(id, { title, modified_gmt: modifiedGmt, word_count: wordCount });
      }}
      onLinks={(links) => desk.setLinks({ links })}
      onOpenEntry={desk.openRecord}
      onCreateEntry={(name, type) => desk.saveEntity({ entity_type: type, name, summary: "" }, false)}
      onCapture={(name, type) => void desk.captureSelection(name, type).catch(desk.fail)}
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
      selectedId={entity?.entity_type === "timeline_event" ? entity.id : null}
      onSelect={(id) => desk.openRecord("timeline_event", id)}
      onSaveMarker={(marker: MarkerDraft, focus = false) => {
        void desk.saveEntity({
          id: marker.id,
          entity_type: "timeline_event",
          name: marker.name,
          summary: marker.summary,
          body: marker.body || "",
          sort_order: marker.sort_order,
          updated_at: marker.updated_at,
          attrs: markerAttrs(marker),
        }, focus).catch(desk.fail);
      }}
      onMigrateMarkers={(markers: MarkerDraft[]) => {
        void desk.saveEntities(markers.map((marker) => ({
          id: marker.id,
          entity_type: "timeline_event",
          name: marker.name,
          summary: marker.summary,
          body: marker.body || "",
          sort_order: marker.sort_order,
          updated_at: marker.updated_at,
          attrs: markerAttrs(marker),
        }))).catch(desk.fail);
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
  ) : null;

  const lastChapterId = readLastChapter(storyId);

  const overviewSurface = (
    <Overview
      storyTitle={storyTitle}
      author={payload.story.author || ""}
      coverUrl={payload.story.cover_url || payload.details.cover_url || ""}
      synopsis={payload.story.synopsis || payload.details.synopsis || ""}
      genres={payload.story.genres || []}
      storyStatus={payload.story.story_status || payload.details.story_status || ""}
      formatLabel={payload.story.format_label || ""}
      progress={payload.progress}
      strip={payload.strip}
      brief={payload.brief}
      attention={payload.attention || []}
      recent={payload.recent || []}
      chapters={chapters}
      continueChapter={payload.continue_chapter}
      lastChapterId={lastChapterId}
      release={payload.release}
      onOpenChapter={(id) => void desk.openChapter(id).catch(desk.fail)}
      onOpenEditor={(id) => {
        const href = focusDeskHref(focusUrl, { mode: "write", chapterId: id, entryId: null, utility: null });
        if (href) setZoomUrl(href);
        else void desk.openChapter(id).catch(desk.fail);
      }}
      onAddChapter={(title, slot) => desk.addChapter(title, slot).catch(desk.fail)}
      onMode={(next) => desk.goMode(next)}
      onMove={(id, target) => void desk.moveChapterTo(id, target).catch(desk.fail)}
      onCadence={(everyDays, time) => desk.release({ op: "cadence", every_days: String(everyDays), time })}
      search={(
        <Suspense fallback={<div className="cmd"><SearchIcon /><input type="search" placeholder="Search chapters, codex, commands" aria-label="Search chapters, codex, commands" readOnly /></div>}>
          <DeskSearch
            quiet
            onOpenShortcuts={() => setShortcutsOpen(true)}
            label="Search chapters, codex, commands"
            placeholder="Search chapters, codex, commands"
          />
        </Suspense>
      )}
      onBrief={(next) => desk.saveBrief(next)}
      onAttention={(item) => {
        if (item.target === "chapter" && item.target_id) void desk.openChapter(item.target_id).catch(desk.fail);
        else desk.patch({ utility: "details" });
      }}
      onOpenRecent={(item) => {
        if (item.kind === "chapter") void desk.openChapter(item.id).catch(desk.fail);
        else desk.openRecord(item.kind, item.id);
      }}
    />
  );

  const mapSurface = <MapView />;

  const activeUtility = utility === "publishing" ? null : utility;
  const center = activeUtility ? utilitySurface
    : mode === "overview" ? overviewSurface
      : mode === "outline" ? outlineSurface
        : mode === "timeline" ? timelineSurface
          : mode === "map" ? mapSurface
            : writeSurface;

  const inspectorNode = (
    <DeskInspector
      storyTitle={storyTitle}
      storyBadge={storyStatusLabel(payload.story.story_status)}
      chapter={chapter || null}
      chapters={chapters}
      entities={payload.entities}
      notes={payload.notes}
      links={payload.links}
      addToken={notesAddToken}
      focusNoteId={notesFocusId}
      entity={entity}
      stages={stages}
      onSaveMeta={(id, summary, purpose) => void desk.saveChapterMeta(id, summary, purpose).catch(desk.fail)}
      onSaveNote={desk.saveChapterNote}
      onDeleteNote={desk.deleteNote}
      onJump={(id, noteId) => {
        desk.patch({ notesFocusId: noteId, entityId: null, inspectorCollapsed: false });
        void desk.openChapter(id, { keepMode: true }).catch(desk.fail);
      }}
      onOpen={desk.openRecord}
      onLink={(fromKind, fromId, toKind, toId, role) => {
        void desk.linkPair(fromKind, fromId, toKind, toId, role).catch(desk.fail);
      }}
      onUnlink={(id) => void desk.unlink(id).catch(desk.fail)}
      onSaveEntity={(next) => void desk.saveEntity(next, false).catch(desk.fail)}
      onDeleteEntity={() => {
        if (!entity) return;
        if (!window.confirm(`Delete “${entity.name}”?`)) return;
        void desk.deleteEntity(entity.id).catch(desk.fail);
      }}
      onShowChapter={() => desk.patch({ entityId: null, inspectorCollapsed: false })}
      onUpload={(file) => {
        if (!entity) return;
        void postManager(boot, "hw_story_manager_media_upload", { file })
          .then((data) => desk.saveEntity({ ...entity, media_id: Number(data.media_id || 0) }, false))
          .catch(desk.fail);
      }}
      onAddPlot={(name) => void desk.addPlotForCharacter(name).catch(desk.fail)}
      onConvert={() => {
        if (!entity) return;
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
          await desk.linkPair("entity", entity.id, "chapter", id, "drafted");
          desk.rememberChapter({ id, title: entity.name, status: "draft" });
          await desk.openChapter(id);
        })().catch(desk.fail);
      }}
    />
  );

  const writing = mode === "write" && !activeUtility;
  const chipError = saveError || (saveState === "failed" ? "The last save did not reach the server. Your text is kept on this device." : "") || notice;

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

  const homeOnly = !zen && mode === "overview" && !activeUtility;
  const rootClass = [
    "hw-sm",
    "hw-sm-desk",
    "hw-desk",
    `hw-sm--${shell}`,
    `hw-sm-desk--${activeUtility ? "utility" : mode}`,
    homeOnly ? "is-studio-home" : "",
    zoomUrl ? "is-opening" : "",
    railCollapsed ? "no-binder" : "has-binder",
    zen ? "is-zen" : "",
    phone ? "is-phone" : "",
  ].filter(Boolean).join(" ");

  const modeBack = mode === "write" ? "the page" : mode === "overview" ? "home" : (DESK_MODES.find((item) => item.id === mode)?.label.toLowerCase() || "the desk");
  const shellExit = deskShellExit({
    shell,
    focusEnabled,
    focusUrl,
    manageUrl,
    mode,
    chapterId,
    entryId: entityId,
    utility,
  });
  if (shellExit) return null;

  return (
    <div className={rootClass}>
      {zen ? (
        <>
          <button type="button" className="hw-sm-zen-edge" onClick={() => desk.patch({ zen: false })} aria-label="Show the rail and modes">
            Show tools
          </button>
          <div className="hw-sm-zen-chip">{chip}</div>
        </>
      ) : homeOnly ? null : (
        <header className="hw-sm-bar topbar" aria-label="Story Manager">
          {phone ? (
            <button
              type="button"
              className="hw-sm-iconbtn hw-sm-iconbtn--binder"
              aria-label={railCollapsed ? "Open rail" : "Close rail"}
              aria-expanded={!railCollapsed}
              onClick={() => desk.patch({ railCollapsed: !railCollapsed, ...(railCollapsed ? { inspectorCollapsed: true } : {}) })}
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
                className={mode === item.id && !activeUtility ? "on" : ""}
                aria-selected={mode === item.id && !activeUtility}
                onClick={() => desk.goMode(item.id)}
              >
                {item.label}
              </button>
            ))}
          </nav>
          <Suspense fallback={<div className="cmd"><SearchIcon /><input type="search" placeholder="Search" aria-label="Search chapters, codex, and commands" readOnly /></div>}>
            <DeskSearch onOpenShortcuts={() => setShortcutsOpen(true)} />
          </Suspense>
          <span className="sp" />
          {chip}
          <div className="hw-sm-bar-end">
            <button
              type="button"
              className="btn"
              onClick={() => desk.patch({ zen: true, ...(phone ? { railCollapsed: true, inspectorCollapsed: true } : {}) })}
            >
              Focus
            </button>
            <details className="hw-sm-storymenu" ref={storyMenu}>
              <summary>Story</summary>
              <div className="hw-sm-storymenu-list" onClick={closeStoryMenu}>
                {payload.exits.public ? <a href={payload.exits.public}>View story</a> : null}
                {!isFocusShell && focusEnabled && focusUrl ? <a href={focusUrl}>Full-screen desk</a> : null}
                {isFocusShell && manageUrl ? <a href={manageUrl}>Exit to Studio</a> : null}
                {payload.exits.stories ? <a href={payload.exits.stories}>My stories</a> : null}
              </div>
            </details>
          </div>
        </header>
      )}
      {homeOnly ? (
        <div className="hw-sm-home-stage">
          <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading…</p>}>{overviewSurface}</Suspense>
          <SmCoach />
        </div>
      ) : null}
      {homeOnly ? null : (
      <div className="hw-sm-desk-body desk-body">
        {zen || phone ? null : (
          <Pane
            label="Rail"
            side="start"
            width={railWidth}
            collapsed={railCollapsed}
            onCollapsedChange={(next) => desk.patch({ railCollapsed: next })}
            onWidthChange={(next) => desk.patch({ railWidth: next })}
          >
            <Suspense fallback={<div className="pane-b">{manuscript}</div>}>
              <DeskRail manuscript={manuscript} />
            </Suspense>
          </Pane>
        )}
        {phone && !zen ? (
          <aside ref={railSheet} className={`hw-sm-binder2${railCollapsed ? " is-closed" : " is-open"}`} aria-label="Rail">
            {railCollapsed ? null : (
              <>
                <div className="hw-sm-binder2-head">
                  <span>Rail</span>
                  <button type="button" className="hw-sm-iconbtn hw-sm-iconbtn--close" aria-label="Close rail" onClick={() => desk.patch({ railCollapsed: true })} />
                </div>
                <Suspense fallback={<div className="pane-b">{manuscript}</div>}>
                  <DeskRail manuscript={manuscript} />
                </Suspense>
              </>
            )}
          </aside>
        ) : null}
        {phone && !railCollapsed && !zen ? (
          <button type="button" className="hw-sm-sheet-scrim" aria-label="Close rail" onClick={() => desk.patch({ railCollapsed: true })} />
        ) : null}
        <main className="hw-sm-paper2" aria-label={writing ? "Chapter page" : "Story"}>
          <SmCoach />
          {activeUtility ? (
            <button type="button" className="hw-sm-textbtn hw-sm-paper2-back" onClick={() => desk.patch({ utility: null })}>
              Back to {modeBack}
            </button>
          ) : null}
          <div className={`hw-sm-paper2-col${writing ? " is-page" : ""}${(mode === "timeline" || mode === "map") && !activeUtility ? " is-wide" : ""}`}>
            <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading…</p>}>{center}</Suspense>
          </div>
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
            {inspectorNode}
          </Pane>
        )}
        {phone && !zen ? (
          <aside className="hw-sm-sheet hw-sm-sheet--inspector" aria-label="Inspector">
            <div className="hw-sm-sheet-handle" aria-hidden="true"><i /></div>
            {inspectorNode}
          </aside>
        ) : null}
      </div>
      )}
      {phone && !zen && !homeOnly ? (
        <nav className="hw-sm-modebar" aria-label="Modes">
          {DESK_MODES.map((item) => (
            <button
              key={item.id}
              type="button"
              className={mode === item.id && !activeUtility ? "on" : ""}
              aria-current={mode === item.id && !activeUtility ? "page" : undefined}
              onClick={() => desk.goMode(item.id)}
            >
              {item.label}
            </button>
          ))}
        </nav>
      ) : null}
      {zoomUrl ? <Suspense fallback={null}><DeskZoom url={zoomUrl} /></Suspense> : null}
      {shortcutsOpen ? <ShortcutsSheet onClose={() => setShortcutsOpen(false)} /> : null}
    </div>
  );
}
