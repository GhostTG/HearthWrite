import { useEffect, useRef, useState, type ChangeEvent, type ComponentProps } from "react";
import { postManager } from "../api";
import { useDesk } from "../deskContext";
import { AtlasCanvas } from "./atlas/AtlasCanvas";
import { AtlasPackModal } from "./atlas/AtlasPackModal";
import {
  isPresetUnlocked,
  isSettingUnlocked,
  normalizeAtlasEntitlements,
  packIdForPreset,
  packIdForSetting,
  type AtlasEntitlements,
} from "./atlas/atlasPacks";
import { AtlasSurface } from "./atlas/AtlasSurface";
import { WORLD_SETTINGS, worldSettingOf, type WorldSetting } from "./atlas/mapModel";
import { newSeed, PRESETS, type Preset } from "./atlas/presets";
import { currentMap, storyMaps } from "./mapLinks";
import { mapMarkerAttrs } from "./mapMarkers";
import "./map-surface.css";

const PICKER_PRESETS = PRESETS.filter((p) => p.id !== "orbital");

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
  const pickerOpen = Boolean(draft || !map);
  const [previewCount, setPreviewCount] = useState(2);

  useEffect(() => {
    if (!pickerOpen) return;
    setPreviewCount(2);
    let cancelled = false;
    let rafId = 0;
    let count = 2;
    const step = () => {
      if (cancelled) return;
      count += 1;
      setPreviewCount(count);
      if (count < PICKER_PRESETS.length) {
        rafId = requestAnimationFrame(step);
      }
    };
    if (PICKER_PRESETS.length > 2) {
      rafId = requestAnimationFrame(step);
    }
    return () => {
      cancelled = true;
      cancelAnimationFrame(rafId);
    };
  }, [pickerOpen]);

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
      const inheritedAttrs: Record<string, string> = parentMap
        ? {
            parent_geo_id: String(parentMap.id),
            ...(parentMap.attrs.climate ? { climate: parentMap.attrs.climate } : {}),
            ...(parentMap.attrs.sea_level ? { sea_level: parentMap.attrs.sea_level } : {}),
          }
        : {};
      const saved = await desk.saveEntity({
        entity_type: "map",
        parent_id: draft?.parentId,
        media_id: mediaId,
        name: PRESETS.find(({ id }) => id === preset)?.name || "Map",
        attrs: {
          base: preset === "image" ? "image" : "sketch",
          preset,
          map_setting: setting,
          map_lighting: preset === "dungeon" ? "night" : "day",
          seed: newSeed(),
          temporal_enabled: "0",
          ...inheritedAttrs,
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
            <div style={{ display: "flex", alignItems: "center", gap: "8px" }}>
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
          <div className="atlas-presets">
            {PICKER_PRESETS.map(({ id, name }, index) => {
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
                    {index < previewCount ? <AtlasCanvas preset={id} seed={`atlas-preview-${id}`} setting={setting} preview /> : null}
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
