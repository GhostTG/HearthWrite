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

const mockState = vi.hoisted(() => ({
  sprites: {
    "f15-castle-wall-h": { slug: "f15-castle-wall-h", category: "heroes", shadowKind: "none", x: 1997, y: 2091, w: 71, h: 61, anchorX: 0.5, anchorY: 0.85 },
    "f15-castle-wall-v": { slug: "f15-castle-wall-v", category: "heroes", shadowKind: "none", x: 1131, y: 1824, w: 33, h: 98, anchorX: 0.5, anchorY: 0.85 },
    "f04-watchtower-n": { slug: "f04-watchtower-n", category: "heroes", shadowKind: "building", x: 922, y: 800, w: 88, h: 163, anchorX: 0.5, anchorY: 0.85 },
    "f16-castle-gate-n": { slug: "f16-castle-gate-n", category: "heroes", shadowKind: "building", x: 2, y: 1824, w: 149, h: 100, anchorX: 0.5, anchorY: 0.85 },
    "f16-castle-gate": { slug: "f16-castle-gate", category: "heroes", shadowKind: "building", x: 153, y: 1824, w: 149, h: 100, anchorX: 0.5, anchorY: 0.85 },
    "f16-castle-gate-w": { slug: "f16-castle-gate-w", category: "heroes", shadowKind: "building", x: 3290, y: 436, w: 55, h: 176, anchorX: 0.5, anchorY: 0.85 },
    "f16-castle-gate-e": { slug: "f16-castle-gate-e", category: "heroes", shadowKind: "building", x: 3176, y: 436, w: 55, h: 176, anchorX: 0.5, anchorY: 0.85 },
  } as Record<string, PixelAtlasSpriteRect>,
  quality: "full" as "full" | "mobile",
  imgScale: 1,
  seq: 0,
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

import { makeGrid, renderAutoTiledWalls, TILE } from "./pixelTileMapAutoTile";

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

describe("renderAutoTiledWalls", () => {
  beforeEach(() => {
    mockState.quality = "full";
    mockState.imgScale = 1;
    mockState.seq = 0;
    mockState.spriteCalls = [];
    mockState.tileCalls = [];
  });

  it("tiles interior fantasy vertical walls seamlessly from the repeatable walkway strip with 3D shadows and flanks", () => {
    const grid = makeGrid();
    for (let r = 2; r <= 6; r++) grid[r][4].wall = true;
    const { ctx, drawCalls, fillRectCalls, smoothingUsed } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(mockState.tileCalls).toHaveLength(0);
    expect(smoothingUsed.every((s) => s === false)).toBe(true);

    const interiorCalls = drawCalls.filter((d) => d.dy === 3 * TILE || d.dy === 4 * TILE || d.dy === 5 * TILE);
    expect(interiorCalls).toHaveLength(3);
    for (const d of interiorCalls) {
      expect(d.sx).toBeCloseTo(1131 + 1, 4);
      expect(d.sw).toBeCloseTo(31, 4);
      expect(d.sy).toBeCloseTo(1824 + 19, 4);
      expect(d.sh).toBeCloseTo(38, 4);
      expect(d.dw).toBe(24);
      expect(d.dx).toBe(4 * TILE + (TILE - 24) / 2);
      expect(d.dh).toBe(TILE + 1);
      expect(d.flippedX).toBe(false);
    }

    // Grounded eastward cast shadow + shaded East flank exist on vertical walls
    const vx = 4 * TILE + (TILE - 24) / 2;
    expect(fillRectCalls.some((f) => f.x === vx + 24 && f.y === 3 * TILE && f.w >= 3)).toBe(true);
    expect(fillRectCalls.some((f) => f.x === vx + 20 && f.y === 3 * TILE && f.w === 4)).toBe(true);

    // Open-air north start & south end-cap
    const northStart = drawCalls.find((d) => d.dy === 2 * TILE);
    expect(northStart?.sy).toBeCloseTo(1824 + 6, 4);
    expect(northStart?.sh).toBeCloseTo(51, 4);

    const southEndCalls = drawCalls.filter((d) => d.dy >= 6 * TILE);
    expect(southEndCalls).toHaveLength(2);
    expect(southEndCalls[0].sy).toBeCloseTo(1824 + 19, 4);
    expect(southEndCalls[1].sy).toBeCloseTo(1824 + 57, 4);
    expect(southEndCalls[1].dy).toBe(6 * TILE + TILE * 0.5);
  });

  it("mirrors East vertical walls horizontally (flipX) while keeping West vertical walls unflipped", () => {
    const grid = makeGrid();
    for (let c = 2; c <= 8; c++) {
      grid[2][c].wall = true;
      grid[6][c].wall = true;
    }
    for (let r = 2; r <= 6; r++) {
      grid[r][2].wall = true;
      grid[r][8].wall = true;
    }
    const { ctx, drawCalls } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    const westVerts = drawCalls.filter((d) => d.dw === 24 && d.dx === 2 * TILE + 4);
    const eastVerts = drawCalls.filter((d) => d.dw === 24 && d.dx === 8 * TILE + 4);
    expect(westVerts.length).toBeGreaterThanOrEqual(5);
    expect(eastVerts.length).toBeGreaterThanOrEqual(5);
    expect(westVerts.every((d) => d.flippedX === false)).toBe(true);
    expect(eastVerts.every((d) => d.flippedX === true)).toBe(true);
  });

  it("crops dark side borders on interior fantasy horizontal walls and adds grounded bottom AO", () => {
    const grid = makeGrid();
    for (let c = 3; c <= 5; c++) grid[2][c].wall = true;
    const { ctx, drawCalls, fillRectCalls } = makeMockCtx();

    renderAutoTiledWalls(ctx, grid, "fantasy");

    expect(drawCalls).toHaveLength(3);
    const [westEnd, mid, eastEnd] = drawCalls;
    expect(westEnd.sx).toBeCloseTo(1997 + 1, 4);
    expect(westEnd.sw).toBeCloseTo(67, 4);
    expect(westEnd.dw).toBe(TILE + 1);
    expect(mid.sx).toBeCloseTo(1997 + 3, 4);
    expect(mid.sw).toBeCloseTo(65, 4);
    expect(mid.dw).toBe(TILE + 1);
    expect(eastEnd.sx).toBeCloseTo(1997 + 3, 4);
    expect(eastEnd.sw).toBeCloseTo(67, 4);
    expect(eastEnd.dw).toBe(TILE);
    expect(fillRectCalls.some((f) => f.x === 4 * TILE && f.y === 3 * TILE - 1 && f.h === 3)).toBe(true);
  });

  it("anchors clean f04-watchtower-n bastions ground-flush at corners in true 3/4 Painter's Y-order", () => {
    const grid = makeGrid();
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

    // All 4 corners use clean cylindrical bastion f04-watchtower-n (NEVER f04-watchtower with door/steps)
    expect(mockState.spriteCalls).toHaveLength(4);
    const [nwTower, neTower, swTower, seTower] = mockState.spriteCalls;
    for (const sp of mockState.spriteCalls) {
      expect(sp.slug).toBe("f04-watchtower-n");
      const dh = Math.round(163 * ((sp.size * 1.15) / 163));
      const dw = Math.round(88 * ((sp.size * 1.15) / 163));
      expect(dw).toBeGreaterThanOrEqual(35);
      expect(dw).toBeLessThanOrEqual(36);
      expect(dh).toBeGreaterThanOrEqual(64);
      expect(dh).toBeLessThanOrEqual(66);
      // Ground-flush base: centerY + dh/2 === (r + 1) * TILE
      const expectedRow = sp === nwTower || sp === neTower ? 2 : 6;
      expect(sp.y + dh * 0.5).toBe((expectedRow + 1) * TILE);
    }

    // Painter's Y-order: NW/NE towers drawn BEFORE south-outgoing vertical walls!
    const nwSouthStub = drawCalls.find((d) => d.dx === 2 * TILE + 4 && d.dy === 2 * TILE + TILE * 0.5);
    const neSouthStub = drawCalls.find((d) => d.dx === 6 * TILE + 4 && d.dy === 2 * TILE + TILE * 0.5);
    const westMidWall = drawCalls.find((d) => d.dx === 2 * TILE + 4 && d.dy === 4 * TILE);
    expect(nwSouthStub).toBeDefined();
    expect(neSouthStub).toBeDefined();
    expect(westMidWall).toBeDefined();
    expect(nwTower.seq).toBeLessThan(nwSouthStub!.seq);
    expect(neTower.seq).toBeLessThan(neSouthStub!.seq);
    expect(nwTower.seq).toBeLessThan(westMidWall!.seq);

    // Painter's Y-order: Vertical walls & SW/SE north-incoming stubs drawn BEFORE SW/SE towers!
    const swNorthStub = drawCalls.find((d) => d.dx === 2 * TILE + 4 && d.dy === 6 * TILE);
    const seNorthStub = drawCalls.find((d) => d.dx === 6 * TILE + 4 && d.dy === 6 * TILE);
    expect(swNorthStub).toBeDefined();
    expect(seNorthStub).toBeDefined();
    expect(westMidWall!.seq).toBeLessThan(swTower.seq);
    expect(swNorthStub!.seq).toBeLessThan(swTower.seq);
    expect(seNorthStub!.seq).toBeLessThan(seTower.seq);
  });

  it("places all 4 directional gates and layers vertical walls cleanly behind North turrets and emerging from South turrets", () => {
    const grid = makeGrid();
    for (let c = 2; c <= 8; c++) {
      grid[2][c].wall = true;
      grid[8][c].wall = true;
    }
    for (let r = 2; r <= 8; r++) {
      grid[r][2].wall = true;
      grid[r][8].wall = true;
    }
    grid[2][5].road = true;
    grid[8][5].road = true;
    grid[5][2].road = true;
    grid[5][8].road = true;

    const { ctx, drawCalls } = makeMockCtx();
    renderAutoTiledWalls(ctx, grid, "fantasy");

    // 4 clean corner bastions + 4 directional gates in row-by-row Painter's order
    expect(mockState.spriteCalls.map((s) => s.slug)).toEqual([
      "f04-watchtower-n",
      "f16-castle-gate-n",
      "f04-watchtower-n",
      "f16-castle-gate-w",
      "f16-castle-gate-e",
      "f04-watchtower-n",
      "f16-castle-gate",
      "f04-watchtower-n",
    ]);

    // North & South gates sit ground-flush on (r+1)*TILE; horizontal stubs stay <= 4px clear of archway
    const northGate = mockState.spriteCalls[1];
    const southGate = mockState.spriteCalls[6];
    const gateHDh = Math.round(100 * ((northGate.size * 1.15) / 149));
    expect(northGate.y + gateHDh * 0.5).toBe(3 * TILE);
    expect(southGate.y + gateHDh * 0.5).toBe(9 * TILE);

    const northGateStubs = drawCalls.filter((d) => d.dx >= 5 * TILE && d.dx < 6 * TILE && d.dy === 2 * TILE);
    expect(northGateStubs).toHaveLength(2);
    expect(northGateStubs[0].dw).toBeLessThanOrEqual(4);

    // West & East gates: row 4 wall drawn BEFORE gate (tucks behind North turret), row 6 wall drawn AFTER gate starting at y0+16 (below South turret roof)
    const westGate = mockState.spriteCalls[3];
    const eastGate = mockState.spriteCalls[4];
    const westAbove = drawCalls.find((d) => d.dx === 2 * TILE + 4 && d.dy === 4 * TILE);
    const westBelow = drawCalls.find((d) => d.dx === 2 * TILE + 4 && d.dy === 6 * TILE + TILE * 0.5);
    const eastBelow = drawCalls.find((d) => d.dx === 8 * TILE + 4 && d.dy === 6 * TILE + TILE * 0.5);
    expect(westAbove).toBeDefined();
    expect(westBelow).toBeDefined();
    expect(eastBelow).toBeDefined();
    expect(westAbove!.seq).toBeLessThan(westGate.seq);
    expect(westGate.seq).toBeLessThan(westBelow!.seq);
    expect(eastGate.seq).toBeLessThan(eastBelow!.seq);
    expect(westBelow!.flippedX).toBe(false);
    expect(eastBelow!.flippedX).toBe(true);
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
