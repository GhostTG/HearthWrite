import { color, grid, layer, mix, path, random, type Scene } from "./engine";

type Room = { x: number; y: number; w: number; h: number; tint: number; open?: boolean };

export function renderFloorplan(scene: Scene) {
  const { ctx, palette: p, seed, floor, preview } = scene;
  const rand = random(`${seed}:${floor}`);
  const archetype = Math.floor(rand() * 3); // 0: Courtyard Keep, 1: L-Wing Manor, 2: Grand Hall

  const rooms: Room[] = [];
  if (archetype === 0) {
    // Courtyard Keep with open central cloister
    const lx = 150, rx = 810, ty = 86, by = 514;
    const wSide = 145 + Math.round(rand() * 3) * 14;
    const hSide = 112 + Math.round(rand() * 2) * 14;
    rooms.push(
      { x: lx, y: ty, w: wSide, h: hSide, tint: 0 },
      { x: lx + wSide, y: ty, w: rx - lx - wSide * 2, h: hSide, tint: 1 },
      { x: rx - wSide, y: ty, w: wSide, h: hSide, tint: 2 },
      { x: lx, y: ty + hSide, w: wSide, h: by - ty - hSide * 2, tint: 2 },
      { x: lx + wSide, y: ty + hSide, w: rx - lx - wSide * 2, h: by - ty - hSide * 2, tint: 0, open: true },
      { x: rx - wSide, y: ty + hSide, w: wSide, h: by - ty - hSide * 2, tint: 1 },
      { x: lx, y: by - hSide, w: wSide, h: hSide, tint: 1 },
      { x: lx + wSide, y: by - hSide, w: rx - lx - wSide * 2, h: hSide, tint: 0 },
      { x: rx - wSide, y: by - hSide, w: wSide, h: hSide, tint: 2 },
    );
  } else if (archetype === 1) {
    // L-Wing Manor
    const lx = 145, ty = 92;
    const splitX = 415 + Math.round(rand() * 3) * 16;
    const midY = 278 + Math.round(rand() * 2) * 14;
    rooms.push(
      { x: lx, y: ty, w: splitX - lx, h: midY - ty, tint: 0 },
      { x: splitX, y: ty, w: 815 - splitX, h: midY - ty, tint: 1 },
      { x: lx, y: midY, w: 260, h: 508 - midY, tint: 2 },
      { x: lx + 260, y: midY, w: splitX - lx - 260, h: 508 - midY, tint: 1 },
    );
  } else {
    // Great Hall with flanking wings
    const left = 135, right = 825, top = 95, bottom = 505;
    const col1 = 325 + Math.round(rand() * 4) * 16;
    const col2 = 595 + Math.round(rand() * 4) * 16;
    const hallTop = 248 + Math.round(rand() * 2) * 12;
    const hallBot = hallTop + 92;
    rooms.push(
      { x: left, y: top, w: col1 - left, h: hallTop - top, tint: 0 },
      { x: col1, y: top, w: col2 - col1, h: hallTop - top, tint: 1 },
      { x: col2, y: top, w: right - col2, h: hallTop - top, tint: 2 },
      { x: left, y: hallTop, w: right - left, h: hallBot - hallTop, tint: 0 },
      { x: left, y: hallBot, w: col1 - left, h: bottom - hallBot, tint: 2 },
      { x: col1, y: hallBot, w: col2 - col1, h: bottom - hallBot, tint: 0 },
      { x: col2, y: hallBot, w: right - col2, h: bottom - hallBot, tint: 1 },
    );
  }

  const tints = [p.ember, p.water, p.green];

  layer(scene, "terrain", () => {
    for (const room of rooms) {
      ctx.fillStyle = color(room.open ? mix(p.ground, p.green, 0.24) : mix(p.ground, p.paper, 0.72));
      ctx.fillRect(room.x, room.y, room.w, room.h);

      // Stone floor tiling inside enclosed rooms
      if (!room.open) {
        ctx.save();
        ctx.beginPath();
        ctx.rect(room.x, room.y, room.w, room.h);
        ctx.clip();
        ctx.fillStyle = color(tints[room.tint % 3], 0.08);
        ctx.fillRect(room.x, room.y, room.w, room.h);
        ctx.strokeStyle = color(p.muted, 0.14);
        ctx.lineWidth = 0.8;
        for (let x = room.x + 24; x < room.x + room.w; x += 24) {
          path(ctx, [[x, room.y], [x, room.y + room.h]]);
          ctx.stroke();
        }
        for (let y = room.y + 24; y < room.y + room.h; y += 24) {
          path(ctx, [[room.x, y], [room.x + room.w, y]]);
          ctx.stroke();
        }
        ctx.restore();
      }

      ctx.strokeStyle = color(p.ink, 0.82);
      ctx.lineWidth = 4.5;
      ctx.strokeRect(room.x, room.y, room.w, room.h);
    }

    // Crisp door openings along shared walls
    for (let i = 0; i < rooms.length; i++) {
      const a = rooms[i];
      for (let j = i + 1; j < rooms.length; j++) {
        const b = rooms[j];
        // Horizontal shared edge
        if (Math.abs(a.y + a.h - b.y) < 2) {
          const x0 = Math.max(a.x, b.x);
          const x1 = Math.min(a.x + a.w, b.x + b.w);
          if (x1 - x0 > 56) {
            const doorX = (x0 + x1) / 2 - 14;
            const y = b.y;
            ctx.strokeStyle = color(mix(p.ground, p.paper, 0.72));
            ctx.lineWidth = 6;
            path(ctx, [[doorX, y], [doorX + 28, y]]);
            ctx.stroke();
            ctx.strokeStyle = color(p.ember, 0.8);
            ctx.lineWidth = 1.4;
            path(ctx, [[doorX, y], [doorX, y + 26]]);
            ctx.stroke();
            ctx.beginPath();
            ctx.arc(doorX, y, 26, 0, Math.PI / 2);
            ctx.stroke();
          }
        }
        // Vertical shared edge
        if (Math.abs(a.x + a.w - b.x) < 2) {
          const y0 = Math.max(a.y, b.y);
          const y1 = Math.min(a.y + a.h, b.y + b.h);
          if (y1 - y0 > 56) {
            const doorY = (y0 + y1) / 2 - 14;
            const x = b.x;
            ctx.strokeStyle = color(mix(p.ground, p.paper, 0.72));
            ctx.lineWidth = 6;
            path(ctx, [[x, doorY], [x, doorY + 28]]);
            ctx.stroke();
            ctx.strokeStyle = color(p.ember, 0.8);
            ctx.lineWidth = 1.4;
            path(ctx, [[x, doorY], [x + 26, doorY]]);
            ctx.stroke();
            ctx.beginPath();
            ctx.arc(x, doorY, 26, 0, Math.PI / 2);
            ctx.stroke();
          }
        }
      }
    }
  });

  if (preview) layer(scene, "grid", () => grid(ctx, p.ink, 20));
}
