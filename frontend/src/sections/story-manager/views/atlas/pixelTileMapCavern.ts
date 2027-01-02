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
import { resamplePath, type SculptOp } from "./worldSculpt";
import * as AT from "./pixelTileMapAutoTile";

const { TILE, COLS, ROWS, inBounds, isInClearZone, drawGridTile, drawTrueScaleSprite } = AT;

export type CavernCell = { open: boolean; water: boolean; trail: boolean; rail: boolean; occupied: boolean };
export type CavernChamber = { c: number; r: number; rx: number; ry: number; role: "sanctum" | "grotto" | "camp" | "mine" | "fossil" };
export type CavernSprite = { slug: string; x: number; y: number; scaleMul: number; rotRad?: number; flipX?: boolean; glow?: { color: string; inner: string; radius: number } };

type CavernTheme = {
  waterSlug: string; bridgeH: string; bridgeV: string; northAccent: string;
  sanctumHeroes: readonly string[]; grottoHeroes: readonly string[]; grottoProps: readonly string[]; edgeProps: readonly string[];
  glowMain: { inner: string; outer: string };
};

export type PixelCavernScene = {
  style: EnvironmentStyle; isMine: boolean; theme: CavernTheme; grid: CavernCell[][];
  chambers: CavernChamber[]; passages: Array<Array<[number, number]>>; sprites: CavernSprite[];
  hasWater: boolean; waterHoriz: boolean;
};

function makeCavernGrid(): CavernCell[][] {
  return Array.from({ length: ROWS }, () =>
    Array.from({ length: COLS }, () => ({ open: false, water: false, trail: false, rail: false, occupied: false })),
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
      if (Math.hypot(dx, dy) <= wobble) grid[r][c].open = true;
    }
  }
}

/**
 * Carves an organic meandering cavern passage between `(c1, r1)` and `(c2, r2)` using
 * midpoint displacement + target-biased drunkard walk instead of rigid 90° L-bends.
 */
function carveCorridor(
  grid: CavernCell[][],
  c1: number,
  r1: number,
  c2: number,
  r2: number,
  isMine: boolean,
  rng: () => number,
): Array<[number, number]> {
  const clampC = (v: number) => Math.max(2, Math.min(COLS - 3, Math.round(v)));
  const clampR = (v: number) => Math.max(2, Math.min(ROWS - 3, Math.round(v)));
  const dx = c2 - c1;
  const dy = r2 - r1;
  const dist = Math.hypot(dx, dy) || 1;
  const px = -dy / dist;
  const py = dx / dist;
  const dispScale = isMine ? 1.15 : 2.35;

  const waypoints: Array<[number, number]> = [[clampC(c1), clampR(r1)]];
  if (dist >= 6) {
    const off1 = (rng() - 0.5) * 2 * dispScale;
    waypoints.push([clampC(c1 + dx * 0.35 + px * off1), clampR(r1 + dy * 0.35 + py * off1)]);
    const off2 = (rng() - 0.5) * 2 * dispScale;
    waypoints.push([clampC(c1 + dx * 0.68 + px * off2), clampR(r1 + dy * 0.68 + py * off2)]);
  } else {
    const off = (rng() - 0.5) * 1.6 * dispScale;
    waypoints.push([clampC((c1 + c2) * 0.5 + px * off), clampR((r1 + r2) * 0.5 + py * off)]);
  }
  waypoints.push([clampC(c2), clampR(r2)]);

  const path: Array<[number, number]> = [];
  const openStep = (cc: number, rr: number, widenVert: boolean) => {
    if (!inBounds(cc, rr)) return;
    grid[rr][cc].open = true;
    grid[rr][cc].trail = !isMine;
    if (isMine) grid[rr][cc].rail = true;
    path.push([cc, rr]);
    const wc = widenVert ? cc : Math.min(COLS - 3, cc + 1);
    const wr = widenVert ? Math.min(ROWS - 3, rr + 1) : rr;
    if (inBounds(wc, wr) && wc >= 2 && wr >= 2) grid[wr][wc].open = true;
    if (!isMine && rng() < 0.22) {
      const sc = widenVert ? cc : Math.max(2, cc - 1);
      const sr = widenVert ? Math.max(2, rr - 1) : rr;
      if (inBounds(sc, sr)) grid[sr][sc].open = true;
    }
  };

  let c = waypoints[0][0];
  let r = waypoints[0][1];
  openStep(c, r, true);
  for (let wi = 1; wi < waypoints.length; wi++) {
    const [tc, tr] = waypoints[wi];
    let guard = (COLS + ROWS) * 2;
    while ((c !== tc || r !== tr) && guard-- > 0) {
      const remC = Math.abs(tc - c);
      const remR = Math.abs(tr - r);
      const pickHoriz = remR === 0 ? true : remC === 0 ? false : rng() < remC / (remC + remR);
      if (pickHoriz) {
        c += tc > c ? 1 : -1;
        openStep(c, r, true);
      } else {
        r += tr > r ? 1 : -1;
        openStep(c, r, false);
      }
    }
  }
  return path;
}

/** Draws crisp pixel-art cavern shoreline bank shelves + glowing foam/magma crust on dry borders. */
function drawCavernShorelineBank(
  ctx: CanvasRenderingContext2D,
  c: number,
  r: number,
  waterSlug: string,
  wN: boolean,
  wS: boolean,
  wW: boolean,
  wE: boolean,
): void {
  const x = c * TILE;
  const y = r * TILE;
  const isMagma = waterSlug === "c22c-magma-cave";
  const rockOuter = isMagma ? "#2c2224" : "#2e3640";
  const rockShelf = isMagma ? "#463434" : "#44515e";
  const glowRim = isMagma ? "rgba(255, 162, 64, 0.72)" : "rgba(104, 242, 248, 0.62)";
  const deepEdge = isMagma ? "rgba(18, 12, 14, 0.55)" : "rgba(14, 24, 34, 0.45)";

  if (!wN) {
    ctx.fillStyle = rockOuter; ctx.fillRect(x, y, TILE, 3);
    ctx.fillStyle = rockShelf; ctx.fillRect(x, y + 3, TILE, 3);
    ctx.fillStyle = glowRim; ctx.fillRect(x, y + 6, TILE, 2);
  }
  if (!wS) {
    ctx.fillStyle = glowRim; ctx.fillRect(x, y + TILE - 7, TILE, 2);
    ctx.fillStyle = rockShelf; ctx.fillRect(x, y + TILE - 5, TILE, 2);
    ctx.fillStyle = rockOuter; ctx.fillRect(x, y + TILE - 3, TILE, 3);
  }
  if (!wW) {
    ctx.fillStyle = rockOuter; ctx.fillRect(x, y, 3, TILE);
    ctx.fillStyle = rockShelf; ctx.fillRect(x + 3, y, 2, TILE);
    ctx.fillStyle = glowRim; ctx.fillRect(x + 5, y, 2, TILE);
  }
  if (!wE) {
    ctx.fillStyle = glowRim; ctx.fillRect(x + TILE - 7, y, 2, TILE);
    ctx.fillStyle = rockShelf; ctx.fillRect(x + TILE - 5, y, 2, TILE);
    ctx.fillStyle = rockOuter; ctx.fillRect(x + TILE - 3, y, 3, TILE);
  }
  // Subtle pixel rock teeth along shoreline to break straight grid edge
  const h = (c * 37 + r * 53) & 7;
  ctx.fillStyle = deepEdge;
  if (!wN) ctx.fillRect(x + 4 + h * 3, y + 5, 4, 2);
  if (!wS) ctx.fillRect(x + 6 + ((h * 5) & 15), y + TILE - 6, 4, 2);
  if (!wW) ctx.fillRect(x + 4, y + 6 + h * 2, 2, 4);
  if (!wE) ctx.fillRect(x + TILE - 6, y + 6 + ((h * 3) & 15), 2, 4);
}

/** Draws inner concave rock bevels when solid bedrock meets an open chamber diagonally. */
function drawConcaveCliffCorner(
  ctx: CanvasRenderingContext2D,
  c: number,
  r: number,
  openNW: boolean,
  openNE: boolean,
  openSW: boolean,
  openSE: boolean,
): void {
  const x = c * TILE;
  const y = r * TILE;
  const paintCorner = (cx: number, cy: number, dx: number, dy: number) => {
    ctx.fillStyle = "#3c434d";
    ctx.fillRect(cx, cy, 8, 8);
    ctx.fillStyle = "#56606d";
    ctx.fillRect(cx + (dx > 0 ? 2 : 0), cy + (dy > 0 ? 2 : 0), 6, 6);
    ctx.fillStyle = "#262b33";
    ctx.fillRect(cx + (dx > 0 ? 0 : 6), cy, 2, 8);
    ctx.fillRect(cx, cy + (dy > 0 ? 0 : 6), 8, 2);
  };
  if (openNW) paintCorner(x, y, -1, -1);
  if (openNE) paintCorner(x + TILE - 8, y, 1, -1);
  if (openSW) paintCorner(x, y + TILE - 8, -1, 1);
  if (openSE) paintCorner(x + TILE - 8, y + TILE - 8, 1, 1);
}

/**
 * Pure, headless subterranean cavern & mine network generator shared identically by
 * live pixel rendering (`renderPixelCavernMap`) and Edit-Mode extraction (`extractPixelCavernFeatures`).
 */
export function buildPixelCavernScene(
  style: EnvironmentStyle,
  seed: string,
  sculptOps?: readonly SculptOp[],
): PixelCavernScene {
  const rng = createTier3Rng(`pixel-cavern-v2:${seed}:${style}`);
  for (let i = 0; i < 8; i++) rng();
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  const isMine = style === "mine_network";
  const theme = selectCavernTheme(style, rng);
  const grid = makeCavernGrid();

  // 1. CHAMBER NETWORK TOPOLOGY
  const chambers: CavernChamber[] = [];
  const topo = Math.floor(rng() * 3);
  const rolesPool: readonly CavernChamber["role"][] = isMine
    ? ["mine", "camp", "mine", "sanctum", "grotto"]
    : ["sanctum", "grotto", "camp", "grotto", "fossil"];

  if (topo === 0) {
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

  for (const ch of chambers) carveChamber(grid, ch.c, ch.r, ch.rx, ch.ry, rng);

  // 2. CONNECT CHAMBERS VIA MST + 1 NATURAL LOOP PASSAGE (MEANDERING CORRIDORS!)
  const passages: Array<Array<[number, number]>> = [];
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
      passages.push(carveCorridor(grid, chambers[bestA].c, chambers[bestA].r, chambers[bestB].c, chambers[bestB].r, isMine, rng));
    }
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
      passages.push(carveCorridor(grid, chambers[loopA].c, chambers[loopA].r, chambers[loopB].c, chambers[loopB].r, isMine, rng));
    }
  }

  // 3. SUBTERRANEAN RIVER / BIOLUMINESCENT CHANNEL / MAGMA FLOW
  const hasWater = isMine ? rng() < 0.38 : rng() < 0.78;
  const waterHoriz = rng() < 0.45;
  if (hasWater) {
    const phase = rng() * Math.PI * 2;
    const markW = (c: number, r: number, water: boolean) => { if (inBounds(c, r)) { grid[r][c].open = true; if (water) grid[r][c].water = true; } };
    if (waterHoriz) {
      const baseR = 7 + Math.floor(rng() * 5);
      for (let c = 1; c < COLS - 1; c++) {
        const rr = Math.max(3, Math.min(ROWS - 4, baseR + Math.round(Math.sin(c * 0.25 + phase) * 1.6)));
        markW(c, rr, true); markW(c, rr + 1, true); markW(c, rr - 1, false); markW(c, rr + 2, false);
      }
    } else {
      const baseC = 11 + Math.floor(rng() * 8);
      for (let r = 1; r < ROWS - 1; r++) {
        const cc = Math.max(3, Math.min(COLS - 4, baseC + Math.round(Math.sin(r * 0.3 + phase) * 1.8)));
        markW(cc, r, true); markW(cc + 1, r, true); markW(cc - 1, r, false); markW(cc + 2, r, false);
      }
    }
  }

  // 4. DETERMINISTIC LANDMARK & PROP PLACEMENT (ZERO WATER/OBSTACLE OVERLAP!)
  const rawSprites: CavernSprite[] = [];
  const usedCenters: Array<[number, number, number]> = [];
  const canSpawn = (wx: number, wy: number, minDist: number): boolean => {
    const tc = Math.floor(wx / TILE);
    const tr = Math.floor(wy / TILE);
    if (!inBounds(tc, tr) || !grid[tr][tc].open || grid[tr][tc].water) return false;
    return usedCenters.every(([ux, uy, ud]) => Math.hypot(ux - wx, uy - wy) >= Math.max(minDist, ud));
  };
  const addSprite = (sp: CavernSprite, radius = 26) => {
    rawSprites.push(sp);
    usedCenters.push([sp.x, sp.y, radius]);
  };

  for (const ch of chambers) {
    const cx = ch.c * TILE + TILE * 0.5;
    const cy = ch.r * TILE + TILE * 0.5;
    if (ch.role === "sanctum" && canSpawn(cx, cy, 34)) {
      const hero = pick(theme.sanctumHeroes);
      addSprite({ slug: hero, x: cx, y: cy, scaleMul: 1.45, glow: { inner: theme.glowMain.inner, color: theme.glowMain.outer, radius: 74 } }, 40);
      for (const side of [-1, 1]) {
        const lx = cx + side * TILE * 1.45;
        const ly = cy + TILE * 0.45;
        if (canSpawn(lx, ly, 22)) {
          addSprite({ slug: isMine ? "c48-lantern-post" : "c86-crystal-lantern-post", x: lx, y: ly, scaleMul: 0.92, glow: { inner: "rgba(255, 206, 118, 0.32)", color: "rgba(255, 138, 42, 0)", radius: 46 } }, 22);
        }
      }
    } else if (ch.role === "camp" && canSpawn(cx, cy, 32)) {
      const campSlug = rng() < 0.52 ? "c81-miner-camp" : "c47-explorer-tent-tan";
      addSprite({ slug: campSlug, x: cx - 10, y: cy - 8, scaleMul: campSlug === "c81-miner-camp" ? 1.38 : 1.12 }, 36);
      if (canSpawn(cx + 28, cy + 16, 22)) {
        addSprite({ slug: rng() < 0.5 ? "c82-cooking-fire" : "c46-campfire-lit", x: cx + 28, y: cy + 16, scaleMul: 0.98, glow: { inner: "rgba(255, 198, 96, 0.44)", color: "rgba(242, 112, 28, 0)", radius: 68 } }, 24);
      }
      if (canSpawn(cx - 32, cy + 20, 20)) addSprite({ slug: rng() < 0.5 ? "c50-mining-crates" : "c47b-explorer-tent-blue", x: cx - 32, y: cy + 20, scaleMul: 0.95 }, 22);
    } else if (ch.role === "mine" && canSpawn(cx, cy, 34)) {
      addSprite({ slug: pick(["c75-mine-headframe", "c76-ore-crusher", "c79-rail-turntable", "c77-mine-winch"]), x: cx, y: cy, scaleMul: 1.42, glow: { inner: "rgba(255, 194, 98, 0.28)", color: "rgba(232, 118, 34, 0)", radius: 58 } }, 38);
      if (canSpawn(cx + 36, cy + 18, 22)) addSprite({ slug: pick(["c101-miner-workbench", "c80-dynamite-crate", "c50-mining-crates"]), x: cx + 36, y: cy + 18, scaleMul: 0.96 }, 22);
    } else if (ch.role === "fossil" && canSpawn(cx, cy, 34)) {
      addSprite({ slug: pick(["c73-leviathan-skull", "c71-fossil-ribcage", "c65-waterfall-pool"]), x: cx, y: cy, scaleMul: 1.48, flipX: rng() < 0.5 }, 40);
      if (canSpawn(cx + 34, cy + 14, 22)) addSprite({ slug: pick(["c72-giant-ammonite", "c37-crystal-cyan", "c44-mushroom-teal"]), x: cx + 34, y: cy + 14, scaleMul: 0.95 }, 22);
    } else if (canSpawn(cx, cy, 32)) {
      addSprite({ slug: pick(theme.grottoHeroes), x: cx, y: cy, scaleMul: 1.42, flipX: rng() < 0.5, glow: { inner: theme.glowMain.inner, color: theme.glowMain.outer, radius: 70 } }, 38);
      for (let k = 0; k < 2; k++) {
        const ang = rng() * Math.PI * 2;
        const px = cx + Math.cos(ang) * 40;
        const py = cy + Math.sin(ang) * 32;
        if (canSpawn(px, py, 24)) addSprite({ slug: pick(theme.grottoProps), x: px, y: py, scaleMul: 0.96 + rng() * 0.18, flipX: rng() < 0.5 }, 24);
      }
    }
  }

  // Minecarts on rail tiles + subterranean docks on calm riverbanks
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
      const nearCrossing =
        (inBounds(c, r - 1) && (grid[r - 1][c].trail || grid[r - 1][c].rail)) ||
        (inBounds(c, r + 1) && (grid[r + 1][c].trail || grid[r + 1][c].rail)) ||
        (inBounds(c + 1, r) && (grid[r][c + 1].trail || grid[r][c + 1].rail));
      if (
        hasWater && !nearCrossing && theme.waterSlug !== "c22c-magma-cave" &&
        cell.open && !cell.water && !cell.trail && docksPlaced < 2 &&
        inBounds(c + 1, r) && grid[r][c + 1].water && rng() < 0.09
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

  // Organic perimeter scatter along rock walls
  for (let r = 2; r < ROWS - 2; r++) {
    for (let c = 2; c < COLS - 2; c++) {
      const cell = grid[r][c];
      if (!cell.open || cell.water || cell.trail || cell.rail) continue;
      const nearWall = !grid[r - 1][c].open || !grid[r + 1][c].open || !grid[r][c - 1].open || !grid[r][c + 1].open;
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

  const sprites = sculptOps?.length
    ? rawSprites.filter((sp) => !isInClearZone(sp.x, sp.y, sculptOps))
    : rawSprites;

  return { style, isMine, theme, grid, chambers, passages, sprites, hasWater, waterHoriz };
}

function classifyCavernSpriteOp(slug: string): SculptOp["k"] {
  if (/(campfire|cooking-fire|lantern|lighthouse|forge)/.test(slug)) return "cave_torch";
  if (/(camp|tent|headframe|crusher|workbench)/.test(slug)) return "cave_camp";
  if (/(ruin|shrine|idol|altar|arch|skull|fossil)/.test(slug)) return "cave_ruins";
  if (/(mushroom|spore|biolum-tree)/.test(slug)) return "cave_mushroom";
  if (/(stalagmite|pillar|column|boulder|obsidian|timber)/.test(slug)) return "cave_pillar";
  if (/(waterfall)/.test(slug)) return "cave_waterfall";
  if (/(geyser|vent)/.test(slug)) return "cave_geyser";
  return "cave_crystal";
}

/**
 * Emits deterministic `SculptOp[]` directly from `buildPixelCavernScene` so Edit Mode
 * matches the actual generated chambers, meandering passages, subterranean water, and props.
 */
export function extractPixelCavernFeatures(
  seed: string,
  style: EnvironmentStyle = "crystal_grotto",
  sculptOps?: readonly SculptOp[],
): SculptOp[] {
  const scene = buildPixelCavernScene(style, seed);
  let seq = 0;
  const pid = (tag: string) => `proc_dungeon_${tag}_${seq++}`;
  const toNorm = (c: number, r: number): [number, number] => [
    Math.max(0.02, Math.min(0.98, (c * TILE + TILE * 0.5) / W)),
    Math.max(0.02, Math.min(0.98, (r * TILE + TILE * 0.5) / H)),
  ];
  const ops: SculptOp[] = [{ id: "proc_blank", k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 }];

  for (const pass of scene.passages) {
    if (pass.length < 2) continue;
    const pts = resamplePath(pass.map(([c, r]) => toNorm(c, r)), 0.025);
    if (pts.length >= 2) {
      const mid = pts[Math.floor(pts.length * 0.5)];
      ops.push({ id: pid("tun"), k: "cave_carve", x: mid[0], y: mid[1], r: 0.036, s: 1, pts });
    }
  }
  for (const ch of scene.chambers) {
    const id = pid("chm");
    const [nx, ny] = toNorm(ch.c, ch.r);
    if (!isInClearZone(nx * W, ny * H, sculptOps)) {
      ops.push({ id, k: "cave_chamber", x: nx, y: ny, r: Math.max(0.055, (Math.max(ch.rx, ch.ry) * TILE) / W), s: 1 });
    }
  }
  if (scene.hasWater) {
    const wPts: Array<[number, number]> = [];
    for (let r = 1; r < ROWS - 1; r += 2) for (let c = 1; c < COLS - 1; c += 2) if (scene.grid[r][c].water) wPts.push(toNorm(c, r));
    if (wPts.length >= 2) {
      const isMagma = scene.theme.waterSlug === "c22c-magma-cave";
      const id = pid(isMagma ? "lava" : "pool");
      const mid = wPts[Math.floor(wPts.length * 0.5)];
      if (!isInClearZone(mid[0] * W, mid[1] * H, sculptOps)) {
        ops.push({ id, k: isMagma ? "cave_lava" : "cave_pool", x: mid[0], y: mid[1], r: 0.044, s: 1, ...(isMagma ? { pts: resamplePath(wPts, 0.04) } : {}) });
      }
    }
  }
  for (const sp of scene.sprites) {
    const k = classifyCavernSpriteOp(sp.slug);
    const id = pid(k.replace("cave_", ""));
    if (isInClearZone(sp.x, sp.y, sculptOps)) continue;
    ops.push({ id, k, x: Math.max(0.02, Math.min(0.98, sp.x / W)), y: Math.max(0.02, Math.min(0.98, sp.y / H)), r: Math.max(0.028, (sp.scaleMul * TILE) / W), s: 1 });
  }
  return ops;
}

/**
 * Renders a grid-native v4.5 pixel-art Subterranean Cavern or Mine Network map with
 * meandering passages, inner concave cliff corners, 2-opposite-open-side pillars,
 * bioluminescent & magma shoreline banks, `clear_zone` suppression, and dynamic lights.
 */
export function renderPixelCavernMap(
  ctx: CanvasRenderingContext2D,
  style: EnvironmentStyle,
  seed: string,
  outLights?: WebGL2PointLight[],
  sculptOps?: readonly SculptOp[],
): boolean {
  const genre: PixelAtlasGenre = "cavern";
  if (
    !getPixelAtlasTileCanvas(genre, "c00-rock-void", TILE) ||
    !getPixelAtlasTileCanvas(genre, "c14-floor-cave", TILE) ||
    !getPixelAtlasTileCanvas(genre, "c01-cliff-n", TILE)
  ) {
    return false;
  }

  const scene = buildPixelCavernScene(style, seed, sculptOps);
  const { grid, chambers, sprites, theme, hasWater, waterHoriz } = scene;

  // 1. RENDER BEDROCK VOID + AUTO-TILED CLIFFS (WITH CONCAVE CORNERS & PILLARS) + FLOOR + WATER + RAILS + BRIDGES
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  const floorPool = [
    "c14-floor-cave", "c14-floor-cave", "c14-floor-cave",
    "c15-floor-cracked", "c16-floor-pebbles", "c17-floor-moss", "c18-floor-puddle",
  ] as const;

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (!cell.open) {
        const openN = inBounds(c, r - 1) && grid[r - 1][c].open;
        const openS = inBounds(c, r + 1) && grid[r + 1][c].open;
        const openW = inBounds(c - 1, r) && grid[r][c - 1].open;
        const openE = inBounds(c + 1, r) && grid[r][c + 1].open;
        const openCount = (openN ? 1 : 0) + (openS ? 1 : 0) + (openW ? 1 : 0) + (openE ? 1 : 0);

        // 3+ open sides -> isolated cavern rock pillar standing on cavern floor
        if (openCount >= 3) {
          drawGridTile(ctx, genre, "c14-floor-cave", c, r);
          const pillarSlug = theme.waterSlug === "c22c-magma-cave" ? "c69-basalt-pillar-hex" : "c40-cave-column";
          drawTrueScaleSprite(ctx, genre, pillarSlug, c * TILE + TILE * 0.5, r * TILE + TILE * 0.55, 0.92);
          continue;
        }

        // 2-opposite-open-side thin rock ridge: render primary cliff + opposite stone ledge rim
        if ((openN && openS && !openE && !openW) || (openE && openW && !openN && !openS)) {
          const isNS = openN && openS;
          drawGridTile(ctx, genre, isNS ? "c01-cliff-n" : "c03-cliff-w", c, r);
          ctx.fillStyle = "#262b33";
          if (isNS) {
            ctx.fillRect(c * TILE, r * TILE, TILE, 3);
            ctx.fillStyle = "#4c5664";
            ctx.fillRect(c * TILE, r * TILE + 3, TILE, 2);
          } else {
            ctx.fillRect(c * TILE + TILE - 3, r * TILE, 3, TILE);
            ctx.fillStyle = "#4c5664";
            ctx.fillRect(c * TILE + TILE - 5, r * TILE, 2, TILE);
          }
          continue;
        }

        let slug = "c00-rock-void";
        if (openS && openE && !openN && !openW) slug = "c05-cliff-nw";
        else if (openS && openW && !openN && !openE) slug = "c06-cliff-ne";
        else if (openN && openE && !openS && !openW) slug = "c07-cliff-sw";
        else if (openN && openW && !openS && !openE) slug = "c08-cliff-se";
        else if (openS) {
          const waterBelow = inBounds(c, r + 1) && grid[r + 1][c].water;
          const h = (c * 37 + r * 19) & 15;
          if (waterBelow && h < 4 && theme.waterSlug !== "c22c-magma-cave") slug = "c11-cliff-n-waterfall";
          else if (h === 1 || h === 7) slug = theme.northAccent;
          else slug = "c01-cliff-n";
        } else if (openN) slug = "c02-cliff-s";
        else if (openE) slug = "c03-cliff-w";
        else if (openW) slug = "c04-cliff-e";

        drawGridTile(ctx, genre, slug, c, r);

        // Inner concave cliff corners when surrounded cardinally by bedrock but diagonally open
        if (openCount === 0) {
          const openNW = inBounds(c - 1, r - 1) && grid[r - 1][c - 1].open;
          const openNE = inBounds(c + 1, r - 1) && grid[r - 1][c + 1].open;
          const openSW = inBounds(c - 1, r + 1) && grid[r + 1][c - 1].open;
          const openSE = inBounds(c + 1, r + 1) && grid[r + 1][c + 1].open;
          if (openNW || openNE || openSW || openSE) {
            drawConcaveCliffCorner(ctx, c, r, openNW, openNE, openSW, openSE);
          }
        }
        continue;
      }

      if (cell.water) {
        const wN = !inBounds(c, r - 1) || grid[r - 1][c].water;
        const wS = !inBounds(c, r + 1) || grid[r + 1][c].water;
        const wW = !inBounds(c - 1, r) || grid[r][c - 1].water;
        const wE = !inBounds(c + 1, r) || grid[r][c + 1].water;
        const hasDryEdge = !wN || !wS || !wW || !wE;

        if (theme.waterSlug === "c22-water-cave" && hasDryEdge) {
          const bankSlug = !wN ? "c23-bank-n" : !wS ? "c24-bank-s" : !wW ? "c25-bank-w" : "c26-bank-e";
          drawGridTile(ctx, genre, bankSlug, c, r);
        } else {
          drawGridTile(ctx, genre, theme.waterSlug, c, r);
          if (hasDryEdge) {
            drawCavernShorelineBank(ctx, c, r, theme.waterSlug, wN, wS, wW, wE);
          }
        }

        if (cell.trail || cell.rail) {
          const crossPerp = waterHoriz
            ? inBounds(c, r - 1) && (grid[r - 1][c].trail || grid[r - 1][c].rail) &&
              inBounds(c, r + 1) && (grid[r + 1][c].trail || grid[r + 1][c].rail)
            : inBounds(c - 1, r) && (grid[r][c - 1].trail || grid[r][c - 1].rail) &&
              inBounds(c + 1, r) && (grid[r][c + 1].trail || grid[r][c + 1].rail);
          if (crossPerp) {
            drawGridTile(ctx, genre, waterHoriz ? theme.bridgeV : theme.bridgeH, c, r);
          }
        }
        continue;
      }

      const fh = Math.abs(Math.imul(c * 73 + r * 31, 2654435761)) % floorPool.length;
      drawGridTile(ctx, genre, cell.trail ? "c19-floor-trail" : floorPool[fh], c, r);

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

  // 2. SANCTUM FLOOR RINGS (respecting clear_zone)
  for (const ch of chambers) {
    if (ch.role !== "sanctum") continue;
    const cx = ch.c * TILE + TILE * 0.5;
    const cy = ch.r * TILE + TILE * 0.5;
    if (inBounds(ch.c, ch.r) && grid[ch.r][ch.c].open && !grid[ch.r][ch.c].water && !isInClearZone(cx, cy, sculptOps)) {
      drawPixelAtlasSprite(ctx, genre, "dec-plaza-ring-sm", cx, cy + 8, TILE * 2.2, 0);
    }
  }

  // 3. Y-SORTED RENDER PASS FOR ALL CAVERN SPRITES
  const sortedSprites = [...sprites].sort((a, b) => a.y - b.y);
  for (const sp of sortedSprites) {
    drawTrueScaleSprite(ctx, genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }

  // 4. ADDITIVE SUBTERRANEAN GLOW POOLS
  const coreScale = outLights ? 0.48 : 1.0;
  ctx.save();
  ctx.globalCompositeOperation = "screen";
  for (const sp of sortedSprites) {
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

  // 5. POINT-LIGHT EMITTERS
  if (outLights) {
    const classifyCavernLight = (sp: CavernSprite) => {
      const s = sp.slug;
      if (/(forge-shrine|magma-vent)/.test(s)) return { color: [1.0, 0.38, 0.12] as const, radius: 158, intensity: 1.28, priority: 0 };
      if (/(campfire|cooking-fire)/.test(s)) return { color: [1.0, 0.54, 0.16] as const, radius: 148, intensity: 1.22, priority: 0 };
      if (/(crystal-lantern)/.test(s)) return { color: [0.4, 0.9, 1.0] as const, radius: 112, intensity: 0.96, priority: 1 };
      if (/(lantern-post|headframe|ore-crusher|turntable|winch)/.test(s)) return { color: [1.0, 0.7, 0.28] as const, radius: 122, intensity: 0.96, priority: 1 };
      if (/(amethyst|violet)/.test(s)) return { color: [0.76, 0.42, 1.0] as const, radius: sp.scaleMul >= 1.2 ? 136 : 96, intensity: sp.scaleMul >= 1.2 ? 1.08 : 0.8, priority: sp.scaleMul >= 1.2 ? 1 : 2 };
      if (/(ruby)/.test(s)) return { color: [1.0, 0.3, 0.22] as const, radius: 98, intensity: 0.88, priority: 2 };
      if (/(amber)/.test(s)) return { color: [1.0, 0.68, 0.22] as const, radius: sp.scaleMul >= 1.2 ? 132 : 94, intensity: sp.scaleMul >= 1.2 ? 1.02 : 0.78, priority: sp.scaleMul >= 1.2 ? 1 : 2 };
      if (/(crystal|biolum|mushroom|spore|lily-pool|lighthouse|shrine|geode|waterfall-pool)/.test(s)) {
        return { color: [0.22, 0.9, 1.0] as const, radius: sp.scaleMul >= 1.2 ? 142 : 98, intensity: sp.scaleMul >= 1.2 ? 1.1 : 0.8, priority: sp.scaleMul >= 1.2 ? 1 : 2 };
      }
      return null;
    };

    const emitterCandidates = sortedSprites
      .map((sp) => ({ sp, spec: classifyCavernLight(sp) }))
      .filter((entry): entry is { sp: CavernSprite; spec: NonNullable<ReturnType<typeof classifyCavernLight>> } => entry.spec !== null)
      .sort((a, b) => a.spec.priority - b.spec.priority);

    for (const { sp, spec } of emitterCandidates) {
      pushPixelLight(outLights, { x: sp.x, y: sp.y - 4, z: 42, radius: spec.radius, color: spec.color, intensity: spec.intensity }, 74);
    }

    if (hasWater && (theme.waterSlug === "c22b-water-biolum" || theme.waterSlug === "c22c-magma-cave")) {
      const waterTiles: Array<[number, number]> = [];
      for (let r = 2; r < ROWS - 2; r++) for (let c = 2; c < COLS - 2; c++) if (grid[r][c].water) waterTiles.push([c, r]);
      const isMagma = theme.waterSlug === "c22c-magma-cave";
      const step = Math.max(1, Math.floor(waterTiles.length / 4));
      for (let idx = Math.floor(step * 0.5); idx < waterTiles.length; idx += step) {
        const [wc, wr] = waterTiles[idx];
        pushPixelLight(outLights, {
          x: wc * TILE + TILE * 0.5, y: wr * TILE + TILE * 0.5, z: 36,
          radius: isMagma ? 148 : 132, color: isMagma ? [1.0, 0.36, 0.1] : [0.18, 0.86, 0.98], intensity: isMagma ? 1.15 : 0.9,
        }, 92);
      }
    }
  } else {
    const vig = ctx.createRadialGradient(W * 0.5, H * 0.5, W * 0.34, W * 0.5, H * 0.5, W * 0.66);
    vig.addColorStop(0, "rgba(0, 0, 0, 0)");
    vig.addColorStop(1, "rgba(6, 8, 14, 0.36)");
    ctx.fillStyle = vig;
    ctx.fillRect(0, 0, W, H);
  }

  return true;
}
