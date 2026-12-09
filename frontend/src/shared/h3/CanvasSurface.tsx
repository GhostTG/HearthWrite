import type { ReactNode } from "react";
import { useCanvasFrame } from "./useCanvasFrame";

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
  const frame = useCanvasFrame();

  return (
    <section className="canvas" aria-label={label}>
      <div className="canvas-bar">
        {toolbar}
        <span className="sp" />
        <button type="button" className="btn sm" onClick={frame.fit}>
          Fit
        </button>
        <button type="button" className="ico" aria-label="Zoom out" onClick={frame.zoomOut}>
          −
        </button>
        <button type="button" className="ico" aria-label="Zoom in" onClick={frame.zoomIn}>
          +
        </button>
      </div>
      <div
        className="canvas-view"
        tabIndex={0}
        aria-label={`${label} surface`}
        onPointerDown={frame.onPointerDown}
        onPointerMove={frame.onPointerMove}
        onPointerUp={frame.onPointerUp}
        onKeyDown={frame.onKeyDown}
      >
        <div className="canvas-world" style={{ transform: `translate(${frame.origin.x}px, ${frame.origin.y}px) scale(${frame.scale})` }}>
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
