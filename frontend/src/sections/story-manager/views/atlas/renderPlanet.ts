import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { color, dot, H, layer, noise2D, random, W, type RGB, type Scene } from "./engine";
import { simulatePlanet, type PlanetMoonSpec, type PlanetSimulation } from "./planetSim";
import type { PlanetStyle } from "./presets";

const MAX_PLANET_CACHE = 4;
const starfieldCache = new Map<string, HTMLCanvasElement>();
const globeCache = new Map<string, HTMLCanvasElement>();

function lruGet<T>(cache: Map<string, T>, key: string): T | undefined {
  const val = cache.get(key);
  if (val !== undefined) {
    cache.delete(key);
    cache.set(key, val);
  }
  return val;
}

function lruSet<T>(cache: Map<string, T>, key: string, val: T): void {
  if (cache.has(key)) {
    cache.delete(key);
  } else if (cache.size >= MAX_PLANET_CACHE) {
    const oldest = cache.keys().next().value;
    if (oldest !== undefined) cache.delete(oldest);
  }
  cache.set(key, val);
}

/* ============================================================================
   HearthWrite Planetary Globe Renderer (High-Orbit 2D Spherical Raycast)
   Renders a cinematic illuminated globe from orbit across 5 world styles:
     - Terran / Habitable (continents, oceans, polar caps, clouds, night cities)
     - Ecumenopolis (planet-wide megastructure + glowing transit arteries)
     - Arid / Desert (dune basins, canyon rifts, amber haze)
     - Oceanic / Archipelago (global sapphire sea, atolls, cyclones)
     - Exotic (Volcanic lava rifts OR Cryo glacial fractures)
   Supports both Sci-Fi Astrogation HUD and Fantasy Celestial Astrolabe mode!
============================================================================ */

function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

function drawStarfieldBackdrop(
  ctx: CanvasRenderingContext2D,
  sim: PlanetSimulation,
  seed: string,
  preview: boolean,
  cacheKey: string,
): void {
  const cached = lruGet(starfieldCache, cacheKey);
  if (cached) {
    ctx.drawImage(cached, 0, 0, W, H);
    return;
  }

  let targetCtx = ctx;
  let offscreen: HTMLCanvasElement | null = null;
  if (typeof document !== "undefined") {
    offscreen = document.createElement("canvas");
    offscreen.width = W;
    offscreen.height = H;
    const octx = offscreen.getContext("2d");
    if (octx) targetCtx = octx;
    else offscreen = null;
  }

  const rand = random(`${seed}:planet-bg-v1`);
  const nebN = noise2D(`${seed}:planet-neb`);
  const nebPalettes: Array<{ deep: RGB; mid: RGB; dustA: RGB; dustB: RGB }> = [
    { deep: [6, 8, 14], mid: [14, 18, 28], dustA: [42, 74, 108], dustB: [74, 46, 86] },
    { deep: [7, 10, 16], mid: [12, 22, 34], dustA: [36, 98, 114], dustB: [56, 62, 108] },
    { deep: [11, 7, 11], mid: [22, 14, 20], dustA: [108, 52, 46], dustB: [84, 62, 42] },
    { deep: [7, 9, 13], mid: [15, 19, 27], dustA: [58, 76, 102], dustB: [48, 52, 82] },
  ];
  const pal = nebPalettes[sim.nebulaPaletteIndex % nebPalettes.length];
  const [deepR, deepG, deepB] = pal.deep;
  const [midR, midG, midB] = pal.mid;
  const [dustAR, dustAG, dustAB] = pal.dustA;
  const [dustBR, dustBG, dustBB] = pal.dustB;

  const cols = preview ? 200 : 400;
  const rows = Math.round((cols * H) / W);
  const c = typeof document !== "undefined" ? document.createElement("canvas") : null;
  if (c) {
    c.width = cols;
    c.height = rows;
  }
  const rc = c?.getContext("2d") ?? null;
  if (c && rc) {
    const img = rc.createImageData(cols, rows);
    const d = img.data;
    const ox = rand() * 9;
    const oy = rand() * 9;
    for (let j = 0; j < rows; j++) {
      const y = j / rows;
      for (let i = 0; i < cols; i++) {
        const x = i / cols;
        const dist = Math.hypot((x - 0.5) * 1.25, y - 0.5);
        const n1 = Math.max(0, nebN(x * 2.8 + ox, y * 2.8 + oy, 4));
        const n2 = Math.max(0, nebN(x * 5.8 + ox + 4.3, y * 5.8 + oy + 1.9, 3));
        const dt = clamp(dist * 1.35, 0, 1);
        let cr = midR + (deepR - midR) * dt;
        let cg = midG + (deepG - midG) * dt;
        let cb = midB + (deepB - midB) * dt;
        const a1 = n1 * 0.28;
        cr += (dustAR - cr) * a1;
        cg += (dustAG - cg) * a1;
        cb += (dustAB - cb) * a1;
        const a2 = n2 * 0.22;
        cr += (dustBR - cr) * a2;
        cg += (dustBG - cg) * a2;
        cb += (dustBB - cb) * a2;
        const idx = (j * cols + i) * 4;
        d[idx] = cr;
        d[idx + 1] = cg;
        d[idx + 2] = cb;
        d[idx + 3] = 255;
      }
    }
    rc.putImageData(img, 0, 0);
    targetCtx.drawImage(c, 0, 0, W, H);
  } else {
    targetCtx.fillStyle = AP.c027;
    targetCtx.fillRect(0, 0, W, H);
  }

  // Multi-scale crisp starfield
  const starCount = preview ? 120 : 340;
  for (let i = 0; i < starCount; i++) {
    const sx = rand() * W;
    const sy = rand() * H;
    const r = rand() < 0.08 ? 1.6 : rand() < 0.28 ? 1.05 : 0.65;
    const alpha = 0.28 + rand() * 0.68;
    const tint = rand();
    targetCtx.fillStyle =
      tint < 0.16
        ? `rgba(176, 214, 255, ${alpha})`
        : tint < 0.30
          ? `rgba(255, 224, 184, ${alpha})`
          : `rgba(238, 244, 255, ${alpha})`;
    targetCtx.fillRect(sx, sy, r, r);
  }

  // Subtle distant parent star limb flare on the sunlit side
  const sunX = sim.starLimbSide > 0 ? W * 0.88 : W * 0.12;
  const sunY = H * 0.20;
  targetCtx.save();
  targetCtx.globalCompositeOperation = "screen";
  const sg = targetCtx.createRadialGradient(sunX, sunY, 2, sunX, sunY, 175);
  sg.addColorStop(0, "rgba(255, 248, 232, 0.92)");
  sg.addColorStop(0.10, color(sim.atmoColor, 0.42));
  sg.addColorStop(0.42, color(sim.atmoColor, 0.12));
  sg.addColorStop(1, "rgba(0, 0, 0, 0)");
  targetCtx.fillStyle = sg;
  dot(targetCtx, sunX, sunY, 175);
  targetCtx.restore();

  if (offscreen) {
    lruSet(starfieldCache, cacheKey, offscreen);
    ctx.drawImage(offscreen, 0, 0, W, H);
  }
}

function drawPlanetaryRingHalf(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  planetR: number,
  sim: PlanetSimulation,
  half: "back" | "front",
): void {
  if (!sim.hasRing) return;
  const innerR = planetR * sim.ringInnerMult;
  const outerR = planetR * sim.ringOuterMult;
  const aspectY = 0.30;

  ctx.save();
  ctx.translate(cx, cy);
  ctx.rotate(sim.ringTilt);
  // Clip to upper (back) or lower (front) half in ring-local space
  ctx.beginPath();
  if (half === "back") {
    ctx.rect(-outerR - 10, -outerR - 10, (outerR + 10) * 2, outerR + 10);
  } else {
    ctx.rect(-outerR - 10, 0, (outerR + 10) * 2, outerR + 10);
  }
  ctx.clip();

  const bands = 14;
  for (let b = 0; b < bands; b++) {
    const t = b / (bands - 1);
    // Cassini division gap around t = 0.62
    if (Math.abs(t - 0.62) < 0.055) continue;
    const r = innerR + t * (outerR - innerR);
    const alpha = (0.14 + Math.sin(t * Math.PI) * 0.32) * (half === "front" ? 1.0 : 0.72);
    ctx.strokeStyle = color(sim.ringColor, alpha);
    ctx.lineWidth = Math.max(1.8, (outerR - innerR) / bands + 0.6);
    ctx.beginPath();
    ctx.ellipse(0, 0, r, r * aspectY, 0, 0, Math.PI * 2);
    ctx.stroke();
  }
  ctx.restore();
}

function drawMoon(
  ctx: CanvasRenderingContext2D,
  mx: number,
  my: number,
  r: number,
  moon: PlanetMoonSpec,
  lightDirX: number,
): void {
  ctx.save();
  // Base lit sphere gradient
  const gx = mx + lightDirX * r * 0.42;
  const gy = my - r * 0.35;
  const g = ctx.createRadialGradient(gx, gy, r * 0.1, mx, my, r);
  g.addColorStop(0, color([Math.min(255, moon.tint[0] + 45), Math.min(255, moon.tint[1] + 45), Math.min(255, moon.tint[2] + 45)], 1));
  g.addColorStop(0.55, color(moon.tint, 1));
  g.addColorStop(0.88, color([Math.round(moon.tint[0] * 0.25), Math.round(moon.tint[1] * 0.25), Math.round(moon.tint[2] * 0.28)], 1));
  g.addColorStop(1, "rgba(8, 10, 16, 1)");
  ctx.fillStyle = g;
  dot(ctx, mx, my, r);

  // Subtle craters
  const mr = random(`moon-crater:${moon.craterSeed}`);
  ctx.beginPath();
  ctx.arc(mx, my, r, 0, Math.PI * 2);
  ctx.clip();
  for (let c = 0; c < 6; c++) {
    const cx = mx + (mr() - 0.5) * r * 1.3;
    const cy = my + (mr() - 0.5) * r * 1.3;
    const cr = Math.max(1.5, r * (0.12 + mr() * 0.16));
    ctx.fillStyle = "rgba(12, 14, 20, 0.28)";
    dot(ctx, cx, cy, cr);
  }
  ctx.restore();
}

function renderSphericalGlobe(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  radius: number,
  sim: PlanetSimulation,
  lighting: string | undefined,
  preview: boolean,
  cacheKey: string,
): void {
  const drawHaloAndBlit = (globeCanvas: HTMLCanvasElement) => {
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    const halo = ctx.createRadialGradient(cx, cy, radius * 0.88, cx, cy, radius * 1.18);
    halo.addColorStop(0, color(sim.atmoColor, 0.34 * sim.atmoStrength));
    halo.addColorStop(0.45, color(sim.atmoColor, 0.14 * sim.atmoStrength));
    halo.addColorStop(1, "rgba(0, 0, 0, 0)");
    ctx.fillStyle = halo;
    dot(ctx, cx, cy, radius * 1.18);
    ctx.restore();

    ctx.drawImage(globeCanvas, cx - radius, cy - radius, radius * 2, radius * 2);
  };

  const cachedGlobe = lruGet(globeCache, cacheKey);
  if (cachedGlobe) {
    drawHaloAndBlit(cachedGlobe);
    return;
  }

  if (typeof document === "undefined") return;
  const res = preview ? Math.round(radius * 1.2) : Math.round(radius * 2.0);
  const c = document.createElement("canvas");
  c.width = res;
  c.height = res;
  const gctx = c.getContext("2d");
  if (!gctx) return;

  const img = gctx.createImageData(res, res);
  const data = img.data;
  const nCont = noise2D(`${sim.seed}:pl-cont`);
  const nDetail = noise2D(`${sim.seed}:pl-det`);
  const nCloud = noise2D(`${sim.seed}:pl-cld`);
  const nCity = noise2D(`${sim.seed}:pl-city`);

  // Terminator light direction controlled by lighting mood
  const lightAngle =
    lighting === "night"
      ? 2.25
      : lighting === "dusk"
        ? 1.55
        : lighting === "golden"
          ? 1.05
          : 0.72;
  const lx = Math.sin(lightAngle) * sim.starLimbSide;
  const ly = -0.32;
  const lz = Math.cos(lightAngle);
  const lLen = Math.hypot(lx, ly, lz) || 1;
  const Lx = lx / lLen;
  const Ly = ly / lLen;
  const Lz = lz / lLen;

  const half = res * 0.5;
  const cosTilt = Math.cos(sim.axialTilt);
  const sinTilt = Math.sin(sim.axialTilt);

  // Isotropic triplanar 3D noise on unit sphere (zero diagonal stretching or pole seams)
  const sample3D = (
    fn: (x: number, y: number, oct?: number) => number,
    rx: number,
    ry: number,
    rz: number,
    scale: number,
    oct: number,
  ) => {
    const wx = rx * rx;
    const wy = ry * ry;
    const wz = rz * rz;
    return (
      wx * fn(ry * scale + 1.7, rz * scale + 3.1, oct) +
      wy * fn(rx * scale + 4.3, rz * scale + 0.8, oct) +
      wz * fn(rx * scale + 7.5, ry * scale + 2.4, oct)
    );
  };

  for (let py = 0; py < res; py++) {
    const ny0 = (py + 0.5 - half) / half;
    for (let px = 0; px < res; px++) {
      const nx0 = (px + 0.5 - half) / half;
      const r2 = nx0 * nx0 + ny0 * ny0;
      if (r2 > 1.0) continue;

      const nz0 = Math.sqrt(Math.max(0, 1.0 - r2));
      // Apply axial tilt to spherical coordinates
      const sx = nx0 * cosTilt - ny0 * sinTilt;
      const sy = nx0 * sinTilt + ny0 * cosTilt;
      const sz = nz0;

      const lat = Math.asin(clamp(sy, -1, 1)); // -PI/2..PI/2
      const lon = Math.atan2(sx, sz) + sim.lonOffset;
      const absLat = Math.abs(lat) / (Math.PI * 0.5);

      const cosLat = Math.cos(lat);
      const rx = cosLat * Math.cos(lon);
      const ry = Math.sin(lat);
      const rz = cosLat * Math.sin(lon);

      const hBase = sample3D(nCont, rx, ry, rz, 2.15, 4);
      const hDet = sample3D(nDetail, rx, ry, rz, 6.4, 3);
      const elev = hBase * 0.74 + hDet * 0.26;

      let surfR: number;
      let surfG: number;
      let surfB: number;
      let isLand = false;
      let emissiveR = 0;
      let emissiveG = 0;
      let emissiveB = 0;
      let specMask = 0;

      if (sim.style === "terran") {
        const seaLevel = 0.02;
        if (absLat > 0.81 + hDet * 0.12) {
          surfR = 228; surfG = 236; surfB = 244;
        } else if (elev < seaLevel) {
          const depth = clamp((seaLevel - elev) * 2.8, 0, 1);
          surfR = 36 + (12 - 36) * depth;
          surfG = 128 + (38 - 128) * depth;
          surfB = 168 + (86 - 168) * depth;
          specMask = 0.58;
        } else {
          isLand = true;
          const landT = clamp((elev - seaLevel) * 2.5, 0, 1);
          const aridBelt = Math.exp(-Math.pow((absLat - 0.24) / 0.15, 2));
          if (landT > 0.68) {
            surfR = 158; surfG = 154; surfB = 148;
          } else if (aridBelt * (0.65 + hDet * 0.6) > 0.52) {
            surfR = 188; surfG = 160; surfB = 112;
          } else {
            surfR = 48 + landT * 48;
            surfG = 112 + (1 - landT) * 34;
            surfB = 52 + landT * 22;
          }
        }
      } else if (sim.style === "ecumenopolis") {
        isLand = true;
        // Metallic planetary superstructure plates + fine geometric megacity avenues
        const sectorLon = Math.abs(Math.sin(lon * 26));
        const sectorLat = Math.abs(Math.sin(lat * 22));
        const fineLon = Math.abs(Math.sin(lon * 78));
        const fineLat = Math.abs(Math.sin(lat * 66));
        const plate = elev > 0.02 ? 1 : 0;
        surfR = 42 + plate * 18 + (sectorLon < 0.08 || sectorLat < 0.08 ? 16 : 0);
        surfG = 48 + plate * 20 + (sectorLon < 0.08 || sectorLat < 0.08 ? 18 : 0);
        surfB = 62 + plate * 24 + (sectorLon < 0.08 || sectorLat < 0.08 ? 22 : 0);
        specMask = 0.22;

        // Crisp glowing orbital avenues + dense city blocks + cyan spire nodes
        const metroMask = clamp((sample3D(nCity, rx, ry, rz, 4.2, 3) + 0.22) * 2.2, 0, 1);
        const majorRoad = (sectorLon < 0.045 || sectorLat < 0.045) ? 0.92 : 0;
        const minorGrid = (fineLon < 0.14 && fineLat < 0.14) ? 0.62 : 0;
        const blockSpark = ((Math.sin(px * 12.9898 + py * 78.233) * 43758.5453) % 1 + 1) % 1;
        const microLights = blockSpark > 0.64 && metroMask > 0.28 ? 0.85 : 0;
        const intensity = clamp((majorRoad * 0.85 + minorGrid * 0.7 + microLights * 0.8) * (0.28 + metroMask * 0.95), 0, 1);

        const isCyanHub = sectorLon < 0.06 && sectorLat < 0.06 && metroMask > 0.45;
        if (isCyanHub) {
          emissiveR = 112 * intensity;
          emissiveG = 224 * intensity;
          emissiveB = 255 * intensity;
        } else {
          emissiveR = 255 * intensity;
          emissiveG = 186 * intensity;
          emissiveB = 92 * intensity;
        }
      } else if (sim.style === "arid") {
        isLand = true;
        if (absLat > 0.87 + hDet * 0.06) {
          surfR = 222; surfG = 214; surfB = 202;
        } else {
          const canyon = Math.abs(elev - 0.08) < 0.038 ? 0.68 : 1.0;
          const t = clamp(elev + 0.52, 0, 1);
          surfR = (156 + t * 66) * canyon;
          surfG = (94 + t * 56) * canyon;
          surfB = (56 + t * 38) * canyon;
        }
      } else if (sim.style === "oceanic") {
        const seaLevel = 0.24;
        if (absLat > 0.85 + hDet * 0.05) {
          surfR = 220; surfG = 236; surfB = 248;
        } else if (elev < seaLevel) {
          const shallow = clamp(1 - (seaLevel - elev) * 4.2, 0, 1);
          surfR = 12 + shallow * 44;
          surfG = 56 + shallow * 124;
          surfB = 116 + shallow * 78;
          specMask = 0.70;
        } else {
          isLand = true;
          surfR = 64; surfG = 136; surfB = 76;
        }
      } else {
        // Exotic: Volcanic lava fractures OR Cryo fractured ice crust
        if (sim.exoticVariant === "volcanic") {
          const rift = Math.abs(hBase * 0.55 + hDet * 0.45);
          if (rift < 0.052) {
            const heat = Math.pow(1 - rift / 0.052, 1.35);
            surfR = 236; surfG = 86 + heat * 136; surfB = 24 + heat * 36;
            emissiveR = 255 * heat;
            emissiveG = (92 + heat * 130) * heat;
            emissiveB = 24 * heat;
          } else {
            surfR = 38 + hDet * 24;
            surfG = 34 + hDet * 20;
            surfB = 38 + hDet * 20;
          }
        } else {
          const crack = Math.abs(hBase * 0.5 + hDet * 0.5);
          if (crack < 0.048) {
            const glow = Math.pow(1 - crack / 0.048, 1.25);
            surfR = 46 + glow * 64;
            surfG = 148 + glow * 94;
            surfB = 202 + glow * 52;
            emissiveR = 42 * glow;
            emissiveG = 172 * glow;
            emissiveB = 232 * glow;
          } else {
            surfR = 176 + hDet * 48;
            surfG = 204 + hDet * 42;
            surfB = 228 + hDet * 26;
            specMask = 0.38;
          }
        }
      }

      // Diffuse Lambert + soft terminator wrap
      const ndl = nx0 * Lx + ny0 * Ly + nz0 * Lz;
      const dayLit = clamp(ndl * 1.15 + 0.08, 0, 1);
      const nightMask = clamp((-ndl + 0.08) * 3.0, 0, 1);

      // Night-side city lights for Terran / Arid / Oceanic inhabited worlds
      if (isLand && sim.style !== "ecumenopolis" && sim.style !== "exotic" && nightMask > 0.05) {
        const cMacro = sample3D(nCity, rx, ry, rz, 5.2, 3);
        const coastBoost = sim.style === "terran" && elev < 0.14 ? 0.14 : 0;
        const sparkle = ((Math.sin(px * 12.9898 + py * 78.233) * 43758.5453) % 1 + 1) % 1;
        if (cMacro + coastBoost > 0.16 && sparkle > 0.58) {
          const cGlow = clamp((cMacro + coastBoost - 0.16) * 3.6, 0.25, 1) * nightMask;
          emissiveR = Math.max(emissiveR, sim.cityLightColor[0] * cGlow);
          emissiveG = Math.max(emissiveG, sim.cityLightColor[1] * cGlow);
          emissiveB = Math.max(emissiveB, sim.cityLightColor[2] * cGlow);
        }
      }

      // Swirling isotropic cloud deck
      const swirlLon = lon + Math.sin(lat * 4.5) * 0.24;
      const crx = cosLat * Math.cos(swirlLon);
      const crz = cosLat * Math.sin(swirlLon);
      const cldVal = sample3D(nCloud, crx, ry, crz, 3.1, 4);
      const cldAlpha = clamp((cldVal - (0.36 - sim.cloudCoverage * 0.42)) * 2.8, 0, 0.80);

      let outR = surfR * (0.05 + dayLit * 0.95);
      let outG = surfG * (0.06 + dayLit * 0.94);
      let outB = surfB * (0.09 + dayLit * 0.91);

      // Ocean specular glint
      if (specMask > 0 && dayLit > 0.15) {
        const hx = Lx;
        const hy = Ly;
        const hz = Lz + 1;
        const hLen = Math.hypot(hx, hy, hz) || 1;
        const spec = Math.pow(clamp((nx0 * hx + ny0 * hy + nz0 * hz) / hLen, 0, 1), 24) * specMask * dayLit;
        outR += spec * 170;
        outG += spec * 195;
        outB += spec * 215;
      }

      // Blend clouds
      if (cldAlpha > 0.01) {
        const cldLit = 0.08 + dayLit * 0.92;
        outR = outR * (1 - cldAlpha) + 244 * cldLit * cldAlpha;
        outG = outG * (1 - cldAlpha) + 246 * cldLit * cldAlpha;
        outB = outB * (1 - cldAlpha) + 252 * cldLit * cldAlpha;
      }

      // Add night-side city lights / volcanic glow (boosted on dark side!)
      const emBoost = sim.style === "exotic" ? 0.85 : nightMask;
      outR += emissiveR * emBoost;
      outG += emissiveG * emBoost;
      outB += emissiveB * emBoost;

      // Rayleigh atmospheric Fresnel rim scattering
      const rim = Math.pow(1 - nz0, 2.8) * sim.atmoStrength * (0.22 + dayLit * 0.88);
      outR += sim.atmoColor[0] * rim * 0.95;
      outG += sim.atmoColor[1] * rim * 0.95;
      outB += sim.atmoColor[2] * rim * 0.95;

      // Anti-aliased limb alpha
      const edgeA = r2 > 0.96 ? clamp((1 - Math.sqrt(r2)) / 0.02, 0, 1) : 1;
      const idx = (py * res + px) * 4;
      data[idx] = clamp(Math.round(outR), 0, 255);
      data[idx + 1] = clamp(Math.round(outG), 0, 255);
      data[idx + 2] = clamp(Math.round(outB), 0, 255);
      data[idx + 3] = Math.round(edgeA * 255);
    }
  }
  gctx.putImageData(img, 0, 0);
  lruSet(globeCache, cacheKey, c);
  drawHaloAndBlit(c);
}

function drawPlanetaryCartographyHUD(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  radius: number,
  sim: PlanetSimulation,
  isFantasy: boolean,
): void {
  ctx.save();
  const hudCol = isFantasy ? "rgba(218, 184, 118, 0.42)" : "rgba(116, 214, 242, 0.38)";
  const hudBright = isFantasy ? "rgba(244, 212, 146, 0.86)" : "rgba(148, 234, 255, 0.88)";

  // Outer orbital degree / astrolabe ring
  const ringR = radius * 1.28;
  ctx.strokeStyle = hudCol;
  ctx.lineWidth = 1.1;
  ctx.beginPath();
  ctx.arc(cx, cy, ringR, 0, Math.PI * 2);
  ctx.stroke();

  if (isFantasy) {
    // Double brass astrolabe ring + zodiac ticks + arcane ley-ring
    ctx.beginPath();
    ctx.arc(cx, cy, ringR + 8, 0, Math.PI * 2);
    ctx.stroke();
    for (let i = 0; i < 36; i++) {
      const a = (i / 36) * Math.PI * 2;
      const major = i % 3 === 0;
      const r0 = ringR;
      const r1 = ringR + (major ? 8 : 4);
      ctx.beginPath();
      ctx.moveTo(cx + Math.cos(a) * r0, cy + Math.sin(a) * r0);
      ctx.lineTo(cx + Math.cos(a) * r1, cy + Math.sin(a) * r1);
      ctx.stroke();
    }
  } else {
    // Sci-Fi polar telemetry ticks & dashed equatorial scan orbit
    for (let i = 0; i < 48; i++) {
      const a = (i / 48) * Math.PI * 2;
      const major = i % 6 === 0;
      const r0 = ringR - (major ? 5 : 2);
      const r1 = ringR + (major ? 5 : 2);
      ctx.beginPath();
      ctx.moveTo(cx + Math.cos(a) * r0, cy + Math.sin(a) * r0);
      ctx.lineTo(cx + Math.cos(a) * r1, cy + Math.sin(a) * r1);
      ctx.stroke();
    }
    // Orbital stations & tether nodes around the planet
    ctx.font = "600 9px 'DM Sans', sans-serif";
    ctx.textBaseline = "middle";
    for (const st of sim.stations) {
      const sx = cx + Math.cos(st.angle) * radius * st.orbitMult;
      const sy = cy + Math.sin(st.angle) * radius * st.orbitMult * 0.72;
      // Tether line for space elevator
      if (st.kind === "elevator") {
        const bx = cx + Math.cos(st.angle) * radius * 0.98;
        const by = cy + Math.sin(st.angle) * radius * 0.98 * 0.72;
        ctx.strokeStyle = "rgba(148, 234, 255, 0.55)";
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(bx, by);
        ctx.lineTo(sx, sy);
        ctx.stroke();
      }
      // Crisp diamond station pip
      ctx.fillStyle = hudBright;
      ctx.beginPath();
      ctx.moveTo(sx, sy - 4);
      ctx.lineTo(sx + 4, sy);
      ctx.lineTo(sx, sy + 4);
      ctx.lineTo(sx - 4, sy);
      ctx.closePath();
      ctx.fill();
      // Leader line + subtle station tag
      const dir = sx >= cx ? 1 : -1;
      ctx.strokeStyle = hudCol;
      ctx.beginPath();
      ctx.moveTo(sx + dir * 5, sy);
      ctx.lineTo(sx + dir * 18, sy - 6);
      ctx.lineTo(sx + dir * 32, sy - 6);
      ctx.stroke();
      ctx.fillStyle = hudBright;
      ctx.textAlign = dir > 0 ? "left" : "right";
      ctx.fillText(st.label, sx + dir * 35, sy - 6);
    }
  }

  ctx.restore();
}

export function renderPlanet(scene: Scene): void {
  const { ctx, seed, style, setting, lighting, theme, preview } = scene;
  const planetStyle: PlanetStyle =
    style === "ecumenopolis" || style === "arid" || style === "oceanic" || style === "exotic"
      ? style
      : "terran";
  const sim = simulatePlanet(seed, planetStyle);
  const isFantasy = setting === "fantasy";
  const isPreview = Boolean(preview);
  const starfieldKey = `${seed}:${planetStyle}:${isPreview ? 1 : 0}`;
  const globeKey = `${seed}:${planetStyle}:${setting ?? ""}:${lighting ?? ""}:${theme ?? ""}:${isPreview ? 1 : 0}`;

  const cx = W * 0.5;
  const cy = H * 0.5;
  const radius = Math.min(W, H) * 0.305;

  layer(scene, "terrain", () => {
    drawStarfieldBackdrop(ctx, sim, seed, isPreview, starfieldKey);

    // Moon orbit ellipses (behind planet)
    ctx.save();
    ctx.strokeStyle = isFantasy ? "rgba(218, 184, 118, 0.16)" : "rgba(128, 206, 238, 0.16)";
    ctx.lineWidth = 1;
    ctx.setLineDash([4, 5]);
    for (const m of sim.moons) {
      ctx.beginPath();
      ctx.ellipse(cx, cy, radius * m.orbitMult, radius * m.orbitMult * 0.42, sim.ringTilt * 0.5, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.setLineDash([]);
    ctx.restore();

    // Moons behind planet
    for (const m of sim.moons) {
      if (Math.sin(m.angle) < 0) {
        const mx = cx + Math.cos(m.angle) * radius * m.orbitMult;
        const my = cy + Math.sin(m.angle) * radius * m.orbitMult * 0.42;
        drawMoon(ctx, mx, my, radius * m.radiusMult, m, sim.starLimbSide);
      }
    }

    // Back half of planetary ring
    drawPlanetaryRingHalf(ctx, cx, cy, radius, sim, "back");

    // Spherical raycast globe with continents, clouds, terminator, night cities & Rayleigh rim
    renderSphericalGlobe(ctx, cx, cy, radius, sim, lighting, isPreview, globeKey);

    // Front half of planetary ring
    drawPlanetaryRingHalf(ctx, cx, cy, radius, sim, "front");

    // Moons in front of planet
    for (const m of sim.moons) {
      if (Math.sin(m.angle) >= 0) {
        const mx = cx + Math.cos(m.angle) * radius * m.orbitMult;
        const my = cy + Math.sin(m.angle) * radius * m.orbitMult * 0.42;
        drawMoon(ctx, mx, my, radius * m.radiusMult, m, sim.starLimbSide);
      }
    }

    // Astrogation HUD or Fantasy Celestial Astrolabe
    if (!preview) {
      drawPlanetaryCartographyHUD(ctx, cx, cy, radius, sim, isFantasy);
    }
  });
}
