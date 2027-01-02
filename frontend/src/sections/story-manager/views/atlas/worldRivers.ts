import { random, type Point } from "./engine";
import type { WorldStyle } from "./presets";
import { computeUnifiedHydrology, D8_DX, D8_DY } from "./worldErosion";
import type { RiverPath } from "./worldSimTypes";

export const CHAMFER_INF = 9999;

export function buildRivers(
  seed: string,
  style: WorldStyle,
  cols: number,
  rows: number,
  W: number,
  H: number,
  heights: Float32Array,
  count: number,
): RiverPath[] {
  const rivers: RiverPath[] = [];
  const riverRand = random(`${seed}:${style}:hydro-d8-v4`);
  const { flowDir, flowAcc, lakeMask, lakeSpillCell } = computeUnifiedHydrology(heights, cols, rows);

  // Find upland headwater candidates that drain large real watersheds into the sea
  const scaleX = W / cols;
  const scaleY = H / rows;
  const minBasinAcc = Math.max(24, Math.round(count * 0.0014));

  // Collect coastal river mouths (cells adjacent to ocean with highest upstream drainage area)
  const mouths: Array<{ k: number; acc: number }> = [];
  for (let j = 2; j < rows - 2; j++) {
    for (let i = 2; i < cols - 2; i++) {
      const k = j * cols + i;
      if (heights[k] <= 0 || flowAcc[k] < minBasinAcc) continue;
      const d = flowDir[k];
      if (d < 0) continue;
      const nk = (j + D8_DY[d]) * cols + (i + D8_DX[d]);
      if (heights[nk] <= 0) {
        mouths.push({ k, acc: flowAcc[k] });
      }
    }
  }
  mouths.sort((a, b) => b.acc - a.acc);

  const claimed = new Uint8Array(count);
  const maxMainRivers = style === "archipelago" ? 8 : 14;

  // Trace upstream from a cell along maximum-accumulation parent cells
  const traceUpstream = (startK: number, maxSteps: number, allowJoinClaimed: boolean): number[] => {
    const chain: number[] = [startK];
    let cur = startK;
    for (let step = 0; step < maxSteps; step++) {
      const cx = cur % cols;
      const cy = (cur / cols) | 0;
      let bestParent = -1;
      let bestAcc = 0;
      for (let d = 0; d < 8; d++) {
        const nx = cx + D8_DX[d];
        const ny = cy + D8_DY[d];
        if (nx <= 1 || nx >= cols - 2 || ny <= 1 || ny >= rows - 2) continue;
        const nk = ny * cols + nx;
        const nd = flowDir[nk];
        if (nd < 0) continue;
        const tx = nx + D8_DX[nd];
        const ty = ny + D8_DY[nd];
        if (tx === cx && ty === cy) {
          if (!allowJoinClaimed && claimed[nk]) continue;
          if (flowAcc[nk] > bestAcc) {
            bestAcc = flowAcc[nk];
            bestParent = nk;
          }
        }
      }
      if (bestParent < 0 || bestAcc < 4) break;
      chain.push(bestParent);
      cur = bestParent;
      if (heights[cur] > 0.72 && chain.length > 10) break;
    }
    return chain;
  };

  // Trace strictly downhill along flowDir until reaching ocean or joining an existing river trunk
  const traceDownstream = (startK: number, maxSteps: number): number[] => {
    const chain: number[] = [startK];
    let cur = startK;
    for (let step = 0; step < maxSteps; step++) {
      const d = flowDir[cur];
      if (d < 0) break;
      const cx = cur % cols;
      const cy = (cur / cols) | 0;
      const nx = cx + D8_DX[d];
      const ny = cy + D8_DY[d];
      if (nx < 0 || nx >= cols || ny < 0 || ny >= rows) break;
      const nk = ny * cols + nx;
      chain.push(nk);
      if (heights[nk] <= 0 || claimed[nk]) break;
      cur = nk;
    }
    return chain;
  };

  const toRiverPath = (chainDownhill: number[], maxAcc: number, isTributary: boolean): RiverPath | null => {
    if (chainDownhill.length < 7) return null;
    const rawPts: Point[] = [];
    for (let idx = 0; idx < chainDownhill.length; idx++) {
      const k = chainDownhill[idx];
      const gx = (k % cols) + 0.5;
      const gy = ((k / cols) | 0) + 0.5;
      // Subtle organic sub-pixel jitter so grid steps smooth into natural meanders
      const jitterX = (idx === 0 || idx === chainDownhill.length - 1) ? 0 : (riverRand() - 0.5) * scaleX * 0.45;
      const jitterY = (idx === 0 || idx === chainDownhill.length - 1) ? 0 : (riverRand() - 0.5) * scaleY * 0.45;
      rawPts.push([gx * scaleX + jitterX, gy * scaleY + jitterY]);
    }
    // Decimate slightly for smooth Catmull-Rom splines
    const step = Math.max(2, Math.round(cols / 140));
    const sub: Point[] = [];
    for (let i = 0; i < rawPts.length; i++) {
      if (i === 0 || i === rawPts.length - 1 || i % step === 0) sub.push(rawPts[i]);
    }
    const logStrength = Math.min(1, Math.log10(Math.max(10, maxAcc)) / 3.2);
    return {
      points: sub,
      strength: isTributary ? Math.min(0.45, logStrength * 0.55) : Math.max(0.32, logStrength),
    };
  };

  const mouthCoords: Point[] = [];
  const mainChains: number[][] = [];

  for (const m of mouths) {
    if (rivers.length >= maxMainRivers) break;
    const mx = ((m.k % cols) + 0.5) * scaleX;
    const my = (((m.k / cols) | 0) + 0.5) * scaleY;
    if (mouthCoords.some(([ox, oy]) => Math.hypot(ox - mx, oy - my) < 34)) continue;

    const up = traceUpstream(m.k, Math.round(cols * 0.9), false);
    if (up.length < 10) continue;

    // Reverse to go strictly headwaters -> mouth (downhill!)
    const downhill = up.reverse();
    // Append the ocean exit cell so river connects cleanly to sea
    const lastK = downhill[downhill.length - 1];
    const ld = flowDir[lastK];
    if (ld >= 0) {
      const exitK = (((lastK / cols) | 0) + D8_DY[ld]) * cols + ((lastK % cols) + D8_DX[ld]);
      downhill.push(exitK);
    }

    const rp = toRiverPath(downhill, m.acc, false);
    if (!rp) continue;

    for (const k of downhill) claimed[k] = 1;
    mouthCoords.push([mx, my]);
    mainChains.push(downhill);
    rivers.push(rp);
  }

  // Ensure significant inland lakes discharge cleanly from their lowest spill lip to the sea
  // (or into an existing main river trunk) and connect upstream into their primary feeder stream
  const lakeAreaBySpill = new Map<number, number>();
  for (let k = 0; k < count; k++) {
    if (lakeMask[k] > 0.08) {
      const sp = lakeSpillCell[k];
      if (sp >= 0 && heights[sp] > 0) {
        lakeAreaBySpill.set(sp, (lakeAreaBySpill.get(sp) ?? 0) + 1);
      }
    }
  }
  const lakeOutlets = [...lakeAreaBySpill.entries()]
    .filter(([, area]) => area >= 6)
    .sort((a, b) => b[1] - a[1]);

  let lakeRiverCount = 0;
  const maxLakeRivers = 4;
  for (const [spillK] of lakeOutlets) {
    if (lakeRiverCount >= maxLakeRivers) break;
    if (claimed[spillK]) continue;
    const down = traceDownstream(spillK, Math.round(cols * 0.9));
    if (down.length < 4) continue;
    const endK = down[down.length - 1];
    if (heights[endK] > 0 && !claimed[endK]) continue;
    const up = traceUpstream(spillK, Math.round(cols * 0.55), false);
    const downhill = up.reverse().concat(down.slice(1));
    if (downhill.length < 7) continue;
    const rp = toRiverPath(downhill, Math.max(flowAcc[spillK], minBasinAcc * 0.6), false);
    if (!rp) continue;
    for (const k of downhill) claimed[k] = 1;
    mainChains.push(downhill);
    rivers.push(rp);
    lakeRiverCount++;
  }

  // Extract genuine dendritic tributaries joining the main trunks at real confluence cells
  let tribCount = 0;
  const maxTribs = 12;
  for (const trunk of mainChains) {
    if (tribCount >= maxTribs) break;
    const step = Math.max(3, Math.floor(trunk.length / 6));
    for (let idx = step; idx < trunk.length - step && tribCount < maxTribs; idx += step) {
      const joinK = trunk[idx];
      const cx = joinK % cols;
      const cy = (joinK / cols) | 0;
      // Find the largest unclaimed feeder flowing directly into joinK
      let bestFeeder = -1;
      let bestAcc = Math.max(10, Math.round(minBasinAcc * 0.35));
      for (let d = 0; d < 8; d++) {
        const nx = cx + D8_DX[d];
        const ny = cy + D8_DY[d];
        if (nx <= 1 || nx >= cols - 2 || ny <= 1 || ny >= rows - 2) continue;
        const nk = ny * cols + nx;
        if (claimed[nk]) continue;
        const nd = flowDir[nk];
        if (nd < 0) continue;
        if (nx + D8_DX[nd] === cx && ny + D8_DY[nd] === cy && flowAcc[nk] > bestAcc) {
          bestAcc = flowAcc[nk];
          bestFeeder = nk;
        }
      }
      if (bestFeeder < 0) continue;
      const up = traceUpstream(bestFeeder, Math.round(cols * 0.4), false);
      if (up.length < 7) continue;
      const downhill = up.reverse();
      downhill.push(joinK);
      const rp = toRiverPath(downhill, bestAcc, true);
      if (!rp) continue;
      for (const k of downhill) claimed[k] = 1;
      rivers.push(rp);
      tribCount++;
    }
  }

  return rivers;
}

export function rasterizeRivers(
  rivers: RiverPath[],
  cols: number,
  rows: number,
  W: number,
  H: number,
  heights: Float32Array,
  count: number,
): { riverMask: Float32Array; riparian: Float32Array } {
  const riverMask = new Float32Array(count);
  const riparian = new Float32Array(count);
  const scaleX = cols / W;
  const scaleY = rows / H;

  for (const rv of rivers) {
    const pts = rv.points;
    const totalSegs = pts.length - 1;
    for (let s = 0; s < totalSegs; s++) {
      const p0 = pts[Math.max(0, s - 1)];
      const p1 = pts[s];
      const p2 = pts[s + 1];
      const p3 = pts[Math.min(totalSegs, s + 2)];
      const samplesPerSeg = 10;
      for (let m = 0; m <= samplesPerSeg; m++) {
        const u = m / samplesPerSeg;
        const t = (s + u) / totalSegs;
        // Catmull-Rom point
        const u2 = u * u;
        const u3 = u2 * u;
        const rx = 0.5 * ((2 * p1[0]) + (-p0[0] + p2[0]) * u + (2 * p0[0] - 5 * p1[0] + 4 * p2[0] - p3[0]) * u2 + (-p0[0] + 3 * p1[0] - 3 * p2[0] + p3[0]) * u3);
        const ry = 0.5 * ((2 * p1[1]) + (-p0[1] + p2[1]) * u + (2 * p0[1] - 5 * p1[1] + 4 * p2[1] - p3[1]) * u2 + (-p0[1] + 3 * p1[1] - 3 * p2[1] + p3[1]) * u3);
        const gx = rx * scaleX;
        const gy = ry * scaleY;
        const waterRad = (0.34 + Math.pow(t, 1.4) * (0.88 + rv.strength * 0.92)) * scaleX;
        const valleyRad = waterRad * 3.1 + 1.8 * scaleX;
        const rCeil = Math.ceil(valleyRad);
        const cx0 = Math.max(0, Math.floor(gx - rCeil));
        const cx1 = Math.min(cols - 1, Math.ceil(gx + rCeil));
        const cy0 = Math.max(0, Math.floor(gy - rCeil));
        const cy1 = Math.min(rows - 1, Math.ceil(gy + rCeil));
        for (let py = cy0; py <= cy1; py++) {
          for (let px = cx0; px <= cx1; px++) {
            const k = py * cols + px;
            if (heights[k] < 0) continue;
            const d = Math.hypot(px - gx, py - gy);
            if (d < waterRad + 0.9) {
              const w = Math.max(0, Math.min(1, (waterRad + 0.9 - d) / 1.15));
              if (w > riverMask[k]) riverMask[k] = w;
            }
            if (d < valleyRad) {
              const v = Math.pow(1 - d / valleyRad, 1.9) * (0.24 + rv.strength * 0.34);
              if (v > riparian[k]) riparian[k] = v;
            }
          }
        }
      }
    }
  }
  return { riverMask, riparian };
}
