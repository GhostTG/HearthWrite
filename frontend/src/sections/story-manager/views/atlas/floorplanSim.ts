import { H, random, W } from "./engine";

export type FloorplanStyle = "tavern" | "manor" | "temple" | "keep";

export type RoomKind =
  | "vestibule"
  | "common_room"
  | "kitchen"
  | "pantry"
  | "hallway"
  | "bedroom"
  | "master_suite"
  | "cellar"
  | "storage"
  | "great_hall"
  | "dining"
  | "study"
  | "courtyard"
  | "narthex"
  | "nave"
  | "transept"
  | "sanctuary"
  | "vestry"
  | "crypt"
  | "barracks"
  | "armory"
  | "war_room"
  | "dungeon"
  | "treasury"
  | "gallery";

export type Rect = {
  x: number;
  y: number;
  w: number;
  h: number;
};

export type FloorRoom = Rect & {
  id: string;
  kind: RoomKind;
  isPublic: boolean;
  isExteriorOpen?: boolean; // e.g., courtyard
};

export type DoorOpening = {
  x: number;
  y: number;
  w: number;
  orientation: "h" | "v";
  isMainEntry?: boolean;
  isBars?: boolean; // prison cell bars
};

export type WindowOpening = {
  x: number;
  y: number;
  w: number;
  orientation: "h" | "v";
};

export type StairCore = {
  x: number;
  y: number;
  w: number;
  h: number;
  spiral?: boolean;
  direction: "up" | "down" | "both";
};

export type HearthAnchor = {
  x: number;
  y: number;
  w: number;
  h: number;
  wall: "n" | "s" | "e" | "w";
};

export type Turret = {
  x: number;
  y: number;
  r: number;
};

export type FloorplanLayout = {
  style: FloorplanStyle;
  floor: number; // -1 = Cellar/Crypt, 0 = Ground, 1 = Upper
  footprint: Rect;
  rooms: FloorRoom[];
  doors: DoorOpening[];
  windows: WindowOpening[];
  stairs: StairCore[];
  hearths: HearthAnchor[];
  turrets: Turret[];
  pillars: Array<{ x: number; y: number; r: number }>;
};

function roomsTouch(a: Rect, b: Rect): { orientation: "h" | "v"; x: number; y: number; span: number } | null {
  const eps = 2.5;
  // Vertical shared wall (a left of b or b left of a)
  if (Math.abs(a.x + a.w - b.x) < eps || Math.abs(b.x + b.w - a.x) < eps) {
    const wallX = Math.abs(a.x + a.w - b.x) < eps ? a.x + a.w : b.x + b.w;
    const top = Math.max(a.y, b.y);
    const bot = Math.min(a.y + a.h, b.y + b.h);
    if (bot - top > 28) {
      return { orientation: "v", x: wallX, y: (top + bot) * 0.5, span: bot - top };
    }
  }
  // Horizontal shared wall (a above b or b above a)
  if (Math.abs(a.y + a.h - b.y) < eps || Math.abs(b.y + b.h - a.y) < eps) {
    const wallY = Math.abs(a.y + a.h - b.y) < eps ? a.y + a.h : b.y + b.h;
    const left = Math.max(a.x, b.x);
    const right = Math.min(a.x + a.w, b.x + b.w);
    if (right - left > 28) {
      return { orientation: "h", x: (left + right) * 0.5, y: wallY, span: right - left };
    }
  }
  return null;
}

function connectRooms(rooms: FloorRoom[], pairs: Array<[string, string, boolean?]>): DoorOpening[] {
  const byId = new Map(rooms.map((r) => [r.id, r]));
  const doors: DoorOpening[] = [];
  for (const [idA, idB, isBars] of pairs) {
    const a = byId.get(idA);
    const b = byId.get(idB);
    if (!a || !b) continue;
    const shared = roomsTouch(a, b);
    if (!shared) continue;
    doors.push({
      x: shared.x,
      y: shared.y,
      w: Math.min(26, Math.max(18, shared.span * 0.34)),
      orientation: shared.orientation,
      isBars: Boolean(isBars),
    });
  }
  return doors;
}

function addExteriorWindows(rooms: FloorRoom[], footprint: Rect, floor: number): WindowOpening[] {
  if (floor < 0) return []; // Cellars / crypts have no exterior windows
  const windows: WindowOpening[] = [];
  const eps = 3;
  for (const r of rooms) {
    if (r.isExteriorOpen || r.kind === "pantry" || r.kind === "storage" || r.kind === "dungeon" || r.kind === "treasury") continue;
    // Top exterior wall
    if (Math.abs(r.y - footprint.y) < eps && r.w >= 70) {
      const count = r.w > 190 ? 3 : r.w > 120 ? 2 : 1;
      for (let i = 1; i <= count; i++) {
        windows.push({ x: r.x + (r.w * i) / (count + 1), y: r.y, w: 22, orientation: "h" });
      }
    }
    // Bottom exterior wall
    if (Math.abs(r.y + r.h - (footprint.y + footprint.h)) < eps && r.w >= 70 && r.kind !== "vestibule" && r.kind !== "narthex") {
      const count = r.w > 190 ? 2 : 1;
      for (let i = 1; i <= count; i++) {
        windows.push({ x: r.x + (r.w * i) / (count + 1), y: r.y + r.h, w: 22, orientation: "h" });
      }
    }
    // Left exterior wall
    if (Math.abs(r.x - footprint.x) < eps && r.h >= 70) {
      const count = r.h > 170 ? 2 : 1;
      for (let i = 1; i <= count; i++) {
        windows.push({ x: r.x, y: r.y + (r.h * i) / (count + 1), w: 22, orientation: "v" });
      }
    }
    // Right exterior wall
    if (Math.abs(r.x + r.w - (footprint.x + footprint.w)) < eps && r.h >= 70) {
      const count = r.h > 170 ? 2 : 1;
      for (let i = 1; i <= count; i++) {
        windows.push({ x: r.x + r.w, y: r.y + (r.h * i) / (count + 1), w: 22, orientation: "v" });
      }
    }
  }
  return windows;
}

/**
 * Programmatic Architectural Floorplan Solver:
 * Builds genuine room-program adjacency layouts per building archetype with
 * vertically aligned exterior footprints, stairwells, and hearths across
 * Cellar (-1), Ground (0), and Upper (1) floors.
 */
export function simulateFloorplan(seed: string, style: FloorplanStyle, rawFloor = 0): FloorplanLayout {
  const floor = rawFloor < 0 ? -1 : rawFloor > 0 ? 1 : 0;
  const rand = random(`${seed}:${style}:arch-v3`);

  // Shared exterior footprint dimensions (identical across all floors for vertical alignment!)
  const padX = Math.round(130 + (rand() - 0.5) * 32);
  const padY = Math.round(92 + (rand() - 0.5) * 20);
  const fp: Rect = {
    x: padX,
    y: padY,
    w: W - padX * 2,
    h: H - padY * 2,
  };

  if (style === "tavern") {
    const splitX = Math.round(fp.w * (0.62 + (rand() - 0.5) * 0.06));
    const rightW = fp.w - splitX;
    const stair: StairCore = {
      x: fp.x + splitX - 54,
      y: fp.y + Math.round((fp.h - 56) * 0.5) + 4,
      w: 44,
      h: 48,
      direction: floor < 0 ? "up" : floor > 0 ? "down" : "both",
    };
    const hearth: HearthAnchor = { x: fp.x + 6, y: fp.y + fp.h * 0.36, w: 18, h: 52, wall: "w" };

    if (floor === 0) {
      const vestW = 92;
      const vestH = 56;
      const kitH = Math.round(fp.h * 0.58);
      const rooms: FloorRoom[] = [
        { id: "vest", kind: "vestibule", x: fp.x, y: fp.y + fp.h - vestH, w: vestW, h: vestH, isPublic: true },
        { id: "common", kind: "common_room", x: fp.x, y: fp.y, w: splitX, h: fp.h, isPublic: true },
        { id: "kitchen", kind: "kitchen", x: fp.x + splitX, y: fp.y, w: rightW, h: kitH, isPublic: false },
        { id: "pantry", kind: "pantry", x: fp.x + splitX, y: fp.y + kitH, w: rightW, h: fp.h - kitH, isPublic: false },
      ];
      // Trim common room cleanly around vestibule by placing vestibule as an exterior entry porch
      rooms[0] = { id: "vest", kind: "vestibule", x: fp.x + Math.round(splitX * 0.36), y: fp.y + fp.h, w: 88, h: 40, isPublic: true };
      const doors = connectRooms(rooms, [
        ["vest", "common"],
        ["common", "kitchen"],
        ["kitchen", "pantry"],
      ]);
      doors.push({ x: rooms[0].x + rooms[0].w * 0.5, y: rooms[0].y + rooms[0].h, w: 28, orientation: "h", isMainEntry: true });
      return {
        style,
        floor,
        footprint: fp,
        rooms,
        doors,
        windows: addExteriorWindows(rooms, fp, floor),
        stairs: [stair],
        hearths: [hearth, { x: fp.x + fp.w - 22, y: fp.y + kitH * 0.4, w: 16, h: 42, wall: "e" }],
        turrets: [],
        pillars: [
          { x: fp.x + splitX * 0.34, y: fp.y + fp.h * 0.36, r: 5 },
          { x: fp.x + splitX * 0.34, y: fp.y + fp.h * 0.66, r: 5 },
        ],
      };
    }

    if (floor === 1) {
      // Upper floor: central corridor fed by aligned stairwell + 5 private guest chambers (never walk-through!)
      const hallH = 56;
      const hallY = fp.y + Math.round((fp.h - hallH) * 0.5);
      const topH = hallY - fp.y;
      const botH = fp.y + fp.h - (hallY + hallH);
      const topCols = 3;
      const botCols = 3;
      const rooms: FloorRoom[] = [
        { id: "hall", kind: "hallway", x: fp.x, y: hallY, w: fp.w, h: hallH, isPublic: true },
      ];
      const pairs: Array<[string, string]> = [];
      for (let c = 0; c < topCols; c++) {
        const w = Math.round(fp.w / topCols);
        const rx = fp.x + c * w;
        const rw = c === topCols - 1 ? fp.x + fp.w - rx : w;
        const id = `guest_n_${c}`;
        rooms.push({ id, kind: c === 0 ? "master_suite" : "bedroom", x: rx, y: fp.y, w: rw, h: topH, isPublic: false });
        pairs.push(["hall", id]);
      }
      for (let c = 0; c < botCols; c++) {
        const w = Math.round(fp.w / botCols);
        const rx = fp.x + c * w;
        const rw = c === botCols - 1 ? fp.x + fp.w - rx : w;
        const id = `guest_s_${c}`;
        rooms.push({ id, kind: "bedroom", x: rx, y: hallY + hallH, w: rw, h: botH, isPublic: false });
        pairs.push(["hall", id]);
      }
      return {
        style,
        floor,
        footprint: fp,
        rooms,
        doors: connectRooms(rooms, pairs),
        windows: addExteriorWindows(rooms, fp, floor),
        stairs: [stair],
        hearths: [hearth],
        turrets: [],
        pillars: [],
      };
    }

    // Cellar (-1): Ale & Wine Cask Vault + Root Storage + Hidden Alcove
    const rooms: FloorRoom[] = [
      { id: "cellar_main", kind: "cellar", x: fp.x, y: fp.y, w: splitX, h: fp.h, isPublic: false },
      { id: "root_store", kind: "storage", x: fp.x + splitX, y: fp.y, w: rightW, h: Math.round(fp.h * 0.62), isPublic: false },
      { id: "secret_vault", kind: "treasury", x: fp.x + splitX, y: fp.y + Math.round(fp.h * 0.62), w: rightW, h: fp.h - Math.round(fp.h * 0.62), isPublic: false },
    ];
    return {
      style,
      floor,
      footprint: fp,
      rooms,
      doors: connectRooms(rooms, [["cellar_main", "root_store"], ["root_store", "secret_vault"]]),
      windows: [],
      stairs: [stair],
      hearths: [],
      turrets: [],
      pillars: [
        { x: fp.x + splitX * 0.35, y: fp.y + fp.h * 0.35, r: 7 },
        { x: fp.x + splitX * 0.35, y: fp.y + fp.h * 0.68, r: 7 },
      ],
    };
  }

  if (style === "temple") {
    // Cruciform Cathedral / Temple plan (instantly recognizable!)
    const naveW = Math.round(fp.w * 0.36);
    const naveX = Math.round(W * 0.5 - naveW * 0.5);
    const aisleW = Math.round(fp.w * 0.16);
    const narthexH = 58;
    const sanctH = 104;
    const transH = 112;
    const transY = Math.round(fp.y + sanctH);
    const naveBodyY = transY + transH;
    const naveBodyH = fp.y + fp.h - narthexH - naveBodyY;
    const stair: StairCore = {
      x: naveX + naveW + aisleW - 44,
      y: transY + 14,
      w: 34,
      h: 52,
      spiral: true,
      direction: floor < 0 ? "up" : floor > 0 ? "down" : "both",
    };

    const pillars: Array<{ x: number; y: number; r: number }> = [];
    for (let i = 1; i <= 3; i++) {
      const py = naveBodyY + (naveBodyH * i) / 4;
      pillars.push({ x: naveX + 10, y: py, r: 6 }, { x: naveX + naveW - 10, y: py, r: 6 });
    }

    if (floor === 0) {
      const rooms: FloorRoom[] = [
        { id: "sanctuary", kind: "sanctuary", x: naveX, y: fp.y, w: naveW, h: sanctH, isPublic: true },
        { id: "transept_w", kind: "transept", x: fp.x, y: transY, w: naveX - fp.x, h: transH, isPublic: true },
        { id: "crossing", kind: "nave", x: naveX, y: transY, w: naveW, h: transH, isPublic: true },
        { id: "transept_e", kind: "transept", x: naveX + naveW, y: transY, w: fp.x + fp.w - (naveX + naveW), h: transH, isPublic: true },
        { id: "aisle_w", kind: "gallery", x: naveX - aisleW, y: naveBodyY, w: aisleW, h: naveBodyH, isPublic: true },
        { id: "nave", kind: "nave", x: naveX, y: naveBodyY, w: naveW, h: naveBodyH, isPublic: true },
        { id: "aisle_e", kind: "gallery", x: naveX + naveW, y: naveBodyY, w: aisleW, h: naveBodyH, isPublic: true },
        { id: "narthex", kind: "narthex", x: naveX - aisleW, y: fp.y + fp.h - narthexH, w: naveW + aisleW * 2, h: narthexH, isPublic: true },
        { id: "vestry", kind: "vestry", x: naveX + naveW, y: fp.y + 18, w: aisleW + 24, h: sanctH - 18, isPublic: false },
      ];
      const doors = connectRooms(rooms, [
        ["narthex", "nave"],
        ["nave", "crossing"],
        ["crossing", "sanctuary"],
        ["crossing", "transept_w"],
        ["crossing", "transept_e"],
        ["nave", "aisle_w"],
        ["nave", "aisle_e"],
        ["sanctuary", "vestry"],
      ]);
      doors.push({ x: W * 0.5, y: fp.y + fp.h, w: 34, orientation: "h", isMainEntry: true });
      return { style, floor, footprint: fp, rooms, doors, windows: addExteriorWindows(rooms, fp, floor), stairs: [stair], hearths: [], turrets: [], pillars };
    }

    if (floor === 1) {
      const rooms: FloorRoom[] = [
        { id: "choir_loft", kind: "gallery", x: naveX - aisleW, y: fp.y + fp.h - narthexH - 44, w: naveW + aisleW * 2, h: narthexH + 44, isPublic: true },
        { id: "scriptorium", kind: "study", x: naveX + naveW, y: transY, w: fp.x + fp.w - (naveX + naveW), h: transH, isPublic: false },
        { id: "belfry", kind: "vestry", x: fp.x, y: transY, w: naveX - fp.x, h: transH, isPublic: false },
      ];
      return { style, floor, footprint: fp, rooms, doors: [], windows: addExteriorWindows(rooms, fp, floor), stairs: [stair], hearths: [], turrets: [], pillars: [] };
    }

    // Crypt (-1)
    const rooms: FloorRoom[] = [
      { id: "crypt_main", kind: "crypt", x: naveX - 36, y: transY, w: naveW + 72, h: transH + naveBodyH - 20, isPublic: false },
      { id: "reliquary", kind: "treasury", x: naveX, y: fp.y + 16, w: naveW, h: sanctH - 16, isPublic: false },
      { id: "crypt_e", kind: "crypt", x: naveX + naveW + 36, y: transY, w: aisleW + 20, h: transH, isPublic: false },
    ];
    return {
      style,
      floor,
      footprint: fp,
      rooms,
      doors: connectRooms(rooms, [["crypt_main", "reliquary"], ["crypt_main", "crypt_e"]]),
      windows: [],
      stairs: [stair],
      hearths: [],
      turrets: [],
      pillars,
    };
  }

  if (style === "keep") {
    // Fortified Keep with 4 circular corner turrets!
    const turrets: Turret[] = [
      { x: fp.x, y: fp.y, r: 30 },
      { x: fp.x + fp.w, y: fp.y, r: 30 },
      { x: fp.x, y: fp.y + fp.h, r: 30 },
      { x: fp.x + fp.w, y: fp.y + fp.h, r: 30 },
    ];
    const stair: StairCore = {
      x: fp.x + fp.w - 44,
      y: fp.y + 12,
      w: 34,
      h: 34,
      spiral: true,
      direction: floor < 0 ? "up" : floor > 0 ? "down" : "both",
    };
    const hearth: HearthAnchor = { x: W * 0.5 - 32, y: fp.y + 6, w: 64, h: 18, wall: "n" };
    const topH = Math.round(fp.h * 0.44);
    const sideW = Math.round(fp.w * 0.27);

    if (floor === 0) {
      const rooms: FloorRoom[] = [
        { id: "great_hall", kind: "great_hall", x: fp.x, y: fp.y, w: fp.w, h: topH, isPublic: true },
        { id: "barracks", kind: "barracks", x: fp.x, y: fp.y + topH, w: sideW, h: fp.h - topH, isPublic: false },
        { id: "courtyard", kind: "courtyard", x: fp.x + sideW, y: fp.y + topH, w: fp.w - sideW * 2, h: fp.h - topH, isPublic: true, isExteriorOpen: true },
        { id: "armory", kind: "armory", x: fp.x + fp.w - sideW, y: fp.y + topH, w: sideW, h: fp.h - topH, isPublic: false },
      ];
      const doors = connectRooms(rooms, [
        ["courtyard", "great_hall"],
        ["courtyard", "barracks"],
        ["courtyard", "armory"],
      ]);
      doors.push({ x: W * 0.5, y: fp.y + fp.h, w: 36, orientation: "h", isMainEntry: true });
      return { style, floor, footprint: fp, rooms, doors, windows: addExteriorWindows(rooms, fp, floor), stairs: [stair], hearths: [hearth], turrets, pillars: [] };
    }

    if (floor === 1) {
      const rooms: FloorRoom[] = [
        { id: "war_room", kind: "war_room", x: fp.x, y: fp.y, w: Math.round(fp.w * 0.55), h: topH, isPublic: false },
        { id: "lord_solar", kind: "master_suite", x: fp.x + Math.round(fp.w * 0.55), y: fp.y, w: fp.w - Math.round(fp.w * 0.55), h: topH, isPublic: false },
        { id: "walk_w", kind: "gallery", x: fp.x, y: fp.y + topH, w: 54, h: fp.h - topH, isPublic: false },
        { id: "walk_e", kind: "gallery", x: fp.x + fp.w - 54, y: fp.y + topH, w: 54, h: fp.h - topH, isPublic: false },
        { id: "walk_s", kind: "gallery", x: fp.x + 54, y: fp.y + fp.h - 52, w: fp.w - 108, h: 52, isPublic: false },
      ];
      return {
        style,
        floor,
        footprint: fp,
        rooms,
        doors: connectRooms(rooms, [["war_room", "lord_solar"], ["war_room", "walk_w"], ["lord_solar", "walk_e"], ["walk_w", "walk_s"], ["walk_e", "walk_s"]]),
        windows: addExteriorWindows(rooms, fp, floor),
        stairs: [stair],
        hearths: [hearth],
        turrets,
        pillars: [],
      };
    }

    // Dungeon / Vault (-1)
    const cellW = Math.round((fp.w * 0.56) / 3);
    const rooms: FloorRoom[] = [
      { id: "guard_hall", kind: "hallway", x: fp.x, y: fp.y, w: Math.round(fp.w * 0.56), h: Math.round(fp.h * 0.48), isPublic: false },
      { id: "cell_1", kind: "dungeon", x: fp.x, y: fp.y + Math.round(fp.h * 0.48), w: cellW, h: fp.h - Math.round(fp.h * 0.48), isPublic: false },
      { id: "cell_2", kind: "dungeon", x: fp.x + cellW, y: fp.y + Math.round(fp.h * 0.48), w: cellW, h: fp.h - Math.round(fp.h * 0.48), isPublic: false },
      { id: "cell_3", kind: "dungeon", x: fp.x + cellW * 2, y: fp.y + Math.round(fp.h * 0.48), w: Math.round(fp.w * 0.56) - cellW * 2, h: fp.h - Math.round(fp.h * 0.48), isPublic: false },
      { id: "vault", kind: "treasury", x: fp.x + Math.round(fp.w * 0.56), y: fp.y, w: fp.w - Math.round(fp.w * 0.56), h: fp.h, isPublic: false },
    ];
    return {
      style,
      floor,
      footprint: fp,
      rooms,
      doors: connectRooms(rooms, [
        ["guard_hall", "cell_1", true],
        ["guard_hall", "cell_2", true],
        ["guard_hall", "cell_3", true],
        ["guard_hall", "vault"],
      ]),
      windows: [],
      stairs: [stair],
      hearths: [],
      turrets,
      pillars: [],
    };
  }

  // Default: "manor" — Formal Noble Estate with Foyer, Great Hall, Dining, Study & Service Wing
  const wingW = Math.round(fp.w * 0.28);
  const centerW = fp.w - wingW * 2;
  const foyerH = 74;
  const stair: StairCore = {
    x: fp.x + wingW + centerW * 0.5 - 22,
    y: fp.y + 12,
    w: 44,
    h: 58,
    direction: floor < 0 ? "up" : floor > 0 ? "down" : "both",
  };
  const hearth: HearthAnchor = { x: fp.x + 6, y: fp.y + fp.h * 0.32, w: 18, h: 48, wall: "w" };

  if (floor === 0) {
    const rooms: FloorRoom[] = [
      { id: "foyer", kind: "vestibule", x: fp.x + wingW, y: fp.y + fp.h - foyerH, w: centerW, h: foyerH, isPublic: true },
      { id: "great_hall", kind: "great_hall", x: fp.x + wingW, y: fp.y, w: centerW, h: fp.h - foyerH, isPublic: true },
      { id: "study", kind: "study", x: fp.x, y: fp.y, w: wingW, h: Math.round(fp.h * 0.52), isPublic: false },
      { id: "parlor", kind: "common_room", x: fp.x, y: fp.y + Math.round(fp.h * 0.52), w: wingW, h: fp.h - Math.round(fp.h * 0.52), isPublic: true },
      { id: "dining", kind: "dining", x: fp.x + wingW + centerW, y: fp.y + Math.round(fp.h * 0.46), w: wingW, h: fp.h - Math.round(fp.h * 0.46), isPublic: true },
      { id: "kitchen", kind: "kitchen", x: fp.x + wingW + centerW, y: fp.y, w: wingW, h: Math.round(fp.h * 0.46), isPublic: false },
    ];
    const doors = connectRooms(rooms, [
      ["foyer", "great_hall"],
      ["great_hall", "study"],
      ["great_hall", "parlor"],
      ["great_hall", "dining"],
      ["dining", "kitchen"],
    ]);
    doors.push({ x: W * 0.5, y: fp.y + fp.h, w: 32, orientation: "h", isMainEntry: true });
    return {
      style,
      floor,
      footprint: fp,
      rooms,
      doors,
      windows: addExteriorWindows(rooms, fp, floor),
      stairs: [stair],
      hearths: [hearth, { x: fp.x + fp.w - 22, y: fp.y + fp.h * 0.22, w: 16, h: 42, wall: "e" }],
      turrets: [],
      pillars: [
        { x: fp.x + wingW + 26, y: fp.y + fp.h - foyerH - 36, r: 5 },
        { x: fp.x + wingW + centerW - 26, y: fp.y + fp.h - foyerH - 36, r: 5 },
      ],
    };
  }

  if (floor === 1) {
    const rooms: FloorRoom[] = [
      { id: "landing", kind: "hallway", x: fp.x + wingW, y: fp.y, w: centerW, h: fp.h, isPublic: true },
      { id: "master", kind: "master_suite", x: fp.x, y: fp.y, w: wingW, h: Math.round(fp.h * 0.62), isPublic: false },
      { id: "dressing", kind: "study", x: fp.x, y: fp.y + Math.round(fp.h * 0.62), w: wingW, h: fp.h - Math.round(fp.h * 0.62), isPublic: false },
      { id: "guest_1", kind: "bedroom", x: fp.x + wingW + centerW, y: fp.y, w: wingW, h: Math.round(fp.h * 0.5), isPublic: false },
      { id: "guest_2", kind: "bedroom", x: fp.x + wingW + centerW, y: fp.y + Math.round(fp.h * 0.5), w: wingW, h: fp.h - Math.round(fp.h * 0.5), isPublic: false },
    ];
    return {
      style,
      floor,
      footprint: fp,
      rooms,
      doors: connectRooms(rooms, [["landing", "master"], ["master", "dressing"], ["landing", "guest_1"], ["landing", "guest_2"]]),
      windows: addExteriorWindows(rooms, fp, floor),
      stairs: [stair],
      hearths: [hearth],
      turrets: [],
      pillars: [],
    };
  }

  // Manor Cellar (-1)
  const rooms: FloorRoom[] = [
    { id: "wine_cellar", kind: "cellar", x: fp.x + wingW, y: fp.y, w: centerW, h: fp.h, isPublic: false },
    { id: "strongroom", kind: "treasury", x: fp.x, y: fp.y, w: wingW, h: fp.h, isPublic: false },
    { id: "servants_store", kind: "storage", x: fp.x + wingW + centerW, y: fp.y, w: wingW, h: fp.h, isPublic: false },
  ];
  return {
    style,
    floor,
    footprint: fp,
    rooms,
    doors: connectRooms(rooms, [["wine_cellar", "strongroom"], ["wine_cellar", "servants_store"]]),
    windows: [],
    stairs: [stair],
    hearths: [],
    turrets: [],
    pillars: [],
  };
}
