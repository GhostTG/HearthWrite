import type { WorldClimate } from "./presets";

export function blur2D(src: Float32Array, cols: number, rows: number, radius: number): Float32Array {
  const tmp = new Float32Array(src.length);
  const out = new Float32Array(src.length);
  const span = radius * 2 + 1;
  // Horizontal pass
  for (let j = 0; j < rows; j++) {
    const rowOff = j * cols;
    let sum = 0;
    for (let i = -radius; i <= radius; i++) {
      sum += src[rowOff + Math.max(0, Math.min(cols - 1, i))];
    }
    for (let i = 0; i < cols; i++) {
      tmp[rowOff + i] = sum / span;
      const addIdx = Math.min(cols - 1, i + radius + 1);
      const subIdx = Math.max(0, i - radius);
      sum += src[rowOff + addIdx] - src[rowOff + subIdx];
    }
  }
  // Vertical pass
  for (let i = 0; i < cols; i++) {
    let sum = 0;
    for (let j = -radius; j <= radius; j++) {
      sum += tmp[Math.max(0, Math.min(rows - 1, j)) * cols + i];
    }
    for (let j = 0; j < rows; j++) {
      out[j * cols + i] = sum / span;
      const addIdx = Math.min(rows - 1, j + radius + 1);
      const subIdx = Math.max(0, j - radius);
      sum += tmp[addIdx * cols + i] - tmp[subIdx * cols + i];
    }
  }
  return out;
}

/**
 * Causal 3-belt atmospheric wind & orographic rain-shadow climate simulation:
 * - Polar Easterlies (y < 0.18 or y > 0.82): wind blows East -> West
 * - Mid-Latitude Westerlies (0.18..0.38, 0.62..0.82): wind blows West -> East
 * - Equatorial Trade Winds (0.38..0.62): wind blows East -> West with warm ITCZ moisture
 *
 * Air absorbs moisture over oceans/lakes, dumps heavy orographic rain on windward
 * mountain slopes (dh > 0), and casts authentic dry rain shadows on leeward slopes.
 */
export function simulateClimate(
  heights: Float32Array,
  lakeMask: Float32Array,
  cols: number,
  rows: number,
  climate: WorldClimate,
  climateShift: number,
  warpFn: (x: number, y: number, oct: number) => number,
  macroFn: (x: number, y: number, oct: number) => number,
  detailFn: (x: number, y: number, oct: number) => number,
): { temp: Float32Array; moisture: Float32Array } {
  const count = cols * rows;
  const rawTemp = new Float32Array(count);
  const rawMoist = new Float32Array(count);

  const tempOffset = climate === "cold" ? -0.24 : climate === "arid" ? 0.15 : climate === "tropical" ? 0.22 : 0;
  const moistMult = climate === "cold" ? 0.92 : climate === "arid" ? 0.52 : climate === "tropical" ? 1.28 : 1.0;

  // Compute inland distance (reverse chamfer from ocean) for maritime moderation & continentality
  const landDist = new Float32Array(count);
  for (let k = 0; k < count; k++) landDist[k] = heights[k] < 0 ? 0 : 9999;
  for (let j = 1; j < rows - 1; j++) {
    for (let i = 1; i < cols - 1; i++) {
      const k = j * cols + i;
      if (landDist[k] === 0) continue;
      landDist[k] = Math.min(landDist[k], landDist[k - 1] + 1, landDist[k - cols] + 1, landDist[k - cols - 1] + 1.41);
    }
  }
  for (let j = rows - 2; j >= 1; j--) {
    for (let i = cols - 2; i >= 1; i--) {
      const k = j * cols + i;
      if (landDist[k] === 0) continue;
      landDist[k] = Math.min(landDist[k], landDist[k + 1] + 1, landDist[k + cols] + 1, landDist[k + cols + 1] + 1.41);
    }
  }
  const maxContinentScale = Math.max(18, cols * 0.22);

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    const eqDist = Math.abs(y - 0.5 + climateShift * 0.6);
    // Trade winds near equator (E->W), Westerlies at mid-latitudes (W->E), Polar Easterlies near poles (E->W)
    const eastToWest = eqDist < 0.14 || eqDist > 0.36;
    const startI = eastToWest ? cols - 1 : 0;
    const endI = eastToWest ? -1 : cols;
    const stepI = eastToWest ? -1 : 1;

    let airMoist = (eqDist < 0.14 ? 0.92 : 0.80) * moistMult;
    let prevH = 0;

    for (let i = startI; i !== endI; i += stepI) {
      const k = j * cols + i;
      const h = heights[k];
      const x = i / cols;
      const latWarp = warpFn(x * 2.6 + 4.1, y * 2.6 + 7.3, 2) * 0.13;
      const lat = 1 - Math.abs((y + latWarp - 0.5 + climateShift * 0.7) * 1.65);
      const tVar = detailFn(x * 4.2 + 1.2, y * 4.2 + 3.4, 3) * 0.16;
      const inland = Math.min(1, landDist[k] / maxContinentScale);

      // Lapse rate cools high elevations; coastal water moderates extreme heat/cold
      const maritime = (1 - inland) * (0.52 - lat) * 0.12;
      rawTemp[k] = Math.max(0, Math.min(1, lat * 0.94 + tempOffset + tVar + maritime - Math.max(0, h) * 0.48));

      if (h < 0 || lakeMask[k] > 0.2) {
        airMoist = Math.min(1.0, airMoist + 0.085 * moistMult);
        rawMoist[k] = 1.0;
        prevH = 0;
      } else {
        const climb = Math.max(0, h - prevH);
        // Windward orographic uplift triggers precipitation (lush windward slopes!) and depletes air behind ridge
        const orographicRain = climb * 2.6 * airMoist;
        const rainShadowDrain = (0.0045 + climb * 3.1 + Math.max(0, h - 0.42) * 0.09) / Math.max(0.55, moistMult);
        const localRain = Math.min(1, airMoist + orographicRain * 0.85);
        airMoist = Math.max(0.06, airMoist - rainShadowDrain);

        // Coastal humidity & subtle regional weather variation (no sharp horizontal bands)
        const coastalBoost = (1 - inland) * 0.16 * moistMult;
        const mMacro = macroFn(x * 3.2 + 5.7, y * 3.2 + 2.1, 3) * 0.18;
        const mVar = detailFn(x * 5.8 + 9.2, y * 5.8 + 2.8, 2) * 0.10;
        rawMoist[k] = Math.max(0, Math.min(1, localRain * 0.78 + coastalBoost + mMacro + mVar));
        prevH = h;
      }
    }
  }

  const blurR = Math.max(3, Math.round(cols / 44));
  const temp = blur2D(rawTemp, cols, rows, blurR);
  const moisture = blur2D(rawMoist, cols, rows, blurR);
  return { temp, moisture };
}

export function classifyBiome(h: number, temp: number, moist: number): number {
  if (h > 0.78) return 1; // Alpine Peaks & Snow (strictly top ~7%!)
  if (temp < 0.14) return 0; // Polar Glacier
  if (temp < 0.27) return 2; // Tundra
  if (h < 0.055 && moist > 0.65 && temp > 0.34) return 10; // Coastal Wetland
  if (temp < 0.44) {
    return moist > 0.38 ? 3 : 2; // Boreal Taiga vs cold steppe
  }
  if (temp < 0.67) {
    if (moist > 0.66) return 5; // Temperate Rainforest
    if (moist > 0.44) return 4; // Temperate Deciduous Forest
    if (moist > 0.27) return 6; // Fertile Plains / Grassland
    if (moist > 0.16) return 7; // Steppe
    return 8; // Arid Badlands
  }
  if (moist > 0.64) return 5; // Tropical Rainforest
  if (moist > 0.45) return 4; // Seasonal Woodland
  if (moist > 0.3) return 7; // Savanna
  if (moist > 0.18) return 8; // Arid Scrub
  return 9; // Sand Desert / Erg
}
