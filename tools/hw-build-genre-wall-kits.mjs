#!/usr/bin/env node
/**
 * Deterministic generator for HearthWrite's 24 modular directional wall &
 * physically welded corner tower sprites across `historical`, `scifi`, and
 * `postApoc` (8 sprites per genre: 4 straight 64x64 walls + 4 welded 64x104
 * corner towers).
 *
 * Stages lossless RGBA PNGs into:
 *   frontend/scripts/wall-kit-sprites/<genre>/<slug>.png
 * and writes:
 *   frontend/scripts/wall-kit-sprites/wall_kits_manifest.json
 *
 * Usage:
 *   node tools/hw-build-genre-wall-kits.mjs [--preview /tmp/wall_kit_preview/] [--dry-run]
 */

import fs from "node:fs";
import path from "node:path";
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const REPO_ROOT = path.resolve(__dirname, "..");
const ATLAS_DIR = path.join(REPO_ROOT, "frontend/public/atlas-pixel-atlases");
const OUT_ROOT = path.join(REPO_ROOT, "frontend/scripts/wall-kit-sprites");
const MAGICK = "/usr/bin/magick";

/* ============================================================================
   Core RGBA pixel canvas primitives (crisp, deterministic, zero muddy grain)
   ============================================================================ */

const makeImg = (w, h) => ({ w, h, data: Buffer.alloc(w * h * 4) });

function getPx(img, x, y) {
  if (x < 0 || y < 0 || x >= img.w || y >= img.h) return [0, 0, 0, 0];
  const i = (y * img.w + x) * 4;
  return [img.data[i], img.data[i + 1], img.data[i + 2], img.data[i + 3]];
}

function setPx(img, x, y, r, g, b, a = 255) {
  if (x < 0 || y < 0 || x >= img.w || y >= img.h) return;
  const i = (y * img.w + x) * 4;
  img.data[i] = Math.max(0, Math.min(255, Math.round(r)));
  img.data[i + 1] = Math.max(0, Math.min(255, Math.round(g)));
  img.data[i + 2] = Math.max(0, Math.min(255, Math.round(b)));
  img.data[i + 3] = Math.max(0, Math.min(255, Math.round(a)));
}

function setCol(img, x, y, col, a = 255) {
  setPx(img, x, y, col[0], col[1], col[2], col[3] ?? a);
}

function blendPx(dst, x, y, sr, sg, sb, sa) {
  if (x < 0 || y < 0 || x >= dst.w || y >= dst.h || sa <= 0) return;
  const i = (y * dst.w + x) * 4;
  const aS = sa / 255;
  const aD = dst.data[i + 3] / 255;
  const aO = aS + aD * (1 - aS);
  if (aO <= 0) return;
  dst.data[i] = Math.round((sr * aS + dst.data[i] * aD * (1 - aS)) / aO);
  dst.data[i + 1] = Math.round((sg * aS + dst.data[i + 1] * aD * (1 - aS)) / aO);
  dst.data[i + 2] = Math.round((sb * aS + dst.data[i + 2] * aD * (1 - aS)) / aO);
  dst.data[i + 3] = Math.round(aO * 255);
}

function blendCol(dst, x, y, col, a) {
  blendPx(dst, x, y, col[0], col[1], col[2], a ?? col[3] ?? 255);
}

function shadePx(dst, x, y, amount) {
  if (x < 0 || y < 0 || x >= dst.w || y >= dst.h || amount <= 0) return;
  const i = (y * dst.w + x) * 4;
  if (dst.data[i + 3] < 20) return;
  const k = Math.max(0, Math.min(1, 1 - amount));
  dst.data[i] = Math.round(dst.data[i] * k * 0.96);
  dst.data[i + 1] = Math.round(dst.data[i + 1] * k * 0.98);
  dst.data[i + 2] = Math.round(dst.data[i + 2] * Math.min(1, k * 1.04));
}

function tintPx(dst, x, y, dr, dg, db) {
  if (x < 0 || y < 0 || x >= dst.w || y >= dst.h) return;
  const i = (y * dst.w + x) * 4;
  if (dst.data[i + 3] < 20) return;
  dst.data[i] = Math.max(0, Math.min(255, dst.data[i] + dr));
  dst.data[i + 1] = Math.max(0, Math.min(255, dst.data[i + 1] + dg));
  dst.data[i + 2] = Math.max(0, Math.min(255, dst.data[i + 2] + db));
}

function fillRect(img, x0, y0, w, h, col) {
  for (let y = y0; y < y0 + h; y++) {
    for (let x = x0; x < x0 + w; x++) setCol(img, x, y, col);
  }
}

function hline(img, x0, x1, y, col) {
  for (let x = x0; x <= x1; x++) setCol(img, x, y, col);
}

function vline(img, x, y0, y1, col) {
  for (let y = y0; y <= y1; y++) setCol(img, x, y, col);
}

function copyRect(src, sx, sy, sw, sh, dst, dx, dy, alphaOver = false) {
  for (let y = 0; y < sh; y++) {
    for (let x = 0; x < sw; x++) {
      const [r, g, b, a] = getPx(src, sx + x, sy + y);
      if (alphaOver) blendPx(dst, dx + x, dy + y, r, g, b, a);
      else setPx(dst, dx + x, dy + y, r, g, b, a);
    }
  }
}

function findOpaqueEdgeX(img, y, fromRight) {
  if (y < 0 || y >= img.h) return -1;
  if (fromRight) {
    for (let x = img.w - 1; x >= 0; x--) if (getPx(img, x, y)[3] > 20) return x;
  } else {
    for (let x = 0; x < img.w; x++) if (getPx(img, x, y)[3] > 20) return x;
  }
  return -1;
}

function hash2(x, y) {
  let n = Math.imul(x, 374761393) + Math.imul(y, 668265263);
  n = Math.imul(n ^ (n >>> 13), 1274126177);
  return (n ^ (n >>> 16)) >>> 0;
}

function mixCol(a, b, t) {
  const u = Math.max(0, Math.min(1, t));
  return [
    Math.round(a[0] + (b[0] - a[0]) * u),
    Math.round(a[1] + (b[1] - a[1]) * u),
    Math.round(a[2] + (b[2] - a[2]) * u),
    255,
  ];
}

function applyEastCastShadow(img, xStart = 55, y0 = 0, y1 = img.h - 1, tint = [12, 16, 22]) {
  const alphas = [74, 58, 42, 26, 12];
  for (let y = y0; y <= y1; y++) {
    if (getPx(img, xStart - 1, y)[3] < 20) continue;
    for (let k = 0; k < alphas.length; k++) {
      const sx = xStart + k;
      if (sx < img.w && getPx(img, sx, y)[3] === 0) {
        setPx(img, sx, y, tint[0], tint[1], tint[2], alphas[k]);
      }
    }
  }
}

function writeRgbaImage(img, outPath, extraArgs = []) {
  fs.mkdirSync(path.dirname(outPath), { recursive: true });
  execFileSync(
    MAGICK,
    ["-size", `${img.w}x${img.h}`, "-depth", "8", "rgba:-", ...extraArgs, outPath],
    { input: img.data, maxBuffer: 64 * 1024 * 1024 },
  );
}

function readAtlasRegion(atlasPath, x, y, w, h) {
  const data = execFileSync(
    MAGICK,
    [atlasPath, "-crop", `${w}x${h}+${x}+${y}`, "+repage", "-depth", "8", "rgba:-"],
    { maxBuffer: 64 * 1024 * 1024 },
  );
  if (data.length !== w * h * 4) throw new Error(`Bad RGBA size for ${w}x${h}: ${data.length}`);
  return { w, h, data };
}

/** Shared physically welded 64x104 corner compositor matching fantasy's exact tile geometry. */
function weldCornerBastion({
  corner,
  tower,
  roof,
  walls,
  tx,
  ty,
  joinYBase = 62,
  joinYCurve = 5,
  inMerlonFn,
  cleanStubSampleX,
  shadowTint = [12, 16, 22],
}) {
  const out = makeImg(64, 104);
  const isNorth = corner === "nw" || corner === "ne";
  const isWest = corner === "nw" || corner === "sw";
  const hWall = isNorth ? walls.n : walls.s;
  const vWall = isWest ? walls.w : walls.e;

  // 1. Horizontal incoming arm on inner half only (flush to x=63 for W corners, x=0 for E corners)
  const hx0 = isWest ? 32 : 0;
  const hx1 = isWest ? 63 : 31;
  for (let y = 0; y < 64; y++) {
    const inMerlon = inMerlonFn(isNorth, y);
    for (let x = hx0; x <= hx1; x++) {
      const inStub = isWest ? x <= 57 : x >= 6;
      const sampleX = inMerlon && inStub && cleanStubSampleX ? cleanStubSampleX(x) : x;
      const [r, g, b, a] = getPx(hWall, sampleX, y);
      if (a > 0) setPx(out, x, 40 + y, r, g, b, a);
    }
  }

  // 2. SW & SE: vertical incoming wall from North tucks cleanly behind the corner tower roof
  if (!isNorth) {
    for (let y = 0; y < 32; y++) {
      for (let x = 7; x <= 60; x++) blendPx(out, x, 40 + y, ...getPx(vWall, x, y));
    }
  }

  // 3. Composite tower body flush onto y=103
  copyRect(tower, 0, 0, tower.w, tower.h, out, tx, ty, true);

  // 4. Vertical contact shadow where tower welds into horizontal arm
  for (let y = 40; y < 104; y++) {
    const localEdge = findOpaqueEdgeX(tower, y - ty, isWest);
    if (localEdge < 0) continue;
    const edgeX = tx + localEdge;
    const shades = isWest ? [0.34, 0.22, 0.12, 0.06] : [0.26, 0.15, 0.07];
    const dir = isWest ? 1 : -1;
    for (let k = 0; k < shades.length; k++) shadePx(out, edgeX + dir * (k + 1), y, shades[k]);
  }

  // 5. NW & NE: weld South-going vertical wall seamlessly out of the tower's south face
  if (isNorth) {
    const joinShadow = [0.46, 0.28, 0.15, 0.07];
    for (let x = 7; x <= 60; x++) {
      const nx = (x - 31) / 23;
      const joinY = Math.round(joinYBase - joinYCurve * Math.min(1, nx * nx));
      for (let y = joinY; y < 104; y++) {
        const [r, g, b, a] = getPx(vWall, x, y - 40);
        if (a <= 0) continue;
        if (x >= 8 && x <= 54) {
          setPx(out, x, y, r, g, b, a);
          const d = y - joinY;
          if (d < joinShadow.length) shadePx(out, x, y, joinShadow[d]);
        } else {
          blendPx(out, x, y, r, g, b, a);
        }
      }
    }
    copyRect(roof, 0, 0, roof.w, roof.h, out, tx, ty, true);
  }

  // 6. Unbroken East exterior cast shadow on NE upper wall & SE tower flank
  if (!isWest) {
    const alphas = [68, 52, 36, 22, 10];
    const yEnd = isNorth ? joinYBase : 101;
    for (let y = 44; y <= yEnd; y++) {
      const localRight = findOpaqueEdgeX(tower, y - ty, true);
      if (localRight < 0) continue;
      for (let k = 0; k < alphas.length; k++) {
        const sx = tx + localRight + 1 + k;
        if (sx < 64 && getPx(out, sx, y)[3] === 0) {
          setPx(out, sx, y, shadowTint[0], shadowTint[1], shadowTint[2], alphas[k]);
        }
      }
    }
  }
  return out;
}

/* ============================================================================
   GENRE 1: HISTORICAL — Dressed Limestone & Red-Brick 18th-C. Bastion Kit
   Harmonized with `14-gate*` (warm limestone + dark slate-teal dome caps)
   and `05-clocktower` (dressed quoins + terracotta brick + slate-teal roof)
   ============================================================================ */

const HP = {
  ink: [24, 18, 20],
  stoneHi: [242, 233, 212],
  stoneLt: [224, 211, 186],
  stoneMd: [198, 182, 155],
  stoneSh: [160, 144, 120],
  stoneDp: [116, 102, 84],
  brickHi: [196, 98, 66],
  brickMd: [164, 72, 46],
  brickSh: [124, 49, 32],
  brickDp: [84, 32, 22],
  roofHi: [96, 142, 146],
  roofLt: [74, 118, 124],
  roofMd: [54, 92, 100],
  roofSh: [38, 68, 76],
  roofDp: [24, 44, 52],
  brassHi: [238, 208, 112],
  brassMd: [188, 144, 56],
  brassSh: [124, 90, 32],
  darkSlot: [28, 24, 28],
};

function paintAshlarStrip(img, x0, x1, y0, y1, courseH, blockW, palette, staggerOffset = 0, shadeRight = 0) {
  for (let y = y0; y <= y1; y++) {
    const cy = y - y0;
    const row = Math.floor(cy / courseH);
    const inRow = cy % courseH;
    const rowShift = ((row & 1) ? Math.floor(blockW / 2) : 0) + staggerOffset;
    const vGrad = (y - y0) / Math.max(1, y1 - y0);
    for (let x = x0; x <= x1; x++) {
      const bx = (x + rowShift) % blockW;
      const bId = Math.floor((x + rowShift) / blockW);
      const h = hash2(bId, row) % 5;
      let col = palette[h === 0 ? 0 : h <= 2 ? 1 : h === 3 ? 2 : 3];
      if (inRow === 0) col = mixCol(col, HP.stoneHi, 0.28);
      if (inRow === courseH - 1 || bx === blockW - 1) col = mixCol(col, palette[4], 0.72);
      else if (bx === 0) col = mixCol(col, HP.stoneHi, 0.16);
      if (vGrad > 0.65) col = mixCol(col, palette[3], (vGrad - 0.65) * 0.65);
      if (shadeRight > 0 && x > x1 - shadeRight) {
        const s = (x - (x1 - shadeRight)) / shadeRight;
        col = mixCol(col, palette[4], s * 0.45);
      }
      setCol(img, x, y, col);
    }
  }
}

function paintBrickBand(img, x0, x1, y0, y1) {
  const courseH = 4;
  const brickW = 8;
  for (let y = y0; y <= y1; y++) {
    const cy = y - y0;
    const row = Math.floor(cy / courseH);
    const inRow = cy % courseH;
    const shift = (row & 1) ? 4 : 0;
    for (let x = x0; x <= x1; x++) {
      const bx = (x + shift) % brickW;
      const bId = Math.floor((x + shift) / brickW);
      if (inRow === courseH - 1 || bx === brickW - 1) {
        setCol(img, x, y, HP.brickDp);
      } else {
        const v = hash2(bId + 11, row + 7) % 4;
        let col = v === 0 ? HP.brickHi : v <= 2 ? HP.brickMd : HP.brickSh;
        if (inRow === 0) col = mixCol(col, HP.brickHi, 0.25);
        setCol(img, x, y, col);
      }
    }
  }
}

function buildHistoricalWallSouth() {
  const out = makeImg(64, 64);
  const stonePal = [HP.stoneHi, HP.stoneLt, HP.stoneMd, HP.stoneSh, HP.stoneDp];

  // Top parapet walkway strip (y=0..9)
  hline(out, 0, 63, 0, HP.ink);
  paintAshlarStrip(out, 0, 63, 1, 9, 5, 16, stonePal);
  hline(out, 0, 63, 10, HP.stoneDp);

  // Classical balustrade parapet with 3 crisp dressed stone piers (periodic across 64px!)
  // Piers at x=4..17, 25..38, 46..59 (width 14, gaps 7..8px, seamless 4+4 wrap at x=0/63)
  const piers = [[4, 17], [25, 38], [46, 59]];
  // Recessed stone parapet rail between piers (y=13..21)
  hline(out, 0, 63, 12, HP.ink);
  hline(out, 0, 63, 13, HP.stoneHi);
  fillRect(out, 0, 14, 64, 7, HP.stoneMd);
  hline(out, 0, 63, 15, HP.stoneSh);
  // Subtle recessed dark-iron classical balusters in the embrasure notches
  for (const bx of [1, 19, 22, 40, 43, 62]) {
    vline(out, bx, 15, 20, HP.roofSh);
    vline(out, bx + 1 <= 63 ? bx + 1 : 0, 15, 20, HP.stoneDp);
  }
  for (const [px0, px1] of piers) {
    hline(out, px0, px1, 10, HP.ink);
    hline(out, px0, px1, 11, HP.stoneHi);
    fillRect(out, px0, 12, px1 - px0 + 1, 9, HP.stoneLt);
    vline(out, px0, 11, 20, HP.stoneHi);
    vline(out, px1, 11, 20, HP.stoneSh);
    // Recessed carved panel on pier front
    fillRect(out, px0 + 3, 14, px1 - px0 - 5, 5, HP.stoneMd);
    hline(out, px0 + 3, px1 - 3, 14, HP.stoneDp);
    vline(out, px0 + 3, 14, 18, HP.stoneDp);
    hline(out, px0 + 3, px1 - 3, 18, HP.stoneHi);
  }

  // Projecting classical cornice stringcourse (y=21..24) + cast shadow (y=25)
  hline(out, 0, 63, 21, HP.stoneHi);
  hline(out, 0, 63, 22, HP.stoneLt);
  hline(out, 0, 63, 23, HP.stoneSh);
  hline(out, 0, 63, 24, HP.ink);

  // Upper dressed limestone ashlar course (y=25..33)
  paintAshlarStrip(out, 0, 63, 25, 33, 5, 16, stonePal, 4);
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 25, 0.28);
    shadePx(out, x, 26, 0.14);
  }
  hline(out, 0, 63, 34, HP.stoneDp);

  // Warm 18th-c. red-brick fortification band (y=35..51) framed by dressed limestone pilasters
  paintBrickBand(out, 0, 63, 35, 51);
  for (const pilX of [8, 29, 50]) {
    fillRect(out, pilX, 34, 6, 19, HP.stoneLt);
    vline(out, pilX, 34, 52, HP.stoneHi);
    vline(out, pilX + 4, 34, 52, HP.stoneSh);
    vline(out, pilX + 5, 34, 52, HP.stoneDp);
    for (let py = 38; py <= 50; py += 4) hline(out, pilX, pilX + 4, py, HP.stoneSh);
  }
  for (let x = 0; x < 64; x++) shadePx(out, x, 35, 0.22);

  // Heavy battered dressed-limestone plinth base (y=52..62) + crisp 1px dark outline (y=63)
  hline(out, 0, 63, 52, HP.stoneHi);
  paintAshlarStrip(out, 0, 63, 53, 62, 5, 16, [HP.stoneLt, HP.stoneMd, HP.stoneSh, HP.stoneSh, HP.stoneDp], 8);
  hline(out, 0, 63, 62, HP.stoneDp);
  hline(out, 0, 63, 63, HP.ink);
  return out;
}

function buildHistoricalWallNorth() {
  const out = makeImg(64, 64);
  const stonePal = [HP.stoneHi, HP.stoneLt, HP.stoneMd, HP.stoneSh, HP.stoneDp];

  // Outward North parapet crest (y=0..11) with clean sky notches between 3 classical piers
  const piers = [[4, 17], [25, 38], [46, 59]];
  // Lower parapet wall visible inside notches (y=5..11)
  hline(out, 0, 63, 5, HP.ink);
  hline(out, 0, 63, 6, HP.stoneHi);
  fillRect(out, 0, 7, 64, 5, HP.stoneMd);
  hline(out, 0, 63, 11, HP.stoneDp);

  for (const [px0, px1] of piers) {
    hline(out, px0, px1, 0, HP.ink);
    hline(out, px0, px1, 1, HP.stoneHi);
    fillRect(out, px0, 2, px1 - px0 + 1, 9, HP.stoneLt);
    vline(out, px0, 1, 10, HP.ink);
    vline(out, px0 + 1, 1, 10, HP.stoneHi);
    vline(out, px1, 1, 10, HP.ink);
    vline(out, px1 - 1, 1, 10, HP.stoneSh);
    hline(out, px0 + 1, px1 - 1, 4, HP.stoneMd);
    hline(out, px0 + 1, px1 - 1, 11, HP.stoneDp);
  }

  // Wide sunlit cut-limestone flagstone parapet walkway (y=12..34)
  paintAshlarStrip(out, 0, 63, 12, 34, 6, 16, [HP.stoneHi, HP.stoneHi, HP.stoneLt, HP.stoneMd, HP.stoneSh], 2);
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 12, 0.22);
    shadePx(out, x, 13, 0.10);
  }

  // Coping lip (y=35..36) + inner brick/stone arcade wall face (y=37..62) + outline (y=63)
  hline(out, 0, 63, 35, HP.stoneHi);
  hline(out, 0, 63, 36, HP.stoneSh);
  hline(out, 0, 63, 37, HP.ink);
  paintBrickBand(out, 0, 63, 38, 53);
  for (const pilX of [8, 29, 50]) {
    fillRect(out, pilX, 38, 6, 16, HP.stoneLt);
    vline(out, pilX, 38, 53, HP.stoneHi);
    vline(out, pilX + 5, 38, 53, HP.stoneDp);
  }
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 38, 0.28);
    shadePx(out, x, 39, 0.14);
  }
  hline(out, 0, 63, 54, HP.stoneHi);
  paintAshlarStrip(out, 0, 63, 55, 62, 4, 16, stonePal, 6);
  hline(out, 0, 63, 63, HP.ink);
  return out;
}

function buildHistoricalVerticalWall(side) {
  const isWest = side === "w";
  const out = makeImg(64, 64);

  // Body spans x=8..54 (47px wide, identical to fantasy!)
  for (let y = 0; y < 64; y++) {
    const py = y % 16;
    const isPier = py >= 2 && py <= 11;
    const slabRow = Math.floor(y / 8);
    const inSlab = y % 8;

    // Fill center limestone flagstone walkway
    const walkX0 = isWest ? 19 : 13;
    const walkX1 = isWest ? 49 : 43;
    for (let x = walkX0; x <= walkX1; x++) {
      const shift = (slabRow & 1) ? 8 : 0;
      const sx = (x - walkX0 + shift) % 16;
      const id = hash2(Math.floor((x - walkX0 + shift) / 16), slabRow) % 4;
      let col = id === 0 ? HP.stoneHi : id <= 2 ? HP.stoneLt : HP.stoneMd;
      if (inSlab === 7 || sx === 15) col = HP.stoneSh;
      else if (inSlab === 0) col = mixCol(col, HP.stoneHi, 0.25);
      setCol(out, x, y, col);
    }

    // Outer parapet (x=9..18 on West, x=44..53 on East) with periodic stone coping piers + red-brick curb
    const pX0 = isWest ? 9 : 44;
    const pX1 = isWest ? 18 : 53;
    for (let x = pX0; x <= pX1; x++) {
      const rel = x - pX0;
      if (isPier) {
        let col = rel <= 2 ? HP.stoneHi : rel <= 6 ? HP.stoneLt : HP.stoneMd;
        if (py === 2) col = HP.stoneHi;
        if (py === 11) col = HP.stoneDp;
        if (py === 3 && rel >= 3 && rel <= 6) col = HP.stoneMd;
        setCol(out, x, y, col);
      } else {
        const col = rel <= 3 ? HP.stoneMd : rel <= 6 ? HP.roofSh : HP.stoneSh;
        setCol(out, x, y, col);
      }
    }

    // Inner curb & shaded red-brick flank (x=50..53 on West, x=9..12 on East)
    const fX0 = isWest ? 50 : 9;
    const fX1 = isWest ? 53 : 12;
    for (let x = fX0; x <= fX1; x++) {
      const rel = x - fX0;
      let col = (y % 4 === 3) ? HP.brickDp : rel === 0 ? HP.stoneHi : rel === 1 ? HP.brickHi : HP.brickMd;
      setCol(out, x, y, col);
    }

    // Crisp 1px outlines, West highlight, 3D East flank shading, baked East cast shadow
    setCol(out, 8, y, HP.ink);
    setCol(out, 54, y, HP.ink);
    tintPx(out, 9, y, 12, 10, 8);
    shadePx(out, 50, y, 0.14);
    shadePx(out, 51, y, 0.22);
    shadePx(out, 52, y, 0.30);
    shadePx(out, 53, y, 0.38);
    if (y % 8 === 0) for (let x = 50; x <= 53; x++) shadePx(out, x, y, 0.22);
    setPx(out, 7, y, 14, 18, 22, 32);
  }
  applyEastCastShadow(out, 55, 0, 63);
  return out;
}

function buildHistoricalTower() {
  // 51x98 dressed-stone & red-brick bastion pavilion with pitched slate-teal hip roof + brass finial
  // Placed at tx=6, ty=6 -> spans x=8..54 (with cornice eaves x=6..56), base flush at y=103!
  const t = makeImg(51, 98);
  const stonePal = [HP.stoneHi, HP.stoneLt, HP.stoneMd, HP.stoneSh, HP.stoneDp];

  // Lower bastion tower drum (y=41..97, x=2..48 -> global x=8..54)
  // Upper dressed limestone entablature (y=41..47)
  hline(t, 2, 48, 41, HP.ink);
  paintAshlarStrip(t, 3, 47, 42, 47, 3, 12, stonePal, 0, 8);
  hline(t, 2, 48, 48, HP.stoneDp);

  // Red-brick bastion body (y=49..84) with dressed limestone corner quoins
  paintBrickBand(t, 3, 47, 49, 84);
  for (let y = 49; y <= 84; y++) {
    const qRow = Math.floor((y - 49) / 5);
    const qW = (qRow & 1) ? 7 : 5;
    const isJoint = (y - 49) % 5 === 4;
    // Left sunlit quoins
    for (let x = 3; x < 3 + qW; x++) {
      setCol(t, x, y, isJoint ? HP.stoneDp : x === 3 ? HP.stoneHi : HP.stoneLt);
    }
    // Right shaded quoins
    for (let x = 48 - qW; x <= 47; x++) {
      setCol(t, x, y, isJoint ? HP.stoneDp : x >= 46 ? HP.stoneSh : HP.stoneMd);
    }
  }

  // Classical arched casemate window/embrasure centered at x=25, y=56..71
  fillRect(t, 20, 55, 11, 18, HP.stoneLt);
  hline(t, 21, 29, 54, HP.stoneHi);
  hline(t, 20, 30, 72, HP.stoneSh);
  fillRect(t, 22, 57, 7, 13, HP.darkSlot);
  hline(t, 23, 27, 56, HP.darkSlot);
  // Warm interior lantern glint inside bastion slit
  fillRect(t, 24, 62, 3, 5, [222, 182, 92]);
  setCol(t, 25, 63, [252, 236, 152]);
  // Keystone
  fillRect(t, 24, 54, 3, 2, HP.stoneHi);

  // Heavy battered limestone plinth (y=85..96) + outline (y=97)
  hline(t, 2, 48, 85, HP.stoneHi);
  paintAshlarStrip(t, 3, 47, 86, 96, 5, 11, [HP.stoneLt, HP.stoneMd, HP.stoneSh, HP.stoneSh, HP.stoneDp], 2, 8);
  hline(t, 2, 48, 97, HP.ink);
  vline(t, 2, 41, 97, HP.ink);
  vline(t, 48, 41, 97, HP.ink);
  // Subtle right-side cylindrical/bastion shading
  for (let y = 42; y <= 96; y++) {
    shadePx(t, 44, y, 0.12);
    shadePx(t, 45, y, 0.20);
    shadePx(t, 46, y, 0.28);
    shadePx(t, 47, y, 0.36);
  }

  // Projecting stone eaves & dentil cornice (y=36..41, x=1..49)
  hline(t, 1, 49, 36, HP.ink);
  hline(t, 1, 49, 37, HP.stoneHi);
  hline(t, 1, 49, 38, HP.stoneLt);
  for (let x = 2; x <= 48; x++) {
    setCol(t, x, 39, x % 3 === 0 ? HP.stoneDp : HP.stoneMd);
    setCol(t, x, 40, x % 3 === 0 ? HP.stoneDp : HP.stoneSh);
  }
  setCol(t, 1, 37, HP.ink); setCol(t, 1, 38, HP.ink); setCol(t, 1, 39, HP.ink); setCol(t, 1, 40, HP.ink);
  setCol(t, 49, 37, HP.ink); setCol(t, 49, 38, HP.ink); setCol(t, 49, 39, HP.ink); setCol(t, 49, 40, HP.ink);

  // Pitched 4-facet slate-teal hip roof (y=8..36) + ornate brass finial (y=1..8)
  const apexY = 8;
  const eaveY = 36;
  const cx = 25;
  for (let y = apexY; y <= eaveY; y++) {
    const frac = (y - apexY) / (eaveY - apexY);
    const halfW = Math.round(3 + frac * 22);
    const x0 = cx - halfW;
    const x1 = cx + halfW;
    const ridgeW = Math.max(1, Math.round(halfW * 0.45));
    const shingleRow = (y - apexY) % 4;
    for (let x = x0; x <= x1; x++) {
      if (x === x0 || x === x1 || y === apexY || y === eaveY) {
        setCol(t, x, y, HP.ink);
        continue;
      }
      const dx = x - cx;
      let col;
      if (dx < -ridgeW) col = HP.roofHi;       // sunlit West facet
      else if (dx <= ridgeW) col = HP.roofMd;  // front South facet
      else col = HP.roofSh;                    // shaded East facet

      // Shingled tile scallops
      const tileOff = ((Math.floor((y - apexY) / 4) & 1) ? 2 : 0);
      if (shingleRow === 3) col = mixCol(col, HP.roofDp, 0.55);
      else if (shingleRow === 0) col = mixCol(col, HP.roofHi, 0.18);
      else if ((x + tileOff) % 5 === 0) col = mixCol(col, HP.roofDp, 0.35);

      // Hip ridge highlight lines
      if (Math.abs(dx + ridgeW) <= 0.5) col = mixCol(col, HP.roofHi, 0.45);
      if (Math.abs(dx - ridgeW) <= 0.5) col = mixCol(col, HP.roofDp, 0.45);
      setCol(t, x, y, col);
    }
  }

  // Brass spire finial (y=1..8)
  setCol(t, cx, 1, HP.ink);
  setCol(t, cx, 2, HP.brassHi);
  setCol(t, cx, 3, HP.brassHi);
  fillRect(t, cx - 1, 4, 3, 2, HP.brassMd);
  setCol(t, cx - 1, 4, HP.brassHi);
  setCol(t, cx + 1, 5, HP.brassSh);
  fillRect(t, cx - 2, 6, 5, 2, HP.brassMd);
  setCol(t, cx - 2, 6, HP.ink);
  setCol(t, cx + 2, 6, HP.ink);
  setCol(t, cx - 1, 6, HP.brassHi);
  setCol(t, cx + 1, 7, HP.brassSh);

  // Extract roof overlay (y=0..41) for NW/NE corner welding
  const roof = makeImg(t.w, 42);
  copyRect(t, 0, 0, t.w, 42, roof, 0, 0);
  return { tower: t, roof };
}

function buildHistoricalKit() {
  const walls = {
    n: buildHistoricalWallNorth(),
    s: buildHistoricalWallSouth(),
    w: buildHistoricalVerticalWall("w"),
    e: buildHistoricalVerticalWall("e"),
  };
  const { tower, roof } = buildHistoricalTower();
  const inMerlonFn = (isNorth, y) => (isNorth ? y <= 11 : y >= 10 && y <= 21);
  const cleanStubSampleX = (x) => 20 + (x % 4);
  return [
    { slug: "h15-bastion-wall-n", img: walls.n, anchorX: 0.5, anchorY: 0.5 },
    { slug: "h15-bastion-wall-s", img: walls.s, anchorX: 0.5, anchorY: 0.5 },
    { slug: "h15-bastion-wall-w", img: walls.w, anchorX: 0.5, anchorY: 0.5 },
    { slug: "h15-bastion-wall-e", img: walls.e, anchorX: 0.5, anchorY: 0.5 },
    ...["nw", "ne", "sw", "se"].map((c) => ({
      slug: `h15-bastion-corner-${c}`,
      img: weldCornerBastion({ corner: c, tower, roof, walls, tx: 6, ty: 6, joinYBase: 48, joinYCurve: 1, inMerlonFn, cleanStubSampleX }),
      anchorX: 0.5,
      anchorY: 1.0,
    })),
  ];
}

/* ============================================================================
   GENRE 2: SCIFI — Armored Titanium Bulkhead + Glowing Cyan Energy Shield Kit
   Harmonized with `13-airlock-gate*` (dark slate-teal deck + light titanium
   hull + amber LED plaques) & `s45-energy-wall-h` / `s47-energy-pylon` (cyan!)
   ============================================================================ */

const SP = {
  ink: [12, 22, 30],
  deckHi: [96, 132, 148],
  deckLt: [70, 102, 118],
  deckMd: [50, 78, 92],
  deckSh: [34, 56, 68],
  deckDp: [20, 36, 46],
  hullHi: [188, 208, 218],
  hullLt: [152, 178, 190],
  hullMd: [118, 146, 160],
  hullSh: [82, 108, 122],
  hullDp: [48, 68, 80],
  cyanCore: [224, 255, 255],
  cyanHi: [112, 248, 255],
  cyanMd: [38, 216, 238],
  cyanSh: [14, 148, 178],
  cyanDp: [10, 88, 114],
  amberHi: [252, 218, 84],
  amberMd: [218, 152, 34],
};

function paintSciFiDeck(img, x0, x1, y0, y1, tileW = 16, tileH = 8) {
  for (let y = y0; y <= y1; y++) {
    const ty = (y - y0) % tileH;
    for (let x = x0; x <= x1; x++) {
      const tx = (x - x0) % tileW;
      let col = SP.deckMd;
      if (ty === 0) col = SP.deckHi;
      else if (ty === tileH - 1 || tx === tileW - 1) col = SP.deckDp;
      else if (tx === 0) col = SP.deckLt;
      else if (ty >= 2 && ty <= tileH - 3 && tx >= 2 && tx <= tileW - 3) col = SP.deckLt;
      setCol(img, x, y, col);
    }
  }
}

function paintSciFiHull(img, x0, x1, y0, y1, panelW = 16) {
  for (let y = y0; y <= y1; y++) {
    const vFrac = (y - y0) / Math.max(1, y1 - y0);
    for (let x = x0; x <= x1; x++) {
      const px = x % panelW;
      let col = vFrac < 0.2 ? SP.hullHi : vFrac < 0.55 ? SP.hullLt : vFrac < 0.85 ? SP.hullMd : SP.hullSh;
      if (px === 0) col = mixCol(col, SP.hullHi, 0.35);
      if (px === panelW - 1) col = SP.hullDp;
      if (px === panelW - 2) col = mixCol(col, SP.hullSh, 0.45);
      // Recessed diagonal/horizontal panel seam
      if (y === y0 + Math.floor((y1 - y0) * 0.52) && px >= 2 && px <= panelW - 3) col = SP.hullDp;
      if (y === y0 + Math.floor((y1 - y0) * 0.52) + 1 && px >= 2 && px <= panelW - 3) col = SP.hullHi;
      setCol(img, x, y, col);
    }
  }
}

function buildSciFiWallSouth() {
  const out = makeImg(64, 64);

  // Top armored dark-slate deck strip (y=0..8)
  hline(out, 0, 63, 0, SP.ink);
  paintSciFiDeck(out, 0, 63, 1, 8, 16, 8);

  // Glowing cyan hard-light energy shield band (y=9..18) between 3 armored stanchions
  hline(out, 0, 63, 9, SP.cyanDp);
  hline(out, 0, 63, 10, SP.cyanMd);
  hline(out, 0, 63, 11, SP.cyanHi);
  hline(out, 0, 63, 12, SP.cyanCore);
  hline(out, 0, 63, 13, SP.cyanHi);
  hline(out, 0, 63, 14, SP.cyanMd);
  hline(out, 0, 63, 15, SP.cyanHi);
  hline(out, 0, 63, 16, SP.cyanMd);
  hline(out, 0, 63, 17, SP.cyanSh);
  // Subtle periodic shimmer dashes inside shield
  for (let x = 0; x < 64; x++) {
    if ((x % 8) < 3) setCol(out, x, 13, SP.cyanCore);
    if (((x + 4) % 8) < 2) setCol(out, x, 15, SP.cyanCore);
  }

  // 3 sleek titanium stanchion ribs locking the shield band (x=8..13, 29..34, 50..55)
  for (const sx of [8, 29, 50]) {
    fillRect(out, sx, 8, 6, 13, SP.deckSh);
    hline(out, sx, sx + 5, 8, SP.ink);
    hline(out, sx + 1, sx + 4, 9, SP.hullHi);
    vline(out, sx, 9, 20, SP.ink);
    vline(out, sx + 5, 9, 20, SP.ink);
    vline(out, sx + 1, 10, 19, SP.hullLt);
    vline(out, sx + 2, 10, 19, SP.hullMd);
    vline(out, sx + 3, 10, 19, SP.deckLt);
    vline(out, sx + 4, 10, 19, SP.deckDp);
    // Emitter glow node on stanchion front
    setCol(out, sx + 2, 12, SP.cyanCore);
    setCol(out, sx + 3, 12, SP.cyanHi);
    setCol(out, sx + 2, 16, SP.amberHi);
    setCol(out, sx + 3, 16, SP.amberMd);
  }

  // Emitter rail & upper armor bevel (y=18..24)
  hline(out, 0, 63, 18, SP.ink);
  hline(out, 0, 63, 19, SP.deckHi);
  fillRect(out, 0, 20, 64, 4, SP.deckMd);
  hline(out, 0, 63, 23, SP.deckDp);
  hline(out, 0, 63, 24, SP.ink);

  // Sloped armored titanium bulkhead face (y=25..56) with recessed armor seams & cyan conduit
  paintSciFiHull(out, 0, 63, 25, 56, 16);
  // Subtle cyan power conduit line along mid-bulkhead (y=40..41)
  hline(out, 0, 63, 40, SP.cyanDp);
  hline(out, 0, 63, 41, SP.cyanHi);
  // Reinforced stanchion buttresses down bulkhead
  for (const sx of [8, 29, 50]) {
    fillRect(out, sx, 24, 6, 33, SP.deckMd);
    vline(out, sx, 25, 56, SP.deckDp);
    vline(out, sx + 1, 25, 56, SP.hullLt);
    vline(out, sx + 2, 25, 56, SP.hullMd);
    vline(out, sx + 4, 25, 56, SP.deckSh);
    vline(out, sx + 5, 25, 56, SP.deckDp);
    // Amber caution strip at buttress mid
    hline(out, sx + 1, sx + 4, 40, SP.amberHi);
    hline(out, sx + 1, sx + 4, 41, SP.amberMd);
  }

  // Armored dark-slate base skirt (y=57..62) + crisp 1px dark outline (y=63)
  hline(out, 0, 63, 57, SP.hullDp);
  fillRect(out, 0, 58, 64, 5, SP.deckSh);
  hline(out, 0, 63, 58, SP.deckLt);
  for (let x = 0; x < 64; x += 8) vline(out, x, 58, 62, SP.deckDp);
  hline(out, 0, 63, 62, SP.deckDp);
  hline(out, 0, 63, 63, SP.ink);
  return out;
}

function buildSciFiWallNorth() {
  const out = makeImg(64, 64);

  // Outward North glowing cyan hard-light shield crest (y=2..10) + taller titanium stanchions (y=0..11)
  for (let x = 0; x < 64; x++) {
    setPx(out, x, 2, ...SP.cyanSh, 180);
    setPx(out, x, 3, ...SP.cyanMd, 235);
    setCol(out, x, 4, SP.cyanHi);
    setCol(out, x, 5, (x % 8) < 3 ? SP.cyanCore : SP.cyanHi);
    setCol(out, x, 6, SP.cyanCore);
    setCol(out, x, 7, SP.cyanHi);
    setCol(out, x, 8, SP.cyanMd);
    setCol(out, x, 9, SP.cyanSh);
    setCol(out, x, 10, SP.deckDp);
  }
  for (const sx of [8, 29, 50]) {
    hline(out, sx, sx + 5, 0, SP.ink);
    fillRect(out, sx, 1, 6, 10, SP.deckMd);
    vline(out, sx, 1, 10, SP.ink);
    vline(out, sx + 5, 1, 10, SP.ink);
    hline(out, sx + 1, sx + 4, 1, SP.hullHi);
    vline(out, sx + 1, 2, 9, SP.hullLt);
    setCol(out, sx + 2, 4, SP.cyanCore);
    setCol(out, sx + 3, 4, SP.cyanHi);
  }

  // Wide armored slate-teal catwalk deck (y=11..35) matching 13-airlock-gate roof!
  hline(out, 0, 63, 11, SP.ink);
  paintSciFiDeck(out, 0, 63, 12, 34, 16, 8);
  // Subtle cyan walkway guide strip along deck center (y=23)
  for (let x = 0; x < 64; x++) {
    setCol(out, x, 23, (x % 16) >= 3 && (x % 16) <= 12 ? SP.cyanMd : SP.deckDp);
  }

  // Beveled inner bulkhead lip (y=35..37) + inner titanium bulkhead face (y=38..62) + outline (y=63)
  hline(out, 0, 63, 35, SP.hullHi);
  hline(out, 0, 63, 36, SP.hullMd);
  hline(out, 0, 63, 37, SP.ink);
  paintSciFiHull(out, 0, 63, 38, 57, 16);
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 38, 0.28);
    shadePx(out, x, 39, 0.14);
  }
  for (const sx of [8, 29, 50]) {
    fillRect(out, sx, 38, 6, 20, SP.deckMd);
    vline(out, sx, 38, 57, SP.deckDp);
    vline(out, sx + 1, 38, 57, SP.hullLt);
    vline(out, sx + 5, 38, 57, SP.deckDp);
  }
  fillRect(out, 0, 58, 64, 5, SP.deckSh);
  hline(out, 0, 63, 58, SP.deckLt);
  hline(out, 0, 63, 63, SP.ink);
  return out;
}

function buildSciFiVerticalWall(side) {
  const isWest = side === "w";
  const out = makeImg(64, 64);

  // Armored deck center (x=8..54, 47px wide)
  const deckX0 = isWest ? 19 : 13;
  const deckX1 = isWest ? 49 : 43;
  paintSciFiDeck(out, deckX0, deckX1, 0, 63, 15, 16);

  for (let y = 0; y < 64; y++) {
    const py = y % 16;
    const isStanchion = py >= 5 && py <= 9;

    // Outer glowing cyan energy rail + periodic armored stanchions
    const rX0 = isWest ? 9 : 44;
    const rX1 = isWest ? 18 : 53;
    for (let x = rX0; x <= rX1; x++) {
      const rel = x - rX0;
      if (isStanchion) {
        let col = rel <= 2 ? SP.hullHi : rel <= 6 ? SP.hullMd : SP.deckSh;
        if (py === 5 || py === 9) col = SP.ink;
        else if (rel === 4 || rel === 5) col = SP.cyanCore;
        setCol(out, x, y, col);
      } else {
        let col;
        if (rel === 0 || rel === 9) col = SP.deckDp;
        else if (rel === 1 || rel === 8) col = SP.deckLt;
        else if (rel === 2 || rel === 7) col = SP.cyanSh;
        else if (rel === 3 || rel === 6) col = SP.cyanHi;
        else col = SP.cyanCore;
        setCol(out, x, y, col);
      }
    }

    // Inner titanium armored curb flank
    const fX0 = isWest ? 50 : 9;
    const fX1 = isWest ? 53 : 12;
    for (let x = fX0; x <= fX1; x++) {
      const rel = x - fX0;
      let col = rel === 0 ? SP.hullHi : rel === 1 ? SP.hullLt : rel === 2 ? SP.hullMd : SP.deckSh;
      if (y % 16 === 0) col = SP.deckDp;
      setCol(out, x, y, col);
    }

    setCol(out, 8, y, SP.ink);
    setCol(out, 54, y, SP.ink);
    tintPx(out, 9, y, 8, 12, 14);
    shadePx(out, 50, y, 0.14);
    shadePx(out, 51, y, 0.22);
    shadePx(out, 52, y, 0.30);
    shadePx(out, 53, y, 0.38);
    setPx(out, 7, y, 10, 18, 24, 34);
  }
  applyEastCastShadow(out, 55, 0, 63, [8, 16, 24]);
  return out;
}

function buildSciFiTower() {
  // 51x98 armored hexagonal shield-emitter pylon tower (tx=6, ty=6 -> x=8..54, base flush y=103)
  const t = makeImg(51, 98);
  const cx = 25;

  // Armored hexagonal lower hull (y=36..97)
  for (let y = 36; y <= 97; y++) {
    // Slight tapered armored footing at bottom, chamfered hex shoulders
    const x0 = y < 40 ? 2 + (40 - y) : 2;
    const x1 = y < 40 ? 48 - (40 - y) : 48;
    for (let x = x0; x <= x1; x++) {
      if (x === x0 || x === x1 || y === 36 || y === 97) {
        setCol(t, x, y, SP.ink);
        continue;
      }
      // 3-facet beveled titanium hex armor: left lit, center mid, right shaded
      let col;
      if (x < 14) col = SP.hullHi;
      else if (x <= 36) col = SP.hullLt;
      else col = SP.hullSh;

      // Dark-slate horizontal armor bands & base footing
      if (y >= 90) col = x < 14 ? SP.deckLt : x <= 36 ? SP.deckMd : SP.deckSh;
      else if (y === 46 || y === 47 || y === 68 || y === 69) col = SP.deckDp;
      else if (y === 48 || y === 70) col = mixCol(col, SP.hullHi, 0.35);

      // Vertical facet bevel ribs at x=14 and x=36
      if (x === 14) col = SP.hullHi;
      if (x === 13 || x === 37) col = SP.deckDp;
      if (x === 36) col = SP.hullMd;
      setCol(t, x, y, col);
    }
  }

  // Central recessed glowing cyan power conduit + amber status plaque on front armor
  fillRect(t, 21, 49, 9, 40, SP.deckDp);
  fillRect(t, 23, 50, 5, 38, SP.cyanSh);
  fillRect(t, 24, 50, 3, 38, SP.cyanHi);
  vline(t, 25, 51, 86, SP.cyanCore);
  // Horizontal armored clamp bars across conduit
  for (const cy of [58, 72, 83]) {
    fillRect(t, 20, cy, 11, 3, SP.deckMd);
    hline(t, 20, 30, cy, SP.hullHi);
    hline(t, 20, 30, cy + 2, SP.ink);
  }
  // Glowing amber diagnostic bar on upper armor face (matching 13-airlock-gate yellow plaques!)
  fillRect(t, 18, 41, 15, 4, SP.ink);
  fillRect(t, 19, 42, 13, 2, SP.amberHi);
  hline(t, 19, 31, 43, SP.amberMd);

  // Upper dark-slate armored emitter collar (y=28..37)
  for (let y = 28; y <= 37; y++) {
    const hw = y <= 30 ? 19 + (y - 28) : 22;
    const x0 = cx - hw, x1 = cx + hw;
    for (let x = x0; x <= x1; x++) {
      if (x === x0 || x === x1 || y === 28 || y === 37) {
        setCol(t, x, y, SP.ink);
      } else if (y === 29) {
        setCol(t, x, y, SP.hullHi);
      } else if (y === 32 || y === 33) {
        setCol(t, x, y, x > cx - 16 && x < cx + 16 ? SP.cyanHi : SP.deckDp);
      } else {
        setCol(t, x, y, x < cx - 8 ? SP.deckLt : x < cx + 8 ? SP.deckMd : SP.deckSh);
      }
    }
  }

  // Glowing cyan hard-light prism core + 3 cantilevered energy emitter rings (y=9..28)
  for (let y = 10; y <= 28; y++) {
    const coreHW = 7;
    for (let x = cx - coreHW; x <= cx + coreHW; x++) {
      const d = Math.abs(x - cx);
      if (d === coreHW) setCol(t, x, y, SP.cyanDp);
      else if (d >= 5) setCol(t, x, y, SP.cyanMd);
      else if (d >= 2) setCol(t, x, y, SP.cyanHi);
      else setCol(t, x, y, SP.cyanCore);
    }
  }
  // 3 glowing horizontal cyan energy rings around core (echoing s47-energy-pylon!)
  for (const [ry, rw] of [[14, 15], [19, 17], [24, 19]]) {
    for (let x = cx - rw; x <= cx + rw; x++) {
      const edge = Math.abs(x - cx) >= rw - 1;
      setCol(t, x, ry - 1, edge ? SP.cyanDp : SP.cyanMd);
      setCol(t, x, ry, edge ? SP.cyanSh : SP.cyanCore);
      setCol(t, x, ry + 1, edge ? SP.cyanDp : SP.cyanHi);
    }
  }

  // 2 side armored emitter prongs framing the cyan core
  for (const sx of [cx - 18, cx + 14]) {
    fillRect(t, sx, 11, 5, 18, SP.deckMd);
    vline(t, sx, 11, 28, SP.ink);
    vline(t, sx + 4, 11, 28, SP.ink);
    hline(t, sx, sx + 4, 11, SP.ink);
    vline(t, sx + 1, 12, 27, SP.hullHi);
    vline(t, sx + 2, 12, 27, SP.hullMd);
    vline(t, sx + 3, 12, 27, SP.deckSh);
  }

  // Sleek beveled titanium apex cap + cyan emitter beacon (y=2..11)
  for (let y = 5; y <= 11; y++) {
    const hw = Math.round(6 + (y - 5) * 1.6);
    for (let x = cx - hw; x <= cx + hw; x++) {
      if (x === cx - hw || x === cx + hw || y === 5 || y === 11) setCol(t, x, y, SP.ink);
      else setCol(t, x, y, x < cx - 3 ? SP.hullHi : x <= cx + 3 ? SP.deckLt : SP.deckSh);
    }
  }
  // Glowing cyan apex dome beacon (y=1..5)
  hline(t, cx - 2, cx + 2, 1, SP.cyanDp);
  hline(t, cx - 3, cx + 3, 2, SP.cyanMd);
  hline(t, cx - 3, cx + 3, 3, SP.cyanHi);
  hline(t, cx - 2, cx + 2, 3, SP.cyanCore);
  hline(t, cx - 3, cx + 3, 4, SP.cyanMd);

  const roof = makeImg(t.w, 38);
  copyRect(t, 0, 0, t.w, 38, roof, 0, 0);
  return { tower: t, roof };
}

function buildSciFiKit() {
  const walls = {
    n: buildSciFiWallNorth(),
    s: buildSciFiWallSouth(),
    w: buildSciFiVerticalWall("w"),
    e: buildSciFiVerticalWall("e"),
  };
  const { tower, roof } = buildSciFiTower();
  const inMerlonFn = (isNorth, y) => (isNorth ? y <= 10 : y >= 8 && y <= 18);
  const cleanStubSampleX = (x) => 16 + (x % 8);
  return [
    { slug: "s15-energy-wall-n", img: walls.n, anchorX: 0.5, anchorY: 0.5 },
    { slug: "s15-energy-wall-s", img: walls.s, anchorX: 0.5, anchorY: 0.5 },
    { slug: "s15-energy-wall-w", img: walls.w, anchorX: 0.5, anchorY: 0.5 },
    { slug: "s15-energy-wall-e", img: walls.e, anchorX: 0.5, anchorY: 0.5 },
    ...["nw", "ne", "sw", "se"].map((c) => ({
      slug: `s15-energy-corner-${c}`,
      img: weldCornerBastion({
        corner: c, tower, roof, walls, tx: 6, ty: 6, joinYBase: 54, joinYCurve: 3,
        inMerlonFn, cleanStubSampleX, shadowTint: [8, 16, 24],
      }),
      anchorX: 0.5,
      anchorY: 1.0,
    })),
  ];
}

/* ============================================================================
   GENRE 3: POST-APOC — Corrugated Scrap Steel & Barbed-Wire Palisade Kit
   Harmonized with `p93-barbed-gatehouse*` & `06-watchtower` — 100% transparent
   ground (ZERO cobblestone slab!)
   ============================================================================ */

const PP = {
  ink: [26, 18, 16],
  tinHi: [242, 174, 108],
  tinMd: [208, 128, 70],
  tinSh: [158, 86, 44],
  tinDp: [106, 52, 26],
  rustHi: [168, 76, 62],
  rustMd: [132, 54, 45],
  rustSh: [92, 34, 30],
  rustDp: [58, 22, 20],
  steelHi: [148, 158, 166],
  steelMd: [104, 114, 124],
  steelSh: [66, 74, 82],
  steelDp: [40, 46, 54],
  woodHi: [184, 136, 90],
  woodMd: [142, 98, 62],
  woodSh: [96, 62, 38],
  woodDp: [62, 38, 22],
  sandHi: [228, 208, 166],
  sandMd: [190, 165, 122],
  sandSh: [136, 112, 78],
  wireHi: [212, 220, 226],
  wireMd: [138, 148, 158],
  wireSh: [58, 66, 74],
  lampHi: [252, 232, 102],
  lampMd: [214, 162, 44],
};

function paintCorrugatedScrap(img, x0, x1, y0, y1, panels) {
  for (const p of panels) {
    const px0 = Math.max(x0, p.x0), px1 = Math.min(x1, p.x1);
    const py0 = Math.max(y0, p.y0), py1 = Math.min(y1, p.y1);
    const pal = p.pal; // [hi, md, sh, dp]
    for (let y = py0; y <= py1; y++) {
      for (let x = px0; x <= px1; x++) {
        // Crisp 3px vertical corrugation ribs (readable material cluster, zero noise!)
        const rib = (x - p.x0) % 3;
        let col = rib === 0 ? pal[0] : rib === 1 ? pal[1] : pal[2];
        if (y === py0) col = mixCol(col, pal[0], 0.35);
        if (y === py1 || x === px1) col = pal[3];
        if (x === px0) col = mixCol(col, pal[0], 0.25);
        setCol(img, x, y, col);
      }
    }
    // Corner rivets on each scrap sheet
    if (px1 - px0 >= 6 && py1 - py0 >= 6) {
      for (const [rx, ry] of [[px0 + 2, py0 + 2], [px1 - 2, py0 + 2], [px0 + 2, py1 - 2], [px1 - 2, py1 - 2]]) {
        setCol(img, rx, ry, PP.steelHi);
        setCol(img, rx, ry + 1, PP.ink);
      }
    }
  }
}

function drawBarbedWireStrip(img, x0, x1, yTop, yBot) {
  const cy = (yTop + yBot) * 0.5;
  const amp = (yBot - yTop) * 0.42;
  // Two intertwined sinusoidal barbed-wire coils with clean 1px steel & barb ticks
  for (let x = x0; x <= x1; x++) {
    const t1 = (x / 16) * Math.PI * 2;
    const t2 = ((x + 8) / 16) * Math.PI * 2;
    const y1 = Math.round(cy + Math.sin(t1) * amp);
    const y2 = Math.round(cy + Math.cos(t2) * amp);
    setCol(img, x, y1, PP.wireSh);
    setCol(img, x, y1 - 1, PP.wireHi);
    setCol(img, x, y2, PP.wireMd);
    if (x % 8 === 2) {
      setCol(img, x, y1 - 2, PP.wireHi);
      setCol(img, x + 1 <= x1 ? x + 1 : x0, y1 + 1, PP.wireSh);
    }
  }
}

function drawTimberPlanks(img, x0, x1, y0, y1, horizontal = true) {
  if (horizontal) {
    for (let y = y0; y <= y1; y++) {
      const py = (y - y0) % 4;
      const row = Math.floor((y - y0) / 4);
      const shift = (row & 1) ? 10 : 0;
      for (let x = x0; x <= x1; x++) {
        const seg = (x + shift) % 21;
        let col = py === 0 ? PP.woodHi : py === 3 ? PP.woodDp : (row % 3 === 0 ? PP.woodMd : mixCol(PP.woodMd, PP.woodSh, 0.35));
        if (seg === 0) col = PP.woodDp;
        setCol(img, x, y, col);
      }
    }
  } else {
    for (let y = y0; y <= y1; y++) {
      const row = Math.floor(y / 16);
      const inRow = y % 16;
      for (let x = x0; x <= x1; x++) {
        const px = (x - x0) % 4;
        let col = px === 0 ? PP.woodHi : px === 3 ? PP.woodDp : PP.woodMd;
        if (inRow === 15) col = PP.woodDp;
        else if (inRow === 0) col = mixCol(col, PP.woodHi, 0.25);
        if ((row + Math.floor((x - x0) / 4)) % 3 === 0 && px === 2) col = PP.woodSh;
        setCol(img, x, y, col);
      }
    }
  }
}

function drawSandbagRow(img, x0, x1, y0, rows = 2) {
  const bagW = 10;
  const bagH = 4;
  for (let r = 0; r < rows; r++) {
    const ry = y0 + r * bagH;
    const shift = (r & 1) ? 5 : 0;
    for (let x = x0; x <= x1; x++) {
      const bx = (x - x0 + shift) % bagW;
      for (let dy = 0; dy < bagH; dy++) {
        const y = ry + dy;
        const corner = (bx === 0 || bx === bagW - 1) && (dy === 0 || dy === bagH - 1);
        if (corner || bx === bagW - 1 || dy === bagH - 1) {
          setCol(img, x, y, PP.ink);
        } else if (dy === 0) {
          setCol(img, x, y, PP.sandHi);
        } else if (dy === 1) {
          setCol(img, x, y, bx <= 2 ? PP.sandHi : PP.sandMd);
        } else {
          setCol(img, x, y, PP.sandSh);
        }
      }
    }
  }
}

function buildPostApocWallSouth() {
  const out = makeImg(64, 64);

  // Back timber catwalk planks (y=2..9)
  hline(out, 0, 63, 2, PP.ink);
  drawTimberPlanks(out, 0, 63, 3, 9, true);
  hline(out, 0, 63, 10, PP.woodDp);

  // Coiled silver-grey barbed wire strung across steel I-beam post tops (y=10..19)
  fillRect(out, 0, 11, 64, 8, PP.woodDp); // subtle dark wood backing behind wire so wire pops crisply
  drawBarbedWireStrip(out, 0, 63, 11, 18);

  // Heavy horizontal cross-braced steel girder beam (y=19..24)
  hline(out, 0, 63, 19, PP.ink);
  hline(out, 0, 63, 20, PP.steelHi);
  fillRect(out, 0, 21, 64, 3, PP.steelSh);
  hline(out, 0, 63, 24, PP.ink);
  for (let x = 2; x < 64; x += 6) setCol(out, x, 22, PP.steelHi); // rivets

  // Patchwork riveted corrugated scrap-iron & red-rust steel sheets (y=25..55)
  const rustPal = [PP.rustHi, PP.rustMd, PP.rustSh, PP.rustDp];
  const tinPal = [PP.tinHi, PP.tinMd, PP.tinSh, PP.tinDp];
  const steelPal = [PP.steelHi, PP.steelMd, PP.steelSh, PP.steelDp];
  paintCorrugatedScrap(out, 0, 63, 25, 55, [
    { x0: 0, x1: 21, y0: 25, y1: 42, pal: rustPal },
    { x0: 22, x1: 42, y0: 25, y1: 39, pal: steelPal },
    { x0: 43, x1: 63, y0: 25, y1: 44, pal: tinPal },
    { x0: 0, x1: 21, y0: 43, y1: 55, pal: steelPal },
    { x0: 22, x1: 42, y0: 40, y1: 55, pal: rustPal },
    { x0: 43, x1: 63, y0: 45, y1: 55, pal: rustPal },
  ]);
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 25, 0.30);
    shadePx(out, x, 26, 0.14);
  }

  // 3 heavy vertical dark-steel I-beam & timber bracing posts (x=7..12, 29..34, 51..56)
  for (const px of [7, 29, 51]) {
    fillRect(out, px, 9, 6, 48, PP.steelSh);
    hline(out, px, px + 5, 9, PP.ink);
    vline(out, px, 9, 56, PP.ink);
    vline(out, px + 5, 9, 56, PP.ink);
    vline(out, px + 1, 10, 55, PP.steelHi);
    vline(out, px + 2, 10, 55, PP.steelMd);
    vline(out, px + 4, 10, 55, PP.steelDp);
    // Steel cross-bolts
    for (const by of [14, 28, 42, 52]) setCol(out, px + 2, by, PP.steelHi);
  }

  // Reinforced scrap-steel + sandbag footing curb (y=55..62) + outline (y=63)
  drawSandbagRow(out, 0, 63, 55, 2);
  hline(out, 0, 63, 63, PP.ink);
  return out;
}

function buildPostApocWallNorth() {
  const out = makeImg(64, 64);

  // Transparent sky at top (y=0..2), outward coiled barbed wire + sharp jagged posts (y=1..11)
  drawBarbedWireStrip(out, 0, 63, 3, 10);
  for (const px of [7, 29, 51]) {
    hline(out, px + 1, px + 4, 1, PP.ink);
    fillRect(out, px, 2, 6, 10, PP.steelSh);
    vline(out, px, 2, 11, PP.ink);
    vline(out, px + 5, 2, 11, PP.ink);
    vline(out, px + 1, 2, 10, PP.steelHi);
    vline(out, px + 4, 2, 10, PP.steelDp);
  }

  // Wide weathered timber catwalk deck (y=12..34)
  hline(out, 0, 63, 11, PP.ink);
  drawTimberPlanks(out, 0, 63, 12, 34, true);
  // Subtle dark iron strap brackets across planks
  for (const px of [8, 30, 52]) {
    fillRect(out, px, 12, 4, 23, PP.steelSh);
    vline(out, px, 12, 34, PP.steelDp);
    vline(out, px + 1, 12, 34, PP.steelHi);
    vline(out, px + 3, 12, 34, PP.steelDp);
  }

  // Timber & steel walkway lip (y=35..37) + inner corrugated iron wall & timber struts (y=38..62)
  hline(out, 0, 63, 35, PP.woodHi);
  hline(out, 0, 63, 36, PP.woodSh);
  hline(out, 0, 63, 37, PP.ink);
  paintCorrugatedScrap(out, 0, 63, 38, 62, [
    { x0: 0, x1: 31, y0: 38, y1: 62, pal: [PP.rustHi, PP.rustMd, PP.rustSh, PP.rustDp] },
    { x0: 32, x1: 63, y0: 38, y1: 62, pal: [PP.steelHi, PP.steelMd, PP.steelSh, PP.steelDp] },
  ]);
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 38, 0.30);
    shadePx(out, x, 39, 0.14);
  }
  // Vertical weathered timber inner support posts
  for (const px of [8, 30, 52]) {
    fillRect(out, px, 38, 5, 25, PP.woodMd);
    vline(out, px, 38, 62, PP.ink);
    vline(out, px + 1, 38, 62, PP.woodHi);
    vline(out, px + 3, 38, 62, PP.woodSh);
    vline(out, px + 4, 38, 62, PP.ink);
  }
  hline(out, 0, 63, 63, PP.ink);
  return out;
}

function buildPostApocVerticalWall(side) {
  const isWest = side === "w";
  const out = makeImg(64, 64);

  // 100% transparent ground outside x=8..54 (ZERO cobblestone slab!)
  const walkX0 = isWest ? 19 : 13;
  const walkX1 = isWest ? 49 : 43;
  drawTimberPlanks(out, walkX0, walkX1, 0, 63, false);

  for (let y = 0; y < 64; y++) {
    const py = y % 16;
    const isPost = py >= 5 && py <= 9;

    // Outer barbed-wire & corrugated iron palisade edge (x=9..18 on West, x=44..53 on East)
    const rX0 = isWest ? 9 : 44;
    const rX1 = isWest ? 18 : 53;
    for (let x = rX0; x <= rX1; x++) {
      const rel = x - rX0;
      if (isPost) {
        let col = rel <= 2 ? PP.steelHi : rel <= 6 ? PP.steelMd : PP.steelDp;
        if (py === 5 || py === 9) col = PP.ink;
        setCol(out, x, y, col);
      } else {
        // Rusted corrugated metal rail + coiled barbed wire overlay
        let col = rel <= 2 ? PP.rustHi : rel <= 5 ? PP.rustMd : rel <= 7 ? PP.tinMd : PP.rustDp;
        if (y % 4 === 0 && rel >= 2 && rel <= 7) col = PP.wireHi;
        else if (y % 4 === 1 && rel >= 3 && rel <= 6) col = PP.wireSh;
        setCol(out, x, y, col);
      }
    }

    // Inner timber railing & rusted corrugated side lip
    const fX0 = isWest ? 50 : 9;
    const fX1 = isWest ? 53 : 12;
    for (let x = fX0; x <= fX1; x++) {
      const rel = x - fX0;
      let col = rel === 0 ? PP.woodHi : rel === 1 ? PP.woodMd : rel === 2 ? PP.tinSh : PP.rustDp;
      if (y % 16 === 0) col = PP.ink;
      setCol(out, x, y, col);
    }

    setCol(out, 8, y, PP.ink);
    setCol(out, 54, y, PP.ink);
    tintPx(out, 9, y, 10, 8, 4);
    shadePx(out, 50, y, 0.16);
    shadePx(out, 51, y, 0.24);
    shadePx(out, 52, y, 0.32);
    shadePx(out, 53, y, 0.40);
    setPx(out, 7, y, 18, 14, 12, 32);
  }
  applyEastCastShadow(out, 55, 0, 63, [18, 14, 12]);
  return out;
}

function buildPostApocTower() {
  // 51x98 scrap-metal & sandbag corner watchtower bastion with sloped corrugated canopy roof
  // (tx=6, ty=6 -> x=8..54, base flush y=103)
  const t = makeImg(51, 98);

  // Fortified corrugated scrap cabin body (y=39..97, x=2..48)
  paintCorrugatedScrap(t, 3, 47, 40, 84, [
    { x0: 3, x1: 24, y0: 40, y1: 62, pal: [PP.rustHi, PP.rustMd, PP.rustSh, PP.rustDp] },
    { x0: 25, x1: 47, y0: 40, y1: 64, pal: [PP.tinHi, PP.tinMd, PP.tinSh, PP.tinDp] },
    { x0: 3, x1: 26, y0: 63, y1: 84, pal: [PP.steelHi, PP.steelMd, PP.steelSh, PP.steelDp] },
    { x0: 27, x1: 47, y0: 65, y1: 84, pal: [PP.rustHi, PP.rustMd, PP.rustSh, PP.rustDp] },
  ]);

  // Heavy corner steel I-beam legs framing the watchtower (x=3..7 and x=43..47)
  for (const gx of [3, 43]) {
    fillRect(t, gx, 39, 5, 48, PP.steelSh);
    vline(t, gx, 39, 86, PP.ink);
    vline(t, gx + 1, 39, 86, PP.steelHi);
    vline(t, gx + 2, 39, 86, PP.steelMd);
    vline(t, gx + 4, 39, 86, PP.steelDp);
  }

  // Fortified firing slit window with warm yellow watch-lamp glow (echoing p93-barbed-gatehouse!)
  fillRect(t, 12, 47, 27, 11, PP.steelDp);
  hline(t, 12, 38, 47, PP.steelHi);
  hline(t, 12, 38, 57, PP.ink);
  fillRect(t, 14, 49, 23, 7, PP.ink);
  fillRect(t, 15, 50, 21, 5, PP.lampMd);
  fillRect(t, 17, 51, 17, 3, PP.lampHi);
  // Steel window security bars
  for (const bx of [21, 29]) vline(t, bx, 49, 55, PP.ink);

  // Horizontal steel cross-brace & diagonal strut below window
  fillRect(t, 8, 63, 35, 4, PP.steelSh);
  hline(t, 8, 42, 63, PP.steelHi);
  hline(t, 8, 42, 66, PP.ink);

  // Stacked sandbag bunker base (y=85..96) + outline (y=97)
  drawSandbagRow(t, 3, 47, 85, 3);
  vline(t, 2, 39, 97, PP.ink);
  vline(t, 48, 39, 97, PP.ink);
  hline(t, 2, 48, 97, PP.ink);
  for (let y = 40; y <= 96; y++) {
    shadePx(t, 44, y, 0.14);
    shadePx(t, 45, y, 0.22);
    shadePx(t, 46, y, 0.30);
    shadePx(t, 47, y, 0.38);
  }

  // Sloped warm rusted-ochre corrugated tin canopy roof (y=12..39, overhanging x=0..50!)
  // Matches `p93-barbed-gatehouse` & `06-watchtower` sloped rusty corrugated roof!
  for (let y = 12; y <= 39; y++) {
    const frac = (y - 12) / 27;
    const x0 = Math.round(4 - frac * 3);
    const x1 = Math.round(46 + frac * 3);
    for (let x = x0; x <= x1; x++) {
      if (x === x0 || x === x1 || y === 12 || y === 39) {
        setCol(t, x, y, PP.ink);
        continue;
      }
      // Vertical corrugated tin ribs with a riveted mid-seam patch
      const rib = x % 3;
      const isPatch = x >= 28 && x <= 41 && y >= 18 && y <= 31;
      let col;
      if (isPatch) {
        col = rib === 0 ? PP.rustHi : rib === 1 ? PP.rustMd : PP.rustSh;
      } else {
        col = rib === 0 ? PP.tinHi : rib === 1 ? PP.tinMd : PP.tinSh;
      }
      if (y === 13 || y === 14) col = mixCol(col, PP.tinHi, 0.35);
      if (y >= 36) col = mixCol(col, PP.tinDp, 0.45);
      if (y === 25) col = PP.tinDp; // horizontal overlapping corrugated sheet seam
      if (x > 39) col = mixCol(col, PP.tinDp, (x - 39) / 14);
      setCol(t, x, y, col);
    }
  }
  // Underside roof truss beam lip (y=39..41)
  hline(t, 2, 48, 39, PP.ink);
  hline(t, 3, 47, 40, PP.steelDp);

  // Short scrap radio/beacon antenna mast on roof upper-right (echoing 06-watchtower!)
  vline(t, 37, 3, 12, PP.ink);
  vline(t, 38, 4, 12, PP.steelHi);
  hline(t, 34, 41, 6, PP.steelHi);
  hline(t, 35, 40, 7, PP.ink);
  fillRect(t, 36, 1, 3, 3, [224, 72, 48]);
  setCol(t, 37, 2, [255, 168, 120]);

  const roof = makeImg(t.w, 41);
  copyRect(t, 0, 0, t.w, 41, roof, 0, 0);
  return { tower: t, roof };
}

function buildPostApocKit() {
  const walls = {
    n: buildPostApocWallNorth(),
    s: buildPostApocWallSouth(),
    w: buildPostApocVerticalWall("w"),
    e: buildPostApocVerticalWall("e"),
  };
  const { tower, roof } = buildPostApocTower();
  const inMerlonFn = (isNorth, y) => (isNorth ? y <= 11 : y >= 10 && y <= 19);
  const cleanStubSampleX = (x) => 16 + (x % 8);
  return [
    { slug: "p15-scrap-wall-n", img: walls.n, anchorX: 0.5, anchorY: 0.5 },
    { slug: "p15-scrap-wall-s", img: walls.s, anchorX: 0.5, anchorY: 0.5 },
    { slug: "p15-scrap-wall-w", img: walls.w, anchorX: 0.5, anchorY: 0.5 },
    { slug: "p15-scrap-wall-e", img: walls.e, anchorX: 0.5, anchorY: 0.5 },
    ...["nw", "ne", "sw", "se"].map((c) => ({
      slug: `p15-scrap-corner-${c}`,
      img: weldCornerBastion({
        corner: c, tower, roof, walls, tx: 6, ty: 6, joinYBase: 48, joinYCurve: 1,
        inMerlonFn, cleanStubSampleX, shadowTint: [18, 14, 12],
      }),
      anchorX: 0.5,
      anchorY: 1.0,
    })),
  ];
}

/* ============================================================================
   Full Perimeter Proof Renderer (7x5 walled ring with actual genre gates @ 2x)
   ============================================================================ */

const GENRE_CONFIG = {
  historical: {
    builder: buildHistoricalKit,
    prefix: "h15-bastion",
    gates: { n: "14-gate-n", s: "14-gate", w: "14-gate-w", e: "14-gate-e" },
    gateScaleH: 110 / 76, // 76x44 -> 110x64 (matches 64px wall height at 1:1!)
    gateScaleV: 124 / 89, // 20x89 -> 28x124 (tall crisp vertical iron gate piers)
    belowGateVClipPx: 28,
    bg: [108, 124, 78],
    stripBg: [44, 52, 48],
  },
  scifi: {
    builder: buildSciFiKit,
    prefix: "s15-energy",
    gates: { n: "13-airlock-gate-n", s: "13-airlock-gate", w: "13-airlock-gate-w", e: "13-airlock-gate-e" },
    gateScaleH: 1.0,      // 124x82 native 1:1 architectural scale
    gateScaleV: 1.0,      // 48x145 native 1:1 architectural scale (exact match with 47px wall!)
    belowGateVClipPx: 38,
    bg: [58, 72, 82],
    stripBg: [24, 34, 42],
  },
  postApoc: {
    builder: buildPostApocKit,
    prefix: "p15-scrap",
    gates: { n: "p93-barbed-gatehouse-n", s: "p93-barbed-gatehouse", w: "p93-barbed-gatehouse-w", e: "p93-barbed-gatehouse-e" },
    gateScaleH: 1.0,      // 119x86 / 119x76 native 1:1 architectural scale
    gateScaleV: 1.0,      // 56x136 native 1:1 architectural scale
    belowGateVClipPx: 34,
    bg: [132, 110, 82],
    stripBg: [44, 38, 34],
  },
};

function scaleNearest(img, scale) {
  if (Math.abs(scale - 1) < 1e-3) return img;
  const nw = Math.max(1, Math.round(img.w * scale));
  const nh = Math.max(1, Math.round(img.h * scale));
  const out = makeImg(nw, nh);
  for (let y = 0; y < nh; y++) {
    const sy = Math.min(img.h - 1, Math.floor(y / scale));
    for (let x = 0; x < nw; x++) {
      const sx = Math.min(img.w - 1, Math.floor(x / scale));
      setPx(out, x, y, ...getPx(img, sx, sy));
    }
  }
  return out;
}

function loadGenreGates(genre, gateSlugs) {
  const mPath = path.join(ATLAS_DIR, `${genre}_atlas.json`);
  const manifest = JSON.parse(fs.readFileSync(mPath, "utf8"));
  const pages = manifest.pages || [`${genre}_atlas.webp`];
  const bySlug = new Map(manifest.sprites.map((s) => [s.slug, s]));
  const out = {};
  for (const [dir, slug] of Object.entries(gateSlugs)) {
    const r = bySlug.get(slug);
    if (!r) throw new Error(`Missing gate sprite ${genre}/${slug}`);
    const pPath = path.join(ATLAS_DIR, pages[r.page ?? 0]);
    out[dir] = readAtlasRegion(pPath, r.x, r.y, r.w, r.h);
  }
  return out;
}

function renderGenrePreview(genre, generated, previewDir) {
  const cfg = GENRE_CONFIG[genre];
  const sprites = Object.fromEntries(generated.map((g) => [g.slug, g.img]));
  const gates = loadGenreGates(genre, cfg.gates);
  const gN = scaleNearest(gates.n, cfg.gateScaleH);
  const gS = scaleNearest(gates.s, cfg.gateScaleH);
  const gW = scaleNearest(gates.w, cfg.gateScaleV);
  const gE = scaleNearest(gates.e, cfg.gateScaleV);

  const T = 64;
  const padX = 48, padY = 64;
  const cols = 7, rows = 5;
  const fw = cols * T + padX * 2;
  const fh = rows * T + padY * 2;
  const stripH = 128;
  const combined = makeImg(fw, fh + stripH);

  // Subtle genre-appropriate ground backdrop + subtle road cross through the 4 gates
  for (let y = 0; y < fh; y++) {
    for (let x = 0; x < fw; x++) {
      const n = ((x * 37 + y * 91) ^ (x * 13 - y * 29)) & 7;
      const onVertRoad = x >= padX + 3 * T + 8 && x < padX + 4 * T - 8;
      const onHorizRoad = y >= padY + 2 * T + 8 && y < padY + 3 * T - 8;
      if (onVertRoad || onHorizRoad) {
        setPx(combined, x, y, cfg.bg[0] * 0.72 + (n % 3) * 2, cfg.bg[1] * 0.72 + (n % 3) * 2, cfg.bg[2] * 0.72 + (n % 3) * 2, 255);
      } else {
        setPx(combined, x, y, cfg.bg[0] + (n % 4) * 2, cfg.bg[1] + (n % 5) * 2, cfg.bg[2] + (n % 3) * 2, 255);
      }
    }
  }
  for (let y = fh; y < fh + stripH; y++) {
    for (let x = 0; x < fw; x++) setCol(combined, x, y, cfg.stripBg);
  }

  const blit = (img, dx, dy) => copyRect(img, 0, 0, img.w, img.h, combined, Math.round(dx), Math.round(dy), true);
  const p = cfg.prefix;

  // Row 0: North wall + NW/NE corners + North gate
  for (const c of [1, 2, 4, 5]) blit(sprites[`${p}-wall-n`], padX + c * T, padY);
  blit(sprites[`${p}-corner-nw`], padX, padY - 40);
  blit(sprites[`${p}-corner-ne`], padX + 6 * T, padY - 40);
  blit(gN, padX + 3.5 * T - gN.w / 2, padY + T - gN.h + 1);

  // Rows 1..3: West & East walls + West/East gates (matching Painter's Y-order + below-gate clip!)
  blit(sprites[`${p}-wall-w`], padX, padY + 1 * T);
  blit(sprites[`${p}-wall-e`], padX + 6 * T, padY + 1 * T);
  blit(gW, padX + 32 - gW.w / 2, padY + 2.5 * T - gW.h / 2);
  blit(gE, padX + 6 * T + 32 - gE.w / 2, padY + 2.5 * T - gE.h / 2);
  const clip = cfg.belowGateVClipPx || 0;
  copyRect(sprites[`${p}-wall-w`], 0, clip, T, T - clip, combined, padX, padY + 3 * T + clip, true);
  copyRect(sprites[`${p}-wall-e`], 0, clip, T, T - clip, combined, padX + 6 * T, padY + 3 * T + clip, true);

  // Row 4: South wall + SW/SE corners + South gate
  const y4 = padY + 4 * T;
  for (const c of [1, 2, 4, 5]) blit(sprites[`${p}-wall-s`], padX + c * T, y4);
  blit(sprites[`${p}-corner-sw`], padX, y4 - 40);
  blit(sprites[`${p}-corner-se`], padX + 6 * T, y4 - 40);
  blit(gS, padX + 3.5 * T - gS.w / 2, y4 + T - gS.h + 1);

  // Bottom isolated 8-sprite inspection strip
  let cx = 12;
  for (const g of generated) {
    blit(g.img, cx, fh + stripH - g.img.h - 10);
    cx += g.img.w + 4;
  }

  const outPath = path.join(previewDir, `${genre}_wall_kit_preview.png`);
  writeRgbaImage(combined, outPath, ["-filter", "point", "-resize", "200%"]);
  console.log(`Saved 200% preview: ${outPath} (${combined.w * 2}x${combined.h * 2})`);
}

function main() {
  const args = process.argv.slice(2);
  let previewDir = null;
  let dryRun = false;
  for (let i = 0; i < args.length; i++) {
    if (args[i] === "--preview" && args[i + 1]) previewDir = args[++i];
    else if (args[i] === "--dry-run") dryRun = true;
  }

  const manifestEntries = [];
  for (const [genre, cfg] of Object.entries(GENRE_CONFIG)) {
    const generated = cfg.builder();
    for (const item of generated) {
      const relFile = `${genre}/${item.slug}.png`;
      if (!dryRun) {
        const outPath = path.join(OUT_ROOT, relFile);
        writeRgbaImage(item.img, outPath, ["-define", "png:compression-level=9"]);
      }
      manifestEntries.push({
        genre,
        slug: item.slug,
        file: relFile,
        category: "heroes",
        shadowKind: "none",
        w: item.img.w,
        h: item.img.h,
        anchorX: item.anchorX,
        anchorY: item.anchorY,
      });
    }
    if (previewDir) {
      renderGenrePreview(genre, generated, previewDir);
    }
  }

  if (!dryRun) {
    const manifestPath = path.join(OUT_ROOT, "wall_kits_manifest.json");
    const manifest = {
      version: 1,
      generator: "tools/hw-build-genre-wall-kits.mjs",
      count: manifestEntries.length,
      genres: Object.keys(GENRE_CONFIG),
      sprites: manifestEntries,
    };
    fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 2) + "\n", "utf8");
    console.log(`Staged ${manifestEntries.length} lossless PNGs + manifest in ${path.relative(REPO_ROOT, OUT_ROOT)}`);
  }
}

main();
