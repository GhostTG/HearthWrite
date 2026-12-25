import { dot, H, layer, W, type Scene } from "./engine";
import { simulateFloorplan, type DoorOpening, type FloorplanStyle, type FloorRoom, type StairCore, type WindowOpening } from "./floorplanSim";
import { drawMapVignette } from "./atlas2dCraft";
import { drawLevel4Atmosphere } from "./atlasLevel4Compositor";
import { applyLightingPass2D, type PointLight2D } from "./atlasLighting2d";
import { applyWebGL2LightingPass, type ShadowSegment2D, type WebGL2PointLight } from "./atlasWebGL2Lighting";
import { lightingMoodOf, settingProfileOf, worldSettingOf, type WorldSetting } from "./mapModel";
import {
  createPixelAtlasPattern,
  createPixelGroundPattern,
  createPixelInteriorTechPattern,
  drawPixelAtlasSprite,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import { l4ContactShadow, l4Cylinder34, l4GlowBloom } from "./tier3Assets/level4Primitives";
import { createTier3Rng, drawAtlasDegreeFrame } from "./tier3Cartography";

const NORTH_WALL_H = 30;

function roomNorthWallH(r: FloorRoom): number {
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
function drawArchitecturalNorthWall(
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
    pg.addColorStop(0, "#7c6248");
    pg.addColorStop(1, "#6b523b");
    ctx.fillStyle = pg;
    ctx.fillRect(r.x, r.y, r.w, upperH);

    // Lower vertical timber wainscoting
    const wg = ctx.createLinearGradient(0, r.y + upperH, 0, r.y + wh);
    wg.addColorStop(0, "#5e402a");
    wg.addColorStop(1, "#442c1c");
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
    ctx.fillStyle = "#3f281a";
    for (let x = r.x + 42; x < r.x + r.w - 20; x += 52) {
      ctx.fillRect(x, r.y, 5, upperH);
    }
    // Horizontal chair rail separating plaster & wainscoting
    ctx.fillStyle = "#382316";
    ctx.fillRect(r.x, r.y + upperH - 1.5, r.w, 3.2);
    ctx.fillStyle = "rgba(204, 162, 114, 0.25)";
    ctx.fillRect(r.x, r.y + upperH - 2, r.w, 1);
  } else if (material === "stone") {
    // Coursed running-bond ashlar stone masonry wall
    const sg = ctx.createLinearGradient(0, r.y, 0, r.y + wh);
    sg.addColorStop(0, "#686259");
    sg.addColorStop(1, "#4a453e");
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
    bg.addColorStop(0, "#3a4858");
    bg.addColorStop(1, "#232d38");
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
    ctx.fillStyle = material === "scifi" ? "#1c2632" : "#261810";
    ctx.fillRect(sx - 2, sy, 4, 7);
    ctx.fillStyle = material === "scifi" ? "#8cf4ff" : "#ffe292";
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

function isStoneFloorRoom(r: FloorRoom, style: FloorplanStyle, floor: number): boolean {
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

function drawProceduralFloor(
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
    ctx.fillStyle = createPixelInteriorTechPattern(ctx, "starship", 32) ?? "#2f3b47";
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (style === "bunker") {
    ctx.fillStyle = createPixelInteriorTechPattern(ctx, "bunker", 32) ?? "#484d52";
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (r.isExteriorOpen || r.kind === "courtyard") {
    ctx.fillStyle = createPixelGroundPattern(ctx, "fantasy", 64) ?? "#4c643c";
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (isStoneFloorRoom(r, style, floor)) {
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", "10-floor-stone", 32) ?? "#7a7266";
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else {
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", "09-floor-wood", 32) ?? "#845d3c";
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

function drawRoomSymbols(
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
function buildWallShadowSegments(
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

function drawStair(ctx: CanvasRenderingContext2D, st: StairCore, isSciFi: boolean) {
  ctx.save();
  l4ContactShadow(ctx, st.x + st.w * 0.5, st.y + st.h * 0.5 + 3, st.w * 0.54, st.h * 0.52, 0.36);

  if (st.spiral) {
    const cx = st.x + st.w * 0.5;
    const cy = st.y + st.h * 0.5;
    const r = Math.min(st.w, st.h) * 0.5;
    // Recessed circular stone/metal spiral stair well
    const rg = ctx.createRadialGradient(cx, cy, 3, cx, cy, r);
    rg.addColorStop(0, isSciFi ? "#1a2430" : "#2e241c");
    rg.addColorStop(1, isSciFi ? "#4a5a6c" : "#827466");
    ctx.fillStyle = rg;
    ctx.strokeStyle = isSciFi ? "#10161e" : "#1c140e";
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
    ctx.fillStyle = isSciFi ? "#303c4a" : "#4a3828";
    ctx.strokeStyle = "#140e0a";
    ctx.lineWidth = 1.2;
    dot(ctx, cx, cy, 4.5);
    ctx.stroke();
  } else {
    // Warm 3/4 oak timber (or ribbed steel) straight staircase with side stringers & shaded depth treads
    ctx.fillStyle = isSciFi ? "#283442" : "#5e4028";
    ctx.strokeStyle = isSciFi ? "#0e141c" : "#1e120a";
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
    ctx.fillStyle = isSciFi ? "#1c2632" : "#3a2416";
    ctx.fillRect(st.x, st.y, 3.5, st.h);
    ctx.fillRect(st.x + st.w - 3.5, st.y, 3.5, st.h);
  }
  ctx.restore();
}

function drawDoor(ctx: CanvasRenderingContext2D, d: DoorOpening, isSciFi: boolean) {
  ctx.save();
  const half = d.w * 0.5;
  // Recessed continuous 3/4 doorway threshold cutting cleanly through wall cap (matching Level 4 Tavern mockup!)
  const threshFill = isSciFi ? "#364454" : "#7c5838";
  const jambFill = isSciFi ? "#1a222c" : "#2e1c12";

  if (d.orientation === "h") {
    // Exterior timber/stone entry stoop for main entry door
    if (d.isMainEntry) {
      ctx.fillStyle = "rgba(6, 4, 3, 0.5)";
      ctx.fillRect(d.x - half - 4, d.y + 4, d.w + 8, 16);
      ctx.fillStyle = isSciFi ? "#2b3746" : "#6c4d32";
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

function drawWindow(
  ctx: CanvasRenderingContext2D,
  win: WindowOpening,
  rooms: readonly FloorRoom[],
  isSciFi: boolean,
  withShaft: boolean,
) {
  ctx.save();
  const half = win.w * 0.5;
  // Check if this window sits on a room's North exterior wall -> draw recessed 3/4 mullioned window + slanted light shaft!
  const northRoom =
    win.orientation === "h"
      ? rooms.find((r) => Math.abs(r.y - win.y) < 4 && win.x >= r.x + 12 && win.x <= r.x + r.w - 12)
      : undefined;

  if (northRoom && roomNorthWallH(northRoom) >= 20) {
    const wh = roomNorthWallH(northRoom);
    const wy = northRoom.y + 5;
    const h = Math.min(14, Math.round(wh * 0.48));
    // Dark recessed frame + moonlight/daylight mullioned panes
    ctx.fillStyle = isSciFi ? "#1a2836" : "#2b1b12";
    ctx.fillRect(win.x - half - 2, wy - 2, win.w + 4, h + 4);
    const wg = ctx.createLinearGradient(0, wy, 0, wy + h);
    wg.addColorStop(0, isSciFi ? "#6ce2ff" : "#8db4dc");
    wg.addColorStop(1, isSciFi ? "#3088b8" : "#5e80a8");
    ctx.fillStyle = wg;
    ctx.fillRect(win.x - half, wy, win.w, h);
    // Mullion crossbars
    ctx.strokeStyle = isSciFi ? "#182430" : "#3a2518";
    ctx.lineWidth = 1.4;
    ctx.beginPath();
    ctx.moveTo(win.x, wy);
    ctx.lineTo(win.x, wy + h);
    ctx.moveTo(win.x - half, wy + h * 0.5);
    ctx.lineTo(win.x + half, wy + h * 0.5);
    ctx.stroke();

    // Soft slanted volumetric moonlight shaft falling diagonally onto the interior floor!
    if (withShaft) {
      const shaftLen = Math.min(115, northRoom.h - wh - 12);
      if (shaftLen > 24) {
        const sg = ctx.createLinearGradient(win.x, wy + h, win.x + 34, wy + h + shaftLen);
        sg.addColorStop(0, isSciFi ? "rgba(116, 232, 255, 0.24)" : "rgba(168, 206, 248, 0.24)");
        sg.addColorStop(1, "rgba(168, 206, 248, 0)");
        ctx.fillStyle = sg;
        ctx.beginPath();
        ctx.moveTo(win.x - half, wy + h);
        ctx.lineTo(win.x + half, wy + h);
        ctx.lineTo(win.x + half + 36, wy + h + shaftLen);
        ctx.lineTo(win.x - half + 20, wy + h + shaftLen);
        ctx.closePath();
        ctx.fill();
      }
    }
    ctx.restore();
    return;
  }

  // Side/South wall window sill inset cleanly into the wall cap
  ctx.fillStyle = isSciFi ? "#58d4f4" : "#89acd0";
  ctx.strokeStyle = isSciFi ? "#121b26" : "#261810";
  ctx.lineWidth = 1.2;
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
  const { ctx, seed, style, floor = 0, preview } = scene;
  const fpStyle = (style || "manor") as FloorplanStyle;
  const profile = settingProfileOf(scene.setting);
  const mood = lightingMoodOf(scene.lighting || "dusk");
  const isSciFi = fpStyle === "bunker" || fpStyle === "station" || scene.setting === "scifi";
  const layout = simulateFloorplan(seed, fpStyle, floor);

  layer(scene, "terrain", () => {
    // Rich dark cutaway architectural background (zero busy grid lines; clean Level 4 framing!)
    ctx.fillStyle = isSciFi ? "#070a10" : "#0b0908";
    ctx.fillRect(0, 0, W, H);

    // Soft grounded drop shadow beneath building footprint
    ctx.save();
    ctx.fillStyle = "rgba(0, 0, 0, 0.72)";
    for (const r of layout.rooms) {
      ctx.fillRect(r.x + 10, r.y + 12, r.w, r.h);
    }
    for (const t of layout.turrets) {
      dot(ctx, t.x + 8, t.y + 10, t.r + 3);
    }
    ctx.restore();

    // Render all interior architecture + WebGL2 raycast lighting onto an offscreen canvas
    // so we can composite STRICTLY CLIPPED to the building silhouette -> ZERO exterior glow bleed!
    const offscreen = !preview && typeof document !== "undefined" ? document.createElement("canvas") : null;
    if (offscreen) {
      offscreen.width = W;
      offscreen.height = H;
    }
    const iCtx = offscreen?.getContext("2d") ?? ctx;

    // 1. Level 4 procedural room floors + rich 3/4 North wall elevations + sconces + furnishings
    const settingKey = worldSettingOf(scene.setting);
    const sconceLights: Array<{ x: number; y: number }> = [];
    for (const r of layout.rooms) {
      drawProceduralFloor(iCtx, r, fpStyle, layout.floor, isSciFi);

      if (!preview) {
        if (!r.isExteriorOpen && r.kind !== "courtyard") {
          const isStoneRoom = isStoneFloorRoom(r, fpStyle, layout.floor);
          const sXs: number[] = [];
          if (r.w >= 100) {
            sXs.push(r.x + Math.round(r.w * 0.22));
            if (r.w >= 210) sXs.push(r.x + Math.round(r.w * 0.54));
          }
          drawArchitecturalNorthWall(iCtx, r, isSciFi ? "scifi" : isStoneRoom ? "stone" : "wood", sXs);
          const sy = r.y + Math.round(roomNorthWallH(r) * 0.5);
          for (const sx of sXs) sconceLights.push({ x: sx, y: sy + 8 });
        }
        drawRoomSymbols(iCtx, r, settingKey, seed, layout.stairs, layout.doors, fpStyle);
      }
    }

    // 2 & 3. Crisp dark-inked 3/4 cutaway exterior & partition wall caps
    iCtx.save();
    iCtx.lineJoin = "miter";
    iCtx.miterLimit = 3;
    const capOuter = isSciFi ? "#0c1118" : "#120c09";
    const capInner = isSciFi ? "#384656" : "#3a271c";
    const capHighlight = isSciFi ? "#5a6e86" : "#664a38";

    iCtx.strokeStyle = capOuter;
    iCtx.lineWidth = 10;
    for (const r of layout.rooms) iCtx.strokeRect(r.x, r.y, r.w, r.h);

    iCtx.strokeStyle = capInner;
    iCtx.lineWidth = 6.2;
    for (const r of layout.rooms) iCtx.strokeRect(r.x, r.y, r.w, r.h);

    iCtx.strokeStyle = capHighlight;
    iCtx.lineWidth = 1.3;
    for (const r of layout.rooms) iCtx.strokeRect(r.x - 1, r.y - 1, r.w, r.h);
    iCtx.restore();

    // 4. Corner turrets (Keep / Fortress) with matching 3/4 cutaway wall caps
    for (const t of layout.turrets) {
      iCtx.fillStyle = isSciFi ? "#283240" : "#443a32";
      dot(iCtx, t.x, t.y, t.r);
      iCtx.strokeStyle = capOuter;
      iCtx.lineWidth = 9;
      iCtx.stroke();
      iCtx.strokeStyle = capInner;
      iCtx.lineWidth = 5.4;
      iCtx.stroke();
      iCtx.strokeStyle = capHighlight;
      iCtx.lineWidth = 1.3;
      iCtx.stroke();
    }

    // 5. Interior structural columns / pillars (Level 4 3/4 cylinders)
    for (const pil of layout.pillars) {
      if (isSciFi) {
        l4Cylinder34(
          iCtx,
          pil.x,
          pil.y,
          pil.r,
          Math.max(8, pil.r * 1.4),
          ["#2d3846", "#64768c", "#3a485a"],
          "#788ca4",
          "#48586c",
          [0.24, 0.76],
          "#1c242e",
          "#0f151d",
        );
      } else {
        l4Cylinder34(
          iCtx,
          pil.x,
          pil.y,
          pil.r,
          Math.max(8, pil.r * 1.4),
          ["#4c443c", "#a49888", "#685e54"],
          "#bfb4a4",
          "#8c8174",
          [0.18, 0.84],
          "#38312a",
          "#18110c",
        );
      }
    }

    // 6. Authoritative North-Wall Cast-Iron Hearths with Stovepipe & Glowing Firebox (matching Level 4 Tavern!)
    for (const h of layout.hearths) {
      const hcx = h.x + h.w * 0.5;
      const hcy = h.y + h.h * 0.5;
      iCtx.save();
      // Stone hearth slab under stove
      l4ContactShadow(iCtx, hcx, hcy + 6, h.w * 0.72, h.h * 0.55, 0.42);
      iCtx.fillStyle = "#544c44";
      iCtx.strokeStyle = "#1c1612";
      iCtx.lineWidth = 1.1;
      iCtx.fillRect(h.x - 5, h.y + 2, h.w + 10, h.h + 4);
      iCtx.strokeRect(h.x - 5, h.y + 2, h.w + 10, h.h + 4);

      // Cast-iron stove body
      iCtx.fillStyle = "#333840";
      iCtx.strokeStyle = "#111318";
      iCtx.lineWidth = 1.4;
      iCtx.fillRect(h.x, h.y, h.w, h.h);
      iCtx.strokeRect(h.x, h.y, h.w, h.h);

      // Vertical stovepipe rising cleanly up the 3/4 north wall (capped strictly inside wall top!)
      const pg = iCtx.createLinearGradient(hcx - 4.5, 0, hcx + 4.5, 0);
      pg.addColorStop(0, "#1c2026");
      pg.addColorStop(0.45, "#5a626e");
      pg.addColorStop(1, "#1a1e24");
      iCtx.fillStyle = pg;
      iCtx.fillRect(hcx - 4.5, h.y - 22, 9, 24);
      iCtx.strokeRect(hcx - 4.5, h.y - 22, 9, 24);

      // Recessed glowing firebox
      const fx = h.x + 5;
      const fy = h.y + 6;
      const fw = Math.max(8, h.w - 10);
      const fh = Math.max(8, h.h - 10);
      iCtx.fillStyle = "#1e0e08";
      iCtx.fillRect(fx, fy, fw, fh);
      iCtx.fillStyle = "#d95618";
      iCtx.fillRect(fx + 1.5, fy + 1.5, fw - 3, fh - 3);
      iCtx.fillStyle = "#ffd66b";
      iCtx.beginPath();
      iCtx.ellipse(hcx, fy + fh * 0.52, fw * 0.36, fh * 0.34, 0, 0, Math.PI * 2);
      iCtx.fill();
      iCtx.restore();

      if (!preview) {
        l4GlowBloom(
          iCtx,
          hcx,
          hcy + 4,
          Math.max(h.w, h.h) * 1.45,
          "rgba(255, 220, 128, 0.44)",
          "rgba(255, 132, 42, 0.22)",
          "rgba(255, 72, 14, 0)",
        );
      }
    }

    // 7. Aligned stairwells
    for (const st of layout.stairs) {
      drawStair(iCtx, st, isSciFi);
    }

    // 8. Recessed 3/4 Doorway Thresholds & Mullioned North Windows (skipping any window right behind a hearth!)
    for (const d of layout.doors) drawDoor(iCtx, d, isSciFi);
    for (const win of layout.windows) {
      const collidesHearth = layout.hearths.some(
        (h) => win.orientation === "h" && Math.abs(win.x - (h.x + h.w * 0.5)) < 36 && Math.abs(win.y - (h.y - 30)) < 16,
      );
      if (!collidesHearth) drawWindow(iCtx, win, layout.rooms, isSciFi, !preview);
    }

    // 9. WebGL2 2D Raycast Wall Shadows & Lighting STRICTLY CONTAINED inside the Building Silhouette!
    if (!preview) {
      const lights: PointLight2D[] = [];
      const glLights: WebGL2PointLight[] = [];

      // Hearths -> warm glowing ember lights
      for (const h of layout.hearths) {
        const hx = h.x + h.w * 0.5;
        const hy = h.y + h.h * 0.5 + 4;
        lights.push({
          x: hx,
          y: hy,
          radius: 165,
          color: isSciFi ? [118, 224, 248] : profile.lightColor,
          intensity: 0.95,
        });
        glLights.push({
          x: hx,
          y: hy + 8,
          z: 42,
          radius: 175,
          color: isSciFi ? [0.26, 0.86, 1.0] : [1.0, 0.54, 0.18],
          intensity: 0.92,
        });
      }

      // Warm wall sconces on 3/4 north walls
      for (const sc of sconceLights.slice(0, 6)) {
        lights.push({
          x: sc.x,
          y: sc.y,
          radius: 105,
          color: isSciFi ? [118, 224, 248] : [255, 188, 92],
          intensity: 0.65,
        });
        glLights.push({
          x: sc.x,
          y: sc.y,
          z: 42,
          radius: 135,
          color: isSciFi ? [0.32, 0.88, 1.0] : [1.0, 0.68, 0.28],
          intensity: 0.78,
        });
      }

      // Center table / room ambient fill in each interior room
      const interiorRooms = layout.rooms
        .filter((r) => !r.isExteriorOpen && r.kind !== "courtyard")
        .sort((a, b) => b.w * b.h - a.w * a.h);
      for (const r of interiorRooms) {
        if (glLights.length >= 12) break;
        const rx = r.x + r.w * 0.5;
        const ry = r.y + r.h * 0.56;
        const rad = Math.max(105, Math.min(185, Math.hypot(r.w, r.h) * 0.58));
        glLights.push({
          x: rx,
          y: ry,
          z: 56,
          radius: rad * 1.15,
          color: isSciFi ? [0.28, 0.84, 1.0] : [1.0, 0.66, 0.32],
          intensity: mood === "day" ? 0.5 : 0.82,
        });
      }

      // Bake author-placed floorplan ops BEFORE WebGL2 raycast lighting & atmosphere
      // so placed rooms, walls & furniture match the generated interior's exact lighting!
      if (scene.sculptOps?.length) {
        renderBuilderOps2D(iCtx, "floorplan", scene.sculptOps, null, {
          sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
        });
      }

      const shadowSegments = buildWallShadowSegments(layout.rooms, layout.doors);
      const usedWebGL2 = applyWebGL2LightingPass(iCtx, W, H, {
        mood,
        lights: glLights,
        shadowSegments,
        shadowFloor: 0.18,
      });
      if (!usedWebGL2 && mood !== "day") {
        applyLightingPass2D(iCtx, W, H, mood, lights);
      }

      // Atmospheric floating dust motes strictly inside the lit interior rooms (never in exterior void!)
      drawLevel4Atmosphere(iCtx, W, H, mood, lights, seed, isSciFi ? "cyan" : "warm");

      // Composite lit interior STRICTLY CLIPPED to building rooms + wall cap + main entry stoop!
      // Guarantees ZERO light bleed into the dark cutaway exterior void!
      if (offscreen) {
        ctx.save();
        ctx.beginPath();
        for (const r of layout.rooms) {
          ctx.rect(r.x - 6, r.y - 6, r.w + 12, r.h + 12);
        }
        // Include author-placed rooms/assets in the clip silhouette so custom extensions render cleanly
        if (scene.sculptOps?.length) {
          for (const op of scene.sculptOps) {
            if (op.k === "blank" || op.k === "clear_zone") continue;
            if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
              ctx.rect(op.x * W - op.w * W * 0.5 - 8, op.y * H - op.h * H * 0.5 - 8, op.w * W + 16, op.h * H + 16);
            } else {
              const rad = Math.max(24, op.r * W * 1.4);
              ctx.rect(op.x * W - rad, op.y * H - rad, rad * 2, rad * 2);
            }
          }
        }
        for (const t of layout.turrets) {
          ctx.moveTo(t.x + t.r + 6, t.y);
          ctx.arc(t.x, t.y, t.r + 6, 0, Math.PI * 2);
        }
        for (const d of layout.doors) {
          if (d.isMainEntry && d.orientation === "h") {
            ctx.rect(d.x - d.w * 0.5 - 5, d.y - 6, d.w + 10, 26);
          }
        }
        ctx.clip();
        ctx.drawImage(offscreen, 0, 0);
        ctx.restore();
      }

      drawAtlasDegreeFrame(ctx, W, H);
      drawMapVignette(ctx, W, H, 0.2);
    }
  });
}
