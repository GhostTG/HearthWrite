import * as THREE from "three";
import { noise2D, random, type RGB } from "../engine";
import { simulatePlanet, type PlanetSimulation } from "../planetSim";
import type { PlanetStyle } from "../presets";
import type { ThreeSceneResult } from "./buildThreeCity";

const FRESNEL_VS = `
  varying vec3 vNormal;
  varying vec3 vViewDir;
  void main() {
    vec4 mvPos = modelViewMatrix * vec4(position, 1.0);
    vNormal = normalize(normalMatrix * normal);
    vViewDir = normalize(-mvPos.xyz);
    gl_Position = projectionMatrix * mvPos;
  }
`;

const FRESNEL_FS = `
  uniform vec3 uColor;
  varying vec3 vNormal;
  varying vec3 vViewDir;
  void main() {
    float rim = pow(1.0 - max(0.0, dot(vNormal, vViewDir)), 2.6);
    gl_FragColor = vec4(uColor, rim * 0.82);
  }
`;

function clampByte(v: number): number {
  return Math.max(0, Math.min(255, Math.round(v)));
}

function lerpRgb(a: RGB, b: RGB, t: number): RGB {
  const k = Math.max(0, Math.min(1, t));
  return [
    clampByte(a[0] + (b[0] - a[0]) * k),
    clampByte(a[1] + (b[1] - a[1]) * k),
    clampByte(a[2] + (b[2] - a[2]) * k),
  ];
}

function buildPlanetMaps(seed: string, sim: PlanetSimulation): {
  diffuse: THREE.CanvasTexture;
  emissive: THREE.CanvasTexture;
  clouds: THREE.CanvasTexture;
} {
  const w = 512;
  const h = 256;
  const diffC = document.createElement("canvas");
  diffC.width = w;
  diffC.height = h;
  const diffCtx = diffC.getContext("2d")!;
  const diffImg = diffCtx.createImageData(w, h);

  const emC = document.createElement("canvas");
  emC.width = w;
  emC.height = h;
  const emCtx = emC.getContext("2d")!;
  const emImg = emCtx.createImageData(w, h);

  const clC = document.createElement("canvas");
  clC.width = w;
  clC.height = h;
  const clCtx = clC.getContext("2d")!;
  const clImg = clCtx.createImageData(w, h);

  const contN = noise2D(`${seed}:3d-planet-cont`);
  const detailN = noise2D(`${seed}:3d-planet-det`);
  const cloudN = noise2D(`${seed}:3d-planet-cld`);

  for (let py = 0; py < h; py++) {
    const v = py / h;
    const lat = (v - 0.5) * Math.PI;
    const cosLat = Math.cos(lat);
    const sinLat = Math.sin(lat);
    const absLat = Math.abs(sinLat);

    for (let px = 0; px < w; px++) {
      const u = px / w;
      const lon = u * Math.PI * 2;
      const nx = cosLat * Math.cos(lon);
      const ny = sinLat;
      const nz = cosLat * Math.sin(lon);

      const sx = nx * 2.1 + nz * 0.65;
      const sy = ny * 2.1 - nz * 0.45;
      const macro = contN(sx, sy, 4);
      const detail = detailN(sx * 3.1 + 4.2, sy * 3.1 + 1.8, 3);
      const hVal = macro * 0.72 + detail * 0.28;

      let rgb: RGB;
      let em: RGB = [0, 0, 0];

      if (sim.style === "terran") {
        if (absLat > 0.84 + detail * 0.08) {
          rgb = [232, 240, 248];
        } else if (hVal < 0.02) {
          rgb = lerpRgb([14, 42, 82], [44, 126, 152], Math.min(1, (hVal + 0.55) / 0.57));
        } else {
          rgb = hVal < 0.24 ? lerpRgb([58, 114, 66], [134, 148, 86], hVal / 0.24) : lerpRgb([134, 124, 98], [220, 224, 228], Math.min(1, (hVal - 0.24) / 0.32));
          if (hVal < 0.16 && detail > 0.36) {
            em = [255, 198, 108];
          }
        }
      } else if (sim.style === "ecumenopolis") {
        rgb = lerpRgb([24, 30, 42], [68, 76, 94], Math.min(1, (hVal + 0.6) / 1.2));
        const gridLine = Math.abs(Math.sin(lon * 24)) < 0.14 || Math.abs(Math.sin(lat * 20)) < 0.14;
        if (gridLine || detail > 0.18) {
          em = detail > 0.42 ? [126, 222, 255] : [255, 188, 96];
        }
      } else if (sim.style === "arid") {
        rgb = hVal < -0.1 ? lerpRgb([118, 56, 34], [176, 96, 54], Math.min(1, (hVal + 0.5) / 0.4)) : lerpRgb([184, 112, 62], [234, 186, 128], Math.min(1, (hVal + 0.1) / 0.6));
      } else if (sim.style === "oceanic") {
        if (absLat > 0.88 + detail * 0.05) {
          rgb = [224, 242, 252];
        } else if (hVal < 0.28) {
          rgb = lerpRgb([10, 46, 86], [56, 168, 182], Math.min(1, (hVal + 0.55) / 0.83));
        } else {
          rgb = lerpRgb([184, 168, 124], [74, 126, 78], Math.min(1, (hVal - 0.28) / 0.25));
        }
      } else {
        if (sim.exoticVariant === "volcanic") {
          rgb = lerpRgb([26, 20, 22], [68, 54, 52], Math.min(1, (hVal + 0.5) / 1.0));
          const rift = Math.abs(detail + macro * 0.4);
          if (rift < 0.075) {
            rgb = [255, 146, 46];
            em = [255, 126, 38];
          }
        } else {
          rgb = lerpRgb([134, 178, 214], [236, 246, 255], Math.min(1, (hVal + 0.55) / 1.1));
          const crack = Math.abs(detail);
          if (crack < 0.065) {
            em = [76, 194, 246];
          }
        }
      }

      const idx = (py * w + px) * 4;
      diffImg.data[idx] = rgb[0];
      diffImg.data[idx + 1] = rgb[1];
      diffImg.data[idx + 2] = rgb[2];
      diffImg.data[idx + 3] = 255;

      emImg.data[idx] = em[0];
      emImg.data[idx + 1] = em[1];
      emImg.data[idx + 2] = em[2];
      emImg.data[idx + 3] = 255;

      const cNoise = cloudN(sx * 2.4 + 9.2, sy * 2.8 - 3.4, 3);
      const cAlpha = sim.cloudCoverage > 0.02 ? Math.max(0, Math.min(1, (cNoise - (0.58 - sim.cloudCoverage * 0.65)) * 2.6)) : 0;
      clImg.data[idx] = 246;
      clImg.data[idx + 1] = 250;
      clImg.data[idx + 2] = 255;
      clImg.data[idx + 3] = clampByte(cAlpha * 185);
    }
  }

  diffCtx.putImageData(diffImg, 0, 0);
  emCtx.putImageData(emImg, 0, 0);
  clCtx.putImageData(clImg, 0, 0);

  const diffuse = new THREE.CanvasTexture(diffC);
  diffuse.colorSpace = THREE.SRGBColorSpace;
  const emissive = new THREE.CanvasTexture(emC);
  emissive.colorSpace = THREE.SRGBColorSpace;
  const clouds = new THREE.CanvasTexture(clC);
  clouds.colorSpace = THREE.SRGBColorSpace;
  return { diffuse, emissive, clouds };
}

const VALID_PLANET_STYLES = new Set<PlanetStyle>(["terran", "ecumenopolis", "arid", "oceanic", "exotic"]);

export function buildThreePlanet(seed: string, rawStyle?: string): ThreeSceneResult {
  const style: PlanetStyle = rawStyle && VALID_PLANET_STYLES.has(rawStyle as PlanetStyle)
    ? (rawStyle as PlanetStyle)
    : "terran";
  const sim = simulatePlanet(seed, style);
  const rand = random(`${seed}:three-planet-v1`);
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];

  const { diffuse, emissive, clouds } = buildPlanetMaps(seed, sim);
  disposables.push(diffuse, emissive, clouds);

  // Starfield backdrop
  const starCount = 650;
  const starPos = new Float32Array(starCount * 3);
  for (let i = 0; i < starCount; i++) {
    const theta = rand() * Math.PI * 2;
    const phi = Math.acos(2 * rand() - 1);
    const r = 6.2 + rand() * 3.5;
    starPos[i * 3] = r * Math.sin(phi) * Math.cos(theta);
    starPos[i * 3 + 1] = r * Math.cos(phi);
    starPos[i * 3 + 2] = r * Math.sin(phi) * Math.sin(theta);
  }
  const starGeo = new THREE.BufferGeometry();
  starGeo.setAttribute("position", new THREE.BufferAttribute(starPos, 3));
  const starMat = new THREE.PointsMaterial({ color: 0xe6eefc, size: 0.032, transparent: true, opacity: 0.85 });
  group.add(new THREE.Points(starGeo, starMat));
  disposables.push(starGeo, starMat);

  // Planet pivot with axial tilt
  const pivot = new THREE.Group();
  pivot.rotation.z = sim.axialTilt;
  group.add(pivot);

  const planetGeo = new THREE.SphereGeometry(0.46, 56, 40);
  const planetMat = new THREE.MeshStandardMaterial({
    map: diffuse,
    emissive: new THREE.Color(0xffffff),
    emissiveMap: emissive,
    emissiveIntensity: sim.style === "ecumenopolis" ? 0.85 : sim.style === "exotic" ? 1.05 : 0.45,
    roughness: sim.style === "oceanic" || sim.style === "terran" ? 0.56 : 0.84,
    metalness: sim.style === "ecumenopolis" ? 0.25 : 0.04,
  });
  const planetMesh = new THREE.Mesh(planetGeo, planetMat);
  pivot.add(planetMesh);
  disposables.push(planetGeo, planetMat);

  // Cloud layer
  let cloudMesh: THREE.Mesh | null = null;
  if (sim.cloudCoverage > 0.04) {
    const cloudGeo = new THREE.SphereGeometry(0.472, 48, 34);
    const cloudMat = new THREE.MeshStandardMaterial({
      map: clouds,
      transparent: true,
      depthWrite: false,
      roughness: 0.9,
    });
    cloudMesh = new THREE.Mesh(cloudGeo, cloudMat);
    pivot.add(cloudMesh);
    disposables.push(cloudGeo, cloudMat);
  }

  // Rayleigh Fresnel Atmosphere Halo
  const atmoGeo = new THREE.SphereGeometry(0.505, 44, 32);
  const atmoMat = new THREE.ShaderMaterial({
    vertexShader: FRESNEL_VS,
    fragmentShader: FRESNEL_FS,
    uniforms: {
      uColor: {
        value: new THREE.Color(sim.atmoColor[0] / 255, sim.atmoColor[1] / 255, sim.atmoColor[2] / 255),
      },
    },
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.FrontSide,
  });
  pivot.add(new THREE.Mesh(atmoGeo, atmoMat));
  disposables.push(atmoGeo, atmoMat);

  // Planetary Ring
  if (sim.hasRing) {
    const ringGeo = new THREE.RingGeometry(0.46 * sim.ringInnerMult, 0.46 * sim.ringOuterMult, 72);
    ringGeo.rotateX(Math.PI / 2);
    const ringMat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(sim.ringColor[0] / 255, sim.ringColor[1] / 255, sim.ringColor[2] / 255),
      transparent: true,
      opacity: 0.62,
      roughness: 0.82,
      side: THREE.DoubleSide,
    });
    const ringMesh = new THREE.Mesh(ringGeo, ringMat);
    ringMesh.rotation.z = sim.ringTilt * 0.45;
    pivot.add(ringMesh);
    disposables.push(ringGeo, ringMat);
  }

  // Orbiting Moons
  const moonNodes: Array<{ mesh: THREE.Mesh; dist: number; angle: number; speed: number; yOff: number }> = [];
  const moonGeo = new THREE.SphereGeometry(1, 20, 16);
  disposables.push(moonGeo);
  for (const m of sim.moons) {
    const mMat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(m.tint[0] / 255, m.tint[1] / 255, m.tint[2] / 255),
      roughness: 0.9,
    });
    const mMesh = new THREE.Mesh(moonGeo, mMat);
    const mr = 0.46 * m.radiusMult;
    mMesh.scale.setScalar(mr);
    const dist = 0.46 * (1.28 + (m.orbitMult - 1.35) * 0.72);
    mMesh.position.set(Math.cos(m.angle) * dist, Math.sin(m.angle) * 0.14, Math.sin(m.angle) * dist);
    group.add(mMesh);
    disposables.push(mMat);
    moonNodes.push({ mesh: mMesh, dist, angle: m.angle, speed: 0.08 + rand() * 0.09, yOff: Math.sin(m.angle) * 0.14 });
  }

  return {
    group,
    update(timeSec: number) {
      planetMesh.rotation.y = timeSec * 0.065;
      if (cloudMesh) cloudMesh.rotation.y = timeSec * 0.088;
      for (const mn of moonNodes) {
        const a = mn.angle + timeSec * mn.speed;
        mn.mesh.position.set(Math.cos(a) * mn.dist, mn.yOff, Math.sin(a) * mn.dist);
      }
    },
    dispose() {
      for (const d of disposables) d.dispose();
    },
  };
}
