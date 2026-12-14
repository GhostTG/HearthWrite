import { color, dot, H, layer, mix, noise2D, path, random, W, type Point, type Scene } from "./engine";

type WorldField = {
  cols: number;
  rows: number;
  heights: Float32Array;
  moisture: Float32Array;
  realms: Uint8Array;
};

const FIELD_CACHE = new Map<string, WorldField>();
const MAX_CACHE = 6;

function bump(x: number, y: number, cx: number, cy: number, rx: number, ry: number) {
  const dx = (x - cx) / rx;
  const dy = (y - cy) / ry;
  return Math.exp(-(dx * dx + dy * dy));
}

function getWorldField(seed: string, cols: number, rows: number): WorldField {
  const key = `${seed}:${cols}x${rows}`;
  const cached = FIELD_CACHE.get(key);
  if (cached) return cached;

  const noise = noise2D(seed);
  const moistureNoise = noise2D(`${seed}:moist`);
  const rand = random(seed);
  const count = cols * rows;
  const heights = new Float32Array(count);
  const moisture = new Float32Array(count);
  const realms = new Uint8Array(count);

  const driftX = rand() * 0.14 - 0.07;
  const driftY = rand() * 0.1 - 0.05;
  const sites: Point[] = [
    [0.26, 0.37],
    [0.49, 0.27],
    [0.58, 0.52],
    [0.39, 0.67],
    [0.77, 0.62],
    [0.25, 0.6],
  ].map(([x, y]) => [x + rand() * 0.08 - 0.04, y + rand() * 0.09 - 0.04]);

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Domain warp for organic peninsulas, fjords, and bays
      const wx = noise(x * 3.4 + 9.1, y * 3.4 + 1.7, 3) * 0.13;
      const wy = noise(x * 3.4 + 1.3, y * 3.4 + 8.7, 3) * 0.14;
      const nx = x + wx;
      const ny = y + wy;

      // Multi-lobe landmass + archipelago islands + coastal bay
      const mainLand = Math.max(
        bump(nx, ny, 0.44 + driftX, 0.48 + driftY, 0.32, 0.37),
        0.78 * bump(nx, ny, 0.62 + driftX * 0.6, 0.43 - driftY, 0.21, 0.24),
        0.66 * bump(nx, ny, 0.24 - driftX * 0.4, 0.66 + driftY, 0.15, 0.15),
        0.62 * bump(nx, ny, 0.78, 0.64 + driftY, 0.13, 0.17),
      );
      const bay = 0.42 * bump(nx, ny, 0.59, 0.67, 0.13, 0.11);
      const baseNoise = noise(nx * 6.5, ny * 6.5, 4) * 0.46;
      const fineDetail = noise(nx * 16 + 4.2, ny * 16 + 3.1, 2) * 0.11;
      // Ridged multifractal spine for realistic mountain ranges (not a central white blob)
      const ridgeRaw = 1 - Math.abs(noise(nx * 8.2 + 2.4, ny * 8.2 + 5.1, 3));
      const ridge = ridgeRaw * ridgeRaw * Math.max(0, mainLand - 0.38) * 0.42;

      // Soft edge falloff so continents never clip awkwardly at the canvas frame
      const edgeX = Math.min(x, 1 - x) / 0.08;
      const edgeY = Math.min(y, 1 - y) / 0.08;
      const edgeFade = Math.min(1, Math.min(edgeX, edgeY));
      const rawH = mainLand - bay - 0.47 + baseNoise + fineDetail + ridge;
      heights[k] = rawH * edgeFade - (1 - edgeFade) * 0.35;

      moisture[k] = 0.5 + moistureNoise(x * 5.2 + 3.7, y * 5.2 + 7.1, 3) * 0.65;

      // Voronoi realms with slight domain perturbation
      const u = x + wx * 0.45;
      const v = y + wy * 0.45;
      let nearest = Infinity;
      let best = 0;
      for (let r = 0; r < sites.length; r++) {
        const dx = u - sites[r][0];
        const dy = v - sites[r][1];
        const d = dx * dx + dy * dy;
        if (d < nearest) {
          nearest = d;
          best = r;
        }
      }
      realms[k] = best;
    }
  }

  const field: WorldField = { cols, rows, heights, moisture, realms };
  if (FIELD_CACHE.size >= MAX_CACHE) {
    const oldest = FIELD_CACHE.keys().next().value;
    if (oldest) FIELD_CACHE.delete(oldest);
  }
  FIELD_CACHE.set(key, field);
  return field;
}

export function renderWorld(scene: Scene) {
  const { ctx, palette: p, layers, features, seed, preview } = scene;
  const cols = preview ? 240 : 680;
  const rows = Math.round((cols * H) / W);
  const { heights, moisture, realms } = getWorldField(seed, cols, rows);
  const count = cols * rows;
  const rand = random(`${seed}:decor`);
  const noise = noise2D(`${seed}:decor`);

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

  // Restrained cartographic hypsometric palette (grounded walnut-clay tones, no washed-out white blob)
  const deepSea = mix(p.ground, p.water, 0.16);
  const midSea = mix(p.ground, p.water, 0.34);
  const shelfSea = mix(p.ground, p.water, 0.56);
  const shoreGlow = mix(p.ground, p.water, 0.72);

  const lowlandDry = mix(p.paper, p.muted, 0.22);
  const lowlandLush = mix(p.paper, p.green, 0.32);
  const midland = mix(p.paper, p.muted, 0.38);
  const highland = mix(p.paper, p.ember, 0.24);
  const ridgeStone = mix(p.muted, p.ink, 0.32);
  const coastInk = mix(p.ground, p.ink, 0.42);

  const shadeGain = preview ? 9 : 22;

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    let rgb: [number, number, number];
    if (sea) {
      const depth = Math.min(1, -h / 0.38);
      let seaTone =
        depth < 0.08
          ? mix(shoreGlow, shelfSea, depth / 0.08)
          : depth < 0.34
            ? mix(shelfSea, midSea, (depth - 0.08) / 0.26)
            : mix(midSea, deepSea, (depth - 0.34) / 0.66);
      if (contours) {
        const band = 0.06;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) seaTone = mix(seaTone, p.water, 0.22 * contours);
      }
      rgb = mix(p.ground, seaTone, water);
    } else {
      const m = Math.max(0, Math.min(1, moisture[k]));
      const valley = mix(lowlandDry, lowlandLush, m);
      let landTone =
        h < 0.14
          ? mix(valley, midland, h / 0.14)
          : h < 0.34
            ? mix(midland, highland, (h - 0.14) / 0.2)
            : mix(highland, ridgeStone, Math.min(1, (h - 0.34) / 0.34));

      // Directional NW hillshading (normalized central difference)
      const dx = heights[right] - heights[left];
      const dy = heights[bottom] - heights[top];
      const shade = Math.max(-0.34, Math.min(0.28, (-dx * 0.72 - dy * 0.72) * shadeGain));
      landTone = mix(landTone, shade < 0 ? p.ground : p.ink, Math.abs(shade));

      if (contours) {
        const band = 0.07;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, p.ground, 0.34 * contours);
      }

      // Crisp coastal outline via smooth distance-to-zero blend
      const nearSea =
        heights[left] < 0 || heights[right] < 0 || heights[top] < 0 || heights[bottom] < 0;
      if (nearSea) {
        const coastBlend = Math.max(0.25, Math.min(0.75, 1 - h * 18));
        landTone = mix(landTone, coastInk, coastBlend);
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        landTone = mix(landTone, tints[r], (border ? 0.85 : 0.16) * political);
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

  if (features.relief) {
    layer(scene, "terrain", () => {
      const tries = preview ? 420 : 1800;
      for (let n = 0; n < tries; n++) {
        const x = rand() * W;
        const y = rand() * H;
        const h = heights[index(x, y)];
        if (h > 0.34 && rand() < 0.42) {
          const size = 2.6 + rand() * (h * 9.5);
          // Shaded east face + lit west ridge line
          path(ctx, [
            [x, y - size],
            [x + size * 0.9, y + size * 0.55],
            [x + size * 0.08, y + size * 0.55],
          ], true);
          ctx.fillStyle = color(p.ground, 0.52);
          ctx.fill();
          path(ctx, [
            [x - size * 0.95, y + size * 0.55],
            [x, y - size],
            [x + size * 0.9, y + size * 0.55],
          ]);
          ctx.strokeStyle = color(p.ink, 0.42);
          ctx.lineWidth = 0.85;
          ctx.stroke();
        } else if (h > 0.05 && h < 0.28 && noise(x / 68 + 11, y / 68, 2) > 0.04) {
          ctx.fillStyle = color(mix(p.ground, p.green, 0.62), 0.55);
          for (let t = 0; t < 4; t++) {
            dot(ctx, x + (rand() - 0.5) * 9, y + (rand() - 0.5) * 7, 0.9 + rand() * 1.5);
          }
        }
      }
    });
  }

  if (features.rivers) {
    const riverRand = random(`${seed}:watershed`);
    layer(scene, "water", () => {
      for (let r = 0; r < 18; r++) {
        let i = index(W * (0.2 + riverRand() * 0.55), H * (0.18 + riverRand() * 0.56));
        if (heights[i] < 0.24) continue;
        const points: Point[] = [];
        const seen = new Set<number>();
        let reachedSea = false;
        for (let n = 0; n < 260; n++) {
          points.push([((i % cols) * W) / cols, (Math.floor(i / cols) * H) / rows]);
          if (heights[i] < 0) {
            reachedSea = true;
            break;
          }
          seen.add(i);
          const next = [
            i - 1, i + 1, i - cols, i + cols,
            i - cols - 1, i - cols + 1, i + cols - 1, i + cols + 1,
          ]
            .filter((j) => j >= 0 && j < count && !seen.has(j))
            .reduce((best, j) => (best < 0 || heights[j] < heights[best] ? j : best), -1);
          if (next < 0 || heights[next] - heights[i] > 0.01) break;
          i = next;
        }
        if (!reachedSea || points.length < 14) continue;
        path(ctx, points);
        ctx.lineJoin = "round";
        ctx.lineCap = "round";
        ctx.strokeStyle = color(p.water, 0.78);
        ctx.lineWidth = preview ? 2.1 : 1.4;
        ctx.stroke();
      }
    });
  }
}
