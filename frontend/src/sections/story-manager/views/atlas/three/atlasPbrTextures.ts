import * as THREE from "three";

export type PbrTextureSet = {
  stoneDiffuse: THREE.CanvasTexture;
  stoneBump: THREE.CanvasTexture;
  timberWallDiffuse: THREE.CanvasTexture;
  timberWallEmissive: THREE.CanvasTexture;
  roofTileDiffuse: THREE.CanvasTexture;
  roofTileBump: THREE.CanvasTexture;
  woodPlankDiffuse: THREE.CanvasTexture;
  woodPlankBump: THREE.CanvasTexture;
  cobbleDiffuse: THREE.CanvasTexture;
  cobbleBump: THREE.CanvasTexture;
  dispose: () => void;
};

function makeCanvas(size = 256): [HTMLCanvasElement, CanvasRenderingContext2D] {
  const c = document.createElement("canvas");
  c.width = size;
  c.height = size;
  const ctx = c.getContext("2d")!;
  return [c, ctx];
}

function makeTex(canvas: HTMLCanvasElement, repeatX = 1, repeatY = 1, srgb = true): THREE.CanvasTexture {
  const tex = new THREE.CanvasTexture(canvas);
  tex.wrapS = THREE.RepeatWrapping;
  tex.wrapT = THREE.RepeatWrapping;
  tex.repeat.set(repeatX, repeatY);
  tex.anisotropy = 4;
  if (srgb) tex.colorSpace = THREE.SRGBColorSpace;
  tex.needsUpdate = true;
  return tex;
}

/** Generate crisp, tileable procedural PBR textures (stone, timber+lit windows, roof shingles, oak planks, cobbles). */
export function createAtlasPbrTextures(): PbrTextureSet {
  // 1. Cut Stone Masonry (Diffuse + Bump)
  const [stC, stCtx] = makeCanvas(256);
  const [stBC, stBCtx] = makeCanvas(256);
  stCtx.fillStyle = "#5b5148";
  stCtx.fillRect(0, 0, 256, 256);
  stBCtx.fillStyle = "#282828";
  stBCtx.fillRect(0, 0, 256, 256);
  const rows = 8;
  const rowH = 256 / rows;
  for (let r = 0; r < rows; r++) {
    const cols = 4;
    const colW = 256 / cols;
    const off = (r % 2) * (colW * 0.5);
    for (let c = -1; c <= cols; c++) {
      const x = c * colW + off;
      const y = r * rowH;
      const tone = 132 + ((r * 37 + c * 53) & 31);
      stCtx.fillStyle = `rgb(${tone}, ${Math.round(tone * 0.91)}, ${Math.round(tone * 0.82)})`;
      stCtx.fillRect(x + 2, y + 2, colW - 4, rowH - 4);
      const bTone = 175 + ((r * 29 + c * 41) & 45);
      stBCtx.fillStyle = `rgb(${bTone}, ${bTone}, ${bTone})`;
      stBCtx.fillRect(x + 2, y + 2, colW - 4, rowH - 4);
    }
  }

  // 2. Half-Timber Medieval Wall + Warm Dusk Glowing Windows (Diffuse + Emissive)
  const [twC, twCtx] = makeCanvas(256);
  const [twEC, twECtx] = makeCanvas(256);
  twCtx.fillStyle = "#b8a995";
  twCtx.fillRect(0, 0, 256, 256);
  twECtx.fillStyle = "#000000";
  twECtx.fillRect(0, 0, 256, 256);

  // Subtle stucco grain
  for (let i = 0; i < 600; i++) {
    const gx = (i * 73) % 256;
    const gy = (i * 137) % 256;
    twCtx.fillStyle = i % 2 === 0 ? "rgba(255,248,236,0.06)" : "rgba(40,28,20,0.06)";
    twCtx.fillRect(gx, gy, 3, 3);
  }
  // Dark oak timber frame grid
  twCtx.fillStyle = "#3b281c";
  for (let y = 0; y < 256; y += 128) {
    twCtx.fillRect(0, y, 256, 12);
    twCtx.fillRect(0, y + 118, 256, 10);
  }
  for (let x = 0; x < 256; x += 64) {
    twCtx.fillRect(x, 0, 10, 256);
  }
  // Warm candlelit & dark mullioned windows
  for (let r = 0; r < 2; r++) {
    for (let c = 0; c < 4; c++) {
      const wx = c * 64 + 19;
      const wy = r * 128 + 32;
      const lit = (r * 5 + c * 3) % 3 !== 0;
      twCtx.fillStyle = "#2b1d14";
      twCtx.fillRect(wx - 3, wy - 3, 32, 46);
      twCtx.fillStyle = lit ? "#f8c776" : "#242a34";
      twCtx.fillRect(wx, wy, 26, 40);
      if (lit) {
        twECtx.fillStyle = "#ffb956";
        twECtx.fillRect(wx, wy, 26, 40);
      }
      // Window cross mullions
      twCtx.fillStyle = "#2b1d14";
      twCtx.fillRect(wx + 12, wy, 2, 40);
      twCtx.fillRect(wx, wy + 18, 26, 2);
      twECtx.fillStyle = "#000000";
      twECtx.fillRect(wx + 12, wy, 2, 40);
      twECtx.fillRect(wx, wy + 18, 26, 2);
    }
  }

  // 3. Clay / Slate Roof Shingles (Diffuse + Bump)
  const [rfC, rfCtx] = makeCanvas(256);
  const [rfBC, rfBCtx] = makeCanvas(256);
  rfCtx.fillStyle = "#c8c2bc";
  rfCtx.fillRect(0, 0, 256, 256);
  rfBCtx.fillStyle = "#707070";
  rfBCtx.fillRect(0, 0, 256, 256);
  for (let r = 0; r < 16; r++) {
    const y = r * 16;
    const off = (r % 2) * 8;
    for (let c = -1; c <= 16; c++) {
      const x = c * 16 + off;
      const v = 205 + ((r * 19 + c * 23) & 31);
      rfCtx.fillStyle = `rgb(${v}, ${v}, ${v})`;
      rfCtx.fillRect(x + 1, y + 1, 14, 13);
      rfCtx.fillStyle = "rgba(20,14,12,0.22)";
      rfCtx.fillRect(x, y + 14, 16, 2);
      rfBCtx.fillStyle = "#d8d8d8";
      rfBCtx.fillRect(x + 1, y + 1, 14, 12);
      rfBCtx.fillStyle = "#303030";
      rfBCtx.fillRect(x, y + 13, 16, 3);
    }
  }

  // 4. Warm Oak Floorboards (Diffuse + Bump)
  const [wdC, wdCtx] = makeCanvas(256);
  const [wdBC, wdBCtx] = makeCanvas(256);
  wdCtx.fillStyle = "#5c402a";
  wdCtx.fillRect(0, 0, 256, 256);
  wdBCtx.fillStyle = "#909090";
  wdBCtx.fillRect(0, 0, 256, 256);
  for (let p = 0; p < 12; p++) {
    const y = Math.floor((p * 256) / 12);
    const ph = Math.ceil(256 / 12);
    const v = 76 + ((p * 29) & 23);
    wdCtx.fillStyle = `rgb(${v + 18}, ${Math.round((v + 18) * 0.70)}, ${Math.round((v + 18) * 0.46)})`;
    wdCtx.fillRect(0, y + 1, 256, ph - 2);
    wdCtx.fillStyle = "rgba(22, 12, 8, 0.45)";
    wdCtx.fillRect(0, y, 256, 1.5);
    wdBCtx.fillStyle = "#c8c8c8";
    wdBCtx.fillRect(0, y + 2, 256, ph - 3);
    wdBCtx.fillStyle = "#323232";
    wdBCtx.fillRect(0, y, 256, 2);
  }

  // 5. Cobblestone Plazas (Diffuse + Bump)
  const [cbC, cbCtx] = makeCanvas(256);
  const [cbBC, cbBCtx] = makeCanvas(256);
  cbCtx.fillStyle = "#3b322b";
  cbCtx.fillRect(0, 0, 256, 256);
  cbBCtx.fillStyle = "#303030";
  cbBCtx.fillRect(0, 0, 256, 256);
  for (let r = 0; r < 16; r++) {
    const off = (r % 2) * 8;
    for (let c = -1; c <= 16; c++) {
      const x = c * 16 + off;
      const y = r * 16;
      const v = 92 + ((r * 31 + c * 47) & 31);
      cbCtx.fillStyle = `rgb(${v}, ${Math.round(v * 0.90)}, ${Math.round(v * 0.80)})`;
      cbCtx.beginPath();
      cbCtx.roundRect(x + 1.5, y + 1.5, 13, 13, 3);
      cbCtx.fill();
      cbBCtx.fillStyle = "#cccccc";
      cbBCtx.beginPath();
      cbBCtx.roundRect(x + 2, y + 2, 12, 12, 3);
      cbBCtx.fill();
    }
  }

  const stoneDiffuse = makeTex(stC, 2, 2, true);
  const stoneBump = makeTex(stBC, 2, 2, false);
  const timberWallDiffuse = makeTex(twC, 1, 1, true);
  const timberWallEmissive = makeTex(twEC, 1, 1, true);
  const roofTileDiffuse = makeTex(rfC, 2, 2, true);
  const roofTileBump = makeTex(rfBC, 2, 2, false);
  const woodPlankDiffuse = makeTex(wdC, 3, 3, true);
  const woodPlankBump = makeTex(wdBC, 3, 3, false);
  const cobbleDiffuse = makeTex(cbC, 4, 4, true);
  const cobbleBump = makeTex(cbBC, 4, 4, false);

  return {
    stoneDiffuse,
    stoneBump,
    timberWallDiffuse,
    timberWallEmissive,
    roofTileDiffuse,
    roofTileBump,
    woodPlankDiffuse,
    woodPlankBump,
    cobbleDiffuse,
    cobbleBump,
    dispose: () => {
      stoneDiffuse.dispose();
      stoneBump.dispose();
      timberWallDiffuse.dispose();
      timberWallEmissive.dispose();
      roofTileDiffuse.dispose();
      roofTileBump.dispose();
      woodPlankDiffuse.dispose();
      woodPlankBump.dispose();
      cobbleDiffuse.dispose();
      cobbleBump.dispose();
    },
  };
}
