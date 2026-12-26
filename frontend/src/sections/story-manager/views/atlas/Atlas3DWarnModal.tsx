import { createPortal } from "react-dom";

export function Atlas3DWarnModal({
  open,
  onStay2D,
  onContinue3D,
}: {
  open: boolean;
  onStay2D: () => void;
  onContinue3D: () => void;
}) {
  if (!open || typeof document === "undefined") return null;
  return createPortal(
    <div className="atlas-3d-warn-backdrop" role="dialog" aria-modal="true" aria-labelledby="atlas-3d-warn-title" onClick={(event) => { if (event.target === event.currentTarget) onStay2D(); }}>
      <div className="atlas-3d-warn-modal">
        <div className="atlas-3d-warn-head">
          <h3 id="atlas-3d-warn-title">Experimental 3D View</h3>
          <button type="button" className="atlas-3d-warn-close" aria-label="Dismiss warning" onClick={onStay2D}>×</button>
        </div>
        <p className="atlas-3d-warn-copy">3D view is currently experimental and has not yet been optimized for maps other than World and Solar System maps. Layouts, lighting, and performance may vary.</p>
        <div className="atlas-3d-warn-actions">
          <button type="button" className="atlas-3d-warn-btn" onClick={onStay2D}>Stay in 2D</button>
          <button type="button" className="atlas-3d-warn-btn is-primary" onClick={onContinue3D}>Continue to 3D</button>
        </div>
      </div>
    </div>,
    document.body,
  );
}
