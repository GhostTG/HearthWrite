/**
 * Unified HearthWrite Editorial Nib & Wash icon pack (genre / stat) + achievement badges.
 * Genre and stat marks render as inline <svg> so currentColor inherits Clay tokens
 * across Dark, Light, and active pill states.
 */
import { useId, type CSSProperties } from "react";
import { hwPackBadgeMinPx, hwPackBadgeWidthForHeight, type HwPackIconName } from "./packNames";
import { hwPackIconSvg, hwPackIconUrl } from "./packAssets";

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
  const uid = useId().replace(/[^a-zA-Z0-9_-]/g, "");
  const px = size ?? hwPackBadgeMinPx(name);
  const natural = width === "auto";
  const boxW = natural ? hwPackBadgeWidthForHeight(name, px) : px;

  if (!name.startsWith("badge-")) {
    const rawSvg = hwPackIconSvg(name);
    if (!rawSvg) return null;
    const svg = rawSvg.includes("hw-p-") ? rawSvg.replaceAll("hw-p-", `hw-p-${uid}-`) : rawSvg;
    const style: CSSProperties = {
      width: boxW,
      height: px,
      display: "inline-flex",
      alignItems: "center",
      justifyContent: "center",
      flex: "none",
    };
    return (
      <span
        className={`hw-pack-icon hw-pack-icon--svg hw-pack-icon--${name} ${className}`.trim()}
        style={style}
        role={title ? "img" : undefined}
        aria-label={title || undefined}
        aria-hidden={title ? undefined : true}
        title={title}
        dangerouslySetInnerHTML={{ __html: svg }}
      />
    );
  }

  const src = hwPackIconUrl(name);
  if (!src) return null;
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
