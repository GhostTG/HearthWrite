import { noise2D, random } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import { classifyBiome, simulateClimate } from "./worldClimate";
import { simulateGeopolitics } from "./worldGeopolitics";
import { buildRivers, rasterizeRivers, CHAMFER_INF } from "./worldRivers";
import { detectInlandLakes, erodeHeightfield } from "./worldErosion";
import type { LandmassSeed, WorldSimulation } from "./worldSimTypes";

export { BIOME_COLORS } from "./worldSimTypes";
export type { RiverPath, WorldSimulation } from "./worldSimTypes";

const SIM_CACHE = new Map<string, WorldSimulation>();
const MAX_SIM_CACHE = 8;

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
const ASPECT_X = 1.36;

function clampInterior(v: number, pad = 0.16): number {
  return Math.max(pad, Math.min(1 - pad, v));
}

function makeLobe(x: number, y: number, rx: number, ry: number, ang: number, weight: number): CratonLobe {
  return { x, y, rx, ry, cos: Math.cos(ang), sin: Math.sin(ang), weight };
}

function makeGulf(x: number, y: number, rx: number, ry: number, ang: number, depth: number): MarineGulf {
  return { x, y, rx, ry, cos: Math.cos(ang), sin: Math.sin(ang), depth };
}

function segmentFalloff(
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
function buildSingleContinentSkeleton(rand: () => number): SingleContinentSkeleton {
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

function buildTectonicPlates(rand: () => number): { plates: TectonicPlate[]; seeds: LandmassSeed[] } {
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

export function simulateWorld(
  seed: string,
  style: WorldStyle,
  cols: number,
  rows: number,
  W: number,
  H: number,
  climate: WorldClimate = "temperate",
  seaLevelMode: WorldSeaLevel = "balanced",
  droplets?: number,
): WorldSimulation {
  const dropCount = droplets ?? (style === "archipelago" ? 6000 : 12000);
  const key = `${seed}:${style}:${climate}:${seaLevelMode}:${cols}x${rows}:d${dropCount}:p3`;
  const cached = SIM_CACHE.get(key);
  if (cached) return cached;

  const rand = random(`${seed}:${style}:atlas-p4`);
  for (let i = 0; i < 8; i++) rand();
  const warpA = noise2D(`${seed}:warpA-p3`);
  const warpB = noise2D(`${seed}:warpB-p3`);
  const macroNoise = noise2D(`${seed}:macro-p3`);
  const detailNoise = noise2D(`${seed}:detail-p3`);
  const ridgeNoise = noise2D(`${seed}:ridge-p3`);
  const count = cols * rows;

  const rawHeights = new Float32Array(count);
  const ridges = new Float32Array(count);
  const biome = new Uint8Array(count);
  const seaDist = new Float32Array(count);

  const climateShift = (rand() - 0.5) * 0.22;
  const hemisphereFlip = rand() < 0.45;
  const baseOceanRatio =
    style === "single" ? 0.71 + (rand() - 0.5) * 0.05
      : style === "archipelago" ? 0.77 + (rand() - 0.5) * 0.05
        : style === "inland_sea" ? 0.66 + (rand() - 0.5) * 0.05
          : style === "coast" ? 0.52 + (rand() - 0.5) * 0.08
            : 0.69 + (rand() - 0.5) * 0.05;
  const seaDelta = seaLevelMode === "low" ? -0.065 : seaLevelMode === "high" ? 0.10 : 0;
  const oceanRatio = Math.max(0.28, Math.min(0.86, baseOceanRatio + seaDelta));

  // Style-specific organic tectonic skeletons
  const continentData = style === "continents" ? buildTectonicPlates(rand) : null;
  const singleSkeleton = style === "single" ? buildSingleContinentSkeleton(rand) : null;

  // Inland sea: asymmetric tilted basin with guaranteed non-circular eccentricity
  const basinCx = 0.44 + rand() * 0.12;
  const basinCy = 0.44 + rand() * 0.12;
  const basinAng = rand() * Math.PI;
  const basinCos = Math.cos(basinAng);
  const basinSin = Math.sin(basinAng);
  const basinRx = 0.155 + rand() * 0.045;
  const basinRy = basinRx * (0.56 + rand() * 0.14);
  const straitAngle = rand() * Math.PI * 2;
  const hasSecondStrait = rand() < 0.55;
  const straitAngle2 = straitAngle + Math.PI * (0.55 + rand() * 0.9);

  // Coast: arbitrary rotation angle (0 to 360 deg) + sweeping curve + deep estuary bay
  const coastAng = rand() * Math.PI * 2;
  const coastCos = Math.cos(coastAng);
  const coastSin = Math.sin(coastAng);
  const coastCurve = (rand() - 0.5) * 0.38;
  const coastBayOffset = (rand() - 0.5) * 0.36;

  // Archipelago: 22 to 34 discrete scattered volcanic & coral island kernels along 2-3 curved tectonic arcs
  const islands: Array<{ x: number; y: number; rx: number; ry: number; ang: number; peak: number }> = [];
  if (style === "archipelago") {
    const arcCount = 2 + Math.floor(rand() * 2);
    const totalIslands = 22 + Math.floor(rand() * 13);
    const arcs = Array.from({ length: arcCount }, () => ({
      cx: 0.24 + rand() * 0.52,
      cy: 0.24 + rand() * 0.52,
      ang: rand() * Math.PI,
      len: 0.26 + rand() * 0.26,
      bend: (rand() - 0.5) * 0.24,
    }));
    for (let m = 0; m < totalIslands; m++) {
      const arc = arcs[m % arcs.length];
      const t = (rand() - 0.5) * 2;
      const u = t * arc.len;
      const v = t * t * arc.bend + (rand() - 0.5) * 0.14;
      const ix = Math.max(0.14, Math.min(0.86, arc.cx + u * Math.cos(arc.ang) - v * Math.sin(arc.ang)));
      const iy = Math.max(0.14, Math.min(0.86, arc.cy + u * Math.sin(arc.ang) + v * Math.cos(arc.ang)));
      const isMajor = m < 5;
      islands.push({
        x: ix,
        y: iy,
        rx: isMajor ? 0.052 + rand() * 0.032 : 0.018 + rand() * 0.024,
        ry: isMajor ? 0.036 + rand() * 0.026 : 0.014 + rand() * 0.020,
        ang: rand() * Math.PI,
        peak: isMajor ? 0.72 + rand() * 0.25 : 0.46 + rand() * 0.34,
      });
    }
  }

  const offX = rand() * 24;
  const offY = rand() * 24;

  // 1. Multi-Scale Domain-Warped Tectonic Fractal Heightfield
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;

      // Two-stage recursive domain warp + fine coastal headland/fjord micro-warp for vast continental scale
      const qx = warpA(x * 2.5 + offX, y * 2.5 + offY, 3) * 0.175;
      const qy = warpA(x * 2.5 + offX + 5.2, y * 2.5 + offY + 1.3, 3) * 0.175;
      const wx =
        warpB((x + qx) * 4.1 + offX + 1.7, (y + qy) * 4.1 + offY + 9.2, 3) * 0.125 +
        detailNoise(x * 15 + offX, y * 15 + offY, 2) * 0.024 +
        detailNoise(x * 36 + offX + 2.2, y * 36 + offY + 5.9, 2) * 0.009;
      const wy =
        warpB((x + qx) * 4.1 + offX + 8.3, (y + qy) * 4.1 + offY + 2.8, 3) * 0.125 +
        detailNoise(x * 15 + offX + 4.1, y * 15 + offY + 6.7, 2) * 0.024 +
        detailNoise(x * 36 + offX + 7.4, y * 36 + offY + 1.8, 2) * 0.009;
      const px = x + wx;
      const py = y + wy;

      // Multi-octave continental FBM: macro structure + regional bays + intricate fine coastal fjords/skerries
      const fbm =
        macroNoise(px * 2.5 + offX, py * 2.5 + offY, 4) * 0.74 +
        detailNoise(px * 7.8 + offX + 3.1, py * 7.8 + offY + 7.2, 3) * 0.25 +
        detailNoise(px * 22.0 + offX + 1.9, py * 22.0 + offY + 4.4, 2) * 0.09 +
        detailNoise(px * 52.0 + offX + 6.3, py * 52.0 + offY + 2.7, 2) * 0.038;

      // Sweeping narrow tectonic mountain spines (sharp ridged multifractal cordilleras, never broad flat pillows)
      const r1 = 1 - Math.abs(ridgeNoise(px * 4.8 + offX + 2.1, py * 4.8 + offY + 6.3, 3));
      const r2 = 1 - Math.abs(ridgeNoise(px * 12.8 + offX + 9.4, py * 12.8 + offY + 3.2, 2));
      let ridgeMask =
        Math.pow(Math.max(0, r1 - 0.54) / 0.46, 2.35) * 0.86 +
        Math.pow(Math.max(0, r2 - 0.60) / 0.40, 2.3) * 0.26;

      let macro: number;

      if (style === "continents" && continentData) {
        let d1 = 9;
        let d2 = 9;
        let p1 = continentData.plates[0];
        let p2 = continentData.plates[0];
        for (const pl of continentData.plates) {
          const d = Math.hypot((px - pl.x) * ASPECT_X * 0.88, py - pl.y) / pl.scale;
          if (d < d1) {
            d2 = d1;
            p2 = p1;
            d1 = d;
            p1 = pl;
          } else if (d < d2) {
            d2 = d;
            p2 = pl;
          }
        }
        const edgeGap = d2 - d1;
        const plateBlend = Math.min(1, edgeGap / 0.16);
        macro = p1.bias * (0.45 + plateBlend * 0.55) + p2.bias * (1 - plateBlend) * 0.45;
        // Convergent mountain uplift along colliding plate boundaries or internal continent sutures
        const isCoastCollision = p1.land !== p2.land && edgeGap < 0.11;
        const isInternalSuture = p1.land && p2.land && p1.group === p2.group && edgeGap < 0.08;
        const collision = isCoastCollision
          ? (1 - edgeGap / 0.11) * 0.24
          : isInternalSuture
            ? (1 - edgeGap / 0.08) * 0.16
            : 0;
        if (isCoastCollision || isInternalSuture) {
          ridgeMask = Math.min(1.1, ridgeMask * (1 + collision * 3.2) + (r1 > 0.68 ? collision * 0.65 : 0));
        }
        // Broad warped ocean basin between DIFFERENT continent groups (varied width, never a uniform canal!)
        const riftWarp = 0.21 + macroNoise(px * 3.4 + offX, py * 3.4 + offY, 2) * 0.09;
        const rift =
          p1.land && p2.land && p1.group !== p2.group && edgeGap < riftWarp
            ? Math.pow(1 - edgeGap / riftWarp, 1.25) * 1.28
            : 0;
        macro = macro + collision - rift;
      } else if (style === "single" && singleSkeleton) {
        // Evaluate articulated multi-craton continental skeleton (soft-max union of lobes + peninsulas - gulfs)
        let bestLobe = -0.72;
        let secondLobe = -0.72;
        for (const lb of singleSkeleton.lobes) {
          const dx = (px - lb.x) * ASPECT_X;
          const dy = py - lb.y;
          const u = dx * lb.cos + dy * lb.sin;
          const v = -dx * lb.sin + dy * lb.cos;
          const d = Math.hypot(u / lb.rx, v / lb.ry);
          const val = lb.weight - Math.pow(d, 1.68) * 0.82;
          if (val > bestLobe) {
            secondLobe = bestLobe;
            bestLobe = val;
          } else if (val > secondLobe) {
            secondLobe = val;
          }
        }
        // Smooth tectonic fusion where adjacent craton lobes overlap
        const blendBonus = secondLobe > -0.35 ? Math.max(0, 0.13 - Math.abs(bestLobe - secondLobe) * 0.55) : 0;
        let field = bestLobe + blendBonus;

        for (const pen of singleSkeleton.peninsulas) {
          const pf = segmentFalloff(px, py, pen.x0, pen.y0, pen.x1, pen.y1, pen.w0, pen.w1);
          if (pf > 0) {
            const pVal = -0.22 + pf * (pen.weight + 0.24);
            if (pVal > field) field = pVal + Math.max(0, field + 0.25) * 0.18;
            else field += pf * 0.11;
          }
        }

        // Subtract tectonic rift gulfs / marginal seas
        for (const gf of singleSkeleton.gulfs) {
          const dx = (px - gf.x) * ASPECT_X;
          const dy = py - gf.y;
          const u = dx * gf.cos + dy * gf.sin;
          const v = -dx * gf.sin + dy * gf.cos;
          const d = Math.hypot(u / gf.rx, v / gf.ry);
          if (d < 1.35) {
            field -= Math.pow(1 - d / 1.35, 1.35) * gf.depth;
          }
        }

        // Focus mountain spines along tectonic craton collision sutures (modulating sharp ridges, NOT a wide plateau!)
        let sutureBoost = 0;
        for (const sut of singleSkeleton.sutures) {
          const sf = segmentFalloff(px, py, sut.x0, sut.y0, sut.x1, sut.y1, sut.width * 0.82, sut.width * 0.65);
          if (sf > 0) {
            field += sf * sut.uplift * 0.20;
            if (sf > sutureBoost) sutureBoost = sf;
          }
        }
        const sharpSpine = Math.pow(Math.max(0, r1 - 0.48) / 0.52, 2.1);
        ridgeMask = Math.min(1.1, ridgeMask * (0.55 + sutureBoost * 1.15) + sutureBoost * sharpSpine * 0.55);

        macro = field;
      } else if (style === "archipelago") {
        let bestIsl = -0.65;
        for (const isl of islands) {
          const dx = px - isl.x;
          const dy = py - isl.y;
          const u = dx * Math.cos(isl.ang) + dy * Math.sin(isl.ang);
          const v = -dx * Math.sin(isl.ang) + dy * Math.cos(isl.ang);
          const dist = Math.hypot(u / isl.rx, v / isl.ry);
          if (dist < 1.9) {
            const val = isl.peak * (1 - Math.pow(dist / 1.45, 1.6)) - 0.12;
            if (val > bestIsl) bestIsl = val;
          }
        }
        const coveDetail = detailNoise(px * 16.0 + offX, py * 16.0 + offY, 3) * 0.22;
        macro = bestIsl + coveDetail;
      } else if (style === "inland_sea") {
        // Warped, asymmetric, tilted Mediterranean-style inland sea with deep outer gulfs & straits
        const dx = px - basinCx;
        const dy = py - basinCy;
        const u = (dx * basinCos + dy * basinSin) / (basinRx * 1.12);
        const v = (-dx * basinSin + dy * basinCos) / (basinRy * 0.78);
        const r = Math.hypot(u, v);
        const ang = Math.atan2(v, u);
        const outerBays = Math.sin(ang * 2 + offX) * 0.36 + Math.cos(ang * 3 + offY) * 0.30;
        const basinCut = r < 1.08 ? -1.88 * Math.pow(1 - r / 1.08, 1.05) : 0;
        const landRim = 0.44 - Math.max(0, r - 1.12) * 0.66 + outerBays;
        const aDiff1 = Math.abs(Math.atan2(Math.sin(ang - straitAngle), Math.cos(ang - straitAngle)));
        const strait1 = aDiff1 < 0.28 ? Math.cos((aDiff1 / 0.28) * (Math.PI / 2)) * 0.58 : 0;
        const aDiff2 = hasSecondStrait ? Math.abs(Math.atan2(Math.sin(ang - straitAngle2), Math.cos(ang - straitAngle2))) : 9;
        const strait2 = aDiff2 < 0.20 ? Math.cos((aDiff2 / 0.20) * (Math.PI / 2)) * 0.44 : 0;
        macro = landRim + basinCut - strait1 - strait2;
      } else {
        // "coast": arbitrarily angled sweeping continental coastline + deep estuary gulf + offshore island chain
        const dx = px - 0.5;
        const dy = py - 0.5;
        const along = dx * coastCos + dy * coastSin;
        const across = -dx * coastSin + dy * coastCos + along * along * coastCurve;
        const bayCut = Math.exp(-Math.pow((along - coastBayOffset) / 0.14, 2) - Math.pow((across + 0.04) / 0.16, 2)) * 0.42;
        const shelf = 0.09 - across * 1.15 - bayCut;
        const offshore =
          across > 0.08 && across < 0.42
            ? Math.max(0, detailNoise(px * 12.0 + offX, py * 12.0 + offY, 3) - 0.15) * 0.64
            : 0;
        macro = shelf + offshore;
      }

      const totalRidge = Math.min(1, ridgeMask);
      const fbmWeight = style === "archipelago" ? 0.15 : style === "continents" ? 0.46 : style === "single" ? 0.46 : 0.72;
      rawHeights[k] = macro + fbm * fbmWeight + totalRidge * 0.19;
      ridges[k] = totalRidge;
    }
  }

  // 2. Percentile sea-level calibration on UNMASKED interior geography, followed by organic outer ocean fade
  const samples: number[] = [];
  const stride = Math.max(1, Math.floor(count / 2400));
  for (let k = 0; k < count; k += stride) samples.push(rawHeights[k]);
  samples.sort((a, b) => a - b);
  const seaLevel = samples[Math.min(samples.length - 1, Math.floor(samples.length * oceanRatio))];
  const maxLand = Math.max(0.15, samples[samples.length - 1] - seaLevel);
  const maxDepth = Math.max(0.15, seaLevel - samples[0]);

  const heights = new Float32Array(count);
  for (let j = 0; j < rows; j++) {
    const y = j / rows;
    for (let i = 0; i < cols; i++) {
      const x = i / cols;
      const k = j * cols + i;
      const rel = rawHeights[k] - seaLevel;
      let h: number;
      if (rel >= 0) {
        // Continental hypsometric curve: broad lowland plains & rolling basins, rising sharply along tectonic cordilleras
        const norm = Math.min(1, rel / maxLand);
        const plainsBase =
          norm < 0.64
            ? 0.015 + (norm / 0.64) * 0.155
            : 0.17 + Math.pow((norm - 0.64) / 0.36, 1.48) * 0.55;
        const alpineBelt = Math.max(0, norm - 0.42) / 0.58;
        h = Math.min(1, plainsBase + ridges[k] * alpineBelt * 0.40);
      } else {
        h = -Math.min(1, -rel / maxDepth);
      }

      if (style !== "coast") {
        const wEdgeX = warpA(x * 4.2 + offX + 3.7, y * 4.2 + offY + 8.1, 2) * 0.056;
        const wEdgeY = warpA(x * 4.2 + offX + 9.1, y * 4.2 + offY + 2.4, 2) * 0.056;
        const sx = Math.abs((x + wEdgeX - 0.5) * 2.02);
        const sy = Math.abs((y + wEdgeY - 0.5) * 2.04);
        const superE = Math.pow(sx * sx * sx * sx + sy * sy * sy * sy, 0.25);
        if (superE > 0.73) {
          const t = (superE - 0.73) / 0.27;
          const marginCoves = Math.max(0, detailNoise(x * 9.5 + offX + 4.2, y * 9.5 + offY + 1.8, 2) + 0.15) * 0.26 * t;
          h -= Math.pow(t, 1.52) * 1.48 + marginCoves;
        }
        const hardRim = Math.max(Math.abs(x - 0.5) * 2, Math.abs(y - 0.5) * 2);
        if (hardRim > 0.93) {
          h = Math.min(h, -0.18 - (hardRim - 0.93) * 6);
        }
      }
      heights[k] = Math.max(-1, Math.min(1, h));
    }
  }

  // 3. Droplet Hydraulic Erosion (carves valleys, ridges, alluvial fans)
  erodeHeightfield(heights, cols, rows, `${seed}:${style}`, dropCount);

  // 4. Priority-Flood Inland Lake Detection
  const lakeMask = detectInlandLakes(heights, cols, rows);

  // 5. Causal 2D Prevailing-Wind, Orographic Rain-Shadow & Regional Latitude Climate
  const { temp, moisture } = simulateClimate(
    heights,
    ridges,
    lakeMask,
    cols,
    rows,
    climate,
    climateShift,
    warpA,
    macroNoise,
    detailNoise,
    style,
    hemisphereFlip,
  );

  // 6. Sea-distance Chamfer field (ocean shelf & coastal bathymetry)
  const INF = CHAMFER_INF;
  for (let k = 0; k < count; k++) seaDist[k] = heights[k] >= 0 ? 0 : INF;
  for (let j = 1; j < rows - 1; j++) {
    for (let i = 1; i < cols - 1; i++) {
      const k = j * cols + i;
      if (seaDist[k] === 0) continue;
      seaDist[k] = Math.min(seaDist[k], seaDist[k - 1] + 1, seaDist[k - cols] + 1, seaDist[k - cols - 1] + 1.41);
    }
  }
  for (let j = rows - 2; j >= 1; j--) {
    for (let i = cols - 2; i >= 1; i--) {
      const k = j * cols + i;
      if (seaDist[k] === 0) continue;
      seaDist[k] = Math.min(seaDist[k], seaDist[k + 1] + 1, seaDist[k + cols] + 1, seaDist[k + cols + 1] + 1.41);
    }
  }

  // 7. Rivers + Riparian Floodplains
  const rivers = buildRivers(seed, style, cols, rows, W, H, heights, count);
  const { riverMask, riparian } = rasterizeRivers(rivers, cols, rows, W, H, heights, count);

  // 8. Final Biome classification (incorporating diffused riparian & lake basin moisture into sim.moisture!)
  for (let k = 0; k < count; k++) {
    const h = heights[k];
    if (h < 0) {
      biome[k] = 0;
      continue;
    }
    const m = Math.min(1, moisture[k] + riparian[k] * 0.32 + lakeMask[k] * 0.30);
    moisture[k] = m;
    biome[k] = classifyBiome(h, temp[k], m);
  }

  // 9. Causal Cost-Surface Political Realms, Natural Capitals & Trade Corridors
  const { realms, capitals, tradeRoutes } = simulateGeopolitics(
    heights,
    ridges,
    temp,
    moisture,
    biome,
    riverMask,
    lakeMask,
    riparian,
    cols,
    rows,
    W,
    H,
    rand,
  );

  const landmasses: LandmassSeed[] =
    continentData
      ? continentData.seeds
      : singleSkeleton
        ? [{ x: singleSkeleton.centerX, y: singleSkeleton.centerY, area: 0.32 }]
        : style === "archipelago"
          ? islands.slice(0, 8).map((a) => ({ x: a.x, y: a.y, area: 0.03 }))
          : style === "inland_sea"
            ? [{ x: basinCx, y: basinCy, area: 0.16 }]
            : [{ x: 0.5 - coastSin * 0.24, y: 0.5 + coastCos * 0.24, area: 0.28 }];

  const result: WorldSimulation = {
    cols,
    rows,
    heights,
    ridges,
    temp,
    moisture,
    biome,
    realms,
    seaDist,
    riverMask,
    lakeMask,
    riparian,
    rivers,
    landmasses,
    capitals,
    tradeRoutes,
  };
  if (SIM_CACHE.size >= MAX_SIM_CACHE) {
    const first = SIM_CACHE.keys().next().value;
    if (first !== undefined) SIM_CACHE.delete(first);
  }
  SIM_CACHE.set(key, result);
  return result;
}
