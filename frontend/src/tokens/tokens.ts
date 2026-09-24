/** Named token catalog — JS reads names, not magic strings. */

export const TOKEN_GROUPS = [
  "color",
  "typography",
  "space",
  "radius",
  "shadow",
  "motion",
  "layout",
] as const;

export type TokenGroup = (typeof TOKEN_GROUPS)[number];

export const COLOR_TOKENS = [
  "--hw-bg",
  "--hw-bg-soft",
  "--hw-bg-deep",
  "--hw-card",
  "--hw-panel",
  "--hw-text",
  "--hw-text-strong",
  "--hw-text-soft",
  "--hw-muted",
  "--hw-muted-2",
  "--hw-flame",
  "--hw-flame-light",
  "--hw-gold",
  "--hw-cta",
  "--hw-red",
  "--hw-cinder",
  "--hw-border",
] as const;

export const TYPE_STEPS = ["xs", "sm", "md", "lg", "xl", "hero"] as const;

export const TYPE_VARIANTS = ["hero", "title", "body", "meta", "label"] as const;

export type TypeVariant = (typeof TYPE_VARIANTS)[number];

export { HW_BREAKPOINTS, HW_VIEWPORT_PRESETS } from "./breakpoints";
export type { HwBreakpoint } from "./breakpoints";
