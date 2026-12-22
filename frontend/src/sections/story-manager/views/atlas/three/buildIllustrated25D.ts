import * as THREE from "three";
import { spriteUrlOf, type StandeeSpriteKey } from "../atlasSpriteLoader";
import type { CitySimulation } from "../citySim";
import type { EnvironmentSimulation } from "../environmentSim";
import type { FloorplanLayout } from "../floorplanSim";
import { H, random, W } from "../engine";
import { settingProfileOf, type LightingMood, type WorldSetting } from "../mapModel";
import { polygonCentroid } from "../voronoi";
import type { ThreeSceneResult } from "./buildThreeCity";

function toXZ(px: number, py: number): [number, number] {
  return [(px / W - 0.5) * 2.0, (py / H - 0.5) * 1.25];
}

function scaleW(px: number): number {
  return (px / W) * 2.0;
}

function scaleH(py: number): number {
  return (py / H) * 1.25;
}

/** Shared non-blocking TextureLoader cache for 2.5D upright standee sprites. */
const STANDEE_TEX_LOADER = new THREE.TextureLoader();
const STANDEE_TEX_CACHE = new Map<StandeeSpriteKey, THREE.Texture>();

function getStandeeTexture(key: StandeeSpriteKey): THREE.Texture {
  const cached = STANDEE_TEX_CACHE.get(key);
  if (cached) return cached;
  const tex = STANDEE_TEX_LOADER.load(spriteUrlOf(key));
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.anisotropy = 4;
  tex.minFilter = THREE.LinearMipmapLinearFilter;
  tex.magFilter = THREE.LinearFilter;
  STANDEE_TEX_CACHE.set(key, tex);
  return tex;
}

function pickTreeStandee(style: string | undefined, setting: WorldSetting | undefined, r: number): StandeeSpriteKey {
  if (style === "desert_oasis") return r < 0.58 ? "standee_palm" : "standee_cactus";
  if (style === "battlefield" || setting === "post_apoc") return r < 0.7 ? "standee_dead_tree" : "standee_pine";
  if (style === "mountain_pass" || style === "coastline") return r < 0.65 ? "standee_pine" : "standee_oak";
  return r < 0.55 ? "standee_oak" : r < 0.85 ? "standee_pine" : "standee_dead_tree";
}

/**
 * Illustrated 2.5D Diorama Builder (Option B — Extruded Volume + 3/4 Standees):
 * Combines the hand-inked 2D illustrated canvas with real 3D tabletop volume:
 * - Sculpted terrain displacement (caverns, riverbeds, hills, city citadel rise)
 * - Upright 3/4-angle illustrated standees (Octopath / tabletop diorama cutouts)
 *   with cylindrical camera-yaw billboarding and real PCF soft shadows
 * - City architectural massing (extruded curtain walls, bastion towers, pitched
 *   rooftops, and park tree standees)
 * - Floorplan doorway-aware masonry walls, pillars, stepped stairs, and glowing hearths
 */
export function buildIllustrated25D(opts: {
  preset: "city" | "floorplan" | "dungeon";
  illustratedCanvas: HTMLCanvasElement;
  setting?: WorldSetting;
  lighting?: LightingMood;
  exaggeration: number;
  citySim?: CitySimulation;
  envSim?: EnvironmentSimulation;
  fpLayout?: FloorplanLayout;
}): ThreeSceneResult {
  const { preset, illustratedCanvas, setting, lighting = "day", exaggeration, citySim, envSim, fpLayout } = opts;
  const profile = settingProfileOf(setting);
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const standees: THREE.Mesh[] = [];
  const hs = Math.max(0.35, Math.min(1.8, exaggeration));

  // Shared standee material map (one material per sprite key for minimal draw calls)
  const standeeMats = new Map<string, THREE.MeshStandardMaterial>();
  const standeeGeo = new THREE.PlaneGeometry(1, 1);
  // Shift pivot to bottom edge so every standee stands flush on ground at y = baseY
  standeeGeo.translate(0, 0.5, 0);
  disposables.push(standeeGeo);

  const getStandeeMat = (key: StandeeSpriteKey, emissiveHex?: number, emissiveIntensity = 0): THREE.MeshStandardMaterial => {
    const matKey = `${key}:${emissiveHex ?? 0}:${emissiveIntensity}`;
    const existing = standeeMats.get(matKey);
    if (existing) return existing;
    const mat = new THREE.MeshStandardMaterial({
      map: getStandeeTexture(key),
      alphaTest: 0.36,
      transparent: false,
      side: THREE.DoubleSide,
      roughness: 0.84,
      metalness: 0.04,
      ...(emissiveHex
        ? { emissive: new THREE.Color(emissiveHex), emissiveIntensity }
        : {}),
    });
    standeeMats.set(matKey, mat);
    disposables.push(mat);
    return mat;
  };

  const addStandee = (
    key: StandeeSpriteKey,
    wx: number,
    wy: number,
    wz: number,
    size: number,
    emissiveHex?: number,
    emissiveIntensity = 0,
  ) => {
    const mat = getStandeeMat(key, emissiveHex, emissiveIntensity);
    const mesh = new THREE.Mesh(standeeGeo, mat);
    mesh.position.set(wx, wy - 0.002, wz);
    mesh.scale.set(size, size, 1);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    group.add(mesh);
    standees.push(mesh);
  };

  // 1. High-DPI Illustrated Texture draped on relief-displaced diorama surface
  const tex = new THREE.CanvasTexture(illustratedCanvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.anisotropy = 8;
  tex.needsUpdate = true;
  disposables.push(tex);

  const segX = preset === "dungeon" ? 160 : preset === "city" ? 120 : 96;
  const segZ = preset === "dungeon" ? 100 : preset === "city" ? 76 : 60;
  const planeGeo = new THREE.PlaneGeometry(2.0, 1.25, segX, segZ);
  planeGeo.rotateX(-Math.PI / 2);

  // Elevation sampler for Environment (used by both mesh displacement and standee placement)
  const sampleEnvY = (px: number, py: number): number => {
    if (!envSim) return 0;
    const { cols, rows, sdf, waterDist, riverWidth, isSubterranean } = envSim;
    const u = Math.max(0, Math.min(1, px / W));
    const v = Math.max(0, Math.min(1, py / H));
    const c = Math.min(cols - 1, Math.round(u * (cols - 1)));
    const r = Math.min(rows - 1, Math.round(v * (rows - 1)));
    const k = r * cols + c;
    if (isSubterranean) {
      if (sdf[k] > 0) return Math.min(0.14, (sdf[k] / 34) * 0.115) * hs;
      if (waterDist[k] < riverWidth * 0.52) return -0.018 * hs;
      return 0;
    }
    // Outdoor environments: gentle tabletop relief around ridges/edges + recessed river channel
    if (waterDist[k] < riverWidth * 0.55) {
      const depthFrac = 1 - waterDist[k] / Math.max(1, riverWidth * 0.55);
      return -0.016 * depthFrac * hs;
    }
    if (sdf[k] > 0) {
      return Math.min(0.055, (sdf[k] / 52) * 0.042) * hs;
    }
    return 0;
  };

  if (preset === "dungeon" && envSim) {
    const pos = planeGeo.attributes.position as THREE.BufferAttribute;
    for (let i = 0; i < pos.count; i++) {
      const px = (pos.getX(i) / 2.0 + 0.5) * W;
      const py = (pos.getZ(i) / 1.25 + 0.5) * H;
      pos.setY(i, sampleEnvY(px, py));
    }
    planeGeo.computeVertexNormals();
  } else if (preset === "city" && citySim) {
    // Gentle citadel hill elevation + subtle recessed river/bay water
    const pos = planeGeo.attributes.position as THREE.BufferAttribute;
    for (let i = 0; i < pos.count; i++) {
      const px = (pos.getX(i) / 2.0 + 0.5) * W;
      const py = (pos.getZ(i) / 1.25 + 0.5) * H;
      let y = 0;
      if (citySim.isWater([px, py])) {
        y = -0.012 * hs;
      } else {
        const dHill = Math.hypot(px - citySim.hillX, py - citySim.hillY);
        if (dHill < 220) {
          const t = Math.cos((dHill / 220) * Math.PI * 0.5);
          y = t * t * 0.032 * hs;
        }
      }
      pos.setY(i, y);
    }
    planeGeo.computeVertexNormals();
  }

  const surfaceMat = new THREE.MeshStandardMaterial({
    map: tex,
    roughness: 0.78,
    metalness: 0.06,
  });
  disposables.push(planeGeo, surfaceMat);

  const surfaceMesh = new THREE.Mesh(planeGeo, surfaceMat);
  surfaceMesh.receiveShadow = true;
  surfaceMesh.castShadow = preset === "dungeon";
  group.add(surfaceMesh);

  // Tabletop dark walnut diorama plinth underneath so tilted 2.5D views feel grounded
  const plinthGeo = new THREE.BoxGeometry(2.06, 0.05, 1.31);
  const plinthMat = new THREE.MeshStandardMaterial({ color: 0x1b1512, roughness: 0.9, metalness: 0.05 });
  disposables.push(plinthGeo, plinthMat);
  const plinth = new THREE.Mesh(plinthGeo, plinthMat);
  plinth.position.y = -0.062;
  plinth.receiveShadow = true;
  group.add(plinth);

  const lightBoost = lighting === "night" ? 1.45 : lighting === "dusk" ? 1.05 : lighting === "golden" ? 0.65 : 0.35;
  const pointLights: THREE.PointLight[] = [];

  // 2A. Environment 2.5D — Upright 3/4 Standees for all vertical props & landmarks
  if (preset === "dungeon" && envSim) {
    const rand = random(`env-25d-standees:${envSim.style}:${envSim.setting}:${envSim.props.length}`);
    for (const prop of envSim.props) {
      const [wx, wz] = toXZ(prop.x, prop.y);
      const wy = sampleEnvY(prop.x, prop.y);
      const baseSize = Math.max(0.055, (prop.r / W) * 4.8) * Math.min(1.35, Math.max(0.7, hs));

      if (prop.kind === "tree") {
        addStandee(pickTreeStandee(envSim.style, envSim.setting, rand()), wx, wy, wz, baseSize * 1.45);
      } else if (prop.kind === "crystal") {
        const key: StandeeSpriteKey = prop.tint === "secondary" ? "standee_crystal_magenta" : "standee_crystal_cyan";
        const glowHex = prop.tint === "secondary" ? 0xc040d0 : 0x30c8e8;
        addStandee(key, wx, wy, wz, baseSize * 1.25, glowHex, 0.25 * lightBoost);
      } else if (prop.kind === "boulder") {
        const key: StandeeSpriteKey = envSim.isSubterranean && rand() < 0.55 ? "standee_stalagmite" : "standee_boulder";
        addStandee(key, wx, wy, wz, baseSize * 1.12);
      } else if (prop.kind === "ruin_pillar") {
        const rPick = rand();
        const key: StandeeSpriteKey = rPick < 0.55 ? "standee_ruin_pillar" : rPick < 0.8 ? "standee_ruin_arch" : "standee_standing_stone";
        addStandee(key, wx, wy, wz, baseSize * 1.35);
      } else if (prop.kind === "tent") {
        addStandee("standee_camp_tent", wx, wy, wz, baseSize * 1.28);
      } else if (prop.kind === "campfire") {
        addStandee("standee_campfire", wx, wy, wz, baseSize * 1.08, 0xff8a30, 0.4 * lightBoost);
      }
    }

    // Add focal landmark standees inside hero chambers (wayshrine / mushrooms / standing stones)
    for (const ch of envSim.chambers.slice(0, 4)) {
      const [wx, wz] = toXZ(ch.x, ch.y);
      const wy = sampleEnvY(ch.x, ch.y);
      if (ch.role === "shrine") {
        addStandee("standee_wayshrine", wx, wy, wz, 0.115 * hs, 0xffaa44, 0.22 * lightBoost);
      } else if (ch.role === "grotto" && envSim.isSubterranean) {
        addStandee("standee_mushroom", wx + 0.035, wy, wz + 0.02, 0.088 * hs, 0xe8a448, 0.14 * lightBoost);
      }
    }

    for (const lt of envSim.lights.slice(0, 6)) {
      const [lx, lz] = toXZ(lt.x, lt.y);
      const hex = lt.color === "cyan" ? 0x44e8f8 : lt.color === "magenta" ? 0xe858ee : 0xffb866;
      const pl = new THREE.PointLight(hex, lt.intensity * lightBoost * 0.55, 0.78, 1.7);
      pl.position.set(lx, sampleEnvY(lt.x, lt.y) + 0.085, lz);
      group.add(pl);
      pointLights.push(pl);
    }
  }

  // 2B. City 2.5D — Extruded Curtain Walls, Bastion Towers, Pitched Urban Massing & Park Standees
  if (preset === "city" && citySim) {
    const rand = random(`city-25d:${citySim.style}:${citySim.paletteIndex}:${Math.round(citySim.coreX)}`);
    const wallMat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(profile.wallStone[0] / 255, profile.wallStone[1] / 255, profile.wallStone[2] / 255),
      roughness: 0.86,
      metalness: 0.06,
    });
    const plasterMat = new THREE.MeshStandardMaterial({
      color: setting === "scifi" ? 0x7c8a98 : setting === "contemporary" ? 0x9aa2aa : 0xd2c4ae,
      roughness: 0.84,
      metalness: setting === "scifi" ? 0.25 : 0.04,
    });
    const roofA = profile.roofPalettes[0] ?? [158, 88, 62];
    const roofB = profile.roofPalettes[1] ?? [96, 108, 122];
    const roofPrimaryMat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(roofA[0] / 255, roofA[1] / 255, roofA[2] / 255),
      roughness: 0.76,
      metalness: setting === "scifi" ? 0.35 : 0.08,
    });
    const roofSecondaryMat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(roofB[0] / 255, roofB[1] / 255, roofB[2] / 255),
      roughness: 0.78,
      metalness: setting === "scifi" ? 0.3 : 0.08,
    });
    const unitBox = new THREE.BoxGeometry(1, 1, 1);
    const unitCyl = new THREE.CylinderGeometry(1, 1.06, 1, 10);
    const unitCone = new THREE.ConeGeometry(1.15, 1, 4);
    unitCone.rotateY(Math.PI * 0.25);
    disposables.push(wallMat, plasterMat, roofPrimaryMat, roofSecondaryMat, unitBox, unitCyl, unitCone);

    const sampleCityY = (px: number, py: number): number => {
      if (citySim.isWater([px, py])) return -0.012 * hs;
      const dHill = Math.hypot(px - citySim.hillX, py - citySim.hillY);
      if (dHill < 220) {
        const t = Math.cos((dHill / 220) * Math.PI * 0.5);
        return t * t * 0.032 * hs;
      }
      return 0;
    };

    // City defensive curtain walls & bastion towers
    const wallH = 0.042 * hs;
    const towerSeen = new Set<string>();
    for (const [a, b] of citySim.wallEdges) {
      const [wx1, wz1] = toXZ(a[0], a[1]);
      const [wx2, wz2] = toXZ(b[0], b[1]);
      const len = Math.hypot(wx2 - wx1, wz2 - wz1);
      if (len < 0.004) continue;
      const baseY = sampleCityY((a[0] + b[0]) * 0.5, (a[1] + b[1]) * 0.5);
      const seg = new THREE.Mesh(unitBox, wallMat);
      seg.scale.set(len, wallH, 0.011);
      seg.position.set((wx1 + wx2) * 0.5, baseY + wallH * 0.5, (wz1 + wz2) * 0.5);
      seg.rotation.y = -Math.atan2(wz2 - wz1, wx2 - wx1);
      seg.castShadow = true;
      seg.receiveShadow = true;
      group.add(seg);

      const tk = `${Math.round(a[0] / 12)},${Math.round(a[1] / 12)}`;
      if (!towerSeen.has(tk)) {
        towerSeen.add(tk);
        const tw = new THREE.Mesh(unitCyl, wallMat);
        tw.scale.set(0.012, wallH * 1.38, 0.012);
        tw.position.set(wx1, sampleCityY(a[0], a[1]) + wallH * 0.69, wz1);
        tw.castShadow = true;
        tw.receiveShadow = true;
        group.add(tw);
      }
    }

    // Extruded urban buildings & spires per ward + upright park tree standees
    const isModern = setting === "scifi" || setting === "contemporary";
    for (let i = 0; i < citySim.cells.length; i++) {
      const role = citySim.roles[i];
      const poly = citySim.cells[i];
      if (poly.length < 3 || role === "none" || role === "water") continue;
      const [cx, cy] = polygonCentroid(poly);
      const baseY = sampleCityY(cx, cy);

      if (role === "park" || role === "field") {
        const treeCount = role === "park" ? 3 : 1;
        for (let t = 0; t < treeCount; t++) {
          const v = poly[Math.floor(rand() * poly.length)];
          const k = 0.22 + rand() * 0.52;
          const tx = cx + (v[0] - cx) * k;
          const ty = cy + (v[1] - cy) * k;
          const [wx, wz] = toXZ(tx, ty);
          addStandee(rand() < 0.7 ? "standee_oak" : "standee_pine", wx, sampleCityY(tx, ty), wz, (0.068 + rand() * 0.025) * hs);
        }
        continue;
      }

      const bCount = role === "citadel" ? 2 : role === "cathedral" ? 1 : role === "suburb" ? 2 : 4;
      for (let b = 0; b < bCount; b++) {
        const v = poly[(b * 2) % poly.length];
        const k = role === "citadel" || role === "cathedral" ? 0.15 * b : 0.25 + rand() * 0.42;
        const bx = cx + (v[0] - cx) * k;
        const by = cy + (v[1] - cy) * k;
        if (citySim.isWater([bx, by])) continue;
        const [wx, wz] = toXZ(bx, by);
        const bw = (role === "citadel" ? 0.056 : role === "cathedral" ? 0.052 : 0.026 + rand() * 0.022);
        const bd = (role === "citadel" ? 0.052 : role === "cathedral" ? 0.036 : 0.022 + rand() * 0.018);
        const bh = (
          role === "citadel" ? 0.082
          : role === "cathedral" ? 0.074
          : role === "noble" ? 0.044 + rand() * 0.018
          : role === "artisan" || role === "market" ? 0.032 + rand() * 0.016
          : 0.022 + rand() * 0.012
        ) * hs * (isModern ? 1.45 : 1.0);
        const ry = rand() * Math.PI;
        const body = new THREE.Mesh(unitBox, role === "citadel" || role === "cathedral" ? wallMat : plasterMat);
        body.scale.set(bw, bh, bd);
        body.position.set(wx, baseY + bh * 0.5, wz);
        body.rotation.y = ry;
        body.castShadow = true;
        body.receiveShadow = true;
        group.add(body);

        if (!isModern) {
          const roofH = bh * 0.48;
          const roof = new THREE.Mesh(unitCone, rand() < 0.62 ? roofPrimaryMat : roofSecondaryMat);
          roof.scale.set(bw * 0.78, roofH, bd * 0.78);
          roof.position.set(wx, baseY + bh + roofH * 0.5, wz);
          roof.rotation.y = ry;
          roof.castShadow = true;
          roof.receiveShadow = true;
          group.add(roof);
        }
      }
    }
  }

  // 2C. Floorplan 2.5D — Doorway-Aware Masonry Walls, Pillars, Stepped Stairs & Hearths
  if (preset === "floorplan" && fpLayout) {
    const wallH = 0.068 * hs;
    const wallMat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(profile.wallStone[0] / 255, profile.wallStone[1] / 255, profile.wallStone[2] / 255),
      roughness: 0.84,
      metalness: 0.08,
    });
    const capMat = new THREE.MeshStandardMaterial({
      color: 0xafa292,
      roughness: 0.74,
      metalness: 0.06,
    });
    const woodMat = new THREE.MeshStandardMaterial({ color: 0x6f4a2e, roughness: 0.8 });
    const emberMat = new THREE.MeshStandardMaterial({
      color: 0xff8a30,
      emissive: new THREE.Color(0xff6a18),
      emissiveIntensity: 1.8 * lightBoost,
      roughness: 0.4,
    });
    const wallGeo = new THREE.BoxGeometry(1, 1, 1);
    const pillarGeo = new THREE.CylinderGeometry(1, 1.05, 1, 12);
    disposables.push(wallMat, capMat, woodMat, emberMat, wallGeo, pillarGeo);

    const addSeg = (x1: number, y1: number, x2: number, y2: number, h: number, yBase: number, thick = 0.013) => {
      const [wx1, wz1] = toXZ(x1, y1);
      const [wx2, wz2] = toXZ(x2, y2);
      const len = Math.hypot(wx2 - wx1, wz2 - wz1);
      if (len < 0.004) return;
      const m = new THREE.Mesh(wallGeo, wallMat);
      m.scale.set(len, h, thick);
      m.position.set((wx1 + wx2) * 0.5, yBase + h * 0.5, (wz1 + wz2) * 0.5);
      m.rotation.y = -Math.atan2(wz2 - wz1, wx2 - wx1);
      m.castShadow = true;
      m.receiveShadow = true;
      group.add(m);

      // Subtle architectural wall cap bevel
      const cap = new THREE.Mesh(wallGeo, capMat);
      cap.scale.set(len + 0.002, 0.004, thick + 0.003);
      cap.position.set((wx1 + wx2) * 0.5, yBase + h + 0.002, (wz1 + wz2) * 0.5);
      cap.rotation.y = m.rotation.y;
      cap.receiveShadow = true;
      group.add(cap);
    };

    const addWallWithDoors = (x0: number, y0: number, x1: number, y1: number) => {
      const isHoriz = Math.abs(y1 - y0) < 2;
      const minC = isHoriz ? Math.min(x0, x1) : Math.min(y0, y1);
      const maxC = isHoriz ? Math.max(x0, x1) : Math.max(y0, y1);
      const fixed = isHoriz ? (y0 + y1) * 0.5 : (x0 + x1) * 0.5;
      const openings: Array<[number, number]> = [];
      for (const d of fpLayout.doors) {
        const dFixed = isHoriz ? d.y : d.x;
        const dAlong = isHoriz ? d.x : d.y;
        if (Math.abs(dFixed - fixed) <= 12 && dAlong > minC + 6 && dAlong < maxC - 6) {
          const half = Math.max(10, d.w * 0.52);
          openings.push([Math.max(minC + 4, dAlong - half), Math.min(maxC - 4, dAlong + half)]);
        }
      }
      openings.sort((a, b) => a[0] - b[0]);
      let cur = minC;
      for (const [oa, ob] of openings) {
        if (oa > cur + 2) {
          if (isHoriz) addSeg(cur, fixed, oa, fixed, wallH, 0);
          else addSeg(fixed, cur, fixed, oa, wallH, 0);
        }
        // Stone lintel over doorway
        if (isHoriz) addSeg(oa, fixed, ob, fixed, wallH * 0.24, wallH * 0.76);
        else addSeg(fixed, oa, fixed, ob, wallH * 0.24, wallH * 0.76);
        cur = Math.max(cur, ob);
      }
      if (maxC > cur + 2) {
        if (isHoriz) addSeg(cur, fixed, maxC, fixed, wallH, 0);
        else addSeg(fixed, cur, fixed, maxC, wallH, 0);
      }
    };

    for (const r of fpLayout.rooms) {
      addWallWithDoors(r.x, r.y, r.x + r.w, r.y);
      addWallWithDoors(r.x + r.w, r.y, r.x + r.w, r.y + r.h);
      addWallWithDoors(r.x + r.w, r.y + r.h, r.x, r.y + r.h);
      addWallWithDoors(r.x, r.y + r.h, r.x, r.y);
    }

    // Structural columns / pillars
    for (const p of fpLayout.pillars) {
      const [wx, wz] = toXZ(p.x, p.y);
      const pr = Math.max(0.011, scaleW(p.r));
      const col = new THREE.Mesh(pillarGeo, wallMat);
      col.scale.set(pr, wallH * 1.04, pr);
      col.position.set(wx, wallH * 0.52, wz);
      col.castShadow = true;
      col.receiveShadow = true;
      group.add(col);
    }

    // Stepped 3D staircases
    for (const st of fpLayout.stairs) {
      const steps = 6;
      const [sx, sz] = toXZ(st.x + st.w * 0.5, st.y + st.h * 0.5);
      const sw = scaleW(st.w);
      const sh = scaleH(st.h);
      for (let s = 0; s < steps; s++) {
        const frac = (s + 1) / steps;
        const stepMesh = new THREE.Mesh(wallGeo, woodMat);
        stepMesh.scale.set(sw * 0.92, wallH * 0.14 * frac, (sh / steps) * 0.95);
        stepMesh.position.set(sx, (wallH * 0.14 * frac) * 0.5, sz - sh * 0.5 + ((s + 0.5) / steps) * sh);
        stepMesh.castShadow = true;
        stepMesh.receiveShadow = true;
        group.add(stepMesh);
      }
    }

    // Raised stone hearths with glowing embers & dynamic flickering PointLights
    for (const h of fpLayout.hearths.slice(0, 4)) {
      const [lx, lz] = toXZ(h.x + h.w * 0.5, h.y + h.h * 0.5);
      const hw = Math.max(0.036, scaleW(h.w));
      const hd = Math.max(0.024, scaleH(h.h));
      const hearthBase = new THREE.Mesh(wallGeo, wallMat);
      hearthBase.scale.set(hw, wallH * 0.42, hd);
      hearthBase.position.set(lx, wallH * 0.21, lz);
      hearthBase.castShadow = true;
      hearthBase.receiveShadow = true;
      group.add(hearthBase);

      const embers = new THREE.Mesh(wallGeo, emberMat);
      embers.scale.set(hw * 0.55, wallH * 0.12, hd * 0.5);
      embers.position.set(lx, wallH * 0.43, lz);
      group.add(embers);

      const pl = new THREE.PointLight(0xffb45c, lightBoost * 0.65, 0.92, 1.65);
      pl.position.set(lx, wallH * 0.95, lz);
      group.add(pl);
      pointLights.push(pl);
    }
  }

  return {
    group,
    update: (timeSec: number, camera?: THREE.Camera) => {
      // Cylindrical Y-axis camera billboarding for Option B upright standees
      if (camera && standees.length > 0) {
        const camX = camera.position.x;
        const camZ = camera.position.z;
        for (let i = 0; i < standees.length; i++) {
          const s = standees[i];
          s.rotation.y = Math.atan2(camX - s.position.x, camZ - s.position.z);
        }
      }
      // Subtle organic torch/crystal flicker in 2.5D mode
      for (let i = 0; i < pointLights.length; i++) {
        const base = pointLights[i].userData.baseIntensity ?? pointLights[i].intensity;
        pointLights[i].userData.baseIntensity = base;
        pointLights[i].intensity = base * (0.94 + Math.sin(timeSec * 3.4 + i * 2.1) * 0.06);
      }
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
