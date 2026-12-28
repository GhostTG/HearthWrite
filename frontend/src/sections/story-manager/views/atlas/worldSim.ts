import type { LandmassSeed, WorldSimulation } from "./worldSimTypes";

export { BIOME_COLORS } from "./worldSimTypes";

export type { RiverPath, WorldSimulation } from "./worldSimTypes";


export const SIM_CACHE = new Map<string, WorldSimulation>();

export const MAX_SIM_CACHE = 8;


type TectonicPlate = {
  x: number;
  y: number;
  land: boolean;
  group: number;
  bias: number;
  vx: number;
  vy: number;
  scale: number;
};


type CratonLobe = {
  x: number;
  y: number;
  rx: number;
  ry: number;
  cos: number;
  sin: number;
  weight: number;
};


type PeninsulaSpine = {
  x0: number;
  y0: number;
  x1: number;
  y1: number;
  w0: number;
  w1: number;
  weight: number;
};


type MarineGulf = {
  x: number;
  y: number;
  rx: number;
  ry: number;
  cos: number;
  sin: number;
  depth: number;
};


type MountainSuture = {
  x0: number;
  y0: number;
  x1: number;
  y1: number;
  width: number;
  uplift: number;
};


type SingleContinentSkeleton = {
  centerX: number;
  centerY: number;
  lobes: CratonLobe[];
  peninsulas: PeninsulaSpine[];
  gulfs: MarineGulf[];
  sutures: MountainSuture[];
};


// Canvas aspect factor (960 / 600 = 1.6) damped slightly so metric distances don't stretch horizontally into oblongs
export const ASPECT_X = 1.36;


function clampInterior(v: number, pad = 0.16): number {
  return Math.max(pad, Math.min(1 - pad, v));
}


function makeLobe(x: number, y: number, rx: number, ry: number, ang: number, weight: number): CratonLobe {
  return { x, y, rx, ry, cos: Math.cos(ang), sin: Math.sin(ang), weight };
}


function makeGulf(x: number, y: number, rx: number, ry: number, ang: number, depth: number): MarineGulf {
  return { x, y, rx, ry, cos: Math.cos(ang), sin: Math.sin(ang), depth };
}


export function segmentFalloff(
  px: number,
  py: number,
  x0: number,
  y0: number,
  x1: number,
  y1: number,
  w0: number,
  w1: number,
): number {
  const vx = (x1 - x0) * ASPECT_X;
  const vy = y1 - y0;
  const wx = (px - x0) * ASPECT_X;
  const wy = py - y0;
  const len2 = vx * vx + vy * vy;
  const t = len2 > 1e-6 ? Math.max(0, Math.min(1, (wx * vx + wy * vy) / len2)) : 0;
  const dx = wx - vx * t;
  const dy = wy - vy * t;
  const w = Math.max(0.015, w0 + (w1 - w0) * t);
  const d = Math.hypot(dx, dy) / w;
  if (d >= 1.55) return 0;
  return Math.pow(Math.max(0, 1 - d / 1.55), 1.45);
}


/**
 * Builds an articulated multi-craton continental skeleton across 6 distinct tectonic
 * morphologies so Single Continent mode produces varied, unmistakable geographies
 * (forked subcontinents, twin-lobe isthmus realms, hooked marginal seas, N-S cordilleras,
 * radiating peninsular heartlands, and rifted supercontinents) — never a predictable oblong ellipse.
 */
export function buildSingleContinentSkeleton(rand: () => number): SingleContinentSkeleton {
  const cx = 0.45 + (rand() - 0.5) * 0.10;
  const cy = 0.48 + (rand() - 0.5) * 0.10;
  const baseAng = rand() * Math.PI * 2;
  const archetype = Math.floor(rand() * 6);

  const lobes: CratonLobe[] = [];
  const peninsulas: PeninsulaSpine[] = [];
  const gulfs: MarineGulf[] = [];
  const sutures: MountainSuture[] = [];

  const rotPt = (mx: number, my: number): [number, number] => {
    const rx = mx * Math.cos(baseAng) - my * Math.sin(baseAng);
    const ry = mx * Math.sin(baseAng) + my * Math.cos(baseAng);
    return [clampInterior(cx + rx / ASPECT_X, 0.15), clampInterior(cy + ry, 0.16)];
  };

  if (archetype === 0) {
    // 0. Forked / Asymmetric Y-Subcontinent (broad offset heartland + 2 unequal divergent arms & sheared back coast)
    const [hx, hy] = rotPt(-0.08, -0.02);
    lobes.push(makeLobe(hx, hy, 0.17 + rand() * 0.03, 0.15 + rand() * 0.03, rand() * Math.PI, 0.55));

    const armSpecs: Array<[number, number, number]> = [
      [-0.58 + (rand() - 0.5) * 0.25, 0.31 + rand() * 0.05, 0.36],
      [0.62 + (rand() - 0.5) * 0.25, 0.24 + rand() * 0.05, 0.32],
      [2.55 + (rand() - 0.5) * 0.30, 0.16 + rand() * 0.04, 0.28],
    ];
    for (const [ang, len, tipW] of armSpecs) {
      const [ex, ey] = rotPt(-0.06 + Math.cos(ang) * len, -0.02 + Math.sin(ang) * len);
      peninsulas.push({ x0: hx, y0: hy, x1: ex, y1: ey, w0: 0.115, w1: 0.045 + rand() * 0.018, weight: 0.48 });
      lobes.push(makeLobe(ex, ey, 0.068 + rand() * 0.024, 0.054 + rand() * 0.02, baseAng + ang, tipW));
    }
    // Carve deep marine gulfs between the forks and along the sheared flank
    for (const [gAng, gDist, gDepth] of [[0.04, 0.18, 0.52], [1.58, 0.17, 0.50], [-1.85, 0.16, 0.54]] as const) {
      const [gx, gy] = rotPt(Math.cos(gAng) * gDist, Math.sin(gAng) * gDist);
      gulfs.push(makeGulf(gx, gy, 0.115 + rand() * 0.025, 0.085 + rand() * 0.02, baseAng + gAng, gDepth));
    }
    const [s0x, s0y] = rotPt(-0.18, -0.08);
    const [s1x, s1y] = rotPt(0.20, 0.12);
    sutures.push({ x0: s0x, y0: s0y, x1: s1x, y1: s1y, width: 0.085, uplift: 0.48 });
  } else if (archetype === 1) {
    // 1. Twin-Craton Isthmus Continent (two distinct asymmetric landmasses linked by a narrow land bridge)
    const [ax, ay] = rotPt(-0.19, -0.09 + (rand() - 0.5) * 0.08);
    const [bx, by] = rotPt(0.20, 0.10 + (rand() - 0.5) * 0.08);
    const [mx, my] = rotPt(0.01 + (rand() - 0.5) * 0.04, (rand() - 0.5) * 0.07);

    lobes.push(makeLobe(ax, ay, 0.17 + rand() * 0.04, 0.15 + rand() * 0.04, rand() * Math.PI, 0.56));
    lobes.push(makeLobe(
      clampInterior(ax + (rand() - 0.5) * 0.14, 0.16),
      clampInterior(ay + (rand() - 0.5) * 0.14, 0.16),
      0.11 + rand() * 0.03,
      0.13 + rand() * 0.03,
      rand() * Math.PI,
      0.42,
    ));
    lobes.push(makeLobe(bx, by, 0.15 + rand() * 0.04, 0.18 + rand() * 0.04, rand() * Math.PI, 0.54));

    peninsulas.push({ x0: ax, y0: ay, x1: mx, y1: my, w0: 0.105, w1: 0.055, weight: 0.46 });
    peninsulas.push({ x0: mx, y0: my, x1: bx, y1: by, w0: 0.055, w1: 0.105, weight: 0.46 });

    // Pinch opposite bights to accentuate the isthmus
    const [g1x, g1y] = rotPt(0.02, -0.15);
    const [g2x, g2y] = rotPt(-0.01, 0.16);
    gulfs.push(makeGulf(g1x, g1y, 0.11, 0.095, baseAng + 0.4, 0.52));
    gulfs.push(makeGulf(g2x, g2y, 0.11, 0.095, baseAng - 0.3, 0.50));

    sutures.push({ x0: ax, y0: ay, x1: mx, y1: my, width: 0.075, uplift: 0.44 });
    sutures.push({ x0: mx, y0: my, x1: bx, y1: by, width: 0.08, uplift: 0.52 });
  } else if (archetype === 2) {
    // 2. Hooked Crescent & Marginal Sea (sweeping J/C landmass cradling a deep bay + offshore island arc)
    const sweepDir = rand() < 0.5 ? 1 : -1;
    const nodeCount = 5;
    let prevPt: [number, number] | null = null;
    for (let n = 0; n < nodeCount; n++) {
      const t = n / (nodeCount - 1);
      const arcAng = (-0.95 + t * 2.35) * sweepDir;
      const rad = 0.18 + Math.sin(t * Math.PI) * 0.05 + (1 - t) * 0.04;
      const [nx, ny] = rotPt(Math.cos(arcAng) * rad, Math.sin(arcAng) * rad * 0.92);
      const rScale = 1.08 - t * 0.42;
      lobes.push(makeLobe(nx, ny, 0.135 * rScale, 0.115 * rScale, baseAng + arcAng, 0.52 - t * 0.10));
      if (prevPt) {
        peninsulas.push({
          x0: prevPt[0],
          y0: prevPt[1],
          x1: nx,
          y1: ny,
          w0: 0.115 * rScale,
          w1: 0.085 * rScale,
          weight: 0.46,
        });
        if (n <= 3) {
          sutures.push({ x0: prevPt[0], y0: prevPt[1], x1: nx, y1: ny, width: 0.075, uplift: 0.46 });
        }
      }
      prevPt = [nx, ny];
    }
    // Deep inner sea basin cradled inside the hook
    const [bx, by] = rotPt(0.03, 0.02 * sweepDir);
    gulfs.push(makeGulf(bx, by, 0.125, 0.105, baseAng + 0.5, 0.64));
  } else if (archetype === 3) {
    // 3. North-South / Canted Cordillera Continent (explicitly vertical/diagonal proportions, breaking horizontal oblong bias)
    const tilt = (rand() - 0.5) * 0.75; // Mostly vertical / steeply canted
    const cCos = Math.cos(tilt);
    const cSin = Math.sin(tilt);
    const vPt = (mx: number, my: number): [number, number] => [
      clampInterior(cx + (mx * cCos - my * cSin) / ASPECT_X, 0.16),
      clampInterior(cy + (mx * cSin + my * cCos), 0.13),
    ];

    const [nx, ny] = vPt(-0.03, -0.22);
    const [mx, my] = vPt(0.04, 0.0);
    const [sx, sy] = vPt(-0.04, 0.23);
    const [ex, ey] = vPt(0.18, -0.06);

    lobes.push(makeLobe(nx, ny, 0.15, 0.14, tilt + 0.4, 0.52));
    lobes.push(makeLobe(mx, my, 0.18, 0.16, tilt - 0.2, 0.56));
    lobes.push(makeLobe(sx, sy, 0.12, 0.15, tilt + 0.3, 0.48));
    lobes.push(makeLobe(ex, ey, 0.11, 0.10, tilt + 0.8, 0.40));

    peninsulas.push({ x0: nx, y0: ny, x1: mx, y1: my, w0: 0.13, w1: 0.14, weight: 0.46 });
    peninsulas.push({ x0: mx, y0: my, x1: sx, y1: sy, w0: 0.13, w1: 0.07, weight: 0.46 });
    peninsulas.push({ x0: mx, y0: my, x1: ex, y1: ey, w0: 0.10, w1: 0.05, weight: 0.38 });

    const [g1x, g1y] = vPt(0.15, 0.14);
    const [g2x, g2y] = vPt(-0.16, -0.05);
    gulfs.push(makeGulf(g1x, g1y, 0.11, 0.09, tilt, 0.48));
    gulfs.push(makeGulf(g2x, g2y, 0.095, 0.11, tilt + 0.5, 0.44));

    const [c0x, c0y] = vPt(-0.08, -0.25);
    const [c1x, c1y] = vPt(-0.06, 0.24);
    sutures.push({ x0: c0x, y0: c0y, x1: c1x, y1: c1y, width: 0.08, uplift: 0.56 });
  } else if (archetype === 4) {
    // 4. Asymmetric Peninsular Heartland (offset core + 3 unequal crooked capes on one flank & a sheared marine bight on the other)
    const [coreX, coreY] = rotPt(-0.06, 0.03);
    lobes.push(makeLobe(coreX, coreY, 0.16, 0.15, rand() * Math.PI, 0.55));
    const [l2x, l2y] = rotPt(0.09, -0.08);
    lobes.push(makeLobe(l2x, l2y, 0.13, 0.11, rand() * Math.PI, 0.46));

    const capeAngles = [-0.65 + (rand() - 0.5) * 0.28, 0.42 + (rand() - 0.5) * 0.28, 1.65 + (rand() - 0.5) * 0.32];
    const capeLens = [0.28 + rand() * 0.06, 0.22 + rand() * 0.06, 0.25 + rand() * 0.05];
    for (let c = 0; c < 3; c++) {
      const a = capeAngles[c];
      const [px1, py1] = rotPt(-0.04 + Math.cos(a) * capeLens[c], 0.02 + Math.sin(a) * capeLens[c]);
      peninsulas.push({ x0: coreX, y0: coreY, x1: px1, y1: py1, w0: 0.11, w1: 0.042 + rand() * 0.02, weight: 0.46 });
    }
    // Wide open ocean bight carving into the opposite (western/back) flank so silhouette is never radially symmetric
    const [bightX, bightY] = rotPt(-0.18, -0.06);
    gulfs.push(makeGulf(bightX, bightY, 0.14, 0.13, baseAng + 0.3, 0.58));
    const [g2x, g2y] = rotPt(0.14, 0.13);
    gulfs.push(makeGulf(g2x, g2y, 0.10, 0.085, baseAng - 0.5, 0.48));

    const [s0x, s0y] = rotPt(-0.12, 0.10);
    const [s1x, s1y] = rotPt(0.18, -0.10);
    sutures.push({ x0: s0x, y0: s0y, x1: s1x, y1: s1y, width: 0.085, uplift: 0.48 });
  } else {
    // 5. Asymmetric Rift-Basin Supercontinent (offset colliding cratons + sweeping tail peninsula + deep rift sea)
    const [c1x, c1y] = rotPt(-0.12, -0.07);
    const [c2x, c2y] = rotPt(0.19, -0.04);
    const [c3x, c3y] = rotPt(-0.04, 0.14);
    lobes.push(makeLobe(c1x, c1y, 0.16, 0.14, rand() * Math.PI, 0.54));
    lobes.push(makeLobe(c2x, c2y, 0.14, 0.15, rand() * Math.PI, 0.50));
    lobes.push(makeLobe(c3x, c3y, 0.15, 0.12, rand() * Math.PI, 0.48));

    const [pEndX, pEndY] = rotPt(-0.29, 0.17);
    peninsulas.push({ x0: c1x, y0: c1y, x1: pEndX, y1: pEndY, w0: 0.10, w1: 0.042, weight: 0.46 });
    const [p2X, p2Y] = rotPt(0.28, -0.14);
    peninsulas.push({ x0: c2x, y0: c2y, x1: p2X, y1: p2Y, w0: 0.09, w1: 0.040, weight: 0.42 });

    // Deep wedge-shaped rift sea cutting between craton 1 and craton 2
    const [gx, gy] = rotPt(0.04, -0.13);
    gulfs.push(makeGulf(gx, gy, 0.11, 0.14, baseAng + 0.15, 0.62));
    const [g2x, g2y] = rotPt(0.15, 0.14);
    gulfs.push(makeGulf(g2x, g2y, 0.12, 0.10, baseAng - 0.4, 0.54));

    sutures.push({ x0: c1x, y0: c1y, x1: c3x, y1: c3y, width: 0.08, uplift: 0.50 });
    sutures.push({ x0: c2x, y0: c2y, x1: c3x, y1: c3y, width: 0.075, uplift: 0.44 });
  }

  // Add a focused archipelagic island chain off 1-2 primary capes (rather than uniform 360-deg halo)
  const shelfIslandCount = 3 + Math.floor(rand() * 3);
  const primaryAnchor = peninsulas.length > 0 ? peninsulas[0] : null;
  const arcBaseX = primaryAnchor ? primaryAnchor.x1 : lobes[0].x;
  const arcBaseY = primaryAnchor ? primaryAnchor.y1 : lobes[0].y;
  const arcDir = primaryAnchor
    ? Math.atan2(primaryAnchor.y1 - primaryAnchor.y0, (primaryAnchor.x1 - primaryAnchor.x0) * ASPECT_X)
    : rand() * Math.PI * 2;
  for (let s = 0; s < shelfIslandCount; s++) {
    const a = arcDir + (rand() - 0.5) * 0.85;
    const dist = 0.045 + s * 0.022 + rand() * 0.025;
    const ix = clampInterior(arcBaseX + (Math.cos(a) * dist) / ASPECT_X, 0.14);
    const iy = clampInterior(arcBaseY + Math.sin(a) * dist, 0.14);
    lobes.push(makeLobe(ix, iy, 0.028 + rand() * 0.020, 0.020 + rand() * 0.018, a, 0.28 + rand() * 0.10));
  }

  return { centerX: cx, centerY: cy, lobes, peninsulas, gulfs, sutures };
}


export function buildTectonicPlates(rand: () => number): { plates: TectonicPlate[]; seeds: LandmassSeed[] } {
  // 2 to 5 genuinely separated continental landmasses + explicit oceanic trenches between them!
  const continentCount = 2 + Math.floor(rand() * 4);
  const oceanCount = 5 + Math.floor(rand() * 3);
  const plates: TectonicPlate[] = [];
  const seeds: LandmassSeed[] = [];
  const centers: Array<{ x: number; y: number; group: number }> = [];

  // Place one major open-ocean gyre basin off-center for dramatic hemispheric asymmetry
  const gyreAng = rand() * Math.PI * 2;
  const gyreX = 0.5 + Math.cos(gyreAng) * (0.20 + rand() * 0.12);
  const gyreY = 0.5 + Math.sin(gyreAng) * (0.18 + rand() * 0.10);
  plates.push({
    x: gyreX,
    y: gyreY,
    land: false,
    group: 0,
    bias: -0.62 - rand() * 0.18,
    vx: -Math.sin(gyreAng),
    vy: Math.cos(gyreAng),
    scale: 1.0,
  });

  let tries = 0;
  while (centers.length < continentCount && tries < 280) {
    tries++;
    const x = 0.17 + rand() * 0.66;
    const y = 0.18 + rand() * 0.64;
    if (Math.hypot((x - gyreX) * ASPECT_X, y - gyreY) < 0.25) continue;
    const minDist = continentCount >= 4 ? 0.28 : 0.36;
    if (centers.every((p) => Math.hypot((p.x - x) * ASPECT_X, p.y - y) > minDist)) {
      const group = centers.length + 1;
      centers.push({ x, y, group });
      const a = rand() * Math.PI * 2;
      const scale = (continentCount === 2 ? 0.52 : 0.36) + rand() * 0.34;
      plates.push({
        x,
        y,
        land: true,
        group,
        bias: 0.34 + rand() * 0.18,
        vx: Math.cos(a),
        vy: Math.sin(a),
        scale,
      });
      // Add 1 to 2 articulated companion peninsula sub-plates
      const subCount = 1 + (rand() < 0.6 ? 1 : 0);
      for (let s = 0; s < subCount; s++) {
        const sa = rand() * Math.PI * 2;
        const sr = 0.065 + rand() * 0.055;
        const sx = clampInterior(x + (Math.cos(sa) * sr) / ASPECT_X, 0.18);
        const sy = clampInterior(y + Math.sin(sa) * sr, 0.19);
        plates.push({
          x: sx,
          y: sy,
          land: true,
          group,
          bias: 0.24 + rand() * 0.14,
          vx: Math.cos(a + 0.4),
          vy: Math.sin(a + 0.4),
          scale: scale * (0.50 + rand() * 0.22),
        });
      }
      seeds.push({ x, y, area: scale * 0.07 });
    }
  }

  // Place explicit oceanic rift trenches midway between distinct continent centers so they separate cleanly!
  for (let i = 0; i < centers.length; i++) {
    for (let j = i + 1; j < centers.length; j++) {
      const mx = (centers[i].x + centers[j].x) * 0.5 + (rand() - 0.5) * 0.04;
      const my = (centers[i].y + centers[j].y) * 0.5 + (rand() - 0.5) * 0.04;
      const a = rand() * Math.PI * 2;
      plates.push({ x: mx, y: my, land: false, group: 0, bias: -0.52 - rand() * 0.16, vx: Math.cos(a), vy: Math.sin(a), scale: 0.62 });
    }
  }

  // Anchor outer oceanic basins near corners/edges so tectonic plates naturally pull away from walls
  const cornerOceans: Array<[number, number]> = [
    [0.04 + rand() * 0.06, 0.04 + rand() * 0.06],
    [0.90 + rand() * 0.06, 0.04 + rand() * 0.06],
    [0.04 + rand() * 0.06, 0.90 + rand() * 0.06],
    [0.90 + rand() * 0.06, 0.90 + rand() * 0.06],
  ];
  for (const [ox, oy] of cornerOceans) {
    const a = rand() * Math.PI * 2;
    plates.push({ x: ox, y: oy, land: false, group: 0, bias: -0.54 - rand() * 0.22, vx: Math.cos(a), vy: Math.sin(a), scale: 0.92 });
  }
  for (let i = 0; i < oceanCount; i++) {
    const a = rand() * Math.PI * 2;
    plates.push({
      x: 0.12 + rand() * 0.76,
      y: 0.12 + rand() * 0.76,
      land: false,
      group: 0,
      bias: -0.44 - rand() * 0.26,
      vx: Math.cos(a),
      vy: Math.sin(a),
      scale: 0.74 + rand() * 0.42,
    });
  }
  return { plates, seeds };
}

export { simulateWorld } from "./worldSimExtra";
