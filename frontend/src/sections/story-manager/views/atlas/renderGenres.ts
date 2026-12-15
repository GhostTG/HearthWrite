import { color, dot, H, layer, mix, noise2D, path, random, W, type RGB, type Scene } from "./engine";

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
  tint: "temperate" | "arid" | "winter" | "moor" = "temperate",
) {
  const trees: Array<{ x: number; y: number; r: number }> = [];
  for (let i = 0; i < count; i++) {
    const a = rand() * Math.PI * 2;
    const d = Math.pow(rand(), 0.65);
    trees.push({
      x: cx + Math.cos(a) * radiusX * d,
      y: cy + Math.sin(a) * radiusY * d,
      r: 4.0 + rand() * 3.8,
    });
  }
  trees.sort((a, b) => a.y - b.y);
  const baseFill =
    tint === "winter" ? "rgba(62, 82, 78, 0.92)"
      : tint === "arid" ? "rgba(86, 94, 58, 0.9)"
      : tint === "moor" ? "rgba(42, 62, 48, 0.94)"
      : "rgba(44, 66, 40, 0.94)";
  const crownFill =
    tint === "winter" ? "rgba(198, 212, 214, 0.78)"
      : tint === "arid" ? "rgba(138, 134, 82, 0.68)"
      : tint === "moor" ? "rgba(76, 108, 78, 0.68)"
      : "rgba(92, 124, 72, 0.72)";
  for (const t of trees) {
    ctx.fillStyle = "rgba(16, 18, 12, 0.34)";
    ctx.beginPath();
    ctx.ellipse(t.x + 2.2, t.y + 2.6, t.r * 1.05, t.r * 0.72, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = baseFill;
    ctx.beginPath();
    ctx.arc(t.x, t.y, t.r, 0, Math.PI * 2);
    ctx.arc(t.x - t.r * 0.45, t.y + t.r * 0.2, t.r * 0.68, 0, Math.PI * 2);
    ctx.arc(t.x + t.r * 0.45, t.y + t.r * 0.18, t.r * 0.65, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = crownFill;
    ctx.beginPath();
    ctx.arc(t.x - t.r * 0.25, t.y - t.r * 0.28, t.r * 0.56, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = "rgba(22, 28, 18, 0.58)";
    ctx.lineWidth = 0.75;
    ctx.beginPath();
    ctx.arc(t.x, t.y, t.r, Math.PI * 0.1, Math.PI * 0.9);
    ctx.stroke();
  }
}

/* ============================================================================
   1. CAVE — Native 960x600 Hand-Inked Karst Caverns, Varied Chamber Networks,
      Dynamic MST + Loop Passages, Optional Subterranean River & Rock Palettes
============================================================================ */
export function renderDungeon(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:cave-v4`);
  const warpN = noise2D(`${seed}:cv4-warp`);
  const cragN = noise2D(`${seed}:cv4-crag`);
  const floorN = noise2D(`${seed}:cv4-floor`);

  const cols = preview ? 260 : W;
  const rows = Math.round((cols * H) / W);

  // Pick one of 4 distinct cave topologies & 3 rock palettes per seed
  const topoRoll = Math.floor(rand() * 4);
  const stoneRoll = Math.floor(rand() * 3);
  const stonePalettes: Array<{ deep: RGB; wall: RGB; floorDark: RGB; floorLit: RGB; waterA: RGB; waterB: RGB }> = [
    { deep: [28, 22, 18], wall: [72, 58, 47], floorDark: [48, 39, 32], floorLit: [118, 100, 82], waterA: [36, 56, 68], waterB: [56, 86, 102] }, // Limestone
    { deep: [22, 24, 28], wall: [58, 62, 70], floorDark: [38, 42, 48], floorLit: [98, 104, 112], waterA: [32, 54, 72], waterB: [52, 82, 108] }, // Slate Basalt
    { deep: [32, 22, 16], wall: [88, 62, 44], floorDark: [56, 40, 28], floorLit: [138, 104, 76], waterA: [38, 62, 66], waterB: [58, 92, 96] }, // Red Sandstone
  ];
  const pal = stonePalettes[stoneRoll];

  // Dynamic chamber count (4 to 8 chambers) laid out by topology
  const roomCount = 4 + Math.floor(rand() * 5);
  const rooms: Array<{ x: number; y: number; rx: number; ry: number; carved: boolean }> = [];

  if (topoRoll === 0) {
    // Central grand grotto + satellite alcoves
    rooms.push({
      x: 0.48 + (rand() - 0.5) * 0.12,
      y: 0.50 + (rand() - 0.5) * 0.10,
      rx: 0.12 + rand() * 0.04,
      ry: 0.13 + rand() * 0.04,
      carved: rand() < 0.35,
    });
    for (let i = 1; i < roomCount; i++) {
      const a = ((i - 1) / (roomCount - 1)) * Math.PI * 2 + rand() * 0.55;
      const distX = 0.25 + rand() * 0.13;
      const distY = 0.26 + rand() * 0.12;
      rooms.push({
        x: Math.max(0.14, Math.min(0.86, rooms[0].x + Math.cos(a) * distX)),
        y: Math.max(0.16, Math.min(0.84, rooms[0].y + Math.sin(a) * distY)),
        rx: 0.065 + rand() * 0.04,
        ry: 0.07 + rand() * 0.04,
        carved: rand() < 0.3,
      });
    }
  } else if (topoRoll === 1) {
    // Winding serpentine cavern chain from left to right (or diagonal)
    const flipY = rand() < 0.5 ? 1 : -1;
    for (let i = 0; i < roomCount; i++) {
      const t = i / Math.max(1, roomCount - 1);
      const x = 0.14 + t * 0.72 + (rand() - 0.5) * 0.05;
      const y = 0.5 + flipY * Math.sin(t * Math.PI * (1.4 + rand() * 0.8)) * 0.27 + (rand() - 0.5) * 0.08;
      rooms.push({
        x: Math.max(0.13, Math.min(0.87, x)),
        y: Math.max(0.16, Math.min(0.84, y)),
        rx: 0.07 + rand() * 0.045,
        ry: 0.075 + rand() * 0.045,
        carved: rand() < 0.28,
      });
    }
  } else {
    // Organic Poisson-spread karst chamber network
    let tries = 0;
    while (rooms.length < roomCount && tries < 140) {
      tries++;
      const x = 0.15 + rand() * 0.70;
      const y = 0.17 + rand() * 0.66;
      if (rooms.every((r) => Math.hypot((r.x - x) * 1.4, r.y - y) > 0.22)) {
        rooms.push({
          x,
          y,
          rx: 0.07 + rand() * 0.045,
          ry: 0.075 + rand() * 0.045,
          carved: rand() < 0.32,
        });
      }
    }
  }

  // Build Minimum Spanning Tree corridors + 1-2 extra loop passages
  const corridors: Array<[number, number, number, number]> = [];
  if (rooms.length >= 2) {
    const connected = new Set<number>([0]);
    const edges = new Set<string>();
    while (connected.size < rooms.length) {
      let bestA = 0;
      let bestB = 1;
      let bestD = Infinity;
      for (const a of connected) {
        for (let b = 0; b < rooms.length; b++) {
          if (connected.has(b)) continue;
          const d = Math.hypot(rooms[a].x - rooms[b].x, rooms[a].y - rooms[b].y);
          if (d < bestD) { bestD = d; bestA = a; bestB = b; }
        }
      }
      connected.add(bestB);
      const key = bestA < bestB ? `${bestA}-${bestB}` : `${bestB}-${bestA}`;
      edges.add(key);
      corridors.push([rooms[bestA].x, rooms[bestA].y, rooms[bestB].x, rooms[bestB].y]);
    }
    // Add 1-2 natural loop tunnels between nearby non-adjacent chambers
    const extraLoops = 1 + Math.floor(rand() * 2);
    for (let e = 0; e < extraLoops; e++) {
      let bestA = -1;
      let bestB = -1;
      let bestD = Infinity;
      for (let a = 0; a < rooms.length; a++) {
        for (let b = a + 1; b < rooms.length; b++) {
          const key = `${a}-${b}`;
          if (edges.has(key)) continue;
          const d = Math.hypot(rooms[a].x - rooms[b].x, rooms[a].y - rooms[b].y);
          if (d < bestD) { bestD = d; bestA = a; bestB = b; }
        }
      }
      if (bestA >= 0 && bestD < 0.48) {
        edges.add(`${bestA}-${bestB}`);
        corridors.push([rooms[bestA].x, rooms[bestA].y, rooms[bestB].x, rooms[bestB].y]);
      }
    }
  }

  // Optional subterranean river (~60% of seeds, horizontal or diagonal)
  const hasRiver = rand() < 0.62;
  const riverAngle = (rand() - 0.5) * 0.85;
  const riverOffset = 0.5 + (rand() - 0.5) * 0.16;
  const riverPhase = rand() * Math.PI * 2;
  const riverAmp = 0.06 + rand() * 0.07;
  const cosR = Math.cos(riverAngle);
  const sinR = Math.sin(riverAngle);
  const riverSignedDist = (x: number, y: number) => {
    const rx = (x - 0.5) * cosR + (y - 0.5) * sinR + 0.5;
    const ry = -(x - 0.5) * sinR + (y - 0.5) * cosR + 0.5;
    const target = riverOffset + Math.sin(rx * Math.PI * 2.1 + riverPhase) * riverAmp;
    return Math.abs(ry - target);
  };

  const distSeg = (px: number, py: number, ax: number, ay: number, bx: number, by: number) => {
    const dx = bx - ax;
    const dy = by - ay;
    const l2 = dx * dx + dy * dy || 1e-6;
    const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / l2));
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
  };

  const sdf = new Float32Array(cols * rows);
  const riverDist = new Float32Array(cols * rows);
  const isCarvedMask = new Uint8Array(cols * rows);

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      const wx = warpN(x * 7.5 + 1.2, y * 7.5 + 3.4, 3) * 0.028 + cragN(x * 26 + 2.1, y * 26 + 5.3, 2) * 0.008;
      const wy = warpN(x * 7.5 + 6.1, y * 7.5 + 2.8, 3) * 0.028 + cragN(x * 26 + 7.4, y * 26 + 1.9, 2) * 0.008;
      const px = x + wx;
      const py = y + wy;

      let d = 1.0;
      let carvedHere = 0;
      for (const rm of rooms) {
        let rd: number;
        if (rm.carved) {
          const dx = Math.abs(x - rm.x) - rm.rx * 0.84;
          const dy = Math.abs(y - rm.y) - rm.ry * 0.80;
          rd = Math.hypot(Math.max(dx, 0), Math.max(dy, 0)) + Math.min(Math.max(dx, dy), 0);
          rd += cragN(x * 32, y * 32, 2) * 0.0025;
        } else {
          rd = Math.hypot((px - rm.x) / rm.rx, (py - rm.y) / rm.ry) - 1.0;
          rd *= Math.min(rm.rx, rm.ry);
        }
        if (rd < d) {
          d = rd;
          carvedHere = rm.carved ? 1 : 0;
        }
      }
      for (const [ax, ay, bx, by] of corridors) {
        const cd = distSeg(px, py, ax, ay, bx, by) - 0.021;
        if (cd < d) {
          d = cd;
          if (cd < -0.002) carvedHere = 0;
        }
      }
      const rv = hasRiver ? riverSignedDist(x + wx * 0.45, y + wy * 0.45) : 1.0;
      riverDist[k] = rv;
      if (hasRiver && rv < 0.036) {
        d = Math.min(d, rv - 0.036);
      }
      sdf[k] = d;
      isCarvedMask[k] = carvedHere;
    }
  }

  const { canvas: raster, ctx: rc, img } = makeRaster(cols, rows);
  const data = img.data;
  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      const d = sdf[k];
      const hash = (((i * 73856093) ^ (j * 19349663)) & 255) / 255;
      const grain = (hash - 0.5) * 0.06;
      let rgb: RGB;

      if (d > 0) {
        const rockBand = Math.min(1, d * 18);
        const strata = floorN((i / cols) * 14, (j / rows) * 14, 3) * 0.14;
        const baseWall: RGB = mix(pal.wall, pal.deep, rockBand * 0.85 + strata);
        const tileX = Math.floor(i / 18);
        const tileY = Math.floor(j / 18);
        const orient = ((tileX * 19 + tileY * 37) & 3);
        let hPos = 0;
        if (orient === 0) hPos = (i + j) % 6;
        else if (orient === 1) hPos = (i - j + 1200) % 6;
        else if (orient === 2) hPos = i % 6;
        else hPos = j % 6;
        const hatchStrength = d < 0.055 && hPos === 0 ? (1 - d / 0.055) * 0.58 : 0;
        rgb = mix(baseWall, [12, 9, 7], hatchStrength);
        if (d < 0.0065) rgb = mix(rgb, [10, 8, 6], 0.82);
        rgb = mix(rgb, grain > 0 ? [120, 102, 86] : [10, 8, 6], Math.abs(grain));
      } else {
        const wallAO = Math.min(1, -d * 46);
        const fTex = floorN((i / cols) * 24, (j / rows) * 24, 3) * 0.16;
        let floorCol: RGB = mix(pal.floorDark, pal.floorLit, 0.34 + wallAO * 0.54 + fTex);

        if (isCarvedMask[k]) {
          const rowBand = Math.floor(j / 16);
          const ox = (rowBand % 2) * 12;
          const onJoint = j % 16 === 0 || (i + ox) % 24 === 0;
          if (onJoint && wallAO > 0.25) {
            floorCol = mix(floorCol, [26, 22, 18], 0.38);
          }
        }

        const rd = riverDist[k];
        if (hasRiver && rd < 0.020) {
          const wDepth = Math.min(1, (0.020 - rd) / 0.014);
          const ripple = Math.sin(i * 0.22 + Math.sin(j * 0.14) * 3) * 0.07;
          const waterCol = mix(pal.waterA, pal.waterB, wDepth * 0.72 + ripple);
          floorCol = mix(floorCol, waterCol, Math.min(1, wDepth * 1.2));
          if (rd > 0.0165) floorCol = mix(floorCol, [148, 162, 166], 0.34);
        } else if (hasRiver && rd < 0.027) {
          floorCol = mix(floorCol, [28, 24, 20], 0.42);
        }

        if (d > -0.0032) floorCol = [12, 9, 7];
        rgb = mix(floorCol, grain > 0 ? [174, 152, 128] : [14, 10, 8], Math.abs(grain) * 0.78);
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

    // Dynamic stone bridges wherever a corridor crosses the subterranean river
    if (hasRiver) {
      for (const [ax, ay, bx, by] of corridors) {
        let bestT = -1;
        let bestRd = 0.015;
        for (let s = 1; s < 24; s++) {
          const t = s / 24;
          const mx = ax + (bx - ax) * t;
          const my = ay + (by - ay) * t;
          const rd = riverSignedDist(mx, my);
          if (rd < bestRd) { bestRd = rd; bestT = t; }
        }
        if (bestT > 0) {
          const bxPx = (ax + (bx - ax) * bestT) * W;
          const byPx = (ay + (by - ay) * bestT) * H;
          const ang = Math.atan2((by - ay) * H, (bx - ax) * W);
          ctx.save();
          ctx.translate(bxPx, byPx);
          ctx.rotate(ang);
          ctx.fillStyle = "rgba(18, 14, 10, 0.55)";
          ctx.fillRect(-22, -13, 46, 28);
          ctx.fillStyle = "rgba(138, 122, 104, 0.96)";
          ctx.fillRect(-23, -14, 46, 28);
          ctx.strokeStyle = "rgba(26, 20, 16, 0.9)";
          ctx.lineWidth = 2;
          ctx.strokeRect(-23, -14, 46, 28);
          ctx.strokeStyle = "rgba(56, 44, 34, 0.55)";
          ctx.lineWidth = 1;
          for (let sx = -16; sx <= 16; sx += 8) {
            path(ctx, [[sx, -13], [sx, 13]]);
            ctx.stroke();
          }
          ctx.restore();
        }
      }
    }

    // Columns, descent stairs, rubble & subtle brazier glow
    rooms.forEach((rm, idx) => {
      const rx = rm.x * W;
      const ry = rm.y * H;
      const glow = ctx.createRadialGradient(rx, ry, 3, rx, ry, rm.rx * W * 0.95);
      glow.addColorStop(0, "rgba(224, 128, 64, 0.16)");
      glow.addColorStop(1, "rgba(184, 92, 58, 0)");
      ctx.fillStyle = glow;
      dot(ctx, rx, ry, rm.rx * W * 0.95);

      if (rm.carved) {
        const dx = rm.rx * W * 0.54;
        const dy = rm.ry * H * 0.50;
        for (const [ox, oy] of [[-dx, -dy], [dx, -dy], [-dx, dy], [dx, dy]]) {
          ctx.fillStyle = "rgba(14, 10, 8, 0.65)";
          dot(ctx, rx + ox + 2, ry + oy + 2, 5.0);
          ctx.fillStyle = "rgba(154, 136, 116, 0.94)";
          dot(ctx, rx + ox, ry + oy, 4.4);
          ctx.strokeStyle = "rgba(24, 18, 14, 0.88)";
          ctx.lineWidth = 1.1;
          ctx.stroke();
        }
        if (idx === 0) {
          ctx.save();
          ctx.fillStyle = "rgba(76, 64, 54, 0.92)";
          ctx.fillRect(rx - 14, ry - 18, 28, 36);
          ctx.strokeStyle = "rgba(22, 16, 12, 0.9)";
          ctx.lineWidth = 1.5;
          ctx.strokeRect(rx - 14, ry - 18, 28, 36);
          for (let s = 1; s <= 5; s++) {
            const sy = ry - 18 + s * 6;
            path(ctx, [[rx - 13, sy], [rx + 13, sy]]);
            ctx.stroke();
          }
          ctx.restore();
        }
      } else {
        for (let r = 0; r < 12; r++) {
          const a = rand() * Math.PI * 2;
          const dist = (0.35 + rand() * 0.5) * rm.rx * W;
          const px = rx + Math.cos(a) * dist;
          const py = ry + Math.sin(a) * dist * 0.85;
          ctx.fillStyle = "rgba(38, 30, 24, 0.70)";
          dot(ctx, px + 1, py + 1, 2.1 + rand() * 2.3);
          ctx.fillStyle = "rgba(124, 106, 88, 0.80)";
          dot(ctx, px, py, 1.7 + rand() * 1.9);
        }
      }
    });
  });
}

/* ============================================================================
   2. BATTLEFIELD — Diverse Topographic Biomes (Highland, Arid, Winter, Moor),
      Varied Layouts (River Crossing, Pass, Beachhead, Crossroads), Zero Labels
============================================================================ */
export function renderTactical(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:tactical-v3`);
  const elevN = noise2D(`${seed}:tac3-h`);
  const warpN = noise2D(`${seed}:tac3-w`);

  const cols = preview ? 260 : 640;
  const rows = Math.round((cols * H) / W);

  // 4 distinct battlefield terrain palettes
  const biomeKeys = ["temperate", "arid", "winter", "moor"] as const;
  const biome = biomeKeys[Math.floor(rand() * biomeKeys.length)];
  const paletteMap: Record<typeof biome, { low: RGB; high: RGB; water: RGB; bank: RGB; contour: RGB; road: RGB }> = {
    temperate: { low: [82, 94, 66], high: [168, 156, 116], water: [64, 102, 118], bank: [62, 56, 44], contour: [48, 38, 28], road: [186, 164, 128] },
    arid: { low: [138, 104, 72], high: [194, 154, 108], water: [78, 104, 106], bank: [92, 68, 48], contour: [66, 44, 28], road: [168, 134, 96] },
    winter: { low: [122, 132, 138], high: [216, 222, 224], water: [52, 78, 98], bank: [78, 86, 92], contour: [64, 74, 84], road: [148, 142, 132] },
    moor: { low: [68, 80, 62], high: [136, 130, 98], water: [48, 76, 86], bank: [50, 48, 38], contour: [38, 36, 26], road: [152, 136, 108] },
  };
  const pal = paletteMap[biome];

  // 4 distinct battlefield topologies: 0=river crossing, 1=mountain pass/ridges, 2=coastal beachhead, 3=crossroads plateau
  const layout = Math.floor(rand() * 4);
  const hillCount = 2 + Math.floor(rand() * 5);
  const hills: Array<{ x: number; y: number; rx: number; ry: number; h: number; ang: number }> = [];
  for (let i = 0; i < hillCount; i++) {
    hills.push({
      x: 0.12 + rand() * 0.76,
      y: 0.14 + rand() * 0.72,
      rx: 0.14 + rand() * 0.18,
      ry: 0.14 + rand() * 0.18,
      h: 0.55 + rand() * 0.45,
      ang: rand() * Math.PI,
    });
  }

  const riverAngle = rand() * Math.PI;
  const riverCos = Math.cos(riverAngle);
  const riverSin = Math.sin(riverAngle);
  const riverOffset = 0.5 + (rand() - 0.5) * 0.16;
  const riverPhase = rand() * Math.PI * 2;
  const coastSide = Math.floor(rand() * 4); // 0=left, 1=right, 2=top, 3=bottom

  const heights = new Float32Array(cols * rows);
  const waterMask = new Float32Array(cols * rows);

  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const wx = warpN(x * 4.5, y * 4.5, 2) * 0.06;
      const wy = warpN(x * 4.5 + 5.2, y * 4.5 + 2.1, 2) * 0.06;
      let h = 0.22 + elevN((x + wx) * 4.2, (y + wy) * 4.2, 4) * 0.26;

      for (const hill of hills) {
        const dx = x + wx - hill.x;
        const dy = y + wy - hill.y;
        const u = (dx * Math.cos(hill.ang) + dy * Math.sin(hill.ang)) / hill.rx;
        const v = (-dx * Math.sin(hill.ang) + dy * Math.cos(hill.ang)) / hill.ry;
        const d = Math.hypot(u, v);
        if (d < 1.2) h += Math.pow(Math.max(0, 1 - d / 1.2), 1.8) * hill.h;
      }

      if (layout === 0) {
        // River crossing at arbitrary angle
        const rx = (x - 0.5) * riverCos + (y - 0.5) * riverSin + 0.5;
        const ry = -(x - 0.5) * riverSin + (y - 0.5) * riverCos + 0.5;
        const target = riverOffset + Math.sin(rx * Math.PI * 1.9 + riverPhase) * 0.09 + wx * 0.55;
        const rd = Math.abs(ry - target);
        if (rd < 0.032) {
          waterMask[k] = 1 - rd / 0.032;
          h -= waterMask[k] * 0.36;
        } else if (rd < 0.072) {
          h -= (1 - (rd - 0.032) / 0.040) * 0.14;
        }
      } else if (layout === 1) {
        // Twin steep ridges framing a central tactical pass
        const passAngle = riverAngle;
        const py = -(x - 0.5) * Math.sin(passAngle) + (y - 0.5) * Math.cos(passAngle);
        const ridgeBoost = Math.min(0.65, Math.pow(Math.abs(py) * 2.1, 1.5) * 0.58);
        h += ridgeBoost;
      } else if (layout === 2) {
        // Coastal beachhead along one randomized edge
        const edgeDist =
          coastSide === 0 ? x + wx * 0.8
            : coastSide === 1 ? 1 - x + wx * 0.8
            : coastSide === 2 ? y + wy * 0.8
            : 1 - y + wy * 0.8;
        const shore = 0.24 + Math.sin((coastSide < 2 ? y : x) * Math.PI * 2.2 + riverPhase) * 0.055;
        if (edgeDist < shore) {
          waterMask[k] = Math.min(1, (shore - edgeDist) / 0.10);
          h = 0.05;
        } else if (edgeDist < shore + 0.08) {
          h = Math.max(0.14, h * ((edgeDist - shore) / 0.08));
        }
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

      let col: RGB = mix(pal.low, pal.high, Math.max(0, Math.min(1, h * 0.92)));
      const dx = heights[right] - heights[left];
      const dy = heights[bot] - heights[top];
      const shade = Math.max(-0.36, Math.min(0.28, (-dx * 0.72 - dy * 0.72) * 24));
      col = mix(col, shade < 0 ? [28, 24, 18] : [244, 236, 214], Math.abs(shade));

      const band = 0.14;
      const onContour =
        Math.floor(h / band) !== Math.floor(heights[left] / band) ||
        Math.floor(h / band) !== Math.floor(heights[top] / band);
      if (onContour && waterMask[k] < 0.08) {
        col = mix(col, pal.contour, 0.34);
      }

      if (waterMask[k] > 0.06) {
        const w = waterMask[k];
        col = mix(col, w < 0.28 ? pal.bank : pal.water, Math.min(1, w * 1.15));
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

    // Optional organic supply road(s) — zero hardcoded army units or labels
    if (layout === 0 || layout === 3) {
      const roadCount = layout === 3 ? 2 : 1;
      for (let r = 0; r < roadCount; r++) {
        const horiz = r === 0 ? rand() < 0.55 : false;
        const yA = (0.2 + rand() * 0.6) * H;
        const yB = (0.2 + rand() * 0.6) * H;
        const xA = (0.2 + rand() * 0.6) * W;
        const xB = (0.2 + rand() * 0.6) * W;
        const mx = W * (0.4 + rand() * 0.2);
        const my = H * (0.4 + rand() * 0.2);
        ctx.save();
        ctx.beginPath();
        if (horiz) {
          ctx.moveTo(0, yA);
          ctx.quadraticCurveTo(mx, my, W, yB);
        } else {
          ctx.moveTo(xA, 0);
          ctx.quadraticCurveTo(mx, my, xB, H);
        }
        ctx.strokeStyle = "rgba(56, 44, 32, 0.48)";
        ctx.lineWidth = 9;
        ctx.stroke();
        ctx.strokeStyle = color(pal.road, 0.78);
        ctx.lineWidth = 5;
        ctx.stroke();
        ctx.restore();
      }
    }

    // 2 to 5 procedurally placed woodland clusters avoiding water
    const forestCount = 2 + Math.floor(rand() * 4);
    for (let f = 0; f < forestCount; f++) {
      const fx = 0.14 + rand() * 0.72;
      const fy = 0.16 + rand() * 0.68;
      const ki = Math.min(cols - 1, Math.floor(fx * cols));
      const kj = Math.min(rows - 1, Math.floor(fy * rows));
      if (waterMask[kj * cols + ki] > 0.1) continue;
      drawWoodlandCluster(ctx, fx * W, fy * H, 42 + rand() * 42, 30 + rand() * 28, 14 + Math.floor(rand() * 18), rand, biome);
    }
  });
}

/* ============================================================================
   3. SOLAR SYSTEM — High-Variety Stellar Classes (Single & Binary Stars),
      Varied System Framing/Tilt/Inclination, 3-9 Procedural Planets,
      Optional Rings/Moons/Belts, Zero Default Links & Zero Auto-Labels
============================================================================ */
export function renderOrbital(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:orbital-v3`);
  const nebN = noise2D(`${seed}:orb3-neb`);

  // 1. Distinct cosmic nebula palettes per seed
  const nebPalettes: Array<{ deep: RGB; mid: RGB; dustA: RGB; dustB: RGB }> = [
    { deep: [11, 10, 16], mid: [24, 18, 22], dustA: [96, 52, 38], dustB: [48, 66, 92] },     // Warm Terracotta & Indigo
    { deep: [8, 12, 18], mid: [16, 24, 34], dustA: [44, 88, 106], dustB: [76, 52, 94] },     // Deep Teal & Violet
    { deep: [14, 9, 12], mid: [28, 16, 20], dustA: [116, 48, 52], dustB: [108, 78, 42] },    // Crimson & Amber Dust
    { deep: [9, 10, 14], mid: [18, 20, 26], dustA: [64, 72, 92], dustB: [52, 62, 74] },      // Cold Obsidian Slate
  ];
  const nebPal = nebPalettes[Math.floor(rand() * nebPalettes.length)];

  // 2. Varied system center (kept comfortably in-frame), tilt angle, and orbital inclination per seed
  const frameRoll = Math.floor(rand() * 4);
  const cx = frameRoll === 0 ? W * 0.5
    : frameRoll === 1 ? W * (0.38 + rand() * 0.08)
    : frameRoll === 2 ? W * (0.54 + rand() * 0.08)
    : W * (0.44 + rand() * 0.12);
  const cy = frameRoll === 3 ? H * (0.40 + rand() * 0.20) : H * (0.46 + (rand() - 0.5) * 0.12);
  const planeTilt = (rand() - 0.5) * 1.25; // -36 deg to +36 deg rotation
  const cosT = Math.cos(planeTilt);
  const sinT = Math.sin(planeTilt);
  const aspectY = 0.44 + rand() * 0.42; // 0.44 dramatic oblique -> 0.86 near top-down

  // 3. Per-pixel cosmic FBM nebula backdrop
  const cols = preview ? 220 : 480;
  const rows = Math.round((cols * H) / W);
  const { canvas: raster, ctx: rc, img } = makeRaster(cols, rows);
  const data = img.data;
  const nebOffX = rand() * 12;
  const nebOffY = rand() * 12;
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const d = Math.hypot((x - cx / W) * 1.35, y - cy / H);
      const n1 = Math.max(0, nebN(x * 3.2 + nebOffX, y * 3.2 + nebOffY, 4));
      const n2 = Math.max(0, nebN(x * 6.8 + nebOffX + 5.1, y * 6.8 + nebOffY + 2.7, 3));
      let col: RGB = mix(nebPal.mid, nebPal.deep, Math.min(1, d * 1.35));
      col = mix(col, nebPal.dustA, n1 * 0.36);
      col = mix(col, nebPal.dustB, n2 * 0.28);
      const idx = k * 4;
      data[idx] = col[0];
      data[idx + 1] = col[1];
      data[idx + 2] = col[2];
      data[idx + 3] = 255;
    }
  }

  // 4. Star spectral class & single vs binary star system
  const starClasses: Array<{ core: RGB; mid: RGB; halo: RGB; radius: number }> = [
    { core: [255, 248, 232], mid: [244, 168, 92], halo: [184, 92, 58], radius: 16 },   // G-class Golden Sun
    { core: [255, 224, 198], mid: [228, 94, 58], halo: [152, 42, 34], radius: 26 },    // M-class Red Giant
    { core: [240, 248, 255], mid: [132, 186, 248], halo: [64, 108, 184], radius: 20 }, // B-class Blue-White Giant
    { core: [255, 238, 206], mid: [226, 134, 68], halo: [164, 72, 42], radius: 13 },   // K-class Amber Dwarf
    { core: [246, 250, 255], mid: [192, 214, 236], halo: [112, 136, 168], radius: 9 }, // Crisp White Dwarf
  ];
  const isBinary = rand() < 0.26;
  const primaryStar = starClasses[Math.floor(rand() * starClasses.length)];
  const secondaryStar = starClasses[Math.floor(rand() * starClasses.length)];

  const drawStar = (sx: number, sy: number, st: typeof primaryStar, scale = 1) => {
    const r = st.radius * scale;
    const coronaR = r * 4.4;
    const corona = ctx.createRadialGradient(sx, sy, r * 0.2, sx, sy, coronaR);
    corona.addColorStop(0, color(st.core, 1));
    corona.addColorStop(0.24, color(st.mid, 0.86));
    corona.addColorStop(0.56, color(st.halo, 0.26));
    corona.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = corona;
    dot(ctx, sx, sy, coronaR);
    ctx.fillStyle = color(st.core, 1);
    dot(ctx, sx, sy, r);
  };

  layer(scene, "terrain", () => {
    rc.putImageData(img, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.drawImage(raster, 0, 0, W, H);

    // Multi-scale crisp starfield
    const starCount = 190 + Math.floor(rand() * 140);
    for (let i = 0; i < starCount; i++) {
      const sx = rand() * W;
      const sy = rand() * H;
      const r = Math.pow(rand(), 2.6) * 1.8 + 0.35;
      ctx.fillStyle = `rgba(248, 236, 214, ${0.16 + rand() * 0.70})`;
      dot(ctx, sx, sy, r);
    }

    // Subtle rotated astrolabe graticule spokes
    const spokeCount = [8, 12, 16][Math.floor(rand() * 3)];
    ctx.save();
    ctx.strokeStyle = "rgba(218, 174, 118, 0.10)";
    ctx.lineWidth = 0.85;
    for (let a = 0; a < spokeCount; a++) {
      const ang = (a / spokeCount) * Math.PI * 2 + planeTilt;
      ctx.beginPath();
      ctx.moveTo(cx + Math.cos(ang) * 42, cy + Math.sin(ang) * 42 * aspectY);
      ctx.lineTo(cx + Math.cos(ang) * 480, cy + Math.sin(ang) * 480 * aspectY);
      ctx.stroke();
    }
    ctx.restore();

    if (isBinary) {
      const binAng = rand() * Math.PI * 2;
      const sep = 19 + rand() * 14;
      drawStar(cx - Math.cos(binAng) * sep, cy - Math.sin(binAng) * sep * aspectY, primaryStar, 0.82);
      drawStar(cx + Math.cos(binAng) * sep, cy + Math.sin(binAng) * sep * aspectY, secondaryStar, 0.62);
    } else {
      drawStar(cx, cy, primaryStar, 1);
    }
  });

  // 5. Variable 3-9 planets, optional asteroid/Kuiper belt, zero default links, zero auto-labels
  layer(scene, "routes", () => {
    const planetCount = 3 + Math.floor(rand() * 7); // 3 to 9 planets!
    const maxOrbitR = frameRoll === 0 ? 345 : 430;
    const minOrbitR = isBinary ? 78 : Math.max(54, primaryStar.radius * 3.0);

    const planetPalettes: RGB[] = [
      [188, 118, 84],  // Molten / Arid
      [82, 146, 164],  // Oceanic
      [198, 98, 66],   // Rust Desert
      [204, 166, 112], // Banded Gas Giant
      [118, 148, 182], // Ice Giant
      [96, 142, 104],  // Emerald Biosphere
      [152, 138, 162], // Outer Rock / Dwarf
      [176, 148, 124], // Ochre Super-Earth
    ];

    // Optional asteroid belt (inner, outer, or none)
    const beltMode = Math.floor(rand() * 3); // 0=none, 1=mid belt, 2=outer Kuiper belt
    if (beltMode > 0) {
      const beltR = beltMode === 1
        ? minOrbitR + (maxOrbitR - minOrbitR) * (0.38 + rand() * 0.16)
        : maxOrbitR * (0.88 + rand() * 0.08);
      const rockCount = 160 + Math.floor(rand() * 140);
      for (let i = 0; i < rockCount; i++) {
        const a = rand() * Math.PI * 2;
        const rr = beltR + (rand() - 0.5) * (18 + rand() * 16);
        const lx = Math.cos(a) * rr * 1.18;
        const ly = Math.sin(a) * rr * aspectY;
        const px = cx + lx * cosT - ly * sinT;
        const py = cy + lx * sinT + ly * cosT;
        ctx.fillStyle = `rgba(210, 184, 148, ${0.15 + rand() * 0.45})`;
        dot(ctx, px, py, 0.55 + rand() * 1.45);
      }
    }

    let ringsAssigned = 0;
    const maxRings = Math.floor(rand() * 3); // 0, 1, or 2 ringed planets

    for (let idx = 0; idx < planetCount; idx++) {
      const t = planetCount === 1 ? 0.5 : idx / (planetCount - 1);
      const r = minOrbitR + Math.pow(t, 1.08) * (maxOrbitR - minOrbitR) + (rand() - 0.5) * 10;
      const rx = r * 1.18;
      const ry = r * aspectY;

      // Rotated elliptical orbit path
      ctx.strokeStyle = "rgba(226, 182, 126, 0.21)";
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx, ry, planeTilt, 0, Math.PI * 2);
      ctx.stroke();

      const ang = rand() * Math.PI * 2;
      const ox = Math.cos(ang) * rx;
      const oy = Math.sin(ang) * ry;
      const px = cx + ox * cosT - oy * sinT;
      const py = cy + ox * sinT + oy * cosT;

      // Skip planets completely off-canvas when system center is offset
      if (px < -24 || px > W + 24 || py < -24 || py > H + 24) continue;

      const isGasGiant = t > 0.35 && t < 0.85 && rand() < 0.42;
      const pr = isGasGiant ? 12 + rand() * 8 : 5.5 + rand() * 6.5;
      const base = planetPalettes[Math.floor(rand() * planetPalettes.length)];
      const ringed = ringsAssigned < maxRings && (isGasGiant || (pr > 10 && rand() < 0.45));
      if (ringed) ringsAssigned++;
      const ringTilt = (rand() - 0.5) * 0.9;
      const ringScale = 1.9 + rand() * 0.55;

      // Physically accurate day/night lighting toward system barycenter
      const toSunX = cx - px;
      const toSunY = cy - py;
      const sunLen = Math.hypot(toSunX, toSunY) || 1;
      const lx = (toSunX / sunLen) * pr * 0.48;
      const ly = (toSunY / sunLen) * pr * 0.48;

      // Back half of planetary ring
      if (ringed) {
        ctx.save();
        ctx.strokeStyle = "rgba(228, 194, 144, 0.54)";
        ctx.lineWidth = 3.2 + rand() * 2.2;
        ctx.beginPath();
        ctx.ellipse(px, py, pr * ringScale, pr * 0.58, ringTilt, Math.PI, Math.PI * 2);
        ctx.stroke();
        ctx.restore();
      }

      // Atmospheric rim glow
      const atmo = ctx.createRadialGradient(px, py, pr * 0.7, px, py, pr * 1.45);
      atmo.addColorStop(0, color(base, 0.30));
      atmo.addColorStop(1, color(base, 0));
      ctx.fillStyle = atmo;
      dot(ctx, px, py, pr * 1.45);

      // 3D Lambertian shaded sphere with crescent shadow terminator
      const grad = ctx.createRadialGradient(px + lx, py + ly, pr * 0.12, px, py, pr);
      grad.addColorStop(0, color(mix(base, [255, 246, 228], 0.42), 1));
      grad.addColorStop(0.58, color(base, 1));
      grad.addColorStop(1, color(mix(base, [10, 8, 12], 0.86), 1));
      ctx.fillStyle = grad;
      dot(ctx, px, py, pr);

      // Front half of planetary ring
      if (ringed) {
        ctx.save();
        ctx.strokeStyle = "rgba(240, 212, 166, 0.76)";
        ctx.lineWidth = 3.4;
        ctx.beginPath();
        ctx.ellipse(px, py, pr * ringScale, pr * 0.58, ringTilt, 0, Math.PI);
        ctx.stroke();
        ctx.restore();
      }

      // 0 to 3 moons around mid/outer planets
      const moonCount = pr > 11 ? 1 + Math.floor(rand() * 3) : rand() < 0.45 ? 1 : 0;
      for (let m = 0; m < moonCount; m++) {
        const ma = rand() * Math.PI * 2;
        const mDist = pr + 8 + m * 6 + rand() * 4;
        ctx.fillStyle = "rgba(232, 222, 206, 0.82)";
        dot(ctx, px + Math.cos(ma) * mDist, py + Math.sin(ma) * mDist * 0.72, 1.5 + rand() * 1.2);
      }
    }
  });
}
