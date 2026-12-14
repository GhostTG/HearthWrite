import { Fragment, type KeyboardEvent, type PointerEvent } from "react";
import { useDesk } from "../../deskContext";
import type { EntityRow } from "../../types";
import { markerPoint, type MapPoint, type SketchShape } from "../mapMarkers";
import { validHexColor } from "./atlasMeasure";
import { pointString, position, type Geometry, type Tool } from "./atlasSurfaceTypes";
import type { characterTrail, onionSkin } from "./temporal";
import type { readLayers } from "./presets";

type Layers = ReturnType<typeof readLayers>;

export function AtlasMarks({ preset, layers, visible, ghosts, markers, live, tool, temporal, pathTool, preview, vertices, sketches, trail, trailNumbers, start, startVertex, removeVertex }: {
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
  start: (event: PointerEvent, marker?: EntityRow) => void;
  startVertex: (event: PointerEvent, marker: EntityRow, vertexIndex: number) => void;
  removeVertex: (marker: EntityRow, vertexIndex: number) => void;
}) {
  const desk = useDesk();
  return (
    <>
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
    </>
  );
}
