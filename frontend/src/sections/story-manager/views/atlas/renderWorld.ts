import { color, dot, H, layer, mix, noise2D, path, random, W, type Point, type Scene } from "./engine";

function bump(x: number, y: number, cx: number, cy: number, rx: number, ry: number) {
  return Math.exp(-(((x - cx) / rx) ** 2 + ((y - cy) / ry) ** 2));
}

export function renderWorld(scene: Scene) {
  const { ctx, palette: p, layers, features, seed, preview } = scene;
  const noise = noise2D(seed);
  const rand = random(seed);
  const cols = preview ? 240 : 520, rows = Math.round(cols * H / W);
  const count = cols * rows;
  const heights = new Float32Array(count);
  const realms = new Uint8Array(count);
  const drift = rand() * 0.14 - 0.07;
  const sites: Point[] = [[.27,.39], [.48,.27], [.57,.50], [.39,.67], [.77,.64], [.28,.58]]
    .map(([x,y]) => [x + rand() * .08 - .04, y + rand() * .10 - .05]);
  const tints = [p.green, p.gold, p.ember, p.rose, p.water, p.muted];
  for (let j = 0; j < rows; j++) for (let i = 0; i < cols; i++) {
    const x = i / cols, y = j / rows, k = j * cols + i;
    const nx = x + noise(x * 4 + 9, y * 4) * .13, ny = y + noise(x * 4, y * 4 + 9) * .14;
    const land = Math.max(bump(nx, ny, .43 + drift, .48, .34, .41),
      .72 * bump(nx, ny, .77, .64 + drift, .14, .20), .57 * bump(nx, ny, .22, .72, .16, .16));
    const bay = .38 * bump(nx, ny, .62, .66, .13, .10);
    const ridges = 1 - Math.abs(noise(nx * 9 + 2, ny * 9 + 3, 4));
    heights[k] = land - bay - .48 + noise(nx * 7, ny * 7) * .54 + land * ridges * .18;
    const u = x + noise(x * 10, y * 10, 3) * .08, v = y + noise(x * 10 + 8, y * 10, 3) * .08;
    let nearest = Infinity;
    sites.forEach(([sx, sy], index) => {
      const d = (u - sx) ** 2 + (v - sy) ** 2;
      if (d < nearest) { nearest = d; realms[k] = index; }
    });
  }

  const raster = document.createElement("canvas");
  raster.width = cols;
  raster.height = rows;
  const rc = raster.getContext("2d");
  if (!rc) throw new Error("Atlas terrain canvas unavailable");
  const img = rc.createImageData(cols, rows);
  const opacity = (id: "terrain" | "water" | "grid" | "realms") => layers[id].visible ? layers[id].opacity : 0;
  const base = opacity("terrain");
  const water = opacity("water");
  const contours = features.contours ? (layers.grid.visible ? layers.grid.opacity : 1) : 0;
  const political = features.borders ? opacity("realms") : 0;
  const deep = mix(p.ground, p.water, .18), midSea = mix(p.ground, p.water, .42), shallows = mix(p.ground, p.water, .68);
  const coastal = mix(p.paper, p.green, .22), loam = mix(p.paper, p.green, .34), upland = mix(p.paper, p.gold, .44), peak = mix(p.ink, p.paper, .26);
  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = Math.floor(k / cols);
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;
    const band = sea ? .052 : .064;
    const contour = Math.floor(h / band) !== Math.floor(heights[left] / band) || Math.floor(h / band) !== Math.floor(heights[top] / band);
    // Directional NW hillshading using central differences for crisp ridge relief
    const dx = heights[right] - heights[left];
    const dy = heights[bottom] - heights[top];
    const shade = Math.max(-.32, Math.min(.32, (-dx * 0.72 - dy * 0.72) * (preview ? 8 : 16)));
    let rgb = sea
      ? (() => {
          const depth = Math.min(1, -h / 0.42);
          const seaTone = depth < 0.35
            ? mix(shallows, midSea, depth / 0.35)
            : mix(midSea, deep, (depth - 0.35) / 0.65);
          return mix(p.ground, seaTone, water);
        })()
      : (() => {
          const landTone = h < .09
            ? mix(coastal, loam, h / .09)
            : h < .36
              ? mix(loam, upland, (h - .09) / .27)
              : mix(upland, peak, Math.min(1, (h - .36) * 2.2));
          return mix(p.ground, landTone, base);
        })();
    if (!sea && base) rgb = mix(rgb, shade < 0 ? p.ground : p.ink, Math.abs(shade) * base);
    if (contour && contours) rgb = mix(rgb, sea ? p.water : p.muted, (sea ? .22 * water : .31) * contours);
    const shoreline = !sea && (heights[left] < 0 || heights[top] < 0 || heights[right] < 0 || heights[bottom] < 0);
    if (shoreline) rgb = mix(rgb, p.ink, .44 * base);
    if (!sea && political) {
      const r = realms[k];
      const border = (heights[left] >= 0 && realms[left] !== r) || (heights[top] >= 0 && realms[top] !== r);
      rgb = mix(rgb, tints[r], (border ? .95 : .19) * political);
    }
    img.data.set([rgb[0], rgb[1], rgb[2], 255], k * 4);
  }
  rc.putImageData(img, 0, 0);
  ctx.drawImage(raster, 0, 0, W, H);

  const index = (x: number, y: number) => Math.min(rows - 1, Math.floor(y * rows / H)) * cols + Math.min(cols - 1, Math.floor(x * cols / W));
  if (features.relief) {
    layer(scene, "terrain", () => {
      for (let n = 0; n < (preview ? 480 : 2450); n++) {
        const x = rand() * W, y = rand() * H, h = heights[index(x, y)];
        if (h > .49 && rand() < .44) {
          const size = 2 + rand() * (h * 8);
          path(ctx, [[x - size,y + size * .6], [x,y - size], [x + size,y + size * .6]], true);
          ctx.fillStyle = color(mix(p.ground, p.ink, .46), .67); ctx.fill();
          path(ctx, [[x - size,y + size * .6], [x,y - size], [x + 1,y + size * .2]]);
          ctx.strokeStyle = color(p.gold, .48); ctx.lineWidth = .8; ctx.stroke();
        } else if (h > .06 && h < .43 && noise(x / 74 + 14, y / 74) > .009) {
          ctx.fillStyle = color(mix(p.ground, p.green, .67), .62);
          for (let t = 0; t < 5; t++) dot(ctx, x + rand() * 9, y + rand() * 8, .7 + rand() * 1.8);
        }
      }
    });
  }

  if (features.rivers) {
    const riverRand = random(`${seed}:watershed`);
    layer(scene, "water", () => {
      for (let r = 0; r < 22; r++) {
        let i = index(W * (.22 + riverRand() * .43), H * (.21 + riverRand() * .53));
        if (heights[i] < .28) continue;
        const points: Point[] = [];
        const seen = new Set<number>();
        let reachedSea = false;
        for (let n = 0; n < 230; n++) {
          points.push([(i % cols) * W / cols, Math.floor(i / cols) * H / rows]);
          if (heights[i] < 0) { reachedSea = true; break; }
          seen.add(i);
          const next = [i - 1, i + 1, i - cols, i + cols, i - cols - 1, i - cols + 1, i + cols - 1, i + cols + 1]
            .filter((j) => j >= 0 && j < count && !seen.has(j))
            .reduce((best, j) => best < 0 || heights[j] < heights[best] ? j : best, -1);
          if (next < 0 || heights[next] - heights[i] > .012) break;
          i = next;
        }
        if (!reachedSea || points.length < 13) continue;
        path(ctx, points);
        ctx.lineJoin = "round";
        ctx.strokeStyle = color(p.water, .86); ctx.lineWidth = preview ? 2.4 : 1.5; ctx.stroke();
      }
    });
  }
}
