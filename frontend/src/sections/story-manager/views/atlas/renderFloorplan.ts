import { dot, grid, H, layer, W, type Scene } from "./engine";
import { simulateFloorplan, type DoorOpening, type FloorplanStyle, type FloorRoom, type StairCore, type WindowOpening } from "./floorplanSim";
import { drawMapVignette, drawWarmLightPool } from "./atlas2dCraft";

function roomFill(room: FloorRoom, style: FloorplanStyle, floor: number): string {
  if (room.isExteriorOpen) return "rgb(62 74 54)";
  if (floor < 0) return "rgb(48 44 42)";
  if (style === "temple" || style === "keep") {
    return room.kind === "sanctuary" ? "rgb(82 70 58)" : "rgb(64 58 52)";
  }
  if (room.kind === "kitchen" || room.kind === "pantry" || room.kind === "vestibule") {
    return "rgb(66 60 54)";
  }
  return "rgb(86 68 52)"; // Warm oak floorboards
}

function drawFloorTexture(ctx: CanvasRenderingContext2D, room: FloorRoom, style: FloorplanStyle, floor: number) {
  ctx.save();
  ctx.beginPath();
  ctx.rect(room.x, room.y, room.w, room.h);
  ctx.clip();

  if (room.isExteriorOpen) {
    // Courtyard flagstones
    ctx.strokeStyle = "rgb(28 34 24 / 0.28)";
    ctx.lineWidth = 0.8;
    for (let x = room.x; x < room.x + room.w; x += 18) {
      ctx.beginPath(); ctx.moveTo(x, room.y); ctx.lineTo(x, room.y + room.h); ctx.stroke();
    }
    for (let y = room.y; y < room.y + room.h; y += 18) {
      ctx.beginPath(); ctx.moveTo(room.x, y); ctx.lineTo(room.x + room.w, y); ctx.stroke();
    }
  } else if (floor < 0 || style === "temple" || style === "keep" || room.kind === "kitchen") {
    // Cut stone tile grid
    ctx.strokeStyle = "rgb(22 18 16 / 0.25)";
    ctx.lineWidth = 0.75;
    for (let x = room.x; x < room.x + room.w; x += 22) {
      ctx.beginPath(); ctx.moveTo(x, room.y); ctx.lineTo(x, room.y + room.h); ctx.stroke();
    }
    for (let y = room.y; y < room.y + room.h; y += 22) {
      ctx.beginPath(); ctx.moveTo(room.x, y); ctx.lineTo(room.x + room.w, y); ctx.stroke();
    }
  } else {
    // Timber floorboards
    ctx.strokeStyle = "rgb(36 26 18 / 0.26)";
    ctx.lineWidth = 0.7;
    for (let y = room.y + 8; y < room.y + room.h; y += 10) {
      ctx.beginPath(); ctx.moveTo(room.x, y); ctx.lineTo(room.x + room.w, y); ctx.stroke();
    }
  }
  ctx.restore();
}

function drawRoomSymbols(ctx: CanvasRenderingContext2D, room: FloorRoom) {
  const cx = room.x + room.w * 0.5;
  const cy = room.y + room.h * 0.5;
  const wood = "rgb(138 98 66)";
  const woodDark = "rgb(42 28 18)";
  const cloth = "rgb(176 92 62)";
  const stone = "rgb(154 144 132)";

  ctx.save();
  ctx.lineWidth = 1.0;

  if (room.kind === "common_room") {
    // Long timber bar counter along top-right + round tavern tables
    const barW = Math.min(110, room.w * 0.36);
    const bx = room.x + room.w - barW - 20;
    const by = room.y + 88;
    ctx.fillStyle = wood;
    ctx.strokeStyle = woodDark;
    ctx.fillRect(bx, by, barW, 14);
    ctx.strokeRect(bx, by, barW, 14);
    // Bar stools
    for (let sx = bx + 12; sx < bx + barW - 8; sx += 18) {
      ctx.fillStyle = wood;
      dot(ctx, sx, by + 22, 3.6);
      ctx.stroke();
    }
    // Round tables with 4 chairs each
    const cols = room.w > 220 ? 2 : 1;
    for (let c = 0; c < cols; c++) {
      for (let r = 0; r < 2; r++) {
        const tx = room.x + 64 + c * 92;
        const ty = room.y + room.h * (0.34 + r * 0.34);
        if (tx + 24 > bx && ty < by + 34) continue;
        ctx.fillStyle = wood;
        ctx.strokeStyle = woodDark;
        dot(ctx, tx, ty, 13);
        ctx.stroke();
        for (let a = 0; a < 4; a++) {
          const ang = (a / 4) * Math.PI * 2 + 0.4;
          dot(ctx, tx + Math.cos(ang) * 18, ty + Math.sin(ang) * 18, 3.5);
          ctx.stroke();
        }
      }
    }
  } else if (room.kind === "kitchen") {
    ctx.fillStyle = wood;
    ctx.strokeStyle = woodDark;
    ctx.fillRect(cx - 28, cy - 12, 56, 24);
    ctx.strokeRect(cx - 28, cy - 12, 56, 24);
  } else if (room.kind === "bedroom" || room.kind === "master_suite") {
    const bw = room.kind === "master_suite" ? 44 : 28;
    const bh = room.kind === "master_suite" ? 50 : 38;
    const bx = cx - bw * 0.5;
    const by = room.y + 16;
    ctx.fillStyle = cloth;
    ctx.strokeStyle = woodDark;
    ctx.fillRect(bx, by, bw, bh);
    ctx.strokeRect(bx, by, bw, bh);
    // Pillows
    ctx.fillStyle = "rgb(232 222 204)";
    ctx.fillRect(bx + 4, by + 4, bw - 8, 10);
    // Nightstand
    ctx.fillStyle = wood;
    ctx.fillRect(bx + bw + 6, by + 4, 12, 12);
    ctx.strokeRect(bx + bw + 6, by + 4, 12, 12);
  } else if (room.kind === "great_hall" || room.kind === "dining" || room.kind === "war_room") {
    const tw = Math.min(room.w * 0.56, 170);
    const th = Math.min(room.h * 0.28, 34);
    ctx.fillStyle = wood;
    ctx.strokeStyle = woodDark;
    ctx.fillRect(cx - tw * 0.5, cy - th * 0.5, tw, th);
    ctx.strokeRect(cx - tw * 0.5, cy - th * 0.5, tw, th);
    // Chairs along long edges
    for (let sx = cx - tw * 0.42; sx <= cx + tw * 0.42; sx += 20) {
      dot(ctx, sx, cy - th * 0.5 - 6, 3.6); ctx.stroke();
      dot(ctx, sx, cy + th * 0.5 + 6, 3.6); ctx.stroke();
    }
  } else if (room.kind === "study") {
    // Wall-lined bookshelves + desk
    ctx.fillStyle = wood;
    ctx.strokeStyle = woodDark;
    ctx.fillRect(room.x + 8, room.y + 8, room.w - 16, 10);
    ctx.strokeRect(room.x + 8, room.y + 8, room.w - 16, 10);
    ctx.fillRect(cx - 24, cy - 10, 48, 22);
    ctx.strokeRect(cx - 24, cy - 10, 48, 22);
  } else if (room.kind === "nave") {
    // Rows of cathedral pews flanking central processional aisle
    const pewW = Math.max(20, room.w * 0.34);
    ctx.fillStyle = wood;
    ctx.strokeStyle = woodDark;
    for (let py = room.y + 18; py < room.y + room.h - 14; py += 16) {
      ctx.fillRect(room.x + 18, py, pewW, 6);
      ctx.strokeRect(room.x + 18, py, pewW, 6);
      ctx.fillRect(room.x + room.w - 18 - pewW, py, pewW, 6);
      ctx.strokeRect(room.x + room.w - 18 - pewW, py, pewW, 6);
    }
  } else if (room.kind === "sanctuary") {
    // Stepped sanctuary dais + central stone altar
    ctx.strokeStyle = "rgb(220 206 184 / 0.38)";
    ctx.strokeRect(room.x + 16, room.y + 16, room.w - 32, room.h - 32);
    ctx.fillStyle = stone;
    ctx.strokeStyle = woodDark;
    ctx.fillRect(cx - 24, cy - 12, 48, 22);
    ctx.strokeRect(cx - 24, cy - 12, 48, 22);
    ctx.fillStyle = cloth;
    ctx.fillRect(cx - 14, cy - 12, 28, 22);
  } else if (room.kind === "cellar" || room.kind === "storage" || room.kind === "pantry") {
    // Rows of ale barrels / crates
    ctx.fillStyle = wood;
    ctx.strokeStyle = woodDark;
    for (let bx = room.x + 22; bx < room.x + room.w - 20; bx += 26) {
      dot(ctx, bx, room.y + 22, 8); ctx.stroke();
      if (room.h > 90) { dot(ctx, bx, room.y + room.h - 22, 8); ctx.stroke(); }
    }
  } else if (room.kind === "crypt") {
    // Stone sarcophagi
    ctx.fillStyle = stone;
    ctx.strokeStyle = woodDark;
    for (let sy = room.y + 26; sy < room.y + room.h - 28; sy += 42) {
      ctx.fillRect(room.x + 22, sy, 38, 18);
      ctx.strokeRect(room.x + 22, sy, 38, 18);
      if (room.w > 130) {
        ctx.fillRect(room.x + room.w - 60, sy, 38, 18);
        ctx.strokeRect(room.x + room.w - 60, sy, 38, 18);
      }
    }
  } else if (room.kind === "barracks") {
    ctx.fillStyle = cloth;
    ctx.strokeStyle = woodDark;
    for (let by = room.y + 18; by < room.y + room.h - 24; by += 34) {
      ctx.fillRect(room.x + 14, by, 34, 18);
      ctx.strokeRect(room.x + 14, by, 34, 18);
    }
  } else if (room.kind === "treasury") {
    ctx.fillStyle = "rgb(184 148 82)";
    ctx.strokeStyle = woodDark;
    ctx.fillRect(cx - 18, cy - 10, 36, 20);
    ctx.strokeRect(cx - 18, cy - 10, 36, 20);
  } else if (room.kind === "courtyard") {
    // Stone courtyard well
    ctx.fillStyle = "rgb(66 98 112)";
    dot(ctx, cx, cy, 11);
    ctx.strokeStyle = stone;
    ctx.lineWidth = 3;
    ctx.stroke();
  }

  ctx.restore();
}

function drawStair(ctx: CanvasRenderingContext2D, st: StairCore) {
  ctx.save();
  ctx.fillStyle = "rgb(126 114 102)";
  ctx.strokeStyle = "rgb(28 22 18)";
  ctx.lineWidth = 1.2;

  if (st.spiral) {
    const cx = st.x + st.w * 0.5;
    const cy = st.y + st.h * 0.5;
    const r = Math.min(st.w, st.h) * 0.5;
    dot(ctx, cx, cy, r);
    ctx.stroke();
    for (let i = 0; i < 10; i++) {
      const a = (i / 10) * Math.PI * 2;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.lineTo(cx + Math.cos(a) * r, cy + Math.sin(a) * r);
      ctx.stroke();
    }
    ctx.fillStyle = "rgb(64 56 48)";
    dot(ctx, cx, cy, 4);
    ctx.stroke();
  } else {
    ctx.fillRect(st.x, st.y, st.w, st.h);
    ctx.strokeRect(st.x, st.y, st.w, st.h);
    // Parallel treads
    for (let y = st.y + 7; y < st.y + st.h; y += 7) {
      ctx.beginPath();
      ctx.moveTo(st.x, y);
      ctx.lineTo(st.x + st.w, y);
      ctx.stroke();
    }
    // Direction arrow
    const mx = st.x + st.w * 0.5;
    ctx.strokeStyle = "rgb(246 236 220 / 0.85)";
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.moveTo(mx, st.y + st.h - 10);
    ctx.lineTo(mx, st.y + 10);
    ctx.lineTo(mx - 5, st.y + 16);
    ctx.moveTo(mx, st.y + 10);
    ctx.lineTo(mx + 5, st.y + 16);
    ctx.stroke();
  }
  ctx.restore();
}

function drawDoor(ctx: CanvasRenderingContext2D, d: DoorOpening) {
  ctx.save();
  const half = d.w * 0.5;
  // Clear wall opening
  ctx.fillStyle = "rgb(82 68 54)";
  if (d.orientation === "h") ctx.fillRect(d.x - half, d.y - 4.5, d.w, 9);
  else ctx.fillRect(d.x - 4.5, d.y - half, 9, d.w);

  if (d.isBars) {
    // Iron dungeon cell bars
    ctx.strokeStyle = "rgb(198 194 188)";
    ctx.lineWidth = 1.6;
    for (let offset = -half + 3; offset <= half - 3; offset += 5) {
      ctx.beginPath();
      if (d.orientation === "h") {
        ctx.moveTo(d.x + offset, d.y - 3); ctx.lineTo(d.x + offset, d.y + 3);
      } else {
        ctx.moveTo(d.x - 3, d.y + offset); ctx.lineTo(d.x + 3, d.y + offset);
      }
      ctx.stroke();
    }
  } else {
    // Architectural door leaf + quarter-circle swing arc
    ctx.strokeStyle = d.isMainEntry ? "rgb(205 138 110)" : "rgb(228 214 192 / 0.72)";
    ctx.lineWidth = d.isMainEntry ? 1.8 : 1.1;
    ctx.beginPath();
    if (d.orientation === "h") {
      ctx.moveTo(d.x - half, d.y);
      ctx.lineTo(d.x - half, d.y - d.w * 0.82);
      ctx.stroke();
      ctx.setLineDash([2.5, 2.5]);
      ctx.beginPath();
      ctx.arc(d.x - half, d.y, d.w * 0.82, -Math.PI * 0.5, 0);
      ctx.stroke();
    } else {
      ctx.moveTo(d.x, d.y - half);
      ctx.lineTo(d.x + d.w * 0.82, d.y - half);
      ctx.stroke();
      ctx.setLineDash([2.5, 2.5]);
      ctx.beginPath();
      ctx.arc(d.x, d.y - half, d.w * 0.82, 0, Math.PI * 0.5);
      ctx.stroke();
    }
    ctx.setLineDash([]);
  }
  ctx.restore();
}

function drawWindow(ctx: CanvasRenderingContext2D, win: WindowOpening) {
  ctx.save();
  const half = win.w * 0.5;
  ctx.fillStyle = "rgb(122 164 182)";
  ctx.strokeStyle = "rgb(232 222 204)";
  ctx.lineWidth = 1.1;
  if (win.orientation === "h") {
    ctx.fillRect(win.x - half, win.y - 3, win.w, 6);
    ctx.strokeRect(win.x - half, win.y - 3, win.w, 6);
  } else {
    ctx.fillRect(win.x - 3, win.y - half, 6, win.w);
    ctx.strokeRect(win.x - 3, win.y - half, 6, win.w);
  }
  ctx.restore();
}

export function renderFloorplan(scene: Scene) {
  const { ctx, palette: p, seed, style, floor = 0, preview } = scene;
  const fpStyle = (style || "tavern") as FloorplanStyle;
  const layout = simulateFloorplan(seed, fpStyle, floor);

  layer(scene, "terrain", () => {
    // Deep architectural vellum/slate drafting ground
    ctx.fillStyle = "rgb(34 28 24)";
    ctx.fillRect(0, 0, W, H);
    grid(ctx, p.ink, 32);

    // Subtle exterior drop shadow beneath building footprint
    ctx.save();
    ctx.fillStyle = "rgb(12 10 8 / 0.58)";
    for (const r of layout.rooms) {
      ctx.fillRect(r.x + 8, r.y + 10, r.w, r.h);
    }
    for (const t of layout.turrets) {
      dot(ctx, t.x + 7, t.y + 9, t.r + 3);
    }
    ctx.restore();

    // 1. Room floor fills + plank/stone textures + functional interior symbols
    for (const r of layout.rooms) {
      ctx.fillStyle = roomFill(r, fpStyle, layout.floor);
      ctx.fillRect(r.x, r.y, r.w, r.h);
      if (!preview) {
        drawFloorTexture(ctx, r, fpStyle, layout.floor);
        if (!scene.interactive) drawRoomSymbols(ctx, r);
      }
    }

    // 2. Crisp interior partition walls
    ctx.strokeStyle = "rgb(194 180 162)";
    ctx.lineWidth = 3.2;
    for (const r of layout.rooms) {
      ctx.strokeRect(r.x, r.y, r.w, r.h);
    }

    // 3. Thick load-bearing exterior masonry shell (double-inked architectural pochè)
    ctx.strokeStyle = "rgb(26 20 16)";
    ctx.lineWidth = 9.5;
    for (const r of layout.rooms) {
      ctx.strokeRect(r.x, r.y, r.w, r.h);
    }
    ctx.strokeStyle = "rgb(176 164 148)";
    ctx.lineWidth = 4.8;
    for (const r of layout.rooms) {
      ctx.strokeRect(r.x, r.y, r.w, r.h);
    }

    // 4. Corner turrets (Keep / Fortress)
    for (const t of layout.turrets) {
      ctx.fillStyle = "rgb(72 64 58)";
      dot(ctx, t.x, t.y, t.r);
      ctx.strokeStyle = "rgb(26 20 16)";
      ctx.lineWidth = 8;
      ctx.stroke();
      ctx.strokeStyle = "rgb(176 164 148)";
      ctx.lineWidth = 4.2;
      ctx.stroke();
    }

    // 5. Interior structural columns / pillars
    for (const pil of layout.pillars) {
      ctx.fillStyle = "rgb(186 174 158)";
      dot(ctx, pil.x, pil.y, pil.r);
      ctx.strokeStyle = "rgb(26 20 16)";
      ctx.lineWidth = 1.4;
      ctx.stroke();
    }

    // 6. Hearths & chimneys (vertically aligned across floors)
    for (const h of layout.hearths) {
      ctx.fillStyle = "rgb(132 120 108)";
      ctx.strokeStyle = "rgb(28 22 18)";
      ctx.lineWidth = 1.4;
      ctx.fillRect(h.x, h.y, h.w, h.h);
      ctx.strokeRect(h.x, h.y, h.w, h.h);
      // Warm hearth ember bed
      ctx.fillStyle = "rgb(198 92 52 / 0.85)";
      ctx.fillRect(h.x + 4, h.y + 6, Math.max(4, h.w - 8), Math.max(6, h.h - 12));
    }

    // 7. Aligned stairwells
    for (const st of layout.stairs) {
      drawStair(ctx, st);
    }

    // 8. Doors (with swing arcs) & exterior-only windows
    for (const d of layout.doors) drawDoor(ctx, d);
    for (const win of layout.windows) drawWindow(ctx, win);

    // 9. Tier 2 2D Dungeondraft Parity: warm hearth radial light pools & atmospheric vignette
    if (!preview && !scene.interactive) {
      for (const h of layout.hearths) {
        drawWarmLightPool(ctx, h.x + h.w * 0.5, h.y + h.h * 0.5, 135, 0.42);
      }
      drawMapVignette(ctx, W, H, 0.26);
    }
  });
}
