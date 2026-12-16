import * as THREE from "three";
import { dot, H, W } from "./engine";
import type { AtlasBase } from "./presets";
import type { SculptOp } from "./worldSculpt";
import type { PbrTextureSet } from "./three/atlasPbrTextures";

/** Draw blank-slate base canvas when author clicks "Start Blank" on non-world map types. */
export function renderBlankBase2D(ctx: CanvasRenderingContext2D, preset: AtlasBase) {
  if (preset === "city") {
    ctx.fillStyle = "#36442d";
    ctx.fillRect(0, 0, W, H);
  } else if (preset === "floorplan") {
    ctx.fillStyle = "#221b17";
    ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = "rgba(196, 162, 128, 0.12)";
    ctx.lineWidth = 1;
    for (let x = 0; x <= W; x += 32) { ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke(); }
    for (let y = 0; y <= H; y += 32) { ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); }
  } else if (preset === "dungeon") {
    ctx.fillStyle = "#191512";
    ctx.fillRect(0, 0, W, H);
  } else if (preset === "orbital") {
    ctx.fillStyle = "#080b12";
    ctx.fillRect(0, 0, W, H);
  }
}

/** Render author-placed builder ops on 2D Canvas for City, Floorplan, Cave, and Solar System. */
export function renderBuilderOps2D(ctx: CanvasRenderingContext2D, preset: AtlasBase, ops?: SculptOp[]) {
  if (!ops?.length || preset === "world") return;
  ctx.save();
  for (const op of ops) {
    if (op.k === "blank") continue;
    const x = op.x * W;
    const y = op.y * H;
    const r = Math.max(10, op.r * W);

    if (op.k === "city_road") {
      ctx.fillStyle = "rgba(118, 106, 94, 0.92)";
      dot(ctx, x, y, r * 0.45);
    } else if (op.k === "city_park") {
      ctx.fillStyle = "#3c6238";
      ctx.strokeStyle = "#223820";
      ctx.lineWidth = 1.5;
      dot(ctx, x, y, r * 0.65);
      ctx.stroke();
    } else if (op.k === "city_house") {
      const bw = r * 0.68, bh = r * 0.50;
      ctx.fillStyle = "rgba(16, 12, 10, 0.45)";
      ctx.fillRect(x - bw * 0.5 + 3, y - bh * 0.5 + 3, bw, bh);
      ctx.fillStyle = "#b85c3a";
      ctx.strokeStyle = "#261812";
      ctx.lineWidth = 1.5;
      ctx.fillRect(x - bw * 0.5, y - bh * 0.5, bw, bh);
      ctx.strokeRect(x - bw * 0.5, y - bh * 0.5, bw, bh);
    } else if (op.k === "city_tower") {
      ctx.fillStyle = "#8a7e72";
      ctx.strokeStyle = "#241c16";
      ctx.lineWidth = 1.8;
      dot(ctx, x, y, r * 0.36);
      ctx.stroke();
    } else if (op.k === "fp_room") {
      const rw = r * 2.0, rh = r * 1.45;
      ctx.fillStyle = "#564434";
      ctx.fillRect(x - rw * 0.5, y - rh * 0.5, rw, rh);
      ctx.strokeStyle = "#1c1511";
      ctx.lineWidth = 6;
      ctx.strokeRect(x - rw * 0.5, y - rh * 0.5, rw, rh);
      ctx.strokeStyle = "#b0a494";
      ctx.lineWidth = 3;
      ctx.strokeRect(x - rw * 0.5, y - rh * 0.5, rw, rh);
    } else if (op.k === "fp_table") {
      ctx.fillStyle = "#8a6240";
      ctx.strokeStyle = "#28180e";
      ctx.lineWidth = 1.4;
      dot(ctx, x, y, Math.max(10, r * 0.32));
      ctx.stroke();
    } else if (op.k === "fp_bed") {
      ctx.fillStyle = "#b85c3a";
      ctx.strokeStyle = "#28180e";
      ctx.lineWidth = 1.4;
      ctx.fillRect(x - 14, y - 19, 28, 38);
      ctx.strokeRect(x - 14, y - 19, 28, 38);
      ctx.fillStyle = "#ebe2d4";
      ctx.fillRect(x - 10, y - 15, 20, 8);
    } else if (op.k === "fp_hearth") {
      ctx.fillStyle = "#7c7066";
      ctx.fillRect(x - 14, y - 10, 28, 20);
      ctx.fillStyle = "#e67232";
      ctx.fillRect(x - 8, y - 5, 16, 10);
    } else if (op.k === "cave_carve") {
      ctx.fillStyle = "#52463d";
      dot(ctx, x, y, r * 0.85);
    } else if (op.k === "cave_pool") {
      ctx.fillStyle = "#26687a";
      dot(ctx, x, y, r * 0.72);
    } else if (op.k === "cave_crystal") {
      ctx.fillStyle = "#76e4f2";
      dot(ctx, x, y, Math.max(6, r * 0.22));
    } else if (op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon") {
      const dist = Math.hypot(x - W * 0.5, y - H * 0.5);
      ctx.strokeStyle = "rgba(205, 168, 118, 0.24)";
      ctx.lineWidth = 1.1;
      ctx.beginPath(); ctx.arc(W * 0.5, H * 0.5, dist, 0, Math.PI * 2); ctx.stroke();
      const pr = op.k === "orb_ringed" ? 16 : op.k === "orb_moon" ? 6 : 11;
      ctx.fillStyle = op.k === "orb_ringed" ? "#d6b27c" : op.k === "orb_moon" ? "#c2b8ae" : "#569cb4";
      dot(ctx, x, y, pr);
      if (op.k === "orb_ringed") {
        ctx.strokeStyle = "rgba(224, 198, 156, 0.75)";
        ctx.lineWidth = 3;
        ctx.beginPath(); ctx.ellipse(x, y, pr * 1.9, pr * 0.6, -0.3, 0, Math.PI * 2); ctx.stroke();
      }
    }
  }
  ctx.restore();
}

/** Build real Three.js 3D meshes for author-placed builder ops so edits appear in BOTH 2D and 3D! */
export function buildBuilderOpsThree(preset: AtlasBase, ops: SculptOp[] | undefined, pbr: PbrTextureSet): { group: THREE.Group; dispose: () => void } {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  if (!ops?.length || preset === "world") return { group, dispose: () => {} };

  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 10);
  const unitSphere = new THREE.SphereGeometry(1, 16, 14);
  const roofPrism = new THREE.ConeGeometry(0.72, 1, 4);
  roofPrism.rotateY(Math.PI / 4);
  disposables.push(unitBox, unitCyl, unitSphere, roofPrism);

  const stoneMat = new THREE.MeshStandardMaterial({ map: pbr.stoneDiffuse, bumpMap: pbr.stoneBump, bumpScale: 0.008, roughness: 0.86 });
  const wallMat = new THREE.MeshStandardMaterial({ map: pbr.timberWallDiffuse, emissive: new THREE.Color(0xffb454), emissiveMap: pbr.timberWallEmissive, emissiveIntensity: 0.8, roughness: 0.8 });
  const roofMat = new THREE.MeshStandardMaterial({ color: 0xb85c3a, map: pbr.roofTileDiffuse, roughness: 0.72 });
  const woodMat = new THREE.MeshStandardMaterial({ map: pbr.woodPlankDiffuse, roughness: 0.80 });
  const crysMat = new THREE.MeshStandardMaterial({ color: 0x62d8e8, emissive: new THREE.Color(0x36b8cc), emissiveIntensity: 1.8 });
  const planetMat = new THREE.MeshStandardMaterial({ color: 0x569cb4, roughness: 0.65 });
  disposables.push(stoneMat, wallMat, roofMat, woodMat, crysMat, planetMat);

  for (const op of ops) {
    if (op.k === "blank") continue;
    const wx = (op.x - 0.5) * 2.0;
    const wz = (op.y - 0.5) * 1.25;

    if (op.k === "city_house") {
      const m = new THREE.Mesh(unitBox, wallMat);
      m.position.set(wx, 0.022, wz); m.scale.set(0.042, 0.036, 0.032); m.castShadow = true; m.receiveShadow = true; group.add(m);
      const r = new THREE.Mesh(roofPrism, roofMat);
      r.position.set(wx, 0.050, wz); r.scale.set(0.048, 0.022, 0.038); r.castShadow = true; group.add(r);
    } else if (op.k === "city_tower") {
      const t = new THREE.Mesh(unitCyl, stoneMat);
      t.position.set(wx, 0.034, wz); t.scale.set(0.018, 0.064, 0.018); t.castShadow = true; group.add(t);
    } else if (op.k === "fp_table") {
      const tb = new THREE.Mesh(unitCyl, woodMat);
      tb.position.set(wx, 0.024, wz); tb.scale.set(0.026, 0.005, 0.026); tb.castShadow = true; group.add(tb);
    } else if (op.k === "fp_bed") {
      const bd = new THREE.Mesh(unitBox, roofMat);
      bd.position.set(wx, 0.014, wz); bd.scale.set(0.052, 0.018, 0.070); bd.castShadow = true; group.add(bd);
    } else if (op.k === "fp_hearth") {
      const hr = new THREE.Mesh(unitBox, stoneMat);
      hr.position.set(wx, 0.038, wz); hr.scale.set(0.054, 0.072, 0.040); hr.castShadow = true; group.add(hr);
    } else if (op.k === "cave_crystal") {
      const cr = new THREE.Mesh(unitSphere, crysMat);
      cr.position.set(wx, 0.020, wz); cr.scale.set(0.016, 0.032, 0.016); group.add(cr);
    } else if (op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon") {
      const rad = op.k === "orb_ringed" ? 0.052 : op.k === "orb_moon" ? 0.016 : 0.032;
      const pl = new THREE.Mesh(unitSphere, planetMat);
      pl.position.set(wx, 0.04, wz); pl.scale.set(rad, rad, rad); group.add(pl);
    }
  }

  return { group, dispose: () => { for (const d of disposables) d.dispose(); } };
}
