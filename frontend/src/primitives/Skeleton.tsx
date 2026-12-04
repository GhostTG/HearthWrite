import type { HTMLAttributes } from "react";
import "../visual/room-states.css";

export type SkeletonProps = Omit<HTMLAttributes<HTMLDivElement>, "children"> & {
  /** Line count. The last line is shorter. Clamped to 1–6. */
  lines?: number;
  /** A quiet block above the lines, for a cover-sized wait. Never a book. */
  block?: boolean;
  label?: string;
};

/**
 * Room loading placeholder. The sheen stops under reduced motion and
 * `data-hw-fx="off"`. It does not draw a cover or a title.
 */
export function Skeleton({
  lines = 3,
  block = false,
  label = "Loading",
  className = "",
  ...rest
}: SkeletonProps) {
  const count = Math.max(1, Math.min(lines, 6));
  const rootClass = ["hw-room-skeleton", className.trim()].filter(Boolean).join(" ");

  return (
    <div {...rest} className={rootClass} role="status" aria-busy="true">
      <span className="hw-room-skeleton__label">{label}</span>
      {block ? <span className="hw-room-skeleton__block" aria-hidden="true" /> : null}
      {Array.from({ length: count }, (_, index) => (
        <span
          key={index}
          className={
            index === count - 1
              ? "hw-room-skeleton__line hw-room-skeleton__line--short"
              : "hw-room-skeleton__line"
          }
          aria-hidden="true"
        />
      ))}
    </div>
  );
}
