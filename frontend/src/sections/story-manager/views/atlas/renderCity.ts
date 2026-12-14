import { color, dot, grid, H, layer, mix, path, random, W, type Point, type Scene } from "./engine";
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

function drawParcelBlock(
  ctx: CanvasRenderingContext2D,
  block: [Point, Point, Point, Point],
  p: Scene["palette"],
  rand: () => number,
  preview: boolean,
  isPark: boolean,
  isCivic: boolean,
) {
  path(ctx, block, true);
  ctx.fillStyle = color(
    isPark
      ? mix(p.ground, p.green, 0.34)
      : isCivic
        ? mix(p.paper, p.ember, 0.2)
        : mix(p.ground, p.paper, 0.36),
  );
  ctx.fill();
  ctx.strokeStyle = color(p.muted, 0.24);
  ctx.lineWidth = 0.8;
  ctx.stroke();

  if (isPark) {
    const p0 = bilerp(block, 0.14, 0.16);
    const p1 = bilerp(block, 0.5, 0.5);
    const p2 = bilerp(block, 0.86, 0.84);
    path(ctx, [p0, p1, p2]);
    ctx.strokeStyle = color(p.paper, 0.42);
    ctx.lineWidth = 1.1;
    ctx.stroke();
    ctx.fillStyle = color(mix(p.ground, p.green, 0.6), 0.78);
    const trees = preview ? 4 : 8;
    for (let t = 0; t < trees; t++) {
      const [tx, ty] = bilerp(block, 0.18 + rand() * 0.64, 0.18 + rand() * 0.64);
      dot(ctx, tx, ty, 1.8 + rand() * 2);
    }
    return;
  }

  const lotCols = preview ? 2 : 3;
  const lotRows = 2;
  const pad = 0.08;
  const gap = 0.055;
  const stepU = (1 - pad * 2 - gap * (lotCols - 1)) / lotCols;
  const stepV = (1 - pad * 2 - gap * (lotRows - 1)) / lotRows;

  for (let lr = 0; lr < lotRows; lr++) {
    for (let lc = 0; lc < lotCols; lc++) {
      if (rand() < 0.14) continue;
      const u0 = pad + lc * (stepU + gap);
      const v0 = pad + lr * (stepV + gap);
      const bldg: Point[] = [
        bilerp(block, u0, v0),
        bilerp(block, u0 + stepU, v0),
        bilerp(block, u0 + stepU, v0 + stepV),
        bilerp(block, u0, v0 + stepV),
      ];
      path(ctx, bldg, true);
      ctx.fillStyle = color(
        isCivic
          ? mix(p.paper, p.ember, 0.48)
          : mix(p.ground, p.ink, 0.18 + rand() * 0.18),
      );
      ctx.fill();
      ctx.strokeStyle = color(p.ground, 0.52);
      ctx.lineWidth = 0.7;
      ctx.stroke();
    }
  }
}

function renderWalledRadial(scene: Scene, rand: () => number) {
  const { ctx, palette: p, features, preview } = scene;
  const cx = W * (0.46 + (rand() - 0.5) * 0.12);
  const cy = H * (0.5 + (rand() - 0.5) * 0.1);
  const spokes = 7 + Math.floor(rand() * 3); // 7-9 radial avenues
  const rings = [52, 114, 182, 246];
  const baseRot = rand() * Math.PI * 2;
  const angles = Array.from({ length: spokes }, (_, i) =>
    baseRot + (i / spokes) * Math.PI * 2 + (rand() - 0.5) * 0.14,
  ).sort((a, b) => a - b);

  const ringPt = (rIdx: number, aIdx: number): Point => {
    const r = rings[rIdx] * (0.94 + Math.sin(angles[aIdx] * 2 + baseRot) * 0.08);
    return [cx + Math.cos(angles[aIdx]) * r, cy + Math.sin(angles[aIdx]) * r];
  };

  layer(scene, "terrain", () => {
    // Countryside ground + subtle field parcels outside the city walls
    ctx.fillStyle = color(mix(p.ground, p.paper, 0.44));
    ctx.fillRect(0, 0, W, H);

    // Outer city ground fill
    const wallPts = angles.map((_, i) => ringPt(rings.length - 1, i));
    path(ctx, wallPts, true);
    ctx.fillStyle = color(mix(p.ground, p.paper, 0.62));
    ctx.fill();

    // Radial wedge blocks strictly inset between rings and spokes
    for (let r = 0; r < rings.length - 1; r++) {
      for (let i = 0; i < spokes; i++) {
        const next = (i + 1) % spokes;
        const cell: [Point, Point, Point, Point] = [
          ringPt(r, i),
          ringPt(r, next),
          ringPt(r + 1, next),
          ringPt(r + 1, i),
        ];
        const block = insetQuad(cell, r === 0 ? 7 : 6.2);
        if (!block) continue;
        drawParcelBlock(ctx, block, p, rand, preview, rand() < 0.14, r === 0 && i === 0);
      }
    }

    // Concentric ring streets
    for (let r = 0; r < rings.length; r++) {
      const pts = angles.map((_, i) => ringPt(r, i));
      path(ctx, pts, true);
      ctx.strokeStyle = color(p.ground, 0.88);
      ctx.lineWidth = r === 0 ? 6 : 4.5;
      ctx.stroke();
      ctx.strokeStyle = color(mix(p.paper, p.muted, 0.4), 0.48);
      ctx.lineWidth = r === 0 ? 3.2 : 2.2;
      ctx.stroke();
    }

    // Radial spoke avenues extending out past the gates as trade roads
    for (let i = 0; i < spokes; i++) {
      const inner = ringPt(0, i);
      const outer = ringPt(rings.length - 1, i);
      const far: Point = [cx + Math.cos(angles[i]) * 520, cy + Math.sin(angles[i]) * 520];
      path(ctx, [inner, outer, far]);
      ctx.strokeStyle = color(p.ground, 0.86);
      ctx.lineWidth = i % 2 === 0 ? 6.5 : 4.2;
      ctx.stroke();
      ctx.strokeStyle = color(mix(p.paper, p.muted, 0.48), i % 2 === 0 ? 0.56 : 0.34);
      ctx.lineWidth = i % 2 === 0 ? 3.4 : 2;
      ctx.stroke();
    }

    // Central Citadel / Market Plaza
    const plaza = angles.map((_, i) => ringPt(0, i));
    path(ctx, plaza, true);
    ctx.fillStyle = color(mix(p.paper, p.muted, 0.25));
    ctx.fill();
    ctx.strokeStyle = color(p.ink, 0.4);
    ctx.lineWidth = 1.4;
    ctx.stroke();
    // Central keep footprint
    ctx.fillStyle = color(mix(p.paper, p.ember, 0.5));
    ctx.fillRect(cx - 14, cy - 11, 28, 22);
    ctx.strokeStyle = color(p.ink, 0.55);
    ctx.lineWidth = 1;
    ctx.strokeRect(cx - 14, cy - 11, 28, 22);

    // Fortified stone city wall + watchtowers at vertices
    path(ctx, wallPts, true);
    ctx.strokeStyle = color(p.ink, 0.72);
    ctx.lineWidth = 4.2;
    ctx.stroke();
    for (const [wx, wy] of wallPts) {
      ctx.fillStyle = color(mix(p.paper, p.ink, 0.42));
      dot(ctx, wx, wy, 5.2);
      ctx.strokeStyle = color(p.ground, 0.8);
      ctx.lineWidth = 1.2;
      ctx.stroke();
    }
  });

  if (features.districts) {
    layer(scene, "realms", () => {
      for (let i = 0; i < 3; i++) {
        const a0 = i * 2;
        const a1 = (a0 + 2) % spokes;
        const poly: Point[] = [ringPt(0, a0), ringPt(0, a1), ringPt(2, a1), ringPt(2, a0)];
        const tint = [p.green, p.ember, p.water][i];
        path(ctx, poly, true);
        ctx.fillStyle = color(tint, 0.12);
        ctx.fill();
        ctx.setLineDash([6, 4]);
        ctx.strokeStyle = color(tint, 0.72);
        ctx.lineWidth = 1.6;
        ctx.stroke();
      }
      ctx.setLineDash([]);
    });
  }

  if (features.transit) {
    layer(scene, "routes", () => {
      const ring = angles.map((_, i) => ringPt(1, i));
      path(ctx, ring, true);
      ctx.strokeStyle = color(p.ember, 0.85);
      ctx.lineWidth = 2.4;
      ctx.stroke();
      ring.forEach(([x, y]) => {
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
  const angle = (rand() - 0.5) * 0.65; // genuinely different orientation per seed!
  const phase = rand() * Math.PI * 2;
  const ca = Math.cos(angle);
  const sa = Math.sin(angle);
  const rot = (x: number, y: number): Point => [
    W / 2 + (x - W / 2) * ca - (y - H / 2) * sa,
    H / 2 + (x - W / 2) * sa + (y - H / 2) * ca,
  ];

  // Build street mesh in local city coordinates, then rotate cleanly so every seed has a distinct angle
  const colCount = 13;
  const rowCount = 9;
  const baseX: number[] = [];
  let cx = -110;
  for (let c = 0; c < colCount; c++) {
    baseX.push(cx);
    cx += 84 + Math.round(rand() * 22);
  }
  const baseY: number[] = [];
  let cy = -90;
  for (let r = 0; r < rowCount; r++) {
    baseY.push(cy);
    cy += 76 + Math.round(rand() * 18);
  }

  const warpX = (x: number, y: number) => x + Math.sin(y / 140 + phase) * 14;
  const warpY = (x: number, y: number) => y + Math.cos(x / 180 + phase * 0.8) * 12;
  const nodes: Point[][] = baseY.map((y) =>
    baseX.map((x) => rot(warpX(x, y), warpY(x, y))),
  );

  const majorCol = 4 + Math.floor(rand() * 4);
  const majorRow = 3 + Math.floor(rand() * 2);

  // River or coastal bay geometry
  const riverY = (x: number) =>
    (style === "coastal_bay" ? 410 : 300) + Math.sin(x / 145 + phase) * 34;
  const riverWidth = 52 + rand() * 22;

  const isWaterPoint = (pt: Point): boolean => {
    if (style === "crossroads") return false;
    // Transform back to local frame
    const dx = pt[0] - W / 2;
    const dy = pt[1] - H / 2;
    const lx = W / 2 + dx * ca + dy * sa;
    const ly = H / 2 - dx * sa + dy * ca;
    const ry = riverY(lx);
    if (style === "coastal_bay") return ly > ry;
    return Math.abs(ly - ry) < riverWidth * 0.62;
  };

  layer(scene, "terrain", () => {
    ctx.fillStyle = color(mix(p.ground, p.paper, 0.56));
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
        // Crossroads towns fade organically into countryside at the outer edges
        if (style === "crossroads") {
          const dist = Math.hypot((center[0] - W / 2) / 390, (center[1] - H / 2) / 260);
          if (dist > 0.85 && rand() < (dist - 0.85) * 2.2) continue;
        }
        const isMajorAdj = c === majorCol || c + 1 === majorCol || r === majorRow || r + 1 === majorRow;
        const block = insetQuad(cell, isMajorAdj ? 8.5 : 6.2);
        if (!block) continue;
        drawParcelBlock(ctx, block, p, rand, preview, rand() < 0.13, c === majorCol && r === majorRow);
      }
    }

    // Streets strictly along mesh edges
    const drawRoad = (pts: Point[], width: number, isMajor: boolean) => {
      path(ctx, pts);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      ctx.strokeStyle = color(p.ground, 0.88);
      ctx.lineWidth = width + 2.4;
      ctx.stroke();
      ctx.strokeStyle = color(isMajor ? mix(p.paper, p.muted, 0.48) : p.muted, isMajor ? 0.56 : 0.28);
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
    const dockRand = random(`${seed}:piers`);
    layer(scene, "water", () => {
      const topBank: Point[] = [];
      const botBank: Point[] = [];
      for (let lx = -160; lx <= W + 160; lx += 16) {
        const ry = riverY(lx);
        topBank.push(rot(lx, style === "coastal_bay" ? ry : ry - riverWidth / 2));
        botBank.push(rot(lx, style === "coastal_bay" ? H + 240 : ry + riverWidth / 2));
      }
      path(ctx, [...topBank, ...botBank.reverse()], true);
      ctx.fillStyle = color(mix(p.ground, p.water, 0.36));
      ctx.fill();

      // Stone quay walls
      path(ctx, topBank);
      ctx.strokeStyle = color(p.ground, 0.85);
      ctx.lineWidth = 4.5;
      ctx.stroke();
      ctx.strokeStyle = color(mix(p.paper, p.muted, 0.5), 0.72);
      ctx.lineWidth = 1.8;
      ctx.stroke();

      if (style === "river_port") {
        const lowerBank: Point[] = [];
        for (let lx = -160; lx <= W + 160; lx += 16) {
          lowerBank.push(rot(lx, riverY(lx) + riverWidth / 2));
        }
        path(ctx, lowerBank);
        ctx.strokeStyle = color(p.ground, 0.85);
        ctx.lineWidth = 4.5;
        ctx.stroke();
        ctx.strokeStyle = color(mix(p.paper, p.muted, 0.5), 0.72);
        ctx.lineWidth = 1.8;
        ctx.stroke();

        // Arched stone bridges spanning the river at 3 crossings
        for (const bx of [220, 480, 740]) {
          const ry = riverY(bx);
          const pA = rot(bx, ry - riverWidth / 2 - 4);
          const pB = rot(bx, ry + riverWidth / 2 + 4);
          path(ctx, [pA, pB]);
          ctx.strokeStyle = color(p.ground, 0.9);
          ctx.lineWidth = 9;
          ctx.stroke();
          ctx.strokeStyle = color(mix(p.paper, p.muted, 0.45), 0.88);
          ctx.lineWidth = 5;
          ctx.stroke();
        }
      } else if (features.piers) {
        for (let lx = 80; lx < W - 80; lx += 105) {
          const ry = riverY(lx);
          const len = 24 + dockRand() * 32;
          const pier: Point[] = [
            rot(lx - 5, ry - 2),
            rot(lx - 5, ry + len),
            rot(lx + 5, ry + len),
            rot(lx + 5, ry - 2),
          ];
          path(ctx, pier, true);
          ctx.fillStyle = color(mix(p.ground, p.paper, 0.55));
          ctx.fill();
          ctx.strokeStyle = color(p.ink, 0.35);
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
        ctx.fillStyle = color(tint, 0.11);
        ctx.fill();
        ctx.setLineDash([6, 4]);
        ctx.strokeStyle = color(tint, 0.72);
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
  const rand = random(`${seed}:${cityStyle}`);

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
