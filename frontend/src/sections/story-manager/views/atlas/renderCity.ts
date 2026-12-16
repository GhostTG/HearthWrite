import { color, dot, grid, H, layer, mix, path, random, W, type Point, type RGB, type Scene } from "./engine";
import { drawMapVignette, drawOrnateCompassRose } from "./atlas2dCraft";
import type { CityStyle } from "./presets";
import { simulateCity } from "./citySim";
import { insetPolygon, polygonArea, polygonCentroid, subdivideBuildingLots, type Polygon } from "./voronoi";

const CITY_PALETTES: Array<{ roofs: RGB[]; nobleRoofs: RGB[]; dockRoofs: RGB[]; civic: RGB; ground: RGB; fields: RGB[] }> = [
  {
    // Mediterranean Terracotta & Olive
    roofs: [[172, 88, 58], [154, 100, 72], [134, 114, 96], [164, 126, 86], [142, 82, 62]],
    nobleRoofs: [[188, 94, 58], [176, 112, 74]],
    dockRoofs: [[118, 98, 82], [104, 88, 74]],
    civic: [198, 96, 58],
    ground: [46, 52, 38],
    fields: [[56, 70, 46], [68, 76, 48], [78, 72, 48], [50, 64, 44]],
  },
  {
    // Northern Blue-Slate & Pine
    roofs: [[84, 96, 112], [102, 112, 124], [122, 118, 112], [72, 84, 98], [138, 126, 110]],
    nobleRoofs: [[76, 98, 122], [96, 114, 134]],
    dockRoofs: [[88, 84, 78], [74, 78, 84]],
    civic: [158, 86, 66],
    ground: [38, 46, 42],
    fields: [[44, 60, 48], [52, 66, 54], [58, 68, 50], [38, 54, 44]],
  },
  {
    // Arid Ochre & Sandstone
    roofs: [[182, 146, 102], [166, 124, 86], [150, 114, 82], [192, 158, 116], [138, 98, 70]],
    nobleRoofs: [[198, 156, 108], [184, 132, 88]],
    dockRoofs: [[134, 108, 82], [120, 96, 74]],
    civic: [182, 88, 56],
    ground: [68, 56, 42],
    fields: [[88, 74, 52], [98, 82, 56], [78, 68, 48], [106, 88, 62]],
  },
  {
    // Highland Timber & Moss
    roofs: [[118, 92, 74], [136, 108, 84], [104, 102, 94], [148, 98, 68], [92, 86, 76]],
    nobleRoofs: [[148, 94, 66], [128, 104, 84]],
    dockRoofs: [[96, 84, 72], [86, 76, 66]],
    civic: [172, 94, 58],
    ground: [42, 48, 36],
    fields: [[48, 64, 42], [60, 72, 44], [54, 68, 48], [44, 58, 38]],
  },
];

function isBlockedByUserOps(px: number, py: number, padPx: number, ops?: Scene["sculptOps"]): boolean {
  if (!ops?.length) return false;
  for (const op of ops) {
    if (op.k === "blank") continue;
    if (op.pts && op.pts.length >= 2) {
      const thresh = Math.max(10, op.r * W * 0.55) + padPx;
      for (let i = 1; i < op.pts.length; i++) {
        const ax = op.pts[i - 1][0] * W, ay = op.pts[i - 1][1] * H;
        const bx = op.pts[i][0] * W, by = op.pts[i][1] * H;
        const dx = bx - ax, dy = by - ay;
        const len2 = dx * dx + dy * dy;
        const t = len2 > 1e-4 ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / len2)) : 0;
        if (Math.hypot(px - (ax + t * dx), py - (ay + t * dy)) <= thresh) return true;
      }
      continue;
    }
    if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
      const hw = op.w * W * 0.5 + padPx;
      const hh = op.h * H * 0.5 + padPx;
      if (Math.abs(px - op.x * W) <= hw && Math.abs(py - op.y * H) <= hh) return true;
      continue;
    }
    const rad = Math.max(12, op.r * W * (op.k === "clear_zone" ? 0.85 : 0.6)) + padPx;
    if (Math.hypot(px - op.x * W, py - op.y * H) <= rad) return true;
  }
  return false;
}

function drawPolygon(ctx: CanvasRenderingContext2D, poly: Polygon) {
  if (poly.length < 3) return;
  ctx.beginPath();
  ctx.moveTo(poly[0][0], poly[0][1]);
  for (let i = 1; i < poly.length; i++) ctx.lineTo(poly[i][0], poly[i][1]);
  ctx.closePath();
}

function drawHouse(ctx: CanvasRenderingContext2D, lot: Polygon, rand: () => number, roofs: RGB[], civic: RGB, isCivic = false) {
  const bldg = insetPolygon(lot, 1.3);
  if (bldg.length < 3 || polygonArea(bldg) < 24) return;

  drawPolygon(ctx, bldg.map(([x, y]) => [x + 2.0, y + 2.2] as Point));
  ctx.fillStyle = "rgb(18 14 12 / 0.50)";
  ctx.fill();

  const base = isCivic ? civic : roofs[Math.floor(rand() * roofs.length)];
  const shade = mix(base, [246, 236, 220], (rand() - 0.5) * 0.18);
  drawPolygon(ctx, bldg);
  ctx.fillStyle = color(shade, 0.96);
  ctx.fill();
  ctx.strokeStyle = "rgb(26 20 16 / 0.78)";
  ctx.lineWidth = 0.72;
  ctx.stroke();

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
    ctx.strokeStyle = "rgb(252 242 228 / 0.24)";
    ctx.lineWidth = 0.7;
    ctx.stroke();
  }
}

function drawCitadelWard(ctx: CanvasRenderingContext2D, ward: Polygon, civic: RGB) {
  // Fortified inner bailey terrace
  drawPolygon(ctx, ward);
  ctx.fillStyle = "rgb(66 58 50)";
  ctx.fill();
  ctx.strokeStyle = "rgb(154 142 128)";
  ctx.lineWidth = 2.8;
  ctx.stroke();
  ctx.strokeStyle = "rgb(28 22 18 / 0.85)";
  ctx.lineWidth = 0.9;
  ctx.stroke();

  // Corner watchtowers along bailey perimeter
  for (let i = 0; i < ward.length; i++) {
    ctx.fillStyle = "rgb(18 14 12 / 0.45)";
    dot(ctx, ward[i][0] + 1.4, ward[i][1] + 1.6, 4.2);
    ctx.fillStyle = "rgb(166 154 138)";
    dot(ctx, ward[i][0], ward[i][1], 3.8);
    ctx.strokeStyle = "rgb(32 26 22)";
    ctx.lineWidth = 0.9;
    ctx.stroke();
  }

  // Central stone keep donjon
  const [cx, cy] = polygonCentroid(ward);
  const kw = 22;
  const kh = 16;
  ctx.fillStyle = "rgb(18 14 12 / 0.55)";
  ctx.fillRect(cx - kw * 0.5 + 2.6, cy - kh * 0.5 + 2.8, kw, kh);
  ctx.fillStyle = color(civic, 0.96);
  ctx.fillRect(cx - kw * 0.5, cy - kh * 0.5, kw, kh);
  ctx.strokeStyle = "rgb(28 22 18 / 0.85)";
  ctx.lineWidth = 1.0;
  ctx.strokeRect(cx - kw * 0.5, cy - kh * 0.5, kw, kh);

  // Keep ridge cross & central turret
  ctx.strokeStyle = "rgb(252 242 228 / 0.35)";
  ctx.lineWidth = 0.9;
  ctx.beginPath();
  ctx.moveTo(cx - kw * 0.5, cy);
  ctx.lineTo(cx + kw * 0.5, cy);
  ctx.stroke();
  ctx.fillStyle = "rgb(188 176 158)";
  dot(ctx, cx, cy, 4.4);
  ctx.strokeStyle = "rgb(32 26 22)";
  ctx.stroke();
}

function drawCathedralWard(ctx: CanvasRenderingContext2D, ward: Polygon, civic: RGB) {
  // Stone sanctuary precinct + cloister lawn
  drawPolygon(ctx, ward);
  ctx.fillStyle = "rgb(64 60 52)";
  ctx.fill();
  ctx.strokeStyle = "rgb(32 26 22 / 0.7)";
  ctx.lineWidth = 1.0;
  ctx.stroke();

  const [cx, cy] = polygonCentroid(ward);
  ctx.save();
  ctx.translate(cx, cy);
  // Cruciform nave + transept shadow
  ctx.fillStyle = "rgb(18 14 12 / 0.52)";
  ctx.fillRect(-15 + 2.4, -5 + 2.6, 30, 10);
  ctx.fillRect(-5 + 2.4, -12 + 2.6, 10, 24);
  // Cruciform cathedral roof
  ctx.fillStyle = color(mix(civic, [214, 198, 174], 0.22), 0.96);
  ctx.fillRect(-15, -5, 30, 10);
  ctx.fillRect(-5, -12, 10, 24);
  ctx.strokeStyle = "rgb(28 22 18 / 0.85)";
  ctx.lineWidth = 0.95;
  ctx.strokeRect(-15, -5, 30, 10);
  ctx.strokeRect(-5, -12, 10, 24);
  // Crossing ridge lines + spire dome
  ctx.strokeStyle = "rgb(252 242 228 / 0.35)";
  ctx.beginPath();
  ctx.moveTo(-15, 0); ctx.lineTo(15, 0);
  ctx.moveTo(0, -12); ctx.lineTo(0, 12);
  ctx.stroke();
  ctx.fillStyle = "rgb(218 194 152)";
  dot(ctx, 0, 0, 3.8);
  ctx.strokeStyle = "rgb(32 26 22)";
  ctx.stroke();
  ctx.restore();
}

function drawMarketWard(ctx: CanvasRenderingContext2D, ward: Polygon, rand: () => number) {
  drawPolygon(ctx, ward);
  ctx.fillStyle = "rgb(98 88 76)";
  ctx.fill();
  ctx.strokeStyle = "rgb(28 22 18 / 0.65)";
  ctx.lineWidth = 1.2;
  ctx.stroke();

  const [px, py] = polygonCentroid(ward);
  // Striped merchant awnings / stalls arranged neatly around plaza perimeter
  const stallColors = ["rgb(184 92 58 / 0.92)", "rgb(196 168 112 / 0.92)", "rgb(112 142 138 / 0.92)"];
  for (let i = 0; i < ward.length; i++) {
    const a = ward[i];
    const b = ward[(i + 1) % ward.length];
    const mx = (a[0] + b[0]) * 0.5;
    const my = (a[1] + b[1]) * 0.5;
    const sx = px + (mx - px) * 0.62;
    const sy = py + (my - py) * 0.62;
    const ang = Math.atan2(b[1] - a[1], b[0] - a[0]);
    ctx.save();
    ctx.translate(sx, sy);
    ctx.rotate(ang);
    ctx.fillStyle = stallColors[i % stallColors.length];
    ctx.fillRect(-5.5, -2.5, 11, 5);
    ctx.strokeStyle = "rgb(28 22 18 / 0.65)";
    ctx.lineWidth = 0.6;
    ctx.strokeRect(-5.5, -2.5, 11, 5);
    ctx.restore();
  }

  // Central stone fountain / market cross
  ctx.fillStyle = "rgb(66 98 112)";
  dot(ctx, px, py, 6.5);
  ctx.strokeStyle = "rgb(186 174 158)";
  ctx.lineWidth = 1.6;
  ctx.stroke();
  if (rand() < 0.5) {
    ctx.fillStyle = "rgb(218 206 188)";
    dot(ctx, px, py, 2.2);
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
  ctx.strokeStyle = "rgb(142 128 110 / 0.45)";
  ctx.lineWidth = 1.5;
  for (let i = 0; i < ward.length; i += Math.max(1, Math.floor(ward.length / 3))) {
    const mid: Point = [(ward[i][0] + ward[(i + 1) % ward.length][0]) * 0.5, (ward[i][1] + ward[(i + 1) % ward.length][1]) * 0.5];
    ctx.beginPath();
    ctx.moveTo(cx, cy);
    ctx.lineTo(mid[0], mid[1]);
    ctx.stroke();
  }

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
  ctx.lineWidth = 1.05;
  ctx.stroke();

  const [cx, cy] = polygonCentroid(field);
  if (rand() < 0.45) {
    for (let t = 0; t < 4; t++) {
      const v = field[Math.floor(rand() * field.length)];
      const k = 0.35 + rand() * 0.45;
      const tx = cx + (v[0] - cx) * k;
      const ty = cy + (v[1] - cy) * k;
      const r = 2.6 + rand() * 3.2;
      ctx.fillStyle = "rgb(20 26 18 / 0.32)";
      dot(ctx, tx + 1.4, ty + 1.5, r);
      ctx.fillStyle = "rgb(56 84 48 / 0.82)";
      dot(ctx, tx, ty, r);
    }
  }
}

export function renderCity(scene: Scene) {
  const { ctx, palette: p, features, seed, style, preview } = scene;
  const cityStyle = (style || "walled_radial") as CityStyle;
  const sim = simulateCity(seed, cityStyle, preview);
  const rand = random(`${seed}:${cityStyle}:render-v3`);
  const cityPal = CITY_PALETTES[sim.paletteIndex % CITY_PALETTES.length];
  const { cells, roles, wallEdges, arterials, bridges, piers, hillX, hillY, riverPhase, riverWidth, baySide, riverWorld, riverCurveY } = sim;

  const isUrbanLike = (r: string) =>
    r === "artisan" || r === "noble" || r === "citadel" || r === "market" || r === "cathedral" || r === "park" || r === "docks";

  layer(scene, "terrain", () => {
    ctx.fillStyle = color(cityPal.ground, 1);
    ctx.fillRect(0, 0, W, H);

    // 1. Countryside farmland patchwork
    for (let i = 0; i < cells.length; i++) {
      if (roles[i] === "field") drawFieldWard(ctx, cells[i], rand, cityPal.fields);
    }

    // Subtle elevation contours around the acropolis / high ground
    ctx.save();
    ctx.strokeStyle = "rgb(240 226 204 / 0.09)";
    ctx.lineWidth = 1.0;
    for (const r of [68, 122, 178]) {
      ctx.beginPath();
      ctx.ellipse(hillX, hillY, r * 1.15, r * 0.88, 0.25, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.restore();

    // 2. Cobblestone urban base & street hierarchy
    for (let i = 0; i < cells.length; i++) {
      const role = roles[i];
      if (!isUrbanLike(role) && role !== "suburb") continue;
      drawPolygon(ctx, cells[i]);
      ctx.fillStyle =
        role === "docks" ? "rgb(48 44 40)"
          : role === "noble" ? "rgb(48 54 44)"
            : isUrbanLike(role) ? "rgb(42 36 32)"
              : "rgb(52 54 42)";
      ctx.fill();
      ctx.strokeStyle = isUrbanLike(role) ? "rgb(104 94 82 / 0.58)" : "rgb(82 78 66 / 0.35)";
      ctx.lineWidth = isUrbanLike(role) ? 4.2 : 2.6;
      ctx.lineJoin = "round";
      ctx.stroke();
      ctx.strokeStyle = "rgb(24 20 17 / 0.72)";
      ctx.lineWidth = 1;
      ctx.stroke();
    }

    // 3. Regional arterial highways converging on the city hub (drawn beneath landmarks & walls)
    ctx.save();
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    for (const road of arterials) {
      if (road.points.length < 2) continue;
      path(ctx, road.points);
      ctx.strokeStyle = "rgb(26 22 18 / 0.72)";
      ctx.lineWidth = 9.5;
      ctx.stroke();
      ctx.strokeStyle = "rgb(122 110 94 / 0.88)";
      ctx.lineWidth = 6.2;
      ctx.stroke();
    }
    ctx.restore();

    // 4. Functional Ward Buildings & Landmarks
    for (let i = 0; i < cells.length; i++) {
      const role = roles[i];
      if (!isUrbanLike(role) && role !== "suburb") continue;
      const ward = insetPolygon(cells[i], isUrbanLike(role) ? 4.0 : 5.2);
      if (ward.length < 3 || polygonArea(ward) < 150) continue;

      if (role === "market") {
        drawMarketWard(ctx, ward, rand);
        continue;
      }
      if (role === "citadel") {
        const [cx, cy] = polygonCentroid(ward);
        if (!isBlockedByUserOps(cx, cy, 18, scene.sculptOps)) drawCitadelWard(ctx, ward, cityPal.civic);
        continue;
      }
      if (role === "cathedral") {
        const [cx, cy] = polygonCentroid(ward);
        if (!isBlockedByUserOps(cx, cy, 18, scene.sculptOps)) drawCathedralWard(ctx, ward, cityPal.civic);
        continue;
      }
      if (role === "park") {
        const [cx, cy] = polygonCentroid(ward);
        if (!isBlockedByUserOps(cx, cy, 14, scene.sculptOps)) drawParkWard(ctx, ward, rand, preview);
        continue;
      }

      // Inner courtyard backing (noble villas get lush walled gardens!)
      drawPolygon(ctx, ward);
      ctx.fillStyle =
        role === "noble" ? "rgb(62 78 52 / 0.90)"
          : role === "docks" ? "rgb(64 58 50 / 0.92)"
            : role === "suburb" ? "rgb(60 66 48 / 0.72)"
              : "rgb(56 48 42 / 0.86)";
      ctx.fill();

      const minLotArea =
        preview ? 320
          : role === "noble" ? 410
            : role === "docks" ? 310
              : role === "suburb" ? 390
                : 195;
      const gap = role === "noble" ? 4.4 : role === "docks" ? 2.8 : role === "suburb" ? 4.2 : 2.3;
      const palette = role === "noble" ? cityPal.nobleRoofs : role === "docks" ? cityPal.dockRoofs : cityPal.roofs;
      const lots = subdivideBuildingLots(ward, rand, minLotArea, gap);
      for (const lot of lots) {
        if (role === "suburb" && rand() < 0.42) continue;
        if (role === "noble" && rand() < 0.24) continue;
        if (role === "artisan" && rand() < 0.08) continue;
        const [lx, ly] = polygonCentroid(lot);
        if (isBlockedByUserOps(lx, ly, 8, scene.sculptOps)) continue;
        drawHouse(ctx, lot, rand, palette, cityPal.civic, false);
      }
    }
  });

  // 5. Rivers, Canals, Coastal Bays, Stone Quays, Wooden Piers & Arched Bridges
  layer(scene, "water", () => {
    if (cityStyle === "river_port") {
      const riverPts: Point[] = [];
      for (let lx = -700; lx <= 700; lx += 22) {
        riverPts.push(riverWorld(lx, riverCurveY(lx)));
      }
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      path(ctx, riverPts);
      ctx.strokeStyle = "rgb(112 102 88 / 0.85)";
      ctx.lineWidth = riverWidth + 14;
      ctx.stroke();
      ctx.strokeStyle = color(p.water, 0.94);
      ctx.lineWidth = riverWidth;
      ctx.stroke();
      ctx.strokeStyle = "rgb(168 206 218 / 0.28)";
      ctx.lineWidth = Math.max(4, riverWidth * 0.24);
      ctx.stroke();
    } else if (cityStyle === "canal_city") {
      const mainPts: Point[] = [];
      for (let lx = -700; lx <= 700; lx += 24) {
        mainPts.push(riverWorld(lx, Math.sin(lx / 130 + riverPhase) * 30));
      }
      const cross1: Point[] = [];
      const cross2: Point[] = [];
      for (let ly = -520; ly <= 520; ly += 24) {
        cross1.push(riverWorld(108 - Math.sin(ly / 95) * 16, ly));
        cross2.push(riverWorld(-112 - Math.cos(ly / 100) * 16, ly));
      }
      ctx.lineCap = "round";
      for (const [pts, w] of [[mainPts, 36], [cross1, 24], [cross2, 24]] as const) {
        path(ctx, pts);
        ctx.strokeStyle = "rgb(116 104 90 / 0.88)";
        ctx.lineWidth = w + 10;
        ctx.stroke();
        ctx.strokeStyle = color(p.water, 0.94);
        ctx.lineWidth = w;
        ctx.stroke();
      }
    } else if (cityStyle === "coastal_bay") {
      const coastPts: Point[] = [];
      if (baySide === 0) {
        coastPts.push([0, H]);
        for (let x = 0; x <= W; x += 24) coastPts.push([x, H * 0.67 + Math.sin(x / 155 + riverPhase) * 32]);
        coastPts.push([W, H]);
      } else if (baySide === 1) {
        coastPts.push([W, 0]);
        for (let y = 0; y <= H; y += 24) coastPts.push([W * 0.70 + Math.sin(y / 155 + riverPhase) * 32, y]);
        coastPts.push([W, H]);
      } else if (baySide === 2) {
        coastPts.push([0, 0]);
        for (let y = 0; y <= H; y += 24) coastPts.push([W * 0.30 + Math.sin(y / 155 + riverPhase) * 32, y]);
        coastPts.push([0, H]);
      } else {
        coastPts.push([0, 0]);
        for (let x = 0; x <= W; x += 24) coastPts.push([x, H * 0.33 + Math.sin(x / 155 + riverPhase) * 32]);
        coastPts.push([W, 0]);
      }
      drawPolygon(ctx, coastPts);
      ctx.fillStyle = color(p.water, 0.94);
      ctx.fill();
      ctx.strokeStyle = "rgb(122 110 94)";
      ctx.lineWidth = 6.5;
      ctx.stroke();
    }

    // Timber harbor piers & moored vessels along waterfront docks
    if (piers.length) {
      ctx.save();
      ctx.lineCap = "butt";
      for (const pier of piers) {
        ctx.strokeStyle = "rgb(26 20 16 / 0.55)";
        ctx.lineWidth = 6.5;
        ctx.beginPath();
        ctx.moveTo(pier.start[0] + 1.4, pier.start[1] + 1.6);
        ctx.lineTo(pier.end[0] + 1.4, pier.end[1] + 1.6);
        ctx.stroke();

        ctx.strokeStyle = "rgb(142 118 90)";
        ctx.lineWidth = 4.2;
        ctx.beginPath();
        ctx.moveTo(pier.start[0], pier.start[1]);
        ctx.lineTo(pier.end[0], pier.end[1]);
        ctx.stroke();
      }
      ctx.restore();
    }

    // Arched stone bridges across rivers & canals
    for (const br of bridges) {
      if (isBlockedByUserOps(br.p[0], br.p[1], 10, scene.sculptOps)) continue;
      ctx.save();
      ctx.translate(br.p[0], br.p[1]);
      ctx.rotate(br.angle);
      ctx.fillStyle = "rgb(18 14 12 / 0.45)";
      ctx.fillRect(-br.span * 0.5 + 2, -6 + 2, br.span, 12);
      ctx.fillStyle = "rgb(156 142 126)";
      ctx.fillRect(-br.span * 0.5, -5.5, br.span, 11);
      ctx.strokeStyle = "rgb(36 28 24)";
      ctx.lineWidth = 1.2;
      ctx.strokeRect(-br.span * 0.5, -5.5, br.span, 11);
      ctx.restore();
    }
  });

  // 6. Terrain-Anchored Curtain Walls, Bastion Towers & Arterial Gatehouses
  if ((cityStyle === "walled_radial" || (features.borders && (cityStyle === "river_port" || cityStyle === "coastal_bay"))) && wallEdges.length) {
    layer(scene, "terrain", () => {
      ctx.save();
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      // Subtle exterior defensive ditch shadow
      ctx.strokeStyle = "rgb(18 14 12 / 0.50)";
      ctx.lineWidth = 8.4;
      for (const [a, b] of wallEdges) {
        ctx.beginPath();
        ctx.moveTo(a[0] + 1.6, a[1] + 1.8);
        ctx.lineTo(b[0] + 1.6, b[1] + 1.8);
        ctx.stroke();
      }
      // Stone masonry curtain wall
      ctx.strokeStyle = "rgb(164 152 136)";
      ctx.lineWidth = 4.6;
      for (const [a, b] of wallEdges) {
        ctx.beginPath();
        ctx.moveTo(a[0], a[1]);
        ctx.lineTo(b[0], b[1]);
        ctx.stroke();
      }
      ctx.strokeStyle = "rgb(34 28 24 / 0.85)";
      ctx.lineWidth = 1.1;
      for (const [a, b] of wallEdges) {
        ctx.beginPath();
        ctx.moveTo(a[0], a[1]);
        ctx.lineTo(b[0], b[1]);
        ctx.stroke();
      }

      // Circular bastion towers along wall corners
      const towers: Point[] = [];
      for (const [a] of wallEdges) {
        if (towers.every((t) => Math.hypot(t[0] - a[0], t[1] - a[1]) > 46)) {
          towers.push(a);
        }
      }
      for (const [tx, ty] of towers) {
        ctx.fillStyle = "rgb(18 14 12 / 0.45)";
        dot(ctx, tx + 1.4, ty + 1.6, 5.0);
        ctx.fillStyle = "rgb(176 164 148)";
        dot(ctx, tx, ty, 4.4);
        ctx.strokeStyle = "rgb(34 28 24)";
        ctx.lineWidth = 1.0;
        ctx.stroke();
      }

      // Fortified twin-tower Gatehouses where arterial highways pierce the wall
      for (const road of arterials) {
        if (!road.gatePoint) continue;
        const [gx, gy] = road.gatePoint;
        ctx.fillStyle = "rgb(18 14 12 / 0.55)";
        ctx.fillRect(gx - 7 + 1.5, gy - 7 + 1.5, 14, 14);
        ctx.fillStyle = color(cityPal.civic, 0.96);
        ctx.fillRect(gx - 6.5, gy - 6.5, 13, 13);
        ctx.strokeStyle = "rgb(28 22 18)";
        ctx.lineWidth = 1.2;
        ctx.strokeRect(gx - 6.5, gy - 6.5, 13, 13);
      }
      ctx.restore();
    });
  }

  // Optional crisp survey grid overlay
  if (features.contours) {
    layer(scene, "grid", () => {
      grid(ctx, p.ink, 48);
    });
  }

  // Tier 2 2D Watabou Parity: ornate brass compass rose & warm atmospheric vignette
  if (!preview && !scene.interactive) {
    drawOrnateCompassRose(ctx, 64, H - 62, 24, "rgba(218, 178, 126, 0.72)", "rgba(184, 92, 58, 0.90)");
    drawMapVignette(ctx, W, H, 0.28);
  }
}
