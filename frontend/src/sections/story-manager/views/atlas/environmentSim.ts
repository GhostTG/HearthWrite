import { H, noise2D, random, W, type Point } from "./engine";
import { parseParentGeoContext, type ParentGeoContext, type WorldSetting } from "./mapModel";

/* ============================================================================
   HearthWrite Environment Map Simulation (Shared Data for 2D, 2.5D, 3D)
   Covers localized explorable environments: caverns, crystal grottos, mines,
   forest glades, ruins, mountain passes, desert oases, battlefields, industrial.
   Upgraded with 3 distinct macro-topology archetypes per biome, river-first
   generation, smooth terrain-following entry-to-exit pathing, automatic
   river-crossing bridges, and path-aware prop placement.
============================================================================ */

export const ENVIRONMENT_STYLES = [
  ["crystal_grotto", "Crystal River Cavern"],
  ["mine_network", "Subterranean Mine"],
  ["forest_glade", "Forest Ruins & River"],
  ["mountain_pass", "Highland Pass"],
  ["desert_oasis", "Desert Oasis & Ruins"],
  ["battlefield", "Shattered Battlefield"],
  ["coastline", "Rocky Coastline"],
  ["industrial", "Abandoned Works"],
] as const;

export type EnvironmentStyle = typeof ENVIRONMENT_STYLES[number][0];

export function environmentStyleOf(raw: string | undefined): EnvironmentStyle {
  return ENVIRONMENT_STYLES.find(([id]) => id === raw)?.[0] ?? "crystal_grotto";
}

export type EnvChamber = {
  id: number;
  x: number; // 0..W
  y: number; // 0..H
  rx: number;
  ry: number;
  carved: boolean;
  role: "grotto" | "ruin_hall" | "camp" | "shrine" | "clearing" | "pit";
};

export type EnvPath = {
  points: Point[];
  kind: "tunnel" | "rail" | "trail" | "bridge";
  width: number;
};

export type EnvProp = {
  x: number;
  y: number;
  r: number;
  rot: number;
  kind:
    | "crystal"
    | "tree"
    | "boulder"
    | "ruin_pillar"
    | "tent"
    | "crate"
    | "lilypad"
    | "cobweb"
    | "cart"
    | "campfire"
    | "mushroom_ring"
    | "stump"
    | "cairn"
    | "geyser";
  tint: "primary" | "secondary" | "neutral";
};

export type EnvLight = {
  x: number;
  y: number;
  radius: number;
  color: "warm" | "cyan" | "magenta" | "emerald";
  intensity: number;
};

export type EnvironmentSimulation = {
  style: EnvironmentStyle;
  setting: WorldSetting;
  isSubterranean: boolean;
  chambers: EnvChamber[];
  paths: EnvPath[];
  riverPoints: Point[];
  riverWidth: number;
  parentGeo?: ParentGeoContext;
  props: EnvProp[];
  lights: EnvLight[];
  /** Coarse elevation / cavity SDF grid for 2D shading & 2.5D/3D mesh continuity */
  cols: number;
  rows: number;
  sdf: Float32Array;
  waterDist: Float32Array;
};

function distSeg(px: number, py: number, ax: number, ay: number, bx: number, by: number): number {
  const dx = bx - ax;
  const dy = by - ay;
  const l2 = dx * dx + dy * dy || 1e-6;
  const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / l2));
  return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

function minDistToPolyline(px: number, py: number, pts: Point[]): number {
  let best = 999;
  for (let i = 1; i < pts.length; i++) {
    const d = distSeg(px, py, pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1]);
    if (d < best) best = d;
  }
  return best;
}

/** Smooth organic meander curve between two endpoints with gentle noise displacement & zero kinks. */
function buildNaturalPathPoints(
  a: Point,
  b: Point,
  meanderN: (x: number, y: number, octaves?: number) => number,
  amp: number,
  segments = 16,
): Point[] {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const len = Math.hypot(dx, dy) || 1;
  const nx = -dy / len;
  const ny = dx / len;
  const pts: Point[] = [];
  for (let i = 0; i <= segments; i++) {
    const t = i / segments;
    // Taper lateral meander cleanly to 0 at both endpoints so junctions join smoothly
    const env = Math.sin(t * Math.PI);
    const bx = a[0] + dx * t;
    const by = a[1] + dy * t;
    const offset = meanderN(bx * 0.007 + 2.1, by * 0.007 + 4.3, 2) * amp * env;
    pts.push([bx + nx * offset, by + ny * offset]);
  }
  return pts;
}

function resolveEnvGeo(raw?: ParentGeoContext | Record<string, string>): ParentGeoContext | undefined {
  if (!raw) return undefined;
  return typeof (raw as ParentGeoContext).parentMapId === "number"
    ? (raw as ParentGeoContext)
    : parseParentGeoContext(raw as Record<string, string>);
}

export function simulateEnvironment(
  seed: string,
  style: EnvironmentStyle = "crystal_grotto",
  setting: WorldSetting = "fantasy",
  preview = false,
  parentGeoInput?: ParentGeoContext | Record<string, string>,
): EnvironmentSimulation {
  const parentGeo = resolveEnvGeo(parentGeoInput);
  const rand = random(`${seed}:env-v5:${style}:${setting}`);
  for (let i = 0; i < 8; i++) rand();
  const warpN = noise2D(`${seed}:env-warp:${style}`);
  const detailN = noise2D(`${seed}:env-det:${style}`);
  const meanderN = noise2D(`${seed}:env-path:${style}`);

  const isSubterranean = style === "crystal_grotto" || style === "mine_network";
  const cols = preview ? 160 : 320;
  const rows = Math.round((cols * H) / W);

  // 4 distinct macro-topology archetypes + bank flip so regenerating ANY biome produces a genuinely new layout!
  const archetype = Math.floor(rand() * 4) as 0 | 1 | 2 | 3;
  const flipSide = rand() < 0.5;

  const parentCoast = Boolean(parentGeo?.hasCoast) && !isSubterranean;
  const parentRiver = Boolean(parentGeo?.hasRiver);
  const parentArid = parentGeo?.parentClimate === "arid" || parentGeo?.parentBiome === "desert" || parentGeo?.parentBiome === "badlands";
  const parentCold = parentGeo?.parentClimate === "cold" || parentGeo?.parentBiome === "glacier" || parentGeo?.parentBiome === "tundra";
  const parentLush = parentGeo?.parentClimate === "tropical" || parentGeo?.parentBiome === "rainforest" || parentGeo?.parentBiome === "forest" || parentGeo?.parentBiome === "marsh";
  const parentElev = parentGeo?.parentElevation;

  // 1. Generate River / Coastline / Waterway FIRST so chambers, paths, and bridges respect it
  const baseHasRiver =
    (style === "crystal_grotto" && archetype < 3) ||
    (style === "forest_glade" && archetype < 3) ||
    style === "coastline" ||
    (style === "desert_oasis" && archetype < 3) ||
    (style === "battlefield" && archetype >= 2) ||
    (style === "industrial" && archetype < 2) ||
    (style === "mountain_pass" && archetype === 0) ||
    (style === "mine_network" && archetype === 2);
  const hasRiver = parentCoast || parentRiver || (parentArid && style !== "coastline" && style !== "desert_oasis" ? false : baseHasRiver);

  const riverPoints: Point[] = [];
  const effectiveCoast = style === "coastline" || parentCoast;
  const riverWidth =
    effectiveCoast
      ? 124 + rand() * 32
      : style === "crystal_grotto"
        ? 54 + rand() * 20
        : style === "desert_oasis"
          ? archetype === 0
            ? 74
            : 44
          : 42 + rand() * 16;

  if (hasRiver) {
    const horizontal =
      (effectiveCoast && archetype < 2) ||
      (style === "crystal_grotto" && archetype === 1) ||
      (style === "forest_glade" && archetype === 2) ||
      (style === "battlefield" && archetype === 2) ||
      (style === "industrial" && archetype === 1);

    const phase = rand() * Math.PI * 2;
    const waveAmp = effectiveCoast ? 44 : 50 + rand() * 28;
    if (horizontal) {
      const startY =
        effectiveCoast
          ? H * (flipSide ? 0.22 + (rand() - 0.5) * 0.06 : 0.78 + (rand() - 0.5) * 0.06)
          : H * (0.32 + rand() * 0.36);
      const driftY = effectiveCoast ? (rand() - 0.5) * 44 : (rand() - 0.5) * H * 0.30;
      for (let s = 0; s <= 28; s++) {
        const t = s / 28;
        const x = -24 + t * (W + 48);
        const y = startY + driftY * t + Math.sin(t * Math.PI * 2.0 + phase) * waveAmp;
        riverPoints.push([x, y]);
      }
    } else {
      const startX =
        effectiveCoast
          ? W * (flipSide ? 0.16 : 0.84)
          : W * (0.28 + rand() * 0.44);
      const driftX = effectiveCoast ? (rand() - 0.5) * 56 : (rand() - 0.5) * W * 0.34;
      for (let s = 0; s <= 28; s++) {
        const t = s / 28;
        const x = startX + driftX * t + Math.sin(t * Math.PI * 1.9 + phase) * waveAmp;
        const y = -24 + t * (H + 48);
        riverPoints.push([x, y]);
      }
    }
  }

  // 2. Generate Archetype-Driven Chambers / Clearings / Focal Zones (STRICTLY river-safe!)
  const chambers: EnvChamber[] = [];
  const riverClearance = (x: number, y: number): number =>
    riverPoints.length >= 2 ? minDistToPolyline(x, y, riverPoints) : 9999;

  // Determine which side of the river a point is on so we can push colliding chambers cleanly onto dry land
  const pushToDryBank = (x: number, y: number, rx: number, ry: number): [number, number] => {
    if (riverPoints.length < 2) return [x, y];
    const minNeeded = Math.max(rx, ry) * 0.72 + riverWidth * 0.62 + 16;
    if (riverClearance(x, y) >= minNeeded) return [x, y];
    // Find closest point on river centerline
    let bestRx = riverPoints[0][0];
    let bestRy = riverPoints[0][1];
    let bestD = Infinity;
    for (const [px, py] of riverPoints) {
      const d = Math.hypot(x - px, y - py);
      if (d < bestD) {
        bestD = d;
        bestRx = px;
        bestRy = py;
      }
    }
    const dx = x - bestRx;
    const dy = y - bestRy;
    const len = Math.hypot(dx, dy);
    const nx = len > 1 ? dx / len : (x < W * 0.5 ? -1 : 1);
    const ny = len > 1 ? dy / len : 0;
    const pushedX = bestRx + nx * (minNeeded + 8);
    const pushedY = bestRy + ny * (minNeeded + 8);
    return [
      Math.max(rx + 28, Math.min(W - rx - 28, pushedX)),
      Math.max(ry + 28, Math.min(H - ry - 28, pushedY)),
    ];
  };

  const pushChamber = (
    x: number,
    y: number,
    rx: number,
    ry: number,
    carved: boolean,
    role: EnvChamber["role"],
  ) => {
    const [dx, dy] = pushToDryBank(x, y, rx, ry);
    chambers.push({
      id: chambers.length,
      x: Math.max(96, Math.min(W - 96, dx)),
      y: Math.max(88, Math.min(H - 88, dy)),
      rx,
      ry,
      carved,
      role,
    });
  };

  if (style === "crystal_grotto") {
    // 4 genuinely distinct cavern topologies per seed (Vertical River + Flipped, Horizontal River, Dry Karst Labyrinth!)
    if (archetype === 1 && riverPoints.length >= 2) {
      const midRiverY = riverPoints[Math.floor(riverPoints.length * 0.5)][1];
      const northY = Math.max(96, Math.min(midRiverY - riverWidth - 52, midRiverY * 0.48));
      const southY = Math.min(H - 96, Math.max(midRiverY + riverWidth + 52, midRiverY + (H - midRiverY) * 0.52));
      const topSanctum = flipSide;
      pushChamber(W * 0.30, topSanctum ? northY : southY, 108 + rand() * 18, 82 + rand() * 14, true, "ruin_hall");
      pushChamber(W * 0.72, topSanctum ? northY : southY, 84 + rand() * 16, 68 + rand() * 12, false, "camp");
      pushChamber(W * 0.28, topSanctum ? southY : northY, 104 + rand() * 18, 82 + rand() * 14, false, "grotto");
      pushChamber(W * 0.74, topSanctum ? southY : northY, 112 + rand() * 18, 86 + rand() * 14, false, "grotto");
    } else if (archetype === 3) {
      // Dry Multi-Chamber Karst Labyrinth (central sanctum + 4-5 radiating crystal/camp chambers!)
      pushChamber(W * (0.46 + (rand() - 0.5) * 0.12), H * (0.48 + (rand() - 0.5) * 0.12), 116 + rand() * 18, 94 + rand() * 16, true, "ruin_hall");
      const ringCount = 4 + (rand() < 0.5 ? 1 : 0);
      const baseA = rand() * Math.PI * 2;
      for (let i = 0; i < ringCount; i++) {
        const a = baseA + (i / ringCount) * Math.PI * 2 + (rand() - 0.5) * 0.35;
        const cx = W * 0.5 + Math.cos(a) * (W * (0.28 + rand() * 0.08));
        const cy = H * 0.5 + Math.sin(a) * (H * (0.28 + rand() * 0.08));
        pushChamber(cx, cy, 86 + rand() * 24, 72 + rand() * 20, false, i === 0 ? "camp" : "grotto");
      }
    } else {
      const midRiverX = riverPoints.length >= 2 ? riverPoints[Math.floor(riverPoints.length * 0.5)][0] : W * 0.52;
      const westX = Math.max(130, Math.min(midRiverX - riverWidth - 90, midRiverX * 0.5));
      const eastX = Math.min(W - 130, Math.max(midRiverX + riverWidth + 90, midRiverX + (W - midRiverX) * 0.54));
      const sanctumX = flipSide ? eastX : westX;
      const grottoX = flipSide ? westX : eastX;
      pushChamber(sanctumX, H * (0.32 + rand() * 0.24), 108 + rand() * 18, 90 + rand() * 14, true, archetype === 0 ? "ruin_hall" : "shrine");
      pushChamber(sanctumX + (rand() - 0.5) * 28, H * (0.72 + (rand() - 0.5) * 0.08), 80 + rand() * 16, 68 + rand() * 14, false, "camp");
      pushChamber(grottoX, H * (0.28 + rand() * 0.14), 102 + rand() * 18, 86 + rand() * 14, false, "grotto");
      pushChamber(grottoX + (rand() - 0.5) * 26, H * (0.72 + (rand() - 0.5) * 0.10), 108 + rand() * 18, 90 + rand() * 14, false, "grotto");
    }
  } else if (style === "mountain_pass") {
    // Winding switchback gorge or high saddle — ordered waypoints along a mountain traverse
    const count = 4 + Math.floor(rand() * 2);
    for (let i = 0; i < count; i++) {
      const t = i / (count - 1);
      const zig = archetype === 0 ? Math.sin(t * Math.PI * 2.2) * H * 0.22 : (i % 2 === 0 ? -1 : 1) * H * 0.14;
      const x = W * (0.16 + t * 0.68);
      const y = H * 0.5 + zig + (rand() - 0.5) * 44;
      pushChamber(x, y, 86 + rand() * 24, 72 + rand() * 20, i === 1 && archetype === 1, i === 0 ? "camp" : i === count - 1 ? "shrine" : "clearing");
    }
  } else if (style === "desert_oasis") {
    if (archetype === 0) {
      // Central palm lagoon + 3 outer caravan camps / ruins
      pushChamber(W * 0.5, H * 0.5, 134 + rand() * 24, 112 + rand() * 20, false, "clearing");
      for (let i = 0; i < 3; i++) {
        const a = (i / 3) * Math.PI * 2 + rand() * 0.8;
        pushChamber(W * 0.5 + Math.cos(a) * W * 0.3, H * 0.5 + Math.sin(a) * H * 0.28, 86 + rand() * 20, 74 + rand() * 18, i === 1, i === 0 ? "camp" : "ruin_hall");
      }
    } else {
      // Canyon Wadi / Buried Crescent Ruins along a sweeping arc
      const count = 4 + Math.floor(rand() * 2);
      for (let i = 0; i < count; i++) {
        const t = i / (count - 1);
        const arc = Math.sin(t * Math.PI) * (archetype === 1 ? -H * 0.2 : H * 0.22);
        pushChamber(W * (0.16 + t * 0.68), H * 0.52 + arc, 92 + rand() * 24, 78 + rand() * 20, i === 2, i === 0 ? "camp" : i === 2 ? "ruin_hall" : "shrine");
      }
    }
  } else if (style === "battlefield") {
    // Opposing fortification lines + central contested crater/ruin
    const topY = H * (0.24 + (rand() - 0.5) * 0.06);
    const botY = H * (0.76 + (rand() - 0.5) * 0.06);
    pushChamber(W * (0.24 + rand() * 0.12), topY, 96 + rand() * 20, 74 + rand() * 16, true, "camp");
    pushChamber(W * (0.68 + rand() * 0.12), topY, 96 + rand() * 20, 74 + rand() * 16, false, "pit");
    pushChamber(W * (0.5 + (rand() - 0.5) * 0.12), H * 0.5, 118 + rand() * 24, 92 + rand() * 18, true, "ruin_hall");
    pushChamber(W * (0.28 + rand() * 0.12), botY, 96 + rand() * 20, 74 + rand() * 16, false, "pit");
    pushChamber(W * (0.72 + rand() * 0.1), botY, 96 + rand() * 20, 74 + rand() * 16, true, "camp");
  } else if (style === "coastline") {
    // Keep clearings on the landward side of the coastline
    const count = 4 + Math.floor(rand() * 2);
    let tries = 0;
    while (chambers.length < count && tries < 180) {
      tries++;
      const x = W * (0.14 + rand() * 0.72);
      const y = archetype === 0 ? H * (0.16 + rand() * 0.46) : W * 0.5 && H * (0.16 + rand() * 0.68);
      if (riverPoints.length >= 2 && minDistToPolyline(x, y, riverPoints) < riverWidth * 0.9) continue;
      if (chambers.every((c) => Math.hypot(c.x - x, c.y - y) > 155)) {
        const idx = chambers.length;
        pushChamber(x, y, 92 + rand() * 26, 78 + rand() * 22, idx === 1, idx === 0 ? "camp" : idx === 1 ? "ruin_hall" : "clearing");
      }
    }
  } else {
    // Organic archetype-varied clearings / mine shafts / industrial yards (respecting river clearance)
    const count = style === "mine_network" ? 6 + Math.floor(rand() * 3) : 4 + Math.floor(rand() * 3);
    let tries = 0;
    while (chambers.length < count && tries < 220) {
      tries++;
      const x = W * (0.14 + rand() * 0.72);
      const y = H * (0.16 + rand() * 0.68);
      if (riverPoints.length >= 2 && minDistToPolyline(x, y, riverPoints) < riverWidth * 0.78) continue;
      const minGap = style === "mine_network" ? 132 : 165;
      if (chambers.every((c) => Math.hypot(c.x - x, c.y - y) > minGap)) {
        const idx = chambers.length;
        const role: EnvChamber["role"] =
          idx === 0 ? "camp" : idx === 1 ? "ruin_hall" : idx % 3 === 0 ? "shrine" : style === "mine_network" ? "grotto" : "clearing";
        pushChamber(
          x,
          y,
          (style === "mine_network" ? 68 : 96) + rand() * 32,
          (style === "mine_network" ? 56 : 80) + rand() * 28,
          role === "ruin_hall" && rand() < 0.7,
          role,
        );
      }
    }
  }

  // Fallback guarantee if strict river filtering left fewer than 2 chambers
  if (chambers.length < 2) {
    pushChamber(W * 0.28, H * 0.45, 96, 82, false, "camp");
    pushChamber(W * 0.72, H * 0.55, 102, 86, true, "ruin_hall");
  }

  // 3. Build Natural, Terrain-Following Paths + Entry/Exit Trailheads + Automatic Bridges
  const paths: EnvPath[] = [];
  const mainKind: EnvPath["kind"] =
    style === "mine_network" ? "rail" : isSubterranean ? "tunnel" : "trail";
  const pathW = style === "mine_network" ? 24 : isSubterranean ? 28 : 26;

  const bridgeCenters: Point[] = [];

  const pathCrossesRiver = (a: Point, b: Point): boolean => {
    if (riverPoints.length < 2) return false;
    const pts = buildNaturalPathPoints(a, b, meanderN, 24, 14);
    return pts.some((p) => minDistToPolyline(p[0], p[1], riverPoints) < riverWidth * 0.54);
  };

  const addNaturalPath = (a: Point, b: Point, amp = 34) => {
    const pts = buildNaturalPathPoints(a, b, meanderN, amp, 20);
    paths.push({ points: pts, kind: mainKind, width: pathW });

    // Automatically detect clean bank-to-bank river crossings and anchor bridge onto BOTH dry banks!
    if (riverPoints.length >= 2) {
      let bridgeStart = -1;
      let bridgeEnd = -1;
      for (let i = 0; i < pts.length; i++) {
        const dWater = minDistToPolyline(pts[i][0], pts[i][1], riverPoints);
        if (dWater < riverWidth * 0.56) {
          if (bridgeStart < 0) bridgeStart = Math.max(0, i - 1);
          bridgeEnd = Math.min(pts.length - 1, i + 1);
        }
      }
      if (bridgeStart >= 0 && bridgeEnd > bridgeStart) {
        const p0 = pts[bridgeStart];
        const p1 = pts[bridgeEnd];
        const mx = (p0[0] + p1[0]) * 0.5;
        const my = (p0[1] + p1[1]) * 0.5;
        const tooClose = bridgeCenters.some((bc) => Math.hypot(bc[0] - mx, bc[1] - my) < 165);
        if (!tooClose) {
          bridgeCenters.push([mx, my]);
          const dx = p1[0] - p0[0];
          const dy = p1[1] - p0[1];
          const len = Math.hypot(dx, dy) || 1;
          // Extend 14px onto both dry banks so bridge physically connects bank-to-bank (never floating!)
          const ux = dx / len;
          const uy = dy / len;
          const aBank: Point = [p0[0] - ux * 14, p0[1] - uy * 14];
          const bBank: Point = [p1[0] + ux * 14, p1[1] + uy * 14];
          paths.push({
            points: [aBank, bBank],
            kind: "bridge",
            width: pathW + 6,
          });
        }
      }
    }
  };

  if (chambers.length >= 2) {
    // Primary Prim MST connecting all focal zones cleanly without awkward crossing spaghetti
    const connected = new Set<number>([0]);
    const edgeSet = new Set<string>();
    const addEdge = (a: number, b: number) => {
      const key = a < b ? `${a}-${b}` : `${b}-${a}`;
      if (edgeSet.has(key)) return;
      edgeSet.add(key);
      addNaturalPath([chambers[a].x, chambers[a].y], [chambers[b].x, chambers[b].y], style === "mine_network" ? 18 : 34);
    };

    while (connected.size < chambers.length) {
      let bestA = 0;
      let bestB = 1;
      let bestD = Infinity;
      for (const a of connected) {
        for (let b = 0; b < chambers.length; b++) {
          if (connected.has(b)) continue;
          const d = Math.hypot(chambers[a].x - chambers[b].x, chambers[a].y - chambers[b].y);
          if (d < bestD) {
            bestD = d;
            bestA = a;
            bestB = b;
          }
        }
      }
      connected.add(bestB);
      addEdge(bestA, bestB);
    }

    // Add at most 1 short natural loop (ONLY if it stays on the same bank — never create duplicate adjacent V-bridges!)
    let bestA = -1;
    let bestB = -1;
    let bestD = Infinity;
    for (let a = 0; a < chambers.length; a++) {
      for (let b = a + 1; b < chambers.length; b++) {
        if (edgeSet.has(`${a}-${b}`)) continue;
        if (pathCrossesRiver([chambers[a].x, chambers[a].y], [chambers[b].x, chambers[b].y])) continue;
        const d = Math.hypot(chambers[a].x - chambers[b].x, chambers[a].y - chambers[b].y);
        if (d < bestD) {
          bestD = d;
          bestA = a;
          bestB = b;
        }
      }
    }
    if (bestA >= 0 && bestD < 310) addEdge(bestA, bestB);

    // Add natural entry & exit trailheads curving gently toward map edges (avoiding sharp 90° elbows!)
    const leftMost = chambers.reduce((best, c) => (c.x < best.x ? c : best), chambers[0]);
    const rightMost = chambers.reduce((best, c) => (c.x > best.x ? c : best), chambers[0]);
    // Aim left entry toward a gentle diagonal rather than a hard horizontal stub
    const leftEntryY = Math.max(72, Math.min(H - 72, leftMost.y + (leftMost.y > H * 0.5 ? 54 : -54)));
    addNaturalPath([0, leftEntryY], [leftMost.x, leftMost.y], 38);
    if (style !== "coastline" || archetype === 0) {
      const rightExitY = Math.max(72, Math.min(H - 72, rightMost.y + (rightMost.y > H * 0.5 ? -44 : 44)));
      addNaturalPath([rightMost.x, rightMost.y], [W, rightExitY], 36);
    }
  }

  // 4. Compute SDF & Water Distance Grid
  const sdf = new Float32Array(cols * rows);
  const waterDist = new Float32Array(cols * rows);

  const warpScale = parentElev !== undefined ? 0.85 + parentElev * 0.55 : 1;
  for (let r = 0; r < rows; r++) {
    const wy = (r / rows) * H;
    for (let c = 0; c < cols; c++) {
      const wx = (c / cols) * W;
      const k = r * cols + c;

      const jx = (warpN(wx * 0.011 + 1.3, wy * 0.011 + 2.7, 3) * 26 + detailN(wx * 0.04, wy * 0.04, 2) * 7) * warpScale;
      const jy = (warpN(wx * 0.011 + 5.1, wy * 0.011 + 1.9, 3) * 26 + detailN(wx * 0.04 + 3, wy * 0.04 + 2, 2) * 7) * warpScale;
      const px = wx + jx;
      const py = wy + jy;

      // Smooth polynomial smin so chambers & tunnels merge into natural eroded rock caves!
      const smin = (a: number, b: number, k: number): number => {
        const h = Math.max(0, Math.min(1, 0.5 + (0.5 * (b - a)) / k));
        return b * (1 - h) + a * h - k * h * (1 - h);
      };

      let d = 999;
      for (const ch of chambers) {
        // Every cavern chamber uses smooth organic warped boundaries (ruins render as crumbling flagstones inside!)
        const cd = (Math.hypot((px - ch.x) / ch.rx, (py - ch.y) / ch.ry) - 1) * Math.min(ch.rx, ch.ry);
        d = d > 500 ? cd : smin(d, cd, 34);
      }
      for (const p of paths) {
        if (p.kind === "bridge") continue;
        for (let i = 1; i < p.points.length; i++) {
          const segD = distSeg(px, py, p.points[i - 1][0], p.points[i - 1][1], p.points[i][0], p.points[i][1]) - p.width * 1.15;
          d = smin(d, segD, 24);
        }
      }
      let wd = 999;
      if (riverPoints.length >= 2) {
        for (let i = 1; i < riverPoints.length; i++) {
          const rd = distSeg(wx + jx * 0.35, wy + jy * 0.35, riverPoints[i - 1][0], riverPoints[i - 1][1], riverPoints[i][0], riverPoints[i][1]);
          if (rd < wd) wd = rd;
        }
        if (style === "crystal_grotto") {
          const riverCarve = wd - riverWidth * 0.88;
          d = smin(d, riverCarve, 26);
        }
      }
      sdf[k] = isSubterranean ? d : Math.min(d, -14);
      waterDist[k] = wd;
    }
  }

  // 5. Place Environmental Props & Localized Light Sources (strictly respecting path clearance!)
  const props: EnvProp[] = [];
  const lights: EnvLight[] = [];

  for (const ch of chambers) {
    if (ch.role === "camp") {
      props.push({ x: ch.x - 22, y: ch.y - 12, r: 16, rot: rand() * 0.6 - 0.3, kind: "tent", tint: "primary" });
      props.push({ x: ch.x + 22, y: ch.y - 8, r: 15, rot: rand() * 0.6 - 0.3, kind: "tent", tint: "secondary" });
      props.push({ x: ch.x, y: ch.y + 12, r: 9, rot: 0, kind: "campfire", tint: "primary" });
      lights.push({ x: ch.x, y: ch.y + 12, radius: 95, color: "warm", intensity: 0.95 });
    } else if (ch.role === "ruin_hall" || ch.role === "shrine") {
      const offsets: Point[] = [
        [-ch.rx * 0.62, -ch.ry * 0.56],
        [ch.rx * 0.62, -ch.ry * 0.56],
        [-ch.rx * 0.62, ch.ry * 0.56],
        [ch.rx * 0.62, ch.ry * 0.56],
      ];
      for (const [ox, oy] of offsets) {
        props.push({ x: ch.x + ox, y: ch.y + oy, r: 8, rot: 0, kind: "ruin_pillar", tint: "neutral" });
      }
      if (style === "forest_glade" && ch.role === "shrine") {
        props.push({ x: ch.x, y: ch.y, r: 16, rot: rand() * Math.PI, kind: "mushroom_ring", tint: "primary" });
      }
      lights.push({ x: ch.x - ch.rx * 0.52, y: ch.y - ch.ry * 0.42, radius: 86, color: "warm", intensity: 0.85 });
      lights.push({
        x: ch.x + ch.rx * 0.5,
        y: ch.y + ch.ry * 0.44,
        radius: 82,
        color: style === "crystal_grotto" ? "cyan" : "warm",
        intensity: 0.78,
      });
    } else if (style === "crystal_grotto" && ch.role === "grotto") {
      // Guarantee every East Crystal Grotto chamber has 2-3 lush glowing crystal clusters + lights!
      const cCount = 2 + Math.floor(rand() * 2);
      for (let ci = 0; ci < cCount; ci++) {
        const ang = (ci / cCount) * Math.PI * 2 + rand() * 0.9;
        const cx = ch.x + Math.cos(ang) * ch.rx * 0.44;
        const cy = ch.y + Math.sin(ang) * ch.ry * 0.42;
        if (riverClearance(cx, cy) < riverWidth * 0.65) continue;
        const isMag = ci === 2 || rand() < 0.25;
        props.push({
          x: cx,
          y: cy,
          r: 13 + rand() * 8,
          rot: 0,
          kind: "crystal",
          tint: isMag ? "secondary" : "primary",
        });
        lights.push({
          x: cx,
          y: cy,
          radius: 86 + rand() * 28,
          color: isMag ? "magenta" : "cyan",
          intensity: 0.92,
        });
      }
    } else if (style === "mine_network") {
      lights.push({ x: ch.x, y: ch.y, radius: 74, color: "warm", intensity: 0.72 });
      props.push({ x: ch.x + (rand() - 0.5) * 34, y: ch.y + (rand() - 0.5) * 28, r: 8, rot: rand() * Math.PI, kind: "crate", tint: "neutral" });
    } else if (style === "mountain_pass" && ch.role === "clearing") {
      props.push({ x: ch.x + 18, y: ch.y - 10, r: 10, rot: 0, kind: "cairn", tint: "neutral" });
    }
  }

  // Add subtle warm lantern lights at subterranean bridge abutments so bridges tie into cavern lighting
  if (isSubterranean) {
    for (const p of paths) {
      if (p.kind !== "bridge" || p.points.length < 2) continue;
      lights.push({ x: p.points[0][0], y: p.points[0][1], radius: 68, color: "warm", intensity: 0.72 });
      lights.push({ x: p.points[1][0], y: p.points[1][1], radius: 68, color: style === "crystal_grotto" ? "cyan" : "warm", intensity: 0.72 });
    }
  }

  const isOnAnyPath = (x: number, y: number): boolean =>
    paths.some((p) => minDistToPolyline(x, y, p.points) < p.width * 0.95);

  // Pre-seed natural woodland grove centers for lush outdoor clustering
  const groves: Point[] = [];
  if (!isSubterranean) {
    for (let g = 0; g < 6; g++) {
      groves.push([48 + rand() * (W - 96), 48 + rand() * (H - 96)]);
    }
  }

  const baseScatter = style === "crystal_grotto" ? 46 : isSubterranean ? 34 : style === "forest_glade" ? 135 : 76;
  const scatterCount = isSubterranean
    ? baseScatter
    : parentLush
      ? Math.round(baseScatter * 1.2)
      : parentArid || parentCold
        ? Math.round(baseScatter * 0.72)
        : baseScatter;
  for (let i = 0; i < scatterCount; i++) {
    let x = 28 + rand() * (W - 56);
    let y = 28 + rand() * (H - 56);
    if (!isSubterranean && groves.length > 0 && rand() < 0.58) {
      const g = groves[Math.floor(rand() * groves.length)];
      const ang = rand() * Math.PI * 2;
      const dist = 16 + rand() * 115;
      x = Math.max(24, Math.min(W - 24, g[0] + Math.cos(ang) * dist));
      y = Math.max(24, Math.min(H - 24, g[1] + Math.sin(ang) * dist));
    }
    const col = Math.max(0, Math.min(cols - 1, Math.floor((x / W) * cols)));
    const row = Math.max(0, Math.min(rows - 1, Math.floor((y / H) * rows)));
    const k = row * cols + col;
    const d = sdf[k];
    const wd = waterDist[k];

    if (style === "crystal_grotto") {
      // Strictly inside walkable dry cavern floor near rock walls (NEVER inside solid bedrock d > -6 or water!)
      if (d < -8 && d > -34 && wd > riverWidth * 0.72 && !isOnAnyPath(x, y)) {
        const isMagenta = rand() < 0.35;
        props.push({
          x,
          y,
          r: 12 + rand() * 12,
          rot: 0,
          kind: rand() < 0.14 ? "mushroom_ring" : "crystal",
          tint: isMagenta ? "secondary" : "primary",
        });
        if (lights.length < 12 && rand() < 0.55) {
          lights.push({
            x,
            y,
            radius: 74 + rand() * 36,
            color: isMagenta ? "magenta" : "cyan",
            intensity: 0.85,
          });
        }
      }
    } else if (style === "mine_network") {
      if (d < -6 && !isOnAnyPath(x, y) && rand() < 0.5) {
        props.push({ x, y, r: 10 + rand() * 8, rot: rand() * Math.PI * 2, kind: rand() < 0.5 ? "crate" : "boulder", tint: "neutral" });
      } else if (d > -8 && d < 12 && rand() < 0.35) {
        props.push({ x, y, r: 18 + rand() * 16, rot: rand() * Math.PI * 2, kind: "cobweb", tint: "neutral" });
      }
    } else {
      // Surface environment: trees, boulders, stumps, cairns & geysers strictly avoiding paths & water!
      if (wd > riverWidth * 0.72 && !isOnAnyPath(x, y)) {
        const nearCenter = chambers.some((ch) => Math.hypot(ch.x - x, ch.y - y) < ch.rx * 0.68);
        if (!nearCenter) {
          let kind: EnvProp["kind"];
          const roll = rand();
          const highElev = (parentElev ?? 0) >= 0.55;
          if ((style === "mountain_pass" || highElev) && roll < 0.14) kind = "geyser";
          else if ((style === "mountain_pass" || highElev || parentCold) && roll < 0.28) kind = "cairn";
          else if ((style === "forest_glade" || parentLush) && roll < 0.12) kind = "stump";
          else if ((style === "forest_glade" || parentLush) && roll < 0.2) kind = "mushroom_ring";
          else if (style === "desert_oasis" || style === "mountain_pass" || parentArid || parentCold || highElev) kind = roll < 0.72 ? "boulder" : "tree";
          else kind = roll < 0.78 ? "tree" : "boulder";

          // Authentic scale per prop kind (lush varied canopies, realistically proportioned stumps & boulders)
          const propR =
            kind === "tree"
              ? 20 + rand() * 17
              : kind === "stump"
                ? 8.5 + rand() * 4
                : kind === "mushroom_ring"
                  ? 11 + rand() * 5
                  : kind === "boulder"
                    ? 11 + rand() * 7
                    : 12 + rand() * 6;

          props.push({
            x,
            y,
            r: propR,
            rot: rand() * Math.PI * 2,
            kind,
            tint: rand() < 0.5 ? "primary" : "secondary",
          });
        }
      }
    }
  }

  return {
    style,
    setting,
    isSubterranean,
    chambers,
    paths,
    riverPoints,
    riverWidth,
    ...(parentGeo ? { parentGeo } : {}),
    props,
    lights,
    cols,
    rows,
    sdf,
    waterDist,
  };
}
