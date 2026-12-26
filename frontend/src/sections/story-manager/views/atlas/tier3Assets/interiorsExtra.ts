import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import { type Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4ContactShadow, l4Cylinder34, l4GlowBloom, l4MetalPanel } from "./level4Primitives";

export const TIER3_INTERIOR_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
{
    id: "int_reactor_core",
    name: "Engine Room Reactor",
    category: "interiors",
    domain: "interior",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.26, [AP.c1366, AP.c1367, AP.c235], AP.c1368, AP.c1369, [0.3, 0.72], AP.c1370, AP.c390);
      // Blazing cyan plasma containment core
      l4GlowBloom(ctx, 0, -s * 0.09, r * 1.48, "rgba(128, 252, 255, 0.92)", "rgba(42, 198, 232, 0.42)");
      ctx.fillStyle = AP.c1371;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1372, AP.c1373, AP.c1374, AP.c1375, 4);
      // Padded teal medical mattress
      ctx.fillStyle = AP.c1376;
      ctx.beginPath();
      ctx.roundRect(-w * 0.38, y0 + h * 0.14, w * 0.76, h * 0.72, 3);
      ctx.fill();
      // Overarching holographic diagnostic scanner arch
      l4Box34(ctx, -w * 0.54, y0 + h * 0.36, w * 1.08, h * 0.14, 5, AP.c1377, AP.c1378, AP.c1379, AP.c1380, 2);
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1381, AP.c1382, AP.c1383, AP.c1384, 1.5);
      // Front rack blades & glowing emerald/cyan activity LEDs
      for (let i = 0; i < 4; i++) {
        const by = y0 + h + 3 + i * (wallH * 0.22);
        ctx.fillStyle = AP.c1385;
        ctx.fillRect(-w * 0.42, by, w * 0.84, wallH * 0.15);
        ctx.fillStyle = i % 2 === 0 ? AP.c1365 : AP.c1386;
        ctx.fillRect(-w * 0.36, by + 1, 3.2, 2.4);
        ctx.fillStyle = AP.c1386;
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
          l4Box34(ctx, cx - s * 0.06, cy, s * 0.12, s * 0.07, 3, AP.c1387, AP.c1388, AP.c1389, AP.c1390, 2);
        }
      }
      // Sleek rounded conference table
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1391, AP.c1392, AP.c1393, AP.c1394, 8);
      // Brushed-steel central media spine
      l4MetalPanel(ctx, -w * 0.3, y0 + h * 0.36, w * 0.6, h * 0.28, AP.c1395, AP.c1396);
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
      l4Box34(ctx, -s * 0.38, -s * 0.36, s * 0.76, s * 0.24, wallH, AP.c1397, AP.c1398, AP.c1399, AP.c1400, 3);
      // Vertical chaise wing
      l4Box34(ctx, -s * 0.38, -s * 0.14, s * 0.26, s * 0.44, wallH, AP.c1397, AP.c1398, AP.c1399, AP.c1400, 3);
      // Raised plush backrest cushions
      l4Box34(ctx, -s * 0.38, -s * 0.4, s * 0.76, s * 0.09, 4, AP.c1401, AP.c1402, AP.c1403, AP.c1400, 2);
      // Warm ochre accent throw pillows
      ctx.fillStyle = AP.c1404;
      ctx.strokeStyle = AP.c1405;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1406, AP.c1407, AP.c1408, AP.c1409, 1.5);
      // Recessed stainless sink basin
      ctx.fillStyle = AP.c1410;
      ctx.strokeStyle = AP.c1411;
      ctx.lineWidth = 0.9;
      ctx.fillRect(-w * 0.4, y0 + h * 0.22, w * 0.24, h * 0.56);
      ctx.strokeRect(-w * 0.4, y0 + h * 0.22, w * 0.24, h * 0.56);
      // Glowing sample vials & cabinet doors
      ctx.fillStyle = AP.c1412;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1413, AP.c1414, AP.c572, AP.c1415, 1.5);
      // Recessed oven door on front face
      ctx.fillStyle = AP.c1416;
      ctx.fillRect(-w * 0.36, y0 + h + 4, w * 0.72, wallH - 7);
      // 4 dark cast-iron burners (one lit with warm glow)
      for (const [bx, by, lit] of [
        [-w * 0.24, y0 + h * 0.32, false],
        [w * 0.24, y0 + h * 0.32, true],
        [-w * 0.24, y0 + h * 0.72, false],
        [w * 0.24, y0 + h * 0.72, false],
      ] as const) {
        ctx.fillStyle = AP.c1140;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1417, AP.c1418, AP.c1419, AP.c1420, 2);
      // Louvered intake vents on front face
      ctx.strokeStyle = AP.c1421;
      ctx.lineWidth = 1.2;
      for (let i = 0; i < 3; i++) {
        const vy = y0 + h + 4 + i * (wallH * 0.24);
        ctx.beginPath();
        ctx.moveTo(-w * 0.38, vy); ctx.lineTo(w * 0.14, vy);
        ctx.stroke();
      }
      // Cylindrical exhaust muffler on top-right
      l4Cylinder34(ctx, w * 0.28, y0 + h * 0.34, s * 0.08, s * 0.16, [AP.c1422, AP.c1423, AP.c1424], AP.c1425, AP.c1140, [], AP.c1415, AP.c1426);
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
          bg.addColorStop(0, AP.c206);
          bg.addColorStop(1, AP.c1427);
          ctx.fillStyle = bg;
          ctx.strokeStyle = AP.c1428;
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
      l4Box34(ctx, -r * 0.56, -r * 0.54, s * 0.09, r, 4, AP.c1251, AP.c1252, AP.c1226, AP.c1215, 1);
      // Brass doorknob
      ctx.fillStyle = AP.c1429;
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
      ctx.fillStyle = AP.c684;
      ctx.strokeStyle = AP.c1430;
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
        ctx.strokeStyle = AP.c1431;
        ctx.lineWidth = 0.85;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.arc(0, 0, r * 0.92, a0, a1);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
      }
      l4Cylinder34(ctx, 0, -2, r * 0.22, s * 0.16, [AP.c1432, AP.c1433, AP.c1434], AP.c1435, AP.c959, [], AP.c1309, AP.c1244);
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1436, AP.c1437, AP.c1250, AP.c1225, 1.5);
      // Unrolled parchment map scroll
      ctx.fillStyle = AP.c1438;
      ctx.strokeStyle = AP.c1439;
      ctx.lineWidth = 0.85;
      ctx.fillRect(-w * 0.34, y0 + h * 0.16, w * 0.52, h * 0.68);
      ctx.strokeRect(-w * 0.34, y0 + h * 0.16, w * 0.52, h * 0.68);
      // Ink pots & warm brass desk lamp
      for (const [dx, col] of [[w * 0.24, AP.c1440], [w * 0.34, AP.c1441]] as const) {
        ctx.fillStyle = col;
        ctx.beginPath();
        ctx.arc(dx, y0 + h * 0.64, s * 0.032, 0, Math.PI * 2);
        ctx.fill();
      }
      ctx.fillStyle = AP.c1442;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1443, AP.c1222, AP.c1444, AP.c1225, 2);
      // Recessed parchment relief map
      ctx.fillStyle = AP.c1445;
      ctx.strokeStyle = AP.c1446;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-w * 0.42, y0 + h * 0.12, w * 0.84, h * 0.76);
      ctx.strokeRect(-w * 0.42, y0 + h * 0.12, w * 0.84, h * 0.76);
      // Tactical painted faction tokens
      for (const [tx, ty, col] of [
        [-w * 0.2, y0 + h * 0.4, AP.c1447],
        [-w * 0.08, y0 + h * 0.58, AP.c1447],
        [w * 0.18, y0 + h * 0.38, AP.c1448],
        [w * 0.24, y0 + h * 0.62, AP.c1449],
      ] as const) {
        ctx.fillStyle = col;
        ctx.strokeStyle = AP.c993;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1450, AP.c1451, AP.c1452, AP.c1225, 1.5);
      // Gleaming steel swords & polearms racked upright
      for (let i = 0; i < 5; i++) {
        const x = -w * 0.36 + i * (w * 0.18);
        ctx.strokeStyle = AP.c1453;
        ctx.lineWidth = 1.8;
        ctx.beginPath();
        ctx.moveTo(x, y0 - s * 0.12);
        ctx.lineTo(x, y0 + h + wallH * 0.78);
        ctx.stroke();
        // Crossguard
        ctx.strokeStyle = AP.c1454;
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
      ctx.fillStyle = AP.c1455;
      ctx.strokeStyle = AP.c1456;
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.ellipse(0, 4, r * 1.08, r * 0.72, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      const sg = ctx.createLinearGradient(-r, -r * 0.6, r, r * 0.6);
      sg.addColorStop(0, AP.c1234);
      sg.addColorStop(1, AP.c1457);
      ctx.fillStyle = sg;
      ctx.beginPath();
      ctx.ellipse(0, 0, r * 1.05, r * 0.68, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Sculpted gilded concert harp silhouette + strings
      ctx.fillStyle = AP.c1458;
      ctx.strokeStyle = AP.c1459;
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.moveTo(-r * 0.24, r * 0.26);
      ctx.lineTo(-r * 0.24, -r * 0.48);
      ctx.quadraticCurveTo(r * 0.14, -r * 0.34, r * 0.26, r * 0.26);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.strokeStyle = AP.c1460;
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
      ctx.strokeStyle = AP.c1126;
      ctx.lineWidth = 1.0;
      for (let y = -h * 0.44; y <= h * 0.44; y += Math.max(3, h * 0.12)) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.55, y); ctx.lineTo(-w * 0.49, y);
        ctx.moveTo(w * 0.49, y); ctx.lineTo(w * 0.55, y);
        ctx.stroke();
      }
      const rg = ctx.createLinearGradient(-w * 0.5, -h * 0.5, w * 0.5, h * 0.5);
      rg.addColorStop(0, AP.c1461);
      rg.addColorStop(1, AP.c1462);
      ctx.fillStyle = rg;
      ctx.strokeStyle = AP.c1463;
      ctx.lineWidth = 1.2;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      // Layered ochre-gold & indigo tapestry border
      ctx.strokeStyle = AP.c1464;
      ctx.lineWidth = 1.4;
      ctx.strokeRect(-w * 0.41, -h * 0.39, w * 0.82, h * 0.78);
      ctx.fillStyle = AP.c1465;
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1466, AP.c1467, AP.c1468, AP.c1469, 2);
      // Circular cast-iron burner plates on top
      ctx.strokeStyle = AP.c1470;
      ctx.lineWidth = 1.1;
      for (const bx of [-w * 0.22, w * 0.22]) {
        ctx.fillStyle = AP.c1471;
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
      ctx.fillStyle = AP.c1472;
      ctx.fillRect(fx, fy, fw, fh);
      ctx.fillStyle = AP.c1473;
      ctx.fillRect(fx + fw * 0.18, fy + fh * 0.22, fw * 0.64, fh * 0.56);
      // Cast-iron firebox grate bars
      ctx.strokeStyle = AP.c1474;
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
      l4Cylinder34(ctx, 0, y0 - s * 0.06, w * 0.16, s * 0.24, [AP.c1415, AP.c1475, AP.c1476], AP.c1477, AP.c1478, [0.45], AP.c1470, AP.c1479);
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
      l4Box34(ctx, -w * 0.5, y0, w, h, wallH, AP.c1480, AP.c1481, AP.c1482, AP.c1262, 1.5);
      // Cubby grid on front face packed with bottle bottoms & corks
      const cols = 6;
      const rows = 2;
      const cw = (w * 0.86) / cols;
      const rh = (wallH * 0.76) / rows;
      for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
          const cx = -w * 0.43 + (c + 0.5) * cw;
          const cy = y0 + h + 4 + (r + 0.5) * rh;
          ctx.fillStyle = (r + c) % 3 === 0 ? AP.c1483 : AP.c1484;
          ctx.strokeStyle = AP.c016;
          ctx.lineWidth = 0.7;
          ctx.beginPath();
          ctx.arc(cx, cy, Math.min(cw, rh) * 0.36, 0, Math.PI * 2);
          ctx.fill();
          ctx.stroke();
          ctx.fillStyle = AP.c1485;
          ctx.beginPath();
          ctx.arc(cx, cy, Math.min(cw, rh) * 0.14, 0, Math.PI * 2);
          ctx.fill();
        }
      }
      // Small vintage oak wine cask resting on top
      l4Cylinder34(ctx, w * 0.24, y0 + h * 0.35, s * 0.08, s * 0.12, [AP.c1333, AP.c1334, AP.c1335], AP.c1229, AP.c1117, [0.35, 0.75], AP.c1336, AP.c878);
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
        sg.addColorStop(0, AP.c1486);
        sg.addColorStop(0.65, AP.c1487);
        sg.addColorStop(1, AP.c1488);
        ctx.fillStyle = sg;
        ctx.strokeStyle = AP.c1489;
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        if (open) {
          // Open sack mouth showing golden wheat grain
          ctx.fillStyle = AP.c1490;
          ctx.strokeStyle = AP.c1491;
          ctx.lineWidth = 0.8;
          ctx.beginPath();
          ctx.ellipse(cx, cy - ry * 0.36, rx * 0.62, ry * 0.36, 0, 0, Math.PI * 2);
          ctx.fill();
          ctx.stroke();
        } else {
          // Twine-cinched top tie
          ctx.strokeStyle = AP.c1492;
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
      l4Box34(ctx, -w * 0.53, y0 - 2, w * 1.06, h + 2, 4, AP.c1493, AP.c1279, AP.c1494, AP.c878, 1.5);
      // Tall carved oak cabinet body
      l4Box34(ctx, -w * 0.5, y0 + 2, w, h, wallH, AP.c1495, AP.c1270, AP.c1333, AP.c878, 1.5);
      // Double recessed front doors with vertical seam & brass ring pulls
      const dy = y0 + h + 6;
      const dh = wallH - 10;
      ctx.fillStyle = AP.c1496;
      ctx.strokeStyle = AP.c796;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-w * 0.42, dy, w * 0.38, dh);
      ctx.strokeRect(-w * 0.42, dy, w * 0.38, dh);
      ctx.fillRect(w * 0.04, dy, w * 0.38, dh);
      ctx.strokeRect(w * 0.04, dy, w * 0.38, dh);
      // Brass ring handles
      ctx.fillStyle = AP.c1497;
      for (const hx of [-w * 0.09, w * 0.09]) {
        ctx.beginPath();
        ctx.arc(hx, dy + dh * 0.5, 2.1, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
];
