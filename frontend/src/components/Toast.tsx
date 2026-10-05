import { useCallback, useEffect, useState } from "react";
import "./toast.css";

export type ToastTone = "ok" | "err" | "neutral";

export type ToastState = {
  id: number;
  message: string;
  tone: ToastTone;
} | null;

type ToastProps = {
  toast: ToastState;
  onDismiss?: () => void;
};

/** Presentational toast — pair with `useToast` or local state. */
export function Toast({ toast, onDismiss }: ToastProps) {
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    if (!toast) {
      setVisible(false);
      return;
    }
    const enter = window.requestAnimationFrame(() => setVisible(true));
    return () => window.cancelAnimationFrame(enter);
  }, [toast]);

  if (!toast) return null;

  return (
    <div className="hw-toast-host" aria-live="polite" aria-relevant="additions">
      <div
        className={`hw-toast hw-toast--${toast.tone}${visible ? " is-in" : ""}`}
        role="status"
        onClick={onDismiss}
      >
        {toast.message}
      </div>
    </div>
  );
}

type UseToastOptions = {
  /** Prefer the global PHP/JS host when available (same chrome as PHP surfaces). */
  preferGlobal?: boolean;
};

export function useToast(options: UseToastOptions = {}) {
  const [toast, setToast] = useState<ToastState>(null);
  const preferGlobal = options.preferGlobal !== false;

  const showToast = useCallback((message: string, tone: ToastTone = "ok") => {
    if (preferGlobal && typeof window !== "undefined") {
      const globalToast = (window as Window & { hwToast?: (m: string, o?: { tone?: string }) => void })
        .hwToast;
      if (typeof globalToast === "function") {
        globalToast(message, { tone });
        return;
      }
    }
    const id = Date.now();
    setToast({ id, message, tone });
    window.setTimeout(() => {
      setToast((prev) => (prev?.id === id ? null : prev));
    }, tone === "err" ? 4200 : 3200);
  }, [preferGlobal]);

  const dismissToast = useCallback(() => setToast(null), []);

  return {
    toast,
    showToast,
    dismissToast,
    ToastSlot: () => <Toast toast={toast} onDismiss={dismissToast} />,
  };
}
