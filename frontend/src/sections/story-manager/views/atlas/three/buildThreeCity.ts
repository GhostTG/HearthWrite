import * as THREE from "three";
import { H, random, W } from "../engine";
import type { CitySimulation, WardRole } from "../citySim";
import type { SculptOp } from "../worldSculpt";
import { polygonCentroid, type Polygon } from "../voronoi";
import type { PbrTextureSet } from "./atlasPbrTextures";
import { InstanceBatcher } from "./instanceBatcher";

export type ThreeSceneResult = {
  group: THREE.Group;
  background?: THREE.CubeTexture | THREE.Color | null;
  update?: (timeSec: number, camera?: THREE.Camera, sunDir?: THREE.Vector3) => void;
  dispose: () => void;
};

type CityArchetype = "northern_timber" | "mediterranean" | "imperial_stone" | "harbor_cedar";

function toWorldXZ(px: number, py: number): [number, number] {
  return [(px / W - 0.5) * 2.0, (py / H - 0.5) * 1.25];
}

function distToSeg2D(px: number, pz: number, ax: number, az: number, bx: number, bz: number): number {
  const dx = bx - ax;
  const dz = bz - az;
  const lenSq = dx * dx + dz * dz;
  if (lenSq < 1e-6) return Math.hypot(px - ax, pz - az);
  const t = Math.max(0, Math.min(1, ((px - ax) * dx + (pz - az) * dz) / lenSq));
  return Math.hypot(px - (ax + dx * t), pz - (az + dz * t));
}

function shrinkPolygon(poly: Polygon, factor: number): Polygon {
  const [cx, cy] = polygonCentroid(poly);
  return poly.map(([x, y]) => [cx + (x - cx) * factor, cy + (y - cy) * factor]);
}

function polygonToShape(poly: Polygon): THREE.Shape | null {
  if (poly.length < 3) return null;
  const shape = new THREE.Shape();
  const [x0, z0] = toWorldXZ(poly[0][0], poly[0][1]);
  shape.moveTo(x0, -z0);
  for (let i = 1; i < poly.length; i++) {
    const [xi, zi] = toWorldXZ(poly[i][0], poly[i][1]);
    shape.lineTo(xi, -zi);
  }
  shape.closePath();
  return shape;
}

function addExtrudedShapesBatch(
  shapes: THREE.Shape[],
  depth: number,
  yBase: number,
  mat: THREE.Material,
  target: THREE.Group,
  disposables: Array<{ dispose: () => void }>,
): void {
  if (shapes.length === 0) return;
  const geo = new THREE.ExtrudeGeometry(shapes, { depth, bevelEnabled: false });
  geo.rotateX(-Math.PI / 2);
  disposables.push(geo);
  const m = new THREE.Mesh(geo, mat);
  m.position.y = yBase;
  m.receiveShadow = true;
  m.castShadow = false;
  target.add(m);
}

/**
 * Phase 3 — Native 3D City Diorama Builder:
 * - Own real 3D ground (countryside meadow, raised PBR cobblestone urban wards, 3D arterial roads,
 *   recessed reflective 3D river/harbor water) — ZERO 2D flat map pasted as the floor!
 * - 4 distinct architectural archetypes (Northern Timber, Mediterranean, Imperial Stone, Harbor Cedar)
 * - Real PCF soft shadows + strict spatial collision avoidance
 */
export function buildThreeCity(
  sim: CitySimulation,
  _unusedGroundCanvas: HTMLCanvasElement,
  pbr: PbrTextureSet,
  heightScale = 1.0,
  userOps?: SculptOp[],
): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const rand = random(`three-city-v2:${sim.style}:${sim.paletteIndex}:${Math.round(sim.coreX)}`);
  const hs = Math.max(0.4, Math.min(1.8, heightScale));

  const archetypes: CityArchetype[] = ["northern_timber", "mediterranean", "imperial_stone", "harbor_cedar"];
  const archetype: CityArchetype = archetypes[Math.floor(rand() * archetypes.length)];

  // 1. Native 3D Countryside Meadow Ground + Recessed Reflective 3D Water Plane
  const grassCol = archetype === "mediterranean" ? 0x5c623d : archetype === "harbor_cedar" ? 0x354634 : 0x3d4d32;
  const meadowGeo = new THREE.PlaneGeometry(4.2, 3.2);
  meadowGeo.rotateX(-Math.PI / 2);
  const meadowMat = new THREE.MeshStandardMaterial({ color: grassCol, roughness: 0.94, metalness: 0.02 });
  disposables.push(meadowGeo, meadowMat);
  const meadow = new THREE.Mesh(meadowGeo, meadowMat);
  meadow.position.y = -0.006;
  meadow.receiveShadow = true;
  group.add(meadow);

  const waterMat = new THREE.MeshStandardMaterial({
    color: archetype === "mediterranean" ? 0x22687e : 0x1e4c60,
    roughness: 0.22,
    metalness: 0.28,
  });
  const cobbleMat = new THREE.MeshStandardMaterial({
    color: archetype === "mediterranean" ? 0xc2b29c : 0x8b7e72,
    map: pbr.cobbleDiffuse,
    bumpMap: pbr.cobbleBump,
    bumpScale: 0.008,
    roughness: 0.86,
  });
  const roadMat = new THREE.MeshStandardMaterial({
    color: archetype === "mediterranean" ? 0xb5a188 : 0x72665a,
    map: pbr.cobbleDiffuse,
    bumpMap: pbr.cobbleBump,
    bumpScale: 0.006,
    roughness: 0.88,
  });
  const parkGrassMat = new THREE.MeshStandardMaterial({ color: 0x3e5e36, roughness: 0.90 });
  const fieldMat = new THREE.MeshStandardMaterial({ color: archetype === "mediterranean" ? 0x8c7b48 : 0x5d6438, roughness: 0.94 });
  disposables.push(waterMat, cobbleMat, roadMat, parkGrassMat, fieldMat);

  // Build batched 3D ground slabs for every ward cell (Cobblestone urban terraces, parks, fields, and recessed 3D water!)
  const waterShapes: THREE.Shape[] = [];
  const parkShapes: THREE.Shape[] = [];
  const fieldShapes: THREE.Shape[] = [];
  const urbanShapes: THREE.Shape[] = [];
  const citadelShapes: THREE.Shape[] = [];

  for (let i = 0; i < sim.cells.length; i++) {
    const role = sim.roles[i];
    const shape = polygonToShape(sim.cells[i]);
    if (!shape) continue;
    if (role === "water") {
      waterShapes.push(shape);
    } else if (role === "park") {
      parkShapes.push(shape);
    } else if (role === "field" || role === "none") {
      fieldShapes.push(shape);
    } else if (role === "citadel") {
      citadelShapes.push(shape);
    } else {
      urbanShapes.push(shape);
    }
  }
  addExtrudedShapesBatch(waterShapes, 0.004, -0.004, waterMat, group, disposables);
  addExtrudedShapesBatch(parkShapes, 0.006, -0.004, parkGrassMat, group, disposables);
  addExtrudedShapesBatch(fieldShapes, 0.003, -0.005, fieldMat, group, disposables);
  addExtrudedShapesBatch(urbanShapes, 0.006, -0.003, cobbleMat, group, disposables);
  addExtrudedShapesBatch(citadelShapes, 0.010, -0.003, cobbleMat, group, disposables);

  // Real 3D Arterial Cobblestone Roads & Instanced Architectural Parts
  const batcher = new InstanceBatcher();
  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 10);
  const unitCone = new THREE.ConeGeometry(1, 1, 10);
  const unitSphere = new THREE.SphereGeometry(1, 14, 12);
  const roofPrism = new THREE.ConeGeometry(0.72, 1, 4);
  roofPrism.rotateY(Math.PI / 4);
  disposables.push(unitBox, unitCyl, unitCone, unitSphere, roofPrism);

  const addMesh = (geo: THREE.BufferGeometry, mat: THREE.Material, x: number, y: number, z: number, sx: number, sy: number, sz: number, ry = 0, cast = true) => {
    batcher.add(geo, mat, x, y, z, sx, sy, sz, ry, cast, true);
  };

  for (const art of sim.arterials) {
    for (let p = 0; p < art.points.length - 1; p++) {
      const a = art.points[p], b = art.points[p + 1];
      if (sim.isWater([(a[0] + b[0]) * 0.5, (a[1] + b[1]) * 0.5])) continue;
      const [ax, az] = toWorldXZ(a[0], a[1]);
      const [bx, bz] = toWorldXZ(b[0], b[1]);
      const len = Math.hypot(bx - ax, bz - az);
      if (len < 0.003) continue;
      addMesh(unitBox, roadMat, (ax + bx) * 0.5, 0.004, (az + bz) * 0.5, len + 0.006, 0.0025, 0.018, -Math.atan2(bz - az, bx - ax), false);
    }
  }

  // Archetype-specific PBR Architectural Materials
  const stoneMat = new THREE.MeshStandardMaterial({
    color: archetype === "mediterranean" ? 0xdac8b0 : archetype === "imperial_stone" ? 0xc4bcb2 : 0xb5aa9e,
    map: pbr.stoneDiffuse,
    bumpMap: pbr.stoneBump,
    bumpScale: 0.008,
    roughness: 0.86,
  });
  const wallTint = archetype === "mediterranean" ? 0xf2e4d0 : archetype === "imperial_stone" ? 0xc8c0b6 : archetype === "harbor_cedar" ? 0xa69480 : 0xdccbb8;
  const wallMat = new THREE.MeshStandardMaterial({
    color: wallTint,
    map: pbr.timberWallDiffuse,
    emissive: new THREE.Color(0xffb454),
    emissiveMap: pbr.timberWallEmissive,
    emissiveIntensity: 0.78,
    roughness: 0.78,
  });
  const woodMat = new THREE.MeshStandardMaterial({ map: pbr.woodPlankDiffuse, bumpMap: pbr.woodPlankBump, bumpScale: 0.005, roughness: 0.84 });

  const roofPalettes: Record<CityArchetype, number[]> = {
    northern_timber: [0xb85c3a, 0x9c563a, 0x526270, 0x8a4834],
    mediterranean: [0xd46e42, 0xc47e48, 0xb85c3a, 0xde8e58],
    imperial_stone: [0x4c5c6b, 0x3f4c59, 0x62707c, 0x7a5c4a],
    harbor_cedar: [0x6e5440, 0x52626e, 0x8c5238, 0x4b5c52],
  };
  const roofMats = roofPalettes[archetype].map((hex) => new THREE.MeshStandardMaterial({
    color: hex,
    map: pbr.roofTileDiffuse,
    bumpMap: pbr.roofTileBump,
    bumpScale: 0.007,
    roughness: 0.72,
    metalness: 0.08,
  }));
  const copperRoofMat = new THREE.MeshStandardMaterial({ color: archetype === "imperial_stone" ? 0x547872 : 0xc2623e, map: pbr.roofTileDiffuse, bumpMap: pbr.roofTileBump, bumpScale: 0.007, roughness: 0.56, metalness: 0.24 });
  const slateRoofMat = new THREE.MeshStandardMaterial({ color: 0x4b5866, map: pbr.roofTileDiffuse, bumpMap: pbr.roofTileBump, bumpScale: 0.007, roughness: 0.68, metalness: 0.14 });
  const goldSpireMat = new THREE.MeshStandardMaterial({ color: 0xe6b86a, roughness: 0.30, metalness: 0.78 });
  const sailMat = new THREE.MeshStandardMaterial({ color: 0xf2e8d8, roughness: 0.82, side: THREE.DoubleSide });
  const foliageMat = new THREE.MeshStandardMaterial({ color: archetype === "mediterranean" ? 0x2e5430 : 0x355c35, roughness: 0.88 });
  disposables.push(stoneMat, wallMat, woodMat, ...roofMats, copperRoofMat, slateRoofMat, goldSpireMat, sailMat, foliageMat);

  // Spatial collision registry (pre-seeded with user-placed ops & clear_zones so procedural buildings/trees never clip!)
  const placed: Array<{ x: number; z: number; r: number }> = [];
  const wallSegsXZ: Array<[number, number, number, number]> = [];
  if (userOps?.length) {
    for (const op of userOps) {
      if (op.k === "blank") continue;
      if (op.pts && op.pts.length >= 2) {
        for (let i = 1; i < op.pts.length; i++) {
          wallSegsXZ.push([
            (op.pts[i - 1][0] - 0.5) * 2.0,
            (op.pts[i - 1][1] - 0.5) * 1.25,
            (op.pts[i][0] - 0.5) * 2.0,
            (op.pts[i][1] - 0.5) * 1.25,
          ]);
        }
        continue;
      }
      const wx = (op.x - 0.5) * 2.0;
      const wz = (op.y - 0.5) * 1.25;
      const wr = typeof op.w === "number" && typeof op.h === "number"
        ? Math.hypot(op.w, op.h * 0.625)
        : Math.max(0.032, op.r * (op.k === "clear_zone" ? 1.7 : 1.25));
      placed.push({ x: wx, z: wz, r: wr });
    }
  }
  const canPlace = (x: number, z: number, r: number, wallPad = 0.013): boolean => {
    for (const p of placed) {
      if (Math.hypot(x - p.x, z - p.z) < p.r + r + 0.005) return false;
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

  // 2. Fortified Curtain Walls & Bastions
  const bastionSet = new Set<string>();
  for (const [a, b] of sim.wallEdges) {
    const [ax, az] = toWorldXZ(a[0], a[1]);
    const [bx, bz] = toWorldXZ(b[0], b[1]);
    const dx = bx - ax, dz = bz - az;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    wallSegsXZ.push([ax, az, bx, bz]);
    const angle = -Math.atan2(dz, dx);
    const wh = 0.032 * hs;
    addMesh(unitBox, stoneMat, (ax + bx) * 0.5, 0.003 + wh * 0.5, (az + bz) * 0.5, len, wh, 0.013, angle);

    const merlons = Math.max(2, Math.floor(len / 0.018));
    for (let m = 0; m < merlons; m++) {
      const f = (m + 0.5) / merlons;
      addMesh(unitBox, stoneMat, ax + dx * f, 0.003 + wh + 0.0035 * hs, az + dz * f, 0.007, 0.007 * hs, 0.014, angle);
    }

    for (const [vx, vz] of [[ax, az], [bx, bz]]) {
      const key = `${Math.round(vx * 50)},${Math.round(vz * 50)}`;
      if (!bastionSet.has(key)) {
        bastionSet.add(key);
        const th = 0.046 * hs;
        addMesh(unitCyl, stoneMat, vx, 0.003 + th * 0.5, vz, 0.013, th, 0.013);
        if (archetype === "mediterranean") {
          addMesh(unitCyl, stoneMat, vx, 0.003 + th + 0.004, vz, 0.015, 0.007, 0.015);
        } else {
          addMesh(unitCone, slateRoofMat, vx, 0.003 + th + 0.012 * hs, vz, 0.016, 0.024 * hs, 0.016);
        }
        placed.push({ x: vx, z: vz, r: 0.016 });
      }
    }
  }

  // 3. Harbor Piers & Sailboats
  for (const pier of sim.piers) {
    const [sx, sz] = toWorldXZ(pier.start[0], pier.start[1]);
    const [ex, ez] = toWorldXZ(pier.end[0], pier.end[1]);
    const dx = ex - sx, dz = ez - sz;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    const angle = -Math.atan2(dz, dx);
    addMesh(unitBox, woodMat, (sx + ex) * 0.5, 0.005, (sz + ez) * 0.5, len, 0.003, 0.011, angle);
    for (let p = 0.2; p <= 0.95; p += 0.25) {
      addMesh(unitCyl, woodMat, sx + dx * p, 0.001, sz + dz * p, 0.0022, 0.010, 0.0022);
    }
    const perpX = -dz / len, perpZ = dx / len;
    const bx = ex + perpX * 0.019, bz = ez + perpZ * 0.019;
    addMesh(unitBox, woodMat, bx, 0.002, bz, 0.024, 0.006, 0.009, angle);
    addMesh(unitCyl, woodMat, bx, 0.016 * hs, bz, 0.0012, 0.028 * hs, 0.0012);
    addMesh(unitCone, sailMat, bx, 0.017 * hs, bz, 0.012, 0.024 * hs, 0.002, angle);
  }

  // 4. Bridges
  for (const br of sim.bridges) {
    const [bx, bz] = toWorldXZ(br.p[0], br.p[1]);
    const spanW = (br.span / W) * 2.0;
    addMesh(unitBox, stoneMat, bx, 0.005 * hs, bz, spanW * 1.1, 0.011 * hs, 0.020, -br.angle);
    placed.push({ x: bx, z: bz, r: spanW * 0.45 });
  }

  // 5A. Citadel & Cathedral (archetype-styled: domed Imperial/Mediterranean vs spired Gothic!)
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role !== "citadel" && role !== "cathedral") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);

    if (role === "citadel") {
      if (!canPlace(cx, cz, 0.055, 0.008)) continue;
      const ang = 0.22;
      const baseH = 0.018 * hs;
      const keepH = 0.072 * hs;
      addMesh(unitBox, stoneMat, cx, 0.006 + baseH * 0.5, cz, 0.128, baseH, 0.104, ang);
      addMesh(unitBox, stoneMat, cx, 0.006 + baseH + keepH * 0.5, cz, 0.068, keepH, 0.056, ang);
      if (archetype === "imperial_stone" || archetype === "mediterranean") {
        addMesh(unitSphere, copperRoofMat, cx, 0.006 + baseH + keepH, cz, 0.028, 0.024 * hs, 0.028);
      } else {
        addMesh(unitBox, copperRoofMat, cx, 0.006 + baseH + keepH + 0.003, cz, 0.064, 0.006, 0.052, ang);
      }
      const ca = Math.cos(-ang), sa = Math.sin(-ang);
      for (const [ox, oz] of [[-0.050, -0.040], [0.050, -0.040], [0.050, 0.040], [-0.050, 0.040]]) {
        const tx = cx + ox * ca - oz * sa, tz = cz + ox * sa + oz * ca;
        const th = 0.064 * hs;
        addMesh(unitCyl, stoneMat, tx, 0.006 + th * 0.5, tz, 0.014, th, 0.014);
        addMesh(unitCone, copperRoofMat, tx, 0.006 + th + 0.015 * hs, tz, 0.018, 0.030 * hs, 0.018);
      }
      placed.push({ x: cx, z: cz, r: 0.088 });
    } else if (role === "cathedral") {
      if (!canPlace(cx, cz, 0.048, 0.008)) continue;
      const ang = (rand() - 0.5) * 0.5;
      const navH = 0.052 * hs;
      addMesh(unitBox, stoneMat, cx, 0.004 + navH * 0.5, cz, 0.104, navH, 0.042, ang);
      addMesh(unitBox, stoneMat, cx, 0.004 + navH * 0.5, cz, 0.042, navH, 0.092, ang);
      if (archetype === "mediterranean" || archetype === "imperial_stone") {
        addMesh(unitSphere, goldSpireMat, cx, 0.004 + navH + 0.012 * hs, cz, 0.032, 0.036 * hs, 0.032);
      } else {
        addMesh(roofPrism, slateRoofMat, cx, 0.004 + navH + 0.016 * hs, cz, 0.108, 0.032 * hs, 0.048, ang);
        addMesh(roofPrism, slateRoofMat, cx, 0.004 + navH + 0.016 * hs, cz, 0.048, 0.032 * hs, 0.096, ang);
        const spH = 0.098 * hs;
        addMesh(unitBox, stoneMat, cx, 0.004 + spH * 0.5, cz, 0.032, spH, 0.032, ang);
        addMesh(unitCone, goldSpireMat, cx, 0.004 + spH + 0.022 * hs, cz, 0.018, 0.044 * hs, 0.018);
      }
      placed.push({ x: cx, z: cz, r: 0.070 });
    }
  }

  // 5B. Parks & Archetype-Varied Collision-Free Buildings
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role === "none" || role === "water" || role === "field" || role === "citadel" || role === "cathedral") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);

    if (role === "park") {
      if (canPlace(cx, cz, 0.020, 0.010)) {
        addMesh(unitCyl, stoneMat, cx, 0.006, cz, 0.016, 0.008, 0.016);
        addMesh(unitCyl, waterMat, cx, 0.008, cz, 0.013, 0.005, 0.013);
        addMesh(unitCyl, stoneMat, cx, 0.015, cz, 0.0045, 0.016, 0.0045);
        placed.push({ x: cx, z: cz, r: 0.022 });
      }
      const inner = shrinkPolygon(poly, 0.66);
      for (let t = 0; t < Math.min(6, inner.length); t++) {
        const [tx, tz] = toWorldXZ(inner[t][0], inner[t][1]);
        if (!canPlace(tx, tz, 0.014, 0.008) || sim.isWater(inner[t])) continue;
        addMesh(unitCyl, woodMat, tx, 0.008 * hs, tz, 0.0026, 0.012 * hs, 0.0026);
        if (archetype === "mediterranean") {
          // Tall slender Italian cypress tree
          addMesh(unitCone, foliageMat, tx, 0.024 * hs, tz, 0.007, 0.032 * hs, 0.007);
        } else {
          addMesh(unitCone, foliageMat, tx, 0.019 * hs, tz, 0.013, 0.018 * hs, 0.013);
          addMesh(unitCone, foliageMat, tx, 0.028 * hs, tz, 0.0095, 0.015 * hs, 0.0095);
        }
        placed.push({ x: tx, z: tz, r: 0.015 });
      }
      continue;
    }

    const shrunk = shrinkPolygon(poly, 0.72);
    const density = role === "artisan" || role === "market" ? 5 : role === "noble" ? 3 : role === "docks" ? 4 : 3;
    for (let k = 0; k < Math.min(density, shrunk.length); k++) {
      const pA = shrunk[k], pB = shrunk[(k + 1) % shrunk.length];
      const mx = (pA[0] + pB[0] + cxPx) / 3;
      const my = (pA[1] + pB[1] + cyPx) / 3;
      const [bx, bz] = toWorldXZ(mx, my);
      const ang = -Math.atan2(pB[1] - pA[1], pB[0] - pA[0]);

      const w = role === "docks" ? 0.040 : role === "noble" ? 0.042 : 0.026 + rand() * 0.016;
      const d = role === "docks" ? 0.026 : role === "noble" ? 0.032 : 0.020 + rand() * 0.012;
      const boundR = Math.hypot(w * 0.5, d * 0.5) * 1.12;
      if (!footprintClearOfWater(mx, my, boundR * W * 0.55)) continue;
      if (!canPlace(bx, bz, boundR, 0.013)) continue;

      const bh = (
        role === "noble" ? 0.038 + rand() * 0.020
        : archetype === "imperial_stone" ? 0.032 + rand() * 0.020
        : role === "market" ? 0.028 + rand() * 0.014
        : role === "docks" ? 0.022 + rand() * 0.010
        : role === "suburb" ? 0.018 + rand() * 0.009
        : 0.026 + rand() * 0.016
      ) * hs;
      const rMat = roofMats[Math.floor(rand() * roofMats.length)];
      const plinthH = Math.min(0.008, bh * 0.22);

      addMesh(unitBox, stoneMat, bx, 0.003 + plinthH * 0.5, bz, w * 1.06, plinthH, d * 1.06, ang);
      addMesh(unitBox, archetype === "imperial_stone" ? stoneMat : wallMat, bx, 0.003 + plinthH + (bh - plinthH) * 0.5, bz, w, bh - plinthH, d, ang);

      if (archetype === "mediterranean" && rand() < 0.45) {
        // Flat sunlit terrace roof with stone parapet
        addMesh(unitBox, rMat, bx, 0.003 + bh + 0.0025, bz, w * 1.04, 0.005, d * 1.04, ang);
      } else {
        const roofH = Math.min(w, d) * (archetype === "mediterranean" ? 0.36 : 0.68);
        addMesh(roofPrism, rMat, bx, 0.003 + bh + roofH * 0.5 - 0.001, bz, w * 1.12, roofH, d * 1.12, ang);
      }
      if (rand() > 0.38) {
        addMesh(unitBox, stoneMat, bx + Math.cos(-ang) * w * 0.25, 0.003 + bh + 0.012, bz + Math.sin(-ang) * w * 0.25, 0.0055, 0.018, 0.0055, ang);
      }
      placed.push({ x: bx, z: bz, r: boundR });
    }
  }

  batcher.build(group, disposables);

  return {
    group,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
