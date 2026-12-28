import { noise2D, random } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import { classifyBiome, simulateClimate } from "./worldClimate";
import { simulateGeopolitics } from "./worldGeopolitics";
import { buildRivers, rasterizeRivers, CHAMFER_INF } from "./worldRivers";
import { detectInlandLakes, erodeHeightfield } from "./worldErosion";
import type { LandmassSeed, WorldSimulation } from "./worldSimTypes";
import { ASPECT_X, MAX_SIM_CACHE, SIM_CACHE, buildSingleContinentSkeleton, buildTectonicPlates, segmentFalloff } from "./worldSim";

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
  const key = `${seed}:${style}:${climate}:${seaLevelMode}:${cols}x${rows}:d${dropCount}:p3`;
  const cached = SIM_CACHE.get(key);
  if (cached) return cached;

  const rand = random(`${seed}:${style}:atlas-p4`);
  for (let i = 0; i < 8; i++) rand();
  const warpA = noise2D(`${seed}:warpA-p3`);
  const warpB = noise2D(`${seed}:warpB-p3`);
  const macroNoise = noise2D(`${seed}:macro-p3`);
  const detailNoise = noise2D(`${seed}:detail-p3`);
  const ridgeNoise = noise2D(`${seed}:ridge-p3`);
  const count = cols * rows;

  const rawHeights = new Float32Array(count);
  const ridges = new Float32Array(count);
  const biome = new Uint8Array(count);
  const seaDist = new Float32Array(count);

  const climateShift = (rand() - 0.5) * 0.22;
  const hemisphereFlip = rand() < 0.45;
  const baseOceanRatio =
    style === "single" ? 0.71 + (rand() - 0.5) * 0.05
      : style === "archipelago" ? 0.77 + (rand() - 0.5) * 0.05
        : style === "inland_sea" ? 0.66 + (rand() - 0.5) * 0.05
          : style === "coast" ? 0.52 + (rand() - 0.5) * 0.08
            : 0.69 + (rand() - 0.5) * 0.05;
  const seaDelta = seaLevelMode === "low" ? -0.065 : seaLevelMode === "high" ? 0.10 : 0;
  const oceanRatio = Math.max(0.28, Math.min(0.86, baseOceanRatio + seaDelta));

  // Style-specific organic tectonic skeletons
  const continentData = style === "continents" ? buildTectonicPlates(rand) : null;
  const singleSkeleton = style === "single" ? buildSingleContinentSkeleton(rand) : null;

  // Inland sea: asymmetric tilted basin with guaranteed non-circular eccentricity
  const basinCx = 0.44 + rand() * 0.12;
  const basinCy = 0.44 + rand() * 0.12;
  const basinAng = rand() * Math.PI;
  const basinCos = Math.cos(basinAng);
  const basinSin = Math.sin(basinAng);
  const basinRx = 0.155 + rand() * 0.045;
  const basinRy = basinRx * (0.56 + rand() * 0.14);
  const straitAngle = rand() * Math.PI * 2;
  const hasSecondStrait = rand() < 0.55;
  const straitAngle2 = straitAngle + Math.PI * (0.55 + rand() * 0.9);

  // Coast: arbitrary rotation angle (0 to 360 deg) + sweeping curve + deep estuary bay
  const coastAng = rand() * Math.PI * 2;
  const coastCos = Math.cos(coastAng);
  const coastSin = Math.sin(coastAng);
  const coastCurve = (rand() - 0.5) * 0.38;
  const coastBayOffset = (rand() - 0.5) * 0.36;

  // Archipelago: 22 to 34 discrete scattered volcanic & coral island kernels along 2-3 curved tectonic arcs
  const islands: Array<{ x: number; y: number; rx: number; ry: number; ang: number; peak: number }> = [];
  if (style === "archipelago") {
    const arcCount = 2 + Math.floor(rand() * 2);
    const totalIslands = 22 + Math.floor(rand() * 13);
    const arcs = Array.from({ length: arcCount }, () => ({
      cx: 0.24 + rand() * 0.52,
      cy: 0.24 + rand() * 0.52,
      ang: rand() * Math.PI,
      len: 0.26 + rand() * 0.26,
      bend: (rand() - 0.5) * 0.24,
    }));
    for (let m = 0; m < totalIslands; m++) {
      const arc = arcs[m % arcs.length];
      const t = (rand() - 0.5) * 2;
      const u = t * arc.len;
      const v = t * t * arc.bend + (rand() - 0.5) * 0.14;
      const ix = Math.max(0.14, Math.min(0.86, arc.cx + u * Math.cos(arc.ang) - v * Math.sin(arc.ang)));
      const iy = Math.max(0.14, Math.min(0.86, arc.cy + u * Math.sin(arc.ang) + v * Math.cos(arc.ang)));
      const isMajor = m < 5;
      islands.push({
        x: ix,
        y: iy,
        rx: isMajor ? 0.052 + rand() * 0.032 : 0.018 + rand() * 0.024,
        ry: isMajor ? 0.036 + rand() * 0.026 : 0.014 + rand() * 0.020,
        ang: rand() * Math.PI,
        peak: isMajor ? 0.72 + rand() * 0.25 : 0.46 + rand() * 0.34,
      });
    }
  }

  const offX = rand() * 24;
  const offY = rand() * 24;

  // 1. Multi-Scale Domain-Warped Tectonic Fractal Heightfield
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Two-stage recursive domain warp + fine coastal headland/fjord micro-warp for vast continental scale
      const qx = warpA(x * 2.5 + offX, y * 2.5 + offY, 3) * 0.175;
      const qy = warpA(x * 2.5 + offX + 5.2, y * 2.5 + offY + 1.3, 3) * 0.175;
      const wx =
        warpB((x + qx) * 4.1 + offX + 1.7, (y + qy) * 4.1 + offY + 9.2, 3) * 0.125 +
        detailNoise(x * 15 + offX, y * 15 + offY, 2) * 0.024 +
        detailNoise(x * 36 + offX + 2.2, y * 36 + offY + 5.9, 2) * 0.009;
      const wy =
        warpB((x + qx) * 4.1 + offX + 8.3, (y + qy) * 4.1 + offY + 2.8, 3) * 0.125 +
        detailNoise(x * 15 + offX + 4.1, y * 15 + offY + 6.7, 2) * 0.024 +
        detailNoise(x * 36 + offX + 7.4, y * 36 + offY + 1.8, 2) * 0.009;
      const px = x + wx;
      const py = y + wy;

      // Multi-octave continental FBM: macro structure + regional bays + intricate fine coastal fjords/skerries
      const fbm =
        macroNoise(px * 2.5 + offX, py * 2.5 + offY, 4) * 0.74 +
        detailNoise(px * 7.8 + offX + 3.1, py * 7.8 + offY + 7.2, 3) * 0.25 +
        detailNoise(px * 22.0 + offX + 1.9, py * 22.0 + offY + 4.4, 2) * 0.09 +
        detailNoise(px * 52.0 + offX + 6.3, py * 52.0 + offY + 2.7, 2) * 0.038;

      // Sweeping narrow tectonic mountain spines (sharp ridged multifractal cordilleras, never broad flat pillows)
      const r1 = 1 - Math.abs(ridgeNoise(px * 4.8 + offX + 2.1, py * 4.8 + offY + 6.3, 3));
      const r2 = 1 - Math.abs(ridgeNoise(px * 12.8 + offX + 9.4, py * 12.8 + offY + 3.2, 2));
      let ridgeMask =
        Math.pow(Math.max(0, r1 - 0.54) / 0.46, 2.35) * 0.86 +
        Math.pow(Math.max(0, r2 - 0.60) / 0.40, 2.3) * 0.26;

      let macro: number;

      if (style === "continents" && continentData) {
        let d1 = 9;
        let d2 = 9;
        let p1 = continentData.plates[0];
        let p2 = continentData.plates[0];
        for (const pl of continentData.plates) {
          const d = Math.hypot((px - pl.x) * ASPECT_X * 0.88, py - pl.y) / pl.scale;
          if (d < d1) {
            d2 = d1;
            p2 = p1;
            d1 = d;
            p1 = pl;
          } else if (d < d2) {
            d2 = d;
            p2 = pl;
          }
        }
        const edgeGap = d2 - d1;
        const plateBlend = Math.min(1, edgeGap / 0.16);
        macro = p1.bias * (0.45 + plateBlend * 0.55) + p2.bias * (1 - plateBlend) * 0.45;
        // Convergent mountain uplift along colliding plate boundaries or internal continent sutures
        const isCoastCollision = p1.land !== p2.land && edgeGap < 0.11;
        const isInternalSuture = p1.land && p2.land && p1.group === p2.group && edgeGap < 0.08;
        const collision = isCoastCollision
          ? (1 - edgeGap / 0.11) * 0.24
          : isInternalSuture
            ? (1 - edgeGap / 0.08) * 0.16
            : 0;
        if (isCoastCollision || isInternalSuture) {
          ridgeMask = Math.min(1.1, ridgeMask * (1 + collision * 3.2) + (r1 > 0.68 ? collision * 0.65 : 0));
        }
        // Broad warped ocean basin between DIFFERENT continent groups (varied width, never a uniform canal!)
        const riftWarp = 0.21 + macroNoise(px * 3.4 + offX, py * 3.4 + offY, 2) * 0.09;
        const rift =
          p1.land && p2.land && p1.group !== p2.group && edgeGap < riftWarp
            ? Math.pow(1 - edgeGap / riftWarp, 1.25) * 1.28
            : 0;
        macro = macro + collision - rift;
      } else if (style === "single" && singleSkeleton) {
        // Evaluate articulated multi-craton continental skeleton (soft-max union of lobes + peninsulas - gulfs)
        let bestLobe = -0.72;
        let secondLobe = -0.72;
        for (const lb of singleSkeleton.lobes) {
          const dx = (px - lb.x) * ASPECT_X;
          const dy = py - lb.y;
          const u = dx * lb.cos + dy * lb.sin;
          const v = -dx * lb.sin + dy * lb.cos;
          const d = Math.hypot(u / lb.rx, v / lb.ry);
          const val = lb.weight - Math.pow(d, 1.68) * 0.82;
          if (val > bestLobe) {
            secondLobe = bestLobe;
            bestLobe = val;
          } else if (val > secondLobe) {
            secondLobe = val;
          }
        }
        // Smooth tectonic fusion where adjacent craton lobes overlap
        const blendBonus = secondLobe > -0.35 ? Math.max(0, 0.13 - Math.abs(bestLobe - secondLobe) * 0.55) : 0;
        let field = bestLobe + blendBonus;

        for (const pen of singleSkeleton.peninsulas) {
          const pf = segmentFalloff(px, py, pen.x0, pen.y0, pen.x1, pen.y1, pen.w0, pen.w1);
          if (pf > 0) {
            const pVal = -0.22 + pf * (pen.weight + 0.24);
            if (pVal > field) field = pVal + Math.max(0, field + 0.25) * 0.18;
            else field += pf * 0.11;
          }
        }

        // Subtract tectonic rift gulfs / marginal seas
        for (const gf of singleSkeleton.gulfs) {
          const dx = (px - gf.x) * ASPECT_X;
          const dy = py - gf.y;
          const u = dx * gf.cos + dy * gf.sin;
          const v = -dx * gf.sin + dy * gf.cos;
          const d = Math.hypot(u / gf.rx, v / gf.ry);
          if (d < 1.35) {
            field -= Math.pow(1 - d / 1.35, 1.35) * gf.depth;
          }
        }

        // Focus mountain spines along tectonic craton collision sutures (modulating sharp ridges, NOT a wide plateau!)
        let sutureBoost = 0;
        for (const sut of singleSkeleton.sutures) {
          const sf = segmentFalloff(px, py, sut.x0, sut.y0, sut.x1, sut.y1, sut.width * 0.82, sut.width * 0.65);
          if (sf > 0) {
            field += sf * sut.uplift * 0.20;
            if (sf > sutureBoost) sutureBoost = sf;
          }
        }
        const sharpSpine = Math.pow(Math.max(0, r1 - 0.48) / 0.52, 2.1);
        ridgeMask = Math.min(1.1, ridgeMask * (0.55 + sutureBoost * 1.15) + sutureBoost * sharpSpine * 0.55);

        macro = field;
      } else if (style === "archipelago") {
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
        const coveDetail = detailNoise(px * 16.0 + offX, py * 16.0 + offY, 3) * 0.22;
        macro = bestIsl + coveDetail;
      } else if (style === "inland_sea") {
        // Warped, asymmetric, tilted Mediterranean-style inland sea with deep outer gulfs & straits
        const dx = px - basinCx;
        const dy = py - basinCy;
        const u = (dx * basinCos + dy * basinSin) / (basinRx * 1.12);
        const v = (-dx * basinSin + dy * basinCos) / (basinRy * 0.78);
        const r = Math.hypot(u, v);
        const ang = Math.atan2(v, u);
        const outerBays = Math.sin(ang * 2 + offX) * 0.36 + Math.cos(ang * 3 + offY) * 0.30;
        const basinCut = r < 1.08 ? -1.88 * Math.pow(1 - r / 1.08, 1.05) : 0;
        const landRim = 0.44 - Math.max(0, r - 1.12) * 0.66 + outerBays;
        const aDiff1 = Math.abs(Math.atan2(Math.sin(ang - straitAngle), Math.cos(ang - straitAngle)));
        const strait1 = aDiff1 < 0.28 ? Math.cos((aDiff1 / 0.28) * (Math.PI / 2)) * 0.58 : 0;
        const aDiff2 = hasSecondStrait ? Math.abs(Math.atan2(Math.sin(ang - straitAngle2), Math.cos(ang - straitAngle2))) : 9;
        const strait2 = aDiff2 < 0.20 ? Math.cos((aDiff2 / 0.20) * (Math.PI / 2)) * 0.44 : 0;
        macro = landRim + basinCut - strait1 - strait2;
      } else {
        // "coast": arbitrarily angled sweeping continental coastline + deep estuary gulf + offshore island chain
        const dx = px - 0.5;
        const dy = py - 0.5;
        const along = dx * coastCos + dy * coastSin;
        const across = -dx * coastSin + dy * coastCos + along * along * coastCurve;
        const bayCut = Math.exp(-Math.pow((along - coastBayOffset) / 0.14, 2) - Math.pow((across + 0.04) / 0.16, 2)) * 0.42;
        const shelf = 0.09 - across * 1.15 - bayCut;
        const offshore =
          across > 0.08 && across < 0.42
            ? Math.max(0, detailNoise(px * 12.0 + offX, py * 12.0 + offY, 3) - 0.15) * 0.64
            : 0;
        macro = shelf + offshore;
      }

      const totalRidge = Math.min(1, ridgeMask);
      const fbmWeight = style === "archipelago" ? 0.15 : style === "continents" ? 0.46 : style === "single" ? 0.46 : 0.72;
      rawHeights[k] = macro + fbm * fbmWeight + totalRidge * 0.19;
      ridges[k] = totalRidge;
    }
  }

  // 2. Percentile sea-level calibration on UNMASKED interior geography, followed by organic outer ocean fade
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
        // Continental hypsometric curve: broad lowland plains & rolling basins, rising sharply along tectonic cordilleras
        const norm = Math.min(1, rel / maxLand);
        const plainsBase =
          norm < 0.64
            ? 0.015 + (norm / 0.64) * 0.155
            : 0.17 + Math.pow((norm - 0.64) / 0.36, 1.48) * 0.55;
        const alpineBelt = Math.max(0, norm - 0.42) / 0.58;
        h = Math.min(1, plainsBase + ridges[k] * alpineBelt * 0.40);
      } else {
        h = -Math.min(1, -rel / maxDepth);
      }

      if (style !== "coast") {
        const wEdgeX = warpA(x * 4.2 + offX + 3.7, y * 4.2 + offY + 8.1, 2) * 0.056;
        const wEdgeY = warpA(x * 4.2 + offX + 9.1, y * 4.2 + offY + 2.4, 2) * 0.056;
        const sx = Math.abs((x + wEdgeX - 0.5) * 2.02);
        const sy = Math.abs((y + wEdgeY - 0.5) * 2.04);
        const superE = Math.pow(sx * sx * sx * sx + sy * sy * sy * sy, 0.25);
        if (superE > 0.73) {
          const t = (superE - 0.73) / 0.27;
          const marginCoves = Math.max(0, detailNoise(x * 9.5 + offX + 4.2, y * 9.5 + offY + 1.8, 2) + 0.15) * 0.26 * t;
          h -= Math.pow(t, 1.52) * 1.48 + marginCoves;
        }
        const hardRim = Math.max(Math.abs(x - 0.5) * 2, Math.abs(y - 0.5) * 2);
        if (hardRim > 0.93) {
          h = Math.min(h, -0.18 - (hardRim - 0.93) * 6);
        }
      }
      heights[k] = Math.max(-1, Math.min(1, h));
    }
  }

  // 3. Droplet Hydraulic Erosion (carves valleys, ridges, alluvial fans)
  erodeHeightfield(heights, cols, rows, `${seed}:${style}`, dropCount);

  // 4. Priority-Flood Inland Lake Detection
  const lakeMask = detectInlandLakes(heights, cols, rows);

  // 5. Causal 2D Prevailing-Wind, Orographic Rain-Shadow & Regional Latitude Climate
  const { temp, moisture } = simulateClimate(
    heights,
    ridges,
    lakeMask,
    cols,
    rows,
    climate,
    climateShift,
    warpA,
    macroNoise,
    detailNoise,
    style,
    hemisphereFlip,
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

  // 8. Final Biome classification (incorporating diffused riparian & lake basin moisture into sim.moisture!)
  for (let k = 0; k < count; k++) {
    const h = heights[k];
    if (h < 0) {
      biome[k] = 0;
      continue;
    }
    const m = Math.min(1, moisture[k] + riparian[k] * 0.32 + lakeMask[k] * 0.30);
    moisture[k] = m;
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

  const landmasses: LandmassSeed[] =
    continentData
      ? continentData.seeds
      : singleSkeleton
        ? [{ x: singleSkeleton.centerX, y: singleSkeleton.centerY, area: 0.32 }]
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
