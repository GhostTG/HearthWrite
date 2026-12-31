import { Fragment, type CSSProperties } from "react";
import { validHexColor } from "../../sections/story-manager/views/atlas/atlasMeasure";
import { PinGlyph } from "../../sections/story-manager/views/atlas/atlasSurfaceShared";
import type { Layers } from "../../sections/story-manager/views/atlas/presets";
import { curvedLabelSvgPath } from "../../sections/story-manager/views/atlas/worldTypography";
import {
  labelCurveOf,
  labelFontSizeOf,
  labelFontStyleOf,
  labelRotationOf,
  pinIconOf,
  routeCurvedOf,
  routeLineStyleOf,
  smoothRoutePath,
  straightRoutePath,
  swatchOf,
  type MapPoint,
  type SketchShape,
} from "../../sections/story-manager/views/mapMarkers";
import {
  findPortalChildMap,
  type ReaderAtlasMap,
  type ReaderAtlasMarker,
} from "./readerAtlasTypes";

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

export function ReaderAtlasMarks({
  activeMap,
  maps,
  visibleMarkers,
  sketches,
  layers,
  selectedMarkerId,
  onToggleMarker,
}: {
  activeMap: ReaderAtlasMap;
  maps: readonly ReaderAtlasMap[];
  visibleMarkers: readonly ReaderAtlasMarker[];
  sketches: readonly SketchShape[];
  layers: Layers;
  selectedMarkerId: number | null;
  onToggleMarker: (id: number) => void;
}) {
  const visibleLayer = (id: keyof Layers) => layers[id]?.visible !== false;

  return (
    <>
      <svg className="hw-ra-marks" viewBox="0 0 100 100" preserveAspectRatio="none">
        {visibleMarkers.map((marker) => {
          if (marker.kind !== "region" && marker.kind !== "route") return null;
          const isRegion = marker.kind === "region";
          const layerKey = isRegion ? "realms" : "routes";
          if (!visibleLayer(layerKey) || marker.points.length < 2) return null;
          const sw = swatchOf(marker.attrs?.swatch);
          const customHex = validHexColor(marker.attrs?.color);
          const isSelected = selectedMarkerId === marker.id;
          const gStyle = {
            opacity: layers[layerKey]?.opacity ?? 1,
            ...(customHex ? { "--atlas-swatch": customHex } : {}),
          } as CSSProperties;
          const cls = `hw-ra-vector ${isRegion ? "is-region" : "is-route"} sw-${sw}${isSelected ? " is-selected" : ""}`;
          const attrsRecord = {
            curve: marker.attrs?.curve ?? "",
            line_style: marker.attrs?.line_style ?? "",
          };
          const curved = routeCurvedOf(attrsRecord);
          const lineStyle = routeLineStyleOf(attrsRecord);
          const select = () => onToggleMarker(marker.id);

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
        ? sketches
            .filter((s) => s.type === "label")
            .map((shape, idx) => (
              <span
                key={`sk-${idx}`}
                className={`hw-ra-label sw-${shape.swatch}`}
                style={{
                  left: `${shape.x}%`,
                  top: `${shape.y}%`,
                  opacity: layers.labels?.opacity ?? 1,
                }}
              >
                {shape.text}
              </span>
            ))
        : null}

      {visibleMarkers.map((marker) => {
        const sw = swatchOf(marker.attrs?.swatch);
        const customHex = validHexColor(marker.attrs?.color);
        const isSelected = selectedMarkerId === marker.id;
        const portalChild = findPortalChildMap(maps, activeMap.id, marker.id);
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
          const curve = labelCurveOf(
            marker.attrs?.label_curve !== undefined ? String(marker.attrs.label_curve) : "0",
          );
          const fontPx = size === "lg" ? 20 : size === "sm" ? 12 : 15;
          const curved =
            Math.abs(curve) >= 0.05 ? curvedLabelSvgPath(displayName, curve, fontPx) : null;
          const pathId = `hw-ra-lcurve-${marker.id}`;
          const lblStyle = {
            left: `${marker.x}%`,
            top: `${marker.y}%`,
            opacity: layers.labels?.opacity ?? 1,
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
              onClick={() => onToggleMarker(marker.id)}
            >
              {curved ? (
                <svg
                  className="hw-ra-curved-svg"
                  width={curved.width + 24}
                  height={Math.round(fontPx * 3.4)}
                  viewBox={`${-(curved.width / 2 + 12)} ${-Math.round(fontPx * 1.7)} ${curved.width + 24} ${Math.round(fontPx * 3.4)}`}
                  aria-hidden="true"
                >
                  <defs>
                    <path id={pathId} d={curved.d} fill="none" />
                  </defs>
                  <text fill="currentColor" textAnchor="middle">
                    <textPath href={`#${pathId}`} startOffset="50%">
                      {displayName}
                    </textPath>
                  </text>
                </svg>
              ) : (
                displayName
              )}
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
                className={`hw-ra-pin sw-${sw}${isSelected ? " is-selected" : ""}${portalChild ? " is-portal" : ""}`}
                style={{
                  ...posStyle,
                  opacity: layers.pins?.opacity ?? 1,
                  ...swatchStyle,
                }}
                aria-label={
                  portalChild ? `${displayName} (opens ${portalChild.name})` : displayName
                }
                aria-pressed={isSelected}
                onClick={() => onToggleMarker(marker.id)}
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
                    opacity: layers.labels?.opacity ?? 1,
                    ...swatchStyle,
                  }}
                  aria-hidden="true"
                >
                  {displayName}
                  {portalChild ? " ↗" : ""}
                </span>
              ) : (
                <button
                  type="button"
                  className={`hw-ra-label is-clickable sw-${sw}${isSelected ? " is-selected" : ""}`}
                  style={{
                    ...posStyle,
                    opacity: layers.labels?.opacity ?? 1,
                    ...swatchStyle,
                  }}
                  onClick={() => onToggleMarker(marker.id)}
                >
                  {displayName}
                </button>
              )
            ) : null}
          </Fragment>
        );
      })}
    </>
  );
}
