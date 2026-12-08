import { useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from "react";

const MIN_W = 200;
const MAX_W = 420;

export function Pane({
  label,
  side = "start",
  width = 276,
  collapsed = false,
  onCollapsedChange,
  children,
}: {
  label: string;
  side?: "start" | "end";
  width?: number;
  collapsed?: boolean;
  onCollapsedChange?: (next: boolean) => void;
  children: ReactNode;
}) {
  const [w, setW] = useState(width);
  const drag = useRef<{ x: number; w: number } | null>(null);

  function clamp(next: number) {
    return Math.min(MAX_W, Math.max(MIN_W, next));
  }

  function onPointerDown(event: PointerEvent<HTMLButtonElement>) {
    drag.current = { x: event.clientX, w };
    event.currentTarget.setPointerCapture(event.pointerId);
  }

  function onPointerMove(event: PointerEvent<HTMLButtonElement>) {
    if (!drag.current) return;
    const delta = event.clientX - drag.current.x;
    const signed = side === "start" ? delta : -delta;
    setW(clamp(drag.current.w + signed));
  }

  function onPointerUp() {
    drag.current = null;
  }

  function onSplitKey(event: KeyboardEvent<HTMLButtonElement>) {
    const step = event.shiftKey ? 32 : 16;
    if (event.key === "ArrowLeft") {
      event.preventDefault();
      setW((current) => clamp(current + (side === "start" ? -step : step)));
    }
    if (event.key === "ArrowRight") {
      event.preventDefault();
      setW((current) => clamp(current + (side === "start" ? step : -step)));
    }
  }

  return (
    <aside
      className={`pane side-${side}${collapsed ? " is-collapsed" : ""}`}
      style={{ ["--pane-w" as string]: `${w}px` }}
      aria-label={label}
    >
      <button
        type="button"
        className="pane-edge"
        aria-expanded={!collapsed}
        aria-label={collapsed ? `Show ${label}` : `Hide ${label}`}
        onClick={() => onCollapsedChange?.(!collapsed)}
      >
        {collapsed ? (side === "start" ? "›" : "‹") : side === "start" ? "‹" : "›"}
      </button>
      {collapsed ? null : (
        <>
          <button
            type="button"
            className="pane-split"
            role="separator"
            aria-orientation="vertical"
            aria-label={`Resize ${label}`}
            aria-valuemin={MIN_W}
            aria-valuemax={MAX_W}
            aria-valuenow={w}
            onPointerDown={onPointerDown}
            onPointerMove={onPointerMove}
            onPointerUp={onPointerUp}
            onKeyDown={onSplitKey}
          />
          {children}
        </>
      )}
    </aside>
  );
}
