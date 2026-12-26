import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4MetalPanel, l4PitchedBuilding34, l4RockCluster, l4TimberBridge34, l4WoodPlanks } from "./level4Primitives";
import { RUST_CYL, STEEL_CYL, CONCRETE_ROCK, RUST_ROCK, drawConcreteCracks, drawCorrugation, drawMossVines, drawWheelPairs } from "./postApoc";

export const TIER3_POST_APOC_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
/* 21. Broken Salvage Pier */
  {
    id: "pa_sunken_pier",
    name: "Broken Salvage Pier",
    category: "post_apoc",
    domain: "maritime",
    footprintM: [8, 16],
    draw: (ctx, s, rng) => {
      const w = s * 0.4;
      const h = s * 0.76;
      const x = -w * 0.5;
      const y = -h * 0.5;
      l4CastShadowRect(ctx, x, y, w, h * 0.76, 4, 5, 0.36);
      // Weathered timber pier deck
      l4WoodPlanks(ctx, x, y, w, h * 0.72, false, AP.c1958, 7);
      ctx.strokeStyle = AP.c1959;
      ctx.lineWidth = 1.2;
      ctx.strokeRect(x, y, w, h * 0.72);
      // Pilings (including broken submerged pilings at south tip)
      for (const [px, py] of [
        [x + 3, y + 4], [x + w - 3, y + 4],
        [x + 3, y + h * 0.52], [x + w - 3, y + h * 0.52],
        [x + 5, y + h * 0.88], [x + w - 5, y + h * 0.92],
      ]) {
        l4Cylinder34(ctx, px, py, s * 0.045, s * 0.08, RUST_CYL, AP.c1960, AP.c1961);
      }
      // Splintered broken planks at end
      drawMossVines(ctx, 0, y + h * 0.65, w * 0.45, h * 0.14, rng, 3);
    },
  },

  /* 22. Scrap Fighting Pit */
  {
    id: "pa_arena_pit",
    name: "Scrap Fighting Pit",
    category: "post_apoc",
    domain: "civic",
    footprintM: [20, 20],
    draw: (ctx, s, rng) => {
      const r = s * 0.43;
      l4ContactShadow(ctx, 3, 5, r * 1.08, r * 0.88, 0.45);
      // Outer corrugated scrap ring wall
      l4Cylinder34(ctx, 0, 0, r, s * 0.14, RUST_CYL, AP.c1832, AP.c1962, [0.48], AP.c1963);
      // Sunken sandy blood-stained arena floor
      const ag = ctx.createRadialGradient(-r * 0.1, -r * 0.12, r * 0.08, 0, -s * 0.07, r * 0.72);
      ag.addColorStop(0, AP.c1964);
      ag.addColorStop(0.75, AP.c1965);
      ag.addColorStop(1, AP.c1966);
      ctx.fillStyle = ag;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.07, r * 0.72, r * 0.3, 0, 0, Math.PI * 2);
      ctx.fill();
      // Perimeter torch braziers
      for (const a of [0.3, 2.8, 3.6, 5.9]) {
        const bx = Math.cos(a) * r * 0.88;
        const by = -s * 0.07 + Math.sin(a) * r * 0.36;
        l4GlowBloom(ctx, bx, by, s * 0.13, "rgba(255, 212, 118, 0.75)", "rgba(255, 118, 34, 0.25)");
      }
      drawConcreteCracks(ctx, -r * 0.45, -r * 0.25, r * 0.9, r * 0.36, rng, 2);
    },
  },

  /* 23. Concrete Rubble Heap */
  {
    id: "pa_rubble_mound",
    name: "Concrete Rubble Heap",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [10, 8],
    draw: (ctx, s, rng) => {
      l4RockCluster(ctx, -s * 0.12, s * 0.04, s * 0.28, CONCRETE_ROCK, rng, true);
      l4RockCluster(ctx, s * 0.18, -s * 0.04, s * 0.22, RUST_ROCK, rng, false);
      // Bent rebar spikes poking from heap
      ctx.strokeStyle = AP.c1967;
      ctx.lineWidth = 1.4;
      for (let i = 0; i < 3; i++) {
        const bx = (rng() - 0.5) * s * 0.32;
        const by = (rng() - 0.5) * s * 0.18;
        ctx.beginPath();
        ctx.moveTo(bx, by);
        ctx.lineTo(bx + (rng() - 0.5) * s * 0.26, by - s * 0.16);
        ctx.stroke();
      }
    },
  },

  /* 24. Chemical Seep Pool */
  {
    id: "pa_toxic_pool",
    name: "Chemical Seep Pool",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      const rx = s * 0.4;
      const ry = s * 0.28;
      l4ContactShadow(ctx, 2, 3, rx * 1.08, ry * 1.1, 0.36);
      // Muddy stained bank
      ctx.fillStyle = AP.c1968;
      ctx.strokeStyle = AP.c1969;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, 0, rx, ry, 0.14, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Glowing toxic green chemical surface
      const tg = ctx.createRadialGradient(-rx * 0.15, -ry * 0.12, rx * 0.08, 0, 0, rx * 0.85);
      tg.addColorStop(0, AP.c1970);
      tg.addColorStop(0.52, AP.c1971);
      tg.addColorStop(1, AP.c1972);
      ctx.fillStyle = tg;
      ctx.beginPath();
      ctx.ellipse(0, 0, rx * 0.84, ry * 0.78, 0.14, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, -rx * 0.08, -ry * 0.05, rx * 1.15, "rgba(184, 255, 92, 0.52)", "rgba(92, 200, 44, 0.2)");
      // Bubbling pockets + half-sunk rusted drum
      ctx.fillStyle = AP.c1973;
      for (let i = 0; i < 4; i++) {
        ctx.beginPath();
        ctx.arc((rng() - 0.5) * rx * 0.9, (rng() - 0.5) * ry * 0.7, 1.5 + rng() * 2, 0, Math.PI * 2);
        ctx.fill();
      }
      l4Cylinder34(ctx, rx * 0.42, -ry * 0.22, s * 0.075, s * 0.09, RUST_CYL, AP.c1974, AP.c1975);
    },
  },

  /* 25. Armored Convoy Rig */
  {
    id: "pa_convoy_truck",
    name: "Armored Convoy Rig",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [14, 4],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.28;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.04;
      drawWheelPairs(ctx, x, y + s * 0.04, w, h, [0.16, 0.46, 0.82], s * 0.11, s * 0.06);
      // Armored rear trailer box
      l4Box34(ctx, x, y, w * 0.66, h, s * 0.11, AP.c1976, AP.c1977, AP.c1978, AP.c1979, 2);
      drawCorrugation(ctx, x + 2, y + 2, w * 0.66 - 4, h - 4, true, 4.5);
      // Sloped armored tractor cab & spiked cowcatcher
      l4Box34(ctx, x + w * 0.68, y + h * 0.08, w * 0.3, h * 0.84, s * 0.1, AP.c1980, AP.c1981, AP.c1982, AP.c1979, 2);
      // Windshield slit
      ctx.fillStyle = AP.c1983;
      ctx.fillRect(x + w * 0.85, y + h * 0.18, w * 0.09, h * 0.64);
    },
  },

  /* 26. Wasteland Scout Buggy */
  {
    id: "pa_buggy_raider",
    name: "Wasteland Scout Buggy",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [5, 3],
    draw: (ctx, s) => {
      const w = s * 0.62;
      const h = s * 0.28;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.03;
      drawWheelPairs(ctx, x, y + s * 0.03, w, h, [0.22, 0.8], s * 0.13, s * 0.075);
      l4Box34(ctx, x, y, w, h, s * 0.08, AP.c1984, AP.c1985, AP.c1986, AP.c1987, 3);
      // Roll-cage bars & exposed engine block
      ctx.strokeStyle = AP.c1988;
      ctx.lineWidth = 1.4;
      ctx.strokeRect(x + w * 0.24, y + h * 0.16, w * 0.42, h * 0.68);
      l4MetalPanel(ctx, x + w * 0.7, y + h * 0.22, w * 0.24, h * 0.56, AP.c1989, AP.c1990);
    },
  },

  /* 27. Pontoon Salvage Raft */
  {
    id: "pa_salvage_raft",
    name: "Pontoon Salvage Raft",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [10, 5],
    draw: (ctx, s) => {
      const w = s * 0.76;
      const h = s * 0.36;
      const x = -w * 0.5;
      const y = -h * 0.5;
      l4ContactShadow(ctx, 2, 4, w * 0.54, h * 0.64, 0.4);
      // Rusted oil-drum pontoons along north & south flanks
      for (const py of [y - s * 0.03, y + h - s * 0.04]) {
        for (let i = 0; i < 3; i++) {
          l4Box34(ctx, x + i * (w / 3) + 1, py, w / 3 - 2, s * 0.08, s * 0.035, AP.c1991, AP.c1992, AP.c1993, AP.c1840, 2);
        }
      }
      // Planked salvage deck & cargo crate
      l4WoodPlanks(ctx, x + 2, y + 3, w - 4, h - 6, true, AP.c1994, 7);
      ctx.strokeStyle = AP.c867;
      ctx.lineWidth = 1.2;
      ctx.strokeRect(x + 2, y + 3, w - 4, h - 6);
      l4Box34(ctx, -w * 0.18, -h * 0.22, w * 0.32, h * 0.44, s * 0.07, AP.c1995, AP.c1996, AP.c647);
    },
  },

  /* 28. Rusted Car Wreck */
  {
    id: "pa_wrecked_car",
    name: "Rusted Car Wreck",
    category: "post_apoc",
    domain: "prop",
    footprintM: [5, 2],
    draw: (ctx, s, rng) => {
      const w = s * 0.6;
      const h = s * 0.26;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.02;
      l4Box34(ctx, x, y, w, h, s * 0.07, AP.c1997, AP.c1998, AP.c1999, AP.c1987, 4);
      // Collapsed dark windshield & roof cabin
      l4Box34(ctx, x + w * 0.22, y + h * 0.14, w * 0.48, h * 0.72, s * 0.04, AP.c2000, AP.c2001, AP.c2002, AP.c1987, 2);
      ctx.fillStyle = AP.c2003;
      ctx.fillRect(x + w * 0.58, y + h * 0.2, w * 0.12, h * 0.6);
      drawMossVines(ctx, x + w * 0.2, y + h * 0.5, w * 0.2, h * 0.35, rng, 3);
    },
  },

  /* 29. Oil Drum Cluster */
  {
    id: "pa_drum_barrels",
    name: "Oil Drum Cluster",
    category: "post_apoc",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.13;
      const h = s * 0.19;
      l4Cylinder34(ctx, -s * 0.15, -s * 0.08, r, h, RUST_CYL, AP.c2004, AP.c2005, [0.34, 0.68]);
      l4Cylinder34(ctx, s * 0.15, -s * 0.06, r, h, STEEL_CYL, AP.c2006, AP.c2007, [0.34, 0.68]);
      l4Cylinder34(ctx, 0, s * 0.12, r, h, [AP.c2008, AP.c2009, AP.c2010], AP.c2011, AP.c2012, [0.34, 0.68]);
    },
  },

  /* 30. Signal Tire Bonfire */
  {
    id: "pa_bonfire_beacon",
    name: "Signal Tire Bonfire",
    category: "post_apoc",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.28;
      l4ContactShadow(ctx, 2, 4, r * 1.35, r * 0.9, 0.44);
      // Stacked burning rubber tires
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.12, [AP.c1820, AP.c2013, AP.c2014], AP.c2015, AP.c2016, [0.5], AP.c2017);
      l4Cylinder34(ctx, 0, -s * 0.05, r * 0.84, s * 0.09, [AP.c1820, AP.c2018, AP.c2019], AP.c2020, AP.c2021);
      // Intense bonfire flames & emissive screen bloom
      l4GlowBloom(ctx, 0, -s * 0.08, s * 0.48, "rgba(255, 232, 146, 0.92)", "rgba(255, 134, 38, 0.48)");
      ctx.fillStyle = AP.c845;
      ctx.beginPath();
      ctx.arc(0, -s * 0.07, r * 0.5, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = AP.c2022;
      ctx.beginPath();
      ctx.arc(-1, -s * 0.09, r * 0.26, 0, Math.PI * 2);
      ctx.fill();
    },
  },

  /* 31. Scrap Watch Turret */
  {
    id: "pa_scrap_turret",
    name: "Scrap Watch Turret",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      const r = s * 0.28;
      // Sandbagged cylindrical barbette base
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.16, RUST_CYL, AP.c2023, AP.c2024, [0.5], AP.c2025);
      // Armored gun shield & twin heavy barrels
      l4Box34(ctx, -r * 0.56, -r * 0.46, r * 1.12, r * 0.72, s * 0.08, AP.c2026, AP.c2027, AP.c2028);
      ctx.save();
      ctx.rotate(-0.36);
      l4Box34(ctx, r * 0.22, -s * 0.055, s * 0.34, s * 0.045, s * 0.02, AP.c514, AP.c1990, AP.c1422);
      l4Box34(ctx, r * 0.22, s * 0.015, s * 0.34, s * 0.045, s * 0.02, AP.c514, AP.c1990, AP.c1422);
      ctx.restore();
    },
  },

  /* 32. Tarp Rain Catcher */
  {
    id: "pa_rain_catcher",
    name: "Tarp Rain Catcher",
    category: "post_apoc",
    domain: "prop",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      const w = s * 0.74;
      const x = -w * 0.5;
      const y = -w * 0.5;
      l4CastShadowRect(ctx, x, y, w, w, 4, 5, 0.36);
      // Blue-teal funnel tarp converging on central collector barrel
      const tg = ctx.createRadialGradient(0, 0, w * 0.06, 0, 0, w * 0.72);
      tg.addColorStop(0, AP.c2029);
      tg.addColorStop(0.55, AP.c2030);
      tg.addColorStop(1, AP.c2031);
      ctx.fillStyle = tg;
      ctx.fillRect(x, y, w, w);
      ctx.strokeStyle = AP.c2032;
      ctx.lineWidth = 1.3;
      ctx.strokeRect(x, y, w, w);
      // Diagonal tension creases
      ctx.strokeStyle = "rgba(20, 34, 42, 0.45)";
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.moveTo(x, y); ctx.lineTo(x + w, y + w);
      ctx.moveTo(x + w, y); ctx.lineTo(x, y + w);
      ctx.stroke();
      // Central filtered water basin & corner wooden stakes
      l4Cylinder34(ctx, 0, 0, w * 0.18, s * 0.08, STEEL_CYL, AP.c2033, AP.c2034);
      ctx.fillStyle = AP.c2035;
      for (const [px, py] of [[x, y], [x + w - 4, y], [x, y + w - 4], [x + w - 4, y + w - 4]]) {
        ctx.fillRect(px, py, 4, 4);
      }
    },
  },

  /* 33. Derelict Bus Barricade */
  {
    id: "pa_wrecked_bus",
    name: "Derelict Bus Barricade",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [12, 4],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.3;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.05;
      drawWheelPairs(ctx, x, y + s * 0.05, w, h, [0.2, 0.78], s * 0.12, s * 0.055);
      // Weathered ochre school-bus chassis
      l4Box34(ctx, x, y, w, h, s * 0.12, AP.c2036, AP.c2037, AP.c2038, AP.c437, 3);
      // Roof escape hatches & welded armor plates on south windows
      l4MetalPanel(ctx, x + w * 0.18, y + h * 0.2, w * 0.22, h * 0.6, AP.c2039, AP.c2040);
      l4MetalPanel(ctx, x + w * 0.56, y + h * 0.2, w * 0.22, h * 0.6, AP.c1909, AP.c2041);
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = i % 2 === 0 ? AP.c2042 : AP.c320;
        ctx.fillRect(x + w * (0.1 + i * 0.2), y + h + s * 0.025, w * 0.14, s * 0.055);
      }
      drawMossVines(ctx, x + w * 0.85, y + h * 0.4, w * 0.14, h * 0.4, rng, 3);
    },
  },

  /* 34. Salvaged Signal Dish */
  {
    id: "pa_signal_dish",
    name: "Salvaged Signal Dish",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [7, 7],
    draw: (ctx, s) => {
      const r = s * 0.34;
      // Tripod concrete pedestal & tilted parabolic dish
      l4Cylinder34(ctx, 0, s * 0.12, r * 0.48, s * 0.16, STEEL_CYL, AP.c2043, AP.c2044);
      l4Dome34(ctx, 0, -s * 0.04, r * 0.92, s * 0.06, [AP.c2045, AP.c1787, AP.c2046], 8, AP.c2047);
      // Feed horn mast & amber transmitter LED
      ctx.strokeStyle = AP.c2048;
      ctx.lineWidth = 1.3;
      for (let i = 0; i < 3; i++) {
        const a = (i / 3) * Math.PI * 2 + 0.5;
        ctx.beginPath();
        ctx.moveTo(Math.cos(a) * r * 0.72, -s * 0.04 + Math.sin(a) * r * 0.72);
        ctx.lineTo(0, -s * 0.06);
        ctx.stroke();
      }
      ctx.fillStyle = AP.c2049;
      ctx.beginPath();
      ctx.arc(0, -s * 0.06, s * 0.05, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, -s * 0.06, s * 0.18, "rgba(255, 178, 86, 0.65)", "rgba(232, 100, 36, 0.2)");
    },
  },

  /* 35. Scrapyard Signal Pyre */
  {
    id: "pa_bonfire_pit",
    name: "Scrapyard Signal Pyre",
    category: "post_apoc",
    domain: "prop",
    footprintM: [6, 6],
    draw: (ctx, s, rng) => {
      const r = s * 0.34;
      l4ContactShadow(ctx, 2, 4, r * 1.25, r * 0.92, 0.44);
      // Stone-and-scrap fire ring
      l4RockCluster(ctx, -r * 0.46, r * 0.1, s * 0.13, CONCRETE_ROCK, rng, false);
      l4RockCluster(ctx, r * 0.46, r * 0.1, s * 0.13, RUST_ROCK, rng, false);
      l4Cylinder34(ctx, 0, s * 0.02, r * 0.76, s * 0.08, [AP.c2050, AP.c2051, AP.c2052], AP.c2053, AP.c2054);
      // Roaring scrapyard fire & wide warm screen glow
      l4GlowBloom(ctx, 0, -s * 0.04, s * 0.54, "rgba(255, 224, 130, 0.95)", "rgba(255, 122, 34, 0.5)");
      ctx.fillStyle = AP.c2055;
      ctx.beginPath();
      ctx.arc(0, -s * 0.03, r * 0.52, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = AP.c2056;
      ctx.beginPath();
      ctx.arc(0, -s * 0.05, r * 0.28, 0, Math.PI * 2);
      ctx.fill();
    },
  },

  /* 36. Irradiated Crater Pool */
  {
    id: "pa_crater_pond",
    name: "Irradiated Crater Pool",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [10, 10],
    draw: (ctx, s, rng) => {
      const r = s * 0.42;
      l4ContactShadow(ctx, 2, 3, r * 1.06, r * 0.88, 0.38);
      // Scorched rim embankment
      const bg = ctx.createRadialGradient(-r * 0.15, -r * 0.15, r * 0.1, 0, 0, r);
      bg.addColorStop(0, AP.c2057);
      bg.addColorStop(0.75, AP.c2058);
      bg.addColorStop(1, AP.c2059);
      ctx.fillStyle = bg;
      ctx.strokeStyle = AP.c2060;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, 0, r, r * 0.82, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Glowing emerald-chartreuse irradiated water
      const wg = ctx.createRadialGradient(-r * 0.12, -r * 0.1, r * 0.05, 0, 0, r * 0.68);
      wg.addColorStop(0, AP.c2061);
      wg.addColorStop(0.55, AP.c2062);
      wg.addColorStop(1, AP.c2063);
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, 0, r * 0.68, r * 0.55, 0, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, 0, r * 1.12, "rgba(176, 255, 102, 0.56)", "rgba(86, 196, 52, 0.22)");
      l4RockCluster(ctx, -r * 0.62, r * 0.24, s * 0.12, CONCRETE_ROCK, rng, true);
    },
  },

  /* 37. Scrap-Iron Plank Bridge (NEW Level 4 Asset) */
  {
    id: "pa_scrap_bridge",
    name: "Scrap-Iron Plank Bridge",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [24, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.34;
      l4TimberBridge34(ctx, w, h, rng);
      // Welded rusted corrugated iron patch plates bolted across timber deck
      l4MetalPanel(ctx, -w * 0.28, -h * 0.34, w * 0.22, h * 0.68, AP.c2064, AP.c2065);
      l4MetalPanel(ctx, w * 0.12, -h * 0.34, w * 0.2, h * 0.68, AP.c2066, AP.c2067);
      // Steel cable stays & corner scrap stanchions
      ctx.strokeStyle = AP.c1846;
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, -h * 0.48);
      ctx.lineTo(w * 0.46, -h * 0.48);
      ctx.moveTo(-w * 0.46, h * 0.48);
      ctx.lineTo(w * 0.46, h * 0.48);
      ctx.stroke();
    },
  },

  /* 38. Armored Scrap Watchtower (NEW Level 4 Asset) */
  {
    id: "pa_watch_outpost",
    name: "Armored Scrap Watchtower",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [10, 10],
    draw: (ctx, s, rng) => {
      const b = s * 0.56;
      const wallH = s * 0.22;
      // Heavy riveted steel base bastion
      l4Box34(ctx, -b * 0.56, -b * 0.26, b * 1.12, b * 0.72, wallH * 0.8, AP.c2068, AP.c2069, AP.c2070, AP.c2071);
      // Upper armored crow's nest with corrugated rust roof
      l4PitchedBuilding34(ctx, -b * 0.44, -b * 0.62, b * 0.88, b * 0.56, wallH * 0.62, "rust", false, {
        facadeColor: AP.c2072,
        timberFrame: false,
        litWindows: true,
        rng,
      });
      // Mounted searchlight with warm amber beam bloom
      l4Cylinder34(ctx, b * 0.36, -b * 0.24, s * 0.06, s * 0.06, STEEL_CYL, AP.c2073, AP.c2074);
      l4GlowBloom(ctx, b * 0.48, -b * 0.14, s * 0.24, "rgba(255, 236, 168, 0.72)", "rgba(255, 174, 72, 0.22)");
    },
  },

  /* 39. Glowing Mutant Spore Grove (NEW Level 4 Asset) */
  {
    id: "pa_fungal_spores",
    name: "Glowing Mutant Spore Grove",
    category: "post_apoc",
    domain: "vegetation",
    footprintM: [12, 12],
    draw: (ctx, s, rng) => {
      l4ContactShadow(ctx, 2, s * 0.12, s * 0.42, s * 0.28, 0.44);
      // Bioluminescent toxic-lime & violet mutant mycelium glow
      l4GlowBloom(ctx, 0, 0, s * 0.48, "rgba(164, 255, 118, 0.58)", "rgba(92, 210, 96, 0.22)");
      // Cluster of 3/4 giant fungal caps on fleshy stalks
      const caps: ReadonlyArray<{ x: number; y: number; r: number; cols: readonly [string, string, string] }> = [
        { x: -s * 0.22, y: s * 0.06, r: s * 0.16, cols: [AP.c2075, AP.c2076, AP.c2077] },
        { x: s * 0.22, y: s * 0.08, r: s * 0.15, cols: [AP.c2078, AP.c2079, AP.c2080] },
        { x: 0, y: -s * 0.08, r: s * 0.23, cols: [AP.c2081, AP.c2082, AP.c2083] },
      ];
      for (const cap of caps) {
        l4Cylinder34(ctx, cap.x, cap.y + cap.r * 0.52, cap.r * 0.32, cap.r * 0.72, [AP.c1709, AP.c2084, AP.c2085], AP.c2086, AP.c2087);
        l4Dome34(ctx, cap.x, cap.y, cap.r, cap.r * 0.12, cap.cols, 6, AP.c2088);
        // Glowing spore spots
        ctx.fillStyle = "rgba(244, 255, 198, 0.85)";
        for (let i = 0; i < 4; i++) {
          const a = rng() * Math.PI * 2;
          const d = cap.r * (0.2 + rng() * 0.45);
          ctx.beginPath();
          ctx.arc(cap.x + Math.cos(a) * d, cap.y + Math.sin(a) * d * 0.85, Math.max(1.2, cap.r * 0.12), 0, Math.PI * 2);
          ctx.fill();
        }
      }
      drawMossVines(ctx, 0, s * 0.16, s * 0.34, s * 0.16, rng, 4);
    },
  },

  /* 40. Derelict Armored Railcar (NEW Level 4 Asset) */
  {
    id: "pa_armored_train",
    name: "Derelict Armored Railcar",
    category: "post_apoc",
    domain: "vehicle",
    footprintM: [22, 6],
    draw: (ctx, s, rng) => {
      const w = s * 0.9;
      const h = s * 0.28;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.05;
      // Rusted steel railway tracks & wooden ties underneath
      ctx.strokeStyle = AP.c2089;
      ctx.lineWidth = 1.6;
      for (let i = 0; i < 9; i++) {
        const tx = x + (i / 8) * w;
        ctx.beginPath();
        ctx.moveTo(tx, y + h + s * 0.02);
        ctx.lineTo(tx, y + h + s * 0.18);
        ctx.stroke();
      }
      ctx.strokeStyle = AP.c645;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(x - 3, y + h + s * 0.06); ctx.lineTo(x + w + 3, y + h + s * 0.06);
      ctx.moveTo(x - 3, y + h + s * 0.14); ctx.lineTo(x + w + 3, y + h + s * 0.14);
      ctx.stroke();
      // Heavy riveted armored railcar hull
      l4Box34(ctx, x + 2, y, w - 4, h, s * 0.13, AP.c2090, AP.c2091, AP.c2092, AP.c2093, 2);
      drawCorrugation(ctx, x + 5, y + 2, w - 10, h - 4, true, 5);
      // Roof gun cupola & bolted armor plates
      l4MetalPanel(ctx, x + w * 0.1, y + h * 0.18, w * 0.28, h * 0.64, AP.c2094, AP.c2095);
      l4Cylinder34(ctx, w * 0.2, y + h * 0.44, s * 0.095, s * 0.08, STEEL_CYL, AP.c514, AP.c2096);
      // Slit gunports on south armor wall
      ctx.fillStyle = AP.c1883;
      for (let i = 0; i < 4; i++) {
        ctx.fillRect(x + w * (0.14 + i * 0.2), y + h + s * 0.035, w * 0.09, s * 0.04);
      }
      drawMossVines(ctx, x + w * 0.84, y + h * 0.5, w * 0.14, h * 0.35, rng, 3);
    },
  },
];
