import {
  Fragment,
  lazy,
  Suspense,
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
  type CSSProperties,
} from "react";
import { validHexColor } from "../../sections/story-manager/views/atlas/atlasMeasure";

const LazyAtlasCanvas = lazy(() =>
  import("../../sections/story-manager/views/atlas/AtlasCanvas").then((m) => ({
    default: m.AtlasCanvas,
  })),
);
import { PinGlyph } from "../../sections/story-manager/views/atlas/atlasSurfaceShared";
import {
  presetOf,
  readLayers,
  styleOf,
  worldClimateOf,
  worldSeaLevelOf,
  worldThemeOf,
} from "../../sections/story-manager/views/atlas/presets";
import { parseSculptOps } from "../../sections/story-manager/views/atlas/sculptParse";
import {
  labelFontSizeOf,
  labelFontStyleOf,
  labelRotationOf,
  parseSketch,
  pinIconOf,
  routeCurvedOf,
  routeLineStyleOf,
  smoothRoutePath,
  straightRoutePath,
  swatchOf,
  type MapPoint,
} from "../../sections/story-manager/views/mapMarkers";
import { useCanvasFrame } from "../../shared/h3/useCanvasFrame";

export interface ReaderAtlasBootstrap {
  storyId: number;
  ajaxUrl: string;
  nonce: string;
  maxPublished: number;
  readerProgress: number;
}

export interface ReaderAtlasChapter {
  id: number;
  order: number;
  title: string;
  url: string;
}

export interface ReaderAtlasLocation {
  id: number;
  name: string;
  summary: string;
}

export interface ReaderAtlasMarkerAttrs {
  icon?: string;
  color?: string;
  swatch?: string;
  curve?: string;
  line_style?: string;
  font_size?: string;
  font_style?: string;
  rotation?: number | string;
  label?: string;
}

export interface ReaderAtlasMarker {
  id: number;
  name: string;
  kind: "pin" | "region" | "route" | "label";
  x: number;
  y: number;
  points: MapPoint[];
  attrs: ReaderAtlasMarkerAttrs;
  location: ReaderAtlasLocation | null;
  chapters: ReaderAtlasChapter[];
}

export interface ReaderAtlasMapAttrs {
  base?: string;
  preset?: string;
  seed?: string;
  map_style?: string;
  map_theme?: string;
  climate?: string;
  sea_level?: string;
  floor_level?: number | string;
  scale_km?: number;
  image_url?: string;
  layers?: unknown;
  features?: unknown;
  sculpt_ops?: unknown;
  sketch?: unknown;
  temporal_enabled?: boolean;
}

export interface ReaderAtlasMap {
  id: number;
  parent_id: number;
  name: string;
  summary: string;
  media_url: string;
  sort_order: number;
  attrs: ReaderAtlasMapAttrs;
  markers: ReaderAtlasMarker[];
}

export interface ReaderAtlasPayload {
  story_id: number;
  max_published_chapter: number;
  reader_max_chapter: number;
  effective_max_chapter: number;
  chapters: ReaderAtlasChapter[];
  maps: ReaderAtlasMap[];
}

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

function routeDashArray(lineStyle: "solid" | "dashed" | "dotted"): string | undefined {
  if (lineStyle === "dashed") return "7 5";
  if (lineStyle === "dotted") return "1.2 4.5";
  return undefined;
}

function pointString(points: MapPoint[]): string {
  return points.map((pt) => `${pt[0]},${pt[1]}`).join(" ");
}

function normalizeFontSize(raw: string | undefined): "sm" | "md" | "lg" {
  if (raw === "xs" || raw === "sm") return "sm";
  if (raw === "lg" || raw === "xl") return "lg";
  return labelFontSizeOf(raw);
}

function normalizeFontStyle(raw: string | undefined): "serif" | "italic" | "caps" {
  if (raw === "italic") return "italic";
  if (raw === "caps") return "caps";
  return labelFontStyleOf(raw);
}

export function ReaderAtlasApp({ boot }: { boot: ReaderAtlasBootstrap }) {
  const initialChapter = useMemo(() => {
    if (boot.maxPublished <= 0) return 0;
    if (boot.readerProgress > 0) return Math.min(boot.maxPublished, boot.readerProgress);
    return 1;
  }, [boot.maxPublished, boot.readerProgress]);

  const [selectedChapter, setSelectedChapter] = useState<number>(initialChapter);
  const [payload, setPayload] = useState<ReaderAtlasPayload | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [refreshing, setRefreshing] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);
  const [activeMapId, setActiveMapId] = useState<number>(0);
  const [selectedMarkerId, setSelectedMarkerId] = useState<number | null>(null);
  const [isDragging, setIsDragging] = useState<boolean>(false);

  const viewportRef = useRef<HTMLDivElement>(null);
  const worldRef = useRef<HTMLDivElement>(null);
  const hasLoadedRef = useRef<boolean>(false);
  const frame = useCanvasFrame({
    min: 1,
    max: 4,
    step: 0.25,
    bounds: () => viewportRef.current?.getBoundingClientRect() ?? null,
    worldRef,
  });
  const { reclamp, zoomBy } = frame;

  const fetchAtlas = useCallback(
    async (maxChapter: number, signal: AbortSignal) => {
      if (hasLoadedRef.current) {
        setRefreshing(true);
      } else {
        setLoading(true);
      }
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
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }
        const json = (await response.json()) as AjaxResponse;
        if (!json.success || !json.data || !("maps" in json.data)) {
          throw new Error("Unable to load atlas.");
        }
        const nextPayload = json.data;
        hasLoadedRef.current = true;
        setPayload(nextPayload);
        setActiveMapId((prev) => {
          if (prev && nextPayload.maps.some((m) => m.id === prev)) return prev;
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

  // Keep pan origin clamped on viewport resize
  useEffect(() => {
    const el = viewportRef.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    const observer = new ResizeObserver(() => reclamp());
    observer.observe(el);
    return () => observer.disconnect();
  }, [reclamp]);

  // Support ctrl/pinch wheel zoom without hijacking normal page scroll
  useEffect(() => {
    const el = viewportRef.current;
    if (!el) return;
    const onWheel = (event: WheelEvent) => {
      if (!event.ctrlKey && !event.metaKey) return;
      event.preventDefault();
      const rect = el.getBoundingClientRect();
      const anchor = {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
      };
      zoomBy(event.deltaY < 0 ? 1 : -1, anchor);
    };
    el.addEventListener("wheel", onWheel, { passive: false });
    return () => el.removeEventListener("wheel", onWheel);
  }, [zoomBy]);

  const maps = useMemo(() => payload?.maps ?? [], [payload]);
  const activeMap = useMemo(
    () => maps.find((m) => m.id === activeMapId) ?? maps[0] ?? null,
    [maps, activeMapId],
  );

  const selectedMarker = useMemo(
    () => activeMap?.markers.find((m) => m.id === selectedMarkerId) ?? null,
    [activeMap, selectedMarkerId],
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
    const floorRaw = Number(activeMap.attrs?.floor_level ?? 0);

    return {
      preset,
      seed: strAttrs.seed || String(activeMap.id),
      style: styleOf(strAttrs.map_style, preset),
      theme: worldThemeOf(strAttrs.map_theme),
      climate: worldClimateOf(strAttrs.climate),
      seaLevel: worldSeaLevelOf(strAttrs.sea_level),
      floor: Number.isFinite(floorRaw) ? floorRaw : 0,
      layersJson,
      featuresJson,
      layers: readLayers(layersJson, preset),
      sculptOps,
      sketches: parseSketch(sketchJson),
      imageUrl: activeMap.media_url || activeMap.attrs?.image_url || "",
    };
  }, [activeMap, sculptOps]);

  const handleSelectMap = (mapId: number) => {
    if (mapId === activeMapId) return;
    setActiveMapId(mapId);
    setSelectedMarkerId(null);
    frame.fit();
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

  if (!activeMap || !mapConfig) {
    return null;
  }

  const visibleLayer = (id: keyof typeof mapConfig.layers) => mapConfig.layers[id]?.visible !== false;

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

      <div className={`hw-ra-body${selectedMarker ? " has-detail" : ""}`}>
        <div className="hw-ra-board">
          <div
            ref={viewportRef}
            className={`hw-ra-viewport${frame.scale > 1 ? " is-pannable" : ""}${isDragging ? " is-dragging" : ""}`}
            tabIndex={0}
            aria-label={activeMap.name}
            onKeyDown={frame.onKeyDown}
            onPointerDown={(event) => {
              if ((event.target as HTMLElement).closest("button, [role='button']")) return;
              if (frame.scale <= 1) return;
              setIsDragging(true);
              frame.onPointerDown(event);
            }}
            onPointerMove={frame.onPointerMove}
            onPointerUp={() => {
              setIsDragging(false);
              frame.onPointerUp();
            }}
            onPointerCancel={() => {
              setIsDragging(false);
              frame.onPointerUp();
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
                      theme={mapConfig.theme}
                      climate={mapConfig.climate}
                      seaLevel={mapConfig.seaLevel}
                      floor={mapConfig.floor}
                      layers={mapConfig.layersJson}
                      features={mapConfig.featuresJson}
                      sculptOps={mapConfig.sculptOps}
                    />
                  </Suspense>
                )}

                <svg className="hw-ra-marks" viewBox="0 0 100 100" preserveAspectRatio="none">
                  {activeMap.markers.map((marker) => {
                    if (marker.kind !== "region" && marker.kind !== "route") return null;
                    const isRegion = marker.kind === "region";
                    const layerKey = isRegion ? "realms" : "routes";
                    if (!visibleLayer(layerKey) || marker.points.length < 2) return null;
                    const sw = swatchOf(marker.attrs?.swatch);
                    const customHex = validHexColor(marker.attrs?.color);
                    const isSelected = selectedMarkerId === marker.id;
                    const gStyle = {
                      opacity: mapConfig.layers[layerKey]?.opacity ?? 1,
                      ...(customHex ? { "--atlas-swatch": customHex } : {}),
                    } as CSSProperties;
                    const cls = `hw-ra-vector ${isRegion ? "is-region" : "is-route"} sw-${sw}${isSelected ? " is-selected" : ""}`;
                    const attrsRecord = {
                      curve: marker.attrs?.curve ?? "",
                      line_style: marker.attrs?.line_style ?? "",
                    };
                    const curved = routeCurvedOf(attrsRecord);
                    const lineStyle = routeLineStyleOf(attrsRecord);
                    const select = () => setSelectedMarkerId((prev) => (prev === marker.id ? null : marker.id));

                    return (
                      <g key={marker.id} style={gStyle}>
                        {isRegion ? (
                          <polygon
                            className={cls}
                            points={pointString(marker.points)}
                            role="button"
                            tabIndex={0}
                            aria-label={marker.location?.name || marker.name}
                            onClick={select}
                            onKeyDown={(e) => {
                              if (e.key === "Enter" || e.key === " ") {
                                e.preventDefault();
                                select();
                              }
                            }}
                          />
                        ) : (
                          <path
                            className={cls}
                            d={curved ? smoothRoutePath(marker.points) : straightRoutePath(marker.points)}
                            strokeDasharray={routeDashArray(lineStyle)}
                            role="button"
                            tabIndex={0}
                            aria-label={marker.location?.name || marker.name}
                            onClick={select}
                            onKeyDown={(e) => {
                              if (e.key === "Enter" || e.key === " ") {
                                e.preventDefault();
                                select();
                              }
                            }}
                          />
                        )}
                      </g>
                    );
                  })}
                </svg>

                {visibleLayer("labels")
                  ? mapConfig.sketches
                      .filter((s) => s.type === "label")
                      .map((shape, idx) => (
                        <span
                          key={`sk-${idx}`}
                          className={`hw-ra-label sw-${shape.swatch}`}
                          style={{
                            left: `${shape.x}%`,
                            top: `${shape.y}%`,
                            opacity: mapConfig.layers.labels?.opacity ?? 1,
                          }}
                        >
                          {shape.text}
                        </span>
                      ))
                  : null}

                {activeMap.markers.map((marker) => {
                  const sw = swatchOf(marker.attrs?.swatch);
                  const customHex = validHexColor(marker.attrs?.color);
                  const isSelected = selectedMarkerId === marker.id;
                  const swatchStyle = customHex
                    ? ({ "--atlas-swatch": customHex } as CSSProperties)
                    : undefined;
                  const displayName = marker.attrs?.label || marker.name || marker.location?.name || "";

                  if (marker.kind === "label") {
                    if (!visibleLayer("labels")) return null;
                    const size = normalizeFontSize(marker.attrs?.font_size);
                    const fStyle = normalizeFontStyle(marker.attrs?.font_style);
                    const rot = labelRotationOf(
                      marker.attrs?.rotation !== undefined ? String(marker.attrs.rotation) : "0",
                    );
                    const lblStyle = {
                      left: `${marker.x}%`,
                      top: `${marker.y}%`,
                      opacity: mapConfig.layers.labels?.opacity ?? 1,
                      ...swatchStyle,
                      "--atlas-rot": `${rot}deg`,
                    } as CSSProperties;
                    return (
                      <button
                        key={marker.id}
                        type="button"
                        className={`hw-ra-label is-map-label is-size-${size} is-style-${fStyle} sw-${sw}${isSelected ? " is-selected" : ""}`}
                        style={lblStyle}
                        aria-label={displayName}
                        onClick={() => setSelectedMarkerId((prev) => (prev === marker.id ? null : marker.id))}
                      >
                        {displayName}
                      </button>
                    );
                  }

                  const layerKey =
                    marker.kind === "region" ? "realms" : marker.kind === "route" ? "routes" : "pins";
                  if (!visibleLayer(layerKey)) return null;

                  const posStyle: CSSProperties = {
                    left: `${marker.x}%`,
                    top: `${marker.y}%`,
                  };

                  return (
                    <Fragment key={marker.id}>
                      {marker.kind === "pin" ? (
                        <button
                          type="button"
                          className={`hw-ra-pin sw-${sw}${isSelected ? " is-selected" : ""}`}
                          style={{
                            ...posStyle,
                            opacity: mapConfig.layers.pins?.opacity ?? 1,
                            ...swatchStyle,
                          }}
                          aria-label={displayName}
                          aria-pressed={isSelected}
                          onClick={() =>
                            setSelectedMarkerId((prev) => (prev === marker.id ? null : marker.id))
                          }
                        >
                          <PinGlyph icon={pinIconOf(marker.attrs?.icon)} />
                        </button>
                      ) : null}

                      {visibleLayer("labels") && displayName ? (
                        marker.kind === "pin" ? (
                          <span
                            className={`hw-ra-label is-pin sw-${sw}${marker.x > 74 ? " is-flip" : ""}`}
                            style={{
                              ...posStyle,
                              opacity: mapConfig.layers.labels?.opacity ?? 1,
                              ...swatchStyle,
                            }}
                            aria-hidden="true"
                          >
                            {displayName}
                          </span>
                        ) : (
                          <button
                            type="button"
                            className={`hw-ra-label is-clickable sw-${sw}${isSelected ? " is-selected" : ""}`}
                            style={{
                              ...posStyle,
                              opacity: mapConfig.layers.labels?.opacity ?? 1,
                              ...swatchStyle,
                            }}
                            onClick={() =>
                              setSelectedMarkerId((prev) => (prev === marker.id ? null : marker.id))
                            }
                          >
                            {displayName}
                          </button>
                        )
                      ) : null}
                    </Fragment>
                  );
                })}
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
              <button
                type="button"
                className="hw-ra-zoom-fit"
                onClick={frame.fit}
              >
                Reset
              </button>
            ) : null}
          </div>
        </div>

        {selectedMarker ? (
          <aside className="hw-ra-detail" aria-label="Location details">
            <div className="hw-ra-detail-head">
              <span
                className={`hw-ra-detail-badge sw-${swatchOf(selectedMarker.attrs?.swatch)}`}
                style={
                  validHexColor(selectedMarker.attrs?.color)
                    ? ({ "--atlas-swatch": validHexColor(selectedMarker.attrs?.color) } as CSSProperties)
                    : undefined
                }
                aria-hidden="true"
              >
                <PinGlyph icon={pinIconOf(selectedMarker.attrs?.icon)} />
              </span>
              <h3 className="hw-ra-detail-title">
                {selectedMarker.location?.name || selectedMarker.name}
              </h3>
              <button
                type="button"
                className="hw-ra-detail-close"
                aria-label="Close details"
                onClick={() => setSelectedMarkerId(null)}
              >
                ×
              </button>
            </div>

            {selectedMarker.location?.summary ? (
              <p className="hw-ra-detail-summary">{selectedMarker.location.summary}</p>
            ) : null}

            {selectedMarker.chapters.length > 0 ? (
              <div className="hw-ra-detail-chapters">
                <span className="hw-ra-detail-subhead">Chapters</span>
                <ul className="hw-ra-chapter-list">
                  {selectedMarker.chapters.map((ch) => (
                    <li key={ch.id}>
                      <a className="hw-ra-chapter-link" href={ch.url}>
                        <span className="hw-ra-chapter-num">Ch. {ch.order}</span>
                        <span className="hw-ra-chapter-title">{ch.title}</span>
                      </a>
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}
          </aside>
        ) : null}
      </div>
    </div>
  );
}
