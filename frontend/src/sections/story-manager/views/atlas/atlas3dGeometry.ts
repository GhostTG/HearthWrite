import { H, random, W } from "./engine";
import type { CitySimulation, WardRole } from "./citySim";
import type { FloorplanLayout } from "./floorplanSim";
import { polygonCentroid, type Polygon } from "./voronoi";

export type MeshBuffer = {
  /** Interleaved float32: [px, py, pz, nx, ny, nz, r, g, b] per vertex */
  data: Float32Array;
  vertexCount: number;
};

export type GridMesh = {
  /** Interleaved float32: [u, v] per vertex */
  uvs: Float32Array;
  indices: Uint32Array;
  indexCount: number;
};

/** Build a dense UV grid for GPU heightfield displacement (world terrain). */
export function buildWorldGridMesh(cols = 220, rows = 138): GridMesh {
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

class MeshBuilder {
  private verts: number[] = [];

  tri(
    a: [number, number, number],
    b: [number, number, number],
    c: [number, number, number],
    col: [number, number, number],
  ) {
    const ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2];
    const vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
    let nx = uy * vz - uz * vy;
    let ny = uz * vx - ux * vz;
    let nz = ux * vy - uy * vx;
    const len = Math.hypot(nx, ny, nz) || 1;
    nx /= len; ny /= len; nz /= len;
    this.verts.push(
      a[0], a[1], a[2], nx, ny, nz, col[0], col[1], col[2],
      b[0], b[1], b[2], nx, ny, nz, col[0], col[1], col[2],
      c[0], c[1], c[2], nx, ny, nz, col[0], col[1], col[2],
    );
  }

  quad(
    a: [number, number, number],
    b: [number, number, number],
    c: [number, number, number],
    d: [number, number, number],
    col: [number, number, number],
  ) {
    this.tri(a, b, c, col);
    this.tri(a, c, d, col);
  }

  /** Axis-aligned or rotated 3D box with optional pitched gable roof. */
  box(
    cx: number, cz: number, y0: number,
    hw: number, hd: number, height: number,
    angle: number,
    wallCol: [number, number, number],
    roofCol: [number, number, number],
    pitched = false,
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

    // 4 walls (outward winding)
    this.quad(b0, b1, t1, t0, wallCol);
    this.quad(b1, b2, t2, t1, wallCol);
    this.quad(b2, b3, t3, t2, wallCol);
    this.quad(b3, b0, t0, t3, wallCol);

    if (pitched) {
      const ridgeH = y1 + Math.min(hw, hd) * 0.85;
      const r0 = pt(-hw, ridgeH, 0);
      const r1 = pt(hw, ridgeH, 0);
      // Sloped roof faces
      this.quad(t0, t1, r1, r0, roofCol);
      this.quad(t2, t3, r0, r1, roofCol);
      // Gable end triangles
      this.tri(t3, t0, r0, wallCol);
      this.tri(t1, t2, r1, wallCol);
    } else {
      this.quad(t0, t3, t2, t1, roofCol);
    }
  }

  /** Extruded cylinder / tower / tree / pillar (N-sided prism). */
  cylinder(
    cx: number, cz: number, y0: number,
    radius: number, height: number,
    sides: number,
    wallCol: [number, number, number],
    topCol: [number, number, number],
    coneTop = false,
  ) {
    const y1 = y0 + height;
    for (let i = 0; i < sides; i++) {
      const a0 = (i / sides) * Math.PI * 2;
      const a1 = ((i + 1) / sides) * Math.PI * 2;
      const x0 = cx + Math.cos(a0) * radius;
      const z0 = cz + Math.sin(a0) * radius;
      const x1 = cx + Math.cos(a1) * radius;
      const z1 = cz + Math.sin(a1) * radius;
      this.quad([x0, y0, z0], [x1, y0, z1], [x1, y1, z1], [x0, y1, z0], wallCol);
      if (coneTop) {
        this.tri([x0, y1, z0], [x1, y1, z1], [cx, y1 + radius * 1.35, cz], topCol);
      } else {
        this.tri([cx, y1, cz], [x1, y1, z1], [x0, y1, z0], topCol);
      }
    }
  }

  build(): MeshBuffer {
    const data = new Float32Array(this.verts);
    return { data, vertexCount: data.length / 9 };
  }
}

const CITY_ROOF_PALETTES: Array<[number, number, number]> = [
  [0.72, 0.36, 0.24], // Warm hearth terracotta
  [0.62, 0.40, 0.28], // Weathered clay tile
  [0.48, 0.53, 0.58], // Slate blue-grey
  [0.66, 0.49, 0.32], // Ochre shingle
  [0.56, 0.32, 0.23], // Deep russet
];

function shrinkPolygon(poly: Polygon, factor: number): Polygon {
  const [cx, cy] = polygonCentroid(poly);
  return poly.map(([x, y]) => [cx + (x - cx) * factor, cy + (y - cy) * factor]);
}

/** Build a real 3D architectural extrusion mesh from a CitySimulation. */
export function buildCity3DMesh(sim: CitySimulation, heightScale = 1.0): MeshBuffer {
  const mb = new MeshBuilder();
  const rand = random(`city3d:${sim.style}:${sim.paletteIndex}:${Math.round(sim.coreX)}`);
  const hs = Math.max(0.3, Math.min(2.2, heightScale));

  const stoneWall: [number, number, number] = [0.58, 0.52, 0.46];
  const stoneTop: [number, number, number] = [0.68, 0.62, 0.56];
  const plasterWall: [number, number, number] = [0.56, 0.48, 0.41];
  const timberCol: [number, number, number] = [0.54, 0.40, 0.28];
  const timberDark: [number, number, number] = [0.38, 0.28, 0.20];
  const copperRoof: [number, number, number] = [0.76, 0.40, 0.26];
  const spireGold: [number, number, number] = [0.84, 0.66, 0.40];
  const foliageCol: [number, number, number] = [0.30, 0.48, 0.30];

  // 1. Extrude curtain walls along wallEdges + corner bastions
  const bastionSet = new Set<string>();
  for (const [a, b] of sim.wallEdges) {
    const [ax, az] = toWorldXZ(a[0], a[1]);
    const [bx, bz] = toWorldXZ(b[0], b[1]);
    const dx = bx - ax;
    const dz = bz - az;
    const segLen = Math.hypot(dx, dz);
    if (segLen < 0.004) continue;
    const angle = Math.atan2(dz, dx);
    mb.box((ax + bx) * 0.5, (az + bz) * 0.5, 0.002, segLen * 0.5, 0.007, 0.036 * hs, angle, stoneWall, stoneTop, false);

    for (const [vx, vz] of [[ax, az], [bx, bz]]) {
      const key = `${Math.round(vx * 55)},${Math.round(vz * 55)}`;
      if (!bastionSet.has(key)) {
        bastionSet.add(key);
        mb.cylinder(vx, vz, 0.002, 0.012, 0.048 * hs, 8, stoneWall, stoneTop, false);
      }
    }
  }

  // 2. Extrude timber harbor piers + moored sailboats
  for (const pier of sim.piers) {
    const [sx, sz] = toWorldXZ(pier.start[0], pier.start[1]);
    const [ex, ez] = toWorldXZ(pier.end[0], pier.end[1]);
    const dx = ex - sx;
    const dz = ez - sz;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    const angle = Math.atan2(dz, dx);
    mb.box((sx + ex) * 0.5, (sz + ez) * 0.5, 0.001, len * 0.5, 0.0055, 0.006, angle, timberDark, timberCol, false);
    // Tiny moored sailboat beside pier tip
    const perpX = -dz / len;
    const perpZ = dx / len;
    const bx = ex + perpX * 0.016;
    const bz = ez + perpZ * 0.016;
    mb.box(bx, bz, 0.001, 0.010, 0.004, 0.005, angle, [0.45, 0.33, 0.24], [0.68, 0.58, 0.46], false);
    mb.tri([bx, 0.006, bz], [bx, 0.026 * hs, bz], [bx + Math.cos(angle) * 0.010, 0.008, bz + Math.sin(angle) * 0.010], [0.92, 0.88, 0.82]);
  }

  // 3. Extrude stone bridges
  for (const br of sim.bridges) {
    const [bx, bz] = toWorldXZ(br.p[0], br.p[1]);
    const spanW = (br.span / W) * 2.0;
    mb.box(bx, bz, 0.002, spanW * 0.55, 0.010, 0.011 * hs, br.angle, stoneWall, stoneTop, false);
  }

  // 4. Extrude ward buildings
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role === "none" || role === "water" || role === "field") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);
    const elevBase = Math.max(0, (sim.elevation[i] ?? 0) * 0.018 * hs);

    if (role === "citadel") {
      // Raised stone terrace + monumental keep + 4 corner towers
      mb.box(cx, cz, 0.002, 0.068, 0.058, 0.018 * hs, 0.22, stoneWall, stoneTop, false);
      mb.box(cx, cz, 0.002 + 0.018 * hs, 0.036, 0.030, 0.082 * hs, 0.22, stoneWall, copperRoof, false);
      const offsets: Array<[number, number]> = [[-0.052, -0.042], [0.052, -0.042], [0.052, 0.042], [-0.052, 0.042]];
      for (const [ox, oz] of offsets) {
        const rx = cx + ox * Math.cos(0.22) - oz * Math.sin(0.22);
        const rz = cz + ox * Math.sin(0.22) + oz * Math.cos(0.22);
        mb.cylinder(rx, rz, 0.002, 0.013, 0.064 * hs, 8, stoneWall, copperRoof, true);
      }
      continue;
    }

    if (role === "cathedral") {
      // Cruciform nave + transept + tall golden bell spire
      const ang = (rand() - 0.5) * 0.6;
      mb.box(cx, cz, elevBase + 0.002, 0.052, 0.022, 0.062 * hs, ang, [0.64, 0.58, 0.52], copperRoof, true);
      mb.box(cx, cz, elevBase + 0.002, 0.022, 0.048, 0.060 * hs, ang, [0.64, 0.58, 0.52], copperRoof, true);
      mb.box(cx, cz, elevBase + 0.002, 0.016, 0.016, 0.125 * hs, ang, [0.68, 0.62, 0.55], spireGold, false);
      mb.cylinder(cx, cz, elevBase + 0.002 + 0.125 * hs, 0.014, 0.006, 6, spireGold, spireGold, true);
      continue;
    }

    if (role === "park") {
      // Cluster of 3D trees
      const inner = shrinkPolygon(poly, 0.62);
      for (let t = 0; t < Math.min(5, inner.length); t++) {
        const [tx, tz] = toWorldXZ(inner[t][0], inner[t][1]);
        mb.cylinder(tx, tz, elevBase + 0.002, 0.003, 0.012 * hs, 5, timberDark, timberDark, false);
        mb.cylinder(tx, tz, elevBase + 0.012 * hs, 0.013, 0.016 * hs, 7, foliageCol, foliageCol, true);
      }
      continue;
    }

    // Artisan, Noble, Market, Docks, Suburb: place 3–7 extruded buildings inside shrunk cell
    const shrunk = shrinkPolygon(poly, 0.72);
    const density = role === "artisan" || role === "market" ? 5 : role === "noble" ? 3 : role === "docks" ? 4 : 3;
    for (let k = 0; k < Math.min(density, shrunk.length); k++) {
      const pA = shrunk[k];
      const pB = shrunk[(k + 1) % shrunk.length];
      const mx = (pA[0] + pB[0] + cxPx) / 3;
      const my = (pA[1] + pB[1] + cyPx) / 3;
      if (sim.isWater([mx, my])) continue;
      const [bx, bz] = toWorldXZ(mx, my);
      const ang = Math.atan2(pB[1] - pA[1], pB[0] - pA[0]);

      const hw = role === "docks" ? 0.024 : role === "noble" ? 0.022 : 0.015 + rand() * 0.009;
      const hd = role === "docks" ? 0.015 : role === "noble" ? 0.018 : 0.012 + rand() * 0.008;
      const bh = (
        role === "noble" ? 0.036 + rand() * 0.024
        : role === "market" ? 0.028 + rand() * 0.018
        : role === "docks" ? 0.020 + rand() * 0.012
        : role === "suburb" ? 0.016 + rand() * 0.012
        : 0.024 + rand() * 0.022
      ) * hs;
      const roof = role === "docks"
        ? ([0.48, 0.42, 0.36] as [number, number, number])
        : CITY_ROOF_PALETTES[Math.floor(rand() * CITY_ROOF_PALETTES.length)];
      mb.box(bx, bz, elevBase + 0.002, hw, hd, bh, ang, plasterWall, roof, true);
    }
  }

  return mb.build();
}

/** Build a 3D cutaway architectural model from a FloorplanLayout. */
export function buildFloorplan3DMesh(layout: FloorplanLayout, heightScale = 1.0): MeshBuffer {
  const mb = new MeshBuilder();
  const hs = Math.max(0.3, Math.min(2.2, heightScale));
  const wallH = 0.085 * hs;
  const wallThick = 0.008;
  const stoneWall: [number, number, number] = [0.54, 0.48, 0.43];
  const stoneCap: [number, number, number] = [0.70, 0.64, 0.56];
  const timberCol: [number, number, number] = [0.56, 0.39, 0.25];
  const hearthCol: [number, number, number] = [0.42, 0.36, 0.33];
  const emberCol: [number, number, number] = [0.85, 0.42, 0.22];

  // Extrude 4 walls per room (leaving subtle gaps at door centers)
  const doorPts = layout.doors.map((d) => ({ x: d.x, y: d.y, w: d.w }));
  const hasDoorNear = (mx: number, my: number) =>
    doorPts.some((d) => Math.hypot(d.x - mx, d.y - my) < Math.max(24, d.w * 0.8));

  for (const room of layout.rooms) {
    if (room.isExteriorOpen) continue;
    const segs: Array<[number, number, number, number]> = [
      [room.x, room.y, room.x + room.w, room.y],
      [room.x + room.w, room.y, room.x + room.w, room.y + room.h],
      [room.x + room.w, room.y + room.h, room.x, room.y + room.h],
      [room.x, room.y + room.h, room.x, room.y],
    ];
    for (const [x0, y0, x1, y1] of segs) {
      // Split each wall into 3 subsegments so doors carve natural openings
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
        const h = hasDoorNear(mx, my) ? wallH * 0.28 : wallH;
        mb.box((ax + bx) * 0.5, (az + bz) * 0.5, 0.002, len * 0.5, wallThick, h, ang, stoneWall, stoneCap, false);
      }
    }
  }

  // Pillars
  for (const p of layout.pillars) {
    const [px, pz] = toWorldXZ(p.x, p.y);
    const r = Math.max(0.009, (p.r / W) * 2.0);
    mb.cylinder(px, pz, 0.002, r, wallH * 1.06, 8, stoneWall, stoneCap, false);
  }

  // Corner Turrets
  for (const t of layout.turrets) {
    const [tx, tz] = toWorldXZ(t.x, t.y);
    const r = Math.max(0.022, (t.r / W) * 2.0);
    mb.cylinder(tx, tz, 0.002, r, wallH * 1.25, 12, stoneWall, stoneCap, false);
  }

  // Hearths with warm glowing ember bed
  for (const h of layout.hearths) {
    const [hx, hz] = toWorldXZ(h.x + h.w * 0.5, h.y + h.h * 0.5);
    const hw = Math.max(0.016, (h.w / W));
    const hd = Math.max(0.012, (h.h / H) * 0.625);
    mb.box(hx, hz, 0.002, hw, hd, wallH * 0.72, 0, hearthCol, stoneCap, false);
    mb.box(hx, hz, 0.005, hw * 0.55, hd * 0.55, 0.014 * hs, 0, emberCol, emberCol, false);
  }

  // Stepped wooden staircases
  for (const st of layout.stairs) {
    const steps = 6;
    for (let s = 0; s < steps; s++) {
      const frac = (s + 0.5) / steps;
      const [sx, sz] = toWorldXZ(st.x + st.w * frac, st.y + st.h * 0.5);
      const sw = Math.max(0.006, (st.w / W) / steps);
      const sd = Math.max(0.012, (st.h / H) * 0.625);
      mb.box(sx, sz, 0.002, sw, sd, wallH * 0.78 * ((s + 1) / steps), 0, timberCol, timberCol, false);
    }
  }

  return mb.build();
}
