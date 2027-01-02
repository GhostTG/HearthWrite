import { H, W } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import type { WorldSimulation } from "./worldSimTypes";

const HI_RES_COLS = 960;
const HI_RES_ROWS = 600;
const HI_RES_DROPLETS = 50000;

const FAST_SIM_COLS = 280;
const FAST_SIM_ROWS = 175;
const FAST_SIM_DROPLETS = 4000;

const WORKER_CACHE = new Map<string, WorldSimulation>();
const MAX_CACHE = 12;

type PendingEntry = {
  key: string;
  hiRes: boolean;
  resolve: (sim: WorldSimulation | null) => void;
};

type WorkerLane = {
  instance: Worker | null;
  failed: boolean;
  pending: Map<number, PendingEntry>;
};

// Dedicated lanes prevent fast interactive sims (~20ms) from head-of-line stalling
// behind a running 2s hi-res 50k-droplet erosion job, and allow preempting stale hi-res jobs.
const hiResLane: WorkerLane = { instance: null, failed: false, pending: new Map() };
const fastLane: WorkerLane = { instance: null, failed: false, pending: new Map() };

let nextReqId = 1;
let latestHiResReqId = 0;
let latestHiResKey = "";

const inFlightByKey = new Map<string, Promise<WorldSimulation | null>>();

function cachePut(key: string, sim: WorldSimulation): void {
  if (WORKER_CACHE.size >= MAX_CACHE) {
    const first = WORKER_CACHE.keys().next().value;
    if (first) WORKER_CACHE.delete(first);
  }
  WORKER_CACHE.set(key, sim);
}

function teardownLane(lane: WorkerLane, markFailed: boolean): void {
  if (markFailed) lane.failed = true;
  lane.instance?.terminate();
  lane.instance = null;
  for (const entry of lane.pending.values()) {
    inFlightByKey.delete(entry.key);
    entry.resolve(null);
  }
  lane.pending.clear();
}

function getLaneWorker(lane: WorkerLane): Worker | null {
  if (lane.failed || typeof Worker === "undefined") return null;
  if (!lane.instance) {
    try {
      const worker = new Worker(new URL("./worldWorker.ts", import.meta.url), { type: "module" });
      worker.onmessage = (event: MessageEvent<{ id: number; sim: WorldSimulation }>) => {
        const entry = lane.pending.get(event.data.id);
        if (!entry) return;
        lane.pending.delete(event.data.id);
        inFlightByKey.delete(entry.key);

        // Drop stale hi-res responses if a newer hi-res map key has superseded them
        if (entry.hiRes && entry.key !== latestHiResKey && event.data.id < latestHiResReqId) {
          entry.resolve(null);
          return;
        }

        cachePut(entry.key, event.data.sim);
        entry.resolve(event.data.sim);
      };
      worker.onerror = () => {
        teardownLane(lane, true);
      };
      lane.instance = worker;
    } catch {
      lane.failed = true;
      return null;
    }
  }
  return lane.instance;
}

export function worldSimCacheKey(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
  cols: number,
  rows: number,
  droplets: number,
): string {
  return `${seed}:${style}:${climate}:${seaLevel}:${cols}x${rows}:d${droplets}`;
}

export function hiResCacheKey(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): string {
  return worldSimCacheKey(seed, style, climate, seaLevel, HI_RES_COLS, HI_RES_ROWS, HI_RES_DROPLETS);
}

export function fastSimCacheKey(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): string {
  return worldSimCacheKey(seed, style, climate, seaLevel, FAST_SIM_COLS, FAST_SIM_ROWS, FAST_SIM_DROPLETS);
}

export function getCachedHiResWorld(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): WorldSimulation | undefined {
  return WORKER_CACHE.get(hiResCacheKey(seed, style, climate, seaLevel));
}

/**
 * Return any cached worker-computed WorldSimulation for these map parameters,
 * preferring hi-res if already available, otherwise returning the fast worker sim.
 */
export function getCachedWorldSim(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): WorldSimulation | undefined {
  return (
    WORKER_CACHE.get(hiResCacheKey(seed, style, climate, seaLevel)) ??
    WORKER_CACHE.get(fastSimCacheKey(seed, style, climate, seaLevel))
  );
}

function dispatchWorkerSim(
  key: string,
  hiRes: boolean,
  seed: string,
  style: WorldStyle,
  cols: number,
  rows: number,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
  droplets: number,
): Promise<WorldSimulation | null> {
  const lane = hiRes ? hiResLane : fastLane;

  if (hiRes) {
    latestHiResKey = key;
  }

  const cached = WORKER_CACHE.get(key);
  if (cached) {
    if (hiRes && hiResLane.pending.size > 0) {
      teardownLane(hiResLane, false);
    }
    return Promise.resolve(cached);
  }

  const existing = inFlightByKey.get(key);
  if (existing) return existing;

  // Preempt stale in-flight hi-res erosion jobs immediately when a new hi-res map is requested
  if (hiRes && hiResLane.pending.size > 0) {
    teardownLane(hiResLane, false);
  }

  const worker = getLaneWorker(lane);
  if (!worker) return Promise.resolve(null);

  const promise = new Promise<WorldSimulation | null>((resolve) => {
    const id = nextReqId++;
    if (hiRes) latestHiResReqId = id;
    lane.pending.set(id, { key, hiRes, resolve });
    worker.postMessage({
      id,
      seed,
      style,
      cols,
      rows,
      W,
      H,
      climate,
      seaLevel,
      droplets,
    });
  });

  inFlightByKey.set(key, promise);
  return promise;
}

export function requestHiResWorld(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): Promise<WorldSimulation | null> {
  return dispatchWorkerSim(
    hiResCacheKey(seed, style, climate, seaLevel),
    true,
    seed,
    style,
    HI_RES_COLS,
    HI_RES_ROWS,
    climate,
    seaLevel,
    HI_RES_DROPLETS,
  );
}

/**
 * Off-main-thread WorldSimulation request for interactive tools (Terrain Travel
 * Calculator, Coast Snap, Terrain Eyedropper). Reuses any already-cached hi-res
 * simulation immediately, otherwise computes a fast 280x175 world on the dedicated
 * fast worker lane so it never stalls behind a 50k-droplet hi-res erosion job.
 */
export function requestWorldSim(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): Promise<WorldSimulation | null> {
  const existing = getCachedWorldSim(seed, style, climate, seaLevel);
  if (existing) return Promise.resolve(existing);

  return dispatchWorkerSim(
    fastSimCacheKey(seed, style, climate, seaLevel),
    false,
    seed,
    style,
    FAST_SIM_COLS,
    FAST_SIM_ROWS,
    climate,
    seaLevel,
    FAST_SIM_DROPLETS,
  );
}

/** Reset worker lanes and cache (used by unit tests). */
export function resetWorldWorkersForTest(): void {
  teardownLane(hiResLane, false);
  teardownLane(fastLane, false);
  hiResLane.failed = false;
  fastLane.failed = false;
  WORKER_CACHE.clear();
  inFlightByKey.clear();
  latestHiResReqId = 0;
  latestHiResKey = "";
}
