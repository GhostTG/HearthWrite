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

type ActivePointer = {
  x: number;
  y: number;
  pointerType: string;
};

type PinchState = {
  startDist: number;
  startScale: number;
  startOrigin: Origin;
  /** Start midpoint relative to viewport top-left. */
  startMid: Origin;
  bounds: Bounds;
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
 * Pure pinch-zoom math helper: given initial pinch distance, current distance,
 * initial scale/origin, and start/current midpoints relative to viewport,
 * returns the anchor-preserving next scale and clamped origin.
 */
export function computePinchTransform(params: {
  startDist: number;
  currentDist: number;
  startScale: number;
  startOrigin: Origin;
  startMid: Origin;
  currentMid: Origin;
  min: number;
  max: number;
  bounds?: Bounds | null;
}): { scale: number; origin: Origin } {
  const safeStartDist = Math.max(1, params.startDist);
  const rawScale = params.startScale * (Math.max(1, params.currentDist) / safeStartDist);
  const nextScale = Math.min(params.max, Math.max(params.min, Math.round(rawScale * 100) / 100));
  const ratio = nextScale / Math.max(0.01, params.startScale);
  const nextOrigin: Origin = {
    x: params.currentMid.x - (params.startMid.x - params.startOrigin.x) * ratio,
    y: params.currentMid.y - (params.startMid.y - params.startOrigin.y) * ratio,
  };
  return {
    scale: nextScale,
    origin: clampFrameOrigin(nextOrigin, nextScale, params.bounds),
  };
}

function setWorldElementTransform(el: HTMLElement | null | undefined, o: Origin, s: number): void {
  if (el) {
    el.style.setProperty("transform", `translate(${o.x}px, ${o.y}px) scale(${s})`);
  }
}

/**
 * Pan and zoom for the desk canvas and Reader Atlas.
 * Supports mouse drag pan, single-finger touch pan with inertia,
 * two-finger pinch-to-zoom, wheel zoom, and keyboard nudging.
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
  const cachedRectRef = useRef<{ left: number; top: number; width: number; height: number } | null>(null);
  const drag = useRef<{ pointerId: number; x: number; y: number; ox: number; oy: number; pointerType: string } | null>(null);
  const pointersRef = useRef<Map<number, ActivePointer>>(new Map());
  const pinchRef = useRef<PinchState | null>(null);
  const velocityRef = useRef<{ vx: number; vy: number; lastX: number; lastY: number; lastTime: number }>({
    vx: 0,
    vy: 0,
    lastX: 0,
    lastY: 0,
    lastTime: 0,
  });
  const panRafRef = useRef<number>(0);
  const zoomRafRef = useRef<number>(0);
  const inertiaRafRef = useRef<number>(0);

  useEffect(() => {
    scaleRef.current = scale;
  }, [scale]);
  useEffect(() => {
    originRef.current = origin;
  }, [origin]);

  const stopInertia = useCallback(() => {
    if (inertiaRafRef.current) {
      cancelAnimationFrame(inertiaRafRef.current);
      inertiaRafRef.current = 0;
    }
  }, []);

  useEffect(() => () => {
    if (panRafRef.current) cancelAnimationFrame(panRafRef.current);
    if (zoomRafRef.current) cancelAnimationFrame(zoomRafRef.current);
    if (inertiaRafRef.current) cancelAnimationFrame(inertiaRafRef.current);
  }, []);

  const readBounds = useCallback((forceRefresh = false): Bounds | null => {
    if (!forceRefresh && cachedBoundsRef.current) return cachedBoundsRef.current;
    const raw = boundsRef.current?.();
    if (raw && raw.width > 0 && raw.height > 0) {
      const next = { width: raw.width, height: raw.height };
      cachedBoundsRef.current = next;
      if ("left" in raw && "top" in raw && typeof (raw as DOMRect).left === "number") {
        const rect = raw as DOMRect;
        cachedRectRef.current = { left: rect.left, top: rect.top, width: rect.width, height: rect.height };
      }
      return next;
    }
    return cachedBoundsRef.current;
  }, []);

  const invalidateBounds = useCallback(() => {
    cachedBoundsRef.current = null;
    cachedRectRef.current = null;
  }, []);

  const applyTransformDOM = useCallback((o: Origin, s: number) => {
    setWorldElementTransform(worldRefOpt.current?.current, o, s);
  }, []);

  const clampOrigin = useCallback((next: Origin, forScale = scaleRef.current) => {
    return clampFrameOrigin(next, forScale, readBounds(false));
  }, [readBounds]);

  const setOrigin = useCallback((next: Origin | ((value: Origin) => Origin)) => {
    stopInertia();
    const candidate = typeof next === "function" ? next(originRef.current) : next;
    const clamped = clampFrameOrigin(candidate, scaleRef.current, readBounds(false));
    if (clamped.x === originRef.current.x && clamped.y === originRef.current.y) return;
    originRef.current = clamped;
    applyTransformDOM(clamped, scaleRef.current);
    setOriginState(clamped);
  }, [readBounds, applyTransformDOM, stopInertia]);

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

  /** Flush any pending RAF pan and commit final origin/scale to React state once. */
  const commitPan = useCallback(() => {
    if (panRafRef.current) {
      cancelAnimationFrame(panRafRef.current);
      panRafRef.current = 0;
    }
    const finalOrigin = originRef.current;
    const finalScale = scaleRef.current;
    applyTransformDOM(finalOrigin, finalScale);
    setScaleState((prev) => (prev === finalScale ? prev : finalScale));
    setOriginState((prev) =>
      prev.x === finalOrigin.x && prev.y === finalOrigin.y ? prev : finalOrigin,
    );
  }, [applyTransformDOM]);

  const startInertia = useCallback((vx: number, vy: number) => {
    stopInertia();
    let curVx = vx;
    let curVy = vy;
    let lastTs = performance.now();
    const tick = (now: number) => {
      const dt = Math.min(32, Math.max(8, now - lastTs));
      lastTs = now;
      const decay = Math.pow(0.92, dt / 16);
      curVx *= decay;
      curVy *= decay;
      if (Math.hypot(curVx, curVy) < 0.04) {
        inertiaRafRef.current = 0;
        commitPan();
        return;
      }
      const prev = originRef.current;
      const next = clampFrameOrigin(
        { x: prev.x + curVx * dt, y: prev.y + curVy * dt },
        scaleRef.current,
        readBounds(false),
      );
      if (next.x === prev.x && next.y === prev.y) {
        inertiaRafRef.current = 0;
        commitPan();
        return;
      }
      originRef.current = next;
      applyTransformDOM(next, scaleRef.current);
      inertiaRafRef.current = requestAnimationFrame(tick);
    };
    inertiaRafRef.current = requestAnimationFrame(tick);
  }, [stopInertia, commitPan, readBounds, applyTransformDOM]);

  const zoomAt = useCallback((nextScale: number, anchor?: Origin) => {
    stopInertia();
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
  }, [max, min, readBounds, applyTransformDOM, stopInertia]);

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
    stopInertia();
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
  }, [min, applyTransformDOM, stopInertia]);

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

  const beginPinch = useCallback((el: HTMLElement) => {
    const pts = Array.from(pointersRef.current.values());
    if (pts.length < 2) return;
    const rect = el.getBoundingClientRect();
    const bounds = { width: rect.width, height: rect.height };
    cachedBoundsRef.current = bounds;
    cachedRectRef.current = { left: rect.left, top: rect.top, width: rect.width, height: rect.height };
    const [a, b] = pts;
    const dist = Math.max(1, Math.hypot(b.x - a.x, b.y - a.y));
    const mid: Origin = {
      x: (a.x + b.x) * 0.5 - rect.left,
      y: (a.y + b.y) * 0.5 - rect.top,
    };
    drag.current = null;
    stopInertia();
    pinchRef.current = {
      startDist: dist,
      startScale: scaleRef.current,
      startOrigin: { ...originRef.current },
      startMid: mid,
      bounds,
    };
  }, [stopInertia]);

  const onPointerDown = useCallback((event: PointerEvent<HTMLElement>) => {
    if (event.pointerType === "mouse" && event.button !== 0) return;
    stopInertia();
    readBounds(true);
    const rect = event.currentTarget.getBoundingClientRect();
    cachedRectRef.current = { left: rect.left, top: rect.top, width: rect.width, height: rect.height };
    cachedBoundsRef.current = { width: rect.width, height: rect.height };

    pointersRef.current.set(event.pointerId, {
      x: event.clientX,
      y: event.clientY,
      pointerType: event.pointerType,
    });
    try {
      event.currentTarget.setPointerCapture(event.pointerId);
    } catch {
      // Synthetic pointer events in tests may not support pointer capture
    }

    if (pointersRef.current.size >= 2) {
      beginPinch(event.currentTarget);
      return;
    }

    const current = originRef.current;
    drag.current = {
      pointerId: event.pointerId,
      x: event.clientX,
      y: event.clientY,
      ox: current.x,
      oy: current.y,
      pointerType: event.pointerType,
    };
    velocityRef.current = {
      vx: 0,
      vy: 0,
      lastX: event.clientX,
      lastY: event.clientY,
      lastTime: performance.now(),
    };
  }, [readBounds, stopInertia, beginPinch]);

  const onPointerMove = useCallback((event: PointerEvent<HTMLElement>) => {
    if (pointersRef.current.has(event.pointerId)) {
      pointersRef.current.set(event.pointerId, {
        x: event.clientX,
        y: event.clientY,
        pointerType: event.pointerType,
      });
    }

    // Two-finger pinch-to-zoom + simultaneous midpoint pan
    if (pinchRef.current && pointersRef.current.size >= 2) {
      const pts = Array.from(pointersRef.current.values());
      const [a, b] = pts;
      const pinch = pinchRef.current;
      const rect = cachedRectRef.current ?? event.currentTarget.getBoundingClientRect();
      const curDist = Math.max(1, Math.hypot(b.x - a.x, b.y - a.y));
      const curMid: Origin = {
        x: (a.x + b.x) * 0.5 - rect.left,
        y: (a.y + b.y) * 0.5 - rect.top,
      };
      const { scale: nextScale, origin: nextOrigin } = computePinchTransform({
        startDist: pinch.startDist,
        currentDist: curDist,
        startScale: pinch.startScale,
        startOrigin: pinch.startOrigin,
        startMid: pinch.startMid,
        currentMid: curMid,
        min,
        max,
        bounds: pinch.bounds,
      });
      scaleRef.current = nextScale;
      originRef.current = nextOrigin;
      if (!panRafRef.current) {
        panRafRef.current = requestAnimationFrame(() => {
          panRafRef.current = 0;
          if (worldRefOpt.current?.current) {
            applyTransformDOM(originRef.current, scaleRef.current);
          } else {
            setScaleState(scaleRef.current);
            setOriginState(originRef.current);
          }
        });
      }
      return;
    }

    const current = drag.current;
    if (!current || current.pointerId !== event.pointerId) return;

    const now = performance.now();
    const v = velocityRef.current;
    const dt = now - v.lastTime;
    if (dt > 0) {
      const instVx = (event.clientX - v.lastX) / dt;
      const instVy = (event.clientY - v.lastY) / dt;
      v.vx = v.vx * 0.45 + instVx * 0.55;
      v.vy = v.vy * 0.45 + instVy * 0.55;
      v.lastX = event.clientX;
      v.lastY = event.clientY;
      v.lastTime = now;
    }

    panTo({
      x: current.ox + event.clientX - current.x,
      y: current.oy + event.clientY - current.y,
    });
  }, [panTo, min, max, applyTransformDOM]);

  const onPointerUp = useCallback((event?: PointerEvent<HTMLElement>) => {
    if (event) {
      pointersRef.current.delete(event.pointerId);
    } else {
      pointersRef.current.clear();
    }

    // Exiting a 2-finger pinch
    if (pinchRef.current) {
      if (pointersRef.current.size < 2) {
        pinchRef.current = null;
        commitPan();
        // Smoothly hand off remaining single finger to pan without a jump
        if (pointersRef.current.size === 1) {
          const entry = pointersRef.current.entries().next().value as [number, ActivePointer] | undefined;
          if (entry) {
            const [remId, remPt] = entry;
            drag.current = {
              pointerId: remId,
              x: remPt.x,
              y: remPt.y,
              ox: originRef.current.x,
              oy: originRef.current.y,
              pointerType: remPt.pointerType,
            };
            velocityRef.current = {
              vx: 0,
              vy: 0,
              lastX: remPt.x,
              lastY: remPt.y,
              lastTime: performance.now(),
            };
          }
        }
      }
      return;
    }

    const current = drag.current;
    if (!current) return;
    if (event && current.pointerId !== event.pointerId) return;
    drag.current = null;

    // Gentle touch inertia on quick flick when zoomed in
    const v = velocityRef.current;
    const isFreshFlick = performance.now() - v.lastTime < 90;
    if (
      current.pointerType === "touch" &&
      scaleRef.current > 1 &&
      isFreshFlick &&
      Math.hypot(v.vx, v.vy) > 0.18
    ) {
      startInertia(v.vx, v.vy);
      return;
    }
    commitPan();
  }, [commitPan, startInertia]);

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
    onPointerCancel: onPointerUp,
    onKeyDown,
  };
}
