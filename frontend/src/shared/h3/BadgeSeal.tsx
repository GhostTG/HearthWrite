import { useId, useMemo } from "react";
import {
  resolveBadgeMeta,
  type BadgeFxMode,
  type BadgeShape,
  type BadgeSymbolKey,
  type BadgeTier,
} from "./badgeSymbols";
import { renderBadgeSvg } from "./badgeSvgEngine";
import "./badge-seal.css";

export type BadgeSealProps = {
  symbol: BadgeSymbolKey;
  shape?: BadgeShape;
  tier?: BadgeTier;
  locked?: boolean;
  size?: number;
  label?: string;
  fx?: BadgeFxMode;
};

/**
 * HearthWrite Gamification v5 — Unified Satin-Heirloom 3D SVG Badge Seal.
 * Pure inline SVG with geometrically exact angular outer frames, per-line
 * center-well engraving patterns, 4-tier structural progression (Bronze -> Ember),
 * and composable special-effects hooks.
 */
export function BadgeSeal({
  symbol,
  shape,
  tier = 2,
  locked = false,
  size = 78,
  label,
  fx = "none",
}: BadgeSealProps) {
  const reactId = useId();
  const safeUid = useMemo(() => `hw-b-${reactId.replace(/[^a-zA-Z0-9_-]/g, "")}`, [reactId]);
  const meta = resolveBadgeMeta(symbol);
  const resolvedShape = shape ?? meta.defaultShape;
  const safeTier = Math.max(1, Math.min(4, tier || 1)) as 1 | 2 | 3 | 4;

  const svgMarkup = useMemo(
    () =>
      renderBadgeSvg({
        uid: safeUid,
        symbol,
        shape: resolvedShape,
        tier: safeTier,
        locked,
        fx,
        size,
      }),
    [safeUid, symbol, resolvedShape, safeTier, locked, fx, size]
  );

  return (
    <span
      className={`hw-satin-seal hw-satin-seal--${resolvedShape} ${locked ? "is-locked" : `is-t${safeTier}`}${fx !== "none" ? ` has-fx-${fx}` : ""}`}
      style={{ width: size, height: size }}
      role={label ? "img" : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
    >
      <span
        className="hw-satin-seal__svg-wrap"
        dangerouslySetInnerHTML={{ __html: svgMarkup }}
      />
      {!locked && safeTier >= 3 && (
        <span className="hw-satin-seal__sparks" aria-hidden="true">
          <span className="hw-satin-seal__spark hw-satin-seal__spark--1" />
          <span className="hw-satin-seal__spark hw-satin-seal__spark--2" />
          <span className="hw-satin-seal__spark hw-satin-seal__spark--3" />
          {safeTier === 4 && (
            <>
              <span className="hw-satin-seal__spark hw-satin-seal__spark--4" />
              <span className="hw-satin-seal__spark hw-satin-seal__spark--5" />
              <span className="hw-satin-seal__spark hw-satin-seal__spark--6" />
            </>
          )}
        </span>
      )}
    </span>
  );
}
