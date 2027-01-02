import type { Point } from "./engine";
import type { CapitalSite } from "./worldSimTypes";

/**
 * Computes a [0..1] human habitability score for every land cell based on real
 * historical settlement drivers: harbors/river mouths, freshwater rivers/lakes,
 * fertile temperate lowlands, and penalties for peaks, deserts, and glaciers.
 */
export function computeHabitability(
  heights: Float32Array,
  temp: Float32Array,
  moisture: Float32Array,
  biome: Uint8Array,
  riverMask: Float32Array,
  lakeMask: Float32Array,
  riparian: Float32Array,
  cols: number,
  rows: number,
): Float32Array {
  const count = cols * rows;
  const hab = new Float32Array(count);

  for (let j = 2; j < rows - 2; j++) {
    for (let i = 2; i < cols - 2; i++) {
      const k = j * cols + i;
      const h = heights[k];
      if (h <= 0.005 || lakeMask[k] > 0.18) continue;

      const b = biome[k];
      // Base biome fertility
      let score =
        b === 6 ? 0.56 // Fertile Plains
          : b === 4 ? 0.50 // Temperate Forest
            : b === 7 ? 0.36 // Savanna / Steppe
              : b === 5 ? 0.34 // Rainforest
                : b === 3 ? 0.30 // Taiga
                  : b === 10 ? 0.28 // Marsh
                    : b === 2 ? 0.16 // Tundra
                      : b === 8 ? 0.14 // Badlands
                        : 0.05; // Desert / Glacier / Alpine

      // Lowland gentle elevation sweet spot (0.02..0.28)
      if (h > 0.02 && h < 0.28) score += 0.16;
      else if (h > 0.52) score -= (h - 0.52) * 1.1;

      // Freshwater river & riparian valley bonus
      if (riparian[k] > 0.12) score += 0.24 * Math.min(1, riparian[k] * 1.8);
      if (riverMask[k] > 0.15) score += 0.14;

      // Coastal harbor bonus (adjacent to sea within 2 cells)
      const nearSea =
        heights[k - 1] < 0 ||
        heights[k + 1] < 0 ||
        heights[k - cols] < 0 ||
        heights[k + cols] < 0 ||
        heights[k - 2] < 0 ||
        heights[k + 2] < 0;
      if (nearSea) {
        score += 0.18;
        // River mouth / estuary harbor is the single highest-value settlement site in history
        if (riparian[k] > 0.12 || riverMask[k] > 0.1) score += 0.20;
      }

      // Mild temperate climate bonus
      const tComfort = 1 - Math.min(1, Math.abs(temp[k] - 0.54) * 2.2);
      const mComfort = 1 - Math.min(1, Math.abs(moisture[k] - 0.52) * 2.0);
      score += tComfort * 0.08 + mComfort * 0.06;

      hab[k] = Math.max(0, Math.min(1, score));
    }
  }
  return hab;
}

/**
 * Computes terrain traversal cost for geopolitical realm expansion and trade routes.
 * Flat plains & river valleys are cheap; rivers, deserts, mountains, and seas act
 * as natural geographic borders.
 */
function realmStepCost(
  h: number,
  b: number,
  river: number,
  ridge: number,
  lake: number,
): number {
  if (h < 0) return h > -0.18 ? 7.5 : 16.0; // Narrow coastal strait vs deep open ocean
  if (lake > 0.25) return 6.5;
  let cost = 1.0;
  if (b === 6) cost = 1.0; // Plains
  else if (b === 4 || b === 7) cost = 1.45; // Forest / Savanna
  else if (b === 3 || b === 5) cost = 2.0; // Dense Taiga / Rainforest
  else if (b === 10) cost = 2.8; // Marsh
  else if (b === 2 || b === 8) cost = 3.4; // Tundra / Badlands
  else if (b === 9 || b === 0) cost = 4.6; // Sand Desert / Glacier
  else if (b === 1) cost = 7.2; // Alpine peaks

  // Rivers act as crisp natural frontiers unless bridged
  if (river > 0.28) cost += 2.6;
  // Mountain spines strongly deflect political borders
  if (h > 0.45) cost += (h - 0.45) * 14.0;
  if (ridge > 0.52) cost += 2.4;
  return cost;
}

/**
 * Causal Geopolitics Engine:
 * 1. Seeds 3-7 capitals at top habitability maxima (harbors, river confluences, fertile basins).
 * 2. Expands realms via multi-source Dijkstra terrain-cost flood so borders naturally lock onto
 *    mountain ranges, rivers, deserts, and coastlines.
 * 3. Traces natural low-cost trade corridors between neighboring capitals through mountain passes.
 */
export function simulateGeopolitics(
  heights: Float32Array,
  ridges: Float32Array,
  temp: Float32Array,
  moisture: Float32Array,
  biome: Uint8Array,
  riverMask: Float32Array,
  lakeMask: Float32Array,
  riparian: Float32Array,
  cols: number,
  rows: number,
  W: number,
  H: number,
  rand: () => number,
): { realms: Uint8Array; capitals: CapitalSite[]; tradeRoutes: Point[][] } {
  const count = cols * rows;
  const realms = new Uint8Array(count);
  // If simulation grid is high-res (>240 cols), run Dijkstra on a crisp 240x150 grid (~5ms)
  // and upsample realms cleanly onto the full-resolution coastline grid.
  if (cols > 240) {
    const gCols = 240;
    const gRows = Math.round((gCols * rows) / cols);
    const gCount = gCols * gRows;
    const gH = new Float32Array(gCount);
    const gRid = new Float32Array(gCount);
    const gT = new Float32Array(gCount);
    const gM = new Float32Array(gCount);
    const gB = new Uint8Array(gCount);
    const gRiv = new Float32Array(gCount);
    const gLak = new Float32Array(gCount);
    const gRip = new Float32Array(gCount);
    for (let gj = 0; gj < gRows; gj++) {
      const sj = Math.min(rows - 1, Math.floor((gj / gRows) * rows));
      for (let gi = 0; gi < gCols; gi++) {
        const si = Math.min(cols - 1, Math.floor((gi / gCols) * cols));
        const sk = sj * cols + si;
        const gk = gj * gCols + gi;
        gH[gk] = heights[sk];
        gRid[gk] = ridges[sk];
        gT[gk] = temp[sk];
        gM[gk] = moisture[sk];
        gB[gk] = biome[sk];
        gRiv[gk] = riverMask[sk];
        gLak[gk] = lakeMask[sk];
        gRip[gk] = riparian[sk];
      }
    }
    const coarse = simulateGeopolitics(gH, gRid, gT, gM, gB, gRiv, gLak, gRip, gCols, gRows, W, H, rand);
    for (let j = 0; j < rows; j++) {
      const gj = Math.min(gRows - 1, Math.floor((j / rows) * gRows));
      for (let i = 0; i < cols; i++) {
        const k = j * cols + i;
        if (heights[k] < 0) {
          realms[k] = 0;
          continue;
        }
        const gi = Math.min(gCols - 1, Math.floor((i / cols) * gCols));
        let rId = coarse.realms[gj * gCols + gi];
        if (rId === 0) {
          // Coastal edge cell whose coarse sample fell just over the water line — inherit nearest neighbor realm
          rId =
            coarse.realms[gj * gCols + Math.max(0, gi - 1)] ||
            coarse.realms[gj * gCols + Math.min(gCols - 1, gi + 1)] ||
            coarse.realms[Math.max(0, gj - 1) * gCols + gi] ||
            coarse.realms[Math.min(gRows - 1, gj + 1) * gCols + gi] ||
            1;
        }
        realms[k] = rId;
      }
    }
    return { realms, capitals: coarse.capitals, tradeRoutes: coarse.tradeRoutes };
  }

  const hab = computeHabitability(heights, temp, moisture, biome, riverMask, lakeMask, riparian, cols, rows);

  // Collect candidate settlement cells sorted by habitability (coarse stride for speed)
  const stride = Math.max(2, Math.round(cols / 96));
  const candidates: Array<{ i: number; j: number; score: number }> = [];
  for (let j = 4; j < rows - 4; j += stride) {
    for (let i = 4; i < cols - 4; i += stride) {
      const s = hab[j * cols + i];
      if (s > 0.34) {
        candidates.push({ i, j, score: s + rand() * 0.05 });
      }
    }
  }
  candidates.sort((a, b) => b.score - a.score);

  const capitals: CapitalSite[] = [];
  const targetCapitals = 4 + Math.floor(rand() * 4); // 4..7 natural realms
  const minSep = Math.max(12, cols * 0.16);

  for (const c of candidates) {
    if (capitals.length >= targetCapitals) break;
    if (capitals.some((cap) => Math.hypot(cap.x * cols - c.i, cap.y * rows - c.j) < minSep)) continue;
    const k = c.j * cols + c.i;
    const nearSea =
      heights[k - 1] < 0 || heights[k + 1] < 0 || heights[k - cols] < 0 || heights[k + cols] < 0 ||
      heights[k - 2] < 0 || heights[k + 2] < 0;
    const kind: CapitalSite["kind"] =
      nearSea ? "harbor" : riparian[k] > 0.12 || riverMask[k] > 0.1 ? "river" : "heartland";
    capitals.push({
      x: c.i / cols,
      y: c.j / rows,
      realmId: capitals.length + 1,
      habitability: hab[k],
      kind,
    });
  }

  // Fallback if arid/archipelago map had few high-score cells
  if (capitals.length === 0) {
    for (let tries = 0; tries < 120 && capitals.length < 3; tries++) {
      const i = Math.floor(cols * (0.12 + rand() * 0.76));
      const j = Math.floor(rows * (0.12 + rand() * 0.76));
      if (heights[j * cols + i] <= 0.01) continue;
      capitals.push({ x: i / cols, y: j / rows, realmId: capitals.length + 1, habitability: 0.3, kind: "heartland" });
    }
  }

  if (!capitals.length) {
    return { realms, capitals, tradeRoutes: [] };
  }

  // Multi-source Dijkstra terrain-cost flood (Float64Array avoids Float32 rounding loops)
  const dist = new Float64Array(count);
  dist.fill(Infinity);
  const owner = new Uint8Array(count);
  const parent = new Int32Array(count);
  parent.fill(-1);

  const heapD: number[] = [];
  const heapI: number[] = [];
  const push = (d: number, idx: number) => {
    let p = heapD.length;
    heapD.push(d);
    heapI.push(idx);
    while (p > 0) {
      const par = (p - 1) >> 1;
      if (heapD[par] <= heapD[p]) break;
      const td = heapD[par]; heapD[par] = heapD[p]; heapD[p] = td;
      const ti = heapI[par]; heapI[par] = heapI[p]; heapI[p] = ti;
      p = par;
    }
  };
  const pop = (): [number, number] => {
    const d = heapD[0];
    const idx = heapI[0];
    const ld = heapD.pop()!;
    const li = heapI.pop()!;
    if (heapD.length) {
      heapD[0] = ld;
      heapI[0] = li;
      let p = 0;
      const len = heapD.length;
      while (true) {
        const l = p * 2 + 1;
        const r = l + 1;
        let sm = p;
        if (l < len && heapD[l] < heapD[sm]) sm = l;
        if (r < len && heapD[r] < heapD[sm]) sm = r;
        if (sm === p) break;
        const td = heapD[p]; heapD[p] = heapD[sm]; heapD[sm] = td;
        const ti = heapI[p]; heapI[p] = heapI[sm]; heapI[sm] = ti;
        p = sm;
      }
    }
    return [d, idx];
  };

  for (const cap of capitals) {
    const ci = Math.max(1, Math.min(cols - 2, Math.round(cap.x * cols)));
    const cj = Math.max(1, Math.min(rows - 2, Math.round(cap.y * rows)));
    const k = cj * cols + ci;
    dist[k] = 0;
    owner[k] = cap.realmId;
    push(0, k);
  }

  const dirs = [
    [-1, 0, 1],
    [1, 0, 1],
    [0, -1, 1],
    [0, 1, 1],
    [-1, -1, 1.414],
    [1, -1, 1.414],
    [-1, 1, 1.414],
    [1, 1, 1.414],
  ];

  let popped = 0;
  const maxPops = count * 8;
  while (heapD.length && popped++ < maxPops) {
    const [d, k] = pop();
    if (d > dist[k]) continue;
    const rId = owner[k];
    const i = k % cols;
    const j = (k / cols) | 0;

    for (let n = 0; n < 8; n++) {
      const ni = i + dirs[n][0];
      const nj = j + dirs[n][1];
      if (ni < 0 || ni >= cols || nj < 0 || nj >= rows) continue;
      const nk = nj * cols + ni;
      const step = realmStepCost(heights[nk], biome[nk], riverMask[nk], ridges[nk], lakeMask[nk]) * dirs[n][2];
      const nd = d + step;

      if (nd < dist[nk]) {
        dist[nk] = nd;
        owner[nk] = rId;
        parent[nk] = k;
        push(nd, nk);
      }
    }
  }

  // Assign final land realms only (ocean stays 0)
  for (let k = 0; k < count; k++) {
    realms[k] = heights[k] >= 0 ? owner[k] : 0;
  }

  // Collect lowest-cost border crossing cells AFTER Dijkstra settles so owner[] and parent[]
  // are completely finalized and reconstructed trade corridors can never self-loop or break.
  const borderMeeting = new Map<string, { cost: number; aCell: number; bCell: number }>();
  const forwardDirs: ReadonlyArray<readonly [number, number, number]> = [
    [1, 0, 1],
    [0, 1, 1],
    [1, 1, 1.414],
    [-1, 1, 1.414],
  ];
  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      const rA = owner[k];
      if (rA <= 0 || heights[k] < 0) continue;
      const costK = realmStepCost(heights[k], biome[k], riverMask[k], ridges[k], lakeMask[k]);
      for (let dIdx = 0; dIdx < 4; dIdx++) {
        const ni = i + forwardDirs[dIdx][0];
        const nj = j + forwardDirs[dIdx][1];
        if (ni < 0 || ni >= cols || nj < 0 || nj >= rows) continue;
        const nk = nj * cols + ni;
        const rB = owner[nk];
        if (rB <= 0 || rB === rA || heights[nk] < 0) continue;
        const low = rA < rB ? rA : rB;
        const high = rA < rB ? rB : rA;
        const pairKey = `${low}:${high}`;
        const costNK = realmStepCost(heights[nk], biome[nk], riverMask[nk], ridges[nk], lakeMask[nk]);
        const totalPassCost = dist[k] + dist[nk] + 0.5 * (costK + costNK) * forwardDirs[dIdx][2];
        const prev = borderMeeting.get(pairKey);
        if (!prev || totalPassCost < prev.cost) {
          borderMeeting.set(pairKey, { cost: totalPassCost, aCell: k, bCell: nk });
        }
      }
    }
  }

  // Reconstruct natural trade corridors between adjacent capitals through their lowest-cost pass!
  const tradeRoutes: Point[][] = [];
  const sortedPairs = [...borderMeeting.values()].sort((a, b) => a.cost - b.cost).slice(0, 6);
  const traceToCapital = (startIdx: number): { pts: Point[]; root: number } => {
    const pts: Point[] = [];
    let cur = startIdx;
    let last = startIdx;
    let guard = 0;
    while (cur >= 0 && guard++ < cols + rows) {
      const x = ((cur % cols) / cols) * W;
      const y = (((cur / cols) | 0) / rows) * H;
      pts.push([x, y]);
      last = cur;
      const next = parent[cur];
      if (next < 0 || dist[next] >= dist[cur]) break;
      cur = next;
    }
    return { pts, root: last };
  };

  for (const meet of sortedPairs) {
    const traceA = traceToCapital(meet.aCell);
    const traceB = traceToCapital(meet.bCell);
    if (traceA.root === traceB.root) continue;
    const full = traceA.pts.reverse().concat(traceB.pts);
    // Downsample smoothly for clean cartographic curves
    const sampled: Point[] = [];
    const step = Math.max(2, Math.floor(full.length / 26));
    for (let idx = 0; idx < full.length; idx += step) sampled.push(full[idx]);
    if (full.length > 1 && sampled[sampled.length - 1] !== full[full.length - 1]) {
      sampled.push(full[full.length - 1]);
    }
    if (sampled.length >= 3) tradeRoutes.push(sampled);
  }

  return { realms, capitals, tradeRoutes };
}
