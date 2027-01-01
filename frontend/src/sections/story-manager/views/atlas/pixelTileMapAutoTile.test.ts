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
};

type SpriteDrawCall = {
  genre: PixelAtlasGenre;
  slug: string;
  x: number;
  y: number;
  size: number;
};

const mockState = vi.hoisted(() => ({
  sprites: {
    "f15-castle-wall-h": { slug: "f15-castle-wall-h", category: "heroes", shadowKind: "none", x: 1997, y: 2091, w: 71, h: 61, anchorX: 0.5, anchorY: 0.85 },
    "f15-castle-wall-v": { slug: "f15-castle-wall-v", category: "heroes", shadowKind: "none", x: 1131, y: 1824, w: 33, h: 98, anchorX: 0.5, anchorY: 0.85 },
    "f04-watchtower": { slug: "f04-watchtower", category: "heroes", shadowKind: "building", x: 1389, y: 626, w: 88, h: 168, anchorX: 0.5, anchorY: 0.85 },
    "f16-castle-gate": { slug: "f16-castle-gate", category: "heroes", shadowKind: "building", x: 153, y: 1824, w: 149, h: 100, anchorX: 0.5, anchorY: 0.85 },
    "f16-castle-gate-ew": { slug: "f16-castle-gate-ew", category: "heroes", shadowKind: "building", x: 3233, y: 436, w: 55, h: 176, anchorX: 0.5, anchorY: 0.85 },
  } as Record<string, PixelAtlasSpriteRect>,
  quality: "full" as "full" | "mobile",
  imgScale: 1,
  spriteCalls: [] as SpriteDrawCall[],
  tileCalls: [] as Array<{ genre: PixelAtlasGenre; slug: string; size: number }>,
}));

vi.mock("./atlasPixelAtlasLoader", async (importOriginal) => {
  const actual = await importOriginal<typeof import("./atlasPixelAtlasLoader")>();
  const bySlug = new Map<string, PixelAtlasSpriteRect>(Object.entries(mockState.sprites));
  return {
    ...actual,
    ensureGenreLoaded: vi.fn((genre: PixelAtlasGenre) => {
      if (genre !== "fantasy") return null;
      const fakeImg = {
        naturalWidth: Math.round(4096 * mockState.imgScale),
        naturalHeight: Math.round(2361 * mockState.imgScale),
      } as HTMLImageElement;
      return {
        status: "ready" as const,
        quality: mockState.quality,
        manifestWidth: 4096,
        manifestHeight: 2361,
        pageFiles: ["fantasy_atlas.webp"],
        img: fakeImg,
        pages: [fakeImg],
        bySlug,
      };
    }),
    drawPixelAtlasSprite: vi.fn(
      (_ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, slug: string, x: number, y: number, size: number) => {
        mockState.spriteCalls.push({ genre, slug, x, y, size });
        return true;
      },
    ),
    getPixelAtlasTileCanvas: vi.fn((genre: PixelAtlasGenre, slug: string, size: number) => {
      mockState.tileCalls.push({ genre, slug, size });
      return { width: size, height: size } as HTMLCanvasElement;
    }),
  };
});

import { makeGrid, renderAutoTiledWalls, TILE } from "./pixelTileMapAutoTile";

function makeMockCtx(deviceScale = 2) {
  const drawCalls: DrawImageCall[] = [];
  const smoothingUsed: boolean[] = [];
  const ctx = {
    imageSmoothingEnabled: false,
    imageSmoothingQuality: "low" as ImageSmoothingQuality,
    getTransform: vi.fn(() => ({ a: deviceScale, b: 0, c: 0, d: deviceScale, e: 0, f: 0 })),
    save: vi.fn(),
    restore: vi.fn(),
    translate: vi.fn(),
    rotate: vi.fn(),
    drawImage: vi.fn((_img: unknown, ...args: number[]) => {
      if (args.length === 8) {
        const [sx, sy, sw, sh, dx, dy, dw, dh] = args;
        drawCalls.push({ sx, sy, sw, sh, dx, dy, dw, dh });
        smoothingUsed.push(ctx.imageSmoothingEnabled);
      }
    }),
  } as unknown as CanvasRenderingContext2D;
  return { ctx, drawCalls, smoothingUsed };
}

describe("renderAutoTiledWalls", () => {
  beforeEach(() => {
    mockState.quality = "full";
    mockState.imgScale = 1;
    mockState.spriteCalls = [];
    mockState.tileCalls = [];
  });

  it("tiles interior fantasy vertical walls seamlessly from the repeatable walkway strip with zero endcap cuts", () => {
    const grid = makeGrid();
    for (let r = 2; r <= 6; r++) grid[r][4].wall = true;
    const { ctx, drawCalls, smoothingUsed } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    // Never falls back to squashing 33x98 into 32x32 via getPixelAtlasTileCanvas, and stays crisp on desktop
    expect(mockState.tileCalls).toHaveLength(0);
    expect(smoothingUsed.every((s) => s === false)).toBe(true);

    // Interior vertical tiles (rows 3, 4, 5): exact 2-merlon repeatable slice y=19..57 (sh=38)
    const interiorCalls = drawCalls.filter((d) => d.dy === 3 * TILE || d.dy === 4 * TILE || d.dy === 5 * TILE);
    expect(interiorCalls).toHaveLength(3);
    for (const d of interiorCalls) {
      expect(d.sx).toBeCloseTo(1131 + 1, 4);
      expect(d.sw).toBeCloseTo(31, 4);
      expect(d.sy).toBeCloseTo(1824 + 19, 4);
      expect(d.sh).toBeCloseTo(38, 4);
      expect(d.dw).toBe(22);
      expect(d.dx).toBe(4 * TILE + (TILE - 22) / 2);
      expect(d.dh).toBe(TILE + 1);
    }

    // Open-air north start (row 2, !hasN && hasS): includes top dark walkway border y=6..57
    const northStart = drawCalls.find((d) => d.dy === 2 * TILE);
    expect(northStart).toBeDefined();
    expect(northStart?.sy).toBeCloseTo(1824 + 6, 4);
    expect(northStart?.sh).toBeCloseTo(51, 4);

    // Open-air south termination (row 6, hasN && !hasS): draws upper walkway + lower stone end-cap (y=57..97)
    const southEndCalls = drawCalls.filter((d) => d.dy >= 6 * TILE);
    expect(southEndCalls).toHaveLength(2);
    expect(southEndCalls[0].sy).toBeCloseTo(1824 + 19, 4);
    expect(southEndCalls[0].sh).toBeCloseTo(19, 4);
    expect(southEndCalls[1].sy).toBeCloseTo(1824 + 57, 4);
    expect(southEndCalls[1].sh).toBeCloseTo(40, 4);
    expect(southEndCalls[1].dy).toBe(6 * TILE + TILE * 0.5);
  });

  it("crops dark side borders on interior fantasy horizontal walls and keeps outer edges on open ends", () => {
    const grid = makeGrid();
    for (let c = 3; c <= 5; c++) grid[2][c].wall = true;
    const { ctx, drawCalls } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(drawCalls).toHaveLength(3);
    const [westEnd, mid, eastEnd] = drawCalls;

    // West open end (!hasW, hasE): preserves 1px left border, crops 3px right border, +1px overlap east
    expect(westEnd.sx).toBeCloseTo(1997 + 1, 4);
    expect(westEnd.sw).toBeCloseTo(67, 4);
    expect(westEnd.dw).toBe(TILE + 1);

    // Interior (hasW, hasE): crops 3px both sides (width 65), spans TILE+1 with full TILE height
    expect(mid.sx).toBeCloseTo(1997 + 3, 4);
    expect(mid.sw).toBeCloseTo(65, 4);
    expect(mid.sy).toBeCloseTo(2091 + 1, 4);
    expect(mid.sh).toBeCloseTo(59, 4);
    expect(mid.dx).toBe(4 * TILE);
    expect(mid.dw).toBe(TILE + 1);
    expect(mid.dh).toBe(TILE);

    // East open end (hasW, !hasE): crops 3px left border, preserves 1px right border, exact TILE width
    expect(eastEnd.sx).toBeCloseTo(1997 + 3, 4);
    expect(eastEnd.sw).toBeCloseTo(67, 4);
    expect(eastEnd.dw).toBe(TILE);
  });

  it("draws only inward-connected corner half-segments and anchors f04-watchtower cleanly over each corner", () => {
    const grid = makeGrid();
    // 5x5 walled enclosure: cols 2..6, rows 2..6
    for (let c = 2; c <= 6; c++) {
      grid[2][c].wall = true;
      grid[6][c].wall = true;
    }
    for (let r = 2; r <= 6; r++) {
      grid[r][2].wall = true;
      grid[r][6].wall = true;
    }
    const { ctx, drawCalls } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    const callsInTile = (c: number, r: number) =>
      drawCalls.filter(
        (d) => d.dx >= c * TILE && d.dx < (c + 1) * TILE && d.dy >= r * TILE && d.dy < (r + 1) * TILE,
      );

    // NW corner (2, 2): ONLY east half (dx=2*TILE+16) and south half (dy=2*TILE+16)
    const nw = callsInTile(2, 2);
    expect(nw).toHaveLength(2);
    expect(nw[0].dx).toBe(2 * TILE + TILE * 0.5);
    expect(nw[0].dw).toBe(TILE * 0.5 + 1);
    expect(nw[1].dy).toBe(2 * TILE + TILE * 0.5);
    expect(nw[1].dh).toBe(TILE * 0.5 + 1);

    // NE corner (6, 2): ONLY west half (dx=6*TILE, dw=16) and south half (dy=2*TILE+16)
    const ne = callsInTile(6, 2);
    expect(ne).toHaveLength(2);
    expect(ne[0].dx).toBe(6 * TILE);
    expect(ne[0].dw).toBe(TILE * 0.5);
    expect(ne[1].dy).toBe(2 * TILE + TILE * 0.5);

    // SW corner (2, 6): ONLY east half (dx=2*TILE+16) and north half (dy=6*TILE)
    const sw = callsInTile(2, 6);
    expect(sw).toHaveLength(2);
    expect(sw[0].dx).toBe(2 * TILE + TILE * 0.5);
    expect(sw[1].dy).toBe(6 * TILE);
    expect(sw[1].dh).toBe(TILE * 0.5 + 1);

    // SE corner (6, 6): ONLY west half (dx=6*TILE) and north half (dy=6*TILE)
    const se = callsInTile(6, 6);
    expect(se).toHaveLength(2);
    expect(se[0].dx).toBe(6 * TILE);
    expect(se[1].dy).toBe(6 * TILE);

    // All 4 corner watchtowers placed with dw >= 36px (size >= TILE * 1.85)
    expect(mockState.spriteCalls).toHaveLength(4);
    for (const sp of mockState.spriteCalls) {
      expect(sp.slug).toBe("f04-watchtower");
      expect(sp.size).toBeGreaterThanOrEqual(TILE * 1.85);
      const renderedDw = Math.round(88 * ((sp.size * 1.15) / 168));
      expect(renderedDw).toBeGreaterThanOrEqual(36);
    }
    // Y-sorted north corners (row 2) before south corners (row 6)
    expect(mockState.spriteCalls[0].y).toBeLessThan(mockState.spriteCalls[2].y);
  });

  it("draws connecting wall stubs on fantasy gate tiles and calibrates N/S and E/W gatehouses in Y-sorted Pass 2", () => {
    const grid = makeGrid();
    for (let c = 2; c <= 8; c++) {
      grid[2][c].wall = true;
      grid[8][c].wall = true;
    }
    for (let r = 2; r <= 8; r++) {
      grid[r][2].wall = true;
      grid[r][8].wall = true;
    }
    // N/S road through horizontal wall at (5, 2) and (5, 8); E/W road through vertical wall at (2, 5) and (8, 5)
    grid[2][5].road = true;
    grid[8][5].road = true;
    grid[5][2].road = true;
    grid[5][8].road = true;

    const { ctx, drawCalls } = makeMockCtx();
    renderAutoTiledWalls(ctx, grid, "fantasy");

    // E/W gate at (2, 5) gets N & S vertical wall stubs matching vertical wall width (22px)
    const westGateStubs = drawCalls.filter(
      (d) => d.dx >= 2 * TILE && d.dx < 3 * TILE && d.dy >= 5 * TILE && d.dy < 6 * TILE,
    );
    expect(westGateStubs).toHaveLength(2);
    expect(westGateStubs[0]).toMatchObject({ dy: 5 * TILE, dw: 22, dh: TILE * 0.5 + 1 });
    expect(westGateStubs[1]).toMatchObject({ dy: 5 * TILE + TILE * 0.5, dw: 22, dh: TILE * 0.5 + 1 });

    // N/S gate at (5, 2) gets compact W & E horizontal stubs tucked behind flanking turrets (clear of center archway)
    const northGateStubs = drawCalls.filter(
      (d) => d.dx >= 5 * TILE && d.dx < 6 * TILE && d.dy === 2 * TILE,
    );
    expect(northGateStubs).toHaveLength(2);
    expect(northGateStubs[0].dx).toBe(5 * TILE);
    expect(northGateStubs[0].dw).toBeLessThanOrEqual(8);
    expect(northGateStubs[1].dx).toBeGreaterThanOrEqual(6 * TILE - 8);

    // Pass 2 stamps 4 watchtowers + 4 gates sorted by row (row 2 -> row 5 -> row 8)
    expect(mockState.spriteCalls).toHaveLength(8);
    expect(mockState.spriteCalls.slice(0, 3).map((s) => s.slug)).toEqual([
      "f04-watchtower",
      "f16-castle-gate",
      "f04-watchtower",
    ]);
    expect(mockState.spriteCalls.slice(3, 5).map((s) => s.slug)).toEqual([
      "f16-castle-gate-ew",
      "f16-castle-gate-ew",
    ]);
    expect(mockState.spriteCalls.slice(5, 8).map((s) => s.slug)).toEqual([
      "f04-watchtower",
      "f16-castle-gate",
      "f04-watchtower",
    ]);

    // Calibrated E/W gatehouse renders with shaft width matching vertical wall (~28px total dw)
    const ewGate = mockState.spriteCalls[3];
    const ewRenderedDw = Math.round(55 * ((ewGate.size * 1.15) / 176));
    expect(ewRenderedDw).toBeGreaterThanOrEqual(27);
  });

  it("scales fantasy wall crop rects proportionally for 0.5x mobile spritesheets", () => {
    mockState.quality = "mobile";
    mockState.imgScale = 0.5;
    const grid = makeGrid();
    grid[2][3].wall = true;
    grid[3][3].wall = true;
    grid[4][3].wall = true;
    const { ctx, drawCalls, smoothingUsed } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(smoothingUsed.every((s) => s === true)).toBe(true);
    const scaleY = Math.round(2361 * 0.5) / 2361;
    const mid = drawCalls.find((d) => d.dy === 3 * TILE);
    expect(mid).toBeDefined();
    expect(mid?.sx).toBeCloseTo((1131 + 1) * 0.5, 4);
    expect(mid?.sy).toBeCloseTo((1824 + 19) * scaleY, 4);
    expect(mid?.sw).toBeCloseTo(31 * 0.5, 4);
    expect(mid?.sh).toBeCloseTo(38 * scaleY, 4);
  });

  it("preserves historical and postApoc wall rendering paths untouched", () => {
    const grid = makeGrid();
    grid[2][2].wall = true;
    grid[2][3].wall = true;
    grid[3][2].wall = true;

    const histCtx = makeMockCtx().ctx;
    renderAutoTiledWalls(histCtx, grid, "historical");
    expect(mockState.tileCalls.map((t) => `${t.genre}:${t.slug}`)).toEqual([
      "historical:39-stonewall-c",
      "historical:32-castle-bastion",
      "historical:37-stonewall-h",
      "historical:38-stonewall-v",
    ]);
    expect(mockState.spriteCalls).toHaveLength(0);

    mockState.tileCalls = [];
    const paCtx = makeMockCtx().ctx;
    renderAutoTiledWalls(paCtx, grid, "postApoc");
    expect(mockState.tileCalls.map((t) => `${t.genre}:${t.slug}`)).toEqual([
      "postApoc:34-fence-v",
      "postApoc:33-fence-h",
      "postApoc:34-fence-v",
    ]);
    expect(mockState.spriteCalls).toHaveLength(0);
  });
});
