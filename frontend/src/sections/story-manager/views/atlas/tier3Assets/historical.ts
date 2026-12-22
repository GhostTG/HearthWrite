import type { Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4CastShadowRect,
  l4ContactShadow,
  l4Cylinder34,
  l4Dome34,
  l4GlowBloom,
  l4MetalPanel,
  l4OctagonFountain34,
  l4PitchedBuilding34,
  l4StoneBridge34,
  l4WoodPlanks,
} from "./level4Primitives";

/* ============================================================================
   Tier 3 Historical Procedural Library — 40 Level 4 3/4 Assets
   (Classical, Renaissance, Georgian, Industrial, Maritime & Fortifications)
============================================================================ */

function drawHistShipHull(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  hullLight: string,
  hullDark: string,
  deckColor: string,
): void {
  ctx.save();
  ctx.strokeStyle = "rgba(215, 240, 248, 0.36)";
  ctx.lineWidth = 1.2;
  ctx.beginPath();
  ctx.ellipse(0, ry * 0.1, rx * 1.12, ry * 1.26, 0, 0, Math.PI * 2);
  ctx.stroke();
  l4ContactShadow(ctx, rx * 0.06, ry * 0.34, rx * 1.04, ry * 0.86, 0.44);

  // Shaded 3/4 hull wall
  ctx.fillStyle = hullDark;
  ctx.beginPath();
  ctx.moveTo(-rx, ry * 0.16);
  ctx.quadraticCurveTo(0, ry * 1.32, rx, ry * 0.16);
  ctx.quadraticCurveTo(0, ry * 0.72, -rx, ry * 0.16);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = "#180f0a";
  ctx.lineWidth = 1.35;
  ctx.stroke();

  // Upper hull & gunwale
  const hg = ctx.createLinearGradient(0, -ry, 0, ry);
  hg.addColorStop(0, hullLight);
  hg.addColorStop(1, hullDark);
  ctx.fillStyle = hg;
  ctx.beginPath();
  ctx.moveTo(-rx, 0);
  ctx.quadraticCurveTo(0, -ry * 1.04, rx, 0);
  ctx.quadraticCurveTo(0, ry * 1.04, -rx, 0);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = "#180f0a";
  ctx.lineWidth = 1.4;
  ctx.stroke();

  // Planked timber deck
  ctx.fillStyle = deckColor;
  ctx.beginPath();
  ctx.moveTo(-rx * 0.82, 0);
  ctx.quadraticCurveTo(0, -ry * 0.72, rx * 0.82, 0);
  ctx.quadraticCurveTo(0, ry * 0.72, -rx * 0.82, 0);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = "rgba(28, 16, 8, 0.36)";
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

function drawRegularPoly(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  sides: number,
  rot = 0,
): void {
  ctx.beginPath();
  for (let i = 0; i < sides; i++) {
    const a = (i / sides) * Math.PI * 2 + rot;
    const px = cx + Math.cos(a) * r;
    const py = cy + Math.sin(a) * r;
    if (i === 0) ctx.moveTo(px, py);
    else ctx.lineTo(px, py);
  }
  ctx.closePath();
}

export const TIER3_HISTORICAL_ASSETS: readonly Tier3AssetSpec[] = [
  {
    id: "hist_roman_villa",
    name: "Atrium Courtyard Villa",
    category: "historical",
    domain: "building",
    footprintM: [24, 20],
    draw: (ctx, s, rng) => {
      // North & south terracotta wings
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.2, s * 0.1, "terracotta", true, {
        facadeColor: "#dfd3be",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // East & west peristyle colonnade wings
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.18, s * 0.22, s * 0.34, s * 0.1, "terracotta", false, {
        facadeColor: "#d6cab5",
        timberFrame: false,
        litWindows: false,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.22, -s * 0.18, s * 0.22, s * 0.34, s * 0.1, "terracotta", false, {
        facadeColor: "#d6cab5",
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Marble atrium courtyard + turquoise impluvium pool
      l4Box34(ctx, -s * 0.2, -s * 0.14, s * 0.4, s * 0.28, s * 0.04, "#e6dcc8", "#c8bca6", "#9a8e7a");
      ctx.save();
      const wg = ctx.createLinearGradient(-s * 0.11, -s * 0.08, s * 0.11, s * 0.08);
      wg.addColorStop(0, "#6dc4d4");
      wg.addColorStop(1, "#2a6a7c");
      ctx.fillStyle = wg;
      ctx.strokeStyle = "#261f18";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-s * 0.11, -s * 0.08, s * 0.22, s * 0.16);
      ctx.strokeRect(-s * 0.11, -s * 0.08, s * 0.22, s * 0.16);
      ctx.restore();
      // South entry wing
      l4PitchedBuilding34(ctx, -s * 0.44, s * 0.16, s * 0.88, s * 0.16, s * 0.11, "terracotta", true, {
        facadeColor: "#e4d8c4",
        timberFrame: false,
        litWindows: true,
        rng,
      });
    },
  },
  {
    id: "hist_colonnade_temple",
    name: "Classical Colonnade Temple",
    category: "historical",
    domain: "civic",
    footprintM: [22, 14],
    draw: (ctx, s, rng) => {
      // Stepped marble stylobate podium
      l4Box34(ctx, -s * 0.45, -s * 0.3, s * 0.9, s * 0.52, s * 0.14, "#ede5d4", "#cfc4ae", "#9b907d");
      // Pedimented terracotta cella roof
      l4PitchedBuilding34(ctx, -s * 0.36, -s * 0.24, s * 0.72, s * 0.36, s * 0.12, "terracotta", true, {
        facadeColor: "#e8dfc9",
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Marble peristyle columns along south & north colonnades
      for (let i = 0; i < 6; i++) {
        const cx = -s * 0.38 + i * (s * 0.152);
        l4Cylinder34(ctx, cx, s * 0.19, s * 0.032, s * 0.12, ["#aba292", "#f4ecdc", "#8a8172"], "#fbf5e8", "#ded5c2");
      }
    },
  },
  {
    id: "hist_aqueduct_span",
    name: "Stone Aqueduct Span",
    category: "historical",
    domain: "infrastructure",
    footprintM: [24, 5],
    draw: (ctx, s) => {
      const w = s * 0.92;
      const h = s * 0.22;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.24, 5, 8, 0.4);
      // 3/4 Multi-arch south stone elevation
      ctx.save();
      ctx.fillStyle = "#8a7f6e";
      ctx.strokeStyle = "#1c1610";
      ctx.lineWidth = 1.3;
      const ey = h * 0.5;
      const elevH = s * 0.24;
      ctx.beginPath();
      ctx.moveTo(-w * 0.5, ey);
      ctx.lineTo(w * 0.5, ey);
      ctx.lineTo(w * 0.5, ey + elevH);
      for (let i = 3; i >= 0; i--) {
        const ax1 = -w * 0.46 + (i + 0.85) * (w * 0.23);
        const ax0 = -w * 0.46 + (i + 0.15) * (w * 0.23);
        ctx.lineTo(ax1, ey + elevH);
        ctx.quadraticCurveTo((ax0 + ax1) * 0.5, ey + 2, ax0, ey + elevH);
      }
      ctx.lineTo(-w * 0.5, ey + elevH);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
      // Top stone channel & shimmering blue water conduit
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.05, "#d8ccb6", "#b2a58e", "#877c6a");
      ctx.save();
      const wg = ctx.createLinearGradient(-w * 0.5, 0, w * 0.5, 0);
      wg.addColorStop(0, "#3b7588");
      wg.addColorStop(0.5, "#6cbcd0");
      wg.addColorStop(1, "#3b7588");
      ctx.fillStyle = wg;
      ctx.fillRect(-w * 0.48, -h * 0.22, w * 0.96, h * 0.44);
      ctx.restore();
    },
  },
  {
    id: "hist_star_fort",
    name: "Star-Fort Bastion",
    category: "historical",
    domain: "fortification",
    footprintM: [32, 32],
    draw: (ctx, s) => {
      const r = s * 0.44;
      l4ContactShadow(ctx, s * 0.06, s * 0.12, r * 0.96, r * 0.86, 0.45);
      // 3/4 Star bastion outer scarp wall (shifted down)
      ctx.save();
      const starPath = (oy: number, scale: number) => {
        ctx.beginPath();
        for (let i = 0; i < 10; i++) {
          const a = (i / 10) * Math.PI * 2 - Math.PI * 0.5;
          const rad = (i % 2 === 0 ? r : r * 0.58) * scale;
          const px = Math.cos(a) * rad;
          const py = oy + Math.sin(a) * rad * 0.92;
          if (i === 0) ctx.moveTo(px, py);
          else ctx.lineTo(px, py);
        }
        ctx.closePath();
      };
      ctx.fillStyle = "#7a705e";
      ctx.strokeStyle = "#1c1610";
      ctx.lineWidth = 1.5;
      starPath(s * 0.09, 1.0);
      ctx.fill();
      ctx.stroke();

      // Sunlit masonry rampart top
      const sg = ctx.createLinearGradient(-r, -r, r, r);
      sg.addColorStop(0, "#dcd0ba");
      sg.addColorStop(1, "#a69982");
      ctx.fillStyle = sg;
      starPath(-s * 0.02, 1.0);
      ctx.fill();
      ctx.stroke();

      // Inner turf parade ground
      ctx.fillStyle = "#6c8452";
      drawRegularPoly(ctx, 0, -s * 0.02, r * 0.36, 5, -Math.PI * 0.5);
      ctx.fill();
      ctx.stroke();
      ctx.restore();

      // Central powder magazine
      l4PitchedBuilding34(ctx, -s * 0.1, -s * 0.09, s * 0.2, s * 0.12, s * 0.06, "terracotta", true, {
        facadeColor: "#d0c4ae",
        timberFrame: false,
        litWindows: true,
      });
    },
  },
  {
    id: "hist_brick_factory",
    name: "Victorian Brick Mill",
    category: "historical",
    domain: "building",
    footprintM: [26, 14],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.28, s * 0.7, s * 0.42, s * 0.16, "slate", true, {
        facadeColor: "#9f4f3c",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Tall brick industrial smokestack
      l4Cylinder34(
        ctx,
        s * 0.34,
        -s * 0.02,
        s * 0.095,
        s * 0.42,
        ["#6a3022", "#b45a44", "#4d2218"],
        "#944836",
        "#221c1a",
        [0.2, 0.55, 0.85],
        "#36302e",
      );
      // Warm furnace glow at base
      l4GlowBloom(ctx, s * 0.34, s * 0.16, s * 0.14, "rgba(255,196,96,0.65)", "rgba(255,100,28,0.22)");
    },
  },
  {
    id: "hist_canal_lock",
    name: "Masonry Canal Lock",
    category: "historical",
    domain: "infrastructure",
    footprintM: [12, 20],
    draw: (ctx, s) => {
      const w = s * 0.56;
      const h = s * 0.84;
      // Deep stepped canal water
      ctx.save();
      const wg = ctx.createLinearGradient(0, -h * 0.5, 0, h * 0.5);
      wg.addColorStop(0, "#5098ab");
      wg.addColorStop(0.5, "#367285");
      wg.addColorStop(1, "#214c5c");
      ctx.fillStyle = wg;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.restore();
      // 3/4 Masonry lock walls
      l4Box34(ctx, -w * 0.68, -h * 0.5, w * 0.22, h, s * 0.08, "#cfc3ad", "#a69a84", "#726859");
      l4Box34(ctx, w * 0.46, -h * 0.5, w * 0.22, h, s * 0.08, "#cfc3ad", "#a69a84", "#726859");
      // Heavy timber miter gates
      ctx.save();
      ctx.strokeStyle = "#1e130a";
      ctx.lineWidth = 4.6;
      for (const gy of [-h * 0.26, h * 0.26]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.46, gy);
        ctx.lineTo(0, gy + s * 0.08);
        ctx.lineTo(w * 0.46, gy);
        ctx.stroke();
      }
      ctx.strokeStyle = "#8a5a32";
      ctx.lineWidth = 2.4;
      for (const gy of [-h * 0.26, h * 0.26]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.46, gy);
        ctx.lineTo(0, gy + s * 0.08);
        ctx.lineTo(w * 0.46, gy);
        ctx.stroke();
      }
      ctx.restore();
    },
  },
  {
    id: "hist_georgian_terrace",
    name: "Georgian Townhouse Terrace",
    category: "historical",
    domain: "building",
    footprintM: [28, 10],
    draw: (ctx, s, rng) => {
      const w = s * 0.22;
      const facades = ["#cbb49a", "#d6c8b2", "#bfa48c", "#d2c2aa"] as const;
      for (let i = 0; i < 4; i++) {
        l4PitchedBuilding34(ctx, -w * 2 + i * w, -s * 0.24, w, s * 0.34, s * 0.16, "slate", true, {
          facadeColor: facades[i],
          timberFrame: false,
          litWindows: true,
          chimney: i % 2 === 0,
          rng,
        });
      }
    },
  },
  {
    id: "hist_clocktower",
    name: "Civic Clocktower",
    category: "historical",
    domain: "civic",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const b = s * 0.38;
      // Tall limestone shaft
      l4Box34(ctx, -b * 0.5, -b * 0.56, b, b * 0.72, s * 0.34, "#dfd4be", "#b5a890", "#8a7f6d");
      // Illuminated clock face on south elevation
      ctx.save();
      ctx.fillStyle = "#fff4d4";
      ctx.strokeStyle = "#2b2218";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.arc(0, s * 0.04, b * 0.28, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      ctx.strokeStyle = "#1c1610";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(0, s * 0.04);
      ctx.lineTo(0, s * 0.04 - b * 0.18);
      ctx.moveTo(0, s * 0.04);
      ctx.lineTo(b * 0.14, s * 0.04 + b * 0.04);
      ctx.stroke();
      ctx.restore();
      l4GlowBloom(ctx, 0, s * 0.04, s * 0.22, "rgba(255,232,156,0.62)", "rgba(255,168,58,0.2)");
      // Verdigris copper pyramid spire
      l4Dome34(ctx, 0, -s * 0.22, b * 0.44, 0, ["#8ec9b4", "#518a77", "#294f43"], 4);
    },
  },
  {
    id: "hist_rail_depot",
    name: "Iron-Vault Train Depot",
    category: "historical",
    domain: "infrastructure",
    footprintM: [28, 14],
    draw: (ctx, s) => {
      // Stone platform & brick front facade
      l4Box34(ctx, -s * 0.44, -s * 0.24, s * 0.88, s * 0.42, s * 0.16, "#b4a894", "#8a7e6c", "#984e3b");
      // Arched glass-and-iron barrel train shed roof
      ctx.save();
      const g = ctx.createLinearGradient(0, -s * 0.24, 0, s * 0.18);
      g.addColorStop(0, "#688290");
      g.addColorStop(0.45, "#c4dae4");
      g.addColorStop(1, "#3f5662");
      ctx.fillStyle = g;
      ctx.strokeStyle = "#1b242a";
      ctx.lineWidth = 1.5;
      ctx.beginPath();
      ctx.roundRect(-s * 0.44, -s * 0.24, s * 0.88, s * 0.42, 6);
      ctx.fill();
      ctx.stroke();
      // Iron structural ribs
      ctx.strokeStyle = "rgba(28, 36, 44, 0.55)";
      ctx.lineWidth = 1.3;
      for (let i = -3; i <= 3; i++) {
        const rx = i * s * 0.11;
        ctx.beginPath();
        ctx.moveTo(rx, -s * 0.24);
        ctx.lineTo(rx, s * 0.18);
        ctx.stroke();
      }
      ctx.restore();
      // Warm station lamps
      l4GlowBloom(ctx, -s * 0.26, s * 0.24, s * 0.12, "rgba(255,224,136,0.6)", "rgba(255,148,46,0.18)");
      l4GlowBloom(ctx, s * 0.26, s * 0.24, s * 0.12, "rgba(255,224,136,0.6)", "rgba(255,148,46,0.18)");
    },
  },
  {
    id: "hist_triumphal_arch",
    name: "Triumphal Stone Arch",
    category: "historical",
    domain: "civic",
    footprintM: [14, 6],
    draw: (ctx, s) => {
      // Twin marble piers + attic cornice
      l4Box34(ctx, -s * 0.36, -s * 0.16, s * 0.72, s * 0.24, s * 0.28, "#ebe3d0", "#c8bca6", "#9a8e7a");
      // Central vaulted arch passage
      ctx.save();
      ctx.fillStyle = "#221c16";
      ctx.beginPath();
      ctx.arc(0, s * 0.22, s * 0.13, Math.PI, 0);
      ctx.lineTo(s * 0.13, s * 0.36);
      ctx.lineTo(-s * 0.13, s * 0.36);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
      // Sculpted bronze quadriga plinth atop attic
      l4Box34(ctx, -s * 0.22, -s * 0.12, s * 0.44, s * 0.14, s * 0.06, "#d4b464", "#9e7c34", "#6b5220");
    },
  },
  {
    id: "hist_parterre_garden",
    name: "Formal Parterre Garden",
    category: "historical",
    domain: "civic",
    footprintM: [22, 18],
    draw: (ctx, s) => {
      // Limestone terrace frame
      l4Box34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.68, s * 0.07, "#e2d7c0", "#c2b69e", "#8f8470");
      // Four clipped 3/4 boxwood parterre hedges
      for (const [qx, qy] of [
        [-1, -1],
        [1, -1],
        [-1, 1],
        [1, 1],
      ] as const) {
        l4Box34(
          ctx,
          qx * s * 0.2 - s * 0.14,
          qy * s * 0.17 - s * 0.12,
          s * 0.28,
          s * 0.22,
          s * 0.04,
          "#7da258",
          "#4f7034",
          "#324b20",
          "#1c2b12",
          3,
        );
      }
      // Central octagonal fountain
      l4OctagonFountain34(ctx, 0, -s * 0.02, s * 0.12);
    },
  },
  {
    id: "hist_domed_basilica",
    name: "Renaissance Basilica",
    category: "historical",
    domain: "civic",
    footprintM: [30, 22],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.24, s * 0.88, s * 0.38, s * 0.16, "terracotta", true, {
        facadeColor: "#e2d6c0",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Octagonal drum + ribbed terracotta Brunelleschi dome + white lantern
      l4Cylinder34(ctx, 0, -s * 0.06, s * 0.23, s * 0.14, ["#9c907c", "#dfd3be", "#7a7060"], "#ebe0cc", "#a89c88");
      l4Dome34(ctx, 0, -s * 0.14, s * 0.22, s * 0.02, ["#df8b64", "#b45836", "#6e2e1a"], 8);
      l4Dome34(ctx, 0, -s * 0.18, s * 0.06, 0, ["#fbf4e4", "#d8ccb4", "#968a74"], 0);
    },
  },
  {
    id: "hist_opera_house",
    name: "Grand Opera House",
    category: "historical",
    domain: "civic",
    footprintM: [26, 20],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.34, s * 0.88, s * 0.54, s * 0.16, "slate", true, {
        facadeColor: "#e2d6c2",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Grand verdigris copper auditorium dome + warm marquee glow
      l4Dome34(ctx, 0, -s * 0.08, s * 0.2, s * 0.05, ["#94ceb8", "#56927e", "#2b5245"], 8);
      l4GlowBloom(ctx, 0, s * 0.28, s * 0.22, "rgba(255,228,142,0.66)", "rgba(255,152,48,0.22)");
    },
  },
  {
    id: "hist_customs_house",
    name: "Harbor Customs House",
    category: "historical",
    domain: "civic",
    footprintM: [24, 14],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.26, s * 0.88, s * 0.42, s * 0.16, "slate", true, {
        facadeColor: "#ddd2bc",
        timberFrame: false,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Classical columned portico on south entry
      l4Box34(ctx, -s * 0.18, s * 0.08, s * 0.36, s * 0.14, s * 0.14, "#ebe2cf", "#c4b8a2", "#968a76");
    },
  },
  {
    id: "hist_observatory",
    name: "Brass-Dome Observatory",
    category: "historical",
    domain: "civic",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        s * 0.32,
        s * 0.24,
        ["#867b6a", "#d6cab4", "#665d50"],
        "#e4d8c4",
        "#a89c88",
      );
      l4Dome34(ctx, 0, -s * 0.05, s * 0.31, s * 0.03, ["#f2d88e", "#bd9544", "#6e511e"], 8);
      // Telescope aperture slit
      ctx.save();
      ctx.fillStyle = "#1b1d24";
      ctx.strokeStyle = "#12100e";
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.roundRect(-s * 0.055, -s * 0.35, s * 0.11, s * 0.3, 3);
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "hist_stone_granary",
    name: "Vaulted Stone Granary",
    category: "historical",
    domain: "building",
    footprintM: [18, 12],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.28, s * 0.88, s * 0.42, s * 0.16, "ochre", true, {
        facadeColor: "#c6baa4",
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Stone buttresses along south wall
      for (const bx of [-s * 0.32, 0, s * 0.32]) {
        l4Box34(ctx, bx - s * 0.04, s * 0.14, s * 0.08, s * 0.08, s * 0.14, "#cfc3ad", "#a69a84", "#7a7060");
      }
    },
  },
  {
    id: "hist_bathhouse",
    name: "Thermal Bathhouse",
    category: "historical",
    domain: "civic",
    footprintM: [22, 16],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.48, s * 0.15, "terracotta", true, {
        facadeColor: "#e0d4be",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Twin skylight thermal steam domes
      for (const ox of [-s * 0.2, s * 0.2]) {
        l4Dome34(ctx, ox, -s * 0.08, s * 0.13, s * 0.02, ["#a8e4ec", "#569ca8", "#2b5c68"], 6);
      }
    },
  },
  {
    id: "hist_citadel_palace",
    name: "Baroque Courtyard Palace",
    category: "historical",
    domain: "civic",
    footprintM: [32, 24],
    draw: (ctx, s, rng) => {
      // Grand marble cour d'honneur
      l4Box34(ctx, -s * 0.24, -s * 0.14, s * 0.48, s * 0.46, s * 0.04, "#e6dcc8", "#c8bca6", "#9a8e7a");
      l4OctagonFountain34(ctx, 0, s * 0.08, s * 0.09);
      // North main corps de logis
      l4PitchedBuilding34(ctx, -s * 0.46, -s * 0.38, s * 0.92, s * 0.22, s * 0.12, "slate", true, {
        facadeColor: "#e6dbc6",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Central palace cupola
      l4Dome34(ctx, 0, -s * 0.28, s * 0.11, s * 0.03, ["#90cbb5", "#528c78", "#2a4f43"], 8);
      // East & West Baroque wings
      l4PitchedBuilding34(ctx, -s * 0.46, -s * 0.14, s * 0.22, s * 0.4, s * 0.12, "slate", false, {
        facadeColor: "#dcd0ba",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.24, -s * 0.14, s * 0.22, s * 0.4, s * 0.12, "slate", false, {
        facadeColor: "#dcd0ba",
        timberFrame: false,
        litWindows: true,
        rng,
      });
    },
  },
  {
    id: "hist_foundry_stack",
    name: "Ironworks Foundry",
    category: "historical",
    domain: "building",
    footprintM: [20, 14],
    draw: (ctx, s, rng) => {
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.28, s * 0.88, s * 0.42, s * 0.16, "rust", true, {
        facadeColor: "#8c5c4a",
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Triple brick blast furnace stacks
      for (const ox of [-s * 0.24, 0, s * 0.24]) {
        l4Cylinder34(
          ctx,
          ox,
          -s * 0.18,
          s * 0.07,
          s * 0.22,
          ["#5c2d22", "#a24c38", "#3f1e16"],
          "#8e4230",
          "#1e1816",
        );
      }
      l4GlowBloom(ctx, 0, s * 0.22, s * 0.22, "rgba(255,178,76,0.72)", "rgba(255,86,20,0.26)");
    },
  },
  {
    id: "hist_wooden_barrack",
    name: "Frontier Timber Fort",
    category: "historical",
    domain: "fortification",
    footprintM: [22, 22],
    draw: (ctx, s, rng) => {
      const b = s * 0.74;
      // Timber stockade courtyard
      l4Box34(ctx, -b * 0.5, -b * 0.48, b, b * 0.88, s * 0.1, "#c4b292", "#9e8c6e", "#6a4828");
      // Corner blockhouse watchtowers
      for (const [cx, cy] of [
        [-1, -1],
        [1, -1],
        [-1, 1],
        [1, 1],
      ] as const) {
        l4PitchedBuilding34(
          ctx,
          cx * b * 0.4 - s * 0.11,
          cy * b * 0.36 - s * 0.1,
          s * 0.22,
          s * 0.18,
          s * 0.08,
          "ochre",
          true,
          { facadeColor: "#8a5c32", timberFrame: true, litWindows: false, rng },
        );
      }
    },
  },
  {
    id: "hist_pagoda_pavilion",
    name: "Tiered Pagoda Pavilion",
    category: "historical",
    domain: "civic",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      // Three-tiered curved crimson lacquer pagoda
      l4Box34(ctx, -s * 0.38, -s * 0.24, s * 0.76, s * 0.48, s * 0.14, "#b84638", "#7e2a20", "#c8b89a");
      l4Box34(ctx, -s * 0.27, -s * 0.24, s * 0.54, s * 0.34, s * 0.12, "#cc5242", "#8e3226", "#d4c4a6");
      l4Box34(ctx, -s * 0.17, -s * 0.24, s * 0.34, s * 0.22, s * 0.09, "#df6250", "#9e3b2d", "#dfd0b4");
      // Gold spire finial
      l4Dome34(ctx, 0, -s * 0.16, s * 0.075, 0, ["#f8e08e", "#d4a242", "#7c581c"], 0);
      l4GlowBloom(ctx, 0, s * 0.24, s * 0.16, "rgba(255,220,126,0.58)", "rgba(255,128,36,0.2)");
    },
  },
  {
    id: "hist_stepped_ziggurat",
    name: "Stepped Sandstone Ziggurat",
    category: "historical",
    domain: "civic",
    footprintM: [24, 24],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.64, s * 0.14, "#d2b88a", "#a68b5e", "#7c6540");
      l4Box34(ctx, -s * 0.3, -s * 0.28, s * 0.6, s * 0.44, s * 0.12, "#dec69a", "#b4986a", "#88704a");
      l4Box34(ctx, -s * 0.18, -s * 0.2, s * 0.36, s * 0.26, s * 0.1, "#ebd4aa", "#c2a676", "#947a52");
      // Grand central ceremonial staircase
      l4Box34(ctx, -s * 0.06, s * 0.02, s * 0.12, s * 0.34, s * 0.06, "#f2dfb8", "#c8ae7e", "#947a52");
    },
  },
  {
    id: "hist_stone_obelisk",
    name: "Plaza Obelisk Monument",
    category: "historical",
    domain: "civic",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.26, -s * 0.1, s * 0.52, s * 0.3, s * 0.12, "#d8ccb6", "#ae9f88", "#7e7260");
      ctx.save();
      // Tapered granite obelisk shaft
      ctx.fillStyle = "#dfd4be";
      ctx.strokeStyle = "#221b14";
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(s * 0.12, -s * 0.28);
      ctx.lineTo(s * 0.15, s * 0.1);
      ctx.lineTo(-s * 0.15, s * 0.1);
      ctx.lineTo(-s * 0.12, -s * 0.28);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Shaded right facet
      ctx.fillStyle = "#b0a28c";
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(s * 0.12, -s * 0.28);
      ctx.lineTo(s * 0.15, s * 0.1);
      ctx.lineTo(0, s * 0.1);
      ctx.closePath();
      ctx.fill();
      // Gilded pyramidion cap
      ctx.fillStyle = "#e6be62";
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(s * 0.12, -s * 0.28);
      ctx.lineTo(-s * 0.12, -s * 0.28);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "hist_cannon_battery",
    name: "Coastal Cannon Battery",
    category: "historical",
    domain: "fortification",
    footprintM: [18, 10],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.44, -s * 0.22, s * 0.88, s * 0.36, s * 0.16, "#c8bca6", "#9a8e7a", "#706658");
      // Three bronze naval cannons on timber carriages
      for (const ox of [-s * 0.26, 0, s * 0.26]) {
        l4Box34(ctx, ox - s * 0.06, -s * 0.08, s * 0.12, s * 0.14, s * 0.05, "#8c5c32", "#5e3c1f", "#3e2612");
        ctx.save();
        ctx.fillStyle = "#363c42";
        ctx.strokeStyle = "#14161a";
        ctx.lineWidth = 1.1;
        ctx.fillRect(ox - s * 0.032, -s * 0.02, s * 0.064, s * 0.28);
        ctx.strokeRect(ox - s * 0.032, -s * 0.02, s * 0.064, s * 0.28);
        ctx.restore();
      }
    },
  },
  {
    id: "hist_brigantine_ship",
    name: "Two-Mast Brigantine",
    category: "historical",
    domain: "vehicle",
    footprintM: [22, 8],
    draw: (ctx, s) => {
      drawHistShipHull(ctx, s * 0.46, s * 0.18, "#8e5e36", "#54351c", "#be925c");
      for (const mx of [-s * 0.14, s * 0.14]) {
        ctx.save();
        const sg = ctx.createLinearGradient(mx - 4, -s * 0.26, mx + 6, s * 0.26);
        sg.addColorStop(0, "#fbf4e2");
        sg.addColorStop(1, "#ccc0a6");
        ctx.fillStyle = sg;
        ctx.strokeStyle = "#221810";
        ctx.lineWidth = 1.3;
        ctx.beginPath();
        ctx.moveTo(mx, -s * 0.27);
        ctx.quadraticCurveTo(mx + s * 0.12, 0, mx, s * 0.27);
        ctx.lineTo(mx - s * 0.05, s * 0.24);
        ctx.quadraticCurveTo(mx + s * 0.05, 0, mx - s * 0.05, -s * 0.24);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
        ctx.restore();
      }
    },
  },
  {
    id: "hist_river_barge",
    name: "Flat-Bottom River Barge",
    category: "historical",
    domain: "vehicle",
    footprintM: [16, 6],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.42, -s * 0.16, s * 0.84, s * 0.28, s * 0.1, "#9a6b3e", "#6c4826", "#4a3018", "#180f0a", 3);
      l4WoodPlanks(ctx, -s * 0.36, -s * 0.11, s * 0.72, s * 0.18, false, "#b88a56", 4);
      // Tarped cargo hold & stern tiller house
      l4Box34(ctx, -s * 0.2, -s * 0.11, s * 0.4, s * 0.18, s * 0.07, "#dfd2b4", "#b4a486", "#887a60");
    },
  },
  {
    id: "hist_steam_locomotive",
    name: "Steam Train Engine",
    category: "historical",
    domain: "vehicle",
    footprintM: [14, 4],
    draw: (ctx, s) => {
      // Iron locomotive chassis & boiler
      l4Box34(ctx, -s * 0.42, -s * 0.15, s * 0.84, s * 0.24, s * 0.12, "#4c545e", "#2b3036", "#1c2026", "#0e1014", 3);
      l4MetalPanel(ctx, -s * 0.12, -s * 0.12, s * 0.48, s * 0.18, "#58626e", "#2d343c", "#d4a64a");
      // Crimson engineer cab
      l4Box34(ctx, -s * 0.42, -s * 0.16, s * 0.28, s * 0.26, s * 0.14, "#bd4c3a", "#863022", "#5c1f16");
      // Brass smokestack & headlamp glow
      l4Cylinder34(ctx, s * 0.28, -s * 0.06, s * 0.06, s * 0.12, ["#34383e", "#606874", "#22262a"], "#d6ac52", "#1a1816");
      l4GlowBloom(ctx, s * 0.44, -s * 0.02, s * 0.16, "rgba(255,232,148,0.8)", "rgba(255,156,48,0.28)");
    },
  },
  {
    id: "hist_stagecoach",
    name: "Horse Stagecoach",
    category: "historical",
    domain: "vehicle",
    footprintM: [7, 3],
    draw: (ctx, s) => {
      // Lacquered crimson coach cabin + luggage rack
      l4Box34(ctx, -s * 0.3, -s * 0.16, s * 0.6, s * 0.28, s * 0.14, "#b44838", "#7e2c20", "#581d14", "#180d08", 4);
      l4Box34(ctx, -s * 0.18, -s * 0.12, s * 0.36, s * 0.18, s * 0.05, "#c69658", "#906636", "#624322");
      // Warm brass side coach lamp
      l4GlowBloom(ctx, s * 0.24, s * 0.02, s * 0.14, "rgba(255,228,136,0.75)", "rgba(255,148,40,0.24)");
    },
  },
  {
    id: "hist_stone_wharf",
    name: "Dressed Stone Wharf",
    category: "historical",
    domain: "maritime",
    footprintM: [12, 16],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.3, -s * 0.42, s * 0.6, s * 0.78, s * 0.14, "#cfc3ad", "#a69a84", "#726859");
      // Ashlar stone slab grid
      ctx.save();
      ctx.strokeStyle = "rgba(38, 30, 22, 0.32)";
      ctx.lineWidth = 0.9;
      for (let py = -s * 0.32; py < s * 0.34; py += s * 0.12) {
        ctx.beginPath();
        ctx.moveTo(-s * 0.28, py);
        ctx.lineTo(s * 0.28, py);
        ctx.stroke();
      }
      ctx.restore();
      // Cast-iron mooring bollards
      for (const by of [-s * 0.28, 0, s * 0.26]) {
        l4Cylinder34(ctx, s * 0.22, by, s * 0.04, s * 0.06, ["#262a30", "#4d5560", "#1a1d22"], "#606a78", "#343a42");
      }
    },
  },
  {
    id: "hist_vineyard_rows",
    name: "Estate Vineyard Trellis",
    category: "historical",
    domain: "terrain",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.62;
      ctx.save();
      ctx.fillStyle = "#8a7554";
      ctx.strokeStyle = "#3e3222";
      ctx.lineWidth = 1.0;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      ctx.restore();
      // 3/4 Lush grapevine trellis rows
      for (let i = 0; i < 4; i++) {
        const ry = -h * 0.38 + i * (h * 0.23);
        l4Box34(ctx, -w * 0.44, ry, w * 0.88, h * 0.11, s * 0.04, "#6c9244", "#446428", "#2d4418", "#1a280e", 2);
      }
    },
  },
  {
    id: "hist_viaduct_bridge",
    name: "Stone Viaduct Bridge",
    category: "historical",
    domain: "infrastructure",
    footprintM: [20, 5],
    draw: (ctx, s, rng) => {
      l4StoneBridge34(ctx, s * 0.92, s * 0.4, true, rng);
    },
  },
  {
    id: "hist_lighthouse",
    name: "Coastal Stone Lighthouse",
    category: "historical",
    domain: "maritime",
    footprintM: [9, 9],
    draw: (ctx, s) => {
      l4GlowBloom(ctx, 0, -s * 0.18, s * 0.56, "rgba(255,234,150,0.74)", "rgba(255,174,64,0.24)");
      l4Cylinder34(
        ctx,
        0,
        s * 0.06,
        s * 0.22,
        s * 0.36,
        ["#9b9180", "#efe5d2", "#7a7060"],
        "#f4ecda",
        "#b85c3a",
        [0.3, 0.65],
        "#b85c3a",
      );
      l4Cylinder34(
        ctx,
        0,
        -s * 0.16,
        s * 0.11,
        s * 0.1,
        ["#c6903a", "#ffeb9c", "#a46e22"],
        "#485664",
        "#2a343e",
      );
      l4Dome34(ctx, 0, -s * 0.22, s * 0.11, 0, ["#c96c4c", "#8e3e26", "#542214"], 6);
    },
  },
  {
    id: "hist_stone_mill",
    name: "Dutch Stone Windmill",
    category: "historical",
    domain: "building",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      l4Cylinder34(
        ctx,
        0,
        s * 0.06,
        s * 0.24,
        s * 0.3,
        ["#7b7265", "#c2b6a0", "#5d554a"],
        "#d4c8b2",
        "#948875",
        [0.55],
        "#4b3622",
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.22, 0, ["#728494", "#485664", "#28323c"], 6);
      ctx.save();
      ctx.translate(0, -s * 0.04);
      ctx.rotate(0.55);
      for (let i = 0; i < 4; i++) {
        ctx.rotate(Math.PI * 0.5);
        ctx.fillStyle = "#f2e8d2";
        ctx.strokeStyle = "#261c14";
        ctx.lineWidth = 1.2;
        ctx.fillRect(s * 0.05, -s * 0.042, s * 0.34, s * 0.084);
        ctx.strokeRect(s * 0.05, -s * 0.042, s * 0.34, s * 0.084);
      }
      ctx.restore();
    },
  },
  {
    id: "hist_obelisk_plaza",
    name: "Civic Obelisk Plaza",
    category: "historical",
    domain: "civic",
    footprintM: [12, 6],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.42, -s * 0.22, s * 0.84, s * 0.42, s * 0.08, "#e2d8c4", "#c2b69e", "#8e826e");
      l4Box34(ctx, -s * 0.16, -s * 0.14, s * 0.32, s * 0.26, s * 0.08, "#cfc3ad", "#a49882", "#766c5c");
      // Central needle obelisk
      l4Box34(ctx, -s * 0.06, -s * 0.24, s * 0.12, s * 0.12, s * 0.24, "#efe6d4", "#c8bca6", "#968a76");
    },
  },
  {
    id: "hist_market_cross",
    name: "Civic Market Cross",
    category: "historical",
    domain: "civic",
    footprintM: [7, 7],
    draw: (ctx, s) => {
      const r = s * 0.34;
      l4ContactShadow(ctx, s * 0.05, s * 0.12, r * 1.1, r * 0.88, 0.42);
      ctx.save();
      ctx.fillStyle = "#8a7f6d";
      ctx.strokeStyle = "#1c1610";
      ctx.lineWidth = 1.3;
      drawRegularPoly(ctx, 0, s * 0.07, r, 8, Math.PI / 8);
      ctx.fill();
      ctx.stroke();
      ctx.fillStyle = "#d4c8b2";
      drawRegularPoly(ctx, 0, -s * 0.02, r, 8, Math.PI / 8);
      ctx.fill();
      ctx.stroke();
      ctx.fillStyle = "#e4d8c4";
      drawRegularPoly(ctx, 0, -s * 0.05, r * 0.68, 8, Math.PI / 8);
      ctx.fill();
      ctx.stroke();
      ctx.restore();
      l4Cylinder34(ctx, 0, -s * 0.12, s * 0.08, s * 0.24, ["#7a7060", "#c8bca6", "#5a5246"], "#dfd3be", "#9e927e");
    },
  },
  {
    id: "hist_coastal_bastion",
    name: "Coastal Mortar Bastion",
    category: "historical",
    domain: "fortification",
    footprintM: [12, 8],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.42, -s * 0.24, s * 0.84, s * 0.42, s * 0.16, "#b4ab9c", "#888072", "#5e584e");
      // Recessed mortar pits + bronze siege mortars
      for (const dx of [-s * 0.26, 0, s * 0.26]) {
        l4Cylinder34(ctx, dx, -s * 0.04, s * 0.085, s * 0.09, ["#22252a", "#484e58", "#181a1e"], "#626a76", "#16181c");
      }
    },
  },
  /* --- 4 Brand-New Level 4 Historical Assets --- */
  {
    id: "hist_covered_bridge",
    name: "Covered Timber Bridge",
    category: "historical",
    domain: "infrastructure",
    footprintM: [20, 6],
    draw: (ctx, s, rng) => {
      // Stone bridge abutments at both ends
      l4Box34(ctx, -s * 0.48, -s * 0.2, s * 0.14, s * 0.36, s * 0.16, "#bfb39e", "#948874", "#685f50");
      l4Box34(ctx, s * 0.34, -s * 0.2, s * 0.14, s * 0.36, s * 0.16, "#bfb39e", "#948874", "#685f50");
      // Covered red-barn timber bridge tunnel
      l4PitchedBuilding34(ctx, -s * 0.38, -s * 0.18, s * 0.76, s * 0.3, s * 0.16, "ochre", true, {
        facadeColor: "#9c4434",
        timberFrame: true,
        litWindows: true,
        rng,
      });
    },
  },
  {
    id: "hist_bandstand_gazebo",
    name: "Victorian Bandstand Gazebo",
    category: "historical",
    domain: "civic",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      // Elevated octagonal stone & wrought-iron bandstand deck
      l4Cylinder34(
        ctx,
        0,
        s * 0.14,
        s * 0.34,
        s * 0.16,
        ["#8a8070", "#d4c8b4", "#685f52"],
        "#e6dac6",
        "#b48c5a",
      );
      // Warm evening bandstand glow under canopy
      l4GlowBloom(ctx, 0, s * 0.04, s * 0.3, "rgba(255,228,144,0.72)", "rgba(255,158,52,0.22)");
      // Ribbed verdigris copper gazebo roof + brass finial
      l4Dome34(ctx, 0, -s * 0.08, s * 0.32, s * 0.03, ["#94ceb8", "#55907c", "#2a5043"], 8);
      l4Dome34(ctx, 0, -s * 0.14, s * 0.065, 0, ["#f5de92", "#c89842", "#74521c"], 0);
    },
  },
  {
    id: "hist_galleon_ship",
    name: "Three-Masted Galleon",
    category: "historical",
    domain: "maritime",
    footprintM: [26, 9],
    draw: (ctx, s) => {
      drawHistShipHull(ctx, s * 0.48, s * 0.2, "#8c5c34", "#503219", "#be925c");
      // High gilded stern sterncastle
      l4Box34(ctx, -s * 0.44, -s * 0.13, s * 0.18, s * 0.24, s * 0.1, "#9a6436", "#6a4220", "#482b14");
      l4GlowBloom(ctx, -s * 0.42, s * 0.02, s * 0.12, "rgba(255,224,132,0.72)", "rgba(255,146,40,0.22)");
      // Three billowing square sails (mizzen, main, fore)
      for (const [mx, sh] of [
        [-s * 0.2, s * 0.22],
        [0, s * 0.3],
        [s * 0.2, s * 0.24],
      ] as const) {
        ctx.save();
        const sg = ctx.createLinearGradient(mx - 4, -sh, mx + 8, sh);
        sg.addColorStop(0, "#fcf5e4");
        sg.addColorStop(1, "#ccc0a6");
        ctx.fillStyle = sg;
        ctx.strokeStyle = "#221810";
        ctx.lineWidth = 1.3;
        ctx.beginPath();
        ctx.moveTo(mx, -sh);
        ctx.quadraticCurveTo(mx + s * 0.13, 0, mx, sh);
        ctx.lineTo(mx - s * 0.05, sh * 0.88);
        ctx.quadraticCurveTo(mx + s * 0.06, 0, mx - s * 0.05, -sh * 0.88);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
        ctx.restore();
      }
    },
  },
  {
    id: "hist_stone_keep_gate",
    name: "Fortified Barbican Gate",
    category: "historical",
    domain: "fortification",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      // Heavy crenellated barbican gate block
      l4Box34(ctx, -s * 0.36, -s * 0.2, s * 0.72, s * 0.28, s * 0.26, "#cfc3ad", "#a29680", "#726859");
      // Flanking bastions
      for (const tx of [-s * 0.34, s * 0.34]) {
        l4Cylinder34(
          ctx,
          tx,
          0,
          s * 0.16,
          s * 0.3,
          ["#786e5e", "#c2b6a0", "#585044"],
          "#dcd0ba",
          "#948875",
          [0.45],
          "#5a5246",
        );
      }
      // Iron portcullis archway
      ctx.save();
      ctx.fillStyle = "#1a1410";
      ctx.beginPath();
      ctx.arc(0, s * 0.18, s * 0.11, Math.PI, 0);
      ctx.lineTo(s * 0.11, s * 0.34);
      ctx.lineTo(-s * 0.11, s * 0.34);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = "#484038";
      ctx.lineWidth = 1.1;
      for (let gx = -s * 0.07; gx <= s * 0.07; gx += s * 0.035) {
        ctx.beginPath();
        ctx.moveTo(gx, s * 0.09);
        ctx.lineTo(gx, s * 0.33);
        ctx.stroke();
      }
      ctx.restore();
      // Braziers flanking the barbican gate
      l4GlowBloom(ctx, -s * 0.16, s * 0.22, s * 0.12, "rgba(255,216,120,0.78)", "rgba(255,126,32,0.26)");
      l4GlowBloom(ctx, s * 0.16, s * 0.22, s * 0.12, "rgba(255,216,120,0.78)", "rgba(255,126,32,0.26)");
    },
  },
];
