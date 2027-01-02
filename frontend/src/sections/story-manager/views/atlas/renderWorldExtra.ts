import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W, type RGB, type Scene } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle, WorldTheme } from "./presets";
import { sampleContinuousBiomeColor } from "./worldClimate";
import { BIOME_COLORS, simulateWorld, type WorldSimulation } from "./worldSim";
import { applySculptOpsPooled, createSculptScratchPool, type SculptDirtyRect } from "./worldSculpt";
import { drawBiomeDetailStamps, drawCartoStamp, stampPaletteForTheme } from "./worldStamps";
import { drawMapVignette, drawOrnateCompassRose, drawRhumbLines } from "./atlas2dCraft";
import { drawAtlasDegreeFrame } from "./tier3Cartography";
import { NIGHT_BIOME_WASH, PARCHMENT_BIOME_WASH, POLITICAL_REALM_FILLS, drawMountainRange, drawWoodlandCanopies } from "./renderWorld";

let pooledRasterCanvas: HTMLCanvasElement | null = null;
let pooledRasterCtx: CanvasRenderingContext2D | null = null;
let pooledRasterImg: ImageData | null = null;
let pooledRasterCols = 0;
let pooledRasterRows = 0;

let pooledBufCount = 0;
let pooledLocalR: Float32Array | null = null;
let pooledLocalG: Float32Array | null = null;
let pooledLocalB: Float32Array | null = null;
let pooledLandW: Float32Array | null = null;
let pooledBlurTmp: Float32Array | null = null;
let pooledBlurR: Float32Array | null = null;
let pooledBlurG: Float32Array | null = null;
let pooledBlurB: Float32Array | null = null;
let pooledBlurW: Float32Array | null = null;

const pooledSculpt = createSculptScratchPool();

let ecotoneValid = false;
let ecotoneBaseSim: WorldSimulation | null = null;
let ecotoneTheme: WorldTheme = "biome";
let ecotoneCols = 0;
let ecotoneRows = 0;
let ecotoneHadSculpt = false;

let cachedReliefCanvas: HTMLCanvasElement | null = null;
let cachedReliefCtx: CanvasRenderingContext2D | null = null;
let cachedReliefFullKey = "";
let cachedReliefBaseKey = "";

let cachedChromeCanvas: HTMLCanvasElement | null = null;
let cachedChromeCtx: CanvasRenderingContext2D | null = null;
let cachedChromeKey = "";

function getPooledWorldRaster(cols: number, rows: number) {
  if (!pooledRasterCanvas) {
    pooledRasterCanvas = document.createElement("canvas");
    pooledRasterCtx = pooledRasterCanvas.getContext("2d");
  }
  if (!pooledRasterCtx) throw new Error("Atlas terrain canvas unavailable");
  if (pooledRasterCols !== cols || pooledRasterRows !== rows || !pooledRasterImg) {
    pooledRasterCanvas.width = cols;
    pooledRasterCanvas.height = rows;
    pooledRasterImg = pooledRasterCtx.createImageData(cols, rows);
    pooledRasterCols = cols;
    pooledRasterRows = rows;
  }
  return { canvas: pooledRasterCanvas, ctx: pooledRasterCtx, img: pooledRasterImg };
}

function getPooledEcotoneBuffers(count: number) {
  if (
    pooledBufCount !== count ||
    !pooledLocalR ||
    !pooledLocalG ||
    !pooledLocalB ||
    !pooledLandW ||
    !pooledBlurTmp ||
    !pooledBlurR ||
    !pooledBlurG ||
    !pooledBlurB ||
    !pooledBlurW
  ) {
    pooledLocalR = new Float32Array(count);
    pooledLocalG = new Float32Array(count);
    pooledLocalB = new Float32Array(count);
    pooledLandW = new Float32Array(count);
    pooledBlurTmp = new Float32Array(count);
    pooledBlurR = new Float32Array(count);
    pooledBlurG = new Float32Array(count);
    pooledBlurB = new Float32Array(count);
    pooledBlurW = new Float32Array(count);
    pooledBufCount = count;
    ecotoneValid = false;
  }
  return {
    localR: pooledLocalR,
    localG: pooledLocalG,
    localB: pooledLocalB,
    landW: pooledLandW,
    blurTmp: pooledBlurTmp,
    blurR: pooledBlurR,
    blurG: pooledBlurG,
    blurB: pooledBlurB,
    blurW: pooledBlurW,
  };
}

/** Zero-allocation separable box blur restricted to an output bounding box [x0..x1, y0..y1]. */
function blur2DInto(
  src: Float32Array,
  dst: Float32Array,
  tmp: Float32Array,
  cols: number,
  rows: number,
  radius: number,
  x0: number,
  x1: number,
  y0: number,
  y1: number,
): void {
  if (radius <= 0) {
    for (let j = y0; j <= y1; j++) {
      const rowOff = j * cols;
      for (let i = x0; i <= x1; i++) dst[rowOff + i] = src[rowOff + i];
    }
    return;
  }
  const invSpan = 1 / (radius * 2 + 1);
  const hy0 = Math.max(0, y0 - radius);
  const hy1 = Math.min(rows - 1, y1 + radius);

  // Horizontal pass into pooled tmp for rows needed by vertical pass
  for (let j = hy0; j <= hy1; j++) {
    const rowOff = j * cols;
    let sum = 0;
    for (let k = x0 - radius; k <= x0 + radius; k++) {
      const ci = k < 0 ? 0 : k >= cols ? cols - 1 : k;
      sum += src[rowOff + ci];
    }
    for (let i = x0; i <= x1; i++) {
      tmp[rowOff + i] = sum * invSpan;
      const addIdx = i + radius + 1 < cols ? i + radius + 1 : cols - 1;
      const subIdx = i - radius > 0 ? i - radius : 0;
      sum += src[rowOff + addIdx] - src[rowOff + subIdx];
    }
  }

  // Vertical pass into dst strictly within [x0..x1, y0..y1]
  for (let i = x0; i <= x1; i++) {
    let sum = 0;
    for (let k = y0 - radius; k <= y0 + radius; k++) {
      const cj = k < 0 ? 0 : k >= rows ? rows - 1 : k;
      sum += tmp[cj * cols + i];
    }
    for (let j = y0; j <= y1; j++) {
      dst[j * cols + i] = sum * invSpan;
      const addIdx = j + radius + 1 < rows ? j + radius + 1 : rows - 1;
      const subIdx = j - radius > 0 ? j - radius : 0;
      sum += tmp[addIdx * cols + i] - tmp[subIdx * cols + i];
    }
  }
}

function getOverlayCanvas(kind: "relief" | "chrome"): { canvas: HTMLCanvasElement; ctx: CanvasRenderingContext2D } | null {
  if (typeof document === "undefined") return null;
  if (kind === "relief") {
    if (!cachedReliefCanvas) {
      cachedReliefCanvas = document.createElement("canvas");
      cachedReliefCanvas.width = W;
      cachedReliefCanvas.height = H;
      cachedReliefCtx = cachedReliefCanvas.getContext("2d");
    }
    return cachedReliefCtx ? { canvas: cachedReliefCanvas, ctx: cachedReliefCtx } : null;
  }
  if (!cachedChromeCanvas) {
    cachedChromeCanvas = document.createElement("canvas");
    cachedChromeCanvas.width = W;
    cachedChromeCanvas.height = H;
    cachedChromeCtx = cachedChromeCanvas.getContext("2d");
  }
  return cachedChromeCtx ? { canvas: cachedChromeCanvas, ctx: cachedChromeCtx } : null;
}

export function renderWorld(scene: Scene, simOverride?: WorldSimulation) {
  const { ctx, palette: p, layers, features, seed, style, theme = "biome", climate = "temperate", seaLevel = "balanced", sculptOps, preview } = scene;
  const worldStyle = (style || "continents") as WorldStyle;
  const worldTheme = theme as WorldTheme;
  const worldClimate = climate as WorldClimate;
  const worldSeaLevel = seaLevel as WorldSeaLevel;
  const parchment = worldTheme === "parchment";
  const isPoliticalTheme = worldTheme === "political";
  const isNight = worldTheme === "night";

  // When hi-res worker simulation is not yet ready, run a fast low-res preview (240x150, 0 droplets)
  // instead of blocking the main thread with a synchronous 960x600 hydraulic erosion pass.
  const baseSim =
    simOverride ??
    simulateWorld(
      seed,
      worldStyle,
      240,
      150,
      W,
      H,
      worldClimate,
      worldSeaLevel,
      0,
    );
  const cols = baseSim.cols;
  const rows = baseSim.rows;
  const hasOps = Boolean(sculptOps && sculptOps.length);
  let sim: WorldSimulation = baseSim;
  let sculptDirty: SculptDirtyRect | null = null;
  if (hasOps && sculptOps) {
    const res = applySculptOpsPooled(baseSim, sculptOps, pooledSculpt);
    sim = res.sim;
    sculptDirty = res.dirty;
  } else {
    pooledSculpt.appliedBase = null;
    pooledSculpt.appliedOps = [];
    pooledSculpt.sim = null;
  }
  const { heights, biome, temp, moisture, realms, seaDist, riverMask, lakeMask, riparian } = sim;
  const count = cols * rows;

  const { canvas: raster, ctx: rc, img } = getPooledWorldRaster(cols, rows);
  const data = img.data;

  const opacity = (id: "terrain" | "water" | "grid" | "realms") =>
    layers[id].visible ? layers[id].opacity : 0;
  const base = opacity("terrain");
  const water = opacity("water");
  const contours = features.contours ? (layers.grid.visible ? layers.grid.opacity : 1) : 0;
  const political = isPoliticalTheme ? Math.max(0.85, opacity("realms")) : features.borders ? opacity("realms") : 0;
  const showRivers = features.rivers && water > 0;
  const showRelief = features.relief && base > 0;
  const realmTints: RGB[] = isPoliticalTheme
    ? POLITICAL_REALM_FILLS
    : [p.green, p.ember, p.water, p.rose, p.gold, p.muted, p.ember, p.water];

  const abyssSea: RGB = isNight ? [16, 20, 32] : parchment ? [178, 166, 144] : isPoliticalTheme ? [166, 184, 194] : [24, 38, 50];
  const deepSea: RGB = isNight ? [22, 28, 44] : parchment ? [192, 180, 156] : isPoliticalTheme ? [182, 198, 208] : [34, 54, 70];
  const shelfSea: RGB = isNight ? [34, 42, 60] : parchment ? [206, 194, 170] : isPoliticalTheme ? [198, 212, 220] : [54, 86, 102];
  const shallowGlow: RGB = isNight ? [52, 60, 78] : parchment ? [218, 206, 182] : isPoliticalTheme ? [216, 226, 232] : [78, 118, 128];
  const riverWater: RGB = isNight ? [68, 92, 116] : parchment ? [108, 118, 116] : isPoliticalTheme ? [126, 156, 174] : [58, 98, 114];
  const riverBank: RGB = isNight ? [42, 34, 30] : parchment ? [116, 98, 76] : [42, 58, 44];
  const riparianGreen: RGB = isNight ? [56, 68, 54] : parchment ? [192, 188, 152] : [86, 124, 74];
  const coastInk: RGB = isNight ? [205, 138, 110] : parchment ? [48, 34, 22] : isPoliticalTheme ? [62, 52, 44] : [26, 20, 16];
  const shadowInk: RGB = isNight ? [12, 9, 8] : parchment ? [66, 48, 32] : [22, 18, 15];
  const sunTint: RGB = isNight ? [222, 178, 138] : parchment ? [246, 238, 218] : [248, 240, 224];
  const ringInk: RGB = isNight ? [205, 138, 110] : parchment ? [96, 76, 52] : sunTint;
  const biomePalette = isNight ? NIGHT_BIOME_WASH : parchment || isPoliticalTheme ? PARCHMENT_BIOME_WASH : BIOME_COLORS;

  const [groundR, groundG, groundB] = p.ground;
  const [abyssR, abyssG, abyssB] = abyssSea;
  const [deepR, deepG, deepB] = deepSea;
  const [shelfR, shelfG, shelfB] = shelfSea;
  const [shallowR, shallowG, shallowB] = shallowGlow;
  const [riverWaterR, riverWaterG, riverWaterB] = riverWater;
  const [riverBankR, riverBankG, riverBankB] = riverBank;
  const [ripR, ripG, ripB] = riparianGreen;
  const [coastR, coastG, coastB] = coastInk;
  const [shadowR, shadowG, shadowB] = shadowInk;
  const [sunR, sunG, sunB] = sunTint;
  const [ringR, ringG, ringB] = ringInk;

  const ringScale = cols / 960;

  // Precompute continuous Whittaker land albedo + pooled land-masked spatial ecotone feathering
  // localized strictly to the dirty brush bounding box when sculpting (0 MB/frame GC!).
  const { localR, localG, localB, landW, blurTmp, blurR, blurG, blurB, blurW } = getPooledEcotoneBuffers(count);
  const invColsM1 = 1 / Math.max(1, cols - 1);
  const invRowsM1 = 1 / Math.max(1, rows - 1);
  const hasSculptDiff = sim !== baseSim;
  const ecotoneRad = Math.max(2, Math.round(cols / 84));

  const canReuseEcotone =
    ecotoneValid &&
    ecotoneBaseSim === baseSim &&
    ecotoneTheme === worldTheme &&
    ecotoneCols === cols &&
    ecotoneRows === rows &&
    (hasSculptDiff || !ecotoneHadSculpt);

  const needsFullEcotone = !canReuseEcotone || (sculptDirty !== null && sculptDirty.full);

  if (needsFullEcotone || sculptDirty !== null) {
    const ux0 = needsFullEcotone ? 0 : Math.max(0, sculptDirty!.minX);
    const ux1 = needsFullEcotone ? cols - 1 : Math.min(cols - 1, sculptDirty!.maxX);
    const uy0 = needsFullEcotone ? 0 : Math.max(0, sculptDirty!.minY);
    const uy1 = needsFullEcotone ? rows - 1 : Math.min(rows - 1, sculptDirty!.maxY);

    for (let row = uy0; row <= uy1; row++) {
      const ny = row * invRowsM1;
      const rowOff = row * cols;
      for (let col = ux0; col <= ux1; col++) {
        const k = rowOff + col;
        const h = heights[k];
        if (h < 0) {
          localR[k] = 0;
          localG[k] = 0;
          localB[k] = 0;
          landW[k] = 0;
          continue;
        }
        const nx = col * invColsM1;
        const ecoWave =
          Math.sin(nx * 46 + ny * 31 + 1.3) * 0.020 +
          Math.cos(nx * 88 - ny * 74 + 2.9) * 0.014;

        const userOverrodeBiome = hasSculptDiff && (biome[k] !== baseSim.biome[k] || baseSim.heights[k] < 0);
        const c: RGB = userOverrodeBiome
          ? (biomePalette[biome[k]] ?? biomePalette[6])
          : sampleContinuousBiomeColor(
              h,
              Math.max(0, Math.min(1, temp[k] + ecoWave * 0.65)),
              Math.max(0, Math.min(1, moisture[k] + ecoWave)),
              biomePalette,
            );

        localR[k] = c[0];
        localG[k] = c[1];
        localB[k] = c[2];
        landW[k] = 1;
      }
    }

    const bx0 = needsFullEcotone ? 0 : Math.max(0, ux0 - ecotoneRad);
    const bx1 = needsFullEcotone ? cols - 1 : Math.min(cols - 1, ux1 + ecotoneRad);
    const by0 = needsFullEcotone ? 0 : Math.max(0, uy0 - ecotoneRad);
    const by1 = needsFullEcotone ? rows - 1 : Math.min(rows - 1, uy1 + ecotoneRad);

    blur2DInto(localR, blurR, blurTmp, cols, rows, ecotoneRad, bx0, bx1, by0, by1);
    blur2DInto(localG, blurG, blurTmp, cols, rows, ecotoneRad, bx0, bx1, by0, by1);
    blur2DInto(localB, blurB, blurTmp, cols, rows, ecotoneRad, bx0, bx1, by0, by1);
    blur2DInto(landW, blurW, blurTmp, cols, rows, ecotoneRad, bx0, bx1, by0, by1);

    ecotoneValid = true;
    ecotoneBaseSim = baseSim;
    ecotoneTheme = worldTheme;
    ecotoneCols = cols;
    ecotoneRows = rows;
    ecotoneHadSculpt = hasSculptDiff;
  }

  const elevAt = (k: number) =>
    showRivers ? heights[k] - riparian[k] * 0.048 - riverMask[k] * 0.075 : heights[k];

  const isLowRes = preview || cols <= 300;
  const hillGain = (isLowRes ? 8 : 21) * (parchment ? 0.72 : 1.06);
  const grainScale = parchment ? 0.046 : 0.022;
  const seaGrainMult = parchment ? 1.1 : 0.6;
  const seaContourAlpha = (parchment ? 0.14 : 0.09) * contours;
  const riparianBlendMult = parchment ? 0.26 : 0.44;
  const coastAlphaMult = parchment ? 0.80 : 0.68;
  const politicalFillStrength = isPoliticalTheme ? 0.44 : 0.18;
  const realmTintLen = realmTints.length;

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;

    const hash = (((col * 73856093) ^ (row * 19349663)) & 255) / 255;
    const grain = (hash - 0.5) * grainScale;

    let outR: number;
    let outG: number;
    let outB: number;

    if (h < 0) {
      const d = seaDist[k] / ringScale;
      const depth = -h < 1 ? -h : 1;
      let sr: number;
      let sg: number;
      let sb: number;

      if (d < 22) {
        const t = d / 22;
        sr = shallowR + (shelfR - shallowR) * t;
        sg = shallowG + (shelfG - shallowG) * t;
        sb = shallowB + (shelfB - shallowB) * t;
      } else {
        const dR = deepR + (abyssR - deepR) * depth;
        const dG = deepG + (abyssG - deepG) * depth;
        const dB = deepB + (abyssB - deepB) * depth;
        const t = (d - 22) / 96;
        const tc = t < 1 ? t : 1;
        sr = shelfR + (dR - shelfR) * tc;
        sg = shelfG + (dG - shelfG) * tc;
        sb = shelfB + (dB - shelfB) * tc;
      }

      const onRing = parchment
        ? (d >= 3.2 && d <= 3.9) || (d >= 7.8 && d <= 8.5) || (d >= 13.5 && d <= 14.1) || (d >= 20.5 && d <= 21.1)
        : (d >= 3.6 && d <= 4.5) || (d >= 10.2 && d <= 11.0) || (d >= 19.0 && d <= 19.8);
      if (onRing) {
        const ringAlpha = parchment
          ? (d < 6 ? 0.32 : d < 11 ? 0.20 : d < 16 ? 0.13 : 0.07)
          : (d < 7 ? 0.18 : d < 14 ? 0.11 : 0.05);
        sr += (ringR - sr) * ringAlpha;
        sg += (ringG - sg) * ringAlpha;
        sb += (ringB - sb) * ringAlpha;
      }

      if (contours) {
        const band = 0.22;
        const hb = Math.floor(h / band);
        if (hb !== Math.floor(heights[left] / band) || hb !== Math.floor(heights[top] / band)) {
          sr += (ringR - sr) * seaContourAlpha;
          sg += (ringG - sg) * seaContourAlpha;
          sb += (ringB - sb) * seaContourAlpha;
        }
      }

      const gAmt = (grain > 0 ? grain : -grain) * seaGrainMult;
      if (grain > 0) {
        sr += (sunR - sr) * gAmt;
        sg += (sunG - sg) * gAmt;
        sb += (sunB - sb) * gAmt;
      } else {
        sr += (shadowR - sr) * gAmt;
        sg += (shadowG - sg) * gAmt;
        sb += (shadowB - sb) * gAmt;
      }

      outR = groundR + (sr - groundR) * water;
      outG = groundG + (sg - groundG) * water;
      outB = groundB + (sb - groundB) * water;
    } else {
      const wNorm = blurW[k] > 1e-4 ? 1 / blurW[k] : 1;
      const cR = localR[k];
      const cG = localG[k];
      const cB = localB[k];
      let lr = cR + (blurR[k] * wNorm - cR) * 0.44;
      let lg = cG + (blurG[k] * wNorm - cG) * 0.44;
      let lb = cB + (blurB[k] * wNorm - cB) * 0.44;

      // Lush fertile riparian valley greening along carved watersheds
      if (showRivers && riparian[k] > 0.02) {
        const t = riparian[k] * riparianBlendMult;
        lr += (ripR - lr) * t;
        lg += (ripG - lg) * t;
        lb += (ripB - lb) * t;
      }

      // Subtle wind-blown sand erg ripples blended smoothly by aridity (never clipped to a hard polygon)
      const aridM = (0.20 - moisture[k]) * 7.5;
      const aridT = (temp[k] - 0.58) * 5;
      if (aridM > 0 && aridT > 0) {
        const desertFactor = (aridM < 1 ? aridM : 1) * (aridT < 1 ? aridT : 1);
        if (desertFactor > 0.02) {
          const dune = Math.sin(col * 0.46 + Math.sin(row * 0.15) * 3.0) * 0.036 * desertFactor;
          const dAbs = dune > 0 ? dune : -dune;
          if (dune > 0) {
            lr += (sunR - lr) * dAbs;
            lg += (sunG - lg) * dAbs;
            lb += (sunB - lb) * dAbs;
          } else {
            lr += (shadowR - lr) * dAbs;
            lg += (shadowG - lg) * dAbs;
            lb += (shadowB - lb) * dAbs;
          }
        }
      }

      // Snow caps on the highest alpine peaks (> 0.78)
      if (h > 0.78 && !parchment) {
        const snowT = (h - 0.78) * 3.8;
        const st = snowT < 0.68 ? snowT : 0.68;
        lr += (sunR - lr) * st;
        lg += (sunG - lg) * st;
        lb += (sunB - lb) * st;
      }

      // Crisp directional NW topographic hillshading
      const dx = elevAt(right) - elevAt(left);
      const dy = elevAt(bottom) - elevAt(top);
      let shade = (-dx * 0.72 - dy * 0.72) * hillGain;
      if (shade < -0.38) shade = -0.38;
      else if (shade > 0.28) shade = 0.28;
      if (shade < 0) {
        const sAbs = -shade;
        lr += (shadowR - lr) * sAbs;
        lg += (shadowG - lg) * sAbs;
        lb += (shadowB - lb) * sAbs;
      } else {
        lr += (sunR - lr) * shade;
        lg += (sunG - lg) * shade;
        lb += (sunB - lb) * shade;
      }

      const gAbs = grain > 0 ? grain : -grain;
      if (grain > 0) {
        lr += (sunR - lr) * gAbs;
        lg += (sunG - lg) * gAbs;
        lb += (sunB - lb) * gAbs;
      } else {
        lr += (shadowR - lr) * gAbs;
        lg += (shadowG - lg) * gAbs;
        lb += (shadowB - lb) * gAbs;
      }

      // Priority-flood inland lakes blended cleanly into highland basins
      if (water > 0 && lakeMask[k] > 0.08) {
        const lDepth = lakeMask[k];
        const lakeEdge =
          lakeMask[left] <= 0.08 || lakeMask[right] <= 0.08 || lakeMask[top] <= 0.08 || lakeMask[bottom] <= 0.08;
        const riverBreach = showRivers && riverMask[k] >= 0.42;
        if (lakeEdge && !riverBreach) {
          const lt = 0.52 * water;
          lr += (coastR - lr) * lt;
          lg += (coastG - lg) * lt;
          lb += (coastB - lb) * lt;
        } else {
          const dMix = 0.35 + lDepth * 0.65;
          const dm = dMix < 1 ? dMix : 1;
          const lkR = shallowR + (riverWaterR - shallowR) * dm;
          const lkG = shallowG + (riverWaterG - shallowG) * dm;
          const lkB = shallowB + (riverWaterB - shallowB) * dm;
          const lt = 0.88 * water;
          lr += (lkR - lr) * lt;
          lg += (lkG - lg) * lt;
          lb += (lkB - lb) * lt;
        }
      }

      // Carved river water blended directly into shaded riverbanks (skip drawing dark bank inside open lakes)
      if (showRivers && riverMask[k] > 0.01 && lakeMask[k] <= 0.08) {
        const w = riverMask[k];
        if (w < 0.42) {
          const rt = w * 0.62;
          lr += (riverBankR - lr) * rt;
          lg += (riverBankG - lg) * rt;
          lb += (riverBankB - lb) * rt;
        } else {
          const wb = (w - 0.20) / 0.68;
          const rt = (wb < 1 ? wb : 1) * water;
          lr += (riverWaterR - lr) * rt;
          lg += (riverWaterG - lg) * rt;
          lb += (riverWaterB - lb) * rt;
        }
      }

      if (contours) {
        const band = 0.2;
        const hb = Math.floor(h / band);
        if (hb !== Math.floor(heights[left] / band) || hb !== Math.floor(heights[top] / band)) {
          const ct = 0.22 * contours;
          lr += (shadowR - lr) * ct;
          lg += (shadowG - lg) * ct;
          lb += (shadowB - lb) * ct;
        }
      }

      // Smooth subpixel anti-aliased coastline stroke (eliminates stair-step pixel jaggies)
      let minNeighborH = heights[left];
      if (heights[right] < minNeighborH) minNeighborH = heights[right];
      if (heights[top] < minNeighborH) minNeighborH = heights[top];
      if (heights[bottom] < minNeighborH) minNeighborH = heights[bottom];
      if (minNeighborH < 0) {
        const edgeSpan = h - minNeighborH > 0.008 ? h - minNeighborH : 0.008;
        let subpixelEdge = 1.15 - h / edgeSpan;
        if (subpixelEdge < 0) subpixelEdge = 0;
        else if (subpixelEdge > 1) subpixelEdge = 1;
        const ct = subpixelEdge * coastAlphaMult;
        lr += (coastR - lr) * ct;
        lg += (coastG - lg) * ct;
        lb += (coastB - lb) * ct;
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        const tint = realmTints[r % realmTintLen];
        const pt = (border ? 0.88 : politicalFillStrength) * political;
        lr += (tint[0] - lr) * pt;
        lg += (tint[1] - lg) * pt;
        lb += (tint[2] - lb) * pt;
      }

      if (parchment && h < 0.042) {
        const pt = (0.042 - h) * 2.0;
        lr += (shadowR - lr) * pt;
        lg += (shadowG - lg) * pt;
        lb += (shadowB - lb) * pt;
      }

      outR = groundR + (lr - groundR) * base;
      outG = groundG + (lg - groundG) * base;
      outB = groundB + (lb - groundB) * base;
    }

    const idx = k * 4;
    data[idx] = outR;
    data[idx + 1] = outG;
    data[idx + 2] = outB;
    data[idx + 3] = 255;
  }

  rc.putImageData(img, 0, 0);
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = "high";
  ctx.drawImage(raster, 0, 0, W, H);

  // Cached lightweight relief & political feature overlay: rebuilt when idle and blitted during
  // interactive drags/sculpting so mountains, forests, and capitals never pop off on drag start.
  if (!preview && !scene.albedo3D) {
    const reliefBaseKey = `${seed}|${worldStyle}|${worldTheme}|${worldClimate}|${worldSeaLevel}|${showRelief ? 1 : 0}|${base.toFixed(2)}|${political.toFixed(2)}`;
    const lastOp = sculptOps?.length ? sculptOps[sculptOps.length - 1] : null;
    const sculptSig = lastOp ? `${sculptOps!.length}:${lastOp.id ?? ""}:${lastOp.x}:${lastOp.y}` : "0";
    const reliefFullKey = `${reliefBaseKey}|${cols}x${rows}|${sculptSig}`;
    const reliefLayer = getOverlayCanvas("relief");

    if (reliefLayer && !scene.interactive && cachedReliefFullKey !== reliefFullKey) {
      const rCtx = reliefLayer.ctx;
      rCtx.clearRect(0, 0, W, H);
      if (showRelief) {
        drawWoodlandCanopies(rCtx, sim, seed, parchment || isPoliticalTheme, base);
        drawBiomeDetailStamps(rCtx, sim, seed, worldTheme, base);
        drawMountainRange(rCtx, sim, seed, parchment || isPoliticalTheme, base);
      }
      if (political > 0) {
        rCtx.save();
        rCtx.globalAlpha *= political;
        if (sim.tradeRoutes?.length) {
          rCtx.strokeStyle = isNight ? "rgba(214, 178, 132, 0.42)" : "rgba(68, 44, 28, 0.42)";
          rCtx.lineWidth = 1.05;
          rCtx.setLineDash([3.5, 3.5]);
          rCtx.lineCap = "round";
          rCtx.lineJoin = "round";
          for (const route of sim.tradeRoutes) {
            if (route.length < 2) continue;
            rCtx.beginPath();
            rCtx.moveTo(route[0][0], route[0][1]);
            for (let r = 1; r < route.length; r++) {
              rCtx.lineTo(route[r][0], route[r][1]);
            }
            rCtx.stroke();
          }
          rCtx.setLineDash([]);
        }
        if (sim.capitals?.length) {
          const capFill = isNight ? AP.c464 : AP.c465;
          const capStroke = isNight ? AP.c466 : AP.c467;
          const capRing = isNight ? "rgba(205, 138, 110, 0.72)" : "rgba(184, 92, 58, 0.65)";
          for (const cap of sim.capitals) {
            const cx = cap.x * W;
            const cy = cap.y * H;
            rCtx.fillStyle = capRing;
            rCtx.beginPath();
            rCtx.arc(cx, cy, 5.2, 0, Math.PI * 2);
            rCtx.fill();
            rCtx.fillStyle = capFill;
            rCtx.strokeStyle = capStroke;
            rCtx.lineWidth = 1.1;
            rCtx.beginPath();
            rCtx.arc(cx, cy, 3.0, 0, Math.PI * 2);
            rCtx.fill();
            rCtx.stroke();
          }
        }
        rCtx.restore();
      }
      cachedReliefFullKey = reliefFullKey;
      cachedReliefBaseKey = reliefBaseKey;
    }

    if (reliefLayer && cachedReliefBaseKey === reliefBaseKey) {
      ctx.drawImage(reliefLayer.canvas, 0, 0, W, H);
    }

    // Author-placed vector stamps (from Stamp Brush — 2D only; 3D renders real Three.js meshes!)
    if (sculptOps && sculptOps.length) {
      const stampOps = sculptOps
        .filter((op) => op.k === "stamp" && op.st)
        .sort((a, b) => a.y - b.y);
      if (stampOps.length) {
        const stampPal = stampPaletteForTheme(worldTheme);
        for (const op of stampOps) {
          if (!op.st) continue;
          drawCartoStamp(ctx, op.st, op.x * W, op.y * H, Math.max(0.55, op.r * 22), stampPal);
        }
      }
    }

    // Single unified cartographic compass + rhumb network + degree frame + vignette
    // (eliminates duplicate overlapping rhumb starbursts in parchment/night modes)
    const chromeKey = `${parchment ? 1 : 0}|${isNight ? 1 : 0}|${water > 0 ? 1 : 0}`;
    const chromeLayer = getOverlayCanvas("chrome");
    if (chromeLayer && !scene.interactive && cachedChromeKey !== chromeKey) {
      const cCtx = chromeLayer.ctx;
      cCtx.clearRect(0, 0, W, H);
      if (water > 0) {
        drawRhumbLines(
          cCtx,
          88,
          H - 82,
          W * 1.15,
          parchment ? 0.10 : isNight ? 0.08 : 0.06,
          parchment ? "92, 68, 42" : isNight ? "205, 138, 110" : "218, 178, 126",
        );
      }
      drawOrnateCompassRose(
        cCtx,
        88,
        H - 82,
        30,
        parchment ? "rgba(74, 52, 32, 0.82)" : "rgba(218, 178, 126, 0.78)",
        "rgba(184, 92, 58, 0.92)",
      );
      drawAtlasDegreeFrame(cCtx, W, H);
      drawMapVignette(cCtx, W, H, parchment ? 0.24 : 0.22);
      cachedChromeKey = chromeKey;
    }
    if (chromeLayer && cachedChromeKey === chromeKey) {
      ctx.drawImage(chromeLayer.canvas, 0, 0, W, H);
    }
  }
}
