/**
 * Breakpoint px values — keep in sync with --hw-bp-* in layout.css
 * and HearthWriteDesignTokens.css. Media queries use these literals.
 */
export const HW_BREAKPOINTS = {
  sm: 720,
  md: 900,
  lg: 1180,
  xl: 1440,
  xxl: 1680,
} as const;

export type HwBreakpoint = keyof typeof HW_BREAKPOINTS;

/** Storybook / QA desktop widths from the responsive architecture plan. */
export const HW_VIEWPORT_PRESETS = [
  { name: "360x800", width: 360, height: 800 },
  { name: "390x844", width: 390, height: 844 },
  { name: "430x932", width: 430, height: 932 },
  { name: "1024x768", width: 1024, height: 768 },
  { name: "1280x720", width: 1280, height: 720 },
  { name: "1366x768", width: 1366, height: 768 },
  { name: "1440x900", width: 1440, height: 900 },
  { name: "1600x900", width: 1600, height: 900 },
  { name: "1920x1080", width: 1920, height: 1080 },
  { name: "2560x1440", width: 2560, height: 1440 },
  { name: "3440x1440", width: 3440, height: 1440 },
] as const;
