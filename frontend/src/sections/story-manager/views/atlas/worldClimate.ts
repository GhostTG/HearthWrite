import type { RGB } from "./engine";
import type { WorldClimate, WorldStyle } from "./presets";

export function blur2D(src: Float32Array, cols: number, rows: number, radius: number): Float32Array {
  if (radius <= 0) return new Float32Array(src);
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

function smoothstep(edge0: number, edge1: number, x: number): number {
  const t = Math.max(0, Math.min(1, (x - edge0) / Math.max(1e-5, edge1 - edge0)));
  return t * t * (3 - 2 * t);
}

function lerpRgb(a: RGB, b: RGB, t: number): RGB {
  const u = Math.max(0, Math.min(1, t));
  return [
    a[0] + (b[0] - a[0]) * u,
    a[1] + (b[1] - a[1]) * u,
    a[2] + (b[2] - a[2]) * u,
  ];
}

function bilerpField(field: Float32Array, cols: number, rows: number, nx: number, ny: number): number {
  const fx = Math.max(0, Math.min(cols - 1.001, nx * (cols - 1)));
  const fy = Math.max(0, Math.min(rows - 1.001, ny * (rows - 1)));
  const i0 = Math.floor(fx);
  const j0 = Math.floor(fy);
  const tx = fx - i0;
  const ty = fy - j0;
  const k00 = j0 * cols + i0;
  const v00 = field[k00];
  const v10 = field[k00 + 1];
  const v01 = field[k00 + cols];
  const v11 = field[k00 + cols + 1];
  return (v00 * (1 - tx) + v10 * tx) * (1 - ty) + (v01 * (1 - tx) + v11 * tx) * ty;
}

/**
 * Resolution-independent 2D prevailing-wind, continental fetch, and orographic rain-shadow climate model:
 * - Regional styles ("single", "inland_sea", "coast", "archipelago") span a coherent continental hemisphere
 *   window (~55° of latitude) so a single continent has sweeping, believable regional zones instead of
 *   getting sandwiched between two opposite polar ice caps.
 * - Multi-continent worlds ("continents") span ~125° of planetary latitude with smooth 2D atmospheric
 *   circulation belts (Trades, Westerlies, Polar Easterlies — zero abrupt 1D row scanline flips).
 * - Traces upwind trajectories in normalized [0..1] map coordinates to integrate continental fetch and
 *   intervening mountain cordillera blocking, producing lush windward slopes and dry leeward rain shadows.
 */
export function simulateClimate(
  heights: Float32Array,
  ridges: Float32Array,
  lakeMask: Float32Array,
  cols: number,
  rows: number,
  climate: WorldClimate,
  climateShift: number,
  warpFn: (x: number, y: number, oct: number) => number,
  macroFn: (x: number, y: number, oct: number) => number,
  detailFn: (x: number, y: number, oct: number) => number,
  style: WorldStyle = "continents",
  hemisphereFlip = false,
): { temp: Float32Array; moisture: Float32Array } {
  const count = cols * rows;

  const tempOffset = climate === "cold" ? -0.22 : climate === "arid" ? 0.14 : climate === "tropical" ? 0.22 : 0;
  const moistMult = climate === "cold" ? 0.92 : climate === "arid" ? 0.54 : climate === "tropical" ? 1.26 : 1.0;
  const isRegional = style !== "continents";

  // Chamfer inland distance in normalized map width units [0..1]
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
  const maxContinentCells = Math.max(12, cols * 0.24);

  // Smooth elevation field for large-scale atmospheric barrier & slope calculations
  const smoothH = blur2D(heights, cols, rows, Math.max(1, Math.round(cols / 110)));

  // Continuous 2D wind vector as a smooth function of planetary latitude phi in [-1..1] (-1=North Pole, 0=Equator, +1=South Pole)
  const planetaryLatAt = (nx: number, ny: number): number => {
    const yOriented = hemisphereFlip ? 1 - ny : ny;
    const tilt = (nx - 0.5) * 0.12;
    const latWarp = warpFn(nx * 1.9 + 4.1, ny * 1.9 + 7.3, 2) * 0.085;
    if (isRegional) {
      // Continental hemisphere window: spans subarctic/boreal (-0.76) through temperate (-0.45) to subtropical (-0.12)
      return Math.max(-0.95, Math.min(0.95, -0.76 + (yOriented + tilt + latWarp + climateShift * 0.45) * 0.68));
    }
    // Global multi-continent window: spans ~130 deg (-0.82 to +0.68), asymmetrically shifted by seed
    return Math.max(-0.98, Math.min(0.98, (yOriented - 0.48 + tilt * 0.7 + latWarp + climateShift * 0.55) * 1.56));
  };

  const windAt = (nx: number, ny: number): [number, number] => {
    const phi = planetaryLatAt(nx, ny);
    const absPhi = Math.abs(phi);
    // Smooth cosine transition: Trades (E->W, wx < 0) near equator, Westerlies (W->E, wx > 0) mid-latitudes, Polar Easterlies (wx < 0)
    const zonal = -Math.cos(absPhi * Math.PI * 2.35);
    // Subtle meridional convergence toward ITCZ near equator & poleward deflection in mid-latitudes
    const merid = -Math.sin(phi * Math.PI * 1.6) * 0.28 + warpFn(nx * 2.2 + 1.7, ny * 2.2 + 5.3, 2) * 0.22;
    const len = Math.hypot(zonal, merid) || 1;
    return [zonal / len, merid / len];
  };

  // Solve 2D upwind maritime fetch & cordillera rain-shadow on a resolution-independent 180x112 climate mesh
  const cCols = Math.min(cols, 180);
  const cRows = Math.min(rows, 112);
  const coarseMoist = new Float32Array(cCols * cRows);
  const coarseFoehn = new Float32Array(cCols * cRows);

  const steps = 26;
  const ds = 0.0155; // Normalized map distance per step (~40% total map fetch)

  for (let cj = 0; cj < cRows; cj++) {
    const ny = cj / Math.max(1, cRows - 1);
    for (let ci = 0; ci < cCols; ci++) {
      const nx = ci / Math.max(1, cCols - 1);
      const ck = cj * cCols + ci;
      const h0 = bilerpField(smoothH, cols, rows, nx, ny);
      const lake0 = bilerpField(lakeMask, cols, rows, nx, ny);
      if (h0 < 0 || lake0 > 0.2) {
        coarseMoist[ck] = 1.0;
        coarseFoehn[ck] = 0;
        continue;
      }

      const [wx0, wy0] = windAt(nx, ny);
      let ux = nx;
      let uy = ny;
      let prevH = h0;
      let landFetch = 0;
      let ridgeBarrier = 0;
      let sourceHumidity = 0.44 * moistMult; // Residual upper-troposphere moisture if fetch exits map over land
      let foundWater = false;

      for (let s = 1; s <= steps; s++) {
        const [wx, wy] = windAt(ux, uy);
        ux -= wx * ds;
        uy -= wy * ds;
        if (ux < 0.01 || ux > 0.99 || uy < 0.01 || uy > 0.99) {
          // Off-map boundary behaves as open ocean except on land-edge of "coast" preset
          const edgeH = bilerpField(smoothH, cols, rows, Math.max(0, Math.min(1, ux)), Math.max(0, Math.min(1, uy)));
          if (edgeH < 0.02) {
            const phiSrc = Math.abs(planetaryLatAt(Math.max(0, Math.min(1, ux)), Math.max(0, Math.min(1, uy))));
            sourceHumidity = (0.94 - phiSrc * 0.22) * moistMult;
            foundWater = true;
          }
          break;
        }
        const uh = bilerpField(smoothH, cols, rows, ux, uy);
        const uLake = bilerpField(lakeMask, cols, rows, ux, uy);
        if (uh < 0 || uLake > 0.22) {
          const phiSrc = Math.abs(planetaryLatAt(ux, uy));
          sourceHumidity = (uLake > 0.22 ? 0.78 : 0.96 - phiSrc * 0.22) * moistMult;
          foundWater = true;
          break;
        }

        const uRidge = bilerpField(ridges, cols, rows, ux, uy);
        landFetch += ds;
        // Accumulate intervening mountain barrier height above current parcel + ridge spine blocking
        const highBarrier = Math.max(0, uh - Math.max(0.20, h0 * 0.75));
        const descentFromUpwind = Math.max(0, uh - prevH);
        ridgeBarrier += highBarrier * 0.42 + Math.max(0, uh - 0.38) * (0.28 + uRidge * 0.45) + descentFromUpwind * 0.55;
        prevH = uh;
      }

      // Exponential continental drying + strong rain-shadow depletion behind high cordilleras
      const fetchDecay = Math.exp(-landFetch * (foundWater ? 2.35 : 3.1) - ridgeBarrier * 1.85);
      // Local windward slope condensation (grad(h) dot wind > 0 lifts air & triggers orographic rainfall)
      const eps = 0.012;
      const hAhead = bilerpField(smoothH, cols, rows, Math.min(1, Math.max(0, nx + wx0 * eps)), Math.min(1, Math.max(0, ny + wy0 * eps)));
      const hBehind = bilerpField(smoothH, cols, rows, Math.min(1, Math.max(0, nx - wx0 * eps)), Math.min(1, Math.max(0, ny - wy0 * eps)));
      const slopeAlongWind = (hAhead - hBehind) / (2 * eps);
      const orographicBonus = slopeAlongWind > 0
        ? Math.min(0.36, slopeAlongWind * 0.26) * Math.max(0.25, fetchDecay)
        : Math.max(-0.22, slopeAlongWind * 0.18);

      // Subtropical high-pressure dry belt (~25-32 deg latitude -> |phi| ~ 0.30..0.44) gently favors steppes/deserts in interiors
      const absPhi = Math.abs(planetaryLatAt(nx, ny));
      const subtropDry = Math.exp(-Math.pow((absPhi - 0.36) / 0.14, 2)) * 0.11 * Math.min(1, landFetch * 5.0);
      const itczWet = Math.exp(-Math.pow(absPhi / 0.14, 2)) * 0.16 * moistMult;

      // Low-frequency regional weather variation ONLY (zero high-frequency noise confetti!)
      const regionalWave = macroFn(nx * 2.1 + 5.7, ny * 2.1 + 2.1, 2) * 0.075;

      const m = sourceHumidity * fetchDecay + orographicBonus + itczWet - subtropDry + regionalWave;
      coarseMoist[ck] = Math.max(0.03, Math.min(1, m));
      coarseFoehn[ck] = Math.min(0.10, ridgeBarrier * 0.055);
    }
  }

  // Smooth coarse climate grids so atmospheric fronts form sweeping, coherent geographic regions
  const smoothCoarseMoist = blur2D(coarseMoist, cCols, cRows, 2);
  const smoothCoarseFoehn = blur2D(coarseFoehn, cCols, cRows, 2);

  const rawTemp = new Float32Array(count);
  const rawMoist = new Float32Array(count);

  for (let j = 0; j < rows; j++) {
    const ny = j / Math.max(1, rows - 1);
    for (let i = 0; i < cols; i++) {
      const nx = i / Math.max(1, cols - 1);
      const k = j * cols + i;
      const h = heights[k];
      const absPhi = Math.abs(planetaryLatAt(nx, ny));
      const baseLatTemp = Math.pow(Math.max(0, 1 - absPhi * 0.96), 1.08);
      const inland = Math.min(1, landDist[k] / maxContinentCells);

      // Maritime moderation near coasts; continental extremes inland; Foehn warming in leeward basins; alpine lapse cooling
      const maritimeMod = (1 - inland) * (0.54 - baseLatTemp) * 0.14;
      const foehn = bilerpField(smoothCoarseFoehn, cCols, cRows, nx, ny);
      const regionalTempWave = macroFn(nx * 2.0 + 1.2, ny * 2.0 + 3.4, 2) * 0.048;
      const lapseCooling = Math.max(0, smoothH[k]) * 0.50;

      rawTemp[k] = Math.max(
        0,
        Math.min(1, baseLatTemp * 0.95 + tempOffset + maritimeMod + foehn + regionalTempWave - lapseCooling),
      );

      if (h < 0 || lakeMask[k] > 0.2) {
        rawMoist[k] = 1.0;
      } else {
        const advected = bilerpField(smoothCoarseMoist, cCols, cRows, nx, ny);
        const coastalHumidity = Math.pow(1 - inland, 2.2) * 0.16 * moistMult;
        const microMoist = detailFn(nx * 4.2 + 9.2, ny * 4.2 + 2.8, 2) * 0.016;
        rawMoist[k] = Math.max(0, Math.min(1, advected + coastalHumidity + microMoist));
      }
    }
  }

  const fineBlur = Math.max(3, Math.round(cols / 54));
  const temp = blur2D(rawTemp, cols, rows, fineBlur);
  const moisture = blur2D(rawMoist, cols, rows, fineBlur);
  return { temp, moisture };
}

export function classifyBiome(h: number, temp: number, moist: number): number {
  if (h > 0.76) return 1; // Alpine Peaks & Snow
  if (temp < 0.14) return 0; // Polar Glacier
  if (temp < 0.27) return 2; // Tundra / Moor
  if (h < 0.05 && moist > 0.66 && temp > 0.34) return 10; // Coastal Delta / Wetland
  if (temp < 0.44) {
    return moist > 0.36 ? 3 : 2; // Boreal Taiga vs Cold Steppe/Tundra
  }
  if (temp < 0.68) {
    if (moist > 0.66) return 5; // Temperate Rainforest
    if (moist > 0.43) return 4; // Temperate Deciduous Forest
    if (moist > 0.27) return 6; // Fertile Plains / Grassland
    if (moist > 0.16) return 7; // Golden Steppe
    return 8; // Red-Rock Badlands
  }
  if (moist > 0.64) return 5; // Tropical Rainforest
  if (moist > 0.44) return 4; // Seasonal Woodland
  if (moist > 0.29) return 7; // Savanna
  if (moist > 0.17) return 8; // Arid Scrub / Badlands
  return 9; // Warm Sand Desert / Erg
}

/**
 * Computes a continuous, seamlessly blended Whittaker biome albedo in (h, temp, moist) space
 * using the active theme's biomePalette anchors — eliminating abrupt polygon edges between biomes
 * so deserts grade into badlands -> steppes -> meadows -> broadleaf forests -> rainforests,
 * and forests grade smoothly into boreal taiga -> tundra -> alpine stone & snow!
 */
export function sampleContinuousBiomeColor(
  h: number,
  temp: number,
  moist: number,
  pal: Record<number, RGB>,
): RGB {
  // 1. Warm/Subtropical moisture ramp: Desert (9) -> Badlands (8) -> Savanna/Steppe (7) -> Woodland (4) -> Rainforest (5)
  let warmTone = pal[9];
  warmTone = lerpRgb(warmTone, pal[8], smoothstep(0.11, 0.24, moist));
  warmTone = lerpRgb(warmTone, pal[7], smoothstep(0.22, 0.37, moist));
  warmTone = lerpRgb(warmTone, pal[4], smoothstep(0.38, 0.54, moist));
  warmTone = lerpRgb(warmTone, pal[5], smoothstep(0.56, 0.74, moist));

  // 2. Temperate moisture ramp: Badlands (8) -> Steppe (7) -> Fertile Plains (6) -> Deciduous Forest (4) -> Rainforest (5)
  let tempTone = pal[8];
  tempTone = lerpRgb(tempTone, pal[7], smoothstep(0.10, 0.23, moist));
  tempTone = lerpRgb(tempTone, pal[6], smoothstep(0.21, 0.36, moist));
  tempTone = lerpRgb(tempTone, pal[4], smoothstep(0.37, 0.53, moist));
  tempTone = lerpRgb(tempTone, pal[5], smoothstep(0.58, 0.76, moist));

  // 3. Boreal moisture ramp: Cold Moor/Tundra (2) -> Boreal Taiga (3)
  const borealTone = lerpRgb(pal[2], pal[3], smoothstep(0.26, 0.46, moist));

  // 4. Blend smoothly across temperature zones: Polar Ice (0) -> Tundra (2) -> Boreal -> Temperate -> Warm
  let rgb = pal[0];
  rgb = lerpRgb(rgb, pal[2], smoothstep(0.09, 0.21, temp));
  rgb = lerpRgb(rgb, borealTone, smoothstep(0.22, 0.35, temp));
  rgb = lerpRgb(rgb, tempTone, smoothstep(0.37, 0.51, temp));
  rgb = lerpRgb(rgb, warmTone, smoothstep(0.61, 0.76, temp));

  // 5. Lowland coastal delta / marshland blend (10)
  const marshWeight =
    (1 - smoothstep(0.025, 0.085, h)) *
    smoothstep(0.58, 0.75, moist) *
    smoothstep(0.30, 0.42, temp);
  if (marshWeight > 0.001) {
    rgb = lerpRgb(rgb, pal[10], marshWeight * 0.85);
  }

  // 6. High-elevation montane transition into Alpine Granite & Snow Ridge (1)
  const alpineWeight = smoothstep(0.56, 0.80, h);
  if (alpineWeight > 0.001) {
    rgb = lerpRgb(rgb, pal[1], alpineWeight);
  }

  return rgb;
}
