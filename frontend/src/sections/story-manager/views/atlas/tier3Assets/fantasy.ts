import type { Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4CastShadowRect,
  l4ContactShadow,
  l4Cylinder34,
  l4Dome34,
  l4GlowBloom,
  l4OctagonFountain34,
  l4PitchedBuilding34,
  l4StoneBridge34,
  l4TimberBridge34,
  l4WoodPlanks,
} from "./level4Primitives";

/* ============================================================================
   Tier 3 Fantasy Procedural Library — 40 Level 4 3/4 Assets
   Pure Canvas 2D procedural 3/4 craft: timber facades, glowing windows,
   shingled roofs, stone keeps, ships, arcane spires, bridges & props.
============================================================================ */

function drawStoneCobbleYard(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
): void {
  ctx.save();
  const g = ctx.createLinearGradient(x, y, x + w, y + h);
  g.addColorStop(0, "#b8ab95");
  g.addColorStop(1, "#8f826d");
  ctx.fillStyle = g;
  ctx.fillRect(x, y, w, h);
  ctx.strokeStyle = "rgba(38, 28, 20, 0.28)";
  ctx.lineWidth = 0.85;
  const step = Math.max(4, Math.min(w, h) * 0.22);
  for (let sy = y + step; sy < y + h; sy += step) {
    ctx.beginPath();
    ctx.moveTo(x, sy);
    ctx.lineTo(x + w, sy);
    ctx.stroke();
  }
  ctx.strokeStyle = "#241b13";
  ctx.lineWidth = 1.1;
  ctx.strokeRect(x, y, w, h);
  ctx.restore();
}

function drawWoodenShipHull(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  hullLight: string,
  hullDark: string,
  deckColor: string,
): void {
  ctx.save();
  // Water wake & contact shadow
  ctx.strokeStyle = "rgba(215, 242, 248, 0.36)";
  ctx.lineWidth = 1.2;
  ctx.beginPath();
  ctx.ellipse(0, ry * 0.12, rx * 1.12, ry * 1.25, 0, 0, Math.PI * 2);
  ctx.stroke();
  l4ContactShadow(ctx, rx * 0.06, ry * 0.36, rx * 1.04, ry * 0.86, 0.44);

  // 3/4 lower shaded hull side
  ctx.fillStyle = hullDark;
  ctx.beginPath();
  ctx.moveTo(-rx, ry * 0.18);
  ctx.quadraticCurveTo(0, ry * 1.32, rx, ry * 0.18);
  ctx.quadraticCurveTo(0, ry * 0.72, -rx, ry * 0.18);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = "#180f0a";
  ctx.lineWidth = 1.3;
  ctx.stroke();

  // Upper gunwale / deck hull
  const hg = ctx.createLinearGradient(0, -ry, 0, ry);
  hg.addColorStop(0, hullLight);
  hg.addColorStop(1, hullDark);
  ctx.fillStyle = hg;
  ctx.beginPath();
  ctx.moveTo(-rx, 0);
  ctx.quadraticCurveTo(0, -ry * 1.06, rx, 0);
  ctx.quadraticCurveTo(0, ry * 1.06, -rx, 0);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = "#180f0a";
  ctx.lineWidth = 1.4;
  ctx.stroke();

  // Recessed timber deck planks
  ctx.fillStyle = deckColor;
  ctx.beginPath();
  ctx.moveTo(-rx * 0.82, 0);
  ctx.quadraticCurveTo(0, -ry * 0.74, rx * 0.82, 0);
  ctx.quadraticCurveTo(0, ry * 0.74, -rx * 0.82, 0);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = "rgba(26, 15, 8, 0.38)";
  ctx.lineWidth = 0.8;
  for (let i = -2; i <= 2; i++) {
    const py = i * ry * 0.22;
    ctx.beginPath();
    ctx.moveTo(-rx * 0.64, py);
    ctx.lineTo(rx * 0.64, py);
    ctx.stroke();
  }
  ctx.restore();
}

export const TIER3_FANTASY_ASSETS: readonly Tier3AssetSpec[] = [
  {
    id: "fan_courtyard_inn",
    name: "L-Shaped Courtyard Inn",
    category: "fantasy",
    domain: "building",
    footprintM: [24, 18],
    draw: (ctx, s, rng) => {
      // Cobblestone courtyard with well & lantern glow
      drawStoneCobbleYard(ctx, -s * 0.42, -s * 0.02, s * 0.42, s * 0.36);
      l4Cylinder34(
        ctx,
        -s * 0.24,
        s * 0.16,
        s * 0.065,
        s * 0.06,
        ["#7b7265", "#b2a692", "#5c5347"],
        "#cfc3af",
        "#386878",
      );
      // North main wing (terracotta)
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.28, s * 0.13, "terracotta", true, {
        facadeColor: "#cbb79a",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // East L-wing
      l4PitchedBuilding34(ctx, -s * 0.02, -s * 0.1, s * 0.44, s * 0.34, s * 0.13, "terracotta", false, {
        facadeColor: "#c2ae92",
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Warm tavern sign lantern glow at entrance
      l4GlowBloom(ctx, -s * 0.06, s * 0.16, s * 0.14, "rgba(255,222,132,0.7)", "rgba(255,140,42,0.22)");
    },
  },
  {
    id: "fan_cross_guildhall",
    name: "Cross-Transept Guildhall",
    category: "fantasy",
    domain: "civic",
    footprintM: [26, 22],
    draw: (ctx, s, rng) => {
      // Stone plinth
      l4Box34(ctx, -s * 0.46, -s * 0.24, s * 0.92, s * 0.44, s * 0.08, "#b7ab97", "#8a7e6b", "#6c6253");
      // East-West nave
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.22, s * 0.88, s * 0.34, s * 0.14, "slate", true, {
        facadeColor: "#c9bea9",
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // North-South transept
      l4PitchedBuilding34(ctx, -s * 0.17, -s * 0.38, s * 0.34, s * 0.64, s * 0.15, "slate", false, {
        facadeColor: "#d2c7b3",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Copper cupola lantern at crossing
      l4Dome34(ctx, 0, -s * 0.08, s * 0.11, s * 0.05, ["#92cbb7", "#599280", "#2d5549"], 8);
      l4GlowBloom(ctx, 0, -s * 0.08, s * 0.12, "rgba(255,228,150,0.45)", "rgba(255,160,60,0.12)");
    },
  },
  {
    id: "fan_merchant_rowhouses",
    name: "3-Unit Merchant Rowhouses",
    category: "fantasy",
    domain: "building",
    footprintM: [26, 12],
    draw: (ctx, s, rng) => {
      const w = s * 0.29;
      l4PitchedBuilding34(ctx, -w * 1.5, -s * 0.26, w, s * 0.34, s * 0.14, "terracotta", false, {
        facadeColor: "#cdb99b",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      l4PitchedBuilding34(ctx, -w * 0.5, -s * 0.32, w, s * 0.4, s * 0.16, "slate", false, {
        facadeColor: "#bfb4a0",
        timberFrame: true,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, w * 0.5, -s * 0.24, w, s * 0.32, s * 0.13, "ochre", false, {
        facadeColor: "#d3c0a0",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
    },
  },
  {
    id: "fan_thatched_cottage",
    name: "Thatched Peasant Cottage",
    category: "fantasy",
    domain: "building",
    footprintM: [12, 8],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.36, -s * 0.26, s * 0.72, s * 0.34, s * 0.15, "thatch", true, {
        facadeColor: "#c8b596",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Woodpile beside cottage
      l4Box34(ctx, -s * 0.44, s * 0.04, s * 0.12, s * 0.1, s * 0.06, "#9c6d3e", "#6d4825", "#4c3118");
    },
  },
  {
    id: "fan_timber_warehouse",
    name: "Timber Harbor Warehouse",
    category: "fantasy",
    domain: "building",
    footprintM: [18, 10],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.42, -s * 0.28, s * 0.84, s * 0.36, s * 0.15, "ochre", true, {
        facadeColor: "#9c7b58",
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Loading hoist boom & crate stack
      l4Box34(ctx, -s * 0.06, s * 0.16, s * 0.12, s * 0.12, s * 0.07, "#b6844e", "#875c32", "#5e3d1e");
      ctx.save();
      ctx.strokeStyle = "#1b120b";
      ctx.lineWidth = 3.2;
      ctx.beginPath();
      ctx.moveTo(0, s * 0.06);
      ctx.lineTo(0, s * 0.26);
      ctx.stroke();
      ctx.strokeStyle = "#b58550";
      ctx.lineWidth = 1.6;
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "fan_stone_keep",
    name: "Crenellated Stone Keep",
    category: "fantasy",
    domain: "fortification",
    footprintM: [18, 18],
    draw: (ctx, s) => {
      // Main cylindrical stone tower body
      l4Cylinder34(
        ctx,
        0,
        s * 0.04,
        s * 0.34,
        s * 0.32,
        ["#7a7060", "#b8ac98", "#585044"],
        "#cfc3ad",
        "#948875",
        [0.45, 0.85],
        "#5d5448",
      );
      // Battlement merlons around top rim
      const r = s * 0.34;
      const topY = s * 0.04 - s * 0.16;
      for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        const mx = Math.cos(a) * r * 0.88;
        const my = topY + Math.sin(a) * r * 0.36;
        l4Box34(ctx, mx - s * 0.045, my - s * 0.03, s * 0.09, s * 0.06, s * 0.045, "#dcd0ba", "#aba08c", "#746b5c");
      }
      // Central watch turret & heraldic banner
      l4Cylinder34(
        ctx,
        0,
        topY - s * 0.04,
        s * 0.12,
        s * 0.14,
        ["#847a6a", "#c6baa5", "#60584b"],
        "#dcd0ba",
        "#a89c88",
      );
      ctx.save();
      ctx.strokeStyle = "#221810";
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      ctx.moveTo(0, topY - s * 0.11);
      ctx.lineTo(0, topY - s * 0.32);
      ctx.stroke();
      ctx.fillStyle = "#b84434";
      ctx.beginPath();
      ctx.moveTo(0, topY - s * 0.31);
      ctx.lineTo(s * 0.22, topY - s * 0.25);
      ctx.lineTo(s * 0.16, topY - s * 0.2);
      ctx.lineTo(s * 0.22, topY - s * 0.15);
      ctx.lineTo(0, topY - s * 0.18);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "fan_gatehouse_twin",
    name: "Twin-Turret Gatehouse",
    category: "fantasy",
    domain: "fortification",
    footprintM: [18, 8],
    draw: (ctx, s) => {
      // Central stone arch bridge
      l4Box34(ctx, -s * 0.32, -s * 0.16, s * 0.64, s * 0.22, s * 0.22, "#c8bca6", "#9a8e7a", "#726859");
      // Dark arched portcullis opening
      ctx.save();
      ctx.fillStyle = "#1c1613";
      ctx.beginPath();
      ctx.arc(0, s * 0.16, s * 0.1, Math.PI, 0);
      ctx.lineTo(s * 0.1, s * 0.28);
      ctx.lineTo(-s * 0.1, s * 0.28);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = "#3f3830";
      ctx.lineWidth = 1.1;
      for (let gx = -s * 0.06; gx <= s * 0.06; gx += s * 0.04) {
        ctx.beginPath();
        ctx.moveTo(gx, s * 0.08);
        ctx.lineTo(gx, s * 0.27);
        ctx.stroke();
      }
      ctx.restore();
      // Twin flanking cylindrical turrets + conical caps
      for (const tx of [-s * 0.32, s * 0.32]) {
        l4Cylinder34(
          ctx,
          tx,
          s * 0.02,
          s * 0.15,
          s * 0.28,
          ["#786e5e", "#bfb39d", "#5c5346"],
          "#d5c9b3",
          "#8f8370",
        );
        l4Dome34(ctx, tx, -s * 0.13, s * 0.145, 0, ["#99a9ba", "#5c6c7c", "#323d4a"], 6);
      }
      // Torch glow flanking the gate
      l4GlowBloom(ctx, -s * 0.14, s * 0.18, s * 0.1, "rgba(255,214,120,0.75)", "rgba(255,120,30,0.22)");
      l4GlowBloom(ctx, s * 0.14, s * 0.18, s * 0.1, "rgba(255,214,120,0.75)", "rgba(255,120,30,0.22)");
    },
  },
  {
    id: "fan_copper_chapel",
    name: "Octagonal Copper Chapel",
    category: "fantasy",
    domain: "civic",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      // Stone drum base
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        s * 0.34,
        s * 0.24,
        ["#847968", "#c8bca6", "#645b4e"],
        "#d8ccb6",
        "#9c907c",
      );
      // Warm stained-glass lancet windows on south face
      for (const wx of [-s * 0.16, 0, s * 0.16]) {
        ctx.save();
        ctx.fillStyle = "#ffcb6e";
        ctx.strokeStyle = "#221810";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.roundRect(wx - s * 0.032, s * 0.06, s * 0.064, s * 0.11, [4, 4, 0, 0]);
        ctx.fill();
        ctx.stroke();
        ctx.restore();
        l4GlowBloom(ctx, wx, s * 0.11, s * 0.09, "rgba(255,222,128,0.5)", "rgba(255,140,45,0.16)");
      }
      // Ribbed verdigris copper dome + gilded finial
      l4Dome34(ctx, 0, -s * 0.05, s * 0.31, s * 0.03, ["#93ccb8", "#58917e", "#2d5548"], 8);
      l4Dome34(ctx, 0, -s * 0.08, s * 0.08, 0, ["#f5dd92", "#cf9e42", "#7a571c"], 0);
    },
  },
  {
    id: "fan_drydock_slipway",
    name: "Timber Drydock Slipway",
    category: "fantasy",
    domain: "maritime",
    footprintM: [14, 18],
    draw: (ctx, s) => {
      // Heavy timber basin walls
      l4Box34(ctx, -s * 0.36, -s * 0.4, s * 0.72, s * 0.74, s * 0.1, "#856241", "#5a4028", "#3e2a19");
      // Sunken wet timber floor
      l4WoodPlanks(ctx, -s * 0.24, -s * 0.32, s * 0.48, s * 0.62, false, "#4b3827", 8);
      // Ship hull under construction inside slipway
      ctx.save();
      ctx.rotate(Math.PI * 0.5);
      drawWoodenShipHull(ctx, s * 0.28, s * 0.14, "#b8844c", "#6e4926", "#cfa46c");
      ctx.restore();
      // Scaffolding ribs
      ctx.save();
      ctx.strokeStyle = "#3a2414";
      ctx.lineWidth = 2.0;
      for (const py of [-s * 0.18, 0, s * 0.18]) {
        ctx.beginPath();
        ctx.moveTo(-s * 0.24, py);
        ctx.lineTo(-s * 0.13, py);
        ctx.moveTo(s * 0.13, py);
        ctx.lineTo(s * 0.24, py);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "fan_canal_watermill",
    name: "Canal Watermill",
    category: "fantasy",
    domain: "building",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      // Foaming millrace water beside wheel
      ctx.save();
      const wg = ctx.createRadialGradient(s * 0.3, s * 0.04, 2, s * 0.3, s * 0.04, s * 0.24);
      wg.addColorStop(0, "rgba(218, 248, 255, 0.78)");
      wg.addColorStop(0.55, "rgba(86, 168, 192, 0.45)");
      wg.addColorStop(1, "rgba(42, 110, 134, 0)");
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(s * 0.3, s * 0.04, s * 0.16, s * 0.28, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
      // Millhouse 3/4 building
      l4PitchedBuilding34(ctx, -s * 0.38, -s * 0.28, s * 0.56, s * 0.42, s * 0.15, "ochre", false, {
        facadeColor: "#baa78e",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Paddle waterwheel
      l4Box34(ctx, s * 0.19, -s * 0.2, s * 0.14, s * 0.38, s * 0.08, "#946238", "#613d20", "#422712");
      ctx.save();
      ctx.strokeStyle = "#22140a";
      ctx.lineWidth = 1.2;
      for (let py = -s * 0.14; py <= s * 0.14; py += s * 0.07) {
        ctx.beginPath();
        ctx.moveTo(s * 0.19, py);
        ctx.lineTo(s * 0.33, py);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "fan_hillside_windmill",
    name: "Stone Windmill",
    category: "fantasy",
    domain: "building",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      l4Cylinder34(
        ctx,
        0,
        s * 0.06,
        s * 0.22,
        s * 0.3,
        ["#867b6a", "#cfc3ae", "#685e4f"],
        "#ded2bc",
        "#a89c88",
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.21, 0, ["#8b6342", "#62432a", "#3a2515"], 6);
      // Sails
      ctx.save();
      ctx.translate(0, -s * 0.06);
      ctx.rotate(-0.42);
      for (let i = 0; i < 4; i++) {
        ctx.rotate(Math.PI * 0.5);
        ctx.fillStyle = "rgba(244, 236, 216, 0.94)";
        ctx.strokeStyle = "#261b12";
        ctx.lineWidth = 1.2;
        ctx.fillRect(s * 0.06, -s * 0.045, s * 0.34, s * 0.09);
        ctx.strokeRect(s * 0.06, -s * 0.045, s * 0.34, s * 0.09);
        ctx.strokeStyle = "rgba(80, 56, 34, 0.45)";
        ctx.lineWidth = 0.8;
        for (let sx = s * 0.13; sx < s * 0.38; sx += s * 0.07) {
          ctx.beginPath();
          ctx.moveTo(sx, -s * 0.045);
          ctx.lineTo(sx, s * 0.045);
          ctx.stroke();
        }
      }
      ctx.restore();
    },
  },
  {
    id: "fan_harbor_lighthouse",
    name: "Harbor Lighthouse",
    category: "fantasy",
    domain: "maritime",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      // Sweeping golden lighthouse beam
      l4GlowBloom(ctx, 0, -s * 0.18, s * 0.54, "rgba(255,232,148,0.68)", "rgba(255,176,68,0.22)");
      // Stone base & striped cylindrical tower
      l4Cylinder34(
        ctx,
        0,
        s * 0.06,
        s * 0.22,
        s * 0.34,
        ["#9b907f", "#ebe1ce", "#7c7263"],
        "#f0e7d4",
        "#b84a36",
        [0.32, 0.68],
        "#b54634",
      );
      // Glowing lantern gallery
      l4Cylinder34(
        ctx,
        0,
        -s * 0.15,
        s * 0.12,
        s * 0.1,
        ["#c48e3a", "#ffe99e", "#a87024"],
        "#546372",
        "#323d48",
      );
      l4Dome34(ctx, 0, -s * 0.21, s * 0.12, 0, ["#82baa4", "#4a7f6d", "#26483d"], 6);
    },
  },
  {
    id: "fan_wizard_tower",
    name: "Arcane Spire Tower",
    category: "fantasy",
    domain: "building",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      // Arcane violet aura
      l4GlowBloom(ctx, 0, -s * 0.18, s * 0.44, "rgba(195,142,255,0.65)", "rgba(116,64,210,0.22)");
      // Tall stone cylinder
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        s * 0.24,
        s * 0.34,
        ["#575166", "#8c849e", "#3b3648"],
        "#a89fba",
        "#685f7a",
        [0.5],
        "#c9a24b",
      );
      // Glowing rune slit window
      ctx.save();
      ctx.fillStyle = "#d9b4ff";
      ctx.fillRect(-s * 0.025, s * 0.04, s * 0.05, s * 0.11);
      ctx.restore();
      // Indigo arcane domed spire + gold orb finial
      l4Dome34(ctx, 0, -s * 0.12, s * 0.25, s * 0.03, ["#8874ba", "#4c3b7a", "#261c46"], 8);
      l4Dome34(ctx, 0, -s * 0.18, s * 0.075, 0, ["#fff2b0", "#e2b24e", "#8f641c"], 0);
    },
  },
  {
    id: "fan_grand_abbey",
    name: "Cloistered Abbey",
    category: "fantasy",
    domain: "civic",
    footprintM: [30, 24],
    draw: (ctx, s, rng) => {
      // Inner cloister herb garth & fountain
      ctx.save();
      ctx.fillStyle = "#5f7d47";
      ctx.fillRect(-s * 0.24, -s * 0.18, s * 0.48, s * 0.36);
      ctx.strokeStyle = "#cfc3ad";
      ctx.lineWidth = 2.0;
      ctx.beginPath();
      ctx.moveTo(-s * 0.24, 0);
      ctx.lineTo(s * 0.24, 0);
      ctx.moveTo(0, -s * 0.18);
      ctx.lineTo(0, s * 0.18);
      ctx.stroke();
      ctx.restore();
      l4OctagonFountain34(ctx, 0, 0, s * 0.09);
      // Four cloister wings
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.18, s * 0.1, "slate", true, {
        facadeColor: "#cbc0ab",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.18, s * 0.19, s * 0.34, s * 0.1, "slate", false, {
        facadeColor: "#c2b6a0",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.25, -s * 0.18, s * 0.19, s * 0.34, s * 0.1, "slate", false, {
        facadeColor: "#c2b6a0",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, -s * 0.44, s * 0.16, s * 0.88, s * 0.16, s * 0.1, "slate", true, {
        facadeColor: "#d0c5b0",
        timberFrame: false,
        litWindows: true,
        rng,
      });
    },
  },
  {
    id: "fan_amphitheater",
    name: "Stone Amphitheater",
    category: "fantasy",
    domain: "civic",
    footprintM: [26, 22],
    draw: (ctx, s) => {
      const r = s * 0.43;
      l4ContactShadow(ctx, s * 0.05, s * 0.12, r * 1.08, r * 0.86, 0.44);
      // 3/4 outer wall elevation
      ctx.save();
      ctx.fillStyle = "#7b7060";
      ctx.strokeStyle = "#1c1510";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.08, r, r * 0.8, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Stepped stone seating tiers
      const tiers = [
        [1.0, "#c8bca6"],
        [0.83, "#b4a790"],
        [0.66, "#d4c8b2"],
        [0.48, "#decba4"],
      ] as const;
      for (const [sc, col] of tiers) {
        ctx.fillStyle = col;
        ctx.beginPath();
        ctx.ellipse(0, -s * 0.02, r * sc, r * sc * 0.78, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      // Radial stair aisles
      ctx.strokeStyle = "rgba(42, 32, 22, 0.42)";
      ctx.lineWidth = 1.1;
      for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(Math.cos(a) * r * 0.48, -s * 0.02 + Math.sin(a) * r * 0.48 * 0.78);
        ctx.lineTo(Math.cos(a) * r, -s * 0.02 + Math.sin(a) * r * 0.78);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "fan_smithy_forge",
    name: "Blacksmith Forge",
    category: "fantasy",
    domain: "building",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.42, -s * 0.28, s * 0.6, s * 0.4, s * 0.14, "rust", false, {
        facadeColor: "#a89882",
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Stone forge hearth + chimney
      l4Box34(ctx, s * 0.16, -s * 0.2, s * 0.24, s * 0.34, s * 0.14, "#7a7068", "#504842", "#3a3430");
      // Glowing molten coals
      ctx.save();
      ctx.fillStyle = "#ff8c2c";
      ctx.beginPath();
      ctx.arc(s * 0.28, -s * 0.03, s * 0.075, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
      l4GlowBloom(ctx, s * 0.28, -s * 0.03, s * 0.24, "rgba(255,212,110,0.88)", "rgba(255,102,24,0.36)");
    },
  },
  {
    id: "fan_timber_stables",
    name: "Livery Stables",
    category: "fantasy",
    domain: "building",
    footprintM: [16, 12],
    draw: (ctx, s, rng) => {
      // Fenced dirt paddock
      ctx.save();
      ctx.fillStyle = "#9c825d";
      ctx.fillRect(-s * 0.4, s * 0.02, s * 0.8, s * 0.32);
      ctx.strokeStyle = "#4a301a";
      ctx.lineWidth = 2.0;
      ctx.strokeRect(-s * 0.4, s * 0.02, s * 0.8, s * 0.32);
      ctx.restore();
      // Timber stable barn
      l4PitchedBuilding34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.28, s * 0.14, "thatch", true, {
        facadeColor: "#a47a4c",
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Water trough
      l4Box34(ctx, -s * 0.16, s * 0.16, s * 0.24, s * 0.09, s * 0.04, "#5da4b4", "#346e7e", "#4e331c");
    },
  },
  {
    id: "fan_noble_manor",
    name: "U-Wing Noble Manor",
    category: "fantasy",
    domain: "building",
    footprintM: [26, 20],
    draw: (ctx, s, rng) => {
      // Paved forecourt
      drawStoneCobbleYard(ctx, -s * 0.2, -s * 0.08, s * 0.4, s * 0.42);
      // Central grand hall
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.24, s * 0.13, "terracotta", true, {
        facadeColor: "#d6cab5",
        timberFrame: false,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Left & right wings
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.1, s * 0.24, s * 0.36, s * 0.12, "terracotta", false, {
        facadeColor: "#cfc3ad",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.2, -s * 0.1, s * 0.24, s * 0.36, s * 0.12, "terracotta", false, {
        facadeColor: "#cfc3ad",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4OctagonFountain34(ctx, 0, s * 0.14, s * 0.08);
    },
  },
  {
    id: "fan_guard_barracks",
    name: "Garrison Barracks",
    category: "fantasy",
    domain: "fortification",
    footprintM: [20, 10],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.45, -s * 0.26, s * 0.9, s * 0.36, s * 0.16, "slate", true, {
        facadeColor: "#b5ab98",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Second chimney on west end
      l4Box34(ctx, -s * 0.32, -s * 0.2, s * 0.09, s * 0.09, s * 0.06, "#887f74", "#5c554d", "#3f3a34");
    },
  },
  {
    id: "fan_stone_watchtower",
    name: "Conical Watchtower",
    category: "fantasy",
    domain: "fortification",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        s * 0.25,
        s * 0.32,
        ["#7b7162", "#c2b6a0", "#5d5448"],
        "#d5c9b3",
        "#948875",
        [0.48],
        "#5c5347",
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.27, s * 0.03, ["#d47a56", "#a84e32", "#682917"], 8);
      l4GlowBloom(ctx, 0, s * 0.08, s * 0.1, "rgba(255,214,120,0.48)", "rgba(255,130,36,0.16)");
    },
  },
  {
    id: "fan_market_stall",
    name: "Striped Market Stall",
    category: "fantasy",
    domain: "prop",
    footprintM: [5, 3],
    draw: (ctx, s, rng) => {
      const w = s * 0.72;
      const h = s * 0.38;
      // Timber counter beneath canopy
      l4Box34(ctx, -w * 0.46, -h * 0.32, w * 0.92, h * 0.72, s * 0.14, "#9a6c3e", "#6d4826", "#4e3218");
      // Striped fabric awning
      const stripeCol = rng() > 0.5 ? "#b54836" : "#3f697e";
      ctx.save();
      ctx.fillStyle = "#f2e7d0";
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.fillStyle = stripeCol;
      const stripes = 5;
      const sw = w / (stripes * 2 - 1);
      for (let i = 0; i < stripes; i++) {
        ctx.fillRect(-w * 0.5 + i * sw * 2, -h * 0.5, sw, h);
      }
      // Subtle 3/4 canopy shadow overhang
      ctx.fillStyle = "rgba(24, 14, 8, 0.22)";
      ctx.fillRect(-w * 0.5, 0, w, h * 0.5);
      ctx.strokeStyle = "#1c120b";
      ctx.lineWidth = 1.3;
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      ctx.restore();
    },
  },
  {
    id: "fan_market_fountain",
    name: "Tiered Plaza Fountain",
    category: "fantasy",
    domain: "civic",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      l4OctagonFountain34(ctx, 0, 0, s * 0.38);
    },
  },
  {
    id: "fan_harbor_pier",
    name: "Timber Harbor Pier",
    category: "fantasy",
    domain: "maritime",
    footprintM: [8, 16],
    draw: (ctx, s, rng) => {
      ctx.save();
      ctx.rotate(Math.PI * 0.5);
      l4TimberBridge34(ctx, s * 0.86, s * 0.44, rng);
      ctx.restore();
      // Mooring bollards
      for (const [bx, by] of [
        [-s * 0.18, -s * 0.36],
        [s * 0.18, -s * 0.36],
        [-s * 0.18, s * 0.36],
        [s * 0.18, s * 0.36],
      ] as const) {
        l4Cylinder34(ctx, bx, by, s * 0.045, s * 0.06, ["#4a3320", "#845d3b", "#352315"], "#9e724a", "#6e4c2e");
      }
    },
  },
  {
    id: "fan_harbor_crane",
    name: "Wooden Dock Crane",
    category: "fantasy",
    domain: "maritime",
    footprintM: [6, 8],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.2, -s * 0.2, s * 0.36, s * 0.32, s * 0.16, "#9c6d40", "#6e4926", "#4c3118");
      l4Cylinder34(ctx, -s * 0.02, -s * 0.08, s * 0.08, s * 0.12, ["#5c3b1e", "#946438", "#3d2612"], "#b07c4a", "#6e4926");
      // Diagonal jib arm & hanging cargo crate
      ctx.save();
      ctx.strokeStyle = "#180f08";
      ctx.lineWidth = 5.4;
      ctx.beginPath();
      ctx.moveTo(-s * 0.02, -s * 0.12);
      ctx.lineTo(s * 0.34, s * 0.24);
      ctx.stroke();
      ctx.strokeStyle = "#c08e54";
      ctx.lineWidth = 2.6;
      ctx.stroke();
      ctx.restore();
      l4Box34(ctx, s * 0.24, s * 0.16, s * 0.16, s * 0.14, s * 0.09, "#c4965c", "#8f6538", "#5f4122");
    },
  },
  {
    id: "fan_cargo_cog",
    name: "Medieval Cargo Cog",
    category: "fantasy",
    domain: "vehicle",
    footprintM: [16, 7],
    draw: (ctx, s) => {
      drawWoodenShipHull(ctx, s * 0.44, s * 0.2, "#9a683a", "#5c3b1e", "#be925e");
      // Aft & fore castles
      l4Box34(ctx, -s * 0.38, -s * 0.12, s * 0.16, s * 0.22, s * 0.08, "#8c5c32", "#5e3c1e", "#422813");
      // Billowing square sail
      ctx.save();
      const sg = ctx.createLinearGradient(-s * 0.06, -s * 0.28, s * 0.1, s * 0.28);
      sg.addColorStop(0, "#faf2df");
      sg.addColorStop(1, "#cbbca0");
      ctx.fillStyle = sg;
      ctx.strokeStyle = "#221810";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(-s * 0.02, -s * 0.3);
      ctx.quadraticCurveTo(s * 0.16, 0, -s * 0.02, s * 0.3);
      ctx.lineTo(-s * 0.08, s * 0.26);
      ctx.quadraticCurveTo(s * 0.06, 0, -s * 0.08, -s * 0.26);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "fan_lateen_sloop",
    name: "Lateen Coastal Sloop",
    category: "fantasy",
    domain: "vehicle",
    footprintM: [13, 5],
    draw: (ctx, s) => {
      drawWoodenShipHull(ctx, s * 0.42, s * 0.16, "#b07c48", "#6d4826", "#d2a874");
      // Swept triangular lateen sail
      ctx.save();
      const sg = ctx.createLinearGradient(-s * 0.1, -s * 0.26, s * 0.2, s * 0.24);
      sg.addColorStop(0, "#fbf3e2");
      sg.addColorStop(1, "#cfc0a4");
      ctx.fillStyle = sg;
      ctx.strokeStyle = "#20160f";
      ctx.lineWidth = 1.35;
      ctx.beginPath();
      ctx.moveTo(-s * 0.08, -s * 0.28);
      ctx.quadraticCurveTo(s * 0.22, -s * 0.02, -s * 0.02, s * 0.24);
      ctx.quadraticCurveTo(-s * 0.12, 0, -s * 0.08, -s * 0.28);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "fan_harbor_skiff",
    name: "Oared Harbor Skiff",
    category: "fantasy",
    domain: "vehicle",
    footprintM: [7, 3],
    draw: (ctx, s) => {
      drawWoodenShipHull(ctx, s * 0.34, s * 0.14, "#b48250", "#704b28", "#cfa26e");
      ctx.save();
      ctx.strokeStyle = "#26190e";
      ctx.lineWidth = 2.0;
      ctx.beginPath();
      ctx.moveTo(-s * 0.02, -s * 0.12);
      ctx.lineTo(-s * 0.14, -s * 0.34);
      ctx.moveTo(-s * 0.02, s * 0.12);
      ctx.lineTo(-s * 0.14, s * 0.34);
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "fan_covered_wagon",
    name: "Merchant Covered Wagon",
    category: "fantasy",
    domain: "vehicle",
    footprintM: [6, 3],
    draw: (ctx, s) => {
      const w = s * 0.62;
      const h = s * 0.32;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.08, 4, 5, 0.38);
      // Wooden wagon bed & wheels
      l4Box34(ctx, -w * 0.48, -h * 0.3, w * 0.96, h * 0.65, s * 0.1, "#8d5e34", "#5c3b1e", "#3e2713");
      // Arched canvas hoop tilt
      ctx.save();
      const cg = ctx.createLinearGradient(0, -h * 0.54, 0, h * 0.34);
      cg.addColorStop(0, "#f5ecd8");
      cg.addColorStop(0.55, "#dfd2b6");
      cg.addColorStop(1, "#ada086");
      ctx.fillStyle = cg;
      ctx.strokeStyle = "#221810";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.roundRect(-w * 0.48, -h * 0.54, w * 0.96, h * 0.88, 6);
      ctx.fill();
      ctx.stroke();
      ctx.strokeStyle = "rgba(56, 42, 26, 0.38)";
      ctx.lineWidth = 1.0;
      for (const rx of [-w * 0.18, 0, w * 0.18]) {
        ctx.beginPath();
        ctx.moveTo(rx, -h * 0.54);
        ctx.lineTo(rx, h * 0.34);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "fan_cargo_crates",
    name: "Harbor Crates & Barrels",
    category: "fantasy",
    domain: "prop",
    footprintM: [4, 3],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.32, -s * 0.22, s * 0.28, s * 0.22, s * 0.14, "#c6965c", "#92673a", "#654424");
      l4Box34(ctx, -s * 0.02, -s * 0.16, s * 0.24, s * 0.2, s * 0.12, "#b4824a", "#7f572e", "#583a1d");
      l4Cylinder34(
        ctx,
        s * 0.2,
        s * 0.12,
        s * 0.13,
        s * 0.18,
        ["#6a4424", "#a87442", "#4e3018"],
        "#bd8852",
        "#8a5d32",
        [0.3, 0.72],
        "#2a2d32",
      );
    },
  },
  {
    id: "fan_curtain_wall_seg",
    name: "Fortified Curtain Wall",
    category: "fantasy",
    domain: "fortification",
    footprintM: [16, 4],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.46, -s * 0.14, s * 0.92, s * 0.22, s * 0.18, "#cfc3ad", "#a49882", "#746b5c");
      // Battlement merlons along north parapet
      for (let i = 0; i < 5; i++) {
        const mx = -s * 0.44 + i * s * 0.19;
        l4Box34(ctx, mx, -s * 0.16, s * 0.12, s * 0.08, s * 0.05, "#e0d5c0", "#b6aa94", "#827868");
      }
    },
  },
  {
    id: "fan_waystone_arch",
    name: "Runed Waystone Arch",
    category: "fantasy",
    domain: "prop",
    footprintM: [6, 4],
    draw: (ctx, s) => {
      l4GlowBloom(ctx, 0, -s * 0.02, s * 0.38, "rgba(128,242,255,0.72)", "rgba(52,188,220,0.24)");
      l4Box34(ctx, -s * 0.34, -s * 0.18, s * 0.18, s * 0.24, s * 0.2, "#aca496", "#7f786c", "#58524a");
      l4Box34(ctx, s * 0.16, -s * 0.18, s * 0.18, s * 0.24, s * 0.2, "#aca496", "#7f786c", "#58524a");
      l4Box34(ctx, -s * 0.38, -s * 0.22, s * 0.76, s * 0.16, s * 0.09, "#c4bcb0", "#948c80", "#6c655c");
      // Glowing rune sigil on lintel
      ctx.save();
      ctx.fillStyle = "#8ef6ff";
      ctx.beginPath();
      ctx.arc(0, -s * 0.14, s * 0.055, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
    },
  },
  {
    id: "fan_windmill",
    name: "Timber Windmill",
    category: "fantasy",
    domain: "building",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      l4Cylinder34(
        ctx,
        0,
        s * 0.06,
        s * 0.22,
        s * 0.28,
        ["#6a4424", "#ad7846", "#4e3018"],
        "#c28d58",
        "#8a5d32",
        [0.45],
        "#3d2614",
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.22, 0, ["#c6a364", "#96743c", "#5e4620"], 6);
      ctx.save();
      ctx.translate(0, -s * 0.04);
      ctx.rotate(0.35);
      for (let i = 0; i < 4; i++) {
        ctx.rotate(Math.PI * 0.5);
        ctx.fillStyle = "#efe4cb";
        ctx.strokeStyle = "#261a10";
        ctx.lineWidth = 1.2;
        ctx.fillRect(s * 0.05, -s * 0.04, s * 0.34, s * 0.08);
        ctx.strokeRect(s * 0.05, -s * 0.04, s * 0.34, s * 0.08);
      }
      ctx.restore();
    },
  },
  {
    id: "fan_alchemist_tower",
    name: "Alchemist Spire",
    category: "fantasy",
    domain: "civic",
    footprintM: [9, 9],
    draw: (ctx, s) => {
      l4GlowBloom(ctx, 0, -s * 0.14, s * 0.4, "rgba(116,245,196,0.62)", "rgba(42,186,142,0.22)");
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        s * 0.25,
        s * 0.3,
        ["#486064", "#78989c", "#324548"],
        "#94b4b8",
        "#4d686c",
        [0.5],
        "#c8964e",
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.25, s * 0.02, ["#8fd4ba", "#4c8878", "#274e45"], 8);
      // Brass astrolabe ring finial
      l4Dome34(ctx, 0, -s * 0.16, s * 0.085, 0, ["#f5d98a", "#c8964e", "#765322"], 0);
    },
  },
  {
    id: "fan_fountain_plaza",
    name: "Carved Fountain Basin",
    category: "fantasy",
    domain: "civic",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      drawStoneCobbleYard(ctx, -s * 0.42, -s * 0.42, s * 0.84, s * 0.84);
      l4OctagonFountain34(ctx, 0, 0, s * 0.34);
    },
  },
  {
    id: "fan_crossroads_post",
    name: "Crossroads Signpost",
    category: "fantasy",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      l4ContactShadow(ctx, s * 0.04, s * 0.22, s * 0.24, s * 0.12, 0.42);
      l4Cylinder34(ctx, 0, s * 0.04, s * 0.075, s * 0.36, ["#5a381d", "#9a683a", "#3e2613"], "#b4804c", "#744c28");
      // Directional wooden signboards
      l4Box34(ctx, -s * 0.36, -s * 0.18, s * 0.42, s * 0.11, s * 0.04, "#c4965c", "#966c3e", "#634322");
      l4Box34(ctx, -s * 0.04, -s * 0.04, s * 0.4, s * 0.11, s * 0.04, "#cfa46c", "#9c7242", "#684624");
      // Hanging warm lantern
      l4GlowBloom(ctx, s * 0.26, s * 0.04, s * 0.18, "rgba(255,226,136,0.82)", "rgba(255,140,40,0.28)");
    },
  },
  {
    id: "fan_siege_trebuchet",
    name: "Siege Trebuchet",
    category: "fantasy",
    domain: "fortification",
    footprintM: [11, 7],
    draw: (ctx, s) => {
      // Heavy timber A-frame base
      l4Box34(ctx, -s * 0.4, -s * 0.22, s * 0.8, s * 0.4, s * 0.12, "#8e6036", "#5e3c1f", "#3e2612");
      // Counterweight box
      l4Box34(ctx, -s * 0.36, -s * 0.14, s * 0.22, s * 0.24, s * 0.16, "#9e9280", "#6e6558", "#484138");
      // Throwing arm
      ctx.save();
      ctx.strokeStyle = "#180f08";
      ctx.lineWidth = 5.4;
      ctx.beginPath();
      ctx.moveTo(-s * 0.28, -s * 0.02);
      ctx.lineTo(s * 0.44, -s * 0.02);
      ctx.stroke();
      ctx.strokeStyle = "#d4a46a";
      ctx.lineWidth = 2.6;
      ctx.stroke();
      // Sling stone
      ctx.fillStyle = "#b8ae9c";
      ctx.strokeStyle = "#1a1410";
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.arc(s * 0.44, -s * 0.02, s * 0.055, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  /* --- 4 Brand-New Level 4 Fantasy Assets --- */
  {
    id: "fan_arched_bridge",
    name: "Arched Stone Canal Bridge",
    category: "fantasy",
    domain: "infrastructure",
    footprintM: [18, 6],
    draw: (ctx, s, rng) => {
      l4StoneBridge34(ctx, s * 0.9, s * 0.44, true, rng);
    },
  },
  {
    id: "fan_runic_obelisk",
    name: "Glowing Runic Obelisk",
    category: "fantasy",
    domain: "civic",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      // Stepped runic stone plinth
      l4Box34(ctx, -s * 0.28, -s * 0.14, s * 0.56, s * 0.34, s * 0.12, "#8e887e", "#635e56", "#423e39");
      // Ethereal cyan rune bloom
      l4GlowBloom(ctx, 0, -s * 0.14, s * 0.46, "rgba(130,245,255,0.85)", "rgba(54,190,235,0.32)");
      // Tapered 3/4 obsidian obelisk shaft
      ctx.save();
      ctx.fillStyle = "#3a4250";
      ctx.strokeStyle = "#12161e";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(s * 0.13, -s * 0.28);
      ctx.lineTo(s * 0.16, s * 0.1);
      ctx.lineTo(-s * 0.16, s * 0.1);
      ctx.lineTo(-s * 0.13, -s * 0.28);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Sunlit left facet
      ctx.fillStyle = "#5c687c";
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(0, s * 0.1);
      ctx.lineTo(-s * 0.16, s * 0.1);
      ctx.lineTo(-s * 0.13, -s * 0.28);
      ctx.closePath();
      ctx.fill();
      // Glowing vertical runes
      ctx.strokeStyle = "#96f8ff";
      ctx.lineWidth = 1.6;
      for (const ry of [-s * 0.22, -s * 0.1, s * 0.01]) {
        ctx.beginPath();
        ctx.moveTo(-s * 0.04, ry);
        ctx.lineTo(s * 0.04, ry);
        ctx.moveTo(0, ry - s * 0.03);
        ctx.lineTo(0, ry + s * 0.03);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "fan_airship_dock",
    name: "Skyship Mooring Pier",
    category: "fantasy",
    domain: "maritime",
    footprintM: [14, 22],
    draw: (ctx, s, rng) => {
      // Elevated timber sky-pier
      l4TimberBridge34(ctx, s * 0.84, s * 0.34, rng);
      // Brass & stone mooring tower on west end
      l4Cylinder34(
        ctx,
        -s * 0.34,
        -s * 0.02,
        s * 0.15,
        s * 0.28,
        ["#6a5f52", "#b0a490", "#4b433a"],
        "#d4c8b2",
        "#7c7162",
        [0.45],
        "#c99848",
      );
      l4Dome34(ctx, -s * 0.34, -s * 0.17, s * 0.14, 0, ["#f2d688", "#c49142", "#704f1e"], 6);
      // Beacon lanterns at eastern pierhead
      l4GlowBloom(ctx, s * 0.36, -s * 0.12, s * 0.16, "rgba(255,226,136,0.8)", "rgba(255,148,48,0.28)");
      l4GlowBloom(ctx, s * 0.36, s * 0.12, s * 0.16, "rgba(255,226,136,0.8)", "rgba(255,148,48,0.28)");
    },
  },
  {
    id: "fan_apothecary_shop",
    name: "Timber Apothecary Shop",
    category: "fantasy",
    domain: "building",
    footprintM: [14, 10],
    draw: (ctx, s, rng) => {
      // Main moss-roofed timber apothecary
      l4PitchedBuilding34(ctx, -s * 0.4, -s * 0.28, s * 0.68, s * 0.38, s * 0.16, "moss", true, {
        facadeColor: "#cbb898",
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Glass greenhouse lean-to on east side with emerald herb glow
      l4Box34(ctx, s * 0.26, -s * 0.18, s * 0.18, s * 0.28, s * 0.12, "#8fd4c4", "#4f9484", "#326458");
      l4GlowBloom(ctx, s * 0.35, -s * 0.04, s * 0.16, "rgba(130,248,186,0.6)", "rgba(48,190,124,0.2)");
    },
  },
];
