import { useState } from "react";
import {
  featuresForPreset, LAYERS, PRESETS, stylesForPreset, WORLD_CLIMATES, WORLD_SEA_LEVELS, WORLD_THEMES,
  type AtlasBase, type GeneratedFeature, type GeneratedFeatures,
  type Layer, type Layers, type LayerState, type Preset,
  type WorldClimate, type WorldSeaLevel, type WorldTheme,
} from "./presets";

function Opacity({ label, value, onChange }: { label: string; value: number; onChange: (value: number) => void }) {
  const [draft, setDraft] = useState<number | null>(null);
  function commit() {
    if (draft === null) return;
    setDraft(null);
    if (draft !== value) onChange(draft);
  }
  return <input type="range" aria-label={`${label} opacity`} min={0} max={100} value={Math.round((draft ?? value) * 100)}
    onChange={(event) => setDraft(Number(event.target.value) / 100)} onPointerUp={commit} onKeyUp={commit} onBlur={commit} />;
}

export function AtlasStudio({ preset, seed, style, worldTheme, climate, seaLevel, layers, features, busy, onLayer, onFeature, onPreset, onStyle, onWorldTheme, onClimate, onSeaLevel, onSeed, onUpload }: {
  preset: AtlasBase; seed: string; style: string; worldTheme: WorldTheme; climate: WorldClimate; seaLevel: WorldSeaLevel; layers: Layers; features: GeneratedFeatures; busy: boolean;
  onLayer: (id: Layer, patch: Partial<LayerState>) => void;
  onFeature: (id: GeneratedFeature, enabled: boolean) => void;
  onPreset: (preset: Preset) => void; onStyle: (style: string) => void;
  onWorldTheme: (theme: WorldTheme) => void; onClimate: (climate: WorldClimate) => void; onSeaLevel: (seaLevel: WorldSeaLevel) => void;
  onSeed: (seed: string) => void; onUpload: () => void;
}) {
  const optionalFeatures = featuresForPreset(preset);
  const styles = stylesForPreset(preset);
  return (
    <fieldset className="atlas-studio" disabled={busy}>
      <div className="atlas-settings">
        <label>Preset <select aria-label="Preset" value={preset} onChange={(event) => {
          const next = PRESETS.find(({ id }) => id === event.target.value);
          if (next) onPreset(next.id);
        }}>
          {preset === "sketch" ? <option value="sketch">Sketch</option> : null}
          {PRESETS.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
        </select></label>
        {styles.length > 0 ? (
          <label>{preset === "world" ? "Landmass style" : preset === "floorplan" ? "Building archetype" : "City layout"} <select aria-label={preset === "world" ? "Landmass style" : preset === "floorplan" ? "Building archetype" : "City layout"} value={style} onChange={(event) => onStyle(event.target.value)}>
            {styles.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select></label>
        ) : null}
        {preset === "world" ? (
          <>
            <label>Cartography <select aria-label="Cartography" value={worldTheme} onChange={(event) => onWorldTheme(event.target.value as WorldTheme)}>
              {WORLD_THEMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
            </select></label>
            <label>Climate <select aria-label="Climate" value={climate} onChange={(event) => onClimate(event.target.value as WorldClimate)}>
              {WORLD_CLIMATES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
            </select></label>
            <label>Sea level <select aria-label="Sea level" value={seaLevel} onChange={(event) => onSeaLevel(event.target.value as WorldSeaLevel)}>
              {WORLD_SEA_LEVELS.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
            </select></label>
          </>
        ) : null}
        {preset !== "image" && preset !== "sketch" ? (
          <form key={seed} onSubmit={(event) => {
            event.preventDefault();
            const value = String(new FormData(event.currentTarget).get("seed") || "").trim();
            if (value && value !== seed) onSeed(value);
          }}>
            <label>Seed <input name="seed" defaultValue={seed} maxLength={64} required /></label>
            <button type="submit" className="btn sm">Apply</button>
          </form>
        ) : null}
        {preset === "image" ? <button type="button" className="btn sm" onClick={onUpload}>Replace image</button> : null}
      </div>
      {optionalFeatures.length ? (
        <>
          <strong>Generated Features</strong>
          {optionalFeatures.map(([id, label]) => (
            <div className="atlas-layer" key={id}>
              <label>
                <input type="checkbox" checked={features[id]} onChange={(event) => onFeature(id, event.target.checked)} /> {label}
              </label>
            </div>
          ))}
        </>
      ) : null}
      <strong>Layer Stack</strong>
      {LAYERS.map(([id, label]) => (
        <div className="atlas-layer" key={id}>
          <label><input type="checkbox" checked={layers[id].visible} onChange={(event) => onLayer(id, { visible: event.target.checked })} /> {label}</label>
          <Opacity label={label} value={layers[id].opacity} onChange={(opacity) => onLayer(id, { opacity })} />
        </div>
      ))}
    </fieldset>
  );
}
