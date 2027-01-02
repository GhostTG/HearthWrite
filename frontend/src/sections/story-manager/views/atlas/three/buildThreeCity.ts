import * as THREE from "three";
import { H, random, W } from "../engine";
import type { CitySimulation, WardRole } from "../citySim";
import type { WorldSetting } from "../mapModel";
import type { SculptOp } from "../worldSculpt";
import { polygonCentroid, type Polygon } from "../voronoi";
import {
  getAtlasPbrGenreProfile,
  normalizePbrGenre,
  type PbrGenre,
  type PbrTextureSet,
} from "./atlasPbrTextures";
import { InstanceBatcher } from "./instanceBatcher";

export type ThreeSceneResult = {
  group: THREE.Group;
  background?: THREE.CubeTexture | THREE.Color | null;
  update?: (timeSec: number, camera?: THREE.Camera, sunDir?: THREE.Vector3) => void;
  dispose: () => void;
};

type CityArchetype = "northern_timber" | "mediterranean" | "imperial_stone" | "harbor_cedar";

export type CityArchitectureProfile = {
  genre: PbrGenre;
  roofStyle: "pitched" | "mansard" | "flat_tower" | "stepped_arcology" | "scrap_compound";
  perimeterStyle: "medieval_wall" | "granite_rampart" | "concrete_barrier" | "energy_bulkhead" | "scrap_palisade";
  landmarkStyle: "castle_cathedral" | "palace_basilica" | "civic_skyscraper" | "arcology_dome" | "scrap_stronghold";
  heightMultiplier: number;
  hasChimneys: boolean;
  hasSails: boolean;
};

export function cityArchitectureProfileOf(setting?: WorldSetting): CityArchitectureProfile {
  const genre = normalizePbrGenre(setting);
  if (genre === "contemporary") {
    return {
      genre,
      roofStyle: "flat_tower",
      perimeterStyle: "concrete_barrier",
      landmarkStyle: "civic_skyscraper",
      heightMultiplier: 1.85,
      hasChimneys: false,
      hasSails: false,
    };
  }
  if (genre === "scifi") {
    return {
      genre,
      roofStyle: "stepped_arcology",
      perimeterStyle: "energy_bulkhead",
      landmarkStyle: "arcology_dome",
      heightMultiplier: 2.05,
      hasChimneys: false,
      hasSails: false,
    };
  }
  if (genre === "post_apoc") {
    return {
      genre,
      roofStyle: "scrap_compound",
      perimeterStyle: "scrap_palisade",
      landmarkStyle: "scrap_stronghold",
      heightMultiplier: 0.92,
      hasChimneys: false,
      hasSails: false,
    };
  }
  if (genre === "historical") {
    return {
      genre,
      roofStyle: "mansard",
      perimeterStyle: "granite_rampart",
      landmarkStyle: "palace_basilica",
      heightMultiplier: 1.18,
      hasChimneys: true,
      hasSails: true,
    };
  }
  return {
    genre: "fantasy",
    roofStyle: "pitched",
    perimeterStyle: "medieval_wall",
    landmarkStyle: "castle_cathedral",
    heightMultiplier: 1.0,
    hasChimneys: true,
    hasSails: true,
  };
}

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
 * Native 3D City Diorama Builder with 5-Genre PBR Materials & Authentic Architecture:
 * - Fantasy: Northern Timber, Mediterranean, Imperial Stone & Harbor Cedar medieval districts
 * - Historical: Dressed granite & brick/plaster townhouses with mansard slate roofs
 * - Contemporary: Glass curtain-wall skyscrapers, flat tar-gravel roofs & asphalt avenues
 * - Sci-Fi: Metallic alloy stepped arcologies, glowing cyan/amber bands & carbon-hex decks
 * - Post-Apoc: Salvage scrap compounds, rusted corrugated roofs & fissured tarmac
 */
export function buildThreeCity(
  sim: CitySimulation,
  _unusedGroundCanvas: HTMLCanvasElement,
  pbr: PbrTextureSet,
  heightScale = 1.0,
  userOps?: SculptOp[],
  setting?: WorldSetting,
  detailScale = 1.0,
): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const genre = normalizePbrGenre(setting ?? pbr.setting);
  const pbrProfile = getAtlasPbrGenreProfile(genre);
  const arch = cityArchitectureProfileOf(genre);
  const rand = random(`three-city-v3:${genre}:${sim.style}:${sim.paletteIndex}:${Math.round(sim.coreX)}`);
  const hs = Math.max(0.4, Math.min(1.8, heightScale));
  const detail = Math.max(0.5, Math.min(1.0, detailScale));

  const archetypes: CityArchetype[] = ["northern_timber", "mediterranean", "imperial_stone", "harbor_cedar"];
  const archetype: CityArchetype = archetypes[Math.floor(rand() * archetypes.length)];
  const isFantasy = genre === "fantasy";

  // 1. Native 3D Countryside / Wasteland / Deck Ground + Recessed Reflective 3D Water Plane
  const grassCol = isFantasy
    ? (archetype === "mediterranean" ? 0x5c623d : archetype === "harbor_cedar" ? 0x354634 : 0x3d4d32)
    : pbrProfile.meadowHex;
  const meadowGeo = new THREE.PlaneGeometry(4.2, 3.2);
  meadowGeo.rotateX(-Math.PI / 2);
  const meadowMat = new THREE.MeshStandardMaterial({ color: grassCol, roughness: 0.94, metalness: genre === "scifi" ? 0.25 : 0.02 });
  disposables.push(meadowGeo, meadowMat);
  const meadow = new THREE.Mesh(meadowGeo, meadowMat);
  meadow.position.y = -0.006;
  meadow.receiveShadow = true;
  group.add(meadow);

  const waterMat = new THREE.MeshStandardMaterial({
    color: isFantasy && archetype === "mediterranean" ? 0x22687e : pbrProfile.waterHex,
    roughness: genre === "post_apoc" ? 0.44 : 0.20,
    metalness: genre === "post_apoc" ? 0.14 : 0.30,
  });
  const cobbleMat = new THREE.MeshStandardMaterial({
    color: isFantasy && archetype === "mediterranean" ? 0xc2b29c : pbrProfile.groundTintHex,
    map: pbr.cobbleDiffuse,
    bumpMap: pbr.cobbleBump,
    bumpScale: 0.008,
    roughnessMap: pbr.groundRoughness ?? null,
    roughness: pbrProfile.groundRoughness,
    metalness: pbrProfile.groundMetalness,
  });
  const roadMat = new THREE.MeshStandardMaterial({
    color: isFantasy && archetype === "mediterranean" ? 0xb5a188 : pbrProfile.roadTintHex,
    map: pbr.cobbleDiffuse,
    bumpMap: pbr.cobbleBump,
    bumpScale: 0.006,
    roughnessMap: pbr.groundRoughness ?? null,
    roughness: pbrProfile.groundRoughness,
    metalness: pbrProfile.groundMetalness,
  });
  const parkGrassMat = new THREE.MeshStandardMaterial({ color: pbrProfile.foliageHex, roughness: 0.90 });
  const fieldMat = new THREE.MeshStandardMaterial({
    color: isFantasy && archetype === "mediterranean" ? 0x8c7b48 : pbrProfile.fieldHex,
    roughness: 0.94,
  });
  disposables.push(waterMat, cobbleMat, roadMat, parkGrassMat, fieldMat);

  const waterShapes: THREE.Shape[] = [];
  const parkShapes: THREE.Shape[] = [];
  const fieldShapes: THREE.Shape[] = [];
  const urbanShapes: THREE.Shape[] = [];
  const citadelShapes: THREE.Shape[] = [];

  for (let i = 0; i < sim.cells.length; i++) {
    const role = sim.roles[i];
    const shape = polygonToShape(sim.cells[i]);
    if (!shape) continue;
    if (role === "water") waterShapes.push(shape);
    else if (role === "park") parkShapes.push(shape);
    else if (role === "field" || role === "none") fieldShapes.push(shape);
    else if (role === "citadel") citadelShapes.push(shape);
    else urbanShapes.push(shape);
  }
  addExtrudedShapesBatch(waterShapes, 0.004, -0.004, waterMat, group, disposables);
  addExtrudedShapesBatch(parkShapes, 0.006, -0.004, parkGrassMat, group, disposables);
  addExtrudedShapesBatch(fieldShapes, 0.003, -0.005, fieldMat, group, disposables);
  addExtrudedShapesBatch(urbanShapes, 0.006, -0.003, cobbleMat, group, disposables);
  addExtrudedShapesBatch(citadelShapes, 0.010, -0.003, cobbleMat, group, disposables);

  // Instanced Architectural Parts (lighter radial segments on low GPU tier)
  const segs = detail < 0.75 ? 7 : 10;
  const batcher = new InstanceBatcher();
  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, segs);
  const unitCone = new THREE.ConeGeometry(1, 1, segs);
  const unitSphere = new THREE.SphereGeometry(1, detail < 0.75 ? 10 : 14, detail < 0.75 ? 8 : 12);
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
      const roadW = genre === "contemporary" || genre === "scifi" ? 0.022 : 0.018;
      addMesh(unitBox, roadMat, (ax + bx) * 0.5, 0.004, (az + bz) * 0.5, len + 0.006, 0.0025, roadW, -Math.atan2(bz - az, bx - ax), false);
    }
  }

  // Genre + Archetype-specific PBR Architectural Materials
  const stoneColor = isFantasy
    ? (archetype === "mediterranean" ? 0xdac8b0 : archetype === "imperial_stone" ? 0xc4bcb2 : 0xb5aa9e)
    : pbrProfile.stoneBaseHex;
  const stoneMat = new THREE.MeshStandardMaterial({
    color: stoneColor,
    map: pbr.stoneDiffuse,
    bumpMap: pbr.stoneBump,
    bumpScale: 0.008,
    roughnessMap: pbr.stoneRoughness ?? null,
    roughness: pbrProfile.stoneRoughness,
    metalness: pbrProfile.stoneMetalness,
  });
  const wallTint = isFantasy
    ? (archetype === "mediterranean" ? 0xf2e4d0 : archetype === "imperial_stone" ? 0xc8c0b6 : archetype === "harbor_cedar" ? 0xa69480 : 0xdccbb8)
    : pbrProfile.wallTintHex;
  const wallMat = new THREE.MeshStandardMaterial({
    color: wallTint,
    map: pbr.timberWallDiffuse,
    emissive: new THREE.Color(pbrProfile.windowEmissiveHex),
    emissiveMap: pbr.timberWallEmissive,
    emissiveIntensity: pbrProfile.windowEmissiveIntensity,
    roughnessMap: pbr.wallRoughness ?? null,
    roughness: pbrProfile.wallRoughness,
    metalness: pbrProfile.wallMetalness,
  });
  const woodMat = new THREE.MeshStandardMaterial({
    map: pbr.woodPlankDiffuse,
    bumpMap: pbr.woodPlankBump,
    bumpScale: 0.005,
    roughness: genre === "scifi" ? 0.42 : 0.84,
    metalness: genre === "scifi" ? 0.58 : 0.05,
  });

  const fantasyRoofPalettes: Record<CityArchetype, number[]> = {
    northern_timber: [0xb85c3a, 0x9c563a, 0x526270, 0x8a4834],
    mediterranean: [0xd46e42, 0xc47e48, 0xb85c3a, 0xde8e58],
    imperial_stone: [0x4c5c6b, 0x3f4c59, 0x62707c, 0x7a5c4a],
    harbor_cedar: [0x6e5440, 0x52626e, 0x8c5238, 0x4b5c52],
  };
  const roofHexList = isFantasy ? fantasyRoofPalettes[archetype] : pbrProfile.roofPalettes;
  const roofMats = roofHexList.map((hex) => new THREE.MeshStandardMaterial({
    color: hex,
    map: pbr.roofTileDiffuse,
    bumpMap: pbr.roofTileBump,
    bumpScale: 0.007,
    roughnessMap: pbr.roofRoughness ?? null,
    roughness: pbrProfile.roofRoughness,
    metalness: pbrProfile.roofMetalness,
  }));
  const accentMat = new THREE.MeshStandardMaterial({
    color: isFantasy && archetype === "imperial_stone" ? 0x547872 : pbrProfile.civicAccentHex,
    map: pbr.roofTileDiffuse,
    bumpMap: pbr.roofTileBump,
    bumpScale: 0.007,
    roughness: genre === "scifi" ? 0.28 : 0.56,
    metalness: genre === "scifi" ? 0.72 : 0.24,
    emissive: genre === "scifi" ? new THREE.Color(0x28b6d8) : new THREE.Color(0x000000),
    emissiveIntensity: genre === "scifi" ? 0.45 : 0,
  });
  const slateRoofMat = new THREE.MeshStandardMaterial({
    color: genre === "post_apoc" ? 0x705642 : genre === "scifi" ? 0x3a4a5a : 0x4b5866,
    map: pbr.roofTileDiffuse,
    bumpMap: pbr.roofTileBump,
    bumpScale: 0.007,
    roughness: pbrProfile.roofRoughness,
    metalness: pbrProfile.roofMetalness,
  });
  const spireMat = new THREE.MeshStandardMaterial({
    color: genre === "scifi" ? 0x62e8ff : genre === "contemporary" ? 0xdce4ec : genre === "post_apoc" ? 0xa8603a : 0xe6b86a,
    emissive: genre === "scifi" ? new THREE.Color(0x3ad6ff) : new THREE.Color(0x000000),
    emissiveIntensity: genre === "scifi" ? 0.95 : 0,
    roughness: genre === "post_apoc" ? 0.72 : 0.28,
    metalness: genre === "post_apoc" ? 0.46 : 0.80,
  });
  const sailMat = new THREE.MeshStandardMaterial({ color: 0xf2e8d8, roughness: 0.82, side: THREE.DoubleSide });
  const foliageMat = new THREE.MeshStandardMaterial({
    color: isFantasy && archetype === "mediterranean" ? 0x2e5430 : pbrProfile.foliageHex,
    roughness: 0.88,
  });
  disposables.push(stoneMat, wallMat, woodMat, ...roofMats, accentMat, slateRoofMat, spireMat, sailMat, foliageMat);

  // Spatial collision registry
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

  // 2. Genre-Authentic Perimeter Walls / Bulkheads / Palisades
  const bastionSet = new Set<string>();
  for (const [a, b] of sim.wallEdges) {
    const [ax, az] = toWorldXZ(a[0], a[1]);
    const [bx, bz] = toWorldXZ(b[0], b[1]);
    const dx = bx - ax, dz = bz - az;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    wallSegsXZ.push([ax, az, bx, bz]);
    const angle = -Math.atan2(dz, dx);
    const wh = (genre === "contemporary" ? 0.016 : genre === "scifi" ? 0.036 : genre === "post_apoc" ? 0.024 : 0.032) * hs;
    const wallMatSeg = genre === "post_apoc" ? roofMats[0] : stoneMat;
    addMesh(unitBox, wallMatSeg, (ax + bx) * 0.5, 0.003 + wh * 0.5, (az + bz) * 0.5, len, wh, 0.012, angle);

    if (arch.perimeterStyle === "medieval_wall" || arch.perimeterStyle === "granite_rampart") {
      const merlons = Math.max(2, Math.floor((len / 0.018) * detail));
      for (let m = 0; m < merlons; m++) {
        const f = (m + 0.5) / merlons;
        addMesh(unitBox, stoneMat, ax + dx * f, 0.003 + wh + 0.0035 * hs, az + dz * f, 0.007, 0.007 * hs, 0.014, angle);
      }
    } else if (arch.perimeterStyle === "energy_bulkhead") {
      addMesh(unitBox, spireMat, (ax + bx) * 0.5, 0.003 + wh + 0.003 * hs, (az + bz) * 0.5, len * 0.92, 0.003 * hs, 0.005, angle, false);
    } else if (arch.perimeterStyle === "scrap_palisade") {
      const posts = Math.max(2, Math.floor((len / 0.026) * detail));
      for (let m = 0; m < posts; m++) {
        const f = (m + 0.5) / posts;
        addMesh(unitBox, slateRoofMat, ax + dx * f, 0.003 + wh * 0.65, az + dz * f, 0.004, wh * 1.25, 0.006, angle);
      }
    }

    for (const [vx, vz] of [[ax, az], [bx, bz]]) {
      const key = `${Math.round(vx * 50)},${Math.round(vz * 50)}`;
      if (!bastionSet.has(key)) {
        bastionSet.add(key);
        const th = (genre === "contemporary" ? 0.024 : 0.046) * hs;
        if (genre === "scifi") {
          addMesh(unitBox, stoneMat, vx, 0.003 + th * 0.5, vz, 0.022, th, 0.022);
          addMesh(unitBox, spireMat, vx, 0.003 + th + 0.006 * hs, vz, 0.010, 0.012 * hs, 0.010);
        } else if (genre === "contemporary") {
          addMesh(unitBox, stoneMat, vx, 0.003 + th * 0.5, vz, 0.018, th, 0.018);
        } else if (genre === "post_apoc") {
          addMesh(unitBox, stoneMat, vx, 0.003 + th * 0.45, vz, 0.020, th * 0.9, 0.020);
          addMesh(unitBox, roofMats[1], vx, 0.003 + th * 0.92, vz, 0.024, 0.005, 0.024, 0.15);
        } else {
          addMesh(unitCyl, stoneMat, vx, 0.003 + th * 0.5, vz, 0.013, th, 0.013);
          if (isFantasy && archetype === "mediterranean") {
            addMesh(unitCyl, stoneMat, vx, 0.003 + th + 0.004, vz, 0.015, 0.007, 0.015);
          } else {
            addMesh(unitCone, slateRoofMat, vx, 0.003 + th + 0.012 * hs, vz, 0.016, 0.024 * hs, 0.016);
          }
        }
        placed.push({ x: vx, z: vz, r: 0.016 });
      }
    }
  }

  // 3. Harbor Piers & Genre Watercraft
  for (const pier of sim.piers) {
    const [sx, sz] = toWorldXZ(pier.start[0], pier.start[1]);
    const [ex, ez] = toWorldXZ(pier.end[0], pier.end[1]);
    const dx = ex - sx, dz = ez - sz;
    const len = Math.hypot(dx, dz);
    if (len < 0.004) continue;
    const angle = -Math.atan2(dz, dx);
    const pierMat = genre === "contemporary" || genre === "scifi" ? stoneMat : woodMat;
    addMesh(unitBox, pierMat, (sx + ex) * 0.5, 0.005, (sz + ez) * 0.5, len, 0.003, 0.011, angle);
    for (let p = 0.2; p <= 0.95; p += 0.25) {
      addMesh(unitCyl, pierMat, sx + dx * p, 0.001, sz + dz * p, 0.0022, 0.010, 0.0022);
    }
    const perpX = -dz / len, perpZ = dx / len;
    const bx = ex + perpX * 0.019, bz = ez + perpZ * 0.019;
    addMesh(unitBox, pierMat, bx, 0.0025, bz, 0.026, 0.006, 0.010, angle);
    if (arch.hasSails) {
      addMesh(unitCyl, woodMat, bx, 0.016 * hs, bz, 0.0012, 0.028 * hs, 0.0012);
      addMesh(unitCone, sailMat, bx, 0.017 * hs, bz, 0.012, 0.024 * hs, 0.002, angle);
    } else if (genre === "scifi") {
      addMesh(unitBox, spireMat, bx, 0.007, bz, 0.012, 0.004, 0.006, angle);
    } else {
      addMesh(unitBox, accentMat, bx, 0.007, bz, 0.010, 0.006, 0.007, angle);
    }
  }

  // 4. Bridges
  for (const br of sim.bridges) {
    const [bx, bz] = toWorldXZ(br.p[0], br.p[1]);
    const spanW = (br.span / W) * 2.0;
    addMesh(unitBox, stoneMat, bx, 0.005 * hs, bz, spanW * 1.1, 0.011 * hs, 0.020, -br.angle);
    placed.push({ x: bx, z: bz, r: spanW * 0.45 });
  }

  // 5A. Civic Landmarks (Genre-specific Citadel / Skyscraper / Arcology / Stronghold + Cathedral / Arena / Bio-Dome)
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
      if (genre === "contemporary") {
        // Downtown Civic Skyscraper Complex with setbacks & comms spire
        const baseH = 0.026 * hs;
        const midH = 0.118 * hs;
        const topH = 0.048 * hs;
        addMesh(unitBox, stoneMat, cx, 0.006 + baseH * 0.5, cz, 0.118, baseH, 0.098, ang);
        addMesh(unitBox, wallMat, cx, 0.006 + baseH + midH * 0.5, cz, 0.072, midH, 0.062, ang);
        addMesh(unitBox, wallMat, cx, 0.006 + baseH + midH + topH * 0.5, cz, 0.046, topH, 0.040, ang);
        addMesh(unitBox, roofMats[0], cx, 0.006 + baseH + midH + topH + 0.004, cz, 0.030, 0.008, 0.024, ang);
        addMesh(unitCyl, spireMat, cx, 0.006 + baseH + midH + topH + 0.028 * hs, cz, 0.003, 0.046 * hs, 0.003);
      } else if (genre === "scifi") {
        // Stepped Arcology Spire with glowing energy collar & needle antenna
        const t1 = 0.036 * hs;
        const t2 = 0.076 * hs;
        const t3 = 0.068 * hs;
        addMesh(unitBox, stoneMat, cx, 0.006 + t1 * 0.5, cz, 0.124, t1, 0.104, ang);
        addMesh(unitBox, wallMat, cx, 0.006 + t1 + t2 * 0.5, cz, 0.082, t2, 0.072, ang);
        addMesh(unitBox, spireMat, cx, 0.006 + t1 + t2, cz, 0.086, 0.005 * hs, 0.076, ang, false);
        addMesh(unitBox, wallMat, cx, 0.006 + t1 + t2 + t3 * 0.5, cz, 0.048, t3, 0.044, ang);
        addMesh(unitCone, accentMat, cx, 0.006 + t1 + t2 + t3 + 0.022 * hs, cz, 0.024, 0.044 * hs, 0.024);
        addMesh(unitCyl, spireMat, cx, 0.006 + t1 + t2 + t3 + 0.056 * hs, cz, 0.0035, 0.052 * hs, 0.0035);
      } else if (genre === "post_apoc") {
        // Fortified Scrap Stronghold with elevated rusted water tank & radio mast
        const baseH = 0.024 * hs;
        const keepH = 0.048 * hs;
        addMesh(unitBox, stoneMat, cx, 0.006 + baseH * 0.5, cz, 0.118, baseH, 0.094, ang);
        addMesh(unitBox, wallMat, cx, 0.006 + baseH + keepH * 0.5, cz, 0.068, keepH, 0.058, ang);
        addMesh(unitBox, roofMats[0], cx, 0.006 + baseH + keepH + 0.003, cz, 0.074, 0.005, 0.062, ang + 0.05);
        addMesh(unitCyl, accentMat, cx + 0.026, 0.006 + baseH + keepH + 0.022 * hs, cz, 0.016, 0.024 * hs, 0.016);
        addMesh(unitCyl, spireMat, cx - 0.022, 0.006 + baseH + keepH + 0.030 * hs, cz, 0.0025, 0.052 * hs, 0.0025);
      } else {
        const baseH = 0.018 * hs;
        const keepH = 0.072 * hs;
        addMesh(unitBox, stoneMat, cx, 0.006 + baseH * 0.5, cz, 0.128, baseH, 0.104, ang);
        addMesh(unitBox, stoneMat, cx, 0.006 + baseH + keepH * 0.5, cz, 0.068, keepH, 0.056, ang);
        if (genre === "historical" || archetype === "imperial_stone" || archetype === "mediterranean") {
          addMesh(unitSphere, accentMat, cx, 0.006 + baseH + keepH, cz, 0.028, 0.024 * hs, 0.028);
        } else {
          addMesh(unitBox, accentMat, cx, 0.006 + baseH + keepH + 0.003, cz, 0.064, 0.006, 0.052, ang);
        }
        const ca = Math.cos(-ang), sa = Math.sin(-ang);
        for (const [ox, oz] of [[-0.050, -0.040], [0.050, -0.040], [0.050, 0.040], [-0.050, 0.040]]) {
          const tx = cx + ox * ca - oz * sa, tz = cz + ox * sa + oz * ca;
          const th = 0.064 * hs;
          addMesh(unitCyl, stoneMat, tx, 0.006 + th * 0.5, tz, 0.014, th, 0.014);
          addMesh(unitCone, accentMat, tx, 0.006 + th + 0.015 * hs, tz, 0.018, 0.030 * hs, 0.018);
        }
      }
      placed.push({ x: cx, z: cz, r: 0.088 });
    } else if (role === "cathedral") {
      if (!canPlace(cx, cz, 0.048, 0.008)) continue;
      const ang = (rand() - 0.5) * 0.5;
      if (genre === "contemporary") {
        const hallH = 0.042 * hs;
        addMesh(unitBox, wallMat, cx, 0.004 + hallH * 0.5, cz, 0.102, hallH, 0.072, ang);
        addMesh(unitSphere, accentMat, cx, 0.004 + hallH, cz, 0.042, 0.022 * hs, 0.036);
      } else if (genre === "scifi") {
        const padH = 0.026 * hs;
        addMesh(unitCyl, stoneMat, cx, 0.004 + padH * 0.5, cz, 0.058, padH, 0.058);
        addMesh(unitSphere, accentMat, cx, 0.004 + padH, cz, 0.046, 0.042 * hs, 0.046);
        addMesh(unitCyl, spireMat, cx, 0.004 + padH + 0.004, cz, 0.052, 0.004, 0.052, 0, false);
      } else if (genre === "post_apoc") {
        const depH = 0.034 * hs;
        addMesh(unitBox, stoneMat, cx, 0.004 + depH * 0.5, cz, 0.092, depH, 0.058, ang);
        addMesh(unitBox, roofMats[0], cx, 0.004 + depH + 0.004, cz, 0.096, 0.006, 0.062, ang - 0.04);
      } else {
        const navH = 0.052 * hs;
        addMesh(unitBox, stoneMat, cx, 0.004 + navH * 0.5, cz, 0.104, navH, 0.042, ang);
        addMesh(unitBox, stoneMat, cx, 0.004 + navH * 0.5, cz, 0.042, navH, 0.092, ang);
        if (genre === "historical" || archetype === "mediterranean" || archetype === "imperial_stone") {
          addMesh(unitSphere, spireMat, cx, 0.004 + navH + 0.012 * hs, cz, 0.032, 0.036 * hs, 0.032);
        } else {
          addMesh(roofPrism, slateRoofMat, cx, 0.004 + navH + 0.016 * hs, cz, 0.108, 0.032 * hs, 0.048, ang);
          addMesh(roofPrism, slateRoofMat, cx, 0.004 + navH + 0.016 * hs, cz, 0.048, 0.032 * hs, 0.096, ang);
          const spH = 0.098 * hs;
          addMesh(unitBox, stoneMat, cx, 0.004 + spH * 0.5, cz, 0.032, spH, 0.032, ang);
          addMesh(unitCone, spireMat, cx, 0.004 + spH + 0.022 * hs, cz, 0.018, 0.044 * hs, 0.018);
        }
      }
      placed.push({ x: cx, z: cz, r: 0.070 });
    }
  }

  // 5B. Parks & Genre-Varied Collision-Free District Buildings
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
        addMesh(unitCyl, genre === "scifi" ? spireMat : waterMat, cx, 0.008, cz, 0.013, 0.005, 0.013);
        addMesh(unitCyl, stoneMat, cx, 0.015, cz, 0.0045, 0.016, 0.0045);
        placed.push({ x: cx, z: cz, r: 0.022 });
      }
      const inner = shrinkPolygon(poly, 0.66);
      const maxTrees = Math.max(2, Math.round(6 * detail));
      for (let t = 0; t < Math.min(maxTrees, inner.length); t++) {
        const [tx, tz] = toWorldXZ(inner[t][0], inner[t][1]);
        if (!canPlace(tx, tz, 0.014, 0.008) || sim.isWater(inner[t])) continue;
        addMesh(unitCyl, woodMat, tx, 0.008 * hs, tz, 0.0026, 0.012 * hs, 0.0026);
        if (isFantasy && archetype === "mediterranean") {
          addMesh(unitCone, foliageMat, tx, 0.024 * hs, tz, 0.007, 0.032 * hs, 0.007);
        } else if (genre === "scifi") {
          addMesh(unitSphere, foliageMat, tx, 0.020 * hs, tz, 0.011, 0.010 * hs, 0.011);
        } else {
          addMesh(unitCone, foliageMat, tx, 0.019 * hs, tz, 0.013, 0.018 * hs, 0.013);
          addMesh(unitCone, foliageMat, tx, 0.028 * hs, tz, 0.0095, 0.015 * hs, 0.0095);
        }
        placed.push({ x: tx, z: tz, r: 0.015 });
      }
      continue;
    }

    const shrunk = shrinkPolygon(poly, 0.72);
    const rawDensity = role === "artisan" || role === "market" ? 5 : role === "noble" ? 3 : role === "docks" ? 4 : 3;
    const density = Math.max(2, Math.round(rawDensity * detail));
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

      const baseRoleH =
        role === "noble" ? 0.038 + rand() * 0.022
        : isFantasy && archetype === "imperial_stone" ? 0.032 + rand() * 0.020
        : role === "market" ? 0.030 + rand() * 0.018
        : role === "docks" ? 0.022 + rand() * 0.010
        : role === "suburb" ? 0.018 + rand() * 0.009
        : 0.026 + rand() * 0.016;
      const tallCoreBoost =
        (genre === "contemporary" || genre === "scifi") && (role === "market" || role === "noble" || role === "artisan")
          ? 1.0 + rand() * 0.75
          : 1.0;
      const bh = baseRoleH * arch.heightMultiplier * tallCoreBoost * hs;
      const rMat = roofMats[Math.floor(rand() * roofMats.length)];
      const plinthH = Math.min(0.010, bh * 0.20);

      if (genre === "contemporary") {
        // Curtain-wall skyscraper / modern flat-roof commercial block with setback & rooftop HVAC
        const isTower = bh > 0.068 * hs;
        addMesh(unitBox, stoneMat, bx, 0.003 + plinthH * 0.5, bz, w * 1.04, plinthH, d * 1.04, ang);
        addMesh(unitBox, wallMat, bx, 0.003 + plinthH + (bh - plinthH) * 0.5, bz, w, bh - plinthH, d, ang);
        addMesh(unitBox, rMat, bx, 0.003 + bh + 0.0025, bz, w * 1.02, 0.005, d * 1.02, ang);
        if (isTower) {
          const upperH = bh * 0.28;
          addMesh(unitBox, wallMat, bx, 0.003 + bh + 0.005 + upperH * 0.5, bz, w * 0.68, upperH, d * 0.68, ang);
          addMesh(unitBox, rMat, bx, 0.003 + bh + 0.005 + upperH + 0.002, bz, w * 0.70, 0.004, d * 0.70, ang);
          if (rand() > 0.45) {
            addMesh(unitCyl, spireMat, bx, 0.003 + bh + upperH + 0.018 * hs, bz, 0.0018, 0.024 * hs, 0.0018);
          }
        } else if (rand() > 0.35) {
          // Rooftop HVAC unit
          addMesh(unitBox, stoneMat, bx, 0.003 + bh + 0.007, bz, w * 0.32, 0.006, d * 0.30, ang);
        }
      } else if (genre === "scifi") {
        // Stepped metallic arcology / sleek hab-tower with glowing trim & spire
        const tier1H = bh * 0.64;
        const tier2H = bh * 0.36;
        addMesh(unitBox, stoneMat, bx, 0.003 + plinthH * 0.5, bz, w * 1.08, plinthH, d * 1.08, ang);
        addMesh(unitBox, wallMat, bx, 0.003 + plinthH + tier1H * 0.5, bz, w, tier1H, d, ang);
        addMesh(unitBox, wallMat, bx, 0.003 + plinthH + tier1H + tier2H * 0.5, bz, w * 0.72, tier2H, d * 0.72, ang);
        addMesh(unitBox, rMat, bx, 0.003 + plinthH + tier1H + tier2H + 0.0025, bz, w * 0.74, 0.005, d * 0.74, ang);
        if (rand() > 0.42) {
          addMesh(unitBox, spireMat, bx, 0.003 + plinthH + tier1H, bz, w * 1.02, 0.0028, d * 1.02, ang, false);
        }
        if (bh > 0.075 * hs && rand() > 0.35) {
          addMesh(unitCone, accentMat, bx, 0.003 + plinthH + tier1H + tier2H + 0.015 * hs, bz, w * 0.24, 0.026 * hs, d * 0.24, ang);
        }
      } else if (genre === "post_apoc") {
        // Weathered concrete & corrugated scrap compound + offset patch roof / salvage silo
        const bodyMat = rand() > 0.45 ? wallMat : stoneMat;
        addMesh(unitBox, stoneMat, bx, 0.003 + plinthH * 0.5, bz, w * 1.04, plinthH, d * 1.04, ang);
        addMesh(unitBox, bodyMat, bx, 0.003 + plinthH + (bh - plinthH) * 0.5, bz, w, bh - plinthH, d, ang);
        addMesh(unitBox, rMat, bx, 0.003 + bh + 0.0025, bz, w * 1.10, 0.0045, d * 1.10, ang + (rand() - 0.5) * 0.14);
        if (rand() > 0.55) {
          // Salvage tank or vent stack
          addMesh(unitCyl, accentMat, bx + Math.cos(-ang) * w * 0.26, 0.003 + bh + 0.008 * hs, bz + Math.sin(-ang) * w * 0.26, 0.006, 0.012 * hs, 0.006);
        }
      } else if (genre === "historical") {
        // Classical brick/plaster townhouse with mansard slate roof & cornice
        addMesh(unitBox, stoneMat, bx, 0.003 + plinthH * 0.5, bz, w * 1.05, plinthH, d * 1.05, ang);
        addMesh(unitBox, wallMat, bx, 0.003 + plinthH + (bh - plinthH) * 0.5, bz, w, bh - plinthH, d, ang);
        const mansardH = Math.min(w, d) * 0.34;
        addMesh(unitBox, stoneMat, bx, 0.003 + bh + 0.002, bz, w * 1.06, 0.004, d * 1.06, ang);
        addMesh(roofPrism, rMat, bx, 0.003 + bh + mansardH * 0.5 + 0.002, bz, w * 1.06, mansardH, d * 1.06, ang);
        if (rand() > 0.42) {
          addMesh(unitBox, stoneMat, bx + Math.cos(-ang) * w * 0.24, 0.003 + bh + 0.012, bz + Math.sin(-ang) * w * 0.24, 0.005, 0.016, 0.005, ang);
        }
      } else {
        // Fantasy medieval house
        addMesh(unitBox, stoneMat, bx, 0.003 + plinthH * 0.5, bz, w * 1.06, plinthH, d * 1.06, ang);
        addMesh(unitBox, archetype === "imperial_stone" ? stoneMat : wallMat, bx, 0.003 + plinthH + (bh - plinthH) * 0.5, bz, w, bh - plinthH, d, ang);
        if (archetype === "mediterranean" && rand() < 0.45) {
          addMesh(unitBox, rMat, bx, 0.003 + bh + 0.0025, bz, w * 1.04, 0.005, d * 1.04, ang);
        } else {
          const roofH = Math.min(w, d) * (archetype === "mediterranean" ? 0.36 : 0.68);
          addMesh(roofPrism, rMat, bx, 0.003 + bh + roofH * 0.5 - 0.001, bz, w * 1.12, roofH, d * 1.12, ang);
        }
        if (rand() > 0.38) {
          addMesh(unitBox, stoneMat, bx + Math.cos(-ang) * w * 0.25, 0.003 + bh + 0.012, bz + Math.sin(-ang) * w * 0.25, 0.0055, 0.018, 0.0055, ang);
        }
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
