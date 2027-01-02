import type { MapPoint } from "../mapMarkers";
import { calculatePolylineTerrainTravel, TRAVEL_SPEED_KM_PER_DAY } from "./atlasTravel";
import type { WorldSimulation } from "./worldSimTypes";

const ASPECT_Y = 600 / 960;
const HEX_RE = /^#[0-9a-f]{6}$/i;

export function validHexColor(raw: string | undefined): string {
  const value = (raw || "").trim();
  return HEX_RE.test(value) ? value.toLowerCase() : "";
}

export function parsePinPresets(raw: string | undefined): string[] {
  if (!raw) return [];
  const seen = new Set<string>();
  const out: string[] = [];
  for (const part of raw.split(",")) {
    const hex = validHexColor(part);
    if (hex && !seen.has(hex)) {
      seen.add(hex);
      out.push(hex);
    }
    if (out.length >= 12) break;
  }
  return out;
}

export function routeDistanceKm(points: MapPoint[], mapWidthKm = 1000): number {
  if (points.length < 2) return 0;
  const widthKm = Math.max(1, mapWidthKm);
  let normalized = 0;
  for (let i = 1; i < points.length; i += 1) {
    const dx = (points[i][0] - points[i - 1][0]) / 100;
    const dy = ((points[i][1] - points[i - 1][1]) / 100) * ASPECT_Y;
    normalized += Math.hypot(dx, dy);
  }
  return Math.round(normalized * widthKm * 10) / 10;
}

export function travelEstimates(km: number) {
  const safe = Math.max(0, km);
  const fmt = (speedKmPerDay: number) => Math.max(0.1, Math.round((safe / speedKmPerDay) * 10) / 10);
  return {
    footDays: safe ? fmt(TRAVEL_SPEED_KM_PER_DAY.foot) : 0,
    horseDays: safe ? fmt(TRAVEL_SPEED_KM_PER_DAY.horse) : 0,
    shipDays: safe ? fmt(TRAVEL_SPEED_KM_PER_DAY.ship) : 0,
  };
}

export function routeTravelSummary(
  points: MapPoint[],
  mapWidthKm = 1000,
  sim?: WorldSimulation | null,
) {
  const foot = calculatePolylineTerrainTravel(points, mapWidthKm, "foot", sim);
  const horse = calculatePolylineTerrainTravel(points, mapWidthKm, "horse", sim);
  const ship = calculatePolylineTerrainTravel(points, mapWidthKm, "ship", sim);
  const ftl = calculatePolylineTerrainTravel(points, mapWidthKm, "ftl", sim);
  const roundTenths = (days: number) => (foot.distanceKm > 0 ? Math.max(0.1, Math.round(days * 10) / 10) : 0);
  return {
    distanceKm: foot.distanceKm,
    footDays: roundTenths(foot.totalDays),
    horseDays: roundTenths(horse.totalDays),
    shipDays: roundTenths(ship.totalDays),
    ftlHours: ftl.distanceKm > 0 ? Math.max(0.1, Math.round(ftl.totalDays * 24 * 10) / 10) : 0,
    mountainPct: horse.mountainPct,
    forestPct: horse.forestPct,
    waterPct: horse.waterPct,
    terrainSampled: horse.terrainSampled,
    warning: horse.warning,
  };
}

export function hexToHsv(hex: string): [number, number, number] {
  const clean = validHexColor(hex);
  if (!clean) return [16, 0.68, 0.72];
  const r = Number.parseInt(clean.slice(1, 3), 16) / 255;
  const g = Number.parseInt(clean.slice(3, 5), 16) / 255;
  const b = Number.parseInt(clean.slice(5, 7), 16) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const d = max - min;
  let h = 0;
  if (d > 0) {
    if (max === r) h = ((g - b) / d + (g < b ? 6 : 0)) * 60;
    else if (max === g) h = ((b - r) / d + 2) * 60;
    else h = ((r - g) / d + 4) * 60;
  }
  const s = max === 0 ? 0 : d / max;
  return [Math.round(h) % 360, s, max];
}

export function hsvToHex(h: number, s: number, v: number): string {
  const hue = ((h % 360) + 360) % 360;
  const sat = Math.max(0, Math.min(1, s));
  const val = Math.max(0, Math.min(1, v));
  const c = val * sat;
  const x = c * (1 - Math.abs(((hue / 60) % 2) - 1));
  const m = val - c;
  let r = 0, g = 0, b = 0;
  if (hue < 60) { r = c; g = x; }
  else if (hue < 120) { r = x; g = c; }
  else if (hue < 180) { g = c; b = x; }
  else if (hue < 240) { g = x; b = c; }
  else if (hue < 300) { r = x; b = c; }
  else { r = c; b = x; }
  const toHex = (n: number) => Math.round((n + m) * 255).toString(16).padStart(2, "0");
  return `#${toHex(r)}${toHex(g)}${toHex(b)}`;
}
