import { useCallback, useEffect, useRef, type Dispatch, type DragEvent, type KeyboardEvent, type MutableRefObject, type PointerEvent, type RefObject, type SetStateAction } from "react";
import { useCanvasFrame } from "../../../../shared/h3/useCanvasFrame";
import { useDesk } from "../../deskContext";
import type { EntityRow } from "../../types";
import { mapMarkerAttrs, markerPoint, MARKER_NAMES, roundCoord, shiftPoints, simplifyFreehand, type MapMarkerKind, type MapPoint, type RouteLineStyle, type SketchShape } from "../mapMarkers";
import type { TemporalDraft } from "./temporal";
import type { Geometry, Gesture, Tool } from "./atlasSurfaceTypes";

export type AtlasGestureParams = {
  map: EntityRow;
  stage: RefObject<HTMLDivElement | null>;
  viewport: RefObject<HTMLDivElement | null>;
  frame: ReturnType<typeof useCanvasFrame>;
  markers: { row: EntityRow; point: ReturnType<typeof markerPoint> }[];
  entities: EntityRow[];
  tool: Tool;
  setTool: (tool: Tool) => void;
  routeStyle: RouteLineStyle;
  routeCurved: boolean;
  temporal: boolean;
  playhead: number;
  setPlaying: (next: boolean) => void;
  onDraft: Dispatch<SetStateAction<TemporalDraft | null>>;
  persist: (action: () => Promise<unknown>) => Promise<void>;
  saveMap: (attrs: Record<string, string>) => Promise<unknown>;
  saving: MutableRefObject<boolean>;
  lastVertex: MutableRefObject<{ x: number; y: number; time: number } | null>;
  resetDraft: () => void;
  vertices: MapPoint[];
  setVertices: (points: MapPoint[]) => void;
  setHover: (point: MapPoint | null) => void;
  setTrace: (points: MapPoint[]) => void;
  setLive: (live: { id: number; geometry: Geometry } | null) => void;
  setDrawing: (drawing: boolean) => void;
  label: string;
  setLabel: (label: string) => void;
  sketches: SketchShape[];
  pathTool: boolean;
  minimum: number;
  snapPoint?: (point: MapPoint) => MapPoint;
};

export function useAtlasGestures(p: AtlasGestureParams) {
  const desk = useDesk();
  const paramsRef = useRef(p);
  const deskRef = useRef(desk);
  useEffect(() => {
    paramsRef.current = p;
    deskRef.current = desk;
  });

  const gesture = useRef<Gesture | null>(null);
  const stageRectRef = useRef<DOMRect | null>(null);
  const moveRafRef = useRef<number>(0);
  const pendingHoverRef = useRef<MapPoint | null | undefined>(undefined);
  const pendingLiveRef = useRef<{ id: number; geometry: Geometry } | null | undefined>(undefined);
  const pendingTraceRef = useRef<MapPoint[] | null>(null);

  const scheduleMoveFlush = useCallback(() => {
    if (moveRafRef.current) return;
    moveRafRef.current = requestAnimationFrame(() => {
      moveRafRef.current = 0;
      const cur = paramsRef.current;
      if (pendingHoverRef.current !== undefined) {
        const nextHover = pendingHoverRef.current;
        pendingHoverRef.current = undefined;
        cur.setHover(nextHover);
      }
      if (pendingLiveRef.current !== undefined) {
        const nextLive = pendingLiveRef.current;
        pendingLiveRef.current = undefined;
        cur.setLive(nextLive);
      }
      if (pendingTraceRef.current !== null) {
        const nextTrace = pendingTraceRef.current;
        pendingTraceRef.current = null;
        cur.setTrace(nextTrace);
      }
    });
  }, []);

  useEffect(() => () => {
    if (moveRafRef.current) cancelAnimationFrame(moveRafRef.current);
  }, []);

  const createMarker = useCallback(async (kind: MapMarkerKind, points: MapPoint[], location?: EntityRow, customName?: string) => {
    const { map, routeCurved, routeStyle, resetDraft, setTool } = paramsRef.current;
    const d = deskRef.current;
    if (points.length < (kind === "region" ? 3 : kind === "route" ? 2 : 1)) return;
    const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
    const name = customName || location?.name || `New ${kind}`;
    const extraAttrs: Record<string, string> = kind === "route"
      ? { curve: routeCurved ? "1" : "0", line_style: routeStyle, style: routeStyle === "dashed" ? "dashed" : "solid" }
      : {};
    const saved = await d.saveEntity({
      entity_type: "map_marker", parent_id: map.id, name,
      attrs: mapMarkerAttrs({ kind, x, y, points, label: name, attrs: extraAttrs }),
    }, true);
    if (!saved) throw new Error(`${MARKER_NAMES[kind]} could not be saved.`);
    resetDraft();
    setTool("select");
    if (location) await d.linkPair("entity", saved.id, "entity", location.id, "pin_of");
  }, []);

  const finish = useCallback(() => {
    const { pathTool, vertices, minimum, persist, tool } = paramsRef.current;
    if (pathTool && vertices.length >= minimum) void persist(() => createMarker(tool as MapMarkerKind, vertices));
  }, [createMarker]);

  const coords = useCallback((event: { clientX: number; clientY: number }, useCached = false): MapPoint => {
    const rect = (useCached && stageRectRef.current) || paramsRef.current.stage.current?.getBoundingClientRect();
    if (!rect?.width || !rect.height) return [50, 50];
    return [roundCoord((event.clientX - rect.left) / rect.width * 100), roundCoord((event.clientY - rect.top) / rect.height * 100)];
  }, []);

  const movedGeometry = useCallback((origin: Geometry, dx: number, dy: number, useCached = false): Geometry => {
    const rect = (useCached && stageRectRef.current) || paramsRef.current.stage.current?.getBoundingClientRect();
    if (!rect?.width || !rect.height) return origin;
    const x = dx / rect.width * 100, y = dy / rect.height * 100;
    return { x: roundCoord(origin.x + x), y: roundCoord(origin.y + y), points: shiftPoints(origin.points, x, y) };
  }, []);

  const startVertex = useCallback((event: PointerEvent, marker: EntityRow, vertexIndex: number) => {
    const { saving, tool, viewport, markers, frame, stage } = paramsRef.current;
    if (!event.isPrimary || event.button !== 0 || saving.current || tool !== "select") return;
    event.stopPropagation();
    viewport.current?.setPointerCapture(event.pointerId);
    const pt = markers.find(({ row }) => row.id === marker.id)?.point;
    if (!pt) return;
    stageRectRef.current = stage.current?.getBoundingClientRect() ?? null;
    gesture.current = {
      pointer: event.pointerId, x: event.clientX, y: event.clientY, origin: frame.getOrigin(),
      trace: [coords(event, true)], moved: false, marker, geometry: pt, vertexIndex,
    };
  }, [coords]);

  const removeVertex = useCallback((marker: EntityRow, vertexIndex: number) => {
    const { persist } = paramsRef.current;
    const d = deskRef.current;
    const original = markerPoint(marker);
    const minPts = original.kind === "region" ? 3 : 2;
    if (original.points.length <= minPts) return;
    const points = original.points.filter((_, i) => i !== vertexIndex);
    const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
    void persist(() => d.saveEntity({
      ...marker,
      attrs: mapMarkerAttrs({ ...original, x: roundCoord(x), y: roundCoord(y), points, attrs: marker.attrs, label: marker.attrs.label }),
    }, false));
  }, []);

  const insertVertex = useCallback((event: PointerEvent, marker: EntityRow, afterIndex: number, midPoint: MapPoint) => {
    const { saving, tool, markers, viewport, setLive, frame, stage } = paramsRef.current;
    if (!event.isPrimary || event.button !== 0 || saving.current || tool !== "select") return;
    event.stopPropagation();
    const pt = markers.find(({ row }) => row.id === marker.id)?.point;
    if (!pt || pt.points.length >= 200) return;
    const nextPoints = [
      ...pt.points.slice(0, afterIndex + 1),
      midPoint,
      ...pt.points.slice(afterIndex + 1),
    ];
    const [x, y] = nextPoints.reduce(([a, b], [u, v]) => [a + u / nextPoints.length, b + v / nextPoints.length], [0, 0]);
    const nextGeom: Geometry = { x: roundCoord(x), y: roundCoord(y), points: nextPoints };
    viewport.current?.setPointerCapture(event.pointerId);
    stageRectRef.current = stage.current?.getBoundingClientRect() ?? null;
    setLive({ id: marker.id, geometry: nextGeom });
    gesture.current = {
      pointer: event.pointerId, x: event.clientX, y: event.clientY, origin: frame.getOrigin(),
      trace: [midPoint], moved: true, marker, geometry: nextGeom, vertexIndex: afterIndex + 1,
    };
  }, []);

  const start = useCallback((event: PointerEvent, marker?: EntityRow) => {
    const { saving, tool, stage, temporal, setPlaying, viewport, frame, markers, playhead } = paramsRef.current;
    const d = deskRef.current;
    if (!event.isPrimary || event.button !== 0 || saving.current || (marker && tool !== "select")) return;
    if (!marker && !stage.current?.contains(event.target as Node) && tool !== "select") return;
    if (!marker && (event.target as Element).closest("button,input,select")) return;
    if (marker) {
      event.stopPropagation();
      if (temporal) setPlaying(false);
      d.openRecord("map_marker", marker.id);
    }
    viewport.current?.setPointerCapture(event.pointerId);
    const isPanCandidate = !marker && tool === "select";
    if (isPanCandidate) {
      frame.invalidateBounds();
      stageRectRef.current = null;
    } else {
      stageRectRef.current = stage.current?.getBoundingClientRect() ?? null;
    }
    gesture.current = {
      pointer: event.pointerId, x: event.clientX, y: event.clientY, origin: frame.getOrigin(),
      trace: isPanCandidate ? [] : [coords(event, true)], moved: false, marker,
      geometry: marker ? markers.find(({ row }) => row.id === marker.id)?.point : undefined,
      time: temporal ? playhead : undefined,
    };
  }, [coords]);

  const move = useCallback((event: PointerEvent) => {
    const { pathTool, tool, snapPoint, setDrawing, frame, vertices } = paramsRef.current;
    const current = gesture.current;
    if (!current) {
      if (pathTool && event.pointerType !== "touch") {
        const pt = coords(event, false);
        pendingHoverRef.current = tool === "region" && snapPoint ? snapPoint(pt) : pt;
        scheduleMoveFlush();
      }
      return;
    }
    if (current.pointer !== event.pointerId) return;
    const dx = event.clientX - current.x, dy = event.clientY - current.y;
    if (!current.moved && Math.hypot(dx, dy) < 5) return;
    const justStartedMoving = !current.moved;
    current.moved = true;
    if (justStartedMoving) setDrawing(true);
    if (current.marker && current.geometry && current.vertexIndex !== undefined) {
      const point = coords(event, true);
      const points = current.geometry.points.map((p, i) => (i === current.vertexIndex ? point : p));
      const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
      pendingLiveRef.current = { id: current.marker.id, geometry: { x: roundCoord(x), y: roundCoord(y), points } };
      scheduleMoveFlush();
    } else if (current.marker && current.geometry) {
      const next = movedGeometry(current.geometry, dx, dy, true);
      const base = current.time === undefined ? null : markerPoint(current.marker);
      const geometry = base ? { ...next, points: shiftPoints(base.points, next.x - base.x, next.y - base.y) } : next;
      pendingLiveRef.current = { id: current.marker.id, geometry };
      scheduleMoveFlush();
    } else if (tool === "select") {
      frame.panTo({ x: current.origin.x + dx, y: current.origin.y + dy });
    } else if (tool === "region" && vertices.length === 0) {
      const point = coords(event, true);
      const previous = current.trace[current.trace.length - 1];
      if (current.trace.length < 1600 && (!previous || Math.hypot(point[0] - previous[0], point[1] - previous[1]) >= .3)) {
        current.trace.push(point);
        pendingTraceRef.current = [...current.trace];
        scheduleMoveFlush();
      }
    }
  }, [coords, movedGeometry, scheduleMoveFlush]);

  const end = useCallback((event: PointerEvent) => {
    const {
      setDrawing, setTrace, setLive, persist, temporal, playhead, onDraft,
      tool, map, vertices, lastVertex, minimum, snapPoint, frame, setVertices, label, setLabel, pathTool,
    } = paramsRef.current;
    const d = deskRef.current;
    const current = gesture.current;
    if (!current || current.pointer !== event.pointerId) return;
    gesture.current = null;
    if (moveRafRef.current) {
      cancelAnimationFrame(moveRafRef.current);
      moveRafRef.current = 0;
    }
    pendingHoverRef.current = undefined;
    pendingLiveRef.current = undefined;
    pendingTraceRef.current = null;
    if (current.moved) setDrawing(false);
    if (current.trace.length > 0) setTrace([]);
    if (current.marker) setLive(null);

    const isPanning = !current.marker && tool === "select";
    if (isPanning) {
      if (current.moved) frame.commitPan();
      stageRectRef.current = null;
      if (event.type === "pointercancel" || event.type === "lostpointercapture") return;
      if (!current.moved && d.entityId !== map.id) d.patch({ entityId: map.id });
      return;
    }

    if (event.type === "pointercancel" || event.type === "lostpointercapture") {
      stageRectRef.current = null;
      return;
    }
    const point = coords(event, true);
    const { marker, geometry, moved } = current;
    if (marker && geometry && current.vertexIndex !== undefined) {
      stageRectRef.current = null;
      if (moved) {
        const points = geometry.points.map((p, i) => (i === current.vertexIndex ? point : p));
        const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
        const original = markerPoint(marker);
        void persist(() => d.saveEntity({
          ...marker,
          attrs: mapMarkerAttrs({ ...original, x: roundCoord(x), y: roundCoord(y), points, attrs: marker.attrs, label: marker.attrs.label }),
        }, false));
      }
      return;
    }
    if (marker && geometry) {
      if (moved) {
        const next = movedGeometry(geometry, event.clientX - current.x, event.clientY - current.y, true);
        stageRectRef.current = null;
        if (current.time !== undefined) {
          if (!temporal || current.time !== playhead) return;
          onDraft((draft) => ({
            id: marker.id,
            frame: { ...(draft?.id === marker.id && draft.frame.t === playhead ? draft.frame : {}), t: playhead, x: next.x, y: next.y },
          }));
          return;
        }
        const original = markerPoint(marker);
        void persist(() => d.saveEntity({ ...marker, attrs: mapMarkerAttrs({
          ...original, ...next, attrs: marker.attrs, label: marker.attrs.label,
        }) }, false));
      } else {
        stageRectRef.current = null;
      }
      return;
    }
    stageRectRef.current = null;
    if (tool === "region" && moved && vertices.length === 0) {
      let points = simplifyFreehand([...current.trace, point]);
      if (points.length > 200) points = points.filter((_, i) => i % Math.ceil(points.length / 200) === 0);
      if (points.length >= 3) void persist(() => createMarker("region", points));
    } else if (moved) return;
    else if (tool === "pin") void persist(() => createMarker("pin", [point]));
    else if (pathTool) {
      // Pointer capture retargets clicks, so detect a double-click at the last waypoint here.
      const previous = lastVertex.current;
      const { clientX: x, clientY: y, timeStamp: time } = event;
      lastVertex.current = { x, y, time };
      if (event.pointerType === "mouse" && previous && time - previous.time < 500
          && Math.hypot(x - previous.x, y - previous.y) < 6 && vertices.length >= minimum) {
        finish();
        return;
      }
      const snapped = tool === "region" && snapPoint ? snapPoint(point) : point;
      // Clicking back on the first vertex closes and finishes the region cleanly (like Figma / Mapbox Draw).
      if (tool === "region" && vertices.length >= 3) {
        const first = vertices[0];
        const closeRadius = 2.0 / Math.max(0.75, frame.getScale());
        if (Math.hypot(point[0] - first[0], point[1] - first[1]) <= closeRadius) {
          finish();
          return;
        }
      }
      const last = vertices[vertices.length - 1];
      if (vertices.length < 200 && (!last || Math.hypot(snapped[0] - last[0], snapped[1] - last[1]) > .4)) setVertices(vertices.concat([snapped]));
    } else if (tool === "label") {
      const text = label.trim() || "New Label";
      void persist(async () => {
        await createMarker("label", [point], undefined, text);
        if (label.trim()) setLabel("");
      });
    }
  }, [coords, movedGeometry, createMarker, finish]);

  const drop = useCallback((event: DragEvent<HTMLDivElement>) => {
    const { entities, stage, persist } = paramsRef.current;
    event.preventDefault();
    const id = Number(event.dataTransfer.getData("application/x-hw-location"));
    const place = entities.find((row) => row.id === id && row.entity_type === "location");
    if (place && stage.current?.contains(event.target as Node)) void persist(() => createMarker("pin", [coords(event, false)], place));
  }, [coords, createMarker]);

  const onKey = useCallback((event: KeyboardEvent<HTMLDivElement>) => {
    const { resetDraft, frame } = paramsRef.current;
    if (event.target !== event.currentTarget) return;
    if (event.key === "Escape") resetDraft();
    else frame.onKeyDown(event);
  }, []);

  return { createMarker, finish, coords, startVertex, insertVertex, removeVertex, start, move, end, drop, onKey };
}
