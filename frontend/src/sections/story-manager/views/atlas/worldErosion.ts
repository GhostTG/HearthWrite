import { random } from "./engine";

/**
 * Fast deterministic particle-based droplet hydraulic erosion.
 * Carves realistic branching valleys, ridges, alluvial fans, and drainage basins
 * directly into the [0..1] land heightfield in ~20-35ms on a 320x200 grid.
 */
export function erodeHeightfield(
  heights: Float32Array,
  cols: number,
  rows: number,
  seed: string,
  droplets = 12000,
): void {
  const rand = random(`${seed}:erosion1`);
  const inertia = 0.08;
  const sedimentCapacityFactor = 3.2;
  const minSedimentCapacity = 0.008;
  const erodeSpeed = 0.28;
  const depositSpeed = 0.26;
  const evaporateSpeed = 0.015;
  const gravity = 4.0;
  const maxSteps = 32;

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
      const gradX = (hNE - hNW) * (1 - cellOffsetY) + (hSE - hSW) * cellOffsetY;
      const gradY = (hSW - hNW) * (1 - cellOffsetX) + (hSE - hNE) * cellOffsetX;
      const height =
        hNW * (1 - cellOffsetX) * (1 - cellOffsetY) +
        hNE * cellOffsetX * (1 - cellOffsetY) +
        hSW * (1 - cellOffsetX) * cellOffsetY +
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

      const deltaH = newHeight - height;
      const capacity = Math.max(-deltaH * speed * water * sedimentCapacityFactor, minSedimentCapacity);

      if (sediment > capacity || deltaH > 0) {
        const deposit = deltaH > 0 ? Math.min(deltaH, sediment) : (sediment - capacity) * depositSpeed;
        sediment -= deposit;
        heights[idx] += deposit * (1 - cellOffsetX) * (1 - cellOffsetY);
        heights[idx + 1] += deposit * cellOffsetX * (1 - cellOffsetY);
        heights[idx + cols] += deposit * (1 - cellOffsetX) * cellOffsetY;
        heights[idx + cols + 1] += deposit * cellOffsetX * cellOffsetY;
      } else {
        const erode = Math.min((capacity - sediment) * erodeSpeed, -deltaH);
        const apply = Math.min(erode, Math.max(0, heights[idx] - 0.004));
        heights[idx] -= apply * (1 - cellOffsetX) * (1 - cellOffsetY);
        heights[idx + 1] -= apply * cellOffsetX * (1 - cellOffsetY);
        heights[idx + cols] -= apply * (1 - cellOffsetX) * cellOffsetY;
        heights[idx + cols + 1] -= apply * cellOffsetX * cellOffsetY;
        sediment += apply;
      }

      speed = Math.sqrt(Math.max(0.05, speed * speed + Math.max(0, -deltaH) * gravity));
      water *= 1 - evaporateSpeed;
      if (water < 0.02) break;
    }
  }
}

/**
 * Priority-flood depression detection: fills closed highland basins so natural
 * inland lakes pool cleanly inside mountain valleys and interior bowls.
 */
export function detectInlandLakes(
  heights: Float32Array,
  cols: number,
  rows: number,
): Float32Array {
  const count = cols * rows;
  const visited = new Uint8Array(count);
  const lakeMask = new Float32Array(count);

  // Binary min-heap storing [elevation, cellIndex]
  const heapH: number[] = [];
  const heapI: number[] = [];

  const push = (h: number, i: number) => {
    let pos = heapH.length;
    heapH.push(h);
    heapI.push(i);
    while (pos > 0) {
      const parent = (pos - 1) >> 1;
      if (heapH[parent] <= heapH[pos]) break;
      const th = heapH[parent]; heapH[parent] = heapH[pos]; heapH[pos] = th;
      const ti = heapI[parent]; heapI[parent] = heapI[pos]; heapI[pos] = ti;
      pos = parent;
    }
  };

  const pop = (): [number, number] => {
    const outH = heapH[0];
    const outI = heapI[0];
    const lastH = heapH.pop()!;
    const lastI = heapI.pop()!;
    if (heapH.length > 0) {
      heapH[0] = lastH;
      heapI[0] = lastI;
      let pos = 0;
      const n = heapH.length;
      while (true) {
        const l = pos * 2 + 1;
        const r = l + 1;
        let small = pos;
        if (l < n && heapH[l] < heapH[small]) small = l;
        if (r < n && heapH[r] < heapH[small]) small = r;
        if (small === pos) break;
        const th = heapH[pos]; heapH[pos] = heapH[small]; heapH[small] = th;
        const ti = heapI[pos]; heapI[pos] = heapI[small]; heapI[small] = ti;
        pos = small;
      }
    }
    return [outH, outI];
  };

  // Seed priority-flood from all ocean cells & map borders
  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const k = j * cols + i;
      if (heights[k] <= 0 || i === 0 || j === 0 || i === cols - 1 || j === rows - 1) {
        visited[k] = 1;
        push(heights[k], k);
      }
    }
  }

  const dirs = [-1, 1, -cols, cols];
  while (heapH.length > 0) {
    const [curH, k] = pop();
    const cx = k % cols;
    const cy = (k / cols) | 0;
    for (let d = 0; d < 4; d++) {
      const nk = k + dirs[d];
      if (d === 0 && cx === 0) continue;
      if (d === 1 && cx === cols - 1) continue;
      if (d === 2 && cy === 0) continue;
      if (d === 3 && cy === rows - 1) continue;
      if (visited[nk]) continue;
      visited[nk] = 1;
      const nh = heights[nk];
      if (nh < curH && nh > 0.03) {
        const depth = curH - nh;
        // Only register genuine deep highland basins (ignore shallow noise depressions)
        if (depth > 0.042) {
          lakeMask[nk] = Math.min(1, (depth - 0.042) / 0.09);
        }
        push(curH, nk);
      } else {
        push(nh, nk);
      }
    }
  }

  return lakeMask;
}
