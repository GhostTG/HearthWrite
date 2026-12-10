import { useEffect, useRef } from "react";

const SHORTCUTS: { key: string; does: string }[] = [
  { key: "Command K or Ctrl K", does: "Search" },
  { key: "Command S or Ctrl S", does: "Save the chapter" },
  { key: "Command backslash or Ctrl backslash", does: "Show or hide the rail" },
  { key: "Command period or Ctrl period", does: "Show or hide the inspector" },
  { key: "Alt 1", does: "Home" },
  { key: "Alt 2", does: "Write" },
  { key: "Alt 3", does: "Outline" },
  { key: "Alt 4", does: "Timeline" },
  { key: "Alt 5", does: "Map" },
  { key: "Alt 6", does: "Pieces" },
  { key: "Escape", does: "Close the top layer" },
  { key: "Alt up or Alt down", does: "Move a chapter in the manuscript" },
  { key: "Question mark", does: "Shortcuts" },
];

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
        <dl>
          {SHORTCUTS.map((row) => (
            <div key={row.key}>
              <dt>{row.key}</dt>
              <dd>{row.does}</dd>
            </div>
          ))}
        </dl>
        <button type="button" className="hw-sm-btn" onClick={onClose}>Close</button>
      </div>
    </div>
  );
}
