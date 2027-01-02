import * as THREE from "three";
import { noise2D, random } from "../engine";
import type { PbrTextureSet } from "./atlasPbrTextures";
import type { ThreeSceneResult } from "./buildThreeCity";

/**
 * Phase 4B — Tier 2 3D Sculpted Subterranean Cavern Cutaway:
 * - Sculpted 3D rocky cavern walls & carved tunnels from deterministic seed
 * - Recessed glowing turquoise subterranean pool
 * - 3D rocky stalagmites & glowing emissive crystal clusters with real PointLights
 * - Flickering warm torchlight illuminating the cavern chambers
 */
export function buildThreeCave(
  seed: string,
  caveCanvas: HTMLCanvasElement,
  pbr: PbrTextureSet,
  heightScale = 1.0,
): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const flickerLights: Array<{ light: THREE.PointLight; base: number; phase: number }> = [];
  const rand = random(`${seed}:three-cave-v1`);
  const n2 = noise2D(`${seed}:three-cave-rock`);
  const hs = Math.max(0.4, Math.min(1.8, heightScale));

  // Sample the 2D rendered cave canvas luminance so 3D rock walls align 1:1 with the 2D carved tunnels!
  const sampleC = document.createElement("canvas");
  const cols = 128, rows = 80;
  sampleC.width = cols; sampleC.height = rows;
  const sctx = sampleC.getContext("2d", { willReadFrequently: true })!;
  sctx.drawImage(caveCanvas, 0, 0, cols, rows);
  const px = sctx.getImageData(0, 0, cols, rows).data;

  // 1. Displaced 3D Cavern Rock & Tunnel Floor Mesh
  const geo = new THREE.PlaneGeometry(2.0, 1.25, cols - 1, rows - 1);
  geo.rotateX(-Math.PI / 2);
  const pos = geo.attributes.position as THREE.BufferAttribute;
  const openPts: Array<{ x: number; z: number }> = [];

  for (let j = 0; j < rows; j++) {
    for (let i = 0; i < cols; i++) {
      const idx = j * cols + i;
      const lum = (px[idx * 4] * 0.3 + px[idx * 4 + 1] * 0.59 + px[idx * 4 + 2] * 0.11) / 255;
      // Dark pixels in renderDungeon = solid rock wall; brighter pixels = carved chamber floor!
      const isRock = lum < 0.20;
      const u = i / (cols - 1), v = j / (rows - 1);
      const rockRough = (n2(u * 12, v * 12, 3) * 0.5 + 0.5) * 0.045;
      const y = isRock ? (0.095 + rockRough) * hs : 0.002 + (n2(u * 18, v * 18, 2) * 0.004);
      pos.setY(idx, y);
      if (!isRock && i > 6 && i < cols - 6 && j > 6 && j < rows - 6 && (i + j) % 5 === 0) {
        openPts.push({ x: (u - 0.5) * 2.0, z: (v - 0.5) * 1.25 });
      }
    }
  }
  geo.computeVertexNormals();

  const caveTex = new THREE.CanvasTexture(caveCanvas);
  caveTex.colorSpace = THREE.SRGBColorSpace;
  caveTex.anisotropy = 4;
  const rockMat = new THREE.MeshStandardMaterial({
    map: caveTex,
    bumpMap: pbr.stoneBump,
    bumpScale: 0.012,
    roughness: 0.90,
    metalness: 0.05,
  });
  disposables.push(geo, caveTex, rockMat);
  const caveMesh = new THREE.Mesh(geo, rockMat);
  caveMesh.castShadow = true;
  caveMesh.receiveShadow = true;
  group.add(caveMesh);

  // 2. Recessed Glowing Subterranean Water Pool
  const waterGeo = new THREE.PlaneGeometry(1.96, 1.22);
  waterGeo.rotateX(-Math.PI / 2);
  const waterMat = new THREE.MeshStandardMaterial({
    color: 0x1b5c6e,
    emissive: new THREE.Color(0x0d3644),
    emissiveIntensity: 0.45,
    roughness: 0.16,
    metalness: 0.35,
    transparent: true,
    opacity: 0.72,
  });
  disposables.push(waterGeo, waterMat);
  const waterMesh = new THREE.Mesh(waterGeo, waterMat);
  waterMesh.position.y = 0.0005;
  group.add(waterMesh);

  // 3. 3D Stalagmites, Glowing Crystal Clusters & Flickering Torchlights inside carved chambers!
  const stalGeo = new THREE.ConeGeometry(0.012, 0.048, 6);
  stalGeo.translate(0, 0.024, 0);
  const stalMat = new THREE.MeshStandardMaterial({ color: 0x6c6056, roughness: 0.92 });
  const crysGeo = new THREE.OctahedronGeometry(0.014, 0);
  const cyanCrysMat = new THREE.MeshStandardMaterial({ color: 0x62d8e8, emissive: new THREE.Color(0x36b8cc), emissiveIntensity: 1.6, roughness: 0.22 });
  const amberCrysMat = new THREE.MeshStandardMaterial({ color: 0xf0a048, emissive: new THREE.Color(0xe07828), emissiveIntensity: 1.6, roughness: 0.22 });
  disposables.push(stalGeo, stalMat, crysGeo, cyanCrysMat, amberCrysMat);

  // Scatter 18 stalagmites
  for (let s = 0; s < Math.min(18, openPts.length); s++) {
    const pt = openPts[Math.floor(rand() * openPts.length)];
    const m = new THREE.Mesh(stalGeo, stalMat);
    const sc = 0.55 + rand() * 0.9;
    m.position.set(pt.x, 0.002, pt.z);
    m.scale.set(sc, sc * hs, sc);
    m.castShadow = true;
    m.receiveShadow = true;
    group.add(m);
  }

  // Place 4 Glowing Crystal Clusters + 2 Flickering Torch PointLights
  for (let c = 0; c < Math.min(4, openPts.length); c++) {
    const pt = openPts[Math.floor(((c + 0.5) / 4) * openPts.length)];
    const isCyan = c % 2 === 0;
    const mat = isCyan ? cyanCrysMat : amberCrysMat;
    for (let k = 0; k < 3; k++) {
      const m = new THREE.Mesh(crysGeo, mat);
      m.position.set(pt.x + (k - 1) * 0.012, 0.014 * hs, pt.z + (k % 2) * 0.010);
      m.scale.set(0.65 + k * 0.2, (1.1 + k * 0.35) * hs, 0.65 + k * 0.2);
      m.rotation.set((rand() - 0.5) * 0.4, rand() * 3, (rand() - 0.5) * 0.4);
      group.add(m);
    }
    const light = new THREE.PointLight(isCyan ? 0x56d4e6 : 0xff9438, 1.55, 0.95, 1.6);
    light.position.set(pt.x, 0.055 * hs, pt.z);
    group.add(light);
    disposables.push(light);
    flickerLights.push({ light, base: 1.55, phase: c * 1.9 });
  }

  return {
    group,
    update: (timeSec: number) => {
      for (const fl of flickerLights) {
        fl.light.intensity = fl.base + Math.sin(timeSec * 5.2 + fl.phase) * 0.16;
      }
    },
    dispose: () => {
      for (const fl of flickerLights) group.remove(fl.light);
      flickerLights.length = 0;
      for (const d of disposables) d.dispose();
    },
  };
}
