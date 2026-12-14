import type { MapPoint } from "../mapMarkers";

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
    footDays: safe ? fmt(30) : 0,
    horseDays: safe ? fmt(60) : 0,
    shipDays: safe ? fmt(180) : 0,
  };
}
