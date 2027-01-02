import * as THREE from "three";
import type { AtlasBase } from "../presets";
import type { SolarStarSpec } from "../solarSim";
import type { SculptOp } from "../worldSculpt";
import type { PbrTextureSet } from "./atlasPbrTextures";
import { InstanceBatcher } from "./instanceBatcher";
import {
  createCinematicStar,
  createCrateredMoon,
  createJumpGate,
  createOrbitalStation,
  createProceduralPlanet,
  createPulsarNode,
  createRelativisticBlackHole,
  createSpaceComet,
} from "./spaceShaders";

export type BuilderOpsThreeResult = {
  group: THREE.Group;
  hasAnimated: boolean;
  update: (timeSec: number) => void;
  syncGroundY: (sampleGroundY: (u: number, v: number) => number) => void;
  dispose: () => void;
};

type GroundedInstanceRec = {
  geo: THREE.BufferGeometry;
  mat: THREE.Material;
  castShadow: boolean;
  receiveShadow: boolean;
  idxInBucket: number;
  u: number;
  v: number;
  wx: number;
  yOffset: number;
  wz: number;
  sx: number;
  sy: number;
  sz: number;
  ry: number;
};

function detHash(a: number, b: number, c: number): number {
  const s = Math.sin(a * 127.1 + b * 311.7 + c * 74.7) * 43758.5453123;
  return s - Math.floor(s);
}

/** Rotate local offset (lx, lz) by rotY around Y into world (wx + rx, wz + rz). */
function rotXZ(wx: number, wz: number, lx: number, lz: number, rotY: number): [number, number] {
  const c = Math.cos(rotY);
  const s = Math.sin(rotY);
  return [wx + lx * c + lz * s, wz - lx * s + lz * c];
}

/**
 * Build real Three.js 3D meshes for author-placed builder ops so edits appear in BOTH 2D and 3D!
 * Grounded via sampleGroundY(u, v) (normalized 0..1) so ZERO assets float above slopes or floors.
 */
export function buildBuilderOpsThree(
  preset: AtlasBase,
  ops: SculptOp[] | undefined,
  pbr: PbrTextureSet,
  sampleGroundY?: (u: number, v: number) => number,
): BuilderOpsThreeResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  if (!ops?.length) {
    return {
      group,
      hasAnimated: false,
      update: () => {},
      syncGroundY: () => {},
      dispose: () => {},
    };
  }

  const groundAt = (u: number, v: number): number => {
    if (sampleGroundY) return sampleGroundY(u, v);
    if (preset === "orbital" || preset === "planet") return 0.04;
    return 0.0;
  };

  const batcher = new InstanceBatcher();
  const bucketCounts = new Map<string, number>();
  const geoIds = new Map<THREE.BufferGeometry, number>();
  const matIds = new Map<THREE.Material, number>();
  const groundedRecs: GroundedInstanceRec[] = [];
  const updaters: Array<(timeSec: number) => void> = [];

  const getBucketKey = (
    geo: THREE.BufferGeometry,
    mat: THREE.Material,
    castShadow: boolean,
    receiveShadow: boolean,
  ): string => {
    let gid = geoIds.get(geo);
    if (gid === undefined) { gid = geoIds.size; geoIds.set(geo, gid); }
    let mid = matIds.get(mat);
    if (mid === undefined) { mid = matIds.size; matIds.set(mat, mid); }
    const flags = (castShadow ? 2 : 0) | (receiveShadow ? 1 : 0);
    return `${gid}:${mid}:${flags}`;
  };

  const addBatched = (
    geo: THREE.BufferGeometry,
    mat: THREE.Material,
    u: number,
    v: number,
    wx: number,
    yOffset: number,
    wz: number,
    sx: number,
    sy: number,
    sz: number,
    ry = 0,
    castShadow = true,
    receiveShadow = true,
    color?: THREE.Color | number,
  ) => {
    const gy = groundAt(u, v);
    const key = getBucketKey(geo, mat, castShadow, receiveShadow);
    const idxInBucket = bucketCounts.get(key) ?? 0;
    bucketCounts.set(key, idxInBucket + 1);
    batcher.add(geo, mat, wx, gy + yOffset, wz, sx, sy, sz, ry, castShadow, receiveShadow, color);
    if (preset === "world") {
      groundedRecs.push({
        geo,
        mat,
        castShadow,
        receiveShadow,
        idxInBucket,
        u,
        v,
        wx,
        yOffset,
        wz,
        sx,
        sy,
        sz,
        ry,
      });
    }
  };

  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 12);
  const unitSphere = new THREE.SphereGeometry(1, 16, 14);
  const unitRock = new THREE.IcosahedronGeometry(1, 0);
  const roofPrism = new THREE.ConeGeometry(0.74, 1, 4);
  roofPrism.rotateY(Math.PI / 4);
  const treeCone = new THREE.ConeGeometry(0.65, 1, 8);
  disposables.push(unitBox, unitCyl, unitSphere, unitRock, roofPrism, treeCone);

  const stoneMat = new THREE.MeshStandardMaterial({ map: pbr.stoneDiffuse, bumpMap: pbr.stoneBump, bumpScale: 0.008, roughness: 0.86 });
  const cobbleMat = new THREE.MeshStandardMaterial({ color: 0xa49686, map: pbr.cobbleDiffuse, bumpMap: pbr.cobbleBump, bumpScale: 0.006, roughness: 0.88 });
  const roadMat = new THREE.MeshStandardMaterial({ color: 0x867a6e, roughness: 0.92 });
  const dirtMat = new THREE.MeshStandardMaterial({ color: 0x947858, roughness: 0.95 });
  const grassMat = new THREE.MeshStandardMaterial({ color: 0x436938, roughness: 0.92 });
  const waterMat = new THREE.MeshStandardMaterial({ color: 0x2a5d70, roughness: 0.25, metalness: 0.15 });
  const lavaMat = new THREE.MeshStandardMaterial({ color: 0xe86424, emissive: new THREE.Color(0xe85214), emissiveIntensity: 1.5 });
  const wallMat = new THREE.MeshStandardMaterial({ map: pbr.timberWallDiffuse, emissive: new THREE.Color(0xffb454), emissiveMap: pbr.timberWallEmissive, emissiveIntensity: 0.75, roughness: 0.8 });
  const roofMat = new THREE.MeshStandardMaterial({ color: 0xb85c3a, map: pbr.roofTileDiffuse, roughness: 0.72 });
  const woodMat = new THREE.MeshStandardMaterial({ map: pbr.woodPlankDiffuse, roughness: 0.80 });
  const ironMat = new THREE.MeshStandardMaterial({ color: 0x3b4048, roughness: 0.48, metalness: 0.78 });
  const leafMat = new THREE.MeshStandardMaterial({ color: 0x3f6e36, roughness: 0.88 });
  const crysMat = new THREE.MeshStandardMaterial({ color: 0x62d8e8, emissive: new THREE.Color(0x36b8cc), emissiveIntensity: 1.8 });
  const torchMat = new THREE.MeshStandardMaterial({ color: 0xffbe55, emissive: new THREE.Color(0xff8c32), emissiveIntensity: 2.0 });
  const rugMat = new THREE.MeshStandardMaterial({ color: 0x7a3428, roughness: 0.9 });
  const laneMat = new THREE.MeshBasicMaterial({
    color: new THREE.Color(0.45, 1.65, 2.2),
    transparent: true,
    opacity: 0.72,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
  });
  const asteroidMat = new THREE.MeshStandardMaterial({
    color: 0xffffff,
    roughness: 0.92,
    metalness: 0.08,
    flatShading: true,
  });
  disposables.push(
    stoneMat, cobbleMat, roadMat, dirtMat, grassMat, waterMat, lavaMat, wallMat,
    roofMat, woodMat, ironMat, leafMat, crysMat, torchMat, rugMat, laneMat, asteroidMat,
  );

  const addRibbon = (pts: Array<[number, number]>, width: number, height: number, mat: THREE.Material, yLift = 0.002) => {
    for (let i = 1; i < pts.length; i++) {
      const [u0, v0] = pts[i - 1];
      const [u1, v1] = pts[i];
      const x0 = (u0 - 0.5) * 2.0;
      const z0 = (v0 - 0.5) * 1.25;
      const x1 = (u1 - 0.5) * 2.0;
      const z1 = (v1 - 0.5) * 1.25;
      const len = Math.hypot(x1 - x0, z1 - z0);
      if (len < 0.002) continue;
      const mx = (x0 + x1) * 0.5;
      const mz = (z0 + z1) * 0.5;
      const mu = (u0 + u1) * 0.5;
      const mv = (v0 + v1) * 0.5;
      addBatched(
        unitBox,
        mat,
        mu,
        mv,
        mx,
        height * 0.5 + yLift,
        mz,
        len + width * 0.4,
        height,
        width,
        -Math.atan2(z1 - z0, x1 - x0),
        height > 0.01,
        true,
      );
    }
  };

  for (let opIdx = 0; opIdx < ops.length; opIdx++) {
    const op = ops[opIdx];
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (preset === "world" && op.k !== "stamp" && op.k !== "world_road") continue;
    const wx = (op.x - 0.5) * 2.0;
    const wz = (op.y - 0.5) * 1.25;
    const gy = groundAt(op.x, op.y);
    const scale = Math.max(0.55, Math.min(2.4, op.r / 0.048));
    const rotY = -((op.rot || 0) * Math.PI) / 180;
    const embed = -0.003;

    if (op.pts && op.pts.length >= 2) {
      if (op.k === "city_road" || op.k === "world_road") addRibbon(op.pts, Math.max(0.016, op.r * 1.3), 0.004, roadMat, 0.001);
      else if (op.k === "city_dirt_road") addRibbon(op.pts, Math.max(0.016, op.r * 1.1), 0.003, dirtMat, 0.001);
      else if (op.k === "city_wall") addRibbon(op.pts, Math.max(0.018, op.r * 0.9), 0.042, stoneMat, embed);
      else if (op.k === "city_canal") addRibbon(op.pts, Math.max(0.028, op.r * 1.6), 0.004, waterMat, 0.001);
      else if (op.k === "fp_corridor") addRibbon(op.pts, Math.max(0.04, op.r * 1.8), 0.005, woodMat, 0.001);
      else if (op.k === "fp_wall") addRibbon(op.pts, Math.max(0.014, op.r * 0.8), 0.052, stoneMat, embed);
      else if (op.k === "cave_lava") addRibbon(op.pts, Math.max(0.024, op.r * 1.4), 0.004, lavaMat, 0.001);
      else if (op.k === "orb_lane") {
        // Luminous cyan jump lane / orbital corridor dashes + waypoint beacons
        const laneW = Math.max(0.007, op.r * 0.55);
        for (let i = 1; i < op.pts.length; i++) {
          const [u0, v0] = op.pts[i - 1];
          const [u1, v1] = op.pts[i];
          const x0 = (u0 - 0.5) * 2.0;
          const z0 = (v0 - 0.5) * 1.25;
          const x1 = (u1 - 0.5) * 2.0;
          const z1 = (v1 - 0.5) * 1.25;
          const len = Math.hypot(x1 - x0, z1 - z0);
          if (len < 0.002) continue;
          const ang = -Math.atan2(z1 - z0, x1 - x0);
          const dashes = Math.max(2, Math.round(len / 0.045));
          for (let d = 0; d < dashes; d++) {
            const t = (d + 0.5) / dashes;
            const dx = x0 + (x1 - x0) * t;
            const dz = z0 + (z1 - z0) * t;
            const du = u0 + (u1 - u0) * t;
            const dv = v0 + (v1 - v0) * t;
            addBatched(unitBox, laneMat, du, dv, dx, 0.006, dz, (len / dashes) * 0.62, 0.003, laneW, ang, false, false);
          }
          addBatched(unitSphere, laneMat, u1, v1, x1, 0.007, z1, laneW * 0.85, laneW * 0.85, laneW * 0.85, 0, false, false);
        }
      } else if (op.k === "orb_belt") {
        // Faceted rocky asteroid shards scattered deterministically along path
        const spread = Math.max(0.024, op.r * 1.3);
        for (let i = 1; i < op.pts.length; i++) {
          const [u0, v0] = op.pts[i - 1];
          const [u1, v1] = op.pts[i];
          const x0 = (u0 - 0.5) * 2.0;
          const z0 = (v0 - 0.5) * 1.25;
          const x1 = (u1 - 0.5) * 2.0;
          const z1 = (v1 - 0.5) * 1.25;
          const segLen = Math.hypot(x1 - x0, z1 - z0);
          const count = Math.max(4, Math.min(28, Math.round(segLen * 75)));
          for (let k = 0; k < count; k++) {
            const h1 = detHash(opIdx + 1, i * 31 + k, 1.3);
            const h2 = detHash(opIdx + 1, i * 31 + k, 5.7);
            const h3 = detHash(opIdx + 1, i * 31 + k, 9.1);
            const h4 = detHash(opIdx + 1, i * 31 + k, 14.3);
            const t = (k + h1 * 0.8) / count;
            const px = x0 + (x1 - x0) * t + (h2 - 0.5) * spread;
            const pz = z0 + (z1 - z0) * t + (h3 - 0.5) * spread;
            const pyOff = (h4 - 0.5) * 0.028;
            const sz = 0.0045 + Math.pow(h1, 1.8) * 0.010;
            const tone = 0.42 + h2 * 0.42;
            const rockColor = new THREE.Color(tone * 1.12, tone * 0.98, tone * 0.86);
            addBatched(
              unitRock,
              asteroidMat,
              u0 + (u1 - u0) * t,
              v0 + (v1 - v0) * t,
              px,
              pyOff,
              pz,
              sz * (0.85 + h3 * 0.45),
              sz * (0.65 + h4 * 0.4),
              sz * (0.85 + h1 * 0.45),
              h4 * Math.PI * 2,
              false,
              false,
              rockColor,
            );
          }
        }
      }
      continue;
    }

    if (op.k === "stamp") {
      const st = op.st || "peak";
      if (st === "pine" || st === "broadleaf" || st === "palm" || st === "deadwood" || st === "swamp") {
        const offsets = [[0, 0, 1], [-0.014, 0.009, 0.82], [0.013, -0.008, 0.78], [0.009, 0.012, 0.7]];
        for (const [ox, oz, ts] of offsets) {
          const s = scale * ts;
          const tu = Math.max(0, Math.min(1, op.x + ox * 0.5));
          const tv = Math.max(0, Math.min(1, op.y + oz * 0.8));
          addBatched(unitCyl, woodMat, tu, tv, wx + ox, 0.006 * s + embed, wz + oz, 0.003 * s, 0.014 * s, 0.003 * s, 0, false, false);
          if (st !== "deadwood") {
            addBatched(
              st === "broadleaf" ? unitSphere : treeCone,
              leafMat,
              tu,
              tv,
              wx + ox,
              0.020 * s + embed,
              wz + oz,
              0.014 * s,
              (st === "broadleaf" ? 0.015 : 0.026) * s,
              0.014 * s,
              0,
              true,
              false,
            );
          }
        }
      } else if (st === "peak" || st === "volcano" || st === "mesa") {
        const mh = (st === "mesa" ? 0.042 : 0.068) * scale;
        addBatched(st === "mesa" ? unitCyl : treeCone, stoneMat, op.x, op.y, wx, mh * 0.5 + embed, wz, 0.052 * scale, mh, 0.052 * scale, 0, true, true);
        if (st === "volcano") {
          addBatched(unitCyl, lavaMat, op.x, op.y, wx, mh * 0.92 + embed, wz, 0.012 * scale, 0.008 * scale, 0.012 * scale, 0, false, false);
        }
      } else {
        const th = (st === "lighthouse" ? 0.072 : st === "ruins" ? 0.026 : 0.048) * scale;
        const tw = st === "lighthouse" ? 0.014 : 0.036;
        addBatched(st === "lighthouse" ? unitCyl : unitBox, stoneMat, op.x, op.y, wx, th * 0.5 + embed, wz, tw * scale, th, tw * scale, 0, true, true);
        if (st === "lighthouse") {
          addBatched(unitSphere, torchMat, op.x, op.y, wx, th + 0.005 * scale + embed, wz, 0.008 * scale, 0.008 * scale, 0.008 * scale, 0, false, false);
        }
      }
      continue;
    }

    if (op.k === "city_house") {
      const h = 0.036 * scale;
      addBatched(unitBox, wallMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.044 * scale, h, 0.034 * scale, rotY, true, true);
      addBatched(roofPrism, roofMat, op.x, op.y, wx, h + 0.011 * scale + embed, wz, 0.050 * scale, 0.024 * scale, 0.040 * scale, rotY, true, false);
    } else if (op.k === "city_manor") {
      const h = 0.044 * scale;
      addBatched(unitBox, wallMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.068 * scale, h, 0.046 * scale, rotY, true, true);
      addBatched(roofPrism, roofMat, op.x, op.y, wx, h + 0.012 * scale + embed, wz, 0.074 * scale, 0.026 * scale, 0.052 * scale, rotY, true, false);
    } else if (op.k === "city_tower" || op.k === "city_lighthouse" || op.k === "city_mill") {
      const h = (op.k === "city_lighthouse" ? 0.082 : 0.068) * scale;
      addBatched(unitCyl, stoneMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.019 * scale, h, 0.019 * scale, 0, true, true);
    } else if (op.k === "city_keep" || op.k === "city_fort" || op.k === "city_depot") {
      const h = (op.k === "city_depot" ? 0.036 : 0.062) * scale;
      addBatched(unitBox, stoneMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.064 * scale, h, 0.056 * scale, rotY, true, true);
    } else if (op.k === "city_gate" || op.k === "city_bridge" || op.k === "city_dock" || op.k === "city_monument" || op.k === "city_fountain") {
      const h = op.k === "city_gate" || op.k === "city_monument" ? 0.046 * scale : 0.014 * scale;
      const mat = op.k === "city_dock" ? woodMat : stoneMat;
      addBatched(op.k === "city_fountain" ? unitCyl : unitBox, mat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.052 * scale, h, 0.028 * scale, rotY, true, true);
    } else if (op.k === "city_market") {
      const h = 0.022 * scale;
      addBatched(unitBox, roofMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.040 * scale, h, 0.024 * scale, rotY, true, false);
    } else if (op.k === "city_park") {
      // Raised green lawn pad + low stone curb + 3 shade trees
      const parkR = Math.max(0.042, op.r * 1.15);
      addBatched(unitCyl, stoneMat, op.x, op.y, wx, 0.002, wz, parkR * 1.04, 0.004, parkR * 1.04, 0, false, true);
      addBatched(unitCyl, grassMat, op.x, op.y, wx, 0.0045, wz, parkR * 0.96, 0.004, parkR * 0.96, 0, false, true);
      const parkTrees = [[-0.42, -0.22, 0.95], [0.38, 0.18, 0.85], [-0.08, 0.42, 0.78]];
      for (const [ox, oz, ts] of parkTrees) {
        const tx = wx + ox * parkR;
        const tz = wz + oz * parkR;
        const s = scale * ts * 0.85;
        addBatched(unitCyl, woodMat, op.x, op.y, tx, 0.010 * s, tz, 0.0036 * s, 0.018 * s, 0.0036 * s, 0, false, false);
        addBatched(unitSphere, leafMat, op.x, op.y, tx, 0.024 * s, tz, 0.016 * s, 0.018 * s, 0.016 * s, 0, true, false);
      }
    } else if (op.k === "city_plaza") {
      // Paved cobblestone plaza + stone curb + subtle central plinth
      const pw = op.w ? op.w * 2.0 : Math.max(0.085, op.r * 2.4);
      const pd = op.h ? op.h * 1.25 : Math.max(0.068, op.r * 1.8);
      addBatched(unitBox, stoneMat, op.x, op.y, wx, 0.002, wz, pw + 0.010, 0.004, pd + 0.010, rotY, false, true);
      addBatched(unitBox, cobbleMat, op.x, op.y, wx, 0.0045, wz, pw, 0.004, pd, rotY, false, true);
      addBatched(unitCyl, stoneMat, op.x, op.y, wx, 0.011, wz, Math.min(pw, pd) * 0.14, 0.012, Math.min(pw, pd) * 0.14, 0, true, true);
    } else if (op.k === "city_tree" || op.k === "city_garden" || op.k === "cave_tree" || op.k === "cave_mushroom") {
      const treeParts = [[0, 0, 1], [-0.008, 0.006, 0.72], [0.007, -0.005, 0.68]];
      for (const [ox, oz, ts] of treeParts) {
        const s = scale * ts;
        addBatched(unitCyl, woodMat, op.x, op.y, wx + ox, 0.009 * s + embed, wz + oz, 0.004 * s, 0.018 * s, 0.004 * s, 0, false, false);
        addBatched(unitSphere, leafMat, op.x, op.y, wx + ox, 0.024 * s + embed, wz + oz, 0.018 * s, 0.020 * s, 0.018 * s, 0, true, false);
      }
    } else if (op.k === "fp_room") {
      const rw = op.w ? op.w * 2.0 : 0.14 * scale;
      const rd = op.h ? op.h * 1.25 : 0.10 * scale;
      addBatched(unitBox, woodMat, op.x, op.y, wx, 0.002, wz, rw, 0.004, rd, 0, false, true);
    } else if (op.k === "fp_door") {
      // Architectural doorway: twin jambs + overhead lintel + slightly ajar wooden door leaf
      const dw = 0.044 * scale;
      const dh = 0.052 * scale;
      const postW = 0.007 * scale;
      const [lx, lz] = rotXZ(wx, wz, -dw * 0.48, 0, rotY);
      const [rx, rz] = rotXZ(wx, wz, dw * 0.48, 0, rotY);
      addBatched(unitBox, stoneMat, op.x, op.y, lx, dh * 0.5 + embed, lz, postW, dh, 0.012 * scale, rotY, true, true);
      addBatched(unitBox, stoneMat, op.x, op.y, rx, dh * 0.5 + embed, rz, postW, dh, 0.012 * scale, rotY, true, true);
      addBatched(unitBox, stoneMat, op.x, op.y, wx, dh + 0.004 * scale + embed, wz, dw + postW, 0.009 * scale, 0.014 * scale, rotY, true, true);
      const [dx, dz] = rotXZ(wx, wz, -dw * 0.12, -dw * 0.24, rotY);
      addBatched(unitBox, woodMat, op.x, op.y, dx, dh * 0.46 + embed, dz, dw * 0.82, dh * 0.92, 0.005 * scale, rotY + 0.58, true, true);
    } else if (op.k === "fp_stairs") {
      // 6 ascending treads + flanking side stringers
      const sw = 0.046 * scale;
      const sd = 0.068 * scale;
      const totalH = 0.044 * scale;
      const steps = 6;
      const stepD = sd / steps;
      for (let s = 0; s < steps; s++) {
        const sh = ((s + 1) / steps) * totalH;
        const localZ = -sd * 0.5 + stepD * (s + 0.5);
        const [sx, sz] = rotXZ(wx, wz, 0, localZ, rotY);
        addBatched(unitBox, stoneMat, op.x, op.y, sx, sh * 0.5 + embed, sz, sw, sh, stepD * 1.04, rotY, true, true);
      }
      for (const side of [-1, 1]) {
        const [rx, rz] = rotXZ(wx, wz, side * (sw * 0.5 + 0.003 * scale), 0, rotY);
        addBatched(unitBox, woodMat, op.x, op.y, rx, totalH * 0.36 + embed, rz, 0.005 * scale, totalH * 0.72, sd, rotY, true, false);
      }
    } else if (op.k === "fp_table" || op.k === "fp_alchemy" || op.k === "fp_throne" || op.k === "fp_harp") {
      const th = 0.020 * scale;
      const rad = 0.024 * scale;
      addBatched(unitCyl, woodMat, op.x, op.y, wx, th * 0.45 + embed, wz, rad * 0.28, th * 0.9, rad * 0.28, 0, true, false);
      addBatched(unitCyl, woodMat, op.x, op.y, wx, th + embed, wz, rad, 0.005 * scale, rad, 0, true, false);
    } else if (op.k === "fp_bed") {
      const h = 0.018 * scale;
      addBatched(unitBox, roofMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.044 * scale, h, 0.062 * scale, rotY, true, false);
    } else if (op.k === "fp_hearth" || op.k === "fp_bookshelf" || op.k === "fp_weapons") {
      const h = 0.048 * scale;
      addBatched(unitBox, op.k === "fp_hearth" ? stoneMat : woodMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.048 * scale, h, 0.024 * scale, rotY, true, false);
    } else if (op.k === "fp_pillar" || op.k === "fp_spiral" || op.k === "cave_pillar" || op.k === "cave_cairn" || op.k === "cave_ruins") {
      const h = 0.056 * scale;
      addBatched(unitCyl, stoneMat, op.x, op.y, wx, h * 0.5 + embed, wz, 0.014 * scale, h, 0.014 * scale, 0, true, false);
    } else if (op.k === "fp_rug") {
      addBatched(unitBox, rugMat, op.x, op.y, wx, 0.002, wz, 0.062 * scale, 0.002, 0.042 * scale, rotY, false, false);
    } else if (op.k === "fp_chest" || op.k === "cave_camp" || op.k === "cave_rope_bridge") {
      const h = op.k === "cave_rope_bridge" ? 0.008 * scale : 0.020 * scale;
      addBatched(unitBox, woodMat, op.x, op.y, wx, h * 0.5 + embed, wz, op.k === "cave_rope_bridge" ? 0.058 * scale : 0.028 * scale, h, 0.020 * scale, rotY, true, false);
    } else if (op.k === "cave_bridge") {
      // 3D timber plank bridge: twin support beams, 6 transverse planks, 4 corner posts
      const bw = 0.072 * scale;
      const bd = 0.032 * scale;
      for (const side of [-1, 1]) {
        const [bx, bz] = rotXZ(wx, wz, 0, side * bd * 0.36, rotY);
        addBatched(unitBox, woodMat, op.x, op.y, bx, 0.005 * scale, bz, bw, 0.005 * scale, 0.005 * scale, rotY, true, true);
        for (const end of [-1, 1]) {
          const [px, pz] = rotXZ(wx, wz, end * bw * 0.46, side * bd * 0.44, rotY);
          addBatched(unitCyl, woodMat, op.x, op.y, px, 0.014 * scale, pz, 0.003 * scale, 0.024 * scale, 0.003 * scale, 0, true, false);
        }
      }
      for (let p = 0; p < 6; p++) {
        const lx = -bw * 0.42 + (p / 5) * bw * 0.84;
        const [px, pz] = rotXZ(wx, wz, lx, 0, rotY);
        addBatched(unitBox, woodMat, op.x, op.y, px, 0.009 * scale, pz, (bw / 6) * 0.78, 0.004 * scale, bd, rotY, true, true);
      }
    } else if (op.k === "cave_door") {
      // 3D iron portcullis gate: stone frame + top arch + iron vertical/horizontal bars
      const dw = 0.050 * scale;
      const dh = 0.054 * scale;
      const [lx, lz] = rotXZ(wx, wz, -dw * 0.5, 0, rotY);
      const [rx, rz] = rotXZ(wx, wz, dw * 0.5, 0, rotY);
      addBatched(unitBox, stoneMat, op.x, op.y, lx, dh * 0.5 + embed, lz, 0.011 * scale, dh, 0.015 * scale, rotY, true, true);
      addBatched(unitBox, stoneMat, op.x, op.y, rx, dh * 0.5 + embed, rz, 0.011 * scale, dh, 0.015 * scale, rotY, true, true);
      addBatched(unitBox, stoneMat, op.x, op.y, wx, dh + 0.004 * scale + embed, wz, dw + 0.014 * scale, 0.010 * scale, 0.016 * scale, rotY, true, true);
      for (let b = -2; b <= 2; b++) {
        const [bx, bz] = rotXZ(wx, wz, (b / 2.6) * dw * 0.44, 0, rotY);
        addBatched(unitCyl, ironMat, op.x, op.y, bx, dh * 0.48 + embed, bz, 0.0022 * scale, dh * 0.94, 0.0022 * scale, 0, true, false);
      }
      addBatched(unitBox, ironMat, op.x, op.y, wx, dh * 0.34 + embed, wz, dw * 0.92, 0.003 * scale, 0.004 * scale, rotY, true, false);
      addBatched(unitBox, ironMat, op.x, op.y, wx, dh * 0.68 + embed, wz, dw * 0.92, 0.003 * scale, 0.004 * scale, rotY, true, false);
    } else if (op.k === "cave_crystal" || op.k === "cave_waterfall" || op.k === "cave_geyser") {
      const h = 0.034 * scale;
      addBatched(unitSphere, crysMat, op.x, op.y, wx, h * 0.45 + embed, wz, 0.016 * scale, h, 0.016 * scale, 0, false, false);
    } else if (op.k === "cave_torch") {
      addBatched(unitCyl, woodMat, op.x, op.y, wx, 0.014 * scale + embed, wz, 0.004 * scale, 0.028 * scale, 0.004 * scale, 0, false, false);
      addBatched(unitSphere, torchMat, op.x, op.y, wx, 0.030 * scale + embed, wz, 0.008 * scale, 0.011 * scale, 0.008 * scale, 0, false, false);
    } else if (op.k === "orb_nebula") {
      // Soft volumetric additive nebula cloud cluster with gentle animated shimmer
      const nebGroup = new THREE.Group();
      nebGroup.position.set(wx, gy, wz);
      const nebR = Math.max(0.065, op.r * 1.45);
      const violetMat = new THREE.MeshBasicMaterial({
        color: new THREE.Color(0.68, 0.34, 0.86),
        transparent: true,
        opacity: 0.14,
        blending: THREE.AdditiveBlending,
        depthWrite: false,
      });
      const cyanMat = new THREE.MeshBasicMaterial({
        color: new THREE.Color(0.26, 0.64, 0.92),
        transparent: true,
        opacity: 0.12,
        blending: THREE.AdditiveBlending,
        depthWrite: false,
      });
      disposables.push(violetMat, cyanMat);
      const puffs: Array<[number, number, number, number, THREE.Material]> = [
        [0, 0, 0, 1.0, violetMat],
        [nebR * 0.35, nebR * 0.08, -nebR * 0.24, 0.78, cyanMat],
        [-nebR * 0.32, -nebR * 0.06, nebR * 0.28, 0.72, violetMat],
        [nebR * 0.12, nebR * 0.10, nebR * 0.32, 0.64, cyanMat],
      ];
      for (const [px, py, pz, sm, mat] of puffs) {
        const m = new THREE.Mesh(unitSphere, mat);
        m.position.set(px, py, pz);
        m.scale.set(nebR * sm, nebR * sm * 0.38, nebR * sm);
        nebGroup.add(m);
      }
      group.add(nebGroup);
      const phase = opIdx * 1.37;
      updaters.push((t) => {
        nebGroup.rotation.y = t * 0.045 + phase;
        const pulse = 1.0 + Math.sin(t * 0.8 + phase) * 0.04;
        nebGroup.scale.setScalar(pulse);
      });
    } else if (
      op.k === "orb_star" || op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon" || op.k === "orb_station" ||
      op.k === "orb_blackhole" || op.k === "orb_wormhole" || op.k === "orb_comet" || op.k === "orb_pulsar" || op.k === "orb_warpgate" || op.k === "orb_shipyard"
    ) {
      const sunOrigin = new THREE.Vector3(0, gy, 0);
      if (op.k === "orb_star") {
        const starSpec: SolarStarSpec = {
          spectral: "G",
          core: [255, 248, 223],
          mid: [244, 168, 92],
          halo: [184, 92, 58],
          hexCore: 0xfff8df,
          hexEdge: 0xe6843c,
          haloCss: "rgba(255, 178, 86, 0.75)",
          radiusNorm: 0.08,
        };
        const st = createCinematicStar(starSpec, 0.056 * scale);
        st.group.position.set(wx, gy, wz);
        group.add(st.group);
        disposables.push(st);
        updaters.push((t) => st.update(t));
      } else if (op.k === "orb_blackhole") {
        const bh = createRelativisticBlackHole(0.044 * scale);
        bh.group.position.set(wx, gy, wz);
        group.add(bh.group);
        disposables.push(bh);
        updaters.push((t) => bh.update(t));
      } else if (op.k === "orb_planet" || op.k === "orb_ringed") {
        const pl = createProceduralPlanet({
          radius: (op.k === "orb_ringed" ? 0.044 : 0.036) * scale,
          kind: op.k === "orb_ringed" ? "gas" : "terran",
          seed: (op.x * 13 + op.y * 29) % 10 + 0.5,
          sunPos: sunOrigin,
          hasRing: op.k === "orb_ringed",
          atmoColor: new THREE.Color(op.k === "orb_ringed" ? 0xebb878 : 0x42a8ff),
          cloudCoverage: op.k === "orb_ringed" ? 0 : 0.42,
          segments: 40,
        });
        pl.root.position.set(wx, gy, wz);
        group.add(pl.root);
        disposables.push(pl);
        updaters.push((t) => pl.update(t, 0.18));
      } else if (op.k === "orb_moon") {
        const mn = createCrateredMoon(
          0.020 * scale,
          new THREE.Vector3(1, 0.2, 0).normalize(),
          sunOrigin,
          new THREE.Color(0xc2bbb2),
          op.x * 7 + op.y * 11,
        );
        mn.mesh.position.set(wx, gy, wz);
        group.add(mn.mesh);
        disposables.push(mn);
      } else if (op.k === "orb_station" || op.k === "orb_shipyard") {
        const st = createOrbitalStation();
        st.group.position.set(wx, gy, wz);
        st.group.rotation.y = rotY;
        st.group.scale.setScalar((op.k === "orb_shipyard" ? 1.15 : 0.92) * scale);
        group.add(st.group);
        disposables.push(st);
        updaters.push((t) => { st.group.rotation.y = rotY + t * 0.20; });
      } else if (op.k === "orb_warpgate" || op.k === "orb_wormhole") {
        const jg = createJumpGate();
        jg.group.position.set(wx, gy, wz);
        jg.group.rotation.y = rotY;
        jg.group.scale.setScalar(0.95 * scale);
        group.add(jg.group);
        disposables.push(jg);
        updaters.push((t) => { jg.group.rotation.z = t * 0.24; });
      } else if (op.k === "orb_comet") {
        const cm = createSpaceComet();
        cm.group.position.set(wx, gy, wz);
        cm.group.rotation.y = Math.atan2(-wz, wx);
        cm.group.scale.setScalar(scale);
        group.add(cm.group);
        disposables.push(cm);
      } else if (op.k === "orb_pulsar") {
        const ps = createPulsarNode();
        ps.group.position.set(wx, gy, wz);
        ps.group.scale.setScalar(scale);
        group.add(ps.group);
        disposables.push(ps);
        updaters.push((t) => { ps.group.rotation.y = t * 1.4; });
      }
    }
  }

  const builtMeshes = batcher.build(group, disposables);
  const meshByKey = new Map<string, THREE.InstancedMesh>();
  for (const m of builtMeshes) {
    meshByKey.set(
      getBucketKey(m.geometry, m.material as THREE.Material, m.castShadow, m.receiveShadow),
      m,
    );
  }

  const scratchPos = new THREE.Vector3();
  const scratchQuat = new THREE.Quaternion();
  const scratchScale = new THREE.Vector3();
  const scratchMat = new THREE.Matrix4();
  const upAxis = new THREE.Vector3(0, 1, 0);

  const syncGroundY = (nextSampleY: (u: number, v: number) => number) => {
    if (!groundedRecs.length) return;
    const touched = new Set<THREE.InstancedMesh>();
    for (const rec of groundedRecs) {
      const mesh = meshByKey.get(getBucketKey(rec.geo, rec.mat, rec.castShadow, rec.receiveShadow));
      if (!mesh) continue;
      const ny = nextSampleY(rec.u, rec.v) + rec.yOffset;
      scratchPos.set(rec.wx, ny, rec.wz);
      if (rec.ry !== 0) scratchQuat.setFromAxisAngle(upAxis, rec.ry);
      else scratchQuat.identity();
      scratchScale.set(rec.sx, rec.sy, rec.sz);
      scratchMat.compose(scratchPos, scratchQuat, scratchScale);
      mesh.setMatrixAt(rec.idxInBucket, scratchMat);
      touched.add(mesh);
    }
    for (const m of touched) m.instanceMatrix.needsUpdate = true;
  };

  return {
    group,
    hasAnimated: updaters.length > 0,
    update: (timeSec: number) => {
      for (const fn of updaters) fn(timeSec);
    },
    syncGroundY,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
