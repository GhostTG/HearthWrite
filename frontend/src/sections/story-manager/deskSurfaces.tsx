import { lazy, Suspense } from "react";
import { SearchIcon } from "../../shared/h3/desk-icons";
import { StructureTree } from "./StructureTree";
import { postManager } from "./api";
import { focusDeskHref } from "./deskUrl";
import { ChapterEditor, DeskSearch, DetailsView, ImportPanel, StoryMapView } from "./deskViews";
import { markerAttrs, type MarkerDraft } from "./views/storyMapMarkers";
import { Overview } from "./views/Overview";
import { readLastChapter, rememberSitePalette, saveLabel, type DeskScope } from "./deskScope";
import { DeskEmpty } from "./deskLayoutParts";
import { QuietBoundary } from "./StoryManagerApp";

const OutlineBoard = lazy(() => import("./outline/OutlineBoard").then((m) => ({ default: m.OutlineBoard })));
const ExportPanel = lazy(() => import("./export/ExportPanel").then((m) => ({ default: m.ExportPanel })));

export function WriteSurface({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload, chapter, chapterId, zen, chapterHtml, loadedChapter, saveState, previewHtml, noChapters, restorePayload, enterFocus, setChapterEditor } = s;
  return noChapters ? (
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
      <h1 className="hw-sm-page-title">{chapter?.title || "Untitled chapter"}</h1>
      <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: previewHtml }} />
    </div>
  ) : (
    <ChapterEditor
      key={chapter.id}
      boot={boot}
      chapter={chapter}
      zen={zen}
      restorePayload={restorePayload}
      content={chapterHtml}
      entities={payload.entities}
      saveLabel={saveLabel(saveState)}
      onFocusMode={zen ? undefined : enterFocus}
      onState={(next) => desk.patch({ saveState: next })}
      onError={(message) => desk.patch({ saveError: message })}
      onEditorReady={setChapterEditor}
      onSaved={(id, modifiedGmt, wordCount, title, html) => {
        desk.patch({ chapterHtml: html });
        desk.patchChapterRow(id, { title, modified_gmt: modifiedGmt, word_count: wordCount });
      }}
      onLinks={(links) => desk.setLinks({ links })}
      onOpenEntry={desk.openRecord}
      onOpenDossier={(kind, id) => {
        desk.goMode("pieces", { railTab: "codex" });
        desk.openRecord(kind, id);
      }}
      onCreateEntry={(name, type) => desk.saveEntity({ entity_type: type, name, summary: "" }, false)}
      onCapture={(name, type) => void desk.captureSelection(name, type).catch(desk.fail)}
      onWords={(count) => desk.patchChapterRow(chapter.id, { word_count: count })}
      onPreview={(html, title) => {
        const named = title.trim() || chapter.title || "Untitled chapter";
        if (named !== chapter.title) desk.patchChapterRow(chapter.id, { title: named });
        void postManager(boot, "hw_story_manager_preview", { chapter_id: String(chapter.id), content: html })
          .then((data) => desk.patch({ previewHtml: String(data.html || "") }))
          .catch(desk.fail);
      }}
    />
  );
}

export function OutlineSurface({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload, chapters, chapterId, scheduleEditId, setScheduleEditId } = s;
  const outlineBody = (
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
      scheduleEditId={scheduleEditId}
      onEditSchedule={(id) => setScheduleEditId((current) => (current === id ? null : id))}
      onSchedule={(id, when) => desk.release({ op: "set", chapter_id: String(id), schedule: when })}
      onClearSchedule={(id) => desk.release({ op: "clear", chapter_id: String(id) })}
    />
  );
  return (
    <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading outline…</p>}>
      <OutlineBoard
        boot={boot}
        chapters={chapters}
        tree={payload.tree}
        entities={payload.entities}
        links={payload.links}
        treeView={outlineBody}
        onOpenChapter={(id) => void desk.openChapter(id).catch(desk.fail)}
      />
    </Suspense>
  );
}

export function TimelineSurface({ scope: s }: { scope: DeskScope }) {
  const { desk, payload, chapters, entity, chapterId, isSplit, canSplit, toggleSplit, playhead, seek } = s;
  return (
    <StoryMapView
      split={isSplit}
      onSplit={canSplit ? toggleSplit : undefined}
      chapters={chapters}
      tree={payload.tree}
      chapterId={chapterId}
      playhead={playhead}
      onPlayhead={seek}
      onChapter={(id) => {
        desk.patch({ entityId: null });
        void desk.openChapter(id, { keepMode: true }).catch(desk.fail);
      }}
      entities={payload.entities}
      links={payload.links}
      categories={payload.index_categories || []}
      onAddCategory={(name, feature_type) => desk.changeIndexCategory({ op: "add", name, feature_type })}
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
    />
  );
}

function StoryDetailsEditor({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload } = s;
  return (
    <DetailsView
      details={payload.details}
      publicUrl={payload.exits.public}
      onGenerateCover={(palette) => {
        void postManager(boot, "hw_story_generate_typographic_cover", { palette })
          .then(async () => {
            await desk.refresh();
            desk.patch({ notice: "Typographic cover generated." });
          })
          .catch(desk.fail);
      }}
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
  );
}

export function UtilitySurface({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload, chapters, utility } = s;
  return utility === "details" ? (
    <StoryDetailsEditor scope={s} />
  ) : utility === "import" ? (
    <ImportPanel
      boot={boot}
      onClose={() => desk.patch({ utility: null })}
      onDone={async () => {
        await desk.refresh();
        desk.patch({ utility: null });
      }}
    />
  ) : utility === "export" ? (
    <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading export…</p>}>
      <ExportPanel
        boot={boot}
        details={payload.details}
        chapters={chapters}
        entities={payload.entities}
        links={payload.links}
        onClose={() => desk.patch({ utility: null })}
      />
    </Suspense>
  ) : null;
}

export function OverviewSurface({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload, chapters, storyTitle, storyId, focusUrl, notice } = s;
  const lastChapterId = readLastChapter(storyId);

  if (boot.shell === "focus") {
    return (
      <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading story details…</p>}>
        <StoryDetailsEditor scope={s} />
      </Suspense>
    );
  }

  return (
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
      chapters={chapters}
      tree={payload.tree}
      continueChapter={payload.continue_chapter}
      lastChapterId={lastChapterId}
      release={payload.release}
      onOpenChapter={(id) => void desk.openChapter(id).catch(desk.fail)}
      onOpenEditor={(id) => {
        const href = focusDeskHref(focusUrl, { mode: "write", chapterId: id, entryId: null, utility: null });
        if (href) {
          rememberSitePalette();
          window.location.assign(href);
        } else void desk.openChapter(id).catch(desk.fail);
      }}
      onAddChapter={(title, slot) => desk.addChapter(title, slot).catch(desk.fail)}
      onAddVolume={(title) => desk.addVolume(title).catch(desk.fail)}
      onAddArc={(id, title) => desk.addArc(id, title).catch(desk.fail)}
      onMode={(next) => desk.goMode(next)}
      onMove={(id, target) => void desk.moveChapterTo(id, target).catch(desk.fail)}
      onCadence={(everyDays, time) => desk.release({ op: "cadence", every_days: String(everyDays), time })}
      onSchedule={(id, when) => desk.release({ op: "set", chapter_id: String(id), schedule: when })}
      onClearSchedule={(id) => desk.release({ op: "clear", chapter_id: String(id) })}
      onPieces={() => desk.goMode("pieces")}
      onDetails={() => desk.patch({ utility: "details", zen: false })}
      onImport={() => desk.patch({ utility: "import", zen: false })}
      onExport={() => desk.patch({ utility: "export", zen: false })}
      notice={notice}
      search={(
        <QuietBoundary><Suspense fallback={<div className="cmd"><SearchIcon /><input type="search" placeholder="Search chapters and Index" aria-label="Search chapters and Index" readOnly /></div>}>
          <DeskSearch
            quiet
            label="Search chapters and Index"
            placeholder="Search chapters and Index"
          />
        </Suspense></QuietBoundary>
      )}
    />
  );
}

