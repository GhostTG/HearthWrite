import { H, W } from "./engine";
import {
  createPixelGroundPattern,
  drawBuildingTransitionDecals,
  drawPixelAtlasSprite,
  getPixelAtlasTileCanvas,
  quantizeCompassDir,
  type PixelAtlasCompassDir,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import { renderTerrainMicroDetails } from "./atlasTerrainPatterns";
import { pushPixelLight } from "./atlasLighting2d";
import type { WebGL2PointLight } from "./atlasWebGL2Lighting";
import type { CityStyle } from "./presets";
import { resamplePath, type SculptOp } from "./worldSculpt";
import * as AT from "./pixelTileMapAutoTile";
import * as PL from "./pixelTileMapPlacement";
import {
  buildPixelCityLayout,
  type PixelCityLayout,
} from "./pixelTileMapCityLayout";

export { renderPixelEnvironmentMap, extractPixelEnvFeatures } from "./pixelTileMapEnv";
export { normalizeCityStyle } from "./pixelTileMapCityLayout";

const {
  TILE,
  COLS,
  ROWS,
  BIT_N,
  BIT_E,
  BIT_S,
  BIT_W,
  COMPASS_TO_RAD,
  hasAtlasSprite,
  inBounds,
  isInClearZone,
  mask4,
  renderAutoTiledWater,
  renderAutoTiledCliffs,
  renderAutoTiledRoadsAndBridges,
  renderYSortedSpritesAndWalls,
  canPlaceFootprint,
  markFootprint,
  frontingRoadMask,
  buildingSupportsDir,
} = AT;
const { pickFrontingCompassDir, GENRE_URBAN_KITS } = PL;
type PlacedSprite = AT.PlacedSprite;

export type PixelCityScene = {
  genre: PixelAtlasGenre;
  layout: PixelCityLayout;
  sprites: PlacedSprite[];
  bridges: Array<{ c: number; r: number; horiz: boolean }>;
  piers: Array<{ x: number; y: number; flipX: boolean }>;
};

const COMPASS_TO_DEG: Record<PixelAtlasCompassDir, number> = {
  s: 0,
  se: 45,
  e: 90,
  ne: 135,
  n: 180,
  nw: 225,
  w: 270,
  sw: 315,
};

/**
 * Deterministically builds the full pixel city scene (grid layout, buildings, civic plazas,
 * vehicles, piers, trees/greenbelt) with optional `clear_zone` suppression.
 * Shared identically by live rendering (`renderPixelCityMap`) and Edit-Mode extraction
 * (`extractPixelCityFeatures`) so coordinates never diverge.
 */
export function buildPixelCityScene(
  genre: PixelAtlasGenre,
  cityStyle: CityStyle | string,
  seed: string,
  sculptOps?: readonly SculptOp[],
): PixelCityScene {
  const layout = buildPixelCityLayout(genre, cityStyle, seed);
  const { grid, rng, plazaC, plazaR, extraPlazas, parkBounds, wallBounds, hasWater, zoneAt, residentialSkipRate } = layout;
  const kit = GENRE_URBAN_KITS[genre];
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  // When running headless (no loaded atlas), allow standard cardinal directions deterministically
  const assumeDirectional = !hasAtlasSprite(genre, kit.plazaCenter) && !hasAtlasSprite(genre, "23-road-h");

  const rawSprites: PlacedSprite[] = [];
  const rawPiers: Array<{ x: number; y: number; flipX: boolean }> = [];
  const uniquePlaced = new Set<string>();

  // 1. GRAND HERO LANDMARK (At most ONE 3x3 Castle Keep inside Fantasy cities)
  if (genre === "fantasy") {
    let keepPlaced = false;
    const rStart = Math.max(1, wallBounds.top + 1);
    const rEnd = Math.min(ROWS - 3, wallBounds.bot - 2);
    const cStart = Math.max(1, wallBounds.left + 1);
    const cEnd = Math.min(COLS - 3, wallBounds.right - 2);
    for (let r = rStart; r < rEnd && !keepPlaced; r++) {
      for (let c = cStart; c < cEnd && !keepPlaced; c++) {
        if (!canPlaceFootprint(grid, c, r, 3, 3)) continue;
        const keepFront = frontingRoadMask(grid, c, r, 3, 3);
        const keepDir = pickFrontingCompassDir(keepFront, "fantasy", "f09-keep", rng, assumeDirectional);
        if (!keepDir || !buildingSupportsDir("fantasy", "f09-keep", keepDir, assumeDirectional)) continue;
        markFootprint(grid, c, r, 3, 3);
        const keepLegacyWest =
          !assumeDirectional &&
          keepDir === "w" &&
          !hasAtlasSprite("fantasy", "f09-keep-w") &&
          hasAtlasSprite("fantasy", "f09-keep-e");
        rawSprites.push({
          genre: "fantasy",
          slug: keepLegacyWest ? "f09-keep-e" : "f09-keep",
          x: (c + 1.5) * TILE,
          y: (r + 1.65) * TILE,
          scaleMul: 2.15,
          rotRad: keepLegacyWest ? 0 : COMPASS_TO_RAD[keepDir],
          flipX: keepLegacyWest,
          facingDir: keepDir,
          layer: "building",
        });
        keepPlaced = true;
      }
    }
  }

  // 2. ZONED, ROAD-FRONTAGE BUILDING PLACEMENT (ZERO OFF-ROAD FLOATING HOUSES)
  for (let r = 1; r < ROWS - 2; r++) {
    for (let c = 1; c < COLS - 2; c++) {
      const cell = grid[r][c];
      if (cell.occupied || cell.road || cell.water || cell.park || cell.wall || cell.farm) continue;

      const zone = zoneAt(c, r);
      const pool =
        zone === "downtown"
          ? kit.downtown.length > 0 && rng() < 0.62
            ? kit.downtown
            : kit.commercial
          : zone === "industrial" && kit.industrial.length > 0
            ? rng() < 0.72
              ? kit.industrial
              : kit.commercial
            : zone === "commercial"
              ? rng() < 0.62
                ? kit.commercial
                : kit.residential
              : kit.residential;

      if (pool.length === 0) continue;
      let spec = pick(pool);
      if (spec.slug === "f33-wizard-tower" && uniquePlaced.has("f33-wizard-tower")) {
        spec = kit.commercial[0] ?? spec;
      }
      if (spec.slug === "f33-wizard-tower") uniquePlaced.add("f33-wizard-tower");

      if (!canPlaceFootprint(grid, c, r, spec.tw, spec.th)) continue;
      const frontage = frontingRoadMask(grid, c, r, spec.tw, spec.th);
      const facingDir = pickFrontingCompassDir(frontage, genre, spec.slug, rng, assumeDirectional);
      if (!facingDir) continue;

      if (!buildingSupportsDir(genre, spec.slug, facingDir, assumeDirectional)) {
        const dirCandidate = [...pool, ...kit.commercial, ...kit.residential, ...kit.industrial].find(
          (s) => s.tw <= spec.tw && s.th <= spec.th && buildingSupportsDir(genre, s.slug, facingDir, assumeDirectional),
        );
        if (!dirCandidate) continue;
        spec = dirCandidate;
      }

      const skipChance = zone === "suburb" ? residentialSkipRate + 0.24 : pool === kit.residential ? residentialSkipRate : 0;
      if (skipChance > 0 && rng() < skipChance) continue;

      markFootprint(grid, c, r, spec.tw, spec.th);
      const curbNudgeX =
        facingDir === "e" ? TILE * 0.28 : facingDir === "w" ? -TILE * 0.28 : facingDir === "se" || facingDir === "ne" ? TILE * 0.16 : facingDir === "sw" || facingDir === "nw" ? -TILE * 0.16 : 0;
      const curbNudgeY =
        facingDir === "s" ? TILE * 0.1 : facingDir === "n" ? -TILE * 0.1 : facingDir === "se" || facingDir === "sw" ? TILE * 0.08 : facingDir === "ne" || facingDir === "nw" ? -TILE * 0.08 : 0;
      const cx = (c + spec.tw * 0.5) * TILE + curbNudgeX;
      const cy = (spec.th >= 3 ? (r + spec.th - 1.15) * TILE : (r + spec.th * 0.5) * TILE) + curbNudgeY;

      const useLegacyWestMirror =
        !assumeDirectional &&
        facingDir === "w" &&
        !hasAtlasSprite(genre, `${spec.slug}-w`) &&
        hasAtlasSprite(genre, `${spec.slug}-e`);
      rawSprites.push({
        genre,
        slug: useLegacyWestMirror ? `${spec.slug}-e` : spec.slug,
        x: cx,
        y: cy,
        scaleMul: spec.scaleMul,
        rotRad: useLegacyWestMirror ? 0 : COMPASS_TO_RAD[facingDir],
        flipX: useLegacyWestMirror,
        facingDir,
        layer: "building",
      });
    }
  }

  // 3. CIVIC PLAZA FOCAL FEATURES
  const allPlazas: Array<[number, number]> = [[plazaC, plazaR], ...extraPlazas];
  if (genre !== "contemporary") {
    for (const [pc, pr] of allPlazas) {
      if (!inBounds(pc, pr) || grid[pr][pc].water) continue;
      rawSprites.push({
        genre,
        slug: kit.plazaCenter,
        x: pc * TILE + TILE * 0.5,
        y: pr * TILE + TILE * 0.5,
        scaleMul: 1.05,
        layer: "prop",
      });
      if (kit.plazaCorner) {
        for (const [dc, dr] of [[-1, -1], [1, -1], [-1, 1], [1, 1]]) {
          const nc = pc + dc;
          const nr = pr + dr;
          if (inBounds(nc, nr) && grid[nr][nc].plaza) {
            rawSprites.push({
              genre,
              slug: kit.plazaCorner,
              x: nc * TILE + TILE * 0.5,
              y: nr * TILE + TILE * 0.5,
              scaleMul: 0.82,
              layer: "prop",
            });
          }
        }
      }
    }
  }

  // 4. VEHICLES STRICTLY ON STRAIGHT ROAD SEGMENTS
  if (kit.vehicles.length > 0) {
    let placedVehicles = 0;
    for (let r = 1; r < ROWS - 1 && placedVehicles < 9; r++) {
      for (let c = 1; c < COLS - 1 && placedVehicles < 9; c++) {
        const cell = grid[r][c];
        if (!cell.road || cell.water || cell.plaza || cell.wall) continue;
        const m = mask4(grid, c, r, (n) => n.road || n.plaza, false);
        const isStraightH = m === (BIT_E | BIT_W);
        const isStraightV = m === (BIT_N | BIT_S);
        if (!isStraightH && !isStraightV) continue;
        if (rng() > 0.14) continue;
        const vSlug = pick(kit.vehicles);
        const reverseDir = rng() < 0.5;
        const laneOffset = 3;
        const vx = c * TILE + TILE * 0.5 + (isStraightV ? (reverseDir ? -laneOffset : laneOffset) : 0);
        const vy = r * TILE + TILE * 0.5 + (isStraightH ? (reverseDir ? -laneOffset : laneOffset) : 0);
        const hasEast = hasAtlasSprite(genre, `${vSlug}-e`);
        const hasWest = hasAtlasSprite(genre, `${vSlug}-w`);
        const hasNorth = hasAtlasSprite(genre, `${vSlug}-n`);
        let finalVSlug = vSlug;
        let finalVRot = 0;
        let finalFlipX = false;
        if (isStraightH) {
          if (reverseDir && hasWest) finalVRot = COMPASS_TO_RAD.w;
          else if (!reverseDir && hasEast) finalVRot = COMPASS_TO_RAD.e;
          else {
            finalVSlug = hasEast ? `${vSlug}-e` : vSlug;
            finalFlipX = reverseDir;
          }
        } else if (reverseDir && hasNorth) {
          finalVRot = COMPASS_TO_RAD.n;
        }
        rawSprites.push({
          genre,
          slug: finalVSlug,
          x: vx,
          y: vy,
          scaleMul: 0.62,
          rotRad: finalVRot,
          flipX: finalFlipX,
          layer: "prop",
        });
        placedVehicles++;
      }
    }
  }

  // 5. QUAY PIERS ON OPEN WATERFRONT BANKS
  if (kit.allowPiers && hasWater) {
    let piersPlaced = 0;
    for (let r = 3; r < ROWS - 3 && piersPlaced < 4; r += 3) {
      for (let c = 1; c < COLS - 1 && piersPlaced < 4; c++) {
        if (!grid[r][c].water || grid[r][c].road) continue;
        const nearBridge =
          (inBounds(c, r - 1) && grid[r - 1][c].road) ||
          (inBounds(c, r + 1) && grid[r + 1][c].road) ||
          (inBounds(c - 1, r) && grid[r][c - 1].road) ||
          (inBounds(c + 1, r) && grid[r][c + 1].road);
        if (nearBridge) continue;
        if (!grid[r][c - 1].water && !grid[r][c - 1].wall && inBounds(c + 1, r) && grid[r][c + 1].water) {
          if (rng() < 0.5) {
            const px = c * TILE + TILE * 0.72;
            const py = r * TILE + TILE * 0.5;
            rawSprites.push({ genre: "fantasy", slug: "f31-pier-ew", x: px, y: py, scaleMul: 0.92, flipX: false, layer: "prop" });
            rawPiers.push({ x: px, y: py, flipX: false });
            piersPlaced++;
          }
        } else if (!grid[r][c + 1].water && !grid[r][c + 1].wall && inBounds(c - 1, r) && grid[r][c - 1].water) {
          if (rng() < 0.5) {
            const px = c * TILE + TILE * 0.28;
            const py = r * TILE + TILE * 0.5;
            rawSprites.push({ genre: "fantasy", slug: "f31-pier-ew", x: px, y: py, scaleMul: 0.92, flipX: true, layer: "prop" });
            rawPiers.push({ x: px, y: py, flipX: true });
            piersPlaced++;
          }
        }
      }
    }
  }

  // 6. CITY PARK TREES & GREENBELT LANDSCAPING
  const hasTreeClearance = (tc: number, tr: number): boolean => {
    for (let dr = -1; dr <= 1; dr++) {
      for (let dc = -1; dc <= 1; dc++) {
        const nc = tc + dc;
        const nr = tr + dr;
        if (!inBounds(nc, nr)) continue;
        const n = grid[nr][nc];
        if (n.wall || n.plaza) return false;
        if (dc === 0 && dr !== 0 && (n.road || n.occupied)) return false;
      }
    }
    return true;
  };

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (cell.water || cell.road || cell.plaza || cell.wall || cell.occupied) continue;
      if (cell.park && parkBounds) {
        if (
          c === Math.floor((parkBounds.c0 + parkBounds.c1) * 0.5) &&
          r === Math.floor((parkBounds.r0 + parkBounds.r1) * 0.5) &&
          kit.parkProps.length > 0
        ) {
          rawSprites.push({
            genre,
            slug: kit.parkProps[0],
            x: c * TILE + TILE * 0.5,
            y: r * TILE + TILE * 0.5,
            scaleMul: 0.72,
            layer: "prop",
          });
        } else if (hasTreeClearance(c, r) && rng() < 0.34) {
          rawSprites.push({
            genre,
            slug: pick(kit.trees),
            x: c * TILE + TILE * 0.5,
            y: r * TILE + TILE * 0.5,
            scaleMul: 0.78 + rng() * 0.12,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
      } else if (hasTreeClearance(c, r) && rng() < (cell.farm ? 0.14 : 0.2)) {
        const isTree = rng() < 0.7;
        rawSprites.push({
          genre,
          slug: isTree ? pick(kit.trees) : "44-bush",
          x: c * TILE + TILE * 0.5,
          y: r * TILE + TILE * 0.5,
          scaleMul: isTree ? 0.76 + rng() * 0.12 : 0.6,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      }
    }
  }

  // 7. DETECT BRIDGE CROSSINGS (clustered by contiguous water+road spans)
  const bridges: Array<{ c: number; r: number; horiz: boolean }> = [];
  const seenBridge = new Set<string>();
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].water || !grid[r][c].road || seenBridge.has(`${c},${r}`)) continue;
      const m = mask4(grid, c, r, (n) => n.road || n.plaza, false);
      const horiz = (m & (BIT_E | BIT_W)) !== 0 && !((m & BIT_N) !== 0 && (m & BIT_S) !== 0);
      let cEnd = c;
      let rEnd = r;
      if (horiz) {
        while (inBounds(cEnd + 1, r) && grid[r][cEnd + 1].water && grid[r][cEnd + 1].road) {
          cEnd++;
          seenBridge.add(`${cEnd},${r}`);
        }
      } else {
        while (inBounds(c, rEnd + 1) && grid[rEnd + 1][c].water && grid[rEnd + 1][c].road) {
          rEnd++;
          seenBridge.add(`${c},${rEnd}`);
        }
      }
      seenBridge.add(`${c},${r}`);
      bridges.push({ c: (c + cEnd) * 0.5, r: (r + rEnd) * 0.5, horiz });
    }
  }

  // 8. APPLY `clear_zone` MASKS DETERMINISTICALLY WITHOUT PERTURBING RNG OUTSIDE THE ZONE
  const sprites = sculptOps?.length
    ? rawSprites.filter((sp) => !isInClearZone(sp.x, sp.y, sculptOps))
    : rawSprites;
  const piers = sculptOps?.length
    ? rawPiers.filter((pr) => !isInClearZone(pr.x, pr.y, sculptOps))
    : rawPiers;

  return { genre, layout, sprites, bridges, piers };
}

function classifyCitySpriteOp(sp: PlacedSprite): SculptOp["k"] | null {
  const s = sp.slug;
  if (sp.layer === "building") {
    if (/(keep|citadel|cathedral|arcology|elevator|skyscraper|parliament|opera)/.test(s)) return "city_keep";
    if (/(manor|guildhall|hotel|hospital|city-hall|library|museum|university|campus|school|station|depot|hangar|starport)/.test(s)) return "city_manor";
    if (/(tower|observatory|spire|windmill|belltower|lighthouse)/.test(s)) return "city_mill";
    return "city_house";
  }
  if (/(fountain|statue|memorial|monument|burn-barrel)/.test(s)) return "city_fountain";
  if (/(market-stall|food-stall|kiosk)/.test(s)) return "city_market";
  if (/(pier)/.test(s)) return "city_dock";
  if (/(oak|pine|tree|blossom)/.test(s)) return "city_tree";
  return null;
}

/**
 * Emits deterministic `SculptOp[]` directly from `buildPixelCityScene` so Edit Mode lifts
 * the EXACT buildings, roads, walls, canals, plazas, bridges, piers, and trees rendered on canvas.
 */
export function extractPixelCityFeatures(
  seed: string,
  cityStyle: CityStyle | string,
  genre: PixelAtlasGenre = "fantasy",
  sculptOps?: readonly SculptOp[],
): SculptOp[] {
  const scene = buildPixelCityScene(genre, cityStyle, seed);
  const { layout, sprites, bridges } = scene;
  let seq = 0;
  const pid = (tag: string) => `proc_city_${tag}_${seq++}`;
  const toNorm = (c: number, r: number): [number, number] => [
    Math.max(0.01, Math.min(0.99, (c * TILE + TILE * 0.5) / W)),
    Math.max(0.01, Math.min(0.99, (r * TILE + TILE * 0.5) / H)),
  ];
  const ops: SculptOp[] = [{ id: "proc_blank", k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 }];

  for (const wPoly of layout.waterPolylines) {
    if (wPoly.length < 2) continue;
    const pts = resamplePath(wPoly.map(([c, r]) => toNorm(c, r)), 0.025);
    if (pts.length >= 2) {
      const mid = pts[Math.floor(pts.length * 0.5)];
      ops.push({ id: pid("canal"), k: "city_canal", x: mid[0], y: mid[1], r: 0.032, s: 1, pts });
    }
  }
  for (const rPoly of layout.roadPolylines) {
    if (rPoly.length < 2) continue;
    const pts = resamplePath(rPoly.map(([c, r]) => toNorm(c, r)), 0.02);
    if (pts.length >= 2) {
      const mid = pts[Math.floor(pts.length * 0.5)];
      ops.push({ id: pid("road"), k: "city_road", x: mid[0], y: mid[1], r: 0.018, s: 1, pts });
    }
  }
  for (const wallPoly of layout.wallPolylines) {
    if (wallPoly.length < 2) continue;
    const pts = wallPoly.map(([c, r]) => toNorm(c, r));
    const mid = pts[Math.floor(pts.length * 0.5)];
    ops.push({ id: pid("wall"), k: "city_wall", x: mid[0], y: mid[1], r: 0.016, s: 1, pts });
  }
  for (const [gc, gr] of layout.gateCoords) {
    const id = pid("gate");
    const [nx, ny] = toNorm(gc, gr);
    if (!isInClearZone(nx * W, ny * H, sculptOps)) {
      ops.push({ id, k: "city_gate", x: nx, y: ny, r: 0.044, s: 1 });
    }
  }
  for (const br of bridges) {
    const id = pid("bridge");
    const [nx, ny] = toNorm(br.c, br.r);
    if (!isInClearZone(nx * W, ny * H, sculptOps)) {
      ops.push({ id, k: "city_bridge", x: nx, y: ny, r: 0.052, s: 1, rot: br.horiz ? 0 : 90 });
    }
  }

  const allPlazas: Array<[number, number]> = [[layout.plazaC, layout.plazaR], ...layout.extraPlazas];
  for (const [pc, pr] of allPlazas) {
    const id = pid("plaza");
    const [nx, ny] = toNorm(pc, pr);
    if (!isInClearZone(nx * W, ny * H, sculptOps)) {
      ops.push({ id, k: "city_plaza", x: nx, y: ny, r: 0.052, s: 1, w: (TILE * 3) / W, h: (TILE * 3) / H });
    }
  }
  if (layout.parkBounds) {
    const id = pid("park");
    const [nx, ny] = toNorm((layout.parkBounds.c0 + layout.parkBounds.c1) * 0.5, (layout.parkBounds.r0 + layout.parkBounds.r1) * 0.5);
    if (!isInClearZone(nx * W, ny * H, sculptOps)) {
      ops.push({ id, k: "city_park", x: nx, y: ny, r: 0.054, s: 1 });
    }
  }

  for (const sp of sprites) {
    const k = classifyCitySpriteOp(sp);
    if (!k) continue;
    const id = pid(k.replace("city_", ""));
    if (isInClearZone(sp.x, sp.y, sculptOps)) continue;
    const nx = Math.max(0.02, Math.min(0.98, sp.x / W));
    const ny = Math.max(0.02, Math.min(0.98, sp.y / H));
    const r =
      k === "city_keep" ? 0.072 : k === "city_manor" ? 0.058 : k === "city_house" ? 0.046 : k === "city_tree" ? 0.036 : 0.044;
    const rot = sp.facingDir ? COMPASS_TO_DEG[sp.facingDir] : 0;
    ops.push({ id, k, x: nx, y: ny, r, s: 1, rot });
  }
  return ops;
}

/**
 * Probes outward 1..2 tiles in `dir` — including diagonal cells `(bc ± dc, br ± dr)` for
 * `se/sw/ne/nw` corner lots — so building entrance walkways snap pixel-exact to the fronting
 * sidewalk or plaza edge on both straight streets and diagonal corners.
 */
export function findRoadSnapEdges(
  grid: AT.TileCell[][],
  bx: number,
  by: number,
  dir: PixelAtlasCompassDir,
): { snapEdgeX?: number; snapEdgeY?: number } {
  const bc = Math.floor(bx / TILE);
  const br = Math.floor(by / TILE);
  let snapEdgeX: number | undefined;
  let snapEdgeY: number | undefined;
  const isDriveable = (c: number, r: number): boolean => inBounds(c, r) && (grid[r][c].road || grid[r][c].plaza);

  if (dir === "s" || dir === "se" || dir === "sw") {
    for (let dr = 1; dr <= 2; dr++) {
      if (isDriveable(bc, br + dr)) { snapEdgeY = (br + dr) * TILE + (grid[br + dr][bc].plaza ? 0 : 1); break; }
    }
  } else if (dir === "n" || dir === "ne" || dir === "nw") {
    for (let dr = 1; dr <= 2; dr++) {
      if (isDriveable(bc, br - dr)) { snapEdgeY = (br - dr + 1) * TILE - (grid[br - dr][bc].plaza ? 0 : 1); break; }
    }
  }
  if (dir === "e" || dir === "se" || dir === "ne") {
    for (let dc = 1; dc <= 2; dc++) {
      if (isDriveable(bc + dc, br)) { snapEdgeX = (bc + dc) * TILE + (grid[br][bc + dc].plaza ? 0 : 1); break; }
    }
  } else if (dir === "w" || dir === "sw" || dir === "nw") {
    for (let dc = 1; dc <= 2; dc++) {
      if (isDriveable(bc - dc, br)) { snapEdgeX = (bc - dc + 1) * TILE - (grid[br][bc - dc].plaza ? 0 : 1); break; }
    }
  }
  if (dir.length === 2 && (snapEdgeX === undefined || snapEdgeY === undefined)) {
    const sx = dir.includes("e") ? 1 : -1;
    const sy = dir.includes("s") ? 1 : -1;
    for (const [dc, dr] of [[1, 1], [1, 2], [2, 1], [2, 2]] as const) {
      const nc = bc + sx * dc;
      const nr = br + sy * dr;
      if (!isDriveable(nc, nr)) continue;
      const pad = grid[nr][nc].plaza ? 0 : 1;
      if (snapEdgeX === undefined) snapEdgeX = sx > 0 ? nc * TILE + pad : (nc + 1) * TILE - pad;
      if (snapEdgeY === undefined) snapEdgeY = sy > 0 ? nr * TILE + pad : (nr + 1) * TILE - pad;
      break;
    }
  }
  return { snapEdgeX, snapEdgeY };
}

export function renderPixelCityMap(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  cityStyle: CityStyle,
  seed: string,
  outLights?: WebGL2PointLight[],
  sculptOps?: readonly SculptOp[],
): boolean {
  const groundPat = createPixelGroundPattern(ctx, genre, 64);
  const probeRoad = getPixelAtlasTileCanvas(genre, "23-road-h", TILE);
  const probeWater = getPixelAtlasTileCanvas(genre, "11-water-deep", TILE);
  if (!groundPat || !probeRoad || !probeWater) return false;

  const scene = buildPixelCityScene(genre, cityStyle, seed, sculptOps);
  const { layout, sprites } = scene;
  const { grid, plazaC, plazaR, extraPlazas, wantsWall, gateCoords, intersections } = layout;

  // 1. BASE GROUND + MICRO-DETAILS -> WATER -> CLIFFS -> ROADS & BRIDGES
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.fillStyle = groundPat;
  ctx.fillRect(0, 0, W, H);
  ctx.restore();
  renderTerrainMicroDetails(ctx, genre, W, H, seed);

  renderAutoTiledWater(ctx, grid, genre);
  renderAutoTiledCliffs(ctx, grid, genre);
  renderAutoTiledRoadsAndBridges(ctx, grid, genre);

  // 2. BUILDING CONNECTION PATHS (snapping pixel-exact to cardinal & diagonal corner sidewalks!)
  for (const sp of sprites) {
    if (sp.layer === "building") {
      const fDir = sp.facingDir ?? quantizeCompassDir(sp.rotRad ?? 0);
      const { snapEdgeX, snapEdgeY } = findRoadSnapEdges(grid, sp.x, sp.y, fDir);
      drawBuildingTransitionDecals(
        ctx,
        sp.genre,
        sp.x,
        sp.y,
        TILE * 1.35 * sp.scaleMul,
        fDir,
        { snapEdgeX, snapEdgeY },
      );
    }
  }

  // 3. PLAZA GROUND RINGS
  if (genre !== "contemporary") {
    for (const [pc, pr] of [[plazaC, plazaR] as [number, number], ...extraPlazas]) {
      const px = pc * TILE + TILE * 0.5;
      const py = pr * TILE + TILE * 0.5;
      if (inBounds(pc, pr) && !grid[pr][pc].water && !isInClearZone(px, py, sculptOps)) {
        drawPixelAtlasSprite(ctx, genre, "dec-plaza-ring-lg", px, py, TILE * 2.25, 0);
      }
    }
  }

  // 4. PAINTER'S Y-SORTED RENDERING (walls, gatehouses, buildings, trees & vehicles)
  renderYSortedSpritesAndWalls(ctx, sprites, grid, genre);

  // 5. POINT-LIGHT EMITTERS
  if (outLights) {
    const lampCol: readonly [number, number, number] =
      genre === "scifi" ? [0.28, 0.88, 1.0] : genre === "contemporary" ? [1.0, 0.86, 0.62] : genre === "postApoc" ? [1.0, 0.54, 0.2] : [1.0, 0.7, 0.3];
    const px = plazaC * TILE + TILE * 0.5;
    const py = plazaR * TILE + TILE * 0.5;
    if (inBounds(plazaC, plazaR) && !grid[plazaR][plazaC].water && !isInClearZone(px, py, sculptOps)) {
      pushPixelLight(
        outLights,
        {
          x: px,
          y: py,
          z: 46,
          radius: 142,
          color: genre === "scifi" ? [0.24, 0.88, 1.0] : genre === "postApoc" ? [1.0, 0.48, 0.16] : [1.0, 0.74, 0.34],
          intensity: genre === "postApoc" ? 1.12 : 1.0,
        },
        48,
      );
    }
    if (wantsWall) {
      for (const [gc, gr] of gateCoords) {
        pushPixelLight(outLights, { x: gc * TILE + TILE * 0.5, y: gr * TILE + TILE * 0.5, z: 42, radius: 112, color: [1.0, 0.54, 0.18], intensity: 0.96 }, 64);
      }
    }
    for (const [ic, ir] of intersections) {
      pushPixelLight(outLights, { x: ic * TILE + TILE * 0.5, y: ir * TILE + TILE * 0.5, z: 44, radius: 116, color: lampCol, intensity: 0.86 }, 110);
    }
    const dirOffsets: Record<PixelAtlasCompassDir, readonly [number, number]> = {
      n: [0, -1], s: [0, 1], e: [1, 0], w: [-1, 0],
      ne: [0.7, -0.7], nw: [-0.7, -0.7], se: [0.7, 0.7], sw: [-0.7, 0.7],
    };
    const classifyBuildingLight = (slug: string) => {
      if (/(wizard|observatory|alchemist|holo|cinema)/.test(slug)) return { color: [0.76, 0.44, 1.0] as const, radius: 118, intensity: 0.96, priority: 0 };
      if (/(quantum|reactor|warp-gate|arcology|elevator|comms|cyber|synth|medbay|shield)/.test(slug)) return { color: [0.24, 0.88, 1.0] as const, radius: 122, intensity: 0.98, priority: 0 };
      if (/(tavern|blacksmith|foundry|factory|bakery|diner|cafe|inn|keep|cathedral|opera|citadel|market|bar)/.test(slug)) {
        return { color: (genre === "contemporary" ? [1.0, 0.82, 0.48] : [1.0, 0.6, 0.22]) as readonly [number, number, number], radius: 112, intensity: 0.92, priority: 1 };
      }
      return { color: lampCol, radius: 96, intensity: 0.74, priority: 2 };
    };
    const buildingCandidates = sprites
      .filter((sp) => sp.layer === "building")
      .map((sp) => ({ sp, spec: classifyBuildingLight(sp.slug) }))
      .sort((a, b) => a.spec.priority - b.spec.priority);
    for (const { sp, spec } of buildingCandidates) {
      const [dx, dy] = sp.facingDir ? dirOffsets[sp.facingDir] : [0, 0.5];
      pushPixelLight(outLights, { x: sp.x + dx * TILE * 0.42, y: sp.y + dy * TILE * 0.42, z: 38, radius: spec.radius, color: spec.color, intensity: spec.intensity }, 94);
    }
  }
  return true;
}
