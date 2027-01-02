#!/usr/bin/env node
/**
 * Deterministic generator for HearthWrite's 8 unified modular v4.5 Fantasy
 * fortification sprites (`f15-castle-wall-n/s/w/e` @ 64x64 and
 * `f15-castle-corner-nw/ne/sw/se` @ 64x104).
 *
 * Composites exclusively from authentic Blender Cycles v4.5 pixels inside
 * `frontend/public/atlas-pixel-atlases/fantasy_atlas.webp`, preserves all
 * 612 original sprites at exact coordinates/pixels, packs the 8 new sprites
 * into a bottom strip, updates `fantasy_atlas.json`, and regenerates
 * `fantasy_atlas_mobile.webp` (<= 500 KB).
 *
 * Usage:
 *   node tools/hw-build-fantasy-wall-kit.mjs [--preview /path/to/preview.png] [--dry-run]
 */

import fs from "node:fs";
import path from "node:path";
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const REPO_ROOT = path.resolve(__dirname, "..");
const ATLAS_DIR = path.join(REPO_ROOT, "frontend/public/atlas-pixel-atlases");
const ATLAS_WEBP = path.join(ATLAS_DIR, "fantasy_atlas.webp");
const ATLAS_JSON = path.join(ATLAS_DIR, "fantasy_atlas.json");
const ATLAS_MOBILE_WEBP = path.join(ATLAS_DIR, "fantasy_atlas_mobile.webp");
const MASTER_MANIFEST_JSON = path.join(ATLAS_DIR, "master_manifest.json");
const MAGICK = "/usr/bin/magick";

const MAX_MOBILE_BYTES = 500_000;
const NEW_SLUGS = new Set([
  "f15-castle-wall-n",
  "f15-castle-wall-s",
  "f15-castle-wall-w",
  "f15-castle-wall-e",
  "f15-castle-corner-nw",
  "f15-castle-corner-ne",
  "f15-castle-corner-sw",
  "f15-castle-corner-se",
]);

/* Raw RGBA image helpers */
const makeImg = (w, h) => ({ w, h, data: Buffer.alloc(w * h * 4) });

function getPx(img, x, y) {
  if (x < 0 || y < 0 || x >= img.w || y >= img.h) return [0, 0, 0, 0];
  const i = (y * img.w + x) * 4;
  return [img.data[i], img.data[i + 1], img.data[i + 2], img.data[i + 3]];
}

function setPx(img, x, y, r, g, b, a) {
  if (x < 0 || y < 0 || x >= img.w || y >= img.h) return;
  const i = (y * img.w + x) * 4;
  img.data[i] = Math.max(0, Math.min(255, Math.round(r)));
  img.data[i + 1] = Math.max(0, Math.min(255, Math.round(g)));
  img.data[i + 2] = Math.max(0, Math.min(255, Math.round(b)));
  img.data[i + 3] = Math.max(0, Math.min(255, Math.round(a)));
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

function shadePx(dst, x, y, amount) {
  if (x < 0 || y < 0 || x >= dst.w || y >= dst.h || amount <= 0) return;
  const i = (y * dst.w + x) * 4;
  if (dst.data[i + 3] < 20) return;
  const k = Math.max(0, Math.min(1, 1 - amount));
  dst.data[i] = Math.round(dst.data[i] * k * 0.96);
  dst.data[i + 1] = Math.round(dst.data[i + 1] * k * 0.98);
  dst.data[i + 2] = Math.round(dst.data[i + 2] * Math.min(1, k * 1.04));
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

function readAtlasRegion(atlasPath, x, y, w, h) {
  const data = execFileSync(
    MAGICK,
    [atlasPath, "-crop", `${w}x${h}+${x}+${y}`, "+repage", "-depth", "8", "rgba:-"],
    { maxBuffer: 64 * 1024 * 1024 },
  );
  if (data.length !== w * h * 4) throw new Error(`Bad RGBA size for ${w}x${h}: ${data.length}`);
  return { w, h, data };
}

function writeRgbaImage(img, outPath, extraArgs = []) {
  execFileSync(
    MAGICK,
    ["-size", `${img.w}x${img.h}`, "-depth", "8", "rgba:-", ...extraArgs, outPath],
    { input: img.data, maxBuffer: 64 * 1024 * 1024 },
  );
}

/* 1. Standalone Clean Blue-Roofed Cylinder Turret (55x98) + Conical Roof Overlay */
function buildCleanTurret(src) {
  const gW = src["f16-castle-gate-w"];
  const turret = makeImg(55, 98);
  copyRect(gW, 0, 77, 55, 98, turret, 0, 0); // clean lower roof + unobstructed cylinder + foot
  copyRect(gW, 0, 0, 55, 22, turret, 0, 0);  // clean upper conical roof apex
  return turret;
}

function extractTurretRoof(turret) {
  const roof = makeImg(turret.w, 46);
  for (let y = 0; y < 46; y++) {
    for (let x = 0; x < turret.w; x++) {
      const [r, g, b, a] = getPx(turret, x, y);
      if (a < 20) continue;
      const dx = (x - 27) / 25;
      if (y <= 42.5 - 10.5 * dx * dx) setPx(roof, x, y, r, g, b, a);
    }
  }
  return roof;
}

/* 2. South Curtain Wall: f15-castle-wall-s (64x64) */
function buildWallSouth(src) {
  const wh = src["f15-castle-wall-h"];
  const out = makeImg(64, 64);

  for (let x = 0; x < 64; x++) {
    setPx(out, x, 0, ...getPx(wh, 4 + (x % 60), 1));
    for (let y = 1; y <= 9; y++) setPx(out, x, y, ...getPx(wh, 4 + ((x + 2) % 62), y + 1));
    setPx(out, x, 10, ...getPx(wh, 4 + ((x + 14) % 62), 10));
  }

  // 3 complete merlons with seamless 4px+4px half-embrasures across tile boundary
  const merlonSegs = [
    [0, 22, 4], [4, 4, 13], [17, 17, 9], [26, 27, 13], [39, 41, 8], [47, 51, 13], [60, 17, 4],
  ];
  for (const [dx, sx, sw] of merlonSegs) copyRect(wh, sx, 11, sw, 13, out, dx, 11);
  for (const [dx, sx, sw] of [[4, 4, 13], [26, 27, 13], [47, 51, 13]]) copyRect(wh, sx, 10, sw, 1, out, dx, 10);

  // Pure interior vertical ashlar masonry (wh x=5..64, ZERO side-border dark lines)
  for (let y = 0; y < 35; y++) {
    for (let x = 0; x < 64; x++) setPx(out, x, 24 + y, ...getPx(wh, x < 60 ? 5 + x : 25 + (x - 60), 24 + y));
  }
  for (let y = 0; y < 4; y++) {
    for (let x = 0; x < 64; x++) setPx(out, x, 59 + y, ...getPx(wh, x < 60 ? 5 + x : 25 + (x - 60), 48 + y));
  }
  for (let x = 0; x < 64; x++) setPx(out, x, 63, ...getPx(wh, 5 + (x % 58), 59));

  for (let y = 1; y <= 62; y++) {
    const p0 = getPx(out, 0, y);
    if ((p0[0] + p0[1] + p0[2]) / 3 < 55) setPx(out, 0, y, ...getPx(out, 1, y));
    const p63 = getPx(out, 63, y);
    if ((p63[0] + p63[1] + p63[2]) / 3 < 55) setPx(out, 63, y, ...getPx(out, 62, y));
  }
  return out;
}

/* 3. North Curtain Wall: f15-castle-wall-n (64x64) */
function buildWallNorth(src) {
  const gN = src["f16-castle-gate-n"];
  const wh = src["f15-castle-wall-h"];
  const out = makeImg(64, 64);

  // Top outward North merlons (y=0..11) with transparent sky notches & seamless half-embrasures
  const topSegs = [
    [0, 74, 5], [5, 60, 12], [17, 72, 7], [24, 74, 2],
    [26, 79, 12], [38, 72, 7], [45, 74, 2], [47, 60, 12], [59, 72, 5],
  ];
  for (const [dx, sx, sw] of topSegs) copyRect(gN, sx, 7, sw, 12, out, dx, 0);

  // Clean 2px maroon banner-back speck inside embrasure sills (y=7..8)
  for (let y = 6; y <= 10; y++) {
    for (let x = 0; x < 64; x++) {
      const [r, g, b, a] = getPx(out, x, y);
      if (a > 20 && r > g + 22 && r > b * 1.1) {
        setPx(out, x, y, ...(y === 7 ? [24, 20, 22, 255] : [138, 131, 122, 255]));
      }
    }
  }

  // Wide sunlit pale stone brick walkway below merlons (unshadowed 20px periodic center x=60..79)
  for (let y = 0; y < 23; y++) {
    for (let x = 0; x < 64; x++) setPx(out, x, 12 + y, ...getPx(gN, 60 + (x % 20), 19 + y));
  }

  // Coping lip (y=35..36) + seamless vertical grey ashlar inner masonry face (y=37..62) + outline (y=63)
  for (let y = 0; y < 2; y++) {
    for (let x = 0; x < 64; x++) setPx(out, x, 35 + y, ...getPx(gN, 60 + (x % 20), 42 + y));
  }
  for (let y = 0; y < 26; y++) {
    for (let x = 0; x < 64; x++) setPx(out, x, 37 + y, ...getPx(wh, x < 60 ? 5 + x : 25 + (x - 60), 33 + y));
  }
  for (let x = 0; x < 64; x++) {
    shadePx(out, x, 37, 0.22);
    shadePx(out, x, 38, 0.10);
    setPx(out, x, 63, ...getPx(wh, 5 + (x % 58), 59));
  }
  return out;
}

/* 4. West & East Curtain Walls: f15-castle-wall-w & f15-castle-wall-e (64x64) */
function buildVerticalWall(src, side) {
  const isWest = side === "w";
  const g = src[isWest ? "f16-castle-gate-w" : "f16-castle-gate-e"];
  const out = makeImg(64, 64);
  const dx = 4; // src x=4..50 (47px turret cylinder width) -> dst x=8..54
  const merlonRowMap = [59, 60, 61, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 45, 46];

  for (let y = 0; y < 64; y++) {
    const mSy = merlonRowMap[y % 16];
    const wSy = 45 + (y % 32);
    for (let sx = 4; sx <= 50; sx++) {
      const inMerlon = isWest ? sx <= 16 : sx >= 38;
      const inFlank = isWest ? sx >= 44 : sx <= 8;
      const sy = inMerlon ? mSy : inFlank ? 45 + (y % 16) : wSy;
      const [r, gC, b, a] = getPx(g, sx, sy);
      if (a > 20) setPx(out, sx + dx, y, r, gC, b, 255);
    }

    // Crisp outlines, sunlit West highlight, 3D shaded East flank + ashlar ticks, baked East cast shadow
    setPx(out, 8, y, 22, 18, 24, 255);
    setPx(out, 54, y, 18, 15, 22, 255);
    const p9 = getPx(out, 9, y);
    if (p9[3] > 20) setPx(out, 9, y, p9[0] + 14, p9[1] + 13, p9[2] + 10, 255);
    shadePx(out, 50, y, 0.14);
    shadePx(out, 51, y, 0.22);
    shadePx(out, 52, y, 0.30);
    shadePx(out, 53, y, 0.38);
    if (y % 8 === 0) {
      for (let x = 50; x <= 53; x++) shadePx(out, x, y, 0.25);
    }
    setPx(out, 7, y, 14, 18, 22, 34);
    const eastShadow = [76, 60, 44, 28, 14];
    for (let k = 0; k < eastShadow.length; k++) setPx(out, 55 + k, y, 12, 16, 22, eastShadow[k]);
  }
  return out;
}

/* 5. Physically Welded Corner Bastions: f15-castle-corner-nw/ne/sw/se (64x104) */
function findTurretEdgeX(turret, tyLocal, fromRight) {
  if (tyLocal < 0 || tyLocal >= turret.h) return -1;
  if (fromRight) {
    for (let x = turret.w - 1; x >= 0; x--) if (getPx(turret, x, tyLocal)[3] > 20) return x;
  } else {
    for (let x = 0; x < turret.w; x++) if (getPx(turret, x, tyLocal)[3] > 20) return x;
  }
  return -1;
}

function buildCornerBastion(corner, turret, roof, walls) {
  const out = makeImg(64, 104);
  const tx = 4; // cylinder x=8..54 matches wallW/wallE to the pixel
  const ty = 6; // foot natively flush at y=103
  const isNorth = corner === "nw" || corner === "ne";
  const isWest = corner === "nw" || corner === "sw";
  const hWall = isNorth ? walls.n : walls.s;
  const vWall = isWest ? walls.w : walls.e;

  // 1. Horizontal incoming wall on inner side only (embrasure transition against cylinder, zero outer stub)
  const hx0 = isWest ? 32 : 0;
  const hx1 = isWest ? 63 : 31;
  for (let y = 0; y < 64; y++) {
    const inMerlon = isNorth ? y <= 11 : y >= 10 && y <= 23;
    for (let x = hx0; x <= hx1; x++) {
      const inStub = isWest ? x <= 58 : x >= 5;
      const [r, g, b, a] = getPx(hWall, inMerlon && inStub ? 20 + (x % 4) : x, y);
      if (a > 0) setPx(out, x, 40 + y, r, g, b, a);
    }
  }

  // 2. SW & SE: vertical incoming wall from North tucks cleanly behind the conical turret roof
  if (!isNorth) {
    for (let y = 0; y < 28; y++) {
      for (let x = 7; x <= 60; x++) blendPx(out, x, 40 + y, ...getPx(vWall, x, y));
    }
  }

  // 3. Composite clean blue-roofed cylinder turret (natively flush at y=103)
  copyRect(turret, 0, 0, turret.w, turret.h, out, tx, ty, true);

  // 4. Curved contact shadow where turret cylinder welds into horizontal wall
  for (let y = 40; y < 104; y++) {
    const localEdge = findTurretEdgeX(turret, y - ty, isWest);
    if (localEdge < 0) continue;
    const edgeX = tx + localEdge;
    const shades = isWest ? [0.36, 0.24, 0.14, 0.07] : [0.28, 0.16, 0.08];
    const dir = isWest ? 1 : -1;
    for (let k = 0; k < shades.length; k++) shadePx(out, edgeX + dir * (k + 1), y, shades[k]);
  }

  // 5. NW & NE: weld South-going vertical wall seamlessly out of turret's south masonry curve
  if (isNorth) {
    const joinShadow = [0.55, 0.34, 0.20, 0.10];
    for (let x = 7; x <= 60; x++) {
      const nx = (x - 31) / 23;
      const joinY = Math.round(61 - 6 * Math.min(1, nx * nx));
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

  // 6. Unbroken East exterior cast shadow on NE upper drum & SE cylinder flank
  if (!isWest) {
    const alphas = [68, 52, 36, 22, 10];
    const yEnd = isNorth ? 62 : 101;
    for (let y = 46; y <= yEnd; y++) {
      const localRight = findTurretEdgeX(turret, y - ty, true);
      if (localRight < 0) continue;
      for (let k = 0; k < alphas.length; k++) {
        const sx = tx + localRight + 1 + k;
        if (sx < 64 && getPx(out, sx, y)[3] === 0) setPx(out, sx, y, 12, 16, 22, alphas[k]);
      }
    }
  }
  return out;
}

/* Preview renderer: 7x5 mini-fortress test ring + isolated 8-sprite strip at 200% zoom */
function renderPreview(previewPath, sprites, src) {
  const T = 64, padX = 48, padY = 64, fw = 7 * T + padX * 2, fh = 5 * T + padY * 2, stripH = 128;
  const combined = makeImg(fw, fh + stripH);
  for (let y = 0; y < fh; y++) {
    for (let x = 0; x < fw; x++) {
      const n = ((x * 37 + y * 91) ^ (x * 13 - y * 29)) & 7;
      setPx(combined, x, y, 86 + (n % 4) * 2, 128 + (n % 5) * 2, 64 + (n % 3) * 2, 255);
    }
  }
  for (let y = fh; y < fh + stripH; y++) {
    for (let x = 0; x < fw; x++) setPx(combined, x, y, 42, 58, 44, 255);
  }
  const blit = (img, dx, dy) => copyRect(img, 0, 0, img.w, img.h, combined, dx, dy, true);

  // North wall + NW/NE corners + North gatehouse
  for (let c = 1; c <= 5; c++) blit(sprites["f15-castle-wall-n"], padX + c * T, padY);
  blit(sprites["f15-castle-corner-nw"], padX, padY - 40);
  blit(sprites["f15-castle-corner-ne"], padX + 6 * T, padY - 40);
  const gN = src["f16-castle-gate-n"];
  blit(gN, Math.round(padX + 3.5 * T - gN.w / 2), padY + T - gN.h + 1);

  // West & East walls + gatehouses
  for (let r = 1; r <= 3; r++) {
    blit(sprites["f15-castle-wall-w"], padX, padY + r * T);
    blit(sprites["f15-castle-wall-e"], padX + 6 * T, padY + r * T);
  }
  const gW = src["f16-castle-gate-w"], gE = src["f16-castle-gate-e"];
  blit(gW, padX + 4, Math.round(padY + 2.5 * T - gW.h / 2));
  blit(gE, padX + 6 * T + 4, Math.round(padY + 2.5 * T - gE.h / 2));

  // South wall + SW/SE corners + South gatehouse
  const y4 = padY + 4 * T;
  for (let c = 1; c <= 5; c++) blit(sprites["f15-castle-wall-s"], padX + c * T, y4);
  blit(sprites["f15-castle-corner-sw"], padX, y4 - 40);
  blit(sprites["f15-castle-corner-se"], padX + 6 * T, y4 - 40);
  const gS = src["f16-castle-gate"];
  blit(gS, Math.round(padX + 3.5 * T - gS.w / 2), y4 + T - gS.h + 1);

  // Isolated 8-sprite bottom inspection strip
  let cx = 12;
  for (const slug of NEW_SLUGS) {
    const sp = sprites[slug];
    blit(sp, cx, fh + stripH - sp.h - 10);
    cx += sp.w + 4;
  }

  writeRgbaImage(combined, previewPath, ["-filter", "point", "-resize", "200%"]);
  console.log(`Saved 200% preview: ${previewPath} (${combined.w * 2}x${combined.h * 2})`);
}

/* Atlas packing + mobile WebP generation (preserving original JSON EOL) */
function packAtlas(manifest, originalSprites, baseHeight, generated, eol, trailingNewline) {
  const pad = 2;
  const stripY = baseHeight + pad;
  let cursorX = pad, stripMaxH = 0;
  const newEntries = [];
  const placements = [];

  for (const { slug, img, anchorX, anchorY } of generated) {
    if (cursorX + img.w + pad > manifest.width) throw new Error(`Strip overflow packing ${slug}`);
    const entry = { slug, category: "heroes", shadowKind: "none", x: cursorX, y: stripY, w: img.w, h: img.h, anchorX, anchorY };
    newEntries.push(entry);
    placements.push({ entry, img });
    cursorX += img.w + pad;
    if (img.h > stripMaxH) stripMaxH = img.h;
  }

  const newHeight = stripY + stripMaxH + pad;
  if (newHeight > 4096) throw new Error(`Atlas height ${newHeight} exceeds 4096px WebGL limit!`);

  const baseImg = readAtlasRegion(ATLAS_WEBP, 0, 0, manifest.width, baseHeight);
  const fullImg = makeImg(manifest.width, newHeight);
  baseImg.data.copy(fullImg.data, 0, 0, baseImg.data.length);
  for (const { entry, img } of placements) copyRect(img, 0, 0, img.w, img.h, fullImg, entry.x, entry.y);

  writeRgbaImage(fullImg, ATLAS_WEBP, ["-define", "webp:lossless=true", "-define", "webp:method=6"]);

  const nextManifest = { ...manifest, height: newHeight, count: originalSprites.length + newEntries.length, sprites: [...originalSprites, ...newEntries] };
  let serialized = JSON.stringify(nextManifest, null, 2);
  if (eol === "\r\n") serialized = serialized.replace(/\n/g, "\r\n");
  if (trailingNewline) serialized += eol;
  fs.writeFileSync(ATLAS_JSON, serialized, "utf8");

  if (fs.existsSync(MASTER_MANIFEST_JSON)) {
    const rawMaster = fs.readFileSync(MASTER_MANIFEST_JSON, "utf8");
    const mEol = rawMaster.includes("\r\n") ? "\r\n" : "\n";
    const mTrail = rawMaster.endsWith("\n");
    const master = JSON.parse(rawMaster);
    if (master.atlases?.fantasy) {
      master.atlases.fantasy.width = manifest.width;
      master.atlases.fantasy.height = newHeight;
      master.atlases.fantasy.count = nextManifest.count;
    }
    master.totalSprites = Object.values(master.atlases ?? {}).reduce((sum, a) => sum + (Number(a?.count) || 0), 0);
    let mOut = JSON.stringify(master, null, 2);
    if (mEol === "\r\n") mOut = mOut.replace(/\n/g, "\r\n");
    if (mTrail) mOut += mEol;
    fs.writeFileSync(MASTER_MANIFEST_JSON, mOut, "utf8");
  }

  const attempts = [
    { scale: 50, q: 72, aq: 80 }, { scale: 50, q: 62, aq: 72 }, { scale: 42, q: 68, aq: 76 },
    { scale: 38, q: 64, aq: 72 }, { scale: 35, q: 58, aq: 68 }, { scale: 33, q: 54, aq: 64 },
  ];
  let chosen = null;
  for (const a of attempts) {
    const hw = Math.max(1, Math.round((manifest.width * a.scale) / 100));
    const hh = Math.max(1, Math.round((newHeight * a.scale) / 100));
    execFileSync(MAGICK, [
      ATLAS_WEBP, "-filter", "Lanczos", "-resize", `${hw}x${hh}!`,
      "-quality", String(a.q), "-define", `webp:alpha-quality=${a.aq}`, "-define", "webp:method=6",
      ATLAS_MOBILE_WEBP,
    ]);
    const mobileSize = fs.statSync(ATLAS_MOBILE_WEBP).size;
    chosen = { ...a, hw, hh, mobileSize };
    if (mobileSize <= MAX_MOBILE_BYTES) break;
  }
  if (!chosen || chosen.mobileSize > MAX_MOBILE_BYTES) {
    throw new Error(`fantasy_atlas_mobile.webp (${chosen?.mobileSize} B) exceeds ${MAX_MOBILE_BYTES} B!`);
  }
  return { newHeight, newEntries, chosen };
}

function main() {
  const args = process.argv.slice(2);
  let previewPath = null, dryRun = false;
  for (let i = 0; i < args.length; i++) {
    if (args[i] === "--preview" && args[i + 1]) previewPath = args[++i];
    else if (args[i] === "--dry-run") dryRun = true;
  }

  const rawJson = fs.readFileSync(ATLAS_JSON, "utf8");
  const eol = rawJson.includes("\r\n") ? "\r\n" : "\n";
  const trailingNewline = rawJson.endsWith("\n");
  const manifest = JSON.parse(rawJson);
  const originalSprites = manifest.sprites.filter((s) => !NEW_SLUGS.has(s.slug));
  const bySlug = new Map(originalSprites.map((s) => [s.slug, s]));

  let baseHeight = 0;
  for (const s of originalSprites) if (s.y + s.h > baseHeight) baseHeight = s.y + s.h;
  const origHeight = Math.min(manifest.height, baseHeight + 2);

  const src = {};
  for (const slug of ["f16-castle-gate", "f16-castle-gate-n", "f16-castle-gate-w", "f16-castle-gate-e", "f15-castle-wall-h", "f15-castle-wall-v"]) {
    const rect = bySlug.get(slug);
    if (!rect) throw new Error(`Missing required source sprite: ${slug}`);
    src[slug] = readAtlasRegion(ATLAS_WEBP, rect.x, rect.y, rect.w, rect.h);
  }

  const turret = buildCleanTurret(src);
  const roof = extractTurretRoof(turret);
  const walls = { n: buildWallNorth(src), s: buildWallSouth(src), w: buildVerticalWall(src, "w"), e: buildVerticalWall(src, "e") };
  const generated = [
    { slug: "f15-castle-wall-n", img: walls.n, anchorX: 0.5, anchorY: 0.5 },
    { slug: "f15-castle-wall-s", img: walls.s, anchorX: 0.5, anchorY: 0.5 },
    { slug: "f15-castle-wall-w", img: walls.w, anchorX: 0.5, anchorY: 0.5 },
    { slug: "f15-castle-wall-e", img: walls.e, anchorX: 0.5, anchorY: 0.5 },
    { slug: "f15-castle-corner-nw", img: buildCornerBastion("nw", turret, roof, walls), anchorX: 0.5, anchorY: 1.0 },
    { slug: "f15-castle-corner-ne", img: buildCornerBastion("ne", turret, roof, walls), anchorX: 0.5, anchorY: 1.0 },
    { slug: "f15-castle-corner-sw", img: buildCornerBastion("sw", turret, roof, walls), anchorX: 0.5, anchorY: 1.0 },
    { slug: "f15-castle-corner-se", img: buildCornerBastion("se", turret, roof, walls), anchorX: 0.5, anchorY: 1.0 },
  ];

  if (previewPath) renderPreview(previewPath, Object.fromEntries(generated.map((g) => [g.slug, g.img])), src);
  if (!dryRun) {
    const { newHeight, newEntries, chosen } = packAtlas(manifest, originalSprites, origHeight, generated, eol, trailingNewline);
    console.log(`Packed ${originalSprites.length} original + ${newEntries.length} new = ${originalSprites.length + newEntries.length} sprites into ${manifest.width}x${newHeight}`);
    for (const e of newEntries) console.log(`  ${e.slug}: x=${e.x}, y=${e.y}, w=${e.w}, h=${e.h}, anchor=(${e.anchorX},${e.anchorY})`);
    console.log(`Generated fantasy_atlas_mobile.webp: ${chosen.hw}x${chosen.hh} @ ${chosen.scale}% q=${chosen.q} -> ${chosen.mobileSize} bytes`);
  }
}

main();
