import { Atlas3DWarnModal } from "./Atlas3DWarnModal";
import { AtlasOnboardingChecklist, AtlasReaderPreviewBar } from "./AtlasReaderPreviewBar";
import { flattenStoryChapters, isMarkerRevealedAtChapter } from "./atlasReaderPreview";
import { AtlasSurfaceBar } from "./AtlasSurfaceBar";
import { AtlasSurfaceStudioHost, type PendingSculptWipe } from "./AtlasSurfaceStudioHost";
import { runAtlasEditKeyDown, runAtlasWheelAction } from "./atlasSurfaceInput";
import {
  handleBuilderPointerDown,
  handleBuilderPointerMove,
  handleBuilderPointerUp,
  type AtlasSculptPointerCtx,
} from "./atlasSurfacePointer";
import { lazy, Suspense, useCallback, useEffect, useEffectEvent, useMemo, useRef, useState, type Dispatch, type SetStateAction } from "react";
import { useCanvasFrame } from "../../../../shared/h3/useCanvasFrame";
import { postManager } from "../../api";
import { useDesk } from "../../deskContext";
import { QuietBoundary } from "../../StoryManagerApp";
import type { EntityRow } from "../../types";
import { locationForPin, mapBreadcrumb } from "../mapLinks";
import { mapMarkerAttrs, markerPoint, MARKER_NAMES, parseSketch, ROUTE_LINE_STYLES, type MapPoint, type RouteLineStyle } from "../mapMarkers";
import { AtlasCanvas } from "./AtlasCanvas";
import {
  isPresetUnlocked,
  isSettingUnlocked,
  normalizeAtlasEntitlements,
  packIdForPreset,
  type AtlasEntitlements,
} from "./atlasPacks";
import { lightingMoodOf, parseParentGeoContext, sampleParentGeoAttrs, suggestChildStyle, worldSettingOf } from "./mapModel";
import {
  newSeed, PRESETS, presetOf, readFeatures, readLayers, styleOf, stylesForPreset,
  worldClimateOf, worldSeaLevelOf, worldThemeOf,
  type AtlasBase, type Preset,
} from "./presets";
import { roundAxis, timelineEvents } from "../storyMapMarkers";
import { centroidOfPoints, characterTrail, onionSkin, resolveMarkerAtTime, type TemporalDraft } from "./temporal";
import { TemporalBar } from "./TemporalBar";

import { type Geometry, type Tool } from "./atlasSurfaceTypes";
import { AtlasMarks } from "./AtlasMarks";
import { useAtlasGestures } from "./useAtlasGestures";
import {
  applySculptOps, BUILDER_TOOLS_BY_PRESET, createSculptHistory, getBuilderToolDef, nextOpId,
  parseSculptOps, pushSculptSnapshot, redoSculptHistory, sampleBiomeAt, serializeSculptOps,
  snapVertexToGeography, undoSculptHistory,
  type BuilderToolDef, type SculptBrush, type SculptHistory, type SculptOp,
} from "./worldSculpt";
import { isProceduralOpId } from "./atlasPresetExtract";
import { type StampKind } from "./worldStamps";
import { AtlasAssetBrowser, AtlasInspectorPanel, AtlasToolRail, type EditMode } from "./AtlasWorkstationPanels";
import { getAllTier3VariantsForBrush } from "./tier3BrushMap";
import type { WorldSimulation } from "./worldSimTypes";
import { getCachedWorldSim, requestWorldSim } from "./worldWorkerClient";
import type { WorldStyle } from "./presets";
import type { AtlasViewMode } from "./atlas3dMath";

const Atlas3DCanvas = lazy(() => import("./Atlas3DCanvas"));

export function AtlasSurface({ map, maps, playhead, playbackEpoch, onPlayhead, temporalDraft, onDraft }: {
  map: EntityRow; maps: EntityRow[]; playhead: number; playbackEpoch: number; onPlayhead: (t: number) => void;
  temporalDraft: TemporalDraft | null; onDraft: Dispatch<SetStateAction<TemporalDraft | null>>;
}) {
  const desk = useDesk();
  const stage = useRef<HTMLDivElement>(null);
  const worldRef = useRef<HTMLDivElement>(null);
  const viewport = useRef<HTMLDivElement>(null);
  const stageRectRef = useRef<DOMRect | null>(null);
  const frame = useCanvasFrame({
    min: 1,
    max: 4,
    step: 0.25,
    bounds: () => viewport.current?.getBoundingClientRect() ?? null,
    worldRef,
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
  const [unlockModal, setUnlockModal] = useState<{ packId: string; onAfter?: (next: AtlasEntitlements) => void } | null>(null);
  const [pendingWipe, setPendingWipe] = useState<PendingSculptWipe | null>(null);
  const [mobileSheet, setMobileSheet] = useState<"assets" | "props">("assets");
  const [warn3dOpen, setWarn3dOpen] = useState(false);
  const [bookGutterPreview, setBookGutterPreview] = useState(false);
  const [readerPreview, setReaderPreview] = useState(false);
  const storyChapters = useMemo(() => flattenStoryChapters(desk.payload.tree), [desk.payload.tree]);
  const [previewChapter, setPreviewChapter] = useState<number>(() => Math.max(1, storyChapters.length));
  const checklistKey = `hw:atlas:checklistDismissed:${desk.payload.story.id}`;
  const [checklistDismissed, setChecklistDismissed] = useState<boolean>(() => {
    try { return window.localStorage.getItem(checklistKey) === "1"; } catch { return false; }
  });
  const activeTouchesRef = useRef<Set<number>>(new Set());
  const pinchActiveRef = useRef(false);
  const [submapMenu, setSubmapMenu] = useState<{ left: number; top: number; xPct: number; yPct: number } | null>(null);
  const rightClickRef = useRef<{ x: number; y: number; moved: boolean } | null>(null);
  const savedSculptOps = useMemo(() => parseSculptOps(map.attrs.sculpt_ops), [map.attrs.sculpt_ops]);
  const [sculptOps, setSculptOps] = useState<SculptOp[]>(savedSculptOps);
  const [sculptHistory, setSculptHistory] = useState<SculptHistory>(() => createSculptHistory(savedSculptOps));
  const sculptHistoryRef = useRef<SculptHistory>(sculptHistory);
  const noopSetSculptRedo = useCallback<Dispatch<SetStateAction<SculptOp[][]>>>(() => {}, []);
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
  const mapRef = useRef(map);
  const pendingMapPatchRef = useRef<Record<string, string> | null>(null);
  const saveQueueRef = useRef<Array<{ action: () => Promise<unknown>; resolve: () => void }>>([]);
  const selfSculptAcksRef = useRef<Map<string, number>>(new Map());
  const syncedMapIdRef = useRef(map.id);
  const syncedSculptRawRef = useRef(serializeSculptOps(savedSculptOps));

  useEffect(() => {
    mapRef.current = map;
    sculptOpsRef.current = sculptOps;
    sculptHistoryRef.current = sculptHistory;
  });

  const resetLocalSculpt = (ops: SculptOp[]) => {
    const fresh = createSculptHistory(ops);
    sculptHistoryRef.current = fresh;
    sculptOpsRef.current = ops;
    setSculptHistory(fresh);
    setSculptOps(ops);
    setSelectedOpId(null);
    setHoveredOpId(null);
  };

  useEffect(() => {
    const canonical = serializeSculptOps(savedSculptOps);
    if (syncedMapIdRef.current !== map.id) {
      syncedMapIdRef.current = map.id;
      syncedSculptRawRef.current = canonical;
      selfSculptAcksRef.current.clear();
      pendingMapPatchRef.current = null;
      resetLocalSculpt(savedSculptOps);
      return;
    }
    if (canonical === syncedSculptRawRef.current) return;
    syncedSculptRawRef.current = canonical;
    const ackCount = selfSculptAcksRef.current.get(canonical) ?? 0;
    if (ackCount > 0) {
      if (ackCount <= 1) selfSculptAcksRef.current.delete(canonical);
      else selfSculptAcksRef.current.set(canonical, ackCount - 1);
      return;
    }
    if (pendingMapPatchRef.current?.sculpt_ops !== undefined || canonical === serializeSculptOps(sculptHistoryRef.current.present) || canonical === serializeSculptOps(sculptOpsRef.current)) return;
    resetLocalSculpt(savedSculptOps);
  }, [map.id, savedSculptOps]);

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
  const rawMapWidthKm = Number(map.attrs.scale_km || map.attrs.width_km);
  const mapWidthKm = Number.isFinite(rawMapWidthKm) && rawMapWidthKm > 0 ? Math.max(0.01, rawMapWidthKm) : 1000;
  const layers = useMemo(() => readLayers(map.attrs.layers, preset), [map.attrs.layers, preset]);
  const features = useMemo(() => readFeatures(map.attrs.features), [map.attrs.features]);
  const image = map.media_url || map.attrs.image_url;
  const sketches = useMemo(() => parseSketch(map.attrs.sketch), [map.attrs.sketch]);
  const breadcrumb = useMemo(() => mapBreadcrumb(maps, map), [maps, map]);
  const mapMarkers = useMemo(
    () => entities.filter((row) => row.entity_type === "map_marker" && row.parent_id === map.id)
      .map((row) => ({ row, place: locationForPin(links, entities, row.id) })),
    [entities, links, map.id],
  );
  const entitiesById = useMemo(() => new Map(entities.map((e) => [e.id, e])), [entities]);
  const orderByChapterId = useMemo(
    () => new Map(storyChapters.map((ch) => [ch.id, ch.order])),
    [storyChapters],
  );
  const effectivePreviewCh = Math.min(Math.max(1, storyChapters.length), Math.max(1, previewChapter));
  const markers = useMemo(
    () => mapMarkers.map(({ row, place }) => {
      if (readerPreview) {
        const revealed = isMarkerRevealedAtChapter(
          row,
          effectivePreviewCh,
          storyChapters.length,
          orderByChapterId,
          links,
          entitiesById,
        );
        const previewT = storyChapters.length > 0 ? Math.round((effectivePreviewCh / storyChapters.length) * 1000) / 10 : 0;
        const state = resolveMarkerAtTime(row, previewT, false);
        const name = state.label || row.name || place?.name || MARKER_NAMES[state.kind];
        return { row, point: state, name, shown: revealed && state.visible };
      }
      const state = temporal ? resolveMarkerAtTime(row, playhead, true, temporalDraft?.id === row.id ? temporalDraft.frame : undefined) : null;
      const point = state ?? markerPoint(row);
      const name = (state ? state.label : row.attrs.label) || row.name || place?.name || MARKER_NAMES[point.kind];
      return { row, point, name, shown: state?.visible ?? true };
    }),
    [mapMarkers, readerPreview, effectivePreviewCh, storyChapters.length, orderByChapterId, links, entitiesById, temporal, playhead, temporalDraft],
  );
  const visibleMarkerCount = useMemo(() => markers.filter((m) => m.shown).length, [markers]);
  const readerVisible = map.attrs.reader_visible === "1";
  const events = useMemo(() => temporal ? timelineEvents(entities) : [], [temporal, entities]);
  const ghosts = useMemo(() => temporal && compare !== null ? onionSkin(mapMarkers.map(({ row }) => row), compare) : [], [temporal, compare, mapMarkers]);
  const stops = useMemo(() => temporal && character
    ? characterTrail(character, mapMarkers.flatMap(({ row, place }) => place ? [{ row, locationId: place.id }] : []), events, links, 100)
    : [], [temporal, character, mapMarkers, events, links]);
  const trail = useMemo(() => stops.filter(({ t }) => t <= playhead), [stops, playhead]);
  const trailNumbers = useMemo(() => {
    const mapNums = new Map<string, string[]>();
    trail.forEach(({ x, y }, i) => {
      const key = `${x},${y}`;
      const numbers = mapNums.get(key) ?? [];
      numbers.push(String(i + 1));
      mapNums.set(key, numbers);
    });
    return mapNums;
  }, [trail]);
  const pathTool = tool === "region" || tool === "route";
  const minimum = tool === "region" ? 3 : 2;
  const preview = useMemo(
    () => (trace.length ? trace : hover && vertices.length ? [...vertices, hover] : vertices),
    [trace, hover, vertices],
  );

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
    runAtlasWheelAction(event, rect, {
      sculptMode, canEditMap, editMode, selectedOp, updateSelectedOp,
      setSculptRotation, setSculptRadius, setPreviewOp, zoomBy,
    });
  });

  useEffect(() => {
    stageRectRef.current = null;
  }, [frame.scale, frame.origin]);

  useEffect(() => {
    const el = viewport.current;
    if (!el) return;
    const onWheel = (event: WheelEvent) => {
      stageRectRef.current = null;
      wheelActionEvent(event, el.getBoundingClientRect());
    };
    const resize = new ResizeObserver(() => {
      stageRectRef.current = null;
      reclamp();
    });
    resize.observe(el);
    el.addEventListener("wheel", onWheel, { passive: false });
    return () => {
      resize.disconnect();
      el.removeEventListener("wheel", onWheel);
    };
  }, [reclamp]);

  // Global creative-app keybinds while in Map Edit mode (Ctrl+Z/Y/C/X/V/D, Del, Q/E/R, [/], Space pan, Esc)
  const handleEditKeyDown = useEffectEvent((event: KeyboardEvent) => {
    runAtlasEditKeyDown(event, {
      sculptMode, canEditMap, viewMode, editMode, selectedOp, selectedOpId,
      spaceHeldRef, setSpacePanning, clipboardOpRef, lastCursorNormRef,
      sculptOpsRef, activePathRef, roomAnchorRef, undoSculpt, redoSculpt,
      deleteOpById, duplicateSelectedOp, snapCoord, setEditMode, setSelectedOpId,
      setPreviewOp, setSculptRotation, setSculptRadius, commitOps, updateSelectedOp,
    });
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

  function recordSelfSculptAck(serialized: string) {
    const cur = selfSculptAcksRef.current.get(serialized) ?? 0;
    selfSculptAcksRef.current.set(serialized, cur + 1);
  }

  async function flushSaves() {
    if (saving.current) return;
    saving.current = true;
    setBusy(true);
    try {
      while (pendingMapPatchRef.current || saveQueueRef.current.length > 0) {
        if (pendingMapPatchRef.current) {
          const patch = pendingMapPatchRef.current;
          pendingMapPatchRef.current = null;
          if (patch.sculpt_ops !== undefined) recordSelfSculptAck(patch.sculpt_ops);
          const curMap = mapRef.current;
          const saved = await desk.saveEntity({ ...curMap, attrs: { ...curMap.attrs, ...patch } }, false);
          if (!saved) throw new Error("Map could not be saved.");
          mapRef.current = saved;
        } else {
          const job = saveQueueRef.current.shift();
          if (job) {
            try { await job.action(); } finally { job.resolve(); }
          }
        }
      }
    } catch (error) {
      desk.fail(error);
    } finally {
      saving.current = false;
      setBusy(false);
    }
  }

  function persist(action: () => Promise<unknown>): Promise<void> {
    return new Promise((resolve) => {
      saveQueueRef.current.push({ action, resolve });
      void flushSaves();
    });
  }

  async function saveMap(attrs: Record<string, string>, mediaId = mapRef.current.media_id) {
    if (attrs.sculpt_ops !== undefined) recordSelfSculptAck(attrs.sculpt_ops);
    const curMap = mapRef.current;
    const saved = await desk.saveEntity({ ...curMap, media_id: mediaId, attrs: { ...curMap.attrs, ...attrs } }, false);
    if (!saved) throw new Error("Map could not be saved.");
    mapRef.current = saved;
    return saved;
  }

  function editMap(attrs: Record<string, string>) {
    pendingMapPatchRef.current = { ...(pendingMapPatchRef.current ?? {}), ...attrs };
    void flushSaves();
  }

  function mapNormCoords(event: React.MouseEvent, forceRefresh = false): { x: number; y: number } | null {
    const el = stage.current;
    if (!el) return null;
    let rect = forceRefresh ? null : stageRectRef.current;
    if (!rect || !rect.width || !rect.height) {
      rect = el.getBoundingClientRect();
      stageRectRef.current = rect;
    }
    if (!rect.width || !rect.height) return null;
    const x = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    const y = Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
    return { x, y };
  }

  const workerBaseSimRef = useRef<{ key: string; sim: WorldSimulation } | null>(null);
  const liveWorldSimCacheRef = useRef<{ key: string; sim: WorldSimulation } | null>(null);
  const [workerWorldSim, setWorkerWorldSim] = useState<{ key: string; sim: WorldSimulation } | null>(null);

  useEffect(() => {
    if (preset !== "world") return;
    const ws = (mapStyle || "continents") as WorldStyle;
    const baseKey = `${seed}|${ws}|${worldClimate}|${worldSeaLevel}`;
    const cached = getCachedWorldSim(seed, ws, worldClimate, worldSeaLevel);
    if (cached) {
      workerBaseSimRef.current = { key: baseKey, sim: cached };
      queueMicrotask(() => setWorkerWorldSim((p) => (p?.key === baseKey && p.sim === cached ? p : { key: baseKey, sim: cached })));
      return;
    }
    let cancelled = false;
    void requestWorldSim(seed, ws, worldClimate, worldSeaLevel).then((sim) => {
      if (!cancelled && sim) { workerBaseSimRef.current = { key: baseKey, sim }; setWorkerWorldSim({ key: baseKey, sim }); }
    });
    return () => { cancelled = true; };
  }, [preset, seed, mapStyle, worldClimate, worldSeaLevel]);

  const worldSimKey = `${seed}|${mapStyle || "continents"}|${worldClimate}|${worldSeaLevel}`;
  const liveWorldSim = useMemo(() => (
    preset === "world" && workerWorldSim?.key === worldSimKey
      ? (sculptOps.length ? applySculptOps(workerWorldSim.sim, sculptOps) : workerWorldSim.sim)
      : null
  ), [preset, workerWorldSim, worldSimKey, sculptOps]);

  function getCachedLiveWorldSim(): WorldSimulation | null {
    const ws = (mapStyle || "continents") as WorldStyle;
    const baseKey = `${seed}|${ws}|${worldClimate}|${worldSeaLevel}`;
    const baseSim =
      (workerBaseSimRef.current?.key === baseKey ? workerBaseSimRef.current.sim : undefined) ??
      getCachedWorldSim(seed, ws, worldClimate, worldSeaLevel);
    if (!baseSim) return null;
    const ops = sculptOpsRef.current;
    const fullKey = `${baseKey}|${ops.length}|${ops.length ? (ops[ops.length - 1].id ?? ops[ops.length - 1].x) : ""}`;
    if (liveWorldSimCacheRef.current?.key === fullKey) return liveWorldSimCacheRef.current.sim;
    const liveSim = ops.length ? applySculptOps(baseSim, ops) : baseSim;
    liveWorldSimCacheRef.current = { key: fullKey, sim: liveSim };
    return liveSim;
  }

  async function pickTerrainAt(x: number, y: number) {
    let liveSim = getCachedLiveWorldSim();
    if (!liveSim) {
      const ws = (mapStyle || "continents") as WorldStyle;
      const baseSim = await requestWorldSim(seed, ws, worldClimate, worldSeaLevel);
      if (!baseSim) { setSculptPicking(false); return; }
      const ops = sculptOpsRef.current;
      liveSim = ops.length ? applySculptOps(baseSim, ops) : baseSim;
    }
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
    const nextSerialized = serializeSculptOps(next);
    const prevSerialized = serializeSculptOps(sculptHistoryRef.current.present);
    if (nextSerialized === prevSerialized) {
      sculptOpsRef.current = next;
      setSculptOps(next);
      return;
    }
    const nextHist = pushSculptSnapshot(sculptHistoryRef.current, next);
    if (!clearRedo && nextHist.future.length === 0) {
      // Any new edit clears future redo entries to keep snapshot history consistent.
    }
    sculptHistoryRef.current = nextHist;
    sculptOpsRef.current = next;
    setSculptHistory(nextHist);
    setSculptOps(next);
    editMap({ sculpt_ops: nextSerialized });
  }

  function resetSculptHistoryNow(attrs: Record<string, string>) {
    const fresh = createSculptHistory([]);
    sculptHistoryRef.current = fresh;
    sculptOpsRef.current = [];
    setSculptHistory(fresh);
    setSculptOps([]);
    setSelectedOpId(null);
    editMap({ ...attrs, sculpt_ops: "" });
  }

  function guardSculptWipe(title: string, body: string, actionLabel: string, run: () => void) {
    if (sculptOpsRef.current.length > 0) {
      setPendingWipe({ title, body, actionLabel, run });
      return;
    }
    run();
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
    const explicitGid = id.startsWith("gid:") ? id.slice(4) : null;
    const targetGid = explicitGid ?? sculptOpsRef.current.find((o) => o.id === id)?.gid;
    const dropGroup = Boolean(explicitGid || (targetGid && sculptOpsRef.current.some((o) => o.gid === targetGid && o.id !== id && o.k !== "clear_zone")));
    const next = dropGroup
      ? sculptOpsRef.current.filter((o) => o.gid !== targetGid || o.k === "clear_zone")
      : sculptOpsRef.current.filter((o) => o.id !== id);
    if (selectedOpId && !next.some((o) => o.id === selectedOpId)) setSelectedOpId(null);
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

  async function createSubmapAt(nextPreset: Preset, xPct: number, yPct: number, activeEntitlements = entitlements) {
    setSubmapMenu(null);
    if (!isPresetUnlocked(activeEntitlements, nextPreset)) {
      const pid = packIdForPreset(nextPreset);
      if (pid) {
        setUnlockModal({ packId: pid, onAfter: (next) => void createSubmapAt(nextPreset, xPct, yPct, next) });
        return;
      }
    }
    const childSetting = isSettingUnlocked(activeEntitlements, mapSetting) ? mapSetting : "fantasy";
    const presetLabel = PRESETS.find((p) => p.id === nextPreset)?.name || "Submap";
    let parentSim = preset === "world" ? getCachedLiveWorldSim() : null;
    if (preset === "world" && !parentSim) {
      const base = await requestWorldSim(seed, (mapStyle || "continents") as WorldStyle, worldClimate, worldSeaLevel);
      if (base) parentSim = sculptOpsRef.current.length ? applySculptOps(base, sculptOpsRef.current) : base;
    }
    const geoAttrs = sampleParentGeoAttrs(map, xPct, yPct, parentSim);
    const suggestedStyle = suggestChildStyle(nextPreset, parseParentGeoContext(geoAttrs));
    await persist(async () => {
      const portalPin = await desk.saveEntity({
        entity_type: "map_marker", parent_id: map.id, name: presetLabel, summary: "",
        attrs: mapMarkerAttrs({ kind: "pin", x: xPct, y: yPct, swatch: "accent", label: presetLabel, onTimeline: true }),
      }, true);
      if (!portalPin) throw new Error("Submap pin could not be saved.");
      if (nextPreset === "image") { desk.patch({ atlasDraft: { parentId: map.id, portalId: portalPin.id } }); return; }
      const childMap = await desk.saveEntity({
        entity_type: "map", parent_id: map.id, media_id: 0, name: presetLabel,
        attrs: {
          base: "sketch", preset: nextPreset, seed: newSeed(), temporal_enabled: "0", portal_id: String(portalPin.id),
          ...geoAttrs, ...(suggestedStyle ? { map_style: suggestedStyle } : {}), map_setting: childSetting,
        },
      }, false);
      if (childMap) { desk.patch({ atlasDraft: null }); desk.openRecord("map", childMap.id, childMap); }
    });
  }

  function buildPointerCtx(): AtlasSculptPointerCtx {
    return {
      preset, sculptMode, activeToolKind, canEditMap, editMode, effectiveBrush, activeDef,
      sculptRadius, sculptRotation, sculptStamp, sculptPicking, activeVariant,
      activeVariantsCount: activeVariants.length, autoCycleVariants, previewOp, hoveredOpId, frame,
      sculptOpsRef, canvasOpsRef, sculptingRef, lastSculptPt, lastCursorNormRef, activeStrokeGidRef,
      activePathRef, roomAnchorRef, dragObjRef, sculptRafRef, pointerRafRef, pendingPreviewRef,
      pendingHoverRef, pendingDragOpsRef, mapNormCoords, snapCoord, pickTerrainAt, applyAreaBrushAt,
      materializeProceduralOp, commitOps, schedulePointerFlush, setSculptOps,
      setSculptRedo: noopSetSculptRedo, setSelectedOpId, setPreviewOp, setIsSculpting,
      setSelectedVariantIdx, startPanDrag: (x, y) => { panDragRef.current = { x, y }; },
    };
  }

  function onViewportPointerDown(event: React.PointerEvent<HTMLDivElement>) {
    if (submapMenu) setSubmapMenu(null);
    if (event.pointerType === "touch") {
      activeTouchesRef.current.add(event.pointerId);
      if (activeTouchesRef.current.size >= 2 || readerPreview) {
        pinchActiveRef.current = true;
        frame.onPointerDown(event);
        return;
      }
      if (tool === "select" && !sculptMode) {
        frame.onPointerDown(event);
        return;
      }
    }
    if (readerPreview) {
      if (event.button === 0) frame.onPointerDown(event);
      return;
    }
    if (event.button === 2) {
      rightClickRef.current = { x: event.clientX, y: event.clientY, moved: false };
    }
    if (event.button === 1 || event.button === 2 || (event.button === 0 && spaceHeldRef.current)) {
      event.preventDefault();
      event.currentTarget.setPointerCapture(event.pointerId);
      frame.invalidateBounds();
      panDragRef.current = { x: event.clientX, y: event.clientY };
      return;
    }
    if (sculptMode && activeToolKind === "builder" && canEditMap && event.button === 0) {
      if (editMode === "select_obj" && (event.target as Element | null)?.closest(".atlas-mark, .atlas-pin, .pin, .atlas-vertex-handle, .atlas-vertex-mid")) {
        start(event);
        return;
      }
      handleBuilderPointerDown(event, buildPointerCtx());
      return;
    }
    start(event);
  }

  const temporalVertexRef = useRef<{ pointerId: number; marker: EntityRow; points: MapPoint[]; idx: number; moved: boolean } | null>(null);
  function commitTemporalRegion(marker: EntityRow, points: MapPoint[]) {
    const [x, y] = centroidOfPoints(points);
    onDraft((p) => ({ id: marker.id, frame: { ...(p?.id === marker.id && p.frame.t === playhead ? p.frame : {}), t: playhead, x, y, points } }));
  }
  function onTemporalStartVertex(event: React.PointerEvent, marker: EntityRow, idx: number) {
    if (!temporal) { startVertex(event, marker, idx); return; }
    const pt = markers.find(({ row }) => row.id === marker.id)?.point;
    if (!event.isPrimary || event.button !== 0 || saving.current || tool !== "select" || pt?.kind !== "region") return;
    event.stopPropagation(); setPlaying(false); viewport.current?.setPointerCapture(event.pointerId);
    temporalVertexRef.current = { pointerId: event.pointerId, marker, points: pt.points, idx, moved: false };
  }
  function onTemporalInsertVertex(event: React.PointerEvent, marker: EntityRow, afterIndex: number, midPoint: MapPoint) {
    if (!temporal) { insertVertex(event, marker, afterIndex, midPoint); return; }
    const pt = markers.find(({ row }) => row.id === marker.id)?.point;
    if (!event.isPrimary || event.button !== 0 || saving.current || tool !== "select" || pt?.kind !== "region" || pt.points.length >= 200) return;
    event.stopPropagation(); setPlaying(false);
    const points = [...pt.points.slice(0, afterIndex + 1), midPoint, ...pt.points.slice(afterIndex + 1)];
    const [x, y] = centroidOfPoints(points);
    viewport.current?.setPointerCapture(event.pointerId); setLive({ id: marker.id, geometry: { x, y, points } });
    temporalVertexRef.current = { pointerId: event.pointerId, marker, points, idx: afterIndex + 1, moved: true };
  }
  function onTemporalRemoveVertex(marker: EntityRow, idx: number) {
    if (!temporal) { removeVertex(marker, idx); return; }
    const pt = markers.find(({ row }) => row.id === marker.id)?.point;
    if (pt?.kind === "region" && pt.points.length > 3) commitTemporalRegion(marker, pt.points.filter((_, i) => i !== idx));
  }

  function onViewportPointerMove(event: React.PointerEvent<HTMLDivElement>) {
    const tv = temporalVertexRef.current;
    if (tv && tv.pointerId === event.pointerId) {
      const norm = mapNormCoords(event);
      if (norm) {
        const pt: MapPoint = [Math.round(norm.x * 1000) / 10, Math.round(norm.y * 1000) / 10];
        tv.points = tv.points.map((p, i) => (i === tv.idx ? pt : p)); tv.moved = true;
        const [x, y] = centroidOfPoints(tv.points); setLive({ id: tv.marker.id, geometry: { x, y, points: tv.points } });
      }
      return;
    }
    if (pinchActiveRef.current || readerPreview || (event.pointerType === "touch" && tool === "select" && !sculptMode)) {
      frame.onPointerMove(event);
      return;
    }
    if (panDragRef.current) {
      const dx = event.clientX - panDragRef.current.x;
      const dy = event.clientY - panDragRef.current.y;
      if (rightClickRef.current && Math.hypot(event.clientX - rightClickRef.current.x, event.clientY - rightClickRef.current.y) > 5) {
        rightClickRef.current.moved = true;
      }
      panDragRef.current = { x: event.clientX, y: event.clientY };
      frame.panBy(dx, dy);
      return;
    }
    if (sculptMode && activeToolKind === "builder" && canEditMap) {
      handleBuilderPointerMove(event, buildPointerCtx());
      return;
    }
    move(event);
  }

  function onViewportPointerUp(event: React.PointerEvent<HTMLDivElement>) {
    const tv = temporalVertexRef.current;
    if (tv && tv.pointerId === event.pointerId) {
      temporalVertexRef.current = null; setLive(null);
      if (tv.moved && event.type !== "pointercancel" && event.type !== "lostpointercapture") commitTemporalRegion(tv.marker, tv.points);
      return;
    }
    if (event.pointerType === "touch") {
      activeTouchesRef.current.delete(event.pointerId);
      if (pinchActiveRef.current || readerPreview || (tool === "select" && !sculptMode)) {
        frame.onPointerUp(event);
        if (activeTouchesRef.current.size === 0) pinchActiveRef.current = false;
        return;
      }
    }
    if (readerPreview) {
      frame.onPointerUp(event);
      return;
    }
    if (panDragRef.current) {
      panDragRef.current = null;
      frame.commitPan();
      stageRectRef.current = null;
      return;
    }
    if (sculptingRef.current) {
      handleBuilderPointerUp(buildPointerCtx());
      return;
    }
    end(event);
  }

  function undoSculpt() {
    const nextHist = undoSculptHistory(sculptHistoryRef.current);
    if (nextHist === sculptHistoryRef.current) return;
    sculptHistoryRef.current = nextHist;
    sculptOpsRef.current = nextHist.present;
    setSculptHistory(nextHist);
    setSculptOps(nextHist.present);
    if (selectedOpId && !nextHist.present.some((o) => o.id === selectedOpId)) setSelectedOpId(null);
    editMap({ sculpt_ops: serializeSculptOps(nextHist.present) });
  }

  function redoSculpt() {
    const nextHist = redoSculptHistory(sculptHistoryRef.current);
    if (nextHist === sculptHistoryRef.current) return;
    sculptHistoryRef.current = nextHist;
    sculptOpsRef.current = nextHist.present;
    setSculptHistory(nextHist);
    setSculptOps(nextHist.present);
    editMap({ sculpt_ops: serializeSculptOps(nextHist.present) });
  }

  function resetSculpt() {
    if (!sculptOpsRef.current.length) return;
    setSelectedOpId(null);
    commitOps([]);
  }

  function choosePreset(next: AtlasBase) {
    if (next === "image" && !image) { file.current?.click(); return; }
    guardSculptWipe(
      "Change map type?",
      "Switching map type clears your current sculpted edits.",
      "Change map type",
      () => {
        const defaultNames = new Set([
          "", "New Map", "City & Transit", "Cavern & Dungeon", "Star Sector", "Metro & Transit",
          ...PRESETS.map((p) => p.name),
        ]);
        const nextLabel = PRESETS.find((p) => p.id === next)?.name;
        const curMap = mapRef.current;
        const nextName = nextLabel && defaultNames.has((curMap.name || "").trim()) ? nextLabel : curMap.name;
        const nextStyle = stylesForPreset(next)[0]?.[0] ?? "";
        const fresh = createSculptHistory([]);
        sculptHistoryRef.current = fresh;
        sculptOpsRef.current = [];
        setSculptHistory(fresh);
        setSculptOps([]);
        setSelectedOpId(null);
        void persist(async () => {
          recordSelfSculptAck("");
          const latest = mapRef.current;
          const saved = await desk.saveEntity({
            ...latest, name: nextName,
            attrs: { ...latest.attrs, preset: next, seed, base: next === "image" ? "image" : "sketch", map_style: nextStyle, sculpt_ops: "" },
          }, false);
          if (!saved) throw new Error("Map could not be saved.");
          mapRef.current = saved;
        });
      },
    );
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
    snapPoint: preset === "world" && snapBorders
      ? (pt) => {
          const sim = getCachedLiveWorldSim();
          return sim ? snapVertexToGeography(sim, pt[0], pt[1]) : pt;
        }
      : undefined,
  });

  const visible = useCallback((id: keyof typeof layers) => layers[id].visible && layers[id].opacity > 0, [layers]);
  const pins3D = useMemo(
    () => markers.filter((m) => m.shown && m.point.kind === "pin")
      .map((m) => ({ id: m.row.id, name: m.name, x: m.point.x, y: m.point.y, selected: desk.entityId === m.row.id })),
    [markers, desk.entityId],
  );
  const onSelectPin3D = useCallback((id: number) => {
    if (temporal) setPlayingEpoch(null);
    desk.openRecord("map_marker", id);
  }, [temporal, desk]);

  const panelHandlersRef = useRef({ pickEditMode, pickBrushDef, resetDraft, deleteOpById, updateSelectedOp, duplicateSelectedOp, undoSculpt, redoSculpt, startBlankMap, resetSculpt, selectedOpId });
  panelHandlersRef.current = { pickEditMode, pickBrushDef, resetDraft, deleteOpById, updateSelectedOp, duplicateSelectedOp, undoSculpt, redoSculpt, startBlankMap, resetSculpt, selectedOpId };
  const onSelectEditModeCb = useCallback((m: EditMode) => { setPanelsOpen(true); panelHandlersRef.current.pickEditMode(m); }, []);
  const onSelectAtlasToolCb = useCallback((t: Tool) => { setActiveToolKind("atlas"); setPreviewOp(null); setHoveredOpId(null); setTool(t); panelHandlersRef.current.resetDraft(); }, []);
  const onPickBrushCb = useCallback((def: BuilderToolDef) => { setSelectedVariantIdx(0); panelHandlersRef.current.pickBrushDef(def); }, []);
  const onDeleteOpCb = useCallback((id: string) => panelHandlersRef.current.deleteOpById(id), []);
  const onUpdateSelectedCb = useCallback((patch: Partial<SculptOp>) => panelHandlersRef.current.updateSelectedOp(patch), []);
  const onDuplicateSelectedCb = useCallback(() => panelHandlersRef.current.duplicateSelectedOp(), []);
  const onDeleteSelectedCb = useCallback(() => { const id = panelHandlersRef.current.selectedOpId; if (id) panelHandlersRef.current.deleteOpById(id); }, []);
  const onUndoCb = useCallback(() => panelHandlersRef.current.undoSculpt(), []);
  const onRedoCb = useCallback(() => panelHandlersRef.current.redoSculpt(), []);
  const onStartBlankCb = useCallback(() => panelHandlersRef.current.startBlankMap(), []);
  const onResetSeedCb = useCallback(() => panelHandlersRef.current.resetSculpt(), []);
  return (
    <>
      <AtlasSurfaceBar
        mapId={map.id} maps={maps} breadcrumb={breadcrumb} preset={preset} busy={busy} viewMode={viewMode}
        canEditMap={canEditMap} sculptMode={sculptMode} studio={studio}
        readerVisible={readerVisible} readerPreview={readerPreview} fileRef={file}
        onOpenMap={(id) => desk.openRecord("map", id)}
        onNewSeed={() => guardSculptWipe(
          "Generate new seed?",
          "Generating a new seed replaces the base map and clears your sculpted edits.",
          "Generate new seed",
          () => resetSculptHistoryNow({ seed: newSeed() }),
        )}
        onSwitchViewMode={(mode) => { if (mode !== "2d" && viewMode === "2d" && preset !== "world" && preset !== "orbital" && preset !== "planet") { setWarn3dOpen(true); return; } setViewMode(mode); if (mode !== "2d") { setSculptMode(false); setList(false); } }}
        onToggleSculpt={() => { if (!sculptMode) { if (viewMode !== "2d") setViewMode("2d"); setActiveToolKind("builder"); setPanelsOpen(true); } setSculptMode(!sculptMode); setPreviewOp(null); setHoveredOpId(null); }}
        onToggleStudio={() => setStudio(!studio)}
        onToggleReaderVisible={() => editMap({ reader_visible: readerVisible ? "0" : "1" })}
        onToggleReaderPreview={() => {
          const next = !readerPreview;
          setReaderPreview(next);
          if (next) {
            setSculptMode(false);
            setTool("select");
            resetDraft();
          }
        }}
        onNewMap={() => desk.patch({ atlasDraft: {} })}
        onUploadFile={(uploaded) => { void persist(() => upload(uploaded)); }}
      />
      {readerPreview ? (
        <AtlasReaderPreviewBar
          chapters={storyChapters}
          previewChapter={effectivePreviewCh}
          visibleCount={visibleMarkerCount}
          totalCount={markers.length}
          readerVisible={readerVisible}
          onChangeChapter={setPreviewChapter}
          onShareWithReaders={() => editMap({ reader_visible: "1" })}
          onExit={() => setReaderPreview(false)}
        />
      ) : !checklistDismissed ? (
        <AtlasOnboardingChecklist
          markerCount={mapMarkers.length}
          readerVisible={readerVisible}
          onShareWithReaders={() => editMap({ reader_visible: "1" })}
          onDismiss={() => {
            setChecklistDismissed(true);
            try { window.localStorage.setItem(checklistKey, "1"); } catch { /* ignore storage errors */ }
          }}
        />
      ) : null}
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
          <QuietBoundary fallback={<div className="atlas-3d-fallback"><p>3D view could not be loaded.</p><button type="button" className="btn sm" onClick={() => setViewMode("2d")}>Return to 2D</button></div>}>
            <Suspense fallback={<div className="atlas-3d-loading">Loading 3D view…</div>}>
              <Atlas3DCanvas
                viewMode={viewMode} preset={preset} seed={seed} style={mapStyle} setting={mapSetting}
                lighting={lightingMood} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel}
                floor={Number(map.attrs.floor || 0)} layers={map.attrs.layers} features={map.attrs.features}
                sculptOps={sculptOps} imageUrl={image} pins={pins3D} onSelectPin={onSelectPin3D}
              />
            </Suspense>
          </QuietBoundary>
        </div> : <div className={`atlas-workstation${sculptMode && canEditMap && panelsOpen ? " has-panels" : ""}`} data-mobile-sheet={mobileSheet}>
          <AtlasToolRail
            canEditMap={canEditMap} sculptMode={sculptMode} activeToolKind={activeToolKind}
            editMode={editMode} tool={tool} panelsOpen={panelsOpen}
            onSelectEditMode={onSelectEditModeCb} onSelectAtlasTool={onSelectAtlasToolCb}
            onTogglePanels={() => setPanelsOpen((open) => !open)}
          />
          {canEditMap && sculptMode && panelsOpen ? (
            <AtlasAssetBrowser
              preset={preset} setting={mapSetting} entitlements={entitlements} editMode={editMode}
              activeBrush={effectiveBrush} activeVariantId={activeVariant?.id} autoCycleVariants={autoCycleVariants}
              sculptOps={canvasOps} selectedOpId={selectedOpId} onPickBrush={onPickBrushCb}
              onPickVariant={setSelectedVariantIdx} onToggleAutoCycle={setAutoCycleVariants}
              onSelectOp={setSelectedOpId} onDeleteOp={onDeleteOpCb}
              onRequestUnlock={(packId) => setUnlockModal({ packId })}
              onClosePanels={() => setPanelsOpen(false)} onSwitchMobileSheet={setMobileSheet}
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
            <div ref={worldRef} className="canvas-world" style={{ transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})` }}>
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
                  mapWidthKm={mapWidthKm} worldSim={liveWorldSim} isSpaceMap={mapSetting === "scifi" || preset === "orbital" || preset === "planet"}
                  start={start} startVertex={onTemporalStartVertex} insertVertex={onTemporalInsertVertex} removeVertex={onTemporalRemoveVertex} finish={finish} />
                {bookGutterPreview ? <div className="atlas-book-gutter-preview" aria-hidden="true" style={{ position: "absolute", top: 0, bottom: 0, left: "50%", width: "4.6%", transform: "translateX(-50%)", pointerEvents: "none", zIndex: 12, background: "color-mix(in srgb, var(--cbtn) 16%, transparent)", borderLeft: "1px dashed color-mix(in srgb, var(--cbtn) 65%, transparent)", borderRight: "1px dashed color-mix(in srgb, var(--cbtn) 65%, transparent)" }}><span style={{ position: "absolute", top: 0, bottom: 0, left: "50%", borderLeft: "1.5px dashed color-mix(in srgb, var(--cbtn) 88%, transparent)" }} /></div> : null}
              </div>
            </div>
            {submapMenu ? (
              <div className="atlas-submap-menu" role="menu" aria-label="Add submap here" style={{ left: `${submapMenu.left}px`, top: `${submapMenu.top}px` }} onPointerDown={(e) => e.stopPropagation()}>
                <div className="atlas-submap-menu__head">Add submap here</div>
                {PRESETS.map(({ id, name }) => {
                  const locked = !isPresetUnlocked(entitlements, id);
                  return (
                    <button key={id} type="button" role="menuitem" disabled={busy} onClick={() => void createSubmapAt(id, submapMenu.xPct, submapMenu.yPct)}>
                      <span>{name}</span>{locked ? <span className="hw-atlas-lock-badge">500 EMB</span> : null}
                    </button>
                  );
                })}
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
            <div className="atlas-scale"><span>0</span><span>{Math.max(1, Math.round((mapWidthKm * 0.1) / frame.scale)).toLocaleString()} km</span><i /></div>
          </> : null}
        </div>
        {canEditMap && sculptMode && panelsOpen ? (
          <AtlasInspectorPanel
            preset={preset} editMode={editMode} activeDef={activeDef} radius={sculptRadius}
            rotation={sculptRotation} snapGrid={snapGrid} sculptBiome={sculptBiome}
            sculptRaiseBiome={sculptRaiseBiome} sculptPicking={sculptPicking} sculptStamp={sculptStamp}
            selectedOp={selectedOp} canUndo={sculptHistory.past.length > 0}
            canRedo={sculptHistory.future.length > 0} hasOps={sculptOps.length > 0}
            onRadius={setSculptRadius} onRotation={setSculptRotation} onSnapGrid={setSnapGrid}
            onSculptBiome={setSculptBiome} onSculptRaiseBiome={setSculptRaiseBiome}
            onSculptPicking={setSculptPicking} onSculptStamp={setSculptStamp}
            onUpdateSelected={onUpdateSelectedCb} onDuplicateSelected={onDuplicateSelectedCb}
            onDeleteSelected={onDeleteSelectedCb} onUndo={onUndoCb} onRedo={onRedoCb}
            onStartBlank={onStartBlankCb} onResetSeed={onResetSeedCb}
            onClosePanels={() => setPanelsOpen(false)} onSwitchMobileSheet={setMobileSheet}
          />
        ) : null}
        </div>}
      <AtlasSurfaceStudioHost
        studio={studio} viewMode={viewMode} bookGutterPreview={bookGutterPreview} onBookGutterPreview={setBookGutterPreview} map={map} desk={desk} preset={preset} seed={seed} mapStyle={mapStyle} styleOptions={styleOptions}
        mapSetting={mapSetting} lightingMood={lightingMood} worldTheme={worldTheme} worldClimate={worldClimate}
        worldSeaLevel={worldSeaLevel} layers={layers} features={features} busy={busy} temporal={temporal} list={list}
        markers={markers} sketches={sketches} sculptOps={sculptOps} entitlements={entitlements} unlockModal={unlockModal}
        pendingWipe={pendingWipe} stageRef={stage} fileRef={file} editMap={editMap} choosePreset={choosePreset}
        onChangeStyle={(nextStyle) => guardSculptWipe(
          "Change map layout?",
          "Switching layout replaces the base map and clears your sculpted edits.",
          "Change layout",
          () => resetSculptHistoryNow({ map_style: nextStyle }),
        )}
        onDraft={onDraft} setPlaying={setPlaying} setCompare={setCompare}
        setList={setList} setEntitlements={setEntitlements} setUnlockModal={setUnlockModal} setPendingWipe={setPendingWipe}
      />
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
      <Atlas3DWarnModal open={warn3dOpen} onStay2D={() => setWarn3dOpen(false)} onContinue3D={() => { setWarn3dOpen(false); setViewMode("3d"); setSculptMode(false); setList(false); }} />
    </>
  );
}
