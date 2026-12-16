import { H, random, W } from "./engine";
import type { CitySimulation, WardRole } from "./citySim";
import type { FloorplanLayout, FloorRoom } from "./floorplanSim";
import { polygonCentroid, type Polygon } from "./voronoi";

export type MeshBuffer = {
  /** Interleaved float32: [px, py, pz, nx, ny, nz, r, g, b, matId] per vertex (stride = 10 floats) */
  data: Float32Array;
  vertexCount: number;
};

/** Material IDs for procedural WebGL2 architectural detail:
 * 0 = smooth / wood / furniture
 * 1 = stone masonry (walls, keeps, cathedrals, battlements)
 * 2 = timber-framed plaster with warm architectural windows
 * 3 = pitched tile / slate roof shingles
 * 4 = foliage / cloth / emissive accent
 */
export const MAT_WOOD = 0;
export const MAT_STONE = 1;
export const MAT_PLASTER_WIN = 2;
export const MAT_ROOF = 3;
export const MAT_ACCENT = 4;
export const MAT_EMISSIVE = 5;

export type GridMesh = {
  /** Interleaved float32: [u, v] per vertex */
  uvs: Float32Array;
  indices: Uint32Array;
  indexCount: number;
};

/**
 * Multi-pass separable smoothing for 3D terrain displacement so raw high-frequency
 * erosion/ridge noise becomes majestic, natural, unwarped 3D relief with gentle
 * coastal rises and smooth mountain slopes (zero vertical needles or cliff-warping).
 */
export function smoothTerrainHeights(heights: Float32Array, cols: number, rows: number, passes = 5): Float32Array {
  const src = new Float32Array(heights.length);
  // Clamp & soften raw heights while keeping water strictly <= 0
  for (let i = 0; i < heights.length; i++) {
    const h = heights[i];
    src[i] = h <= 0 ? Math.max(-0.25, h) : Math.min(1.0, h);
  }
  const tmp = new Float32Array(heights.length);

  for (let p = 0; p < passes; p++) {
    // Horizontal pass (5-tap Gaussian [1, 4, 6, 4, 1] / 16)
    for (let r = 0; r < rows; r++) {
      const rowOff = r * cols;
      for (let c = 0; c < cols; c++) {
        const c0 = Math.max(0, c - 2);
        const c1 = Math.max(0, c - 1);
        const c3 = Math.min(cols - 1, c + 1);
        const c4 = Math.min(cols - 1, c + 2);
        tmp[rowOff + c] =
          (src[rowOff + c0] + src[rowOff + c1] * 4 + src[rowOff + c] * 6 + src[rowOff + c3] * 4 + src[rowOff + c4]) / 16;
      }
    }
    // Vertical pass
    for (let r = 0; r < rows; r++) {
      const r0 = Math.max(0, r - 2) * cols;
      const r1 = Math.max(0, r - 1) * cols;
      const r2 = r * cols;
      const r3 = Math.min(rows - 1, r + 1) * cols;
      const r4 = Math.min(rows - 1, r + 2) * cols;
      for (let c = 0; c < cols; c++) {
        const v = (tmp[r0 + c] + tmp[r1 + c] * 4 + tmp[r2 + c] * 6 + tmp[r3 + c] * 4 + tmp[r4 + c]) / 16;
        // Keep original ocean pixels flat at sea level so coastlines stay razor-sharp
        src[r2 + c] = heights[r2 + c] <= 0 ? Math.min(0, v) : Math.max(0.003, v);
      }
    }
  }
  return src;
}

/** Build a dense UV grid for GPU heightfield displacement (world terrain). */
export function buildWorldGridMesh(cols = 240, rows = 150): GridMesh {
  const uvs = new Float32Array(cols * rows * 2);
  let ptr = 0;
  for (let j = 0; j < rows; j++) {
    const v = j / (rows - 1);
    for (let i = 0; i < cols; i++) {
      uvs[ptr++] = i / (cols - 1);
      uvs[ptr++] = v;
    }
  }
  const quadCount = (cols - 1) * (rows - 1);
  const indices = new Uint32Array(quadCount * 6);
  let idx = 0;
  for (let j = 0; j < rows - 1; j++) {
    for (let i = 0; i < cols - 1; i++) {
      const a = j * cols + i;
      const b = a + 1;
      const c = a + cols;
      const d = c + 1;
      indices[idx++] = a;
      indices[idx++] = c;
      indices[idx++] = b;
      indices[idx++] = b;
      indices[idx++] = c;
      indices[idx++] = d;
    }
  }
  return { uvs, indices, indexCount: indices.length };
}

/** Convert 2D Atlas canvas coordinates [0..W, 0..H] to 3D world space [-1..1, y, -0.625..0.625]. */
function toWorldXZ(px: number, py: number): [number, number] {
  return [(px / W - 0.5) * 2.0, (py / H - 0.5) * 1.25];
}

function scaleW(px: number): number {
  return (px / W) * 2.0;
}

function scaleH(py: number): number {
  return (py / H) * 1.25;
}

type RGB3 = [number, number, number];

class MeshBuilder {
  private verts: number[] = [];

  tri(a: [number, number, number], b: [number, number, number], c: [number, number, number], col: RGB3, mat = MAT_WOOD) {
    const ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2];
    const vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
    let nx = uy * vz - uz * vy;
    let ny = uz * vx - ux * vz;
    let nz = ux * vy - uy * vx;
    const len = Math.hypot(nx, ny, nz) || 1;
    nx /= len; ny /= len; nz /= len;
    this.verts.push(
      a[0], a[1], a[2], nx, ny, nz, col[0], col[1], col[2], mat,
      b[0], b[1], b[2], nx, ny, nz, col[0], col[1], col[2], mat,
      c[0], c[1], c[2], nx, ny, nz, col[0], col[1], col[2], mat,
    );
  }

  quad(
    a: [number, number, number],
    b: [number, number, number],
    c: [number, number, number],
    d: [number, number, number],
    col: RGB3,
    mat = MAT_WOOD,
  ) {
    this.tri(a, b, c, col, mat);
    this.tri(a, c, d, col, mat);
  }

  box(
    cx: number, cz: number, y0: number,
    hw: number, hd: number, height: number,
    angle: number,
    wallCol: RGB3,
    roofCol: RGB3,
    pitched = false,
    wallMat = MAT_WOOD,
    roofMat = MAT_WOOD,
    overhang = 0,
  ) {
    const ca = Math.cos(angle);
    const sa = Math.sin(angle);
    const pt = (lx: number, ly: number, lz: number): [number, number, number] => [
      cx + lx * ca - lz * sa,
      ly,
      cz + lx * sa + lz * ca,
    ];
    const y1 = y0 + height;
    const b0 = pt(-hw, y0, -hd);
    const b1 = pt(hw, y0, -hd);
    const b2 = pt(hw, y0, hd);
    const b3 = pt(-hw, y0, hd);
    const t0 = pt(-hw, y1, -hd);
    const t1 = pt(hw, y1, -hd);
    const t2 = pt(hw, y1, hd);
    const t3 = pt(-hw, y1, hd);

    this.quad(b0, b1, t1, t0, wallCol, wallMat);
    this.quad(b1, b2, t2, t1, wallCol, wallMat);
    this.quad(b2, b3, t3, t2, wallCol, wallMat);
    this.quad(b3, b0, t0, t3, wallCol, wallMat);

    if (pitched) {
      const ehw = hw + overhang;
      const ehd = hd + overhang;
      const ridgeH = y1 + Math.min(hw, hd) * 0.92;
      const e0 = pt(-ehw, y1 - overhang * 0.25, -ehd);
      const e1 = pt(ehw, y1 - overhang * 0.25, -ehd);
      const e2 = pt(ehw, y1 - overhang * 0.25, ehd);
      const e3 = pt(-ehw, y1 - overhang * 0.25, ehd);
      const r0 = pt(-ehw, ridgeH, 0);
      const r1 = pt(ehw, ridgeH, 0);
      this.quad(e0, e1, r1, r0, roofCol, roofMat);
      this.quad(e2, e3, r0, r1, roofCol, roofMat);
      // Gable end triangles
      this.tri(t3, t0, pt(-hw, ridgeH, 0), wallCol, wallMat);
      this.tri(t1, t2, pt(hw, ridgeH, 0), wallCol, wallMat);
    } else {
      this.quad(t0, t3, t2, t1, roofCol, roofMat);
    }
  }

  cylinder(
    cx: number, cz: number, y0: number,
    radius: number, height: number,
    sides: number,
    wallCol: RGB3,
    topCol: RGB3,
    coneTop = false,
    wallMat = MAT_STONE,
    topMat = MAT_ROOF,
    coneHeightMult = 1.45,
  ) {
    const y1 = y0 + height;
    for (let i = 0; i < sides; i++) {
      const a0 = (i / sides) * Math.PI * 2;
      const a1 = ((i + 1) / sides) * Math.PI * 2;
      const x0 = cx + Math.cos(a0) * radius;
      const z0 = cz + Math.sin(a0) * radius;
      const x1 = cx + Math.cos(a1) * radius;
      const z1 = cz + Math.sin(a1) * radius;
      this.quad([x0, y0, z0], [x1, y0, z1], [x1, y1, z1], [x0, y1, z0], wallCol, wallMat);
      if (coneTop) {
        this.tri([x0, y1, z0], [x1, y1, z1], [cx, y1 + radius * coneHeightMult, cz], topCol, topMat);
      } else {
        this.tri([cx, y1, cz], [x1, y1, z1], [x0, y1, z0], topCol, topMat);
      }
    }
  }

  /** Multi-part medieval house with stone plinth, timber-framed walls, overhanging roof, chimney & optional dormer. */
  medievalHouse(
    cx: number, cz: number, y0: number,
    hw: number, hd: number, height: number,
    angle: number,
    plasterCol: RGB3,
    roofCol: RGB3,
    hasChimney: boolean,
    isNoble: boolean,
  ) {
    const plinthH = Math.min(0.008, height * 0.22);
    const stonePlinth: RGB3 = [0.46, 0.42, 0.38];
    const chimneyCol: RGB3 = [0.50, 0.44, 0.40];
    // Stone foundation plinth
    this.box(cx, cz, y0, hw * 1.05, hd * 1.05, plinthH, angle, stonePlinth, stonePlinth, false, MAT_STONE, MAT_STONE);
    // Main timber-framed story with overhanging pitched shingle roof
    this.box(cx, cz, y0 + plinthH, hw, hd, height - plinthH, angle, plasterCol, roofCol, true, MAT_PLASTER_WIN, MAT_ROOF, 0.003);

    const ca = Math.cos(angle);
    const sa = Math.sin(angle);
    if (hasChimney) {
      const lx = hw * 0.45;
      const lz = hd * 0.35;
      const chx = cx + lx * ca - lz * sa;
      const chz = cz + lx * sa + lz * ca;
      const chH = height + Math.min(hw, hd) * 0.95;
      this.box(chx, chz, y0 + height * 0.5, 0.0032, 0.0032, chH * 0.6, angle, chimneyCol, [0.32, 0.28, 0.26], false, MAT_STONE, MAT_STONE);
    }

    if (isNoble) {
      // Cross-wing annex for L-shaped manor house
      const wx = cx + hw * 0.55 * ca - hd * 0.45 * sa;
      const wz = cz + hw * 0.55 * sa + hd * 0.45 * ca;
      this.box(wx, wz, y0 + plinthH, hd * 0.65, hw * 0.55, (height - plinthH) * 0.85, angle + Math.PI * 0.5, plasterCol, roofCol, true, MAT_PLASTER_WIN, MAT_ROOF, 0.0025);
    }
  }

  /** Real 3D wooden chair (4 legs, seat, backrest). */
  chair3D(cx: number, cz: number, y0: number, angle: number, s = 0.007, woodCol: RGB3 = [0.52, 0.36, 0.23]) {
    const ca = Math.cos(angle);
    const sa = Math.sin(angle);
    const seatH = s * 1.35;
    const legR = s * 0.16;
    const legOff = s * 0.68;
    for (const [lx, lz] of [[-legOff, -legOff], [legOff, -legOff], [legOff, legOff], [-legOff, legOff]]) {
      const px = cx + lx * ca - lz * sa;
      const pz = cz + lx * sa + lz * ca;
      this.box(px, pz, y0, legR, legR, seatH, angle, woodCol, woodCol, false, MAT_WOOD, MAT_WOOD);
    }
    // Seat cushion/plank
    this.box(cx, cz, y0 + seatH, s * 0.85, s * 0.85, s * 0.22, angle, woodCol, [0.60, 0.43, 0.28], false, MAT_WOOD, MAT_WOOD);
    // Backrest
    const bx = cx - s * 0.72 * ca;
    const bz = cz - s * 0.72 * sa;
    this.box(bx, bz, y0 + seatH + s * 0.2, s * 0.16, s * 0.82, s * 1.45, angle, woodCol, woodCol, false, MAT_WOOD, MAT_WOOD);
  }

  /** Real 3D round tavern table (central pedestal + splayed base + round tabletop). */
  roundTable3D(cx: number, cz: number, y0: number, radius: number, height: number, woodCol: RGB3 = [0.56, 0.39, 0.25]) {
    const darkWood: RGB3 = [0.38, 0.25, 0.16];
    // Pedestal base + central column + tabletop slab
    this.cylinder(cx, cz, y0, radius * 0.45, height * 0.14, 8, darkWood, darkWood, false, MAT_WOOD, MAT_WOOD);
    this.cylinder(cx, cz, y0 + height * 0.14, radius * 0.16, height * 0.72, 8, darkWood, darkWood, false, MAT_WOOD, MAT_WOOD);
    this.cylinder(cx, cz, y0 + height * 0.86, radius, height * 0.18, 12, woodCol, [0.64, 0.46, 0.30], false, MAT_WOOD, MAT_WOOD);
  }

  /** Real 3D rectangular trestle / banquet / prep table (4 legs + apron + tabletop + optional cloth runner). */
  rectTable3D(cx: number, cz: number, y0: number, hw: number, hd: number, height: number, woodCol: RGB3, runnerCol?: RGB3) {
    const darkWood: RGB3 = [0.38, 0.26, 0.17];
    const legR = Math.min(0.004, Math.min(hw, hd) * 0.16);
    const topThick = height * 0.16;
    const legH = height - topThick;
    for (const [lx, lz] of [[-hw * 0.82, -hd * 0.76], [hw * 0.82, -hd * 0.76], [hw * 0.82, hd * 0.76], [-hw * 0.82, hd * 0.76]]) {
      this.box(cx + lx, cz + lz, y0, legR, legR, legH, 0, darkWood, darkWood, false, MAT_WOOD, MAT_WOOD);
    }
    this.box(cx, cz, y0 + legH, hw, hd, topThick, 0, woodCol, [woodCol[0] * 1.1, woodCol[1] * 1.1, woodCol[2] * 1.1], false, MAT_WOOD, MAT_WOOD);
    if (runnerCol) {
      this.box(cx, cz, y0 + height + 0.0005, hw * 0.88, hd * 0.42, 0.0018, 0, runnerCol, runnerCol, false, MAT_ACCENT, MAT_ACCENT);
    }
  }

  /** Real 3D bed (frame, headboard, mattress, folded blanket, pillows). */
  bed3D(cx: number, cz: number, y0: number, hw: number, hd: number, blanketCol: RGB3) {
    const frameWood: RGB3 = [0.46, 0.31, 0.20];
    const mattressCol: RGB3 = [0.84, 0.79, 0.72];
    const pillowCol: RGB3 = [0.92, 0.88, 0.82];
    // Wooden frame + headboard
    this.box(cx, cz, y0, hw, hd, 0.011, 0, frameWood, frameWood, false, MAT_WOOD, MAT_WOOD);
    this.box(cx, cz - hd + 0.004, y0, hw * 1.04, 0.004, 0.032, 0, frameWood, frameWood, false, MAT_WOOD, MAT_WOOD);
    // Mattress
    this.box(cx, cz, y0 + 0.011, hw * 0.92, hd * 0.90, 0.009, 0, mattressCol, mattressCol, false, MAT_ACCENT, MAT_ACCENT);
    // Blanket covering lower 65%
    this.box(cx, cz + hd * 0.16, y0 + 0.019, hw * 0.94, hd * 0.62, 0.004, 0, blanketCol, blanketCol, false, MAT_ACCENT, MAT_ACCENT);
    // Two pillows near headboard
    this.box(cx - hw * 0.36, cz - hd * 0.62, y0 + 0.020, hw * 0.34, hd * 0.16, 0.005, 0, pillowCol, pillowCol, false, MAT_ACCENT, MAT_ACCENT);
    this.box(cx + hw * 0.36, cz - hd * 0.62, y0 + 0.020, hw * 0.34, hd * 0.16, 0.005, 0, pillowCol, pillowCol, false, MAT_ACCENT, MAT_ACCENT);
  }

  /** Smooth 3D UV sphere with per-vertex smooth normals (silky smooth stars, planets & moons even in Street close-up). */
  sphere(
    cx: number, cy: number, cz: number,
    radius: number,
    stacks: number,
    slices: number,
    col: RGB3,
    mat = MAT_ACCENT,
  ) {
    const pt = (lat: number, lon: number): [number, number, number] => [
      cx + radius * Math.cos(lat) * Math.cos(lon),
      cy + radius * Math.sin(lat),
      cz + radius * Math.cos(lat) * Math.sin(lon),
    ];
    const pushV = (p: [number, number, number], c: RGB3) => {
      const dx = p[0] - cx, dy = p[1] - cy, dz = p[2] - cz;
      const len = Math.hypot(dx, dy, dz) || 1;
      this.verts.push(p[0], p[1], p[2], dx / len, dy / len, dz / len, c[0], c[1], c[2], mat);
    };
    for (let i = 0; i < stacks; i++) {
      const lat0 = -Math.PI * 0.5 + (i / stacks) * Math.PI;
      const lat1 = -Math.PI * 0.5 + ((i + 1) / stacks) * Math.PI;
      const band = mat === MAT_EMISSIVE ? 1.0 : 0.88 + 0.16 * Math.sin((i / stacks) * Math.PI * 5.0);
      const bandCol: RGB3 = [
        Math.min(1, col[0] * band),
        Math.min(1, col[1] * band),
        Math.min(1, col[2] * band),
      ];
      for (let j = 0; j < slices; j++) {
        const lon0 = (j / slices) * Math.PI * 2;
        const lon1 = ((j + 1) / slices) * Math.PI * 2;
        const a = pt(lat0, lon0);
        const b = pt(lat0, lon1);
        const c = pt(lat1, lon1);
        const d = pt(lat1, lon0);
        if (i > 0) { pushV(a, bandCol); pushV(b, bandCol); pushV(c, bandCol); }
        if (i < stacks - 1) { pushV(a, bandCol); pushV(c, bandCol); pushV(d, bandCol); }
      }
    }
  }

  /** Flat or tilted 3D annular ring (zero z-fighting via slight thickness separation). */
  ring(
    cx: number, cy: number, cz: number,
    innerR: number, outerR: number,
    segs: number,
    tiltX: number, tiltZ: number,
    col: RGB3,
    mat = MAT_ACCENT,
  ) {
    const cxT = Math.cos(tiltX), sxT = Math.sin(tiltX);
    const czT = Math.cos(tiltZ), szT = Math.sin(tiltZ);
    const rp = (r: number, a: number, yOff = 0): [number, number, number] => {
      const x0 = Math.cos(a) * r;
      const z0 = Math.sin(a) * r;
      const y1 = yOff * cxT - z0 * sxT;
      const z1 = yOff * sxT + z0 * cxT;
      const x2 = x0 * czT - y1 * szT;
      const y2 = x0 * szT + y1 * czT;
      return [cx + x2, cy + y2, cz + z1];
    };
    for (let i = 0; i < segs; i++) {
      const a0 = (i / segs) * Math.PI * 2;
      const a1 = ((i + 1) / segs) * Math.PI * 2;
      // Top face (+0.0005) and bottom face (-0.0005) — zero z-fighting!
      this.quad(rp(innerR, a0, 0.0005), rp(outerR, a0, 0.0005), rp(outerR, a1, 0.0005), rp(innerR, a1, 0.0005), col, mat);
      this.quad(rp(innerR, a1, -0.0005), rp(outerR, a1, -0.0005), rp(outerR, a0, -0.0005), rp(innerR, a0, -0.0005), col, mat);
    }
  }

  build(): MeshBuffer {
    const data = new Float32Array(this.verts);
    return { data, vertexCount: data.length / 10 };
  }
}

const CITY_ROOF_PALETTES: RGB3[] = [
  [0.72, 0.35, 0.23], // Hearth terracotta
  [0.60, 0.38, 0.26], // Clay shingle
  [0.44, 0.50, 0.56], // Slate blue-grey
  [0.64, 0.47, 0.30], // Warm ochre tile
  [0.54, 0.30, 0.22], // Deep russet
];

const PLASTER_PALETTES: RGB3[] = [
  [0.66, 0.59, 0.50], // Warm lime plaster
  [0.60, 0.53, 0.45], // Timber stucco
  [0.70, 0.63, 0.54], // Sunlit ochre wash
  [0.57, 0.51, 0.45], // Weathered stone-plaster
];

function shrinkPolygon(poly: Polygon, factor: number): Polygon {
  const [cx, cy] = polygonCentroid(poly);
  return poly.map(([x, y]) => [cx + (x - cx) * factor, cy + (y - cy) * factor]);
}

function distToSeg2D(px: number, pz: number, ax: number, az: number, bx: number, bz: number): number {
  const dx = bx - ax;
  const dz = bz - az;
  const lenSq = dx * dx + dz * dz;
  if (lenSq < 1e-6) return Math.hypot(px - ax, pz - az);
  const t = Math.max(0, Math.min(1, ((px - ax) * dx + (pz - az) * dz) / lenSq));
  return Math.hypot(px - (ax + dx * t), pz - (az + dz * t));
}

/** Build a detailed, collision-free multi-asset 3D architectural diorama from a CitySimulation. */
export function buildCity3DMesh(sim: CitySimulation, heightScale = 1.0): MeshBuffer {
  const mb = new MeshBuilder();
  const rand = random(`city3d-v3:${sim.style}:${sim.paletteIndex}:${Math.round(sim.coreX)}`);
  const hs = Math.max(0.35, Math.min(2.0, heightScale));

  const stoneWall: RGB3 = [0.58, 0.53, 0.47];
  const stoneTop: RGB3 = [0.68, 0.63, 0.56];
  const timberCol: RGB3 = [0.54, 0.39, 0.26];
  const timberDark: RGB3 = [0.36, 0.25, 0.17];
  const copperRoof: RGB3 = [0.74, 0.38, 0.25];
  const slateRoof: RGB3 = [0.42, 0.48, 0.54];
  const spireGold: RGB3 = [0.86, 0.68, 0.40];
  const foliageDark: RGB3 = [0.24, 0.40, 0.24];
  const foliageMid: RGB3 = [0.32, 0.50, 0.30];

  // Spatial collision registry so buildings, annexes, towers & trees NEVER clip into each other or walls
  const placed: Array<{ x: number; z: number; r: number }> = [];
  const wallSegsXZ: Array<[number, number, number, number]> = [];
  const canPlace = (x: number, z: number, r: number, wallPad = 0.012): boolean => {
    for (const p of placed) {
      if (Math.hypot(x - p.x, z - p.z) < p.r + r + 0.004) return false;
    }
    for (const [ax, az, bx, bz] of wallSegsXZ) {
      if (distToSeg2D(x, z, ax, az, bx, bz) < r + wallPad) return false;
    }
    return true;
  };
  const footprintClearOfWater = (cxPx: number, cyPx: number, radPx: number): boolean => {
    if (sim.isWater([cxPx, cyPx])) return false;
    for (let a = 0; a < 4; a++) {
      const ang = (a / 4) * Math.PI * 2;
      if (sim.isWater([cxPx + Math.cos(ang) * radPx, cyPx + Math.sin(ang) * radPx])) return false;
    }
    return true;
  };

  // 1. Fortified Curtain Walls with real 3D crenellated merlons & drum towers
  const bastionSet = new Set<string>();
  for (const [a, b] of sim.wallEdges) {
    const [ax, az] = toWorldXZ(a[0], a[1]);
    const [bx, bz] = toWorldXZ(b[0], b[1]);
    const dx = bx - ax;
    const dz = bz - az;
    const segLen = Math.hypot(dx, dz);
    if (segLen < 0.004) continue;
    wallSegsXZ.push([ax, az, bx, bz]);
    const angle = Math.atan2(dz, dx);
    const wallH = 0.030 * hs;
    mb.box((ax + bx) * 0.5, (az + bz) * 0.5, 0.001, segLen * 0.5, 0.0065, wallH, angle, stoneWall, stoneTop, false, MAT_STONE, MAT_STONE);

    const merlonCount = Math.max(2, Math.floor(segLen / 0.018));
    for (let m = 0; m < merlonCount; m++) {
      const f = (m + 0.5) / merlonCount;
      const mx = ax + dx * f;
      const mz = az + dz * f;
      mb.box(mx, mz, 0.001 + wallH, 0.0038, 0.007, 0.006 * hs, angle, stoneTop, stoneTop, false, MAT_STONE, MAT_STONE);
    }

    for (const [vx, vz] of [[ax, az], [bx, bz]]) {
      const key = `${Math.round(vx * 50)},${Math.round(vz * 50)}`;
      if (!bastionSet.has(key)) {
        bastionSet.add(key);
        mb.cylinder(vx, vz, 0.001, 0.0125, 0.044 * hs, 10, stoneWall, slateRoof, true, MAT_STONE, MAT_ROOF, 1.3);
        placed.push({ x: vx, z: vz, r: 0.014 });
      }
    }
  }

  // 2. Timber Harbor Piers with pilings, dock crates & multi-part sailing vessels
  for (const pier of sim.piers) {
    const [sx, sz] = toWorldXZ(pier.start[0], pier.start[1]);
    const [ex, ez] = toWorldXZ(pier.end[0], pier.end[1]);
    const dx = ex - sx;
    const dz = ez - sz;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    const angle = Math.atan2(dz, dx);
    mb.box((sx + ex) * 0.5, (sz + ez) * 0.5, 0.004, len * 0.5, 0.0055, 0.003, angle, timberDark, timberCol, false, MAT_WOOD, MAT_WOOD);
    for (let p = 0.2; p <= 0.95; p += 0.25) {
      mb.cylinder(sx + dx * p, sz + dz * p, 0, 0.0022, 0.0085, 6, timberDark, timberDark, false, MAT_WOOD, MAT_WOOD);
    }
    mb.box(sx + dx * 0.35, sz + dz * 0.35, 0.007, 0.0035, 0.0035, 0.005, angle, [0.64, 0.48, 0.30], [0.72, 0.56, 0.36], false, MAT_WOOD, MAT_WOOD);

    const perpX = -dz / len;
    const perpZ = dx / len;
    const bx = ex + perpX * 0.018;
    const bz = ez + perpZ * 0.018;
    mb.box(bx, bz, 0.001, 0.012, 0.0045, 0.005, angle, [0.42, 0.30, 0.21], [0.66, 0.55, 0.42], false, MAT_WOOD, MAT_WOOD);
    mb.cylinder(bx, bz, 0.005, 0.001, 0.028 * hs, 5, timberDark, timberDark, false, MAT_WOOD, MAT_WOOD);
    const sailCol: RGB3 = [0.93, 0.89, 0.82];
    mb.tri([bx, 0.008, bz], [bx, 0.031 * hs, bz], [bx + Math.cos(angle) * 0.012, 0.009, bz + Math.sin(angle) * 0.012], sailCol, MAT_ACCENT);
    mb.tri([bx, 0.009, bz], [bx, 0.024 * hs, bz], [bx - Math.cos(angle) * 0.008, 0.010, bz - Math.sin(angle) * 0.008], sailCol, MAT_ACCENT);
  }

  // 3. Arched Stone Bridges with parapets
  for (const br of sim.bridges) {
    const [bx, bz] = toWorldXZ(br.p[0], br.p[1]);
    const spanW = (br.span / W) * 2.0;
    mb.box(bx, bz, 0.002, spanW * 0.55, 0.010, 0.009 * hs, br.angle, stoneWall, stoneTop, false, MAT_STONE, MAT_STONE);
    const nx = -Math.sin(br.angle) * 0.009;
    const nz = Math.cos(br.angle) * 0.009;
    mb.box(bx + nx, bz + nz, 0.002 + 0.009 * hs, spanW * 0.52, 0.0018, 0.0045 * hs, br.angle, stoneTop, stoneTop, false, MAT_STONE, MAT_STONE);
    mb.box(bx - nx, bz - nz, 0.002 + 0.009 * hs, spanW * 0.52, 0.0018, 0.0045 * hs, br.angle, stoneTop, stoneTop, false, MAT_STONE, MAT_STONE);
    placed.push({ x: bx, z: bz, r: spanW * 0.45 });
  }

  // 4A. Place monumental landmarks FIRST (Citadel & Cathedral) so houses yield space cleanly
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role !== "citadel" && role !== "cathedral") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);
    const elevBase = Math.max(0, (sim.elevation[i] ?? 0) * 0.015 * hs);

    if (role === "citadel") {
      const ang = 0.22;
      const keepBaseY = 0.002 + 0.018 * hs;
      const keepH = 0.072 * hs;
      mb.box(cx, cz, 0.002, 0.064, 0.052, 0.018 * hs, ang, stoneWall, stoneTop, false, MAT_STONE, MAT_STONE);
      mb.box(cx, cz, keepBaseY, 0.034, 0.028, keepH, ang, stoneWall, copperRoof, false, MAT_STONE, MAT_ROOF);
      const ca = Math.cos(ang), sa = Math.sin(ang);
      for (const s of [-0.030, -0.015, 0, 0.015, 0.030]) {
        for (const d of [-0.026, 0.026]) {
          mb.box(cx + s * ca - d * sa, cz + s * sa + d * ca, keepBaseY + keepH, 0.004, 0.004, 0.007 * hs, ang, stoneTop, stoneTop, false, MAT_STONE, MAT_STONE);
        }
      }
      const offsets: Array<[number, number]> = [[-0.050, -0.040], [0.050, -0.040], [0.050, 0.040], [-0.050, 0.040]];
      for (const [ox, oz] of offsets) {
        mb.cylinder(cx + ox * ca - oz * sa, cz + ox * sa + oz * ca, 0.002, 0.013, 0.062 * hs, 10, stoneWall, copperRoof, true, MAT_STONE, MAT_ROOF, 1.6);
      }
      mb.cylinder(cx, cz, keepBaseY + keepH, 0.0014, 0.026 * hs, 5, timberDark, spireGold, false, MAT_WOOD, MAT_ACCENT);
      mb.tri([cx, keepBaseY + keepH + 0.025 * hs, cz], [cx, keepBaseY + keepH + 0.016 * hs, cz], [cx + 0.014, keepBaseY + keepH + 0.020 * hs, cz], copperRoof, MAT_ACCENT);
      placed.push({ x: cx, z: cz, r: 0.088 });
    } else if (role === "cathedral") {
      const ang = (rand() - 0.5) * 0.5;
      const cathStone: RGB3 = [0.65, 0.60, 0.54];
      mb.box(cx, cz, elevBase + 0.002, 0.052, 0.021, 0.054 * hs, ang, cathStone, slateRoof, true, MAT_STONE, MAT_ROOF, 0.003);
      mb.box(cx, cz, elevBase + 0.002, 0.021, 0.046, 0.052 * hs, ang, cathStone, slateRoof, true, MAT_STONE, MAT_ROOF, 0.003);
      mb.box(cx, cz, elevBase + 0.002, 0.016, 0.016, 0.095 * hs, ang, cathStone, stoneTop, false, MAT_STONE, MAT_STONE);
      mb.box(cx, cz, elevBase + 0.002 + 0.095 * hs, 0.012, 0.012, 0.024 * hs, ang, stoneTop, spireGold, false, MAT_STONE, MAT_ACCENT);
      mb.cylinder(cx, cz, elevBase + 0.002 + 0.119 * hs, 0.011, 0.004, 8, spireGold, spireGold, true, MAT_ACCENT, MAT_ACCENT, 2.4);
      placed.push({ x: cx, z: cz, r: 0.068 });
    }
  }

  // 4B. Place Parks & Collision-Free Ward Houses / Market Stalls
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role === "none" || role === "water" || role === "field" || role === "citadel" || role === "cathedral") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);
    const elevBase = Math.max(0, (sim.elevation[i] ?? 0) * 0.015 * hs);

    if (role === "park") {
      if (canPlace(cx, cz, 0.018, 0.010)) {
        mb.cylinder(cx, cz, elevBase + 0.002, 0.015, 0.007 * hs, 8, stoneWall, [0.30, 0.56, 0.66], false, MAT_STONE, MAT_ACCENT);
        mb.cylinder(cx, cz, elevBase + 0.006, 0.0045, 0.014 * hs, 8, stoneTop, stoneTop, false, MAT_STONE, MAT_STONE);
        placed.push({ x: cx, z: cz, r: 0.020 });
      }
      const inner = shrinkPolygon(poly, 0.66);
      for (let t = 0; t < Math.min(6, inner.length); t++) {
        const [tx, tz] = toWorldXZ(inner[t][0], inner[t][1]);
        if (!canPlace(tx, tz, 0.014, 0.008) || sim.isWater(inner[t])) continue;
        mb.cylinder(tx, tz, elevBase + 0.002, 0.0028, 0.012 * hs, 6, timberDark, timberDark, false, MAT_WOOD, MAT_WOOD);
        mb.cylinder(tx, tz, elevBase + 0.010 * hs, 0.012, 0.011 * hs, 7, foliageDark, foliageMid, true, MAT_ACCENT, MAT_ACCENT, 1.1);
        mb.cylinder(tx, tz, elevBase + 0.019 * hs, 0.0088, 0.010 * hs, 7, foliageMid, foliageMid, true, MAT_ACCENT, MAT_ACCENT, 1.2);
        placed.push({ x: tx, z: tz, r: 0.014 });
      }
      continue;
    }

    const shrunk = shrinkPolygon(poly, 0.72);
    const density = role === "artisan" || role === "market" ? 5 : role === "noble" ? 3 : role === "docks" ? 4 : 3;
    for (let k = 0; k < Math.min(density, shrunk.length); k++) {
      const pA = shrunk[k];
      const pB = shrunk[(k + 1) % shrunk.length];
      const mx = (pA[0] + pB[0] + cxPx) / 3;
      const my = (pA[1] + pB[1] + cyPx) / 3;
      const [bx, bz] = toWorldXZ(mx, my);
      const ang = Math.atan2(pB[1] - pA[1], pB[0] - pA[0]);

      const hw = role === "docks" ? 0.020 : role === "noble" ? 0.020 : 0.013 + rand() * 0.008;
      const hd = role === "docks" ? 0.013 : role === "noble" ? 0.015 : 0.010 + rand() * 0.006;
      const allowAnnex = role === "noble" && canPlace(bx, bz, Math.hypot(hw, hd) * 1.45, 0.014);
      const boundR = Math.hypot(hw, hd) * (allowAnnex ? 1.38 : 1.08);
      if (!footprintClearOfWater(mx, my, (boundR * W) * 0.55)) continue;
      if (!canPlace(bx, bz, boundR, 0.012)) continue;

      const bh = (
        role === "noble" ? 0.032 + rand() * 0.018
        : role === "market" ? 0.024 + rand() * 0.015
        : role === "docks" ? 0.019 + rand() * 0.009
        : role === "suburb" ? 0.015 + rand() * 0.009
        : 0.022 + rand() * 0.016
      ) * hs;
      const plaster = PLASTER_PALETTES[Math.floor(rand() * PLASTER_PALETTES.length)];
      const roof = role === "docks" ? ([0.46, 0.40, 0.35] as RGB3) : CITY_ROOF_PALETTES[Math.floor(rand() * CITY_ROOF_PALETTES.length)];
      mb.medievalHouse(bx, bz, elevBase + 0.002, hw, hd, bh, ang, plaster, roof, rand() > 0.35, allowAnnex);
      placed.push({ x: bx, z: bz, r: boundR });
    }

    if (role === "market") {
      const awningCols: RGB3[] = [[0.78, 0.36, 0.24], [0.84, 0.72, 0.46], [0.36, 0.56, 0.42]];
      for (let s = 0; s < 3; s++) {
        const sx = cx + (s - 1) * 0.022;
        const sz = cz + ((s % 2) * 0.016 - 0.008);
        if (!canPlace(sx, sz, 0.011, 0.010)) continue;
        mb.box(sx, sz, elevBase + 0.002, 0.007, 0.0045, 0.006 * hs, 0.2, timberCol, timberCol, false, MAT_WOOD, MAT_WOOD);
        mb.box(sx, sz, elevBase + 0.002 + 0.009 * hs, 0.0085, 0.006, 0.0025, 0.2, awningCols[s % 3], awningCols[s % 3], true, MAT_ACCENT, MAT_ACCENT);
        placed.push({ x: sx, z: sz, r: 0.011 });
      }
    }
  }

  return mb.build();
}

type ObstaclePx = { x: number; y: number; r: number };

function isClearOfObstacles(px: number, py: number, radPx: number, obstacles: ObstaclePx[]): boolean {
  for (const ob of obstacles) {
    if (Math.hypot(px - ob.x, py - ob.y) < ob.r + radPx) return false;
  }
  return true;
}

/** Populate a FloorRoom with collision-free 3D furniture (never overlapping pillars, stairs, hearths, or doors). */
function addRoomFurniture3D(mb: MeshBuilder, room: FloorRoom, hs: number, obstacles: ObstaclePx[]) {
  const cxPx = room.x + room.w * 0.5;
  const cyPx = room.y + room.h * 0.5;
  const [cx, cz] = toWorldXZ(cxPx, cyPx);
  const wood: RGB3 = [0.56, 0.39, 0.25];
  const woodDark: RGB3 = [0.38, 0.26, 0.17];
  const cloth: RGB3 = [0.72, 0.36, 0.24];
  const stone: RGB3 = [0.62, 0.57, 0.52];
  const gold: RGB3 = [0.86, 0.68, 0.36];
  const tableH = 0.024 * hs;

  if (room.kind === "common_room") {
    // 3D Timber Bar Counter + Bar Stools
    const barW = Math.min(110, room.w * 0.36);
    const bxPx = room.x + room.w - barW - 20;
    const byPx = room.y + 88;
    const [bcx, bcz] = toWorldXZ(bxPx + barW * 0.5, byPx + 7);
    mb.box(bcx, bcz, 0.002, scaleW(barW) * 0.5, scaleH(7), 0.032 * hs, 0, woodDark, wood, false, MAT_WOOD, MAT_WOOD);
    mb.box(bcx, bcz, 0.002 + 0.032 * hs, scaleW(barW) * 0.52, scaleH(9), 0.004, 0, wood, [0.64, 0.46, 0.30], false, MAT_WOOD, MAT_WOOD);
    for (let sxPx = bxPx + 12; sxPx < bxPx + barW - 8; sxPx += 18) {
      if (!isClearOfObstacles(sxPx, byPx + 22, 8, obstacles)) continue;
      const [sx, sz] = toWorldXZ(sxPx, byPx + 22);
      mb.cylinder(sx, sz, 0.002, 0.004, 0.018 * hs, 6, woodDark, woodDark, false, MAT_WOOD, MAT_WOOD);
      mb.cylinder(sx, sz, 0.002 + 0.018 * hs, 0.007, 0.003, 8, wood, [0.66, 0.48, 0.32], false, MAT_WOOD, MAT_WOOD);
    }
    // 3D Round Tavern Tables + 4 3D Chairs (nudged away from pillars so ZERO tables/chairs ever clip pillars!)
    const cols = room.w > 220 ? 2 : 1;
    for (let c = 0; c < cols; c++) {
      for (let r = 0; r < 2; r++) {
        let txPx = room.x + 64 + c * 92;
        let tyPx = room.y + room.h * (0.34 + r * 0.34);
        if (txPx + 24 > bxPx && tyPx < byPx + 34) continue;
        // If blocked by a pillar/stair/hearth, try shifting cleanly within the room
        if (!isClearOfObstacles(txPx, tyPx, 28, obstacles)) {
          const shifts: Array<[number, number]> = [[36, 0], [-32, 0], [0, 32], [0, -32], [36, 26], [-32, 26]];
          let found = false;
          for (const [dx, dy] of shifts) {
            const nx = txPx + dx;
            const ny = tyPx + dy;
            if (
              nx > room.x + 30 && nx < room.x + room.w - 30 &&
              ny > room.y + 30 && ny < room.y + room.h - 30 &&
              !(nx + 26 > bxPx && ny < byPx + 36) &&
              isClearOfObstacles(nx, ny, 28, obstacles)
            ) {
              txPx = nx; tyPx = ny; found = true; break;
            }
          }
          if (!found) continue;
        }
        const [tx, tz] = toWorldXZ(txPx, tyPx);
        mb.roundTable3D(tx, tz, 0.002, scaleW(13), tableH, wood);
        for (let a = 0; a < 4; a++) {
          const ang = (a / 4) * Math.PI * 2 + 0.4;
          const chPxX = txPx + Math.cos(ang) * 19;
          const chPxY = tyPx + Math.sin(ang) * 19;
          if (!isClearOfObstacles(chPxX, chPxY, 9, obstacles)) continue;
          const [chx, chz] = toWorldXZ(chPxX, chPxY);
          mb.chair3D(chx, chz, 0.002, ang + Math.PI, 0.0085, wood);
        }
        obstacles.push({ x: txPx, y: tyPx, r: 28 });
      }
    }
  } else if (room.kind === "kitchen") {
    if (isClearOfObstacles(cxPx, cyPx, 24, obstacles)) {
      mb.rectTable3D(cx, cz, 0.002, scaleW(28), scaleH(12), tableH, wood);
    }
    if (isClearOfObstacles(room.x + room.w * 0.5, room.y + 14, 14, obstacles)) {
      const [sx, sz] = toWorldXZ(room.x + room.w * 0.5, room.y + 14);
      mb.box(sx, sz, 0.002, scaleW(room.w * 0.34), scaleH(7), 0.028 * hs, 0, woodDark, wood, false, MAT_WOOD, MAT_WOOD);
    }
  } else if (room.kind === "bedroom" || room.kind === "master_suite") {
    const bw = room.kind === "master_suite" ? 44 : 28;
    const bh = room.kind === "master_suite" ? 50 : 38;
    const bxPx = cxPx;
    const byPx = room.y + 16 + bh * 0.5;
    if (isClearOfObstacles(bxPx, byPx, Math.max(bw, bh) * 0.45, obstacles)) {
      const [bx, bz] = toWorldXZ(bxPx, byPx);
      mb.bed3D(bx, bz, 0.002, scaleW(bw) * 0.5, scaleH(bh) * 0.5, cloth);
    }
    if (isClearOfObstacles(cxPx + bw * 0.5 + 12, room.y + 26, 10, obstacles)) {
      const [nx, nz] = toWorldXZ(cxPx + bw * 0.5 + 12, room.y + 26);
      mb.box(nx, nz, 0.002, scaleW(6), scaleH(6), 0.018 * hs, 0, woodDark, wood, false, MAT_WOOD, MAT_WOOD);
      mb.cylinder(nx, nz, 0.002 + 0.018 * hs, 0.002, 0.006, 6, [0.92, 0.88, 0.78], gold, false, MAT_ACCENT, MAT_ACCENT);
    }
  } else if (room.kind === "great_hall" || room.kind === "dining" || room.kind === "war_room") {
    const tw = Math.min(room.w * 0.56, 170);
    const th = Math.min(room.h * 0.28, 34);
    mb.rectTable3D(cx, cz, 0.002, scaleW(tw) * 0.5, scaleH(th) * 0.5, tableH, wood, cloth);
    for (let sxPx = cxPx - tw * 0.42; sxPx <= cxPx + tw * 0.42; sxPx += 20) {
      if (isClearOfObstacles(sxPx, cyPx - th * 0.5 - 8, 8, obstacles)) {
        const [c1x, c1z] = toWorldXZ(sxPx, cyPx - th * 0.5 - 8);
        mb.chair3D(c1x, c1z, 0.002, Math.PI * 0.5, 0.0085, wood);
      }
      if (isClearOfObstacles(sxPx, cyPx + th * 0.5 + 8, 8, obstacles)) {
        const [c2x, c2z] = toWorldXZ(sxPx, cyPx + th * 0.5 + 8);
        mb.chair3D(c2x, c2z, 0.002, -Math.PI * 0.5, 0.0085, wood);
      }
    }
  } else if (room.kind === "study" || room.kind === "gallery") {
    const [bx, bz] = toWorldXZ(cxPx, room.y + 13);
    mb.box(bx, bz, 0.002, scaleW(room.w - 20) * 0.5, scaleH(6), 0.056 * hs, 0, woodDark, wood, false, MAT_WOOD, MAT_WOOD);
    mb.box(bx, bz + scaleH(4), 0.016 * hs, scaleW(room.w - 28) * 0.48, scaleH(2), 0.012 * hs, 0, cloth, gold, false, MAT_ACCENT, MAT_ACCENT);
    if (isClearOfObstacles(cxPx, cyPx, 20, obstacles)) {
      mb.rectTable3D(cx, cz, 0.002, scaleW(24), scaleH(11), tableH, wood);
      mb.chair3D(cx, cz + scaleH(16), 0.002, -Math.PI * 0.5, 0.0085, wood);
    }
  } else if (room.kind === "nave") {
    const pewW = Math.max(20, room.w * 0.34);
    for (let pyPx = room.y + 18; pyPx < room.y + room.h - 14; pyPx += 16) {
      for (const pxCenter of [room.x + 18 + pewW * 0.5, room.x + room.w - 18 - pewW * 0.5]) {
        if (!isClearOfObstacles(pxCenter, pyPx + 3, 12, obstacles)) continue;
        const [px, pz] = toWorldXZ(pxCenter, pyPx + 3);
        mb.box(px, pz, 0.002, scaleW(pewW) * 0.5, scaleH(3.5), 0.013 * hs, 0, woodDark, wood, false, MAT_WOOD, MAT_WOOD);
        mb.box(px, pz + scaleH(2.5), 0.002 + 0.013 * hs, scaleW(pewW) * 0.5, scaleH(1.2), 0.012 * hs, 0, wood, wood, false, MAT_WOOD, MAT_WOOD);
      }
    }
  } else if (room.kind === "sanctuary") {
    mb.box(cx, cz, 0.002, scaleW(room.w * 0.38), scaleH(room.h * 0.34), 0.008 * hs, 0, stone, stone, false, MAT_STONE, MAT_STONE);
    mb.box(cx, cz, 0.002 + 0.008 * hs, scaleW(24), scaleH(11), 0.026 * hs, 0, stone, stone, false, MAT_STONE, MAT_STONE);
    mb.box(cx, cz, 0.002 + 0.034 * hs, scaleW(14), scaleH(11.5), 0.0025, 0, cloth, cloth, false, MAT_ACCENT, MAT_ACCENT);
    mb.cylinder(cx - scaleW(20), cz, 0.002 + 0.034 * hs, 0.003, 0.016 * hs, 6, gold, gold, false, MAT_ACCENT, MAT_ACCENT);
    mb.cylinder(cx + scaleW(20), cz, 0.002 + 0.034 * hs, 0.003, 0.016 * hs, 6, gold, gold, false, MAT_ACCENT, MAT_ACCENT);
  } else if (room.kind === "cellar" || room.kind === "storage" || room.kind === "pantry") {
    const startX = room.x + 22;
    const endX = room.x + room.w - 20;
    for (let bxPx = startX; bxPx <= endX; bxPx += 22) {
      if (isClearOfObstacles(bxPx, room.y + 20, 11, obstacles)) {
        const [bx, bz] = toWorldXZ(bxPx, room.y + 20);
        mb.cylinder(bx, bz, 0.002, 0.011, 0.026 * hs, 10, wood, woodDark, false, MAT_WOOD, MAT_WOOD);
      }
      if (room.h > 72 && isClearOfObstacles(bxPx, room.y + room.h - 22, 11, obstacles)) {
        const [crx, crz] = toWorldXZ(bxPx, room.y + room.h - 22);
        mb.box(crx, crz, 0.002, 0.011, 0.011, 0.020 * hs, 0.1, woodDark, wood, false, MAT_WOOD, MAT_WOOD);
      }
    }
  } else if (room.kind === "barracks") {
    for (let bxPx = room.x + 34; bxPx < room.x + room.w - 26; bxPx += 42) {
      if (!isClearOfObstacles(bxPx, room.y + 36, 16, obstacles)) continue;
      const [bx, bz] = toWorldXZ(bxPx, room.y + 36);
      mb.bed3D(bx, bz, 0.002, scaleW(12), scaleH(18), [0.36, 0.44, 0.50]);
    }
  } else if (room.kind === "treasury") {
    for (const dx of [-24, 0, 24]) {
      if (!isClearOfObstacles(cxPx + dx, cyPx, 12, obstacles)) continue;
      const [tx, tz] = toWorldXZ(cxPx + dx, cyPx);
      mb.box(tx, tz, 0.002, 0.014, 0.010, 0.016 * hs, 0, woodDark, gold, true, MAT_WOOD, MAT_ACCENT);
    }
  }
}

/** Build a detailed, collision-free 3D cutaway architectural model + real 3D furniture from a FloorplanLayout. */
export function buildFloorplan3DMesh(layout: FloorplanLayout, heightScale = 1.0): MeshBuffer {
  const mb = new MeshBuilder();
  const hs = Math.max(0.35, Math.min(2.0, heightScale));
  const wallH = 0.082 * hs;
  const wallThick = 0.0075;
  const stoneWall: RGB3 = [0.56, 0.50, 0.44];
  const stoneCap: RGB3 = [0.72, 0.66, 0.58];
  const timberCol: RGB3 = [0.54, 0.37, 0.24];
  const hearthCol: RGB3 = [0.42, 0.36, 0.33];
  const emberCol: RGB3 = [0.92, 0.44, 0.20];
  const ironCol: RGB3 = [0.28, 0.30, 0.33];

  // Collect structural obstacles so furniture NEVER overlaps pillars, stairs, hearths, or doorway swings
  const obstacles: ObstaclePx[] = [
    ...layout.pillars.map((p) => ({ x: p.x, y: p.y, r: p.r + 10 })),
    ...layout.stairs.map((st) => ({ x: st.x + st.w * 0.5, y: st.y + st.h * 0.5, r: Math.hypot(st.w, st.h) * 0.55 })),
    ...layout.hearths.map((h) => ({ x: h.x + h.w * 0.5, y: h.y + h.h * 0.5, r: Math.hypot(h.w, h.h) * 0.65 })),
    ...layout.doors.map((d) => ({ x: d.x, y: d.y, r: d.w * 0.72 })),
  ];

  const doorPts = layout.doors.map((d) => ({ x: d.x, y: d.y, w: d.w }));
  const hasDoorNear = (mx: number, my: number) =>
    doorPts.some((d) => Math.hypot(d.x - mx, d.y - my) < Math.max(24, d.w * 0.8));

  // 1. Extrude room walls (leaving crisp doorway openings) + add collision-free 3D furniture per room
  for (const room of layout.rooms) {
    if (!room.isExteriorOpen) {
      const segs: Array<[number, number, number, number]> = [
        [room.x, room.y, room.x + room.w, room.y],
        [room.x + room.w, room.y, room.x + room.w, room.y + room.h],
        [room.x + room.w, room.y + room.h, room.x, room.y + room.h],
        [room.x, room.y + room.h, room.x, room.y],
      ];
      for (const [x0, y0, x1, y1] of segs) {
        for (let s = 0; s < 3; s++) {
          const t0 = s / 3;
          const t1 = (s + 1) / 3;
          const sx0 = x0 + (x1 - x0) * t0;
          const sy0 = y0 + (y1 - y0) * t0;
          const sx1 = x0 + (x1 - x0) * t1;
          const sy1 = y0 + (y1 - y0) * t1;
          const mx = (sx0 + sx1) * 0.5;
          const my = (sy0 + sy1) * 0.5;
          const [ax, az] = toWorldXZ(sx0, sy0);
          const [bx, bz] = toWorldXZ(sx1, sy1);
          const len = Math.hypot(bx - ax, bz - az);
          if (len < 0.003) continue;
          const ang = Math.atan2(bz - az, bx - ax);
          if (hasDoorNear(mx, my)) {
            mb.box((ax + bx) * 0.5, (az + bz) * 0.5, 0.002, len * 0.5, wallThick, 0.006, ang, timberCol, timberCol, false, MAT_WOOD, MAT_WOOD);
          } else {
            mb.box((ax + bx) * 0.5, (az + bz) * 0.5, 0.002, len * 0.5, wallThick, wallH, ang, stoneWall, stoneCap, false, MAT_STONE, MAT_STONE);
          }
        }
      }
    }
    addRoomFurniture3D(mb, room, hs, obstacles);
  }

  // 2. Wooden Doors (slightly ajar) & Iron Prison Bars
  for (const d of layout.doors) {
    const [dx, dz] = toWorldXZ(d.x, d.y);
    const dw = scaleW(d.w) * 0.45;
    if (d.isBars) {
      for (let b = -2; b <= 2; b++) {
        const off = (b / 2.5) * dw;
        const bx = d.orientation === "h" ? dx + off : dx;
        const bz = d.orientation === "h" ? dz : dz + off;
        mb.cylinder(bx, bz, 0.002, 0.0018, wallH * 0.92, 5, ironCol, ironCol, false, MAT_STONE, MAT_STONE);
      }
    } else {
      const ang = d.orientation === "h" ? 0.55 : Math.PI * 0.5 + 0.55;
      mb.box(dx, dz, 0.004, dw, 0.003, wallH * 0.82, ang, timberCol, timberCol, false, MAT_WOOD, MAT_WOOD);
    }
  }

  // 3. Pillars with stone plinths & capitals
  for (const p of layout.pillars) {
    const [px, pz] = toWorldXZ(p.x, p.y);
    const r = Math.max(0.009, (p.r / W) * 2.0);
    mb.box(px, pz, 0.002, r * 1.35, r * 1.35, 0.008, 0, stoneCap, stoneCap, false, MAT_STONE, MAT_STONE);
    mb.cylinder(px, pz, 0.010, r, wallH * 0.94, 10, stoneWall, stoneCap, false, MAT_STONE, MAT_STONE);
    mb.box(px, pz, 0.010 + wallH * 0.94, r * 1.35, r * 1.35, 0.007, 0, stoneCap, stoneCap, false, MAT_STONE, MAT_STONE);
  }

  // 4. Corner Turrets
  for (const t of layout.turrets) {
    const [tx, tz] = toWorldXZ(t.x, t.y);
    const r = Math.max(0.022, (t.r / W) * 2.0);
    mb.cylinder(tx, tz, 0.002, r, wallH * 1.22, 12, stoneWall, stoneCap, false, MAT_STONE, MAT_STONE);
  }

  // 5. Stone Hearths with chimney breast, timber mantel & glowing ember logs
  for (const h of layout.hearths) {
    const [hx, hz] = toWorldXZ(h.x + h.w * 0.5, h.y + h.h * 0.5);
    const hw = Math.max(0.018, h.w / W);
    const hd = Math.max(0.014, (h.h / H) * 0.625);
    mb.box(hx, hz, 0.002, hw, hd, wallH * 0.95, 0, hearthCol, stoneCap, false, MAT_STONE, MAT_STONE);
    mb.box(hx, hz, wallH * 0.42, hw * 1.12, hd * 1.12, 0.006, 0, timberCol, timberCol, false, MAT_WOOD, MAT_WOOD);
    mb.box(hx, hz, 0.004, hw * 0.58, hd * 0.58, 0.012 * hs, 0, emberCol, emberCol, false, MAT_ACCENT, MAT_ACCENT);
  }

  // 6. Stepped Wooden Staircases with side stringers
  for (const st of layout.stairs) {
    const steps = 7;
    for (let s = 0; s < steps; s++) {
      const frac = (s + 0.5) / steps;
      const [sx, sz] = toWorldXZ(st.x + st.w * frac, st.y + st.h * 0.5);
      const sw = Math.max(0.006, (st.w / W) / steps);
      const sd = Math.max(0.014, (st.h / H) * 0.625);
      mb.box(sx, sz, 0.002, sw, sd, wallH * 0.80 * ((s + 1) / steps), 0, timberCol, [0.64, 0.46, 0.30], false, MAT_WOOD, MAT_WOOD);
    }
  }

  return mb.build();
}

/** Build a true 3D Solar System Orrery (glowing central/binary star, brass orbital tracks, 3D planets, tilted rings, moons & asteroid belt). */
export function buildOrbital3DMesh(seed: string, scale = 1.0): MeshBuffer {
  const mb = new MeshBuilder();
  const rand = random(`${seed}:orbital-3d-v1`);
  const s = Math.max(0.5, Math.min(1.8, scale));

  // 1. Star spectral class & single vs binary star
  const starPalettes: Array<{ core: RGB3; halo: RGB3; r: number }> = [
    { core: [1.0, 0.94, 0.78], halo: [0.95, 0.62, 0.28], r: 0.088 }, // Golden G-class
    { core: [1.0, 0.80, 0.62], halo: [0.88, 0.34, 0.20], r: 0.115 }, // Red Giant
    { core: [0.88, 0.95, 1.0], halo: [0.46, 0.72, 0.98], r: 0.098 }, // Blue-White Giant
    { core: [1.0, 0.88, 0.68], halo: [0.86, 0.48, 0.24], r: 0.074 }, // Amber Dwarf
  ];
  const primary = starPalettes[Math.floor(rand() * starPalettes.length)];
  const isBinary = rand() < 0.28;
  const starY = 0.04;

  if (isBinary) {
    const secondary = starPalettes[Math.floor(rand() * starPalettes.length)];
    const binAng = rand() * Math.PI * 2;
    const sep = 0.12;
    mb.sphere(-Math.cos(binAng) * sep, starY, -Math.sin(binAng) * sep, primary.r * 0.85 * s, 18, 28, primary.core, MAT_EMISSIVE);
    mb.sphere(Math.cos(binAng) * sep, starY, Math.sin(binAng) * sep, secondary.r * 0.62 * s, 16, 24, secondary.core, MAT_EMISSIVE);
  } else {
    mb.sphere(0, starY, 0, primary.r * s, 20, 32, primary.core, MAT_EMISSIVE);
  }

  // 2. 4–8 strictly non-overlapping planetary orbits with 3D planets, tilted rings & moons
  const planetCount = 4 + Math.floor(rand() * 5);
  const planetPalettes: RGB3[] = [
    [0.74, 0.46, 0.32], // Arid / Volcanic
    [0.32, 0.58, 0.68], // Oceanic World
    [0.78, 0.39, 0.26], // Rust Desert
    [0.82, 0.66, 0.44], // Banded Gas Giant
    [0.44, 0.56, 0.78], // Ice Giant
    [0.42, 0.64, 0.46], // Emerald Biosphere
    [0.64, 0.58, 0.54], // Cratered Rock
  ];
  const orbitBrass: RGB3 = [0.64, 0.52, 0.36];
  const ringGold: RGB3 = [0.82, 0.70, 0.52];
  const moonCol: RGB3 = [0.76, 0.74, 0.70];

  const minR = isBinary ? 0.26 : 0.21;
  const maxR = 0.92;
  const beltSlot = rand() < 0.65 ? Math.max(1, Math.min(planetCount - 2, Math.floor(planetCount * 0.5))) : -1;

  for (let i = 0; i < planetCount; i++) {
    const frac = planetCount === 1 ? 0.5 : i / (planetCount - 1);
    const orbitR = minR + frac * (maxR - minR);
    const incX = (rand() - 0.5) * 0.10;
    const incZ = (rand() - 0.5) * 0.10;

    // Metallic brass orbital track ring
    mb.ring(0, starY, 0, orbitR - 0.0022, orbitR + 0.0022, 64, incX, incZ, orbitBrass, MAT_ACCENT);

    // Optional 3D Asteroid Belt between inner & outer worlds
    if (i === beltSlot) {
      const beltR = orbitR + (maxR - minR) / (planetCount * 2.1);
      for (let a = 0; a < 42; a++) {
        const ang = (a / 42) * Math.PI * 2 + rand() * 0.15;
        const rOff = beltR + (rand() - 0.5) * 0.045;
        const ay = starY + (rand() - 0.5) * 0.025;
        const rockR = 0.005 + rand() * 0.006;
        mb.box(Math.cos(ang) * rOff, Math.sin(ang) * rOff, ay, rockR, rockR * 0.8, rockR * 1.1, rand() * 3, [0.54, 0.49, 0.44], [0.62, 0.56, 0.50], false, MAT_STONE, MAT_STONE);
      }
    }

    const ang = rand() * Math.PI * 2;
    const px = Math.cos(ang) * orbitR;
    const pz = Math.sin(ang) * orbitR;
    const py = starY + (Math.sin(ang) * incX + Math.cos(ang) * incZ) * orbitR * 0.5;
    const isGasGiant = i >= 2 && rand() < 0.48;
    const pRadius = (isGasGiant ? 0.040 + rand() * 0.018 : 0.020 + rand() * 0.014) * Math.min(1.25, s);
    const pCol = planetPalettes[Math.floor(rand() * planetPalettes.length)];

    mb.sphere(px, py, pz, pRadius, 12, 18, pCol, MAT_ACCENT);

    // Tilted 3D planetary rings on gas giants (or one guaranteed ringed world)
    if (isGasGiant || i === Math.floor(planetCount * 0.6)) {
      const rTiltX = 0.32 + (rand() - 0.5) * 0.25;
      const rTiltZ = (rand() - 0.5) * 0.35;
      mb.ring(px, py, pz, pRadius * 1.42, pRadius * 2.18, 36, rTiltX, rTiltZ, ringGold, MAT_ACCENT);
    }

    // Orbiting 3D moons
    const moonCount = isGasGiant ? 2 : rand() < 0.4 ? 1 : 0;
    for (let m = 0; m < moonCount; m++) {
      const mAng = rand() * Math.PI * 2;
      const mDist = pRadius * (isGasGiant ? 2.45 + m * 0.55 : 1.85);
      const mx = px + Math.cos(mAng) * mDist;
      const mz = pz + Math.sin(mAng) * mDist;
      const my = py + (m === 0 ? 0.012 : -0.014);
      mb.sphere(mx, my, mz, pRadius * 0.24, 8, 12, moonCol, MAT_STONE);
    }
  }

  return mb.build();
}
