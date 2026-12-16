import { random, type Point } from "./engine";
import type { WorldStyle } from "./presets";
import { blur2D } from "./worldClimate";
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
  const INF = CHAMFER_INF;
  const rivers: RiverPath[] = [];
  const riverRand = random(`${seed}:${style}:hydro3`);
  const idxOf = (px: number, py: number) =>
    Math.min(rows - 1, Math.max(0, Math.floor((py * rows) / H))) * cols +
    Math.min(cols - 1, Math.max(0, Math.floor((px * cols) / W)));

  // Compute land-to-sea Chamfer distance so rivers always find a natural watershed path to the coast
  const landDist = new Float32Array(count);
  for (let k = 0; k < count; k++) landDist[k] = heights[k] < 0 ? 0 : INF;
  for (let j = 1; j < rows - 1; j++) {
    for (let i = 1; i < cols - 1; i++) {
      const k = j * cols + i;
      if (landDist[k] === 0) continue;
      landDist[k] = Math.min(landDist[k], landDist[k - 1] + 1, landDist[k - cols] + 1, landDist[k - cols - 1] + 1.41);
    }
  }
  for (let j = rows - 2; j >= 1; j--) {
    for (let i = cols - 2; i >= 1; i--) {
      const k = j * cols + i;
      if (landDist[k] === 0) continue;
      landDist[k] = Math.min(landDist[k], landDist[k + 1] + 1, landDist[k + cols] + 1, landDist[k + cols + 1] + 1.41);
    }
  }
  const potential = new Float32Array(count);
  for (let k = 0; k < count; k++) {
    potential[k] = heights[k] < 0 ? -0.5 : heights[k] * 0.55 + Math.min(1, landDist[k] / (cols * 0.28)) * 0.85;
  }
  const flowElev = blur2D(potential, cols, rows, Math.max(3, Math.round(cols / 120)));

  for (let r = 0; r < 110 && rivers.length < 18; r++) {
    let cx = W * (0.08 + riverRand() * 0.84);
    let cy = H * (0.08 + riverRand() * 0.84);
    const startK = idxOf(cx, cy);
    if (heights[startK] < 0.30 || landDist[startK] < cols * 0.04) continue;
    if (rivers.some((rv) => Math.hypot(rv.points[0][0] - cx, rv.points[0][1] - cy) < 38)) continue;

    const pts: Point[] = [[cx, cy]];
    let vx = 0;
    let vy = 0;
    let reachedSea = false;
    const stepPx = 5.5;

    for (let step = 0; step < 145; step++) {
      const k = idxOf(cx, cy);
      if (heights[k] < 0) {
        reachedSea = true;
        break;
      }
      const col = k % cols;
      const row = (k / cols) | 0;
      if (col <= 3 || col >= cols - 4 || row <= 3 || row >= rows - 4) break;

      const gx = flowElev[k + 3] - flowElev[k - 3];
      const gy = flowElev[k + cols * 3] - flowElev[k - cols * 3];
      const glen = Math.hypot(gx, gy) || 1;
      const dx = -gx / glen;
      const dy = -gy / glen;
      const meander = Math.sin(step * 0.42 + r * 2.3) * 0.3;
      vx = vx * 0.52 + (dx - dy * meander) * 0.48;
      vy = vy * 0.52 + (dy + dx * meander) * 0.48;
      const vlen = Math.hypot(vx, vy) || 1;
      cx += (vx / vlen) * stepPx;
      cy += (vy / vlen) * stepPx;
      if (cx < 4 || cx > W - 4 || cy < 4 || cy > H - 4) break;
      pts.push([cx, cy]);
    }

    if (reachedSea && pts.length >= 8) {
      const sub = pts.filter((_, idx) => idx === 0 || idx === pts.length - 1 || idx % 2 === 0);
      rivers.push({ points: sub, strength: Math.min(1, pts.length / 42) });
    }
  }

  // Add branching tributary creeks that join main river trunks for authentic dendritic watersheds
  const mainCount = rivers.length;
  for (let t = 0; t < 80 && rivers.length < mainCount + 16; t++) {
    let cx = W * (0.1 + riverRand() * 0.8);
    let cy = H * (0.1 + riverRand() * 0.8);
    const startK = idxOf(cx, cy);
    if (heights[startK] < 0.20 || landDist[startK] < cols * 0.035) continue;
    if (rivers.some((rv) => Math.hypot(rv.points[0][0] - cx, rv.points[0][1] - cy) < 26)) continue;

    const pts: Point[] = [[cx, cy]];
    let vx = 0;
    let vy = 0;
    let joined = false;
    const stepPx = 5.5;

    for (let step = 0; step < 65; step++) {
      const k = idxOf(cx, cy);
      if (heights[k] < 0) break;
      const col = k % cols;
      const row = (k / cols) | 0;
      if (col <= 3 || col >= cols - 4 || row <= 3 || row >= rows - 4) break;

      // Check if we reached an existing main river channel
      if (step >= 5) {
        let hitPt: Point | null = null;
        for (let m = 0; m < mainCount && !hitPt; m++) {
          const mPts = rivers[m].points;
          for (let p = 1; p < mPts.length - 1; p++) {
            if (Math.hypot(mPts[p][0] - cx, mPts[p][1] - cy) < 9.5) {
              hitPt = mPts[p];
              break;
            }
          }
        }
        if (hitPt) {
          pts.push(hitPt);
          joined = true;
          break;
        }
      }

      const gx = flowElev[k + 3] - flowElev[k - 3];
      const gy = flowElev[k + cols * 3] - flowElev[k - cols * 3];
      const glen = Math.hypot(gx, gy) || 1;
      const dx = -gx / glen;
      const dy = -gy / glen;
      const meander = Math.sin(step * 0.48 + t * 1.7) * 0.26;
      vx = vx * 0.5 + (dx - dy * meander) * 0.5;
      vy = vy * 0.5 + (dy + dx * meander) * 0.5;
      const vlen = Math.hypot(vx, vy) || 1;
      cx += (vx / vlen) * stepPx;
      cy += (vy / vlen) * stepPx;
      if (cx < 4 || cx > W - 4 || cy < 4 || cy > H - 4) break;
      pts.push([cx, cy]);
    }

    if (joined && pts.length >= 6) {
      const sub = pts.filter((_, idx) => idx === 0 || idx === pts.length - 1 || idx % 2 === 0);
      rivers.push({ points: sub, strength: 0.34 });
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
        const waterRad = (0.36 + Math.pow(t, 1.45) * (0.85 + rv.strength * 0.82)) * scaleX;
        const valleyRad = waterRad * 4.2 + 2.4 * scaleX;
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
              const v = Math.pow(1 - d / valleyRad, 1.6);
              if (v > riparian[k]) riparian[k] = v;
            }
          }
        }
      }
    }
  }
  return { riverMask, riparian };
}
