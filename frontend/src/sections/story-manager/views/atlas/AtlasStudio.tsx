import { useState } from "react";
import { LAYERS, PRESETS, type AtlasBase, type Layer, type Layers, type LayerState, type Preset } from "./presets";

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

export function AtlasStudio({ preset, seed, layers, busy, onLayer, onPreset, onSeed, onUpload }: {
  preset: AtlasBase; seed: string; layers: Layers; busy: boolean;
  onLayer: (id: Layer, patch: Partial<LayerState>) => void;
  onPreset: (preset: Preset) => void; onSeed: (seed: string) => void; onUpload: () => void;
}) {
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
