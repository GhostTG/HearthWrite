import { useMemo, useState } from "react";
import {
  featuresForPreset, PRESETS, WORLD_CLIMATES, WORLD_SEA_LEVELS,
  type AtlasBase, type GeneratedFeature, type GeneratedFeatures,
  type Layer, type Layers, type LayerState, type Preset,
  type WorldClimate, type WorldSeaLevel, type WorldStyle,
} from "./presets";
import { calculateTerrainTravel, TRAVEL_MODES, type TravelMode } from "./atlasTravel";
import { simulateWorld } from "./worldSim";
import { applySculptOps, type SculptOp } from "./worldSculpt";

const STORY_OVERLAYS: readonly (readonly [Layer, string])[] = [
  ["realms", "Realms / Districts"],
  ["routes", "Routes"],
  ["pins", "Pins"],
  ["labels", "Labels"],
];

export function AtlasStudio({ preset, seed, style, climate, seaLevel, layers, features, busy, readerVisible, mapWidthKm, pins, sculptOps, onLayer, onFeature, onPreset, onClimate, onSeaLevel, onSeed, onUpload, onReaderVisible, onExportPrint }: {
  preset: AtlasBase; seed: string; style: string; climate: WorldClimate; seaLevel: WorldSeaLevel; layers: Layers; features: GeneratedFeatures; busy: boolean;
  readerVisible?: boolean;
  mapWidthKm?: number;
  pins?: Array<{ id: number; name: string; x: number; y: number }>;
  sculptOps?: SculptOp[];
  onLayer: (id: Layer, patch: Partial<LayerState>) => void;
  onFeature: (id: GeneratedFeature, enabled: boolean) => void;
  onPreset: (preset: Preset) => void;
  onClimate: (climate: WorldClimate) => void; onSeaLevel: (seaLevel: WorldSeaLevel) => void;
  onSeed: (seed: string) => void; onUpload: () => void;
  onReaderVisible?: (visible: boolean) => void;
  onExportPrint?: (opts: { grayscale: boolean; cartouche: boolean; bookGutter: boolean }) => void;
}) {
  const optionalFeatures = featuresForPreset(preset);
  const [fromPin, setFromPin] = useState<number>(pins?.[0]?.id ?? 0);
  const [toPin, setToPin] = useState<number>(pins?.[1]?.id ?? 0);
  const [travelMode, setTravelMode] = useState<TravelMode>("horse");
  const [printGrayscale, setPrintGrayscale] = useState(false);
  const [printCartouche, setPrintCartouche] = useState(true);
  const [printGutter, setPrintGutter] = useState(false);

  const travelResult = useMemo(() => {
    if (preset !== "world" || !pins || pins.length < 2) return null;
    const pA = pins.find((p) => p.id === fromPin) ?? pins[0];
    const pB = pins.find((p) => p.id === toPin) ?? pins[1];
    if (!pA || !pB || pA.id === pB.id) return null;
    const baseSim = simulateWorld(seed, (style || "continents") as WorldStyle, 280, 175, 960, 600, climate, seaLevel);
    const sim = sculptOps?.length ? applySculptOps(baseSim, sculptOps) : baseSim;
    return calculateTerrainTravel([pA.x, pA.y], [pB.x, pB.y], mapWidthKm || 1000, travelMode, sim);
  }, [preset, pins, fromPin, toPin, travelMode, seed, style, climate, seaLevel, mapWidthKm, sculptOps]);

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
        {preset === "world" ? (
          <>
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
      <strong>Map Layers</strong>
      {optionalFeatures.map(([id, label]) => (
        <div className="atlas-layer" key={id}>
          <label>
            <input type="checkbox" checked={features[id]} onChange={(event) => onFeature(id, event.target.checked)} /> {label}
          </label>
        </div>
      ))}
      {STORY_OVERLAYS.map(([id, label]) => (
        <div className="atlas-layer" key={id}>
          <label>
            <input type="checkbox" checked={layers[id].visible} onChange={(event) => onLayer(id, { visible: event.target.checked })} /> {label}
          </label>
        </div>
      ))}
      {preset === "world" && pins && pins.length >= 2 ? (
        <div className="atlas-settings">
          <strong>Terrain Travel Calculator</strong>
          <label>From <select aria-label="Travel origin" value={fromPin} onChange={(e) => setFromPin(Number(e.target.value))}>
            {pins.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select></label>
          <label>To <select aria-label="Travel destination" value={toPin} onChange={(e) => setToPin(Number(e.target.value))}>
            {pins.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select></label>
          <label>Mode <select aria-label="Travel mode" value={travelMode} onChange={(e) => setTravelMode(e.target.value as TravelMode)}>
            {TRAVEL_MODES.map((m) => <option key={m.id} value={m.id}>{m.label}</option>)}
          </select></label>
          {travelResult ? (
            <div className="atlas-layer" style={{ display: "grid", gap: "4px", fontSize: "0.78rem" }}>
              <div><strong>{travelResult.distanceKm} km</strong> · {travelResult.days}d {travelResult.hours}h</div>
              <div>Mtn {travelResult.mountainPct}% · Forest {travelResult.forestPct}% · Water {travelResult.waterPct}%</div>
              {travelResult.warning ? <div style={{ color: "var(--bad)" }}>{travelResult.warning}</div> : null}
            </div>
          ) : null}
        </div>
      ) : null}
      {onReaderVisible ? (
        <>
          <strong>Reader Atlas</strong>
          <div className="atlas-layer">
            <label>
              <input type="checkbox" checked={Boolean(readerVisible)} onChange={(e) => onReaderVisible(e.target.checked)} /> Share Atlas with Readers
            </label>
          </div>
        </>
      ) : null}
      {onExportPrint ? (
        <>
          <strong>300 DPI Print Export</strong>
          <div className="atlas-layer"><label><input type="checkbox" checked={printCartouche} onChange={(e) => setPrintCartouche(e.target.checked)} /> Title cartouche</label></div>
          <div className="atlas-layer"><label><input type="checkbox" checked={printGrayscale} onChange={(e) => setPrintGrayscale(e.target.checked)} /> Grayscale ink (KDP)</label></div>
          <div className="atlas-layer"><label><input type="checkbox" checked={printGutter} onChange={(e) => setPrintGutter(e.target.checked)} /> Two-page book gutter</label></div>
          <button
            type="button"
            className="btn sm pri"
            onClick={() => onExportPrint({ grayscale: printGrayscale, cartouche: printCartouche, bookGutter: printGutter })}
          >
            Export 300 DPI PNG
          </button>
        </>
      ) : null}
    </fieldset>
  );
}
