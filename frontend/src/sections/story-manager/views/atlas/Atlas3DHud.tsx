import type { LightingMood, WorldSetting } from "./mapModel";
import type { WorldClimate, WorldSeaLevel, WorldTheme } from "./presets";
import type { SculptOp } from "./worldSculpt";
import type { AtlasBase } from "./presets";

export interface Atlas3DHudProps {
  viewMode: "2.5d" | "3d" | "street";
  preset: AtlasBase;
  hudAngles: { pitch: number; yaw: number };
  pinCount: number;
  flythroughActive: boolean;
  onToggleFlythrough: () => void;
  controlsOpen: boolean;
  onToggleControls: () => void;
  onResetCamera: () => void;
  exaggeration: number;
  onExaggerationChange: (v: number) => void;
  sunElevation: number;
  onSunElevationChange: (v: number) => void;
  sunAzimuth: number;
  onSunAzimuthChange: (v: number) => void;
  haze: number;
  onHazeChange: (v: number) => void;
}

export function Atlas3DHud({
  viewMode, preset, hudAngles, pinCount, flythroughActive, onToggleFlythrough,
  controlsOpen, onToggleControls, onResetCamera, exaggeration, onExaggerationChange,
  sunElevation, onSunElevationChange, sunAzimuth, onSunAzimuthChange, haze, onHazeChange,
}: Atlas3DHudProps) {
  return (
    <>
      <div className="atlas-3d-bottom-left">
        <strong>{viewMode === "street" ? "Street" : viewMode === "2.5d" ? "2.5D" : "3D"}</strong>
        <span>Pitch {hudAngles.pitch}°</span>
        <span>Azimuth {hudAngles.yaw}°</span>
      </div>

      <div className="atlas-3d-bottom-right">
        {pinCount >= 2 ? (
          <button
            type="button"
            className={`btn sm${flythroughActive ? " pri" : ""}`}
            aria-pressed={flythroughActive}
            onClick={(e) => {
              e.stopPropagation();
              
              onToggleFlythrough();
            }}
          >
            {flythroughActive ? "Stop Flythrough" : "Flythrough"}
          </button>
        ) : null}
        <button
          type="button"
          className={`btn sm${controlsOpen ? " pri" : ""}`}
          aria-pressed={controlsOpen}
          onClick={(e) => {
            e.stopPropagation();
            onToggleControls();
          }}
        >
          Lighting
        </button>
        <button
          type="button"
          className="btn sm"
          onClick={(e) => {
            e.stopPropagation();
            
            onResetCamera();
          }}
        >
          Reset
        </button>
      </div>

      {controlsOpen ? (
        <div
          className="atlas-3d-popover"
          role="dialog"
          aria-label="3D Camera and Lighting"
          onPointerDown={(e) => e.stopPropagation()}
        >
          {preset !== "planet" ? (
            <label className="atlas-3d-slider">
              <span>{preset === "world" ? "Vertical Relief" : "Extrusion Height"}</span>
              <strong>{exaggeration.toFixed(1)}×</strong>
              <input
                type="range"
                min={6}
                max={24}
                value={Math.round(exaggeration * 10)}
                onChange={(e) => onExaggerationChange(Number(e.target.value) / 10)}
              />
            </label>
          ) : null}
          {preset !== "orbital" ? (
            <label className="atlas-3d-slider">
              <span>Sun Elevation</span>
              <strong>{sunElevation}°</strong>
              <input
                type="range"
                min={preset === "planet" ? -45 : 12}
                max={75}
                value={sunElevation}
                onChange={(e) => onSunElevationChange(Number(e.target.value))}
              />
            </label>
          ) : null}
          {preset === "planet" ? (
            <label className="atlas-3d-slider">
              <span>Sun Azimuth</span>
              <strong>{sunAzimuth}°</strong>
              <input
                type="range"
                min={-180}
                max={180}
                value={sunAzimuth}
                onChange={(e) => onSunAzimuthChange(Number(e.target.value))}
              />
            </label>
          ) : null}
          {preset !== "orbital" && preset !== "planet" ? (
            <label className="atlas-3d-slider">
              <span>Atmospheric Haze</span>
              <strong>{Math.round(haze * 100)}%</strong>
              <input
                type="range"
                min={0}
                max={100}
                value={Math.round(haze * 100)}
                onChange={(e) => onHazeChange(Number(e.target.value) / 100)}
              />
            </label>
          ) : null}
        </div>
      ) : null}
    </>
  );
}

export function Atlas3DContextOverlay({
  kind,
  onRetry,
  onReturn2D,
}: {
  kind: "init" | "lost";
  onRetry: () => void;
  onReturn2D?: () => void;
}) {
  return (
    <div
      className="atlas-3d-context-overlay"
      role="alert"
      onPointerDown={(e) => e.stopPropagation()}
    >
      <div className="atlas-3d-context-card">
        <p>
          {kind === "lost"
            ? "3D graphics context was interrupted."
            : "3D WebGL view is unavailable in this browser context."}
        </p>
        <div className="atlas-3d-context-actions">
          <button
            type="button"
            className="btn sm pri"
            onClick={(e) => {
              e.stopPropagation();
              onRetry();
            }}
          >
            Retry
          </button>
          {onReturn2D ? (
            <button
              type="button"
              className="btn sm"
              onClick={(e) => {
                e.stopPropagation();
                onReturn2D();
              }}
            >
              Return to 2D
            </button>
          ) : null}
        </div>
      </div>
    </div>
  );
}

export type Atlas3DPin = {
  id: number;
  name: string;
  x: number; // [0..100]
  y: number; // [0..100]
  selected?: boolean;
};

export type Atlas3DCanvasProps = {
  viewMode: "2.5d" | "3d" | "street";
  preset: AtlasBase;
  seed: string;
  style?: string;
  setting?: WorldSetting;
  lighting?: LightingMood;
  theme?: WorldTheme;
  climate?: WorldClimate;
  seaLevel?: WorldSeaLevel;
  floor?: number;
  layers?: string;
  features?: string;
  sculptOps?: SculptOp[];
  imageUrl?: string;
  pins: Atlas3DPin[];
  onSelectPin: (id: number) => void;
  onReturn2D?: () => void;
};

