import { TIER3_INTERIOR_ASSETS_EXTRA } from "./interiorsExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import { type Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4ContactShadow, l4Cylinder34, l4GlowBloom, l4MetalPanel, l4WoodPlanks } from "./level4Primitives";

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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1212, AP.c1213, AP.c1214, AP.c1215, 2);
      l4WoodPlanks(ctx, -w * 0.48, y0 + 1.5, w * 0.96, h - 3, false, "rgba(140, 92, 48, 0.18)", 4);
      // Crimson embroidered runner with gold trim
      ctx.fillStyle = AP.c1216;
      ctx.fillRect(-w * 0.42, y0 + h * 0.28, w * 0.84, h * 0.44);
      ctx.strokeStyle = AP.c1217;
      ctx.lineWidth = 0.9;
      ctx.strokeRect(-w * 0.4, y0 + h * 0.32, w * 0.8, h * 0.36);
      // Pewter plates & glowing brass candelabra
      for (const px of [-w * 0.3, w * 0.3]) {
        ctx.fillStyle = AP.c1218;
        ctx.strokeStyle = AP.c509;
        ctx.lineWidth = 0.8;
        ctx.beginPath();
        ctx.ellipse(px, y0 + h * 0.5, s * 0.045, s * 0.032, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      ctx.fillStyle = AP.c1219;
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
        l4Cylinder34(ctx, cx, cy, r * 0.3, s * 0.09, [AP.c1220, AP.c1221, AP.c1222], AP.c1223, AP.c1224, [], AP.c068, AP.c1225);
      }
      // 3/4 round pedestal oak table
      l4Cylinder34(ctx, 0, 0, r, s * 0.14, [AP.c1226, AP.c1227, AP.c1228], AP.c1229, AP.c1230, [], AP.c1231, AP.c1225);
      // Tankard & glowing tabletop candle
      ctx.fillStyle = AP.c1232;
      ctx.beginPath();
      ctx.arc(-r * 0.34, -s * 0.07, r * 0.16, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = AP.c1233;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1234, AP.c1235, AP.c1236, AP.c1225, 2);
      // Recessed front wainscot panels
      const panels = 4;
      const pw = (w - 10) / panels;
      ctx.strokeStyle = AP.c1237;
      ctx.lineWidth = 1.0;
      for (let i = 0; i < panels; i++) {
        const px = -w * 0.5 + 5 + i * pw + 2;
        ctx.fillStyle = AP.c1238;
        ctx.fillRect(px, y0 + h + 3, pw - 4, wallH - 7);
        ctx.strokeRect(px, y0 + h + 3, pw - 4, wallH - 7);
      }
      // Brass footrail
      ctx.strokeStyle = AP.c1239;
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, y0 + h + wallH - 2);
      ctx.lineTo(w * 0.46, y0 + h + wallH - 2);
      ctx.stroke();
      // Tavern mugs & brass tap on counter top
      for (const mx of [-w * 0.28, -w * 0.12, w * 0.22]) {
        ctx.fillStyle = AP.c1240;
        ctx.strokeStyle = AP.c1241;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c012, AP.c1242, AP.c1243, AP.c1244, 1.5);
      // Recessed arched firebox opening on front face
      const fx = -w * 0.26;
      const fw = w * 0.52;
      const fy = y0 + h + wallH * 0.22;
      const fh = wallH * 0.78;
      ctx.fillStyle = AP.c1245;
      ctx.beginPath();
      ctx.moveTo(fx, fy + fh);
      ctx.lineTo(fx, fy + fh * 0.42);
      ctx.quadraticCurveTo(0, fy - fh * 0.12, fx + fw, fy + fh * 0.42);
      ctx.lineTo(fx + fw, fy + fh);
      ctx.closePath();
      ctx.fill();
      // Glowing embers, flames & warm bloom spilling onto hearth
      l4GlowBloom(ctx, 0, fy + fh * 0.62, w * 0.58, "rgba(255, 224, 132, 0.9)", "rgba(255, 126, 36, 0.46)");
      ctx.fillStyle = AP.c1246;
      ctx.beginPath();
      ctx.arc(0, fy + fh * 0.72, fw * 0.34, Math.PI, 0);
      ctx.fill();
      ctx.fillStyle = AP.c1247;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1248, AP.c1249, AP.c1250, AP.c1225, 2);
      // Raised oak headboard
      l4Box34(ctx, -w * 0.52, y0 - s * 0.06, w * 1.04, s * 0.08, s * 0.06, AP.c1251, AP.c1252, AP.c1253, AP.c1225, 1.5);
      // Cream sheet & quilted crimson blanket
      ctx.fillStyle = AP.c1254;
      ctx.fillRect(-w * 0.42, y0 + s * 0.04, w * 0.84, h * 0.28);
      const bg = ctx.createLinearGradient(-w * 0.42, y0 + h * 0.3, w * 0.42, y0 + h * 0.94);
      bg.addColorStop(0, AP.c1255);
      bg.addColorStop(1, AP.c1256);
      ctx.fillStyle = bg;
      ctx.fillRect(-w * 0.42, y0 + h * 0.3, w * 0.84, h * 0.64);
      // Plump shaded pillow
      ctx.fillStyle = AP.c1257;
      ctx.strokeStyle = AP.c1258;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1259, AP.c1260, AP.c1261, AP.c1262, 2);
      // Velvet burgundy coverlet with gold border
      const bg = ctx.createLinearGradient(-w * 0.44, y0, w * 0.44, y0 + h);
      bg.addColorStop(0, AP.c1263);
      bg.addColorStop(1, AP.c1264);
      ctx.fillStyle = bg;
      ctx.fillRect(-w * 0.44, y0 + h * 0.26, w * 0.88, h * 0.68);
      ctx.strokeStyle = AP.c1265;
      ctx.lineWidth = 1.0;
      ctx.strokeRect(-w * 0.38, y0 + h * 0.32, w * 0.76, h * 0.56);
      // Twin tufted pillows
      ctx.fillStyle = AP.c1266;
      ctx.strokeStyle = AP.c1267;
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
        ctx.fillStyle = AP.c1268;
        ctx.strokeStyle = AP.c796;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1269, AP.c1270, AP.c1271, AP.c1225, 1.5);
      // Two recessed front shelf bays filled with colorful book spines
      const spineCols = [AP.c1272, AP.c1273, AP.c1274, AP.c1275, AP.c1276, AP.c028];
      for (let shelf = 0; shelf < 2; shelf++) {
        const sy = y0 + h + 3 + shelf * (wallH * 0.46);
        const sh = wallH * 0.36;
        ctx.fillStyle = AP.c1277;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1278, AP.c1279, AP.c1253, AP.c1225, 1.5);
      // Recessed front drawer pulls
      ctx.fillStyle = AP.c1280;
      ctx.fillRect(-w * 0.44, y0 + h + 3, w * 0.26, wallH - 6);
      ctx.fillRect(w * 0.18, y0 + h + 3, w * 0.26, wallH - 6);
      // Open parchment folio & brass candle
      ctx.fillStyle = AP.c1174;
      ctx.strokeStyle = AP.c1281;
      ctx.lineWidth = 0.8;
      ctx.fillRect(-w * 0.22, y0 + h * 0.18, w * 0.42, h * 0.64);
      ctx.strokeRect(-w * 0.22, y0 + h * 0.18, w * 0.42, h * 0.64);
      ctx.fillStyle = AP.c1282;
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
      l4Box34(ctx, -b * 0.5, -b * 0.44, b, b * 0.72, s * 0.1, AP.c1283, AP.c918, AP.c1284, AP.c1285, 2);
      // Upper marble dais step
      l4Box34(ctx, -b * 0.38, -b * 0.38, b * 0.76, b * 0.52, s * 0.08, AP.c1286, AP.c1058, AP.c1287, AP.c1285, 1.5);
      // Royal crimson carpet runner
      ctx.fillStyle = AP.c1288;
      ctx.fillRect(-b * 0.16, -b * 0.32, b * 0.32, b * 0.62);
      ctx.strokeStyle = AP.c1289;
      ctx.lineWidth = 0.9;
      ctx.strokeRect(-b * 0.13, -b * 0.3, b * 0.26, b * 0.58);
      // High-backed gilded throne
      l4Box34(ctx, -b * 0.18, -b * 0.34, b * 0.36, b * 0.24, s * 0.12, AP.c1290, AP.c1291, AP.c1292, AP.c1293, 2);
      ctx.fillStyle = AP.c1294;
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
      ctx.strokeStyle = AP.c1295;
      ctx.lineWidth = 1.0;
      for (let y = -h * 0.44; y <= h * 0.44; y += Math.max(3, h * 0.12)) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.55, y); ctx.lineTo(-w * 0.49, y);
        ctx.moveTo(w * 0.49, y); ctx.lineTo(w * 0.55, y);
        ctx.stroke();
      }
      // Woven crimson body with subtle directional sheen
      const rg = ctx.createLinearGradient(-w * 0.5, -h * 0.5, w * 0.5, h * 0.5);
      rg.addColorStop(0, AP.c1296);
      rg.addColorStop(1, AP.c1297);
      ctx.fillStyle = rg;
      ctx.strokeStyle = AP.c1298;
      ctx.lineWidth = 1.1;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      // Gold double border & central diamond medallion
      ctx.strokeStyle = AP.c1299;
      ctx.lineWidth = 1.3;
      ctx.strokeRect(-w * 0.42, -h * 0.4, w * 0.84, h * 0.8);
      ctx.fillStyle = AP.c1300;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, 5, AP.c798, AP.c1301, AP.c956, AP.c335, 1);
      // 7 shaded ascending stone treads & risers
      const steps = 7;
      const sh = h / steps;
      for (let i = 0; i < steps; i++) {
        const sy = -h * 0.5 + i * sh;
        const shade = 166 + i * 7;
        ctx.fillStyle = `rgb(${shade}, ${shade - 10}, ${shade - 22})`;
        ctx.fillRect(-w * 0.44, sy, w * 0.88, sh * 0.72);
        ctx.fillStyle = AP.c1302;
        ctx.fillRect(-w * 0.44, sy + sh * 0.72, w * 0.88, sh * 0.28);
      }
      // Side timber balustrades
      ctx.fillStyle = AP.c1303;
      ctx.strokeStyle = AP.c1215;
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
      ctx.fillStyle = AP.c384;
      ctx.strokeStyle = AP.c335;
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
        ctx.strokeStyle = AP.c1304;
        ctx.lineWidth = 0.9;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.arc(0, 0, r * 0.92, a0, a1);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
      }
      // Central stone newel column
      l4Cylinder34(ctx, 0, -2, r * 0.24, s * 0.14, [AP.c1305, AP.c1306, AP.c1307], AP.c1308, AP.c959, [], AP.c1309, AP.c1244);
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
      l4Box34(ctx, -b * 0.5, -b * 0.14, b, b * 0.48, s * 0.1, AP.c1306, AP.c1310, AP.c684, AP.c1244, 1.5);
      l4Cylinder34(ctx, 0, -s * 0.1, s * 0.2, s * 0.34, [AP.c1311, AP.c1312, AP.c1313], AP.c1314, AP.c1315, [0.15, 0.85], AP.c684, AP.c1244);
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1316, AP.c1317, AP.c1124, AP.c1225, 1.5);
      // Glowing cyan & magenta alchemy flasks
      l4GlowBloom(ctx, -w * 0.22, y0 + h * 0.42, s * 0.22, "rgba(110, 246, 240, 0.8)", "rgba(42, 188, 194, 0.3)");
      ctx.fillStyle = AP.c1318;
      ctx.strokeStyle = AP.c1319;
      ctx.lineWidth = 0.9;
      ctx.beginPath();
      ctx.arc(-w * 0.22, y0 + h * 0.48, s * 0.052, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, w * 0.18, y0 + h * 0.44, s * 0.2, "rgba(255, 130, 212, 0.78)", "rgba(196, 62, 148, 0.28)");
      ctx.fillStyle = AP.c1320;
      ctx.strokeStyle = AP.c1321;
      ctx.beginPath();
      ctx.arc(w * 0.18, y0 + h * 0.48, s * 0.048, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Open grimoire in center
      ctx.fillStyle = AP.c1322;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1176, AP.c1323, AP.c1324, AP.c1285, 1.5);
      // Crimson & gold draped altar runner over top and front
      ctx.fillStyle = AP.c1325;
      ctx.fillRect(-w * 0.16, y0, w * 0.32, h + wallH * 0.85);
      ctx.strokeStyle = AP.c1326;
      ctx.lineWidth = 1.0;
      ctx.strokeRect(-w * 0.13, y0 + 1, w * 0.26, h + wallH * 0.78);
      // Golden chalice & twin lit altar candles
      ctx.fillStyle = AP.c1327;
      ctx.beginPath();
      ctx.arc(0, y0 + h * 0.48, s * 0.042, 0, Math.PI * 2);
      ctx.fill();
      for (const cx of [-w * 0.34, w * 0.34]) {
        ctx.fillStyle = AP.c1328;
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
      l4Box34(ctx, s * 0.02, -s * 0.26, s * 0.32, s * 0.26, s * 0.18, AP.c1329, AP.c1330, AP.c1331, AP.c1215, 1);
      ctx.strokeStyle = AP.c1332;
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.moveTo(s * 0.04, -s * 0.24); ctx.lineTo(s * 0.32, -s * 0.02);
      ctx.stroke();
      // Two iron-hooped 3/4 oak barrels
      l4Cylinder34(ctx, -s * 0.18, -s * 0.06, s * 0.14, s * 0.24, [AP.c1333, AP.c1334, AP.c1335], AP.c1229, AP.c1117, [0.24, 0.76], AP.c1336, AP.c878);
      l4Cylinder34(ctx, s * 0.02, s * 0.14, s * 0.14, s * 0.24, [AP.c1333, AP.c1334, AP.c1335], AP.c1229, AP.c1117, [0.24, 0.76], AP.c1336, AP.c878);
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
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.18, [AP.c1337, AP.c1338, AP.c1339], AP.c1340, AP.c1341, [0.55], AP.c1342, AP.c390);
      // Glowing cyan holographic projection & concentric rings
      l4GlowBloom(ctx, 0, -s * 0.06, r * 1.45, "rgba(110, 248, 255, 0.85)", "rgba(38, 190, 224, 0.34)");
      ctx.strokeStyle = AP.c1343;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1344, AP.c1345, AP.c1346, AP.c390, 2);
      l4MetalPanel(ctx, -w * 0.44, y0 + 3, w * 0.88, h - 6, AP.c1347, AP.c1348, AP.c1349);
      l4GlowBloom(ctx, 0, y0 + h * 0.45, w * 0.36, "rgba(96, 236, 248, 0.55)", "rgba(38, 168, 200, 0.18)");
      // Amber warning indicator on front panel
      ctx.fillStyle = AP.c1350;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1351, AP.c1352, AP.c1353, AP.c1354, 7);
      // Glowing frosted stasis glass canopy
      const cg = ctx.createLinearGradient(-w * 0.3, y0, w * 0.3, y0 + h);
      cg.addColorStop(0, AP.c1355);
      cg.addColorStop(0.5, AP.c1356);
      cg.addColorStop(1, AP.c1357);
      ctx.fillStyle = cg;
      ctx.strokeStyle = AP.c1358;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1359, AP.c1360, AP.c1361, AP.c1362, 2);
      // Yellow hazard chevron band across center
      ctx.fillStyle = AP.c1363;
      ctx.fillRect(-w * 0.18, y0, w * 0.36, h + wallH);
      ctx.strokeStyle = AP.c1364;
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(0, y0); ctx.lineTo(0, y0 + h + wallH);
      ctx.stroke();
      // Green pressure-seal LED
      ctx.fillStyle = AP.c1365;
      ctx.beginPath();
      ctx.arc(w * 0.34, y0 + h + wallH * 0.45, 2.4, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, w * 0.34, y0 + h + wallH * 0.45, s * 0.14, "rgba(110, 255, 168, 0.72)", "rgba(40, 196, 108, 0.22)");
    },
  },
  ...TIER3_INTERIOR_ASSETS_EXTRA,
];
