import { useEffect } from "react";

/** Held frame of the full-screen desk, placed from the Open in editor button. */
export function DeskZoom({ url }: { url: string }) {
  useEffect(() => {
    const giveUp = window.setTimeout(() => window.location.assign(url), 5000);
    return () => window.clearTimeout(giveUp);
  }, [url]);

  useEffect(() => {
    const btn = document.querySelector<HTMLElement>("[data-open-editor]");
    const panel = document.querySelector<HTMLElement>(".hw-sm-zoom-panel");
    if (!btn || !panel) return;
    const rect = btn.getBoundingClientRect();
    if (window.innerWidth < 768) {
      panel.style.transform = "none";
      panel.style.width = `${Math.round(window.innerWidth - 56)}px`;
      panel.style.height = `${Math.max(280, Math.round(window.innerHeight - rect.bottom - 98))}px`;
      panel.style.left = "28px";
      panel.style.top = `${Math.ceil(rect.bottom + 6)}px`;
      return;
    }
    const margin = 36;
    let top = Math.ceil(rect.bottom + 8);
    document.querySelectorAll(".hw-sm-home-synopsis, .hw-sm-home-stats, .hw-sm-home-identity h2, .hw-sm-home-by, .hw-sm-home-pills").forEach((node) => {
      const box = node.getBoundingClientRect();
      if (box.bottom > top - 1 && box.top < top + 40) top = Math.ceil(box.bottom + 8);
    });
    const viewW = window.innerWidth;
    const viewH = window.innerHeight;
    let right = Math.min(Math.round(rect.right) + 8, viewW - margin);
    const under = Math.round(rect.left + rect.width * 0.55);
    if (right < under) right = under;
    let scale = Math.min(0.56, (viewH - margin - top) / viewH, (right - margin) / viewW);
    if (right - viewW * scale < margin) scale = (right - margin) / viewW;
    panel.style.width = `${viewW}px`;
    panel.style.height = `${viewH}px`;
    panel.style.transformOrigin = "100% 0";
    panel.style.transform = `scale(${scale})`;
    panel.style.left = `${right - viewW}px`;
    panel.style.top = `${top}px`;
  }, []);

  return (
    <div className="hw-sm-zoom">
      <div className="hw-sm-zoom-scrim" />
      <iframe
        className="hw-sm-zoom-panel"
        title="Write desk"
        src={url}
        onLoad={(event) => {
          event.currentTarget.dataset.ready = "1";
          window.setTimeout(() => window.location.assign(url), 2200);
        }}
      />
    </div>
  );
}
