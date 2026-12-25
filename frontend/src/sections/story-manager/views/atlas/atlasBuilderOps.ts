import * as THREE from "three";
import { dot, H, random, W } from "./engine";
import type { AtlasBase } from "./presets";
import type { LightingMood, WorldSetting } from "./mapModel";
import type { SculptOp } from "./worldSculpt";
import type { PbrTextureSet } from "./three/atlasPbrTextures";
import { drawTier3Asset } from "./tier3Assets";
import {
  createPixelAtlasPattern,
  drawPixelAtlasSprite,
  drawPixelRoadPolyline,
  settingToPixelGenre,
} from "./atlasPixelAtlasLoader";
import { l4BroadleafTree, l4PineTree } from "./tier3Assets/level4Primitives";
import { defaultTier3AssetForBrush } from "./tier3BrushMap";
import { getLevel4Pattern } from "./atlasLevel4Compositor";
import {
  type BuildingFacing,
  drawCrenellatedTower,
  drawCurtainWallSegment,
  drawMarketPlazaFeatures,
  drawQuayAnchoredPier,
  drawRimWorldBuilding,
  drawSeamlessCobbleBridge,
  getCityTheme,
} from "./renderCity";

export type BuilderRenderContext = {
  setting?: WorldSetting;
  lighting?: LightingMood;
  seed?: string;
};

const UNIFIED_CITY_ASSET_KINDS = new Set([
  "city_house",
  "city_manor",
  "city_keep",
  "city_tower",
  "city_gate",
  "city_bridge",
  "city_dock",
  "city_market",
  "city_tree",
  "city_park",
]);

function snapCardinalFacing(rotDeg: number | undefined): BuildingFacing {
  const norm = (((rotDeg ?? 0) % 360) + 360) % 360;
  if (norm >= 45 && norm < 135) return "west";
  if (norm >= 135 && norm < 225) return "north";
  if (norm >= 225 && norm < 315) return "east";
  return "south";
}

/** Draw blank-slate base canvas when author clicks "Start Blank" on non-world map types. */
export function renderBlankBase2D(ctx: CanvasRenderingContext2D, preset: AtlasBase) {
  if (preset === "city") {
    ctx.fillStyle = "#36442d";
    ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = "rgba(210, 198, 168, 0.06)";
    ctx.lineWidth = 1;
    for (let x = 0; x <= W; x += 48) { ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke(); }
    for (let y = 0; y <= H; y += 48) { ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); }
  } else if (preset === "floorplan") {
    ctx.fillStyle = "#221b17";
    ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = "rgba(196, 162, 128, 0.12)";
    ctx.lineWidth = 1;
    for (let x = 0; x <= W; x += 32) { ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke(); }
    for (let y = 0; y <= H; y += 32) { ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); }
  } else if (preset === "dungeon") {
    ctx.fillStyle = "#191512";
    ctx.fillRect(0, 0, W, H);
  } else if (preset === "orbital" || preset === "planet") {
    ctx.fillStyle = "#080b12";
    ctx.fillRect(0, 0, W, H);
  }
}

/** Trace a smooth quadratic midpoint spline through normalized polyline points. */
function traceSmoothPath(ctx: CanvasRenderingContext2D, pts: Array<[number, number]>) {
  if (pts.length < 2) return;
  ctx.beginPath();
  ctx.moveTo(pts[0][0] * W, pts[0][1] * H);
  if (pts.length === 2) {
    ctx.lineTo(pts[1][0] * W, pts[1][1] * H);
    return;
  }
  for (let i = 1; i < pts.length - 1; i++) {
    const xc = ((pts[i][0] + pts[i + 1][0]) * 0.5) * W;
    const yc = ((pts[i][1] + pts[i + 1][1]) * 0.5) * H;
    ctx.quadraticCurveTo(pts[i][0] * W, pts[i][1] * H, xc, yc);
  }
  const last = pts[pts.length - 1];
  ctx.lineTo(last[0] * W, last[1] * H);
}

/** Draw a single builder op (used for both final 2D render and live 60fps cursor ghost preview). */
export function renderSingleBuilderOp2D(
  ctx: CanvasRenderingContext2D,
  op: SculptOp,
  opts?: { ghost?: boolean; selected?: boolean; sceneCtx?: BuilderRenderContext },
) {
  if (op.k === "blank" || op.k === "clear_zone") return;
  ctx.save();
  if (opts?.ghost) {
    ctx.globalAlpha = 0.58;
  }

  const x = op.x * W;
  const y = op.y * H;
  const r = Math.max(8, op.r * W);
  const rotRad = ((op.rot || 0) * Math.PI) / 180;
  const hasPts = Array.isArray(op.pts) && op.pts.length >= 2;
  const setting: WorldSetting = opts?.sceneCtx?.setting ?? "fantasy";
  const lighting: LightingMood = opts?.sceneCtx?.lighting ?? "dusk";
  const isNightOrDusk = lighting === "dusk" || lighting === "night";
  const mapSeed = opts?.sceneCtx?.seed ?? "city";
  const opSeed = op.id || `${op.k}:${Math.round(x)}:${Math.round(y)}`;
  const opRng = random(`${mapSeed}:op:${opSeed}`);
  const cityTheme = getCityTheme(setting, random(`${mapSeed}:theme`));

  // --- TIER 3 / PIXEL ATLAS ASSETS ---
  // Any op with an explicit asset ID (`op.a`, including `px:<genre>:<slug>` expansion sprites)
  // ALWAYS renders that exact sprite with full rotation (`rotRad`). Non-city brushes also fall
  // back to their default Tier 3 asset.
  const tier3Id =
    !hasPts && !op.w
      ? op.a || (!UNIFIED_CITY_ASSET_KINDS.has(op.k) ? defaultTier3AssetForBrush(op.k, setting) : undefined)
      : undefined;
  if (tier3Id) {
    drawTier3Asset(ctx, tier3Id, x, y, Math.max(22, r * 2.15), rotRad, opSeed, settingToPixelGenre(setting));
    if (opts?.selected) {
      ctx.strokeStyle = "#b85c3a";
      ctx.lineWidth = 2;
      ctx.setLineDash([4, 3]);
      ctx.beginPath();
      ctx.arc(x, y, Math.max(16, r * 1.18), 0, Math.PI * 2);
      ctx.stroke();
      ctx.setLineDash([]);
    }
    ctx.restore();
    return;
  }

  // --- WORLD TRADE ROAD ---
  if (op.k === "world_road" && hasPts) {
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "rgba(42, 26, 16, 0.55)";
    ctx.lineWidth = Math.max(4, r * 0.65);
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#c9a678";
    ctx.lineWidth = Math.max(2, r * 0.38);
    ctx.setLineDash([6, 4]);
    ctx.stroke();
    ctx.setLineDash([]);
  }
  // --- CITY PATHS & AREAS (100% locked to renderCity.ts Level 4 Voronoi cobbles, walls & quays) ---
  else if (op.k === "city_road") {
    const pg = settingToPixelGenre(setting);
    const cobblePat = createPixelAtlasPattern(ctx, pg, "30-road-x", 36) ?? getLevel4Pattern(ctx, "voronoi_cobble");
    if (hasPts) {
      const rw = Math.max(14, r * 0.96);
      const worldPts: Array<[number, number]> = op.pts!.map(([px, py]) => [px * W, py * H]);
      if (!drawPixelRoadPolyline(ctx, pg, worldPts, rw)) {
        ctx.lineCap = "round";
        ctx.lineJoin = "round";
        traceSmoothPath(ctx, op.pts!);
        ctx.strokeStyle = cityTheme.roadCurb;
        ctx.lineWidth = rw + 5.5;
        ctx.stroke();
        traceSmoothPath(ctx, op.pts!);
        ctx.strokeStyle = cobblePat ?? "#aba294";
        ctx.lineWidth = rw;
        ctx.stroke();
      }
    } else {
      ctx.fillStyle = cityTheme.roadCurb;
      dot(ctx, x, y, r * 0.54);
      ctx.fillStyle = cobblePat ?? "#aba294";
      dot(ctx, x, y, r * 0.48);
    }
  } else if (op.k === "city_dirt_road") {
    if (hasPts) {
      const rw = Math.max(8, r * 0.78);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "rgba(74, 58, 38, 0.62)";
      ctx.lineWidth = rw + 4.5;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "#a68c68";
      ctx.lineWidth = rw;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "rgba(196, 174, 134, 0.35)";
      ctx.lineWidth = rw * 0.42;
      ctx.stroke();
    } else {
      ctx.fillStyle = "#a68c68";
      dot(ctx, x, y, r * 0.44);
    }
  } else if (op.k === "city_wall") {
    if (hasPts) {
      const pts = op.pts!;
      const pg = settingToPixelGenre(setting);
      for (let i = 1; i < pts.length; i++) {
        drawCurtainWallSegment(
          ctx,
          { x1: pts[i - 1][0] * W, y1: pts[i - 1][1] * H, x2: pts[i][0] * W, y2: pts[i][1] * H },
          cityTheme,
          pg,
        );
      }
      const towerR = Math.max(9, Math.min(14, r * 0.42));
      const tSlug = pg === "scifi" ? "07-comms-tower" : pg === "contemporary" ? "09-office" : pg === "historical" ? "05-clocktower" : pg === "postApoc" ? "06-watchtower" : "f04-watchtower";
      if (!drawPixelAtlasSprite(ctx, pg, tSlug, pts[0][0] * W, pts[0][1] * H, towerR * 2.6)) {
        drawCrenellatedTower(ctx, pts[0][0] * W, pts[0][1] * H, towerR, cityTheme);
      }
      if (!drawPixelAtlasSprite(ctx, pg, tSlug, pts[pts.length - 1][0] * W, pts[pts.length - 1][1] * H, towerR * 2.6)) {
        drawCrenellatedTower(ctx, pts[pts.length - 1][0] * W, pts[pts.length - 1][1] * H, towerR, cityTheme);
      }
    }
  } else if (op.k === "city_canal") {
    if (hasPts) {
      const cw = Math.max(14, r * 1.05);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = cityTheme.wallTop;
      ctx.lineWidth = cw + 7;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = cityTheme.wallFace;
      ctx.lineWidth = cw + 3;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = `rgb(${cityTheme.waterDeep[0]}, ${cityTheme.waterDeep[1]}, ${cityTheme.waterDeep[2]})`;
      ctx.lineWidth = cw;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = `rgba(${cityTheme.waterShallow[0] + 45}, ${cityTheme.waterShallow[1] + 55}, ${cityTheme.waterShallow[2] + 55}, 0.42)`;
      ctx.lineWidth = Math.max(3, cw * 0.34);
      ctx.stroke();
    } else {
      ctx.fillStyle = cityTheme.wallTop;
      dot(ctx, x, y, r * 0.66);
      ctx.fillStyle = `rgb(${cityTheme.waterDeep[0]}, ${cityTheme.waterDeep[1]}, ${cityTheme.waterDeep[2]})`;
      dot(ctx, x, y, r * 0.58);
    }
  } else if (op.k === "city_park") {
    const gr = r * 0.72;
    ctx.fillStyle = "rgba(68, 96, 48, 0.82)";
    ctx.strokeStyle = "rgba(42, 60, 30, 0.75)";
    ctx.lineWidth = 1.5;
    dot(ctx, x, y, gr);
    ctx.stroke();
    const tr = Math.max(12, gr * 0.44);
    const pg = settingToPixelGenre(setting);
    if (!drawPixelAtlasSprite(ctx, pg, "40-oak-tree", x - gr * 0.28, y - gr * 0.16, tr * 2.2)) {
      l4BroadleafTree(ctx, x - gr * 0.28, y - gr * 0.16, tr, "oak", opRng, true);
    }
    if (!drawPixelAtlasSprite(ctx, pg, pg === "fantasy" ? "f17-autumn-oak" : "41-pine-tree", x + gr * 0.26, y + gr * 0.14, tr * 2.0)) {
      l4BroadleafTree(ctx, x + gr * 0.26, y + gr * 0.14, tr * 0.9, "autumn", opRng, true);
    }
  } else if (op.k === "city_plaza") {
    const pg = settingToPixelGenre(setting);
    const cobblePat = createPixelAtlasPattern(ctx, pg, "30-road-x", 36) ?? getLevel4Pattern(ctx, "voronoi_cobble");
    const pw = op.w ? op.w * W : r * 1.9;
    const ph = op.h ? op.h * H : r * 1.35;
    ctx.fillStyle = cityTheme.roadCurb;
    ctx.fillRect(x - pw * 0.5 - 3, y - ph * 0.5 - 3, pw + 6, ph + 6);
    ctx.fillStyle = cobblePat ?? "#aba294";
    ctx.fillRect(x - pw * 0.5, y - ph * 0.5, pw, ph);
    ctx.strokeStyle = "rgba(225, 212, 195, 0.35)";
    ctx.lineWidth = 1.1;
    ctx.strokeRect(x - pw * 0.44, y - ph * 0.44, pw * 0.88, ph * 0.88);
  }
  // --- CITY 1-CLICK ASSETS (100% IDENTICAL to generated renderCity.ts RimWorld 3/4 buildings & trees) ---
  else if (op.k === "city_house") {
    const facing = snapCardinalFacing(op.rot);
    const orient = facing === "east" || facing === "west" ? "v" : "h";
    const bw = Math.round(Math.max(38, Math.min(72, r * 1.18)));
    const bh = Math.round(Math.max(34, Math.min(58, r * 0.92)));
    const pg = settingToPixelGenre(setting);
    const houseSlug = pg === "scifi" ? "05-hab-dome" : pg === "contemporary" ? "05-suburban" : pg === "historical" ? "06-townhouse" : pg === "postApoc" ? "09-container" : "f02-cottage";
    if (!drawPixelAtlasSprite(ctx, pg, houseSlug, x, y, Math.max(bw, bh) * 1.08, rotRad)) {
      drawRimWorldBuilding(
        ctx,
        { x: Math.round(x - bw * 0.5), y: Math.round(y - bh * 0.5), w: bw, h: bh, kind: "house", orient, facing },
        cityTheme,
        opRng,
        isNightOrDusk,
      );
    }
  } else if (op.k === "city_manor") {
    const bw = Math.round(Math.max(76, Math.min(118, r * 1.7)));
    const bh = Math.round(Math.max(52, Math.min(78, r * 1.15)));
    const pg = settingToPixelGenre(setting);
    const civicSlug = pg === "scifi" ? "09-mech-bay" : pg === "contemporary" ? "06-apartment" : pg === "historical" ? "08-station" : pg === "postApoc" ? "05-bunker" : "f01-tavern";
    if (!drawPixelAtlasSprite(ctx, pg, civicSlug, x, y, Math.max(bw, bh) * 1.05, rotRad)) {
      drawRimWorldBuilding(
        ctx,
        { x: Math.round(x - bw * 0.5), y: Math.round(y - bh * 0.5), w: bw, h: bh, kind: "civic", orient: "h", facing: "south" },
        cityTheme,
        opRng,
        isNightOrDusk,
      );
    }
  } else if (op.k === "city_tower") {
    const pg = settingToPixelGenre(setting);
    const tSlug = pg === "scifi" ? "07-comms-tower" : pg === "contemporary" ? "09-office" : pg === "historical" ? "05-clocktower" : pg === "postApoc" ? "06-watchtower" : "f04-watchtower";
    const tr = Math.max(10, Math.min(18, r * 0.36));
    if (!drawPixelAtlasSprite(ctx, pg, tSlug, x, y, tr * 2.6, rotRad)) {
      drawCrenellatedTower(ctx, x, y, tr, cityTheme);
    }
  } else if (op.k === "city_keep") {
    const kw = Math.round(Math.max(66, Math.min(104, r * 1.45)));
    const kh = Math.round(Math.max(56, Math.min(86, r * 1.25)));
    const pg = settingToPixelGenre(setting);
    const keepSlug = pg === "scifi" ? "08-outpost" : pg === "contemporary" ? "09-office" : pg === "historical" ? "05-clocktower" : pg === "postApoc" ? "05-bunker" : "f09-keep";
    if (!drawPixelAtlasSprite(ctx, pg, keepSlug, x, y, Math.max(kw, kh) * 1.1, rotRad)) {
      drawRimWorldBuilding(
        ctx,
        { x: Math.round(x - kw * 0.5), y: Math.round(y - kh * 0.5), w: kw, h: kh, kind: "keep", orient: "h", facing: "south" },
        cityTheme,
        opRng,
        isNightOrDusk,
      );
    }
  } else if (op.k === "city_gate") {
    const halfSpan = Math.max(18, r * 0.45);
    const cos = Math.cos(rotRad);
    const sin = Math.sin(rotRad);
    drawCurtainWallSegment(
      ctx,
      { x1: x - cos * halfSpan, y1: y - sin * halfSpan, x2: x + cos * halfSpan, y2: y + sin * halfSpan },
      cityTheme,
    );
    const tr = Math.max(9, Math.min(13, r * 0.28));
    drawCrenellatedTower(ctx, x - cos * halfSpan, y - sin * halfSpan, tr, cityTheme);
    drawCrenellatedTower(ctx, x + cos * halfSpan, y + sin * halfSpan, tr, cityTheme);
  } else if (op.k === "city_bridge") {
    const pg = settingToPixelGenre(setting);
    const cobblePat = createPixelAtlasPattern(ctx, pg, "30-road-x", 36) ?? getLevel4Pattern(ctx, "voronoi_cobble");
    drawSeamlessCobbleBridge(
      ctx,
      { cx: x, cy: y, span: Math.max(46, r * 1.35), width: Math.max(18, r * 0.48), angle: rotRad },
      cobblePat,
      cityTheme,
      pg,
    );
  } else if (op.k === "city_market") {
    drawMarketPlazaFeatures(ctx, x, y, Math.max(30, r * 0.85), cityTheme, true, settingToPixelGenre(setting));
  } else if (op.k === "city_dock") {
    drawQuayAnchoredPier(ctx, {
      bx: x - Math.cos(rotRad) * (r * 0.55),
      by: y - Math.sin(rotRad) * (r * 0.55),
      dirX: Math.cos(rotRad),
      dirY: Math.sin(rotRad),
      len: Math.max(34, r * 1.1),
    });
  } else if (op.k === "city_tree") {
    const tr = Math.max(15, Math.min(30, r * 0.55));
    const kind = op.a?.includes("pine") || op.a?.includes("cypress")
      ? "pine"
      : op.a?.includes("maple") || op.a?.includes("autumn")
        ? "autumn"
        : opRng() < 0.25
          ? "pine"
          : opRng() < 0.68
            ? "oak"
            : "autumn";
    const pg = settingToPixelGenre(setting);
    const tSlug = kind === "pine" ? "41-pine-tree" : kind === "autumn" && pg === "fantasy" ? "f17-autumn-oak" : "40-oak-tree";
    if (!drawPixelAtlasSprite(ctx, pg, tSlug, x, y, tr * 2.2)) {
      if (kind === "pine") l4PineTree(ctx, x, y, tr, false, opRng);
      else l4BroadleafTree(ctx, x, y, tr, kind, opRng, true);
    }
  }
  // --- FLOORPLAN (100% locked to renderFloorplan.ts Level 4 oak planks, ashlar stone & 3/4 North walls) ---
  else if (op.k === "fp_room") {
    const rw = op.w ? op.w * W : r * 2.0;
    const rh = op.h ? op.h * H : r * 1.45;
    const rx = x - rw * 0.5;
    const ry = y - rh * 0.5;
    const oakPat = createPixelAtlasPattern(ctx, "interiors", "09-floor-wood", 36) ?? getLevel4Pattern(ctx, "wood_oak");
    ctx.fillStyle = oakPat ?? "#6e523a";
    ctx.fillRect(rx, ry, rw, rh);
    // 3/4 North timber-plaster interior wall elevation matching renderFloorplan.ts
    const wallElevH = Math.min(20, rh * 0.22);
    const wg = ctx.createLinearGradient(0, ry, 0, ry + wallElevH);
    wg.addColorStop(0, "#7c6148");
    wg.addColorStop(1, "#543e2c");
    ctx.fillStyle = wg;
    ctx.fillRect(rx, ry, rw, wallElevH);
    ctx.fillStyle = "rgba(18, 12, 8, 0.35)";
    ctx.fillRect(rx, ry + wallElevH - 2, rw, 2);
    ctx.strokeStyle = "#1c1511";
    ctx.lineWidth = 6.5;
    ctx.strokeRect(rx, ry, rw, rh);
    ctx.strokeStyle = "#483526";
    ctx.lineWidth = 3;
    ctx.strokeRect(rx, ry, rw, rh);
  } else if (op.k === "fp_corridor" && hasPts) {
    const cw = Math.max(20, r * 1.15);
    const stonePat = getLevel4Pattern(ctx, "flagstone");
    ctx.lineCap = "square";
    ctx.lineJoin = "miter";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#1c1511";
    ctx.lineWidth = cw + 11;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#4a3829";
    ctx.lineWidth = cw + 5;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = stonePat ?? "#665c54";
    ctx.lineWidth = cw;
    ctx.stroke();
  } else if (op.k === "fp_wall" && hasPts) {
    const ww = Math.max(6, r * 0.55);
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#140f0c";
    ctx.lineWidth = ww + 4.5;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#524032";
    ctx.lineWidth = ww;
    ctx.stroke();
  } else if (op.k === "fp_door") {
    const dw = Math.max(16, r * 0.72);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#6e4e32";
    ctx.fillRect(-dw * 0.5, -3, dw, 6);
    ctx.strokeStyle = "rgba(235, 222, 200, 0.65)";
    ctx.lineWidth = 1.4;
    ctx.beginPath();
    ctx.moveTo(-dw * 0.5, 0);
    ctx.lineTo(-dw * 0.5, -dw * 0.85);
    ctx.arc(-dw * 0.5, 0, dw * 0.85, -Math.PI * 0.5, 0);
    ctx.stroke();
  } else if (op.k === "fp_stairs") {
    const sw = Math.max(20, r * 0.75), sh = Math.max(26, r * 0.95);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#6c5d50";
    ctx.strokeStyle = "#1c1511";
    ctx.lineWidth = 1.6;
    ctx.fillRect(-sw * 0.5, -sh * 0.5, sw, sh);
    ctx.strokeRect(-sw * 0.5, -sh * 0.5, sw, sh);
    for (let sy = -sh * 0.35; sy < sh * 0.45; sy += sh * 0.16) {
      ctx.beginPath(); ctx.moveTo(-sw * 0.5, sy); ctx.lineTo(sw * 0.5, sy); ctx.stroke();
    }
    // Direction arrow
    ctx.strokeStyle = "#e8c49a";
    ctx.beginPath(); ctx.moveTo(0, sh * 0.32); ctx.lineTo(0, -sh * 0.32); ctx.lineTo(-4, -sh * 0.2); ctx.moveTo(0, -sh * 0.32); ctx.lineTo(4, -sh * 0.2); ctx.stroke();
  } else if (op.k === "fp_pillar") {
    ctx.fillStyle = "#9c9082";
    ctx.strokeStyle = "#1c1511";
    ctx.lineWidth = 2;
    dot(ctx, x, y, Math.max(7, r * 0.32));
    ctx.stroke();
  } else if (op.k === "fp_table") {
    const tr = Math.max(10, r * 0.34);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "rgba(12, 8, 6, 0.4)";
    dot(ctx, 2, 3, tr);
    ctx.fillStyle = "#8a6240";
    ctx.strokeStyle = "#28180e";
    ctx.lineWidth = 1.6;
    dot(ctx, 0, 0, tr);
    ctx.stroke();
  } else if (op.k === "fp_bed") {
    const bw = Math.max(22, r * 0.64), bh = Math.max(30, r * 0.88);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#b85c3a";
    ctx.strokeStyle = "#28180e";
    ctx.lineWidth = 1.5;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.strokeRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.fillStyle = "#ebe2d4";
    ctx.fillRect(-bw * 0.36, -bh * 0.4, bw * 0.72, bh * 0.22);
  } else if (op.k === "fp_hearth") {
    const hw = Math.max(24, r * 0.7), hh = Math.max(16, r * 0.46);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#7c7066";
    ctx.strokeStyle = "#1e1612";
    ctx.lineWidth = 1.6;
    ctx.fillRect(-hw * 0.5, -hh * 0.5, hw, hh);
    ctx.strokeRect(-hw * 0.5, -hh * 0.5, hw, hh);
    ctx.fillStyle = "#e67232";
    ctx.fillRect(-hw * 0.28, -hh * 0.22, hw * 0.56, hh * 0.46);
  } else if (op.k === "fp_rug") {
    const rw = Math.max(34, r * 1.15), rh = Math.max(24, r * 0.78);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#7a3428";
    ctx.fillRect(-rw * 0.5, -rh * 0.5, rw, rh);
    ctx.strokeStyle = "#d9a864";
    ctx.lineWidth = 1.6;
    ctx.strokeRect(-rw * 0.42, -rh * 0.4, rw * 0.84, rh * 0.8);
  } else if (op.k === "fp_chest") {
    const cw = Math.max(16, r * 0.52), ch = Math.max(11, r * 0.36);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#6e4b2c";
    ctx.strokeStyle = "#1e140c";
    ctx.lineWidth = 1.4;
    ctx.fillRect(-cw * 0.5, -ch * 0.5, cw, ch);
    ctx.strokeRect(-cw * 0.5, -ch * 0.5, cw, ch);
    ctx.fillStyle = "#d9a864";
    ctx.fillRect(-2, -2, 4, 4);
  }
  // --- DUNGEON / CAVE (locked to renderEnvironment.ts stratified stone & caustic pools) ---
  else if (op.k === "cave_carve") {
    const stonePat = getLevel4Pattern(ctx, "cavern_stone");
    if (hasPts) {
      const tw = Math.max(20, r * 1.25);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "#18141a";
      ctx.lineWidth = tw + 10;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = "#483f3a";
      ctx.lineWidth = tw + 4;
      ctx.stroke();
      traceSmoothPath(ctx, op.pts!);
      ctx.strokeStyle = stonePat ?? "#5c5046";
      ctx.lineWidth = tw;
      ctx.stroke();
    } else {
      ctx.fillStyle = "#18141a";
      dot(ctx, x, y, r * 0.92);
      ctx.fillStyle = stonePat ?? "#5c5046";
      dot(ctx, x, y, r * 0.82);
    }
  } else if (op.k === "cave_chamber") {
    const stonePat = getLevel4Pattern(ctx, "cavern_stone");
    ctx.fillStyle = "#18141a";
    dot(ctx, x, y, r * 0.96);
    ctx.fillStyle = "#483f3a";
    dot(ctx, x, y, r * 0.88);
    ctx.fillStyle = stonePat ?? "#5c5046";
    dot(ctx, x, y, r * 0.80);
  } else if (op.k === "cave_pool") {
    const grad = ctx.createRadialGradient(x - r * 0.14, y - r * 0.14, r * 0.08, x, y, r * 0.74);
    grad.addColorStop(0, "#5ad4e8");
    grad.addColorStop(0.55, "#26748a");
    grad.addColorStop(1, "#123846");
    ctx.fillStyle = "#18141a";
    dot(ctx, x, y, r * 0.78);
    ctx.fillStyle = grad;
    dot(ctx, x, y, r * 0.72);
  } else if (op.k === "cave_lava" && hasPts) {
    const lw = Math.max(12, r * 0.95);
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#7a220e";
    ctx.lineWidth = lw + 5;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#e86424";
    ctx.lineWidth = lw;
    ctx.stroke();
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "#ffd166";
    ctx.lineWidth = Math.max(2, lw * 0.32);
    ctx.stroke();
  } else if (op.k === "cave_crystal") {
    const cr = Math.max(6, r * 0.28);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    const glow = ctx.createRadialGradient(0, 0, 1, 0, 0, cr * 2.4);
    glow.addColorStop(0, "rgba(118, 228, 242, 0.55)");
    glow.addColorStop(1, "rgba(118, 228, 242, 0)");
    ctx.fillStyle = glow;
    dot(ctx, 0, 0, cr * 2.4);
    ctx.fillStyle = "#76e4f2";
    ctx.strokeStyle = "#1b4d5a";
    ctx.lineWidth = 1.2;
    ctx.beginPath();
    ctx.moveTo(0, -cr); ctx.lineTo(cr * 0.7, 0); ctx.lineTo(0, cr); ctx.lineTo(-cr * 0.7, 0); ctx.closePath();
    ctx.fill(); ctx.stroke();
  } else if (op.k === "cave_torch") {
    const tr = Math.max(6, r * 0.26);
    const glow = ctx.createRadialGradient(x, y, 2, x, y, tr * 4.2);
    glow.addColorStop(0, "rgba(255, 168, 72, 0.65)");
    glow.addColorStop(0.5, "rgba(232, 108, 44, 0.22)");
    glow.addColorStop(1, "rgba(232, 108, 44, 0)");
    ctx.fillStyle = glow;
    dot(ctx, x, y, tr * 4.2);
    ctx.fillStyle = "#ffbe55";
    dot(ctx, x, y, tr * 0.65);
  } else if (op.k === "cave_bridge") {
    const bw = r * 0.96, bh = r * 0.38;
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#7c5838";
    ctx.strokeStyle = "#24160c";
    ctx.lineWidth = 1.5;
    ctx.fillRect(-bw * 0.5, -bh * 0.5, bw, bh);
    ctx.strokeRect(-bw * 0.5, -bh * 0.5, bw, bh);
  } else if (op.k === "cave_pillar") {
    ctx.fillStyle = "#3a3029";
    ctx.strokeStyle = "#1a1410";
    ctx.lineWidth = 1.8;
    dot(ctx, x, y, Math.max(8, r * 0.38));
    ctx.stroke();
  } else if (op.k === "cave_door") {
    const dw = Math.max(18, r * 0.72);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.strokeStyle = "#c4b6a4";
    ctx.lineWidth = 3;
    ctx.beginPath(); ctx.moveTo(-dw * 0.5, 0); ctx.lineTo(dw * 0.5, 0); ctx.stroke();
  }
  // --- ORBITAL / STAR SECTOR ---
  else if (op.k === "orb_lane" && hasPts) {
    ctx.lineCap = "round";
    traceSmoothPath(ctx, op.pts!);
    ctx.strokeStyle = "rgba(120, 198, 216, 0.72)";
    ctx.lineWidth = Math.max(2, r * 0.28);
    ctx.setLineDash([7, 6]);
    ctx.stroke();
    ctx.setLineDash([]);
  } else if (op.k === "orb_belt" && hasPts) {
    // Faceted rocky asteroid shards along path (no dashed ring stroke, matching locked Phase 4 solar style)
    const pts = op.pts!;
    for (let i = 1; i < pts.length; i++) {
      const ax = pts[i - 1][0] * W;
      const ay = pts[i - 1][1] * H;
      const bx = pts[i][0] * W;
      const by = pts[i][1] * H;
      const segLen = Math.hypot(bx - ax, by - ay);
      const count = Math.max(3, Math.floor(segLen / 10));
      for (let k = 0; k < count; k++) {
        const t = k / count;
        const rx = ax + (bx - ax) * t + (opRng() - 0.5) * r * 0.6;
        const ry = ay + (by - ay) * t + (opRng() - 0.5) * r * 0.6;
        const sz = 1.6 + opRng() * 2.8;
        ctx.fillStyle = opRng() < 0.5 ? "#9e968c" : "#6c645c";
        ctx.beginPath();
        ctx.moveTo(rx - sz, ry);
        ctx.lineTo(rx - sz * 0.2, ry - sz * 0.85);
        ctx.lineTo(rx + sz * 0.9, ry - sz * 0.2);
        ctx.lineTo(rx + sz * 0.4, ry + sz * 0.85);
        ctx.closePath();
        ctx.fill();
      }
    }
  } else if (op.k === "orb_nebula") {
    const grad = ctx.createRadialGradient(x, y, 2, x, y, r * 1.1);
    grad.addColorStop(0, "rgba(166, 98, 192, 0.36)");
    grad.addColorStop(0.55, "rgba(86, 134, 196, 0.18)");
    grad.addColorStop(1, "rgba(86, 134, 196, 0)");
    ctx.fillStyle = grad;
    dot(ctx, x, y, r * 1.1);
  } else if (op.k === "orb_star") {
    const sr = Math.max(12, r * 0.42);
    const glow = ctx.createRadialGradient(x, y, sr * 0.2, x, y, sr * 2.6);
    glow.addColorStop(0, "#fff8d6");
    glow.addColorStop(0.35, "rgba(255, 192, 86, 0.85)");
    glow.addColorStop(1, "rgba(255, 140, 48, 0)");
    ctx.fillStyle = glow;
    dot(ctx, x, y, sr * 2.6);
    ctx.fillStyle = "#fff4cc";
    dot(ctx, x, y, sr * 0.72);
  } else if (op.k === "orb_station") {
    const sr = Math.max(9, r * 0.32);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.strokeStyle = "#d8e4ec";
    ctx.lineWidth = 2;
    ctx.strokeRect(-sr * 0.7, -sr * 0.7, sr * 1.4, sr * 1.4);
    ctx.fillStyle = "#78c6d8";
    dot(ctx, 0, 0, sr * 0.35);
  } else if (op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon") {
    // Low-angle 3/4 shaded planet + plane-locked Cassini rings matching renderGenres.ts
    const pr = op.k === "orb_ringed" ? Math.max(12, r * 0.38) : op.k === "orb_moon" ? Math.max(5, r * 0.24) : Math.max(9, r * 0.32);
    if (op.k === "orb_ringed") {
      ctx.strokeStyle = "rgba(224, 198, 156, 0.62)";
      ctx.lineWidth = 3.2;
      ctx.beginPath();
      ctx.ellipse(x, y, pr * 2.1, pr * 2.1 * 0.36, -0.14, Math.PI, Math.PI * 2);
      ctx.stroke();
    }
    const pg = ctx.createRadialGradient(x - pr * 0.36, y - pr * 0.34, pr * 0.1, x, y, pr);
    if (op.k === "orb_ringed") {
      pg.addColorStop(0, "#f2d6a8");
      pg.addColorStop(0.55, "#b88a58");
      pg.addColorStop(1, "#20140c");
    } else if (op.k === "orb_moon") {
      pg.addColorStop(0, "#e6dfd4");
      pg.addColorStop(0.6, "#8e867e");
      pg.addColorStop(1, "#1e1a18");
    } else {
      pg.addColorStop(0, "#9ad8ee");
      pg.addColorStop(0.55, "#3e7d9a");
      pg.addColorStop(1, "#0c1c28");
    }
    ctx.fillStyle = pg;
    dot(ctx, x, y, pr);
    if (op.k === "orb_ringed") {
      ctx.strokeStyle = "rgba(238, 214, 174, 0.85)";
      ctx.lineWidth = 3.2;
      ctx.beginPath();
      ctx.ellipse(x, y, pr * 2.1, pr * 2.1 * 0.36, -0.14, 0, Math.PI);
      ctx.stroke();
    }
  } else if (op.k === "orb_blackhole") {
    const br = Math.max(11, r * 0.36);
    const acc = ctx.createRadialGradient(x, y, br * 0.7, x, y, br * 2.5);
    acc.addColorStop(0, "rgba(255, 168, 72, 0.85)");
    acc.addColorStop(0.45, "rgba(184, 72, 42, 0.38)");
    acc.addColorStop(1, "rgba(184, 72, 42, 0)");
    ctx.fillStyle = acc;
    dot(ctx, x, y, br * 2.5);
    ctx.strokeStyle = "rgba(255, 212, 138, 0.85)";
    ctx.lineWidth = 2.2;
    ctx.beginPath(); ctx.ellipse(x, y, br * 1.95, br * 0.52, -0.25, 0, Math.PI * 2); ctx.stroke();
    ctx.fillStyle = "#060609";
    dot(ctx, x, y, br * 0.78);
  } else if (op.k === "orb_wormhole") {
    const wr = Math.max(10, r * 0.34);
    const glow = ctx.createRadialGradient(x, y, wr * 0.2, x, y, wr * 2.1);
    glow.addColorStop(0, "rgba(168, 128, 255, 0.85)");
    glow.addColorStop(0.5, "rgba(96, 178, 240, 0.42)");
    glow.addColorStop(1, "rgba(96, 178, 240, 0)");
    ctx.fillStyle = glow;
    dot(ctx, x, y, wr * 2.1);
    ctx.strokeStyle = "rgba(202, 226, 255, 0.8)";
    ctx.lineWidth = 1.6;
    ctx.setLineDash([4, 3]);
    ctx.beginPath(); ctx.arc(x, y, wr * 1.15, 0, Math.PI * 2); ctx.stroke();
    ctx.setLineDash([]);
  } else if (op.k === "orb_comet") {
    const cr = Math.max(6, r * 0.22);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    const tail = ctx.createLinearGradient(0, 0, -cr * 5.2, 0);
    tail.addColorStop(0, "rgba(154, 224, 255, 0.85)");
    tail.addColorStop(1, "rgba(154, 224, 255, 0)");
    ctx.fillStyle = tail;
    ctx.beginPath();
    ctx.moveTo(0, -cr * 0.65);
    ctx.lineTo(-cr * 5.2, -cr * 1.6);
    ctx.lineTo(-cr * 5.2, cr * 1.6);
    ctx.lineTo(0, cr * 0.65);
    ctx.closePath();
    ctx.fill();
    ctx.fillStyle = "#e8f8ff";
    dot(ctx, 0, 0, cr);
  } else if (op.k === "orb_pulsar") {
    const pr = Math.max(9, r * 0.3);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    const beam = ctx.createLinearGradient(0, -pr * 3.2, 0, pr * 3.2);
    beam.addColorStop(0, "rgba(128, 218, 255, 0)");
    beam.addColorStop(0.5, "rgba(182, 238, 255, 0.85)");
    beam.addColorStop(1, "rgba(128, 218, 255, 0)");
    ctx.strokeStyle = beam;
    ctx.lineWidth = pr * 0.6;
    ctx.beginPath(); ctx.moveTo(0, -pr * 3.2); ctx.lineTo(0, pr * 3.2); ctx.stroke();
    ctx.fillStyle = "#e4f6ff";
    dot(ctx, 0, 0, pr * 0.72);
  } else if (op.k === "orb_warpgate") {
    const gr = Math.max(10, r * 0.34);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.strokeStyle = "#88d4e8";
    ctx.lineWidth = 2.4;
    ctx.beginPath();
    for (let i = 0; i < 6; i++) {
      const a = (i / 6) * Math.PI * 2;
      if (i === 0) ctx.moveTo(Math.cos(a) * gr, Math.sin(a) * gr);
      else ctx.lineTo(Math.cos(a) * gr, Math.sin(a) * gr);
    }
    ctx.closePath();
    ctx.stroke();
    ctx.fillStyle = "rgba(136, 212, 232, 0.32)";
    ctx.fill();
  } else if (op.k === "orb_shipyard") {
    const sr = Math.max(10, r * 0.36);
    ctx.translate(x, y);
    ctx.rotate(rotRad);
    ctx.fillStyle = "#485866";
    ctx.strokeStyle = "#c8d8e4";
    ctx.lineWidth = 1.6;
    ctx.fillRect(-sr * 0.9, -sr * 0.35, sr * 1.8, sr * 0.7);
    ctx.strokeRect(-sr * 0.9, -sr * 0.35, sr * 1.8, sr * 0.7);
    ctx.strokeStyle = "#f0b84c";
    ctx.beginPath();
    ctx.moveTo(-sr * 0.45, -sr * 0.65); ctx.lineTo(-sr * 0.45, sr * 0.65);
    ctx.moveTo(sr * 0.45, -sr * 0.65); ctx.lineTo(sr * 0.45, sr * 0.65);
    ctx.stroke();
  }

  // Selection ring overlay
  if (opts?.selected) {
    ctx.restore();
    ctx.save();
    ctx.strokeStyle = "#ff9c54";
    ctx.lineWidth = 2;
    ctx.setLineDash([5, 4]);
    if (hasPts) {
      traceSmoothPath(ctx, op.pts!);
      ctx.stroke();
    } else if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
      ctx.strokeRect(x - op.w * W * 0.5 - 5, y - op.h * H * 0.5 - 5, op.w * W + 10, op.h * H + 10);
    } else {
      const selR = Math.max(16, r * 0.65) + 6;
      ctx.beginPath();
      ctx.arc(x, y, selR, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.setLineDash([]);
  }

  ctx.restore();
}

const UNDERLAY_KINDS = new Set([
  "city_park", "city_plaza", "city_canal", "city_road", "city_dirt_road",
  "fp_room", "fp_corridor", "fp_rug",
  "cave_carve", "cave_chamber", "cave_pool", "cave_lava",
  "orb_nebula", "orb_belt", "orb_lane", "world_road",
]);

/** Draw ONLY the dashed selection ring for a selected op (used when ops are already baked pre-lighting). */
export function renderBuilderSelection2D(
  ctx: CanvasRenderingContext2D,
  ops?: SculptOp[],
  selectedId?: string | null,
) {
  if (!ops?.length || !selectedId) return;
  const op = ops.find((o) => o.id === selectedId);
  if (!op || op.k === "blank" || op.k === "clear_zone") return;
  const x = op.x * W;
  const y = op.y * H;
  const r = Math.max(8, op.r * W);
  const hasPts = Array.isArray(op.pts) && op.pts.length >= 2;
  ctx.save();
  ctx.strokeStyle = "#ff9c54";
  ctx.lineWidth = 2;
  ctx.setLineDash([5, 4]);
  if (hasPts) {
    traceSmoothPath(ctx, op.pts!);
    ctx.stroke();
  } else if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
    ctx.strokeRect(x - op.w * W * 0.5 - 5, y - op.h * H * 0.5 - 5, op.w * W + 10, op.h * H + 10);
  } else {
    const selR = Math.max(16, r * 0.65) + 6;
    ctx.beginPath();
    ctx.arc(x, y, selR, 0, Math.PI * 2);
    ctx.stroke();
  }
  ctx.setLineDash([]);
  ctx.restore();
}

/** Render all author-placed builder ops on 2D Canvas with proper layer order (underlays → walls → Y-sorted assets). */
export function renderBuilderOps2D(
  ctx: CanvasRenderingContext2D,
  preset: AtlasBase,
  ops?: SculptOp[],
  selectedId?: string | null,
  opts?: { groundOnly?: boolean; sceneCtx?: BuilderRenderContext },
) {
  if (!ops?.length) return;
  const underlays: SculptOp[] = [];
  const walls: SculptOp[] = [];
  const assets: SculptOp[] = [];

  for (const op of ops) {
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (preset === "world" && op.k !== "world_road") continue;
    if (UNDERLAY_KINDS.has(op.k)) underlays.push(op);
    else if (op.k === "city_wall" || op.k === "fp_wall") walls.push(op);
    else assets.push(op);
  }

  // Y-sort 3/4 buildings & trees so placed assets overlap cleanly in consistent painter's depth order
  assets.sort((a, b) => a.y - b.y);

  const sceneCtx = opts?.sceneCtx;
  for (const op of underlays) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId), sceneCtx });
  // When baking 3D ground albedo textures (groundOnly: true), skip 2D walls/trees/buildings/props because Three.js renders real 3D meshes!
  if (opts?.groundOnly) return;
  for (const op of walls) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId), sceneCtx });
  for (const op of assets) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId), sceneCtx });
}

/**
 * Build real Three.js 3D meshes for author-placed builder ops so edits appear in BOTH 2D and 3D!
 * Grounded via sampleGroundY(u, v) (normalized 0..1) so ZERO assets float above slopes or floors.
 */
export function buildBuilderOpsThree(
  preset: AtlasBase,
  ops: SculptOp[] | undefined,
  pbr: PbrTextureSet,
  sampleGroundY?: (u: number, v: number) => number,
): { group: THREE.Group; dispose: () => void } {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  if (!ops?.length) return { group, dispose: () => {} };

  const groundAt = (u: number, v: number): number => {
    if (sampleGroundY) return sampleGroundY(u, v);
    if (preset === "orbital" || preset === "planet") return 0.04;
    return 0.0;
  };

  const unitBox = new THREE.BoxGeometry(1, 1, 1);
  const unitCyl = new THREE.CylinderGeometry(1, 1, 1, 12);
  const unitSphere = new THREE.SphereGeometry(1, 16, 14);
  const roofPrism = new THREE.ConeGeometry(0.74, 1, 4);
  roofPrism.rotateY(Math.PI / 4);
  const treeCone = new THREE.ConeGeometry(0.65, 1, 8);
  disposables.push(unitBox, unitCyl, unitSphere, roofPrism, treeCone);

  const stoneMat = new THREE.MeshStandardMaterial({ map: pbr.stoneDiffuse, bumpMap: pbr.stoneBump, bumpScale: 0.008, roughness: 0.86 });
  const roadMat = new THREE.MeshStandardMaterial({ color: 0x867a6e, roughness: 0.92 });
  const dirtMat = new THREE.MeshStandardMaterial({ color: 0x947858, roughness: 0.95 });
  const waterMat = new THREE.MeshStandardMaterial({ color: 0x2a5d70, roughness: 0.25, metalness: 0.15 });
  const lavaMat = new THREE.MeshStandardMaterial({ color: 0xe86424, emissive: new THREE.Color(0xe85214), emissiveIntensity: 1.5 });
  const wallMat = new THREE.MeshStandardMaterial({ map: pbr.timberWallDiffuse, emissive: new THREE.Color(0xffb454), emissiveMap: pbr.timberWallEmissive, emissiveIntensity: 0.75, roughness: 0.8 });
  const roofMat = new THREE.MeshStandardMaterial({ color: 0xb85c3a, map: pbr.roofTileDiffuse, roughness: 0.72 });
  const woodMat = new THREE.MeshStandardMaterial({ map: pbr.woodPlankDiffuse, roughness: 0.80 });
  const leafMat = new THREE.MeshStandardMaterial({ color: 0x3f6e36, roughness: 0.88 });
  const crysMat = new THREE.MeshStandardMaterial({ color: 0x62d8e8, emissive: new THREE.Color(0x36b8cc), emissiveIntensity: 1.8 });
  const torchMat = new THREE.MeshStandardMaterial({ color: 0xffbe55, emissive: new THREE.Color(0xff8c32), emissiveIntensity: 2.0 });
  const planetMat = new THREE.MeshStandardMaterial({ color: 0x569cb4, roughness: 0.65 });
  const starMat = new THREE.MeshStandardMaterial({ color: 0xfff0b8, emissive: new THREE.Color(0xffb848), emissiveIntensity: 2.2 });
  const rugMat = new THREE.MeshStandardMaterial({ color: 0x7a3428, roughness: 0.9 });
  disposables.push(stoneMat, roadMat, dirtMat, waterMat, lavaMat, wallMat, roofMat, woodMat, leafMat, crysMat, torchMat, planetMat, starMat, rugMat);

  const addRibbon = (pts: Array<[number, number]>, width: number, height: number, mat: THREE.Material, yLift = 0.002) => {
    for (let i = 1; i < pts.length; i++) {
      const [u0, v0] = pts[i - 1];
      const [u1, v1] = pts[i];
      const x0 = (u0 - 0.5) * 2.0, z0 = (v0 - 0.5) * 1.25;
      const x1 = (u1 - 0.5) * 2.0, z1 = (v1 - 0.5) * 1.25;
      const len = Math.hypot(x1 - x0, z1 - z0);
      if (len < 0.002) continue;
      const mx = (x0 + x1) * 0.5, mz = (z0 + z1) * 0.5;
      const gy = groundAt((u0 + u1) * 0.5, (v0 + v1) * 0.5);
      const seg = new THREE.Mesh(unitBox, mat);
      seg.position.set(mx, gy + height * 0.5 + yLift, mz);
      seg.scale.set(len + width * 0.4, height, width);
      seg.rotation.y = -Math.atan2(z1 - z0, x1 - x0);
      seg.receiveShadow = true;
      if (height > 0.01) seg.castShadow = true;
      group.add(seg);
    }
  };

  for (const op of ops) {
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (preset === "world" && op.k !== "stamp" && op.k !== "world_road") continue;
    const wx = (op.x - 0.5) * 2.0;
    const wz = (op.y - 0.5) * 1.25;
    const gy = groundAt(op.x, op.y);
    const scale = Math.max(0.55, Math.min(2.4, op.r / 0.048));
    const rotY = -((op.rot || 0) * Math.PI) / 180;
    const embed = -0.003; // slight foundation embed so nothing ever floats on slopes!

    if (op.pts && op.pts.length >= 2) {
      if (op.k === "city_road" || op.k === "world_road") addRibbon(op.pts, Math.max(0.016, op.r * 1.3), 0.004, roadMat, 0.001);
      else if (op.k === "city_dirt_road") addRibbon(op.pts, Math.max(0.016, op.r * 1.1), 0.003, dirtMat, 0.001);
      else if (op.k === "city_wall") addRibbon(op.pts, Math.max(0.018, op.r * 0.9), 0.042, stoneMat, embed);
      else if (op.k === "city_canal") addRibbon(op.pts, Math.max(0.028, op.r * 1.6), 0.004, waterMat, 0.001);
      else if (op.k === "fp_corridor") addRibbon(op.pts, Math.max(0.04, op.r * 1.8), 0.005, woodMat, 0.001);
      else if (op.k === "fp_wall") addRibbon(op.pts, Math.max(0.014, op.r * 0.8), 0.052, stoneMat, embed);
      else if (op.k === "cave_lava") addRibbon(op.pts, Math.max(0.024, op.r * 1.4), 0.004, lavaMat, 0.001);
      continue;
    }

    // Real 3D meshes for World Map stamps (groves, peaks, volcanoes, citadels, ports, lighthouses, ruins)
    if (op.k === "stamp") {
      const st = op.st || "peak";
      if (st === "pine" || st === "broadleaf" || st === "palm" || st === "deadwood" || st === "swamp") {
        const offsets = [[0, 0, 1], [-0.014, 0.009, 0.82], [0.013, -0.008, 0.78], [0.009, 0.012, 0.7]];
        for (const [ox, oz, ts] of offsets) {
          const s = scale * ts;
          const tg = groundAt(Math.max(0, Math.min(1, op.x + ox * 0.5)), Math.max(0, Math.min(1, op.y + oz * 0.8)));
          const trunk = new THREE.Mesh(unitCyl, woodMat);
          trunk.position.set(wx + ox, tg + 0.006 * s + embed, wz + oz);
          trunk.scale.set(0.003 * s, 0.014 * s, 0.003 * s);
          group.add(trunk);
          if (st !== "deadwood") {
            const canopy = new THREE.Mesh(st === "broadleaf" ? unitSphere : treeCone, leafMat);
            canopy.position.set(wx + ox, tg + 0.020 * s + embed, wz + oz);
            canopy.scale.set(0.014 * s, (st === "broadleaf" ? 0.015 : 0.026) * s, 0.014 * s);
            canopy.castShadow = true;
            group.add(canopy);
          }
        }
      } else if (st === "peak" || st === "volcano" || st === "mesa") {
        const mh = (st === "mesa" ? 0.042 : 0.068) * scale;
        const m = new THREE.Mesh(st === "mesa" ? unitCyl : treeCone, stoneMat);
        m.position.set(wx, gy + mh * 0.5 + embed, wz);
        m.scale.set(0.052 * scale, mh, 0.052 * scale);
        m.castShadow = true; m.receiveShadow = true; group.add(m);
        if (st === "volcano") {
          const cr = new THREE.Mesh(unitCyl, lavaMat);
          cr.position.set(wx, gy + mh * 0.92 + embed, wz);
          cr.scale.set(0.012 * scale, 0.008 * scale, 0.012 * scale);
          group.add(cr);
        }
      } else {
        // Citadel, lighthouse, port, ruins -> real grounded 3D stone architecture
        const th = (st === "lighthouse" ? 0.072 : st === "ruins" ? 0.026 : 0.048) * scale;
        const tw = st === "lighthouse" ? 0.014 : 0.036;
        const m = new THREE.Mesh(st === "lighthouse" ? unitCyl : unitBox, stoneMat);
        m.position.set(wx, gy + th * 0.5 + embed, wz);
        m.scale.set(tw * scale, th, tw * scale);
        m.castShadow = true; m.receiveShadow = true; group.add(m);
        if (st === "lighthouse") {
          const beacon = new THREE.Mesh(unitSphere, torchMat);
          beacon.position.set(wx, gy + th + 0.005 * scale + embed, wz);
          beacon.scale.set(0.008 * scale, 0.008 * scale, 0.008 * scale);
          group.add(beacon);
        }
      }
      continue;
    }

    if (op.k === "city_house") {
      const h = 0.036 * scale;
      const m = new THREE.Mesh(unitBox, wallMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.044 * scale, h, 0.034 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
      const rf = new THREE.Mesh(roofPrism, roofMat);
      rf.position.set(wx, gy + h + 0.011 * scale + embed, wz);
      rf.scale.set(0.050 * scale, 0.024 * scale, 0.040 * scale);
      rf.rotation.y = rotY;
      rf.castShadow = true; group.add(rf);
    } else if (op.k === "city_manor") {
      const h = 0.044 * scale;
      const m = new THREE.Mesh(unitBox, wallMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.068 * scale, h, 0.046 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
      const rf = new THREE.Mesh(roofPrism, roofMat);
      rf.position.set(wx, gy + h + 0.012 * scale + embed, wz);
      rf.scale.set(0.074 * scale, 0.026 * scale, 0.052 * scale);
      rf.rotation.y = rotY;
      rf.castShadow = true; group.add(rf);
    } else if (op.k === "city_tower" || op.k === "city_lighthouse" || op.k === "city_mill") {
      const h = (op.k === "city_lighthouse" ? 0.082 : 0.068) * scale;
      const t = new THREE.Mesh(unitCyl, stoneMat);
      t.position.set(wx, gy + h * 0.5 + embed, wz);
      t.scale.set(0.019 * scale, h, 0.019 * scale);
      t.castShadow = true; t.receiveShadow = true; group.add(t);
    } else if (op.k === "city_keep" || op.k === "city_fort" || op.k === "city_depot") {
      const h = (op.k === "city_depot" ? 0.036 : 0.062) * scale;
      const k = new THREE.Mesh(unitBox, stoneMat);
      k.position.set(wx, gy + h * 0.5 + embed, wz);
      k.scale.set(0.064 * scale, h, 0.056 * scale);
      k.rotation.y = rotY;
      k.castShadow = true; k.receiveShadow = true; group.add(k);
    } else if (op.k === "city_gate" || op.k === "city_bridge" || op.k === "city_dock" || op.k === "city_monument" || op.k === "city_fountain") {
      const h = op.k === "city_gate" || op.k === "city_monument" ? 0.046 * scale : 0.014 * scale;
      const mat = op.k === "city_dock" ? woodMat : stoneMat;
      const m = new THREE.Mesh(op.k === "city_fountain" ? unitCyl : unitBox, mat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.052 * scale, h, 0.028 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; m.receiveShadow = true; group.add(m);
    } else if (op.k === "city_market") {
      const h = 0.022 * scale;
      const m = new THREE.Mesh(unitBox, roofMat);
      m.position.set(wx, gy + h * 0.5 + embed, wz);
      m.scale.set(0.040 * scale, h, 0.024 * scale);
      m.rotation.y = rotY;
      m.castShadow = true; group.add(m);
    } else if (op.k === "city_tree" || op.k === "city_garden" || op.k === "cave_tree" || op.k === "cave_mushroom") {
      // Multi-canopy 3D tree cluster with cast shadows (never a flat 2D sticker)
      const treeParts = [[0, 0, 1], [-0.008, 0.006, 0.72], [0.007, -0.005, 0.68]];
      for (const [ox, oz, ts] of treeParts) {
        const s = scale * ts;
        const trunk = new THREE.Mesh(unitCyl, woodMat);
        trunk.position.set(wx + ox, gy + 0.009 * s + embed, wz + oz);
        trunk.scale.set(0.004 * s, 0.018 * s, 0.004 * s);
        group.add(trunk);
        const canopy = new THREE.Mesh(unitSphere, leafMat);
        canopy.position.set(wx + ox, gy + 0.024 * s + embed, wz + oz);
        canopy.scale.set(0.018 * s, 0.020 * s, 0.018 * s);
        canopy.castShadow = true;
        group.add(canopy);
      }
    } else if (op.k === "fp_room") {
      const rw = (op.w ? op.w * 2.0 : 0.14 * scale);
      const rd = (op.h ? op.h * 1.25 : 0.10 * scale);
      const floor = new THREE.Mesh(unitBox, woodMat);
      floor.position.set(wx, gy + 0.002, wz);
      floor.scale.set(rw, 0.004, rd);
      floor.receiveShadow = true; group.add(floor);
    } else if (op.k === "fp_table" || op.k === "fp_alchemy" || op.k === "fp_throne" || op.k === "fp_harp") {
      const th = 0.020 * scale;
      const rad = 0.024 * scale;
      // Tabletop + grounded central pedestal so it never floats!
      const ped = new THREE.Mesh(unitCyl, woodMat);
      ped.position.set(wx, gy + th * 0.45 + embed, wz);
      ped.scale.set(rad * 0.28, th * 0.9, rad * 0.28);
      ped.castShadow = true; group.add(ped);
      const top = new THREE.Mesh(unitCyl, woodMat);
      top.position.set(wx, gy + th + embed, wz);
      top.scale.set(rad, 0.005 * scale, rad);
      top.castShadow = true; group.add(top);
    } else if (op.k === "fp_bed") {
      const h = 0.018 * scale;
      const bd = new THREE.Mesh(unitBox, roofMat);
      bd.position.set(wx, gy + h * 0.5 + embed, wz);
      bd.scale.set(0.044 * scale, h, 0.062 * scale);
      bd.rotation.y = rotY;
      bd.castShadow = true; group.add(bd);
    } else if (op.k === "fp_hearth" || op.k === "fp_bookshelf" || op.k === "fp_weapons") {
      const h = 0.048 * scale;
      const hr = new THREE.Mesh(unitBox, op.k === "fp_hearth" ? stoneMat : woodMat);
      hr.position.set(wx, gy + h * 0.5 + embed, wz);
      hr.scale.set(0.048 * scale, h, 0.024 * scale);
      hr.rotation.y = rotY;
      hr.castShadow = true; group.add(hr);
    } else if (op.k === "fp_pillar" || op.k === "fp_spiral" || op.k === "cave_pillar" || op.k === "cave_cairn" || op.k === "cave_ruins") {
      const h = 0.056 * scale;
      const p = new THREE.Mesh(unitCyl, stoneMat);
      p.position.set(wx, gy + h * 0.5 + embed, wz);
      p.scale.set(0.014 * scale, h, 0.014 * scale);
      p.castShadow = true; group.add(p);
    } else if (op.k === "fp_rug") {
      const rg = new THREE.Mesh(unitBox, rugMat);
      rg.position.set(wx, gy + 0.002, wz);
      rg.scale.set(0.062 * scale, 0.002, 0.042 * scale);
      rg.rotation.y = rotY;
      group.add(rg);
    } else if (op.k === "fp_chest" || op.k === "cave_camp" || op.k === "cave_rope_bridge") {
      const h = op.k === "cave_rope_bridge" ? 0.008 * scale : 0.020 * scale;
      const ch = new THREE.Mesh(unitBox, woodMat);
      ch.position.set(wx, gy + h * 0.5 + embed, wz);
      ch.scale.set(op.k === "cave_rope_bridge" ? 0.058 * scale : 0.028 * scale, h, 0.020 * scale);
      ch.rotation.y = rotY;
      ch.castShadow = true; group.add(ch);
    } else if (op.k === "cave_crystal" || op.k === "cave_waterfall" || op.k === "cave_geyser") {
      const h = 0.034 * scale;
      const cr = new THREE.Mesh(unitSphere, crysMat);
      cr.position.set(wx, gy + h * 0.45 + embed, wz);
      cr.scale.set(0.016 * scale, h, 0.016 * scale);
      group.add(cr);
    } else if (op.k === "cave_torch") {
      const post = new THREE.Mesh(unitCyl, woodMat);
      post.position.set(wx, gy + 0.014 * scale + embed, wz);
      post.scale.set(0.004 * scale, 0.028 * scale, 0.004 * scale);
      group.add(post);
      const flame = new THREE.Mesh(unitSphere, torchMat);
      flame.position.set(wx, gy + 0.030 * scale + embed, wz);
      flame.scale.set(0.008 * scale, 0.011 * scale, 0.008 * scale);
      group.add(flame);
    } else if (
      op.k === "orb_star" || op.k === "orb_planet" || op.k === "orb_ringed" || op.k === "orb_moon" || op.k === "orb_station" ||
      op.k === "orb_blackhole" || op.k === "orb_wormhole" || op.k === "orb_comet" || op.k === "orb_pulsar" || op.k === "orb_warpgate" || op.k === "orb_shipyard"
    ) {
      const rad =
        op.k === "orb_star" || op.k === "orb_pulsar" ? 0.058
          : op.k === "orb_ringed" || op.k === "orb_blackhole" ? 0.048
            : op.k === "orb_moon" || op.k === "orb_comet" ? 0.018
              : 0.032;
      const isBox = op.k === "orb_station" || op.k === "orb_shipyard" || op.k === "orb_warpgate";
      const mat = op.k === "orb_star" || op.k === "orb_pulsar" ? starMat : op.k === "orb_wormhole" || op.k === "orb_comet" ? crysMat : planetMat;
      const pl = new THREE.Mesh(isBox ? unitBox : unitSphere, mat);
      pl.position.set(wx, gy, wz);
      pl.scale.set(rad * scale, rad * scale, rad * scale);
      group.add(pl);
    }
  }

  return { group, dispose: () => { for (const d of disposables) d.dispose(); } };
}
