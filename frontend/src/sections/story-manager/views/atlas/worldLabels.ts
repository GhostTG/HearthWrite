import { H, random, W } from "./engine";
import type { WorldTheme } from "./presets";
import type { WorldSimulation } from "./worldSimTypes";

const CONTINENT_PREFIX = [
  "Val", "Kor", "Ael", "Mor", "Thal", "Osth", "Vel", "Syr", "Cald", "Drak", "Eldr", "Nyr", "Bael", "Vyr", "Hesp", "Sol",
];
const CONTINENT_SUFFIX = [
  "oria", "mark", "reach", "en", "is", "ara", "lund", "eth", "gard", "ia", "mere", "holm", "os", "ane",
];
const SEA_NAMES = [
  "Amber Sea", "Sunken Reach", "Marrow Strait", "Glass Bay", "Salt Mere", "Ash Sound", "Pale Deep", "Hearth Sea", "Gilded Gulf", "Tideway",
];
const RANGE_NAMES = [
  "Ironspine", "Cinder Peaks", "Frostfangs", "Redwall", "Glasshorn", "Greycrown", "Shatterridge", "Stormcrest",
];

function drawCurvedText(
  ctx: CanvasRenderingContext2D,
  text: string,
  cx: number,
  cy: number,
  arcRadius: number,
  letterSpacing: number,
  invert = false,
) {
  const chars = [...text];
  const widths = chars.map((ch) => ctx.measureText(ch).width + letterSpacing);
  const totalWidth = widths.reduce((a, b) => a + b, 0);
  const totalAngle = totalWidth / Math.max(80, arcRadius);
  let angle = -totalAngle / 2;

  ctx.save();
  ctx.translate(cx, cy + (invert ? -arcRadius : arcRadius));
  for (let i = 0; i < chars.length; i++) {
    const w = widths[i];
    const half = (w / Math.max(80, arcRadius)) / 2;
    angle += half;
    ctx.save();
    ctx.rotate(invert ? -angle : angle);
    ctx.translate(0, invert ? arcRadius : -arcRadius);
    ctx.fillText(chars[i], 0, 0);
    ctx.restore();
    angle += half;
  }
  ctx.restore();
}

/**
 * Collision-avoidant curved procedural cartographic typography.
 * Automatically places Continent, Ocean, and Mountain Range labels in italic serif
 * harmonized to all 4 themes.
 */
export function drawProceduralLabels(
  ctx: CanvasRenderingContext2D,
  sim: WorldSimulation,
  seed: string,
  theme: WorldTheme,
  alpha: number,
) {
  if (alpha <= 0.02) return;
  const rand = random(`${seed}:carto-labels1`);
  const { cols, rows, heights, ridges } = sim;

  const landInk =
    theme === "night"
      ? `rgba(244, 214, 174, ${0.86 * alpha})`
      : theme === "parchment"
        ? `rgba(54, 36, 22, ${0.82 * alpha})`
        : `rgba(32, 22, 16, ${0.82 * alpha})`;
  const landHalo =
    theme === "night"
      ? `rgba(24, 14, 10, ${0.72 * alpha})`
      : `rgba(248, 238, 220, ${0.62 * alpha})`;
  const seaInk =
    theme === "night"
      ? `rgba(196, 172, 148, ${0.52 * alpha})`
      : theme === "parchment"
        ? `rgba(74, 58, 42, ${0.52 * alpha})`
        : `rgba(218, 232, 240, ${0.56 * alpha})`;

  const placed: Array<{ x: number; y: number; r: number }> = [];
  const collides = (x: number, y: number, r: number) =>
    placed.some((p) => Math.hypot(p.x - x, p.y - y) < p.r + r);

  ctx.save();
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";

  // 1. Continent / Major Landmass Labels (curved serif)
  for (const lm of sim.landmasses.slice(0, 5)) {
    const x = lm.x * W;
    const y = lm.y * H;
    if (x < 85 || x > W - 85 || y < 55 || y > H - 55) continue;
    if (collides(x, y, 64)) continue;
    placed.push({ x, y, r: 64 });

    const name = `${CONTINENT_PREFIX[Math.floor(rand() * CONTINENT_PREFIX.length)]}${CONTINENT_SUFFIX[Math.floor(rand() * CONTINENT_SUFFIX.length)]}`.toUpperCase();
    const fontSize = lm.area > 0.14 ? 17 : 13.5;
    ctx.font = `600 ${fontSize}px "Cormorant Garamond", Georgia, serif`;
    ctx.shadowColor = landHalo;
    ctx.shadowBlur = 4;
    ctx.fillStyle = landInk;
    drawCurvedText(ctx, name, x, y, 360 + rand() * 140, 2.8, rand() > 0.5);
  }

  // 2. Mountain Range Label (find highest ridge cluster)
  let bestRidgeX = 0;
  let bestRidgeY = 0;
  let bestRidgeVal = 0;
  for (let j = 14; j < rows - 14; j += 6) {
    for (let i = 14; i < cols - 14; i += 6) {
      const k = j * cols + i;
      if (heights[k] > 0.62 && ridges[k] > bestRidgeVal) {
        bestRidgeVal = ridges[k];
        bestRidgeX = (i / cols) * W;
        bestRidgeY = (j / rows) * H;
      }
    }
  }
  if (bestRidgeVal > 0.45 && !collides(bestRidgeX, bestRidgeY, 44)) {
    placed.push({ x: bestRidgeX, y: bestRidgeY, r: 44 });
    const rName = RANGE_NAMES[Math.floor(rand() * RANGE_NAMES.length)];
    ctx.font = `italic 500 11.5px "Lora", Georgia, serif`;
    ctx.shadowColor = landHalo;
    ctx.shadowBlur = 3;
    ctx.fillStyle = landInk;
    drawCurvedText(ctx, rName, bestRidgeX, bestRidgeY - 12, 240, 1.4, false);
  }

  // 3. Open Sea / Ocean Labels (italic curved serif)
  ctx.shadowBlur = 0;
  ctx.fillStyle = seaInk;
  ctx.font = `italic 500 13px "Cormorant Garamond", Georgia, serif`;
  let seaCount = 0;
  for (let tries = 0; tries < 50 && seaCount < 2; tries++) {
    const sx = 0.14 + rand() * 0.72;
    const sy = 0.16 + rand() * 0.68;
    const k = Math.floor(sy * rows) * cols + Math.floor(sx * cols);
    if (heights[k] > -0.28) continue;
    const px = sx * W;
    const py = sy * H;
    if (collides(px, py, 95)) continue;
    placed.push({ x: px, y: py, r: 95 });
    const sName = SEA_NAMES[Math.floor(rand() * SEA_NAMES.length)].toUpperCase();
    drawCurvedText(ctx, sName, px, py, 420, 3.2, rand() > 0.5);
    seaCount++;
  }

  ctx.restore();
}
