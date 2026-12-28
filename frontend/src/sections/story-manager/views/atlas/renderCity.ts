import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, layer, W, type Scene } from "./engine";
import { drawMapVignette } from "./atlas2dCraft";
import { applyLightingPass2D } from "./atlasLighting2d";
import { applyWebGL2LightingPass } from "./atlasWebGL2Lighting";
import { drawLevel4Atmosphere, getLevel4Pattern } from "./atlasLevel4Compositor";
import { lightingMoodOf, worldSettingOf } from "./mapModel";
import type { CityStyle } from "./presets";
import { l4BroadleafTree, l4ContactShadow, l4GlowBloom, l4PineTree } from "./tier3Assets/level4Primitives";
import { createTier3Rng, drawAtlasDegreeFrame } from "./tier3Cartography";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import { createPixelAtlasPattern, createPixelGroundPattern, drawBuildingTransitionDecals, drawPixelAtlasSprite, drawPixelBridge, drawPixelRoadPolyline, drawPixelTiledSegment, ensureGenreLoaded, quantizeCompassDir, settingToPixelGenre, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import { renderPixelCityMap } from "./pixelTileMapGenerator";
import * as CT from "./renderCityTheme";
export { getCityTheme } from "./renderCityTheme";
import { drawQuayAnchoredPier, drawSeamlessCobbleBridge } from "./renderCityBuildings";
import { renderCityUrbanPass } from "./renderCityUrbanPass";
export { themeForSetting, type BuildingFacing, type BuildingLot, type CityTheme } from "./renderCityTheme";
export { drawCrenellatedTower, drawCurtainWallSegment, drawMarketPlazaFeatures, drawQuayAnchoredPier, drawRimWorldBuilding, drawSeamlessCobbleBridge } from "./renderCityBuildings";
const { COMPASS_TO_RAD, buildingFacingToCompass, clamp, lerp, smoothstep, sstep, hash2, noise2, fbm, distToSegment, nearestRoadFacingInfo, distToPolyline, pointInPolygon, distToPolygonEdge, isBlockedByUserOps, themeForSetting, makeOffscreen, renderCityTerrainPass, drawCropField } = CT;
type PolyRoad = CT.PolyRoad; type BuildingLot = CT.BuildingLot; type BridgeSpan = CT.BridgeSpan; type PierAnchor = CT.PierAnchor; type WallSeg = CT.WallSeg; type CropField = CT.CropField;
void AP; void H; void W; void drawMapVignette; void applyLightingPass2D; void applyWebGL2LightingPass; void drawLevel4Atmosphere; void getLevel4Pattern; void lightingMoodOf; void worldSettingOf; void l4BroadleafTree; void l4ContactShadow; void l4GlowBloom; void l4PineTree; void createTier3Rng; void drawAtlasDegreeFrame; void renderBuilderOps2D; void createPixelAtlasPattern; void createPixelGroundPattern; void drawBuildingTransitionDecals; void drawPixelAtlasSprite; void drawPixelBridge; void drawPixelRoadPolyline; void drawPixelTiledSegment; void quantizeCompassDir; void settingToPixelGenre; void renderPixelCityMap; void COMPASS_TO_RAD; void buildingFacingToCompass; void clamp; void lerp; void smoothstep; void sstep; void hash2; void noise2; void fbm; void distToSegment; void nearestRoadFacingInfo; void distToPolyline; void pointInPolygon; void distToPolygonEdge; void isBlockedByUserOps; void themeForSetting; void makeOffscreen; void renderCityTerrainPass; void drawCropField;

export function renderCity(scene: Scene): void {
  layer(scene, "terrain", () => {
    renderCityInner(scene);
  });
}

function renderCityInner(scene: Scene): void {
  const { ctx, seed, style, preview } = scene;
  const cityStyle = (style || "river_port") as CityStyle;
  const setting = worldSettingOf(scene.setting);
  const mood = lightingMoodOf(scene.lighting || "golden");
  const rng = createTier3Rng(`city-l4-v2:${seed}:${cityStyle}:${setting}`);
  // Warm up RNG so similar seeds diverge immediately
  for (let i = 0; i < 6; i++) rng();
  const seedNum = Math.floor(rng() * 10000);
  const theme = themeForSetting(setting, rng);
  const isNightOrDusk = mood === "night" || mood === "dusk";
  const pixelGenre: PixelAtlasGenre = settingToPixelGenre(scene.setting);

  // Use the grid-native v2 pixel-art urban generator whenever the genre atlas is loaded!
  if (renderPixelCityMap(ctx, pixelGenre, cityStyle, seed)) {
    if (scene.sculptOps?.length) {
      renderBuilderOps2D(ctx, "city", scene.sculptOps, null, {
        sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
      });
    }
    if (!preview) {
      // Keep pixel-art maps flat and even on day/golden (avoid radial dome/hill illusion);
      // apply only a subtle uniform atmospheric tint for dusk/night moods.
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

  // While the pixel atlas is actively downloading/decoding in the browser, hold a clean
  // terrain ground plane instead of flashing the legacy non-pixel procedural city renderer!
  if (!preview && ensureGenreLoaded(pixelGenre)?.status === "loading") {
    const holdPat = createPixelGroundPattern(ctx, pixelGenre, 64);
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    ctx.fillStyle = holdPat ?? AP.c355;
    ctx.fillRect(0, 0, W, H);
    ctx.restore();
    drawAtlasDegreeFrame(ctx, W, H);
    return;
  }

  // Seed-varied macro center & flip so regenerating the SAME style yields genuinely different layouts!
  const hubX = Math.round(W * (0.42 + rng() * 0.16));
  const hubY = Math.round(H * (0.42 + rng() * 0.16));
  const phase = rng() * Math.PI * 2;

  // =========================================================================
  // 1. MORPHOLOGY-SPECIFIC WATER & TOPOGRAPHY FUNCTIONS
  // =========================================================================
  let waterDistFn: (wx: number, wy: number) => number = () => 999;
  let hillCenter: { x: number; y: number } | null = null;

  // Shared morphology parameters
  const roads: PolyRoad[] = [];
  const bridges: BridgeSpan[] = [];
  const piers: PierAnchor[] = [];
  const wallSegs: WallSeg[] = [];
  const towers: Array<{ x: number; y: number; r: number }> = [];
  const plazas: Array<{ x: number; y: number; r: number; stalls: boolean }> = [];
  const cropFields: CropField[] = [];
  const lots: BuildingLot[] = [];
  const wallPoly: Array<[number, number]> = [];
  const terraceRings: Array<{ cx: number; cy: number; rx: number; ry: number }> = [];
  const lampPoints: Array<[number, number]> = [];

  if (cityStyle === "river_port") {
    // 3 distinct river orientations per seed: East bank, West bank, or sweeping Horizontal/Diagonal river!
    const riverMode = Math.floor(rng() * 3);
    const rHalfW = 34 + Math.round(rng() * 10);
    if (riverMode < 2) {
      const onLeft = riverMode === 1;
      const baseX = onLeft ? W * (0.22 + rng() * 0.10) : W * (0.66 + rng() * 0.12);
      const slope = (rng() - 0.5) * 0.24;
      const rX = (y: number) => baseX + (y - H * 0.5) * slope + Math.sin(y * 0.0085 + phase) * 20;
      waterDistFn = (wx, wy) => Math.abs(wx - rX(wy)) - rHalfW;

      const uLeft = onLeft ? Math.round(baseX + rHalfW + 58) : 78 + Math.round(rng() * 24);
      const uRight = onLeft ? W - 78 - Math.round(rng() * 24) : Math.round(baseX - rHalfW - 42);
      const aveY = Math.round(H * (0.42 + rng() * 0.18));
      const aveX = Math.round(uLeft + (uRight - uLeft) * (0.42 + rng() * 0.18));

      roads.push(
        { pts: [[0, aveY], [W, aveY]], width: 26 },
        { pts: [[aveX, 0], [aveX, H]], width: 24 },
      );
      // Quay promenade along riverbank
      const bankSide = onLeft ? 1 : -1;
      const quayPts: Array<[number, number]> = [];
      for (let y = 0; y <= H; y += 24) quayPts.push([rX(y) + bankSide * (rHalfW + 17), y]);
      roads.push({ pts: quayPts, width: 18 });

      plazas.push({ x: aveX, y: aveY, r: 42, stalls: true });
      bridges.push({ cx: rX(aveY), cy: aveY, span: rHalfW * 2 + 24, width: 26, angle: 0 });
      // Optional second bridge on larger seeds
      if (rng() < 0.55) {
        const b2Y = aveY > H * 0.5 ? aveY - 175 : aveY + 175;
        if (b2Y > 64 && b2Y < H - 64) {
          roads.push({ pts: [[uLeft, b2Y], [W - 30, b2Y]], width: 16 });
          bridges.push({ cx: rX(b2Y), cy: b2Y, span: rHalfW * 2 + 22, width: 18, angle: 0 });
        }
      }
      for (const py of [aveY - 105, aveY + 110]) {
        if (py > 48 && py < H - 48) {
          piers.push({ bx: rX(py) + bankSide * (rHalfW + 3), by: py, dirX: -bankSide, dirY: 0, len: 24 });
        }
      }

      // L-shaped curtain wall anchored to river quay
      const wallTopY = 82 + Math.round(rng() * 24);
      const wallOuterX = onLeft ? uRight : uLeft;
      const wallQuayX = Math.round(rX(wallTopY) + bankSide * (rHalfW + 14));
      const xMin = Math.min(wallOuterX, wallQuayX);
      const xMax = Math.max(wallOuterX, wallQuayX);
      wallSegs.push(
        { x1: xMin, y1: wallTopY, x2: aveX - 24, y2: wallTopY },
        { x1: aveX + 24, y1: wallTopY, x2: xMax, y2: wallTopY },
        { x1: wallOuterX, y1: wallTopY, x2: wallOuterX, y2: aveY - 24 },
        { x1: wallOuterX, y1: aveY + 24, x2: wallOuterX, y2: H - 14 },
      );
      towers.push(
        { x: wallOuterX, y: wallTopY, r: 15 },
        { x: wallQuayX, y: wallTopY, r: 15 },
        { x: aveX - 24, y: wallTopY, r: 13 },
        { x: aveX + 24, y: wallTopY, r: 13 },
        { x: wallOuterX, y: aveY - 24, r: 13 },
        { x: wallOuterX, y: aveY + 24, r: 13 },
      );
      lampPoints.push([aveX, wallTopY], [wallOuterX, aveY], [rX(aveY), aveY]);
    } else {
      // Sweeping Horizontal / Diagonal S-Curve River splitting North & South City Banks!
      const baseY = H * (0.44 + rng() * 0.14);
      const slope = (rng() - 0.5) * 0.22;
      const rY = (x: number) => baseY + (x - W * 0.5) * slope + Math.sin(x * 0.007 + phase) * 26;
      waterDistFn = (wx, wy) => Math.abs(wy - rY(wx)) - rHalfW;

      const b1X = Math.round(W * (0.32 + rng() * 0.10));
      const b2X = Math.round(W * (0.64 + rng() * 0.10));
      roads.push(
        { pts: [[b1X, 0], [b1X, H]], width: 24 },
        { pts: [[b2X, 0], [b2X, H]], width: 20 },
      );
      const qN: Array<[number, number]> = [];
      const qS: Array<[number, number]> = [];
      for (let x = 0; x <= W; x += 24) {
        qN.push([x, rY(x) - rHalfW - 16]);
        qS.push([x, rY(x) + rHalfW + 16]);
      }
      roads.push({ pts: qN, width: 16 }, { pts: qS, width: 16 });
      bridges.push(
        { cx: b1X, cy: rY(b1X), span: rHalfW * 2 + 24, width: 24, angle: Math.PI * 0.5 },
        { cx: b2X, cy: rY(b2X), span: rHalfW * 2 + 22, width: 20, angle: Math.PI * 0.5 },
      );
      plazas.push({ x: b1X, y: Math.max(96, rY(b1X) - rHalfW - 92), r: 38, stalls: true });
      for (const px of [W * 0.16, W * 0.49, W * 0.84]) {
        piers.push({ bx: px, by: rY(px) - rHalfW - 3, dirX: 0, dirY: 1, len: 22 });
      }
      lampPoints.push([b1X, rY(b1X)], [b2X, rY(b2X)]);
    }
  } else if (cityStyle === "walled_radial") {
    // TRUE ORGANIC MEDIEVAL WALLED RING CITY (6–8 sided polygonal curtain wall + radial spokes!)
    const sides = 6 + Math.floor(rng() * 3);
    const rx = 250 + rng() * 55;
    const ry = 195 + rng() * 36;
    const rotOff = rng() * Math.PI * 2;
    for (let i = 0; i < sides; i++) {
      const a = rotOff + (i / sides) * Math.PI * 2;
      const radMod = 0.88 + rng() * 0.22;
      wallPoly.push([
        Math.round(clamp(hubX + Math.cos(a) * rx * radMod, 58, W - 58)),
        Math.round(clamp(hubY + Math.sin(a) * ry * radMod, 48, H - 48)),
      ]);
    }
    plazas.push({ x: hubX, y: hubY, r: 44, stalls: true });
    // Inner concentric ring road (62% radius)
    const ringPts: Array<[number, number]> = [];
    for (let i = 0; i <= 24; i++) {
      const a = (i / 24) * Math.PI * 2;
      ringPts.push([hubX + Math.cos(a) * rx * 0.56, hubY + Math.sin(a) * ry * 0.56]);
    }
    roads.push({ pts: ringPts, width: 16 });

    // Pick 3–4 gate walls & run radial spoke avenues from central plaza straight through gatehouses to map edge!
    const gateCount = 3 + (rng() < 0.5 ? 1 : 0);
    const gateIndices = new Set<number>();
    for (let g = 0; g < gateCount; g++) {
      gateIndices.add(Math.floor((g * sides) / gateCount));
    }
    for (let i = 0; i < sides; i++) {
      const a = wallPoly[i];
      const b = wallPoly[(i + 1) % sides];
      towers.push({ x: a[0], y: a[1], r: 14 });
      if (gateIndices.has(i)) {
        const gx = (a[0] + b[0]) * 0.5;
        const gy = (a[1] + b[1]) * 0.5;
        const dx = b[0] - a[0];
        const dy = b[1] - a[1];
        const len = Math.hypot(dx, dy) || 1;
        const ux = dx / len;
        const uy = dy / len;
        wallSegs.push(
          { x1: a[0], y1: a[1], x2: gx - ux * 20, y2: gy - uy * 20 },
          { x1: gx + ux * 20, y1: gy + uy * 20, x2: b[0], y2: b[1] },
        );
        towers.push({ x: gx - ux * 20, y: gy - uy * 20, r: 12 }, { x: gx + ux * 20, y: gy + uy * 20, r: 12 });
        const outDirX = gx - hubX;
        const outDirY = gy - hubY;
        const outLen = Math.hypot(outDirX, outDirY) || 1;
        roads.push({
          pts: [
            [hubX, hubY],
            [gx, gy],
            [gx + (outDirX / outLen) * 520, gy + (outDirY / outLen) * 520],
          ],
          width: 22,
        });
        lampPoints.push([gx, gy]);
      } else {
        wallSegs.push({ x1: a[0], y1: a[1], x2: b[0], y2: b[1] });
      }
    }
  } else if (cityStyle === "coastal_bay") {
    // 4 distinct coastal orientations per seed: South bay, North bay, East harbor, West harbor!
    const coastSide = Math.floor(rng() * 4);
    const coastPos = coastSide < 2 ? H * (0.64 + rng() * 0.12) : W * (0.66 + rng() * 0.10);
    const curveAmp = 22 + rng() * 16;

    if (coastSide === 0) {
      // South Harbor Bay
      const cY = (x: number) => coastPos + Math.sin(x * 0.0065 + phase) * curveAmp;
      waterDistFn = (wx, wy) => cY(wx) - wy;
      const qPts: Array<[number, number]> = [];
      for (let x = 0; x <= W; x += 24) qPts.push([x, cY(x) - 17]);
      roads.push({ pts: qPts, width: 18 });
      const avX = Math.round(W * (0.36 + rng() * 0.28));
      const avY = Math.round(coastPos * 0.48);
      roads.push({ pts: [[avX, 0], [avX, cY(avX) - 16]], width: 24 }, { pts: [[0, avY], [W, avY]], width: 22 });
      plazas.push({ x: avX, y: avY, r: 40, stalls: true });
      for (const f of [0.20, 0.42, 0.64, 0.82]) {
        const px = W * f;
        piers.push({ bx: px, by: cY(px) - 3, dirX: 0, dirY: 1, len: 28 + Math.round(rng() * 10) });
      }
      // Harbor seawall bastion + north wall
      const wTop = 76;
      const wL = 74;
      const wR = W - 74;
      wallSegs.push(
        { x1: wL, y1: wTop, x2: avX - 24, y2: wTop },
        { x1: avX + 24, y1: wTop, x2: wR, y2: wTop },
        { x1: wL, y1: wTop, x2: wL, y2: avY - 22 },
        { x1: wL, y1: avY + 22, x2: wL, y2: cY(wL) - 14 },
      );
      towers.push(
        { x: wL, y: wTop, r: 14 }, { x: wR, y: wTop, r: 14 },
        { x: wL, y: cY(wL) - 14, r: 15 },
        { x: avX - 24, y: wTop, r: 12 }, { x: avX + 24, y: wTop, r: 12 },
      );
    } else if (coastSide === 1) {
      // North Harbor Bay
      const topCoast = H * (0.24 + rng() * 0.12);
      const cY = (x: number) => topCoast + Math.sin(x * 0.0065 + phase) * curveAmp;
      waterDistFn = (wx, wy) => wy - cY(wx);
      const qPts: Array<[number, number]> = [];
      for (let x = 0; x <= W; x += 24) qPts.push([x, cY(x) + 17]);
      roads.push({ pts: qPts, width: 18 });
      const avX = Math.round(W * (0.36 + rng() * 0.28));
      const avY = Math.round(topCoast + (H - topCoast) * 0.52);
      roads.push({ pts: [[avX, cY(avX) + 16], [avX, H]], width: 24 }, { pts: [[0, avY], [W, avY]], width: 22 });
      plazas.push({ x: avX, y: avY, r: 40, stalls: true });
      for (const f of [0.22, 0.46, 0.72]) {
        const px = W * f;
        piers.push({ bx: px, by: cY(px) + 3, dirX: 0, dirY: -1, len: 28 + Math.round(rng() * 10) });
      }
    } else {
      // East or West Curved Ocean Cove!
      const isEast = coastSide === 2;
      const cxEdge = isEast ? W * (0.68 + rng() * 0.08) : W * (0.24 + rng() * 0.08);
      const cX = (y: number) => cxEdge + Math.sin(y * 0.008 + phase) * curveAmp;
      waterDistFn = (wx, wy) => (isEast ? cX(wy) - wx : wx - cX(wy));
      const dir = isEast ? 1 : -1;
      const qPts: Array<[number, number]> = [];
      for (let y = 0; y <= H; y += 24) qPts.push([cX(y) - dir * 17, y]);
      roads.push({ pts: qPts, width: 18 });
      const avX = Math.round(isEast ? cxEdge * 0.52 : cxEdge + (W - cxEdge) * 0.48);
      const avY = Math.round(H * (0.40 + rng() * 0.20));
      roads.push(
        { pts: [[isEast ? 0 : cX(avY) + 16, avY], [isEast ? cX(avY) - 16 : W, avY]], width: 24 },
        { pts: [[avX, 0], [avX, H]], width: 22 },
      );
      plazas.push({ x: avX, y: avY, r: 40, stalls: true });
      for (const f of [0.22, 0.50, 0.78]) {
        const py = H * f;
        piers.push({ bx: cX(py) - dir * 3, by: py, dirX: dir, dirY: 0, len: 28 + Math.round(rng() * 10) });
      }
    }
  } else if (cityStyle === "crossroads") {
    // OPEN RURAL VILLAGE — Winding country roads, fenced crop fields, small brook, NO city walls!
    const hasBrook = rng() < 0.72;
    const brookX = W * (rng() < 0.5 ? 0.20 + rng() * 0.10 : 0.72 + rng() * 0.10);
    const bX = (y: number) => brookX + Math.sin(y * 0.011 + phase) * 28;
    if (hasBrook) {
      waterDistFn = (wx, wy) => Math.abs(wx - bX(wy)) - 18;
    }

    // Winding diagonal country roads meeting at the village green
    const r1: Array<[number, number]> = [];
    const r2: Array<[number, number]> = [];
    const yStart1 = H * (0.25 + rng() * 0.50);
    const yEnd1 = H * (0.25 + rng() * 0.50);
    const xStart2 = W * (0.25 + rng() * 0.50);
    const xEnd2 = W * (0.25 + rng() * 0.50);
    for (let i = 0; i <= 16; i++) {
      const t = i / 16;
      r1.push([t * W, lerp(yStart1, yEnd1, t) + Math.sin(t * Math.PI) * (hubY - lerp(yStart1, yEnd1, t))]);
      r2.push([lerp(xStart2, xEnd2, t) + Math.sin(t * Math.PI) * (hubX - lerp(xStart2, xEnd2, t)), t * H]);
    }
    roads.push({ pts: r1, width: 20, isDirt: true }, { pts: r2, width: 18, isDirt: true });
    plazas.push({ x: hubX, y: hubY, r: 30, stalls: false });

    if (hasBrook) {
      // Find crossing of road 1 over brook
      for (const [rx, ry] of r1) {
        if (Math.abs(rx - bX(ry)) < 18) {
          bridges.push({ cx: bX(ry), cy: ry, span: 54, width: 20, angle: 0 });
          break;
        }
      }
    }

    // 4–6 fenced farmland crop fields around the village outskirts!
    for (let f = 0; f < 16 && cropFields.length < 5; f++) {
      const fw = 84 + Math.round(rng() * 58);
      const fh = 64 + Math.round(rng() * 44);
      const fx = Math.round(36 + rng() * (W - fw - 72));
      const fy = Math.round(36 + rng() * (H - fh - 72));
      const fcx = fx + fw * 0.5;
      const fcy = fy + fh * 0.5;
      if (Math.hypot(fcx - hubX, fcy - hubY) < 115) continue;
      if (waterDistFn(fcx, fcy) < Math.max(fw, fh) * 0.6 + 18) continue;
      if (roads.some((rd) => distToPolyline(fcx, fcy, rd.pts) < Math.max(fw, fh) * 0.55 + 14)) continue;
      if (cropFields.some((o) => Math.abs(fcx - (o.x + o.w * 0.5)) < (fw + o.w) * 0.55 && Math.abs(fcy - (o.y + o.h * 0.5)) < (fh + o.h) * 0.55)) continue;
      cropFields.push({ x: fx, y: fy, w: fw, h: fh, seed: f * 17 });
    }
  } else if (cityStyle === "canal_city") {
    // INTERLOCKING VENICE / AMSTERDAM MULTI-CANAL ISLANDS (2–3 crossing canals + 4–6 arched bridges!)
    const c1X = Math.round(W * (0.28 + rng() * 0.10));
    const c2X = Math.round(W * (0.64 + rng() * 0.10));
    const cY = Math.round(H * (0.44 + rng() * 0.16));
    const cW = 22;
    const x1Curve = (y: number) => c1X + Math.sin(y * 0.008 + phase) * 14;
    const x2Curve = (y: number) => c2X + Math.cos(y * 0.007 + phase) * 14;
    const yCurve = (x: number) => cY + Math.sin(x * 0.007 + phase) * 16;

    waterDistFn = (wx, wy) =>
      Math.min(Math.abs(wx - x1Curve(wy)) - cW, Math.abs(wx - x2Curve(wy)) - cW, Math.abs(wy - yCurve(wx)) - cW);

    // Cobble promenades flanking both sides of the canals + crossing streets with 5 arched bridges!
    const roadTopY = Math.round(cY * 0.48);
    const roadBotY = Math.round(cY + (H - cY) * 0.52);
    const midX = Math.round((c1X + c2X) * 0.5);
    roads.push(
      { pts: [[0, roadTopY], [W, roadTopY]], width: 20 },
      { pts: [[0, roadBotY], [W, roadBotY]], width: 20 },
      { pts: [[midX, 0], [midX, H]], width: 22 },
    );
    plazas.push({ x: midX, y: roadTopY, r: 36, stalls: true });

    // 5 arched cobble canal bridges cleanly connecting all 6 canal islands!
    bridges.push(
      { cx: x1Curve(roadTopY), cy: roadTopY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: x2Curve(roadTopY), cy: roadTopY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: x1Curve(roadBotY), cy: roadBotY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: x2Curve(roadBotY), cy: roadBotY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: midX, cy: yCurve(midX), span: cW * 2 + 22, width: 22, angle: Math.PI * 0.5 },
    );
    // Moored canal boats & small timber landings
    piers.push(
      { bx: x1Curve(cY - 85) + cW + 3, by: cY - 85, dirX: -1, dirY: 0, len: 14 },
      { bx: x2Curve(cY + 85) - cW - 3, by: cY + 85, dirX: 1, dirY: 0, len: 14 },
    );
    for (const br of bridges) lampPoints.push([br.cx, br.cy]);
  } else if (cityStyle === "planned_grid") {
    // ROMAN / COLONIAL MULTI-BLOCK ORTHOGONAL BOULEVARD GRID + CENTRAL CIVIC PARK SQUARE!
    const vCount = 3 + (rng() < 0.5 ? 1 : 0);
    const hCount = 2 + (rng() < 0.5 ? 1 : 0);
    const vXs: number[] = [];
    const hYs: number[] = [];
    const padX = 74;
    const padY = 62;
    for (let i = 0; i < vCount; i++) vXs.push(Math.round(padX + ((W - padX * 2) * (i + 0.5)) / vCount));
    for (let j = 0; j < hCount; j++) hYs.push(Math.round(padY + ((H - padY * 2) * (j + 0.5)) / hCount));

    const mainVx = vXs[Math.floor(vCount / 2)];
    const mainHy = hYs[Math.floor(hCount / 2)];
    for (const vx of vXs) roads.push({ pts: [[vx, 0], [vx, H]], width: vx === mainVx ? 26 : 18 });
    for (const hy of hYs) roads.push({ pts: [[0, hy], [W, hy]], width: hy === mainHy ? 26 : 18 });
    plazas.push({ x: mainVx, y: mainHy, r: 46, stalls: true });
    lampPoints.push([mainVx, mainHy]);
  } else if (cityStyle === "hillside") {
    // STEPPED HILLSIDE TERRACE CITADEL — Wide concentric stone retaining terraces + switchback approach!
    hillCenter = { x: hubX, y: hubY };
    const ringDefs = [
      { rx: 145, ry: 108 },
      { rx: 275, ry: 204 },
    ];
    for (const rd of ringDefs) {
      terraceRings.push({ cx: hubX, cy: hubY, rx: rd.rx, ry: rd.ry });
      const pts: Array<[number, number]> = [];
      for (let i = 0; i <= 28; i++) {
        const a = (i / 28) * Math.PI * 2;
        pts.push([hubX + Math.cos(a) * (rd.rx - 14), hubY + Math.sin(a) * (rd.ry - 12)]);
      }
      roads.push({ pts, width: 15 });
    }
    const a1 = rng() * Math.PI;
    const a2 = a1 + Math.PI;
    roads.push(
      { pts: [[hubX, hubY], [hubX + Math.cos(a1) * 760, hubY + Math.sin(a1) * 620]], width: 18 },
      { pts: [[hubX, hubY], [hubX + Math.cos(a2) * 760, hubY + Math.sin(a2) * 620]], width: 18 },
    );
    lots.push({ x: hubX - 48, y: hubY - 36, w: 96, h: 72, kind: "keep", orient: "h" });
    lampPoints.push([hubX, hubY]);
  } else if (cityStyle === "fortress") {
    // STAR-BASTION FORTRESS CITADEL — Caustic Defensive Moat + Star Curtain Wall + Causeways + Central Keep!
    const points = 5 + Math.floor(rng() * 3); // 5, 6, or 7-point star fort!
    const outerRx = 250 + rng() * 32;
    const outerRy = 188 + rng() * 24;
    const moatW = 30;
    const rot = rng() * Math.PI * 2;
    for (let i = 0; i < points; i++) {
      const a = rot + (i / points) * Math.PI * 2;
      wallPoly.push([hubX + Math.cos(a) * outerRx, hubY + Math.sin(a) * outerRy]);
    }
    // Caustic moat ring strictly outside the polygonal fortress curtain wall!
    waterDistFn = (wx, wy) => {
      const inside = pointInPolygon(wx, wy, wallPoly);
      const edgeD = distToPolygonEdge(wx, wy, wallPoly);
      if (inside) return Math.max(12, edgeD + 12);
      // Moat sits between 10px and 10+moatW outside the wall
      const moatCenter = 10 + moatW * 0.5;
      return Math.abs(edgeD - moatCenter) - moatW * 0.5;
    };

    // Draw curtain wall + heavy bastion towers + 2 fortified drawbridge causeways!
    const gateA = 0;
    const gateB = Math.floor(points / 2);
    for (let i = 0; i < points; i++) {
      const a = wallPoly[i];
      const b = wallPoly[(i + 1) % points];
      towers.push({ x: a[0], y: a[1], r: 17 });
      if (i === gateA || i === gateB) {
        const gx = (a[0] + b[0]) * 0.5;
        const gy = (a[1] + b[1]) * 0.5;
        const dx = b[0] - a[0];
        const dy = b[1] - a[1];
        const len = Math.hypot(dx, dy) || 1;
        const ux = dx / len;
        const uy = dy / len;
        wallSegs.push(
          { x1: a[0], y1: a[1], x2: gx - ux * 22, y2: gy - uy * 22 },
          { x1: gx + ux * 22, y1: gy + uy * 22, x2: b[0], y2: b[1] },
        );
        towers.push({ x: gx - ux * 22, y: gy - uy * 22, r: 14 }, { x: gx + ux * 22, y: gy + uy * 22, r: 14 });
        const nx = gx - hubX;
        const ny = gy - hubY;
        const nl = Math.hypot(nx, ny) || 1;
        const bx = gx + (nx / nl) * (10 + moatW * 0.5);
        const by = gy + (ny / nl) * (10 + moatW * 0.5);
        bridges.push({ cx: bx, cy: by, span: moatW + 26, width: 22, angle: Math.atan2(ny, nx) });
        roads.push({ pts: [[hubX, hubY], [gx, gy], [gx + (nx / nl) * 480, gy + (ny / nl) * 480]], width: 20 });
        lampPoints.push([gx, gy]);
      } else {
        wallSegs.push({ x1: a[0], y1: a[1], x2: b[0], y2: b[1] });
      }
    }
    // Inner fortified central Keep/Donjon in the bailey!
    lots.push({ x: hubX - 56, y: hubY - 42, w: 112, h: 84, kind: "keep", orient: "h" });
    lampPoints.push([hubX, hubY]);
  } else {
    // DENSE METROPOLITAN — Wall-to-wall 4×3 urban blocks, grand boulevards + diagonal avenue & twin plazas!
    const vXs = [150, 360, 590, 800].map((v) => Math.round(v + (rng() - 0.5) * 36));
    const hYs = [145, 315, 470].map((v) => Math.round(v + (rng() - 0.5) * 30));
    for (const vx of vXs) roads.push({ pts: [[vx, 0], [vx, H]], width: vx === vXs[1] || vx === vXs[2] ? 24 : 18 });
    for (const hy of hYs) roads.push({ pts: [[0, hy], [W, hy]], width: hy === hYs[1] ? 26 : 18 });
    // Sweeping diagonal metropolitan boulevard
    const diagFlip = rng() < 0.5;
    roads.push({
      pts: diagFlip ? [[0, 60], [W, H - 60]] : [[0, H - 60], [W, 60]],
      width: 22,
    });
    plazas.push(
      { x: vXs[1], y: hYs[1], r: 42, stalls: true },
      { x: vXs[2], y: hYs[0], r: 32, stalls: false },
    );
    lampPoints.push([vXs[1], hYs[1]], [vXs[2], hYs[0]]);
  }

  // =========================================================================
  // 2. RENDER CRISP V2 PIXEL-ART GROUND + PIXEL WATER + STONE QUAY PASS
  // =========================================================================
  const rw = preview ? W >> 1 : W;
  const rh = preview ? H >> 1 : H;
  const terrainC = makeOffscreen(rw, rh);
  const normalC = !preview ? makeOffscreen(W, H) : null;
  const tCtx = terrainC?.getContext("2d") ?? null;
  const nCtx = normalC?.getContext("2d") ?? null;

  const groundPat = createPixelGroundPattern(ctx, pixelGenre, 64);
  const waterPat = createPixelAtlasPattern(ctx, pixelGenre, "11-water-deep", 40);

  if (groundPat && waterPat && tCtx && terrainC) {
    // 1) Crisp v2 pixel-art grass/ground across entire map
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    ctx.fillStyle = groundPat;
    ctx.fillRect(0, 0, W, H);

    // 2) Build crisp 2px-quantized water + stone quay mask
    const maskImg = tCtx.createImageData(rw, rh);
    const md = maskImg.data;
    const quayImg = tCtx.createImageData(rw, rh);
    const qd = quayImg.data;
    for (let py = 0; py < rh; py++) {
      const wy = (Math.floor(((py / rh) * H) / 2) * 2) + 1;
      for (let px = 0; px < rw; px++) {
        const wx = (Math.floor(((px / rw) * W) / 2) * 2) + 1;
        const wDist = waterDistFn(wx, wy);
        const idx = (py * rw + px) * 4;
        if (wDist < 0) {
          md[idx] = 255; md[idx + 1] = 255; md[idx + 2] = 255; md[idx + 3] = 255;
        } else if (wDist < 9) {
          const blk = (Math.floor(wx / 12) + Math.floor(wy / 12)) & 1;
          const rim = wDist < 2.2 ? -34 : wDist > 6.5 ? 18 : 0;
          const base = (blk ? 116 : 106) + rim;
          qd[idx] = clamp(base + 4, 24, 220);
          qd[idx + 1] = clamp(base, 24, 220);
          qd[idx + 2] = clamp(base - 8, 20, 210);
          qd[idx + 3] = 255;
        }
      }
    }
    // Draw stone quay edges first
    tCtx.putImageData(quayImg, 0, 0);
    ctx.drawImage(terrainC, 0, 0, W, H);

    // Composite tiled v2 pixel water strictly inside water mask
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
    ctx.restore();
  } else if (tCtx && terrainC) {
    renderCityTerrainPass(tCtx, preview ? null : nCtx, rw, rh, theme, seedNum, waterDistFn, hillCenter);
    ctx.drawImage(terrainC, 0, 0, W, H);
  } else {
    ctx.fillStyle = AP.c355;
    ctx.fillRect(0, 0, W, H);
  }

  // Draw hillside stepped stone terrace retaining walls on terrain before roads!
  if (terraceRings.length > 0) {
    ctx.save();
    for (let i = terraceRings.length - 1; i >= 0; i--) {
      const tr = terraceRings[i];
      ctx.strokeStyle = "rgba(10, 12, 10, 0.35)";
      ctx.lineWidth = 10;
      ctx.beginPath();
      ctx.ellipse(tr.cx, tr.cy + 4, tr.rx, tr.ry, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = theme.wallFace;
      ctx.lineWidth = 7;
      ctx.beginPath();
      ctx.ellipse(tr.cx, tr.cy + 2, tr.rx, tr.ry, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = theme.wallTop;
      ctx.lineWidth = 4;
      ctx.beginPath();
      ctx.ellipse(tr.cx, tr.cy, tr.rx, tr.ry, 0, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.restore();
  }

  // Draw rural crop fields before roads
  for (const cf of cropFields) drawCropField(ctx, cf);

  // =========================================================================
  // 3. CRISP V2 PIXEL-ART ROADS & MARKET PLAZAS
  // =========================================================================
  const cobblePat = createPixelAtlasPattern(ctx, pixelGenre, "30-road-x", 36) ?? getLevel4Pattern(ctx, "voronoi_cobble");
  const drawRoadStrokes = (isDirtFilter: boolean) => {
    const subset = roads.filter((r) => Boolean(r.isDirt) === isDirtFilter);
    if (subset.length === 0 && isDirtFilter) return;
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    if (!isDirtFilter) {
      let allPixel = true;
      for (const rd of subset) {
        if (rd.pts.length < 2) continue;
        if (!drawPixelRoadPolyline(ctx, pixelGenre, rd.pts, rd.width)) {
          allPixel = false;
          break;
        }
      }
      if (allPixel) {
        for (const pl of plazas) {
          ctx.fillStyle = theme.roadCurb;
          ctx.beginPath();
          ctx.arc(pl.x, pl.y, pl.r + 3, 0, Math.PI * 2);
          ctx.fill();
          ctx.fillStyle = cobblePat ?? AP.c030;
          ctx.beginPath();
          ctx.arc(pl.x, pl.y, pl.r, 0, Math.PI * 2);
          ctx.fill();
        }
        ctx.restore();
        return;
      }
    }
    // Dirt paths or fallback while atlas loads
    for (const rd of subset) {
      if (rd.pts.length < 2) continue;
      ctx.strokeStyle = isDirtFilter ? AP.c356 : theme.roadCurb;
      ctx.lineWidth = rd.width + 4;
      ctx.beginPath();
      ctx.moveTo(rd.pts[0][0], rd.pts[0][1]);
      for (let i = 1; i < rd.pts.length; i++) ctx.lineTo(rd.pts[i][0], rd.pts[i][1]);
      ctx.stroke();
    }
    for (const rd of subset) {
      if (rd.pts.length < 2) continue;
      ctx.strokeStyle = isDirtFilter ? AP.c357 : (cobblePat ?? AP.c030);
      ctx.lineWidth = rd.width;
      ctx.beginPath();
      ctx.moveTo(rd.pts[0][0], rd.pts[0][1]);
      for (let i = 1; i < rd.pts.length; i++) ctx.lineTo(rd.pts[i][0], rd.pts[i][1]);
      ctx.stroke();
    }
    ctx.restore();
  };
  drawRoadStrokes(true);
  drawRoadStrokes(false);

  // Restore clean water channel over any road crossing so seamless bridges sit cleanly above water!
  if (terrainC) {
    // Mask water pixels back cleanly by sampling terrainC only where wDist < 2? Faster: draw bridges directly on top,
    // and for bridges we re-draw water underneath each bridge's span!
    for (const br of bridges) {
      ctx.save();
      ctx.translate(br.cx, br.cy);
      ctx.rotate(br.angle);
      ctx.beginPath();
      ctx.rect(-br.span * 0.42, -br.width * 0.9, br.span * 0.84, br.width * 1.8);
      ctx.clip();
      ctx.rotate(-br.angle);
      ctx.translate(-br.cx, -br.cy);
      ctx.drawImage(terrainC, 0, 0, W, H);
      ctx.restore();
    }
  }

  // =========================================================================
  // 4. QUAY-ANCHORED PIERS + V2 PIXEL-ART BRIDGES
  // =========================================================================
  for (const pier of piers) drawQuayAnchoredPier(ctx, pier, pixelGenre);
  for (const br of bridges) drawSeamlessCobbleBridge(ctx, br, cobblePat, theme, pixelGenre);

  // =========================================================================
  renderCityUrbanPass({ scene, ctx, cityStyle, setting, mood, rng, theme, isNightOrDusk, pixelGenre, preview, hubX, hubY, waterDistFn, hillCenter, roads, wallSegs, towers, plazas, cropFields, lots, wallPoly, terraceRings, lampPoints, phase, normalC, seed });
}
