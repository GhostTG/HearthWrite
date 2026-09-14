/**
 * Stable, wide-gamut accent for a community when no custom cover/icon is set.
 * Hash spreads across the full hue circle so nearby IDs rarely collide.
 */

import type { CSSProperties } from "react";

export type CommunityColorTheme = {
  hue: number;
  /** Mid banner / icon fill */
  base: string;
  /** Deeper stop for gradients */
  deep: string;
  /** Lighter wash */
  soft: string;
  /** Letter / foreground on icon */
  ink: string;
};

function mixHash(id: number, slug: string): number {
  let h = Math.imul(id ^ 0x9e3779b9, 0x85ebca6b) >>> 0;
  for (let i = 0; i < slug.length; i++) {
    h ^= slug.charCodeAt(i);
    h = Math.imul(h, 16777619) >>> 0;
  }
  return h >>> 0;
}

/** Relative luminance approx for choosing ink. */
function inkForLightness(light: number): string {
  return light >= 52 ? "hsl(28 18% 14%)" : "hsl(40 28% 96%)";
}

export function communityColorTheme(id: number, slug = ""): CommunityColorTheme {
  const h = mixHash(Math.max(0, id), slug || String(id));
  /* Golden-angle steps + fine jitter → dense coverage of 360° */
  const hue = (h * 0.137508 * 360 + ((h >>> 11) % 1000) * 0.037) % 360;
  const sat = 46 + (h % 41); /* 46–86 */
  const light = 36 + ((h >>> 7) % 28); /* 36–63 */
  const deepLight = Math.max(22, light - 14 - ((h >>> 17) % 8));
  const softLight = Math.min(78, light + 16 + ((h >>> 21) % 10));
  const secondaryHue = (hue + 18 + ((h >>> 3) % 28)) % 360;

  return {
    hue,
    base: `hsl(${hue.toFixed(1)} ${sat}% ${light}%)`,
    deep: `hsl(${secondaryHue.toFixed(1)} ${Math.min(90, sat + 6)}% ${deepLight}%)`,
    soft: `hsl(${hue.toFixed(1)} ${Math.max(32, sat - 12)}% ${softLight}%)`,
    ink: inkForLightness(light),
  };
}

export function communityCoverStyle(theme: CommunityColorTheme, coverUrl?: string): CSSProperties {
  if (coverUrl) {
    return { backgroundImage: `url(${coverUrl})` };
  }
  return {
    backgroundImage: `linear-gradient(152deg, ${theme.soft} 0%, ${theme.base} 42%, ${theme.deep} 100%)`,
  };
}
