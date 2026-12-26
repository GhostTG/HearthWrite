import type { RefObject } from "react";
import type { EntityRow } from "../../types";
import type { AtlasBase } from "./presets";

export interface AtlasSurfaceBarProps {
  mapId: number;
  maps: EntityRow[];
  breadcrumb: EntityRow[];
  preset: AtlasBase;
  busy: boolean;
  viewMode: "2d" | "2.5d" | "3d" | "street";
  canEditMap: boolean;
  sculptMode: boolean;
  studio: boolean;
  fileRef: RefObject<HTMLInputElement | null>;
  onOpenMap: (id: number) => void;
  onNewSeed: () => void;
  onSwitchViewMode: (mode: "2d" | "3d") => void;
  onToggleSculpt: () => void;
  onToggleStudio: () => void;
  onNewMap: () => void;
  onUploadFile: (file: File) => void;
}

export function AtlasSurfaceBar({
  mapId, maps, breadcrumb, preset, busy, viewMode, canEditMap, sculptMode, studio, fileRef,
  onOpenMap, onNewSeed, onSwitchViewMode, onToggleSculpt, onToggleStudio, onNewMap, onUploadFile,
}: AtlasSurfaceBarProps) {
  return (
    <div className="canvas-bar atlas-bar">
      <select aria-label="Map" value={mapId} onChange={(event) => onOpenMap(Number(event.target.value))}>
        {maps.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
      </select>
      {breadcrumb.length > 1 ? <nav aria-label="Map breadcrumb" className="atlas-crumbs">
        {breadcrumb.map((row, i) => i === breadcrumb.length - 1 ? <span key={row.id} aria-current="page">{row.name}</span>
          : <button type="button" key={row.id} className="btn sm" onClick={() => onOpenMap(row.id)}>{row.name} ›</button>)}
      </nav> : null}
      {preset !== "image" && preset !== "sketch" ? (
        <button type="button" className="btn sm" disabled={busy} onClick={onNewSeed}>New seed</button>
      ) : null}
      <div className="seg atlas-view-switch" role="group" aria-label="Map perspective">
        {([["2d", "2D"], ["3d", "3D"]] as const).map(([mode, modeLabel]) => (
          <button key={mode} type="button" className={viewMode === mode ? "on" : undefined} aria-pressed={viewMode === mode} onClick={() => onSwitchViewMode(mode)}>{modeLabel}</button>
        ))}
      </div>
      <div className="seg atlas-modes" role="group" aria-label="Atlas modes">
        {canEditMap ? (
          <button type="button" className={sculptMode ? "on" : undefined} aria-pressed={sculptMode} disabled={busy} onClick={onToggleSculpt}>{preset === "world" ? "Sculpt" : "Edit"}</button>
        ) : null}
        <button type="button" className={studio ? "on" : undefined} aria-pressed={studio} onClick={onToggleStudio}>Settings</button>
      </div>
      <button type="button" className="btn sm pri" onClick={onNewMap}>+ New map</button>
      <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" hidden aria-label="Map image" onChange={(event) => {
        const uploaded = event.target.files?.[0];
        event.target.value = "";
        if (uploaded) onUploadFile(uploaded);
      }} />
    </div>
  );
}
