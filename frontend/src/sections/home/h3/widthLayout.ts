/**
 * Homepage width/density mockup modes (mockups only).
 * Activate with ?hw_width=w1 … w6. Default (no param) is unchanged develop Home.
 */
export type WidthMode = "w1" | "w2" | "w3" | "w4" | "w5" | "w6";

const MODES: WidthMode[] = ["w1", "w2", "w3", "w4", "w5", "w6"];

/** Face-out cover widths. At most three tiers sitewide: large / medium / small. */
export const WIDTH_COVER = {
  /** Default develop kit */
  base: 144,
  /** WIDE — slightly smaller so more fit a wider plank */
  w1: 128,
  /** CLOSER — scaled up toward the reader */
  w2: 176,
  /** EFFICIENT — compact medium */
  w3: 136,
  /** BOLD asymmetric — kit medium */
  w4: 144,
  /** BOLD mixed wall — medium + large feature */
  w5: 128,
  w5Large: 176,
  /** BOLD split — kit medium beside ranked list */
  w6: 140,
  small: 112,
} as const;

export function parseWidthMode(search = typeof window !== "undefined" ? window.location.search : ""): WidthMode | "" {
  const raw = new URLSearchParams(search).get("hw_width") || "";
  return (MODES as string[]).includes(raw) ? (raw as WidthMode) : "";
}

export function coverWFor(mode: WidthMode | "", tier: "rail" | "large" | "small" = "rail"): number {
  if (!mode) return WIDTH_COVER.base;
  if (tier === "small") return WIDTH_COVER.small;
  if (tier === "large") {
    if (mode === "w2") return WIDTH_COVER.w2;
    if (mode === "w5") return WIDTH_COVER.w5Large;
    if (mode === "w1") return 148;
    return WIDTH_COVER.base + 20;
  }
  switch (mode) {
    case "w1":
      return WIDTH_COVER.w1;
    case "w2":
      return WIDTH_COVER.w2;
    case "w3":
      return WIDTH_COVER.w3;
    case "w4":
      return WIDTH_COVER.w4;
    case "w5":
      return WIDTH_COVER.w5;
    case "w6":
      return WIDTH_COVER.w6;
    default:
      return WIDTH_COVER.base;
  }
}

export function shelfVarsFor(mode: WidthMode | "", tier: "rail" | "large" | "small" = "rail"): Record<string, string> {
  const cw = coverWFor(mode, tier);
  const pin = mode === "w2" ? 22 : mode === "w1" || mode === "w3" || mode === "w5" ? 20 : 26;
  const sg = mode === "w2" ? 28 : mode === "w1" || mode === "w3" || mode === "w5" ? 22 : 30;
  const sgMin = Math.min(sg, pin);
  return {
    ["--cw"]: `${cw}px`,
    ["--sg"]: `${sg}px`,
    ["--sg-min"]: `${sgMin}px`,
    ["--pin"]: `${pin}px`,
  };
}
