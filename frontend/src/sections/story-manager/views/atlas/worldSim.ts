import { noise2D, random } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import { classifyBiome, simulateClimate } from "./worldClimate";
import { simulateGeopolitics } from "./worldGeopolitics";
import { buildRivers, rasterizeRivers, CHAMFER_INF } from "./worldRivers";
import { detectInlandLakes, erodeHeightfield } from "./worldErosion";
import type { LandmassSeed, WorldSimulation } from "./worldSimTypes";

export { BIOME_COLORS } from "./worldSimTypes";
export type { RiverPath, WorldSimulation } from "./worldSimTypes";

const SIM_CACHE = new Map<string, WorldSimulation>();
const MAX_SIM_CACHE = 8;

type TectonicPlate = { x: number; y: number; land: boolean; bias: number; vx: number; vy: number; scale: number };

function buildTectonicPlates(rand: () => number): { plates: TectonicPlate[]; seeds: LandmassSeed[] } {
  // 4 to 7 distinct continental plates + 4 to 6 oceanic basins for true multi-continent worlds!
  const landCount = 4 + Math.floor(rand() * 4); // 4, 5, 6, or 7 continents
  const oceanCount = 4 + Math.floor(rand() * 3);
  const plates: TectonicPlate[] = [];
  const seeds: LandmassSeed[] = [];

  let tries = 0;
  while (plates.length < landCount && tries < 220) {
    tries++;
    const x = 0.19 + rand() * 0.62;
    const y = 0.20 + rand() * 0.60;
    const minDist = landCount >= 6 ? 0.16 : 0.19;
    if (plates.every((p) => Math.hypot((p.x - x) * 1.12, p.y - y) > minDist)) {
      const a = rand() * Math.PI * 2;
      const scale = 0.42 + rand() * 0.56;
      plates.push({ x, y, land: true, bias: 0.32 + rand() * 0.20, vx: Math.cos(a), vy: Math.sin(a), scale });
      seeds.push({ x, y, area: scale * 0.06 });
    }
  }
  // Anchor outer oceanic basins near corners/edges so tectonic plates naturally pull away from walls
  const cornerOceans: Array<[number, number]> = [
    [0.04 + rand() * 0.06, 0.04 + rand() * 0.06],
    [0.90 + rand() * 0.06, 0.04 + rand() * 0.06],
    [0.04 + rand() * 0.06, 0.90 + rand() * 0.06],
    [0.90 + rand() * 0.06, 0.90 + rand() * 0.06],
  ];
  for (const [ox, oy] of cornerOceans) {
    const a = rand() * Math.PI * 2;
    plates.push({ x: ox, y: oy, land: false, bias: -0.52 - rand() * 0.24, vx: Math.cos(a), vy: Math.sin(a), scale: 0.95 });
  }
  for (let i = 0; i < oceanCount; i++) {
    const a = rand() * Math.PI * 2;
    plates.push({
      x: 0.12 + rand() * 0.76,
      y: 0.12 + rand() * 0.76,
      land: false,
      bias: -0.44 - rand() * 0.26,
      vx: Math.cos(a),
      vy: Math.sin(a),
      scale: 0.80 + rand() * 0.45,
    });
  }
  return { plates, seeds };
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
  droplets?: number,
): WorldSimulation {
  const dropCount = droplets ?? (style === "archipelago" ? 6000 : 12000);
  const key = `${seed}:${style}:${climate}:${seaLevelMode}:${cols}x${rows}:d${dropCount}:p2`;
  const cached = SIM_CACHE.get(key);
  if (cached) return cached;

  const rand = random(`${seed}:${style}:atlas-p2`);
  const warpA = noise2D(`${seed}:warpA-p2`);
  const warpB = noise2D(`${seed}:warpB-p2`);
  const macroNoise = noise2D(`${seed}:macro-p2`);
  const detailNoise = noise2D(`${seed}:detail-p2`);
  const ridgeNoise = noise2D(`${seed}:ridge-p2`);
  const count = cols * rows;

  const rawHeights = new Float32Array(count);
  const ridges = new Float32Array(count);
  const biome = new Uint8Array(count);
  const seaDist = new Float32Array(count);

  const climateShift = (rand() - 0.5) * 0.16;
  const baseOceanRatio =
    style === "single" ? 0.62 + (rand() - 0.5) * 0.06
      : style === "archipelago" ? 0.77 + (rand() - 0.5) * 0.05
        : style === "inland_sea" ? 0.60 + (rand() - 0.5) * 0.06
          : style === "coast" ? 0.52 + (rand() - 0.5) * 0.08
            : 0.64 + (rand() - 0.5) * 0.06;
  const seaDelta = seaLevelMode === "low" ? -0.065 : seaLevelMode === "high" ? 0.10 : 0;
  const oceanRatio = Math.max(0.28, Math.min(0.86, baseOceanRatio + seaDelta));

  // Style-specific organic tectonic parameters (NO fixed slots or circles!)
  const continentData = style === "continents" ? buildTectonicPlates(rand) : null;

  // Single continent: arbitrary orientation, elongation, & center offset
  const singleCx = 0.44 + rand() * 0.12;
  const singleCy = 0.44 + rand() * 0.12;
  const singleAng = rand() * Math.PI;
  const singleCos = Math.cos(singleAng);
  const singleSin = Math.sin(singleAng);
  const singleRx = 0.24 + rand() * 0.14;
  const singleRy = 0.16 + rand() * 0.12;
  const singleCurve = (rand() - 0.5) * 0.42; // bends landmass into crescents / sweeping arcs

  // Inland sea: asymmetric tilted basin sized cleanly inside the ocean frame
  const basinCx = 0.44 + rand() * 0.12;
  const basinCy = 0.44 + rand() * 0.12;
  const basinAng = rand() * Math.PI;
  const basinCos = Math.cos(basinAng);
  const basinSin = Math.sin(basinAng);
  const basinRx = 0.135 + rand() * 0.055;
  const basinRy = 0.105 + rand() * 0.045;
  const straitAngle = rand() * Math.PI * 2;
  const hasSecondStrait = rand() < 0.55;
  const straitAngle2 = straitAngle + Math.PI * (0.55 + rand() * 0.9);

  // Coast: arbitrary rotation angle (0 to 360 deg) + sweeping curve
  const coastAng = rand() * Math.PI * 2;
  const coastCos = Math.cos(coastAng);
  const coastSin = Math.sin(coastAng);
  const coastCurve = (rand() - 0.5) * 0.35;

  // Archipelago: 18 to 28 discrete scattered volcanic & coral island kernels along 2-3 arcs (NO giant blob!)
  const islands: Array<{ x: number; y: number; rx: number; ry: number; ang: number; peak: number }> = [];
  if (style === "archipelago") {
    const arcCount = 2 + Math.floor(rand() * 2);
    const totalIslands = 18 + Math.floor(rand() * 11);
    const arcs = Array.from({ length: arcCount }, () => ({
      cx: 0.24 + rand() * 0.52,
      cy: 0.24 + rand() * 0.52,
      ang: rand() * Math.PI,
      len: 0.26 + rand() * 0.26,
      bend: (rand() - 0.5) * 0.22,
    }));
    for (let m = 0; m < totalIslands; m++) {
      const arc = arcs[m % arcs.length];
      const t = (rand() - 0.5) * 2;
      const u = t * arc.len;
      const v = t * t * arc.bend + (rand() - 0.5) * 0.14;
      const ix = Math.max(0.14, Math.min(0.86, arc.cx + u * Math.cos(arc.ang) - v * Math.sin(arc.ang)));
      const iy = Math.max(0.14, Math.min(0.86, arc.cy + u * Math.sin(arc.ang) + v * Math.cos(arc.ang)));
      const isMajor = m < 4;
      islands.push({
        x: ix,
        y: iy,
        rx: isMajor ? 0.055 + rand() * 0.032 : 0.022 + rand() * 0.026,
        ry: isMajor ? 0.038 + rand() * 0.026 : 0.016 + rand() * 0.022,
        ang: rand() * Math.PI,
        peak: isMajor ? 0.72 + rand() * 0.25 : 0.48 + rand() * 0.34,
      });
    }
  }

  // Randomize noise domain offsets per seed so macro structure shifts completely
  const offX = rand() * 20;
  const offY = rand() * 20;

  // 1. Recursive Domain-Warped Tectonic Fractal Heightfield
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Two-stage recursive domain warp: strong sweeping capes, crooked peninsulas & deep fjords
      const qx = warpA(x * 2.4 + offX, y * 2.4 + offY, 3) * 0.19;
      const qy = warpA(x * 2.4 + offX + 5.2, y * 2.4 + offY + 1.3, 3) * 0.19;
      const wx = warpB((x + qx) * 3.8 + offX + 1.7, (y + qy) * 3.8 + offY + 9.2, 3) * 0.14
        + detailNoise(x * 13 + offX, y * 13 + offY, 2) * 0.025;
      const wy = warpB((x + qx) * 3.8 + offX + 8.3, (y + qy) * 3.8 + offY + 2.8, 3) * 0.14
        + detailNoise(x * 13 + offX + 4.1, y * 13 + offY + 6.7, 2) * 0.025;
      const px = x + wx;
      const py = y + wy;

      // High-contrast 6-octave fractal FBM (primary driver of organic bays, peninsulas & jagged coastlines!)
      const fbm =
        macroNoise(px * 2.5 + offX, py * 2.5 + offY, 4) * 0.74 +
        detailNoise(px * 7.8 + offX + 3.1, py * 7.8 + offY + 7.2, 3) * 0.25 +
        detailNoise(px * 20.0 + offX + 1.9, py * 20.0 + offY + 4.4, 2) * 0.085;

      // Sweeping tectonic mountain spines (curved ridged multifractal)
      const r1 = 1 - Math.abs(ridgeNoise(px * 4.8 + offX + 2.1, py * 4.8 + offY + 6.3, 3));
      const r2 = 1 - Math.abs(ridgeNoise(px * 11.4 + offX + 9.4, py * 11.4 + offY + 3.2, 2));
      const ridgeMask = Math.pow(Math.max(0, r1 - 0.46) / 0.54, 2.1) * 0.82 + Math.pow(Math.max(0, r2 - 0.56) / 0.44, 2.2) * 0.26;
      const totalRidge = Math.min(1, ridgeMask);

      // Store unmasked rawHeight so percentile seaLevel calibrates purely on real tectonic/fractal
      // geography (never letting an outer border mask shift seaLevel and flood interior seas!)
      const marginDrop = 0;

      let macro: number;

      if (style === "continents" && continentData) {
        // Organic warped tectonic Voronoi plates with natural colliding mountain uplift & oceanic rifts
        let d1 = 9;
        let d2 = 9;
        let p1 = continentData.plates[0];
        let p2 = continentData.plates[0];
        for (const pl of continentData.plates) {
          const d = Math.hypot((px - pl.x) * 1.1, py - pl.y) / pl.scale;
          if (d < d1) { d2 = d1; p2 = p1; d1 = d; p1 = pl; }
          else if (d < d2) { d2 = d; p2 = pl; }
        }
        const edgeGap = d2 - d1;
        // Smooth tectonic transition + subtle coastal uplift where land meets ocean
        const plateBlend = Math.min(1, edgeGap / 0.16);
        macro = p1.bias * (0.45 + plateBlend * 0.55) + p2.bias * (1 - plateBlend) * 0.45;
        // Convergent mountain uplift along colliding plate boundaries
        const collision = p1.land !== p2.land && edgeGap < 0.11 ? (1 - edgeGap / 0.11) * 0.24 : 0;
        // Deep guaranteed ocean strait between two separate continental plates so continents stay clearly distinct!
        const rift = p1.land && p2.land && edgeGap < 0.16 ? (1 - edgeGap / 0.16) * 1.18 : 0;
        macro = macro + collision - rift - marginDrop;
      } else if (style === "single") {
        // Asymmetric, elongated, curved supercontinent with deep organic gulfs (never a circle!)
        const dx = px - singleCx;
        const dy = py - singleCy;
        const u = dx * singleCos + dy * singleSin;
        const v = -dx * singleSin + dy * singleCos + u * u * singleCurve;
        const dist = Math.hypot(u / (singleRx * 1.18), v / (singleRy * 0.62));
        const ang = Math.atan2(v, u);
        const gulf = Math.sin(ang * 2 + offX) * 0.20 + Math.cos(ang * 3 + offY) * 0.18;
        macro = 0.46 - Math.pow(dist, 1.35) * 0.62 + gulf - marginDrop;
      } else if (style === "archipelago") {
        // Discrete scattered island kernels with high-frequency jagged coves (NO merged mainland blob!)
        let bestIsl = -0.65;
        for (const isl of islands) {
          const dx = px - isl.x;
          const dy = py - isl.y;
          const u = dx * Math.cos(isl.ang) + dy * Math.sin(isl.ang);
          const v = -dx * Math.sin(isl.ang) + dy * Math.cos(isl.ang);
          const dist = Math.hypot(u / isl.rx, v / isl.ry);
          if (dist < 1.9) {
            const val = isl.peak * (1 - Math.pow(dist / 1.45, 1.6)) - 0.12;
            if (val > bestIsl) bestIsl = val;
          }
        }
        const coveDetail = detailNoise(px * 14.0 + offX, py * 14.0 + offY, 3) * 0.22;
        macro = bestIsl + coveDetail;
      } else if (style === "inland_sea") {
        // Warped, asymmetric, tilted Mediterranean-style inland sea with deep outer gulfs & straits
        const dx = px - basinCx;
        const dy = py - basinCy;
        const u = (dx * basinCos + dy * basinSin) / (basinRx * 1.12);
        const v = (-dx * basinSin + dy * basinCos) / (basinRy * 0.78);
        const r = Math.hypot(u, v);
        const ang = Math.atan2(v, u);
        const outerBays = Math.sin(ang * 2 + offX) * 0.34 + Math.cos(ang * 3 + offY) * 0.28;
        const basinCut = r < 1.08 ? -1.85 * Math.pow(1 - r / 1.08, 1.05) : 0;
        const landRim = 0.44 - Math.max(0, r - 1.12) * 0.66 + outerBays;
        const aDiff1 = Math.abs(Math.atan2(Math.sin(ang - straitAngle), Math.cos(ang - straitAngle)));
        const strait1 = aDiff1 < 0.28 ? Math.cos((aDiff1 / 0.28) * (Math.PI / 2)) * 0.58 : 0;
        const aDiff2 = hasSecondStrait ? Math.abs(Math.atan2(Math.sin(ang - straitAngle2), Math.cos(ang - straitAngle2))) : 9;
        const strait2 = aDiff2 < 0.20 ? Math.cos((aDiff2 / 0.20) * (Math.PI / 2)) * 0.44 : 0;
        macro = landRim + basinCut - strait1 - strait2 - marginDrop;
      } else {
        // "coast": arbitrarily angled sweeping continental coastline + natural offshore islands
        const dx = px - 0.5;
        const dy = py - 0.5;
        const along = dx * coastCos + dy * coastSin;
        const across = -dx * coastSin + dy * coastCos + along * along * coastCurve;
        const shelf = 0.08 - across * 1.15;
        const offshore = across > 0.10 && across < 0.42
          ? Math.max(0, detailNoise(px * 10.5 + offX, py * 10.5 + offY, 3) - 0.16) * 0.62
          : 0;
        macro = shelf + offshore;
      }

      const fbmWeight = style === "archipelago" ? 0.14 : style === "continents" ? 0.46 : 0.72;
      rawHeights[k] = macro + fbm * fbmWeight + totalRidge * 0.18;
      ridges[k] = totalRidge;
    }
  }

  // 2. Percentile sea-level calibration on UNMASKED interior geography (preserves straits,
  //    inland seas, and archipelagos!), then apply organic outer ocean fade post-calibration.
  const samples: number[] = [];
  const stride = Math.max(1, Math.floor(count / 2400));
  for (let k = 0; k < count; k += stride) samples.push(rawHeights[k]);
  samples.sort((a, b) => a - b);
  const seaLevel = samples[Math.min(samples.length - 1, Math.floor(samples.length * oceanRatio))];
  const maxLand = Math.max(0.15, samples[samples.length - 1] - seaLevel);
  const maxDepth = Math.max(0.15, seaLevel - samples[0]);

  const heights = new Float32Array(count);
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const rel = rawHeights[k] - seaLevel;
      let h: number;
      if (rel >= 0) {
        // Earth-like hypsometric curve: ~62% of land forms broad, flat lowland plains/basins (0.02..0.16),
        // while localized tectonic spines rise steeply into alpine mountain ranges (0.45..0.95)!
        const norm = Math.min(1, rel / maxLand);
        const plainsBase = norm < 0.62
          ? 0.015 + (norm / 0.62) * 0.145
          : 0.16 + Math.pow((norm - 0.62) / 0.38, 1.5) * 0.56;
        const alpineBelt = Math.max(0, norm - 0.46) / 0.54;
        h = Math.min(1, plainsBase + ridges[k] * alpineBelt * 0.38);
      } else {
        h = -Math.min(1, -rel / maxDepth);
      }

      // Post-calibration warped organic ocean margin (never shifts seaLevel, never hugs walls, never circles!)
      if (style !== "coast") {
        const wEdgeX = warpA(x * 4.2 + offX + 3.7, y * 4.2 + offY + 8.1, 2) * 0.055;
        const wEdgeY = warpA(x * 4.2 + offX + 9.1, y * 4.2 + offY + 2.4, 2) * 0.055;
        const sx = Math.abs((x + wEdgeX - 0.5) * 2.02);
        const sy = Math.abs((y + wEdgeY - 0.5) * 2.04);
        const superE = Math.pow(sx * sx * sx * sx + sy * sy * sy * sy, 0.25);
        if (superE > 0.76) {
          const t = (superE - 0.76) / 0.24;
          h -= Math.pow(t, 1.55) * 1.45;
        }
        // Final 3.5% guaranteed ocean rim
        const hardRim = Math.max(Math.abs(x - 0.5) * 2, Math.abs(y - 0.5) * 2);
        if (hardRim > 0.93) {
          h = Math.min(h, -0.18 - (hardRim - 0.93) * 6);
        }
      }
      heights[k] = Math.max(-1, Math.min(1, h));
    }
  }

  // 3. Phase 1 Droplet Hydraulic Erosion (carves valleys, ridges, alluvial fans!)
  erodeHeightfield(heights, cols, rows, `${seed}:${style}`, dropCount);

  // 4. Phase 1 Priority-Flood Inland Lake Detection
  const lakeMask = detectInlandLakes(heights, cols, rows);

  // 5. Causal 3-belt Wind & Orographic Rain-Shadow Climate
  const { temp, moisture } = simulateClimate(
    heights,
    lakeMask,
    cols,
    rows,
    climate,
    climateShift,
    warpA,
    macroNoise,
    detailNoise,
  );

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
  const { riverMask, riparian } = rasterizeRivers(rivers, cols, rows, W, H, heights, count);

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

  // 9. Causal Cost-Surface Political Realms, Natural Capitals & Trade Corridors
  const { realms, capitals, tradeRoutes } = simulateGeopolitics(
    heights,
    ridges,
    temp,
    moisture,
    biome,
    riverMask,
    lakeMask,
    riparian,
    cols,
    rows,
    W,
    H,
    rand,
  );

  // Landmass centers for curved cartographic typography
  const landmasses: LandmassSeed[] =
    continentData
      ? continentData.seeds
      : style === "single"
        ? [{ x: 0.5, y: 0.5, area: 0.32 }]
        : style === "archipelago"
          ? islands.slice(0, 8).map((a) => ({ x: a.x, y: a.y, area: 0.03 }))
          : style === "inland_sea"
            ? [{ x: basinCx, y: basinCy, area: 0.16 }]
            : [{ x: 0.5 - coastSin * 0.24, y: 0.5 + coastCos * 0.24, area: 0.28 }];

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
    capitals,
    tradeRoutes,
  };
  if (SIM_CACHE.size >= MAX_SIM_CACHE) {
    const first = SIM_CACHE.keys().next().value;
    if (first !== undefined) SIM_CACHE.delete(first);
  }
  SIM_CACHE.set(key, result);
  return result;
}
