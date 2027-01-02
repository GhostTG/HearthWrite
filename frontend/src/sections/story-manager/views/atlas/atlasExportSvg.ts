import { ATLAS_EXPORT_COLORS } from "../../../../tokens/palettes/atlas";
import type { MapPoint, PinIcon, SketchShape } from "../mapMarkers";
import { validHexColor } from "./atlasMeasure";
import {
  buildExportFilename,
  computeCalibratedScaleBar,
  computeExportMapRect,
  downloadBlobFile,
  renderExportBaseCanvas,
  resolveExportSwatchColor,
  truncateTextToWidth,
  type AtlasExportMarker,
  type AtlasPrintOptions,
  type ExportMapRect,
} from "./atlasExport";
import { W } from "./engine";
import type { Layers } from "./presets";

export interface AtlasSvgOptions extends AtlasPrintOptions {
  /** Optional pre-rendered base plate data URL (overrides canvas rendering in tests). */
  baseImageHref?: string;
}

export interface AtlasSvgMarkupOptions {
  width?: number;
  height?: number;
  title: string;
  mapWidthKm: number;
  grayscale: boolean;
  cartouche: boolean;
  /** Preview-only flag; intentionally never rendered into print SVG output. */
  bookGutter?: boolean;
  markers?: readonly AtlasExportMarker[];
  sketches?: readonly SketchShape[];
  layers?: Layers;
  watermark?: boolean;
  baseImageHref?: string;
}

function fmt(n: number): string {
  return String(Math.round(n * 100) / 100);
}

function escapeXml(raw: string): string {
  return raw
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&apos;");
}

function approxTextWidth(text: string, fontPx: number, uppercase = false): number {
  const factor = uppercase ? 0.64 : 0.56;
  return text.length * fontPx * factor;
}

function toStagePx(pt: MapPoint, rect: ExportMapRect): [number, number] {
  return [rect.x + (pt[0] / 100) * rect.w, rect.y + (pt[1] / 100) * rect.h];
}

function buildRoutePathD(pts: Array<[number, number]>, curved: boolean): string {
  if (pts.length < 2) return "";
  if (!curved || pts.length === 2) {
    return `M ${pts.map(([x, y]) => `${fmt(x)} ${fmt(y)}`).join(" L ")}`;
  }
  let d = `M ${fmt(pts[0][0])} ${fmt(pts[0][1])}`;
  for (let i = 0; i < pts.length - 1; i++) {
    const p0 = pts[Math.max(0, i - 1)];
    const p1 = pts[i];
    const p2 = pts[i + 1];
    const p3 = pts[Math.min(pts.length - 1, i + 2)];
    const cp1x = p1[0] + (p2[0] - p0[0]) / 6;
    const cp1y = p1[1] + (p2[1] - p0[1]) / 6;
    const cp2x = p2[0] - (p3[0] - p1[0]) / 6;
    const cp2y = p2[1] - (p3[1] - p1[1]) / 6;
    d += ` C ${fmt(cp1x)} ${fmt(cp1y)}, ${fmt(cp2x)} ${fmt(cp2y)}, ${fmt(p2[0])} ${fmt(p2[1])}`;
  }
  return d;
}

function pinGlyphSvgMarkup(icon: PinIcon, cx: number, cy: number, r: number): string {
  const u = r / 8;
  const tx = fmt(cx - 8 * u);
  const ty = fmt(cy - 8 * u);
  const stroke = ATLAS_EXPORT_COLORS.pinOutline;
  let body: string;
  switch (icon) {
    case "keep":
      body = `<path d="M 3 13.5 H 13 M 4 13.5 V 5 H 6 V 6.8 H 10 V 5 H 12 V 13.5 M 4 5 V 3 H 6 V 5 M 10 5 V 3 H 12 V 5" />`;
      break;
    case "port":
      body = `<circle cx="8" cy="3.5" r="1.5" /><path d="M 8 5 V 13.5 M 5 7.5 H 11 M 3.5 10.5 A 4.5 4.5 0 0 0 12.5 10.5" />`;
      break;
    case "ruin":
      body = `<path d="M 2.5 13.5 H 13.5 M 4 13.5 V 6 L 5.5 4.5 L 7 6 V 13.5 M 10 13.5 V 8.5 L 12 7 V 13.5 M 4 9 H 7" />`;
      break;
    case "camp":
      body = `<path d="M 2 13.5 H 14 M 3 13.5 L 8 4 L 13 13.5 M 8 4 V 2 L 10.5 3 L 8 4 M 6.5 13.5 L 8 10 L 9.5 13.5" />`;
      break;
    case "peak":
      body = `<path d="M 1.5 13.5 L 6.5 4.5 L 9.5 9.7 L 11.3 7 L 14.5 13.5 Z" />`;
      break;
    case "shrine":
      body = `<path d="M 8 2 L 10 6 L 14 8 L 10 10 L 8 14 L 6 10 L 2 8 L 6 6 Z" />`;
      break;
    case "hazard":
      body = `<path d="M 8 2.2 L 14 13 H 2 Z M 8 6.5 V 9.5 M 8 11.2 V 11.4" />`;
      break;
    default:
      body = `<path d="M 2 13.5 H 14 M 3.5 13.5 V 7 L 5.5 5 L 7.5 7 V 13.5 M 8.5 13.5 V 4.5 L 10.5 2.5 L 12.5 4.5 V 13.5" />`;
      break;
  }
  return `<g transform="translate(${tx} ${ty}) scale(${fmt(u)})" fill="none" stroke="${stroke}" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">${body}</g>`;
}

function renderSvgBadgeLabel(
  text: string,
  x: number,
  y: number,
  accent: string,
  bg: string,
  ink: string,
  unit: number,
  alpha: number,
  align: "left" | "right" | "center",
): string {
  const fontPx = Math.round(11.5 * unit);
  const tw = approxTextWidth(text, fontPx);
  const padX = Math.round(7 * unit);
  const padY = Math.round(4 * unit);
  const boxW = tw + padX * 2;
  const boxH = fontPx + padY * 2;
  const bx = align === "left" ? x : align === "right" ? x - boxW : x - boxW * 0.5;
  const by = y - boxH * 0.5;
  const r = Math.max(3, 4 * unit);
  const barW = Math.max(2, 2.5 * unit);
  return [
    `<g opacity="${fmt(alpha)}">`,
    `<rect x="${fmt(bx)}" y="${fmt(by)}" width="${fmt(boxW)}" height="${fmt(boxH)}" rx="${fmt(r)}" fill="${bg}" stroke="${accent}" stroke-width="${fmt(Math.max(1.2, 1.4 * unit))}" />`,
    `<rect x="${fmt(bx)}" y="${fmt(by + r * 0.5)}" width="${fmt(barW)}" height="${fmt(Math.max(4, boxH - r))}" fill="${accent}" />`,
    `<text x="${fmt(bx + padX)}" y="${fmt(by + boxH * 0.52)}" fill="${ink}" font-family="'DM Sans', sans-serif" font-size="${fontPx}" font-weight="600" dominant-baseline="middle">${escapeXml(text)}</text>`,
    `</g>`,
  ].join("");
}

function renderSvgCompassRose(cx: number, cy: number, radius: number, grayscale: boolean): string {
  const ink = grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
  const accent = grayscale ? ATLAS_EXPORT_COLORS.grayscaleFrame : ATLAS_EXPORT_COLORS.swatchGold;
  const bg = grayscale ? ATLAS_EXPORT_COLORS.compassBgGrayscale : ATLAS_EXPORT_COLORS.compassBgColor;
  const shadowFill = grayscale ? ATLAS_EXPORT_COLORS.grayscalePaper : ATLAS_EXPORT_COLORS.compassShadowHalf;

  const minorPoints = [45, 135, 225, 315]
    .map(
      (deg) =>
        `<polygon points="0,${fmt(-radius * 0.62)} ${fmt(radius * 0.14)},0 0,${fmt(radius * 0.14)}" fill="${accent}" transform="rotate(${deg})" />`,
    )
    .join("");

  const majorPoints = [0, 90, 180, 270]
    .map((deg, idx) => {
      const rightFill = idx === 0 ? accent : ink;
      return [
        `<g transform="rotate(${deg})">`,
        `<polygon points="0,${fmt(-radius * 0.86)} ${fmt(radius * 0.18)},0 0,0" fill="${rightFill}" />`,
        `<polygon points="0,${fmt(-radius * 0.86)} ${fmt(-radius * 0.18)},0 0,0" fill="${shadowFill}" stroke="${ink}" stroke-width="${fmt(Math.max(1, radius * 0.025))}" />`,
        `</g>`,
      ].join("");
    })
    .join("");

  return [
    `<g id="atlas-compass-rose" transform="translate(${fmt(cx)} ${fmt(cy)})">`,
    `<circle cx="0" cy="0" r="${fmt(radius * 1.18)}" fill="${bg}" stroke="${accent}" stroke-width="${fmt(Math.max(1.5, radius * 0.04))}" />`,
    `<circle cx="0" cy="0" r="${fmt(radius * 0.92)}" fill="none" stroke="${ink}" stroke-opacity="0.4" stroke-width="${fmt(Math.max(1, radius * 0.025))}" />`,
    minorPoints,
    majorPoints,
    `<text x="0" y="${fmt(-radius * 1.02)}" fill="${ink}" font-family="'Cormorant Garamond', serif" font-size="${Math.round(radius * 0.34)}" font-weight="700" text-anchor="middle" dominant-baseline="middle">N</text>`,
    `</g>`,
  ].join("");
}

/**
 * Pure print-ready SVG document builder combining an embedded high-DPI raster
 * base plate with crisp vector regions, Catmull-Rom routes, curved labels,
 * vector pin markers, compass rose, title cartouche, and calibrated scale bar.
 */
export function buildAtlasSvgMarkup(opts: AtlasSvgMarkupOptions): string {
  const outW = opts.width ?? 3840;
  const outH = opts.height ?? 2160;
  const unit = outW / 3840;
  const inset = Math.round(52 * unit);
  const mapRect = computeExportMapRect(outW, outH, inset);
  const markUnit = mapRect.w / W;
  const markers = opts.markers ?? [];
  const sketches = opts.sketches ?? [];
  const layers = opts.layers;
  const layerVis = (id: keyof Layers) => !layers || (layers[id].visible && layers[id].opacity > 0);
  const layerAlpha = (id: keyof Layers) => (layers ? layers[id].opacity : 1);

  const matFill = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscalePaper : ATLAS_EXPORT_COLORS.archivalMat;
  const defs: string[] = [
    `<clipPath id="atlas-map-clip"><rect x="${mapRect.x}" y="${mapRect.y}" width="${mapRect.w}" height="${mapRect.h}" /></clipPath>`,
  ];
  if (opts.grayscale) {
    defs.push(
      `<filter id="atlas-grayscale"><feColorMatrix type="saturate" values="0" /><feComponentTransfer><feFuncR type="linear" slope="1.16" intercept="-0.04" /><feFuncG type="linear" slope="1.16" intercept="-0.04" /><feFuncB type="linear" slope="1.16" intercept="-0.04" /></feComponentTransfer></filter>`,
    );
  }

  const regionNodes: string[] = [];
  if (layerVis("realms")) {
    const baseAlpha = layerAlpha("realms");
    for (const m of markers) {
      if (m.shown === false || m.kind !== "region" || m.points.length < 3) continue;
      const col = resolveExportSwatchColor(m.swatch, m.customColor, opts.grayscale);
      const pts = m.points.map((p) => toStagePx(p, mapRect));
      const pointsAttr = pts.map(([x, y]) => `${fmt(x)},${fmt(y)}`).join(" ");
      regionNodes.push(
        `<polygon points="${pointsAttr}" fill="${col}" fill-opacity="${fmt(baseAlpha * 0.24)}" stroke="${col}" stroke-opacity="${fmt(baseAlpha * 0.92)}" stroke-width="${fmt(Math.max(2, 2.2 * markUnit))}" stroke-linejoin="round" />`,
      );
    }
  }

  const routeNodes: string[] = [];
  if (layerVis("routes")) {
    const baseAlpha = layerAlpha("routes");
    for (const m of markers) {
      if (m.shown === false || m.kind !== "route" || m.points.length < 2) continue;
      const col = resolveExportSwatchColor(m.swatch, m.customColor, opts.grayscale);
      const pts = m.points.map((p) => toStagePx(p, mapRect));
      const d = buildRoutePathD(pts, m.curve !== false);
      const dash =
        m.lineStyle === "dashed"
          ? ` stroke-dasharray="${fmt(10 * markUnit)} ${fmt(7 * markUnit)}"`
          : m.lineStyle === "dotted"
            ? ` stroke-dasharray="${fmt(2 * markUnit)} ${fmt(6 * markUnit)}"`
            : "";
      routeNodes.push(
        `<path d="${d}" fill="none" stroke="${col}" stroke-opacity="${fmt(baseAlpha * 0.95)}" stroke-width="${fmt(Math.max(2.4, 2.8 * markUnit))}" stroke-linecap="round" stroke-linejoin="round"${dash} />`,
      );
    }
  }

  const pinNodes: string[] = [];
  if (layerVis("pins")) {
    const baseAlpha = layerAlpha("pins");
    const pinR = Math.max(10, 12.5 * markUnit);
    for (const m of markers) {
      if (m.shown === false || m.kind !== "pin") continue;
      const [px, py] = toStagePx([m.x, m.y], mapRect);
      const col = resolveExportSwatchColor(m.swatch, m.customColor, opts.grayscale);
      pinNodes.push(
        [
          `<g opacity="${fmt(baseAlpha)}">`,
          `<circle cx="${fmt(px)}" cy="${fmt(py + 2 * markUnit)}" r="${fmt(pinR)}" fill="${ATLAS_EXPORT_COLORS.pinDropShadow}" />`,
          `<circle cx="${fmt(px)}" cy="${fmt(py)}" r="${fmt(pinR)}" fill="${col}" stroke="${ATLAS_EXPORT_COLORS.pinOutline}" stroke-width="${fmt(Math.max(1.5, 1.8 * markUnit))}" />`,
          pinGlyphSvgMarkup(m.icon ?? "city", px, py, pinR * 0.72),
          `</g>`,
        ].join(""),
      );
    }
  }

  const labelNodes: string[] = [];
  if (layerVis("labels")) {
    const baseAlpha = layerAlpha("labels");
    const pillBg = opts.grayscale
      ? ATLAS_EXPORT_COLORS.labelPillBgGrayscale
      : ATLAS_EXPORT_COLORS.labelPillBgColor;
    const pillInk = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
    const haloStroke = opts.grayscale
      ? ATLAS_EXPORT_COLORS.labelHaloGrayscale
      : ATLAS_EXPORT_COLORS.labelHaloColor;

    for (const sk of sketches) {
      if (sk.type !== "label" || !sk.text.trim()) continue;
      const [sx, sy] = toStagePx([sk.x, sk.y], mapRect);
      const col = resolveExportSwatchColor(sk.swatch, undefined, opts.grayscale);
      labelNodes.push(renderSvgBadgeLabel(sk.text, sx, sy, col, pillBg, pillInk, markUnit, baseAlpha, "center"));
    }

    for (const m of markers) {
      if (m.shown === false || !m.name.trim()) continue;
      const col = resolveExportSwatchColor(m.swatch, m.customColor, opts.grayscale);
      const [mx, my] = toStagePx([m.x, m.y], mapRect);
      if (m.kind === "label") {
        const basePx = m.fontSize === "lg" ? 21 : m.fontSize === "sm" ? 12.5 : 16;
        const fontPx = Math.round(basePx * markUnit);
        const text = m.fontStyle === "caps" ? m.name.toUpperCase() : m.name;
        const fontFamily =
          m.fontStyle === "italic"
            ? "'Lora', serif"
            : m.fontStyle === "caps"
              ? "'DM Sans', sans-serif"
              : "'Cormorant Garamond', serif";
        const fontWeight = m.fontStyle === "italic" || m.fontStyle === "caps" ? "600" : "700";
        const fontStyleAttr = m.fontStyle === "italic" ? ' font-style="italic"' : "";
        const fill = opts.grayscale
          ? ATLAS_EXPORT_COLORS.grayscaleInk
          : validHexColor(m.customColor) || ATLAS_EXPORT_COLORS.creamInk;
        const haloW = fmt(Math.max(2.5, fontPx * 0.18));
        const rot = m.rotation ?? 0;
        const transform =
          rot !== 0 ? `translate(${fmt(mx)} ${fmt(my)}) rotate(${fmt(rot)})` : `translate(${fmt(mx)} ${fmt(my)})`;

        if (Math.abs(m.labelCurve ?? 0) >= 0.05) {
          const curve = m.labelCurve ?? 0;
          const totalW = Math.max(fontPx * 2.5, approxTextWidth(text, fontPx, m.fontStyle === "caps") * 1.15);
          const half = totalW * 0.5;
          const sag = -curve * Math.min(totalW * 0.34, fontPx * 3.1);
          const pathId = `atlas-svg-curve-${m.id}`;
          defs.push(
            `<path id="${pathId}" d="M ${fmt(-half)} 0 Q 0 ${fmt(sag)} ${fmt(half)} 0" fill="none" />`,
          );
          labelNodes.push(
            [
              `<g transform="${transform}" opacity="${fmt(baseAlpha)}">`,
              `<text fill="${fill}" stroke="${haloStroke}" stroke-width="${haloW}" paint-order="stroke" stroke-linejoin="round" font-family="${fontFamily}" font-size="${fontPx}" font-weight="${fontWeight}"${fontStyleAttr} text-anchor="middle" dominant-baseline="middle">`,
              `<textPath href="#${pathId}" startOffset="50%">${escapeXml(text)}</textPath>`,
              `</text>`,
              `</g>`,
            ].join(""),
          );
        } else {
          labelNodes.push(
            [
              `<g transform="${transform}" opacity="${fmt(baseAlpha)}">`,
              `<text x="0" y="0" fill="${fill}" stroke="${haloStroke}" stroke-width="${haloW}" paint-order="stroke" stroke-linejoin="round" font-family="${fontFamily}" font-size="${fontPx}" font-weight="${fontWeight}"${fontStyleAttr} text-anchor="middle" dominant-baseline="middle">${escapeXml(text)}</text>`,
              `</g>`,
            ].join(""),
          );
        }
      } else if (m.kind === "pin") {
        const flip = m.x > 74;
        const offset = Math.max(14, 17 * markUnit);
        labelNodes.push(
          renderSvgBadgeLabel(
            m.name,
            flip ? mx - offset : mx + offset,
            my,
            col,
            pillBg,
            pillInk,
            markUnit,
            baseAlpha,
            flip ? "right" : "left",
          ),
        );
      } else {
        labelNodes.push(renderSvgBadgeLabel(m.name, mx, my, col, pillBg, pillInk, markUnit, baseAlpha, "center"));
      }
    }
  }

  const outer = Math.round(30 * unit);
  const inner = Math.round(42 * unit);
  const frameStroke = opts.grayscale
    ? ATLAS_EXPORT_COLORS.frameBorderGrayscale
    : ATLAS_EXPORT_COLORS.frameBorderColor;

  const compassR = Math.round(72 * unit);
  const compassSvg = renderSvgCompassRose(
    mapRect.x + mapRect.w - compassR - Math.round(46 * unit),
    mapRect.y + compassR + Math.round(46 * unit),
    compassR,
    opts.grayscale,
  );

  let cartoucheSvg = "";
  if (opts.cartouche && opts.title.trim()) {
    const rawTitle = opts.title.trim();
    const fontPx = Math.round(58 * unit);
    const padX = Math.round(44 * unit);
    const measured = approxTextWidth(rawTitle, fontPx);
    const boxW = Math.min(
      Math.round(mapRect.w * 0.56),
      Math.max(Math.round(420 * unit), Math.round(measured + padX * 2 + 22 * unit)),
    );
    const boxH = Math.round(122 * unit);
    const cx = mapRect.x + Math.round(38 * unit);
    const cy = mapRect.y + Math.round(36 * unit);
    const maxTextW = Math.max(40, boxW - padX * 2);
    const fittedTitle = truncateTextToWidth(rawTitle, maxTextW, (s) => approxTextWidth(s, fontPx));
    const boxFill = opts.grayscale
      ? ATLAS_EXPORT_COLORS.cartoucheBgGrayscale
      : ATLAS_EXPORT_COLORS.cartoucheBgColor;
    const boxStroke = opts.grayscale
      ? ATLAS_EXPORT_COLORS.cartoucheBorderGrayscale
      : ATLAS_EXPORT_COLORS.cartoucheBorderColor;
    const textFill = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleFrame : ATLAS_EXPORT_COLORS.creamInk;
    cartoucheSvg = [
      `<g id="atlas-cartouche">`,
      `<rect x="${cx}" y="${cy}" width="${boxW}" height="${boxH}" rx="${Math.round(14 * unit)}" fill="${boxFill}" stroke="${boxStroke}" stroke-width="${fmt(Math.max(1.5, 3 * unit))}" />`,
      `<text x="${cx + padX}" y="${fmt(cy + boxH * 0.52)}" fill="${textFill}" font-family="'Cormorant Garamond', serif" font-size="${fontPx}" font-weight="600" dominant-baseline="middle">${escapeXml(fittedTitle)}</text>`,
      `</g>`,
    ].join("");
  }

  const scaleBar = computeCalibratedScaleBar(opts.mapWidthKm, mapRect.w, Math.round(320 * unit));
  const barW = scaleBar.barPx;
  const barH = Math.max(5, Math.round(12 * unit));
  const bx = mapRect.x + Math.round(52 * unit);
  const by = mapRect.y + mapRect.h - Math.round(64 * unit);
  const scaleBg = opts.grayscale ? ATLAS_EXPORT_COLORS.scaleBgGrayscale : ATLAS_EXPORT_COLORS.scaleBgColor;
  const barInk = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
  const scaleFontPx = Math.round(24 * unit);
  const scaleSvg = [
    `<g id="atlas-scale-bar">`,
    `<rect x="${bx - Math.round(20 * unit)}" y="${by - Math.round(42 * unit)}" width="${barW + Math.round(44 * unit)}" height="${Math.round(70 * unit)}" rx="${Math.round(10 * unit)}" fill="${scaleBg}" />`,
    `<rect x="${bx}" y="${by}" width="${fmt(barW * 0.25)}" height="${barH}" fill="${barInk}" />`,
    `<rect x="${fmt(bx + barW * 0.5)}" y="${by}" width="${fmt(barW * 0.25)}" height="${barH}" fill="${barInk}" />`,
    `<rect x="${bx}" y="${by}" width="${barW}" height="${barH}" fill="none" stroke="${barInk}" stroke-width="${fmt(Math.max(1.2, 2 * unit))}" />`,
    `<text x="${bx}" y="${by - Math.round(12 * unit)}" fill="${barInk}" font-family="'DM Sans', sans-serif" font-size="${scaleFontPx}" font-weight="700" text-anchor="start">0</text>`,
    `<text x="${bx + barW}" y="${by - Math.round(12 * unit)}" fill="${barInk}" font-family="'DM Sans', sans-serif" font-size="${scaleFontPx}" font-weight="700" text-anchor="end">${escapeXml(scaleBar.label)}</text>`,
    `</g>`,
  ].join("");

  const watermarkSvg = opts.watermark
    ? `<text id="atlas-watermark" x="${mapRect.x + mapRect.w - Math.round(28 * unit)}" y="${mapRect.y + mapRect.h - Math.round(24 * unit)}" fill="${opts.grayscale ? ATLAS_EXPORT_COLORS.watermarkGrayscale : ATLAS_EXPORT_COLORS.watermarkColor}" font-family="'DM Sans', sans-serif" font-size="${Math.max(11, Math.round(28 * unit))}" font-weight="600" text-anchor="end">HearthWrite Atlas</text>`
    : "";

  const baseImageSvg = opts.baseImageHref
    ? `<image href="${escapeXml(opts.baseImageHref)}" x="${mapRect.x}" y="${mapRect.y}" width="${mapRect.w}" height="${mapRect.h}" preserveAspectRatio="none"${opts.grayscale ? ' filter="url(#atlas-grayscale)"' : ""} />`
    : "";

  return [
    `<?xml version="1.0" encoding="UTF-8"?>`,
    `<svg xmlns="http://www.w3.org/2000/svg" width="${outW}" height="${outH}" viewBox="0 0 ${outW} ${outH}">`,
    `<defs>${defs.join("")}</defs>`,
    `<rect x="0" y="0" width="${outW}" height="${outH}" fill="${matFill}" />`,
    baseImageSvg,
    `<g id="atlas-vector-overlay" clip-path="url(#atlas-map-clip)">`,
    `<g id="atlas-regions">${regionNodes.join("")}</g>`,
    `<g id="atlas-routes">${routeNodes.join("")}</g>`,
    `<g id="atlas-pins">${pinNodes.join("")}</g>`,
    `<g id="atlas-labels">${labelNodes.join("")}</g>`,
    `</g>`,
    `<g id="atlas-frame" fill="none" stroke="${frameStroke}">`,
    `<rect x="${outer}" y="${outer}" width="${outW - outer * 2}" height="${outH - outer * 2}" stroke-width="${fmt(Math.max(2, 4 * unit))}" />`,
    `<rect x="${inner}" y="${inner}" width="${outW - inner * 2}" height="${outH - inner * 2}" stroke-width="${fmt(Math.max(1, 1.5 * unit))}" />`,
    `</g>`,
    compassSvg,
    cartoucheSvg,
    scaleSvg,
    watermarkSvg,
    `</svg>`,
  ]
    .filter(Boolean)
    .join("\n");
}

/**
 * Exports any HearthWrite Atlas map as a print-ready hybrid vector `.svg` file
 * embedding the high-DPI raster base plate beneath true crisp vector regions,
 * Catmull-Rom routes, curved labels, vector pin markers, compass rose, title
 * cartouche, and calibrated scale bar.
 */
export async function exportAtlasSvg(opts: AtlasSvgOptions): Promise<string> {
  const outW = opts.width ?? 3840;
  const outH = opts.height ?? 2160;
  const unit = outW / 3840;
  const inset = Math.round(52 * unit);
  const mapRect = computeExportMapRect(outW, outH, inset);

  let baseImageHref = opts.baseImageHref;
  if (!baseImageHref) {
    const baseCanvas = await renderExportBaseCanvas(
      opts.sceneSpec,
      opts.sourceCanvas,
      mapRect.w,
      mapRect.h,
    );
    if (baseCanvas && typeof baseCanvas.toDataURL === "function") {
      try {
        baseImageHref = baseCanvas.toDataURL("image/png");
      } catch {
        baseImageHref = undefined;
      }
    }
  }

  const svg = buildAtlasSvgMarkup({
    width: outW,
    height: outH,
    title: opts.title,
    mapWidthKm: opts.mapWidthKm,
    grayscale: opts.grayscale,
    cartouche: opts.cartouche,
    markers: opts.markers,
    sketches: opts.sketches,
    layers: opts.layers,
    watermark: opts.watermark,
    baseImageHref,
  });

  if (opts.download !== false && typeof Blob !== "undefined" && typeof URL !== "undefined" && typeof URL.createObjectURL === "function") {
    const blob = new Blob([svg], { type: "image/svg+xml;charset=utf-8" });
    const filename = buildExportFilename(opts.title, opts.filenameSuffix ?? "print-vector", "svg");
    downloadBlobFile(blob, filename);
  }

  return svg;
}
