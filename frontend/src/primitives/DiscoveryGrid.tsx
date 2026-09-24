import type { ReactNode } from "react";
import "./discovery-grid.css";

type DiscoveryGridProps = {
  className?: string;
  children: ReactNode;
  /** Accessible label for the grid region. */
  "aria-label"?: string;
};

export function DiscoveryGrid({
  className = "",
  children,
  "aria-label": ariaLabel = "Discovery grid",
}: DiscoveryGridProps) {
  return (
    <div
      className={`hw-discovery-grid ${className}`.trim()}
      role="list"
      aria-label={ariaLabel}
    >
      {children}
    </div>
  );
}
