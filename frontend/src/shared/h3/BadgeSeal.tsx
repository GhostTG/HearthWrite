import type { CSSProperties } from "react";
import {
  getCeramicEmblemUrl,
  getCeramicFrameUrl,
  type BadgeShape,
  type BadgeSymbolKey,
  type BadgeTier,
} from "./badgeSymbols";
import "./badge-seal.css";

export type BadgeSealProps = {
  symbol: BadgeSymbolKey;
  shape?: BadgeShape;
  tier?: BadgeTier;
  locked?: boolean;
  size?: number;
  label?: string;
  /** Optional override for ceramic WebP directory (useful in Storybook/tests). */
  assetBaseUrl?: string;
};

/**
 * HearthWrite Gamification v4 — Satin Glazed Ceramic & Metal Inlay Badge Seal.
 * Composites a locked die-cut tier frame (Bronze / Silver / Gold / Ember) with a
 * matching bone-ivory & terracotta ceramic center emblem and masked hover sheen.
 */
export function BadgeSeal({
  symbol,
  shape = "circle",
  tier = 2,
  locked = false,
  size = 76,
  label,
  assetBaseUrl,
}: BadgeSealProps) {
  const safeTier = (locked ? 1 : Math.max(1, Math.min(4, tier || 1))) as 1 | 2 | 3 | 4;
  const tierClass = locked ? "is-locked" : `is-t${safeTier}`;
  const frameUrl = getCeramicFrameUrl(shape, safeTier, assetBaseUrl);
  const emblemUrl = getCeramicEmblemUrl(symbol, locked, assetBaseUrl);
  const emblemSize = Math.round(size * 0.54);

  const style = {
    width: size,
    height: size,
    "--hw-seal-mask": `url("${frameUrl}")`,
  } as CSSProperties;

  return (
    <span
      className={`hw-ceramic-seal hw-ceramic-seal--${shape} ${tierClass}`}
      style={style}
      role={label ? "img" : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
    >
      <img
        className="hw-ceramic-seal__frame"
        src={frameUrl}
        alt=""
        width={size}
        height={size}
        loading="lazy"
        decoding="async"
      />
      <img
        className="hw-ceramic-seal__emblem"
        src={emblemUrl}
        alt=""
        width={emblemSize}
        height={emblemSize}
        loading="lazy"
        decoding="async"
      />
    </span>
  );
}
