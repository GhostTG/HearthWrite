import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W, type RGB, type Scene } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle, WorldTheme } from "./presets";
import { blur2D, sampleContinuousBiomeColor } from "./worldClimate";
import { BIOME_COLORS, simulateWorld, type WorldSimulation } from "./worldSim";
import { applySculptOps } from "./worldSculpt";
import { drawBiomeDetailStamps, drawCartoStamp, stampPaletteForTheme } from "./worldStamps";
import { drawMapVignette, drawOrnateCompassRose, drawRhumbLines } from "./atlas2dCraft";
import { drawAtlasDegreeFrame } from "./tier3Cartography";
import { NIGHT_BIOME_WASH, PARCHMENT_BIOME_WASH, POLITICAL_REALM_FILLS, drawMountainRange, drawParchmentRhumbLines, drawWoodlandCanopies } from "./renderWorld";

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
  if (pooledBufCount !== count || !pooledLocalR || !pooledLocalG || !pooledLocalB || !pooledLandW) {
    pooledLocalR = new Float32Array(count);
    pooledLocalG = new Float32Array(count);
    pooledLocalB = new Float32Array(count);
    pooledLandW = new Float32Array(count);
    pooledBufCount = count;
  }
  return {
    localR: pooledLocalR,
    localG: pooledLocalG,
    localB: pooledLocalB,
    landW: pooledLandW,
  };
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
  const sim = sculptOps && sculptOps.length ? applySculptOps(baseSim, sculptOps) : baseSim;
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

  // Precompute continuous Whittaker land albedo + land-masked spatial ecotone feathering
  // so biome transitions look painterly, geographic, and seamless (never discrete polygon steps,
  // while still honoring manual Biome Brush / Raise Land edits cleanly without ocean bleed!).
  const { localR, localG, localB, landW } = getPooledEcotoneBuffers(count);
  const invColsM1 = 1 / Math.max(1, cols - 1);
  const invRowsM1 = 1 / Math.max(1, rows - 1);
  const hasSculptDiff = sim !== baseSim;

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    if (h < 0) {
      localR[k] = 0;
      localG[k] = 0;
      localB[k] = 0;
      landW[k] = 0;
      continue;
    }
    const col = k % cols;
    const row = (k / cols) | 0;
    const nx = col * invColsM1;
    const ny = row * invRowsM1;

    // Subtle multi-frequency ecotone dither so vegetation boundaries feather organically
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

  const ecotoneRad = Math.max(2, Math.round(cols / 84));
  const blurR = blur2D(localR, cols, rows, ecotoneRad);
  const blurG = blur2D(localG, cols, rows, ecotoneRad);
  const blurB = blur2D(localB, cols, rows, ecotoneRad);
  const blurW = blur2D(landW, cols, rows, ecotoneRad);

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
        if (lakeEdge) {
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

      // Carved river water blended directly into the shaded riverbank
      if (showRivers && riverMask[k] > 0.01) {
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

  if ((parchment || isNight) && !preview && water > 0) {
    drawParchmentRhumbLines(ctx, sim, seed, water);
  }

  // Continental-scale hand-inked woodland canopies, biome detail stamps & 3-tier cordillera ranges
  if (showRelief && !preview && !scene.interactive) {
    drawWoodlandCanopies(ctx, sim, seed, parchment || isPoliticalTheme, base);
    drawBiomeDetailStamps(ctx, sim, seed, worldTheme, base);
    drawMountainRange(ctx, sim, seed, parchment || isPoliticalTheme, base);
  }

  // Natural overland trade corridors & unlabeled capital emblems in Political Atlas / Borders mode
  if (political > 0 && !preview && !scene.interactive) {
    ctx.save();
    ctx.globalAlpha *= political;
    if (sim.tradeRoutes?.length) {
      ctx.strokeStyle = isNight ? "rgba(214, 178, 132, 0.42)" : "rgba(68, 44, 28, 0.42)";
      ctx.lineWidth = 1.05;
      ctx.setLineDash([3.5, 3.5]);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      for (const route of sim.tradeRoutes) {
        if (route.length < 2) continue;
        ctx.beginPath();
        ctx.moveTo(route[0][0], route[0][1]);
        for (let r = 1; r < route.length; r++) {
          ctx.lineTo(route[r][0], route[r][1]);
        }
        ctx.stroke();
      }
      ctx.setLineDash([]);
    }
    if (sim.capitals?.length) {
      const capFill = isNight ? AP.c464 : AP.c465;
      const capStroke = isNight ? AP.c466 : AP.c467;
      const capRing = isNight ? "rgba(205, 138, 110, 0.72)" : "rgba(184, 92, 58, 0.65)";
      for (const cap of sim.capitals) {
        const cx = cap.x * W;
        const cy = cap.y * H;
        ctx.fillStyle = capRing;
        ctx.beginPath();
        ctx.arc(cx, cy, 5.2, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = capFill;
        ctx.strokeStyle = capStroke;
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        ctx.arc(cx, cy, 3.0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    }
    ctx.restore();
  }

  // Author-placed vector stamps (from Stamp Brush — 2D only; 3D renders real Three.js meshes!)
  if (sculptOps && sculptOps.length && !preview && !scene.albedo3D) {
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

  if (!preview && !scene.interactive) {
    drawRhumbLines(ctx, 88, H - 82, W * 1.15, parchment ? 0.08 : 0.06, parchment ? "92, 68, 42" : "218, 178, 126");
    drawOrnateCompassRose(
      ctx,
      88,
      H - 82,
      30,
      parchment ? "rgba(74, 52, 32, 0.82)" : "rgba(218, 178, 126, 0.78)",
      "rgba(184, 92, 58, 0.92)",
    );
    drawAtlasDegreeFrame(ctx, W, H);
    drawMapVignette(ctx, W, H, parchment ? 0.24 : 0.22);
  }
}
