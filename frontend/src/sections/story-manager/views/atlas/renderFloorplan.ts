import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { dot } from "./engine";
import { type DoorOpening, type FloorplanStyle, type FloorRoom, type StairCore } from "./floorplanSim";
import { type ShadowSegment2D } from "./atlasWebGL2Lighting";
import { type WorldSetting } from "./mapModel";
import { createPixelAtlasPattern, createPixelGroundPattern, createPixelInteriorTechPattern, drawPixelAtlasSprite, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import { l4ContactShadow } from "./tier3Assets/level4Primitives";
import { createTier3Rng } from "./tier3Cartography";

const NORTH_WALL_H = 30;


export function roomNorthWallH(r: FloorRoom): number {
  if (r.isExteriorOpen || r.kind === "courtyard" || r.h < 60) return 0;
  return Math.min(NORTH_WALL_H, Math.max(18, Math.round(r.h * 0.22)));
}


/**
 * Hand-crafted 3/4 interior North wall elevation matching the approved Level 4 Tavern
 * & RimWorld compound mockups:
 * - Wood rooms: warm plaster-and-timber upper frieze + vertical plank wainscoting + AO
 * - Stone rooms: coursed running-bond ashlar blocks + mortar seams + baseboard AO
 * - Sci-fi rooms: ribbed titanium bulkhead panels + recessed indicator strips
 */
export function drawArchitecturalNorthWall(
  ctx: CanvasRenderingContext2D,
  r: FloorRoom,
  material: "wood" | "stone" | "scifi",
  sconceXs: number[],
): void {
  const wh = roomNorthWallH(r);
  if (wh <= 0) return;

  ctx.save();
  ctx.beginPath();
  ctx.rect(r.x, r.y, r.w, wh);
  ctx.clip();

  if (material === "wood") {
    // Upper timber-framed plaster frieze
    const upperH = Math.round(wh * 0.48);
    const pg = ctx.createLinearGradient(0, r.y, 0, r.y + upperH);
    pg.addColorStop(0, AP.c369);
    pg.addColorStop(1, AP.c370);
    ctx.fillStyle = pg;
    ctx.fillRect(r.x, r.y, r.w, upperH);

    // Lower vertical timber wainscoting
    const wg = ctx.createLinearGradient(0, r.y + upperH, 0, r.y + wh);
    wg.addColorStop(0, AP.c371);
    wg.addColorStop(1, AP.c372);
    ctx.fillStyle = wg;
    ctx.fillRect(r.x, r.y + upperH, r.w, wh - upperH);

    // Vertical wainscoting plank seams
    ctx.strokeStyle = "rgba(22, 12, 6, 0.42)";
    ctx.lineWidth = 1;
    for (let x = r.x + 12; x < r.x + r.w; x += 11) {
      ctx.beginPath();
      ctx.moveTo(x, r.y + upperH);
      ctx.lineTo(x, r.y + wh);
      ctx.stroke();
    }

    // Timber framing studs across upper plaster panel
    ctx.fillStyle = AP.c373;
    for (let x = r.x + 42; x < r.x + r.w - 20; x += 52) {
      ctx.fillRect(x, r.y, 5, upperH);
    }
    // Horizontal chair rail separating plaster & wainscoting
    ctx.fillStyle = AP.c374;
    ctx.fillRect(r.x, r.y + upperH - 1.5, r.w, 3.2);
    ctx.fillStyle = "rgba(204, 162, 114, 0.25)";
    ctx.fillRect(r.x, r.y + upperH - 2, r.w, 1);
  } else if (material === "stone") {
    // Coursed running-bond ashlar stone masonry wall
    const sg = ctx.createLinearGradient(0, r.y, 0, r.y + wh);
    sg.addColorStop(0, AP.c375);
    sg.addColorStop(1, AP.c376);
    ctx.fillStyle = sg;
    ctx.fillRect(r.x, r.y, r.w, wh);

    const rowH = Math.max(8, Math.round(wh / 3));
    ctx.strokeStyle = "rgba(18, 16, 14, 0.56)";
    ctx.lineWidth = 1.1;
    for (let row = 0; row * rowH < wh; row++) {
      const y = r.y + row * rowH;
      ctx.beginPath();
      ctx.moveTo(r.x, y);
      ctx.lineTo(r.x + r.w, y);
      ctx.stroke();
      const offset = (row & 1) * 14;
      for (let x = r.x + offset; x < r.x + r.w; x += 28) {
        const shade = ((row * 17 + Math.round(x)) % 3) * 6 - 6;
        ctx.fillStyle = shade > 0 ? "rgba(255,248,236,0.06)" : "rgba(0,0,0,0.08)";
        ctx.fillRect(x + 1, y + 1, 26, rowH - 2);
        ctx.beginPath();
        ctx.moveTo(x, y);
        ctx.lineTo(x, y + rowH);
        ctx.stroke();
      }
    }
  } else {
    // Sci-fi ribbed titanium bulkhead wall
    const bg = ctx.createLinearGradient(0, r.y, 0, r.y + wh);
    bg.addColorStop(0, AP.c377);
    bg.addColorStop(1, AP.c378);
    ctx.fillStyle = bg;
    ctx.fillRect(r.x, r.y, r.w, wh);
    ctx.strokeStyle = "rgba(10, 16, 24, 0.62)";
    ctx.lineWidth = 1.2;
    for (let x = r.x + 28; x < r.x + r.w; x += 28) {
      ctx.beginPath();
      ctx.moveTo(x, r.y);
      ctx.lineTo(x, r.y + wh);
      ctx.stroke();
    }
    ctx.fillStyle = "rgba(92, 212, 246, 0.36)";
    ctx.fillRect(r.x + 6, r.y + Math.round(wh * 0.45), r.w - 12, 2);
  }

  // Wall-mounted glowing sconces / bulkhead lamps
  for (const sx of sconceXs) {
    const sy = r.y + Math.round(wh * 0.46);
    ctx.fillStyle = material === "scifi" ? AP.c379 : AP.c380;
    ctx.fillRect(sx - 2, sy, 4, 7);
    ctx.fillStyle = material === "scifi" ? AP.c381 : AP.c382;
    ctx.beginPath();
    ctx.ellipse(sx, sy - 1.5, 2.4, 3.6, 0, 0, Math.PI * 2);
    ctx.fill();
  }

  ctx.restore();

  // Soft 4-wall interior contact AO shadow grounding the floor to the walls
  ctx.save();
  const topAO = ctx.createLinearGradient(0, r.y + wh, 0, r.y + wh + 14);
  topAO.addColorStop(0, "rgba(6, 4, 3, 0.56)");
  topAO.addColorStop(1, "rgba(6, 4, 3, 0)");
  ctx.fillStyle = topAO;
  ctx.fillRect(r.x, r.y + wh, r.w, 14);

  const leftAO = ctx.createLinearGradient(r.x, 0, r.x + 12, 0);
  leftAO.addColorStop(0, "rgba(6, 4, 3, 0.36)");
  leftAO.addColorStop(1, "rgba(6, 4, 3, 0)");
  ctx.fillStyle = leftAO;
  ctx.fillRect(r.x, r.y + wh, 12, r.h - wh);

  const rightAO = ctx.createLinearGradient(r.x + r.w, 0, r.x + r.w - 12, 0);
  rightAO.addColorStop(0, "rgba(6, 4, 3, 0.32)");
  rightAO.addColorStop(1, "rgba(6, 4, 3, 0)");
  ctx.fillStyle = rightAO;
  ctx.fillRect(r.x + r.w - 12, r.y + wh, 12, r.h - wh);

  const botAO = ctx.createLinearGradient(0, r.y + r.h, 0, r.y + r.h - 10);
  botAO.addColorStop(0, "rgba(6, 4, 3, 0.32)");
  botAO.addColorStop(1, "rgba(6, 4, 3, 0)");
  ctx.fillStyle = botAO;
  ctx.fillRect(r.x, r.y + r.h - 10, r.w, 10);
  ctx.restore();
}


export function isStoneFloorRoom(r: FloorRoom, style: FloorplanStyle, floor: number): boolean {
  return (
    floor < 0 ||
    style === "temple" ||
    style === "keep" ||
    r.kind === "cellar" ||
    r.kind === "storage" ||
    r.kind === "kitchen" ||
    r.kind === "vestibule" ||
    r.kind === "pantry" ||
    r.kind === "crypt" ||
    r.kind === "dungeon" ||
    r.kind === "treasury" ||
    r.kind === "sanctuary" ||
    r.kind === "nave" ||
    r.kind === "narthex" ||
    r.kind === "transept" ||
    r.kind === "armory"
  );
}


export function drawProceduralFloor(
  ctx: CanvasRenderingContext2D,
  r: FloorRoom,
  style: FloorplanStyle,
  floor: number,
  isSciFi: boolean,
) {
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.beginPath();
  ctx.rect(r.x, r.y, r.w, r.h);
  ctx.clip();

  if (style === "station" || isSciFi) {
    ctx.fillStyle = createPixelInteriorTechPattern(ctx, "starship", 32) ?? AP.c138;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (style === "bunker") {
    ctx.fillStyle = createPixelInteriorTechPattern(ctx, "bunker", 32) ?? AP.c143;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (r.isExteriorOpen || r.kind === "courtyard") {
    ctx.fillStyle = createPixelGroundPattern(ctx, "fantasy", 64) ?? AP.c383;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (isStoneFloorRoom(r, style, floor)) {
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", "10-floor-stone", 32) ?? AP.c384;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else {
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", "09-floor-wood", 32) ?? AP.c385;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  }
  ctx.restore();
}


type PixelFurnItem = {
  genre: PixelAtlasGenre;
  slug: string;
  x: number;
  y: number;
  size: number;
  flipX?: boolean;
};


export function drawRoomSymbols(
  ctx: CanvasRenderingContext2D,
  room: FloorRoom,
  setting: WorldSetting = "fantasy",
  seed = "",
  stairs: readonly StairCore[] = [],
  doors: readonly DoorOpening[] = [],
  style: FloorplanStyle = "manor",
) {
  if (room.w < 44 || room.h < 44) return;
  const rng = createTier3Rng(`fp-furn-v2:${seed}:${room.id}:${room.kind}:${setting}:${style}`);
  const wallH = roomNorthWallH(room);
  const floorTop = room.y + wallH;
  const floorH = Math.max(24, room.h - wallH);
  const cx = room.x + room.w * 0.5;
  const cy = floorTop + floorH * 0.5;
  const flip = rng() > 0.5 ? 1 : -1;

  const padX = 16;
  const padBot = 14;
  const clampX = (x: number, sz: number) => {
    const lo = room.x + Math.max(padX, sz * 0.45);
    const hi = room.x + room.w - Math.max(padX, sz * 0.45);
    return lo >= hi ? cx : Math.max(lo, Math.min(hi, x));
  };
  const clampY = (y: number, sz: number) => {
    const lo = floorTop + Math.max(12, sz * 0.44);
    const hi = room.y + room.h - Math.max(padBot, sz * 0.44);
    return lo >= hi ? cy : Math.max(lo, Math.min(hi, y));
  };
  const northY = (sz: number) => clampY(floorTop + sz * 0.48 + 4, sz);
  const southY = (sz: number) => clampY(room.y + room.h - sz * 0.48 - 6, sz);

  const items: PixelFurnItem[] = [];
  const collidesObstacle = (x: number, y: number, sz: number): boolean => {
    const r = sz * 0.42;
    for (const st of stairs) {
      if (x + r > st.x - 6 && x - r < st.x + st.w + 6 && y + r > st.y - 6 && y - r < st.y + st.h + 6) return true;
    }
    for (const d of doors) {
      if (Math.hypot(x - d.x, y - d.y) < r + d.w * 0.55) return true;
    }
    for (const o of items) {
      if (Math.hypot(x - o.x, y - o.y) < (sz + o.size) * 0.46) return true;
    }
    return false;
  };

  const push = (genre: PixelAtlasGenre, slug: string, x: number, y: number, size: number, flipX = false) => {
    const fx = clampX(x, size);
    const fy = clampY(y, size);
    if (!collidesObstacle(fx, fy, size)) items.push({ genre, slug, x: fx, y: fy, size, flipX });
  };

  const isTech = style === "station" || style === "bunker" || setting === "scifi";
  const isModern = setting === "contemporary";

  if (isTech) {
    // SCI-FI STARSHIP & UNDERGROUND BUNKER PROPS (Interiors v3 Sci-Fi Suite)
    if (room.kind === "war_room") {
      push("interiors", "i61-holo-table", cx, cy, 40);
      push("interiors", "i60-bridge-helm", cx, northY(36), 36);
      if (room.w > 110) {
        push("interiors", "i65-server-bank", room.x + 28, northY(30), 30);
        push("interiors", "i65-server-bank", room.x + room.w - 28, northY(30), 30, true);
      }
    } else if (room.kind === "armory" || room.kind === "treasury") {
      push("interiors", "i64-warp-core-int", cx, cy, 44);
      if (room.w > 110) {
        push("interiors", "i66-armory-locker", room.x + 28, northY(32), 32);
        push("interiors", "i66-armory-locker", room.x + room.w - 28, northY(32), 32, true);
      }
    } else if (room.kind === "study") {
      push("interiors", "i69-lab-specimen", cx - 22, northY(32), 32);
      push("interiors", "i61-holo-table", cx + 22, cy + 6, 34);
    } else if (room.kind === "bedroom" || room.kind === "barracks") {
      push("interiors", "i63-cryo-chamber", room.x + 30, northY(34), 34);
      if (room.w > 100) push("interiors", "i68-crew-bunk", room.x + room.w - 30, northY(34), 34, true);
    } else if (room.kind === "storage" || room.kind === "pantry" || room.kind === "cellar") {
      push("interiors", "i67-cargo-bay-stack", room.x + 32, northY(34), 34);
      push("interiors", "i65-server-bank", room.x + room.w - 28, northY(30), 30);
      if (floorH > 90) push("interiors", "i67-cargo-bay-stack", cx, southY(32), 32, true);
    } else {
      push("interiors", "i62-medbay-bed", cx, northY(34), 34);
      if (room.w > 120) {
        push("interiors", "i69-lab-specimen", room.x + 28, southY(30), 30);
        push("interiors", "i65-server-bank", room.x + room.w - 28, southY(30), 30);
      }
    }
  } else if (isModern) {
    // CONTEMPORARY / MODERN INTERIORS (Interiors v3 Modern Suite)
    if (room.kind === "great_hall" || room.kind === "dining" || room.kind === "war_room") {
      push("interiors", "i76-conference-table", cx, cy, 46);
      if (room.w > 110) {
        push("interiors", "i78-potted-monstera", room.x + 24, northY(26), 26);
        push("interiors", "i79-vending-coffee", room.x + room.w - 28, northY(30), 30);
      }
    } else if (room.kind === "common_room") {
      push("interiors", "i72-espresso-bar", room.x + room.w * 0.38, northY(44), 44);
      push("interiors", "i70-modern-sofa", cx + 22, southY(38), 38);
      if (room.w > 120) push("interiors", "i77-arcade-cabinet", room.x + room.w - 26, northY(30), 30);
    } else if (room.kind === "bedroom" || room.kind === "master_suite") {
      const bx = flip > 0 ? room.x + 34 : room.x + room.w - 34;
      const ox = flip > 0 ? room.x + room.w - 30 : room.x + 30;
      push("interiors", "i74-modern-bed", bx, northY(38), 38, flip < 0);
      if (room.w > 88) push("interiors", "i71-office-desk", ox, northY(34), 34, flip > 0);
      if (floorH > 88) push("interiors", "i75-media-console", cx, southY(34), 34);
    } else if (room.kind === "kitchen") {
      push("interiors", "i73-kitchen-island", cx, cy, 42);
      push("interiors", "i79-vending-coffee", room.x + 26, northY(28), 28);
    } else {
      push("interiors", "i70-modern-sofa", cx, cy, 38);
      if (room.w > 100) push("interiors", "i78-potted-monstera", room.x + 24, northY(26), 26);
    }
  } else if (room.kind === "courtyard") {
    push("fantasy", "f22-fountain", cx, cy, 44);
    if (room.w > 110 && floorH > 90) {
      push("fantasy", "44-bush", room.x + 24, floorTop + 24, 24);
      push("fantasy", "44-bush", room.x + room.w - 24, floorTop + 24, 24, true);
      push("fantasy", "44-bush", room.x + 24, room.y + room.h - 24, 24, true);
      push("fantasy", "44-bush", room.x + room.w - 24, room.y + room.h - 24, 24);
    }
  } else if (room.kind === "common_room") {
    push("interiors", "13-tavern-bar", room.x + room.w * 0.36, northY(48), 48);
    push("interiors", "i44-wine-rack", room.x + room.w - 28, northY(34), 34);
    const cols = Math.min(3, Math.max(1, Math.floor((room.w - 40) / 72)));
    const rows = floorH > 135 ? 2 : 1;
    for (let r = 0; r < rows; r++) {
      for (let c = 0; c < cols; c++) {
        const tx = room.x + 36 + ((room.w - 72) * (c + 0.5)) / cols;
        const ty = floorTop + 54 + (rows === 2 ? r * 52 : Math.max(0, (floorH - 74) * 0.5));
        push("interiors", "14-table-chairs", tx, ty, 38, (c + r) % 2 === 1);
      }
    }
  } else if (room.kind === "great_hall" || room.kind === "dining" || room.kind === "war_room") {
    if (room.kind === "war_room") {
      push("interiors", "i47-map-table", cx, cy + 4, 44);
      push("interiors", "i48-armor-stand", room.x + 26, northY(30), 30);
    } else if (room.kind === "great_hall") {
      push("interiors", "i40-banquet-table", cx, cy + 6, 48);
      push("interiors", "i41-royal-throne", cx, northY(36), 36);
    } else {
      push("interiors", "i40-banquet-table", cx, cy + 4, 46);
    }
    if (room.w > 110) {
      push("interiors", "15-bookshelf", room.x + 28, northY(34), 34);
      push("interiors", "i49-grandfather-clock", room.x + room.w - 28, northY(34), 34);
    }
  } else if (room.kind === "bedroom" || room.kind === "master_suite") {
    const bx = flip > 0 ? room.x + 32 : room.x + room.w - 32;
    const ox = flip > 0 ? room.x + room.w - 30 : room.x + 30;
    push("interiors", room.kind === "master_suite" ? "i45-canopy-bed" : "18-inn-bed", bx, northY(38), 38, flip < 0);
    if (room.w > 88) push("interiors", "i46-wardrobe", ox, northY(34), 34, flip > 0);
    if (floorH > 88) push("interiors", "19-treasure-chest", bx, southY(22), 22);
  } else if (room.kind === "kitchen") {
    push("interiors", "i43-kitchen-stove", cx, northY(38), 38);
    push("interiors", "14-table-chairs", cx, southY(34), 34);
    push("interiors", "i44-wine-rack", room.x + 26, northY(30), 30);
  } else if (room.kind === "pantry" || room.kind === "cellar" || room.kind === "storage") {
    push("fantasy", "45-barrel", room.x + 26, northY(24), 24);
    push("fantasy", "46-crate", room.x + room.w - 26, northY(24), 24);
    push("interiors", "19-treasure-chest", cx, southY(24), 24);
  } else if (room.kind === "study" || room.kind === "gallery") {
    push("interiors", "15-bookshelf", cx - 22, northY(34), 34);
    if (room.w > 100) push("interiors", "15-bookshelf", cx + 22, northY(34), 34, true);
    push("interiors", "16-study-desk", cx, cy + 6, 34);
    if (room.w > 110) push("interiors", "20-alchemy-bench", room.x + room.w - 28, southY(34), 34);
  } else if (room.kind === "sanctuary" || room.kind === "nave" || room.kind === "narthex" || room.kind === "transept") {
    push("interiors", "17-stone-hearth", cx, northY(38), 38);
    if (floorH > 95) push("interiors", "14-table-chairs", cx, southY(36), 36);
  } else if (room.kind === "barracks" || room.kind === "armory") {
    push("interiors", "18-inn-bed", room.x + 28, northY(34), 34);
    if (room.w > 95) push("interiors", "18-inn-bed", room.x + room.w - 28, northY(34), 34, true);
    push("fantasy", "46-crate", cx, southY(24), 24);
  } else if (room.kind === "treasury") {
    push("interiors", "19-treasure-chest", cx - 16, cy, 24);
    push("interiors", "19-treasure-chest", cx + 16, cy, 24, true);
  } else {
    push("interiors", "16-study-desk", cx, northY(32), 32);
    push("fantasy", "46-crate", room.x + 24, southY(24), 24);
  }

  items.sort((a, b) => a.y - b.y);
  for (const it of items) {
    drawPixelAtlasSprite(ctx, it.genre, it.slug, it.x, it.y, it.size, 0, Boolean(it.flipX));
  }
}


type AxisWallGroup = {
  coord: number;
  intervals: Array<[number, number]>;
};


function mergeIntervals(raw: ReadonlyArray<readonly [number, number]>): Array<[number, number]> {
  if (raw.length === 0) return [];
  const sorted = [...raw].sort((a, b) => a[0] - b[0]);
  const out: Array<[number, number]> = [[sorted[0][0], sorted[0][1]]];
  for (let i = 1; i < sorted.length; i++) {
    const prev = out[out.length - 1];
    const [a, b] = sorted[i];
    if (a <= prev[1] + 2) {
      prev[1] = Math.max(prev[1], b);
    } else {
      out.push([a, b]);
    }
  }
  return out;
}


function subtractOpenings(
  intervals: ReadonlyArray<readonly [number, number]>,
  openings: ReadonlyArray<readonly [number, number]>,
): Array<[number, number]> {
  let current: Array<[number, number]> = intervals.map(([a, b]) => [a, b]);
  for (const [oa, ob] of openings) {
    const next: Array<[number, number]> = [];
    for (const [a, b] of current) {
      if (ob <= a || oa >= b) {
        next.push([a, b]);
      } else {
        if (oa - a >= 6) next.push([a, oa]);
        if (b - ob >= 6) next.push([ob, b]);
      }
    }
    current = next;
  }
  return current.filter(([a, b]) => b - a >= 6);
}


/**
 * Builds deduplicated 2D raycast wall shadow segments from `layout.rooms`,
 * splitting each wall cleanly around any `layout.doors` opening within 10px
 * so hearth/sconce light stops at solid walls and spills through open doorways.
 */
export function buildWallShadowSegments(
  rooms: readonly FloorRoom[],
  doors: readonly DoorOpening[],
): ShadowSegment2D[] {
  if (rooms.length === 0) return [];
  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  for (const r of rooms) {
    if (r.x < minX) minX = r.x;
    if (r.y < minY) minY = r.y;
    if (r.x + r.w > maxX) maxX = r.x + r.w;
    if (r.y + r.h > maxY) maxY = r.y + r.h;
  }

  const hGroups: AxisWallGroup[] = [];
  const vGroups: AxisWallGroup[] = [];

  const addToGroup = (groups: AxisWallGroup[], coord: number, a: number, b: number) => {
    const existing = groups.find((g) => Math.abs(g.coord - coord) <= 3);
    if (existing) {
      existing.intervals.push([a, b]);
    } else {
      groups.push({ coord, intervals: [[a, b]] });
    }
  };

  for (const r of rooms) {
    addToGroup(hGroups, r.y, r.x, r.x + r.w);
    addToGroup(hGroups, r.y + r.h, r.x, r.x + r.w);
    addToGroup(vGroups, r.x, r.y, r.y + r.h);
    addToGroup(vGroups, r.x + r.w, r.y, r.y + r.h);
  }

  const interiorSegs: Array<{ seg: ShadowSegment2D; len: number }> = [];
  const exteriorSegs: Array<{ seg: ShadowSegment2D; len: number }> = [];

  for (const g of hGroups) {
    const merged = mergeIntervals(g.intervals);
    const doorGaps: Array<[number, number]> = [];
    for (const d of doors) {
      if (d.orientation === "h" && Math.abs(d.y - g.coord) <= 10) {
        const half = d.w * 0.5;
        doorGaps.push([d.x - half, d.x + half]);
      }
    }
    const split = subtractOpenings(merged, doorGaps);
    const isOuter = Math.abs(g.coord - minY) <= 4 || Math.abs(g.coord - maxY) <= 4;
    for (const [x1, x2] of split) {
      const entry = { seg: [x1, g.coord, x2, g.coord] as ShadowSegment2D, len: x2 - x1 };
      if (isOuter) exteriorSegs.push(entry);
      else interiorSegs.push(entry);
    }
  }

  for (const g of vGroups) {
    const merged = mergeIntervals(g.intervals);
    const doorGaps: Array<[number, number]> = [];
    for (const d of doors) {
      if (d.orientation === "v" && Math.abs(d.x - g.coord) <= 10) {
        const half = d.w * 0.5;
        doorGaps.push([d.y - half, d.y + half]);
      }
    }
    const split = subtractOpenings(merged, doorGaps);
    const isOuter = Math.abs(g.coord - minX) <= 4 || Math.abs(g.coord - maxX) <= 4;
    for (const [y1, y2] of split) {
      const entry = { seg: [g.coord, y1, g.coord, y2] as ShadowSegment2D, len: y2 - y1 };
      if (isOuter) exteriorSegs.push(entry);
      else interiorSegs.push(entry);
    }
  }

  // Prioritize interior partition walls first so the 24-segment shader budget always covers room dividers
  interiorSegs.sort((a, b) => b.len - a.len);
  exteriorSegs.sort((a, b) => b.len - a.len);
  return [...interiorSegs, ...exteriorSegs].map((e) => e.seg);
}


export function drawStair(ctx: CanvasRenderingContext2D, st: StairCore, isSciFi: boolean) {
  ctx.save();
  l4ContactShadow(ctx, st.x + st.w * 0.5, st.y + st.h * 0.5 + 3, st.w * 0.54, st.h * 0.52, 0.36);

  if (st.spiral) {
    const cx = st.x + st.w * 0.5;
    const cy = st.y + st.h * 0.5;
    const r = Math.min(st.w, st.h) * 0.5;
    // Recessed circular stone/metal spiral stair well
    const rg = ctx.createRadialGradient(cx, cy, 3, cx, cy, r);
    rg.addColorStop(0, isSciFi ? AP.c386 : AP.c387);
    rg.addColorStop(1, isSciFi ? AP.c388 : AP.c389);
    ctx.fillStyle = rg;
    ctx.strokeStyle = isSciFi ? AP.c390 : AP.c324;
    ctx.lineWidth = 1.6;
    dot(ctx, cx, cy, r);
    ctx.stroke();

    // Radial shaded stair treads
    for (let i = 0; i < 12; i++) {
      const a0 = (i / 12) * Math.PI * 2;
      const a1 = ((i + 1) / 12) * Math.PI * 2;
      const shade = 0.72 + (i / 12) * 0.32;
      ctx.fillStyle = isSciFi
        ? `rgba(${Math.round(88 * shade)}, ${Math.round(108 * shade)}, ${Math.round(128 * shade)}, 0.85)`
        : `rgba(${Math.round(142 * shade)}, ${Math.round(124 * shade)}, ${Math.round(104 * shade)}, 0.9)`;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.arc(cx, cy, r - 1.5, a0, a1);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = "rgba(18, 14, 10, 0.58)";
      ctx.lineWidth = 1;
      ctx.stroke();
    }
    // Central newel post
    ctx.fillStyle = isSciFi ? AP.c391 : AP.c392;
    ctx.strokeStyle = AP.c393;
    ctx.lineWidth = 1.2;
    dot(ctx, cx, cy, 4.5);
    ctx.stroke();
  } else {
    // Warm 3/4 oak timber (or ribbed steel) straight staircase with side stringers & shaded depth treads
    ctx.fillStyle = isSciFi ? AP.c394 : AP.c395;
    ctx.strokeStyle = isSciFi ? AP.c396 : AP.c397;
    ctx.lineWidth = 1.5;
    ctx.fillRect(st.x, st.y, st.w, st.h);
    ctx.strokeRect(st.x, st.y, st.w, st.h);

    const steps = Math.max(5, Math.floor(st.h / 6.5));
    const stepH = st.h / steps;
    for (let i = 0; i < steps; i++) {
      const sy = st.y + i * stepH;
      const depth = i / (steps - 1); // darker at bottom, sunlit at top
      ctx.fillStyle = isSciFi
        ? `rgb(${Math.round(48 + depth * 42)}, ${Math.round(62 + depth * 48)}, ${Math.round(78 + depth * 52)})`
        : `rgb(${Math.round(86 + depth * 52)}, ${Math.round(58 + depth * 38)}, ${Math.round(36 + depth * 24)})`;
      ctx.fillRect(st.x + 3.5, sy + 0.6, st.w - 7, stepH - 1.2);
      // Crisp tread nosing highlight + riser shadow
      ctx.fillStyle = isSciFi ? "rgba(160, 200, 230, 0.22)" : "rgba(232, 194, 142, 0.24)";
      ctx.fillRect(st.x + 3.5, sy + 0.6, st.w - 7, 1.1);
      ctx.fillStyle = "rgba(12, 8, 5, 0.48)";
      ctx.fillRect(st.x + 3.5, sy + stepH - 1.2, st.w - 7, 1.2);
    }
    // Side handrails / stringers
    ctx.fillStyle = isSciFi ? AP.c379 : AP.c398;
    ctx.fillRect(st.x, st.y, 3.5, st.h);
    ctx.fillRect(st.x + st.w - 3.5, st.y, 3.5, st.h);
  }
  ctx.restore();
}


export function drawDoor(ctx: CanvasRenderingContext2D, d: DoorOpening, isSciFi: boolean) {
  ctx.save();
  const half = d.w * 0.5;
  // Recessed continuous 3/4 doorway threshold cutting cleanly through wall cap (matching Level 4 Tavern mockup!)
  const threshFill = isSciFi ? AP.c399 : AP.c067;
  const jambFill = isSciFi ? AP.c400 : AP.c401;

  if (d.orientation === "h") {
    // Exterior timber/stone entry stoop for main entry door
    if (d.isMainEntry) {
      ctx.fillStyle = "rgba(6, 4, 3, 0.5)";
      ctx.fillRect(d.x - half - 4, d.y + 4, d.w + 8, 16);
      ctx.fillStyle = isSciFi ? AP.c402 : AP.c403;
      ctx.strokeStyle = jambFill;
      ctx.lineWidth = 1.4;
      ctx.fillRect(d.x - half - 3, d.y + 2, d.w + 6, 15);
      ctx.strokeRect(d.x - half - 3, d.y + 2, d.w + 6, 15);
      ctx.strokeStyle = "rgba(22, 14, 8, 0.45)";
      ctx.lineWidth = 1;
      for (let x = d.x - half + 4; x < d.x + half; x += 7) {
        ctx.beginPath();
        ctx.moveTo(x, d.y + 2);
        ctx.lineTo(x, d.y + 17);
        ctx.stroke();
      }
    }
    ctx.fillStyle = threshFill;
    ctx.fillRect(d.x - half, d.y - 6, d.w, 12);
    // Plank lines across threshold
    ctx.strokeStyle = "rgba(20, 12, 6, 0.42)";
    ctx.lineWidth = 1;
    for (let x = d.x - half + 6; x < d.x + half; x += 6) {
      ctx.beginPath();
      ctx.moveTo(x, d.y - 6);
      ctx.lineTo(x, d.y + 6);
      ctx.stroke();
    }
    // Crisp timber/metal door jambs
    ctx.fillStyle = jambFill;
    ctx.fillRect(d.x - half - 3, d.y - 6, 3.5, 12);
    ctx.fillRect(d.x + half - 0.5, d.y - 6, 3.5, 12);
  } else {
    ctx.fillStyle = threshFill;
    ctx.fillRect(d.x - 6, d.y - half, 12, d.w);
    ctx.strokeStyle = "rgba(20, 12, 6, 0.42)";
    ctx.lineWidth = 1;
    for (let y = d.y - half + 6; y < d.y + half; y += 6) {
      ctx.beginPath();
      ctx.moveTo(d.x - 6, y);
      ctx.lineTo(d.x + 6, y);
      ctx.stroke();
    }
    ctx.fillStyle = jambFill;
    ctx.fillRect(d.x - 6, d.y - half - 3, 12, 3.5);
    ctx.fillRect(d.x - 6, d.y + half - 0.5, 12, 3.5);
  }

  if (d.isBars) {
    // Iron dungeon cell bars
    ctx.strokeStyle = "rgb(198 194 188)";
    ctx.lineWidth = 1.6;
    for (let offset = -half + 3; offset <= half - 3; offset += 5) {
      ctx.beginPath();
      if (d.orientation === "h") {
        ctx.moveTo(d.x + offset, d.y - 4);
        ctx.lineTo(d.x + offset, d.y + 4);
      } else {
        ctx.moveTo(d.x - 4, d.y + offset);
        ctx.lineTo(d.x + 4, d.y + offset);
      }
      ctx.stroke();
    }
  }
  ctx.restore();
}

export { renderFloorplan } from "./renderFloorplanRooms";
