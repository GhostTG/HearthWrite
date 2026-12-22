import { type Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4ContactShadow,
  l4Cylinder34,
  l4GlowBloom,
  l4MetalPanel,
  l4WoodPlanks,
} from "./level4Primitives";

/* ============================================================================
   Tier 3 Architectural Interiors — Level 4 Pure-Code 3/4 Library (40 Assets)
   (Spans Fantasy, Historical, Sci-Fi, Contemporary & Post-Apoc Floorplans)
============================================================================ */

export const TIER3_INTERIOR_ASSETS: readonly Tier3AssetSpec[] = [
  {
    id: "int_banquet_table",
    name: "Long Banquet Table",
    category: "interiors",
    domain: "interior",
    footprintM: [5, 2],
    draw: (ctx, s) => {
      const w = s * 0.86;
      const h = s * 0.32;
      const wallH = s * 0.14;
      const y0 = -h * 0.5 - wallH * 0.35;
      // 3/4 oak banquet table top + front apron
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#b48252", "#885c34", "#5c3b20", "#1c120a", 2);
      l4WoodPlanks(ctx, -w * 0.48, y0 + 1.5, w * 0.96, h - 3, false, "rgba(140, 92, 48, 0.18)", 4);
      // Crimson embroidered runner with gold trim
      ctx.fillStyle = "#8e2e2a";
      ctx.fillRect(-w * 0.42, y0 + h * 0.28, w * 0.84, h * 0.44);
      ctx.strokeStyle = "#d8b464";
      ctx.lineWidth = 0.9;
      ctx.strokeRect(-w * 0.4, y0 + h * 0.32, w * 0.8, h * 0.36);
      // Pewter plates & glowing brass candelabra
      for (const px of [-w * 0.3, w * 0.3]) {
        ctx.fillStyle = "#c8cdd0";
        ctx.strokeStyle = "#3a4046";
        ctx.lineWidth = 0.8;
        ctx.beginPath();
        ctx.ellipse(px, y0 + h * 0.5, s * 0.045, s * 0.032, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      ctx.fillStyle = "#e6c46c";
      ctx.beginPath();
      ctx.arc(0, y0 + h * 0.5, s * 0.04, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, y0 + h * 0.48, s * 0.22, "rgba(255, 228, 138, 0.85)", "rgba(255, 140, 42, 0.34)");
    },
  },
  {
    id: "int_round_table",
    name: "Tavern Table & Chairs",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const r = s * 0.24;
      // 4 surrounding 3/4 wooden stools
      for (let i = 0; i < 4; i++) {
        const a = (i / 4) * Math.PI * 2 + 0.42;
        const cx = Math.cos(a) * r * 1.48;
        const cy = Math.sin(a) * r * 1.24;
        l4Cylinder34(ctx, cx, cy, r * 0.3, s * 0.09, ["#4e321c", "#8c5d36", "#664224"], "#aa764a", "#8a5c36", [], "#24160c", "#1a1008");
      }
      // 3/4 round pedestal oak table
      l4Cylinder34(ctx, 0, 0, r, s * 0.14, ["#4a2e18", "#94643c", "#684324"], "#b68252", "#9e6e42", [], "#26180d", "#1a1008");
      // Tankard & glowing tabletop candle
      ctx.fillStyle = "#d8dce0";
      ctx.beginPath();
      ctx.arc(-r * 0.34, -s * 0.07, r * 0.16, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = "#fff0b0";
      ctx.beginPath();
      ctx.arc(r * 0.14, -s * 0.08, r * 0.12, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, r * 0.14, -s * 0.08, r * 0.95, "rgba(255, 224, 132, 0.82)", "rgba(255, 138, 40, 0.3)");
    },
  },
  {
    id: "int_bar_counter",
    name: "Timber Bar Counter",
    category: "interiors",
    domain: "interior",
    footprintM: [6, 2],
    draw: (ctx, s) => {
      const w = s * 0.88;
      const h = s * 0.24;
      const wallH = s * 0.22;
      const y0 = -h * 0.5 - wallH * 0.4;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#a87042", "#7c4e2a", "#56341a", "#1a1008", 2);
      // Recessed front wainscot panels
      const panels = 4;
      const pw = (w - 10) / panels;
      ctx.strokeStyle = "#2c1a0e";
      ctx.lineWidth = 1.0;
      for (let i = 0; i < panels; i++) {
        const px = -w * 0.5 + 5 + i * pw + 2;
        ctx.fillStyle = "#462814";
        ctx.fillRect(px, y0 + h + 3, pw - 4, wallH - 7);
        ctx.strokeRect(px, y0 + h + 3, pw - 4, wallH - 7);
      }
      // Brass footrail
      ctx.strokeStyle = "#d8b462";
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, y0 + h + wallH - 2);
      ctx.lineTo(w * 0.46, y0 + h + wallH - 2);
      ctx.stroke();
      // Tavern mugs & brass tap on counter top
      for (const mx of [-w * 0.28, -w * 0.12, w * 0.22]) {
        ctx.fillStyle = "#d4a862";
        ctx.strokeStyle = "#26180c";
        ctx.lineWidth = 0.8;
        ctx.beginPath();
        ctx.arc(mx, y0 + h * 0.5, s * 0.032, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "int_hearth_fire",
    name: "Stone Hearth Fireplace",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 2],
    draw: (ctx, s) => {
      const w = s * 0.74;
      const h = s * 0.26;
      const wallH = s * 0.28;
      const y0 = -h * 0.5 - wallH * 0.42;
      // Dressed stone mantle & hearth breast
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#c4baaa", "#948c7e", "#6e665c", "#1c1814", 1.5);
      // Recessed arched firebox opening on front face
      const fx = -w * 0.26;
      const fw = w * 0.52;
      const fy = y0 + h + wallH * 0.22;
      const fh = wallH * 0.78;
      ctx.fillStyle = "#1c120c";
      ctx.beginPath();
      ctx.moveTo(fx, fy + fh);
      ctx.lineTo(fx, fy + fh * 0.42);
      ctx.quadraticCurveTo(0, fy - fh * 0.12, fx + fw, fy + fh * 0.42);
      ctx.lineTo(fx + fw, fy + fh);
      ctx.closePath();
      ctx.fill();
      // Glowing embers, flames & warm bloom spilling onto hearth
      l4GlowBloom(ctx, 0, fy + fh * 0.62, w * 0.58, "rgba(255, 224, 132, 0.9)", "rgba(255, 126, 36, 0.46)");
      ctx.fillStyle = "#eb6824";
      ctx.beginPath();
      ctx.arc(0, fy + fh * 0.72, fw * 0.34, Math.PI, 0);
      ctx.fill();
      ctx.fillStyle = "#ffea92";
      ctx.beginPath();
      ctx.arc(0, fy + fh * 0.74, fw * 0.18, Math.PI, 0);
      ctx.fill();
    },
  },
  {
    id: "int_bed_single",
    name: "Timber Bed & Pillow",
    category: "interiors",
    domain: "interior",
    footprintM: [2, 3],
    draw: (ctx, s) => {
      const w = s * 0.48;
      const h = s * 0.66;
      const wallH = s * 0.14;
      const y0 = -h * 0.5 - wallH * 0.3;
      // 3/4 oak frame & footboard
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#8e5f38", "#684426", "#482e18", "#1a1008", 2);
      // Raised oak headboard
      l4Box34(ctx, -w * 0.52, y0 - s * 0.06, w * 1.04, s * 0.08, s * 0.06, "#9e6b40", "#764c2a", "#50321a", "#1a1008", 1.5);
      // Cream sheet & quilted crimson blanket
      ctx.fillStyle = "#ebe2ce";
      ctx.fillRect(-w * 0.42, y0 + s * 0.04, w * 0.84, h * 0.28);
      const bg = ctx.createLinearGradient(-w * 0.42, y0 + h * 0.3, w * 0.42, y0 + h * 0.94);
      bg.addColorStop(0, "#c25a44");
      bg.addColorStop(1, "#863426");
      ctx.fillStyle = bg;
      ctx.fillRect(-w * 0.42, y0 + h * 0.3, w * 0.84, h * 0.64);
      // Plump shaded pillow
      ctx.fillStyle = "#f8f2e4";
      ctx.strokeStyle = "#8a7e6a";
      ctx.lineWidth = 0.8;
      ctx.beginPath();
      ctx.roundRect(-w * 0.34, y0 + h * 0.08, w * 0.68, h * 0.18, 4);
      ctx.fill();
      ctx.stroke();
    },
  },
  {
    id: "int_bed_canopy",
    name: "Four-Poster Canopy Bed",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 3.5],
    draw: (ctx, s) => {
      const w = s * 0.68;
      const h = s * 0.72;
      const wallH = s * 0.14;
      const y0 = -h * 0.5 - wallH * 0.3;
      // Luxury timber base
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#744428", "#522e1a", "#381e10", "#180d07", 2);
      // Velvet burgundy coverlet with gold border
      const bg = ctx.createLinearGradient(-w * 0.44, y0, w * 0.44, y0 + h);
      bg.addColorStop(0, "#964050");
      bg.addColorStop(1, "#5c222e");
      ctx.fillStyle = bg;
      ctx.fillRect(-w * 0.44, y0 + h * 0.26, w * 0.88, h * 0.68);
      ctx.strokeStyle = "#d8b262";
      ctx.lineWidth = 1.0;
      ctx.strokeRect(-w * 0.38, y0 + h * 0.32, w * 0.76, h * 0.56);
      // Twin tufted pillows
      ctx.fillStyle = "#f5ece0";
      ctx.strokeStyle = "#7e7264";
      ctx.lineWidth = 0.8;
      for (const px of [-w * 0.38, w * 0.04]) {
        ctx.beginPath();
        ctx.roundRect(px, y0 + h * 0.06, w * 0.34, h * 0.18, 3);
        ctx.fill();
        ctx.stroke();
      }
      // 4 raised gilded canopy corner posts
      for (const [cx, cy] of [
        [-w * 0.47, y0 + 2],
        [w * 0.47, y0 + 2],
        [-w * 0.47, y0 + h - 2],
        [w * 0.47, y0 + h - 2],
      ]) {
        ctx.fillStyle = "#d8b460";
        ctx.strokeStyle = "#22140a";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.arc(cx, cy, s * 0.045, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "int_bookshelf",
    name: "Library Bookshelf",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 1],
    draw: (ctx, s) => {
      const w = s * 0.8;
      const h = s * 0.2;
      const wallH = s * 0.34;
      const y0 = -h * 0.5 - wallH * 0.42;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#94623a", "#6e4626", "#462a16", "#1a1008", 1.5);
      // Two recessed front shelf bays filled with colorful book spines
      const spineCols = ["#a83430", "#3a6e7c", "#c89642", "#46784a", "#784268", "#b85c3a"];
      for (let shelf = 0; shelf < 2; shelf++) {
        const sy = y0 + h + 3 + shelf * (wallH * 0.46);
        const sh = wallH * 0.36;
        ctx.fillStyle = "#24150c";
        ctx.fillRect(-w * 0.44, sy, w * 0.88, sh);
        const books = 9;
        const bw = (w * 0.84) / books;
        for (let b = 0; b < books; b++) {
          ctx.fillStyle = spineCols[(b + shelf * 3) % spineCols.length];
          ctx.fillRect(-w * 0.42 + b * bw + 0.6, sy + 1, bw - 1.2, sh - 1.5);
        }
      }
    },
  },
  {
    id: "int_writing_desk",
    name: "Study Writing Desk",
    category: "interiors",
    domain: "interior",
    footprintM: [2.5, 1.5],
    draw: (ctx, s) => {
      const w = s * 0.7;
      const h = s * 0.34;
      const wallH = s * 0.18;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#a47044", "#7c502c", "#50321a", "#1a1008", 1.5);
      // Recessed front drawer pulls
      ctx.fillStyle = "#3c2412";
      ctx.fillRect(-w * 0.44, y0 + h + 3, w * 0.26, wallH - 6);
      ctx.fillRect(w * 0.18, y0 + h + 3, w * 0.26, wallH - 6);
      // Open parchment folio & brass candle
      ctx.fillStyle = "#f2e8d2";
      ctx.strokeStyle = "#5a4a34";
      ctx.lineWidth = 0.8;
      ctx.fillRect(-w * 0.22, y0 + h * 0.18, w * 0.42, h * 0.64);
      ctx.strokeRect(-w * 0.22, y0 + h * 0.18, w * 0.42, h * 0.64);
      ctx.fillStyle = "#ffec9e";
      ctx.beginPath();
      ctx.arc(w * 0.32, y0 + h * 0.32, s * 0.032, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, w * 0.32, y0 + h * 0.32, s * 0.22, "rgba(255, 224, 134, 0.84)", "rgba(255, 138, 40, 0.32)");
    },
  },
  {
    id: "int_throne_dais",
    name: "Royal Throne & Dais",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const b = s * 0.78;
      // Lower marble dais step
      l4Box34(ctx, -b * 0.5, -b * 0.44, b, b * 0.72, s * 0.1, "#dad0bc", "#b6aa94", "#7e7566", "#1e1a14", 2);
      // Upper marble dais step
      l4Box34(ctx, -b * 0.38, -b * 0.38, b * 0.76, b * 0.52, s * 0.08, "#e6decb", "#c4b8a2", "#8c8272", "#1e1a14", 1.5);
      // Royal crimson carpet runner
      ctx.fillStyle = "#942e2a";
      ctx.fillRect(-b * 0.16, -b * 0.32, b * 0.32, b * 0.62);
      ctx.strokeStyle = "#e0bc66";
      ctx.lineWidth = 0.9;
      ctx.strokeRect(-b * 0.13, -b * 0.3, b * 0.26, b * 0.58);
      // High-backed gilded throne
      l4Box34(ctx, -b * 0.18, -b * 0.34, b * 0.36, b * 0.24, s * 0.12, "#e8c468", "#b48a34", "#7a581c", "#201608", 2);
      ctx.fillStyle = "#8a2626";
      ctx.fillRect(-b * 0.12, -b * 0.26, b * 0.24, b * 0.12);
    },
  },
  {
    id: "int_woven_rug",
    name: "Woven Carpet Runner",
    category: "interiors",
    domain: "interior",
    footprintM: [5, 3],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.52;
      l4ContactShadow(ctx, 1.5, 2, w * 0.52, h * 0.52, 0.26);
      // Fringe tassels on both ends
      ctx.strokeStyle = "#d8ccb0";
      ctx.lineWidth = 1.0;
      for (let y = -h * 0.44; y <= h * 0.44; y += Math.max(3, h * 0.12)) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.55, y); ctx.lineTo(-w * 0.49, y);
        ctx.moveTo(w * 0.49, y); ctx.lineTo(w * 0.55, y);
        ctx.stroke();
      }
      // Woven crimson body with subtle directional sheen
      const rg = ctx.createLinearGradient(-w * 0.5, -h * 0.5, w * 0.5, h * 0.5);
      rg.addColorStop(0, "#a43e36");
      rg.addColorStop(1, "#6c2420");
      ctx.fillStyle = rg;
      ctx.strokeStyle = "#2e1412";
      ctx.lineWidth = 1.1;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      // Gold double border & central diamond medallion
      ctx.strokeStyle = "#dfb968";
      ctx.lineWidth = 1.3;
      ctx.strokeRect(-w * 0.42, -h * 0.4, w * 0.84, h * 0.8);
      ctx.fillStyle = "#2c3d54";
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.26);
      ctx.lineTo(w * 0.18, 0);
      ctx.lineTo(0, h * 0.26);
      ctx.lineTo(-w * 0.18, 0);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
    },
  },
  {
    id: "int_stairs_straight",
    name: "Straight Staircase",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 5],
    draw: (ctx, s) => {
      const w = s * 0.56;
      const h = s * 0.82;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, 5, "#cfc3ae", "#a69a86", "#6e6558", "#1e1914", 1);
      // 7 shaded ascending stone treads & risers
      const steps = 7;
      const sh = h / steps;
      for (let i = 0; i < steps; i++) {
        const sy = -h * 0.5 + i * sh;
        const shade = 166 + i * 7;
        ctx.fillStyle = `rgb(${shade}, ${shade - 10}, ${shade - 22})`;
        ctx.fillRect(-w * 0.44, sy, w * 0.88, sh * 0.72);
        ctx.fillStyle = "#5a5248";
        ctx.fillRect(-w * 0.44, sy + sh * 0.72, w * 0.88, sh * 0.28);
      }
      // Side timber balustrades
      ctx.fillStyle = "#6e4828";
      ctx.strokeStyle = "#1c120a";
      ctx.lineWidth = 0.9;
      ctx.fillRect(-w * 0.52, -h * 0.5, w * 0.08, h);
      ctx.strokeRect(-w * 0.52, -h * 0.5, w * 0.08, h);
      ctx.fillRect(w * 0.44, -h * 0.5, w * 0.08, h);
      ctx.strokeRect(w * 0.44, -h * 0.5, w * 0.08, h);
    },
  },
  {
    id: "int_stairs_spiral",
    name: "Spiral Stone Stairs",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4ContactShadow(ctx, 2, 4, r * 1.08, r * 0.92, 0.42);
      // Outer stone stairwell rim
      ctx.fillStyle = "#7a7266";
      ctx.strokeStyle = "#1e1914";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.arc(0, 2, r, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // 10 ascending wedge treads graded from deep shadow to sunlit top
      for (let i = 0; i < 10; i++) {
        const a0 = (i / 10) * Math.PI * 2 - Math.PI * 0.5;
        const a1 = ((i + 1) / 10) * Math.PI * 2 - Math.PI * 0.5;
        const lum = 110 + i * 11;
        ctx.fillStyle = `rgb(${lum}, ${lum - 8}, ${lum - 18})`;
        ctx.strokeStyle = "#2c251d";
        ctx.lineWidth = 0.9;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.arc(0, 0, r * 0.92, a0, a1);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
      }
      // Central stone newel column
      l4Cylinder34(ctx, 0, -2, r * 0.24, s * 0.14, ["#686054", "#c4b8a6", "#888074"], "#dcd2c2", "#b8ae9c", [], "#3c362e", "#1c1814");
    },
  },
  {
    id: "int_stone_pillar",
    name: "Architectural Column",
    category: "interiors",
    domain: "interior",
    footprintM: [1.5, 1.5],
    draw: (ctx, s) => {
      const b = s * 0.52;
      l4Box34(ctx, -b * 0.5, -b * 0.14, b, b * 0.48, s * 0.1, "#c4b8a6", "#9a9080", "#6c6458", "#1c1814", 1.5);
      l4Cylinder34(ctx, 0, -s * 0.1, s * 0.2, s * 0.34, ["#726a5e", "#dcd2c0", "#9c9384"], "#ece4d4", "#c8beac", [0.15, 0.85], "#6c6458", "#1c1814");
    },
  },
  {
    id: "int_alchemy_bench",
    name: "Alchemy Workbench",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 1.5],
    draw: (ctx, s) => {
      const w = s * 0.78;
      const h = s * 0.32;
      const wallH = s * 0.18;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#986c42", "#6e4c2c", "#4a3018", "#1a1008", 1.5);
      // Glowing cyan & magenta alchemy flasks
      l4GlowBloom(ctx, -w * 0.22, y0 + h * 0.42, s * 0.22, "rgba(110, 246, 240, 0.8)", "rgba(42, 188, 194, 0.3)");
      ctx.fillStyle = "#68f0e8";
      ctx.strokeStyle = "#18383c";
      ctx.lineWidth = 0.9;
      ctx.beginPath();
      ctx.arc(-w * 0.22, y0 + h * 0.48, s * 0.052, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, w * 0.18, y0 + h * 0.44, s * 0.2, "rgba(255, 130, 212, 0.78)", "rgba(196, 62, 148, 0.28)");
      ctx.fillStyle = "#ea72c2";
      ctx.strokeStyle = "#3c1830";
      ctx.beginPath();
      ctx.arc(w * 0.18, y0 + h * 0.48, s * 0.048, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Open grimoire in center
      ctx.fillStyle = "#efe4ce";
      ctx.fillRect(-w * 0.08, y0 + h * 0.24, w * 0.16, h * 0.52);
    },
  },
  {
    id: "int_altar_shrine",
    name: "Sanctuary Stone Altar",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 2],
    draw: (ctx, s) => {
      const w = s * 0.78;
      const h = s * 0.32;
      const wallH = s * 0.2;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#e2d8c4", "#bcb29e", "#847c6e", "#1e1a14", 1.5);
      // Crimson & gold draped altar runner over top and front
      ctx.fillStyle = "#98322c";
      ctx.fillRect(-w * 0.16, y0, w * 0.32, h + wallH * 0.85);
      ctx.strokeStyle = "#e2bc64";
      ctx.lineWidth = 1.0;
      ctx.strokeRect(-w * 0.13, y0 + 1, w * 0.26, h + wallH * 0.78);
      // Golden chalice & twin lit altar candles
      ctx.fillStyle = "#edd074";
      ctx.beginPath();
      ctx.arc(0, y0 + h * 0.48, s * 0.042, 0, Math.PI * 2);
      ctx.fill();
      for (const cx of [-w * 0.34, w * 0.34]) {
        ctx.fillStyle = "#fff0b6";
        ctx.beginPath();
        ctx.arc(cx, y0 + h * 0.42, s * 0.028, 0, Math.PI * 2);
        ctx.fill();
        l4GlowBloom(ctx, cx, y0 + h * 0.4, s * 0.18, "rgba(255, 226, 134, 0.84)", "rgba(255, 138, 42, 0.3)");
      }
    },
  },
  {
    id: "int_storage_barrels",
    name: "Cellar Casks & Crates",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 2],
    draw: (ctx, s) => {
      // Slatted supply crate in back-right
      l4Box34(ctx, s * 0.02, -s * 0.26, s * 0.32, s * 0.26, s * 0.18, "#ad7e4c", "#845b32", "#583a1e", "#1c120a", 1);
      ctx.strokeStyle = "#3a2412";
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.moveTo(s * 0.04, -s * 0.24); ctx.lineTo(s * 0.32, -s * 0.02);
      ctx.stroke();
      // Two iron-hooped 3/4 oak barrels
      l4Cylinder34(ctx, -s * 0.18, -s * 0.06, s * 0.14, s * 0.24, ["#4c2e18", "#9e6b3e", "#6c4524"], "#b68252", "#8e5e36", [0.24, 0.76], "#2a2e36", "#180f08");
      l4Cylinder34(ctx, s * 0.02, s * 0.14, s * 0.14, s * 0.24, ["#4c2e18", "#9e6b3e", "#6c4524"], "#b68252", "#8e5e36", [0.24, 0.76], "#2a2e36", "#180f08");
    },
  },
  {
    id: "int_holotable",
    name: "Sci-Fi Tactical Holotable",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.18, ["#2e3946", "#66788a", "#3f4d5c"], "#7b8fa2", "#1c2b38", [0.55], "#1e2832", "#10161e");
      // Glowing cyan holographic projection & concentric rings
      l4GlowBloom(ctx, 0, -s * 0.06, r * 1.45, "rgba(110, 248, 255, 0.85)", "rgba(38, 190, 224, 0.34)");
      ctx.strokeStyle = "#7cf6ff";
      ctx.lineWidth = 1.1;
      for (const f of [0.68, 0.42]) {
        ctx.beginPath();
        ctx.ellipse(0, -s * 0.05, r * f, r * f * 0.44, 0, 0, Math.PI * 2);
        ctx.stroke();
      }
      ctx.fillStyle = "rgba(160, 252, 255, 0.85)";
      ctx.beginPath();
      ctx.arc(0, -s * 0.08, r * 0.14, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "int_command_console",
    name: "Bridge Command Console",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 1.5],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const h = s * 0.28;
      const wallH = s * 0.2;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#6b7d8e", "#465564", "#2e3944", "#10161e", 2);
      l4MetalPanel(ctx, -w * 0.44, y0 + 3, w * 0.88, h - 6, "#2c3c4c", "#18222c", "#52e4f0");
      l4GlowBloom(ctx, 0, y0 + h * 0.45, w * 0.36, "rgba(96, 236, 248, 0.55)", "rgba(38, 168, 200, 0.18)");
      // Amber warning indicator on front panel
      ctx.fillStyle = "#f2b24c";
      ctx.fillRect(w * 0.26, y0 + h + wallH * 0.34, w * 0.12, wallH * 0.22);
    },
  },
  {
    id: "int_cryopod_bay",
    name: "Stasis Cryopod Unit",
    category: "interiors",
    domain: "interior",
    footprintM: [2, 3],
    draw: (ctx, s) => {
      const w = s * 0.48;
      const h = s * 0.68;
      const wallH = s * 0.14;
      const y0 = -h * 0.5 - wallH * 0.3;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#b8c6ce", "#82929c", "#4d5a64", "#141c24", 7);
      // Glowing frosted stasis glass canopy
      const cg = ctx.createLinearGradient(-w * 0.3, y0, w * 0.3, y0 + h);
      cg.addColorStop(0, "#b8fbff");
      cg.addColorStop(0.5, "#56d0e2");
      cg.addColorStop(1, "#247e94");
      ctx.fillStyle = cg;
      ctx.strokeStyle = "#1a3c48";
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.roundRect(-w * 0.32, y0 + h * 0.12, w * 0.64, h * 0.72, 5);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, 0, y0 + h * 0.46, w * 0.8, "rgba(130, 246, 255, 0.65)", "rgba(48, 190, 218, 0.22)");
    },
  },
  {
    id: "int_airlock_bulkhead",
    name: "Pressurized Airlock Door",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 1.5],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.22;
      const wallH = s * 0.22;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#8c9ba4", "#606e78", "#3d4852", "#121820", 2);
      // Yellow hazard chevron band across center
      ctx.fillStyle = "#e6ae3c";
      ctx.fillRect(-w * 0.18, y0, w * 0.36, h + wallH);
      ctx.strokeStyle = "#1c1a14";
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(0, y0); ctx.lineTo(0, y0 + h + wallH);
      ctx.stroke();
      // Green pressure-seal LED
      ctx.fillStyle = "#5ef098";
      ctx.beginPath();
      ctx.arc(w * 0.34, y0 + h + wallH * 0.45, 2.4, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, w * 0.34, y0 + h + wallH * 0.45, s * 0.14, "rgba(110, 255, 168, 0.72)", "rgba(40, 196, 108, 0.22)");
    },
  },
  {
    id: "int_reactor_core",
    name: "Engine Room Reactor",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.26, ["#2d3744", "#6e8092", "#445262"], "#8294a6", "#1a2e3e", [0.3, 0.72], "#b8743c", "#10161e");
      // Blazing cyan plasma containment core
      l4GlowBloom(ctx, 0, -s * 0.09, r * 1.48, "rgba(128, 252, 255, 0.92)", "rgba(42, 198, 232, 0.42)");
      ctx.fillStyle = "#c8ffff";
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.09, r * 0.42, r * 0.18, 0, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "int_med_biobed",
    name: "Med-Bay Scanner Bed",
    category: "interiors",
    domain: "interior",
    footprintM: [2, 3],
    draw: (ctx, s) => {
      const w = s * 0.48;
      const h = s * 0.68;
      const wallH = s * 0.14;
      const y0 = -h * 0.5 - wallH * 0.3;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#f0f4f2", "#ccd6d2", "#8e9ca0", "#1c262c", 4);
      // Padded teal medical mattress
      ctx.fillStyle = "#48b0be";
      ctx.beginPath();
      ctx.roundRect(-w * 0.38, y0 + h * 0.14, w * 0.76, h * 0.72, 3);
      ctx.fill();
      // Overarching holographic diagnostic scanner arch
      l4Box34(ctx, -w * 0.54, y0 + h * 0.36, w * 1.08, h * 0.14, 5, "#dce4e8", "#9eb0b8", "#647680", "#18222a", 2);
      l4GlowBloom(ctx, 0, y0 + h * 0.44, w * 0.72, "rgba(110, 248, 236, 0.68)", "rgba(44, 192, 186, 0.24)");
    },
  },
  {
    id: "int_server_rack",
    name: "Data Server Rack",
    category: "interiors",
    domain: "interior",
    footprintM: [2, 1],
    draw: (ctx, s) => {
      const w = s * 0.62;
      const h = s * 0.24;
      const wallH = s * 0.34;
      const y0 = -h * 0.5 - wallH * 0.42;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#4b5864", "#2e3740", "#1e252c", "#0e1318", 1.5);
      // Front rack blades & glowing emerald/cyan activity LEDs
      for (let i = 0; i < 4; i++) {
        const by = y0 + h + 3 + i * (wallH * 0.22);
        ctx.fillStyle = "#141a20";
        ctx.fillRect(-w * 0.42, by, w * 0.84, wallH * 0.15);
        ctx.fillStyle = i % 2 === 0 ? "#5ef098" : "#58dcf0";
        ctx.fillRect(-w * 0.36, by + 1, 3.2, 2.4);
        ctx.fillStyle = "#58dcf0";
        ctx.fillRect(-w * 0.22, by + 1, 3.2, 2.4);
      }
      l4GlowBloom(ctx, -w * 0.28, y0 + h + wallH * 0.48, s * 0.22, "rgba(104, 244, 188, 0.45)", "rgba(42, 180, 146, 0.14)");
    },
  },
  {
    id: "int_conference_table",
    name: "Modern Conference Table",
    category: "interiors",
    domain: "interior",
    footprintM: [6, 2.5],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const h = s * 0.34;
      const wallH = s * 0.12;
      const y0 = -h * 0.5 - wallH * 0.3;
      // 6 tucked executive chairs
      for (const cx of [-w * 0.3, 0, w * 0.3]) {
        for (const cy of [y0 - s * 0.08, y0 + h + wallH + s * 0.01]) {
          l4Box34(ctx, cx - s * 0.06, cy, s * 0.12, s * 0.07, 3, "#4e5a66", "#343d46", "#222830", "#12161c", 2);
        }
      }
      // Sleek rounded conference table
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#dfd8cc", "#bab2a4", "#7c766c", "#22262c", 8);
      // Brushed-steel central media spine
      l4MetalPanel(ctx, -w * 0.3, y0 + h * 0.36, w * 0.6, h * 0.28, "#7e8a94", "#505a64");
    },
  },
  {
    id: "int_lounge_sofa",
    name: "L-Shaped Lounge Sofa",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const wallH = s * 0.14;
      // Horizontal sectional wing
      l4Box34(ctx, -s * 0.38, -s * 0.36, s * 0.76, s * 0.24, wallH, "#7e92a4", "#586b7c", "#3a4856", "#161e26", 3);
      // Vertical chaise wing
      l4Box34(ctx, -s * 0.38, -s * 0.14, s * 0.26, s * 0.44, wallH, "#7e92a4", "#586b7c", "#3a4856", "#161e26", 3);
      // Raised plush backrest cushions
      l4Box34(ctx, -s * 0.38, -s * 0.4, s * 0.76, s * 0.09, 4, "#92a6b8", "#687c8e", "#465664", "#161e26", 2);
      // Warm ochre accent throw pillows
      ctx.fillStyle = "#d89a4e";
      ctx.strokeStyle = "#3a2814";
      ctx.lineWidth = 0.8;
      ctx.beginPath();
      ctx.roundRect(-s * 0.28, -s * 0.28, s * 0.11, s * 0.11, 2);
      ctx.roundRect(s * 0.18, -s * 0.28, s * 0.11, s * 0.11, 2);
      ctx.fill();
      ctx.stroke();
    },
  },
  {
    id: "int_lab_counter",
    name: "Cleanroom Lab Bench",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 1.5],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const h = s * 0.28;
      const wallH = s * 0.2;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#e6ecea", "#c0cac8", "#7e8a8e", "#1c2428", 1.5);
      // Recessed stainless sink basin
      ctx.fillStyle = "#5e6e74";
      ctx.strokeStyle = "#222c30";
      ctx.lineWidth = 0.9;
      ctx.fillRect(-w * 0.4, y0 + h * 0.22, w * 0.24, h * 0.56);
      ctx.strokeRect(-w * 0.4, y0 + h * 0.22, w * 0.24, h * 0.56);
      // Glowing sample vials & cabinet doors
      ctx.fillStyle = "#52dce0";
      ctx.fillRect(w * 0.16, y0 + h * 0.3, w * 0.2, h * 0.32);
      l4GlowBloom(ctx, w * 0.26, y0 + h * 0.46, s * 0.16, "rgba(104, 244, 248, 0.55)", "rgba(42, 180, 196, 0.18)");
    },
  },
  {
    id: "int_kitchen_stove",
    name: "Kitchen Range & Counter",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 1.5],
    draw: (ctx, s) => {
      const w = s * 0.72;
      const h = s * 0.32;
      const wallH = s * 0.22;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#ccd2d6", "#9ca4aa", "#687078", "#1c2024", 1.5);
      // Recessed oven door on front face
      ctx.fillStyle = "#262c32";
      ctx.fillRect(-w * 0.36, y0 + h + 4, w * 0.72, wallH - 7);
      // 4 dark cast-iron burners (one lit with warm glow)
      for (const [bx, by, lit] of [
        [-w * 0.24, y0 + h * 0.32, false],
        [w * 0.24, y0 + h * 0.32, true],
        [-w * 0.24, y0 + h * 0.72, false],
        [w * 0.24, y0 + h * 0.72, false],
      ] as const) {
        ctx.fillStyle = "#22262a";
        ctx.beginPath();
        ctx.arc(bx, by, h * 0.16, 0, Math.PI * 2);
        ctx.fill();
        if (lit) {
          l4GlowBloom(ctx, bx, by, h * 0.6, "rgba(255, 196, 98, 0.8)", "rgba(255, 108, 36, 0.3)");
        }
      }
    },
  },
  {
    id: "int_generator_unit",
    name: "Backup Diesel Generator",
    category: "interiors",
    domain: "interior",
    footprintM: [3, 2],
    draw: (ctx, s) => {
      const w = s * 0.7;
      const h = s * 0.36;
      const wallH = s * 0.22;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#d4a044", "#a47426", "#6c4c18", "#1e160c", 2);
      // Louvered intake vents on front face
      ctx.strokeStyle = "#221a10";
      ctx.lineWidth = 1.2;
      for (let i = 0; i < 3; i++) {
        const vy = y0 + h + 4 + i * (wallH * 0.24);
        ctx.beginPath();
        ctx.moveTo(-w * 0.38, vy); ctx.lineTo(w * 0.14, vy);
        ctx.stroke();
      }
      // Cylindrical exhaust muffler on top-right
      l4Cylinder34(ctx, w * 0.28, y0 + h * 0.34, s * 0.08, s * 0.16, ["#2c3036", "#6e7680", "#464c54"], "#848c96", "#22262a", [], "#1c2024", "#121518");
    },
  },
  {
    id: "int_sandbag_cover",
    name: "Sandbag Barricade",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 1.5],
    draw: (ctx, s) => {
      l4ContactShadow(ctx, 2, s * 0.14, s * 0.44, s * 0.18, 0.42);
      // Double stacked courses of 3/4 plump burlap sandbags
      for (let row = 0; row < 2; row++) {
        const count = row === 0 ? 5 : 4;
        const ry = row === 0 ? s * 0.06 : -s * 0.06;
        for (let i = 0; i < count; i++) {
          const bx = (i - (count - 1) * 0.5) * s * 0.16;
          const bg = ctx.createLinearGradient(bx, ry - s * 0.08, bx, ry + s * 0.08);
          bg.addColorStop(0, "#d4be96");
          bg.addColorStop(1, "#8c7654");
          ctx.fillStyle = bg;
          ctx.strokeStyle = "#2a2218";
          ctx.lineWidth = 1.05;
          ctx.beginPath();
          ctx.ellipse(bx, ry, s * 0.095, s * 0.068, 0, 0, Math.PI * 2);
          ctx.fill();
          ctx.stroke();
        }
      }
    },
  },
  {
    id: "int_wood_door",
    name: "Swing Door Symbol",
    category: "interiors",
    domain: "interior",
    footprintM: [1.5, 1.5],
    draw: (ctx, s) => {
      const r = s * 0.42;
      // 3/4 oak door leaf swung open
      l4Box34(ctx, -r * 0.56, -r * 0.54, s * 0.09, r, 4, "#9e6b40", "#764c2a", "#4a2e18", "#1c120a", 1);
      // Brass doorknob
      ctx.fillStyle = "#e8c464";
      ctx.beginPath();
      ctx.arc(-r * 0.46, -r * 0.36, 2.2, 0, Math.PI * 2);
      ctx.fill();
      // Architectural swing arc
      ctx.strokeStyle = "rgba(86, 66, 46, 0.72)";
      ctx.lineWidth = 1.1;
      ctx.setLineDash([3, 3]);
      ctx.beginPath();
      ctx.arc(-r * 0.52, r * 0.48, r, -Math.PI * 0.5, 0);
      ctx.stroke();
      ctx.setLineDash([]);
    },
  },
  {
    id: "int_spiral_stair",
    name: "Spiral Stone Staircase",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.42;
      l4ContactShadow(ctx, 2, 4, r * 1.08, r * 0.94, 0.44);
      // Grand stepped masonry outer ring
      ctx.fillStyle = "#6c6458";
      ctx.strokeStyle = "#1c1712";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.arc(0, 2, r, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // 12 wedge treads with crisp riser shading
      for (let i = 0; i < 12; i++) {
        const a0 = (i / 12) * Math.PI * 2 - Math.PI * 0.5;
        const a1 = ((i + 1) / 12) * Math.PI * 2 - Math.PI * 0.5;
        const lum = 104 + i * 10;
        ctx.fillStyle = `rgb(${lum}, ${lum - 8}, ${lum - 18})`;
        ctx.strokeStyle = "#262018";
        ctx.lineWidth = 0.85;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.arc(0, 0, r * 0.92, a0, a1);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
      }
      l4Cylinder34(ctx, 0, -2, r * 0.22, s * 0.16, ["#645c50", "#cabfa9", "#8c8376"], "#e2d8c6", "#b8ae9c", [], "#3c362e", "#1c1814");
    },
  },
  {
    id: "int_scribing_desk",
    name: "Cartographer's Desk",
    category: "interiors",
    domain: "interior",
    footprintM: [3.2, 1.4],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.34;
      const wallH = s * 0.18;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#98683e", "#704a2a", "#482e18", "#1a1008", 1.5);
      // Unrolled parchment map scroll
      ctx.fillStyle = "#f0e2c4";
      ctx.strokeStyle = "#624e34";
      ctx.lineWidth = 0.85;
      ctx.fillRect(-w * 0.34, y0 + h * 0.16, w * 0.52, h * 0.68);
      ctx.strokeRect(-w * 0.34, y0 + h * 0.16, w * 0.52, h * 0.68);
      // Ink pots & warm brass desk lamp
      for (const [dx, col] of [[w * 0.24, "#5ad0c8"], [w * 0.34, "#d86442"]] as const) {
        ctx.fillStyle = col;
        ctx.beginPath();
        ctx.arc(dx, y0 + h * 0.64, s * 0.032, 0, Math.PI * 2);
        ctx.fill();
      }
      ctx.fillStyle = "#ffe896";
      ctx.beginPath();
      ctx.arc(w * 0.3, y0 + h * 0.28, s * 0.038, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, w * 0.3, y0 + h * 0.28, s * 0.24, "rgba(255, 224, 134, 0.82)", "rgba(255, 140, 42, 0.32)");
    },
  },
  {
    id: "int_war_table",
    name: "Tactical War Table",
    category: "interiors",
    domain: "interior",
    footprintM: [4.5, 4.5],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const h = s * 0.62;
      const wallH = s * 0.16;
      const y0 = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#8e6038", "#664224", "#422a16", "#1a1008", 2);
      // Recessed parchment relief map
      ctx.fillStyle = "#dcd0b2";
      ctx.strokeStyle = "#3a2e20";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-w * 0.42, y0 + h * 0.12, w * 0.84, h * 0.76);
      ctx.strokeRect(-w * 0.42, y0 + h * 0.12, w * 0.84, h * 0.76);
      // Tactical painted faction tokens
      for (const [tx, ty, col] of [
        [-w * 0.2, y0 + h * 0.4, "#b83832"],
        [-w * 0.08, y0 + h * 0.58, "#b83832"],
        [w * 0.18, y0 + h * 0.38, "#38649c"],
        [w * 0.24, y0 + h * 0.62, "#d8a846"],
      ] as const) {
        ctx.fillStyle = col;
        ctx.strokeStyle = "#1c1610";
        ctx.lineWidth = 0.8;
        ctx.beginPath();
        ctx.arc(tx, ty, s * 0.038, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      l4GlowBloom(ctx, -w * 0.36, y0 + h * 0.2, s * 0.2, "rgba(255, 224, 134, 0.76)", "rgba(255, 138, 40, 0.28)");
    },
  },
  {
    id: "int_weapon_rack",
    name: "Armory Weapon Rack",
    category: "interiors",
    domain: "interior",
    footprintM: [2.8, 0.9],
    draw: (ctx, s) => {
      const w = s * 0.8;
      const h = s * 0.18;
      const wallH = s * 0.26;
      const y0 = -h * 0.5 - wallH * 0.3;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#865a34", "#603e22", "#3e2614", "#1a1008", 1.5);
      // Gleaming steel swords & polearms racked upright
      for (let i = 0; i < 5; i++) {
        const x = -w * 0.36 + i * (w * 0.18);
        ctx.strokeStyle = "#dce4ec";
        ctx.lineWidth = 1.8;
        ctx.beginPath();
        ctx.moveTo(x, y0 - s * 0.12);
        ctx.lineTo(x, y0 + h + wallH * 0.78);
        ctx.stroke();
        // Crossguard
        ctx.strokeStyle = "#d4ad58";
        ctx.lineWidth = 1.4;
        ctx.beginPath();
        ctx.moveTo(x - 3.5, y0 + h * 0.7);
        ctx.lineTo(x + 3.5, y0 + h * 0.7);
        ctx.stroke();
      }
    },
  },
  {
    id: "int_grand_harp",
    name: "Concert Harp & Stage",
    category: "interiors",
    domain: "interior",
    footprintM: [3.5, 2.5],
    draw: (ctx, s) => {
      const r = s * 0.38;
      // 3/4 oval polished hardwood dais
      l4ContactShadow(ctx, 2, 5, r * 1.15, r * 0.78, 0.42);
      ctx.fillStyle = "#5a381e";
      ctx.strokeStyle = "#1c1108";
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.ellipse(0, 4, r * 1.08, r * 0.72, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      const sg = ctx.createLinearGradient(-r, -r * 0.6, r, r * 0.6);
      sg.addColorStop(0, "#a87042");
      sg.addColorStop(1, "#744826");
      ctx.fillStyle = sg;
      ctx.beginPath();
      ctx.ellipse(0, 0, r * 1.05, r * 0.68, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Sculpted gilded concert harp silhouette + strings
      ctx.fillStyle = "#e8c264";
      ctx.strokeStyle = "#2c1e0c";
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.moveTo(-r * 0.24, r * 0.26);
      ctx.lineTo(-r * 0.24, -r * 0.48);
      ctx.quadraticCurveTo(r * 0.14, -r * 0.34, r * 0.26, r * 0.26);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.strokeStyle = "#fff6d0";
      ctx.lineWidth = 0.7;
      for (const sx of [-r * 0.12, 0, r * 0.1]) {
        ctx.beginPath();
        ctx.moveTo(sx, -r * 0.28);
        ctx.lineTo(sx, r * 0.22);
        ctx.stroke();
      }
    },
  },
  {
    id: "int_hearth_rug",
    name: "Woven Hearth Tapestry Rug",
    category: "interiors",
    domain: "interior",
    footprintM: [5, 3.2],
    draw: (ctx, s) => {
      const w = s * 0.86;
      const h = s * 0.56;
      l4ContactShadow(ctx, 1.5, 2, w * 0.52, h * 0.52, 0.28);
      // Braided end fringes
      ctx.strokeStyle = "#dfd2b4";
      ctx.lineWidth = 1.0;
      for (let y = -h * 0.44; y <= h * 0.44; y += Math.max(3, h * 0.12)) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.55, y); ctx.lineTo(-w * 0.49, y);
        ctx.moveTo(w * 0.49, y); ctx.lineTo(w * 0.55, y);
        ctx.stroke();
      }
      const rg = ctx.createLinearGradient(-w * 0.5, -h * 0.5, w * 0.5, h * 0.5);
      rg.addColorStop(0, "#9e3c32");
      rg.addColorStop(1, "#64201c");
      ctx.fillStyle = rg;
      ctx.strokeStyle = "#2a1410";
      ctx.lineWidth = 1.2;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      // Layered ochre-gold & indigo tapestry border
      ctx.strokeStyle = "#dfb664";
      ctx.lineWidth = 1.4;
      ctx.strokeRect(-w * 0.41, -h * 0.39, w * 0.82, h * 0.78);
      ctx.fillStyle = "#26364c";
      ctx.fillRect(-w * 0.24, -h * 0.22, w * 0.48, h * 0.44);
      ctx.strokeRect(-w * 0.24, -h * 0.22, w * 0.48, h * 0.44);
    },
  },
  // --- 4 Brand-New Level 4 Interior Assets ---
  {
    id: "int_cast_iron_stove",
    name: "Cast-Iron Wood Stove",
    category: "interiors",
    domain: "interior",
    footprintM: [2, 2],
    draw: (ctx, s) => {
      const w = s * 0.52;
      const h = s * 0.38;
      const wallH = s * 0.28;
      const y0 = -h * 0.5 - wallH * 0.3;
      // 3/4 matte-charcoal cast-iron stove body
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#4c5258", "#2e3338", "#1f2328", "#0e1012", 2);
      // Circular cast-iron burner plates on top
      ctx.strokeStyle = "#16191c";
      ctx.lineWidth = 1.1;
      for (const bx of [-w * 0.22, w * 0.22]) {
        ctx.fillStyle = "#363b40";
        ctx.beginPath();
        ctx.ellipse(bx, y0 + h * 0.54, w * 0.16, h * 0.24, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      // Glowing ember-orange slatted firebox door on front face
      const fx = -w * 0.28;
      const fw = w * 0.56;
      const fy = y0 + h + wallH * 0.24;
      const fh = wallH * 0.52;
      ctx.fillStyle = "#e86420";
      ctx.fillRect(fx, fy, fw, fh);
      ctx.fillStyle = "#ffe488";
      ctx.fillRect(fx + fw * 0.18, fy + fh * 0.22, fw * 0.64, fh * 0.56);
      // Cast-iron firebox grate bars
      ctx.strokeStyle = "#1a1d20";
      ctx.lineWidth = 1.0;
      ctx.strokeRect(fx, fy, fw, fh);
      for (let i = 1; i <= 3; i++) {
        ctx.beginPath();
        ctx.moveTo(fx + (i / 4) * fw, fy);
        ctx.lineTo(fx + (i / 4) * fw, fy + fh);
        ctx.stroke();
      }
      l4GlowBloom(ctx, 0, fy + fh * 0.5, w * 0.72, "rgba(255, 220, 128, 0.88)", "rgba(255, 122, 32, 0.42)");
      // Vertical cylindrical cast-iron stovepipe rising from rear
      l4Cylinder34(ctx, 0, y0 - s * 0.06, w * 0.16, s * 0.24, ["#1c2024", "#50575e", "#2d3238"], "#5e666e", "#181b1e", [0.45], "#16191c", "#0c0e10");
    },
  },
  {
    id: "int_wine_rack",
    name: "Stocked Wine Rack",
    category: "interiors",
    domain: "interior",
    footprintM: [2.8, 1.2],
    draw: (ctx, s) => {
      const w = s * 0.78;
      const h = s * 0.24;
      const wallH = s * 0.34;
      const y0 = -h * 0.5 - wallH * 0.42;
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, "#865432", "#5e381e", "#3c2212", "#180d07", 1.5);
      // Cubby grid on front face packed with bottle bottoms & corks
      const cols = 6;
      const rows = 2;
      const cw = (w * 0.86) / cols;
      const rh = (wallH * 0.76) / rows;
      for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
          const cx = -w * 0.43 + (c + 0.5) * cw;
          const cy = y0 + h + 4 + (r + 0.5) * rh;
          ctx.fillStyle = (r + c) % 3 === 0 ? "#6e1c28" : "#224a34";
          ctx.strokeStyle = "#180e08";
          ctx.lineWidth = 0.7;
          ctx.beginPath();
          ctx.arc(cx, cy, Math.min(cw, rh) * 0.36, 0, Math.PI * 2);
          ctx.fill();
          ctx.stroke();
          ctx.fillStyle = "#d8b482";
          ctx.beginPath();
          ctx.arc(cx, cy, Math.min(cw, rh) * 0.14, 0, Math.PI * 2);
          ctx.fill();
        }
      }
      // Small vintage oak wine cask resting on top
      l4Cylinder34(ctx, w * 0.24, y0 + h * 0.35, s * 0.08, s * 0.12, ["#4c2e18", "#9e6b3e", "#6c4524"], "#b68252", "#8e5e36", [0.35, 0.75], "#2a2e36", "#180f08");
    },
  },
  {
    id: "int_grain_sacks",
    name: "Burlap Grain Sacks",
    category: "interiors",
    domain: "interior",
    footprintM: [2.5, 2],
    draw: (ctx, s) => {
      l4ContactShadow(ctx, 2, s * 0.18, s * 0.4, s * 0.24, 0.42);
      const sacks: ReadonlyArray<readonly [number, number, number, number, boolean]> = [
        [-s * 0.16, -s * 0.08, s * 0.15, s * 0.18, false],
        [s * 0.14, -s * 0.06, s * 0.14, s * 0.17, false],
        [-s * 0.04, s * 0.1, s * 0.16, s * 0.19, false],
        [s * 0.2, s * 0.12, s * 0.13, s * 0.15, true],
      ];
      for (const [cx, cy, rx, ry, open] of sacks) {
        const sg = ctx.createRadialGradient(cx - rx * 0.28, cy - ry * 0.28, 1, cx, cy, ry * 1.15);
        sg.addColorStop(0, "#dec89c");
        sg.addColorStop(0.65, "#b4986c");
        sg.addColorStop(1, "#725c3e");
        ctx.fillStyle = sg;
        ctx.strokeStyle = "#2a2014";
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        if (open) {
          // Open sack mouth showing golden wheat grain
          ctx.fillStyle = "#e8c25c";
          ctx.strokeStyle = "#5a441c";
          ctx.lineWidth = 0.8;
          ctx.beginPath();
          ctx.ellipse(cx, cy - ry * 0.36, rx * 0.62, ry * 0.36, 0, 0, Math.PI * 2);
          ctx.fill();
          ctx.stroke();
        } else {
          // Twine-cinched top tie
          ctx.strokeStyle = "#5a3c20";
          ctx.lineWidth = 1.3;
          ctx.beginPath();
          ctx.moveTo(cx - rx * 0.35, cy - ry * 0.56);
          ctx.lineTo(cx + rx * 0.35, cy - ry * 0.56);
          ctx.stroke();
        }
      }
    },
  },
  {
    id: "int_wardrobe_cabinet",
    name: "Carved Oak Wardrobe",
    category: "interiors",
    domain: "interior",
    footprintM: [2.6, 1.4],
    draw: (ctx, s) => {
      const w = s * 0.74;
      const h = s * 0.22;
      const wallH = s * 0.4;
      const y0 = -h * 0.5 - wallH * 0.44;
      // Stepped cornice molding crown
      l4Box34(ctx, -w * 0.53, y0 - 2, w * 1.06, h + 2, 4, "#a67244", "#7c502c", "#52321a", "#180f08", 1.5);
      // Tall carved oak cabinet body
      l4Box34(ctx, -w * 0.5, y0 + 2, w, h, wallH, "#96643a", "#6e4626", "#4c2e18", "#180f08", 1.5);
      // Double recessed front doors with vertical seam & brass ring pulls
      const dy = y0 + h + 6;
      const dh = wallH - 10;
      ctx.fillStyle = "#3a2210";
      ctx.strokeStyle = "#22140a";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-w * 0.42, dy, w * 0.38, dh);
      ctx.strokeRect(-w * 0.42, dy, w * 0.38, dh);
      ctx.fillRect(w * 0.04, dy, w * 0.38, dh);
      ctx.strokeRect(w * 0.04, dy, w * 0.38, dh);
      // Brass ring handles
      ctx.fillStyle = "#e4be62";
      for (const hx of [-w * 0.09, w * 0.09]) {
        ctx.beginPath();
        ctx.arc(hx, dy + dh * 0.5, 2.1, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
];
