import { TIER3_HISTORICAL_ASSETS_EXTRA } from "./historicalExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4OctagonFountain34, l4PitchedBuilding34 } from "./level4Primitives";

/* ============================================================================
   Tier 3 Historical Procedural Library — 40 Level 4 3/4 Assets
   (Classical, Renaissance, Georgian, Industrial, Maritime & Fortifications)
============================================================================ */

export function drawHistShipHull(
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
  ctx.strokeStyle = AP.c717;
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
  ctx.strokeStyle = AP.c717;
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

export function drawRegularPoly(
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
        facadeColor: AP.c978,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // East & west peristyle colonnade wings
      l4PitchedBuilding34(ctx, -s * 0.44, -s * 0.18, s * 0.22, s * 0.34, s * 0.1, "terracotta", false, {
        facadeColor: AP.c852,
        timberFrame: false,
        litWindows: false,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.22, -s * 0.18, s * 0.22, s * 0.34, s * 0.1, "terracotta", false, {
        facadeColor: AP.c852,
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Marble atrium courtyard + turquoise impluvium pool
      l4Box34(ctx, -s * 0.2, -s * 0.14, s * 0.4, s * 0.28, s * 0.04, AP.c979, AP.c761, AP.c306);
      ctx.save();
      const wg = ctx.createLinearGradient(-s * 0.11, -s * 0.08, s * 0.11, s * 0.08);
      wg.addColorStop(0, AP.c980);
      wg.addColorStop(1, AP.c981);
      ctx.fillStyle = wg;
      ctx.strokeStyle = AP.c982;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-s * 0.11, -s * 0.08, s * 0.22, s * 0.16);
      ctx.strokeRect(-s * 0.11, -s * 0.08, s * 0.22, s * 0.16);
      ctx.restore();
      // South entry wing
      l4PitchedBuilding34(ctx, -s * 0.44, s * 0.16, s * 0.88, s * 0.16, s * 0.11, "terracotta", true, {
        facadeColor: AP.c983,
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
      l4Box34(ctx, -s * 0.45, -s * 0.3, s * 0.9, s * 0.52, s * 0.14, AP.c984, AP.c535, AP.c985);
      // Pedimented terracotta cella roof
      l4PitchedBuilding34(ctx, -s * 0.36, -s * 0.24, s * 0.72, s * 0.36, s * 0.12, "terracotta", true, {
        facadeColor: AP.c986,
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Marble peristyle columns along south & north colonnades
      for (let i = 0; i < 6; i++) {
        const cx = -s * 0.38 + i * (s * 0.152);
        l4Cylinder34(ctx, cx, s * 0.19, s * 0.032, s * 0.12, [AP.c987, AP.c988, AP.c989], AP.c990, AP.c991);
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
      ctx.fillStyle = AP.c992;
      ctx.strokeStyle = AP.c993;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.05, AP.c775, AP.c994, AP.c995);
      ctx.save();
      const wg = ctx.createLinearGradient(-w * 0.5, 0, w * 0.5, 0);
      wg.addColorStop(0, AP.c996);
      wg.addColorStop(0.5, AP.c997);
      wg.addColorStop(1, AP.c996);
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
      ctx.fillStyle = AP.c998;
      ctx.strokeStyle = AP.c993;
      ctx.lineWidth = 1.5;
      starPath(s * 0.09, 1.0);
      ctx.fill();
      ctx.stroke();

      // Sunlit masonry rampart top
      const sg = ctx.createLinearGradient(-r, -r, r, r);
      sg.addColorStop(0, AP.c752);
      sg.addColorStop(1, AP.c999);
      ctx.fillStyle = sg;
      starPath(-s * 0.02, 1.0);
      ctx.fill();
      ctx.stroke();

      // Inner turf parade ground
      ctx.fillStyle = AP.c1000;
      drawRegularPoly(ctx, 0, -s * 0.02, r * 0.36, 5, -Math.PI * 0.5);
      ctx.fill();
      ctx.stroke();
      ctx.restore();

      // Central powder magazine
      l4PitchedBuilding34(ctx, -s * 0.1, -s * 0.09, s * 0.2, s * 0.12, s * 0.06, "terracotta", true, {
        facadeColor: AP.c1001,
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
        facadeColor: AP.c1002,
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
        [AP.c1003, AP.c1004, AP.c1005],
        AP.c1006,
        AP.c1007,
        [0.2, 0.55, 0.85],
        AP.c1008,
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
      wg.addColorStop(0, AP.c1009);
      wg.addColorStop(0.5, AP.c1010);
      wg.addColorStop(1, AP.c1011);
      ctx.fillStyle = wg;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.restore();
      // 3/4 Masonry lock walls
      l4Box34(ctx, -w * 0.68, -h * 0.5, w * 0.22, h, s * 0.08, AP.c749, AP.c1012, AP.c762);
      l4Box34(ctx, w * 0.46, -h * 0.5, w * 0.22, h, s * 0.08, AP.c749, AP.c1012, AP.c762);
      // Heavy timber miter gates
      ctx.save();
      ctx.strokeStyle = AP.c1013;
      ctx.lineWidth = 4.6;
      for (const gy of [-h * 0.26, h * 0.26]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.46, gy);
        ctx.lineTo(0, gy + s * 0.08);
        ctx.lineTo(w * 0.46, gy);
        ctx.stroke();
      }
      ctx.strokeStyle = AP.c1014;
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
      const facades = [AP.c1015, AP.c1016, AP.c1017, AP.c1018] as const;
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
      l4Box34(ctx, -b * 0.5, -b * 0.56, b, b * 0.72, s * 0.34, AP.c1019, AP.c1020, AP.c1021);
      // Illuminated clock face on south elevation
      ctx.save();
      ctx.fillStyle = AP.c1022;
      ctx.strokeStyle = AP.c1023;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.arc(0, s * 0.04, b * 0.28, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      ctx.strokeStyle = AP.c993;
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
      l4Dome34(ctx, 0, -s * 0.22, b * 0.44, 0, [AP.c1024, AP.c1025, AP.c1026], 4);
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
      l4Box34(ctx, -s * 0.44, -s * 0.24, s * 0.88, s * 0.42, s * 0.16, AP.c1027, AP.c1028, AP.c1029);
      // Arched glass-and-iron barrel train shed roof
      ctx.save();
      const g = ctx.createLinearGradient(0, -s * 0.24, 0, s * 0.18);
      g.addColorStop(0, AP.c1030);
      g.addColorStop(0.45, AP.c1031);
      g.addColorStop(1, AP.c1032);
      ctx.fillStyle = g;
      ctx.strokeStyle = AP.c1033;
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
      l4Box34(ctx, -s * 0.36, -s * 0.16, s * 0.72, s * 0.24, s * 0.28, AP.c1034, AP.c761, AP.c306);
      // Central vaulted arch passage
      ctx.save();
      ctx.fillStyle = AP.c343;
      ctx.beginPath();
      ctx.arc(0, s * 0.22, s * 0.13, Math.PI, 0);
      ctx.lineTo(s * 0.13, s * 0.36);
      ctx.lineTo(-s * 0.13, s * 0.36);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
      // Sculpted bronze quadriga plinth atop attic
      l4Box34(ctx, -s * 0.22, -s * 0.12, s * 0.44, s * 0.14, s * 0.06, AP.c1035, AP.c1036, AP.c1037);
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
      l4Box34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.68, s * 0.07, AP.c1038, AP.c1039, AP.c1040);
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
          AP.c1041,
          AP.c1042,
          AP.c1043,
          AP.c1044,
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
        facadeColor: AP.c1045,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Octagonal drum + ribbed terracotta Brunelleschi dome + white lantern
      l4Cylinder34(ctx, 0, -s * 0.06, s * 0.23, s * 0.14, [AP.c776, AP.c978, AP.c746], AP.c1046, AP.c758);
      l4Dome34(ctx, 0, -s * 0.14, s * 0.22, s * 0.02, [AP.c1047, AP.c1048, AP.c1049], 8);
      l4Dome34(ctx, 0, -s * 0.18, s * 0.06, 0, [AP.c1050, AP.c305, AP.c1051], 0);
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
        facadeColor: AP.c1052,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Grand verdigris copper auditorium dome + warm marquee glow
      l4Dome34(ctx, 0, -s * 0.08, s * 0.2, s * 0.05, [AP.c1053, AP.c1054, AP.c1055], 8);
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
        facadeColor: AP.c1056,
        timberFrame: false,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Classical columned portico on south entry
      l4Box34(ctx, -s * 0.18, s * 0.08, s * 0.36, s * 0.14, s * 0.14, AP.c1057, AP.c1058, AP.c1059);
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
        [AP.c797, AP.c1060, AP.c1061],
        AP.c983,
        AP.c758,
      );
      l4Dome34(ctx, 0, -s * 0.05, s * 0.31, s * 0.03, [AP.c1062, AP.c1063, AP.c1064], 8);
      // Telescope aperture slit
      ctx.save();
      ctx.fillStyle = AP.c1065;
      ctx.strokeStyle = AP.c1066;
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
        facadeColor: AP.c1067,
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Stone buttresses along south wall
      for (const bx of [-s * 0.32, 0, s * 0.32]) {
        l4Box34(ctx, bx - s * 0.04, s * 0.14, s * 0.08, s * 0.08, s * 0.14, AP.c749, AP.c1012, AP.c746);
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
        facadeColor: AP.c1068,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Twin skylight thermal steam domes
      for (const ox of [-s * 0.2, s * 0.2]) {
        l4Dome34(ctx, ox, -s * 0.08, s * 0.13, s * 0.02, [AP.c1069, AP.c1070, AP.c1071], 6);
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
      l4Box34(ctx, -s * 0.24, -s * 0.14, s * 0.48, s * 0.46, s * 0.04, AP.c979, AP.c761, AP.c306);
      l4OctagonFountain34(ctx, 0, s * 0.08, s * 0.09);
      // North main corps de logis
      l4PitchedBuilding34(ctx, -s * 0.46, -s * 0.38, s * 0.92, s * 0.22, s * 0.12, "slate", true, {
        facadeColor: AP.c1072,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Central palace cupola
      l4Dome34(ctx, 0, -s * 0.28, s * 0.11, s * 0.03, [AP.c1073, AP.c1074, AP.c1075], 8);
      // East & West Baroque wings
      l4PitchedBuilding34(ctx, -s * 0.46, -s * 0.14, s * 0.22, s * 0.4, s * 0.12, "slate", false, {
        facadeColor: AP.c752,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      l4PitchedBuilding34(ctx, s * 0.24, -s * 0.14, s * 0.22, s * 0.4, s * 0.12, "slate", false, {
        facadeColor: AP.c752,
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
        facadeColor: AP.c1076,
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
          [AP.c1077, AP.c1078, AP.c1079],
          AP.c1080,
          AP.c1081,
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
      l4Box34(ctx, -b * 0.5, -b * 0.48, b, b * 0.88, s * 0.1, AP.c1082, AP.c1083, AP.c1084);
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
          { facadeColor: AP.c1085, timberFrame: true, litWindows: false, rng },
        );
      }
    },
  },
  ...TIER3_HISTORICAL_ASSETS_EXTRA,
];
