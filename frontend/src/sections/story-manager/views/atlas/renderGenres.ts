import { color, dot, H, layer, mix, noise2D, path, random, W, type Point, type RGB, type Scene } from "./engine";

function makeRaster(cols: number, rows: number) {
  const c = document.createElement("canvas");
  c.width = cols;
  c.height = rows;
  const ctx = c.getContext("2d");
  if (!ctx) throw new Error("Raster canvas unavailable");
  return { canvas: c, ctx, img: ctx.createImageData(cols, rows) };
}

function drawWoodlandCluster(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  radiusX: number,
  radiusY: number,
  count: number,
  rand: () => number,
) {
  const trees: Array<{ x: number; y: number; r: number }> = [];
  for (let i = 0; i < count; i++) {
    const a = rand() * Math.PI * 2;
    const d = Math.pow(rand(), 0.65);
    trees.push({
      x: cx + Math.cos(a) * radiusX * d,
      y: cy + Math.sin(a) * radiusY * d,
      r: 4.2 + rand() * 3.8,
    });
  }
  trees.sort((a, b) => a.y - b.y);
  for (const t of trees) {
    // Ground drop shadow
    ctx.fillStyle = "rgba(16, 18, 12, 0.36)";
    ctx.beginPath();
    ctx.ellipse(t.x + 2.2, t.y + 2.6, t.r * 1.05, t.r * 0.72, 0, 0, Math.PI * 2);
    ctx.fill();
    // Deep forest base canopy
    ctx.fillStyle = "rgba(44, 66, 40, 0.94)";
    ctx.beginPath();
    ctx.arc(t.x, t.y, t.r, 0, Math.PI * 2);
    ctx.arc(t.x - t.r * 0.45, t.y + t.r * 0.2, t.r * 0.68, 0, Math.PI * 2);
    ctx.arc(t.x + t.r * 0.45, t.y + t.r * 0.18, t.r * 0.65, 0, Math.PI * 2);
    ctx.fill();
    // NW sunlit crown highlight
    ctx.fillStyle = "rgba(92, 124, 72, 0.72)";
    ctx.beginPath();
    ctx.arc(t.x - t.r * 0.25, t.y - t.r * 0.28, t.r * 0.56, 0, Math.PI * 2);
    ctx.fill();
    // Fine hand-inked lower rim
    ctx.strokeStyle = "rgba(22, 28, 18, 0.62)";
    ctx.lineWidth = 0.75;
    ctx.beginPath();
    ctx.arc(t.x, t.y, t.r, Math.PI * 0.1, Math.PI * 0.9);
    ctx.stroke();
  }
}

/* ============================================================================
   1. CAVERN & DUNGEON — Full 960x600 Smooth SDF Rock Field, Beveled Cliff
      Lighting, Flagstone Halls, Torch Pools & Glowing Subterranean River
============================================================================ */
export function renderDungeon(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:dungeon-v2`);
  const warpN = noise2D(`${seed}:dg-warp`);
  const rockN = noise2D(`${seed}:dg-rock`);
  const floorN = noise2D(`${seed}:dg-floor`);

  const cols = preview ? 240 : 640;
  const rows = Math.round((cols * H) / W);

  // Generate 5-6 grand carved rooms + natural cavern domes + connecting passages
  const rooms: Array<{ x: number; y: number; rx: number; ry: number; carved: boolean }> = [];
  for (let i = 0; i < 6; i++) {
    const carved = i % 2 === 0;
    const x = 0.16 + (i % 3) * 0.33 + (rand() - 0.5) * 0.12;
    const y = 0.26 + Math.floor(i / 3) * 0.46 + (rand() - 0.5) * 0.14;
    rooms.push({
      x: Math.max(0.14, Math.min(0.86, x)),
      y: Math.max(0.16, Math.min(0.84, y)),
      rx: carved ? 0.085 + rand() * 0.045 : 0.095 + rand() * 0.05,
      ry: carved ? 0.095 + rand() * 0.05 : 0.105 + rand() * 0.055,
      carved,
    });
  }

  // Corridor segments linking consecutive rooms + 1 loop
  const corridors: Array<[number, number, number, number]> = [];
  for (let i = 1; i < rooms.length; i++) {
    corridors.push([rooms[i - 1].x, rooms[i - 1].y, rooms[i].x, rooms[i].y]);
  }
  corridors.push([rooms[0].x, rooms[0].y, rooms[rooms.length - 1].x, rooms[rooms.length - 1].y]);

  // Subterranean river curve parameters
  const riverY0 = 0.48 + (rand() - 0.5) * 0.16;
  const riverPhase = rand() * Math.PI * 2;

  const distSeg = (px: number, py: number, ax: number, ay: number, bx: number, by: number) => {
    const dx = bx - ax;
    const dy = by - ay;
    const l2 = dx * dx + dy * dy || 1e-6;
    const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / l2));
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
  };

  // Compute smooth Signed-Distance Field (negative = open walkable floor, positive = solid rock)
  const sdf = new Float32Array(cols * rows);
  const riverDist = new Float32Array(cols * rows);
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      const wx = warpN(x * 7.5 + 1.2, y * 7.5 + 3.4, 3) * 0.036;
      const wy = warpN(x * 7.5 + 6.1, y * 7.5 + 2.8, 3) * 0.036;
      const px = x + wx;
      const py = y + wy;

      let d = 1.0;
      for (const rm of rooms) {
        if (rm.carved) {
          // Smooth beveled rectangular masonry hall
          const qx = Math.abs(x - rm.x) - rm.rx;
          const qy = Math.abs(y - rm.y) - rm.ry;
          const boxD = Math.hypot(Math.max(qx, 0), Math.max(qy, 0)) + Math.min(Math.max(qx, qy), 0);
          d = Math.min(d, boxD + rockN(x * 24, y * 24, 2) * 0.004);
        } else {
          // Organic warped cavern dome
          const ell = Math.hypot((px - rm.x) / rm.rx, (py - rm.y) / rm.ry) - 1;
          d = Math.min(d, ell * Math.min(rm.rx, rm.ry));
        }
      }
      for (const [ax, ay, bx, by] of corridors) {
        const cd = distSeg(px, py, ax, ay, bx, by) - 0.034;
        d = Math.min(d, cd);
      }
      // Subtle organic cave pockets
      const rCurveY = riverY0 + Math.sin(x * Math.PI * 2.1 + riverPhase) * 0.14 + warpN(x * 6, y * 6, 2) * 0.03;
      const rDist = Math.abs(y - rCurveY);
      riverDist[k] = rDist;
      d = Math.min(d, rDist - 0.038);

      // Keep solid bedrock frame around outer 5%
      const edge = Math.min(x, 1 - x, y, 1 - y);
      if (edge < 0.05) d = Math.max(d, (0.05 - edge) * 1.5);

      sdf[k] = d;
    }
  }

  const { canvas: raster, ctx: rc, img } = makeRaster(cols, rows);
  const data = img.data;

  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      const d = sdf[k];
      const left = i > 0 ? k - 1 : k;
      const right = i + 1 < cols ? k + 1 : k;
      const top = j > 0 ? k - cols : k;
      const bot = j + 1 < rows ? k + cols : k;
      const hash = (((i * 73856093) ^ (j * 19349663)) & 255) / 255;
      const grain = (hash - 0.5) * 0.07;

      let rgb: RGB;
      if (d > 0) {
        // Solid bedrock with directional beveled cliff face + Dyson-style crosshatch texture
        const gx = (sdf[right] - sdf[left]) * 42;
        const gy = (sdf[bot] - sdf[top]) * 42;
        const cliff = Math.exp(-d * 38);
        const shade = Math.max(-0.45, Math.min(0.45, (-gx * 0.72 - gy * 0.72) * cliff));
        const hatchA = ((i + j) % 7 === 0 || (i - j + 999) % 11 === 0) && d > 0.014 && d < 0.065;
        const baseRock: RGB = d < 0.016 ? [56, 44, 36] : [26, 20, 17];
        rgb = mix(baseRock, shade > 0 ? [128, 102, 82] : [10, 7, 6], Math.abs(shade));
        if (hatchA) rgb = mix(rgb, [82, 66, 52], 0.24);
        rgb = mix(rgb, grain > 0 ? [96, 78, 64] : [10, 8, 6], Math.abs(grain));
      } else {
        // Open cavern / masonry floor with flagstone joints, ambient occlusion near walls, and subterranean river
        const ao = Math.min(1, -d * 34);
        const fTex = floorN((i / cols) * 18, (j / rows) * 18, 3) * 0.14;
        let floorCol: RGB = mix([54, 43, 35], [102, 84, 68], 0.35 + ao * 0.55 + fTex);

        // Subtle flagstone masonry joints on flatter floor
        const tileJoint = i % 16 === 0 || j % 16 === 0;
        if (tileJoint && ao > 0.35) {
          floorCol = mix(floorCol, [36, 28, 22], 0.26);
        }

        // Subterranean luminescent river + wet stone banks
        const rd = riverDist[k];
        if (rd < 0.032) {
          const wDepth = Math.min(1, (0.032 - rd) / 0.024);
          const ripple = Math.sin(i * 0.28 + j * 0.12) * 0.08;
          const riverCol = mix([42, 74, 88], [76, 134, 152], wDepth * 0.78 + ripple);
          floorCol = mix(floorCol, riverCol, Math.min(1, wDepth * 1.15));
        } else if (rd < 0.042) {
          floorCol = mix(floorCol, [34, 30, 26], 0.35);
        }

        // Crisp dark ink wall outline right at the SDF zero crossing
        if (d > -0.005) {
          floorCol = mix(floorCol, [14, 10, 8], 0.82);
        }
        rgb = mix(floorCol, grain > 0 ? [168, 144, 120] : [14, 10, 8], Math.abs(grain) * 0.8);
      }

      const idx = k * 4;
      data[idx] = rgb[0];
      data[idx + 1] = rgb[1];
      data[idx + 2] = rgb[2];
      data[idx + 3] = 255;
    }
  }

  layer(scene, "terrain", () => {
    rc.putImageData(img, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    ctx.drawImage(raster, 0, 0, W, H);

    // Warm flickering torchlight pools + stone pillars in carved halls
    for (const rm of rooms) {
      const rx = rm.x * W;
      const ry = rm.y * H;
      const glow = ctx.createRadialGradient(rx, ry, 4, rx, ry, rm.rx * W * 1.1);
      glow.addColorStop(0, "rgba(232, 138, 72, 0.22)");
      glow.addColorStop(1, "rgba(184, 92, 58, 0)");
      ctx.fillStyle = glow;
      dot(ctx, rx, ry, rm.rx * W * 1.1);

      if (rm.carved) {
        const dx = rm.rx * W * 0.52;
        const dy = rm.ry * H * 0.48;
        for (const [ox, oy] of [[-dx, -dy], [dx, -dy], [-dx, dy], [dx, dy]]) {
          ctx.fillStyle = "rgba(14, 10, 8, 0.65)";
          dot(ctx, rx + ox + 2, ry + oy + 2, 5.2);
          ctx.fillStyle = "rgba(146, 124, 104, 0.92)";
          dot(ctx, rx + ox, ry + oy, 4.6);
          ctx.strokeStyle = "rgba(28, 22, 18, 0.85)";
          ctx.lineWidth = 1;
          ctx.stroke();
        }
      }
    }
  });
}

/* ============================================================================
   2. BATTLEFIELD & TACTICAL — Full 960x600 Hillshaded Topographic Heightfield,
      Anti-Aliased Contours, Shaded Woodland Canopies, River Bridge & Labels
============================================================================ */
export function renderTactical(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:tactical-v2`);
  const elevN = noise2D(`${seed}:tac-h`);
  const warpN = noise2D(`${seed}:tac-w`);

  const cols = preview ? 260 : 640;
  const rows = Math.round((cols * H) / W);

  // 3 strategic ridgeline hills + central river valley
  const hills: Array<{ x: number; y: number; rx: number; ry: number; h: number }> = [
    { x: 0.24 + (rand() - 0.5) * 0.08, y: 0.28 + (rand() - 0.5) * 0.08, rx: 0.22, ry: 0.24, h: 0.78 },
    { x: 0.76 + (rand() - 0.5) * 0.08, y: 0.68 + (rand() - 0.5) * 0.08, rx: 0.24, ry: 0.25, h: 0.85 },
    { x: 0.74 + (rand() - 0.5) * 0.08, y: 0.24 + (rand() - 0.5) * 0.06, rx: 0.18, ry: 0.18, h: 0.64 },
  ];
  const riverPhase = rand() * Math.PI * 2;
  const heights = new Float32Array(cols * rows);
  const riverMask = new Float32Array(cols * rows);

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const wx = warpN(x * 4.5, y * 4.5, 2) * 0.06;
      const wy = warpN(x * 4.5 + 5.2, y * 4.5 + 2.1, 2) * 0.06;
      let h = 0.22 + elevN((x + wx) * 4.2, (y + wy) * 4.2, 4) * 0.24;
      for (const hill of hills) {
        const d = Math.hypot((x + wx - hill.x) / hill.rx, (y + wy - hill.y) / hill.ry);
        if (d < 1.2) h += Math.pow(Math.max(0, 1 - d / 1.2), 1.8) * hill.h;
      }
      const rx = 0.5 + Math.sin(y * Math.PI * 1.9 + riverPhase) * 0.09 + wx * 0.6;
      const rd = Math.abs(x - rx);
      if (rd < 0.028) {
        riverMask[k] = 1 - rd / 0.028;
        h -= riverMask[k] * 0.35;
      } else if (rd < 0.065) {
        h -= (1 - (rd - 0.028) / 0.037) * 0.14;
      }
      heights[k] = h;
    }
  }

  const { canvas: raster, ctx: rc, img } = makeRaster(cols, rows);
  const data = img.data;
  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      const h = heights[k];
      const left = i > 0 ? k - 1 : k;
      const right = i + 1 < cols ? k + 1 : k;
      const top = j > 0 ? k - cols : k;
      const bot = j + 1 < rows ? k + cols : k;
      const hash = (((i * 73856093) ^ (j * 19349663)) & 255) / 255;
      const grain = (hash - 0.5) * 0.05;

      // Warm military-survey olive-vellum terrain gradient
      let col: RGB = mix([84, 94, 68], [166, 154, 114], Math.max(0, Math.min(1, h * 0.95)));

      // Crisp NW topographic hillshade
      const dx = heights[right] - heights[left];
      const dy = heights[bot] - heights[top];
      const shade = Math.max(-0.36, Math.min(0.28, (-dx * 0.72 - dy * 0.72) * 24));
      col = mix(col, shade < 0 ? [28, 24, 18] : [244, 236, 214], Math.abs(shade));

      // Crisp topographic contour rings every 0.14 elevation
      const band = 0.14;
      const onContour =
        Math.floor(h / band) !== Math.floor(heights[left] / band) ||
        Math.floor(h / band) !== Math.floor(heights[top] / band);
      if (onContour && riverMask[k] < 0.1) {
        col = mix(col, [48, 38, 28], 0.34);
      }

      // Carved river with shaded banks
      if (riverMask[k] > 0.08) {
        const w = riverMask[k];
        col = mix(col, w < 0.32 ? [62, 56, 44] : [64, 102, 118], Math.min(1, w * 1.15));
      }

      col = mix(col, grain > 0 ? [242, 232, 210] : [24, 20, 16], Math.abs(grain));
      const idx = k * 4;
      data[idx] = col[0];
      data[idx + 1] = col[1];
      data[idx + 2] = col[2];
      data[idx + 3] = 255;
    }
  }

  layer(scene, "terrain", () => {
    rc.putImageData(img, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    ctx.drawImage(raster, 0, 0, W, H);

    // Dusty supply road crossing the central stone bridge
    const bridgeY = H * 0.5;
    const bridgeX = W * (0.5 + Math.sin(0.5 * Math.PI * 1.9 + riverPhase) * 0.09);
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(0, H * 0.62);
    ctx.quadraticCurveTo(W * 0.26, H * 0.58, bridgeX, bridgeY);
    ctx.quadraticCurveTo(W * 0.74, H * 0.42, W, H * 0.46);
    ctx.strokeStyle = "rgba(62, 48, 34, 0.52)";
    ctx.lineWidth = 10;
    ctx.stroke();
    ctx.strokeStyle = "rgba(186, 164, 128, 0.76)";
    ctx.lineWidth = 6;
    ctx.stroke();

    // Stone bridge parapet
    ctx.fillStyle = "rgba(156, 142, 122, 0.96)";
    ctx.fillRect(bridgeX - 24, bridgeY - 10, 48, 20);
    ctx.strokeStyle = "rgba(32, 24, 18, 0.85)";
    ctx.lineWidth = 2;
    ctx.strokeRect(bridgeX - 24, bridgeY - 10, 48, 20);
    ctx.restore();

    // Regional-World-grade shaded woodland canopies
    drawWoodlandCluster(ctx, W * 0.16, H * 0.74, 72, 48, 28, rand);
    drawWoodlandCluster(ctx, W * 0.82, H * 0.32, 64, 44, 24, rand);
    drawWoodlandCluster(ctx, W * 0.34, H * 0.22, 48, 36, 16, rand);

    // Vintage cartographic typography
    ctx.save();
    ctx.font = 'italic 600 14px "Cormorant Garamond", Georgia, serif';
    ctx.fillStyle = "rgba(38, 28, 18, 0.78)";
    ctx.textAlign = "center";
    ctx.fillText("NORTH RIDGE", hills[0].x * W, hills[0].y * H - 6);
    ctx.fillText("HIGH BATTERY", hills[1].x * W, hills[1].y * H + 8);
    ctx.fillText("Stone Ford", bridgeX + 46, bridgeY + 24);
    ctx.restore();
  });

  // Crisp vintage tactical unit emblems + curved advance arcs
  layer(scene, "routes", () => {
    const drawDivision = (x: number, y: number, fill: string, dir: number, label: string) => {
      ctx.save();
      // Dashed maneuver arrow
      ctx.beginPath();
      ctx.setLineDash([5, 4]);
      ctx.moveTo(x + dir * 20, y);
      ctx.quadraticCurveTo(x + dir * 56, y - 14, x + dir * 88, y - 4);
      ctx.strokeStyle = fill;
      ctx.lineWidth = 2.2;
      ctx.stroke();
      ctx.setLineDash([]);
      // Arrowhead
      ctx.fillStyle = fill;
      ctx.beginPath();
      ctx.moveTo(x + dir * 92, y - 4);
      ctx.lineTo(x + dir * 82, y - 9);
      ctx.lineTo(x + dir * 82, y + 1);
      ctx.closePath();
      ctx.fill();

      // Drop shadow + NATO infantry placard
      ctx.fillStyle = "rgba(18, 14, 10, 0.45)";
      ctx.fillRect(x - 16, y - 8, 36, 20);
      ctx.fillStyle = fill;
      ctx.fillRect(x - 18, y - 10, 36, 20);
      ctx.strokeStyle = "rgba(250, 240, 224, 0.9)";
      ctx.lineWidth = 1.5;
      ctx.strokeRect(x - 18, y - 10, 36, 20);
      ctx.beginPath();
      ctx.moveTo(x - 18, y - 10);
      ctx.lineTo(x + 18, y + 10);
      ctx.moveTo(x + 18, y - 10);
      ctx.lineTo(x - 18, y + 10);
      ctx.stroke();

      ctx.font = '700 10px "DM Sans", sans-serif';
      ctx.fillStyle = "rgba(248, 240, 224, 0.92)";
      ctx.textAlign = "center";
      ctx.fillText(label, x, y + 23);
      ctx.restore();
    };
    drawDivision(W * 0.24, H * 0.34, "rgba(176, 78, 48, 0.94)", 1, "I. VANGUARD");
    drawDivision(W * 0.28, H * 0.56, "rgba(176, 78, 48, 0.94)", 1, "II. COLUMN");
    drawDivision(W * 0.74, H * 0.40, "rgba(56, 98, 134, 0.94)", -1, "EAST GUARD");
    drawDivision(W * 0.72, H * 0.64, "rgba(56, 98, 134, 0.94)", -1, "RESERVE");
  });
}

/* ============================================================================
   3. SOLAR SYSTEM & ORBITAL — FBM Nebula Clouds, Astrolabe Graticule,
      3D Ray-Lit Planets with Day/Night Terminators & Shadowed Rings
============================================================================ */
export function renderOrbital(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:orbital-v2`);
  const nebN = noise2D(`${seed}:orb-neb`);
  const cx = W * 0.5;
  const cy = H * 0.5;

  // 1. Per-pixel cosmic FBM nebula & deep walnut-indigo starscape
  const cols = preview ? 220 : 480;
  const rows = Math.round((cols * H) / W);
  const { canvas: raster, ctx: rc, img } = makeRaster(cols, rows);
  const data = img.data;
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const d = Math.hypot((x - 0.5) * 1.4, y - 0.5);
      const n1 = Math.max(0, nebN(x * 3.4 + 1.2, y * 3.4 + 4.1, 4));
      const n2 = Math.max(0, nebN(x * 7.2 + 8.1, y * 7.2 + 2.3, 3));
      let col: RGB = mix([24, 18, 22], [11, 10, 16], Math.min(1, d * 1.35));
      col = mix(col, [96, 52, 38], n1 * 0.34);
      col = mix(col, [48, 66, 92], n2 * 0.28);
      const idx = k * 4;
      data[idx] = col[0];
      data[idx + 1] = col[1];
      data[idx + 2] = col[2];
      data[idx + 3] = 255;
    }
  }

  layer(scene, "terrain", () => {
    rc.putImageData(img, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.drawImage(raster, 0, 0, W, H);

    // Multi-scale crisp starfield
    for (let i = 0; i < 240; i++) {
      const sx = rand() * W;
      const sy = rand() * H;
      const r = Math.pow(rand(), 2.6) * 1.8 + 0.35;
      ctx.fillStyle = `rgba(248, 236, 214, ${0.18 + rand() * 0.68})`;
      dot(ctx, sx, sy, r);
    }

    // Astrolabe brass graticule spokes & outer degree bezel
    ctx.save();
    ctx.strokeStyle = "rgba(218, 174, 118, 0.12)";
    ctx.lineWidth = 0.9;
    for (let a = 0; a < 12; a++) {
      const ang = (a / 12) * Math.PI * 2;
      ctx.beginPath();
      ctx.moveTo(cx + Math.cos(ang) * 44, cy + Math.sin(ang) * 32);
      ctx.lineTo(cx + Math.cos(ang) * 440, cy + Math.sin(ang) * 280);
      ctx.stroke();
    }
    ctx.restore();

    // Central luminous star corona
    const corona = ctx.createRadialGradient(cx, cy, 4, cx, cy, 78);
    corona.addColorStop(0, "rgba(255, 248, 228, 1)");
    corona.addColorStop(0.24, "rgba(244, 168, 92, 0.88)");
    corona.addColorStop(0.55, "rgba(184, 92, 58, 0.28)");
    corona.addColorStop(1, "rgba(184, 92, 58, 0)");
    ctx.fillStyle = corona;
    dot(ctx, cx, cy, 78);
    ctx.fillStyle = "rgb(255 248 232)";
    dot(ctx, cx, cy, 17);
  });

  // 2. Logarithmic elliptical orbits + asteroid belt + 3D-shaded planets & rings
  layer(scene, "routes", () => {
    const orbitDefs = [
      { r: 68, pr: 6.5, base: [188, 128, 92] as RGB, name: "Cinder" },
      { r: 112, pr: 9.5, base: [84, 146, 162] as RGB, name: "Pelagos" },
      { r: 162, pr: 8.0, base: [198, 104, 68] as RGB, name: "Ochre" },
      { r: 222, pr: 16.5, base: [204, 164, 112] as RGB, ringed: true, name: "Aurelia" },
      { r: 274, pr: 12.0, base: [118, 148, 178] as RGB, name: "Vesper" },
      { r: 320, pr: 8.5, base: [152, 138, 164] as RGB, name: "Outer Rim" },
    ];

    // Asteroid belt
    for (let i = 0; i < 200; i++) {
      const a = rand() * Math.PI * 2;
      const rr = 190 + (rand() - 0.5) * 24;
      ctx.fillStyle = `rgba(210, 184, 148, ${0.18 + rand() * 0.45})`;
      dot(ctx, cx + Math.cos(a) * rr * 1.26, cy + Math.sin(a) * rr * 0.76, 0.6 + rand() * 1.5);
    }

    const planetPts: Point[] = [];
    orbitDefs.forEach((orb, idx) => {
      const rx = orb.r * 1.26;
      const ry = orb.r * 0.76;
      ctx.strokeStyle = "rgba(226, 182, 126, 0.22)";
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
      ctx.stroke();

      const ang = rand() * Math.PI * 2;
      const px = cx + Math.cos(ang) * rx;
      const py = cy + Math.sin(ang) * ry;
      planetPts.push([px, py]);

      // Vector toward central star for physically accurate day/night lighting!
      const toSunX = cx - px;
      const toSunY = cy - py;
      const sunLen = Math.hypot(toSunX, toSunY) || 1;
      const lx = (toSunX / sunLen) * orb.pr * 0.48;
      const ly = (toSunY / sunLen) * orb.pr * 0.48;

      // Back half of planetary ring
      if (orb.ringed) {
        ctx.save();
        ctx.strokeStyle = "rgba(228, 194, 144, 0.58)";
        ctx.lineWidth = 4.2;
        ctx.beginPath();
        ctx.ellipse(px, py, orb.pr * 2.15, orb.pr * 0.62, -0.32, Math.PI, Math.PI * 2);
        ctx.stroke();
        ctx.restore();
      }

      // Atmospheric rim glow
      const atmo = ctx.createRadialGradient(px, py, orb.pr * 0.7, px, py, orb.pr * 1.45);
      atmo.addColorStop(0, color(orb.base, 0.32));
      atmo.addColorStop(1, color(orb.base, 0));
      ctx.fillStyle = atmo;
      dot(ctx, px, py, orb.pr * 1.45);

      // 3D Lambertian shaded sphere with crescent shadow terminator
      const grad = ctx.createRadialGradient(px + lx, py + ly, orb.pr * 0.12, px, py, orb.pr);
      grad.addColorStop(0, color(mix(orb.base, [255, 246, 228], 0.42), 1));
      grad.addColorStop(0.58, color(orb.base, 1));
      grad.addColorStop(1, color(mix(orb.base, [10, 8, 12], 0.86), 1));
      ctx.fillStyle = grad;
      dot(ctx, px, py, orb.pr);

      // Front half of planetary ring (passes in front of sphere!)
      if (orb.ringed) {
        ctx.save();
        ctx.strokeStyle = "rgba(240, 212, 166, 0.78)";
        ctx.lineWidth = 4.2;
        ctx.beginPath();
        ctx.ellipse(px, py, orb.pr * 2.15, orb.pr * 0.62, -0.32, 0, Math.PI);
        ctx.stroke();
        ctx.restore();
      }

      // Orbiting moon + fine label
      if (idx >= 1 && idx <= 4) {
        const ma = rand() * Math.PI * 2;
        ctx.fillStyle = "rgba(232, 222, 206, 0.85)";
        dot(ctx, px + Math.cos(ma) * (orb.pr + 11), py + Math.sin(ma) * (orb.pr + 7), 2.1);
      }

      ctx.font = 'italic 500 11.5px "Cormorant Garamond", Georgia, serif';
      ctx.fillStyle = "rgba(238, 216, 188, 0.78)";
      ctx.textAlign = "center";
      ctx.fillText(orb.name, px, py + orb.pr + 16);
    });

    // Dashed Hohmann transfer arc
    if (planetPts.length >= 4) {
      ctx.save();
      ctx.setLineDash([5, 5]);
      ctx.strokeStyle = "rgba(232, 119, 71, 0.68)";
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      ctx.moveTo(planetPts[1][0], planetPts[1][1]);
      ctx.quadraticCurveTo(cx + 36, cy - 115, planetPts[3][0], planetPts[3][1]);
      ctx.stroke();
      ctx.restore();
    }
  });
}

/* ============================================================================
   4. METRO & TRANSIT — Crisp Cartographic Sheet, Parallel Trunk Corridors,
      Hatched River Crossing, Named Stations & Line Legend
============================================================================ */
export function renderTransit(scene: Scene) {
  const { ctx, seed } = scene;
  const rand = random(`${seed}:transit-v2`);

  const lineDefs: Array<{ name: string; color: RGB; pts: Point[] }> = [
    {
      name: "Ember Line",
      color: [204, 92, 58],
      pts: [[72, 300], [210, 300], [310, 220], [480, 220], [650, 220], [740, 300], [888, 300]],
    },
    {
      name: "Harbor Line",
      color: [78, 146, 164],
      pts: [[480, 56], [480, 140], [480, 220], [480, 380], [480, 470], [480, 544]],
    },
    {
      name: "Foundry Line",
      color: [118, 162, 96],
      pts: [[110, 128], [230, 128], [310, 220], [310, 380], [220, 468], [112, 468]],
    },
    {
      name: "Citadel Line",
      color: [216, 170, 76],
      pts: [[848, 128], [730, 128], [650, 220], [650, 380], [740, 468], [856, 468]],
    },
    {
      name: "Glass Line",
      color: [176, 112, 148],
      pts: [[140, 412], [250, 412], [310, 380], [480, 380], [650, 380], [750, 220], [860, 220]],
    },
  ];

  const stationNames = [
    "Central Exchange", "Old Foundry", "Harbor Gate", "Salt Quay", "Glass Market",
    "Kiln Row", "Bell Tower", "Drydock", "North Arch", "Mercer Square", "Ash Pier", "West Gate",
  ];

  layer(scene, "terrain", () => {
    ctx.fillStyle = "rgb(28 20 16)";
    ctx.fillRect(0, 0, W, H);
    // Concentric fare zone rings with subtle labels
    ctx.strokeStyle = "rgba(233, 190, 99, 0.13)";
    ctx.lineWidth = 1.2;
    for (const [r, lbl] of [[118, "ZONE 1"], [224, "ZONE 2"], [336, "ZONE 3"]] as const) {
      ctx.beginPath();
      ctx.arc(W * 0.5, H * 0.5, r, 0, Math.PI * 2);
      ctx.stroke();
      ctx.font = '700 9.5px "DM Sans", sans-serif';
      ctx.fillStyle = "rgba(218, 188, 152, 0.28)";
      ctx.textAlign = "center";
      ctx.fillText(lbl, W * 0.5, H * 0.5 - r + 14);
    }
  });

  // Stylized river with embankment outline
  layer(scene, "water", () => {
    const ry = 290 + (rand() - 0.5) * 32;
    const pts: Point[] = [
      [0, ry + 34], [240, ry + 34], [350, ry - 26], [620, ry - 26], [730, ry + 34], [W, ry + 34],
    ];
    ctx.lineJoin = "round";
    path(ctx, pts);
    ctx.strokeStyle = "rgba(22, 34, 42, 0.85)";
    ctx.lineWidth = 34;
    ctx.stroke();
    ctx.strokeStyle = "rgba(52, 92, 112, 0.76)";
    ctx.lineWidth = 26;
    ctx.stroke();
  });

  // Lines, stations, interchange pills, labels & legend
  layer(scene, "routes", () => {
    lineDefs.forEach((line) => {
      ctx.save();
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      path(ctx, line.pts);
      ctx.strokeStyle = "rgba(18, 12, 9, 0.65)";
      ctx.lineWidth = 9.5;
      ctx.stroke();
      ctx.strokeStyle = color(line.color, 0.96);
      ctx.lineWidth = 5.5;
      ctx.stroke();

      // Intermediate station ticks
      for (let i = 0; i < line.pts.length - 1; i++) {
        const mx = (line.pts[i][0] + line.pts[i + 1][0]) * 0.5;
        const my = (line.pts[i][1] + line.pts[i + 1][1]) * 0.5;
        ctx.fillStyle = "rgb(28 20 16)";
        dot(ctx, mx, my, 4.4);
        ctx.strokeStyle = color(line.color, 1);
        ctx.lineWidth = 2.2;
        ctx.stroke();
      }
      ctx.restore();
    });

    // Major interchange hubs with clean station labels
    const hubs: Array<[number, number, string]> = [
      [480, 220, stationNames[0]],
      [310, 220, stationNames[1]],
      [650, 220, stationNames[2]],
      [310, 380, stationNames[3]],
      [480, 380, stationNames[4]],
      [650, 380, stationNames[5]],
    ];
    for (const [hx, hy, name] of hubs) {
      ctx.fillStyle = "rgb(248 238 220)";
      dot(ctx, hx, hy, 8.5);
      ctx.strokeStyle = "rgb(24 18 14)";
      ctx.lineWidth = 2.8;
      ctx.stroke();
      ctx.font = '600 11px "DM Sans", sans-serif';
      ctx.fillStyle = "rgba(246, 234, 214, 0.88)";
      ctx.textAlign = "left";
      ctx.fillText(name, hx + 13, hy - 10);
    }

    // Compact bottom-left line legend
    ctx.save();
    ctx.fillStyle = "rgba(22, 15, 11, 0.84)";
    ctx.strokeStyle = "rgba(233, 190, 99, 0.18)";
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.roundRect(22, H - 126, 136, 104, 12);
    ctx.fill();
    ctx.stroke();
    lineDefs.forEach((l, i) => {
      const ly = H - 108 + i * 18;
      ctx.fillStyle = color(l.color, 1);
      ctx.fillRect(34, ly - 3, 16, 4);
      ctx.font = '600 10.5px "DM Sans", sans-serif';
      ctx.fillStyle = "rgba(240, 224, 204, 0.88)";
      ctx.textAlign = "left";
      ctx.fillText(l.name, 58, ly + 2);
    });
    ctx.restore();
  });
}
