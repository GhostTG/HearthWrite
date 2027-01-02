import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W } from "./engine";
import { createTier3Rng } from "./tier3Cartography";
import { createPixelGroundPattern, drawBuildingTransitionDecals, drawCrispPixelRoadTile, drawPixelAtlasSprite, getPixelAtlasTileCanvas, quantizeCompassDir, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import { drawPixelDirtTrailTile, renderTerrainMicroDetails } from "./atlasTerrainPatterns";
import { pushPixelLight } from "./atlasLighting2d";
import type { WebGL2PointLight } from "./atlasWebGL2Lighting";
import type { EnvironmentStyle } from "./environmentSim";
import * as AT from "./pixelTileMapAutoTile";
import * as PL from "./pixelTileMapPlacement";
const { TILE, COLS, ROWS, SPRITE_SCALE, BIT_N, BIT_E, BIT_S, BIT_W, COMPASS_TO_RAD, hasAtlasSprite, makeGrid, inBounds, drawGridTile, drawTrueScaleSprite, mask4, renderAutoTiledWater, renderAutoTiledCliffs, renderAutoTiledRoadsAndBridges, renderAutoTiledWalls, canPlaceFootprint, markFootprint, frontingRoadMask, RADIAL_BUILDING_SLUGS, buildingSupportsDir } = AT;
const { carveRoadLine, pickFrontingCompassDir } = PL;
type PlacedSprite = AT.PlacedSprite; void AP; void H; void W; void createPixelGroundPattern; void drawBuildingTransitionDecals; void drawCrispPixelRoadTile; void drawPixelAtlasSprite; void getPixelAtlasTileCanvas; void quantizeCompassDir; void TILE; void COLS; void ROWS; void SPRITE_SCALE; void BIT_N; void BIT_E; void BIT_S; void BIT_W; void COMPASS_TO_RAD; void hasAtlasSprite; void makeGrid; void inBounds; void drawGridTile; void drawTrueScaleSprite; void mask4; void renderAutoTiledWater; void renderAutoTiledCliffs; void renderAutoTiledRoadsAndBridges; void renderAutoTiledWalls; void canPlaceFootprint; void markFootprint; void frontingRoadMask; void RADIAL_BUILDING_SLUGS; void buildingSupportsDir; void carveRoadLine; void pickFrontingCompassDir;

type EnvBiomePalette = {
  primaryTrees: readonly string[];
  accentTrees: readonly string[];
  edgeUndergrowth: readonly string[];
  meadowClusters: readonly string[];
  riparianProps: readonly string[];
  landmarks: readonly string[];
  trailBase: string;
  trailAlt: string;
  trailEdge: string;
  trailPebble: string;
  canopyShade: string;
};

const FOREST_SUB_BIOMES: readonly EnvBiomePalette[] = [
  {
    // Emerald Oak Woods (classic RPG woodland: oaks + subtle birch accents)
    primaryTrees: ["n55-oak-grove", "n01-ancient-oak", "40-oak-tree"],
    accentTrees: ["n02-birch-grove", "n58-birch-thicket"],
    edgeUndergrowth: ["n19-fern-cluster", "n63-woodland-thicket", "n29-fallen-mossy-log", "44-bush"],
    meadowClusters: ["n22-wildflower-meadow", "n34-prairie-grass", "n65-meadow-shrub-flowers"],
    riparianProps: ["n66-riverside-reeds-shrubs", "n19-fern-cluster", "43-rock-mossy"],
    landmarks: ["n50-ranger-tent", "n44-standing-stones", "n52-trailhead-shrine", "f27-ruined-arch", "f35-stone-circle"],
    trailBase: AP.c175,
    trailAlt: AP.c176,
    trailEdge: AP.c177,
    trailPebble: AP.c178,
    canopyShade: "rgba(18, 42, 22, 0.24)",
  },
  {
    // Deep Pine Timberland (evergreen conifers + mossy boulders)
    primaryTrees: ["n56-pine-stand", "41-pine-tree", "n07-redwood-giant"],
    accentTrees: ["n04-cypress-spire", "n01-ancient-oak"],
    edgeUndergrowth: ["n19-fern-cluster", "n29-fallen-mossy-log", "n37-boulder-cluster", "n63-woodland-thicket"],
    meadowClusters: ["n34-prairie-grass", "n63-woodland-thicket"],
    riparianProps: ["n66-riverside-reeds-shrubs", "43-rock-mossy", "n37-boulder-cluster"],
    landmarks: ["n50-ranger-tent", "n44-standing-stones", "n42-hotspring-geyser", "f37-camp"],
    trailBase: AP.c179,
    trailAlt: AP.c180,
    trailEdge: AP.c181,
    trailPebble: AP.c182,
    canopyShade: "rgba(14, 34, 24, 0.28)",
  },
  {
    // Autumn Maple Hollow (warm amber maples + golden oaks)
    primaryTrees: ["n59-autumn-grove", "n12-autumn-maple"],
    accentTrees: ["n55-oak-grove", "n58-birch-thicket"],
    edgeUndergrowth: ["n64-berry-bramble-cluster", "n29-fallen-mossy-log", "n30-mushroom-fairy-ring", "n19-fern-cluster"],
    meadowClusters: ["n24-sunflower-patch", "n34-prairie-grass"],
    riparianProps: ["n66-riverside-reeds-shrubs", "43-rock-mossy"],
    landmarks: ["n52-trailhead-shrine", "n50-ranger-tent", "f27-ruined-arch", "n46-ruined-obelisk"],
    trailBase: AP.c183,
    trailAlt: AP.c184,
    trailEdge: AP.c185,
    trailPebble: AP.c186,
    canopyShade: "rgba(44, 28, 14, 0.22)",
  },
  {
    // Blossom & Wisteria Glade (pastel spring grove — harmonious pinks/lavenders/birch)
    primaryTrees: ["n60-blossom-grove", "f18-blossom-tree"],
    accentTrees: ["n17-wisteria-arbor", "n02-birch-grove"],
    edgeUndergrowth: ["n65-meadow-shrub-flowers", "n19-fern-cluster", "n23-lavender-rows"],
    meadowClusters: ["n22-wildflower-meadow", "n65-meadow-shrub-flowers", "n23-lavender-rows"],
    riparianProps: ["n66-riverside-reeds-shrubs", "n19-fern-cluster", "43-rock-mossy"],
    landmarks: ["n52-trailhead-shrine", "n43-waterfall-pool", "n44-standing-stones", "f35-stone-circle"],
    trailBase: AP.c187,
    trailAlt: AP.c188,
    trailEdge: AP.c189,
    trailPebble: AP.c190,
    canopyShade: "rgba(32, 28, 42, 0.16)",
  },
  {
    // River Willow & Birch Vale (lush riparian greens)
    primaryTrees: ["n58-birch-thicket", "n02-birch-grove", "n55-oak-grove"],
    accentTrees: ["n06-swamp-willow", "n01-ancient-oak"],
    edgeUndergrowth: ["n19-fern-cluster", "n66-riverside-reeds-shrubs", "n29-fallen-mossy-log", "44-bush"],
    meadowClusters: ["n22-wildflower-meadow", "n34-prairie-grass"],
    riparianProps: ["n06-swamp-willow", "n66-riverside-reeds-shrubs", "43-rock-mossy"],
    landmarks: ["n50-ranger-tent", "n43-waterfall-pool", "f37-camp", "n44-standing-stones"],
    trailBase: AP.c191,
    trailAlt: AP.c192,
    trailEdge: AP.c193,
    trailPebble: AP.c194,
    canopyShade: "rgba(16, 40, 26, 0.24)",
  },
];

function selectEnvironmentPalette(
  genre: PixelAtlasGenre,
  style: EnvironmentStyle,
  rng: () => number,
): EnvBiomePalette {
  if (genre === "postApoc" || style === "battlefield") {
    return {
      primaryTrees: ["n13-deadwood-snag", "42-dead-tree"],
      accentTrees: ["n01-ancient-oak"],
      edgeUndergrowth: ["n37-boulder-cluster", "n29-fallen-mossy-log", "43-rock-mossy"],
      meadowClusters: ["n34-prairie-grass", "n45-stone-cairn"],
      riparianProps: ["43-rock-mossy", "n37-boulder-cluster"],
      landmarks: genre === "postApoc" ? ["p20-vault-bunker", "n46-ruined-obelisk"] : ["n46-ruined-obelisk", "f27-ruined-arch", "f38-crypt"],
      trailBase: AP.c195,
      trailAlt: AP.c196,
      trailEdge: AP.c197,
      trailPebble: AP.c198,
      canopyShade: "rgba(30, 26, 22, 0.22)",
    };
  }
  if (style === "mountain_pass") {
    return {
      primaryTrees: ["n57-snow-pine-stand", "n56-pine-stand", "n03-snow-pine"],
      accentTrees: ["n07-redwood-giant", "n14-bonsai-cliff-pine", "41-pine-tree"],
      edgeUndergrowth: ["n35-alpine-heather", "n37-boulder-cluster", "n19-fern-cluster", "n45-stone-cairn"],
      meadowClusters: ["n35-alpine-heather", "n45-stone-cairn"],
      riparianProps: ["n37-boulder-cluster", "43-rock-mossy", "n40-ice-spire-cluster"],
      landmarks: ["n44-standing-stones", "n50-ranger-tent", "n52-trailhead-shrine", "n42-hotspring-geyser"],
      trailBase: AP.c199,
      trailAlt: AP.c200,
      trailEdge: AP.c201,
      trailPebble: AP.c202,
      canopyShade: "rgba(18, 28, 36, 0.22)",
    };
  }
  if (style === "coastline") {
    return {
      primaryTrees: ["n62-cypress-orchard", "n04-cypress-spire", "n16-olive-gnarled"],
      accentTrees: ["n05-tropical-palm", "n15-mangrove-roots"],
      edgeUndergrowth: ["n66-riverside-reeds-shrubs", "n37-boulder-cluster", "n34-prairie-grass"],
      meadowClusters: ["n34-prairie-grass", "n22-wildflower-meadow"],
      riparianProps: ["n15-mangrove-roots", "n66-riverside-reeds-shrubs", "43-rock-mossy"],
      landmarks: ["n50-ranger-tent", "f27-ruined-arch", "n44-standing-stones"],
      trailBase: AP.c203,
      trailAlt: AP.c204,
      trailEdge: AP.c205,
      trailPebble: AP.c206,
      canopyShade: "rgba(20, 40, 28, 0.18)",
    };
  }
  if (style === "desert_oasis") {
    return {
      primaryTrees: ["n05-tropical-palm", "n16-olive-gnarled"],
      accentTrees: ["n09-saguaro-cactus", "n04-cypress-spire"],
      edgeUndergrowth: ["n37-boulder-cluster", "n34-prairie-grass", "n45-stone-cairn"],
      meadowClusters: ["n34-prairie-grass", "n09-saguaro-cactus"],
      riparianProps: ["n05-tropical-palm", "n66-riverside-reeds-shrubs", "43-rock-mossy"],
      landmarks: ["n50-ranger-tent", "n46-ruined-obelisk", "n44-standing-stones"],
      trailBase: AP.c207,
      trailAlt: AP.c208,
      trailEdge: AP.c209,
      trailPebble: AP.c210,
      canopyShade: "rgba(48, 34, 16, 0.16)",
    };
  }
  return FOREST_SUB_BIOMES[Math.floor(rng() * FOREST_SUB_BIOMES.length)];
}

/** Deterministic smooth 2D value noise in [0, 1] for organic woodland massing. */
function tileValueNoise(c: number, r: number, scale: number, seedOffset: number): number {
  const sx = c / scale + seedOffset;
  const sy = r / scale + seedOffset * 0.71;
  const ix = Math.floor(sx);
  const iy = Math.floor(sy);
  const fx = sx - ix;
  const fy = sy - iy;
  const ux = fx * fx * (3 - 2 * fx);
  const uy = fy * fy * (3 - 2 * fy);
  const hash = (x: number, y: number) => {
    const n = Math.sin(x * 127.1 + y * 311.7) * 43758.5453123;
    return n - Math.floor(n);
  };
  const a = hash(ix, iy);
  const b = hash(ix + 1, iy);
  const c0 = hash(ix, iy + 1);
  const d = hash(ix + 1, iy + 1);
  return a + (b - a) * ux + (c0 - a) * uy + (a - b - c0 + d) * ux * uy;
}

/**
 * Generates and renders a cohesive, grid-aligned v2 pixel-art Environment map
 * with seed-locked single-biome palettes, organic rivers/plateaus, worn-earth
 * footpaths + clean perpendicular bridges, a storytelling focal clearing vignette,
 * and spatially zoned woodland masses with uncluttered meadow breathing room.
 */
export function renderPixelEnvironmentMap(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  style: EnvironmentStyle,
  seed: string,
  outLights?: WebGL2PointLight[],
): boolean {
  // Let subterranean caverns use the specialized cavern SDF renderer
  if (style === "crystal_grotto" || style === "mine_network") return false;

  const groundPat = createPixelGroundPattern(ctx, genre, 64);
  const probeWater = getPixelAtlasTileCanvas(genre, "11-water-deep", TILE);
  const probeRoad = getPixelAtlasTileCanvas(genre, "23-road-h", TILE);
  if (!groundPat || !probeWater || !probeRoad) return false;

  const rng = createTier3Rng(`pixel-env-v4:${seed}:${style}:${genre}`);
  for (let i = 0; i < 8; i++) rng();
  const grid = makeGrid();
  const palette = selectEnvironmentPalette(genre, style, rng);
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];

  // Track organic dirt clearing tiles separately from roads
  const clearingMask: boolean[][] = Array.from({ length: ROWS }, () => Array(COLS).fill(false));

  // 1. COHESIVE MACRO GEOGRAPHY (Gentle meandering river, scenic pond, or highland pass)
  const envTopology: "vert_river" | "horiz_river" | "lake" | "cliff_only" =
    style === "desert_oasis"
      ? "lake"
      : style === "mountain_pass"
        ? (rng() < 0.45 ? "cliff_only" : "vert_river")
        : rng() < 0.38
          ? "vert_river"
          : rng() < 0.74
            ? "horiz_river"
            : "lake";

  let bridgeCol = Math.floor(COLS * 0.5);
  let bridgeRow = Math.floor(ROWS * 0.5);

  if (envTopology === "vert_river") {
    const baseCol = 9 + Math.floor(rng() * (COLS - 18)); // cols 9..20
    const riverW = style === "coastline" ? 3 : 2;
    const amp = 1.6 + rng() * 1.4;
    const phase = rng() * Math.PI * 2;
    bridgeRow = 6 + Math.floor(rng() * (ROWS - 12)); // clean bridge crossing row
    let prevCenter = baseCol;
    for (let r = 0; r < ROWS; r++) {
      // Keep a straight 3-row approach around bridgeRow so the bridge always spans cleanly
      const distBridge = Math.abs(r - bridgeRow);
      const rawOffset = Math.round(Math.sin((r / ROWS) * Math.PI * 1.6 + phase) * amp);
      const target = Math.max(4, Math.min(COLS - 6, baseCol + rawOffset));
      const center = distBridge <= 1 ? prevCenter : prevCenter + Math.sign(target - prevCenter);
      const minC = Math.min(prevCenter, center);
      const maxC = Math.max(prevCenter, center) + riverW - 1;
      for (let c = minC; c <= maxC; c++) if (inBounds(c, r)) grid[r][c].water = true;
      prevCenter = center;
    }
  } else if (envTopology === "horiz_river") {
    const baseRow = 6 + Math.floor(rng() * (ROWS - 12)); // rows 6..12
    const amp = 1.3 + rng() * 1.1;
    const phase = rng() * Math.PI * 2;
    bridgeCol = 8 + Math.floor(rng() * (COLS - 16)); // clean bridge crossing col
    let prevRow = baseRow;
    for (let c = 0; c < COLS; c++) {
      const distBridge = Math.abs(c - bridgeCol);
      const rawOffset = Math.round(Math.sin((c / COLS) * Math.PI * 1.6 + phase) * amp);
      const target = Math.max(4, Math.min(ROWS - 6, baseRow + rawOffset));
      const row = distBridge <= 1 ? prevRow : prevRow + Math.sign(target - prevRow);
      const minR = Math.min(prevRow, row);
      const maxR = Math.max(prevRow, row) + 1;
      for (let r = minR; r <= maxR; r++) if (inBounds(c, r)) grid[r][c].water = true;
      prevRow = row;
    }
  } else if (envTopology === "lake") {
    const lc = 9 + Math.floor(rng() * (COLS - 18));
    const lr = 6 + Math.floor(rng() * (ROWS - 12));
    const rx = 3 + Math.floor(rng() * 2);
    const ry = 2 + Math.floor(rng() * 2);
    for (let r = lr - ry; r <= lr + ry; r++) {
      for (let c = lc - rx; c <= lc + rx; c++) {
        if (inBounds(c, r) && Math.hypot((c - lc) / (rx + 0.45), (r - lr) / (ry + 0.45)) <= 1.0) {
          grid[r][c].water = true;
        }
      }
    }
    bridgeRow = lr < ROWS * 0.5 ? Math.min(ROWS - 4, lr + ry + 2) : Math.max(3, lr - ry - 2);
    bridgeCol = lc;
  }

  // 2. PRIMARY WINDING FOOTPATH (Carved BEFORE plateau so cliffs never collide parallel with roads!)
  if (envTopology === "horiz_river") {
    // Clean N-S trail crossing the river squarely at bridgeCol with one gentle bend well clear of water
    const bendSide = bridgeCol > COLS * 0.5 ? -1 : 1;
    const bendOffset = 3 + Math.floor(rng() * 3);
    const northTarget = Math.max(3, Math.min(COLS - 4, bridgeCol + bendSide * bendOffset));
    carveRoadLine(grid, bridgeCol, 0, bridgeCol, ROWS - 1);
    // Optional gentle branch well away from the river bank
    if (rng() < 0.45) {
      const branchR = 2;
      if (!grid[branchR][bridgeCol].water && !grid[branchR + 1][bridgeCol].water) {
        carveRoadLine(grid, bridgeCol, branchR, northTarget > bridgeCol ? COLS - 1 : 0, branchR);
      }
    }
  } else {
    // Clean E-W trail crossing the river (or skirting the pond) squarely at bridgeRow
    carveRoadLine(grid, 0, bridgeRow, COLS - 1, bridgeRow);
  }

  // 3. ORGANIC CORNER CLIFF PLATEAU (Strict 2-tile clearance from roads & water -> zero broken stair rows!)
  const hasPlateau = style === "mountain_pass" || envTopology === "cliff_only" || rng() < 0.42;
  if (hasPlateau) {
    const quad = Math.floor(rng() * 4); // 0=NW, 1=NE, 2=SW, 3=SE
    const pw = 8 + Math.floor(rng() * 4);
    const ph = 5 + Math.floor(rng() * 3);
    const pc0 = quad === 0 || quad === 2 ? 0 : COLS - pw;
    const pr0 = quad === 0 || quad === 1 ? 0 : ROWS - ph;
    const pc1 = pc0 + pw - 1;
    const pr1 = pr0 + ph - 1;

    const isClearForPlateau = (c: number, r: number): boolean => {
      for (let dr = -1; dr <= 1; dr++) {
        for (let dc = -1; dc <= 1; dc++) {
          const nc = c + dc;
          const nr = r + dr;
          if (!inBounds(nc, nr)) continue;
          if (grid[nr][nc].water || grid[nr][nc].road) return false;
        }
      }
      return true;
    };

    for (let r = pr0; r <= pr1; r++) {
      for (let c = pc0; c <= pc1; c++) {
        // Round the inner corner so the plateau looks organic rather than a rigid box
        const innerC = quad === 0 || quad === 2 ? pc1 : pc0;
        const innerR = quad === 0 || quad === 1 ? pr1 : pr0;
        if (Math.abs(c - innerC) + Math.abs(r - innerR) <= 1) continue;
        if (inBounds(c, r) && isClearForPlateau(c, r)) {
          grid[r][c].elev = 1;
        }
      }
    }
  }

  // 4. FOCAL STORYTELLING CLEARING VIGNETTE (Connected to main trail via dirt spur!)
  const sprites: PlacedSprite[] = [];
  let focalC = -1;
  let focalR = -1;
  const candidateSpots: Array<{ c: number; r: number; distRoad: number }> = [];

  for (let r = 3; r < ROWS - 3; r++) {
    for (let c = 4; c < COLS - 4; c++) {
      if (grid[r][c].elev > 0) continue;
      if (!canPlaceFootprint(grid, c - 1, r - 1, 3, 3)) continue;
      // Ensure 3x3 clearing doesn't straddle a cliff edge
      let flat = true;
      for (let dr = -1; dr <= 1 && flat; dr++) {
        for (let dc = -1; dc <= 1 && flat; dc++) {
          if (grid[r + dr][c + dc].elev > 0) flat = false;
        }
      }
      if (!flat) continue;
      // Measure distance to nearest road tile (ideal: 3..6 tiles off the main trail)
      let minRoad = 99;
      for (let rr = 0; rr < ROWS; rr++) {
        for (let cc = 0; cc < COLS; cc++) {
          if (grid[rr][cc].road) {
            const d = Math.abs(cc - c) + Math.abs(rr - r);
            if (d < minRoad) minRoad = d;
          }
        }
      }
      if (minRoad >= 3 && minRoad <= 7) {
        candidateSpots.push({ c, r, distRoad: minRoad });
      }
    }
  }

  if (candidateSpots.length > 0) {
    const chosen = pick(candidateSpots);
    focalC = chosen.c;
    focalR = chosen.r;
    markFootprint(grid, focalC - 1, focalR - 1, 3, 3);

    // Paint a soft organic dirt clearing floor under the focal vignette
    for (let dr = -1; dr <= 1; dr++) {
      for (let dc = -1; dc <= 1; dc++) {
        if (Math.abs(dr) === 1 && Math.abs(dc) === 1 && rng() < 0.65) continue;
        if (inBounds(focalC + dc, focalR + dr) && !grid[focalR + dr][focalC + dc].water) {
          clearingMask[focalR + dr][focalC + dc] = true;
        }
      }
    }

    // Connect clearing cleanly to the nearest non-water road tile via a short dirt spur
    let nearestRoad: { c: number; r: number } | null = null;
    let bestD = 99;
    for (let rr = 0; rr < ROWS; rr++) {
      for (let cc = 0; cc < COLS; cc++) {
        if (grid[rr][cc].road && !grid[rr][cc].water && grid[rr][cc].elev === 0) {
          const d = Math.abs(cc - focalC) + Math.abs(rr - focalR);
          if (d < bestD) {
            bestD = d;
            nearestRoad = { c: cc, r: rr };
          }
        }
      }
    }
    if (nearestRoad) {
      // Only carve spur if it won't cross water or cliff
      let cc = focalC;
      let rr = focalR;
      const spurCells: Array<[number, number]> = [];
      let spurSafe = true;
      while (cc !== nearestRoad.c && spurSafe) {
        cc += nearestRoad.c > cc ? 1 : -1;
        if (grid[rr][cc].water || grid[rr][cc].elev > 0) spurSafe = false;
        else spurCells.push([cc, rr]);
      }
      while (rr !== nearestRoad.r && spurSafe) {
        rr += nearestRoad.r > rr ? 1 : -1;
        if (grid[rr][cc].water || grid[rr][cc].elev > 0) spurSafe = false;
        else spurCells.push([cc, rr]);
      }
      if (spurSafe) {
        for (const [sc, sr] of spurCells) grid[sr][sc].road = true;
      }
    }

    // Place the focal landmark + story-consistent companion vignette props
    const landmarkSlug =
      genre === "scifi"
        ? "08-outpost"
        : genre === "contemporary"
          ? "n50-ranger-tent"
          : pick(palette.landmarks);

    sprites.push({
      genre: landmarkSlug.startsWith("f") || landmarkSlug.startsWith("n") ? "fantasy" : genre,
      slug: landmarkSlug,
      x: focalC * TILE + TILE * 0.5,
      y: focalR * TILE + TILE * 0.45,
      scaleMul: 1.28,
      layer: "building",
    });

    if (landmarkSlug === "n50-ranger-tent" || landmarkSlug === "f37-camp") {
      // Complete camp vignette: campfire + fallen log seat + wood-chopping stump
      sprites.push({
        genre: "fantasy",
        slug: "n49-woodland-campfire",
        x: (focalC + 0.95) * TILE,
        y: (focalR + 0.85) * TILE,
        scaleMul: 0.82,
        layer: "prop",
      });
      sprites.push({
        genre: "fantasy",
        slug: "n29-fallen-mossy-log",
        x: (focalC - 0.75) * TILE,
        y: (focalR + 1.1) * TILE,
        scaleMul: 0.72,
        layer: "prop",
      });
      sprites.push({
        genre: "fantasy",
        slug: "n18-giant-sequoia-stump",
        x: (focalC + 1.35) * TILE,
        y: (focalR - 0.25) * TILE,
        scaleMul: 0.65,
        layer: "prop",
      });
    } else if (landmarkSlug.startsWith("n44") || landmarkSlug.startsWith("n52") || landmarkSlug.startsWith("f35") || landmarkSlug.startsWith("n46")) {
      // Ancient ruin/shrine vignette: flanking cairns / mossy stones
      sprites.push({
        genre: "fantasy",
        slug: "n45-stone-cairn",
        x: (focalC - 0.9) * TILE,
        y: (focalR + 0.95) * TILE,
        scaleMul: 0.7,
        layer: "prop",
      });
      sprites.push({
        genre: "fantasy",
        slug: "43-rock-mossy",
        x: (focalC + 1.05) * TILE,
        y: (focalR + 0.8) * TILE,
        scaleMul: 0.68,
        layer: "prop",
      });
    }
  }

  // 5. CONTINUOUS WOODLAND DENSITY FIELD (Cohesive forest masses + uncluttered meadow center!)
  const noiseSeed = rng() * 100;
  const forestMask: number[][] = Array.from({ length: ROWS }, () => Array(COLS).fill(0));
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      // Natural perimeter framing: woods naturally thicken toward outer edges & corners
      const edgeDist = Math.min(c, COLS - 1 - c, r, ROWS - 1 - r);
      const edgeBias = edgeDist <= 2 ? 0.34 : edgeDist <= 4 ? 0.16 : -0.06;
      const n1 = tileValueNoise(c, r, 5.2, noiseSeed);
      const n2 = tileValueNoise(c, r, 2.6, noiseSeed + 17.3) * 0.28;
      let val = n1 * 0.78 + n2 + edgeBias;

      // Carve generous sunlit breathing room around focal clearing so it reads as a true glade
      if (focalC >= 0) {
        const dFocal = Math.hypot(c - focalC, r - focalR);
        if (dFocal < 3.6) val -= 0.55;
        else if (dFocal < 5.0) val -= 0.2;
      }
      forestMask[r][c] = Math.max(0, Math.min(1, val));
    }
  }

  // 6. BASE PIXEL GROUND -> WORLD MICRO-DETAILS -> SUBTLE CANOPY FLOOR SHADING -> CLEARING EARTH -> WATER -> CLIFFS -> DIRT TRAILS & BRIDGES
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.fillStyle = groundPat;
  ctx.fillRect(0, 0, W, H);
  ctx.restore();
  renderTerrainMicroDetails(ctx, genre, W, H, seed);
  ctx.save();
  ctx.imageSmoothingEnabled = false;

  // Ground dense woodland canopies with a single merged organic moss-shade silhouette (zero grid edges or overlap rings!)
  ctx.fillStyle = palette.canopyShade;
  ctx.beginPath();
  const shadeR = TILE * 0.74;
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (grid[r][c].water || grid[r][c].road || clearingMask[r][c]) continue;
      if (forestMask[r][c] >= 0.56) {
        const cx = c * TILE + TILE * 0.5;
        const cy = r * TILE + TILE * 0.5;
        ctx.moveTo(cx + shadeR, cy);
        ctx.arc(cx, cy, shadeR, 0, Math.PI * 2);
      }
    }
  }
  ctx.fill();
  ctx.restore();

  // Paint soft organic worn-earth focal clearing ellipse (no hard square block edges!)
  if (focalC >= 0 && focalR >= 0) {
    ctx.save();
    ctx.beginPath();
    ctx.ellipse(
      focalC * TILE + TILE * 0.5,
      focalR * TILE + TILE * 0.5,
      TILE * 1.48,
      TILE * 1.28,
      0,
      0,
      Math.PI * 2,
    );
    ctx.clip();
    for (let r = Math.max(0, focalR - 2); r <= Math.min(ROWS - 1, focalR + 2); r++) {
      for (let c = Math.max(0, focalC - 2); c <= Math.min(COLS - 1, focalC + 2); c++) {
        if (!grid[r][c].water) {
          drawPixelDirtTrailTile(ctx, c * TILE, r * TILE, TILE, 15, palette, true);
        }
      }
    }
    ctx.restore();
  }

  renderAutoTiledWater(ctx, grid, genre);
  renderAutoTiledCliffs(ctx, grid, genre);

  // Render wilderness dirt footpaths + crisp 3-piece pixel bridges over water
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (!cell.road) continue;
      const m = mask4(grid, c, r, (n) => n.road, false);

      if (cell.water) {
        const hasN = (m & BIT_N) !== 0;
        const hasS = (m & BIT_S) !== 0;
        const hasE = (m & BIT_E) !== 0;
        const hasW = (m & BIT_W) !== 0;
        const horiz = (hasE && hasW) ? true : (hasN && hasS) ? false : (hasE || hasW);
        if (horiz) {
          const prevW = inBounds(c - 1, r) && grid[r][c - 1].water;
          const nextW = inBounds(c + 1, r) && grid[r][c + 1].water;
          const slug = !prevW ? "20-bridge-v-top" : !nextW ? "22-bridge-v-bot" : "21-bridge-v-span";
          drawGridTile(ctx, genre, slug, c, r, -90);
        } else {
          const prevW = inBounds(c, r - 1) && grid[r - 1][c].water;
          const nextW = inBounds(c, r + 1) && grid[r + 1][c].water;
          const slug = !prevW ? "20-bridge-v-top" : !nextW ? "22-bridge-v-bot" : "21-bridge-v-span";
          drawGridTile(ctx, genre, slug, c, r, 0);
        }
        continue;
      }

      // Skip overwriting cliff stairs
      if (cell.elev > 0 && mask4(grid, c, r, (n) => n.elev > 0, true) !== 15) continue;

      // Use crisp dirt trail for natural wilds; use genre road for sci-fi/postApoc industrial
      if (genre === "scifi" || style === "industrial") {
        drawCrispPixelRoadTile(ctx, genre, c * TILE, r * TILE, TILE, m, false);
      } else {
        drawPixelDirtTrailTile(ctx, c * TILE, r * TILE, TILE, m, palette, false);
      }
    }
  }

  // 7. ECOLOGICALLY ZONED SPRITE PLACEMENT (Zero random confetti!)
  // Pre-pick 2 small intentional meadow wildflower/grass patch centers in open meadow
  const meadowPatches: Array<{ c: number; r: number; slug: string }> = [];
  for (let attempt = 0; attempt < 20 && meadowPatches.length < 2; attempt++) {
    const mc = 3 + Math.floor(rng() * (COLS - 6));
    const mr = 3 + Math.floor(rng() * (ROWS - 6));
    if (grid[mr][mc].water || grid[mr][mc].road || grid[mr][mc].occupied || clearingMask[mr][mc]) continue;
    if (forestMask[mr][mc] >= 0.42) continue;
    if (meadowPatches.some((p) => Math.hypot(p.c - mc, p.r - mr) < 7)) continue;
    meadowPatches.push({ c: mc, r: mr, slug: pick(palette.meadowClusters) });
  }

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];

      // A) Shallow water bank flora (lily pads & cattails strictly along banks, clear of bridges)
      if (cell.water && !cell.road) {
        const nearBridge =
          (inBounds(c - 1, r) && grid[r][c - 1].road) ||
          (inBounds(c + 1, r) && grid[r][c + 1].road) ||
          (inBounds(c, r - 1) && grid[r - 1][c].road) ||
          (inBounds(c, r + 1) && grid[r + 1][c].road);
        const wm = mask4(grid, c, r, (n) => n.water, true);
        if (!nearBridge && wm !== 15 && rng() < 0.18) {
          sprites.push({
            genre: "fantasy",
            slug: rng() < 0.58 ? "n21-lily-pads-lotus" : "n20-cattails-reeds",
            x: c * TILE + TILE * (0.32 + rng() * 0.36),
            y: r * TILE + TILE * (0.32 + rng() * 0.36),
            scaleMul: 0.7,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }

      if (cell.road || cell.occupied || clearingMask[r][c]) continue;
      // Keep cliff walls crisp and uncluttered
      if (cell.elev > 0 && mask4(grid, c, r, (n) => n.elev > 0, true) !== 15) continue;

      const nearRoad =
        (inBounds(c - 1, r) && grid[r][c - 1].road) ||
        (inBounds(c + 1, r) && grid[r][c + 1].road) ||
        (inBounds(c, r - 1) && grid[r - 1][c].road) ||
        (inBounds(c, r + 1) && grid[r + 1][c].road);
      const nearWater =
        (inBounds(c - 1, r) && grid[r][c - 1].water) ||
        (inBounds(c + 1, r) && grid[r][c + 1].water) ||
        (inBounds(c, r - 1) && grid[r - 1][c].water) ||
        (inBounds(c, r + 1) && grid[r + 1][c].water);

      const density = forestMask[r][c];
      const roll = rng();

      // B) Dense Woodland Core: cohesive overlapping canopy (78% primary, 22% harmonious accent)
      if (density >= 0.62 && !nearRoad) {
        if (roll < 0.68) {
          const slug = rng() < 0.78 ? pick(palette.primaryTrees) : pick(palette.accentTrees);
          sprites.push({
            genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
            slug,
            x: c * TILE + TILE * (0.25 + rng() * 0.5),
            y: r * TILE + TILE * (0.25 + rng() * 0.5),
            scaleMul: 1.05 + rng() * 0.25,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }

      // C) Forest Edge Fringe: softer tree taper + woodland undergrowth tucked strictly at forest border
      if (density >= 0.44) {
        if (!nearRoad && roll < 0.24) {
          const slug = rng() < 0.72 ? pick(palette.primaryTrees) : pick(palette.accentTrees);
          sprites.push({
            genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
            slug,
            x: c * TILE + TILE * (0.28 + rng() * 0.44),
            y: r * TILE + TILE * (0.28 + rng() * 0.44),
            scaleMul: 0.92 + rng() * 0.22,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        } else if (roll < 0.42) {
          const slug = pick(palette.edgeUndergrowth);
          sprites.push({
            genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
            slug,
            x: c * TILE + TILE * (0.3 + rng() * 0.4),
            y: r * TILE + TILE * (0.3 + rng() * 0.4),
            scaleMul: 0.68 + rng() * 0.16,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }

      // D) Riparian Bank Zone: reeds, mossy rocks, occasional shoreline willow
      if (nearWater && !nearRoad && roll < 0.22) {
        const slug = pick(palette.riparianProps);
        sprites.push({
          genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
          slug,
          x: c * TILE + TILE * (0.3 + rng() * 0.4),
          y: r * TILE + TILE * (0.3 + rng() * 0.4),
          scaleMul: slug.includes("willow") || slug.includes("palm") ? 0.96 : 0.7,
          flipX: rng() < 0.5,
          layer: "prop",
        });
        continue;
      }

      // E) Open Meadow: mostly clean negative space + 2 intentional cohesive flower/grass patches
      const matchedPatch = meadowPatches.find((p) => Math.hypot(p.c - c, p.r - r) <= 1.5);
      if (matchedPatch && roll < 0.58) {
        sprites.push({
          genre: matchedPatch.slug.startsWith("f") || matchedPatch.slug.startsWith("n") ? "fantasy" : genre,
          slug: matchedPatch.slug,
          x: c * TILE + TILE * (0.3 + rng() * 0.4),
          y: r * TILE + TILE * (0.3 + rng() * 0.4),
          scaleMul: 0.68 + rng() * 0.14,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      }
    }
  }

  // Ground transition decals strictly beneath focal environment landmarks (matched to biome trail surface!)
  const isWildDirt = genre !== "scifi" && style !== "industrial";
  for (const sp of sprites) {
    if (sp.layer === "building") {
      drawBuildingTransitionDecals(
        ctx,
        sp.genre,
        sp.x,
        sp.y,
        TILE * 1.35 * sp.scaleMul,
        sp.facingDir ?? quantizeCompassDir(sp.rotRad ?? 0),
        isWildDirt
          ? {
              roadSurface: "dirt",
              dirtPalette: {
                base: palette.trailBase,
                alt: palette.trailAlt,
                edge: palette.trailEdge,
                pebble: palette.trailPebble,
              },
            }
          : { roadSurface: "road" },
      );
    }
  }

  sprites.sort((a, b) => a.y - b.y);
  for (const sp of sprites) {
    drawTrueScaleSprite(ctx, sp.genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }

  // Collect genuine campfire, shrine, beacon & trailhead lantern emitters for dynamic lighting
  if (outLights) {
    for (const sp of sprites) {
      if (/(campfire|f37-camp)/.test(sp.slug)) {
        pushPixelLight(outLights, { x: sp.x, y: sp.y, z: 36, radius: 152, color: [1.0, 0.54, 0.16], intensity: 1.2 }, 40);
      } else if (/(shrine|ranger-tent)/.test(sp.slug)) {
        pushPixelLight(outLights, { x: sp.x, y: sp.y, z: 40, radius: 128, color: [1.0, 0.72, 0.30], intensity: 0.96 }, 56);
      } else if (/(standing-stones|stone-circle|hotspring|ruined-arch|obelisk)/.test(sp.slug)) {
        pushPixelLight(outLights, { x: sp.x, y: sp.y, z: 44, radius: 124, color: [0.34, 0.88, 0.82], intensity: 0.92 }, 60);
      } else if (/(outpost|bunker)/.test(sp.slug)) {
        pushPixelLight(outLights, { x: sp.x, y: sp.y, z: 44, radius: 138, color: genre === "scifi" ? [0.24, 0.88, 1.0] : [1.0, 0.62, 0.24], intensity: 1.04 }, 60);
      } else if (sp.slug.includes("mushroom-fairy-ring")) {
        pushPixelLight(outLights, { x: sp.x, y: sp.y, z: 32, radius: 88, color: [0.54, 0.82, 1.0], intensity: 0.72 }, 72);
      }
    }
    const bridgeColor: readonly [number, number, number] = genre === "scifi" ? [0.28, 0.86, 1.0] : [1.0, 0.70, 0.30];
    pushPixelLight(outLights, { x: bridgeCol * TILE + TILE * 0.5, y: bridgeRow * TILE + TILE * 0.5, z: 42, radius: 112, color: bridgeColor, intensity: 0.82 }, 84);
    if (focalC >= 0 && focalR >= 0) {
      pushPixelLight(outLights, { x: focalC * TILE + TILE * 0.5, y: focalR * TILE + TILE * 0.5, z: 40, radius: 120, color: bridgeColor, intensity: 0.84 }, 64);
    }
  }
  return true;
}

export { SPRITE_SCALE };
