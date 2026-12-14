import { useEffect, useState } from "react";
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
  const [visibleId, setVisibleId] = useState<number | null>(null);

  useEffect(() => {
    if (!toast) return;
    const enter = window.requestAnimationFrame(() => setVisibleId(toast.id));
    return () => window.cancelAnimationFrame(enter);
  }, [toast]);

  if (!toast) return null;

  const visible = visibleId === toast.id;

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
