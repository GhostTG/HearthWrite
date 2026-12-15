import {
  resolveBadgeMeta,
  type BadgeEmblemId,
  type BadgeFxMode,
  type BadgeLine,
  type BadgeShape,
  type BadgeSymbolKey,
  type BadgeTier,
} from "./badgeSymbols";

interface MetalPalette {
  goldHi: string;
  goldMid: string;
  goldLo: string;
  goldDeep: string;
  accentHi: string;
  accentMid: string;
  accentLo: string;
  accentDeep: string;
  stroke: string;
  wellCenter: string;
  wellEdge: string;
  coreHi: string;
  coreMid: string;
  coreLo: string;
  rimGlow: string;
  engrave: string;
}

const METAL_PALETTES: Record<1 | 2 | 3 | 4, MetalPalette> = {
  // T1 Stamped Bronze — warm burnished walnut-bronze
  1: {
    goldHi: "#deb68e",
    goldMid: "#a67148",
    goldLo: "#663e22",
    goldDeep: "#361d0e",
    accentHi: "#cca078",
    accentMid: "#8f5a36",
    accentLo: "#522e16",
    accentDeep: "#291408",
    stroke: "#2e160a",
    wellCenter: "#26140d",
    wellEdge: "#110804",
    coreHi: "#f5d7b3",
    coreMid: "#c77d48",
    coreLo: "#753c18",
    rimGlow: "#c77d48",
    engrave: "#d4a67d",
  },
  // T2 Engraved Silver — warm pewter-silver (never cold blue-gray)
  2: {
    goldHi: "#f5ede4",
    goldMid: "#bfb0a2",
    goldLo: "#75675c",
    goldDeep: "#382f29",
    accentHi: "#e6d8cc",
    accentMid: "#9c8d80",
    accentLo: "#5c5047",
    accentDeep: "#2b241f",
    stroke: "#2e251f",
    wellCenter: "#261c18",
    wellEdge: "#110c0a",
    coreHi: "#fff7ed",
    coreMid: "#d4a16a",
    coreLo: "#82552b",
    rimGlow: "#e0c4a4",
    engrave: "#e0d2c3",
  },
  // T3 Forged Gold — satin heirloom antique gold
  3: {
    goldHi: "#f7e3b2",
    goldMid: "#d4a65a",
    goldLo: "#96682c",
    goldDeep: "#4a2c0e",
    accentHi: "#ebd08f",
    accentMid: "#b88435",
    accentLo: "#734a16",
    accentDeep: "#382107",
    stroke: "#331c08",
    wellCenter: "#2e1b0f",
    wellEdge: "#120904",
    coreHi: "#fff7cc",
    coreMid: "#eb9e42",
    coreLo: "#9c4d14",
    rimGlow: "#eab854",
    engrave: "#ebd08f",
  },
  // T4 Sovereign Ember — dual-metal satin Imperial Gold + Forged Ember-Copper
  4: {
    goldHi: "#f7e3b2",
    goldMid: "#d4a65a",
    goldLo: "#96682c",
    goldDeep: "#4a2c0e",
    accentHi: "#e8a77b",
    accentMid: "#b85830",
    accentLo: "#702b14",
    accentDeep: "#331006",
    stroke: "#331507",
    wellCenter: "#3b170c",
    wellEdge: "#0d0301",
    coreHi: "#ffffff",
    coreMid: "#f28330",
    coreLo: "#b8340c",
    rimGlow: "#ff9c47",
    engrave: "#e3bc78",
  },
};

const LOCKED_PALETTE: MetalPalette = {
  goldHi: "#8c7c72",
  goldMid: "#5e514a",
  goldLo: "#3b322d",
  goldDeep: "#1f1916",
  accentHi: "#75675f",
  accentMid: "#4d423c",
  accentLo: "#2e2622",
  accentDeep: "#171210",
  stroke: "#1c1613",
  wellCenter: "#1e1714",
  wellEdge: "#0f0b09",
  coreHi: "#9e8f85",
  coreMid: "#695c54",
  coreLo: "#3b322d",
  rimGlow: "#695c54",
  engrave: "#75675f",
};

const CX = 180;
const CY = 180;

function polar(cx: number, cy: number, r: number, deg: number): [number, number] {
  const rad = ((deg - 90) * Math.PI) / 180;
  return [+(cx + r * Math.cos(rad)).toFixed(2), +(cy + r * Math.sin(rad)).toFixed(2)];
}

function polyArr(cx: number, cy: number, r: number, sides: number, offsetDeg = 0): Array<[number, number]> {
  return Array.from({ length: sides }, (_, i) => polar(cx, cy, r, offsetDeg + (360 / sides) * i));
}

function polyPoints(cx: number, cy: number, r: number, sides: number, offsetDeg = 0): string {
  return polyArr(cx, cy, r, sides, offsetDeg)
    .map((p) => `${p[0]},${p[1]}`)
    .join(" ");
}

function guillochePath(cx: number, cy: number, rBase: number, amp: number, petals: number, steps = 180, phase = 0): string {
  let d = "";
  for (let i = 0; i <= steps; i++) {
    const t = (i / steps) * Math.PI * 2;
    const r = rBase + amp * Math.sin(petals * t + phase);
    d += `${i === 0 ? "M" : "L"}${(cx + r * Math.cos(t)).toFixed(2)},${(cy + r * Math.sin(t)).toFixed(2)}`;
  }
  return `${d}Z`;
}

function tickMarks(
  cx: number,
  cy: number,
  rIn: number,
  rOut: number,
  count: number,
  majorEvery: number,
  majorOut: number,
  color: string,
  opacity: number
): string {
  let out = "";
  for (let i = 0; i < count; i++) {
    const deg = (360 / count) * i;
    const isMaj = i % majorEvery === 0;
    const [x1, y1] = polar(cx, cy, rIn, deg);
    const [x2, y2] = polar(cx, cy, isMaj ? majorOut : rOut, deg);
    out += `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${color}" stroke-width="${isMaj ? 1.1 : 0.55}" stroke-opacity="${isMaj ? opacity * 1.45 : opacity}" stroke-linecap="round"/>`;
  }
  return out;
}

function starGlint(cx: number, cy: number, r: number, color = "#fff6cc", opacity = 0.9): string {
  const s = r * 0.2;
  return `<g opacity="${opacity}"><path d="M${cx},${cy - r} Q${cx + s * 0.5},${cy - s * 0.5} ${cx + r},${cy} Q${cx + s * 0.5},${cy + s * 0.5} ${cx},${cy + r} Q${cx - s * 0.5},${cy + s * 0.5} ${cx - r},${cy} Q${cx - s * 0.5},${cy - s * 0.5} ${cx},${cy - r} Z" fill="${color}"/><circle cx="${cx}" cy="${cy}" r="${r * 0.22}" fill="#ffffff"/></g>`;
}

interface Pt2 {
  sx: number;
  sy: number;
  depth?: number;
}

function ptsToPath(pts: Pt2[], close = true): string {
  return pts.map((p, i) => `${i === 0 ? "M" : "L"}${p.sx},${p.sy}`).join(" ") + (close ? " Z" : "");
}

function projectStraight3D(x: number, y: number, z: number, cx: number, cy: number, tiltXDeg = 26, fov = 520): Pt2 {
  const rx = (tiltXDeg * Math.PI) / 180;
  const y2 = y * Math.cos(rx) + z * Math.sin(rx);
  const z2 = -y * Math.sin(rx) + z * Math.cos(rx);
  const scale = fov / (fov - z2);
  return { sx: +(cx + x * scale).toFixed(2), sy: +(cy - y2 * scale).toFixed(2), depth: z2 };
}

// ============================================================================
// PER-LINE CENTER-WELL ENGRAVING PATTERNS (ESCALATING BY TIER)
// ============================================================================
function renderWellPattern(line: BadgeLine, p: MetalPalette, tier: 1 | 2 | 3 | 4, locked: boolean): string {
  if (locked || tier === 1) {
    return `<circle cx="${CX}" cy="${CY}" r="66" fill="none" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="0.18"/>`;
  }
  const op = tier === 2 ? 0.2 : tier === 3 ? 0.28 : 0.34;
  if (line === "hearthside") {
    return `
      <path d="${guillochePath(CX, CY, 67, 7, 16, 180, 0)}" fill="none" stroke="${p.engrave}" stroke-width="0.85" stroke-opacity="${op}"/>
      ${tier >= 3 ? `<path d="${guillochePath(CX, CY, 53, 5.5, 12, 160, Math.PI / 12)}" fill="none" stroke="${p.engrave}" stroke-width="0.7" stroke-opacity="${op * 0.78}"/>` : ""}
      ${tier >= 3 ? tickMarks(CX, CY, 73, 77, 60, 5, 79, p.engrave, op * 0.85) : ""}
    `;
  }
  if (line === "hearthwright") {
    let lines = "";
    for (let k = -80; k <= 80; k += 18) {
      lines += `<line x1="${CX + k - 84}" y1="${CY - 84}" x2="${CX + k + 84}" y2="${CY + 84}" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="${op * 0.78}"/>`;
      lines += `<line x1="${CX + k + 84}" y1="${CY - 84}" x2="${CX + k - 84}" y2="${CY + 84}" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="${op * 0.72}"/>`;
    }
    return `${lines}<circle cx="${CX}" cy="${CY}" r="72" fill="none" stroke="${p.engrave}" stroke-width="0.85" stroke-opacity="${op}"/>`;
  }
  if (line === "lds") {
    let hexes = "";
    const r = 13;
    const dx = r * 1.5;
    const dy = r * Math.sqrt(3);
    for (let col = -5; col <= 5; col++) {
      for (let row = -5; row <= 5; row++) {
        const hx = CX + col * dx;
        const hy = CY + row * dy + (Math.abs(col) % 2 === 1 ? dy / 2 : 0);
        if ((hx - CX) ** 2 + (hy - CY) ** 2 < 78 * 78) {
          hexes += `<polygon points="${polyPoints(hx, hy, r, 6, 30)}" fill="none" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="${op * 0.82}"/>`;
        }
      }
    }
    return `${hexes}${tier >= 3 ? tickMarks(CX, CY, 71, 76, 36, 3, 79, p.engrave, op) : ""}`;
  }
  if (line === "laurel") {
    let petals = "";
    for (let i = 0; i < 12; i++) {
      const [px, py] = polar(CX, CY, 42, i * 30);
      petals += `<circle cx="${px}" cy="${py}" r="30" fill="none" stroke="${p.engrave}" stroke-width="0.68" stroke-opacity="${op * 0.85}"/>`;
    }
    return `${petals}<circle cx="${CX}" cy="${CY}" r="72" fill="none" stroke="${p.engrave}" stroke-width="0.8" stroke-opacity="${op}"/>`;
  }
  // community / prompts
  let cords = "";
  for (let i = 0; i < 16; i++) {
    const [x1, y1] = polar(CX, CY, 62, i * 22.5);
    cords += `<circle cx="${x1}" cy="${y1}" r="10.5" fill="none" stroke="${p.engrave}" stroke-width="0.72" stroke-opacity="${op * 0.85}"/>`;
  }
  return `${cords}<circle cx="${CX}" cy="${CY}" r="73" fill="none" stroke="${p.engrave}" stroke-width="0.75" stroke-opacity="${op}"/><circle cx="${CX}" cy="${CY}" r="50" fill="none" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="${op * 0.8}"/>`;
}

// ============================================================================
// GEOMETRICALLY EXACT UNIFIED SATIN OUTER FRAMES (4-TIER PROGRESSION)
// ============================================================================
function renderOuterFrame(uid: string, shape: BadgeShape, p: MetalPalette, tier: 1 | 2 | 3 | 4, locked: boolean): string {
  const effectiveTier = locked ? 1 : tier;
  const bezelFill = effectiveTier === 4 ? `url(#${uid}-accent)` : `url(#${uid}-gold)`;
  const accentFill = effectiveTier === 4 ? `url(#${uid}-gold)` : `url(#${uid}-accent)`;

  if (shape === "circle") {
    if (effectiveTier === 1) {
      return `
        <circle cx="${CX}" cy="${CY}" r="94" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
        <circle cx="${CX}" cy="${CY}" r="86" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.75"/>
      `;
    }
    if (effectiveTier === 2) {
      return `
        <g filter="url(#${uid}-soft-lift)">
          <polygon points="156,82 180,52 204,82" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.95"/>
          <polygon points="156,278 204,278 180,308" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.95"/>
        </g>
        <circle cx="${CX}" cy="${CY}" r="102" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
        <circle cx="${CX}" cy="${CY}" r="93" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.8"/>
        ${tickMarks(CX, CY, 94.5, 100, 60, 5, 101, p.stroke, 0.38)}
      `;
    }
    // T3 Gold & T4 Sovereign Ember — True Concentric Radial Foundry Collar
    const arcSector = (rIn: number, rOut: number, d1: number, d2: number) => {
      const [x1, y1] = polar(CX, CY, rOut, d1);
      const [x2, y2] = polar(CX, CY, rOut, d2);
      const [x3, y3] = polar(CX, CY, rIn, d2);
      const [x4, y4] = polar(CX, CY, rIn, d1);
      return `M${x1},${y1} A${rOut},${rOut} 0 0,1 ${x2},${y2} L${x3},${y3} A${rIn},${rIn} 0 0,0 ${x4},${y4} Z`;
    };
    const rCollar = effectiveTier === 4 ? 128 : 119;
    let details = "";
    for (let i = 0; i < 8; i++) {
      const d1 = -22.5 + i * 45;
      const d2 = d1 + 45;
      const mid = (d1 + d2) / 2;
      if (i % 2 === 1) {
        if (effectiveTier === 4) {
          details += `<path d="${arcSector(110, 121, d1 + 10, d2 - 10)}" fill="#170602" stroke="${p.engrave}" stroke-width="0.75" stroke-opacity="0.7"/>`;
        }
      } else {
        const isVert = i === 0 || i === 4;
        const rPeak = effectiveTier === 4 ? (isVert ? 156 : 146) : isVert ? 140 : 132;
        const span = isVert ? 14 : 12;
        const [a1, a2] = [polar(CX, CY, rCollar - 1, mid - span), polar(CX, CY, rCollar - 1, mid + span)];
        const [b1, b2] = [polar(CX, CY, 102, mid - span - 1.5), polar(CX, CY, 102, mid + span + 1.5)];
        const peak = polar(CX, CY, rPeak, mid);
        const gemA = polar(CX, CY, 113, mid);
        const gemB = polar(CX, CY, rPeak - 16, mid);
        const gemL = polar(CX, CY, (113 + rPeak - 16) / 2, mid - 4);
        const gemR = polar(CX, CY, (113 + rPeak - 16) / 2, mid + 4);
        details += `
          <path d="M${b1[0]},${b1[1]} L${a1[0]},${a1[1]} L${peak[0]},${peak[1]} L${a2[0]},${a2[1]} L${b2[0]},${b2[1]} A102,102 0 0,0 ${b1[0]},${b1[1]} Z"
            fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.95"/>
          <polygon points="${gemA[0]},${gemA[1]} ${gemL[0]},${gemL[1]} ${gemB[0]},${gemB[1]} ${gemR[0]},${gemR[1]}"
            fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.7"/>
        `;
      }
    }
    return `
      ${effectiveTier === 4 ? `<circle cx="${CX}" cy="${CY}" r="140" fill="none" stroke="${accentFill}" stroke-width="1.4" stroke-opacity="0.55" stroke-dasharray="16 8 3 8"/>` : ""}
      <circle cx="${CX}" cy="${CY}" r="${rCollar}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/>
      <circle cx="${CX}" cy="${CY}" r="${rCollar - 4}" fill="url(#${uid}-recess)" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="0.5"/>
      <g filter="url(#${uid}-soft-lift)">${details}</g>
      <circle cx="${CX}" cy="${CY}" r="102" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
      <circle cx="${CX}" cy="${CY}" r="94" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.8"/>
      <circle cx="${CX}" cy="${CY}" r="89" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.75"/>
      ${tickMarks(CX, CY, 94.5, 100, 60, 5, 101, p.stroke, 0.4)}
    `;
  }

  if (shape === "hex") {
    if (effectiveTier === 1) {
      return `
        <polygon points="${polyPoints(CX, CY, 96, 6, 0)}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
        <polygon points="${polyPoints(CX, CY, 88, 6, 0)}" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.75"/>
      `;
    }
    if (effectiveTier === 2) {
      const topY = CY - 104;
      const botY = CY + 104;
      return `
        <g filter="url(#${uid}-soft-lift)">
          <polygon points="${CX - 26},${topY + 15} ${CX},${topY - 22} ${CX + 26},${topY + 15}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.95"/>
          <polygon points="${CX - 26},${botY - 15} ${CX + 26},${botY - 15} ${CX},${botY + 22}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.95"/>
        </g>
        <polygon points="${polyPoints(CX, CY, 104, 6, 0)}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
        <polygon points="${polyPoints(CX, CY, 94, 6, 0)}" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.8"/>
      `;
    }
    const R = effectiveTier === 4 ? 126 : 118;
    const xWall = +(R * Math.cos(Math.PI / 6)).toFixed(2);
    const yHalf = R / 2;
    const dxFlange = effectiveTier === 4 ? 26 : 18;
    const dySlope = +(dxFlange * Math.tan(Math.PI / 6)).toFixed(2);
    const sideGuard = (dir: number) => {
      const x0 = CX + dir * xWall;
      const x1 = CX + dir * (xWall + dxFlange);
      const xIn = CX + dir * (xWall + dxFlange - 8);
      return `
        <polygon points="${x0},${CY - yHalf} ${x1},${CY - yHalf + dySlope} ${x1},${CY + yHalf - dySlope} ${x0},${CY + yHalf}"
          fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.95"/>
        ${effectiveTier === 4 ? `<polygon points="${x0},${CY - yHalf + 10} ${xIn},${CY - yHalf + dySlope + 6} ${xIn},${CY + yHalf - dySlope - 6} ${x0},${CY + yHalf - 10}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.8"/>` : ""}
        <polygon points="${CX + dir * (xWall + dxFlange * 0.46)},${CY - 10} ${CX + dir * (xWall + dxFlange * 0.72)},${CY} ${CX + dir * (xWall + dxFlange * 0.46)},${CY + 10} ${CX + dir * (xWall + dxFlange * 0.2)},${CY}"
          fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.7"/>
      `;
    };
    const topApexY = CY - R;
    const botApexY = CY + R;
    const gHalf = 34;
    const gDrop = +(gHalf * Math.tan(Math.PI / 6)).toFixed(2);
    const peakRise = effectiveTier === 4 ? 32 : 24;
    return `
      <polygon points="${polyPoints(CX, CY, R, 6, 0)}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/>
      <polygon points="${polyPoints(CX, CY, R - 5, 6, 0)}" fill="url(#${uid}-recess)" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="0.55"/>
      <g filter="url(#${uid}-soft-lift)">
        ${sideGuard(-1)}${sideGuard(1)}
        <polygon points="${CX - gHalf},${topApexY + gDrop} ${CX},${topApexY - peakRise} ${CX + gHalf},${topApexY + gDrop} ${CX},${topApexY}"
          fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.95"/>
        <polygon points="${CX},${topApexY - peakRise + 9} ${CX + 8},${topApexY - 3} ${CX},${topApexY + 6} ${CX - 8},${topApexY - 3}"
          fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.7"/>
        <polygon points="${CX - gHalf},${botApexY - gDrop} ${CX},${botApexY} ${CX + gHalf},${botApexY - gDrop} ${CX},${botApexY + peakRise}"
          fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.95"/>
        <polygon points="${CX},${botApexY - 6} ${CX + 8},${botApexY + 3} ${CX},${botApexY + peakRise - 9} ${CX - 8},${botApexY + 3}"
          fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.7"/>
      </g>
      <polygon points="${polyPoints(CX, CY, 104, 6, 0)}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
      <polygon points="${polyPoints(CX, CY, 96, 6, 0)}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.8"/>
      <polygon points="${polyPoints(CX, CY, 91, 6, 0)}" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.75"/>
    `;
  }

  // Octagon (Strict 45° Jeweler Setting)
  if (effectiveTier === 1) {
    return `
      <polygon points="${polyPoints(CX, CY, 96, 8, 22.5)}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
      <polygon points="${polyPoints(CX, CY, 88, 8, 22.5)}" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.75"/>
    `;
  }
  const yFace = +(104 * Math.cos(Math.PI / 8)).toFixed(2);
  const xHalf = +(104 * Math.sin(Math.PI / 8)).toFixed(2);
  const topY = +(CY - yFace).toFixed(2);
  const botY = +(CY + yFace).toFixed(2);

  if (effectiveTier === 2) {
    return `
      <g filter="url(#${uid}-soft-lift)">
        <polygon points="${CX - xHalf + 4},${topY} ${CX},${topY - 26} ${CX + xHalf - 4},${topY}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.95"/>
        <polygon points="${CX - xHalf + 4},${botY} ${CX + xHalf - 4},${botY} ${CX},${botY + 26}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.95"/>
      </g>
      <polygon points="${polyPoints(CX, CY, 104, 8, 22.5)}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
      <polygon points="${polyPoints(CX, CY, 94, 8, 22.5)}" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.8"/>
    `;
  }

  const rOuterOct = effectiveTier === 4 ? 130 : 122;
  let claws = "";
  if (effectiveTier === 4) {
    for (let i = 0; i < 8; i++) {
      const deg = 22.5 + i * 45;
      const [pA, pB, pC, pD, pE] = [
        polar(CX, CY, 102, deg - 4.8),
        polar(CX, CY, 130, deg - 2.8),
        polar(CX, CY, 139, deg),
        polar(CX, CY, 130, deg + 2.8),
        polar(CX, CY, 102, deg + 4.8),
      ];
      claws += `<polygon points="${pA[0]},${pA[1]} ${pB[0]},${pB[1]} ${pC[0]},${pC[1]} ${pD[0]},${pD[1]} ${pE[0]},${pE[1]}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.85"/>`;
    }
  }
  const vMid = polyArr(CX, CY, effectiveTier === 4 ? 116 : 112, 8, 22.5);
  let octLaurels = "";
  for (const faceIdx of [0, 1, 2, 4, 5, 6]) {
    const a = vMid[faceIdx];
    const b = vMid[(faceIdx + 1) % 8];
    const isRight = faceIdx <= 2;
    const start = isRight ? b : a;
    const end = isRight ? a : b;
    const angleDeg = (Math.atan2(end[1] - start[1], end[0] - start[0]) * 180) / Math.PI + 90;
    for (const t of [0.22, 0.5, 0.78]) {
      const lx = +(start[0] + (end[0] - start[0]) * t).toFixed(2);
      const ly = +(start[1] + (end[1] - start[1]) * t).toFixed(2);
      for (const [dRot, L] of [
        [18, effectiveTier === 4 ? 20 : 17],
        [-18, effectiveTier === 4 ? 17 : 14],
      ]) {
        const W = L * 0.27;
        octLaurels += `<g transform="translate(${lx},${ly}) rotate(${angleDeg + dRot})"><polygon points="0,0 ${-W},${-L * 0.42} 0,${-L} ${W},${-L * 0.42}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.75"/></g>`;
      }
    }
  }
  const topPeak = effectiveTier === 4 ? 50 : 34;
  const botPeak = effectiveTier === 4 ? 46 : 32;
  return `
    <polygon points="${polyPoints(CX, CY, rOuterOct, 8, 22.5)}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/>
    <polygon points="${polyPoints(CX, CY, rOuterOct - 4, 8, 22.5)}" fill="url(#${uid}-recess)" stroke="${p.engrave}" stroke-width="0.65" stroke-opacity="0.55"/>
    <g filter="url(#${uid}-soft-lift)">${octLaurels}${claws}</g>
    <g filter="url(#${uid}-soft-lift)">
      <polygon points="${CX - xHalf},${topY} ${CX - xHalf + 11},${topY - topPeak * 0.6} ${CX},${topY - topPeak} ${CX + xHalf - 11},${topY - topPeak * 0.6} ${CX + xHalf},${topY}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.95"/>
      <polygon points="${CX},${topY - topPeak * 0.64} ${CX + 7},${topY - topPeak * 0.34} ${CX},${topY - 5} ${CX - 7},${topY - topPeak * 0.34}" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.7"/>
      <polygon points="${CX - xHalf},${botY} ${CX + xHalf},${botY} ${CX + xHalf - 8},${botY + botPeak * 0.52} ${CX},${botY + botPeak} ${CX - xHalf + 8},${botY + botPeak * 0.52}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.95"/>
      <polygon points="${CX},${botY + 6} ${CX + 7},${botY + botPeak * 0.4} ${CX},${botY + botPeak * 0.68} ${CX - 7},${botY + botPeak * 0.4}" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.7"/>
    </g>
    <polygon points="${polyPoints(CX, CY, 104, 8, 22.5)}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.1"/>
    <polygon points="${polyPoints(CX, CY, 96, 8, 22.5)}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.8"/>
    <polygon points="${polyPoints(CX, CY, 91, 8, 22.5)}" fill="url(#${uid}-gold-inv)" stroke="${p.stroke}" stroke-width="0.75"/>
  `;
}

// ============================================================================
// STRAIGHTENED FRONT-ON 3D SCULPTURAL CENTERPIECES (19 BESPOKE EMBLEMS)
// ============================================================================
function renderEmblem(uid: string, emblem: BadgeEmblemId, p: MetalPalette, tier: 1 | 2 | 3 | 4): string {
  switch (emblem) {
    case "open_tome": {
      const P = (x: number, y: number, z: number) => projectStraight3D(x, y, z, 180, 185, 26, 520);
      const pageArch = (u: number, maxH = 12) => maxH * Math.sin(Math.pow(u, 0.72) * Math.PI * 0.92);
      const boardZ = (u: number) => -2 + 2.5 * u;
      const W = 54, H_TOP = 35, H_BOT = -33, PAD_X = 5.5, PAD_Y = 4.5, BOARD_THICK = 3.8, PAGE_THICK = 14;
      const sampleEdge = (side: number, y: number, dz: number) =>
        Array.from({ length: 15 }, (_, i) => {
          const u = i / 14;
          return P(side * u * W, y, boardZ(u) + dz + (dz > 0 ? pageArch(u, 10 * (dz / PAGE_THICK)) : 0));
        });
      const board = (side: number) => {
        const x0 = side * 3, x1 = side * (W + PAD_X), z0 = boardZ(0), z1 = boardZ(1.08);
        const top = [P(x0, H_TOP + PAD_Y, z0), P(x1, H_TOP + PAD_Y, z1), P(x1, H_BOT - PAD_Y, z1), P(x0, H_BOT - PAD_Y, z0)];
        const edge = [P(x0, H_BOT - PAD_Y, z0), P(x1, H_BOT - PAD_Y, z1), P(x1, H_BOT - PAD_Y, z1 - BOARD_THICK), P(x0, H_BOT - PAD_Y, z0 - BOARD_THICK)];
        const corner = [P(x1, H_BOT - PAD_Y, z1 + 0.4), P(x1 - side * 13, H_BOT - PAD_Y, boardZ(0.84) + 0.4), P(x1, H_BOT - PAD_Y + 13, z1 + 0.4)];
        return `<path d="${ptsToPath(edge)}" fill="#291008" stroke="${p.stroke}" stroke-width="0.8"/><path d="${ptsToPath(top)}" fill="url(#${uid}-leather)" stroke="${p.stroke}" stroke-width="0.95"/><path d="${ptsToPath(corner)}" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.7"/>`;
      };
      const block = (side: number) => {
        const botF = sampleEdge(side, H_BOT, 0), topF = sampleEdge(side, H_BOT, PAGE_THICK);
        let leaves = "";
        for (let k = 1; k <= 4; k++) {
          leaves += `<path d="${ptsToPath(sampleEdge(side, H_BOT, PAGE_THICK * (k / 5)), false)}" fill="none" stroke="#42240a" stroke-width="0.65" stroke-opacity="0.72"/>`;
        }
        const sheet = [...sampleEdge(side, H_TOP, PAGE_THICK), ...topF.slice().reverse()];
        let lines = "";
        for (let r = 0; r < 4; r++) {
          const yR = H_TOP - 11 - r * 11;
          const uS = side === -1 && r < 2 ? 0.42 : 0.16;
          const lp = Array.from({ length: 7 }, (_, i) => {
            const u = uS + (0.84 - uS) * (i / 6);
            return P(side * u * W, yR, boardZ(u) + PAGE_THICK + pageArch(u, 10) + 0.3);
          });
          lines += `<path d="${ptsToPath(lp, false)}" fill="none" stroke="#522c12" stroke-width="1" stroke-opacity="0.62"/>`;
        }
        const cap =
          side === -1
            ? `<path d="${ptsToPath([
                P(-0.82 * W, H_TOP - 7, boardZ(0.82) + PAGE_THICK + pageArch(0.82, 10) + 0.4),
                P(-0.54 * W, H_TOP - 7, boardZ(0.54) + PAGE_THICK + pageArch(0.54, 10) + 0.4),
                P(-0.54 * W, H_TOP - 22, boardZ(0.54) + PAGE_THICK + pageArch(0.54, 10) + 0.4),
                P(-0.82 * W, H_TOP - 22, boardZ(0.82) + PAGE_THICK + pageArch(0.82, 10) + 0.4),
              ])}" fill="#a62b0a" stroke="${p.engrave}" stroke-width="0.75"/>`
            : "";
        return `<path d="${ptsToPath([...topF, ...botF.slice().reverse()])}" fill="url(#${uid}-page-stack)" stroke="#3d2108" stroke-width="0.95"/>${leaves}<path d="${ptsToPath(sheet)}" fill="url(#${uid}-page-${side === -1 ? "L" : "R"})" stroke="#4a2b10" stroke-width="0.95"/>${cap}${lines}`;
      };
      const rib = [P(-2.5, H_BOT + 10, PAGE_THICK + 0.5), P(2.5, H_BOT + 10, PAGE_THICK + 0.5), P(3.2, H_BOT - 3, PAGE_THICK - 2), P(4.2, H_BOT - 10, -15), P(0, H_BOT - 8, -9), P(-4.2, H_BOT - 10, -15), P(-3.2, H_BOT - 3, PAGE_THICK - 2)];
      const pen =
        tier >= 3
          ? `<path d="${ptsToPath([P(-6, -9, PAGE_THICK + 1), P(42, 31, PAGE_THICK + 1), P(46, 26, PAGE_THICK + 1), P(-2, -14, PAGE_THICK + 1)])}" fill="#1a0903" fill-opacity="0.32"/>
             <path d="${ptsToPath([P(6, -3, PAGE_THICK + 13), P(46, 34, PAGE_THICK + 30), P(42, 39, PAGE_THICK + 30), P(1, 4, PAGE_THICK + 13)])}" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
             <path d="${ptsToPath([P(-10, -12, PAGE_THICK + 5), P(1, -10, PAGE_THICK + 10), P(6, -3, PAGE_THICK + 13), P(1, 4, PAGE_THICK + 13), P(-4, -1, PAGE_THICK + 10)])}" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.9"/>`
          : "";
      return `<g filter="url(#${uid}-shadow)">${board(-1)}${board(1)}${block(-1)}${block(1)}<line x1="${P(0, H_TOP, boardZ(0) + PAGE_THICK).sx}" y1="${P(0, H_TOP, boardZ(0) + PAGE_THICK).sy}" x2="${P(0, H_BOT, boardZ(0) + PAGE_THICK).sx}" y2="${P(0, H_BOT, boardZ(0) + PAGE_THICK).sy}" stroke="#361907" stroke-width="1.6"/><path d="${ptsToPath(rib)}" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.8"/>${pen}</g>`;
    }

    case "armillary_sphere": {
      const segs: Array<{ z: number; svg: string }> = [];
      const rot3 = (pt: [number, number, number], rxD: number, ryD: number, rzD: number): [number, number, number] => {
        let [x, y, z] = pt;
        const rx = (rxD * Math.PI) / 180, ry = (ryD * Math.PI) / 180, rz = (rzD * Math.PI) / 180;
        const y1 = y * Math.cos(rx) - z * Math.sin(rx), z1 = y * Math.sin(rx) + z * Math.cos(rx);
        y = y1; z = z1;
        const x2 = x * Math.cos(ry) + z * Math.sin(ry), z2 = -x * Math.sin(ry) + z * Math.cos(ry);
        x = x2; z = z2;
        return [x * Math.cos(rz) - y * Math.sin(rz), x * Math.sin(rz) + y * Math.cos(rz), z];
      };
      const proj = (pt: [number, number, number]) => {
        const s = 480 / (480 - pt[2]);
        return { sx: +(CX + pt[0] * s).toFixed(2), sy: +(CY - pt[1] * s).toFixed(2), z: pt[2] };
      };
      const addRing = (radius: number, bandW: number, rx: number, ry: number, rz: number, cF: string, cB: string, steps = 40) => {
        for (let i = 0; i < steps; i++) {
          const a0 = (i / steps) * Math.PI * 2, a1 = ((i + 1) / steps) * Math.PI * 2;
          const rIn = radius - bandW / 2, rOut = radius + bandW / 2;
          const p00 = rot3([rIn * Math.cos(a0), rIn * Math.sin(a0), 0], rx, ry, rz);
          const p01 = rot3([rOut * Math.cos(a0), rOut * Math.sin(a0), 0], rx, ry, rz);
          const p11 = rot3([rOut * Math.cos(a1), rOut * Math.sin(a1), 0], rx, ry, rz);
          const p10 = rot3([rIn * Math.cos(a1), rIn * Math.sin(a1), 0], rx, ry, rz);
          const avgZ = (p00[2] + p01[2] + p11[2] + p10[2]) / 4;
          const q = [proj(p00), proj(p01), proj(p11), proj(p10)];
          const isF = avgZ >= 0;
          segs.push({
            z: avgZ,
            svg: `<path d="${ptsToPath(q)}" fill="${isF ? cF : cB}" stroke="${isF ? p.stroke : "#1c0903"}" stroke-width="0.48" stroke-linejoin="round"/>`,
          });
        }
      };
      addRing(52, 7, 10, 0, 0, `url(#${uid}-gold)`, `url(#${uid}-gold-dark)`, 44);
      addRing(46, 6.2, 72, 0, 18, `url(#${uid}-accent)`, p.accentDeep, 40);
      addRing(40, 5.2, 72, 0, -18, `url(#${uid}-gold)`, `url(#${uid}-gold-dark)`, 36);
      const pTop = proj(rot3([0, 62, 0], 10, 0, 0)), pBot = proj(rot3([0, -62, 0], 10, 0, 0));
      segs.push({ z: -1, svg: `<line x1="${pTop.sx}" y1="${pTop.sy}" x2="${pBot.sx}" y2="${pBot.sy}" stroke="url(#${uid}-gold)" stroke-width="2.8" stroke-linecap="round"/><circle cx="${pTop.sx}" cy="${pTop.sy}" r="4" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.8"/><circle cx="${pBot.sx}" cy="${pBot.sy}" r="4" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.8"/>` });
      segs.push({ z: 0, svg: `<circle cx="${CX}" cy="${CY}" r="14" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.95"/><circle cx="${CX - 4}" cy="${CY - 4}" r="4.5" fill="#ffffff" fill-opacity="0.7"/>` });
      segs.sort((a, b) => a.z - b.z);
      return `<g filter="url(#${uid}-shadow)"><ellipse cx="${CX}" cy="240" rx="28" ry="7.5" fill="url(#${uid}-gold-dark)" stroke="${p.stroke}" stroke-width="0.9"/><ellipse cx="${CX}" cy="237" rx="24" ry="6" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.75"/><polygon points="175,222 185,222 189,237 171,237" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.85"/>${segs.map((s) => s.svg).join("")}</g>`;
    }

    case "hearth_arch": {
      let joints = "";
      for (let i = 0; i <= 8; i++) {
        const deg = -80 + i * 20;
        const [x1, y1] = polar(180, 174, 34, deg), [x2, y2] = polar(180, 174, 52, deg);
        joints += `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${p.stroke}" stroke-width="1"/>`;
      }
      return `<g filter="url(#${uid}-shadow)">
        <path d="M138,216 L138,174 A42,42 0 0,1 222,174 L222,216 Z" fill="#170703"/>
        <path d="M140,216 L140,174 A40,40 0 0,1 220,174 L220,216 L210,210 L210,176 A30,30 0 0,0 150,176 L150,210 Z" fill="url(#${uid}-gold-dark)" stroke="${p.stroke}" stroke-width="0.85"/>
        <polygon points="140,216 152,206 208,206 220,216" fill="#4a1f0e" stroke="${p.stroke}" stroke-width="0.8"/>
        <circle cx="180" cy="194" r="46" fill="url(#${uid}-fire-glow)"/>
        <path d="M124,218 L124,174 C124,141 149,118 180,118 C211,118 236,141 236,174 L236,218 L218,218 L218,175 C218,152 201,136 180,136 C159,136 142,152 142,175 L142,218 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1.05"/>
        ${joints}
        <polygon points="168,111 192,111 187,139 173,139" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <polygon points="116,214 244,214 248,221 112,221" fill="${p.goldHi}" stroke="${p.stroke}" stroke-width="0.85"/>
        <polygon points="112,221 248,221 242,231 118,231" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <path d="M148,204 Q180,212 212,204 L208,215 Q180,222 152,215 Z" fill="#2b1b15" stroke="#140501" stroke-width="0.85"/>
        <line x1="158" y1="205" x2="158" y2="216" stroke="${p.goldHi}" stroke-width="1.3"/><line x1="169" y1="207" x2="169" y2="218" stroke="${p.goldHi}" stroke-width="1.3"/><line x1="180" y1="208" x2="180" y2="219" stroke="#fff2b8" stroke-width="1.5"/><line x1="191" y1="207" x2="191" y2="218" stroke="${p.goldHi}" stroke-width="1.3"/><line x1="202" y1="205" x2="202" y2="216" stroke="${p.goldHi}" stroke-width="1.3"/>
        <path d="M180,136 C192,154 205,166 205,187 C205,202 194,209 180,209 C166,209 155,202 155,187 C155,172 164,162 168,150 C170,159 173,161 174,158 C175,148 177,141 180,136 Z" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <path d="M180,149 C189,163 197,173 197,189 C197,201 189,207 180,207 C171,207 163,201 163,189 C163,178 171,165 180,149 Z" fill="url(#${uid}-core)"/>
        <path d="M180,170 C186,180 189,187 189,195 C189,203 185,206 180,206 C175,206 171,203 171,195 C171,187 174,180 180,170 Z" fill="#fffbe6"/>
      </g>`;
    }

    case "clasp_volume":
      return `<g filter="url(#${uid}-shadow)">
        <path d="M138,124 L222,124 L228,132 L228,236 L144,236 L138,228 Z" fill="url(#${uid}-page-stack)" stroke="${p.stroke}" stroke-width="1"/>
        <rect x="134" y="122" width="84" height="108" rx="4" fill="url(#${uid}-leather)" stroke="${p.stroke}" stroke-width="1.1"/>
        <rect x="134" y="122" width="16" height="108" rx="3" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.9"/>
        <line x1="135" y1="142" x2="149" y2="142" stroke="${p.goldHi}" stroke-width="2"/><line x1="135" y1="176" x2="149" y2="176" stroke="${p.goldHi}" stroke-width="2"/><line x1="135" y1="210" x2="149" y2="210" stroke="${p.goldHi}" stroke-width="2"/>
        <rect x="158" y="136" width="48" height="80" fill="none" stroke="url(#${uid}-gold)" stroke-width="1.4"/>
        <polygon points="182,154 196,176 182,198 168,176" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.9"/>
        <rect x="208" y="166" width="22" height="20" rx="3" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <circle cx="216" cy="176" r="3.5" fill="url(#${uid}-core)"/>
      </g>`;

    case "compass_rose": {
      let pts = "";
      for (let i = 0; i < 8; i++) {
        const deg = i * 45;
        const len = i % 2 === 0 ? 54 : 36;
        const [tx, ty] = polar(CX, CY, len, deg);
        const [lx, ly] = polar(CX, CY, 13, deg - 22.5);
        const [rx, ry] = polar(CX, CY, 13, deg + 22.5);
        pts += `<polygon points="${CX},${CY} ${lx},${ly} ${tx},${ty}" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.75"/>`;
        pts += `<polygon points="${CX},${CY} ${tx},${ty} ${rx},${ry}" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.75"/>`;
      }
      return `<g filter="url(#${uid}-shadow)">
        <circle cx="${CX}" cy="${CY}" r="56" fill="none" stroke="url(#${uid}-gold-dark)" stroke-width="6"/>
        <circle cx="${CX}" cy="${CY}" r="56" fill="none" stroke="url(#${uid}-gold)" stroke-width="3"/>
        ${pts}
        <circle cx="${CX}" cy="${CY}" r="11" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.9"/>
        <circle cx="${CX}" cy="${CY}" r="5" fill="url(#${uid}-core)"/>
      </g>`;
    }

    case "wax_seal":
      return `<g filter="url(#${uid}-shadow)">
        <rect x="128" y="182" width="104" height="44" rx="4" fill="url(#${uid}-page-L)" stroke="${p.stroke}" stroke-width="1"/>
        <line x1="140" y1="194" x2="220" y2="194" stroke="#522c12" stroke-width="1.2" stroke-opacity="0.65"/>
        <line x1="140" y1="204" x2="206" y2="204" stroke="#522c12" stroke-width="1.2" stroke-opacity="0.65"/>
        <ellipse cx="180" cy="186" rx="28" ry="12" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <ellipse cx="180" cy="183" rx="22" ry="8.5" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.85"/>
        <path d="M168,180 C168,162 174,154 174,142 C168,136 168,122 180,120 C192,122 192,136 186,142 C186,154 192,162 192,180 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1"/>
        <circle cx="180" cy="131" r="6" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.75"/>
      </g>`;

    case "hearth_lantern":
      return `<g filter="url(#${uid}-shadow)">
        <circle cx="180" cy="182" r="44" fill="url(#${uid}-fire-glow)" opacity="0.72"/>
        <polygon points="146,146 214,146 204,218 156,218" fill="#1c0904" stroke="url(#${uid}-gold)" stroke-width="2.5"/>
        <polygon points="154,152 206,152 198,212 162,212" fill="url(#${uid}-core)" fill-opacity="0.85"/>
        <line x1="180" y1="146" x2="180" y2="218" stroke="url(#${uid}-gold)" stroke-width="3"/>
        <polygon points="138,146 222,146 196,126 164,126" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1"/>
        <circle cx="180" cy="120" r="8" fill="none" stroke="url(#${uid}-gold)" stroke-width="3"/>
        <polygon points="148,218 212,218 218,228 142,228" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
      </g>`;

    case "nib_inkwell":
      return `<g filter="url(#${uid}-shadow)">
        <polygon points="142,196 218,196 226,226 134,226" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <polygon points="152,184 208,184 216,196 144,196" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <ellipse cx="180" cy="184" rx="20" ry="6" fill="#170703" stroke="${p.goldHi}" stroke-width="1"/>
        <path d="M180,112 L204,160 L194,186 L180,186 Z" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <path d="M180,112 L156,160 L166,186 L180,186 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1"/>
        <line x1="180" y1="113" x2="180" y2="156" stroke="${p.stroke}" stroke-width="2"/>
        <circle cx="180" cy="158" r="5.5" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.9"/>
      </g>`;

    case "ballot_scales":
      return `<g filter="url(#${uid}-shadow)">
        <polygon points="152,228 208,228 200,218 160,218" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <rect x="176" y="132" width="8" height="86" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.9"/>
        <rect x="132" y="142" width="96" height="6" rx="2" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.9"/>
        <line x1="142" y1="148" x2="132" y2="186" stroke="${p.goldHi}" stroke-width="1.2"/><line x1="142" y1="148" x2="152" y2="186" stroke="${p.goldHi}" stroke-width="1.2"/>
        <line x1="218" y1="148" x2="208" y2="186" stroke="${p.goldHi}" stroke-width="1.2"/><line x1="218" y1="148" x2="228" y2="186" stroke="${p.goldHi}" stroke-width="1.2"/>
        <path d="M126,186 Q142,202 158,186 Z" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <path d="M202,186 Q218,202 234,186 Z" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <circle cx="180" cy="130" r="8" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.9"/>
      </g>`;

    case "hourglass":
      return `<g filter="url(#${uid}-shadow)">
        <rect x="142" y="122" width="76" height="10" rx="2" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <rect x="142" y="228" width="76" height="10" rx="2" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <line x1="150" y1="132" x2="150" y2="228" stroke="url(#${uid}-accent)" stroke-width="3.5"/>
        <line x1="210" y1="132" x2="210" y2="228" stroke="url(#${uid}-accent)" stroke-width="3.5"/>
        <path d="M156,132 L204,132 C204,162 186,174 186,180 C186,186 204,198 204,228 L156,228 C156,198 174,186 174,180 C174,174 156,162 156,132 Z" fill="#1c0904" stroke="${p.goldHi}" stroke-width="1.4"/>
        <polygon points="164,148 196,148 180,174" fill="url(#${uid}-core)"/>
        <polygon points="162,226 198,226 180,202" fill="url(#${uid}-core)"/>
        <line x1="180" y1="176" x2="180" y2="204" stroke="#fff7cc" stroke-width="1.4" stroke-dasharray="2 2"/>
      </g>`;

    case "manuscript_stack":
      return `<g filter="url(#${uid}-shadow)">
        <polygon points="124,202 180,224 236,202 236,214 180,236 124,214" fill="url(#${uid}-page-stack)" stroke="${p.stroke}" stroke-width="0.9"/>
        <polygon points="124,186 180,208 236,186 236,198 180,220 124,198" fill="url(#${uid}-page-stack)" stroke="${p.stroke}" stroke-width="0.9"/>
        <polygon points="124,170 180,148 236,170 180,192" fill="url(#${uid}-page-L)" stroke="${p.stroke}" stroke-width="1"/>
        <line x1="152" y1="168" x2="196" y2="182" stroke="#522c12" stroke-width="1.1" stroke-opacity="0.65"/>
        <line x1="164" y1="161" x2="208" y2="175" stroke="#522c12" stroke-width="1.1" stroke-opacity="0.65"/>
        <path d="M174,176 C182,148 198,128 224,114 C214,138 202,156 184,172 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <circle cx="174" cy="176" r="3" fill="url(#${uid}-core)"/>
      </g>`;

    case "reading_lamp":
      return `<g filter="url(#${uid}-shadow)">
        <polygon points="148,162 212,162 228,218 132,218" fill="url(#${uid}-fire-glow)" opacity="0.62"/>
        <path d="M144,162 C144,136 160,124 180,124 C200,124 216,136 216,162 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1.05"/>
        <ellipse cx="180" cy="162" rx="36" ry="7" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.85"/>
        <rect x="175" y="169" width="10" height="46" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.9"/>
        <ellipse cx="180" cy="220" rx="30" ry="8" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1"/>
      </g>`;

    case "heraldic_pennant":
      return `<g filter="url(#${uid}-shadow)">
        <rect x="132" y="128" width="96" height="7" rx="3" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <circle cx="130" cy="131.5" r="5" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.8"/>
        <circle cx="230" cy="131.5" r="5" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.8"/>
        <polygon points="144,135 216,135 216,226 180,204 144,226" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1.05"/>
        <polygon points="152,141 208,141 208,212 180,194 152,212" fill="none" stroke="url(#${uid}-gold)" stroke-width="1.5"/>
        <polygon points="180,152 192,172 180,192 168,172" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.85"/>
      </g>`;

    case "metronome":
      return `<g filter="url(#${uid}-shadow)">
        <polygon points="164,124 196,124 216,226 144,226" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1.05"/>
        <polygon points="169,134 191,134 202,216 158,216" fill="#1c0904" stroke="${p.goldHi}" stroke-width="1"/>
        <line x1="180" y1="212" x2="206" y2="136" stroke="url(#${uid}-gold)" stroke-width="3.2" stroke-linecap="round"/>
        <polygon points="196,154 208,158 202,170 190,166" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.85"/>
        <rect x="138" y="220" width="84" height="10" rx="2" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
      </g>`;

    case "optical_loupe":
      return `<g filter="url(#${uid}-shadow)">
        <circle cx="174" cy="168" r="40" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1.1"/>
        <circle cx="174" cy="168" r="32" fill="#170703" stroke="${p.goldHi}" stroke-width="1"/>
        <circle cx="174" cy="168" r="28" fill="url(#${uid}-fire-glow)" opacity="0.65"/>
        <path d="M156,154 A22,22 0 0,1 188,150" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-opacity="0.72" stroke-linecap="round"/>
        <polygon points="200,192 208,184 234,218 224,228" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <circle cx="174" cy="168" r="7" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.8"/>
      </g>`;

    case "clockwork_gears": {
      const gear = (cx: number, cy: number, r: number, teeth: number, fill: string) => {
        let d = "";
        for (let i = 0; i < teeth * 2; i++) {
          const rad = i % 2 === 0 ? r + 6 : r;
          const [x, y] = polar(cx, cy, rad, (360 / (teeth * 2)) * i);
          d += `${i === 0 ? "M" : "L"}${x},${y}`;
        }
        return `<path d="${d}Z" fill="${fill}" stroke="${p.stroke}" stroke-width="0.9"/><circle cx="${cx}" cy="${cy}" r="${r * 0.44}" fill="#170703" stroke="${p.goldHi}" stroke-width="1.1"/>`;
      };
      return `<g filter="url(#${uid}-shadow)">${gear(162, 166, 28, 10, `url(#${uid}-gold)`)}${gear(202, 198, 22, 8, `url(#${uid}-accent)`)}<circle cx="162" cy="166" r="6" fill="url(#${uid}-core)"/><circle cx="202" cy="198" r="5" fill="url(#${uid}-core)"/></g>`;
    }

    case "drafting_dividers":
      return `<g filter="url(#${uid}-shadow)">
        <path d="M136,184 A46,46 0 0,0 224,184" fill="none" stroke="url(#${uid}-gold)" stroke-width="4" stroke-linecap="round"/>
        <polygon points="175,132 180,136 146,222 140,226 144,212" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <polygon points="185,132 180,136 214,222 220,226 216,212" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <rect x="152" y="176" width="56" height="5.5" rx="2" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.85"/>
        <circle cx="180" cy="178.7" r="6" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.85"/>
        <circle cx="180" cy="132" r="11" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1"/>
        <circle cx="180" cy="132" r="4.5" fill="url(#${uid}-core)"/>
      </g>`;

    case "resonant_chimes":
      return `<g filter="url(#${uid}-shadow)">
        <circle cx="180" cy="180" r="44" fill="none" stroke="${p.goldHi}" stroke-width="1.2" stroke-opacity="0.45" stroke-dasharray="8 6"/>
        <rect x="148" y="142" width="12" height="76" rx="4" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <rect x="174" y="128" width="12" height="104" rx="4" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <rect x="200" y="142" width="12" height="76" rx="4" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <circle cx="180" cy="180" r="9" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.85"/>
      </g>`;

    case "padlock":
    default:
      return `<g filter="url(#${uid}-shadow)">
        <path d="M158,172 L158,154 C158,138 202,138 202,154 L202,172" fill="none" stroke="url(#${uid}-gold)" stroke-width="9" stroke-linecap="round"/>
        <rect x="144" y="170" width="72" height="54" rx="8" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1.1"/>
        <rect x="150" y="176" width="60" height="42" rx="5" fill="none" stroke="${p.goldHi}" stroke-width="0.9" stroke-opacity="0.5"/>
        <circle cx="180" cy="193" r="6.5" fill="#171210" stroke="${p.goldHi}" stroke-width="0.9"/>
        <polygon points="177,197 183,197 185,210 175,210" fill="#171210"/>
      </g>`;
  }
}

// ============================================================================
// MAIN PUBLIC SVG RENDERER
// ============================================================================
export interface RenderBadgeSvgOptions {
  uid: string;
  symbol: BadgeSymbolKey;
  shape?: BadgeShape;
  tier?: BadgeTier;
  locked?: boolean;
  fx?: BadgeFxMode;
  size?: number;
}

export function renderBadgeSvg({
  uid,
  symbol,
  shape,
  tier = 1,
  locked = false,
  fx = "none",
  size = 78,
}: RenderBadgeSvgOptions): string {
  const meta = resolveBadgeMeta(symbol);
  const resolvedShape: BadgeShape = shape ?? meta.defaultShape;
  const safeTier = Math.max(1, Math.min(4, tier || 1)) as 1 | 2 | 3 | 4;
  const p = locked ? LOCKED_PALETTE : METAL_PALETTES[safeTier];
  const emblemId: BadgeEmblemId = locked ? "padlock" : meta.emblem;

  let clipWell: string;
  let wellOutline: string;
  let clipOuter: string;
  let clipBezel: string;

  if (resolvedShape === "circle") {
    clipWell = `<circle cx="${CX}" cy="${CY}" r="82"/>`;
    wellOutline = `<circle cx="${CX}" cy="${CY}" r="82" fill="none" stroke="${p.rimGlow}" stroke-width="1.6" filter="url(#${uid}-glow)" opacity="0.76"/>`;
    clipOuter = `<circle cx="${CX}" cy="${CY}" r="103"/>`;
    clipBezel = `<path d="M180,78 A102,102 0 1,0 180,282 A102,102 0 1,0 180,78 Z M180,98 A82,82 0 1,1 180,262 A82,82 0 1,1 180,98 Z" fill-rule="evenodd"/>`;
  } else if (resolvedShape === "hex") {
    const pOut = polyPoints(CX, CY, 105, 6, 0);
    const pIn = polyPoints(CX, CY, 84, 6, 0);
    clipWell = `<polygon points="${pIn}"/>`;
    wellOutline = `<polygon points="${pIn}" fill="none" stroke="${p.rimGlow}" stroke-width="1.6" filter="url(#${uid}-glow)" opacity="0.76"/>`;
    clipOuter = `<polygon points="${pOut}"/>`;
    clipBezel = `<path d="M${pOut.split(" ").join(" L")} Z M${pIn.split(" ").reverse().join(" L")} Z" fill-rule="evenodd"/>`;
  } else {
    const pOut = polyPoints(CX, CY, 105, 8, 22.5);
    const pIn = polyPoints(CX, CY, 84, 8, 22.5);
    clipWell = `<polygon points="${pIn}"/>`;
    wellOutline = `<polygon points="${pIn}" fill="none" stroke="${p.rimGlow}" stroke-width="1.6" filter="url(#${uid}-glow)" opacity="0.76"/>`;
    clipOuter = `<polygon points="${pOut}"/>`;
    clipBezel = `<path d="M${pOut.split(" ").join(" L")} Z M${pIn.split(" ").reverse().join(" L")} Z" fill-rule="evenodd"/>`;
  }

  let fxOver = "";
  if (!locked && fx === "sheen") {
    fxOver = `<g clip-path="url(#${uid}-outer-clip)" opacity="0.88"><polygon points="74,40 132,40 278,320 220,320" fill="url(#${uid}-sheen)"/></g>${starGlint(128, 108, 14, "#fff9e6", 0.92)}`;
  } else if (!locked && fx === "foil") {
    fxOver = `<g clip-path="url(#${uid}-bezel-clip)" style="mix-blend-mode:screen" opacity="0.65"><rect x="60" y="60" width="240" height="240" fill="url(#${uid}-foil)"/></g>${starGlint(238, 118, 14, "#ffe8f0", 0.9)}`;
  } else if (!locked && fx === "aura") {
    fxOver = `<ellipse cx="180" cy="180" rx="156" ry="60" transform="rotate(-24 180 180)" fill="none" stroke="#ffd28a" stroke-width="1.5" stroke-opacity="0.62" filter="url(#${uid}-glow)"/>${starGlint(284, 120, 14, "#fff4cc", 0.92)}`;
  }

  const showMoltenRim = !locked && (safeTier === 4 || fx === "molten");
  const showCrownGlint = !locked && safeTier === 4;

  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 360" width="${size}" height="${size}" class="hw-satin-seal__svg">
    <defs>
      <linearGradient id="${uid}-gold" x1="15%" y1="10%" x2="85%" y2="90%">
        <stop offset="0%" stop-color="${p.goldHi}"/><stop offset="30%" stop-color="${p.goldMid}"/><stop offset="68%" stop-color="${p.goldLo}"/><stop offset="100%" stop-color="${p.goldDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-gold-inv" x1="85%" y1="90%" x2="15%" y2="10%">
        <stop offset="0%" stop-color="${p.goldHi}"/><stop offset="48%" stop-color="${p.goldLo}"/><stop offset="100%" stop-color="${p.goldDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-gold-dark" x1="10%" y1="8%" x2="90%" y2="92%">
        <stop offset="0%" stop-color="${p.goldLo}"/><stop offset="100%" stop-color="${p.goldDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-accent" x1="15%" y1="10%" x2="85%" y2="90%">
        <stop offset="0%" stop-color="${p.accentHi}"/><stop offset="32%" stop-color="${p.accentMid}"/><stop offset="70%" stop-color="${p.accentLo}"/><stop offset="100%" stop-color="${p.accentDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-recess" x1="85%" y1="90%" x2="15%" y2="10%">
        <stop offset="0%" stop-color="${p.accentMid}"/><stop offset="50%" stop-color="${p.accentLo}"/><stop offset="100%" stop-color="${p.accentDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-leather" x1="0%" y1="0%" x2="100%" y2="100%">
        <stop offset="0%" stop-color="#783922"/><stop offset="55%" stop-color="#451c0e"/><stop offset="100%" stop-color="#1c0803"/>
      </linearGradient>
      <linearGradient id="${uid}-page-L" x1="0%" y1="10%" x2="100%" y2="20%">
        <stop offset="0%" stop-color="#fff9ec"/><stop offset="52%" stop-color="#f2d6a8"/><stop offset="86%" stop-color="#ba8b54"/><stop offset="100%" stop-color="#5c3515"/>
      </linearGradient>
      <linearGradient id="${uid}-page-R" x1="0%" y1="20%" x2="100%" y2="10%">
        <stop offset="0%" stop-color="#593214"/><stop offset="15%" stop-color="#c4955e"/><stop offset="55%" stop-color="#f7dfb8"/><stop offset="100%" stop-color="#d4a772"/>
      </linearGradient>
      <linearGradient id="${uid}-page-stack" x1="0%" y1="0%" x2="0%" y2="100%">
        <stop offset="0%" stop-color="#deb070"/><stop offset="48%" stop-color="#966530"/><stop offset="100%" stop-color="#47280e"/>
      </linearGradient>
      <radialGradient id="${uid}-well" cx="50%" cy="46%" r="58%">
        <stop offset="0%" stop-color="${p.wellCenter}"/><stop offset="100%" stop-color="${p.wellEdge}"/>
      </radialGradient>
      <linearGradient id="${uid}-core" x1="50%" y1="0%" x2="50%" y2="100%">
        <stop offset="0%" stop-color="${p.coreHi}"/><stop offset="55%" stop-color="${p.coreMid}"/><stop offset="100%" stop-color="${p.coreLo}"/>
      </linearGradient>
      <radialGradient id="${uid}-fire-glow" cx="50%" cy="50%" r="50%">
        <stop offset="0%" stop-color="#ffe799" stop-opacity="0.8"/><stop offset="45%" stop-color="#ff7722" stop-opacity="0.32"/><stop offset="100%" stop-color="#801a00" stop-opacity="0"/>
      </radialGradient>
      <radialGradient id="${uid}-bloom" cx="50%" cy="50%" r="50%">
        <stop offset="44%" stop-color="#e87d38" stop-opacity="0.22"/><stop offset="76%" stop-color="#cfa048" stop-opacity="0.08"/><stop offset="100%" stop-color="#ff6a1a" stop-opacity="0"/>
      </radialGradient>
      <linearGradient id="${uid}-sheen" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="0%" stop-color="#fff7e6" stop-opacity="0"/><stop offset="50%" stop-color="#fff7e6" stop-opacity="0.5"/><stop offset="100%" stop-color="#fff7e6" stop-opacity="0"/>
      </linearGradient>
      <linearGradient id="${uid}-foil" x1="0%" y1="0%" x2="100%" y2="100%">
        <stop offset="0%" stop-color="#ff8c69"/><stop offset="25%" stop-color="#ffe099"/><stop offset="50%" stop-color="#f7b2d9"/><stop offset="75%" stop-color="#9ee8f5"/><stop offset="100%" stop-color="#ffad70"/>
      </linearGradient>
      <filter id="${uid}-shadow" x="-25%" y="-25%" width="150%" height="150%">
        <feDropShadow dx="0" dy="4" stdDeviation="3.5" flood-color="#080200" flood-opacity="0.82"/>
      </filter>
      <filter id="${uid}-soft-lift" x="-20%" y="-20%" width="140%" height="140%">
        <feDropShadow dx="0" dy="2.5" stdDeviation="2.2" flood-color="#0a0301" flood-opacity="0.7"/>
      </filter>
      <filter id="${uid}-glow" x="-35%" y="-35%" width="170%" height="170%">
        <feGaussianBlur stdDeviation="3" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
      </filter>
      <clipPath id="${uid}-well-clip">${clipWell}</clipPath>
      <clipPath id="${uid}-outer-clip">${clipOuter}</clipPath>
      <clipPath id="${uid}-bezel-clip">${clipBezel}</clipPath>
    </defs>
    ${!locked && safeTier === 4 ? `<circle cx="${CX}" cy="${CY}" r="168" fill="url(#${uid}-bloom)"/>` : ""}
    ${renderOuterFrame(uid, resolvedShape, p, safeTier, locked)}
    ${resolvedShape === "circle" ? `<circle cx="${CX}" cy="${CY}" r="82" fill="url(#${uid}-well)" stroke="${p.engrave}" stroke-width="1"/>` : `<polygon points="${resolvedShape === "hex" ? polyPoints(CX, CY, 84, 6, 0) : polyPoints(CX, CY, 84, 8, 22.5)}" fill="url(#${uid}-well)" stroke="${p.engrave}" stroke-width="1"/>`}
    <g clip-path="url(#${uid}-well-clip)">
      ${renderWellPattern(meta.line, p, safeTier, locked)}
      ${renderEmblem(uid, emblemId, p, safeTier)}
    </g>
    ${showMoltenRim ? wellOutline : ""}
    ${showCrownGlint ? starGlint(180, resolvedShape === "oct" ? 32 : 22, 12, "#fff6d6", 0.9) : ""}
    ${fxOver}
  </svg>`;
}
