import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4MetalPanel, l4PitchedBuilding34, l4StoneBridge34, l4WoodPlanks } from "./level4Primitives";
import { drawHistShipHull, drawRegularPoly } from "./historical";

export const TIER3_HISTORICAL_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
{
    id: "hist_pagoda_pavilion",
    name: "Tiered Pagoda Pavilion",
    category: "historical",
    domain: "civic",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      // Three-tiered curved crimson lacquer pagoda
      l4Box34(ctx, -s * 0.38, -s * 0.24, s * 0.76, s * 0.48, s * 0.14, AP.c1086, AP.c1087, AP.c1088);
      l4Box34(ctx, -s * 0.27, -s * 0.24, s * 0.54, s * 0.34, s * 0.12, AP.c1089, AP.c1090, AP.c1091);
      l4Box34(ctx, -s * 0.17, -s * 0.24, s * 0.34, s * 0.22, s * 0.09, AP.c1092, AP.c1093, AP.c1094);
      // Gold spire finial
      l4Dome34(ctx, 0, -s * 0.16, s * 0.075, 0, [AP.c1095, AP.c1096, AP.c1097], 0);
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
      l4Box34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.64, s * 0.14, AP.c1098, AP.c1099, AP.c1100);
      l4Box34(ctx, -s * 0.3, -s * 0.28, s * 0.6, s * 0.44, s * 0.12, AP.c1101, AP.c1102, AP.c1103);
      l4Box34(ctx, -s * 0.18, -s * 0.2, s * 0.36, s * 0.26, s * 0.1, AP.c1104, AP.c1105, AP.c1106);
      // Grand central ceremonial staircase
      l4Box34(ctx, -s * 0.06, s * 0.02, s * 0.12, s * 0.34, s * 0.06, AP.c1107, AP.c1108, AP.c1106);
    },
  },
  {
    id: "hist_stone_obelisk",
    name: "Plaza Obelisk Monument",
    category: "historical",
    domain: "civic",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.26, -s * 0.1, s * 0.52, s * 0.3, s * 0.12, AP.c775, AP.c1109, AP.c1110);
      ctx.save();
      // Tapered granite obelisk shaft
      ctx.fillStyle = AP.c1019;
      ctx.strokeStyle = AP.c1111;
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
      ctx.fillStyle = AP.c1112;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(s * 0.12, -s * 0.28);
      ctx.lineTo(s * 0.15, s * 0.1);
      ctx.lineTo(0, s * 0.1);
      ctx.closePath();
      ctx.fill();
      // Gilded pyramidion cap
      ctx.fillStyle = AP.c1113;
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
      l4Box34(ctx, -s * 0.44, -s * 0.22, s * 0.88, s * 0.36, s * 0.16, AP.c761, AP.c306, AP.c1114);
      // Three bronze naval cannons on timber carriages
      for (const ox of [-s * 0.26, 0, s * 0.26]) {
        l4Box34(ctx, ox - s * 0.06, -s * 0.08, s * 0.12, s * 0.14, s * 0.05, AP.c885, AP.c953, AP.c954);
        ctx.save();
        ctx.fillStyle = AP.c1115;
        ctx.strokeStyle = AP.c1116;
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
      drawHistShipHull(ctx, s * 0.46, s * 0.18, AP.c1117, AP.c1118, AP.c1119);
      for (const mx of [-s * 0.14, s * 0.14]) {
        ctx.save();
        const sg = ctx.createLinearGradient(mx - 4, -s * 0.26, mx + 6, s * 0.26);
        sg.addColorStop(0, AP.c1120);
        sg.addColorStop(1, AP.c1121);
        ctx.fillStyle = sg;
        ctx.strokeStyle = AP.c759;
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
      l4Box34(ctx, -s * 0.42, -s * 0.16, s * 0.84, s * 0.28, s * 0.1, AP.c1122, AP.c1123, AP.c1124, AP.c717, 3);
      l4WoodPlanks(ctx, -s * 0.36, -s * 0.11, s * 0.72, s * 0.18, false, AP.c1125, 4);
      // Tarped cargo hold & stern tiller house
      l4Box34(ctx, -s * 0.2, -s * 0.11, s * 0.4, s * 0.18, s * 0.07, AP.c1126, AP.c1127, AP.c1128);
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
      l4Box34(ctx, -s * 0.42, -s * 0.15, s * 0.84, s * 0.24, s * 0.12, AP.c1129, AP.c1130, AP.c441, AP.c1131, 3);
      l4MetalPanel(ctx, -s * 0.12, -s * 0.12, s * 0.48, s * 0.18, AP.c1132, AP.c1133, AP.c1134);
      // Crimson engineer cab
      l4Box34(ctx, -s * 0.42, -s * 0.16, s * 0.28, s * 0.26, s * 0.14, AP.c1135, AP.c1136, AP.c1137);
      // Brass smokestack & headlamp glow
      l4Cylinder34(ctx, s * 0.28, -s * 0.06, s * 0.06, s * 0.12, [AP.c1138, AP.c1139, AP.c1140], AP.c1141, AP.c1142);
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
      l4Box34(ctx, -s * 0.3, -s * 0.16, s * 0.6, s * 0.28, s * 0.14, AP.c1143, AP.c1144, AP.c1145, AP.c1146, 4);
      l4Box34(ctx, -s * 0.18, -s * 0.12, s * 0.36, s * 0.18, s * 0.05, AP.c1147, AP.c1148, AP.c1149);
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
      l4Box34(ctx, -s * 0.3, -s * 0.42, s * 0.6, s * 0.78, s * 0.14, AP.c749, AP.c1012, AP.c762);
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
        l4Cylinder34(ctx, s * 0.22, by, s * 0.04, s * 0.06, [AP.c1150, AP.c1151, AP.c1152], AP.c1153, AP.c1154);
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
      ctx.fillStyle = AP.c1155;
      ctx.strokeStyle = AP.c1156;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-w * 0.5, -h * 0.5, w, h);
      ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);
      ctx.restore();
      // 3/4 Lush grapevine trellis rows
      for (let i = 0; i < 4; i++) {
        const ry = -h * 0.38 + i * (h * 0.23);
        l4Box34(ctx, -w * 0.44, ry, w * 0.88, h * 0.11, s * 0.04, AP.c1157, AP.c1158, AP.c1159, AP.c1160, 2);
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
        [AP.c1161, AP.c1162, AP.c746],
        AP.c1163,
        AP.c028,
        [0.3, 0.65],
        AP.c028,
      );
      l4Cylinder34(
        ctx,
        0,
        -s * 0.16,
        s * 0.11,
        s * 0.1,
        [AP.c1164, AP.c1165, AP.c1166],
        AP.c547,
        AP.c513,
      );
      l4Dome34(ctx, 0, -s * 0.22, s * 0.11, 0, [AP.c1167, AP.c1168, AP.c1169], 6);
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
        [AP.c718, AP.c834, AP.c1170],
        AP.c839,
        AP.c750,
        [0.55],
        AP.c1171,
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.22, 0, [AP.c1172, AP.c547, AP.c1173], 6);
      ctx.save();
      ctx.translate(0, -s * 0.04);
      ctx.rotate(0.55);
      for (let i = 0; i < 4; i++) {
        ctx.rotate(Math.PI * 0.5);
        ctx.fillStyle = AP.c1174;
        ctx.strokeStyle = AP.c1175;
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
      l4Box34(ctx, -s * 0.42, -s * 0.22, s * 0.84, s * 0.42, s * 0.08, AP.c1176, AP.c1039, AP.c1177);
      l4Box34(ctx, -s * 0.16, -s * 0.14, s * 0.32, s * 0.26, s * 0.08, AP.c749, AP.c916, AP.c1178);
      // Central needle obelisk
      l4Box34(ctx, -s * 0.06, -s * 0.24, s * 0.12, s * 0.12, s * 0.24, AP.c1179, AP.c761, AP.c1059);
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
      ctx.fillStyle = AP.c1021;
      ctx.strokeStyle = AP.c993;
      ctx.lineWidth = 1.3;
      drawRegularPoly(ctx, 0, s * 0.07, r, 8, Math.PI / 8);
      ctx.fill();
      ctx.stroke();
      ctx.fillStyle = AP.c839;
      drawRegularPoly(ctx, 0, -s * 0.02, r, 8, Math.PI / 8);
      ctx.fill();
      ctx.stroke();
      ctx.fillStyle = AP.c983;
      drawRegularPoly(ctx, 0, -s * 0.05, r * 0.68, 8, Math.PI / 8);
      ctx.fill();
      ctx.stroke();
      ctx.restore();
      l4Cylinder34(ctx, 0, -s * 0.12, s * 0.08, s * 0.24, [AP.c746, AP.c761, AP.c1180], AP.c978, AP.c1181);
    },
  },
  {
    id: "hist_coastal_bastion",
    name: "Coastal Mortar Bastion",
    category: "historical",
    domain: "fortification",
    footprintM: [12, 8],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.42, -s * 0.24, s * 0.84, s * 0.42, s * 0.16, AP.c1182, AP.c1183, AP.c1184);
      // Recessed mortar pits + bronze siege mortars
      for (const dx of [-s * 0.26, 0, s * 0.26]) {
        l4Cylinder34(ctx, dx, -s * 0.04, s * 0.085, s * 0.09, [AP.c1185, AP.c1186, AP.c1187], AP.c1188, AP.c1189);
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
      l4Box34(ctx, -s * 0.48, -s * 0.2, s * 0.14, s * 0.36, s * 0.16, AP.c1190, AP.c1191, AP.c1192);
      l4Box34(ctx, s * 0.34, -s * 0.2, s * 0.14, s * 0.36, s * 0.16, AP.c1190, AP.c1191, AP.c1192);
      // Covered red-barn timber bridge tunnel
      l4PitchedBuilding34(ctx, -s * 0.38, -s * 0.18, s * 0.76, s * 0.3, s * 0.16, "ochre", true, {
        facadeColor: AP.c1193,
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
        [AP.c1194, AP.c1195, AP.c1196],
        AP.c1197,
        AP.c1198,
      );
      // Warm evening bandstand glow under canopy
      l4GlowBloom(ctx, 0, s * 0.04, s * 0.3, "rgba(255,228,144,0.72)", "rgba(255,158,52,0.22)");
      // Ribbed verdigris copper gazebo roof + brass finial
      l4Dome34(ctx, 0, -s * 0.08, s * 0.32, s * 0.03, [AP.c1053, AP.c1199, AP.c1200], 8);
      l4Dome34(ctx, 0, -s * 0.14, s * 0.065, 0, [AP.c1201, AP.c1202, AP.c1203], 0);
    },
  },
  {
    id: "hist_galleon_ship",
    name: "Three-Masted Galleon",
    category: "historical",
    domain: "maritime",
    footprintM: [26, 9],
    draw: (ctx, s) => {
      drawHistShipHull(ctx, s * 0.48, s * 0.2, AP.c1204, AP.c1205, AP.c1119);
      // High gilded stern sterncastle
      l4Box34(ctx, -s * 0.44, -s * 0.13, s * 0.18, s * 0.24, s * 0.1, AP.c1206, AP.c1207, AP.c1208);
      l4GlowBloom(ctx, -s * 0.42, s * 0.02, s * 0.12, "rgba(255,224,132,0.72)", "rgba(255,146,40,0.22)");
      // Three billowing square sails (mizzen, main, fore)
      for (const [mx, sh] of [
        [-s * 0.2, s * 0.22],
        [0, s * 0.3],
        [s * 0.2, s * 0.24],
      ] as const) {
        ctx.save();
        const sg = ctx.createLinearGradient(mx - 4, -sh, mx + 8, sh);
        sg.addColorStop(0, AP.c1209);
        sg.addColorStop(1, AP.c1121);
        ctx.fillStyle = sg;
        ctx.strokeStyle = AP.c759;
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
      l4Box34(ctx, -s * 0.36, -s * 0.2, s * 0.72, s * 0.28, s * 0.26, AP.c749, AP.c1210, AP.c762);
      // Flanking bastions
      for (const tx of [-s * 0.34, s * 0.34]) {
        l4Cylinder34(
          ctx,
          tx,
          0,
          s * 0.16,
          s * 0.3,
          [AP.c765, AP.c834, AP.c748],
          AP.c752,
          AP.c750,
          [0.45],
          AP.c1180,
        );
      }
      // Iron portcullis archway
      ctx.save();
      ctx.fillStyle = AP.c070;
      ctx.beginPath();
      ctx.arc(0, s * 0.18, s * 0.11, Math.PI, 0);
      ctx.lineTo(s * 0.11, s * 0.34);
      ctx.lineTo(-s * 0.11, s * 0.34);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = AP.c1211;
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
