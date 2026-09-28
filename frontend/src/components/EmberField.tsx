import type { CSSProperties } from "react";
import "./ember-field.css";

type EmberKind = "pin" | "fleck" | "glow" | "ash";

type EmberParticle = {
  id: string;
  kind: EmberKind;
  top: string;
  left: string;
  w: number;
  h: number;
  delay: string;
  duration: number;
  driftX: number;
  driftY: number;
  rotate: number;
  tone: "terracotta" | "copper" | "ember" | "peach" | "ash";
};

/** Page overlay — sparse, edge-biased, clearly readable on ivory. */
const DENSE: readonly EmberParticle[] = [
  { id: "d1", kind: "pin", top: "6%", left: "4%", w: 4, h: 4, delay: "0s", duration: 16, driftX: 5, driftY: -30, rotate: 0, tone: "copper" },
  { id: "d2", kind: "pin", top: "11%", left: "78%", w: 4, h: 4, delay: "1.5s", duration: 18, driftX: -4, driftY: -34, rotate: 12, tone: "terracotta" },
  { id: "d3", kind: "pin", top: "18%", left: "93%", w: 5, h: 5, delay: "3.8s", duration: 14, driftX: 3, driftY: -24, rotate: -8, tone: "ember" },
  { id: "d4", kind: "pin", top: "27%", left: "2%", w: 4, h: 4, delay: "0.7s", duration: 20, driftX: 6, driftY: -38, rotate: 4, tone: "peach" },
  { id: "d5", kind: "pin", top: "35%", left: "89%", w: 4, h: 4, delay: "5.5s", duration: 17, driftX: -5, driftY: -28, rotate: 18, tone: "copper" },
  { id: "d6", kind: "pin", top: "46%", left: "6%", w: 5, h: 5, delay: "2.4s", duration: 19, driftX: 5, driftY: -32, rotate: -14, tone: "terracotta" },
  { id: "d7", kind: "pin", top: "57%", left: "95%", w: 4, h: 4, delay: "7s", duration: 15, driftX: -3, driftY: -26, rotate: 6, tone: "ember" },
  { id: "d8", kind: "pin", top: "65%", left: "9%", w: 4, h: 4, delay: "3.2s", duration: 21, driftX: 4, driftY: -36, rotate: -3, tone: "peach" },
  { id: "d9", kind: "pin", top: "73%", left: "71%", w: 5, h: 5, delay: "4.8s", duration: 16, driftX: -5, driftY: -30, rotate: 10, tone: "copper" },
  { id: "d10", kind: "pin", top: "82%", left: "14%", w: 4, h: 4, delay: "1.1s", duration: 18, driftX: 3, driftY: -27, rotate: -11, tone: "terracotta" },
  { id: "d11", kind: "fleck", top: "9%", left: "62%", w: 6, h: 2.5, delay: "1.2s", duration: 17, driftX: -6, driftY: -32, rotate: 38, tone: "terracotta" },
  { id: "d12", kind: "fleck", top: "41%", left: "97%", w: 3, h: 6, delay: "5.2s", duration: 20, driftX: 4, driftY: -40, rotate: -52, tone: "copper" },
  { id: "d13", kind: "fleck", top: "68%", left: "48%", w: 7, h: 2.5, delay: "0.5s", duration: 16, driftX: -5, driftY: -28, rotate: 22, tone: "ember" },
  { id: "d14", kind: "fleck", top: "87%", left: "84%", w: 6, h: 2.5, delay: "6.5s", duration: 19, driftX: 5, driftY: -34, rotate: -28, tone: "peach" },
  { id: "d15", kind: "glow", top: "52%", left: "81%", w: 8, h: 7, delay: "2.1s", duration: 22, driftX: -7, driftY: -42, rotate: 14, tone: "ember" },
  { id: "d16", kind: "glow", top: "21%", left: "12%", w: 7, h: 6, delay: "8s", duration: 24, driftX: 5, driftY: -36, rotate: -6, tone: "copper" },
  { id: "d17", kind: "ash", top: "16%", left: "28%", w: 3, h: 3, delay: "1.8s", duration: 26, driftX: 3, driftY: -18, rotate: 0, tone: "ash" },
  { id: "d18", kind: "ash", top: "32%", left: "56%", w: 3, h: 3, delay: "6s", duration: 28, driftX: -4, driftY: -22, rotate: 20, tone: "ash" },
  { id: "d19", kind: "ash", top: "50%", left: "22%", w: 3, h: 3, delay: "3.6s", duration: 27, driftX: 4, driftY: -20, rotate: -10, tone: "ash" },
  { id: "d20", kind: "ash", top: "76%", left: "36%", w: 3, h: 3, delay: "0.9s", duration: 25, driftX: 3, driftY: -24, rotate: -18, tone: "ash" },
  /* First-viewport pins near hero edges / cream gutters */
  { id: "d22", kind: "pin", top: "8%", left: "1.5%", w: 4, h: 4, delay: "0.2s", duration: 17, driftX: 4, driftY: -28, rotate: 0, tone: "ember" },
  { id: "d23", kind: "pin", top: "14%", left: "98%", w: 4, h: 4, delay: "2.8s", duration: 16, driftX: -4, driftY: -30, rotate: 8, tone: "copper" },
  { id: "d24", kind: "fleck", top: "24%", left: "0.8%", w: 6, h: 2.5, delay: "4.1s", duration: 18, driftX: 5, driftY: -26, rotate: 32, tone: "terracotta" },
  { id: "d25", kind: "glow", top: "38%", left: "97%", w: 7, h: 6, delay: "1.6s", duration: 21, driftX: -5, driftY: -34, rotate: -10, tone: "ember" },
];

/** Panel — fewer, % positions stay inside the surface. */
const PANEL: readonly EmberParticle[] = [
  { id: "p1", kind: "pin", top: "10%", left: "6%", w: 5, h: 5, delay: "0.3s", duration: 15, driftX: 3, driftY: -26, rotate: 0, tone: "copper" },
  { id: "p2", kind: "pin", top: "18%", left: "92%", w: 6, h: 6, delay: "2.5s", duration: 17, driftX: -4, driftY: -32, rotate: 10, tone: "terracotta" },
  { id: "p3", kind: "pin", top: "48%", left: "5%", w: 5, h: 5, delay: "5.5s", duration: 14, driftX: 5, driftY: -28, rotate: -6, tone: "peach" },
  { id: "p4", kind: "pin", top: "78%", left: "91%", w: 5, h: 5, delay: "1.4s", duration: 16, driftX: -3, driftY: -30, rotate: 16, tone: "ember" },
  { id: "p5", kind: "fleck", top: "34%", left: "94%", w: 7, h: 3, delay: "4.5s", duration: 16, driftX: -5, driftY: -32, rotate: 44, tone: "copper" },
  { id: "p6", kind: "fleck", top: "82%", left: "12%", w: 3.5, h: 7, delay: "2s", duration: 18, driftX: 4, driftY: -36, rotate: -36, tone: "terracotta" },
  { id: "p7", kind: "glow", top: "60%", left: "80%", w: 9, h: 8, delay: "3.2s", duration: 20, driftX: -6, driftY: -38, rotate: 8, tone: "ember" },
  { id: "p8", kind: "ash", top: "28%", left: "40%", w: 3.5, h: 3.5, delay: "1.6s", duration: 26, driftX: 2, driftY: -16, rotate: 0, tone: "ash" },
  { id: "p9", kind: "ash", top: "55%", left: "55%", w: 3.5, h: 3.5, delay: "6.8s", duration: 24, driftX: -3, driftY: -18, rotate: 12, tone: "ash" },
  { id: "p10", kind: "ash", top: "88%", left: "38%", w: 3.5, h: 3.5, delay: "3s", duration: 25, driftX: 2, driftY: -20, rotate: -8, tone: "ash" },
];


/**
 * Site-wide sparse hearth — fewer/larger glow shapes than HEARTH (16).
 * Warm tones + rise/flicker timing baked in. Used by Surface tone=hearth
 * default and page shells. Best Story / Popular keep HEARTH via density=hearth.
 */
const SPARSE_HEARTH: readonly EmberParticle[] = [
  { id: "s1", kind: "glow", top: "12%", left: "6%", w: 11, h: 14, delay: "0s", duration: 4.6, driftX: 5, driftY: -88, rotate: -6, tone: "ember" },
  { id: "s2", kind: "pin", top: "18%", left: "88%", w: 9, h: 12, delay: "0.8s", duration: 4.2, driftX: -6, driftY: -82, rotate: 10, tone: "copper" },
  { id: "s3", kind: "fleck", top: "38%", left: "4%", w: 7, h: 12, delay: "1.5s", duration: 5.0, driftX: 7, driftY: -94, rotate: 18, tone: "terracotta" },
  { id: "s4", kind: "glow", top: "42%", left: "92%", w: 12, h: 15, delay: "0.4s", duration: 4.8, driftX: -5, driftY: -90, rotate: -8, tone: "ember" },
  { id: "s5", kind: "pin", top: "58%", left: "10%", w: 8, h: 11, delay: "2.1s", duration: 4.0, driftX: 6, driftY: -78, rotate: 4, tone: "peach" },
  { id: "s6", kind: "glow", top: "62%", left: "78%", w: 11, h: 14, delay: "1.2s", duration: 5.1, driftX: -7, driftY: -96, rotate: 6, tone: "ember" },
  { id: "s7", kind: "fleck", top: "78%", left: "18%", w: 7, h: 13, delay: "0.6s", duration: 4.4, driftX: 8, driftY: -84, rotate: -14, tone: "copper" },
  { id: "s8", kind: "pin", top: "84%", left: "86%", w: 9, h: 12, delay: "1.8s", duration: 4.7, driftX: -4, driftY: -88, rotate: 12, tone: "peach" },
  { id: "s9", kind: "glow", top: "28%", left: "48%", w: 10, h: 13, delay: "2.4s", duration: 5.2, driftX: 3, driftY: -100, rotate: -4, tone: "ember" },
];

/** Best Story / Popular hearth — even 4×4 scatter across the surface, then rise. */
const HEARTH: readonly EmberParticle[] = [
  { id: "h1", kind: "glow", top: "22%", left: "8%", w: 12, h: 16, delay: "0s", duration: 4.4, driftX: 4, driftY: -86, rotate: -6, tone: "ember" },
  { id: "h2", kind: "pin", top: "18%", left: "32%", w: 9, h: 12, delay: "0.45s", duration: 4.8, driftX: -6, driftY: -92, rotate: 8, tone: "copper" },
  { id: "h3", kind: "fleck", top: "26%", left: "56%", w: 7, h: 13, delay: "1.1s", duration: 5.0, driftX: 8, driftY: -78, rotate: 18, tone: "terracotta" },
  { id: "h4", kind: "pin", top: "20%", left: "80%", w: 8, h: 11, delay: "0.7s", duration: 3.9, driftX: -4, driftY: -74, rotate: -10, tone: "peach" },
  { id: "h5", kind: "glow", top: "46%", left: "18%", w: 11, h: 15, delay: "1.6s", duration: 5.1, driftX: 5, driftY: -96, rotate: 4, tone: "ember" },
  { id: "h6", kind: "pin", top: "42%", left: "44%", w: 9, h: 12, delay: "0.25s", duration: 4.3, driftX: -8, driftY: -88, rotate: 12, tone: "copper" },
  { id: "h7", kind: "fleck", top: "50%", left: "68%", w: 7, h: 12, delay: "2.0s", duration: 4.7, driftX: 6, driftY: -102, rotate: -22, tone: "terracotta" },
  { id: "h8", kind: "glow", top: "44%", left: "90%", w: 12, h: 16, delay: "0.9s", duration: 4.6, driftX: -5, driftY: -90, rotate: 2, tone: "ember" },
  { id: "h9", kind: "pin", top: "68%", left: "10%", w: 8, h: 11, delay: "1.4s", duration: 4.1, driftX: 7, driftY: -80, rotate: -8, tone: "peach" },
  { id: "h10", kind: "fleck", top: "72%", left: "36%", w: 6, h: 13, delay: "0.35s", duration: 5.2, driftX: -7, driftY: -98, rotate: 24, tone: "copper" },
  { id: "h11", kind: "pin", top: "66%", left: "60%", w: 9, h: 13, delay: "1.8s", duration: 4.5, driftX: 4, driftY: -84, rotate: -12, tone: "ember" },
  { id: "h12", kind: "glow", top: "70%", left: "84%", w: 11, h: 15, delay: "1.2s", duration: 4.9, driftX: -6, driftY: -88, rotate: 6, tone: "ember" },
  { id: "h13", kind: "pin", top: "88%", left: "22%", w: 8, h: 11, delay: "2.2s", duration: 3.8, driftX: 9, driftY: -72, rotate: 8, tone: "peach" },
  { id: "h14", kind: "pin", top: "86%", left: "48%", w: 8, h: 12, delay: "0.55s", duration: 5.3, driftX: -3, driftY: -104, rotate: -4, tone: "copper" },
  { id: "h15", kind: "fleck", top: "90%", left: "74%", w: 7, h: 12, delay: "2.4s", duration: 4.2, driftX: 8, driftY: -76, rotate: 16, tone: "terracotta" },
  { id: "h16", kind: "glow", top: "84%", left: "6%", w: 10, h: 14, delay: "1.9s", duration: 4.0, driftX: -9, driftY: -82, rotate: -14, tone: "peach" },
];

type EmberFieldProps = {
  /**
   * Particle count + layout set.
   * - dense: tiny edge-biased pins (legacy page overlay without hearth look)
   * - panel: tiny panel pins (legacy)
   * - sparse: site-wide sparse hearth (9 larger glow shapes + rise/flicker)
   * - hearth: Best Story / Popular packed 16-particle set (unchanged)
   */
  density?: "dense" | "panel" | "sparse" | "hearth";
  /**
   * Compat: motion="hearth" with dense/panel selects the sparse hearth particle
   * set (not tiny pins with only timing remapped). Prefer density="sparse".
   * Ignored when density is already "sparse" or "hearth".
   */
  motion?: "default" | "hearth";
  className?: string;
};

function styleOf(p: EmberParticle): CSSProperties {
  return {
    top: p.top,
    left: p.left,
    width: `${p.w}px`,
    height: `${p.h}px`,
    animationDelay: p.delay,
    ["--e-dur" as string]: `${p.duration}s`,
    ["--e-rot" as string]: `${p.rotate}deg`,
    ["--e-dx" as string]: `${p.driftX}px`,
    ["--e-dy" as string]: `${p.driftY}px`,
  };
}

function resolveParticles(
  density: NonNullable<EmberFieldProps["density"]>,
  motion: NonNullable<EmberFieldProps["motion"]>,
): { particles: readonly EmberParticle[]; densityClass: string; hearthVisual: boolean } {
  if (density === "hearth") {
    return { particles: HEARTH, densityClass: "hearth", hearthVisual: true };
  }
  // sparse density, or legacy motion=hearth on dense/panel → real sparse hearth DESIGN
  if (density === "sparse" || motion === "hearth") {
    return { particles: SPARSE_HEARTH, densityClass: "sparse", hearthVisual: true };
  }
  if (density === "dense") {
    return { particles: DENSE, densityClass: "dense", hearthVisual: false };
  }
  return { particles: PANEL, densityClass: "panel", hearthVisual: false };
}

export function EmberField({
  density = "panel",
  motion = "default",
  className = "",
}: EmberFieldProps) {
  const { particles, densityClass, hearthVisual } = resolveParticles(density, motion);
  const classNames = [
    "hw-ember-field",
    `hw-ember-field--${densityClass}`,
    // hearth density already emits --hearth; sparse needs the shared visual/animation CSS
    hearthVisual && densityClass !== "hearth" ? "hw-ember-field--hearth" : "",
    className,
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <div className={classNames} aria-hidden="true">
      {particles.map((p) => (
        <span
          key={p.id}
          className={`hw-ember-field__ember hw-ember-field__ember--${p.kind} hw-ember-field__ember--${p.tone}`}
          style={styleOf(p)}
        />
      ))}
    </div>
  );
}
