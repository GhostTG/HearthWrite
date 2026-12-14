import type { Point } from "./engine";
import type { WorldStyle } from "./presets";
import type { Plate } from "./worldSimTypes";

export function buildPlates(style: WorldStyle, rand: () => number): Plate[] {
  const plates: Plate[] = [];
  const makePlate = (x: number, y: number, continental: boolean, elevBias = 0): Plate => {
    const a = rand() * Math.PI * 2;
    const sp = 0.35 + rand() * 0.65;
    return {
      x,
      y,
      vx: Math.cos(a) * sp,
      vy: Math.sin(a) * sp,
      continental,
      elevation: (continental ? 0.32 + rand() * 0.16 : -0.44 - rand() * 0.16) + elevBias,
    };
  };

  if (style === "single") {
    const cx = 0.5 + (rand() - 0.5) * 0.08;
    const cy = 0.5 + (rand() - 0.5) * 0.08;
    const count = 4 + Math.floor(rand() * 2);
    for (let i = 0; i < count; i++) {
      const a = (i / count) * Math.PI * 2 + rand() * 0.5;
      const r = 0.1 + rand() * 0.11;
      plates.push(makePlate(cx + Math.cos(a) * r, cy + Math.sin(a) * r, true, 0.08));
    }
    for (let i = 0; i < 10; i++) {
      const a = (i / 10) * Math.PI * 2 + rand() * 0.25;
      plates.push(makePlate(0.5 + Math.cos(a) * 0.44, 0.5 + Math.sin(a) * 0.44, false));
    }
    return plates;
  }

  if (style === "archipelago") {
    // Organic curved island chains + scattered atolls across open ocean
    const chains = 2 + Math.floor(rand() * 2);
    for (let c = 0; c < chains; c++) {
      const sx = 0.14 + rand() * 0.3;
      const sy = 0.2 + rand() * 0.6;
      const angle = (rand() - 0.5) * 1.1;
      const steps = 4 + Math.floor(rand() * 2);
      for (let s = 0; s < steps; s++) {
        const t = s / steps;
        const x = Math.max(0.12, Math.min(0.88, sx + Math.cos(angle) * t * 0.58 + (rand() - 0.5) * 0.08));
        const y = Math.max(0.14, Math.min(0.86, sy + Math.sin(angle) * t * 0.48 + Math.sin(t * Math.PI) * 0.1 + (rand() - 0.5) * 0.08));
        plates.push(makePlate(x, y, true, -0.06));
      }
    }
    for (let i = 0; i < 14; i++) {
      plates.push(makePlate(0.06 + rand() * 0.88, 0.06 + rand() * 0.88, false));
    }
    return plates;
  }

  if (style === "inland_sea") {
    plates.push(makePlate(0.5 + (rand() - 0.5) * 0.06, 0.5 + (rand() - 0.5) * 0.06, false, -0.22));
    const gap = Math.floor(rand() * 8);
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + (rand() - 0.5) * 0.2;
      const r = 0.31 + rand() * 0.06;
      plates.push(makePlate(0.5 + Math.cos(a) * r, 0.5 + Math.sin(a) * r, i !== gap, i === gap ? -0.08 : 0.05));
    }
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + 0.35;
      plates.push(makePlate(0.5 + Math.cos(a) * 0.56, 0.5 + Math.sin(a) * 0.56, false));
    }
    return plates;
  }

  if (style === "coast") {
    const side = Math.floor(rand() * 4);
    for (let i = 0; i < 6; i++) {
      const t = 0.12 + (i / 5) * 0.76 + (rand() - 0.5) * 0.07;
      const depth = 0.16 + rand() * 0.22;
      const [x, y] =
        side === 0 ? [depth, t]
          : side === 1 ? [1 - depth, t]
            : side === 2 ? [t, depth]
              : [t, 1 - depth];
      plates.push(makePlate(x, y, true, 0.05));
    }
    for (let i = 0; i < 9; i++) {
      const t = 0.08 + rand() * 0.84;
      const depth = 0.6 + rand() * 0.32;
      const [x, y] =
        side === 0 ? [depth, t]
          : side === 1 ? [1 - depth, t]
            : side === 2 ? [t, depth]
              : [t, 1 - depth];
      plates.push(makePlate(x, y, i === 0, i === 0 ? -0.08 : 0));
    }
    return plates;
  }

  // Default: "continents" — 3 to 4 clearly separated continental masses + intervening ocean plates
  const count = 3 + Math.floor(rand() * 2);
  const landCenters: Point[] = [];
  for (let tries = 0; tries < 80 && landCenters.length < count; tries++) {
    const x = 0.16 + rand() * 0.68;
    const y = 0.18 + rand() * 0.64;
    if (landCenters.some(([ox, oy]) => Math.hypot(x - ox, y - oy) < 0.32)) continue;
    landCenters.push([x, y]);
    plates.push(makePlate(x, y, true, 0.06));
    // Add a tight companion lobe for organic coastline asymmetry
    plates.push(makePlate(x + (rand() - 0.5) * 0.1, y + (rand() - 0.5) * 0.1, true, -0.02));
  }
  // Place explicit ocean trench plates at midpoints between continents so straits stay open
  for (let a = 0; a < landCenters.length; a++) {
    for (let b = a + 1; b < landCenters.length; b++) {
      const mx = (landCenters[a][0] + landCenters[b][0]) * 0.5;
      const my = (landCenters[a][1] + landCenters[b][1]) * 0.5;
      plates.push(makePlate(mx, my, false, -0.14));
    }
  }
  for (let i = 0; i < 12; i++) {
    plates.push(makePlate(0.05 + rand() * 0.9, 0.05 + rand() * 0.9, false));
  }
  return plates;
}
