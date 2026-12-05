import { useEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from "react";
import type { SpineIndexDTO } from "../../types/spine";
import { decodeTitle } from "./roomFormat";

/**
 * Room wall Story shelf (mockup r10a / r11a): one row of equal-width spines,
 * mixed upright runs and leaning pairs, a centre flat stack held by bookends
 * with a candle on top, varied spine styles with titles, a lit shelf edge.
 * No dates. Pages of one shelf; the arrows turn the page.
 */

type RoomStoryLedgeProps = {
  items: SpineIndexDTO[];
  onOpen: (item: SpineIndexDTO, button: HTMLButtonElement) => void;
};

type Group = { kind: "up" | "right" | "left"; n: number } | { kind: "stack" };

/* r10a story_display(): 4 up, 2 lean right, 3 up, stack, 2 up, 2 lean left, 3 up, 2 lean right, 2 up. */
const PATTERN: Group[] = [
  { kind: "up", n: 4 },
  { kind: "right", n: 2 },
  { kind: "up", n: 3 },
  { kind: "stack" },
  { kind: "up", n: 2 },
  { kind: "left", n: 2 },
  { kind: "up", n: 3 },
  { kind: "right", n: 2 },
  { kind: "up", n: 2 },
];

const SW = 36;
const SH = 236;
const LEAN = 10;
const STACK_W = [196, 184, 172];
const BASE_W = 1133;

type Placed =
  | { type: "spine"; item: SpineIndexDTO; g: number; x: number; deg: number; origin: string }
  | { type: "flat"; item: SpineIndexDTO; g: number; x: number; bottom: number; w: number; j: number }
  | { type: "bookend"; x: number; flip: boolean }
  | { type: "candle"; x: number; bottom: number };

function layout(items: SpineIndexDTO[], start: number, s: number): { placed: Placed[]; used: number; count: number } {
  const sw = SW * s;
  const sh = SH * s;
  const th = (LEAN * Math.PI) / 180;
  const step = sw / Math.cos(th);
  const foot = sh * Math.sin(th);
  const placed: Placed[] = [];
  let k = start;
  let x = 6 * s;
  const left = () => items.length - k;
  const take = () => {
    const item = items[k] as SpineIndexDTO;
    k += 1;
    return { item, g: k - 1 };
  };
  for (const group of PATTERN) {
    if (left() <= 0) break;
    if (group.kind === "up") {
      for (let j = 0; j < group.n && left() > 0; j += 1) {
        placed.push({ type: "spine", ...take(), x, deg: 0, origin: "50% 100%" });
        x += sw + 1;
      }
    } else if (group.kind === "right") {
      if (left() < group.n) continue;
      const xs = Array.from({ length: group.n }, (_, j) => x + sw * Math.cos(th) + j * step);
      for (const xx of xs) placed.push({ type: "spine", ...take(), x: xx - sw, deg: LEAN, origin: "100% 100%" });
      x = (xs[xs.length - 1] as number) + foot - 2;
    } else if (group.kind === "left") {
      if (left() < group.n) continue;
      const x0 = x + foot;
      for (let j = 0; j < group.n; j += 1) placed.push({ type: "spine", ...take(), x: x0 + j * step, deg: -LEAN, origin: "0% 100%" });
      x = x0 + (group.n - 1) * step + sw * Math.cos(th) + 2;
    } else {
      if (left() < 3) continue;
      placed.push({ type: "bookend", x: x + 4 * s, flip: false });
      x += 40 * s;
      STACK_W.forEach((w, j) => {
        placed.push({ type: "flat", ...take(), x: x + j * 8 * s, bottom: j * 29 * s, w: w * s, j });
      });
      placed.push({ type: "candle", x: x + 128 * s, bottom: 87 * s });
      x += 200 * s;
      placed.push({ type: "bookend", x, flip: true });
      x += 38 * s;
    }
  }
  return { placed, used: x, count: k - start };
}

/* Spine dressings (r10a spine10 v0..v5): raised bands, paper label + gilt rules,
   dark cap + gilt + diamond, four gilt rules, dark foot + band, diamonds + rules. */
function Dressing({ v }: { v: number }): ReactNode {
  switch (v) {
    case 0:
      return (
        <>
          <i className="rb" style={{ top: "7%" }} />
          <i className="rb" style={{ top: "14%" }} />
          <i className="rb" style={{ bottom: "14%" }} />
          <i className="rb" style={{ bottom: "7%" }} />
        </>
      );
    case 1:
      return (
        <>
          <i className="lb" style={{ top: "8%" }} />
          <i className="gr" style={{ bottom: "8.5%" }} />
          <i className="gr" style={{ bottom: "10.6%" }} />
        </>
      );
    case 2:
      return (
        <>
          <i className="cb" style={{ top: 0, height: "22%" }} />
          <i className="gr" style={{ top: "22%" }} />
          <i className="dm" style={{ bottom: "8.5%" }} />
        </>
      );
    case 3:
      return (
        <>
          <i className="gr" style={{ top: "5%" }} />
          <i className="gr" style={{ top: "7.2%" }} />
          <i className="gr" style={{ bottom: "5%" }} />
          <i className="gr" style={{ bottom: "7.2%" }} />
        </>
      );
    case 4:
      return (
        <>
          <i className="cb" style={{ bottom: 0, height: "19.5%" }} />
          <i className="gr" style={{ bottom: "19.5%" }} />
          <i className="rb" style={{ top: "8.5%" }} />
        </>
      );
    default:
      return (
        <>
          <i className="dm" style={{ top: "7.6%" }} />
          <i className="gr" style={{ top: "12.7%" }} />
          <i className="gr" style={{ bottom: "12.7%" }} />
          <i className="dm" style={{ bottom: "7.6%" }} />
        </>
      );
  }
}

const TITLE_Y = ["50%", "56%", "58%", "50%", "44%", "50%"];

function Bookend({ flip }: { flip: boolean }) {
  const w = 30;
  const h = 128;
  return (
    <svg viewBox={`0 0 ${w} ${h}`} className="hw-room-ledge__bookend-svg" aria-hidden="true">
      <g transform={flip ? `translate(${w},0) scale(-1,1)` : undefined}>
        <path d={`M2 ${h} V24 Q2 4 15 2 Q28 4 28 24 V${h}Z`} fill="var(--hw-wall-2)" stroke="var(--hw-wall-1)" />
        <path d={`M6 ${h - 6} V26 Q6 9 15 7 Q24 9 24 26 V${h - 6}Z`} fill="none" stroke="var(--hw-wall-brass)" strokeWidth="2" />
        <path d={`M15 ${h - 46} Q8 ${h - 60} 14 ${h - 74} Q16 ${h - 64} 20 ${h - 66} Q22 ${h - 54} 15 ${h - 46}Z`} fill="var(--hw-wall-brass-hi)" />
        <rect x="0" y={h - 4} width={w} height="4" fill="var(--hw-wall-brass-lo)" />
      </g>
    </svg>
  );
}

function Candle() {
  return (
    <svg viewBox="0 0 30 80" className="hw-room-ledge__candle-svg" aria-hidden="true">
      <circle cx="15" cy="10" r="22" fill="var(--hw-wall-lamp)" opacity="0.18" />
      <path className="hw-room-ledge__flame" d="M15 0 Q20 8 15 14 Q10 8 15 0Z" fill="var(--hw-wall-core)" />
      <rect x="11" y="14" width="8" height="36" fill="var(--hw-wall-paper-a)" />
      <path d="M4 50 H26 L22 58 H8Z" fill="var(--hw-wall-brass)" />
      <rect x="13" y="58" width="4" height="14" fill="var(--hw-wall-brass-lo)" />
      <ellipse cx="15" cy="76" rx="11" ry="4" fill="var(--hw-wall-brass)" />
    </svg>
  );
}

export function RoomStoryLedge({ items, onOpen }: RoomStoryLedgeProps) {
  const hostRef = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(0);
  const [page, setPage] = useState(0);

  useEffect(() => {
    const el = hostRef.current;
    if (!el) return undefined;
    const measure = () => setWidth(el.clientWidth);
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  useEffect(() => setPage(0), [items]);

  const s = width > 0 ? Math.max(0.5, Math.min(1.12, (width - 48) / BASE_W)) : 1;
  const perPage = useMemo(() => layout(items, 0, s).count || 1, [items, s]);
  const pages = Math.max(1, Math.ceil(items.length / perPage));
  const current = Math.min(page, pages - 1);
  const start = current * perPage;
  const shelf = useMemo(() => layout(items, start, s), [items, start, s]);
  const offset = Math.max(0, (width - shelf.used) / 2);
  const sh = SH * s;

  return (
    <div className="hw-room-ledge" style={{ "--ledge-s": s.toFixed(3), "--ledge-h": `${sh.toFixed(1)}px` } as CSSProperties}>
      <div className="hw-room-ledge__glow" aria-hidden="true" />
      <div className="hw-room-ledge__pager" aria-label="Story shelf pages">
                <span className="hw-room-ledge__arrows">
          <button type="button" aria-label="Previous shelf of stories" disabled={current === 0 || pages <= 1} onClick={() => setPage(current - 1)}>
            <svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false">
              <path d="M9.75 3.5 5.75 8l4 4.5" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </button>
          <button type="button" aria-label="Next shelf of stories" disabled={current >= pages - 1 || pages <= 1} onClick={() => setPage(current + 1)}>
            <svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false">
              <path d="M6.25 3.5 10.25 8l-4 4.5" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </button>
        </span>
        <span className="hw-room-ledge__count">
          {`${(start + shelf.count).toLocaleString()} of ${items.length.toLocaleString()}`}
        </span>
      </div>
      <div className="hw-room-ledge__host" ref={hostRef}>
        <div className="hw-room-ledge__row" role="list" aria-label="Published stories" style={{ left: offset, width: shelf.used }}>
          {shelf.placed.map((p) => {
            if (p.type === "bookend") {
              return (
                <span key={`be-${p.x}`} className="hw-room-ledge__bookend" style={{ left: p.x }} aria-hidden="true">
                  <Bookend flip={p.flip} />
                </span>
              );
            }
            if (p.type === "candle") {
              return (
                <span key="candle" className="hw-room-ledge__candle" style={{ left: p.x, bottom: p.bottom }} aria-hidden="true">
                  <Candle />
                </span>
              );
            }
            const title = decodeTitle(p.item.title);
            const dye = `var(--hw-spine-${(p.g * 5 + 3) % 12})`;
            if (p.type === "flat") {
              return (
                <button
                  key={p.item.id}
                  type="button"
                  role="listitem"
                  className="hw-room-ledge__flat"
                  style={{ left: p.x, bottom: p.bottom, width: p.w, "--c": `var(--hw-spine-${[3, 9, 5][p.j] ?? 3})` } as CSSProperties}
                  aria-label={`${title}. ${p.item.genre}. Open story details.`}
                  onClick={(event) => onOpen(p.item, event.currentTarget)}
                >
                  <span>{title}</span>
                </button>
              );
            }
            const v = p.g % 6;
            const fs = Math.max(8, Math.min(11.5, (SH - 110) / (Math.max(title.length, 4) * 0.58))) * s;
            return (
              <button
                key={p.item.id}
                type="button"
                role="listitem"
                className={`hw-room-ledge__spine hw-room-ledge__spine--v${v}`}
                style={
                  {
                    left: p.x,
                    transform: p.deg ? `rotate(${p.deg}deg)` : undefined,
                    transformOrigin: p.origin,
                    "--c": dye,
                    "--ty": TITLE_Y[v],
                    "--fs": `${fs.toFixed(1)}px`,
                  } as CSSProperties
                }
                aria-label={`${title}. ${p.item.genre}. Open story details.`}
                onClick={(event) => onOpen(p.item, event.currentTarget)}
              >
                <Dressing v={v} />
                <span className={`tl${v === 2 || v === 5 ? " g" : ""}`}>{title}</span>
              </button>
            );
          })}
        </div>
      </div>
      <div className="hw-room-ledge__plank" aria-hidden="true" />
    </div>
  );
}
