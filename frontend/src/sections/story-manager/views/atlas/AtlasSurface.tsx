import { lazy, Suspense, useEffect, useEffectEvent, useMemo, useRef, useState, type Dispatch, type SetStateAction } from "react";
import { useCanvasFrame } from "../../../../shared/h3/useCanvasFrame";
import { postManager } from "../../api";
import { useDesk } from "../../deskContext";
import type { EntityRow } from "../../types";
import { locationForPin, mapBreadcrumb } from "../mapLinks";
import { markerPoint, MARKER_NAMES, parseSketch, ROUTE_LINE_STYLES, type MapPoint, type RouteLineStyle } from "../mapMarkers";
import { AtlasCanvas } from "./AtlasCanvas";
import { AtlasStudio } from "./AtlasStudio";
import {
  newSeed, PRESETS, presetOf, readFeatures, readLayers, styleOf, stylesForPreset,
  WORLD_THEMES, worldClimateOf, worldSeaLevelOf, worldThemeOf,
  type AtlasBase,
} from "./presets";
import { roundAxis, timelineEvents } from "../storyMapMarkers";
import { characterTrail, onionSkin, resolveMarkerAtTime, type TemporalDraft } from "./temporal";
import { TemporalBar } from "./TemporalBar";

import { ToolIcon, ModeToggle } from "./atlasSurfaceShared";
import { TOOLS, type Geometry, type Tool } from "./atlasSurfaceTypes";
import { AtlasMarks } from "./AtlasMarks";
import { useAtlasGestures } from "./useAtlasGestures";
import {
  applySculptOps, BUILDER_BRUSHES_BY_PRESET, parseSculptOps, sampleBiomeAt, SCULPT_BIOMES, serializeSculptOps,
  snapVertexToGeography, type SculptBrush, type SculptOp,
} from "./worldSculpt";
import { AUTHOR_STAMP_KINDS, type StampKind } from "./worldStamps";
import { simulateWorld } from "./worldSim";
import type { WorldStyle } from "./presets";
import { exportAtlasPrintPng } from "./atlasExport";
import type { AtlasViewMode } from "./atlas3dMath";

const Atlas3DCanvas = lazy(() => import("./Atlas3DCanvas"));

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
  const [viewMode, setViewMode] = useState<AtlasViewMode>("2d");
  const [routeStyle, setRouteStyle] = useState<RouteLineStyle>("solid");
  const [routeCurved, setRouteCurved] = useState(true);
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
  const [sculptMode, setSculptMode] = useState(false);
  const [sculptBrush, setSculptBrush] = useState<SculptBrush>("raise");
  const [sculptRadius, setSculptRadius] = useState(0.055);
  const [sculptBiome, setSculptBiome] = useState(4);
  const [sculptRaiseBiome, setSculptRaiseBiome] = useState(-1); // -1 = auto-match nearby land
  const [sculptStamp, setSculptStamp] = useState<StampKind>("peak");
  const [snapBorders, setSnapBorders] = useState(true);
  const [sculptPicking, setSculptPicking] = useState(false);
  const [isSculpting, setIsSculpting] = useState(false);
  const savedSculptOps = useMemo(() => parseSculptOps(map.attrs.sculpt_ops), [map.attrs.sculpt_ops]);
  const [sculptOps, setSculptOps] = useState<SculptOp[]>(savedSculptOps);
  const [sculptRedo, setSculptRedo] = useState<SculptOp[][]>([]);
  const sculptingRef = useRef(false);
  const sculptOpsRef = useRef<SculptOp[]>(savedSculptOps);
  const lastSculptPt = useRef<{ x: number; y: number } | null>(null);
  const sculptRafRef = useRef<number>(0);
  sculptOpsRef.current = sculptOps;
  useEffect(() => {
    setSculptOps(savedSculptOps);
    setSculptRedo([]);
  }, [map.id, savedSculptOps]);
  const file = useRef<HTMLInputElement>(null);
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
  const mapWidthKm = Math.max(1, Number(map.attrs.scale_km || map.attrs.width_km || 1000) || 1000);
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

  function mapNormCoords(event: React.PointerEvent): { x: number; y: number } | null {
    const el = stage.current;
    if (!el) return null;
    const rect = el.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;
    const x = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    const y = Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
    return { x, y };
  }

  function pickTerrainAt(x: number, y: number) {
    const baseSim = simulateWorld(seed, (mapStyle || "continents") as WorldStyle, 280, 175, 960, 600, worldClimate, worldSeaLevel);
    const liveSim = sculptOpsRef.current.length ? applySculptOps(baseSim, sculptOpsRef.current) : baseSim;
    const sampled = sampleBiomeAt(liveSim, x, y);
    if (sculptBrush === "raise") setSculptRaiseBiome(sampled);
    else setSculptBiome(sampled);
    setSculptPicking(false);
  }

  const canEditMap = preset in BUILDER_BRUSHES_BY_PRESET;
  const activeBrushes = BUILDER_BRUSHES_BY_PRESET[preset] ?? BUILDER_BRUSHES_BY_PRESET.world;
  const effectiveBrush: SculptBrush = activeBrushes.some(([id]) => id === sculptBrush) ? sculptBrush : activeBrushes[0][0];

  function applyBrushAt(x: number, y: number) {
    const op: SculptOp = {
      k: effectiveBrush,
      x,
      y,
      r: sculptRadius,
      s: effectiveBrush === "smooth" ? 0.85 : 0.65,
      ...(effectiveBrush === "biome" ? { b: sculptBiome } : {}),
      ...(effectiveBrush === "raise" && sculptRaiseBiome >= 0 ? { b: sculptRaiseBiome } : {}),
      ...(effectiveBrush === "stamp" ? { st: sculptStamp } : {}),
    };
    const next = [...sculptOpsRef.current, op];
    sculptOpsRef.current = next;
    lastSculptPt.current = { x, y };
    if (!sculptRafRef.current) {
      sculptRafRef.current = requestAnimationFrame(() => {
        sculptRafRef.current = 0;
        setSculptOps(sculptOpsRef.current);
        setSculptRedo([]);
      });
    }
  }

  function startBlankMap() {
    const blankOp: SculptOp = { k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 };
    setSculptOps([blankOp]);
    setSculptRedo([]);
    sculptOpsRef.current = [blankOp];
    editMap({ sculpt_ops: serializeSculptOps([blankOp]) });
  }

  function onViewportPointerDown(event: React.PointerEvent<HTMLDivElement>) {
    if (sculptMode && canEditMap && event.button === 0) {
      const pt = mapNormCoords(event);
      if (pt) {
        event.preventDefault();
        if (preset === "world" && (sculptPicking || event.altKey)) {
          pickTerrainAt(pt.x, pt.y);
          return;
        }
        event.currentTarget.setPointerCapture(event.pointerId);
        sculptingRef.current = true;
        setIsSculpting(true);
        applyBrushAt(pt.x, pt.y);
      }
      return;
    }
    start(event);
  }

  function onViewportPointerMove(event: React.PointerEvent<HTMLDivElement>) {
    if (sculptingRef.current && sculptMode && canEditMap) {
      const pt = mapNormCoords(event);
      const isDiscreteProp =
        effectiveBrush === "stamp" ||
        effectiveBrush.startsWith("city_") ||
        effectiveBrush.startsWith("fp_") ||
        effectiveBrush.startsWith("orb_") ||
        effectiveBrush === "cave_crystal";
      const step = isDiscreteProp
        ? Math.max(0.045, sculptRadius * 1.2)
        : effectiveBrush === "water" && sculptRadius <= 0.024
          ? Math.max(0.004, sculptRadius * 0.45)
          : 0.022;
      if (pt && (!lastSculptPt.current || Math.hypot(pt.x - lastSculptPt.current.x, pt.y - lastSculptPt.current.y) >= step)) {
        applyBrushAt(pt.x, pt.y);
      }
      return;
    }
    move(event);
  }

  function onViewportPointerUp(event: React.PointerEvent<HTMLDivElement>) {
    if (sculptingRef.current) {
      sculptingRef.current = false;
      lastSculptPt.current = null;
      if (sculptRafRef.current) {
        cancelAnimationFrame(sculptRafRef.current);
        sculptRafRef.current = 0;
      }
      setIsSculpting(false);
      setSculptOps(sculptOpsRef.current);
      editMap({ sculpt_ops: serializeSculptOps(sculptOpsRef.current) });
      return;
    }
    end(event);
  }

  function undoSculpt() {
    if (!sculptOps.length) return;
    const prev = sculptOps.slice(0, -1);
    sculptOpsRef.current = prev;
    setSculptRedo((r) => [...r, sculptOps]);
    setSculptOps(prev);
    editMap({ sculpt_ops: serializeSculptOps(prev) });
  }

  function redoSculpt() {
    if (!sculptRedo.length) return;
    const next = sculptRedo[sculptRedo.length - 1];
    sculptOpsRef.current = next;
    setSculptRedo((r) => r.slice(0, -1));
    setSculptOps(next);
    editMap({ sculpt_ops: serializeSculptOps(next) });
  }

  function resetSculpt() {
    if (!sculptOps.length) return;
    sculptOpsRef.current = [];
    setSculptRedo((r) => [...r, sculptOps]);
    setSculptOps([]);
    editMap({ sculpt_ops: "" });
  }

  function choosePreset(next: AtlasBase) {
    if (next === "image" && !image) { file.current?.click(); return; }
    const defaultNames = new Set([
      "", "New Map", "City & Transit", "Cavern & Dungeon", "Star Sector", "Metro & Transit",
      ...PRESETS.map((p) => p.name),
    ]);
    const nextLabel = PRESETS.find((p) => p.id === next)?.name;
    const nextName = nextLabel && defaultNames.has((map.name || "").trim()) ? nextLabel : map.name;
    const nextStyle = stylesForPreset(next)[0]?.[0] ?? "";
    void persist(async () => {
      const saved = await desk.saveEntity(
        {
          ...map,
          name: nextName,
          attrs: {
            ...map.attrs,
            preset: next,
            seed,
            base: next === "image" ? "image" : "sketch",
            map_style: nextStyle,
            sculpt_ops: "",
          },
        },
        false,
      );
      if (!saved) throw new Error("Map could not be saved.");
    });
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

  const { finish, start, startVertex, removeVertex, move, end, drop, onKey } = useAtlasGestures({
    map, stage, viewport, frame, markers, entities, tool, setTool, routeStyle, routeCurved, temporal, playhead, setPlaying, onDraft,
    persist, saveMap, saving, lastVertex, resetDraft, vertices, setVertices, setHover, setTrace, setLive, setDrawing,
    label, setLabel, sketches, pathTool, minimum,
    snapPoint: preset === "world" && snapBorders ? (pt) => {
      const baseSim = simulateWorld(seed, (mapStyle || "continents") as WorldStyle, 280, 175, 960, 600, worldClimate, worldSeaLevel);
      const liveSim = sculptOpsRef.current.length ? applySculptOps(baseSim, sculptOpsRef.current) : baseSim;
      return snapVertexToGeography(liveSim, pt[0], pt[1]);
    } : undefined,
  });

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
          <select aria-label={preset === "world" ? "Landmass style" : preset === "floorplan" ? "Building type" : "City layout"} value={mapStyle} disabled={busy} onChange={(event) => {
            setSculptOps([]);
            setSculptRedo([]);
            editMap({ map_style: event.target.value, sculpt_ops: "" });
          }}>
            {styleOptions.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select>
        ) : null}
        {preset === "floorplan" ? (
          <div className="seg" role="group" aria-label="Floor level">
            {([[-1, "Cellar"], [0, "Ground"], [1, "Upper"]] as const).map(([lvl, label]) => {
              const active = Number(map.attrs.floor || 0) === lvl;
              return (
                <button
                  key={lvl}
                  type="button"
                  className={active ? "on" : undefined}
                  aria-pressed={active}
                  disabled={busy}
                  onClick={() => editMap({ floor: String(lvl) })}
                >
                  {label}
                </button>
              );
            })}
          </div>
        ) : null}
        {preset === "world" ? (
          <select aria-label="Cartography" value={worldTheme} disabled={busy} onChange={(event) => editMap({ map_theme: event.target.value })}>
            {WORLD_THEMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select>
        ) : null}
        <div className="seg atlas-view-switch" role="group" aria-label="Map perspective">
          {([["2d", "2D"], ["3d", "3D"], ["street", "Street"]] as const).map(([mode, modeLabel]) => (
            <button
              key={mode}
              type="button"
              className={viewMode === mode ? "on" : undefined}
              aria-pressed={viewMode === mode}
              onClick={() => {
                setViewMode(mode);
                if (mode !== "2d") {
                  setSculptMode(false);
                  setList(false);
                }
              }}
            >
              {modeLabel}
            </button>
          ))}
        </div>
        {preset !== "image" && preset !== "sketch" ? <button type="button" className="btn sm" disabled={busy} onClick={() => {
          setSculptOps([]);
          setSculptRedo([]);
          editMap({ seed: newSeed(), sculpt_ops: "" });
        }}>New seed</button> : null}
        <button type="button" className="btn sm" aria-pressed={list} onClick={() => setList(!list)}>{list ? "Canvas" : "Markers"}</button>
        <div className="seg atlas-modes" role="group" aria-label="Atlas modes">
          {canEditMap ? (
            <ModeToggle label={preset === "world" ? "Sculpt" : "Edit"} pressed={sculptMode} disabled={busy} onClick={() => {
              if (!sculptMode && viewMode !== "2d") setViewMode("2d");
              setSculptMode(!sculptMode);
            }} />
          ) : null}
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
        </ul> : viewMode !== "2d" ? <div className="atlas-board atlas-board--3d">
          <Suspense fallback={<div className="atlas-3d-loading">Loading 3D view…</div>}>
            <Atlas3DCanvas
              viewMode={viewMode}
              preset={preset}
              seed={seed}
              style={mapStyle}
              theme={worldTheme}
              climate={worldClimate}
              seaLevel={worldSeaLevel}
              floor={Number(map.attrs.floor || 0)}
              layers={map.attrs.layers}
              features={map.attrs.features}
              sculptOps={sculptOps}
              imageUrl={image}
              pins={markers
                .filter((m) => m.shown && m.point.kind === "pin")
                .map((m) => ({
                  id: m.row.id,
                  name: m.name,
                  x: m.point.x,
                  y: m.point.y,
                  selected: desk.entityId === m.row.id,
                }))}
              onSelectPin={(id) => {
                if (temporal) setPlaying(false);
                desk.openRecord("map_marker", id);
              }}
            />
          </Suspense>
        </div> : <div className="atlas-board">
          <div ref={viewport} className={`canvas-view atlas-viewport${tool !== "select" || sculptMode ? " is-marking" : ""}${drawing ? " is-dragging" : ""}`}
            tabIndex={0} aria-label="Map surface" onKeyDown={onKey} onPointerDown={onViewportPointerDown}
            onPointerMove={onViewportPointerMove} onPointerUp={onViewportPointerUp} onPointerCancel={onViewportPointerUp} onLostPointerCapture={onViewportPointerUp}
            onPointerLeave={() => setHover(null)}
            onDragOver={(event) => { if (event.dataTransfer.types.includes("application/x-hw-location")) event.preventDefault(); }} onDrop={drop}>
            <div className="canvas-world" style={{ transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})` }}>
              <div className="map-stage" ref={stage}>
                {preset === "image" && image && visible("terrain") ? <img className="base" alt="" src={image} style={{ opacity: layers.terrain.opacity }} draggable={false} /> : null}
                {preset !== "image" ? <AtlasCanvas preset={preset} seed={seed} style={mapStyle} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} floor={Number(map.attrs.floor || 0)} layers={map.attrs.layers} features={map.attrs.features} sculptOps={sculptOps} interactive={isSculpting} /> : null}
                <AtlasMarks preset={preset} layers={layers} visible={visible} ghosts={ghosts} markers={markers} live={live} tool={tool} temporal={temporal}
                  pathTool={pathTool} preview={preview} vertices={vertices} sketches={sketches} trail={trail} trailNumbers={trailNumbers}
                  mapWidthKm={mapWidthKm} start={start} startVertex={startVertex} removeVertex={removeVertex} />
              </div>
            </div>
          </div>
          <div className="atlas-dock" role="group" aria-label="Atlas tools">
            {TOOLS.map(([id, name]) => <button type="button" key={id} className="btn sm atlas-tool" title={name} aria-label={name} aria-pressed={tool === id} onClick={() => { setTool(id); resetDraft(); }}>
              <ToolIcon id={id} />
            </button>)}
          </div>
          {tool === "label" || tool === "route" || (tool === "region" && preset === "world") || (pathTool && vertices.length > 0) || (preset === "image" && !image) ? <div className="atlas-tool-actions">
            {tool === "label" ? <input aria-label="Label text" placeholder="Label text" maxLength={80} value={label} onChange={(event) => setLabel(event.target.value)} /> : null}
            {tool === "region" && preset === "world" ? (
              <button type="button" className={`btn sm${snapBorders ? " pri" : ""}`} aria-pressed={snapBorders} onClick={() => setSnapBorders(!snapBorders)}>
                {snapBorders ? "Coast Snap: On" : "Coast Snap: Off"}
              </button>
            ) : null}
            {tool === "route" ? (
              <>
                <div className="seg" role="group" aria-label="Route path shape">
                  <button type="button" className={routeCurved ? "on" : undefined} aria-pressed={routeCurved} onClick={() => setRouteCurved(true)}>Curved</button>
                  <button type="button" className={!routeCurved ? "on" : undefined} aria-pressed={!routeCurved} onClick={() => setRouteCurved(false)}>Straight</button>
                </div>
                <div className="seg" role="group" aria-label="Route line style">
                  {ROUTE_LINE_STYLES.map(({ id, label: styleLabel }) => (
                    <button key={id} type="button" className={routeStyle === id ? "on" : undefined} aria-pressed={routeStyle === id} onClick={() => setRouteStyle(id)}>{styleLabel}</button>
                  ))}
                </div>
              </>
            ) : null}
            {pathTool && vertices.length ? <>
              <button type="button" className="btn sm" disabled={vertices.length < minimum || busy} onClick={finish}>Finish</button>
              <button type="button" className="btn sm" onClick={resetDraft}>Cancel</button>
            </> : null}
            {preset === "image" && !image ? <button type="button" className="btn sm" onClick={() => file.current?.click()}>Upload image</button> : null}
          </div> : null}
          {canEditMap && sculptMode ? (
            <div className="atlas-sculpt-bar" role="toolbar" aria-label="Map editing brushes">
              <div className="seg" role="group" aria-label="Edit brush">
                {activeBrushes.map(([id, name]) => (
                  <button
                    type="button"
                    key={id}
                    className={effectiveBrush === id ? "on" : undefined}
                    aria-pressed={effectiveBrush === id}
                    onClick={() => {
                      setSculptBrush(id);
                      if (id === "water" && sculptRadius > 0.022) setSculptRadius(0.012);
                    }}
                  >
                    {name}
                  </button>
                ))}
              </div>
              {preset === "world" && effectiveBrush === "raise" ? (
                <>
                  <select aria-label="Raise terrain biome" value={sculptRaiseBiome} onChange={(e) => setSculptRaiseBiome(Number(e.target.value))}>
                    <option value={-1}>Match Nearby</option>
                    {SCULPT_BIOMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                  </select>
                  <button
                    type="button"
                    className={`btn sm${sculptPicking ? " pri" : ""}`}
                    aria-pressed={sculptPicking}
                    onClick={() => setSculptPicking(!sculptPicking)}
                  >
                    {sculptPicking ? "Click map..." : "Pick Terrain"}
                  </button>
                </>
              ) : null}
              {sculptBrush === "biome" ? (
                <>
                  <select aria-label="Paint biome" value={sculptBiome} onChange={(e) => setSculptBiome(Number(e.target.value))}>
                    {SCULPT_BIOMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                  </select>
                  <button
                    type="button"
                    className={`btn sm${sculptPicking ? " pri" : ""}`}
                    aria-pressed={sculptPicking}
                    onClick={() => setSculptPicking(!sculptPicking)}
                  >
                    {sculptPicking ? "Click map..." : "Pick Terrain"}
                  </button>
                </>
              ) : null}
              {sculptBrush === "stamp" ? (
                <select aria-label="Stamp icon" value={sculptStamp} onChange={(e) => setSculptStamp(e.target.value as StampKind)}>
                  {AUTHOR_STAMP_KINDS.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                </select>
              ) : null}
              <label className="atlas-sculpt-size">
                <span>Size</span>
                <input
                  type="range"
                  aria-label="Brush size"
                  min={6}
                  max={110}
                  value={Math.round(sculptRadius * 1000)}
                  onChange={(e) => setSculptRadius(Number(e.target.value) / 1000)}
                />
              </label>
              <button type="button" className="btn sm" disabled={!sculptOps.length} onClick={undoSculpt}>Undo</button>
              <button type="button" className="btn sm" disabled={!sculptRedo.length} onClick={redoSculpt}>Redo</button>
              <button type="button" className="btn sm" onClick={startBlankMap}>Start Blank</button>
              <button type="button" className="btn sm" disabled={!sculptOps.length} onClick={resetSculpt}>Reset to Seed</button>
            </div>
          ) : null}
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
        {studio ? <AtlasStudio preset={preset} seed={seed} style={mapStyle} climate={worldClimate} seaLevel={worldSeaLevel} layers={layers} features={features} busy={busy}
          readerVisible={map.attrs.reader_visible === "1"}
          mapWidthKm={Math.max(10, Number.parseInt(map.attrs.width_km || "1000", 10) || 1000)}
          pins={markers.filter((m) => m.point.kind === "pin").map((m) => ({ id: m.row.id, name: m.name, x: m.point.x, y: m.point.y }))}
          sculptOps={sculptOps}
          onLayer={(id, patch) => editMap({ layers: JSON.stringify({ ...layers, [id]: { ...layers[id], ...patch } }) })}
          onFeature={(id, enabled) => editMap({ features: JSON.stringify({ ...features, [id]: enabled }) })}
          onPreset={choosePreset}
          onClimate={(next) => editMap({ climate: next })}
          onSeaLevel={(next) => editMap({ sea_level: next })}
          onSeed={(next) => editMap({ seed: next })} onUpload={() => file.current?.click()}
          onReaderVisible={(visible) => editMap({ reader_visible: visible ? "1" : "0" })}
          onExportPrint={(opts) => {
            const canvas = stage.current?.querySelector("canvas.atlas-raster") as HTMLCanvasElement | null;
            if (!canvas) return;
            exportAtlasPrintPng({
              sourceCanvas: canvas,
              title: map.name || "HearthWrite Atlas",
              mapWidthKm: Math.max(10, Number.parseInt(map.attrs.width_km || "1000", 10) || 1000),
              ...opts,
            });
          }} /> : null}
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
