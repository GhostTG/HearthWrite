import { color, H, layer, mix, noise2D, random, W, type Point, type Scene } from "./engine";
import type { WorldStyle } from "./presets";

type WorldField = {
  cols: number;
  rows: number;
  heights: Float32Array;
  moisture: Float32Array;
  realms: Uint8Array;
  seaDist: Float32Array;
};

const FIELD_CACHE = new Map<string, WorldField>();
const MAX_CACHE = 8;

function lobe(x: number, y: number, cx: number, cy: number, rx: number, ry: number, angle = 0) {
  const dx = x - cx;
  const dy = y - cy;
  const ca = Math.cos(angle);
  const sa = Math.sin(angle);
  const u = (dx * ca + dy * sa) / rx;
  const v = (-dx * sa + dy * ca) / ry;
  return Math.exp(-(u * u + v * v));
}

function buildMask(style: WorldStyle, rand: () => number): (x: number, y: number) => number {
  if (style === "single") {
    const cx = 0.48 + (rand() - 0.5) * 0.12;
    const cy = 0.5 + (rand() - 0.5) * 0.1;
    const rot = (rand() - 0.5) * 0.9;
    const subX = cx + (rand() > 0.5 ? 0.24 : -0.24);
    const subY = cy + (rand() - 0.5) * 0.28;
    const bayX = cx + (rand() - 0.5) * 0.26;
    const bayY = cy + (rand() - 0.5) * 0.24;
    return (x, y) =>
      Math.max(
        lobe(x, y, cx, cy, 0.31, 0.34, rot),
        0.72 * lobe(x, y, subX, subY, 0.17, 0.2, -rot * 0.6),
      ) - 0.42 * lobe(x, y, bayX, bayY, 0.11, 0.12) - 0.44;
  }

  if (style === "archipelago") {
    const count = 9 + Math.floor(rand() * 5);
    const islands = Array.from({ length: count }, (_, idx) => {
      const t = idx / Math.max(1, count - 1);
      const arcX = 0.14 + t * 0.72 + (rand() - 0.5) * 0.18;
      const arcY = 0.24 + Math.sin(t * Math.PI * 1.4 + rand() * 1.2) * 0.26 + 0.25 + (rand() - 0.5) * 0.2;
      const r = idx % 3 === 0 ? 0.085 + rand() * 0.045 : 0.045 + rand() * 0.035;
      return { cx: Math.max(0.1, Math.min(0.9, arcX)), cy: Math.max(0.14, Math.min(0.86, arcY)), rx: r, ry: r * (0.75 + rand() * 0.5), a: rand() * Math.PI };
    });
    return (x, y) => {
      let best = 0;
      for (const isl of islands) {
        const v = lobe(x, y, isl.cx, isl.cy, isl.rx, isl.ry, isl.a);
        if (v > best) best = v;
      }
      return best - 0.46;
    };
  }

  if (style === "inland_sea") {
    const cx = 0.5 + (rand() - 0.5) * 0.08;
    const cy = 0.5 + (rand() - 0.5) * 0.08;
    const gapAngle = rand() * Math.PI * 2;
    const gapX = cx + Math.cos(gapAngle) * 0.34;
    const gapY = cy + Math.sin(gapAngle) * 0.3;
    return (x, y) => {
      const outer = lobe(x, y, cx, cy, 0.44, 0.42);
      const innerSea = 0.92 * lobe(x, y, cx, cy, 0.21, 0.19);
      const strait = 0.58 * lobe(x, y, gapX, gapY, 0.1, 0.1);
      return outer - innerSea - strait - 0.24;
    };
  }

  if (style === "coast") {
    const side = Math.floor(rand() * 4);
    const penA = 0.28 + rand() * 0.44;
    const penB = 0.28 + rand() * 0.44;
    return (x, y) => {
      const base =
        side === 0 ? (0.58 - x) * 1.15
          : side === 1 ? (x - 0.42) * 1.15
            : side === 2 ? (0.56 - y) * 1.15
              : (y - 0.44) * 1.15;
      const cape =
        side < 2
          ? 0.45 * lobe(x, y, side === 0 ? 0.58 : 0.42, penA, 0.18, 0.14)
          : 0.45 * lobe(x, y, penB, side === 2 ? 0.56 : 0.44, 0.16, 0.18);
      const isle =
        side < 2
          ? 0.62 * lobe(x, y, side === 0 ? 0.78 : 0.22, 1 - penA, 0.09, 0.1)
          : 0.62 * lobe(x, y, 1 - penB, side === 2 ? 0.78 : 0.22, 0.1, 0.09);
      return Math.max(base + cape, isle - 0.44) - 0.06;
    };
  }

  // Default: "continents" — 2 to 3 genuinely distinct continents separated by ocean channels
  const numContinents = rand() > 0.45 ? 3 : 2;
  const plates =
    numContinents === 2
      ? [
          { cx: 0.26 + (rand() - 0.5) * 0.08, cy: 0.44 + (rand() - 0.5) * 0.18, rx: 0.21 + rand() * 0.04, ry: 0.28 + rand() * 0.06, a: (rand() - 0.5) * 0.8 },
          { cx: 0.73 + (rand() - 0.5) * 0.08, cy: 0.54 + (rand() - 0.5) * 0.18, rx: 0.2 + rand() * 0.05, ry: 0.27 + rand() * 0.06, a: (rand() - 0.5) * 0.8 },
        ]
      : [
          { cx: 0.22 + (rand() - 0.5) * 0.06, cy: 0.36 + (rand() - 0.5) * 0.12, rx: 0.17 + rand() * 0.03, ry: 0.21 + rand() * 0.04, a: (rand() - 0.5) * 0.9 },
          { cx: 0.54 + (rand() - 0.5) * 0.08, cy: 0.68 + (rand() - 0.5) * 0.08, rx: 0.18 + rand() * 0.03, ry: 0.17 + rand() * 0.04, a: (rand() - 0.5) * 0.9 },
          { cx: 0.78 + (rand() - 0.5) * 0.06, cy: 0.32 + (rand() - 0.5) * 0.1, rx: 0.16 + rand() * 0.03, ry: 0.2 + rand() * 0.04, a: (rand() - 0.5) * 0.9 },
        ];
  const minor = Array.from({ length: 3 }, () => ({
    cx: 0.18 + rand() * 0.64,
    cy: 0.18 + rand() * 0.64,
    rx: 0.055 + rand() * 0.03,
    ry: 0.055 + rand() * 0.03,
    a: rand() * Math.PI,
  }));
  return (x, y) => {
    let best = 0;
    for (const pl of plates) {
      const v = lobe(x, y, pl.cx, pl.cy, pl.rx, pl.ry, pl.a);
      if (v > best) best = v;
    }
    for (const isl of minor) {
      const v = 0.75 * lobe(x, y, isl.cx, isl.cy, isl.rx, isl.ry, isl.a);
      if (v > best) best = v;
    }
    return best - 0.44;
  };
}

function getWorldField(seed: string, style: WorldStyle, cols: number, rows: number): WorldField {
  const key = `${seed}:${style}:${cols}x${rows}`;
  const cached = FIELD_CACHE.get(key);
  if (cached) return cached;

  const noise = noise2D(`${seed}:${style}`);
  const ridgeNoise = noise2D(`${seed}:ridge`);
  const moistNoise = noise2D(`${seed}:moist`);
  const rand = random(`${seed}:${style}`);
  const mask = buildMask(style, rand);
  const count = cols * rows;
  const heights = new Float32Array(count);
  const moisture = new Float32Array(count);
  const realms = new Uint8Array(count);
  const seaDist = new Float32Array(count);

  const sites: Point[] = Array.from({ length: 6 }, (_, i) => [
    0.16 + ((i % 3) * 0.34) + (rand() - 0.5) * 0.12,
    0.26 + (Math.floor(i / 3) * 0.46) + (rand() - 0.5) * 0.12,
  ]);

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Multi-scale domain warp for natural fractured coastlines & fjords
      const wx = noise(x * 3.8 + 7.3, y * 3.8 + 2.1, 3) * 0.12;
      const wy = noise(x * 3.8 + 2.9, y * 3.8 + 8.4, 3) * 0.12;
      const nx = x + wx;
      const ny = y + wy;

      const macro = mask(nx, ny);
      const fbm = noise(nx * 7.2, ny * 7.2, 4) * 0.34 + noise(nx * 19 + 3.1, ny * 19 + 5.7, 2) * 0.085;
      // Sharp tectonic ridge spines (only inland where macro > 0)
      const r1 = 1 - Math.abs(ridgeNoise(nx * 6.4 + 1.2, ny * 6.4 + 4.8, 3));
      const spine = Math.pow(Math.max(0, r1 - 0.35) / 0.65, 2.2) * Math.max(0, macro + 0.15) * 0.62;

      const edgeX = Math.min(x, 1 - x) / 0.045;
      const edgeY = Math.min(y, 1 - y) / 0.045;
      const frame = style === "coast" ? 1 : Math.min(1, Math.min(edgeX, edgeY));
      const h = (macro + fbm + spine) * frame - (1 - frame) * 0.4;
      heights[k] = h;
      moisture[k] = 0.5 + moistNoise(x * 4.8 + 5.1, y * 4.8 + 1.9, 3) * 0.65;

      // Realm Voronoi
      const u = x + wx * 0.4;
      const v = y + wy * 0.4;
      let nearest = Infinity;
      let best = 0;
      for (let r = 0; r < sites.length; r++) {
        const d = (u - sites[r][0]) ** 2 + (v - sites[r][1]) ** 2;
        if (d < nearest) { nearest = d; best = r; }
      }
      realms[k] = best;
    }
  }

  // Fast 2-pass Chamfer distance from land into sea for crisp cartographic coastal contour rings
  const INF = 9999;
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

  const field: WorldField = { cols, rows, heights, moisture, realms, seaDist };
  if (FIELD_CACHE.size >= MAX_CACHE) {
    const oldest = FIELD_CACHE.keys().next().value;
    if (oldest) FIELD_CACHE.delete(oldest);
  }
  FIELD_CACHE.set(key, field);
  return field;
}

function drawSmoothSpline(ctx: CanvasRenderingContext2D, pts: Point[], startWidth: number, endWidth: number, strokeStyle: string) {
  if (pts.length < 2) return;
  ctx.strokeStyle = strokeStyle;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";
  const segs = pts.length - 1;
  for (let i = 0; i < segs; i++) {
    const p0 = pts[Math.max(0, i - 1)];
    const p1 = pts[i];
    const p2 = pts[i + 1];
    const p3 = pts[Math.min(segs, i + 2)];
    const t = i / segs;
    ctx.lineWidth = startWidth + (endWidth - startWidth) * Math.pow(t, 1.3);
    ctx.beginPath();
    ctx.moveTo(p1[0], p1[1]);
    const cp1x = p1[0] + (p2[0] - p0[0]) / 6;
    const cp1y = p1[1] + (p2[1] - p0[1]) / 6;
    const cp2x = p2[0] - (p3[0] - p1[0]) / 6;
    const cp2y = p2[1] - (p3[1] - p1[1]) / 6;
    ctx.bezierCurveTo(cp1x, cp1y, cp2x, cp2y, p2[0], p2[1]);
    ctx.stroke();
  }
}

export function renderWorld(scene: Scene) {
  const { ctx, palette: p, layers, features, seed, style, preview } = scene;
  const worldStyle = (style || "continents") as WorldStyle;
  const cols = preview ? 260 : 720;
  const rows = Math.round((cols * H) / W);
  const { heights, moisture, realms, seaDist } = getWorldField(seed, worldStyle, cols, rows);
  const count = cols * rows;
  const rand = random(`${seed}:${worldStyle}:decor`);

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
  const political = features.borders ? opacity("realms") : 0;
  const tints = [p.green, p.ember, p.water, p.rose, p.gold, p.muted];

  // Crisp illustrated-atlas palette: deep slate-ocean with fine coastal waterlines, warm parchment/loam land
  const deepSea = mix(p.ground, p.water, 0.14);
  const shelfSea = mix(p.ground, p.water, 0.28);
  const coastalRing = mix(p.ground, p.water, 0.46);
  const coastInk = mix(p.ground, p.ink, 0.56);

  const plainWarm = mix(p.paper, p.muted, 0.14);
  const plainVerdant = mix(p.paper, p.green, 0.22);
  const foothill = mix(p.paper, p.muted, 0.34);
  const highland = mix(p.paper, p.ember, 0.2);
  const ridgeInk = mix(p.muted, p.ink, 0.28);

  const ringScale = preview ? 0.45 : 1;

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    // Subtle fine paper grain so flat areas feel like illustrated parchment, never plastic blur
    const grain = ((((col * 73856093) ^ (row * 19349663)) & 255) / 255 - 0.5) * 0.035;

    let rgb: [number, number, number];
    if (sea) {
      const d = seaDist[k] / ringScale;
      const shelfMix = Math.max(0, 1 - d / 36);
      let seaTone = mix(deepSea, shelfSea, shelfMix * 0.85);
      // 3 crisp classic cartography coastal ripple lines hugging the shore
      const onRipple =
        (d >= 3.2 && d <= 4.3) ||
        (d >= 8.2 && d <= 9.1) ||
        (d >= 15.0 && d <= 15.8);
      if (onRipple) seaTone = mix(seaTone, coastalRing, d < 6 ? 0.72 : d < 12 ? 0.48 : 0.28);
      if (contours) {
        const band = 0.075;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) seaTone = mix(seaTone, p.water, 0.24 * contours);
      }
      rgb = mix(p.ground, seaTone, water);
    } else {
      const m = Math.max(0, Math.min(1, moisture[k]));
      const basePlain = mix(plainWarm, plainVerdant, m);
      // Crisp stepped hypsometric terraces + smooth blending
      let landTone =
        h < 0.16
          ? mix(basePlain, foothill, h / 0.16)
          : h < 0.34
            ? mix(foothill, highland, (h - 0.16) / 0.18)
            : mix(highland, ridgeInk, Math.min(1, (h - 0.34) / 0.32));

      // Crisp directional NW hillshading
      const dx = heights[right] - heights[left];
      const dy = heights[bottom] - heights[top];
      const shade = Math.max(-0.32, Math.min(0.24, (-dx * 0.75 - dy * 0.75) * (preview ? 10 : 24)));
      landTone = mix(landTone, shade < 0 ? p.ground : p.ink, Math.abs(shade));
      landTone = mix(landTone, grain > 0 ? p.ink : p.ground, Math.abs(grain));

      if (contours) {
        const band = 0.068;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, p.ground, 0.36 * contours);
      }

      // Crisp dark-ink coastline border
      const isCoast =
        heights[left] < 0 || heights[right] < 0 || heights[top] < 0 || heights[bottom] < 0;
      if (isCoast) {
        landTone = mix(landTone, coastInk, 0.82);
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        landTone = mix(landTone, tints[r], (border ? 0.88 : 0.16) * political);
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

  const index = (x: number, y: number) =>
    Math.min(rows - 1, Math.max(0, Math.floor((y * rows) / H))) * cols +
    Math.min(cols - 1, Math.max(0, Math.floor((x * cols) / W)));

  // Illustrated cartographic mountain ridges & woodland groves (NOT primitive triangles)
  if (features.relief) {
    layer(scene, "terrain", () => {
      // Sample high-elevation ridge points sorted north-to-south for proper painter's overlap
      const peaks: { x: number; y: number; h: number }[] = [];
      const groves: { x: number; y: number; r: number }[] = [];
      const step = preview ? 26 : 15;
      for (let y = 18; y < H - 18; y += step) {
        for (let x = 18; x < W - 18; x += step) {
          const jx = x + (rand() - 0.5) * step * 0.7;
          const jy = y + (rand() - 0.5) * step * 0.7;
          const k = index(jx, jy);
          const h = heights[k];
          if (h > 0.3) {
            peaks.push({ x: jx, y: jy, h });
          } else if (h > 0.04 && h < 0.2 && moisture[k] > 0.56 && rand() < 0.58) {
            groves.push({ x: jx, y: jy, r: 3.4 + rand() * 3.6 });
          }
        }
      }

      // Draw scalloped woodland clusters
      for (const g of groves) {
        ctx.fillStyle = color(mix(p.ground, p.green, 0.54), 0.52);
        ctx.beginPath();
        ctx.arc(g.x, g.y, g.r, 0, Math.PI * 2);
        ctx.arc(g.x - g.r * 0.65, g.y + g.r * 0.25, g.r * 0.75, 0, Math.PI * 2);
        ctx.arc(g.x + g.r * 0.65, g.y + g.r * 0.2, g.r * 0.72, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = color(p.ground, 0.35);
        ctx.lineWidth = 0.7;
        ctx.stroke();
      }

      // Draw hand-drawn curved mountain ridges with shaded east flanks & hachures
      for (const pk of peaks) {
        const s = 4.5 + (pk.h - 0.28) * 26;
        const asym = (rand() - 0.5) * s * 0.35;
        const leftFoot: Point = [pk.x - s * 1.25, pk.y + s * 0.52];
        const crest: Point = [pk.x + asym, pk.y - s * 0.85];
        const rightFoot: Point = [pk.x + s * 1.28, pk.y + s * 0.56];
        const ridgeMid: Point = [pk.x + asym * 0.6 + s * 0.14, pk.y + s * 0.12];
        const ridgeBase: Point = [pk.x + s * 0.22, pk.y + s * 0.54];

        // Lit west flank
        ctx.beginPath();
        ctx.moveTo(leftFoot[0], leftFoot[1]);
        ctx.quadraticCurveTo(pk.x - s * 0.42, pk.y - s * 0.18, crest[0], crest[1]);
        ctx.quadraticCurveTo(ridgeMid[0], ridgeMid[1], ridgeBase[0], ridgeBase[1]);
        ctx.closePath();
        ctx.fillStyle = color(mix(p.paper, p.muted, 0.28), 0.82);
        ctx.fill();

        // Shaded east flank
        ctx.beginPath();
        ctx.moveTo(crest[0], crest[1]);
        ctx.quadraticCurveTo(pk.x + s * 0.55, pk.y - s * 0.08, rightFoot[0], rightFoot[1]);
        ctx.lineTo(ridgeBase[0], ridgeBase[1]);
        ctx.quadraticCurveTo(ridgeMid[0], ridgeMid[1], crest[0], crest[1]);
        ctx.closePath();
        ctx.fillStyle = color(mix(p.ground, p.ink, 0.32), 0.72);
        ctx.fill();

        // Crisp ink ridge outline + center spine
        ctx.beginPath();
        ctx.moveTo(leftFoot[0], leftFoot[1]);
        ctx.quadraticCurveTo(pk.x - s * 0.42, pk.y - s * 0.18, crest[0], crest[1]);
        ctx.quadraticCurveTo(pk.x + s * 0.55, pk.y - s * 0.08, rightFoot[0], rightFoot[1]);
        ctx.strokeStyle = color(p.ink, 0.48);
        ctx.lineWidth = 0.85;
        ctx.stroke();

        ctx.beginPath();
        ctx.moveTo(crest[0], crest[1]);
        ctx.quadraticCurveTo(ridgeMid[0], ridgeMid[1], ridgeBase[0], ridgeBase[1]);
        ctx.strokeStyle = color(p.ground, 0.52);
        ctx.lineWidth = 0.75;
        ctx.stroke();
      }
    });
  }

  // Smooth meandering spline rivers from highlands to sea
  if (features.rivers) {
    const riverRand = random(`${seed}:${worldStyle}:rivers`);
    layer(scene, "water", () => {
      const riverColor = color(mix(p.water, p.paper, 0.18), 0.85);
      for (let r = 0; r < 20; r++) {
        let cx = W * (0.12 + riverRand() * 0.76);
        let cy = H * (0.12 + riverRand() * 0.76);
        if (heights[index(cx, cy)] < 0.24) continue;

        const raw: Point[] = [[cx, cy]];
        let vx = 0;
        let vy = 0;
        let reachedSea = false;
        const stepPx = 6.5;

        for (let step = 0; step < 120; step++) {
          const k = index(cx, cy);
          if (heights[k] < 0) {
            reachedSea = true;
            break;
          }
          const col = k % cols;
          const row = (k / cols) | 0;
          if (col <= 1 || col >= cols - 2 || row <= 1 || row >= rows - 2) break;

          // Continuous steepest-descent gradient + momentum + gentle meander perpendicular
          const gx = heights[k + 1] - heights[k - 1];
          const gy = heights[k + cols] - heights[k - cols];
          const glen = Math.hypot(gx, gy) || 1;
          const dx = -gx / glen;
          const dy = -gy / glen;
          const meander = Math.sin(step * 0.55 + r * 2.1) * 0.28;
          vx = vx * 0.52 + (dx - dy * meander) * 0.48;
          vy = vy * 0.52 + (dy + dx * meander) * 0.48;
          const vlen = Math.hypot(vx, vy) || 1;
          cx += (vx / vlen) * stepPx;
          cy += (vy / vlen) * stepPx;
          if (cx < 4 || cx > W - 4 || cy < 4 || cy > H - 4) break;
          raw.push([cx, cy]);
        }

        if (!reachedSea || raw.length < 7) continue;
        // Subsample every 2nd point for smooth natural river curves
        const smooth = raw.filter((_, idx) => idx === 0 || idx === raw.length - 1 || idx % 2 === 0);
        drawSmoothSpline(ctx, smooth, preview ? 1.1 : 0.8, preview ? 3.2 : 2.8, riverColor);
      }
    });
  }
}
