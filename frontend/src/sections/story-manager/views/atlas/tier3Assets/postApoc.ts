import type { Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4BroadleafTree,
  l4CastShadowRect,
  l4ContactShadow,
  l4Cylinder34,
  l4Dome34,
  l4GlowBloom,
  l4MetalPanel,
  l4PitchedBuilding34,
  l4RockCluster,
  l4TimberBridge34,
  l4WoodPlanks,
} from "./level4Primitives";

/* ============================================================================
   Level 4 Post-Apocalyptic Wasteland Procedural Library — 40 Distinct Assets
   100% pure Canvas 2D 3/4 procedural art:
   - Weathered corrugated rust roofs, cracked 3/4 concrete shells, rebar
   - Rusted cylindrical silos/barrels, faceted rubble, overgrown moss & vines
   - Emissive bonfires, toxic green pools, irradiated craters & mutant spores
============================================================================ */

const RUST_CYL: readonly [string, string, string] = ["#522b1e", "#8f4e34", "#6e3925"];
const STEEL_CYL: readonly [string, string, string] = ["#363d44", "#67727c", "#49525a"];
const CONCRETE_ROCK: readonly [string, string, string] = ["#9e968a", "#787167", "#4d4841"];
const RUST_ROCK: readonly [string, string, string] = ["#8c624c", "#6a4836", "#422c20"];

function drawConcreteCracks(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  rng: () => number,
  count = 3,
): void {
  ctx.save();
  ctx.strokeStyle = "rgba(22, 18, 14, 0.72)";
  ctx.lineWidth = 1.1;
  for (let i = 0; i < count; i++) {
    let px = x + w * (0.15 + rng() * 0.7);
    let py = y + h * (0.15 + rng() * 0.7);
    ctx.beginPath();
    ctx.moveTo(px, py);
    for (let seg = 0; seg < 3; seg++) {
      px += (rng() - 0.5) * w * 0.28;
      py += (rng() - 0.5) * h * 0.28;
      ctx.lineTo(px, py);
    }
    ctx.stroke();
  }
  ctx.restore();
}

function drawCorrugation(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  vertical = true,
  step = 4,
): void {
  ctx.save();
  ctx.strokeStyle = "rgba(24, 14, 9, 0.28)";
  ctx.lineWidth = 0.85;
  if (vertical) {
    for (let px = x + step; px < x + w - 1; px += step) {
      ctx.beginPath();
      ctx.moveTo(px, y + 1);
      ctx.lineTo(px, y + h - 1);
      ctx.stroke();
    }
  } else {
    for (let py = y + step; py < y + h - 1; py += step) {
      ctx.beginPath();
      ctx.moveTo(x + 1, py);
      ctx.lineTo(x + w - 1, py);
      ctx.stroke();
    }
  }
  ctx.restore();
}

function drawMossVines(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  rx: number,
  ry: number,
  rng: () => number,
  count = 5,
): void {
  ctx.save();
  for (let i = 0; i < count; i++) {
    const px = cx + (rng() - 0.5) * rx * 1.4;
    const py = cy + (rng() - 0.5) * ry * 1.4;
    const r = Math.max(2, Math.min(rx, ry) * (0.14 + rng() * 0.16));
    ctx.fillStyle = i % 2 === 0 ? "rgba(74, 108, 52, 0.78)" : "rgba(104, 138, 66, 0.72)";
    ctx.beginPath();
    ctx.ellipse(px, py, r * 1.25, r * 0.82, rng() * Math.PI, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

function drawWheelPairs(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  xs: readonly number[],
  wheelW: number,
  wheelH: number,
): void {
  ctx.save();
  for (const frac of xs) {
    const wx = x + w * frac - wheelW * 0.5;
    for (const wy of [y - wheelH * 0.45, y + h - wheelH * 0.55]) {
      ctx.fillStyle = "#1c1a19";
      ctx.strokeStyle = "#0e0c0b";
      ctx.lineWidth = 0.9;
      ctx.beginPath();
      ctx.roundRect(wx, wy, wheelW, wheelH, 1.5);
      ctx.fill();
      ctx.stroke();
    }
  }
  ctx.restore();
}

export const TIER3_POST_APOC_ASSETS: readonly Tier3AssetSpec[] = [
  /* 1. Collapsed Roof Shell */
  {
    id: "pa_ruined_shell",
    name: "Collapsed Roof Shell",
    category: "post_apoc",
    domain: "building",
    footprintM: [20, 14],
    draw: (ctx, s, rng) => {
      const w = s * 0.82;
      const h = s * 0.52;
      const wallH = s * 0.14;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, x, y, w, h, wallH, "#8d8478", "#655d53", "#4e473f", "#1a1410");
      // Jagged collapsed interior pit
      ctx.fillStyle = "#26201b";
      ctx.beginPath();
      ctx.moveTo(x + w * 0.12, y + h * 0.14);
      ctx.lineTo(x + w * 0.68, y + h * 0.18);
      ctx.lineTo(x + w * 0.56, y + h * 0.82);
      ctx.lineTo(x + w * 0.14, y + h * 0.78);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = "#16120e";
      ctx.lineWidth = 1.2;
      ctx.stroke();
      // Exposed rusted rebar beams across pit
      ctx.strokeStyle = "#7a442d";
      ctx.lineWidth = 1.3;
      for (let i = 0; i < 3; i++) {
        const by = y + h * (0.28 + i * 0.22);
        ctx.beginPath();
        ctx.moveTo(x + w * 0.12, by);
        ctx.lineTo(x + w * 0.46 + (rng() - 0.5) * w * 0.14, by + (rng() - 0.5) * 4);
        ctx.stroke();
      }
      l4RockCluster(ctx, x + w * 0.32, y + h * 0.54, s * 0.14, CONCRETE_ROCK, rng, true);
      drawConcreteCracks(ctx, x, y, w, h, rng, 3);
      drawMossVines(ctx, x + w * 0.78, y + h * 0.32, w * 0.18, h * 0.25, rng, 4);
    },
  },

  /* 2. Rusted Steel Bunker */
  {
    id: "pa_rusted_bunker",
    name: "Rusted Steel Bunker",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [18, 14],
    draw: (ctx, s, rng) => {
      const w = s * 0.8;
      const h = s * 0.48;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.3;
      l4Box34(ctx, x, y, w, h, wallH, "#995c40", "#6c3c27", "#4c2c1e", "#19110c", 3);
      drawCorrugation(ctx, x + 2, y + 2, w - 4, h - 4, true, Math.max(3.5, w * 0.08));
      // Armored firing slit on south facade
      ctx.fillStyle = "#181311";
      ctx.fillRect(x + w * 0.22, y + h + wallH * 0.32, w * 0.56, wallH * 0.3);
      ctx.strokeStyle = "#8c573c";
      ctx.lineWidth = 1;
      ctx.strokeRect(x + w * 0.22, y + h + wallH * 0.32, w * 0.56, wallH * 0.3);
      // Roof hatch & vent pipe
      l4Cylinder34(ctx, -w * 0.16, y + h * 0.48, s * 0.11, s * 0.06, RUST_CYL, "#7c4730", "#3a2117");
      l4Cylinder34(ctx, w * 0.24, y + h * 0.42, s * 0.055, s * 0.12, STEEL_CYL, "#5a636c", "#202428");
      drawMossVines(ctx, x + w * 0.14, y + h * 0.8, w * 0.16, h * 0.18, rng, 3);
    },
  },

  /* 3. Scrap-Walled Gatehouse */
  {
    id: "pa_scrap_gate",
    name: "Scrap-Walled Gatehouse",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [18, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.24;
      const wallH = s * 0.14;
      // Central barred scrap gate lintel
      l4Box34(ctx, -w * 0.28, -h * 0.45, w * 0.56, h * 0.86, wallH * 0.85, "#8b543a", "#5d3423", "#3f2419", "#18100c");
      drawCorrugation(ctx, -w * 0.26, -h * 0.42, w * 0.52, h * 0.8, true, 4);
      // Twin flanking scrap bastions
      for (const bx of [-w * 0.5, w * 0.24]) {
        l4Box34(ctx, bx, -h * 0.72, w * 0.26, h * 1.38, wallH * 1.15, "#a06d4e", "#704832", "#4e3324", "#18100c", 2);
        l4MetalPanel(ctx, bx + 3, -h * 0.56, w * 0.26 - 6, h * 0.42, "#7e513a", "#4f3122");
      }
      // Spiked steel barricade teeth across south lip
      ctx.strokeStyle = "#261c16";
      ctx.lineWidth = 1.4;
      for (let i = -3; i <= 3; i++) {
        const sx = i * (w * 0.07);
        ctx.beginPath();
        ctx.moveTo(sx, h * 0.55);
        ctx.lineTo(sx + (rng() - 0.5) * 3, h * 0.92);
        ctx.stroke();
      }
    },
  },

  /* 4. Scaffold Watchtower */
  {
    id: "pa_scaffold_tower",
    name: "Scaffold Watchtower",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [8, 8],
    draw: (ctx, s, rng) => {
      const b = s * 0.48;
      const wallH = s * 0.22;
      l4ContactShadow(ctx, s * 0.08, s * 0.26, b * 0.82, b * 0.46, 0.48);
      // Cross-braced steel scaffold stilts
      ctx.strokeStyle = "#5c4230";
      ctx.lineWidth = 2.2;
      ctx.beginPath();
      ctx.moveTo(-b * 0.44, -b * 0.1); ctx.lineTo(-b * 0.48, b * 0.62);
      ctx.moveTo(b * 0.44, -b * 0.1); ctx.lineTo(b * 0.48, b * 0.62);
      ctx.moveTo(-b * 0.46, b * 0.18); ctx.lineTo(b * 0.46, b * 0.54);
      ctx.moveTo(b * 0.46, b * 0.18); ctx.lineTo(-b * 0.46, b * 0.54);
      ctx.stroke();
      // Elevated planked deck & rusted tin roof
      l4Box34(ctx, -b * 0.5, -b * 0.52, b, b * 0.72, wallH * 0.5, "#9c724c", "#6f4e32", "#4e3622", "#18100a");
      l4WoodPlanks(ctx, -b * 0.46, -b * 0.48, b * 0.92, b * 0.64, false, "#8c6542", 4);
      l4PitchedBuilding34(ctx, -b * 0.44, -b * 0.56, b * 0.88, b * 0.56, wallH * 0.34, "rust", true, {
        facadeColor: "#6e513c",
        timberFrame: false,
        litWindows: false,
        rng,
      });
    },
  },

  /* 5. Fractured Highway Span */
  {
    id: "pa_cracked_overpass",
    name: "Fractured Highway Span",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [26, 10],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.34;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.35;
      // Support piers beneath deck
      for (const px of [-w * 0.34, w * 0.24]) {
        l4Box34(ctx, px, y + h * 0.6, w * 0.12, h * 0.36, wallH * 0.9, "#7d776d", "#5e5850", "#45403a", "#181512");
      }
      // Left intact concrete slab
      l4Box34(ctx, x, y, w * 0.52, h, wallH * 0.48, "#948e84", "#706a61", "#544f48", "#181512");
      // Right tilted/fractured slab
      ctx.save();
      ctx.translate(w * 0.04, 2);
      ctx.rotate(0.06);
      l4Box34(ctx, 0, y, w * 0.46, h, wallH * 0.48, "#8b857b", "#686259", "#4c4740", "#181512");
      ctx.restore();
      // Faded yellow lane dashes & jagged rebar gap
      ctx.strokeStyle = "rgba(210, 174, 86, 0.56)";
      ctx.lineWidth = 1.6;
      ctx.setLineDash([5, 4]);
      ctx.beginPath();
      ctx.moveTo(x + 6, y + h * 0.5);
      ctx.lineTo(x + w * 0.48, y + h * 0.5);
      ctx.stroke();
      ctx.setLineDash([]);
      drawConcreteCracks(ctx, x, y, w, h, rng, 4);
      drawMossVines(ctx, x + w * 0.5, y + h * 0.5, w * 0.16, h * 0.4, rng, 4);
    },
  },

  /* 6. Overgrown Glasshouse */
  {
    id: "pa_overgrown_greenhouse",
    name: "Overgrown Glasshouse",
    category: "post_apoc",
    domain: "building",
    footprintM: [18, 12],
    draw: (ctx, s, rng) => {
      const w = s * 0.8;
      const h = s * 0.5;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.3;
      l4PitchedBuilding34(ctx, x, y, w, h, wallH, "moss", true, {
        facadeColor: "#6b7466",
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Shattered glass skylight ribs
      ctx.fillStyle = "rgba(164, 210, 198, 0.34)";
      ctx.fillRect(x + 2, y + 2, w * 0.62, h - 4);
      ctx.strokeStyle = "rgba(38, 48, 42, 0.72)";
      ctx.lineWidth = 1.0;
      for (let i = 1; i <= 4; i++) {
        const gx = x + (i / 5) * w;
        ctx.beginPath();
        ctx.moveTo(gx, y);
        ctx.lineTo(gx, y + h);
        ctx.stroke();
      }
      // Lush wild canopy bursting through roof
      l4BroadleafTree(ctx, x + w * 0.74, y + h * 0.46, s * 0.19, "olive", rng, false);
      drawMossVines(ctx, x + w * 0.3, y + h * 0.6, w * 0.4, h * 0.35, rng, 5);
    },
  },

  /* 7. Scrap Wind Generator */
  {
    id: "pa_jury_rig_wind",
    name: "Scrap Wind Generator",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [8, 8],
    draw: (ctx, s, rng) => {
      const r = s * 0.38;
      l4ContactShadow(ctx, s * 0.08, s * 0.24, r * 0.82, r * 0.42, 0.45);
      // Rusted mast tower
      l4Cylinder34(ctx, 0, s * 0.12, s * 0.08, s * 0.28, RUST_CYL, "#7e4a32", "#4a2a1c", [0.35, 0.72]);
      // Welded hub & 4 salvaged sheet-metal turbine blades
      ctx.save();
      ctx.translate(0, -s * 0.06);
      for (let i = 0; i < 4; i++) {
        ctx.save();
        ctx.rotate((i / 4) * Math.PI * 2 + 0.35);
        l4MetalPanel(ctx, 2, -s * 0.045, r * 0.92, s * 0.09, i % 2 === 0 ? "#a46644" : "#78828a", "#4a3226");
        ctx.restore();
      }
      l4Cylinder34(ctx, 0, 0, s * 0.09, s * 0.05, STEEL_CYL, "#b87a52", "#4d2f1e");
      ctx.restore();
      drawMossVines(ctx, 0, s * 0.24, s * 0.14, s * 0.08, rng, 2);
    },
  },

  /* 8. Rusted Fuel Silos */
  {
    id: "pa_fuel_silos",
    name: "Rusted Fuel Silos",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const r = s * 0.21;
      const h = s * 0.26;
      // Overhead pipe bridge linking the two tanks
      l4Cylinder34(ctx, -s * 0.22, 0, r, h, RUST_CYL, "#a86848", "#6b3c28", [0.32, 0.68], "#3a241a");
      l4Cylinder34(ctx, s * 0.22, 0, r, h, RUST_CYL, "#9a5d40", "#5f3522", [0.32, 0.68], "#3a241a");
      // Connecting rust conduit
      l4Box34(ctx, -s * 0.2, -h * 0.56, s * 0.4, s * 0.07, s * 0.04, "#7e858c", "#50565c", "#353a40", "#161210");
      // Top valve wheels
      for (const ox of [-s * 0.22, s * 0.22]) {
        ctx.strokeStyle = "#d17a48";
        ctx.lineWidth = 1.6;
        ctx.beginPath();
        ctx.arc(ox, -h * 0.5, r * 0.28, 0, Math.PI * 2);
        ctx.stroke();
      }
    },
  },

  /* 9. Beached Cargo Ship Hulk */
  {
    id: "pa_rusted_hulk",
    name: "Beached Cargo Ship Hulk",
    category: "post_apoc",
    domain: "maritime",
    footprintM: [26, 9],
    draw: (ctx, s, rng) => {
      const rx = s * 0.46;
      const ry = s * 0.2;
      l4ContactShadow(ctx, 4, ry * 0.65, rx * 1.05, ry * 1.08, 0.48);
      // 3/4 rusted steel hull side
      ctx.fillStyle = "#522b1e";
      ctx.strokeStyle = "#180f0a";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(-rx, -ry * 0.5);
      ctx.lineTo(-rx, ry * 0.95);
      ctx.lineTo(rx * 0.38, ry * 1.25);
      ctx.lineTo(rx, ry * 0.35);
      ctx.lineTo(rx, 0);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Main deck hull silhouette
      const hg = ctx.createLinearGradient(-rx, -ry, rx, ry);
      hg.addColorStop(0, "#9c593c");
      hg.addColorStop(1, "#693824");
      ctx.fillStyle = hg;
      ctx.beginPath();
      ctx.moveTo(-rx, -ry * 0.72);
      ctx.lineTo(rx * 0.42, -ry);
      ctx.lineTo(rx, 0);
      ctx.lineTo(rx * 0.42, ry);
      ctx.lineTo(-rx, ry * 0.72);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Open flooded cargo hold & aft bridge superstructure
      l4Box34(ctx, -rx * 0.32, -ry * 0.5, rx * 0.76, ry * 0.92, s * 0.04, "#38302a", "#221d1a", "#171412");
      l4Box34(ctx, -rx * 0.88, -ry * 0.56, rx * 0.42, ry * 1.06, s * 0.14, "#8a7866", "#5e5044", "#443a31", "#18100c");
      drawMossVines(ctx, rx * 0.25, ry * 0.2, rx * 0.3, ry * 0.5, rng, 3);
    },
  },

  /* 10. Junkyard Barricade */
  {
    id: "pa_junk_barricade",
    name: "Junkyard Barricade",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [14, 4],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.2;
      const wallH = s * 0.11;
      const segs = 4;
      const sw = w / segs;
      for (let i = 0; i < segs; i++) {
        const sx = -w * 0.5 + i * sw;
        const sy = -h * 0.5 + (rng() - 0.5) * 4;
        const rust = i % 2 === 0;
        l4Box34(
          ctx,
          sx,
          sy,
          sw - 1,
          h,
          wallH,
          rust ? "#965d40" : "#787670",
          rust ? "#643a26" : "#54524d",
          rust ? "#46281b" : "#3a3834",
          "#19120e",
        );
      }
      // Tangled barbed-wire coil along top
      ctx.strokeStyle = "#3a3430";
      ctx.lineWidth = 1.0;
      for (let i = 0; i < 7; i++) {
        ctx.beginPath();
        ctx.arc(-w * 0.42 + i * (w * 0.14), -h * 0.35, s * 0.055, 0, Math.PI * 2);
        ctx.stroke();
      }
    },
  },

  /* 11. Blast-Cratered Plaza */
  {
    id: "pa_crater_plaza",
    name: "Blast-Cratered Plaza",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [20, 20],
    draw: (ctx, s, rng) => {
      const r = s * 0.44;
      l4ContactShadow(ctx, 2, 3, r * 1.04, r * 0.88, 0.35);
      // Cracked outer concrete apron
      const og = ctx.createRadialGradient(-r * 0.2, -r * 0.2, r * 0.1, 0, 0, r);
      og.addColorStop(0, "#9b9285");
      og.addColorStop(0.72, "#766f64");
      og.addColorStop(1, "#554f47");
      ctx.fillStyle = og;
      ctx.strokeStyle = "#1e1a16";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, 0, r, r * 0.84, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Recessed terraced blast pit
      const ig = ctx.createRadialGradient(r * 0.1, r * 0.1, r * 0.06, 0, 0, r * 0.58);
      ig.addColorStop(0, "#2c2722");
      ig.addColorStop(0.7, "#4a433b");
      ig.addColorStop(1, "#686056");
      ctx.fillStyle = ig;
      ctx.beginPath();
      ctx.ellipse(0, 0, r * 0.58, r * 0.48, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Shattered concrete chunks around rim
      l4RockCluster(ctx, -r * 0.58, -r * 0.22, s * 0.12, CONCRETE_ROCK, rng, true);
      l4RockCluster(ctx, r * 0.54, r * 0.26, s * 0.11, CONCRETE_ROCK, rng, false);
      drawConcreteCracks(ctx, -r * 0.8, -r * 0.65, r * 1.6, r * 1.3, rng, 5);
    },
  },

  /* 12. Patchwork Tarp Stall */
  {
    id: "pa_tarp_market",
    name: "Patchwork Tarp Stall",
    category: "post_apoc",
    domain: "prop",
    footprintM: [7, 5],
    draw: (ctx, s, rng) => {
      const w = s * 0.74;
      const h = s * 0.44;
      const wallH = s * 0.12;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.25;
      l4CastShadowRect(ctx, x, y, w, h + wallH, 5, 6, 0.38);
      // Wooden counter beneath canopy
      l4Box34(ctx, x + 3, y + h * 0.55, w - 6, h * 0.42, wallH * 0.75, "#7d5b3e", "#5b412c", "#3e2c1e");
      // Stitched two-tone canvas tarp canopy
      ctx.fillStyle = "#b89968";
      ctx.fillRect(x, y, w * 0.56, h);
      ctx.fillStyle = "#7a5e4a";
      ctx.fillRect(x + w * 0.56, y, w * 0.44, h);
      // Patchwork seam & sag folds
      ctx.strokeStyle = "#261c14";
      ctx.lineWidth = 1.3;
      ctx.strokeRect(x, y, w, h);
      ctx.beginPath();
      ctx.moveTo(x + w * 0.56, y);
      ctx.lineTo(x + w * 0.56, y + h);
      ctx.stroke();
      // Corner support poles
      ctx.fillStyle = "#483220";
      for (const [px, py] of [[x, y], [x + w - 3, y], [x, y + h - 3], [x + w - 3, y + h - 3]]) {
        ctx.fillRect(px, py, 3, 3);
      }
      drawMossVines(ctx, x + w * 0.18, y + h * 0.22, w * 0.15, h * 0.15, rng, 2);
    },
  },

  /* 13. Leaning Radio Tower */
  {
    id: "pa_radio_mast",
    name: "Leaning Radio Tower",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4ContactShadow(ctx, s * 0.14, s * 0.16, r * 1.05, r * 0.52, 0.42);
      // Concrete foundation pad
      l4Box34(ctx, -r * 0.52, -r * 0.42, r * 1.04, r * 0.84, s * 0.08, "#8c867c", "#666058", "#48443e");
      // Leaning steel lattice truss legs
      ctx.strokeStyle = "#7a4932";
      ctx.lineWidth = 1.8;
      ctx.beginPath();
      ctx.moveTo(-r * 0.44, -r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.moveTo(r * 0.44, -r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.moveTo(-r * 0.44, r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.moveTo(r * 0.44, r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.stroke();
      // Guy wires
      ctx.strokeStyle = "rgba(42, 34, 28, 0.55)";
      ctx.lineWidth = 0.9;
      for (const [gx, gy] of [[-r, -r * 0.6], [r, -r * 0.6], [-r, r * 0.7], [r, r * 0.7]]) {
        ctx.beginPath();
        ctx.moveTo(r * 0.18, -r * 0.12);
        ctx.lineTo(gx, gy);
        ctx.stroke();
      }
      // Red warning beacon at apex
      ctx.fillStyle = "#e85438";
      ctx.beginPath();
      ctx.arc(r * 0.18, -r * 0.12, s * 0.045, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, r * 0.18, -r * 0.12, s * 0.18, "rgba(255, 110, 80, 0.72)", "rgba(220, 48, 28, 0.22)");
    },
  },

  /* 14. Corrugated Tin Shanty */
  {
    id: "pa_shanty_shack",
    name: "Corrugated Tin Shanty",
    category: "post_apoc",
    domain: "building",
    footprintM: [10, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.72;
      const h = s * 0.44;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.3;
      l4PitchedBuilding34(ctx, x, y, w, h, wallH, "rust", true, {
        facadeColor: "#8c7a68",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Patched corrugated sheet overlay
      l4MetalPanel(ctx, x + w * 0.08, y + h * 0.12, w * 0.36, h * 0.34, "#747e86", "#4b535a");
      drawCorrugation(ctx, x + 2, y + h * 0.52, w - 4, h * 0.44, true, 4);
    },
  },

  /* 15. Container Compound */
  {
    id: "pa_shipping_fort",
    name: "Container Compound",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [24, 18],
    draw: (ctx, s, rng) => {
      const wallH = s * 0.11;
      // North rusted red container
      l4Box34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.2, wallH, "#a8573e", "#763826", "#54271a");
      drawCorrugation(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.16, true, 4);
      // West ochre container
      l4Box34(ctx, -s * 0.44, -s * 0.16, s * 0.2, s * 0.32, wallH, "#9c7e4a", "#6e5630", "#4d3c21");
      drawCorrugation(ctx, -s * 0.42, -s * 0.14, s * 0.16, s * 0.28, false, 4);
      // South weathered teal container
      l4Box34(ctx, -s * 0.44, s * 0.16, s * 0.88, s * 0.2, wallH, "#587d8a", "#3a5762", "#283c44");
      drawCorrugation(ctx, -s * 0.42, s * 0.18, s * 0.84, s * 0.16, true, 4);
      // Courtyard drum & campfire
      l4Cylinder34(ctx, s * 0.16, 0, s * 0.06, s * 0.09, RUST_CYL, "#8c5036", "#4d2b1c");
      drawMossVines(ctx, s * 0.28, -s * 0.26, s * 0.12, s * 0.1, rng, 3);
    },
  },

  /* 16. Patched Water Cistern */
  {
    id: "pa_water_cistern",
    name: "Patched Water Cistern",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.34;
      const h = s * 0.22;
      l4Cylinder34(ctx, 0, 0, r, h, STEEL_CYL, "#848b8d", "#3d6b70", [0.28, 0.64], "#523222");
      // Shimmering stored water surface inside open rim
      const wg = ctx.createRadialGradient(-r * 0.14, -h * 0.54, r * 0.06, 0, -h * 0.5, r * 0.72);
      wg.addColorStop(0, "#6fa8aa");
      wg.addColorStop(0.65, "#3a6e74");
      wg.addColorStop(1, "#22464c");
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, -h * 0.5 + 0.5, r * 0.74, r * 0.3, 0, 0, Math.PI * 2);
      ctx.fill();
      // Welded rust patch plate on front cylinder wall
      l4MetalPanel(ctx, -r * 0.34, -h * 0.1, r * 0.52, h * 0.46, "#96583c", "#613624");
    },
  },

  /* 17. Salvaged Solar Rig */
  {
    id: "pa_solar_scav",
    name: "Salvaged Solar Rig",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [12, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.78;
      const h = s * 0.42;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.04;
      l4Box34(ctx, x, y, w, h, s * 0.09, "#36566e", "#20384a", "#172734", "#121a22");
      // Photovoltaic grid cells
      ctx.strokeStyle = "rgba(168, 214, 236, 0.38)";
      ctx.lineWidth = 0.9;
      for (let i = 1; i < 4; i++) {
        const px = x + (i / 4) * w;
        ctx.beginPath(); ctx.moveTo(px, y + 1); ctx.lineTo(px, y + h - 1); ctx.stroke();
      }
      ctx.beginPath(); ctx.moveTo(x + 1, y + h * 0.5); ctx.lineTo(x + w - 1, y + h * 0.5); ctx.stroke();
      // Cracked dead cell & jury-rigged battery box
      ctx.fillStyle = "rgba(26, 22, 20, 0.7)";
      ctx.fillRect(x + w * 0.5, y + h * 0.5, w * 0.25, h * 0.5);
      drawConcreteCracks(ctx, x + w * 0.5, y + h * 0.5, w * 0.25, h * 0.5, rng, 2);
      l4Box34(ctx, x + w * 0.76, y + h * 0.14, w * 0.2, h * 0.56, s * 0.07, "#9c6240", "#6c3f26", "#4b2b1a");
    },
  },

  /* 18. Subterranean Vault Door */
  {
    id: "pa_vault_hatch",
    name: "Subterranean Vault Door",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.38;
      // Heavy concrete collar & armored steel blast door
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.14, STEEL_CYL, "#7a8288", "#4d545a", [0.5], "#24282c");
      l4Dome34(ctx, 0, -s * 0.03, r * 0.74, 0, ["#8e969c", "#60686e", "#3a4046"], 6, "#161a1e");
      // Hazard yellow gear ring & central locking wheel
      ctx.strokeStyle = "#d9a43e";
      ctx.lineWidth = 2.4;
      ctx.beginPath();
      ctx.arc(0, -s * 0.03, r * 0.52, 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = "#1a1e22";
      ctx.lineWidth = 1.6;
      for (let i = 0; i < 4; i++) {
        const a = (i / 4) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.03);
        ctx.lineTo(Math.cos(a) * r * 0.44, -s * 0.03 + Math.sin(a) * r * 0.44);
        ctx.stroke();
      }
    },
  },

  /* 19. Bio-Fuel Refinery Still */
  {
    id: "pa_refinery_still",
    name: "Bio-Fuel Refinery Still",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [18, 12],
    draw: (ctx, s, rng) => {
      const w = s * 0.5;
      const h = s * 0.44;
      const wallH = s * 0.14;
      l4Box34(ctx, -s * 0.42, -h * 0.5 - wallH * 0.25, w, h, wallH, "#8e5a42", "#623a29", "#44281c");
      drawCorrugation(ctx, -s * 0.4, -h * 0.5 - wallH * 0.2, w - 4, h - 4, false, 4);
      // Distillation column cylinder & copper condenser dome
      l4Cylinder34(ctx, s * 0.24, 0, s * 0.17, s * 0.28, RUST_CYL, "#a86c4a", "#663c26", [0.28, 0.66]);
      l4Dome34(ctx, s * 0.24, -s * 0.14, s * 0.13, 0, ["#c48a5c", "#8f5938", "#583420"], 4);
      // Overhead pipe & firebox ember glow
      l4Box34(ctx, -s * 0.04, -s * 0.12, s * 0.24, s * 0.06, s * 0.03, "#788088", "#4d545a", "#32373c");
      l4GlowBloom(ctx, -s * 0.18, h * 0.48, s * 0.16, "rgba(255, 196, 98, 0.7)", "rgba(255, 110, 36, 0.24)");
      drawMossVines(ctx, -s * 0.36, -h * 0.35, s * 0.12, s * 0.1, rng, 2);
    },
  },

  /* 20. Toppled Concrete Tower */
  {
    id: "pa_collapsed_tower",
    name: "Toppled Concrete Tower",
    category: "post_apoc",
    domain: "building",
    footprintM: [24, 10],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.3;
      const wallH = s * 0.14;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.25;
      l4Box34(ctx, x, y, w, h, wallH, "#9c968b", "#757067", "#56514a");
      // Shattered window bays along fallen tower shaft
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = "#221e1a";
        ctx.fillRect(x + w * (0.1 + i * 0.2), y + h * 0.22, w * 0.12, h * 0.52);
      }
      drawConcreteCracks(ctx, x, y, w, h, rng, 5);
      l4RockCluster(ctx, x + w * 0.88, y + h * 0.55, s * 0.14, CONCRETE_ROCK, rng, true);
      drawMossVines(ctx, x + w * 0.24, y + h * 0.72, w * 0.24, h * 0.28, rng, 4);
    },
  },

  /* 21. Broken Salvage Pier */
  {
    id: "pa_sunken_pier",
    name: "Broken Salvage Pier",
    category: "post_apoc",
    domain: "maritime",
    footprintM: [8, 16],
    draw: (ctx, s, rng) => {
      const w = s * 0.4;
      const h = s * 0.76;
      const x = -w * 0.5;
      const y = -h * 0.5;
      l4CastShadowRect(ctx, x, y, w, h * 0.76, 4, 5, 0.36);
      // Weathered timber pier deck
      l4WoodPlanks(ctx, x, y, w, h * 0.72, false, "#785c42", 7);
      ctx.strokeStyle = "#1c130c";
      ctx.lineWidth = 1.2;
      ctx.strokeRect(x, y, w, h * 0.72);
      // Pilings (including broken submerged pilings at south tip)
      for (const [px, py] of [
        [x + 3, y + 4], [x + w - 3, y + 4],
        [x + 3, y + h * 0.52], [x + w - 3, y + h * 0.52],
        [x + 5, y + h * 0.88], [x + w - 5, y + h * 0.92],
      ]) {
        l4Cylinder34(ctx, px, py, s * 0.045, s * 0.08, RUST_CYL, "#6e4e36", "#3d2a1c");
      }
      // Splintered broken planks at end
      drawMossVines(ctx, 0, y + h * 0.65, w * 0.45, h * 0.14, rng, 3);
    },
  },

  /* 22. Scrap Fighting Pit */
  {
    id: "pa_arena_pit",
    name: "Scrap Fighting Pit",
    category: "post_apoc",
    domain: "civic",
    footprintM: [20, 20],
    draw: (ctx, s, rng) => {
      const r = s * 0.43;
      l4ContactShadow(ctx, 3, 5, r * 1.08, r * 0.88, 0.45);
      // Outer corrugated scrap ring wall
      l4Cylinder34(ctx, 0, 0, r, s * 0.14, RUST_CYL, "#8c573c", "#b89c74", [0.48], "#2e221b");
      // Sunken sandy blood-stained arena floor
      const ag = ctx.createRadialGradient(-r * 0.1, -r * 0.12, r * 0.08, 0, -s * 0.07, r * 0.72);
      ag.addColorStop(0, "#cfb48a");
      ag.addColorStop(0.75, "#9c7e58");
      ag.addColorStop(1, "#6c5338");
      ctx.fillStyle = ag;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.07, r * 0.72, r * 0.3, 0, 0, Math.PI * 2);
      ctx.fill();
      // Perimeter torch braziers
      for (const a of [0.3, 2.8, 3.6, 5.9]) {
        const bx = Math.cos(a) * r * 0.88;
        const by = -s * 0.07 + Math.sin(a) * r * 0.36;
        l4GlowBloom(ctx, bx, by, s * 0.13, "rgba(255, 212, 118, 0.75)", "rgba(255, 118, 34, 0.25)");
      }
      drawConcreteCracks(ctx, -r * 0.45, -r * 0.25, r * 0.9, r * 0.36, rng, 2);
    },
  },

  /* 23. Concrete Rubble Heap */
  {
    id: "pa_rubble_mound",
    name: "Concrete Rubble Heap",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [10, 8],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, -s * 0.12, s * 0.04, s * 0.28, CONCRETE_ROCK, rng, true);
      l4RockCluster(ctx, s * 0.18, -s * 0.04, s * 0.22, RUST_ROCK, rng, false);
      // Bent rebar spikes poking from heap
      ctx.strokeStyle = "#6c3924";
      ctx.lineWidth = 1.4;
      for (let i = 0; i < 3; i++) {
        const bx = (rng() - 0.5) * s * 0.32;
        const by = (rng() - 0.5) * s * 0.18;
        ctx.beginPath();
        ctx.moveTo(bx, by);
        ctx.lineTo(bx + (rng() - 0.5) * s * 0.26, by - s * 0.16);
        ctx.stroke();
      }
    },
  },

  /* 24. Chemical Seep Pool */
  {
    id: "pa_toxic_pool",
    name: "Chemical Seep Pool",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      const rx = s * 0.4;
      const ry = s * 0.28;
      l4ContactShadow(ctx, 2, 3, rx * 1.08, ry * 1.1, 0.36);
      // Muddy stained bank
      ctx.fillStyle = "#4c4638";
      ctx.strokeStyle = "#1e1d16";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, 0, rx, ry, 0.14, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Glowing toxic green chemical surface
      const tg = ctx.createRadialGradient(-rx * 0.15, -ry * 0.12, rx * 0.08, 0, 0, rx * 0.85);
      tg.addColorStop(0, "#c8f264");
      tg.addColorStop(0.52, "#74b838");
      tg.addColorStop(1, "#355a20");
      ctx.fillStyle = tg;
      ctx.beginPath();
      ctx.ellipse(0, 0, rx * 0.84, ry * 0.78, 0.14, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, -rx * 0.08, -ry * 0.05, rx * 1.15, "rgba(184, 255, 92, 0.52)", "rgba(92, 200, 44, 0.2)");
      // Bubbling pockets + half-sunk rusted drum
      ctx.fillStyle = "#e6ff9e";
      for (let i = 0; i < 4; i++) {
        ctx.beginPath();
        ctx.arc((rng() - 0.5) * rx * 0.9, (rng() - 0.5) * ry * 0.7, 1.5 + rng() * 2, 0, Math.PI * 2);
        ctx.fill();
      }
      l4Cylinder34(ctx, rx * 0.42, -ry * 0.22, s * 0.075, s * 0.09, RUST_CYL, "#8c4a32", "#472518");
    },
  },

  /* 25. Armored Convoy Rig */
  {
    id: "pa_convoy_truck",
    name: "Armored Convoy Rig",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [14, 4],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.28;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.04;
      drawWheelPairs(ctx, x, y + s * 0.04, w, h, [0.16, 0.46, 0.82], s * 0.11, s * 0.06);
      // Armored rear trailer box
      l4Box34(ctx, x, y, w * 0.66, h, s * 0.11, "#7d6856", "#58483b", "#3d3128", "#17110d", 2);
      drawCorrugation(ctx, x + 2, y + 2, w * 0.66 - 4, h - 4, true, 4.5);
      // Sloped armored tractor cab & spiked cowcatcher
      l4Box34(ctx, x + w * 0.68, y + h * 0.08, w * 0.3, h * 0.84, s * 0.1, "#9a5d3f", "#6a3d28", "#48291b", "#17110d", 2);
      // Windshield slit
      ctx.fillStyle = "#20282e";
      ctx.fillRect(x + w * 0.85, y + h * 0.18, w * 0.09, h * 0.64);
    },
  },

  /* 26. Wasteland Scout Buggy */
  {
    id: "pa_buggy_raider",
    name: "Wasteland Scout Buggy",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [5, 3],
    draw: (ctx, s) => {
      const w = s * 0.62;
      const h = s * 0.28;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.03;
      drawWheelPairs(ctx, x, y + s * 0.03, w, h, [0.22, 0.8], s * 0.13, s * 0.075);
      l4Box34(ctx, x, y, w, h, s * 0.08, "#9c6242", "#6c3f28", "#4a2b1b", "#17100c", 3);
      // Roll-cage bars & exposed engine block
      ctx.strokeStyle = "#2b2520";
      ctx.lineWidth = 1.4;
      ctx.strokeRect(x + w * 0.24, y + h * 0.16, w * 0.42, h * 0.68);
      l4MetalPanel(ctx, x + w * 0.7, y + h * 0.22, w * 0.24, h * 0.56, "#889098", "#4e545c");
    },
  },

  /* 27. Pontoon Salvage Raft */
  {
    id: "pa_salvage_raft",
    name: "Pontoon Salvage Raft",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [10, 5],
    draw: (ctx, s) => {
      const w = s * 0.76;
      const h = s * 0.36;
      const x = -w * 0.5;
      const y = -h * 0.5;
      l4ContactShadow(ctx, 2, 4, w * 0.54, h * 0.64, 0.4);
      // Rusted oil-drum pontoons along north & south flanks
      for (const py of [y - s * 0.03, y + h - s * 0.04]) {
        for (let i = 0; i < 3; i++) {
          l4Box34(ctx, x + i * (w / 3) + 1, py, w / 3 - 2, s * 0.08, s * 0.035, "#9c563a", "#6c3824", "#482518", "#18100c", 2);
        }
      }
      // Planked salvage deck & cargo crate
      l4WoodPlanks(ctx, x + 2, y + 3, w - 4, h - 6, true, "#866444", 7);
      ctx.strokeStyle = "#1c120b";
      ctx.lineWidth = 1.2;
      ctx.strokeRect(x + 2, y + 3, w - 4, h - 6);
      l4Box34(ctx, -w * 0.18, -h * 0.22, w * 0.32, h * 0.44, s * 0.07, "#768288", "#4d565c", "#343a40");
    },
  },

  /* 28. Rusted Car Wreck */
  {
    id: "pa_wrecked_car",
    name: "Rusted Car Wreck",
    category: "post_apoc",
    domain: "prop",
    footprintM: [5, 2],
    draw: (ctx, s, rng) => {
      const w = s * 0.6;
      const h = s * 0.26;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.02;
      l4Box34(ctx, x, y, w, h, s * 0.07, "#94573d", "#643826", "#452619", "#17100c", 4);
      // Collapsed dark windshield & roof cabin
      l4Box34(ctx, x + w * 0.22, y + h * 0.14, w * 0.48, h * 0.72, s * 0.04, "#7c4731", "#522e1f", "#381f15", "#17100c", 2);
      ctx.fillStyle = "#1b1c1e";
      ctx.fillRect(x + w * 0.58, y + h * 0.2, w * 0.12, h * 0.6);
      drawMossVines(ctx, x + w * 0.2, y + h * 0.5, w * 0.2, h * 0.35, rng, 3);
    },
  },

  /* 29. Oil Drum Cluster */
  {
    id: "pa_drum_barrels",
    name: "Oil Drum Cluster",
    category: "post_apoc",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.13;
      const h = s * 0.19;
      l4Cylinder34(ctx, -s * 0.15, -s * 0.08, r, h, RUST_CYL, "#a85a3e", "#6a3725", [0.34, 0.68]);
      l4Cylinder34(ctx, s * 0.15, -s * 0.06, r, h, STEEL_CYL, "#6e828c", "#3e4d54", [0.34, 0.68]);
      l4Cylinder34(ctx, 0, s * 0.12, r, h, ["#785826", "#c49444", "#926c30"], "#d8aa54", "#846028", [0.34, 0.68]);
    },
  },

  /* 30. Signal Tire Bonfire */
  {
    id: "pa_bonfire_beacon",
    name: "Signal Tire Bonfire",
    category: "post_apoc",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.28;
      l4ContactShadow(ctx, 2, 4, r * 1.35, r * 0.9, 0.44);
      // Stacked burning rubber tires
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.12, ["#1c1a19", "#363331", "#242220"], "#3d3936", "#161413", [0.5], "#141211");
      l4Cylinder34(ctx, 0, -s * 0.05, r * 0.84, s * 0.09, ["#1c1a19", "#3c3836", "#262322"], "#44403d", "#2c170d");
      // Intense bonfire flames & emissive screen bloom
      l4GlowBloom(ctx, 0, -s * 0.08, s * 0.48, "rgba(255, 232, 146, 0.92)", "rgba(255, 134, 38, 0.48)");
      ctx.fillStyle = "#ff8c2c";
      ctx.beginPath();
      ctx.arc(0, -s * 0.07, r * 0.5, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = "#fff0a8";
      ctx.beginPath();
      ctx.arc(-1, -s * 0.09, r * 0.26, 0, Math.PI * 2);
      ctx.fill();
    },
  },

  /* 31. Scrap Watch Turret */
  {
    id: "pa_scrap_turret",
    name: "Scrap Watch Turret",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      const r = s * 0.28;
      // Sandbagged cylindrical barbette base
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.16, RUST_CYL, "#8c6248", "#563b2b", [0.5], "#2d2018");
      // Armored gun shield & twin heavy barrels
      l4Box34(ctx, -r * 0.56, -r * 0.46, r * 1.12, r * 0.72, s * 0.08, "#6e767c", "#484e54", "#30353a");
      ctx.save();
      ctx.rotate(-0.36);
      l4Box34(ctx, r * 0.22, -s * 0.055, s * 0.34, s * 0.045, s * 0.02, "#7c848c", "#4e545c", "#2c3036");
      l4Box34(ctx, r * 0.22, s * 0.015, s * 0.34, s * 0.045, s * 0.02, "#7c848c", "#4e545c", "#2c3036");
      ctx.restore();
    },
  },

  /* 32. Tarp Rain Catcher */
  {
    id: "pa_rain_catcher",
    name: "Tarp Rain Catcher",
    category: "post_apoc",
    domain: "prop",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      const w = s * 0.74;
      const x = -w * 0.5;
      const y = -w * 0.5;
      l4CastShadowRect(ctx, x, y, w, w, 4, 5, 0.36);
      // Blue-teal funnel tarp converging on central collector barrel
      const tg = ctx.createRadialGradient(0, 0, w * 0.06, 0, 0, w * 0.72);
      tg.addColorStop(0, "#2f5a68");
      tg.addColorStop(0.55, "#4c7b8c");
      tg.addColorStop(1, "#6c9cad");
      ctx.fillStyle = tg;
      ctx.fillRect(x, y, w, w);
      ctx.strokeStyle = "#1c282e";
      ctx.lineWidth = 1.3;
      ctx.strokeRect(x, y, w, w);
      // Diagonal tension creases
      ctx.strokeStyle = "rgba(20, 34, 42, 0.45)";
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.moveTo(x, y); ctx.lineTo(x + w, y + w);
      ctx.moveTo(x + w, y); ctx.lineTo(x, y + w);
      ctx.stroke();
      // Central filtered water basin & corner wooden stakes
      l4Cylinder34(ctx, 0, 0, w * 0.18, s * 0.08, STEEL_CYL, "#508a98", "#2d5c68");
      ctx.fillStyle = "#523824";
      for (const [px, py] of [[x, y], [x + w - 4, y], [x, y + w - 4], [x + w - 4, y + w - 4]]) {
        ctx.fillRect(px, py, 4, 4);
      }
    },
  },

  /* 33. Derelict Bus Barricade */
  {
    id: "pa_wrecked_bus",
    name: "Derelict Bus Barricade",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [12, 4],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.3;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.05;
      drawWheelPairs(ctx, x, y + s * 0.05, w, h, [0.2, 0.78], s * 0.12, s * 0.055);
      // Weathered ochre school-bus chassis
      l4Box34(ctx, x, y, w, h, s * 0.12, "#b58546", "#845d2c", "#5e411e", "#18110c", 3);
      // Roof escape hatches & welded armor plates on south windows
      l4MetalPanel(ctx, x + w * 0.18, y + h * 0.2, w * 0.22, h * 0.6, "#8c5238", "#5a3222");
      l4MetalPanel(ctx, x + w * 0.56, y + h * 0.2, w * 0.22, h * 0.6, "#747e86", "#485058");
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = i % 2 === 0 ? "#24201c" : "#6c4832";
        ctx.fillRect(x + w * (0.1 + i * 0.2), y + h + s * 0.025, w * 0.14, s * 0.055);
      }
      drawMossVines(ctx, x + w * 0.85, y + h * 0.4, w * 0.14, h * 0.4, rng, 3);
    },
  },

  /* 34. Salvaged Signal Dish */
  {
    id: "pa_signal_dish",
    name: "Salvaged Signal Dish",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [7, 7],
    draw: (ctx, s) => {
      const r = s * 0.34;
      // Tripod concrete pedestal & tilted parabolic dish
      l4Cylinder34(ctx, 0, s * 0.12, r * 0.48, s * 0.16, STEEL_CYL, "#747c82", "#444a50");
      l4Dome34(ctx, 0, -s * 0.04, r * 0.92, s * 0.06, ["#c4bfb6", "#8c867c", "#5a554e"], 8, "#1b1815");
      // Feed horn mast & amber transmitter LED
      ctx.strokeStyle = "#2b2622";
      ctx.lineWidth = 1.3;
      for (let i = 0; i < 3; i++) {
        const a = (i / 3) * Math.PI * 2 + 0.5;
        ctx.beginPath();
        ctx.moveTo(Math.cos(a) * r * 0.72, -s * 0.04 + Math.sin(a) * r * 0.72);
        ctx.lineTo(0, -s * 0.06);
        ctx.stroke();
      }
      ctx.fillStyle = "#e87838";
      ctx.beginPath();
      ctx.arc(0, -s * 0.06, s * 0.05, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, -s * 0.06, s * 0.18, "rgba(255, 178, 86, 0.65)", "rgba(232, 100, 36, 0.2)");
    },
  },

  /* 35. Scrapyard Signal Pyre */
  {
    id: "pa_bonfire_pit",
    name: "Scrapyard Signal Pyre",
    category: "post_apoc",
    domain: "prop",
    footprintM: [6, 6],
    draw: (ctx, s, rng) => {
      const r = s * 0.34;
      l4ContactShadow(ctx, 2, 4, r * 1.25, r * 0.92, 0.44);
      // Stone-and-scrap fire ring
      l4RockCluster(ctx, -r * 0.46, r * 0.1, s * 0.13, CONCRETE_ROCK, rng, false);
      l4RockCluster(ctx, r * 0.46, r * 0.1, s * 0.13, RUST_ROCK, rng, false);
      l4Cylinder34(ctx, 0, s * 0.02, r * 0.76, s * 0.08, ["#3a2d24", "#5c4638", "#3e2f26"], "#584436", "#221610");
      // Roaring scrapyard fire & wide warm screen glow
      l4GlowBloom(ctx, 0, -s * 0.04, s * 0.54, "rgba(255, 224, 130, 0.95)", "rgba(255, 122, 34, 0.5)");
      ctx.fillStyle = "#e86c22";
      ctx.beginPath();
      ctx.arc(0, -s * 0.03, r * 0.52, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = "#ffe894";
      ctx.beginPath();
      ctx.arc(0, -s * 0.05, r * 0.28, 0, Math.PI * 2);
      ctx.fill();
    },
  },

  /* 36. Irradiated Crater Pool */
  {
    id: "pa_crater_pond",
    name: "Irradiated Crater Pool",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [10, 10],
    draw: (ctx, s, rng) => {
      const r = s * 0.42;
      l4ContactShadow(ctx, 2, 3, r * 1.06, r * 0.88, 0.38);
      // Scorched rim embankment
      const bg = ctx.createRadialGradient(-r * 0.15, -r * 0.15, r * 0.1, 0, 0, r);
      bg.addColorStop(0, "#766e5e");
      bg.addColorStop(0.75, "#565045");
      bg.addColorStop(1, "#38342d");
      ctx.fillStyle = bg;
      ctx.strokeStyle = "#1d1b16";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, 0, r, r * 0.82, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Glowing emerald-chartreuse irradiated water
      const wg = ctx.createRadialGradient(-r * 0.12, -r * 0.1, r * 0.05, 0, 0, r * 0.68);
      wg.addColorStop(0, "#d4ff78");
      wg.addColorStop(0.55, "#6cb442");
      wg.addColorStop(1, "#2a4e22");
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, 0, r * 0.68, r * 0.55, 0, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, 0, r * 1.12, "rgba(176, 255, 102, 0.56)", "rgba(86, 196, 52, 0.22)");
      l4RockCluster(ctx, -r * 0.62, r * 0.24, s * 0.12, CONCRETE_ROCK, rng, true);
    },
  },

  /* 37. Scrap-Iron Plank Bridge (NEW Level 4 Asset) */
  {
    id: "pa_scrap_bridge",
    name: "Scrap-Iron Plank Bridge",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [24, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.34;
      l4TimberBridge34(ctx, w, h, rng);
      // Welded rusted corrugated iron patch plates bolted across timber deck
      l4MetalPanel(ctx, -w * 0.28, -h * 0.34, w * 0.22, h * 0.68, "#94563b", "#5c3322");
      l4MetalPanel(ctx, w * 0.12, -h * 0.34, w * 0.2, h * 0.68, "#6f7982", "#434a52");
      // Steel cable stays & corner scrap stanchions
      ctx.strokeStyle = "#261c16";
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, -h * 0.48);
      ctx.lineTo(w * 0.46, -h * 0.48);
      ctx.moveTo(-w * 0.46, h * 0.48);
      ctx.lineTo(w * 0.46, h * 0.48);
      ctx.stroke();
    },
  },

  /* 38. Armored Scrap Watchtower (NEW Level 4 Asset) */
  {
    id: "pa_watch_outpost",
    name: "Armored Scrap Watchtower",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [10, 10],
    draw: (ctx, s, rng) => {
      const b = s * 0.56;
      const wallH = s * 0.22;
      // Heavy riveted steel base bastion
      l4Box34(ctx, -b * 0.56, -b * 0.26, b * 1.12, b * 0.72, wallH * 0.8, "#6f767c", "#4b5156", "#32373b", "#15181a");
      // Upper armored crow's nest with corrugated rust roof
      l4PitchedBuilding34(ctx, -b * 0.44, -b * 0.62, b * 0.88, b * 0.56, wallH * 0.62, "rust", false, {
        facadeColor: "#7e553e",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Mounted searchlight with warm amber beam bloom
      l4Cylinder34(ctx, b * 0.36, -b * 0.24, s * 0.06, s * 0.06, STEEL_CYL, "#d8c490", "#7c6b42");
      l4GlowBloom(ctx, b * 0.48, -b * 0.14, s * 0.24, "rgba(255, 236, 168, 0.72)", "rgba(255, 174, 72, 0.22)");
    },
  },

  /* 39. Glowing Mutant Spore Grove (NEW Level 4 Asset) */
  {
    id: "pa_fungal_spores",
    name: "Glowing Mutant Spore Grove",
    category: "post_apoc",
    domain: "vegetation",
    footprintM: [12, 12],
    draw: (ctx, s, rng) => {
      l4ContactShadow(ctx, 2, s * 0.12, s * 0.42, s * 0.28, 0.44);
      // Bioluminescent toxic-lime & violet mutant mycelium glow
      l4GlowBloom(ctx, 0, 0, s * 0.48, "rgba(164, 255, 118, 0.58)", "rgba(92, 210, 96, 0.22)");
      // Cluster of 3/4 giant fungal caps on fleshy stalks
      const caps: ReadonlyArray<{ x: number; y: number; r: number; cols: readonly [string, string, string] }> = [
        { x: -s * 0.22, y: s * 0.06, r: s * 0.16, cols: ["#b4f26b", "#64a83b", "#325e22"] },
        { x: s * 0.22, y: s * 0.08, r: s * 0.15, cols: ["#c896ff", "#7e46b8", "#44226a"] },
        { x: 0, y: -s * 0.08, r: s * 0.23, cols: ["#d2ff82", "#72b844", "#366424"] },
      ];
      for (const cap of caps) {
        l4Cylinder34(ctx, cap.x, cap.y + cap.r * 0.52, cap.r * 0.32, cap.r * 0.72, ["#5c5244", "#988c74", "#706554"], "#8c806a", "#524a3c");
        l4Dome34(ctx, cap.x, cap.y, cap.r, cap.r * 0.12, cap.cols, 6, "#182414");
        // Glowing spore spots
        ctx.fillStyle = "rgba(244, 255, 198, 0.85)";
        for (let i = 0; i < 4; i++) {
          const a = rng() * Math.PI * 2;
          const d = cap.r * (0.2 + rng() * 0.45);
          ctx.beginPath();
          ctx.arc(cap.x + Math.cos(a) * d, cap.y + Math.sin(a) * d * 0.85, Math.max(1.2, cap.r * 0.12), 0, Math.PI * 2);
          ctx.fill();
        }
      }
      drawMossVines(ctx, 0, s * 0.16, s * 0.34, s * 0.16, rng, 4);
    },
  },

  /* 40. Derelict Armored Railcar (NEW Level 4 Asset) */
  {
    id: "pa_armored_train",
    name: "Derelict Armored Railcar",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [22, 6],
    draw: (ctx, s, rng) => {
      const w = s * 0.9;
      const h = s * 0.28;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.05;
      // Rusted steel railway tracks & wooden ties underneath
      ctx.strokeStyle = "#48382c";
      ctx.lineWidth = 1.6;
      for (let i = 0; i < 9; i++) {
        const tx = x + (i / 8) * w;
        ctx.beginPath();
        ctx.moveTo(tx, y + h + s * 0.02);
        ctx.lineTo(tx, y + h + s * 0.18);
        ctx.stroke();
      }
      ctx.strokeStyle = "#6c7278";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(x - 3, y + h + s * 0.06); ctx.lineTo(x + w + 3, y + h + s * 0.06);
      ctx.moveTo(x - 3, y + h + s * 0.14); ctx.lineTo(x + w + 3, y + h + s * 0.14);
      ctx.stroke();
      // Heavy riveted armored railcar hull
      l4Box34(ctx, x + 2, y, w - 4, h, s * 0.13, "#7c5440", "#543628", "#3a241b", "#160f0b", 2);
      drawCorrugation(ctx, x + 5, y + 2, w - 10, h - 4, true, 5);
      // Roof gun cupola & bolted armor plates
      l4MetalPanel(ctx, x + w * 0.1, y + h * 0.18, w * 0.28, h * 0.64, "#6c747c", "#40464c");
      l4Cylinder34(ctx, w * 0.2, y + h * 0.44, s * 0.095, s * 0.08, STEEL_CYL, "#7c848c", "#42484e");
      // Slit gunports on south armor wall
      ctx.fillStyle = "#171412";
      for (let i = 0; i < 4; i++) {
        ctx.fillRect(x + w * (0.14 + i * 0.2), y + h + s * 0.035, w * 0.09, s * 0.04);
      }
      drawMossVines(ctx, x + w * 0.84, y + h * 0.5, w * 0.14, h * 0.35, rng, 3);
    },
  },
];
