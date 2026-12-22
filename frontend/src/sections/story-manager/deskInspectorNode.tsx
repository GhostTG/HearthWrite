import { lazy, Suspense } from "react";
import { postManager } from "./api";
import { DeskInspector } from "./inspector/DeskInspector";
import { storyStatusLabel } from "./format";
import type { DeskScope } from "./deskScope";

const SplitReferencePane = lazy(() => import("./writing/SplitReferencePane").then((m) => ({ default: m.SplitReferencePane })));
const SnapshotPanel = lazy(() => import("./writing/SnapshotPanel").then((m) => ({ default: m.SnapshotPanel })));

export function DeskInspectorNode({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload, chapters, stages, chapter, entity, storyTitle, mode, chapterId, chapterHtml, notesAddToken, notesFocusId, playhead, seek, temporalDraft, setTemporalDraft, setPlaybackEpoch, spatialMode, activeUtility, writeTab, setWriteTab, setRestorePayload } = s;
  const showWriteTabs = mode === "write" && !activeUtility && Boolean(chapter) && !entity;
  return showWriteTabs ? (
    <>
      <div className="hw-sm-ins-tabs" role="tablist" aria-label="Chapter sidebar">
        {([["chapter", "Chapter"], ["reference", "Reference"], ["snapshots", "Snapshots"]] as const).map(([id, label]) => (
          <button
            key={id}
            type="button"
            role="tab"
            aria-selected={writeTab === id}
            className={writeTab === id ? "on" : undefined}
            onClick={() => setWriteTab(id)}
          >
            {label}
          </button>
        ))}
      </div>
      {writeTab === "reference" && chapter ? (
        <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading reference…</p>}>
          <SplitReferencePane
            boot={boot}
            currentChapterId={chapter.id}
            chapters={chapters}
            entities={payload.entities}
            notes={payload.notes}
            links={payload.links}
            onLink={(entityId) => void desk.linkPair("chapter", chapter.id, "entity", entityId, "related").catch(desk.fail)}
            onUnlink={(linkId) => void desk.unlink(linkId).catch(desk.fail)}
            onOpenChapter={(targetChapterId) => void desk.openChapter(targetChapterId).catch(desk.fail)}
            onOpenDossier={(kind, id) => {
              desk.goMode("pieces", { railTab: "codex" });
              desk.openRecord(kind, id);
            }}
            onClose={() => setWriteTab("chapter")}
          />
        </Suspense>
      ) : writeTab === "snapshots" && chapter ? (
        <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading snapshots…</p>}>
          <SnapshotPanel
            boot={boot}
            chapterId={chapter.id}
            currentTitle={chapter.title || ""}
            currentHtml={chapterHtml}
            onRestore={(nextTitle, nextHtml) => {
              setRestorePayload({ key: Date.now(), title: nextTitle, html: nextHtml });
              setWriteTab("chapter");
            }}
            onClose={() => setWriteTab("chapter")}
          />
        </Suspense>
      ) : (
        <DeskInspector
          mode={mode}
          playhead={undefined}
          onContinuityJump={undefined}
          temporalDraft={temporalDraft}
          onDraft={setTemporalDraft}
          storyTitle={storyTitle}
          storyBadge={storyStatusLabel(payload.story.story_status)}
          chapter={chapter || null}
          chapters={chapters}
          entities={payload.entities}
          notes={payload.notes}
          links={payload.links}
          addToken={notesAddToken}
          focusNoteId={notesFocusId}
          entity={null}
          stages={stages}
          onSaveMeta={(id, summary, purpose, extras) => void desk.saveChapterMeta(id, summary, purpose, extras).catch(desk.fail)}
          onSaveNote={(note, id) => desk.saveChapterNote(note, id)}
          onDeleteNote={desk.deleteNote}
          onJump={(targetChapterId, noteId) => {
            desk.patch({ notesFocusId: noteId });
            if (targetChapterId !== chapterId) void desk.openChapter(targetChapterId).catch(desk.fail);
          }}
          onOpen={desk.openRecord}
          onLink={(fromKind, fromId, toKind, toId, role) => {
            void desk.linkPair(fromKind, fromId, toKind, toId, role).catch(desk.fail);
          }}
          onUnlink={(id) => void desk.unlink(id).catch(desk.fail)}
          onSaveEntity={(next) => void desk.saveEntity(next, false).catch(desk.fail)}
          onDeleteEntity={() => undefined}
          onShowChapter={() => desk.patch({ entityId: null, inspectorCollapsed: false })}
          onUpload={() => undefined}
          onAddPlot={(name) => void desk.addPlotForCharacter(name).catch(desk.fail)}
          onConvert={() => undefined}
        />
      )}
    </>
  ) : (
    <DeskInspector
      mode={mode}
      playhead={spatialMode && !activeUtility ? playhead : undefined}
      onContinuityJump={spatialMode && !activeUtility ? ({ entityId, t }) => {
        const target = payload.entities.find((row) => row.id === entityId);
        if (!target) return;
        setPlaybackEpoch((epoch) => epoch + 1);
        if (t !== undefined) seek(t);
        const nextMode = target.entity_type === "map_marker" ? "map" : "timeline";
        if (mode !== nextMode || desk.atlasDraft) desk.goMode(nextMode);
        desk.openRecord(target.entity_type, target.id, target);
      } : undefined}
      temporalDraft={temporalDraft}
      onDraft={setTemporalDraft}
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
      onSaveMeta={(id, summary, purpose, extras) => void desk.saveChapterMeta(id, summary, purpose, extras).catch(desk.fail)}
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
}
