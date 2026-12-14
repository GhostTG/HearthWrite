import { color, dot, grid, H, layer, mix, path, random, W, type Scene } from "./engine";

type Room = { x: number; y: number; w: number; h: number; tint: number; open?: boolean; hall?: boolean };

export function renderFloorplan(scene: Scene) {
  const { ctx, palette: p, seed, floor, preview } = scene;
  const rand = random(`${seed}:${floor}:arch2`);
  const archetype = Math.floor(rand() * 3);

  const rooms: Room[] = [];
  if (archetype === 0) {
    const lx = 155, rx = 805, ty = 86, by = 514;
    const wSide = 148 + Math.round(rand() * 3) * 14;
    const hSide = 114 + Math.round(rand() * 2) * 14;
    rooms.push(
      { x: lx, y: ty, w: wSide, h: hSide, tint: 0 },
      { x: lx + wSide, y: ty, w: rx - lx - wSide * 2, h: hSide, tint: 1, hall: true },
      { x: rx - wSide, y: ty, w: wSide, h: hSide, tint: 2 },
      { x: lx, y: ty + hSide, w: wSide, h: by - ty - hSide * 2, tint: 2 },
      { x: lx + wSide, y: ty + hSide, w: rx - lx - wSide * 2, h: by - ty - hSide * 2, tint: 0, open: true },
      { x: rx - wSide, y: ty + hSide, w: wSide, h: by - ty - hSide * 2, tint: 1 },
      { x: lx, y: by - hSide, w: wSide, h: hSide, tint: 1 },
      { x: lx + wSide, y: by - hSide, w: rx - lx - wSide * 2, h: hSide, tint: 0 },
      { x: rx - wSide, y: by - hSide, w: wSide, h: hSide, tint: 2 },
    );
  } else if (archetype === 1) {
    const lx = 148, ty = 92;
    const splitX = 425 + Math.round(rand() * 3) * 16;
    const midY = 278 + Math.round(rand() * 2) * 14;
    rooms.push(
      { x: lx, y: ty, w: splitX - lx, h: midY - ty, tint: 0, hall: true },
      { x: splitX, y: ty, w: 812 - splitX, h: midY - ty, tint: 1 },
      { x: lx, y: midY, w: 256, h: 508 - midY, tint: 2 },
      { x: lx + 256, y: midY, w: splitX - lx - 256, h: 508 - midY, tint: 1 },
    );
  } else {
    const left = 135, right = 825, top = 95, bottom = 505;
    const col1 = 325 + Math.round(rand() * 4) * 16;
    const col2 = 595 + Math.round(rand() * 4) * 16;
    const hallTop = 248 + Math.round(rand() * 2) * 12;
    const hallBot = hallTop + 92;
    rooms.push(
      { x: left, y: top, w: col1 - left, h: hallTop - top, tint: 0 },
      { x: col1, y: top, w: col2 - col1, h: hallTop - top, tint: 1 },
      { x: col2, y: top, w: right - col2, h: hallTop - top, tint: 2 },
      { x: left, y: hallTop, w: right - left, h: hallBot - hallTop, tint: 0, hall: true },
      { x: left, y: hallBot, w: col1 - left, h: bottom - hallBot, tint: 2 },
      { x: col1, y: hallBot, w: col2 - col1, h: bottom - hallBot, tint: 0 },
      { x: col2, y: hallBot, w: right - col2, h: bottom - hallBot, tint: 1 },
    );
  }

  layer(scene, "terrain", () => {
    // Subtle blueprint grid background
    ctx.fillStyle = color([34, 29, 25]);
    ctx.fillRect(0, 0, W, H);
    grid(ctx, [150, 138, 124], 24);

    // Building drop shadow
    ctx.fillStyle = color([16, 12, 10], 0.55);
    for (const r of rooms) ctx.fillRect(r.x + 8, r.y + 8, r.w, r.h);

    for (const room of rooms) {
      ctx.fillStyle = color(room.open ? [56, 72, 52] : [64, 56, 48]);
      ctx.fillRect(room.x, room.y, room.w, room.h);

      if (room.open) {
        // Cloister courtyard paths & central garden basin
        const mx = room.x + room.w / 2;
        const my = room.y + room.h / 2;
        ctx.strokeStyle = color([122, 110, 96], 0.45);
        ctx.lineWidth = 3;
        path(ctx, [[room.x + 12, my], [room.x + room.w - 12, my]]);
        ctx.stroke();
        path(ctx, [[mx, room.y + 12], [mx, room.y + room.h - 12]]);
        ctx.stroke();
        ctx.fillStyle = color([64, 98, 112], 0.85);
        dot(ctx, mx, my, 18);
        ctx.strokeStyle = color([164, 152, 136], 0.8);
        ctx.lineWidth = 2;
        ctx.stroke();
      } else {
        // Flagstone floor tiling + subtle inner wall shadow
        ctx.save();
        ctx.beginPath();
        ctx.rect(room.x, room.y, room.w, room.h);
        ctx.clip();
        ctx.strokeStyle = color([120, 108, 96], 0.16);
        ctx.lineWidth = 0.8;
        for (let x = room.x + 22; x < room.x + room.w; x += 22) {
          path(ctx, [[x, room.y], [x, room.y + room.h]]);
          ctx.stroke();
        }
        for (let y = room.y + 22; y < room.y + room.h; y += 22) {
          path(ctx, [[room.x, y], [room.x + room.w, y]]);
          ctx.stroke();
        }
        // Hall pillars along long galleries
        if (room.hall && room.w > 220) {
          const cols = Math.floor(room.w / 72);
          for (let c = 1; c < cols; c++) {
            const px = room.x + (c * room.w) / cols;
            ctx.fillStyle = color([172, 160, 144], 0.85);
            dot(ctx, px, room.y + 22, 5.5);
            dot(ctx, px, room.y + room.h - 22, 5.5);
          }
        }
        ctx.restore();
      }

      // Thick architectural stone walls (outer dark stroke + light stone core)
      ctx.strokeStyle = color([20, 16, 14], 0.95);
      ctx.lineWidth = 8;
      ctx.strokeRect(room.x, room.y, room.w, room.h);
      ctx.strokeStyle = color([176, 164, 148], 0.9);
      ctx.lineWidth = 3;
      ctx.strokeRect(room.x, room.y, room.w, room.h);
    }

    // Spiral staircase in corner room
    const stairRoom = rooms[0];
    if (stairRoom && !stairRoom.open) {
      const sx = stairRoom.x + 28;
      const sy = stairRoom.y + 28;
      ctx.fillStyle = color([46, 40, 34]);
      dot(ctx, sx, sy, 18);
      ctx.strokeStyle = color([176, 164, 148], 0.8);
      ctx.lineWidth = 1.2;
      ctx.stroke();
      for (let a = 0; a < 10; a++) {
        const ang = (a / 10) * Math.PI * 2;
        path(ctx, [[sx, sy], [sx + Math.cos(ang) * 18, sy + Math.sin(ang) * 18]]);
        ctx.stroke();
      }
      ctx.fillStyle = color([176, 164, 148]);
      dot(ctx, sx, sy, 4);
    }

    // Crisp door openings & swing arcs along shared walls
    for (let i = 0; i < rooms.length; i++) {
      const a = rooms[i];
      for (let j = i + 1; j < rooms.length; j++) {
        const b = rooms[j];
        if (Math.abs(a.y + a.h - b.y) < 2) {
          const x0 = Math.max(a.x, b.x);
          const x1 = Math.min(a.x + a.w, b.x + b.w);
          if (x1 - x0 > 56) {
            const doorX = (x0 + x1) / 2 - 14;
            const y = b.y;
            ctx.strokeStyle = color([64, 56, 48]);
            ctx.lineWidth = 9;
            path(ctx, [[doorX, y], [doorX + 28, y]]);
            ctx.stroke();
            ctx.strokeStyle = color([194, 108, 72], 0.9);
            ctx.lineWidth = 1.5;
            path(ctx, [[doorX, y], [doorX, y + 26]]);
            ctx.stroke();
            ctx.beginPath();
            ctx.arc(doorX, y, 26, 0, Math.PI / 2);
            ctx.stroke();
          }
        }
        if (Math.abs(a.x + a.w - b.x) < 2) {
          const y0 = Math.max(a.y, b.y);
          const y1 = Math.min(a.y + a.h, b.y + b.h);
          if (y1 - y0 > 56) {
            const doorY = (y0 + y1) / 2 - 14;
            const x = b.x;
            ctx.strokeStyle = color([64, 56, 48]);
            ctx.lineWidth = 9;
            path(ctx, [[x, doorY], [x, doorY + 28]]);
            ctx.stroke();
            ctx.strokeStyle = color([194, 108, 72], 0.9);
            ctx.lineWidth = 1.5;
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

  if (preview) layer(scene, "grid", () => grid(ctx, mix(p.ink, p.muted, 0.5), 24));
}
