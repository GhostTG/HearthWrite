import { color, H, layer, mix, random, W, type Point, type RGB, type Scene } from "./engine";
import type { WorldStyle } from "./presets";
import { BIOME_COLORS, simulateWorld } from "./worldSim";

function drawRiverSpline(
  ctx: CanvasRenderingContext2D,
  pts: Point[],
  startWidth: number,
  endWidth: number,
  strokeStyle: string,
) {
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
    ctx.lineWidth = startWidth + (endWidth - startWidth) * Math.pow(t, 1.35);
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
  const cols = preview ? 280 : 960;
  const rows = Math.round((cols * H) / W);
  const sim = simulateWorld(seed, worldStyle, cols, rows, W, H);
  const { heights, ridges, biome, realms, seaDist, rivers } = sim;
  const count = cols * rows;
  const rand = random(`${seed}:${worldStyle}:art2`);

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
  const realmTints: RGB[] = [p.green, p.ember, p.water, p.rose, p.gold, p.muted];

  const abyssSea: RGB = [24, 38, 50];
  const deepSea: RGB = [34, 54, 70];
  const shelfSea: RGB = [54, 86, 102];
  const shallowGlow: RGB = [78, 118, 128];
  const coastInk: RGB = [26, 20, 16];
  const shadowInk: RGB = [22, 18, 15];
  const sunTint: RGB = [248, 240, 224];

  const ringScale = preview ? 0.35 : 1;

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    const grain = ((((col * 73856093) ^ (row * 19349663)) & 255) / 255 - 0.5) * 0.024;

    let rgb: RGB;
    if (sea) {
      const d = seaDist[k] / ringScale;
      const depth = Math.min(1, -h);
      let seaTone =
        d < 24
          ? mix(shallowGlow, shelfSea, d / 24)
          : mix(shelfSea, mix(deepSea, abyssSea, depth), Math.min(1, (d - 24) / 96));

      // 3 fine crisp cartographic coastal contour rings
      const onRing =
        (d >= 4.0 && d <= 5.0) ||
        (d >= 11.0 && d <= 11.9) ||
        (d >= 20.5 && d <= 21.3);
      if (onRing) {
        seaTone = mix(seaTone, sunTint, d < 8 ? 0.2 : d < 16 ? 0.12 : 0.06);
      }

      if (contours) {
        const band = 0.22;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) seaTone = mix(seaTone, sunTint, 0.09 * contours);
      }
      rgb = mix(p.ground, seaTone, water);
    } else {
      // Soft 5-point biome blend for painterly natural transitions
      const b0 = BIOME_COLORS[biome[k]] ?? BIOME_COLORS[6];
      const bL = heights[left] >= 0 ? (BIOME_COLORS[biome[left]] ?? b0) : b0;
      const bR = heights[right] >= 0 ? (BIOME_COLORS[biome[right]] ?? b0) : b0;
      const bT = heights[top] >= 0 ? (BIOME_COLORS[biome[top]] ?? b0) : b0;
      const bB = heights[bottom] >= 0 ? (BIOME_COLORS[biome[bottom]] ?? b0) : b0;
      let landTone: RGB = [
        b0[0] * 0.52 + (bL[0] + bR[0] + bT[0] + bB[0]) * 0.12,
        b0[1] * 0.52 + (bL[1] + bR[1] + bT[1] + bB[1]) * 0.12,
        b0[2] * 0.52 + (bL[2] + bR[2] + bT[2] + bB[2]) * 0.12,
      ];

      // Subtle sand-dune ripples in desert biome
      if (biome[k] === 9) {
        const dune = Math.sin(col * 0.34 + Math.sin(row * 0.11) * 3.2) * 0.04;
        landTone = mix(landTone, dune > 0 ? sunTint : shadowInk, Math.abs(dune));
      }

      // Snow caps ONLY on the very highest alpine crests (> 0.84)
      if (h > 0.84) {
        landTone = mix(landTone, sunTint, Math.min(0.68, (h - 0.84) * 4.2));
      }

      // Crisp directional NW topographic hillshading
      const dx = heights[right] - heights[left];
      const dy = heights[bottom] - heights[top];
      const shade = Math.max(-0.34, Math.min(0.26, (-dx * 0.72 - dy * 0.72) * (preview ? 8 : 22)));
      landTone = mix(landTone, shade < 0 ? shadowInk : sunTint, Math.abs(shade));
      landTone = mix(landTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain));

      if (contours) {
        const band = 0.2;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, shadowInk, 0.24 * contours);
      }

      // Crisp dark-ink coastline border
      const isCoast =
        heights[left] < 0 || heights[right] < 0 || heights[top] < 0 || heights[bottom] < 0;
      if (isCoast) {
        landTone = mix(landTone, coastInk, 0.8);
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        landTone = mix(landTone, realmTints[r], (border ? 0.88 : 0.18) * political);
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

  const idxOf = (x: number, y: number) =>
    Math.min(rows - 1, Math.max(0, Math.floor((y * rows) / H))) * cols +
    Math.min(cols - 1, Math.max(0, Math.floor((x * cols) / W)));

  // Opt-in Rivers: smooth tapering Catmull-Rom river systems
  if (features.rivers && rivers.length > 0) {
    layer(scene, "water", () => {
      const riverBank = color([26, 48, 60], 0.72);
      const riverBody = color([68, 114, 134], 0.92);
      for (const rv of rivers) {
        drawRiverSpline(ctx, rv.points, 1.3, 2.6 + rv.strength * 2.4, riverBank);
        drawRiverSpline(ctx, rv.points, 0.75, 1.6 + rv.strength * 1.7, riverBody);
      }
    });
  }

  // Opt-in Mountains & Forests: delicate, selective cartographic ridge crests & woodland groves
  if (features.relief) {
    layer(scene, "terrain", () => {
      const placedPeaks: { x: number; y: number; h: number }[] = [];
      const placedTrees: { x: number; y: number; pine: boolean; r: number }[] = [];
      const step = preview ? 26 : 18;

      for (let y = 18; y < H - 18; y += step) {
        for (let x = 18; x < W - 18; x += step) {
          const jx = x + (rand() - 0.5) * step * 0.8;
          const jy = y + (rand() - 0.5) * step * 0.8;
          const k = idxOf(jx, jy);
          const h = heights[k];
          const b = biome[k];

          // Strict alpine ridge placement: ONLY true narrow mountain spines (~6-8% of land!)
          if ((h > 0.76 || (ridges[k] > 0.52 && h > 0.58)) && !placedPeaks.some((o) => Math.hypot(o.x - jx, o.y - jy) < 16)) {
            placedPeaks.push({ x: jx, y: jy, h });
          } else if ((b === 3 || b === 4 || b === 5) && h > 0.05 && h < 0.52 && rand() < 0.45) {
            if (!placedTrees.some((o) => Math.hypot(o.x - jx, o.y - jy) < 12)) {
              placedTrees.push({ x: jx, y: jy, pine: b === 3, r: 2.5 + rand() * 1.8 });
            }
          }
        }
      }

      // Draw fine cartographic woodland groves
      for (const tr of placedTrees) {
        if (tr.pine) {
          ctx.fillStyle = color([38, 60, 44], 0.75);
          for (const [ox, oy, sc] of [[-2.6, 1.4, 0.82], [2.5, 1.1, 0.86], [0, 0, 1]]) {
            const s = tr.r * 1.35 * sc;
            ctx.beginPath();
            ctx.moveTo(tr.x + ox, tr.y + oy - s);
            ctx.lineTo(tr.x + ox + s * 0.5, tr.y + oy + s * 0.55);
            ctx.lineTo(tr.x + ox - s * 0.5, tr.y + oy + s * 0.55);
            ctx.closePath();
            ctx.fill();
          }
        } else {
          ctx.fillStyle = color([22, 32, 22], 0.28);
          ctx.beginPath();
          ctx.arc(tr.x + 1.1, tr.y + 1.3, tr.r * 1.1, 0, Math.PI * 2);
          ctx.fill();
          ctx.fillStyle = color([64, 98, 58], 0.65);
          ctx.beginPath();
          ctx.arc(tr.x, tr.y, tr.r, 0, Math.PI * 2);
          ctx.arc(tr.x - tr.r * 0.62, tr.y + tr.r * 0.22, tr.r * 0.72, 0, Math.PI * 2);
          ctx.arc(tr.x + tr.r * 0.6, tr.y + tr.r * 0.16, tr.r * 0.7, 0, Math.PI * 2);
          ctx.fill();
          ctx.strokeStyle = color([28, 40, 26], 0.34);
          ctx.lineWidth = 0.55;
          ctx.stroke();
        }
      }

      // Delicate, hand-inked cartographic mountain crests (subtle shaded hachures, NOT giant stamped cones!)
      for (const pk of placedPeaks) {
        const s = 5 + (pk.h - 0.58) * 14;
        const lean = (rand() - 0.5) * s * 0.35;
        const leftFoot: Point = [pk.x - s * 1.45, pk.y + s * 0.42];
        const crest: Point = [pk.x + lean, pk.y - s * 0.68];
        const rightFoot: Point = [pk.x + s * 1.48, pk.y + s * 0.45];
        const spineFoot: Point = [pk.x + s * 0.18, pk.y + s * 0.44];

        // Soft east shadow wash
        ctx.beginPath();
        ctx.moveTo(crest[0], crest[1]);
        ctx.quadraticCurveTo(pk.x + s * 0.55, pk.y - s * 0.05, rightFoot[0], rightFoot[1]);
        ctx.lineTo(spineFoot[0], spineFoot[1]);
        ctx.closePath();
        ctx.fillStyle = color([38, 32, 28], 0.42);
        ctx.fill();

        // Crisp delicate ink ridge line + subtle snow-lit west stroke
        ctx.beginPath();
        ctx.moveTo(leftFoot[0], leftFoot[1]);
        ctx.quadraticCurveTo(pk.x - s * 0.48, pk.y - s * 0.12, crest[0], crest[1]);
        ctx.quadraticCurveTo(pk.x + s * 0.55, pk.y - s * 0.05, rightFoot[0], rightFoot[1]);
        ctx.strokeStyle = color([28, 22, 18], 0.62);
        ctx.lineWidth = 0.9;
        ctx.stroke();

        ctx.beginPath();
        ctx.moveTo(crest[0], crest[1]);
        ctx.quadraticCurveTo(pk.x + lean * 0.5 + s * 0.12, pk.y + s * 0.08, spineFoot[0], spineFoot[1]);
        ctx.strokeStyle = color([28, 22, 18], 0.45);
        ctx.lineWidth = 0.7;
        ctx.stroke();
      }
    });
  }
}
