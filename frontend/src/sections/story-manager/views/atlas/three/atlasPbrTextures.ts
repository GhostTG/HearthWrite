import { ATLAS_PBR_COLORS } from "../../../../../tokens/palettes/atlas";
import * as THREE from "three";
import type { WorldSetting } from "../mapModel";

export type PbrGenre = "fantasy" | "historical" | "contemporary" | "scifi" | "post_apoc";

export type AtlasPbrGenreProfile = {
  genre: PbrGenre;
  stoneBaseHex: number;
  wallTintHex: number;
  windowEmissiveHex: number;
  windowEmissiveIntensity: number;
  wallRoughness: number;
  wallMetalness: number;
  stoneRoughness: number;
  stoneMetalness: number;
  roofRoughness: number;
  roofMetalness: number;
  groundRoughness: number;
  groundMetalness: number;
  roofPalettes: number[];
  civicAccentHex: number;
  roadTintHex: number;
  groundTintHex: number;
  meadowHex: number;
  waterHex: number;
  foliageHex: number;
  fieldHex: number;
};

export const ATLAS_PBR_GENRE_PROFILES: Record<PbrGenre, AtlasPbrGenreProfile> = {
  fantasy: {
    genre: "fantasy", stoneBaseHex: 0xb5aa9e, wallTintHex: 0xdccbb8,
    windowEmissiveHex: 0xffb454, windowEmissiveIntensity: 0.78,
    wallRoughness: 0.78, wallMetalness: 0.04, stoneRoughness: 0.86, stoneMetalness: 0.04,
    roofRoughness: 0.72, roofMetalness: 0.08, groundRoughness: 0.86, groundMetalness: 0.04,
    roofPalettes: [0xb85c3a, 0x9c563a, 0x526270, 0x8a4834], civicAccentHex: 0xc2623e,
    roadTintHex: 0x72665a, groundTintHex: 0x8b7e72, meadowHex: 0x3d4d32, waterHex: 0x1e4c60, foliageHex: 0x355c35, fieldHex: 0x5d6438,
  },
  historical: {
    genre: "historical", stoneBaseHex: 0xc6beb2, wallTintHex: 0xe6d7c4,
    windowEmissiveHex: 0xffbc66, windowEmissiveIntensity: 0.72,
    wallRoughness: 0.82, wallMetalness: 0.03, stoneRoughness: 0.84, stoneMetalness: 0.05,
    roofRoughness: 0.66, roofMetalness: 0.12, groundRoughness: 0.84, groundMetalness: 0.05,
    roofPalettes: [0x46525e, 0x5a6470, 0xa8583c, 0x6e5648], civicAccentHex: 0x547872,
    roadTintHex: 0x8c7f70, groundTintHex: 0xa29482, meadowHex: 0x4b5638, waterHex: 0x265466, foliageHex: 0x3a5b34, fieldHex: 0x756c42,
  },
  contemporary: {
    genre: "contemporary", stoneBaseHex: 0xc4c7ca, wallTintHex: 0xd0dce6,
    windowEmissiveHex: 0xffe8ba, windowEmissiveIntensity: 0.86,
    wallRoughness: 0.24, wallMetalness: 0.52, stoneRoughness: 0.78, stoneMetalness: 0.08,
    roofRoughness: 0.88, roofMetalness: 0.10, groundRoughness: 0.82, groundMetalness: 0.06,
    roofPalettes: [0x6e7378, 0x82868a, 0x5c6268, 0x908b82], civicAccentHex: 0x5a7e96,
    roadTintHex: 0x464a50, groundTintHex: 0x6a6e72, meadowHex: 0x3e543a, waterHex: 0x225474, foliageHex: 0x346038, fieldHex: 0x566444,
  },
  scifi: {
    genre: "scifi", stoneBaseHex: 0x8694a4, wallTintHex: 0x9cb0c4,
    windowEmissiveHex: 0x5ce6ff, windowEmissiveIntensity: 1.35,
    wallRoughness: 0.30, wallMetalness: 0.72, stoneRoughness: 0.38, stoneMetalness: 0.64,
    roofRoughness: 0.34, roofMetalness: 0.68, groundRoughness: 0.44, groundMetalness: 0.54,
    roofPalettes: [0x465464, 0x58687a, 0x3a4858, 0x64768a], civicAccentHex: 0x38b6d4,
    roadTintHex: 0x36404c, groundTintHex: 0x4a5564, meadowHex: 0x242c34, waterHex: 0x164a64, foliageHex: 0x2c685e, fieldHex: 0x2f3b44,
  },
  post_apoc: {
    genre: "post_apoc", stoneBaseHex: 0x8c8072, wallTintHex: 0xa27e64,
    windowEmissiveHex: 0xf49842, windowEmissiveIntensity: 0.56,
    wallRoughness: 0.88, wallMetalness: 0.34, stoneRoughness: 0.94, stoneMetalness: 0.06,
    roofRoughness: 0.84, roofMetalness: 0.42, groundRoughness: 0.94, groundMetalness: 0.04,
    roofPalettes: [0x8c4e32, 0x6e5644, 0x7a6652, 0x9c5a36], civicAccentHex: 0xa45432,
    roadTintHex: 0x544c44, groundTintHex: 0x6c6052, meadowHex: 0x524c36, waterHex: 0x385046, foliageHex: 0x546238, fieldHex: 0x64583c,
  },
};

export function normalizePbrGenre(setting?: WorldSetting): PbrGenre {
  if (setting === "historical" || setting === "contemporary" || setting === "scifi" || setting === "post_apoc") {
    return setting;
  }
  return "fantasy";
}

export function getAtlasPbrGenreProfile(setting?: WorldSetting): AtlasPbrGenreProfile {
  return ATLAS_PBR_GENRE_PROFILES[normalizePbrGenre(setting)];
}

export type PbrTextureSet = {
  setting?: PbrGenre;
  stoneDiffuse: THREE.CanvasTexture;
  stoneBump: THREE.CanvasTexture;
  stoneRoughness?: THREE.CanvasTexture;
  timberWallDiffuse: THREE.CanvasTexture;
  timberWallEmissive: THREE.CanvasTexture;
  wallRoughness?: THREE.CanvasTexture;
  roofTileDiffuse: THREE.CanvasTexture;
  roofTileBump: THREE.CanvasTexture;
  roofRoughness?: THREE.CanvasTexture;
  woodPlankDiffuse: THREE.CanvasTexture;
  woodPlankBump: THREE.CanvasTexture;
  cobbleDiffuse: THREE.CanvasTexture;
  cobbleBump: THREE.CanvasTexture;
  groundRoughness?: THREE.CanvasTexture;
  dispose: () => void;
};

type Ctx = CanvasRenderingContext2D | null;

function makeCanvas(size = 256): [HTMLCanvasElement, Ctx] {
  if (typeof document === "undefined") {
    return [{ width: size, height: size } as HTMLCanvasElement, null];
  }
  const c = document.createElement("canvas");
  c.width = size;
  c.height = size;
  return [c, c.getContext ? c.getContext("2d") : null];
}

function rect(ctx: CanvasRenderingContext2D, style: string, x: number, y: number, w: number, h: number): void {
  ctx.fillStyle = style;
  ctx.fillRect(x, y, w, h);
}

function makeTex(canvas: HTMLCanvasElement, rx = 1, ry = 1, srgb = true, anisotropy = 4): THREE.CanvasTexture {
  const tex = new THREE.CanvasTexture(canvas);
  tex.wrapS = THREE.RepeatWrapping;
  tex.wrapT = THREE.RepeatWrapping;
  tex.repeat.set(rx, ry);
  tex.anisotropy = anisotropy;
  if (srgb) tex.colorSpace = THREE.SRGBColorSpace;
  tex.needsUpdate = true;
  return tex;
}

function paintStoneSet(genre: PbrGenre, st: Ctx, stB: Ctx, stR: Ctx): void {
  if (!st || !stB || !stR) return;
  if (genre === "scifi") {
    rect(st, "#4c5866", 0, 0, 256, 256);
    rect(stB, "#303030", 0, 0, 256, 256);
    rect(stR, "#707070", 0, 0, 256, 256);
    for (let r = 0; r < 4; r++) {
      for (let c = 0; c < 4; c++) {
        const x = c * 64, y = r * 64, v = 114 + ((r * 23 + c * 37) & 23), rv = 72 + ((r * 19 + c * 31) & 31);
        rect(st, `rgb(${Math.round(v * 0.88)},${Math.round(v * 0.96)},${v + 12})`, x + 3, y + 3, 58, 58);
        st.strokeStyle = "rgba(180,220,245,0.22)";
        st.strokeRect(x + 4.5, y + 4.5, 55, 55);
        rect(stB, "#dcdcdc", x + 3, y + 3, 58, 58);
        rect(stR, `rgb(${rv},${rv},${rv})`, x + 3, y + 3, 58, 58);
      }
    }
    return;
  }
  if (genre === "contemporary") {
    rect(st, "#76797e", 0, 0, 256, 256);
    rect(stB, "#484848", 0, 0, 256, 256);
    rect(stR, "#b8b8b8", 0, 0, 256, 256);
    for (let r = 0; r < 4; r++) {
      for (let c = 0; c < 2; c++) {
        const x = c * 128, y = r * 64, v = 172 + ((r * 17 + c * 29) & 19);
        rect(st, `rgb(${v},${v},${v - 2})`, x + 2, y + 2, 124, 60);
        rect(stB, "#c8c8c8", x + 2, y + 2, 124, 60);
        rect(stR, "#c4c4c4", x + 2, y + 2, 124, 60);
      }
    }
    return;
  }
  if (genre === "post_apoc") {
    rect(st, "#62584d", 0, 0, 256, 256);
    rect(stB, "#8a8a8a", 0, 0, 256, 256);
    rect(stR, "#e0e0e0", 0, 0, 256, 256);
    for (let r = 0; r < 6; r++) {
      for (let c = 0; c < 3; c++) {
        const x = c * 86, y = r * 43, v = 112 + ((r * 41 + c * 59) & 35);
        rect(st, `rgb(${v},${Math.round(v * 0.92)},${Math.round(v * 0.82)})`, x + 2, y + 2, 82, 39);
        rect(stB, "#b8b8b8", x + 2, y + 2, 82, 39);
      }
    }
    st.strokeStyle = "rgba(30,24,18,0.68)"; st.lineWidth = 2;
    stB.strokeStyle = "#1c1c1c"; stB.lineWidth = 2.5;
    for (let k = 0; k < 10; k++) {
      const sx = (k * 67) % 240, sy = (k * 43) % 240;
      for (const ctx of [st, stB]) {
        ctx.beginPath(); ctx.moveTo(sx, sy); ctx.lineTo(sx + 18, sy + 14); ctx.lineTo(sx + 12, sy + 34); ctx.stroke();
      }
    }
    return;
  }
  const isHist = genre === "historical";
  rect(st, isHist ? "#54504c" : ATLAS_PBR_COLORS.stoneBase, 0, 0, 256, 256);
  rect(stB, ATLAS_PBR_COLORS.stoneBump, 0, 0, 256, 256);
  rect(stR, "#d2d2d2", 0, 0, 256, 256);
  const rows = isHist ? 10 : 8, cols = isHist ? 5 : 4, rowH = 256 / rows, colW = 256 / cols;
  for (let r = 0; r < rows; r++) {
    const off = (r % 2) * (colW * 0.5);
    for (let c = -1; c <= cols; c++) {
      const x = c * colW + off, y = r * rowH;
      const t = (isHist ? 142 : 132) + ((r * 37 + c * 53) & 31);
      const b = 175 + ((r * 29 + c * 41) & 45), rv = 195 + ((r * 17 + c * 23) & 35);
      rect(st, isHist ? `rgb(${t},${Math.round(t * 0.96)},${Math.round(t * 0.92)})` : `rgb(${t},${Math.round(t * 0.91)},${Math.round(t * 0.82)})`, x + 2, y + 2, colW - 4, rowH - 4);
      rect(stB, `rgb(${b},${b},${b})`, x + 2, y + 2, colW - 4, rowH - 4);
      rect(stR, `rgb(${rv},${rv},${rv})`, x + 2, y + 2, colW - 4, rowH - 4);
    }
  }
}

function paintFacadeSet(genre: PbrGenre, tw: Ctx, twE: Ctx, twR: Ctx): void {
  if (!tw || !twE || !twR) return;
  rect(twE, ATLAS_PBR_COLORS.emissiveOff, 0, 0, 256, 256);
  if (genre === "contemporary") {
    rect(tw, "#2b3846", 0, 0, 256, 256);
    rect(twR, "#3a3a3a", 0, 0, 256, 256);
    for (let f = 0; f < 8; f++) {
      const y = f * 32;
      rect(tw, "#5a636e", 0, y, 256, 6);
      rect(twR, "#a8a8a8", 0, y, 256, 6);
      for (let b = 0; b < 8; b++) {
        const x = b * 32, lit = (f * 7 + b * 5) % 4 !== 0, warm = (f + b * 3) % 3 === 0;
        rect(tw, lit ? (warm ? "#dce8f2" : "#b8d6ea") : "#364b5e", x + 3, y + 7, 26, 22);
        rect(twR, "#242424", x + 3, y + 7, 26, 22);
        if (lit) rect(twE, warm ? "#ffe4b2" : "#cce8ff", x + 4, y + 8, 24, 20);
      }
    }
    return;
  }
  if (genre === "scifi") {
    rect(tw, "#465260", 0, 0, 256, 256);
    rect(twR, "#5c5c5c", 0, 0, 256, 256);
    for (let d = 0; d < 8; d++) {
      const y = d * 32, isAmber = d % 4 === 3;
      rect(tw, d % 2 === 0 ? "#5c6a7a" : "#4d5b6b", 0, y + 1, 256, 30);
      rect(tw, "#28323e", 0, y, 256, 2);
      for (let s = 0; s < 4; s++) {
        const x = s * 64 + 8, lit = (d * 3 + s * 5) % 5 !== 0;
        rect(tw, lit ? (isAmber ? "#f8b45c" : "#70e8ff") : "#1e2a36", x, y + 12, 46, 7);
        if (lit) rect(twE, isAmber ? "#ffa644" : "#48e2ff", x, y + 12, 46, 7);
      }
    }
    return;
  }
  if (genre === "post_apoc") {
    rect(tw, "#6c5342", 0, 0, 256, 256);
    rect(twR, "#d8d8d8", 0, 0, 256, 256);
    for (let x = 0; x < 256; x += 8) {
      const rust = ((x * 13) & 31) > 16;
      rect(tw, rust ? "#8c4b2e" : "#645e58", x, 0, 5, 256);
      rect(tw, "rgba(24,18,14,0.35)", x + 5, 0, 3, 256);
      rect(twR, rust ? "#e8e8e8" : "#969696", x, 0, 5, 256);
    }
    for (let r = 0; r < 2; r++) {
      for (let c = 0; c < 4; c++) {
        const wx = c * 64 + 18, wy = r * 128 + 38, lit = (r * 3 + c * 5) % 4 === 0;
        rect(tw, "#2b221c", wx - 2, wy - 2, 30, 34);
        rect(tw, lit ? "#e69644" : "#222020", wx, wy, 26, 30);
        if (lit) rect(twE, "#e88834", wx + 2, wy + 8, 22, 14);
        rect(tw, "#4d3826", wx - 2, wy + 12, 30, 5);
      }
    }
    return;
  }
  if (genre === "historical") {
    rect(tw, "#b8765c", 0, 0, 256, 256);
    rect(twR, "#cccccc", 0, 0, 256, 256);
    for (let r = 0; r < 32; r++) {
      const y = r * 8, off = (r % 2) * 12;
      for (let c = -1; c < 12; c++) {
        const v = 148 + ((r * 19 + c * 31) & 27);
        rect(tw, `rgb(${v},${Math.round(v * 0.56)},${Math.round(v * 0.44)})`, c * 24 + off + 1, y + 1, 22, 6);
      }
    }
    rect(tw, "#d8cab4", 0, 0, 256, 12);
    rect(tw, "#d8cab4", 0, 122, 256, 12);
    for (let r = 0; r < 2; r++) {
      for (let c = 0; c < 4; c++) {
        const wx = c * 64 + 18, wy = r * 128 + 26, lit = (r * 5 + c * 3) % 3 !== 0;
        rect(tw, "#dfd3be", wx - 4, wy - 4, 34, 58);
        rect(tw, lit ? "#f8cf86" : "#28303c", wx, wy, 26, 50);
        rect(twR, "#363636", wx, wy, 26, 50);
        if (lit) rect(twE, "#ffbe64", wx, wy, 26, 50);
        rect(tw, "#d8cab4", wx + 12, wy, 2, 50);
        rect(tw, "#d8cab4", wx, wy + 24, 26, 2);
      }
    }
    return;
  }
  rect(tw, ATLAS_PBR_COLORS.timberPlaster, 0, 0, 256, 256);
  rect(twR, "#cfcfcf", 0, 0, 256, 256);
  for (let i = 0; i < 600; i++) {
    rect(tw, i % 2 === 0 ? "rgba(255,248,236,0.06)" : "rgba(40,28,20,0.06)", (i * 73) % 256, (i * 137) % 256, 3, 3);
  }
  for (let y = 0; y < 256; y += 128) {
    rect(tw, ATLAS_PBR_COLORS.timberBeam, 0, y, 256, 12);
    rect(tw, ATLAS_PBR_COLORS.timberBeam, 0, y + 118, 256, 10);
  }
  for (let x = 0; x < 256; x += 64) rect(tw, ATLAS_PBR_COLORS.timberBeam, x, 0, 10, 256);
  for (let r = 0; r < 2; r++) {
    for (let c = 0; c < 4; c++) {
      const wx = c * 64 + 19, wy = r * 128 + 32, lit = (r * 5 + c * 3) % 3 !== 0;
      rect(tw, ATLAS_PBR_COLORS.windowFrame, wx - 3, wy - 3, 32, 46);
      rect(tw, lit ? ATLAS_PBR_COLORS.windowLit : ATLAS_PBR_COLORS.windowUnlit, wx, wy, 26, 40);
      rect(twR, "#343434", wx, wy, 26, 40);
      if (lit) rect(twE, ATLAS_PBR_COLORS.windowEmissive, wx, wy, 26, 40);
      rect(tw, ATLAS_PBR_COLORS.windowFrame, wx + 12, wy, 2, 40);
      rect(tw, ATLAS_PBR_COLORS.windowFrame, wx, wy + 18, 26, 2);
      rect(twE, ATLAS_PBR_COLORS.emissiveOff, wx + 12, wy, 2, 40);
      rect(twE, ATLAS_PBR_COLORS.emissiveOff, wx, wy + 18, 26, 2);
    }
  }
}

function paintRoofSet(genre: PbrGenre, rf: Ctx, rfB: Ctx, rfR: Ctx): void {
  if (!rf || !rfB || !rfR) return;
  if (genre === "contemporary") {
    rect(rf, "#96989c", 0, 0, 256, 256);
    rect(rfB, "#888888", 0, 0, 256, 256);
    rect(rfR, "#dadada", 0, 0, 256, 256);
    for (let i = 0; i < 900; i++) {
      const gx = (i * 53 + (i >> 3) * 17) % 256, gy = (i * 97 + (i >> 2) * 29) % 256, v = 118 + (i & 47);
      rect(rf, `rgb(${v},${v},${v})`, gx, gy, 3, 3);
      rect(rfB, i % 2 === 0 ? "#c0c0c0" : "#5e5e5e", gx, gy, 2, 2);
    }
    rf.strokeStyle = "rgba(32,36,42,0.38)"; rf.lineWidth = 3; rf.strokeRect(4, 4, 248, 248);
    return;
  }
  if (genre === "scifi") {
    rect(rf, "#526070", 0, 0, 256, 256);
    rect(rfB, "#505050", 0, 0, 256, 256);
    rect(rfR, "#626262", 0, 0, 256, 256);
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const x = c * 32 + (r % 2) * 16, y = r * 32, v = 128 + ((r * 17 + c * 29) & 27);
        rect(rf, `rgb(${Math.round(v * 0.85)},${Math.round(v * 0.94)},${v + 8})`, x + 2, y + 2, 28, 28);
        rect(rfB, "#d4d4d4", x + 2, y + 2, 28, 28);
      }
    }
    return;
  }
  if (genre === "post_apoc") {
    rect(rf, "#7a6658", 0, 0, 256, 256);
    rect(rfB, "#606060", 0, 0, 256, 256);
    rect(rfR, "#c8c8c8", 0, 0, 256, 256);
    for (let p = 0; p < 8; p++) {
      const px = (p % 2) * 128, py = Math.floor(p / 2) * 64;
      rect(rf, p % 3 === 0 ? "#9e5434" : "#847e78", px + 2, py + 2, 124, 60);
      for (let rib = 4; rib < 122; rib += 8) {
        rect(rf, "rgba(28,18,12,0.28)", px + rib, py + 2, 3, 60);
        rect(rfB, "#dcdcdc", px + rib - 3, py + 2, 4, 60);
        rect(rfB, "#363636", px + rib + 1, py + 2, 3, 60);
      }
    }
    return;
  }
  const isHist = genre === "historical", stepY = isHist ? 14 : 16, rows = Math.ceil(256 / stepY);
  rect(rf, isHist ? "#a4acb4" : ATLAS_PBR_COLORS.roofBase, 0, 0, 256, 256);
  rect(rfB, ATLAS_PBR_COLORS.roofBump, 0, 0, 256, 256);
  rect(rfR, isHist ? "#a8a8a8" : "#bdbdbd", 0, 0, 256, 256);
  for (let r = 0; r < rows; r++) {
    const y = r * stepY, off = (r % 2) * 8;
    for (let c = -1; c <= 16; c++) {
      const x = c * 16 + off, v = (isHist ? 196 : 205) + ((r * 19 + c * 23) & 31);
      rect(rf, `rgb(${v},${v},${v})`, x + 1, y + 1, 14, stepY - 3);
      rect(rf, "rgba(20,14,12,0.24)", x, y + stepY - 2, 16, 2);
      rect(rfB, ATLAS_PBR_COLORS.roofTileBump, x + 1, y + 1, 14, stepY - 4);
      rect(rfB, ATLAS_PBR_COLORS.recessBump, x, y + stepY - 3, 16, 3);
    }
  }
}

function paintGroundSet(genre: PbrGenre, cb: Ctx, cbB: Ctx, cbR: Ctx): void {
  if (!cb || !cbB || !cbR) return;
  if (genre === "contemporary") {
    rect(cb, "#484c52", 0, 0, 256, 256);
    rect(cbB, "#888888", 0, 0, 256, 256);
    rect(cbR, "#c4c4c4", 0, 0, 256, 256);
    for (let i = 0; i < 700; i++) {
      const v = 58 + (i & 31);
      rect(cb, `rgb(${v},${v + 2},${v + 5})`, (i * 61) % 256, (i * 113) % 256, 2, 2);
    }
    for (let x = 8; x < 256; x += 48) rect(cb, "#e2c464", x, 124, 24, 8);
    return;
  }
  if (genre === "scifi") {
    rect(cb, "#2b3440", 0, 0, 256, 256);
    rect(cbB, "#424242", 0, 0, 256, 256);
    rect(cbR, "#6c6c6c", 0, 0, 256, 256);
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const cx = c * 32 + (r % 2) * 16, cy = r * 32;
        rect(cb, "#394554", cx + 2, cy + 2, 28, 28);
        rect(cbB, "#cccccc", cx + 3, cy + 3, 26, 26);
      }
    }
    rect(cb, "#3ec8e8", 0, 125, 256, 5);
    return;
  }
  if (genre === "post_apoc") {
    rect(cb, "#544c44", 0, 0, 256, 256);
    rect(cbB, "#969696", 0, 0, 256, 256);
    rect(cbR, "#e6e6e6", 0, 0, 256, 256);
    for (let i = 0; i < 600; i++) {
      const v = 76 + (i & 35);
      rect(cb, `rgb(${v + 12},${v + 4},${v - 6})`, (i * 79) % 256, (i * 131) % 256, 4, 3);
    }
    cb.strokeStyle = "#26201a"; cb.lineWidth = 2.5;
    cbB.strokeStyle = "#181818"; cbB.lineWidth = 3;
    for (let k = 0; k < 12; k++) {
      const sx = (k * 53) % 240, sy = (k * 71) % 240;
      for (const ctx of [cb, cbB]) {
        ctx.beginPath(); ctx.moveTo(sx, sy); ctx.lineTo(sx + 24, sy + 12); ctx.lineTo(sx + 40, sy + 36); ctx.stroke();
      }
    }
    return;
  }
  rect(cb, ATLAS_PBR_COLORS.cobbleBase, 0, 0, 256, 256);
  rect(cbB, ATLAS_PBR_COLORS.recessBump, 0, 0, 256, 256);
  rect(cbR, "#d4d4d4", 0, 0, 256, 256);
  for (let r = 0; r < 16; r++) {
    const off = (r % 2) * 8;
    for (let c = -1; c <= 16; c++) {
      const x = c * 16 + off, y = r * 16, v = (genre === "historical" ? 104 : 92) + ((r * 31 + c * 47) & 31);
      cb.fillStyle = `rgb(${v},${Math.round(v * 0.90)},${Math.round(v * 0.80)})`;
      cb.beginPath(); cb.roundRect(x + 1.5, y + 1.5, 13, 13, 3); cb.fill();
      cbB.fillStyle = ATLAS_PBR_COLORS.cobbleStoneBump;
      cbB.beginPath(); cbB.roundRect(x + 2, y + 2, 12, 12, 3); cbB.fill();
    }
  }
}

function paintWoodPlanks(genre: PbrGenre, wd: Ctx, wdB: Ctx): void {
  if (!wd || !wdB) return;
  rect(wd, genre === "scifi" ? "#3b4654" : genre === "contemporary" ? "#6c6c70" : ATLAS_PBR_COLORS.woodBase, 0, 0, 256, 256);
  rect(wdB, ATLAS_PBR_COLORS.woodBump, 0, 0, 256, 256);
  for (let p = 0; p < 12; p++) {
    const y = Math.floor((p * 256) / 12), ph = Math.ceil(256 / 12), v = 76 + ((p * 29) & 23);
    const fill =
      genre === "scifi" ? `rgb(${Math.round(v * 0.82)},${Math.round(v * 0.94)},${v + 14})`
      : genre === "contemporary" ? `rgb(${v + 28},${v + 28},${v + 30})`
      : genre === "post_apoc" ? `rgb(${v + 14},${Math.round((v + 10) * 0.72)},${Math.round((v + 6) * 0.54)})`
      : `rgb(${v + 18},${Math.round((v + 18) * 0.70)},${Math.round((v + 18) * 0.46)})`;
    rect(wd, fill, 0, y + 1, 256, ph - 2);
    rect(wd, "rgba(22,12,8,0.45)", 0, y, 256, 1.5);
    rect(wdB, ATLAS_PBR_COLORS.woodPlankBump, 0, y + 2, 256, ph - 3);
    rect(wdB, ATLAS_PBR_COLORS.woodSeamBump, 0, y, 256, 2);
  }
}

/** Generate setting-specific tileable procedural PBR textures (diffuse, roughness, bump & window emissive). */
export function createAtlasPbrTextures(setting?: WorldSetting, anisotropy = 4): PbrTextureSet {
  const genre = normalizePbrGenre(setting);
  const [stC, stCtx] = makeCanvas(256), [stBC, stBCtx] = makeCanvas(256), [stRC, stRCtx] = makeCanvas(256);
  paintStoneSet(genre, stCtx, stBCtx, stRCtx);
  const [twC, twCtx] = makeCanvas(256), [twEC, twECtx] = makeCanvas(256), [twRC, twRCtx] = makeCanvas(256);
  paintFacadeSet(genre, twCtx, twECtx, twRCtx);
  const [rfC, rfCtx] = makeCanvas(256), [rfBC, rfBCtx] = makeCanvas(256), [rfRC, rfRCtx] = makeCanvas(256);
  paintRoofSet(genre, rfCtx, rfBCtx, rfRCtx);
  const [wdC, wdCtx] = makeCanvas(256), [wdBC, wdBCtx] = makeCanvas(256);
  paintWoodPlanks(genre, wdCtx, wdBCtx);
  const [cbC, cbCtx] = makeCanvas(256), [cbBC, cbBCtx] = makeCanvas(256), [cbRC, cbRCtx] = makeCanvas(256);
  paintGroundSet(genre, cbCtx, cbBCtx, cbRCtx);

  const stoneDiffuse = makeTex(stC, 2, 2, true, anisotropy);
  const stoneBump = makeTex(stBC, 2, 2, false, anisotropy);
  const stoneRoughness = makeTex(stRC, 2, 2, false, anisotropy);
  const timberWallDiffuse = makeTex(twC, 1, 1, true, anisotropy);
  const timberWallEmissive = makeTex(twEC, 1, 1, true, anisotropy);
  const wallRoughness = makeTex(twRC, 1, 1, false, anisotropy);
  const roofTileDiffuse = makeTex(rfC, 2, 2, true, anisotropy);
  const roofTileBump = makeTex(rfBC, 2, 2, false, anisotropy);
  const roofRoughness = makeTex(rfRC, 2, 2, false, anisotropy);
  const woodPlankDiffuse = makeTex(wdC, 3, 3, true, anisotropy);
  const woodPlankBump = makeTex(wdBC, 3, 3, false, anisotropy);
  const cobbleDiffuse = makeTex(cbC, 4, 4, true, anisotropy);
  const cobbleBump = makeTex(cbBC, 4, 4, false, anisotropy);
  const groundRoughness = makeTex(cbRC, 4, 4, false, anisotropy);

  return {
    setting: genre, stoneDiffuse, stoneBump, stoneRoughness,
    timberWallDiffuse, timberWallEmissive, wallRoughness,
    roofTileDiffuse, roofTileBump, roofRoughness,
    woodPlankDiffuse, woodPlankBump, cobbleDiffuse, cobbleBump, groundRoughness,
    dispose: () => {
      stoneDiffuse.dispose(); stoneBump.dispose(); stoneRoughness.dispose();
      timberWallDiffuse.dispose(); timberWallEmissive.dispose(); wallRoughness.dispose();
      roofTileDiffuse.dispose(); roofTileBump.dispose(); roofRoughness.dispose();
      woodPlankDiffuse.dispose(); woodPlankBump.dispose();
      cobbleDiffuse.dispose(); cobbleBump.dispose(); groundRoughness.dispose();
    },
  };
}
