import { TIER3_SCIFI_ASSETS_EXTRA } from "./scifiExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4MetalPanel } from "./level4Primitives";

/* ============================================================================
   Level 4 Sci-Fi Colony & Spaceport Procedural Library — 40 Distinct Assets
   Brushed titanium/steel 3/4 volumes, cyan/amber emissive cores, hazard
   striping, and crisp dark steel outlines (hex-0d131c).
============================================================================ */

export const SCI_OUTLINE = AP.c2097;
export const CYAN_CORE = "rgba(130, 248, 255, 0.92)";
export const CYAN_MID = "rgba(38, 198, 232, 0.40)";
export const AMBER_CORE = "rgba(255, 224, 132, 0.92)";
export const AMBER_MID = "rgba(235, 148, 38, 0.40)";

export function drawHazardStripe(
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
  ctx.fillStyle = AP.c2098;
  ctx.fillRect(x, y, w, h);
  ctx.fillStyle = AP.c2099;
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

export function drawHexPrism34(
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
  g.addColorStop(0, AP.c2100);
  g.addColorStop(0.55, AP.c2101);
  g.addColorStop(1, AP.c2102);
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
  color = AP.c2103,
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
        [AP.c2104, AP.c2105, AP.c2106],
        AP.c2107,
        AP.c2108,
        [0.5],
        AP.c2109,
        SCI_OUTLINE,
      );
      // Lush hydroponic terrace interior ring
      ctx.fillStyle = AP.c2110;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.04, r * 0.9, r * 0.72, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = AP.c2111;
      ctx.beginPath();
      ctx.ellipse(-r * 0.18, -r * 0.06, r * 0.36, r * 0.28, -0.3, 0, Math.PI * 2);
      ctx.ellipse(r * 0.24, r * 0.08, r * 0.3, r * 0.22, 0.2, 0, Math.PI * 2);
      ctx.fill();
      // Translucent geodesic dome shell
      l4Dome34(ctx, 0, -r * 0.06, r * 0.88, 0, [AP.c2112, AP.c2113, AP.c2114], 10, SCI_OUTLINE);
      // Geodesic horizontal latitude rings
      ctx.strokeStyle = "rgba(18, 44, 58, 0.45)";
      ctx.lineWidth = 1.0;
      for (const frac of [0.38, 0.68]) {
        ctx.beginPath();
        ctx.arc(0, -r * 0.06, r * 0.88 * frac, 0, Math.PI * 2);
        ctx.stroke();
      }
      // Airlock entry vestibule
      l4Box34(ctx, -r * 0.24, r * 0.68, r * 0.48, r * 0.22, s * 0.07, AP.c2115, AP.c2116, AP.c2117, SCI_OUTLINE, 2);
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
      drawHexPrism34(ctx, 0, -s * 0.02, r, s * 0.14, AP.c2118, AP.c2119, AP.c2120);
      drawHexPrism34(ctx, 0, -s * 0.06, r * 0.72, s * 0.11, AP.c2121, AP.c2122, AP.c2123);
      drawHexPrism34(ctx, 0, -s * 0.1, r * 0.42, s * 0.08, AP.c2124, AP.c2125, AP.c2126);
      // Cyan tactical command core
      ctx.fillStyle = AP.c2127;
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
      l4Box34(ctx, -s * 0.44, -s * 0.02, s * 0.4, s * 0.34, s * 0.04, AP.c2128, AP.c2129, AP.c2130, SCI_OUTLINE, 2);
      // North wing
      l4Box34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.3, s * 0.14, AP.c2131, AP.c2132, AP.c2133, SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.42, -s * 0.06, s * 0.84, s * 0.14, AP.c2134);
      // Rooftop garden strip & solar strip
      ctx.fillStyle = AP.c2135;
      ctx.fillRect(-s * 0.38, -s * 0.32, s * 0.44, s * 0.1);
      drawSolarCells(ctx, s * 0.1, -s * 0.32, s * 0.28, s * 0.12);
      // East wing
      l4Box34(ctx, -s * 0.04, -s * 0.08, s * 0.46, s * 0.34, s * 0.14, AP.c2136, AP.c2137, AP.c2138, SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.02, s * 0.26, s * 0.42, s * 0.14, AP.c2139);
      l4MetalPanel(ctx, s * 0.04, -s * 0.02, s * 0.3, s * 0.18, AP.c2140, AP.c2119, AP.c2141);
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
        [AP.c2142, AP.c2143, AP.c2144],
        AP.c2145,
        AP.c2146,
        [0.55],
        AP.c2147,
        SCI_OUTLINE,
      );
      // Hazard perimeter dashed ring
      ctx.save();
      ctx.strokeStyle = AP.c2148;
      ctx.lineWidth = Math.max(2, s * 0.03);
      ctx.setLineDash([s * 0.08, s * 0.06]);
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.02, r * 0.82, r * 0.34, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.restore();
      // Landing chevron emblem
      ctx.fillStyle = AP.c2149;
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
        ctx.fillStyle = AP.c2127;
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
        l4Box34(ctx, bx, -bh * 0.5, bw, bh, s * 0.11, AP.c2150, AP.c2151, AP.c2152, SCI_OUTLINE, 4);
        // Glass vault ribs
        ctx.fillStyle = "rgba(180, 244, 248, 0.34)";
        ctx.fillRect(bx + 2, -bh * 0.44, bw - 4, bh * 0.88);
        ctx.strokeStyle = AP.c2153;
        ctx.lineWidth = 1.0;
        for (let k = 1; k < 4; k++) {
          const ry = -bh * 0.5 + (k / 4) * bh;
          ctx.beginPath();
          ctx.moveTo(bx + 1, ry);
          ctx.lineTo(bx + bw - 1, ry);
          ctx.stroke();
        }
        // Cyan grow-light glow on front face
        ctx.fillStyle = AP.c2154;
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
        [AP.c2155, AP.c2156, AP.c2157],
        AP.c2158,
        AP.c2159,
        [0.5],
        AP.c2160,
        SCI_OUTLINE,
      );
      // Concave parabolic dish
      l4Dome34(ctx, 0, -s * 0.06, r, 0, [AP.c2161, AP.c2121, AP.c2162], 6, SCI_OUTLINE);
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
      ctx.fillStyle = AP.c2163;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c2164, AP.c1399, AP.c2109, SCI_OUTLINE, 2);
      drawSolarCells(ctx, -w * 0.45, -h * 0.42, w * 0.42, h * 0.84);
      drawSolarCells(ctx, w * 0.03, -h * 0.42, w * 0.42, h * 0.84);
      // Central power busbar with amber indicator
      ctx.fillStyle = AP.c2165;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.1, AP.c2166, AP.c2144, AP.c424, SCI_OUTLINE, 2);
      // Recessed slipway basin
      ctx.fillStyle = AP.c2167;
      ctx.fillRect(-w * 0.34, -h * 0.4, w * 0.68, h * 0.8);
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.1;
      ctx.strokeRect(-w * 0.34, -h * 0.4, w * 0.68, h * 0.8);
      // Hazard rails along slipway
      drawHazardStripe(ctx, -w * 0.44, -h * 0.42, w * 0.08, h * 0.84);
      drawHazardStripe(ctx, w * 0.36, -h * 0.42, w * 0.08, h * 0.84);
      // Hull under repair inside dock
      ctx.fillStyle = AP.c2168;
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
      l4MetalPanel(ctx, -w * 0.48, -h * 0.08, w * 0.96, h * 0.14, AP.c2169, AP.c2170);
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
      l4Box34(ctx, -s * 0.4, -s * 0.3, s * 0.8, s * 0.54, s * 0.14, AP.c2171, AP.c2172, AP.c2173, SCI_OUTLINE, 2);
      // Dual intake turbine wells
      l4Cylinder34(
        ctx,
        -s * 0.16,
        -s * 0.04,
        s * 0.15,
        s * 0.08,
        [AP.c2174, AP.c2175, AP.c2176],
        AP.c2177,
        AP.c2178,
        [],
        AP.c2179,
        SCI_OUTLINE,
      );
      l4Cylinder34(
        ctx,
        s * 0.18,
        -s * 0.04,
        s * 0.15,
        s * 0.08,
        [AP.c2174, AP.c2175, AP.c2176],
        AP.c2177,
        AP.c2178,
        [],
        AP.c2179,
        SCI_OUTLINE,
      );
      drawSciWindows(ctx, -s * 0.36, s * 0.24, s * 0.72, s * 0.14, AP.c2180);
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
      drawHexPrism34(ctx, 0, s * 0.02, r, s * 0.12, AP.c2181, AP.c2182, AP.c2173);
      l4Cylinder34(
        ctx,
        0,
        -s * 0.08,
        r * 0.48,
        s * 0.16,
        [AP.c2183, AP.c2184, AP.c2185],
        AP.c2186,
        AP.c2187,
        [0.5],
        AP.c2179,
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.15, AP.c2188, AP.c2189, AP.c2190, SCI_OUTLINE, 2);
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
        l4MetalPanel(ctx, ox - w * 0.1, h * 0.5 + s * 0.02, w * 0.2, s * 0.11, AP.c2191, AP.c518, AP.c2192);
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
      l4Box34(ctx, -s * 0.44, -s * 0.2, s * 0.88, s * 0.34, s * 0.13, AP.c2193, AP.c2194, AP.c2195, SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.42, s * 0.14, s * 0.84, s * 0.13, AP.c2196);
      // Vertical wing
      l4Box34(ctx, -s * 0.18, -s * 0.38, s * 0.36, s * 0.68, s * 0.14, AP.c2197, AP.c2198, AP.c2199, SCI_OUTLINE, 2);
      drawSciWindows(ctx, -s * 0.15, s * 0.3, s * 0.3, s * 0.14, AP.c2196);
      // Central glass atrium dome
      l4Dome34(ctx, 0, -s * 0.04, s * 0.15, 0, [AP.c2200, AP.c2201, AP.c2202], 6, SCI_OUTLINE);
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
      drawHexPrism34(ctx, 0, s * 0.02, r, s * 0.14, AP.c2203, AP.c2204, AP.c2205);
      // Containment coils
      l4Cylinder34(
        ctx,
        0,
        -s * 0.04,
        r * 0.66,
        s * 0.14,
        [AP.c2206, AP.c2207, AP.c2208],
        AP.c2209,
        AP.c2210,
        [0.35, 0.7],
        AP.c2211,
        SCI_OUTLINE,
      );
      // Glowing plasma core
      l4Dome34(ctx, 0, -s * 0.1, r * 0.42, 0, [AP.c1792, AP.c2212, AP.c2213], 8, SCI_OUTLINE);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.13, AP.c2193, AP.c2214, AP.c2215, SCI_OUTLINE, 4);
      // Sleek curved glass canopy spine
      l4MetalPanel(ctx, -w * 0.44, -h * 0.22, w * 0.88, h * 0.44, AP.c2216, AP.c2217, AP.c2218);
      // Emissive rail track strip along front
      ctx.fillStyle = AP.c2127;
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
      drawHexPrism34(ctx, 0, s * 0.03, r, s * 0.14, AP.c2219, AP.c2220, AP.c2221);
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
        [AP.c2222, AP.c2223, AP.c2224],
        AP.c2225,
        AP.c2226,
        [0.3, 0.65],
        AP.c2227,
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
        [AP.c399, AP.c1397, AP.c2228],
        AP.c2229,
        AP.c2230,
        [0.45],
        AP.c2231,
        SCI_OUTLINE,
      );
      l4Dome34(ctx, 0, -s * 0.08, r * 0.56, 0, [AP.c1792, AP.c2232, AP.c2233], 4, SCI_OUTLINE);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.12, AP.c2234, AP.c1344, AP.c2235, SCI_OUTLINE, 2);
      // Energy barrier beam between pylons
      ctx.fillStyle = AP.c2127;
      ctx.fillRect(-w * 0.36, -h * 0.1, w * 0.72, h * 0.2);
      // Twin hex guard towers
      drawHexPrism34(ctx, -w * 0.46, 0, h * 0.72, s * 0.14, AP.c2168, AP.c2122, AP.c2173);
      drawHexPrism34(ctx, w * 0.46, 0, h * 0.72, s * 0.14, AP.c2168, AP.c2122, AP.c2173);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.14, AP.c548, AP.c2236, AP.c2237, SCI_OUTLINE, 3);
      drawSciWindows(ctx, -w * 0.44, h * 0.5, w * 0.88, s * 0.14, AP.c2238);
      // Teal bio-med cross on roof
      ctx.fillStyle = AP.c2239;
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
      l4Box34(ctx, -s * 0.42, -s * 0.22, s * 0.84, s * 0.42, s * 0.09, AP.c2240, AP.c2220, AP.c2241, SCI_OUTLINE, 2);
      for (const ox of [-s * 0.2, s * 0.2]) {
        l4Cylinder34(
          ctx,
          ox,
          -s * 0.06,
          s * 0.18,
          s * 0.16,
          [AP.c2242, AP.c2243, AP.c2244],
          AP.c2245,
          AP.c2246,
          [0.5],
          AP.c2247,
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
      l4Box34(ctx, -s * 0.44, -s * 0.16, s * 0.88, s * 0.32, s * 0.06, AP.c771, AP.c2104, AP.c2248, SCI_OUTLINE, 2);
      for (const ox of [-s * 0.27, 0, s * 0.27]) {
        l4Cylinder34(
          ctx,
          ox,
          -s * 0.06,
          s * 0.13,
          s * 0.22,
          [AP.c2249, AP.c2250, AP.c2251],
          AP.c2252,
          AP.c2253,
          [0.35, 0.7],
          AP.c1347,
          SCI_OUTLINE,
        );
      }
    },
  },
  ...TIER3_SCIFI_ASSETS_EXTRA,
];
