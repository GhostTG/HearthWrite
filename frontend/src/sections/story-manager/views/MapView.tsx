import { useRef, useState, type ChangeEvent, type ComponentProps } from "react";
import { postManager } from "../api";
import { useDesk } from "../deskContext";
import { AtlasPackModal } from "./atlas/AtlasPackModal";
import { AtlasPresetThumb } from "./atlas/AtlasPresetThumb";
import {
  isPresetUnlocked,
  isSettingUnlocked,
  normalizeAtlasEntitlements,
  packIdForPreset,
  packIdForSetting,
  type AtlasEntitlements,
} from "./atlas/atlasPacks";
import { AtlasSurface } from "./atlas/AtlasSurface";
import {
  resolveStarterTemplateConfig,
  STARTER_WORLD_TEMPLATES,
  type StarterWorldTemplate,
} from "./atlas/atlasTemplates";
import {
  parseParentGeoContext,
  sampleParentGeoAttrs,
  suggestChildStyle,
  WORLD_SETTINGS,
  worldSettingOf,
  type WorldSetting,
} from "./atlas/mapModel";
import { newSeed, PRESETS, presetOf, styleOf, worldClimateOf, worldSeaLevelOf, type Preset, type WorldStyle } from "./atlas/presets";
import { applySculptOps, parseSculptOps } from "./atlas/worldSculpt";
import { getCachedWorldSim, requestWorldSim } from "./atlas/worldWorkerClient";
import { currentMap, storyMaps } from "./mapLinks";
import { mapMarkerAttrs } from "./mapMarkers";
import "./map-surface.css";

const PICKER_PRESETS = PRESETS;
const ATLAS_GUIDEBOOK_URL = "/guidebook/topic/story-manager-and-atlas/";

export function MapView(temporal: Omit<ComponentProps<typeof AtlasSurface>, "map" | "maps">) {
  const desk = useDesk();
  const maps = storyMaps(desk.payload.entities);
  const map = currentMap(desk.payload.entities, desk.entityId, desk.atlasMapId);
  const draft = desk.atlasDraft;
  const parentMap = draft?.parentId ? maps.find((m) => m.id === draft.parentId) : undefined;
  const [entitlements, setEntitlements] = useState<AtlasEntitlements>(() =>
    normalizeAtlasEntitlements(desk.boot.atlasEntitlements),
  );
  const [setting, setSetting] = useState<WorldSetting>(() => {
    const candidate = worldSettingOf(parentMap?.attrs.map_setting);
    return isSettingUnlocked(normalizeAtlasEntitlements(desk.boot.atlasEntitlements), candidate) ? candidate : "fantasy";
  });
  const [unlockModal, setUnlockModal] = useState<{ packId: string; onAfter?: () => void } | null>(null);
  const fileRef = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);

  function applyEntitlements(next: AtlasEntitlements) {
    setEntitlements(next);
  }

  async function create(preset: Preset, file?: File) {
    if (busy) return;
    setBusy(true);
    try {
      if (file && file.size > 5 * 1024 * 1024) throw new Error("Image must be 5 MB or smaller.");
      const data = file ? await postManager(desk.boot, "hw_story_manager_media_upload", { file, size: "large" }) : null;
      const mediaId = Number(data?.media_id || 0);
      if (file && !mediaId) throw new Error("Image upload did not return an attachment.");
      let inheritedAttrs: Record<string, string> = {};
      if (parentMap) {
        const portalPin = draft?.portalId
          ? desk.payload.entities.find((e) => e.id === draft.portalId && e.entity_type === "map_marker")
          : undefined;
        const xPct = Number(portalPin?.attrs.x ?? 50);
        const yPct = Number(portalPin?.attrs.y ?? 50);
        let parentSim = null;
        if (presetOf(parentMap.attrs) === "world") {
          const ws = styleOf(parentMap.attrs.map_style, "world") as WorldStyle;
          const wc = worldClimateOf(parentMap.attrs.climate);
          const wsl = worldSeaLevelOf(parentMap.attrs.sea_level);
          const pSeed = parentMap.attrs.seed || String(parentMap.id);
          const base = getCachedWorldSim(pSeed, ws, wc, wsl) ?? (await requestWorldSim(pSeed, ws, wc, wsl));
          if (base) {
            const ops = parseSculptOps(parentMap.attrs.sculpt_ops);
            parentSim = ops.length ? applySculptOps(base, ops) : base;
          }
        }
        inheritedAttrs = sampleParentGeoAttrs(parentMap, Number.isFinite(xPct) ? xPct : 50, Number.isFinite(yPct) ? yPct : 50, parentSim);
        const suggestedStyle = suggestChildStyle(preset, parseParentGeoContext(inheritedAttrs));
        if (suggestedStyle) inheritedAttrs.map_style = suggestedStyle;
      }
      const saved = await desk.saveEntity({
        entity_type: "map",
        parent_id: draft?.parentId,
        media_id: mediaId,
        name: PRESETS.find(({ id }) => id === preset)?.name || "Map",
        attrs: {
          base: preset === "image" ? "image" : "sketch",
          preset,
          map_lighting: preset === "dungeon" ? "night" : "day",
          seed: newSeed(),
          temporal_enabled: "0",
          ...inheritedAttrs,
          map_setting: setting,
          ...(draft?.portalId ? { portal_id: String(draft.portalId) } : {}),
          ...(data ? { image_url: String(data.media_url || ""), w: String(data.width || ""), h: String(data.height || "") } : {}),
        },
      }, false);
      if (!saved) throw new Error("Map could not be saved.");
      desk.patch({ atlasDraft: null });
      desk.openRecord("map", saved.id, saved);
      const location = desk.payload.entities.find((row) => row.id === draft?.locationId && row.entity_type === "location");
      if (location) {
        const marker = await desk.saveEntity({
          entity_type: "map_marker", parent_id: saved.id, name: location.name,
          attrs: mapMarkerAttrs({ kind: "pin", x: 50, y: 50, label: location.name }),
        }, true);
        if (!marker) throw new Error("Pin could not be saved.");
        await desk.linkPair("entity", marker.id, "entity", location.id, "pin_of");
      }
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }

  async function createFromStarter(template: StarterWorldTemplate) {
    if (busy) return;
    setBusy(true);
    try {
      const resolved = resolveStarterTemplateConfig(template, entitlements);
      const savedMap = await desk.saveEntity({
        entity_type: "map",
        parent_id: draft?.parentId,
        media_id: 0,
        name: template.name,
        summary: template.tagline,
        attrs: {
          base: "sketch",
          preset: resolved.preset,
          map_setting: resolved.setting,
          map_style: resolved.style,
          map_lighting: template.lighting,
          ...(template.theme ? { map_theme: template.theme } : {}),
          ...(template.climate ? { climate: template.climate } : {}),
          ...(template.seaLevel ? { sea_level: template.seaLevel } : {}),
          ...(template.scaleKm ? { scale_km: String(template.scaleKm), width_km: String(template.scaleKm) } : {}),
          seed: template.seed,
          temporal_enabled: "0",
          ...(draft?.portalId ? { portal_id: String(draft.portalId) } : {}),
        },
      }, false);
      if (!savedMap) throw new Error("Starter map could not be saved.");

      if (template.markers.length > 0) {
        const markerRows = template.markers.map((m, idx) => ({
          entity_type: "map_marker",
          parent_id: savedMap.id,
          name: m.name,
          summary: m.summary,
          sort_order: idx,
          attrs: mapMarkerAttrs({
            kind: m.kind,
            x: m.x,
            y: m.y,
            points: m.points,
            swatch: m.swatch,
            label: m.name,
            attrs: {
              ...(m.icon ? { icon: m.icon } : {}),
              ...(m.lineStyle ? { line_style: m.lineStyle, style: m.lineStyle === "dashed" ? "dashed" : "solid" } : {}),
              ...(m.fontSize ? { font_size: m.fontSize } : {}),
              ...(m.fontStyle ? { font_style: m.fontStyle } : {}),
              ...(m.rotation !== undefined ? { rotation: String(m.rotation) } : {}),
            },
          }),
        }));
        await desk.saveEntities(markerRows);
      }

      desk.patch({ atlasDraft: null });
      desk.openRecord("map", savedMap.id, savedMap);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }

  function pickImage(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (file) void create("image", file);
  }

  return (
    <section className="canvas map-surface" aria-label="Atlas">
      {draft || !map ? (
        <div className="atlas-picker">
          <header>
            <h2>{draft?.parentId ? "New Child Map" : "New Atlas Map"}</h2>
            <div className="atlas-picker-controls">
              <a
                className="btn sm"
                href={ATLAS_GUIDEBOOK_URL}
                target="_blank"
                rel="noopener noreferrer"
              >
                Atlas Guidebook ↗
              </a>
              <select aria-label="World setting" value={setting} disabled={busy} onChange={(e) => {
                const nextSetting = e.target.value as WorldSetting;
                if (!isSettingUnlocked(entitlements, nextSetting)) {
                  const pid = packIdForSetting(nextSetting);
                  if (pid) setUnlockModal({ packId: pid, onAfter: () => setSetting(nextSetting) });
                  return;
                }
                setSetting(nextSetting);
              }}>
                {WORLD_SETTINGS.map(([id, label]) => {
                  const locked = !isSettingUnlocked(entitlements, id);
                  return <option key={id} value={id}>{locked ? `${label} (500 EMB)` : label}</option>;
                })}
              </select>
              {map ? <button type="button" className="btn sm" disabled={busy} onClick={() => desk.patch({ atlasDraft: null })}>Cancel</button> : null}
            </div>
          </header>

          {!draft?.parentId ? (
            <section className="atlas-starters" aria-label="Starter world templates">
              <div className="atlas-starters-head">
                <h3>One-Click Starter Worlds</h3>
              </div>
              <div className="atlas-starters-grid">
                {STARTER_WORLD_TEMPLATES.map((tpl) => {
                  const resolved = resolveStarterTemplateConfig(tpl, entitlements);
                  return (
                    <button
                      key={tpl.id}
                      type="button"
                      className="atlas-starter-card"
                      disabled={busy}
                      onClick={() => void createFromStarter(tpl)}
                    >
                      <span className="atlas-starter-thumb">
                        <AtlasPresetThumb preset={resolved.preset} setting={resolved.setting} />
                      </span>
                      <span className="atlas-starter-meta">
                        <strong>{tpl.name}</strong>
                      </span>
                    </button>
                  );
                })}
              </div>
            </section>
          ) : null}

          <div className="atlas-starters-head">
            <h3>Blank Presets</h3>
          </div>
          <div className="atlas-presets">
            {PICKER_PRESETS.map(({ id, name }) => {
              const locked = !isPresetUnlocked(entitlements, id);
              return (
                <button className="atlas-card" type="button" key={id} disabled={busy} onClick={() => {
                  if (locked) {
                    const pid = packIdForPreset(id);
                    if (pid) setUnlockModal({ packId: pid, onAfter: () => void create(id) });
                    return;
                  }
                  if (id === "image") fileRef.current?.click();
                  else void create(id);
                }}>
                  <span className="atlas-thumb">
                    <AtlasPresetThumb preset={id} setting={setting} />
                  </span>
                  <span className="atlas-card-foot">
                    {name}
                    {locked ? <span className="hw-atlas-lock-badge">500 EMB</span> : <span>{id === "image" ? "Upload" : "Select"}</span>}
                  </span>
                </button>
              );
            })}
          </div>
          <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" hidden aria-label="Map image" onChange={pickImage} />
          {unlockModal ? (
            <AtlasPackModal
              boot={desk.boot}
              entitlements={entitlements}
              packId={unlockModal.packId}
              onUnlocked={(next) => {
                applyEntitlements(next);
                const cb = unlockModal.onAfter;
                setUnlockModal(null);
                cb?.();
              }}
              onClose={() => setUnlockModal(null)}
            />
          ) : null}
        </div>
      ) : <AtlasSurface key={map.id} map={map} maps={maps} {...temporal} />}
    </section>
  );
}
