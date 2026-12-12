import { useEffect, useRef } from "react";

export function ShortcutsSheet({ onClose }: { onClose: () => void }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    ref.current?.querySelector<HTMLElement>("button")?.focus();
    return () => previous?.focus();
  }, []);
  return (
    <div className="hw-sm-shortcuts" onClick={onClose}>
      <div ref={ref} className="pop" role="dialog" aria-label="Shortcuts" onClick={(event) => event.stopPropagation()}>
        <h3>Shortcuts</h3>
        <button type="button" className="hw-sm-btn" onClick={onClose}>Close</button>
      </div>
    </div>
  );
}
