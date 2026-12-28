import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, mix, random, W, type RGB } from "./engine";
import { BIOME_COLORS, type WorldSimulation } from "./worldSim";

export const NIGHT_BIOME_WASH: Record<number, RGB> = {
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


export const POLITICAL_REALM_FILLS: RGB[] = [
  [184, 118, 92],
  [114, 152, 126],
  [124, 146, 174],
  [186, 158, 96],
  [158, 118, 144],
  [140, 158, 108],
  [174, 136, 104],
  [118, 156, 158],
];


export const PARCHMENT_BIOME_WASH: Record<number, RGB> = {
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


export function drawParchmentRhumbLines(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, waterAlpha: number) {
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
export function drawMountainRange(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, parchment: boolean, alpha: number) {
  const { cols, rows, heights, ridges, biome, riverMask, lakeMask, capitals } = sim;
  const rand = random(`${seed}:mtn-painterly-v5`);
  type StyledPeak = ReliefPeak & { variant: 0 | 1 | 2; localRgb: RGB };
  const peaks: StyledPeak[] = [];
  // Spatial hash grid (cell size 10 > max minGap 9.5) replaces O(N^2) peak spacing scan with O(1) lookup
  const cellSize = 10;
  const gridCols = Math.ceil(W / cellSize) + 1;
  const gridRows = Math.ceil(H / cellSize) + 1;
  const peakGrid: Array<StyledPeak[] | undefined> = new Array(gridCols * gridRows);

  const hasNearbyPeak = (jx: number, jy: number, minGap: number): boolean => {
    const minGapSq = minGap * minGap;
    const gx = (jx / cellSize) | 0;
    const gy = (jy / cellSize) | 0;
    const x0 = gx > 0 ? gx - 1 : 0;
    const x1 = gx + 1 < gridCols ? gx + 1 : gridCols - 1;
    const y0 = gy > 0 ? gy - 1 : 0;
    const y1 = gy + 1 < gridRows ? gy + 1 : gridRows - 1;
    for (let cy = y0; cy <= y1; cy++) {
      const rowOff = cy * gridCols;
      for (let cx = x0; cx <= x1; cx++) {
        const bucket = peakGrid[rowOff + cx];
        if (!bucket) continue;
        for (let i = 0; i < bucket.length; i++) {
          const dx = bucket[i].x - jx;
          const dy = bucket[i].y - jy;
          if (dx * dx + dy * dy < minGapSq) return true;
        }
      }
    }
    return false;
  };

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
      if (hasNearbyPeak(jx, jy, minGap)) continue;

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
      const peak: StyledPeak = {
        x: jx,
        y: jy,
        w,
        h: ph,
        elev: h,
        lean: (rand() - 0.5) * 0.42,
        tier,
        variant: Math.floor(rand() * 3) as 0 | 1 | 2,
        localRgb: bRgb,
      };
      peaks.push(peak);
      const cellIdx = ((jy / cellSize) | 0) * gridCols + ((jx / cellSize) | 0);
      const bucket = peakGrid[cellIdx];
      if (bucket) bucket.push(peak);
      else peakGrid[cellIdx] = [peak];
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
export function drawWoodlandCanopies(ctx: CanvasRenderingContext2D, sim: WorldSimulation, seed: string, parchment: boolean, alpha: number) {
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

  // Pass 1: Continuous soft forest floor shadow batched into a single path fill
  if (clumps.length > 0) {
    ctx.fillStyle = parchment ? "rgba(86, 72, 46, 0.14)" : "rgba(14, 24, 14, 0.22)";
    ctx.beginPath();
    for (const c of clumps) {
      const sx = c.x + 0.9;
      const sy = c.y + 1.3;
      const rx = c.r * 1.25;
      const ry = c.r * 0.68;
      ctx.moveTo(sx + rx, sy);
      ctx.ellipse(sx, sy, rx, ry, 0, 0, Math.PI * 2);
    }
    ctx.fill();
  }

  // Pass 2: Stylized Y-sorted multi-species woodland illustration
  for (const c of clumps) {
    if (c.biome === 3) {
      // Multi-tiered serrated conifer / spruce spires (varied cluster of 2-3 trees!)
      const lit = parchment ? AP.c448 : AP.c449;
      const dark = parchment ? AP.c450 : AP.c451;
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
      const frondCol = parchment ? AP.c452 : AP.c453;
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
        ? (isRain ? AP.c454 : AP.c455)
        : c.autumn
          ? AP.c456
          : isRain
            ? AP.c457
            : AP.c458;
      const litFill = parchment
        ? (isRain ? AP.c459 : AP.c460)
        : c.autumn
          ? AP.c461
          : isRain
            ? AP.c462
            : AP.c463;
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

export { renderWorld } from "./renderWorldExtra";
