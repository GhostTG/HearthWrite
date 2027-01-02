import { H, random, W } from "./engine";

export type FloorplanStyle = "tavern" | "manor" | "temple" | "keep" | "bunker" | "station";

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
  isExteriorOpen?: boolean;
};

const NORTH_WALL_H = 30;

export function roomNorthWallH(r: FloorRoom): number {
  if (r.isExteriorOpen || r.kind === "courtyard" || r.h < 60) return 0;
  return Math.min(NORTH_WALL_H, Math.max(18, Math.round(r.h * 0.22)));
}

export type DoorOpening = {
  x: number;
  y: number;
  w: number;
  orientation: "h" | "v";
  isMainEntry?: boolean;
  isBars?: boolean;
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
  floor: number;
  footprint: Rect;
  rooms: FloorRoom[];
  doors: DoorOpening[];
  windows: WindowOpening[];
  stairs: StairCore[];
  hearths: HearthAnchor[];
  turrets: Turret[];
  pillars: Array<{ x: number; y: number; r: number }>;
};

type WallTouch = { orientation: "h" | "v"; x: number; y: number; span: number };

function roomsTouch(a: Rect, b: Rect): WallTouch | null {
  const eps = 3.0;
  if (Math.abs(a.x + a.w - b.x) < eps || Math.abs(b.x + b.w - a.x) < eps) {
    const wallX = Math.abs(a.x + a.w - b.x) < eps ? a.x + a.w : b.x + b.w;
    const top = Math.max(a.y, b.y);
    const bot = Math.min(a.y + a.h, b.y + b.h);
    if (bot - top > 30) {
      return { orientation: "v", x: wallX, y: (top + bot) * 0.5, span: bot - top };
    }
  }
  if (Math.abs(a.y + a.h - b.y) < eps || Math.abs(b.y + b.h - a.y) < eps) {
    const wallY = Math.abs(a.y + a.h - b.y) < eps ? a.y + a.h : b.y + b.h;
    const left = Math.max(a.x, b.x);
    const right = Math.min(a.x + a.w, b.x + b.w);
    if (right - left > 30) {
      return { orientation: "h", x: (left + right) * 0.5, y: wallY, span: right - left };
    }
  }
  return null;
}

/** Auto-connect all touching rooms via spanning tree + extra loops so every room is reachable. */
function buildConnectedDoors(rooms: FloorRoom[], rand: () => number): DoorOpening[] {
  const n = rooms.length;
  if (n === 0) return [];
  const edges: Array<{ i: number; j: number; touch: WallTouch }> = [];
  for (let i = 0; i < n; i++) {
    for (let j = i + 1; j < n; j++) {
      const touch = roomsTouch(rooms[i], rooms[j]);
      if (touch) edges.push({ i, j, touch });
    }
  }
  // Shuffle edges deterministically for varied door paths
  for (let k = edges.length - 1; k > 0; k--) {
    const m = Math.floor(rand() * (k + 1));
    [edges[k], edges[m]] = [edges[m], edges[k]];
  }

  const parent = Array.from({ length: n }, (_, i) => i);
  const find = (x: number): number => (parent[x] === x ? x : (parent[x] = find(parent[x])));
  const doors: DoorOpening[] = [];
  const used = new Set<string>();

  for (const e of edges) {
    const ri = find(e.i);
    const rj = find(e.j);
    const isBars = rooms[e.i].kind === "dungeon" || rooms[e.j].kind === "dungeon";
    if (ri !== rj) {
      parent[ri] = rj;
      used.add(`${e.i}:${e.j}`);
      doors.push({
        x: e.touch.x,
        y: e.touch.y,
        w: Math.min(26, Math.max(18, e.touch.span * 0.3)),
        orientation: e.touch.orientation,
        isBars,
      });
    }
  }
  // Add 1-2 extra circulation loops
  let extras = 0;
  for (const e of edges) {
    if (extras >= 2) break;
    if (used.has(`${e.i}:${e.j}`)) continue;
    if (rand() > 0.45) continue;
    doors.push({
      x: e.touch.x,
      y: e.touch.y,
      w: Math.min(24, Math.max(18, e.touch.span * 0.28)),
      orientation: e.touch.orientation,
      isBars: rooms[e.i].kind === "dungeon" || rooms[e.j].kind === "dungeon",
    });
    extras++;
  }

  // Main exterior entry door strictly on an UNCOVERED exterior wall of the primary public room!
  const eps = 3.5;
  const isSideCovered = (r: FloorRoom, side: "s" | "n" | "w" | "e", pos: number): boolean => {
    for (const o of rooms) {
      if (o.id === r.id) continue;
      if (side === "s" && Math.abs(o.y - (r.y + r.h)) < eps && pos >= o.x - 16 && pos <= o.x + o.w + 16) return true;
      if (side === "n" && Math.abs(o.y + o.h - r.y) < eps && pos >= o.x - 16 && pos <= o.x + o.w + 16) return true;
      if (side === "w" && Math.abs(o.x + o.w - r.x) < eps && pos >= o.y - 16 && pos <= o.y + o.h + 16) return true;
      if (side === "e" && Math.abs(o.x - (r.x + r.w)) < eps && pos >= o.y - 16 && pos <= o.y + o.h + 16) return true;
    }
    return false;
  };
  const entryRoom =
    rooms.find((r) => r.kind === "vestibule" || r.kind === "narthex" || r.kind === "common_room" || r.kind === "great_hall") ??
    rooms[0];
  let placedMain = false;
  for (const side of ["s", "w", "e", "n"] as const) {
    const pos = side === "s" || side === "n" ? entryRoom.x + entryRoom.w * 0.35 : entryRoom.y + entryRoom.h * 0.55;
    if (!isSideCovered(entryRoom, side, pos)) {
      doors.push({
        x: side === "w" ? entryRoom.x : side === "e" ? entryRoom.x + entryRoom.w : pos,
        y: side === "n" ? entryRoom.y : side === "s" ? entryRoom.y + entryRoom.h : pos,
        w: 32,
        orientation: side === "s" || side === "n" ? "h" : "v",
        isMainEntry: true,
      });
      placedMain = true;
      break;
    }
  }
  if (!placedMain) {
    // Fallback to the southernmost room's south wall
    const southMost = rooms.reduce((best, r) => (r.y + r.h > best.y + best.h ? r : best), rooms[0]);
    doors.push({
      x: southMost.x + southMost.w * 0.5,
      y: southMost.y + southMost.h,
      w: 32,
      orientation: "h",
      isMainEntry: true,
    });
  }

  return doors;
}

/** Place exterior windows only along edges that do NOT touch any other room. */
function buildExteriorWindows(rooms: FloorRoom[], floor: number): WindowOpening[] {
  if (floor < 0) return [];
  const windows: WindowOpening[] = [];
  const eps = 3.5;

  const isWallCovered = (r: FloorRoom, side: "n" | "s" | "e" | "w", pos: number): boolean => {
    for (const o of rooms) {
      if (o.id === r.id) continue;
      if (side === "n" && Math.abs(o.y + o.h - r.y) < eps && pos >= o.x - 4 && pos <= o.x + o.w + 4) return true;
      if (side === "s" && Math.abs(o.y - (r.y + r.h)) < eps && pos >= o.x - 4 && pos <= o.x + o.w + 4) return true;
      if (side === "w" && Math.abs(o.x + o.w - r.x) < eps && pos >= o.y - 4 && pos <= o.y + o.h + 4) return true;
      if (side === "e" && Math.abs(o.x - (r.x + r.w)) < eps && pos >= o.y - 4 && pos <= o.y + o.h + 4) return true;
    }
    return false;
  };

  for (const r of rooms) {
    if (r.isExteriorOpen || r.kind === "pantry" || r.kind === "storage" || r.kind === "dungeon" || r.kind === "treasury") continue;
    for (const side of ["n", "s", "w", "e"] as const) {
      const len = side === "n" || side === "s" ? r.w : r.h;
      if (len < 68) continue;
      const count = len > 210 ? 3 : len > 125 ? 2 : 1;
      for (let i = 1; i <= count; i++) {
        const frac = i / (count + 1);
        const pos = side === "n" || side === "s" ? r.x + r.w * frac : r.y + r.h * frac;
        if (isWallCovered(r, side, pos)) continue;
        if (side === "n") windows.push({ x: pos, y: r.y, w: 22, orientation: "h" });
        if (side === "s") windows.push({ x: pos, y: r.y + r.h, w: 22, orientation: "h" });
        if (side === "w") windows.push({ x: r.x, y: pos, w: 22, orientation: "v" });
        if (side === "e") windows.push({ x: r.x + r.w, y: pos, w: 22, orientation: "v" });
      }
    }
  }
  return windows;
}

/** Recursively split a rectangle into 2-4 varied rooms using BSP. */
function bspSplit(rect: Rect, depth: number, minW: number, minH: number, rand: () => number): Rect[] {
  if (depth <= 0 || (rect.w < minW * 2 && rect.h < minH * 2)) return [rect];
  const canH = rect.h >= minH * 2;
  const canV = rect.w >= minW * 2;
  const splitVert = canV && (!canH || (rect.w > rect.h * 1.15 ? rand() < 0.78 : rand() < 0.45));
  if (splitVert) {
    const ratio = 0.36 + rand() * 0.28;
    const w1 = Math.round(rect.w * ratio);
    if (w1 < minW || rect.w - w1 < minW) return [rect];
    return [
      ...bspSplit({ x: rect.x, y: rect.y, w: w1, h: rect.h }, depth - 1, minW, minH, rand),
      ...bspSplit({ x: rect.x + w1, y: rect.y, w: rect.w - w1, h: rect.h }, depth - 1, minW, minH, rand),
    ];
  }
  const ratio = 0.36 + rand() * 0.28;
  const h1 = Math.round(rect.h * ratio);
  if (h1 < minH || rect.h - h1 < minH) return [rect];
  return [
    ...bspSplit({ x: rect.x, y: rect.y, w: rect.w, h: h1 }, depth - 1, minW, minH, rand),
    ...bspSplit({ x: rect.x, y: rect.y + h1, w: rect.w, h: rect.h - h1 }, depth - 1, minW, minH, rand),
  ];
}

function rolePoolFor(style: FloorplanStyle, floor: number): { hero: RoomKind; secondary: RoomKind[] } {
  if (floor < 0) {
    if (style === "temple") return { hero: "crypt", secondary: ["crypt", "storage", "cellar", "treasury", "vestry"] };
    if (style === "keep") return { hero: "dungeon", secondary: ["dungeon", "treasury", "cellar", "armory", "storage"] };
    if (style === "bunker" || style === "station") return { hero: "storage", secondary: ["storage", "barracks", "study", "kitchen", "hallway"] };
    return { hero: "cellar", secondary: ["cellar", "storage", "pantry", "treasury", "kitchen"] };
  }
  if (floor > 0) {
    if (style === "tavern") return { hero: "hallway", secondary: ["bedroom", "bedroom", "master_suite", "bedroom", "study", "storage"] };
    if (style === "manor") return { hero: "gallery", secondary: ["master_suite", "bedroom", "study", "bedroom", "dining", "storage"] };
    if (style === "keep") return { hero: "war_room", secondary: ["barracks", "armory", "master_suite", "study", "treasury"] };
    if (style === "temple") return { hero: "gallery", secondary: ["study", "vestry", "bedroom", "treasury", "sanctuary"] };
    return { hero: "war_room", secondary: ["bedroom", "study", "barracks", "common_room", "storage"] };
  }
  // Ground floor
  if (style === "tavern") return { hero: "common_room", secondary: ["kitchen", "pantry", "dining", "bedroom", "storage", "study"] };
  if (style === "temple") return { hero: "nave", secondary: ["sanctuary", "narthex", "transept", "vestry", "study", "courtyard"] };
  if (style === "keep") return { hero: "great_hall", secondary: ["barracks", "armory", "war_room", "kitchen", "treasury", "courtyard"] };
  if (style === "bunker" || style === "station") return { hero: "war_room", secondary: ["study", "bedroom", "common_room", "kitchen", "barracks", "storage"] };
  return { hero: "great_hall", secondary: ["dining", "study", "kitchen", "common_room", "master_suite", "bedroom", "gallery"] };
}

type PlanArchetype =
  | "courtyard_u"
  | "l_wing"
  | "cross_cathedral"
  | "h_estate"
  | "corridor_spine"
  | "fortified_donjon"
  | "starship_hull"
  | "bunker_vault"
  | "asymmetric_bsp";

/**
 * Seed-Driven Architectural Floorplan Solver:
 * Generates genuinely distinct building silhouettes per style AND per seed
 * (7 distinct architectural archetypes + X/Y mirroring + varied room counts & proportions).
 */
export function simulateFloorplan(seed: string, style: FloorplanStyle, rawFloor = 0): FloorplanLayout {
  const floor = rawFloor < 0 ? -1 : rawFloor > 0 ? 1 : 0;
  const rand = random(`${seed}:${style}:arch-v5`);
  // Warm up RNG so similar seeds diverge immediately across archetypes!
  for (let i = 0; i < 8; i++) rand();

  // Unmistakable, style-specific architectural silhouettes (Starship != Bunker != Temple != Keep != Manor != Tavern!)
  const archetypes: PlanArchetype[] =
    style === "station"
      ? ["starship_hull"]
      : style === "bunker"
        ? ["bunker_vault"]
        : style === "temple"
          ? ["cross_cathedral"]
          : style === "keep"
            ? ["fortified_donjon"]
            : style === "tavern"
              ? ["l_wing", "asymmetric_bsp"]
              : ["courtyard_u", "h_estate"];
  const archetype = archetypes[Math.floor(rand() * archetypes.length)];

  // Generous seed-varied building footprint
  const totalW = Math.round(560 + rand() * 190);
  const totalH = Math.round(365 + rand() * 115);
  const fp: Rect = {
    x: Math.round((W - totalW) * 0.5 + (rand() - 0.5) * 40),
    y: Math.round((H - totalH) * 0.5 + (rand() - 0.5) * 28),
    w: totalW,
    h: totalH,
  };

  const rawRects: Array<Rect & { isCourtyard?: boolean; isHero?: boolean }> = [];

  if (archetype === "courtyard_u") {
    const wingW = Math.round(fp.w * (0.26 + rand() * 0.08));
    const backH = Math.round(fp.h * (0.34 + rand() * 0.12));
    const midW = fp.w - wingW * 2;
    const courtH = fp.h - backH;
    // Main back hall
    rawRects.push({ x: fp.x + wingW, y: fp.y, w: midW, h: backH, isHero: true });
    // Open-air courtyard (or central hub if underground/station)
    rawRects.push({
      x: fp.x + wingW,
      y: fp.y + backH,
      w: midW,
      h: courtH,
      isCourtyard: floor === 0 && style !== "bunker" && style !== "station",
    });
    // Left & Right wings split into 2-3 rooms each
    const leftRooms = bspSplit({ x: fp.x, y: fp.y, w: wingW, h: fp.h }, 1 + Math.floor(rand() * 2), 90, 95, rand);
    const rightRooms = bspSplit({ x: fp.x + fp.w - wingW, y: fp.y, w: wingW, h: fp.h }, 1 + Math.floor(rand() * 2), 90, 95, rand);
    rawRects.push(...leftRooms, ...rightRooms);
  } else if (archetype === "l_wing") {
    const mainW = Math.round(fp.w * (0.44 + rand() * 0.14));
    const armH = Math.round(fp.h * (0.44 + rand() * 0.14));
    const heroH = Math.round(fp.h * (0.52 + rand() * 0.14));
    // Vertical primary wing
    rawRects.push({ x: fp.x, y: fp.y, w: mainW, h: heroH, isHero: true });
    const lowerLeft = bspSplit({ x: fp.x, y: fp.y + heroH, w: mainW, h: fp.h - heroH }, 2, 85, 72, rand);
    rawRects.push(...lowerLeft);
    // Horizontal side arm
    const rightArm = bspSplit({ x: fp.x + mainW, y: fp.y + fp.h - armH, w: fp.w - mainW, h: armH }, 2, 85, 75, rand);
    rawRects.push(...rightArm);
  } else if (archetype === "cross_cathedral") {
    const coreW = Math.round(fp.w * (0.34 + rand() * 0.1));
    const coreH = Math.round(fp.h * (0.42 + rand() * 0.1));
    const cx = fp.x + Math.round((fp.w - coreW) * 0.5);
    const cy = fp.y + Math.round((fp.h - coreH) * 0.5);
    rawRects.push({ x: cx, y: cy, w: coreW, h: coreH, isHero: true });
    const topH = cy - fp.y;
    const botH = fp.y + fp.h - (cy + coreH);
    const leftW = cx - fp.x;
    const rightW = fp.x + fp.w - (cx + coreW);
    if (topH >= 75) rawRects.push({ x: cx, y: fp.y, w: coreW, h: topH });
    if (botH >= 75) rawRects.push({ x: cx, y: cy + coreH, w: coreW, h: botH });
    if (leftW >= 85) rawRects.push(...bspSplit({ x: fp.x, y: cy, w: leftW, h: coreH }, rand() > 0.5 ? 1 : 0, 85, 85, rand));
    if (rightW >= 85) rawRects.push(...bspSplit({ x: cx + coreW, y: cy, w: rightW, h: coreH }, rand() > 0.5 ? 1 : 0, 85, 85, rand));
  } else if (archetype === "corridor_spine") {
    // Long central gallery/corridor spine with flanking wing chambers on North & South!
    const spineH = Math.round(fp.h * (0.26 + rand() * 0.08));
    const spineY = fp.y + Math.round((fp.h - spineH) * (0.42 + rand() * 0.16));
    rawRects.push({ x: fp.x, y: spineY, w: fp.w, h: spineH, isHero: true });
    const topH = spineY - fp.y;
    const botH = fp.y + fp.h - (spineY + spineH);
    if (topH >= 85) {
      rawRects.push(...bspSplit({ x: fp.x + 28, y: fp.y, w: fp.w - 56, h: topH }, 2, 110, 80, rand));
    }
    if (botH >= 85) {
      rawRects.push(...bspSplit({ x: fp.x, y: spineY + spineH, w: fp.w - 40, h: botH }, 2, 110, 80, rand));
    }
  } else if (archetype === "fortified_donjon") {
    // Compact thick-walled Keep / Citadel Donjon: grand central hall flanked by symmetrical barracks & vault wings
    const donW = Math.round(fp.w * 0.78);
    const donH = Math.round(fp.h * 0.86);
    const dx = fp.x + Math.round((fp.w - donW) * 0.5);
    const dy = fp.y + Math.round((fp.h - donH) * 0.5);
    const hallW = Math.round(donW * 0.54);
    const hallH = Math.round(donH * 0.60);
    rawRects.push({ x: dx, y: dy, w: hallW, h: hallH, isHero: true });
    rawRects.push(...bspSplit({ x: dx + hallW, y: dy, w: donW - hallW, h: donH }, 2, 95, 90, rand));
    rawRects.push(...bspSplit({ x: dx, y: dy + hallH, w: hallW, h: donH - hallH }, 1, 95, 85, rand));
  } else if (archetype === "starship_hull") {
    // True symmetrical Starship Deckplan: tapered Forward Bridge, central Ops Spine,
    // flanking Port & Starboard Crew/Medbay/Cargo wings, and twin Aft Engine Nacelles!
    const midY = fp.y + Math.round(fp.h * 0.5);
    const bridgeW = Math.round(fp.w * 0.22);
    const bridgeH = Math.round(fp.h * 0.34);
    const spineW = Math.round(fp.w * 0.44);
    const spineH = Math.round(fp.h * 0.38);
    const wingH = Math.round((fp.h - spineH) * 0.5);
    const engW = fp.w - bridgeW - spineW;
    const engH = Math.round(fp.h * 0.30);
    // Forward Bridge (East bow)
    rawRects.push({ x: fp.x + engW + spineW, y: midY - Math.round(bridgeH * 0.5), w: bridgeW, h: bridgeH, isHero: true });
    // Central Command / Ops Spine
    rawRects.push({ x: fp.x + engW, y: midY - Math.round(spineH * 0.5), w: spineW, h: spineH });
    // Port (North) & Starboard (South) Wings (Crew Quarters + Medbay + Cargo)
    const halfSpineW = Math.round(spineW * 0.5);
    rawRects.push({ x: fp.x + engW, y: midY - Math.round(spineH * 0.5) - wingH, w: halfSpineW, h: wingH });
    rawRects.push({ x: fp.x + engW + halfSpineW, y: midY - Math.round(spineH * 0.5) - wingH, w: spineW - halfSpineW, h: wingH });
    rawRects.push({ x: fp.x + engW, y: midY + Math.round(spineH * 0.5), w: halfSpineW, h: wingH });
    rawRects.push({ x: fp.x + engW + halfSpineW, y: midY + Math.round(spineH * 0.5), w: spineW - halfSpineW, h: wingH });
    // Twin Aft Engine / Reactor Nacelles + Central Engineering Bay
    rawRects.push({ x: fp.x, y: midY - Math.round(spineH * 0.5), w: engW, h: spineH });
    rawRects.push({ x: fp.x + Math.round(engW * 0.12), y: midY - Math.round(spineH * 0.5) - engH, w: Math.round(engW * 0.88), h: engH });
    rawRects.push({ x: fp.x + Math.round(engW * 0.12), y: midY + Math.round(spineH * 0.5), w: Math.round(engW * 0.88), h: engH });
  } else if (archetype === "bunker_vault") {
    // Subterranean Reinforced Blast-Door Facility: Entry Airlock -> Central Command Hub ->
    // Flanking Lab / Barracks / Generator wings + Sealed Rear Vault!
    const midY = fp.y + Math.round(fp.h * 0.5);
    const entryW = Math.round(fp.w * 0.18);
    const entryH = Math.round(fp.h * 0.30);
    const hubW = Math.round(fp.w * 0.44);
    const hubH = Math.round(fp.h * 0.42);
    const sideH = Math.round((fp.h - hubH) * 0.5);
    const vaultW = fp.w - entryW - hubW;
    const vaultH = Math.round(fp.h * 0.52);
    // Entry Airlock Vestibule (West)
    rawRects.push({ x: fp.x, y: midY - Math.round(entryH * 0.5), w: entryW, h: entryH });
    // Central Command Hub
    rawRects.push({ x: fp.x + entryW, y: midY - Math.round(hubH * 0.5), w: hubW, h: hubH, isHero: true });
    // North & South Wing Chambers
    const hw = Math.round(hubW * 0.5);
    rawRects.push({ x: fp.x + entryW, y: midY - Math.round(hubH * 0.5) - sideH, w: hw, h: sideH });
    rawRects.push({ x: fp.x + entryW + hw, y: midY - Math.round(hubH * 0.5) - sideH, w: hubW - hw, h: sideH });
    rawRects.push({ x: fp.x + entryW, y: midY + Math.round(hubH * 0.5), w: hw, h: sideH });
    rawRects.push({ x: fp.x + entryW + hw, y: midY + Math.round(hubH * 0.5), w: hubW - hw, h: sideH });
    // Reinforced Vault Chamber (East)
    rawRects.push({ x: fp.x + entryW + hubW, y: midY - Math.round(vaultH * 0.5), w: vaultW, h: vaultH });
  } else if (archetype === "h_estate") {
    const wingW = Math.round(fp.w * (0.28 + rand() * 0.06));
    const bridgeH = Math.round(fp.h * (0.46 + rand() * 0.14));
    const bridgeY = fp.y + Math.round((fp.h - bridgeH) * (0.35 + rand() * 0.3));
    rawRects.push({ x: fp.x + wingW, y: bridgeY, w: fp.w - wingW * 2, h: bridgeH, isHero: true });
    rawRects.push(...bspSplit({ x: fp.x, y: fp.y, w: wingW, h: fp.h }, 2, 95, 95, rand));
    rawRects.push(...bspSplit({ x: fp.x + fp.w - wingW, y: fp.y, w: wingW, h: fp.h }, 2, 95, 95, rand));
  } else {
    // Full BSP compound: 6-8 completely unique asymmetric rooms
    const pieces = bspSplit(fp, 3, 88, 76, rand);
    let largestIdx = 0;
    for (let i = 1; i < pieces.length; i++) {
      if (pieces[i].w * pieces[i].h > pieces[largestIdx].w * pieces[largestIdx].h) largestIdx = i;
    }
    pieces.forEach((p, idx) => rawRects.push({ ...p, isHero: idx === largestIdx }));
  }

  // Seed-driven horizontal/vertical mirroring for 4x more visual silhouette diversity!
  const flipX = rand() > 0.5;
  const flipY = rand() > 0.5;
  const transformed = rawRects.map((r) => ({
    ...r,
    x: flipX ? Math.round(fp.x + fp.w - (r.x - fp.x + r.w)) : Math.round(r.x),
    y: flipY ? Math.round(fp.y + fp.h - (r.y - fp.y + r.h)) : Math.round(r.y),
    w: Math.round(r.w),
    h: Math.round(r.h),
  }));

  // Assign authentic varied room roles using a floor-specific RNG so structural
  // elements (footprint, stairwell) stay vertically aligned across Cellar/Ground/Upper.
  const roleRand = random(`${seed}:${style}:roles:${floor}:v4`);
  const { hero, secondary } = rolePoolFor(style, floor);
  // Keep secondary[0] guaranteed as the first non-hero room (e.g. temple sanctuary, manor dining)
  const shuffledRoles = [secondary[0], ...secondary.slice(1)];
  for (let i = shuffledRoles.length - 1; i > 1; i--) {
    const j = 1 + Math.floor(roleRand() * i);
    [shuffledRoles[i], shuffledRoles[j]] = [shuffledRoles[j], shuffledRoles[i]];
  }

  let secIdx = 0;
  const rooms: FloorRoom[] = transformed.map((r, idx) => {
    if (r.isCourtyard) {
      return { id: `r_${idx}`, kind: "courtyard", x: r.x, y: r.y, w: r.w, h: r.h, isPublic: true, isExteriorOpen: true };
    }
    if (r.isHero) {
      return { id: `r_${idx}`, kind: hero, x: r.x, y: r.y, w: r.w, h: r.h, isPublic: true };
    }
    const kind = shuffledRoles[secIdx % shuffledRoles.length];
    secIdx++;
    return {
      id: `r_${idx}`,
      kind,
      x: r.x,
      y: r.y,
      w: r.w,
      h: r.h,
      isPublic: kind === "common_room" || kind === "dining" || kind === "gallery" || kind === "vestibule",
    };
  });

  // Guarantee upper-floor taverns have guest bedrooms if the BSP split produced fewer
  if (style === "tavern" && floor > 0) {
    for (const r of rooms) {
      if (r.kind !== hero && r.kind !== "bedroom" && r.kind !== "master_suite") {
        const bedCount = rooms.filter((x) => x.kind === "bedroom" || x.kind === "master_suite").length;
        if (bedCount < 5) r.kind = "bedroom";
      }
    }
  }

  const heroRoom = rooms.find((r) => r.kind === hero) ?? rooms[0];
  const stairRand = random(`${seed}:${style}:stairs-v4`);
  const spiral = style === "keep" || style === "temple" || stairRand() > 0.65;
  // Place stairwell cleanly below the 3/4 north wall strip in a non-blocking corner
  const stairW = spiral ? 36 : 40;
  const stairH = spiral ? 36 : 46;
  const stairs: StairCore[] = [
    {
      x: Math.round(heroRoom.x + (stairRand() > 0.5 ? 16 : Math.max(16, heroRoom.w - stairW - 16))),
      y: Math.round(heroRoom.y + Math.max(40, heroRoom.h - stairH - 18)),
      w: stairW,
      h: stairH,
      spiral,
      direction: floor < 0 ? "up" : floor > 0 ? "down" : "both",
    },
  ];

  // Single authoritative north-wall hearth per heated hero/kitchen room (never duplicated with furniture stoves!)
  const hearths: HearthAnchor[] = [];
  if (style !== "bunker" && style !== "station") {
    hearths.push({
      x: Math.round(heroRoom.x + heroRoom.w * 0.74 - 16),
      y: Math.round(heroRoom.y + roomNorthWallH(heroRoom)),
      w: 32,
      h: 22,
      wall: "n",
    });
    const kitchen = rooms.find((r) => r.kind === "kitchen" && r.id !== heroRoom.id);
    if (kitchen && kitchen.w >= 95) {
      hearths.push({
        x: Math.round(kitchen.x + kitchen.w * 0.5 - 15),
        y: Math.round(kitchen.y + roomNorthWallH(kitchen)),
        w: 30,
        h: 20,
        wall: "n",
      });
    }
  }

  const minRX = Math.min(...rooms.map((r) => r.x));
  const minRY = Math.min(...rooms.map((r) => r.y));
  const maxRX = Math.max(...rooms.map((r) => r.x + r.w));
  const maxRY = Math.max(...rooms.map((r) => r.y + r.h));
  const turrets: Turret[] =
    style === "keep"
      ? [
          { x: minRX, y: minRY, r: 22 },
          { x: maxRX, y: minRY, r: 22 },
          { x: minRX, y: maxRY, r: 22 },
          { x: maxRX, y: maxRY, r: 22 },
        ]
      : [];

  const pillars: Array<{ x: number; y: number; r: number }> = [];
  if (heroRoom.w >= 190 && heroRoom.h >= 150) {
    pillars.push(
      { x: heroRoom.x + 34, y: heroRoom.y + heroRoom.h - 32, r: 5 },
      { x: heroRoom.x + heroRoom.w - 34, y: heroRoom.y + heroRoom.h - 32, r: 5 },
    );
  }

  return {
    style,
    floor,
    footprint: fp,
    rooms,
    doors: buildConnectedDoors(rooms, rand),
    windows: buildExteriorWindows(rooms, floor),
    stairs,
    hearths,
    turrets,
    pillars,
  };
}
