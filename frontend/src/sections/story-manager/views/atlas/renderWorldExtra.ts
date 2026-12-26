import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, mix, W, type RGB, type Scene } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle, WorldTheme } from "./presets";
import { blur2D, sampleContinuousBiomeColor } from "./worldClimate";
import { BIOME_COLORS, simulateWorld, type WorldSimulation } from "./worldSim";
import { applySculptOps } from "./worldSculpt";
import { drawBiomeDetailStamps, drawCartoStamp, stampPaletteForTheme } from "./worldStamps";
import { drawMapVignette, drawOrnateCompassRose, drawRhumbLines } from "./atlas2dCraft";
import { drawAtlasDegreeFrame } from "./tier3Cartography";
import { NIGHT_BIOME_WASH, PARCHMENT_BIOME_WASH, POLITICAL_REALM_FILLS, drawMountainRange, drawParchmentRhumbLines, drawWoodlandCanopies } from "./renderWorld";

export function renderWorld(scene: Scene, simOverride?: WorldSimulation) {
  const { ctx, palette: p, layers, features, seed, style, theme = "biome", climate = "temperate", seaLevel = "balanced", sculptOps, preview } = scene;
  const worldStyle = (style || "continents") as WorldStyle;
  const worldTheme = theme as WorldTheme;
  const worldClimate = climate as WorldClimate;
  const worldSeaLevel = seaLevel as WorldSeaLevel;
  const parchment = worldTheme === "parchment";
  const isPoliticalTheme = worldTheme === "political";
  const isNight = worldTheme === "night";

  const baseSim =
    simOverride ??
    simulateWorld(
      seed,
      worldStyle,
      preview ? 240 : scene.interactive ? 360 : 960,
      preview ? 150 : scene.interactive ? 225 : 600,
      W,
      H,
      worldClimate,
      worldSeaLevel,
    );
  const cols = baseSim.cols;
  const rows = baseSim.rows;
  const sim = sculptOps && sculptOps.length ? applySculptOps(baseSim, sculptOps) : baseSim;
  const { heights, biome, temp, moisture, realms, seaDist, riverMask, lakeMask, riparian } = sim;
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
  const political = isPoliticalTheme ? Math.max(0.85, opacity("realms")) : features.borders ? opacity("realms") : 0;
  const showRivers = features.rivers && water > 0;
  const showRelief = features.relief && base > 0;
  const realmTints: RGB[] = isPoliticalTheme
    ? POLITICAL_REALM_FILLS
    : [p.green, p.ember, p.water, p.rose, p.gold, p.muted, p.ember, p.water];

  const abyssSea: RGB = isNight ? [16, 20, 32] : parchment ? [178, 166, 144] : isPoliticalTheme ? [166, 184, 194] : [24, 38, 50];
  const deepSea: RGB = isNight ? [22, 28, 44] : parchment ? [192, 180, 156] : isPoliticalTheme ? [182, 198, 208] : [34, 54, 70];
  const shelfSea: RGB = isNight ? [34, 42, 60] : parchment ? [206, 194, 170] : isPoliticalTheme ? [198, 212, 220] : [54, 86, 102];
  const shallowGlow: RGB = isNight ? [52, 60, 78] : parchment ? [218, 206, 182] : isPoliticalTheme ? [216, 226, 232] : [78, 118, 128];
  const riverWater: RGB = isNight ? [68, 92, 116] : parchment ? [108, 118, 116] : isPoliticalTheme ? [126, 156, 174] : [58, 98, 114];
  const riverBank: RGB = isNight ? [42, 34, 30] : parchment ? [116, 98, 76] : [42, 58, 44];
  const riparianGreen: RGB = isNight ? [56, 68, 54] : parchment ? [192, 188, 152] : [86, 124, 74];
  const coastInk: RGB = isNight ? [205, 138, 110] : parchment ? [48, 34, 22] : isPoliticalTheme ? [62, 52, 44] : [26, 20, 16];
  const shadowInk: RGB = isNight ? [12, 9, 8] : parchment ? [66, 48, 32] : [22, 18, 15];
  const sunTint: RGB = isNight ? [222, 178, 138] : parchment ? [246, 238, 218] : [248, 240, 224];
  const ringInk: RGB = isNight ? [205, 138, 110] : parchment ? [96, 76, 52] : sunTint;
  const biomePalette = isNight ? NIGHT_BIOME_WASH : parchment || isPoliticalTheme ? PARCHMENT_BIOME_WASH : BIOME_COLORS;

  const ringScale = cols / 960;

  // Precompute continuous Whittaker land albedo + land-masked spatial ecotone feathering
  // so biome transitions look painterly, geographic, and seamless (never discrete polygon steps,
  // while still honoring manual Biome Brush / Raise Land edits cleanly without ocean bleed!).
  const localR = new Float32Array(count);
  const localG = new Float32Array(count);
  const localB = new Float32Array(count);
  const landW = new Float32Array(count);

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    if (h < 0) continue;
    const col = k % cols;
    const row = (k / cols) | 0;
    const nx = col / Math.max(1, cols - 1);
    const ny = row / Math.max(1, rows - 1);

    // Subtle multi-frequency ecotone dither so vegetation boundaries feather organically
    const ecoWave =
      Math.sin(nx * 46 + ny * 31 + 1.3) * 0.020 +
      Math.cos(nx * 88 - ny * 74 + 2.9) * 0.014;

    const userOverrodeBiome = sim !== baseSim && (biome[k] !== baseSim.biome[k] || baseSim.heights[k] < 0);
    const c: RGB = userOverrodeBiome
      ? (biomePalette[biome[k]] ?? biomePalette[6])
      : sampleContinuousBiomeColor(
          h,
          Math.max(0, Math.min(1, temp[k] + ecoWave * 0.65)),
          Math.max(0, Math.min(1, moisture[k] + ecoWave)),
          biomePalette,
        );

    localR[k] = c[0];
    localG[k] = c[1];
    localB[k] = c[2];
    landW[k] = 1;
  }

  const ecotoneRad = Math.max(2, Math.round(cols / 84));
  const blurR = blur2D(localR, cols, rows, ecotoneRad);
  const blurG = blur2D(localG, cols, rows, ecotoneRad);
  const blurB = blur2D(localB, cols, rows, ecotoneRad);
  const blurW = blur2D(landW, cols, rows, ecotoneRad);

  const elevAt = (k: number) =>
    showRivers ? heights[k] - riparian[k] * 0.048 - riverMask[k] * 0.075 : heights[k];

  for (let k = 0; k < count; k++) {
    const h = heights[k];
    const col = k % cols;
    const row = (k / cols) | 0;
    const left = col > 0 ? k - 1 : k;
    const right = col + 1 < cols ? k + 1 : k;
    const top = row > 0 ? k - cols : k;
    const bottom = row + 1 < rows ? k + cols : k;
    const sea = h < 0;

    const hash = (((col * 73856093) ^ (row * 19349663)) & 255) / 255;
    const grain = (hash - 0.5) * (parchment ? 0.046 : 0.022);

    let rgb: RGB;
    if (sea) {
      const d = seaDist[k] / ringScale;
      const depth = Math.min(1, -h);
      let seaTone =
        d < 22
          ? mix(shallowGlow, shelfSea, d / 22)
          : mix(shelfSea, mix(deepSea, abyssSea, depth), Math.min(1, (d - 22) / 96));

      const onRing = parchment
        ? (d >= 3.2 && d <= 3.9) || (d >= 7.8 && d <= 8.5) || (d >= 13.5 && d <= 14.1) || (d >= 20.5 && d <= 21.1)
        : (d >= 3.6 && d <= 4.5) || (d >= 10.2 && d <= 11.0) || (d >= 19.0 && d <= 19.8);
      if (onRing) {
        const ringAlpha = parchment
          ? (d < 6 ? 0.32 : d < 11 ? 0.20 : d < 16 ? 0.13 : 0.07)
          : (d < 7 ? 0.18 : d < 14 ? 0.11 : 0.05);
        seaTone = mix(seaTone, ringInk, ringAlpha);
      }

      if (contours) {
        const band = 0.22;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) seaTone = mix(seaTone, ringInk, (parchment ? 0.14 : 0.09) * contours);
      }
      seaTone = mix(seaTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain) * (parchment ? 1.1 : 0.6));
      rgb = mix(p.ground, seaTone, water);
    } else {
      const wNorm = blurW[k] > 1e-4 ? 1 / blurW[k] : 1;
      const macroTone: RGB = [blurR[k] * wNorm, blurG[k] * wNorm, blurB[k] * wNorm];
      const crispTone: RGB = [localR[k], localG[k], localB[k]];
      let landTone: RGB = mix(crispTone, macroTone, 0.44);

      // Lush fertile riparian valley greening along carved watersheds
      if (showRivers && riparian[k] > 0.02) {
        landTone = mix(landTone, riparianGreen, riparian[k] * (parchment ? 0.26 : 0.44));
      }

      // Subtle wind-blown sand erg ripples blended smoothly by aridity (never clipped to a hard polygon)
      const desertFactor = Math.max(0, Math.min(1, (0.20 - moisture[k]) * 7.5)) * Math.max(0, Math.min(1, (temp[k] - 0.58) * 5));
      if (desertFactor > 0.02) {
        const dune = Math.sin(col * 0.46 + Math.sin(row * 0.15) * 3.0) * 0.036 * desertFactor;
        landTone = mix(landTone, dune > 0 ? sunTint : shadowInk, Math.abs(dune));
      }

      // Snow caps on the highest alpine peaks (> 0.78)
      if (h > 0.78 && !parchment) {
        landTone = mix(landTone, sunTint, Math.min(0.68, (h - 0.78) * 3.8));
      }

      // Crisp directional NW topographic hillshading
      const dx = elevAt(right) - elevAt(left);
      const dy = elevAt(bottom) - elevAt(top);
      const gain = (preview ? 8 : 21) * (parchment ? 0.72 : 1.06);
      const shade = Math.max(-0.38, Math.min(0.28, (-dx * 0.72 - dy * 0.72) * gain));
      landTone = mix(landTone, shade < 0 ? shadowInk : sunTint, Math.abs(shade));
      landTone = mix(landTone, grain > 0 ? sunTint : shadowInk, Math.abs(grain));

      // Priority-flood inland lakes blended cleanly into highland basins
      if (water > 0 && lakeMask[k] > 0.08) {
        const lDepth = lakeMask[k];
        const lakeEdge =
          lakeMask[left] <= 0.08 || lakeMask[right] <= 0.08 || lakeMask[top] <= 0.08 || lakeMask[bottom] <= 0.08;
        const lakeTone = mix(shallowGlow, riverWater, Math.min(1, 0.35 + lDepth * 0.65));
        landTone = mix(landTone, lakeEdge ? coastInk : lakeTone, (lakeEdge ? 0.52 : 0.88) * water);
      }

      // Carved river water blended directly into the shaded riverbank
      if (showRivers && riverMask[k] > 0.01) {
        const w = riverMask[k];
        if (w < 0.42) {
          landTone = mix(landTone, riverBank, w * 0.62);
        } else {
          const waterBlend = Math.min(1, (w - 0.20) / 0.68);
          landTone = mix(landTone, riverWater, waterBlend * water);
        }
      }

      if (contours) {
        const band = 0.2;
        const onBand =
          Math.floor(h / band) !== Math.floor(heights[left] / band) ||
          Math.floor(h / band) !== Math.floor(heights[top] / band);
        if (onBand) landTone = mix(landTone, shadowInk, 0.22 * contours);
      }

      // Smooth subpixel anti-aliased coastline stroke (eliminates stair-step pixel jaggies)
      const minNeighborH = Math.min(heights[left], heights[right], heights[top], heights[bottom]);
      if (minNeighborH < 0) {
        const edgeSpan = Math.max(0.008, h - minNeighborH);
        const subpixelEdge = Math.max(0, Math.min(1, 1.15 - h / edgeSpan));
        landTone = mix(landTone, coastInk, subpixelEdge * (parchment ? 0.80 : 0.68));
      }

      if (political) {
        const r = realms[k];
        const border =
          (heights[left] >= 0 && realms[left] !== r) ||
          (heights[top] >= 0 && realms[top] !== r);
        const tint = realmTints[r % realmTints.length];
        const fillStrength = isPoliticalTheme ? 0.44 : 0.18;
        landTone = mix(landTone, tint, (border ? 0.88 : fillStrength) * political);
      }

      if (parchment && h < 0.042) {
        landTone = mix(landTone, shadowInk, (0.042 - h) * 2.0);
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

  if ((parchment || isNight) && !preview && water > 0) {
    drawParchmentRhumbLines(ctx, sim, seed, water);
  }

  // Continental-scale hand-inked woodland canopies, biome detail stamps & 3-tier cordillera ranges
  if (showRelief && !preview && !scene.interactive) {
    drawWoodlandCanopies(ctx, sim, seed, parchment || isPoliticalTheme, base);
    drawBiomeDetailStamps(ctx, sim, seed, worldTheme, base);
    drawMountainRange(ctx, sim, seed, parchment || isPoliticalTheme, base);
  }

  // Natural overland trade corridors & unlabeled capital emblems in Political Atlas / Borders mode
  if (political > 0 && !preview && !scene.interactive) {
    ctx.save();
    ctx.globalAlpha *= political;
    if (sim.tradeRoutes?.length) {
      ctx.strokeStyle = isNight ? "rgba(214, 178, 132, 0.42)" : "rgba(68, 44, 28, 0.42)";
      ctx.lineWidth = 1.05;
      ctx.setLineDash([3.5, 3.5]);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      for (const route of sim.tradeRoutes) {
        if (route.length < 2) continue;
        ctx.beginPath();
        ctx.moveTo(route[0][0], route[0][1]);
        for (let r = 1; r < route.length; r++) {
          ctx.lineTo(route[r][0], route[r][1]);
        }
        ctx.stroke();
      }
      ctx.setLineDash([]);
    }
    if (sim.capitals?.length) {
      const capFill = isNight ? AP.c464 : AP.c465;
      const capStroke = isNight ? AP.c466 : AP.c467;
      const capRing = isNight ? "rgba(205, 138, 110, 0.72)" : "rgba(184, 92, 58, 0.65)";
      for (const cap of sim.capitals) {
        const cx = cap.x * W;
        const cy = cap.y * H;
        ctx.fillStyle = capRing;
        ctx.beginPath();
        ctx.arc(cx, cy, 5.2, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = capFill;
        ctx.strokeStyle = capStroke;
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        ctx.arc(cx, cy, 3.0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    }
    ctx.restore();
  }

  // Author-placed vector stamps (from Stamp Brush — 2D only; 3D renders real Three.js meshes!)
  if (sculptOps && sculptOps.length && !preview && !scene.albedo3D) {
    const stampOps = sculptOps
      .filter((op) => op.k === "stamp" && op.st)
      .sort((a, b) => a.y - b.y);
    if (stampOps.length) {
      const stampPal = stampPaletteForTheme(worldTheme);
      for (const op of stampOps) {
        if (!op.st) continue;
        drawCartoStamp(ctx, op.st, op.x * W, op.y * H, Math.max(0.55, op.r * 22), stampPal);
      }
    }
  }

  if (!preview && !scene.interactive) {
    drawRhumbLines(ctx, 88, H - 82, W * 1.15, parchment ? 0.08 : 0.06, parchment ? "92, 68, 42" : "218, 178, 126");
    drawOrnateCompassRose(
      ctx,
      88,
      H - 82,
      30,
      parchment ? "rgba(74, 52, 32, 0.82)" : "rgba(218, 178, 126, 0.78)",
      "rgba(184, 92, 58, 0.92)",
    );
    drawAtlasDegreeFrame(ctx, W, H);
    drawMapVignette(ctx, W, H, parchment ? 0.24 : 0.22);
  }
}
