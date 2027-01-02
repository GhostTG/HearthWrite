import * as THREE from "three";
import type { SolarStarSpec } from "../solarSim";
import { type Disposable, GLSL_NOISE, type StarAssembly } from "./spaceShaders";

/* ============================================================================
   3. Cratered Normal-Mapped 3D Moon
   ============================================================================ */
export function createCrateredMoon(
  radius: number,
  sunDir: THREE.Vector3,
  sunPos: THREE.Vector3 | null,
  tint: THREE.Color,
  seed: number,
): { mesh: THREE.Mesh; setSunDir: (dir: THREE.Vector3) => void; dispose: () => void } {
  const geo = new THREE.SphereGeometry(radius, 36, 28);
  const mat = new THREE.ShaderMaterial({
    uniforms: {
      uSunDir: { value: sunDir.clone().normalize() },
      uSunPos: { value: sunPos ? sunPos.clone() : new THREE.Vector3(0, 0, 0) },
      uUseSunPos: { value: sunPos ? 1.0 : 0.0 },
      uTint: { value: tint.clone() },
      uSeed: { value: seed },
    },
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;
      void main() {
        vLocalPos = position;
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        mat3 mm = mat3(modelMatrix);
        vMX = normalize(mm[0]);
        vMY = normalize(mm[1]);
        vMZ = normalize(mm[2]);
        vWorldNormal = normalize(mm * normal);
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uSunDir;
      uniform vec3 uSunPos;
      uniform float uUseSunPos;
      uniform vec3 uTint;
      uniform float uSeed;
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;
      ${GLSL_NOISE}

      float moonH(vec3 p) {
        vec3 sp = p + vec3(uSeed);
        float maria = fbm2(sp * 2.2) * 0.35;
        vec2 c1 = fastCell3D(sp * 4.2);
        vec2 c2 = fastCell3D(sp * 9.8 + 3.7);
        float bowl1 = smoothstep(0.0, 0.36, c1.x) - exp(-sq((c1.x - 0.38) / 0.055)) * 0.28;
        float bowl2 = smoothstep(0.0, 0.32, c2.x) - exp(-sq((c2.x - 0.34) / 0.06)) * 0.16;
        return maria + bowl1 * 0.55 + bowl2 * 0.22;
      }

      void main() {
        vec3 p = normalize(vLocalPos);
        vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
        float h0 = moonH(p);
        vec3 upRef = abs(p.y) < 0.99 ? vec3(0.0, 1.0, 0.0) : vec3(1.0, 0.0, 0.0);
        vec3 T = normalize(cross(upRef, p));
        vec3 B = cross(p, T);
        float eps = 0.006;
        float hT = moonH(normalize(p + T * eps));
        float hB = moonH(normalize(p + B * eps));
        vec2 grad = clamp(vec2((hT - h0) / eps, (hB - h0) / eps) * 0.075, vec2(-1.3), vec2(1.3));
        vec3 localN = normalize(p - T * grad.x - B * grad.y);
        vec3 N = normalize(mat3(vMX, vMY, vMZ) * localN);

        float ndl = max(0.0, dot(N, L)) * smoothstep(-0.08, 0.18, dot(normalize(vWorldNormal), L));
        vec3 col = uTint * mix(0.42, 1.05, clamp(h0 + 0.35, 0.0, 1.0));
        gl_FragColor = vec4(col * (0.015 + ndl * 1.95), 1.0);
      }
    `,
  });
  const mesh = new THREE.Mesh(geo, mat);
  return {
    mesh,
    setSunDir: (dir: THREE.Vector3) => {
      mat.uniforms.uSunDir.value.copy(dir);
    },
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}


/* ============================================================================
   4. Detailed 3D Orbital Ring Station & Fantasy Brass Celestial Astrolabe
   ============================================================================ */
export function createOrbitalStation(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const hullMat = new THREE.MeshStandardMaterial({ color: 0x9aa4b2, roughness: 0.38, metalness: 0.78 });
  const darkHull = new THREE.MeshStandardMaterial({ color: 0x3b4452, roughness: 0.55, metalness: 0.72 });
  const warmGlow = new THREE.MeshBasicMaterial({ color: new THREE.Color(2.4, 1.65, 0.75) });
  const cyanGlow = new THREE.MeshBasicMaterial({ color: new THREE.Color(0.55, 2.1, 2.8) });
  const panelMat = new THREE.MeshStandardMaterial({ color: 0x1e385c, roughness: 0.22, metalness: 0.85 });
  disposables.push(hullMat, darkHull, warmGlow, cyanGlow, panelMat);

  const outerGeo = new THREE.TorusGeometry(0.052, 0.006, 12, 48);
  outerGeo.rotateX(Math.PI / 2);
  g.add(new THREE.Mesh(outerGeo, hullMat));
  disposables.push(outerGeo);

  const litGeo = new THREE.TorusGeometry(0.052, 0.0018, 8, 48);
  litGeo.rotateX(Math.PI / 2);
  const litBand = new THREE.Mesh(litGeo, warmGlow);
  litBand.position.y = 0.0045;
  g.add(litBand);
  disposables.push(litGeo);

  const spokeGeo = new THREE.BoxGeometry(0.104, 0.004, 0.005);
  disposables.push(spokeGeo);
  for (let i = 0; i < 4; i++) {
    const spoke = new THREE.Mesh(spokeGeo, darkHull);
    spoke.rotation.y = (i * Math.PI) / 4;
    g.add(spoke);
  }

  const spireGeo = new THREE.CylinderGeometry(0.007, 0.013, 0.068, 12);
  g.add(new THREE.Mesh(spireGeo, hullMat));
  disposables.push(spireGeo);

  const beaconGeo = new THREE.SphereGeometry(0.005, 10, 10);
  const beaconTop = new THREE.Mesh(beaconGeo, cyanGlow);
  beaconTop.position.y = 0.038;
  g.add(beaconTop);
  disposables.push(beaconGeo);

  const wingGeo = new THREE.BoxGeometry(0.044, 0.0012, 0.016);
  disposables.push(wingGeo);
  for (const dir of [-1, 1]) {
    const wing = new THREE.Mesh(wingGeo, panelMat);
    wing.position.set(dir * 0.076, 0, 0);
    g.add(wing);
  }

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}


export function createFantasyAstrolabe(radius: number): {
  group: THREE.Group;
  update: (timeSec: number) => void;
  dispose: () => void;
} {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();
  const brassMat = new THREE.MeshStandardMaterial({
    color: 0xd4a66a,
    emissive: new THREE.Color(0x523018),
    emissiveIntensity: 0.45,
    roughness: 0.34,
    metalness: 0.82,
  });
  const emberMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(1.9, 1.05, 0.55) });
  disposables.push(brassMat, emberMat);

  const ring1Geo = new THREE.TorusGeometry(radius * 1.38, 0.0045, 10, 96);
  const ring1 = new THREE.Mesh(ring1Geo, brassMat);
  ring1.rotation.x = Math.PI * 0.42;
  group.add(ring1);
  disposables.push(ring1Geo);

  const ring2Geo = new THREE.TorusGeometry(radius * 1.54, 0.0032, 10, 96);
  const ring2 = new THREE.Mesh(ring2Geo, brassMat);
  ring2.rotation.set(Math.PI * 0.56, 0.38, 0.24);
  group.add(ring2);
  disposables.push(ring2Geo);

  const nodeGeo = new THREE.OctahedronGeometry(0.011, 0);
  disposables.push(nodeGeo);
  for (let i = 0; i < 8; i++) {
    const a = (i / 8) * Math.PI * 2;
    const node = new THREE.Mesh(nodeGeo, i % 2 === 0 ? emberMat : brassMat);
    node.position.set(Math.cos(a) * radius * 1.38, Math.sin(a) * radius * 1.38, 0);
    ring1.add(node);
  }

  return {
    group,
    update: (timeSec: number) => {
      ring1.rotation.z = timeSec * 0.05;
      ring2.rotation.y = 0.38 - timeSec * 0.035;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}


/* ============================================================================
   5. Multi-Layer Animated Plasma Star + Prominence Loops + GLSL Corona
   ============================================================================ */
export function createCinematicStar(spec: SolarStarSpec, radius: number): StarAssembly {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();

  const coreCol = new THREE.Color(spec.hexCore);
  const midCol = new THREE.Color(spec.mid[0] / 255, spec.mid[1] / 255, spec.mid[2] / 255);
  const edgeCol = new THREE.Color(spec.halo[0] / 255, spec.halo[1] / 255, spec.halo[2] / 255);

  const starGeo = new THREE.SphereGeometry(radius, 56, 42);
  const starMat = new THREE.ShaderMaterial({
    uniforms: {
      uTime: { value: 2.8 },
      uCore: { value: coreCol },
      uMid: { value: midCol },
      uEdge: { value: edgeCol },
    },
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        vLocalPos = position;
        vec4 mv = modelViewMatrix * vec4(position, 1.0);
        vNormal = normalize(normalMatrix * normal);
        vViewDir = normalize(-mv.xyz);
        gl_Position = projectionMatrix * mv;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      uniform vec3 uCore;
      uniform vec3 uMid;
      uniform vec3 uEdge;
      varying vec3 vLocalPos;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      ${GLSL_NOISE}

      void main() {
        vec3 p = normalize(vLocalPos) * 4.6;
        vec2 w2 = vec2(
          fbm2(p + vec3(uTime * 0.09, -uTime * 0.06, 0.0)),
          fbm2(p + vec3(4.2, uTime * 0.08, -uTime * 0.07))
        );
        vec3 warp = vec3(w2.x, w2.y, -w2.x * 0.65 + w2.y * 0.55);
        float gran = fbm3(p * 1.75 + warp * 0.95) * 0.5 + 0.5;
        float fine = ridged2(p * 4.4 + warp * 0.55);
        float spots = smoothstep(0.18, 0.34, fbm2(p * 0.85 + vec3(1.8)) * 0.5 + 0.5);

        float ndv = max(0.0, dot(vNormal, vViewDir));
        float limbDark = spow(ndv, 0.65);
        float chromoRim = spow(1.0 - ndv, 3.6);

        float temp = clamp(gran * 0.58 + fine * 0.42, 0.0, 1.0) * (0.28 + 0.72 * spots);
        vec3 col = mix(uEdge * 0.85, uMid, smoothstep(0.16, 0.58, temp));
        col = mix(col, uCore, smoothstep(0.62, 0.95, temp));
        col *= (0.55 + 0.85 * limbDark);
        col += mix(uMid, uCore, 0.55) * chromoRim * 2.25;
        gl_FragColor = vec4(col * 1.52, 1.0);
      }
    `,
  });
  group.add(new THREE.Mesh(starGeo, starMat));
  disposables.push(starGeo, starMat);

  // 3D Magnetic Solar Prominence Loops
  const promMat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    uniforms: {
      uMid: { value: midCol.clone() },
      uEdge: { value: edgeCol.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uMid;
      uniform vec3 uEdge;
      varying vec2 vUv;
      void main() {
        float arch = sin(vUv.x * 3.14159265);
        float core = sin(vUv.y * 3.14159265);
        vec3 col = mix(uEdge, uMid * 1.4, arch * core);
        float alpha = pow(max(1e-4, arch), 0.65) * pow(max(1e-4, core), 1.5) * 0.95;
        gl_FragColor = vec4(col * 2.6, alpha);
      }
    `,
  });
  disposables.push(promMat);

  const loopConfigs = [
    { rotY: 0.4, rotZ: 0.25, span: 0.55, height: 1.46 },
    { rotY: 2.35, rotZ: -0.42, span: 0.48, height: 1.38 },
    { rotY: -1.45, rotZ: 0.58, span: 0.42, height: 1.32 },
  ];
  const promGroup = new THREE.Group();
  for (const lc of loopConfigs) {
    const pts: THREE.Vector3[] = [];
    for (let i = 0; i <= 20; i++) {
      const t = i / 20;
      const a = (t - 0.5) * lc.span;
      const lift = radius * (0.94 + Math.sin(t * Math.PI) * (lc.height - 0.94));
      pts.push(new THREE.Vector3(Math.cos(a) * lift, Math.sin(t * Math.PI) * radius * 0.14, Math.sin(a) * lift));
    }
    const tubeGeo = new THREE.TubeGeometry(new THREE.CatmullRomCurve3(pts), 28, radius * 0.034, 8, false);
    const loopMesh = new THREE.Mesh(tubeGeo, promMat);
    loopMesh.rotation.set(0, lc.rotY, lc.rotZ);
    promGroup.add(loopMesh);
    disposables.push(tubeGeo);
  }
  group.add(promGroup);

  // Dynamic Billboard GLSL Corona + Radial Streamers + Subtle Anamorphic Flare
  const coronaGeo = new THREE.PlaneGeometry(1, 1);
  const coronaMat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    uniforms: {
      uTime: { value: 2.8 },
      uCore: { value: coreCol.clone() },
      uMid: { value: midCol.clone() },
      uEdge: { value: edgeCol.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() {
        vUv = uv;
        vec4 mvCenter = modelViewMatrix * vec4(0.0, 0.0, 0.0, 1.0);
        vec2 scale = vec2(length(modelMatrix[0].xyz), length(modelMatrix[1].xyz));
        mvCenter.xy += position.xy * scale;
        gl_Position = projectionMatrix * mvCenter;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      uniform vec3 uCore;
      uniform vec3 uMid;
      uniform vec3 uEdge;
      varying vec2 vUv;
      ${GLSL_NOISE}

      void main() {
        vec2 p = vUv * 2.0 - 1.0;
        float r = length(p);
        if (r > 1.0) discard;
        float ang = atan(p.y, p.x);

        float rays = 0.65
          + 0.25 * sin(ang * 7.0 + uTime * 0.2)
          + 0.18 * sin(ang * 13.0 - uTime * 0.15)
          + 0.22 * snoise(vec3(cos(ang) * 2.6, sin(ang) * 2.6, r * 2.5 - uTime * 0.2));

        float inner = exp(-r * 6.8);
        float mid = exp(-r * 3.1) * rays;
        float outer = spow(1.0 - r, 2.8) * rays * 0.35;

        float anam = exp(-abs(p.y) * 34.0) * exp(-abs(p.x) * 2.6) * 0.62;
        float anamCore = exp(-abs(p.y) * 95.0) * exp(-abs(p.x) * 4.2) * 0.90;

        vec3 col = uCore * (inner * 2.15 + anamCore * 1.35)
                 + uMid  * (mid * 1.32 + anam * 0.85)
                 + uEdge * (outer * 1.12);
        float alpha = clamp(inner + mid * 0.72 + outer + anam * 0.58, 0.0, 1.0);
        gl_FragColor = vec4(col, alpha);
      }
    `,
  });
  const coronaQuad = new THREE.Mesh(coronaGeo, coronaMat);
  coronaQuad.scale.set(radius * 9.2, radius * 9.2, 1);
  group.add(coronaQuad);
  disposables.push(coronaGeo, coronaMat);

  return {
    group,
    update: (timeSec: number) => {
      starMat.uniforms.uTime.value = timeSec + 2.8;
      coronaMat.uniforms.uTime.value = timeSec + 2.8;
      promGroup.rotation.y = timeSec * 0.08;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}


export function createBinaryPlasmaBridge(
  posA: THREE.Vector3,
  posB: THREE.Vector3,
  colA: THREE.Color,
  colB: THREE.Color,
): StarAssembly {
  const mid = posA.clone().add(posB).multiplyScalar(0.5);
  const span = posA.distanceTo(posB);
  const perp = new THREE.Vector3(-(posB.z - posA.z), 0, posB.x - posA.x).normalize();
  const c1 = mid.clone().addScaledVector(perp, span * 0.24).add(new THREE.Vector3(0, span * 0.12, 0));
  const c2 = mid.clone().addScaledVector(perp, -span * 0.22).add(new THREE.Vector3(0, -span * 0.08, 0));

  const curve = new THREE.CatmullRomCurve3([posA, c1, c2, posB]);
  const geo = new THREE.TubeGeometry(curve, 40, Math.max(0.008, span * 0.045), 10, false);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    uniforms: {
      uTime: { value: 0 },
      uColA: { value: colA.clone() },
      uColB: { value: colB.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      uniform vec3 uColA;
      uniform vec3 uColB;
      varying vec2 vUv;
      void main() {
        float flow = sin(vUv.x * 18.0 - uTime * 3.5) * 0.5 + 0.5;
        float core = sin(vUv.y * 3.14159265);
        float ends = sin(vUv.x * 3.14159265);
        vec3 col = mix(uColA, uColB, vUv.x) * (1.2 + flow * 1.1);
        gl_FragColor = vec4(col, pow(max(1e-4, core), 1.6) * pow(max(1e-4, ends), 0.5) * 0.72);
      }
    `,
  });
  const group = new THREE.Group();
  group.add(new THREE.Mesh(geo, mat));
  return {
    group,
    update: (timeSec: number) => {
      mat.uniforms.uTime.value = timeSec;
    },
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}


/* ============================================================================
   6. Gargantua-Class Relativistic Black Hole / Singularity
   ============================================================================ */
export function createRelativisticBlackHole(radius: number): StarAssembly {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();

  const ehGeo = new THREE.SphereGeometry(radius, 56, 42);
  const ehMat = new THREE.ShaderMaterial({
    vertexShader: /* glsl */ `
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        vec4 mv = modelViewMatrix * vec4(position, 1.0);
        vNormal = normalize(normalMatrix * normal);
        vViewDir = normalize(-mv.xyz);
        gl_Position = projectionMatrix * mv;
      }
    `,
    fragmentShader: /* glsl */ `
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        float ndv = max(0.0, dot(vNormal, vViewDir));
        float photonRing = pow(max(1e-4, 1.0 - ndv), 14.0) * 3.2 + pow(max(1e-4, 1.0 - ndv), 28.0) * 5.2;
        gl_FragColor = vec4(vec3(1.0, 0.72, 0.36) * photonRing, 1.0);
      }
    `,
  });
  const ehMesh = new THREE.Mesh(ehGeo, ehMat);
  ehMesh.renderOrder = 2;
  group.add(ehMesh);
  disposables.push(ehGeo, ehMat);

  // Swirling Turbulent Doppler-Beamed Accretion Disk
  const diskInner = radius * 1.24;
  const diskOuter = radius * 4.75;
  const diskGeo = new THREE.RingGeometry(diskInner, diskOuter, 128, 10);
  diskGeo.rotateX(-Math.PI / 2);
  const diskMat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uInner: { value: diskInner },
      uOuter: { value: diskOuter },
      uTime: { value: 4.2 },
    },
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldTangent;
      void main() {
        vLocalPos = position;
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        vec3 localTan = vec3(-position.z, 0.0, position.x);
        vWorldTangent = normalize(mat3(modelMatrix) * localTan);
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uInner;
      uniform float uOuter;
      uniform float uTime;
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldTangent;
      ${GLSL_NOISE}

      void main() {
        float r = length(vLocalPos.xz);
        float t = clamp((r - uInner) / (uOuter - uInner), 0.0, 1.0);
        float ang = atan(vLocalPos.z, vLocalPos.x);

        float swirlAng = ang + 5.8 / (t + 0.32) - uTime * 0.75;
        vec3 p = vec3(cos(swirlAng) * (1.8 + t * 4.5), t * 6.5, sin(swirlAng) * (1.8 + t * 4.5));
        float f1 = fbm3(p * 1.4) * 0.5 + 0.5;
        float f2 = ridged2(vec3(cos(swirlAng * 1.5) * 3.0, t * 14.0, sin(swirlAng * 1.5) * 3.0));
        float streaks = 0.52 + 0.48 * sin(t * 48.0 + f1 * 6.0);

        float env = smoothstep(0.0, 0.07, t) * spow(1.0 - t, 1.55);
        float density = clamp((f1 * 0.55 + f2 * 0.65) * streaks * env, 0.0, 1.0);

        vec3 tangentDir = normalize(vWorldTangent);
        vec3 toCam = normalize(cameraPosition - vWorldPos);
        float doppler = clamp(dot(tangentDir, toCam) * 0.55 + 1.0, 0.52, 1.72);

        vec3 innerHot = vec3(3.8, 3.1, 2.2);
        vec3 midGold  = vec3(2.5, 1.15, 0.34);
        vec3 outerRed = vec3(0.95, 0.22, 0.06);
        vec3 col = t < 0.28
          ? mix(innerHot, midGold, t / 0.28)
          : mix(midGold, outerRed, (t - 0.28) / 0.72);

        float isco = exp(-t * 16.0) * 1.85;
        col = (col * (0.65 + f2 * 0.85) + innerHot * isco) * doppler;

        gl_FragColor = vec4(col * env * 1.25, clamp(density * 1.35 + isco * 0.6, 0.0, 1.0));
      }
    `,
  });
  group.add(new THREE.Mesh(diskGeo, diskMat));
  disposables.push(diskGeo, diskMat);

  // Gravitationally Lensed Einstein Arch Billboard (view-inclination & Doppler-azimuth aware)
  const lensGeo = new THREE.PlaneGeometry(1, 1);
  const lensMat = new THREE.ShaderMaterial({
    transparent: true,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: { uTime: { value: 4.2 } },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      varying float vCosInc;
      varying vec2 vUp2D;
      varying vec2 vRight2D;
      void main() {
        vUv = uv;
        vec3 bhCenter = (modelMatrix * vec4(0.0, 0.0, 0.0, 1.0)).xyz;
        vec3 diskAxis = normalize(mat3(modelMatrix) * vec3(0.0, 1.0, 0.0));
        vec3 toCam = normalize(cameraPosition - bhCenter);
        vCosInc = dot(diskAxis, toCam);

        vec3 axisView = normalize(mat3(viewMatrix) * diskAxis);
        float projLen = length(axisView.xy);
        vec2 up2D = projLen > 0.002 ? axisView.xy / projLen : vec2(0.0, 1.0);
        vUp2D = up2D;
        vRight2D = vec2(up2D.y, -up2D.x);

        vec4 mvCenter = modelViewMatrix * vec4(0.0, 0.0, 0.0, 1.0);
        vec2 scale = vec2(length(modelMatrix[0].xyz), length(modelMatrix[1].xyz));
        mvCenter.xy += position.xy * scale;
        gl_Position = projectionMatrix * mvCenter;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      varying vec2 vUv;
      varying float vCosInc;
      varying vec2 vUp2D;
      varying vec2 vRight2D;
      ${GLSL_NOISE}

      void main() {
        vec2 p = vUv * 2.0 - 1.0;
        float r = length(p);
        if (r > 1.0) discard;
        float ehR = 0.218;
        float dr = r - ehR;
        if (dr < 0.002) discard;

        float pUp = dot(p, vUp2D);
        float pRight = dot(p, vRight2D);
        float edgeFactor = smoothstep(0.92, 0.22, abs(vCosInc));
        float topWeight = mix(0.56, 1.0, smoothstep(-0.35, 0.35, vCosInc));
        float botWeight = mix(1.0, 0.56, smoothstep(-0.35, 0.35, vCosInc));

        float ang = atan(pUp, pRight);
        float swirl = fbm3(vec3(cos(ang) * 3.5, sin(ang) * 3.5, r * 10.0 - uTime * 0.35)) * 0.5 + 0.5;

        float upperArch = exp(-sq((r - (ehR + 0.068)) / 0.048)) * smoothstep(-0.12, 0.42, pUp / max(0.01, r)) * topWeight * edgeFactor;
        float lowerArch = exp(-sq((r - (ehR + 0.052)) / 0.038)) * smoothstep(-0.08, 0.48, -pUp / max(0.01, r)) * botWeight * edgeFactor;
        float polarRing = exp(-sq((r - (ehR + 0.022)) / 0.026)) * (1.0 - edgeFactor) * 0.42;
        float photon = exp(-sq((r - (ehR + 0.006)) / 0.010)) * 1.9;
        float bloom = exp(-max(0.0, dr) * 5.8) * 0.34 * smoothstep(0.002, 0.025, dr);

        // Matches diskMat Doppler beaming: approaching side (+vRight2D) is brighter from every orbit azimuth
        float doppler = clamp(1.0 + (pRight / max(0.06, r)) * 0.48 * edgeFactor, 0.56, 1.58);
        vec3 col = vec3(3.2, 2.4, 1.45) * photon
                 + mix(vec3(1.65, 0.52, 0.12), vec3(2.8, 1.75, 0.85), swirl) * (upperArch + lowerArch + polarRing) * doppler * 1.25
                 + vec3(1.05, 0.36, 0.11) * bloom;
        float alpha = clamp(photon * 0.72 + (upperArch + lowerArch + polarRing) * 0.82 + bloom, 0.0, 1.0);
        gl_FragColor = vec4(col, alpha);
      }
    `,
  });
  const lensQuad = new THREE.Mesh(lensGeo, lensMat);
  lensQuad.scale.set(radius * 9.2, radius * 9.2, 1);
  group.add(lensQuad);
  disposables.push(lensGeo, lensMat);

  // Twin Relativistic Polar Plasma Jets
  const jetMat = new THREE.ShaderMaterial({
    transparent: true,
    depthWrite: false,
    side: THREE.DoubleSide,
    blending: THREE.AdditiveBlending,
    uniforms: { uTime: { value: 4.2 } },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        vUv = uv;
        vec4 mv = modelViewMatrix * vec4(position, 1.0);
        vNormal = normalize(normalMatrix * normal);
        vViewDir = normalize(-mv.xyz);
        gl_Position = projectionMatrix * mv;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      varying vec2 vUv;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      ${GLSL_NOISE}

      void main() {
        float h = clamp(vUv.y, 0.0, 1.0);
        float ndvJet = abs(dot(normalize(vNormal), normalize(vViewDir)));
        float edge = spow(ndvJet, 2.55);
        float coreBeam = spow(ndvJet, 7.0);
        float knot = fbm2(vec3(vUv.x * 8.0, h * 11.0 - uTime * 1.1, 1.3)) * 0.5 + 0.5;
        float fade = smoothstep(0.0, 0.16, h) * spow(1.0 - h, 1.85);
        vec3 col = mix(vec3(0.28, 0.44, 1.35), vec3(1.55, 2.15, 3.0), coreBeam * (1.0 - h * 0.65));
        float alpha = (edge * 0.55 + coreBeam * 0.85) * fade * (0.42 + 0.58 * knot) * 0.68;
        gl_FragColor = vec4(col * (0.65 + 0.55 * knot), alpha);
      }
    `,
  });
  disposables.push(jetMat);

  const jetLen = radius * 7.6;
  const jetGeo = new THREE.CylinderGeometry(radius * 0.66, radius * 0.07, jetLen, 24, 1, true);
  disposables.push(jetGeo);
  for (const dir of [1, -1]) {
    const jet = new THREE.Mesh(jetGeo, jetMat);
    jet.position.y = dir * (radius * 0.8 + jetLen * 0.5);
    if (dir < 0) jet.rotation.x = Math.PI;
    group.add(jet);
  }

  return {
    group,
    update: (timeSec: number) => {
      const t = timeSec + 4.2;
      diskMat.uniforms.uTime.value = t;
      lensMat.uniforms.uTime.value = t;
      jetMat.uniforms.uTime.value = t;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
