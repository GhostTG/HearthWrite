import { noise2D, random, type Point } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import { buildPlates } from "./worldPlates";
import { blur2D, classifyBiome } from "./worldClimate";
import { buildRivers, rasterizeRivers, CHAMFER_INF } from "./worldRivers";
import type { WorldSimulation } from "./worldSimTypes";

export { BIOME_COLORS } from "./worldSimTypes";
export type { RiverPath, WorldSimulation } from "./worldSimTypes";

const SIM_CACHE = new Map<string, WorldSimulation>();
const MAX_SIM_CACHE = 6;

export function simulateWorld(
  seed: string,
  style: WorldStyle,
  cols: number,
  rows: number,
  W: number,
  H: number,
  climate: WorldClimate = "temperate",
  seaLevelMode: WorldSeaLevel = "balanced",
): WorldSimulation {
  const key = `${seed}:${style}:${climate}:${seaLevelMode}:${cols}x${rows}`;
  const cached = SIM_CACHE.get(key);
  if (cached) return cached;

  const rand = random(`${seed}:${style}:sim2`);
  const warpNoise = noise2D(`${seed}:warp2`);
  const detailNoise = noise2D(`${seed}:detail2`);
  const ridgeNoise = noise2D(`${seed}:ridge2`);
  const plates = buildPlates(style, rand);
  const count = cols * rows;

  const rawHeights = new Float32Array(count);
  const ridges = new Float32Array(count);
  const rawTemp = new Float32Array(count);
  const rawMoist = new Float32Array(count);
  const biome = new Uint8Array(count);
  const realms = new Uint8Array(count);
  const seaDist = new Float32Array(count);

  const climateShift = (rand() - 0.5) * 0.16;
  const baseOceanRatio =
    style === "single" ? 0.52
      : style === "archipelago" ? 0.78
        : style === "inland_sea" ? 0.56
          : style === "coast" ? 0.54
            : 0.58;
  const seaDelta = seaLevelMode === "low" ? -0.11 : seaLevelMode === "high" ? 0.11 : 0;
  const oceanRatio = Math.max(0.28, Math.min(0.86, baseOceanRatio + seaDelta));
  const plateSharpness = style === "archipelago" ? 20.0 : style === "continents" ? 16.0 : 12.0;

  // 1. Smooth softmax-blended tectonic plates + narrow fault mountain spines + organic edge falloff
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Multi-scale domain warp for natural fractured fjords & peninsulas
      const wx = warpNoise(x * 3.5 + 3.7, y * 3.5 + 1.9, 3) * 0.13 + detailNoise(x * 9 + 1.1, y * 9 + 2.3, 2) * 0.025;
      const wy = warpNoise(x * 3.5 + 8.3, y * 3.5 + 6.1, 3) * 0.13 + detailNoise(x * 9 + 5.7, y * 9 + 4.9, 2) * 0.025;
      const px = x + wx;
      const py = y + wy;

      // Smooth inverse-distance softmax blend across plates (eliminates hard Voronoi seam scars!)
      let weightSum = 0;
      let elevSum = 0;
      let d1 = Infinity;
      let d2 = Infinity;
      let p1 = 0;
      let p2 = 0;
      for (let p = 0; p < plates.length; p++) {
        const d = Math.hypot(px - plates[p].x, py - plates[p].y);
        const w = Math.exp(-d * plateSharpness);
        weightSum += w;
        elevSum += w * plates[p].elevation;
        if (d < d1) { d2 = d1; p2 = p1; d1 = d; p1 = p; }
        else if (d < d2) { d2 = d; p2 = p; }
      }
      const plateElev = elevSum / (weightSum || 1);

      // Narrow convergent tectonic mountain spines (strictly along collision faults!)
      const plateA = plates[p1];
      const plateB = plates[p2];
      const boundaryDist = d2 - d1;
      const faultBand = Math.exp(-(boundaryDist * boundaryDist) / 0.0014);
      const nx = plateB.x - plateA.x;
      const ny = plateB.y - plateA.y;
      const nLen = Math.hypot(nx, ny) || 1;
      const convergence = ((plateA.vx - plateB.vx) * nx + (plateA.vy - plateB.vy) * ny) / nLen;
      const rNoise = 1 - Math.abs(ridgeNoise(px * 8.5 + 2.1, py * 8.5 + 6.3, 3));
      const tectonicRidge =
        convergence > 0.08 && (plateA.continental || plateB.continental)
          ? faultBand * Math.min(1, convergence * 0.85) * (rNoise * rNoise)
          : 0;

      // Secondary subtle inland highland chain (very selective — only peaks of ridged noise)
      const inlandSpineRaw = 1 - Math.abs(ridgeNoise(px * 5.2 + 11.4, py * 5.2 + 3.2, 3));
      const inlandSpine = Math.pow(Math.max(0, inlandSpineRaw - 0.55) / 0.45, 2.2) * 0.45;
      const totalRidge = Math.min(1, tectonicRidge + inlandSpine);

      const fbm =
        style === "archipelago"
          ? detailNoise(px * 9.5, py * 9.5, 4) * 0.42 + detailNoise(px * 22 + 4.1, py * 22 + 7.9, 2) * 0.1
          : detailNoise(px * 5.8, py * 5.8, 4) * 0.28 + detailNoise(px * 16 + 4.1, py * 16 + 7.9, 2) * 0.075;

      // Smooth elliptical falloff + guaranteed 7.5% ocean frame on all 4 edges so continents NEVER clip off-screen!
      const ex = (x - 0.5) * 2.15;
      const ey = (y - 0.5) * 2.15;
      const radial = Math.sqrt(ex * ex + ey * ey) + warpNoise(x * 4.2, y * 4.2, 2) * 0.14;
      const border = Math.min(x, 1 - x, y, 1 - y);
      const marginDrop = border < 0.085 ? Math.pow((0.085 - border) / 0.085, 1.8) * 1.35 : 0;
      const edgeDrop =
        style === "coast"
          ? 0
          : Math.pow(Math.max(0, radial - 0.68) / 0.42, 2.1) * 0.68 + marginDrop;

      if (style === "archipelago") {
        // Multi-scale island-chain heightfield so Archipelago ALWAYS produces 12-20 distinct separated islands & atolls
        const isl =
          detailNoise(px * 6.8 + 1.7, py * 6.8 + 4.3, 4) * 0.62 +
          detailNoise(px * 15.5 + 8.1, py * 15.5 + 2.9, 3) * 0.28;
        rawHeights[k] = isl + totalRidge * 0.18 - edgeDrop * 1.15;
      } else {
        rawHeights[k] = plateElev + fbm + totalRidge * 0.28 - edgeDrop;
      }
      ridges[k] = totalRidge;
    }
  }

  // 2. Percentile sea-level calibration + selective alpine elevation curve
  const samples: number[] = [];
  const stride = Math.max(1, Math.floor(count / 2400));
  for (let k = 0; k < count; k += stride) samples.push(rawHeights[k]);
  samples.sort((a, b) => a - b);
  const seaLevel = samples[Math.min(samples.length - 1, Math.floor(samples.length * oceanRatio))];
  const maxLand = Math.max(0.15, samples[samples.length - 1] - seaLevel);
  const maxDepth = Math.max(0.15, seaLevel - samples[0]);

  const heights = new Float32Array(count);
  for (let k = 0; k < count; k++) {
    const rel = rawHeights[k] - seaLevel;
    if (rel >= 0) {
      const norm = Math.min(1, rel / maxLand);
      // Power 1.75 keeps ~88% of land as fertile lowlands, forests, plains & deserts; ONLY narrow ridges reach alpine (>0.75)
      heights[k] = Math.min(1, Math.pow(norm, 1.75) * 0.78 + ridges[k] * 0.34);
    } else {
      heights[k] = -Math.min(1, -rel / maxDepth);
    }
  }

  // 3. Temperature & Orographic Rain-Shadow Moisture sweep
  const tempOffset = climate === "cold" ? -0.24 : climate === "arid" ? 0.15 : climate === "tropical" ? 0.22 : 0;
  const moistMult = climate === "cold" ? 0.92 : climate === "arid" ? 0.54 : climate === "tropical" ? 1.28 : 1.0;

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    const lat = 1 - Math.abs((y - 0.52 + climateShift) * 1.85);
    const baseTemp = Math.max(0.03, Math.min(0.98, lat * 0.88 + 0.1 + tempOffset));
    const westToEast = y < 0.34 || y > 0.68;
    // Resolution-independent wind moisture transport (normalized by cols!)
    const seaPickup = 4.2 / cols;
    const landDecay = 1.05 / cols;
    let airHumidity = Math.max(0.32, Math.min(0.96, 0.76 * moistMult));
    let prevElev = 0;

    for (let step = 0; step < cols; step++) {
      const i = westToEast ? step : cols - 1 - step;
      const k = j * cols + i;
      const h = heights[k];
      if (h < 0) {
        airHumidity = Math.min(0.95, airHumidity + seaPickup);
        prevElev = 0;
        rawTemp[k] = baseTemp;
        rawMoist[k] = 0.92;
      } else {
        const slopeUp = Math.max(0, h - prevElev);
        const orographic = slopeUp * airHumidity * 5.2;
        const localRain = (airHumidity * 0.74 + orographic + detailNoise((i / cols) * 4.5 + 7.2, (j / rows) * 4.5 + 2.1, 3) * 0.24) * moistMult;
        airHumidity = Math.max(0.14, airHumidity - landDecay - slopeUp * 1.45);
        prevElev = h;
        rawTemp[k] = Math.max(0, Math.min(1, baseTemp - h * 0.48 + detailNoise((i / cols) * 4, (j / rows) * 4, 2) * 0.08));
        rawMoist[k] = Math.max(0, Math.min(1, localRain));
      }
    }
  }

  // Smooth climate fields in 2D so there are ZERO horizontal wind-sweep stripes!
  const blurRad = Math.max(3, Math.round(cols / 90));
  const temp = blur2D(rawTemp, cols, rows, blurRad);
  const moisture = blur2D(rawMoist, cols, rows, blurRad);
  for (let k = 0; k < count; k++) {
    if (heights[k] >= 0) {
      biome[k] = classifyBiome(heights[k], temp[k], moisture[k]);
    }
  }

  // 4. Chamfer coastal distance for smooth continental shelf & crisp coastal waterlines
  const INF = CHAMFER_INF;
  for (let k = 0; k < count; k++) seaDist[k] = heights[k] >= 0 ? 0 : INF;
  for (let j = 1; j < rows - 1; j++) {
    for (let i = 1; i < cols - 1; i++) {
      const k = j * cols + i;
      if (seaDist[k] === 0) continue;
      seaDist[k] = Math.min(seaDist[k], seaDist[k - 1] + 1, seaDist[k - cols] + 1, seaDist[k - cols - 1] + 1.41);
    }
  }
  for (let j = rows - 2; j >= 1; j--) {
    for (let i = cols - 2; i >= 1; i--) {
      const k = j * cols + i;
      if (seaDist[k] === 0) continue;
      seaDist[k] = Math.min(seaDist[k], seaDist[k + 1] + 1, seaDist[k + cols] + 1, seaDist[k + cols + 1] + 1.41);
    }
  }

  // 5. Political realms on fertile lowlands
  const capitals: Point[] = [];
  for (let tries = 0; tries < 90 && capitals.length < 6; tries++) {
    const cx = 0.1 + rand() * 0.8;
    const cy = 0.12 + rand() * 0.76;
    const k = Math.floor(cy * rows) * cols + Math.floor(cx * cols);
    if (heights[k] < 0.04 || heights[k] > 0.5) continue;
    if (capitals.some(([ox, oy]) => Math.hypot(cx - ox, cy - oy) < 0.18)) continue;
    capitals.push([cx, cy]);
  }
  if (capitals.length > 0) {
    for (let j = 0; j < rows; j++) {
      const y = j / rows;
      for (let i = 0; i < cols; i++) {
        const x = i / cols;
        const k = j * cols + i;
        if (heights[k] < 0) continue;
        let best = 0;
        let bestD = Infinity;
        for (let r = 0; r < capitals.length; r++) {
          const d = (x - capitals[r][0]) ** 2 + (y - capitals[r][1]) ** 2;
          if (d < bestD) { bestD = d; best = r; }
        }
        realms[k] = best;
      }
    }
  }

  const rivers = buildRivers(seed, style, cols, rows, W, H, heights, count);
  const { riverMask, riparian } = rasterizeRivers(rivers, cols, rows, W, H, heights, count);

  const sim: WorldSimulation = { cols, rows, heights, ridges, temp, moisture, biome, realms, seaDist, riverMask, riparian, rivers };
  if (SIM_CACHE.size >= MAX_SIM_CACHE) {
    const oldest = SIM_CACHE.keys().next().value;
    if (oldest) SIM_CACHE.delete(oldest);
  }
  SIM_CACHE.set(key, sim);
  return sim;
}
