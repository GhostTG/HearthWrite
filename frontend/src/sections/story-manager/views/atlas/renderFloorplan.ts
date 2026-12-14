import { color, grid, layer, mix, path, random, type Scene } from "./engine";

export function renderFloorplan(scene: Scene) {
  const { ctx, palette: p, seed, floor, preview } = scene;
  const rand = random(`${seed}:${floor}`);

  const left = 130;
  const right = 830;
  const top = 95;
  const bottom = 505;
  const col1 = 330 + Math.round(rand() * 4) * 18;
  const col2 = 590 + Math.round(rand() * 4) * 18;
  const hallTop = 248 + Math.round(rand() * 2) * 12;
  const hallBot = hallTop + 92;

  const columns = [left, col1, col2, right];
  const rows = [top, hallTop, hallBot, bottom];

  layer(scene, "terrain", () => {
    // Structural floor slab
    ctx.fillStyle = color(mix(p.ground, p.paper, 0.72));
    ctx.fillRect(left, top, right - left, bottom - top);

    // Subtle stone floor grid inside the building footprint
    ctx.save();
    ctx.beginPath();
    ctx.rect(left, top, right - left, bottom - top);
    ctx.clip();
    ctx.strokeStyle = color(p.muted, 0.14);
    ctx.lineWidth = 0.8;
    for (let x = left + 24; x < right; x += 24) {
      path(ctx, [[x, top], [x, bottom]]);
      ctx.stroke();
    }
    for (let y = top + 24; y < bottom; y += 24) {
      path(ctx, [[left, y], [right, y]]);
      ctx.stroke();
    }
    ctx.restore();

    // Subtle room tinting (north & south wings)
    for (let col = 0; col < 3; col++) {
      for (const row of [0, 2]) {
        const x = columns[col];
        const y = rows[row];
        const w = columns[col + 1] - x;
        const h = rows[row + 1] - y;
        ctx.fillStyle = color([p.ember, p.water, p.green][(col + row) % 3], 0.08);
        ctx.fillRect(x + 3, y + 3, w - 6, h - 6);
      }
    }

    // Central corridor tint
    ctx.fillStyle = color(p.ground, 0.14);
    ctx.fillRect(left + 3, hallTop, right - left - 6, hallBot - hallTop);

    // Thick architectural masonry outer & interior walls
    ctx.strokeStyle = color(p.ink, 0.82);
    ctx.lineWidth = 5;
    ctx.lineJoin = "miter";
    ctx.strokeRect(left, top, right - left, bottom - top);

    for (const x of columns.slice(1, -1)) {
      path(ctx, [[x, top], [x, hallTop]]);
      ctx.stroke();
      path(ctx, [[x, hallBot], [x, bottom]]);
      ctx.stroke();
    }

    // Corridor partition walls with clean door openings & swing arcs
    for (const row of [1, 2]) {
      for (let col = 0; col < 3; col++) {
        const x = columns[col];
        const y = rows[row];
        const end = columns[col + 1];
        const size = 28;
        const door = x + Math.max(24, (end - x - size) * 0.56);
        const dir = row === 1 ? -1 : 1;

        ctx.strokeStyle = color(p.ink, 0.82);
        ctx.lineWidth = 4;
        path(ctx, [[x, y], [door, y]]);
        ctx.stroke();
        path(ctx, [[door + size, y], [end, y]]);
        ctx.stroke();

        ctx.save();
        ctx.lineWidth = 1.4;
        ctx.strokeStyle = color(p.ember, 0.78);
        path(ctx, [[door, y], [door, y + size * dir]]);
        ctx.stroke();
        ctx.beginPath();
        ctx.arc(door, y, size, 0, dir * (Math.PI / 2), dir < 0);
        ctx.stroke();
        ctx.restore();
      }
    }
  });

  if (preview) layer(scene, "grid", () => grid(ctx, p.ink, 20));
}
