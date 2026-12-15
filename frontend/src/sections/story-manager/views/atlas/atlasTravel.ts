import type { WorldSimulation } from "./worldSimTypes";

export type TravelMode = "foot" | "horse" | "wagon" | "ship" | "airship";

export const TRAVEL_MODES: ReadonlyArray<{ id: TravelMode; label: string; baseKmPerDay: number; landOnly: boolean; waterOnly: boolean }> = [
  { id: "foot", label: "On Foot", baseKmPerDay: 28, landOnly: true, waterOnly: false },
  { id: "horse", label: "Horseback", baseKmPerDay: 58, landOnly: true, waterOnly: false },
  { id: "wagon", label: "Wagon", baseKmPerDay: 24, landOnly: true, waterOnly: false },
  { id: "ship", label: "Sailing Ship", baseKmPerDay: 175, landOnly: false, waterOnly: true },
  { id: "airship", label: "Airship", baseKmPerDay: 420, landOnly: false, waterOnly: false },
];

export interface TravelBreakdown {
  distanceKm: number;
  days: number;
  hours: number;
  mountainPct: number;
  forestPct: number;
  waterPct: number;
  warning: string;
}

const ASPECT_Y = 600 / 960;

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
  const mode = TRAVEL_MODES.find((m) => m.id === modeId) ?? TRAVEL_MODES[0];
  const dx = (b[0] - a[0]) / 100;
  const dy = ((b[1] - a[1]) / 100) * ASPECT_Y;
  const distanceKm = Math.round(Math.hypot(dx, dy) * Math.max(10, mapWidthKm) * 10) / 10;

  if (distanceKm <= 0) {
    return { distanceKm: 0, days: 0, hours: 0, mountainPct: 0, forestPct: 0, waterPct: 0, warning: "" };
  }

  let effectiveKm = 0;
  let waterHits = 0;
  let mountainHits = 0;
  let forestHits = 0;
  const steps = 64;
  const segKm = distanceKm / steps;

  if (sim) {
    const { cols, rows, heights, biome, lakeMask } = sim;
    let prevH: number | null = null;
    for (let s = 0; s <= steps; s++) {
      const t = s / steps;
      const nx = (a[0] + (b[0] - a[0]) * t) / 100;
      const ny = (a[1] + (b[1] - a[1]) * t) / 100;
      const col = Math.max(0, Math.min(cols - 1, Math.floor(nx * cols)));
      const row = Math.max(0, Math.min(rows - 1, Math.floor(ny * rows)));
      const k = row * cols + col;
      const h = heights[k];
      const isWater = h < 0 || lakeMask[k] > 0.25;
      const bId = biome[k];

      if (isWater) waterHits++;
      else if (h > 0.56 || bId === 1) mountainHits++;
      else if (bId === 3 || bId === 4 || bId === 5) forestHits++;

      let mult = 1.0;
      if (mode.id !== "airship") {
        if (isWater) {
          mult = mode.waterOnly ? 1.0 : 2.6;
        } else {
          if (mode.waterOnly) mult = 4.5; // Overland portage
          else {
            // Slope penalty
            if (prevH !== null && prevH >= 0) {
              const slope = Math.abs(h - prevH);
              mult += slope * (mode.id === "wagon" ? 9.5 : 5.5);
            }
            if (h > 0.56) mult *= mode.id === "wagon" ? 2.4 : 1.75;
            else if (bId === 10) mult *= 1.65; // Marsh
            else if (bId === 3 || bId === 4 || bId === 5) mult *= 1.25; // Forest
            else if (bId === 9 || bId === 0) mult *= 1.35; // Desert / Glacier
          }
        }
      }
      if (s > 0) effectiveKm += segKm * mult;
      prevH = h;
    }
  } else {
    effectiveKm = distanceKm;
  }

  const rawDays = effectiveKm / mode.baseKmPerDay;
  const days = Math.floor(rawDays);
  const hours = Math.round((rawDays - days) * 24);
  const waterPct = Math.round((waterHits / (steps + 1)) * 100);
  const mountainPct = Math.round((mountainHits / (steps + 1)) * 100);
  const forestPct = Math.round((forestHits / (steps + 1)) * 100);

  let warning = "";
  if (mode.landOnly && waterPct >= 12) {
    warning = "Crosses open water — vessel or bridge required.";
  } else if (mode.waterOnly && waterPct < 65) {
    warning = "Mostly overland — consider land travel or coastal detour.";
  }

  return {
    distanceKm,
    days,
    hours,
    mountainPct,
    forestPct,
    waterPct,
    warning,
  };
}
