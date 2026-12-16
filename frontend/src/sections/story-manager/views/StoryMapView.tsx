import { useEffect, useMemo, useRef } from "react";
import { timelineEvents, type MarkerDraft } from "./storyMapMarkers";
import { TimelineBoard } from "./TimelineBoard";
import type { ComponentProps } from "react";

type StoryMapViewProps = Omit<ComponentProps<typeof TimelineBoard>, "markers" | "onCommit" | "onCreate"> & {
  onSaveMarker: (marker: MarkerDraft, focus?: boolean) => void | Promise<void>;
  onMigrateMarkers: (markers: MarkerDraft[]) => void | Promise<void>;
};

export function StoryMapView({ onSaveMarker, onMigrateMarkers, ...board }: StoryMapViewProps) {
  const { entities } = board;
  const markers = useMemo(() => timelineEvents(entities), [entities]);
  const migratedRef = useRef(false);

  useEffect(() => {
    if (migratedRef.current || markers.length === 0) return;
    migratedRef.current = true;
    const needs = markers.filter((marker) => !marker.attrs?.axis_start || !marker.attrs?.kind);
    if (needs.length) void onMigrateMarkers(needs);
  }, [markers, onMigrateMarkers]);

  return (
    <TimelineBoard
      {...board}
      markers={markers}
      onCommit={(marker) => void onSaveMarker(marker, false)}
      onCreate={(marker) => void onSaveMarker(marker, true)}
    />
  );
}
