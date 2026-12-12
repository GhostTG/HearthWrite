import { useEffect, useRef, useState, type DragEvent, type PointerEvent as ReactPointerEvent } from "react";
import { ChipSet, SelectField } from "../../../shared/h3/FieldSet";
import { useCanvasFrame } from "../../../shared/h3/useCanvasFrame";
import { postManager } from "../api";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { currentMap, eventsAtLocation, locationForPin, storyMaps, whenLabel } from "./mapLinks";
import { mapMarkerAttrs, markerPoint, parseSketch, roundCoord, shiftPoints, type MapPoint } from "./mapMarkers";
import "./map-surface.css";

type Live = { id: number; x: number; y: number; points: MapPoint[] };

function storyEvents(entities: EntityRow[]) {
  return entities.filter((row) => row.entity_type === "timeline_event" && row.attrs?.kind !== "axis_scale" && row.attrs?.axis_start && row.attrs?.show_on_map !== "0");
}

export function MapView() {
  const desk = useDesk();
  const frame = useCanvasFrame();
  const { entities, links } = desk.payload;
  const maps = storyMaps(entities);
  const map = currentMap(entities, desk.entityId);
  const markers = entities.filter((row) => row.entity_type === "map_marker" && map && row.parent_id === map.id);
  const [tool, setTool] = useState("select");
  const [listMode, setListMode] = useState(desk.phone);
  const [draft, setDraft] = useState<MapPoint[]>([]);
  const [labelText, setLabelText] = useState("");
  const [live, setLive] = useState<Live | null>(null);
  const [dragging, setDragging] = useState(false);
  const [timeId, setTimeId] = useState<number | null>(null);
  const cleanup = useRef<(() => void) | null>(null);
  const stageRef = useRef<HTMLDivElement | null>(null);
  const fileRef = useRef<HTMLInputElement | null>(null);
  const panDrag = useRef<{ x: number; y: number; ox: number; oy: number; moved: boolean } | null>(null);
  const pinDrag = useRef<{ id: number; x: number; y: number; origin: Live; latest: Live | null } | null>(null);
  const click = useRef<{ x: number; y: number } | null>(null);
  const saveTimer = useRef(0);
  useEffect(() => () => {
    cleanup.current?.();
    window.clearTimeout(saveTimer.current);
  }, []);

  function rectangle(start: { clientX: number; clientY: number }, end: { clientX: number; clientY: number }): MapPoint[] {
    const a = pointFrom(start);
    const b = pointFrom(end);
    return [[a.x, a.y], [b.x, a.y], [b.x, b.y], [a.x, b.y]];
  }

  function geometry(marker: EntityRow): Live {
    if (live?.id === marker.id) return live;
    const point = markerPoint(marker);
    return { id: marker.id, x: point.x, y: point.y, points: point.points };
  }

  function pointFrom(event: { clientX: number; clientY: number }) {
    const stage = stageRef.current;
    if (!stage) return { x: 50, y: 50 };
    const rect = stage.getBoundingClientRect();
    return {
      x: roundCoord(((event.clientX - rect.left) / Math.max(rect.width, 1)) * 100),
      y: roundCoord(((event.clientY - rect.top) / Math.max(rect.height, 1)) * 100),
    };
  }

  function persist(marker: EntityRow, next: Live) {
    const point = markerPoint(marker);
    void desk.saveEntity({
      ...marker,
      attrs: mapMarkerAttrs({
        kind: point.kind,
        x: next.x,
        y: next.y,
        points: next.points,
        swatch: point.swatch,
        label: marker.attrs.label || "",
        onTimeline: point.onTimeline,
        attrs: marker.attrs,
      }),
    }, false).then(() => {
      setLive((current) => (current?.id === marker.id ? null : current));
    }).catch(desk.fail);
  }

  async function placePin(x: number, y: number, location: EntityRow | null) {
    if (!map) return;
    const name = location?.name || "New pin";
    const saved = await desk.saveEntity({
      entity_type: "map_marker",
      parent_id: map.id,
      name,
      summary: "",
      attrs: mapMarkerAttrs({ kind: "pin", x, y, swatch: "accent", label: name, onTimeline: true }),
    }, true);
    if (saved && location) await desk.linkPair("entity", saved.id, "entity", location.id, "pin_of");
  }

  async function placeLabel(x: number, y: number) {
    if (!map) return;
    const text = labelText.trim();
    if (!text) return;
    const shapes = parseSketch(map.attrs.sketch);
    shapes.push({ type: "label", x, y, text, swatch: "accent" });
    await desk.saveEntity({ ...map, attrs: { ...map.attrs, sketch: JSON.stringify(shapes.slice(0, 40)) } }, false);
    setLabelText("");
  }

  async function closeRegion(points = draft) {
    if (!map || points.length < 3) return;
    const x = roundCoord(points.reduce((sum, point) => sum + point[0], 0) / points.length);
    const y = roundCoord(points.reduce((sum, point) => sum + point[1], 0) / points.length);
    await desk.saveEntity({
      entity_type: "map_marker",
      parent_id: map.id,
      name: "New region",
      summary: "",
      attrs: mapMarkerAttrs({ kind: "region", x, y, points, swatch: "accent", onTimeline: true }),
    }, true);
    setDraft([]);
  }

  async function setBase(next: string) {
    if (!map) return;
    if (next === "image" && !map.media_id) {
      fileRef.current?.click();
      return;
    }
    await desk.saveEntity({ ...map, attrs: { ...map.attrs, base: next === "image" ? "image" : "sketch" } }, false);
  }

  async function upload(file: File) {
    if (!map) return;
    if (file.size > 5 * 1024 * 1024) {
      desk.patch({ notice: "Image must be 5MB or smaller." });
      return;
    }
    const data = await postManager(desk.boot, "hw_story_manager_media_upload", { file, size: "large" });
    await desk.saveEntity({
      ...map,
      media_id: Number(data.media_id || 0),
      attrs: {
        ...map.attrs,
        base: "image",
        w: String(data.width || map.attrs.w || ""),
        h: String(data.height || map.attrs.h || ""),
      },
    }, false);
  }

  function onStageDown(event: ReactPointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    const target = event.target as HTMLElement;
    if (target.closest("button, a, input, textarea, select") || (tool === "select" && target.closest(".pin, .pinlab, .region"))) return;
    if (tool === "select") {
      panDrag.current = { x: event.clientX, y: event.clientY, ox: frame.origin.x, oy: frame.origin.y, moved: false };
    } else {
      click.current = { x: event.clientX, y: event.clientY };
    }
    event.currentTarget.setPointerCapture(event.pointerId);
  }

  function onStageMove(event: ReactPointerEvent<HTMLDivElement>) {
    const pan = panDrag.current;
    if (pan) {
      const dx = event.clientX - pan.x;
      const dy = event.clientY - pan.y;
      if (Math.hypot(dx, dy) > 3) pan.moved = true;
      frame.setOrigin({ x: pan.ox + dx, y: pan.oy + dy });
      return;
    }
    if (tool === "region" && click.current) {
      setDraft(rectangle({ clientX: click.current.x, clientY: click.current.y }, event));
    }
  }

  function onStageUp(event: ReactPointerEvent<HTMLDivElement>) {
    const pan = panDrag.current;
    panDrag.current = null;
    if (pan) {
      if (!pan.moved && desk.entityId && markers.some((row) => row.id === desk.entityId)) desk.patch({ entityId: null });
      return;
    }
    const start = click.current;
    click.current = null;
    if (event.type === "pointercancel") { setDraft([]); return; }
    if (!start || !map) return;
    const distance = Math.hypot(event.clientX - start.x, event.clientY - start.y);
    if (tool === "region") {
      if (Math.abs(event.clientX - start.x) > 6 && Math.abs(event.clientY - start.y) > 6) {
        void closeRegion(rectangle({ clientX: start.x, clientY: start.y }, event)).catch(desk.fail);
      } else setDraft([]);
      return;
    }
    if (distance > 6) return;
    const point = pointFrom(event);
    if (tool === "pin") void placePin(point.x, point.y, null).catch(desk.fail);
    else if (tool === "polygon") setDraft((points) => (points.length >= 200 ? points : [...points, [point.x, point.y]]));
    else if (tool === "label") void placeLabel(point.x, point.y).catch(desk.fail);
  }

  function beginDrag(event: ReactPointerEvent, marker: EntityRow) {
    if (event.button !== 0 || tool !== "select") return;
    event.stopPropagation();
    event.preventDefault();
    desk.openRecord("map_marker", marker.id);
    const origin = geometry(marker);
    const startX = event.clientX;
    const startY = event.clientY;
    pinDrag.current = { id: marker.id, x: startX, y: startY, origin, latest: { ...origin } };
    setDragging(true);
    const move = (ev: PointerEvent) => {
      const stage = stageRef.current;
      if (!stage) return;
      const rect = stage.getBoundingClientRect();
      const dx = ((ev.clientX - startX) / Math.max(rect.width, 1)) * 100;
      const dy = ((ev.clientY - startY) / Math.max(rect.height, 1)) * 100;
      const next = {
        id: marker.id,
        x: roundCoord(origin.x + dx),
        y: roundCoord(origin.y + dy),
        points: shiftPoints(origin.points, dx, dy),
      };
      if (pinDrag.current) pinDrag.current.latest = next;
      setLive(next);
    };
    const up = (ev: PointerEvent) => {
      if (ev.type !== "pointercancel") move(ev);
      cleanup.current?.();
      const latest = pinDrag.current?.latest;
      pinDrag.current = null;
      setDragging(false);
      if (!latest || ev.type === "pointercancel") { setLive(null); return; }
      const moved = latest.x !== origin.x || latest.y !== origin.y || latest.points.join() !== origin.points.join();
      if (moved) persist(marker, latest);
      else setLive(null);
    };
    window.addEventListener("pointermove", move);
    window.addEventListener("pointerup", up);
    window.addEventListener("pointercancel", up);
    cleanup.current = () => {
      window.removeEventListener("pointermove", move);
      window.removeEventListener("pointerup", up);
      window.removeEventListener("pointercancel", up);
      cleanup.current = null;
    };
  }

  function onDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    const id = Number(event.dataTransfer.getData("application/x-hw-location"));
    const location = entities.find((row) => row.id === id && row.entity_type === "location");
    if (!location) return;
    const point = pointFrom(event);
    void placePin(point.x, point.y, location).catch(desk.fail);
  }

  function onKey(event: React.KeyboardEvent<HTMLDivElement>) {
    if (event.key === "Escape") {
      setDraft([]);
      return;
    }
    const marker = markers.find((row) => row.id === desk.entityId);
    if (marker && event.key.startsWith("Arrow")) {
      event.preventDefault();
      const step = event.shiftKey ? 5 : 1;
      const dx = event.key === "ArrowLeft" ? -step : event.key === "ArrowRight" ? step : 0;
      const dy = event.key === "ArrowUp" ? -step : event.key === "ArrowDown" ? step : 0;
      const origin = geometry(marker);
      const next = { id: marker.id, x: roundCoord(origin.x + dx), y: roundCoord(origin.y + dy), points: shiftPoints(origin.points, dx, dy) };
      setLive(next);
      window.clearTimeout(saveTimer.current);
      saveTimer.current = window.setTimeout(() => persist(marker, next), 400);
      return;
    }
    frame.onKeyDown(event);
  }

  const sketchLabels = map ? parseSketch(map.attrs.sketch).flatMap((shape) => (shape.type === "label" ? [shape] : [])) : [];
  const selectedPlace = markers.find((row) => row.id === desk.entityId);
  const place = selectedPlace ? locationForPin(links, entities, selectedPlace.id) : null;
  const stripEvents = storyEvents(entities);
  const hot = new Set(place && selectedPlace && markerPoint(selectedPlace).onTimeline ? eventsAtLocation(links, entities, place.id).map((row) => row.id) : []);
  const time = stripEvents.find((row) => row.id === timeId);
  function focused(marker: EntityRow) {
    if (!time) return false;
    const location = locationForPin(links, entities, marker.id);
    return !!location && eventsAtLocation(links, entities, location.id).some((event) => event.id === time.id);
  }

  return (
    <section className={`canvas map-surface${dragging ? " is-dragging" : ""}`} aria-label="Map">
      <div className="canvas-bar map-tools">
        <div className="map-tools-main">
        {maps.length > 0 ? (
          <SelectField
            label="Map"
            value={String(map?.id || maps[0].id)}
            options={maps.map((row) => ({ id: String(row.id), label: row.name || "Untitled map" }))}
            onChange={(id) => desk.patch({ entityId: Number(id) })}
          />
        ) : <strong>Map</strong>}
        <span className="author-only">Author only</span>
        <ChipSet
          label="Map base"
          value={map?.attrs.base === "image" ? "image" : "sketch"}
          options={[{ id: "image", label: "Image" }, { id: "sketch", label: "Sketch" }]}
          onChange={(next) => void setBase(next).catch(desk.fail)}
        />
        <ChipSet
          label="Tools"
          value={tool}
          options={[
            { id: "select", label: "Select" },
            { id: "pin", label: "Pin" },
            { id: "region", label: "Region" },
            { id: "polygon", label: "Polygon" },
            { id: "label", label: "Label" },
          ]}
          onChange={(next) => { setTool(next); setDraft([]); click.current = null; }}
        />
        {tool === "label" ? <input aria-label="Label text" value={labelText} placeholder="Text" onChange={(event) => setLabelText(event.target.value)} /> : null}
        {tool === "region" ? <span className="author-only">Drag a rectangle to create a region.</span> : null}
        {tool === "polygon" ? <span className="author-only">Click corners, then Finish region.</span> : null}
        {tool === "polygon" && draft.length >= 3 ? <button type="button" className="btn sm" onClick={() => void closeRegion().catch(desk.fail)}>Finish region</button> : null}
        {draft.length > 0 ? <button type="button" className="btn sm" onClick={() => setDraft([])}>Cancel</button> : null}
        </div>
        <div className="map-zoom">
          <button type="button" className="btn sm" aria-pressed={listMode} onClick={() => setListMode((on) => !on)}>{listMode ? "Canvas" : "Pins & regions"}</button>
          <button type="button" className="btn sm" onClick={frame.fit}>Fit</button>
          <button type="button" className="ico" aria-label="Zoom out" onClick={frame.zoomOut}>−</button>
          <button type="button" className="ico" aria-label="Zoom in" onClick={frame.zoomIn}>+</button>
        </div>
        <input
          ref={fileRef}
          type="file"
          accept="image/jpeg,image/png,image/webp"
          hidden
          aria-label="Map image"
          onChange={(event) => {
            const file = event.target.files?.[0];
            event.target.value = "";
            if (file) void upload(file).catch(desk.fail);
          }}
        />
      </div>
      {listMode ? (
        <ul className="map-pin-list" aria-label="Pins and regions">
          {markers.length === 0 ? <li className="empty-note">No pins on this map yet.</li> : null}
          {markers.map((marker) => {
            const placeName = locationForPin(links, entities, marker.id)?.name;
            return (
              <li key={marker.id}>
                <button type="button" aria-current={marker.id === desk.entityId ? "true" : undefined} onClick={() => desk.openRecord("map_marker", marker.id)}>
                  {placeName || marker.name || "Pin"}
                  <span>{marker.attrs.kind === "region" ? "Region" : "Pin"}{marker.summary ? ` · ${marker.summary}` : ""}</span>
                </button>
              </li>
            );
          })}
        </ul>
      ) : (
        <div
          className={`canvas-view${map?.attrs.base !== "image" ? " is-grid" : ""}`}
          style={map?.attrs.base !== "image" ? { backgroundSize: `${frame.scale * 10}% ${frame.scale * 10}%`, backgroundPosition: `${frame.origin.x}px ${frame.origin.y}px` } : undefined}
          tabIndex={0}
          aria-label="Map surface"
          onPointerDown={onStageDown}
          onPointerMove={onStageMove}
          onPointerUp={onStageUp}
          onPointerCancel={onStageUp}
          onKeyDown={onKey}
          onDragOver={(event) => { if (map) event.preventDefault(); }}
          onDrop={onDrop}
        >
          <div className="canvas-world" style={{ transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})` }}>
            <div className="map-stage" ref={stageRef}>
              {!map ? (
                <div className="empty-note map-empty">
                  <p>This story has no map yet. Add one, then place pins and regions on it.</p>
                  <button
                    type="button"
                    className="btn"
                    onClick={() => {
                      void desk.saveEntity({ entity_type: "map", name: "Map", summary: "", attrs: { base: "sketch" } }, true)
                        .then((saved) => { if (saved) desk.goMode("map", { entityId: saved.id }); })
                        .catch(desk.fail);
                    }}
                  >
                    Add map
                  </button>
                </div>
              ) : null}
              {map && map.attrs.base === "image" && map.media_url ? <img className="base" alt="" src={map.media_url} /> : null}
              {map && map.attrs.base === "image" && !map.media_url ? (
                <p className="empty-note map-empty">No base image yet. JPG, PNG, or WebP, up to 5 MB. <button type="button" className="btn sm" onClick={() => fileRef.current?.click()}>Upload image</button></p>
              ) : null}
              {map && map.attrs.base !== "image" ? (
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Sketch base">
                  <rect className="sea" x="0" y="0" width="100" height="100" />
                  <g className="grid">
                    {Array.from({ length: 9 }, (_, index) => (
                      <line key={`h${index}`} x1="0" y1={(index + 1) * 10} x2="100" y2={(index + 1) * 10} />
                    ))}
                    {Array.from({ length: 9 }, (_, index) => (
                      <line key={`v${index}`} x1={(index + 1) * 10} y1="0" x2={(index + 1) * 10} y2="100" />
                    ))}
                  </g>
                </svg>
              ) : null}
              <svg className="marks" viewBox="0 0 100 100" preserveAspectRatio="none">
                {markers.filter((marker) => marker.attrs.kind === "region").map((marker) => {
                  const shape = geometry(marker);
                  if (shape.points.length < 3) return null;
                  const d = `M ${shape.points.map((point) => point.join(" ")).join(" L ")} Z`;
                  return (
                    <path
                      key={marker.id}
                      className={`region sw-${markerPoint(marker).swatch}${marker.id === desk.entityId ? " on" : ""}${live?.id === marker.id ? " is-live" : ""}${time ? focused(marker) ? " is-time-focus" : " is-time-muted" : ""}`}
                      d={d}
                      onPointerDown={(event) => beginDrag(event, marker)}
                    />
                  );
                })}
                {draft.length >= 3 ? (
                  <path className="region draft sw-accent" d={`M ${draft.map((point) => point.join(" ")).join(" L ")} Z`} />
                ) : draft.length > 0 ? (
                  <polyline className="region draft open sw-accent" points={draft.map((point) => point.join(",")).join(" ")} />
                ) : null}
              </svg>
              {sketchLabels.map((shape, index) => (
                <span key={`label-${index}`} className={`pinlab sw-${shape.swatch}${shape.x > 72 ? " flip" : ""}`} style={{ left: `${shape.x}%`, top: `${shape.y}%` }}>{shape.text}</span>
              ))}
              {markers.map((marker) => {
                const shape = geometry(marker);
                const name = locationForPin(links, entities, marker.id)?.name || marker.attrs.label || marker.name || "Pin";
                const swatch = markerPoint(marker).swatch;
                if (marker.attrs.kind === "region") {
                  return <button type="button" key={`lab-${marker.id}`} className="pinlab region-lab" style={{ left: `${shape.x}%`, top: `${shape.y}%` }} onClick={() => desk.openRecord("map_marker", marker.id)}>{name}</button>;
                }
                return (
                  <span key={marker.id}>
                    <button
                      type="button"
                      className={`pin sw-${swatch}${marker.id === desk.entityId ? " on" : ""}${time ? focused(marker) ? " is-time-focus" : " is-time-muted" : ""}`}
                      style={{ left: `${shape.x}%`, top: `${shape.y}%` }}
                      aria-label={name}
                      onPointerDown={(event) => beginDrag(event, marker)}
                    />
                    <span className={`pinlab${shape.x > 72 ? " flip" : ""}`} style={{ left: `${shape.x}%`, top: `${shape.y}%` }}>{name}</span>
                  </span>
                );
              })}
            </div>
          </div>
        </div>
      )}
      {stripEvents.length > 0 ? (
        <div className="tl-strip" aria-label="Timeline">
          <p className="map-time-help" aria-live="polite">
            {time ? `Time focus: ${time.name}. Linked places are highlighted; other pins remain visible.` : "Time focus: choose an event to highlight its linked places on this map."}
            {time ? <button type="button" className="btn sm" onClick={() => setTimeId(null)}>Show all</button> : null}
          </p>
          <div className="map-time-events" aria-label="Map events">
            {stripEvents.map((row) => (
              <button type="button" className="btn sm" key={row.id} aria-pressed={time?.id === row.id} onClick={() => setTimeId(row.id)}>
                {row.name}<span aria-hidden="true"> · {whenLabel(row)}</span>
              </button>
            ))}
          </div>
          <div className="tl-axis">
            <i className="tl-base" />
            {stripEvents.map((row) => {
              const start = Number.parseFloat(row.attrs.axis_start || "0");
              const end = Number.parseFloat(row.attrs.axis_end || row.attrs.axis_start || "0");
              const span = row.attrs.kind === "span" && end > start;
              return (
                <button
                  key={row.id}
                  type="button"
                  aria-label={`Focus time: ${row.name}`}
                  title={`${row.name} · ${whenLabel(row)}`}
                  className={`ev ${span ? "span" : "pt"} sw-${hot.has(row.id) ? "accent" : "info"}${hot.has(row.id) ? " hot" : ""}`}
                  style={span ? { left: `${start}%`, width: `${Math.max(1, end - start)}%` } : { left: `${start}%` }}
                  aria-pressed={time?.id === row.id}
                  onClick={() => setTimeId(row.id)}
                >
                  {row.name}
                </button>
              );
            })}
          </div>
          <p className="tl-nums"><span>0</span><span>100</span></p>
        </div>
      ) : null}
    </section>
  );
}
