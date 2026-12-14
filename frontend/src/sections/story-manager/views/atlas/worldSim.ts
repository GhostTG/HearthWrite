import { noise2D, random, type Point } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import { buildPlates } from "./worldPlates";
import { blur2D, classifyBiome } from "./worldClimate";
import { buildRivers, rasterizeRivers, CHAMFER_INF } from "./worldRivers";
import { detectInlandLakes, erodeHeightfield } from "./worldErosion";
import type { LandmassSeed, WorldSimulation } from "./worldSimTypes";

export { BIOME_COLORS } from "./worldSimTypes";
export type { RiverPath, WorldSimulation } from "./worldSimTypes";

const SIM_CACHE = new Map<string, WorldSimulation>();
const MAX_SIM_CACHE = 8;

type ContinentLobe = { x: number; y: number; rx: number; ry: number; angle: number; group: number };

function buildContinentLobes(rand: () => number): { lobes: ContinentLobe[]; seeds: LandmassSeed[] } {
  // Stratified placement guarantees 3 to 4 clearly separated continents across the canvas
  const count = 3 + Math.floor(rand() * 2); // 3 or 4 continents
  const slots: Array<[number, number]> =
    count === 3
      ? [
          [0.24 + (rand() - 0.5) * 0.08, 0.34 + (rand() - 0.5) * 0.14],
          [0.75 + (rand() - 0.5) * 0.08, 0.32 + (rand() - 0.5) * 0.14],
          [0.50 + (rand() - 0.5) * 0.14, 0.72 + (rand() - 0.5) * 0.10],
        ]
      : [
          [0.24 + (rand() - 0.5) * 0.07, 0.29 + (rand() - 0.5) * 0.08],
          [0.75 + (rand() - 0.5) * 0.07, 0.29 + (rand() - 0.5) * 0.08],
          [0.27 + (rand() - 0.5) * 0.08, 0.72 + (rand() - 0.5) * 0.08],
          [0.74 + (rand() - 0.5) * 0.08, 0.72 + (rand() - 0.5) * 0.08],
        ];

  const lobes: ContinentLobe[] = [];
  const seeds: LandmassSeed[] = [];

  slots.forEach(([cx, cy], g) => {
    const mainRx = 0.155 + rand() * 0.055;
    const mainRy = 0.135 + rand() * 0.055;
    lobes.push({ x: cx, y: cy, rx: mainRx, ry: mainRy, angle: rand() * Math.PI, group: g });
    seeds.push({ x: cx, y: cy, area: mainRx * mainRy * 3.14 });
    // 2 asymmetric sub-lobes per continent for organic peninsulas & gulfs
    for (let s = 0; s < 2; s++) {
      const a = rand() * Math.PI * 2;
      const dist = 0.065 + rand() * 0.055;
      lobes.push({
        x: Math.max(0.12, Math.min(0.88, cx + Math.cos(a) * dist)),
        y: Math.max(0.14, Math.min(0.86, cy + Math.sin(a) * dist)),
        rx: 0.08 + rand() * 0.045,
        ry: 0.07 + rand() * 0.04,
        angle: rand() * Math.PI,
        group: g,
      });
    }
  });
  return { lobes, seeds };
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
  const key = `${seed}:${style}:${climate}:${seaLevelMode}:${cols}x${rows}:p1`;
  const cached = SIM_CACHE.get(key);
  if (cached) return cached;

  const rand = random(`${seed}:${style}:atlas-p1`);
  const warpNoise = noise2D(`${seed}:warp-p1`);
  const detailNoise = noise2D(`${seed}:detail-p1`);
  const ridgeNoise = noise2D(`${seed}:ridge-p1`);
  const plates = buildPlates(style, rand);
  const count = cols * rows;

  const rawHeights = new Float32Array(count);
  const ridges = new Float32Array(count);
  const rawTemp = new Float32Array(count);
  const rawMoist = new Float32Array(count);
  const biome = new Uint8Array(count);
  const realms = new Uint8Array(count);
  const seaDist = new Float32Array(count);

  const climateShift = (rand() - 0.5) * 0.14;
  const baseOceanRatio =
    style === "single" ? 0.52
      : style === "archipelago" ? 0.77
        : style === "inland_sea" ? 0.55
          : style === "coast" ? 0.54
            : 0.58;
  const seaDelta = seaLevelMode === "low" ? -0.10 : seaLevelMode === "high" ? 0.10 : 0;
  const oceanRatio = Math.max(0.28, Math.min(0.86, baseOceanRatio + seaDelta));

  // Style-specific guaranteed macro-topology structures
  const continentData = style === "continents" ? buildContinentLobes(rand) : null;
  const coastSide = Math.floor(rand() * 4); // 0=West, 1=East, 2=North, 3=South
  const straitAngle = rand() * Math.PI * 2;
  const straitAngle2 = straitAngle + Math.PI * (0.7 + rand() * 0.6);

  // Archipelago volcanic island nuclei (18 distinct islands + atolls)
  const islandNuclei: Array<{ x: number; y: number; r: number }> = [];
  if (style === "archipelago") {
    const chains = 3;
    for (let c = 0; c < chains; c++) {
      const sx = 0.14 + rand() * 0.25;
      const sy = 0.18 + (c / chains) * 0.62 + (rand() - 0.5) * 0.1;
      const ang = (rand() - 0.5) * 0.85;
      for (let i = 0; i < 6; i++) {
        const t = i / 5;
        const ix = Math.max(0.1, Math.min(0.9, sx + Math.cos(ang) * t * 0.64 + (rand() - 0.5) * 0.08));
        const iy = Math.max(0.12, Math.min(0.88, sy + Math.sin(ang) * t * 0.44 + Math.sin(t * Math.PI) * 0.09 + (rand() - 0.5) * 0.08));
        islandNuclei.push({ x: ix, y: iy, r: 0.036 + rand() * 0.044 });
      }
    }
  }

  // Single continent asymmetric lobes
  const singleLobes: ContinentLobe[] = [];
  if (style === "single") {
    const cx = 0.5 + (rand() - 0.5) * 0.06;
    const cy = 0.5 + (rand() - 0.5) * 0.06;
    singleLobes.push({ x: cx, y: cy, rx: 0.28, ry: 0.24, angle: rand() * Math.PI, group: 0 });
    for (let s = 0; s < 4; s++) {
      const a = (s / 4) * Math.PI * 2 + rand() * 0.6;
      singleLobes.push({
        x: cx + Math.cos(a) * (0.14 + rand() * 0.07),
        y: cy + Math.sin(a) * (0.11 + rand() * 0.06),
        rx: 0.12 + rand() * 0.06,
        ry: 0.10 + rand() * 0.05,
        angle: rand() * Math.PI,
        group: 0,
      });
    }
  }

  // 1. Topology-First Heightfield + Domain Warping + Selective Tectonic Mountain Spines
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Multi-scale domain warp for natural fractured fjords & headlands
      const wx = warpNoise(x * 3.8 + 3.7, y * 3.8 + 1.9, 3) * 0.095 + detailNoise(x * 11 + 1.1, y * 11 + 2.3, 2) * 0.022;
      const wy = warpNoise(x * 3.8 + 8.3, y * 3.8 + 6.1, 3) * 0.095 + detailNoise(x * 11 + 5.7, y * 11 + 4.9, 2) * 0.022;
      const px = x + wx;
      const py = y + wy;

      // Selective ridged tectonic mountain spines
      const r1 = 1 - Math.abs(ridgeNoise(px * 6.4 + 2.1, py * 6.4 + 6.3, 3));
      const r2 = 1 - Math.abs(ridgeNoise(px * 12.2 + 9.4, py * 12.2 + 3.2, 2));
      const ridgeMask = Math.pow(Math.max(0, r1 - 0.48) / 0.52, 2.0) * 0.8 + Math.pow(Math.max(0, r2 - 0.58) / 0.42, 2.2) * 0.28;
      const totalRidge = Math.min(1, ridgeMask);

      const fbm =
        detailNoise(px * 6.2, py * 6.2, 4) * 0.24 +
        detailNoise(px * 17 + 4.1, py * 17 + 7.9, 2) * 0.075;

      // Clean 6.5% ocean frame on map borders (except coast anchor edge)
      const border = Math.min(x, 1 - x, y, 1 - y);
      const marginDrop = border < 0.07 ? Math.pow((0.07 - border) / 0.07, 1.8) * 1.1 : 0;

      let macro = -0.5;

      if (style === "continents" && continentData) {
        // Evaluate best lobe per continent group, then carve guaranteed ocean strait between groups!
        const groupBest = new Float32Array(4).fill(-2);
        for (const lobe of continentData.lobes) {
          const dx = px - lobe.x;
          const dy = py - lobe.y;
          const ca = Math.cos(lobe.angle);
          const sa = Math.sin(lobe.angle);
          const lx = (dx * ca + dy * sa) / lobe.rx;
          const ly = (-dx * sa + dy * ca) / lobe.ry;
          const d = Math.hypot(lx, ly);
          const val = 0.65 - d * 0.78;
          if (val > groupBest[lobe.group]) groupBest[lobe.group] = val;
        }
        // Find top-1 and top-2 continent influences
        let g1 = -2;
        let g2 = -2;
        for (let g = 0; g < 4; g++) {
          if (groupBest[g] > g1) { g2 = g1; g1 = groupBest[g]; }
          else if (groupBest[g] > g2) { g2 = groupBest[g]; }
        }
        // Strait trench wherever two continents approach each other!
        const sep = g1 - g2;
        const straitCarve = sep < 0.14 ? Math.pow((0.14 - sep) / 0.14, 1.5) * 0.55 : 0;
        macro = g1 - straitCarve - marginDrop;
      } else if (style === "single") {
        let best = -2;
        for (const lobe of singleLobes) {
          const dx = px - lobe.x;
          const dy = py - lobe.y;
          const ca = Math.cos(lobe.angle);
          const sa = Math.sin(lobe.angle);
          const lx = (dx * ca + dy * sa) / lobe.rx;
          const ly = (-dx * sa + dy * ca) / lobe.ry;
          const val = 0.66 - Math.hypot(lx, ly) * 0.72;
          if (val > best) best = val;
        }
        macro = best - marginDrop;
      } else if (style === "archipelago") {
        let best = -0.65;
        for (const isl of islandNuclei) {
          const d = Math.hypot(px - isl.x, py - isl.y) / isl.r;
          const v = 0.58 - d * 0.68;
          if (v > best) best = v;
        }
        const microIslands = detailNoise(px * 13.5 + 3.1, py * 13.5 + 6.7, 3) * 0.34;
        macro = best + microIslands - marginDrop * 1.1;
      } else if (style === "inland_sea") {
        const dx = (px - 0.5) * 1.08;
        const dy = (py - 0.5) * 1.15;
        const r = Math.hypot(dx, dy);
        const ang = Math.atan2(dy, dx);
        // Ring peak at r ≈ 0.32, deep central sea for r < 0.20, outer ocean for r > 0.44
        const ring = 0.54 - Math.abs(r - 0.32) * 2.95;
        // Carve 1-2 navigable ocean straits connecting the inland sea to the outer ocean
        const aDiff1 = Math.abs(Math.atan2(Math.sin(ang - straitAngle), Math.cos(ang - straitAngle)));
        const aDiff2 = Math.abs(Math.atan2(Math.sin(ang - straitAngle2), Math.cos(ang - straitAngle2)));
        const strait1 = aDiff1 < 0.24 ? Math.cos((aDiff1 / 0.24) * (Math.PI / 2)) * 0.62 : 0;
        const strait2 = aDiff2 < 0.16 ? Math.cos((aDiff2 / 0.16) * (Math.PI / 2)) * 0.44 : 0;
        macro = ring - strait1 - strait2 - marginDrop;
      } else {
        // "coast": sweeping continental shelf anchored to one edge facing open sea + offshore islands
        const coord =
          coastSide === 0 ? px
            : coastSide === 1 ? 1 - px
              : coastSide === 2 ? py
                : 1 - py;
        const shelf = 0.56 - coord * 1.18;
        const offshore = coord > 0.58 && coord < 0.86 ? Math.max(0, detailNoise(px * 11.2, py * 11.2, 3) - 0.18) * 0.68 : 0;
        macro = shelf + offshore;
      }

      rawHeights[k] = macro + fbm + totalRidge * 0.30;
      ridges[k] = totalRidge;
    }
  }

  // 2. Percentile sea-level calibration + realistic elevation curve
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
      heights[k] = Math.min(1, Math.pow(norm, 1.65) * 0.78 + ridges[k] * 0.32);
    } else {
      heights[k] = -Math.min(1, -rel / maxDepth);
    }
  }

  // 3. Phase 1 Droplet Hydraulic Erosion (carves valleys, ridges, alluvial fans!)
  erodeHeightfield(heights, cols, rows, `${seed}:${style}`, style === "archipelago" ? 6000 : 12000);

  // 4. Phase 1 Priority-Flood Inland Lake Detection
  const lakeMask = detectInlandLakes(heights, cols, rows);

  // 5. Temperature & Orographic Rain-Shadow Moisture sweep
  const tempOffset = climate === "cold" ? -0.24 : climate === "arid" ? 0.15 : climate === "tropical" ? 0.22 : 0;
  const moistMult = climate === "cold" ? 0.92 : climate === "arid" ? 0.54 : climate === "tropical" ? 1.28 : 1.0;

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    const lat = 1 - Math.abs((y - 0.52 + climateShift) * 1.85);
    let airMoist = 0.82 * moistMult;
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      const h = heights[k];
      const x = i / cols;
      const tVar = detailNoise(x * 4.5 + 1.2, y * 4.5 + 3.4, 2) * 0.14;
      rawTemp[k] = Math.max(0, Math.min(1, lat * 0.96 + tempOffset + tVar - Math.max(0, h) * 0.44));
      if (h < 0 || lakeMask[k] > 0.2) {
        airMoist = Math.min(1, airMoist + 0.08 * moistMult);
        rawMoist[k] = 1;
      } else {
        const drop = (0.008 + Math.max(0, h - 0.32) * 0.105) / Math.max(0.55, moistMult);
        airMoist = Math.max(0.08, airMoist - drop);
        const mVar = detailNoise(x * 5.6 + 9.2, y * 5.6 + 2.8, 3) * 0.24;
        rawMoist[k] = Math.max(0, Math.min(1, airMoist + mVar));
      }
    }
  }

  const blurR = Math.max(2, Math.round(cols / 95));
  const temp = blur2D(rawTemp, cols, rows, blurR);
  const moisture = blur2D(rawMoist, cols, rows, blurR);

  // 6. Sea-distance Chamfer field (ocean shelf & coastal bathymetry)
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

  // 7. Rivers + Riparian Floodplains
  const rivers = buildRivers(seed, style, cols, rows, W, H, heights, count);
  const { riverMask, riparian } = rasterizeRivers(rivers, cols, rows, W, H, heights);

  // 8. Final Biome classification (boosted by lakes & riparian floodplains!)
  for (let k = 0; k < count; k++) {
    const h = heights[k];
    if (h < 0) {
      biome[k] = 0;
      continue;
    }
    const m = Math.min(1, moisture[k] + riparian[k] * 0.42 + lakeMask[k] * 0.35);
    biome[k] = classifyBiome(h, temp[k], m);
  }

  // 9. Political Realms (seeded strictly on fertile land!)
  const realmSeeds: Point[] = [];
  for (let tries = 0; tries < 140 && realmSeeds.length < 7; tries++) {
    const rx = 0.08 + rand() * 0.84;
    const ry = 0.1 + rand() * 0.8;
    const k = Math.floor(ry * rows) * cols + Math.floor(rx * cols);
    if (heights[k] <= 0.04 || heights[k] > 0.62 || lakeMask[k] > 0.2) continue;
    if (realmSeeds.some(([ox, oy]) => Math.hypot(rx - ox, ry - oy) < 0.16)) continue;
    realmSeeds.push([rx, ry]);
  }
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      if (heights[k] < 0) continue;
      const x = i / cols;
      const bWarp = warpNoise(x * 7.5 + 2.2, y * 7.5 + 8.4, 2) * 0.045;
      let best = 0;
      let bestD = Infinity;
      for (let s = 0; s < realmSeeds.length; s++) {
        const d = Math.hypot(x + bWarp - realmSeeds[s][0], y - bWarp - realmSeeds[s][1]);
        if (d < bestD) { bestD = d; best = s + 1; }
      }
      realms[k] = best;
    }
  }

  // Landmass centers for curved cartographic typography
  const landmasses: LandmassSeed[] =
    continentData
      ? continentData.seeds
      : style === "single"
        ? [{ x: 0.5, y: 0.5, area: 0.32 }]
        : style === "archipelago"
          ? islandNuclei.slice(0, 4).map((n) => ({ x: n.x, y: n.y, area: 0.05 }))
          : style === "inland_sea"
            ? [{ x: 0.24, y: 0.36, area: 0.16 }, { x: 0.76, y: 0.64, area: 0.16 }]
            : [{ x: coastSide === 0 ? 0.24 : coastSide === 1 ? 0.76 : 0.5, y: coastSide === 2 ? 0.26 : coastSide === 3 ? 0.74 : 0.5, area: 0.28 }];

  const result: WorldSimulation = {
    cols,
    rows,
    heights,
    ridges,
    temp,
    moisture,
    biome,
    realms,
    seaDist,
    riverMask,
    lakeMask,
    riparian,
    rivers,
    landmasses,
  };
  if (SIM_CACHE.size >= MAX_SIM_CACHE) {
    const first = SIM_CACHE.keys().next().value;
    if (first !== undefined) SIM_CACHE.delete(first);
  }
  SIM_CACHE.set(key, result);
  return result;
}
