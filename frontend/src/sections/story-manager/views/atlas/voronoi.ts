import type { Point } from "./engine";

export type Polygon = Point[];

/** Clip a convex polygon against half-plane (p - origin) · normal <= 0. */
export function clipHalfPlane(poly: Polygon, ox: number, oy: number, nx: number, ny: number): Polygon {
  if (poly.length < 3) return [];
  const out: Polygon = [];
  const evalPt = (p: Point) => (p[0] - ox) * nx + (p[1] - oy) * ny;
  let prev = poly[poly.length - 1];
  let prevD = evalPt(prev);
  for (let i = 0; i < poly.length; i++) {
    const curr = poly[i];
    const currD = evalPt(curr);
    if (currD <= 0) {
      if (prevD > 0) {
        const t = prevD / (prevD - currD);
        out.push([prev[0] + (curr[0] - prev[0]) * t, prev[1] + (curr[1] - prev[1]) * t]);
      }
      out.push(curr);
    } else if (prevD <= 0) {
      const t = prevD / (prevD - currD);
      out.push([prev[0] + (curr[0] - prev[0]) * t, prev[1] + (curr[1] - prev[1]) * t]);
    }
    prev = curr;
    prevD = currD;
  }
  return out;
}

export function polygonCentroid(poly: Polygon): Point {
  let area = 0;
  let cx = 0;
  let cy = 0;
  const n = poly.length;
  for (let i = 0; i < n; i++) {
    const [x0, y0] = poly[i];
    const [x1, y1] = poly[(i + 1) % n];
    const cross = x0 * y1 - x1 * y0;
    area += cross;
    cx += (x0 + x1) * cross;
    cy += (y0 + y1) * cross;
  }
  if (Math.abs(area) < 1e-4) {
    const sx = poly.reduce((s, p) => s + p[0], 0) / Math.max(1, n);
    const sy = poly.reduce((s, p) => s + p[1], 0) / Math.max(1, n);
    return [sx, sy];
  }
  return [cx / (3 * area), cy / (3 * area)];
}

export function polygonArea(poly: Polygon): number {
  let area = 0;
  for (let i = 0; i < poly.length; i++) {
    const [x0, y0] = poly[i];
    const [x1, y1] = poly[(i + 1) % poly.length];
    area += x0 * y1 - x1 * y0;
  }
  return Math.abs(area) * 0.5;
}

/** Compute exact clipped Voronoi cells inside [x0, y0, x1, y1] with optional Lloyd relaxation. */
export function computeVoronoi(
  seeds: Point[],
  x0: number,
  y0: number,
  x1: number,
  y1: number,
  relaxPasses = 1,
): { sites: Point[]; cells: Polygon[] } {
  let sites = seeds.map((s) => [s[0], s[1]] as Point);
  const box: Polygon = [[x0, y0], [x1, y0], [x1, y1], [x0, y1]];

  const buildCells = (pts: Point[]) => {
    const cells: Polygon[] = [];
    for (let i = 0; i < pts.length; i++) {
      const [ax, ay] = pts[i];
      // Sort neighbors by squared distance so we clip tightly early
      let poly = box;
      for (let j = 0; j < pts.length; j++) {
        if (i === j) continue;
        const [bx, by] = pts[j];
        const mx = (ax + bx) * 0.5;
        const my = (ay + by) * 0.5;
        poly = clipHalfPlane(poly, mx, my, bx - ax, by - ay);
        if (poly.length < 3) break;
      }
      cells.push(poly);
    }
    return cells;
  };

  let cells = buildCells(sites);
  for (let pass = 0; pass < relaxPasses; pass++) {
    sites = cells.map((cell, i) => (cell.length >= 3 ? polygonCentroid(cell) : sites[i]));
    cells = buildCells(sites);
  }
  return { sites, cells };
}

/** Uniformly inset a convex polygon by `amount` pixels along inward edge normals. */
export function insetPolygon(poly: Polygon, amount: number): Polygon {
  if (poly.length < 3) return [];
  // Ensure CCW winding
  let signed = 0;
  for (let i = 0; i < poly.length; i++) {
    const [x0, y0] = poly[i];
    const [x1, y1] = poly[(i + 1) % poly.length];
    signed += x0 * y1 - x1 * y0;
  }
  const ordered = signed < 0 ? [...poly].reverse() : poly;
  let clipped = ordered;
  for (let i = 0; i < ordered.length; i++) {
    const [x0, y0] = ordered[i];
    const [x1, y1] = ordered[(i + 1) % ordered.length];
    const dx = x1 - x0;
    const dy = y1 - y0;
    const len = Math.hypot(dx, dy);
    if (len < 1e-3) continue;
    // Outward normal for CCW polygon is (dy/len, -dx/len); shift edge inward by amount
    const ox = dy / len;
    const oy = -dx / len;
    clipped = clipHalfPlane(clipped, x0 - ox * amount, y0 - oy * amount, ox, oy);
    if (clipped.length < 3) return [];
  }
  return clipped;
}

/**
 * Recursively split an irregular convex ward polygon into straight-edged
 * architectural building footprints (Watabou MFCG polygon-bisection technique).
 */
export function subdivideBuildingLots(
  poly: Polygon,
  rand: () => number,
  minArea: number,
  alleyGap: number,
  depth = 0,
): Polygon[] {
  if (poly.length < 3) return [];
  const area = polygonArea(poly);
  if (area < minArea || depth >= 5) return [poly];

  // Find longest edge to bisect perpendicularly for clean rectilinear street-facing lots
  let bestIdx = 0;
  let bestLen = 0;
  for (let i = 0; i < poly.length; i++) {
    const a = poly[i];
    const b = poly[(i + 1) % poly.length];
    const d = Math.hypot(b[0] - a[0], b[1] - a[1]);
    if (d > bestLen) {
      bestLen = d;
      bestIdx = i;
    }
  }
  if (bestLen < 12) return [poly];

  const a = poly[bestIdx];
  const b = poly[(bestIdx + 1) % poly.length];
  const t = 0.36 + rand() * 0.28;
  const mx = a[0] + (b[0] - a[0]) * t;
  const my = a[1] + (b[1] - a[1]) * t;
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const len = Math.hypot(dx, dy) || 1;
  // Normal along the longest edge (so split line is perpendicular to the longest edge!)
  const nx = dx / len;
  const ny = dy / len;

  const halfGap = alleyGap * 0.5;
  const left = clipHalfPlane(poly, mx - nx * halfGap, my - ny * halfGap, nx, ny);
  const right = clipHalfPlane(poly, mx + nx * halfGap, my + ny * halfGap, -nx, -ny);

  const out: Polygon[] = [];
  if (left.length >= 3 && polygonArea(left) > minArea * 0.45) {
    out.push(...subdivideBuildingLots(left, rand, minArea, alleyGap, depth + 1));
  }
  if (right.length >= 3 && polygonArea(right) > minArea * 0.45) {
    out.push(...subdivideBuildingLots(right, rand, minArea, alleyGap, depth + 1));
  }
  return out.length ? out : [poly];
}
