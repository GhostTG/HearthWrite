import { type Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4BroadleafTree,
  l4ContactShadow,
  l4CrystalCluster,
  l4Cylinder34,
  l4GlowBloom,
  l4PineTree,
  l4RockCluster,
  l4StoneBridge34,
  l4TimberBridge34,
} from "./level4Primitives";

/* ============================================================================
   Tier 3 Nature & Terrain — Level 4 Pure-Code 3/4 Procedural Library (40 Assets)
============================================================================ */

export const TIER3_NATURE_ASSETS: readonly Tier3AssetSpec[] = [
  {
    id: "nat_oak_tree",
    name: "Broadleaf Oak",
    category: "nature",
    domain: "vegetation",
    footprintM: [9, 9],
    draw: (ctx, s, rng) => {
      l4BroadleafTree(ctx, 0, -s * 0.04, s * 0.42, "oak", rng, true);
    },
  },
  {
    id: "nat_pine_conifer",
    name: "Spruce Conifer",
    category: "nature",
    domain: "vegetation",
    footprintM: [7, 7],
    draw: (ctx, s, rng) => {
      l4PineTree(ctx, 0, 0, s * 0.44, false, rng);
    },
  },
  {
    id: "nat_autumn_maple",
    name: "Autumn Maple",
    category: "nature",
    domain: "vegetation",
    footprintM: [9, 9],
    draw: (ctx, s, rng) => {
      l4BroadleafTree(ctx, 0, -s * 0.04, s * 0.42, "autumn", rng, true);
    },
  },
  {
    id: "nat_birch_grove",
    name: "Silver Birch",
    category: "nature",
    domain: "vegetation",
    footprintM: [7, 7],
    draw: (ctx, s, rng) => {
      const r = s * 0.36;
      l4ContactShadow(ctx, r * 0.22, r * 0.46, r * 1.05, r * 0.72, 0.34);
      // Twin slender white-barked birch trunks with dark lenticels
      for (const [tx, ty, tw, th] of [
        [-r * 0.24, r * 0.14, r * 0.14, r * 0.76],
        [r * 0.18, r * 0.18, r * 0.12, r * 0.7],
      ]) {
        const tg = ctx.createLinearGradient(tx - tw, 0, tx + tw, 0);
        tg.addColorStop(0, "#f2eee6");
        tg.addColorStop(0.65, "#d8d0c4");
        tg.addColorStop(1, "#9a9286");
        ctx.fillStyle = tg;
        ctx.strokeStyle = "#26221c";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.roundRect(tx - tw * 0.5, ty, tw, th, 2);
        ctx.fill();
        ctx.stroke();
        ctx.strokeStyle = "#3a342e";
        ctx.lineWidth = 0.8;
        for (let k = 0; k < 4; k++) {
          const ly = ty + th * (0.2 + k * 0.2);
          ctx.beginPath();
          ctx.moveTo(tx - tw * 0.32, ly);
          ctx.lineTo(tx + tw * 0.26, ly + 0.6);
          ctx.stroke();
        }
      }
      l4BroadleafTree(ctx, -r * 0.22, -r * 0.16, r * 0.78, "birch", rng, false);
      l4BroadleafTree(ctx, r * 0.24, -r * 0.08, r * 0.66, "birch", rng, false);
    },
  },
  {
    id: "nat_weeping_willow",
    name: "Weeping Willow",
    category: "nature",
    domain: "vegetation",
    footprintM: [10, 10],
    draw: (ctx, s, rng) => {
      const r = s * 0.42;
      l4BroadleafTree(ctx, 0, -s * 0.05, r, "willow", rng, true);
      // Graceful hanging willow curtains over canopy rim
      ctx.save();
      ctx.lineCap = "round";
      for (let i = 0; i < 16; i++) {
        const a = (i / 16) * Math.PI * 2 + 0.15;
        const sx = Math.cos(a) * r * 0.56;
        const sy = -s * 0.05 + Math.sin(a) * r * 0.44;
        const ex = Math.cos(a) * r * 0.94;
        const ey = sy + r * (0.42 + (i % 3) * 0.08);
        ctx.strokeStyle = i % 2 === 0 ? "rgba(130, 168, 120, 0.72)" : "rgba(44, 72, 46, 0.65)";
        ctx.lineWidth = Math.max(1.0, s * 0.022);
        ctx.beginPath();
        ctx.moveTo(sx, sy);
        ctx.quadraticCurveTo(ex, sy + r * 0.18, ex * 0.96, ey);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "nat_snow_pine",
    name: "Snow-Laden Pine",
    category: "nature",
    domain: "vegetation",
    footprintM: [7, 7],
    draw: (ctx, s, rng) => {
      l4PineTree(ctx, 0, 0, s * 0.44, true, rng);
    },
  },
  {
    id: "nat_palm_fronds",
    name: "Coastal Palm",
    category: "nature",
    domain: "vegetation",
    footprintM: [7, 7],
    draw: (ctx, s) => {
      const r = s * 0.44;
      l4ContactShadow(ctx, r * 0.24, r * 0.44, r * 0.92, r * 0.54, 0.36);
      // Curved ringed 3/4 palm trunk
      ctx.strokeStyle = "#22160c";
      ctx.lineWidth = Math.max(4.5, r * 0.22);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(-r * 0.14, r * 0.74);
      ctx.quadraticCurveTo(-r * 0.22, r * 0.22, 0, -r * 0.18);
      ctx.stroke();
      ctx.strokeStyle = "#8a6642";
      ctx.lineWidth = Math.max(3.0, r * 0.15);
      ctx.beginPath();
      ctx.moveTo(-r * 0.14, r * 0.74);
      ctx.quadraticCurveTo(-r * 0.22, r * 0.22, 0, -r * 0.18);
      ctx.stroke();
      // 7 arched pinnate fronds with light/dark shading
      const cy = -r * 0.18;
      for (let i = 0; i < 7; i++) {
        const ang = (i / 7) * Math.PI * 2 + 0.18;
        const sun = -Math.cos(ang) * 0.6 - Math.sin(ang) * 0.5;
        ctx.save();
        ctx.translate(0, cy);
        ctx.rotate(ang);
        ctx.fillStyle = sun > 0.1 ? "#7ea84c" : sun > -0.3 ? "#588036" : "#385722";
        ctx.strokeStyle = "#1a2812";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.quadraticCurveTo(r * 0.52, -r * 0.24, r * 0.94, r * 0.06);
        ctx.quadraticCurveTo(r * 0.48, r * 0.16, 0, 0);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
        // Central frond rib highlight
        ctx.strokeStyle = "rgba(218, 240, 150, 0.45)";
        ctx.lineWidth = 0.85;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.quadraticCurveTo(r * 0.46, -r * 0.06, r * 0.84, r * 0.04);
        ctx.stroke();
        ctx.restore();
      }
      // Coconut cluster at crown
      for (const [cx, py] of [[-r * 0.08, cy + r * 0.07], [r * 0.08, cy + r * 0.07], [0, cy + r * 0.13]]) {
        ctx.fillStyle = "#5c3b20";
        ctx.strokeStyle = "#1c1108";
        ctx.lineWidth = 0.9;
        ctx.beginPath();
        ctx.arc(cx, py, r * 0.08, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_cypress_spire",
    name: "Mediterranean Cypress",
    category: "nature",
    domain: "vegetation",
    footprintM: [5, 5],
    draw: (ctx, s, rng) => {
      const r = s * 0.44;
      l4ContactShadow(ctx, r * 0.26, r * 0.56, r * 0.62, r * 0.34, 0.4);
      // Trunk base
      ctx.fillStyle = "#48301e";
      ctx.strokeStyle = "#180f08";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-r * 0.08, r * 0.32, r * 0.16, r * 0.36);
      ctx.strokeRect(-r * 0.08, r * 0.32, r * 0.16, r * 0.36);
      // Tall columnar 3/4 spire silhouette
      const g = ctx.createLinearGradient(-r * 0.34, -r * 0.72, r * 0.34, r * 0.42);
      g.addColorStop(0, "#5e875c");
      g.addColorStop(0.5, "#33553a");
      g.addColorStop(1, "#182e20");
      ctx.fillStyle = g;
      ctx.strokeStyle = "#122016";
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.moveTo(0, -r * 0.88);
      ctx.bezierCurveTo(r * 0.32, -r * 0.44, r * 0.38, r * 0.16, r * 0.22, r * 0.44);
      ctx.quadraticCurveTo(0, r * 0.54, -r * 0.22, r * 0.44);
      ctx.bezierCurveTo(-r * 0.38, r * 0.16, -r * 0.32, -r * 0.44, 0, -r * 0.88);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Vertical feathered foliage tufts
      for (let i = 0; i < 12; i++) {
        const ty = -r * 0.6 + (i / 12) * r * 0.96;
        const tx = (rng() - 0.5) * r * 0.32;
        const lit = tx < 0;
        ctx.fillStyle = lit ? "rgba(116, 158, 102, 0.55)" : "rgba(18, 36, 24, 0.55)";
        ctx.beginPath();
        ctx.ellipse(tx, ty, r * 0.11, r * 0.18, 0, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_dead_snag",
    name: "Dead Timber Snag",
    category: "nature",
    domain: "vegetation",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      const r = s * 0.42;
      l4ContactShadow(ctx, r * 0.22, r * 0.48, r * 0.86, r * 0.44, 0.38);
      // Gnarled 3/4 weathered trunk
      const tg = ctx.createLinearGradient(-r * 0.22, 0, r * 0.22, 0);
      tg.addColorStop(0, "#94806c");
      tg.addColorStop(0.55, "#665546");
      tg.addColorStop(1, "#382d24");
      ctx.fillStyle = tg;
      ctx.strokeStyle = "#1c140e";
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.moveTo(-r * 0.26, r * 0.62);
      ctx.quadraticCurveTo(-r * 0.14, r * 0.15, -r * 0.12, -r * 0.22);
      ctx.lineTo(r * 0.1, -r * 0.26);
      ctx.quadraticCurveTo(r * 0.14, r * 0.18, r * 0.26, r * 0.62);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Forked skeletal branches
      const branches: ReadonlyArray<readonly [number, number, number, number, number]> = [
        [-r * 0.08, -r * 0.18, -r * 0.62, -r * 0.68, 2.8],
        [-r * 0.36, -r * 0.44, -r * 0.72, -r * 0.24, 1.7],
        [r * 0.06, -r * 0.22, r * 0.56, -r * 0.74, 2.6],
        [r * 0.3, -r * 0.48, r * 0.68, -r * 0.32, 1.6],
        [0, -r * 0.22, r * 0.08, -r * 0.82, 2.0],
      ];
      ctx.lineCap = "round";
      for (const [x1, y1, x2, y2, w] of branches) {
        ctx.strokeStyle = "#1e1610";
        ctx.lineWidth = w + 1.8;
        ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
        ctx.strokeStyle = "#8a7662";
        ctx.lineWidth = w;
        ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
      }
      // Dark hollow knot
      ctx.fillStyle = "#18100a";
      ctx.beginPath();
      ctx.ellipse(-r * 0.02, r * 0.16, r * 0.07, r * 0.12, 0.1, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_hedgerow_strip",
    name: "Trimmed Hedgerow",
    category: "nature",
    domain: "vegetation",
    footprintM: [12, 3],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.22;
      const wallH = s * 0.14;
      l4Box34(ctx, -w * 0.5, -h * 0.5 - wallH * 0.3, w, h, wallH, "#5c843c", "#355524", "#233a18", "#162410", 5);
      // Organic leafy tufts packed along top & upper lip
      const cols = ["#2b481d", "#3f6529", "#5c843c", "#7ba450"];
      for (let i = 0; i < 16; i++) {
        const lx = -w * 0.44 + (i / 15) * w * 0.88 + (rng() - 0.5) * 3;
        const ly = -h * 0.1 - wallH * 0.3 + (rng() - 0.5) * h * 0.6;
        const lr = h * (0.28 + rng() * 0.18);
        ctx.fillStyle = cols[Math.min(cols.length - 1, Math.floor((1 - (ly + h * 0.5) / h) * 3.2))];
        ctx.beginPath();
        ctx.arc(lx, ly, lr, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_berry_thicket",
    name: "Berry Bush Thicket",
    category: "nature",
    domain: "vegetation",
    footprintM: [5, 5],
    draw: (ctx, s, rng) => {
      const r = s * 0.36;
      l4BroadleafTree(ctx, 0, 0, r, "oak", rng, false);
      // Glossy ruby berries with tiny specular dots
      for (let i = 0; i < 11; i++) {
        const a = rng() * Math.PI * 2;
        const d = r * (0.18 + rng() * 0.56);
        const bx = Math.cos(a) * d;
        const by = Math.sin(a) * d * 0.88;
        const br = Math.max(1.6, s * 0.036);
        ctx.fillStyle = "#b82832";
        ctx.strokeStyle = "#3a0e12";
        ctx.lineWidth = 0.6;
        ctx.beginPath();
        ctx.arc(bx, by, br, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#ff9ea6";
        ctx.beginPath();
        ctx.arc(bx - br * 0.3, by - br * 0.3, br * 0.32, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_fern_cluster",
    name: "Woodland Ferns",
    category: "nature",
    domain: "vegetation",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.4;
      l4ContactShadow(ctx, r * 0.08, r * 0.16, r * 0.86, r * 0.66, 0.34);
      // Two radial layers of 3/4 arched fern fronds
      for (let layer = 0; layer < 2; layer++) {
        const count = layer === 0 ? 7 : 5;
        const len = layer === 0 ? r * 0.96 : r * 0.68;
        for (let i = 0; i < count; i++) {
          const ang = (i / count) * Math.PI * 2 + layer * 0.45;
          ctx.save();
          ctx.rotate(ang);
          ctx.fillStyle = layer === 0 ? (i % 2 === 0 ? "#467032" : "#345724") : "#74a44e";
          ctx.strokeStyle = "#192b12";
          ctx.lineWidth = 0.85;
          ctx.beginPath();
          ctx.moveTo(0, 0);
          ctx.quadraticCurveTo(len * 0.45, -len * 0.24, len, 0);
          ctx.quadraticCurveTo(len * 0.45, len * 0.24, 0, 0);
          ctx.closePath();
          ctx.fill();
          ctx.stroke();
          ctx.strokeStyle = "rgba(204, 234, 148, 0.5)";
          ctx.lineWidth = 0.7;
          ctx.beginPath();
          ctx.moveTo(0, 0);
          ctx.lineTo(len * 0.88, 0);
          ctx.stroke();
          ctx.restore();
        }
      }
      ctx.fillStyle = "#243b1a";
      ctx.beginPath();
      ctx.arc(0, 0, r * 0.11, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_cactus_cluster",
    name: "Desert Saguaro Cluster",
    category: "nature",
    domain: "vegetation",
    footprintM: [5, 5],
    draw: (ctx, s) => {
      const r = s * 0.14;
      l4ContactShadow(ctx, r * 0.4, r * 2.1, r * 2.4, r * 0.9, 0.4);
      // Left & right arms
      l4Cylinder34(ctx, -r * 1.45, r * 0.15, r * 0.64, r * 2.0, ["#2e4e2a", "#5c8c4e", "#3c6634"], "#7eb06a", "#5c8c4e", [], "#22381e", "#162614");
      l4Cylinder34(ctx, r * 1.38, r * 0.35, r * 0.58, r * 1.65, ["#2e4e2a", "#5c8c4e", "#3c6634"], "#7eb06a", "#5c8c4e", [], "#22381e", "#162614");
      // Horizontal arm joints
      ctx.fillStyle = "#48743e";
      ctx.strokeStyle = "#162614";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-r * 1.35, r * 0.65, r * 1.1, r * 0.56);
      ctx.strokeRect(-r * 1.35, r * 0.65, r * 1.1, r * 0.56);
      ctx.fillRect(r * 0.25, r * 0.75, r * 1.0, r * 0.52);
      ctx.strokeRect(r * 0.25, r * 0.75, r * 1.0, r * 0.52);
      // Central tall saguaro trunk
      l4Cylinder34(ctx, 0, -r * 0.05, r * 0.92, r * 3.6, ["#2c4c28", "#649854", "#3c6634"], "#86ba72", "#629452", [], "#22381e", "#142412");
      // Crown desert blossom
      ctx.fillStyle = "#f4d46c";
      ctx.beginPath();
      ctx.arc(0, -r * 1.9, r * 0.34, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_marsh_reeds",
    name: "Marsh Reeds & Cattails",
    category: "nature",
    domain: "vegetation",
    footprintM: [6, 6],
    draw: (ctx, s, rng) => {
      const r = s * 0.38;
      // Dark reflective marsh puddle base
      const wg = ctx.createRadialGradient(-r * 0.1, r * 0.24, 2, 0, r * 0.28, r * 0.95);
      wg.addColorStop(0, "rgba(74, 118, 102, 0.72)");
      wg.addColorStop(1, "rgba(28, 48, 42, 0.15)");
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.3, r * 0.92, r * 0.42, 0, 0, Math.PI * 2);
      ctx.fill();
      // Swaying reed stalks & velvety brown cattails
      ctx.lineCap = "round";
      for (let i = 0; i < 14; i++) {
        const bx = (i / 13 - 0.5) * r * 1.4 + (rng() - 0.5) * 3;
        const by = r * (0.2 + (rng() - 0.5) * 0.28);
        const h = r * (0.75 + rng() * 0.55);
        const lean = (rng() - 0.45) * r * 0.34;
        ctx.strokeStyle = i % 3 === 0 ? "#6e944c" : i % 2 === 0 ? "#4c7238" : "#345228";
        ctx.lineWidth = Math.max(1.2, s * 0.025);
        ctx.beginPath();
        ctx.moveTo(bx, by);
        ctx.quadraticCurveTo(bx + lean * 0.5, by - h * 0.55, bx + lean, by - h);
        ctx.stroke();
        if (i % 3 === 1) {
          const cx = bx + lean * 0.78;
          const cy = by - h * 0.78;
          ctx.fillStyle = "#5c341d";
          ctx.strokeStyle = "#221208";
          ctx.lineWidth = 0.8;
          ctx.beginPath();
          ctx.ellipse(cx, cy, Math.max(2.0, s * 0.042), Math.max(4.5, s * 0.1), lean * 0.03, 0, Math.PI * 2);
          ctx.fill();
          ctx.stroke();
        }
      }
    },
  },
  {
    id: "nat_lilypads",
    name: "Pond Lilypads",
    category: "nature",
    domain: "vegetation",
    footprintM: [5, 5],
    draw: (ctx, s) => {
      const pads: ReadonlyArray<readonly [number, number, number, number]> = [
        [-s * 0.17, -s * 0.11, s * 0.19, 0.35],
        [s * 0.18, s * 0.07, s * 0.16, 2.3],
        [-s * 0.04, s * 0.21, s * 0.14, 4.15],
        [s * 0.14, -s * 0.2, s * 0.11, 5.2],
      ];
      for (const [ox, oy, rad, ang] of pads) {
        l4ContactShadow(ctx, ox + 1.5, oy + 2.5, rad * 1.05, rad * 0.85, 0.34);
        const pg = ctx.createRadialGradient(ox - rad * 0.25, oy - rad * 0.25, 1, ox, oy, rad);
        pg.addColorStop(0, "#7eb65c");
        pg.addColorStop(0.7, "#4d823e");
        pg.addColorStop(1, "#2f5728");
        ctx.fillStyle = pg;
        ctx.strokeStyle = "#1a3216";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.moveTo(ox, oy);
        ctx.arc(ox, oy, rad, ang + 0.34, ang + Math.PI * 2 - 0.34);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
      }
      // Blooming lotus blossom on primary pad
      const fx = -s * 0.15;
      const fy = -s * 0.11;
      const fr = s * 0.09;
      for (let i = 0; i < 6; i++) {
        const a = (i / 6) * Math.PI * 2;
        ctx.fillStyle = i % 2 === 0 ? "#f8dce2" : "#e8a8b8";
        ctx.beginPath();
        ctx.ellipse(fx + Math.cos(a) * fr * 0.5, fy + Math.sin(a) * fr * 0.42, fr * 0.58, fr * 0.3, a, 0, Math.PI * 2);
        ctx.fill();
      }
      ctx.fillStyle = "#f4cf58";
      ctx.beginPath();
      ctx.arc(fx, fy, fr * 0.34, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_moss_boulder",
    name: "Mossy Granite Boulder",
    category: "nature",
    domain: "terrain",
    footprintM: [6, 6],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, 0, 0, s * 0.42, ["#c6c0b4", "#8e887c", "#545048"], rng, true);
    },
  },
  {
    id: "nat_sandstone_rock",
    name: "Sandstone Outcrop",
    category: "nature",
    domain: "terrain",
    footprintM: [7, 6],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, 0, 0, s * 0.43, ["#e4be8a", "#ba8e58", "#7c5632"], rng, false);
      // Sedimentary strata etching
      ctx.strokeStyle = "rgba(88, 52, 24, 0.34)";
      ctx.lineWidth = 0.9;
      for (const sy of [-s * 0.12, 0, s * 0.12]) {
        ctx.beginPath();
        ctx.moveTo(-s * 0.24, sy);
        ctx.lineTo(s * 0.22, sy + 1.5);
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_sea_stack",
    name: "Coastal Sea Stack",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 10],
    draw: (ctx, s, rng) => {
      const r = s * 0.44;
      // Frothing surf rings around sea stack base
      const sg = ctx.createRadialGradient(0, r * 0.08, r * 0.32, 0, r * 0.08, r * 1.05);
      sg.addColorStop(0, "rgba(182, 232, 238, 0.65)");
      sg.addColorStop(0.65, "rgba(72, 152, 174, 0.42)");
      sg.addColorStop(1, "rgba(38, 96, 120, 0)");
      ctx.fillStyle = sg;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.1, r * 1.05, r * 0.78, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = "rgba(235, 250, 252, 0.62)";
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.1, r * 0.88, r * 0.64, 0, 0, Math.PI * 2);
      ctx.stroke();
      l4RockCluster(ctx, 0, -r * 0.06, r * 0.86, ["#b8b2a6", "#7e796f", "#48453e"], rng, true);
    },
  },
  {
    id: "nat_scree_pile",
    name: "Rocky Scree Scatter",
    category: "nature",
    domain: "terrain",
    footprintM: [8, 6],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, -s * 0.14, -s * 0.04, s * 0.28, ["#bab2a4", "#8a8378", "#545048"], rng, false);
      l4RockCluster(ctx, s * 0.16, s * 0.08, s * 0.24, ["#aca496", "#7a7368", "#48443d"], rng, false);
      l4RockCluster(ctx, 0, s * 0.18, s * 0.18, ["#c6beb0", "#928b80", "#58544c"], rng, false);
    },
  },
  {
    id: "nat_fallen_log",
    name: "Fallen Mossy Log",
    category: "nature",
    domain: "prop",
    footprintM: [8, 2],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const r = s * 0.13;
      l4ContactShadow(ctx, 2, r * 0.82, w * 0.54, r * 0.95, 0.44);
      // Horizontal cylindrical shaded log body
      const lg = ctx.createLinearGradient(0, -r, 0, r);
      lg.addColorStop(0, "#9c7048");
      lg.addColorStop(0.45, "#744e2e");
      lg.addColorStop(1, "#3c2616");
      ctx.fillStyle = lg;
      ctx.strokeStyle = "#1c120a";
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, -r);
      ctx.lineTo(w * 0.44, -r);
      ctx.ellipse(w * 0.44, 0, r * 0.45, r, 0, -Math.PI * 0.5, Math.PI * 0.5);
      ctx.lineTo(-w * 0.46, r);
      ctx.ellipse(-w * 0.46, 0, r * 0.45, r, 0, Math.PI * 0.5, -Math.PI * 0.5, true);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Cut end-grain face on right end
      ctx.fillStyle = "#c8a476";
      ctx.beginPath();
      ctx.ellipse(w * 0.44, 0, r * 0.44, r * 0.94, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      ctx.strokeStyle = "rgba(86, 56, 30, 0.55)";
      ctx.lineWidth = 0.8;
      ctx.beginPath();
      ctx.ellipse(w * 0.44, 0, r * 0.22, r * 0.48, 0, 0, Math.PI * 2);
      ctx.stroke();
      // Moss cushions along top bark
      ctx.fillStyle = "rgba(92, 134, 62, 0.86)";
      ctx.beginPath();
      ctx.ellipse(-w * 0.16, -r * 0.52, w * 0.18, r * 0.46, 0, 0, Math.PI * 2);
      ctx.ellipse(w * 0.14, -r * 0.44, w * 0.11, r * 0.36, 0, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_crystal_cluster",
    name: "Bioluminescent Crystals",
    category: "nature",
    domain: "terrain",
    footprintM: [5, 5],
    draw: (ctx, s) => {
      l4CrystalCluster(ctx, 0, s * 0.08, s * 0.42, "cyan");
    },
  },
  {
    id: "nat_crater_pit",
    name: "Impact Crater",
    category: "nature",
    domain: "terrain",
    footprintM: [14, 14],
    draw: (ctx, s, rng) => {
      const r = s * 0.45;
      // Outer raised sunlit ejecta rim
      const rim = ctx.createLinearGradient(-r, -r, r, r);
      rim.addColorStop(0, "#d4c4aa");
      rim.addColorStop(0.5, "#9c8c74");
      rim.addColorStop(1, "#5c5244");
      ctx.fillStyle = rim;
      ctx.strokeStyle = "#2a221a";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, 0, r, r * 0.84, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Recessed concave basin (inverted light: dark top-left, sunlit bottom-right)
      const pit = ctx.createLinearGradient(-r * 0.6, -r * 0.5, r * 0.6, r * 0.5);
      pit.addColorStop(0, "#383028");
      pit.addColorStop(0.55, "#685c4e");
      pit.addColorStop(1, "#b4a48c");
      ctx.fillStyle = pit;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.03, r * 0.74, r * 0.6, 0, 0, Math.PI * 2);
      ctx.fill();
      // Radial erosion hachures & rim stones
      ctx.strokeStyle = "rgba(38, 30, 22, 0.36)";
      ctx.lineWidth = 0.85;
      for (let i = 0; i < 12; i++) {
        const a = (i / 12) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(Math.cos(a) * r * 0.76, Math.sin(a) * r * 0.62);
        ctx.lineTo(Math.cos(a) * r * 0.96, Math.sin(a) * r * 0.8);
        ctx.stroke();
      }
      l4RockCluster(ctx, -r * 0.56, r * 0.32, r * 0.2, ["#b8aa96", "#847868", "#50483e"], rng, false);
    },
  },
  {
    id: "nat_garden_plot",
    name: "Cultivated Garden Plot",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 7],
    draw: (ctx, s, rng) => {
      const w = s * 0.84;
      const h = s * 0.54;
      // 3/4 timber raised-bed frame
      l4Box34(ctx, -w * 0.5, -h * 0.5 - 3, w, h, 7, "#8f623c", "#6c4828", "#482e18", "#1c120a", 2);
      // Dark tilled soil interior
      ctx.fillStyle = "#483424";
      ctx.fillRect(-w * 0.44, -h * 0.42 - 3, w * 0.88, h * 0.82);
      // Lush leafy crop rows with occasional produce dots
      for (let row = 0; row < 4; row++) {
        const ry = -h * 0.32 - 3 + row * (h * 0.21);
        ctx.strokeStyle = "#2c1e14";
        ctx.lineWidth = 1.4;
        ctx.beginPath();
        ctx.moveTo(-w * 0.4, ry + 2);
        ctx.lineTo(w * 0.4, ry + 2);
        ctx.stroke();
        for (let col = 0; col < 6; col++) {
          const cx = -w * 0.34 + col * (w * 0.136) + (rng() - 0.5) * 2;
          ctx.fillStyle = (row + col) % 2 === 0 ? "#669244" : "#4b7432";
          ctx.beginPath();
          ctx.arc(cx, ry, Math.max(2.6, s * 0.055), 0, Math.PI * 2);
          ctx.fill();
          if (row === 1 && col % 2 === 0) {
            ctx.fillStyle = "#d86438";
            ctx.beginPath();
            ctx.arc(cx + 1, ry - 1, 1.5, 0, Math.PI * 2);
            ctx.fill();
          }
        }
      }
    },
  },
  {
    id: "nat_campfire",
    name: "Lit Campfire Ring",
    category: "nature",
    domain: "prop",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4ContactShadow(ctx, 2, r * 0.22, r * 1.15, r * 0.85, 0.42);
      // Ring of 3/4 shaded hearth stones
      for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        const sx = Math.cos(a) * r * 0.78;
        const sy = Math.sin(a) * r * 0.64;
        ctx.fillStyle = i % 2 === 0 ? "#9e968a" : "#787268";
        ctx.strokeStyle = "#201c16";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.ellipse(sx, sy, r * 0.25, r * 0.19, a, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      // Crossed charred firewood logs
      ctx.strokeStyle = "#3a2416";
      ctx.lineWidth = Math.max(3, r * 0.22);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(-r * 0.42, -r * 0.26); ctx.lineTo(r * 0.42, r * 0.26);
      ctx.moveTo(r * 0.42, -r * 0.26); ctx.lineTo(-r * 0.42, r * 0.26);
      ctx.stroke();
      // Warm roaring fire core + bloom
      l4GlowBloom(ctx, 0, -r * 0.08, r * 1.65, "rgba(255, 224, 128, 0.86)", "rgba(255, 128, 36, 0.42)");
      ctx.fillStyle = "#e86424";
      ctx.beginPath();
      ctx.moveTo(-r * 0.34, r * 0.14);
      ctx.quadraticCurveTo(-r * 0.22, -r * 0.52, 0, -r * 0.68);
      ctx.quadraticCurveTo(r * 0.24, -r * 0.48, r * 0.34, r * 0.14);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = "#ffe888";
      ctx.beginPath();
      ctx.arc(0, -r * 0.04, r * 0.22, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_camp_tent",
    name: "Canvas Ridge Tent",
    category: "nature",
    domain: "prop",
    footprintM: [5, 4],
    draw: (ctx, s) => {
      const w = s * 0.76;
      const h = s * 0.46;
      l4ContactShadow(ctx, 4, h * 0.38, w * 0.56, h * 0.52, 0.42);
      // 3/4 pitched canvas roof slopes
      ctx.fillStyle = "#ebe0c8";
      ctx.beginPath();
      ctx.moveTo(-w * 0.44, -h * 0.42);
      ctx.lineTo(w * 0.44, -h * 0.42);
      ctx.lineTo(w * 0.5, h * 0.08);
      ctx.lineTo(-w * 0.5, h * 0.08);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = "#b8a888";
      ctx.beginPath();
      ctx.moveTo(-w * 0.5, h * 0.08);
      ctx.lineTo(w * 0.5, h * 0.08);
      ctx.lineTo(w * 0.44, h * 0.48);
      ctx.lineTo(-w * 0.44, h * 0.48);
      ctx.closePath();
      ctx.fill();
      // Front triangular gable + dark tent opening
      ctx.fillStyle = "#d2c4a6";
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.42);
      ctx.lineTo(w * 0.24, h * 0.48);
      ctx.lineTo(-w * 0.24, h * 0.48);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = "#241c16";
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.08);
      ctx.lineTo(w * 0.13, h * 0.48);
      ctx.lineTo(-w * 0.13, h * 0.48);
      ctx.closePath();
      ctx.fill();
      // Outline & ridge beam
      ctx.strokeStyle = "#261e16";
      ctx.lineWidth = 1.3;
      ctx.strokeRect(-w * 0.46, -h * 0.42, w * 0.92, h * 0.9);
      ctx.lineWidth = 1.8;
      ctx.beginPath();
      ctx.moveTo(-w * 0.48, -h * 0.42);
      ctx.lineTo(w * 0.48, -h * 0.42);
      ctx.stroke();
    },
  },
  {
    id: "nat_standing_stones",
    name: "Ancient Standing Stones",
    category: "nature",
    domain: "terrain",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.34;
      l4ContactShadow(ctx, 0, r * 0.12, r * 1.12, r * 0.88, 0.22);
      l4GlowBloom(ctx, 0, 0, r * 0.72, "rgba(110, 224, 240, 0.34)", "rgba(56, 152, 180, 0.1)");
      for (let i = 0; i < 6; i++) {
        const a = (i / 6) * Math.PI * 2 - Math.PI * 0.5;
        const sx = Math.cos(a) * r;
        const sy = Math.sin(a) * r * 0.82;
        const sw = s * 0.12;
        const sh = s * 0.09;
        const wallH = s * 0.16;
        l4Box34(ctx, sx - sw * 0.5, sy - sh * 0.5 - wallH * 0.5, sw, sh, wallH, "#c2b8a8", "#90887a", "#5e584e", "#1e1a16", 1.5);
        // Glowing carved rune dot on monolith face
        ctx.fillStyle = "#8cf0f8";
        ctx.beginPath();
        ctx.arc(sx, sy + wallH * 0.1, Math.max(1.2, s * 0.018), 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_stone_well",
    name: "Village Stone Well",
    category: "nature",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.3;
      // 3/4 cylindrical dressed-stone well drum with deep water interior
      l4Cylinder34(
        ctx,
        0,
        s * 0.1,
        r,
        s * 0.24,
        ["#6a6358", "#b4aa98", "#80786c"],
        "#cec4b2",
        "#2a5c6e",
        [0.48],
        "#48423a",
        "#1c1712",
      );
      // Timber roof support posts
      ctx.fillStyle = "#5a3a22";
      ctx.strokeStyle = "#1c120a";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-r * 0.82, -s * 0.24, r * 0.2, s * 0.32);
      ctx.strokeRect(-r * 0.82, -s * 0.24, r * 0.2, s * 0.32);
      ctx.fillRect(r * 0.62, -s * 0.24, r * 0.2, s * 0.32);
      ctx.strokeRect(r * 0.62, -s * 0.24, r * 0.2, s * 0.32);
      // Small pitched shingle well canopy
      l4Box34(ctx, -r * 1.05, -s * 0.36, r * 2.1, s * 0.16, s * 0.08, "#b86442", "#844028", "#5c2b1a", "#1a100a", 1);
    },
  },
  {
    id: "nat_wood_bridge",
    name: "Timber Footbridge",
    category: "nature",
    domain: "infrastructure",
    footprintM: [12, 4],
    draw: (ctx, s, rng) => {
      l4TimberBridge34(ctx, s * 0.9, s * 0.4, rng);
    },
  },
  {
    id: "nat_stone_bridge",
    name: "Arched Stone Bridge",
    category: "nature",
    domain: "infrastructure",
    footprintM: [16, 6],
    draw: (ctx, s, rng) => {
      l4StoneBridge34(ctx, s * 0.92, s * 0.42, true, rng);
    },
  },
  {
    id: "nat_ruin_pillars",
    name: "Overgrown Ruin Pillars",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 8],
    draw: (ctx, s, rng) => {
      const r = s * 0.1;
      // 4 broken 3/4 stone columns at varied heights
      const cols: ReadonlyArray<readonly [number, number, number]> = [
        [-s * 0.26, -s * 0.16, s * 0.28],
        [s * 0.24, -s * 0.14, s * 0.2],
        [-s * 0.22, s * 0.18, s * 0.14],
        [s * 0.22, s * 0.16, s * 0.24],
      ];
      for (const [px, py, ph] of cols) {
        l4Cylinder34(ctx, px, py, r, ph, ["#706a5e", "#ccc2b2", "#948c7e"], "#dcd2c2", "#a89e8e", [], "#4a443c", "#1e1a16");
      }
      // Overgrown moss & rubble rocks
      l4RockCluster(ctx, 0, s * 0.04, s * 0.18, ["#bdb4a4", "#8a8274", "#544f46"], rng, true);
    },
  },
  {
    id: "nat_mushroom_ring",
    name: "Bioluminescent Fairy Ring",
    category: "nature",
    domain: "vegetation",
    footprintM: [7, 7],
    draw: (ctx, s, rng) => {
      const r = s * 0.35;
      l4GlowBloom(ctx, 0, 0, r * 1.48, "rgba(130, 244, 198, 0.56)", "rgba(62, 196, 152, 0.22)");
      for (let i = 0; i < 9; i++) {
        const a = (i / 9) * Math.PI * 2 + (rng() - 0.5) * 0.14;
        const mx = Math.cos(a) * r * (0.86 + rng() * 0.14);
        const my = Math.sin(a) * r * 0.78 * (0.86 + rng() * 0.14);
        const capR = s * (0.075 + rng() * 0.025);
        l4ContactShadow(ctx, mx + 1.5, my + capR * 0.75, capR * 0.95, capR * 0.5, 0.38);
        // Stem
        ctx.fillStyle = "#e6dec8";
        ctx.strokeStyle = "#222c24";
        ctx.lineWidth = 0.8;
        ctx.fillRect(mx - capR * 0.26, my, capR * 0.52, capR * 0.72);
        ctx.strokeRect(mx - capR * 0.26, my, capR * 0.52, capR * 0.72);
        // Shaded 3/4 mushroom cap dome
        const cg = ctx.createRadialGradient(mx - capR * 0.3, my - capR * 0.35, 1, mx, my, capR);
        if (i % 2 === 0) {
          cg.addColorStop(0, "#b8ffde");
          cg.addColorStop(0.55, "#4ec49a");
          cg.addColorStop(1, "#226e58");
        } else {
          cg.addColorStop(0, "#ffd8a4");
          cg.addColorStop(0.55, "#cf7a46");
          cg.addColorStop(1, "#7c3c1e");
        }
        ctx.fillStyle = cg;
        ctx.beginPath();
        ctx.ellipse(mx, my - capR * 0.05, capR, capR * 0.72, 0, Math.PI, 0);
        ctx.quadraticCurveTo(mx, my + capR * 0.26, mx - capR, my - capR * 0.05);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_ancient_stump",
    name: "Hollow Ancient Stump",
    category: "nature",
    domain: "vegetation",
    footprintM: [5, 5],
    draw: (ctx, s) => {
      const r = s * 0.34;
      // Buttressed roots
      l4ContactShadow(ctx, 3, r * 0.52, r * 1.25, r * 0.78, 0.44);
      ctx.fillStyle = "#4d3420";
      ctx.strokeStyle = "#1a1008";
      ctx.lineWidth = 1.1;
      for (const ang of [0.3, 1.4, 2.5, 3.6, 5.1]) {
        ctx.beginPath();
        ctx.ellipse(Math.cos(ang) * r * 0.88, r * 0.26 + Math.sin(ang) * r * 0.44, r * 0.34, r * 0.16, ang, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      // 3/4 gnarled bark cylinder with heartwood top
      l4Cylinder34(ctx, 0, 0, r * 0.88, s * 0.26, ["#3c2616", "#7c5636", "#543822"], "#c8a272", "#b48a58", [], "#2a1a0e", "#1a1008");
      // Growth rings & dark hollow center
      ctx.strokeStyle = "rgba(74, 48, 24, 0.46)";
      ctx.lineWidth = 0.85;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.13, r * 0.56, r * 0.24, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.fillStyle = "#1c120a";
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.13, r * 0.26, r * 0.11, 0, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_waterfall_pool",
    name: "Cascade Plunge Pool",
    category: "nature",
    domain: "terrain",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      const rx = s * 0.44;
      const ry = s * 0.3;
      // Deep plunge pool
      const wg = ctx.createRadialGradient(0, s * 0.12, 2, 0, s * 0.12, rx);
      wg.addColorStop(0, "#8ee2ec");
      wg.addColorStop(0.55, "#36869c");
      wg.addColorStop(1, "#184658");
      ctx.fillStyle = wg;
      ctx.strokeStyle = "#142c36";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.14, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Cliff rocks flanking the cascade
      l4RockCluster(ctx, -rx * 0.62, -ry * 0.72, s * 0.22, ["#aca498", "#787268", "#48443e"], rng, true);
      l4RockCluster(ctx, rx * 0.62, -ry * 0.72, s * 0.22, ["#aca498", "#787268", "#48443e"], rng, true);
      // Plunging whitewater cascade
      const cg = ctx.createLinearGradient(0, -ry * 1.35, 0, s * 0.12);
      cg.addColorStop(0, "#d8f8fc");
      cg.addColorStop(0.6, "#7cd4e4");
      cg.addColorStop(1, "#ffffff");
      ctx.fillStyle = cg;
      ctx.fillRect(-rx * 0.28, -ry * 1.28, rx * 0.56, ry * 1.48);
      // Foam splash mist & concentric ripples
      l4GlowBloom(ctx, 0, s * 0.06, rx * 0.52, "rgba(235, 252, 255, 0.85)", "rgba(140, 224, 240, 0.28)");
      ctx.strokeStyle = "rgba(232, 250, 254, 0.65)";
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.14, rx * 0.56, ry * 0.38, 0, 0, Math.PI * 2);
      ctx.stroke();
    },
  },
  {
    id: "nat_rope_bridge",
    name: "Suspension Rope Bridge",
    category: "nature",
    domain: "infrastructure",
    footprintM: [14, 5],
    draw: (ctx, s) => {
      const w = s * 0.88;
      const h = s * 0.3;
      l4ContactShadow(ctx, 0, h * 0.36, w * 0.48, h * 0.45, 0.36);
      // Anchor posts at both ends
      for (const px of [-w * 0.48, w * 0.44]) {
        for (const py of [-h * 0.56, h * 0.32]) {
          l4Box34(ctx, px, py, s * 0.06, s * 0.06, s * 0.08, "#94643c", "#6c4628", "#422a16", "#1a1008");
        }
      }
      // Spaced weathered oak slats with slight catenary dip
      const slats = 9;
      for (let i = 0; i < slats; i++) {
        const t = (i + 0.5) / slats;
        const x = -w * 0.42 + t * w * 0.84;
        const sag = Math.sin(t * Math.PI) * h * 0.14;
        l4Box34(ctx, x - w * 0.036, -h * 0.34 + sag, w * 0.072, h * 0.68, 2.5, "#ad7c4e", "#825832", "#4e341c", "#1c120a");
      }
      // Braided catenary suspension ropes
      ctx.strokeStyle = "#d8ba86";
      ctx.lineWidth = 1.6;
      for (const sy of [-h * 0.44, h * 0.44]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.46, sy);
        ctx.quadraticCurveTo(0, sy + h * 0.22, w * 0.46, sy);
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_cairn_marker",
    name: "Trailhead Stone Cairn",
    category: "nature",
    domain: "prop",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const r = s * 0.32;
      l4ContactShadow(ctx, 2, r * 0.56, r * 1.12, r * 0.64, 0.44);
      const stones: ReadonlyArray<readonly [number, number, number, string, string]> = [
        [0, r * 0.32, r * 0.96, "#aba498", "#5c564e"],
        [-r * 0.04, r * 0.04, r * 0.74, "#bab2a6", "#6c665c"],
        [r * 0.03, -r * 0.22, r * 0.52, "#c8c0b4", "#7a746a"],
        [0, -r * 0.44, r * 0.32, "#dad2c6", "#8c867c"],
      ];
      for (const [cx, cy, rr, hi, lo] of stones) {
        const g = ctx.createLinearGradient(cx - rr, cy - rr * 0.5, cx + rr, cy + rr * 0.5);
        g.addColorStop(0, hi);
        g.addColorStop(1, lo);
        ctx.fillStyle = g;
        ctx.strokeStyle = "#201c16";
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        ctx.ellipse(cx, cy, rr, rr * 0.56, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_geyser_vent",
    name: "Geothermal Steam Vent",
    category: "nature",
    domain: "terrain",
    footprintM: [8, 8],
    draw: (ctx, s, rng) => {
      const r = s * 0.4;
      l4ContactShadow(ctx, 2, r * 0.16, r * 1.05, r * 0.82, 0.38);
      // Travertine mineral sinter terrace
      const tg = ctx.createRadialGradient(-r * 0.15, -r * 0.15, r * 0.15, 0, 0, r);
      tg.addColorStop(0, "#e8d6b4");
      tg.addColorStop(0.6, "#c29c68");
      tg.addColorStop(1, "#6b563e");
      ctx.fillStyle = tg;
      ctx.strokeStyle = "#2e241a";
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.06, r, r * 0.78, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Boiling turquoise vent core
      const vg = ctx.createRadialGradient(0, r * 0.04, 1, 0, r * 0.04, r * 0.48);
      vg.addColorStop(0, "#d8ffff");
      vg.addColorStop(0.5, "#48c2cc");
      vg.addColorStop(1, "#1e6874");
      ctx.fillStyle = vg;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.06, r * 0.48, r * 0.36, 0, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, -r * 0.08, r * 1.1, "rgba(220, 252, 255, 0.72)", "rgba(110, 220, 232, 0.28)");
      // Rising steam puffs
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = `rgba(242, 252, 255, ${0.46 - i * 0.08})`;
        ctx.beginPath();
        ctx.arc((rng() - 0.5) * r * 0.34, -r * (0.14 + i * 0.2), r * (0.18 + i * 0.07), 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  // --- 4 Brand-New Level 4 Nature Assets ---
  {
    id: "nat_cherry_blossom",
    name: "Cherry Blossom Tree",
    category: "nature",
    domain: "vegetation",
    footprintM: [9, 9],
    draw: (ctx, s, rng) => {
      const r = s * 0.43;
      // Scattered fallen sakura petals around ground shadow
      for (let i = 0; i < 12; i++) {
        const a = rng() * Math.PI * 2;
        const d = r * (0.72 + rng() * 0.38);
        ctx.fillStyle = i % 2 === 0 ? "rgba(248, 196, 212, 0.85)" : "rgba(232, 148, 174, 0.78)";
        ctx.beginPath();
        ctx.ellipse(Math.cos(a) * d, r * 0.32 + Math.sin(a) * d * 0.65, 2.0, 1.2, a, 0, Math.PI * 2);
        ctx.fill();
      }
      l4BroadleafTree(ctx, 0, -s * 0.04, r, "cherry", rng, true);
    },
  },
  {
    id: "nat_stepping_ford",
    name: "Stepping-Stone Ford",
    category: "nature",
    domain: "infrastructure",
    footprintM: [12, 5],
    draw: (ctx, s, rng) => {
      const w = s * 0.9;
      const h = s * 0.36;
      // Shallow sparkling ford riffle strip
      const wg = ctx.createLinearGradient(-w * 0.5, 0, w * 0.5, 0);
      wg.addColorStop(0, "rgba(56, 134, 154, 0.16)");
      wg.addColorStop(0.5, "rgba(104, 188, 204, 0.52)");
      wg.addColorStop(1, "rgba(56, 134, 154, 0.16)");
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, 0, w * 0.5, h * 0.56, 0, 0, Math.PI * 2);
      ctx.fill();
      // 5 flat-topped 3/4 river stepping stones with foam wakes
      for (let i = 0; i < 5; i++) {
        const sx = -w * 0.36 + i * (w * 0.18);
        const sy = ((i % 2) * 2 - 1) * h * 0.14 + (rng() - 0.5) * 2;
        const sr = s * (0.072 + (i % 2) * 0.014);
        // Foam wake ring
        ctx.strokeStyle = "rgba(232, 250, 254, 0.65)";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.ellipse(sx, sy + sr * 0.35, sr * 1.24, sr * 0.66, 0, 0, Math.PI * 2);
        ctx.stroke();
        // Submerged shaded stone flank + sunlit flat top
        ctx.fillStyle = "#5c5a54";
        ctx.strokeStyle = "#1c2020";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.ellipse(sx, sy + sr * 0.24, sr, sr * 0.64, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = "#c8c2b6";
        ctx.beginPath();
        ctx.ellipse(sx, sy, sr * 0.94, sr * 0.56, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_hot_spring",
    name: "Steaming Hot Spring",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 9],
    draw: (ctx, s, rng) => {
      const rx = s * 0.42;
      const ry = s * 0.32;
      l4ContactShadow(ctx, 2, ry * 0.24, rx * 1.08, ry * 1.05, 0.36);
      // Luminous turquoise-jade thermal pool
      const wg = ctx.createRadialGradient(-rx * 0.12, -ry * 0.1, 2, 0, 0, rx);
      wg.addColorStop(0, "#b8fff8");
      wg.addColorStop(0.5, "#42beb8");
      wg.addColorStop(1, "#1e6668");
      ctx.fillStyle = wg;
      ctx.strokeStyle = "#223432";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, 0, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Natural mossy boulders ringing the spring
      l4RockCluster(ctx, -rx * 0.72, -ry * 0.42, s * 0.17, ["#b4ae9e", "#7e786c", "#4c4840"], rng, true);
      l4RockCluster(ctx, rx * 0.7, -ry * 0.38, s * 0.16, ["#b4ae9e", "#7e786c", "#4c4840"], rng, true);
      l4RockCluster(ctx, rx * 0.58, ry * 0.56, s * 0.15, ["#aba496", "#767066", "#46423a"], rng, true);
      l4RockCluster(ctx, -rx * 0.58, ry * 0.58, s * 0.14, ["#aba496", "#767066", "#46423a"], rng, true);
      // Warm geothermal glow & translucent steam curls
      l4GlowBloom(ctx, 0, -ry * 0.08, rx * 0.95, "rgba(210, 255, 250, 0.56)", "rgba(86, 218, 212, 0.22)");
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = `rgba(244, 252, 255, ${0.4 - i * 0.07})`;
        ctx.beginPath();
        ctx.ellipse((i - 1.5) * rx * 0.24, -ry * (0.18 + i * 0.16), rx * 0.24, ry * 0.16, -0.15, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_hollow_oak",
    name: "Ancient Hollow Oak",
    category: "nature",
    domain: "vegetation",
    footprintM: [11, 11],
    draw: (ctx, s, rng) => {
      const r = s * 0.43;
      l4ContactShadow(ctx, r * 0.24, r * 0.56, r * 1.06, r * 0.68, 0.42);
      // Massive buttressed gnarled trunk with warm-lit hollow archway
      const tg = ctx.createLinearGradient(-r * 0.32, 0, r * 0.32, 0);
      tg.addColorStop(0, "#7c5636");
      tg.addColorStop(0.55, "#543822");
      tg.addColorStop(1, "#2e1e12");
      ctx.fillStyle = tg;
      ctx.strokeStyle = "#180f08";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(-r * 0.4, r * 0.78);
      ctx.quadraticCurveTo(-r * 0.24, r * 0.42, -r * 0.22, r * 0.1);
      ctx.lineTo(r * 0.22, r * 0.1);
      ctx.quadraticCurveTo(r * 0.24, r * 0.42, r * 0.4, r * 0.78);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Arched dark hollow entrance + warm lantern glow within
      ctx.fillStyle = "#180e08";
      ctx.beginPath();
      ctx.moveTo(-r * 0.13, r * 0.74);
      ctx.lineTo(-r * 0.13, r * 0.44);
      ctx.arc(0, r * 0.44, r * 0.13, Math.PI, 0);
      ctx.lineTo(r * 0.13, r * 0.74);
      ctx.closePath();
      ctx.fill();
      l4GlowBloom(ctx, 0, r * 0.52, r * 0.42, "rgba(255, 220, 128, 0.78)", "rgba(255, 138, 42, 0.32)");
      // Grand overarching oak canopy
      l4BroadleafTree(ctx, 0, -r * 0.16, r * 0.96, "oak", rng, false);
    },
  },
];
