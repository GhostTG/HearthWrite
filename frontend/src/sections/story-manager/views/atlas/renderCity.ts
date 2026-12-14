import { color, dot, grid, H, layer, mix, path, random, W, type Point, type Scene } from "./engine";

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

export function renderCity(scene: Scene) {
  const { ctx, palette: p, features, seed, preview } = scene;
  const rand = random(seed);
  const phase = rand() * Math.PI * 2;
  const riverAmp = 22 + rand() * 14;
  const riverBase = 448 + (rand() - 0.5) * 24;

  // Smooth waterfront embankment curve
  const shore = (x: number) =>
    riverBase + Math.sin(x / 155 + phase) * riverAmp - Math.max(0, x - 640) * 0.22;
  const bank: Point[] = Array.from({ length: 105 }, (_, i) => {
    const x = i * 10 - 20;
    return [x, shore(x)];
  });
  const land: Point[] = [...bank, [W + 20, -20], [-20, -20]];

  // Coherent, non-overlapping street intersection mesh (rows × cols)
  const colCount = 13;
  const rowCount = 9;
  const baseColX: number[] = [];
  let cursorX = -16;
  for (let c = 0; c < colCount; c++) {
    baseColX.push(cursorX);
    cursorX += 68 + Math.round(rand() * 26);
  }
  const baseRowY: number[] = [];
  let cursorY = -12;
  for (let r = 0; r < rowCount; r++) {
    baseRowY.push(cursorY);
    cursorY += 56 + Math.round(rand() * 20);
  }

  // Gentle organic district warp applied uniformly to intersections so streets & blocks align 1:1
  const warpX = (x: number, y: number) => x + Math.sin(y / 145 + phase) * 14;
  const warpY = (x: number, y: number) => y + Math.cos(x / 210 + phase * 0.7) * 12 - Math.max(0, x - 480) * 0.08;

  const nodes: Point[][] = baseRowY.map((y) =>
    baseColX.map((x) => [warpX(x, y), warpY(x, y)] as Point),
  );

  // Pick one major avenue col and one major avenue row
  const majorCol = 4 + Math.floor(rand() * 4);
  const majorRow = 3 + Math.floor(rand() * 2);

  function inland(draw: () => void) {
    ctx.save();
    path(ctx, land, true);
    ctx.clip();
    draw();
    ctx.restore();
  }

  // 1. Land base + strictly non-overlapping city blocks derived from the exact street cells
  layer(scene, "terrain", () =>
    inland(() => {
      ctx.fillStyle = color(mix(p.ground, p.paper, 0.62));
      ctx.fillRect(0, 0, W, H);

      for (let r = 0; r < rowCount - 1; r++) {
        for (let c = 0; c < colCount - 1; c++) {
          const cell: [Point, Point, Point, Point] = [
            nodes[r][c],
            nodes[r][c + 1],
            nodes[r + 1][c + 1],
            nodes[r + 1][c],
          ];
          const isMajorAdj =
            c === majorCol || c + 1 === majorCol || r === majorRow || r + 1 === majorRow;
          const block = insetQuad(cell, isMajorAdj ? 8.5 : 6.2);
          if (!block) continue;

          // Skip blocks completely submerged below the shore
          const centerY = (block[0][1] + block[2][1]) / 2;
          const centerX = (block[0][0] + block[2][0]) / 2;
          if (centerY > shore(centerX) - 10) continue;

          const isPark = rand() < 0.14;
          const isCivic = !isPark && c === majorCol && r === majorRow;

          // Sidewalk / parcel slab
          path(ctx, block, true);
          ctx.fillStyle = color(
            isPark
              ? mix(p.ground, p.green, 0.34)
              : isCivic
                ? mix(p.paper, p.ember, 0.18)
                : mix(p.ground, p.paper, 0.36),
          );
          ctx.fill();
          ctx.strokeStyle = color(p.muted, 0.22);
          ctx.lineWidth = 0.8;
          ctx.stroke();

          if (isPark) {
            // Landscaped park paths + tree canopies strictly inside the block
            const p0 = bilerp(block, 0.12, 0.15);
            const p1 = bilerp(block, 0.5, 0.5);
            const p2 = bilerp(block, 0.88, 0.85);
            path(ctx, [p0, p1, p2]);
            ctx.strokeStyle = color(p.paper, 0.45);
            ctx.lineWidth = 1.2;
            ctx.stroke();
            ctx.fillStyle = color(mix(p.ground, p.green, 0.62), 0.78);
            const trees = preview ? 5 : 9;
            for (let t = 0; t < trees; t++) {
              const [tx, ty] = bilerp(block, 0.18 + rand() * 0.64, 0.18 + rand() * 0.64);
              dot(ctx, tx, ty, 1.8 + rand() * 2.1);
            }
          } else {
            // Subdivide block into clean non-overlapping perimeter lots around an inner courtyard
            const lotCols = preview ? 2 : 3;
            const lotRows = preview ? 2 : 2;
            const pad = 0.08;
            const gap = 0.05;
            const stepU = (1 - pad * 2 - gap * (lotCols - 1)) / lotCols;
            const stepV = (1 - pad * 2 - gap * (lotRows - 1)) / lotRows;

            for (let lr = 0; lr < lotRows; lr++) {
              for (let lc = 0; lc < lotCols; lc++) {
                if (rand() < 0.12) continue;
                const u0 = pad + lc * (stepU + gap);
                const v0 = pad + lr * (stepV + gap);
                const u1 = u0 + stepU;
                const v1 = v0 + stepV;
                const bldg: Point[] = [
                  bilerp(block, u0, v0),
                  bilerp(block, u1, v0),
                  bilerp(block, u1, v1),
                  bilerp(block, u0, v1),
                ];
                path(ctx, bldg, true);
                ctx.fillStyle = color(
                  isCivic
                    ? mix(p.paper, p.ember, 0.46)
                    : mix(p.ground, p.ink, 0.16 + rand() * 0.18),
                );
                ctx.fill();
                ctx.strokeStyle = color(p.ground, 0.5);
                ctx.lineWidth = 0.7;
                ctx.stroke();
              }
            }
          }
        }
      }
    }),
  );

  // 2. Crisp street network drawn on the exact mesh edges (zero overlap with inset blocks)
  layer(scene, "terrain", () =>
    inland(() => {
      const drawRoad = (pts: Point[], width: number, isMajor: boolean) => {
        path(ctx, pts);
        ctx.lineCap = "round";
        ctx.lineJoin = "round";
        ctx.strokeStyle = color(p.ground, 0.9);
        ctx.lineWidth = width + 2.4;
        ctx.stroke();
        ctx.strokeStyle = color(isMajor ? mix(p.paper, p.muted, 0.45) : p.muted, isMajor ? 0.55 : 0.28);
        ctx.lineWidth = width;
        ctx.stroke();
      };

      for (let c = 0; c < colCount; c++) {
        const pts = nodes.map((row) => row[c]);
        const isMajor = c === majorCol;
        drawRoad(pts, isMajor ? 5.2 : 2.6, isMajor);
      }
      for (let r = 0; r < rowCount; r++) {
        const pts = nodes[r];
        const isMajor = r === majorRow;
        drawRoad(pts, isMajor ? 5.2 : 2.6, isMajor);
      }
    }),
  );

  if (features.grid) {
    ctx.save();
    ctx.globalAlpha *= scene.layers.grid.visible ? scene.layers.grid.opacity : 1;
    grid(ctx, p.ink, 24);
    ctx.restore();
  }

  // 3. Harbor / riverfront water & stone quay wall
  const dockRand = random(`${seed}:piers`);
  layer(scene, "water", () => {
    path(ctx, [...bank, [W + 20, H], [-20, H]], true);
    ctx.fillStyle = color(mix(p.ground, p.water, 0.34));
    ctx.fill();

    // Subtle quay embankment shadow + crisp seawall line
    path(ctx, bank);
    ctx.strokeStyle = color(p.ground, 0.85);
    ctx.lineWidth = 5;
    ctx.stroke();
    path(ctx, bank);
    ctx.strokeStyle = color(mix(p.paper, p.muted, 0.5), 0.72);
    ctx.lineWidth = 2;
    ctx.stroke();

    if (features.piers) {
      for (let offset = 14; offset < 120; offset += 22) {
        path(ctx, bank.map(([x, y]) => [x, y + offset]));
        ctx.strokeStyle = color(p.water, 0.16);
        ctx.lineWidth = 1;
        ctx.stroke();
      }
      for (let x = 110; x < 880; x += 112) {
        const y = shore(x) - 2;
        const length = 22 + dockRand() * 34;
        path(ctx, [
          [x - 4, y],
          [x - 8, y + length],
          [x + 4, y + length + 2],
          [x + 7, y],
        ], true);
        ctx.fillStyle = color(mix(p.ground, p.paper, 0.55));
        ctx.fill();
        ctx.strokeStyle = color(p.ink, 0.35);
        ctx.lineWidth = 0.9;
        ctx.stroke();
      }
    }
  });

  if (features.districts) {
    layer(scene, "realms", () => {
      const districts: Point[][] = [
        [nodes[1][1], nodes[1][4], nodes[4][4], nodes[4][1]],
        [nodes[1][5], nodes[1][9], nodes[4][9], nodes[4][5]],
        [nodes[4][6], nodes[4][11], nodes[6][11], nodes[6][6]],
      ];
      districts.forEach((points, i) => {
        const tint = [p.green, p.ember, p.water][i];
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
      const lines: Point[][] = [
        nodes[majorRow].slice(0, colCount),
        nodes.slice(0, 7).map((row) => row[majorCol]),
      ];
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
