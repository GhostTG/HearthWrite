/**
 * Hand-drawn r15c icon pack (genre / stat / achievement). Ship as-is — no recolour or effects.
 * Shared so Home, Explore, and Collections can reuse the same marks.
 */
import type { CSSProperties } from "react";
import { hwPackBadgeMinPx, hwPackBadgeWidthForHeight, type HwPackIconName } from "./packNames";

const modules = import.meta.glob("./svg/*.svg", { eager: true, query: "?url", import: "default" }) as Record<
  string,
  string
>;

function urlFor(name: string): string {
  const key = `./svg/${name}.svg`;
  return modules[key] || "";
}

export function HwPackIcon({
  name,
  size,
  width = "square",
  className = "",
  title,
}: {
  name: HwPackIconName;
  /** Box size (square) or height when width is `"auto"`. */
  size?: number;
  /** `"square"` (default, CapStats) or `"auto"` (hover marks — width from viewBox aspect). */
  width?: "square" | "auto";
  className?: string;
  title?: string;
}) {
  const src = urlFor(name);
  if (!src) return null;
  const px = size ?? hwPackBadgeMinPx(name);
  const natural = width === "auto";
  // Explicit width from cropped viewBox aspect — SVG root width/height are often square.
  const boxW = natural ? hwPackBadgeWidthForHeight(name, px) : px;
  const style: CSSProperties = { width: boxW, height: px };
  return (
    <img
      className={`hw-pack-icon ${className}`.trim()}
      src={src}
      alt={title ?? ""}
      aria-hidden={title ? undefined : true}
      width={boxW}
      height={px}
      style={style}
      draggable={false}
      decoding="async"
    />
  );
}
