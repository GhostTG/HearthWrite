import { random } from "./engine";

export const D8_DX = [-1, 0, 1, -1, 1, -1, 0, 1] as const;
export const D8_DY = [-1, -1, -1, 0, 0, 1, 1, 1] as const;
export const D8_DIST = [Math.SQRT2, 1, Math.SQRT2, 1, 1, Math.SQRT2, 1, Math.SQRT2] as const;

const EROSION_BRUSH_RADIUS = 3;
const COAST_LAND_FLOOR = 0.004;
const COAST_SEA_CEIL = -0.004;

// Precomputed 3px-radius circular weighted erosion brush (zero per-call allocation)
const EROSION_BRUSH = (() => {
  const dxList: number[] = [];
  const dyList: number[] = [];
  const wList: number[] = [];
  let weightSum = 0;
  for (let oy = -EROSION_BRUSH_RADIUS; oy <= EROSION_BRUSH_RADIUS; oy++) {
    for (let ox = -EROSION_BRUSH_RADIUS; ox <= EROSION_BRUSH_RADIUS; ox++) {
      const dist = Math.hypot(ox, oy);
      if (dist < EROSION_BRUSH_RADIUS) {
        const w = 1 - dist / EROSION_BRUSH_RADIUS;
        dxList.push(ox);
        dyList.push(oy);
        wList.push(w);
        weightSum += w;
      }
    }
  }
  const invSum = weightSum > 0 ? 1 / weightSum : 1;
  return {
    dx: Int8Array.from(dxList),
    dy: Int8Array.from(dyList),
    w: Float32Array.from(wList.map((w) => w * invSum)),
    len: dxList.length,
  };
})();

/**
 * Scales hydraulic droplet lifetime proportionally with horizontal grid resolution
 * so hi-res 960x600 maps carve full continental drainage basins instead of stub valleys.
 */
export function computeErosionMaxSteps(cols: number): number {
  return Math.max(32, Math.round(cols * 0.14));
}

function depositCornerSafe(
  heights: Float32Array,
  idx: number,
  add: number,
  inSafeInterior: boolean,
): void {
  const prev = heights[idx];
  if (prev >= 0) {
    const next = prev + add;
    heights[idx] = next > 1 ? 1 : next;
  } else if (inSafeInterior) {
    // Taper submarine alluvial deposition smoothly with water depth (no hard contour wall)
    const depthAtten = Math.max(0, 1 + prev * 6);
    const next = prev + add * depthAtten;
    heights[idx] = next > 1 ? 1 : next;
  } else {
    // Keep outer sea border strictly below sea level
    const ceil = prev < COAST_SEA_CEIL ? COAST_SEA_CEIL : prev;
    const next = prev + add;
    heights[idx] = next > ceil ? ceil : next;
  }
}

/**
 * Fast deterministic particle-based droplet hydraulic erosion.
 * Carves realistic branching valleys, ridges, alluvial fans, and drainage basins
 * directly into the [0..1] land heightfield using a precomputed 3px-radius weighted
 * erosion brush and coastline-safe clamping on every touched cell.
 */
export function erodeHeightfield(
  heights: Float32Array,
  cols: number,
  rows: number,
  seed: string,
  droplets = 12000,
): void {
  if (droplets <= 0 || cols < 4 || rows < 4) return;

  const rand = random(`${seed}:erosion1`);
  const inertia = 0.08;
  const sedimentCapacityFactor = 3.2;
  const minSedimentCapacity = 0.008;
  const erodeSpeed = 0.28;
  const depositSpeed = 0.26;
  const evaporateSpeed = 0.015;
  const gravity = 4.0;
  const maxSteps = computeErosionMaxSteps(cols);

  const { dx: brushDx, dy: brushDy, w: brushW, len: brushLen } = EROSION_BRUSH;
  const safePadX = Math.max(2, Math.floor(cols * 0.03)) + 1;
  const safePadY = Math.max(2, Math.floor(rows * 0.03)) + 1;

  for (let d = 0; d < droplets; d++) {
    let posX = 2 + rand() * (cols - 5);
    let posY = 2 + rand() * (rows - 5);
    const startIdx = Math.floor(posY) * cols + Math.floor(posX);
    if (heights[startIdx] <= 0.02) continue;

    let dirX = 0;
    let dirY = 0;
    let speed = 1;
    let water = 1;
    let sediment = 0;

    for (let step = 0; step < maxSteps; step++) {
      const nodeX = Math.floor(posX);
      const nodeY = Math.floor(posY);
      if (nodeX < 1 || nodeX >= cols - 2 || nodeY < 1 || nodeY >= rows - 2) break;

      const cellOffsetX = posX - nodeX;
      const cellOffsetY = posY - nodeY;
      const idx = nodeY * cols + nodeX;

      const hNW = heights[idx];
      const hNE = heights[idx + 1];
      const hSW = heights[idx + cols];
      const hSE = heights[idx + cols + 1];

      // Bilinear height & gradient
      const oneMinusX = 1 - cellOffsetX;
      const oneMinusY = 1 - cellOffsetY;
      const gradX = (hNE - hNW) * oneMinusY + (hSE - hSW) * cellOffsetY;
      const gradY = (hSW - hNW) * oneMinusX + (hSE - hNE) * cellOffsetX;
      const height =
        hNW * oneMinusX * oneMinusY +
        hNE * cellOffsetX * oneMinusY +
        hSW * oneMinusX * cellOffsetY +
        hSE * cellOffsetX * cellOffsetY;

      if (height <= 0) break;

      dirX = dirX * inertia - gradX * (1 - inertia);
      dirY = dirY * inertia - gradY * (1 - inertia);
      const len = Math.hypot(dirX, dirY);
      if (len < 1e-5) break;
      dirX /= len;
      dirY /= len;

      posX += dirX;
      posY += dirY;
      if (posX < 1 || posX >= cols - 2 || posY < 1 || posY >= rows - 2) break;

      const nX = Math.floor(posX);
      const nY = Math.floor(posY);
      const nOffX = posX - nX;
      const nOffY = posY - nY;
      const nIdx = nY * cols + nX;
      const newHeight =
        heights[nIdx] * (1 - nOffX) * (1 - nOffY) +
        heights[nIdx + 1] * nOffX * (1 - nOffY) +
        heights[nIdx + cols] * (1 - nOffX) * nOffY +
        heights[nIdx + cols + 1] * nOffX * nOffY;

      if (newHeight <= 0) {
        // Channelized streams entering the sea drop localized alluvial deltas at river mouths
        if (step >= 7 && sediment > 0.02) {
          const inSafeInterior =
            nodeX >= safePadX && nodeX + 1 < cols - safePadX &&
            nodeY >= safePadY && nodeY + 1 < rows - safePadY;
          const deltaDep = Math.min(sediment * 0.75, 0.09);
          depositCornerSafe(heights, idx, deltaDep * oneMinusX * oneMinusY, inSafeInterior);
          depositCornerSafe(heights, idx + 1, deltaDep * cellOffsetX * oneMinusY, inSafeInterior);
          depositCornerSafe(heights, idx + cols, deltaDep * oneMinusX * cellOffsetY, inSafeInterior);
          depositCornerSafe(heights, idx + cols + 1, deltaDep * cellOffsetX * cellOffsetY, inSafeInterior);
        }
        break;
      }

      const deltaH = newHeight - height;
      const capacity = Math.max(-deltaH * speed * water * sedimentCapacityFactor, minSedimentCapacity);

      if (sediment > capacity || deltaH > 0) {
        const deposit = deltaH > 0 ? Math.min(deltaH, sediment) : (sediment - capacity) * depositSpeed;
        sediment -= deposit;
        const inSafeInterior =
          nodeX >= safePadX && nodeX + 1 < cols - safePadX &&
          nodeY >= safePadY && nodeY + 1 < rows - safePadY;
        // Clamp all 4 bilinear deposit corners safely (preserving outer sea border & preventing pinholes)
        depositCornerSafe(heights, idx, deposit * oneMinusX * oneMinusY, inSafeInterior);
        depositCornerSafe(heights, idx + 1, deposit * cellOffsetX * oneMinusY, inSafeInterior);
        depositCornerSafe(heights, idx + cols, deposit * oneMinusX * cellOffsetY, inSafeInterior);
        depositCornerSafe(heights, idx + cols + 1, deposit * cellOffsetX * cellOffsetY, inSafeInterior);
      } else {
        const erodeAmount = Math.min((capacity - sediment) * erodeSpeed, -deltaH);
        let erodedTotal = 0;
        // Precomputed 3px-radius weighted erosion brush with strict coastline floor on every cell
        for (let b = 0; b < brushLen; b++) {
          const bx = nodeX + brushDx[b];
          const by = nodeY + brushDy[b];
          if (bx < 1 || bx >= cols - 1 || by < 1 || by >= rows - 1) continue;
          const bk = by * cols + bx;
          const prev = heights[bk];
          if (prev <= 0) continue;
          const floor = prev < COAST_LAND_FLOOR ? prev : COAST_LAND_FLOOR;
          const avail = prev - floor;
          if (avail <= 0) continue;
          const req = erodeAmount * brushW[b];
          const delta = req < avail ? req : avail;
          heights[bk] = prev - delta;
          erodedTotal += delta;
        }
        sediment += erodedTotal;
      }

      speed = Math.sqrt(Math.max(0.05, speed * speed + Math.max(0, -deltaH) * gravity));
      water *= 1 - evaporateSpeed;
      if (water < 0.02) break;
    }
  }
}

export interface UnifiedHydrology {
  filled: Float64Array;
  spillLevel: Float32Array;
  lakeMask: Float32Array;
  flowDir: Int8Array;
  flowAcc: Float32Array;
  /** For each depression/lake cell, the grid index of the basin's lowest spill-lip outlet cell (or -1). */
  lakeSpillCell: Int32Array;
}

type HydroCacheEntry = {
  cols: number;
  rows: number;
  fp: number;
  data: UnifiedHydrology;
};

const HYDRO_CACHE = new WeakMap<Float32Array, HydroCacheEntry>();

function fingerprintHeights(heights: Float32Array): number {
  const u32 = new Uint32Array(heights.buffer, heights.byteOffset, heights.length);
  let h = 2166136261 >>> 0;
  for (let i = 0; i < u32.length; i++) {
    h = Math.imul(h ^ u32[i], 16777619) >>> 0;
  }
  return h;
}

/**
 * Unified D8 Priority-Flood hydrology (Barnes 2014):
 * Computes inland lake basins, each lake's exact lowest spill-lip outlet cell,
 * depression-filled drainage surface, D8 steepest-descent flow directions, and
 * upstream flow accumulation in a single pass so lakes and rivers are 100% continuous.
 */
export function computeUnifiedHydrology(
  heights: Float32Array,
  cols: number,
  rows: number,
): UnifiedHydrology {
  const fp = fingerprintHeights(heights);
  const cached = HYDRO_CACHE.get(heights);
  if (cached && cached.cols === cols && cached.rows === rows && cached.fp === fp) {
    return cached.data;
  }

  const count = cols * rows;
  const filled = new Float64Array(count);
  const spillLevel = new Float32Array(count);
  const lakeMask = new Float32Array(count);
  const lakeSpillCell = new Int32Array(count).fill(-1);
  const visited = new Uint8Array(count);

  // Pre-sized binary min-heap of [filledElevation, cellIndex] (zero dynamic resizing)
  const heapH = new Float64Array(count);
  const heapI = new Int32Array(count);
  let heapLen = 0;

  const push = (h: number, idx: number) => {
    let pos = heapLen++;
    heapH[pos] = h;
    heapI[pos] = idx;
    while (pos > 0) {
      const parent = (pos - 1) >> 1;
      if (heapH[parent] <= heapH[pos]) break;
      const th = heapH[parent]; heapH[parent] = heapH[pos]; heapH[pos] = th;
      const ti = heapI[parent]; heapI[parent] = heapI[pos]; heapI[pos] = ti;
      pos = parent;
    }
  };

  // Seed priority-flood from all ocean cells & map borders
  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      if (heights[k] <= 0 || i === 0 || j === 0 || i === cols - 1 || j === rows - 1) {
        visited[k] = 1;
        filled[k] = heights[k];
        spillLevel[k] = heights[k];
        push(heights[k], k);
      }
    }
  }

  const eps = 1e-7;
  while (heapLen > 0) {
    const curFilled = heapH[0];
    const k = heapI[0];
    heapLen--;
    if (heapLen > 0) {
      const lastH = heapH[heapLen];
      const lastI = heapI[heapLen];
      heapH[0] = lastH;
      heapI[0] = lastI;
      let pos = 0;
      while (true) {
        const l = pos * 2 + 1;
        const r = l + 1;
        let small = pos;
        if (l < heapLen && heapH[l] < heapH[small]) small = l;
        if (r < heapLen && heapH[r] < heapH[small]) small = r;
        if (small === pos) break;
        const th = heapH[pos]; heapH[pos] = heapH[small]; heapH[small] = th;
        const ti = heapI[pos]; heapI[pos] = heapI[small]; heapI[small] = ti;
        pos = small;
      }
    }

    const cx = k % cols;
    const cy = (k / cols) | 0;
    const curSpill = spillLevel[k];
    const curSpillCell = lakeSpillCell[k];

    for (let d = 0; d < 8; d++) {
      const nx = cx + D8_DX[d];
      const ny = cy + D8_DY[d];
      if (nx < 0 || nx >= cols || ny < 0 || ny >= rows) continue;
      const nk = ny * cols + nx;
      if (visited[nk]) continue;
      visited[nk] = 1;

      const nh = heights[nk];
      const minFilled = curFilled + eps * D8_DIST[d];
      if (nh < curSpill) {
        spillLevel[nk] = curSpill;
        filled[nk] = minFilled;
        lakeSpillCell[nk] = curSpillCell >= 0 ? curSpillCell : k;
        if (nh > 0.03) {
          const depth = curSpill - nh;
          // Only register genuine deep highland basins (ignore shallow noise depressions)
          if (depth > 0.042) {
            lakeMask[nk] = Math.min(1, (depth - 0.042) / 0.09);
          }
        }
        push(minFilled, nk);
      } else {
        spillLevel[nk] = nh;
        const nf = nh > minFilled ? nh : minFilled;
        filled[nk] = nf;
        lakeSpillCell[nk] = -1;
        push(nf, nk);
      }
    }
  }

  // Compute D8 steepest-descent flow direction on the depression-filled surface
  const flowDir = new Int8Array(count).fill(-1);
  const inDegree = new Uint8Array(count);

  for (let j = 1; j < rows - 1; j++) {
    for (let i = 1; i < cols - 1; i++) {
      const k = j * cols + i;
      if (heights[k] <= 0) continue;
      const h0 = filled[k];
      let bestDir = -1;
      let bestSlope = 0;
      for (let d = 0; d < 8; d++) {
        const nk = (j + D8_DY[d]) * cols + (i + D8_DX[d]);
        const slope = (h0 - filled[nk]) / D8_DIST[d];
        if (slope > bestSlope) {
          bestSlope = slope;
          bestDir = d;
        }
      }
      flowDir[k] = bestDir;
      if (bestDir >= 0) {
        const target = (j + D8_DY[bestDir]) * cols + (i + D8_DX[bestDir]);
        inDegree[target]++;
      }
    }
  }

  // Topological sort (Kahn's algorithm) to accumulate upstream watershed area in O(N)
  const flowAcc = new Float32Array(count);
  const queue = new Int32Array(count);
  let head = 0;
  let tail = 0;

  for (let k = 0; k < count; k++) {
    if (heights[k] > 0) {
      flowAcc[k] = 1;
      if (inDegree[k] === 0) queue[tail++] = k;
    }
  }

  while (head < tail) {
    const k = queue[head++];
    const dir = flowDir[k];
    if (dir < 0) continue;
    const cx = k % cols;
    const cy = (k / cols) | 0;
    const nk = (cy + D8_DY[dir]) * cols + (cx + D8_DX[dir]);
    flowAcc[nk] += flowAcc[k];
    if (inDegree[nk] > 0) {
      inDegree[nk]--;
      if (inDegree[nk] === 0 && heights[nk] > 0) {
        queue[tail++] = nk;
      }
    }
  }

  const data: UnifiedHydrology = {
    filled,
    spillLevel,
    lakeMask,
    flowDir,
    flowAcc,
    lakeSpillCell,
  };
  HYDRO_CACHE.set(heights, { cols, rows, fp, data });
  return data;
}

/**
 * Priority-flood depression detection: fills closed highland basins so natural
 * inland lakes pool cleanly inside mountain valleys and interior bowls, sharing
 * the unified hydrology graph with river generation.
 */
export function detectInlandLakes(
  heights: Float32Array,
  cols: number,
  rows: number,
): Float32Array {
  return computeUnifiedHydrology(heights, cols, rows).lakeMask;
}
