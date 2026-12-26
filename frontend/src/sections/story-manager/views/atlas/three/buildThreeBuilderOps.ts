import * as THREE from "three";
import type { AtlasBase } from "../presets";
import type { SolarStarSpec } from "../solarSim";
import type { SculptOp } from "../worldSculpt";
import type { PbrTextureSet } from "./atlasPbrTextures";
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

/**
 * Build real Three.js 3D meshes for author-placed builder ops so edits appear in BOTH 2D and 3D!
 * Grounded via sampleGroundY(u, v) (normalized 0..1) so ZERO assets float above slopes or floors.
 */
export function buildBuilderOpsThree(
  preset: AtlasBase,
  ops: SculptOp[] | undefined,
  pbr: PbrTextureSet,
  sampleGroundY?: (u: number, v: number) => number,
): { group: THREE.Group; dispose: () => void } {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  if (!ops?.length) return { group, dispose: () => {} };

  const groundAt = (u: number, v: number): number => {
    if (sampleGroundY) return sampleGroundY(u, v);
    if (preset === "orbital" || preset === "planet") return 0.04;
    return 0.0;
  };

  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 12);
  const unitSphere = new THREE.SphereGeometry(1, 16, 14);
  const roofPrism = new THREE.ConeGeometry(0.74, 1, 4);
  roofPrism.rotateY(Math.PI / 4);
  const treeCone = new THREE.ConeGeometry(0.65, 1, 8);
  disposables.push(unitBox, unitCyl, unitSphere, roofPrism, treeCone);

  const stoneMat = new THREE.MeshStandardMaterial({ map: pbr.stoneDiffuse, bumpMap: pbr.stoneBump, bumpScale: 0.008, roughness: 0.86 });
  const roadMat = new THREE.MeshStandardMaterial({ color: 0x867a6e, roughness: 0.92 });
  const dirtMat = new THREE.MeshStandardMaterial({ color: 0x947858, roughness: 0.95 });
  const waterMat = new THREE.MeshStandardMaterial({ color: 0x2a5d70, roughness: 0.25, metalness: 0.15 });
  const lavaMat = new THREE.MeshStandardMaterial({ color: 0xe86424, emissive: new THREE.Color(0xe85214), emissiveIntensity: 1.5 });
  const wallMat = new THREE.MeshStandardMaterial({ map: pbr.timberWallDiffuse, emissive: new THREE.Color(0xffb454), emissiveMap: pbr.timberWallEmissive, emissiveIntensity: 0.75, roughness: 0.8 });
  const roofMat = new THREE.MeshStandardMaterial({ color: 0xb85c3a, map: pbr.roofTileDiffuse, roughness: 0.72 });
  const woodMat = new THREE.MeshStandardMaterial({ map: pbr.woodPlankDiffuse, roughness: 0.80 });
  const leafMat = new THREE.MeshStandardMaterial({ color: 0x3f6e36, roughness: 0.88 });
  const crysMat = new THREE.MeshStandardMaterial({ color: 0x62d8e8, emissive: new THREE.Color(0x36b8cc), emissiveIntensity: 1.8 });
  const torchMat = new THREE.MeshStandardMaterial({ color: 0xffbe55, emissive: new THREE.Color(0xff8c32), emissiveIntensity: 2.0 });
  const rugMat = new THREE.MeshStandardMaterial({ color: 0x7a3428, roughness: 0.9 });
  disposables.push(stoneMat, roadMat, dirtMat, waterMat, lavaMat, wallMat, roofMat, woodMat, leafMat, crysMat, torchMat, rugMat);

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
      const gy = groundAt((u0 + u1) * 0.5, (v0 + v1) * 0.5);
      const seg = new THREE.Mesh(unitBox, mat);
      seg.position.set(mx, gy + height * 0.5 + yLift, mz);
      seg.scale.set(len + width * 0.4, height, width);
      seg.rotation.y = -Math.atan2(z1 - z0, x1 - x0);
      seg.receiveShadow = true;
      if (height > 0.01) seg.castShadow = true;
      group.add(seg);
    }
  };

  for (const op of ops) {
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
      continue;
    }

    if (op.k === "stamp") {
      const st = op.st || "peak";
      if (st === "pine" || st === "broadleaf" || st === "palm" || st === "deadwood" || st === "swamp") {
        const offsets = [[0, 0, 1], [-0.014, 0.009, 0.82], [0.013, -0.008, 0.78], [0.009, 0.012, 0.7]];
        for (const [ox, oz, ts] of offsets) {
          const s = scale * ts;
          const tg = groundAt(Math.max(0, Math.min(1, op.x + ox * 0.5)), Math.max(0, Math.min(1, op.y + oz * 0.8)));
          const trunk = new THREE.Mesh(unitCyl, woodMat);
          trunk.position.set(wx + ox, tg + 0.006 * s + embed, wz + oz);
          trunk.scale.set(0.003 * s, 0.014 * s, 0.003 * s);
          group.add(trunk);
          if (st !== "deadwood") {
            const canopy = new THREE.Mesh(st === "broadleaf" ? unitSphere : treeCone, leafMat);
            canopy.position.set(wx + ox, tg + 0.020 * s + embed, wz + oz);
            canopy.scale.set(0.014 * s, (st === "broadleaf" ? 0.015 : 0.026) * s, 0.014 * s);
            canopy.castShadow = true;
            group.add(canopy);
          }
        }
      } else if (st === "peak" || st === "volcano" || st === "mesa") {
        const mh = (st === "mesa" ? 0.042 : 0.068) * scale;
        const m = new THREE.Mesh(st === "mesa" ? unitCyl : treeCone, stoneMat);
        m.position.set(wx, gy + mh * 0.5 + embed, wz);
        m.scale.set(0.052 * scale, mh, 0.052 * scale);
        m.castShadow = true; m.receiveShadow = true; group.add(m);
        if (st === "volcano") {
          const cr = new THREE.Mesh(unitCyl, lavaMat);
          cr.position.set(wx, gy + mh * 0.92 + embed, wz);
          cr.scale.set(0.012 * scale, 0.008 * scale, 0.012 * scale);
          group.add(cr);
        }
      } else {
        const th = (st === "lighthouse" ? 0.072 : st === "ruins" ? 0.026 : 0.048) * scale;
        const tw = st === "lighthouse" ? 0.014 : 0.036;
        const m = new THREE.Mesh(st === "lighthouse" ? unitCyl : unitBox, stoneMat);
        m.position.set(wx, gy + th * 0.5 + embed, wz);
        m.scale.set(tw * scale, th, tw * scale);
        m.castShadow = true; m.receiveShadow = true; group.add(m);
        if (st === "lighthouse") {
          const beacon = new THREE.Mesh(unitSphere, torchMat);
          beacon.position.set(wx, gy + th + 0.005 * scale + embed, wz);
          beacon.scale.set(0.008 * scale, 0.008 * scale, 0.008 * scale);
          group.add(beacon);
        }
      }
      continue;
    }

    if (op.k === "city_house") {
      const h = 0.036 * scale;
      const m = new THREE.Mesh(unitBox, wallMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.044 * scale, h, 0.034 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
      const rf = new THREE.Mesh(roofPrism, roofMat);
      rf.position.set(wx, gy + h + 0.011 * scale + embed, wz);
      rf.scale.set(0.050 * scale, 0.024 * scale, 0.040 * scale);
      rf.rotation.y = rotY;
      rf.castShadow = true; group.add(rf);
    } else if (op.k === "city_manor") {
      const h = 0.044 * scale;
      const m = new THREE.Mesh(unitBox, wallMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.068 * scale, h, 0.046 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
      const rf = new THREE.Mesh(roofPrism, roofMat);
      rf.position.set(wx, gy + h + 0.012 * scale + embed, wz);
      rf.scale.set(0.074 * scale, 0.026 * scale, 0.052 * scale);
      rf.rotation.y = rotY;
      rf.castShadow = true; group.add(rf);
    } else if (op.k === "city_tower" || op.k === "city_lighthouse" || op.k === "city_mill") {
      const h = (op.k === "city_lighthouse" ? 0.082 : 0.068) * scale;
      const t = new THREE.Mesh(unitCyl, stoneMat);
      t.position.set(wx, gy + h * 0.5 + embed, wz);
      t.scale.set(0.019 * scale, h, 0.019 * scale);
      t.castShadow = true; t.receiveShadow = true; group.add(t);
    } else if (op.k === "city_keep" || op.k === "city_fort" || op.k === "city_depot") {
      const h = (op.k === "city_depot" ? 0.036 : 0.062) * scale;
      const k = new THREE.Mesh(unitBox, stoneMat);
      k.position.set(wx, gy + h * 0.5 + embed, wz);
      k.scale.set(0.064 * scale, h, 0.056 * scale);
      k.rotation.y = rotY;
      k.castShadow = true; k.receiveShadow = true; group.add(k);
    } else if (op.k === "city_gate" || op.k === "city_bridge" || op.k === "city_dock" || op.k === "city_monument" || op.k === "city_fountain") {
      const h = op.k === "city_gate" || op.k === "city_monument" ? 0.046 * scale : 0.014 * scale;
      const mat = op.k === "city_dock" ? woodMat : stoneMat;
      const m = new THREE.Mesh(op.k === "city_fountain" ? unitCyl : unitBox, mat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.052 * scale, h, 0.028 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
    } else if (op.k === "city_market") {
      const h = 0.022 * scale;
      const m = new THREE.Mesh(unitBox, roofMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.040 * scale, h, 0.024 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; group.add(m);
    } else if (op.k === "city_tree" || op.k === "city_garden" || op.k === "cave_tree" || op.k === "cave_mushroom") {
      const treeParts = [[0, 0, 1], [-0.008, 0.006, 0.72], [0.007, -0.005, 0.68]];
      for (const [ox, oz, ts] of treeParts) {
        const s = scale * ts;
        const trunk = new THREE.Mesh(unitCyl, woodMat);
        trunk.position.set(wx + ox, gy + 0.009 * s + embed, wz + oz);
        trunk.scale.set(0.004 * s, 0.018 * s, 0.004 * s);
        group.add(trunk);
        const canopy = new THREE.Mesh(unitSphere, leafMat);
        canopy.position.set(wx + ox, gy + 0.024 * s + embed, wz + oz);
        canopy.scale.set(0.018 * s, 0.020 * s, 0.018 * s);
        canopy.castShadow = true;
        group.add(canopy);
      }
    } else if (op.k === "fp_room") {
      const rw = op.w ? op.w * 2.0 : 0.14 * scale;
      const rd = op.h ? op.h * 1.25 : 0.10 * scale;
      const floor = new THREE.Mesh(unitBox, woodMat);
      floor.position.set(wx, gy + 0.002, wz);
      floor.scale.set(rw, 0.004, rd);
      floor.receiveShadow = true; group.add(floor);
    } else if (op.k === "fp_table" || op.k === "fp_alchemy" || op.k === "fp_throne" || op.k === "fp_harp") {
      const th = 0.020 * scale;
      const rad = 0.024 * scale;
      const ped = new THREE.Mesh(unitCyl, woodMat);
      ped.position.set(wx, gy + th * 0.45 + embed, wz);
      ped.scale.set(rad * 0.28, th * 0.9, rad * 0.28);
      ped.castShadow = true; group.add(ped);
      const top = new THREE.Mesh(unitCyl, woodMat);
      top.position.set(wx, gy + th + embed, wz);
      top.scale.set(rad, 0.005 * scale, rad);
      top.castShadow = true; group.add(top);
    } else if (op.k === "fp_bed") {
      const h = 0.018 * scale;
      const bd = new THREE.Mesh(unitBox, roofMat);
      bd.position.set(wx, gy + h * 0.5 + embed, wz);
      bd.scale.set(0.044 * scale, h, 0.062 * scale);
      bd.rotation.y = rotY;
      bd.castShadow = true; group.add(bd);
    } else if (op.k === "fp_hearth" || op.k === "fp_bookshelf" || op.k === "fp_weapons") {
      const h = 0.048 * scale;
      const hr = new THREE.Mesh(unitBox, op.k === "fp_hearth" ? stoneMat : woodMat);
      hr.position.set(wx, gy + h * 0.5 + embed, wz);
      hr.scale.set(0.048 * scale, h, 0.024 * scale);
      hr.rotation.y = rotY;
      hr.castShadow = true; group.add(hr);
    } else if (op.k === "fp_pillar" || op.k === "fp_spiral" || op.k === "cave_pillar" || op.k === "cave_cairn" || op.k === "cave_ruins") {
      const h = 0.056 * scale;
      const p = new THREE.Mesh(unitCyl, stoneMat);
      p.position.set(wx, gy + h * 0.5 + embed, wz);
      p.scale.set(0.014 * scale, h, 0.014 * scale);
      p.castShadow = true; group.add(p);
    } else if (op.k === "fp_rug") {
      const rg = new THREE.Mesh(unitBox, rugMat);
      rg.position.set(wx, gy + 0.002, wz);
      rg.scale.set(0.062 * scale, 0.002, 0.042 * scale);
      rg.rotation.y = rotY;
      group.add(rg);
    } else if (op.k === "fp_chest" || op.k === "cave_camp" || op.k === "cave_rope_bridge") {
      const h = op.k === "cave_rope_bridge" ? 0.008 * scale : 0.020 * scale;
      const ch = new THREE.Mesh(unitBox, woodMat);
      ch.position.set(wx, gy + h * 0.5 + embed, wz);
      ch.scale.set(op.k === "cave_rope_bridge" ? 0.058 * scale : 0.028 * scale, h, 0.020 * scale);
      ch.rotation.y = rotY;
      ch.castShadow = true; group.add(ch);
    } else if (op.k === "cave_crystal" || op.k === "cave_waterfall" || op.k === "cave_geyser") {
      const h = 0.034 * scale;
      const cr = new THREE.Mesh(unitSphere, crysMat);
      cr.position.set(wx, gy + h * 0.45 + embed, wz);
      cr.scale.set(0.016 * scale, h, 0.016 * scale);
      group.add(cr);
    } else if (op.k === "cave_torch") {
      const post = new THREE.Mesh(unitCyl, woodMat);
      post.position.set(wx, gy + 0.014 * scale + embed, wz);
      post.scale.set(0.004 * scale, 0.028 * scale, 0.004 * scale);
      group.add(post);
      const flame = new THREE.Mesh(unitSphere, torchMat);
      flame.position.set(wx, gy + 0.030 * scale + embed, wz);
      flame.scale.set(0.008 * scale, 0.011 * scale, 0.008 * scale);
      group.add(flame);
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
      } else if (op.k === "orb_blackhole") {
        const bh = createRelativisticBlackHole(0.044 * scale);
        bh.group.position.set(wx, gy, wz);
        group.add(bh.group);
        disposables.push(bh);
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
      } else if (op.k === "orb_warpgate" || op.k === "orb_wormhole") {
        const jg = createJumpGate();
        jg.group.position.set(wx, gy, wz);
        jg.group.rotation.y = rotY;
        jg.group.scale.setScalar(0.95 * scale);
        group.add(jg.group);
        disposables.push(jg);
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
      }
    }
  }

  return { group, dispose: () => { for (const d of disposables) d.dispose(); } };
}
