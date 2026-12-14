import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from "react";

export type Origin = { x: number; y: number };
export type Bounds = { width: number; height: number };

type FrameOptions = {
  min?: number;
  max?: number;
  step?: number;
  bounds?: () => Bounds | null | undefined;
};

/**
 * Keep the scaled canvas filling the viewport so zooming out or panning
 * never exposes empty void around the map.
 */
export function clampFrameOrigin(origin: Origin, scale: number, bounds?: Bounds | null): Origin {
  if (!bounds || bounds.width <= 0 || bounds.height <= 0) return origin;
  if (scale <= 1) return { x: 0, y: 0 };
  const minX = Math.min(0, bounds.width * (1 - scale));
  const minY = Math.min(0, bounds.height * (1 - scale));
  return {
    x: Math.round(Math.min(0, Math.max(minX, origin.x)) * 100) / 100,
    y: Math.round(Math.min(0, Math.max(minY, origin.y)) * 100) / 100,
  };
}

/**
 * Pan and zoom for the desk canvas. The timeline uses the same scale
 * and a one-axis origin; the map uses both axes.
 */
export function useCanvasFrame(options: FrameOptions = {}) {
  const min = options.min ?? 0.5;
  const max = options.max ?? 2.5;
  const step = options.step ?? 0.1;
  const boundsRef = useRef(options.bounds);
  useEffect(() => {
    boundsRef.current = options.bounds;
  }, [options.bounds]);

  const [scale, setScaleState] = useState(Math.max(1, min));
  const [origin, setOriginState] = useState<Origin>({ x: 0, y: 0 });
  const scaleRef = useRef(scale);
  const originRef = useRef(origin);
  const drag = useRef<{ x: number; y: number; ox: number; oy: number } | null>(null);
  useEffect(() => {
    scaleRef.current = scale;
  }, [scale]);
  useEffect(() => {
    originRef.current = origin;
  }, [origin]);

  const clampOrigin = useCallback((next: Origin, forScale = scaleRef.current) => {
    return clampFrameOrigin(next, forScale, boundsRef.current?.());
  }, []);

  const setOrigin = useCallback((next: Origin | ((value: Origin) => Origin)) => {
    setOriginState((current) => {
      const candidate = typeof next === "function" ? next(current) : next;
      return clampFrameOrigin(candidate, scaleRef.current, boundsRef.current?.());
    });
  }, []);

  const zoomAt = useCallback((nextScale: number, anchor?: Origin) => {
    const clamped = Math.min(max, Math.max(min, Math.round(nextScale * 100) / 100));
    const prevScale = scaleRef.current;
    if (clamped === prevScale) return;
    const bounds = boundsRef.current?.();
    const pivot = anchor ?? (bounds ? { x: bounds.width / 2, y: bounds.height / 2 } : null);
    const prevOrigin = originRef.current;
    let nextOrigin = prevOrigin;
    if (pivot) {
      const ratio = clamped / prevScale;
      nextOrigin = {
        x: pivot.x - (pivot.x - prevOrigin.x) * ratio,
        y: pivot.y - (pivot.y - prevOrigin.y) * ratio,
      };
    }
    scaleRef.current = clamped;
    const bounded = clampFrameOrigin(nextOrigin, clamped, bounds);
    originRef.current = bounded;
    setScaleState(clamped);
    setOriginState(bounded);
  }, [max, min]);

  const setScale = useCallback((next: number | ((value: number) => number)) => {
    const value = typeof next === "function" ? next(scaleRef.current) : next;
    zoomAt(value);
  }, [zoomAt]);

  const zoomBy = useCallback((direction: -1 | 1, anchor?: Origin) => {
    zoomAt(scaleRef.current + direction * step, anchor);
  }, [step, zoomAt]);

  const fit = useCallback(() => {
    const base = Math.max(1, min);
    scaleRef.current = base;
    originRef.current = { x: 0, y: 0 };
    setScaleState(base);
    setOriginState({ x: 0, y: 0 });
  }, [min]);

  const reclamp = useCallback(() => {
    setOriginState((current) => clampFrameOrigin(current, scaleRef.current, boundsRef.current?.()));
  }, []);

  const nudge = useCallback((dx: number, dy: number) => {
    setOrigin((current) => ({ x: current.x + dx, y: current.y + dy }));
  }, [setOrigin]);

  const onPointerDown = useCallback((event: PointerEvent<HTMLElement>) => {
    if (event.button !== 0) return;
    const current = originRef.current;
    drag.current = { x: event.clientX, y: event.clientY, ox: current.x, oy: current.y };
    event.currentTarget.setPointerCapture(event.pointerId);
  }, []);

  const onPointerMove = useCallback((event: PointerEvent<HTMLElement>) => {
    const current = drag.current;
    if (!current) return;
    setOrigin({
      x: current.ox + event.clientX - current.x,
      y: current.oy + event.clientY - current.y,
    });
  }, [setOrigin]);

  const onPointerUp = useCallback(() => {
    drag.current = null;
  }, []);

  const onKeyDown = useCallback((event: KeyboardEvent<HTMLElement>) => {
    const amount = event.shiftKey ? 24 : 12;
    if (event.key === "ArrowLeft") {
      event.preventDefault();
      nudge(-amount, 0);
    } else if (event.key === "ArrowRight") {
      event.preventDefault();
      nudge(amount, 0);
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      nudge(0, -amount);
    } else if (event.key === "ArrowDown") {
      event.preventDefault();
      nudge(0, amount);
    }
  }, [nudge]);

  return {
    scale,
    origin,
    min,
    max,
    canZoomIn: scale < max,
    canZoomOut: scale > min,
    setScale,
    setOrigin,
    clampOrigin,
    reclamp,
    zoomAt,
    zoomBy,
    zoomIn: () => zoomBy(1),
    zoomOut: () => zoomBy(-1),
    fit,
    nudge,
    onPointerDown,
    onPointerMove,
    onPointerUp,
    onKeyDown,
  };
}
