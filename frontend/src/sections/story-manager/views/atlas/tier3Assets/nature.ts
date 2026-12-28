import { TIER3_NATURE_ASSETS_EXTRA } from "./natureExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import { type Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4BroadleafTree, l4ContactShadow, l4Cylinder34, l4PineTree, l4RockCluster } from "./level4Primitives";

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
        tg.addColorStop(0, AP.c1627);
        tg.addColorStop(0.65, AP.c1628);
        tg.addColorStop(1, AP.c1629);
        ctx.fillStyle = tg;
        ctx.strokeStyle = AP.c1630;
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.roundRect(tx - tw * 0.5, ty, tw, th, 2);
        ctx.fill();
        ctx.stroke();
        ctx.strokeStyle = AP.c1631;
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
      ctx.strokeStyle = AP.c1632;
      ctx.lineWidth = Math.max(4.5, r * 0.22);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(-r * 0.14, r * 0.74);
      ctx.quadraticCurveTo(-r * 0.22, r * 0.22, 0, -r * 0.18);
      ctx.stroke();
      ctx.strokeStyle = AP.c1633;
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
        ctx.fillStyle = sun > 0.1 ? AP.c1634 : sun > -0.3 ? AP.c1635 : AP.c1636;
        ctx.strokeStyle = AP.c1637;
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
        ctx.fillStyle = AP.c1214;
        ctx.strokeStyle = AP.c1456;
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
      ctx.fillStyle = AP.c1572;
      ctx.strokeStyle = AP.c878;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-r * 0.08, r * 0.32, r * 0.16, r * 0.36);
      ctx.strokeRect(-r * 0.08, r * 0.32, r * 0.16, r * 0.36);
      // Tall columnar 3/4 spire silhouette
      const g = ctx.createLinearGradient(-r * 0.34, -r * 0.72, r * 0.34, r * 0.42);
      g.addColorStop(0, AP.c1638);
      g.addColorStop(0.5, AP.c1639);
      g.addColorStop(1, AP.c1640);
      ctx.fillStyle = g;
      ctx.strokeStyle = AP.c1641;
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
      tg.addColorStop(0, AP.c1642);
      tg.addColorStop(0.55, AP.c1643);
      tg.addColorStop(1, AP.c1644);
      ctx.fillStyle = tg;
      ctx.strokeStyle = AP.c324;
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
        ctx.strokeStyle = AP.c1645;
        ctx.lineWidth = w + 1.8;
        ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
        ctx.strokeStyle = AP.c1646;
        ctx.lineWidth = w;
        ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
      }
      // Dark hollow knot
      ctx.fillStyle = AP.c1647;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5 - wallH * 0.3, w, h, wallH, AP.c1648, AP.c1649, AP.c1650, AP.c1651, 5);
      // Organic leafy tufts packed along top & upper lip
      const cols = [AP.c1652, AP.c1653, AP.c1648, AP.c1654];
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
        ctx.fillStyle = AP.c1655;
        ctx.strokeStyle = AP.c1656;
        ctx.lineWidth = 0.6;
        ctx.beginPath();
        ctx.arc(bx, by, br, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = AP.c1657;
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
          ctx.fillStyle = layer === 0 ? (i % 2 === 0 ? AP.c1658 : AP.c1659) : AP.c1660;
          ctx.strokeStyle = AP.c1661;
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
      ctx.fillStyle = AP.c1662;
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
      l4Cylinder34(ctx, -r * 1.45, r * 0.15, r * 0.64, r * 2.0, [AP.c1663, AP.c1664, AP.c1665], AP.c1666, AP.c1664, [], AP.c1667, AP.c1668);
      l4Cylinder34(ctx, r * 1.38, r * 0.35, r * 0.58, r * 1.65, [AP.c1663, AP.c1664, AP.c1665], AP.c1666, AP.c1664, [], AP.c1667, AP.c1668);
      // Horizontal arm joints
      ctx.fillStyle = AP.c1669;
      ctx.strokeStyle = AP.c1668;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-r * 1.35, r * 0.65, r * 1.1, r * 0.56);
      ctx.strokeRect(-r * 1.35, r * 0.65, r * 1.1, r * 0.56);
      ctx.fillRect(r * 0.25, r * 0.75, r * 1.0, r * 0.52);
      ctx.strokeRect(r * 0.25, r * 0.75, r * 1.0, r * 0.52);
      // Central tall saguaro trunk
      l4Cylinder34(ctx, 0, -r * 0.05, r * 0.92, r * 3.6, [AP.c1670, AP.c1671, AP.c1665], AP.c1672, AP.c1673, [], AP.c1667, AP.c1674);
      // Crown desert blossom
      ctx.fillStyle = AP.c1675;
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
        ctx.strokeStyle = i % 3 === 0 ? AP.c1676 : i % 2 === 0 ? AP.c1677 : AP.c1678;
        ctx.lineWidth = Math.max(1.2, s * 0.025);
        ctx.beginPath();
        ctx.moveTo(bx, by);
        ctx.quadraticCurveTo(bx + lean * 0.5, by - h * 0.55, bx + lean, by - h);
        ctx.stroke();
        if (i % 3 === 1) {
          const cx = bx + lean * 0.78;
          const cy = by - h * 0.78;
          ctx.fillStyle = AP.c1679;
          ctx.strokeStyle = AP.c1680;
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
        pg.addColorStop(0, AP.c1681);
        pg.addColorStop(0.7, AP.c1682);
        pg.addColorStop(1, AP.c1683);
        ctx.fillStyle = pg;
        ctx.strokeStyle = AP.c1684;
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
        ctx.fillStyle = i % 2 === 0 ? AP.c1685 : AP.c1686;
        ctx.beginPath();
        ctx.ellipse(fx + Math.cos(a) * fr * 0.5, fy + Math.sin(a) * fr * 0.42, fr * 0.58, fr * 0.3, a, 0, Math.PI * 2);
        ctx.fill();
      }
      ctx.fillStyle = AP.c1687;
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
      l4RockCluster(ctx, 0, 0, s * 0.42, [AP.c1688, AP.c1689, AP.c1690], rng, true);
    },
  },
  {
    id: "nat_sandstone_rock",
    name: "Sandstone Outcrop",
    category: "nature",
    domain: "terrain",
    footprintM: [7, 6],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, 0, 0, s * 0.43, [AP.c1691, AP.c1692, AP.c1693], rng, false);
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
      l4RockCluster(ctx, 0, -r * 0.06, r * 0.86, [AP.c1694, AP.c1695, AP.c1696], rng, true);
    },
  },
  {
    id: "nat_scree_pile",
    name: "Rocky Scree Scatter",
    category: "nature",
    domain: "terrain",
    footprintM: [8, 6],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, -s * 0.14, -s * 0.04, s * 0.28, [AP.c1392, AP.c1697, AP.c1690], rng, false);
      l4RockCluster(ctx, s * 0.16, s * 0.08, s * 0.24, [AP.c303, AP.c1698, AP.c1699], rng, false);
      l4RockCluster(ctx, 0, s * 0.18, s * 0.18, [AP.c1700, AP.c1701, AP.c1702], rng, false);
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
      lg.addColorStop(0, AP.c1703);
      lg.addColorStop(0.45, AP.c1704);
      lg.addColorStop(1, AP.c1705);
      ctx.fillStyle = lg;
      ctx.strokeStyle = AP.c1215;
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
      ctx.fillStyle = AP.c1706;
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
  ...TIER3_NATURE_ASSETS_EXTRA,
];
