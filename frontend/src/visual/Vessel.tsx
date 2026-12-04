import type { CSSProperties, ReactNode } from "react";
import { RoomMark } from "./RoomMark";
import type { RoomMarkName, VesselMotif } from "./types";
import "./room-states.css";
import "./vessel.css";

export type VesselTone = "empty" | "error";

export type VesselProps = {
  label?: string;
  motif?: VesselMotif;
  variant?: "panel" | "portrait" | "banner" | "compact";
  /**
   * Empty keeps role="note". Error uses role="alert" and states the failure in `label`.
   * One sentence in `label`, one action in `children`.
   */
  tone?: VesselTone;
  /**
   * Set 4b mark (64 px). Omit it and the geometric motif stays.
   * While the Room flag is off the mark is hidden, so existing vessels do not change.
   */
  mark?: RoomMarkName;
  className?: string;
  style?: CSSProperties;
  /** Hide the note role when the vessel sits inside a named slot. */
  decorative?: boolean;
  children?: ReactNode;
};

function VesselMotifArt({ motif }: { motif: VesselMotif }) {
  if (motif === "orbit") {
    return (
      <svg className="hw-vessel__motif" viewBox="0 0 80 80" aria-hidden="true" focusable="false">
        <circle cx="40" cy="40" r="28" fill="none" stroke="currentColor" strokeWidth="1.25" opacity="0.45" />
        <circle cx="40" cy="40" r="16" fill="none" stroke="currentColor" strokeWidth="1" opacity="0.7" />
        <path d="M40 18 L44 28 L40 26 L36 28 Z" fill="currentColor" />
        <circle cx="40" cy="40" r="3" fill="currentColor" />
      </svg>
    );
  }
  if (motif === "ember") {
    return (
      <svg className="hw-vessel__motif" viewBox="0 0 80 80" aria-hidden="true" focusable="false">
        <path
          d="M40 14 C46 28 58 34 58 48 C58 60 50 68 40 68 C30 68 22 60 22 48 C22 34 34 28 40 14 Z"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.4"
        />
        <path d="M40 32 C43 38 48 41 48 48 C48 53 44 57 40 57 C36 57 32 53 32 48 C32 41 37 38 40 32 Z" fill="currentColor" opacity="0.35" />
      </svg>
    );
  }
  if (motif === "grid") {
    return (
      <svg className="hw-vessel__motif" viewBox="0 0 80 80" aria-hidden="true" focusable="false">
        <rect x="14" y="18" width="52" height="44" rx="3" fill="none" stroke="currentColor" strokeWidth="1.2" />
        <path d="M14 36 H66 M14 50 H66 M32 18 V62 M48 18 V62" stroke="currentColor" strokeWidth="1" opacity="0.55" />
      </svg>
    );
  }
  return (
    <svg className="hw-vessel__motif" viewBox="0 0 80 80" aria-hidden="true" focusable="false">
      <path d="M40 10 L66 40 L40 70 L14 40 Z" fill="none" stroke="currentColor" strokeWidth="1.3" />
      <path d="M40 24 L54 40 L40 56 L26 40 Z" fill="currentColor" opacity="0.22" />
    </svg>
  );
}

/**
 * Geometric empty-slot chrome. Use when a Home slot has no real story/genre/ritual.
 * Never a dummy catalog book.
 */
export function Vessel({
  label = "",
  motif = "diamond",
  variant = "panel",
  tone = "empty",
  mark,
  className = "",
  style,
  decorative = false,
  children,
}: VesselProps) {
  const rootClass = [
    "hw-vessel",
    variant !== "panel" ? `hw-vessel--${variant}` : "",
    tone === "error" ? "hw-vessel--error" : "",
    mark ? "hw-vessel--marked" : "",
    className.trim(),
  ]
    .filter(Boolean)
    .join(" ");

  const role = decorative ? undefined : tone === "error" ? "alert" : "note";

  return (
    <div
      className={rootClass}
      style={style}
      role={role}
      aria-hidden={decorative ? true : undefined}
    >
      <span className="hw-vessel__grain" aria-hidden="true" />
      <VesselMotifArt motif={motif} />
      {mark ? <RoomMark name={mark} /> : null}
      {label ? <p className="hw-vessel__copy">{label}</p> : null}
      {children}
    </div>
  );
}
