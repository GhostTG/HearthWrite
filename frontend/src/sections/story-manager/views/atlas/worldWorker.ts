import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import { simulateWorld } from "./worldSim";

export type WorldWorkerRequest = {
  id: number;
  seed: string;
  style: WorldStyle;
  cols: number;
  rows: number;
  W: number;
  H: number;
  climate: WorldClimate;
  seaLevel: WorldSeaLevel;
  droplets: number;
};

self.onmessage = (event: MessageEvent<WorldWorkerRequest>) => {
  const { id, seed, style, cols, rows, W, H, climate, seaLevel, droplets } = event.data;
  const sim = simulateWorld(seed, style, cols, rows, W, H, climate, seaLevel, droplets);
  // Clone typed arrays so we can transfer them zero-copy without detaching the worker's internal cache
  const heights = new Float32Array(sim.heights);
  const ridges = new Float32Array(sim.ridges);
  const temp = new Float32Array(sim.temp);
  const moisture = new Float32Array(sim.moisture);
  const biome = new Uint8Array(sim.biome);
  const realms = new Uint8Array(sim.realms);
  const seaDist = new Float32Array(sim.seaDist);
  const riverMask = new Float32Array(sim.riverMask);
  const lakeMask = new Float32Array(sim.lakeMask);
  const riparian = new Float32Array(sim.riparian);

  const payload = {
    id,
    sim: {
      cols: sim.cols,
      rows: sim.rows,
      heights,
      ridges,
      temp,
      moisture,
      biome,
      realms,
      seaDist,
      riverMask,
      lakeMask,
      riparian,
      rivers: sim.rivers,
      landmasses: sim.landmasses,
      capitals: sim.capitals,
      tradeRoutes: sim.tradeRoutes,
    },
  };

  (self as unknown as Worker).postMessage(payload, [
    heights.buffer,
    ridges.buffer,
    temp.buffer,
    moisture.buffer,
    biome.buffer,
    realms.buffer,
    seaDist.buffer,
    riverMask.buffer,
    lakeMask.buffer,
    riparian.buffer,
  ]);
};
