/**
 * Hand-drawn r15c icon pack (genre / stat / achievement). Ship as-is — no recolour or effects.
 * Shared so Home, Explore, and Collections can reuse the same marks.
 */
import type { CSSProperties } from "react";
import { hwPackBadgeMinPx, type HwPackIconName } from "./packNames";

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
  className = "",
  title,
}: {
  name: HwPackIconName;
  size?: number;
  className?: string;
  title?: string;
}) {
  const src = urlFor(name);
  if (!src) return null;
  const px = size ?? hwPackBadgeMinPx(name);
  const style: CSSProperties = { width: px, height: px };
  return (
    <img
      className={`hw-pack-icon ${className}`.trim()}
      src={src}
      alt={title ?? ""}
      aria-hidden={title ? undefined : true}
      width={px}
      height={px}
      style={style}
      draggable={false}
      decoding="async"
    />
  );
}
