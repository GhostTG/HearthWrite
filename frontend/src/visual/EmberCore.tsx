import type { CSSProperties } from "react";
import "./ember-core.css";

export type EmberCoreProps = {
  /** 0–1 heat. */
  heat?: number;
  className?: string;
  style?: CSSProperties;
  "aria-hidden"?: boolean | "true" | "false";
};

/**
 * Flame-shaped ember for filled reading-streak slots.
 * Not a circular marble — teardrop fire with a hot core.
 */
export function EmberCore({ heat = 0.4, className = "", style, "aria-hidden": ariaHidden = true }: EmberCoreProps) {
  const clamped = Math.max(0, Math.min(1, heat));
  const quiet = clamped < 0.12;
  const rootClass = ["hw-ember-core", quiet ? "hw-ember-core--quiet" : "", className.trim()].filter(Boolean).join(" ");
  const merged = {
    "--hw-ember-heat": clamped.toFixed(3),
    ...style,
  } as CSSProperties;

  return (
    <span className={rootClass} style={merged} aria-hidden={ariaHidden}>
      <span className="hw-ember-core__glow" />
      <svg className="hw-ember-core__svg" viewBox="0 0 32 40" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path
          className="hw-ember-core__outer"
          d="M16 1.6c.9 6.4 10.2 10.2 10.2 20.4 0 6.4-4.4 12.4-10.2 12.4S5.8 28.4 5.8 22 15.1 8 16 1.6Z"
        />
        <path
          className="hw-ember-core__inner"
          d="M16 11.2c.55 3.6 6.2 5.4 6.2 11.2 0 3.6-2.6 7.2-6.2 7.2S9.8 26 9.8 22.4 15.45 14.8 16 11.2Z"
        />
        <path
          className="hw-ember-core__hot"
          d="M16 18.4c.3 1.8 3.1 2.6 3.1 5.4 0 1.8-1.3 3.5-3.1 3.5s-3.1-1.7-3.1-3.5 2.8-3.6 3.1-5.4Z"
        />
      </svg>
      {clamped >= 0.2 ? <span className="hw-ember-core__spark hw-ember-core__spark--a" /> : null}
      {clamped >= 0.45 ? <span className="hw-ember-core__spark hw-ember-core__spark--b" /> : null}
    </span>
  );
}
