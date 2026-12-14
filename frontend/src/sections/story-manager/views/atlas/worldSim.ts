import { noise2D, random, type Point, type RGB } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";

// Harmonious, rich illustrated fantasy-atlas biome palette (inspired by classic hand-tinted atlases)
export const BIOME_COLORS: Record<number, RGB> = {
  0: [214, 224, 232], // Polar Glacier / Ice
  1: [162, 158, 150], // Alpine Granite & Snow Ridge
  2: [148, 158, 136], // Tundra / Northern Moor
  3: [68, 96, 74],    // Boreal Taiga
  4: [92, 126, 78],   // Temperate Deciduous Forest
  5: [54, 108, 76],   // Temperate / Tropical Rainforest
  6: [138, 160, 96],  // Fertile Plains / Meadow
  7: [184, 162, 104], // Golden Steppe / Savanna
  8: [178, 128, 86],  // Red-Rock Badlands / Scrub
  9: [212, 186, 134], // Warm Sand Desert / Erg
  10: [82, 120, 104], // Coastal Marsh / Delta Wetland
};

export type RiverPath = {
  points: Point[];
  strength: number;
};

export type WorldSimulation = {
  cols: number;
  rows: number;
  heights: Float32Array;
  ridges: Float32Array;
  temp: Float32Array;
  moisture: Float32Array;
  biome: Uint8Array;
  realms: Uint8Array;
  seaDist: Float32Array;
  riverMask: Float32Array;  // [0..1] carved river water channel
  riparian: Float32Array;   // [0..1] lush valley floodplain moisture along rivers
  rivers: RiverPath[];
};

type Plate = {
  x: number;
  y: number;
  vx: number;
  vy: number;
  continental: boolean;
  elevation: number;
};

const SIM_CACHE = new Map<string, WorldSimulation>();
const MAX_SIM_CACHE = 6;

function buildPlates(style: WorldStyle, rand: () => number): Plate[] {
  const plates: Plate[] = [];
  const makePlate = (x: number, y: number, continental: boolean, elevBias = 0): Plate => {
    const a = rand() * Math.PI * 2;
    const sp = 0.35 + rand() * 0.65;
    return {
      x,
      y,
      vx: Math.cos(a) * sp,
      vy: Math.sin(a) * sp,
      continental,
      elevation: (continental ? 0.32 + rand() * 0.16 : -0.44 - rand() * 0.16) + elevBias,
    };
  };

  if (style === "single") {
    const cx = 0.5 + (rand() - 0.5) * 0.08;
    const cy = 0.5 + (rand() - 0.5) * 0.08;
    const count = 4 + Math.floor(rand() * 2);
    for (let i = 0; i < count; i++) {
      const a = (i / count) * Math.PI * 2 + rand() * 0.5;
      const r = 0.1 + rand() * 0.11;
      plates.push(makePlate(cx + Math.cos(a) * r, cy + Math.sin(a) * r, true, 0.08));
    }
    for (let i = 0; i < 10; i++) {
      const a = (i / 10) * Math.PI * 2 + rand() * 0.25;
      plates.push(makePlate(0.5 + Math.cos(a) * 0.44, 0.5 + Math.sin(a) * 0.44, false));
    }
    return plates;
  }

  if (style === "archipelago") {
    // Organic curved island chains + scattered atolls across open ocean
    const chains = 2 + Math.floor(rand() * 2);
    for (let c = 0; c < chains; c++) {
      const sx = 0.14 + rand() * 0.3;
      const sy = 0.2 + rand() * 0.6;
      const angle = (rand() - 0.5) * 1.1;
      const steps = 4 + Math.floor(rand() * 2);
      for (let s = 0; s < steps; s++) {
        const t = s / steps;
        const x = Math.max(0.12, Math.min(0.88, sx + Math.cos(angle) * t * 0.58 + (rand() - 0.5) * 0.08));
        const y = Math.max(0.14, Math.min(0.86, sy + Math.sin(angle) * t * 0.48 + Math.sin(t * Math.PI) * 0.1 + (rand() - 0.5) * 0.08));
        plates.push(makePlate(x, y, true, -0.06));
      }
    }
    for (let i = 0; i < 14; i++) {
      plates.push(makePlate(0.06 + rand() * 0.88, 0.06 + rand() * 0.88, false));
    }
    return plates;
  }

  if (style === "inland_sea") {
    plates.push(makePlate(0.5 + (rand() - 0.5) * 0.06, 0.5 + (rand() - 0.5) * 0.06, false, -0.22));
    const gap = Math.floor(rand() * 8);
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + (rand() - 0.5) * 0.2;
      const r = 0.31 + rand() * 0.06;
      plates.push(makePlate(0.5 + Math.cos(a) * r, 0.5 + Math.sin(a) * r, i !== gap, i === gap ? -0.08 : 0.05));
    }
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + 0.35;
      plates.push(makePlate(0.5 + Math.cos(a) * 0.56, 0.5 + Math.sin(a) * 0.56, false));
    }
    return plates;
  }

  if (style === "coast") {
    const side = Math.floor(rand() * 4);
    for (let i = 0; i < 6; i++) {
      const t = 0.12 + (i / 5) * 0.76 + (rand() - 0.5) * 0.07;
      const depth = 0.16 + rand() * 0.22;
      const [x, y] =
        side === 0 ? [depth, t]
          : side === 1 ? [1 - depth, t]
            : side === 2 ? [t, depth]
              : [t, 1 - depth];
      plates.push(makePlate(x, y, true, 0.05));
    }
    for (let i = 0; i < 9; i++) {
      const t = 0.08 + rand() * 0.84;
      const depth = 0.6 + rand() * 0.32;
      const [x, y] =
        side === 0 ? [depth, t]
          : side === 1 ? [1 - depth, t]
            : side === 2 ? [t, depth]
              : [t, 1 - depth];
      plates.push(makePlate(x, y, i === 0, i === 0 ? -0.08 : 0));
    }
    return plates;
  }

  // Default: "continents" — 3 to 4 clearly separated continental masses + intervening ocean plates
  const count = 3 + Math.floor(rand() * 2);
  const landCenters: Point[] = [];
  for (let tries = 0; tries < 80 && landCenters.length < count; tries++) {
    const x = 0.16 + rand() * 0.68;
    const y = 0.18 + rand() * 0.64;
    if (landCenters.some(([ox, oy]) => Math.hypot(x - ox, y - oy) < 0.32)) continue;
    landCenters.push([x, y]);
    plates.push(makePlate(x, y, true, 0.06));
    // Add a tight companion lobe for organic coastline asymmetry
    plates.push(makePlate(x + (rand() - 0.5) * 0.1, y + (rand() - 0.5) * 0.1, true, -0.02));
  }
  // Place explicit ocean trench plates at midpoints between continents so straits stay open
  for (let a = 0; a < landCenters.length; a++) {
    for (let b = a + 1; b < landCenters.length; b++) {
      const mx = (landCenters[a][0] + landCenters[b][0]) * 0.5;
      const my = (landCenters[a][1] + landCenters[b][1]) * 0.5;
      plates.push(makePlate(mx, my, false, -0.14));
    }
  }
  for (let i = 0; i < 12; i++) {
    plates.push(makePlate(0.05 + rand() * 0.9, 0.05 + rand() * 0.9, false));
  }
  return plates;
}

function blur2D(src: Float32Array, cols: number, rows: number, radius: number): Float32Array {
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

function classifyBiome(h: number, temp: number, moist: number): number {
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
  const INF = 9999;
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

  // 6. Natural meandering rivers guided by elevation + distance-to-ocean potential field
  const rivers: RiverPath[] = [];
  const riverRand = random(`${seed}:${style}:hydro3`);
  const idxOf = (px: number, py: number) =>
    Math.min(rows - 1, Math.max(0, Math.floor((py * rows) / H))) * cols +
    Math.min(cols - 1, Math.max(0, Math.floor((px * cols) / W)));

  // Compute land-to-sea Chamfer distance so rivers always find a natural watershed path to the coast
  const landDist = new Float32Array(count);
  for (let k = 0; k < count; k++) landDist[k] = heights[k] < 0 ? 0 : INF;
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
  const potential = new Float32Array(count);
  for (let k = 0; k < count; k++) {
    potential[k] = heights[k] < 0 ? -0.5 : heights[k] * 0.55 + Math.min(1, landDist[k] / (cols * 0.28)) * 0.85;
  }
  const flowElev = blur2D(potential, cols, rows, Math.max(3, Math.round(cols / 120)));

  for (let r = 0; r < 80 && rivers.length < 14; r++) {
    let cx = W * (0.08 + riverRand() * 0.84);
    let cy = H * (0.08 + riverRand() * 0.84);
    const startK = idxOf(cx, cy);
    if (heights[startK] < 0.36 || landDist[startK] < cols * 0.05) continue;
    if (rivers.some((rv) => Math.hypot(rv.points[0][0] - cx, rv.points[0][1] - cy) < 52)) continue;

    const pts: Point[] = [[cx, cy]];
    let vx = 0;
    let vy = 0;
    let reachedSea = false;
    const stepPx = 6.5;

    for (let step = 0; step < 120; step++) {
      const k = idxOf(cx, cy);
      if (heights[k] < 0) {
        reachedSea = true;
        break;
      }
      const col = k % cols;
      const row = (k / cols) | 0;
      if (col <= 3 || col >= cols - 4 || row <= 3 || row >= rows - 4) break;

      const gx = flowElev[k + 3] - flowElev[k - 3];
      const gy = flowElev[k + cols * 3] - flowElev[k - cols * 3];
      const glen = Math.hypot(gx, gy) || 1;
      const dx = -gx / glen;
      const dy = -gy / glen;
      const meander = Math.sin(step * 0.42 + r * 2.3) * 0.3;
      vx = vx * 0.52 + (dx - dy * meander) * 0.48;
      vy = vy * 0.52 + (dy + dx * meander) * 0.48;
      const vlen = Math.hypot(vx, vy) || 1;
      cx += (vx / vlen) * stepPx;
      cy += (vy / vlen) * stepPx;
      if (cx < 4 || cx > W - 4 || cy < 4 || cy > H - 4) break;
      pts.push([cx, cy]);
    }

    if (reachedSea && pts.length >= 8) {
      const sub = pts.filter((_, idx) => idx === 0 || idx === pts.length - 1 || idx % 2 === 0);
      rivers.push({ points: sub, strength: Math.min(1, pts.length / 42) });
    }
  }

  // Add branching tributary creeks that join main river trunks for authentic dendritic watersheds
  const mainCount = rivers.length;
  for (let t = 0; t < 50 && rivers.length < mainCount + 9; t++) {
    let cx = W * (0.1 + riverRand() * 0.8);
    let cy = H * (0.1 + riverRand() * 0.8);
    const startK = idxOf(cx, cy);
    if (heights[startK] < 0.24 || landDist[startK] < cols * 0.04) continue;
    if (rivers.some((rv) => Math.hypot(rv.points[0][0] - cx, rv.points[0][1] - cy) < 34)) continue;

    const pts: Point[] = [[cx, cy]];
    let vx = 0;
    let vy = 0;
    let joined = false;
    const stepPx = 5.5;

    for (let step = 0; step < 65; step++) {
      const k = idxOf(cx, cy);
      if (heights[k] < 0) break;
      const col = k % cols;
      const row = (k / cols) | 0;
      if (col <= 3 || col >= cols - 4 || row <= 3 || row >= rows - 4) break;

      // Check if we reached an existing main river channel
      if (step >= 5) {
        let hitPt: Point | null = null;
        for (let m = 0; m < mainCount && !hitPt; m++) {
          const mPts = rivers[m].points;
          for (let p = 1; p < mPts.length - 1; p++) {
            if (Math.hypot(mPts[p][0] - cx, mPts[p][1] - cy) < 9.5) {
              hitPt = mPts[p];
              break;
            }
          }
        }
        if (hitPt) {
          pts.push(hitPt);
          joined = true;
          break;
        }
      }

      const gx = flowElev[k + 3] - flowElev[k - 3];
      const gy = flowElev[k + cols * 3] - flowElev[k - cols * 3];
      const glen = Math.hypot(gx, gy) || 1;
      const dx = -gx / glen;
      const dy = -gy / glen;
      const meander = Math.sin(step * 0.48 + t * 1.7) * 0.26;
      vx = vx * 0.5 + (dx - dy * meander) * 0.5;
      vy = vy * 0.5 + (dy + dx * meander) * 0.5;
      const vlen = Math.hypot(vx, vy) || 1;
      cx += (vx / vlen) * stepPx;
      cy += (vy / vlen) * stepPx;
      if (cx < 4 || cx > W - 4 || cy < 4 || cy > H - 4) break;
      pts.push([cx, cy]);
    }

    if (joined && pts.length >= 6) {
      const sub = pts.filter((_, idx) => idx === 0 || idx === pts.length - 1 || idx % 2 === 0);
      rivers.push({ points: sub, strength: 0.34 });
    }
  }

  // Rasterize rivers directly into riverMask & riparian valley fields so rivers are CARVED into the terrain!
  const riverMask = new Float32Array(count);
  const riparian = new Float32Array(count);
  const scaleX = cols / W;
  const scaleY = rows / H;

  for (const rv of rivers) {
    const pts = rv.points;
    const totalSegs = pts.length - 1;
    for (let s = 0; s < totalSegs; s++) {
      const p0 = pts[Math.max(0, s - 1)];
      const p1 = pts[s];
      const p2 = pts[s + 1];
      const p3 = pts[Math.min(totalSegs, s + 2)];
      const samplesPerSeg = 10;
      for (let m = 0; m <= samplesPerSeg; m++) {
        const u = m / samplesPerSeg;
        const t = (s + u) / totalSegs;
        // Catmull-Rom point
        const u2 = u * u;
        const u3 = u2 * u;
        const rx = 0.5 * ((2 * p1[0]) + (-p0[0] + p2[0]) * u + (2 * p0[0] - 5 * p1[0] + 4 * p2[0] - p3[0]) * u2 + (-p0[0] + 3 * p1[0] - 3 * p2[0] + p3[0]) * u3);
        const ry = 0.5 * ((2 * p1[1]) + (-p0[1] + p2[1]) * u + (2 * p0[1] - 5 * p1[1] + 4 * p2[1] - p3[1]) * u2 + (-p0[1] + 3 * p1[1] - 3 * p2[1] + p3[1]) * u3);
        const gx = rx * scaleX;
        const gy = ry * scaleY;
        const waterRad = (0.55 + Math.pow(t, 1.35) * (1.25 + rv.strength * 1.1)) * scaleX;
        const valleyRad = waterRad * 4.5 + 3.2 * scaleX;
        const rCeil = Math.ceil(valleyRad);
        const cx0 = Math.max(0, Math.floor(gx - rCeil));
        const cx1 = Math.min(cols - 1, Math.ceil(gx + rCeil));
        const cy0 = Math.max(0, Math.floor(gy - rCeil));
        const cy1 = Math.min(rows - 1, Math.ceil(gy + rCeil));
        for (let py = cy0; py <= cy1; py++) {
          for (let px = cx0; px <= cx1; px++) {
            const k = py * cols + px;
            if (heights[k] < 0) continue;
            const d = Math.hypot(px - gx, py - gy);
            if (d < waterRad + 0.9) {
              const w = Math.max(0, Math.min(1, (waterRad + 0.9 - d) / 1.15));
              if (w > riverMask[k]) riverMask[k] = w;
            }
            if (d < valleyRad) {
              const v = Math.pow(1 - d / valleyRad, 1.6);
              if (v > riparian[k]) riparian[k] = v;
            }
          }
        }
      }
    }
  }

  const sim: WorldSimulation = { cols, rows, heights, ridges, temp, moisture, biome, realms, seaDist, riverMask, riparian, rivers };
  if (SIM_CACHE.size >= MAX_SIM_CACHE) {
    const oldest = SIM_CACHE.keys().next().value;
    if (oldest) SIM_CACHE.delete(oldest);
  }
  SIM_CACHE.set(key, sim);
  return sim;
}
