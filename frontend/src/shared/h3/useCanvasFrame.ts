import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from "react";

type Origin = { x: number; y: number };

type FrameOptions = { min?: number; max?: number; step?: number };

/**
 * Pan and zoom for the desk canvas. The timeline uses the same scale
 * and a one-axis origin; the map uses both axes.
 */
export function useCanvasFrame(options: FrameOptions = {}) {
  const min = options.min ?? 0.5;
  const max = options.max ?? 2.5;
  const step = options.step ?? 0.1;
  const [scale, setScaleState] = useState(1);
  const [origin, setOriginState] = useState<Origin>({ x: 0, y: 0 });
  const originRef = useRef(origin);
  const drag = useRef<{ x: number; y: number; ox: number; oy: number } | null>(null);
  useEffect(() => {
    originRef.current = origin;
  }, [origin]);

  const setScale = useCallback((next: number | ((value: number) => number)) => {
    setScaleState((current) => {
      const value = typeof next === "function" ? next(current) : next;
      const rounded = Math.round(value * 100) / 100;
      return Math.min(max, Math.max(min, rounded));
    });
  }, [max, min]);

  const setOrigin = useCallback((next: Origin | ((value: Origin) => Origin)) => {
    setOriginState(next);
  }, []);

  const zoomBy = useCallback((direction: -1 | 1) => {
    setScaleState((current) => {
      const value = Math.round((current + direction * step) * 100) / 100;
      return Math.min(max, Math.max(min, value));
    });
  }, [max, min, step]);

  const fit = useCallback(() => {
    setScaleState(1);
    setOriginState({ x: 0, y: 0 });
  }, []);

  const nudge = useCallback((dx: number, dy: number) => {
    setOriginState((current) => ({ x: current.x + dx, y: current.y + dy }));
  }, []);

  const onPointerDown = useCallback((event: PointerEvent<HTMLElement>) => {
    if (event.button !== 0) return;
    const current = originRef.current;
    drag.current = { x: event.clientX, y: event.clientY, ox: current.x, oy: current.y };
    event.currentTarget.setPointerCapture(event.pointerId);
  }, []);

  const onPointerMove = useCallback((event: PointerEvent<HTMLElement>) => {
    const current = drag.current;
    if (!current) return;
    setOriginState({
      x: current.ox + event.clientX - current.x,
      y: current.oy + event.clientY - current.y,
    });
  }, []);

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
    setScale,
    setOrigin,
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
