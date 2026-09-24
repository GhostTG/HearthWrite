import { useEffect, useId, useRef, type ReactNode } from "react";
import { createPortal } from "react-dom";

type PhoneSheetProps = {
  open: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
};

/** Bottom sheet above the tab bar. Swipe down, Escape, or Close dismisses it. */
export function PhoneSheet({ open, title, onClose, children }: PhoneSheetProps) {
  const titleId = useId();
  const panelRef = useRef<HTMLDivElement>(null);
  const startY = useRef(0);

  useEffect(() => {
    if (!open) return undefined;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };
    document.addEventListener("keydown", onKey);
    const prev = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    panelRef.current?.focus();
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = prev;
    };
  }, [open, onClose]);

  if (!open || typeof document === "undefined") return null;

  return createPortal(
    <div className="hw-phone-sheet" role="presentation">
      <button type="button" className="hw-phone-sheet__backdrop" aria-label="Close" onClick={onClose} />
      <div
        className="hw-phone-sheet__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
        ref={panelRef}
        onPointerDown={(event) => {
          if ((event.target as HTMLElement).closest(".hw-phone-sheet__handle, .hw-phone-sheet__title")) {
            startY.current = event.clientY;
          } else {
            startY.current = 0;
          }
        }}
        onPointerUp={(event) => {
          if (startY.current && event.clientY - startY.current > 48) onClose();
          startY.current = 0;
        }}
      >
        <div className="hw-phone-sheet__handle" aria-hidden="true" />
        <div className="hw-phone-sheet__bar">
          <h2 id={titleId} className="hw-phone-sheet__title">
            {title}
          </h2>
          <button type="button" className="hw-phone-sheet__close" onClick={onClose}>
            Close
          </button>
        </div>
        <div className="hw-phone-sheet__body">{children}</div>
      </div>
    </div>,
    document.body,
  );
}
