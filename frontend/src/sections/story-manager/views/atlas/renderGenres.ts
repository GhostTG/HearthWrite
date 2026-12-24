import { color, dot, H, layer, mix, noise2D, path, random, W, type RGB, type Scene } from "./engine";
import { simulateSolarSystem, type SolarPlanetSpec, type SolarStarSpec } from "./solarSim";
import { drawMapVignette, drawWarmLightPool } from "./atlas2dCraft";

function hexToRgb(hex: number): RGB {
  return [(hex >> 16) & 255, (hex >> 8) & 255, hex & 255];
}

function makeRaster(cols: number, rows: number) {
  const c = document.createElement("canvas");
  c.width = cols;
  c.height = rows;
  const ctx = c.getContext("2d");
  if (!ctx) throw new Error("Raster canvas unavailable");
  return { canvas: c, ctx, img: ctx.createImageData(cols, rows) };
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
        let hPos: number;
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
export function renderOrbital(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const sim = simulateSolarSystem(seed, scene.style);
  const rand = random(`${seed}:orbital-backdrop-v4`);
  const nebN = noise2D(`${seed}:orb4-neb`);

  // 1. Distinct cosmic nebula palettes per seed (synced with solarSim)
  const nebPalettes: Array<{ deep: RGB; mid: RGB; dustA: RGB; dustB: RGB }> = [
    { deep: [9, 9, 15], mid: [20, 16, 23], dustA: [96, 52, 38], dustB: [42, 68, 94] },
    { deep: [7, 11, 17], mid: [14, 22, 33], dustA: [38, 92, 108], dustB: [76, 52, 98] },
    { deep: [13, 8, 12], mid: [26, 15, 20], dustA: [118, 52, 56], dustB: [106, 76, 44] },
    { deep: [8, 9, 14], mid: [16, 19, 27], dustA: [62, 74, 98], dustB: [56, 52, 82] },
  ];
  const nebPal = nebPalettes[sim.nebulaPaletteIndex % nebPalettes.length];

  // Sweeping cinematic low-angle 3/4 deep-space perspective (Option B approved perspective + full photorealistic craft!)
  const cx = W * 0.5;
  const cy = H * 0.49;
  const minOrbitR = sim.isBinary ? 96 : 84;
  const maxOrbitR = W * 0.38;
  const aspectY = 0.36;
  const eclipticTilt = Math.max(-0.18, Math.min(0.18, sim.planeTilt * 0.65 - 0.08));
  const cosT = Math.cos(eclipticTilt);
  const sinT = Math.sin(eclipticTilt);

  const projectOrbital = (orbitFrac: number, angle: number): [number, number] => {
    const r = minOrbitR + orbitFrac * (maxOrbitR - minOrbitR);
    const ox = Math.cos(angle) * r * 1.16;
    const oy = Math.sin(angle) * r * aspectY;
    return [cx + ox * cosT - oy * sinT, cy + ox * sinT + oy * cosT];
  };

  // Compute exact central star lighting source coordinates
  let starX = cx;
  let starY = cy;
  let secondaryStarX = cx;
  let secondaryStarY = cy;
  if (sim.isBinary && sim.secondaryStar) {
    const sep = sim.binarySepNorm * 240;
    starX = cx - Math.cos(sim.binaryAngle) * sep;
    starY = cy - Math.sin(sim.binaryAngle) * sep * aspectY;
    secondaryStarX = cx + Math.cos(sim.binaryAngle) * sep;
    secondaryStarY = cy + Math.sin(sim.binaryAngle) * sep * aspectY;
  }

  // 2. Per-pixel cosmic FBM nebula backdrop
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
      const d = Math.hypot((x - 0.5) * 1.35, y - 0.5);
      const n1 = Math.max(0, nebN(x * 3.1 + nebOffX, y * 3.1 + nebOffY, 4));
      const n2 = Math.max(0, nebN(x * 6.5 + nebOffX + 5.1, y * 6.5 + nebOffY + 2.7, 3));
      let col: RGB = mix(nebPal.mid, nebPal.deep, Math.min(1, d * 1.38));
      col = mix(col, nebPal.dustA, n1 * 0.34);
      col = mix(col, nebPal.dustB, n2 * 0.26);
      const idx = k * 4;
      data[idx] = col[0];
      data[idx + 1] = col[1];
      data[idx + 2] = col[2];
      data[idx + 3] = 255;
    }
  }

  // Helper: multi-layered glowing star corona, streamers, solar flare arcs & granulated photosphere
  const drawStar = (sx: number, sy: number, st: SolarStarSpec, scale = 1, starSeed = "primary") => {
    const sRand = random(`${seed}:star-fx:${starSeed}`);
    const r = st.radiusNorm * 220 * scale;

    ctx.save();

    // Layer 1: Wide outer atmospheric nebula bloom
    ctx.globalCompositeOperation = "screen";
    const outerR = r * 5.6;
    const outerGlow = ctx.createRadialGradient(sx, sy, r * 0.35, sx, sy, outerR);
    outerGlow.addColorStop(0, color(st.mid, 0.36));
    outerGlow.addColorStop(0.32, color(st.halo, 0.20));
    outerGlow.addColorStop(0.68, color(st.halo, 0.06));
    outerGlow.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = outerGlow;
    dot(ctx, sx, sy, outerR);

    // Layer 2: Soft radial coronal streamers
    const rayCount = preview ? 6 : 10;
    for (let i = 0; i < rayCount; i++) {
      const ang = (i / rayCount) * Math.PI * 2 + sRand() * 0.45;
      const rayLen = r * (2.2 + sRand() * 2.1);
      const halfSpread = 0.09 + sRand() * 0.09;
      const rayGrad = ctx.createRadialGradient(sx, sy, r * 0.6, sx, sy, rayLen);
      rayGrad.addColorStop(0, color(st.mid, 0.24));
      rayGrad.addColorStop(0.5, color(st.halo, 0.09));
      rayGrad.addColorStop(1, color(st.halo, 0));
      ctx.fillStyle = rayGrad;
      ctx.beginPath();
      ctx.moveTo(sx, sy);
      ctx.lineTo(sx + Math.cos(ang - halfSpread) * rayLen, sy + Math.sin(ang - halfSpread) * rayLen);
      ctx.lineTo(sx + Math.cos(ang + halfSpread) * rayLen, sy + Math.sin(ang + halfSpread) * rayLen);
      ctx.closePath();
      ctx.fill();
    }

    // Layer 3: Mid coronal plasma bloom
    const midR = r * 3.1;
    const midGlow = ctx.createRadialGradient(sx, sy, r * 0.2, sx, sy, midR);
    midGlow.addColorStop(0, color(st.core, 0.96));
    midGlow.addColorStop(0.28, color(st.mid, 0.72));
    midGlow.addColorStop(0.62, color(st.halo, 0.22));
    midGlow.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = midGlow;
    dot(ctx, sx, sy, midR);

    // Layer 4: Subtle solar flare / prominence arcs hugging the limb
    const flareCount = preview ? 2 : 3;
    for (let f = 0; f < flareCount; f++) {
      const baseAng = sRand() * Math.PI * 2;
      const span = 0.34 + sRand() * 0.32;
      const archH = r * (1.28 + sRand() * 0.36);
      const a0 = baseAng - span * 0.5;
      const a1 = baseAng + span * 0.5;
      const x0 = sx + Math.cos(a0) * (r * 0.96);
      const y0 = sy + Math.sin(a0) * (r * 0.96);
      const x1 = sx + Math.cos(a1) * (r * 0.96);
      const y1 = sy + Math.sin(a1) * (r * 0.96);
      const ctrlX = sx + Math.cos(baseAng + (sRand() - 0.5) * 0.16) * archH;
      const ctrlY = sy + Math.sin(baseAng + (sRand() - 0.5) * 0.16) * archH;

      // Outer soft flare halo
      ctx.strokeStyle = color(st.halo, 0.34);
      ctx.lineWidth = Math.max(2.2, r * 0.14);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(x0, y0);
      ctx.quadraticCurveTo(ctrlX, ctrlY, x1, y1);
      ctx.stroke();

      // Inner incandescent filament
      ctx.strokeStyle = color(mix(st.core, st.mid, 0.45), 0.72);
      ctx.lineWidth = Math.max(0.9, r * 0.055);
      ctx.beginPath();
      ctx.moveTo(x0, y0);
      ctx.quadraticCurveTo(ctrlX, ctrlY, x1, y1);
      ctx.stroke();
    }

    // Layer 5: Photosphere disc with limb darkening & convective granulation
    ctx.globalCompositeOperation = "source-over";
    ctx.save();
    ctx.beginPath();
    ctx.arc(sx, sy, r, 0, Math.PI * 2);
    ctx.clip();

    const discGrad = ctx.createRadialGradient(sx - r * 0.12, sy - r * 0.12, r * 0.08, sx, sy, r);
    discGrad.addColorStop(0, color(mix(st.core, [255, 255, 255], 0.35), 1));
    discGrad.addColorStop(0.58, color(st.core, 1));
    discGrad.addColorStop(0.88, color(st.mid, 0.98));
    discGrad.addColorStop(1, color(st.halo, 0.95));
    ctx.fillStyle = discGrad;
    ctx.fillRect(sx - r, sy - r, r * 2, r * 2);

    // Subtle surface plasma mottling
    if (!preview) {
      for (let g = 0; g < 18; g++) {
        const ga = sRand() * Math.PI * 2;
        const gd = Math.sqrt(sRand()) * r * 0.82;
        const gr = r * (0.12 + sRand() * 0.20);
        const gx = sx + Math.cos(ga) * gd;
        const gy = sy + Math.sin(ga) * gd;
        const cell = ctx.createRadialGradient(gx, gy, 0, gx, gy, gr);
        const cellCol = g % 2 === 0 ? st.core : st.mid;
        cell.addColorStop(0, color(cellCol, 0.22));
        cell.addColorStop(1, color(cellCol, 0));
        ctx.fillStyle = cell;
        dot(ctx, gx, gy, gr);
      }
    }
    ctx.restore();

    // Subtle cinema anamorphic lens flare aligned along the ecliptic plane
    ctx.save();
    ctx.translate(sx, sy);
    ctx.rotate(eclipticTilt);
    const flareW = r * 8.5;
    const fg = ctx.createLinearGradient(-flareW, 0, flareW, 0);
    fg.addColorStop(0, color(st.halo, 0));
    fg.addColorStop(0.35, color(st.mid, 0.14));
    fg.addColorStop(0.5, color(st.core, 0.42));
    fg.addColorStop(0.65, color(st.mid, 0.14));
    fg.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = fg;
    ctx.fillRect(-flareW, -Math.max(1.4, r * 0.09), flareW * 2, Math.max(2.8, r * 0.18));
    ctx.restore();

    // Crisp hot photosphere rim
    ctx.globalCompositeOperation = "screen";
    ctx.strokeStyle = color(st.core, 0.52);
    ctx.lineWidth = Math.max(0.8, r * 0.06);
    ctx.beginPath();
    ctx.arc(sx, sy, r * 0.98, 0, Math.PI * 2);
    ctx.stroke();

    ctx.restore();
  };

  // Helper: relativistic Black Hole / Singularity with tilted accretion disk, photon ring & polar jets
  const drawSingularity = (sx: number, sy: number, st: SolarStarSpec, scale = 1) => {
    const r = Math.max(16, st.radiusNorm * 200 * scale);
    const diskOuterRx = r * 4.4;
    const diskOuterRy = diskOuterRx * 0.30;

    ctx.save();
    ctx.translate(sx, sy);
    ctx.rotate(eclipticTilt);

    // 1. Relativistic polar jets (soft cyan-white plasma cones along spin axis)
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    for (const dir of [-1, 1]) {
      const jetLen = r * 6.2;
      const jetGrad = ctx.createLinearGradient(0, dir * r * 0.6, 0, dir * jetLen);
      jetGrad.addColorStop(0, "rgba(186, 224, 255, 0.52)");
      jetGrad.addColorStop(0.28, "rgba(116, 174, 246, 0.24)");
      jetGrad.addColorStop(0.7, "rgba(86, 134, 214, 0.06)");
      jetGrad.addColorStop(1, "rgba(64, 108, 192, 0)");
      ctx.fillStyle = jetGrad;
      ctx.beginPath();
      ctx.moveTo(-r * 0.14, dir * r * 0.55);
      ctx.lineTo(r * 0.14, dir * r * 0.55);
      ctx.lineTo(r * 0.95, dir * jetLen);
      ctx.lineTo(-r * 0.95, dir * jetLen);
      ctx.closePath();
      ctx.fill();

      // Core collimated beam
      const coreGrad = ctx.createLinearGradient(0, dir * r * 0.5, 0, dir * jetLen * 0.72);
      coreGrad.addColorStop(0, "rgba(240, 248, 255, 0.72)");
      coreGrad.addColorStop(0.5, "rgba(164, 210, 255, 0.20)");
      coreGrad.addColorStop(1, "rgba(164, 210, 255, 0)");
      ctx.strokeStyle = coreGrad;
      ctx.lineWidth = Math.max(1.2, r * 0.12);
      ctx.beginPath();
      ctx.moveTo(0, dir * r * 0.55);
      ctx.lineTo(0, dir * jetLen * 0.72);
      ctx.stroke();
    }
    ctx.restore();

    // 2. Wide outer accretion bloom
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    const outerBloom = ctx.createRadialGradient(0, 0, r * 0.7, 0, 0, diskOuterRx * 1.35);
    outerBloom.addColorStop(0, "rgba(255, 198, 118, 0.42)");
    outerBloom.addColorStop(0.35, "rgba(224, 104, 48, 0.22)");
    outerBloom.addColorStop(0.72, "rgba(136, 48, 28, 0.07)");
    outerBloom.addColorStop(1, "rgba(80, 28, 20, 0)");
    ctx.fillStyle = outerBloom;
    dot(ctx, 0, 0, diskOuterRx * 1.35);
    ctx.restore();

    const drawDiskHalf = (half: "back" | "front") => {
      const a0 = half === "back" ? Math.PI : 0;
      const a1 = half === "back" ? Math.PI * 2 : Math.PI;
      const alphaScale = half === "front" ? 1.0 : 0.76;
      const bands: Array<{ frac: number; width: number; col: RGB; alpha: number }> = [
        { frac: 1.00, width: r * 0.40, col: [152, 54, 28], alpha: 0.34 * alphaScale },
        { frac: 0.84, width: r * 0.36, col: [216, 94, 42], alpha: 0.56 * alphaScale },
        { frac: 0.68, width: r * 0.30, col: [248, 152, 68], alpha: 0.76 * alphaScale },
        { frac: 0.54, width: r * 0.22, col: [255, 208, 126], alpha: 0.88 * alphaScale },
        { frac: 0.42, width: r * 0.14, col: [255, 244, 212], alpha: 0.94 * alphaScale },
      ];
      ctx.save();
      ctx.globalCompositeOperation = "screen";
      for (const b of bands) {
        ctx.strokeStyle = color(b.col, b.alpha);
        ctx.lineWidth = Math.max(1.2, b.width);
        ctx.beginPath();
        ctx.ellipse(0, 0, diskOuterRx * b.frac, diskOuterRy * b.frac, 0, a0, a1);
        ctx.stroke();
      }
      ctx.restore();
    };

    // 3. Back half of accretion disk
    drawDiskHalf("back");

    // 4. Gravitationally lensed upper & lower light arches (Gargantua-style light bending)
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    const lensBands: Array<{ radMult: number; width: number; col: RGB; alpha: number }> = [
      { radMult: 1.34, width: r * 0.24, col: [228, 118, 52], alpha: 0.44 },
      { radMult: 1.18, width: r * 0.16, col: [255, 198, 118], alpha: 0.68 },
      { radMult: 1.07, width: r * 0.08, col: [255, 244, 214], alpha: 0.86 },
    ];
    for (const lb of lensBands) {
      ctx.strokeStyle = color(lb.col, lb.alpha);
      ctx.lineWidth = Math.max(1, lb.width);
      ctx.beginPath();
      ctx.arc(0, 0, r * lb.radMult, Math.PI * 1.04, Math.PI * 1.96);
      ctx.stroke();
      // Subtle lower lensed echo
      ctx.strokeStyle = color(lb.col, lb.alpha * 0.42);
      ctx.lineWidth = Math.max(0.8, lb.width * 0.65);
      ctx.beginPath();
      ctx.arc(0, 0, r * (lb.radMult * 0.96), Math.PI * 0.08, Math.PI * 0.92);
      ctx.stroke();
    }
    ctx.restore();

    // 5. Pitch-black Event Horizon + razor-sharp photon ring
    ctx.fillStyle = "#020205";
    dot(ctx, 0, 0, r * 0.96);

    ctx.save();
    ctx.globalCompositeOperation = "screen";
    ctx.strokeStyle = "rgba(255, 236, 192, 0.92)";
    ctx.lineWidth = Math.max(1.2, r * 0.07);
    ctx.beginPath();
    ctx.arc(0, 0, r * 0.99, 0, Math.PI * 2);
    ctx.stroke();
    ctx.restore();

    // 6. Front half of accretion disk sweeping cleanly across the event horizon
    drawDiskHalf("front");

    ctx.restore();
  };

  // Helper: draw concentric ring bands with Cassini division gap (half: "back" | "front")
  const drawPlanetRingHalf = (
    px: number,
    py: number,
    pr: number,
    p: SolarPlanetSpec,
    half: "back" | "front",
    sunDirX: number,
    sunDirY: number,
  ) => {
    const startAng = half === "back" ? Math.PI : 0;
    const endAng = half === "back" ? Math.PI * 2 : Math.PI;
    // Exact low-angle ecliptic plane alignment (±5° natural axial wobble — zero conflicting perspective!)
    const tilt = eclipticTilt + Math.max(-0.09, Math.min(0.09, p.ringTilt * 0.14));
    const outerRx = pr * p.ringScale * 1.12;
    const outerRy = outerRx * aspectY;
    const ringWarm: RGB = mix(p.baseColor, [242, 224, 194], 0.56);
    const ringBright: RGB = mix(p.baseColor, [252, 240, 218], 0.72);
    const ringDust: RGB = mix(p.baseColor, [164, 146, 128], 0.45);
    const alphaBoost = half === "front" ? 1.0 : 0.74;

    ctx.save();
    ctx.translate(px, py);
    ctx.rotate(tilt);

    // Concentric bands: inner C-ring (faint), main B-ring (bright), Cassini gap (skipped), outer A-ring
    const bands: Array<{ frac: number; width: number; col: RGB; alpha: number }> = [
      { frac: 0.62, width: pr * 0.14, col: ringDust, alpha: 0.22 * alphaBoost },
      { frac: 0.74, width: pr * 0.20, col: ringBright, alpha: 0.68 * alphaBoost },
      { frac: 0.83, width: pr * 0.11, col: ringWarm, alpha: 0.54 * alphaBoost },
      // Cassini division dark gap sits around 0.88..0.92
      { frac: 0.96, width: pr * 0.15, col: ringWarm, alpha: 0.46 * alphaBoost },
      { frac: 1.04, width: pr * 0.06, col: ringDust, alpha: 0.28 * alphaBoost },
    ];

    for (const b of bands) {
      ctx.strokeStyle = color(b.col, b.alpha);
      ctx.lineWidth = Math.max(0.85, b.width);
      ctx.beginPath();
      ctx.ellipse(0, 0, outerRx * b.frac, outerRy * b.frac, 0, startAng, endAng);
      ctx.stroke();
    }

    // Subtle planet shadow cast across the back ring away from the central star
    if (half === "back") {
      // Transform anti-solar direction into the ring's local rotated frame
      const antiX = -sunDirX;
      const antiY = -sunDirY;
      const cosR = Math.cos(-tilt);
      const sinR = Math.sin(-tilt);
      const localAntiX = antiX * cosR - antiY * sinR;
      const localAntiY = antiX * sinR + antiY * cosR;
      const shLen = outerRx * 1.25;
      const perpX = -localAntiY;
      const perpY = localAntiX;

      ctx.save();
      // Clip shadow to the back-ring annulus so it never bleeds into open space
      ctx.beginPath();
      ctx.ellipse(0, 0, outerRx * 1.08, outerRy * 1.08, 0, Math.PI, Math.PI * 2);
      ctx.ellipse(0, 0, outerRx * 0.54, outerRy * 0.54, 0, Math.PI * 2, Math.PI, true);
      ctx.closePath();
      ctx.clip();

      const shGrad = ctx.createLinearGradient(0, 0, localAntiX * shLen, localAntiY * shLen);
      shGrad.addColorStop(0, "rgba(4, 5, 11, 0.84)");
      shGrad.addColorStop(0.65, "rgba(4, 5, 11, 0.66)");
      shGrad.addColorStop(1, "rgba(4, 5, 11, 0)");
      ctx.fillStyle = shGrad;
      ctx.beginPath();
      ctx.moveTo(perpX * pr * 0.92, perpY * pr * 0.92);
      ctx.lineTo(-perpX * pr * 0.92, -perpY * pr * 0.92);
      ctx.lineTo(-perpX * pr * 1.15 + localAntiX * shLen, -perpY * pr * 1.15 + localAntiY * shLen);
      ctx.lineTo(perpX * pr * 1.15 + localAntiX * shLen, perpY * pr * 1.15 + localAntiY * shLen);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
    }

    ctx.restore();
  };

  // Helper: procedural clipped surface texture per planet kind (zero flat vector circles!)
  const drawPlanetSurface = (px: number, py: number, pr: number, p: SolarPlanetSpec, sunDirX: number, sunDirY: number) => {
    const pRand = random(`${seed}:planet-surf:${p.index}:${p.texSeed}`);
    const base = p.baseColor;
    const axialTilt = p.hasRing ? p.ringTilt : (pRand() - 0.5) * 0.7;

    ctx.save();
    ctx.translate(px, py);
    ctx.rotate(axialTilt);

    // Base sphere fill
    ctx.fillStyle = color(base, 1);
    ctx.fillRect(-pr - 2, -pr - 2, pr * 2 + 4, pr * 2 + 4);

    if (p.kind === "gas") {
      // Swirling horizontal atmospheric bands + anticyclonic storm oval
      const bandColors: RGB[] = [
        mix(base, [244, 224, 186], 0.45),
        mix(base, [156, 94, 58], 0.42),
        mix(base, [232, 202, 152], 0.25),
        mix(base, [108, 72, 52], 0.48),
        mix(base, [218, 174, 124], 0.30),
        mix(base, [138, 86, 62], 0.38),
      ];
      const bandCount = 8;
      for (let b = 0; b < bandCount; b++) {
        const y0 = -pr + (b / bandCount) * (pr * 2);
        const bh = (pr * 2) / bandCount;
        const bCol = bandColors[(b + (p.texSeed % bandColors.length)) % bandColors.length];
        const phase = pRand() * Math.PI * 2;
        const waveAmp = pr * (0.04 + pRand() * 0.05);

        ctx.fillStyle = color(bCol, 0.78);
        ctx.beginPath();
        ctx.moveTo(-pr * 1.15, y0);
        for (let sx = -pr * 1.15; sx <= pr * 1.15; sx += Math.max(2.5, pr * 0.22)) {
          const wy = y0 + Math.sin(sx * 0.14 + phase) * waveAmp;
          ctx.lineTo(sx, wy);
        }
        ctx.lineTo(pr * 1.15, y0 + bh * 1.12);
        for (let sx = pr * 1.15; sx >= -pr * 1.15; sx -= Math.max(2.5, pr * 0.22)) {
          const wy = y0 + bh * 1.05 + Math.cos(sx * 0.16 + phase + 1.1) * waveAmp * 0.85;
          ctx.lineTo(sx, wy);
        }
        ctx.closePath();
        ctx.fill();
      }

      // Anticyclonic storm oval (Great Red Spot style)
      const stormX = (pRand() - 0.5) * pr * 0.72;
      const stormY = (pRand() < 0.5 ? 1 : -1) * pr * (0.22 + pRand() * 0.24);
      const stormRx = pr * (0.24 + pRand() * 0.11);
      const stormRy = stormRx * 0.56;
      const stormOuter = mix(base, [176, 78, 48], 0.62);
      const stormInner = mix(base, [246, 206, 158], 0.55);

      ctx.fillStyle = color(stormOuter, 0.72);
      ctx.beginPath();
      ctx.ellipse(stormX, stormY, stormRx, stormRy, (pRand() - 0.5) * 0.18, 0, Math.PI * 2);
      ctx.fill();

      ctx.fillStyle = color(stormInner, 0.65);
      ctx.beginPath();
      ctx.ellipse(stormX + stormRx * 0.06, stormY, stormRx * 0.54, stormRy * 0.52, 0, 0, Math.PI * 2);
      ctx.fill();
    } else if (p.kind === "ice") {
      // Soft methane zonal bands + pale polar hood + high-altitude cirrus wisps
      const bands: RGB[] = [
        mix(base, [196, 226, 248], 0.45),
        mix(base, [72, 114, 168], 0.42),
        mix(base, [154, 198, 232], 0.35),
        mix(base, [58, 96, 148], 0.48),
      ];
      for (let b = 0; b < 6; b++) {
        const y0 = -pr + (b / 6) * (pr * 2);
        const bh = (pr * 2) / 6;
        ctx.fillStyle = color(bands[b % bands.length], 0.62);
        ctx.fillRect(-pr * 1.1, y0, pr * 2.2, bh * 1.05);
      }
      // Methane cirrus streaks
      ctx.strokeStyle = "rgba(232, 246, 255, 0.42)";
      ctx.lineWidth = Math.max(0.8, pr * 0.08);
      for (let c = 0; c < 4; c++) {
        const cyOff = (pRand() - 0.5) * pr * 1.15;
        const cxOff = (pRand() - 0.5) * pr * 0.65;
        const len = pr * (0.35 + pRand() * 0.42);
        ctx.beginPath();
        ctx.moveTo(cxOff - len * 0.5, cyOff);
        ctx.quadraticCurveTo(cxOff, cyOff + (pRand() - 0.5) * pr * 0.16, cxOff + len * 0.5, cyOff);
        ctx.stroke();
      }
      // Subtle polar frost hood
      ctx.fillStyle = "rgba(226, 242, 255, 0.36)";
      ctx.beginPath();
      ctx.ellipse(0, -pr * 0.86, pr * 0.72, pr * 0.28, 0, 0, Math.PI * 2);
      ctx.fill();
    } else if (p.kind === "ocean") {
      // Deep ocean bathymetry + mottled continental landmasses + polar ice caps + cloud wisps
      const deepSea = mix(base, [26, 62, 92], 0.55);
      const shallowSea = mix(base, [96, 186, 198], 0.35);
      const oceanGrad = ctx.createRadialGradient(-pr * 0.2, -pr * 0.2, pr * 0.1, 0, 0, pr);
      oceanGrad.addColorStop(0, color(shallowSea, 1));
      oceanGrad.addColorStop(1, color(deepSea, 1));
      ctx.fillStyle = oceanGrad;
      ctx.fillRect(-pr - 1, -pr - 1, pr * 2 + 2, pr * 2 + 2);

      // Mottled continental patches
      const landCount = 5 + Math.floor(pRand() * 3);
      for (let c = 0; c < landCount; c++) {
        const lx = (pRand() - 0.5) * pr * 1.35;
        const ly = (pRand() - 0.5) * pr * 1.15;
        const lr = pr * (0.22 + pRand() * 0.28);
        const verts = 7;
        const landCol: RGB = c % 2 === 0 ? [108, 138, 86] : [148, 136, 94];
        ctx.fillStyle = color(landCol, 0.88);
        ctx.beginPath();
        for (let v = 0; v < verts; v++) {
          const va = (v / verts) * Math.PI * 2;
          const vr = lr * (0.62 + pRand() * 0.58);
          const vx = lx + Math.cos(va) * vr;
          const vy = ly + Math.sin(va) * vr * 0.82;
          if (v === 0) ctx.moveTo(vx, vy);
          else ctx.lineTo(vx, vy);
        }
        ctx.closePath();
        ctx.fill();
      }

      // Polar ice caps
      ctx.fillStyle = "rgba(238, 246, 252, 0.82)";
      ctx.beginPath();
      ctx.ellipse(0, -pr * 0.90, pr * 0.62, pr * 0.24, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.beginPath();
      ctx.ellipse(0, pr * 0.92, pr * 0.54, pr * 0.20, 0, 0, Math.PI * 2);
      ctx.fill();

      // Swirling translucent white cloud wisps
      ctx.strokeStyle = "rgba(248, 252, 255, 0.44)";
      ctx.lineWidth = Math.max(0.9, pr * 0.10);
      ctx.lineCap = "round";
      for (let cl = 0; cl < 5; cl++) {
        const cyOff = (pRand() - 0.5) * pr * 1.25;
        const cxOff = (pRand() - 0.5) * pr * 0.85;
        const len = pr * (0.32 + pRand() * 0.48);
        ctx.beginPath();
        ctx.moveTo(cxOff - len * 0.5, cyOff);
        ctx.bezierCurveTo(
          cxOff - len * 0.16,
          cyOff - pr * 0.14,
          cxOff + len * 0.16,
          cyOff + pr * 0.14,
          cxOff + len * 0.5,
          cyOff - pr * 0.04,
        );
        ctx.stroke();
      }
    } else if (p.kind === "arid") {
      // Mottled desert highlands, canyon basins & rust-ochre dust bands
      const duneCount = 6;
      for (let d = 0; d < duneCount; d++) {
        const dx = (pRand() - 0.5) * pr * 1.3;
        const dy = (pRand() - 0.5) * pr * 1.3;
        const dr = pr * (0.25 + pRand() * 0.34);
        const col = d % 2 === 0 ? mix(base, [118, 54, 34], 0.52) : mix(base, [236, 174, 118], 0.44);
        ctx.fillStyle = color(col, 0.54);
        ctx.beginPath();
        ctx.ellipse(dx, dy, dr, dr * (0.55 + pRand() * 0.35), (pRand() - 0.5) * 0.6, 0, Math.PI * 2);
        ctx.fill();
      }
      // Subtle polar frost cap
      ctx.fillStyle = "rgba(240, 228, 214, 0.52)";
      ctx.beginPath();
      ctx.ellipse(0, -pr * 0.92, pr * 0.44, pr * 0.16, 0, 0, Math.PI * 2);
      ctx.fill();
    } else {
      // Rocky world: mottled regolith patches + shaded impact craters
      for (let m = 0; m < 6; m++) {
        const mx = (pRand() - 0.5) * pr * 1.3;
        const my = (pRand() - 0.5) * pr * 1.3;
        const mr = pr * (0.24 + pRand() * 0.32);
        const col = m % 2 === 0 ? mix(base, [86, 78, 72], 0.48) : mix(base, [212, 198, 184], 0.34);
        ctx.fillStyle = color(col, 0.52);
        dot(ctx, mx, my, mr);
      }
      // Shaded impact craters oriented to starlight
      const cosA = Math.cos(-axialTilt);
      const sinA = Math.sin(-axialTilt);
      const localSunX = sunDirX * cosA - sunDirY * sinA;
      const localSunY = sunDirX * sinA + sunDirY * cosA;
      const craterCount = 5;
      for (let cr = 0; cr < craterCount; cr++) {
        const ca = pRand() * Math.PI * 2;
        const cd = Math.sqrt(pRand()) * pr * 0.68;
        const cxC = Math.cos(ca) * cd;
        const cyC = Math.sin(ca) * cd;
        const cRad = Math.max(1.2, pr * (0.09 + pRand() * 0.11));
        ctx.fillStyle = "rgba(38, 32, 28, 0.48)";
        dot(ctx, cxC, cyC, cRad);
        ctx.strokeStyle = "rgba(236, 224, 210, 0.40)";
        ctx.lineWidth = Math.max(0.55, cRad * 0.24);
        ctx.beginPath();
        ctx.arc(cxC - localSunX * cRad * 0.22, cyC - localSunY * cRad * 0.22, cRad * 0.88, 0, Math.PI * 2);
        ctx.stroke();
      }
    }

    ctx.restore();
  };

  layer(scene, "terrain", () => {
    rc.putImageData(img, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.drawImage(raster, 0, 0, W, H);

    // 2b. 3 soft, seed-varied radial nebula clouds (deep teal-indigo, warm copper-rose, violet-slate)
    const cloudSpecs: Array<{ col: RGB; radius: number; alpha: number }> = [
      { col: [34, 108, 128], radius: 340, alpha: 0.22 }, // Deep teal-indigo
      { col: [176, 86, 68], radius: 310, alpha: 0.18 },  // Warm copper-rose
      { col: [98, 76, 138], radius: 350, alpha: 0.19 },  // Violet-slate
    ];
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    for (let c = 0; c < cloudSpecs.length; c++) {
      const spec = cloudSpecs[c];
      const nx = (0.16 + rand() * 0.68) * W;
      const ny = (0.14 + rand() * 0.72) * H;
      const nr = spec.radius * (0.78 + rand() * 0.48);
      const nebCloud = ctx.createRadialGradient(nx, ny, nr * 0.05, nx, ny, nr);
      nebCloud.addColorStop(0, color(spec.col, spec.alpha));
      nebCloud.addColorStop(0.45, color(spec.col, spec.alpha * 0.42));
      nebCloud.addColorStop(1, color(spec.col, 0));
      ctx.fillStyle = nebCloud;
      dot(ctx, nx, ny, nr);
    }
    ctx.restore();

    // 2c. 3-Tier Parallax Starfield
    // Tier 1: Distant faint dust stars
    const dustCount = preview ? 130 : 260;
    for (let i = 0; i < dustCount; i++) {
      const sx = rand() * W;
      const sy = rand() * H;
      const r = 0.28 + rand() * 0.42;
      const tint = rand();
      const rgb: RGB = tint < 0.35 ? [196, 214, 246] : tint < 0.7 ? [246, 236, 218] : [236, 208, 186];
      ctx.fillStyle = color(rgb, 0.14 + rand() * 0.26);
      dot(ctx, sx, sy, r);
    }

    // Tier 2: Crisp mid-depth stars with subtle spectral tint
    const midCount = preview ? 48 : 96;
    for (let i = 0; i < midCount; i++) {
      const sx = rand() * W;
      const sy = rand() * H;
      const r = 0.65 + Math.pow(rand(), 1.8) * 0.85;
      const tint = rand();
      const rgb: RGB = tint < 0.34 ? [190, 218, 255] : tint < 0.72 ? [252, 242, 224] : [252, 208, 158];
      ctx.fillStyle = color(rgb, 0.48 + rand() * 0.40);
      dot(ctx, sx, sy, r);
      if (r > 1.05) {
        ctx.fillStyle = color(rgb, 0.14);
        dot(ctx, sx, sy, r * 2.4);
      }
    }

    // Tier 3: Subtle distant bright stars (soft atmospheric pinpoints — no competing giant cross-flares!)
    const brightCount = preview ? 5 : 9;
    ctx.save();
    for (let i = 0; i < brightCount; i++) {
      const sx = (0.04 + rand() * 0.92) * W;
      const sy = (0.05 + rand() * 0.90) * H;
      if (Math.hypot(sx - cx, sy - cy) < 95) continue;
      const isBlue = rand() < 0.55;
      const coreRgb: RGB = isBlue ? [224, 240, 255] : [252, 238, 212];
      const haloRgb: RGB = isBlue ? [116, 172, 246] : [236, 178, 114];
      const r = 1.0 + rand() * 0.55;

      ctx.globalCompositeOperation = "screen";
      const glow = ctx.createRadialGradient(sx, sy, 0.2, sx, sy, r * 3.8);
      glow.addColorStop(0, color(coreRgb, 0.78));
      glow.addColorStop(0.4, color(haloRgb, 0.24));
      glow.addColorStop(1, color(haloRgb, 0));
      ctx.fillStyle = glow;
      dot(ctx, sx, sy, r * 3.8);

      ctx.globalCompositeOperation = "source-over";
      ctx.fillStyle = color([255, 255, 255], 0.92);
      dot(ctx, sx, sy, r * 0.65);
    }
    ctx.restore();

    // Subtle distant background stars complete; central stars & planets render depth-sorted in the routes layer!
  });

  // 3. True 3D Depth-Sorted Low-Angle Cinematic Orrery (HUD -> Habitable Zone -> Back Belt -> Depth-Sorted Stars + Planets -> Front Belt -> Transit & Callouts!)
  layer(scene, "routes", () => {
    // 3a-0. Subtle Sci-Fi Astrogation Ecliptic Reticle & Polar Spokes
    if (!preview) {
      ctx.save();
      ctx.strokeStyle = sim.isSingularity ? "rgba(214, 152, 112, 0.065)" : "rgba(148, 194, 236, 0.065)";
      ctx.lineWidth = 0.75;
      for (let spoke = 0; spoke < 12; spoke++) {
        const ang = (spoke / 12) * Math.PI * 2;
        const [x0, y0] = projectOrbital(0.02, ang);
        const [x1, y1] = projectOrbital(1.06, ang);
        ctx.beginPath();
        ctx.moveTo(x0, y0);
        ctx.lineTo(x1, y1);
        ctx.stroke();
      }
      // Subtle AU / Gravitational Radius distance ticks along right ecliptic axis
      const tickFracs = [0.22, 0.52, 0.82, 1.02];
      const tickLabels = sim.isSingularity
        ? ["40 RG", "120 RG", "260 RG", "420 RG"]
        : ["0.5 AU", "1.2 AU", "2.8 AU", "5.2 AU"];
      ctx.font = '600 8px "DM Sans", ui-monospace, monospace';
      ctx.textAlign = "left";
      ctx.textBaseline = "middle";
      for (let ti = 0; ti < tickFracs.length; ti++) {
        const [tx, ty] = projectOrbital(tickFracs[ti], 0.02);
        ctx.strokeStyle = sim.isSingularity ? "rgba(232, 174, 126, 0.28)" : "rgba(164, 208, 244, 0.26)";
        ctx.lineWidth = 0.9;
        ctx.beginPath();
        ctx.moveTo(tx, ty - 3.5);
        ctx.lineTo(tx, ty + 3.5);
        ctx.stroke();
        ctx.fillStyle = sim.isSingularity ? "rgba(232, 178, 134, 0.42)" : "rgba(176, 214, 246, 0.42)";
        ctx.fillText(tickLabels[ti], tx + 4, ty - 7);
      }
      ctx.restore();
    }

    // 3a-1. Habitable (Goldilocks) Zone translucent emerald-cyan elliptical band
    if (sim.habitableMaxFrac > sim.habitableMinFrac) {
      const innerR = minOrbitR + sim.habitableMinFrac * (maxOrbitR - minOrbitR);
      const outerR = minOrbitR + sim.habitableMaxFrac * (maxOrbitR - minOrbitR);
      ctx.save();
      ctx.beginPath();
      ctx.ellipse(cx, cy, outerR * 1.16, outerR * aspectY, eclipticTilt, 0, Math.PI * 2);
      ctx.ellipse(cx, cy, innerR * 1.16, innerR * aspectY, eclipticTilt, 0, Math.PI * 2, true);
      ctx.fillStyle = "rgba(72, 198, 164, 0.075)";
      ctx.fill("evenodd");

      ctx.setLineDash([4, 5]);
      ctx.strokeStyle = "rgba(96, 224, 188, 0.22)";
      ctx.lineWidth = 0.8;
      ctx.beginPath();
      ctx.ellipse(cx, cy, innerR * 1.16, innerR * aspectY, eclipticTilt, 0, Math.PI * 2);
      ctx.stroke();
      ctx.beginPath();
      ctx.ellipse(cx, cy, outerR * 1.16, outerR * aspectY, eclipticTilt, 0, Math.PI * 2);
      ctx.stroke();
      ctx.setLineDash([]);

      if (!preview) {
        const hzMidFrac = (sim.habitableMinFrac + sim.habitableMaxFrac) * 0.5;
        const [hzX, hzY] = projectOrbital(hzMidFrac, -Math.PI * 0.34);
        ctx.font = '600 8px "DM Sans", ui-monospace, monospace';
        ctx.fillStyle = "rgba(116, 232, 198, 0.56)";
        ctx.textAlign = "center";
        ctx.fillText("HABITABLE ZONE", hzX, hzY - 5);
      }
      ctx.restore();
    }

    // 3a-2. Orbital ellipses in cool spectral silver-blue aligned to exact low-angle ecliptic plane
    for (const p of sim.planets) {
      const r = minOrbitR + p.orbitFrac * (maxOrbitR - minOrbitR);
      const rx = r * 1.16;
      const ry = r * aspectY;
      ctx.strokeStyle = sim.isSingularity ? "rgba(224, 174, 138, 0.16)" : "rgba(170, 204, 238, 0.17)";
      ctx.lineWidth = 0.9;
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx, ry, eclipticTilt, 0, Math.PI * 2);
      ctx.stroke();
    }

    // 3a-3. Interplanetary Transit Arcs (connecting inhabited worlds & Jump-Gate Conduits)
    if (!preview && (sim.style === "frontier" || sim.planets.some((pl) => pl.kind === "ocean"))) {
      const hubs: Array<[number, number]> = [];
      for (const p of sim.planets) {
        if (p.kind === "ocean" || (sim.style === "frontier" && p.index <= 2)) {
          hubs.push(projectOrbital(p.orbitFrac, p.angle));
        }
      }
      for (const g of sim.jumpGates) {
        hubs.push(projectOrbital(g.orbitFrac, g.angle));
      }
      if (hubs.length >= 2) {
        ctx.save();
        ctx.setLineDash([4, 4]);
        ctx.strokeStyle = sim.style === "frontier" ? "rgba(104, 218, 242, 0.42)" : "rgba(232, 184, 118, 0.28)";
        ctx.lineWidth = 1.05;
        for (let hi = 0; hi < hubs.length - 1; hi++) {
          const [x0, y0] = hubs[hi];
          const [x1, y1] = hubs[hi + 1];
          const mx = (x0 + x1) * 0.5;
          const my = (y0 + y1) * 0.5 - 26;
          ctx.beginPath();
          ctx.moveTo(x0, y0);
          ctx.quadraticCurveTo(mx, my, x1, y1);
          ctx.stroke();
        }
        ctx.setLineDash([]);
        ctx.restore();
      }
    }

    const drawBeltHalf = (side: "back" | "front") => {
      if (!sim.belt.enabled) return;
      const beltR = minOrbitR + sim.belt.orbitFrac * (maxOrbitR - minOrbitR);
      const beltW = sim.belt.widthFrac * (maxOrbitR - minOrbitR);

      const astRand = random(`${seed}:belt-shards:${side}`);
      for (const ast of sim.belt.asteroids) {
        const isFront = Math.sin(ast.angle) >= 0;
        if ((side === "front") !== isFront) continue;

        const rr = beltR + ast.radialJitter * beltW;
        const lx = Math.cos(ast.angle) * rr * 1.16;
        const ly = Math.sin(ast.angle) * rr * aspectY;
        const px = cx + lx * cosT - ly * sinT;
        const py = cy + lx * sinT + ly * cosT;

        const toSunX = starX - px;
        const toSunY = starY - py;
        const sLen = Math.hypot(toSunX, toSunY) || 1;
        const sdx = toSunX / sLen;
        const sdy = toSunY / sLen;

        const depthFrac = Math.max(0, Math.min(1, (py - (cy - maxOrbitR * aspectY)) / Math.max(1, maxOrbitR * aspectY * 2)));
        const shardR = (0.8 + ast.scale * 1.3) * (0.72 + depthFrac * 0.65);
        const verts = 5;
        const rot = astRand() * Math.PI * 2;
        const pts: Array<[number, number]> = [];
        for (let v = 0; v < verts; v++) {
          const va = rot + (v / verts) * Math.PI * 2 + (astRand() - 0.5) * 0.32;
          const vr = shardR * (0.58 + astRand() * 0.62);
          pts.push([px + Math.cos(va) * vr, py + Math.sin(va) * vr]);
        }

        const rockGrad = ctx.createLinearGradient(
          px + sdx * shardR,
          py + sdy * shardR,
          px - sdx * shardR,
          py - sdy * shardR,
        );
        rockGrad.addColorStop(0, "rgba(232, 206, 174, 0.88)");
        rockGrad.addColorStop(0.45, "rgba(136, 118, 102, 0.78)");
        rockGrad.addColorStop(1, "rgba(38, 32, 30, 0.82)");

        ctx.fillStyle = rockGrad;
        path(ctx, pts, true);
        ctx.fill();

        ctx.strokeStyle = "rgba(255, 236, 204, 0.52)";
        ctx.lineWidth = 0.55;
        ctx.beginPath();
        ctx.arc(px, py, shardR * 0.86, Math.atan2(sdy, sdx) - 0.85, Math.atan2(sdy, sdx) + 0.85);
        ctx.stroke();
      }
    };

    // 3b. Far-side asteroid belt behind the stars & foreground planets
    drawBeltHalf("back");

    // 3c. True depth-sorted render queue interleaving Stars & Planets by Y!
    type DepthEntity =
      | { kind: "star"; y: number; sx: number; sy: number; st: SolarStarSpec; scale: number; tag: string }
      | { kind: "planet"; y: number; px: number; py: number; p: SolarPlanetSpec };

    const entities: DepthEntity[] = [];
    if (sim.isBinary && sim.secondaryStar) {
      entities.push({ kind: "star", y: starY, sx: starX, sy: starY, st: sim.primaryStar, scale: 0.86, tag: "primary" });
      entities.push({ kind: "star", y: secondaryStarY, sx: secondaryStarX, sy: secondaryStarY, st: sim.secondaryStar, scale: 0.68, tag: "secondary" });
    } else {
      entities.push({ kind: "star", y: starY, sx: starX, sy: starY, st: sim.primaryStar, scale: 1.05, tag: "primary" });
    }
    for (const p of sim.planets) {
      const [px, py] = projectOrbital(p.orbitFrac, p.angle);
      entities.push({ kind: "planet", y: py, px, py, p });
    }
    entities.sort((a, b) => a.y - b.y);

    for (const ent of entities) {
      if (ent.kind === "star") {
        if (sim.isSingularity) {
          drawSingularity(ent.sx, ent.sy, ent.st, ent.scale);
        } else {
          drawStar(ent.sx, ent.sy, ent.st, ent.scale, ent.tag);
        }
        continue;
      }
      const { p, px, py } = ent;
      const atmoRgb = hexToRgb(p.atmoHex);
      // Strong true low-angle perspective foreshortening (0.68x far side -> 1.44x dramatic foreground!)
      const depthFrac = Math.max(0, Math.min(1, (py - (cy - maxOrbitR * aspectY)) / Math.max(1, maxOrbitR * aspectY * 2)));
      const pr = p.radiusNorm * 320 * (0.68 + depthFrac * 0.76);

      if (!preview) {
        const trailSteps = 18;
        const trailSpan = 0.62;
        for (let s = 0; s < trailSteps; s++) {
          const t0 = s / trailSteps;
          const t1 = (s + 1) / trailSteps;
          const [x0, y0] = projectOrbital(p.orbitFrac, p.angle - t0 * trailSpan);
          const [x1, y1] = projectOrbital(p.orbitFrac, p.angle - t1 * trailSpan);
          ctx.strokeStyle = color(atmoRgb, (1 - t0) * (0.28 + depthFrac * 0.24));
          ctx.lineWidth = (1.1 + depthFrac * 1.1) * (1 - t0 * 0.65);
          ctx.beginPath();
          ctx.moveTo(x0, y0);
          ctx.lineTo(x1, y1);
          ctx.stroke();
        }
      }

      // Exact vector from central star (starX, starY) to planet (px, py)
      const toSunX = starX - px;
      const toSunY = starY - py;
      const sunDist = Math.hypot(toSunX, toSunY) || 1;
      const sunDirX = toSunX / sunDist;
      const sunDirY = toSunY / sunDist;
      const sunAngle = Math.atan2(sunDirY, sunDirX);

      // 1. Back half of ring (behind planet sphere) + cast planet shadow across back ring
      if (p.hasRing) {
        drawPlanetRingHalf(px, py, pr, p, "back", sunDirX, sunDirY);
      }

      // 2. Soft outer atmospheric scatter glow biased toward sun-facing limb
      ctx.save();
      ctx.globalCompositeOperation = "screen";
      const haloAlpha = p.kind === "ocean" || p.kind === "ice" ? 0.34 : p.kind === "gas" ? 0.26 : 0.16;
      const atmo = ctx.createRadialGradient(
        px + sunDirX * pr * 0.22,
        py + sunDirY * pr * 0.22,
        pr * 0.72,
        px,
        py,
        pr * 1.48,
      );
      atmo.addColorStop(0, color(atmoRgb, haloAlpha));
      atmo.addColorStop(0.55, color(atmoRgb, haloAlpha * 0.32));
      atmo.addColorStop(1, color(atmoRgb, 0));
      ctx.fillStyle = atmo;
      dot(ctx, px, py, pr * 1.48);
      ctx.restore();

      // 3. Clipped Planet Sphere: procedural surface detail + star-oriented terminator + Rayleigh rim
      ctx.save();
      ctx.beginPath();
      ctx.arc(px, py, pr, 0, Math.PI * 2);
      ctx.clip();

      // 3a. Procedural surface detail (bands/storms/continents/craters)
      drawPlanetSurface(px, py, pr, p, sunDirX, sunDirY);

      // 3b. Sub-solar warm starlight illumination & diffuse Lambertian falloff
      const starTint = mix(sim.primaryStar.core, [255, 250, 240], 0.45);
      const litGrad = ctx.createRadialGradient(
        px + sunDirX * pr * 0.44,
        py + sunDirY * pr * 0.44,
        pr * 0.05,
        px + sunDirX * pr * 0.18,
        py + sunDirY * pr * 0.18,
        pr * 1.32,
      );
      litGrad.addColorStop(0, color(starTint, 0.38));
      litGrad.addColorStop(0.42, color(starTint, 0.08));
      litGrad.addColorStop(0.74, "rgba(10, 12, 22, 0.44)");
      litGrad.addColorStop(1, "rgba(4, 5, 12, 0.88)");
      ctx.fillStyle = litGrad;
      ctx.fillRect(px - pr - 1, py - pr - 1, pr * 2 + 2, pr * 2 + 2);

      // 3c. Crisp curved night-side terminator shadow falling strictly away from the star
      const termGrad = ctx.createRadialGradient(
        px + sunDirX * pr * 0.62,
        py + sunDirY * pr * 0.62,
        pr * 0.56,
        px + sunDirX * pr * 0.54,
        py + sunDirY * pr * 0.54,
        pr * 1.24,
      );
      termGrad.addColorStop(0, "rgba(4, 5, 11, 0)");
      termGrad.addColorStop(0.48, "rgba(5, 6, 13, 0.32)");
      termGrad.addColorStop(0.82, "rgba(4, 5, 11, 0.82)");
      termGrad.addColorStop(1, "rgba(3, 4, 9, 0.94)");
      ctx.fillStyle = termGrad;
      ctx.fillRect(px - pr - 1, py - pr - 1, pr * 2 + 2, pr * 2 + 2);

      // 3c-2. Night-side city lights on inhabited ocean worlds
      if (!preview && p.kind === "ocean" && pr >= 9.5) {
        const cityRand = random(`${seed}:orb-cities:${p.index}`);
        ctx.save();
        ctx.globalCompositeOperation = "screen";
        const lightCount = Math.min(22, Math.round(pr * 0.95));
        for (let ci = 0; ci < lightCount; ci++) {
          const ang = Math.atan2(-sunDirY, -sunDirX) + (cityRand() - 0.5) * 1.65;
          const dist = pr * (0.28 + cityRand() * 0.56);
          const lx = px + Math.cos(ang) * dist;
          const ly = py + Math.sin(ang) * dist;
          ctx.fillStyle = cityRand() < 0.35 ? "rgba(255, 224, 152, 0.82)" : "rgba(244, 174, 88, 0.72)";
          dot(ctx, lx, ly, 0.75 + cityRand() * 0.55);
        }
        ctx.restore();
      }

      // 3d. Crisp atmospheric Rayleigh rim-light arc on the sun-facing limb
      ctx.save();
      ctx.globalCompositeOperation = "screen";
      const rimCol = mix(atmoRgb, starTint, 0.42);
      const rimStrength = p.kind === "ocean" || p.kind === "ice" ? 0.88 : p.kind === "gas" ? 0.74 : 0.56;
      const rimGrad = ctx.createRadialGradient(
        px + sunDirX * pr * 0.78,
        py + sunDirY * pr * 0.78,
        pr * 0.08,
        px + sunDirX * pr * 0.78,
        py + sunDirY * pr * 0.78,
        pr * 0.92,
      );
      rimGrad.addColorStop(0, color(rimCol, rimStrength));
      rimGrad.addColorStop(0.6, color(rimCol, rimStrength * 0.45));
      rimGrad.addColorStop(1, color(rimCol, 0));

      ctx.strokeStyle = rimGrad;
      ctx.lineWidth = Math.max(1.3, pr * 0.14);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.arc(px, py, pr * 0.95, sunAngle - 1.05, sunAngle + 1.05);
      ctx.stroke();

      // Inner razor-thin bright scatter crescent
      ctx.strokeStyle = color(mix(rimCol, [255, 255, 255], 0.45), rimStrength * 0.72);
      ctx.lineWidth = Math.max(0.65, pr * 0.055);
      ctx.beginPath();
      ctx.arc(px, py, pr * 0.975, sunAngle - 0.72, sunAngle + 0.72);
      ctx.stroke();
      ctx.restore();

      ctx.restore(); // End planet sphere clip

      // 4. Front half of ring (in front of planet sphere)
      if (p.hasRing) {
        drawPlanetRingHalf(px, py, pr, p, "front", sunDirX, sunDirY);
      }

      // 5. Star-shaded moons
      for (const m of p.moons) {
        const mDist = pr * m.distMult;
        const mx = px + Math.cos(m.angle) * mDist;
        const my = py + Math.sin(m.angle) * mDist * 0.72;
        const mr = Math.max(1.7, pr * m.radiusMult);
        const mToSunX = starX - mx;
        const mToSunY = starY - my;
        const mLen = Math.hypot(mToSunX, mToSunY) || 1;
        const mGrad = ctx.createRadialGradient(
          mx + (mToSunX / mLen) * mr * 0.45,
          my + (mToSunY / mLen) * mr * 0.45,
          mr * 0.1,
          mx,
          my,
          mr,
        );
        mGrad.addColorStop(0, "rgba(248, 240, 224, 0.96)");
        mGrad.addColorStop(0.55, "rgba(176, 166, 154, 0.92)");
        mGrad.addColorStop(1, "rgba(22, 20, 26, 0.95)");
        ctx.fillStyle = mGrad;
        dot(ctx, mx, my, mr);
      }

      // 6. Clean Roman numeral orbital callout (I, II, III...)
      if (!preview) {
        const romans = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX"];
        const tag = romans[p.index] ?? String(p.index + 1);
        const labelX = px + pr + 10;
        const labelY = py - pr * 0.55 - 6;
        ctx.save();
        ctx.strokeStyle = "rgba(182, 214, 244, 0.36)";
        ctx.lineWidth = 0.75;
        ctx.beginPath();
        ctx.moveTo(px + pr * 0.72, py - pr * 0.38);
        ctx.lineTo(labelX - 3, labelY);
        ctx.lineTo(labelX + 12, labelY);
        ctx.stroke();
        ctx.font = '600 9px "DM Sans", ui-monospace, monospace';
        ctx.fillStyle = "rgba(222, 238, 252, 0.76)";
        ctx.textAlign = "left";
        ctx.textBaseline = "bottom";
        ctx.fillText(tag, labelX, labelY - 2);
        ctx.restore();
      }
    }

    // 3d. Near-side asteroid belt sweeping cleanly in front of the central star!
    drawBeltHalf("front");

    // 3e. Jump-Gate Conduits (Frontier & Deep-Space Transit Beacons)
    if (sim.jumpGates.length > 0) {
      for (const gate of sim.jumpGates) {
        const [gx, gy] = projectOrbital(gate.orbitFrac, gate.angle);
        ctx.save();
        ctx.globalCompositeOperation = "screen";
        const gGlow = ctx.createRadialGradient(gx, gy, 1, gx, gy, 18);
        gGlow.addColorStop(0, "rgba(136, 236, 255, 0.82)");
        gGlow.addColorStop(0.45, "rgba(74, 188, 232, 0.28)");
        gGlow.addColorStop(1, "rgba(74, 188, 232, 0)");
        ctx.fillStyle = gGlow;
        dot(ctx, gx, gy, 18);
        ctx.restore();

        ctx.save();
        ctx.strokeStyle = "rgba(148, 236, 255, 0.88)";
        ctx.fillStyle = "rgba(14, 34, 48, 0.92)";
        ctx.lineWidth = 1.25;
        ctx.beginPath();
        ctx.moveTo(gx, gy - 6.5);
        ctx.lineTo(gx + 6.5, gy);
        ctx.lineTo(gx, gy + 6.5);
        ctx.lineTo(gx - 6.5, gy);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = "rgba(224, 250, 255, 0.95)";
        dot(ctx, gx, gy, 2.0);

        if (!preview) {
          ctx.font = '600 8px "DM Sans", ui-monospace, monospace';
          ctx.fillStyle = "rgba(154, 232, 252, 0.84)";
          ctx.textAlign = "center";
          ctx.fillText(gate.label.toUpperCase(), gx, gy + 16);
        }
        ctx.restore();
      }
    }

    if (!preview) drawMapVignette(ctx, W, H, 0.24);
  });
}
