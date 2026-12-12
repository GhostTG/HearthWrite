import { useEffect, useMemo, useRef } from "react";
import type { ChapterRow, EntityRow, IndexCategory, NoteRow, StoryLink } from "../types";
import { markerFromEntity, type MarkerDraft } from "./storyMapMarkers";
import { TimelineBoard } from "./TimelineBoard";

type StoryMapViewProps = {
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  onSaveMarker: (marker: MarkerDraft, focus?: boolean) => void | Promise<void>;
  onMigrateMarkers: (markers: MarkerDraft[]) => void | Promise<void>;
  selectedId: number | null;
  onSelect: (id: number) => void;
  categories: IndexCategory[];
  onAddCategory: (name: string, type: IndexCategory["feature_type"]) => Promise<void>;
};

export function StoryMapView({ onSaveMarker, onMigrateMarkers, ...board }: StoryMapViewProps) {
  const { entities } = board;
  const events = useMemo(
    () => entities
      .filter((row) => row.entity_type === "timeline_event" && row.attrs?.kind !== "axis_scale")
      .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name)),
    [entities],
  );
  const markers = useMemo(() => events.map((row, index) => markerFromEntity(row, index, events.length)), [events]);
  const migratedRef = useRef(false);

  useEffect(() => {
    if (migratedRef.current || events.length === 0) return;
    migratedRef.current = true;
    const needs = markers.filter((_marker, index) => !events[index].attrs?.axis_start || !events[index].attrs?.kind);
    if (needs.length) void onMigrateMarkers(needs);
  }, [events, markers, onMigrateMarkers]);

  return (
    <section className="hw-sm-map hw-sm-map--canvas">
      <TimelineBoard
        {...board}
        markers={markers}
        onCommit={(marker) => void onSaveMarker(marker, false)}
        onCreate={(marker) => void onSaveMarker(marker, true)}
      />
    </section>
  );
}
