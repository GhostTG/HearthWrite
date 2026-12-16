import { H, random, W } from "./engine";
import type { WorldTheme } from "./presets";
import type { WorldSimulation } from "./worldSimTypes";

export type StampKind =
  | "peak"
  | "volcano"
  | "mesa"
  | "pine"
  | "broadleaf"
  | "palm"
  | "deadwood"
  | "swamp"
  | "ruins"
  | "citadel"
  | "lighthouse"
  | "port";

export const AUTHOR_STAMP_KINDS: ReadonlyArray<readonly [StampKind, string]> = [
  ["peak", "Mountain Peak"],
  ["volcano", "Volcano"],
  ["mesa", "Mesa / Butte"],
  ["pine", "Pine Grove"],
  ["broadleaf", "Oak Forest"],
  ["palm", "Palm Oasis"],
  ["deadwood", "Deadwood"],
  ["swamp", "Marsh / Swamp"],
  ["citadel", "Citadel"],
  ["ruins", "Ruins"],
  ["port", "Harbor / Port"],
  ["lighthouse", "Lighthouse"],
];

export type StampPalette = {
  lit: string;
  mid: string;
  dark: string;
  snow: string;
  ink: string;
  hachure: string;
  shadow: string;
  foliageLit: string;
  foliageDark: string;
  ember: string;
  water: string;
};

export function stampPaletteForTheme(theme: WorldTheme | undefined): StampPalette {
  if (theme === "parchment" || theme === "political") {
    return {
      lit: "rgba(224, 210, 184, 0.94)",
      mid: "rgba(186, 168, 138, 0.90)",
      dark: "rgba(128, 108, 80, 0.88)",
      snow: "rgba(246, 238, 222, 0.95)",
      ink: "rgba(56, 40, 26, 0.62)",
      hachure: "rgba(62, 44, 28, 0.36)",
      shadow: "rgba(74, 56, 36, 0.16)",
      foliageLit: "rgba(154, 152, 118, 0.90)",
      foliageDark: "rgba(104, 102, 76, 0.88)",
      ember: "rgba(164, 72, 44, 0.82)",
      water: "rgba(116, 134, 128, 0.72)",
    };
  }
  if (theme === "night") {
    return {
      lit: "rgba(138, 124, 112, 0.92)",
      mid: "rgba(96, 86, 78, 0.90)",
      dark: "rgba(56, 48, 44, 0.90)",
      snow: "rgba(202, 198, 192, 0.86)",
      ink: "rgba(22, 18, 16, 0.72)",
      hachure: "rgba(24, 20, 18, 0.45)",
      shadow: "rgba(12, 10, 8, 0.28)",
      foliageLit: "rgba(74, 96, 82, 0.90)",
      foliageDark: "rgba(42, 58, 48, 0.90)",
      ember: "rgba(218, 110, 62, 0.88)",
      water: "rgba(72, 98, 112, 0.72)",
    };
  }
  return {
    lit: "rgba(188, 178, 164, 0.92)",
    mid: "rgba(146, 134, 120, 0.90)",
    dark: "rgba(88, 80, 72, 0.88)",
    snow: "rgba(242, 242, 238, 0.94)",
    ink: "rgba(32, 26, 22, 0.58)",
    hachure: "rgba(28, 22, 18, 0.34)",
    shadow: "rgba(20, 16, 14, 0.18)",
    foliageLit: "rgba(88, 132, 82, 0.92)",
    foliageDark: "rgba(48, 82, 52, 0.90)",
    ember: "rgba(204, 86, 48, 0.85)",
    water: "rgba(76, 126, 128, 0.74)",
  };
}

/**
 * Draws a single hand-inked cartographic vector stamp centered at (x, y)
 * at scale s (1.0 ≈ 12–16px nominal stamp footprint on the 960×600 canvas).
 */
export function drawCartoStamp(
  ctx: CanvasRenderingContext2D,
  kind: StampKind,
  x: number,
  y: number,
  scale: number,
  pal: StampPalette,
  lean = 0,
): void {
  const s = Math.max(0.28, Math.min(3.5, scale));
  ctx.save();
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  if (kind === "peak") {
    const w = 12 * s;
    const h = 10 * s;
    const tipX = x + w * lean * 0.3;
    const tipY = y - h;
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x + w * 0.1, y + h * 0.2, w * 1.05, h * 0.22, 0, 0, Math.PI * 2);
    ctx.fill();

    ctx.fillStyle = pal.lit;
    ctx.beginPath();
    ctx.moveTo(x - w, y + h * 0.18);
    ctx.quadraticCurveTo(x - w * 0.42, tipY + h * 0.56, tipX, tipY);
    ctx.quadraticCurveTo(tipX + w * 0.06, tipY + h * 0.56, x + w * 0.06, y + h * 0.22);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = pal.dark;
    ctx.beginPath();
    ctx.moveTo(tipX, tipY);
    ctx.quadraticCurveTo(x + w * 0.46, tipY + h * 0.56, x + w * 1.06, y + h * 0.18);
    ctx.lineTo(x + w * 0.06, y + h * 0.22);
    ctx.quadraticCurveTo(tipX + w * 0.06, tipY + h * 0.56, tipX, tipY);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = pal.snow;
    ctx.beginPath();
    ctx.moveTo(tipX, tipY);
    ctx.lineTo(tipX - w * 0.26, tipY + h * 0.34);
    ctx.lineTo(tipX + w * 0.02, tipY + h * 0.28);
    ctx.lineTo(tipX + w * 0.24, tipY + h * 0.36);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.7, 0.85 * s);
    ctx.beginPath();
    ctx.moveTo(x - w, y + h * 0.18);
    ctx.quadraticCurveTo(x - w * 0.42, tipY + h * 0.56, tipX, tipY);
    ctx.quadraticCurveTo(x + w * 0.46, tipY + h * 0.56, x + w * 1.06, y + h * 0.18);
    ctx.stroke();
  } else if (kind === "volcano") {
    const w = 13 * s;
    const h = 11 * s;
    const craterW = 2.6 * s;
    const topY = y - h;
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x + w * 0.08, y + h * 0.22, w * 1.1, h * 0.25, 0, 0, Math.PI * 2);
    ctx.fill();

    // Sunlit cone
    ctx.fillStyle = pal.mid;
    ctx.beginPath();
    ctx.moveTo(x - w, y + h * 0.2);
    ctx.quadraticCurveTo(x - w * 0.45, topY + h * 0.55, x - craterW, topY);
    ctx.lineTo(x, topY + 0.8 * s);
    ctx.lineTo(x, y + h * 0.22);
    ctx.closePath();
    ctx.fill();

    // Shaded cone
    ctx.fillStyle = pal.dark;
    ctx.beginPath();
    ctx.moveTo(x, topY + 0.8 * s);
    ctx.lineTo(x + craterW, topY);
    ctx.quadraticCurveTo(x + w * 0.46, topY + h * 0.55, x + w * 1.04, y + h * 0.2);
    ctx.lineTo(x, y + h * 0.22);
    ctx.closePath();
    ctx.fill();

    // Glowing caldera rim
    ctx.fillStyle = pal.ember;
    ctx.beginPath();
    ctx.ellipse(x, topY + 0.4 * s, craterW * 0.9, 1.1 * s, 0, 0, Math.PI * 2);
    ctx.fill();

    // Wispy ink smoke curl
    ctx.strokeStyle = pal.hachure;
    ctx.lineWidth = Math.max(0.7, 0.9 * s);
    ctx.beginPath();
    ctx.moveTo(x, topY - 0.8 * s);
    ctx.bezierCurveTo(x - 2 * s, topY - 4.5 * s, x + 4.5 * s, topY - 6 * s, x + 6 * s, topY - 9.5 * s);
    ctx.stroke();

    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.75, 0.9 * s);
    ctx.beginPath();
    ctx.moveTo(x - w, y + h * 0.2);
    ctx.quadraticCurveTo(x - w * 0.45, topY + h * 0.55, x - craterW, topY);
    ctx.lineTo(x + craterW, topY);
    ctx.quadraticCurveTo(x + w * 0.46, topY + h * 0.55, x + w * 1.04, y + h * 0.2);
    ctx.stroke();
  } else if (kind === "mesa") {
    const w = 13 * s;
    const h = 6.2 * s;
    const topW = 7.4 * s;
    const topY = y - h;
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x + w * 0.08, y + h * 0.22, w * 1.05, h * 0.28, 0, 0, Math.PI * 2);
    ctx.fill();

    // Flat plateau top
    ctx.fillStyle = pal.lit;
    ctx.beginPath();
    ctx.ellipse(x, topY, topW, 1.6 * s, 0, 0, Math.PI * 2);
    ctx.fill();

    // Steep stratified cliffs
    ctx.fillStyle = pal.mid;
    ctx.beginPath();
    ctx.moveTo(x - topW, topY);
    ctx.lineTo(x - w, y + h * 0.16);
    ctx.lineTo(x, y + h * 0.22);
    ctx.lineTo(x, topY + 1.4 * s);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = pal.dark;
    ctx.beginPath();
    ctx.moveTo(x, topY + 1.4 * s);
    ctx.lineTo(x + topW, topY);
    ctx.lineTo(x + w, y + h * 0.16);
    ctx.lineTo(x, y + h * 0.22);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.7, 0.8 * s);
    ctx.beginPath();
    ctx.moveTo(x - w, y + h * 0.16);
    ctx.lineTo(x - topW, topY);
    ctx.lineTo(x + topW, topY);
    ctx.lineTo(x + w, y + h * 0.16);
    ctx.stroke();
  } else if (kind === "pine") {
    const offsets: Array<[number, number, number]> = [
      [-4.2 * s, 1.2 * s, 0.82],
      [4.0 * s, 1.4 * s, 0.78],
      [0, 0, 1.05],
    ];
    for (const [ox, oy, sc] of offsets) {
      const tx = x + ox;
      const ty = y + oy;
      const th = 9.5 * s * sc;
      const tw = 3.2 * s * sc;
      ctx.fillStyle = pal.foliageLit;
      ctx.beginPath();
      ctx.moveTo(tx, ty - th);
      ctx.lineTo(tx - tw, ty + 0.5 * s);
      ctx.lineTo(tx, ty + 0.9 * s);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = pal.foliageDark;
      ctx.beginPath();
      ctx.moveTo(tx, ty - th);
      ctx.lineTo(tx + tw, ty + 0.5 * s);
      ctx.lineTo(tx, ty + 0.9 * s);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = pal.ink;
      ctx.lineWidth = Math.max(0.55, 0.65 * s);
      ctx.beginPath();
      ctx.moveTo(tx - tw, ty + 0.5 * s);
      ctx.lineTo(tx, ty - th);
      ctx.lineTo(tx + tw, ty + 0.5 * s);
      ctx.stroke();
    }
  } else if (kind === "broadleaf") {
    const r = 5.4 * s;
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x + 1.1 * s, y + 2 * s, r * 1.25, r * 0.65, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = pal.foliageDark;
    ctx.beginPath();
    ctx.arc(x - r * 0.45, y - r * 0.15, r * 0.72, 0, Math.PI * 2);
    ctx.arc(x + r * 0.48, y - r * 0.12, r * 0.7, 0, Math.PI * 2);
    ctx.arc(x, y - r * 0.55, r * 0.82, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = pal.foliageLit;
    ctx.beginPath();
    ctx.arc(x - r * 0.34, y - r * 0.42, r * 0.56, 0, Math.PI * 2);
    ctx.arc(x + r * 0.12, y - r * 0.68, r * 0.52, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.55, 0.65 * s);
    ctx.beginPath();
    ctx.arc(x, y - r * 0.42, r * 0.84, Math.PI * 1.05, Math.PI * 1.95);
    ctx.stroke();
  } else if (kind === "palm") {
    const h = 9.5 * s;
    ctx.strokeStyle = pal.dark;
    ctx.lineWidth = Math.max(1.1, 1.4 * s);
    ctx.beginPath();
    ctx.moveTo(x, y + 1.5 * s);
    ctx.quadraticCurveTo(x + 1.8 * s, y - h * 0.45, x + 0.6 * s, y - h);
    ctx.stroke();
    const topX = x + 0.6 * s;
    const topY = y - h;
    const fronds: Array<[number, number]> = [
      [-6.2, -1.5],
      [-5.0, 2.2],
      [5.8, -1.8],
      [5.2, 2.0],
      [0.4, -4.4],
    ];
    ctx.strokeStyle = pal.foliageLit;
    ctx.lineWidth = Math.max(1.1, 1.35 * s);
    for (const [fx, fy] of fronds) {
      ctx.beginPath();
      ctx.moveTo(topX, topY);
      ctx.quadraticCurveTo(topX + fx * 0.55 * s, topY + (fy - 2.2) * s, topX + fx * s, topY + fy * s);
      ctx.stroke();
    }
  } else if (kind === "deadwood") {
    const h = 8.5 * s;
    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.95, 1.15 * s);
    ctx.beginPath();
    ctx.moveTo(x, y + 1.5 * s);
    ctx.lineTo(x - 0.5 * s, y - h * 0.55);
    ctx.lineTo(x - 3.6 * s, y - h * 0.92);
    ctx.moveTo(x - 0.5 * s, y - h * 0.55);
    ctx.lineTo(x + 2.8 * s, y - h);
    ctx.moveTo(x + 0.5 * s, y - h * 0.35);
    ctx.lineTo(x + 3.8 * s, y - h * 0.58);
    ctx.stroke();
  } else if (kind === "swamp") {
    ctx.strokeStyle = pal.water;
    ctx.lineWidth = Math.max(0.85, 1.0 * s);
    ctx.beginPath();
    ctx.moveTo(x - 6.5 * s, y + 1.2 * s);
    ctx.lineTo(x + 6.5 * s, y + 1.2 * s);
    ctx.moveTo(x - 4 * s, y + 3.2 * s);
    ctx.lineTo(x + 3.5 * s, y + 3.2 * s);
    ctx.stroke();
    ctx.strokeStyle = pal.foliageDark;
    ctx.lineWidth = Math.max(0.75, 0.9 * s);
    for (const rx of [-3.2, -1.2, 1.6, 3.6]) {
      ctx.beginPath();
      ctx.moveTo(x + rx * s, y + 1.1 * s);
      ctx.lineTo(x + (rx * 1.18) * s, y - (3.4 + (Math.abs(rx) < 2 ? 1.5 : 0)) * s);
      ctx.stroke();
    }
  } else if (kind === "citadel") {
    const w = 9 * s;
    const h = 9 * s;
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x, y + 2.2 * s, w * 1.05, 2.6 * s, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = pal.lit;
    ctx.fillRect(x - w * 0.68, y - h * 0.62, w * 1.36, h * 0.78);
    ctx.fillStyle = pal.mid;
    ctx.fillRect(x - w * 0.28, y - h * 1.05, w * 0.56, h * 1.2);
    // Battlements
    ctx.fillStyle = pal.dark;
    ctx.fillRect(x - w * 0.16, y - h * 0.25, w * 0.32, h * 0.42);
    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.75, 0.9 * s);
    ctx.strokeRect(x - w * 0.68, y - h * 0.62, w * 1.36, h * 0.78);
    ctx.strokeRect(x - w * 0.28, y - h * 1.05, w * 0.56, h * 1.2);
    // Pennant
    ctx.fillStyle = pal.ember;
    ctx.beginPath();
    ctx.moveTo(x, y - h * 1.05);
    ctx.lineTo(x, y - h * 1.45);
    ctx.lineTo(x + 3.6 * s, y - h * 1.3);
    ctx.lineTo(x, y - h * 1.16);
    ctx.fill();
  } else if (kind === "ruins") {
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x, y + 1.8 * s, 7.5 * s, 2.2 * s, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = pal.lit;
    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.75, 0.85 * s);
    // Three weathered pillars + broken lintel
    ctx.fillRect(x - 5.5 * s, y - 6.5 * s, 2.2 * s, 7.8 * s);
    ctx.strokeRect(x - 5.5 * s, y - 6.5 * s, 2.2 * s, 7.8 * s);
    ctx.fillRect(x - 1.0 * s, y - 8.0 * s, 2.2 * s, 9.3 * s);
    ctx.strokeRect(x - 1.0 * s, y - 8.0 * s, 2.2 * s, 9.3 * s);
    ctx.fillRect(x + 3.5 * s, y - 4.2 * s, 2.2 * s, 5.5 * s);
    ctx.strokeRect(x + 3.5 * s, y - 4.2 * s, 2.2 * s, 5.5 * s);
    // Tilted lintel
    ctx.beginPath();
    ctx.moveTo(x - 6.2 * s, y - 6.6 * s);
    ctx.lineTo(x + 1.8 * s, y - 8.2 * s);
    ctx.stroke();
  } else if (kind === "lighthouse") {
    ctx.fillStyle = pal.shadow;
    ctx.beginPath();
    ctx.ellipse(x, y + 1.6 * s, 5.2 * s, 1.8 * s, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = pal.lit;
    ctx.beginPath();
    ctx.moveTo(x - 2.6 * s, y + 1.4 * s);
    ctx.lineTo(x - 1.6 * s, y - 8.8 * s);
    ctx.lineTo(x + 1.6 * s, y - 8.8 * s);
    ctx.lineTo(x + 2.6 * s, y + 1.4 * s);
    ctx.closePath();
    ctx.fill();
    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(0.75, 0.85 * s);
    ctx.stroke();
    // Lantern beacon glow
    ctx.fillStyle = pal.ember;
    ctx.beginPath();
    ctx.arc(x, y - 9.8 * s, 1.9 * s, 0, Math.PI * 2);
    ctx.fill();
  } else if (kind === "port") {
    ctx.strokeStyle = pal.ink;
    ctx.lineWidth = Math.max(1.0, 1.2 * s);
    // Anchor glyph
    ctx.beginPath();
    ctx.arc(x, y - 5.2 * s, 1.6 * s, 0, Math.PI * 2);
    ctx.moveTo(x, y - 3.6 * s);
    ctx.lineTo(x, y + 3.4 * s);
    ctx.moveTo(x - 3.2 * s, y - 1.6 * s);
    ctx.lineTo(x + 3.2 * s, y - 1.6 * s);
    ctx.moveTo(x - 4.6 * s, y + 0.8 * s);
    ctx.quadraticCurveTo(x, y + 5.2 * s, x + 4.6 * s, y + 0.8 * s);
    ctx.stroke();
  }

  ctx.restore();
}

/**
 * Places biome-specific secondary vector stamps (volcanoes on isolated high peaks,
 * mesas in red-rock badlands, swamp reeds in marshes, palm clusters on tropical coasts).
 */
export function drawBiomeDetailStamps(
  ctx: CanvasRenderingContext2D,
  sim: WorldSimulation,
  seed: string,
  theme: WorldTheme | undefined,
  alpha: number,
): void {
  const { cols, rows, heights, biome, riverMask, lakeMask } = sim;
  const rand = random(`${seed}:biome-stamps-v1`);
  const pal = stampPaletteForTheme(theme);
  const placed: Array<{ kind: StampKind; x: number; y: number; s: number }> = [];

  const stepX = 11;
  const stepY = 10;
  for (let py = 20; py < H - 20; py += stepY) {
    for (let px = 20; px < W - 20; px += stepX) {
      const jx = px + (rand() - 0.5) * 7.5;
      const jy = py + (rand() - 0.5) * 6.5;
      const col = Math.max(0, Math.min(cols - 1, Math.floor((jx / W) * cols)));
      const row = Math.max(0, Math.min(rows - 1, Math.floor((jy / H) * rows)));
      const k = row * cols + col;
      const h = heights[k];
      if (h < 0.02 || riverMask[k] > 0.1 || lakeMask[k] > 0.08) continue;
      const b = biome[k];

      let kind: StampKind | null = null;
      let scale = 0.40;
      let minGap = 14;

      if (b === 10 && h < 0.22 && rand() < 0.38) {
        kind = "swamp";
        scale = 0.34 + rand() * 0.12;
        minGap = 9.5;
      } else if (b === 8 && h > 0.16 && h < 0.52 && rand() < 0.24) {
        kind = "mesa";
        scale = 0.32 + rand() * 0.14;
        minGap = 13.5;
      } else if (b === 5 && h < 0.14 && rand() < 0.26) {
        kind = "palm";
        scale = 0.30 + rand() * 0.12;
        minGap = 10.5;
      } else if (h > 0.84 && rand() < 0.09) {
        kind = "volcano";
        scale = 0.44 + rand() * 0.12;
        minGap = 54;
      }

      if (!kind) continue;
      if (placed.some((p) => Math.hypot(p.x - jx, p.y - jy) < minGap)) continue;
      placed.push({ kind, x: jx, y: jy, s: scale });
    }
  }

  placed.sort((a, b) => a.y - b.y);
  ctx.save();
  ctx.globalAlpha *= alpha;
  for (const st of placed) {
    drawCartoStamp(ctx, st.kind, st.x, st.y, st.s, pal);
  }
  ctx.restore();
}
