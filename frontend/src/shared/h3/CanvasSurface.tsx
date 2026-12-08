import { useRef, useState, type PointerEvent, type ReactNode } from "react";

export function CanvasSurface({
  label,
  toolbar,
  children,
  footer,
}: {
  label: string;
  toolbar?: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
}) {
  const [scale, setScale] = useState(1);
  const [origin, setOrigin] = useState({ x: 0, y: 0 });
  const drag = useRef<{ x: number; y: number; ox: number; oy: number } | null>(null);

  function nudge(dx: number, dy: number) {
    setOrigin((current) => ({ x: current.x + dx, y: current.y + dy }));
  }

  function onPointerDown(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    drag.current = { x: event.clientX, y: event.clientY, ox: origin.x, oy: origin.y };
    event.currentTarget.setPointerCapture(event.pointerId);
  }

  function onPointerMove(event: PointerEvent<HTMLDivElement>) {
    if (!drag.current) return;
    setOrigin({
      x: drag.current.ox + event.clientX - drag.current.x,
      y: drag.current.oy + event.clientY - drag.current.y,
    });
  }

  function onPointerUp() {
    drag.current = null;
  }

  return (
    <section className="canvas" aria-label={label}>
      <div className="canvas-bar">
        {toolbar}
        <span className="sp" />
        <button
          type="button"
          className="btn sm"
          onClick={() => {
            setScale(1);
            setOrigin({ x: 0, y: 0 });
          }}
        >
          Fit
        </button>
        <button type="button" className="ico" aria-label="Zoom out" onClick={() => setScale((current) => Math.max(0.5, Math.round((current - 0.1) * 10) / 10))}>
          −
        </button>
        <button type="button" className="ico" aria-label="Zoom in" onClick={() => setScale((current) => Math.min(2.5, Math.round((current + 0.1) * 10) / 10))}>
          +
        </button>
      </div>
      <div
        className="canvas-view"
        tabIndex={0}
        aria-label={`${label} surface`}
        onPointerDown={onPointerDown}
        onPointerMove={onPointerMove}
        onPointerUp={onPointerUp}
        onKeyDown={(event) => {
          const step = event.shiftKey ? 24 : 12;
          if (event.key === "ArrowLeft") {
            event.preventDefault();
            nudge(-step, 0);
          } else if (event.key === "ArrowRight") {
            event.preventDefault();
            nudge(step, 0);
          } else if (event.key === "ArrowUp") {
            event.preventDefault();
            nudge(0, -step);
          } else if (event.key === "ArrowDown") {
            event.preventDefault();
            nudge(0, step);
          }
        }}
      >
        <div className="canvas-world" style={{ transform: `translate(${origin.x}px, ${origin.y}px) scale(${scale})` }}>
          {children}
        </div>
      </div>
      {footer}
    </section>
  );
}

export function TimelineStrip({ ticks }: { ticks: { at: number; label: string }[] }) {
  return (
    <div className="tl-strip" aria-hidden="true">
      <div className="tl-axis">
        <i className="tl-base" />
        {ticks.map((tick) => (
          <span key={tick.label} style={{ left: `${tick.at}%` }}>
            {tick.label}
          </span>
        ))}
      </div>
    </div>
  );
}
