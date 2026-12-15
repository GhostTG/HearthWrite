import { color, dot, grid, H, layer, mix, path, random, W, type Point, type RGB, type Scene } from "./engine";
import type { CityStyle } from "./presets";
import { computeVoronoi, insetPolygon, polygonArea, polygonCentroid, subdivideBuildingLots, type Polygon } from "./voronoi";

const CITY_PALETTES: Array<{ roofs: RGB[]; civic: RGB; ground: RGB; fields: RGB[] }> = [
  {
    // Mediterranean Terracotta & Olive
    roofs: [[172, 88, 58], [154, 100, 72], [134, 114, 96], [164, 126, 86], [142, 82, 62]],
    civic: [192, 92, 56],
    ground: [46, 52, 38],
    fields: [[56, 70, 46], [68, 76, 48], [78, 72, 48], [50, 64, 44]],
  },
  {
    // Northern Blue-Slate & Pine
    roofs: [[84, 96, 112], [102, 112, 124], [122, 118, 112], [72, 84, 98], [138, 126, 110]],
    civic: [152, 84, 64],
    ground: [38, 46, 42],
    fields: [[44, 60, 48], [52, 66, 54], [58, 68, 50], [38, 54, 44]],
  },
  {
    // Arid Ochre & Sandstone
    roofs: [[182, 146, 102], [166, 124, 86], [150, 114, 82], [192, 158, 116], [138, 98, 70]],
    civic: [176, 86, 54],
    ground: [68, 56, 42],
    fields: [[88, 74, 52], [98, 82, 56], [78, 68, 48], [106, 88, 62]],
  },
  {
    // Highland Timber & Moss
    roofs: [[118, 92, 74], [136, 108, 84], [104, 102, 94], [148, 98, 68], [92, 86, 76]],
    civic: [168, 92, 58],
    ground: [42, 48, 36],
    fields: [[48, 64, 42], [60, 72, 44], [54, 68, 48], [44, 58, 38]],
  },
];

function drawPolygon(ctx: CanvasRenderingContext2D, poly: Polygon) {
  if (poly.length < 3) return;
  ctx.beginPath();
  ctx.moveTo(poly[0][0], poly[0][1]);
  for (let i = 1; i < poly.length; i++) ctx.lineTo(poly[i][0], poly[i][1]);
  ctx.closePath();
}

function drawHouse(ctx: CanvasRenderingContext2D, lot: Polygon, rand: () => number, roofs: RGB[], civic: RGB, isCivic = false) {
  const bldg = insetPolygon(lot, 1.4);
  if (bldg.length < 3 || polygonArea(bldg) < 26) return;

  // Cast SE drop shadow
  drawPolygon(ctx, bldg.map(([x, y]) => [x + 2.2, y + 2.4] as Point));
  ctx.fillStyle = "rgb(18 14 12 / 0.52)";
  ctx.fill();

  // Pitched roof fill
  const base = isCivic ? civic : roofs[Math.floor(rand() * roofs.length)];
  const shade = mix(base, [246, 236, 220], (rand() - 0.5) * 0.18);
  drawPolygon(ctx, bldg);
  ctx.fillStyle = color(shade, 0.96);
  ctx.fill();
  ctx.strokeStyle = "rgb(26 20 16 / 0.78)";
  ctx.lineWidth = 0.75;
  ctx.stroke();

  // Subtle roof ridge highlight connecting midpoints of opposite edges
  if (bldg.length >= 4) {
    const m0: Point = [(bldg[0][0] + bldg[1][0]) * 0.5, (bldg[0][1] + bldg[1][1]) * 0.5];
    const opp = Math.floor(bldg.length / 2);
    const m1: Point = [
      (bldg[opp][0] + bldg[(opp + 1) % bldg.length][0]) * 0.5,
      (bldg[opp][1] + bldg[(opp + 1) % bldg.length][1]) * 0.5,
    ];
    ctx.beginPath();
    ctx.moveTo(m0[0], m0[1]);
    ctx.lineTo(m1[0], m1[1]);
    ctx.strokeStyle = "rgb(252 242 228 / 0.22)";
    ctx.lineWidth = 0.7;
    ctx.stroke();
  }
}

function drawParkWard(ctx: CanvasRenderingContext2D, ward: Polygon, rand: () => number, preview: boolean) {
  drawPolygon(ctx, ward);
  ctx.fillStyle = "rgb(64 88 58 / 0.94)";
  ctx.fill();
  ctx.strokeStyle = "rgb(36 48 34 / 0.65)";
  ctx.lineWidth = 0.9;
  ctx.stroke();

  const [cx, cy] = polygonCentroid(ward);
  // Park paths radiating to edges
  ctx.strokeStyle = "rgb(142 128 110 / 0.45)";
  ctx.lineWidth = 1.6;
  for (let i = 0; i < ward.length; i += Math.max(1, Math.floor(ward.length / 3))) {
    const mid: Point = [(ward[i][0] + ward[(i + 1) % ward.length][0]) * 0.5, (ward[i][1] + ward[(i + 1) % ward.length][1]) * 0.5];
    ctx.beginPath();
    ctx.moveTo(cx, cy);
    ctx.lineTo(mid[0], mid[1]);
    ctx.stroke();
  }

  // Shaded tree canopies inside ward
  const count = preview ? 5 : 10;
  for (let t = 0; t < count; t++) {
    const v = ward[Math.floor(rand() * ward.length)];
    const k = 0.2 + rand() * 0.58;
    const tx = cx + (v[0] - cx) * k;
    const ty = cy + (v[1] - cy) * k;
    const r = 2.6 + rand() * 2.8;
    ctx.fillStyle = "rgb(18 24 16 / 0.38)";
    dot(ctx, tx + 1.4, ty + 1.5, r);
    ctx.fillStyle = "rgb(74 112 66 / 0.88)";
    dot(ctx, tx, ty, r);
  }
}

function drawFieldWard(ctx: CanvasRenderingContext2D, cell: Polygon, rand: () => number, tones: RGB[]) {
  const field = insetPolygon(cell, 1.5);
  if (field.length < 3) return;
  const tone = tones[Math.floor(rand() * tones.length)];
  drawPolygon(ctx, field);
  ctx.fillStyle = color(tone, 0.88);
  ctx.fill();
  ctx.strokeStyle = "rgb(34 44 30 / 0.65)";
  ctx.lineWidth = 1.1;
  ctx.stroke();

  // Subtle plowed furrow lines or scattered pasture trees
  const [cx, cy] = polygonCentroid(field);
  if (rand() < 0.45) {
    for (let t = 0; t < 4; t++) {
      const v = field[Math.floor(rand() * field.length)];
      const k = 0.35 + rand() * 0.45;
      const tx = cx + (v[0] - cx) * k;
      const ty = cy + (v[1] - cy) * k;
      const r = 2.8 + rand() * 3.4;
      ctx.fillStyle = "rgb(20 26 18 / 0.32)";
      dot(ctx, tx + 1.4, ty + 1.5, r);
      ctx.fillStyle = "rgb(56 84 48 / 0.82)";
      dot(ctx, tx, ty, r);
    }
  }
}

function edgeKey(a: Point, b: Point): string {
  const k1 = `${Math.round(a[0] * 2)},${Math.round(a[1] * 2)}`;
  const k2 = `${Math.round(b[0] * 2)},${Math.round(b[1] * 2)}`;
  return k1 < k2 ? `${k1}|${k2}` : `${k2}|${k1}`;
}

export function renderCity(scene: Scene) {
  const { ctx, palette: p, features, seed, style, preview } = scene;
  const cityStyle = (style || "walled_radial") as CityStyle;
  const rand = random(`${seed}:${cityStyle}:voronoi-v2`);
  const cityPal = CITY_PALETTES[Math.floor(rand() * CITY_PALETTES.length)];

  // Wide city center, scale, density, and rotation variance per seed
  const coreX = W * (0.32 + rand() * 0.36);
  const coreY = H * (0.34 + rand() * 0.32);
  const cityRot = rand() * Math.PI;
  const cRotCos = Math.cos(cityRot);
  const cRotSin = Math.sin(cityRot);
  const scaleFactor = 0.72 + rand() * 0.58; // compact market town -> sprawling metropolis

  // River / Bay geometry at ANY angle (0..180 deg) with varied width & meander
  const riverAngle = rand() * Math.PI;
  const riverPhase = rand() * Math.PI * 2;
  const riverBend = 18 + rand() * 58;
  const riverWidth = 28 + rand() * 56;
  const baySide = Math.floor(rand() * 4); // 0: South, 1: East, 2: West, 3: North

  const ca = Math.cos(riverAngle);
  const sa = Math.sin(riverAngle);
  const riverLocal = (x: number, y: number): Point => {
    const dx = x - coreX;
    const dy = y - coreY;
    return [dx * ca + dy * sa, -dx * sa + dy * ca];
  };
  const riverWorld = (lx: number, ly: number): Point => [
    coreX + lx * ca - ly * sa,
    coreY + lx * sa + ly * ca,
  ];
  const riverCurveY = (lx: number) => Math.sin(lx / 145 + riverPhase) * riverBend;

  const isWater = (pt: Point): boolean => {
    if (cityStyle === "river_port") {
      const [lx, ly] = riverLocal(pt[0], pt[1]);
      return Math.abs(ly - riverCurveY(lx)) < riverWidth * 0.56;
    }
    if (cityStyle === "canal_city") {
      const [lx, ly] = riverLocal(pt[0], pt[1]);
      const mainCanal = Math.abs(ly - Math.sin(lx / 130 + riverPhase) * 32) < 22;
      const crossCanal1 = Math.abs(lx - 110 + Math.sin(ly / 95) * 18) < 16;
      const crossCanal2 = Math.abs(lx + 115 + Math.cos(ly / 100) * 18) < 16;
      return mainCanal || crossCanal1 || crossCanal2;
    }
    if (cityStyle === "coastal_bay") {
      const wave = Math.sin((baySide < 2 ? pt[0] : pt[1]) / 160 + riverPhase) * 34;
      if (baySide === 0) return pt[1] > H * 0.68 + wave;
      if (baySide === 1) return pt[0] > W * 0.72 + wave;
      if (baySide === 2) return pt[0] < W * 0.28 + wave;
      return pt[1] < H * 0.32 + wave;
    }
    return false;
  };

  // Generate organic seed points with wide density variance (small town -> dense metropolis)
  const totalSeeds = preview ? 72 : Math.round(84 + rand() * 108);
  const seeds: Point[] = [[coreX, coreY]];
  for (let i = 1; i < totalSeeds; i++) {
    if (i < totalSeeds * 0.64) {
      const a = rand() * Math.PI * 2;
      const r = Math.pow(rand(), 0.72) * (245 * scaleFactor);
      const sx = coreX + Math.cos(a) * r * 1.15;
      const sy = coreY + Math.sin(a) * r * 0.90;
      if (sx > 12 && sx < W - 12 && sy > 12 && sy < H - 12) seeds.push([sx, sy]);
    } else {
      seeds.push([14 + rand() * (W - 28), 14 + rand() * (H - 28)]);
    }
  }

  const { sites, cells } = computeVoronoi(seeds, 0, 0, W, H, 1);

  // Classify each Voronoi cell using rotated, asymmetric urban footprint
  const isWalledType = cityStyle === "walled_radial";
  const urbanRadiusX = (isWalledType ? 225 : cityStyle === "crossroads" ? 210 : 340) * scaleFactor * (0.82 + rand() * 0.42);
  const urbanRadiusY = (isWalledType ? 175 : cityStyle === "crossroads" ? 165 : 245) * scaleFactor * (0.78 + rand() * 0.42);
  const lobeHarmonic = 2 + Math.floor(rand() * 3); // 2, 3, or 4 organic urban lobes
  const urbanFlags = cells.map((cell, idx) => {
    if (cell.length < 3) return "none";
    const c = sites[idx];
    if (isWater(c)) return "water";
    const dx = c[0] - coreX;
    const dy = c[1] - coreY;
    const ux = dx * cRotCos + dy * cRotSin;
    const uy = -dx * cRotSin + dy * cRotCos;
    const dist = Math.hypot(ux / urbanRadiusX, uy / urbanRadiusY);
    const organicThresh = 0.90 + Math.sin(Math.atan2(uy, ux) * lobeHarmonic + riverPhase) * 0.22;
    if (dist < organicThresh) return "urban";
    if (dist < organicThresh + 0.26 && rand() < 0.48) return "suburb";
    return "field";
  });

  // Ensure the core cell is always the Market Plaza
  const plazaIdx = urbanFlags.findIndex((f, i) => f === "urban" && Math.hypot(sites[i][0] - coreX, sites[i][1] - coreY) < 90);
  const civicIdx = urbanFlags.findIndex((f, i) => f === "urban" && i !== plazaIdx && Math.hypot(sites[i][0] - coreX, sites[i][1] - coreY) < 130);

  layer(scene, "terrain", () => {
    // Ground backdrop
    ctx.fillStyle = color(cityPal.ground, 1);
    ctx.fillRect(0, 0, W, H);

    // 1. Countryside Voronoi fields
    for (let i = 0; i < cells.length; i++) {
      if (urbanFlags[i] === "field") drawFieldWard(ctx, cells[i], rand, cityPal.fields);
    }

    // 2. Cobblestone urban base under all urban & suburb wards
    for (let i = 0; i < cells.length; i++) {
      if (urbanFlags[i] !== "urban" && urbanFlags[i] !== "suburb") continue;
      drawPolygon(ctx, cells[i]);
      ctx.fillStyle = urbanFlags[i] === "urban" ? "rgb(42 36 32)" : "rgb(52 54 42)";
      ctx.fill();
      // Street border along Voronoi cell edges
      ctx.strokeStyle = urbanFlags[i] === "urban" ? "rgb(98 88 76 / 0.58)" : "rgb(82 78 66 / 0.35)";
      ctx.lineWidth = urbanFlags[i] === "urban" ? 4.4 : 2.6;
      ctx.lineJoin = "round";
      ctx.stroke();
      ctx.strokeStyle = "rgb(24 20 17 / 0.72)";
      ctx.lineWidth = 1;
      ctx.stroke();
    }

    // 3. Subdivide each irregular Voronoi urban ward into straight-edged medieval buildings!
    for (let i = 0; i < cells.length; i++) {
      const kind = urbanFlags[i];
      if (kind !== "urban" && kind !== "suburb") continue;
      const ward = insetPolygon(cells[i], kind === "urban" ? 4.2 : 5.5);
      if (ward.length < 3 || polygonArea(ward) < 160) continue;

      if (i === plazaIdx) {
        // Open cobbled Market Plaza + central monument/fountain
        drawPolygon(ctx, ward);
        ctx.fillStyle = "rgb(92 82 70)";
        ctx.fill();
        ctx.strokeStyle = "rgb(28 22 18 / 0.65)";
        ctx.lineWidth = 1.2;
        ctx.stroke();
        const [px, py] = polygonCentroid(ward);
        ctx.fillStyle = "rgb(66 98 112)";
        dot(ctx, px, py, 8);
        ctx.strokeStyle = "rgb(176 164 148)";
        ctx.lineWidth = 1.6;
        ctx.stroke();
        continue;
      }

      if (i === civicIdx) {
        // Grand Guildhall / Cathedral ward
        drawPolygon(ctx, ward);
        ctx.fillStyle = "rgb(64 56 48)";
        ctx.fill();
        const inner = insetPolygon(ward, 5);
        if (inner.length >= 3) drawHouse(ctx, inner, rand, cityPal.roofs, cityPal.civic, true);
        continue;
      }

      if (kind === "urban" && rand() < 0.11) {
        drawParkWard(ctx, ward, rand, preview);
        continue;
      }

      // Inner courtyard backing
      drawPolygon(ctx, ward);
      ctx.fillStyle = kind === "urban" ? "rgb(56 48 42 / 0.85)" : "rgb(60 66 48 / 0.7)";
      ctx.fill();

      const minLotArea = preview ? 320 : kind === "urban" ? 210 : 380;
      const lots = subdivideBuildingLots(ward, rand, minLotArea, kind === "urban" ? 2.4 : 4.2);
      for (const lot of lots) {
        if (kind === "suburb" && rand() < 0.42) continue;
        if (kind === "urban" && rand() < 0.08) continue;
        drawHouse(ctx, lot, rand, cityPal.roofs, cityPal.civic, false);
      }
    }

    // 4. For Walled Old Town: trace organic fortified perimeter!
    if (isWalledType) {
      const edgeCounts = new Map<string, { a: Point; b: Point; count: number }>();
      for (let i = 0; i < cells.length; i++) {
        if (urbanFlags[i] !== "urban") continue;
        const poly = cells[i];
        for (let e = 0; e < poly.length; e++) {
          const a = poly[e];
          const b = poly[(e + 1) % poly.length];
          const k = edgeKey(a, b);
          const entry = edgeCounts.get(k);
          if (entry) entry.count += 1;
          else edgeCounts.set(k, { a, b, count: 1 });
        }
      }
      const wallEdges = [...edgeCounts.values()].filter((e) => e.count === 1);
      // Draw fortified stone curtain wall along the organic Voronoi perimeter
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      for (const { a, b } of wallEdges) {
        ctx.beginPath();
        ctx.moveTo(a[0], a[1]);
        ctx.lineTo(b[0], b[1]);
        ctx.strokeStyle = "rgb(20 16 14 / 0.94)";
        ctx.lineWidth = 7.5;
        ctx.stroke();
        ctx.strokeStyle = "rgb(162 150 134 / 0.94)";
        ctx.lineWidth = 3.4;
        ctx.stroke();
      }
      // Bastion watchtowers & 4 cardinal gatehouses with countryside trade roads
      const seenVerts = new Map<string, Point>();
      for (const { a, b } of wallEdges) {
        seenVerts.set(`${Math.round(a[0])},${Math.round(a[1])}`, a);
        seenVerts.set(`${Math.round(b[0])},${Math.round(b[1])}`, b);
      }
      const verts = [...seenVerts.values()];
      const gateTargets = [0, Math.PI * 0.5, Math.PI, Math.PI * 1.5];
      const gateVerts = gateTargets.map((targetA) =>
        verts.reduce((best, pt) => {
          const a = Math.atan2(pt[1] - coreY, pt[0] - coreX);
          const diff = Math.abs(Math.atan2(Math.sin(a - targetA), Math.cos(a - targetA)));
          const bestA = Math.atan2(best[1] - coreY, best[0] - coreX);
          const bestDiff = Math.abs(Math.atan2(Math.sin(bestA - targetA), Math.cos(bestA - targetA)));
          return diff < bestDiff ? pt : best;
        }, verts[0]),
      );

      for (const gv of gateVerts) {
        if (!gv) continue;
        const dx = gv[0] - coreX;
        const dy = gv[1] - coreY;
        const len = Math.hypot(dx, dy) || 1;
        const ux = dx / len;
        const uy = dy / len;
        const px = -uy;
        const py = ux;
        const bend = (rand() - 0.5) * 140;
        const mid: Point = [gv[0] + ux * 220 + px * bend, gv[1] + uy * 220 + py * bend];
        const far: Point = [gv[0] + ux * 520 + px * bend * 1.45, gv[1] + uy * 520 + py * bend * 1.45];
        ctx.beginPath();
        ctx.moveTo(gv[0], gv[1]);
        ctx.quadraticCurveTo(mid[0], mid[1], far[0], far[1]);
        ctx.strokeStyle = "rgb(24 20 17 / 0.72)";
        ctx.lineWidth = 6.5;
        ctx.stroke();
        ctx.strokeStyle = "rgb(122 108 92 / 0.72)";
        ctx.lineWidth = 3.4;
        ctx.stroke();
      }

      for (const [vx, vy] of verts) {
        const isGate = gateVerts.some((g) => g && Math.hypot(g[0] - vx, g[1] - vy) < 4);
        ctx.fillStyle = isGate ? "rgb(184 96 62)" : "rgb(172 160 144)";
        dot(ctx, vx, vy, isGate ? 6.2 : 3.8);
        ctx.strokeStyle = "rgb(24 20 16 / 0.88)";
        ctx.lineWidth = 1.1;
        ctx.stroke();
      }
    }
  });

  // 5. River Port / Canal City / Coastal Bay Water + Stone Quays + Arched Bridges
  if (cityStyle === "river_port" || cityStyle === "canal_city" || cityStyle === "coastal_bay") {
    const dockRand = random(`${seed}:quays`);
    layer(scene, "water", () => {
      if (cityStyle === "canal_city") {
        // Draw interlocking Venetian canals with deep turquoise water, pale stone quays & arched footbridges
        const drawCanalBand = (pts: Point[], width: number) => {
          ctx.save();
          ctx.lineCap = "round";
          ctx.lineJoin = "round";
          path(ctx, pts);
          ctx.strokeStyle = "rgb(22 18 15 / 0.92)";
          ctx.lineWidth = width + 9;
          ctx.stroke();
          ctx.strokeStyle = "rgb(154 142 126 / 0.85)";
          ctx.lineWidth = width + 4.5;
          ctx.stroke();
          ctx.strokeStyle = "rgb(44 82 102)";
          ctx.lineWidth = width;
          ctx.stroke();
          ctx.strokeStyle = "rgb(82 132 152 / 0.36)";
          ctx.lineWidth = width * 0.34;
          ctx.stroke();
          ctx.restore();
        };

        const mainPts: Point[] = [];
        for (let lx = -600; lx <= 600; lx += 22) {
          mainPts.push(riverWorld(lx, Math.sin(lx / 130 + riverPhase) * 32));
        }
        const cross1: Point[] = [];
        const cross2: Point[] = [];
        for (let ly = -440; ly <= 440; ly += 22) {
          cross1.push(riverWorld(110 - Math.sin(ly / 95) * 18, ly));
          cross2.push(riverWorld(-115 - Math.cos(ly / 100) * 18, ly));
        }
        drawCanalBand(mainPts, 34);
        drawCanalBand(cross1, 24);
        drawCanalBand(cross2, 24);

        // Arched stone footbridges spanning the canals
        for (const bx of [-210, 0, 210]) {
          const ry = Math.sin(bx / 130 + riverPhase) * 32;
          const pA = riverWorld(bx, ry - 22);
          const pB = riverWorld(bx, ry + 22);
          path(ctx, [pA, pB]);
          ctx.strokeStyle = "rgb(22 18 15 / 0.95)";
          ctx.lineWidth = 10;
          ctx.stroke();
          ctx.strokeStyle = "rgb(176 162 142 / 0.95)";
          ctx.lineWidth = 5.2;
          ctx.stroke();
        }
      } else if (cityStyle === "river_port") {
        const topBank: Point[] = [];
        const botBank: Point[] = [];
        const midLine: Point[] = [];
        for (let lx = -620; lx <= 620; lx += 18) {
          const ry = riverCurveY(lx);
          topBank.push(riverWorld(lx, ry - riverWidth * 0.5));
          botBank.push(riverWorld(lx, ry + riverWidth * 0.5));
          midLine.push(riverWorld(lx, ry));
        }
        path(ctx, [...topBank, ...botBank.reverse()], true);
        ctx.fillStyle = "rgb(46 78 96)";
        ctx.fill();

        path(ctx, midLine);
        ctx.strokeStyle = "rgb(82 126 144 / 0.34)";
        ctx.lineWidth = riverWidth * 0.32;
        ctx.stroke();

        // Stone river quays
        for (const bank of [topBank, botBank.reverse()]) {
          path(ctx, bank);
          ctx.strokeStyle = "rgb(22 18 15 / 0.9)";
          ctx.lineWidth = 5.5;
          ctx.stroke();
          ctx.strokeStyle = "rgb(154 142 126 / 0.84)";
          ctx.lineWidth = 2.2;
          ctx.stroke();
        }

        // Arched stone bridges
        for (const bx of [-220, 0, 220]) {
          const ry = riverCurveY(bx);
          const pA = riverWorld(bx, ry - riverWidth * 0.5 - 6);
          const pB = riverWorld(bx, ry + riverWidth * 0.5 + 6);
          path(ctx, [pA, pB]);
          ctx.strokeStyle = "rgb(22 18 15 / 0.94)";
          ctx.lineWidth = 12;
          ctx.stroke();
          ctx.strokeStyle = "rgb(164 150 132 / 0.95)";
          ctx.lineWidth = 6.5;
          ctx.stroke();
        }
      } else {
        // Curved Coastal Bay on randomized side
        const shore: Point[] = [];
        const waterPoly: Point[] = [];
        if (baySide === 0 || baySide === 3) {
          for (let x = -20; x <= W + 20; x += 16) {
            const y = (baySide === 0 ? H * 0.68 : H * 0.32) + Math.sin(x / 160 + riverPhase) * 34;
            shore.push([x, y]);
          }
          waterPoly.push(...shore, [W + 20, baySide === 0 ? H + 20 : -20], [-20, baySide === 0 ? H + 20 : -20]);
        } else {
          for (let y = -20; y <= H + 20; y += 16) {
            const x = (baySide === 1 ? W * 0.72 : W * 0.28) + Math.sin(y / 160 + riverPhase) * 34;
            shore.push([x, y]);
          }
          waterPoly.push(...shore, [baySide === 1 ? W + 20 : -20, H + 20], [baySide === 1 ? W + 20 : -20, -20]);
        }
        path(ctx, waterPoly, true);
        ctx.fillStyle = "rgb(44 74 92)";
        ctx.fill();
        path(ctx, shore);
        ctx.strokeStyle = "rgb(22 18 15 / 0.9)";
        ctx.lineWidth = 5.5;
        ctx.stroke();
        ctx.strokeStyle = "rgb(154 142 126 / 0.85)";
        ctx.lineWidth = 2.2;
        ctx.stroke();

        if (features.piers) {
          for (let i = 4; i < shore.length - 4; i += 6) {
            const [sx, sy] = shore[i];
            const len = 26 + dockRand() * 34;
            const dx = baySide === 1 ? len : baySide === 2 ? -len : 0;
            const dy = baySide === 0 ? len : baySide === 3 ? -len : 0;
            path(ctx, [[sx, sy], [sx + dx, sy + dy]]);
            ctx.strokeStyle = "rgb(24 20 16 / 0.85)";
            ctx.lineWidth = 8;
            ctx.stroke();
            ctx.strokeStyle = "rgb(144 128 108)";
            ctx.lineWidth = 5;
            ctx.stroke();
          }
        }
      }
    });
  }

  if (features.districts) {
    layer(scene, "realms", () => {
      const tints = [p.green, p.ember, p.water];
      for (let i = 0; i < cells.length; i++) {
        if (urbanFlags[i] !== "urban") continue;
        const tint = tints[i % tints.length];
        drawPolygon(ctx, cells[i]);
        ctx.fillStyle = color(tint, 0.12);
        ctx.fill();
      }
    });
  }

  if (features.transit) {
    layer(scene, "routes", () => {
      const urbanPts = sites.filter((_, i) => urbanFlags[i] === "urban").slice(0, 7);
      if (urbanPts.length >= 2) {
        path(ctx, urbanPts);
        ctx.strokeStyle = color(p.ember, 0.9);
        ctx.lineWidth = 2.6;
        ctx.stroke();
        urbanPts.forEach(([x, y]) => {
          ctx.fillStyle = color(p.ember);
          dot(ctx, x, y, 4.5);
          ctx.fillStyle = color(p.ground);
          dot(ctx, x, y, 2.2);
        });
      }
    });
  }

  if (features.grid) {
    ctx.save();
    ctx.globalAlpha *= scene.layers.grid.visible ? scene.layers.grid.opacity : 1;
    grid(ctx, p.ink, 24);
    ctx.restore();
  }
}
