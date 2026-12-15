import { dot, grid, H, layer, mix, path, random, W, type Scene } from "./engine";

type Rect = { x: number; y: number; w: number; h: number };
type Room = Rect & { id: number; open?: boolean; hall?: boolean };

function bspSplit(rect: Rect, rand: () => number, minSize: number, depth: number): Rect[] {
  if (depth <= 0 || (rect.w < minSize * 2 && rect.h < minSize * 2)) return [rect];
  const canSplitV = rect.w >= minSize * 2;
  const canSplitH = rect.h >= minSize * 2;
  if (!canSplitV && !canSplitH) return [rect];

  const splitV = canSplitV && canSplitH ? (rect.w > rect.h * 1.25 ? true : rect.h > rect.w * 1.25 ? false : rand() > 0.5) : canSplitV;
  if (splitV) {
    const cut = Math.round((rect.x + minSize + rand() * (rect.w - minSize * 2)) / 12) * 12;
    if (cut <= rect.x + minSize * 0.7 || cut >= rect.x + rect.w - minSize * 0.7) return [rect];
    return [
      ...bspSplit({ x: rect.x, y: rect.y, w: cut - rect.x, h: rect.h }, rand, minSize, depth - 1),
      ...bspSplit({ x: cut, y: rect.y, w: rect.x + rect.w - cut, h: rect.h }, rand, minSize, depth - 1),
    ];
  } else {
    const cut = Math.round((rect.y + minSize + rand() * (rect.h - minSize * 2)) / 12) * 12;
    if (cut <= rect.y + minSize * 0.7 || cut >= rect.y + rect.h - minSize * 0.7) return [rect];
    return [
      ...bspSplit({ x: rect.x, y: rect.y, w: rect.w, h: cut - rect.y }, rand, minSize, depth - 1),
      ...bspSplit({ x: rect.x, y: cut, w: rect.w, h: rect.y + rect.h - cut }, rand, minSize, depth - 1),
    ];
  }
}

export function renderFloorplan(scene: Scene) {
  const { ctx, palette: p, seed, style = "keep", floor, preview } = scene;
  // Use seed + style (without floor!) for the outer load-bearing shell so Floor -1 / 0 / +1 / +2 stay vertically aligned!
  const shellRand = random(`${seed}:${style}:shell`);
  const rand = random(`${seed}:${style}:${floor}:bsp`);

  // Archetype-specific architectural silhouette
  const padX = style === "starship" ? 132 : style === "temple" ? 160 : 108 + Math.round(shellRand() * 4) * 12;
  const padY = style === "starship" ? 96 : style === "tavern" ? 108 : 72 + Math.round(shellRand() * 3) * 12;
  const outer: Rect = {
    x: padX,
    y: padY,
    w: Math.round((W - padX * 2) / 12) * 12,
    h: Math.round((H - padY * 2) / 12) * 12,
  };

  // Starship Deck chamfered hull silhouette overlay
  if (style === "starship") {
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(outer.x + 72, outer.y);
    ctx.lineTo(outer.x + outer.w - 40, outer.y);
    ctx.lineTo(outer.x + outer.w, outer.y + outer.h * 0.5);
    ctx.lineTo(outer.x + outer.w - 40, outer.y + outer.h);
    ctx.lineTo(outer.x + 72, outer.y + outer.h);
    ctx.lineTo(outer.x, outer.y + outer.h - 60);
    ctx.lineTo(outer.x, outer.y + 60);
    ctx.closePath();
    ctx.fillStyle = "rgb(36 44 54 / 0.85)";
    ctx.fill();
    ctx.strokeStyle = "rgb(148 184 204 / 0.65)";
    ctx.lineWidth = 3;
    ctx.stroke();
    ctx.restore();
  }

  const rawRects = bspSplit(outer, rand, 108, 4);
  // Carve 0–2 exterior corner rooms to create L-wings, U-wings, T-wings, or courtyards!
  const dropCount = rawRects.length > 6 ? Math.floor(rand() * 3) : 0;
  const cornerIndices = rawRects
    .map((r, i) => ({
      i,
      isCorner: (r.x === outer.x || r.x + r.w === outer.x + outer.w) && (r.y === outer.y || r.y + r.h === outer.y + outer.h),
    }))
    .filter((c) => c.isCorner)
    .map((c) => c.i);
  const dropped = new Set<number>();
  for (let d = 0; d < dropCount && cornerIndices.length > 0; d++) {
    const pick = cornerIndices.splice(Math.floor(rand() * cornerIndices.length), 1)[0];
    dropped.add(pick);
  }

  const rooms: Room[] = rawRects
    .filter((_, i) => !dropped.has(i))
    .map((r, id) => ({ ...r, id }));

  // Mark the largest room as a Great Hall (pillars) and optionally an interior room as an open Courtyard
  const largest = rooms.reduce((best, r) => (r.w * r.h > best.w * best.h ? r : best), rooms[0]);
  if (largest) largest.hall = true;
  const courtyard = rooms.find(
    (r) =>
      r !== largest &&
      r.x > outer.x &&
      r.x + r.w < outer.x + outer.w &&
      r.y > outer.y &&
      r.y + r.h < outer.y + outer.h,
  );
  if (courtyard && rand() < 0.65) courtyard.open = true;

  // Build adjacency edges along shared walls + Minimum Spanning Tree + 2 architectural loop doors
  type WallEdge = { a: number; b: number; horiz: boolean; coord: number; span0: number; span1: number };
  const allEdges: WallEdge[] = [];
  for (let i = 0; i < rooms.length; i++) {
    const a = rooms[i];
    for (let j = i + 1; j < rooms.length; j++) {
      const b = rooms[j];
      if (Math.abs(a.y + a.h - b.y) < 2 || Math.abs(b.y + b.h - a.y) < 2) {
        const x0 = Math.max(a.x, b.x);
        const x1 = Math.min(a.x + a.w, b.x + b.w);
        if (x1 - x0 >= 48) {
          allEdges.push({ a: i, b: j, horiz: true, coord: Math.abs(a.y + a.h - b.y) < 2 ? b.y : a.y, span0: x0, span1: x1 });
        }
      } else if (Math.abs(a.x + a.w - b.x) < 2 || Math.abs(b.x + b.w - a.x) < 2) {
        const y0 = Math.max(a.y, b.y);
        const y1 = Math.min(a.y + a.h, b.y + b.h);
        if (y1 - y0 >= 48) {
          allEdges.push({ a: i, b: j, horiz: false, coord: Math.abs(a.x + a.w - b.x) < 2 ? b.x : a.x, span0: y0, span1: y1 });
        }
      }
    }
  }

  // MST via union-find so every room is connected, plus 2 extra doors for natural architectural circulation
  const parent = rooms.map((_, i) => i);
  const find = (x: number): number => (parent[x] === x ? x : (parent[x] = find(parent[x])));
  const doors: WallEdge[] = [];
  const shuffled = [...allEdges].sort(() => rand() - 0.5);
  const extras: WallEdge[] = [];
  for (const edge of shuffled) {
    const ra = find(edge.a);
    const rb = find(edge.b);
    if (ra !== rb) {
      parent[ra] = rb;
      doors.push(edge);
    } else {
      extras.push(edge);
    }
  }
  doors.push(...extras.slice(0, 2));

  layer(scene, "terrain", () => {
    ctx.fillStyle = "rgb(32 27 23)";
    ctx.fillRect(0, 0, W, H);
    grid(ctx, [148, 136, 122], 24);

    // Cast architectural drop shadow
    ctx.fillStyle = "rgb(14 11 9 / 0.58)";
    for (const r of rooms) ctx.fillRect(r.x + 8, r.y + 8, r.w, r.h);

    for (const room of rooms) {
      ctx.fillStyle = room.open ? "rgb(56 74 52)" : "rgb(66 58 50)";
      ctx.fillRect(room.x, room.y, room.w, room.h);

      if (room.open) {
        const mx = room.x + room.w / 2;
        const my = room.y + room.h / 2;
        ctx.strokeStyle = "rgb(126 114 98 / 0.45)";
        ctx.lineWidth = 3;
        path(ctx, [[room.x + 12, my], [room.x + room.w - 12, my]]);
        ctx.stroke();
        path(ctx, [[mx, room.y + 12], [mx, room.y + room.h - 12]]);
        ctx.stroke();
        ctx.fillStyle = "rgb(62 96 112 / 0.88)";
        dot(ctx, mx, my, Math.min(18, Math.min(room.w, room.h) * 0.22));
        ctx.strokeStyle = "rgb(172 160 144 / 0.82)";
        ctx.lineWidth = 1.8;
        ctx.stroke();
      } else {
        ctx.save();
        ctx.beginPath();
        ctx.rect(room.x, room.y, room.w, room.h);
        ctx.clip();
        ctx.strokeStyle = "rgb(122 110 96 / 0.16)";
        ctx.lineWidth = 0.8;
        for (let x = room.x + 24; x < room.x + room.w; x += 24) {
          path(ctx, [[x, room.y], [x, room.y + room.h]]);
          ctx.stroke();
        }
        for (let y = room.y + 24; y < room.y + room.h; y += 24) {
          path(ctx, [[room.x, y], [room.x + room.w, y]]);
          ctx.stroke();
        }
        if (room.hall && room.w > 180 && room.h > 130) {
          const cols = Math.max(2, Math.floor(room.w / 76));
          for (let c = 1; c < cols; c++) {
            const px = room.x + (c * room.w) / cols;
            ctx.fillStyle = "rgb(176 164 148 / 0.88)";
            dot(ctx, px, room.y + 40, 5.0);
            dot(ctx, px, room.y + room.h - 40, 5.0);
          }
          // Archetype focal centerpiece inside the main hall
          const hmx = room.x + room.w * 0.5;
          const hmy = room.y + room.h * 0.5;
          if (style === "starship") {
            // Glowing reactor / holographic command core
            const glow = ctx.createRadialGradient(hmx, hmy, 4, hmx, hmy, 38);
            glow.addColorStop(0, "rgba(120, 198, 216, 0.55)");
            glow.addColorStop(1, "rgba(120, 198, 216, 0)");
            ctx.fillStyle = glow;
            dot(ctx, hmx, hmy, 38);
            ctx.strokeStyle = "rgba(148, 206, 224, 0.85)";
            ctx.lineWidth = 2;
            ctx.beginPath();
            ctx.arc(hmx, hmy, 18, 0, Math.PI * 2);
            ctx.stroke();
            ctx.beginPath();
            ctx.arc(hmx, hmy, 9, 0, Math.PI * 2);
            ctx.stroke();
          } else {
            // Warm hearth / dais / altar centerpiece
            const hGlow = ctx.createRadialGradient(hmx, hmy, 4, hmx, hmy, 46);
            hGlow.addColorStop(0, "rgba(232, 138, 72, 0.34)");
            hGlow.addColorStop(1, "rgba(184, 92, 58, 0)");
            ctx.fillStyle = hGlow;
            dot(ctx, hmx, hmy, 46);
            ctx.fillStyle = "rgba(146, 126, 108, 0.85)";
            ctx.fillRect(hmx - 22, hmy - 12, 44, 24);
            ctx.strokeStyle = "rgba(28, 22, 18, 0.85)";
            ctx.lineWidth = 1.6;
            ctx.strokeRect(hmx - 22, hmy - 12, 44, 24);
          }
        }
        // Subtle architectural room title in serif
        if (!preview && room.w > 84 && room.h > 64) {
          const roomTitles: Record<string, string[]> = {
            keep: ["Great Hall", "Armory", "Guardhouse", "Solar", "Vault", "Gallery", "Kitchens", "Barracks"],
            manor: ["Grand Foyer", "Drawing Room", "Library", "Conservatory", "Dining Hall", "Study", "Parlor", "Cellar"],
            tavern: ["Common Room", "Taproom", "Kitchen", "Pantry", "Guest Wing", "Cellar", "Stables", "Loft"],
            temple: ["Nave", "Sanctuary", "Vestibule", "Scriptorium", "Cloister", "Reliquary", "Choir", "Crypt"],
            starship: ["Command Deck", "Reactor Core", "Medbay", "Cargo Hold", "Airlock", "Engine Room", "Quarters", "Comms"],
          };
          const list = roomTitles[style] ?? roomTitles.keep;
          const label = room.hall ? list[0] : list[(room.id % (list.length - 1)) + 1];
          ctx.font = 'italic 600 11.5px "Cormorant Garamond", Georgia, serif';
          ctx.fillStyle = style === "starship" ? "rgba(186, 218, 232, 0.72)" : "rgba(236, 220, 198, 0.68)";
          ctx.textAlign = "center";
          ctx.fillText(label.toUpperCase(), room.x + room.w * 0.5, room.y + room.h * 0.5 + (room.hall ? 34 : 4));
        }
        ctx.restore();
      }

      // Thick masonry walls
      ctx.strokeStyle = "rgb(18 14 12 / 0.96)";
      ctx.lineWidth = 8;
      ctx.strokeRect(room.x, room.y, room.w, room.h);
      ctx.strokeStyle = "rgb(178 166 150 / 0.92)";
      ctx.lineWidth = 3;
      ctx.strokeRect(room.x, room.y, room.w, room.h);
    }

    // Spiral staircase in a seed-varied enclosed room & corner
    const enclosed = rooms.filter((r) => !r.open && !r.hall);
    const stairRoom = enclosed.length ? enclosed[Math.floor(rand() * enclosed.length)] : rooms[0];
    if (stairRoom && !stairRoom.open) {
      const rightCorner = rand() < 0.5;
      const bottomCorner = rand() < 0.5;
      const sx = rightCorner ? stairRoom.x + stairRoom.w - 30 : stairRoom.x + 30;
      const sy = bottomCorner ? stairRoom.y + stairRoom.h - 30 : stairRoom.y + 30;
      ctx.fillStyle = "rgb(46 40 34)";
      dot(ctx, sx, sy, 17);
      ctx.strokeStyle = "rgb(178 166 150 / 0.85)";
      ctx.lineWidth = 1.2;
      ctx.stroke();
      for (let a = 0; a < 10; a++) {
        const ang = (a / 10) * Math.PI * 2;
        path(ctx, [[sx, sy], [sx + Math.cos(ang) * 17, sy + Math.sin(ang) * 17]]);
        ctx.stroke();
      }
      ctx.fillStyle = "rgb(178 166 150)";
      dot(ctx, sx, sy, 3.8);
    }

    // Grand double-door exterior entrance on the south-most room
    const southRoom = rooms.reduce((best, r) => (r.y + r.h > best.y + best.h ? r : best), rooms[0]);
    if (southRoom && southRoom.w > 90) {
      const ex = southRoom.x + southRoom.w * 0.5;
      const ey = southRoom.y + southRoom.h;
      ctx.strokeStyle = "rgb(66 58 50)";
      ctx.lineWidth = 9;
      path(ctx, [[ex - 20, ey], [ex + 20, ey]]);
      ctx.stroke();
      ctx.strokeStyle = "rgb(196 108 72 / 0.92)";
      ctx.lineWidth = 1.6;
      path(ctx, [[ex - 20, ey], [ex - 20, ey - 18]]);
      ctx.stroke();
      path(ctx, [[ex + 20, ey], [ex + 20, ey - 18]]);
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(ex - 20, ey, 18, -Math.PI / 2, 0);
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(ex + 20, ey, 18, Math.PI, Math.PI * 1.5);
      ctx.stroke();
    }

    // Connected doors with crisp terracotta swing arcs
    for (const d of doors) {
      const mid = (d.span0 + d.span1) * 0.5;
      if (d.horiz) {
        const dx = mid - 14;
        ctx.strokeStyle = "rgb(66 58 50)";
        ctx.lineWidth = 9;
        path(ctx, [[dx, d.coord], [dx + 28, d.coord]]);
        ctx.stroke();
        ctx.strokeStyle = "rgb(196 108 72 / 0.92)";
        ctx.lineWidth = 1.5;
        path(ctx, [[dx, d.coord], [dx, d.coord + 26]]);
        ctx.stroke();
        ctx.beginPath();
        ctx.arc(dx, d.coord, 26, 0, Math.PI / 2);
        ctx.stroke();
      } else {
        const dy = mid - 14;
        ctx.strokeStyle = "rgb(66 58 50)";
        ctx.lineWidth = 9;
        path(ctx, [[d.coord, dy], [d.coord, dy + 28]]);
        ctx.stroke();
        ctx.strokeStyle = "rgb(196 108 72 / 0.92)";
        ctx.lineWidth = 1.5;
        path(ctx, [[d.coord, dy], [d.coord + 26, dy]]);
        ctx.stroke();
        ctx.beginPath();
        ctx.arc(d.coord, dy, 26, 0, Math.PI / 2);
        ctx.stroke();
      }
    }
  });

  if (preview) layer(scene, "grid", () => grid(ctx, mix(p.ink, p.muted, 0.5), 24));
}
