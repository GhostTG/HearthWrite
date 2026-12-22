import type { Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4CastShadowRect,
  l4ContactShadow,
  l4Cylinder34,
  l4Dome34,
  l4GlowBloom,
  l4MetalPanel,
} from "./level4Primitives";

/* ============================================================================
   Level 4 Sci-Fi Colony & Spaceport Procedural Library — 40 Distinct Assets
   Brushed titanium/steel 3/4 volumes, cyan/amber emissive cores, hazard
   striping, and crisp dark steel outlines (#0d131c).
============================================================================ */

const SCI_OUTLINE = "#0d131c";
const CYAN_CORE = "rgba(130, 248, 255, 0.92)";
const CYAN_MID = "rgba(38, 198, 232, 0.40)";
const AMBER_CORE = "rgba(255, 224, 132, 0.92)";
const AMBER_MID = "rgba(235, 148, 38, 0.40)";

function drawHazardStripe(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
): void {
  ctx.save();
  ctx.beginPath();
  ctx.rect(x, y, w, h);
  ctx.clip();
  ctx.fillStyle = "#e0a232";
  ctx.fillRect(x, y, w, h);
  ctx.fillStyle = "#161d26";
  const step = Math.max(4, h * 1.15);
  for (let sx = x - h; sx < x + w + h; sx += step * 2) {
    ctx.beginPath();
    ctx.moveTo(sx, y + h);
    ctx.lineTo(sx + step, y + h);
    ctx.lineTo(sx + step + h * 0.85, y);
    ctx.lineTo(sx + h * 0.85, y);
    ctx.closePath();
    ctx.fill();
  }
  ctx.restore();
  ctx.strokeStyle = SCI_OUTLINE;
  ctx.lineWidth = 0.9;
  ctx.strokeRect(x, y, w, h);
}

function drawHexPrism34(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  wallH: number,
  topLight: string,
  topDark: string,
  frontColor: string,
): void {
  const pts = (oy: number): Array<[number, number]> => {
    const out: Array<[number, number]> = [];
    for (let i = 0; i < 6; i++) {
      const a = (i / 6) * Math.PI * 2 - Math.PI / 6;
      out.push([cx + Math.cos(a) * r, cy + oy + Math.sin(a) * r * 0.86]);
    }
    return out;
  };
  const top = pts(0);
  const bot = pts(wallH);

  ctx.save();
  l4ContactShadow(ctx, cx + wallH * 0.45, cy + wallH + r * 0.12, r * 1.12, r * 0.86, 0.42);

  // Front extruded wall
  ctx.fillStyle = frontColor;
  ctx.beginPath();
  ctx.moveTo(top[0][0], top[0][1]);
  ctx.lineTo(bot[0][0], bot[0][1]);
  ctx.lineTo(bot[1][0], bot[1][1]);
  ctx.lineTo(bot[2][0], bot[2][1]);
  ctx.lineTo(bot[3][0], bot[3][1]);
  ctx.lineTo(top[3][0], top[3][1]);
  ctx.lineTo(top[2][0], top[2][1]);
  ctx.lineTo(top[1][0], top[1][1]);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = SCI_OUTLINE;
  ctx.lineWidth = 1.25;
  ctx.stroke();

  // Subtle vertical rib lines on front wall
  ctx.strokeStyle = "rgba(10, 16, 24, 0.45)";
  ctx.lineWidth = 1.0;
  for (const idx of [1, 2]) {
    ctx.beginPath();
    ctx.moveTo(top[idx][0], top[idx][1]);
    ctx.lineTo(bot[idx][0], bot[idx][1]);
    ctx.stroke();
  }

  // Sunlit top hexagon
  const g = ctx.createLinearGradient(cx - r, cy - r, cx + r, cy + r);
  g.addColorStop(0, topLight);
  g.addColorStop(1, topDark);
  ctx.fillStyle = g;
  ctx.beginPath();
  top.forEach(([px, py], i) => (i === 0 ? ctx.moveTo(px, py) : ctx.lineTo(px, py)));
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = SCI_OUTLINE;
  ctx.lineWidth = 1.35;
  ctx.stroke();
  ctx.restore();
}

function drawSolarCells(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
): void {
  ctx.save();
  const g = ctx.createLinearGradient(x, y, x + w, y + h);
  g.addColorStop(0, "#1c4a72");
  g.addColorStop(0.55, "#153654");
  g.addColorStop(1, "#0f263c");
  ctx.fillStyle = g;
  ctx.fillRect(x, y, w, h);

  ctx.strokeStyle = "rgba(130, 218, 248, 0.36)";
  ctx.lineWidth = 0.85;
  const cols = Math.max(3, Math.round(w / 8));
  const rows = Math.max(2, Math.round(h / 8));
  for (let i = 1; i < cols; i++) {
    const px = x + (i / cols) * w;
    ctx.beginPath();
    ctx.moveTo(px, y);
    ctx.lineTo(px, y + h);
    ctx.stroke();
  }
  for (let j = 1; j < rows; j++) {
    const py = y + (j / rows) * h;
    ctx.beginPath();
    ctx.moveTo(x, py);
    ctx.lineTo(x + w, py);
    ctx.stroke();
  }
  // Diagonal specular sheen
  ctx.fillStyle = "rgba(170, 240, 255, 0.14)";
  ctx.beginPath();
  ctx.moveTo(x + w * 0.12, y);
  ctx.lineTo(x + w * 0.36, y);
  ctx.lineTo(x + w * 0.14, y + h);
  ctx.lineTo(x, y + h);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = SCI_OUTLINE;
  ctx.lineWidth = 1.1;
  ctx.strokeRect(x, y, w, h);
  ctx.restore();
}

function drawSciWindows(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  wallH: number,
  color = "#68e6f2",
): void {
  const count = Math.max(2, Math.min(6, Math.floor(w / 10)));
  const gap = w / (count + 1);
  const ww = Math.max(2.5, gap * 0.56);
  const wh = Math.max(2, wallH * 0.34);
  ctx.fillStyle = color;
  for (let i = 1; i <= count; i++) {
    const wx = x + i * gap - ww * 0.5;
    ctx.fillRect(wx, y + wallH * 0.32, ww, wh);
  }
}

export const TIER3_SCIFI_ASSETS: readonly Tier3AssetSpec[] = [
  {
    id: "sci_geodesic_biodome",
    name: "Terraced Geodesic Bio-Dome",
    category: "scifi",
    domain: "civic",
    footprintM: [18, 18],
    draw: (ctx, s) => {
      const r = s * 0.36;
      // Titanium base ring
      l4Cylinder34(
        ctx,
        0,
        r * 0.12,
        r * 1.12,
        s * 0.12,
        ["#3e4c5c", "#748698", "#506072"],
        "#9fb0be",
        "#4d7b54",
        [0.5],
        "#25303d",
        SCI_OUTLINE,
      );
      // Lush hydroponic terrace interior ring
      ctx.fillStyle = "#3e784c";
      ctx.beginPath();
      ctx.ellipse(0, r * 0.04, r * 0.9, r * 0.72, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = "#5ea86a";
      ctx.beginPath();
      ctx.ellipse(-r * 0.18, -r * 0.06, r * 0.36, r * 0.28, -0.3, 0, Math.PI * 2);
      ctx.ellipse(r * 0.24, r * 0.08, r * 0.3, r * 0.22, 0.2, 0, Math.PI * 2);
      ctx.fill();
      // Translucent geodesic dome shell
      l4Dome34(ctx, 0, -r * 0.06, r * 0.88, 0, ["#c4f8f6", "#58b6c2", "#205468"], 10, SCI_OUTLINE);
      // Geodesic horizontal latitude rings
      ctx.strokeStyle = "rgba(18, 44, 58, 0.45)";
      ctx.lineWidth = 1.0;
      for (const frac of [0.38, 0.68]) {
        ctx.beginPath();
        ctx.arc(0, -r * 0.06, r * 0.88 * frac, 0, Math.PI * 2);
        ctx.stroke();
      }
      // Airlock entry vestibule
      l4Box34(ctx, -r * 0.24, r * 0.68, r * 0.48, r * 0.22, s * 0.07, "#9eb0be", "#6b7e90", "#425264", SCI_OUTLINE, 2);
      l4GlowBloom(ctx, 0, -r * 0.06, r * 0.55, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_hex_citadel",
    name: "Hexagonal Command Citadel",
    category: "scifi",
    domain: "fortification",
    footprintM: [22, 22],
    draw: (ctx, s) => {
      const r = s * 0.41;
      drawHexPrism34(ctx, 0, -s * 0.02, r, s * 0.14, "#8a9cab", "#5c6e7e", "#384654");
      drawHexPrism34(ctx, 0, -s * 0.06, r * 0.72, s * 0.11, "#b4c4d0", "#7e90a0", "#4a5a6a");
      drawHexPrism34(ctx, 0, -s * 0.1, r * 0.42, s * 0.08, "#6a7e90", "#445464", "#2a3644");
      // Cyan tactical command core
      ctx.fillStyle = "#5eeeff";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.arc(0, -s * 0.1, r * 0.18, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, 0, -s * 0.1, r * 0.48, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_hab_complex",
    name: "L-Wing Solarpunk Habitation",
    category: "scifi",
    domain: "building",
    footprintM: [26, 20],
    draw: (ctx, s) => {
      // Courtyard green terrace
      l4Box34(ctx, -s * 0.44, -s * 0.02, s * 0.4, s * 0.34, s * 0.04, "#689e6c", "#48744e", "#34523a", SCI_OUTLINE, 2);
      // North wing
      l4Box34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.3, s * 0.14, "#ced8de", "#98a8b4", "#546676", SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.42, -s * 0.06, s * 0.84, s * 0.14, "#74ecf6");
      // Rooftop garden strip & solar strip
      ctx.fillStyle = "#4e8e5c";
      ctx.fillRect(-s * 0.38, -s * 0.32, s * 0.44, s * 0.1);
      drawSolarCells(ctx, s * 0.1, -s * 0.32, s * 0.28, s * 0.12);
      // East wing
      l4Box34(ctx, -s * 0.04, -s * 0.08, s * 0.46, s * 0.34, s * 0.14, "#c4d0d8", "#8d9eaa", "#4b5c6c", SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.02, s * 0.26, s * 0.42, s * 0.14, "#ffd478");
      l4MetalPanel(ctx, s * 0.04, -s * 0.02, s * 0.3, s * 0.18, "#8fa2b2", "#5c6e7e", "#52d8e8");
    },
  },
  {
    id: "sci_starport_pad",
    name: "Starport Landing Pad",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [28, 28],
    draw: (ctx, s) => {
      const r = s * 0.42;
      l4Cylinder34(
        ctx,
        0,
        s * 0.03,
        r,
        s * 0.1,
        ["#364350", "#647484", "#485666"],
        "#7d8d9c",
        "#5b6a78",
        [0.55],
        "#242f3a",
        SCI_OUTLINE,
      );
      // Hazard perimeter dashed ring
      ctx.save();
      ctx.strokeStyle = "#e6aa3a";
      ctx.lineWidth = Math.max(2, s * 0.03);
      ctx.setLineDash([s * 0.08, s * 0.06]);
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.02, r * 0.82, r * 0.34, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.restore();
      // Landing chevron emblem
      ctx.fillStyle = "#e8f2f6";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.moveTo(0, -r * 0.26);
      ctx.lineTo(r * 0.34, r * 0.08);
      ctx.lineTo(0, r * 0.01);
      ctx.lineTo(-r * 0.34, r * 0.08);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // 4 perimeter beacon pods
      for (const [bx, by] of [[-r * 0.88, -s * 0.02], [r * 0.88, -s * 0.02], [0, -r * 0.38], [0, r * 0.32]]) {
        ctx.fillStyle = "#5eeeff";
        ctx.beginPath();
        ctx.arc(bx, by, Math.max(2, s * 0.025), 0, Math.PI * 2);
        ctx.fill();
        l4GlowBloom(ctx, bx, by, s * 0.11, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_ag_greenhouses",
    name: "Hydroponic Ag-Greenhouses",
    category: "scifi",
    domain: "building",
    footprintM: [26, 12],
    draw: (ctx, s) => {
      const bw = s * 0.26;
      const bh = s * 0.44;
      const gap = s * 0.04;
      for (let i = 0; i < 3; i++) {
        const bx = -bw * 1.5 - gap + i * (bw + gap);
        l4Box34(ctx, bx, -bh * 0.5, bw, bh, s * 0.11, "#7ec490", "#4b8c60", "#2f5a44", SCI_OUTLINE, 4);
        // Glass vault ribs
        ctx.fillStyle = "rgba(180, 244, 248, 0.34)";
        ctx.fillRect(bx + 2, -bh * 0.44, bw - 4, bh * 0.88);
        ctx.strokeStyle = "#2b4a56";
        ctx.lineWidth = 1.0;
        for (let k = 1; k < 4; k++) {
          const ry = -bh * 0.5 + (k / 4) * bh;
          ctx.beginPath();
          ctx.moveTo(bx + 1, ry);
          ctx.lineTo(bx + bw - 1, ry);
          ctx.stroke();
        }
        // Cyan grow-light glow on front face
        ctx.fillStyle = "#7cf4e4";
        ctx.fillRect(bx + bw * 0.2, bh * 0.5 + s * 0.03, bw * 0.6, s * 0.04);
      }
    },
  },
  {
    id: "sci_orbital_relay",
    name: "Orbital Relay Dish",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      const r = s * 0.34;
      l4Cylinder34(
        ctx,
        0,
        s * 0.12,
        r * 0.68,
        s * 0.14,
        ["#364250", "#687a8c", "#485868"],
        "#8fa2b4",
        "#586a7c",
        [0.5],
        "#222c38",
        SCI_OUTLINE,
      );
      // Concave parabolic dish
      l4Dome34(ctx, 0, -s * 0.06, r, 0, ["#f0f6fa", "#b4c4d0", "#687a8a"], 6, SCI_OUTLINE);
      // Inner receiver cup + tripod struts
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.4;
      for (let i = 0; i < 3; i++) {
        const a = (i / 3) * Math.PI * 2 - Math.PI / 6;
        ctx.beginPath();
        ctx.moveTo(Math.cos(a) * r * 0.82, -s * 0.06 + Math.sin(a) * r * 0.82);
        ctx.lineTo(0, -s * 0.1);
        ctx.stroke();
      }
      ctx.fillStyle = "#ffba42";
      ctx.beginPath();
      ctx.arc(0, -s * 0.1, r * 0.18, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, 0, -s * 0.1, r * 0.52, AMBER_CORE, AMBER_MID);
    },
  },
  {
    id: "sci_solar_farm",
    name: "Solar Collector Array",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.52;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#5c6d7e", "#3a4856", "#25303d", SCI_OUTLINE, 2);
      drawSolarCells(ctx, -w * 0.45, -h * 0.42, w * 0.42, h * 0.84);
      drawSolarCells(ctx, w * 0.03, -h * 0.42, w * 0.42, h * 0.84);
      // Central power busbar with amber indicator
      ctx.fillStyle = "#485a6a";
      ctx.fillRect(-w * 0.03, -h * 0.44, w * 0.06, h * 0.88);
      l4GlowBloom(ctx, 0, 0, s * 0.16, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_starship_drydock",
    name: "Sunken Starship Drydock",
    category: "scifi",
    domain: "maritime",
    footprintM: [16, 20],
    draw: (ctx, s) => {
      const w = s * 0.72;
      const h = s * 0.74;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.1, "#6b7c8c", "#485666", "#2d3846", SCI_OUTLINE, 2);
      // Recessed slipway basin
      ctx.fillStyle = "#1c2834";
      ctx.fillRect(-w * 0.34, -h * 0.4, w * 0.68, h * 0.8);
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.1;
      ctx.strokeRect(-w * 0.34, -h * 0.4, w * 0.68, h * 0.8);
      // Hazard rails along slipway
      drawHazardStripe(ctx, -w * 0.44, -h * 0.42, w * 0.08, h * 0.84);
      drawHazardStripe(ctx, w * 0.36, -h * 0.42, w * 0.08, h * 0.84);
      // Hull under repair inside dock
      ctx.fillStyle = "#b8c8d4";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.32);
      ctx.lineTo(w * 0.22, h * 0.18);
      ctx.lineTo(0, h * 0.26);
      ctx.lineTo(-w * 0.22, h * 0.18);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Overhead gantry bridge
      l4MetalPanel(ctx, -w * 0.48, -h * 0.08, w * 0.96, h * 0.14, "#d49a38", "#9a6c20");
      l4GlowBloom(ctx, 0, h * 0.18, s * 0.15, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_hydro_plant",
    name: "Hydro-Turbine Intake Plant",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [14, 12],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.4, -s * 0.3, s * 0.8, s * 0.54, s * 0.14, "#a8b8c6", "#738494", "#465666", SCI_OUTLINE, 2);
      // Dual intake turbine wells
      l4Cylinder34(
        ctx,
        -s * 0.16,
        -s * 0.04,
        s * 0.15,
        s * 0.08,
        ["#264454", "#448ca4", "#285c70"],
        "#5ec4d6",
        "#1f6a80",
        [],
        "#1c2c38",
        SCI_OUTLINE,
      );
      l4Cylinder34(
        ctx,
        s * 0.18,
        -s * 0.04,
        s * 0.15,
        s * 0.08,
        ["#264454", "#448ca4", "#285c70"],
        "#5ec4d6",
        "#1f6a80",
        [],
        "#1c2c38",
        SCI_OUTLINE,
      );
      drawSciWindows(ctx, -s * 0.36, s * 0.24, s * 0.72, s * 0.14, "#6aeaf6");
      l4GlowBloom(ctx, -s * 0.16, -s * 0.06, s * 0.16, CYAN_CORE, CYAN_MID);
      l4GlowBloom(ctx, s * 0.18, -s * 0.06, s * 0.16, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_tidal_beacon",
    name: "Tidal Navigation Beacon",
    category: "scifi",
    domain: "maritime",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const r = s * 0.3;
      l4GlowBloom(ctx, 0, -s * 0.06, s * 0.52, CYAN_CORE, CYAN_MID);
      drawHexPrism34(ctx, 0, s * 0.02, r, s * 0.12, "#bccad4", "#7f92a2", "#465666");
      l4Cylinder34(
        ctx,
        0,
        -s * 0.08,
        r * 0.48,
        s * 0.16,
        ["#2a4a5a", "#66e2f0", "#32889c"],
        "#a8fbff",
        "#48d8ec",
        [0.5],
        "#1c2c38",
        SCI_OUTLINE,
      );
    },
  },
  {
    id: "sci_cargo_depot",
    name: "Alloy Cargo Depot",
    category: "scifi",
    domain: "building",
    footprintM: [20, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.44;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.15, "#94a4b2", "#667888", "#3e4e5e", SCI_OUTLINE, 2);
      // Ribbed titanium roof panels
      ctx.strokeStyle = "rgba(13, 19, 28, 0.38)";
      ctx.lineWidth = 1.0;
      for (let i = 1; i < 6; i++) {
        const px = -w * 0.5 + (i / 6) * w;
        ctx.beginPath();
        ctx.moveTo(px, -h * 0.5);
        ctx.lineTo(px, h * 0.5);
        ctx.stroke();
      }
      drawHazardStripe(ctx, -w * 0.46, h * 0.24, w * 0.92, h * 0.18);
      // Bay doors on front elevation
      for (const ox of [-w * 0.28, 0, w * 0.28]) {
        l4MetalPanel(ctx, ox - w * 0.1, h * 0.5 + s * 0.02, w * 0.2, s * 0.11, "#4c5c6c", "#2b3642", "#e4a63a");
      }
    },
  },
  {
    id: "sci_research_lab",
    name: "Cross-Wing Research Lab",
    category: "scifi",
    domain: "civic",
    footprintM: [24, 20],
    draw: (ctx, s) => {
      // Horizontal wing
      l4Box34(ctx, -s * 0.44, -s * 0.2, s * 0.88, s * 0.34, s * 0.13, "#ccd8e0", "#95a6b4", "#506272", SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.42, s * 0.14, s * 0.84, s * 0.13, "#78f0fa");
      // Vertical wing
      l4Box34(ctx, -s * 0.18, -s * 0.38, s * 0.36, s * 0.68, s * 0.14, "#dce6ec", "#a4b4c2", "#5a6c7c", SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.15, s * 0.3, s * 0.3, s * 0.14, "#78f0fa");
      // Central glass atrium dome
      l4Dome34(ctx, 0, -s * 0.04, s * 0.15, 0, ["#c4fbff", "#54b8c8", "#245c6e"], 6, SCI_OUTLINE);
      l4GlowBloom(ctx, 0, -s * 0.04, s * 0.24, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_fusion_reactor",
    name: "Fusion Reactor Core",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [18, 18],
    draw: (ctx, s) => {
      const r = s * 0.38;
      drawHexPrism34(ctx, 0, s * 0.02, r, s * 0.14, "#7c8e9e", "#4e5e6e", "#2d3946");
      // Containment coils
      l4Cylinder34(
        ctx,
        0,
        -s * 0.04,
        r * 0.66,
        s * 0.14,
        ["#2e3c4c", "#6a7e92", "#3e4e60"],
        "#8fa4b8",
        "#223444",
        [0.35, 0.7],
        "#e0a032",
        SCI_OUTLINE,
      );
      // Glowing plasma core
      l4Dome34(ctx, 0, -s * 0.1, r * 0.42, 0, ["#d8ffff", "#4ce6f6", "#166c82"], 8, SCI_OUTLINE);
      l4GlowBloom(ctx, 0, -s * 0.1, r * 0.95, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_maglev_station",
    name: "Mag-Lev Transit Hub",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [26, 12],
    draw: (ctx, s) => {
      const w = s * 0.88;
      const h = s * 0.38;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.13, "#ccd8e0", "#8e9fae", "#4a5c6e", SCI_OUTLINE, 4);
      // Sleek curved glass canopy spine
      l4MetalPanel(ctx, -w * 0.44, -h * 0.22, w * 0.88, h * 0.44, "#6ad8ea", "#2a7288", "#c8fbff");
      // Emissive rail track strip along front
      ctx.fillStyle = "#5eeeff";
      ctx.fillRect(-w * 0.46, h * 0.5 + s * 0.04, w * 0.92, s * 0.035);
      l4GlowBloom(ctx, -w * 0.32, h * 0.5 + s * 0.05, s * 0.14, CYAN_CORE, CYAN_MID);
      l4GlowBloom(ctx, w * 0.32, h * 0.5 + s * 0.05, s * 0.14, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_orbital_elevator",
    name: "Orbital Tether Base",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [30, 30],
    draw: (ctx, s) => {
      const r = s * 0.42;
      drawHexPrism34(ctx, 0, s * 0.03, r, s * 0.14, "#889aa8", "#586a7a", "#32404e");
      // 6 structural stabilizer buttresses
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 2.6;
      for (let i = 0; i < 6; i++) {
        const a = (i / 6) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.04);
        ctx.lineTo(Math.cos(a) * r * 0.9, -s * 0.04 + Math.sin(a) * r * 0.78);
        ctx.stroke();
      }
      // Central climber shaft
      l4Cylinder34(
        ctx,
        0,
        -s * 0.08,
        r * 0.38,
        s * 0.22,
        ["#3a4a5a", "#9cb2c4", "#586c7e"],
        "#e0f6fc",
        "#58e4f6",
        [0.3, 0.65],
        "#22303e",
        SCI_OUTLINE,
      );
      l4GlowBloom(ctx, 0, -s * 0.18, r * 0.72, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_shield_pylon",
    name: "Energy Shield Pylon",
    category: "scifi",
    domain: "fortification",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      const r = s * 0.28;
      l4Cylinder34(
        ctx,
        0,
        s * 0.06,
        r,
        s * 0.18,
        ["#364454", "#7e92a4", "#48586a"],
        "#a8bac8",
        "#385064",
        [0.45],
        "#e0a436",
        SCI_OUTLINE,
      );
      l4Dome34(ctx, 0, -s * 0.08, r * 0.56, 0, ["#d8ffff", "#52e4f4", "#1c748a"], 4, SCI_OUTLINE);
      l4GlowBloom(ctx, 0, -s * 0.08, s * 0.36, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_sensor_gate",
    name: "Perimeter Sensor Gatehouse",
    category: "scifi",
    domain: "fortification",
    footprintM: [18, 8],
    draw: (ctx, s) => {
      const w = s * 0.78;
      const h = s * 0.24;
      // Overhead sensor bridge
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.12, "#9aabb8", "#6b7d8e", "#3c4c5c", SCI_OUTLINE, 2);
      // Energy barrier beam between pylons
      ctx.fillStyle = "#5eeeff";
      ctx.fillRect(-w * 0.36, -h * 0.1, w * 0.72, h * 0.2);
      // Twin hex guard towers
      drawHexPrism34(ctx, -w * 0.46, 0, h * 0.72, s * 0.14, "#b8c8d4", "#7e90a0", "#465666");
      drawHexPrism34(ctx, w * 0.46, 0, h * 0.72, s * 0.14, "#b8c8d4", "#7e90a0", "#465666");
      l4GlowBloom(ctx, 0, 0, s * 0.24, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_med_center",
    name: "Bio-Med Clinic",
    category: "scifi",
    domain: "civic",
    footprintM: [18, 14],
    draw: (ctx, s) => {
      const w = s * 0.78;
      const h = s * 0.5;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.14, "#e6eef2", "#b8c8d2", "#687a88", SCI_OUTLINE, 3);
      drawSciWindows(ctx, -w * 0.44, h * 0.5, w * 0.88, s * 0.14, "#7ef4f0");
      // Teal bio-med cross on roof
      ctx.fillStyle = "#2cb4b8";
      ctx.fillRect(-s * 0.055, -s * 0.17, s * 0.11, s * 0.34);
      ctx.fillRect(-s * 0.17, -s * 0.055, s * 0.34, s * 0.11);
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.0;
      ctx.strokeRect(-s * 0.055, -s * 0.17, s * 0.11, s * 0.34);
      l4GlowBloom(ctx, 0, 0, s * 0.22, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_water_reclaimer",
    name: "Atmos Water Reclaimer",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [16, 12],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.42, -s * 0.22, s * 0.84, s * 0.42, s * 0.09, "#8294a4", "#586a7a", "#364654", SCI_OUTLINE, 2);
      for (const ox of [-s * 0.2, s * 0.2]) {
        l4Cylinder34(
          ctx,
          ox,
          -s * 0.06,
          s * 0.18,
          s * 0.16,
          ["#384c5c", "#98b0c0", "#566e80"],
          "#bdd0dc",
          "#3aa4be",
          [0.5],
          "#243240",
          SCI_OUTLINE,
        );
        l4GlowBloom(ctx, ox, -s * 0.14, s * 0.16, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_coolant_tanks",
    name: "Cryo-Fuel Silo Bank",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [16, 10],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.44, -s * 0.16, s * 0.88, s * 0.32, s * 0.06, "#5c6c7c", "#3e4c5c", "#263240", SCI_OUTLINE, 2);
      for (const ox of [-s * 0.27, 0, s * 0.27]) {
        l4Cylinder34(
          ctx,
          ox,
          -s * 0.06,
          s * 0.13,
          s * 0.22,
          ["#465868", "#c2d4e0", "#768c9e"],
          "#dceaf2",
          "#58c8dc",
          [0.35, 0.7],
          "#2c3c4c",
          SCI_OUTLINE,
        );
      }
    },
  },
  {
    id: "sci_wind_turbine",
    name: "Vertical Wind Turbine",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const r = s * 0.38;
      l4ContactShadow(ctx, s * 0.08, s * 0.14, r * 0.62, r * 0.36, 0.36);
      l4Cylinder34(
        ctx,
        0,
        s * 0.04,
        s * 0.12,
        s * 0.24,
        ["#485868", "#a8bac8", "#687a8c"],
        "#dce8f0",
        "#687c8e",
        [0.5],
        "#2a3644",
        SCI_OUTLINE,
      );
      // 3 aerodynamic titanium rotor blades
      for (let i = 0; i < 3; i++) {
        const a = (i / 3) * Math.PI * 2 - 0.45;
        ctx.save();
        ctx.translate(0, -s * 0.08);
        ctx.rotate(a);
        ctx.fillStyle = "#e2edf4";
        ctx.strokeStyle = SCI_OUTLINE;
        ctx.lineWidth = 1.15;
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.035);
        ctx.lineTo(r, -s * 0.015);
        ctx.lineTo(r, s * 0.02);
        ctx.lineTo(0, s * 0.035);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
        ctx.restore();
      }
      ctx.fillStyle = "#62e6f2";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.arc(0, -s * 0.08, s * 0.07, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
    },
  },
  {
    id: "sci_shade_pavilion",
    name: "Tensioned Plaza Pavilion",
    category: "scifi",
    domain: "prop",
    footprintM: [6, 4],
    draw: (ctx, s) => {
      const w = s * 0.74;
      const h = s * 0.42;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#e2ecf0", "#b2c2cc", "#5a6c7a", SCI_OUTLINE, 5);
      l4MetalPanel(ctx, -w * 0.4, -h * 0.34, w * 0.8, h * 0.36, "#4ec4d4", "#287688");
      // Subtle cyan plaza under-lighting
      l4GlowBloom(ctx, 0, h * 0.3, s * 0.2, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_alloy_pier",
    name: "Alloy Docking Pier",
    category: "scifi",
    domain: "maritime",
    footprintM: [8, 16],
    draw: (ctx, s) => {
      const w = s * 0.46;
      const h = s * 0.84;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.09, "#8e9fae", "#607282", "#344452", SCI_OUTLINE, 2);
      // Deck seams
      ctx.strokeStyle = "rgba(13, 19, 28, 0.35)";
      ctx.lineWidth = 0.9;
      for (let i = 1; i < 6; i++) {
        const py = -h * 0.5 + (i / 6) * h;
        ctx.beginPath();
        ctx.moveTo(-w * 0.48, py);
        ctx.lineTo(w * 0.48, py);
        ctx.stroke();
      }
      drawHazardStripe(ctx, -w * 0.46, h * 0.32, w * 0.92, h * 0.12);
      // Mooring beacons
      for (const bx of [-w * 0.34, w * 0.34]) {
        ctx.fillStyle = "#5eeeff";
        ctx.beginPath();
        ctx.arc(bx, h * 0.38, Math.max(2, s * 0.03), 0, Math.PI * 2);
        ctx.fill();
        l4GlowBloom(ctx, bx, h * 0.38, s * 0.14, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_gantry_crane",
    name: "Automated Gantry Crane",
    category: "scifi",
    domain: "maritime",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      const b = s * 0.34;
      l4Box34(ctx, -b * 0.5, -b * 0.5, b, b, s * 0.12, "#e0a63a", "#a47422", "#6e4c16", SCI_OUTLINE, 2);
      drawHazardStripe(ctx, -b * 0.46, b * 0.18, b * 0.92, b * 0.22);
      // Angled crane boom arm
      ctx.save();
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = Math.max(4.5, s * 0.09);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.04);
      ctx.lineTo(s * 0.36, s * 0.28);
      ctx.stroke();
      ctx.strokeStyle = "#f0ba4c";
      ctx.lineWidth = Math.max(2.4, s * 0.048);
      ctx.stroke();
      ctx.restore();
      l4GlowBloom(ctx, s * 0.36, s * 0.28, s * 0.14, AMBER_CORE, AMBER_MID);
    },
  },
  {
    id: "sci_hydro_barge",
    name: "Heavy Cargo Hydro-Barge",
    category: "scifi",
    domain: "vehicle",
    footprintM: [18, 8],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.36;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#8e9fae", "#5c6e7e", "#364654", SCI_OUTLINE, 6);
      // Cargo containers on deck
      l4Box34(ctx, -w * 0.36, -h * 0.34, w * 0.26, h * 0.64, s * 0.06, "#e0a43c", "#a87422", "#6e4a14", SCI_OUTLINE, 1);
      l4Box34(ctx, -w * 0.06, -h * 0.34, w * 0.26, h * 0.64, s * 0.06, "#56a4b4", "#326e7e", "#1e4856", SCI_OUTLINE, 1);
      // Bridge cabin
      l4Box34(ctx, w * 0.24, -h * 0.3, w * 0.18, h * 0.56, s * 0.07, "#d2dde4", "#98a8b4", "#485a6a", SCI_OUTLINE, 2);
      l4GlowBloom(ctx, -w * 0.46, 0, s * 0.14, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_trimaran_skimmer",
    name: "Trimaran Survey Skimmer",
    category: "scifi",
    domain: "vehicle",
    footprintM: [14, 6],
    draw: (ctx, s) => {
      const rx = s * 0.43;
      l4ContactShadow(ctx, 2, 5, rx * 0.9, s * 0.18, 0.38);
      // Side outrigger sponsons
      l4MetalPanel(ctx, -rx * 0.55, -s * 0.24, rx * 0.9, s * 0.09, "#9cb0be", "#5d7080");
      l4MetalPanel(ctx, -rx * 0.55, s * 0.15, rx * 0.9, s * 0.09, "#9cb0be", "#5d7080");
      // Crossbeam
      ctx.fillStyle = "#4c5e6e";
      ctx.fillRect(-rx * 0.18, -s * 0.2, rx * 0.16, s * 0.4);
      // Main sleek hull
      ctx.fillStyle = "#e6f0f4";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(-rx, 0);
      ctx.lineTo(-rx * 0.25, -s * 0.12);
      ctx.lineTo(rx, 0);
      ctx.lineTo(-rx * 0.25, s * 0.12);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Cockpit canopy
      ctx.fillStyle = "#48d8e8";
      ctx.beginPath();
      ctx.ellipse(s * 0.06, 0, s * 0.11, s * 0.055, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, -rx * 0.9, 0, s * 0.14, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_dredger_drone",
    name: "Autonomous Canal Drone",
    category: "scifi",
    domain: "vehicle",
    footprintM: [5, 3],
    draw: (ctx, s) => {
      const w = s * 0.62;
      const h = s * 0.36;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.07, "#e8b044", "#b47c24", "#744e14", SCI_OUTLINE, 5);
      ctx.fillStyle = "#5eeeff";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.arc(w * 0.16, 0, s * 0.085, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, w * 0.16, 0, s * 0.16, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_colony_rover",
    name: "Six-Wheel Colony Rover",
    category: "scifi",
    domain: "vehicle",
    footprintM: [7, 4],
    draw: (ctx, s) => {
      const w = s * 0.64;
      const h = s * 0.34;
      // 6 rugged wheels
      ctx.fillStyle = "#1a222c";
      for (const wx of [-w * 0.36, 0, w * 0.36]) {
        ctx.fillRect(wx - w * 0.09, -h * 0.62, w * 0.18, h * 0.18);
        ctx.fillRect(wx - w * 0.09, h * 0.44, w * 0.18, h * 0.18);
      }
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#e2ecf0", "#a6b8c4", "#5c6e7e", SCI_OUTLINE, 4);
      // Panoramic cyan visor
      l4MetalPanel(ctx, w * 0.12, -h * 0.34, w * 0.28, h * 0.68, "#6ee8f6", "#2c7c92");
      // Rear equipment pack
      l4MetalPanel(ctx, -w * 0.4, -h * 0.32, w * 0.32, h * 0.64, "#8a9cab", "#526474", "#e0a438");
    },
  },
  {
    id: "sci_cargo_pods",
    name: "Stacked Alloy Cargo Pods",
    category: "scifi",
    domain: "prop",
    footprintM: [5, 4],
    draw: (ctx, s) => {
      const u = s * 0.28;
      l4Box34(ctx, -u * 1.05, -u * 0.72, u * 0.96, u * 0.76, s * 0.08, "#e0a43c", "#a47222", "#6c4a14", SCI_OUTLINE, 2);
      l4Box34(ctx, u * 0.06, -u * 0.58, u * 0.96, u * 0.76, s * 0.08, "#58a8ba", "#326e80", "#1e4856", SCI_OUTLINE, 2);
      l4Box34(ctx, -u * 0.44, u * 0.1, u * 0.96, u * 0.72, s * 0.09, "#bccad4", "#8496a6", "#4c5e6e", SCI_OUTLINE, 2);
    },
  },
  {
    id: "sci_barrier_wall",
    name: "Energy Barrier Wall",
    category: "scifi",
    domain: "fortification",
    footprintM: [16, 4],
    draw: (ctx, s) => {
      const w = s * 0.9;
      const h = s * 0.22;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.1, "#8c9eae", "#5d7080", "#344452", SCI_OUTLINE, 2);
      // Emissive plasma barrier rail
      ctx.fillStyle = "#68f2ff";
      ctx.fillRect(-w * 0.46, -h * 0.14, w * 0.92, h * 0.28);
      l4GlowBloom(ctx, 0, 0, s * 0.26, CYAN_CORE, CYAN_MID);
      // End emitter pylons
      l4Box34(ctx, -w * 0.52, -h * 0.65, w * 0.12, h * 1.3, s * 0.12, "#b4c4d0", "#7c8e9e", "#465666", SCI_OUTLINE, 2);
      l4Box34(ctx, w * 0.4, -h * 0.65, w * 0.12, h * 1.3, s * 0.12, "#b4c4d0", "#7c8e9e", "#465666", SCI_OUTLINE, 2);
    },
  },
  {
    id: "sci_orbital_uplink",
    name: "Orbital Comms Dish",
    category: "scifi",
    domain: "civic",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        r * 0.92,
        s * 0.14,
        ["#344250", "#66788a", "#445464"],
        "#8fa2b2",
        "#4c5e70",
        [0.5],
        "#222e3a",
        SCI_OUTLINE,
      );
      l4Dome34(ctx, -r * 0.08, -s * 0.06, r * 0.72, 0, ["#e4eef4", "#a4b8c8", "#5c7082"], 4, SCI_OUTLINE);
      ctx.fillStyle = "#62ecfa";
      ctx.beginPath();
      ctx.arc(-r * 0.08, -s * 0.06, r * 0.2, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, -r * 0.08, -s * 0.06, r * 0.55, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_cryo_pods",
    name: "Cryo-Pod Array",
    category: "scifi",
    domain: "building",
    footprintM: [10, 8],
    draw: (ctx, s) => {
      const w = s * 0.8;
      const h = s * 0.5;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.1, "#5c6d7e", "#3c4b5a", "#24303c", SCI_OUTLINE, 3);
      for (const dx of [-w * 0.27, 0, w * 0.27]) {
        l4MetalPanel(ctx, dx - w * 0.1, -h * 0.36, w * 0.2, h * 0.72, "#92f6ff", "#3494a8", "#e0ffff");
        l4GlowBloom(ctx, dx, 0, s * 0.14, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_drone_bay",
    name: "Autonomous Drone Bay",
    category: "scifi",
    domain: "vehicle",
    footprintM: [12, 10],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const h = s * 0.58;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.12, "#6c7e8e", "#485868", "#2c3846", SCI_OUTLINE, 2);
      // Recessed launch bay
      ctx.fillStyle = "#1c2632";
      ctx.fillRect(-w * 0.34, -h * 0.32, w * 0.68, h * 0.64);
      ctx.strokeStyle = "#f0b442";
      ctx.lineWidth = 1.6;
      ctx.strokeRect(-w * 0.34, -h * 0.32, w * 0.68, h * 0.64);
      // Parked scout drone inside bay
      l4MetalPanel(ctx, -w * 0.14, -h * 0.14, w * 0.28, h * 0.28, "#d4e0e8", "#7e90a0", "#58e8f4");
      drawHazardStripe(ctx, -w * 0.44, h * 0.36, w * 0.88, h * 0.1);
      l4GlowBloom(ctx, 0, 0, s * 0.18, AMBER_CORE, AMBER_MID);
    },
  },
  {
    id: "sci_plasma_conduit",
    name: "Plasma Power Conduit",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [16, 4],
    draw: (ctx, s) => {
      const w = s * 0.9;
      const h = s * 0.22;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#586878", "#384654", "#222c38", SCI_OUTLINE, 2);
      ctx.fillStyle = "#76f4ff";
      ctx.fillRect(-w * 0.46, -h * 0.18, w * 0.92, h * 0.36);
      // Clamp collars
      for (const cx of [-w * 0.28, 0, w * 0.28]) {
        l4MetalPanel(ctx, cx - w * 0.05, -h * 0.62, w * 0.1, h * 1.24, "#9cb0be", "#586a7a");
      }
      l4GlowBloom(ctx, 0, 0, s * 0.24, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_beacon_spire",
    name: "Nav Beacon Spire",
    category: "scifi",
    domain: "fortification",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      const r = s * 0.32;
      l4GlowBloom(ctx, 0, -s * 0.08, r * 1.55, CYAN_CORE, CYAN_MID);
      drawHexPrism34(ctx, 0, s * 0.04, r, s * 0.12, "#6c7e90", "#465666", "#2a3644");
      l4Cylinder34(
        ctx,
        0,
        -s * 0.1,
        r * 0.4,
        s * 0.22,
        ["#364858", "#8ca2b4", "#4c6072"],
        "#d8fbff",
        "#68ecff",
        [0.4],
        "#e0a438",
        SCI_OUTLINE,
      );
    },
  },
  {
    id: "sci_hydro_tower",
    name: "Hydroponic Spire",
    category: "scifi",
    domain: "civic",
    footprintM: [11, 11],
    draw: (ctx, s) => {
      const r = s * 0.34;
      l4Cylinder34(
        ctx,
        0,
        s * 0.04,
        r,
        s * 0.24,
        ["#2d5440", "#64a874", "#3d7452"],
        "#9ce0a8",
        "#488c5c",
        [0.32, 0.66],
        "#94a6b4",
        SCI_OUTLINE,
      );
      l4Dome34(ctx, 0, -s * 0.1, r * 0.86, 0, ["#d2f8ec", "#68c298", "#2d6852"], 6, SCI_OUTLINE);
      l4GlowBloom(ctx, 0, -s * 0.1, r * 0.6, CYAN_CORE, CYAN_MID);
    },
  },
  /* --------------------------------------------------------------------------
     4 New Level 4 Sci-Fi Assets (37–40)
  -------------------------------------------------------------------------- */
  {
    id: "sci_shuttle_craft",
    name: "Orbital Dropship Shuttle",
    category: "scifi",
    domain: "vehicle",
    footprintM: [16, 12],
    draw: (ctx, s) => {
      l4ContactShadow(ctx, s * 0.04, s * 0.1, s * 0.42, s * 0.28, 0.42);
      // Swept delta wings
      ctx.fillStyle = "#6c7e90";
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.35;
      ctx.beginPath();
      ctx.moveTo(s * 0.18, 0);
      ctx.lineTo(-s * 0.28, -s * 0.38);
      ctx.lineTo(-s * 0.38, -s * 0.34);
      ctx.lineTo(-s * 0.24, 0);
      ctx.lineTo(-s * 0.38, s * 0.34);
      ctx.lineTo(-s * 0.28, s * 0.38);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Main titanium fuselage
      ctx.fillStyle = "#dce6ee";
      ctx.beginPath();
      ctx.moveTo(s * 0.44, 0);
      ctx.lineTo(s * 0.12, -s * 0.14);
      ctx.lineTo(-s * 0.34, -s * 0.12);
      ctx.lineTo(-s * 0.4, 0);
      ctx.lineTo(-s * 0.34, s * 0.12);
      ctx.lineTo(s * 0.12, s * 0.14);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Cockpit canopy & amber fuselage stripe
      ctx.fillStyle = "#48d8ea";
      ctx.beginPath();
      ctx.ellipse(s * 0.16, 0, s * 0.11, s * 0.055, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      ctx.fillStyle = "#e09e34";
      ctx.fillRect(-s * 0.22, -s * 0.045, s * 0.22, s * 0.09);
      // Twin thruster blooms
      l4GlowBloom(ctx, -s * 0.4, -s * 0.06, s * 0.16, CYAN_CORE, CYAN_MID);
      l4GlowBloom(ctx, -s * 0.4, s * 0.06, s * 0.16, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_holo_monument",
    name: "Holographic Spire Plaza",
    category: "scifi",
    domain: "civic",
    footprintM: [16, 16],
    draw: (ctx, s) => {
      const r = s * 0.4;
      // Stepped octagonal/hex civic plinth
      drawHexPrism34(ctx, 0, s * 0.04, r, s * 0.09, "#9aabb8", "#687a8a", "#3d4d5c");
      drawHexPrism34(ctx, 0, -s * 0.01, r * 0.64, s * 0.08, "#bfd0dc", "#8498a8", "#4e6070");
      // Projector emitter core
      l4Cylinder34(
        ctx,
        0,
        -s * 0.06,
        r * 0.3,
        s * 0.1,
        ["#2e4050", "#688296", "#3d5264"],
        "#b4fbff",
        "#48e4f6",
        [],
        "#22303e",
        SCI_OUTLINE,
      );
      // Floating holographic polyhedron spire
      l4GlowBloom(ctx, 0, -s * 0.18, r * 0.92, CYAN_CORE, CYAN_MID);
      ctx.save();
      ctx.fillStyle = "rgba(110, 244, 255, 0.58)";
      ctx.strokeStyle = "#b8fbff";
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.38);
      ctx.lineTo(s * 0.12, -s * 0.18);
      ctx.lineTo(0, -s * 0.04);
      ctx.lineTo(-s * 0.12, -s * 0.18);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "sci_maglev_bridge",
    name: "Maglev Energy Bridge",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [26, 8],
    draw: (ctx, s) => {
      const w = s * 0.92;
      const h = s * 0.3;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.08, 4, 8, 0.42);
      // Deck span
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#8c9eae", "#5d7080", "#344452", SCI_OUTLINE, 2);
      // Dual luminous maglev guide rails
      ctx.fillStyle = "#5ef0ff";
      ctx.fillRect(-w * 0.48, -h * 0.24, w * 0.96, h * 0.14);
      ctx.fillRect(-w * 0.48, h * 0.1, w * 0.96, h * 0.14);
      // 4 energy arch pylons
      for (const px of [-w * 0.32, w * 0.32]) {
        l4Box34(ctx, px - w * 0.05, -h * 0.68, w * 0.1, h * 0.26, s * 0.08, "#c2d2de", "#8698a8", "#485a6a", SCI_OUTLINE, 1);
        l4Box34(ctx, px - w * 0.05, h * 0.42, w * 0.1, h * 0.26, s * 0.08, "#c2d2de", "#8698a8", "#485a6a", SCI_OUTLINE, 1);
        l4GlowBloom(ctx, px, 0, s * 0.18, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_mech_bay",
    name: "Exo-Mech Hangar Bay",
    category: "scifi",
    domain: "building",
    footprintM: [22, 18],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.58;
      // Main armored hangar volume
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.16, "#7e90a0", "#526474", "#2e3c4a", SCI_OUTLINE, 2);
      // Reinforced roof blast doors
      l4MetalPanel(ctx, -w * 0.38, -h * 0.38, w * 0.36, h * 0.72, "#9ab0c0", "#627688", "#e0a438");
      l4MetalPanel(ctx, w * 0.02, -h * 0.38, w * 0.36, h * 0.72, "#9ab0c0", "#627688", "#e0a438");
      // Hazard bay apron
      drawHazardStripe(ctx, -w * 0.46, h * 0.34, w * 0.92, h * 0.12);
      // Open mech bay door on south elevation with amber work lights
      l4MetalPanel(ctx, -w * 0.22, h * 0.5 + s * 0.02, w * 0.44, s * 0.12, "#202b36", "#141c24");
      l4GlowBloom(ctx, 0, h * 0.5 + s * 0.08, s * 0.22, AMBER_CORE, AMBER_MID);
    },
  },
];
