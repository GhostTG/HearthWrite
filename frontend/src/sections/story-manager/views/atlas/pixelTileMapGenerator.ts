import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W } from "./engine";
import { createTier3Rng } from "./tier3Cartography";
import { createPixelGroundPattern, drawBuildingTransitionDecals, drawCrispPixelRoadTile, drawPixelAtlasSprite, getPixelAtlasTileCanvas, quantizeCompassDir, type PixelAtlasCompassDir, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import { renderTerrainMicroDetails } from "./atlasTerrainPatterns";
import { pushPixelLight } from "./atlasLighting2d";
import type { WebGL2PointLight } from "./atlasWebGL2Lighting";
import type { CityStyle } from "./presets";
import * as AT from "./pixelTileMapAutoTile";
import * as PL from "./pixelTileMapPlacement";
export { renderPixelEnvironmentMap } from "./pixelTileMapEnv";
const { TILE, COLS, ROWS, SPRITE_SCALE, BIT_N, BIT_E, BIT_S, BIT_W, COMPASS_TO_RAD, hasAtlasSprite, makeGrid, inBounds, drawGridTile, drawTrueScaleSprite, mask4, renderAutoTiledWater, renderAutoTiledCliffs, renderAutoTiledRoadsAndBridges, renderYSortedSpritesAndWalls, canPlaceFootprint, markFootprint, frontingRoadMask, RADIAL_BUILDING_SLUGS, buildingSupportsDir } = AT;
const { pickFrontingCompassDir, GENRE_URBAN_KITS, carveRoadLine } = PL;
type PlacedSprite = AT.PlacedSprite;
void AP; void H; void W; void createTier3Rng; void createPixelGroundPattern; void drawBuildingTransitionDecals; void drawCrispPixelRoadTile; void drawPixelAtlasSprite; void getPixelAtlasTileCanvas; void quantizeCompassDir; void TILE; void COLS; void ROWS; void SPRITE_SCALE; void BIT_N; void BIT_E; void BIT_S; void BIT_W; void COMPASS_TO_RAD; void hasAtlasSprite; void makeGrid; void inBounds; void drawGridTile; void drawTrueScaleSprite; void mask4; void renderAutoTiledWater; void renderAutoTiledCliffs; void renderAutoTiledRoadsAndBridges; void renderYSortedSpritesAndWalls; void canPlaceFootprint; void markFootprint; void frontingRoadMask; void RADIAL_BUILDING_SLUGS; void buildingSupportsDir; void pickFrontingCompassDir; void GENRE_URBAN_KITS; void carveRoadLine;

export function renderPixelCityMap(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  cityStyle: CityStyle,
  seed: string,
  outLights?: WebGL2PointLight[],
): boolean {
  const groundPat = createPixelGroundPattern(ctx, genre, 64);
  const probeRoad = getPixelAtlasTileCanvas(genre, "23-road-h", TILE);
  const probeWater = getPixelAtlasTileCanvas(genre, "11-water-deep", TILE);
  if (!groundPat || !probeRoad || !probeWater) return false;

  const rng = createTier3Rng(`pixel-city-v3:${seed}:${cityStyle}:${genre}`);
  // Warm up RNG so neighboring seeds diverge dramatically right away
  for (let i = 0; i < 8; i++) rng();
  const kit = GENRE_URBAN_KITS[genre];
  const grid = makeGrid();

  // 1. SEED-DRIVEN MACRO GEOGRAPHY (6 distinct water & terrain topologies!)
  let riverCol = -1;
  let riverRow = -1;
  let waterLayout: "none" | "vert_east" | "vert_west" | "horiz" | "l_bend" | "coast_east" | "coast_west" | "coast_south" | "twin_canal" = "none";

  if (cityStyle === "coastal_bay") {
    const roll = rng();
    waterLayout = roll < 0.36 ? "coast_east" : roll < 0.72 ? "coast_west" : "coast_south";
  } else if (cityStyle === "canal_city") {
    waterLayout = rng() < 0.55 ? "twin_canal" : "l_bend";
  } else if (cityStyle === "river_port") {
    const roll = rng();
    waterLayout = roll < 0.28 ? "vert_east" : roll < 0.56 ? "vert_west" : roll < 0.80 ? "horiz" : "l_bend";
  } else if (cityStyle !== "hillside" && rng() < 0.32) {
    // Even planned_grid / walled_radial / crossroads occasionally feature a scenic river or canal!
    const roll = rng();
    waterLayout = roll < 0.4 ? "vert_east" : roll < 0.75 ? "vert_west" : "horiz";
  }

  const carveVerticalRiver = (startC: number, width: number, bendRow: number, bendDir: number) => {
    for (let r = 0; r < ROWS; r++) {
      const shift = r > bendRow ? bendDir : 0;
      for (let dc = 0; dc < width; dc++) {
        const c = startC + shift + dc;
        if (inBounds(c, r)) grid[r][c].water = true;
      }
      if (r === bendRow + 1 && bendDir !== 0) {
        const bridgeC = bendDir > 0 ? startC : startC + width - 1;
        if (inBounds(bridgeC, r)) grid[r][bridgeC].water = true;
      }
    }
  };

  const carveHorizontalRiver = (startR: number, height: number, bendCol: number, bendDir: number) => {
    for (let c = 0; c < COLS; c++) {
      const shift = c > bendCol ? bendDir : 0;
      for (let dr = 0; dr < height; dr++) {
        const r = startR + shift + dr;
        if (inBounds(c, r)) grid[r][c].water = true;
      }
      if (c === bendCol + 1 && bendDir !== 0) {
        const bridgeR = bendDir > 0 ? startR : startR + height - 1;
        if (inBounds(c, bridgeR)) grid[bridgeR][c].water = true;
      }
    }
  };

  if (waterLayout === "vert_east") {
    riverCol = 18 + Math.floor(rng() * 5); // cols 18..22
    const rw = rng() < 0.5 ? 2 : 3;
    const bendR = 6 + Math.floor(rng() * 7);
    const bendD = rng() < 0.5 ? 1 : -1;
    carveVerticalRiver(riverCol, rw, bendR, bendD);
  } else if (waterLayout === "vert_west") {
    riverCol = 5 + Math.floor(rng() * 5); // cols 5..9
    const rw = rng() < 0.5 ? 2 : 3;
    const bendR = 6 + Math.floor(rng() * 7);
    const bendD = rng() < 0.5 ? 1 : -1;
    carveVerticalRiver(riverCol, rw, bendR, bendD);
  } else if (waterLayout === "horiz") {
    riverRow = rng() < 0.5 ? 4 + Math.floor(rng() * 3) : 11 + Math.floor(rng() * 3);
    const rh = rng() < 0.5 ? 2 : 3;
    const bendC = 9 + Math.floor(rng() * 11);
    const bendD = rng() < 0.5 ? 1 : -1;
    carveHorizontalRiver(riverRow, rh, bendC, bendD);
  } else if (waterLayout === "l_bend") {
    const fromRight = rng() < 0.5;
    riverCol = fromRight ? 18 + Math.floor(rng() * 4) : 7 + Math.floor(rng() * 4);
    riverRow = 8 + Math.floor(rng() * 4);
    for (let r = 0; r <= riverRow + 1; r++) {
      for (let dc = 0; dc < 2; dc++) if (inBounds(riverCol + dc, r)) grid[r][riverCol + dc].water = true;
    }
    const cStart = fromRight ? riverCol : 0;
    const cEnd = fromRight ? COLS - 1 : riverCol + 1;
    for (let c = cStart; c <= cEnd; c++) {
      for (let dr = 0; dr < 2; dr++) if (inBounds(c, riverRow + dr)) grid[riverRow + dr][c].water = true;
    }
  } else if (waterLayout === "coast_east") {
    riverCol = COLS - 5;
    for (let r = 0; r < ROWS; r++) {
      const bayInset = r > 4 && r < 14 ? 1 : 0;
      for (let c = COLS - 4 - bayInset; c < COLS; c++) grid[r][c].water = true;
    }
  } else if (waterLayout === "coast_west") {
    riverCol = 0;
    for (let r = 0; r < ROWS; r++) {
      const bayInset = r > 4 && r < 14 ? 1 : 0;
      for (let c = 0; c < 4 + bayInset; c++) grid[r][c].water = true;
    }
  } else if (waterLayout === "coast_south") {
    riverRow = ROWS - 4;
    for (let c = 0; c < COLS; c++) {
      const bayInset = c > 6 && c < 22 ? 1 : 0;
      for (let r = ROWS - 3 - bayInset; r < ROWS; r++) grid[r][c].water = true;
    }
  } else if (waterLayout === "twin_canal") {
    const c1 = 8 + Math.floor(rng() * 3);
    const c2 = 19 + Math.floor(rng() * 3);
    riverCol = c2;
    carveVerticalRiver(c1, 2, 99, 0);
    carveVerticalRiver(c2, 2, 99, 0);
  } else if (cityStyle === "hillside") {
    const hillMode = Math.floor(rng() * 3);
    const r0 = hillMode === 0 ? 1 : hillMode === 1 ? 5 : 2;
    const r1 = hillMode === 0 ? 7 : hillMode === 1 ? 12 : 8;
    const c0 = hillMode === 0 ? 6 + Math.floor(rng() * 4) : hillMode === 1 ? 9 : 14;
    const c1 = Math.min(COLS - 2, c0 + 12);
    for (let r = r0; r <= r1; r++) {
      for (let c = c0; c <= c1; c++) grid[r][c].elev = 1;
    }
  }

  // Determine fortification perimeter FIRST (adapts cleanly to whichever bank holds the main town!)
  const wantsWall =
    kit.allowMedievalWalls &&
    (cityStyle === "walled_radial" || cityStyle === "fortress" || (genre === "fantasy" && cityStyle === "river_port" && rng() < 0.72));
  let wLeft = 2;
  let wRight = COLS - 3;
  let wTop = 2;
  let wBot = ROWS - 3;
  if (wantsWall) {
    if (waterLayout === "vert_east" || waterLayout === "coast_east") {
      wLeft = 2 + Math.floor(rng() * 2);
      wRight = Math.max(wLeft + 10, riverCol - 2);
    } else if (waterLayout === "vert_west" || waterLayout === "coast_west") {
      wLeft = Math.min(COLS - 13, (riverCol > 0 ? riverCol + 4 : 6));
      wRight = COLS - 3;
    } else if (waterLayout === "horiz" && riverRow >= 10) {
      wTop = 1;
      wBot = Math.max(wTop + 7, riverRow - 2);
    } else if (waterLayout === "horiz" && riverRow < 10) {
      wTop = Math.min(ROWS - 9, riverRow + 4);
      wBot = ROWS - 2;
    } else if (waterLayout === "coast_south") {
      wTop = 2;
      wBot = Math.max(wTop + 8, riverRow - 2);
    }
  }

  // 2. SEED-VARIED URBAN STREET NETWORK (Dynamic block widths & setbacks!)
  const vRoads: number[] = [];
  const hRoads: number[] = [];

  if (cityStyle === "crossroads") {
    const mc = 11 + Math.floor(rng() * 8);
    const mr = 7 + Math.floor(rng() * 5);
    vRoads.push(mc);
    hRoads.push(mr);
    carveRoadLine(grid, mc, 0, mc, ROWS - 1);
    carveRoadLine(grid, 0, mr, COLS - 1, mr);
  } else {
    // Generate vertical avenues with seed-varied start & 5..7 tile block widths
    let vc = 2 + Math.floor(rng() * 3);
    while (vc < COLS - 2) {
      const hitsVertWater =
        (waterLayout === "vert_east" || waterLayout === "vert_west" || waterLayout === "twin_canal" || waterLayout === "l_bend") &&
        Math.abs(vc - (riverCol + 1)) <= 2;
      const hitsCoast =
        (waterLayout === "coast_east" && vc >= COLS - 6) ||
        (waterLayout === "coast_west" && vc <= 5);
      const hitsWall = wantsWall && (Math.abs(vc - wLeft) <= 2 || Math.abs(vc - wRight) <= 2);
      if (!hitsVertWater && !hitsCoast && !hitsWall) {
        vRoads.push(vc);
        carveRoadLine(grid, vc, 0, vc, ROWS - 1);
      }
      vc += 5 + Math.floor(rng() * 3); // 5, 6, or 7 tile blocks!
    }
    if (vRoads.length === 0) {
      vRoads.push(14);
      carveRoadLine(grid, 14, 0, 14, ROWS - 1);
    }

    // Generate horizontal avenues with seed-varied start & 4..6 tile block heights
    let hr = 2 + Math.floor(rng() * 3);
    while (hr < ROWS - 2) {
      const hitsHorizWater =
        (waterLayout === "horiz" || waterLayout === "l_bend") &&
        riverRow > 0 &&
        Math.abs(hr - (riverRow + 1)) <= 2;
      const hitsCoastS = waterLayout === "coast_south" && hr >= ROWS - 5;
      const hitsWall = wantsWall && (Math.abs(hr - wTop) <= 2 || Math.abs(hr - wBot) <= 2);
      if (!hitsHorizWater && !hitsCoastS && !hitsWall) {
        hRoads.push(hr);
        carveRoadLine(grid, 0, hr, COLS - 1, hr);
      }
      hr += 4 + Math.floor(rng() * 3); // 4, 5, or 6 tile blocks!
    }
    if (hRoads.length === 0) {
      hRoads.push(9);
      carveRoadLine(grid, 0, 9, COLS - 1, 9);
    }
  }

  // 3. SEED-VARIED CIVIC PLAZA & GREEN PARK BLOCK
  const validIntersections: Array<[number, number]> = [];
  for (const vc of vRoads) {
    for (const hr of hRoads) {
      if (!grid[hr][vc].water && vc >= 4 && vc <= COLS - 5 && hr >= 3 && hr <= ROWS - 4) {
        validIntersections.push([vc, hr]);
      }
    }
  }
  const [plazaC, plazaR] =
    validIntersections.length > 0
      ? validIntersections[Math.floor(rng() * validIntersections.length)]
      : [vRoads[0] ?? 12, hRoads[0] ?? 8];

  if (genre !== "contemporary") {
    for (let dr = -1; dr <= 1; dr++) {
      for (let dc = -1; dc <= 1; dc++) {
        const nc = plazaC + dc;
        const nr = plazaR + dr;
        if (inBounds(nc, nr) && !grid[nr][nc].water) {
          grid[nr][nc].plaza = true;
          grid[nr][nc].occupied = true;
        }
      }
    }
  }

  // Pick a random interior block (not containing the plaza) as a City Park!
  const parkCandidates: Array<[number, number, number, number]> = [];
  for (let vi = 0; vi < vRoads.length - 1; vi++) {
    for (let hi = 0; hi < hRoads.length - 1; hi++) {
      const c0 = vRoads[vi] + 1;
      const c1 = vRoads[vi + 1] - 1;
      const r0 = hRoads[hi] + 1;
      const r1 = hRoads[hi + 1] - 1;
      if (c1 - c0 >= 2 && r1 - r0 >= 2) {
        parkCandidates.push([c0, c1, r0, r1]);
      }
    }
  }
  let parkC0 = -1, parkC1 = -1, parkR0 = -1, parkR1 = -1;
  if (parkCandidates.length > 0) {
    [parkC0, parkC1, parkR0, parkR1] = parkCandidates[Math.floor(rng() * parkCandidates.length)];
    for (let r = parkR0; r <= parkR1; r++) {
      for (let c = parkC0; c <= parkC1; c++) {
        if (!grid[r][c].water && !grid[r][c].road && !grid[r][c].plaza) {
          grid[r][c].park = true;
        }
      }
    }
  }

  // 4. FORTIFICATION WALLS (STRICTLY Fantasy / Historical / Post-Apoc walled styles ONLY!)
  if (wantsWall) {
    for (let c = wLeft; c <= wRight; c++) {
      if (!grid[wTop][c].water) grid[wTop][c].wall = true;
      if (!grid[wBot][c].water) grid[wBot][c].wall = true;
    }
    for (let r = wTop; r <= wBot; r++) {
      if (!grid[r][wLeft].water) grid[r][wLeft].wall = true;
      if (!grid[r][wRight].water) grid[r][wRight].wall = true;
    }
  }

  // 5. BASE RENDER PASS: CRISP 512px PIXEL GROUND + WORLD MICRO-DETAILS -> WATER -> CLIFFS
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.fillStyle = groundPat;
  ctx.fillRect(0, 0, W, H);
  ctx.restore();
  renderTerrainMicroDetails(ctx, genre, W, H, seed);

  renderAutoTiledWater(ctx, grid, genre);
  renderAutoTiledCliffs(ctx, grid, genre);

  // 6. GRAND HERO LANDMARK (At most ONE massive 3x3 Castle Keep inside Fantasy cities!)
  const sprites: PlacedSprite[] = [];
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  const uniquePlaced = new Set<string>();

  if (genre === "fantasy") {
    // Search inside the fortified core near downtown for a clean 3x3 keep lot fronting a street
    let keepPlaced = false;
    for (let r = wTop + 1; r < wBot - 3 && !keepPlaced; r++) {
      for (let c = wLeft + 1; c < wRight - 3 && !keepPlaced; c++) {
        if (!canPlaceFootprint(grid, c, r, 3, 3)) continue;
        const keepFront = frontingRoadMask(grid, c, r, 3, 3);
        const keepDir = pickFrontingCompassDir(keepFront, "fantasy", "f09-keep", rng);
        if (!keepDir || !buildingSupportsDir("fantasy", "f09-keep", keepDir)) continue;
        markFootprint(grid, c, r, 3, 3);
        const keepLegacyWest =
          keepDir === "w" && !hasAtlasSprite("fantasy", "f09-keep-w") && hasAtlasSprite("fantasy", "f09-keep-e");
        sprites.push({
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

  // 6b. ZONED, ROAD-FRONTAGE BUILDING PLACEMENT (ZERO OFF-ROAD FLOATING HOUSES!)
  for (let r = 1; r < ROWS - 2; r++) {
    for (let c = 1; c < COLS - 2; c++) {
      if (grid[r][c].occupied || grid[r][c].road || grid[r][c].water || grid[r][c].park || grid[r][c].wall) continue;

      // Determine urban zone by distance to downtown plaza & river
      const distCenter = Math.hypot(c - plazaC, r - plazaR);
      const nearRiver = riverCol > 0 && Math.abs(c - riverCol) <= 4;
      const pool =
        distCenter < 6.5
          ? kit.downtown.length > 0 && rng() < 0.55
            ? kit.downtown
            : kit.commercial
          : nearRiver && kit.industrial.length > 0 && rng() < 0.65
            ? kit.industrial
            : distCenter < 11 && rng() < 0.45
              ? kit.commercial
              : kit.residential;

      if (pool.length === 0) continue;
      let spec = pick(pool);
      // Limit unique fantasy wizard tower to at most 1 per city
      if (spec.slug === "f33-wizard-tower" && uniquePlaced.has("f33-wizard-tower")) {
        spec = kit.commercial[0] ?? spec;
      }
      if (spec.slug === "f33-wizard-tower") uniquePlaced.add("f33-wizard-tower");

      if (!canPlaceFootprint(grid, c, r, spec.tw, spec.th)) continue;
      // HARD URBAN DESIGN RULE: Every doorway MUST open directly onto a road or plaza!
      const frontage = frontingRoadMask(grid, c, r, spec.tw, spec.th);
      const facingDir = pickFrontingCompassDir(frontage, genre, spec.slug, rng);
      if (!facingDir) continue;
      // Require true directional sprite for E/W/N/diagonal frontage so doorways always face the street!
      if (!buildingSupportsDir(genre, spec.slug, facingDir)) {
        const dirCandidate = [...pool, ...kit.commercial, ...kit.residential, ...kit.industrial].find(
          (s) => s.tw <= spec.tw && s.th <= spec.th && buildingSupportsDir(genre, s.slug, facingDir),
        );
        if (!dirCandidate) continue;
        spec = dirCandidate;
      }
      // Leave occasional landscaped yard/courtyard breathing room in residential neighborhoods
      if (pool === kit.residential && rng() < 0.14) continue;

      markFootprint(grid, c, r, spec.tw, spec.th);
      // Nudge buildings flush up to their fronting street curb!
      const curbNudgeX =
        facingDir === "e"
          ? TILE * 0.28
          : facingDir === "w"
            ? -TILE * 0.28
            : facingDir === "se" || facingDir === "ne"
              ? TILE * 0.16
              : facingDir === "sw" || facingDir === "nw"
                ? -TILE * 0.16
                : 0;
      const curbNudgeY =
        facingDir === "s"
          ? TILE * 0.10
          : facingDir === "n"
            ? -TILE * 0.10
            : facingDir === "se" || facingDir === "sw"
              ? TILE * 0.08
              : facingDir === "ne" || facingDir === "nw"
                ? -TILE * 0.08
                : 0;
      const cx = (c + spec.tw * 0.5) * TILE + curbNudgeX;
      // Anchor tall 3-row hero buildings in their lower 2 rows so spires rise cleanly into their reserved north tile
      const cy = (spec.th >= 3 ? (r + spec.th - 1.15) * TILE : (r + spec.th * 0.5) * TILE) + curbNudgeY;
      // Prefer true 3D directional sprites (zero mirrored sun shadows); mirror -e only for legacy West-facing packs lacking -w
      const useLegacyWestMirror =
        facingDir === "w" && !hasAtlasSprite(genre, `${spec.slug}-w`) && hasAtlasSprite(genre, `${spec.slug}-e`);
      const finalSlug = useLegacyWestMirror ? `${spec.slug}-e` : spec.slug;
      const finalRotRad = useLegacyWestMirror ? 0 : COMPASS_TO_RAD[facingDir];
      const finalFlipX = useLegacyWestMirror;
      sprites.push({
        genre,
        slug: finalSlug,
        x: cx,
        y: cy,
        scaleMul: spec.scaleMul,
        rotRad: finalRotRad,
        flipX: finalFlipX,
        facingDir,
        layer: "building",
      });
    }
  }

  // 7. CIVIC PLAZA FOCAL FEATURE (Fountain/Shield Gen/Clocktower — NEVER piled benches!)
  if (genre !== "contemporary" && inBounds(plazaC, plazaR) && !grid[plazaR][plazaC].water) {
    sprites.push({
      genre,
      slug: kit.plazaCenter,
      x: plazaC * TILE + TILE * 0.5,
      y: plazaR * TILE + TILE * 0.5,
      scaleMul: 1.05,
      layer: "prop",
    });
    if (kit.plazaCorner) {
      for (const [dc, dr] of [[-1, -1], [1, -1], [-1, 1], [1, 1]]) {
        const nc = plazaC + dc;
        const nr = plazaR + dr;
        if (inBounds(nc, nr) && grid[nr][nc].plaza) {
          sprites.push({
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

  // 8. VEHICLES STRICTLY ON ROAD TILES (True scale!)
  if (kit.vehicles.length > 0) {
    let placedVehicles = 0;
    for (let r = 1; r < ROWS - 1 && placedVehicles < 9; r++) {
      for (let c = 1; c < COLS - 1 && placedVehicles < 9; c++) {
        const cell = grid[r][c];
        if (!cell.road || cell.water || cell.plaza || cell.wall) continue;
        const m = mask4(grid, c, r, (n) => n.road || n.plaza, false);
        // Only place vehicles on straight road segments (never blocking intersections)
        const isStraightH = m === (BIT_E | BIT_W);
        const isStraightV = m === (BIT_N | BIT_S);
        if (!isStraightH && !isStraightV) continue;
        if (rng() > 0.14) continue;
        const vSlug = pick(kit.vehicles);
        // Use TRUE 3D rotated upright vehicle sprites (rotRad = 0 always — zero sky-tilted 2D rotations!)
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
          if (reverseDir && hasWest) {
            finalVRot = COMPASS_TO_RAD.w;
          } else if (!reverseDir && hasEast) {
            finalVRot = COMPASS_TO_RAD.e;
          } else {
            finalVSlug = hasEast ? `${vSlug}-e` : vSlug;
            finalFlipX = reverseDir;
          }
        } else if (reverseDir && hasNorth) {
          finalVRot = COMPASS_TO_RAD.n;
        }
        sprites.push({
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

  // 9. PIERS & BOATS (Auto-detects any open West, East, or North waterfront bank — never on walls or bridges!)
  if (kit.allowPiers && waterLayout !== "none") {
    let piersPlaced = 0;
    for (let r = 3; r < ROWS - 3 && piersPlaced < 3; r += 3) {
      for (let c = 1; c < COLS - 1 && piersPlaced < 3; c++) {
        if (!grid[r][c].water || grid[r][c].road) continue;
        const nearBridge =
          (inBounds(c, r - 1) && grid[r - 1][c].road) ||
          (inBounds(c, r + 1) && grid[r + 1][c].road) ||
          (inBounds(c - 1, r) && grid[r][c - 1].road) ||
          (inBounds(c + 1, r) && grid[r][c + 1].road);
        if (nearBridge) continue;
        // West bank -> pier extends East into water
        if (!grid[r][c - 1].water && !grid[r][c - 1].wall && inBounds(c + 1, r) && grid[r][c + 1].water) {
          if (rng() < 0.45) {
            sprites.push({
              genre: "fantasy",
              slug: "f31-pier-ew",
              x: c * TILE + TILE * 0.72,
              y: r * TILE + TILE * 0.5,
              scaleMul: 0.92,
              flipX: false,
              layer: "prop",
            });
            piersPlaced++;
          }
        } else if (!grid[r][c + 1].water && !grid[r][c + 1].wall && inBounds(c - 1, r) && grid[r][c - 1].water) {
          // East bank -> pier extends West into water
          if (rng() < 0.45) {
            sprites.push({
              genre: "fantasy",
              slug: "f31-pier-ew",
              x: c * TILE + TILE * 0.28,
              y: r * TILE + TILE * 0.5,
              scaleMul: 0.92,
              flipX: true,
              layer: "prop",
            });
            piersPlaced++;
          }
        }
      }
    }
  }

  // 10. CITY PARK TREES, BENCHES & GREENBELT LANDSCAPING (STRICT CLEARANCE — ZERO TREES ON WALLS/ROADS/STALLS!)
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

      if (cell.park) {
        if (c === Math.floor((parkC0 + parkC1) * 0.5) && r === Math.floor((parkR0 + parkR1) * 0.5) && kit.parkProps.length > 0) {
          sprites.push({
            genre,
            slug: kit.parkProps[0],
            x: c * TILE + TILE * 0.5,
            y: r * TILE + TILE * 0.5,
            scaleMul: 0.72,
            layer: "prop",
          });
        } else if (hasTreeClearance(c, r) && rng() < 0.34) {
          sprites.push({
            genre,
            slug: pick(kit.trees),
            x: c * TILE + TILE * 0.5,
            y: r * TILE + TILE * 0.5,
            scaleMul: 0.78 + rng() * 0.12,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
      } else if (hasTreeClearance(c, r) && rng() < 0.2) {
        // Greenbelt trees & bushes in remaining open yard/meadow tiles (strictly clear of walls/roads!)
        const isTree = rng() < 0.7;
        sprites.push({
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

  // 10b. ROADS & BRIDGES FIRST (with widened 5px sidewalks), THEN BUILDING CONNECTION PATHS
  // snapping pixel-exact to the fronting road sidewalk edge so every walkway carves a clean
  // curb-cut through the building-facing sidewalk border!
  renderAutoTiledRoadsAndBridges(ctx, grid, genre);

  const findRoadSnapEdges = (bx: number, by: number, dir: PixelAtlasCompassDir) => {
    const bc = Math.floor(bx / TILE);
    const br = Math.floor(by / TILE);
    let snapEdgeX: number | undefined;
    let snapEdgeY: number | undefined;
    // Search outward 1..2 tiles in the facing direction for the fronting road/plaza tile
    if (dir === "s" || dir === "se" || dir === "sw") {
      for (let dr = 1; dr <= 2; dr++) {
        const nr = br + dr;
        if (inBounds(bc, nr) && (grid[nr][bc].road || grid[nr][bc].plaza)) {
          snapEdgeY = nr * TILE + (grid[nr][bc].plaza ? 0 : 1);
          break;
        }
      }
    } else if (dir === "n" || dir === "ne" || dir === "nw") {
      for (let dr = 1; dr <= 2; dr++) {
        const nr = br - dr;
        if (inBounds(bc, nr) && (grid[nr][bc].road || grid[nr][bc].plaza)) {
          snapEdgeY = (nr + 1) * TILE - (grid[nr][bc].plaza ? 0 : 1);
          break;
        }
      }
    }
    if (dir === "e" || dir === "se" || dir === "ne") {
      for (let dc = 1; dc <= 2; dc++) {
        const nc = bc + dc;
        if (inBounds(nc, br) && (grid[br][nc].road || grid[br][nc].plaza)) {
          snapEdgeX = nc * TILE + (grid[br][nc].plaza ? 0 : 1);
          break;
        }
      }
    } else if (dir === "w" || dir === "sw" || dir === "nw") {
      for (let dc = 1; dc <= 2; dc++) {
        const nc = bc - dc;
        if (inBounds(nc, br) && (grid[br][nc].road || grid[br][nc].plaza)) {
          snapEdgeX = (nc + 1) * TILE - (grid[br][nc].plaza ? 0 : 1);
          break;
        }
      }
    }
    return { snapEdgeX, snapEdgeY };
  };

  for (const sp of sprites) {
    if (sp.layer === "building") {
      const fDir = sp.facingDir ?? quantizeCompassDir(sp.rotRad ?? 0);
      const { snapEdgeX, snapEdgeY } = findRoadSnapEdges(sp.x, sp.y, fDir);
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

  // 10c. PLAZA GROUND RING (flat decal underneath walls & sprites)
  if (genre !== "contemporary" && inBounds(plazaC, plazaR) && !grid[plazaR][plazaC].water) {
    drawPixelAtlasSprite(
      ctx,
      genre,
      "dec-plaza-ring-lg",
      plazaC * TILE + TILE * 0.5,
      plazaR * TILE + TILE * 0.5,
      TILE * 2.25,
      0,
    );
  }

  // 11. PAINTER'S Y-SORTED RENDERING (walls, gatehouses, buildings, trees & vehicles interleaved by Y)
  renderYSortedSpritesAndWalls(ctx, sprites, grid, genre);

  // 12. COLLECT GENUINE POINT-LIGHT EMITTERS FOR DYNAMIC 2D / WEBGL2 LIGHTING
  if (outLights) {
    const lampCol: readonly [number, number, number] =
      genre === "scifi" ? [0.28, 0.88, 1.0] : genre === "contemporary" ? [1.0, 0.86, 0.62] : genre === "postApoc" ? [1.0, 0.54, 0.20] : [1.0, 0.70, 0.30];

    // a) Civic plaza focal lantern / holo-statue / burn-barrel fire
    if (inBounds(plazaC, plazaR) && !grid[plazaR][plazaC].water) {
      pushPixelLight(outLights, {
        x: plazaC * TILE + TILE * 0.5,
        y: plazaR * TILE + TILE * 0.5,
        z: 46,
        radius: 142,
        color: genre === "scifi" ? [0.24, 0.88, 1.0] : genre === "postApoc" ? [1.0, 0.48, 0.16] : [1.0, 0.74, 0.34],
        intensity: genre === "postApoc" ? 1.12 : 1.0,
      }, 48);
    }

    // b) Fortification gatehouse braziers where roads cross curtain walls
    if (wantsWall) {
      const gateCoords: Array<[number, number]> = [];
      for (const vc of vRoads) gateCoords.push([vc, wTop], [vc, wBot]);
      for (const hr of hRoads) gateCoords.push([wLeft, hr], [wRight, hr]);
      for (const [gc, gr] of gateCoords) {
        if (inBounds(gc, gr) && grid[gr][gc].wall) {
          pushPixelLight(outLights, { x: gc * TILE + TILE * 0.5, y: gr * TILE + TILE * 0.5, z: 42, radius: 112, color: [1.0, 0.54, 0.18], intensity: 0.96 }, 64);
        }
      }
    }

    // c) Streetlamps at major road intersections (distributed across the city)
    for (const [ic, ir] of validIntersections) {
      pushPixelLight(outLights, { x: ic * TILE + TILE * 0.5, y: ir * TILE + TILE * 0.5, z: 44, radius: 116, color: lampCol, intensity: 0.86 }, 110);
    }

    // d) Lit tavern / shop / landmark windows & sci-fi neon beacons along building facades
    const dirOffsets: Record<PixelAtlasCompassDir, readonly [number, number]> = {
      n: [0, -1], s: [0, 1], e: [1, 0], w: [-1, 0],
      ne: [0.7, -0.7], nw: [-0.7, -0.7], se: [0.7, 0.7], sw: [-0.7, 0.7],
    };
    const classifyBuildingLight = (slug: string): { color: readonly [number, number, number]; radius: number; intensity: number; priority: number } => {
      if (/(wizard|observatory|alchemist|holo|cinema)/.test(slug)) return { color: [0.76, 0.44, 1.0], radius: 118, intensity: 0.96, priority: 0 };
      if (/(quantum|reactor|warp-gate|arcology|elevator|comms|cyber|synth|medbay|shield)/.test(slug)) return { color: [0.24, 0.88, 1.0], radius: 122, intensity: 0.98, priority: 0 };
      if (/(tavern|blacksmith|foundry|factory|bakery|diner|cafe|inn|keep|cathedral|opera|citadel|market|bar)/.test(slug)) {
        return { color: genre === "contemporary" ? [1.0, 0.82, 0.48] : [1.0, 0.60, 0.22], radius: 112, intensity: 0.92, priority: 1 };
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

