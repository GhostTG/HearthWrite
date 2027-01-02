import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W, type Scene } from "./engine";
import { drawMapVignette } from "./atlas2dCraft";
import { drawLevel4Atmosphere } from "./atlasLevel4Compositor";
import { applyLightingPass2D, applyPixelMapLighting, type PointLight2D } from "./atlasLighting2d";
import { applyWebGL2LightingPass, type ShadowSegment2D, type WebGL2PointLight } from "./atlasWebGL2Lighting";
import { environmentStyleOf, simulateEnvironment } from "./environmentSim";
import { lightingMoodOf, worldSettingOf } from "./mapModel";
import { createPixelAtlasPattern, createPixelGroundPattern, drawPixelBridge, drawPixelRoadPolyline, settingToPixelGenre } from "./atlasPixelAtlasLoader";
import { renderPixelEnvironmentMap } from "./pixelTileMapGenerator";
import { renderPixelCavernMap } from "./pixelTileMapCavern";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import { l4ContactShadow, l4GlowBloom, l4StoneBridge34, l4TimberBridge34 } from "./tier3Assets/level4Primitives";
import { createTier3Rng, drawAtlasDegreeFrame } from "./tier3Cartography";
import { bilinearSample, clamp, drawEnvPropUpright, drawGroundMicroDetails, drawMinecartRail, getPooledOffscreen, renderUnifiedTerrainPass } from "./renderEnvironment";

let pooledMaskImg: ImageData | null = null;
let pooledBankImg: ImageData | null = null;
let pooledOutdoorW = 0;
let pooledOutdoorH = 0;

export function renderEnvironment(scene: Scene): void {
  const { ctx, seed, preview } = scene;
  const style = environmentStyleOf(scene.style);
  const setting = worldSettingOf(scene.setting);
  const isSubterranean = style === "crystal_grotto" || style === "mine_network";
  const mood = lightingMoodOf(scene.lighting || (isSubterranean ? "night" : "golden"));
  const pixelGenre = settingToPixelGenre(setting);

  // Use the grid-native v4.5 pixel-art generator BEFORE computing the 64,000-cell fallback SDF!
  const pixelEnvLights: WebGL2PointLight[] = [];
  const renderedPixel = isSubterranean
    ? renderPixelCavernMap(ctx, style, seed, pixelEnvLights, scene.sculptOps)
    : renderPixelEnvironmentMap(ctx, pixelGenre, style, seed, pixelEnvLights, scene.sculptOps);
  if (renderedPixel) {
    if (scene.sculptOps?.length) {
      renderBuilderOps2D(ctx, "dungeon", scene.sculptOps, null, {
        sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
      });
    }
    if (!preview) {
      applyPixelMapLighting(ctx, W, H, mood, pixelEnvLights, { isSubterranean });
      drawAtlasDegreeFrame(ctx, W, H);
      if (isSubterranean) {
        drawMapVignette(ctx, W, H, 0.24);
      }
    }
    return;
  }

  const sim = simulateEnvironment(seed, style, setting, preview);
  const rng = createTier3Rng(`env-l4:${seed}:${style}`);
  const seedNum = Math.floor(rng() * 10000);

  // Pooled offscreen Terrain, Normal Map & Emissive Bloom buffers for WebGL2 normal-mapped lighting
  const rw = preview ? W >> 1 : W;
  const rh = preview ? H >> 1 : H;
  const terrainC = getPooledOffscreen("env:terrain", rw, rh);
  const normalC = !preview ? getPooledOffscreen("env:normal", W, H) : null;
  const emissiveC = !preview ? getPooledOffscreen("env:emissive", W, H) : null;
  const tCtx = terrainC?.getContext("2d") ?? null;
  const nCtx = normalC?.getContext("2d") ?? null;
  const eCtx = emissiveC?.getContext("2d") ?? null;
  if (tCtx) {
    tCtx.setTransform(1, 0, 0, 1, 0, 0);
    tCtx.globalCompositeOperation = "source-over";
    tCtx.clearRect(0, 0, rw, rh);
  }
  if (nCtx) nCtx.clearRect(0, 0, W, H);
  if (eCtx) eCtx.clearRect(0, 0, W, H);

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
    if (pooledOutdoorW !== rw || pooledOutdoorH !== rh || !pooledMaskImg || !pooledBankImg) {
      pooledMaskImg = tCtx.createImageData(rw, rh);
      pooledBankImg = tCtx.createImageData(rw, rh);
      pooledOutdoorW = rw;
      pooledOutdoorH = rh;
    } else {
      pooledMaskImg.data.fill(0);
      pooledBankImg.data.fill(0);
    }
    const maskImg = pooledMaskImg;
    const md = maskImg.data;
    const bankImg = pooledBankImg;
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
    ctx.fillStyle = sim.isSubterranean ? AP.c364 : AP.c365;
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
        ctx.fillStyle = AP.c366;
        ctx.strokeStyle = AP.c367;
        ctx.lineWidth = 1.2;
        ctx.beginPath();
        ctx.ellipse(bx, by + 2, 10, 6.5, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = AP.c368;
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
