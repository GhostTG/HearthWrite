import { H, mix, W, type RGB, type Scene } from "./engine";
import type { WorldStyle } from "./presets";
import { BIOME_COLORS, simulateWorld } from "./worldSim";

export function renderWorld(scene: Scene) {
  const { ctx, palette: p, layers, features, seed, style, preview } = scene;
  const worldStyle = (style || "continents") as WorldStyle;
  const cols = preview ? 280 : 960;
  const rows = Math.round((cols * H) / W);
  const sim = simulateWorld(seed, worldStyle, cols, rows, W, H);
  const { heights, ridges, biome, realms, seaDist, riverMask, riparian } = sim;
  const count = cols * rows;

  const raster = document.createElement("canvas");
  raster.width = cols;
  raster.height = rows;
  const rc = raster.getContext("2d");
  if (!rc) throw new Error("Atlas terrain canvas unavailable");
  const img = rc.createImageData(cols, rows);
  const data = img.data;

  const opacity = (id: "terrain" | "water" | "grid" | "realms") =>
    layers[id].visible ? layers[id].opacity : 0;
  const base = opacity("terrain");
  const water = opacity("water");
  const contours = features.contours ? (layers.grid.visible ? layers.grid.opacity : 1) : 0;
  const political = features.borders ? opacity("realms") : 0;
  const showRivers = features.rivers && water > 0;
  const showRelief = features.relief && base > 0;
  const realmTints: RGB[] = [p.green, p.ember, p.water, p.rose, p.gold, p.muted];

  const abyssSea: RGB = [24, 38, 50];
  const deepSea: RGB = [34, 54, 70];
  const shelfSea: RGB = [54, 86, 102];
  const shallowGlow: RGB = [78, 118, 128];
  const riverWater: RGB = [58, 98, 114];
  const riverBank: RGB = [42, 58, 44];
  const riparianGreen: RGB = [86, 124, 74];
  const coastInk: RGB = [26, 20, 16];
  const shadowInk: RGB = [22, 18, 15];
  const sunTint: RGB = [248, 240, 224];
  const forestCanopy: RGB = [42, 68, 44];

  const ringScale = preview ? 0.35 : 1;

  // Helper to get effective elevation (with carved river valleys when rivers are enabled)
  const elevAt = (k: number) =>
    showRivers ? heights[k] - riparian[k] * 0.055 - riverMask[k] * 0.08 : heights[k];

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    // Fine organic hash for parchment tooth & integrated woodland/rock texture
    const hash = (((col * 73856093) ^ (row * 19349663)) & 255) / 255;
    const grain = (hash - 0.5) * 0.024;

    let rgb: RGB;
    if (sea) {
      const d = seaDist[k] / ringScale;
      const depth = Math.min(1, -h);
      let seaTone =
        d < 24
          ? mix(shallowGlow, shelfSea, d / 24)
          : mix(shelfSea, mix(deepSea, abyssSea, depth), Math.min(1, (d - 24) / 96));

      const onRing =
        (d >= 4.0 && d <= 5.0) ||
        (d >= 11.0 && d <= 11.9) ||
        (d >= 20.5 && d <= 21.3);
      if (onRing) {
        seaTone = mix(seaTone, sunTint, d < 8 ? 0.2 : d < 16 ? 0.12 : 0.06);
      }

      if (contours) {
        const band = 0.22;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) seaTone = mix(seaTone, sunTint, 0.09 * contours);
      }
      rgb = mix(p.ground, seaTone, water);
    } else {
      const b0 = BIOME_COLORS[biome[k]] ?? BIOME_COLORS[6];
      const bL = heights[left] >= 0 ? (BIOME_COLORS[biome[left]] ?? b0) : b0;
      const bR = heights[right] >= 0 ? (BIOME_COLORS[biome[right]] ?? b0) : b0;
      const bT = heights[top] >= 0 ? (BIOME_COLORS[biome[top]] ?? b0) : b0;
      const bB = heights[bottom] >= 0 ? (BIOME_COLORS[biome[bottom]] ?? b0) : b0;
      let landTone: RGB = [
        b0[0] * 0.52 + (bL[0] + bR[0] + bT[0] + bB[0]) * 0.12,
        b0[1] * 0.52 + (bL[1] + bR[1] + bT[1] + bB[1]) * 0.12,
        b0[2] * 0.52 + (bL[2] + bR[2] + bT[2] + bB[2]) * 0.12,
      ];

      // Lush fertile riparian valley greening along carved rivers (blends rivers organically into deserts & plains!)
      if (showRivers && riparian[k] > 0.02) {
        landTone = mix(landTone, riparianGreen, riparian[k] * 0.52);
      }

      // Subtle wind-blown sand dunes in desert biome
      if (biome[k] === 9) {
        const dune = Math.sin(col * 0.34 + Math.sin(row * 0.11) * 3.2) * 0.04;
        landTone = mix(landTone, dune > 0 ? sunTint : shadowInk, Math.abs(dune));
      }

      // Integrated organic forest canopy texture & craggy alpine rock relief (part of the terrain, NOT pasted icons!)
      if (showRelief) {
        const b = biome[k];
        if ((b === 3 || b === 4 || b === 5) && h > 0.04 && h < 0.58) {
          // Dappled micro-canopy shading directly in the woodland terrain
          const canopyWave = Math.sin(col * 0.72 + Math.cos(row * 0.58) * 1.9) * Math.cos(row * 0.68 - Math.sin(col * 0.52) * 1.7);
          if (canopyWave > 0.18) {
            landTone = mix(landTone, forestCanopy, (canopyWave - 0.18) * 0.45);
          } else if (canopyWave < -0.25) {
            landTone = mix(landTone, sunTint, (-canopyWave - 0.25) * 0.14);
          }
        }
        // Crisp rocky alpine ridge strata on tectonic spines
        if (h > 0.62 || ridges[k] > 0.38) {
          const rockStrength = Math.min(1, Math.max((h - 0.62) * 3.2, (ridges[k] - 0.38) * 2.1));
          const crag = Math.sin((col - row) * 0.48 + h * 18) * 0.16 * rockStrength;
          landTone = mix(landTone, crag > 0 ? sunTint : shadowInk, Math.abs(crag));
        }
      }

      // Snow caps on the highest alpine peaks (> 0.80)
      if (h > 0.8) {
        landTone = mix(landTone, sunTint, Math.min(0.72, (h - 0.8) * 4.4));
      }

      // Crisp directional NW topographic hillshading (amplified when relief is on, plus carved river valley shadows!)
      const dx = elevAt(right) - elevAt(left);
      const dy = elevAt(bottom) - elevAt(top);
      const gain = (preview ? 8 : 22) * (showRelief ? 1.45 : 1.0);
      const shade = Math.max(-0.42, Math.min(0.32, (-dx * 0.72 - dy * 0.72) * gain));
      landTone = mix(landTone, shade < 0 ? shadowInk : sunTint, Math.abs(shade));
      landTone = mix(landTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain));

      // Carved river water blended directly into the shaded riverbank
      if (showRivers && riverMask[k] > 0.01) {
        const w = riverMask[k];
        if (w < 0.45) {
          landTone = mix(landTone, riverBank, w * 0.7);
        } else {
          const waterBlend = Math.min(1, (w - 0.25) / 0.65);
          landTone = mix(landTone, riverWater, waterBlend * water);
        }
      }

      if (contours) {
        const band = 0.2;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, shadowInk, 0.24 * contours);
      }

      const isCoast =
        heights[left] < 0 || heights[right] < 0 || heights[top] < 0 || heights[bottom] < 0;
      if (isCoast) {
        landTone = mix(landTone, coastInk, 0.8);
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        landTone = mix(landTone, realmTints[r], (border ? 0.88 : 0.18) * political);
      }

      rgb = mix(p.ground, landTone, base);
    }

    const idx = k * 4;
    data[idx] = rgb[0];
    data[idx + 1] = rgb[1];
    data[idx + 2] = rgb[2];
    data[idx + 3] = 255;
  }

  rc.putImageData(img, 0, 0);
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = "high";
  ctx.drawImage(raster, 0, 0, W, H);
}
