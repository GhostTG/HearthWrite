import * as THREE from "three";
import { random } from "../engine";
import { type Disposable, GLSL_NOISE } from "./spaceShaders";

/* ============================================================================
   7. Ecliptic Dust, Habitable Zone Mist, Fading Trails, Asteroids & Space Props
   ============================================================================ */
export function createEclipticDustDisk(
  innerR: number,
  outerR: number,
  tint: THREE.Color,
): { mesh: THREE.Mesh; dispose: () => void } {
  const geo = new THREE.RingGeometry(innerR, outerR, 96, 1);
  geo.rotateX(-Math.PI / 2);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uInner: { value: innerR },
      uOuter: { value: outerR },
      uTint: { value: tint.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec3 vPos;
      void main() { vPos = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform float uInner;
      uniform float uOuter;
      uniform vec3 uTint;
      varying vec3 vPos;
      ${GLSL_NOISE}
      void main() {
        float r = length(vPos.xz);
        float t = clamp((r - uInner) / max(0.001, uOuter - uInner), 0.0, 1.0);
        float ang = atan(vPos.z, vPos.x);
        float swirl = fbm2(vec3(cos(ang + t * 3.0) * 2.2, t * 4.0, sin(ang + t * 3.0) * 2.2)) * 0.5 + 0.5;
        float radial = smoothstep(0.0, 0.28, t) * spow(1.0 - t, 2.8);
        gl_FragColor = vec4(uTint * (0.35 + swirl * 0.75), radial * 0.12);
      }
    `,
  });
  return {
    mesh: new THREE.Mesh(geo, mat),
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}


export function createHabitableZoneMist(innerR: number, outerR: number): { mesh: THREE.Mesh; dispose: () => void } {
  const midR = (innerR + outerR) * 0.5;
  const halfW = Math.max(0.03, (outerR - innerR) * 0.5);
  const geo = new THREE.RingGeometry(Math.max(0.1, midR - halfW * 1.9), midR + halfW * 1.9, 96, 1);
  geo.rotateX(-Math.PI / 2);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uMid: { value: midR },
      uSigma: { value: halfW * 0.72 },
    },
    vertexShader: /* glsl */ `
      varying vec3 vP;
      void main() { vP = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform float uMid;
      uniform float uSigma;
      varying vec3 vP;
      void main() {
        float r = length(vP.xz);
        float rd = (r - uMid) / max(0.01, uSigma);
        float g = exp(-rd * rd);
        gl_FragColor = vec4(vec3(0.22, 0.58, 0.74), g * 0.13);
      }
    `,
  });
  return {
    mesh: new THREE.Mesh(geo, mat),
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}


export function createFadingOrbitTrail(
  orbitR: number,
  planetAngle: number,
  tint: THREE.Color,
  thickness = 0.0018,
): { mesh: THREE.Mesh; dispose: () => void } {
  const geo = new THREE.TorusGeometry(orbitR, thickness, 6, 128);
  geo.rotateX(Math.PI / 2);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uTint: { value: tint.clone() },
      uAngle: { value: planetAngle },
    },
    vertexShader: /* glsl */ `
      varying vec3 vPos;
      void main() { vPos = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uTint;
      uniform float uAngle;
      varying vec3 vPos;
      void main() {
        float ang = atan(vPos.z, vPos.x);
        float d = mod(uAngle - ang + 6.2831853, 6.2831853) / 6.2831853;
        float trail = 0.12 + pow(max(1e-4, 1.0 - d), 3.2) * 0.92;
        gl_FragColor = vec4(uTint * (0.85 + pow(max(1e-4, 1.0 - d), 5.0) * 1.15), trail * 0.54);
      }
    `,
  });
  return {
    mesh: new THREE.Mesh(geo, mat),
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}


export function createRichAsteroidBelt(
  seed: string,
  beltR: number,
  beltW: number,
  yCenter: number,
  count = 720,
): { group: THREE.Group; beltMesh: THREE.InstancedMesh; dispose: () => void } {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();
  const rand = random(`${seed}:rich-belt-v1`);

  const baseGeo = new THREE.IcosahedronGeometry(0.0046, 1);
  const pos = baseGeo.attributes.position as THREE.BufferAttribute;
  for (let i = 0; i < pos.count; i++) {
    const x = pos.getX(i);
    const y = pos.getY(i);
    const z = pos.getZ(i);
    const n = 0.72 + 0.42 * Math.sin(x * 380 + y * 240) * Math.cos(z * 310 - x * 190);
    pos.setXYZ(i, x * n * 1.18, y * n * 0.78, z * n);
  }
  baseGeo.computeVertexNormals();

  const mat = new THREE.MeshStandardMaterial({
    color: 0xffffff,
    roughness: 0.92,
    metalness: 0.08,
    flatShading: true,
  });
  disposables.push(baseGeo, mat);

  const inst = new THREE.InstancedMesh(baseGeo, mat, count);
  disposables.push(inst);
  const dummy = new THREE.Object3D();
  const col = new THREE.Color();
  for (let i = 0; i < count; i++) {
    const ang = (i / count) * Math.PI * 2 + (rand() - 0.5) * 0.18;
    const r = beltR + (rand() - 0.5) * beltW * 1.35;
    const y = yCenter + (rand() - 0.5) * 0.030;
    const sc = 0.35 + Math.pow(rand(), 2.2) * 1.85;
    dummy.position.set(Math.cos(ang) * r, y, Math.sin(ang) * r);
    dummy.scale.set(sc * (0.8 + rand() * 0.5), sc * (0.6 + rand() * 0.4), sc * (0.8 + rand() * 0.5));
    dummy.rotation.set(rand() * Math.PI * 2, rand() * Math.PI * 2, rand() * Math.PI * 2);
    dummy.updateMatrix();
    inst.setMatrixAt(i, dummy.matrix);

    const tone = 0.34 + rand() * 0.42;
    col.setRGB(tone * 1.12, tone * 0.98, tone * 0.86);
    inst.setColorAt(i, col);
  }
  inst.instanceMatrix.needsUpdate = true;
  if (inst.instanceColor) inst.instanceColor.needsUpdate = true;
  group.add(inst);

  const dust = createEclipticDustDisk(
    Math.max(0.1, beltR - beltW * 0.85),
    beltR + beltW * 0.85,
    new THREE.Color(0xa68c72),
  );
  dust.mesh.position.y = yCenter;
  group.add(dust.mesh);
  disposables.push(dust);

  return {
    group,
    beltMesh: inst,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}


export function createJumpGate(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const metal = new THREE.MeshStandardMaterial({ color: 0x7b8898, roughness: 0.36, metalness: 0.82 });
  const glowMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(0.55, 2.2, 3.2) });
  disposables.push(metal, glowMat);

  const rimGeo = new THREE.TorusGeometry(0.052, 0.006, 10, 36);
  g.add(new THREE.Mesh(rimGeo, metal));
  disposables.push(rimGeo);

  const pylonGeo = new THREE.BoxGeometry(0.013, 0.026, 0.013);
  const tipGeo = new THREE.SphereGeometry(0.0042, 8, 8);
  disposables.push(pylonGeo, tipGeo);
  for (let i = 0; i < 3; i++) {
    const a = (i / 3) * Math.PI * 2;
    const pylon = new THREE.Mesh(pylonGeo, metal);
    pylon.position.set(Math.cos(a) * 0.060, Math.sin(a) * 0.060, 0);
    pylon.rotation.z = a - Math.PI / 2;
    g.add(pylon);
    const tip = new THREE.Mesh(tipGeo, glowMat);
    tip.position.set(Math.cos(a) * 0.045, Math.sin(a) * 0.045, 0);
    g.add(tip);
  }

  const portalGeo = new THREE.CircleGeometry(0.046, 32);
  const portalMat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      varying vec2 vUv;
      ${GLSL_NOISE}
      void main() {
        vec2 p = vUv * 2.0 - 1.0;
        float r = length(p);
        if (r > 1.0) discard;
        float ang = atan(p.y, p.x);
        float swirl = fbm2(vec3(cos(ang + r * 5.0) * 2.5, sin(ang + r * 5.0) * 2.5, r * 4.0)) * 0.5 + 0.5;
        float ring = spow(r, 2.4) * 1.4 + (1.0 - r) * 0.45;
        vec3 col = mix(vec3(0.25, 0.85, 1.8), vec3(1.6, 2.5, 3.2), swirl * ring);
        gl_FragColor = vec4(col, (0.35 + swirl * 0.55) * smoothstep(1.0, 0.72, r));
      }
    `,
  });
  g.add(new THREE.Mesh(portalGeo, portalMat));
  disposables.push(portalGeo, portalMat);

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}


export function createSpaceComet(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const coreGeo = new THREE.IcosahedronGeometry(0.012, 1);
  const coreMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(1.4, 2.1, 2.8) });
  g.add(new THREE.Mesh(coreGeo, coreMat));
  disposables.push(coreGeo, coreMat);

  const tailGeo = new THREE.ConeGeometry(0.018, 0.14, 16, 1, true);
  tailGeo.rotateZ(-Math.PI / 2);
  tailGeo.translate(0.072, 0, 0);
  const tailMat = new THREE.MeshBasicMaterial({
    color: new THREE.Color(0.45, 1.4, 2.4),
    transparent: true,
    opacity: 0.42,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.DoubleSide,
  });
  g.add(new THREE.Mesh(tailGeo, tailMat));
  disposables.push(tailGeo, tailMat);

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}


export function createPulsarNode(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const coreGeo = new THREE.SphereGeometry(0.022, 24, 18);
  const coreMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(2.2, 2.6, 3.6) });
  g.add(new THREE.Mesh(coreGeo, coreMat));
  disposables.push(coreGeo, coreMat);

  const beamGeo = new THREE.ConeGeometry(0.026, 0.24, 16, 1, true);
  const beamMat = new THREE.MeshBasicMaterial({
    color: new THREE.Color(0.65, 1.65, 3.2),
    transparent: true,
    opacity: 0.52,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.DoubleSide,
  });
  disposables.push(beamGeo, beamMat);

  for (const dir of [1, -1]) {
    const b = new THREE.Mesh(beamGeo, beamMat);
    b.position.y = dir * 0.125;
    if (dir > 0) b.rotation.x = Math.PI;
    g.add(b);
  }
  g.rotation.z = 0.42;

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
