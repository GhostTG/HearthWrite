import { Fragment, useEffect, useEffectEvent, useMemo, useRef, useState, type Dispatch, type DragEvent, type KeyboardEvent, type PointerEvent, type SetStateAction } from "react";
import { useCanvasFrame } from "../../../../shared/h3/useCanvasFrame";
import { postManager } from "../../api";
import { useDesk } from "../../deskContext";
import type { EntityRow } from "../../types";
import { locationForPin, mapBreadcrumb } from "../mapLinks";
import { mapMarkerAttrs, markerPoint, MARKER_NAMES, parseSketch, roundCoord, shiftPoints, simplifyFreehand, type MapMarkerKind, type MapPoint } from "../mapMarkers";
import { AtlasCanvas } from "./AtlasCanvas";
import { AtlasStudio } from "./AtlasStudio";
import {
  newSeed, presetOf, readFeatures, readLayers, styleOf, stylesForPreset,
  WORLD_THEMES, worldClimateOf, worldSeaLevelOf, worldThemeOf,
  type AtlasBase,
} from "./presets";
import { roundAxis, timelineEvents } from "../storyMapMarkers";
import { characterTrail, onionSkin, resolveMarkerAtTime, type TemporalDraft } from "./temporal";
import { validHexColor } from "./atlasMeasure";
import { TemporalBar } from "./TemporalBar";

const TOOLS = [["select", "Select"], ["pin", "Pin"], ["region", "Region"], ["route", "Route"], ["label", "Label"]] as const;
type Tool = typeof TOOLS[number][0];

function ToolIcon({ id }: { id: Tool }) {
  switch (id) {
    case "select":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 3l14 9-6.5 1.5L9 20z" /></svg>;
    case "pin":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 21s-6-5.3-6-10a6 6 0 1 1 12 0c0 4.7-6 10-6 10z" /><circle cx="12" cy="11" r="2.2" /></svg>;
    case "region":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><polygon points="12 3 20 8 17 19 7 19 4 8" /></svg>;
    case "route":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="5" cy="18" r="2" /><circle cx="19" cy="6" r="2" /><path d="M7 17c3-5 7-2 10-9" /></svg>;
    case "label":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 6h14M12 6v13M9 19h6" /></svg>;
  }
}
type Geometry = { x: number; y: number; points: MapPoint[] };
type Gesture = {
  pointer: number; x: number; y: number; origin: { x: number; y: number };
  trace: MapPoint[]; moved: boolean; marker?: EntityRow; geometry?: Geometry;
  vertexIndex?: number;
  time?: number;
};
const pointString = (points: MapPoint[]) => points.map((point) => point.join(",")).join(" ");
const position = ({ x, y }: Geometry) => ({ left: `${x}%`, top: `${y}%` });

function ModeToggle({ label, pressed, onClick, disabled }: {
  label: string; pressed: boolean; onClick: () => void; disabled?: boolean;
}) {
  return <button type="button" className={pressed ? "on" : ""} aria-pressed={pressed} disabled={disabled} onClick={onClick}>{label}</button>;
}

export function AtlasSurface({ map, maps, playhead, playbackEpoch, onPlayhead, temporalDraft, onDraft }: {
  map: EntityRow; maps: EntityRow[]; playhead: number; playbackEpoch: number; onPlayhead: (t: number) => void;
  temporalDraft: TemporalDraft | null; onDraft: Dispatch<SetStateAction<TemporalDraft | null>>;
}) {
  const desk = useDesk();
  const stage = useRef<HTMLDivElement>(null);
  const viewport = useRef<HTMLDivElement>(null);
  const frame = useCanvasFrame({
    min: 1,
    max: 4,
    step: 0.25,
    bounds: () => viewport.current?.getBoundingClientRect() ?? null,
  });
  const { entities, links } = desk.payload;
  const [tool, setTool] = useState<Tool>("select");
  const [routeStyle, setRouteStyle] = useState<"solid" | "dashed">("solid");
  const [studio, setStudio] = useState(false);
  const [list, setList] = useState(false);
  const [playingEpoch, setPlayingEpoch] = useState<number | null>(null);
  const playing = playingEpoch === playbackEpoch;
  const setPlaying = (next: boolean) => setPlayingEpoch(next ? playbackEpoch : null);
  const [character, setCharacter] = useState(0);
  const [compare, setCompare] = useState<number | null>(null);
  const [vertices, setVertices] = useState<MapPoint[]>([]);
  const [hover, setHover] = useState<MapPoint | null>(null);
  const [trace, setTrace] = useState<MapPoint[]>([]);
  const [live, setLive] = useState<{ id: number; geometry: Geometry } | null>(null);
  const [label, setLabel] = useState("");
  const [busy, setBusy] = useState(false);
  const [drawing, setDrawing] = useState(false);
  const file = useRef<HTMLInputElement>(null);
  const gesture = useRef<Gesture | null>(null);
  const lastVertex = useRef<{ x: number; y: number; time: number } | null>(null);
  const saving = useRef(false);
  const preset = presetOf(map.attrs);
  const seed = map.attrs.seed || String(map.id);
  const mapStyle = styleOf(map.attrs.map_style, preset);
  const worldTheme = worldThemeOf(map.attrs.map_theme);
  const worldClimate = worldClimateOf(map.attrs.climate);
  const worldSeaLevel = worldSeaLevelOf(map.attrs.sea_level);
  const styleOptions = stylesForPreset(preset);
  const temporal = map.attrs.temporal_enabled === "1";
  const floor = Math.max(-5, Math.min(20, Number.parseInt(map.attrs.floor_level || "0", 10) || 0));
  const layers = readLayers(map.attrs.layers, preset);
  const features = readFeatures(map.attrs.features);
  const image = map.media_url || map.attrs.image_url;
  const sketches = parseSketch(map.attrs.sketch);
  const breadcrumb = mapBreadcrumb(maps, map);
  const mapMarkers = useMemo(
    () => entities.filter((row) => row.entity_type === "map_marker" && row.parent_id === map.id)
      .map((row) => ({ row, place: locationForPin(links, entities, row.id) })),
    [entities, links, map.id],
  );
  const markers = mapMarkers.map(({ row, place }) => {
    const state = temporal ? resolveMarkerAtTime(row, playhead, true, temporalDraft?.id === row.id ? temporalDraft.frame : undefined) : null;
    const point = state ?? markerPoint(row);
    const name = (state ? state.label : row.attrs.label) || row.name || place?.name || MARKER_NAMES[point.kind];
    return { row, point, name, shown: state?.visible ?? true };
  });
  const events = useMemo(() => temporal ? timelineEvents(entities) : [], [temporal, entities]);
  const ghosts = useMemo(() => temporal && compare !== null ? onionSkin(mapMarkers.map(({ row }) => row), compare) : [], [temporal, compare, mapMarkers]);
  const stops = useMemo(() => temporal && character
    ? characterTrail(character, mapMarkers.flatMap(({ row, place }) => place ? [{ row, locationId: place.id }] : []), events, links, 100)
    : [], [temporal, character, mapMarkers, events, links]);
  const trail = stops.filter(({ t }) => t <= playhead);
  const trailNumbers = new Map<string, string[]>();
  trail.forEach(({ x, y }, i) => {
    const key = `${x},${y}`;
    const numbers = trailNumbers.get(key) ?? [];
    numbers.push(String(i + 1));
    trailNumbers.set(key, numbers);
  });
  const pathTool = tool === "region" || tool === "route";
  const minimum = tool === "region" ? 3 : 2;
  const preview = trace.length ? trace : hover && vertices.length ? [...vertices, hover] : vertices;

  const advance = useEffectEvent(() => {
    if (!playing) return;
    if (temporalDraft?.frame.t === playhead && mapMarkers.some(({ row }) => row.id === temporalDraft.id)) {
      setPlaying(false);
      return;
    }
    const next = Math.min(100, roundAxis(playhead + 0.5));
    onPlayhead(next);
    if (next === 100) setPlaying(false);
  });
  useEffect(() => {
    if (!playing || !temporal) return;
    const timer = window.setInterval(() => advance(), 50);
    return () => window.clearInterval(timer);
  }, [playing, temporal]);

  const { zoomBy, reclamp } = frame;
  useEffect(() => {
    const el = viewport.current;
    if (!el) return;
    const onWheel = (event: WheelEvent) => {
      if (!event.deltaY) return;
      event.preventDefault();
      const rect = el.getBoundingClientRect();
      zoomBy(event.deltaY < 0 ? 1 : -1, {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
      });
    };
    const resize = new ResizeObserver(() => reclamp());
    resize.observe(el);
    el.addEventListener("wheel", onWheel, { passive: false });
    return () => {
      resize.disconnect();
      el.removeEventListener("wheel", onWheel);
    };
  }, [zoomBy, reclamp]);

  async function persist(action: () => Promise<unknown>) {
    if (saving.current) return;
    saving.current = true;
    setBusy(true);
    try { await action(); } catch (error) { desk.fail(error); }
    finally { saving.current = false; setBusy(false); }
  }

  async function saveMap(attrs: Record<string, string>, mediaId = map.media_id) {
    const saved = await desk.saveEntity({ ...map, media_id: mediaId, attrs: { ...map.attrs, ...attrs } }, false);
    if (!saved) throw new Error("Map could not be saved.");
    return saved;
  }

  function editMap(attrs: Record<string, string>) {
    void persist(() => saveMap(attrs));
  }

  function choosePreset(next: AtlasBase) {
    if (next === "image" && !image) { file.current?.click(); return; }
    editMap({ preset: next, seed, base: next === "image" ? "image" : "sketch" });
  }

  async function upload(uploaded: File) {
    if (uploaded.size > 5 * 1024 * 1024) throw new Error("Image must be 5 MB or smaller.");
    const data = await postManager(desk.boot, "hw_story_manager_media_upload", { file: uploaded, size: "large" });
    const id = Number(data.media_id || 0);
    if (!id) throw new Error("Image upload did not return an attachment.");
    await saveMap({
      preset: "image", seed, base: "image", image_url: String(data.media_url || ""),
      w: String(data.width || ""), h: String(data.height || ""),
    }, id);
  }

  function resetDraft() { lastVertex.current = null; setVertices([]); setHover(null); setTrace([]); }

  async function createMarker(kind: MapMarkerKind, points: MapPoint[], location?: EntityRow) {
    if (points.length < (kind === "region" ? 3 : kind === "route" ? 2 : 1)) return;
    const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
    const name = location?.name || `New ${kind}`;
    const saved = await desk.saveEntity({
      entity_type: "map_marker", parent_id: map.id, name,
      attrs: {
        ...mapMarkerAttrs({ kind, x, y, points, label: name }),
        ...(kind === "route" ? { style: routeStyle } : {}),
      },
    }, true);
    if (!saved) throw new Error(`${MARKER_NAMES[kind]} could not be saved.`);
    resetDraft();
    setTool("select");
    if (location) await desk.linkPair("entity", saved.id, "entity", location.id, "pin_of");
  }

  function finish() {
    if (pathTool && vertices.length >= minimum) void persist(() => createMarker(tool, vertices));
  }

  function coords(event: { clientX: number; clientY: number }): MapPoint {
    const rect = stage.current?.getBoundingClientRect();
    if (!rect?.width || !rect.height) return [50, 50];
    return [roundCoord((event.clientX - rect.left) / rect.width * 100), roundCoord((event.clientY - rect.top) / rect.height * 100)];
  }

  function startVertex(event: PointerEvent, marker: EntityRow, vertexIndex: number) {
    if (!event.isPrimary || event.button !== 0 || saving.current || tool !== "select") return;
    event.stopPropagation();
    viewport.current?.setPointerCapture(event.pointerId);
    const pt = markers.find(({ row }) => row.id === marker.id)?.point;
    if (!pt) return;
    gesture.current = {
      pointer: event.pointerId, x: event.clientX, y: event.clientY, origin: frame.origin,
      trace: [coords(event)], moved: false, marker, geometry: pt, vertexIndex,
    };
  }

  function removeVertex(marker: EntityRow, vertexIndex: number) {
    const original = markerPoint(marker);
    const minPts = original.kind === "region" ? 3 : 2;
    if (original.points.length <= minPts) return;
    const points = original.points.filter((_, i) => i !== vertexIndex);
    const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
    void persist(() => desk.saveEntity({
      ...marker,
      attrs: mapMarkerAttrs({ ...original, x: roundCoord(x), y: roundCoord(y), points, attrs: marker.attrs, label: marker.attrs.label }),
    }, false));
  }

  function start(event: PointerEvent, marker?: EntityRow) {
    if (!event.isPrimary || event.button !== 0 || saving.current || (marker && tool !== "select")) return;
    if (!marker && !stage.current?.contains(event.target as Node) && tool !== "select") return;
    if (!marker && (event.target as Element).closest("button,input,select")) return;
    if (marker) {
      event.stopPropagation();
      if (temporal) setPlaying(false);
      desk.openRecord("map_marker", marker.id);
    }
    viewport.current?.setPointerCapture(event.pointerId);
    gesture.current = {
      pointer: event.pointerId, x: event.clientX, y: event.clientY, origin: frame.origin,
      trace: [coords(event)], moved: false, marker,
      geometry: marker ? markers.find(({ row }) => row.id === marker.id)?.point : undefined,
      time: temporal ? playhead : undefined,
    };
  }

  function move(event: PointerEvent) {
    const current = gesture.current;
    if (!current) {
      if (pathTool && event.pointerType !== "touch") setHover(coords(event));
      return;
    }
    if (current.pointer !== event.pointerId) return;
    const dx = event.clientX - current.x, dy = event.clientY - current.y;
    if (!current.moved && Math.hypot(dx, dy) < 5) return;
    current.moved = true;
    setDrawing(true);
    if (current.marker && current.geometry && current.vertexIndex !== undefined) {
      const point = coords(event);
      const points = current.geometry.points.map((p, i) => (i === current.vertexIndex ? point : p));
      const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
      setLive({ id: current.marker.id, geometry: { x: roundCoord(x), y: roundCoord(y), points } });
    } else if (current.marker && current.geometry) {
      const next = movedGeometry(current.geometry, dx, dy);
      const base = current.time === undefined ? null : markerPoint(current.marker);
      const geometry = base ? { ...next, points: shiftPoints(base.points, next.x - base.x, next.y - base.y) } : next;
      setLive({ id: current.marker.id, geometry });
    } else if (tool === "select") {
      frame.setOrigin({ x: current.origin.x + dx, y: current.origin.y + dy });
    } else if (tool === "region" && vertices.length === 0) {
      const point = coords(event);
      const previous = current.trace[current.trace.length - 1];
      if (current.trace.length < 1600 && Math.hypot(point[0] - previous[0], point[1] - previous[1]) >= .3) {
        current.trace.push(point);
        setTrace([...current.trace]);
      }
    }
  }

  function movedGeometry(origin: Geometry, dx: number, dy: number): Geometry {
    const rect = stage.current?.getBoundingClientRect();
    if (!rect?.width || !rect.height) return origin;
    const x = dx / rect.width * 100, y = dy / rect.height * 100;
    return { x: roundCoord(origin.x + x), y: roundCoord(origin.y + y), points: shiftPoints(origin.points, x, y) };
  }

  function end(event: PointerEvent) {
    const current = gesture.current;
    if (!current || current.pointer !== event.pointerId) return;
    gesture.current = null;
    setDrawing(false);
    setTrace([]);
    setLive(null);
    if (event.type === "pointercancel" || event.type === "lostpointercapture") return;
    const point = coords(event);
    const { marker, geometry, moved } = current;
    if (marker && geometry && current.vertexIndex !== undefined) {
      if (moved) {
        const points = geometry.points.map((p, i) => (i === current.vertexIndex ? point : p));
        const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
        const original = markerPoint(marker);
        void persist(() => desk.saveEntity({
          ...marker,
          attrs: mapMarkerAttrs({ ...original, x: roundCoord(x), y: roundCoord(y), points, attrs: marker.attrs, label: marker.attrs.label }),
        }, false));
      }
      return;
    }
    if (marker && geometry) {
      if (moved) {
        const next = movedGeometry(geometry, event.clientX - current.x, event.clientY - current.y);
        if (current.time !== undefined) {
          if (!temporal || current.time !== playhead) return;
          onDraft((draft) => ({
            id: marker.id,
            frame: { ...(draft?.id === marker.id && draft.frame.t === playhead ? draft.frame : {}), t: playhead, x: next.x, y: next.y },
          }));
          return;
        }
        const original = markerPoint(marker);
        void persist(() => desk.saveEntity({ ...marker, attrs: mapMarkerAttrs({
          ...original, ...next, attrs: marker.attrs, label: marker.attrs.label,
        }) }, false));
      }
      return;
    }
    if (tool === "select") {
      if (!moved && desk.entityId !== map.id) desk.patch({ entityId: map.id });
    } else if (tool === "region" && moved && vertices.length === 0) {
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
      const last = vertices[vertices.length - 1];
      if (vertices.length < 200 && (!last || Math.hypot(point[0] - last[0], point[1] - last[1]) > .6)) setVertices(vertices.concat([point]));
    } else if (tool === "label" && label.trim()) {
      void persist(async () => {
        if (sketches.length >= 40) throw new Error("A map can have up to 40 sketch labels and shapes.");
        await saveMap({ sketch: JSON.stringify([...sketches, { type: "label", x: point[0], y: point[1], text: label.trim(), swatch: "accent" }]) });
        setLabel("");
        setTool("select");
      });
    }
  }

  function drop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    const id = Number(event.dataTransfer.getData("application/x-hw-location"));
    const place = entities.find((row) => row.id === id && row.entity_type === "location");
    if (place && stage.current?.contains(event.target as Node)) void persist(() => createMarker("pin", [coords(event)], place));
  }

  function onKey(event: KeyboardEvent<HTMLDivElement>) {
    if (event.target !== event.currentTarget) return;
    if (event.key === "Escape") resetDraft();
    else frame.onKeyDown(event);
  }

  const visible = (id: keyof typeof layers) => layers[id].visible && layers[id].opacity > 0;
  return (
    <>
      <div className="canvas-bar atlas-bar">
        <select aria-label="Map" value={map.id} onChange={(event) => desk.openRecord("map", Number(event.target.value))}>
          {maps.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
        </select>
        {breadcrumb.length > 1 ? <nav aria-label="Map breadcrumb" className="atlas-crumbs">
          {breadcrumb.map((row, i) => i === breadcrumb.length - 1 ? <span key={row.id} aria-current="page">{row.name}</span>
            : <button type="button" key={row.id} className="btn sm" onClick={() => desk.openRecord("map", row.id)}>{row.name} ›</button>)}
        </nav> : null}
        {styleOptions.length > 0 ? (
          <select aria-label={preset === "world" ? "Landmass style" : "City layout"} value={mapStyle} disabled={busy} onChange={(event) => editMap({ map_style: event.target.value })}>
            {styleOptions.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select>
        ) : null}
        {preset === "world" ? (
          <select aria-label="Cartography" value={worldTheme} disabled={busy} onChange={(event) => editMap({ map_theme: event.target.value })}>
            {WORLD_THEMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select>
        ) : null}
        {preset !== "image" && preset !== "sketch" ? <button type="button" className="btn sm" disabled={busy} onClick={() => editMap({ seed: newSeed() })}>New seed</button> : null}
        {preset === "floorplan" ? <select aria-label="Floor" value={floor} disabled={busy} onChange={(event) => editMap({ floor_level: event.target.value })}>
          {Array.from({ length: 26 }, (_, i) => i - 5).map((level) => <option key={level} value={level}>Floor {level}</option>)}
        </select> : null}
        <button type="button" className="btn sm" aria-pressed={list} onClick={() => setList(!list)}>{list ? "Canvas" : "Markers"}</button>
        <div className="seg atlas-modes" role="group" aria-label="Atlas modes">
          <ModeToggle label="Temporal" pressed={temporal} disabled={busy} onClick={() => {
            setPlaying(false); setCompare(null); onDraft(null);
            editMap({ temporal_enabled: temporal ? "0" : "1" });
          }} />
          <ModeToggle label="Studio tools" pressed={studio} onClick={() => setStudio(!studio)} />
        </div>
        <button type="button" className="btn sm pri" onClick={() => desk.patch({ atlasDraft: {} })}>+ New map</button>
        <input ref={file} type="file" accept="image/jpeg,image/png,image/webp" hidden aria-label="Map image" onChange={(event) => {
          const uploaded = event.target.files?.[0];
          event.target.value = "";
          if (uploaded) void persist(() => upload(uploaded));
        }} />
      </div>
      <div className="atlas-body">
        {list ? <ul className="map-pin-list" aria-label="Map markers">
          {markers.map(({ row, point, name, shown }) => (
            <li key={row.id} className={shown ? undefined : "is-time-muted"}>
              <button type="button" className="btn" aria-current={desk.entityId === row.id ? "true" : undefined} onClick={() => {
                if (temporal) setPlaying(false);
                desk.openRecord("map_marker", row.id);
              }}>{name}<span>{MARKER_NAMES[point.kind]}</span></button>
            </li>
          ))}
        </ul> : <div className="atlas-board">
          <div ref={viewport} className={`canvas-view atlas-viewport${tool !== "select" ? " is-marking" : ""}${drawing ? " is-dragging" : ""}`}
            tabIndex={0} aria-label="Map surface" onKeyDown={onKey} onPointerDown={start}
            onPointerMove={move} onPointerUp={end} onPointerCancel={end} onLostPointerCapture={end}
            onPointerLeave={() => setHover(null)}
            onDragOver={(event) => { if (event.dataTransfer.types.includes("application/x-hw-location")) event.preventDefault(); }} onDrop={drop}>
            <div className="canvas-world" style={{ transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})` }}>
              <div className="map-stage" ref={stage}>
                {preset === "image" && image && visible("terrain") ? <img className="base" alt="" src={image} style={{ opacity: layers.terrain.opacity }} draggable={false} /> : null}
                {preset !== "image" ? <AtlasCanvas preset={preset} seed={seed} style={mapStyle} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} floor={floor} layers={map.attrs.layers} features={map.attrs.features} /> : null}
                <svg className="marks" viewBox="0 0 100 100" preserveAspectRatio="none">
                  {(preset === "floorplan" || preset === "image") && visible("grid") ? <g className="atlas-grid" opacity={layers.grid.opacity}>
                    {Array.from({ length: 49 }, (_, i) => (i + 1) * 2).map((n) => <path key={n} d={`M ${n},0 V 100 M 0,${n} H 100`} className={n % 10 === 0 ? "major" : undefined} />)}
                  </g> : null}
                  {ghosts.map(({ row, point }) => {
                    const layer = point.kind === "region" ? "realms" : "routes";
                    if (point.kind === "pin" || !visible(layer)) return null;
                    const className = `atlas-ghost-vector sw-${point.swatch}`;
                    return <g key={row.id} opacity={layers[layer].opacity} aria-hidden="true">
                      {point.kind === "region" ? <polygon className={className} points={pointString(point.points)} />
                        : <polyline className={className} points={pointString(point.points)} />}
                    </g>;
                  })}
                  {markers.map(({ row, point, name, shown }) => {
                    if (!shown || point.kind === "pin" || !visible(point.kind === "region" ? "realms" : "routes")) return null;
                    const shape = live?.id === row.id ? live.geometry : point;
                    const region = point.kind === "region";
                    const customHex = validHexColor(row.attrs.custom_color);
                    const style = {
                      opacity: layers[region ? "realms" : "routes"].opacity,
                      ...(customHex ? { "--atlas-swatch": customHex } : {}),
                    } as React.CSSProperties;
                    const isSelected = desk.entityId === row.id;
                    const className = `atlas-vector ${region ? "region" : "atlas-route"} sw-${point.swatch}${isSelected ? " on" : ""}`;
                    const interaction = {
                      className, role: "button", tabIndex: tool === "select" ? 0 : -1, "aria-label": name,
                      onPointerDown: (event: PointerEvent) => start(event, row),
                      onKeyDown: (event: KeyboardEvent) => {
                        if (event.key === "Enter" || event.key === " ") { event.preventDefault(); desk.openRecord("map_marker", row.id); }
                      },
                    };
                    return <g key={row.id} style={style}>{region ? <polygon {...interaction} points={pointString(shape.points)} />
                      : <path {...interaction} d={`M ${shape.points.map((p) => p.join(" ")).join(" L ")}`} strokeDasharray={row.attrs.style === "dashed" ? "7 5" : undefined} />}
                      {isSelected && tool === "select" && !temporal && shape.points.map(([vx, vy], idx) => (
                        <circle
                          key={idx}
                          className="atlas-vertex"
                          cx={vx}
                          cy={vy}
                          r={1.15}
                          onPointerDown={(event) => startVertex(event, row, idx)}
                          onDoubleClick={(event) => { event.stopPropagation(); removeVertex(row, idx); }}
                        />
                      ))}
                    </g>;
                  })}
                  {pathTool && preview.length > 0 ? <polyline className={`atlas-draft ${tool === "region" ? "is-region" : ""}`} points={pointString(preview)} /> : null}
                  {pathTool ? vertices.map(([x, y], i) => <path key={i} className="atlas-node" d={`M ${x},${y} h .1`} />) : null}
                </svg>
                {visible("labels") ? sketches.filter((shape) => shape.type === "label").map((shape, i) => (
                  <span className={`atlas-label sw-${shape.swatch}`} key={i} style={{ left: `${shape.x}%`, top: `${shape.y}%`, opacity: layers.labels.opacity }}>{shape.text}</span>
                )) : null}
                {ghosts.map(({ row, point }) => {
                  const layer = point.kind === "pin" ? "pins" : point.kind === "region" ? "realms" : "routes";
                  if (!visible(layer)) return null;
                  return <Fragment key={row.id}>
                    {point.kind === "pin" ? <span className={`pin atlas-ghost-pin sw-${point.swatch}`}
                      style={{ ...position(point), opacity: layers.pins.opacity * .52 }} aria-hidden="true" /> : null}
                    {visible("labels") ? <span className={`atlas-label atlas-ghost-label sw-${point.swatch}${point.kind === "pin" ? " is-pin" : ""}${point.x > 74 ? " flip" : ""}`}
                      style={{ ...position(point), opacity: layers.labels.opacity * .52 }} aria-hidden="true">{point.label || row.name}</span> : null}
                  </Fragment>;
                })}
                {markers.map(({ row, point, name, shown }) => {
                  const shape = live?.id === row.id ? live.geometry : point;
                  const selected = desk.entityId === row.id ? " on" : "";
                  const shapeLayer = point.kind === "route" ? "routes" : point.kind === "region" ? "realms" : "pins";
                  if (!shown || !visible(shapeLayer)) return null;
                  const customHex = validHexColor(row.attrs.custom_color);
                  const swatchStyle = customHex ? ({ "--atlas-swatch": customHex } as React.CSSProperties) : undefined;
                  const labelClass = `atlas-label sw-${point.swatch}${point.kind === "pin" ? " is-pin" : ""}${shape.x > 74 ? " flip" : ""}`;
                  const labelStyle = { ...position(shape), opacity: layers.labels.opacity, ...swatchStyle };
                  return <Fragment key={row.id}>
                    {point.kind === "pin" ? <button type="button" className={`pin sw-${point.swatch}${selected}`} style={{ ...position(shape), opacity: layers.pins.opacity, ...swatchStyle }} aria-label={name}
                      onPointerDown={(event) => start(event, row)} onClick={() => { if (tool === "select") desk.openRecord("map_marker", row.id); }} /> : null}
                    {visible("labels") && (point.kind !== "pin" && tool === "select"
                      ? <button className={labelClass} type="button" style={labelStyle} onClick={() => desk.openRecord("map_marker", row.id)}>{name}</button>
                      : <span className={labelClass} style={labelStyle}>{name}</span>)}
                  </Fragment>;
                })}
                {trail.length ? <svg className="atlas-trail" viewBox="0 0 100 100" preserveAspectRatio="none"
                  role="img" aria-label={trail.map(({ label }, i) => `${i + 1}. ${label}`).join("; ")}>
                  <polyline points={trail.map(({ x, y }) => `${x},${y}`).join(" ")} />
                  {[...trailNumbers].map(([position, numbers]) => {
                    const [x, y] = position.split(",").map(Number);
                    return <text key={position} x={x} y={y} dy="-0.75" textAnchor="middle">{numbers.join(", ")}</text>;
                  })}
                </svg> : null}
              </div>
            </div>
          </div>
          <div className="atlas-dock" role="group" aria-label="Atlas tools">
            {TOOLS.map(([id, name]) => <button type="button" key={id} className="btn sm atlas-tool" title={name} aria-label={name} aria-pressed={tool === id} onClick={() => { setTool(id); resetDraft(); }}>
              <ToolIcon id={id} />
            </button>)}
          </div>
          {tool === "label" || tool === "route" || (pathTool && vertices.length > 0) || (preset === "image" && !image) ? <div className="atlas-tool-actions">
            {tool === "label" ? <input aria-label="Label text" placeholder="Label text" maxLength={80} value={label} onChange={(event) => setLabel(event.target.value)} /> : null}
            {tool === "route" ? (
              <div className="seg" role="group" aria-label="Route line style">
                <button type="button" className={routeStyle === "solid" ? "on" : undefined} aria-pressed={routeStyle === "solid"} onClick={() => setRouteStyle("solid")}>Solid</button>
                <button type="button" className={routeStyle === "dashed" ? "on" : undefined} aria-pressed={routeStyle === "dashed"} onClick={() => setRouteStyle("dashed")}>Dashed</button>
              </div>
            ) : null}
            {pathTool && vertices.length ? <>
              <button type="button" className="btn sm" disabled={vertices.length < minimum || busy} onClick={finish}>Finish</button>
              <button type="button" className="btn sm" onClick={resetDraft}>Cancel</button>
            </> : null}
            {preset === "image" && !image ? <button type="button" className="btn sm" onClick={() => file.current?.click()}>Upload image</button> : null}
          </div> : null}
          <div className="atlas-zoom" role="group" aria-label="Map zoom">
            <button type="button" className="btn sm" onClick={frame.fit}>Fit</button>
            <button type="button" className="ico" aria-label="Zoom out" disabled={!frame.canZoomOut} onClick={frame.zoomOut}>−</button>
            <span>{Math.round(frame.scale * 100)}%</span>
            <button type="button" className="ico" aria-label="Zoom in" disabled={!frame.canZoomIn} onClick={frame.zoomIn}>+</button>
          </div>
          {preset === "world" ? <>
            <div className="atlas-compass" aria-label="North"><span>N</span><svg viewBox="0 0 40 40" aria-hidden="true"><path d="M20 2 24 16 38 20 24 24 20 38 16 24 2 20 16 16Z M20 2V38 M2 20H38" /></svg></div>
            <div className="atlas-scale"><span>0</span><span>{Math.round(100 / frame.scale)} km</span><i /></div>
          </> : null}
        </div>}
        {studio ? <AtlasStudio preset={preset} seed={seed} style={mapStyle} worldTheme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} layers={layers} features={features} busy={busy}
          onLayer={(id, patch) => editMap({ layers: JSON.stringify({ ...layers, [id]: { ...layers[id], ...patch } }) })}
          onFeature={(id, enabled) => editMap({ features: JSON.stringify({ ...features, [id]: enabled }) })}
          onPreset={choosePreset} onStyle={(next) => editMap({ map_style: next })}
          onWorldTheme={(next) => editMap({ map_theme: next })}
          onClimate={(next) => editMap({ climate: next })}
          onSeaLevel={(next) => editMap({ sea_level: next })}
          onSeed={(next) => editMap({ seed: next })} onUpload={() => file.current?.click()} /> : null}
      </div>
      {temporal ? <TemporalBar events={events} playhead={playhead} playing={playing} character={character} compare={compare}
        onSeek={(t) => { setPlaying(false); onPlayhead(t); }}
        onPlay={() => {
          if (!playing) {
            onDraft(null);
            if (playhead >= 100) onPlayhead(0);
          }
          setPlaying(!playing);
        }}
        onCharacter={setCharacter}
        onCompare={() => { setPlaying(false); setCompare(compare === null ? playhead : null); }} /> : null}
    </>
  );
}
