import { lazy, Suspense } from "react";
import { postManager } from "./api";
import { DeskInspector } from "./inspector/DeskInspector";
import { storyStatusLabel } from "./format";
import type { DeskScope } from "./deskScope";

const SplitReferencePane = lazy(() => import("./writing/SplitReferencePane").then((m) => ({ default: m.SplitReferencePane })));
const InsightsPanel = lazy(() => import("./writing/InsightsPanel").then((m) => ({ default: m.InsightsPanel })));

export function DeskInspectorNode({ scope: s }: { scope: DeskScope }) {
  const { desk, boot, payload, chapters, stages, chapter, entity, storyTitle, mode, chapterId, chapterHtml, initialChapterHtml, chapterEditor, notesAddToken, notesFocusId, playhead, seek, temporalDraft, setTemporalDraft, setPlaybackEpoch, spatialMode, activeUtility, writeTab, setWriteTab } = s;

  // Dense Index info card when clicking a piece from the left bar during Write mode
  if (mode === "write" && !activeUtility && entity) {
    const initials = (entity.name || "?")
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0]?.toUpperCase() || "")
      .join("") || "?";
    const kindLabel = (entity.entity_type || "entry").replace(/_/g, " ");
    const summaryText = (entity.summary || entity.body || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
    const linkedChapters = payload.links.filter(
      (link) =>
        (link.from_kind === "chapter" && link.to_kind === "entity" && link.to_id === entity.id) ||
        (link.to_kind === "chapter" && link.from_kind === "entity" && link.from_id === entity.id),
    ).length;
    const attrPairs = Object.entries(entity.attrs || {})
      .filter(([k, v]) => !["kind", "color", "icon", "preset"].includes(k) && v !== null && v !== undefined && String(v).trim() !== "")
      .slice(0, 4);
    return (
      <div className="hw-sm-piece-card-wrap">
        <div className="hw-sm-piece-card">
          <div className="hw-sm-piece-card__head">
            <span className="hw-sm-piece-card__av" aria-hidden="true">{initials}</span>
            <div className="hw-sm-piece-card__titles">
              <h3>{entity.name || "Untitled"}</h3>
              <span>{kindLabel}{entity.status ? ` · ${entity.status}` : ""}</span>
            </div>
            <button
              type="button"
              className="hw-sm-bar-icon"
              aria-label="Close entry card"
              title="Back to chapter"
              onClick={() => desk.patch({ entityId: null })}
            >
              ×
            </button>
          </div>
          {summaryText ? <p className="hw-sm-piece-card__body">{summaryText}</p> : null}
          <div className="hw-sm-piece-card__kv">
            <div><span>Appearances</span><b>{linkedChapters} {linkedChapters === 1 ? "chapter" : "chapters"}</b></div>
            {attrPairs.map(([key, val]) => (
              <div key={key}>
                <span>{key.replace(/_/g, " ")}</span>
                <b>{Array.isArray(val) ? val.join(", ") : String(val)}</b>
              </div>
            ))}
          </div>
          <div className="hw-sm-piece-card__foot">
            <button
              type="button"
              className="hw-sm-textbtn"
              onClick={() => {
                desk.goMode("pieces", { railTab: "codex" });
                desk.openRecord(entity.entity_type, entity.id, entity);
              }}
            >
              Edit full entry →
            </button>
          </div>
        </div>
      </div>
    );
  }

  const showWriteTabs = mode === "write" && !activeUtility && Boolean(chapter) && !entity;
  return showWriteTabs ? (
    <>
      <div className="hw-sm-ins-tabs" role="tablist" aria-label="Chapter sidebar">
        {([["chapter", "Chapter"], ["reference", "Reference"], ["insights", "Insights"]] as const).map(([id, label]) => (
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
      ) : writeTab === "insights" && chapter ? (
        <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading insights…</p>}>
          <InsightsPanel
            key={chapter.id}
            chapterId={chapter.id}
            chapterHtml={chapterHtml}
            initialHtml={initialChapterHtml}
            editor={chapterEditor}
            entities={payload.entities}
            links={payload.links}
            onLinkEntity={(targetEntityId) => void desk.linkPair("chapter", chapter.id, "entity", targetEntityId, "related").catch(desk.fail)}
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
