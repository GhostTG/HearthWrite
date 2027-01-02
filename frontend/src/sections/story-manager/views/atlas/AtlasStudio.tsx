import { useEffect, useMemo, useState } from "react";
import {
  featuresForPreset, PRESETS, WORLD_CLIMATES, WORLD_SEA_LEVELS, WORLD_THEMES,
  type AtlasBase, type GeneratedFeature, type GeneratedFeatures,
  type Layer, type Layers, type LayerState, type Preset,
  type WorldClimate, type WorldSeaLevel, type WorldStyle, type WorldTheme,
} from "./presets";
import { LIGHTING_MOODS, WORLD_SETTINGS, type LightingMood, type WorldSetting } from "./mapModel";
import { isPresetUnlocked, isPrintExportUnlocked, isSettingUnlocked, type AtlasEntitlements } from "./atlasPacks";
import { calculateTerrainTravel, formatTravelDuration, travelModesForContext, type TravelMode } from "./atlasTravel";
import { applySculptOps, type SculptOp } from "./worldSculpt";
import type { WorldSimulation } from "./worldSimTypes";
import { getCachedWorldSim, requestWorldSim } from "./worldWorkerClient";

const STORY_OVERLAYS: readonly (readonly [Layer, string])[] = [
  ["realms", "Realms / Districts"],
  ["routes", "Routes"],
  ["pins", "Pins"],
  ["labels", "Labels"],
];

export function AtlasStudio({ preset, seed, style, styleOptions = [], setting = "fantasy", floor = 0, lighting = "day", theme = "parchment", climate, seaLevel, layers, features, busy, readerVisible, temporal, listView, mapWidthKm, pins, sculptOps, entitlements, bookGutterPreview, onBookGutterPreview, onLayer, onFeature, onPreset, onStyle, onSetting, onFloor, onLighting, onTheme, onClimate, onSeaLevel, onSeed, onToggleTemporal, onToggleMarkers, onNewSubmap, onUpload, onReaderVisible, onExportPrint, onExportSvg, onExportWebShare }: {
  preset: AtlasBase; seed: string; style: string; styleOptions?: ReadonlyArray<readonly [string, string]>; setting?: WorldSetting; floor?: number; lighting?: LightingMood; theme?: WorldTheme; climate: WorldClimate; seaLevel: WorldSeaLevel; layers: Layers; features: GeneratedFeatures; busy: boolean;
  readerVisible?: boolean;
  temporal?: boolean;
  listView?: boolean;
  mapWidthKm?: number;
  pins?: Array<{ id: number; name: string; x: number; y: number }>;
  sculptOps?: SculptOp[];
  entitlements?: AtlasEntitlements;
  bookGutterPreview?: boolean;
  onBookGutterPreview?: (enabled: boolean) => void;
  onLayer: (id: Layer, patch: Partial<LayerState>) => void;
  onFeature: (id: GeneratedFeature, enabled: boolean) => void;
  onPreset: (preset: Preset) => void;
  onStyle?: (style: string) => void;
  onSetting?: (setting: WorldSetting) => void;
  onFloor?: (floor: number) => void;
  onLighting?: (lighting: LightingMood) => void;
  onTheme?: (theme: WorldTheme) => void;
  onClimate: (climate: WorldClimate) => void; onSeaLevel: (seaLevel: WorldSeaLevel) => void;
  onSeed: (seed: string) => void;
  onToggleTemporal?: () => void;
  onToggleMarkers?: () => void;
  onNewSubmap?: () => void;
  onUpload: () => void;
  onReaderVisible?: (visible: boolean) => void;
  onExportPrint?: (opts: { grayscale: boolean; cartouche: boolean; bookGutter: boolean }) => void;
  onExportSvg?: (opts: { grayscale: boolean; cartouche: boolean }) => void;
  onExportWebShare?: (opts: { cartouche: boolean }) => void;
}) {
  const optionalFeatures = featuresForPreset(preset);
  const availableTravelModes = useMemo(() => travelModesForContext(preset, setting), [preset, setting]);
  const [fromPin, setFromPin] = useState<number>(pins?.[0]?.id ?? 0);
  const [toPin, setToPin] = useState<number>(pins?.[1]?.id ?? 0);
  const [travelMode, setTravelMode] = useState<TravelMode>(() => (preset === "orbital" || preset === "planet" ? "ftl" : "horse"));
  const effectiveTravelMode: TravelMode = availableTravelModes.some((m) => m.id === travelMode)
    ? travelMode
    : availableTravelModes[0].id;
  const [printGrayscale, setPrintGrayscale] = useState(false);
  const [printCartouche, setPrintCartouche] = useState(true);
  const [localGutter, setLocalGutter] = useState(false);
  const showGutter = onBookGutterPreview ? Boolean(bookGutterPreview) : localGutter;
  const setShowGutter = (next: boolean) => {
    if (onBookGutterPreview) onBookGutterPreview(next);
    else setLocalGutter(next);
  };

  const supportsTravel = preset === "world" || preset === "orbital" || preset === "planet";
  const hasTravelEndpoints = supportsTravel && Boolean(pins && pins.length >= 2);
  const needsWorldTerrain = preset === "world" && hasTravelEndpoints;
  const pA = hasTravelEndpoints ? (pins!.find((p) => p.id === fromPin) ?? pins![0]) : undefined;
  const pB = hasTravelEndpoints ? (pins!.find((p) => p.id === toPin) ?? pins![1]) : undefined;
  const validPair = Boolean(pA && pB && pA.id !== pB.id);
  const ax = pA?.x ?? 0;
  const ay = pA?.y ?? 0;
  const bx = pB?.x ?? 0;
  const by = pB?.y ?? 0;

  const worldStyle = (style || "continents") as WorldStyle;
  const simKey = `${seed}|${worldStyle}|${climate}|${seaLevel}`;
  const [workerSimEntry, setWorkerSimEntry] = useState<{ key: string; sim: WorldSimulation } | null>(() => {
    if (!validPair || !needsWorldTerrain) return null;
    const cached = getCachedWorldSim(seed, worldStyle, climate, seaLevel);
    return cached ? { key: simKey, sim: cached } : null;
  });

  // Offload terrain simulation for Travel Calculator onto worldWorker.ts (zero main-thread stall).
  useEffect(() => {
    if (!validPair || !needsWorldTerrain) return;
    const cached = getCachedWorldSim(seed, worldStyle, climate, seaLevel);
    if (cached) {
      queueMicrotask(() => setWorkerSimEntry((prev) => (prev?.key === simKey && prev.sim === cached ? prev : { key: simKey, sim: cached })));
      return;
    }
    let cancelled = false;
    void requestWorldSim(seed, worldStyle, climate, seaLevel).then((sim) => {
      if (!cancelled && sim) {
        setWorkerSimEntry({ key: simKey, sim });
      }
    });
    return () => {
      cancelled = true;
    };
  }, [validPair, needsWorldTerrain, seed, worldStyle, climate, seaLevel, simKey]);

  const baseSim = needsWorldTerrain && workerSimEntry?.key === simKey ? workerSimEntry.sim : null;
  const worldSim = useMemo(() => {
    if (!validPair || !baseSim) return null;
    return sculptOps?.length ? applySculptOps(baseSim, sculptOps) : baseSim;
  }, [validPair, baseSim, sculptOps]);

  const travelResult = useMemo(() => {
    if (!validPair) return null;
    return calculateTerrainTravel([ax, ay], [bx, by], mapWidthKm || 1000, effectiveTravelMode, worldSim);
  }, [validPair, worldSim, ax, ay, bx, by, mapWidthKm, effectiveTravelMode]);

  return (
    <fieldset className="atlas-studio" disabled={busy}>
      <div className="atlas-settings">
        <strong>Map Generation</strong>
        <label>Map type <select aria-label="Map type" value={preset} onChange={(event) => {
          const next = PRESETS.find(({ id }) => id === event.target.value);
          if (next) onPreset(next.id);
        }}>
          {preset === "sketch" ? <option value="sketch">Sketch</option> : null}
          {PRESETS.map(({ id, name }) => {
            const locked = entitlements ? !isPresetUnlocked(entitlements, id) : false;
            return <option key={id} value={id}>{locked ? `${name} (500 EMB)` : name}</option>;
          })}
        </select></label>
        {styleOptions.length > 0 && onStyle ? (
          <label>{preset === "world" ? "Landmass" : preset === "floorplan" ? "Building" : preset === "dungeon" ? "Environment" : "Layout"} <select aria-label="Map layout" value={style} onChange={(event) => onStyle(event.target.value)}>
            {styleOptions.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select></label>
        ) : null}
        {preset !== "image" && preset !== "sketch" && onSetting ? (
          <label>Genre <select aria-label="Genre setting" value={setting} onChange={(event) => onSetting(event.target.value as WorldSetting)}>
            {WORLD_SETTINGS.map(([id, name]) => {
              const locked = entitlements ? !isSettingUnlocked(entitlements, id) : false;
              return <option key={id} value={id}>{locked ? `${name} (500 EMB)` : name}</option>;
            })}
          </select></label>
        ) : null}
        {preset === "floorplan" && onFloor ? (
          <label>Floor <select aria-label="Floor level" value={String(floor)} onChange={(event) => onFloor(Number(event.target.value))}>
            <option value="-1">Cellar</option>
            <option value="0">Ground</option>
            <option value="1">Upper</option>
          </select></label>
        ) : null}
        {preset !== "image" && preset !== "sketch" && onLighting ? (
          <label>Lighting <select aria-label="Lighting mood" value={lighting} onChange={(event) => onLighting(event.target.value as LightingMood)}>
            {LIGHTING_MOODS.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select></label>
        ) : null}
        {preset === "world" ? (
          <>
            {onTheme ? (
              <label>Cartography <select aria-label="Cartography" value={theme} onChange={(event) => onTheme(event.target.value as WorldTheme)}>
                {WORLD_THEMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
              </select></label>
            ) : null}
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
        <div style={{ display: "flex", flexWrap: "wrap", gap: "6px" }}>
          {onToggleMarkers ? <button type="button" className="btn sm" onClick={onToggleMarkers}>{listView ? "Show canvas" : "Markers list"}</button> : null}
          {onToggleTemporal ? <button type="button" className="btn sm" aria-pressed={Boolean(temporal)} onClick={onToggleTemporal}>{temporal ? "Hide timeline" : "Timeline"}</button> : null}
          {onNewSubmap ? <button type="button" className="btn sm" onClick={onNewSubmap}>+ Submap</button> : null}
          {preset === "image" ? <button type="button" className="btn sm" onClick={onUpload}>Replace image</button> : null}
        </div>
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
      {supportsTravel && pins && pins.length >= 2 ? (
        <div className="atlas-settings">
          <strong>Terrain Travel Calculator</strong>
          <label>From <select aria-label="Travel origin" value={fromPin} onChange={(e) => setFromPin(Number(e.target.value))}>
            {pins.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select></label>
          <label>To <select aria-label="Travel destination" value={toPin} onChange={(e) => setToPin(Number(e.target.value))}>
            {pins.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select></label>
          <label>Mode <select aria-label="Travel mode" value={effectiveTravelMode} onChange={(e) => setTravelMode(e.target.value as TravelMode)}>
            {availableTravelModes.map((m) => <option key={m.id} value={m.id}>{m.label}</option>)}
          </select></label>
          {travelResult ? (
            <div className="atlas-layer" style={{ display: "grid", gap: "4px", fontSize: "0.78rem" }}>
              <div><strong>{travelResult.distanceKm.toLocaleString()} km</strong> · {formatTravelDuration(travelResult.days, travelResult.hours)}</div>
              {needsWorldTerrain ? (
                worldSim ? (
                  <div>Mtn {travelResult.mountainPct}% · Forest {travelResult.forestPct}% · Water {travelResult.waterPct}%</div>
                ) : (
                  <div>Sampling terrain relief…</div>
                )
              ) : null}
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
      {onExportWebShare || onExportPrint || onExportSvg ? (
        <div className="atlas-settings">
          <strong>Export Map</strong>
          <div className="atlas-layer"><label><input type="checkbox" checked={printCartouche} onChange={(e) => setPrintCartouche(e.target.checked)} /> Title cartouche</label></div>
          {onExportWebShare ? (
            <button
              type="button"
              className="btn sm"
              onClick={() => onExportWebShare({ cartouche: printCartouche })}
            >
              Export Web PNG (1200px · Free)
            </button>
          ) : null}
          {onExportPrint || onExportSvg ? (
            <>
              <div className="atlas-layer"><label><input type="checkbox" checked={printGrayscale} onChange={(e) => setPrintGrayscale(e.target.checked)} /> Grayscale ink (KDP)</label></div>
              <div className="atlas-layer"><label><input type="checkbox" checked={showGutter} onChange={(e) => setShowGutter(e.target.checked)} /> Book gutter guide (preview)</label></div>
              <div style={{ display: "flex", flexWrap: "wrap", gap: "6px" }}>
                {onExportPrint ? (
                  <button
                    type="button"
                    className="btn sm pri"
                    onClick={() => onExportPrint({ grayscale: printGrayscale, cartouche: printCartouche, bookGutter: false })}
                  >
                    {entitlements && !isPrintExportUnlocked(entitlements) ? "Unlock 4K Print PNG (400 EMB)" : "Export 4K Print PNG"}
                  </button>
                ) : null}
                {onExportSvg ? (
                  <button
                    type="button"
                    className="btn sm"
                    onClick={() => onExportSvg({ grayscale: printGrayscale, cartouche: printCartouche })}
                  >
                    {entitlements && !isPrintExportUnlocked(entitlements) ? "Unlock Export SVG (400 EMB)" : "Export SVG"}
                  </button>
                ) : null}
              </div>
            </>
          ) : null}
        </div>
      ) : null}
    </fieldset>
  );
}
