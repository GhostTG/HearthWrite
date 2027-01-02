import { beforeEach, describe, expect, it, vi } from "vitest";
import type { PixelAtlasGenre, PixelAtlasSpriteRect } from "./atlasPixelAtlasLoader";

type DrawImageCall = {
  sx: number;
  sy: number;
  sw: number;
  sh: number;
  dx: number;
  dy: number;
  dw: number;
  dh: number;
  flippedX: boolean;
  seq: number;
};

type SpriteDrawCall = {
  genre: PixelAtlasGenre;
  slug: string;
  x: number;
  y: number;
  size: number;
  seq: number;
};

type FillRectCall = {
  x: number;
  y: number;
  w: number;
  h: number;
  fillStyle: string;
};

function makeKitRects(prefix: string, y = 2361): Record<string, PixelAtlasSpriteRect> {
  return {
    [`${prefix}-wall-n`]: { slug: `${prefix}-wall-n`, category: "heroes", shadowKind: "none", x: 2, y, w: 64, h: 64, anchorX: 0.5, anchorY: 0.5 },
    [`${prefix}-wall-s`]: { slug: `${prefix}-wall-s`, category: "heroes", shadowKind: "none", x: 68, y, w: 64, h: 64, anchorX: 0.5, anchorY: 0.5 },
    [`${prefix}-wall-w`]: { slug: `${prefix}-wall-w`, category: "heroes", shadowKind: "none", x: 134, y, w: 64, h: 64, anchorX: 0.5, anchorY: 0.5 },
    [`${prefix}-wall-e`]: { slug: `${prefix}-wall-e`, category: "heroes", shadowKind: "none", x: 200, y, w: 64, h: 64, anchorX: 0.5, anchorY: 0.5 },
    [`${prefix}-corner-nw`]: { slug: `${prefix}-corner-nw`, category: "heroes", shadowKind: "none", x: 266, y, w: 64, h: 104, anchorX: 0.5, anchorY: 1 },
    [`${prefix}-corner-ne`]: { slug: `${prefix}-corner-ne`, category: "heroes", shadowKind: "none", x: 332, y, w: 64, h: 104, anchorX: 0.5, anchorY: 1 },
    [`${prefix}-corner-sw`]: { slug: `${prefix}-corner-sw`, category: "heroes", shadowKind: "none", x: 398, y, w: 64, h: 104, anchorX: 0.5, anchorY: 1 },
    [`${prefix}-corner-se`]: { slug: `${prefix}-corner-se`, category: "heroes", shadowKind: "none", x: 464, y, w: 64, h: 104, anchorX: 0.5, anchorY: 1 },
  };
}

const KIT_SPRITES = makeKitRects("f15-castle", 2361);
const GENRE_KIT_SPRITES: Partial<Record<PixelAtlasGenre, Record<string, PixelAtlasSpriteRect>>> = {
  fantasy: KIT_SPRITES,
  historical: makeKitRects("h15-bastion", 3700),
  scifi: makeKitRects("s15-energy", 3100),
  postApoc: makeKitRects("p15-scrap", 3300),
};

const GENRE_GATE_SPRITES: Partial<Record<PixelAtlasGenre, Record<string, PixelAtlasSpriteRect>>> = {
  historical: {
    "14-gate-n": { slug: "14-gate-n", category: "heroes", shadowKind: "building", x: 508, y: 3656, w: 76, h: 44, anchorX: 0.5, anchorY: 0.85 },
    "14-gate": { slug: "14-gate", category: "heroes", shadowKind: "building", x: 1446, y: 3652, w: 76, h: 44, anchorX: 0.5, anchorY: 0.85 },
    "14-gate-w": { slug: "14-gate-w", category: "heroes", shadowKind: "building", x: 636, y: 616, w: 20, h: 89, anchorX: 0.5, anchorY: 0.85 },
    "14-gate-e": { slug: "14-gate-e", category: "heroes", shadowKind: "building", x: 1510, y: 600, w: 20, h: 89, anchorX: 0.5, anchorY: 0.85 },
  },
  scifi: {
    "13-airlock-gate-n": { slug: "13-airlock-gate-n", category: "heroes", shadowKind: "building", x: 1672, y: 2626, w: 124, h: 82, anchorX: 0.5, anchorY: 0.85 },
    "13-airlock-gate": { slug: "13-airlock-gate", category: "heroes", shadowKind: "building", x: 1672, y: 2542, w: 124, h: 82, anchorX: 0.5, anchorY: 0.85 },
    "13-airlock-gate-w": { slug: "13-airlock-gate-w", category: "heroes", shadowKind: "building", x: 262, y: 178, w: 48, h: 145, anchorX: 0.5, anchorY: 0.85 },
    "13-airlock-gate-e": { slug: "13-airlock-gate-e", category: "heroes", shadowKind: "building", x: 1368, y: 172, w: 48, h: 145, anchorX: 0.5, anchorY: 0.85 },
    "s117-laser-fence-gate-n": { slug: "s117-laser-fence-gate-n", category: "heroes", shadowKind: "building", x: 158, y: 2984, w: 97, h: 50, anchorX: 0.5, anchorY: 0.85 },
    "s117-laser-fence-gate": { slug: "s117-laser-fence-gate", category: "heroes", shadowKind: "building", x: 58, y: 2984, w: 97, h: 50, anchorX: 0.5, anchorY: 0.85 },
    "s117-laser-fence-gate-w": { slug: "s117-laser-fence-gate-w", category: "heroes", shadowKind: "building", x: 1054, y: 336, w: 20, h: 113, anchorX: 0.5, anchorY: 0.85 },
    "s117-laser-fence-gate-e": { slug: "s117-laser-fence-gate-e", category: "heroes", shadowKind: "building", x: 1924, y: 644, w: 21, h: 113, anchorX: 0.5, anchorY: 0.85 },
  },
  postApoc: {
    "p93-barbed-gatehouse-n": { slug: "p93-barbed-gatehouse-n", category: "heroes", shadowKind: "silhouette", x: 1066, y: 2638, w: 119, h: 76, anchorX: 0.5, anchorY: 0.85 },
    "p93-barbed-gatehouse": { slug: "p93-barbed-gatehouse", category: "heroes", shadowKind: "silhouette", x: 764, y: 2376, w: 119, h: 86, anchorX: 0.5, anchorY: 0.85 },
    "p93-barbed-gatehouse-w": { slug: "p93-barbed-gatehouse-w", category: "heroes", shadowKind: "silhouette", x: 560, y: 304, w: 56, h: 136, anchorX: 0.5, anchorY: 0.85 },
    "p93-barbed-gatehouse-e": { slug: "p93-barbed-gatehouse-e", category: "heroes", shadowKind: "silhouette", x: 1110, y: 302, w: 56, h: 136, anchorX: 0.5, anchorY: 0.85 },
  },
};

const BASE_SPRITES: Record<string, PixelAtlasSpriteRect> = {
  "f15-castle-wall-h": { slug: "f15-castle-wall-h", category: "heroes", shadowKind: "none", x: 1997, y: 2091, w: 71, h: 61, anchorX: 0.5, anchorY: 0.85 },
  "f15-castle-wall-v": { slug: "f15-castle-wall-v", category: "heroes", shadowKind: "none", x: 1131, y: 1824, w: 33, h: 98, anchorX: 0.5, anchorY: 0.85 },
  "f04-watchtower-n": { slug: "f04-watchtower-n", category: "heroes", shadowKind: "building", x: 922, y: 800, w: 88, h: 163, anchorX: 0.5, anchorY: 0.85 },
  "f16-castle-gate-n": { slug: "f16-castle-gate-n", category: "heroes", shadowKind: "building", x: 2, y: 1824, w: 149, h: 100, anchorX: 0.5, anchorY: 0.85 },
  "f16-castle-gate": { slug: "f16-castle-gate", category: "heroes", shadowKind: "building", x: 153, y: 1824, w: 149, h: 100, anchorX: 0.5, anchorY: 0.85 },
  "f16-castle-gate-w": { slug: "f16-castle-gate-w", category: "heroes", shadowKind: "building", x: 3290, y: 436, w: 55, h: 176, anchorX: 0.5, anchorY: 0.85 },
  "f16-castle-gate-e": { slug: "f16-castle-gate-e", category: "heroes", shadowKind: "building", x: 3176, y: 436, w: 55, h: 176, anchorX: 0.5, anchorY: 0.85 },
};

const mockState = vi.hoisted(() => ({
  includeKit: true,
  loadedGenres: new Set<PixelAtlasGenre>(["fantasy", "historical", "scifi", "postApoc"]),
  omitSlugs: new Set<string>(),
  quality: "full" as "full" | "mobile",
  imgScale: 1,
  seq: 0,
  spriteCalls: [] as SpriteDrawCall[],
  tileCalls: [] as Array<{ genre: PixelAtlasGenre; slug: string; size: number }>,
}));

vi.mock("./atlasPixelAtlasLoader", async (importOriginal) => {
  const actual = await importOriginal<typeof import("./atlasPixelAtlasLoader")>();
  return {
    ...actual,
    ensureGenreLoaded: vi.fn((genre: PixelAtlasGenre) => {
      if (!mockState.loadedGenres.has(genre)) return null;
      const base = genre === "fantasy" ? BASE_SPRITES : (GENRE_GATE_SPRITES[genre] ?? {});
      const kit = mockState.includeKit ? (GENRE_KIT_SPRITES[genre] ?? {}) : {};
      const entries = Object.entries({ ...base, ...kit }).filter(([slug]) => !mockState.omitSlugs.has(slug));
      const bySlug = new Map<string, PixelAtlasSpriteRect>(entries);
      const manifestHeight = genre === "fantasy" ? (mockState.includeKit ? 2467 : 2361) : 4096;
      const fakeImg = {
        naturalWidth: Math.round(4096 * mockState.imgScale),
        naturalHeight: Math.round(manifestHeight * mockState.imgScale),
      } as HTMLImageElement;
      return {
        status: "ready" as const,
        quality: mockState.quality,
        manifestWidth: 4096,
        manifestHeight,
        pageFiles: [`${genre}_atlas.webp`],
        img: fakeImg,
        pages: [fakeImg],
        bySlug,
      };
    }),
    drawPixelAtlasSprite: vi.fn(
      (_ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, slug: string, x: number, y: number, size: number) => {
        mockState.spriteCalls.push({ genre, slug, x, y, size, seq: ++mockState.seq });
        return true;
      },
    ),
    getPixelAtlasTileCanvas: vi.fn((genre: PixelAtlasGenre, slug: string, size: number) => {
      mockState.tileCalls.push({ genre, slug, size });
      return { width: size, height: size } as HTMLCanvasElement;
    }),
  };
});

import { makeGrid, renderAutoTiledWalls, renderYSortedSpritesAndWalls, TILE, type PlacedSprite } from "./pixelTileMapAutoTile";

function makeMockCtx(deviceScale = 2) {
  const drawCalls: DrawImageCall[] = [];
  const fillRectCalls: FillRectCall[] = [];
  const smoothingUsed: boolean[] = [];
  const stack: Array<{ tx: number; ty: number; sx: number }> = [];
  let tx = 0;
  let ty = 0;
  let scaleX = 1;

  const ctx = {
    imageSmoothingEnabled: false,
    imageSmoothingQuality: "low" as ImageSmoothingQuality,
    fillStyle: "",
    getTransform: vi.fn(() => ({ a: deviceScale, b: 0, c: 0, d: deviceScale, e: 0, f: 0 })),
    save: vi.fn(() => {
      stack.push({ tx, ty, sx: scaleX });
    }),
    restore: vi.fn(() => {
      const prev = stack.pop();
      if (prev) {
        tx = prev.tx;
        ty = prev.ty;
        scaleX = prev.sx;
      }
    }),
    translate: vi.fn((x: number, y: number) => {
      tx += x * scaleX;
      ty += y;
    }),
    scale: vi.fn((x: number) => {
      scaleX *= x;
    }),
    rotate: vi.fn(),
    fillRect: vi.fn((x: number, y: number, w: number, h: number) => {
      fillRectCalls.push({ x: tx + x, y: ty + y, w, h, fillStyle: String(ctx.fillStyle) });
    }),
    drawImage: vi.fn((_img: unknown, ...args: number[]) => {
      if (args.length === 8) {
        const [sx, sy, sw, sh, rawDx, rawDy, dw, dh] = args;
        const flippedX = scaleX < 0;
        const dx = flippedX ? tx - rawDx - dw : tx + rawDx;
        const dy = ty + rawDy;
        drawCalls.push({ sx, sy, sw, sh, dx, dy, dw, dh, flippedX, seq: ++mockState.seq });
        smoothingUsed.push(ctx.imageSmoothingEnabled);
      }
    }),
  } as unknown as CanvasRenderingContext2D;
  return { ctx, drawCalls, fillRectCalls, smoothingUsed };
}

function makeFortressRing(c0: number, c1: number, r0: number, r1: number) {
  const grid = makeGrid();
  for (let c = c0; c <= c1; c++) {
    grid[r0][c].wall = true;
    grid[r1][c].wall = true;
  }
  for (let r = r0; r <= r1; r++) {
    grid[r][c0].wall = true;
    grid[r][c1].wall = true;
  }
  return grid;
}

describe("renderAutoTiledWalls", () => {
  beforeEach(() => {
    mockState.includeKit = true;
    mockState.loadedGenres = new Set<PixelAtlasGenre>(["fantasy", "historical", "scifi", "postApoc"]);
    mockState.omitSlugs = new Set<string>();
    mockState.quality = "full";
    mockState.imgScale = 1;
    mockState.seq = 0;
    mockState.spriteCalls = [];
    mockState.tileCalls = [];
  });

  it("renders distinct North (f15-castle-wall-n) and South (f15-castle-wall-s) walls with seam overlap and bottom AO", () => {
    const grid = makeFortressRing(2, 6, 2, 6);
    const { ctx, drawCalls, fillRectCalls, smoothingUsed } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(mockState.tileCalls).toHaveLength(0);
    expect(smoothingUsed.every((s) => s === false)).toBe(true);

    const northCalls = drawCalls.filter((d) => d.sx === 2 && d.sy === 2361 && d.sw === 64 && d.sh === 64);
    const southCalls = drawCalls.filter((d) => d.sx === 68 && d.sy === 2361 && d.sw === 64 && d.sh === 64);
    expect(northCalls).toHaveLength(3);
    expect(southCalls).toHaveLength(3);

    for (const d of northCalls) {
      expect(d.dy).toBe(2 * TILE);
      expect(d.dw).toBe(TILE + 0.5);
      expect(d.dh).toBe(TILE);
      expect(d.flippedX).toBe(false);
    }
    for (const d of southCalls) {
      expect(d.dy).toBe(6 * TILE);
      expect(d.dw).toBe(TILE + 0.5);
      expect(d.dh).toBe(TILE);
    }

    // Subtle bottom AO strip under North & South walls
    expect(fillRectCalls.some((f) => f.x === 3 * TILE && f.y === 3 * TILE - 1 && f.h === 2.5)).toBe(true);
    expect(fillRectCalls.some((f) => f.x === 3 * TILE && f.y === 7 * TILE - 1 && f.h === 2.5)).toBe(true);
  });

  it("renders West (f15-castle-wall-w) and East (f15-castle-wall-e) vertical walls without double cast shadows", () => {
    const grid = makeFortressRing(2, 8, 2, 6);
    const { ctx, drawCalls, fillRectCalls } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    const westCalls = drawCalls.filter((d) => d.sx === 134 && d.sy === 2361 && d.sw === 64 && d.sh === 64);
    const eastCalls = drawCalls.filter((d) => d.sx === 200 && d.sy === 2361 && d.sw === 64 && d.sh === 64);
    expect(westCalls).toHaveLength(3);
    expect(eastCalls).toHaveLength(3);

    for (const d of westCalls) {
      expect(d.dx).toBe(2 * TILE);
      expect(d.dw).toBe(TILE);
      expect(d.dh).toBe(TILE + 0.5);
      expect(d.flippedX).toBe(false);
    }
    for (const d of eastCalls) {
      expect(d.dx).toBe(8 * TILE);
      expect(d.dw).toBe(TILE);
      expect(d.dh).toBe(TILE + 0.5);
      expect(d.flippedX).toBe(false);
    }

    // No procedural vertical cast-shadow fillRects on rows 3..5 (baked into sprites!)
    const verticalRowRects = fillRectCalls.filter((f) => f.y >= 3 * TILE + 5 && f.y < 6 * TILE);
    expect(verticalRowRects).toHaveLength(0);
  });

  it("draws all 4 physically welded corner bastions (nw/ne/sw/se) 1:1 ground-flush without stamping f04-watchtower*", () => {
    const grid = makeFortressRing(2, 6, 2, 6);
    const { ctx, drawCalls } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    // ZERO watchtower sprites stamped on top of welded corners
    expect(mockState.spriteCalls).toHaveLength(0);

    const nw = drawCalls.find((d) => d.sx === 266 && d.sy === 2361 && d.sw === 64 && d.sh === 104);
    const ne = drawCalls.find((d) => d.sx === 332 && d.sy === 2361 && d.sw === 64 && d.sh === 104);
    const sw = drawCalls.find((d) => d.sx === 398 && d.sy === 2361 && d.sw === 64 && d.sh === 104);
    const se = drawCalls.find((d) => d.sx === 464 && d.sy === 2361 && d.sw === 64 && d.sh === 104);
    expect(nw).toBeDefined();
    expect(ne).toBeDefined();
    expect(sw).toBeDefined();
    expect(se).toBeDefined();

    // Exact 1:1 ground-flush anchoring: dw = TILE (32), dh = 52, dy + dh === (r + 1) * TILE
    expect(nw).toMatchObject({ dx: 2 * TILE, dy: 3 * TILE - 52, dw: TILE, dh: 52 });
    expect(ne).toMatchObject({ dx: 6 * TILE, dy: 3 * TILE - 52, dw: TILE, dh: 52 });
    expect(sw).toMatchObject({ dx: 2 * TILE, dy: 7 * TILE - 52, dw: TILE, dh: 52 });
    expect(se).toMatchObject({ dx: 6 * TILE, dy: 7 * TILE - 52, dw: TILE, dh: 52 });

    // Painter's Y-order: NW/NE corners drawn BEFORE vertical walls, vertical walls BEFORE SW/SE corners
    const westMid = drawCalls.find((d) => d.sx === 134 && d.dy === 4 * TILE);
    const eastMid = drawCalls.find((d) => d.sx === 200 && d.dy === 4 * TILE);
    expect(westMid).toBeDefined();
    expect(eastMid).toBeDefined();
    expect(nw!.seq).toBeLessThan(westMid!.seq);
    expect(ne!.seq).toBeLessThan(eastMid!.seq);
    expect(westMid!.seq).toBeLessThan(sw!.seq);
    expect(eastMid!.seq).toBeLessThan(se!.seq);
  });

  it("places all 4 directional gatehouses calibrated 1:1 with curtain walls and layers vertical walls cleanly around W/E gates", () => {
    const grid = makeFortressRing(2, 8, 2, 8);
    grid[2][5].road = true;
    grid[8][5].road = true;
    grid[5][2].road = true;
    grid[5][8].road = true;

    const { ctx, drawCalls } = makeMockCtx();
    renderAutoTiledWalls(ctx, grid, "fantasy");

    // Only the 4 directional gatehouses use drawPixelAtlasSprite (corners use welded f15-castle-corner-*)
    expect(mockState.spriteCalls.map((s) => s.slug)).toEqual([
      "f16-castle-gate-n",
      "f16-castle-gate-w",
      "f16-castle-gate-e",
      "f16-castle-gate",
    ]);

    const [northGate, westGate, eastGate, southGate] = mockState.spriteCalls;

    // N/S gates (149x100 -> 75x50) sit ground-flush at (r + 1) * TILE
    const gateHDh = Math.round(100 * ((northGate.size * 1.15) / 149));
    const gateHDw = Math.round(149 * ((northGate.size * 1.15) / 149));
    expect(gateHDw).toBe(75);
    expect(gateHDh).toBe(50);
    expect(northGate.x).toBe(5 * TILE + TILE * 0.5);
    expect(northGate.y + gateHDh * 0.5).toBe(3 * TILE);
    expect(southGate.x).toBe(5 * TILE + TILE * 0.5);
    expect(southGate.y + gateHDh * 0.5).toBe(9 * TILE);

    // No curtain wall drawn inside the gateH archway tiles
    const archwayBleed = drawCalls.filter((d) => d.dx === 5 * TILE && (d.dy === 2 * TILE || d.dy === 8 * TILE));
    expect(archwayBleed).toHaveLength(0);

    // W/E gates (55x176 -> 28x88) centered on tile (c, r)
    const gateVDh = Math.round(176 * ((westGate.size * 1.15) / 176));
    const gateVDw = Math.round(55 * ((westGate.size * 1.15) / 176));
    expect(gateVDw).toBe(28);
    expect(gateVDh).toBe(88);
    expect(westGate.x).toBe(2 * TILE + TILE * 0.5);
    expect(westGate.y).toBe(5 * TILE + TILE * 0.5);
    expect(eastGate.x).toBe(8 * TILE + TILE * 0.5);
    expect(eastGate.y).toBe(5 * TILE + TILE * 0.5);

    // Row 4 wall drawn BEFORE gate (tucks behind North turret); row 6 emerges cleanly below South turret at y0 + 6
    const westAbove = drawCalls.find((d) => d.sx === 134 && d.dx === 2 * TILE && d.dy === 4 * TILE);
    const westBelow = drawCalls.find((d) => d.sx === 134 && d.dx === 2 * TILE && d.dy === 6 * TILE + 6);
    const eastBelow = drawCalls.find((d) => d.sx === 200 && d.dx === 8 * TILE && d.dy === 6 * TILE + 6);
    expect(westAbove).toBeDefined();
    expect(westBelow).toBeDefined();
    expect(eastBelow).toBeDefined();
    expect(westAbove!.seq).toBeLessThan(westGate.seq);
    expect(westGate.seq).toBeLessThan(westBelow!.seq);
    expect(eastGate.seq).toBeLessThan(eastBelow!.seq);
    expect(westBelow!.sy).toBeCloseTo(2361 + 12, 4);
    expect(westBelow!.sh).toBeCloseTo(52, 4);
    expect(westBelow!.dh).toBe(TILE - 6 + 0.5);
  });

  it("falls back cleanly to f04-watchtower-n and legacy walls only when the 8-sprite kit is absent", () => {
    mockState.includeKit = false;
    const grid = makeFortressRing(2, 5, 2, 5);
    const { ctx } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(mockState.spriteCalls.map((s) => s.slug)).toEqual([
      "f04-watchtower-n",
      "f04-watchtower-n",
      "f04-watchtower-n",
      "f04-watchtower-n",
    ]);
  });

  it("scales fantasy wall kit source rects proportionally for 0.5x mobile spritesheets", () => {
    mockState.quality = "mobile";
    mockState.imgScale = 0.5;
    const grid = makeFortressRing(2, 4, 2, 4);
    const { ctx, drawCalls, smoothingUsed } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(smoothingUsed.every((s) => s === true)).toBe(true);
    const scaleY = Math.round(2467 * 0.5) / 2467;
    const nw = drawCalls.find((d) => d.dx === 2 * TILE && d.dh === 52);
    expect(nw).toBeDefined();
    expect(nw?.sx).toBeCloseTo(266 * 0.5, 4);
    expect(nw?.sy).toBeCloseTo(2361 * scaleY, 4);
    expect(nw?.sw).toBeCloseTo(64 * 0.5, 4);
    expect(nw?.sh).toBeCloseTo(104 * scaleY, 4);
  });

  it("falls back cleanly to legacy wall tiles when a mock atlas omits the new modular wall kit slugs", () => {
    mockState.includeKit = false;
    const grid = makeGrid();
    grid[2][2].wall = true;
    grid[2][3].wall = true;
    grid[3][2].wall = true;

    renderAutoTiledWalls(makeMockCtx().ctx, grid, "historical");
    expect(mockState.tileCalls.map((t) => `${t.genre}:${t.slug}`)).toEqual([
      "historical:39-stonewall-c",
      "historical:32-castle-bastion",
      "historical:37-stonewall-h",
      "historical:38-stonewall-v",
    ]);
    expect(mockState.spriteCalls).toHaveLength(0);

    mockState.tileCalls = [];
    renderAutoTiledWalls(makeMockCtx().ctx, grid, "scifi");
    expect(mockState.tileCalls.map((t) => `${t.genre}:${t.slug}`)).toEqual([
      "scifi:s45-energy-wall-h",
      "scifi:s46-energy-wall-v",
    ]);
    expect(mockState.spriteCalls.map((s) => `${s.genre}:${s.slug}`)).toEqual(["scifi:s47-energy-pylon"]);

    mockState.tileCalls = [];
    mockState.spriteCalls = [];
    renderAutoTiledWalls(makeMockCtx().ctx, grid, "postApoc");
    expect(mockState.tileCalls.map((t) => `${t.genre}:${t.slug}`)).toEqual([
      "postApoc:34-fence-v",
      "postApoc:33-fence-h",
      "postApoc:34-fence-v",
    ]);
    expect(mockState.spriteCalls).toHaveLength(0);
  });

  it("renders full 8-sprite modular walls, welded corners, and directional gates across historical, scifi, and postApoc", () => {
    const cases: Array<{
      genre: PixelAtlasGenre;
      kitY: number;
      expectedGates: string[];
      belowGateOffset: number;
    }> = [
      {
        genre: "historical",
        kitY: 3700,
        expectedGates: ["14-gate-n", "14-gate-w", "14-gate-e", "14-gate"],
        belowGateOffset: 14,
      },
      {
        genre: "scifi",
        kitY: 3100,
        expectedGates: ["13-airlock-gate-n", "13-airlock-gate-w", "13-airlock-gate-e", "13-airlock-gate"],
        belowGateOffset: 19,
      },
      {
        genre: "postApoc",
        kitY: 3300,
        expectedGates: [
          "p93-barbed-gatehouse-n",
          "p93-barbed-gatehouse-w",
          "p93-barbed-gatehouse-e",
          "p93-barbed-gatehouse",
        ],
        belowGateOffset: 17,
      },
    ];

    for (const tc of cases) {
      mockState.spriteCalls = [];
      mockState.tileCalls = [];
      const grid = makeFortressRing(2, 8, 2, 8);
      grid[2][5].road = true;
      grid[8][5].road = true;
      grid[5][2].road = true;
      grid[5][8].road = true;

      const { ctx, drawCalls } = makeMockCtx();
      renderAutoTiledWalls(ctx, grid, tc.genre);

      // Zero legacy grid tiles (no 33-fence-h in postApoc, no 37-stonewall-h in scifi!)
      expect(mockState.tileCalls).toHaveLength(0);
      expect(mockState.spriteCalls.map((s) => s.slug)).toEqual(tc.expectedGates);

      // All 4 straight wall directions (N/S/W/E @ 64x64)
      expect(drawCalls.filter((d) => d.sx === 2 && d.sy === tc.kitY && d.sw === 64 && d.sh === 64)).toHaveLength(4);
      expect(drawCalls.filter((d) => d.sx === 68 && d.sy === tc.kitY && d.sw === 64 && d.sh === 64)).toHaveLength(4);
      expect(drawCalls.filter((d) => d.sx === 134 && d.sy >= tc.kitY && d.sw === 64)).toHaveLength(4);
      expect(drawCalls.filter((d) => d.sx === 200 && d.sy >= tc.kitY && d.sw === 64)).toHaveLength(4);

      // All 4 welded corner bastions (NW/NE/SW/SE @ 64x104 -> 32x52 ground-flush)
      for (const [cx, dx, dy] of [
        [266, 2 * TILE, 3 * TILE - 52],
        [332, 8 * TILE, 3 * TILE - 52],
        [398, 2 * TILE, 9 * TILE - 52],
        [464, 8 * TILE, 9 * TILE - 52],
      ]) {
        const hit = drawCalls.find((d) => d.sx === cx && d.sy === tc.kitY && d.sw === 64 && d.sh === 104);
        expect(hit).toMatchObject({ dx, dy, dw: TILE, dh: 52 });
      }

      // Vertical wall directly below W/E gate clips cleanly so the gate south facade stays unobstructed
      const westBelow = drawCalls.find((d) => d.sx === 134 && d.dx === 2 * TILE && d.dy === 6 * TILE + tc.belowGateOffset);
      const eastBelow = drawCalls.find((d) => d.sx === 200 && d.dx === 8 * TILE && d.dy === 6 * TILE + tc.belowGateOffset);
      expect(westBelow).toBeDefined();
      expect(eastBelow).toBeDefined();
    }
  });

  it("falls back to s117-laser-fence-gate* in scifi when 13-airlock-gate* slugs are omitted", () => {
    mockState.omitSlugs = new Set(["13-airlock-gate-n", "13-airlock-gate", "13-airlock-gate-w", "13-airlock-gate-e"]);
    const grid = makeFortressRing(2, 8, 2, 8);
    grid[2][5].road = true;
    grid[8][5].road = true;
    grid[5][2].road = true;
    grid[5][8].road = true;

    renderAutoTiledWalls(makeMockCtx().ctx, grid, "scifi");
    expect(mockState.spriteCalls.map((s) => s.slug)).toEqual([
      "s117-laser-fence-gate-n",
      "s117-laser-fence-gate-w",
      "s117-laser-fence-gate-e",
      "s117-laser-fence-gate",
    ]);
  });

  it("renders directional gatehouses where roads cross historical and postApoc walls instead of leaving raw gaps", () => {
    const grid = makeFortressRing(2, 8, 2, 8);
    grid[2][5].road = true;
    grid[8][5].road = true;
    grid[5][2].road = true;
    grid[5][8].road = true;

    renderAutoTiledWalls(makeMockCtx().ctx, grid, "historical");
    expect(mockState.spriteCalls.map((s) => `${s.genre}:${s.slug}`)).toEqual([
      "historical:14-gate-n",
      "historical:14-gate-w",
      "historical:14-gate-e",
      "historical:14-gate",
    ]);

    mockState.spriteCalls = [];
    mockState.tileCalls = [];
    renderAutoTiledWalls(makeMockCtx().ctx, grid, "postApoc");
    expect(mockState.spriteCalls.map((s) => `${s.genre}:${s.slug}`)).toEqual([
      "postApoc:p93-barbed-gatehouse-n",
      "postApoc:p93-barbed-gatehouse-w",
      "postApoc:p93-barbed-gatehouse-e",
      "postApoc:p93-barbed-gatehouse",
    ]);
  });

  it("interleaves walls and gatehouses with buildings, trees, and vehicles in a single painter's Y-sorted pass", () => {
    const grid = makeFortressRing(2, 8, 2, 6);
    grid[2][5].road = true;
    grid[6][5].road = true;

    const sprites: PlacedSprite[] = [
      { genre: "fantasy", slug: "40-oak-tree", x: 5 * TILE + 16, y: 1.5 * TILE, scaleMul: 0.85, layer: "prop" },
      { genre: "fantasy", slug: "f01-tavern", x: 5 * TILE + 16, y: 4.5 * TILE, scaleMul: 1.0, layer: "building" },
      { genre: "fantasy", slug: "f24-wagon", x: 5 * TILE + 16, y: 7.5 * TILE, scaleMul: 0.62, layer: "prop" },
    ];

    const { ctx, drawCalls } = makeMockCtx();
    renderYSortedSpritesAndWalls(ctx, sprites, grid, "fantasy");

    const northTree = mockState.spriteCalls.find((s) => s.slug === "40-oak-tree");
    const northGate = mockState.spriteCalls.find((s) => s.slug === "f16-castle-gate-n");
    const interiorTavern = mockState.spriteCalls.find((s) => s.slug === "f01-tavern");
    const southGate = mockState.spriteCalls.find((s) => s.slug === "f16-castle-gate");
    const southWagon = mockState.spriteCalls.find((s) => s.slug === "f24-wagon");
    const southWall = drawCalls.find((d) => d.sx === 68 && d.dy === 6 * TILE);

    expect(northTree).toBeDefined();
    expect(northGate).toBeDefined();
    expect(interiorTavern).toBeDefined();
    expect(southGate).toBeDefined();
    expect(southWall).toBeDefined();
    expect(southWagon).toBeDefined();

    // Painter's Y-order: north outer tree < north gate < interior building < southern curtain wall & gate < south outer wagon
    expect(northTree!.seq).toBeLessThan(northGate!.seq);
    expect(northGate!.seq).toBeLessThan(interiorTavern!.seq);
    expect(interiorTavern!.seq).toBeLessThan(southWall!.seq);
    expect(interiorTavern!.seq).toBeLessThan(southGate!.seq);
    expect(southGate!.seq).toBeLessThan(southWagon!.seq);
  });
});
