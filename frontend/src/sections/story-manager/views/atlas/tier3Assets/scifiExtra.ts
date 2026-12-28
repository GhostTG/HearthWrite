import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4MetalPanel } from "./level4Primitives";
import { SCI_OUTLINE, CYAN_CORE, CYAN_MID, AMBER_CORE, AMBER_MID, drawHazardStripe, drawHexPrism34 } from "./scifi";

export const TIER3_SCIFI_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
{
    id: "sci_wind_turbine",
    name: "Vertical Wind Turbine",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const r = s * 0.38;
      l4ContactShadow(ctx, s * 0.08, s * 0.14, r * 0.62, r * 0.36, 0.36);
      l4Cylinder34(
        ctx,
        0,
        s * 0.04,
        s * 0.12,
        s * 0.24,
        [AP.c2157, AP.c2229, AP.c2156],
        AP.c2254,
        AP.c1402,
        [0.5],
        AP.c2126,
        SCI_OUTLINE,
      );
      // 3 aerodynamic titanium rotor blades
      for (let i = 0; i < 3; i++) {
        const a = (i / 3) * Math.PI * 2 - 0.45;
        ctx.save();
        ctx.translate(0, -s * 0.08);
        ctx.rotate(a);
        ctx.fillStyle = AP.c2255;
        ctx.strokeStyle = SCI_OUTLINE;
        ctx.lineWidth = 1.15;
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.035);
        ctx.lineTo(r, -s * 0.015);
        ctx.lineTo(r, s * 0.02);
        ctx.lineTo(0, s * 0.035);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
        ctx.restore();
      }
      ctx.fillStyle = AP.c2256;
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.arc(0, -s * 0.08, s * 0.07, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
    },
  },
  {
    id: "sci_shade_pavilion",
    name: "Tensioned Plaza Pavilion",
    category: "scifi",
    domain: "prop",
    footprintM: [6, 4],
    draw: (ctx, s) => {
      const w = s * 0.74;
      const h = s * 0.42;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c2257, AP.c2258, AP.c2259, SCI_OUTLINE, 5);
      l4MetalPanel(ctx, -w * 0.4, -h * 0.34, w * 0.8, h * 0.36, AP.c2260, AP.c2261);
      // Subtle cyan plaza under-lighting
      l4GlowBloom(ctx, 0, h * 0.3, s * 0.2, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_alloy_pier",
    name: "Alloy Docking Pier",
    category: "scifi",
    domain: "maritime",
    footprintM: [8, 16],
    draw: (ctx, s) => {
      const w = s * 0.46;
      const h = s * 0.84;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.09, AP.c2214, AP.c2262, AP.c2263, SCI_OUTLINE, 2);
      // Deck seams
      ctx.strokeStyle = "rgba(13, 19, 28, 0.35)";
      ctx.lineWidth = 0.9;
      for (let i = 1; i < 6; i++) {
        const py = -h * 0.5 + (i / 6) * h;
        ctx.beginPath();
        ctx.moveTo(-w * 0.48, py);
        ctx.lineTo(w * 0.48, py);
        ctx.stroke();
      }
      drawHazardStripe(ctx, -w * 0.46, h * 0.32, w * 0.92, h * 0.12);
      // Mooring beacons
      for (const bx of [-w * 0.34, w * 0.34]) {
        ctx.fillStyle = AP.c2127;
        ctx.beginPath();
        ctx.arc(bx, h * 0.38, Math.max(2, s * 0.03), 0, Math.PI * 2);
        ctx.fill();
        l4GlowBloom(ctx, bx, h * 0.38, s * 0.14, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_gantry_crane",
    name: "Automated Gantry Crane",
    category: "scifi",
    domain: "maritime",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      const b = s * 0.34;
      l4Box34(ctx, -b * 0.5, -b * 0.5, b, b, s * 0.12, AP.c2264, AP.c2265, AP.c2266, SCI_OUTLINE, 2);
      drawHazardStripe(ctx, -b * 0.46, b * 0.18, b * 0.92, b * 0.22);
      // Angled crane boom arm
      ctx.save();
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = Math.max(4.5, s * 0.09);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.04);
      ctx.lineTo(s * 0.36, s * 0.28);
      ctx.stroke();
      ctx.strokeStyle = AP.c2267;
      ctx.lineWidth = Math.max(2.4, s * 0.048);
      ctx.stroke();
      ctx.restore();
      l4GlowBloom(ctx, s * 0.36, s * 0.28, s * 0.14, AMBER_CORE, AMBER_MID);
    },
  },
  {
    id: "sci_hydro_barge",
    name: "Heavy Cargo Hydro-Barge",
    category: "scifi",
    domain: "vehicle",
    footprintM: [18, 8],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.36;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c2214, AP.c2119, AP.c2241, SCI_OUTLINE, 6);
      // Cargo containers on deck
      l4Box34(ctx, -w * 0.36, -h * 0.34, w * 0.26, h * 0.64, s * 0.06, AP.c2268, AP.c2269, AP.c2270, SCI_OUTLINE, 1);
      l4Box34(ctx, -w * 0.06, -h * 0.34, w * 0.26, h * 0.64, s * 0.06, AP.c2271, AP.c2272, AP.c2273, SCI_OUTLINE, 1);
      // Bridge cabin
      l4Box34(ctx, w * 0.24, -h * 0.3, w * 0.18, h * 0.56, s * 0.07, AP.c2274, AP.c2132, AP.c2165, SCI_OUTLINE, 2);
      l4GlowBloom(ctx, -w * 0.46, 0, s * 0.14, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_trimaran_skimmer",
    name: "Trimaran Survey Skimmer",
    category: "scifi",
    domain: "vehicle",
    footprintM: [14, 6],
    draw: (ctx, s) => {
      const rx = s * 0.43;
      l4ContactShadow(ctx, 2, 5, rx * 0.9, s * 0.18, 0.38);
      // Side outrigger sponsons
      l4MetalPanel(ctx, -rx * 0.55, -s * 0.24, rx * 0.9, s * 0.09, AP.c2275, AP.c2276);
      l4MetalPanel(ctx, -rx * 0.55, s * 0.15, rx * 0.9, s * 0.09, AP.c2275, AP.c2276);
      // Crossbeam
      ctx.fillStyle = AP.c2277;
      ctx.fillRect(-rx * 0.18, -s * 0.2, rx * 0.16, s * 0.4);
      // Main sleek hull
      ctx.fillStyle = AP.c2278;
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(-rx, 0);
      ctx.lineTo(-rx * 0.25, -s * 0.12);
      ctx.lineTo(rx, 0);
      ctx.lineTo(-rx * 0.25, s * 0.12);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Cockpit canopy
      ctx.fillStyle = AP.c2279;
      ctx.beginPath();
      ctx.ellipse(s * 0.06, 0, s * 0.11, s * 0.055, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, -rx * 0.9, 0, s * 0.14, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_dredger_drone",
    name: "Autonomous Canal Drone",
    category: "scifi",
    domain: "vehicle",
    footprintM: [5, 3],
    draw: (ctx, s) => {
      const w = s * 0.62;
      const h = s * 0.36;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.07, AP.c2280, AP.c2281, AP.c2282, SCI_OUTLINE, 5);
      ctx.fillStyle = AP.c2127;
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.arc(w * 0.16, 0, s * 0.085, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      l4GlowBloom(ctx, w * 0.16, 0, s * 0.16, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_colony_rover",
    name: "Six-Wheel Colony Rover",
    category: "scifi",
    domain: "vehicle",
    footprintM: [7, 4],
    draw: (ctx, s) => {
      const w = s * 0.64;
      const h = s * 0.34;
      // 6 rugged wheels
      ctx.fillStyle = AP.c400;
      for (const wx of [-w * 0.36, 0, w * 0.36]) {
        ctx.fillRect(wx - w * 0.09, -h * 0.62, w * 0.18, h * 0.18);
        ctx.fillRect(wx - w * 0.09, h * 0.44, w * 0.18, h * 0.18);
      }
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c2257, AP.c2283, AP.c2119, SCI_OUTLINE, 4);
      // Panoramic cyan visor
      l4MetalPanel(ctx, w * 0.12, -h * 0.34, w * 0.28, h * 0.68, AP.c2284, AP.c2285);
      // Rear equipment pack
      l4MetalPanel(ctx, -w * 0.4, -h * 0.32, w * 0.32, h * 0.64, AP.c2118, AP.c2286, AP.c2287);
    },
  },
  {
    id: "sci_cargo_pods",
    name: "Stacked Alloy Cargo Pods",
    category: "scifi",
    domain: "prop",
    footprintM: [5, 4],
    draw: (ctx, s) => {
      const u = s * 0.28;
      l4Box34(ctx, -u * 1.05, -u * 0.72, u * 0.96, u * 0.76, s * 0.08, AP.c2268, AP.c2288, AP.c2289, SCI_OUTLINE, 2);
      l4Box34(ctx, u * 0.06, -u * 0.58, u * 0.96, u * 0.76, s * 0.08, AP.c2290, AP.c2291, AP.c2273, SCI_OUTLINE, 2);
      l4Box34(ctx, -u * 0.44, u * 0.1, u * 0.96, u * 0.72, s * 0.09, AP.c2181, AP.c2292, AP.c2277, SCI_OUTLINE, 2);
    },
  },
  {
    id: "sci_barrier_wall",
    name: "Energy Barrier Wall",
    category: "scifi",
    domain: "fortification",
    footprintM: [16, 4],
    draw: (ctx, s) => {
      const w = s * 0.9;
      const h = s * 0.22;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.1, AP.c2293, AP.c2276, AP.c2263, SCI_OUTLINE, 2);
      // Emissive plasma barrier rail
      ctx.fillStyle = AP.c2294;
      ctx.fillRect(-w * 0.46, -h * 0.14, w * 0.92, h * 0.28);
      l4GlowBloom(ctx, 0, 0, s * 0.26, CYAN_CORE, CYAN_MID);
      // End emitter pylons
      l4Box34(ctx, -w * 0.52, -h * 0.65, w * 0.12, h * 1.3, s * 0.12, AP.c2121, AP.c2203, AP.c2173, SCI_OUTLINE, 2);
      l4Box34(ctx, w * 0.4, -h * 0.65, w * 0.12, h * 1.3, s * 0.12, AP.c2121, AP.c2203, AP.c2173, SCI_OUTLINE, 2);
    },
  },
  {
    id: "sci_orbital_uplink",
    name: "Orbital Comms Dish",
    category: "scifi",
    domain: "civic",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4Cylinder34(
        ctx,
        0,
        s * 0.08,
        r * 0.92,
        s * 0.14,
        [AP.c2295, AP.c1338, AP.c2125],
        AP.c2140,
        AP.c2296,
        [0.5],
        AP.c2297,
        SCI_OUTLINE,
      );
      l4Dome34(ctx, -r * 0.08, -s * 0.06, r * 0.72, 0, [AP.c2298, AP.c2299, AP.c2300], 4, SCI_OUTLINE);
      ctx.fillStyle = AP.c2301;
      ctx.beginPath();
      ctx.arc(-r * 0.08, -s * 0.06, r * 0.2, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, -r * 0.08, -s * 0.06, r * 0.55, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_cryo_pods",
    name: "Cryo-Pod Array",
    category: "scifi",
    domain: "building",
    footprintM: [10, 8],
    draw: (ctx, s) => {
      const w = s * 0.8;
      const h = s * 0.5;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.1, AP.c2164, AP.c2302, AP.c2303, SCI_OUTLINE, 3);
      for (const dx of [-w * 0.27, 0, w * 0.27]) {
        l4MetalPanel(ctx, dx - w * 0.1, -h * 0.36, w * 0.2, h * 0.72, AP.c2304, AP.c2305, AP.c2306);
        l4GlowBloom(ctx, dx, 0, s * 0.14, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_drone_bay",
    name: "Autonomous Drone Bay",
    category: "scifi",
    domain: "vehicle",
    footprintM: [12, 10],
    draw: (ctx, s) => {
      const w = s * 0.82;
      const h = s * 0.58;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.12, AP.c2307, AP.c2157, AP.c2308, SCI_OUTLINE, 2);
      // Recessed launch bay
      ctx.fillStyle = AP.c379;
      ctx.fillRect(-w * 0.34, -h * 0.32, w * 0.68, h * 0.64);
      ctx.strokeStyle = AP.c2309;
      ctx.lineWidth = 1.6;
      ctx.strokeRect(-w * 0.34, -h * 0.32, w * 0.68, h * 0.64);
      // Parked scout drone inside bay
      l4MetalPanel(ctx, -w * 0.14, -h * 0.14, w * 0.28, h * 0.28, AP.c2310, AP.c2122, AP.c2311);
      drawHazardStripe(ctx, -w * 0.44, h * 0.36, w * 0.88, h * 0.1);
      l4GlowBloom(ctx, 0, 0, s * 0.18, AMBER_CORE, AMBER_MID);
    },
  },
  {
    id: "sci_plasma_conduit",
    name: "Plasma Power Conduit",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [16, 4],
    draw: (ctx, s) => {
      const w = s * 0.9;
      const h = s * 0.22;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c2312, AP.c2120, AP.c2160, SCI_OUTLINE, 2);
      ctx.fillStyle = AP.c2313;
      ctx.fillRect(-w * 0.46, -h * 0.18, w * 0.92, h * 0.36);
      // Clamp collars
      for (const cx of [-w * 0.28, 0, w * 0.28]) {
        l4MetalPanel(ctx, cx - w * 0.05, -h * 0.62, w * 0.1, h * 1.24, AP.c2275, AP.c2220);
      }
      l4GlowBloom(ctx, 0, 0, s * 0.24, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_beacon_spire",
    name: "Nav Beacon Spire",
    category: "scifi",
    domain: "fortification",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      const r = s * 0.32;
      l4GlowBloom(ctx, 0, -s * 0.08, r * 1.55, CYAN_CORE, CYAN_MID);
      drawHexPrism34(ctx, 0, s * 0.04, r, s * 0.12, AP.c234, AP.c2173, AP.c2126);
      l4Cylinder34(
        ctx,
        0,
        -s * 0.1,
        r * 0.4,
        s * 0.22,
        [AP.c2314, AP.c2315, AP.c2316],
        AP.c2317,
        AP.c2318,
        [0.4],
        AP.c2287,
        SCI_OUTLINE,
      );
    },
  },
  {
    id: "sci_hydro_tower",
    name: "Hydroponic Spire",
    category: "scifi",
    domain: "civic",
    footprintM: [11, 11],
    draw: (ctx, s) => {
      const r = s * 0.34;
      l4Cylinder34(
        ctx,
        0,
        s * 0.04,
        r,
        s * 0.24,
        [AP.c2319, AP.c2320, AP.c2321],
        AP.c2322,
        AP.c2323,
        [0.32, 0.66],
        AP.c2324,
        SCI_OUTLINE,
      );
      l4Dome34(ctx, 0, -s * 0.1, r * 0.86, 0, [AP.c2325, AP.c2326, AP.c2327], 6, SCI_OUTLINE);
      l4GlowBloom(ctx, 0, -s * 0.1, r * 0.6, CYAN_CORE, CYAN_MID);
    },
  },
  /* --------------------------------------------------------------------------
     4 New Level 4 Sci-Fi Assets (37–40)
  -------------------------------------------------------------------------- */
  {
    id: "sci_shuttle_craft",
    name: "Orbital Dropship Shuttle",
    category: "scifi",
    domain: "vehicle",
    footprintM: [16, 12],
    draw: (ctx, s) => {
      l4ContactShadow(ctx, s * 0.04, s * 0.1, s * 0.42, s * 0.28, 0.42);
      // Swept delta wings
      ctx.fillStyle = AP.c234;
      ctx.strokeStyle = SCI_OUTLINE;
      ctx.lineWidth = 1.35;
      ctx.beginPath();
      ctx.moveTo(s * 0.18, 0);
      ctx.lineTo(-s * 0.28, -s * 0.38);
      ctx.lineTo(-s * 0.38, -s * 0.34);
      ctx.lineTo(-s * 0.24, 0);
      ctx.lineTo(-s * 0.38, s * 0.34);
      ctx.lineTo(-s * 0.28, s * 0.38);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Main titanium fuselage
      ctx.fillStyle = AP.c2328;
      ctx.beginPath();
      ctx.moveTo(s * 0.44, 0);
      ctx.lineTo(s * 0.12, -s * 0.14);
      ctx.lineTo(-s * 0.34, -s * 0.12);
      ctx.lineTo(-s * 0.4, 0);
      ctx.lineTo(-s * 0.34, s * 0.12);
      ctx.lineTo(s * 0.12, s * 0.14);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Cockpit canopy & amber fuselage stripe
      ctx.fillStyle = AP.c2329;
      ctx.beginPath();
      ctx.ellipse(s * 0.16, 0, s * 0.11, s * 0.055, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      ctx.fillStyle = AP.c2330;
      ctx.fillRect(-s * 0.22, -s * 0.045, s * 0.22, s * 0.09);
      // Twin thruster blooms
      l4GlowBloom(ctx, -s * 0.4, -s * 0.06, s * 0.16, CYAN_CORE, CYAN_MID);
      l4GlowBloom(ctx, -s * 0.4, s * 0.06, s * 0.16, CYAN_CORE, CYAN_MID);
    },
  },
  {
    id: "sci_holo_monument",
    name: "Holographic Spire Plaza",
    category: "scifi",
    domain: "civic",
    footprintM: [16, 16],
    draw: (ctx, s) => {
      const r = s * 0.4;
      // Stepped octagonal/hex civic plinth
      drawHexPrism34(ctx, 0, s * 0.04, r, s * 0.09, AP.c2234, AP.c2162, AP.c2331);
      drawHexPrism34(ctx, 0, -s * 0.01, r * 0.64, s * 0.08, AP.c2332, AP.c2333, AP.c2334);
      // Projector emitter core
      l4Cylinder34(
        ctx,
        0,
        -s * 0.06,
        r * 0.3,
        s * 0.1,
        [AP.c2335, AP.c2336, AP.c2337],
        AP.c2338,
        AP.c2339,
        [],
        AP.c2227,
        SCI_OUTLINE,
      );
      // Floating holographic polyhedron spire
      l4GlowBloom(ctx, 0, -s * 0.18, r * 0.92, CYAN_CORE, CYAN_MID);
      ctx.save();
      ctx.fillStyle = "rgba(110, 244, 255, 0.58)";
      ctx.strokeStyle = AP.c1355;
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.38);
      ctx.lineTo(s * 0.12, -s * 0.18);
      ctx.lineTo(0, -s * 0.04);
      ctx.lineTo(-s * 0.12, -s * 0.18);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    },
  },
  {
    id: "sci_maglev_bridge",
    name: "Maglev Energy Bridge",
    category: "scifi",
    domain: "infrastructure",
    footprintM: [26, 8],
    draw: (ctx, s) => {
      const w = s * 0.92;
      const h = s * 0.3;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.08, 4, 8, 0.42);
      // Deck span
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c2293, AP.c2276, AP.c2263, SCI_OUTLINE, 2);
      // Dual luminous maglev guide rails
      ctx.fillStyle = AP.c2340;
      ctx.fillRect(-w * 0.48, -h * 0.24, w * 0.96, h * 0.14);
      ctx.fillRect(-w * 0.48, h * 0.1, w * 0.96, h * 0.14);
      // 4 energy arch pylons
      for (const px of [-w * 0.32, w * 0.32]) {
        l4Box34(ctx, px - w * 0.05, -h * 0.68, w * 0.1, h * 0.26, s * 0.08, AP.c2341, AP.c2342, AP.c2165, SCI_OUTLINE, 1);
        l4Box34(ctx, px - w * 0.05, h * 0.42, w * 0.1, h * 0.26, s * 0.08, AP.c2341, AP.c2342, AP.c2165, SCI_OUTLINE, 1);
        l4GlowBloom(ctx, px, 0, s * 0.18, CYAN_CORE, CYAN_MID);
      }
    },
  },
  {
    id: "sci_mech_bay",
    name: "Exo-Mech Hangar Bay",
    category: "scifi",
    domain: "building",
    footprintM: [22, 18],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.58;
      // Main armored hangar volume
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.16, AP.c2122, AP.c2286, AP.c2343, SCI_OUTLINE, 2);
      // Reinforced roof blast doors
      l4MetalPanel(ctx, -w * 0.38, -h * 0.38, w * 0.36, h * 0.72, AP.c2344, AP.c2345, AP.c2287);
      l4MetalPanel(ctx, w * 0.02, -h * 0.38, w * 0.36, h * 0.72, AP.c2344, AP.c2345, AP.c2287);
      // Hazard bay apron
      drawHazardStripe(ctx, -w * 0.46, h * 0.34, w * 0.92, h * 0.12);
      // Open mech bay door on south elevation with amber work lights
      l4MetalPanel(ctx, -w * 0.22, h * 0.5 + s * 0.02, w * 0.44, s * 0.12, AP.c2346, AP.c1354);
      l4GlowBloom(ctx, 0, h * 0.5 + s * 0.08, s * 0.22, AMBER_CORE, AMBER_MID);
    },
  },
];
