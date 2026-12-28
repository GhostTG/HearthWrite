import { dot, H, layer, noise2D, path, random, W, type RGB, type Scene } from "./engine";
import { drawMapVignette, drawWarmLightPool } from "./atlas2dCraft";

let pooledDungeonCanvas: HTMLCanvasElement | null = null;
let pooledDungeonCtx: CanvasRenderingContext2D | null = null;
let pooledDungeonImg: ImageData | null = null;
let pooledDungeonCols = 0;
let pooledDungeonRows = 0;

let pooledFieldCount = 0;
let pooledSdf: Float32Array | null = null;
let pooledRiverDist: Float32Array | null = null;
let pooledCarvedMask: Uint8Array | null = null;

function getPooledRaster(cols: number, rows: number) {
  if (!pooledDungeonCanvas) {
    pooledDungeonCanvas = document.createElement("canvas");
    pooledDungeonCtx = pooledDungeonCanvas.getContext("2d");
  }
  if (!pooledDungeonCtx) throw new Error("Raster canvas unavailable");
  if (pooledDungeonCols !== cols || pooledDungeonRows !== rows || !pooledDungeonImg) {
    pooledDungeonCanvas.width = cols;
    pooledDungeonCanvas.height = rows;
    pooledDungeonImg = pooledDungeonCtx.createImageData(cols, rows);
    pooledDungeonCols = cols;
    pooledDungeonRows = rows;
  }
  return { canvas: pooledDungeonCanvas, ctx: pooledDungeonCtx, img: pooledDungeonImg };
}

function getPooledDungeonFields(count: number) {
  if (pooledFieldCount !== count || !pooledSdf || !pooledRiverDist || !pooledCarvedMask) {
    pooledSdf = new Float32Array(count);
    pooledRiverDist = new Float32Array(count);
    pooledCarvedMask = new Uint8Array(count);
    pooledFieldCount = count;
  }
  return { sdf: pooledSdf, riverDist: pooledRiverDist, isCarvedMask: pooledCarvedMask };
}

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

  const { sdf, riverDist, isCarvedMask } = getPooledDungeonFields(cols * rows);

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

  const { canvas: raster, ctx: rc, img } = getPooledRaster(cols, rows);
  const data = img.data;
  const [wallR, wallG, wallB] = pal.wall;
  const [deepR, deepG, deepB] = pal.deep;
  const [floorDarkR, floorDarkG, floorDarkB] = pal.floorDark;
  const [floorLitR, floorLitG, floorLitB] = pal.floorLit;
  const [waterAR, waterAG, waterAB] = pal.waterA;
  const [waterBR, waterBG, waterBB] = pal.waterB;

  for (let j = 0; j < rows; j++) {
    const fj = (j / rows) * 14;
    const fjFloor = (j / rows) * 24;
    const tileY = Math.floor(j / 18);
    const rowBand = Math.floor(j / 16);
    const ox = (rowBand % 2) * 12;
    const onRowJoint = j % 16 === 0;
    const sinRow = Math.sin(j * 0.14) * 3;
    const rowOffset = j * cols;

    for (let i = 0; i < cols; i++) {
      const k = rowOffset + i;
      const d = sdf[k];
      const hash = (((i * 73856093) ^ (j * 19349663)) & 255) / 255;
      const grain = (hash - 0.5) * 0.06;
      const gAbs = grain > 0 ? grain : -grain;

      let r: number;
      let g: number;
      let b: number;

      if (d > 0) {
        const rockBand = d * 18 < 1 ? d * 18 : 1;
        const strata = floorN((i / cols) * 14, fj, 3) * 0.14;
        const wt = rockBand * 0.85 + strata;
        r = wallR + (deepR - wallR) * wt;
        g = wallG + (deepG - wallG) * wt;
        b = wallB + (deepB - wallB) * wt;

        const tileX = Math.floor(i / 18);
        const orient = (tileX * 19 + tileY * 37) & 3;
        let hPos: number;
        if (orient === 0) hPos = (i + j) % 6;
        else if (orient === 1) hPos = (i - j + 1200) % 6;
        else if (orient === 2) hPos = i % 6;
        else hPos = j % 6;

        if (d < 0.055 && hPos === 0) {
          const hatchStrength = (1 - d / 0.055) * 0.58;
          r += (12 - r) * hatchStrength;
          g += (9 - g) * hatchStrength;
          b += (7 - b) * hatchStrength;
        }
        if (d < 0.0065) {
          r += (10 - r) * 0.82;
          g += (8 - g) * 0.82;
          b += (6 - b) * 0.82;
        }
        if (grain > 0) {
          r += (120 - r) * gAbs;
          g += (102 - g) * gAbs;
          b += (86 - b) * gAbs;
        } else {
          r += (10 - r) * gAbs;
          g += (8 - g) * gAbs;
          b += (6 - b) * gAbs;
        }
      } else {
        const wallAO = -d * 46 < 1 ? -d * 46 : 1;
        const fTex = floorN((i / cols) * 24, fjFloor, 3) * 0.16;
        const ft = 0.34 + wallAO * 0.54 + fTex;
        r = floorDarkR + (floorLitR - floorDarkR) * ft;
        g = floorDarkG + (floorLitG - floorDarkG) * ft;
        b = floorDarkB + (floorLitB - floorDarkB) * ft;

        if (isCarvedMask[k] && wallAO > 0.25) {
          if (onRowJoint || (i + ox) % 24 === 0) {
            r += (26 - r) * 0.38;
            g += (22 - g) * 0.38;
            b += (18 - b) * 0.38;
          }
        }

        const rd = riverDist[k];
        if (hasRiver && rd < 0.020) {
          const wdRaw = (0.020 - rd) / 0.014;
          const wDepth = wdRaw < 1 ? wdRaw : 1;
          const ripple = Math.sin(i * 0.22 + sinRow) * 0.07;
          const wMix = wDepth * 0.72 + ripple;
          const wR = waterAR + (waterBR - waterAR) * wMix;
          const wG = waterAG + (waterBG - waterAG) * wMix;
          const wB = waterAB + (waterBB - waterAB) * wMix;
          const wf = wDepth * 1.2 < 1 ? wDepth * 1.2 : 1;
          r += (wR - r) * wf;
          g += (wG - g) * wf;
          b += (wB - b) * wf;
          if (rd > 0.0165) {
            r += (148 - r) * 0.34;
            g += (162 - g) * 0.34;
            b += (166 - b) * 0.34;
          }
        } else if (hasRiver && rd < 0.027) {
          r += (28 - r) * 0.42;
          g += (24 - g) * 0.42;
          b += (20 - b) * 0.42;
        }

        if (d > -0.0032) {
          r = 12;
          g = 9;
          b = 7;
        }
        const fg = gAbs * 0.78;
        if (grain > 0) {
          r += (174 - r) * fg;
          g += (152 - g) * fg;
          b += (128 - b) * fg;
        } else {
          r += (14 - r) * fg;
          g += (10 - g) * fg;
          b += (8 - b) * fg;
        }
      }

      const idx = k * 4;
      data[idx] = r;
      data[idx + 1] = g;
      data[idx + 2] = b;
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

      // Tier 2 2D Cave Parity: glowing bioluminescent crystal cluster & warm torchlight pool
      if (!preview) {
        drawWarmLightPool(ctx, rx, ry, rm.rx * W * 1.15, 0.26);
        if (idx % 2 === 1) {
          const cx = rx + rm.rx * W * 0.35;
          const cy = ry - rm.ry * H * 0.25;
          const cGlow = ctx.createRadialGradient(cx, cy, 1, cx, cy, 22);
          cGlow.addColorStop(0, "rgba(116, 228, 242, 0.62)");
          cGlow.addColorStop(1, "rgba(42, 148, 168, 0)");
          ctx.fillStyle = cGlow;
          dot(ctx, cx, cy, 22);
          ctx.fillStyle = "rgba(182, 246, 255, 0.92)";
          dot(ctx, cx, cy, 3.2);
        }
      }
    });
    if (!preview) drawMapVignette(ctx, W, H, 0.32);
  });
}

/* ============================================================================
   3. SOLAR SYSTEM — Phase 4 Astrophysical & Visual Overhaul:
      Deep-Space Nebula Clouds + 3-Tier Parallax Starfield with Diffraction Spikes,
      Multi-Layer Coronal Stars + Solar Flare Arcs, Faceted Lit Asteroid Belt,
      Photorealistic Procedurally Textured & Star-Shaded Planets with Rayleigh
      Rim-Light, Split Back/Front Cassini Rings & Planet Shadow on Back Ring
============================================================================ */
