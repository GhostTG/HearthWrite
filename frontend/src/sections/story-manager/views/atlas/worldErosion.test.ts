import { afterEach, describe, expect, it, vi } from "vitest";
import { computeErosionMaxSteps, computeUnifiedHydrology, detectInlandLakes, erodeHeightfield } from "./worldErosion";
import { buildRivers } from "./worldRivers";
import { applySculptOps, applySculptOpsPooled, createSculptScratchPool, type SculptOp } from "./worldSculpt";
import { simulateWorld, type WorldSimulation } from "./worldSim";
import { requestHiResWorld, requestWorldSim, resetWorldWorkersForTest } from "./worldWorkerClient";

function makeFlatSim(cols: number, rows: number, fillHeight: number, fillRealm = 0): WorldSimulation {
  const count = cols * rows;
  const heights = new Float32Array(count).fill(fillHeight);
  const realms = new Uint8Array(count).fill(fillRealm);
  const seaDist = new Float32Array(count).fill(fillHeight >= 0 ? 0 : 9999);
  return {
    cols,
    rows,
    heights,
    ridges: new Float32Array(count),
    temp: new Float32Array(count).fill(0.55),
    moisture: new Float32Array(count).fill(0.5),
    biome: new Uint8Array(count).fill(6),
    realms,
    seaDist,
    riverMask: new Float32Array(count),
    lakeMask: new Float32Array(count),
    riparian: new Float32Array(count),
    rivers: [],
    landmasses: [],
  };
}

describe("Wave 2 World Erosion, Hydrology, Geopolitics, Sculpt & Worker invariants", () => {
  afterEach(() => {
    resetWorldWorkersForTest();
    vi.unstubAllGlobals();
  });

  it("scales hydraulic erosion maxSteps proportionally with horizontal grid resolution", () => {
    expect(computeErosionMaxSteps(160)).toBe(32);
    expect(computeErosionMaxSteps(280)).toBeGreaterThan(32);
    expect(computeErosionMaxSteps(320)).toBeGreaterThan(computeErosionMaxSteps(280));
    expect(computeErosionMaxSteps(960)).toBeGreaterThanOrEqual(120);
    expect(computeErosionMaxSteps(960)).toBe(Math.round(960 * 0.14));
  });

  it("carves valleys with the 3px weighted brush without punching coastal 1-cell ocean pinholes or speckles", () => {
    const cols = 160;
    const rows = 100;
    const heights = new Float32Array(cols * rows);
    const cx = cols * 0.5;
    const cy = rows * 0.5;

    // Smooth island cone descending gently through [0.005..0.05] coastline into open ocean
    for (let j = 0; j < rows; j++) {
      for (let i = 0; i < cols; i++) {
        const dist = Math.hypot((i - cx) / 48, (j - cy) / 34);
        heights[j * cols + i] = Math.max(-0.5, Math.min(0.85, 0.72 - dist * 0.75));
      }
    }
    const before = new Float32Array(heights);

    erodeHeightfield(heights, cols, rows, "coast-safety-seed", 14000);

    let landDroppedBelowZero = 0;
    let isolatedOceanPinholes = 0;
    let totalAbsDelta = 0;
    for (let j = 1; j < rows - 1; j++) {
      for (let i = 1; i < cols - 1; i++) {
        const k = j * cols + i;
        if (before[k] >= 0 && heights[k] < 0) landDroppedBelowZero++;
        if (
          heights[k] < 0 &&
          heights[k - 1] >= 0 &&
          heights[k + 1] >= 0 &&
          heights[k - cols] >= 0 &&
          heights[k + cols] >= 0
        ) {
          isolatedOceanPinholes++;
        }
        totalAbsDelta += Math.abs(heights[k] - before[k]);
      }
    }

    expect(landDroppedBelowZero).toBe(0);
    expect(isolatedOceanPinholes).toBe(0);
    expect(totalAbsDelta).toBeGreaterThan(15);
  });

  it("unifies Priority-Flood inland lakes and river flow so lakes discharge strictly through their lowest spill lip", () => {
    const cols = 120;
    const rows = 80;
    const heights = new Float32Array(cols * rows);
    const lakeCx = 46;
    const lakeCy = 40;

    // Build a coastal landmass with an interior ring crater lake, a tall northern headwater ridge,
    // a single lowest spill-lip notch on the East rim (y=40, x=58), and an outlet valley sloping East to the ocean.
    for (let j = 0; j < rows; j++) {
      for (let i = 0; i < cols; i++) {
        const k = j * cols + i;
        if (i < 6 || i >= cols - 8 || j < 6 || j >= rows - 6) {
          heights[k] = -0.35;
          continue;
        }
        // Base land sloping gently east toward the right-hand ocean
        let h = 0.56 - (i / cols) * 0.44;

        // Tall northern watershed feeding south into the lake
        if (j < 28 && i > 20 && i < 64) {
          h += (28 - j) * 0.012;
        }

        // Circular mountain ring enclosing a depressed interior basin (floor ~0.14 > 0.03 highland lake threshold)
        const r = Math.hypot(i - lakeCx, j - lakeCy);
        if (r < 16) {
          const rim = Math.exp(-Math.pow((r - 12.5) / 2.6, 2)) * 0.24;
          const bowl = r < 10.5 ? (1 - r / 10.5) * 0.24 : 0;
          h = 0.38 + rim - bowl;
        }

        // Single lowest spill-lip notch strictly on the East side of the ring (x in [54..66], y near 40)
        if (i >= 54 && i <= 66 && Math.abs(j - lakeCy) <= 2) {
          const notchDepth = 1 - Math.abs(j - lakeCy) / 3;
          h = Math.min(h, 0.33 - notchDepth * 0.04 - (i - 54) * 0.004);
        }

        // Outlet valley carved from East spill lip down to the Eastern sea
        if (i > 64 && Math.abs(j - lakeCy) <= 3) {
          h = Math.min(h, Math.max(0.02, 0.24 - (i - 64) * 0.0048) + Math.abs(j - lakeCy) * 0.012);
        }

        heights[k] = h;
      }
    }

    const hydro = computeUnifiedHydrology(heights, cols, rows);
    const lakeMask = detectInlandLakes(heights, cols, rows);
    // Unified cache returns the exact same lakeMask field
    expect(lakeMask).toBe(hydro.lakeMask);

    // Interior basin must register as an inland lake
    const centerIdx = lakeCy * cols + lakeCx;
    expect(lakeMask[centerIdx]).toBeGreaterThan(0.2);

    // Every lake cell's spill lip must lie on the Eastern notch (x >= lakeCx + 8, |y - lakeCy| <= 4)
    let lakeCells = 0;
    for (let k = 0; k < heights.length; k++) {
      if (lakeMask[k] > 0.1) {
        lakeCells++;
        const sp = hydro.lakeSpillCell[k];
        expect(sp).toBeGreaterThanOrEqual(0);
        const sx = sp % cols;
        const sy = (sp / cols) | 0;
        expect(sx).toBeGreaterThanOrEqual(lakeCx + 7);
        expect(Math.abs(sy - lakeCy)).toBeLessThanOrEqual(4);
      }
    }
    expect(lakeCells).toBeGreaterThan(40);

    // Following flowDir from the lake center must exit through the East spill lip and reach ocean monotonically
    const D8_DX = [-1, 0, 1, -1, 1, -1, 0, 1];
    const D8_DY = [-1, -1, -1, 0, 0, 1, 1, 1];
    let cur = centerIdx;
    let passedEastNotch = false;
    let reachedOcean = false;
    for (let step = 0; step < cols * 2; step++) {
      const cx = cur % cols;
      const cy = (cur / cols) | 0;
      if (cx >= 56 && cx <= 64 && Math.abs(cy - lakeCy) <= 3) passedEastNotch = true;
      if (heights[cur] <= 0) {
        reachedOcean = true;
        break;
      }
      const dir = hydro.flowDir[cur];
      expect(dir).toBeGreaterThanOrEqual(0);
      const next = (cy + D8_DY[dir]) * cols + (cx + D8_DX[dir]);
      expect(hydro.filled[next]).toBeLessThan(hydro.filled[cur]);
      cur = next;
    }
    expect(passedEastNotch).toBe(true);
    expect(reachedOcean).toBe(true);

    // buildRivers must discharge a river from/through the East spill lip toward the Eastern ocean
    const rivers = buildRivers("lake-continuity-seed", "single", cols, rows, 960, 600, heights, cols * rows);
    expect(rivers.length).toBeGreaterThan(0);
    const hasSpillDischarge = rivers.some((rv) => {
      const nearSpill = rv.points.some(([px, py]) => {
        const gx = (px / 960) * cols;
        const gy = (py / 600) * rows;
        return gx >= 54 && gx <= 66 && Math.abs(gy - lakeCy) <= 5;
      });
      const reachesEastSea = rv.points[rv.points.length - 1][0] > 960 * 0.85;
      return nearSpill && reachesEastSea;
    });
    expect(hasSpillDischarge).toBe(true);
  });

  it("reconstructs settled political trade corridors with distinct capital endpoints (no self-loops)", () => {
    for (const seed of ["trade-alpha", "trade-beta", "651027177"]) {
      const sim = simulateWorld(seed, "single", 160, 100, 960, 600, "temperate", "balanced", 2000);
      expect(sim.capitals && sim.capitals.length).toBeGreaterThanOrEqual(2);
      for (const route of sim.tradeRoutes ?? []) {
        expect(route.length).toBeGreaterThanOrEqual(3);
        const start = route[0];
        const end = route[route.length - 1];
        // Distinct capital endpoints — never a collapsed hairpin back to the same capital
        expect(Math.hypot(end[0] - start[0], end[1] - start[1])).toBeGreaterThan(35);
      }
    }
  });

  it("carves circular sculpt brushes in physical 960x600 map space (aspect ~1.0, not 1.6:1 ovals)", () => {
    const cols = 160;
    const rows = 100;
    const W = 960;
    const H = 600;

    // 1. Raise brush on open ocean
    const oceanBase = makeFlatSim(cols, rows, -0.10, 0);
    const raised = applySculptOps(oceanBase, [{ k: "raise", x: 0.5, y: 0.5, r: 0.10, s: 1.0 }]);
    let minX = cols; let maxX = 0; let minY = rows; let maxY = 0;
    for (let j = 0; j < rows; j++) {
      for (let i = 0; i < cols; i++) {
        if (raised.heights[j * cols + i] >= 0) {
          if (i < minX) minX = i;
          if (i > maxX) maxX = i;
          if (j < minY) minY = j;
          if (j > maxY) maxY = j;
        }
      }
    }
    const raisePhysW = ((maxX - minX) / cols) * W;
    const raisePhysH = ((maxY - minY) / rows) * H;
    const raiseAspect = raisePhysW / Math.max(1, raisePhysH);
    expect(raiseAspect).toBeGreaterThan(0.84);
    expect(raiseAspect).toBeLessThan(1.20);

    // 2. Smooth brush (zero fractal warp — exact circle check!)
    const checkerBase = makeFlatSim(cols, rows, 0.3, 1);
    for (let j = 0; j < rows; j++) {
      for (let i = 0; i < cols; i++) {
        checkerBase.heights[j * cols + i] = ((i + j) & 1) === 0 ? 0.5 : 0.1;
      }
    }
    const smoothed = applySculptOps(checkerBase, [{ k: "smooth", x: 0.5, y: 0.5, r: 0.10, s: 0.9 }]);
    let sMinX = cols; let sMaxX = 0; let sMinY = rows; let sMaxY = 0;
    for (let j = 1; j < rows - 1; j++) {
      for (let i = 1; i < cols - 1; i++) {
        const k = j * cols + i;
        if (Math.abs(smoothed.heights[k] - checkerBase.heights[k]) > 0.02) {
          if (i < sMinX) sMinX = i;
          if (i > sMaxX) sMaxX = i;
          if (j < sMinY) sMinY = j;
          if (j > sMaxY) sMaxY = j;
        }
      }
    }
    const smoothPhysW = ((sMaxX - sMinX) / cols) * W;
    const smoothPhysH = ((sMaxY - sMinY) / rows) * H;
    const smoothAspect = smoothPhysW / Math.max(1, smoothPhysH);
    expect(smoothAspect).toBeGreaterThan(0.92);
    expect(smoothAspect).toBeLessThan(1.08);

    // 3. Water brush on flat land
    const landBase = makeFlatSim(cols, rows, 0.35, 1);
    const watered = applySculptOps(landBase, [{ k: "water", x: 0.5, y: 0.5, r: 0.08, s: 0.8 }]);
    let wMinX = cols; let wMaxX = 0; let wMinY = rows; let wMaxY = 0;
    for (let j = 0; j < rows; j++) {
      for (let i = 0; i < cols; i++) {
        if (watered.lakeMask[j * cols + i] > 0.05) {
          if (i < wMinX) wMinX = i;
          if (i > wMaxX) wMaxX = i;
          if (j < wMinY) wMinY = j;
          if (j > wMaxY) wMaxY = j;
        }
      }
    }
    const waterPhysW = ((wMaxX - wMinX) / cols) * W;
    const waterPhysH = ((wMaxY - wMinY) / rows) * H;
    const waterAspect = waterPhysW / Math.max(1, waterPhysH);
    expect(waterAspect).toBeGreaterThan(0.84);
    expect(waterAspect).toBeLessThan(1.20);
  });

  it("syncs realms on raised and lowered land and matches pooled incremental sculpt evaluation", () => {
    const sim = simulateWorld("realm-sync-seed", "single", 160, 100, 960, 600, "temperate", "balanced", 1500);
    const { cols, rows } = sim;

    // Locate an ocean cell adjacent to an existing land realm and an interior land cell
    let coastSeaX = -1;
    let coastSeaY = -1;
    let expectedNeighborRealm = 0;
    let landX = -1;
    let landY = -1;

    for (let j = 10; j < rows - 10; j++) {
      for (let i = 10; i < cols - 10; i++) {
        const k = j * cols + i;
        if (coastSeaX < 0 && sim.heights[k] < -0.02 && sim.heights[k] > -0.15) {
          const nr = sim.realms[k - 1] || sim.realms[k + 1] || sim.realms[k - cols] || sim.realms[k + cols];
          if (nr > 0) {
            coastSeaX = i / cols;
            coastSeaY = j / rows;
            expectedNeighborRealm = nr;
          }
        }
        if (landX < 0 && sim.heights[k] > 0.05 && sim.heights[k] < 0.14 && sim.realms[k] > 0) {
          landX = i / cols;
          landY = j / rows;
        }
      }
    }
    expect(coastSeaX).toBeGreaterThan(0);
    expect(landX).toBeGreaterThan(0);

    const raiseOp: SculptOp = { id: "r1", k: "raise", x: coastSeaX, y: coastSeaY, r: 0.06, s: 1.0 };
    const lowerOp: SculptOp = { id: "l1", k: "lower", x: landX, y: landY, r: 0.06, s: 1.0 };

    const afterRaise = applySculptOps(sim, [raiseOp]);
    let newlyRaisedCount = 0;
    let newlyRaisedBlankRealm = 0;
    let newlyRaisedMatchedNeighbor = 0;
    for (let k = 0; k < cols * rows; k++) {
      if (sim.heights[k] < 0 && afterRaise.heights[k] >= 0) {
        newlyRaisedCount++;
        if (afterRaise.realms[k] === 0) newlyRaisedBlankRealm++;
        if (afterRaise.realms[k] === expectedNeighborRealm) newlyRaisedMatchedNeighbor++;
      }
    }
    expect(newlyRaisedCount).toBeGreaterThan(5);
    expect(newlyRaisedBlankRealm).toBe(0);
    expect(newlyRaisedMatchedNeighbor).toBeGreaterThan(0);

    const afterBoth = applySculptOps(sim, [raiseOp, lowerOp]);
    let newlySubmergedCount = 0;
    let submergedWithRealm = 0;
    for (let k = 0; k < cols * rows; k++) {
      if (afterRaise.heights[k] >= 0 && afterBoth.heights[k] < 0) {
        newlySubmergedCount++;
        if (afterBoth.realms[k] !== 0) submergedWithRealm++;
      }
    }
    expect(newlySubmergedCount).toBeGreaterThan(3);
    expect(submergedWithRealm).toBe(0);

    // Pooled incremental evaluator must match pure applySculptOps and emit a localized dirty box
    const pool = createSculptScratchPool();
    const step1 = applySculptOpsPooled(sim, [raiseOp], pool);
    expect(step1.dirty?.full).toBe(true);
    const step2 = applySculptOpsPooled(sim, [raiseOp, lowerOp], pool);
    expect(step2.dirty).not.toBeNull();
    expect(step2.dirty?.full).toBe(false);
    expect(step2.sim.heights).toEqual(afterBoth.heights);
    expect(step2.sim.realms).toEqual(afterBoth.realms);
  });

  it("isolates fast interactive worker requests from stalled hi-res jobs and preempts stale hi-res workers", async () => {
    const created: Array<{
      terminated: boolean;
      posted: Array<{ id: number; seed: string; droplets: number }>;
      onmessage: ((e: MessageEvent<{ id: number; sim: WorldSimulation }>) => void) | null;
      onerror: (() => void) | null;
      postMessage: (msg: { id: number; seed: string; droplets: number }) => void;
      terminate: () => void;
    }> = [];

    class MockWorker {
      terminated = false;
      posted: Array<{ id: number; seed: string; droplets: number }> = [];
      onmessage: ((e: MessageEvent<{ id: number; sim: WorldSimulation }>) => void) | null = null;
      onerror: (() => void) | null = null;
      constructor() {
        created.push(this);
      }
      postMessage(msg: { id: number; seed: string; droplets: number }) {
        this.posted.push(msg);
      }
      terminate() {
        this.terminated = true;
      }
    }

    vi.stubGlobal("Worker", MockWorker);
    resetWorldWorkersForTest();

    // 1. Start a slow 50k-droplet hi-res job (never responds yet)
    const hiPromise1 = requestHiResWorld("seed-A", "continents", "temperate", "balanced");
    // 2. Request a fast interactive sim while hi-res is still running
    const fastPromise = requestWorldSim("seed-A", "continents", "temperate", "balanced");

    // Must spawn TWO distinct workers (hiResLane + fastLane) so fast job never stalls behind hi-res!
    expect(created.length).toBe(2);
    const hiWorker1 = created[0];
    const fastWorker = created[1];
    expect(hiWorker1.posted[0].droplets).toBe(50000);
    expect(fastWorker.posted[0].droplets).toBe(4000);

    // Respond on fastWorker while hiWorker1 is still stalled
    const mockFastSim = makeFlatSim(280, 175, 0.2, 1);
    fastWorker.onmessage?.({ data: { id: fastWorker.posted[0].id, sim: mockFastSim } } as MessageEvent);
    const resolvedFast = await fastPromise;
    expect(resolvedFast).toBe(mockFastSim);

    // 3. Issue a new hi-res request for seed-B -> must preempt/terminate stalled hiWorker1!
    const hiPromise2 = requestHiResWorld("seed-B", "continents", "temperate", "balanced");
    expect(hiWorker1.terminated).toBe(true);
    expect(await hiPromise1).toBeNull();
    expect(created.length).toBe(3);

    const hiWorker2 = created[2];
    const mockHiSim = makeFlatSim(960, 600, 0.2, 1);
    hiWorker2.onmessage?.({ data: { id: hiWorker2.posted[0].id, sim: mockHiSim } } as MessageEvent);
    expect(await hiPromise2).toBe(mockHiSim);
  });
});
