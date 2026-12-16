import type { ReactNode } from "react";
import "./stage.css";

export type StageDensity = "wide" | "content" | "cozy" | "rail";

type StageProps = {
  density?: StageDensity;
  /** When true, applies ≥1680px ad-rail content cap. */
  adAware?: boolean;
  /** When false, Stage does not add horizontal padding (parent owns gutters). */
  pad?: boolean;
  className?: string;
  children: ReactNode;
  as?: "div" | "main" | "section";
};

export function Stage({
  density = "wide",
  adAware = false,
  pad = true,
  className = "",
  children,
  as: Tag = "div",
}: StageProps) {
  const classes = [
    "hw-stage",
    `hw-stage--${density}`,
    pad ? "hw-stage--pad" : "",
    adAware ? "hw-stage--ad-aware" : "",
    className,
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <Tag className={classes}>
      {children}
    </Tag>
  );
}
