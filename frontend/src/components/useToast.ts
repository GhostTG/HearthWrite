import { createElement, useCallback, useState } from "react";
import { Toast, type ToastState, type ToastTone } from "./Toast";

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
    ToastSlot: () => createElement(Toast, { toast, onDismiss: dismissToast }),
  };
}
