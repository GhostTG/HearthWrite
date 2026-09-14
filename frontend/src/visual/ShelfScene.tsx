import type { CSSProperties, ReactNode } from "react";
import "./tokens/object.css";
import "./shelf-scene.css";

export type ShelfSceneProps = {
  children: ReactNode;
  className?: string;
  style?: CSSProperties;
  /** Role for the books track (default list). */
  role?: string;
  "aria-label"?: string;
  trackWidth?: number | string;
};

/**
 * Composed shelf scene: plank, front edge, AO — books as children.
 * No boxed back panel; shelf sits on the page canvas.
 */
export function ShelfScene({
  children,
  className = "",
  style,
  role = "list",
  "aria-label": ariaLabel,
  trackWidth,
}: ShelfSceneProps) {
  const rootClass = ["hw-shelf-scene", className.trim()].filter(Boolean).join(" ");
  const trackStyle = {
    ...(trackWidth != null ? { width: trackWidth } : null),
    ...style,
  } as CSSProperties;

  return (
    <div className={rootClass}>
      <div className="hw-shelf-scene__track" style={trackStyle} role={role} aria-label={ariaLabel}>
        {children}
        <div className="hw-shelf-scene__contact" aria-hidden="true" />
        <div className="hw-shelf-scene__plank-top" aria-hidden="true" />
        <div className="hw-shelf-scene__plank-front" aria-hidden="true" />
        <div className="hw-shelf-scene__underside" aria-hidden="true" />
      </div>
    </div>
  );
}
