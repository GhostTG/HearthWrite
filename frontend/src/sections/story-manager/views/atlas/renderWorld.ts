import { H, mix, random, W, type RGB, type Scene } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle, WorldTheme } from "./presets";
import { blur2D, sampleContinuousBiomeColor } from "./worldClimate";
import { BIOME_COLORS, simulateWorld, type WorldSimulation } from "./worldSim";
import { applySculptOps } from "./worldSculpt";
import { drawBiomeDetailStamps, drawCartoStamp, stampPaletteForTheme } from "./worldStamps";
import { drawMapVignette, drawOrnateCompassRose, drawRhumbLines } from "./atlas2dCraft";
import { drawAtlasDegreeFrame } from "./tier3Cartography";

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
  tier: "alpine" | "ridge" | "foothill";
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
  ctx.beginPath();
  ctx.arc(rx, ry, 14, 0, Math.PI * 2);
  ctx.stroke();
  ctx.beginPath();
  ctx.arc(rx, ry, 10, 0, Math.PI * 2);
  ctx.stroke();
  ctx.restore();
}

/**
 * Painterly, terrain-harmonized hand-inked mountain cordilleras:
 * - Zero opaque pasted triangles: sunlit/shaded slopes inherit the local terrain color
 *   and fade softly into the valley floor at the base.
 * - Strict footprint clearance checks against coastlines, rivers, lakes & capitals
 *   so ZERO mountains ever clip into water or other features.
 */
function drawMountainRange(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, parchment: boolean, alpha: number) {
  const { cols, rows, heights, ridges, biome, riverMask, lakeMask, capitals } = sim;
  const rand = random(`${seed}:mtn-painterly-v5`);
  type StyledPeak = ReliefPeak & { variant: 0 | 1 | 2; localRgb: RGB };
  const peaks: StyledPeak[] = [];

  // Strict multi-point clearance check so a mountain's base NEVER clips ocean, rivers, lakes, or capitals!
  const footprintIsClear = (cx: number, cy: number, halfW: number, peakH: number): boolean => {
    const probes: Array<[number, number]> = [
      [cx, cy],
      [cx - halfW, cy],
      [cx + halfW, cy],
      [cx - halfW * 0.65, cy + peakH * 0.3],
      [cx + halfW * 0.65, cy + peakH * 0.3],
      [cx, cy - peakH * 0.8],
      [cx, cy + peakH * 0.35],
    ];
    for (const [px, py] of probes) {
      if (px < 16 || px > W - 16 || py < 16 || py > H - 16) return false;
      const c = Math.max(0, Math.min(cols - 1, Math.floor((px / W) * cols)));
      const r = Math.max(0, Math.min(rows - 1, Math.floor((py / H) * rows)));
      const idx = r * cols + c;
      if (heights[idx] < 0.14 || riverMask[idx] > 0.03 || lakeMask[idx] > 0.03) return false;
    }
    if (capitals?.length) {
      for (const cap of capitals) {
        if (Math.hypot(cx - cap.x * W, cy - cap.y * H) < halfW + 14) return false;
      }
    }
    return true;
  };

  const stepX = 7.5;
  const stepY = 6.5;
  for (let py = 22; py < H - 22; py += stepY) {
    for (let px = 22; px < W - 22; px += stepX) {
      const jx = px + (rand() - 0.5) * 5.6;
      const jy = py + (rand() - 0.5) * 4.8;
      const col = Math.max(1, Math.min(cols - 2, Math.floor((jx / W) * cols)));
      const row = Math.max(1, Math.min(rows - 2, Math.floor((jy / H) * rows)));
      const k = row * cols + col;
      const h = heights[k];
      const r = ridges[k];
      if (h < 0.45 || riverMask[k] > 0.03 || lakeMask[k] > 0.03) continue;

      const isLocalCrest =
        (h >= heights[k - 1] - 0.005 && h >= heights[k + 1] - 0.005) ||
        (h >= heights[k - cols] - 0.005 && h >= heights[k + cols] - 0.005);
      const isAlpine = (h > 0.74 && r > 0.32) || (r > 0.54 && h > 0.56 && isLocalCrest);
      const isRidge = !isAlpine && r > 0.42 && h > 0.48 && isLocalCrest;
      const isFoothill = !isAlpine && !isRidge && r > 0.30 && h > 0.45 && rand() < 0.34;
      if (!isAlpine && !isRidge && !isFoothill) continue;

      const tier: ReliefPeak["tier"] = isAlpine ? "alpine" : isRidge ? "ridge" : "foothill";
      const minGap = tier === "alpine" ? 9.5 : tier === "ridge" ? 8.2 : 9.0;
      if (peaks.some((p) => Math.hypot(p.x - jx, p.y - jy) < minGap)) continue;

      let w: number;
      let ph: number;
      if (tier === "alpine") {
        const sc = 0.85 + Math.min(1, (h - 0.56) / 0.36) * 0.45 + (rand() - 0.5) * 0.16;
        w = (6.8 + rand() * 3.0) * sc;
        ph = (5.6 + rand() * 2.8) * sc;
      } else if (tier === "ridge") {
        const sc = 0.82 + rand() * 0.32;
        w = (5.2 + rand() * 2.2) * sc;
        ph = (3.8 + rand() * 1.8) * sc;
      } else {
        w = 4.2 + rand() * 2.0;
        ph = 2.0 + rand() * 1.2;
      }

      if (!footprintIsClear(jx, jy, w * 1.15, ph)) continue;

      const bRgb = (parchment ? PARCHMENT_BIOME_WASH[biome[k]] : BIOME_COLORS[biome[k]]) ?? [160, 150, 136];
      peaks.push({
        x: jx,
        y: jy,
        w,
        h: ph,
        elev: h,
        lean: (rand() - 0.5) * 0.42,
        tier,
        variant: Math.floor(rand() * 3) as 0 | 1 | 2,
        localRgb: bRgb,
      });
    }
  }

  peaks.sort((a, b) => a.y - b.y);

  const inkStroke = parchment ? "rgba(62, 44, 28, 0.56)" : "rgba(32, 26, 22, 0.52)";
  const hachureStroke = parchment ? "rgba(68, 48, 30, 0.30)" : "rgba(32, 26, 22, 0.28)";

  ctx.save();
  ctx.globalAlpha *= alpha;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  const drawIntegratedPeak = (
    x: number,
    y: number,
    w: number,
    h: number,
    elev: number,
    lean: number,
    localRgb: RGB,
    isHero: boolean,
  ) => {
    const tipX = x + w * lean;
    const tipY = y - h;
    const leftX = x - w * 1.08;
    const rightX = x + w * 1.12;
    const baseY = y + h * 0.18;
    const spineMidX = tipX + (x - tipX) * 0.45 + w * (lean > 0 ? -0.08 : 0.10);
    const spineMidY = tipY + h * 0.55;

    // Terrain-harmonized sunlit NW slope fading smoothly to transparent at the valley base!
    const litTone = mix(localRgb, parchment ? [242, 232, 210] : [218, 210, 194], parchment ? 0.36 : 0.28);
    const litGrad = ctx.createLinearGradient(tipX, tipY, x, baseY + 1);
    litGrad.addColorStop(0, `rgba(${Math.round(litTone[0])}, ${Math.round(litTone[1])}, ${Math.round(litTone[2])}, 0.72)`);
    litGrad.addColorStop(0.7, `rgba(${Math.round(litTone[0])}, ${Math.round(litTone[1])}, ${Math.round(litTone[2])}, 0.38)`);
    litGrad.addColorStop(1, `rgba(${Math.round(litTone[0])}, ${Math.round(litTone[1])}, ${Math.round(litTone[2])}, 0)`);
    ctx.fillStyle = litGrad;
    ctx.beginPath();
    ctx.moveTo(leftX, baseY);
    ctx.quadraticCurveTo(x - w * 0.44, tipY + h * 0.62, tipX, tipY);
    ctx.quadraticCurveTo(spineMidX, spineMidY, x + w * 0.04, baseY + 0.3);
    ctx.closePath();
    ctx.fill();

    // Terrain-harmonized shaded SE slope fading smoothly into the valley floor!
    const shTone = mix(localRgb, parchment ? [94, 72, 48] : [38, 34, 32], parchment ? 0.48 : 0.52);
    const shGrad = ctx.createLinearGradient(tipX, tipY, rightX, baseY + 1);
    shGrad.addColorStop(0, `rgba(${Math.round(shTone[0])}, ${Math.round(shTone[1])}, ${Math.round(shTone[2])}, 0.74)`);
    shGrad.addColorStop(0.75, `rgba(${Math.round(shTone[0])}, ${Math.round(shTone[1])}, ${Math.round(shTone[2])}, 0.36)`);
    shGrad.addColorStop(1, `rgba(${Math.round(shTone[0])}, ${Math.round(shTone[1])}, ${Math.round(shTone[2])}, 0)`);
    ctx.fillStyle = shGrad;
    ctx.beginPath();
    ctx.moveTo(tipX, tipY);
    ctx.quadraticCurveTo(x + w * 0.46, tipY + h * 0.58, rightX, baseY);
    ctx.quadraticCurveTo(x + w * 0.48, baseY + 0.5, x + w * 0.04, baseY + 0.3);
    ctx.quadraticCurveTo(spineMidX, spineMidY, tipX, tipY);
    ctx.closePath();
    ctx.fill();

    // Subtle soft frost cap ONLY on the highest alpine summits (elev > 0.79)
    if (elev > 0.79) {
      const snowRatio = Math.min(0.36, (elev - 0.76) * 1.4);
      const sy = tipY + h * snowRatio;
      const sxL = tipX - w * snowRatio * 0.46;
      const sxR = tipX + w * snowRatio * 0.42;
      ctx.fillStyle = parchment ? "rgba(246, 240, 228, 0.58)" : "rgba(238, 240, 242, 0.54)";
      ctx.beginPath();
      ctx.moveTo(tipX, tipY);
      ctx.lineTo(sxL, sy + 0.4);
      ctx.lineTo(tipX, sy - 0.2);
      ctx.lineTo(sxR, sy + 0.2);
      ctx.closePath();
      ctx.fill();
    }

    // Delicate hand-inked ridge crest & fine SE hachures (open at the base — never boxed in!)
    ctx.strokeStyle = hachureStroke;
    ctx.lineWidth = 0.42;
    const hCount = isHero ? 3 : 2;
    for (let s = 1; s <= hCount; s++) {
      const t = s / (hCount + 1);
      const hx = tipX + (x + w * 0.04 - tipX) * t;
      const hy = tipY + (baseY - tipY) * t;
      ctx.beginPath();
      ctx.moveTo(hx + 0.3, hy);
      ctx.lineTo(hx + w * (0.24 + t * 0.22), hy + h * 0.12);
      ctx.stroke();
    }

    ctx.strokeStyle = inkStroke;
    ctx.lineWidth = isHero ? 0.62 : 0.48;
    ctx.beginPath();
    ctx.moveTo(leftX + w * 0.14, baseY - h * 0.08);
    ctx.quadraticCurveTo(x - w * 0.44, tipY + h * 0.62, tipX, tipY);
    ctx.quadraticCurveTo(x + w * 0.46, tipY + h * 0.58, rightX - w * 0.14, baseY - h * 0.08);
    ctx.stroke();

    ctx.lineWidth = 0.44;
    ctx.beginPath();
    ctx.moveTo(tipX, tipY);
    ctx.quadraticCurveTo(spineMidX, spineMidY, x + w * 0.04, baseY - h * 0.05);
    ctx.stroke();
  };

  for (const pk of peaks) {
    const { x, y, w, h, elev, lean, tier, variant, localRgb } = pk;

    if (tier === "foothill") {
      // Soft rolling curved hill brow — translucent & open-bottomed
      const fTone = mix(localRgb, parchment ? [110, 88, 62] : [48, 46, 38], 0.38);
      ctx.fillStyle = `rgba(${Math.round(fTone[0])}, ${Math.round(fTone[1])}, ${Math.round(fTone[2])}, 0.26)`;
      ctx.beginPath();
      ctx.moveTo(x - w * 0.88, y + h * 0.15);
      ctx.quadraticCurveTo(x - w * 0.1, y - h * 1.1, x + w * 0.88, y + h * 0.15);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = inkStroke;
      ctx.lineWidth = 0.44;
      ctx.beginPath();
      ctx.moveTo(x - w * 0.82, y + h * 0.1);
      ctx.quadraticCurveTo(x - w * 0.1, y - h * 1.05, x + w * 0.82, y + h * 0.1);
      ctx.stroke();
      continue;
    }

    if (variant === 0 && tier === "alpine") {
      // Twin-shouldered massif (flanking crag + tall summit, both terrain-blended)
      const dir = lean >= 0 ? -1 : 1;
      drawIntegratedPeak(x + dir * w * 0.48, y + h * 0.1, w * 0.62, h * 0.64, elev - 0.06, -lean * 0.5, localRgb, false);
      drawIntegratedPeak(x, y, w, h, elev, lean, localRgb, true);
    } else if (variant === 1) {
      // Sweeping leaning horn ridge
      drawIntegratedPeak(x, y, w * 0.92, h * 1.08, elev, lean * 1.3, localRgb, tier === "alpine");
    } else {
      drawIntegratedPeak(x, y, w, h, elev, lean, localRgb, tier === "alpine");
    }
  }
  ctx.restore();
}

/**
 * Stylized, biome-distinct illustrated woodlands:
 * - Boreal / Highland Taiga: varied multi-tiered serrated pine & spruce spires
 * - Temperate Broadleaf: billowing hand-inked canopy groves with autumn-amber & sunlit crown variation
 * - Tropical Rainforest: lush layered jungle domes + stylized coastal palm bursts
 */
function drawWoodlandCanopies(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, parchment: boolean, alpha: number) {
  const { cols, rows, heights, biome, temp, moisture, riverMask, lakeMask, riparian } = sim;
  const rand = random(`${seed}:woodlands-stylized-v4`);
  type StyledClump = ForestClump & { variant: number; autumn: boolean };
  const clumps: StyledClump[] = [];

  const stepX = 6.2;
  const stepY = 5.4;
  for (let py = 16; py < H - 16; py += stepY) {
    for (let px = 16; px < W - 16; px += stepX) {
      const jx = px + (rand() - 0.5) * 5.4;
      const jy = py + (rand() - 0.5) * 4.8;
      const col = Math.max(0, Math.min(cols - 1, Math.floor((jx / W) * cols)));
      const row = Math.max(0, Math.min(rows - 1, Math.floor((jy / H) * rows)));
      const k = row * cols + col;
      const h = heights[k];
      if (h < 0.028 || h > 0.54 || riverMask[k] > 0.12 || lakeMask[k] > 0.08) continue;

      const b = biome[k];
      const t = temp[k];
      const m = moisture[k];
      const rip = riparian[k];

      const isCoreForest = b === 3 || b === 4 || b === 5;
      let density = 0;
      if (isCoreForest) {
        density = Math.min(1, 0.45 + (m - 0.36) * 1.65);
      } else if ((b === 6 || b === 7 || b === 2 || b === 10) && t > 0.20 && m + rip * 0.35 > 0.33) {
        density = Math.max(0, Math.min(0.46, (m + rip * 0.38 - 0.33) * 1.45));
      }
      if (density <= 0.04) continue;

      // Sweeping macro grove clearings so forests form curated glades & varied thickets (never flat wallpaper!)
      const groveWave =
        Math.sin(jx * 0.042 + jy * 0.028 + 1.7) * 0.5 +
        Math.cos(jx * 0.026 - jy * 0.048 + 3.1) * 0.5;
      const effectiveProb = density * (0.72 + groveWave * 0.36) * (1 - Math.max(0, (h - 0.42) / 0.14));
      if (rand() > effectiveProb) continue;

      const treeStyle = b === 3 || t < 0.43 ? 3 : b === 5 || (m > 0.64 && t > 0.46) ? 5 : 4;
      // Regional autumn pocket wave for warm amber/ochre temperate groves!
      const autumnWave = Math.sin(jx * 0.025 - jy * 0.02 + 2.4) * 0.5 + 0.5;
      const isAutumn = treeStyle === 4 && !parchment && autumnWave > 0.72 && rand() < 0.55;

      const scaleMod = 0.72 + Math.min(0.42, density * 0.30) + rand() * 0.48;
      clumps.push({
        x: jx,
        y: jy,
        r: (treeStyle === 5 ? 4.4 : treeStyle === 4 ? 4.1 : 3.6) * scaleMod,
        biome: treeStyle,
        seed: rand(),
        variant: Math.floor(rand() * 3),
        autumn: isAutumn,
      });
    }
  }

  clumps.sort((a, b) => a.y - b.y);

  ctx.save();
  ctx.globalAlpha *= alpha;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  // Pass 1: Continuous soft forest floor shadow so groves fuse into unified wooded regions
  for (const c of clumps) {
    ctx.fillStyle = parchment ? "rgba(86, 72, 46, 0.14)" : "rgba(14, 24, 14, 0.22)";
    ctx.beginPath();
    ctx.ellipse(c.x + 0.9, c.y + 1.3, c.r * 1.25, c.r * 0.68, 0, 0, Math.PI * 2);
    ctx.fill();
  }

  // Pass 2: Stylized Y-sorted multi-species woodland illustration
  for (const c of clumps) {
    if (c.biome === 3) {
      // Multi-tiered serrated conifer / spruce spires (varied cluster of 2-3 trees!)
      const lit = parchment ? "#9e9878" : "#4a7456";
      const dark = parchment ? "#6e684e" : "#284836";
      const ink = parchment ? "rgba(52, 40, 26, 0.48)" : "rgba(14, 26, 18, 0.48)";
      const trees: Array<[number, number, number]> =
        c.variant === 0
          ? [[-c.r * 0.55, 0.6, 0.76], [c.r * 0.52, 0.7, 0.72], [0, 0, 1.12]]
          : c.variant === 1
            ? [[-c.r * 0.38, 0.4, 0.96], [c.r * 0.44, 0.2, 0.84]]
            : [[0, 0, 1.18]];
      for (const [ox, oy, sc] of trees) {
        const tx = c.x + ox;
        const ty = c.y + oy;
        const th = c.r * 1.72 * sc;
        const tw = c.r * 0.56 * sc;
        // 2-tier notched pine silhouette (far more stylized than a plain triangle!)
        ctx.fillStyle = lit;
        ctx.beginPath();
        ctx.moveTo(tx, ty - th);
        ctx.lineTo(tx - tw * 0.68, ty - th * 0.44);
        ctx.lineTo(tx - tw * 0.42, ty - th * 0.44);
        ctx.lineTo(tx - tw, ty + 0.3);
        ctx.lineTo(tx, ty + 0.5);
        ctx.closePath();
        ctx.fill();

        ctx.fillStyle = dark;
        ctx.beginPath();
        ctx.moveTo(tx, ty - th);
        ctx.lineTo(tx + tw * 0.68, ty - th * 0.44);
        ctx.lineTo(tx + tw * 0.42, ty - th * 0.44);
        ctx.lineTo(tx + tw, ty + 0.3);
        ctx.lineTo(tx, ty + 0.5);
        ctx.closePath();
        ctx.fill();

        ctx.strokeStyle = ink;
        ctx.lineWidth = 0.45;
        ctx.beginPath();
        ctx.moveTo(tx - tw, ty + 0.3);
        ctx.lineTo(tx - tw * 0.42, ty - th * 0.44);
        ctx.lineTo(tx - tw * 0.68, ty - th * 0.44);
        ctx.lineTo(tx, ty - th);
        ctx.lineTo(tx + tw * 0.68, ty - th * 0.44);
        ctx.lineTo(tx + tw * 0.42, ty - th * 0.44);
        ctx.lineTo(tx + tw, ty + 0.3);
        ctx.stroke();
      }
    } else if (c.biome === 5 && c.variant === 2) {
      // Stylized tropical palm crown burst accent inside coastal jungles
      const frondCol = parchment ? "#868460" : "#3a7a4e";
      const ink = parchment ? "rgba(50, 40, 26, 0.46)" : "rgba(14, 28, 16, 0.46)";
      ctx.strokeStyle = ink;
      ctx.lineWidth = 0.7;
      ctx.beginPath();
      ctx.moveTo(c.x, c.y + c.r * 0.5);
      ctx.quadraticCurveTo(c.x + c.r * 0.25, c.y - c.r * 0.2, c.x, c.y - c.r * 0.9);
      ctx.stroke();
      ctx.strokeStyle = frondCol;
      ctx.lineWidth = 1.05;
      for (let f = 0; f < 5; f++) {
        const a = (f / 5) * Math.PI * 2 + c.seed;
        ctx.beginPath();
        ctx.moveTo(c.x, c.y - c.r * 0.9);
        ctx.quadraticCurveTo(
          c.x + Math.cos(a) * c.r * 0.6,
          c.y - c.r * 1.1 + Math.sin(a) * c.r * 0.25,
          c.x + Math.cos(a) * c.r * 1.05,
          c.y - c.r * 0.7 + Math.sin(a) * c.r * 0.65,
        );
        ctx.stroke();
      }
    } else {
      // Sculpted billowing broadleaf / jungle canopy domes with sunlit crown & autumn-amber accents!
      const isRain = c.biome === 5;
      const baseFill = parchment
        ? (isRain ? "#908c68" : "#a69e78")
        : c.autumn
          ? "#a86634"
          : isRain
            ? "#2a5e42"
            : "#447240";
      const litFill = parchment
        ? (isRain ? "#b2ad88" : "#c6be98")
        : c.autumn
          ? "#d69448"
          : isRain
            ? "#46865e"
            : "#6a9a54";
      const ink = parchment ? "rgba(54, 42, 26, 0.46)" : "rgba(16, 28, 16, 0.44)";

      // Varied asymmetrical multi-lobe silhouette per variant (tall oak vs wide grove vs twin dome)
      const lobes: Array<[number, number, number]> =
        c.variant === 0
          ? [
              [-c.r * 0.56, 0.18, c.r * 0.62],
              [c.r * 0.54, 0.22, c.r * 0.56],
              [-c.r * 0.12, -c.r * 0.34, c.r * 0.72],
              [c.r * 0.24, -c.r * 0.20, c.r * 0.58],
            ]
          : c.variant === 1
            ? [
                [-c.r * 0.42, 0.12, c.r * 0.56],
                [c.r * 0.46, 0.16, c.r * 0.66],
                [0, -c.r * 0.46, c.r * 0.62],
              ]
            : [
                [-c.r * 0.34, 0.08, c.r * 0.68],
                [c.r * 0.38, 0.14, c.r * 0.58],
                [-c.r * 0.04, -c.r * 0.28, c.r * 0.62],
              ];

      ctx.fillStyle = baseFill;
      ctx.beginPath();
      for (const [lx, ly, lr] of lobes) {
        ctx.moveTo(c.x + lx + lr, c.y + ly);
        ctx.arc(c.x + lx, c.y + ly, lr, 0, Math.PI * 2);
      }
      ctx.fill();

      // Sunlit NW crown highlight
      ctx.fillStyle = litFill;
      ctx.beginPath();
      ctx.arc(c.x - c.r * 0.24, c.y - c.r * 0.34, c.r * 0.46, 0, Math.PI * 2);
      ctx.arc(c.x + c.r * 0.12, c.y - c.r * 0.24, c.r * 0.30, 0, Math.PI * 2);
      ctx.fill();

      // Scalloped hand-inked lower canopy contour
      ctx.strokeStyle = ink;
      ctx.lineWidth = 0.48;
      for (const [lx, ly, lr] of lobes.slice(0, 2)) {
        ctx.beginPath();
        ctx.arc(c.x + lx, c.y + ly, lr, Math.PI * 0.15, Math.PI * 0.88);
        ctx.stroke();
      }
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
  const { heights, biome, temp, moisture, realms, seaDist, riverMask, lakeMask, riparian } = sim;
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

  // Precompute continuous Whittaker land albedo + land-masked spatial ecotone feathering
  // so biome transitions look painterly, geographic, and seamless (never discrete polygon steps,
  // while still honoring manual Biome Brush / Raise Land edits cleanly without ocean bleed!).
  const localR = new Float32Array(count);
  const localG = new Float32Array(count);
  const localB = new Float32Array(count);
  const landW = new Float32Array(count);

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    if (h < 0) continue;
    const col = k % cols;
    const row = (k / cols) | 0;
    const nx = col / Math.max(1, cols - 1);
    const ny = row / Math.max(1, rows - 1);

    // Subtle multi-frequency ecotone dither so vegetation boundaries feather organically
    const ecoWave =
      Math.sin(nx * 46 + ny * 31 + 1.3) * 0.020 +
      Math.cos(nx * 88 - ny * 74 + 2.9) * 0.014;

    const userOverrodeBiome = sim !== baseSim && (biome[k] !== baseSim.biome[k] || baseSim.heights[k] < 0);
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

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    const hash = (((col * 73856093) ^ (row * 19349663)) & 255) / 255;
    const grain = (hash - 0.5) * (parchment ? 0.046 : 0.022);

    let rgb: RGB;
    if (sea) {
      const d = seaDist[k] / ringScale;
      const depth = Math.min(1, -h);
      let seaTone =
        d < 22
          ? mix(shallowGlow, shelfSea, d / 22)
          : mix(shelfSea, mix(deepSea, abyssSea, depth), Math.min(1, (d - 22) / 96));

      const onRing = parchment
        ? (d >= 3.2 && d <= 3.9) || (d >= 7.8 && d <= 8.5) || (d >= 13.5 && d <= 14.1) || (d >= 20.5 && d <= 21.1)
        : (d >= 3.6 && d <= 4.5) || (d >= 10.2 && d <= 11.0) || (d >= 19.0 && d <= 19.8);
      if (onRing) {
        const ringAlpha = parchment
          ? (d < 6 ? 0.32 : d < 11 ? 0.20 : d < 16 ? 0.13 : 0.07)
          : (d < 7 ? 0.18 : d < 14 ? 0.11 : 0.05);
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
      const wNorm = blurW[k] > 1e-4 ? 1 / blurW[k] : 1;
      const macroTone: RGB = [blurR[k] * wNorm, blurG[k] * wNorm, blurB[k] * wNorm];
      const crispTone: RGB = [localR[k], localG[k], localB[k]];
      let landTone: RGB = mix(crispTone, macroTone, 0.44);

      // Lush fertile riparian valley greening along carved watersheds
      if (showRivers && riparian[k] > 0.02) {
        landTone = mix(landTone, riparianGreen, riparian[k] * (parchment ? 0.26 : 0.44));
      }

      // Subtle wind-blown sand erg ripples blended smoothly by aridity (never clipped to a hard polygon)
      const desertFactor = Math.max(0, Math.min(1, (0.20 - moisture[k]) * 7.5)) * Math.max(0, Math.min(1, (temp[k] - 0.58) * 5));
      if (desertFactor > 0.02) {
        const dune = Math.sin(col * 0.46 + Math.sin(row * 0.15) * 3.0) * 0.036 * desertFactor;
        landTone = mix(landTone, dune > 0 ? sunTint : shadowInk, Math.abs(dune));
      }

      // Snow caps on the highest alpine peaks (> 0.78)
      if (h > 0.78 && !parchment) {
        landTone = mix(landTone, sunTint, Math.min(0.68, (h - 0.78) * 3.8));
      }

      // Crisp directional NW topographic hillshading
      const dx = elevAt(right) - elevAt(left);
      const dy = elevAt(bottom) - elevAt(top);
      const gain = (preview ? 8 : 21) * (parchment ? 0.72 : 1.06);
      const shade = Math.max(-0.38, Math.min(0.28, (-dx * 0.72 - dy * 0.72) * gain));
      landTone = mix(landTone, shade < 0 ? shadowInk : sunTint, Math.abs(shade));
      landTone = mix(landTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain));

      // Priority-flood inland lakes blended cleanly into highland basins
      if (water > 0 && lakeMask[k] > 0.08) {
        const lDepth = lakeMask[k];
        const lakeEdge =
          lakeMask[left] <= 0.08 || lakeMask[right] <= 0.08 || lakeMask[top] <= 0.08 || lakeMask[bottom] <= 0.08;
        const lakeTone = mix(shallowGlow, riverWater, Math.min(1, 0.35 + lDepth * 0.65));
        landTone = mix(landTone, lakeEdge ? coastInk : lakeTone, (lakeEdge ? 0.52 : 0.88) * water);
      }

      // Carved river water blended directly into the shaded riverbank
      if (showRivers && riverMask[k] > 0.01) {
        const w = riverMask[k];
        if (w < 0.42) {
          landTone = mix(landTone, riverBank, w * 0.62);
        } else {
          const waterBlend = Math.min(1, (w - 0.20) / 0.68);
          landTone = mix(landTone, riverWater, waterBlend * water);
        }
      }

      if (contours) {
        const band = 0.2;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, shadowInk, 0.22 * contours);
      }

      // Smooth subpixel anti-aliased coastline stroke (eliminates stair-step pixel jaggies)
      const minNeighborH = Math.min(heights[left], heights[right], heights[top], heights[bottom]);
      if (minNeighborH < 0) {
        const edgeSpan = Math.max(0.008, h - minNeighborH);
        const subpixelEdge = Math.max(0, Math.min(1, 1.15 - h / edgeSpan));
        landTone = mix(landTone, coastInk, subpixelEdge * (parchment ? 0.80 : 0.68));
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

      if (parchment && h < 0.042) {
        landTone = mix(landTone, shadowInk, (0.042 - h) * 2.0);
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
      const capFill = isNight ? "#e8c89c" : "#f6eedc";
      const capStroke = isNight ? "#241914" : "#3a2618";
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
