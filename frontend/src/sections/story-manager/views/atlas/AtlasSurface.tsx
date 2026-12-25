import { lazy, Suspense, useEffect, useEffectEvent, useMemo, useRef, useState, type Dispatch, type SetStateAction } from "react";
import { createPortal } from "react-dom";
import { useCanvasFrame } from "../../../../shared/h3/useCanvasFrame";
import { postManager } from "../../api";
import { useDesk } from "../../deskContext";
import type { EntityRow } from "../../types";
import { locationForPin, mapBreadcrumb } from "../mapLinks";
import { mapMarkerAttrs, markerPoint, MARKER_NAMES, parseSketch, ROUTE_LINE_STYLES, type MapPoint, type RouteLineStyle } from "../mapMarkers";
import { AtlasCanvas } from "./AtlasCanvas";
import { AtlasStudio } from "./AtlasStudio";
import { AtlasPackModal } from "./AtlasPackModal";
import {
  isPresetUnlocked,
  isPrintExportUnlocked,
  isSettingUnlocked,
  normalizeAtlasEntitlements,
  packIdForPreset,
  packIdForSetting,
  type AtlasEntitlements,
} from "./atlasPacks";
import { lightingMoodOf, worldSettingOf } from "./mapModel";
import {
  newSeed, PRESETS, presetOf, readFeatures, readLayers, styleOf, stylesForPreset,
  worldClimateOf, worldSeaLevelOf, worldThemeOf,
  type AtlasBase, type Preset,
} from "./presets";
import { roundAxis, timelineEvents } from "../storyMapMarkers";
import { characterTrail, onionSkin, resolveMarkerAtTime, type TemporalDraft } from "./temporal";
import { TemporalBar } from "./TemporalBar";

import { ModeToggle } from "./atlasSurfaceShared";
import { type Geometry, type Tool } from "./atlasSurfaceTypes";
import { AtlasMarks } from "./AtlasMarks";
import { useAtlasGestures } from "./useAtlasGestures";
import {
  applySculptOps, BUILDER_TOOLS_BY_PRESET, getBuilderToolDef, hitTestSculptOp, nextOpId,
  parseSculptOps, resamplePath, sampleBiomeAt, serializeSculptOps,
  snapVertexToGeography, undoLastSculptGroup,
  type BuilderToolDef, type SculptBrush, type SculptOp,
} from "./worldSculpt";
import { isProceduralOpId } from "./atlasPresetExtract";
import { type StampKind } from "./worldStamps";
import { AtlasAssetBrowser, AtlasInspectorPanel, AtlasToolRail, type EditMode } from "./AtlasWorkstationPanels";
import { getAllTier3VariantsForBrush } from "./tier3BrushMap";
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
  const [activeToolKind, setActiveToolKind] = useState<"builder" | "atlas">("builder");
  const [editMode, setEditMode] = useState<EditMode>("place");
  const [panelsOpen, setPanelsOpen] = useState(true);
  const [sculptBrush, setSculptBrush] = useState<SculptBrush>("raise");
  const [sculptRadius, setSculptRadius] = useState(0.055);
  const [sculptRotation, setSculptRotation] = useState(0);
  const [snapGrid, setSnapGrid] = useState(false);
  const [sculptBiome, setSculptBiome] = useState(4);
  const [sculptRaiseBiome, setSculptRaiseBiome] = useState(-1); // -1 = auto-match nearby land
  const [sculptStamp, setSculptStamp] = useState<StampKind>("peak");
  const [autoCycleVariants, setAutoCycleVariants] = useState(true);
  const [selectedVariantIdx, setSelectedVariantIdx] = useState(0);
  const [snapBorders, setSnapBorders] = useState(false);
  const [sculptPicking, setSculptPicking] = useState(false);
  const [isSculpting, setIsSculpting] = useState(false);
  const [selectedOpId, setSelectedOpId] = useState<string | null>(null);
  const [hoveredOpId, setHoveredOpId] = useState<string | null>(null);
  const [previewOp, setPreviewOp] = useState<SculptOp | null>(null);
  const [spacePanning, setSpacePanning] = useState(false);
  const [entitlements, setEntitlements] = useState<AtlasEntitlements>(() =>
    normalizeAtlasEntitlements(desk.boot.atlasEntitlements),
  );
  const [unlockModal, setUnlockModal] = useState<{ packId: string; onAfter?: () => void } | null>(null);
  const [warn3dOpen, setWarn3dOpen] = useState(false);
  const [submapMenu, setSubmapMenu] = useState<{ left: number; top: number; xPct: number; yPct: number } | null>(null);
  const rightClickRef = useRef<{ x: number; y: number; moved: boolean } | null>(null);
  const savedSculptOps = useMemo(() => parseSculptOps(map.attrs.sculpt_ops), [map.attrs.sculpt_ops]);
  const [sculptOps, setSculptOps] = useState<SculptOp[]>(savedSculptOps);
  const [sculptRedo, setSculptRedo] = useState<SculptOp[][]>([]);
  const sculptingRef = useRef(false);
  const sculptOpsRef = useRef<SculptOp[]>(savedSculptOps);
  const lastSculptPt = useRef<{ x: number; y: number } | null>(null);
  const lastCursorNormRef = useRef<{ x: number; y: number }>({ x: 0.5, y: 0.5 });
  const clipboardOpRef = useRef<SculptOp | null>(null);
  const panDragRef = useRef<{ x: number; y: number } | null>(null);
  const spaceHeldRef = useRef(false);
  const prevDeskPanesRef = useRef<{ railCollapsed: boolean; inspectorCollapsed: boolean } | null>(null);
  const activeStrokeGidRef = useRef<string | null>(null);
  const activePathRef = useRef<Array<[number, number]>>([]);
  const roomAnchorRef = useRef<{ x: number; y: number } | null>(null);
  const dragObjRef = useRef<{ id: string; startX: number; startY: number; origX: number; origY: number; origPts?: Array<[number, number]> } | null>(null);
  const sculptRafRef = useRef<number>(0);
  const pointerRafRef = useRef<number>(0);
  const pendingPreviewRef = useRef<SculptOp | null | undefined>(undefined);
  const pendingHoverRef = useRef<string | null | undefined>(undefined);
  const pendingDragOpsRef = useRef<SculptOp[] | null>(null);
  const schedulePointerFlush = () => {
    if (pointerRafRef.current) return;
    pointerRafRef.current = requestAnimationFrame(() => {
      pointerRafRef.current = 0;
      if (pendingPreviewRef.current !== undefined) {
        const nextPreview = pendingPreviewRef.current;
        pendingPreviewRef.current = undefined;
        setPreviewOp(nextPreview);
      }
      if (pendingHoverRef.current !== undefined) {
        const nextHover = pendingHoverRef.current;
        pendingHoverRef.current = undefined;
        setHoveredOpId((prev) => (prev === nextHover ? prev : nextHover));
      }
      if (pendingDragOpsRef.current !== null) {
        const nextOps = pendingDragOpsRef.current;
        pendingDragOpsRef.current = null;
        setSculptOps(nextOps);
      }
    });
  };
  useEffect(() => () => {
    if (pointerRafRef.current) cancelAnimationFrame(pointerRafRef.current);
  }, []);
  sculptOpsRef.current = sculptOps;
  const [sculptSource, setSculptSource] = useState({ id: map.id, ops: savedSculptOps });
  if (sculptSource.id !== map.id || sculptSource.ops !== savedSculptOps) {
    setSculptSource({ id: map.id, ops: savedSculptOps });
    setSculptOps(savedSculptOps);
    setSculptRedo([]);
    setSelectedOpId(null);
    setHoveredOpId(null);
  }

  // Replace Story Manager's outer left/right sidebars while in Map Edit mode so the canvas stays wide!
  useEffect(() => {
    if (sculptMode && viewMode === "2d") {
      if (!prevDeskPanesRef.current) {
        prevDeskPanesRef.current = {
          railCollapsed: desk.railCollapsed,
          inspectorCollapsed: desk.inspectorCollapsed,
        };
      }
      if (!desk.railCollapsed || !desk.inspectorCollapsed) {
        desk.patch({ railCollapsed: true, inspectorCollapsed: true });
      }
    } else if (prevDeskPanesRef.current) {
      const prev = prevDeskPanesRef.current;
      prevDeskPanesRef.current = null;
      desk.patch(prev);
    }
  }, [sculptMode, viewMode, desk.railCollapsed, desk.inspectorCollapsed]);

  useEffect(() => {
    return () => {
      if (prevDeskPanesRef.current) {
        desk.patch(prevDeskPanesRef.current);
        prevDeskPanesRef.current = null;
      }
    };
  }, []);
  const file = useRef<HTMLInputElement>(null);
  const lastVertex = useRef<{ x: number; y: number; time: number } | null>(null);
  const saving = useRef(false);
  const preset = presetOf(map.attrs);
  const seed = map.attrs.seed || String(map.id);
  const mapStyle = styleOf(map.attrs.map_style, preset);
  const mapSetting = worldSettingOf(map.attrs.map_setting);
  const lightingMood = lightingMoodOf(map.attrs.map_lighting || (preset === "dungeon" ? "night" : "day"));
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
  const wheelActionEvent = useEffectEvent((event: WheelEvent, rect: DOMRect) => {
    if (!event.deltaY) return;
    event.preventDefault();
    const dir = event.deltaY < 0 ? 1 : -1;

    // Mouse wheel controls in Edit mode:
    // Shift/Alt + Wheel = Rotate active asset preview or selected object (15° steps, clamped 0°..360°)
    // Ctrl + Wheel = Resize active asset/brush or selected object
    if (sculptMode && canEditMap && (event.shiftKey || event.altKey)) {
      const stepDeg = dir * 15;
      if (editMode === "select_obj" && selectedOp) {
        const nextRot = Math.max(0, Math.min(360, (selectedOp.rot || 0) + stepDeg));
        updateSelectedOp({ rot: nextRot });
      } else {
        setSculptRotation((prev) => {
          const next = Math.max(0, Math.min(360, prev + stepDeg));
          setPreviewOp((p) => (p ? { ...p, rot: next } : p));
          return next;
        });
      }
      return;
    }
    if (sculptMode && canEditMap && (event.ctrlKey || event.metaKey)) {
      const stepR = dir * 0.005;
      if (editMode === "select_obj" && selectedOp) {
        const nextR = Math.max(0.01, Math.min(0.16, selectedOp.r + stepR));
        updateSelectedOp({ r: nextR });
      } else {
        setSculptRadius((prev) => {
          const next = Math.max(0.008, Math.min(0.14, prev + stepR));
          setPreviewOp((p) => (p ? { ...p, r: next } : p));
          return next;
        });
      }
      return;
    }

    zoomBy(dir, {
      x: event.clientX - rect.left,
      y: event.clientY - rect.top,
    });
  });

  useEffect(() => {
    const el = viewport.current;
    if (!el) return;
    const onWheel = (event: WheelEvent) => {
      wheelActionEvent(event, el.getBoundingClientRect());
    };
    const resize = new ResizeObserver(() => reclamp());
    resize.observe(el);
    el.addEventListener("wheel", onWheel, { passive: false });
    return () => {
      resize.disconnect();
      el.removeEventListener("wheel", onWheel);
    };
  }, [reclamp]);

  // Global creative-app keybinds while in Map Edit mode (Ctrl+Z/Y/C/X/V/D, Del, Q/E/R, [/], Space pan, Esc)
  const handleEditKeyDown = useEffectEvent((event: KeyboardEvent) => {
    if (!sculptMode || !canEditMap || viewMode !== "2d") return;
    const tag = (event.target as HTMLElement | null)?.tagName;
    if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT" || (event.target as HTMLElement | null)?.isContentEditable) {
      return;
    }
    const mod = event.ctrlKey || event.metaKey;
    const k = event.key.toLowerCase();

    if (event.code === "Space") {
      event.preventDefault();
      spaceHeldRef.current = true;
      setSpacePanning(true);
      return;
    }
    if (mod && k === "z" && !event.shiftKey) {
      event.preventDefault();
      undoSculpt();
      return;
    }
    if ((mod && k === "z" && event.shiftKey) || (mod && k === "y")) {
      event.preventDefault();
      redoSculpt();
      return;
    }
    if (mod && k === "c" && selectedOp) {
      event.preventDefault();
      clipboardOpRef.current = { ...selectedOp, pts: selectedOp.pts ? selectedOp.pts.map(([px, py]) => [px, py]) : undefined };
      return;
    }
    if (mod && k === "x" && selectedOp && selectedOpId) {
      event.preventDefault();
      clipboardOpRef.current = { ...selectedOp, pts: selectedOp.pts ? selectedOp.pts.map(([px, py]) => [px, py]) : undefined };
      deleteOpById(selectedOpId);
      return;
    }
    if (mod && k === "v" && clipboardOpRef.current) {
      event.preventDefault();
      const src = clipboardOpRef.current;
      const target = snapCoord(lastCursorNormRef.current);
      const dx = target.x - src.x;
      const dy = target.y - src.y;
      const pasted: SculptOp = {
        ...src,
        id: nextOpId("paste"),
        x: target.x,
        y: target.y,
        pts: src.pts ? src.pts.map(([px, py]) => [Math.max(0, Math.min(1, px + dx)), Math.max(0, Math.min(1, py + dy))]) : undefined,
      };
      setEditMode("select_obj");
      setSelectedOpId(pasted.id ?? null);
      commitOps([...sculptOpsRef.current, pasted]);
      return;
    }
    if (mod && k === "d" && selectedOp) {
      event.preventDefault();
      duplicateSelectedOp();
      return;
    }
    if ((k === "delete" || k === "backspace") && selectedOpId) {
      event.preventDefault();
      deleteOpById(selectedOpId);
      return;
    }
    if (k === "escape") {
      setSelectedOpId(null);
      setPreviewOp(null);
      activePathRef.current = [];
      roomAnchorRef.current = null;
      return;
    }
    if (k === "r" || k === "e" || k === "q") {
      event.preventDefault();
      const step = k === "q" ? -15 : 15;
      if (editMode === "select_obj" && selectedOp) {
        const nextRot = Math.max(0, Math.min(360, (selectedOp.rot || 0) + step));
        updateSelectedOp({ rot: nextRot });
      } else {
        setSculptRotation((prev) => {
          const next = Math.max(0, Math.min(360, prev + step));
          setPreviewOp((p) => (p ? { ...p, rot: next } : p));
          return next;
        });
      }
      return;
    }
    if (k === "[" || k === "]") {
      event.preventDefault();
      const step = k === "[" ? -0.006 : 0.006;
      if (editMode === "select_obj" && selectedOp) {
        updateSelectedOp({ r: Math.max(0.01, Math.min(0.16, selectedOp.r + step)) });
      } else {
        setSculptRadius((prev) => {
          const next = Math.max(0.008, Math.min(0.14, prev + step));
          setPreviewOp((p) => (p ? { ...p, r: next } : p));
          return next;
        });
      }
    }
  });

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => handleEditKeyDown(e);
    const onKeyUp = (e: KeyboardEvent) => {
      if (e.code === "Space") {
        spaceHeldRef.current = false;
        setSpacePanning(false);
      }
    };
    window.addEventListener("keydown", onKeyDown);
    window.addEventListener("keyup", onKeyUp);
    return () => {
      window.removeEventListener("keydown", onKeyDown);
      window.removeEventListener("keyup", onKeyUp);
    };
  }, []);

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

  function mapNormCoords(event: React.MouseEvent): { x: number; y: number } | null {
    const el = stage.current;
    if (!el) return null;
    const rect = el.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;
    const x = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    const y = Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
    return { x, y };
  }

  const worldSimCacheRef = useRef<{ key: string; sim: ReturnType<typeof simulateWorld> } | null>(null);
  function getLiveWorldSim() {
    const ops = sculptOpsRef.current;
    const key = `${seed}|${mapStyle || "continents"}|${worldClimate}|${worldSeaLevel}|${ops.length}|${ops.length ? (ops[ops.length - 1].id ?? ops[ops.length - 1].x) : ""}`;
    if (worldSimCacheRef.current?.key === key) return worldSimCacheRef.current.sim;
    const baseSim = simulateWorld(seed, (mapStyle || "continents") as WorldStyle, 280, 175, 960, 600, worldClimate, worldSeaLevel);
    const liveSim = ops.length ? applySculptOps(baseSim, ops) : baseSim;
    worldSimCacheRef.current = { key, sim: liveSim };
    return liveSim;
  }

  function pickTerrainAt(x: number, y: number) {
    const liveSim = getLiveWorldSim();
    const sampled = sampleBiomeAt(liveSim, x, y);
    if (sculptBrush === "raise") setSculptRaiseBiome(sampled);
    else setSculptBiome(sampled);
    setSculptPicking(false);
  }

  const canEditMap = preset in BUILDER_TOOLS_BY_PRESET;
  const presetTools = BUILDER_TOOLS_BY_PRESET[preset] ?? BUILDER_TOOLS_BY_PRESET.world;
  const activeDef: BuilderToolDef = getBuilderToolDef(preset, sculptBrush);
  const effectiveBrush: SculptBrush = activeDef.id;
  const activeVariantsBundle = useMemo(
    () => getAllTier3VariantsForBrush(effectiveBrush, mapSetting),
    [effectiveBrush, mapSetting],
  );
  const activeVariants = activeVariantsBundle.all;
  const activeVariant = activeVariants.length
    ? activeVariants[selectedVariantIdx % activeVariants.length]
    : undefined;

  // Keep the exact same Tier 3 generated map visible in Edit mode — layer user edits directly on top!
  const canvasOps = sculptOps;
  const canvasOpsRef = useRef<SculptOp[]>(canvasOps);
  canvasOpsRef.current = canvasOps;

  const selectedOp = useMemo(
    () => (selectedOpId ? canvasOps.find((o) => o.id === selectedOpId) ?? null : null),
    [canvasOps, selectedOpId],
  );

  function snapCoord(pt: { x: number; y: number }): { x: number; y: number } {
    if (!snapGrid) return pt;
    const stepX = 1 / 30;
    const stepY = 1 / 19;
    return {
      x: Math.max(0, Math.min(1, Math.round(pt.x / stepX) * stepX)),
      y: Math.max(0, Math.min(1, Math.round(pt.y / stepY) * stepY)),
    };
  }

  function commitOps(next: SculptOp[], clearRedo = true) {
    sculptOpsRef.current = next;
    setSculptOps(next);
    if (clearRedo) setSculptRedo([]);
    editMap({ sculpt_ops: serializeSculptOps(next) });
  }

  function pickEditMode(nextMode: EditMode) {
    if (viewMode !== "2d") setViewMode("2d");
    setSculptMode(true);
    setActiveToolKind("builder");
    setTool("select");
    resetDraft();
    setEditMode(nextMode);
    setPreviewOp(null);
    setHoveredOpId(null);
    if (nextMode !== "select_obj") setSelectedOpId(null);
    // Auto-select a matching tool for the chosen mode if current brush doesn't match
    if (nextMode === "place" && activeDef.mode !== "asset") {
      const first = presetTools.find((t) => t.mode === "asset");
      if (first) { setSculptBrush(first.id); setSculptRadius(first.defaultRadius); }
    } else if (nextMode === "path" && activeDef.mode !== "path") {
      const first = presetTools.find((t) => t.mode === "path");
      if (first) { setSculptBrush(first.id); setSculptRadius(first.defaultRadius); }
    } else if (nextMode === "area" && activeDef.mode !== "area" && activeDef.mode !== "room") {
      const first = presetTools.find((t) => t.mode === "area" || t.mode === "room");
      if (first) { setSculptBrush(first.id); setSculptRadius(first.defaultRadius); }
    }
  }

  function pickBrushDef(def: BuilderToolDef) {
    setActiveToolKind("builder");
    setTool("select");
    setSculptBrush(def.id);
    setSculptRadius(def.defaultRadius);
    if (def.mode === "asset") setEditMode("place");
    else if (def.mode === "path") setEditMode("path");
    else setEditMode("area");
  }

  function applyAreaBrushAt(x: number, y: number) {
    const op: SculptOp = {
      id: nextOpId("dab"),
      gid: activeStrokeGidRef.current ?? undefined,
      k: effectiveBrush,
      x,
      y,
      r: sculptRadius,
      s: effectiveBrush === "smooth" ? 0.85 : 0.65,
      ...(effectiveBrush === "biome" ? { b: sculptBiome } : {}),
      ...(effectiveBrush === "raise" && sculptRaiseBiome >= 0 ? { b: sculptRaiseBiome } : {}),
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
    const blankOp: SculptOp = { id: nextOpId("blank"), k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 };
    setSelectedOpId(null);
    commitOps([blankOp]);
  }

  /** Lift a procedural schematic op (`proc_*`) into persisted user ops (`clear_zone` + editable copy) only when actually modified or deleted! */
  function materializeProceduralOp(procOp: SculptOp, action: "modify" | "delete", patch?: Partial<SculptOp>, persistNow = true): SculptOp | null {
    const gid = nextOpId("procmod");
    const clearOp: SculptOp = {
      id: nextOpId("clr"),
      gid,
      k: "clear_zone",
      x: procOp.x,
      y: procOp.y,
      r: Math.max(0.032, procOp.r * 0.9),
      s: 1,
    };
    if (action === "delete") {
      const next = [...sculptOpsRef.current, clearOp];
      if (persistNow) commitOps(next);
      else {
        sculptOpsRef.current = next;
        setSculptOps(next);
        setSculptRedo([]);
      }
      return null;
    }
    const lifted: SculptOp = {
      ...procOp,
      ...patch,
      id: nextOpId("lifted"),
      gid,
    };
    const next = [...sculptOpsRef.current, clearOp, lifted];
    setSelectedOpId(lifted.id ?? null);
    if (persistNow) commitOps(next);
    else {
      sculptOpsRef.current = next;
      setSculptOps(next);
      setSculptRedo([]);
    }
    return lifted;
  }

  function updateSelectedOp(patch: Partial<SculptOp>) {
    if (!selectedOpId || !selectedOp) return;
    if (isProceduralOpId(selectedOpId)) {
      materializeProceduralOp(selectedOp, "modify", patch, true);
      return;
    }
    const next = sculptOpsRef.current.map((o) => (o.id === selectedOpId ? { ...o, ...patch } : o));
    commitOps(next);
  }

  function duplicateSelectedOp() {
    if (!selectedOp) return;
    const copy: SculptOp = {
      ...selectedOp,
      id: nextOpId("dup"),
      gid: undefined,
      x: Math.min(0.96, selectedOp.x + 0.03),
      y: Math.min(0.96, selectedOp.y + 0.03),
      pts: selectedOp.pts ? selectedOp.pts.map(([px, py]) => [Math.min(0.98, px + 0.03), Math.min(0.98, py + 0.03)]) : undefined,
    };
    const next = [...sculptOpsRef.current, copy];
    setSelectedOpId(copy.id ?? null);
    commitOps(next);
  }

  function deleteOpById(id: string) {
    if (isProceduralOpId(id)) {
      const proc = canvasOpsRef.current.find((o) => o.id === id);
      if (selectedOpId === id) setSelectedOpId(null);
      if (proc) materializeProceduralOp(proc, "delete", undefined, true);
      return;
    }
    const next = sculptOpsRef.current.filter((o) => o.id !== id);
    if (selectedOpId === id) setSelectedOpId(null);
    commitOps(next);
  }

  useEffect(() => {
    if (!submapMenu) return;
    const dismiss = () => setSubmapMenu(null);
    const onEsc = (e: KeyboardEvent) => { if (e.key === "Escape") setSubmapMenu(null); };
    window.addEventListener("pointerdown", dismiss);
    window.addEventListener("keydown", onEsc);
    return () => {
      window.removeEventListener("pointerdown", dismiss);
      window.removeEventListener("keydown", onEsc);
    };
  }, [submapMenu]);

  const openSubmapMenuAtCursor = useEffectEvent(() => {
    const vp = viewport.current;
    if (!vp) return;
    const rect = vp.getBoundingClientRect();
    const norm = lastCursorNormRef.current;
    const xPct = Math.max(4, Math.min(96, Math.round(norm.x * 1000) / 10));
    const yPct = Math.max(4, Math.min(96, Math.round(norm.y * 1000) / 10));
    setSubmapMenu({
      left: Math.min(rect.width - 210, Math.max(12, rect.width * norm.x)),
      top: Math.min(rect.height - 230, Math.max(12, rect.height * norm.y)),
      xPct,
      yPct,
    });
  });

  useEffect(() => {
    const onGlobalKey = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null;
      if (target && (target.tagName === "INPUT" || target.tagName === "TEXTAREA" || target.tagName === "SELECT" || target.isContentEditable)) return;
      if (event.ctrlKey || event.metaKey || event.altKey) return;
      if (event.key.toLowerCase() === "m" && viewport.current && viewport.current.offsetParent !== null && viewMode === "2d") {
        event.preventDefault();
        openSubmapMenuAtCursor();
      }
    };
    window.addEventListener("keydown", onGlobalKey);
    return () => window.removeEventListener("keydown", onGlobalKey);
  }, [viewMode]);

  async function createSubmapAt(nextPreset: Preset, xPct: number, yPct: number) {
    setSubmapMenu(null);
    const presetLabel = PRESETS.find((p) => p.id === nextPreset)?.name || "Submap";
    await persist(async () => {
      const portalPin = await desk.saveEntity({
        entity_type: "map_marker",
        parent_id: map.id,
        name: presetLabel,
        summary: "",
        attrs: mapMarkerAttrs({ kind: "pin", x: xPct, y: yPct, swatch: "accent", label: presetLabel, onTimeline: true }),
      }, true);
      if (!portalPin) throw new Error("Submap pin could not be saved.");
      if (nextPreset === "image") {
        desk.patch({ atlasDraft: { parentId: map.id, portalId: portalPin.id } });
        return;
      }
      const childMap = await desk.saveEntity({
        entity_type: "map",
        parent_id: map.id,
        media_id: 0,
        name: presetLabel,
        attrs: {
          base: "sketch",
          preset: nextPreset,
          seed: newSeed(),
          temporal_enabled: "0",
          portal_id: String(portalPin.id),
        },
      }, false);
      if (childMap) {
        desk.patch({ atlasDraft: null });
        desk.openRecord("map", childMap.id, childMap);
      }
    });
  }

  function onViewportPointerDown(event: React.PointerEvent<HTMLDivElement>) {
    if (submapMenu) setSubmapMenu(null);
    // Middle-click, Right-click, or Space + Left-click pans; a clean right-click without drag opens the Submap menu!
    if (event.button === 2) {
      rightClickRef.current = { x: event.clientX, y: event.clientY, moved: false };
    }
    if (event.button === 1 || event.button === 2 || (event.button === 0 && spaceHeldRef.current)) {
      event.preventDefault();
      event.currentTarget.setPointerCapture(event.pointerId);
      panDragRef.current = { x: event.clientX, y: event.clientY };
      return;
    }

    if (sculptMode && activeToolKind === "builder" && canEditMap && event.button === 0) {
      // Allow direct interaction with SVG map pins/markers when in Select mode
      if (editMode === "select_obj" && (event.target as Element | null)?.closest(".atlas-mark, .atlas-pin, .pin, .atlas-vertex-handle, .atlas-vertex-mid")) {
        start(event);
        return;
      }

      const rawPt = mapNormCoords(event);
      if (!rawPt) return;
      lastCursorNormRef.current = rawPt;
      const pt = snapCoord(rawPt);
      event.preventDefault();

      if (preset === "world" && (sculptPicking || event.altKey)) {
        pickTerrainAt(rawPt.x, rawPt.y);
        return;
      }

      // 1. UNIFIED SELECT & DRAG-MOVE MODE (selects any schematic or user object cleanly; only persists if actually dragged!)
      if (editMode === "select_obj") {
        const hitIdx = hitTestSculptOp(canvasOpsRef.current, rawPt.x, rawPt.y, frame.scale);
        if (hitIdx >= 0) {
          const hit = canvasOpsRef.current[hitIdx];
          setSelectedOpId(hit.id ?? null);
          event.currentTarget.setPointerCapture(event.pointerId);
          sculptingRef.current = true;
          setIsSculpting(true);
          dragObjRef.current = {
            id: hit.id ?? "",
            startX: rawPt.x,
            startY: rawPt.y,
            origX: hit.x,
            origY: hit.y,
            origPts: hit.pts ? hit.pts.map(([px, py]) => [px, py]) : undefined,
          };
          return;
        }
        setSelectedOpId(null);
        event.currentTarget.setPointerCapture(event.pointerId);
        panDragRef.current = { x: event.clientX, y: event.clientY };
        return;
      }

      // 2. ERASER MODE (erases user ops OR masks out schematic procedural features!)
      if (editMode === "erase") {
        event.currentTarget.setPointerCapture(event.pointerId);
        sculptingRef.current = true;
        setIsSculpting(true);
        const hitIdx = hitTestSculptOp(canvasOpsRef.current, rawPt.x, rawPt.y, frame.scale);
        if (hitIdx >= 0) {
          const hit = canvasOpsRef.current[hitIdx];
          if (isProceduralOpId(hit.id)) {
            materializeProceduralOp(hit, "delete", undefined, false);
          } else {
            const next = sculptOpsRef.current.filter((o) => o.id !== hit.id);
            sculptOpsRef.current = next;
            setSculptOps(next);
            setSculptRedo([]);
          }
        }
        return;
      }

      // 3. SINGLE-CLICK ASSET PLACEMENT (lands at exact clicked coordinate matching preview ghost 1:1)
      if (activeDef.mode === "asset") {
        const op: SculptOp = {
          id: nextOpId("asset"),
          k: effectiveBrush,
          x: pt.x,
          y: pt.y,
          r: sculptRadius,
          s: 1,
          ...(sculptRotation !== 0 ? { rot: sculptRotation } : {}),
          ...(effectiveBrush === "stamp" ? { st: sculptStamp } : {}),
          ...(activeVariant ? { a: activeVariant.id } : {}),
        };
        commitOps([...sculptOpsRef.current, op]);
        if (autoCycleVariants && activeVariants.length > 1) {
          setSelectedVariantIdx((idx) => (idx + 1) % activeVariants.length);
        }
        return;
      }

      // 4. CONTINUOUS SPLINE PATH (roads, city walls, canals, corridors, tunnels, jump lanes)
      if (activeDef.mode === "path") {
        event.currentTarget.setPointerCapture(event.pointerId);
        sculptingRef.current = true;
        setIsSculpting(true);
        activePathRef.current = [[pt.x, pt.y]];
        setPreviewOp({ k: effectiveBrush, x: pt.x, y: pt.y, r: sculptRadius, s: 1, pts: [[pt.x, pt.y], [pt.x, pt.y]] });
        return;
      }

      // 5. DRAG-TO-SIZE ROOM / PLAZA
      if (activeDef.mode === "room") {
        event.currentTarget.setPointerCapture(event.pointerId);
        sculptingRef.current = true;
        setIsSculpting(true);
        roomAnchorRef.current = pt;
        setPreviewOp({ k: effectiveBrush, x: pt.x, y: pt.y, r: sculptRadius, s: 1, w: 0.08, h: 0.08 });
        return;
      }

      // 6. CONTINUOUS AREA / TERRAIN BRUSH (grouped by gid for stroke-level Undo)
      event.currentTarget.setPointerCapture(event.pointerId);
      sculptingRef.current = true;
      setIsSculpting(true);
      activeStrokeGidRef.current = nextOpId("grp");
      applyAreaBrushAt(pt.x, pt.y);
      return;
    }
    start(event);
  }

  function onViewportPointerMove(event: React.PointerEvent<HTMLDivElement>) {
    const normNow = mapNormCoords(event);
    if (normNow) lastCursorNormRef.current = normNow;
    // Active click-and-drag pan
    if (panDragRef.current) {
      const dx = event.clientX - panDragRef.current.x;
      const dy = event.clientY - panDragRef.current.y;
      if (rightClickRef.current && Math.hypot(event.clientX - rightClickRef.current.x, event.clientY - rightClickRef.current.y) > 5) {
        rightClickRef.current.moved = true;
      }
      panDragRef.current = { x: event.clientX, y: event.clientY };
      frame.setOrigin((o) => ({ x: o.x + dx, y: o.y + dy }));
      return;
    }

    if (sculptMode && activeToolKind === "builder" && canEditMap) {
      const rawPt = mapNormCoords(event);
      if (!rawPt) return;
      lastCursorNormRef.current = rawPt;
      const pt = snapCoord(rawPt);

      // Hover ghost preview (Place) or hover selection highlight (Select / Erase)
      if (!sculptingRef.current) {
        if (editMode === "place" && activeDef.mode === "asset") {
          pendingHoverRef.current = null;
          pendingPreviewRef.current = {
            k: effectiveBrush,
            x: pt.x,
            y: pt.y,
            r: sculptRadius,
            s: 1,
            ...(sculptRotation !== 0 ? { rot: sculptRotation } : {}),
            ...(effectiveBrush === "stamp" ? { st: sculptStamp } : {}),
            ...(activeVariant ? { a: activeVariant.id } : {}),
          };
          schedulePointerFlush();
        } else if (editMode === "select_obj" || editMode === "erase") {
          if (previewOp) pendingPreviewRef.current = null;
          const hitIdx = hitTestSculptOp(canvasOpsRef.current, rawPt.x, rawPt.y, frame.scale);
          pendingHoverRef.current = hitIdx >= 0 ? (canvasOpsRef.current[hitIdx].id ?? null) : null;
          schedulePointerFlush();
        } else {
          if (hoveredOpId) pendingHoverRef.current = null;
          if (previewOp) pendingPreviewRef.current = null;
          if (pendingHoverRef.current !== undefined || pendingPreviewRef.current !== undefined) {
            schedulePointerFlush();
          }
        }
        return;
      }

      // Drag-move selected object (if it's still a `proc_*` op, materialize it on first real movement > 0.3%!)
      if (editMode === "select_obj" && dragObjRef.current) {
        const d = dragObjRef.current;
        const dx = rawPt.x - d.startX;
        const dy = rawPt.y - d.startY;
        if (isProceduralOpId(d.id)) {
          if (Math.hypot(dx, dy) < 0.003) return;
          const proc = canvasOpsRef.current.find((o) => o.id === d.id);
          if (!proc) return;
          const lifted = materializeProceduralOp(proc, "modify", undefined, false);
          if (!lifted || !lifted.id) return;
          dragObjRef.current = { ...d, id: lifted.id };
        }
        const activeDragId = dragObjRef.current.id;
        const next = sculptOpsRef.current.map((o) => {
          if (o.id !== activeDragId) return o;
          if (d.origPts) {
            return {
              ...o,
              x: Math.max(0, Math.min(1, d.origX + dx)),
              y: Math.max(0, Math.min(1, d.origY + dy)),
              pts: d.origPts.map(([px, py]) => [Math.max(0, Math.min(1, px + dx)), Math.max(0, Math.min(1, py + dy))] as [number, number]),
            };
          }
          const moved = snapCoord({ x: Math.max(0, Math.min(1, d.origX + dx)), y: Math.max(0, Math.min(1, d.origY + dy)) });
          return { ...o, x: moved.x, y: moved.y };
        });
        sculptOpsRef.current = next;
        pendingDragOpsRef.current = next;
        schedulePointerFlush();
        return;
      }

      // Sweep erase
      if (editMode === "erase") {
        const hitIdx = hitTestSculptOp(canvasOpsRef.current, rawPt.x, rawPt.y, frame.scale);
        if (hitIdx >= 0) {
          const hit = canvasOpsRef.current[hitIdx];
          if (isProceduralOpId(hit.id)) {
            materializeProceduralOp(hit, "delete", undefined, false);
          } else {
            const next = sculptOpsRef.current.filter((o) => o.id !== hit.id);
            sculptOpsRef.current = next;
            setSculptOps(next);
            setSculptRedo([]);
          }
        }
        return;
      }

      // Live path drawing
      if (activeDef.mode === "path") {
        const pts = activePathRef.current;
        const prev = pts[pts.length - 1];
        if (!prev || Math.hypot(pt.x - prev[0], pt.y - prev[1]) >= 0.006) {
          pts.push([pt.x, pt.y]);
          pendingPreviewRef.current = { k: effectiveBrush, x: pts[0][0], y: pts[0][1], r: sculptRadius, s: 1, pts: pts.slice() };
          schedulePointerFlush();
        }
        return;
      }

      // Live drag-to-size room / plaza
      if (activeDef.mode === "room" && roomAnchorRef.current) {
        const a = roomAnchorRef.current;
        const w = Math.max(0.04, Math.abs(pt.x - a.x));
        const h = Math.max(0.04, Math.abs(pt.y - a.y));
        const cx = (a.x + pt.x) * 0.5;
        const cy = (a.y + pt.y) * 0.5;
        pendingPreviewRef.current = { k: effectiveBrush, x: cx, y: cy, r: sculptRadius, s: 1, w, h };
        schedulePointerFlush();
        return;
      }

      // Area brush drag (spacing scales with brush radius to prevent redundant dab floods)
      if (activeDef.mode === "area") {
        const step = Math.max(0.014, sculptRadius * 0.35);
        if (!lastSculptPt.current || Math.hypot(pt.x - lastSculptPt.current.x, pt.y - lastSculptPt.current.y) >= step) {
          applyAreaBrushAt(pt.x, pt.y);
        }
        return;
      }
      return;
    }
    move(event);
  }

  function onViewportPointerUp(event: React.PointerEvent<HTMLDivElement>) {
    if (panDragRef.current) {
      panDragRef.current = null;
      return;
    }
    if (sculptingRef.current) {
      sculptingRef.current = false;
      lastSculptPt.current = null;
      activeStrokeGidRef.current = null;
      if (sculptRafRef.current) {
        cancelAnimationFrame(sculptRafRef.current);
        sculptRafRef.current = 0;
      }
      if (pointerRafRef.current) {
        cancelAnimationFrame(pointerRafRef.current);
        pointerRafRef.current = 0;
      }
      pendingPreviewRef.current = undefined;
      pendingDragOpsRef.current = null;
      setIsSculpting(false);

      // Finalize drag-move (only persist if it was actually materialized/moved, not just clicked!)
      if (editMode === "select_obj" && dragObjRef.current) {
        const movedId = dragObjRef.current.id;
        dragObjRef.current = null;
        if (!isProceduralOpId(movedId)) {
          commitOps(sculptOpsRef.current, false);
        }
        return;
      }

      // Finalize sweep erase
      if (editMode === "erase") {
        commitOps(sculptOpsRef.current, false);
        return;
      }

      // Finalize continuous path stroke
      if (activeDef.mode === "path" && activePathRef.current.length > 0) {
        const raw = activePathRef.current;
        activePathRef.current = [];
        setPreviewOp(null);
        const pts = resamplePath(raw, 0.008);
        if (pts.length >= 2) {
          const mid = pts[Math.floor(pts.length / 2)];
          const op: SculptOp = {
            id: nextOpId("path"),
            k: effectiveBrush,
            x: mid[0],
            y: mid[1],
            r: sculptRadius,
            s: 1,
            pts,
          };
          commitOps([...sculptOpsRef.current, op]);
        }
        return;
      }

      // Finalize drag-to-size room
      if (activeDef.mode === "room" && roomAnchorRef.current) {
        const a = roomAnchorRef.current;
        roomAnchorRef.current = null;
        const p = previewOp;
        setPreviewOp(null);
        const w = p?.w && p.w > 0.045 ? p.w : Math.max(0.09, sculptRadius * 2.0);
        const h = p?.h && p.h > 0.045 ? p.h : Math.max(0.08, sculptRadius * 1.6);
        const op: SculptOp = {
          id: nextOpId("room"),
          k: effectiveBrush,
          x: p?.x ?? a.x,
          y: p?.y ?? a.y,
          r: sculptRadius,
          s: 1,
          w,
          h,
        };
        commitOps([...sculptOpsRef.current, op]);
        return;
      }

      // Finalize area brush stroke
      commitOps(sculptOpsRef.current);
      return;
    }
    end(event);
  }

  function undoSculpt() {
    if (!sculptOps.length) return;
    const prev = undoLastSculptGroup(sculptOps);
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

  function handleGestureSetTool(nextTool: Tool) {
    setTool(nextTool);
    if (nextTool === "select") {
      setActiveToolKind("builder");
      setEditMode("select_obj");
    }
  }

  const { finish, start, startVertex, insertVertex, removeVertex, move, end, drop, onKey } = useAtlasGestures({
    map, stage, viewport, frame, markers, entities, tool, setTool: handleGestureSetTool, routeStyle, routeCurved, temporal, playhead, setPlaying, onDraft,
    persist, saveMap, saving, lastVertex, resetDraft, vertices, setVertices, setHover, setTrace, setLive, setDrawing,
    label, setLabel, sketches, pathTool, minimum,
    snapPoint: preset === "world" && snapBorders ? (pt) => snapVertexToGeography(getLiveWorldSim(), pt[0], pt[1]) : undefined,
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
        {preset !== "image" && preset !== "sketch" ? (
          <button type="button" className="btn sm" disabled={busy} onClick={() => {
            setSculptOps([]);
            setSculptRedo([]);
            editMap({ seed: newSeed(), sculpt_ops: "" });
          }}>New seed</button>
        ) : null}
        <div className="seg atlas-view-switch" role="group" aria-label="Map perspective">
          {([["2d", "2D"], ["3d", "3D"]] as const).map(([mode, modeLabel]) => (
            <button
              key={mode}
              type="button"
              className={viewMode === mode ? "on" : undefined}
              aria-pressed={viewMode === mode}
              onClick={() => {
                if (mode !== "2d" && viewMode === "2d" && preset !== "world" && preset !== "orbital" && preset !== "planet") {
                  setWarn3dOpen(true);
                  return;
                }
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
        <div className="seg atlas-modes" role="group" aria-label="Atlas modes">
          {canEditMap ? (
            <ModeToggle label={preset === "world" ? "Sculpt" : "Edit"} pressed={sculptMode} disabled={busy} onClick={() => {
              if (!sculptMode) {
                if (viewMode !== "2d") setViewMode("2d");
                setActiveToolKind("builder");
                setPanelsOpen(true);
              }
              setSculptMode(!sculptMode);
              setPreviewOp(null);
              setHoveredOpId(null);
            }} />
          ) : null}
          <ModeToggle label="Settings" pressed={studio} onClick={() => setStudio(!studio)} />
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
              setting={mapSetting}
              lighting={lightingMood}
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
        </div> : <div className={`atlas-workstation${sculptMode && canEditMap && panelsOpen ? " has-panels" : ""}`}>
          <AtlasToolRail
            canEditMap={canEditMap}
            sculptMode={sculptMode}
            activeToolKind={activeToolKind}
            editMode={editMode}
            tool={tool}
            onSelectEditMode={(m) => {
              setPanelsOpen(true);
              pickEditMode(m);
            }}
            onSelectAtlasTool={(t) => {
              // Keep Edit mode & workstation panels open when using Pin / Region / Route / Label / Measure!
              setActiveToolKind("atlas");
              setPreviewOp(null);
              setHoveredOpId(null);
              setTool(t);
              resetDraft();
            }}
          />
          {canEditMap && sculptMode && panelsOpen ? (
            <AtlasAssetBrowser
              preset={preset}
              setting={mapSetting}
              editMode={editMode}
              activeBrush={effectiveBrush}
              activeVariantId={activeVariant?.id}
              autoCycleVariants={autoCycleVariants}
              sculptOps={canvasOps}
              selectedOpId={selectedOpId}
              onPickBrush={(def) => {
                setSelectedVariantIdx(0);
                pickBrushDef(def);
              }}
              onPickVariant={(idx) => setSelectedVariantIdx(idx)}
              onToggleAutoCycle={setAutoCycleVariants}
              onSelectOp={(id) => setSelectedOpId(id)}
              onDeleteOp={deleteOpById}
            />
          ) : null}
          <div className="atlas-board">
          <div ref={viewport} className={`canvas-view atlas-viewport${tool !== "select" || sculptMode ? " is-marking" : ""}${drawing || spacePanning ? " is-dragging" : ""}`}
            tabIndex={0} aria-label="Map surface" onKeyDown={onKey} onPointerDown={onViewportPointerDown}
            onPointerMove={onViewportPointerMove} onPointerUp={onViewportPointerUp} onPointerCancel={onViewportPointerUp} onLostPointerCapture={onViewportPointerUp}
            onContextMenu={(e) => {
              e.preventDefault();
              const rc = rightClickRef.current;
              rightClickRef.current = null;
              if (rc?.moved) return;
              const vp = viewport.current;
              const norm = mapNormCoords(e);
              if (!vp || !norm) return;
              const rect = vp.getBoundingClientRect();
              const xPct = Math.max(4, Math.min(96, Math.round(norm.x * 1000) / 10));
              const yPct = Math.max(4, Math.min(96, Math.round(norm.y * 1000) / 10));
              setSubmapMenu({
                left: Math.min(rect.width - 210, Math.max(12, e.clientX - rect.left)),
                top: Math.min(rect.height - 230, Math.max(12, e.clientY - rect.top)),
                xPct,
                yPct,
              });
            }}
            onPointerLeave={() => { setHover(null); setHoveredOpId(null); if (!sculptingRef.current) setPreviewOp(null); }}
            onDragOver={(event) => { if (event.dataTransfer.types.includes("application/x-hw-location")) event.preventDefault(); }} onDrop={drop}>
            <div className="canvas-world" style={{ transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})` }}>
              <div
                className="map-stage"
                ref={stage}
                style={{
                  "--atlas-zoom": String(frame.scale),
                  "--atlas-inv-zoom": String(Math.max(0.28, Math.min(1.25, 1 / Math.max(0.5, frame.scale)))),
                } as React.CSSProperties}
              >
                {preset === "image" && image && visible("terrain") ? <img className="base" alt="" src={image} style={{ opacity: layers.terrain.opacity }} draggable={false} /> : null}
                {preset !== "image" ? <AtlasCanvas preset={preset} seed={seed} style={mapStyle} setting={mapSetting} lighting={lightingMood} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} scaleKm={mapWidthKm} floor={Number(map.attrs.floor || 0)} layers={map.attrs.layers} features={map.attrs.features} sculptOps={canvasOps} selectedOpId={selectedOpId} hoveredOpId={hoveredOpId} previewOp={previewOp} zoomScale={frame.scale} interactive={isSculpting} /> : null}
                <AtlasMarks preset={preset} layers={layers} visible={visible} ghosts={ghosts} markers={markers} live={live} tool={tool} temporal={temporal}
                  pathTool={pathTool} preview={preview} vertices={vertices} sketches={sketches} trail={trail} trailNumbers={trailNumbers}
                  mapWidthKm={mapWidthKm} start={start} startVertex={startVertex} insertVertex={insertVertex} removeVertex={removeVertex} finish={finish} />
              </div>
            </div>
            {submapMenu ? (
              <div
                className="atlas-submap-menu"
                role="menu"
                aria-label="Add submap here"
                style={{ left: `${submapMenu.left}px`, top: `${submapMenu.top}px` }}
                onPointerDown={(e) => e.stopPropagation()}
              >
                <div className="atlas-submap-menu__head">Add submap here</div>
                {PRESETS.map(({ id, name }) => (
                  <button
                    key={id}
                    type="button"
                    role="menuitem"
                    disabled={busy}
                    onClick={() => void createSubmapAt(id, submapMenu.xPct, submapMenu.yPct)}
                  >
                    {name}
                  </button>
                ))}
              </div>
            ) : null}
          </div>
          {(!sculptMode || activeToolKind === "atlas") && (tool === "label" || tool === "route" || (tool === "region" && preset === "world") || (pathTool && vertices.length > 0) || (preset === "image" && !image)) ? <div className="atlas-tool-actions">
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
        </div>
        {canEditMap && sculptMode && panelsOpen ? (
          <AtlasInspectorPanel
            preset={preset}
            editMode={editMode}
            activeDef={activeDef}
            radius={sculptRadius}
            rotation={sculptRotation}
            snapGrid={snapGrid}
            sculptBiome={sculptBiome}
            sculptRaiseBiome={sculptRaiseBiome}
            sculptPicking={sculptPicking}
            sculptStamp={sculptStamp}
            selectedOp={selectedOp}
            canUndo={sculptOps.length > 0}
            canRedo={sculptRedo.length > 0}
            hasOps={sculptOps.length > 0}
            onRadius={setSculptRadius}
            onRotation={setSculptRotation}
            onSnapGrid={setSnapGrid}
            onSculptBiome={setSculptBiome}
            onSculptRaiseBiome={setSculptRaiseBiome}
            onSculptPicking={setSculptPicking}
            onSculptStamp={setSculptStamp}
            onUpdateSelected={updateSelectedOp}
            onDuplicateSelected={duplicateSelectedOp}
            onDeleteSelected={() => { if (selectedOpId) deleteOpById(selectedOpId); }}
            onUndo={undoSculpt}
            onRedo={redoSculpt}
            onStartBlank={startBlankMap}
            onResetSeed={resetSculpt}
          />
        ) : null}
        </div>}
        {studio ? <AtlasStudio preset={preset} seed={seed} style={mapStyle} styleOptions={styleOptions} setting={mapSetting} floor={Number(map.attrs.floor || 0)} lighting={lightingMood} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} layers={layers} features={features} busy={busy}
          readerVisible={map.attrs.reader_visible === "1"}
          temporal={temporal}
          listView={list}
          mapWidthKm={Math.max(10, Number.parseInt(map.attrs.width_km || "1000", 10) || 1000)}
          pins={markers.filter((m) => m.point.kind === "pin").map((m) => ({ id: m.row.id, name: m.name, x: m.point.x, y: m.point.y }))}
          sculptOps={sculptOps}
          entitlements={entitlements}
          onLayer={(id, patch) => editMap({ layers: JSON.stringify({ ...layers, [id]: { ...layers[id], ...patch } }) })}
          onFeature={(id, enabled) => editMap({ features: JSON.stringify({ ...features, [id]: enabled }) })}
          onPreset={(nextPreset) => {
            if (!isPresetUnlocked(entitlements, nextPreset)) {
              const pid = packIdForPreset(nextPreset);
              if (pid) {
                setUnlockModal({ packId: pid, onAfter: () => choosePreset(nextPreset) });
                return;
              }
            }
            choosePreset(nextPreset);
          }}
          onStyle={(nextStyle) => {
            setSculptOps([]);
            setSculptRedo([]);
            editMap({ map_style: nextStyle, sculpt_ops: "" });
          }}
          onSetting={(nextSetting) => {
            if (!isSettingUnlocked(entitlements, nextSetting)) {
              const pid = packIdForSetting(nextSetting);
              if (pid) {
                setUnlockModal({ packId: pid, onAfter: () => editMap({ map_setting: nextSetting }) });
                return;
              }
            }
            editMap({ map_setting: nextSetting });
          }}
          onFloor={(nextFloor) => editMap({ floor: String(nextFloor) })}
          onLighting={(next) => editMap({ map_lighting: next })}
          onTheme={(next) => editMap({ map_theme: next })}
          onClimate={(next) => editMap({ climate: next })}
          onSeaLevel={(next) => editMap({ sea_level: next })}
          onSeed={(next) => editMap({ seed: next })}
          onToggleTemporal={() => {
            setPlaying(false); setCompare(null); onDraft(null);
            editMap({ temporal_enabled: temporal ? "0" : "1" });
          }}
          onToggleMarkers={() => setList(!list)}
          onNewSubmap={() => desk.patch({ atlasDraft: { parentId: map.id } })}
          onUpload={() => file.current?.click()}
          onReaderVisible={(visible) => editMap({ reader_visible: visible ? "1" : "0" })}
          onExportPrint={(opts) => {
            const runExport = () => {
              const canvas = stage.current?.querySelector("canvas.atlas-raster") as HTMLCanvasElement | null;
              if (!canvas) return;
              exportAtlasPrintPng({
                sourceCanvas: canvas,
                title: map.name || "HearthWrite Atlas",
                mapWidthKm: Math.max(10, Number.parseInt(map.attrs.width_km || "1000", 10) || 1000),
                ...opts,
              });
            };
            if (!isPrintExportUnlocked(entitlements)) {
              setUnlockModal({ packId: "atlas-print-lore", onAfter: runExport });
              return;
            }
            runExport();
          }} /> : null}
      {unlockModal ? (
        <AtlasPackModal
          boot={desk.boot}
          entitlements={entitlements}
          packId={unlockModal.packId}
          onUnlocked={(next) => {
            setEntitlements(next);
            desk.boot.atlasEntitlements = next;
            const cb = unlockModal.onAfter;
            setUnlockModal(null);
            cb?.();
          }}
          onClose={() => setUnlockModal(null)}
        />
      ) : null}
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
      {warn3dOpen && typeof document !== "undefined" ? createPortal(
        <div
          className="atlas-3d-warn-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="atlas-3d-warn-title"
          onClick={(event) => {
            if (event.target === event.currentTarget) setWarn3dOpen(false);
          }}
        >
          <div className="atlas-3d-warn-modal">
            <div className="atlas-3d-warn-head">
              <h3 id="atlas-3d-warn-title">Experimental 3D View</h3>
              <button
                type="button"
                className="atlas-3d-warn-close"
                aria-label="Dismiss warning"
                onClick={() => setWarn3dOpen(false)}
              >
                ×
              </button>
            </div>
            <p className="atlas-3d-warn-copy">
              3D view is currently experimental and has not yet been optimized for maps other than World and Solar System maps. Layouts, lighting, and performance may vary.
            </p>
            <div className="atlas-3d-warn-actions">
              <button type="button" className="atlas-3d-warn-btn" onClick={() => setWarn3dOpen(false)}>
                Stay in 2D
              </button>
              <button
                type="button"
                className="atlas-3d-warn-btn is-primary"
                onClick={() => {
                  setWarn3dOpen(false);
                  setViewMode("3d");
                  setSculptMode(false);
                  setList(false);
                }}
              >
                Continue to 3D
              </button>
            </div>
          </div>
        </div>,
        document.body,
      ) : null}
    </>
  );
}
