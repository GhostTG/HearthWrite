import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type RefObject } from "react";

export type Origin = { x: number; y: number };
export type Bounds = { width: number; height: number };

type FrameOptions = {
  min?: number;
  max?: number;
  step?: number;
  bounds?: () => Bounds | null | undefined;
  /** Optional world container ref for imperative RAF-driven DOM transforms during active pan/zoom. */
  worldRef?: RefObject<HTMLElement | null>;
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
  const worldRefOpt = useRef(options.worldRef);
  useEffect(() => {
    boundsRef.current = options.bounds;
  }, [options.bounds]);
  useEffect(() => {
    worldRefOpt.current = options.worldRef;
  }, [options.worldRef]);

  const [scale, setScaleState] = useState(Math.max(1, min));
  const [origin, setOriginState] = useState<Origin>({ x: 0, y: 0 });
  const scaleRef = useRef(scale);
  const originRef = useRef(origin);
  const cachedBoundsRef = useRef<Bounds | null>(null);
  const drag = useRef<{ x: number; y: number; ox: number; oy: number } | null>(null);
  const panRafRef = useRef<number>(0);
  const zoomRafRef = useRef<number>(0);

  useEffect(() => {
    scaleRef.current = scale;
  }, [scale]);
  useEffect(() => {
    originRef.current = origin;
  }, [origin]);

  useEffect(() => () => {
    if (panRafRef.current) cancelAnimationFrame(panRafRef.current);
    if (zoomRafRef.current) cancelAnimationFrame(zoomRafRef.current);
  }, []);

  const readBounds = useCallback((forceRefresh = false): Bounds | null => {
    if (!forceRefresh && cachedBoundsRef.current) return cachedBoundsRef.current;
    const raw = boundsRef.current?.();
    if (raw && raw.width > 0 && raw.height > 0) {
      const next = { width: raw.width, height: raw.height };
      cachedBoundsRef.current = next;
      return next;
    }
    return cachedBoundsRef.current;
  }, []);

  const invalidateBounds = useCallback(() => {
    cachedBoundsRef.current = null;
  }, []);

  const applyTransformDOM = useCallback((o: Origin, s: number) => {
    const el = worldRefOpt.current?.current;
    if (el) {
      el.style.transform = `translate(${o.x}px, ${o.y}px) scale(${s})`;
    }
  }, []);

  const clampOrigin = useCallback((next: Origin, forScale = scaleRef.current) => {
    return clampFrameOrigin(next, forScale, readBounds(false));
  }, [readBounds]);

  const setOrigin = useCallback((next: Origin | ((value: Origin) => Origin)) => {
    const candidate = typeof next === "function" ? next(originRef.current) : next;
    const clamped = clampFrameOrigin(candidate, scaleRef.current, readBounds(false));
    if (clamped.x === originRef.current.x && clamped.y === originRef.current.y) return;
    originRef.current = clamped;
    applyTransformDOM(clamped, scaleRef.current);
    setOriginState(clamped);
  }, [readBounds, applyTransformDOM]);

  /**
   * High-frequency pan update for active pointer drags.
   * Updates the DOM transform imperatively inside RAF (when worldRef is supplied)
   * without triggering React tree re-renders every pointermove; call commitPan() on pointerup.
   */
  const panTo = useCallback((next: Origin) => {
    const clamped = clampFrameOrigin(next, scaleRef.current, readBounds(false));
    if (clamped.x === originRef.current.x && clamped.y === originRef.current.y) return;
    originRef.current = clamped;
    if (panRafRef.current) return;
    panRafRef.current = requestAnimationFrame(() => {
      panRafRef.current = 0;
      if (worldRefOpt.current?.current) {
        applyTransformDOM(originRef.current, scaleRef.current);
      } else {
        setOriginState(originRef.current);
      }
    });
  }, [readBounds, applyTransformDOM]);

  const panBy = useCallback((dx: number, dy: number) => {
    panTo({ x: originRef.current.x + dx, y: originRef.current.y + dy });
  }, [panTo]);

  /** Flush any pending RAF pan and commit final origin to React state once. */
  const commitPan = useCallback(() => {
    if (panRafRef.current) {
      cancelAnimationFrame(panRafRef.current);
      panRafRef.current = 0;
    }
    const finalOrigin = originRef.current;
    applyTransformDOM(finalOrigin, scaleRef.current);
    setOriginState((prev) =>
      prev.x === finalOrigin.x && prev.y === finalOrigin.y ? prev : finalOrigin,
    );
  }, [applyTransformDOM]);

  const zoomAt = useCallback((nextScale: number, anchor?: Origin) => {
    const clamped = Math.min(max, Math.max(min, Math.round(nextScale * 100) / 100));
    const prevScale = scaleRef.current;
    if (clamped === prevScale) return;
    const bounds = readBounds(false);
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
    applyTransformDOM(bounded, clamped);
    if (!zoomRafRef.current) {
      zoomRafRef.current = requestAnimationFrame(() => {
        zoomRafRef.current = 0;
        setScaleState(scaleRef.current);
        setOriginState(originRef.current);
      });
    }
  }, [max, min, readBounds, applyTransformDOM]);

  const setScale = useCallback((next: number | ((value: number) => number)) => {
    const value = typeof next === "function" ? next(scaleRef.current) : next;
    zoomAt(value);
  }, [zoomAt]);

  const zoomBy = useCallback((direction: -1 | 1, anchor?: Origin) => {
    zoomAt(scaleRef.current + direction * step, anchor);
  }, [step, zoomAt]);

  const zoomIn = useCallback(() => zoomBy(1), [zoomBy]);
  const zoomOut = useCallback(() => zoomBy(-1), [zoomBy]);

  const fit = useCallback(() => {
    if (panRafRef.current) {
      cancelAnimationFrame(panRafRef.current);
      panRafRef.current = 0;
    }
    if (zoomRafRef.current) {
      cancelAnimationFrame(zoomRafRef.current);
      zoomRafRef.current = 0;
    }
    const base = Math.max(1, min);
    scaleRef.current = base;
    originRef.current = { x: 0, y: 0 };
    applyTransformDOM({ x: 0, y: 0 }, base);
    setScaleState(base);
    setOriginState({ x: 0, y: 0 });
  }, [min, applyTransformDOM]);

  const reclamp = useCallback(() => {
    const bounds = readBounds(true);
    const clamped = clampFrameOrigin(originRef.current, scaleRef.current, bounds);
    if (clamped.x !== originRef.current.x || clamped.y !== originRef.current.y) {
      originRef.current = clamped;
      applyTransformDOM(clamped, scaleRef.current);
      setOriginState(clamped);
    }
  }, [readBounds, applyTransformDOM]);

  const nudge = useCallback((dx: number, dy: number) => {
    setOrigin((current) => ({ x: current.x + dx, y: current.y + dy }));
  }, [setOrigin]);

  const onPointerDown = useCallback((event: PointerEvent<HTMLElement>) => {
    if (event.button !== 0) return;
    readBounds(true);
    const current = originRef.current;
    drag.current = { x: event.clientX, y: event.clientY, ox: current.x, oy: current.y };
    event.currentTarget.setPointerCapture(event.pointerId);
  }, [readBounds]);

  const onPointerMove = useCallback((event: PointerEvent<HTMLElement>) => {
    const current = drag.current;
    if (!current) return;
    panTo({
      x: current.ox + event.clientX - current.x,
      y: current.oy + event.clientY - current.y,
    });
  }, [panTo]);

  const onPointerUp = useCallback(() => {
    if (!drag.current) return;
    drag.current = null;
    commitPan();
  }, [commitPan]);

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

  const getOrigin = useCallback(() => originRef.current, []);
  const getScale = useCallback(() => scaleRef.current, []);

  return {
    scale,
    origin,
    min,
    max,
    canZoomIn: scale < max,
    canZoomOut: scale > min,
    setScale,
    setOrigin,
    panTo,
    panBy,
    commitPan,
    getOrigin,
    getScale,
    clampOrigin,
    reclamp,
    invalidateBounds,
    zoomAt,
    zoomBy,
    zoomIn,
    zoomOut,
    fit,
    nudge,
    onPointerDown,
    onPointerMove,
    onPointerUp,
    onKeyDown,
  };
}
