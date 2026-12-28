import { useCallback, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";

export function InsightTip({
  label,
  text,
}: {
  label: string;
  text: string;
}) {
  const [open, setOpen] = useState(false);
  const [portalHost, setPortalHost] = useState<Element | null>(null);
  const [pos, setPos] = useState<{ top: number; left: number; place: "above" | "below" }>({
    top: 0,
    left: 0,
    place: "above",
  });
  const btnRef = useRef<HTMLSpanElement | null>(null);

  const updatePos = useCallback(() => {
    const el = btnRef.current;
    if (el) setPortalHost(el.closest(".hw-sm-desk") ?? document.body);
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const tipWidth = 232;
    const margin = 12;
    const vw = window.innerWidth;
    const centeredLeft = rect.left + rect.width / 2 - tipWidth / 2;
    const left = Math.max(margin, Math.min(vw - tipWidth - margin, centeredLeft));
    const place: "above" | "below" = rect.top > 210 ? "above" : "below";
    const top = place === "above" ? rect.top - 8 : rect.bottom + 8;
    setPos({ top, left, place });
  }, []);

  const show = useCallback(() => {
    updatePos();
    setOpen(true);
  }, [updatePos]);

  const hide = useCallback(() => {
    setOpen(false);
  }, []);

  useEffect(() => {
    if (!open) return;
    const onScrollOrResize = () => updatePos();
    window.addEventListener("scroll", onScrollOrResize, true);
    window.addEventListener("resize", onScrollOrResize);
    return () => {
      window.removeEventListener("scroll", onScrollOrResize, true);
      window.removeEventListener("resize", onScrollOrResize);
    };
  }, [open, updatePos]);

  return (
    <span
      ref={btnRef}
      className="hw-sm-ins-tip"
      role="button"
      tabIndex={0}
      aria-label={`About ${label}`}
      onMouseEnter={show}
      onMouseLeave={hide}
      onFocus={show}
      onBlur={hide}
      onClick={(event) => {
        event.stopPropagation();
        if (open) hide();
        else show();
      }}
      onKeyDown={(event) => {
        if (event.key === "Escape") {
          hide();
        } else if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          event.stopPropagation();
          if (open) hide();
          else show();
        }
      }}
    >
      ?
      {open && typeof document !== "undefined"
        ? createPortal(
            <span
              className={`hw-sm-ins-tip-pop is-${pos.place}`}
              role="tooltip"
              style={{ top: `${pos.top}px`, left: `${pos.left}px` }}
            >
              <strong>{label}</strong>
              <span>{text}</span>
            </span>,
            portalHost ?? document.body,
          )
        : null}
    </span>
  );
}

