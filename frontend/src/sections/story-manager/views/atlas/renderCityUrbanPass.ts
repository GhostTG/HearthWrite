import { H, W, type Scene } from "./engine";
import { drawMapVignette } from "./atlas2dCraft";
import { applyLightingPass2D, type PointLight2D } from "./atlasLighting2d";
import { applyWebGL2LightingPass, type WebGL2PointLight } from "./atlasWebGL2Lighting";
import { drawLevel4Atmosphere } from "./atlasLevel4Compositor";
import type { LightingMood } from "./mapModel";
import type { CityStyle } from "./presets";
import { l4BroadleafTree, l4GlowBloom, l4PineTree } from "./tier3Assets/level4Primitives";
import { drawAtlasDegreeFrame } from "./tier3Cartography";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import { drawPixelAtlasSprite, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import { clamp, distToPolyline, distToSegment, isBlockedByUserOps, nearestRoadCardinalFacing, pointInPolygon, type BuildingLot, type CityTheme, type PolyRoad, type CropField, type WallSeg } from "./renderCityTheme";
import { drawCrenellatedTower, drawCurtainWallSegment, drawMarketPlazaFeatures, drawRimWorldBuilding } from "./renderCityBuildings";

export interface CityUrbanPassCtx {
  scene: Scene;
  ctx: CanvasRenderingContext2D;
  preview: boolean;
  seed: string;
  phase: number;
  cityStyle: CityStyle;
  mood: LightingMood;
  rng: () => number;
  theme: CityTheme;
  isNightOrDusk: boolean;
  pixelGenre: PixelAtlasGenre;
  hubX: number;
  hubY: number;
  waterDistFn: (x: number, y: number) => number;
  roads: PolyRoad[];
  wallSegs: WallSeg[];
  towers: Array<{ x: number; y: number; r: number }>;
  plazas: Array<{ x: number; y: number; r: number; stalls: boolean }>;
  cropFields: CropField[];
  lots: BuildingLot[];
  wallPoly: Array<[number, number]>;
  lampPoints: Array<[number, number]>;
  normalC: HTMLCanvasElement | null;
}

export function renderCityUrbanPass(c: CityUrbanPassCtx): void {
  const {
    scene, ctx, preview, seed, phase, cityStyle, mood, rng, theme, isNightOrDusk,
    pixelGenre, hubX, hubY, waterDistFn, roads, wallSegs, towers, plazas,
    cropFields, lots, wallPoly, lampPoints, normalC,
  } = c;
  // 5. MORPHOLOGY-AWARE DENSE URBAN BUILDING PLACEMENT (ZERO COLLISIONS!)
  // =========================================================================
  const lotCollides = (lx: number, ly: number, lw: number, lh: number): boolean => {
    const cx = lx + lw * 0.5;
    const cy = ly + lh * 0.5;
    const rad = Math.hypot(lw, lh) * 0.5;
    // Check 5 points of lot against water/quays
    for (const [px, py] of [[cx, cy], [lx, ly], [lx + lw, ly], [lx, ly + lh], [lx + lw, ly + lh]]) {
      if (waterDistFn(px, py) < 16) return true;
    }
    for (const pl of plazas) {
      const rx = clamp(pl.x, lx, lx + lw);
      const ry = clamp(pl.y, ly, ly + lh);
      if (Math.hypot(pl.x - rx, pl.y - ry) < pl.r + 6) return true;
    }
    for (const rd of roads) {
      const clear = rd.width * 0.5 + 4;
      for (const [px, py] of [[cx, cy], [lx + 4, ly + 4], [lx + lw - 4, ly + 4], [lx + 4, ly + lh - 4], [lx + lw - 4, ly + lh - 4]]) {
        if (distToPolyline(px, py, rd.pts) < clear) return true;
      }
    }
    for (const seg of wallSegs) {
      if (distToSegment(cx, cy, seg.x1, seg.y1, seg.x2, seg.y2) < Math.max(lw, lh) * 0.5 + 12) return true;
    }
    for (const tw of towers) {
      if (Math.hypot(cx - tw.x, cy - tw.y) < tw.r + rad + 6) return true;
    }
    for (const cf of cropFields) {
      if (lx + lw > cf.x - 6 && lx < cf.x + cf.w + 6 && ly + lh > cf.y - 6 && ly < cf.y + cf.h + 6) return true;
    }
    for (const o of lots) {
      if (lx + lw > o.x - 6 && lx < o.x + o.w + 6 && ly + lh > o.y - 6 && ly < o.y + o.h + 6) return true;
    }
    if (isBlockedByUserOps(cx, cy, rad, scene.sculptOps)) return true;
    return false;
  };

  // Place 1–2 Hero Civic Dome Halls near the central plaza (except fortress/hillside which have central keeps!)
  if (cityStyle !== "fortress" && cityStyle !== "hillside" && cityStyle !== "crossroads") {
    const heroAnchor = plazas[0] ?? { x: hubX, y: hubY, r: 40 };
    for (let attempt = 0; attempt < 48; attempt++) {
      const ang = (attempt / 48) * Math.PI * 2 + phase;
      const dist = heroAnchor.r + 48 + (attempt % 4) * 18;
      const cw = 92 + Math.round(rng() * 26);
      const ch = 60 + Math.round(rng() * 14);
      const lx = Math.round(heroAnchor.x + Math.cos(ang) * dist - cw * 0.5);
      const ly = Math.round(heroAnchor.y + Math.sin(ang) * dist - ch * 0.5);
      if (lx < 28 || lx + cw > W - 28 || ly < 28 || ly + ch > H - 28) continue;
      if (wallPoly.length > 2 && !pointInPolygon(lx + cw * 0.5, ly + ch * 0.5, wallPoly)) continue;
      if (!lotCollides(lx, ly, cw, ch)) {
        lots.push({ x: lx, y: ly, w: cw, h: ch, kind: "civic", orient: "h" });
        break;
      }
    }
  }

  // Fine candidate packing grid so radial wedges, diagonal blocks & hillside terraces pack richly!
  const targetDensity =
    cityStyle === "metropolitan"
      ? 72
      : cityStyle === "planned_grid" || cityStyle === "canal_city" || cityStyle === "walled_radial"
        ? 54
        : cityStyle === "crossroads"
          ? 16
          : cityStyle === "fortress"
            ? 24
            : 44;

  const stepX = cityStyle === "crossroads" ? 54 : 26;
  const stepY = cityStyle === "crossroads" ? 48 : 24;
  const candidates: Array<[number, number]> = [];
  for (let gy = 26; gy < H - 48; gy += stepY) {
    for (let gx = 26; gx < W - 56; gx += stepX) {
      candidates.push([gx + Math.round((rng() - 0.5) * 10), gy + Math.round((rng() - 0.5) * 10)]);
    }
  }
  // Prioritize lots closer to roads & plazas so urban fabric clusters organically around streets!
  candidates.sort((a, b) => {
    const da = Math.min(...roads.map((r) => distToPolyline(a[0] + 24, a[1] + 20, r.pts)));
    const db = Math.min(...roads.map((r) => distToPolyline(b[0] + 24, b[1] + 20, r.pts)));
    return da - db;
  });

  for (const [gx, gy] of candidates) {
    if (lots.length >= targetDensity) break;
    const isTight = cityStyle === "walled_radial" || cityStyle === "hillside" || cityStyle === "metropolitan";
    const lw = isTight ? 38 + Math.round(rng() * 26) : 46 + Math.round(rng() * 26);
    const lh = isTight ? 34 + Math.round(rng() * 18) : 40 + Math.round(rng() * 18);
    if (gx < 22 || gx + lw > W - 22 || gy < 22 || gy + lh > H - 22) continue;

    const mcx = gx + lw * 0.5;
    const mcy = gy + lh * 0.5;
    // Morphology spatial envelope rules:
    if (cityStyle === "walled_radial" || cityStyle === "fortress") {
      const inside = pointInPolygon(mcx, mcy, wallPoly);
      if (!inside) {
        // Only allow sparse suburban cottages right along outgoing roads in walled_radial (none outside fortress moat!)
        if (cityStyle === "fortress") continue;
        const nearRoad = roads.some((r) => distToPolyline(mcx, mcy, r.pts) < 52);
        if (!nearRoad || rng() > 0.35) continue;
      }
    } else if (cityStyle === "crossroads") {
      const nearRoad = roads.some((r) => distToPolyline(mcx, mcy, r.pts) < 62);
      if (!nearRoad) continue;
    } else if (cityStyle === "hillside") {
      if (Math.hypot((mcx - hubX) / 340, (mcy - hubY) / 250) > 1.0) continue;
    }

    if (!lotCollides(gx, gy, lw, lh)) {
      const facing = nearestRoadCardinalFacing(mcx, mcy, roads, plazas);
      lots.push({
        x: gx,
        y: gy,
        w: lw,
        h: lh,
        kind: "house",
        orient: facing === "east" || facing === "west" ? "v" : "h",
        facing,
      });
    }
  }

  // Y-sorted 3/4 painter's order for buildings — uses v2 genre pixel sprite atlases!
  const cityBuildingPools: Record<PixelAtlasGenre, Record<"house" | "civic" | "keep", readonly string[]>> = {
    fantasy: {
      house: ["f02-cottage", "f06-bakery", "f01-tavern", "f03-blacksmith", "f10-barn"],
      civic: ["f07-chapel", "f05-windmill", "f08-watermill", "f33-wizard-tower", "f01-tavern"],
      keep:  ["f09-keep", "f33-wizard-tower"],
    },
    scifi: {
      house: ["05-hab-dome", "06-biodome", "08-outpost", "18-cargo-pod"],
      civic: ["09-mech-bay", "07-comms-tower", "10-landing-pad", "12-shield-gen"],
      keep:  ["08-outpost", "09-mech-bay", "07-comms-tower"],
    },
    contemporary: {
      house: ["05-suburban", "07-cafe", "08-gas-station", "10-warehouse"],
      civic: ["06-apartment", "09-office", "10-warehouse", "07-cafe"],
      keep:  ["09-office", "06-apartment"],
    },
    historical: {
      house: ["06-townhouse", "15-newsstand", "07-foundry"],
      civic: ["08-station", "07-foundry", "05-clocktower", "09-lighthouse"],
      keep:  ["05-clocktower", "08-station"],
    },
    postApoc: {
      house: ["10-tent", "09-container", "05-bunker", "07-gas-ruin"],
      civic: ["05-bunker", "07-gas-ruin", "06-watchtower", "12-watertower"],
      keep:  ["08-overpass", "06-watchtower", "05-bunker"],
    },
    interiors: {
      house: ["14-table-chairs"],
      civic: ["17-stone-hearth"],
      keep:  ["17-stone-hearth"],
    },
    dungeon: {
      house: ["d58-crates-barrels", "d42-sarcophagus-closed"],
      civic: ["d59-statue-gargoyle", "d34-brazier-lit"],
      keep:  ["d45-boss-altar-arcane"],
    },
    cavern: {
      house: ["c47-explorer-tent-tan", "c50-mining-crates"],
      civic: ["c53-cave-shrine", "c38-ore-gold"],
      keep:  ["c34-mine-timber"],
    },
  };
  const towerSlugByGenre: Record<PixelAtlasGenre, string> = {
    fantasy: "f04-watchtower",
    scifi: "07-comms-tower",
    contemporary: "09-office",
    historical: "05-clocktower",
    postApoc: "06-watchtower",
    interiors: "17-stone-hearth",
    dungeon: "d31-pillar-intact",
    cavern: "c40-cave-column",
  };

  lots.sort((a, b) => a.y + a.h - (b.y + b.h));
  for (let i = 0; i < lots.length; i++) {
    const lot = lots[i];
    const pool = cityBuildingPools[pixelGenre][lot.kind];
    const slug = pool[Math.abs(Math.floor(lot.x * 7 + lot.y * 13 + i)) % pool.length];
    const sz = Math.max(lot.w, lot.h) * (lot.kind === "keep" ? 1.15 : 1.05);
    if (!drawPixelAtlasSprite(ctx, pixelGenre, slug, lot.x + lot.w * 0.5, lot.y + lot.h * 0.5, sz)) {
      drawRimWorldBuilding(ctx, lot, theme, rng, isNightOrDusk);
    }
  }

  // =========================================================================
  // 6. MARKET PLAZAS, FORTIFIED CURTAIN WALLS & CRENELLATED BASTION TOWERS
  // =========================================================================
  for (const pl of plazas) {
    drawMarketPlazaFeatures(ctx, pl.x, pl.y, pl.r, theme, pl.stalls, pixelGenre);
    lampPoints.push([pl.x - pl.r * 0.65, pl.y - pl.r * 0.65], [pl.x + pl.r * 0.65, pl.y + pl.r * 0.65]);
  }
  for (const seg of wallSegs) drawCurtainWallSegment(ctx, seg, theme, pixelGenre);
  for (const tw of towers) {
    if (!drawPixelAtlasSprite(ctx, pixelGenre, towerSlugByGenre[pixelGenre], tw.x, tw.y, tw.r * 2.6)) {
      drawCrenellatedTower(ctx, tw.x, tw.y, tw.r, theme);
    }
  }

  // =========================================================================
  // 7. LUSH GREENBELT & PARK TREES (STRICT ZERO-COLLISION PLACEMENT)
  // =========================================================================
  const treeCandidates: Array<{ x: number; y: number; r: number; kind: "oak" | "autumn" | "pine" }> = [];
  const treeCollides = (tx: number, ty: number, tr: number): boolean => {
    if (waterDistFn(tx, ty) < tr + 14) return true;
    for (const pl of plazas) {
      if (Math.hypot(tx - pl.x, ty - pl.y) < pl.r + tr + 10) return true;
    }
    for (const rd of roads) {
      if (distToPolyline(tx, ty, rd.pts) < rd.width * 0.5 + tr + 6) return true;
    }
    for (const lot of lots) {
      if (tx + tr > lot.x - 5 && tx - tr < lot.x + lot.w + 5 && ty + tr > lot.y - 5 && ty - tr < lot.y + lot.h + 5) return true;
    }
    for (const cf of cropFields) {
      if (tx + tr > cf.x - 4 && tx - tr < cf.x + cf.w + 4 && ty + tr > cf.y - 4 && ty - tr < cf.y + cf.h + 4) return true;
    }
    for (const seg of wallSegs) {
      if (distToSegment(tx, ty, seg.x1, seg.y1, seg.x2, seg.y2) < tr + 12) return true;
    }
    for (const existing of treeCandidates) {
      if (Math.hypot(tx - existing.x, ty - existing.y) < (tr + existing.r) * 0.85) return true;
    }
    if (isBlockedByUserOps(tx, ty, tr, scene.sculptOps)) return true;
    return false;
  };

  const treeAttempts = cityStyle === "crossroads" ? 220 : cityStyle === "metropolitan" ? 90 : 165;
  for (let i = 0; i < treeAttempts; i++) {
    const tx = 22 + rng() * (W - 44);
    const ty = 22 + rng() * (H - 44);
    const tr = 17 + rng() * 14;
    if (!treeCollides(tx, ty, tr)) {
      const roll = rng();
      const kind = cityStyle === "hillside" ? (roll < 0.65 ? "pine" : "oak") : roll < 0.46 ? "oak" : roll < 0.78 ? "autumn" : "pine";
      treeCandidates.push({ x: tx, y: ty, r: tr, kind });
    }
  }
  treeCandidates.sort((a, b) => a.y - b.y);
  for (const tr of treeCandidates) {
    const tSlug =
      tr.kind === "pine"
        ? "41-pine-tree"
        : tr.kind === "autumn" && pixelGenre === "fantasy"
          ? "f17-autumn-oak"
          : "40-oak-tree";
    if (!drawPixelAtlasSprite(ctx, pixelGenre, tSlug, tr.x, tr.y, tr.r * 2.2)) {
      if (tr.kind === "pine") l4PineTree(ctx, tr.x, tr.y, tr.r, false, rng);
      else l4BroadleafTree(ctx, tr.x, tr.y, tr.r, tr.kind, rng, true);
    }
  }

  // Bake author-placed custom city ops BEFORE WebGL2 lighting, atmosphere & vignette
  // so placed houses, roads, walls & trees receive the EXACT same lighting and color grade!
  if (scene.sculptOps?.length) {
    renderBuilderOps2D(ctx, "city", scene.sculptOps, null, {
      sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
    });
  }

  // =========================================================================
  // 8. WEBGL2 NORMAL-MAPPED LIGHTING + WARM LANTERNS + DEGREE FRAME
  // =========================================================================
  if (!preview) {
    const lights: PointLight2D[] = [];
    const glLights: WebGL2PointLight[] = [];
    for (const [lx, ly] of lampPoints.slice(0, 10)) {
      lights.push({ x: lx, y: ly, radius: 92, color: theme.isSciFi ? [116, 232, 255] : [255, 198, 112], intensity: 0.85 });
      glLights.push({
        x: lx,
        y: ly,
        z: 38,
        radius: 118,
        color: theme.isSciFi ? [0.32, 0.88, 1.0] : [1.0, 0.72, 0.34],
        intensity: isNightOrDusk ? 1.05 : 0.38,
      });
      l4GlowBloom(ctx, lx, ly, 24, "rgba(255, 224, 146, 0.48)", "rgba(255, 162, 68, 0.18)", "rgba(255, 120, 32, 0)");
    }

    const usedWebGL2 = applyWebGL2LightingPass(ctx, W, H, {
      mood,
      lights: glLights,
      normalCanvas: normalC,
      shadowFloor: 0.42,
    });
    if (!usedWebGL2 && mood !== "day") {
      applyLightingPass2D(ctx, W, H, mood, lights);
    }
    if (isNightOrDusk) {
      drawLevel4Atmosphere(ctx, W, H, mood, lights, seed, theme.isSciFi ? "cyan" : "warm");
    }
    drawAtlasDegreeFrame(ctx, W, H);
    drawMapVignette(ctx, W, H, 0.14);
  }
}
