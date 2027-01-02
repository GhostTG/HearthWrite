import * as THREE from "three";
import { ATLAS_EXPORT_COLORS, ATLAS_PIN_COLORS } from "../../../../tokens/palettes/atlas";
import { validHexColor } from "./atlasMeasure";
import { atlasPercentToWorld, type Vec3 } from "./atlas3dMath";
import type { ProjectedPinHit } from "./atlas3dInput";
import type { Atlas3DLabel, Atlas3DPin, Atlas3DRegion, Atlas3DRoute } from "./Atlas3DHud";
import type { AtlasBase, Layers } from "./presets";
import {
  labelFontSizeOf,
  labelFontStyleOf,
  routeLineStyleOf,
  swatchOf,
  type MapPoint,
  type SketchShape,
} from "../mapMarkers";

export const PLANET_GLOBE_RADIUS = 0.48;

function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

/**
 * Project normalized Atlas [0..100, 0..100] coordinates onto true spherical
 * (lat, lon) coordinates on a globe centered at the origin.
 * px = 50 -> lon = 0 (+Z facing default camera), py = 0 -> North Pole (+Y).
 */
export function atlasPercentToSphere(
  px: number,
  py: number,
  radius = PLANET_GLOBE_RADIUS,
): Vec3 {
  const u = clamp(px / 100, 0, 1);
  const v = clamp(py / 100, 0, 1);
  const lon = (u - 0.5) * Math.PI * 2;
  const lat = (0.5 - v) * Math.PI;
  const cosLat = Math.cos(lat);
  return [
    radius * cosLat * Math.sin(lon),
    radius * Math.sin(lat),
    radius * cosLat * Math.cos(lon),
  ];
}

/**
 * Back-face horizon dot-product occlusion check for a point on/above a globe
 * centered at the origin. Returns true when the point is on the camera-facing
 * hemisphere relative to its outward surface normal.
 */
export function isSpherePointVisible(
  point: Vec3,
  eye: Vec3,
  margin = -0.02,
): boolean {
  const plen = Math.hypot(point[0], point[1], point[2]);
  if (plen < 1e-6) return true;
  const nx = point[0] / plen;
  const ny = point[1] / plen;
  const nz = point[2] / plen;

  const vx = eye[0] - point[0];
  const vy = eye[1] - point[1];
  const vz = eye[2] - point[2];
  const vlen = Math.hypot(vx, vy, vz);
  if (vlen < 1e-6) return true;
  return (nx * vx + ny * vy + nz * vz) / vlen > margin;
}

/**
 * Sample a great-circle geodesic arc between two Atlas [0..100] coordinates,
 * elevated slightly above the planet surface so routes hug the globe cleanly.
 */
export function sampleGeodesicArc(
  a: [number, number],
  b: [number, number],
  radius = PLANET_GLOBE_RADIUS,
  segments = 16,
  baseLift = 0.012,
  arcBump = 0.018,
): Vec3[] {
  const ua = atlasPercentToSphere(a[0], a[1], 1);
  const ub = atlasPercentToSphere(b[0], b[1], 1);
  const dot = clamp(ua[0] * ub[0] + ua[1] * ub[1] + ua[2] * ub[2], -1, 1);
  const omega = Math.acos(dot);
  const sinOmega = Math.sin(omega);

  // Safe orthogonal midpoint vector for antipodal pairs (omega ~ PI)
  let ortho: Vec3 = [0, 1, 0];
  if (omega > Math.PI - 1e-3) {
    const ref: Vec3 = Math.abs(ua[1]) < 0.9 ? [0, 1, 0] : [1, 0, 0];
    const cx = ua[1] * ref[2] - ua[2] * ref[1];
    const cy = ua[2] * ref[0] - ua[0] * ref[2];
    const cz = ua[0] * ref[1] - ua[1] * ref[0];
    const cl = Math.hypot(cx, cy, cz) || 1;
    ortho = [cx / cl, cy / cl, cz / cl];
  }

  const out: Vec3[] = [];
  const count = Math.max(2, segments);
  const peakLift = arcBump * Math.min(1, omega / Math.PI);
  for (let i = 0; i <= count; i++) {
    const t = i / count;
    let dx: number;
    let dy: number;
    let dz: number;
    if (omega < 1e-4) {
      dx = ua[0] + (ub[0] - ua[0]) * t;
      dy = ua[1] + (ub[1] - ua[1]) * t;
      dz = ua[2] + (ub[2] - ua[2]) * t;
    } else if (omega > Math.PI - 1e-3) {
      const ang = t * Math.PI;
      const ca = Math.cos(ang);
      const sa = Math.sin(ang);
      dx = ua[0] * ca + ortho[0] * sa;
      dy = ua[1] * ca + ortho[1] * sa;
      dz = ua[2] * ca + ortho[2] * sa;
    } else {
      const wa = Math.sin((1 - t) * omega) / sinOmega;
      const wb = Math.sin(t * omega) / sinOmega;
      dx = ua[0] * wa + ub[0] * wb;
      dy = ua[1] * wa + ub[1] * wb;
      dz = ua[2] * wa + ub[2] * wb;
    }
    const len = Math.hypot(dx, dy, dz) || 1;
    const r = radius + baseLift + Math.sin(t * Math.PI) * peakLift;
    out.push([(dx / len) * r, (dy / len) * r, (dz / len) * r]);
  }
  return out;
}

function setDashForStyle(
  hctx: CanvasRenderingContext2D,
  lineStyle: "solid" | "dashed" | "dotted" | undefined,
  dpr: number,
): void {
  if (lineStyle === "dashed") hctx.setLineDash([8 * dpr, 6 * dpr]);
  else if (lineStyle === "dotted") hctx.setLineDash([2 * dpr, 5 * dpr]);
  else hctx.setLineDash([]);
}

function withAlpha(color: string | undefined, alpha: number, fallbackRgb: string): string {
  if (!color) return `rgba(${fallbackRgb}, ${alpha})`;
  const m = /^#([0-9a-f]{6})$/i.exec(color.trim());
  if (!m) return color;
  const n = Number.parseInt(m[1], 16);
  const r = (n >> 16) & 255;
  const g = (n >> 8) & 255;
  const b = n & 255;
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

export type RenderAtlas3DOverlaysParams = {
  hctx: CanvasRenderingContext2D;
  cw: number;
  ch: number;
  dpr: number;
  preset: AtlasBase;
  camera: THREE.PerspectiveCamera;
  projVec: THREE.Vector3;
  samplePinY: (px: number, py: number) => number;
  pins: readonly Atlas3DPin[];
  routes?: readonly Atlas3DRoute[];
  regions?: readonly Atlas3DRegion[];
  labels?: readonly Atlas3DLabel[];
};

export function renderAtlas3DOverlays({
  hctx,
  cw,
  ch,
  dpr,
  preset,
  camera,
  projVec,
  samplePinY,
  pins,
  routes,
  regions,
  labels,
}: RenderAtlas3DOverlaysParams): ProjectedPinHit[] {
  hctx.clearRect(0, 0, cw, ch);
  const isPlanet = preset === "planet";
  const eye: Vec3 = [camera.position.x, camera.position.y, camera.position.z];

  const proj = (x: number, y: number, z: number) => {
    projVec.set(x, y, z).project(camera);
    return {
      x: (projVec.x * 0.5 + 0.5) * cw,
      y: (0.5 - projVec.y * 0.5) * ch,
      visible:
        projVec.z >= -1 &&
        projVec.z <= 1 &&
        projVec.x >= -1.25 &&
        projVec.x <= 1.25 &&
        projVec.y >= -1.25 &&
        projVec.y <= 1.25,
    };
  };

  const pointToWorld = (px: number, py: number, lift = 0): Vec3 => {
    if (isPlanet) return atlasPercentToSphere(px, py, PLANET_GLOBE_RADIUS + lift);
    return atlasPercentToWorld(px, py, samplePinY(px, py) + lift);
  };

  const secondaryHits: ProjectedPinHit[] = [];

  // 1. Real user Regions (spherical polygon outlines on planet, terrain-draped polygons on other 3D presets)
  if (regions?.length) {
    for (const region of regions) {
      if (region.points.length < 3) continue;
      const strokeCol = withAlpha(region.color, region.selected ? 0.96 : 0.82, "205, 138, 110");
      const fillCol = withAlpha(region.color, region.selected ? 0.24 : 0.14, "205, 138, 110");

      hctx.save();
      hctx.strokeStyle = strokeCol;
      hctx.fillStyle = fillCol;
      hctx.lineWidth = (region.selected ? 2.6 : 1.8) * dpr;

      if (isPlanet) {
        const ringPts: Array<{ x: number; y: number; visible: boolean }> = [];
        let allVisible = true;
        for (let i = 0; i < region.points.length; i++) {
          const a = region.points[i];
          const b = region.points[(i + 1) % region.points.length];
          const arc = sampleGeodesicArc(a, b, PLANET_GLOBE_RADIUS, 10, 0.008, 0.004);
          for (let s = 0; s < arc.length - 1; s++) {
            const p3 = arc[s];
            const vis = isSpherePointVisible(p3, eye, -0.02);
            const pt = proj(p3[0], p3[1], p3[2]);
            const ok = vis && pt.visible;
            if (!ok) allVisible = false;
            ringPts.push({ x: pt.x, y: pt.y, visible: ok });
          }
        }
        if (allVisible && ringPts.length >= 3) {
          hctx.beginPath();
          hctx.moveTo(ringPts[0].x, ringPts[0].y);
          for (let i = 1; i < ringPts.length; i++) hctx.lineTo(ringPts[i].x, ringPts[i].y);
          hctx.closePath();
          hctx.fill();
          hctx.stroke();
        } else {
          hctx.beginPath();
          let open = false;
          for (let i = 0; i <= ringPts.length; i++) {
            const p = ringPts[i % ringPts.length];
            if (!p.visible) {
              open = false;
              continue;
            }
            if (!open) {
              hctx.moveTo(p.x, p.y);
              open = true;
            } else {
              hctx.lineTo(p.x, p.y);
            }
          }
          hctx.stroke();
        }
      } else {
        const projected: Array<{ x: number; y: number }> = [];
        let allVisible = true;
        for (let i = 0; i < region.points.length; i++) {
          const a = region.points[i];
          const b = region.points[(i + 1) % region.points.length];
          const steps = 6;
          for (let s = 0; s < steps; s++) {
            const f = s / steps;
            const px = a[0] + (b[0] - a[0]) * f;
            const py = a[1] + (b[1] - a[1]) * f;
            const [wx, wy, wz] = pointToWorld(px, py, 0.012);
            const pt = proj(wx, wy, wz);
            if (!pt.visible) {
              allVisible = false;
              break;
            }
            projected.push({ x: pt.x, y: pt.y });
          }
          if (!allVisible) break;
        }
        if (allVisible && projected.length >= 3) {
          hctx.beginPath();
          hctx.moveTo(projected[0].x, projected[0].y);
          for (let i = 1; i < projected.length; i++) hctx.lineTo(projected[i].x, projected[i].y);
          hctx.closePath();
          hctx.fill();
          hctx.stroke();
        }
      }
      hctx.restore();

      if (region.name) {
        let cx = 0;
        let cy = 0;
        for (const [px, py] of region.points) {
          cx += px;
          cy += py;
        }
        cx /= region.points.length;
        cy /= region.points.length;
        const pos = pointToWorld(cx, cy, isPlanet ? 0.016 : 0.024);
        if (!isPlanet || isSpherePointVisible(pos, eye, -0.02)) {
          const pt = proj(pos[0], pos[1], pos[2]);
          if (pt.visible) {
            hctx.save();
            hctx.font = `600 ${Math.round(12 * dpr)}px "Cormorant Garamond", Georgia, serif`;
            hctx.textAlign = "center";
            hctx.textBaseline = "middle";
            hctx.fillStyle = "rgba(18, 13, 10, 0.72)";
            hctx.fillText(region.name.toUpperCase(), pt.x + 1 * dpr, pt.y + 1 * dpr);
            hctx.fillStyle = withAlpha(region.color, 0.94, "243, 232, 220");
            hctx.fillText(region.name.toUpperCase(), pt.x, pt.y);
            hctx.restore();
            if (region.id > 0) secondaryHits.push({ id: region.id, x: pt.x / dpr, y: pt.y / dpr, r: 22 });
          }
        }
      }
    }
  }

  // 2. Real user Routes (great-circle geodesic arcs on planet, terrain-following routes on other presets)
  if (routes?.length) {
    for (const route of routes) {
      if (route.points.length < 2) continue;
      hctx.save();
      hctx.strokeStyle = withAlpha(route.color, route.selected ? 0.98 : 0.88, "205, 138, 110");
      hctx.lineWidth = (route.selected ? 3.2 : 2.3) * dpr;
      hctx.lineCap = "round";
      hctx.lineJoin = "round";
      setDashForStyle(hctx, route.lineStyle, dpr);
      hctx.beginPath();

      let started = false;
      for (let i = 0; i < route.points.length - 1; i++) {
        const a = route.points[i];
        const b = route.points[i + 1];
        if (isPlanet) {
          const arc = sampleGeodesicArc(a, b, PLANET_GLOBE_RADIUS, 18, 0.012, 0.018);
          for (const p3 of arc) {
            if (!isSpherePointVisible(p3, eye, -0.03)) {
              started = false;
              continue;
            }
            const pt = proj(p3[0], p3[1], p3[2]);
            if (!pt.visible) {
              started = false;
              continue;
            }
            if (!started) {
              hctx.moveTo(pt.x, pt.y);
              started = true;
            } else {
              hctx.lineTo(pt.x, pt.y);
            }
          }
        } else {
          const steps = 14;
          for (let s = 0; s <= steps; s++) {
            const f = s / steps;
            const px = a[0] + (b[0] - a[0]) * f;
            const py = a[1] + (b[1] - a[1]) * f;
            const [wx, wy, wz] = pointToWorld(px, py, 0.018);
            const pt = proj(wx, wy, wz);
            if (!pt.visible) {
              started = false;
              continue;
            }
            if (!started) {
              hctx.moveTo(pt.x, pt.y);
              started = true;
            } else {
              hctx.lineTo(pt.x, pt.y);
            }
          }
        }
      }
      hctx.stroke();
      hctx.restore();

      if (route.name) {
        const midIdx = Math.floor(route.points.length / 2);
        const [mx, my] = route.points[midIdx];
        const pos = pointToWorld(mx, my, isPlanet ? 0.028 : 0.032);
        if (!isPlanet || isSpherePointVisible(pos, eye, -0.02)) {
          const pt = proj(pos[0], pos[1], pos[2]);
          if (pt.visible) {
            hctx.save();
            hctx.font = `600 ${Math.round(11.5 * dpr)}px "DM Sans", sans-serif`;
            hctx.textAlign = "center";
            hctx.textBaseline = "middle";
            hctx.fillStyle = "rgba(18, 13, 10, 0.78)";
            hctx.fillText(route.name, pt.x + 1 * dpr, pt.y + 1 * dpr);
            hctx.fillStyle = withAlpha(route.color, 0.96, "243, 232, 220");
            hctx.fillText(route.name, pt.x, pt.y);
            hctx.restore();
            if (route.id > 0) secondaryHits.push({ id: route.id, x: pt.x / dpr, y: pt.y / dpr, r: 20 });
          }
        }
      }
    }
  }

  // 3. Real user Map Labels
  if (labels?.length) {
    for (const lbl of labels) {
      if (!lbl.text.trim()) continue;
      const pos = pointToWorld(lbl.x, lbl.y, isPlanet ? 0.018 : 0.028);
      if (isPlanet && !isSpherePointVisible(pos, eye, -0.02)) continue;
      const pt = proj(pos[0], pos[1], pos[2]);
      if (!pt.visible) continue;

      const sizePx = lbl.fontSize === "lg" ? 17 : lbl.fontSize === "sm" ? 11.5 : 14;
      const italic = lbl.fontStyle === "italic" ? "italic " : "";
      const text = lbl.fontStyle === "caps" ? lbl.text.toUpperCase() : lbl.text;
      hctx.save();
      hctx.font = `${italic}600 ${Math.round(sizePx * dpr)}px "Cormorant Garamond", Georgia, serif`;
      hctx.textAlign = "center";
      hctx.textBaseline = "middle";
      hctx.fillStyle = "rgba(15, 11, 9, 0.82)";
      hctx.fillText(text, pt.x + 1.2 * dpr, pt.y + 1.2 * dpr);
      hctx.fillStyle = lbl.selected
        ? ATLAS_PIN_COLORS.selected
        : withAlpha(lbl.color, 0.96, "243, 232, 220");
      hctx.fillText(text, pt.x, pt.y);
      hctx.restore();
      if (lbl.id > 0) secondaryHits.push({ id: lbl.id, x: pt.x / dpr, y: pt.y / dpr, r: 20 });
    }
  }

  // 4. Story Pins (radial surface stem + back-face horizon occlusion on planet)
  const hitList: ProjectedPinHit[] = [];
  for (const pin of pins) {
    let basePos: Vec3;
    let headPos: Vec3;
    if (isPlanet) {
      basePos = atlasPercentToSphere(pin.x, pin.y, PLANET_GLOBE_RADIUS);
      if (!isSpherePointVisible(basePos, eye, -0.02)) continue;
      headPos = atlasPercentToSphere(pin.x, pin.y, PLANET_GLOBE_RADIUS + 0.085);
    } else {
      const baseY = samplePinY(pin.x, pin.y);
      basePos = atlasPercentToWorld(pin.x, pin.y, baseY);
      headPos = [basePos[0], basePos[1] + 0.12, basePos[2]];
    }

    const baseP = proj(basePos[0], basePos[1], basePos[2]);
    const headP = proj(headPos[0], headPos[1], headPos[2]);
    if (!headP.visible) continue;

    if (baseP.visible) {
      hctx.strokeStyle = "rgba(243, 232, 220, 0.68)";
      hctx.lineWidth = 1.5 * dpr;
      hctx.beginPath();
      hctx.moveTo(baseP.x, baseP.y);
      hctx.lineTo(headP.x, headP.y);
      hctx.stroke();
    }
    const radius = (pin.selected ? 8 : 6.5) * dpr;
    hctx.fillStyle = pin.selected
      ? ATLAS_PIN_COLORS.selected
      : pin.color || ATLAS_PIN_COLORS.normal;
    hctx.strokeStyle = ATLAS_PIN_COLORS.outline;
    hctx.lineWidth = 2 * dpr;
    hctx.beginPath();
    hctx.arc(headP.x, headP.y, radius, 0, Math.PI * 2);
    hctx.fill();
    hctx.stroke();

    hctx.font = `600 ${Math.round(13.5 * dpr)}px "Cormorant Garamond", Georgia, serif`;
    const tw = hctx.measureText(pin.name).width;
    const padX = 10 * dpr;
    const pillH = 22 * dpr;
    const pillY = headP.y - radius - pillH - 6 * dpr;
    hctx.fillStyle = "rgba(29, 21, 17, 0.88)";
    hctx.strokeStyle = pin.selected ? "rgba(205, 138, 110, 0.78)" : "rgba(196, 162, 128, 0.34)";
    hctx.lineWidth = 1 * dpr;
    hctx.beginPath();
    hctx.roundRect(headP.x - tw / 2 - padX, pillY, tw + padX * 2, pillH, 6 * dpr);
    hctx.fill();
    hctx.stroke();
    hctx.fillStyle = ATLAS_PIN_COLORS.outline;
    hctx.textAlign = "center";
    hctx.textBaseline = "middle";
    hctx.fillText(pin.name, headP.x, pillY + pillH / 2);

    hitList.push({ id: pin.id, x: headP.x / dpr, y: headP.y / dpr, r: 22 });
  }

  for (const h of secondaryHits) hitList.push(h);
  return hitList;
}

const OVERLAY_SWATCH_HEX: Record<string, string> = {
  accent: ATLAS_EXPORT_COLORS.swatchAccent,
  ok: ATLAS_EXPORT_COLORS.swatchOk,
  gold: ATLAS_EXPORT_COLORS.swatchGold,
  info: ATLAS_EXPORT_COLORS.swatchInfo,
};

function resolveOverlayColor(swatchRaw?: string, customColor?: string): string | undefined {
  const custom = validHexColor(customColor);
  if (custom) return custom;
  return OVERLAY_SWATCH_HEX[swatchOf(swatchRaw)];
}

function normalizeOverlayFontSize(raw: string | undefined): "sm" | "md" | "lg" {
  if (raw === "xs" || raw === "sm") return "sm";
  if (raw === "lg" || raw === "xl") return "lg";
  return labelFontSizeOf(raw);
}

function normalizeOverlayFontStyle(raw: string | undefined): "serif" | "italic" | "caps" {
  if (raw === "italic") return "italic";
  if (raw === "caps") return "caps";
  return labelFontStyleOf(raw);
}

export type ReaderMarkerOverlaySource = {
  id: number;
  name: string;
  kind: "pin" | "region" | "route" | "label";
  x: number;
  y: number;
  points: MapPoint[];
  attrs?: {
    color?: string;
    swatch?: string;
    line_style?: string;
    font_size?: string;
    font_style?: string;
    label?: string;
  };
  location?: { name: string } | null;
};

/**
 * Convert filtered Reader Atlas markers + sketches + layer flags into
 * structured 3D overlays (pins, routes, regions, labels) with full 2D parity.
 */
export function buildReader3DOverlays(
  visibleMarkers: readonly ReaderMarkerOverlaySource[],
  sketches: readonly SketchShape[],
  layers: Layers,
  selectedMarkerId: number | null,
): {
  pins: Atlas3DPin[];
  routes: Atlas3DRoute[];
  regions: Atlas3DRegion[];
  labels: Atlas3DLabel[];
} {
  const pins: Atlas3DPin[] = [];
  const routes: Atlas3DRoute[] = [];
  const regions: Atlas3DRegion[] = [];
  const labels: Atlas3DLabel[] = [];

  const showPins = layers.pins?.visible !== false;
  const showRoutes = layers.routes?.visible !== false;
  const showRealms = layers.realms?.visible !== false;
  const showLabels = layers.labels?.visible !== false;

  for (const m of visibleMarkers) {
    const color = resolveOverlayColor(m.attrs?.swatch, m.attrs?.color);
    const displayName = m.attrs?.label || m.name || m.location?.name || "";
    const selected = selectedMarkerId === m.id;

    if (m.kind === "pin") {
      if (!showPins) continue;
      pins.push({ id: m.id, name: m.location?.name || m.name, x: m.x, y: m.y, color, selected });
    } else if (m.kind === "route") {
      if (!showRoutes || m.points.length < 2) continue;
      routes.push({
        id: m.id,
        name: showLabels ? displayName : undefined,
        points: m.points,
        color,
        lineStyle: routeLineStyleOf({ line_style: m.attrs?.line_style ?? "" }),
        selected,
      });
    } else if (m.kind === "region") {
      if (!showRealms || m.points.length < 3) continue;
      regions.push({
        id: m.id,
        name: showLabels ? displayName : undefined,
        points: m.points,
        color,
        selected,
      });
    } else if (m.kind === "label") {
      if (!showLabels || !displayName) continue;
      labels.push({
        id: m.id,
        text: displayName,
        x: m.x,
        y: m.y,
        color,
        fontSize: normalizeOverlayFontSize(m.attrs?.font_size),
        fontStyle: normalizeOverlayFontStyle(m.attrs?.font_style),
        selected,
      });
    }
  }

  if (showLabels) {
    sketches.forEach((shape, idx) => {
      if (shape.type !== "label" || !shape.text) return;
      labels.push({
        id: -(idx + 1),
        text: shape.text,
        x: shape.x,
        y: shape.y,
        color: OVERLAY_SWATCH_HEX[shape.swatch],
      });
    });
  }

  return { pins, routes, regions, labels };
}
