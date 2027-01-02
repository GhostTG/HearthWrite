import { createTier3Rng } from "./tier3Cartography";
import type { PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import type { CityStyle } from "./presets";
import { COLS, inBounds, makeGrid, ROWS, type TileCell } from "./pixelTileMapAutoTile";
import { carveRoadLine, carveSteppedRoad, GENRE_URBAN_KITS } from "./pixelTileMapPlacement";

export type CityZoneKind = "downtown" | "commercial" | "residential" | "industrial" | "suburb";

export type PixelCityLayout = {
  style: CityStyle;
  grid: TileCell[][];
  rng: () => number;
  plazaC: number;
  plazaR: number;
  extraPlazas: Array<[number, number]>;
  parkBounds: { c0: number; c1: number; r0: number; r1: number } | null;
  wantsWall: boolean;
  wallBounds: { left: number; right: number; top: number; bot: number };
  hasWater: boolean;
  roadPolylines: Array<Array<[number, number]>>;
  waterPolylines: Array<Array<[number, number]>>;
  wallPolylines: Array<Array<[number, number]>>;
  intersections: Array<[number, number]>;
  gateCoords: Array<[number, number]>;
  zoneAt: (c: number, r: number) => CityZoneKind;
  residentialSkipRate: number;
};

/** Normalizes legacy/alias city style names onto canonical `CityStyle` values. */
export function normalizeCityStyle(raw: string | undefined): CityStyle {
  if (!raw) return "river_port";
  if (raw === "walled" || raw === "walled_old_town" || raw === "walled_radial") return "walled_radial";
  if (raw === "hilltop_citadel" || raw === "hillside") return "hillside";
  if (raw === "crossroads_town" || raw === "crossroads") return "crossroads";
  if (
    raw === "river_port" ||
    raw === "coastal_bay" ||
    raw === "canal_city" ||
    raw === "planned_grid" ||
    raw === "fortress" ||
    raw === "metropolitan"
  ) {
    return raw;
  }
  return "river_port";
}

function clampCol(c: number, margin = 0): number {
  return Math.max(margin, Math.min(COLS - 1 - margin, Math.round(c)));
}

function clampRow(r: number, margin = 0): number {
  return Math.max(margin, Math.min(ROWS - 1 - margin, Math.round(r)));
}

function carveMeanderingVerticalWater(
  grid: TileCell[][],
  baseCol: number,
  width: number,
  amp: number,
  phase: number,
  bridgeRows: readonly number[],
): Array<[number, number]> {
  const poly: Array<[number, number]> = [];
  let prevC = clampCol(baseCol, 2);
  for (let r = 0; r < ROWS; r++) {
    const locked = bridgeRows.some((br) => Math.abs(r - br) <= 1);
    const raw = baseCol + Math.round(Math.sin((r / ROWS) * Math.PI * 1.7 + phase) * amp);
    const target = Math.max(2, Math.min(COLS - 2 - width, raw));
    const center = locked ? prevC : prevC + Math.sign(target - prevC);
    const minC = Math.min(prevC, center);
    const maxC = Math.max(prevC, center) + width - 1;
    for (let c = minC; c <= maxC; c++) {
      if (inBounds(c, r)) grid[r][c].water = true;
    }
    poly.push([center + (width - 1) * 0.5, r]);
    prevC = center;
  }
  return poly;
}

function carveMeanderingHorizontalWater(
  grid: TileCell[][],
  baseRow: number,
  height: number,
  amp: number,
  phase: number,
  bridgeCols: readonly number[],
): Array<[number, number]> {
  const poly: Array<[number, number]> = [];
  let prevR = clampRow(baseRow, 2);
  for (let c = 0; c < COLS; c++) {
    const locked = bridgeCols.some((bc) => Math.abs(c - bc) <= 1);
    const raw = baseRow + Math.round(Math.sin((c / COLS) * Math.PI * 1.7 + phase) * amp);
    const target = Math.max(2, Math.min(ROWS - 2 - height, raw));
    const row = locked ? prevR : prevR + Math.sign(target - prevR);
    const minR = Math.min(prevR, row);
    const maxR = Math.max(prevR, row) + height - 1;
    for (let r = minR; r <= maxR; r++) {
      if (inBounds(c, r)) grid[r][c].water = true;
    }
    poly.push([c, row + (height - 1) * 0.5]);
    prevR = row;
  }
  return poly;
}

/** Stamps a 4-connected chamfered octagonal / polygonal curtain wall perimeter and returns its vertices. */
function stampChamferedWall(
  grid: TileCell[][],
  left: number,
  right: number,
  top: number,
  bot: number,
  chamferX: number,
  chamferY: number,
): Array<[number, number]> {
  const cx = Math.max(0, Math.min(chamferX, Math.floor((right - left - 4) * 0.5)));
  const cy = Math.max(0, Math.min(chamferY, Math.floor((bot - top - 4) * 0.5)));
  const mark = (c: number, r: number) => {
    if (inBounds(c, r) && !grid[r][c].water) grid[r][c].wall = true;
  };
  const trace = (c1: number, r1: number, c2: number, r2: number) => {
    let c = c1;
    let r = r1;
    mark(c, r);
    const sc = c2 >= c ? 1 : -1;
    const sr = r2 >= r ? 1 : -1;
    const dc = Math.abs(c2 - c);
    const dr = Math.abs(r2 - r);
    let err = dc - dr;
    while (c !== c2 || r !== r2) {
      if (c === c2) r += sr;
      else if (r === r2) c += sc;
      else if (err >= 0) {
        c += sc;
        err -= dr;
      } else {
        r += sr;
        err += dc;
      }
      mark(c, r);
    }
  };
  const verts: Array<[number, number]> = [
    [left + cx, top],
    [right - cx, top],
    [right, top + cy],
    [right, bot - cy],
    [right - cx, bot],
    [left + cx, bot],
    [left, bot - cy],
    [left, top + cy],
  ];
  for (let i = 0; i < verts.length; i++) {
    const [aC, aR] = verts[i];
    const [bC, bR] = verts[(i + 1) % verts.length];
    trace(aC, aR, bC, bR);
  }
  return [...verts, verts[0]];
}

/** Stamps a star-bastion fortress wall with protruding corner salients and optional moat. */
function stampBastionFortress(
  grid: TileCell[][],
  left: number,
  right: number,
  top: number,
  bot: number,
  addMoat: boolean,
): { wallPoly: Array<[number, number]>; moatPoly: Array<[number, number]> } {
  const inside = Array.from({ length: ROWS }, () => Array<boolean>(COLS).fill(false));
  for (let r = top; r <= bot; r++) {
    for (let c = left; c <= right; c++) {
      if (inBounds(c, r)) inside[r][c] = true;
    }
  }
  // Protruding 2x2 corner bastion salients at all 4 corners
  const salients: ReadonlyArray<readonly [number, number]> = [
    [left - 1, top - 1],
    [right, top - 1],
    [left - 1, bot],
    [right, bot],
  ];
  for (const [sc, sr] of salients) {
    for (let dr = 0; dr <= 1; dr++) {
      for (let dc = 0; dc <= 1; dc++) {
        if (inBounds(sc + dc, sr + dr)) inside[sr + dr][sc + dc] = true;
      }
    }
  }
  // Wall runs strictly along the interior boundary of `inside`
  for (let r = 1; r < ROWS - 1; r++) {
    for (let c = 1; c < COLS - 1; c++) {
      if (!inside[r][c]) continue;
      const border = !inside[r - 1][c] || !inside[r + 1][c] || !inside[r][c - 1] || !inside[r][c + 1];
      if (border) grid[r][c].wall = true;
    }
  }
  const moatPoly: Array<[number, number]> = [];
  if (addMoat) {
    for (let r = 1; r < ROWS - 1; r++) {
      for (let c = 1; c < COLS - 1; c++) {
        if (inside[r][c]) continue;
        // 1-tile glacis margin outside wall, then 2-tile defensive moat
        let minD = 99;
        for (let dr = -3; dr <= 3; dr++) {
          for (let dc = -3; dc <= 3; dc++) {
            const nr = r + dr;
            const nc = c + dc;
            if (inBounds(nc, nr) && inside[nr][nc]) {
              const d = Math.max(Math.abs(dc), Math.abs(dr));
              if (d < minD) minD = d;
            }
          }
        }
        if (minD === 2 || minD === 3) {
          grid[r][c].water = true;
        }
      }
    }
    moatPoly.push([left - 2, top - 2], [right + 2, top - 2], [right + 2, bot + 2], [left - 2, bot + 2], [left - 2, top - 2]);
  }
  const wallPoly: Array<[number, number]> = [
    [left - 1, top - 1],
    [right + 1, top - 1],
    [right + 1, bot + 1],
    [left - 1, bot + 1],
    [left - 1, top - 1],
  ];
  return { wallPoly, moatPoly };
}

function carvePlaza3x3(grid: TileCell[][], pc: number, pr: number, genre: PixelAtlasGenre): void {
  if (genre === "contemporary") return;
  for (let dr = -1; dr <= 1; dr++) {
    for (let dc = -1; dc <= 1; dc++) {
      const nc = pc + dc;
      const nr = pr + dr;
      if (inBounds(nc, nr) && !grid[nr][nc].water && !grid[nr][nc].wall) {
        grid[nr][nc].plaza = true;
        grid[nr][nc].occupied = true;
      }
    }
  }
}

function nearestWaterDist(grid: TileCell[][], c: number, r: number, maxR = 4): number {
  let best = 99;
  for (let dr = -maxR; dr <= maxR; dr++) {
    for (let dc = -maxR; dc <= maxR; dc++) {
      const nc = c + dc;
      const nr = r + dr;
      if (inBounds(nc, nr) && grid[nr][nc].water) {
        const d = Math.hypot(dc, dr);
        if (d < best) best = d;
      }
    }
  }
  return best;
}

/**
 * Generates a pure, headless, morphology-driven 2D pixel city tile grid with distinct
 * geography, street topology, fortification walls, civic plazas, and district zoning
 * across all 9 HearthWrite `CityStyle` archetypes.
 */
export function buildPixelCityLayout(
  genre: PixelAtlasGenre,
  rawStyle: CityStyle | string,
  seed: string,
): PixelCityLayout {
  const style = normalizeCityStyle(rawStyle);
  const rng = createTier3Rng(`pixel-city-v4:${seed}:${style}:${genre}`);
  for (let i = 0; i < 8; i++) rng();
  const kit = GENRE_URBAN_KITS[genre];
  const grid = makeGrid();

  const roadPolylines: Array<Array<[number, number]>> = [];
  const waterPolylines: Array<Array<[number, number]>> = [];
  const wallPolylines: Array<Array<[number, number]>> = [];
  const extraPlazas: Array<[number, number]> = [];
  let parkBounds: { c0: number; c1: number; r0: number; r1: number } | null = null;
  let wantsWall = false;
  let wallBounds = { left: 2, right: COLS - 3, top: 2, bot: ROWS - 3 };
  let plazaC = Math.floor(COLS * 0.5);
  let plazaR = Math.floor(ROWS * 0.5);
  let residentialSkipRate = 0.14;

  const addRoad = (c1: number, r1: number, c2: number, r2: number, stepped = false) => {
    if (stepped) {
      const pts = carveSteppedRoad(grid, c1, r1, c2, r2);
      if (pts.length >= 2) roadPolylines.push(pts);
    } else {
      carveRoadLine(grid, clampCol(c1), clampRow(r1), clampCol(c2), clampRow(r2));
      roadPolylines.push([[clampCol(c1), clampRow(r1)], [clampCol(c2), clampRow(r2)]]);
    }
  };

  if (style === "walled_radial") {
    const hubC = 13 + Math.floor(rng() * 4);
    const hubR = 8 + Math.floor(rng() * 3);
    plazaC = hubC;
    plazaR = hubR;
    const radC = 9 + Math.floor(rng() * 2);
    const radR = 6 + Math.floor(rng() * 2);
    wallBounds = {
      left: Math.max(2, hubC - radC),
      right: Math.min(COLS - 3, hubC + radC),
      top: Math.max(1, hubR - radR),
      bot: Math.min(ROWS - 2, hubR + radR),
    };
    wantsWall = kit.allowMedievalWalls;

    // Optional outer moat/stream flanking outside the wall on ~25% of seeds
    if (rng() < 0.28) {
      const onEast = wallBounds.right <= COLS - 5;
      if (onEast) {
        waterPolylines.push(carveMeanderingVerticalWater(grid, COLS - 2, 2, 0.8, rng() * 6.28, [hubR]));
      }
    }

    // Inner concentric chamfered ring street + 4 radial market spokes through gates!
    const inL = Math.max(wallBounds.left + 3, hubC - 5);
    const inR = Math.min(wallBounds.right - 3, hubC + 5);
    const inT = Math.max(wallBounds.top + 2, hubR - 3);
    const inB = Math.min(wallBounds.bot - 2, hubR + 3);
    const ringPts: Array<[number, number]> = [
      [inL + 1, inT], [inR - 1, inT], [inR, inT + 1], [inR, inB - 1],
      [inR - 1, inB], [inL + 1, inB], [inL, inB - 1], [inL, inT + 1], [inL + 1, inT],
    ];
    for (let i = 0; i < ringPts.length - 1; i++) {
      addRoad(ringPts[i][0], ringPts[i][1], ringPts[i + 1][0], ringPts[i + 1][1], true);
    }

    // 4 radial spokes from hub outward to map edges (slightly bent outside walls for organic feel)
    const nExitC = clampCol(hubC + Math.round((rng() - 0.5) * 4), 4);
    const sExitC = clampCol(hubC + Math.round((rng() - 0.5) * 4), 4);
    const wExitR = clampRow(hubR + Math.round((rng() - 0.5) * 3), 3);
    const eExitR = clampRow(hubR + Math.round((rng() - 0.5) * 3), 3);
    addRoad(hubC, hubR, hubC, wallBounds.top);
    addRoad(hubC, wallBounds.top, nExitC, 0, true);
    addRoad(hubC, hubR, hubC, wallBounds.bot);
    addRoad(hubC, wallBounds.bot, sExitC, ROWS - 1, true);
    addRoad(hubC, hubR, wallBounds.left, hubR);
    addRoad(wallBounds.left, hubR, 0, wExitR, true);
    addRoad(hubC, hubR, wallBounds.right, hubR);
    addRoad(wallBounds.right, hubR, COLS - 1, eExitR, true);

    if (wantsWall) {
      wallPolylines.push(stampChamferedWall(grid, wallBounds.left, wallBounds.right, wallBounds.top, wallBounds.bot, 3, 2));
    }
    residentialSkipRate = 0.12;
  } else if (style === "fortress") {
    const hubC = 14 + Math.floor(rng() * 2);
    const hubR = 9;
    plazaC = hubC;
    plazaR = hubR;
    wallBounds = { left: 6, right: COLS - 7, top: 4, bot: ROWS - 5 };
    wantsWall = kit.allowMedievalWalls;

    const { wallPoly, moatPoly } = stampBastionFortress(grid, wallBounds.left, wallBounds.right, wallBounds.top, wallBounds.bot, true);
    if (!wantsWall) {
      // Clear medieval stone wall for sci-fi/contemporary fortress, keeping moat & citadel layout
      for (let r = 0; r < ROWS; r++) for (let c = 0; c < COLS; c++) grid[r][c].wall = false;
    } else {
      wallPolylines.push(wallPoly);
    }
    if (moatPoly.length >= 2) waterPolylines.push(moatPoly);

    // Inner bailey perimeter lane + 2 or 3 fortified drawbridge causeways
    const bL = wallBounds.left + 3;
    const bR = wallBounds.right - 3;
    const bT = wallBounds.top + 2;
    const bB = wallBounds.bot - 2;
    addRoad(bL, bT, bR, bT);
    addRoad(bL, bB, bR, bB);
    addRoad(bL, bT, bL, bB);
    addRoad(bR, bT, bR, bB);
    // Main E-W causeway + S causeway (and optional N causeway)
    addRoad(0, hubR, COLS - 1, hubR);
    addRoad(hubC, hubR, hubC, ROWS - 1);
    if (rng() < 0.55) addRoad(hubC, 0, hubC, hubR);
    residentialSkipRate = 0.16;
  } else if (style === "river_port") {
    const mode = Math.floor(rng() * 3); // 0 = vert east, 1 = vert west, 2 = horiz S-curve
    const phase = rng() * Math.PI * 2;
    if (mode < 2) {
      const onEast = mode === 0;
      const baseC = onEast ? 18 + Math.floor(rng() * 4) : 6 + Math.floor(rng() * 4);
      const bR1 = 5 + Math.floor(rng() * 3);
      const bR2 = 12 + Math.floor(rng() * 3);
      const riverPoly = carveMeanderingVerticalWater(grid, baseC, 2 + (rng() < 0.4 ? 1 : 0), 1.8, phase, [bR1, bR2]);
      waterPolylines.push(riverPoly);

      // Curved waterfront quay promenade hugging the main city bank 1 tile inland!
      const bankDir = onEast ? -1 : 1;
      const quayPts: Array<[number, number]> = [];
      for (let r = 0; r < ROWS; r++) {
        let bankC = -1;
        if (onEast) {
          for (let c = 1; c < COLS - 1; c++) if (grid[r][c].water) { bankC = c - 1; break; }
        } else {
          for (let c = COLS - 2; c >= 1; c--) if (grid[r][c].water) { bankC = c + 1; break; }
        }
        if (bankC >= 1 && bankC < COLS - 1 && !grid[r][bankC].water) {
          grid[r][bankC].road = true;
          quayPts.push([bankC, r]);
          if (r > 0 && quayPts.length >= 2) {
            const prev = quayPts[quayPts.length - 2];
            if (prev[0] !== bankC) {
              const bridgeC = onEast ? Math.min(prev[0], bankC) : Math.max(prev[0], bankC);
              if (inBounds(bridgeC, r) && !grid[r][bridgeC].water) grid[r][bridgeC].road = true;
              if (inBounds(bridgeC, r - 1) && !grid[r - 1][bridgeC].water) grid[r - 1][bridgeC].road = true;
            }
          }
        }
      }
      if (quayPts.length >= 2) roadPolylines.push(quayPts);

      // 2 perpendicular bridge avenues + inland parallel avenues
      addRoad(0, bR1, COLS - 1, bR1);
      addRoad(0, bR2, COLS - 1, bR2);
      const inland1 = clampCol(baseC + bankDir * 7, 3);
      const inland2 = clampCol(baseC + bankDir * 13, 3);
      addRoad(inland1, 0, inland1, ROWS - 1);
      if (Math.abs(inland2 - inland1) >= 4) addRoad(inland2, 0, inland2, ROWS - 1);
      plazaC = inland1;
      plazaR = bR1;

      if (kit.allowMedievalWalls && genre === "fantasy" && rng() < 0.65) {
        wantsWall = true;
        wallBounds = onEast
          ? { left: 2, right: Math.max(12, baseC - 3), top: 2, bot: ROWS - 3 }
          : { left: Math.min(COLS - 13, baseC + 5), right: COLS - 3, top: 2, bot: ROWS - 3 };
        wallPolylines.push(stampChamferedWall(grid, wallBounds.left, wallBounds.right, wallBounds.top, wallBounds.bot, 2, 2));
      }
    } else {
      const baseR = 8 + Math.floor(rng() * 3);
      const bC1 = 8 + Math.floor(rng() * 4);
      const bC2 = 19 + Math.floor(rng() * 4);
      waterPolylines.push(carveMeanderingHorizontalWater(grid, baseR, 2, 1.4, phase, [bC1, bC2]));
      // North & South riverside quays + twin N-S bridge avenues
      addRoad(bC1, 0, bC1, ROWS - 1);
      addRoad(bC2, 0, bC2, ROWS - 1);
      const qN = Math.max(2, baseR - 3);
      const qS = Math.min(ROWS - 3, baseR + 4);
      addRoad(0, qN, COLS - 1, qN);
      addRoad(0, qS, COLS - 1, qS);
      plazaC = bC1;
      plazaR = qN;
    }
  } else if (style === "canal_city") {
    const phase = rng() * Math.PI * 2;
    const c1 = 8 + Math.floor(rng() * 3);
    const c2 = 19 + Math.floor(rng() * 3);
    const rMid = 8 + Math.floor(rng() * 3);
    const bR1 = Math.max(3, rMid - 4);
    const bR2 = Math.min(ROWS - 4, rMid + 5);
    const midC = Math.round((c1 + c2) * 0.5);

    waterPolylines.push(
      carveMeanderingVerticalWater(grid, c1, 2, 0.9, phase, [bR1, bR2]),
      carveMeanderingVerticalWater(grid, c2, 2, 0.9, phase + 2.1, [bR1, bR2]),
      carveMeanderingHorizontalWater(grid, rMid, 2, 0.7, phase + 1.1, [midC, 3, COLS - 4]),
    );
    // Crossing avenues creating 5+ clean canal footbridges across 6 islands!
    addRoad(0, bR1, COLS - 1, bR1);
    addRoad(0, bR2, COLS - 1, bR2);
    addRoad(midC, 0, midC, ROWS - 1);
    addRoad(3, 0, 3, ROWS - 1);
    addRoad(COLS - 4, 0, COLS - 4, ROWS - 1);
    plazaC = midC;
    plazaR = bR1;
    residentialSkipRate = 0.08;
  } else if (style === "coastal_bay") {
    const side = Math.floor(rng() * 4); // 0=east, 1=west, 2=south, 3=north
    const phase = rng() * Math.PI * 2;
    const coastPoly: Array<[number, number]> = [];
    if (side === 0 || side === 1) {
      const isEast = side === 0;
      for (let r = 0; r < ROWS; r++) {
        const cove = Math.round(Math.sin((r / (ROWS - 1)) * Math.PI) * 3.2 + Math.sin(r * 0.45 + phase) * 0.7);
        const depth = 3 + Math.max(0, cove);
        const edgeC = isEast ? COLS - depth : depth - 1;
        coastPoly.push([edgeC, r]);
        for (let k = 0; k < depth; k++) {
          const c = isEast ? COLS - 1 - k : k;
          if (inBounds(c, r)) grid[r][c].water = true;
        }
        // Curved harborfront promenade 1 tile inland
        const promC = isEast ? edgeC - 1 : edgeC + 1;
        if (inBounds(promC, r) && !grid[r][promC].water) grid[r][promC].road = true;
      }
      // Connect 4-connected steps along curved promenade
      const promPts: Array<[number, number]> = [];
      for (let r = 0; r < ROWS; r++) {
        const edgeC = coastPoly[r][0];
        const promC = isEast ? edgeC - 1 : edgeC + 1;
        promPts.push([promC, r]);
        if (r > 0) {
          const prevC = promPts[r - 1][0];
          if (prevC !== promC) {
            const stepC = isEast ? Math.min(prevC, promC) : Math.max(prevC, promC);
            if (inBounds(stepC, r) && !grid[r][stepC].water) grid[r][stepC].road = true;
            if (inBounds(stepC, r - 1) && !grid[r - 1][stepC].water) grid[r - 1][stepC].road = true;
          }
        }
      }
      roadPolylines.push(promPts);
      waterPolylines.push(coastPoly);

      const in1 = isEast ? 13 : 16;
      const in2 = isEast ? 6 : COLS - 7;
      addRoad(in1, 0, in1, ROWS - 1);
      addRoad(in2, 0, in2, ROWS - 1);
      const h1 = 5;
      const h2 = 10;
      const h3 = 14;
      for (const hr of [h1, h2, h3]) {
        const endC = isEast ? coastPoly[hr][0] - 1 : coastPoly[hr][0] + 1;
        addRoad(isEast ? 0 : endC, hr, isEast ? endC : COLS - 1, hr);
      }
      plazaC = in1;
      plazaR = h2;
    } else {
      const isSouth = side === 2;
      for (let c = 0; c < COLS; c++) {
        const cove = Math.round(Math.sin((c / (COLS - 1)) * Math.PI) * 2.6 + Math.sin(c * 0.35 + phase) * 0.6);
        const depth = 3 + Math.max(0, cove);
        const edgeR = isSouth ? ROWS - depth : depth - 1;
        coastPoly.push([c, edgeR]);
        for (let k = 0; k < depth; k++) {
          const r = isSouth ? ROWS - 1 - k : k;
          if (inBounds(c, r)) grid[r][c].water = true;
        }
        const promR = isSouth ? edgeR - 1 : edgeR + 1;
        if (inBounds(c, promR) && !grid[promR][c].water) grid[promR][c].road = true;
      }
      for (let c = 1; c < COLS; c++) {
        const prevR = isSouth ? coastPoly[c - 1][1] - 1 : coastPoly[c - 1][1] + 1;
        const currR = isSouth ? coastPoly[c][1] - 1 : coastPoly[c][1] + 1;
        if (prevR !== currR) {
          const stepR = isSouth ? Math.min(prevR, currR) : Math.max(prevR, currR);
          if (inBounds(c, stepR) && !grid[stepR][c].water) grid[stepR][c].road = true;
          if (inBounds(c - 1, stepR) && !grid[stepR][c - 1].water) grid[stepR][c - 1].road = true;
        }
      }
      waterPolylines.push(coastPoly);
      roadPolylines.push(coastPoly.map(([c, r]) => [c, isSouth ? r - 1 : r + 1] as [number, number]));
      const hIn = isSouth ? 6 : 12;
      addRoad(0, hIn, COLS - 1, hIn);
      for (const vc of [6, 14, 22]) {
        const endR = isSouth ? coastPoly[vc][1] - 1 : coastPoly[vc][1] + 1;
        addRoad(vc, isSouth ? 0 : endR, vc, isSouth ? endR : ROWS - 1);
      }
      plazaC = 14;
      plazaR = hIn;
    }
  } else if (style === "hillside") {
    // Concentric terraced hilltop plateau + switchback climb roads + lower perimeter ring!
    const hubC = 13 + Math.floor(rng() * 4);
    const hubR = 8 + Math.floor(rng() * 3);
    plazaC = hubC;
    plazaR = hubR;
    const rx = 7;
    const ry = 4;
    for (let r = 2; r < ROWS - 2; r++) {
      for (let c = 3; c < COLS - 3; c++) {
        const d = Math.hypot((c - hubC) / (rx + 0.35), (r - hubR) / (ry + 0.35));
        if (d <= 1.0) grid[r][c].elev = 1;
      }
    }
    // Lower concentric foothill ring road outside the cliff edge
    const loL = Math.max(2, hubC - rx - 3);
    const loR = Math.min(COLS - 3, hubC + rx + 3);
    const loT = Math.max(1, hubR - ry - 2);
    const loB = Math.min(ROWS - 2, hubR + ry + 2);
    addRoad(loL, loT, loR, loT);
    addRoad(loL, loB, loR, loB);
    addRoad(loL, loT, loL, loB);
    addRoad(loR, loT, loR, loB);

    // Switchback approach roads climbing perpendicularly onto the hill plateau (clean cliff stairs!)
    addRoad(hubC, ROWS - 1, hubC, hubR + 1);
    addRoad(hubC, 0, hubC, hubR - 1);
    addRoad(0, hubR, hubC - 1, hubR);
    addRoad(hubC + 1, hubR, COLS - 1, hubR);
    // Upper terrace cross-lane inside the hill crown
    addRoad(hubC - 4, hubR, hubC + 4, hubR);
    addRoad(hubC, hubR - 2, hubC, hubR + 2);
    residentialSkipRate = 0.14;
  } else if (style === "crossroads") {
    // Organic rural crossroads: 4-5 diagonal converging country avenues + optional brook + farm pockets!
    const hubC = 12 + Math.floor(rng() * 6);
    const hubR = 7 + Math.floor(rng() * 5);
    plazaC = hubC;
    plazaR = hubR;

    if (rng() < 0.65) {
      const onEast = hubC < COLS * 0.5;
      const bCol = onEast ? COLS - 5 - Math.floor(rng() * 2) : 3 + Math.floor(rng() * 2);
      waterPolylines.push(carveMeanderingVerticalWater(grid, bCol, 2, 1.1, rng() * 6.28, [hubR]));
    }

    // Converging diagonal avenues from corners / edges through organic bends to the village hub
    const exits: Array<[number, number]> = [
      [0, clampRow(2 + Math.floor(rng() * 5), 1)],
      [COLS - 1, clampRow(ROWS - 3 - Math.floor(rng() * 5), 1)],
      [clampCol(3 + Math.floor(rng() * 6), 2), ROWS - 1],
      [clampCol(COLS - 4 - Math.floor(rng() * 6), 2), 0],
    ];
    if (rng() < 0.6) exits.push([0, ROWS - 3 - Math.floor(rng() * 3)]);
    for (const [ec, er] of exits) {
      const midC = clampCol(Math.round((hubC + ec) * 0.5 + (rng() - 0.5) * 3), 2);
      const midR = clampRow(Math.round((hubR + er) * 0.5 + (rng() - 0.5) * 2), 2);
      addRoad(hubC, hubR, midC, midR, true);
      addRoad(midC, midR, ec, er, true);
    }

    // Reserve outer rural greenbelt pockets as `farm` so houses cluster warmly along roads & crossroads!
    for (let r = 0; r < ROWS; r++) {
      for (let c = 0; c < COLS; c++) {
        if (grid[r][c].road || grid[r][c].water) continue;
        const distHub = Math.hypot(c - hubC, r - hubR);
        if (distHub > 10.5 && rng() < 0.45) {
          grid[r][c].farm = true;
        }
      }
    }
    residentialSkipRate = 0.22;
  } else if (style === "metropolitan") {
    // High-density wall-to-wall urban core: tight 4-tile grid + twin plazas + diagonal boulevard!
    const vRoads: number[] = [];
    const hRoads: number[] = [];
    for (let vc = 3 + Math.floor(rng() * 2); vc < COLS - 2; vc += 4 + (rng() < 0.35 ? 1 : 0)) {
      vRoads.push(vc);
      addRoad(vc, 0, vc, ROWS - 1);
    }
    for (let hr = 3 + Math.floor(rng() * 2); hr < ROWS - 2; hr += 4) {
      hRoads.push(hr);
      addRoad(0, hr, COLS - 1, hr);
    }
    // Sweeping stepped diagonal metropolitan boulevard across the grid
    const flip = rng() < 0.5;
    addRoad(0, flip ? 2 : ROWS - 3, COLS - 1, flip ? ROWS - 3 : 2, true);
    plazaC = vRoads[Math.floor(vRoads.length * 0.4)] ?? 12;
    plazaR = hRoads[Math.floor(hRoads.length * 0.5)] ?? 9;
    const altC = vRoads[Math.min(vRoads.length - 1, Math.floor(vRoads.length * 0.75))];
    const altR = hRoads[0];
    if (altC !== undefined && altR !== undefined && (altC !== plazaC || altR !== plazaR)) {
      extraPlazas.push([altC, altR]);
    }
    residentialSkipRate = 0.03;
  } else {
    // planned_grid: Classical Roman / Colonial orthogonal grid with regular blocks & generous civic park!
    const vRoads: number[] = [];
    const hRoads: number[] = [];
    const vStart = 3 + Math.floor(rng() * 2);
    for (let vc = vStart; vc < COLS - 2; vc += 6) {
      vRoads.push(vc);
      addRoad(vc, 0, vc, ROWS - 1);
    }
    const hStart = 3 + Math.floor(rng() * 2);
    for (let hr = hStart; hr < ROWS - 2; hr += 5) {
      hRoads.push(hr);
      addRoad(0, hr, COLS - 1, hr);
    }
    plazaC = vRoads[Math.floor(vRoads.length * 0.5)] ?? 15;
    plazaR = hRoads[Math.floor(hRoads.length * 0.5)] ?? 8;

    // Pick a clean modular interior block as a formal City Park Square
    if (vRoads.length >= 2 && hRoads.length >= 2) {
      const vi = Math.max(0, Math.min(vRoads.length - 2, Math.floor(rng() * (vRoads.length - 1))));
      const hi = Math.max(0, Math.min(hRoads.length - 2, Math.floor(rng() * (hRoads.length - 1))));
      const c0 = vRoads[vi] + 1;
      const c1 = vRoads[vi + 1] - 1;
      const r0 = hRoads[hi] + 1;
      const r1 = hRoads[hi + 1] - 1;
      if (c1 - c0 >= 2 && r1 - r0 >= 2) {
        parkBounds = { c0, c1, r0, r1 };
        for (let r = r0; r <= r1; r++) {
          for (let c = c0; c <= c1; c++) {
            if (!grid[r][c].water && !grid[r][c].road) grid[r][c].park = true;
          }
        }
      }
    }
    residentialSkipRate = 0.22;
  }

  // Stamp civic plaza(s)
  carvePlaza3x3(grid, plazaC, plazaR, genre);
  for (const [epC, epR] of extraPlazas) carvePlaza3x3(grid, epC, epR, genre);

  // Collect major intersections and wall gatehouse coordinates
  const intersections: Array<[number, number]> = [];
  const gateCoords: Array<[number, number]> = [];
  let hasWater = false;
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (cell.water) hasWater = true;
      if (cell.wall && cell.road) gateCoords.push([c, r]);
      if (cell.road && !cell.water && c >= 2 && c <= COLS - 3 && r >= 2 && r <= ROWS - 3) {
        const deg =
          (inBounds(c, r - 1) && grid[r - 1][c].road ? 1 : 0) +
          (inBounds(c, r + 1) && grid[r + 1][c].road ? 1 : 0) +
          (inBounds(c - 1, r) && grid[r][c - 1].road ? 1 : 0) +
          (inBounds(c + 1, r) && grid[r][c + 1].road ? 1 : 0);
        if (deg >= 3) intersections.push([c, r]);
      }
    }
  }

  // Morphology-aware district zoning function
  const zoneAt = (c: number, r: number): CityZoneKind => {
    const distPlaza = Math.hypot(c - plazaC, r - plazaR);
    const wDist = hasWater ? nearestWaterDist(grid, c, r, 4) : 99;
    if (style === "hillside") {
      if (grid[r][c].elev > 0) return distPlaza < 4.5 ? "downtown" : "commercial";
      return distPlaza < 10 ? "residential" : "suburb";
    }
    if (style === "metropolitan") {
      if (distPlaza < 7.5) return "downtown";
      if (c <= 4 || c >= COLS - 5) return "industrial";
      return distPlaza < 12 ? "commercial" : "residential";
    }
    if (style === "crossroads") {
      if (distPlaza < 4.2) return "commercial";
      if (distPlaza > 9.5) return "industrial";
      return "residential";
    }
    if (style === "river_port" || style === "coastal_bay" || style === "canal_city") {
      if (wDist <= 3.2) return "industrial";
      if (distPlaza < 5.5) return "downtown";
      return distPlaza < 10.5 ? "commercial" : "residential";
    }
    if (style === "fortress") {
      const insideFort = c > wallBounds.left && c < wallBounds.right && r > wallBounds.top && r < wallBounds.bot;
      if (insideFort) return distPlaza < 4.5 ? "downtown" : "industrial";
      return "suburb";
    }
    if (style === "walled_radial") {
      const insideWall = c > wallBounds.left && c < wallBounds.right && r > wallBounds.top && r < wallBounds.bot;
      if (!insideWall) return "suburb";
      if (distPlaza < 5.5) return "downtown";
      return distPlaza < 9.5 ? "commercial" : "residential";
    }
    // planned_grid
    if (distPlaza < 5.0) return "downtown";
    if (distPlaza < 9.5) return "commercial";
    return "residential";
  };

  return {
    style, grid, rng, plazaC, plazaR, extraPlazas, parkBounds, wantsWall, wallBounds,
    hasWater, roadPolylines, waterPolylines, wallPolylines, intersections, gateCoords,
    zoneAt, residentialSkipRate,
  };
}
