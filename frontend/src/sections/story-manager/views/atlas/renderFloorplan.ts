import { color, grid, layer, mix, path, random, type Scene } from "./engine";

export function renderFloorplan(scene: Scene) {
  const { ctx, palette: p, seed, floor, preview } = scene;
  const rand = random(`${seed}:${floor}`);
  const columns = [135, 335 + Math.round(rand() * 4) * 20, 620 + Math.round(rand() * 4) * 20, 825];
  const rows = [105, 239 + Math.round(rand() * 3) * 16, 357, 495];
  const [left, , , right] = columns;
  const [top, , , bottom] = rows;
  layer(scene, "terrain", () => {
    ctx.fillStyle = color(mix(p.ground, p.paper, .78));
    ctx.fillRect(left, top, right - left, bottom - top);
    for (let col = 0; col < 3; col++) for (const row of [0, 2]) {
      const x = columns[col], y = rows[row], w = columns[col + 1] - x, h = rows[row + 1] - y;
      ctx.fillStyle = color([p.gold, p.water, p.green][(col + row) % 3], .13);
      ctx.fillRect(x, y, w, h);
      ctx.strokeStyle = color(p.muted, .5); ctx.lineWidth = 1.5;
      for (let n = 0; n < 3; n++) ctx.strokeRect(x + 21 + n * 28, y + 18, 21, 36);
      ctx.strokeRect(x + w - 58, y + h - 45, 38, 25);
    }
    ctx.strokeStyle = color(p.ink, .78); ctx.lineWidth = 5;
    ctx.strokeRect(left, top, right - left, bottom - top);
    for (const x of columns.slice(1, -1)) {
      path(ctx, [[x,top], [x,rows[1]]]); ctx.stroke();
      path(ctx, [[x,rows[2]], [x,bottom]]); ctx.stroke();
    }
    for (const row of [1, 2]) for (let col = 0; col < 3; col++) {
      const x = columns[col], y = rows[row], end = columns[col + 1];
      const door = x + (end - x) * .61, size = 30, dir = row === 1 ? -1 : 1;
      path(ctx, [[x,y], [door,y]]); ctx.stroke();
      path(ctx, [[door + size,y], [end,y]]); ctx.stroke();
      ctx.save();
      ctx.lineWidth = 1.5;
      ctx.strokeStyle = color(p.gold);
      path(ctx, [[door,y], [door,y + size * dir]]); ctx.stroke();
      ctx.beginPath(); ctx.arc(door, y, size, 0, dir * Math.PI / 2, dir < 0); ctx.stroke();
      ctx.restore();
    }
  });
  if (preview) layer(scene, "grid", () => grid(ctx, p.ink, 20));
}
