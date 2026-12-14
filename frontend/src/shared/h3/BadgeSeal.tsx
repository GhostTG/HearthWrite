import type { CSSProperties } from "react";
import {
  getCeramicBadgeUrl,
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
 * HearthWrite Gamification v4 — Satin Glazed Ceramic & Metal Inlay Bespoke Badge Seal.
 * Unlocked badges render their unique per-achievement tier WebP (`badges/{slug}-t{1..4}.webp`)
 * with silhouette-masked diagonal hover sheen; locked badges show the track shape + ceramic padlock.
 */
export function BadgeSeal({
  symbol,
  shape = "circle",
  tier = 2,
  locked = false,
  size = 78,
  label,
  assetBaseUrl,
}: BadgeSealProps) {
  const safeTier = Math.max(1, Math.min(4, tier || 1)) as 1 | 2 | 3 | 4;

  if (locked) {
    const frameUrl = getCeramicFrameUrl(shape, 1, assetBaseUrl);
    const lockUrl = getCeramicEmblemUrl(symbol, true, assetBaseUrl);
    const lockSize = Math.round(size * 0.44);

    return (
      <span
        className={`hw-ceramic-seal hw-ceramic-seal--${shape} is-locked`}
        style={{ width: size, height: size }}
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
          src={lockUrl}
          alt=""
          width={lockSize}
          height={lockSize}
          loading="lazy"
          decoding="async"
        />
      </span>
    );
  }

  const badgeUrl = getCeramicBadgeUrl(symbol, safeTier, assetBaseUrl);
  const style = {
    width: size,
    height: size,
    "--hw-seal-mask": `url("${badgeUrl}")`,
  } as CSSProperties;

  return (
    <span
      className={`hw-ceramic-seal hw-ceramic-seal--${shape} is-t${safeTier}`}
      style={style}
      role={label ? "img" : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
    >
      <img
        className="hw-ceramic-seal__art"
        src={badgeUrl}
        alt=""
        width={size}
        height={size}
        loading="lazy"
        decoding="async"
      />
    </span>
  );
}
