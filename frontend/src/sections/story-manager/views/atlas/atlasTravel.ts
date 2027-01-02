import type { WorldSimulation } from "./worldSimTypes";

export type TravelMode = "foot" | "horse" | "wagon" | "ship" | "airship" | "ftl";

export interface TravelModeDef {
  id: TravelMode;
  label: string;
  baseKmPerDay: number;
  landOnly: boolean;
  waterOnly: boolean;
  ignoresTerrain?: boolean;
  spaceMode?: boolean;
}

export const TRAVEL_MODES: ReadonlyArray<TravelModeDef> = [
  { id: "foot", label: "On Foot", baseKmPerDay: 30, landOnly: true, waterOnly: false },
  { id: "horse", label: "Horseback", baseKmPerDay: 60, landOnly: true, waterOnly: false },
  { id: "wagon", label: "Wagon", baseKmPerDay: 24, landOnly: true, waterOnly: false },
  { id: "ship", label: "Sailing Ship", baseKmPerDay: 180, landOnly: false, waterOnly: true },
  { id: "airship", label: "Airship", baseKmPerDay: 420, landOnly: false, waterOnly: false, ignoresTerrain: true },
  { id: "ftl", label: "FTL Jump", baseKmPerDay: 240000, landOnly: false, waterOnly: false, ignoresTerrain: true, spaceMode: true },
];

export const TRAVEL_SPEED_KM_PER_DAY: Record<TravelMode, number> = {
  foot: 30,
  horse: 60,
  wagon: 24,
  ship: 180,
  airship: 420,
  ftl: 240000,
};

export function travelModesForContext(preset?: string, setting?: string): ReadonlyArray<TravelModeDef> {
  const allowSpace = setting === "scifi" || preset === "orbital" || preset === "planet";
  return allowSpace ? TRAVEL_MODES : TRAVEL_MODES.filter((m) => !m.spaceMode);
}

export interface TravelBreakdown {
  distanceKm: number;
  totalDays: number;
  days: number;
  hours: number;
  mountainPct: number;
  forestPct: number;
  waterPct: number;
  warning: string;
  terrainSampled: boolean;
}

const ASPECT_Y = 600 / 960;

export function formatTravelDuration(days: number, hours: number): string {
  if (days <= 0 && hours <= 0) return "<1h";
  if (days <= 0) return `${hours}h`;
  if (hours <= 0) return `${days}d`;
  return `${days}d ${hours}h`;
}

/**
 * Samples terrain heightfield & biomes along a polyline of [0..100] map points
 * to compute realistic slope- and biome-weighted travel time across all segments.
 */
export function calculatePolylineTerrainTravel(
  points: ReadonlyArray<readonly [number, number]>,
  mapWidthKm: number,
  modeId: TravelMode,
  sim?: WorldSimulation | null,
): TravelBreakdown {
  const mode = TRAVEL_MODES.find((m) => m.id === modeId) ?? TRAVEL_MODES[0];
  if (points.length < 2) {
    return { distanceKm: 0, totalDays: 0, days: 0, hours: 0, mountainPct: 0, forestPct: 0, waterPct: 0, warning: "", terrainSampled: false };
  }

  const safeWidthKm = Math.max(1, mapWidthKm);
  const segLengths: number[] = [];
  let rawDistanceKm = 0;
  for (let i = 1; i < points.length; i += 1) {
    const dx = (points[i][0] - points[i - 1][0]) / 100;
    const dy = ((points[i][1] - points[i - 1][1]) / 100) * ASPECT_Y;
    const segKm = Math.hypot(dx, dy) * safeWidthKm;
    segLengths.push(segKm);
    rawDistanceKm += segKm;
  }

  const distanceKm = Math.round(rawDistanceKm * 10) / 10;
  if (distanceKm <= 0) {
    return { distanceKm: 0, totalDays: 0, days: 0, hours: 0, mountainPct: 0, forestPct: 0, waterPct: 0, warning: "", terrainSampled: false };
  }

  let effectiveKm = 0;
  let totalSamples = 0;
  let waterHits = 0;
  let mountainHits = 0;
  let forestHits = 0;
  const useSim = Boolean(sim);

  if (sim) {
    const { cols, rows, heights, biome, lakeMask } = sim;
    const totalBudget = Math.min(256, Math.max(64, (points.length - 1) * 32));
    for (let i = 1; i < points.length; i += 1) {
      const a = points[i - 1];
      const b = points[i];
      const segTotalKm = segLengths[i - 1];
      if (segTotalKm <= 0) continue;
      const steps = Math.max(8, Math.round((segTotalKm / rawDistanceKm) * totalBudget));
      const stepKm = segTotalKm / steps;
      let prevH: number | null = null;
      for (let s = 0; s <= steps; s += 1) {
        const t = s / steps;
        const nx = (a[0] + (b[0] - a[0]) * t) / 100;
        const ny = (a[1] + (b[1] - a[1]) * t) / 100;
        const col = Math.max(0, Math.min(cols - 1, Math.floor(nx * cols)));
        const row = Math.max(0, Math.min(rows - 1, Math.floor(ny * rows)));
        const k = row * cols + col;
        const h = heights[k];
        const isWater = h < 0 || lakeMask[k] > 0.25;
        const bId = biome[k];

        totalSamples += 1;
        if (isWater) waterHits += 1;
        else if (h > 0.56 || bId === 1) mountainHits += 1;
        else if (bId === 3 || bId === 4 || bId === 5) forestHits += 1;

        let mult = 1.0;
        if (!mode.ignoresTerrain) {
          if (isWater) {
            mult = mode.waterOnly ? 1.0 : 2.6;
          } else if (mode.waterOnly) {
            mult = 4.5;
          } else {
            if (prevH !== null && prevH >= 0) {
              const slope = Math.abs(h - prevH);
              mult += slope * (mode.id === "wagon" ? 9.5 : 5.5);
            }
            if (h > 0.56) mult *= mode.id === "wagon" ? 2.4 : 1.75;
            else if (bId === 10) mult *= 1.65;
            else if (bId === 3 || bId === 4 || bId === 5) mult *= 1.25;
            else if (bId === 9 || bId === 0) mult *= 1.35;
          }
        }
        if (s > 0) effectiveKm += stepKm * mult;
        prevH = h;
      }
    }
  } else {
    effectiveKm = rawDistanceKm;
  }

  const rawDays = effectiveKm / mode.baseKmPerDay;
  const totalDays = Math.round(rawDays * 100) / 100;
  let days = Math.floor(rawDays);
  let hours = Math.round((rawDays - days) * 24);
  if (hours === 24) {
    days += 1;
    hours = 0;
  }
  const denom = Math.max(1, totalSamples);
  const waterPct = useSim ? Math.round((waterHits / denom) * 100) : 0;
  const mountainPct = useSim ? Math.round((mountainHits / denom) * 100) : 0;
  const forestPct = useSim ? Math.round((forestHits / denom) * 100) : 0;

  let warning = "";
  if (useSim && !mode.ignoresTerrain) {
    if (mode.landOnly && waterPct >= 12) {
      warning = "Crosses open water — vessel or bridge required.";
    } else if (mode.waterOnly && waterPct < 65) {
      warning = "Mostly overland — consider land travel or coastal detour.";
    }
  }

  return {
    distanceKm,
    totalDays,
    days,
    hours,
    mountainPct,
    forestPct,
    waterPct,
    warning,
    terrainSampled: useSim,
  };
}

/**
 * Samples terrain heightfield & biomes along the path between two [0..100] map pins
 * to compute realistic slope- and biome-weighted travel time.
 */
export function calculateTerrainTravel(
  a: [number, number],
  b: [number, number],
  mapWidthKm: number,
  modeId: TravelMode,
  sim?: WorldSimulation | null,
): TravelBreakdown {
  return calculatePolylineTerrainTravel([a, b], Math.max(10, mapWidthKm), modeId, sim);
}
