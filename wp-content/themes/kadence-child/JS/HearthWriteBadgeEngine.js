/* HearthWrite Satin-Heirloom 3D SVG Badge Engine (shared across islands). */
(function (w) {
  "use strict";
  var data = w.hwBadgeData || {};
  var BADGE_COLORS = data.BADGE_COLORS;
  var LOCKED_PALETTE = data.LOCKED_PALETTE;
  var METAL_PALETTES = data.METAL_PALETTES;
  var resolveBadgeMeta = data.resolveBadgeMeta;
const CX = 180;
const CY = 180;
function polar(cx, cy, r, deg) {
    const rad = ((deg - 90) * Math.PI) / 180;
    return [+(cx + r * Math.cos(rad)).toFixed(2), +(cy + r * Math.sin(rad)).toFixed(2)];
}
function polyArr(cx, cy, r, sides, offsetDeg = 0) {
    return Array.from({ length: sides }, (_, i) => polar(cx, cy, r, offsetDeg + (360 / sides) * i));
}
function tickMarks(cx, cy, rIn, rOut, count, majorEvery, majorOut, color, opacity) {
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
function starGlint(cx, cy, r, color = BADGE_COLORS.starGlint, opacity = 0.9) {
    const s = r * 0.2;
    return `<g opacity="${opacity}"><path d="M${cx},${cy - r} Q${cx + s * 0.5},${cy - s * 0.5} ${cx + r},${cy} Q${cx + s * 0.5},${cy + s * 0.5} ${cx},${cy + r} Q${cx - s * 0.5},${cy + s * 0.5} ${cx - r},${cy} Q${cx - s * 0.5},${cy - s * 0.5} ${cx},${cy - r} Z" fill="${color}"/><circle cx="${cx}" cy="${cy}" r="${r * 0.22}" fill="${BADGE_COLORS.white}"/></g>`;
}
function ptsToPath(pts, close = true) {
    return pts.map((p, i) => `${i === 0 ? "M" : "L"}${p.sx},${p.sy}`).join(" ") + (close ? " Z" : "");
}
function projectStraight3D(x, y, z, cx, cy, tiltXDeg = 26, fov = 520) {
    const rx = (tiltXDeg * Math.PI) / 180;
    const y2 = y * Math.cos(rx) + z * Math.sin(rx);
    const z2 = -y * Math.sin(rx) + z * Math.cos(rx);
    const scale = fov / (fov - z2);
    return { sx: +(cx + x * scale).toFixed(2), sy: +(cy - y2 * scale).toFixed(2), depth: z2 };
}
function scallopedWaxPath(cx, cy, rBase, lobes, amp) {
    let d = "";
    const steps = 160;
    for (let i = 0; i <= steps; i++) {
        const a = (i / steps) * Math.PI * 2;
        const r = rBase + amp * Math.sin(a * lobes) + amp * 0.28 * Math.cos(a * (lobes / 2 + 1));
        d += `${i === 0 ? "M" : "L"}${(cx + r * Math.cos(a)).toFixed(2)},${(cy + r * Math.sin(a)).toFixed(2)}`;
    }
    return `${d}Z`;
}
function resolveV2Shape(shape, line) {
    if (shape === "wax" || shape === "shield" || shape === "hex" || shape === "lozenge" || shape === "oct") {
        return shape;
    }
    // Legacy "circle" maps to the family's signature silhouette
    if (line === "hearthwright")
        return "shield";
    if (line === "community")
        return "lozenge";
    if (line === "lds")
        return "hex";
    if (line === "laurel")
        return "oct";
    return "wax";
}
function getV2ShapePaths(shape) {
    if (shape === "wax") {
        return { outer: scallopedWaxPath(CX, CY, 108, 16, 4.0), inner: "", isCircleInner: true, innerR: 88 };
    }
    if (shape === "shield") {
        return {
            outer: "M180,68 L274,90 L268,191 C265,240 225,274 180,295 C135,274 95,240 92,191 L86,90 Z",
            inner: "M180,86 L256,104 L252,187 C248,227 216,256 180,274 C144,256 112,227 108,187 L104,104 Z",
            isCircleInner: false,
            innerR: 86,
        };
    }
    if (shape === "hex") {
        const pOut = polyArr(CX, CY, 112, 6, 0).map((pt) => `${pt[0]},${pt[1]}`).join(" L");
        const pIn = polyArr(CX, CY, 92, 6, 0).map((pt) => `${pt[0]},${pt[1]}`).join(" L");
        return { outer: `M${pOut} Z`, inner: `M${pIn} Z`, isCircleInner: false, innerR: 92 };
    }
    if (shape === "lozenge") {
        return {
            outer: "M180,61 L207,81 L279,153 L299,180 L279,207 L207,279 L180,299 L153,279 L81,207 L61,180 L81,153 L153,81 Z",
            inner: "M180,83 L200,97 L263,160 L277,180 L263,200 L200,263 L180,277 L160,263 L97,200 L83,180 L97,160 L160,97 Z",
            isCircleInner: false,
            innerR: 88,
        };
    }
    // Sovereign Octagon
    const pOut = polyArr(CX, CY, 112, 8, 22.5).map((pt) => `${pt[0]},${pt[1]}`).join(" L");
    const pIn = polyArr(CX, CY, 92, 8, 22.5).map((pt) => `${pt[0]},${pt[1]}`).join(" L");
    return { outer: `M${pOut} Z`, inner: `M${pIn} Z`, isCircleInner: false, innerR: 92 };
}
// ============================================================================
// 5 DISTINCT FAMILY INTERIOR CRAFT WORLDS (Badge Kit v2)
// ============================================================================
function renderWellPattern(line, p, tier, locked) {
    const high = !locked && (tier === 3 || tier === 4);
    const op = locked ? 0.16 : tier === 1 ? 0.22 : tier === 2 ? 0.28 : tier === 3 ? 0.36 : 0.44;
    // 1. Hearthside — Blind-tooled bookbinder's concentric guilloché + dotted border
    if (line === "hearthside") {
        let petals = "";
        for (let i = 0; i < 16; i++) {
            const [px, py] = polar(CX, CY, 68, i * 22.5);
            petals += `<circle cx="${px}" cy="${py}" r="15.5" fill="none" stroke="${p.engrave}" stroke-width="1.4" stroke-opacity="${op}"/>`;
        }
        return `
      ${petals}
      <circle cx="${CX}" cy="${CY}" r="63" fill="${BADGE_COLORS.engravingRecess}" fill-opacity="0.34" stroke="${p.engrave}" stroke-width="1.6" stroke-opacity="${op * 1.3}"/>
      <circle cx="${CX}" cy="${CY}" r="77" fill="none" stroke="${p.engrave}" stroke-width="1.2" stroke-dasharray="3.5 5" stroke-opacity="${op * 1.1}"/>
    `;
    }
    // 2. Hearthwright — Parted coat-of-arms field + vertical flutes + chevron band + chief rivets
    if (line === "hearthwright") {
        return `
      <rect x="72" y="72" width="108" height="216" fill="${p.wellCenter}" fill-opacity="0.72"/>
      <rect x="180" y="72" width="108" height="216" fill="${p.wellEdge}" fill-opacity="0.82"/>
      <path d="M122,86 L122,270 M151,86 L151,278 M209,86 L209,278 M238,86 L238,270" stroke="${p.engrave}" stroke-width="1.2" stroke-opacity="${op * 0.72}"/>
      <path d="M94,198 L180,148 L266,198 L266,225 L180,175 L94,225 Z" fill="${BADGE_COLORS.engravingRecess}" fill-opacity="0.46" stroke="${p.engrave}" stroke-width="1.6" stroke-opacity="${op * 1.35}"/>
      <rect x="94" y="86" width="172" height="32" fill="${BADGE_COLORS.engravingRecess}" fill-opacity="0.36"/>
      <line x1="94" y1="118" x2="266" y2="118" stroke="${p.engrave}" stroke-width="1.5" stroke-opacity="${op * 1.2}"/>
      <circle cx="130" cy="104" r="3.8" fill="${p.goldHi}" fill-opacity="${locked ? 0.35 : 0.78}"/>
      <circle cx="180" cy="101" r="4.2" fill="${p.goldHi}" fill-opacity="${locked ? 0.4 : 0.88}"/>
      <circle cx="230" cy="104" r="3.8" fill="${p.goldHi}" fill-opacity="${locked ? 0.35 : 0.78}"/>
    `;
    }
    // 3. Craft Studies (LDS) — Precision astrolabe drafting plate with 36-tick degree ring & crosshairs
    if (line === "lds") {
        const ticks = tickMarks(CX, CY, 67, 73, 36, 6, 79, p.engrave, op * 1.2);
        return `
      <line x1="90" y1="180" x2="270" y2="180" stroke="${p.engrave}" stroke-width="1.1" stroke-opacity="${op * 0.85}"/>
      <line x1="180" y1="90" x2="180" y2="270" stroke="${p.engrave}" stroke-width="1.1" stroke-opacity="${op * 0.85}"/>
      <line x1="115" y1="115" x2="245" y2="245" stroke="${p.engrave}" stroke-width="1" stroke-dasharray="3.5 5" stroke-opacity="${op * 0.65}"/>
      <line x1="245" y1="115" x2="115" y2="245" stroke="${p.engrave}" stroke-width="1" stroke-dasharray="3.5 5" stroke-opacity="${op * 0.65}"/>
      <circle cx="${CX}" cy="${CY}" r="79" fill="none" stroke="${p.engrave}" stroke-width="1.4" stroke-opacity="${op}"/>
      <circle cx="${CX}" cy="${CY}" r="56" fill="none" stroke="${p.engrave}" stroke-width="1.5" stroke-opacity="${op * 1.2}"/>
      ${ticks}
    `;
    }
    // 4. Community & Prompts — Leaded stained-glass cathedral diamond panes
    if (line === "community") {
        return `
      <polygon points="180,79 281,180 180,180" fill="${p.accentLo}" fill-opacity="${locked ? 0.25 : 0.55}"/>
      <polygon points="180,79 79,180 180,180" fill="${p.accentDeep}" fill-opacity="${locked ? 0.3 : 0.72}"/>
      <polygon points="79,180 180,281 180,180" fill="${p.accentLo}" fill-opacity="${locked ? 0.25 : 0.55}"/>
      <polygon points="281,180 180,281 180,180" fill="${p.accentDeep}" fill-opacity="${locked ? 0.3 : 0.72}"/>
      <polygon points="180,115 245,180 180,245 115,180" fill="${p.wellCenter}" fill-opacity="0.88" stroke="${p.engrave}" stroke-width="2" stroke-opacity="${op * 1.4}"/>
      <path d="M180,79 L180,115 M180,245 L180,281 M79,180 L115,180 M245,180 L281,180" stroke="${p.stroke}" stroke-width="3.6"/>
      <polygon points="180,84 234,138 180,148 126,138" fill="${BADGE_COLORS.white}" fill-opacity="${locked ? 0.03 : 0.09}"/>
    `;
    }
    // 5. Rare Laurels — 16-ray celestial sunburst + starfield vault
    let rays = "";
    for (let i = 0; i < 16; i++) {
        const [x1, y1] = polar(CX, CY, 96, i * 22.5);
        const [x2, y2] = polar(CX, CY, 96, (i + 0.5) * 22.5);
        rays += `<polygon points="${CX},${CY} ${x1},${y1} ${x2},${y2}" fill="${p.engrave}" fill-opacity="${high ? 0.18 : 0.11}"/>`;
    }
    return `
    ${rays}
    <circle cx="${CX}" cy="${CY}" r="65" fill="${p.wellCenter}" fill-opacity="0.86" stroke="${p.goldHi}" stroke-width="1.8" stroke-opacity="${op * 1.5}"/>
    <circle cx="130" cy="136" r="2.4" fill="${p.coreHi}" fill-opacity="${locked ? 0.25 : 0.8}"/>
    <circle cx="232" cy="142" r="2.1" fill="${p.coreHi}" fill-opacity="${locked ? 0.25 : 0.72}"/>
    <circle cx="136" cy="226" r="2.1" fill="${p.coreHi}" fill-opacity="${locked ? 0.25 : 0.72}"/>
    <circle cx="225" cy="224" r="2.6" fill="${p.coreHi}" fill-opacity="${locked ? 0.25 : 0.85}"/>
  `;
}
// ============================================================================
// COHESIVE FAMILY-NATIVE FRAMES & OVERFLOWS (Badge Kit v2 — Dense Laurel + Symmetrical Gimbal)
// ============================================================================
function renderOuterFrame(uid, shape, p, tier, locked) {
    const effectiveTier = locked ? 1 : tier;
    const bezelFill = effectiveTier === 4 ? `url(#${uid}-accent)` : `url(#${uid}-gold)`;
    const accentFill = effectiveTier === 4 ? `url(#${uid}-gold)` : `url(#${uid}-accent)`;
    const geom = getV2ShapePaths(shape);
    let overflow = "";
    if (!locked && effectiveTier >= 2) {
        if (shape === "wax") {
            if (effectiveTier === 2) {
                overflow = `<g filter="url(#${uid}-soft-lift)">
          <path d="M151,277 L140,317 L158,306 L171,320 L175,281 Z" fill="url(#${uid}-leather)" stroke="${bezelFill}" stroke-width="1.8"/>
          <path d="M209,277 L220,317 L202,306 L189,320 L185,281 Z" fill="url(#${uid}-leather)" stroke="${bezelFill}" stroke-width="1.8"/>
        </g>`;
            }
            else {
                const isT4 = effectiveTier === 4;
                const angles = isT4 ? [136, 120, 104, 88, 72, 56, 40, 24] : [132, 114, 96, 78, 60, 42];
                const buildLaurel = (s) => {
                    let out = `<path d="M${(CX + s * 83).toFixed(1)},259 A122,122 0 0 ${s === 1 ? 0 : 1} ${(CX + s * (isT4 ? 40 : 65)).toFixed(1)},${isT4 ? 65 : 83}" fill="none" stroke="${bezelFill}" stroke-width="4" stroke-linecap="round"/>`;
                    for (const deg of angles) {
                        const rad = ((deg - 90) * Math.PI) / 180;
                        const bx = CX + s * 124 * Math.cos(rad);
                        const by = CY + 124 * Math.sin(rad);
                        const rot = s === 1 ? deg - 90 : 90 - deg;
                        const sc = isT4 ? 1.92 : 1.72;
                        out += `
              <g transform="translate(${bx.toFixed(1)},${by.toFixed(1)}) rotate(${(rot - s * 28).toFixed(1)}) scale(${sc})">
                <path d="M0,0 C${s * 4},-6 ${s * 8},-12 ${s * 3},-18 C${s * -2},-13 ${s * -3},-6 0,0 Z" fill="${accentFill}" stroke="${p.stroke}" stroke-width="0.6"/>
              </g>
              <g transform="translate(${(bx - s * 5).toFixed(1)},${(by + 2).toFixed(1)}) rotate(${(rot + s * 22).toFixed(1)}) scale(${(sc * 0.88).toFixed(2)})">
                <path d="M0,0 C${s * 3.5},-5.5 ${s * 7},-11 ${s * 2.5},-16.5 C${s * -1.8},-12 ${s * -2.5},-5.5 0,0 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="0.6"/>
              </g>`;
                    }
                    return out;
                };
                overflow = `<g filter="url(#${uid}-soft-lift)">
          <path d="M140,270 L122,337 L151,319 L169,340 L176,277 Z" fill="url(#${uid}-leather)" stroke="${bezelFill}" stroke-width="2.2"/>
          <path d="M220,270 L238,337 L209,319 L191,340 L184,277 Z" fill="url(#${uid}-leather)" stroke="${bezelFill}" stroke-width="2.2"/>
          ${buildLaurel(-1)}
          ${buildLaurel(1)}
          ${isT4 ? `<polygon points="180,36 192,60 180,76 168,60" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.2"/>` : ""}
        </g>`;
            }
        }
        else if (shape === "shield") {
            if (effectiveTier === 2) {
                overflow = `<g filter="url(#${uid}-soft-lift)">
          <path d="M79,83 L104,76 L97,104 L76,97 Z" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.2"/>
          <path d="M281,83 L256,76 L263,104 L284,97 Z" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.2"/>
        </g>`;
            }
            else {
                const isT4 = effectiveTier === 4;
                overflow = `<g filter="url(#${uid}-soft-lift)">
          <path d="M112,81 C130,54 155,43 180,43 C205,43 230,54 248,81 L230,83 C216,65 198,58 180,58 C162,58 144,65 130,83 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.4"/>
          <polygon points="180,25 191,45 180,58 169,45" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.2"/>
          <path d="M86,90 C61,90 50,108 58,133 C65,122 76,119 88,122 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.3"/>
          <path d="M274,90 C299,90 310,108 302,133 C295,122 284,119 272,122 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.3"/>
          ${isT4 ? `
            <path d="M92,151 C65,158 54,187 68,216 C76,198 85,191 97,191 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.3"/>
            <path d="M268,151 C295,158 306,187 292,216 C284,198 275,191 263,191 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.3"/>
            <path d="M162,284 L180,328 L198,284 Z" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.4"/>
          ` : ""}
        </g>`;
            }
        }
        else if (shape === "hex") {
            // Perfectly symmetrical concentric astrolabe gimbal + 6 vertex calipers + 4 cardinal sights
            const ringR = 131;
            let pins = "";
            for (let i = 0; i < 6; i++) {
                const deg = i * 60;
                const [x1, y1] = polar(CX, CY, 104, deg);
                const [x2, y2] = polar(CX, CY, effectiveTier === 2 ? 126 : ringR, deg);
                pins += `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${bezelFill}" stroke-width="${effectiveTier === 4 ? 6 : 4.5}" stroke-linecap="round"/>`;
                pins += `<circle cx="${x2}" cy="${y2}" r="${effectiveTier === 4 ? 7 : 5.2}" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/>`;
            }
            if (effectiveTier === 2) {
                overflow = `<g filter="url(#${uid}-soft-lift)">${pins}</g>`;
            }
            else {
                const isT4 = effectiveTier === 4;
                const cardinals = [0, 90, 180, 270]
                    .map((deg) => {
                    const [tx, ty] = polar(CX, CY, isT4 ? 155 : 148, deg);
                    const [bl, bly] = polar(CX, CY, ringR - 2, deg - 4.5);
                    const [br, bry] = polar(CX, CY, ringR - 2, deg + 4.5);
                    return `<polygon points="${tx},${ty} ${bl},${bly} ${br},${bry}" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.1"/>`;
                })
                    .join("");
                overflow = `<g filter="url(#${uid}-soft-lift)">
          <circle cx="${CX}" cy="${CY}" r="${ringR}" fill="none" stroke="${bezelFill}" stroke-width="${isT4 ? 5.6 : 4}" opacity="0.94"/>
          ${isT4 ? `<circle cx="${CX}" cy="${CY}" r="${ringR + 11}" fill="none" stroke="${p.engrave}" stroke-width="1.8" stroke-dasharray="6 6" opacity="0.65"/>` : ""}
          ${pins}
          ${cardinals}
        </g>`;
            }
        }
        else if (shape === "lozenge") {
            const len = effectiveTier === 2 ? 18 : effectiveTier === 3 ? 25 : 36;
            const finials = `
        <polygon points="180,${61 - len} 191,65 180,76 169,65" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.1"/>
        <polygon points="180,${299 + len} 191,295 180,284 169,295" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.1"/>
        <polygon points="${61 - len},180 65,169 76,180 65,191" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.1"/>
        <polygon points="${299 + len},180 295,169 284,180 295,191" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="1.1"/>
      `;
            if (effectiveTier === 2) {
                overflow = `<g filter="url(#${uid}-soft-lift)">${finials}</g>`;
            }
            else {
                const isT4 = effectiveTier === 4;
                overflow = `<g filter="url(#${uid}-soft-lift)">
          <path d="M94,94 Q180,47 266,94 M94,266 Q180,313 266,266 M94,94 Q47,180 94,266 M266,94 Q313,180 266,266" fill="none" stroke="${bezelFill}" stroke-width="${isT4 ? 4.6 : 3.2}" opacity="0.9"/>
          ${finials}
          ${isT4 ? `<circle cx="94" cy="94" r="7" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/><circle cx="266" cy="94" r="7" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/><circle cx="94" cy="266" r="7" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/><circle cx="266" cy="266" r="7" fill="${accentFill}" stroke="${p.stroke}" stroke-width="1.1"/>` : ""}
        </g>`;
            }
        }
        else {
            // Sovereign Octagon — 8-Point Starburst Halo
            if (effectiveTier === 2) {
                overflow = `<circle cx="${CX}" cy="${CY}" r="124" fill="none" stroke="${bezelFill}" stroke-width="2.8" stroke-dasharray="10 7"/>`;
            }
            else {
                let starTips = "";
                for (let i = 0; i < 8; i++) {
                    const [tx, ty] = polar(CX, CY, effectiveTier === 4 ? 151 : 137, i * 45);
                    const [bl, bly] = polar(CX, CY, 104, i * 45 - 10);
                    const [br, bry] = polar(CX, CY, 104, i * 45 + 10);
                    starTips += `<polygon points="${tx},${ty} ${bl},${bly} ${br},${bry}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.2"/>`;
                }
                overflow = `<g filter="url(#${uid}-soft-lift)">
          ${starTips}
          ${effectiveTier === 4 ? `<circle cx="${CX}" cy="${CY}" r="133" fill="none" stroke="${accentFill}" stroke-width="3.4" opacity="0.85"/>` : ""}
        </g>`;
            }
        }
    }
    return `
    ${overflow}
    <path d="${geom.outer}" fill="${bezelFill}" stroke="${p.stroke}" stroke-width="1.5"/>
  `;
}
// ============================================================================
// STRAIGHTENED FRONT-ON 3D SCULPTURAL CENTERPIECES (19 BESPOKE EMBLEMS)
// ============================================================================
function renderEmblem(uid, emblem, p, tier) {
    switch (emblem) {
        case "open_tome": {
            const P = (x, y, z) => projectStraight3D(x, y, z, 180, 185, 26, 520);
            const pageArch = (u, maxH = 12) => maxH * Math.sin(Math.pow(u, 0.72) * Math.PI * 0.92);
            const boardZ = (u) => -2 + 2.5 * u;
            const W = 54, H_TOP = 35, H_BOT = -33, PAD_X = 5.5, PAD_Y = 4.5, BOARD_THICK = 3.8, PAGE_THICK = 14;
            const sampleEdge = (side, y, dz) => Array.from({ length: 15 }, (_, i) => {
                const u = i / 14;
                return P(side * u * W, y, boardZ(u) + dz + (dz > 0 ? pageArch(u, 10 * (dz / PAGE_THICK)) : 0));
            });
            const board = (side) => {
                const x0 = side * 3, x1 = side * (W + PAD_X), z0 = boardZ(0), z1 = boardZ(1.08);
                const top = [P(x0, H_TOP + PAD_Y, z0), P(x1, H_TOP + PAD_Y, z1), P(x1, H_BOT - PAD_Y, z1), P(x0, H_BOT - PAD_Y, z0)];
                const edge = [P(x0, H_BOT - PAD_Y, z0), P(x1, H_BOT - PAD_Y, z1), P(x1, H_BOT - PAD_Y, z1 - BOARD_THICK), P(x0, H_BOT - PAD_Y, z0 - BOARD_THICK)];
                const corner = [P(x1, H_BOT - PAD_Y, z1 + 0.4), P(x1 - side * 13, H_BOT - PAD_Y, boardZ(0.84) + 0.4), P(x1, H_BOT - PAD_Y + 13, z1 + 0.4)];
                return `<path d="${ptsToPath(edge)}" fill="${BADGE_COLORS.bookBoardEdge}" stroke="${p.stroke}" stroke-width="0.8"/><path d="${ptsToPath(top)}" fill="url(#${uid}-leather)" stroke="${p.stroke}" stroke-width="0.95"/><path d="${ptsToPath(corner)}" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.7"/>`;
            };
            const block = (side) => {
                const botF = sampleEdge(side, H_BOT, 0), topF = sampleEdge(side, H_BOT, PAGE_THICK);
                let leaves = "";
                for (let k = 1; k <= 4; k++) {
                    leaves += `<path d="${ptsToPath(sampleEdge(side, H_BOT, PAGE_THICK * (k / 5)), false)}" fill="none" stroke="${BADGE_COLORS.bookLeafLine}" stroke-width="0.65" stroke-opacity="0.72"/>`;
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
                    lines += `<path d="${ptsToPath(lp, false)}" fill="none" stroke="${BADGE_COLORS.engravingLine}" stroke-width="1" stroke-opacity="0.62"/>`;
                }
                const cap = side === -1
                    ? `<path d="${ptsToPath([
                        P(-0.82 * W, H_TOP - 7, boardZ(0.82) + PAGE_THICK + pageArch(0.82, 10) + 0.4),
                        P(-0.54 * W, H_TOP - 7, boardZ(0.54) + PAGE_THICK + pageArch(0.54, 10) + 0.4),
                        P(-0.54 * W, H_TOP - 22, boardZ(0.54) + PAGE_THICK + pageArch(0.54, 10) + 0.4),
                        P(-0.82 * W, H_TOP - 22, boardZ(0.82) + PAGE_THICK + pageArch(0.82, 10) + 0.4),
                    ])}" fill="${BADGE_COLORS.bookBookmark}" stroke="${p.engrave}" stroke-width="0.75"/>`
                    : "";
                return `<path d="${ptsToPath([...topF, ...botF.slice().reverse()])}" fill="url(#${uid}-page-stack)" stroke="${BADGE_COLORS.bookBlockEdge}" stroke-width="0.95"/>${leaves}<path d="${ptsToPath(sheet)}" fill="url(#${uid}-page-${side === -1 ? "L" : "R"})" stroke="${BADGE_COLORS.bookPageEdge}" stroke-width="0.95"/>${cap}${lines}`;
            };
            const rib = [P(-2.5, H_BOT + 10, PAGE_THICK + 0.5), P(2.5, H_BOT + 10, PAGE_THICK + 0.5), P(3.2, H_BOT - 3, PAGE_THICK - 2), P(4.2, H_BOT - 10, -15), P(0, H_BOT - 8, -9), P(-4.2, H_BOT - 10, -15), P(-3.2, H_BOT - 3, PAGE_THICK - 2)];
            const pen = tier >= 3
                ? `<path d="${ptsToPath([P(-6, -9, PAGE_THICK + 1), P(42, 31, PAGE_THICK + 1), P(46, 26, PAGE_THICK + 1), P(-2, -14, PAGE_THICK + 1)])}" fill="${BADGE_COLORS.bookPageShadow}" fill-opacity="0.32"/>
             <path d="${ptsToPath([P(6, -3, PAGE_THICK + 13), P(46, 34, PAGE_THICK + 30), P(42, 39, PAGE_THICK + 30), P(1, 4, PAGE_THICK + 13)])}" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
             <path d="${ptsToPath([P(-10, -12, PAGE_THICK + 5), P(1, -10, PAGE_THICK + 10), P(6, -3, PAGE_THICK + 13), P(1, 4, PAGE_THICK + 13), P(-4, -1, PAGE_THICK + 10)])}" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.9"/>`
                : "";
            return `<g filter="url(#${uid}-shadow)">${board(-1)}${board(1)}${block(-1)}${block(1)}<line x1="${P(0, H_TOP, boardZ(0) + PAGE_THICK).sx}" y1="${P(0, H_TOP, boardZ(0) + PAGE_THICK).sy}" x2="${P(0, H_BOT, boardZ(0) + PAGE_THICK).sx}" y2="${P(0, H_BOT, boardZ(0) + PAGE_THICK).sy}" stroke="${BADGE_COLORS.bookSpine}" stroke-width="1.6"/><path d="${ptsToPath(rib)}" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.8"/>${pen}</g>`;
        }
        case "armillary_sphere": {
            const segs = [];
            const rot3 = (pt, rxD, ryD, rzD) => {
                let [x, y, z] = pt;
                const rx = (rxD * Math.PI) / 180, ry = (ryD * Math.PI) / 180, rz = (rzD * Math.PI) / 180;
                const y1 = y * Math.cos(rx) - z * Math.sin(rx), z1 = y * Math.sin(rx) + z * Math.cos(rx);
                y = y1;
                z = z1;
                const x2 = x * Math.cos(ry) + z * Math.sin(ry), z2 = -x * Math.sin(ry) + z * Math.cos(ry);
                x = x2;
                z = z2;
                return [x * Math.cos(rz) - y * Math.sin(rz), x * Math.sin(rz) + y * Math.cos(rz), z];
            };
            const proj = (pt) => {
                const s = 480 / (480 - pt[2]);
                return { sx: +(CX + pt[0] * s).toFixed(2), sy: +(CY - pt[1] * s).toFixed(2), z: pt[2] };
            };
            const addRing = (radius, bandW, rx, ry, rz, cF, cB, steps = 40) => {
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
                        svg: `<path d="${ptsToPath(q)}" fill="${isF ? cF : cB}" stroke="${isF ? p.stroke : BADGE_COLORS.orreryBackEdge}" stroke-width="0.48" stroke-linejoin="round"/>`,
                    });
                }
            };
            addRing(52, 7, 10, 0, 0, `url(#${uid}-gold)`, `url(#${uid}-gold-dark)`, 44);
            addRing(46, 6.2, 72, 0, 18, `url(#${uid}-accent)`, p.accentDeep, 40);
            addRing(40, 5.2, 72, 0, -18, `url(#${uid}-gold)`, `url(#${uid}-gold-dark)`, 36);
            const pTop = proj(rot3([0, 62, 0], 10, 0, 0)), pBot = proj(rot3([0, -62, 0], 10, 0, 0));
            segs.push({ z: -1, svg: `<line x1="${pTop.sx}" y1="${pTop.sy}" x2="${pBot.sx}" y2="${pBot.sy}" stroke="url(#${uid}-gold)" stroke-width="2.8" stroke-linecap="round"/><circle cx="${pTop.sx}" cy="${pTop.sy}" r="4" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.8"/><circle cx="${pBot.sx}" cy="${pBot.sy}" r="4" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.8"/>` });
            segs.push({ z: 0, svg: `<circle cx="${CX}" cy="${CY}" r="14" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.95"/><circle cx="${CX - 4}" cy="${CY - 4}" r="4.5" fill="${BADGE_COLORS.white}" fill-opacity="0.7"/>` });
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
        <path d="M138,216 L138,174 A42,42 0 0,1 222,174 L222,216 Z" fill="${BADGE_COLORS.emblemWell}"/>
        <path d="M140,216 L140,174 A40,40 0 0,1 220,174 L220,216 L210,210 L210,176 A30,30 0 0,0 150,176 L150,210 Z" fill="url(#${uid}-gold-dark)" stroke="${p.stroke}" stroke-width="0.85"/>
        <polygon points="140,216 152,206 208,206 220,216" fill="${BADGE_COLORS.hearthStone}" stroke="${p.stroke}" stroke-width="0.8"/>
        <circle cx="180" cy="194" r="46" fill="url(#${uid}-fire-glow)"/>
        <path d="M124,218 L124,174 C124,141 149,118 180,118 C211,118 236,141 236,174 L236,218 L218,218 L218,175 C218,152 201,136 180,136 C159,136 142,152 142,175 L142,218 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1.05"/>
        ${joints}
        <polygon points="168,111 192,111 187,139 173,139" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
        <polygon points="116,214 244,214 248,221 112,221" fill="${p.goldHi}" stroke="${p.stroke}" stroke-width="0.85"/>
        <polygon points="112,221 248,221 242,231 118,231" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <path d="M148,204 Q180,212 212,204 L208,215 Q180,222 152,215 Z" fill="${BADGE_COLORS.hearthGrate}" stroke="${BADGE_COLORS.hearthGrateEdge}" stroke-width="0.85"/>
        <line x1="158" y1="205" x2="158" y2="216" stroke="${p.goldHi}" stroke-width="1.3"/><line x1="169" y1="207" x2="169" y2="218" stroke="${p.goldHi}" stroke-width="1.3"/><line x1="180" y1="208" x2="180" y2="219" stroke="${BADGE_COLORS.hearthGrateGlow}" stroke-width="1.5"/><line x1="191" y1="207" x2="191" y2="218" stroke="${p.goldHi}" stroke-width="1.3"/><line x1="202" y1="205" x2="202" y2="216" stroke="${p.goldHi}" stroke-width="1.3"/>
        <path d="M180,136 C192,154 205,166 205,187 C205,202 194,209 180,209 C166,209 155,202 155,187 C155,172 164,162 168,150 C170,159 173,161 174,158 C175,148 177,141 180,136 Z" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="0.95"/>
        <path d="M180,149 C189,163 197,173 197,189 C197,201 189,207 180,207 C171,207 163,201 163,189 C163,178 171,165 180,149 Z" fill="url(#${uid}-core)"/>
        <path d="M180,170 C186,180 189,187 189,195 C189,203 185,206 180,206 C175,206 171,203 171,195 C171,187 174,180 180,170 Z" fill="${BADGE_COLORS.hearthFlame}"/>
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
        <line x1="140" y1="194" x2="220" y2="194" stroke="${BADGE_COLORS.engravingLine}" stroke-width="1.2" stroke-opacity="0.65"/>
        <line x1="140" y1="204" x2="206" y2="204" stroke="${BADGE_COLORS.engravingLine}" stroke-width="1.2" stroke-opacity="0.65"/>
        <ellipse cx="180" cy="186" rx="28" ry="12" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <ellipse cx="180" cy="183" rx="22" ry="8.5" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.85"/>
        <path d="M168,180 C168,162 174,154 174,142 C168,136 168,122 180,120 C192,122 192,136 186,142 C186,154 192,162 192,180 Z" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1"/>
        <circle cx="180" cy="131" r="6" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.75"/>
      </g>`;
        case "hearth_lantern":
            return `<g filter="url(#${uid}-shadow)">
        <circle cx="180" cy="182" r="44" fill="url(#${uid}-fire-glow)" opacity="0.72"/>
        <polygon points="146,146 214,146 204,218 156,218" fill="${BADGE_COLORS.instrumentWell}" stroke="url(#${uid}-gold)" stroke-width="2.5"/>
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
        <ellipse cx="180" cy="184" rx="20" ry="6" fill="${BADGE_COLORS.emblemWell}" stroke="${p.goldHi}" stroke-width="1"/>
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
        <path d="M156,132 L204,132 C204,162 186,174 186,180 C186,186 204,198 204,228 L156,228 C156,198 174,186 174,180 C174,174 156,162 156,132 Z" fill="${BADGE_COLORS.instrumentWell}" stroke="${p.goldHi}" stroke-width="1.4"/>
        <polygon points="164,148 196,148 180,174" fill="url(#${uid}-core)"/>
        <polygon points="162,226 198,226 180,202" fill="url(#${uid}-core)"/>
        <line x1="180" y1="176" x2="180" y2="204" stroke="${BADGE_COLORS.hourglassSand}" stroke-width="1.4" stroke-dasharray="2 2"/>
      </g>`;
        case "manuscript_stack":
            return `<g filter="url(#${uid}-shadow)">
        <polygon points="124,202 180,224 236,202 236,214 180,236 124,214" fill="url(#${uid}-page-stack)" stroke="${p.stroke}" stroke-width="0.9"/>
        <polygon points="124,186 180,208 236,186 236,198 180,220 124,198" fill="url(#${uid}-page-stack)" stroke="${p.stroke}" stroke-width="0.9"/>
        <polygon points="124,170 180,148 236,170 180,192" fill="url(#${uid}-page-L)" stroke="${p.stroke}" stroke-width="1"/>
        <line x1="152" y1="168" x2="196" y2="182" stroke="${BADGE_COLORS.engravingLine}" stroke-width="1.1" stroke-opacity="0.65"/>
        <line x1="164" y1="161" x2="208" y2="175" stroke="${BADGE_COLORS.engravingLine}" stroke-width="1.1" stroke-opacity="0.65"/>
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
        <polygon points="169,134 191,134 202,216 158,216" fill="${BADGE_COLORS.instrumentWell}" stroke="${p.goldHi}" stroke-width="1"/>
        <line x1="180" y1="212" x2="206" y2="136" stroke="url(#${uid}-gold)" stroke-width="3.2" stroke-linecap="round"/>
        <polygon points="196,154 208,158 202,170 190,166" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.85"/>
        <rect x="138" y="220" width="84" height="10" rx="2" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="0.95"/>
      </g>`;
        case "optical_loupe":
            return `<g filter="url(#${uid}-shadow)">
        <circle cx="174" cy="168" r="40" fill="url(#${uid}-gold)" stroke="${p.stroke}" stroke-width="1.1"/>
        <circle cx="174" cy="168" r="32" fill="${BADGE_COLORS.emblemWell}" stroke="${p.goldHi}" stroke-width="1"/>
        <circle cx="174" cy="168" r="28" fill="url(#${uid}-fire-glow)" opacity="0.65"/>
        <path d="M156,154 A22,22 0 0,1 188,150" fill="none" stroke="${BADGE_COLORS.white}" stroke-width="2.2" stroke-opacity="0.72" stroke-linecap="round"/>
        <polygon points="200,192 208,184 234,218 224,228" fill="url(#${uid}-accent)" stroke="${p.stroke}" stroke-width="1"/>
        <circle cx="174" cy="168" r="7" fill="url(#${uid}-core)" stroke="${p.stroke}" stroke-width="0.8"/>
      </g>`;
        case "clockwork_gears": {
            const gear = (cx, cy, r, teeth, fill) => {
                let d = "";
                for (let i = 0; i < teeth * 2; i++) {
                    const rad = i % 2 === 0 ? r + 6 : r;
                    const [x, y] = polar(cx, cy, rad, (360 / (teeth * 2)) * i);
                    d += `${i === 0 ? "M" : "L"}${x},${y}`;
                }
                return `<path d="${d}Z" fill="${fill}" stroke="${p.stroke}" stroke-width="0.9"/><circle cx="${cx}" cy="${cy}" r="${r * 0.44}" fill="${BADGE_COLORS.emblemWell}" stroke="${p.goldHi}" stroke-width="1.1"/>`;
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
        <circle cx="180" cy="193" r="6.5" fill="${BADGE_COLORS.keyhole}" stroke="${p.goldHi}" stroke-width="0.9"/>
        <polygon points="177,197 183,197 185,210 175,210" fill="${BADGE_COLORS.keyhole}"/>
      </g>`;
    }
}
function renderBadgeSvg({ uid, symbol, shape, tier = 1, locked = false, fx = "none", size = 78, }) {
    const meta = resolveBadgeMeta(symbol);
    const resolvedShape = shape ?? meta.defaultShape;
    const safeTier = Math.max(1, Math.min(4, tier || 1));
    const p = locked ? LOCKED_PALETTE : METAL_PALETTES[safeTier];
    const emblemId = locked ? "padlock" : meta.emblem;
    const v2Shape = resolveV2Shape(resolvedShape, meta.line);
    const geom = getV2ShapePaths(v2Shape);
    const clipWell = geom.isCircleInner ? `<circle cx="${CX}" cy="${CY}" r="${geom.innerR}"/>` : `<path d="${geom.inner}"/>`;
    const wellFillEl = geom.isCircleInner
        ? `<circle cx="${CX}" cy="${CY}" r="${geom.innerR}" fill="url(#${uid}-well)" stroke="${p.engrave}" stroke-width="1.4"/>`
        : `<path d="${geom.inner}" fill="url(#${uid}-well)" stroke="${p.engrave}" stroke-width="1.4"/>`;
    const wellOutline = geom.isCircleInner
        ? `<circle cx="${CX}" cy="${CY}" r="${geom.innerR}" fill="none" stroke="${p.rimGlow}" stroke-width="2" filter="url(#${uid}-glow)" opacity="0.76"/>`
        : `<path d="${geom.inner}" fill="none" stroke="${p.rimGlow}" stroke-width="2" filter="url(#${uid}-glow)" opacity="0.76"/>`;
    const clipOuter = `<path d="${geom.outer}"/>`;
    const clipBezel = `<path d="${geom.outer}"/>`;
    let fxOver = "";
    if (!locked && fx === "sheen") {
        fxOver = `<g clip-path="url(#${uid}-outer-clip)" opacity="0.88"><polygon points="74,40 132,40 278,320 220,320" fill="url(#${uid}-sheen)"/></g>${starGlint(128, 108, 14, BADGE_COLORS.sheenGlint, 0.92)}`;
    }
    else if (!locked && fx === "foil") {
        fxOver = `<g clip-path="url(#${uid}-bezel-clip)" style="mix-blend-mode:screen" opacity="0.65"><rect x="60" y="60" width="240" height="240" fill="url(#${uid}-foil)"/></g>${starGlint(238, 118, 14, BADGE_COLORS.foilGlint, 0.9)}`;
    }
    else if (!locked && fx === "aura") {
        fxOver = `<ellipse cx="180" cy="180" rx="156" ry="60" transform="rotate(-24 180 180)" fill="none" stroke="${BADGE_COLORS.auraRing}" stroke-width="1.5" stroke-opacity="0.62" filter="url(#${uid}-glow)"/>${starGlint(284, 120, 14, BADGE_COLORS.auraGlint, 0.92)}`;
    }
    const showMoltenRim = !locked && (safeTier === 4 || fx === "molten");
    const showCrownGlint = !locked && safeTier === 4;
    const hoverRimEl = !locked && safeTier >= 3
        ? `<path d="${geom.outer}" fill="none" stroke="${safeTier === 4 ? BADGE_COLORS.flameGlowLight : BADGE_COLORS.rimGlowInner}" stroke-width="${safeTier === 4 ? 4.2 : 2.6}" stroke-linejoin="round" filter="url(#${uid}-glow)" class="hw-satin-seal__svg-rim"/>`
        : "";
    const hoverSheenEl = !locked
        ? `<g clip-path="url(#${uid}-outer-clip)" class="hw-satin-seal__svg-sheen-clip"><polygon points="-140,36 -56,36 86,324 2,324" fill="url(#${uid}-sheen)" class="hw-satin-seal__svg-sheen"/></g>`
        : "";
    const hoverGlintsEl = !locked && safeTier >= 2
        ? `<g class="hw-satin-seal__svg-glint hw-satin-seal__svg-glint--a">${starGlint(128, 108, 15, safeTier >= 3 ? BADGE_COLORS.crownGlint : BADGE_COLORS.sheenGlint, 1)}</g><g class="hw-satin-seal__svg-glint hw-satin-seal__svg-glint--b">${starGlint(238, 240, 12, safeTier >= 3 ? BADGE_COLORS.crownGlint : BADGE_COLORS.sheenGlint, 1)}</g>`
        : "";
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
        <stop offset="0%" stop-color="${BADGE_COLORS.leatherLight}"/><stop offset="55%" stop-color="${BADGE_COLORS.leatherMid}"/><stop offset="100%" stop-color="${BADGE_COLORS.leatherDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-page-L" x1="0%" y1="10%" x2="100%" y2="20%">
        <stop offset="0%" stop-color="${BADGE_COLORS.pageLight}"/><stop offset="52%" stop-color="${BADGE_COLORS.pageMid}"/><stop offset="86%" stop-color="${BADGE_COLORS.pageShade}"/><stop offset="100%" stop-color="${BADGE_COLORS.pageDeep}"/>
      </linearGradient>
      <linearGradient id="${uid}-page-R" x1="0%" y1="20%" x2="100%" y2="10%">
        <stop offset="0%" stop-color="${BADGE_COLORS.pageRightEdge}"/><stop offset="15%" stop-color="${BADGE_COLORS.pageRightShade}"/><stop offset="55%" stop-color="${BADGE_COLORS.pageRightLight}"/><stop offset="100%" stop-color="${BADGE_COLORS.pageRightMid}"/>
      </linearGradient>
      <linearGradient id="${uid}-page-stack" x1="0%" y1="0%" x2="0%" y2="100%">
        <stop offset="0%" stop-color="${BADGE_COLORS.pageStackLight}"/><stop offset="48%" stop-color="${BADGE_COLORS.pageStackMid}"/><stop offset="100%" stop-color="${BADGE_COLORS.pageStackDeep}"/>
      </linearGradient>
      <radialGradient id="${uid}-well" cx="50%" cy="46%" r="58%">
        <stop offset="0%" stop-color="${p.wellCenter}"/><stop offset="100%" stop-color="${p.wellEdge}"/>
      </radialGradient>
      <linearGradient id="${uid}-core" x1="50%" y1="0%" x2="50%" y2="100%">
        <stop offset="0%" stop-color="${p.coreHi}"/><stop offset="55%" stop-color="${p.coreMid}"/><stop offset="100%" stop-color="${p.coreLo}"/>
      </linearGradient>
      <radialGradient id="${uid}-fire-glow" cx="50%" cy="50%" r="50%">
        <stop offset="0%" stop-color="${BADGE_COLORS.flameGlowLight}" stop-opacity="0.8"/><stop offset="45%" stop-color="${BADGE_COLORS.flameGlowMid}" stop-opacity="0.32"/><stop offset="100%" stop-color="${BADGE_COLORS.flameGlowEdge}" stop-opacity="0"/>
      </radialGradient>
      <radialGradient id="${uid}-bloom" cx="50%" cy="50%" r="50%">
        <stop offset="44%" stop-color="${BADGE_COLORS.rimGlowInner}" stop-opacity="0.22"/><stop offset="76%" stop-color="${BADGE_COLORS.rimGlowMid}" stop-opacity="0.08"/><stop offset="100%" stop-color="${BADGE_COLORS.rimGlowEdge}" stop-opacity="0"/>
      </radialGradient>
      <linearGradient id="${uid}-sheen" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="0%" stop-color="${BADGE_COLORS.sheen}" stop-opacity="0"/><stop offset="50%" stop-color="${BADGE_COLORS.sheen}" stop-opacity="0.5"/><stop offset="100%" stop-color="${BADGE_COLORS.sheen}" stop-opacity="0"/>
      </linearGradient>
      <linearGradient id="${uid}-foil" x1="0%" y1="0%" x2="100%" y2="100%">
        <stop offset="0%" stop-color="${BADGE_COLORS.foilCoral}"/><stop offset="25%" stop-color="${BADGE_COLORS.foilGold}"/><stop offset="50%" stop-color="${BADGE_COLORS.foilRose}"/><stop offset="75%" stop-color="${BADGE_COLORS.foilBlue}"/><stop offset="100%" stop-color="${BADGE_COLORS.foilPeach}"/>
      </linearGradient>
      <filter id="${uid}-shadow" x="-25%" y="-25%" width="150%" height="150%">
        <feDropShadow dx="0" dy="4" stdDeviation="3.5" flood-color="${BADGE_COLORS.shadow}" flood-opacity="0.82"/>
      </filter>
      <filter id="${uid}-soft-lift" x="-20%" y="-20%" width="140%" height="140%">
        <feDropShadow dx="0" dy="2.5" stdDeviation="2.2" flood-color="${BADGE_COLORS.innerShadow}" flood-opacity="0.7"/>
      </filter>
      <filter id="${uid}-glow" x="-35%" y="-35%" width="170%" height="170%">
        <feGaussianBlur stdDeviation="3" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
      </filter>
      <clipPath id="${uid}-well-clip">${clipWell}</clipPath>
      <clipPath id="${uid}-outer-clip">${clipOuter}</clipPath>
      <clipPath id="${uid}-bezel-clip">${clipBezel}</clipPath>
    </defs>
    ${!locked && safeTier === 4 ? `<circle cx="${CX}" cy="${CY}" r="168" fill="url(#${uid}-bloom)"/>` : ""}
    ${renderOuterFrame(uid, v2Shape, p, safeTier, locked)}
    ${wellFillEl}
    <g clip-path="url(#${uid}-well-clip)">
      ${renderWellPattern(meta.line, p, safeTier, locked)}
      ${renderEmblem(uid, emblemId, p, safeTier)}
    </g>
    ${showMoltenRim ? wellOutline : ""}
    ${hoverRimEl}
    ${hoverSheenEl}
    ${hoverGlintsEl}
    ${showCrownGlint ? starGlint(180, 28, 11, BADGE_COLORS.crownGlint, 0.9) : ""}
    ${fxOver}
  </svg>`;
}

  w.hwRenderBadgeSvg = renderBadgeSvg;
})(window);
