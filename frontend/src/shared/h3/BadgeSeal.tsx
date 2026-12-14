import { BADGE_SYMBOLS, type BadgeShape, type BadgeSymbolKey, type BadgeTier } from "./badgeSymbols";
import "./badge-seal.css";

export type BadgeSealProps = {
  symbol: BadgeSymbolKey;
  shape?: BadgeShape;
  tier?: BadgeTier;
  locked?: boolean;
  size?: number;
  label?: string;
};

function renderFrame(shape: BadgeShape) {
  if (shape === "circle") {
    return (
      <>
        {/* Sunlit top-left beveled arc + shaded bottom-right beveled arc */}
        <path className="hw-a1-hi" d="M 11.5 52.5 A 29 29 0 0 1 52.5 11.5 L 48.3 15.7 A 23 23 0 0 0 15.7 48.3 Z" />
        <path className="hw-a1-lo" d="M 52.5 11.5 A 29 29 0 0 1 11.5 52.5 L 15.7 48.3 A 23 23 0 0 0 48.3 15.7 Z" />
        <circle className="hw-a1-well" cx="32" cy="32" r="23" />
      </>
    );
  }
  if (shape === "hex") {
    return (
      <>
        {/* Sunlit top-left 3 hexagon bevel edges */}
        <polygon className="hw-a1-hi" points="32,3 57,17.5 51.8,20.5 32,9.2 12.2,20.5 12.2,43.5 7,46.5 7,17.5" />
        {/* Shaded bottom-right 3 hexagon bevel edges */}
        <polygon className="hw-a1-lo" points="57,17.5 57,46.5 32,61 7,46.5 12.2,43.5 32,54.8 51.8,43.5 51.8,20.5" />
        <polygon className="hw-a1-well" points="32,9.2 51.8,20.5 51.8,43.5 32,54.8 12.2,43.5 12.2,20.5" />
      </>
    );
  }
  return (
    <>
      {/* Octagon A1 beveled frame — sunlit top-left half, shaded bottom-right half */}
      <polygon className="hw-a1-hi" points="20,3 44,3 41.6,8.6 22.4,8.6 8.6,22.4 8.6,41.6 3,44 3,20" />
      <polygon className="hw-a1-lo" points="44,3 61,20 61,44 44,61 20,61 3,44 8.6,41.6 22.4,55.4 41.6,55.4 55.4,41.6 55.4,22.4 41.6,8.6" />
      <polygon className="hw-a1-well" points="22.4,8.6 41.6,8.6 55.4,22.4 55.4,41.6 41.6,55.4 22.4,55.4 8.6,41.6 8.6,22.4" />
    </>
  );
}

/**
 * HearthWrite A1 Faceted Relief Badge Seal.
 * Pure two-tone beveled vector geometry with CSS-token metal tiers
 * and built-in hover specular sheen / ember core pulse hooks.
 */
export function BadgeSeal({
  symbol,
  shape = "circle",
  tier = 2,
  locked = false,
  size = 64,
  label,
}: BadgeSealProps) {
  const glyph = BADGE_SYMBOLS[locked ? "lock" : symbol] ?? BADGE_SYMBOLS.reader_chapters;
  const tierClass = locked ? "is-locked" : `is-t${Math.max(1, Math.min(4, tier || 1))}`;

  return (
    <span
      className={`hw-a1-seal hw-a1-seal--${shape} ${tierClass}`}
      style={{ width: size, height: size }}
      role={label ? "img" : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
    >
      <svg viewBox="0 0 64 64" width={size} height={size} fill="none" xmlns="http://www.w3.org/2000/svg">
        {renderFrame(shape)}
        {glyph.hi.map((d, i) => (
          <path key={`hi-${i}`} className="hw-a1-hi" d={d} fillRule="evenodd" />
        ))}
        {glyph.lo.map((d, i) => (
          <path key={`lo-${i}`} className="hw-a1-lo" d={d} fillRule="evenodd" />
        ))}
        {!locked &&
          glyph.core?.map((d, i) => (
            <path key={`core-${i}`} className="hw-a1-core" d={d} />
          ))}
      </svg>
    </span>
  );
}
