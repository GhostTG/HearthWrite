import { createOrbitalBodyDrawers } from "./renderOrbitalBodies";
export { renderDungeon } from "./renderDungeon";
import { color, dot, H, layer, mix, noise2D, path, random, W, type RGB, type Scene } from "./engine";
import { simulateSolarSystem, type SolarPlanetSpec, type SolarStarSpec } from "./solarSim";
import { drawMapVignette } from "./atlas2dCraft";

function hexToRgb(hex: number): RGB {
  return [(hex >> 16) & 255, (hex >> 8) & 255, hex & 255];
}

function makeRaster(cols: number, rows: number) {
  const c = document.createElement("canvas");
  c.width = cols;
  c.height = rows;
  const ctx = c.getContext("2d");
  if (!ctx) throw new Error("Raster canvas unavailable");
  return { canvas: c, ctx, img: ctx.createImageData(cols, rows) };
}

/* ============================================================================
   1. CAVE — Native 960x600 Hand-Inked Karst Caverns, Varied Chamber Networks,
      Dynamic MST + Loop Passages, Optional Subterranean River & Rock Palettes
============================================================================ */
export function renderOrbital(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const sim = simulateSolarSystem(seed, scene.style);
  const rand = random(`${seed}:orbital-backdrop-v4`);
  const nebN = noise2D(`${seed}:orb4-neb`);

  // 1. Distinct cosmic nebula palettes per seed (synced with solarSim)
  const nebPalettes: Array<{ deep: RGB; mid: RGB; dustA: RGB; dustB: RGB }> = [
    { deep: [9, 9, 15], mid: [20, 16, 23], dustA: [96, 52, 38], dustB: [42, 68, 94] },
    { deep: [7, 11, 17], mid: [14, 22, 33], dustA: [38, 92, 108], dustB: [76, 52, 98] },
    { deep: [13, 8, 12], mid: [26, 15, 20], dustA: [118, 52, 56], dustB: [106, 76, 44] },
    { deep: [8, 9, 14], mid: [16, 19, 27], dustA: [62, 74, 98], dustB: [56, 52, 82] },
  ];
  const nebPal = nebPalettes[sim.nebulaPaletteIndex % nebPalettes.length];

  // Sweeping cinematic low-angle 3/4 deep-space perspective (Option B approved perspective + full photorealistic craft!)
  const cx = W * 0.5;
  const cy = H * 0.49;
  const minOrbitR = sim.isBinary ? 96 : 84;
  const maxOrbitR = W * 0.38;
  const aspectY = 0.36;
  const eclipticTilt = Math.max(-0.18, Math.min(0.18, sim.planeTilt * 0.65 - 0.08));
  const cosT = Math.cos(eclipticTilt);
  const sinT = Math.sin(eclipticTilt);

  const projectOrbital = (orbitFrac: number, angle: number): [number, number] => {
    const r = minOrbitR + orbitFrac * (maxOrbitR - minOrbitR);
    const ox = Math.cos(angle) * r * 1.16;
    const oy = Math.sin(angle) * r * aspectY;
    return [cx + ox * cosT - oy * sinT, cy + ox * sinT + oy * cosT];
  };

  // Compute exact central star lighting source coordinates
  let starX = cx;
  let starY = cy;
  let secondaryStarX = cx;
  let secondaryStarY = cy;
  if (sim.isBinary && sim.secondaryStar) {
    const sep = sim.binarySepNorm * 240;
    starX = cx - Math.cos(sim.binaryAngle) * sep;
    starY = cy - Math.sin(sim.binaryAngle) * sep * aspectY;
    secondaryStarX = cx + Math.cos(sim.binaryAngle) * sep;
    secondaryStarY = cy + Math.sin(sim.binaryAngle) * sep * aspectY;
  }

  // 2. Per-pixel cosmic FBM nebula backdrop
  const cols = preview ? 220 : 480;
  const rows = Math.round((cols * H) / W);
  const { canvas: raster, ctx: rc, img } = makeRaster(cols, rows);
  const data = img.data;
  const nebOffX = rand() * 12;
  const nebOffY = rand() * 12;
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const d = Math.hypot((x - 0.5) * 1.35, y - 0.5);
      const n1 = Math.max(0, nebN(x * 3.1 + nebOffX, y * 3.1 + nebOffY, 4));
      const n2 = Math.max(0, nebN(x * 6.5 + nebOffX + 5.1, y * 6.5 + nebOffY + 2.7, 3));
      let col: RGB = mix(nebPal.mid, nebPal.deep, Math.min(1, d * 1.38));
      col = mix(col, nebPal.dustA, n1 * 0.34);
      col = mix(col, nebPal.dustB, n2 * 0.26);
      const idx = k * 4;
      data[idx] = col[0];
      data[idx + 1] = col[1];
      data[idx + 2] = col[2];
      data[idx + 3] = 255;
    }
  }

  // Helper: multi-layered glowing star corona, streamers, solar flare arcs & granulated photosphere
  const { drawStar, drawSingularity, drawPlanetRingHalf, drawPlanetSurface } = createOrbitalBodyDrawers({ scene, ctx, seed, preview, rand, cx, cy, aspectY, eclipticTilt, raster, rc, img });
  // 3. True 3D Depth-Sorted Low-Angle Cinematic Orrery (HUD -> Habitable Zone -> Back Belt -> Depth-Sorted Stars + Planets -> Front Belt -> Transit & Callouts!)
  layer(scene, "routes", () => {
    // 3a-0. Subtle Sci-Fi Astrogation Ecliptic Reticle & Polar Spokes
    if (!preview) {
      ctx.save();
      ctx.strokeStyle = sim.isSingularity ? "rgba(214, 152, 112, 0.065)" : "rgba(148, 194, 236, 0.065)";
      ctx.lineWidth = 0.75;
      for (let spoke = 0; spoke < 12; spoke++) {
        const ang = (spoke / 12) * Math.PI * 2;
        const [x0, y0] = projectOrbital(0.02, ang);
        const [x1, y1] = projectOrbital(1.06, ang);
        ctx.beginPath();
        ctx.moveTo(x0, y0);
        ctx.lineTo(x1, y1);
        ctx.stroke();
      }
      // Subtle AU / Gravitational Radius distance ticks along right ecliptic axis
      const tickFracs = [0.22, 0.52, 0.82, 1.02];
      const tickLabels = sim.isSingularity
        ? ["40 RG", "120 RG", "260 RG", "420 RG"]
        : ["0.5 AU", "1.2 AU", "2.8 AU", "5.2 AU"];
      ctx.font = '600 8px "DM Sans", ui-monospace, monospace';
      ctx.textAlign = "left";
      ctx.textBaseline = "middle";
      for (let ti = 0; ti < tickFracs.length; ti++) {
        const [tx, ty] = projectOrbital(tickFracs[ti], 0.02);
        ctx.strokeStyle = sim.isSingularity ? "rgba(232, 174, 126, 0.28)" : "rgba(164, 208, 244, 0.26)";
        ctx.lineWidth = 0.9;
        ctx.beginPath();
        ctx.moveTo(tx, ty - 3.5);
        ctx.lineTo(tx, ty + 3.5);
        ctx.stroke();
        ctx.fillStyle = sim.isSingularity ? "rgba(232, 178, 134, 0.42)" : "rgba(176, 214, 246, 0.42)";
        ctx.fillText(tickLabels[ti], tx + 4, ty - 7);
      }
      ctx.restore();
    }

    // 3a-1. Habitable (Goldilocks) Zone translucent emerald-cyan elliptical band
    if (sim.habitableMaxFrac > sim.habitableMinFrac) {
      const innerR = minOrbitR + sim.habitableMinFrac * (maxOrbitR - minOrbitR);
      const outerR = minOrbitR + sim.habitableMaxFrac * (maxOrbitR - minOrbitR);
      ctx.save();
      ctx.beginPath();
      ctx.ellipse(cx, cy, outerR * 1.16, outerR * aspectY, eclipticTilt, 0, Math.PI * 2);
      ctx.ellipse(cx, cy, innerR * 1.16, innerR * aspectY, eclipticTilt, 0, Math.PI * 2, true);
      ctx.fillStyle = "rgba(72, 198, 164, 0.075)";
      ctx.fill("evenodd");

      ctx.setLineDash([4, 5]);
      ctx.strokeStyle = "rgba(96, 224, 188, 0.22)";
      ctx.lineWidth = 0.8;
      ctx.beginPath();
      ctx.ellipse(cx, cy, innerR * 1.16, innerR * aspectY, eclipticTilt, 0, Math.PI * 2);
      ctx.stroke();
      ctx.beginPath();
      ctx.ellipse(cx, cy, outerR * 1.16, outerR * aspectY, eclipticTilt, 0, Math.PI * 2);
      ctx.stroke();
      ctx.setLineDash([]);

      if (!preview) {
        const hzMidFrac = (sim.habitableMinFrac + sim.habitableMaxFrac) * 0.5;
        const [hzX, hzY] = projectOrbital(hzMidFrac, -Math.PI * 0.34);
        ctx.font = '600 8px "DM Sans", ui-monospace, monospace';
        ctx.fillStyle = "rgba(116, 232, 198, 0.56)";
        ctx.textAlign = "center";
        ctx.fillText("HABITABLE ZONE", hzX, hzY - 5);
      }
      ctx.restore();
    }

    // 3a-2. Orbital ellipses in cool spectral silver-blue aligned to exact low-angle ecliptic plane
    for (const p of sim.planets) {
      const r = minOrbitR + p.orbitFrac * (maxOrbitR - minOrbitR);
      const rx = r * 1.16;
      const ry = r * aspectY;
      ctx.strokeStyle = sim.isSingularity ? "rgba(224, 174, 138, 0.16)" : "rgba(170, 204, 238, 0.17)";
      ctx.lineWidth = 0.9;
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx, ry, eclipticTilt, 0, Math.PI * 2);
      ctx.stroke();
    }

    // 3a-3. Interplanetary Transit Arcs (connecting inhabited worlds & Jump-Gate Conduits)
    if (!preview && (sim.style === "frontier" || sim.planets.some((pl) => pl.kind === "ocean"))) {
      const hubs: Array<[number, number]> = [];
      for (const p of sim.planets) {
        if (p.kind === "ocean" || (sim.style === "frontier" && p.index <= 2)) {
          hubs.push(projectOrbital(p.orbitFrac, p.angle));
        }
      }
      for (const g of sim.jumpGates) {
        hubs.push(projectOrbital(g.orbitFrac, g.angle));
      }
      if (hubs.length >= 2) {
        ctx.save();
        ctx.setLineDash([4, 4]);
        ctx.strokeStyle = sim.style === "frontier" ? "rgba(104, 218, 242, 0.42)" : "rgba(232, 184, 118, 0.28)";
        ctx.lineWidth = 1.05;
        for (let hi = 0; hi < hubs.length - 1; hi++) {
          const [x0, y0] = hubs[hi];
          const [x1, y1] = hubs[hi + 1];
          const mx = (x0 + x1) * 0.5;
          const my = (y0 + y1) * 0.5 - 26;
          ctx.beginPath();
          ctx.moveTo(x0, y0);
          ctx.quadraticCurveTo(mx, my, x1, y1);
          ctx.stroke();
        }
        ctx.setLineDash([]);
        ctx.restore();
      }
    }

    const drawBeltHalf = (side: "back" | "front") => {
      if (!sim.belt.enabled) return;
      const beltR = minOrbitR + sim.belt.orbitFrac * (maxOrbitR - minOrbitR);
      const beltW = sim.belt.widthFrac * (maxOrbitR - minOrbitR);

      const astRand = random(`${seed}:belt-shards:${side}`);
      for (const ast of sim.belt.asteroids) {
        const isFront = Math.sin(ast.angle) >= 0;
        if ((side === "front") !== isFront) continue;

        const rr = beltR + ast.radialJitter * beltW;
        const lx = Math.cos(ast.angle) * rr * 1.16;
        const ly = Math.sin(ast.angle) * rr * aspectY;
        const px = cx + lx * cosT - ly * sinT;
        const py = cy + lx * sinT + ly * cosT;

        const toSunX = starX - px;
        const toSunY = starY - py;
        const sLen = Math.hypot(toSunX, toSunY) || 1;
        const sdx = toSunX / sLen;
        const sdy = toSunY / sLen;

        const depthFrac = Math.max(0, Math.min(1, (py - (cy - maxOrbitR * aspectY)) / Math.max(1, maxOrbitR * aspectY * 2)));
        const shardR = (0.8 + ast.scale * 1.3) * (0.72 + depthFrac * 0.65);
        const verts = 5;
        const rot = astRand() * Math.PI * 2;
        const pts: Array<[number, number]> = [];
        for (let v = 0; v < verts; v++) {
          const va = rot + (v / verts) * Math.PI * 2 + (astRand() - 0.5) * 0.32;
          const vr = shardR * (0.58 + astRand() * 0.62);
          pts.push([px + Math.cos(va) * vr, py + Math.sin(va) * vr]);
        }

        const rockGrad = ctx.createLinearGradient(
          px + sdx * shardR,
          py + sdy * shardR,
          px - sdx * shardR,
          py - sdy * shardR,
        );
        rockGrad.addColorStop(0, "rgba(232, 206, 174, 0.88)");
        rockGrad.addColorStop(0.45, "rgba(136, 118, 102, 0.78)");
        rockGrad.addColorStop(1, "rgba(38, 32, 30, 0.82)");

        ctx.fillStyle = rockGrad;
        path(ctx, pts, true);
        ctx.fill();

        ctx.strokeStyle = "rgba(255, 236, 204, 0.52)";
        ctx.lineWidth = 0.55;
        ctx.beginPath();
        ctx.arc(px, py, shardR * 0.86, Math.atan2(sdy, sdx) - 0.85, Math.atan2(sdy, sdx) + 0.85);
        ctx.stroke();
      }
    };

    // 3b. Far-side asteroid belt behind the stars & foreground planets
    drawBeltHalf("back");

    // 3c. True depth-sorted render queue interleaving Stars & Planets by Y!
    type DepthEntity =
      | { kind: "star"; y: number; sx: number; sy: number; st: SolarStarSpec; scale: number; tag: string }
      | { kind: "planet"; y: number; px: number; py: number; p: SolarPlanetSpec };

    const entities: DepthEntity[] = [];
    if (sim.isBinary && sim.secondaryStar) {
      entities.push({ kind: "star", y: starY, sx: starX, sy: starY, st: sim.primaryStar, scale: 0.86, tag: "primary" });
      entities.push({ kind: "star", y: secondaryStarY, sx: secondaryStarX, sy: secondaryStarY, st: sim.secondaryStar, scale: 0.68, tag: "secondary" });
    } else {
      entities.push({ kind: "star", y: starY, sx: starX, sy: starY, st: sim.primaryStar, scale: 1.05, tag: "primary" });
    }
    for (const p of sim.planets) {
      const [px, py] = projectOrbital(p.orbitFrac, p.angle);
      entities.push({ kind: "planet", y: py, px, py, p });
    }
    entities.sort((a, b) => a.y - b.y);

    for (const ent of entities) {
      if (ent.kind === "star") {
        if (sim.isSingularity) {
          drawSingularity(ent.sx, ent.sy, ent.st, ent.scale);
        } else {
          drawStar(ent.sx, ent.sy, ent.st, ent.scale, ent.tag);
        }
        continue;
      }
      const { p, px, py } = ent;
      const atmoRgb = hexToRgb(p.atmoHex);
      // Strong true low-angle perspective foreshortening (0.68x far side -> 1.44x dramatic foreground!)
      const depthFrac = Math.max(0, Math.min(1, (py - (cy - maxOrbitR * aspectY)) / Math.max(1, maxOrbitR * aspectY * 2)));
      const pr = p.radiusNorm * 320 * (0.68 + depthFrac * 0.76);

      if (!preview) {
        const trailSteps = 18;
        const trailSpan = 0.62;
        for (let s = 0; s < trailSteps; s++) {
          const t0 = s / trailSteps;
          const t1 = (s + 1) / trailSteps;
          const [x0, y0] = projectOrbital(p.orbitFrac, p.angle - t0 * trailSpan);
          const [x1, y1] = projectOrbital(p.orbitFrac, p.angle - t1 * trailSpan);
          ctx.strokeStyle = color(atmoRgb, (1 - t0) * (0.28 + depthFrac * 0.24));
          ctx.lineWidth = (1.1 + depthFrac * 1.1) * (1 - t0 * 0.65);
          ctx.beginPath();
          ctx.moveTo(x0, y0);
          ctx.lineTo(x1, y1);
          ctx.stroke();
        }
      }

      // Exact vector from central star (starX, starY) to planet (px, py)
      const toSunX = starX - px;
      const toSunY = starY - py;
      const sunDist = Math.hypot(toSunX, toSunY) || 1;
      const sunDirX = toSunX / sunDist;
      const sunDirY = toSunY / sunDist;
      const sunAngle = Math.atan2(sunDirY, sunDirX);

      // 1. Back half of ring (behind planet sphere) + cast planet shadow across back ring
      if (p.hasRing) {
        drawPlanetRingHalf(px, py, pr, p, "back", sunDirX, sunDirY);
      }

      // 2. Soft outer atmospheric scatter glow biased toward sun-facing limb
      ctx.save();
      ctx.globalCompositeOperation = "screen";
      const haloAlpha = p.kind === "ocean" || p.kind === "ice" ? 0.34 : p.kind === "gas" ? 0.26 : 0.16;
      const atmo = ctx.createRadialGradient(
        px + sunDirX * pr * 0.22,
        py + sunDirY * pr * 0.22,
        pr * 0.72,
        px,
        py,
        pr * 1.48,
      );
      atmo.addColorStop(0, color(atmoRgb, haloAlpha));
      atmo.addColorStop(0.55, color(atmoRgb, haloAlpha * 0.32));
      atmo.addColorStop(1, color(atmoRgb, 0));
      ctx.fillStyle = atmo;
      dot(ctx, px, py, pr * 1.48);
      ctx.restore();

      // 3. Clipped Planet Sphere: procedural surface detail + star-oriented terminator + Rayleigh rim
      ctx.save();
      ctx.beginPath();
      ctx.arc(px, py, pr, 0, Math.PI * 2);
      ctx.clip();

      // 3a. Procedural surface detail (bands/storms/continents/craters)
      drawPlanetSurface(px, py, pr, p, sunDirX, sunDirY);

      // 3b. Sub-solar warm starlight illumination & diffuse Lambertian falloff
      const starTint = mix(sim.primaryStar.core, [255, 250, 240], 0.45);
      const litGrad = ctx.createRadialGradient(
        px + sunDirX * pr * 0.44,
        py + sunDirY * pr * 0.44,
        pr * 0.05,
        px + sunDirX * pr * 0.18,
        py + sunDirY * pr * 0.18,
        pr * 1.32,
      );
      litGrad.addColorStop(0, color(starTint, 0.38));
      litGrad.addColorStop(0.42, color(starTint, 0.08));
      litGrad.addColorStop(0.74, "rgba(10, 12, 22, 0.44)");
      litGrad.addColorStop(1, "rgba(4, 5, 12, 0.88)");
      ctx.fillStyle = litGrad;
      ctx.fillRect(px - pr - 1, py - pr - 1, pr * 2 + 2, pr * 2 + 2);

      // 3c. Crisp curved night-side terminator shadow falling strictly away from the star
      const termGrad = ctx.createRadialGradient(
        px + sunDirX * pr * 0.62,
        py + sunDirY * pr * 0.62,
        pr * 0.56,
        px + sunDirX * pr * 0.54,
        py + sunDirY * pr * 0.54,
        pr * 1.24,
      );
      termGrad.addColorStop(0, "rgba(4, 5, 11, 0)");
      termGrad.addColorStop(0.48, "rgba(5, 6, 13, 0.32)");
      termGrad.addColorStop(0.82, "rgba(4, 5, 11, 0.82)");
      termGrad.addColorStop(1, "rgba(3, 4, 9, 0.94)");
      ctx.fillStyle = termGrad;
      ctx.fillRect(px - pr - 1, py - pr - 1, pr * 2 + 2, pr * 2 + 2);

      // 3c-2. Night-side city lights on inhabited ocean worlds
      if (!preview && p.kind === "ocean" && pr >= 9.5) {
        const cityRand = random(`${seed}:orb-cities:${p.index}`);
        ctx.save();
        ctx.globalCompositeOperation = "screen";
        const lightCount = Math.min(22, Math.round(pr * 0.95));
        for (let ci = 0; ci < lightCount; ci++) {
          const ang = Math.atan2(-sunDirY, -sunDirX) + (cityRand() - 0.5) * 1.65;
          const dist = pr * (0.28 + cityRand() * 0.56);
          const lx = px + Math.cos(ang) * dist;
          const ly = py + Math.sin(ang) * dist;
          ctx.fillStyle = cityRand() < 0.35 ? "rgba(255, 224, 152, 0.82)" : "rgba(244, 174, 88, 0.72)";
          dot(ctx, lx, ly, 0.75 + cityRand() * 0.55);
        }
        ctx.restore();
      }

      // 3d. Crisp atmospheric Rayleigh rim-light arc on the sun-facing limb
      ctx.save();
      ctx.globalCompositeOperation = "screen";
      const rimCol = mix(atmoRgb, starTint, 0.42);
      const rimStrength = p.kind === "ocean" || p.kind === "ice" ? 0.88 : p.kind === "gas" ? 0.74 : 0.56;
      const rimGrad = ctx.createRadialGradient(
        px + sunDirX * pr * 0.78,
        py + sunDirY * pr * 0.78,
        pr * 0.08,
        px + sunDirX * pr * 0.78,
        py + sunDirY * pr * 0.78,
        pr * 0.92,
      );
      rimGrad.addColorStop(0, color(rimCol, rimStrength));
      rimGrad.addColorStop(0.6, color(rimCol, rimStrength * 0.45));
      rimGrad.addColorStop(1, color(rimCol, 0));

      ctx.strokeStyle = rimGrad;
      ctx.lineWidth = Math.max(1.3, pr * 0.14);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.arc(px, py, pr * 0.95, sunAngle - 1.05, sunAngle + 1.05);
      ctx.stroke();

      // Inner razor-thin bright scatter crescent
      ctx.strokeStyle = color(mix(rimCol, [255, 255, 255], 0.45), rimStrength * 0.72);
      ctx.lineWidth = Math.max(0.65, pr * 0.055);
      ctx.beginPath();
      ctx.arc(px, py, pr * 0.975, sunAngle - 0.72, sunAngle + 0.72);
      ctx.stroke();
      ctx.restore();

      ctx.restore(); // End planet sphere clip

      // 4. Front half of ring (in front of planet sphere)
      if (p.hasRing) {
        drawPlanetRingHalf(px, py, pr, p, "front", sunDirX, sunDirY);
      }

      // 5. Star-shaded moons
      for (const m of p.moons) {
        const mDist = pr * m.distMult;
        const mx = px + Math.cos(m.angle) * mDist;
        const my = py + Math.sin(m.angle) * mDist * 0.72;
        const mr = Math.max(1.7, pr * m.radiusMult);
        const mToSunX = starX - mx;
        const mToSunY = starY - my;
        const mLen = Math.hypot(mToSunX, mToSunY) || 1;
        const mGrad = ctx.createRadialGradient(
          mx + (mToSunX / mLen) * mr * 0.45,
          my + (mToSunY / mLen) * mr * 0.45,
          mr * 0.1,
          mx,
          my,
          mr,
        );
        mGrad.addColorStop(0, "rgba(248, 240, 224, 0.96)");
        mGrad.addColorStop(0.55, "rgba(176, 166, 154, 0.92)");
        mGrad.addColorStop(1, "rgba(22, 20, 26, 0.95)");
        ctx.fillStyle = mGrad;
        dot(ctx, mx, my, mr);
      }

      // 6. Clean Roman numeral orbital callout (I, II, III...)
      if (!preview) {
        const romans = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX"];
        const tag = romans[p.index] ?? String(p.index + 1);
        const labelX = px + pr + 10;
        const labelY = py - pr * 0.55 - 6;
        ctx.save();
        ctx.strokeStyle = "rgba(182, 214, 244, 0.36)";
        ctx.lineWidth = 0.75;
        ctx.beginPath();
        ctx.moveTo(px + pr * 0.72, py - pr * 0.38);
        ctx.lineTo(labelX - 3, labelY);
        ctx.lineTo(labelX + 12, labelY);
        ctx.stroke();
        ctx.font = '600 9px "DM Sans", ui-monospace, monospace';
        ctx.fillStyle = "rgba(222, 238, 252, 0.76)";
        ctx.textAlign = "left";
        ctx.textBaseline = "bottom";
        ctx.fillText(tag, labelX, labelY - 2);
        ctx.restore();
      }
    }

    // 3d. Near-side asteroid belt sweeping cleanly in front of the central star!
    drawBeltHalf("front");

    // 3e. Jump-Gate Conduits (Frontier & Deep-Space Transit Beacons)
    if (sim.jumpGates.length > 0) {
      for (const gate of sim.jumpGates) {
        const [gx, gy] = projectOrbital(gate.orbitFrac, gate.angle);
        ctx.save();
        ctx.globalCompositeOperation = "screen";
        const gGlow = ctx.createRadialGradient(gx, gy, 1, gx, gy, 18);
        gGlow.addColorStop(0, "rgba(136, 236, 255, 0.82)");
        gGlow.addColorStop(0.45, "rgba(74, 188, 232, 0.28)");
        gGlow.addColorStop(1, "rgba(74, 188, 232, 0)");
        ctx.fillStyle = gGlow;
        dot(ctx, gx, gy, 18);
        ctx.restore();

        ctx.save();
        ctx.strokeStyle = "rgba(148, 236, 255, 0.88)";
        ctx.fillStyle = "rgba(14, 34, 48, 0.92)";
        ctx.lineWidth = 1.25;
        ctx.beginPath();
        ctx.moveTo(gx, gy - 6.5);
        ctx.lineTo(gx + 6.5, gy);
        ctx.lineTo(gx, gy + 6.5);
        ctx.lineTo(gx - 6.5, gy);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = "rgba(224, 250, 255, 0.95)";
        dot(ctx, gx, gy, 2.0);

        if (!preview) {
          ctx.font = '600 8px "DM Sans", ui-monospace, monospace';
          ctx.fillStyle = "rgba(154, 232, 252, 0.84)";
          ctx.textAlign = "center";
          ctx.fillText(gate.label.toUpperCase(), gx, gy + 16);
        }
        ctx.restore();
      }
    }

    if (!preview) drawMapVignette(ctx, W, H, 0.24);
  });
}
