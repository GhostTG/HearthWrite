import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { Editor } from "@tiptap/react";
import type { TemporalDraft } from "./views/atlas/temporal";
import { Pane } from "../../shared/h3/Pane";
import { BackIcon, SearchIcon } from "../../shared/h3/desk-icons";
import { StructureTree } from "./StructureTree";
import { useDesk } from "./deskContext";
import { QuietBoundary } from "./StoryManagerApp";
import { deskShellExit } from "./deskUrl";
import { DeskRail, DeskSearch, MapView, prefetchDeskMode, StoryPieces } from "./deskViews";
import { useDeskHotkeys } from "./deskHotkeys";
import { flattenChapters } from "./format";
import { DESK_MODES } from "./types";
import { roundAxis } from "./views/storyMapMarkers";
import { DeskInspectorNode } from "./deskInspectorNode";
import { saveLabel, type DeskScope } from "./deskScope";
import { TabGuideModal } from "./TabGuideModal";
import { hasSeenStoryGuide, markStoryGuideSeen } from "./tabGuideStorage";
import {
  OutlineSurface,
  OverviewSurface,
  TimelineSurface,
  UtilitySurface,
  WriteSurface,
} from "./deskSurfaces";

const SmCoach = lazy(() => import("./SmCoach").then((m) => ({ default: m.SmCoach })));
const NewComponentModal = lazy(() => import("./views/NewComponentModal"));
const SnapshotPanel = lazy(() => import("./writing/SnapshotPanel").then((m) => ({ default: m.SnapshotPanel })));

export function DeskLayout() {
  const desk = useDesk();
  const {
    boot, phone, payload, mode, utility, chapterId, entityId, railCollapsed, inspectorCollapsed, railWidth, inspectorWidth,
    notesAddToken, notesFocusId, zen, chapterHtml, loadedChapter, saveState, saveError,
    notice, previewHtml,
  } = desk;
  const railSheet = useRef<HTMLElement | null>(null);
  const [playhead, setPlayhead] = useState(0);
  const [playbackEpoch, setPlaybackEpoch] = useState(0);
  const [temporalDraft, setTemporalDraft] = useState<TemporalDraft | null>(null);
  const [split, setSplit] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [snapshotsOpen, setSnapshotsOpen] = useState(false);
  const snapshotsWrapRef = useRef<HTMLDivElement | null>(null);
  const [newCategory, setNewCategory] = useState<string | null>(null);
  const [piecesEpoch, setPiecesEpoch] = useState(0);
  const [writeTab, setWriteTab] = useState<"chapter" | "reference" | "insights">("chapter");
  const [chapterEditor, setChapterEditor] = useState<Editor | null>(null);
  const [initialHtmlByChapter, setInitialHtmlByChapter] = useState<Record<number, string>>({});
  const [restorePayload, setRestorePayload] = useState<{ key: number; title: string; html: string } | null>(null);
  const [guideDismissed, setGuideDismissed] = useState<boolean>(() => hasSeenStoryGuide(payload.guide_seen));
  const [manualGuideMode, setManualGuideMode] = useState<typeof mode | null>(null);
  const openNewComponent = (categoryId = "") => setNewCategory(categoryId);
  const seek = useCallback((t: number) => {
    t = roundAxis(t);
    setPlayhead(t);
    setTemporalDraft((draft) => draft?.frame.t === t ? draft : null);
  }, []);
  const shell = boot.shell || "embedded";
  const focusEnabled = boot.focusEnabled !== false;
  const storyId = boot.storyId || payload.story?.id || 0;
  const focusUrl = boot.focusUrl || payload.exits?.focus || (focusEnabled && storyId > 0 ? `/studio/write/?story_id=${storyId}` : "");
  const manageUrl = boot.manageUrl || payload.exits?.manage || "";

  const chapters = useMemo(() => flattenChapters(payload.tree), [payload.tree]);
  const stages = payload.entities.filter((row) => row.entity_type === "outline_stage");
  const chapter = chapters.find((row) => row.id === chapterId) || null;
  const entity = payload.entities.find((row) => row.id === entityId) || null;
  const storyTitle = payload.story.title || "Untitled story";
  const noChapters = chapters.length === 0;

  const [scheduleEditId, setScheduleEditId] = useState<number | null>(null);
  useDeskHotkeys(newCategory !== null);
  const activeUtility = utility === "publishing" ? null : utility;
  const serverGuideSeen = Boolean(payload.guide_seen);
  const effectiveGuideSeen = guideDismissed || hasSeenStoryGuide(serverGuideSeen);
  const guideOpenMode = manualGuideMode ?? (!zen && !activeUtility && !effectiveGuideSeen ? mode : null);
  const closeGuide = useCallback(() => {
    setManualGuideMode(null);
    setGuideDismissed(true);
    markStoryGuideSeen(boot);
  }, [boot]);
  const spatialMode = mode === "timeline" || mode === "map";
  const canSplit = spatialMode && !phone && !activeUtility;
  const isSplit = canSplit && split;
  const toggleSplit = () => setSplit((open) => !open);
  const enterFocus = () => desk.patch({ zen: true, ...(phone ? { railCollapsed: true, inspectorCollapsed: true } : {}) });
  const writing = mode === "write" && !activeUtility;
  const canSnapshots = writing && Boolean(chapter);
  const showSnapshotsPop = canSnapshots && snapshotsOpen;

  if (chapter && loadedChapter === chapter.id && !(chapter.id in initialHtmlByChapter)) {
    setInitialHtmlByChapter((prev) => (chapter.id in prev ? prev : { ...prev, [chapter.id]: chapterHtml }));
  }
  const initialChapterHtml = chapter ? (initialHtmlByChapter[chapter.id] ?? chapterHtml) : chapterHtml;

  useEffect(() => {
    if (!showSnapshotsPop) return;
    const onPointerDown = (event: PointerEvent) => {
      const target = event.target as HTMLElement | null;
      if (!target) return;
      if (snapshotsWrapRef.current?.contains(target)) return;
      if (target.closest(".hw-sm-snap-modal-backdrop")) return;
      setSnapshotsOpen(false);
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || event.defaultPrevented) return;
      event.preventDefault();
      setSnapshotsOpen(false);
    };
    window.addEventListener("pointerdown", onPointerDown);
    window.addEventListener("keydown", onKeyDown);
    return () => {
      window.removeEventListener("pointerdown", onPointerDown);
      window.removeEventListener("keydown", onKeyDown);
    };
  }, [showSnapshotsPop]);

  function closePhoneRail() {
    if (phone) desk.patch({ railCollapsed: true });
  }

  useEffect(() => {
    if (!phone || railCollapsed || zen) return;
    const close = railSheet.current?.querySelector<HTMLElement>(".hw-sm-iconbtn--close");
    close?.focus();
  }, [phone, railCollapsed, zen]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || event.defaultPrevented || newCategory !== null) return;
      if (phone && !railCollapsed) desk.patch({ railCollapsed: true });
      else if (phone && !inspectorCollapsed) desk.patch({ inspectorCollapsed: true });
      else if (zen) desk.patch({ zen: false });
      else return;
      event.preventDefault();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [desk, phone, railCollapsed, inspectorCollapsed, zen, newCategory]);

  const scope: DeskScope = {
    desk, boot, payload, mode, utility, chapterId, zen, chapterHtml, loadedChapter, saveState, previewHtml, notice,
    notesAddToken, notesFocusId, phone, chapters, stages, chapter, entity, storyTitle, storyId, focusUrl, noChapters,
    restorePayload, setRestorePayload, scheduleEditId, setScheduleEditId, isSplit, canSplit, toggleSplit,
    playhead, seek, enterFocus, temporalDraft, setTemporalDraft, setPlaybackEpoch, spatialMode, activeUtility,
    writeTab, setWriteTab, chapterEditor, setChapterEditor, initialChapterHtml,
  };

  const [visitedModes, setVisitedModes] = useState<Set<string>>(() => new Set([mode]));
  if (!visitedModes.has(mode) || (isSplit && (!visitedModes.has("map") || !visitedModes.has("timeline")))) {
    const next = new Set(visitedModes);
    next.add(mode);
    if (isSplit) {
      next.add("map");
      next.add("timeline");
    }
    setVisitedModes(next);
  }

  const showWrite = !activeUtility && mode === "write";
  const showOutline = !activeUtility && mode === "outline";
  const showOverview = !activeUtility && mode === "overview";
  const showPieces = !activeUtility && mode === "pieces";
  const showMap = !activeUtility && (mode === "map" || isSplit);
  const showTimeline = !activeUtility && (mode === "timeline" || isSplit);

  const overviewSurface = <OverviewSurface scope={scope} />;
  const inspectorNode = <DeskInspectorNode scope={scope} />;

  const center = (
    <>
      {activeUtility ? <UtilitySurface scope={scope} /> : null}
      {showOverview ? overviewSurface : null}
      {visitedModes.has("write") ? (
        <div className="hw-sm-surface-slot" hidden={!showWrite}>
          <WriteSurface scope={scope} />
        </div>
      ) : null}
      {visitedModes.has("outline") ? (
        <div className="hw-sm-surface-slot" hidden={!showOutline}>
          <OutlineSurface scope={scope} />
        </div>
      ) : null}
      {visitedModes.has("pieces") ? (
        <div className="hw-sm-surface-slot" hidden={!showPieces}>
          <StoryPieces key={piecesEpoch} onNewComponent={openNewComponent} />
        </div>
      ) : null}
      {(visitedModes.has("map") || visitedModes.has("timeline")) ? (
        <div className={isSplit ? "hw-sm-atlas-split" : "hw-sm-spatial"} hidden={!spatialMode || Boolean(activeUtility)}>
          {visitedModes.has("map") ? (
            <div className="hw-sm-surface-slot" hidden={!showMap}>
              <MapView playhead={playhead} playbackEpoch={playbackEpoch} onPlayhead={seek} temporalDraft={temporalDraft} onDraft={setTemporalDraft} />
            </div>
          ) : null}
          {visitedModes.has("timeline") ? (
            <div className="hw-sm-surface-slot" hidden={!showTimeline}>
              <TimelineSurface scope={scope} />
            </div>
          ) : null}
        </div>
      ) : null}
    </>
  );
  const chipError = saveError || (saveState === "failed" ? "The last save did not reach the server. Your text is kept on this device." : "") || notice;

  const chip = (
    <div className="hw-sm-chip-wrap">
      <p className={`hw-sm-chip is-${saveState}`} role="status" aria-live="polite">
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

  const homeOnly = !zen && shell !== "focus" && mode === "overview" && !activeUtility;
  const rootClass = [
    "hw-sm",
    "hw-sm-desk",
    "hw-desk",
    `hw-sm--${shell}`,
    `hw-sm-desk--${activeUtility ? "utility" : mode}`,
    homeOnly ? "is-studio-home" : "",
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
  if (shellExit) return <div className="hw-sm-boot-state" role="status"><p className="hw-sm-boot-state__title">Opening Story Editor…</p></div>;

  return (
    <div className={rootClass}>
      {zen ? (
        <button
          type="button"
          className="hw-sm-zen-exit"
          onClick={() => desk.patch({ zen: false })}
          aria-label="Exit focus mode"
          title="Exit focus mode"
        >
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" aria-hidden="true">
            <path d="M18 6 6 18M6 6l12 12" />
          </svg>
        </button>
      ) : homeOnly ? null : (
        <header className="hw-sm-bar topbar" aria-label="Story Manager">
          <div className="hw-sm-bar-start">
            {shell === "focus" && manageUrl ? (
              <a className="back" href={manageUrl} aria-label="Back to overview" title="Back to overview">
                <BackIcon />
              </a>
            ) : mode !== "overview" ? (
              <button type="button" className="back" onClick={() => desk.goMode("overview")} aria-label="Back to overview" title="Back to overview">
                <BackIcon />
              </button>
            ) : null}
            <button
              type="button"
              className={`hw-sm-bar-icon${railCollapsed ? "" : " is-on"}`}
              aria-label={railCollapsed ? "Show left sidebar" : "Hide left sidebar"}
              title={railCollapsed ? "Show left sidebar" : "Hide left sidebar"}
              aria-expanded={!railCollapsed}
              onClick={() => desk.patch({ railCollapsed: !railCollapsed, ...(phone && railCollapsed ? { inspectorCollapsed: true } : {}) })}
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="16" rx="2" />
                <line x1="9" y1="4" x2="9" y2="20" />
              </svg>
            </button>
            <span className="hw-sm-bar-story story-name" title={storyTitle}>{storyTitle}</span>
          </div>
          <nav className="hw-sm-modes seg" role="tablist" aria-label="Modes">
            {DESK_MODES.map((item) => (
              <button
                key={item.id}
                type="button"
                role="tab"
                className={mode === item.id && !activeUtility ? "on" : ""}
                aria-selected={mode === item.id && !activeUtility}
                onPointerEnter={() => prefetchDeskMode(item.id)}
                onFocus={() => prefetchDeskMode(item.id)}
                onClick={() => desk.goMode(item.id)}
              >
                {item.label}
              </button>
            ))}
          </nav>
          <div className="hw-sm-bar-right">
            {chip}
            <div className="hw-sm-bar-search-wrap">
              <button
                type="button"
                className={`hw-sm-bar-icon${searchOpen ? " is-on" : ""}`}
                aria-label="Search chapters and Index"
                title="Search chapters and Index"
                aria-expanded={searchOpen}
                onClick={() => {
                  setSnapshotsOpen(false);
                  setSearchOpen((prev) => !prev);
                }}
              >
                <SearchIcon />
              </button>
              {searchOpen ? (
                <div className="hw-sm-bar-search-pop">
                  <QuietBoundary>
                    <Suspense fallback={<div className="cmd"><SearchIcon /><input type="search" placeholder="Search chapters and Index" aria-label="Search chapters and Index" readOnly /></div>}>
                      <DeskSearch
                        label="Search chapters and Index"
                        placeholder="Search chapters and Index"
                      />
                    </Suspense>
                  </QuietBoundary>
                </div>
              ) : null}
            </div>
            {canSnapshots && chapter ? (
              <div ref={snapshotsWrapRef} className="hw-sm-bar-snap-wrap">
                <button
                  type="button"
                  className={`hw-sm-bar-icon${showSnapshotsPop ? " is-on" : ""}`}
                  aria-label="Snapshots"
                  title="Snapshots"
                  aria-expanded={showSnapshotsPop}
                  onClick={() => {
                    setSearchOpen(false);
                    setSnapshotsOpen((prev) => !prev);
                  }}
                >
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M3 12a9 9 0 1 0 3-6.7L3 8" />
                    <path d="M3 3v5h5" />
                    <path d="M12 7v5l3 2" />
                  </svg>
                </button>
                {showSnapshotsPop ? (
                  <div className="hw-sm-bar-snap-pop" role="dialog" aria-label="Chapter snapshots">
                    <QuietBoundary>
                      <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading snapshots…</p>}>
                        <SnapshotPanel
                          boot={boot}
                          chapterId={chapter.id}
                          currentTitle={chapter.title || ""}
                          currentHtml={chapterHtml}
                          onRestore={(nextTitle, nextHtml) => {
                            setRestorePayload({ key: Date.now(), title: nextTitle, html: nextHtml });
                            setSnapshotsOpen(false);
                          }}
                          onClose={() => setSnapshotsOpen(false)}
                        />
                      </Suspense>
                    </QuietBoundary>
                  </div>
                ) : null}
              </div>
            ) : null}
            <div className="hw-sm-bar-end">
              {canSplit && mode === "map" && !isSplit ? <button type="button" className="hw-sm-bar-ghost" aria-pressed={isSplit} onClick={toggleSplit}>Split</button> : null}
              <button
                type="button"
                className="hw-sm-bar-ghost"
                onClick={enterFocus}
              >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <polyline points="15 3 21 3 21 9" />
                  <polyline points="9 21 3 21 3 15" />
                  <line x1="21" y1="3" x2="14" y2="10" />
                  <line x1="3" y1="21" x2="10" y2="14" />
                </svg>
                <span>Focus</span>
              </button>
              <button
                type="button"
                className="hw-sm-bar-icon"
                aria-label="Tab guide"
                title="Tab guide"
                onClick={() => setManualGuideMode(mode)}
              >
                ?
              </button>
              <button
                type="button"
                className={`hw-sm-bar-icon${inspectorCollapsed ? "" : " is-on"}`}
                aria-label={inspectorCollapsed ? "Show right sidebar" : "Hide right sidebar"}
                title={inspectorCollapsed ? "Show right sidebar" : "Hide right sidebar"}
                aria-expanded={!inspectorCollapsed}
                onClick={() => desk.patch({
                  inspectorCollapsed: !inspectorCollapsed,
                  ...(phone && inspectorCollapsed ? { railCollapsed: true } : {}),
                })}
              >
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <rect x="3" y="4" width="18" height="16" rx="2" />
                  <line x1="15" y1="4" x2="15" y2="20" />
                </svg>
              </button>
            </div>
          </div>
        </header>
      )}
      {homeOnly ? (
        <div className="hw-sm-home-stage">
          <QuietBoundary><Suspense fallback={null}><SmCoach /></Suspense></QuietBoundary>
          <Suspense fallback={<p className="hw-sm-page-loading" role="status">Loading…</p>}>{overviewSurface}</Suspense>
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
              <QuietBoundary fallback={<div className="pane-b">{manuscript}</div>}>
                <Suspense fallback={<div className="pane-b">{manuscript}</div>}>
                  <DeskRail manuscript={manuscript} onNewComponent={openNewComponent} />
                </Suspense>
              </QuietBoundary>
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
                  <QuietBoundary fallback={<div className="pane-b">{manuscript}</div>}>
                    <Suspense fallback={<div className="pane-b">{manuscript}</div>}>
                      <DeskRail manuscript={manuscript} onNewComponent={openNewComponent} />
                    </Suspense>
                  </QuietBoundary>
                </>
              )}
            </aside>
          ) : null}
          {phone && !railCollapsed && !zen ? (
            <button type="button" className="hw-sm-sheet-scrim" aria-label="Close rail" onClick={() => desk.patch({ railCollapsed: true })} />
          ) : null}
          <main className="hw-sm-paper2" aria-label={writing ? "Chapter page" : "Story"}>
            {activeUtility ? (
              <button type="button" className="hw-sm-textbtn hw-sm-paper2-back" onClick={() => desk.patch({ utility: null })}>
                Back to {modeBack}
              </button>
            ) : null}
            <div className={`hw-sm-paper2-col${writing ? " is-page" : ""}${(mode === "timeline" || mode === "map" || mode === "pieces") && !activeUtility ? " is-wide" : ""}`}>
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
          {phone && !inspectorCollapsed && !zen ? (
            <>
              <button
                type="button"
                className="hw-sm-sheet-scrim"
                aria-label="Close inspector"
                onClick={() => desk.patch({ inspectorCollapsed: true })}
              />
              <aside id="hw-sm-phone-inspector" className="hw-sm-sheet hw-sm-sheet--inspector" aria-label="Inspector">
                <div className="hw-sm-sheet-phone-head">
                  <button
                    type="button"
                    className="hw-sm-sheet-handle"
                    aria-label="Close inspector"
                    onClick={() => desk.patch({ inspectorCollapsed: true })}
                  >
                    <i aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    className="hw-sm-iconbtn hw-sm-iconbtn--close"
                    aria-label="Close inspector"
                    onClick={() => desk.patch({ inspectorCollapsed: true })}
                  />
                </div>
                {inspectorNode}
              </aside>
            </>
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
      {newCategory !== null && <Suspense fallback={null}><NewComponentModal categoryId={newCategory} onClose={() => setNewCategory(null)} onCreated={(kind, id) => {
        setPiecesEpoch((epoch) => epoch + 1);
        desk.goMode("pieces", { railTab: "codex" });
        desk.openRecord(kind, id);
      }} /></Suspense>}
      {guideOpenMode !== null ? <TabGuideModal mode={guideOpenMode} onClose={closeGuide} /> : null}
    </div>
  );
}
