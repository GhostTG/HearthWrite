import { ATLAS_ORBITAL_COLORS } from "../../../../../tokens/palettes/atlas";
import * as THREE from "three";
import { random } from "../engine";
import { simulateSolarSystem, type SolarStarSpec } from "../solarSim";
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
    float rim = pow(1.0 - max(0.0, dot(vNormal, vViewDir)), 2.8);
    gl_FragColor = vec4(uColor, rim * 0.88);
  }
`;

const STAR_VS = `
  varying vec2 vUv;
  varying vec3 vPos;
  void main() {
    vUv = uv;
    vPos = position;
    gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
  }
`;

const STAR_FS = `
  uniform float uTime;
  uniform vec3 uCoreCol;
  uniform vec3 uEdgeCol;
  varying vec2 vUv;
  varying vec3 vPos;
  float hash(vec3 p) {
    return fract(sin(dot(p, vec3(127.1, 311.7, 74.7))) * 43758.5453);
  }
  float noise(vec3 p) {
    vec3 i = floor(p);
    vec3 f = fract(p);
    f = f * f * (3.0 - 2.0 * f);
    return mix(
      mix(mix(hash(i), hash(i + vec3(1,0,0)), f.x), mix(hash(i + vec3(0,1,0)), hash(i + vec3(1,1,0)), f.x), f.y),
      mix(mix(hash(i + vec3(0,0,1)), hash(i + vec3(1,0,1)), f.x), mix(hash(i + vec3(0,1,1)), hash(i + vec3(1,1,1)), f.x), f.y),
      f.z
    );
  }
  void main() {
    vec3 p = normalize(vPos) * 5.2 + vec3(uTime * 0.12, uTime * 0.08, -uTime * 0.10);
    float gran = noise(p) * 0.65 + noise(p * 2.4) * 0.35;
    vec3 col = mix(uEdgeCol, uCoreCol, smoothstep(0.25, 0.82, gran));
    gl_FragColor = vec4(col * 1.18, 1.0);
  }
`;

function createCoronaTexture(coreHex: string, haloHex: string): THREE.CanvasTexture {
  const c = document.createElement("canvas");
  c.width = 256; c.height = 256;
  const ctx = c.getContext("2d")!;
  const g = ctx.createRadialGradient(128, 128, 12, 128, 128, 128);
  g.addColorStop(0, coreHex);
  g.addColorStop(0.26, haloHex);
  g.addColorStop(0.58, "rgba(184, 92, 58, 0.18)");
  g.addColorStop(1, "rgba(0, 0, 0, 0)");
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, 256, 256);
  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

function createPlanetTextures(seed: number, kind: "gas" | "ocean" | "arid" | "ice" | "rock"): { map: THREE.CanvasTexture; emissiveMap?: THREE.CanvasTexture } {
  const c = document.createElement("canvas");
  c.width = 256; c.height = 128;
  const ctx = c.getContext("2d")!;
  const rand = random(`planet-tex:${seed}:${kind}`);

  if (kind === "gas") {
    const bands = ATLAS_ORBITAL_COLORS.gasBands;
    for (let y = 0; y < 128; y++) {
      const idx = Math.floor((y / 128) * 9 + Math.sin(y * 0.12) * 0.8) % bands.length;
      ctx.fillStyle = bands[(idx + bands.length) % bands.length];
      ctx.fillRect(0, y, 256, 2);
    }
    ctx.fillStyle = "rgba(255, 246, 228, 0.18)";
    for (let s = 0; s < 14; s++) {
      ctx.beginPath();
      ctx.ellipse(rand() * 256, rand() * 128, 18 + rand() * 34, 3 + rand() * 5, 0, 0, Math.PI * 2);
      ctx.fill();
    }
  } else if (kind === "ocean") {
    ctx.fillStyle = ATLAS_ORBITAL_COLORS.ocean;
    ctx.fillRect(0, 0, 256, 128);
    // Continents
    ctx.fillStyle = ATLAS_ORBITAL_COLORS.continents;
    for (let k = 0; k < 18; k++) {
      ctx.beginPath();
      ctx.ellipse(rand() * 256, 18 + rand() * 92, 12 + rand() * 26, 8 + rand() * 16, rand() * 3, 0, Math.PI * 2);
      ctx.fill();
    }
    // Swirling white cloud wisps
    ctx.fillStyle = "rgba(246, 250, 255, 0.28)";
    for (let k = 0; k < 22; k++) {
      ctx.beginPath();
      ctx.ellipse(rand() * 256, rand() * 128, 16 + rand() * 30, 3 + rand() * 5, 0.1, 0, Math.PI * 2);
      ctx.fill();
    }
    // Night-side city lights emissive map!
    const ec = document.createElement("canvas");
    ec.width = 256; ec.height = 128;
    const ectx = ec.getContext("2d")!;
    ectx.fillStyle = ATLAS_ORBITAL_COLORS.emissiveOff;
    ectx.fillRect(0, 0, 256, 128);
    ectx.fillStyle = ATLAS_ORBITAL_COLORS.cityLights;
    for (let k = 0; k < 42; k++) {
      ectx.fillRect(rand() * 256, 24 + rand() * 80, 2, 2);
    }
    const map = new THREE.CanvasTexture(c);
    map.colorSpace = THREE.SRGBColorSpace;
    const emissiveMap = new THREE.CanvasTexture(ec);
    emissiveMap.colorSpace = THREE.SRGBColorSpace;
    return { map, emissiveMap };
  } else if (kind === "ice") {
    ctx.fillStyle = ATLAS_ORBITAL_COLORS.ice;
    ctx.fillRect(0, 0, 256, 128);
    ctx.fillStyle = "rgba(216, 236, 252, 0.32)";
    for (let y = 0; y < 128; y += 8) ctx.fillRect(0, y, 256, 3);
  } else if (kind === "arid") {
    ctx.fillStyle = ATLAS_ORBITAL_COLORS.arid;
    ctx.fillRect(0, 0, 256, 128);
    ctx.fillStyle = "rgba(118, 48, 28, 0.40)";
    for (let k = 0; k < 24; k++) {
      ctx.beginPath(); ctx.arc(rand() * 256, rand() * 128, 6 + rand() * 16, 0, Math.PI * 2); ctx.fill();
    }
  } else {
    ctx.fillStyle = ATLAS_ORBITAL_COLORS.rock;
    ctx.fillRect(0, 0, 256, 128);
    ctx.fillStyle = "rgba(52, 46, 42, 0.42)";
    for (let k = 0; k < 32; k++) {
      ctx.beginPath(); ctx.arc(rand() * 256, rand() * 128, 3 + rand() * 10, 0, Math.PI * 2); ctx.fill();
    }
  }
  const map = new THREE.CanvasTexture(c);
  map.colorSpace = THREE.SRGBColorSpace;
  return { map };
}

function createRingTexture(): THREE.CanvasTexture {
  const c = document.createElement("canvas");
  c.width = 256; c.height = 16;
  const ctx = c.getContext("2d")!;
  for (let x = 0; x < 256; x++) {
    const f = x / 255;
    const gap = Math.abs(f - 0.56) < 0.045 ? 0.08 : 1.0;
    const alpha = Math.sin(f * Math.PI) * (0.45 + 0.35 * Math.sin(f * 36.0)) * gap;
    ctx.fillStyle = `rgba(226, 198, 156, ${Math.max(0, Math.min(0.85, alpha)).toFixed(3)})`;
    ctx.fillRect(x, 0, 1, 16);
  }
  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

/**
 * Phase 5 — Tier 2 3D Solar System Orrery Builder (Stellaris quality):
 * - Animated GLSL Plasma Star + volumetric corona sprite + central PointLight
 * - Procedural cloud-banded, cratered, and city-lit PBR planets + Fresnel atmospheric rim glow
 * - Translucent multi-band planetary dust rings, 3D moons, GPU-instanced asteroid belt & 3D starfield
 */
export function buildThreeOrbital(seed: string, scale = 1.0): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const sim = simulateSolarSystem(seed);
  const rand = random(`${seed}:three-orbital-stars`);
  const s = Math.max(0.5, Math.min(1.6, scale));
  const starY = 0.04;

  // 1. Deep 3D Parallax Starfield (THREE.Points)
  const starCount = 650;
  const starPos = new Float32Array(starCount * 3);
  for (let i = 0; i < starCount; i++) {
    const r = 3.2 + rand() * 4.5;
    const theta = rand() * Math.PI * 2;
    const phi = Math.acos(2 * rand() - 1);
    starPos[i * 3] = r * Math.sin(phi) * Math.cos(theta);
    starPos[i * 3 + 1] = r * Math.cos(phi);
    starPos[i * 3 + 2] = r * Math.sin(phi) * Math.sin(theta);
  }
  const starGeo = new THREE.BufferGeometry();
  starGeo.setAttribute("position", new THREE.BufferAttribute(starPos, 3));
  const starPtsMat = new THREE.PointsMaterial({ color: 0xf6eadc, size: 0.022, transparent: true, opacity: 0.72, sizeAttenuation: true });
  disposables.push(starGeo, starPtsMat);
  group.add(new THREE.Points(starGeo, starPtsMat));

  // 2. Animated GLSL Plasma Star(s) from shared solarSim (single or binary!)
  const starUniformsList: Array<{ uTime: { value: number } }> = [];
  const addStarBody = (st: SolarStarSpec, sx: number, sz: number, sizeScale = 1) => {
    const uniforms = {
      uTime: { value: 0 },
      uCoreCol: { value: new THREE.Color(st.hexCore) },
      uEdgeCol: { value: new THREE.Color(st.hexEdge) },
    };
    starUniformsList.push(uniforms);
    const r = st.radiusNorm * s * sizeScale;
    const sunGeo = new THREE.SphereGeometry(r, 32, 32);
    const sunMat = new THREE.ShaderMaterial({ vertexShader: STAR_VS, fragmentShader: STAR_FS, uniforms });
    disposables.push(sunGeo, sunMat);
    const sunMesh = new THREE.Mesh(sunGeo, sunMat);
    sunMesh.position.set(sx, starY, sz);
    group.add(sunMesh);

    const coronaTex = createCoronaTexture("rgba(255, 250, 232, 0.95)", st.haloCss);
    const coronaMat = new THREE.SpriteMaterial({ map: coronaTex, transparent: true, blending: THREE.AdditiveBlending, depthWrite: false });
    disposables.push(coronaTex, coronaMat);
    const coronaSprite = new THREE.Sprite(coronaMat);
    coronaSprite.position.set(sx, starY, sz);
    coronaSprite.scale.set(r * 5.8, r * 5.8, 1);
    group.add(coronaSprite);
  };

  if (sim.isBinary && sim.secondaryStar) {
    const sep = sim.binarySepNorm * s;
    addStarBody(sim.primaryStar, -Math.cos(sim.binaryAngle) * sep, -Math.sin(sim.binaryAngle) * sep, 0.82);
    addStarBody(sim.secondaryStar, Math.cos(sim.binaryAngle) * sep, Math.sin(sim.binaryAngle) * sep, 0.64);
  } else {
    addStarBody(sim.primaryStar, 0, 0, 1);
  }

  // Central Star Point Light illuminates every planet's sunlit hemisphere!
  const starLight = new THREE.PointLight(sim.primaryStar.hexCore, 3.4, 8.0, 0.8);
  starLight.position.set(0, starY, 0);
  group.add(starLight);

  // 3. Exact 1:1 PBR Planets, Fresnel Atmospheres, Rings & Moons from solarSim
  const ringTex = createRingTexture();
  const brassMat = new THREE.MeshBasicMaterial({ color: 0xc8a472, transparent: true, opacity: 0.32 });
  disposables.push(ringTex, brassMat);

  const spinningPlanets: Array<{ mesh: THREE.Object3D; speed: number }> = [];
  const minR = sim.isBinary ? 0.26 : 0.24;
  const maxR = 0.94;

  for (const p of sim.planets) {
    const orbitR = minR + p.orbitFrac * (maxR - minR);
    const ang = p.angle + sim.planeTilt;

    // Fine brass orbital track torus
    const trackGeo = new THREE.TorusGeometry(orbitR, 0.0014, 6, 96);
    trackGeo.rotateX(Math.PI / 2);
    disposables.push(trackGeo);
    const track = new THREE.Mesh(trackGeo, brassMat);
    track.position.y = starY;
    group.add(track);

    const pRadius = p.radiusNorm * Math.min(1.25, s);
    const { map, emissiveMap } = createPlanetTextures(p.texSeed, p.kind);
    disposables.push(map);
    if (emissiveMap) disposables.push(emissiveMap);

    const pGeo = new THREE.SphereGeometry(pRadius, 28, 28);
    const pMat = new THREE.MeshStandardMaterial({
      map,
      emissive: emissiveMap ? new THREE.Color(0xffc264) : new THREE.Color(0x000000),
      emissiveMap,
      emissiveIntensity: emissiveMap ? 0.75 : 0,
      roughness: p.kind === "ocean" ? 0.45 : 0.82,
      metalness: 0.04,
    });
    disposables.push(pGeo, pMat);

    const pGroup = new THREE.Group();
    pGroup.position.set(Math.cos(ang) * orbitR, starY, Math.sin(ang) * orbitR);

    const pMesh = new THREE.Mesh(pGeo, pMat);
    pGroup.add(pMesh);
    spinningPlanets.push({ mesh: pMesh, speed: p.spinSpeed });

    // Fresnel Atmospheric Rim Glow Shell
    const atmoGeo = new THREE.SphereGeometry(pRadius * 1.07, 24, 24);
    const atmoMat = new THREE.ShaderMaterial({
      vertexShader: FRESNEL_VS,
      fragmentShader: FRESNEL_FS,
      uniforms: { uColor: { value: new THREE.Color(p.atmoHex) } },
      transparent: true,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
    });
    disposables.push(atmoGeo, atmoMat);
    pGroup.add(new THREE.Mesh(atmoGeo, atmoMat));

    // Translucent Multi-Band Dust Rings (synced 1:1 with 2D hasRing & ringTilt!)
    if (p.hasRing) {
      const outer = pRadius * Math.max(2.1, p.ringScale + 0.25);
      const rGeo = new THREE.RingGeometry(pRadius * 1.38, outer, 64);
      const posAttr = rGeo.attributes.position as THREE.BufferAttribute;
      const uvAttr = rGeo.attributes.uv as THREE.BufferAttribute;
      for (let v = 0; v < posAttr.count; v++) {
        const vx = posAttr.getX(v), vy = posAttr.getY(v);
        const rad = Math.hypot(vx, vy);
        const t = (rad - pRadius * 1.38) / Math.max(1e-4, outer - pRadius * 1.38);
        uvAttr.setXY(v, t, 0.5);
      }
      const rMat = new THREE.MeshStandardMaterial({
        map: ringTex,
        transparent: true,
        side: THREE.DoubleSide,
        roughness: 0.72,
        depthWrite: false,
      });
      disposables.push(rGeo, rMat);
      const rMesh = new THREE.Mesh(rGeo, rMat);
      rMesh.rotation.x = Math.PI * 0.5 + 0.34;
      rMesh.rotation.y = p.ringTilt;
      pGroup.add(rMesh);
    }

    // Orbiting Moons (synced 1:1 with 2D moons[])
    for (const m of p.moons) {
      const mGeo = new THREE.SphereGeometry(pRadius * m.radiusMult, 14, 14);
      const mMat = new THREE.MeshStandardMaterial({ color: 0xc2b8ae, roughness: 0.90 });
      disposables.push(mGeo, mMat);
      const mMesh = new THREE.Mesh(mGeo, mMat);
      const md = pRadius * m.distMult;
      mMesh.position.set(Math.cos(m.angle) * md, pRadius * 0.22, Math.sin(m.angle) * md);
      pGroup.add(mMesh);
    }

    group.add(pGroup);
  }

  // 4. GPU-Instanced 3D Asteroid Belt (synced 1:1 with 2D belt!)
  let astMesh: THREE.InstancedMesh | null = null;
  if (sim.belt.enabled && sim.belt.asteroids.length > 0) {
    const astGeo = new THREE.DodecahedronGeometry(0.0065, 0);
    const astMat = new THREE.MeshStandardMaterial({ color: 0x9c8e80, roughness: 0.92 });
    disposables.push(astGeo, astMat);
    astMesh = new THREE.InstancedMesh(astGeo, astMat, sim.belt.asteroids.length);
    const dummy = new THREE.Object3D();
    const beltR = minR + sim.belt.orbitFrac * (maxR - minR);
    const beltW = sim.belt.widthFrac * (maxR - minR);
    sim.belt.asteroids.forEach((ast, idx) => {
      const ang = ast.angle + sim.planeTilt;
      const r = beltR + ast.radialJitter * beltW;
      dummy.position.set(Math.cos(ang) * r, starY + ast.yJitter * 0.024, Math.sin(ang) * r);
      dummy.scale.set(ast.scale, ast.scale * 0.75, ast.scale * 1.15);
      dummy.rotation.set(idx * 0.7, idx * 1.1, idx * 0.4);
      dummy.updateMatrix();
      astMesh!.setMatrixAt(idx, dummy.matrix);
    });
    astMesh.instanceMatrix.needsUpdate = true;
    group.add(astMesh);
  }

  return {
    group,
    update: (timeSec: number) => {
      for (const u of starUniformsList) {
        u.uTime.value = timeSec;
      }
      for (const sp of spinningPlanets) {
        sp.mesh.rotation.y = timeSec * sp.speed;
      }
      if (astMesh) astMesh.rotation.y = timeSec * 0.025;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
