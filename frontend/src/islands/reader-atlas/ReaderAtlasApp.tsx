import {
  lazy,
  Suspense,
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import {
  requiredPixelGenresFor,
  setPixelAtlasQualityMode,
  upgradePixelAtlasToFull,
} from "../../sections/story-manager/views/atlas/atlasPixelAtlasLoader";
import { lightingMoodOf, worldSettingOf } from "../../sections/story-manager/views/atlas/mapModel";
import {
  presetOf,
  readLayers,
  styleOf,
  worldClimateOf,
  worldSeaLevelOf,
  worldThemeOf,
} from "../../sections/story-manager/views/atlas/presets";
import { parseSculptOps } from "../../sections/story-manager/views/atlas/sculptParse";
import { parseSketch } from "../../sections/story-manager/views/mapMarkers";
import { useCanvasFrame } from "../../shared/h3/useCanvasFrame";
import { ReaderAtlas3DHost } from "./ReaderAtlas3DHost";
import { ReaderAtlasDetail } from "./ReaderAtlasDetail";
import { ReaderAtlasMarks } from "./ReaderAtlasMarks";
import {
  buildReaderMapBreadcrumb,
  findPortalChildMap,
  searchReaderMarkers,
  type ReaderAtlasBootstrap,
  type ReaderAtlasMap,
  type ReaderAtlasMapAttrs,
  type ReaderAtlasMarker,
  type ReaderAtlasOpenIntent,
  type ReaderAtlasPayload,
  type ReaderMarkerKindFilter,
} from "./readerAtlasTypes";

export type {
  ReaderAtlasBootstrap,
  ReaderAtlasChapter,
  ReaderAtlasLocation,
  ReaderAtlasMap,
  ReaderAtlasMapAttrs,
  ReaderAtlasMarker,
  ReaderAtlasMarkerAttrs,
  ReaderAtlasOpenIntent,
  ReaderAtlasPayload,
} from "./readerAtlasTypes";

const LazyAtlasCanvas = lazy(() =>
  import("../../sections/story-manager/views/atlas/AtlasCanvas").then((m) => ({
    default: m.AtlasCanvas,
  })),
);

interface AjaxResponse {
  success: boolean;
  data?: ReaderAtlasPayload | { message?: string };
}

function toJsonString(value: unknown): string | undefined {
  if (typeof value === "string") return value;
  if (value && typeof value === "object") {
    try {
      return JSON.stringify(value);
    } catch {
      return undefined;
    }
  }
  return undefined;
}

function toStringRecord(attrs: ReaderAtlasMapAttrs | undefined): Record<string, string> {
  const out: Record<string, string> = {};
  if (!attrs) return out;
  for (const [k, v] of Object.entries(attrs)) {
    if (typeof v === "string") out[k] = v;
    else if (typeof v === "number" || typeof v === "boolean") out[k] = String(v);
  }
  return out;
}

function resolveInitialChapter(boot: ReaderAtlasBootstrap): number {
  const maxPub = boot.maxPublished;
  if (maxPub <= 0) return 0;
  const intent = boot.initialIntent;
  if (intent) {
    if (intent.spoilerSafe === false) return maxPub;
    if (intent.chapterOrder && intent.chapterOrder > 0) {
      return Math.min(maxPub, intent.chapterOrder);
    }
  }
  if (boot.readerProgress > 0) return Math.min(maxPub, boot.readerProgress);
  return 1;
}

export function ReaderAtlasApp({ boot }: { boot: ReaderAtlasBootstrap }) {
  const [selectedChapter, setSelectedChapter] = useState<number>(() => resolveInitialChapter(boot));
  const [payload, setPayload] = useState<ReaderAtlasPayload | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [refreshing, setRefreshing] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);
  const [activeMapId, setActiveMapId] = useState<number>(() => boot.initialIntent?.mapId ?? 0);
  const [selectedMarkerId, setSelectedMarkerId] = useState<number | null>(
    () => boot.initialIntent?.markerId ?? null,
  );
  const [pendingPinSlug, setPendingPinSlug] = useState<string>(
    () => boot.initialIntent?.pinSlug ?? "",
  );
  const [isDragging, setIsDragging] = useState<boolean>(false);
  const [viewMode, setViewMode] = useState<"2d" | "3d">("2d");
  const [searchQuery, setSearchQuery] = useState<string>("");
  const [kindFilter, setKindFilter] = useState<ReaderMarkerKindFilter>("all");

  const viewportRef = useRef<HTMLDivElement>(null);
  const worldRef = useRef<HTMLDivElement>(null);
  const hasLoadedRef = useRef<boolean>(false);
  const requestedMapRef = useRef<number>(boot.initialIntent?.mapId ?? 0);

  const frame = useCanvasFrame({
    min: 1,
    max: 4,
    step: 0.25,
    bounds: () => viewportRef.current?.getBoundingClientRect() ?? null,
    worldRef,
  });
  const { reclamp, zoomBy, fit, setScale, setOrigin, getScale } = frame;

  // Adaptive "auto" quality: desktop Reader Atlas loads crisp full-res sheets immediately,
  // while mobile viewports (<=900px), coarse pointers, and Save-Data load <500 KB mobile sheets.
  useEffect(() => {
    setPixelAtlasQualityMode("auto");
  }, []);

  const focusMarkerOnStage = useCallback(
    (marker: ReaderAtlasMarker) => {
      const vp = viewportRef.current;
      if (!vp) return;
      const rect = vp.getBoundingClientRect();
      if (!rect.width || !rect.height) return;
      const targetScale = Math.max(getScale(), 1.75);
      setScale(targetScale);
      const px = (marker.x / 100) * rect.width;
      const py = (marker.y / 100) * rect.height;
      setOrigin({
        x: rect.width * 0.5 - px * targetScale,
        y: rect.height * 0.5 - py * targetScale,
      });
    },
    [getScale, setScale, setOrigin],
  );

  // Honor live chapter embed clicks and inline [[map:pin-slug]] open requests.
  useEffect(() => {
    const onNavigate = (ev: Event) => {
      const detail = (ev as CustomEvent<ReaderAtlasOpenIntent | undefined>).detail;
      if (!detail) return;
      if (detail.mapId && detail.mapId > 0) {
        requestedMapRef.current = detail.mapId;
        setActiveMapId(detail.mapId);
        setViewMode("2d");
        fit();
      }
      if (detail.spoilerSafe === false) {
        const maxPub = payload?.max_published_chapter ?? boot.maxPublished;
        if (maxPub > 0) setSelectedChapter(maxPub);
      } else if (detail.chapterOrder && detail.chapterOrder > 0) {
        const maxPub = payload?.max_published_chapter ?? boot.maxPublished;
        setSelectedChapter(maxPub > 0 ? Math.min(maxPub, detail.chapterOrder) : detail.chapterOrder);
      }
      if (detail.markerId && detail.markerId > 0) {
        setSelectedMarkerId(detail.markerId);
        setPendingPinSlug("");
      } else if (detail.pinSlug) {
        setPendingPinSlug(detail.pinSlug.toLowerCase());
      }
    };
    window.addEventListener("hw:reader-atlas:navigate", onNavigate);
    return () => window.removeEventListener("hw:reader-atlas:navigate", onNavigate);
  }, [boot.maxPublished, fit, payload?.max_published_chapter]);

  const fetchAtlas = useCallback(
    async (maxChapter: number, signal: AbortSignal) => {
      if (hasLoadedRef.current) setRefreshing(true);
      else setLoading(true);
      setError(null);

      try {
        const params = new URLSearchParams({
          action: "hw_reader_atlas_payload",
          nonce: boot.nonce,
          story_id: String(boot.storyId),
          max_chapter: String(maxChapter),
        });
        const sep = boot.ajaxUrl.includes("?") ? "&" : "?";
        const response = await fetch(`${boot.ajaxUrl}${sep}${params.toString()}`, {
          method: "GET",
          credentials: "same-origin",
          signal,
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const json = (await response.json()) as AjaxResponse;
        if (!json.success || !json.data || !("maps" in json.data)) {
          throw new Error("Unable to load atlas.");
        }
        const nextPayload = json.data;
        hasLoadedRef.current = true;
        setPayload(nextPayload);
        setActiveMapId((prev) => {
          const wanted = requestedMapRef.current || prev;
          if (wanted && nextPayload.maps.some((m) => m.id === wanted)) return wanted;
          return nextPayload.maps[0]?.id ?? 0;
        });
      } catch (err) {
        if ((err as { name?: string })?.name === "AbortError") return;
        setError("Atlas unavailable right now.");
      } finally {
        if (!signal.aborted) {
          setLoading(false);
          setRefreshing(false);
        }
      }
    },
    [boot.ajaxUrl, boot.nonce, boot.storyId],
  );

  useEffect(() => {
    const controller = new AbortController();
    const delay = hasLoadedRef.current ? 140 : 0;
    const timer = window.setTimeout(() => {
      void fetchAtlas(selectedChapter, controller.signal);
    }, delay);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [fetchAtlas, selectedChapter]);

  // Resolve pending pinSlug deep-links once payload is loaded.
  useEffect(() => {
    if (!pendingPinSlug || !payload?.maps.length) return;
    for (const m of payload.maps) {
      const hit = m.markers.find(
        (mk) =>
          (mk.slug || "").toLowerCase() === pendingPinSlug ||
          String(mk.id) === pendingPinSlug,
      );
      if (hit) {
        requestedMapRef.current = m.id;
        queueMicrotask(() => {
          setActiveMapId(m.id);
          setSelectedMarkerId(hit.id);
          setPendingPinSlug("");
          window.requestAnimationFrame(() => focusMarkerOnStage(hit));
        });
        return;
      }
    }
    queueMicrotask(() => setPendingPinSlug(""));
  }, [pendingPinSlug, payload, focusMarkerOnStage]);

  useEffect(() => {
    const el = viewportRef.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    const observer = new ResizeObserver(() => reclamp());
    observer.observe(el);
    return () => observer.disconnect();
  }, [reclamp]);

  useEffect(() => {
    const el = viewportRef.current;
    if (!el) return;
    const onWheel = (event: WheelEvent) => {
      if (!event.ctrlKey && !event.metaKey) return;
      event.preventDefault();
      const rect = el.getBoundingClientRect();
      zoomBy(event.deltaY < 0 ? 1 : -1, {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
      });
    };
    el.addEventListener("wheel", onWheel, { passive: false });
    return () => el.removeEventListener("wheel", onWheel);
  }, [zoomBy]);

  const maps = useMemo(() => payload?.maps ?? [], [payload]);
  const activeMap = useMemo(
    () => maps.find((m) => m.id === activeMapId) ?? maps[0] ?? null,
    [maps, activeMapId],
  );
  const breadcrumb = useMemo(() => buildReaderMapBreadcrumb(maps, activeMap), [maps, activeMap]);
  const childMaps = useMemo(
    () => (activeMap ? maps.filter((m) => m.parent_id === activeMap.id) : []),
    [maps, activeMap],
  );
  const selectedMarker = useMemo(
    () => activeMap?.markers.find((m) => m.id === selectedMarkerId) ?? null,
    [activeMap, selectedMarkerId],
  );
  const selectedPortalMap = useMemo(
    () =>
      activeMap && selectedMarker
        ? findPortalChildMap(maps, activeMap.id, selectedMarker.id)
        : null,
    [maps, activeMap, selectedMarker],
  );

  const sculptJson = activeMap ? toJsonString(activeMap.attrs?.sculpt_ops) : undefined;
  const sculptOps = useMemo(() => parseSculptOps(sculptJson), [sculptJson]);

  const mapConfig = useMemo(() => {
    if (!activeMap) return null;
    const strAttrs = toStringRecord(activeMap.attrs);
    const preset = presetOf(strAttrs);
    const layersJson = toJsonString(activeMap.attrs?.layers);
    const featuresJson = toJsonString(activeMap.attrs?.features);
    const sketchJson = toJsonString(activeMap.attrs?.sketch);
    const floorRaw = Number(activeMap.attrs?.floor ?? activeMap.attrs?.floor_level ?? 0);
    const scaleKmRaw = Number(activeMap.attrs?.scaleKm ?? activeMap.attrs?.scale_km ?? 0);

    return {
      preset,
      seed: strAttrs.seed || String(activeMap.id),
      style: styleOf(strAttrs.map_style, preset),
      setting: worldSettingOf(strAttrs.map_setting),
      lighting: lightingMoodOf(strAttrs.map_lighting || (preset === "dungeon" ? "night" : "day")),
      theme: worldThemeOf(strAttrs.map_theme),
      climate: worldClimateOf(strAttrs.climate),
      seaLevel: worldSeaLevelOf(strAttrs.sea_level),
      scaleKm: Number.isFinite(scaleKmRaw) && scaleKmRaw > 0 ? scaleKmRaw : undefined,
      floor: Number.isFinite(floorRaw) ? floorRaw : 0,
      layersJson,
      featuresJson,
      layers: readLayers(layersJson, preset),
      sculptOps,
      sketches: parseSketch(sketchJson),
      imageUrl: activeMap.media_url || activeMap.attrs?.image_url || "",
    };
  }, [activeMap, sculptOps]);

  // Progressively upgrade mobile spritesheets to full-res ONLY on desktop deep zoom (>2.25x).
  useEffect(() => {
    if (!mapConfig || frame.scale < 2.25) return;
    if (typeof window !== "undefined" && window.matchMedia?.("(pointer: coarse)").matches) return;
    const genres = requiredPixelGenresFor(mapConfig.preset, mapConfig.setting);
    if (genres.length > 0) upgradePixelAtlasToFull(genres);
  }, [frame.scale, mapConfig]);

  const searchHits = useMemo(
    () => (searchQuery.trim() ? searchReaderMarkers(maps, searchQuery, kindFilter) : []),
    [maps, searchQuery, kindFilter],
  );
  const totalMarkerCount = useMemo(
    () => maps.reduce((sum, m) => sum + m.markers.length, 0),
    [maps],
  );
  const visibleMarkers = useMemo(() => {
    if (!activeMap) return [];
    if (kindFilter === "all") return activeMap.markers;
    return activeMap.markers.filter((m) => m.kind === kindFilter || m.kind === "label");
  }, [activeMap, kindFilter]);
  const pins3D = useMemo(
    () =>
      (activeMap?.markers ?? [])
        .filter((m) => m.kind === "pin")
        .map((m) => ({
          id: m.id,
          name: m.location?.name || m.name,
          x: m.x,
          y: m.y,
          selected: selectedMarkerId === m.id,
        })),
    [activeMap, selectedMarkerId],
  );

  const handleSelectMap = useCallback(
    (mapId: number) => {
      requestedMapRef.current = mapId;
      if (mapId === activeMapId) return;
      setActiveMapId(mapId);
      setSelectedMarkerId(null);
      setViewMode("2d");
      fit();
    },
    [activeMapId, fit],
  );

  const handleToggleMarker = useCallback((id: number) => {
    setSelectedMarkerId((prev) => (prev === id ? null : id));
  }, []);

  const handleJumpToSearchHit = (map: ReaderAtlasMap, marker: ReaderAtlasMarker) => {
    requestedMapRef.current = map.id;
    setActiveMapId(map.id);
    setSelectedMarkerId(marker.id);
    setSearchQuery("");
    setViewMode("2d");
    window.requestAnimationFrame(() => focusMarkerOnStage(marker));
  };

  const maxPublished = payload?.max_published_chapter ?? boot.maxPublished;

  if (loading && !payload) {
    return (
      <div className="hw-ra" aria-busy="true">
        <div className="hw-ra-head">
          <h2 className="hw-ra-title">World Atlas</h2>
        </div>
        <div className="hw-ra-skeleton" />
      </div>
    );
  }

  if (error && !payload) {
    return (
      <div className="hw-ra">
        <div className="hw-ra-head">
          <h2 className="hw-ra-title">World Atlas</h2>
        </div>
        <p className="hw-ra-status">{error}</p>
      </div>
    );
  }

  if (!activeMap || !mapConfig) return null;
  const canUse3D = !mapConfig.imageUrl && mapConfig.preset !== "image" && mapConfig.preset !== "sketch";

  return (
    <div className="hw-ra" data-refreshing={refreshing ? "1" : "0"}>
      <div className="hw-ra-head">
        <h2 className="hw-ra-title">World Atlas</h2>

        {maps.length > 1 ? (
          <div className="hw-ra-maps" role="tablist" aria-label="Story maps">
            {maps.map((map) => {
              const active = map.id === activeMap.id;
              return (
                <button
                  key={map.id}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  className={`hw-ra-map-pill${active ? " is-active" : ""}`}
                  onClick={() => handleSelectMap(map.id)}
                >
                  {map.name}
                </button>
              );
            })}
          </div>
        ) : null}

        {canUse3D ? (
          <div className="hw-ra-view-seg" role="group" aria-label="Map view mode">
            <button
              type="button"
              className={viewMode === "2d" ? "is-active" : undefined}
              aria-pressed={viewMode === "2d"}
              onClick={() => setViewMode("2d")}
            >
              2D
            </button>
            <button
              type="button"
              className={viewMode === "3d" ? "is-active" : undefined}
              aria-pressed={viewMode === "3d"}
              onClick={() => setViewMode("3d")}
            >
              3D
            </button>
          </div>
        ) : null}

        {maxPublished > 0 ? (
          <div className="hw-ra-spoiler">
            <label className="hw-ra-spoiler-label" htmlFor={`hw-ra-ch-${boot.storyId}`}>
              Showing up to Ch. {selectedChapter}
            </label>
            {maxPublished > 1 ? (
              <div className="hw-ra-slider-wrap">
                <button
                  type="button"
                  className="hw-ra-step-btn"
                  aria-label="Previous chapter"
                  disabled={selectedChapter <= 1}
                  onClick={() => setSelectedChapter((c) => Math.max(1, c - 1))}
                >
                  −
                </button>
                <input
                  id={`hw-ra-ch-${boot.storyId}`}
                  className="hw-ra-slider"
                  type="range"
                  min={1}
                  max={maxPublished}
                  step={1}
                  value={selectedChapter}
                  aria-label="Spoiler-safe chapter limit"
                  onChange={(e) => setSelectedChapter(Number(e.target.value))}
                />
                <button
                  type="button"
                  className="hw-ra-step-btn"
                  aria-label="Next chapter"
                  disabled={selectedChapter >= maxPublished}
                  onClick={() => setSelectedChapter((c) => Math.min(maxPublished, c + 1))}
                >
                  +
                </button>
              </div>
            ) : null}
          </div>
        ) : null}
      </div>

      {breadcrumb.length > 1 || childMaps.length > 0 || totalMarkerCount > 0 ? (
        <div className="hw-ra-subbar">
          {breadcrumb.length > 1 ? (
            <nav className="hw-ra-crumbs" aria-label="Map hierarchy">
              {breadcrumb.map((row, idx) =>
                idx === breadcrumb.length - 1 ? (
                  <span key={row.id} className="hw-ra-crumb-cur" aria-current="page">
                    {row.name}
                  </span>
                ) : (
                  <button
                    key={row.id}
                    type="button"
                    className="hw-ra-crumb-btn"
                    onClick={() => handleSelectMap(row.id)}
                  >
                    {row.name} ›
                  </button>
                ),
              )}
            </nav>
          ) : null}

          {childMaps.length > 0 ? (
            <div className="hw-ra-submaps" role="group" aria-label="Submaps">
              <span className="hw-ra-submaps-lbl">Submaps:</span>
              {childMaps.map((child) => (
                <button
                  key={child.id}
                  type="button"
                  className="hw-ra-submap-chip"
                  onClick={() => handleSelectMap(child.id)}
                >
                  {child.name} →
                </button>
              ))}
            </div>
          ) : null}

          {totalMarkerCount > 0 ? (
            <div className="hw-ra-search-bar">
              <div className="hw-ra-search-wrap">
                <input
                  type="search"
                  className="hw-ra-search-input"
                  placeholder="Find place, region, or route…"
                  aria-label="Search map markers"
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
                {searchQuery.trim() ? (
                  <div className="hw-ra-search-menu" role="listbox" aria-label="Matching markers">
                    {searchHits.length > 0 ? (
                      searchHits.map(({ map, marker }) => (
                        <button
                          key={`${map.id}-${marker.id}`}
                          type="button"
                          role="option"
                          className="hw-ra-search-hit"
                          onClick={() => handleJumpToSearchHit(map, marker)}
                        >
                          <strong>{marker.location?.name || marker.name}</strong>
                          <span>
                            {marker.kind}
                            {map.id !== activeMap.id ? ` · ${map.name}` : ""}
                          </span>
                        </button>
                      ))
                    ) : (
                      <div className="hw-ra-search-empty">No matching locations revealed yet.</div>
                    )}
                  </div>
                ) : null}
              </div>

              <div className="hw-ra-kind-filters" role="group" aria-label="Filter markers">
                {(
                  [
                    ["all", "All"],
                    ["pin", "Pins"],
                    ["region", "Regions"],
                    ["route", "Routes"],
                  ] as const
                ).map(([kindId, label]) => (
                  <button
                    key={kindId}
                    type="button"
                    className={`hw-ra-filter-chip${kindFilter === kindId ? " is-active" : ""}`}
                    aria-pressed={kindFilter === kindId}
                    onClick={() => setKindFilter(kindId)}
                  >
                    {label}
                  </button>
                ))}
              </div>
            </div>
          ) : null}
        </div>
      ) : null}

      <div className={`hw-ra-body${selectedMarker ? " has-detail" : ""}`}>
        <div className="hw-ra-board">
          {viewMode === "3d" && canUse3D ? (
            <ReaderAtlas3DHost
              onReturn2D={() => setViewMode("2d")}
              canvasProps={{
                viewMode: "3d",
                preset: mapConfig.preset,
                seed: mapConfig.seed,
                style: mapConfig.style,
                setting: mapConfig.setting,
                lighting: mapConfig.lighting,
                theme: mapConfig.theme,
                climate: mapConfig.climate,
                seaLevel: mapConfig.seaLevel,
                floor: mapConfig.floor,
                layers: mapConfig.layersJson,
                features: mapConfig.featuresJson,
                sculptOps: mapConfig.sculptOps,
                pins: pins3D,
                onSelectPin: (id) => setSelectedMarkerId(id),
              }}
            />
          ) : (
            <>
              <div
                ref={viewportRef}
                className={`hw-ra-viewport${frame.scale > 1 ? " is-pannable" : ""}${isDragging ? " is-dragging" : ""}`}
                tabIndex={0}
                aria-label={activeMap.name}
                onKeyDown={frame.onKeyDown}
                onPointerDown={(event) => {
                  if ((event.target as HTMLElement).closest("button, [role='button']")) return;
                  if (event.pointerType === "mouse" && frame.scale <= 1) return;
                  setIsDragging(true);
                  frame.onPointerDown(event);
                }}
                onPointerMove={frame.onPointerMove}
                onPointerUp={(event) => {
                  setIsDragging(false);
                  frame.onPointerUp(event);
                }}
                onPointerCancel={(event) => {
                  setIsDragging(false);
                  frame.onPointerCancel(event);
                }}
              >
                <div
                  ref={worldRef}
                  className="hw-ra-world"
                  style={{
                    transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})`,
                  }}
                >
                  <div className="hw-ra-stage">
                    {mapConfig.imageUrl ? (
                      <img
                        className="hw-ra-base"
                        src={mapConfig.imageUrl}
                        alt={activeMap.name}
                        draggable={false}
                      />
                    ) : (
                      <Suspense fallback={<div className="hw-ra-skeleton" />}>
                        <LazyAtlasCanvas
                          preset={mapConfig.preset}
                          seed={mapConfig.seed}
                          style={mapConfig.style}
                          setting={mapConfig.setting}
                          lighting={mapConfig.lighting}
                          theme={mapConfig.theme}
                          climate={mapConfig.climate}
                          seaLevel={mapConfig.seaLevel}
                          scaleKm={mapConfig.scaleKm}
                          floor={mapConfig.floor}
                          layers={mapConfig.layersJson}
                          features={mapConfig.featuresJson}
                          sculptOps={mapConfig.sculptOps}
                          zoomScale={frame.scale}
                        />
                      </Suspense>
                    )}

                    <ReaderAtlasMarks
                      activeMap={activeMap}
                      maps={maps}
                      visibleMarkers={visibleMarkers}
                      sketches={mapConfig.sketches}
                      layers={mapConfig.layers}
                      selectedMarkerId={selectedMarkerId}
                      onToggleMarker={handleToggleMarker}
                    />
                  </div>
                </div>
              </div>

              <div className="hw-ra-zoom" role="group" aria-label="Map zoom">
                <button
                  type="button"
                  className="hw-ra-zoom-btn"
                  aria-label="Zoom out"
                  disabled={!frame.canZoomOut}
                  onClick={frame.zoomOut}
                >
                  −
                </button>
                <span className="hw-ra-zoom-readout">{Math.round(frame.scale * 100)}%</span>
                <button
                  type="button"
                  className="hw-ra-zoom-btn"
                  aria-label="Zoom in"
                  disabled={!frame.canZoomIn}
                  onClick={frame.zoomIn}
                >
                  +
                </button>
                {frame.scale > 1 ? (
                  <button type="button" className="hw-ra-zoom-fit" onClick={frame.fit}>
                    Reset
                  </button>
                ) : null}
              </div>
            </>
          )}
        </div>

        {selectedMarker ? (
          <ReaderAtlasDetail
            marker={selectedMarker}
            portalMap={selectedPortalMap}
            onEnterSubmap={handleSelectMap}
            onClose={() => setSelectedMarkerId(null)}
          />
        ) : null}
      </div>
    </div>
  );
}
