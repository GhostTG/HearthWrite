import { lazy, Suspense, type Dispatch, type SetStateAction } from "react";
import { ChapterInspector, type ChapterInspectorProps } from "./ChapterInspector";
import { EntryInspector } from "./EntryInspector";
import type { ChapterRow, DeskMode, EntityRow } from "../types";
import type { TemporalDraft } from "../views/atlas/temporal";
import type { ContinuityFinding } from "../views/atlas/continuity";

const ContinuityRadar = lazy(() => import("./ContinuityRadar").then((m) => ({ default: m.ContinuityRadar })));
const MapInspector = lazy(() => import("./PinInspector").then((m) => ({ default: m.MapInspector })));
const PinInspector = lazy(() => import("./PinInspector").then((m) => ({ default: m.PinInspector })));
const PieceContext = lazy(() => import("./PieceContext"));
const MarkerInspector = lazy(() => import("./MarkerInspector").then((m) => ({ default: m.MarkerInspector })));

type DeskInspectorProps = ChapterInspectorProps & {
  playhead?: number;
  mode: DeskMode;
  onContinuityJump?: (finding: ContinuityFinding) => void;
  temporalDraft: TemporalDraft | null;
  onDraft: Dispatch<SetStateAction<TemporalDraft | null>>;
  entity: EntityRow | null;
  stages: EntityRow[];
  onSaveEntity: (next: EntityRow) => void;
  onDeleteEntity: () => void;
  onShowChapter: () => void;
  onUpload: (file: File) => void;
  onAddPlot: (name: string) => void;
  onConvert: () => void;
};

export function DeskInspector({ onContinuityJump, ...props }: DeskInspectorProps) {
  return (
    <>
      {onContinuityJump ? <Suspense fallback={null}><ContinuityRadar entities={props.entities} links={props.links} onJump={onContinuityJump} /></Suspense> : null}
      <RecordInspector {...props} />
    </>
  );
}

function RecordInspector({
  mode,
  playhead,
  temporalDraft,
  onDraft,
  entity,
  stages,
  onSaveEntity,
  onDeleteEntity,
  onShowChapter,
  onUpload,
  onAddPlot,
  onConvert,
  ...chapterProps
}: DeskInspectorProps) {
  const chapter: ChapterRow | null = chapterProps.chapter;
  if (entity?.entity_type === "map") {
    return <Suspense fallback={null}><MapInspector key={entity.id} entity={entity} /></Suspense>;
  }
  if (entity?.entity_type === "map_marker") {
    return <Suspense fallback={null}><PinInspector key={entity.id} entity={entity} playhead={playhead} temporalDraft={temporalDraft} onDraft={onDraft} /></Suspense>;
  }
  if (entity && entity.entity_type === "timeline_event" && entity.attrs?.kind !== "axis_scale") {
    return <Suspense fallback={null}>
      <MarkerInspector
        key={entity.id}
        playhead={playhead}
        entity={entity}
        chapter={chapter}
        chapters={chapterProps.chapters}
        entities={chapterProps.entities}
        notes={chapterProps.notes}
        links={chapterProps.links}
        onSave={onSaveEntity}
        onOpen={chapterProps.onOpen}
        onShowChapter={onShowChapter}
        onLink={chapterProps.onLink}
        onUnlink={chapterProps.onUnlink}
      />
    </Suspense>;
  }
  if (entity) {
    return (
      <EntryInspector
        entity={entity}
        contextOnly={mode === "pieces"}
        chapter={chapter}
        chapters={chapterProps.chapters}
        entities={chapterProps.entities}
        notes={chapterProps.notes}
        links={chapterProps.links}
        stages={stages}
        onSave={onSaveEntity}
        onDelete={onDeleteEntity}
        onOpen={chapterProps.onOpen}
        onShowChapter={onShowChapter}
        onLink={chapterProps.onLink}
        onUnlink={chapterProps.onUnlink}
        onUpload={onUpload}
        onAddPlot={onAddPlot}
        onConvert={onConvert}
      />
    );
  }
  const note = mode === "pieces" ? chapterProps.notes.find((row) => row.id === chapterProps.focusNoteId) : undefined;
  if (note) return <Suspense fallback={null}><PieceContext key={note.id} note={note} /></Suspense>;
  return <ChapterInspector {...chapterProps} />;
}
