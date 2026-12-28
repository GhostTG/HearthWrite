import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W } from "./engine";
import { l4BroadleafTree, l4ContactShadow, l4GlowBloom, l4PineTree } from "./tier3Assets/level4Primitives";
import { createPixelAtlasPattern, createPixelGroundPattern, drawBuildingTransitionDecals, drawPixelAtlasSprite, drawPixelBridge, drawPixelRoadPolyline, drawPixelTiledSegment, quantizeCompassDir, settingToPixelGenre, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import * as CT from "./renderCityTheme";
const { COMPASS_TO_RAD, buildingFacingToCompass, clamp, lerp, smoothstep, sstep, hash2, noise2, fbm, distToSegment, nearestRoadFacingInfo, distToPolyline, pointInPolygon, distToPolygonEdge, isBlockedByUserOps, themeForSetting, makeOffscreen, renderCityTerrainPass, drawCropField } = CT;
type CityTheme = CT.CityTheme; type BuildingFacing = CT.BuildingFacing; type BuildingLot = CT.BuildingLot; type BridgeSpan = CT.BridgeSpan; type PierAnchor = CT.PierAnchor; type WallSeg = CT.WallSeg;
void AP; void H; void W; void l4BroadleafTree; void l4ContactShadow; void l4GlowBloom; void l4PineTree; void createPixelAtlasPattern; void createPixelGroundPattern; void drawBuildingTransitionDecals; void drawPixelAtlasSprite; void drawPixelBridge; void drawPixelRoadPolyline; void drawPixelTiledSegment; void quantizeCompassDir; void settingToPixelGenre; void COMPASS_TO_RAD; void buildingFacingToCompass; void clamp; void lerp; void smoothstep; void sstep; void hash2; void noise2; void fbm; void distToSegment; void nearestRoadFacingInfo; void distToPolyline; void pointInPolygon; void distToPolygonEdge; void isBlockedByUserOps; void themeForSetting; void makeOffscreen; void renderCityTerrainPass; void drawCropField;

export function drawRimWorldBuilding(
  ctx: CanvasRenderingContext2D,
  lot: BuildingLot,
  theme: CityTheme,
  rng: () => number,
  isNightOrDusk: boolean,
): void {
  const { x, y, w, h, kind } = lot;
  const facing: BuildingFacing = lot.facing ?? "south";
  const orient: "h" | "v" = kind === "house" ? (facing === "east" || facing === "west" ? "v" : "h") : lot.orient;
  const facadeH = Math.max(9, Math.min(15, Math.round(h * 0.24)));
  const roofH = h - facadeH;

  ctx.save();
  ctx.fillStyle = "rgba(8, 10, 8, 0.38)";
  ctx.fillRect(x + 4, y + 6, w, h);

  // North-facing entrance stoop & porch awning (peeking out toward street on the North side)
  if (kind === "house" && facing === "north") {
    const px = x + w * 0.5;
    // Stone entry doorstep on North side
    ctx.fillStyle = theme.wallTop;
    ctx.fillRect(px - 7, y - 5, 14, 6);
    ctx.strokeStyle = AP.c318;
    ctx.lineWidth = 0.9;
    ctx.strokeRect(px - 7, y - 5, 14, 6);
    // Warm entry lantern glow spilling north toward the street
    if (isNightOrDusk) {
      const lg = ctx.createRadialGradient(px, y - 3, 1, px, y - 3, 13);
      lg.addColorStop(0, "rgba(255, 214, 128, 0.42)");
      lg.addColorStop(1, "rgba(255, 214, 128, 0)");
      ctx.fillStyle = lg;
      ctx.beginPath();
      ctx.arc(px, y - 3, 13, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  // East or West street-facing entrance awning + stone stoop (consistent 3/4 side eaves, zero rotation)
  if (kind === "house" && (facing === "east" || facing === "west")) {
    const py = y + Math.round(roofH * 0.58);
    const sideX = facing === "east" ? x + w : x - 6;
    ctx.fillStyle = theme.wallTop;
    ctx.fillRect(sideX, py - 6, 6, 12);
    ctx.strokeStyle = AP.c318;
    ctx.lineWidth = 0.9;
    ctx.strokeRect(sideX, py - 6, 6, 12);
    // Timber porch awning overhang
    ctx.fillStyle = theme.isSciFi ? AP.c319 : AP.c320;
    ctx.fillRect(facing === "east" ? x + w - 1 : x - 4, py - 5, 5, 10);
    ctx.strokeRect(facing === "east" ? x + w - 1 : x - 4, py - 5, 5, 10);
    if (isNightOrDusk) {
      const lx = facing === "east" ? x + w + 4 : x - 4;
      const lg = ctx.createRadialGradient(lx, py, 1, lx, py, 13);
      lg.addColorStop(0, "rgba(255, 214, 128, 0.42)");
      lg.addColorStop(1, "rgba(255, 214, 128, 0)");
      ctx.fillStyle = lg;
      ctx.beginPath();
      ctx.arc(lx, py, 13, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  // 3/4 South wall elevation (front facade if facing south, rear wall if facing north, gable side wall if east/west)
  const isSouthFront = kind !== "house" || facing === "south";
  const fg = ctx.createLinearGradient(0, y + roofH, 0, y + h);
  fg.addColorStop(0, kind === "keep" ? theme.wallTop : isSouthFront ? theme.facadeLight : theme.facadeDark);
  fg.addColorStop(1, kind === "keep" ? theme.wallFace : theme.facadeDark);
  ctx.fillStyle = fg;
  ctx.fillRect(x, y + roofH, w, facadeH);
  ctx.fillStyle = "rgba(28, 22, 18, 0.42)";
  ctx.fillRect(x, y + h - 3, w, 3);

  // Subtle timber framing posts on rear/side walls so they read as architectural back/gable faces
  if (!isSouthFront && !theme.isSciFi) {
    ctx.fillStyle = "rgba(42, 30, 20, 0.35)";
    ctx.fillRect(x + 2, y + roofH, 2.2, facadeH);
    ctx.fillRect(x + w - 4.2, y + roofH, 2.2, facadeH);
    if (facing === "east" || facing === "west") {
      ctx.fillRect(x + Math.round(w * 0.5) - 1, y + roofH, 2, facadeH);
    }
  }

  const winCount = isSouthFront
    ? Math.max(2, Math.min(5, Math.floor((w - 10) / 14)))
    : Math.max(1, Math.min(2, Math.floor((w - 14) / 22)));
  const doorIdx = isSouthFront ? Math.floor(winCount / 2) : -1;
  const stepX = w / (winCount + 1);
  for (let i = 0; i < winCount; i++) {
    const wx = x + stepX * (i + 1);
    if (i === doorIdx && w >= 36) {
      // Stone front doorstep for South-facing main entrance
      ctx.fillStyle = theme.wallTop;
      ctx.fillRect(wx - 5.5, y + h - 1, 11, 3.5);
      ctx.fillStyle = theme.isSciFi ? AP.c321 : AP.c322;
      ctx.fillRect(wx - 4, y + h - facadeH * 0.78, 8, facadeH * 0.78);
      ctx.strokeStyle = AP.c014;
      ctx.lineWidth = 1;
      ctx.strokeRect(wx - 4, y + h - facadeH * 0.78, 8, facadeH * 0.78);
    } else {
      const lit = isNightOrDusk ? rng() < (isSouthFront ? 0.74 : 0.42) : rng() < 0.24;
      ctx.fillStyle = lit ? theme.windowGlow : theme.windowDark;
      const winW = isSouthFront ? 6.4 : 4.8;
      const winH = isSouthFront ? Math.max(4.5, facadeH - 5.5) : Math.max(3.6, facadeH - 6.8);
      ctx.fillRect(wx - winW * 0.5, y + roofH + 2.5, winW, winH);
      ctx.strokeStyle = AP.c266;
      ctx.lineWidth = 0.9;
      ctx.strokeRect(wx - winW * 0.5, y + roofH + 2.5, winW, winH);
    }
  }

  // Small rear-yard accent (woodpile/barrel) on North-facing houses' back wall
  if (kind === "house" && facing === "north" && !theme.isSciFi && w >= 42) {
    ctx.fillStyle = AP.c323;
    ctx.fillRect(x + 4, y + h - 4.5, 7, 4.5);
    ctx.strokeStyle = AP.c324;
    ctx.lineWidth = 0.75;
    ctx.strokeRect(x + 4, y + h - 4.5, 7, 4.5);
  }

  if (kind === "keep") {
    // Fortified stone donjon roof with crenellated parapet & corner turrets!
    ctx.fillStyle = theme.wallTop;
    ctx.fillRect(x, y, w, roofH);
    ctx.fillStyle = AP.c325;
    ctx.fillRect(x + 7, y + 7, Math.max(8, w - 14), Math.max(8, roofH - 14));
    ctx.strokeStyle = AP.c326;
    ctx.lineWidth = 1.2;
    ctx.strokeRect(x + 7, y + 7, Math.max(8, w - 14), Math.max(8, roofH - 14));
    // Merlons
    ctx.fillStyle = theme.wallCrest;
    for (let mx = x + 4; mx < x + w - 8; mx += 11) {
      ctx.fillRect(mx, y - 1, 6, 4);
      ctx.fillRect(mx, y + roofH - 3, 6, 4);
    }
    for (const [tx, ty] of [[x, y], [x + w, y], [x, y + roofH], [x + w, y + roofH]]) {
      ctx.fillStyle = theme.wallCrest;
      ctx.beginPath();
      ctx.arc(tx, ty, 7, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
    }
  } else if (kind === "civic") {
    const [rLight, rMid, rDome] = theme.civicRoof;
    const rg = ctx.createLinearGradient(0, y, 0, y + roofH);
    rg.addColorStop(0, rLight);
    rg.addColorStop(0.5, rMid);
    rg.addColorStop(1, AP.c327);
    ctx.fillStyle = rg;
    ctx.fillRect(x - 1, y, w + 2, roofH);

    ctx.strokeStyle = "rgba(18, 28, 26, 0.25)";
    ctx.lineWidth = 1;
    for (let ry = y + 7; ry < y + roofH; ry += 7) {
      ctx.beginPath();
      ctx.moveTo(x, ry);
      ctx.lineTo(x + w, ry);
      ctx.stroke();
    }

    const dcx = x + w * 0.5;
    const dcy = y + roofH * 0.5;
    const dr = Math.min(w * 0.22, roofH * 0.44, 22);
    l4ContactShadow(ctx, dcx + 3, dcy + 4, dr, dr * 0.85, 0.35);
    const dg = ctx.createRadialGradient(dcx - dr * 0.32, dcy - dr * 0.32, dr * 0.1, dcx, dcy, dr);
    dg.addColorStop(0, AP.c328);
    dg.addColorStop(0.52, rDome);
    dg.addColorStop(1, AP.c329);
    ctx.fillStyle = dg;
    ctx.beginPath();
    ctx.arc(dcx, dcy, dr, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = AP.c330;
    ctx.lineWidth = 1.4;
    ctx.stroke();
  } else {
    const [sunSlope, shadeSlope] = theme.roofPalettes[Math.floor(rng() * theme.roofPalettes.length)];
    if (orient === "h") {
      const midY = y + Math.round(roofH * 0.48);
      const gTop = ctx.createLinearGradient(0, y, 0, midY);
      gTop.addColorStop(0, sunSlope);
      gTop.addColorStop(1, shadeSlope);
      ctx.fillStyle = gTop;
      ctx.fillRect(x - 1, y, w + 2, midY - y);
      ctx.fillStyle = shadeSlope;
      ctx.fillRect(x - 1, midY, w + 2, y + roofH - midY);
      ctx.strokeStyle = "rgba(16, 12, 8, 0.18)";
      ctx.lineWidth = 0.9;
      for (let ry = y + 6; ry < y + roofH; ry += 6) {
        ctx.beginPath();
        ctx.moveTo(x, ry);
        ctx.lineTo(x + w, ry);
        ctx.stroke();
      }
      ctx.strokeStyle = "rgba(255, 240, 214, 0.42)";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(x, midY);
      ctx.lineTo(x + w, midY);
      ctx.stroke();
    } else {
      const midX = x + Math.round(w * 0.5);
      ctx.fillStyle = sunSlope;
      ctx.fillRect(x - 1, y, midX - x + 1, roofH);
      ctx.fillStyle = shadeSlope;
      ctx.fillRect(midX, y, x + w - midX + 1, roofH);
      ctx.strokeStyle = "rgba(16, 12, 8, 0.18)";
      ctx.lineWidth = 0.9;
      for (let rx = x + 6; rx < x + w; rx += 6) {
        ctx.beginPath();
        ctx.moveTo(rx, y);
        ctx.lineTo(rx, y + roofH);
        ctx.stroke();
      }
      ctx.strokeStyle = "rgba(255, 240, 214, 0.42)";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(midX, y);
      ctx.lineTo(midX, y + roofH);
      ctx.stroke();
    }

    if (!theme.isSciFi && w >= 38 && roofH >= 22 && rng() < 0.74) {
      const chX = x + Math.round(w * (0.22 + rng() * 0.56));
      const chY = y + Math.round(roofH * 0.25);
      ctx.fillStyle = AP.c331;
      ctx.strokeStyle = AP.c332;
      ctx.lineWidth = 1;
      ctx.fillRect(chX, chY, 6.5, 6.5);
      ctx.strokeRect(chX, chY, 6.5, 6.5);
      ctx.fillStyle = AP.c333;
      ctx.fillRect(chX + 1.8, chY + 1.8, 2.8, 2.8);
    }
  }

  ctx.strokeStyle = AP.c318;
  ctx.lineWidth = 1.35;
  ctx.strokeRect(x, y, w, h);
  ctx.beginPath();
  ctx.moveTo(x, y + roofH);
  ctx.lineTo(x + w, y + roofH);
  ctx.stroke();
  ctx.restore();
}

export function drawCurtainWallSegment(
  ctx: CanvasRenderingContext2D,
  seg: WallSeg,
  theme: CityTheme,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  if (drawPixelTiledSegment(ctx, pixelGenre, "37-stonewall-h", seg.x1, seg.y1, seg.x2, seg.y2, 24)) {
    return;
  }
  const { x1, y1, x2, y2 } = seg;
  const dx = x2 - x1;
  const dy = y2 - y1;
  const len = Math.hypot(dx, dy);
  if (len < 6) return;
  const ang = Math.atan2(dy, dx);

  ctx.save();
  ctx.translate(x1, y1);
  ctx.rotate(ang);
  ctx.fillStyle = "rgba(8, 10, 8, 0.38)";
  ctx.fillRect(0, -4, len, 18);
  ctx.fillStyle = theme.wallFace;
  ctx.fillRect(0, 1, len, 9);
  ctx.fillStyle = theme.wallTop;
  ctx.fillRect(0, -6, len, 8);
  ctx.fillStyle = theme.wallCrest;
  ctx.strokeStyle = AP.c334;
  ctx.lineWidth = 0.85;
  for (let mx = 4; mx < len - 8; mx += 12) {
    ctx.fillRect(mx, -7, 7, 4);
    ctx.strokeRect(mx, -7, 7, 4);
  }
  ctx.strokeStyle = AP.c335;
  ctx.lineWidth = 1.35;
  ctx.strokeRect(0, -6, len, 16);
  ctx.restore();
}

export function drawCrenellatedTower(ctx: CanvasRenderingContext2D, x: number, y: number, r: number, theme: CityTheme): void {
  ctx.save();
  l4ContactShadow(ctx, x + 3, y + 5, r + 2, r + 1, 0.42);
  ctx.fillStyle = theme.wallFace;
  ctx.beginPath();
  ctx.arc(x, y + 3, r, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = AP.c335;
  ctx.lineWidth = 1.4;
  ctx.stroke();

  ctx.fillStyle = theme.wallTop;
  ctx.beginPath();
  ctx.arc(x, y, r, 0, Math.PI * 2);
  ctx.fill();
  ctx.stroke();

  ctx.fillStyle = AP.c336;
  ctx.beginPath();
  ctx.arc(x, y, r * 0.62, 0, Math.PI * 2);
  ctx.fill();

  ctx.fillStyle = theme.wallCrest;
  for (let i = 0; i < 8; i++) {
    const a = (i / 8) * Math.PI * 2;
    ctx.beginPath();
    ctx.arc(x + Math.cos(a) * (r * 0.84), y + Math.sin(a) * (r * 0.84), 2.4, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = AP.c334;
    ctx.lineWidth = 0.75;
    ctx.stroke();
  }
  ctx.restore();
}

export function drawQuayAnchoredPier(
  ctx: CanvasRenderingContext2D,
  pier: PierAnchor,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  const cx = pier.bx + pier.dirX * pier.len * 0.5;
  const cy = pier.by + pier.dirY * pier.len * 0.5;
  const pierAng = Math.atan2(pier.dirY, pier.dirX) - Math.PI * 0.5;
  if (drawPixelAtlasSprite(ctx, pixelGenre === "fantasy" ? "fantasy" : pixelGenre, "f31-pier", cx, cy, Math.max(36, pier.len * 1.15), pierAng)
    || drawPixelAtlasSprite(ctx, "fantasy", "f31-pier", cx, cy, Math.max(36, pier.len * 1.15), pierAng)) {
    return;
  }
  const { bx, by, dirX, dirY, len } = pier;
  const ang = Math.atan2(dirY, dirX);
  const w = 12;

  ctx.save();
  ctx.translate(bx, by);
  ctx.rotate(ang);
  const startX = -8;
  const totalLen = len + 8;

  ctx.fillStyle = "rgba(8, 16, 24, 0.42)";
  ctx.fillRect(startX + 4, -w * 0.5 + 4, totalLen, w);
  ctx.fillStyle = AP.c337;
  ctx.strokeStyle = AP.c338;
  ctx.lineWidth = 1.25;
  ctx.fillRect(startX, -w * 0.5, totalLen, w);
  ctx.strokeRect(startX, -w * 0.5, totalLen, w);

  ctx.strokeStyle = "rgba(38, 24, 14, 0.55)";
  ctx.lineWidth = 0.95;
  for (let px = startX + 5; px < startX + totalLen; px += 5) {
    ctx.beginPath();
    ctx.moveTo(px, -w * 0.5);
    ctx.lineTo(px, w * 0.5);
    ctx.stroke();
  }

  ctx.fillStyle = AP.c339;
  for (const px of [startX + 3, len - 2]) {
    for (const py of [-w * 0.5, w * 0.5]) {
      ctx.beginPath();
      ctx.arc(px, py, 2.0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
    }
  }

  // Moored wooden skiff resting alongside the pier tip
  ctx.save();
  ctx.translate(len - 3, w * 0.5 + 7.5);
  ctx.rotate(Math.PI * 0.46);
  ctx.fillStyle = "rgba(6, 14, 22, 0.36)";
  ctx.beginPath();
  ctx.ellipse(2, 3, 12, 4.4, 0, 0, Math.PI * 2);
  ctx.fill();
  ctx.fillStyle = AP.c340;
  ctx.strokeStyle = AP.c341;
  ctx.lineWidth = 1.1;
  ctx.beginPath();
  ctx.moveTo(-12, 0);
  ctx.quadraticCurveTo(0, -6, 12, 0);
  ctx.quadraticCurveTo(0, 6, -12, 0);
  ctx.closePath();
  ctx.fill();
  ctx.stroke();
  ctx.fillStyle = AP.c342;
  ctx.fillRect(-4.5, -2.2, 2.2, 4.4);
  ctx.fillRect(2.5, -2.2, 2.2, 4.4);
  ctx.restore();
  ctx.restore();
}

export function drawSeamlessCobbleBridge(
  ctx: CanvasRenderingContext2D,
  bridge: BridgeSpan,
  cobblePat: CanvasPattern | null,
  theme: CityTheme,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  if (drawPixelBridge(ctx, pixelGenre, bridge.cx, bridge.cy, bridge.span, bridge.width, bridge.angle)) {
    return;
  }
  const { cx, cy, span, width, angle } = bridge;
  const halfS = span * 0.5;
  const halfW = width * 0.5;

  ctx.save();
  ctx.translate(cx, cy);
  ctx.rotate(angle);
  ctx.fillStyle = "rgba(6, 14, 22, 0.46)";
  ctx.fillRect(-halfS + 4, -halfW + 6, span - 8, width + 6);

  ctx.save();
  ctx.beginPath();
  ctx.rect(-halfS, -halfW, span, width);
  ctx.clip();
  ctx.rotate(-angle);
  ctx.translate(-cx, -cy);
  ctx.fillStyle = cobblePat ?? AP.c030;
  ctx.fillRect(cx - span, cy - span, span * 2, span * 2);
  ctx.restore();

  ctx.fillStyle = theme.wallTop;
  ctx.strokeStyle = AP.c343;
  ctx.lineWidth = 1.25;
  ctx.fillRect(-halfS, -halfW - 4.5, span, 5);
  ctx.strokeRect(-halfS, -halfW - 4.5, span, 5);
  ctx.fillRect(-halfS, halfW - 0.5, span, 5);
  ctx.strokeRect(-halfS, halfW - 0.5, span, 5);
  ctx.fillStyle = theme.wallFace;
  ctx.beginPath();
  ctx.moveTo(-halfS, halfW + 4.5);
  ctx.lineTo(halfS, halfW + 4.5);
  ctx.lineTo(halfS, halfW + 12);
  ctx.quadraticCurveTo(0, halfW + 4.5, -halfS, halfW + 12);
  ctx.closePath();
  ctx.fill();
  ctx.stroke();

  for (const bx of [-halfS + 3, halfS - 3]) {
    for (const by of [-halfW - 2, halfW + 2]) {
      ctx.fillStyle = theme.wallCrest;
      ctx.fillRect(bx - 3, by - 3, 6, 6);
      ctx.strokeRect(bx - 3, by - 3, 6, 6);
      ctx.fillStyle = theme.windowGlow;
      ctx.beginPath();
      ctx.arc(bx, by, 1.8, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  ctx.restore();
}

export function drawMarketPlazaFeatures(
  ctx: CanvasRenderingContext2D,
  px: number,
  py: number,
  plazaR: number,
  theme: CityTheme,
  withStalls = true,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  const focalSlug: Record<PixelAtlasGenre, string> = {
    fantasy: "f22-fountain",
    scifi: "12-shield-gen",
    contemporary: "15-bench",
    historical: "15-newsstand",
    postApoc: "13-barrel-fire",
    interiors: "17-stone-hearth",
    dungeon: "d46-rune-circle-arcane",
    cavern: "c46-campfire-lit",
  };
  const stallSlug: Record<PixelAtlasGenre, string> = {
    fantasy: "f23-market-stall",
    scifi: "18-cargo-pod",
    contemporary: "15-bench",
    historical: "15-newsstand",
    postApoc: "10-tent",
    interiors: "14-table-chairs",
    dungeon: "d34-brazier-lit",
    cavern: "c48-lantern-post",
  };
  const ringSlug = plazaR >= 34 ? "dec-plaza-ring-lg" : "dec-plaza-ring-sm";
  drawPixelAtlasSprite(ctx, pixelGenre, ringSlug, px, py, Math.max(44, plazaR * 1.9), 0);
  const focalDrawn = drawPixelAtlasSprite(ctx, pixelGenre, focalSlug[pixelGenre], px, py, Math.max(24, Math.min(44, plazaR * 0.92)));
  if (focalDrawn) {
    if (withStalls) {
      const off = plazaR * 0.62;
      const dirs = [[-1, -1], [1, -1], [-1, 1], [1, 1]];
      const sSz = Math.max(22, Math.min(34, plazaR * 0.66));
      for (const [dx, dy] of dirs) {
        drawPixelAtlasSprite(ctx, pixelGenre, stallSlug[pixelGenre], px + dx * off, py + dy * off, sSz);
      }
    }
    return;
  }

  ctx.save();
  const r = Math.min(18, plazaR * 0.42);
  l4ContactShadow(ctx, px + 3, py + 5, r + 3, r + 1, 0.36);

  const traceOct = (rad: number, oy = 0) => {
    ctx.beginPath();
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + Math.PI / 8;
      const vx = px + Math.cos(a) * rad;
      const vy = py + oy + Math.sin(a) * rad;
      if (i === 0) ctx.moveTo(vx, vy);
      else ctx.lineTo(vx, vy);
    }
    ctx.closePath();
  };

  ctx.fillStyle = theme.wallFace;
  traceOct(r, 3.2);
  ctx.fill();
  ctx.strokeStyle = AP.c343;
  ctx.lineWidth = 1.3;
  ctx.stroke();

  ctx.fillStyle = theme.wallCrest;
  traceOct(r, 0);
  ctx.fill();
  ctx.stroke();

  const wg = ctx.createRadialGradient(px - 3, py - 3, 2, px, py, r * 0.72);
  wg.addColorStop(0, AP.c344);
  wg.addColorStop(0.65, AP.c345);
  wg.addColorStop(1, AP.c346);
  ctx.fillStyle = wg;
  traceOct(r * 0.72, 0);
  ctx.fill();
  ctx.strokeStyle = AP.c347;
  ctx.lineWidth = 0.9;
  ctx.stroke();

  ctx.fillStyle = theme.wallTop;
  ctx.beginPath();
  ctx.arc(px, py, r * 0.24, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = AP.c343;
  ctx.stroke();
  ctx.fillStyle = AP.c348;
  ctx.beginPath();
  ctx.arc(px, py - 1, r * 0.13, 0, Math.PI * 2);
  ctx.fill();

  if (withStalls) {
    const stallColors = [
      [AP.c349, AP.c350],
      [AP.c351, AP.c350],
      [AP.c352, AP.c350],
      [AP.c353, AP.c350],
    ];
    const off = plazaR * 0.64;
    const dirs = [[-1, -1], [1, -1], [-1, 1], [1, 1]];
    dirs.forEach(([dx, dy], idx) => {
      const sx = px + dx * off;
      const sy = py + dy * off;
      const sw = 18;
      const sh = 11;
      ctx.fillStyle = "rgba(10, 12, 10, 0.34)";
      ctx.fillRect(sx - sw * 0.5 + 2, sy - sh * 0.5 + 3, sw, sh);
      const [c1, c2] = stallColors[idx];
      for (let st = 0; st < 5; st++) {
        ctx.fillStyle = st % 2 === 0 ? c1 : c2;
        ctx.fillRect(sx - sw * 0.5 + st * (sw / 5), sy - sh * 0.5, sw / 5 + 0.5, sh);
      }
      ctx.strokeStyle = AP.c354;
      ctx.lineWidth = 1.0;
      ctx.strokeRect(sx - sw * 0.5, sy - sh * 0.5, sw, sh);
    });
  }
  ctx.restore();
}
