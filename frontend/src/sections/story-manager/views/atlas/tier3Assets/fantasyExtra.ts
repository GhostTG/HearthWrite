import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4OctagonFountain34, l4PitchedBuilding34, l4StoneBridge34, l4TimberBridge34 } from "./level4Primitives";
import { drawStoneCobbleYard, drawWoodenShipHull } from "./fantasy";

export const TIER3_FANTASY_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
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
        [AP.c857, AP.c834, AP.c751],
        AP.c768,
        AP.c750,
        [0.48],
        AP.c720,
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.27, s * 0.03, [AP.c858, AP.c859, AP.c860], 8);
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
      l4Box34(ctx, -w * 0.46, -h * 0.32, w * 0.92, h * 0.72, s * 0.14, AP.c861, AP.c862, AP.c863);
      // Striped fabric awning
      const stripeCol = rng() > 0.5 ? AP.c864 : AP.c865;
      ctx.save();
      ctx.fillStyle = AP.c866;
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
      ctx.strokeStyle = AP.c867;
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
        l4Cylinder34(ctx, bx, by, s * 0.045, s * 0.06, [AP.c868, AP.c869, AP.c870], AP.c871, AP.c872);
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
      l4Box34(ctx, -s * 0.2, -s * 0.2, s * 0.36, s * 0.32, s * 0.16, AP.c873, AP.c789, AP.c739);
      l4Cylinder34(ctx, -s * 0.02, -s * 0.08, s * 0.08, s * 0.12, [AP.c874, AP.c875, AP.c876], AP.c877, AP.c789);
      // Diagonal jib arm & hanging cargo crate
      ctx.save();
      ctx.strokeStyle = AP.c878;
      ctx.lineWidth = 5.4;
      ctx.beginPath();
      ctx.moveTo(-s * 0.02, -s * 0.12);
      ctx.lineTo(s * 0.34, s * 0.24);
      ctx.stroke();
      ctx.strokeStyle = AP.c879;
      ctx.lineWidth = 2.6;
      ctx.stroke();
      ctx.restore();
      l4Box34(ctx, s * 0.24, s * 0.16, s * 0.16, s * 0.14, s * 0.09, AP.c880, AP.c881, AP.c882);
    },
  },
  {
    id: "fan_cargo_cog",
    name: "Medieval Cargo Cog",
    category: "fantasy",
    domain: "vehicle",
    footprintM: [16, 7],
    draw: (ctx, s) => {
      drawWoodenShipHull(ctx, s * 0.44, s * 0.2, AP.c883, AP.c874, AP.c884);
      // Aft & fore castles
      l4Box34(ctx, -s * 0.38, -s * 0.12, s * 0.16, s * 0.22, s * 0.08, AP.c885, AP.c886, AP.c887);
      // Billowing square sail
      ctx.save();
      const sg = ctx.createLinearGradient(-s * 0.06, -s * 0.28, s * 0.1, s * 0.28);
      sg.addColorStop(0, AP.c888);
      sg.addColorStop(1, AP.c889);
      ctx.fillStyle = sg;
      ctx.strokeStyle = AP.c759;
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
      drawWoodenShipHull(ctx, s * 0.42, s * 0.16, AP.c890, AP.c862, AP.c891);
      // Swept triangular lateen sail
      ctx.save();
      const sg = ctx.createLinearGradient(-s * 0.1, -s * 0.26, s * 0.2, s * 0.24);
      sg.addColorStop(0, AP.c892);
      sg.addColorStop(1, AP.c893);
      ctx.fillStyle = sg;
      ctx.strokeStyle = AP.c894;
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
      drawWoodenShipHull(ctx, s * 0.34, s * 0.14, AP.c895, AP.c896, AP.c897);
      ctx.save();
      ctx.strokeStyle = AP.c898;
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
      l4Box34(ctx, -w * 0.48, -h * 0.3, w * 0.96, h * 0.65, s * 0.1, AP.c899, AP.c874, AP.c900);
      // Arched canvas hoop tilt
      ctx.save();
      const cg = ctx.createLinearGradient(0, -h * 0.54, 0, h * 0.34);
      cg.addColorStop(0, AP.c901);
      cg.addColorStop(0.55, AP.c902);
      cg.addColorStop(1, AP.c903);
      ctx.fillStyle = cg;
      ctx.strokeStyle = AP.c759;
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
      l4Box34(ctx, -s * 0.32, -s * 0.22, s * 0.28, s * 0.22, s * 0.14, AP.c904, AP.c905, AP.c906);
      l4Box34(ctx, -s * 0.02, -s * 0.16, s * 0.24, s * 0.2, s * 0.12, AP.c907, AP.c908, AP.c909);
      l4Cylinder34(
        ctx,
        s * 0.2,
        s * 0.12,
        s * 0.13,
        s * 0.18,
        [AP.c910, AP.c911, AP.c912],
        AP.c913,
        AP.c914,
        [0.3, 0.72],
        AP.c915,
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
      l4Box34(ctx, -s * 0.46, -s * 0.14, s * 0.92, s * 0.22, s * 0.18, AP.c749, AP.c916, AP.c754);
      // Battlement merlons along north parapet
      for (let i = 0; i < 5; i++) {
        const mx = -s * 0.44 + i * s * 0.19;
        l4Box34(ctx, mx, -s * 0.16, s * 0.12, s * 0.08, s * 0.05, AP.c917, AP.c918, AP.c919);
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
      l4Box34(ctx, -s * 0.34, -s * 0.18, s * 0.18, s * 0.24, s * 0.2, AP.c303, AP.c920, AP.c921);
      l4Box34(ctx, s * 0.16, -s * 0.18, s * 0.18, s * 0.24, s * 0.2, AP.c303, AP.c920, AP.c921);
      l4Box34(ctx, -s * 0.38, -s * 0.22, s * 0.76, s * 0.16, s * 0.09, AP.c922, AP.c923, AP.c201);
      // Glowing rune sigil on lintel
      ctx.save();
      ctx.fillStyle = AP.c924;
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
        [AP.c910, AP.c925, AP.c912],
        AP.c926,
        AP.c914,
        [0.45],
        AP.c927,
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.22, 0, [AP.c928, AP.c929, AP.c930], 6);
      ctx.save();
      ctx.translate(0, -s * 0.04);
      ctx.rotate(0.35);
      for (let i = 0; i < 4; i++) {
        ctx.rotate(Math.PI * 0.5);
        ctx.fillStyle = AP.c931;
        ctx.strokeStyle = AP.c932;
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
        [AP.c933, AP.c934, AP.c935],
        AP.c936,
        AP.c937,
        [0.5],
        AP.c938,
      );
      l4Dome34(ctx, 0, -s * 0.1, s * 0.25, s * 0.02, [AP.c939, AP.c940, AP.c941], 8);
      // Brass astrolabe ring finial
      l4Dome34(ctx, 0, -s * 0.16, s * 0.085, 0, [AP.c942, AP.c938, AP.c943], 0);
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
      l4Cylinder34(ctx, 0, s * 0.04, s * 0.075, s * 0.36, [AP.c944, AP.c883, AP.c945], AP.c946, AP.c947);
      // Directional wooden signboards
      l4Box34(ctx, -s * 0.36, -s * 0.18, s * 0.42, s * 0.11, s * 0.04, AP.c880, AP.c948, AP.c949);
      l4Box34(ctx, -s * 0.04, -s * 0.04, s * 0.4, s * 0.11, s * 0.04, AP.c790, AP.c950, AP.c951);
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
      l4Box34(ctx, -s * 0.4, -s * 0.22, s * 0.8, s * 0.4, s * 0.12, AP.c952, AP.c953, AP.c954);
      // Counterweight box
      l4Box34(ctx, -s * 0.36, -s * 0.14, s * 0.22, s * 0.24, s * 0.16, AP.c955, AP.c956, AP.c957);
      // Throwing arm
      ctx.save();
      ctx.strokeStyle = AP.c878;
      ctx.lineWidth = 5.4;
      ctx.beginPath();
      ctx.moveTo(-s * 0.28, -s * 0.02);
      ctx.lineTo(s * 0.44, -s * 0.02);
      ctx.stroke();
      ctx.strokeStyle = AP.c958;
      ctx.lineWidth = 2.6;
      ctx.stroke();
      // Sling stone
      ctx.fillStyle = AP.c959;
      ctx.strokeStyle = AP.c070;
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
      l4Box34(ctx, -s * 0.28, -s * 0.14, s * 0.56, s * 0.34, s * 0.12, AP.c596, AP.c960, AP.c961);
      // Ethereal cyan rune bloom
      l4GlowBloom(ctx, 0, -s * 0.14, s * 0.46, "rgba(130,245,255,0.85)", "rgba(54,190,235,0.32)");
      // Tapered 3/4 obsidian obelisk shaft
      ctx.save();
      ctx.fillStyle = AP.c962;
      ctx.strokeStyle = AP.c963;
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
      ctx.fillStyle = AP.c964;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.42);
      ctx.lineTo(0, s * 0.1);
      ctx.lineTo(-s * 0.16, s * 0.1);
      ctx.lineTo(-s * 0.13, -s * 0.28);
      ctx.closePath();
      ctx.fill();
      // Glowing vertical runes
      ctx.strokeStyle = AP.c965;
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
        [AP.c966, AP.c967, AP.c968],
        AP.c839,
        AP.c969,
        [0.45],
        AP.c970,
      );
      l4Dome34(ctx, -s * 0.34, -s * 0.17, s * 0.14, 0, [AP.c971, AP.c972, AP.c973], 6);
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
        facadeColor: AP.c974,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Glass greenhouse lean-to on east side with emerald herb glow
      l4Box34(ctx, s * 0.26, -s * 0.18, s * 0.18, s * 0.28, s * 0.12, AP.c975, AP.c976, AP.c977);
      l4GlowBloom(ctx, s * 0.35, -s * 0.04, s * 0.16, "rgba(130,248,186,0.6)", "rgba(48,190,124,0.2)");
    },
  },
];
