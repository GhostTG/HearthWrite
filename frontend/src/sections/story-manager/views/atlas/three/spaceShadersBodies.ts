import * as THREE from "three";
import { type Disposable, GLSL_NOISE, PLANET_KIND_ID, type ProceduralPlanetAssembly, type ProceduralPlanetOptions } from "./spaceShaders";

export function createProceduralPlanet(opts: ProceduralPlanetOptions): ProceduralPlanetAssembly {
  const {
    radius,
    kind,
    seed,
    sunDir = new THREE.Vector3(0.76, 0.24, 0.42).normalize(),
    sunPos = null,
    hasRing = false,
    ringInner = 1.36,
    ringOuter = 2.24,
    ringTiltX = 0.28,
    ringTiltZ = 0.20,
    ringTintA = kind === "volcanic" ? new THREE.Color(0xc28a6c) : new THREE.Color(0xe6d4bc),
    ringTintB = kind === "volcanic" ? new THREE.Color(0x6b4538) : new THREE.Color(0x9a8874),
    atmoColor,
    sunsetColor = new THREE.Color(0xff6b2e),
    cloudCoverage = 0.42,
    axialTilt = 0.18,
    segments = 88,
  } = opts;

  const disposables: Disposable[] = [];
  const root = new THREE.Group();
  root.rotation.z = axialTilt;

  const kindId = PLANET_KIND_ID[kind];
  const hasClouds = cloudCoverage > 0.04 && (kind === "terran" || kind === "volcanic" || kind === "oceanic" || kind === "ecumenopolis");

  const ringQuat = new THREE.Quaternion().setFromEuler(new THREE.Euler(ringTiltX, 0, ringTiltZ));
  const ringNormalLocal = new THREE.Vector3(0, 1, 0).applyQuaternion(ringQuat).normalize();

  const sharedSunDir = sunDir.clone().normalize();
  const sharedSunPos = sunPos ? sunPos.clone() : new THREE.Vector3(0, 0, 0);
  const useSunPos = sunPos ? 1.0 : 0.0;

  const surfaceUniforms = {
    uKind: { value: kindId },
    uSeed: { value: seed },
    uTime: { value: 0 },
    uSunDir: { value: sharedSunDir.clone() },
    uSunPos: { value: sharedSunPos.clone() },
    uUseSunPos: { value: useSunPos },
    uAtmoCol: { value: atmoColor.clone() },
    uSunsetCol: { value: sunsetColor.clone() },
    uCloudCov: { value: hasClouds ? cloudCoverage : 0.0 },
    uCloudRot: { value: 0.22 },
    uHasRing: { value: hasRing ? 1.0 : 0.0 },
    uRingNormal: { value: ringNormalLocal.clone() },
    uRingInner: { value: radius * ringInner },
    uRingOuter: { value: radius * ringOuter },
  };

  const planetMat = new THREE.ShaderMaterial({
    uniforms: surfaceUniforms,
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
      uniform int uKind;
      uniform float uSeed;
      uniform float uTime;
      uniform vec3 uSunDir;
      uniform vec3 uSunPos;
      uniform float uUseSunPos;
      uniform vec3 uAtmoCol;
      uniform vec3 uSunsetCol;
      uniform float uCloudCov;
      uniform float uCloudRot;
      uniform float uHasRing;
      uniform vec3 uRingNormal;
      uniform float uRingInner;
      uniform float uRingOuter;

      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;

      ${GLSL_NOISE}

      mat2 rot2(float a) {
        float c = cos(a), s = sin(a);
        return mat2(c, -s, s, c);
      }

      float ringDensity(float t) {
        if (t < 0.0 || t > 1.0) return 0.0;
        float env = smoothstep(0.0, 0.08, t) * smoothstep(1.0, 0.90, t);
        float cRing = smoothstep(0.0, 0.22, t) * (1.0 - smoothstep(0.22, 0.26, t)) * 0.34;
        float bRing = smoothstep(0.22, 0.27, t) * (1.0 - smoothstep(0.60, 0.625, t)) * 0.96;
        float aRing = smoothstep(0.675, 0.70, t) * (1.0 - smoothstep(0.96, 1.0, t)) * 0.68;
        float enckeD = (t - 0.87) / 0.012;
        float encke = 1.0 - exp(-enckeD * enckeD) * 0.88;
        float bands = 0.74 + 0.16 * sin(t * 92.0) + 0.10 * sin(t * 235.0 + 1.4);
        return clamp((cRing + bRing + aRing) * encke * bands * env, 0.0, 1.0);
      }

      float sampleClouds(vec3 p) {
        vec3 q = p;
        q.xz = rot2(uCloudRot) * q.xz;
        float shear = sin(q.y * 4.2) * 0.22;
        q.xz = rot2(shear) * q.xz;
        vec3 warp = vec3(
          fbm(q * 2.4 + vec3(uSeed + 4.1, 1.2, 3.7), 3),
          fbm(q * 2.4 + vec3(8.3, uSeed + 2.4, 1.1), 3),
          fbm(q * 2.4 + vec3(2.9, 5.7, uSeed + 6.2), 3)
        );
        float c = fbm(q * 3.4 + warp * 0.56, 5);
        float thresh = 0.34 - uCloudCov * 0.44;
        return smoothstep(thresh, thresh + 0.38, c);
      }

      float planetHeight(vec3 p) {
        vec3 sp = p + vec3(uSeed * 1.37, -uSeed * 0.83, uSeed * 0.59);
        if (uKind == 0 || uKind == 7) {
          vec3 warp = vec3(fbm(sp * 1.55, 2), fbm(sp * 1.55 + 5.2, 2), fbm(sp * 1.55 + 9.4, 2));
          float cont = fbm(sp * 1.95 + warp * 0.48, 4);
          float ridges = ridgedFbm(sp * 5.8 + warp * 0.35, 3);
          return cont + max(0.0, cont - 0.05) * ridges * 0.65;
        } else if (uKind == 1) {
          vec3 warp = vec3(fbm(sp * 2.0, 2), fbm(sp * 2.0 + 4.1, 2), fbm(sp * 2.0 + 7.7, 2));
          vec2 cell = fastCell3D(sp * 3.1 + warp * 0.55);
          float crack = cell.y - cell.x;
          float ridges = ridgedFbm(sp * 5.0, 3);
          return ridges * 0.68 + smoothstep(0.0, 0.14, crack) * 0.42;
        } else if (uKind == 2) {
          float lat = p.y * 5.8 + fbm(sp * 3.2, 3) * 0.55;
          return sin(lat * 2.4) * 0.35 + fbm(vec3(p.x * 3.0, lat * 1.6, p.z * 3.0), 3) * 0.4;
        } else if (uKind == 3) {
          vec2 cell = fastCell3D(sp * 3.8 + fbm(sp * 2.0, 2) * 0.42);
          return smoothstep(0.0, 0.14, cell.y - cell.x) * 0.6 + fbm(sp * 4.8, 3) * 0.35;
        } else if (uKind == 6) {
          float lon = atan(p.z, p.x);
          float lat = asin(clamp(p.y, -1.0, 1.0));
          float sector = step(0.14, abs(sin(lon * 16.0))) * step(0.14, abs(sin(lat * 14.0)));
          float tier = floor((fbm(sp * 3.2, 3) * 0.5 + 0.5) * 4.0) / 4.0;
          return tier * 0.55 + sector * 0.25;
        } else {
          float base = fbm(sp * 2.6, 4) * 0.55 + ridgedFbm(sp * 5.5, 3) * 0.35;
          vec2 v1 = fastCell3D(sp * 4.6);
          float crater = smoothstep(0.0, 0.36, v1.x) - exp(-sq((v1.x - 0.38) / 0.06)) * 0.22;
          return base + (crater - 0.5) * 0.42;
        }
      }

      void main() {
        vec3 p = normalize(vLocalPos);
        vec3 V = normalize(cameraPosition - vWorldPos);
        vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
        vec3 geomN = normalize(vWorldNormal);

        vec3 up = abs(p.y) < 0.99 ? vec3(0.0, 1.0, 0.0) : vec3(1.0, 0.0, 0.0);
        vec3 T = normalize(cross(up, p));
        vec3 B = cross(p, T);
        float eps = 0.0045;
        float h0 = planetHeight(p);
        float hx = planetHeight(normalize(p + T * eps));
        float hy = planetHeight(normalize(p + B * eps));

        float seaLevel = uKind == 7 ? 0.28 : 0.02;
        bool isOcean = ((uKind == 0 || uKind == 7) && h0 < seaLevel);
        float bumpAmt = uKind == 2 ? 0.014 : (isOcean ? 0.003 : (uKind == 1 ? 0.072 : (uKind == 6 ? 0.052 : 0.036)));
        vec3 localN = normalize(p - ((hx - h0) / eps) * bumpAmt * T - ((hy - h0) / eps) * bumpAmt * B);
        mat3 rotM = mat3(vMX, vMY, vMZ);
        vec3 N = normalize(rotM * localN);

        float ndlGeom = dot(geomN, L);
        float ndl = dot(N, L);
        float dayLit = smoothstep(-0.12, 0.24, ndlGeom) * max(0.0, ndl);
        float twilight = exp(-sq((ndlGeom + 0.02) / 0.22));
        float nightMask = smoothstep(0.10, -0.22, ndlGeom);

        vec3 albedo = vec3(0.5);
        vec3 emissive = vec3(0.0);
        float roughness = 0.85;
        float specMask = 0.0;
        vec3 sp = p + vec3(uSeed * 1.37, -uSeed * 0.83, uSeed * 0.59);
        float absLat = abs(p.y);

        if (uKind == 0 || uKind == 7) {
          float det = fbm(sp * 9.5, 4);
          float moisture = fbm(sp * 2.5 + vec3(11.3, 4.7, 2.2), 4);
          float iceLat = uKind == 7 ? 0.86 : 0.82;
          if (absLat > iceLat + det * 0.09) {
            albedo = mix(vec3(0.76, 0.84, 0.92), vec3(0.94, 0.97, 1.0), smoothstep(iceLat, 0.93, absLat));
            roughness = 0.42;
            specMask = 0.25;
          } else if (isOcean) {
            float depth = clamp((seaLevel - h0) * (uKind == 7 ? 2.4 : 3.4), 0.0, 1.0);
            vec3 shallow = uKind == 7 ? vec3(0.06, 0.56, 0.66) : vec3(0.07, 0.46, 0.58);
            vec3 midSea  = vec3(0.03, 0.17, 0.34);
            vec3 abyss   = vec3(0.012, 0.055, 0.14);
            albedo = depth < 0.28 ? mix(shallow, midSea, depth / 0.28) : mix(midSea, abyss, (depth - 0.28) / 0.72);
            roughness = 0.15;
            specMask = 0.95;
          } else {
            float landH = clamp((h0 - seaLevel) * 2.2, 0.0, 1.0);
            float aridBand = uKind == 7 ? 0.0 : exp(-sq((absLat - 0.26) / 0.16)) * smoothstep(-0.25, 0.45, -moisture + 0.18);
            vec3 forest = mix(vec3(0.08, 0.24, 0.11), vec3(0.18, 0.34, 0.15), clamp(moisture + 0.5, 0.0, 1.0));
            vec3 desert = mix(vec3(0.54, 0.40, 0.24), vec3(0.68, 0.52, 0.32), clamp(det + 0.5, 0.0, 1.0));
            vec3 tundra = vec3(0.32, 0.33, 0.27);
            vec3 rock   = vec3(0.36, 0.33, 0.30);
            vec3 snow   = vec3(0.90, 0.93, 0.96);

            albedo = mix(forest, desert, clamp(aridBand * 1.25, 0.0, 1.0));
            albedo = mix(albedo, tundra, smoothstep(0.58, 0.80, absLat));
            albedo = mix(albedo, rock, smoothstep(0.36, 0.62, landH));
            albedo = mix(albedo, snow, smoothstep(0.68, 0.86, landH + det * 0.08));
            roughness = 0.88;

            if (nightMask > 0.01 && absLat < 0.72 && landH < 0.36) {
              float coastBias = smoothstep(0.32, 0.0, landH);
              float region = smoothstep(0.08, 0.52, fbm(sp * 5.8 + 3.1, 3) + coastBias * 0.32);
              float roads = 1.0 - smoothstep(0.0, 0.09, abs(snoise(sp * 24.0)));
              float hubs = spow(snoise(sp * 42.0 + 7.4), 3.0);
              float micro = spow(snoise(sp * 95.0), 4.0);
              float cityAmt = region * (hubs * 2.8 + roads * 0.55 + micro * 2.4);
              vec3 cityCol = mix(vec3(1.0, 0.58, 0.22), vec3(1.0, 0.86, 0.54), clamp(hubs * 1.5, 0.0, 1.0));
              emissive += cityCol * cityAmt * nightMask * 2.35;
            }
          }
        } else if (uKind == 1) {
          vec3 warp = vec3(fbm(sp * 2.0, 2), fbm(sp * 2.0 + 4.1, 2), fbm(sp * 2.0 + 7.7, 2));
          vec2 cell = fastCell3D(sp * 3.1 + warp * 0.55);
          float seam = cell.y - cell.x;
          float activity = smoothstep(-0.18, 0.42, fbm(sp * 1.45 + warp * 0.4, 3));
          float fineCrack = abs(snoise(sp * 13.0 + warp * 0.85));

          float majorRift = smoothstep(0.075 * (0.35 + activity * 1.25), 0.0, seam) * (0.28 + 0.92 * activity);
          float hairline  = smoothstep(0.042, 0.0, fineCrack) * smoothstep(0.28, 0.01, seam) * activity * 0.72;
          float caldera   = smoothstep(0.20, 0.03, cell.x) * smoothstep(0.22, 0.62, activity) * 1.05;
          float heat = clamp(majorRift + hairline + caldera, 0.0, 1.35);

          float rockVar = clamp(fbm(sp * 9.5, 4) * 0.5 + 0.5, 0.0, 1.0);
          vec3 obsidian = mix(vec3(0.018, 0.015, 0.020), vec3(0.065, 0.048, 0.044), rockVar);
          vec3 scorched = vec3(0.11, 0.068, 0.052);
          albedo = mix(obsidian, scorched, smoothstep(0.45, 0.90, h0));
          roughness = mix(0.86, 0.30, smoothstep(0.25, 0.78, rockVar));
          specMask = 0.24;

          if (heat > 0.02) {
            vec3 lavaDark = vec3(0.75, 0.06, 0.01);
            vec3 lavaMid  = vec3(1.65, 0.34, 0.03);
            vec3 lavaCore = vec3(2.95, 1.55, 0.42);
            vec3 lavaCol = heat < 0.62
              ? mix(lavaDark, lavaMid, heat / 0.62)
              : mix(lavaMid, lavaCore, clamp((heat - 0.62) / 0.58, 0.0, 1.0));
            float pulse = 0.92 + 0.08 * sin(uTime * 1.4 + sp.x * 8.0);
            emissive += lavaCol * smoothstep(0.02, 0.52, heat) * pulse * 1.08;
            albedo = mix(albedo, vec3(0.18, 0.03, 0.01), clamp(heat, 0.0, 1.0));
          }
        } else if (uKind == 2) {
          vec3 warp = vec3(fbm(sp * 2.5, 4), fbm(sp * 2.5 + 4.1, 4), fbm(sp * 2.5 + 8.2, 4));
          float bandCoord = p.y * 7.2 + warp.x * 0.48 + fbm(vec3(p.x * 4.5, p.y * 12.0, p.z * 4.5) + warp * 0.6, 5) * 0.42;
          float b1 = sin(bandCoord * 2.1) * 0.5 + 0.5;
          float b2 = sin(bandCoord * 4.8 + 1.3) * 0.5 + 0.5;
          vec3 cream = vec3(0.86, 0.76, 0.60);
          vec3 ochre = vec3(0.68, 0.44, 0.25);
          vec3 rust  = vec3(0.46, 0.22, 0.14);
          vec3 slate = vec3(0.32, 0.28, 0.26);
          albedo = mix(ochre, cream, smoothstep(0.2, 0.85, b1));
          albedo = mix(albedo, rust, smoothstep(0.55, 0.95, b2) * 0.65);
          albedo = mix(albedo, slate, smoothstep(0.65, 0.96, absLat) * 0.72);
          vec3 stormPos = normalize(vec3(0.76, -0.28, 0.58));
          vec3 sd = p - stormPos;
          float stormDist = length(vec2(dot(sd, normalize(vec3(-0.58, 0.0, 0.76))) * 0.62, sd.y * 1.35));
          float stormMask = smoothstep(0.22, 0.04, stormDist);
          float swirl = sin(stormDist * 45.0 + atan(sd.y, sd.x) * 2.0) * 0.5 + 0.5;
          albedo = mix(albedo, mix(vec3(0.72, 0.24, 0.13), vec3(0.95, 0.68, 0.46), swirl), stormMask * 0.88);
          roughness = 0.78;
        } else if (uKind == 3) {
          vec2 cell = fastCell3D(sp * 3.8 + fbm(sp * 2.0, 2) * 0.42);
          float fissure = smoothstep(0.11, 0.0, cell.y - cell.x);
          albedo = mix(vec3(0.48, 0.68, 0.84), vec3(0.86, 0.94, 1.0), clamp(h0 + 0.25, 0.0, 1.0));
          albedo = mix(albedo, vec3(0.14, 0.42, 0.66), fissure * 0.85);
          emissive += vec3(0.18, 0.78, 1.25) * fissure * (0.35 + nightMask * 0.75);
          roughness = 0.34;
          specMask = 0.48;
        } else if (uKind == 6) {
          // ---- ECUMENOPOLIS / PLANET-WIDE MEGACITY (Dark Armored Gunmetal + Glowing Transit Arteries) ----
          float lon = atan(p.z, p.x);
          float lat = asin(clamp(p.y, -1.0, 1.0));
          float plate = clamp(fbm(sp * 4.5, 4) * 0.5 + 0.5, 0.0, 1.0);
          albedo = mix(vec3(0.022, 0.028, 0.042), vec3(0.095, 0.11, 0.145), plate);
          roughness = mix(0.55, 0.24, plate);
          specMask = 0.52;

          float majorLon = 1.0 - smoothstep(0.0, 0.055, abs(sin(lon * 22.0)));
          float majorLat = 1.0 - smoothstep(0.0, 0.055, abs(sin(lat * 18.0)));
          float minorGrid = (1.0 - smoothstep(0.0, 0.20, abs(sin(lon * 68.0)))) * (1.0 - smoothstep(0.0, 0.20, abs(sin(lat * 56.0))));
          float density = smoothstep(-0.35, 0.40, fbm(sp * 4.8 + 2.3, 3));
          float micro = spow(snoise(sp * 92.0), 2.6);
          float isHub = majorLon * majorLat * smoothstep(0.22, 0.65, density);
          float litMask = 0.24 + nightMask * 1.15;

          vec3 amberGrid = vec3(2.25, 1.24, 0.40) * (max(majorLon, majorLat) * 0.85 + minorGrid * 0.95 + micro * 1.85) * (0.35 + density * 0.85);
          vec3 cyanSpire = vec3(0.45, 2.20, 3.05) * isHub * 2.65;
          emissive += (amberGrid + cyanSpire) * litMask;
        } else {
          float t = clamp(h0 + 0.45, 0.0, 1.0);
          albedo = uKind == 4
            ? mix(vec3(0.42, 0.18, 0.10), vec3(0.82, 0.54, 0.32), t)
            : mix(vec3(0.20, 0.18, 0.17), vec3(0.54, 0.48, 0.44), t);
          roughness = 0.92;
        }

        float cloudShadow = 1.0;
        if (uCloudCov > 0.05) {
          vec3 sunLocal = normalize(L * rotM);
          vec3 tangentSun = sunLocal - p * dot(p, sunLocal);
          float cs = sampleClouds(normalize(p + tangentSun * 0.026));
          cloudShadow = 1.0 - cs * (uKind == 1 ? 0.42 : 0.60);
        }

        float ringShadow = 1.0;
        if (uHasRing > 0.5) {
          vec3 sunLocal = normalize(L * rotM);
          float denom = dot(sunLocal, uRingNormal);
          if (abs(denom) > 0.001) {
            float tHit = -dot(vLocalPos, uRingNormal) / denom;
            if (tHit > 0.0) {
              vec3 hitPos = vLocalPos + sunLocal * tHit;
              float rt = (length(hitPos) - uRingInner) / max(0.001, uRingOuter - uRingInner);
              ringShadow = 1.0 - ringDensity(rt) * 0.80;
            }
          }
        }

        float shadowFactor = cloudShadow * ringShadow;
        vec3 sunColor = mix(vec3(1.0, 0.96, 0.90), uSunsetCol * 1.15, twilight * 0.65);
        vec3 direct = albedo * sunColor * dayLit * shadowFactor * 2.25;

        vec3 H = normalize(L + V);
        float specPow = mix(96.0, 18.0, roughness);
        float spec = spow(dot(N, H), specPow) * specMask * dayLit * shadowFactor;
        vec3 specular = sunColor * spec * (isOcean ? 1.65 : 0.55);

        vec3 ambient = albedo * vec3(0.018, 0.024, 0.036);
        if (uKind == 1) {
          ambient += vec3(0.06, 0.015, 0.005) * (1.0 - dayLit);
        }

        float ndv = max(0.0, dot(geomN, V));
        float fresnel = spow(1.0 - ndv, 3.1);
        float litRim = smoothstep(-0.32, 0.52, ndlGeom);
        vec3 atmoTint = mix(uAtmoCol, uSunsetCol, twilight * 0.65);
        vec3 atmoRim = atmoTint * fresnel * litRim * (uKind == 1 ? 1.35 : 1.15);

        gl_FragColor = vec4(ambient + direct + specular + atmoRim + emissive, 1.0);
      }
    `,
  });

  const planetGeo = new THREE.SphereGeometry(radius, segments, Math.round(segments * 0.72));
  const planetMesh = new THREE.Mesh(planetGeo, planetMat);
  root.add(planetMesh);
  disposables.push(planetGeo, planetMat);

  // Separate Swirling Cloud Deck
  let cloudMesh: THREE.Mesh | null = null;
  let cloudMat: THREE.ShaderMaterial | null = null;
  if (hasClouds) {
    const cloudGeo = new THREE.SphereGeometry(radius * 1.016, Math.max(40, Math.round(segments * 0.85)), Math.max(28, Math.round(segments * 0.6)));
    cloudMat = new THREE.ShaderMaterial({
      transparent: true,
      depthWrite: false,
      uniforms: {
        uSeed: { value: seed },
        uCloudCov: { value: cloudCoverage },
        uCloudRot: { value: 0.22 },
        uSunDir: { value: sharedSunDir.clone() },
        uSunPos: { value: sharedSunPos.clone() },
        uUseSunPos: { value: useSunPos },
        uSunsetCol: { value: sunsetColor.clone() },
        uIsVolcanic: { value: kind === "volcanic" ? 1.0 : 0.0 },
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
        uniform float uSeed;
        uniform float uCloudCov;
        uniform float uCloudRot;
        uniform vec3 uSunDir;
        uniform vec3 uSunPos;
        uniform float uUseSunPos;
        uniform vec3 uSunsetCol;
        uniform float uIsVolcanic;
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vWorldNormal;
        varying vec3 vMX;
        varying vec3 vMY;
        varying vec3 vMZ;
        ${GLSL_NOISE}
        mat2 rot2(float a) { float c = cos(a), s = sin(a); return mat2(c, -s, s, c); }

        float cloudField(vec3 p) {
          vec3 q = p;
          q.xz = rot2(uCloudRot) * q.xz;
          float shear = sin(q.y * 4.2) * 0.22;
          q.xz = rot2(shear) * q.xz;
          vec3 warp = vec3(
            fbm(q * 2.4 + vec3(uSeed + 4.1, 1.2, 3.7), 3),
            fbm(q * 2.4 + vec3(8.3, uSeed + 2.4, 1.1), 3),
            fbm(q * 2.4 + vec3(2.9, 5.7, uSeed + 6.2), 3)
          );
          float c = fbm(q * 3.4 + warp * 0.56, 5);
          float thresh = 0.34 - uCloudCov * 0.44;
          return smoothstep(thresh, thresh + 0.38, c);
        }

        void main() {
          vec3 p = normalize(vLocalPos);
          vec3 N = normalize(vWorldNormal);
          vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
          float dens = cloudField(p);
          if (dens < 0.01) discard;

          mat3 rotM = mat3(vMX, vMY, vMZ);
          vec3 sunLocal = normalize(L * rotM);
          vec3 tSun = sunLocal - p * dot(p, sunLocal);
          float densSun = cloudField(normalize(p + tSun * 0.012));
          float selfLit = clamp(1.0 - max(0.0, densSun - dens) * 1.4, 0.35, 1.15);

          float ndl = dot(N, L);
          float day = smoothstep(-0.14, 0.32, ndl);
          float twi = exp(-sq((ndl + 0.02) / 0.20));

          if (uIsVolcanic > 0.5) {
            vec3 ashLit = vec3(0.28, 0.20, 0.18) * day * 1.4;
            vec3 underGlow = vec3(1.45, 0.36, 0.06) * (0.28 + 0.55 * (1.0 - day)) * smoothstep(0.15, 0.75, dens);
            gl_FragColor = vec4(ashLit + underGlow, dens * 0.62);
          } else {
            vec3 base = mix(vec3(0.03, 0.04, 0.07), vec3(1.12, 1.13, 1.16) * selfLit, day);
            base += uSunsetCol * twi * 0.58;
            gl_FragColor = vec4(base, dens * 0.84);
          }
        }
      `,
    });
    cloudMesh = new THREE.Mesh(cloudGeo, cloudMat);
    root.add(cloudMesh);
    disposables.push(cloudGeo, cloudMat);
  }

  // Sun-Directional Outer Back-Side Atmospheric Halo
  const haloGeo = new THREE.SphereGeometry(radius * 1.135, 48, 36);
  const haloMat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.BackSide,
    uniforms: {
      uAtmoCol: { value: atmoColor.clone() },
      uSunsetCol: { value: sunsetColor.clone() },
      uSunDir: { value: sharedSunDir.clone() },
      uSunPos: { value: sharedSunPos.clone() },
      uUseSunPos: { value: useSunPos },
      uIntensity: { value: kind === "volcanic" ? 1.35 : 1.18 },
    },
    vertexShader: /* glsl */ `
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      void main() {
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        vWorldNormal = normalize(mat3(modelMatrix) * normal);
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uAtmoCol;
      uniform vec3 uSunsetCol;
      uniform vec3 uSunDir;
      uniform vec3 uSunPos;
      uniform float uUseSunPos;
      uniform float uIntensity;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      void main() {
        vec3 N = normalize(vWorldNormal);
        vec3 V = normalize(cameraPosition - vWorldPos);
        vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
        float rim = pow(clamp(dot(-N, V), 1e-4, 1.0), 3.6);
        float ndl = dot(N, L);
        float sunMask = smoothstep(-0.35, 0.52, ndl);
        float twiD = (ndl + 0.06) / 0.28;
        float twi = exp(-twiD * twiD);
        vec3 col = mix(uAtmoCol, uSunsetCol, twi * 0.58);
        gl_FragColor = vec4(col * uIntensity * 1.45, rim * sunMask * 0.92);
      }
    `,
  });
  root.add(new THREE.Mesh(haloGeo, haloMat));
  disposables.push(haloGeo, haloMat);

  // Analytical Shadowed Multi-Band Planetary Rings
  let ringMat: THREE.ShaderMaterial | null = null;
  if (hasRing) {
    const rGeo = new THREE.RingGeometry(radius * ringInner, radius * ringOuter, 128, 1);
    rGeo.rotateX(-Math.PI / 2);
    ringMat = new THREE.ShaderMaterial({
      transparent: true,
      side: THREE.DoubleSide,
      depthWrite: false,
      uniforms: {
        uInner: { value: radius * ringInner },
        uOuter: { value: radius * ringOuter },
        uPlanetRadius: { value: radius * 1.005 },
        uSunDir: { value: sharedSunDir.clone() },
        uSunPos: { value: sharedSunPos.clone() },
        uUseSunPos: { value: useSunPos },
        uRingTintA: { value: ringTintA.clone() },
        uRingTintB: { value: ringTintB.clone() },
      },
      vertexShader: /* glsl */ `
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vPlanetCenter;
        void main() {
          vLocalPos = position;
          vec4 wp = modelMatrix * vec4(position, 1.0);
          vWorldPos = wp.xyz;
          vPlanetCenter = (modelMatrix * vec4(0.0, 0.0, 0.0, 1.0)).xyz;
          gl_Position = projectionMatrix * viewMatrix * wp;
        }
      `,
      fragmentShader: /* glsl */ `
        uniform float uInner;
        uniform float uOuter;
        uniform float uPlanetRadius;
        uniform vec3 uSunDir;
        uniform vec3 uSunPos;
        uniform float uUseSunPos;
        uniform vec3 uRingTintA;
        uniform vec3 uRingTintB;
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vPlanetCenter;

        float ringDensity(float t) {
          if (t < 0.0 || t > 1.0) return 0.0;
          float env = smoothstep(0.0, 0.08, t) * smoothstep(1.0, 0.90, t);
          float cRing = smoothstep(0.0, 0.22, t) * (1.0 - smoothstep(0.22, 0.26, t)) * 0.34;
          float bRing = smoothstep(0.22, 0.27, t) * (1.0 - smoothstep(0.60, 0.625, t)) * 0.96;
          float aRing = smoothstep(0.675, 0.70, t) * (1.0 - smoothstep(0.96, 1.0, t)) * 0.68;
          float enckeD = (t - 0.87) / 0.012;
        float encke = 1.0 - exp(-enckeD * enckeD) * 0.88;
          float bands = 0.74 + 0.16 * sin(t * 92.0) + 0.10 * sin(t * 235.0 + 1.4);
          return clamp((cRing + bRing + aRing) * encke * bands * env, 0.0, 1.0);
        }

        void main() {
          float r = length(vLocalPos.xz);
          float t = (r - uInner) / max(0.001, uOuter - uInner);
          float dens = ringDensity(t);
          if (dens < 0.01) discard;

          vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
          vec3 V = normalize(cameraPosition - vWorldPos);

          vec3 oc = vWorldPos - vPlanetCenter;
          float b = dot(oc, L);
          float shadow = 1.0;
          if (b < 0.0) {
            float d2 = max(0.0, dot(oc, oc) - b * b);
            float penumbra = (sqrt(d2) - uPlanetRadius) / uPlanetRadius;
            shadow = smoothstep(-0.018, 0.032, penumbra);
          }

          float ang = atan(vLocalPos.z, vLocalPos.x);
          float grain = 0.88 + 0.12 * sin(t * 420.0 + sin(ang * 14.0) * 1.6);
          float fwd = pow(max(1e-4, dot(-V, L)), 4.0) * 0.55;
          vec3 col = mix(uRingTintB, uRingTintA, smoothstep(0.15, 0.85, sin(t * 38.0) * 0.5 + 0.5));
          col *= grain * (0.04 + shadow * (1.28 + fwd));

          gl_FragColor = vec4(col, dens * 0.84);
        }
      `,
    });
    const ringMesh = new THREE.Mesh(rGeo, ringMat);
    ringMesh.quaternion.copy(ringQuat);
    root.add(ringMesh);
    disposables.push(rGeo, ringMat);
  }

  return {
    root,
    planetMesh,
    cloudMesh,
    setSunDir: (dir: THREE.Vector3) => {
      surfaceUniforms.uSunDir.value.copy(dir);
      haloMat.uniforms.uSunDir.value.copy(dir);
      if (cloudMat) cloudMat.uniforms.uSunDir.value.copy(dir);
      if (ringMat) ringMat.uniforms.uSunDir.value.copy(dir);
    },
    update: (timeSec: number, spinSpeed = 0.065) => {
      surfaceUniforms.uTime.value = timeSec;
      planetMesh.rotation.y = timeSec * spinSpeed;
      const cloudDrift = 0.22 + timeSec * 0.016;
      surfaceUniforms.uCloudRot.value = cloudDrift;
      if (cloudMesh && cloudMat) {
        cloudMesh.rotation.y = timeSec * spinSpeed;
        cloudMat.uniforms.uCloudRot.value = cloudDrift;
      }
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
