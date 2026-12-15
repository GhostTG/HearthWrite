import { color, dot, grid, H, layer, mix, noise2D, path, random, W, type Point, type RGB, type Scene } from "./engine";

/* ============================================================================
   1. CAVERN & DUNGEON GENERATOR (Cellular Automata Caves + Carved Chambers)
============================================================================ */
export function renderDungeon(scene: Scene) {
  const { ctx, palette: p, seed, preview } = scene;
  const rand = random(`${seed}:dungeon1`);
  const cols = preview ? 64 : 120;
  const rows = Math.round((cols * H) / W);
  const cw = W / cols;
  const ch = H / rows;

  // 1. Seed cellular automata cave field
  let gridA = new Uint8Array(cols * rows);
  let gridB = new Uint8Array(cols * rows);
  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      if (i <= 2 || j <= 2 || i >= cols - 3 || j >= rows - 3) {
        gridA[k] = 1; // Solid bedrock border
      } else {
        gridA[k] = rand() < 0.47 ? 1 : 0;
      }
    }
  }
  for (let step = 0; step < 5; step++) {
    for (let j = 1; j < rows - 1; j++) {
      for (let i = 1; i < cols - 1; i++) {
        let walls = 0;
        for (let dj = -1; dj <= 1; dj++) {
          for (let di = -1; di <= 1; di++) {
            if (gridA[(j + dj) * cols + (i + di)]) walls++;
          }
        }
        gridB[j * cols + i] = walls >= 5 ? 1 : 0;
      }
    }
    const tmp = gridA;
    gridA = gridB;
    gridB = tmp;
  }

  // 2. Carve 4-6 rectangular masonry chambers + connecting corridors
  const chambers: Array<{ x: number; y: number; w: number; h: number }> = [];
  for (let c = 0; c < 6; c++) {
    const rw = 8 + Math.floor(rand() * 10);
    const rh = 6 + Math.floor(rand() * 8);
    const rx = 6 + Math.floor(rand() * (cols - rw - 12));
    const ry = 6 + Math.floor(rand() * (rows - rh - 12));
    chambers.push({ x: rx, y: ry, w: rw, h: rh });
    for (let j = ry; j < ry + rh; j++) {
      for (let i = rx; i < rx + rw; i++) gridA[j * cols + i] = 0;
    }
  }
  for (let c = 1; c < chambers.length; c++) {
    const a = chambers[c - 1];
    const b = chambers[c];
    let x = Math.floor(a.x + a.w / 2);
    let y = Math.floor(a.y + a.h / 2);
    const tx = Math.floor(b.x + b.w / 2);
    const ty = Math.floor(b.y + b.h / 2);
    while (x !== tx) {
      for (let d = -1; d <= 1; d++) {
        const ny = Math.max(2, Math.min(rows - 3, y + d));
        gridA[ny * cols + x] = 0;
      }
      x += x < tx ? 1 : -1;
    }
    while (y !== ty) {
      for (let d = -1; d <= 1; d++) {
        const nx = Math.max(2, Math.min(cols - 3, x + d));
        gridA[y * cols + nx] = 0;
      }
      y += y < ty ? 1 : -1;
    }
  }

  // 3. Render dark bedrock + warm stone floor + rock edge outlines
  layer(scene, "terrain", () => {
    ctx.fillStyle = "rgb(22 17 15)";
    ctx.fillRect(0, 0, W, H);

    // Subtle stone crosshatch in rock
    ctx.strokeStyle = "rgb(46 36 30 / 0.25)";
    ctx.lineWidth = 0.8;
    for (let x = -H; x < W + H; x += 14) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x + H, H);
      ctx.stroke();
    }

    // Cavern & chamber floor tiles
    for (let j = 1; j < rows - 1; j++) {
      for (let i = 1; i < cols - 1; i++) {
        const k = j * cols + i;
        if (gridA[k] === 0) {
          const isEdge = gridA[k - 1] || gridA[k + 1] || gridA[k - cols] || gridA[k + cols];
          ctx.fillStyle = isEdge ? "rgb(64 52 44)" : "rgb(82 68 58)";
          ctx.fillRect(i * cw, j * ch, cw + 0.6, ch + 0.6);
        }
      }
    }

    // Crisp ashlar walls around carved chambers
    ctx.strokeStyle = "rgb(205 162 126 / 0.45)";
    ctx.lineWidth = 1.6;
    for (const chm of chambers) {
      ctx.strokeRect(chm.x * cw, chm.y * ch, chm.w * cw, chm.h * ch);
    }
  });

  // 4. Subterranean glowing river winding across the cavern
  layer(scene, "water", () => {
    const ry0 = H * (0.25 + rand() * 0.5);
    const pts: Point[] = [];
    for (let s = 0; s <= 18; s++) {
      const t = s / 18;
      pts.push([t * W, ry0 + Math.sin(t * Math.PI * 2.4 + rand() * 0.4) * 76]);
    }
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    path(ctx, pts);
    ctx.strokeStyle = "rgb(36 74 92 / 0.72)";
    ctx.lineWidth = 22;
    ctx.stroke();
    ctx.strokeStyle = "rgb(72 134 156 / 0.82)";
    ctx.lineWidth = 11;
    ctx.stroke();
  });

  layer(scene, "grid", () => grid(ctx, p.ink, 24));
}

/* ============================================================================
   2. METRO & TRANSIT MAP (Octilinear 45°/90° Lines + Interchange Hubs)
============================================================================ */
export function renderTransit(scene: Scene) {
  const { ctx, seed } = scene;
  const rand = random(`${seed}:transit1`);

  const lineColors: RGB[] = [
    [196, 86, 56],   // Terracotta Line
    [76, 138, 152],  // Harbor Blue
    [114, 152, 92],  // Moss Green
    [206, 162, 74],  // Gilded Amber
    [164, 104, 138], // Plum Line
  ];

  // Concentric fare zone rings
  layer(scene, "terrain", () => {
    ctx.fillStyle = "rgb(30 22 18)";
    ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = "rgb(233 190 99 / 0.12)";
    ctx.lineWidth = 1.2;
    for (const r of [110, 210, 320]) {
      ctx.beginPath();
      ctx.arc(W * 0.5, H * 0.5, r, 0, Math.PI * 2);
      ctx.stroke();
    }
  });

  // Stylized geometric river band
  layer(scene, "water", () => {
    const ry = H * (0.42 + (rand() - 0.5) * 0.2);
    const pts: Point[] = [
      [0, ry + 40],
      [W * 0.28, ry + 40],
      [W * 0.38, ry - 20],
      [W * 0.68, ry - 20],
      [W * 0.78, ry + 35],
      [W, ry + 35],
    ];
    path(ctx, pts);
    ctx.strokeStyle = "rgb(52 84 102 / 0.62)";
    ctx.lineWidth = 28;
    ctx.lineJoin = "round";
    ctx.stroke();
  });

  // 5 Octilinear (45°/90°) transit lines with stations & interchange hubs
  layer(scene, "routes", () => {
    const hubs: Point[] = [
      [W * 0.5, H * 0.5],
      [W * 0.35, H * 0.38],
      [W * 0.65, H * 0.38],
      [W * 0.35, H * 0.62],
      [W * 0.65, H * 0.62],
    ];

    const lines: Point[][] = [
      [[80, H * 0.5], [220, H * 0.5], hubs[1], hubs[0], hubs[2], [740, H * 0.38], [880, H * 0.5]],
      [[W * 0.5, 52], [W * 0.5, 160], hubs[0], [W * 0.5, 440], [W * 0.5, 548]],
      [[110, 120], [230, 120], hubs[1], hubs[3], [220, 480], [110, 480]],
      [[850, 120], [740, 120], hubs[2], hubs[4], [740, 480], [860, 480]],
      [[130, 420], hubs[3], hubs[0], hubs[2], [820, 190]],
    ];

    lines.forEach((pts, idx) => {
      const col = lineColors[idx % lineColors.length];
      ctx.save();
      ctx.strokeStyle = color(col, 0.94);
      ctx.lineWidth = 6;
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      path(ctx, pts);
      ctx.stroke();

      // Station ticks along each segment
      for (let i = 0; i < pts.length - 1; i++) {
        const [x0, y0] = pts[i];
        const [x1, y1] = pts[i + 1];
        const mx = (x0 + x1) * 0.5;
        const my = (y0 + y1) * 0.5;
        ctx.fillStyle = "rgb(30 22 18)";
        dot(ctx, mx, my, 4.5);
        ctx.strokeStyle = color(col, 1);
        ctx.lineWidth = 2.2;
        ctx.stroke();
      }
      ctx.restore();
    });

    // Bold interchange hub rings
    for (const [hx, hy] of hubs) {
      ctx.fillStyle = "rgb(248 238 220)";
      dot(ctx, hx, hy, 8.5);
      ctx.strokeStyle = "rgb(28 20 16)";
      ctx.lineWidth = 3;
      ctx.stroke();
    }
  });
}

/* ============================================================================
   3. SOLAR SYSTEM & ORBITAL MAP (Star Corona, Logarithmic Orbits, Moons, Belts)
============================================================================ */
export function renderOrbital(scene: Scene) {
  const { ctx, seed } = scene;
  const rand = random(`${seed}:orbital1`);
  const cx = W * 0.5;
  const cy = H * 0.5;

  layer(scene, "terrain", () => {
    const bg = ctx.createRadialGradient(cx, cy, 10, cx, cy, W * 0.62);
    bg.addColorStop(0, "rgb(48 28 20)");
    bg.addColorStop(0.35, "rgb(24 18 22)");
    bg.addColorStop(1, "rgb(14 12 18)");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    // Starfield dust
    for (let i = 0; i < 160; i++) {
      ctx.fillStyle = `rgb(246 234 214 / ${0.15 + rand() * 0.55})`;
      dot(ctx, rand() * W, rand() * H, 0.5 + rand() * 1.1);
    }

    // Central star corona
    const corona = ctx.createRadialGradient(cx, cy, 4, cx, cy, 62);
    corona.addColorStop(0, "rgb(255 244 216)");
    corona.addColorStop(0.32, "rgb(232 138 72 / 0.85)");
    corona.addColorStop(1, "rgb(184 92 58 / 0)");
    ctx.fillStyle = corona;
    dot(ctx, cx, cy, 62);
    ctx.fillStyle = "rgb(255 246 226)";
    dot(ctx, cx, cy, 18);
  });

  // Logarithmic orbital rings + asteroid belt + planets + transfer arcs
  layer(scene, "routes", () => {
    const orbitRadii = [64, 104, 152, 208, 258, 306];
    const planetColors: RGB[] = [
      [184, 126, 94],
      [92, 146, 158],
      [196, 102, 68],
      [204, 168, 118],
      [134, 158, 182],
      [158, 142, 168],
    ];

    // Asteroid belt between orbit 2 and 3
    const beltR = 180;
    for (let i = 0; i < 140; i++) {
      const a = rand() * Math.PI * 2;
      const rr = beltR + (rand() - 0.5) * 20;
      ctx.fillStyle = `rgb(184 162 136 / ${0.24 + rand() * 0.42})`;
      dot(ctx, cx + Math.cos(a) * rr * 1.28, cy + Math.sin(a) * rr * 0.78, 0.8 + rand() * 1.4);
    }

    const planets: Point[] = [];
    orbitRadii.forEach((r, i) => {
      const rx = r * 1.28;
      const ry = r * 0.78;
      ctx.strokeStyle = "rgb(233 190 99 / 0.20)";
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
      ctx.stroke();

      const a = rand() * Math.PI * 2;
      const px = cx + Math.cos(a) * rx;
      const py = cy + Math.sin(a) * ry;
      planets.push([px, py]);
      const pr = i === 3 ? 13 : i === 4 ? 10 : 5 + rand() * 4;

      // Planetary ring on gas giant
      if (i === 3) {
        ctx.strokeStyle = "rgb(226 196 146 / 0.65)";
        ctx.lineWidth = 2.4;
        ctx.beginPath();
        ctx.ellipse(px, py, pr * 2.1, pr * 0.65, -0.35, 0, Math.PI * 2);
        ctx.stroke();
      }

      ctx.fillStyle = color(planetColors[i % planetColors.length], 0.96);
      dot(ctx, px, py, pr);

      // Orbiting moon
      if (i >= 1 && i <= 4) {
        const ma = rand() * Math.PI * 2;
        ctx.fillStyle = "rgb(232 222 206 / 0.82)";
        dot(ctx, px + Math.cos(ma) * (pr + 9), py + Math.sin(ma) * (pr + 6), 2.1);
      }
    });

    // Dashed Hohmann transfer arc connecting two planets
    if (planets.length >= 4) {
      ctx.save();
      ctx.setLineDash([6, 6]);
      ctx.strokeStyle = "rgb(232 119 71 / 0.65)";
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      ctx.moveTo(planets[1][0], planets[1][1]);
      ctx.quadraticCurveTo(cx + 40, cy - 110, planets[3][0], planets[3][1]);
      ctx.stroke();
      ctx.restore();
    }
  });
}

/* ============================================================================
   4. BATTLEFIELD & TACTICAL MAP (Contour Hills, River Choke-Point, Formations)
============================================================================ */
export function renderTactical(scene: Scene) {
  const { ctx, seed } = scene;
  const rand = random(`${seed}:tactical1`);
  const n2 = noise2D(`${seed}:tac-elev`);

  // Topographic parchment-olive field + contour hill rings
  layer(scene, "terrain", () => {
    ctx.fillStyle = "rgb(66 72 52)";
    ctx.fillRect(0, 0, W, H);

    // 3 elevated contour hills
    const hills: Array<[number, number, number]> = [
      [W * (0.22 + rand() * 0.14), H * (0.26 + rand() * 0.14), 105],
      [W * (0.68 + rand() * 0.14), H * (0.64 + rand() * 0.14), 120],
      [W * (0.72 + rand() * 0.12), H * (0.24 + rand() * 0.12), 84],
    ];

    for (const [hx, hy, hr] of hills) {
      for (let ring = 4; ring >= 1; ring--) {
        const r = (hr * ring) / 4;
        ctx.beginPath();
        for (let a = 0; a <= 36; a++) {
          const ang = (a / 36) * Math.PI * 2;
          const jitter = 1 + n2(Math.cos(ang) * 2 + hx * 0.01, Math.sin(ang) * 2 + hy * 0.01, 2) * 0.22;
          const x = hx + Math.cos(ang) * r * jitter;
          const y = hy + Math.sin(ang) * r * 0.78 * jitter;
          if (a === 0) ctx.moveTo(x, y);
          else ctx.lineTo(x, y);
        }
        ctx.closePath();
        ctx.fillStyle = color(mix([66, 72, 52], [118, 114, 84], (5 - ring) / 5), 0.72);
        ctx.fill();
        ctx.strokeStyle = "rgb(32 28 22 / 0.48)";
        ctx.lineWidth = 1.1;
        ctx.stroke();
      }
    }

    // Woodland treelines
    for (let g = 0; g < 3; g++) {
      const fx = W * (0.14 + rand() * 0.72);
      const fy = H * (0.14 + rand() * 0.72);
      for (let t = 0; t < 26; t++) {
        const tx = fx + (rand() - 0.5) * 95;
        const ty = fy + (rand() - 0.5) * 65;
        ctx.fillStyle = "rgb(38 56 36 / 0.84)";
        dot(ctx, tx, ty, 5 + rand() * 5);
      }
    }
  });

  // Winding river with central stone bridge choke-point
  layer(scene, "water", () => {
    const pts: Point[] = [];
    for (let i = 0; i <= 14; i++) {
      const t = i / 14;
      pts.push([W * 0.5 + Math.sin(t * Math.PI * 2 + rand()) * 68, t * H]);
    }
    path(ctx, pts);
    ctx.strokeStyle = "rgb(52 88 106 / 0.9)";
    ctx.lineWidth = 24;
    ctx.lineCap = "round";
    ctx.stroke();

    // Stone bridge crossing at mid-river
    const mid = pts[7];
    ctx.fillStyle = "rgb(142 126 106)";
    ctx.fillRect(mid[0] - 24, mid[1] - 11, 48, 22);
    ctx.strokeStyle = "rgb(30 24 20)";
    ctx.lineWidth = 2;
    ctx.strokeRect(mid[0] - 24, mid[1] - 11, 48, 22);
  });

  // Opposing tactical formation rectangles & advance arrows
  layer(scene, "routes", () => {
    const drawUnit = (x: number, y: number, col: string, dir: number) => {
      ctx.save();
      ctx.fillStyle = col;
      ctx.strokeStyle = "rgb(248 238 220 / 0.85)";
      ctx.lineWidth = 1.6;
      ctx.fillRect(x - 16, y - 9, 32, 18);
      ctx.strokeRect(x - 16, y - 9, 32, 18);
      ctx.beginPath();
      ctx.moveTo(x - 16, y - 9);
      ctx.lineTo(x + 16, y + 9);
      ctx.moveTo(x + 16, y - 9);
      ctx.lineTo(x - 16, y + 9);
      ctx.stroke();
      // Advance arrow
      ctx.beginPath();
      ctx.moveTo(x + dir * 22, y);
      ctx.lineTo(x + dir * 54, y);
      ctx.strokeStyle = col;
      ctx.lineWidth = 2.4;
      ctx.stroke();
      ctx.restore();
    };
    drawUnit(W * 0.26, H * 0.34, "rgb(184 92 58 / 0.88)", 1);
    drawUnit(W * 0.24, H * 0.52, "rgb(184 92 58 / 0.88)", 1);
    drawUnit(W * 0.74, H * 0.42, "rgb(74 118 148 / 0.88)", -1);
    drawUnit(W * 0.76, H * 0.62, "rgb(74 118 148 / 0.88)", -1);
  });
}
