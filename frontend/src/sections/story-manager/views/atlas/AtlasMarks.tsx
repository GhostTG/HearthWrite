import { Fragment, memo, useMemo, useState, type CSSProperties, type KeyboardEvent, type PointerEvent } from "react";
import { useDesk } from "../../deskContext";
import type { EntityRow } from "../../types";
import {
  markerPoint, routeMidpoint, smoothRoutePath, straightRoutePath,
  type MapPoint, type SketchShape,
} from "../mapMarkers";
import { routeTravelSummary, validHexColor } from "./atlasMeasure";
import { curvedLabelSvgPath } from "./worldTypography";
import { PinGlyph } from "./atlasSurfaceShared";
import { pointString, position, type Geometry, type Tool } from "./atlasSurfaceTypes";
import type { characterTrail, onionSkin } from "./temporal";
import type { readLayers } from "./presets";
import type { WorldSimulation } from "./worldSimTypes";

type Layers = ReturnType<typeof readLayers>;

function routeDashArray(lineStyle: "solid" | "dashed" | "dotted"): string | undefined {
  if (lineStyle === "dashed") return "7 5";
  if (lineStyle === "dotted") return "1.2 4.5";
  return undefined;
}

export const AtlasMarks = memo(function AtlasMarks({ preset, layers, visible, ghosts, markers, live, tool, temporal, pathTool, preview, vertices, sketches, trail, trailNumbers, mapWidthKm = 1000, worldSim, isSpaceMap, start, startVertex, insertVertex, removeVertex, finish }: {
  preset: string;
  layers: Layers;
  visible: (id: keyof Layers) => boolean;
  ghosts: ReturnType<typeof onionSkin>;
  markers: { row: EntityRow; point: ReturnType<typeof markerPoint>; name: string; shown: boolean }[];
  live: { id: number; geometry: Geometry } | null;
  tool: Tool;
  temporal: boolean;
  pathTool: boolean;
  preview: MapPoint[];
  vertices: MapPoint[];
  sketches: SketchShape[];
  trail: ReturnType<typeof characterTrail>;
  trailNumbers: Map<string, string[]>;
  mapWidthKm?: number;
  worldSim?: WorldSimulation | null;
  isSpaceMap?: boolean;
  start: (event: PointerEvent, marker?: EntityRow) => void;
  startVertex: (event: PointerEvent, marker: EntityRow, vertexIndex: number) => void;
  insertVertex: (event: PointerEvent, marker: EntityRow, afterIndex: number, midPoint: MapPoint) => void;
  removeVertex: (marker: EntityRow, vertexIndex: number) => void;
  finish: () => void;
}) {
  const desk = useDesk();
  const [hoveredRouteId, setHoveredRouteId] = useState<number | null>(null);

  const markerGeomCache = useMemo(() => {
    const cache = new Map<number, string>();
    for (const { row, point } of markers) {
      if (point.kind === "region") {
        cache.set(row.id, pointString(point.points));
      } else if (point.kind === "route") {
        cache.set(row.id, point.curve ? smoothRoutePath(point.points) : straightRoutePath(point.points));
      }
    }
    return cache;
  }, [markers]);

  const ghostGeomCache = useMemo(() => {
    const cache = new Map<number, string>();
    for (const { row, point } of ghosts) {
      if (point.kind === "region") {
        cache.set(row.id, pointString(point.points));
      } else if (point.kind === "route") {
        cache.set(row.id, point.curve ? smoothRoutePath(point.points) : straightRoutePath(point.points));
      }
    }
    return cache;
  }, [ghosts]);

  const labelSketches = useMemo(
    () => sketches.filter((shape) => shape.type === "label"),
    [sketches],
  );

  const trailPoints = useMemo(
    () => trail.map(({ x, y }) => `${x},${y}`).join(" "),
    [trail],
  );

  return (
    <>
      <svg className="marks" viewBox="0 0 100 100" preserveAspectRatio="none">
        {preset === "image" && visible("grid") ? <g className="atlas-grid" opacity={layers.grid.opacity}>
          {Array.from({ length: 49 }, (_, i) => (i + 1) * 2).map((n) => <path key={n} d={`M ${n},0 V 100 M 0,${n} H 100`} className={n % 10 === 0 ? "major" : undefined} />)}
        </g> : null}
        {ghosts.map(({ row, point }) => {
          if (point.kind === "pin" || point.kind === "label") return null;
          const layer = point.kind === "region" ? "realms" : "routes";
          if (!visible(layer)) return null;
          const className = `atlas-ghost-vector sw-${point.swatch}`;
          const geom = ghostGeomCache.get(row.id) ?? "";
          return <g key={row.id} opacity={layers[layer].opacity} aria-hidden="true">
            {point.kind === "region" ? <polygon className={className} points={geom} />
              : <path className={className} d={geom} />}
          </g>;
        })}
        {markers.map(({ row, point, name, shown }) => {
          if (!shown || point.kind === "pin" || point.kind === "label" || !visible(point.kind === "region" ? "realms" : "routes")) return null;
          const isLive = live?.id === row.id;
          const shape = isLive ? live.geometry : point;
          const region = point.kind === "region";
          const customHex = validHexColor(row.attrs.custom_color || row.attrs.color);
          const style = {
            opacity: layers[region ? "realms" : "routes"].opacity,
            ...(customHex ? { "--atlas-swatch": customHex } : {}),
          } as CSSProperties;
          const isSelected = desk.entityId === row.id;
          const className = `atlas-vector ${region ? "region" : "atlas-route"} sw-${point.swatch}${isSelected ? " on" : ""}`;
          const interaction = {
            className, role: "button", tabIndex: tool === "select" ? 0 : -1, "aria-label": name,
            onPointerDown: (event: PointerEvent) => start(event, row),
            onKeyDown: (event: KeyboardEvent) => {
              if (event.key === "Enter" || event.key === " ") { event.preventDefault(); desk.openRecord("map_marker", row.id); }
            },
          };
          const geom = isLive
            ? (region ? pointString(shape.points) : (point.curve ? smoothRoutePath(shape.points) : straightRoutePath(shape.points)))
            : (markerGeomCache.get(row.id) ?? "");
          return <g key={row.id} style={style}>{region ? <polygon {...interaction} points={geom} />
            : <path
                {...interaction}
                d={geom}
                strokeDasharray={routeDashArray(point.lineStyle)}
                onPointerEnter={() => setHoveredRouteId(row.id)}
                onPointerLeave={() => setHoveredRouteId((prev) => (prev === row.id ? null : prev))}
              />}
          </g>;
        })}
        {pathTool && preview.length > 0 ? (
          tool === "region" && preview.length >= 3
            ? <polygon className="atlas-draft is-region" points={pointString(preview)} />
            : <polyline className={`atlas-draft ${tool === "region" ? "is-region" : ""}`} points={pointString(preview)} />
        ) : null}
      </svg>
      {/* Precision zoom-compensated circular vertex handles & midpoint inserters (supports temporal region morphing) */}
      {tool === "select" ? markers.map(({ row, point, shown }) => {
        if (!shown || (point.kind !== "region" && point.kind !== "route") || desk.entityId !== row.id) return null;
        if (temporal && point.kind !== "region") return null;
        if (!visible(point.kind === "region" ? "realms" : "routes")) return null;
        const shape = live?.id === row.id ? live.geometry : point;
        const pts = shape.points;
        const isRegion = point.kind === "region";
        const edgeCount = isRegion ? pts.length : Math.max(0, pts.length - 1);
        return (
          <Fragment key={`handles-${row.id}`}>
            {pts.length < 200 ? Array.from({ length: edgeCount }, (_, idx) => {
              const a = pts[idx];
              const b = pts[(idx + 1) % pts.length];
              const mx = Math.round(((a[0] + b[0]) / 2) * 100) / 100;
              const my = Math.round(((a[1] + b[1]) / 2) * 100) / 100;
              return (
                <button
                  key={`mid-${idx}`}
                  type="button"
                  className="atlas-vertex-mid"
                  style={{ left: `${mx}%`, top: `${my}%` }}
                  aria-label="Insert vertex"
                  onPointerDown={(event) => insertVertex(event, row, idx, [mx, my])}
                />
              );
            }) : null}
            {pts.map(([vx, vy], idx) => (
              <button
                key={`vtx-${idx}`}
                type="button"
                className="atlas-vertex-handle"
                style={{ left: `${vx}%`, top: `${vy}%` }}
                aria-label={`Move vertex ${idx + 1}`}
                onPointerDown={(event) => startVertex(event, row, idx)}
                onDoubleClick={(event) => { event.stopPropagation(); removeVertex(row, idx); }}
              />
            ))}
          </Fragment>
        );
      }) : null}
      {pathTool ? vertices.map(([x, y], i) => {
        const canClose = tool === "region" && i === 0 && vertices.length >= 3;
        return canClose ? (
          <button
            key={`node-${i}`}
            type="button"
            className="atlas-draft-node is-close-target"
            style={{ left: `${x}%`, top: `${y}%` }}
            aria-label="Close region"
            onPointerDown={(event) => { event.stopPropagation(); finish(); }}
          />
        ) : (
          <span
            key={`node-${i}`}
            className={`atlas-draft-node${i === vertices.length - 1 ? " is-latest" : ""}`}
            style={{ left: `${x}%`, top: `${y}%` }}
            aria-hidden="true"
          />
        );
      }) : null}
      {visible("labels") ? labelSketches.map((shape, i) => (
        <span className={`atlas-label sw-${shape.swatch}`} key={i} style={{ left: `${shape.x}%`, top: `${shape.y}%`, opacity: layers.labels.opacity }}>{shape.text}</span>
      )) : null}
      {ghosts.map(({ row, point }) => {
        const layer = point.kind === "pin" ? "pins" : point.kind === "region" ? "realms" : point.kind === "label" ? "labels" : "routes";
        if (!visible(layer)) return null;
        return <Fragment key={row.id}>
          {point.kind === "pin" ? <span className={`pin atlas-ghost-pin sw-${point.swatch}`}
            style={{ ...position(point), opacity: layers.pins.opacity * .52 }} aria-hidden="true"><PinGlyph icon={point.icon} /></span> : null}
          {visible("labels") ? <span className={`atlas-label atlas-ghost-label sw-${point.swatch}${point.kind === "pin" ? " is-pin" : ""}${point.x > 74 ? " flip" : ""}`}
            style={{ ...position(point), opacity: layers.labels.opacity * .52 }} aria-hidden="true">{point.label || row.name}</span> : null}
        </Fragment>;
      })}
      {markers.map(({ row, point, name, shown }) => {
        const shape = live?.id === row.id ? live.geometry : point;
        const isSelected = desk.entityId === row.id;
        const selected = isSelected ? " on" : "";
        const shapeLayer = point.kind === "route" ? "routes" : point.kind === "region" ? "realms" : point.kind === "label" ? "labels" : "pins";
        if (!shown || !visible(shapeLayer)) return null;
        const customHex = validHexColor(row.attrs.custom_color || row.attrs.color);
        const swatchStyle = customHex ? ({ "--atlas-swatch": customHex } as CSSProperties) : undefined;

        if (point.kind === "label") {
          const mapLabelStyle = {
            ...position(shape),
            opacity: layers.labels.opacity,
            ...swatchStyle,
            "--atlas-rot": `${point.rotation}deg`,
          } as CSSProperties;
          const mapLabelClass = `atlas-label is-map-label is-size-${point.fontSize} is-style-${point.fontStyle} sw-${point.swatch}${selected}`;
          const hasCurve = Math.abs(point.labelCurve) >= 0.05;
          const fontPx = point.fontSize === "lg" ? 20 : point.fontSize === "sm" ? 12 : 15;
          const curved = hasCurve ? curvedLabelSvgPath(name, point.labelCurve, fontPx) : null;
          const pathId = `atlas-lcurve-${row.id}`;
          return (
            <button
              key={row.id}
              type="button"
              className={mapLabelClass}
              style={mapLabelStyle}
              aria-label={name}
              onPointerDown={(event) => start(event, row)}
              onClick={() => { if (tool === "select") desk.openRecord("map_marker", row.id); }}
            >
              {curved ? (
                <svg
                  className="atlas-curved-label-svg"
                  width={curved.width + 24}
                  height={Math.round(fontPx * 3.4)}
                  viewBox={`${-(curved.width / 2 + 12)} ${-Math.round(fontPx * 1.7)} ${curved.width + 24} ${Math.round(fontPx * 3.4)}`}
                  aria-hidden="true"
                >
                  <defs>
                    <path id={pathId} d={curved.d} fill="none" />
                  </defs>
                  <text fill="currentColor" textAnchor="middle">
                    <textPath href={`#${pathId}`} startOffset="50%">{name}</textPath>
                  </text>
                </svg>
              ) : name}
            </button>
          );
        }

        const labelClass = `atlas-label sw-${point.swatch}${point.kind === "pin" ? " is-pin" : ""}${shape.x > 74 ? " flip" : ""}`;
        const labelStyle = { ...position(shape), opacity: layers.labels.opacity, ...swatchStyle };
        const showRoutePill = point.kind === "route" && shape.points.length >= 2 && (isSelected || hoveredRouteId === row.id);
        const routePill = showRoutePill ? (() => {
          const est = routeTravelSummary(shape.points, mapWidthKm, worldSim);
          const mid = routeMidpoint(shape.points);
          return (
            <span
              className="atlas-route-pill"
              style={{ left: `${mid[0]}%`, top: `${mid[1]}%` }}
              aria-hidden="true"
            >
              {est.distanceKm.toLocaleString()} km · {isSpaceMap ? `${est.ftlHours}h FTL` : `${est.horseDays}d horse · ${est.footDays}d foot`}
            </span>
          );
        })() : null;

        return <Fragment key={row.id}>
          {point.kind === "pin" ? <button type="button" className={`pin sw-${point.swatch}${selected}`} style={{ ...position(shape), opacity: layers.pins.opacity, ...swatchStyle }} aria-label={name}
            onPointerDown={(event) => start(event, row)} onClick={() => { if (tool === "select") desk.openRecord("map_marker", row.id); }}>
            <PinGlyph icon={point.icon} />
          </button> : null}
          {routePill}
          {visible("labels") && (point.kind !== "pin" && tool === "select"
            ? <button className={labelClass} type="button" style={labelStyle} onClick={() => desk.openRecord("map_marker", row.id)}>{name}</button>
            : <span className={labelClass} style={labelStyle}>{name}</span>)}
        </Fragment>;
      })}
      {trail.length ? <svg className="atlas-trail" viewBox="0 0 100 100" preserveAspectRatio="none"
        role="img" aria-label={trail.map(({ label }, i) => `${i + 1}. ${label}`).join("; ")}>
        <polyline points={trailPoints} />
        {[...trailNumbers].map(([position, numbers]) => {
          const [x, y] = position.split(",").map(Number);
          return <text key={position} x={x} y={y} dy="-0.75" textAnchor="middle">{numbers.join(", ")}</text>;
        })}
      </svg> : null}
    </>
  );
});
