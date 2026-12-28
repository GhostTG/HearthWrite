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
  setting: WorldSetting = "fantasy",
) {
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.beginPath();
  ctx.rect(r.x, r.y, r.w, r.h);
  ctx.clip();

  if (style === "station" || isSciFi) {
    ctx.fillStyle =
      createPixelAtlasPattern(ctx, "interiors", "i24-floor-metal-deck", 32) ??
      createPixelInteriorTechPattern(ctx, "starship", 32) ??
      AP.c138;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (style === "bunker" || setting === "post_apoc") {
    ctx.fillStyle = createPixelInteriorTechPattern(ctx, "bunker", 32) ?? AP.c143;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (r.isExteriorOpen || r.kind === "courtyard") {
    ctx.fillStyle = createPixelGroundPattern(ctx, setting === "historical" ? "historical" : setting === "contemporary" ? "contemporary" : "fantasy", 64) ?? AP.c383;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (setting === "contemporary") {
    const slug =
      r.kind === "kitchen" || r.kind === "vestibule" || r.kind === "hallway"
        ? "i21-floor-checker"
        : r.kind === "bedroom" || r.kind === "master_suite" || r.kind === "study" || r.kind === "gallery"
          ? "i23-floor-carpet-teal"
          : "i25-floor-modern-tile";
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", slug, 32) ?? AP.c385;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (setting === "historical") {
    const slug =
      r.kind === "vestibule" || r.kind === "hallway" || r.kind === "kitchen"
        ? "i21-floor-checker"
        : r.kind === "master_suite" || r.kind === "great_hall" || r.kind === "dining" || r.kind === "study" || r.kind === "gallery"
          ? "i22-floor-carpet-red"
          : isStoneFloorRoom(r, style, floor)
            ? "10-floor-stone"
            : "09-floor-wood";
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", slug, 32) ?? AP.c385;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (isStoneFloorRoom(r, style, floor)) {
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", "10-floor-stone", 32) ?? AP.c384;
    ctx.fillRect(r.x, r.y, r.w, r.h);
  } else if (r.kind === "master_suite" || r.kind === "great_hall" || r.kind === "gallery") {
    ctx.fillStyle = createPixelAtlasPattern(ctx, "interiors", "i22-floor-carpet-red", 32) ?? AP.c385;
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
    const r = sz * 0.38;
    for (const st of stairs) {
      if (x + r > st.x - 4 && x - r < st.x + st.w + 4 && y + r > st.y - 4 && y - r < st.y + st.h + 4) return true;
    }
    for (const d of doors) {
      if (Math.hypot(x - d.x, y - d.y) < r + d.w * 0.40) return true;
    }
    for (const o of items) {
      if (Math.hypot(x - o.x, y - o.y) < (sz + o.size) * 0.39) return true;
    }
    return false;
  };

  const fitSize = (sz: number) => Math.max(22, Math.min(sz, Math.floor(Math.min(room.w - 16, floorH - 12) * 0.65)));

  // Try the preferred position first; if blocked by a door/stair/neighbor, nudge cleanly to the nearest open spot
  const NUDGE_OFFSETS: ReadonlyArray<readonly [number, number]> = [
    [0, 0],
    [-26, 0],
    [26, 0],
    [0, 22],
    [0, -22],
    [-26, 22],
    [26, 22],
    [-26, -22],
    [26, -22],
    [-52, 0],
    [52, 0],
    [0, 44],
    [0, -44],
    [-52, 36],
    [52, 36],
  ];

  const push = (genre: PixelAtlasGenre, slug: string, x: number, y: number, size: number, flipX = false): boolean => {
    const sz = fitSize(size);
    for (const [ox, oy] of NUDGE_OFFSETS) {
      const fx = clampX(x + ox, sz);
      const fy = clampY(y + oy, sz);
      if (!collidesObstacle(fx, fy, sz)) {
        items.push({ genre, slug, x: fx, y: fy, size: sz, flipX });
        return true;
      }
    }
    return false;
  };

  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length) % arr.length];

  const isTech = style === "station" || setting === "scifi";
  const isPostApoc = setting === "post_apoc" || (style === "bunker" && !isTech);
  const isModern = setting === "contemporary" && !isTech && !isPostApoc;
  const isHistorical = setting === "historical" && !isTech && !isPostApoc;

  if (isTech) {
    // SCI-FI STARSHIP & STATION INTERIORS (v4.5 Crisp Studio Suite: i116-i127 primary)
    if (room.kind === "war_room") {
      push("interiors", "i127-nav-starmap-projector", cx, cy, 44);
      push("interiors", "i117-tactical-command-console", cx, northY(38), 38);
      if (room.w > 110) {
        push("interiors", "i118-quantum-server-core", room.x + 28, northY(34), 34);
        push("interiors", "i121-airlock-bulkhead-door", room.x + room.w - 28, northY(32), 32, true);
      }
    } else if (room.kind === "armory" || room.kind === "treasury") {
      push("interiors", "i125-fusion-power-conduit", cx, cy, 44);
      if (room.w > 110) {
        push("interiors", "i126-weapon-mod-bench", room.x + 30, northY(36), 36);
        push("interiors", "i121-airlock-bulkhead-door", room.x + room.w - 28, northY(34), 34, true);
      }
    } else if (room.kind === "study" || room.kind === "gallery") {
      push("interiors", "i120-fabricator-replicator", cx - 22, northY(36), 36);
      push("interiors", "i127-nav-starmap-projector", cx + 22, cy + 6, 38);
      if (room.w > 115) push("interiors", "i118-quantum-server-core", room.x + room.w - 28, northY(34), 34);
    } else if (room.kind === "bedroom" || room.kind === "master_suite" || room.kind === "barracks") {
      push("interiors", "i116-stasis-pod-open", room.x + 30, northY(38), 38);
      if (room.w > 100) push("interiors", "i122-droid-charging-dock", room.x + room.w - 30, northY(36), 36, true);
      if (floorH > 92) push("interiors", "i123-bio-scanner-bed", cx, southY(34), 34);
    } else if (room.kind === "common_room" || room.kind === "dining" || room.kind === "great_hall") {
      push("interiors", "i124-mess-hall-booth", cx, cy, 44);
      push("interiors", "i119-hydroponic-grow-bay", room.x + 28, northY(36), 36);
      if (room.w > 115) push("interiors", "i120-fabricator-replicator", room.x + room.w - 28, northY(36), 36, true);
    } else if (room.kind === "kitchen") {
      push("interiors", "i120-fabricator-replicator", cx, northY(38), 38);
      push("interiors", "i119-hydroponic-grow-bay", room.x + 28, southY(34), 34);
      if (room.w > 110) push("interiors", "i124-mess-hall-booth", room.x + room.w - 30, southY(36), 36);
    } else if (room.kind === "storage" || room.kind === "pantry" || room.kind === "cellar") {
      push("interiors", "i125-fusion-power-conduit", room.x + 32, northY(36), 36);
      push("interiors", "i118-quantum-server-core", room.x + room.w - 28, northY(34), 34);
      if (floorH > 90) push("interiors", "i122-droid-charging-dock", cx, southY(34), 34, true);
    } else {
      push("interiors", "i123-bio-scanner-bed", cx, northY(38), 38);
      if (room.w > 120) {
        push("interiors", "i118-quantum-server-core", room.x + 28, southY(34), 34);
        push("interiors", "i121-airlock-bulkhead-door", room.x + room.w - 28, southY(34), 34);
      }
    }
  } else if (isPostApoc) {
    // POST-APOCALYPTIC BUNKER & SHELTER INTERIORS (v4.5 Crisp Studio Suite: i128-i139)
    if (room.kind === "war_room" || room.kind === "study" || room.kind === "gallery") {
      push("interiors", "i138-bunker-map-board", cx, northY(38), 38);
      push("interiors", "i131-ham-radio-station", room.x + 30, southY(34), 34);
      if (room.w > 110) push("interiors", "i128-scrap-workbench", room.x + room.w - 30, southY(34), 34, true);
    } else if (room.kind === "armory" || room.kind === "treasury") {
      push("interiors", "i133-gun-locker-cage", cx, northY(38), 38);
      push("interiors", "i128-scrap-workbench", room.x + 30, southY(34), 34);
      if (room.w > 110) push("interiors", "i134-barricade-shelf", room.x + room.w - 28, northY(32), 32, true);
    } else if (room.kind === "bedroom" || room.kind === "master_suite" || room.kind === "barracks") {
      push("interiors", "i130-pallet-mattress-cot", room.x + 32, northY(36), 36, flip < 0);
      if (room.w > 96) push("interiors", pick(["i130-pallet-mattress-cot", "i136-salvage-sofa-tires"]), room.x + room.w - 32, northY(36), 36, flip > 0);
      if (floorH > 90) push("interiors", "i134-barricade-shelf", cx, southY(32), 32);
    } else if (room.kind === "common_room" || room.kind === "great_hall" || room.kind === "dining") {
      push("interiors", "i136-salvage-sofa-tires", cx, cy + 4, 42);
      push("interiors", "i129-oil-drum-stove", room.x + 28, northY(34), 34);
      if (room.w > 115) push("interiors", "i131-ham-radio-station", room.x + room.w - 28, northY(34), 34);
    } else if (room.kind === "kitchen") {
      push("interiors", "i129-oil-drum-stove", cx, northY(36), 36);
      push("interiors", "i132-water-purifier-rig", room.x + 28, southY(34), 34);
      if (room.w > 110) push("interiors", "i137-chem-distillery-int", room.x + room.w - 28, southY(34), 34);
    } else if (room.kind === "storage" || room.kind === "pantry" || room.kind === "cellar") {
      push("interiors", "i139-ration-supply-pallet", room.x + 30, northY(34), 34);
      push("interiors", "i135-diesel-generator-int", room.x + room.w - 30, northY(34), 34);
      if (floorH > 88) push("interiors", "i132-water-purifier-rig", cx, southY(32), 32);
    } else {
      push("interiors", pick(["i128-scrap-workbench", "i137-chem-distillery-int"]), cx, northY(36), 36);
      if (room.w > 105) push("interiors", "i139-ration-supply-pallet", room.x + 28, southY(32), 32);
    }
  } else if (isModern) {
    // CONTEMPORARY / MODERN INTERIORS (v4.5 Crisp Studio Suite: i104-i115 primary)
    if (room.kind === "great_hall" || room.kind === "dining") {
      push("interiors", "i107-dining-set-modern", cx, cy, 46);
      if (room.w > 110) {
        push("interiors", "i113-aquarium-tank", room.x + 28, northY(34), 34);
        push("interiors", "i114-modern-fireplace-tv", room.x + room.w - 30, northY(36), 36);
      }
    } else if (room.kind === "war_room") {
      push("interiors", "i107-dining-set-modern", cx, cy, 46);
      if (room.w > 110) {
        push("interiors", "i112-reception-counter", room.x + 30, northY(36), 36);
        push("interiors", "i113-aquarium-tank", room.x + room.w - 28, northY(34), 34);
      }
    } else if (room.kind === "common_room") {
      push("interiors", "i115-cafe-pastry-case", room.x + room.w * 0.36, northY(44), 44);
      push("interiors", "i104-l-sectional-sofa", cx + 20, southY(44), 44);
      if (room.w > 120) push("interiors", "i114-modern-fireplace-tv", room.x + room.w - 28, northY(36), 36);
    } else if (room.kind === "bedroom" || room.kind === "master_suite") {
      const bx = flip > 0 ? room.x + 34 : room.x + room.w - 34;
      const ox = flip > 0 ? room.x + room.w - 30 : room.x + 30;
      push("interiors", "i104-l-sectional-sofa", bx, northY(40), 40, flip < 0);
      if (room.w > 88) push("interiors", "i105-gaming-battlestation", ox, northY(36), 36, flip > 0);
      if (floorH > 88) push("interiors", "i110-modern-bathtub-vanity", cx, southY(36), 36);
    } else if (room.kind === "kitchen") {
      push("interiors", "i106-modern-refrigerator", room.x + 28, northY(36), 36);
      push("interiors", "i115-cafe-pastry-case", cx, cy, 42);
      if (room.w > 110) push("interiors", "i107-dining-set-modern", room.x + room.w - 30, southY(36), 36);
    } else if (room.kind === "study" || room.kind === "gallery") {
      push("interiors", pick(["i111-recording-studio-desk", "i105-gaming-battlestation"]), cx, northY(38), 38);
      if (room.w > 105) push("interiors", "i113-aquarium-tank", room.x + 28, southY(34), 34);
    } else if (room.kind === "storage" || room.kind === "pantry" || room.kind === "cellar") {
      push("interiors", "i108-washer-dryer-unit", room.x + 28, northY(36), 36);
      push("interiors", "i109-home-gym-rack", room.x + room.w - 30, northY(38), 38);
    } else {
      push("interiors", "i104-l-sectional-sofa", cx, cy, 42);
      if (room.w > 100) push("interiors", "i112-reception-counter", room.x + 26, northY(34), 34);
    }
  } else if (isHistorical) {
    // HISTORICAL / VICTORIAN INTERIORS (v4.5 Crisp Studio Suite: i92-i103 primary)
    if (room.kind === "common_room") {
      push("interiors", "i96-apothecary-counter", room.x + room.w * 0.36, northY(44), 44);
      push("interiors", "i97-billiard-table", cx + 16, southY(42), 42);
      if (room.w > 120) push("interiors", "i94-gramophone-stand", room.x + room.w - 26, northY(32), 32);
    } else if (room.kind === "great_hall" || room.kind === "dining") {
      push("interiors", "i100-tea-parlor-table", cx, cy + 4, 46);
      if (room.w > 110) {
        push("interiors", "i97-billiard-table", room.x + 32, northY(38), 38);
        push("interiors", "i94-gramophone-stand", room.x + room.w - 28, northY(34), 34);
      }
    } else if (room.kind === "war_room" || room.kind === "study" || room.kind === "gallery") {
      push("interiors", pick(["i103-drafting-table", "i93-rolltop-bureau"]), cx, cy + 4, 40);
      push("interiors", "i98-brass-globe-stand", room.x + 26, northY(32), 32);
      if (room.w > 110) push("interiors", pick(["i95-printing-press", "i94-gramophone-stand"]), room.x + room.w - 28, northY(34), 34);
    } else if (room.kind === "bedroom" || room.kind === "master_suite") {
      const bx = flip > 0 ? room.x + 34 : room.x + room.w - 34;
      const ox = flip > 0 ? room.x + room.w - 30 : room.x + 30;
      push("interiors", "i92-victorian-chesterfield", bx, northY(40), 40, flip < 0);
      if (room.w > 88) push("interiors", "i101-tailor-mannequin", ox, northY(36), 36, flip > 0);
      if (floorH > 88) push("interiors", "i99-cast-iron-radiator", cx, southY(32), 32);
    } else if (room.kind === "kitchen") {
      push("interiors", "i96-apothecary-counter", cx, northY(40), 40);
      push("interiors", "i100-tea-parlor-table", cx, southY(38), 38);
      push("interiors", "i99-cast-iron-radiator", room.x + 28, northY(32), 32);
    } else if (room.kind === "treasury" || room.kind === "armory") {
      push("interiors", "i102-bank-safe-vault", cx, northY(42), 42);
      if (room.w > 105) push("interiors", "i98-brass-globe-stand", room.x + 26, southY(32), 32);
    } else if (room.kind === "pantry" || room.kind === "cellar" || room.kind === "storage") {
      push("interiors", "i95-printing-press", room.x + 30, northY(36), 36);
      push("interiors", "i102-bank-safe-vault", room.x + room.w - 30, northY(36), 36);
      if (floorH > 88) push("interiors", "i96-apothecary-counter", cx, southY(34), 34);
    } else {
      push("interiors", "i92-victorian-chesterfield", cx, cy, 40);
      if (room.w > 100) push("interiors", "i99-cast-iron-radiator", room.x + 26, northY(32), 32);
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
    // FANTASY INTERIORS (v4.5 Crisp Studio Suite: i80-i91 primary)
    push("interiors", "i88-mead-keg-stand", room.x + room.w * 0.34, northY(44), 44);
    push("interiors", "i83-hearth-cauldron-rack", room.x + room.w - 28, northY(38), 38);
    const cols = Math.min(3, Math.max(1, Math.floor((room.w - 40) / 70)));
    const rows = floorH > 130 ? 2 : 1;
    for (let r = 0; r < rows; r++) {
      for (let c = 0; c < cols; c++) {
        const tx = room.x + 36 + ((room.w - 72) * (c + 0.5)) / cols;
        const ty = floorTop + 52 + (rows === 2 ? r * 52 : Math.max(0, (floorH - 72) * 0.5));
        push("interiors", "i82-tavern-booth", tx, ty, 42, (c + r) % 2 === 1);
      }
    }
    if (room.w > 130) push("interiors", "i89-bard-harp-stool", room.x + 26, southY(34), 34);
  } else if (room.kind === "great_hall" || room.kind === "dining" || room.kind === "war_room") {
    if (room.kind === "war_room") {
      push("interiors", "i85-wizard-orrery", cx, cy + 4, 44);
      push("interiors", "i84-guild-trophy-rack", room.x + 28, northY(34), 34);
      if (room.w > 110) push("interiors", "i81-scrying-orb-pedestal", room.x + room.w - 28, northY(34), 34);
    } else if (room.kind === "great_hall") {
      push("interiors", "i82-tavern-booth", cx, cy + 6, 46);
      push("interiors", "i86-royal-velvet-divan", cx, northY(40), 40);
      if (room.w > 115) {
        push("interiors", "i84-guild-trophy-rack", room.x + 28, northY(36), 36);
        push("interiors", "i89-bard-harp-stool", room.x + room.w - 30, southY(36), 36);
      }
    } else {
      push("interiors", "i82-tavern-booth", cx, cy + 4, 46);
      if (room.w > 110) {
        push("interiors", "i88-mead-keg-stand", room.x + 28, northY(36), 36);
        push("interiors", "i83-hearth-cauldron-rack", room.x + room.w - 28, northY(36), 36);
      }
    }
  } else if (room.kind === "bedroom" || room.kind === "master_suite") {
    const bx = flip > 0 ? room.x + 32 : room.x + room.w - 32;
    const ox = flip > 0 ? room.x + room.w - 30 : room.x + 30;
    push("interiors", "i86-royal-velvet-divan", bx, northY(40), 40, flip < 0);
    if (room.w > 88) push("interiors", "i90-tapestry-loom", ox, northY(36), 36, flip > 0);
    if (floorH > 88) push("interiors", pick(["i91-wizard-book-pile", "i89-bard-harp-stool"]), bx, southY(34), 34);
  } else if (room.kind === "kitchen") {
    push("interiors", "i83-hearth-cauldron-rack", cx, northY(42), 42);
    push("interiors", "i82-tavern-booth", cx, southY(38), 38);
    push("interiors", "i88-mead-keg-stand", room.x + 26, northY(34), 34);
    if (room.w > 115) push("interiors", "i87-potion-apothecary-cabinet", room.x + room.w - 28, northY(34), 34);
  } else if (room.kind === "pantry" || room.kind === "cellar" || room.kind === "storage") {
    push("interiors", "i88-mead-keg-stand", room.x + 28, northY(34), 34);
    push("interiors", "i87-potion-apothecary-cabinet", room.x + room.w - 28, northY(34), 34);
    push("interiors", "i90-tapestry-loom", cx, southY(34), 34);
  } else if (room.kind === "study" || room.kind === "gallery") {
    push("interiors", pick(["i80-enchanting-table", "i85-wizard-orrery"]), cx, cy + 4, 42);
    push("interiors", "i91-wizard-book-pile", room.x + 28, northY(34), 34);
    if (room.w > 105) push("interiors", pick(["i81-scrying-orb-pedestal", "i87-potion-apothecary-cabinet"]), room.x + room.w - 28, northY(34), 34, true);
  } else if (room.kind === "sanctuary" || room.kind === "nave" || room.kind === "narthex" || room.kind === "transept") {
    push("interiors", pick(["i81-scrying-orb-pedestal", "i80-enchanting-table"]), cx, northY(40), 40);
    if (floorH > 95) push("interiors", pick(["i89-bard-harp-stool", "i85-wizard-orrery"]), cx, southY(38), 38);
  } else if (room.kind === "barracks" || room.kind === "armory") {
    push("interiors", "i84-guild-trophy-rack", room.x + 28, northY(36), 36);
    if (room.w > 95) push("interiors", "i86-royal-velvet-divan", room.x + room.w - 28, northY(36), 36, true);
    push("interiors", "i88-mead-keg-stand", cx, southY(34), 34);
  } else if (room.kind === "treasury") {
    push("interiors", "i81-scrying-orb-pedestal", cx, northY(36), 36);
    push("interiors", "i85-wizard-orrery", room.x + 28, southY(34), 34);
    if (room.w > 95) push("interiors", "i84-guild-trophy-rack", room.x + room.w - 28, southY(34), 34, true);
  } else {
    push("interiors", pick(["i91-wizard-book-pile", "i89-bard-harp-stool", "i90-tapestry-loom"]), cx, northY(36), 36);
    if (room.w > 95) push("interiors", "i87-potion-apothecary-cabinet", room.x + 26, southY(34), 34);
  }

  // Area-scaled secondary furnishing fill using exclusively v4.5 i80-i139 suites
  if (room.kind !== "courtyard" && !room.isExteriorOpen) {
    const area = room.w * floorH;
    const targetCount = Math.min(8, Math.max(2, Math.round(area / 6200)));
    if (items.length < targetCount) {
      const fillerPool: readonly string[] = isTech
        ? [
            "i116-stasis-pod-open",
            "i117-tactical-command-console",
            "i118-quantum-server-core",
            "i119-hydroponic-grow-bay",
            "i120-fabricator-replicator",
            "i121-airlock-bulkhead-door",
            "i122-droid-charging-dock",
            "i123-bio-scanner-bed",
            "i124-mess-hall-booth",
            "i125-fusion-power-conduit",
            "i126-weapon-mod-bench",
            "i127-nav-starmap-projector",
          ]
        : isPostApoc
          ? [
              "i128-scrap-workbench",
              "i129-oil-drum-stove",
              "i130-pallet-mattress-cot",
              "i131-ham-radio-station",
              "i132-water-purifier-rig",
              "i133-gun-locker-cage",
              "i134-barricade-shelf",
              "i135-diesel-generator-int",
              "i136-salvage-sofa-tires",
              "i137-chem-distillery-int",
              "i138-bunker-map-board",
              "i139-ration-supply-pallet",
            ]
          : isModern
            ? [
                "i104-l-sectional-sofa",
                "i105-gaming-battlestation",
                "i106-modern-refrigerator",
                "i107-dining-set-modern",
                "i108-washer-dryer-unit",
                "i109-home-gym-rack",
                "i110-modern-bathtub-vanity",
                "i111-recording-studio-desk",
                "i112-reception-counter",
                "i113-aquarium-tank",
                "i114-modern-fireplace-tv",
                "i115-cafe-pastry-case",
              ]
            : isHistorical
              ? [
                  "i92-victorian-chesterfield",
                  "i93-rolltop-bureau",
                  "i94-gramophone-stand",
                  "i95-printing-press",
                  "i96-apothecary-counter",
                  "i97-billiard-table",
                  "i98-brass-globe-stand",
                  "i99-cast-iron-radiator",
                  "i100-tea-parlor-table",
                  "i101-tailor-mannequin",
                  "i102-bank-safe-vault",
                  "i103-drafting-table",
                ]
              : [
                  "i80-enchanting-table",
                  "i81-scrying-orb-pedestal",
                  "i82-tavern-booth",
                  "i83-hearth-cauldron-rack",
                  "i84-guild-trophy-rack",
                  "i85-wizard-orrery",
                  "i86-royal-velvet-divan",
                  "i87-potion-apothecary-cabinet",
                  "i88-mead-keg-stand",
                  "i89-bard-harp-stool",
                  "i90-tapestry-loom",
                  "i91-wizard-book-pile",
                ];

      const gridCols = Math.max(2, Math.min(4, Math.floor(room.w / 58)));
      const gridRows = Math.max(2, Math.min(4, Math.floor(floorH / 52)));
      const slots: Array<[number, number]> = [];
      for (let gr = 0; gr < gridRows; gr++) {
        for (let gc = 0; gc < gridCols; gc++) {
          const sx = room.x + 22 + ((room.w - 44) * (gc + 0.5)) / gridCols + (rng() - 0.5) * 10;
          const sy = floorTop + 18 + ((floorH - 34) * (gr + 0.5)) / gridRows + (rng() - 0.5) * 8;
          slots.push([sx, sy]);
        }
      }
      // Deterministic shuffle of candidate slots
      for (let i = slots.length - 1; i > 0; i--) {
        const j = Math.floor(rng() * (i + 1));
        const tmp = slots[i];
        slots[i] = slots[j];
        slots[j] = tmp;
      }
      for (const [sx, sy] of slots) {
        if (items.length >= targetCount) break;
        const slug = pick(fillerPool);
        push("interiors", slug, sx, sy, 32, rng() > 0.5);
      }
    }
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
