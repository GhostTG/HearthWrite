import { ChapterInspector, type ChapterInspectorProps } from "./ChapterInspector";
import { EntryInspector } from "./EntryInspector";
import { MarkerInspector } from "./MarkerInspector";
import type { ChapterRow, EntityRow } from "../types";

type DeskInspectorProps = ChapterInspectorProps & {
  entity: EntityRow | null;
  stages: EntityRow[];
  onSaveEntity: (next: EntityRow) => void;
  onDeleteEntity: () => void;
  onShowChapter: () => void;
  onUpload: (file: File) => void;
  onAddPlot: (name: string) => void;
  onConvert: () => void;
};

export function DeskInspector({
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
  if (entity && entity.entity_type === "timeline_event" && entity.attrs?.kind !== "axis_scale") {
    return (
      <MarkerInspector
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
    );
  }
  if (entity) {
    return (
      <EntryInspector
        entity={entity}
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
  return <ChapterInspector {...chapterProps} />;
}
