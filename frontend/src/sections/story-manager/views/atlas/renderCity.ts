import { color, dot, grid, H, layer, mix, path, random, W, type Point, type RGB, type Scene } from "./engine";
import type { CityStyle } from "./presets";

function insetQuad(quad: [Point, Point, Point, Point], inset: number): [Point, Point, Point, Point] | null {
  const cx = (quad[0][0] + quad[1][0] + quad[2][0] + quad[3][0]) / 4;
  const cy = (quad[0][1] + quad[1][1] + quad[2][1] + quad[3][1]) / 4;
  const out = quad.map(([x, y]) => {
    const dx = x - cx;
    const dy = y - cy;
    const len = Math.hypot(dx, dy);
    if (len <= inset * 1.45) return null;
    const scale = (len - inset) / len;
    return [cx + dx * scale, cy + dy * scale] as Point;
  });
  if (out.some((pt) => pt === null)) return null;
  return out as [Point, Point, Point, Point];
}

function bilerp(quad: [Point, Point, Point, Point], u: number, v: number): Point {
  const [tl, tr, br, bl] = quad;
  const topX = tl[0] + (tr[0] - tl[0]) * u;
  const topY = tl[1] + (tr[1] - tl[1]) * u;
  const botX = bl[0] + (br[0] - bl[0]) * u;
  const botY = bl[1] + (br[1] - bl[1]) * u;
  return [topX + (botX - topX) * v, topY + (botY - topY) * v];
}

// Watabou-style medieval/architectural courtyard block with perimeter rowhouses, varied roofs & drop shadows
function drawArchitecturalBlock(
  ctx: CanvasRenderingContext2D,
  block: [Point, Point, Point, Point],
  rand: () => number,
  preview: boolean,
  isPark: boolean,
  isCivic: boolean,
) {
  const yardColor: RGB = [58, 50, 42];
  const parkGround: RGB = [66, 86, 62];
  const roofTerracotta: RGB = [152, 86, 62];
  const roofSlate: RGB = [104, 106, 110];
  const roofWarmStone: RGB = [138, 120, 102];
  const roofCivic: RGB = [174, 94, 64];
  const shadowInk: RGB = [20, 16, 14];
  const outlineInk: RGB = [30, 24, 20];

  // Courtyard / block base
  path(ctx, block, true);
  ctx.fillStyle = color(isPark ? parkGround : yardColor, 0.92);
  ctx.fill();
  ctx.strokeStyle = color(outlineInk, 0.45);
  ctx.lineWidth = 0.7;
  ctx.stroke();

  if (isPark) {
    // Landscaped paths + shaded tree canopy clusters
    const c = bilerp(block, 0.5, 0.5);
    path(ctx, [bilerp(block, 0.08, 0.5), c, bilerp(block, 0.92, 0.5)]);
    ctx.strokeStyle = color([122, 110, 96], 0.45);
    ctx.lineWidth = 1.4;
    ctx.stroke();
    path(ctx, [bilerp(block, 0.5, 0.08), c, bilerp(block, 0.5, 0.92)]);
    ctx.stroke();
    const trees = preview ? 5 : 10;
    for (let t = 0; t < trees; t++) {
      const [tx, ty] = bilerp(block, 0.16 + rand() * 0.68, 0.16 + rand() * 0.68);
      const r = 2.4 + rand() * 2.4;
      ctx.fillStyle = color(shadowInk, 0.35);
      dot(ctx, tx + 1.2, ty + 1.2, r);
      ctx.fillStyle = color([74, 108, 66], 0.88);
      dot(ctx, tx, ty, r);
    }
    return;
  }

  const drawHouse = (u0: number, v0: number, u1: number, v1: number, civic = false) => {
    const poly: Point[] = [
      bilerp(block, u0, v0),
      bilerp(block, u1, v0),
      bilerp(block, u1, v1),
      bilerp(block, u0, v1),
    ];
    // Cast SE shadow
    path(ctx, poly.map(([x, y]) => [x + 1.8, y + 2.0] as Point), true);
    ctx.fillStyle = color(shadowInk, 0.48);
    ctx.fill();

    // Varied pitched roof tint
    const pick = rand();
    const baseRoof = civic
      ? roofCivic
      : pick < 0.34
        ? roofTerracotta
        : pick < 0.66
          ? roofWarmStone
          : roofSlate;
    const tone = mix(baseRoof, [240, 228, 210], (rand() - 0.5) * 0.16);
    path(ctx, poly, true);
    ctx.fillStyle = color(tone, 0.96);
    ctx.fill();
    ctx.strokeStyle = color(outlineInk, 0.72);
    ctx.lineWidth = 0.7;
    ctx.stroke();

    // Subtle ridge line along roof center
    const ridgeA = bilerp(block, u0 + 0.02, (v0 + v1) / 2);
    const ridgeB = bilerp(block, u1 - 0.02, (v0 + v1) / 2);
    path(ctx, [ridgeA, ridgeB]);
    ctx.strokeStyle = color([245, 236, 222], 0.22);
    ctx.lineWidth = 0.65;
    ctx.stroke();
  };

  if (isCivic) {
    // Grand cathedral / guildhall with open forecourt
    drawHouse(0.14, 0.14, 0.86, 0.56, true);
    drawHouse(0.32, 0.56, 0.68, 0.86, true);
    return;
  }

  // Perimeter medieval rowhouses around an open inner courtyard (organic & varied!)
  const topCount = 2 + Math.floor(rand() * 3);
  const botCount = 2 + Math.floor(rand() * 3);
  const pad = 0.04;
  const gap = 0.03;

  // North row
  const topW = (1 - pad * 2 - gap * (topCount - 1)) / topCount;
  for (let i = 0; i < topCount; i++) {
    if (rand() < 0.08) continue;
    const u0 = pad + i * (topW + gap);
    const depth = 0.24 + rand() * 0.12;
    drawHouse(u0, pad, u0 + topW, pad + depth);
  }
  // South row
  const botW = (1 - pad * 2 - gap * (botCount - 1)) / botCount;
  for (let i = 0; i < botCount; i++) {
    if (rand() < 0.08) continue;
    const u0 = pad + i * (botW + gap);
    const depth = 0.24 + rand() * 0.12;
    drawHouse(u0, 1 - pad - depth, u0 + botW, 1 - pad);
  }
  // West & East flank wings
  if (rand() > 0.25) drawHouse(pad, 0.38, pad + 0.22, 0.62);
  if (rand() > 0.25) drawHouse(1 - pad - 0.22, 0.38, 1 - pad, 0.62);
}

function renderWalledRadial(scene: Scene, rand: () => number) {
  const { ctx, palette: p, features, preview } = scene;
  const cx = W * (0.48 + (rand() - 0.5) * 0.1);
  const cy = H * (0.5 + (rand() - 0.5) * 0.08);
  const rx = 250 + rand() * 34;
  const ry = 195 + rand() * 24;
  const rot = (rand() - 0.5) * 0.55;
  const phase = rand() * Math.PI * 2;
  const wallVerts = 16;

  // Organic irregular fortified medieval curtain wall (NO symmetric spiderweb funnel!)
  const wallPts: Point[] = Array.from({ length: wallVerts }, (_, i) => {
    const a = (i / wallVerts) * Math.PI * 2;
    const wobble = 0.88 + Math.sin(a * 3 + phase) * 0.09 + Math.cos(a * 2 - phase) * 0.06;
    const lx = Math.cos(a) * rx * wobble;
    const ly = Math.sin(a) * ry * wobble;
    return [
      cx + lx * Math.cos(rot) - ly * Math.sin(rot),
      cy + lx * Math.sin(rot) + ly * Math.cos(rot),
    ];
  });

  // Point-in-polygon helper to clip internal city blocks cleanly inside the fortified wall
  const insideWall = (pt: Point): boolean => {
    let inside = false;
    for (let i = 0, j = wallPts.length - 1; i < wallVerts; j = i++) {
      const [xi, yi] = wallPts[i];
      const [xj, yj] = wallPts[j];
      const hit = (yi > pt[1]) !== (yj > pt[1]) && pt[0] < ((xj - xi) * (pt[1] - yi)) / (yj - yi + 1e-6) + xi;
      if (hit) inside = !inside;
    }
    return inside;
  };

  // Organic curved street mesh inside the walled town (rotated independently per seed!)
  const angle = rot + (rand() - 0.5) * 0.4;
  const ca = Math.cos(angle);
  const sa = Math.sin(angle);
  const toWorld = (x: number, y: number): Point => [
    cx + x * ca - y * sa,
    cy + x * sa + y * ca,
  ];
  const colX = [-260, -192, -124, -56, 12, 82, 152, 222, 286].map((v) => v + (rand() - 0.5) * 14);
  const rowY = [-220, -152, -88, -22, 44, 110, 176, 238].map((v) => v + (rand() - 0.5) * 12);
  const nodes: Point[][] = rowY.map((y) =>
    colX.map((x) => toWorld(x + Math.sin(y / 110 + phase) * 14, y + Math.cos(x / 130 + phase) * 12)),
  );
  const marketR = 3;
  const marketC = 4;

  layer(scene, "terrain", () => {
    // Organic countryside pasture with soft irregular agricultural patches & hedgerows
    ctx.fillStyle = color([48, 56, 42]);
    ctx.fillRect(0, 0, W, H);
    for (let f = 0; f < 22; f++) {
      const fx = rand() * W;
      const fy = rand() * H;
      const fw = 70 + rand() * 110;
      const fh = 50 + rand() * 85;
      const fa = (rand() - 0.5) * 0.6;
      ctx.save();
      ctx.translate(fx, fy);
      ctx.rotate(fa);
      ctx.fillStyle = color(f % 3 === 0 ? [58, 68, 48] : f % 3 === 1 ? [66, 66, 46] : [52, 62, 46], 0.65);
      ctx.fillRect(-fw / 2, -fh / 2, fw, fh);
      ctx.strokeStyle = color([36, 44, 32], 0.5);
      ctx.lineWidth = 1.2;
      ctx.strokeRect(-fw / 2, -fh / 2, fw, fh);
      ctx.restore();
    }

    // Scattered countryside trees outside the walls
    for (let t = 0; t < 65; t++) {
      const tx = 14 + rand() * (W - 28);
      const ty = 14 + rand() * (H - 28);
      if (insideWall([tx, ty])) continue;
      const r = 3 + rand() * 4.5;
      ctx.fillStyle = color([22, 28, 20], 0.32);
      dot(ctx, tx + 1.5, ty + 1.5, r);
      ctx.fillStyle = color([54, 80, 48], 0.78);
      dot(ctx, tx, ty, r);
    }

    // 4 curving countryside trade roads leading into the 4 cardinal city gates
    const gateIndices = [0, 4, 8, 12];
    for (const gi of gateIndices) {
      const [gx, gy] = wallPts[gi];
      const dx = gx - cx;
      const dy = gy - cy;
      const len = Math.hypot(dx, dy) || 1;
      const ux = dx / len;
      const uy = dy / len;
      const mid: Point = [gx + ux * 160 - uy * 35 * (gi % 8 === 0 ? 1 : -1), gy + uy * 160 + ux * 35 * (gi % 8 === 0 ? 1 : -1)];
      const far: Point = [gx + ux * 520, gy + uy * 520];
      ctx.beginPath();
      ctx.moveTo(gx, gy);
      ctx.quadraticCurveTo(mid[0], mid[1], far[0], far[1]);
      ctx.strokeStyle = color([26, 22, 18], 0.7);
      ctx.lineWidth = 6;
      ctx.stroke();
      ctx.strokeStyle = color([112, 100, 84], 0.62);
      ctx.lineWidth = 3;
      ctx.stroke();
    }

    // Clip walled city interior cleanly inside the fortified curtain wall
    ctx.save();
    path(ctx, wallPts, true);
    ctx.clip();

    ctx.fillStyle = color([44, 38, 34]);
    ctx.fillRect(0, 0, W, H);

    // Architectural blocks strictly inset inside the curved internal street cells
    for (let r = 0; r < rowY.length - 1; r++) {
      for (let c = 0; c < colX.length - 1; c++) {
        const cell: [Point, Point, Point, Point] = [
          nodes[r][c],
          nodes[r][c + 1],
          nodes[r + 1][c + 1],
          nodes[r + 1][c],
        ];
        const center: Point = [(cell[0][0] + cell[2][0]) / 2, (cell[0][1] + cell[2][1]) / 2];
        if (!insideWall(center)) continue;
        const block = insetQuad(cell, r === marketR || c === marketC ? 7.5 : 5.8);
        if (!block) continue;
        const isMarket = r === marketR && c === marketC;
        if (isMarket) {
          // Open cobbled market square with central fountain/monument
          path(ctx, block, true);
          ctx.fillStyle = color([92, 82, 70]);
          ctx.fill();
          ctx.strokeStyle = color([30, 24, 20], 0.65);
          ctx.lineWidth = 1;
          ctx.stroke();
          ctx.fillStyle = color([168, 92, 62]);
          dot(ctx, center[0], center[1], 6);
        } else {
          drawArchitecturalBlock(ctx, block, rand, preview, rand() < 0.12, r === marketR - 1 && c === marketC);
        }
      }
    }

    // Internal cobblestone streets
    const drawStreet = (pts: Point[], major: boolean) => {
      path(ctx, pts);
      ctx.strokeStyle = color([24, 20, 17], 0.88);
      ctx.lineWidth = major ? 6.5 : 4.2;
      ctx.stroke();
      ctx.strokeStyle = color(major ? [122, 108, 92] : [86, 76, 66], major ? 0.72 : 0.46);
      ctx.lineWidth = major ? 3.6 : 2;
      ctx.stroke();
    };
    for (let c = 0; c < colX.length; c++) drawStreet(nodes.map((row) => row[c]), c === marketC);
    for (let r = 0; r < rowY.length; r++) drawStreet(nodes[r], r === marketR);
    ctx.restore();

    // Fortified stone curtain wall + bastion towers & gatehouses
    path(ctx, wallPts, true);
    ctx.strokeStyle = color([20, 16, 14], 0.92);
    ctx.lineWidth = 7.5;
    ctx.stroke();
    ctx.strokeStyle = color([156, 144, 130], 0.94);
    ctx.lineWidth = 3.6;
    ctx.stroke();
    wallPts.forEach(([wx, wy], i) => {
      const isGate = gateIndices.includes(i);
      ctx.fillStyle = color(isGate ? [174, 96, 64] : [168, 156, 140]);
      dot(ctx, wx, wy, isGate ? 6.5 : 4.6);
      ctx.strokeStyle = color([24, 20, 16], 0.88);
      ctx.lineWidth = 1.2;
      ctx.stroke();
    });
  });

  if (features.districts) {
    layer(scene, "realms", () => {
      const polyA: Point[] = [nodes[1][2], nodes[1][4], nodes[3][4], nodes[3][2]];
      const polyB: Point[] = [nodes[3][4], nodes[3][6], nodes[5][6], nodes[5][4]];
      [polyA, polyB].forEach((poly, i) => {
        const tint = [p.green, p.ember][i];
        path(ctx, poly, true);
        ctx.fillStyle = color(tint, 0.14);
        ctx.fill();
        ctx.setLineDash([6, 4]);
        ctx.strokeStyle = color(tint, 0.78);
        ctx.lineWidth = 1.8;
        ctx.stroke();
      });
      ctx.setLineDash([]);
    });
  }

  if (features.transit) {
    layer(scene, "routes", () => {
      path(ctx, nodes[marketR].slice(1, -1));
      ctx.strokeStyle = color(p.ember, 0.9);
      ctx.lineWidth = 2.4;
      ctx.stroke();
      nodes[marketR].slice(2, -2).forEach(([x, y]) => {
        ctx.fillStyle = color(p.ember);
        dot(ctx, x, y, 4);
        ctx.fillStyle = color(p.ground);
        dot(ctx, x, y, 2);
      });
    });
  }
}

function renderOrganicCity(scene: Scene, style: Exclude<CityStyle, "walled_radial">, rand: () => number) {
  const { ctx, palette: p, features, seed, preview } = scene;
  const angle = (rand() - 0.5) * 0.72;
  const phase = rand() * Math.PI * 2;
  const ca = Math.cos(angle);
  const sa = Math.sin(angle);
  const rot = (x: number, y: number): Point => [
    W / 2 + (x - W / 2) * ca - (y - H / 2) * sa,
    H / 2 + (x - W / 2) * sa + (y - H / 2) * ca,
  ];

  const colCount = 16;
  const rowCount = 12;
  const baseX: number[] = [];
  let cx = -240;
  for (let c = 0; c < colCount; c++) {
    baseX.push(cx);
    cx += 82 + Math.round(rand() * 24);
  }
  const baseY: number[] = [];
  let cy = -210;
  for (let r = 0; r < rowCount; r++) {
    baseY.push(cy);
    cy += 74 + Math.round(rand() * 20);
  }

  const warpX = (x: number, y: number) => x + Math.sin(y / 138 + phase) * 15;
  const warpY = (x: number, y: number) => y + Math.cos(x / 175 + phase * 0.8) * 13;
  const nodes: Point[][] = baseY.map((y) =>
    baseX.map((x) => rot(warpX(x, y), warpY(x, y))),
  );

  const majorCol = 4 + Math.floor(rand() * 4);
  const majorRow = 3 + Math.floor(rand() * 2);

  const riverY = (x: number) =>
    (style === "coastal_bay" ? 405 : 300) + Math.sin(x / 145 + phase) * 36;
  const riverWidth = 54 + rand() * 20;

  const isWaterPoint = (pt: Point): boolean => {
    if (style === "crossroads") return false;
    const dx = pt[0] - W / 2;
    const dy = pt[1] - H / 2;
    const lx = W / 2 + dx * ca + dy * sa;
    const ly = H / 2 - dx * sa + dy * ca;
    const ry = riverY(lx);
    if (style === "coastal_bay") return ly > ry;
    return Math.abs(ly - ry) < riverWidth * 0.64;
  };

  layer(scene, "terrain", () => {
    ctx.fillStyle = color(style === "crossroads" ? [48, 54, 42] : [42, 36, 32]);
    ctx.fillRect(0, 0, W, H);

    for (let r = 0; r < rowCount - 1; r++) {
      for (let c = 0; c < colCount - 1; c++) {
        const cell: [Point, Point, Point, Point] = [
          nodes[r][c],
          nodes[r][c + 1],
          nodes[r + 1][c + 1],
          nodes[r + 1][c],
        ];
        const center: Point = [
          (cell[0][0] + cell[2][0]) / 2,
          (cell[0][1] + cell[2][1]) / 2,
        ];
        if (isWaterPoint(center)) continue;
        if (style === "crossroads") {
          const dist = Math.hypot((center[0] - W / 2) / 370, (center[1] - H / 2) / 245);
          if (dist > 0.78 && rand() < (dist - 0.78) * 2.4) continue;
        }
        const isMajorAdj = c === majorCol || c + 1 === majorCol || r === majorRow || r + 1 === majorRow;
        const block = insetQuad(cell, isMajorAdj ? 8.5 : 6.2);
        if (!block) continue;
        drawArchitecturalBlock(ctx, block, rand, preview, rand() < 0.13, c === majorCol && r === majorRow);
      }
    }

    const drawRoad = (pts: Point[], width: number, isMajor: boolean) => {
      path(ctx, pts);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      ctx.strokeStyle = color([24, 20, 17], 0.9);
      ctx.lineWidth = width + 2.4;
      ctx.stroke();
      ctx.strokeStyle = color(isMajor ? [124, 110, 94] : [86, 76, 66], isMajor ? 0.72 : 0.48);
      ctx.lineWidth = width;
      ctx.stroke();
    };
    for (let c = 0; c < colCount; c++) {
      drawRoad(nodes.map((row) => row[c]), c === majorCol ? 5.2 : 2.5, c === majorCol);
    }
    for (let r = 0; r < rowCount; r++) {
      drawRoad(nodes[r], r === majorRow ? 5.2 : 2.5, r === majorRow);
    }
  });

  if (style !== "crossroads") {
    const dockRand = random(`${seed}:piers2`);
    layer(scene, "water", () => {
      const topBank: Point[] = [];
      const botBank: Point[] = [];
      for (let lx = -180; lx <= W + 180; lx += 16) {
        const ry = riverY(lx);
        topBank.push(rot(lx, style === "coastal_bay" ? ry : ry - riverWidth / 2));
        botBank.push(rot(lx, style === "coastal_bay" ? H + 260 : ry + riverWidth / 2));
      }
      path(ctx, [...topBank, ...botBank.reverse()], true);
      ctx.fillStyle = color([48, 78, 94]);
      ctx.fill();

      // Subtle water current highlight along river center
      if (style === "river_port") {
        const mid: Point[] = [];
        for (let lx = -180; lx <= W + 180; lx += 20) mid.push(rot(lx, riverY(lx)));
        path(ctx, mid);
        ctx.strokeStyle = color([82, 122, 138], 0.35);
        ctx.lineWidth = 10;
        ctx.stroke();
      }

      // Stone quay embankments
      path(ctx, topBank);
      ctx.strokeStyle = color([24, 20, 17], 0.88);
      ctx.lineWidth = 5;
      ctx.stroke();
      ctx.strokeStyle = color([144, 132, 118], 0.78);
      ctx.lineWidth = 2;
      ctx.stroke();

      if (style === "river_port") {
        const lowerBank: Point[] = [];
        for (let lx = -180; lx <= W + 180; lx += 16) {
          lowerBank.push(rot(lx, riverY(lx) + riverWidth / 2));
        }
        path(ctx, lowerBank);
        ctx.strokeStyle = color([24, 20, 17], 0.88);
        ctx.lineWidth = 5;
        ctx.stroke();
        ctx.strokeStyle = color([144, 132, 118], 0.78);
        ctx.lineWidth = 2;
        ctx.stroke();

        // Arched stone bridges
        for (const bx of [210, 480, 750]) {
          const ry = riverY(bx);
          const pA = rot(bx, ry - riverWidth / 2 - 5);
          const pB = rot(bx, ry + riverWidth / 2 + 5);
          path(ctx, [pA, pB]);
          ctx.strokeStyle = color([24, 20, 17], 0.92);
          ctx.lineWidth = 11;
          ctx.stroke();
          ctx.strokeStyle = color([154, 140, 124], 0.94);
          ctx.lineWidth = 6;
          ctx.stroke();
        }
      } else if (features.piers) {
        for (let lx = 80; lx < W - 80; lx += 105) {
          const ry = riverY(lx);
          const len = 26 + dockRand() * 32;
          const pier: Point[] = [
            rot(lx - 5, ry - 2),
            rot(lx - 5, ry + len),
            rot(lx + 5, ry + len),
            rot(lx + 5, ry - 2),
          ];
          path(ctx, pier, true);
          ctx.fillStyle = color([136, 122, 106]);
          ctx.fill();
          ctx.strokeStyle = color([24, 20, 17], 0.6);
          ctx.lineWidth = 0.9;
          ctx.stroke();
        }
      }
    });
  }

  if (features.districts) {
    layer(scene, "realms", () => {
      const districts: Point[][] = [
        [nodes[2][2], nodes[2][5], nodes[5][5], nodes[5][2]],
        [nodes[2][6], nodes[2][10], nodes[5][10], nodes[5][6]],
      ];
      districts.forEach((points, i) => {
        const tint = [p.green, p.ember][i];
        path(ctx, points, true);
        ctx.fillStyle = color(tint, 0.13);
        ctx.fill();
        ctx.setLineDash([6, 4]);
        ctx.strokeStyle = color(tint, 0.78);
        ctx.lineWidth = 1.8;
        ctx.stroke();
      });
      ctx.setLineDash([]);
    });
  }

  if (features.transit) {
    layer(scene, "routes", () => {
      const lines: Point[][] = [nodes[majorRow], nodes.map((row) => row[majorCol])];
      lines.forEach((points, i) => {
        const ink = [p.ember, p.water][i];
        path(ctx, points);
        ctx.lineJoin = "round";
        ctx.strokeStyle = color(p.ground, 0.85);
        ctx.lineWidth = 5;
        ctx.stroke();
        ctx.strokeStyle = color(ink, 0.9);
        ctx.lineWidth = 2.2;
        ctx.stroke();
        points.slice(1, -1).forEach(([x, y]) => {
          ctx.fillStyle = color(ink);
          dot(ctx, x, y, 4);
          ctx.fillStyle = color(p.ground);
          dot(ctx, x, y, 2);
        });
      });
    });
  }
}

export function renderCity(scene: Scene) {
  const { ctx, palette: p, features, seed, style } = scene;
  const cityStyle = (style || "river_port") as CityStyle;
  const rand = random(`${seed}:${cityStyle}:v2`);

  if (cityStyle === "walled_radial") {
    renderWalledRadial(scene, rand);
  } else {
    renderOrganicCity(scene, cityStyle, rand);
  }

  if (features.grid) {
    ctx.save();
    ctx.globalAlpha *= scene.layers.grid.visible ? scene.layers.grid.opacity : 1;
    grid(ctx, p.ink, 24);
    ctx.restore();
  }
}
