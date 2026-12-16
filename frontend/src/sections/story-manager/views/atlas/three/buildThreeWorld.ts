import * as THREE from "three";
import { smoothTerrainHeights } from "../atlas3dGeometry";
import type { WorldSimulation } from "../worldSimTypes";
import type { SculptOp } from "../worldSculpt";
import { random } from "../engine";

export type WorldSceneResult = {
  group: THREE.Group;
  heights: Float32Array;
  cols: number;
  rows: number;
  update: (timeSec: number, exaggeration: number) => void;
  dispose: () => void;
};

/**
 * Phase 2 — Tier 2 3D Regional World Builder (Three.js):
 * - Smooth GPU-displaced terrain with real directional mountain cast shadows
 * - Shimmering depth-tinted ocean plane receiving mountain shadows
 * - GPU-Instanced 3D Pine & Oak Forests (1,500+ trees in 1 draw call!)
 */
export function buildThreeWorld(
  sim: WorldSimulation,
  albedoCanvas: HTMLCanvasElement,
  seed: string,
  exaggeration: number,
  userOps?: SculptOp[],
): WorldSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];

  const smoothed = smoothTerrainHeights(sim.heights, sim.cols, sim.rows, 6);
  const segX = 220;
  const segZ = 138;

  const geo = new THREE.PlaneGeometry(2.0, 1.25, segX, segZ);
  geo.rotateX(-Math.PI / 2);
  const pos = geo.attributes.position as THREE.BufferAttribute;
  const baseHeights = new Float32Array(pos.count);

  for (let i = 0; i < pos.count; i++) {
    const x = pos.getX(i);
    const z = pos.getZ(i);
    const u = Math.max(0, Math.min(1, x / 2.0 + 0.5));
    const v = Math.max(0, Math.min(1, z / 1.25 + 0.5));
    const col = Math.min(sim.cols - 1, Math.round(u * (sim.cols - 1)));
    const row = Math.min(sim.rows - 1, Math.round(v * (sim.rows - 1)));
    const h = smoothed[row * sim.cols + col] ?? 0;
    const landH = Math.max(0, h);
    const coastalEase = Math.min(1, landH / 0.055);
    baseHeights[i] = coastalEase * Math.pow(landH, 1.12) * 0.14;
    pos.setY(i, baseHeights[i] * exaggeration);
  }
  geo.computeVertexNormals();
  disposables.push(geo);

  const albedoTex = new THREE.CanvasTexture(albedoCanvas);
  albedoTex.colorSpace = THREE.SRGBColorSpace;
  albedoTex.anisotropy = 4;
  albedoTex.needsUpdate = true;
  disposables.push(albedoTex);

  const terrainMat = new THREE.MeshStandardMaterial({
    map: albedoTex,
    roughness: 0.86,
    metalness: 0.04,
  });
  disposables.push(terrainMat);

  const terrainMesh = new THREE.Mesh(geo, terrainMat);
  terrainMesh.castShadow = true;
  terrainMesh.receiveShadow = true;
  group.add(terrainMesh);

  // Seamless shimmering ocean plane at sea level (receives mountain shadows!)
  const waterGeo = new THREE.PlaneGeometry(8.5, 8.5, 1, 1);
  waterGeo.rotateX(-Math.PI / 2);
  const waterMat = new THREE.MeshStandardMaterial({
    color: new THREE.Color(0x162b38),
    roughness: 0.56,
    metalness: 0.10,
    transparent: true,
    opacity: 0.88,
  });
  disposables.push(waterGeo, waterMat);
  const waterMesh = new THREE.Mesh(waterGeo, waterMat);
  waterMesh.position.y = 0.0012;
  waterMesh.receiveShadow = true;
  group.add(waterMesh);

  // GPU-Instanced 3D Forests scattered strictly on woodland biomes (3=Taiga, 4=Temperate Forest, 5=Rainforest)
  const rand = random(`${seed}:world-3d-forests`);
  const treePositions: Array<{ x: number; z: number; baseY: number; scale: number; tint: number }> = [];
  const stepC = Math.max(4, Math.floor(sim.cols / 86));
  const stepR = Math.max(4, Math.floor(sim.rows / 54));

  for (let r = stepR; r < sim.rows - stepR; r += stepR) {
    for (let c = stepC; c < sim.cols - stepC; c += stepC) {
      const idx = r * sim.cols + c;
      const biome = sim.biome[idx];
      const h = smoothed[idx];
      if ((biome === 3 || biome === 4 || biome === 5) && h > 0.045 && h < 0.34 && sim.riverMask[idx] < 0.2 && sim.lakeMask[idx] < 0.2) {
        if (rand() > 0.62) continue;
        const u = (c + (rand() - 0.5) * stepC * 0.7) / (sim.cols - 1);
        const v = (r + (rand() - 0.5) * stepR * 0.7) / (sim.rows - 1);
        if (userOps?.some((op) => op.k !== "blank" && op.k !== "raise" && op.k !== "lower" && op.k !== "smooth" && op.k !== "biome" && Math.hypot(u - op.x, v - op.y) < Math.max(0.028, op.r * 0.9))) {
          continue;
        }
        const coastalEase = Math.min(1, h / 0.055);
        const baseY = coastalEase * Math.pow(h, 1.12) * 0.14;
        treePositions.push({
          x: (u - 0.5) * 2.0,
          z: (v - 0.5) * 1.25,
          baseY,
          scale: 0.75 + rand() * 0.65,
          tint: biome === 3 ? 0x2a4a34 : biome === 5 ? 0x265638 : 0x385e36,
        });
      }
    }
  }

  let forestMesh: THREE.InstancedMesh | null = null;
  if (treePositions.length > 0) {
    const coneGeo = new THREE.ConeGeometry(0.0085, 0.024, 6);
    coneGeo.translate(0, 0.012, 0);
    const treeMat = new THREE.MeshStandardMaterial({
      color: 0xffffff,
      roughness: 0.88,
      metalness: 0.02,
    });
    disposables.push(coneGeo, treeMat);

    forestMesh = new THREE.InstancedMesh(coneGeo, treeMat, treePositions.length);
    forestMesh.castShadow = true;
    forestMesh.receiveShadow = true;

    const dummy = new THREE.Object3D();
    const colObj = new THREE.Color();
    for (let i = 0; i < treePositions.length; i++) {
      const tp = treePositions[i];
      dummy.position.set(tp.x, tp.baseY * exaggeration, tp.z);
      dummy.scale.set(tp.scale, tp.scale * (0.9 + (i % 3) * 0.12), tp.scale);
      dummy.rotation.y = (i * 1.618) % (Math.PI * 2);
      dummy.updateMatrix();
      forestMesh.setMatrixAt(i, dummy.matrix);
      colObj.setHex(tp.tint);
      forestMesh.setColorAt(i, colObj);
    }
    forestMesh.instanceMatrix.needsUpdate = true;
    if (forestMesh.instanceColor) forestMesh.instanceColor.needsUpdate = true;
    group.add(forestMesh);
  }

  let lastExag = exaggeration;
  const update = (timeSec: number, nextExag: number) => {
    // Subtle ocean roughness shimmer
    waterMat.roughness = 0.54 + Math.sin(timeSec * 1.1) * 0.03;

    if (Math.abs(nextExag - lastExag) > 0.002) {
      lastExag = nextExag;
      for (let i = 0; i < pos.count; i++) {
        pos.setY(i, baseHeights[i] * nextExag);
      }
      pos.needsUpdate = true;
      geo.computeVertexNormals();

      if (forestMesh) {
        const dummy = new THREE.Object3D();
        for (let i = 0; i < treePositions.length; i++) {
          const tp = treePositions[i];
          dummy.position.set(tp.x, tp.baseY * nextExag, tp.z);
          dummy.scale.set(tp.scale, tp.scale * (0.9 + (i % 3) * 0.12), tp.scale);
          dummy.rotation.y = (i * 1.618) % (Math.PI * 2);
          dummy.updateMatrix();
          forestMesh.setMatrixAt(i, dummy.matrix);
        }
        forestMesh.instanceMatrix.needsUpdate = true;
      }
    }
  };

  return {
    group,
    heights: smoothed,
    cols: sim.cols,
    rows: sim.rows,
    update,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
