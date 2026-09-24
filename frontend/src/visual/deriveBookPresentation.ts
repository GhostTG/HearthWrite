import type {
  BookBinding,
  BookMaterial,
  BookOrnament,
  BookPresentation,
  BookStorySeed,
  BookTypeTreatment,
} from "./types";

const MATERIALS: BookMaterial[] = ["cloth", "hardback", "paperback", "vintage", "minimal"];
const BINDINGS: BookBinding[] = ["plain", "raised", "banded", "foil"];
const ORNAMENTS: BookOrnament[] = ["none", "single-rule", "double-band", "corner-mark"];
const TYPE_TREATMENTS: BookTypeTreatment[] = ["imprint", "foil", "ink", "quiet"];

const MIN_H = 168;
const MAX_H = 312;
const TITLE_CHAR_RATE = 2.45;

/** Stable 32-bit hash from story id (deterministic across sessions). */
export function hashStoryId(id: number): number {
  let h = (id | 0) >>> 0;
  h = Math.imul(h ^ (h >>> 16), 0x7feb352d);
  h = Math.imul(h ^ (h >>> 15), 0x846ca68b);
  h ^= h >>> 16;
  return h >>> 0;
}

function pick<T>(arr: readonly T[], n: number): T {
  return arr[n % arr.length] as T;
}

function range(hash: number, shift: number, min: number, max: number): number {
  const span = max - min;
  const unit = ((hash >>> shift) & 0xff) / 255;
  return min + unit * span;
}

function spineHeightForTitle(title: string, heightBias: number): number {
  const len = title.trim().length;
  const raw = MIN_H + Math.max(0, len - 10) * TITLE_CHAR_RATE + heightBias;
  return Math.round(Math.min(MAX_H, Math.max(MIN_H, raw)));
}

/**
 * Derive a controlled, art-directed book presentation from story metadata.
 * Same id → same look. No Math.random().
 * Pass `overrides` only for Storybook / explicit art direction.
 */
export function deriveBookPresentation(
  seed: BookStorySeed,
  overrides?: Partial<Pick<BookPresentation, "material" | "binding" | "ornament" | "typeTreatment">>,
): BookPresentation {
  const h = hashStoryId(seed.id);

  const material = overrides?.material ?? pick(MATERIALS, h);
  const binding = overrides?.binding ?? pick(BINDINGS, h >>> 3);
  const ornament = overrides?.ornament ?? pick(ORNAMENTS, h >>> 5);
  const typeTreatment = overrides?.typeTreatment ?? pick(TYPE_TREATMENTS, h >>> 7);

  /* Width / thickness tuned per material so silhouettes read as object types. */
  const widthBase =
    material === "hardback"
      ? range(h, 8, 48, 62)
      : material === "paperback"
        ? range(h, 8, 36, 48)
        : material === "minimal"
          ? range(h, 8, 40, 52)
          : material === "vintage"
            ? range(h, 8, 42, 58)
            : range(h, 8, 44, 56);

  const thicknessBase =
    material === "hardback"
      ? range(h, 12, 5, 9)
      : material === "paperback"
        ? range(h, 12, 2.5, 4.5)
        : material === "cloth"
          ? range(h, 12, 4, 7)
          : range(h, 12, 3.5, 6.5);

  const heightBias =
    material === "hardback"
      ? range(h, 16, 8, 28)
      : material === "paperback"
        ? range(h, 16, -18, 6)
        : material === "vintage"
          ? range(h, 16, -6, 20)
          : range(h, 16, -10, 16);

  const widthPx = Math.round(widthBase);
  const thicknessPx = Math.round(thicknessBase * 10) / 10;
  const heightPx = spineHeightForTitle(seed.title, heightBias);

  /* Lean: most upright; occasional ±1–4°; rare stronger lean. */
  const leanRoll = (h >>> 20) & 0xf;
  let rotateDeg = 0;
  if (leanRoll === 0) rotateDeg = range(h, 22, -4.2, -2.2);
  else if (leanRoll === 1) rotateDeg = range(h, 22, 2.2, 4.2);
  else if (leanRoll === 2 || leanRoll === 3) rotateDeg = range(h, 22, -1.6, 1.6);

  const yOffsetPx = Math.round(range(h, 24, -2, 3) * 10) / 10;
  const wear = Math.round(range(h, 26, material === "vintage" ? 0.35 : 0.05, material === "vintage" ? 0.85 : 0.45) * 100) / 100;
  const shadowIntensity = Math.round(range(h, 28, 0.55, 1) * 100) / 100;

  const styleVars: Record<string, string> = {
    "--hw-book-dye": seed.dye,
    "--hw-book-w": `${widthPx}px`,
    "--hw-book-h": `${heightPx}px`,
    "--hw-book-thickness": `${thicknessPx}px`,
    "--hw-book-rotate": `${rotateDeg}deg`,
    "--hw-book-y": `${yOffsetPx}px`,
    "--hw-book-wear": String(wear),
    "--hw-book-shadow": String(shadowIntensity),
  };

  return {
    material,
    binding,
    ornament,
    typeTreatment,
    widthPx,
    heightPx,
    thicknessPx,
    rotateDeg,
    yOffsetPx,
    wear,
    shadowIntensity,
    styleVars,
  };
}

/** Cumulative left offsets for variable-width spines (virtualized layouts). */
export function layoutSpineOffsets(
  presentations: ReadonlyArray<Pick<BookPresentation, "widthPx">>,
  gapPx: number,
  startPadPx = 4,
): { lefts: number[]; trackWidth: number } {
  const lefts: number[] = [];
  let x = startPadPx;
  for (const p of presentations) {
    lefts.push(x);
    x += p.widthPx + gapPx;
  }
  return { lefts, trackWidth: x + startPadPx };
}
