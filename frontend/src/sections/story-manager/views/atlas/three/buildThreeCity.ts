import * as THREE from "three";
import { H, random, W } from "../engine";
import type { CitySimulation, WardRole } from "../citySim";
import { polygonCentroid, type Polygon } from "../voronoi";
import type { PbrTextureSet } from "./atlasPbrTextures";

export type ThreeSceneResult = {
  group: THREE.Group;
  update?: (timeSec: number) => void;
  dispose: () => void;
};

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

/**
 * Phase 3 — Tier 2 3D City Diorama Builder (Townscaper / Tiny Glade PBR quality):
 * - Real PCF soft shadows cast by every townhouse, keep, cathedral, wall & tree
 * - PBR stone masonry, half-timber plaster + glowing dusk windows, tiled roofs
 * - Strict spatial collision avoidance (zero clipped houses, zero wall overlap)
 */
export function buildThreeCity(
  sim: CitySimulation,
  groundCanvas: HTMLCanvasElement,
  pbr: PbrTextureSet,
  heightScale = 1.0,
): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const rand = random(`three-city-v1:${sim.style}:${sim.paletteIndex}:${Math.round(sim.coreX)}`);
  const hs = Math.max(0.4, Math.min(1.8, heightScale));

  // 1. Ground plane carrying the 2D cobblestone/river/harbor canvas + receiving real shadows!
  const groundTex = new THREE.CanvasTexture(groundCanvas);
  groundTex.colorSpace = THREE.SRGBColorSpace;
  groundTex.anisotropy = 4;
  groundTex.needsUpdate = true;
  const groundGeo = new THREE.PlaneGeometry(2.0, 1.25);
  groundGeo.rotateX(-Math.PI / 2);
  const groundMat = new THREE.MeshStandardMaterial({
    map: groundTex,
    roughness: 0.82,
    metalness: 0.08,
  });
  disposables.push(groundTex, groundGeo, groundMat);
  const groundMesh = new THREE.Mesh(groundGeo, groundMat);
  groundMesh.receiveShadow = true;
  group.add(groundMesh);

  // Shared PBR Materials
  const stoneMat = new THREE.MeshStandardMaterial({
    map: pbr.stoneDiffuse,
    bumpMap: pbr.stoneBump,
    bumpScale: 0.008,
    roughness: 0.88,
    metalness: 0.04,
  });
  const wallMat = new THREE.MeshStandardMaterial({
    map: pbr.timberWallDiffuse,
    emissive: new THREE.Color(0xffb454),
    emissiveMap: pbr.timberWallEmissive,
    emissiveIntensity: 0.85,
    roughness: 0.80,
    metalness: 0.02,
  });
  const woodMat = new THREE.MeshStandardMaterial({
    map: pbr.woodPlankDiffuse,
    bumpMap: pbr.woodPlankBump,
    bumpScale: 0.005,
    roughness: 0.84,
  });
  const roofColors = [0xb85c3a, 0x9c563a, 0x526270, 0xa87644, 0x8a4834];
  const roofMats = roofColors.map((hex) => new THREE.MeshStandardMaterial({
    color: hex,
    map: pbr.roofTileDiffuse,
    bumpMap: pbr.roofTileBump,
    bumpScale: 0.007,
    roughness: 0.72,
    metalness: 0.08,
  }));
  const copperRoofMat = new THREE.MeshStandardMaterial({ color: 0xc2623e, map: pbr.roofTileDiffuse, bumpMap: pbr.roofTileBump, bumpScale: 0.007, roughness: 0.58, metalness: 0.22 });
  const slateRoofMat = new THREE.MeshStandardMaterial({ color: 0x4b5866, map: pbr.roofTileDiffuse, bumpMap: pbr.roofTileBump, bumpScale: 0.007, roughness: 0.68, metalness: 0.14 });
  const goldSpireMat = new THREE.MeshStandardMaterial({ color: 0xe6b86a, roughness: 0.32, metalness: 0.75 });
  const sailMat = new THREE.MeshStandardMaterial({ color: 0xf2e8d8, roughness: 0.82, side: THREE.DoubleSide });
  const foliageMat = new THREE.MeshStandardMaterial({ color: 0x355c35, roughness: 0.88 });
  const waterFountainMat = new THREE.MeshStandardMaterial({ color: 0x3c7d96, roughness: 0.18, metalness: 0.35 });
  disposables.push(stoneMat, wallMat, woodMat, ...roofMats, copperRoofMat, slateRoofMat, goldSpireMat, sailMat, foliageMat, waterFountainMat);

  // Shared Geometries
  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 10);
  const unitCone = new THREE.ConeGeometry(1, 1, 10);
  const roofPrism = new THREE.ConeGeometry(0.72, 1, 4);
  roofPrism.rotateY(Math.PI / 4);
  disposables.push(unitBox, unitCyl, unitCone, roofPrism);

  const addMesh = (geo: THREE.BufferGeometry, mat: THREE.Material, x: number, y: number, z: number, sx: number, sy: number, sz: number, ry = 0) => {
    const m = new THREE.Mesh(geo, mat);
    m.position.set(x, y, z);
    m.scale.set(sx, sy, sz);
    m.rotation.y = ry;
    m.castShadow = true;
    m.receiveShadow = true;
    group.add(m);
    return m;
  };

  // Spatial collision registry (prevents ANY house from overlapping walls, keeps, cathedrals, or other houses)
  const placed: Array<{ x: number; z: number; r: number }> = [];
  const wallSegsXZ: Array<[number, number, number, number]> = [];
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

  // 2. Fortified Curtain Walls with real crenellated merlons & conical drum towers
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
    addMesh(unitBox, stoneMat, (ax + bx) * 0.5, wh * 0.5, (az + bz) * 0.5, len, wh, 0.013, angle);

    const merlons = Math.max(2, Math.floor(len / 0.018));
    for (let m = 0; m < merlons; m++) {
      const f = (m + 0.5) / merlons;
      addMesh(unitBox, stoneMat, ax + dx * f, wh + 0.0035 * hs, az + dz * f, 0.007, 0.007 * hs, 0.014, angle);
    }

    for (const [vx, vz] of [[ax, az], [bx, bz]]) {
      const key = `${Math.round(vx * 50)},${Math.round(vz * 50)}`;
      if (!bastionSet.has(key)) {
        bastionSet.add(key);
        const th = 0.046 * hs;
        addMesh(unitCyl, stoneMat, vx, th * 0.5, vz, 0.013, th, 0.013);
        addMesh(unitCone, slateRoofMat, vx, th + 0.012 * hs, vz, 0.016, 0.024 * hs, 0.016);
        placed.push({ x: vx, z: vz, r: 0.016 });
      }
    }
  }

  // 3. Harbor Piers with pilings, cargo crates & moored sailboats
  for (const pier of sim.piers) {
    const [sx, sz] = toWorldXZ(pier.start[0], pier.start[1]);
    const [ex, ez] = toWorldXZ(pier.end[0], pier.end[1]);
    const dx = ex - sx, dz = ez - sz;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    const angle = -Math.atan2(dz, dx);
    addMesh(unitBox, woodMat, (sx + ex) * 0.5, 0.006, (sz + ez) * 0.5, len, 0.003, 0.011, angle);
    for (let p = 0.2; p <= 0.95; p += 0.25) {
      addMesh(unitCyl, woodMat, sx + dx * p, 0.004, sz + dz * p, 0.0022, 0.009, 0.0022);
    }
    // Sailboat moored beside pier
    const perpX = -dz / len, perpZ = dx / len;
    const bx = ex + perpX * 0.019, bz = ez + perpZ * 0.019;
    addMesh(unitBox, woodMat, bx, 0.004, bz, 0.024, 0.006, 0.009, angle);
    addMesh(unitCyl, woodMat, bx, 0.018 * hs, bz, 0.0012, 0.028 * hs, 0.0012);
    addMesh(unitCone, sailMat, bx, 0.019 * hs, bz, 0.012, 0.024 * hs, 0.002, angle);
  }

  // 4. Arched Stone Bridges
  for (const br of sim.bridges) {
    const [bx, bz] = toWorldXZ(br.p[0], br.p[1]);
    const spanW = (br.span / W) * 2.0;
    addMesh(unitBox, stoneMat, bx, 0.006 * hs, bz, spanW * 1.1, 0.011 * hs, 0.020, -br.angle);
    placed.push({ x: bx, z: bz, r: spanW * 0.45 });
  }

  // 5A. Monumental Landmarks FIRST (Citadel & Cathedral)
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role !== "citadel" && role !== "cathedral") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);

    if (role === "citadel") {
      const ang = 0.22;
      const baseH = 0.018 * hs;
      const keepH = 0.072 * hs;
      addMesh(unitBox, stoneMat, cx, baseH * 0.5, cz, 0.128, baseH, 0.104, ang);
      addMesh(unitBox, stoneMat, cx, baseH + keepH * 0.5, cz, 0.068, keepH, 0.056, ang);
      addMesh(unitBox, copperRoofMat, cx, baseH + keepH + 0.003, cz, 0.064, 0.006, 0.052, ang);
      const ca = Math.cos(-ang), sa = Math.sin(-ang);
      for (const [ox, oz] of [[-0.050, -0.040], [0.050, -0.040], [0.050, 0.040], [-0.050, 0.040]]) {
        const tx = cx + ox * ca - oz * sa;
        const tz = cz + ox * sa + oz * ca;
        const th = 0.064 * hs;
        addMesh(unitCyl, stoneMat, tx, th * 0.5, tz, 0.014, th, 0.014);
        addMesh(unitCone, copperRoofMat, tx, th + 0.015 * hs, tz, 0.018, 0.030 * hs, 0.018);
      }
      placed.push({ x: cx, z: cz, r: 0.088 });
    } else if (role === "cathedral") {
      const ang = (rand() - 0.5) * 0.5;
      const navH = 0.052 * hs;
      addMesh(unitBox, stoneMat, cx, navH * 0.5, cz, 0.104, navH, 0.042, ang);
      addMesh(roofPrism, slateRoofMat, cx, navH + 0.016 * hs, cz, 0.108, 0.032 * hs, 0.048, ang);
      addMesh(unitBox, stoneMat, cx, navH * 0.5, cz, 0.042, navH, 0.092, ang);
      addMesh(roofPrism, slateRoofMat, cx, navH + 0.016 * hs, cz, 0.048, 0.032 * hs, 0.096, ang);
      const spH = 0.098 * hs;
      addMesh(unitBox, stoneMat, cx, spH * 0.5, cz, 0.032, spH, 0.032, ang);
      addMesh(unitCone, goldSpireMat, cx, spH + 0.022 * hs, cz, 0.018, 0.044 * hs, 0.018);
      placed.push({ x: cx, z: cz, r: 0.070 });
    }
  }

  // 5B. Parks & Collision-Free Detailed Medieval Townhouses
  for (let i = 0; i < sim.cells.length; i++) {
    const role: WardRole = sim.roles[i];
    if (role === "none" || role === "water" || role === "field" || role === "citadel" || role === "cathedral") continue;
    const poly = sim.cells[i];
    if (poly.length < 3) continue;
    const [cxPx, cyPx] = polygonCentroid(poly);
    const [cx, cz] = toWorldXZ(cxPx, cyPx);

    if (role === "park") {
      if (canPlace(cx, cz, 0.020, 0.010)) {
        addMesh(unitCyl, stoneMat, cx, 0.004, cz, 0.016, 0.008, 0.016);
        addMesh(unitCyl, waterFountainMat, cx, 0.006, cz, 0.013, 0.005, 0.013);
        addMesh(unitCyl, stoneMat, cx, 0.013, cz, 0.0045, 0.016, 0.0045);
        placed.push({ x: cx, z: cz, r: 0.022 });
      }
      const inner = shrinkPolygon(poly, 0.66);
      for (let t = 0; t < Math.min(6, inner.length); t++) {
        const [tx, tz] = toWorldXZ(inner[t][0], inner[t][1]);
        if (!canPlace(tx, tz, 0.014, 0.008) || sim.isWater(inner[t])) continue;
        addMesh(unitCyl, woodMat, tx, 0.006 * hs, tz, 0.0026, 0.012 * hs, 0.0026);
        addMesh(unitCone, foliageMat, tx, 0.017 * hs, tz, 0.013, 0.018 * hs, 0.013);
        addMesh(unitCone, foliageMat, tx, 0.026 * hs, tz, 0.0095, 0.015 * hs, 0.0095);
        placed.push({ x: tx, z: tz, r: 0.015 });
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
      const ang = -Math.atan2(pB[1] - pA[1], pB[0] - pA[0]);

      const w = role === "docks" ? 0.040 : role === "noble" ? 0.040 : 0.026 + rand() * 0.016;
      const d = role === "docks" ? 0.026 : role === "noble" ? 0.030 : 0.020 + rand() * 0.012;
      const boundR = Math.hypot(w * 0.5, d * 0.5) * 1.12;
      if (!footprintClearOfWater(mx, my, boundR * W * 0.55)) continue;
      if (!canPlace(bx, bz, boundR, 0.013)) continue;

      const bh = (
        role === "noble" ? 0.036 + rand() * 0.018
        : role === "market" ? 0.028 + rand() * 0.014
        : role === "docks" ? 0.022 + rand() * 0.010
        : role === "suburb" ? 0.018 + rand() * 0.009
        : 0.026 + rand() * 0.016
      ) * hs;
      const rMat = roofMats[Math.floor(rand() * roofMats.length)];
      const plinthH = Math.min(0.008, bh * 0.22);

      // Stone foundation plinth
      addMesh(unitBox, stoneMat, bx, plinthH * 0.5, bz, w * 1.06, plinthH, d * 1.06, ang);
      // Half-timber story with warm glowing mullioned windows
      addMesh(unitBox, wallMat, bx, plinthH + (bh - plinthH) * 0.5, bz, w, bh - plinthH, d, ang);
      // Overhanging pitched shingled roof
      const roofH = Math.min(w, d) * 0.65;
      addMesh(roofPrism, rMat, bx, bh + roofH * 0.5 - 0.001, bz, w * 1.12, roofH, d * 1.12, ang);
      // Stone chimney
      if (rand() > 0.35) {
        addMesh(unitBox, stoneMat, bx + Math.cos(-ang) * w * 0.25, bh + roofH * 0.55, bz + Math.sin(-ang) * w * 0.25, 0.0055, roofH * 0.85, 0.0055, ang);
      }
      placed.push({ x: bx, z: bz, r: boundR });
    }
  }

  return {
    group,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
