import { H, W } from "./engine";
import { createTier3Rng } from "./tier3Cartography";
import { pushPixelLight } from "./atlasLighting2d";
import type { WebGL2PointLight } from "./atlasWebGL2Lighting";
import {
  drawPixelAtlasSprite,
  getPixelAtlasTileCanvas,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import type { EnvironmentStyle } from "./environmentSim";
import * as AT from "./pixelTileMapAutoTile";

const { TILE, COLS, ROWS, inBounds, drawGridTile, drawTrueScaleSprite } = AT;

type CavernCell = {
  open: boolean;
  water: boolean;
  trail: boolean;
  rail: boolean;
  occupied: boolean;
};

type CavernChamber = {
  c: number;
  r: number;
  rx: number;
  ry: number;
  role: "sanctum" | "grotto" | "camp" | "mine" | "fossil";
};

type CavernSprite = {
  slug: string;
  x: number;
  y: number;
  scaleMul: number;
  rotRad?: number;
  flipX?: boolean;
  glow?: { color: string; inner: string; radius: number };
};

type CavernTheme = {
  waterSlug: string;
  bridgeH: string;
  bridgeV: string;
  northAccent: string;
  sanctumHeroes: readonly string[];
  grottoHeroes: readonly string[];
  grottoProps: readonly string[];
  edgeProps: readonly string[];
  glowMain: { inner: string; outer: string };
};

function makeCavernGrid(): CavernCell[][] {
  return Array.from({ length: ROWS }, () =>
    Array.from({ length: COLS }, () => ({
      open: false,
      water: false,
      trail: false,
      rail: false,
      occupied: false,
    })),
  );
}

function selectCavernTheme(style: EnvironmentStyle, rng: () => number): CavernTheme {
  if (style === "mine_network") {
    return {
      waterSlug: "c22-water-cave",
      bridgeH: "c27-rope-bridge-h",
      bridgeV: "c28-rope-bridge-v",
      northAccent: "c09-cliff-n-ore",
      sanctumHeroes: ["c104-dwarf-forge-shrine", "c75-mine-headframe", "c76-ore-crusher"],
      grottoHeroes: ["c55-giant-crystal-spire-cyan", "c57-giant-crystal-spire-amber", "c60-geode-cluster"],
      grottoProps: ["c38-ore-gold", "c38b-ore-iron", "c38c-ore-mithril", "c37c-crystal-amber", "c50-mining-crates"],
      edgeProps: ["c91-ore-vein-gold", "c92-ore-vein-mithril", "c39-stalagmite-lg", "c42-cave-boulder", "c34-mine-timber"],
      glowMain: { inner: "rgba(255, 206, 118, 0.34)", outer: "rgba(244, 134, 42, 0)" },
    };
  }
  const roll = rng();
  if (roll < 0.22) {
    // Magma & Dwarven Forge Depths
    return {
      waterSlug: "c22c-magma-cave",
      bridgeH: "c29-rock-bridge-h",
      bridgeV: "c30-rock-bridge-v",
      northAccent: "c09-cliff-n-ore",
      sanctumHeroes: ["c104-dwarf-forge-shrine", "c96-carved-idol", "c74-sunken-ruin-arch"],
      grottoHeroes: ["c67-magma-vent", "c57-giant-crystal-spire-amber", "c68-obsidian-spire", "c69-basalt-pillar-hex"],
      grottoProps: ["c37d-crystal-ruby", "c37c-crystal-amber", "c44c-mushroom-amber", "c38-ore-gold"],
      edgeProps: ["c93-ore-vein-ruby", "c68-obsidian-spire", "c39-stalagmite-lg", "c42b-cave-boulder-bare"],
      glowMain: { inner: "rgba(255, 146, 64, 0.38)", outer: "rgba(220, 62, 20, 0)" },
    };
  }
  if (roll < 0.68) {
    // Bioluminescent Crystal & Fungal Grotto
    return {
      waterSlug: "c22b-water-biolum",
      bridgeH: "c27-rope-bridge-h",
      bridgeV: "c28-rope-bridge-v",
      northAccent: "c10-cliff-n-crystal",
      sanctumHeroes: ["c106-cave-altar-crystal", "c58-crystal-arch", "c112-subterranean-lighthouse", "c53-cave-shrine"],
      grottoHeroes: ["c55-giant-crystal-spire-cyan", "c56-giant-crystal-spire-amethyst", "c61-biolum-tree-teal", "c62-biolum-tree-violet", "c63-giant-spore-cap", "c99-glowing-lily-pool"],
      grottoProps: ["c37-crystal-cyan", "c37b-crystal-amethyst", "c44-mushroom-teal", "c44b-mushroom-violet", "c103-mushroom-ring-fairy", "c60-geode-cluster"],
      edgeProps: ["c64-shelf-fungus-cluster", "c39-stalagmite-lg", "c42-cave-boulder", "c109-spore-vent-pod"],
      glowMain: { inner: "rgba(92, 236, 248, 0.34)", outer: "rgba(42, 168, 220, 0)" },
    };
  }
  // Ancient Underground River & Leviathan Fossils
  return {
    waterSlug: "c22-water-cave",
    bridgeH: "c29-rock-bridge-h",
    bridgeV: "c30-rock-bridge-v",
    northAccent: "c10-cliff-n-crystal",
    sanctumHeroes: ["c74-sunken-ruin-arch", "c96-carved-idol", "c53-cave-shrine", "c112-subterranean-lighthouse"],
    grottoHeroes: ["c73-leviathan-skull", "c71-fossil-ribcage", "c65-waterfall-pool", "c55-giant-crystal-spire-cyan", "c69-basalt-pillar-hex"],
    grottoProps: ["c72-giant-ammonite", "c37-crystal-cyan", "c44-mushroom-teal", "c66-steam-geyser", "c40-cave-column"],
    edgeProps: ["c39-stalagmite-lg", "c42-cave-boulder", "c92-ore-vein-mithril", "c52-spiderweb"],
    glowMain: { inner: "rgba(116, 224, 248, 0.30)", outer: "rgba(48, 138, 188, 0)" },
  };
}

function carveChamber(grid: CavernCell[][], cx: number, cy: number, rx: number, ry: number, rng: () => number): void {
  const phase = rng() * Math.PI * 2;
  for (let r = Math.max(2, cy - ry - 1); r <= Math.min(ROWS - 3, cy + ry + 1); r++) {
    for (let c = Math.max(2, cx - rx - 1); c <= Math.min(COLS - 3, cx + rx + 1); c++) {
      const dx = (c - cx) / (rx + 0.35);
      const dy = (r - cy) / (ry + 0.35);
      const ang = Math.atan2(dy, dx);
      const wobble = 0.88 + Math.sin(ang * 3 + phase) * 0.12 + Math.cos(ang * 2 - phase) * 0.08;
      if (Math.hypot(dx, dy) <= wobble) {
        grid[r][c].open = true;
      }
    }
  }
}

function carveCorridor(
  grid: CavernCell[][],
  c1: number,
  r1: number,
  c2: number,
  r2: number,
  isMine: boolean,
): void {
  let c = c1;
  let r = r1;
  const openStep = (cc: number, rr: number, widenVert: boolean) => {
    if (!inBounds(cc, rr)) return;
    grid[rr][cc].open = true;
    grid[rr][cc].trail = !isMine;
    if (isMine) grid[rr][cc].rail = true;
    // Carve 2-tile comfortable passage width (keep 1-tile bedrock margin at map edges)
    const wc = widenVert ? cc : Math.min(COLS - 3, cc + 1);
    const wr = widenVert ? Math.min(ROWS - 3, rr + 1) : rr;
    if (inBounds(wc, wr) && wc >= 2 && wr >= 2) grid[wr][wc].open = true;
  };
  while (c !== c2) {
    openStep(c, r, true);
    c += c2 > c ? 1 : -1;
  }
  while (r !== r2) {
    openStep(c, r, false);
    r += r2 > r ? 1 : -1;
  }
  openStep(c2, r2, true);
}

/**
 * Generates and renders a modern grid-native v4.5 pixel-art Subterranean Cavern
 * or Mine Network map using the full 264-sprite `cavern` atlas (bedrock voids,
 * auto-tiled 3/4 cavern cliff walls, mineral/crystal/waterfall north ledges,
 * varied stone/moss/puddle floors, bioluminescent rivers & magma pools, rope/rock
 * bridges, minecart rails, and Y-sorted modern v4.5 cavern landmarks & props).
 */
export function renderPixelCavernMap(
  ctx: CanvasRenderingContext2D,
  style: EnvironmentStyle,
  seed: string,
  outLights?: WebGL2PointLight[],
): boolean {
  const genre: PixelAtlasGenre = "cavern";
  // Wait for cavern atlas to load before taking over from SDF fallback
  if (
    !getPixelAtlasTileCanvas(genre, "c00-rock-void", TILE) ||
    !getPixelAtlasTileCanvas(genre, "c14-floor-cave", TILE) ||
    !getPixelAtlasTileCanvas(genre, "c01-cliff-n", TILE)
  ) {
    return false;
  }

  const rng = createTier3Rng(`pixel-cavern-v1:${seed}:${style}`);
  for (let i = 0; i < 8; i++) rng();
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  const isMine = style === "mine_network";
  const theme = selectCavernTheme(style, rng);
  const grid = makeCavernGrid();

  // 1. GENERATE DISTINCT CHAMBER NETWORK TOPOLOGY
  const chambers: CavernChamber[] = [];
  const topo = Math.floor(rng() * 3);
  const rolesPool: readonly CavernChamber["role"][] = isMine
    ? ["mine", "camp", "mine", "sanctum", "grotto"]
    : ["sanctum", "grotto", "camp", "grotto", "fossil"];

  if (topo === 0) {
    // Grand central chamber + 4 surrounding satellite caverns
    chambers.push({ c: 14 + Math.floor(rng() * 3), r: 9 + Math.floor(rng() * 2), rx: 4, ry: 3, role: rolesPool[0] });
    const anchors: ReadonlyArray<readonly [number, number]> = [
      [5 + Math.floor(rng() * 3), 4 + Math.floor(rng() * 2)],
      [22 + Math.floor(rng() * 3), 4 + Math.floor(rng() * 2)],
      [6 + Math.floor(rng() * 3), 13 + Math.floor(rng() * 2)],
      [22 + Math.floor(rng() * 3), 13 + Math.floor(rng() * 2)],
    ];
    anchors.forEach(([ac, ar], idx) => {
      chambers.push({ c: ac, r: ar, rx: 3 + (idx % 2), ry: 2 + ((idx + 1) % 2), role: rolesPool[(idx + 1) % rolesPool.length] });
    });
  } else if (topo === 1) {
    // Winding left-to-right subterranean delve chain (5 chambers)
    for (let i = 0; i < 5; i++) {
      const cc = Math.round(4 + (i / 4) * (COLS - 9) + (rng() - 0.5) * 1.4);
      const rr = Math.round(9 + (i % 2 === 0 ? -1 : 1) * (3.2 + rng() * 1.8));
      chambers.push({
        c: Math.max(4, Math.min(COLS - 5, cc)),
        r: Math.max(4, Math.min(ROWS - 5, rr)),
        rx: 3 + (i === 2 ? 1 : 0),
        ry: 2 + (i === 2 ? 1 : 0),
        role: rolesPool[i % rolesPool.length],
      });
    }
  } else {
    // Organic scattered karst caverns (4–5 chambers)
    let tries = 0;
    while (chambers.length < 5 && tries < 120) {
      tries++;
      const cc = 4 + Math.floor(rng() * (COLS - 8));
      const rr = 4 + Math.floor(rng() * (ROWS - 8));
      if (chambers.every((ch) => Math.hypot(ch.c - cc, ch.r - rr) >= 7.5)) {
        const idx = chambers.length;
        chambers.push({
          c: cc,
          r: rr,
          rx: idx === 0 ? 4 : 3,
          ry: idx === 0 ? 3 : 2 + (idx % 2),
          role: rolesPool[idx % rolesPool.length],
        });
      }
    }
  }

  for (const ch of chambers) {
    carveChamber(grid, ch.c, ch.r, ch.rx, ch.ry, rng);
  }

  // 2. CONNECT CHAMBERS VIA MST + 1 LOOP PASSAGE
  if (chambers.length >= 2) {
    const connected = new Set<number>([0]);
    const edges = new Set<string>();
    while (connected.size < chambers.length) {
      let bestA = 0;
      let bestB = 1;
      let bestD = Infinity;
      for (const a of connected) {
        for (let b = 0; b < chambers.length; b++) {
          if (connected.has(b)) continue;
          const d = Math.hypot(chambers[a].c - chambers[b].c, chambers[a].r - chambers[b].r);
          if (d < bestD) { bestD = d; bestA = a; bestB = b; }
        }
      }
      connected.add(bestB);
      edges.add(`${Math.min(bestA, bestB)}-${Math.max(bestA, bestB)}`);
      carveCorridor(grid, chambers[bestA].c, chambers[bestA].r, chambers[bestB].c, chambers[bestB].r, isMine);
    }
    // Add 1 natural loop tunnel between nearest unconnected pair
    let loopA = -1;
    let loopB = -1;
    let loopD = Infinity;
    for (let a = 0; a < chambers.length; a++) {
      for (let b = a + 1; b < chambers.length; b++) {
        if (edges.has(`${a}-${b}`)) continue;
        const d = Math.hypot(chambers[a].c - chambers[b].c, chambers[a].r - chambers[b].r);
        if (d < loopD) { loopD = d; loopA = a; loopB = b; }
      }
    }
    if (loopA >= 0 && loopD < 15) {
      carveCorridor(grid, chambers[loopA].c, chambers[loopA].r, chambers[loopB].c, chambers[loopB].r, isMine);
    }
  }

  // 3. SUBTERRANEAN RIVER / BIOLUMINESCENT CHANNEL (72% of grottos, 38% of mines)
  const hasWater = isMine ? rng() < 0.38 : rng() < 0.78;
  const waterHoriz = rng() < 0.45;
  if (hasWater) {
    const phase = rng() * Math.PI * 2;
    if (waterHoriz) {
      const baseR = 7 + Math.floor(rng() * 5);
      for (let c = 1; c < COLS - 1; c++) {
        const rr = Math.max(3, Math.min(ROWS - 4, baseR + Math.round(Math.sin(c * 0.25 + phase) * 1.6)));
        for (let dr = 0; dr <= 1; dr++) {
          if (inBounds(c, rr + dr)) {
            grid[rr + dr][c].open = true;
            grid[rr + dr][c].water = true;
          }
        }
        // Carve 1-tile cavern bank above & below river so river sits in a wide grotto
        if (inBounds(c, rr - 1)) grid[rr - 1][c].open = true;
        if (inBounds(c, rr + 2)) grid[rr + 2][c].open = true;
      }
    } else {
      const baseC = 11 + Math.floor(rng() * 8);
      for (let r = 1; r < ROWS - 1; r++) {
        const cc = Math.max(3, Math.min(COLS - 4, baseC + Math.round(Math.sin(r * 0.3 + phase) * 1.8)));
        for (let dc = 0; dc <= 1; dc++) {
          if (inBounds(cc + dc, r)) {
            grid[r][cc + dc].open = true;
            grid[r][cc + dc].water = true;
          }
        }
        if (inBounds(cc - 1, r)) grid[r][cc - 1].open = true;
        if (inBounds(cc + 2, r)) grid[r][cc + 2].open = true;
      }
    }
  }

  // 4. RENDER BEDROCK VOID + AUTO-TILED 3/4 CAVERN CLIFFS + FLOOR + WATER + RAILS + BRIDGES
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  const floorPool = [
    "c14-floor-cave",
    "c14-floor-cave",
    "c14-floor-cave",
    "c15-floor-cracked",
    "c16-floor-pebbles",
    "c17-floor-moss",
    "c18-floor-puddle",
  ] as const;

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (!cell.open) {
        // Solid bedrock or cliff face bordering open floor
        const openN = inBounds(c, r - 1) && grid[r - 1][c].open;
        const openS = inBounds(c, r + 1) && grid[r + 1][c].open;
        const openW = inBounds(c - 1, r) && grid[r][c - 1].open;
        const openE = inBounds(c + 1, r) && grid[r][c + 1].open;

        let slug = "c00-rock-void";
        if (openS && openE && !openN && !openW) slug = "c05-cliff-nw";
        else if (openS && openW && !openN && !openE) slug = "c06-cliff-ne";
        else if (openN && openE && !openS && !openW) slug = "c07-cliff-sw";
        else if (openN && openW && !openS && !openE) slug = "c08-cliff-se";
        else if (openS) {
          const waterBelow = inBounds(c, r + 1) && grid[r + 1][c].water;
          const h = ((c * 37 + r * 19) & 15);
          if (waterBelow && h < 4 && theme.waterSlug !== "c22c-magma-cave") slug = "c11-cliff-n-waterfall";
          else if (h === 1 || h === 7) slug = theme.northAccent;
          else slug = "c01-cliff-n";
        } else if (openN) slug = "c02-cliff-s";
        else if (openE) slug = "c03-cliff-w";
        else if (openW) slug = "c04-cliff-e";

        drawGridTile(ctx, genre, slug, c, r);
        continue;
      }

      if (cell.water) {
        // Subterranean water / bioluminescent stream / magma flow with shoreline banks
        const wN = !inBounds(c, r - 1) || grid[r - 1][c].water;
        const wS = !inBounds(c, r + 1) || grid[r + 1][c].water;
        const wW = !inBounds(c - 1, r) || grid[r][c - 1].water;
        const wE = !inBounds(c + 1, r) || grid[r][c + 1].water;

        if (theme.waterSlug === "c22-water-cave" && (!wN || !wS || !wW || !wE)) {
          const bankSlug = !wN ? "c23-bank-n" : !wS ? "c24-bank-s" : !wW ? "c25-bank-w" : "c26-bank-e";
          drawGridTile(ctx, genre, bankSlug, c, r);
        } else {
          drawGridTile(ctx, genre, theme.waterSlug, c, r);
        }
        // Span crisp cavern bridges ONLY where a trail/rail crosses PERPENDICULARLY across the river
        if (cell.trail || cell.rail) {
          const crossPerp = waterHoriz
            ? (inBounds(c, r - 1) && (grid[r - 1][c].trail || grid[r - 1][c].rail)) &&
              (inBounds(c, r + 1) && (grid[r + 1][c].trail || grid[r + 1][c].rail))
            : (inBounds(c - 1, r) && (grid[r][c - 1].trail || grid[r][c - 1].rail)) &&
              (inBounds(c + 1, r) && (grid[r][c + 1].trail || grid[r][c + 1].rail));
          if (crossPerp) {
            drawGridTile(ctx, genre, waterHoriz ? theme.bridgeV : theme.bridgeH, c, r);
          }
        }
        continue;
      }

      // Walkable cavern stone floor + trail accents
      const fh = Math.abs(Math.imul(c * 73 + r * 31, 2654435761)) % floorPool.length;
      drawGridTile(ctx, genre, cell.trail ? "c19-floor-trail" : floorPool[fh], c, r);

      // Minecart rails on top of walkable cavern floor
      if (cell.rail) {
        const railN = inBounds(c, r - 1) && grid[r - 1][c].rail;
        const railS = inBounds(c, r + 1) && grid[r + 1][c].rail;
        const railE = inBounds(c + 1, r) && grid[r][c + 1].rail;
        const railW = inBounds(c - 1, r) && grid[r][c - 1].rail;
        const isVert = (railN || railS) && !(railE || railW);
        drawGridTile(ctx, genre, isVert ? "c32-rail-v" : "c31-rail-h", c, r);
      }
    }
  }
  ctx.restore();

  // 5. PLACE RICH MODERN v4.5 CAVERN LANDMARKS & PROPS (ZERO CLUTTER / ZERO OVERLAP!)
  const sprites: CavernSprite[] = [];
  const usedCenters: Array<[number, number, number]> = [];
  const canSpawn = (wx: number, wy: number, minDist: number): boolean => {
    const tc = Math.floor(wx / TILE);
    const tr = Math.floor(wy / TILE);
    if (!inBounds(tc, tr) || !grid[tr][tc].open || grid[tr][tc].water) return false;
    return usedCenters.every(([ux, uy, ud]) => Math.hypot(ux - wx, uy - wy) >= Math.max(minDist, ud));
  };
  const addSprite = (sp: CavernSprite, radius = 26) => {
    sprites.push(sp);
    usedCenters.push([sp.x, sp.y, radius]);
  };

  // 5a. Focal chamber vignettes
  for (const ch of chambers) {
    const cx = ch.c * TILE + TILE * 0.5;
    const cy = ch.r * TILE + TILE * 0.5;

    if (ch.role === "sanctum" && canSpawn(cx, cy, 34)) {
      // Subtle inlaid stone ring beneath sanctum centerpiece
      drawPixelAtlasSprite(ctx, genre, "dec-plaza-ring-sm", cx, cy + 8, TILE * 2.2, 0);
      const hero = pick(theme.sanctumHeroes);
      addSprite({
        slug: hero,
        x: cx,
        y: cy,
        scaleMul: 1.45,
        glow: { inner: theme.glowMain.inner, color: theme.glowMain.outer, radius: 74 },
      }, 40);
      // Flanking crystal lantern posts
      for (const side of [-1, 1]) {
        const lx = cx + side * TILE * 1.45;
        const ly = cy + TILE * 0.45;
        if (canSpawn(lx, ly, 22)) {
          addSprite({
            slug: isMine ? "c48-lantern-post" : "c86-crystal-lantern-post",
            x: lx,
            y: ly,
            scaleMul: 0.92,
            glow: { inner: "rgba(255, 206, 118, 0.32)", color: "rgba(255, 138, 42, 0)", radius: 46 },
          }, 22);
        }
      }
    } else if (ch.role === "camp" && canSpawn(cx, cy, 32)) {
      const campSlug = rng() < 0.52 ? "c81-miner-camp" : "c47-explorer-tent-tan";
      addSprite({ slug: campSlug, x: cx - 10, y: cy - 8, scaleMul: campSlug === "c81-miner-camp" ? 1.38 : 1.12 }, 36);
      if (canSpawn(cx + 28, cy + 16, 22)) {
        addSprite({
          slug: rng() < 0.5 ? "c82-cooking-fire" : "c46-campfire-lit",
          x: cx + 28,
          y: cy + 16,
          scaleMul: 0.98,
          glow: { inner: "rgba(255, 198, 96, 0.44)", color: "rgba(242, 112, 28, 0)", radius: 68 },
        }, 24);
      }
      if (canSpawn(cx - 32, cy + 20, 20)) {
        addSprite({ slug: rng() < 0.5 ? "c50-mining-crates" : "c47b-explorer-tent-blue", x: cx - 32, y: cy + 20, scaleMul: 0.95 }, 22);
      }
    } else if (ch.role === "mine" && canSpawn(cx, cy, 34)) {
      const mSlug = pick(["c75-mine-headframe", "c76-ore-crusher", "c79-rail-turntable", "c77-mine-winch"]);
      addSprite({
        slug: mSlug,
        x: cx,
        y: cy,
        scaleMul: 1.42,
        glow: { inner: "rgba(255, 194, 98, 0.28)", color: "rgba(232, 118, 34, 0)", radius: 58 },
      }, 38);
      if (canSpawn(cx + 36, cy + 18, 22)) {
        addSprite({ slug: pick(["c101-miner-workbench", "c80-dynamite-crate", "c50-mining-crates"]), x: cx + 36, y: cy + 18, scaleMul: 0.96 }, 22);
      }
    } else if (ch.role === "fossil" && canSpawn(cx, cy, 34)) {
      const fSlug = pick(["c73-leviathan-skull", "c71-fossil-ribcage", "c65-waterfall-pool"]);
      addSprite({
        slug: fSlug,
        x: cx,
        y: cy,
        scaleMul: 1.48,
        flipX: rng() < 0.5,
      }, 40);
      if (canSpawn(cx + 34, cy + 14, 22)) {
        addSprite({ slug: pick(["c72-giant-ammonite", "c37-crystal-cyan", "c44-mushroom-teal"]), x: cx + 34, y: cy + 14, scaleMul: 0.95 }, 22);
      }
    } else if (canSpawn(cx, cy, 32)) {
      // Crystal / Bioluminescent Grotto focal formation + companion cluster
      const gHero = pick(theme.grottoHeroes);
      addSprite({
        slug: gHero,
        x: cx,
        y: cy,
        scaleMul: 1.42,
        flipX: rng() < 0.5,
        glow: { inner: theme.glowMain.inner, color: theme.glowMain.outer, radius: 70 },
      }, 38);
      for (let k = 0; k < 2; k++) {
        const ang = rng() * Math.PI * 2;
        const px = cx + Math.cos(ang) * 40;
        const py = cy + Math.sin(ang) * 32;
        if (canSpawn(px, py, 24)) {
          addSprite({
            slug: pick(theme.grottoProps),
            x: px,
            y: py,
            scaleMul: 0.96 + rng() * 0.18,
            flipX: rng() < 0.5,
          }, 24);
        }
      }
    }
  }

  // 5b. Minecarts strictly on rail tiles + subterranean dock/skiff on riverbanks
  let cartsPlaced = 0;
  let docksPlaced = 0;
  for (let r = 2; r < ROWS - 2; r++) {
    for (let c = 2; c < COLS - 2; c++) {
      const cell = grid[r][c];
      if (cell.rail && !cell.water && cartsPlaced < 4 && rng() < 0.08) {
        const wx = c * TILE + TILE * 0.5;
        const wy = r * TILE + TILE * 0.5;
        if (canSpawn(wx, wy, 36)) {
          const isVert = inBounds(c, r - 1) && grid[r - 1][c].rail && inBounds(c, r + 1) && grid[r + 1][c].rail;
          const cartSlug = isVert
            ? pick(["c49c-minecart-ore-v", "c49d-minecart-crystal-v"])
            : pick(["c49-minecart-ore", "c49b-minecart-crystal", "c107-minecart-explosives", "c110-crystal-cart-hauler"]);
          addSprite({ slug: cartSlug, x: wx, y: wy, scaleMul: 0.96 }, 30);
          cartsPlaced++;
        }
      }
      // Subterranean wooden dock or rowboat beside calm water (strictly clear of bridge crossings)
      const nearCrossing =
        (inBounds(c, r - 1) && (grid[r - 1][c].trail || grid[r - 1][c].rail)) ||
        (inBounds(c, r + 1) && (grid[r + 1][c].trail || grid[r + 1][c].rail)) ||
        (inBounds(c + 1, r) && (grid[r][c + 1].trail || grid[r][c + 1].rail));
      if (
        hasWater &&
        !nearCrossing &&
        theme.waterSlug !== "c22c-magma-cave" &&
        cell.open &&
        !cell.water &&
        !cell.trail &&
        docksPlaced < 2 &&
        inBounds(c + 1, r) &&
        grid[r][c + 1].water &&
        rng() < 0.09
      ) {
        const wx = (c + 0.85) * TILE;
        const wy = r * TILE + TILE * 0.5;
        if (usedCenters.every(([ux, uy]) => Math.hypot(ux - wx, uy - wy) > 60)) {
          addSprite({ slug: docksPlaced === 0 ? "c84-wooden-dock" : "c85-subterranean-skiff", x: wx, y: wy, scaleMul: 1.12 }, 40);
          docksPlaced++;
        }
      }
    }
  }

  // 5c. Organic perimeter scatter (crystals, bioluminescent mushrooms, stalagmites, ore veins along rock walls)
  for (let r = 2; r < ROWS - 2; r++) {
    for (let c = 2; c < COLS - 2; c++) {
      const cell = grid[r][c];
      if (!cell.open || cell.water || cell.trail || cell.rail) continue;
      const nearWall =
        !grid[r - 1][c].open || !grid[r + 1][c].open || !grid[r][c - 1].open || !grid[r][c + 1].open;
      if (!nearWall || rng() > 0.24) continue;
      const wx = c * TILE + TILE * (0.3 + rng() * 0.4);
      const wy = r * TILE + TILE * (0.3 + rng() * 0.4);
      if (!canSpawn(wx, wy, 36)) continue;
      const useGlowProp = rng() < 0.52;
      const slug = useGlowProp ? pick(theme.grottoProps) : pick(theme.edgeProps);
      addSprite({
        slug,
        x: wx,
        y: wy,
        scaleMul: 0.86 + rng() * 0.26,
        flipX: rng() < 0.5,
        glow: useGlowProp && rng() < 0.55 ? { inner: theme.glowMain.inner, color: theme.glowMain.outer, radius: 44 } : undefined,
      }, 34);
    }
  }

  // 6. Y-SORTED RENDER PASS FOR ALL MODERN v4.5 CAVERN SPRITES
  sprites.sort((a, b) => a.y - b.y);
  for (const sp of sprites) {
    drawTrueScaleSprite(ctx, genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }

  // 7. SUBTLE ADDITIVE SUBTERRANEAN GLOW POOLS (compact emissive core when dynamic lighting follows)
  const coreScale = outLights ? 0.48 : 1.0;
  ctx.save();
  ctx.globalCompositeOperation = "screen";
  for (const sp of sprites) {
    if (!sp.glow) continue;
    const rad = sp.glow.radius * coreScale;
    const g = ctx.createRadialGradient(sp.x, sp.y - 4, 2, sp.x, sp.y - 4, rad);
    g.addColorStop(0, sp.glow.inner);
    g.addColorStop(1, sp.glow.color);
    ctx.fillStyle = g;
    ctx.beginPath();
    ctx.arc(sp.x, sp.y - 4, rad, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();

  // 8. COLLECT GENUINE CAVERN POINT-LIGHT EMITTERS (torches, crystals, biolum pools, magma)
  if (outLights) {
    const classifyCavernLight = (sp: CavernSprite): { color: readonly [number, number, number]; radius: number; intensity: number; priority: number } | null => {
      const s = sp.slug;
      if (/(forge-shrine|magma-vent)/.test(s)) {
        return { color: [1.0, 0.38, 0.12], radius: 158, intensity: 1.28, priority: 0 };
      }
      if (/(campfire|cooking-fire)/.test(s)) {
        return { color: [1.0, 0.54, 0.16], radius: 148, intensity: 1.22, priority: 0 };
      }
      if (/(crystal-lantern)/.test(s)) {
        return { color: [0.40, 0.90, 1.0], radius: 112, intensity: 0.96, priority: 1 };
      }
      if (/(lantern-post|headframe|ore-crusher|turntable|winch)/.test(s)) {
        return { color: [1.0, 0.70, 0.28], radius: 122, intensity: 0.96, priority: 1 };
      }
      if (/(amethyst|violet)/.test(s)) {
        return { color: [0.76, 0.42, 1.0], radius: sp.scaleMul >= 1.2 ? 136 : 96, intensity: sp.scaleMul >= 1.2 ? 1.08 : 0.80, priority: sp.scaleMul >= 1.2 ? 1 : 2 };
      }
      if (/(ruby)/.test(s)) {
        return { color: [1.0, 0.30, 0.22], radius: 98, intensity: 0.88, priority: 2 };
      }
      if (/(amber)/.test(s)) {
        return { color: [1.0, 0.68, 0.22], radius: sp.scaleMul >= 1.2 ? 132 : 94, intensity: sp.scaleMul >= 1.2 ? 1.02 : 0.78, priority: sp.scaleMul >= 1.2 ? 1 : 2 };
      }
      if (/(crystal|biolum|mushroom|spore|lily-pool|lighthouse|shrine|geode|waterfall-pool)/.test(s)) {
        return { color: [0.22, 0.90, 1.0], radius: sp.scaleMul >= 1.2 ? 142 : 98, intensity: sp.scaleMul >= 1.2 ? 1.10 : 0.80, priority: sp.scaleMul >= 1.2 ? 1 : 2 };
      }
      return null;
    };

    const emitterCandidates = sprites
      .map((sp) => ({ sp, spec: classifyCavernLight(sp) }))
      .filter((entry): entry is { sp: CavernSprite; spec: NonNullable<ReturnType<typeof classifyCavernLight>> } => entry.spec !== null)
      .sort((a, b) => a.spec.priority - b.spec.priority);

    for (const { sp, spec } of emitterCandidates) {
      pushPixelLight(outLights, {
        x: sp.x,
        y: sp.y - 4,
        z: 42,
        radius: spec.radius,
        color: spec.color,
        intensity: spec.intensity,
      }, 74);
    }

    // Add glowing river/pool emitters for bioluminescent water & magma flows
    if (hasWater && (theme.waterSlug === "c22b-water-biolum" || theme.waterSlug === "c22c-magma-cave")) {
      const waterTiles: Array<[number, number]> = [];
      for (let r = 2; r < ROWS - 2; r++) {
        for (let c = 2; c < COLS - 2; c++) {
          if (grid[r][c].water) waterTiles.push([c, r]);
        }
      }
      const isMagma = theme.waterSlug === "c22c-magma-cave";
      const step = Math.max(1, Math.floor(waterTiles.length / 4));
      for (let idx = Math.floor(step * 0.5); idx < waterTiles.length; idx += step) {
        const [wc, wr] = waterTiles[idx];
        pushPixelLight(outLights, {
          x: wc * TILE + TILE * 0.5,
          y: wr * TILE + TILE * 0.5,
          z: 36,
          radius: isMagma ? 148 : 132,
          color: isMagma ? [1.0, 0.36, 0.10] : [0.18, 0.86, 0.98],
          intensity: isMagma ? 1.15 : 0.90,
        }, 92);
      }
    }
  } else {
    // Gentle edge vignette for standalone cavern rendering without external lighting pass
    const vig = ctx.createRadialGradient(W * 0.5, H * 0.5, W * 0.34, W * 0.5, H * 0.5, W * 0.66);
    vig.addColorStop(0, "rgba(0, 0, 0, 0)");
    vig.addColorStop(1, "rgba(6, 8, 14, 0.36)");
    ctx.fillStyle = vig;
    ctx.fillRect(0, 0, W, H);
  }

  return true;
}
