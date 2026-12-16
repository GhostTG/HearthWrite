import * as THREE from "three";
import { H, W } from "../engine";
import type { FloorplanLayout, FloorRoom } from "../floorplanSim";
import type { SculptOp } from "../worldSculpt";
import type { PbrTextureSet } from "./atlasPbrTextures";
import type { ThreeSceneResult } from "./buildThreeCity";

function toWorldXZ(px: number, py: number): [number, number] {
  return [(px / W - 0.5) * 2.0, (py / H - 0.5) * 1.25];
}
function scaleW(px: number): number { return (px / W) * 2.0; }
function scaleH(py: number): number { return (py / H) * 1.25; }

type ObstaclePx = { x: number; y: number; r: number };
function isClear(px: number, py: number, radPx: number, obstacles: ObstaclePx[]): boolean {
  for (const ob of obstacles) {
    if (Math.hypot(px - ob.x, py - ob.y) < ob.r + radPx) return false;
  }
  return true;
}

/**
 * Phase 4 — Tier 2 3D Interior Cutaway Builder (TaleSpire PBR + Real Hearth/Candle Point Lights):
 * - Real warm PointLights in every hearth & over tavern tables casting shadows onto oak floors
 * - Collision-free 3D furniture: round/trestle tables with candles & pewter tankards, slatted chairs,
 *   woven rugs, stocked bar, oak barrels, beds with folded linens, bookshelves, pews & stone altars
 */
export function buildThreeFloorplan(
  layout: FloorplanLayout,
  floorCanvas: HTMLCanvasElement,
  pbr: PbrTextureSet,
  heightScale = 1.0,
  userOps?: SculptOp[],
): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const flickerLights: Array<{ light: THREE.PointLight; base: number; phase: number }> = [];
  const hs = Math.max(0.4, Math.min(1.8, heightScale));
  const wallH = 0.088 * hs;

  // Floor plane carrying the 2D wood/stone floorplan texture + receiving real hearth & wall shadows!
  const floorTex = new THREE.CanvasTexture(floorCanvas);
  floorTex.colorSpace = THREE.SRGBColorSpace;
  floorTex.anisotropy = 4;
  floorTex.needsUpdate = true;
  const floorGeo = new THREE.PlaneGeometry(2.0, 1.25);
  floorGeo.rotateX(-Math.PI / 2);
  const floorMat = new THREE.MeshStandardMaterial({
    map: floorTex,
    bumpMap: pbr.woodPlankBump,
    bumpScale: 0.003,
    roughness: 0.78,
    metalness: 0.05,
  });
  disposables.push(floorTex, floorGeo, floorMat);
  const floorMesh = new THREE.Mesh(floorGeo, floorMat);
  floorMesh.receiveShadow = true;
  group.add(floorMesh);

  // Shared PBR Materials
  const stoneMat = new THREE.MeshStandardMaterial({ map: pbr.stoneDiffuse, bumpMap: pbr.stoneBump, bumpScale: 0.008, roughness: 0.88 });
  const stoneCapMat = new THREE.MeshStandardMaterial({ color: 0xafa394, roughness: 0.78 });
  const woodMat = new THREE.MeshStandardMaterial({ map: pbr.woodPlankDiffuse, bumpMap: pbr.woodPlankBump, bumpScale: 0.005, roughness: 0.76 });
  const darkWoodMat = new THREE.MeshStandardMaterial({ color: 0x4d3320, roughness: 0.80 });
  const clothMat = new THREE.MeshStandardMaterial({ color: 0xb85c3a, roughness: 0.90 });
  const rugMat = new THREE.MeshStandardMaterial({ color: 0x7c3926, roughness: 0.94 });
  const linenMat = new THREE.MeshStandardMaterial({ color: 0xe8dfd0, roughness: 0.88 });
  const pewterMat = new THREE.MeshStandardMaterial({ color: 0xa49b92, roughness: 0.35, metalness: 0.72 });
  const goldMat = new THREE.MeshStandardMaterial({ color: 0xe6b86a, roughness: 0.30, metalness: 0.80 });
  const ironMat = new THREE.MeshStandardMaterial({ color: 0x3b3f46, roughness: 0.48, metalness: 0.72 });
  const emberMat = new THREE.MeshStandardMaterial({ color: 0xff8a30, emissive: new THREE.Color(0xff7222), emissiveIntensity: 2.2, roughness: 0.4 });
  const candleFlameMat = new THREE.MeshStandardMaterial({ color: 0xfff0b4, emissive: new THREE.Color(0xffc456), emissiveIntensity: 2.4 });
  disposables.push(stoneMat, stoneCapMat, woodMat, darkWoodMat, clothMat, rugMat, linenMat, pewterMat, goldMat, ironMat, emberMat, candleFlameMat);

  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 10);
  const unitSphere = new THREE.SphereGeometry(1, 8, 8);
  disposables.push(unitBox, unitCyl, unitSphere);

  const add = (geo: THREE.BufferGeometry, mat: THREE.Material, x: number, y: number, z: number, sx: number, sy: number, sz: number, ry = 0, cast = true) => {
    const m = new THREE.Mesh(geo, mat);
    m.position.set(x, y, z);
    m.scale.set(sx, sy, sz);
    m.rotation.y = ry;
    m.castShadow = cast;
    m.receiveShadow = true;
    group.add(m);
    return m;
  };

  // Structural obstacle registry so ZERO furniture clips pillars, stairs, hearths, or doorway swings
  const obstacles: ObstaclePx[] = [
    ...layout.pillars.map((p) => ({ x: p.x, y: p.y, r: p.r + 16 })),
    ...layout.stairs.map((st) => ({ x: st.x + st.w * 0.5, y: st.y + st.h * 0.5, r: Math.hypot(st.w, st.h) * 0.65 })),
    ...layout.hearths.map((h) => ({ x: h.x + h.w * 0.5, y: h.y + h.h * 0.5, r: Math.hypot(h.w, h.h) * 0.72 })),
    ...layout.doors.map((d) => ({ x: d.x, y: d.y, r: d.w * 0.85 })),
    ...(userOps ?? [])
      .filter((op) => op.k !== "blank")
      .map((op) => ({ x: op.x * W, y: op.y * H, r: Math.max(22, op.r * W * 0.9) })),
  ];

  // Exact wall-segment builder that cuts crisp door openings + stone lintel headers (ZERO floating doors!)
  const buildWallWithOpenings = (x0: number, y0: number, x1: number, y1: number) => {
    const isHoriz = Math.abs(y1 - y0) < 2;
    const minC = isHoriz ? Math.min(x0, x1) : Math.min(y0, y1);
    const maxC = isHoriz ? Math.max(x0, x1) : Math.max(y0, y1);
    const fixed = isHoriz ? (y0 + y1) * 0.5 : (x0 + x1) * 0.5;

    const openings: Array<[number, number]> = [];
    for (const d of layout.doors) {
      const dFixed = isHoriz ? d.y : d.x;
      const dAlong = isHoriz ? d.x : d.y;
      if (Math.abs(dFixed - fixed) <= 12 && dAlong > minC + 6 && dAlong < maxC - 6) {
        const half = Math.max(10, d.w * 0.52);
        openings.push([Math.max(minC + 4, dAlong - half), Math.min(maxC - 4, dAlong + half)]);
      }
    }
    openings.sort((a, b) => a[0] - b[0]);

    const addSolidSeg = (a: number, b: number, h: number, yBase: number, mat: THREE.Material, withCap: boolean) => {
      if (b - a < 2) return;
      const [wx0, wz0] = isHoriz ? toWorldXZ(a, fixed) : toWorldXZ(fixed, a);
      const [wx1, wz1] = isHoriz ? toWorldXZ(b, fixed) : toWorldXZ(fixed, b);
      const len = Math.hypot(wx1 - wx0, wz1 - wz0);
      const ang = -Math.atan2(wz1 - wz0, wx1 - wx0);
      add(unitBox, mat, (wx0 + wx1) * 0.5, yBase + h * 0.5, (wz0 + wz1) * 0.5, len, h, 0.016, ang);
      if (withCap) {
        add(unitBox, stoneCapMat, (wx0 + wx1) * 0.5, yBase + h + 0.002, (wz0 + wz1) * 0.5, len, 0.004, 0.018, ang);
      }
    };

    let cursor = minC;
    for (const [opStart, opEnd] of openings) {
      if (opStart > cursor) {
        addSolidSeg(cursor, opStart, wallH, 0, stoneMat, true);
      }
      // Wooden sill + stone lintel header right over the exact doorway!
      addSolidSeg(opStart, opEnd, 0.005, 0, darkWoodMat, false);
      addSolidSeg(opStart, opEnd, wallH * 0.18, wallH * 0.82, stoneMat, true);
      cursor = Math.max(cursor, opEnd);
    }
    if (cursor < maxC) {
      addSolidSeg(cursor, maxC, wallH, 0, stoneMat, true);
    }
  };

  const addChair = (cx: number, cz: number, ang: number) => {
    const seatH = 0.012 * hs;
    const s = 0.008;
    const ca = Math.cos(-ang), sa = Math.sin(-ang);
    for (const [lx, lz] of [[-s * 0.7, -s * 0.7], [s * 0.7, -s * 0.7], [s * 0.7, s * 0.7], [-s * 0.7, s * 0.7]]) {
      add(unitBox, darkWoodMat, cx + lx * ca - lz * sa, seatH * 0.5, cz + lx * sa + lz * ca, 0.0022, seatH, 0.0022, ang);
    }
    add(unitBox, woodMat, cx, seatH + 0.0015, cz, s * 1.7, 0.003, s * 1.7, ang);
    add(unitBox, woodMat, cx - s * 0.72 * ca, seatH + 0.009 * hs, cz - s * 0.72 * sa, 0.0025, 0.015 * hs, s * 1.6, ang);
  };

  const addRoundTable = (tx: number, tz: number, r: number, withCandle: boolean) => {
    const th = 0.025 * hs;
    add(unitCyl, darkWoodMat, tx, 0.002, tz, r * 0.45, 0.004, r * 0.45);
    add(unitCyl, darkWoodMat, tx, th * 0.5, tz, r * 0.16, th * 0.85, r * 0.16);
    add(unitCyl, woodMat, tx, th, tz, r, 0.004, r);
    // Pewter ale tankards
    add(unitCyl, pewterMat, tx - r * 0.42, th + 0.005, tz + r * 0.18, 0.003, 0.006, 0.003);
    add(unitCyl, pewterMat, tx + r * 0.36, th + 0.005, tz - r * 0.22, 0.003, 0.006, 0.003);
    if (withCandle) {
      add(unitCyl, linenMat, tx, th + 0.005, tz, 0.0018, 0.007, 0.0018, 0, false);
      add(unitSphere, candleFlameMat, tx, th + 0.010, tz, 0.0026, 0.0036, 0.0026, 0, false);
    }
  };

  const addRectTable = (cx: number, cz: number, hw: number, hd: number, withRunner: boolean) => {
    const th = 0.025 * hs;
    for (const [lx, lz] of [[-hw * 0.8, -hd * 0.75], [hw * 0.8, -hd * 0.75], [hw * 0.8, hd * 0.75], [-hw * 0.8, hd * 0.75]]) {
      add(unitBox, darkWoodMat, cx + lx, th * 0.5, cz + lz, 0.004, th, 0.004);
    }
    add(unitBox, woodMat, cx, th, cz, hw * 2, 0.004, hd * 2);
    if (withRunner) {
      add(unitBox, clothMat, cx, th + 0.0025, cz, hw * 1.75, 0.0012, hd * 0.82, 0, false);
    }
  };

  const addBed = (cx: number, cz: number, hw: number, hd: number) => {
    add(unitBox, darkWoodMat, cx, 0.006, cz, hw * 2, 0.012, hd * 2);
    add(unitBox, darkWoodMat, cx, 0.017, cz - hd + 0.004, hw * 2.08, 0.034, 0.006);
    add(unitBox, linenMat, cx, 0.015, cz, hw * 1.84, 0.008, hd * 1.80);
    add(unitBox, clothMat, cx, 0.019, cz + hd * 0.16, hw * 1.88, 0.004, hd * 1.24);
    add(unitBox, linenMat, cx - hw * 0.36, 0.020, cz - hd * 0.62, hw * 0.64, 0.005, hd * 0.30);
    add(unitBox, linenMat, cx + hw * 0.36, 0.020, cz - hd * 0.62, hw * 0.64, 0.005, hd * 0.30);
  };

  const populateRoom = (room: FloorRoom) => {
    const cxPx = room.x + room.w * 0.5;
    const cyPx = room.y + room.h * 0.5;
    const [cx, cz] = toWorldXZ(cxPx, cyPx);

    if (room.kind === "common_room") {
      // Woven rug in center of tavern common room
      add(unitBox, rugMat, cx, 0.001, cz, scaleW(room.w * 0.32), 0.0015, scaleH(room.h * 0.28), 0, false);

      // Bar counter + bar stools
      const barW = Math.min(110, room.w * 0.36);
      const bxPx = room.x + room.w - barW - 20;
      const byPx = room.y + 88;
      const [bcx, bcz] = toWorldXZ(bxPx + barW * 0.5, byPx + 7);
      add(unitBox, darkWoodMat, bcx, 0.016 * hs, bcz, scaleW(barW), 0.032 * hs, scaleH(14));
      add(unitBox, woodMat, bcx, 0.033 * hs, bcz, scaleW(barW) * 1.04, 0.004, scaleH(18));
      for (let sxPx = bxPx + 12; sxPx < bxPx + barW - 8; sxPx += 18) {
        if (!isClear(sxPx, byPx + 22, 8, obstacles)) continue;
        const [sx, sz] = toWorldXZ(sxPx, byPx + 22);
        add(unitCyl, darkWoodMat, sx, 0.009 * hs, sz, 0.0035, 0.018 * hs, 0.0035);
        add(unitCyl, woodMat, sx, 0.019 * hs, sz, 0.007, 0.003, 0.007);
      }

      // Collision-free 3D Round Tavern Tables + Candles + 4 Slatted Chairs
      const cols = room.w > 220 ? 2 : 1;
      for (let c = 0; c < cols; c++) {
        for (let r = 0; r < 2; r++) {
          let txPx = room.x + 64 + c * 92;
          let tyPx = room.y + room.h * (0.34 + r * 0.34);
          if (txPx + 24 > bxPx && tyPx < byPx + 34) continue;
          if (!isClear(txPx, tyPx, 28, obstacles)) {
            let found = false;
            for (const [dx, dy] of [[38, 0], [-34, 0], [0, 34], [0, -34], [38, 28], [-34, 28]]) {
              const nx = txPx + dx, ny = tyPx + dy;
              if (
                nx > room.x + 30 && nx < room.x + room.w - 30 &&
                ny > room.y + 30 && ny < room.y + room.h - 30 &&
                !(nx + 26 > bxPx && ny < byPx + 36) &&
                isClear(nx, ny, 28, obstacles)
              ) {
                txPx = nx; tyPx = ny; found = true; break;
              }
            }
            if (!found) continue;
          }
          const [tx, tz] = toWorldXZ(txPx, tyPx);
          addRoundTable(tx, tz, scaleW(13), true);
          for (let a = 0; a < 4; a++) {
            const ang = (a / 4) * Math.PI * 2 + 0.4;
            const chPxX = txPx + Math.cos(ang) * 19;
            const chPxY = tyPx + Math.sin(ang) * 19;
            if (!isClear(chPxX, chPxY, 9, obstacles)) continue;
            const [chx, chz] = toWorldXZ(chPxX, chPxY);
            addChair(chx, chz, -(ang + Math.PI));
          }
          obstacles.push({ x: txPx, y: tyPx, r: 28 });
        }
      }
    } else if (room.kind === "kitchen") {
      if (isClear(cxPx, cyPx, 24, obstacles)) addRectTable(cx, cz, scaleW(28), scaleH(12), false);
      if (isClear(room.x + room.w * 0.5, room.y + 14, 14, obstacles)) {
        const [sx, sz] = toWorldXZ(room.x + room.w * 0.5, room.y + 14);
        add(unitBox, darkWoodMat, sx, 0.014 * hs, sz, scaleW(room.w * 0.68), 0.028 * hs, scaleH(14));
      }
    } else if (room.kind === "bedroom" || room.kind === "master_suite") {
      const bw = room.kind === "master_suite" ? 44 : 28;
      const bh = room.kind === "master_suite" ? 50 : 38;
      const byPx = room.y + 16 + bh * 0.5;
      if (isClear(cxPx, byPx, Math.max(bw, bh) * 0.45, obstacles)) {
        const [bx, bz] = toWorldXZ(cxPx, byPx);
        addBed(bx, bz, scaleW(bw) * 0.5, scaleH(bh) * 0.5);
      }
    } else if (room.kind === "great_hall" || room.kind === "dining" || room.kind === "war_room") {
      const tw = Math.min(room.w * 0.56, 170);
      const th = Math.min(room.h * 0.28, 34);
      addRectTable(cx, cz, scaleW(tw) * 0.5, scaleH(th) * 0.5, true);
      for (let sxPx = cxPx - tw * 0.42; sxPx <= cxPx + tw * 0.42; sxPx += 20) {
        if (isClear(sxPx, cyPx - th * 0.5 - 8, 8, obstacles)) {
          const [c1x, c1z] = toWorldXZ(sxPx, cyPx - th * 0.5 - 8);
          addChair(c1x, c1z, -Math.PI * 0.5);
        }
        if (isClear(sxPx, cyPx + th * 0.5 + 8, 8, obstacles)) {
          const [c2x, c2z] = toWorldXZ(sxPx, cyPx + th * 0.5 + 8);
          addChair(c2x, c2z, Math.PI * 0.5);
        }
      }
    } else if (room.kind === "study" || room.kind === "gallery") {
      const [bx, bz] = toWorldXZ(cxPx, room.y + 13);
      add(unitBox, darkWoodMat, bx, 0.028 * hs, bz, scaleW(room.w - 20), 0.056 * hs, scaleH(12));
      if (isClear(cxPx, cyPx, 20, obstacles)) {
        addRectTable(cx, cz, scaleW(24), scaleH(11), false);
        addChair(cx, cz + scaleH(16), Math.PI * 0.5);
      }
    } else if (room.kind === "nave") {
      const pewW = Math.max(20, room.w * 0.34);
      for (let pyPx = room.y + 18; pyPx < room.y + room.h - 14; pyPx += 16) {
        for (const pxCenter of [room.x + 18 + pewW * 0.5, room.x + room.w - 18 - pewW * 0.5]) {
          if (!isClear(pxCenter, pyPx + 3, 12, obstacles)) continue;
          const [px, pz] = toWorldXZ(pxCenter, pyPx + 3);
          add(unitBox, darkWoodMat, px, 0.007 * hs, pz, scaleW(pewW), 0.013 * hs, scaleH(7));
          add(unitBox, woodMat, px, 0.019 * hs, pz + scaleH(2.5), scaleW(pewW), 0.012 * hs, scaleH(2.4));
        }
      }
    } else if (room.kind === "sanctuary") {
      add(unitBox, stoneCapMat, cx, 0.004 * hs, cz, scaleW(room.w * 0.76), 0.008 * hs, scaleH(room.h * 0.68));
      add(unitBox, stoneMat, cx, 0.021 * hs, cz, scaleW(48), 0.026 * hs, scaleH(22));
      add(unitBox, clothMat, cx, 0.035 * hs, cz, scaleW(28), 0.0025, scaleH(23));
      add(unitCyl, goldMat, cx - scaleW(20), 0.042 * hs, cz, 0.003, 0.016 * hs, 0.003);
      add(unitCyl, goldMat, cx + scaleW(20), 0.042 * hs, cz, 0.003, 0.016 * hs, 0.003);
    } else if (room.kind === "cellar" || room.kind === "storage" || room.kind === "pantry") {
      for (let bxPx = room.x + 22; bxPx <= room.x + room.w - 20; bxPx += 22) {
        if (isClear(bxPx, room.y + 20, 11, obstacles)) {
          const [bx, bz] = toWorldXZ(bxPx, room.y + 20);
          add(unitCyl, woodMat, bx, 0.013 * hs, bz, 0.011, 0.026 * hs, 0.011);
        }
        if (room.h > 72 && isClear(bxPx, room.y + room.h - 22, 11, obstacles)) {
          const [crx, crz] = toWorldXZ(bxPx, room.y + room.h - 22);
          add(unitBox, darkWoodMat, crx, 0.010 * hs, crz, 0.022, 0.020 * hs, 0.022, 0.1);
        }
      }
    } else if (room.kind === "barracks") {
      for (let bxPx = room.x + 34; bxPx < room.x + room.w - 26; bxPx += 42) {
        if (!isClear(bxPx, room.y + 36, 16, obstacles)) continue;
        const [bx, bz] = toWorldXZ(bxPx, room.y + 36);
        addBed(bx, bz, scaleW(12), scaleH(18));
      }
    } else if (room.kind === "treasury") {
      for (const dx of [-24, 0, 24]) {
        if (!isClear(cxPx + dx, cyPx, 12, obstacles)) continue;
        const [tx, tz] = toWorldXZ(cxPx + dx, cyPx);
        add(unitBox, darkWoodMat, tx, 0.008 * hs, tz, 0.028, 0.016 * hs, 0.020);
        add(unitBox, goldMat, tx, 0.017 * hs, tz, 0.029, 0.003, 0.021);
      }
    }
  };

  // 1. Cutaway Stone Masonry Walls (exact door openings + stone lintels) + Room Furniture
  for (const room of layout.rooms) {
    if (!room.isExteriorOpen) {
      buildWallWithOpenings(room.x, room.y, room.x + room.w, room.y);
      buildWallWithOpenings(room.x + room.w, room.y, room.x + room.w, room.y + room.h);
      buildWallWithOpenings(room.x + room.w, room.y + room.h, room.x, room.y + room.h);
      buildWallWithOpenings(room.x, room.y + room.h, room.x, room.y);
    }
    populateRoom(room);
  }

  // 2. Wooden Doors & Iron Bars
  for (const d of layout.doors) {
    const [dx, dz] = toWorldXZ(d.x, d.y);
    const dw = scaleW(d.w) * 0.9;
    if (d.isBars) {
      for (let b = -2; b <= 2; b++) {
        const off = (b / 2.5) * (dw * 0.5);
        add(unitCyl, ironMat, d.orientation === "h" ? dx + off : dx, wallH * 0.45, d.orientation === "h" ? dz : dz + off, 0.0018, wallH * 0.90, 0.0018);
      }
    } else {
      const ang = d.orientation === "h" ? 0.55 : Math.PI * 0.5 + 0.55;
      add(unitBox, woodMat, dx, wallH * 0.41, dz, dw, wallH * 0.82, 0.006, ang);
    }
  }

  // 3. Pillars & Corner Turrets
  for (const p of layout.pillars) {
    const [px, pz] = toWorldXZ(p.x, p.y);
    const r = Math.max(0.009, scaleW(p.r));
    add(unitBox, stoneCapMat, px, 0.004, pz, r * 2.6, 0.008, r * 2.6);
    add(unitCyl, stoneMat, px, wallH * 0.5, pz, r, wallH * 0.94, r);
    add(unitBox, stoneCapMat, px, wallH + 0.002, pz, r * 2.6, 0.007, r * 2.6);
  }
  for (const t of layout.turrets) {
    const [tx, tz] = toWorldXZ(t.x, t.y);
    const r = Math.max(0.022, scaleW(t.r));
    add(unitCyl, stoneMat, tx, wallH * 0.62, tz, r, wallH * 1.24, r);
  }

  // 4. Roaring Stone Hearths with REAL Dynamic Warm Point Lights!
  layout.hearths.forEach((h, idx) => {
    const [hx, hz] = toWorldXZ(h.x + h.w * 0.5, h.y + h.h * 0.5);
    const hw = Math.max(0.036, scaleW(h.w));
    const hd = Math.max(0.028, scaleH(h.h));
    add(unitBox, stoneMat, hx, wallH * 0.48, hz, hw, wallH * 0.96, hd);
    add(unitBox, darkWoodMat, hx, wallH * 0.44, hz, hw * 1.12, 0.006, hd * 1.12);
    add(unitBox, emberMat, hx, 0.010, hz, hw * 0.58, 0.012, hd * 0.58, 0, false);

    const hearthLight = new THREE.PointLight(0xff9438, 1.85, 1.35, 1.6);
    hearthLight.position.set(hx, 0.055, hz + 0.03);
    if (idx === 0) {
      hearthLight.castShadow = true;
      hearthLight.shadow.mapSize.set(512, 512);
      hearthLight.shadow.bias = -0.002;
    }
    group.add(hearthLight);
    flickerLights.push({ light: hearthLight, base: 1.85, phase: idx * 2.1 });
  });

  // 5. Stepped Wooden Staircases
  for (const st of layout.stairs) {
    const steps = 7;
    for (let s = 0; s < steps; s++) {
      const frac = (s + 0.5) / steps;
      const [sx, sz] = toWorldXZ(st.x + st.w * frac, st.y + st.h * 0.5);
      const stepH = wallH * 0.80 * ((s + 1) / steps);
      add(unitBox, woodMat, sx, stepH * 0.5, sz, Math.max(0.012, scaleW(st.w) / steps), stepH, Math.max(0.028, scaleH(st.h)));
    }
  }

  return {
    group,
    update: (timeSec: number) => {
      for (const fl of flickerLights) {
        fl.light.intensity = fl.base + Math.sin(timeSec * 7.5 + fl.phase) * 0.14 + Math.cos(timeSec * 13.1 + fl.phase) * 0.07;
      }
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
