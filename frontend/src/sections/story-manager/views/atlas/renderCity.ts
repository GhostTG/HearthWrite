import { color, dot, grid, H, layer, mix, path, random, W, type Point, type Scene } from "./engine";

export function renderCity(scene: Scene) {
  const { ctx, palette: p, features, seed, preview } = scene;
  const rand = random(seed);
  const phase = rand() * 2;
  const shore = (x: number) => 435 + Math.sin(x / 134 + phase) * 31 - Math.max(0, x - 690) * .27;
  const bank: Point[] = Array.from({ length: 101 }, (_, i) => [i * 10 - 20, shore(i * 10 - 20)]);
  const land: Point[] = [...bank, [W + 20, -20], [-20, -20]];
  const roadX = [16, 66, 117, 169, 235, 296, 358, 409, 475, 532, 585, 640, 701, 764, 816, 866, 928, 980];
  const roadY = [0, 44, 94, 142, 196, 249, 294, 348, 402, 464, 520];
  const skew = (x: number) => Math.max(0, x - 415) * .15;

  function inland(draw: () => void) {
    ctx.save();
    path(ctx, land, true); ctx.clip();
    draw();
    ctx.restore();
  }

  layer(scene, "terrain", () => inland(() => {
    ctx.fillStyle = color(mix(p.paper, p.gold, .13)); ctx.fillRect(0, 0, W, H);
    roadX.slice(0, -1).forEach((x, col) => roadY.slice(0, -1).forEach((y, row) => {
      const w = roadX[col + 1] - x, h = roadY[row + 1] - y;
      const park = rand() < .15;
      ctx.save();
      ctx.translate(x + 6, y - skew(x) + 6);
      ctx.rotate((col > 7 ? -.15 : 0) + (rand() - .5) * .08);
      ctx.fillStyle = color(park ? mix(p.ground, p.green, .46) : mix(p.ground, p.gold, .17));
      ctx.fillRect(0, 0, w - 12, h - 12);
      if (park) {
        ctx.strokeStyle = color(p.gold, .42); ctx.lineWidth = 1;
        path(ctx, [[2,4], [w * .54,h * .48], [w - 14,h - 16]]); ctx.stroke();
        ctx.fillStyle = color(mix(p.ground, p.green, .7));
        for (let n = 0; n < 13; n++) dot(ctx, rand() * (w - 15), rand() * (h - 15), 1 + rand() * 2.4);
      } else {
        const step = preview ? 11 : 8;
        for (let j = 3; j < h - 16; j += step) for (let i = 3; i < w - 17; i += step) {
          if (rand() < .17) continue;
          const bw = 3 + rand() * (step - 3), bh = 3 + rand() * (step - 3);
          ctx.fillStyle = color(mix(p.ground, p.ink, .20 + rand() * .38));
          ctx.fillRect(i, j, bw, bh);
          ctx.strokeStyle = color(p.gold, .21); ctx.lineWidth = .65; ctx.strokeRect(i, j, bw, bh);
        }
      }
      if (col % 5 === 0 && row % 3 === 0) {
        ctx.fillStyle = color(p.ember, .62); ctx.fillRect(w * .3, 2, w * .48, h * .33);
      }
      ctx.restore();
    }));
  }));
  if (features.grid) {
    ctx.save();
    ctx.globalAlpha *= scene.layers.grid.visible ? scene.layers.grid.opacity : 1;
    grid(ctx, p.ink, 24);
    ctx.restore();
  }
  const dockRand = random(`${seed}:piers`);
  layer(scene, "water", () => {
    path(ctx, [...bank, [W + 20, H], [-20, H]], true);
    ctx.fillStyle = color(mix(p.ground, p.water, .32)); ctx.fill();
    if (features.piers) {
      for (let offset = 12; offset < 150; offset += 17) {
        path(ctx, bank.map(([x, y]) => [x, y + offset]));
        ctx.strokeStyle = color(p.water, .24); ctx.lineWidth = 1; ctx.stroke();
      }
    }
    path(ctx, bank); ctx.strokeStyle = color(p.gold, .7); ctx.lineWidth = 3; ctx.stroke();
    if (features.piers) {
      for (let x = 110; x < 920; x += 99) {
        const y = shore(x) - 4, length = 20 + dockRand() * 42;
        path(ctx, [[x,y], [x - 17,y + length], [x - 7,y + length + 4], [x + 11,y + 1]], true);
        ctx.fillStyle = color(mix(p.ground, p.gold, .57)); ctx.fill();
        ctx.strokeStyle = color(p.ink, .45); ctx.lineWidth = 1; ctx.stroke();
      }
    }
    inland(() => {
      const street = (points: Point[], tier: number) => {
        path(ctx, points);
        ctx.strokeStyle = color(p.ground, .65); ctx.lineWidth = 2 + tier * 3; ctx.stroke();
        ctx.strokeStyle = color(tier === 2 ? p.gold : p.muted, .34 + tier * .12);
        ctx.lineWidth = 1 + tier * 1.65; ctx.stroke();
      };
      roadX.forEach((x, i) => street([[x,-60], [x + (i > 8 ? 25 : 0),540]], i % 5 === 2 ? 2 : i % 3 === 0 ? 1 : 0));
      roadY.forEach((y, i) => street([[-20,y], [415,y], [980,y - skew(980)]], i % 4 === 2 ? 2 : i % 2));
      street([[-15,386], [208,298], [388,231], [640,208], [970,77]], 2);
    });
  });
  if (features.districts) {
    layer(scene, "realms", () => {
      const districts: Point[][] = [
        [[61,75], [260,75], [310,169], [260,250], [62,250]],
        [[345,111], [606,89], [673,222], [574,291], [387,273]],
        [[657,221], [831,183], [914,242], [908,328], [760,370], [654,331]],
      ];
      districts.forEach((points, i) => {
        const tint = [p.green, p.gold, p.rose][i];
        path(ctx, points, true);
        ctx.fillStyle = color(tint, .10); ctx.fill();
        ctx.setLineDash([7,5]); ctx.strokeStyle = color(tint, .82); ctx.lineWidth = 2; ctx.stroke();
      });
      ctx.setLineDash([]);
    });
  }
  if (features.transit) {
    layer(scene, "routes", () => {
      const lines: Point[][] = [
        [[5,195], [123,195], [235,195], [359,195], [474,183], [585,164], [700,151], [818,133], [955,106]],
        [[235,0], [235,92], [235,195], [235,295], [294,351], [409,351], [530,327], [641,309], [751,290]],
        [[8,352], [121,352], [235,295], [359,246], [474,243], [585,221], [701,216], [820,188], [972,165]],
      ];
      lines.forEach((points, i) => {
        const ink = [p.gold, p.water, p.rose][i];
        path(ctx, points); ctx.lineJoin = "round";
        ctx.strokeStyle = color(p.ground); ctx.lineWidth = 6; ctx.stroke();
        if (i === 2) ctx.setLineDash([6,4]);
        ctx.strokeStyle = color(ink); ctx.lineWidth = 2.5; ctx.stroke(); ctx.setLineDash([]);
        points.slice(1, -1).forEach(([x,y]) => {
          ctx.fillStyle = color(ink); dot(ctx, x, y, 4.5);
          ctx.fillStyle = color(p.ground); dot(ctx, x, y, 2.4);
        });
      });
    });
  }
}
