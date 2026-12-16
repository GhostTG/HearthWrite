import { ATLAS_BUILDER_COLORS } from "../../../../tokens/palettes/atlasBuilder";
import * as THREE from "three";
import { dot, H, W } from "./engine";
import type { AtlasBase } from "./presets";
import type { SculptOp } from "./worldSculpt";
import type { PbrTextureSet } from "./three/atlasPbrTextures";

export function renderBlankBase2D(ctx: CanvasRenderingContext2D, preset: AtlasBase) {
  if (preset === "city") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.cityGround;
    ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = "rgba(210, 198, 168, 0.06)";
    ctx.lineWidth = 1;
    for (let x = 0; x <= W; x += 48) { ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke(); }
    for (let y = 0; y <= H; y += 48) { ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); }
  } else if (preset === "floorplan") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.floorplanGround;
    ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = "rgba(196, 162, 128, 0.12)";
    ctx.lineWidth = 1;
    for (let x = 0; x <= W; x += 32) { ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke(); }
    for (let y = 0; y <= H; y += 32) { ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); }
  } else if (preset === "dungeon") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.dungeonGround;
    ctx.fillRect(0, 0, W, H);
  } else if (preset === "orbital") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.orbitalGround;
    ctx.fillRect(0, 0, W, H);
  }
}

/** Trace a smooth quadratic midpoint spline through normalized polyline points. */
function traceSmoothPath(ctx: CanvasRenderingContext2D, pts: Array<[number, number]>) {
  if (pts.length < 2) return;
  ctx.beginPath();
  ctx.moveTo(pts[0][0] * W, pts[0][1] * H);
  if (pts.length === 2) {
    ctx.lineTo(pts[1][0] * W, pts[1][1] * H);
    return;
  }
  for (let i = 1; i < pts.length - 1; i++) {
    const xc = ((pts[i][0] + pts[i + 1][0]) * 0.5) * W;
    const yc = ((pts[i][1] + pts[i + 1][1]) * 0.5) * H;
    ctx.quadraticCurveTo(pts[i][0] * W, pts[i][1] * H, xc, yc);
  }
  const last = pts[pts.length - 1];
  ctx.lineTo(last[0] * W, last[1] * H);
}

/** Draw a single builder op (used for both final 2D render and live 60fps cursor ghost preview). */
export function renderSingleBuilderOp2D(
  ctx: CanvasRenderingContext2D,
  op: SculptOp,
  opts?: { ghost?: boolean; selected?: boolean },
) {
  if (op.k === "blank" || op.k === "clear_zone") return;
  ctx.save();
  if (opts?.ghost) {
    ctx.globalAlpha = 0.58;
  }

  const x = op.x * W;
  const y = op.y * H;
  const r = Math.max(8, op.r * W);
  const rotRad = ((op.rot || 0) * Math.PI) / 180;
  const hasPts = Array.isArray(op.pts) && op.pts.length >= 2;

  // --- WORLD TRADE ROAD ---
  if (op.k === "world_road" && hasPts) {
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "rgba(42, 26, 16, 0.55)";
    ctx.lineWidth = Math.max(4, r * 0.65);
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.tradeRoad;
    ctx.lineWidth = Math.max(2, r * 0.38);
    ctx.setLineDash([6, 4]);
    ctx.stroke();
    ctx.setLineDash([]);
  }
  // --- CITY PATHS & AREAS ---
  else if (op.k === "city_road") {
    if (hasPts) {
      const rw = Math.max(10, r * 0.92);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.stoneRoadEdge;
      ctx.lineWidth = rw + 5;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.stoneRoad;
      ctx.lineWidth = rw;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "rgba(215, 200, 180, 0.28)";
      ctx.lineWidth = Math.max(1.5, rw * 0.16);
      ctx.setLineDash([5, 7]);
      ctx.stroke();
      ctx.setLineDash([]);
    } else {
      ctx.fillStyle = ATLAS_BUILDER_COLORS.stoneRoad;
      dot(ctx, x, y, r * 0.48);
    }
  } else if (op.k === "city_dirt_road") {
    if (hasPts) {
      const rw = Math.max(7, r * 0.78);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.dirtRoadEdge;
      ctx.lineWidth = rw + 3;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.dirtRoad;
      ctx.lineWidth = rw;
      ctx.stroke();
    } else {
      ctx.fillStyle = ATLAS_BUILDER_COLORS.dirtRoad;
      dot(ctx, x, y, r * 0.4);
    }
  } else if (op.k === "city_wall") {
    if (hasPts) {
      const ww = Math.max(8, r * 0.68);
      ctx.lineCap = "butt";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "rgba(14, 10, 8, 0.55)";
      ctx.lineWidth = ww + 6;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.cityWallEdge;
      ctx.lineWidth = ww;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.cityWall;
      ctx.lineWidth = Math.max(2, ww * 0.35);
      ctx.setLineDash([7, 5]);
      ctx.stroke();
      ctx.setLineDash([]);
      // Automatic corner/end bastions
      const ends = [op.pts![0], op.pts![op.pts!.length - 1]];
      for (const [ex, ey] of ends) {
        ctx.fillStyle = ATLAS_BUILDER_COLORS.bastion;
        ctx.strokeStyle = ATLAS_BUILDER_COLORS.bastionOutline;
        ctx.lineWidth = 1.6;
        dot(ctx, ex * W, ey * H, ww * 0.72);
        ctx.stroke();
      }
    }
  } else if (op.k === "city_canal") {
    if (hasPts) {
      const cw = Math.max(12, r * 1.05);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.canalStone;
      ctx.lineWidth = cw + 6;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.canalWater;
      ctx.lineWidth = cw;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "rgba(130, 198, 220, 0.32)";
      ctx.lineWidth = Math.max(2, cw * 0.25);
      ctx.stroke();
    } else {
      ctx.fillStyle = ATLAS_BUILDER_COLORS.canalWater;
      dot(ctx, x, y, r * 0.6);
    }
  } else if (op.k === "city_park") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.parkGrass;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.parkEdge;
    ctx.lineWidth = 1.5;
    dot(ctx, x, y, r * 0.65);
    ctx.stroke();
    ctx.fillStyle = "rgba(104, 152, 86, 0.45)";
    dot(ctx, x - r * 0.16, y - r * 0.12, r * 0.28);
  } else if (op.k === "city_plaza") {
    const pw = (op.w ? op.w * W : r * 1.9);
    const ph = (op.h ? op.h * H : r * 1.35);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.plazaPaving;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.plazaEdge;
    ctx.lineWidth = 2;
    ctx.fillRect(-pw * 0.5, -ph * 0.5, pw, ph);
    ctx.strokeRect(-pw * 0.5, -ph * 0.5, pw, ph);
    ctx.strokeStyle = "rgba(225, 212, 195, 0.3)";
    ctx.lineWidth = 1;
    ctx.strokeRect(-pw * 0.42, -ph * 0.42, pw * 0.84, ph * 0.84);
  }
  // --- CITY 1-CLICK ASSETS ---
  else if (op.k === "city_house") {
    const bw = r * 0.78, bh = r * 0.56;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "rgba(14, 10, 8, 0.46)";
    ctx.fillRect(-bw * 0.5 + 4, -bh * 0.5 + 4, bw, bh);
    // Two-tone gabled roof
    ctx.fillStyle = ATLAS_BUILDER_COLORS.terracotta;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh * 0.5);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.roofShade;
    ctx.fillRect(-bw * 0.5, 0, bw, bh * 0.5);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.roofOutline;
    ctx.lineWidth = 1.6;
    ctx.strokeRect(-bw * 0.5, -bh * 0.5, bw, bh);
    // Roof ridge line
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.roofRidge;
    ctx.lineWidth = 1.2;
    ctx.beginPath(); ctx.moveTo(-bw * 0.46, 0); ctx.lineTo(bw * 0.46, 0); ctx.stroke();
  } else if (op.k === "city_manor") {
    const bw = r * 1.1, bh = r * 0.72;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "rgba(14, 10, 8, 0.48)";
    ctx.fillRect(-bw * 0.5 + 5, -bh * 0.5 + 5, bw, bh);
    // Main wing + side wing
    ctx.fillStyle = ATLAS_BUILDER_COLORS.manorMainWing;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.manorSideWing;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh * 0.48);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.manorOutline;
    ctx.lineWidth = 1.8;
    ctx.strokeRect(-bw * 0.5, -bh * 0.5, bw, bh);
    // Courtyard inner frame
    ctx.fillStyle = ATLAS_BUILDER_COLORS.stoneRoad;
    ctx.fillRect(-bw * 0.16, -bh * 0.16, bw * 0.32, bh * 0.32);
    ctx.strokeRect(-bw * 0.16, -bh * 0.16, bw * 0.32, bh * 0.32);
  } else if (op.k === "city_tower") {
    const tr = r * 0.38;
    ctx.fillStyle = "rgba(14, 10, 8, 0.46)";
    dot(ctx, x + 3, y + 4, tr);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.towerStone;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.towerOutline;
    ctx.lineWidth = 1.8;
    dot(ctx, x, y, tr);
    ctx.stroke();
    ctx.fillStyle = ATLAS_BUILDER_COLORS.darkMasonry;
    dot(ctx, x, y, tr * 0.58);
    // Crenellations
    ctx.fillStyle = ATLAS_BUILDER_COLORS.crenellation;
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2;
      dot(ctx, x + Math.cos(a) * tr * 0.84, y + Math.sin(a) * tr * 0.84, Math.max(1.8, tr * 0.14));
    }
  } else if (op.k === "city_keep") {
    const kw = r * 0.96, kh = r * 0.84;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "rgba(14, 10, 8, 0.52)";
    ctx.fillRect(-kw * 0.5 + 5, -kh * 0.5 + 5, kw, kh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.keepStone;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.keepOutline;
    ctx.lineWidth = 2;
    ctx.fillRect(-kw * 0.5, -kh * 0.5, kw, kh);
    ctx.strokeRect(-kw * 0.5, -kh * 0.5, kw, kh);
    // Inner keep roof
    ctx.fillStyle = ATLAS_BUILDER_COLORS.keepRoof;
    ctx.fillRect(-kw * 0.28, -kh * 0.28, kw * 0.56, kh * 0.56);
    ctx.strokeRect(-kw * 0.28, -kh * 0.28, kw * 0.56, kh * 0.56);
    // 4 corner turrets
    const corners = [[-0.5, -0.5], [0.5, -0.5], [-0.5, 0.5], [0.5, 0.5]];
    for (const [cx, cy] of corners) {
      ctx.fillStyle = ATLAS_BUILDER_COLORS.paleMasonry;
      dot(ctx, cx * kw, cy * kh, Math.max(5, r * 0.16));
      ctx.stroke();
    }
  } else if (op.k === "city_gate") {
    const gw = r * 0.84, gh = r * 0.42;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.darkMasonry;
    ctx.fillRect(-gw * 0.5, -gh * 0.5, gw, gh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.paleMasonry;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.keepOutline;
    ctx.lineWidth = 1.8;
    dot(ctx, -gw * 0.4, 0, gh * 0.65); ctx.stroke();
    dot(ctx, gw * 0.4, 0, gh * 0.65); ctx.stroke();
  } else if (op.k === "city_bridge") {
    const bw = r * 0.96, bh = r * 0.42;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "rgba(12, 10, 8, 0.4)";
    ctx.fillRect(-bw * 0.5 + 2, -bh * 0.5 + 3, bw, bh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.cityBridge;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.cityBridgeOutline;
    ctx.lineWidth = 2.5;
    ctx.beginPath();
    ctx.moveTo(-bw * 0.5, -bh * 0.5); ctx.lineTo(bw * 0.5, -bh * 0.5);
    ctx.moveTo(-bw * 0.5, bh * 0.5); ctx.lineTo(bw * 0.5, bh * 0.5);
    ctx.stroke();
  } else if (op.k === "city_market") {
    const mw = r * 0.72, mh = r * 0.44;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.marketCanvas;
    ctx.fillRect(-mw * 0.5, -mh * 0.5, mw, mh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.terracotta;
    for (let sx = -mw * 0.5; sx < mw * 0.5; sx += mw * 0.25) {
      ctx.fillRect(sx, -mh * 0.5, mw * 0.125, mh);
    }
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.roofOutline;
    ctx.lineWidth = 1.4;
    ctx.strokeRect(-mw * 0.5, -mh * 0.5, mw, mh);
  } else if (op.k === "city_dock") {
    const dw = r * 1.1, dh = r * 0.34;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.dockTimber;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.dockOutline;
    ctx.lineWidth = 1.5;
    ctx.fillRect(-dw * 0.5, -dh * 0.5, dw, dh);
    ctx.strokeRect(-dw * 0.5, -dh * 0.5, dw, dh);
    ctx.strokeStyle = "rgba(42, 26, 14, 0.5)";
    for (let px = -dw * 0.4; px <= dw * 0.4; px += dw * 0.16) {
      ctx.beginPath(); ctx.moveTo(px, -dh * 0.5); ctx.lineTo(px, dh * 0.5); ctx.stroke();
    }
  } else if (op.k === "city_tree") {
    const tr = r * 0.42;
    ctx.fillStyle = "rgba(12, 18, 10, 0.38)";
    dot(ctx, x + 3, y + 3, tr);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.treeCanopyDark;
    dot(ctx, x, y, tr);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.treeCanopyMid;
    dot(ctx, x - tr * 0.22, y - tr * 0.2, tr * 0.68);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.treeCanopyLight;
    dot(ctx, x + tr * 0.18, y - tr * 0.12, tr * 0.45);
  }
  // --- FLOORPLAN ---
  else if (op.k === "fp_room") {
    const rw = op.w ? op.w * W : r * 2.0;
    const rh = op.h ? op.h * H : r * 1.45;
    ctx.fillStyle = ATLAS_BUILDER_COLORS.roomTimber;
    ctx.fillRect(x - rw * 0.5, y - rh * 0.5, rw, rh);
    // Subtle timber floorboards
    ctx.strokeStyle = "rgba(32, 22, 16, 0.28)";
    ctx.lineWidth = 1;
    for (let fy = y - rh * 0.5 + 10; fy < y + rh * 0.5; fy += 10) {
      ctx.beginPath(); ctx.moveTo(x - rw * 0.5, fy); ctx.lineTo(x + rw * 0.5, fy); ctx.stroke();
    }
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.floorplanOutline;
    ctx.lineWidth = 6;
    ctx.strokeRect(x - rw * 0.5, y - rh * 0.5, rw, rh);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.boardSeam;
    ctx.lineWidth = 3;
    ctx.strokeRect(x - rw * 0.5, y - rh * 0.5, rw, rh);
  } else if (op.k === "fp_corridor" && hasPts) {
    const cw = Math.max(18, r * 1.15);
    ctx.lineCap = "square";
    ctx.lineJoin = "miter";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.floorplanOutline;
    ctx.lineWidth = cw + 10;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.boardSeam;
    ctx.lineWidth = cw + 5;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.corridorTimber;
    ctx.lineWidth = cw;
    ctx.stroke();
  } else if (op.k === "fp_wall" && hasPts) {
    const ww = Math.max(5, r * 0.55);
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.floorplanOutline;
    ctx.lineWidth = ww + 4;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.wallHighlight;
    ctx.lineWidth = ww;
    ctx.stroke();
  } else if (op.k === "fp_door") {
    const dw = Math.max(16, r * 0.72);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.doorTimber;
    ctx.fillRect(-dw * 0.5, -3, dw, 6);
    ctx.strokeStyle = "rgba(235, 222, 200, 0.65)";
    ctx.lineWidth = 1.4;
    ctx.beginPath();
    ctx.moveTo(-dw * 0.5, 0);
    ctx.lineTo(-dw * 0.5, -dw * 0.85);
    ctx.arc(-dw * 0.5, 0, dw * 0.85, -Math.PI * 0.5, 0);
    ctx.stroke();
  } else if (op.k === "fp_stairs") {
    const sw = Math.max(20, r * 0.75), sh = Math.max(26, r * 0.95);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.stairsStone;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.floorplanOutline;
    ctx.lineWidth = 1.6;
    ctx.fillRect(-sw * 0.5, -sh * 0.5, sw, sh);
    ctx.strokeRect(-sw * 0.5, -sh * 0.5, sw, sh);
    for (let sy = -sh * 0.35; sy < sh * 0.45; sy += sh * 0.16) {
      ctx.beginPath(); ctx.moveTo(-sw * 0.5, sy); ctx.lineTo(sw * 0.5, sy); ctx.stroke();
    }
    // Direction arrow
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.stairsArrow;
    ctx.beginPath(); ctx.moveTo(0, sh * 0.32); ctx.lineTo(0, -sh * 0.32); ctx.lineTo(-4, -sh * 0.2); ctx.moveTo(0, -sh * 0.32); ctx.lineTo(4, -sh * 0.2); ctx.stroke();
  } else if (op.k === "fp_pillar") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.pillarStone;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.floorplanOutline;
    ctx.lineWidth = 2;
    dot(ctx, x, y, Math.max(7, r * 0.32));
    ctx.stroke();
  } else if (op.k === "fp_table") {
    const tr = Math.max(10, r * 0.34);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "rgba(12, 8, 6, 0.4)";
    dot(ctx, 2, 3, tr);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.tableTimber;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.furnitureOutline;
    ctx.lineWidth = 1.6;
    dot(ctx, 0, 0, tr);
    ctx.stroke();
  } else if (op.k === "fp_bed") {
    const bw = Math.max(22, r * 0.64), bh = Math.max(30, r * 0.88);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.terracotta;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.furnitureOutline;
    ctx.lineWidth = 1.5;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.strokeRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.pillow;
    ctx.fillRect(-bw * 0.36, -bh * 0.4, bw * 0.72, bh * 0.22);
  } else if (op.k === "fp_hearth") {
    const hw = Math.max(24, r * 0.7), hh = Math.max(16, r * 0.46);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.hearthStone;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.hearthOutline;
    ctx.lineWidth = 1.6;
    ctx.fillRect(-hw * 0.5, -hh * 0.5, hw, hh);
    ctx.strokeRect(-hw * 0.5, -hh * 0.5, hw, hh);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.hearthCoal;
    ctx.fillRect(-hw * 0.28, -hh * 0.22, hw * 0.56, hh * 0.46);
  } else if (op.k === "fp_rug") {
    const rw = Math.max(34, r * 1.15), rh = Math.max(24, r * 0.78);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.rugWeave;
    ctx.fillRect(-rw * 0.5, -rh * 0.5, rw, rh);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.brassTrim;
    ctx.lineWidth = 1.6;
    ctx.strokeRect(-rw * 0.42, -rh * 0.4, rw * 0.84, rh * 0.8);
  } else if (op.k === "fp_chest") {
    const cw = Math.max(16, r * 0.52), ch = Math.max(11, r * 0.36);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.chestTimber;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.chestOutline;
    ctx.lineWidth = 1.4;
    ctx.fillRect(-cw * 0.5, -ch * 0.5, cw, ch);
    ctx.strokeRect(-cw * 0.5, -ch * 0.5, cw, ch);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.brassTrim;
    ctx.fillRect(-2, -2, 4, 4);
  }
  // --- DUNGEON / CAVE ---
  else if (op.k === "cave_carve") {
    if (hasPts) {
      const tw = Math.max(18, r * 1.25);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.caveRockEdge;
      ctx.lineWidth = tw + 6;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = ATLAS_BUILDER_COLORS.caveCarve;
      ctx.lineWidth = tw;
      ctx.stroke();
    } else {
      ctx.fillStyle = ATLAS_BUILDER_COLORS.caveCarve;
      dot(ctx, x, y, r * 0.85);
    }
  } else if (op.k === "cave_chamber") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.caveRockEdge;
    dot(ctx, x, y, r * 0.92);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.caveChamber;
    dot(ctx, x, y, r * 0.82);
  } else if (op.k === "cave_pool") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.cavePool;
    dot(ctx, x, y, r * 0.72);
    ctx.fillStyle = "rgba(116, 212, 232, 0.28)";
    dot(ctx, x - r * 0.12, y - r * 0.1, r * 0.35);
  } else if (op.k === "cave_lava" && hasPts) {
    const lw = Math.max(12, r * 0.95);
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.lavaCrust;
    ctx.lineWidth = lw + 5;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.lavaFlow;
    ctx.lineWidth = lw;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.lavaCore;
    ctx.lineWidth = Math.max(2, lw * 0.32);
    ctx.stroke();
  } else if (op.k === "cave_crystal") {
    const cr = Math.max(6, r * 0.28);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    const glow = ctx.createRadialGradient(0, 0, 1, 0, 0, cr * 2.4);
    glow.addColorStop(0, "rgba(118, 228, 242, 0.55)");
    glow.addColorStop(1, "rgba(118, 228, 242, 0)");
    ctx.fillStyle = glow;
    dot(ctx, 0, 0, cr * 2.4);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.crystalLight;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.crystalShade;
    ctx.lineWidth = 1.2;
    ctx.beginPath();
    ctx.moveTo(0, -cr); ctx.lineTo(cr * 0.7, 0); ctx.lineTo(0, cr); ctx.lineTo(-cr * 0.7, 0); ctx.closePath();
    ctx.fill(); ctx.stroke();
  } else if (op.k === "cave_torch") {
    const tr = Math.max(6, r * 0.26);
    const glow = ctx.createRadialGradient(x, y, 2, x, y, tr * 4.2);
    glow.addColorStop(0, "rgba(255, 168, 72, 0.65)");
    glow.addColorStop(0.5, "rgba(232, 108, 44, 0.22)");
    glow.addColorStop(1, "rgba(232, 108, 44, 0)");
    ctx.fillStyle = glow;
    dot(ctx, x, y, tr * 4.2);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.torchFlame;
    dot(ctx, x, y, tr * 0.65);
  } else if (op.k === "cave_bridge") {
    const bw = r * 0.96, bh = r * 0.38;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.caveBridge;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.caveBridgeOutline;
    ctx.lineWidth = 1.5;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.strokeRect(-bw * 0.5, -bh * 0.5, bw, bh);
  } else if (op.k === "cave_pillar") {
    ctx.fillStyle = ATLAS_BUILDER_COLORS.stoneRoadEdge;
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.cavePillarOutline;
    ctx.lineWidth = 1.8;
    dot(ctx, x, y, Math.max(8, r * 0.38));
    ctx.stroke();
  } else if (op.k === "cave_door") {
    const dw = Math.max(18, r * 0.72);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.caveDoor;
    ctx.lineWidth = 3;
    ctx.beginPath(); ctx.moveTo(-dw * 0.5, 0); ctx.lineTo(dw * 0.5, 0); ctx.stroke();
  }
  // --- ORBITAL / STAR SECTOR ---
  else if (op.k === "orb_lane" && hasPts) {
    ctx.lineCap = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "rgba(120, 198, 216, 0.72)";
    ctx.lineWidth = Math.max(2, r * 0.28);
    ctx.setLineDash([7, 6]);
    ctx.stroke();
    ctx.setLineDash([]);
  } else if (op.k === "orb_belt" && hasPts) {
    ctx.lineCap = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "rgba(196, 178, 152, 0.45)";
    ctx.lineWidth = Math.max(6, r * 0.65);
    ctx.setLineDash([3, 7]);
    ctx.stroke();
    ctx.setLineDash([]);
  } else if (op.k === "orb_nebula") {
    const grad = ctx.createRadialGradient(x, y, 2, x, y, r * 1.1);
    grad.addColorStop(0, "rgba(166, 98, 192, 0.36)");
    grad.addColorStop(0.55, "rgba(86, 134, 196, 0.18)");
    grad.addColorStop(1, "rgba(86, 134, 196, 0)");
    ctx.fillStyle = grad;
    dot(ctx, x, y, r * 1.1);
  } else if (op.k === "orb_star") {
    const sr = Math.max(12, r * 0.42);
    const glow = ctx.createRadialGradient(x, y, sr * 0.2, x, y, sr * 2.6);
    glow.addColorStop(0, ATLAS_BUILDER_COLORS.starGlow);
    glow.addColorStop(0.35, "rgba(255, 192, 86, 0.85)");
    glow.addColorStop(1, "rgba(255, 140, 48, 0)");
    ctx.fillStyle = glow;
    dot(ctx, x, y, sr * 2.6);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.starCore;
    dot(ctx, x, y, sr * 0.72);
  } else if (op.k === "orb_station") {
    const sr = Math.max(9, r * 0.32);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.stationOutline;
    ctx.lineWidth = 2;
    ctx.strokeRect(-sr * 0.7, -sr * 0.7, sr * 1.4, sr * 1.4);
    ctx.fillStyle = ATLAS_BUILDER_COLORS.stationBody;
    dot(ctx, 0, 0, sr * 0.35);
  } else if (op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon") {
    const dist = Math.hypot(x - W * 0.5, y - H * 0.5);
    ctx.strokeStyle = "rgba(205, 168, 118, 0.22)";
    ctx.lineWidth = 1.1;
    ctx.beginPath(); ctx.arc(W * 0.5, H * 0.5, dist, 0, Math.PI * 2); ctx.stroke();
    const pr = op.k === "orb_ringed" ? Math.max(12, r * 0.38) : op.k === "orb_moon" ? Math.max(5, r * 0.24) : Math.max(9, r * 0.32);
    ctx.fillStyle = op.k === "orb_ringed" ? ATLAS_BUILDER_COLORS.ringedPlanet : op.k === "orb_moon" ? ATLAS_BUILDER_COLORS.moon : ATLAS_BUILDER_COLORS.planet;
    dot(ctx, x, y, pr);
    if (op.k === "orb_ringed") {
      ctx.strokeStyle = "rgba(224, 198, 156, 0.78)";
      ctx.lineWidth = 2.8;
      ctx.beginPath(); ctx.ellipse(x, y, pr * 1.9, pr * 0.55, rotRad - 0.3, 0, Math.PI * 2); ctx.stroke();
    }
  }

  // Selection ring overlay
  if (opts?.selected) {
    ctx.restore();
    ctx.save();
    ctx.strokeStyle = ATLAS_BUILDER_COLORS.selectionRing;
    ctx.lineWidth = 2;
    ctx.setLineDash([5, 4]);
    if (hasPts) {
      traceSmoothPath(ctx, op.pts!);
      ctx.stroke();
    } else if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
      ctx.strokeRect(x - op.w * W * 0.5 - 5, y - op.h * H * 0.5 - 5, op.w * W + 10, op.h * H + 10);
    } else {
      const selR = Math.max(16, r * 0.65) + 6;
      ctx.beginPath();
      ctx.arc(x, y, selR, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.setLineDash([]);
  }

  ctx.restore();
}

const UNDERLAY_KINDS = new Set([
  "city_park", "city_plaza", "city_canal", "city_road", "city_dirt_road",
  "fp_room", "fp_corridor", "fp_rug",
  "cave_carve", "cave_chamber", "cave_pool", "cave_lava",
  "orb_nebula", "orb_belt", "orb_lane", "world_road",
]);

/** Render all author-placed builder ops on 2D Canvas with proper layer order (underlays → walls → assets). */
export function renderBuilderOps2D(
  ctx: CanvasRenderingContext2D,
  preset: AtlasBase,
  ops?: SculptOp[],
  selectedId?: string | null,
  opts?: { groundOnly?: boolean },
) {
  if (!ops?.length) return;
  const underlays: SculptOp[] = [];
  const walls: SculptOp[] = [];
  const assets: SculptOp[] = [];

  for (const op of ops) {
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (preset === "world" && op.k !== "world_road") continue;
    if (UNDERLAY_KINDS.has(op.k)) underlays.push(op);
    else if (op.k === "city_wall" || op.k === "fp_wall") walls.push(op);
    else assets.push(op);
  }

  for (const op of underlays) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId) });
  // When baking 3D ground albedo textures (groundOnly: true), skip 2D walls/trees/buildings/props because Three.js renders real 3D meshes!
  if (opts?.groundOnly) return;
  for (const op of walls) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId) });
  for (const op of assets) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId) });
}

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
    if (preset === "orbital") return 0.04;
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
  const planetMat = new THREE.MeshStandardMaterial({ color: 0x569cb4, roughness: 0.65 });
  const starMat = new THREE.MeshStandardMaterial({ color: 0xfff0b8, emissive: new THREE.Color(0xffb848), emissiveIntensity: 2.2 });
  const rugMat = new THREE.MeshStandardMaterial({ color: 0x7a3428, roughness: 0.9 });
  disposables.push(stoneMat, roadMat, dirtMat, waterMat, lavaMat, wallMat, roofMat, woodMat, leafMat, crysMat, torchMat, planetMat, starMat, rugMat);

  const addRibbon = (pts: Array<[number, number]>, width: number, height: number, mat: THREE.Material, yLift = 0.002) => {
    for (let i = 1; i < pts.length; i++) {
      const [u0, v0] = pts[i - 1];
      const [u1, v1] = pts[i];
      const x0 = (u0 - 0.5) * 2.0, z0 = (v0 - 0.5) * 1.25;
      const x1 = (u1 - 0.5) * 2.0, z1 = (v1 - 0.5) * 1.25;
      const len = Math.hypot(x1 - x0, z1 - z0);
      if (len < 0.002) continue;
      const mx = (x0 + x1) * 0.5, mz = (z0 + z1) * 0.5;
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
    const embed = -0.003; // slight foundation embed so nothing ever floats on slopes!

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

    // Real 3D meshes for World Map stamps (groves, peaks, volcanoes, citadels, ports, lighthouses, ruins)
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
        // Citadel, lighthouse, port, ruins -> real grounded 3D stone architecture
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
    } else if (op.k === "city_tower") {
      const h = 0.068 * scale;
      const t = new THREE.Mesh(unitCyl, stoneMat);
      t.position.set(wx, gy + h * 0.5 + embed, wz);
      t.scale.set(0.019 * scale, h, 0.019 * scale);
      t.castShadow = true; t.receiveShadow = true; group.add(t);
    } else if (op.k === "city_keep") {
      const h = 0.062 * scale;
      const k = new THREE.Mesh(unitBox, stoneMat);
      k.position.set(wx, gy + h * 0.5 + embed, wz);
      k.scale.set(0.064 * scale, h, 0.056 * scale);
      k.rotation.y = rotY;
      k.castShadow = true; k.receiveShadow = true; group.add(k);
    } else if (op.k === "city_gate" || op.k === "city_bridge" || op.k === "city_dock") {
      const h = op.k === "city_gate" ? 0.046 * scale : 0.012 * scale;
      const mat = op.k === "city_dock" ? woodMat : stoneMat;
      const m = new THREE.Mesh(unitBox, mat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.058 * scale, h, 0.024 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
    } else if (op.k === "city_market") {
      const h = 0.022 * scale;
      const m = new THREE.Mesh(unitBox, roofMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.040 * scale, h, 0.024 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; group.add(m);
    } else if (op.k === "city_tree") {
      // Multi-canopy 3D tree cluster with cast shadows (never a flat 2D sticker)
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
      const rw = (op.w ? op.w * 2.0 : 0.14 * scale);
      const rd = (op.h ? op.h * 1.25 : 0.10 * scale);
      const floor = new THREE.Mesh(unitBox, woodMat);
      floor.position.set(wx, gy + 0.002, wz);
      floor.scale.set(rw, 0.004, rd);
      floor.receiveShadow = true; group.add(floor);
    } else if (op.k === "fp_table") {
      const th = 0.020 * scale;
      const rad = 0.024 * scale;
      // Tabletop + grounded central pedestal so it never floats!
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
    } else if (op.k === "fp_hearth") {
      const h = 0.058 * scale;
      const hr = new THREE.Mesh(unitBox, stoneMat);
      hr.position.set(wx, gy + h * 0.5 + embed, wz);
      hr.scale.set(0.048 * scale, h, 0.034 * scale);
      hr.rotation.y = rotY;
      hr.castShadow = true; group.add(hr);
    } else if (op.k === "fp_pillar" || op.k === "cave_pillar") {
      const h = 0.056 * scale;
      const p = new THREE.Mesh(unitCyl, stoneMat);
      p.position.set(wx, gy + h * 0.5 + embed, wz);
      p.scale.set(0.012 * scale, h, 0.012 * scale);
      p.castShadow = true; group.add(p);
    } else if (op.k === "fp_rug") {
      const rg = new THREE.Mesh(unitBox, rugMat);
      rg.position.set(wx, gy + 0.002, wz);
      rg.scale.set(0.062 * scale, 0.002, 0.042 * scale);
      rg.rotation.y = rotY;
      group.add(rg);
    } else if (op.k === "fp_chest") {
      const h = 0.016 * scale;
      const ch = new THREE.Mesh(unitBox, woodMat);
      ch.position.set(wx, gy + h * 0.5 + embed, wz);
      ch.scale.set(0.024 * scale, h, 0.016 * scale);
      ch.rotation.y = rotY;
      ch.castShadow = true; group.add(ch);
    } else if (op.k === "cave_crystal") {
      const h = 0.034 * scale;
      const cr = new THREE.Mesh(unitSphere, crysMat);
      cr.position.set(wx, gy + h * 0.45 + embed, wz);
      cr.scale.set(0.014 * scale, h, 0.014 * scale);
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
    } else if (op.k === "orb_star" || op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon" || op.k === "orb_station") {
      const rad = op.k === "orb_star" ? 0.058 : op.k === "orb_ringed" ? 0.048 : op.k === "orb_moon" ? 0.016 : 0.030;
      const pl = new THREE.Mesh(op.k === "orb_station" ? unitBox : unitSphere, op.k === "orb_star" ? starMat : planetMat);
      pl.position.set(wx, gy, wz);
      pl.scale.set(rad * scale, rad * scale, rad * scale);
      group.add(pl);
    }
  }

  return { group, dispose: () => { for (const d of disposables) d.dispose(); } };
}
