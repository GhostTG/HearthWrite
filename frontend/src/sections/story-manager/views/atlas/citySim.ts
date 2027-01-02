import { H, random, W, type Point } from "./engine";
import { parseParentGeoContext, type ParentGeoContext } from "./mapModel";
import type { CityStyle } from "./presets";
import { computeVoronoi, polygonCentroid, type Polygon } from "./voronoi";

export type WardRole =
  | "none"
  | "water"
  | "docks"
  | "citadel"
  | "market"
  | "cathedral"
  | "noble"
  | "artisan"
  | "park"
  | "suburb"
  | "field";

export type ArterialRoad = {
  points: Point[];
  gatePoint?: Point;
};

export type CitySimulation = {
  style: CityStyle;
  paletteIndex: number;
  coreX: number;
  coreY: number;
  hillX: number;
  hillY: number;
  riverAngle: number;
  riverPhase: number;
  riverBend: number;
  riverWidth: number;
  baySide: number;
  sites: Point[];
  cells: Polygon[];
  roles: WardRole[];
  elevation: number[];
  wallEdges: Array<[Point, Point]>;
  arterials: ArterialRoad[];
  bridges: Array<{ p: Point; angle: number; span: number }>;
  piers: Array<{ start: Point; end: Point }>;
  parentGeo?: ParentGeoContext;
  isWater: (pt: Point) => boolean;
  riverWorld: (lx: number, ly: number) => Point;
  riverCurveY: (lx: number) => number;
};

function edgeKey(a: Point, b: Point): string {
  const k1 = `${Math.round(a[0] * 2)},${Math.round(a[1] * 2)}`;
  const k2 = `${Math.round(b[0] * 2)},${Math.round(b[1] * 2)}`;
  return k1 < k2 ? `${k1}|${k2}` : `${k2}|${k1}`;
}

function pointToSegDist(p: Point, a: Point, b: Point): number {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const lenSq = dx * dx + dy * dy;
  if (lenSq < 1e-4) return Math.hypot(p[0] - a[0], p[1] - a[1]);
  const t = Math.max(0, Math.min(1, ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / lenSq));
  return Math.hypot(p[0] - (a[0] + dx * t), p[1] - (a[1] + dy * t));
}

function segmentCrosses(a: Point, b: Point, c: Point, d: Point): Point | null {
  const rX = b[0] - a[0];
  const rY = b[1] - a[1];
  const sX = d[0] - c[0];
  const sY = d[1] - c[1];
  const denom = rX * sY - rY * sX;
  if (Math.abs(denom) < 1e-6) return null;
  const qpX = c[0] - a[0];
  const qpY = c[1] - a[1];
  const t = (qpX * sY - qpY * sX) / denom;
  const u = (qpX * rY - qpY * rX) / denom;
  if (t >= 0 && t <= 1 && u >= 0 && u <= 1) {
    return [a[0] + t * rX, a[1] + t * rY];
  }
  return null;
}

/**
 * Functional Urbanism Engine:
 * Generates a terrain-anchored, historically layered city with:
 * - Site anchor (river ford, sheltered bay, acropolis hill, crossroads, or canal hub)
 * - Functional ward zoning (citadel on high ground, docks strictly on waterfront,
 *   market at arterial hub, cathedral nearby, noble estates near citadel, artisan core,
 *   and ribbon suburbs clustering along outgoing highways)
 * - Terrain-anchored walls (stopping cleanly at water) + fortified gatehouses on arterials
 * - Bridges over rivers/canals and timber piers along harbor quays
 */
function resolveCityGeo(raw?: ParentGeoContext | Record<string, string>): ParentGeoContext | undefined {
  if (!raw) return undefined;
  return typeof (raw as ParentGeoContext).parentMapId === "number"
    ? (raw as ParentGeoContext)
    : parseParentGeoContext(raw as Record<string, string>);
}

export function simulateCity(
  seed: string,
  style: CityStyle,
  preview = false,
  parentGeoInput?: ParentGeoContext | Record<string, string>,
): CitySimulation {
  const parentGeo = resolveCityGeo(parentGeoInput);
  const rand = random(`${seed}:${style}:urban-v3`);
  const basePaletteIndex = Math.floor(rand() * 4);
  const paletteIndex =
    parentGeo?.parentClimate === "arid" || parentGeo?.parentBiome === "desert" || parentGeo?.parentBiome === "badlands"
      ? 2
      : parentGeo?.parentClimate === "cold" || parentGeo?.parentBiome === "glacier" || parentGeo?.parentBiome === "tundra"
        ? 1
        : parentGeo?.parentClimate === "tropical" || parentGeo?.parentBiome === "rainforest"
          ? 3
          : basePaletteIndex;

  const hasInheritedCoast = Boolean(parentGeo?.hasCoast);
  const hasInheritedRiver = Boolean(parentGeo?.hasRiver);
  const hasCoastalWater = style === "coastal_bay" || hasInheritedCoast;
  const hasRiverWater = style === "river_port" || (hasInheritedRiver && style !== "canal_city");
  const parentElev = parentGeo?.parentElevation;

  const coreX = W * (0.36 + rand() * 0.28);
  const coreY = H * (0.36 + rand() * 0.28);
  const cityRot = rand() * Math.PI;
  const cRotCos = Math.cos(cityRot);
  const cRotSin = Math.sin(cityRot);
  const scaleFactor = 0.78 + rand() * 0.44;

  // Water geometry (angle, meander, bay orientation)
  const riverAngle = rand() * Math.PI;
  const riverPhase = rand() * Math.PI * 2;
  const riverBend = 18 + rand() * 52;
  const riverWidth = 30 + rand() * 46;
  const baySide = Math.floor(rand() * 4);
  const adjCoreX = hasInheritedCoast && style !== "coastal_bay"
    ? (baySide === 1 ? Math.max(coreX, W * 0.56) : baySide === 2 ? Math.min(coreX, W * 0.44) : coreX)
    : coreX;
  const adjCoreY = hasInheritedCoast && style !== "coastal_bay"
    ? (baySide === 0 ? Math.max(coreY, H * 0.54) : baySide === 3 ? Math.min(coreY, H * 0.46) : coreY)
    : coreY;

  const ca = Math.cos(riverAngle);
  const sa = Math.sin(riverAngle);
  const riverLocal = (x: number, y: number): Point => {
    const dx = x - coreX;
    const dy = y - coreY;
    return [dx * ca + dy * sa, -dx * sa + dy * ca];
  };
  const riverWorld = (lx: number, ly: number): Point => [
    coreX + lx * ca - ly * sa,
    coreY + lx * sa + ly * ca,
  ];
  const riverCurveY = (lx: number) => Math.sin(lx / 145 + riverPhase) * riverBend;

  const isWater = (pt: Point): boolean => {
    if (style === "canal_city") {
      const [lx, ly] = riverLocal(pt[0], pt[1]);
      const mainCanal = Math.abs(ly - Math.sin(lx / 130 + riverPhase) * 30) < 20;
      const crossCanal1 = Math.abs(lx - 108 + Math.sin(ly / 95) * 16) < 15;
      const crossCanal2 = Math.abs(lx + 112 + Math.cos(ly / 100) * 16) < 15;
      if (mainCanal || crossCanal1 || crossCanal2) return true;
    }
    if (hasRiverWater) {
      const [lx, ly] = riverLocal(pt[0], pt[1]);
      if (Math.abs(ly - riverCurveY(lx)) < riverWidth * 0.56) return true;
    }
    if (hasCoastalWater) {
      const wave = Math.sin((baySide < 2 ? pt[0] : pt[1]) / 155 + riverPhase) * 32;
      if (baySide === 0 && pt[1] > H * 0.67 + wave) return true;
      if (baySide === 1 && pt[0] > W * 0.70 + wave) return true;
      if (baySide === 2 && pt[0] < W * 0.30 + wave) return true;
      if (baySide === 3 && pt[1] < H * 0.33 + wave) return true;
    }
    return false;
  };

  // Defensible acropolis / high-ground hill (offset inland away from water!)
  let hillX = coreX + (rand() - 0.5) * 140;
  let hillY = coreY + (rand() - 0.5) * 110;
  if (hasCoastalWater) {
    hillX = baySide === 1 ? coreX - 110 : baySide === 2 ? coreX + 110 : coreX + (rand() - 0.5) * 90;
    hillY = baySide === 0 ? coreY - 95 : baySide === 3 ? coreY + 95 : coreY + (rand() - 0.5) * 80;
  } else if (hasRiverWater) {
    // Place acropolis overlooking one bank of the river
    const [hx, hy] = riverWorld((rand() - 0.5) * 80, (rand() < 0.5 ? -1 : 1) * (riverWidth * 0.9 + 55));
    hillX = Math.max(120, Math.min(W - 120, hx));
    hillY = Math.max(90, Math.min(H - 90, hy));
  }
  const elevAt = (pt: Point): number => {
    if (isWater(pt)) return 0;
    const dHill = Math.hypot((pt[0] - hillX) / 210, (pt[1] - hillY) / 170);
    const base = Math.max(0.05, Math.min(1, 1 - dHill * 0.72));
    if (parentElev === undefined) return base;
    const elevBias = (parentElev - 0.35) * 0.35;
    return Math.max(0.05, Math.min(1, base + elevBias));
  };

  // Generate Voronoi seeds adapted to the selected urban morphology
  const isGridMorph = style === "planned_grid" || style === "metropolitan";
  const isDenseMorph = style === "metropolitan";
  const isVillageMorph = style === "crossroads";
  const totalSeeds = preview
    ? 76
    : isDenseMorph
      ? 186
      : isVillageMorph
        ? 86
        : Math.round(112 + rand() * 68);
  const seeds: Point[] = [[coreX, coreY], [hillX, hillY]];

  if (isGridMorph) {
    // Orthogonal planned street grid (Roman castrum, colonial grid, or dense metropolitan avenues)
    const cols = isDenseMorph ? 13 : 10;
    const rows = isDenseMorph ? 9 : 7;
    const cellW = (W * 0.78) / cols;
    const cellH = (H * 0.78) / rows;
    const startX = W * 0.11;
    const startY = H * 0.11;
    const jitter = isDenseMorph ? 4 : 7;
    for (let r = 0; r < rows; r++) {
      for (let c = 0; c < cols; c++) {
        const gx = startX + (c + 0.5) * cellW + (rand() - 0.5) * jitter;
        const gy = startY + (r + 0.5) * cellH + (rand() - 0.5) * jitter;
        if (Math.hypot(gx - coreX, gy - coreY) > 18) {
          seeds.push([gx, gy]);
        }
      }
    }
  } else {
    for (let i = 2; i < totalSeeds; i++) {
      if (i < totalSeeds * (style === "hillside" ? 0.76 : 0.68)) {
        const a = rand() * Math.PI * 2;
        const r = Math.pow(rand(), style === "fortress" ? 0.65 : 0.72) * (240 * scaleFactor);
        const sx = coreX + Math.cos(a) * r * 1.12;
        const sy = coreY + Math.sin(a) * r * 0.88;
        if (sx > 14 && sx < W - 14 && sy > 14 && sy < H - 14) seeds.push([sx, sy]);
      } else {
        seeds.push([14 + rand() * (W - 28), 14 + rand() * (H - 28)]);
      }
    }
  }

  const { sites, cells } = computeVoronoi(seeds, 0, 0, W, H, isGridMorph ? 0 : 1);

  // Build 4-6 regional arterial highways converging on the city hub (cardinal for grid/metro, organic for medieval)
  const roadCount = isGridMorph ? 4 : style === "crossroads" ? 5 : style === "walled_radial" || style === "fortress" ? 4 + Math.floor(rand() * 2) : 4;
  const arterials: ArterialRoad[] = [];
  const baseAngle = isGridMorph ? 0 : rand() * Math.PI * 2;
  for (let r = 0; r < roadCount; r++) {
    const a = isGridMorph
      ? (r / 4) * Math.PI * 2
      : baseAngle + (r / roadCount) * Math.PI * 2 + (rand() - 0.5) * 0.42;
    const endX = coreX + Math.cos(a) * 620;
    const endY = coreY + Math.sin(a) * 460;
    // Skip arterial roads that plunge straight into the ocean in coastal cities
    const midPt: Point = [coreX + Math.cos(a) * 260, coreY + Math.sin(a) * 210];
    if (hasCoastalWater && isWater(midPt)) continue;
    const bend = isGridMorph ? 0 : (rand() - 0.5) * 46;
    const perpX = -Math.sin(a);
    const perpY = Math.cos(a);
    const pts: Point[] = [];
    const steps = 16;
    for (let s = 0; s <= steps; s++) {
      const t = s / steps;
      const wave = Math.sin(t * Math.PI) * bend;
      pts.push([
        coreX + (endX - coreX) * t + perpX * wave,
        coreY + (endY - coreY) * t + perpY * wave,
      ]);
    }
    arterials.push({ points: pts });
  }

  const distToArterial = (pt: Point): number => {
    let best = Infinity;
    for (const road of arterials) {
      for (let i = 1; i < road.points.length; i++) {
        const d = pointToSegDist(pt, road.points[i - 1], road.points[i]);
        if (d < best) best = d;
      }
    }
    return best;
  };

  // Step 1: Classify baseline urban / suburb / field / water
  const isWalledType = style === "walled_radial" || style === "fortress";
  const urbanRadiusX = (isDenseMorph ? 390 : style === "planned_grid" ? 320 : isWalledType ? 225 : style === "crossroads" ? 185 : 295) * scaleFactor * (0.88 + rand() * 0.24);
  const urbanRadiusY = (isDenseMorph ? 275 : style === "planned_grid" ? 235 : isWalledType ? 175 : style === "crossroads" ? 145 : 225) * scaleFactor * (0.86 + rand() * 0.24);
  const lobeHarmonic = 2 + Math.floor(rand() * 3);

  const elevation = sites.map((s) => elevAt(s));
  const roles: WardRole[] = cells.map((cell, idx) => {
    if (cell.length < 3) return "none";
    const c = sites[idx];
    if (isWater(c)) return "water";
    const dx = c[0] - coreX;
    const dy = c[1] - coreY;
    const ux = dx * cRotCos + dy * cRotSin;
    const uy = -dx * cRotSin + dy * cRotCos;
    const dist = Math.hypot(ux / urbanRadiusX, uy / urbanRadiusY);
    const organicThresh = 0.88 + Math.sin(Math.atan2(uy, ux) * lobeHarmonic + riverPhase) * 0.18;
    if (dist < organicThresh) return "artisan";
    // Ribbon suburbs strictly cluster along outgoing arterial highways outside the urban core!
    const roadDist = distToArterial(c);
    if (dist < organicThresh + 0.42 && roadDist < 42) return "suburb";
    if (dist < organicThresh + 0.16 && rand() < 0.25) return "suburb";
    return "field";
  });

  // Helper: check if an urban cell touches water along any vertex or near its centroid
  const touchesWater = (idx: number): boolean => {
    const cell = cells[idx];
    if (!cell || cell.length < 3) return false;
    for (const v of cell) {
      if (isWater(v)) return true;
    }
    const [cx, cy] = polygonCentroid(cell);
    for (let a = 0; a < 8; a++) {
      const ang = (a / 8) * Math.PI * 2;
      if (isWater([cx + Math.cos(ang) * 26, cy + Math.sin(ang) * 26])) return true;
    }
    return false;
  };

  // Step 2: Assign Functional District Roles!
  // 2a. Market Plaza: dry urban cell closest to coreX/coreY (arterial junction)
  let marketIdx = -1;
  let bestMarketD = Infinity;
  for (let i = 0; i < roles.length; i++) {
    if (roles[i] !== "artisan") continue;
    const d = Math.hypot(sites[i][0] - coreX, sites[i][1] - coreY);
    if (d < bestMarketD) { bestMarketD = d; marketIdx = i; }
  }
  if (marketIdx >= 0) roles[marketIdx] = "market";

  // 2b. Citadel / Inner Keep: highest-elevation dry urban cell (distinct from market)
  let citadelIdx = -1;
  let bestElev = -1;
  for (let i = 0; i < roles.length; i++) {
    if (roles[i] !== "artisan") continue;
    if (elevation[i] > bestElev) { bestElev = elevation[i]; citadelIdx = i; }
  }
  if (citadelIdx >= 0) roles[citadelIdx] = "citadel";

  // 2c. Cathedral / Grand Temple: prominent inner ward close to market & citadel
  let cathedralIdx = -1;
  let bestCathD = Infinity;
  for (let i = 0; i < roles.length; i++) {
    if (roles[i] !== "artisan") continue;
    const d = Math.hypot(sites[i][0] - coreX, sites[i][1] - coreY);
    if (d > 35 && d < bestCathD) { bestCathD = d; cathedralIdx = i; }
  }
  if (cathedralIdx >= 0) roles[cathedralIdx] = "cathedral";

  // 2d. Waterfront Docks & Warehouses: urban cells touching water in port/coastal/canal cities!
  const piers: Array<{ start: Point; end: Point }> = [];
  if (hasRiverWater || hasCoastalWater || style === "canal_city") {
    for (let i = 0; i < roles.length; i++) {
      if (roles[i] !== "artisan" && !(hasInheritedCoast && (roles[i] === "suburb" || roles[i] === "field") && Math.hypot(sites[i][0] - adjCoreX, sites[i][1] - adjCoreY) < 260)) continue;
      if (touchesWater(i)) {
        roles[i] = "docks";
        // Project a timber pier anchored flush onto the exact shoreline (binary-searched between dry centroid and wet vertex)
        const cell = cells[i];
        const [cx, cy] = polygonCentroid(cell);
        for (const v of cell) {
          if (isWater(v)) {
            let lo = 0;
            let hi = 1;
            for (let step = 0; step < 7; step++) {
              const mid = (lo + hi) * 0.5;
              const mp: Point = [cx + (v[0] - cx) * mid, cy + (v[1] - cy) * mid];
              if (isWater(mp)) hi = mid;
              else lo = mid;
            }
            const sx = cx + (v[0] - cx) * hi;
            const sy = cy + (v[1] - cy) * hi;
            const dx = v[0] - cx;
            const dy = v[1] - cy;
            const len = Math.hypot(dx, dy) || 1;
            const start: Point = [sx - (dx / len) * 5, sy - (dy / len) * 5];
            const end: Point = [sx + (dx / len) * 16, sy + (dy / len) * 16];
            if (isWater(end)) {
              piers.push({ start, end });
              break;
            }
          }
        }
      }
    }
  }

  // 2e. Noble Quarter (elevated wards surrounding citadel/cathedral) & Civic Parks
  const parkChance =
    parentGeo?.parentClimate === "tropical" || parentGeo?.parentBiome === "forest" || parentGeo?.parentBiome === "rainforest"
      ? 0.16
      : parentGeo?.parentClimate === "arid" || parentGeo?.parentBiome === "desert"
        ? 0.04
        : 0.09;
  const citPt = citadelIdx >= 0 ? sites[citadelIdx] : [hillX, hillY];
  for (let i = 0; i < roles.length; i++) {
    if (roles[i] !== "artisan") continue;
    const dCit = Math.hypot(sites[i][0] - citPt[0], sites[i][1] - citPt[1]);
    if (dCit < 105 && elevation[i] > 0.55) {
      roles[i] = "noble";
    } else if (rand() < parkChance) {
      roles[i] = "park";
    }
  }

  // Step 3: Extract Terrain-Anchored Curtain Wall (outer boundary of inner urban core, skipping water edges!)
  const isInnerUrban = (role: WardRole) =>
    role === "artisan" || role === "noble" || role === "citadel" || role === "market" || role === "cathedral" || role === "park" || role === "docks";

  const edgeCounts = new Map<string, { a: Point; b: Point; count: number }>();
  for (let i = 0; i < cells.length; i++) {
    if (!isInnerUrban(roles[i])) continue;
    const cell = cells[i];
    for (let e = 0; e < cell.length; e++) {
      const a = cell[e];
      const b = cell[(e + 1) % cell.length];
      const k = edgeKey(a, b);
      const prev = edgeCounts.get(k);
      if (prev) prev.count += 1;
      else edgeCounts.set(k, { a, b, count: 1 });
    }
  }

  const wallEdges: Array<[Point, Point]> = [];
  for (const { a, b, count } of edgeCounts.values()) {
    if (count !== 1) continue;
    const mid: Point = [(a[0] + b[0]) * 0.5, (a[1] + b[1]) * 0.5];
    // Anchor walls cleanly at riverbanks/coastlines — never float walls across open water!
    if (isWater(mid)) continue;
    wallEdges.push([a, b]);
  }

  // Locate fortified Gatehouses where arterial highways intersect the Curtain Wall
  for (const road of arterials) {
    for (let s = 1; s < road.points.length && !road.gatePoint; s++) {
      for (const [wa, wb] of wallEdges) {
        const hit = segmentCrosses(road.points[s - 1], road.points[s], wa, wb);
        if (hit) {
          road.gatePoint = hit;
          break;
        }
      }
    }
  }

  // Compute arched stone bridges across rivers/canals
  const bridges: Array<{ p: Point; angle: number; span: number }> = [];
  if (hasRiverWater) {
    for (const bx of [-125, 0, 125]) {
      const p = riverWorld(bx, riverCurveY(bx));
      if (p[0] > 50 && p[0] < W - 50 && p[1] > 40 && p[1] < H - 40) {
        bridges.push({ p, angle: riverAngle + Math.PI / 2, span: riverWidth * 1.15 });
      }
    }
  } else if (style === "canal_city") {
    for (const bx of [-150, -35, 70, 165]) {
      const p = riverWorld(bx, Math.sin(bx / 130 + riverPhase) * 30);
      if (p[0] > 40 && p[0] < W - 40 && p[1] > 36 && p[1] < H - 36) {
        bridges.push({ p, angle: riverAngle + Math.PI / 2, span: 44 });
      }
    }
  }

  return {
    style,
    paletteIndex,
    coreX,
    coreY,
    hillX,
    hillY,
    riverAngle,
    riverPhase,
    riverBend,
    riverWidth,
    baySide,
    sites,
    cells,
    roles,
    elevation,
    wallEdges,
    arterials,
    bridges,
    piers,
    ...(parentGeo ? { parentGeo } : {}),
    isWater,
    riverWorld,
    riverCurveY,
  };
}
