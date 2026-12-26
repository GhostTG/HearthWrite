import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { color, dot, H, layer, mix, noise2D, path, random, W, type RGB, type Scene } from "./engine";
import type { SolarPlanetSpec, SolarStarSpec } from "./solarSim";
import { drawWarmLightPool } from "./atlas2dCraft";

function hexToRgb(hex: number): RGB {
  return [(hex >> 16) & 255, (hex >> 8) & 255, hex & 255];
}

export function createOrbitalBodyDrawers(deps: {
  scene: Scene;
  ctx: CanvasRenderingContext2D;
  seed: string;
  preview: boolean;
  rand: () => number;
  cx: number;
  cy: number;
  aspectY: number;
  eclipticTilt: number;
  raster: HTMLCanvasElement;
  rc: CanvasRenderingContext2D;
  img: ImageData;
}) {
  const { scene, ctx, seed, preview, rand, cx, cy, aspectY, eclipticTilt, raster, rc, img } = deps;
  void raster; void rc; void img; void path; void mix; void noise2D; void drawWarmLightPool; void hexToRgb; void W; void H;
  const drawStar = (sx: number, sy: number, st: SolarStarSpec, scale = 1, starSeed = "primary") => {
    const sRand = random(`${seed}:star-fx:${starSeed}`);
    const r = st.radiusNorm * 220 * scale;

    ctx.save();

    // Layer 1: Wide outer atmospheric nebula bloom
    ctx.globalCompositeOperation = "screen";
    const outerR = r * 5.6;
    const outerGlow = ctx.createRadialGradient(sx, sy, r * 0.35, sx, sy, outerR);
    outerGlow.addColorStop(0, color(st.mid, 0.36));
    outerGlow.addColorStop(0.32, color(st.halo, 0.20));
    outerGlow.addColorStop(0.68, color(st.halo, 0.06));
    outerGlow.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = outerGlow;
    dot(ctx, sx, sy, outerR);

    // Layer 2: Soft radial coronal streamers
    const rayCount = preview ? 6 : 10;
    for (let i = 0; i < rayCount; i++) {
      const ang = (i / rayCount) * Math.PI * 2 + sRand() * 0.45;
      const rayLen = r * (2.2 + sRand() * 2.1);
      const halfSpread = 0.09 + sRand() * 0.09;
      const rayGrad = ctx.createRadialGradient(sx, sy, r * 0.6, sx, sy, rayLen);
      rayGrad.addColorStop(0, color(st.mid, 0.24));
      rayGrad.addColorStop(0.5, color(st.halo, 0.09));
      rayGrad.addColorStop(1, color(st.halo, 0));
      ctx.fillStyle = rayGrad;
      ctx.beginPath();
      ctx.moveTo(sx, sy);
      ctx.lineTo(sx + Math.cos(ang - halfSpread) * rayLen, sy + Math.sin(ang - halfSpread) * rayLen);
      ctx.lineTo(sx + Math.cos(ang + halfSpread) * rayLen, sy + Math.sin(ang + halfSpread) * rayLen);
      ctx.closePath();
      ctx.fill();
    }

    // Layer 3: Mid coronal plasma bloom
    const midR = r * 3.1;
    const midGlow = ctx.createRadialGradient(sx, sy, r * 0.2, sx, sy, midR);
    midGlow.addColorStop(0, color(st.core, 0.96));
    midGlow.addColorStop(0.28, color(st.mid, 0.72));
    midGlow.addColorStop(0.62, color(st.halo, 0.22));
    midGlow.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = midGlow;
    dot(ctx, sx, sy, midR);

    // Layer 4: Subtle solar flare / prominence arcs hugging the limb
    const flareCount = preview ? 2 : 3;
    for (let f = 0; f < flareCount; f++) {
      const baseAng = sRand() * Math.PI * 2;
      const span = 0.34 + sRand() * 0.32;
      const archH = r * (1.28 + sRand() * 0.36);
      const a0 = baseAng - span * 0.5;
      const a1 = baseAng + span * 0.5;
      const x0 = sx + Math.cos(a0) * (r * 0.96);
      const y0 = sy + Math.sin(a0) * (r * 0.96);
      const x1 = sx + Math.cos(a1) * (r * 0.96);
      const y1 = sy + Math.sin(a1) * (r * 0.96);
      const ctrlX = sx + Math.cos(baseAng + (sRand() - 0.5) * 0.16) * archH;
      const ctrlY = sy + Math.sin(baseAng + (sRand() - 0.5) * 0.16) * archH;

      // Outer soft flare halo
      ctx.strokeStyle = color(st.halo, 0.34);
      ctx.lineWidth = Math.max(2.2, r * 0.14);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(x0, y0);
      ctx.quadraticCurveTo(ctrlX, ctrlY, x1, y1);
      ctx.stroke();

      // Inner incandescent filament
      ctx.strokeStyle = color(mix(st.core, st.mid, 0.45), 0.72);
      ctx.lineWidth = Math.max(0.9, r * 0.055);
      ctx.beginPath();
      ctx.moveTo(x0, y0);
      ctx.quadraticCurveTo(ctrlX, ctrlY, x1, y1);
      ctx.stroke();
    }

    // Layer 5: Photosphere disc with limb darkening & convective granulation
    ctx.globalCompositeOperation = "source-over";
    ctx.save();
    ctx.beginPath();
    ctx.arc(sx, sy, r, 0, Math.PI * 2);
    ctx.clip();

    const discGrad = ctx.createRadialGradient(sx - r * 0.12, sy - r * 0.12, r * 0.08, sx, sy, r);
    discGrad.addColorStop(0, color(mix(st.core, [255, 255, 255], 0.35), 1));
    discGrad.addColorStop(0.58, color(st.core, 1));
    discGrad.addColorStop(0.88, color(st.mid, 0.98));
    discGrad.addColorStop(1, color(st.halo, 0.95));
    ctx.fillStyle = discGrad;
    ctx.fillRect(sx - r, sy - r, r * 2, r * 2);

    // Subtle surface plasma mottling
    if (!preview) {
      for (let g = 0; g < 18; g++) {
        const ga = sRand() * Math.PI * 2;
        const gd = Math.sqrt(sRand()) * r * 0.82;
        const gr = r * (0.12 + sRand() * 0.20);
        const gx = sx + Math.cos(ga) * gd;
        const gy = sy + Math.sin(ga) * gd;
        const cell = ctx.createRadialGradient(gx, gy, 0, gx, gy, gr);
        const cellCol = g % 2 === 0 ? st.core : st.mid;
        cell.addColorStop(0, color(cellCol, 0.22));
        cell.addColorStop(1, color(cellCol, 0));
        ctx.fillStyle = cell;
        dot(ctx, gx, gy, gr);
      }
    }
    ctx.restore();

    // Subtle cinema anamorphic lens flare aligned along the ecliptic plane
    ctx.save();
    ctx.translate(sx, sy);
    ctx.rotate(eclipticTilt);
    const flareW = r * 8.5;
    const fg = ctx.createLinearGradient(-flareW, 0, flareW, 0);
    fg.addColorStop(0, color(st.halo, 0));
    fg.addColorStop(0.35, color(st.mid, 0.14));
    fg.addColorStop(0.5, color(st.core, 0.42));
    fg.addColorStop(0.65, color(st.mid, 0.14));
    fg.addColorStop(1, color(st.halo, 0));
    ctx.fillStyle = fg;
    ctx.fillRect(-flareW, -Math.max(1.4, r * 0.09), flareW * 2, Math.max(2.8, r * 0.18));
    ctx.restore();

    // Crisp hot photosphere rim
    ctx.globalCompositeOperation = "screen";
    ctx.strokeStyle = color(st.core, 0.52);
    ctx.lineWidth = Math.max(0.8, r * 0.06);
    ctx.beginPath();
    ctx.arc(sx, sy, r * 0.98, 0, Math.PI * 2);
    ctx.stroke();

    ctx.restore();
  };

  // Helper: relativistic Black Hole / Singularity with tilted accretion disk, photon ring & polar jets
  const drawSingularity = (sx: number, sy: number, st: SolarStarSpec, scale = 1) => {
    const r = Math.max(16, st.radiusNorm * 200 * scale);
    const diskOuterRx = r * 4.4;
    const diskOuterRy = diskOuterRx * 0.30;

    ctx.save();
    ctx.translate(sx, sy);
    ctx.rotate(eclipticTilt);

    // 1. Relativistic polar jets (soft cyan-white plasma cones along spin axis)
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    for (const dir of [-1, 1]) {
      const jetLen = r * 6.2;
      const jetGrad = ctx.createLinearGradient(0, dir * r * 0.6, 0, dir * jetLen);
      jetGrad.addColorStop(0, "rgba(186, 224, 255, 0.52)");
      jetGrad.addColorStop(0.28, "rgba(116, 174, 246, 0.24)");
      jetGrad.addColorStop(0.7, "rgba(86, 134, 214, 0.06)");
      jetGrad.addColorStop(1, "rgba(64, 108, 192, 0)");
      ctx.fillStyle = jetGrad;
      ctx.beginPath();
      ctx.moveTo(-r * 0.14, dir * r * 0.55);
      ctx.lineTo(r * 0.14, dir * r * 0.55);
      ctx.lineTo(r * 0.95, dir * jetLen);
      ctx.lineTo(-r * 0.95, dir * jetLen);
      ctx.closePath();
      ctx.fill();

      // Core collimated beam
      const coreGrad = ctx.createLinearGradient(0, dir * r * 0.5, 0, dir * jetLen * 0.72);
      coreGrad.addColorStop(0, "rgba(240, 248, 255, 0.72)");
      coreGrad.addColorStop(0.5, "rgba(164, 210, 255, 0.20)");
      coreGrad.addColorStop(1, "rgba(164, 210, 255, 0)");
      ctx.strokeStyle = coreGrad;
      ctx.lineWidth = Math.max(1.2, r * 0.12);
      ctx.beginPath();
      ctx.moveTo(0, dir * r * 0.55);
      ctx.lineTo(0, dir * jetLen * 0.72);
      ctx.stroke();
    }
    ctx.restore();

    // 2. Wide outer accretion bloom
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    const outerBloom = ctx.createRadialGradient(0, 0, r * 0.7, 0, 0, diskOuterRx * 1.35);
    outerBloom.addColorStop(0, "rgba(255, 198, 118, 0.42)");
    outerBloom.addColorStop(0.35, "rgba(224, 104, 48, 0.22)");
    outerBloom.addColorStop(0.72, "rgba(136, 48, 28, 0.07)");
    outerBloom.addColorStop(1, "rgba(80, 28, 20, 0)");
    ctx.fillStyle = outerBloom;
    dot(ctx, 0, 0, diskOuterRx * 1.35);
    ctx.restore();

    const drawDiskHalf = (half: "back" | "front") => {
      const a0 = half === "back" ? Math.PI : 0;
      const a1 = half === "back" ? Math.PI * 2 : Math.PI;
      const alphaScale = half === "front" ? 1.0 : 0.76;
      const bands: Array<{ frac: number; width: number; col: RGB; alpha: number }> = [
        { frac: 1.00, width: r * 0.40, col: [152, 54, 28], alpha: 0.34 * alphaScale },
        { frac: 0.84, width: r * 0.36, col: [216, 94, 42], alpha: 0.56 * alphaScale },
        { frac: 0.68, width: r * 0.30, col: [248, 152, 68], alpha: 0.76 * alphaScale },
        { frac: 0.54, width: r * 0.22, col: [255, 208, 126], alpha: 0.88 * alphaScale },
        { frac: 0.42, width: r * 0.14, col: [255, 244, 212], alpha: 0.94 * alphaScale },
      ];
      ctx.save();
      ctx.globalCompositeOperation = "screen";
      for (const b of bands) {
        ctx.strokeStyle = color(b.col, b.alpha);
        ctx.lineWidth = Math.max(1.2, b.width);
        ctx.beginPath();
        ctx.ellipse(0, 0, diskOuterRx * b.frac, diskOuterRy * b.frac, 0, a0, a1);
        ctx.stroke();
      }
      ctx.restore();
    };

    // 3. Back half of accretion disk
    drawDiskHalf("back");

    // 4. Gravitationally lensed upper & lower light arches (Gargantua-style light bending)
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    const lensBands: Array<{ radMult: number; width: number; col: RGB; alpha: number }> = [
      { radMult: 1.34, width: r * 0.24, col: [228, 118, 52], alpha: 0.44 },
      { radMult: 1.18, width: r * 0.16, col: [255, 198, 118], alpha: 0.68 },
      { radMult: 1.07, width: r * 0.08, col: [255, 244, 214], alpha: 0.86 },
    ];
    for (const lb of lensBands) {
      ctx.strokeStyle = color(lb.col, lb.alpha);
      ctx.lineWidth = Math.max(1, lb.width);
      ctx.beginPath();
      ctx.arc(0, 0, r * lb.radMult, Math.PI * 1.04, Math.PI * 1.96);
      ctx.stroke();
      // Subtle lower lensed echo
      ctx.strokeStyle = color(lb.col, lb.alpha * 0.42);
      ctx.lineWidth = Math.max(0.8, lb.width * 0.65);
      ctx.beginPath();
      ctx.arc(0, 0, r * (lb.radMult * 0.96), Math.PI * 0.08, Math.PI * 0.92);
      ctx.stroke();
    }
    ctx.restore();

    // 5. Pitch-black Event Horizon + razor-sharp photon ring
    ctx.fillStyle = AP.c447;
    dot(ctx, 0, 0, r * 0.96);

    ctx.save();
    ctx.globalCompositeOperation = "screen";
    ctx.strokeStyle = "rgba(255, 236, 192, 0.92)";
    ctx.lineWidth = Math.max(1.2, r * 0.07);
    ctx.beginPath();
    ctx.arc(0, 0, r * 0.99, 0, Math.PI * 2);
    ctx.stroke();
    ctx.restore();

    // 6. Front half of accretion disk sweeping cleanly across the event horizon
    drawDiskHalf("front");

    ctx.restore();
  };

  // Helper: draw concentric ring bands with Cassini division gap (half: "back" | "front")
  const drawPlanetRingHalf = (
    px: number,
    py: number,
    pr: number,
    p: SolarPlanetSpec,
    half: "back" | "front",
    sunDirX: number,
    sunDirY: number,
  ) => {
    const startAng = half === "back" ? Math.PI : 0;
    const endAng = half === "back" ? Math.PI * 2 : Math.PI;
    // Exact low-angle ecliptic plane alignment (±5° natural axial wobble — zero conflicting perspective!)
    const tilt = eclipticTilt + Math.max(-0.09, Math.min(0.09, p.ringTilt * 0.14));
    const outerRx = pr * p.ringScale * 1.12;
    const outerRy = outerRx * aspectY;
    const ringWarm: RGB = mix(p.baseColor, [242, 224, 194], 0.56);
    const ringBright: RGB = mix(p.baseColor, [252, 240, 218], 0.72);
    const ringDust: RGB = mix(p.baseColor, [164, 146, 128], 0.45);
    const alphaBoost = half === "front" ? 1.0 : 0.74;

    ctx.save();
    ctx.translate(px, py);
    ctx.rotate(tilt);

    // Concentric bands: inner C-ring (faint), main B-ring (bright), Cassini gap (skipped), outer A-ring
    const bands: Array<{ frac: number; width: number; col: RGB; alpha: number }> = [
      { frac: 0.62, width: pr * 0.14, col: ringDust, alpha: 0.22 * alphaBoost },
      { frac: 0.74, width: pr * 0.20, col: ringBright, alpha: 0.68 * alphaBoost },
      { frac: 0.83, width: pr * 0.11, col: ringWarm, alpha: 0.54 * alphaBoost },
      // Cassini division dark gap sits around 0.88..0.92
      { frac: 0.96, width: pr * 0.15, col: ringWarm, alpha: 0.46 * alphaBoost },
      { frac: 1.04, width: pr * 0.06, col: ringDust, alpha: 0.28 * alphaBoost },
    ];

    for (const b of bands) {
      ctx.strokeStyle = color(b.col, b.alpha);
      ctx.lineWidth = Math.max(0.85, b.width);
      ctx.beginPath();
      ctx.ellipse(0, 0, outerRx * b.frac, outerRy * b.frac, 0, startAng, endAng);
      ctx.stroke();
    }

    // Subtle planet shadow cast across the back ring away from the central star
    if (half === "back") {
      // Transform anti-solar direction into the ring's local rotated frame
      const antiX = -sunDirX;
      const antiY = -sunDirY;
      const cosR = Math.cos(-tilt);
      const sinR = Math.sin(-tilt);
      const localAntiX = antiX * cosR - antiY * sinR;
      const localAntiY = antiX * sinR + antiY * cosR;
      const shLen = outerRx * 1.25;
      const perpX = -localAntiY;
      const perpY = localAntiX;

      ctx.save();
      // Clip shadow to the back-ring annulus so it never bleeds into open space
      ctx.beginPath();
      ctx.ellipse(0, 0, outerRx * 1.08, outerRy * 1.08, 0, Math.PI, Math.PI * 2);
      ctx.ellipse(0, 0, outerRx * 0.54, outerRy * 0.54, 0, Math.PI * 2, Math.PI, true);
      ctx.closePath();
      ctx.clip();

      const shGrad = ctx.createLinearGradient(0, 0, localAntiX * shLen, localAntiY * shLen);
      shGrad.addColorStop(0, "rgba(4, 5, 11, 0.84)");
      shGrad.addColorStop(0.65, "rgba(4, 5, 11, 0.66)");
      shGrad.addColorStop(1, "rgba(4, 5, 11, 0)");
      ctx.fillStyle = shGrad;
      ctx.beginPath();
      ctx.moveTo(perpX * pr * 0.92, perpY * pr * 0.92);
      ctx.lineTo(-perpX * pr * 0.92, -perpY * pr * 0.92);
      ctx.lineTo(-perpX * pr * 1.15 + localAntiX * shLen, -perpY * pr * 1.15 + localAntiY * shLen);
      ctx.lineTo(perpX * pr * 1.15 + localAntiX * shLen, perpY * pr * 1.15 + localAntiY * shLen);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
    }

    ctx.restore();
  };

  // Helper: procedural clipped surface texture per planet kind (zero flat vector circles!)
  const drawPlanetSurface = (px: number, py: number, pr: number, p: SolarPlanetSpec, sunDirX: number, sunDirY: number) => {
    const pRand = random(`${seed}:planet-surf:${p.index}:${p.texSeed}`);
    const base = p.baseColor;
    const axialTilt = p.hasRing ? p.ringTilt : (pRand() - 0.5) * 0.7;

    ctx.save();
    ctx.translate(px, py);
    ctx.rotate(axialTilt);

    // Base sphere fill
    ctx.fillStyle = color(base, 1);
    ctx.fillRect(-pr - 2, -pr - 2, pr * 2 + 4, pr * 2 + 4);

    if (p.kind === "gas") {
      // Swirling horizontal atmospheric bands + anticyclonic storm oval
      const bandColors: RGB[] = [
        mix(base, [244, 224, 186], 0.45),
        mix(base, [156, 94, 58], 0.42),
        mix(base, [232, 202, 152], 0.25),
        mix(base, [108, 72, 52], 0.48),
        mix(base, [218, 174, 124], 0.30),
        mix(base, [138, 86, 62], 0.38),
      ];
      const bandCount = 8;
      for (let b = 0; b < bandCount; b++) {
        const y0 = -pr + (b / bandCount) * (pr * 2);
        const bh = (pr * 2) / bandCount;
        const bCol = bandColors[(b + (p.texSeed % bandColors.length)) % bandColors.length];
        const phase = pRand() * Math.PI * 2;
        const waveAmp = pr * (0.04 + pRand() * 0.05);

        ctx.fillStyle = color(bCol, 0.78);
        ctx.beginPath();
        ctx.moveTo(-pr * 1.15, y0);
        for (let sx = -pr * 1.15; sx <= pr * 1.15; sx += Math.max(2.5, pr * 0.22)) {
          const wy = y0 + Math.sin(sx * 0.14 + phase) * waveAmp;
          ctx.lineTo(sx, wy);
        }
        ctx.lineTo(pr * 1.15, y0 + bh * 1.12);
        for (let sx = pr * 1.15; sx >= -pr * 1.15; sx -= Math.max(2.5, pr * 0.22)) {
          const wy = y0 + bh * 1.05 + Math.cos(sx * 0.16 + phase + 1.1) * waveAmp * 0.85;
          ctx.lineTo(sx, wy);
        }
        ctx.closePath();
        ctx.fill();
      }

      // Anticyclonic storm oval (Great Red Spot style)
      const stormX = (pRand() - 0.5) * pr * 0.72;
      const stormY = (pRand() < 0.5 ? 1 : -1) * pr * (0.22 + pRand() * 0.24);
      const stormRx = pr * (0.24 + pRand() * 0.11);
      const stormRy = stormRx * 0.56;
      const stormOuter = mix(base, [176, 78, 48], 0.62);
      const stormInner = mix(base, [246, 206, 158], 0.55);

      ctx.fillStyle = color(stormOuter, 0.72);
      ctx.beginPath();
      ctx.ellipse(stormX, stormY, stormRx, stormRy, (pRand() - 0.5) * 0.18, 0, Math.PI * 2);
      ctx.fill();

      ctx.fillStyle = color(stormInner, 0.65);
      ctx.beginPath();
      ctx.ellipse(stormX + stormRx * 0.06, stormY, stormRx * 0.54, stormRy * 0.52, 0, 0, Math.PI * 2);
      ctx.fill();
    } else if (p.kind === "ice") {
      // Soft methane zonal bands + pale polar hood + high-altitude cirrus wisps
      const bands: RGB[] = [
        mix(base, [196, 226, 248], 0.45),
        mix(base, [72, 114, 168], 0.42),
        mix(base, [154, 198, 232], 0.35),
        mix(base, [58, 96, 148], 0.48),
      ];
      for (let b = 0; b < 6; b++) {
        const y0 = -pr + (b / 6) * (pr * 2);
        const bh = (pr * 2) / 6;
        ctx.fillStyle = color(bands[b % bands.length], 0.62);
        ctx.fillRect(-pr * 1.1, y0, pr * 2.2, bh * 1.05);
      }
      // Methane cirrus streaks
      ctx.strokeStyle = "rgba(232, 246, 255, 0.42)";
      ctx.lineWidth = Math.max(0.8, pr * 0.08);
      for (let c = 0; c < 4; c++) {
        const cyOff = (pRand() - 0.5) * pr * 1.15;
        const cxOff = (pRand() - 0.5) * pr * 0.65;
        const len = pr * (0.35 + pRand() * 0.42);
        ctx.beginPath();
        ctx.moveTo(cxOff - len * 0.5, cyOff);
        ctx.quadraticCurveTo(cxOff, cyOff + (pRand() - 0.5) * pr * 0.16, cxOff + len * 0.5, cyOff);
        ctx.stroke();
      }
      // Subtle polar frost hood
      ctx.fillStyle = "rgba(226, 242, 255, 0.36)";
      ctx.beginPath();
      ctx.ellipse(0, -pr * 0.86, pr * 0.72, pr * 0.28, 0, 0, Math.PI * 2);
      ctx.fill();
    } else if (p.kind === "ocean") {
      // Deep ocean bathymetry + mottled continental landmasses + polar ice caps + cloud wisps
      const deepSea = mix(base, [26, 62, 92], 0.55);
      const shallowSea = mix(base, [96, 186, 198], 0.35);
      const oceanGrad = ctx.createRadialGradient(-pr * 0.2, -pr * 0.2, pr * 0.1, 0, 0, pr);
      oceanGrad.addColorStop(0, color(shallowSea, 1));
      oceanGrad.addColorStop(1, color(deepSea, 1));
      ctx.fillStyle = oceanGrad;
      ctx.fillRect(-pr - 1, -pr - 1, pr * 2 + 2, pr * 2 + 2);

      // Mottled continental patches
      const landCount = 5 + Math.floor(pRand() * 3);
      for (let c = 0; c < landCount; c++) {
        const lx = (pRand() - 0.5) * pr * 1.35;
        const ly = (pRand() - 0.5) * pr * 1.15;
        const lr = pr * (0.22 + pRand() * 0.28);
        const verts = 7;
        const landCol: RGB = c % 2 === 0 ? [108, 138, 86] : [148, 136, 94];
        ctx.fillStyle = color(landCol, 0.88);
        ctx.beginPath();
        for (let v = 0; v < verts; v++) {
          const va = (v / verts) * Math.PI * 2;
          const vr = lr * (0.62 + pRand() * 0.58);
          const vx = lx + Math.cos(va) * vr;
          const vy = ly + Math.sin(va) * vr * 0.82;
          if (v === 0) ctx.moveTo(vx, vy);
          else ctx.lineTo(vx, vy);
        }
        ctx.closePath();
        ctx.fill();
      }

      // Polar ice caps
      ctx.fillStyle = "rgba(238, 246, 252, 0.82)";
      ctx.beginPath();
      ctx.ellipse(0, -pr * 0.90, pr * 0.62, pr * 0.24, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.beginPath();
      ctx.ellipse(0, pr * 0.92, pr * 0.54, pr * 0.20, 0, 0, Math.PI * 2);
      ctx.fill();

      // Swirling translucent white cloud wisps
      ctx.strokeStyle = "rgba(248, 252, 255, 0.44)";
      ctx.lineWidth = Math.max(0.9, pr * 0.10);
      ctx.lineCap = "round";
      for (let cl = 0; cl < 5; cl++) {
        const cyOff = (pRand() - 0.5) * pr * 1.25;
        const cxOff = (pRand() - 0.5) * pr * 0.85;
        const len = pr * (0.32 + pRand() * 0.48);
        ctx.beginPath();
        ctx.moveTo(cxOff - len * 0.5, cyOff);
        ctx.bezierCurveTo(
          cxOff - len * 0.16,
          cyOff - pr * 0.14,
          cxOff + len * 0.16,
          cyOff + pr * 0.14,
          cxOff + len * 0.5,
          cyOff - pr * 0.04,
        );
        ctx.stroke();
      }
    } else if (p.kind === "arid") {
      // Mottled desert highlands, canyon basins & rust-ochre dust bands
      const duneCount = 6;
      for (let d = 0; d < duneCount; d++) {
        const dx = (pRand() - 0.5) * pr * 1.3;
        const dy = (pRand() - 0.5) * pr * 1.3;
        const dr = pr * (0.25 + pRand() * 0.34);
        const col = d % 2 === 0 ? mix(base, [118, 54, 34], 0.52) : mix(base, [236, 174, 118], 0.44);
        ctx.fillStyle = color(col, 0.54);
        ctx.beginPath();
        ctx.ellipse(dx, dy, dr, dr * (0.55 + pRand() * 0.35), (pRand() - 0.5) * 0.6, 0, Math.PI * 2);
        ctx.fill();
      }
      // Subtle polar frost cap
      ctx.fillStyle = "rgba(240, 228, 214, 0.52)";
      ctx.beginPath();
      ctx.ellipse(0, -pr * 0.92, pr * 0.44, pr * 0.16, 0, 0, Math.PI * 2);
      ctx.fill();
    } else {
      // Rocky world: mottled regolith patches + shaded impact craters
      for (let m = 0; m < 6; m++) {
        const mx = (pRand() - 0.5) * pr * 1.3;
        const my = (pRand() - 0.5) * pr * 1.3;
        const mr = pr * (0.24 + pRand() * 0.32);
        const col = m % 2 === 0 ? mix(base, [86, 78, 72], 0.48) : mix(base, [212, 198, 184], 0.34);
        ctx.fillStyle = color(col, 0.52);
        dot(ctx, mx, my, mr);
      }
      // Shaded impact craters oriented to starlight
      const cosA = Math.cos(-axialTilt);
      const sinA = Math.sin(-axialTilt);
      const localSunX = sunDirX * cosA - sunDirY * sinA;
      const localSunY = sunDirX * sinA + sunDirY * cosA;
      const craterCount = 5;
      for (let cr = 0; cr < craterCount; cr++) {
        const ca = pRand() * Math.PI * 2;
        const cd = Math.sqrt(pRand()) * pr * 0.68;
        const cxC = Math.cos(ca) * cd;
        const cyC = Math.sin(ca) * cd;
        const cRad = Math.max(1.2, pr * (0.09 + pRand() * 0.11));
        ctx.fillStyle = "rgba(38, 32, 28, 0.48)";
        dot(ctx, cxC, cyC, cRad);
        ctx.strokeStyle = "rgba(236, 224, 210, 0.40)";
        ctx.lineWidth = Math.max(0.55, cRad * 0.24);
        ctx.beginPath();
        ctx.arc(cxC - localSunX * cRad * 0.22, cyC - localSunY * cRad * 0.22, cRad * 0.88, 0, Math.PI * 2);
        ctx.stroke();
      }
    }

    ctx.restore();
  };

  layer(scene, "terrain", () => {
    rc.putImageData(img, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.drawImage(raster, 0, 0, W, H);

    // 2b. 3 soft, seed-varied radial nebula clouds (deep teal-indigo, warm copper-rose, violet-slate)
    const cloudSpecs: Array<{ col: RGB; radius: number; alpha: number }> = [
      { col: [34, 108, 128], radius: 340, alpha: 0.22 }, // Deep teal-indigo
      { col: [176, 86, 68], radius: 310, alpha: 0.18 },  // Warm copper-rose
      { col: [98, 76, 138], radius: 350, alpha: 0.19 },  // Violet-slate
    ];
    ctx.save();
    ctx.globalCompositeOperation = "screen";
    for (let c = 0; c < cloudSpecs.length; c++) {
      const spec = cloudSpecs[c];
      const nx = (0.16 + rand() * 0.68) * W;
      const ny = (0.14 + rand() * 0.72) * H;
      const nr = spec.radius * (0.78 + rand() * 0.48);
      const nebCloud = ctx.createRadialGradient(nx, ny, nr * 0.05, nx, ny, nr);
      nebCloud.addColorStop(0, color(spec.col, spec.alpha));
      nebCloud.addColorStop(0.45, color(spec.col, spec.alpha * 0.42));
      nebCloud.addColorStop(1, color(spec.col, 0));
      ctx.fillStyle = nebCloud;
      dot(ctx, nx, ny, nr);
    }
    ctx.restore();

    // 2c. 3-Tier Parallax Starfield
    // Tier 1: Distant faint dust stars
    const dustCount = preview ? 130 : 260;
    for (let i = 0; i < dustCount; i++) {
      const sx = rand() * W;
      const sy = rand() * H;
      const r = 0.28 + rand() * 0.42;
      const tint = rand();
      const rgb: RGB = tint < 0.35 ? [196, 214, 246] : tint < 0.7 ? [246, 236, 218] : [236, 208, 186];
      ctx.fillStyle = color(rgb, 0.14 + rand() * 0.26);
      dot(ctx, sx, sy, r);
    }

    // Tier 2: Crisp mid-depth stars with subtle spectral tint
    const midCount = preview ? 48 : 96;
    for (let i = 0; i < midCount; i++) {
      const sx = rand() * W;
      const sy = rand() * H;
      const r = 0.65 + Math.pow(rand(), 1.8) * 0.85;
      const tint = rand();
      const rgb: RGB = tint < 0.34 ? [190, 218, 255] : tint < 0.72 ? [252, 242, 224] : [252, 208, 158];
      ctx.fillStyle = color(rgb, 0.48 + rand() * 0.40);
      dot(ctx, sx, sy, r);
      if (r > 1.05) {
        ctx.fillStyle = color(rgb, 0.14);
        dot(ctx, sx, sy, r * 2.4);
      }
    }

    // Tier 3: Subtle distant bright stars (soft atmospheric pinpoints — no competing giant cross-flares!)
    const brightCount = preview ? 5 : 9;
    ctx.save();
    for (let i = 0; i < brightCount; i++) {
      const sx = (0.04 + rand() * 0.92) * W;
      const sy = (0.05 + rand() * 0.90) * H;
      if (Math.hypot(sx - cx, sy - cy) < 95) continue;
      const isBlue = rand() < 0.55;
      const coreRgb: RGB = isBlue ? [224, 240, 255] : [252, 238, 212];
      const haloRgb: RGB = isBlue ? [116, 172, 246] : [236, 178, 114];
      const r = 1.0 + rand() * 0.55;

      ctx.globalCompositeOperation = "screen";
      const glow = ctx.createRadialGradient(sx, sy, 0.2, sx, sy, r * 3.8);
      glow.addColorStop(0, color(coreRgb, 0.78));
      glow.addColorStop(0.4, color(haloRgb, 0.24));
      glow.addColorStop(1, color(haloRgb, 0));
      ctx.fillStyle = glow;
      dot(ctx, sx, sy, r * 3.8);

      ctx.globalCompositeOperation = "source-over";
      ctx.fillStyle = color([255, 255, 255], 0.92);
      dot(ctx, sx, sy, r * 0.65);
    }
    ctx.restore();

    // Subtle distant background stars complete; central stars & planets render depth-sorted in the routes layer!
  });

  return { drawStar, drawSingularity, drawPlanetRingHalf, drawPlanetSurface };
}
