import { H, W, type Point, type Scene } from "./engine";
import { drawMapVignette } from "./atlas2dCraft";
import { drawLevel4Atmosphere } from "./atlasLevel4Compositor";
import { applyLightingPass2D, type PointLight2D } from "./atlasLighting2d";
import {
  applyWebGL2LightingPass,
  type ShadowSegment2D,
  type WebGL2PointLight,
} from "./atlasWebGL2Lighting";
import {
  environmentStyleOf,
  simulateEnvironment,
  type EnvProp,
  type EnvironmentSimulation,
  type EnvironmentStyle,
} from "./environmentSim";
import { lightingMoodOf, worldSettingOf } from "./mapModel";
import { drawTier3Asset } from "./tier3Assets";
import {
  createPixelAtlasPattern,
  createPixelGroundPattern,
  drawPixelBridge,
  drawPixelRoadPolyline,
  settingToPixelGenre,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import { renderPixelEnvironmentMap } from "./pixelTileMapGenerator";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import {
  l4ContactShadow,
  l4GlowBloom,
  l4StoneBridge34,
  l4TimberBridge34,
} from "./tier3Assets/level4Primitives";
import { createTier3Rng, drawAtlasDegreeFrame } from "./tier3Cartography";

/* ============================================================================
   HearthWrite Atlas — Phase 1 Unified Level 4 Environment & Cavern Renderer
   Single unified pixel-level Albedo + Normal + Emissive -> WebGL2 Lighting:
   - True 3/4 extruded stratified rock cliff faces (zero grey crosshatch!)
   - Organic noise-warped crumbling flagstone ruins inside the same pass
   - Bilinear-sampled smooth SDF & caustic river with wet-stone shorelines
   - Bank-anchored bridges + strictly upright Y-sorted 3/4 props
============================================================================ */

function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

function lerp(a: number, b: number, t: number): number {
  return a + (b - a) * t;
}

function smoothstep(t: number): number {
  return t * t * (3 - 2 * t);
}

function sstep(e0: number, e1: number, x: number): number {
  const t = clamp((x - e0) / (e1 - e0), 0, 1);
  return t * t * (3 - 2 * t);
}

function hash2(ix: number, iy: number, seed = 1337): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(seed, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

function noise2(x: number, y: number, seed = 1337): number {
  const ix = Math.floor(x);
  const iy = Math.floor(y);
  const fx = smoothstep(x - ix);
  const fy = smoothstep(y - iy);
  return lerp(
    lerp(hash2(ix, iy, seed), hash2(ix + 1, iy, seed), fx),
    lerp(hash2(ix, iy + 1, seed), hash2(ix + 1, iy + 1, seed), fx),
    fy,
  );
}

function fbm(x: number, y: number, seed = 1337): number {
  return (
    0.55 * noise2(x, y, seed) +
    0.30 * noise2(x * 2.02, y * 2.02, seed + 73) +
    0.15 * noise2(x * 4.05, y * 4.05, seed + 149)
  );
}

function bilinearSample(grid: Float32Array, cols: number, rows: number, fx: number, fy: number): number {
  const gx = clamp(fx * cols, 0, cols - 1.001);
  const gy = clamp(fy * rows, 0, rows - 1.001);
  const x0 = Math.floor(gx);
  const y0 = Math.floor(gy);
  const x1 = Math.min(cols - 1, x0 + 1);
  const y1 = Math.min(rows - 1, y0 + 1);
  const tx = gx - x0;
  const ty = gy - y0;
  const a = grid[y0 * cols + x0];
  const b = grid[y0 * cols + x1];
  const c = grid[y1 * cols + x0];
  const d = grid[y1 * cols + x1];
  return lerp(lerp(a, b, tx), lerp(c, d, tx), ty);
}

function distSeg(px: number, py: number, ax: number, ay: number, bx: number, by: number): number {
  const dx = bx - ax;
  const dy = by - ay;
  const l2 = dx * dx + dy * dy || 1e-6;
  const t = clamp(((px - ax) * dx + (py - ay) * dy) / l2, 0, 1);
  return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

function pickFrom<T>(arr: readonly T[], hash: number): T {
  return arr[Math.abs(hash) % arr.length];
}

function makeOffscreen(w: number, h: number): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const c = document.createElement("canvas");
  c.width = w;
  c.height = h;
  return c;
}

/**
 * Single unified pixel-level terrain synthesis pass producing BOTH Albedo and
 * tangent-space Normal Map for WebGL2 normal-mapped lighting.
 */
function renderUnifiedTerrainPass(
  aCtx: CanvasRenderingContext2D,
  nCtx: CanvasRenderingContext2D | null,
  sim: EnvironmentSimulation,
  rw: number,
  rh: number,
  seedNum: number,
): void {
  const imgA = aCtx.createImageData(rw, rh);
  const imgN = nCtx ? nCtx.createImageData(rw, rh) : null;
  const dA = imgA.data;
  const dN = imgN ? imgN.data : null;

  const { cols, rows, sdf, waterDist, isSubterranean, style, chambers, riverWidth } = sim;
  const riverHalfW = riverWidth * 0.5;
  const carvedChambers = chambers.filter((ch) => ch.carved);
  const trailPaths = sim.paths.filter((p) => p.kind === "trail" || p.kind === "rail");

  // Biome base ground palettes for outdoor maps
  const outdoorBase: Record<EnvironmentStyle, readonly [number, number, number]> = {
    crystal_grotto: [66, 62, 60],
    mine_network: [68, 62, 56],
    forest_glade: [66, 88, 48],
    mountain_pass: [98, 94, 86],
    desert_oasis: [174, 146, 102],
    battlefield: [82, 74, 62],
    coastline: [88, 96, 66],
    industrial: [84, 82, 78],
  };
  const baseCol = outdoorBase[style] ?? [66, 88, 48];
  const wallHWorld = 38; // 3/4 vertical stratified rock cliff height in world px!

  for (let py = 0; py < rh; py++) {
    const wy = (py / rh) * H;
    const fy = py / rh;
    const fyBelow = Math.min(0.999, (wy + wallHWorld) / H);

    for (let px = 0; px < rw; px++) {
      const wx = (px / rw) * W;
      const fx = px / rw;
      const idx = (py * rw + px) * 4;

      const d = bilinearSample(sdf, cols, rows, fx, fy);
      const wd = bilinearSample(waterDist, cols, rows, fx, fy);
      const rockTex = fbm(wx * 0.032, wy * 0.032, seedNum + 211);
      const fine = fbm(wx * 0.11, wy * 0.11, seedNum + 307);

      let r: number;
      let g: number;
      let b: number;
      let nx = 0;
      let ny = 0;
      let nz = 1.0;

      if (isSubterranean) {
        const dBelow = bilinearSample(sdf, cols, rows, fx, fyBelow);

        if (d < 0) {
          // WALKABLE CAVERN FLOOR OR CAUSTIC SUBTERRANEAN RIVER
          const wallAO = clamp(-d / 32, 0.24, 1.0);
          const rDist = wd - riverHalfW;

          if (rDist < 0) {
            // Subterranean caustic river
            const depth = clamp(-rDist / 36, 0, 1);
            const c1 = fbm(wx * 0.048 + 3, wy * 0.048, seedNum + 601);
            const c2 = fbm(wx * 0.048 - 2, wy * 0.048 + 7, seedNum + 619);
            const caustic = Math.pow(clamp(1 - Math.abs(c1 - c2) * 3.5, 0, 1), 3.0);
            const foam = rDist > -5 ? sstep(-5, 0, rDist) * 0.42 : 0;

            r = (lerp(36, 16, depth) + caustic * 52 + foam * 84) * wallAO;
            g = (lerp(74, 48, depth) + caustic * 102 + foam * 92) * wallAO;
            b = (lerp(98, 76, depth) + caustic * 124 + foam * 90) * wallAO;
            nx = (c1 - 0.5) * 0.42;
            ny = (c2 - 0.5) * 0.42;
            nz = 0.92;
          } else {
            // Unified geological cavern floor (cracked slate strata + mineral grit + damp moss)
            const wet = rDist < 24 ? 1 - sstep(0, 24, rDist) : 0;
            const cracks = Math.abs(fbm(wx * 0.055, wy * 0.055, seedNum + 701) - 0.5);
            const seam = cracks < 0.045 ? (1 - cracks / 0.045) * 0.34 : 0;
            const grit = noise2(wx * 0.28, wy * 0.28, seedNum + 733);
            const pebble = noise2(wx * 0.14, wy * 0.14, seedNum + 751);
            const moss = fbm(wx * 0.022, wy * 0.022, seedNum + 777);
            const mAmt = moss > 0.56 ? (moss - 0.56) * 1.45 : 0;

            let floorR = 64 + (rockTex - 0.5) * 32 + (fine - 0.5) * 18 + (grit - 0.5) * 14 - seam * 26 - mAmt * 16;
            let floorG = 61 + (rockTex - 0.5) * 28 + (fine - 0.5) * 16 + (grit - 0.5) * 12 - seam * 24 + mAmt * 20;
            let floorB = 60 + (rockTex - 0.5) * 26 + (fine - 0.5) * 14 + (grit - 0.5) * 12 - seam * 22 - mAmt * 10;
            let floorNx = (rockTex - 0.5) * 0.48 + (grit - 0.5) * 0.26;
            let floorNy = (fine - 0.5) * 0.48 + (pebble - 0.5) * 0.26;

            // Smoothly height-splatted worn sanctum flagstones (same dark-slate geology, zero hard cutoff!)
            if (carvedChambers.length > 0 && rDist > 8) {
              let bestRn = 2.0;
              for (const ch of carvedChambers) {
                const rn = Math.hypot((wx - ch.x) / (ch.rx * 0.78), (wy - ch.y) / (ch.ry * 0.78));
                if (rn < bestRn) bestRn = rn;
              }
              if (bestRn < 1.05) {
                const tileW = 30;
                const tileH = 22;
                const sxBase = wx + (rockTex - 0.5) * 3.4;
                const syBase = wy + (fine - 0.5) * 3.4;
                const rowIdx = Math.floor(syBase / tileH);
                const sxStag = sxBase + (rowIdx & 1) * (tileW * 0.5);
                const colIdx = Math.floor(sxStag / tileW);
                const slabHash = hash2(colIdx, rowIdx, seedNum + 501);

                // Smooth height-splatted blend so cavern dust & grit creep naturally over outer slabs
                const rawStone = 1 - sstep(0.32, 0.96, bestRn + (rockTex - 0.5) * 0.42);
                const stoneH = rawStone * (0.65 + slabHash * 0.55);
                const gritH = (1 - rawStone) * 0.9 + fine * 0.35;
                const stoneMask = sstep(-0.14, 0.16, stoneH - gritH);

                if (stoneMask > 0.01) {
                  const lu = ((sxStag % tileW) + tileW) % tileW;
                  const lv = ((syBase % tileH) + tileH) % tileH;
                  const edge = Math.min(lu, tileW - lu, lv, tileH - lv);
                  const tVar = (slabHash - 0.5) * 16;
                  // Mortar joints show dark cavern grit/dust underneath!
                  const jointT = edge < 2.2 ? 0.32 : sstep(2.2, 4.2, edge);
                  const slabR = 76 + tVar + (rockTex - 0.5) * 18 - seam * 14;
                  const slabG = 72 + tVar + (rockTex - 0.5) * 16 - seam * 12;
                  const slabB = 69 + tVar + (rockTex - 0.5) * 14 - seam * 10;

                  const blend = stoneMask * jointT;
                  floorR = lerp(floorR * 0.78, slabR, blend);
                  floorG = lerp(floorG * 0.78, slabG, blend);
                  floorB = lerp(floorB * 0.78, slabB, blend);
                  if (edge < 4.0) {
                    floorNx = lerp(floorNx, lu < 4.0 ? -0.38 : tileW - lu < 4.0 ? 0.38 : 0, stoneMask * 0.7);
                    floorNy = lerp(floorNy, lv < 4.0 ? -0.38 : tileH - lv < 4.0 ? 0.38 : 0, stoneMask * 0.7);
                  }
                }
              }
            }

            const wetDim = 1 - wet * 0.28;
            r = floorR * wallAO * wetDim;
            g = floorG * wallAO * wetDim;
            b = floorB * wallAO * wetDim;
            nx = floorNx;
            ny = floorNy;
          }
        } else if (dBelow < 0) {
          // TRUE 3/4 EXTRUDED STRATIFIED ROCK CLIFF FACE!
          let hFrac = 0.5;
          for (let step = 4; step <= wallHWorld; step += 5) {
            if (bilinearSample(sdf, cols, rows, fx, Math.min(0.999, (wy + step) / H)) < 0) {
              hFrac = step / wallHWorld;
              break;
            }
          }
          const strata = Math.sin((wy + rockTex * 16) * 0.32) * 0.5 + 0.5;
          const ridge = fbm(wx * 0.075, wy * 0.025, seedNum + 811);
          const shade = 0.56 + hFrac * 0.46;
          r = (60 + strata * 22 + (ridge - 0.5) * 30) * shade;
          g = (56 + strata * 18 + (ridge - 0.5) * 26) * shade;
          b = (58 + strata * 18 + (ridge - 0.5) * 26) * shade;
          if (d < 3.5) {
            r += 16;
            g += 14;
            b += 14;
          }
          // South-facing stratified cliff normal!
          nx = (ridge - 0.5) * 0.62;
          ny = 0.72 + (strata - 0.5) * 0.22;
          nz = 0.62;
        } else {
          // CUTAWAY SOLID BEDROCK CAP (deep dark slate, ZERO grey crosshatch!)
          const rim = d < 8 ? (1 - d / 8) * 22 : 0;
          r = 15 + rockTex * 9 + rim;
          g = 14 + rockTex * 9 + rim;
          b = 19 + rockTex * 11 + rim;
        }
      } else {
        // OUTDOOR BIOMES — UNIFIED HEIGHT-SPLATTED TERRAIN + CAUSTIC RIVER + DIRT TRAILS!
        const rDist = wd - riverHalfW;
        if (rDist < 0) {
          const depth = clamp(-rDist / 38, 0, 1);
          const c1 = fbm(wx * 0.048, wy * 0.072, seedNum + 601);
          const c2 = fbm(wx * 0.068 + 6, wy * 0.045 - 4, seedNum + 619);
          const caustic = Math.pow(clamp(1 - Math.abs(c1 - c2) * 3.6, 0, 1), 3.0);
          const foam = rDist > -5 ? sstep(-5, 0, rDist) * 0.42 : 0;
          r = lerp(46, 22, depth) + caustic * 44 + foam * 100;
          g = lerp(78, 56, depth) + caustic * 78 + foam * 106;
          b = lerp(88, 76, depth) + caustic * 84 + foam * 96;
          nx = (c1 - 0.5) * 0.42;
          ny = (c2 - 0.5) * 0.42;
          nz = 0.90;
        } else {
          // RICH 5-LAYER HEIGHT-SPLATTED OUTDOOR TERRAIN (rolling hills + meadow/moss biomes + grass blades + textured dirt)
          const hillH = fbm(wx * 0.0085, wy * 0.0085, seedNum + 419);
          const hillHx = fbm((wx + 5) * 0.0085, wy * 0.0085, seedNum + 419);
          const hillHy = fbm(wx * 0.0085, (wy + 5) * 0.0085, seedNum + 419);
          const blades = noise2(wx * 0.42, wy * 0.16, seedNum + 521);
          const clump = fbm(wx * 0.075, wy * 0.075, seedNum + 563);
          const warm = fbm(wx * 0.016, wy * 0.016, seedNum + 541);
          const dampMoss = rDist < 60 ? (1 - sstep(10, 60, rDist)) * 0.65 : 0;
          const grassH = rockTex * 0.5 + clump * 0.3 + blades * 0.2;

          // Sunlit golden-green meadow vs deep shaded woodland moss patches
          const sunPatch = sstep(0.38, 0.68, warm);
          r =
            baseCol[0] +
            (sunPatch - 0.5) * 26 +
            (clump - 0.5) * 24 +
            (blades - 0.5) * 22 +
            (hillH - 0.5) * 18 -
            dampMoss * 14;
          g =
            baseCol[1] +
            (sunPatch - 0.5) * 22 +
            (clump - 0.5) * 28 +
            (blades - 0.5) * 24 +
            (hillH - 0.5) * 18 +
            dampMoss * 10;
          b =
            baseCol[2] -
            (sunPatch - 0.5) * 12 +
            (clump - 0.5) * 14 +
            (blades - 0.5) * 14 -
            dampMoss * 6;

          // Rolling terrain slope + directional grass-blade tangent normals for WebGL2!
          nx = (hillH - hillHx) * 4.5 + (blades - 0.5) * 0.38;
          ny = (hillH - hillHy) * 4.5 + (clump - 0.5) * 0.34;

          // Height-splatted wet mud + pebbled riverbank transition
          if (rDist < 24) {
            const rawM = 1 - sstep(2, 24, rDist);
            const pebble = noise2(wx * 0.22, wy * 0.22, seedNum + 643);
            const bankT = sstep(-0.14, 0.14, rawM + pebble * 0.46 - (1 - rawM + grassH * 0.42));
            const wetEdge = rDist < 8 ? 0.74 + (rDist / 8) * 0.26 : 1.0;
            r = lerp(r, (96 + (pebble - 0.5) * 34 + (fine - 0.5) * 20) * wetEdge, bankT);
            g = lerp(g, (86 + (pebble - 0.5) * 30 + (fine - 0.5) * 18) * wetEdge, bankT);
            b = lerp(b, (70 + (pebble - 0.5) * 24 + (fine - 0.5) * 14) * wetEdge, bankT);
            nx = lerp(nx, (pebble - 0.5) * 0.55, bankT);
            ny = lerp(ny, (fine - 0.5) * 0.55, bankT);
          }

          // Height-splatted worn woodland dirt trails (lighter worn center + gravel + grassy shoulder tufts)
          let minTrail = 999;
          for (const tp of trailPaths) {
            for (let i = 1; i < tp.points.length; i++) {
              const td = distSeg(wx, wy, tp.points[i - 1][0], tp.points[i - 1][1], tp.points[i][0], tp.points[i][1]) - tp.width * 0.62;
              if (td < minTrail) minTrail = td;
            }
          }
          if (minTrail < 16) {
            const rawM = 1 - sstep(-4, 16, minTrail);
            const gravel = noise2(wx * 0.3, wy * 0.3, seedNum + 677);
            const tMask = sstep(-0.14, 0.14, rawM + fine * 0.44 - (1 - rawM + grassH * 0.46));
            // Subtle worn lighter center & darker earth verge
            const centerWorn = sstep(4, -10, minTrail);
            const dirtR = 114 + centerWorn * 16 + (fine - 0.5) * 28 + (gravel - 0.5) * 18;
            const dirtG = 94 + centerWorn * 13 + (fine - 0.5) * 22 + (gravel - 0.5) * 14;
            const dirtB = 68 + centerWorn * 9 + (fine - 0.5) * 16 + (gravel - 0.5) * 10;
            r = lerp(r, dirtR, tMask);
            g = lerp(g, dirtG, tMask);
            b = lerp(b, dirtB, tMask);
            nx = lerp(nx, (gravel - 0.5) * 0.42, tMask);
            ny = lerp(ny, (fine - 0.5) * 0.42, tMask);
          }

          // Smoothly height-splatted mossy stone ruins (grass & moss creep organically over weathered slabs!)
          if (carvedChambers.length > 0 && rDist > 12) {
            for (const ch of carvedChambers) {
              const rn = Math.hypot((wx - ch.x) / (ch.rx * 0.66), (wy - ch.y) / (ch.ry * 0.66));
              if (rn < 1.05) {
                const tileW = 28;
                const tileH = 20;
                const sxBase = wx + (rockTex - 0.5) * 3.0;
                const syBase = wy + (fine - 0.5) * 3.0;
                const rowIdx = Math.floor(syBase / tileH);
                const sxStag = sxBase + (rowIdx & 1) * (tileW * 0.5);
                const colIdx = Math.floor(sxStag / tileW);
                const slabHash = hash2(colIdx, rowIdx, seedNum + 509);

                const rawStone = 1 - sstep(0.28, 0.96, rn + (rockTex - 0.5) * 0.45);
                const stoneMask = sstep(-0.15, 0.16, rawStone * (0.65 + slabHash * 0.55) - ((1 - rawStone) * 0.85 + grassH * 0.42));
                if (stoneMask > 0.01) {
                  const lu = ((sxStag % tileW) + tileW) % tileW;
                  const lv = ((syBase % tileH) + tileH) % tileH;
                  const edge = Math.min(lu, tileW - lu, lv, tileH - lv);
                  const jointT = edge < 2.2 ? 0.18 : sstep(2.2, 4.4, edge);
                  const tVar = (slabHash - 0.5) * 18;
                  const mossTint = clump > 0.55 ? (clump - 0.55) * 0.9 : 0;
                  const slabR = 108 + tVar + (fine - 0.5) * 18 - mossTint * 24;
                  const slabG = 104 + tVar + (fine - 0.5) * 16 + mossTint * 6;
                  const slabB = 90 + tVar + (fine - 0.5) * 14 - mossTint * 18;
                  const blend = stoneMask * jointT;
                  r = lerp(r, slabR, blend);
                  g = lerp(g, slabG, blend);
                  b = lerp(b, slabB, blend);
                }
                break;
              }
            }
          }
        }
      }

      dA[idx] = clamp(r, 8, 245);
      dA[idx + 1] = clamp(g, 10, 245);
      dA[idx + 2] = clamp(b, 10, 245);
      dA[idx + 3] = 255;

      if (dN) {
        const len = Math.hypot(nx, ny, nz) || 1;
        dN[idx] = Math.round(((nx / len) * 0.5 + 0.5) * 255);
        dN[idx + 1] = Math.round(((ny / len) * 0.5 + 0.5) * 255);
        dN[idx + 2] = Math.round(((nz / len) * 0.5 + 0.5) * 255);
        dN[idx + 3] = 255;
      }
    }
  }
  aCtx.putImageData(imgA, 0, 0);
  if (nCtx && imgN) nCtx.putImageData(imgN, 0, 0);
}

/**
 * Hand-crafted micro ground-cover pass (painted grass tufts, fern rosettes,
 * wildflowers, river pebbles, and cavern rubble stones) so the terrain feels
 * rich, tactile, and grounded rather than bare flat noise.
 */
function drawGroundMicroDetails(
  ctx: CanvasRenderingContext2D,
  sim: EnvironmentSimulation,
  rng: () => number,
): void {
  const { cols, rows, sdf, waterDist, riverWidth, isSubterranean, style } = sim;
  const trailPaths = sim.paths.filter((p) => p.kind === "trail" || p.kind === "rail");
  const isNearTrail = (x: number, y: number, pad: number): boolean =>
    trailPaths.some((tp) => {
      for (let i = 1; i < tp.points.length; i++) {
        if (distSeg(x, y, tp.points[i - 1][0], tp.points[i - 1][1], tp.points[i][0], tp.points[i][1]) < tp.width * 0.55 + pad) {
          return true;
        }
      }
      return false;
    });

  ctx.save();
  if (isSubterranean) {
    // Subtle cavern rubble stones, mineral pebbles & damp micro-puddles across walkable floor
    for (let i = 0; i < 150; i++) {
      const x = 18 + rng() * (W - 36);
      const y = 18 + rng() * (H - 36);
      const d = bilinearSample(sdf, cols, rows, x / W, y / H);
      const wd = bilinearSample(waterDist, cols, rows, x / W, y / H);
      if (d > -6 || wd < riverWidth * 0.58) continue;

      const count = 1 + Math.floor(rng() * 3);
      for (let k = 0; k < count; k++) {
        const px = x + (rng() - 0.5) * 14;
        const py = y + (rng() - 0.5) * 10;
        const rx = 2.0 + rng() * 3.8;
        const ry = rx * (0.55 + rng() * 0.25);
        ctx.fillStyle = "rgba(10, 10, 14, 0.36)";
        ctx.beginPath();
        ctx.ellipse(px + 1, py + 1.4, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
        const shade = 54 + Math.floor(rng() * 28);
        ctx.fillStyle = `rgb(${shade}, ${shade - 2}, ${shade + 2})`;
        ctx.beginPath();
        ctx.ellipse(px, py, rx, ry, rng() * Math.PI, 0, Math.PI * 2);
        ctx.fill();
      }
    }
    ctx.restore();
    return;
  }

  // Outdoor biomes: rich grass tufts, ferns, shrubs, wildflowers & riverbank pebbles!
  const isLush = style === "forest_glade" || style === "coastline" || style === "battlefield";
  const count = isLush ? 340 : 190;
  for (let i = 0; i < count; i++) {
    const x = 14 + rng() * (W - 28);
    const y = 14 + rng() * (H - 28);
    const wd = bilinearSample(waterDist, cols, rows, x / W, y / H);
    const rDist = wd - riverWidth * 0.5;
    if (rDist < 2) continue;

    // Pebbles & driftwood along riverbank or road shoulders
    if (rDist < 19 || (isNearTrail(x, y, 7) && !isNearTrail(x, y, -3))) {
      const pCount = 2 + Math.floor(rng() * 3);
      for (let k = 0; k < pCount; k++) {
        const px = x + (rng() - 0.5) * 12;
        const py = y + (rng() - 0.5) * 9;
        const rx = 1.8 + rng() * 3.0;
        const ry = rx * 0.65;
        ctx.fillStyle = "rgba(24, 20, 14, 0.28)";
        ctx.beginPath();
        ctx.ellipse(px + 0.8, py + 1.0, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = rng() < 0.5 ? "#8b8372" : "#6f685a";
        ctx.beginPath();
        ctx.ellipse(px, py, rx, ry, rng() * Math.PI, 0, Math.PI * 2);
        ctx.fill();
      }
      continue;
    }

    if (isNearTrail(x, y, 2)) continue;
    const roll = rng();

    if (isLush && roll < 0.54) {
      // Painted multi-blade grass tuft with soft contact shadow
      const blades = 3 + Math.floor(rng() * 3);
      ctx.fillStyle = "rgba(22, 34, 16, 0.22)";
      ctx.beginPath();
      ctx.ellipse(x, y + 1.5, 6, 2.6, 0, 0, Math.PI * 2);
      ctx.fill();
      for (let b = 0; b < blades; b++) {
        const spread = (b / (blades - 1) - 0.5) * 9;
        const h = 5 + rng() * 5.5;
        ctx.strokeStyle = b % 2 === 0 ? "rgba(44, 68, 30, 0.72)" : "rgba(116, 146, 72, 0.68)";
        ctx.lineWidth = 1.25;
        ctx.lineCap = "round";
        ctx.beginPath();
        ctx.moveTo(x + spread * 0.35, y + 1);
        ctx.quadraticCurveTo(x + spread * 0.65, y - h * 0.55, x + spread, y - h);
        ctx.stroke();
      }
    } else if (isLush && roll < 0.74) {
      // Woodland fern rosette / low bramble shrub
      const fronds = 5 + Math.floor(rng() * 3);
      const rad = 5.5 + rng() * 5.5;
      ctx.fillStyle = "rgba(18, 28, 12, 0.28)";
      ctx.beginPath();
      ctx.ellipse(x + 1, y + 2, rad * 0.9, rad * 0.55, 0, 0, Math.PI * 2);
      ctx.fill();
      for (let f = 0; f < fronds; f++) {
        const a = (f / fronds) * Math.PI * 2 + rng() * 0.4;
        ctx.fillStyle = f % 2 === 0 ? "rgba(52, 84, 38, 0.78)" : "rgba(74, 110, 48, 0.72)";
        ctx.beginPath();
        ctx.ellipse(x + Math.cos(a) * rad * 0.45, y + Math.sin(a) * rad * 0.34, rad * 0.48, rad * 0.22, a, 0, Math.PI * 2);
        ctx.fill();
      }
    } else if (isLush && roll < 0.88) {
      // Sunlit wildflower cluster (tiny buttercup, cream & soft lavender dots)
      const blossoms = 3 + Math.floor(rng() * 4);
      const col = rng() < 0.45 ? "#e6d89a" : rng() < 0.78 ? "#f0ece0" : "#c8b2df";
      for (let f = 0; f < blossoms; f++) {
        const fx = x + (rng() - 0.5) * 14;
        const fy = y + (rng() - 0.5) * 10;
        ctx.fillStyle = "rgba(42, 66, 28, 0.55)";
        ctx.beginPath();
        ctx.arc(fx, fy + 1.2, 2.0, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = col;
        ctx.beginPath();
        ctx.arc(fx, fy, 1.35 + rng() * 0.6, 0, Math.PI * 2);
        ctx.fill();
      }
    } else {
      // Small mossy fieldstone cluster
      const rx = 2.6 + rng() * 3.6;
      const ry = rx * 0.65;
      ctx.fillStyle = "rgba(22, 26, 16, 0.28)";
      ctx.beginPath();
      ctx.ellipse(x + 1, y + 1.4, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = "#7a7768";
      ctx.beginPath();
      ctx.ellipse(x, y, rx, ry, rng() * Math.PI, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  ctx.restore();
}

function drawMinecartRail(ctx: CanvasRenderingContext2D, pts: Point[]): void {
  if (pts.length < 2) return;
  ctx.save();
  ctx.lineCap = "round";
  ctx.strokeStyle = "rgba(74, 52, 34, 0.86)";
  ctx.lineWidth = 2.0;
  for (let i = 1; i < pts.length; i++) {
    const [ax, ay] = pts[i - 1];
    const [bx, by] = pts[i];
    const len = Math.hypot(bx - ax, by - ay);
    const steps = Math.max(1, Math.floor(len / 8));
    const nx = -(by - ay) / (len || 1);
    const ny = (bx - ax) / (len || 1);
    for (let s = 0; s < steps; s++) {
      const t = s / steps;
      const mx = ax + (bx - ax) * t;
      const my = ay + (by - ay) * t;
      ctx.beginPath();
      ctx.moveTo(mx - nx * 5, my - ny * 5);
      ctx.lineTo(mx + nx * 5, my + ny * 5);
      ctx.stroke();
    }
  }
  for (const offset of [-3.2, 3.2]) {
    ctx.beginPath();
    for (let i = 0; i < pts.length; i++) {
      const prev = pts[Math.max(0, i - 1)];
      const next = pts[Math.min(pts.length - 1, i + 1)];
      const dx = next[0] - prev[0];
      const dy = next[1] - prev[1];
      const len = Math.hypot(dx, dy) || 1;
      const rx = pts[i][0] - (dy / len) * offset;
      const ry = pts[i][1] + (dx / len) * offset;
      if (i === 0) ctx.moveTo(rx, ry);
      else ctx.lineTo(rx, ry);
    }
    ctx.strokeStyle = "rgba(18, 22, 28, 0.85)";
    ctx.lineWidth = 2.0;
    ctx.stroke();
    ctx.strokeStyle = "rgba(156, 168, 180, 0.82)";
    ctx.lineWidth = 1.0;
    ctx.stroke();
  }
  ctx.restore();
}

function drawEnvPropUpright(
  ctx: CanvasRenderingContext2D,
  eCtx: CanvasRenderingContext2D | null,
  prop: EnvProp,
  style: EnvironmentStyle,
  seed: string,
  pixelGenre: PixelAtlasGenre,
): void {
  const { x, y, r, kind, tint } = prop;
  const h = Math.round(x * 31 + y * 17 + r * 13);
  const propSeed = `${seed}:${Math.round(x)}:${Math.round(y)}`;

  if (kind === "crystal") {
    drawTier3Asset(ctx, "nat_crystal_cluster", x, y, r * 2.5, 0, propSeed, pixelGenre);
    if (eCtx) {
      const isMag = tint === "secondary";
      l4GlowBloom(
        eCtx,
        x,
        y - r * 0.4,
        r * 2.6,
        isMag ? "rgba(220, 150, 255, 0.92)" : "rgba(130, 248, 255, 0.95)",
        isMag ? "rgba(148, 72, 232, 0.48)" : "rgba(38, 198, 228, 0.52)",
      );
    }
    return;
  }
  if (kind === "campfire") {
    drawTier3Asset(ctx, "nat_campfire", x, y, r * 2.7, 0, propSeed, pixelGenre);
    if (eCtx) {
      l4GlowBloom(eCtx, x, y, r * 3.8, "rgba(255, 226, 130, 1)", "rgba(255, 128, 32, 0.65)");
    }
    return;
  }
  if (kind === "tree") {
    const pool: readonly string[] =
      style === "desert_oasis"
        ? ["nat_palm_fronds", "nat_cactus_cluster"]
        : style === "mountain_pass"
          ? ["nat_pine_conifer", "nat_snow_pine", "nat_birch_grove"]
          : style === "battlefield"
            ? ["nat_dead_snag", "nat_fallen_log"]
            : ["nat_oak_tree", "nat_pine_conifer", "nat_autumn_maple", "nat_birch_grove", "nat_weeping_willow"];
    drawTier3Asset(ctx, pickFrom(pool, h), x, y, r * 2.45, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "boulder") {
    const pool: readonly string[] =
      style === "desert_oasis"
        ? ["nat_sandstone_rock", "nat_scree_pile"]
        : style === "coastline"
          ? ["nat_sea_stack", "nat_moss_boulder"]
          : ["nat_moss_boulder", "nat_sandstone_rock", "nat_scree_pile"];
    drawTier3Asset(ctx, pickFrom(pool, h), x, y, r * 2.2, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "tent") {
    drawTier3Asset(ctx, "nat_camp_tent", x, y, r * 2.4, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "ruin_pillar") {
    drawTier3Asset(ctx, h % 3 === 0 ? "nat_standing_stones" : "nat_ruin_pillars", x, y, r * 2.5, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "mushroom_ring") {
    drawTier3Asset(ctx, "nat_mushroom_ring", x, y, r * 2.3, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "stump") {
    drawTier3Asset(ctx, "nat_ancient_stump", x, y, r * 2.1, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "cairn") {
    drawTier3Asset(ctx, "nat_cairn_marker", x, y, r * 2.1, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "geyser") {
    drawTier3Asset(ctx, "nat_geyser_vent", x, y, r * 2.3, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "lilypad") {
    drawTier3Asset(ctx, "nat_lilypads", x, y, r * 2.2, 0, propSeed, pixelGenre);
    return;
  }
  if (kind === "crate" || kind === "cart") {
    drawTier3Asset(ctx, "fan_cargo_crates", x, y, r * 2.2, 0, propSeed, pixelGenre);
  }
}

export function renderEnvironment(scene: Scene): void {
  const { ctx, seed, preview } = scene;
  const style = environmentStyleOf(scene.style);
  const setting = worldSettingOf(scene.setting);
  const sim = simulateEnvironment(seed, style, setting, preview);
  const mood = lightingMoodOf(scene.lighting || (sim.isSubterranean ? "night" : "golden"));
  const rng = createTier3Rng(`env-l4:${seed}:${style}`);
  const seedNum = Math.floor(rng() * 10000);
  const pixelGenre = settingToPixelGenre(setting);

  // Use the grid-native v2 pixel-art natural generator for outdoor environments!
  if (!sim.isSubterranean && renderPixelEnvironmentMap(ctx, pixelGenre, style, seed)) {
    if (scene.sculptOps?.length) {
      renderBuilderOps2D(ctx, "dungeon", scene.sculptOps, null, {
        sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
      });
    }
    if (!preview) {
      if (mood === "dusk" || mood === "night") {
        ctx.save();
        ctx.fillStyle = mood === "night" ? "rgba(12, 18, 36, 0.34)" : "rgba(42, 24, 38, 0.18)";
        ctx.fillRect(0, 0, W, H);
        ctx.restore();
      }
      drawAtlasDegreeFrame(ctx, W, H);
    }
    return;
  }

  // Offscreen Normal Map + Emissive Bloom buffers for WebGL2 normal-mapped lighting
  const rw = preview ? W >> 1 : W;
  const rh = preview ? H >> 1 : H;
  const terrainC = makeOffscreen(rw, rh);
  const normalC = !preview ? makeOffscreen(W, H) : null;
  const emissiveC = !preview ? makeOffscreen(W, H) : null;
  const tCtx = terrainC?.getContext("2d") ?? null;
  const nCtx = normalC?.getContext("2d") ?? null;
  const eCtx = emissiveC?.getContext("2d") ?? null;

  // 1. Crisp V2 Pixel-Art Outdoor Ground + Water + Trails (or Subterranean Cavern Pass)
  const groundPat = !sim.isSubterranean ? createPixelGroundPattern(ctx, pixelGenre, 64) : null;
  const waterPat = !sim.isSubterranean ? createPixelAtlasPattern(ctx, pixelGenre, "11-water-deep", 40) : null;

  if (!sim.isSubterranean && groundPat && waterPat && tCtx && terrainC) {
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    ctx.fillStyle = groundPat;
    ctx.fillRect(0, 0, W, H);

    // Crisp 2px-quantized river bank + v2 pixel water composite
    const { waterDist, cols, rows, riverWidth } = sim;
    const riverHalfW = riverWidth * 0.5;
    const maskImg = tCtx.createImageData(rw, rh);
    const md = maskImg.data;
    const bankImg = tCtx.createImageData(rw, rh);
    const bd = bankImg.data;
    for (let py = 0; py < rh; py++) {
      const wy = (Math.floor(((py / rh) * H) / 2) * 2) + 1;
      const fy = wy / H;
      for (let px = 0; px < rw; px++) {
        const wx = (Math.floor(((px / rw) * W) / 2) * 2) + 1;
        const fx = wx / W;
        const rDist = bilinearSample(waterDist, cols, rows, fx, fy) - riverHalfW;
        const idx = (py * rw + px) * 4;
        if (rDist < 0) {
          md[idx] = 255; md[idx + 1] = 255; md[idx + 2] = 255; md[idx + 3] = 255;
        } else if (rDist < 8) {
          const rim = rDist < 2.2 ? -22 : 0;
          bd[idx] = clamp(118 + rim, 30, 200);
          bd[idx + 1] = clamp(94 + rim, 26, 180);
          bd[idx + 2] = clamp(66 + rim, 20, 150);
          bd[idx + 3] = 255;
        }
      }
    }
    tCtx.putImageData(bankImg, 0, 0);
    ctx.drawImage(terrainC, 0, 0, W, H);

    tCtx.clearRect(0, 0, rw, rh);
    tCtx.putImageData(maskImg, 0, 0);
    tCtx.globalCompositeOperation = "source-in";
    tCtx.imageSmoothingEnabled = false;
    tCtx.scale(rw / W, rh / H);
    tCtx.fillStyle = waterPat;
    tCtx.fillRect(0, 0, W, H);
    tCtx.setTransform(1, 0, 0, 1, 0, 0);
    tCtx.globalCompositeOperation = "source-over";
    ctx.drawImage(terrainC, 0, 0, W, H);

    // Draw v2 pixel-art trails/roads along sim.paths
    for (const p of sim.paths) {
      if (p.kind === "trail" && p.points.length >= 2) {
        drawPixelRoadPolyline(ctx, pixelGenre, p.points, Math.max(18, p.width * 0.95));
      }
    }
    ctx.restore();
  } else if (tCtx && terrainC) {
    renderUnifiedTerrainPass(tCtx, preview ? null : nCtx, sim, rw, rh, seedNum);
    ctx.drawImage(terrainC, 0, 0, W, H);
    // 1b. Ground-Cover Micro-Detail Layer (subterranean / fallback only)
    if (!preview) {
      drawGroundMicroDetails(ctx, sim, rng);
    }
  } else {
    // Non-DOM fallback (unit tests)
    ctx.fillStyle = sim.isSubterranean ? "#14131a" : "#445a34";
    ctx.fillRect(0, 0, W, H);
  }

  // 2. Minecart Rails (mine_network)
  if (style === "mine_network") {
    for (const p of sim.paths) {
      if (p.kind === "rail") drawMinecartRail(ctx, p.points);
    }
  }

  // 3. Coherent Bank-Anchored V2 Pixel-Art Bridges spanning strictly across river crossings
  for (const p of sim.paths) {
    if (p.kind !== "bridge" || p.points.length < 2) continue;
    const a = p.points[0];
    const b = p.points[p.points.length - 1];
    const cx = (a[0] + b[0]) * 0.5;
    const cy = (a[1] + b[1]) * 0.5;
    const span = Math.max(58, Math.hypot(b[0] - a[0], b[1] - a[1]));
    const ang = Math.atan2(b[1] - a[1], b[0] - a[0]);
    const deckH = Math.max(26, p.width * 0.92);

    if (!drawPixelBridge(ctx, pixelGenre, cx, cy, span, deckH, ang)) {
      ctx.save();
      ctx.translate(cx, cy);
      ctx.rotate(ang);
      if (style === "crystal_grotto" || style === "mountain_pass") {
        l4TimberBridge34(ctx, span, deckH, rng);
      } else {
        l4StoneBridge34(ctx, span, deckH, !preview, rng);
      }
      ctx.restore();
    }
  }

  // 4. Strictly Upright, Y-Sorted 3/4 Environmental Props
  const sortedProps = [...sim.props].sort((a, b) => a.y - b.y);
  for (const prop of sortedProps) {
    drawEnvPropUpright(ctx, eCtx, prop, style, seed, pixelGenre);
  }

  // 5. Glowing Iron Braziers in Subterranean Sanctums (adds focal warm firelight!)
  if (sim.isSubterranean && !preview) {
    for (const ch of sim.chambers) {
      if (ch.role !== "ruin_hall" && ch.role !== "shrine") continue;
      for (const side of [-1, 1]) {
        const bx = ch.x + side * ch.rx * 0.34;
        const by = ch.y + ch.ry * 0.12;
        l4ContactShadow(ctx, bx, by + 6, 12, 6, 0.5);
        ctx.fillStyle = "#262830";
        ctx.strokeStyle = "#0e0f12";
        ctx.lineWidth = 1.2;
        ctx.beginPath();
        ctx.ellipse(bx, by + 2, 10, 6.5, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#ffaa38";
        ctx.beginPath();
        ctx.ellipse(bx, by, 7, 4.5, 0, 0, Math.PI * 2);
        ctx.fill();
        if (eCtx) {
          l4GlowBloom(eCtx, bx, by, 34, "rgba(255, 224, 132, 1)", "rgba(255, 128, 32, 0.65)");
        }
      }
    }
  }

  // 6. WebGL2 Per-Pixel Normal-Mapped Lighting + Soft 2D Raycast Shadows + Bloom
  if (!preview) {
    const glLights: WebGL2PointLight[] = [];
    const fallbackLights: PointLight2D[] = [];
    for (const lt of sim.lights) {
      const col01: readonly [number, number, number] =
        lt.color === "cyan"
          ? [0.22, 0.88, 1.0]
          : lt.color === "magenta"
            ? [0.72, 0.42, 1.0]
            : lt.color === "emerald"
              ? [0.30, 0.92, 0.58]
              : [1.0, 0.56, 0.20];
      glLights.push({
        x: lt.x,
        y: lt.y,
        z: 54,
        radius: lt.radius * 2.6,
        color: col01,
        intensity: sim.isSubterranean ? lt.intensity * 2.15 : lt.intensity * 1.15,
      });
      fallbackLights.push({
        x: lt.x,
        y: lt.y,
        radius: lt.radius * 1.4,
        color: [col01[0] * 255, col01[1] * 255, col01[2] * 255],
        intensity: lt.intensity,
      });
    }

    // Bake author-placed environment/cavern ops BEFORE WebGL2 lighting, atmosphere & vignette
    // so placed tunnels, pools & props receive the exact same lighting and color grade!
    if (scene.sculptOps?.length) {
      renderBuilderOps2D(ctx, "dungeon", scene.sculptOps, null, {
        sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
      });
    }

    // Build light shadow segments only for solid cavern promontories separating chambers
    const shadowSegments: ShadowSegment2D[] = [];
    const usedWebGL = applyWebGL2LightingPass(ctx, W, H, {
      mood,
      lights: glLights,
      shadowSegments,
      normalCanvas: normalC,
      emissiveCanvas: emissiveC,
      shadowFloor: 0.16,
    });
    if (!usedWebGL) {
      applyLightingPass2D(ctx, W, H, mood, fallbackLights);
    }

    drawLevel4Atmosphere(ctx, W, H, mood, fallbackLights, seed, sim.isSubterranean ? "spore" : "warm");
    drawAtlasDegreeFrame(ctx, W, H);
    drawMapVignette(ctx, W, H, sim.isSubterranean ? 0.34 : 0.20);
  }
}
