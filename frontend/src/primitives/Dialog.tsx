import {
  useEffect,
  useEffectEvent,
  useLayoutEffect,
  useRef,
  useSyncExternalStore,
  type ReactNode,
  type SyntheticEvent,
} from "react";
import { usePreviewHash } from "../lib/usePreviewHash";
import { useMediaMax } from "../lib/useSwipeNav";
import "./dialog.css";

const SWIPE_CLOSE_PX = 48;
const TAB_SELECTOR = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

function tabbables(dialog: HTMLElement): HTMLElement[] {
  return [...dialog.querySelectorAll<HTMLElement>(TAB_SELECTOR)].filter((el) => el.tabIndex >= 0);
}

function tabTarget(dialog: HTMLElement, shift: boolean): HTMLElement | null {
  const nodes = tabbables(dialog);
  if (nodes.length === 0) return null;
  const active = document.activeElement;
  const index = active instanceof HTMLElement ? nodes.indexOf(active) : -1;
  if (index >= 0) {
    const next = shift ? index - 1 : index + 1;
    if (next >= nodes.length) return nodes[0] ?? null;
    if (next < 0) return nodes[nodes.length - 1] ?? null;
    return nodes[next] ?? null;
  }
  if (!(active instanceof HTMLElement)) return nodes[0] ?? null;
  const following = nodes.find((node) => (active.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0);
  const preceding = [...nodes].reverse().find((node) => (active.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_PRECEDING) !== 0);
  if (shift) return preceding ?? nodes[nodes.length - 1] ?? null;
  return following ?? nodes[0] ?? null;
}

function holdScroll(y: number) {
  let locking = false;
  const apply = () => {
    if (locking || window.scrollY === y) return;
    locking = true;
    window.scrollTo(0, y);
    locking = false;
  };
  apply();
  const onScroll = () => apply();
  window.addEventListener("scroll", onScroll);
  window.setTimeout(() => {
    window.removeEventListener("scroll", onScroll);
    apply();
  }, 120);
}

export type DialogProps = {
  open: boolean;
  onClose: () => void;
  /** Id of the element that names the overlay (`aria-labelledby`). */
  labelledBy: string;
  describedBy?: string;
  /**
   * When set, opening pushes `#preview=<id>` so Back closes the overlay.
   * Pass this or call `usePreviewHash` yourself, not both.
   */
  previewId?: string;
  /** Visible close control. Defaults to "Close". */
  closeLabel?: string;
  className?: string;
  children: ReactNode;
};

function roomFlagOn(): boolean {
  return document.documentElement.getAttribute("data-hw-room") === "1";
}

function subscribeRoomFlag(onStoreChange: () => void): () => void {
  const observer = new MutationObserver(onStoreChange);
  observer.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ["data-hw-room"],
  });
  return () => observer.disconnect();
}

/** Same gate as `useHwRoomFlag`. Kept here so this chunk does not import the defs sprite. */
function useRoomOn(): boolean {
  return useSyncExternalStore(subscribeRoomFlag, roomFlagOn, () => false);
}

/**
 * Room overlay. At ≥ 721 px a native modal dialog; at ≤ 720 px a bottom sheet.
 * PhoneSheet is not this primitive: it is a portaled div, locks body overflow,
 * and does not restore focus or push a preview hash.
 */
export function Dialog({
  open,
  onClose,
  labelledBy,
  describedBy,
  previewId,
  closeLabel = "Close",
  className = "",
  children,
}: DialogProps) {
  const roomOn = useRoomOn();
  const sheet = useMediaMax(720);
  const active = open && roomOn;
  const dialogRef = useRef<HTMLDialogElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);
  const onCloseEvent = useEffectEvent(onClose);

  usePreviewHash(active && previewId ? previewId : null, onClose);

  useLayoutEffect(() => {
    if (!active) return undefined;
    const dialog = dialogRef.current;
    if (!dialog) return undefined;
    const root = document.documentElement;
    const body = document.body;
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const scrollY = window.scrollY;
    const prevBody = {
      position: body.style.position,
      top: body.style.top,
      left: body.style.left,
      right: body.style.right,
      width: body.style.width,
    };
    // overflow:hidden clears the scroll offset. Pin the body so the page does not jump,
    // and put the offset back when the lock lifts.
    root.classList.add("hw-overlay-open");
    body.style.position = "fixed";
    body.style.top = `-${scrollY}px`;
    body.style.left = "0";
    body.style.right = "0";
    body.style.width = "100%";
    if (!dialog.open) dialog.showModal();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.altKey || event.ctrlKey || event.metaKey) return;
      if (event.key === "Escape") {
        event.preventDefault();
        onCloseEvent();
        return;
      }
      if (event.key !== "Tab") return;
      const next = tabTarget(dialog, event.shiftKey);
      if (!next) return;
      event.preventDefault();
      next.focus();
    };
    dialog.addEventListener("keydown", onKeyDown);
    return () => {
      dialog.removeEventListener("keydown", onKeyDown);
      body.style.position = prevBody.position;
      body.style.top = prevBody.top;
      body.style.left = prevBody.left;
      body.style.right = prevBody.right;
      body.style.width = prevBody.width;
      root.classList.remove("hw-overlay-open");
      if (dialog.isConnected && dialog.open) dialog.close();
      holdScroll(scrollY);
      opener?.focus({ preventScroll: true });
    };
  }, [active]);

  useLayoutEffect(() => {
    if (!active) return;
    const dialog = dialogRef.current;
    if (!dialog) return;
    const label = document.getElementById(labelledBy);
    if (label instanceof HTMLElement) {
      if (label.tabIndex < 0) label.tabIndex = -1;
      label.focus({ preventScroll: true });
    } else {
      dialog.focus({ preventScroll: true });
    }
  }, [active, labelledBy]);

  useEffect(() => {
    if (!active || !sheet) return undefined;
    const panel = panelRef.current;
    if (!panel) return undefined;
    let startY: number | null = null;

    const onDown = (event: PointerEvent) => {
      const target = event.target;
      if (!(target instanceof Element)) return;
      if (!target.closest(".hw-overlay__grabber, .hw-overlay__drag")) return;
      startY = event.clientY;
      try {
        panel.setPointerCapture(event.pointerId);
      } catch {
        // Synthetic pointer events in tests have no active pointer to capture.
      }
    };
    const onUp = (event: PointerEvent) => {
      if (startY == null) return;
      const delta = event.clientY - startY;
      startY = null;
      if (delta > SWIPE_CLOSE_PX) onCloseEvent();
    };
    const onCancel = () => {
      startY = null;
    };

    panel.addEventListener("pointerdown", onDown);
    panel.addEventListener("pointerup", onUp);
    panel.addEventListener("pointercancel", onCancel);
    return () => {
      panel.removeEventListener("pointerdown", onDown);
      panel.removeEventListener("pointerup", onUp);
      panel.removeEventListener("pointercancel", onCancel);
    };
  }, [active, sheet]);

  if (!active) return null;

  const onCancel = (event: SyntheticEvent<HTMLDialogElement>) => {
    event.preventDefault();
    onClose();
  };

  const panelClass = className ? `hw-overlay__panel ${className}` : "hw-overlay__panel";

  return (
    <dialog
      ref={dialogRef}
      className={sheet ? "hw-overlay hw-overlay--sheet" : "hw-overlay"}
      data-hw-room-owned=""
      aria-modal="true"
      aria-labelledby={labelledBy}
      aria-describedby={describedBy}
      onCancel={onCancel}
    >
      <div className="hw-overlay__backdrop" onClick={onClose} />
      <div ref={panelRef} className={panelClass}>
        {sheet ? <div className="hw-overlay__grabber" aria-hidden="true" /> : null}
        <button type="button" className="hw-overlay__close" onClick={onClose}>
          {closeLabel}
        </button>
        <div className="hw-overlay__body">{children}</div>
      </div>
    </dialog>
  );
}
