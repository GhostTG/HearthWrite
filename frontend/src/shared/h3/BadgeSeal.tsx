import { useId, useMemo } from "react";
import type {
  BadgeFxMode,
  BadgeShape,
  BadgeSymbolKey,
  BadgeTier,
} from "./badgeSymbols";

export type BadgeSealProps = {
  symbol: BadgeSymbolKey;
  shape?: BadgeShape;
  tier?: BadgeTier;
  locked?: boolean;
  size?: number;
  label?: string;
  fx?: BadgeFxMode;
};

interface HwBadgeWindow extends Window {
  hwResolveBadgeMeta?: (symbol: BadgeSymbolKey) => { defaultShape: BadgeShape };
  hwRenderBadgeSvg?: (opts: {
    uid: string;
    symbol: BadgeSymbolKey;
    shape: BadgeShape;
    tier: 1 | 2 | 3 | 4;
    locked: boolean;
    fx: BadgeFxMode;
    size: number;
  }) => string;
}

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
  const hw = typeof window !== "undefined" ? (window as HwBadgeWindow) : null;
  const resolvedShape: BadgeShape = shape ?? hw?.hwResolveBadgeMeta?.(symbol)?.defaultShape ?? "wax";
  const safeTier = Math.max(1, Math.min(4, tier || 1)) as 1 | 2 | 3 | 4;

  const svgMarkup = useMemo(
    () =>
      hw?.hwRenderBadgeSvg?.({
        uid: safeUid,
        symbol,
        shape: resolvedShape,
        tier: safeTier,
        locked,
        fx,
        size,
      }) ?? "",
    [hw, safeUid, symbol, resolvedShape, safeTier, locked, fx, size]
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
