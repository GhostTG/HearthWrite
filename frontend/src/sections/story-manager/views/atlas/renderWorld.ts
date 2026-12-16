import { H, mix, random, W, type RGB, type Scene } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle, WorldTheme } from "./presets";
import { BIOME_COLORS, simulateWorld, type WorldSimulation } from "./worldSim";
import { applySculptOps } from "./worldSculpt";
import { drawBiomeDetailStamps, drawCartoStamp, stampPaletteForTheme } from "./worldStamps";
import { drawMapVignette, drawOrnateCompassRose, drawRhumbLines } from "./atlas2dCraft";

const NIGHT_BIOME_WASH: Record<number, RGB> = {
  0: [122, 134, 150],
  1: [96, 86, 80],
  2: [72, 68, 62],
  3: [46, 56, 48],
  4: [54, 64, 50],
  5: [42, 60, 52],
  6: [66, 56, 44],
  7: [78, 64, 46],
  8: [84, 58, 42],
  9: [94, 76, 54],
  10: [48, 64, 60],
};

const POLITICAL_REALM_FILLS: RGB[] = [
  [184, 118, 92],
  [114, 152, 126],
  [124, 146, 174],
  [186, 158, 96],
  [158, 118, 144],
  [140, 158, 108],
  [174, 136, 104],
  [118, 156, 158],
];

const PARCHMENT_BIOME_WASH: Record<number, RGB> = {
  0: [224, 222, 212], // Polar Glacier
  1: [198, 186, 162], // Alpine Ridge
  2: [208, 198, 174], // Tundra
  3: [188, 184, 154], // Boreal Taiga (olive-vellum wash)
  4: [196, 192, 156], // Temperate Forest
  5: [182, 184, 148], // Rainforest
  6: [220, 208, 176], // Plains / Vellum
  7: [222, 204, 164], // Steppe
  8: [212, 188, 150], // Badlands
  9: [228, 212, 172], // Sand Desert
  10: [194, 194, 168], // Coastal Marsh
};

type ReliefPeak = {
  x: number;
  y: number;
  w: number;
  h: number;
  elev: number;
  lean: number;
};

type ForestClump = {
  x: number;
  y: number;
  r: number;
  biome: number;
  seed: number;
};

function drawParchmentRhumbLines(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, waterAlpha: number) {
  const { cols, rows, heights } = sim;
  const rand = random(`${seed}:rhumb`);
  // Pick a calm open-ocean focal point for antique cartographer rhumb lines
  let rx = W * 0.16;
  let ry = H * 0.78;
  for (let tries = 0; tries < 40; tries++) {
    const cx = W * (0.12 + rand() * 0.76);
    const cy = H * (0.14 + rand() * 0.72);
    const k = Math.floor((cy / H) * rows) * cols + Math.floor((cx / W) * cols);
    if (heights[k] < -0.25) {
      rx = cx;
      ry = cy;
      break;
    }
  }
  ctx.save();
  ctx.strokeStyle = `rgba(92, 72, 48, ${0.13 * waterAlpha})`;
  ctx.lineWidth = 0.7;
  for (let i = 0; i < 16; i++) {
    const a = (i / 16) * Math.PI * 2;
    ctx.beginPath();
    ctx.moveTo(rx + Math.cos(a) * 14, ry + Math.sin(a) * 14);
    ctx.lineTo(rx + Math.cos(a) * 1100, ry + Math.sin(a) * 1100);
    ctx.stroke();
  }
  // Delicate double ring around the rhumb hub
  ctx.beginPath();
  ctx.arc(rx, ry, 14, 0, Math.PI * 2);
  ctx.stroke();
  ctx.beginPath();
  ctx.arc(rx, ry, 10, 0, Math.PI * 2);
  ctx.stroke();
  ctx.restore();
}

function drawMountainRange(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, parchment: boolean, alpha: number) {
  const { cols, rows, heights, ridges, riverMask } = sim;
  const rand = random(`${seed}:mtn-chains-v2`);
  const peaks: ReliefPeak[] = [];

  // Sample strictly along narrow tectonic ridges & true alpine spines (~8-12% of land, NEVER a pyramid carpet!)
  const stepX = 9;
  const stepY = 8;
  for (let py = 22; py < H - 22; py += stepY) {
    for (let px = 22; px < W - 22; px += stepX) {
      const jx = px + (rand() - 0.5) * 7;
      const jy = py + (rand() - 0.5) * 6;
      const col = Math.max(0, Math.min(cols - 1, Math.floor((jx / W) * cols)));
      const row = Math.max(0, Math.min(rows - 1, Math.floor((jy / H) * rows)));
      const k = row * cols + col;
      const h = heights[k];
      const r = ridges[k];
      if (h < 0.54 || riverMask[k] > 0.08) continue;
      // Strict spine filter: only true alpine summits (h > 0.72) or sharp convergent ridge lines (r > 0.54 && h > 0.58)
      const isMainPeak = h > 0.72 || (r > 0.54 && h > 0.58);
      const isFoothill = !isMainPeak && r > 0.44 && h > 0.54 && rand() < 0.28;
      if (!isMainPeak && !isFoothill) continue;

      const minGap = isMainPeak ? 10.5 : 14.0;
      if (peaks.some((p) => Math.hypot(p.x - jx, p.y - jy) < minGap)) continue;

      const baseScale = isMainPeak
        ? 0.58 + Math.min(1, (h - 0.56) / 0.34) * 0.52 + (rand() - 0.5) * 0.14
        : 0.42 + rand() * 0.18;
      peaks.push({
        x: jx,
        y: jy,
        w: (11 + rand() * 4) * baseScale,
        h: (8.5 + rand() * 3.8) * baseScale,
        elev: h,
        lean: (rand() - 0.5) * 0.36,
      });
    }
  }

  // Y-sort back-to-front so foreground peaks naturally overlap background ridges
  peaks.sort((a, b) => a.y - b.y);

  const litFill = parchment ? "rgba(222, 208, 182, 0.92)" : "rgba(182, 172, 158, 0.88)";
  const snowFill = parchment ? "rgba(244, 236, 220, 0.94)" : "rgba(240, 240, 236, 0.92)";
  const shadowFill = parchment ? "rgba(132, 110, 82, 0.88)" : "rgba(86, 78, 70, 0.86)";
  const inkStroke = parchment ? "rgba(56, 40, 26, 0.56)" : "rgba(32, 26, 22, 0.54)";
  const hachureStroke = parchment ? "rgba(62, 44, 28, 0.34)" : "rgba(28, 22, 18, 0.32)";
  const baseShadow = parchment ? "rgba(74, 56, 36, 0.14)" : "rgba(20, 16, 14, 0.16)";

  ctx.save();
  ctx.globalAlpha *= alpha;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  for (const pk of peaks) {
    const { x, y, w, h, elev, lean } = pk;
    const tipX = x + w * lean;
    const tipY = y - h;
    const leftX = x - w * 1.08;
    const rightX = x + w * 1.12;
    const baseY = y + h * 0.2;
    const ridgeMidX = tipX + (x - tipX) * 0.45 + w * 0.08;
    const ridgeMidY = tipY + h * 0.56;

    // Soft grounded valley shadow so ridge sits inside the terrain
    ctx.fillStyle = baseShadow;
    ctx.beginPath();
    ctx.ellipse(x + w * 0.12, baseY + 1.0, w * 1.05, h * 0.24, 0, 0, Math.PI * 2);
    ctx.fill();

    // Sunlit NW slope (gentle concave mountain shoulder)
    ctx.fillStyle = litFill;
    ctx.beginPath();
    ctx.moveTo(leftX, baseY);
    ctx.quadraticCurveTo(x - w * 0.46, tipY + h * 0.58, tipX, tipY);
    ctx.quadraticCurveTo(ridgeMidX, ridgeMidY, x + w * 0.05, baseY + 0.8);
    ctx.closePath();
    ctx.fill();

    // Shaded SE slope
    ctx.fillStyle = shadowFill;
    ctx.beginPath();
    ctx.moveTo(tipX, tipY);
    ctx.quadraticCurveTo(x + w * 0.48, tipY + h * 0.56, rightX, baseY);
    ctx.quadraticCurveTo(x + w * 0.5, baseY + 1.2, x + w * 0.05, baseY + 0.8);
    ctx.quadraticCurveTo(ridgeMidX, ridgeMidY, tipX, tipY);
    ctx.closePath();
    ctx.fill();

    // Crisp alpine snow crown strictly on highest summits
    if (elev > 0.77) {
      const snowRatio = Math.min(0.42, (elev - 0.73) * 1.35);
      const sy = tipY + h * snowRatio;
      const sxL = tipX - w * snowRatio * 0.48;
      const sxR = tipX + w * snowRatio * 0.44;
      ctx.fillStyle = snowFill;
      ctx.beginPath();
      ctx.moveTo(tipX, tipY);
      ctx.lineTo(sxL, sy + 0.8);
      ctx.lineTo(tipX - w * 0.06, sy - 0.6);
      ctx.lineTo(tipX + w * 0.05, sy + 1.1);
      ctx.lineTo(sxR, sy);
      ctx.closePath();
      ctx.fill();
    }

    // Delicate hand-inked diagonal hachure shading strokes on the SE slope
    ctx.strokeStyle = hachureStroke;
    ctx.lineWidth = 0.65;
    for (let s = 1; s <= 3; s++) {
      const t = s / 4;
      const hx = tipX + (x + w * 0.05 - tipX) * t;
      const hy = tipY + (baseY - tipY) * t;
      ctx.beginPath();
      ctx.moveTo(hx + 0.5, hy);
      ctx.lineTo(hx + w * (0.26 + t * 0.24), hy + h * 0.14);
      ctx.stroke();
    }

    // Delicate hand-inked outer ridge silhouette & crest spine
    ctx.strokeStyle = inkStroke;
    ctx.lineWidth = 0.85;
    ctx.beginPath();
    ctx.moveTo(leftX, baseY);
    ctx.quadraticCurveTo(x - w * 0.46, tipY + h * 0.58, tipX, tipY);
    ctx.quadraticCurveTo(x + w * 0.48, tipY + h * 0.56, rightX, baseY);
    ctx.stroke();

    ctx.lineWidth = 0.65;
    ctx.beginPath();
    ctx.moveTo(tipX, tipY);
    ctx.quadraticCurveTo(ridgeMidX, ridgeMidY, x + w * 0.05, baseY + 0.5);
    ctx.stroke();
  }
  ctx.restore();
}

function drawWoodlandCanopies(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, parchment: boolean, alpha: number) {
  const { cols, rows, heights, biome, riverMask } = sim;
  const rand = random(`${seed}:woodlands-v2`);
  const clumps: ForestClump[] = [];

  // Tight organic woodland clustering so forests read as continuous groves, not spaced-out dots!
  const stepX = 8;
  const stepY = 7;
  for (let py = 16; py < H - 16; py += stepY) {
    for (let px = 16; px < W - 16; px += stepX) {
      const jx = px + (rand() - 0.5) * 6.5;
      const jy = py + (rand() - 0.5) * 5.5;
      const col = Math.max(0, Math.min(cols - 1, Math.floor((jx / W) * cols)));
      const row = Math.max(0, Math.min(rows - 1, Math.floor((jy / H) * rows)));
      const k = row * cols + col;
      const h = heights[k];
      const b = biome[k];
      if (h < 0.04 || h > 0.52 || riverMask[k] > 0.1) continue;
      if (b !== 3 && b !== 4 && b !== 5) continue;

      const minGap = b === 3 ? 7.5 : 8.5;
      if (clumps.some((c) => Math.hypot(c.x - jx, c.y - jy) < minGap)) continue;

      clumps.push({
        x: jx,
        y: jy,
        r: (b === 5 ? 6.2 : b === 4 ? 5.6 : 4.8) * (0.82 + rand() * 0.34),
        biome: b,
        seed: rand(),
      });
    }
  }

  clumps.sort((a, b) => a.y - b.y);

  ctx.save();
  ctx.globalAlpha *= alpha;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  // Pass 1: Soft continuous forest under-shadow footprint so neighboring canopies fuse into lush woodland groves
  for (const c of clumps) {
    ctx.fillStyle = parchment ? "rgba(86, 72, 46, 0.14)" : "rgba(18, 30, 18, 0.2)";
    ctx.beginPath();
    ctx.ellipse(c.x + 1.2, c.y + 1.8, c.r * 1.25, c.r * 0.72, 0, 0, Math.PI * 2);
    ctx.fill();
  }

  // Pass 2: Overlapping Y-sorted canopy crowns & conifer spires
  for (const c of clumps) {
    if (c.biome === 3) {
      const lit = parchment ? "#9e9878" : "#4b7252";
      const dark = parchment ? "#726c52" : "#2f4e37";
      const ink = parchment ? "rgba(54, 42, 28, 0.48)" : "rgba(20, 32, 22, 0.46)";
      const offsets: [number, number, number][] = [
        [-c.r * 0.54, 0.9, 0.82],
        [c.r * 0.52, 1.2, 0.78],
        [0, 0, 1.05],
      ];
      for (const [ox, oy, sc] of offsets) {
        const tx = c.x + ox;
        const ty = c.y + oy;
        const th = c.r * 1.55 * sc;
        const tw = c.r * 0.48 * sc;
        ctx.fillStyle = lit;
        ctx.beginPath();
        ctx.moveTo(tx, ty - th);
        ctx.lineTo(tx - tw, ty + 0.5);
        ctx.lineTo(tx, ty + 0.9);
        ctx.closePath();
        ctx.fill();
        ctx.fillStyle = dark;
        ctx.beginPath();
        ctx.moveTo(tx, ty - th);
        ctx.lineTo(tx + tw, ty + 0.5);
        ctx.lineTo(tx, ty + 0.9);
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = ink;
        ctx.lineWidth = 0.62;
        ctx.beginPath();
        ctx.moveTo(tx - tw, ty + 0.5);
        ctx.lineTo(tx, ty - th);
        ctx.lineTo(tx + tw, ty + 0.5);
        ctx.stroke();
      }
    } else {
      const isRain = c.biome === 5;
      const baseFill = parchment
        ? (isRain ? "#94906c" : "#a8a07a")
        : (isRain ? "#2f6244" : "#4c7844");
      const litFill = parchment
        ? (isRain ? "#b2ad88" : "#c2ba94")
        : (isRain ? "#48845c" : "#6b9658");
      const ink = parchment ? "rgba(56, 44, 28, 0.44)" : "rgba(20, 34, 20, 0.42)";

      const lobes: [number, number, number][] = [
        [-c.r * 0.52, 0.35, c.r * 0.62],
        [c.r * 0.52, 0.45, c.r * 0.58],
        [-c.r * 0.16, -c.r * 0.3, c.r * 0.72],
        [c.r * 0.22, -c.r * 0.22, c.r * 0.64],
      ];
      ctx.fillStyle = baseFill;
      ctx.beginPath();
      for (const [lx, ly, lr] of lobes) {
        ctx.moveTo(c.x + lx + lr, c.y + ly);
        ctx.arc(c.x + lx, c.y + ly, lr, 0, Math.PI * 2);
      }
      ctx.fill();

      ctx.fillStyle = litFill;
      ctx.beginPath();
      ctx.arc(c.x - c.r * 0.26, c.y - c.r * 0.34, c.r * 0.46, 0, Math.PI * 2);
      ctx.arc(c.x + c.r * 0.1, c.y - c.r * 0.26, c.r * 0.34, 0, Math.PI * 2);
      ctx.fill();

      ctx.strokeStyle = ink;
      ctx.lineWidth = 0.68;
      ctx.beginPath();
      ctx.arc(c.x - c.r * 0.52, c.y + 0.35, c.r * 0.62, Math.PI * 0.25, Math.PI * 0.9);
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(c.x + c.r * 0.52, c.y + 0.45, c.r * 0.58, Math.PI * 0.1, Math.PI * 0.76);
      ctx.stroke();
    }
  }
  ctx.restore();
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

  const baseSim =
    simOverride ??
    simulateWorld(
      seed,
      worldStyle,
      preview ? 240 : scene.interactive ? 360 : 960,
      preview ? 150 : scene.interactive ? 225 : 600,
      W,
      H,
      worldClimate,
      worldSeaLevel,
    );
  const cols = baseSim.cols;
  const rows = baseSim.rows;
  const sim = sculptOps && sculptOps.length ? applySculptOps(baseSim, sculptOps) : baseSim;
  const { heights, biome, realms, seaDist, riverMask, lakeMask, riparian } = sim;
  const count = cols * rows;

  const raster = document.createElement("canvas");
  raster.width = cols;
  raster.height = rows;
  const rc = raster.getContext("2d");
  if (!rc) throw new Error("Atlas terrain canvas unavailable");
  const img = rc.createImageData(cols, rows);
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

  const ringScale = cols / 960;

  // Helper to get effective elevation (with carved river valleys when rivers are enabled)
  const elevAt = (k: number) =>
    showRivers ? heights[k] - riparian[k] * 0.055 - riverMask[k] * 0.08 : heights[k];

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    // Fine organic hash for parchment paper tooth
    const hash = (((col * 73856093) ^ (row * 19349663)) & 255) / 255;
    const grain = (hash - 0.5) * (parchment ? 0.048 : 0.024);

    let rgb: RGB;
    if (sea) {
      const d = seaDist[k] / ringScale;
      const depth = Math.min(1, -h);
      let seaTone =
        d < 24
          ? mix(shallowGlow, shelfSea, d / 24)
          : mix(shelfSea, mix(deepSea, abyssSea, depth), Math.min(1, (d - 24) / 96));

      const onRing = parchment
        ? (d >= 3.5 && d <= 4.3) || (d >= 8.5 && d <= 9.2) || (d >= 14.5 && d <= 15.1) || (d >= 22.0 && d <= 22.6)
        : (d >= 4.0 && d <= 5.0) || (d >= 11.0 && d <= 11.9) || (d >= 20.5 && d <= 21.3);
      if (onRing) {
        const ringAlpha = parchment
          ? (d < 6 ? 0.34 : d < 12 ? 0.22 : d < 18 ? 0.14 : 0.08)
          : (d < 8 ? 0.2 : d < 16 ? 0.12 : 0.06);
        seaTone = mix(seaTone, ringInk, ringAlpha);
      }

      if (contours) {
        const band = 0.22;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) seaTone = mix(seaTone, ringInk, (parchment ? 0.14 : 0.09) * contours);
      }
      seaTone = mix(seaTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain) * (parchment ? 1.1 : 0.6));
      rgb = mix(p.ground, seaTone, water);
    } else {
      const b0 = biomePalette[biome[k]] ?? biomePalette[6];
      const bL = heights[left] >= 0 ? (biomePalette[biome[left]] ?? b0) : b0;
      const bR = heights[right] >= 0 ? (biomePalette[biome[right]] ?? b0) : b0;
      const bT = heights[top] >= 0 ? (biomePalette[biome[top]] ?? b0) : b0;
      const bB = heights[bottom] >= 0 ? (biomePalette[biome[bottom]] ?? b0) : b0;
      let landTone: RGB = [
        b0[0] * 0.52 + (bL[0] + bR[0] + bT[0] + bB[0]) * 0.12,
        b0[1] * 0.52 + (bL[1] + bR[1] + bT[1] + bB[1]) * 0.12,
        b0[2] * 0.52 + (bL[2] + bR[2] + bT[2] + bB[2]) * 0.12,
      ];

      // Lush fertile riparian valley greening along carved rivers
      if (showRivers && riparian[k] > 0.02) {
        landTone = mix(landTone, riparianGreen, riparian[k] * (parchment ? 0.3 : 0.52));
      }

      // Subtle wind-blown sand dunes in desert biome
      if (biome[k] === 9) {
        const dune = Math.sin(col * 0.34 + Math.sin(row * 0.11) * 3.2) * 0.04;
        landTone = mix(landTone, dune > 0 ? sunTint : shadowInk, Math.abs(dune));
      }

      // Snow caps on the highest alpine peaks (> 0.80)
      if (h > 0.8 && !parchment) {
        landTone = mix(landTone, sunTint, Math.min(0.68, (h - 0.8) * 4.2));
      }

      // Crisp directional NW topographic hillshading (amplified slightly with carved river valley shadows)
      const dx = elevAt(right) - elevAt(left);
      const dy = elevAt(bottom) - elevAt(top);
      const gain = (preview ? 8 : 20) * (parchment ? 0.72 : 1.05);
      const shade = Math.max(-0.38, Math.min(0.28, (-dx * 0.72 - dy * 0.72) * gain));
      landTone = mix(landTone, shade < 0 ? shadowInk : sunTint, Math.abs(shade));
      landTone = mix(landTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain));

      // Priority-flood inland lakes blended cleanly into highland basins
      if (water > 0 && lakeMask[k] > 0.08) {
        const lDepth = lakeMask[k];
        const lakeEdge =
          lakeMask[left] <= 0.08 || lakeMask[right] <= 0.08 || lakeMask[top] <= 0.08 || lakeMask[bottom] <= 0.08;
        const lakeTone = mix(shallowGlow, riverWater, Math.min(1, 0.35 + lDepth * 0.65));
        landTone = mix(landTone, lakeEdge ? coastInk : lakeTone, (lakeEdge ? 0.55 : 0.88) * water);
      }

      // Carved river water blended directly into the shaded riverbank
      if (showRivers && riverMask[k] > 0.01) {
        const w = riverMask[k];
        if (w < 0.45) {
          landTone = mix(landTone, riverBank, w * 0.68);
        } else {
          const waterBlend = Math.min(1, (w - 0.22) / 0.68);
          landTone = mix(landTone, riverWater, waterBlend * water);
        }
      }

      if (contours) {
        const band = 0.2;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, shadowInk, 0.24 * contours);
      }

      const isCoast =
        heights[left] < 0 || heights[right] < 0 || heights[top] < 0 || heights[bottom] < 0;
      if (isCoast) {
        landTone = mix(landTone, coastInk, parchment ? 0.86 : 0.8);
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        const tint = realmTints[r % realmTints.length];
        const fillStrength = isPoliticalTheme ? 0.44 : 0.18;
        landTone = mix(landTone, tint, (border ? 0.88 : fillStrength) * political);
      }

      // Subtle coastal inner glow on parchment maps
      if (parchment && h < 0.045) {
        landTone = mix(landTone, shadowInk, (0.045 - h) * 2.2);
      }

      rgb = mix(p.ground, landTone, base);
    }

    const idx = k * 4;
    data[idx] = rgb[0];
    data[idx + 1] = rgb[1];
    data[idx + 2] = rgb[2];
    data[idx + 3] = 255;
  }

  rc.putImageData(img, 0, 0);
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = "high";
  ctx.drawImage(raster, 0, 0, W, H);

  // Subtle parchment/starlit rhumb lines
  if ((parchment || isNight) && !preview && water > 0) {
    drawParchmentRhumbLines(ctx, sim, seed, water);
  }

  // Illustrated hand-inked woodland canopies, biome stamps & connected tectonic mountain ranges (when Mountains & forests is ON)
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
      ctx.lineWidth = 1.2;
      ctx.setLineDash([4, 4]);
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
      const capFill = isNight ? "#e8c89c" : "#f6eedc";
      const capStroke = isNight ? "#241914" : "#3a2618";
      const capRing = isNight ? "rgba(205, 138, 110, 0.72)" : "rgba(184, 92, 58, 0.65)";
      for (const cap of sim.capitals) {
        const cx = cap.x * W;
        const cy = cap.y * H;
        ctx.fillStyle = capRing;
        ctx.beginPath();
        ctx.arc(cx, cy, 6.2, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = capFill;
        ctx.strokeStyle = capStroke;
        ctx.lineWidth = 1.25;
        ctx.beginPath();
        ctx.arc(cx, cy, 3.6, 0, Math.PI * 2);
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

  // Tier 2 2D Illustrated Cartography Parity: nautical rhumb lines, ornate brass compass rose & subtle framing vignette
  if (!preview && !scene.interactive) {
    drawRhumbLines(ctx, 84, H - 78, W * 1.15, parchment ? 0.08 : 0.06, parchment ? "92, 68, 42" : "218, 178, 126");
    drawOrnateCompassRose(
      ctx,
      84,
      H - 78,
      30,
      parchment ? "rgba(74, 52, 32, 0.78)" : "rgba(218, 178, 126, 0.72)",
      "rgba(184, 92, 58, 0.90)",
    );
    drawMapVignette(ctx, W, H, parchment ? 0.24 : 0.22);
  }
}
