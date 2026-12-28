import { TIER3_FANTASY_ASSETS_EXTRA } from "./fantasyExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4OctagonFountain34, l4PitchedBuilding34, l4WoodPlanks } from "./level4Primitives";

/* ============================================================================
   Tier 3 Fantasy Procedural Library — 40 Level 4 3/4 Assets
   Pure Canvas 2D procedural 3/4 craft: timber facades, glowing windows,
   shingled roofs, stone keeps, ships, arcane spires, bridges & props.
============================================================================ */

export function drawStoneCobbleYard(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
): void {
  ctx.save();
  const g = ctx.createLinearGradient(x, y, x + w, y + h);
  g.addColorStop(0, AP.c714);
  g.addColorStop(1, AP.c715);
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
  ctx.strokeStyle = AP.c716;
  ctx.lineWidth = 1.1;
  ctx.strokeRect(x, y, w, h);
  ctx.restore();
}

export function drawWoodenShipHull(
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
  ctx.strokeStyle = AP.c717;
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
  ctx.strokeStyle = AP.c717;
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
        [AP.c718, AP.c719, AP.c720],
        AP.c721,
        AP.c722,
      );
      // North main wing (terracotta)
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.28, s * 0.13, "terracotta", true, {
        facadeColor: AP.c723,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // East L-wing
      l4PitchedBuilding34(ctx, -s * 0.02, -s * 0.1, s * 0.44, s * 0.34, s * 0.13, "terracotta", false, {
        facadeColor: AP.c724,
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
      l4Box34(ctx, -s * 0.46, -s * 0.24, s * 0.92, s * 0.44, s * 0.08, AP.c725, AP.c726, AP.c727);
      // East-West nave
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.22, s * 0.88, s * 0.34, s * 0.14, "slate", true, {
        facadeColor: AP.c728,
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // North-South transept
      l4PitchedBuilding34(ctx, -s * 0.17, -s * 0.38, s * 0.34, s * 0.64, s * 0.15, "slate", false, {
        facadeColor: AP.c729,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Copper cupola lantern at crossing
      l4Dome34(ctx, 0, -s * 0.08, s * 0.11, s * 0.05, [AP.c730, AP.c731, AP.c732], 8);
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
        facadeColor: AP.c733,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      l4PitchedBuilding34(ctx, -w * 0.5, -s * 0.32, w, s * 0.4, s * 0.16, "slate", false, {
        facadeColor: AP.c734,
        timberFrame: true,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, w * 0.5, -s * 0.24, w, s * 0.32, s * 0.13, "ochre", false, {
        facadeColor: AP.c735,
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
        facadeColor: AP.c736,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Woodpile beside cottage
      l4Box34(ctx, -s * 0.44, s * 0.04, s * 0.12, s * 0.1, s * 0.06, AP.c737, AP.c738, AP.c739);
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
        facadeColor: AP.c740,
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Loading hoist boom & crate stack
      l4Box34(ctx, -s * 0.06, s * 0.16, s * 0.12, s * 0.12, s * 0.07, AP.c741, AP.c742, AP.c743);
      ctx.save();
      ctx.strokeStyle = AP.c744;
      ctx.lineWidth = 3.2;
      ctx.beginPath();
      ctx.moveTo(0, s * 0.06);
      ctx.lineTo(0, s * 0.26);
      ctx.stroke();
      ctx.strokeStyle = AP.c745;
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
        [AP.c746, AP.c747, AP.c748],
        AP.c749,
        AP.c750,
        [0.45, 0.85],
        AP.c751,
      );
      // Battlement merlons around top rim
      const r = s * 0.34;
      const topY = s * 0.04 - s * 0.16;
      for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        const mx = Math.cos(a) * r * 0.88;
        const my = topY + Math.sin(a) * r * 0.36;
        l4Box34(ctx, mx - s * 0.045, my - s * 0.03, s * 0.09, s * 0.06, s * 0.045, AP.c752, AP.c753, AP.c754);
      }
      // Central watch turret & heraldic banner
      l4Cylinder34(
        ctx,
        0,
        topY - s * 0.04,
        s * 0.12,
        s * 0.14,
        [AP.c755, AP.c756, AP.c757],
        AP.c752,
        AP.c758,
      );
      ctx.save();
      ctx.strokeStyle = AP.c759;
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      ctx.moveTo(0, topY - s * 0.11);
      ctx.lineTo(0, topY - s * 0.32);
      ctx.stroke();
      ctx.fillStyle = AP.c760;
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
      l4Box34(ctx, -s * 0.32, -s * 0.16, s * 0.64, s * 0.22, s * 0.22, AP.c761, AP.c306, AP.c762);
      // Dark arched portcullis opening
      ctx.save();
      ctx.fillStyle = AP.c763;
      ctx.beginPath();
      ctx.arc(0, s * 0.16, s * 0.1, Math.PI, 0);
      ctx.lineTo(s * 0.1, s * 0.28);
      ctx.lineTo(-s * 0.1, s * 0.28);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = AP.c764;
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
          [AP.c765, AP.c766, AP.c767],
          AP.c768,
          AP.c769,
        );
        l4Dome34(ctx, tx, -s * 0.13, s * 0.145, 0, [AP.c770, AP.c771, AP.c772], 6);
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
        [AP.c773, AP.c761, AP.c774],
        AP.c775,
        AP.c776,
      );
      // Warm stained-glass lancet windows on south face
      for (const wx of [-s * 0.16, 0, s * 0.16]) {
        ctx.save();
        ctx.fillStyle = AP.c777;
        ctx.strokeStyle = AP.c759;
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.roundRect(wx - s * 0.032, s * 0.06, s * 0.064, s * 0.11, [4, 4, 0, 0]);
        ctx.fill();
        ctx.stroke();
        ctx.restore();
        l4GlowBloom(ctx, wx, s * 0.11, s * 0.09, "rgba(255,222,128,0.5)", "rgba(255,140,45,0.16)");
      }
      // Ribbed verdigris copper dome + gilded finial
      l4Dome34(ctx, 0, -s * 0.05, s * 0.31, s * 0.03, [AP.c778, AP.c779, AP.c780], 8);
      l4Dome34(ctx, 0, -s * 0.08, s * 0.08, 0, [AP.c781, AP.c782, AP.c783], 0);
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
      l4Box34(ctx, -s * 0.36, -s * 0.4, s * 0.72, s * 0.74, s * 0.1, AP.c784, AP.c785, AP.c786);
      // Sunken wet timber floor
      l4WoodPlanks(ctx, -s * 0.24, -s * 0.32, s * 0.48, s * 0.62, false, AP.c787, 8);
      // Ship hull under construction inside slipway
      ctx.save();
      ctx.rotate(Math.PI * 0.5);
      drawWoodenShipHull(ctx, s * 0.28, s * 0.14, AP.c788, AP.c789, AP.c790);
      ctx.restore();
      // Scaffolding ribs
      ctx.save();
      ctx.strokeStyle = AP.c791;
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
        facadeColor: AP.c792,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Paddle waterwheel
      l4Box34(ctx, s * 0.19, -s * 0.2, s * 0.14, s * 0.38, s * 0.08, AP.c793, AP.c794, AP.c795);
      ctx.save();
      ctx.strokeStyle = AP.c796;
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
        [AP.c797, AP.c798, AP.c799],
        AP.c800,
        AP.c758,
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.21, 0, [AP.c801, AP.c802, AP.c803], 6);
      // Sails
      ctx.save();
      ctx.translate(0, -s * 0.06);
      ctx.rotate(-0.42);
      for (let i = 0; i < 4; i++) {
        ctx.rotate(Math.PI * 0.5);
        ctx.fillStyle = "rgba(244, 236, 216, 0.94)";
        ctx.strokeStyle = AP.c804;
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
        [AP.c805, AP.c806, AP.c807],
        AP.c808,
        AP.c809,
        [0.32, 0.68],
        AP.c810,
      );
      // Glowing lantern gallery
      l4Cylinder34(
        ctx,
        0,
        -s * 0.15,
        s * 0.12,
        s * 0.1,
        [AP.c811, AP.c812, AP.c813],
        AP.c814,
        AP.c815,
      );
      l4Dome34(ctx, 0, -s * 0.21, s * 0.12, 0, [AP.c816, AP.c817, AP.c818], 6);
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
        [AP.c819, AP.c820, AP.c821],
        AP.c822,
        AP.c823,
        [0.5],
        AP.c824,
      );
      // Glowing rune slit window
      ctx.save();
      ctx.fillStyle = AP.c825;
      ctx.fillRect(-s * 0.025, s * 0.04, s * 0.05, s * 0.11);
      ctx.restore();
      // Indigo arcane domed spire + gold orb finial
      l4Dome34(ctx, 0, -s * 0.12, s * 0.25, s * 0.03, [AP.c826, AP.c827, AP.c828], 8);
      l4Dome34(ctx, 0, -s * 0.18, s * 0.075, 0, [AP.c829, AP.c830, AP.c831], 0);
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
      ctx.fillStyle = AP.c832;
      ctx.fillRect(-s * 0.24, -s * 0.18, s * 0.48, s * 0.36);
      ctx.strokeStyle = AP.c749;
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
        facadeColor: AP.c833,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.18, s * 0.19, s * 0.34, s * 0.1, "slate", false, {
        facadeColor: AP.c834,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.25, -s * 0.18, s * 0.19, s * 0.34, s * 0.1, "slate", false, {
        facadeColor: AP.c834,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, -s * 0.44, s * 0.16, s * 0.88, s * 0.16, s * 0.1, "slate", true, {
        facadeColor: AP.c835,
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
      ctx.fillStyle = AP.c836;
      ctx.strokeStyle = AP.c837;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.08, r, r * 0.8, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Stepped stone seating tiers
      const tiers = [
        [1.0, AP.c761],
        [0.83, AP.c838],
        [0.66, AP.c839],
        [0.48, AP.c840],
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
        facadeColor: AP.c841,
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Stone forge hearth + chimney
      l4Box34(ctx, s * 0.16, -s * 0.2, s * 0.24, s * 0.34, s * 0.14, AP.c842, AP.c843, AP.c844);
      // Glowing molten coals
      ctx.save();
      ctx.fillStyle = AP.c845;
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
      ctx.fillStyle = AP.c846;
      ctx.fillRect(-s * 0.4, s * 0.02, s * 0.8, s * 0.32);
      ctx.strokeStyle = AP.c847;
      ctx.lineWidth = 2.0;
      ctx.strokeRect(-s * 0.4, s * 0.02, s * 0.8, s * 0.32);
      ctx.restore();
      // Timber stable barn
      l4PitchedBuilding34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.28, s * 0.14, "thatch", true, {
        facadeColor: AP.c848,
        timberFrame: true,
        litWindows: true,
        rng,
      });
      // Water trough
      l4Box34(ctx, -s * 0.16, s * 0.16, s * 0.24, s * 0.09, s * 0.04, AP.c849, AP.c850, AP.c851);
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
        facadeColor: AP.c852,
        timberFrame: false,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Left & right wings
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.1, s * 0.24, s * 0.36, s * 0.12, "terracotta", false, {
        facadeColor: AP.c749,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.2, -s * 0.1, s * 0.24, s * 0.36, s * 0.12, "terracotta", false, {
        facadeColor: AP.c749,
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
        facadeColor: AP.c853,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Second chimney on west end
      l4Box34(ctx, -s * 0.32, -s * 0.2, s * 0.09, s * 0.09, s * 0.06, AP.c854, AP.c855, AP.c856);
    },
  },
  ...TIER3_FANTASY_ASSETS_EXTRA,
];
