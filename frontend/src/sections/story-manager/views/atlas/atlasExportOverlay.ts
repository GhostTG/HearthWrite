import { ATLAS_EXPORT_COLORS } from "../../../../tokens/palettes/atlas";
import type { MapMarkerKind, MapPoint, PinIcon, RouteLineStyle, SketchShape } from "../mapMarkers";
import { validHexColor } from "./atlasMeasure";
import { H, W } from "./engine";
import type { Layers } from "./presets";

export interface AtlasExportMarker {
  id: number;
  name: string;
  kind: MapMarkerKind;
  x: number;
  y: number;
  points: MapPoint[];
  swatch: string;
  customColor?: string;
  icon?: PinIcon;
  curve?: boolean;
  lineStyle?: RouteLineStyle;
  fontSize?: "sm" | "md" | "lg";
  fontStyle?: "serif" | "italic" | "caps";
  rotation?: number;
  labelCurve?: number;
  shown?: boolean;
}

export interface ExportMapRect {
  x: number;
  y: number;
  w: number;
  h: number;
}

/**
 * Compute the 8:5 map plate rect fitted inside an arbitrary export canvas
 * (such as 3840x2160 4K print or 1200x750 web share) with zero cropping.
 */
export function computeExportMapRect(outW: number, outH: number, inset = 56): ExportMapRect {
  const availW = Math.max(64, outW - inset * 2);
  const availH = Math.max(40, outH - inset * 2);
  const stageAspect = W / H;
  let w = availW;
  let h = w / stageAspect;
  if (h > availH) {
    h = availH;
    w = h * stageAspect;
  }
  return {
    x: Math.round((outW - w) * 0.5),
    y: Math.round((outH - h) * 0.5),
    w: Math.round(w),
    h: Math.round(h),
  };
}

export interface CalibratedScaleBar {
  /** Exact calibrated pixel width on the exported map plate. */
  barPx: number;
  /** Formatted distance label ("50 m", "250 m", "1 km", "100 km", etc.). */
  label: string;
  /** Represented ground distance in kilometers. */
  distanceKm: number;
}

/**
 * Compute a cartographically accurate scale bar calibrated to the actual
 * rendered map plate width (`mapRectWidthPx`). Supports sub-kilometer scales
 * cleanly (5 m .. 500 m) as well as regional/world/sector scales (1 km ..).
 */
export function computeCalibratedScaleBar(
  mapWidthKm: number,
  mapRectWidthPx: number,
  targetBarPx: number,
): CalibratedScaleBar {
  const safeKm = Number.isFinite(mapWidthKm) && mapWidthKm > 0 ? mapWidthKm : 1000;
  const safeRectW = Math.max(1, mapRectWidthPx);
  const safeTarget = Math.max(16, Math.min(safeRectW * 0.45, targetBarPx));
  const rawMeters = (safeTarget / safeRectW) * safeKm * 1000;
  const maxMeters = safeKm * 1000 * 0.45;
  const minMeters = Math.max(1, safeKm * 1000 * 0.01);

  const exp = Math.floor(Math.log10(Math.max(1, rawMeters)));
  const candidates: number[] = [];
  for (let e = exp - 1; e <= exp + 1; e++) {
    const pow = 10 ** e;
    const steps = e <= 0 || e === 3 ? [1, 2, 5] : [1, 2, 2.5, 5];
    for (const s of steps) {
      const val = Math.round(s * pow * 1000) / 1000;
      if (val >= 1) candidates.push(val);
    }
  }

  let bestMeters = candidates[0] ?? Math.max(1, Math.round(rawMeters));
  let bestScore = Number.POSITIVE_INFINITY;
  for (const c of candidates) {
    if (c > maxMeters && bestScore < Number.POSITIVE_INFINITY) continue;
    const ratio = c / Math.max(1e-6, rawMeters);
    const score = Math.abs(Math.log(ratio));
    if (c <= maxMeters && c >= minMeters * 0.5 && score < bestScore) {
      bestScore = score;
      bestMeters = c;
    }
  }

  const distanceKm = bestMeters / 1000;
  const barPx = Math.max(
    16,
    Math.min(Math.round(safeRectW * 0.45), Math.round((distanceKm / safeKm) * safeRectW)),
  );
  const label =
    bestMeters < 1000
      ? `${Math.round(bestMeters)} m`
      : `${Math.round(distanceKm).toLocaleString("en-US")} km`;

  return { barPx, label, distanceKm };
}

/**
 * Truncate text cleanly with an ellipsis so long titles never overflow their box.
 */
export function truncateTextToWidth(
  text: string,
  maxWidth: number,
  measure: (candidate: string) => number,
): string {
  const clean = text.trim();
  if (!clean || maxWidth <= 0) return "";
  if (measure(clean) <= maxWidth) return clean;
  const ellipsis = "…";
  if (measure(ellipsis) > maxWidth) return "";
  let lo = 0;
  let hi = clean.length;
  while (lo < hi) {
    const mid = Math.ceil((lo + hi) / 2);
    const candidate = `${clean.slice(0, mid).trimEnd()}${ellipsis}`;
    if (measure(candidate) <= maxWidth) lo = mid;
    else hi = mid - 1;
  }
  return lo > 0 ? `${clean.slice(0, lo).trimEnd()}${ellipsis}` : ellipsis;
}

export function resolveExportSwatchColor(swatch: string, customColor?: string, grayscale = false): string {
  if (grayscale) return ATLAS_EXPORT_COLORS.grayscaleInk;
  const custom = validHexColor(customColor);
  if (custom) return custom;
  switch (swatch) {
    case "ok":
      return ATLAS_EXPORT_COLORS.swatchOk;
    case "gold":
      return ATLAS_EXPORT_COLORS.swatchGold;
    case "info":
      return ATLAS_EXPORT_COLORS.swatchInfo;
    default:
      return ATLAS_EXPORT_COLORS.swatchAccent;
  }
}

function toStagePx(pt: MapPoint, rect: ExportMapRect): [number, number] {
  return [rect.x + (pt[0] / 100) * rect.w, rect.y + (pt[1] / 100) * rect.h];
}

function drawPinGlyph2D(ctx: CanvasRenderingContext2D, icon: PinIcon, cx: number, cy: number, r: number): void {
  const u = r / 8;
  ctx.save();
  ctx.translate(cx - 8 * u, cy - 8 * u);
  ctx.scale(u, u);
  ctx.strokeStyle = ATLAS_EXPORT_COLORS.pinOutline;
  ctx.fillStyle = "none";
  ctx.lineWidth = 1.65;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";
  ctx.beginPath();
  switch (icon) {
    case "keep":
      ctx.moveTo(3, 13.5); ctx.lineTo(13, 13.5);
      ctx.moveTo(4, 13.5); ctx.lineTo(4, 5); ctx.lineTo(6, 5); ctx.lineTo(6, 6.8);
      ctx.lineTo(10, 6.8); ctx.lineTo(10, 5); ctx.lineTo(12, 5); ctx.lineTo(12, 13.5);
      ctx.moveTo(4, 5); ctx.lineTo(4, 3); ctx.lineTo(6, 3); ctx.lineTo(6, 5);
      ctx.moveTo(10, 5); ctx.lineTo(10, 3); ctx.lineTo(12, 3); ctx.lineTo(12, 5);
      break;
    case "port":
      ctx.arc(8, 3.5, 1.5, 0, Math.PI * 2);
      ctx.moveTo(8, 5); ctx.lineTo(8, 13.5);
      ctx.moveTo(5, 7.5); ctx.lineTo(11, 7.5);
      ctx.moveTo(3.5, 10.5); ctx.arc(8, 10.5, 4.5, Math.PI, 0, true);
      break;
    case "ruin":
      ctx.moveTo(2.5, 13.5); ctx.lineTo(13.5, 13.5);
      ctx.moveTo(4, 13.5); ctx.lineTo(4, 6); ctx.lineTo(5.5, 4.5); ctx.lineTo(7, 6); ctx.lineTo(7, 13.5);
      ctx.moveTo(10, 13.5); ctx.lineTo(10, 8.5); ctx.lineTo(12, 7); ctx.lineTo(12, 13.5);
      ctx.moveTo(4, 9); ctx.lineTo(7, 9);
      break;
    case "camp":
      ctx.moveTo(2, 13.5); ctx.lineTo(14, 13.5);
      ctx.moveTo(3, 13.5); ctx.lineTo(8, 4); ctx.lineTo(13, 13.5);
      ctx.moveTo(8, 4); ctx.lineTo(8, 2); ctx.lineTo(10.5, 3); ctx.lineTo(8, 4);
      ctx.moveTo(6.5, 13.5); ctx.lineTo(8, 10); ctx.lineTo(9.5, 13.5);
      break;
    case "peak":
      ctx.moveTo(1.5, 13.5); ctx.lineTo(6.5, 4.5); ctx.lineTo(9.5, 9.7);
      ctx.lineTo(11.3, 7); ctx.lineTo(14.5, 13.5); ctx.closePath();
      break;
    case "shrine":
      ctx.moveTo(8, 2); ctx.lineTo(10, 6); ctx.lineTo(14, 8); ctx.lineTo(10, 10);
      ctx.lineTo(8, 14); ctx.lineTo(6, 10); ctx.lineTo(2, 8); ctx.lineTo(6, 6); ctx.closePath();
      break;
    case "hazard":
      ctx.moveTo(8, 2.2); ctx.lineTo(14, 13); ctx.lineTo(2, 13); ctx.closePath();
      ctx.moveTo(8, 6.5); ctx.lineTo(8, 9.5);
      ctx.moveTo(8, 11.2); ctx.lineTo(8, 11.4);
      break;
    default:
      ctx.moveTo(2, 13.5); ctx.lineTo(14, 13.5);
      ctx.moveTo(3.5, 13.5); ctx.lineTo(3.5, 7); ctx.lineTo(5.5, 5); ctx.lineTo(7.5, 7); ctx.lineTo(7.5, 13.5);
      ctx.moveTo(8.5, 13.5); ctx.lineTo(8.5, 4.5); ctx.lineTo(10.5, 2.5); ctx.lineTo(12.5, 4.5); ctx.lineTo(12.5, 13.5);
      break;
  }
  ctx.stroke();
  ctx.restore();
}

function drawSmoothRouteCanvas(ctx: CanvasRenderingContext2D, pts: Array<[number, number]>, curved: boolean): void {
  if (pts.length < 2) return;
  ctx.beginPath();
  ctx.moveTo(pts[0][0], pts[0][1]);
  if (!curved || pts.length === 2) {
    for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i][0], pts[i][1]);
    return;
  }
  for (let i = 0; i < pts.length - 1; i++) {
    const p0 = pts[Math.max(0, i - 1)];
    const p1 = pts[i];
    const p2 = pts[i + 1];
    const p3 = pts[Math.min(pts.length - 1, i + 2)];
    const cp1x = p1[0] + (p2[0] - p0[0]) / 6;
    const cp1y = p1[1] + (p2[1] - p0[1]) / 6;
    const cp2x = p2[0] - (p3[0] - p1[0]) / 6;
    const cp2y = p2[1] - (p3[1] - p1[1]) / 6;
    ctx.bezierCurveTo(cp1x, cp1y, cp2x, cp2y, p2[0], p2[1]);
  }
}

function drawCurvedText(
  ctx: CanvasRenderingContext2D,
  text: string,
  cx: number,
  cy: number,
  curve: number,
  fontPx: number,
): void {
  const totalW = Math.max(fontPx * 2, ctx.measureText(text).width);
  const half = totalW * 0.5;
  const sag = -curve * Math.min(totalW * 0.34, fontPx * 3.1);
  let cursor = 0;
  for (const ch of text) {
    const cw = ctx.measureText(ch).width;
    const u = Math.max(0, Math.min(1, (cursor + cw * 0.5) / totalW));
    const omt = 1 - u;
    const px = omt * omt * -half + u * u * half;
    const py = 2 * omt * u * sag;
    const tx = 2 * half;
    const ty = 2 * (1 - 2 * u) * sag;
    const ang = Math.atan2(ty, tx);
    ctx.save();
    ctx.translate(cx + px, cy + py);
    ctx.rotate(ang);
    ctx.strokeText(ch, 0, 0);
    ctx.fillText(ch, 0, 0);
    ctx.restore();
    cursor += cw;
  }
}

function drawBadgeLabel(
  ctx: CanvasRenderingContext2D,
  text: string,
  x: number,
  y: number,
  accent: string,
  bg: string,
  ink: string,
  unit: number,
  alpha: number,
  align: "left" | "right" | "center",
): void {
  const fontPx = Math.round(11.5 * unit);
  ctx.save();
  ctx.globalAlpha = alpha;
  ctx.font = `600 ${fontPx}px "DM Sans", sans-serif`;
  const tw = ctx.measureText(text).width;
  const padX = Math.round(7 * unit);
  const padY = Math.round(4 * unit);
  const boxW = tw + padX * 2;
  const boxH = fontPx + padY * 2;
  const bx = align === "left" ? x : align === "right" ? x - boxW : x - boxW * 0.5;
  const by = y - boxH * 0.5;
  const r = Math.max(3, 4 * unit);

  ctx.fillStyle = bg;
  ctx.strokeStyle = accent;
  ctx.lineWidth = Math.max(1.2, 1.4 * unit);
  ctx.beginPath();
  ctx.roundRect(bx, by, boxW, boxH, r);
  ctx.fill();
  ctx.stroke();

  ctx.fillStyle = accent;
  ctx.fillRect(bx, by + r * 0.5, Math.max(2, 2.5 * unit), Math.max(4, boxH - r));

  ctx.fillStyle = ink;
  ctx.textAlign = "left";
  ctx.textBaseline = "middle";
  ctx.fillText(text, bx + padX, by + boxH * 0.52);
  ctx.restore();
}

export function drawCompassRose(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  radius: number,
  grayscale: boolean,
): void {
  ctx.save();
  ctx.translate(cx, cy);
  const ink = grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
  const accent = grayscale ? ATLAS_EXPORT_COLORS.grayscaleFrame : ATLAS_EXPORT_COLORS.swatchGold;
  const bg = grayscale ? ATLAS_EXPORT_COLORS.compassBgGrayscale : ATLAS_EXPORT_COLORS.compassBgColor;

  ctx.fillStyle = bg;
  ctx.strokeStyle = accent;
  ctx.lineWidth = Math.max(1.5, radius * 0.04);
  ctx.beginPath();
  ctx.arc(0, 0, radius * 1.18, 0, Math.PI * 2);
  ctx.fill();
  ctx.stroke();

  ctx.strokeStyle = ink;
  ctx.globalAlpha = 0.4;
  ctx.lineWidth = Math.max(1, radius * 0.025);
  ctx.beginPath();
  ctx.arc(0, 0, radius * 0.92, 0, Math.PI * 2);
  ctx.stroke();
  ctx.globalAlpha = 1;

  for (let i = 0; i < 4; i++) {
    ctx.save();
    ctx.rotate(Math.PI / 4 + i * (Math.PI / 2));
    ctx.fillStyle = accent;
    ctx.beginPath();
    ctx.moveTo(0, -radius * 0.62);
    ctx.lineTo(radius * 0.14, 0);
    ctx.lineTo(0, radius * 0.14);
    ctx.closePath();
    ctx.fill();
    ctx.restore();
  }

  for (let i = 0; i < 4; i++) {
    ctx.save();
    ctx.rotate(i * (Math.PI / 2));
    ctx.fillStyle = i === 0 ? accent : ink;
    ctx.beginPath();
    ctx.moveTo(0, -radius * 0.86);
    ctx.lineTo(radius * 0.18, 0);
    ctx.lineTo(0, 0);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = grayscale ? ATLAS_EXPORT_COLORS.grayscalePaper : ATLAS_EXPORT_COLORS.compassShadowHalf;
    ctx.strokeStyle = ink;
    ctx.lineWidth = Math.max(1, radius * 0.025);
    ctx.beginPath();
    ctx.moveTo(0, -radius * 0.86);
    ctx.lineTo(-radius * 0.18, 0);
    ctx.lineTo(0, 0);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();
    ctx.restore();
  }

  ctx.fillStyle = ink;
  ctx.font = `700 ${Math.round(radius * 0.34)}px "Cormorant Garamond", Georgia, serif`;
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";
  ctx.fillText("N", 0, -radius * 1.02);
  ctx.restore();
}

/**
 * Composite all visible Atlas regions, routes, pins, pin icons, labels, and
 * sketch labels directly onto a Canvas2D context at high DPI.
 */
export function compositeAtlasMarks(
  ctx: CanvasRenderingContext2D,
  rect: ExportMapRect,
  markers: readonly AtlasExportMarker[],
  sketches: readonly SketchShape[],
  layers: Layers | undefined,
  grayscale: boolean,
): void {
  const unit = rect.w / W;
  const layerVis = (id: keyof Layers) => !layers || (layers[id].visible && layers[id].opacity > 0);
  const layerAlpha = (id: keyof Layers) => (layers ? layers[id].opacity : 1);

  ctx.save();
  ctx.beginPath();
  ctx.rect(rect.x, rect.y, rect.w, rect.h);
  ctx.clip();

  if (layerVis("realms")) {
    const baseAlpha = layerAlpha("realms");
    for (const m of markers) {
      if (m.shown === false || m.kind !== "region" || m.points.length < 3) continue;
      const col = resolveExportSwatchColor(m.swatch, m.customColor, grayscale);
      const pts = m.points.map((p) => toStagePx(p, rect));
      ctx.save();
      ctx.beginPath();
      ctx.moveTo(pts[0][0], pts[0][1]);
      for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i][0], pts[i][1]);
      ctx.closePath();
      ctx.globalAlpha = baseAlpha * 0.24;
      ctx.fillStyle = col;
      ctx.fill();
      ctx.globalAlpha = baseAlpha * 0.92;
      ctx.strokeStyle = col;
      ctx.lineWidth = Math.max(2, 2.2 * unit);
      ctx.lineJoin = "round";
      ctx.stroke();
      ctx.restore();
    }
  }

  if (layerVis("routes")) {
    const baseAlpha = layerAlpha("routes");
    for (const m of markers) {
      if (m.shown === false || m.kind !== "route" || m.points.length < 2) continue;
      const col = resolveExportSwatchColor(m.swatch, m.customColor, grayscale);
      const pts = m.points.map((p) => toStagePx(p, rect));
      ctx.save();
      ctx.globalAlpha = baseAlpha * 0.95;
      ctx.strokeStyle = col;
      ctx.lineWidth = Math.max(2.4, 2.8 * unit);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      if (m.lineStyle === "dashed") ctx.setLineDash([10 * unit, 7 * unit]);
      else if (m.lineStyle === "dotted") ctx.setLineDash([2 * unit, 6 * unit]);
      drawSmoothRouteCanvas(ctx, pts, m.curve !== false);
      ctx.stroke();
      ctx.restore();
    }
  }

  if (layerVis("pins")) {
    const baseAlpha = layerAlpha("pins");
    const pinR = Math.max(10, 12.5 * unit);
    for (const m of markers) {
      if (m.shown === false || m.kind !== "pin") continue;
      const [px, py] = toStagePx([m.x, m.y], rect);
      const col = resolveExportSwatchColor(m.swatch, m.customColor, grayscale);
      ctx.save();
      ctx.globalAlpha = baseAlpha;
      ctx.shadowColor = ATLAS_EXPORT_COLORS.pinDropShadow;
      ctx.shadowBlur = 6 * unit;
      ctx.shadowOffsetY = 2 * unit;
      ctx.fillStyle = col;
      ctx.beginPath();
      ctx.arc(px, py, pinR, 0, Math.PI * 2);
      ctx.fill();
      ctx.shadowColor = "transparent";
      ctx.lineWidth = Math.max(1.5, 1.8 * unit);
      ctx.strokeStyle = ATLAS_EXPORT_COLORS.pinOutline;
      ctx.stroke();
      drawPinGlyph2D(ctx, m.icon ?? "city", px, py, pinR * 0.72);
      ctx.restore();
    }
  }

  if (layerVis("labels")) {
    const baseAlpha = layerAlpha("labels");
    const pillBg = grayscale ? ATLAS_EXPORT_COLORS.labelPillBgGrayscale : ATLAS_EXPORT_COLORS.labelPillBgColor;
    const pillInk = grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
    const haloStroke = grayscale ? ATLAS_EXPORT_COLORS.labelHaloGrayscale : ATLAS_EXPORT_COLORS.labelHaloColor;

    for (const sk of sketches) {
      if (sk.type !== "label" || !sk.text.trim()) continue;
      const [sx, sy] = toStagePx([sk.x, sk.y], rect);
      const col = resolveExportSwatchColor(sk.swatch, undefined, grayscale);
      drawBadgeLabel(ctx, sk.text, sx, sy, col, pillBg, pillInk, unit, baseAlpha, "center");
    }

    for (const m of markers) {
      if (m.shown === false || !m.name.trim()) continue;
      const col = resolveExportSwatchColor(m.swatch, m.customColor, grayscale);
      const [mx, my] = toStagePx([m.x, m.y], rect);
      if (m.kind === "label") {
        const basePx = m.fontSize === "lg" ? 21 : m.fontSize === "sm" ? 12.5 : 16;
        const fontPx = Math.round(basePx * unit);
        const text = m.fontStyle === "caps" ? m.name.toUpperCase() : m.name;
        ctx.save();
        ctx.globalAlpha = baseAlpha;
        ctx.font =
          m.fontStyle === "italic"
            ? `italic 600 ${fontPx}px "Lora", Georgia, serif`
            : m.fontStyle === "caps"
              ? `600 ${fontPx}px "DM Sans", sans-serif`
              : `700 ${fontPx}px "Cormorant Garamond", Georgia, serif`;
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.lineJoin = "round";
        ctx.lineWidth = Math.max(2.5, fontPx * 0.18);
        ctx.strokeStyle = haloStroke;
        ctx.fillStyle = grayscale
          ? ATLAS_EXPORT_COLORS.grayscaleInk
          : validHexColor(m.customColor) || ATLAS_EXPORT_COLORS.creamInk;
        const rotRad = ((m.rotation ?? 0) * Math.PI) / 180;
        ctx.translate(mx, my);
        if (rotRad !== 0) ctx.rotate(rotRad);
        if (Math.abs(m.labelCurve ?? 0) >= 0.05) {
          drawCurvedText(ctx, text, 0, 0, m.labelCurve ?? 0, fontPx);
        } else {
          ctx.strokeText(text, 0, 0);
          ctx.fillText(text, 0, 0);
        }
        ctx.restore();
      } else if (m.kind === "pin") {
        const flip = m.x > 74;
        const offset = Math.max(14, 17 * unit);
        drawBadgeLabel(
          ctx,
          m.name,
          flip ? mx - offset : mx + offset,
          my,
          col,
          pillBg,
          pillInk,
          unit,
          baseAlpha,
          flip ? "right" : "left",
        );
      } else {
        drawBadgeLabel(ctx, m.name, mx, my, col, pillBg, pillInk, unit, baseAlpha, "center");
      }
    }
  }

  ctx.restore();
}
