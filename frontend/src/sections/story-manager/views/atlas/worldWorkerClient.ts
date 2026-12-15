import { H, W } from "./engine";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import type { WorldSimulation } from "./worldSimTypes";

const HI_RES_COLS = 440;
const HI_RES_ROWS = 275;
const HI_RES_DROPLETS = 50000;

const WORKER_CACHE = new Map<string, WorldSimulation>();
const MAX_CACHE = 6;

let workerInstance: Worker | null = null;
let workerFailed = false;
let nextReqId = 1;
const pending = new Map<number, (sim: WorldSimulation) => void>();

function getWorker(): Worker | null {
  if (workerFailed || typeof Worker === "undefined") return null;
  if (!workerInstance) {
    try {
      workerInstance = new Worker(new URL("./worldWorker.ts", import.meta.url), { type: "module" });
      workerInstance.onmessage = (event: MessageEvent<{ id: number; sim: WorldSimulation }>) => {
        const resolve = pending.get(event.data.id);
        if (resolve) {
          pending.delete(event.data.id);
          resolve(event.data.sim);
        }
      };
      workerInstance.onerror = () => {
        workerFailed = true;
        workerInstance?.terminate();
        workerInstance = null;
        pending.clear();
      };
    } catch {
      workerFailed = true;
      return null;
    }
  }
  return workerInstance;
}

export function hiResCacheKey(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): string {
  return `${seed}:${style}:${climate}:${seaLevel}:${HI_RES_COLS}x${HI_RES_ROWS}:d${HI_RES_DROPLETS}`;
}

export function getCachedHiResWorld(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): WorldSimulation | undefined {
  return WORKER_CACHE.get(hiResCacheKey(seed, style, climate, seaLevel));
}

export function requestHiResWorld(
  seed: string,
  style: WorldStyle,
  climate: WorldClimate,
  seaLevel: WorldSeaLevel,
): Promise<WorldSimulation | null> {
  const key = hiResCacheKey(seed, style, climate, seaLevel);
  const cached = WORKER_CACHE.get(key);
  if (cached) return Promise.resolve(cached);

  const worker = getWorker();
  if (!worker) return Promise.resolve(null);

  return new Promise((resolve) => {
    const id = nextReqId++;
    pending.set(id, (sim) => {
      if (WORKER_CACHE.size >= MAX_CACHE) {
        const first = WORKER_CACHE.keys().next().value;
        if (first) WORKER_CACHE.delete(first);
      }
      WORKER_CACHE.set(key, sim);
      resolve(sim);
    });
    worker.postMessage({
      id,
      seed,
      style,
      cols: HI_RES_COLS,
      rows: HI_RES_ROWS,
      W,
      H,
      climate,
      seaLevel,
      droplets: HI_RES_DROPLETS,
    });
  });
}
