import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { dot, H, layer, W, type Scene } from "./engine";
import { roomNorthWallH, simulateFloorplan, type DoorOpening, type FloorplanStyle, type FloorRoom, type StairCore, type WindowOpening } from "./floorplanSim";
import { drawMapVignette } from "./atlas2dCraft";
import { drawLevel4Atmosphere } from "./atlasLevel4Compositor";
import { applyLightingPass2D, type PointLight2D } from "./atlasLighting2d";
import { applyWebGL2LightingPass, type WebGL2PointLight } from "./atlasWebGL2Lighting";
import { lightingMoodOf, settingProfileOf, worldSettingOf } from "./mapModel";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import { l4ContactShadow, l4Cylinder34, l4GlowBloom } from "./tier3Assets/level4Primitives";
import { drawAtlasDegreeFrame } from "./tier3Cartography";
import { buildWallShadowSegments, drawArchitecturalNorthWall, drawProceduralFloor, drawRoomSymbols, isStoneFloorRoom } from "./renderFloorplan";

function drawStair(ctx: CanvasRenderingContext2D, st: StairCore, isSciFi: boolean) {
  ctx.save();
  l4ContactShadow(ctx, st.x + st.w * 0.5, st.y + st.h * 0.5 + 3, st.w * 0.54, st.h * 0.52, 0.36);

  if (st.spiral) {
    const cx = st.x + st.w * 0.5;
    const cy = st.y + st.h * 0.5;
    const r = Math.min(st.w, st.h) * 0.5;
    const rg = ctx.createRadialGradient(cx, cy, 3, cx, cy, r);
    rg.addColorStop(0, isSciFi ? AP.c386 : AP.c387);
    rg.addColorStop(1, isSciFi ? AP.c388 : AP.c389);
    ctx.fillStyle = rg;
    ctx.strokeStyle = isSciFi ? AP.c390 : AP.c324;
    ctx.lineWidth = 1.6;
    dot(ctx, cx, cy, r);
    ctx.stroke();

    for (let i = 0; i < 12; i++) {
      const a0 = (i / 12) * Math.PI * 2;
      const a1 = ((i + 1) / 12) * Math.PI * 2;
      const shade = 0.72 + (i / 12) * 0.32;
      ctx.fillStyle = isSciFi
        ? `rgba(${Math.round(88 * shade)}, ${Math.round(108 * shade)}, ${Math.round(128 * shade)}, 0.85)`
        : `rgba(${Math.round(142 * shade)}, ${Math.round(124 * shade)}, ${Math.round(104 * shade)}, 0.9)`;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.arc(cx, cy, r - 1.5, a0, a1);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = "rgba(18, 14, 10, 0.58)";
      ctx.lineWidth = 1;
      ctx.stroke();
    }
    ctx.fillStyle = isSciFi ? AP.c391 : AP.c392;
    ctx.strokeStyle = AP.c393;
    ctx.lineWidth = 1.2;
    dot(ctx, cx, cy, 4.5);
    ctx.stroke();
  } else {
    ctx.fillStyle = isSciFi ? AP.c394 : AP.c395;
    ctx.strokeStyle = isSciFi ? AP.c396 : AP.c397;
    ctx.lineWidth = 1.5;
    ctx.fillRect(st.x, st.y, st.w, st.h);
    ctx.strokeRect(st.x, st.y, st.w, st.h);

    const steps = Math.max(5, Math.floor(st.h / 6.5));
    const stepH = st.h / steps;
    for (let i = 0; i < steps; i++) {
      const sy = st.y + i * stepH;
      const depth = i / (steps - 1);
      ctx.fillStyle = isSciFi
        ? `rgb(${Math.round(48 + depth * 42)}, ${Math.round(62 + depth * 48)}, ${Math.round(78 + depth * 52)})`
        : `rgb(${Math.round(86 + depth * 52)}, ${Math.round(58 + depth * 38)}, ${Math.round(36 + depth * 24)})`;
      ctx.fillRect(st.x + 3.5, sy + 0.6, st.w - 7, stepH - 1.2);
      ctx.fillStyle = isSciFi ? "rgba(160, 200, 230, 0.22)" : "rgba(232, 194, 142, 0.24)";
      ctx.fillRect(st.x + 3.5, sy + 0.6, st.w - 7, 1.1);
      ctx.fillStyle = "rgba(12, 8, 5, 0.48)";
      ctx.fillRect(st.x + 3.5, sy + stepH - 1.2, st.w - 7, 1.2);
    }
    ctx.fillStyle = isSciFi ? AP.c379 : AP.c398;
    ctx.fillRect(st.x, st.y, 3.5, st.h);
    ctx.fillRect(st.x + st.w - 3.5, st.y, 3.5, st.h);
  }
  ctx.restore();
}

function drawDoor(ctx: CanvasRenderingContext2D, d: DoorOpening, isSciFi: boolean) {
  ctx.save();
  const half = d.w * 0.5;
  const threshFill = isSciFi ? AP.c399 : AP.c067;
  const jambFill = isSciFi ? AP.c400 : AP.c401;

  if (d.orientation === "h") {
    if (d.isMainEntry) {
      ctx.fillStyle = "rgba(6, 4, 3, 0.5)";
      ctx.fillRect(d.x - half - 4, d.y + 4, d.w + 8, 16);
      ctx.fillStyle = isSciFi ? AP.c402 : AP.c403;
      ctx.strokeStyle = jambFill;
      ctx.lineWidth = 1.4;
      ctx.fillRect(d.x - half - 3, d.y + 2, d.w + 6, 15);
      ctx.strokeRect(d.x - half - 3, d.y + 2, d.w + 6, 15);
      ctx.strokeStyle = "rgba(22, 14, 8, 0.45)";
      ctx.lineWidth = 1;
      for (let x = d.x - half + 4; x < d.x + half; x += 7) {
        ctx.beginPath();
        ctx.moveTo(x, d.y + 2);
        ctx.lineTo(x, d.y + 17);
        ctx.stroke();
      }
    }
    ctx.fillStyle = threshFill;
    ctx.fillRect(d.x - half, d.y - 6, d.w, 12);
    ctx.strokeStyle = "rgba(20, 12, 6, 0.42)";
    ctx.lineWidth = 1;
    for (let x = d.x - half + 6; x < d.x + half; x += 6) {
      ctx.beginPath();
      ctx.moveTo(x, d.y - 6);
      ctx.lineTo(x, d.y + 6);
      ctx.stroke();
    }
    ctx.fillStyle = jambFill;
    ctx.fillRect(d.x - half - 3, d.y - 6, 3.5, 12);
    ctx.fillRect(d.x + half - 0.5, d.y - 6, 3.5, 12);
  } else {
    ctx.fillStyle = threshFill;
    ctx.fillRect(d.x - 6, d.y - half, 12, d.w);
    ctx.strokeStyle = "rgba(20, 12, 6, 0.42)";
    ctx.lineWidth = 1;
    for (let y = d.y - half + 6; y < d.y + half; y += 6) {
      ctx.beginPath();
      ctx.moveTo(d.x - 6, y);
      ctx.lineTo(d.x + 6, y);
      ctx.stroke();
    }
    ctx.fillStyle = jambFill;
    ctx.fillRect(d.x - 6, d.y - half - 3, 12, 3.5);
    ctx.fillRect(d.x - 6, d.y + half - 0.5, 12, 3.5);
  }

  if (d.isBars) {
    ctx.strokeStyle = "rgb(198 194 188)";
    ctx.lineWidth = 1.6;
    for (let offset = -half + 3; offset <= half - 3; offset += 5) {
      ctx.beginPath();
      if (d.orientation === "h") {
        ctx.moveTo(d.x + offset, d.y - 4);
        ctx.lineTo(d.x + offset, d.y + 4);
      } else {
        ctx.moveTo(d.x - 4, d.y + offset);
        ctx.lineTo(d.x + 4, d.y + offset);
      }
      ctx.stroke();
    }
  }
  ctx.restore();
}

function drawWindow(
  ctx: CanvasRenderingContext2D,
  win: WindowOpening,
  rooms: readonly FloorRoom[],
  isSciFi: boolean,
  withShaft: boolean,
) {
  ctx.save();
  const half = win.w * 0.5;
  // Check if this window sits on a room's North exterior wall -> draw recessed 3/4 mullioned window + slanted light shaft!
  const northRoom =
    win.orientation === "h"
      ? rooms.find((r) => Math.abs(r.y - win.y) < 4 && win.x >= r.x + 12 && win.x <= r.x + r.w - 12)
      : undefined;

  if (northRoom && roomNorthWallH(northRoom) >= 20) {
    const wh = roomNorthWallH(northRoom);
    const wy = northRoom.y + 5;
    const h = Math.min(14, Math.round(wh * 0.48));
    // Dark recessed frame + moonlight/daylight mullioned panes
    ctx.fillStyle = isSciFi ? AP.c404 : AP.c405;
    ctx.fillRect(win.x - half - 2, wy - 2, win.w + 4, h + 4);
    const wg = ctx.createLinearGradient(0, wy, 0, wy + h);
    wg.addColorStop(0, isSciFi ? AP.c406 : AP.c407);
    wg.addColorStop(1, isSciFi ? AP.c408 : AP.c409);
    ctx.fillStyle = wg;
    ctx.fillRect(win.x - half, wy, win.w, h);
    // Mullion crossbars
    ctx.strokeStyle = isSciFi ? AP.c410 : AP.c322;
    ctx.lineWidth = 1.4;
    ctx.beginPath();
    ctx.moveTo(win.x, wy);
    ctx.lineTo(win.x, wy + h);
    ctx.moveTo(win.x - half, wy + h * 0.5);
    ctx.lineTo(win.x + half, wy + h * 0.5);
    ctx.stroke();

    // Soft slanted volumetric moonlight shaft falling diagonally onto the interior floor!
    if (withShaft) {
      const shaftLen = Math.min(115, northRoom.h - wh - 12);
      if (shaftLen > 24) {
        const sg = ctx.createLinearGradient(win.x, wy + h, win.x + 34, wy + h + shaftLen);
        sg.addColorStop(0, isSciFi ? "rgba(116, 232, 255, 0.24)" : "rgba(168, 206, 248, 0.24)");
        sg.addColorStop(1, "rgba(168, 206, 248, 0)");
        ctx.fillStyle = sg;
        ctx.beginPath();
        ctx.moveTo(win.x - half, wy + h);
        ctx.lineTo(win.x + half, wy + h);
        ctx.lineTo(win.x + half + 36, wy + h + shaftLen);
        ctx.lineTo(win.x - half + 20, wy + h + shaftLen);
        ctx.closePath();
        ctx.fill();
      }
    }
    ctx.restore();
    return;
  }

  // Side/South wall window sill inset cleanly into the wall cap
  ctx.fillStyle = isSciFi ? AP.c411 : AP.c412;
  ctx.strokeStyle = isSciFi ? AP.c413 : AP.c380;
  ctx.lineWidth = 1.2;
  if (win.orientation === "h") {
    ctx.fillRect(win.x - half, win.y - 3, win.w, 6);
    ctx.strokeRect(win.x - half, win.y - 3, win.w, 6);
  } else {
    ctx.fillRect(win.x - 3, win.y - half, 6, win.w);
    ctx.strokeRect(win.x - 3, win.y - half, 6, win.w);
  }
  ctx.restore();
}


let pooledFloorplanCanvas: HTMLCanvasElement | null = null;

function getPooledFloorplanOffscreen(w: number, h: number): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  if (!pooledFloorplanCanvas) {
    pooledFloorplanCanvas = document.createElement("canvas");
  }
  if (pooledFloorplanCanvas.width !== w || pooledFloorplanCanvas.height !== h) {
    pooledFloorplanCanvas.width = w;
    pooledFloorplanCanvas.height = h;
  }
  return pooledFloorplanCanvas;
}

function resolveFloorplanOffscreenSize(ctx: CanvasRenderingContext2D): { width: number; height: number } {
  if (ctx.canvas && ctx.canvas.width > 0 && ctx.canvas.height > 0) {
    return { width: ctx.canvas.width, height: ctx.canvas.height };
  }
  if (typeof ctx.getTransform === "function") {
    const m = ctx.getTransform();
    const sx = Math.hypot(m.a, m.b);
    const sy = Math.hypot(m.c, m.d);
    if (sx > 0 && sy > 0) {
      return { width: Math.max(1, Math.round(W * sx)), height: Math.max(1, Math.round(H * sy)) };
    }
  }
  return { width: W, height: H };
}

export function renderFloorplan(scene: Scene) {
  const { ctx, seed, style, floor = 0, preview } = scene;
  const fpStyle = (style || "manor") as FloorplanStyle;
  const profile = settingProfileOf(scene.setting);
  const mood = lightingMoodOf(scene.lighting || "dusk");
  const isSciFi = fpStyle === "station" || scene.setting === "scifi";
  const layout = simulateFloorplan(seed, fpStyle, floor);

  layer(scene, "terrain", () => {
    // Rich dark cutaway architectural background (zero busy grid lines; clean Level 4 framing!)
    ctx.fillStyle = isSciFi ? AP.c414 : AP.c415;
    ctx.fillRect(0, 0, W, H);

    // Soft grounded drop shadow beneath building footprint
    ctx.save();
    ctx.fillStyle = "rgba(0, 0, 0, 0.72)";
    for (const r of layout.rooms) {
      ctx.fillRect(r.x + 10, r.y + 12, r.w, r.h);
    }
    for (const t of layout.turrets) {
      dot(ctx, t.x + 8, t.y + 10, t.r + 3);
    }
    ctx.restore();

    // Render all interior architecture + WebGL2 raycast lighting onto a pooled DPR/zoom-scaled offscreen canvas
    // so we composite STRICTLY CLIPPED to the building silhouette at full crisp backing resolution!
    const { width: targetW, height: targetH } = resolveFloorplanOffscreenSize(ctx);
    const offscreen = !preview ? getPooledFloorplanOffscreen(targetW, targetH) : null;
    const iCtx = offscreen?.getContext("2d") ?? ctx;
    if (offscreen && iCtx !== ctx) {
      iCtx.setTransform(1, 0, 0, 1, 0, 0);
      iCtx.globalCompositeOperation = "source-over";
      iCtx.clearRect(0, 0, targetW, targetH);
      iCtx.setTransform(targetW / W, 0, 0, targetH / H, 0, 0);
    }

    // 1. Level 4 procedural room floors + rich 3/4 North wall elevations + sconces + furnishings
    const settingKey = worldSettingOf(scene.setting);
    const sconceLights: Array<{ x: number; y: number }> = [];
    for (const r of layout.rooms) {
      drawProceduralFloor(iCtx, r, fpStyle, layout.floor, isSciFi, settingKey);

      if (!preview) {
        if (!r.isExteriorOpen && r.kind !== "courtyard") {
          const isStoneRoom = isStoneFloorRoom(r, fpStyle, layout.floor);
          const sXs: number[] = [];
          if (r.w >= 100) {
            sXs.push(r.x + Math.round(r.w * 0.22));
            if (r.w >= 210) sXs.push(r.x + Math.round(r.w * 0.54));
          }
          drawArchitecturalNorthWall(iCtx, r, isSciFi ? "scifi" : isStoneRoom ? "stone" : "wood", sXs);
          const sy = r.y + Math.round(roomNorthWallH(r) * 0.5);
          for (const sx of sXs) sconceLights.push({ x: sx, y: sy + 8 });
        }
        drawRoomSymbols(iCtx, r, settingKey, seed, layout.stairs, layout.doors, fpStyle);
      }
    }

    // 2 & 3. Crisp dark-inked 3/4 cutaway exterior & partition wall caps
    iCtx.save();
    iCtx.lineJoin = "miter";
    iCtx.miterLimit = 3;
    const capOuter = isSciFi ? AP.c416 : AP.c417;
    const capInner = isSciFi ? AP.c418 : AP.c419;
    const capHighlight = isSciFi ? AP.c420 : AP.c421;

    iCtx.strokeStyle = capOuter;
    iCtx.lineWidth = 10;
    for (const r of layout.rooms) iCtx.strokeRect(r.x, r.y, r.w, r.h);

    iCtx.strokeStyle = capInner;
    iCtx.lineWidth = 6.2;
    for (const r of layout.rooms) iCtx.strokeRect(r.x, r.y, r.w, r.h);

    iCtx.strokeStyle = capHighlight;
    iCtx.lineWidth = 1.3;
    for (const r of layout.rooms) iCtx.strokeRect(r.x - 1, r.y - 1, r.w, r.h);
    iCtx.restore();

    // 4. Corner turrets (Keep / Fortress) with matching 3/4 cutaway wall caps
    for (const t of layout.turrets) {
      iCtx.fillStyle = isSciFi ? AP.c422 : AP.c423;
      dot(iCtx, t.x, t.y, t.r);
      iCtx.strokeStyle = capOuter;
      iCtx.lineWidth = 9;
      iCtx.stroke();
      iCtx.strokeStyle = capInner;
      iCtx.lineWidth = 5.4;
      iCtx.stroke();
      iCtx.strokeStyle = capHighlight;
      iCtx.lineWidth = 1.3;
      iCtx.stroke();
    }

    // 5. Interior structural columns / pillars (Level 4 3/4 cylinders)
    for (const pil of layout.pillars) {
      if (isSciFi) {
        l4Cylinder34(
          iCtx,
          pil.x,
          pil.y,
          pil.r,
          Math.max(8, pil.r * 1.4),
          [AP.c424, AP.c425, AP.c426],
          AP.c427,
          AP.c428,
          [0.24, 0.76],
          AP.c429,
          AP.c430,
        );
      } else {
        l4Cylinder34(
          iCtx,
          pil.x,
          pil.y,
          pil.r,
          Math.max(8, pil.r * 1.4),
          [AP.c431, AP.c432, AP.c433],
          AP.c434,
          AP.c435,
          [0.18, 0.84],
          AP.c436,
          AP.c437,
        );
      }
    }

    // 6. Authoritative North-Wall Cast-Iron Hearths with Stovepipe & Glowing Firebox (matching Level 4 Tavern!)
    for (const h of layout.hearths) {
      const hcx = h.x + h.w * 0.5;
      const hcy = h.y + h.h * 0.5;
      iCtx.save();
      // Stone hearth slab under stove
      l4ContactShadow(iCtx, hcx, hcy + 6, h.w * 0.72, h.h * 0.55, 0.42);
      iCtx.fillStyle = AP.c438;
      iCtx.strokeStyle = AP.c318;
      iCtx.lineWidth = 1.1;
      iCtx.fillRect(h.x - 5, h.y + 2, h.w + 10, h.h + 4);
      iCtx.strokeRect(h.x - 5, h.y + 2, h.w + 10, h.h + 4);

      // Cast-iron stove body
      iCtx.fillStyle = AP.c439;
      iCtx.strokeStyle = AP.c440;
      iCtx.lineWidth = 1.4;
      iCtx.fillRect(h.x, h.y, h.w, h.h);
      iCtx.strokeRect(h.x, h.y, h.w, h.h);

      // Vertical stovepipe rising cleanly up the 3/4 north wall (capped strictly inside wall top!)
      const hostRoom = layout.rooms.find(
        (r) => hcx >= r.x && hcx <= r.x + r.w && h.y >= r.y && h.y <= r.y + r.h,
      );
      const pipeRise = Math.min(22, Math.max(10, (hostRoom ? roomNorthWallH(hostRoom) : 22) - 2));
      const pg = iCtx.createLinearGradient(hcx - 4.5, 0, hcx + 4.5, 0);
      pg.addColorStop(0, AP.c441);
      pg.addColorStop(0.45, AP.c442);
      pg.addColorStop(1, AP.c443);
      iCtx.fillStyle = pg;
      iCtx.fillRect(hcx - 4.5, h.y - pipeRise, 9, pipeRise + 2);
      iCtx.strokeRect(hcx - 4.5, h.y - pipeRise, 9, pipeRise + 2);

      // Recessed glowing firebox
      const fx = h.x + 5;
      const fy = h.y + 6;
      const fw = Math.max(8, h.w - 10);
      const fh = Math.max(8, h.h - 10);
      iCtx.fillStyle = AP.c444;
      iCtx.fillRect(fx, fy, fw, fh);
      iCtx.fillStyle = AP.c445;
      iCtx.fillRect(fx + 1.5, fy + 1.5, fw - 3, fh - 3);
      iCtx.fillStyle = AP.c446;
      iCtx.beginPath();
      iCtx.ellipse(hcx, fy + fh * 0.52, fw * 0.36, fh * 0.34, 0, 0, Math.PI * 2);
      iCtx.fill();
      iCtx.restore();

      if (!preview) {
        l4GlowBloom(
          iCtx,
          hcx,
          hcy + 4,
          Math.max(h.w, h.h) * 1.45,
          "rgba(255, 220, 128, 0.44)",
          "rgba(255, 132, 42, 0.22)",
          "rgba(255, 72, 14, 0)",
        );
      }
    }

    // 7. Aligned stairwells
    for (const st of layout.stairs) {
      drawStair(iCtx, st, isSciFi);
    }

    // 8. Recessed 3/4 Doorway Thresholds & Mullioned North Windows (skipping any window right behind a hearth!)
    for (const d of layout.doors) drawDoor(iCtx, d, isSciFi);
    for (const win of layout.windows) {
      const collidesHearth = layout.hearths.some(
        (h) => win.orientation === "h" && Math.abs(win.x - (h.x + h.w * 0.5)) < 36 && h.y >= win.y - 4 && h.y - win.y <= 34,
      );
      if (!collidesHearth) drawWindow(iCtx, win, layout.rooms, isSciFi, !preview);
    }

    // 9. WebGL2 2D Raycast Wall Shadows & Lighting STRICTLY CONTAINED inside the Building Silhouette!
    if (!preview) {
      const lights: PointLight2D[] = [];
      const glLights: WebGL2PointLight[] = [];

      // Hearths -> warm glowing ember lights
      for (const h of layout.hearths) {
        const hx = h.x + h.w * 0.5;
        const hy = h.y + h.h * 0.5 + 4;
        lights.push({
          x: hx,
          y: hy,
          radius: 165,
          color: isSciFi ? [118, 224, 248] : profile.lightColor,
          intensity: 0.95,
        });
        glLights.push({
          x: hx,
          y: hy + 8,
          z: 42,
          radius: 175,
          color: isSciFi ? [0.26, 0.86, 1.0] : [1.0, 0.54, 0.18],
          intensity: 0.92,
        });
      }

      // Warm wall sconces on 3/4 north walls
      for (const sc of sconceLights.slice(0, 6)) {
        lights.push({
          x: sc.x,
          y: sc.y,
          radius: 105,
          color: isSciFi ? [118, 224, 248] : [255, 188, 92],
          intensity: 0.65,
        });
        glLights.push({
          x: sc.x,
          y: sc.y,
          z: 42,
          radius: 135,
          color: isSciFi ? [0.32, 0.88, 1.0] : [1.0, 0.68, 0.28],
          intensity: 0.78,
        });
      }

      // Center table / room ambient fill in each interior room
      const interiorRooms = layout.rooms
        .filter((r) => !r.isExteriorOpen && r.kind !== "courtyard")
        .sort((a, b) => b.w * b.h - a.w * a.h);
      for (const r of interiorRooms) {
        if (glLights.length >= 12) break;
        const rx = r.x + r.w * 0.5;
        const ry = r.y + r.h * 0.56;
        const rad = Math.max(105, Math.min(185, Math.hypot(r.w, r.h) * 0.58));
        glLights.push({
          x: rx,
          y: ry,
          z: 56,
          radius: rad * 1.15,
          color: isSciFi ? [0.28, 0.84, 1.0] : [1.0, 0.66, 0.32],
          intensity: mood === "day" ? 0.5 : 0.82,
        });
      }

      // Bake author-placed floorplan ops BEFORE WebGL2 raycast lighting & atmosphere
      // so placed rooms, walls & furniture match the generated interior's exact lighting!
      if (scene.sculptOps?.length) {
        renderBuilderOps2D(iCtx, "floorplan", scene.sculptOps, null, {
          sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
        });
      }

      const shadowSegments = buildWallShadowSegments(layout.rooms, layout.doors);
      const usedWebGL2 = applyWebGL2LightingPass(iCtx, W, H, {
        mood,
        lights: glLights,
        shadowSegments,
        shadowFloor: 0.18,
      });
      if (!usedWebGL2 && mood !== "day") {
        applyLightingPass2D(iCtx, W, H, mood, lights);
      }

      // Atmospheric floating dust motes strictly inside the lit interior rooms (never in exterior void!)
      drawLevel4Atmosphere(iCtx, W, H, mood, lights, seed, isSciFi ? "cyan" : "warm");

      // Composite lit interior STRICTLY CLIPPED to building rooms + wall cap + main entry stoop!
      // Guarantees ZERO light bleed into the dark cutaway exterior void!
      if (offscreen) {
        ctx.save();
        ctx.beginPath();
        for (const r of layout.rooms) {
          ctx.rect(r.x - 6, r.y - 6, r.w + 12, r.h + 12);
        }
        // Include author-placed rooms/corridors/walls/assets in the clip silhouette so custom extensions render cleanly
        if (scene.sculptOps?.length) {
          for (const op of scene.sculptOps) {
            if (op.k === "blank" || op.k === "clear_zone") continue;
            if (Array.isArray(op.pts) && op.pts.length >= 2) {
              const pad =
                op.k === "fp_corridor"
                  ? Math.max(20, op.r * W * 1.15) * 0.5 + 10
                  : op.k === "fp_wall"
                    ? Math.max(6, op.r * W * 0.55) * 0.5 + 8
                    : Math.max(24, op.r * W * 1.4);
              for (let i = 0; i < op.pts.length; i++) {
                const px = op.pts[i][0] * W;
                const py = op.pts[i][1] * H;
                ctx.rect(px - pad, py - pad, pad * 2, pad * 2);
                if (i > 0) {
                  const ax = op.pts[i - 1][0] * W;
                  const ay = op.pts[i - 1][1] * H;
                  const dx = px - ax;
                  const dy = py - ay;
                  const len = Math.hypot(dx, dy);
                  if (len > 0.001) {
                    const nx = (-dy / len) * pad;
                    const ny = (dx / len) * pad;
                    ctx.moveTo(ax + nx, ay + ny);
                    ctx.lineTo(px + nx, py + ny);
                    ctx.lineTo(px - nx, py - ny);
                    ctx.lineTo(ax - nx, ay - ny);
                    ctx.closePath();
                  }
                }
              }
            } else if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
              ctx.rect(op.x * W - op.w * W * 0.5 - 8, op.y * H - op.h * H * 0.5 - 8, op.w * W + 16, op.h * H + 16);
            } else {
              const rad = Math.max(24, op.r * W * 1.4);
              ctx.rect(op.x * W - rad, op.y * H - rad, rad * 2, rad * 2);
            }
          }
        }
        for (const t of layout.turrets) {
          ctx.moveTo(t.x + t.r + 6, t.y);
          ctx.arc(t.x, t.y, t.r + 6, 0, Math.PI * 2);
        }
        for (const d of layout.doors) {
          if (!d.isMainEntry) continue;
          if (d.orientation === "h") {
            const onNorth = layout.rooms.some((r) => Math.abs(r.y - d.y) < 4 && d.x >= r.x - 4 && d.x <= r.x + r.w + 4);
            const onSouth = layout.rooms.some((r) => Math.abs(r.y + r.h - d.y) < 4 && d.x >= r.x - 4 && d.x <= r.x + r.w + 4);
            if (onNorth && !onSouth) {
              ctx.rect(d.x - d.w * 0.5 - 5, d.y - 20, d.w + 10, 26);
            } else if (onSouth && !onNorth) {
              ctx.rect(d.x - d.w * 0.5 - 5, d.y - 6, d.w + 10, 26);
            } else {
              ctx.rect(d.x - d.w * 0.5 - 5, d.y - 20, d.w + 10, 40);
            }
          } else {
            const onWest = layout.rooms.some((r) => Math.abs(r.x - d.x) < 4 && d.y >= r.y - 4 && d.y <= r.y + r.h + 4);
            const onEast = layout.rooms.some((r) => Math.abs(r.x + r.w - d.x) < 4 && d.y >= r.y - 4 && d.y <= r.y + r.h + 4);
            if (onWest && !onEast) {
              ctx.rect(d.x - 20, d.y - d.w * 0.5 - 5, 26, d.w + 10);
            } else if (onEast && !onWest) {
              ctx.rect(d.x - 6, d.y - d.w * 0.5 - 5, 26, d.w + 10);
            } else {
              ctx.rect(d.x - 20, d.y - d.w * 0.5 - 5, 40, d.w + 10);
            }
          }
        }
        ctx.clip();
        ctx.drawImage(offscreen, 0, 0, targetW, targetH, 0, 0, W, H);
        ctx.restore();
      }

      drawAtlasDegreeFrame(ctx, W, H);
      drawMapVignette(ctx, W, H, 0.2);
    }
  });
}
