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
const MAX_CACHE = 10;

let workerInstance: Worker | null = null;
let workerFailed = false;
let nextReqId = 1;
let latestHiResReqId = 0;
let latestHiResKey = "";

type PendingEntry = {
  key: string;
  hiRes: boolean;
  resolve: (sim: WorldSimulation | null) => void;
};

const pending = new Map<number, PendingEntry>();
const inFlightByKey = new Map<string, Promise<WorldSimulation | null>>();

function getWorker(): Worker | null {
  if (workerFailed || typeof Worker === "undefined") return null;
  if (!workerInstance) {
    try {
      workerInstance = new Worker(new URL("./worldWorker.ts", import.meta.url), { type: "module" });
      workerInstance.onmessage = (event: MessageEvent<{ id: number; sim: WorldSimulation }>) => {
        const entry = pending.get(event.data.id);
        if (!entry) return;
        pending.delete(event.data.id);
        inFlightByKey.delete(entry.key);

        // Drop stale hi-res render responses when a newer hi-res map key has been issued
        if (entry.hiRes && entry.key !== latestHiResKey && event.data.id < latestHiResReqId) {
          entry.resolve(null);
          return;
        }

        if (WORKER_CACHE.size >= MAX_CACHE) {
          const first = WORKER_CACHE.keys().next().value;
          if (first) WORKER_CACHE.delete(first);
        }
        WORKER_CACHE.set(entry.key, event.data.sim);
        entry.resolve(event.data.sim);
      };
      workerInstance.onerror = () => {
        workerFailed = true;
        workerInstance?.terminate();
        workerInstance = null;
        for (const entry of pending.values()) {
          entry.resolve(null);
        }
        pending.clear();
        inFlightByKey.clear();
      };
    } catch {
      workerFailed = true;
      return null;
    }
  }
  return workerInstance;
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
  if (hiRes) {
    latestHiResKey = key;
  }

  const cached = WORKER_CACHE.get(key);
  if (cached) return Promise.resolve(cached);

  const existing = inFlightByKey.get(key);
  if (existing) return existing;

  const worker = getWorker();
  if (!worker) return Promise.resolve(null);

  const promise = new Promise<WorldSimulation | null>((resolve) => {
    const id = nextReqId++;
    if (hiRes) latestHiResReqId = id;
    pending.set(id, { key, hiRes, resolve });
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
 * simulation immediately, otherwise computes a fast 280x175 world in `worldWorker.ts`.
 */
export function requestWorldSim(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): Promise<WorldSimulation | null> {
  const existing = getCachedWorldSim(seed, style, climate, seaLevel);
  if (existing) return Promise.resolve(existing);

  const hiInFlight = inFlightByKey.get(hiResCacheKey(seed, style, climate, seaLevel));
  if (hiInFlight) {
    // Also kick off fast sim so interactive tools get an answer in ~20ms without waiting for 50k droplets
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
