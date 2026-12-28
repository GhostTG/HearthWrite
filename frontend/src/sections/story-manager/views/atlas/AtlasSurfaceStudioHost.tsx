import { useMemo, type RefObject, type Dispatch, type SetStateAction } from "react";
import type { EntityRow } from "../../types";
import type { useDesk } from "../../deskContext";
import { AtlasStudio } from "./AtlasStudio";
import { AtlasPackModal } from "./AtlasPackModal";
import { exportAtlasPrintPng } from "./atlasExport";
import { isPresetUnlocked, isPrintExportUnlocked, isSettingUnlocked, packIdForPreset, packIdForSetting, type AtlasEntitlements } from "./atlasPacks";
import type { AtlasBase, WorldClimate, WorldSeaLevel, WorldTheme } from "./presets";
import type { LightingMood, WorldSetting } from "./mapModel";
import type { SculptOp } from "./worldSculpt";

export interface AtlasSurfaceStudioHostProps {
  studio: boolean;
  map: EntityRow;
  desk: ReturnType<typeof useDesk>;
  preset: AtlasBase;
  seed: string;
  mapStyle: string;
  styleOptions: readonly (readonly [string, string])[];
  mapSetting: WorldSetting;
  lightingMood: LightingMood;
  worldTheme: WorldTheme;
  worldClimate: WorldClimate;
  worldSeaLevel: WorldSeaLevel;
  layers: Parameters<typeof AtlasStudio>[0]["layers"];
  features: Parameters<typeof AtlasStudio>[0]["features"];
  busy: boolean;
  temporal: boolean;
  list: boolean;
  markers: { row: EntityRow; name: string; point: { kind: string; x: number; y: number } }[];
  sculptOps: SculptOp[];
  entitlements: AtlasEntitlements;
  unlockModal: { packId: string; onAfter?: () => void } | null;
  stageRef: RefObject<HTMLDivElement | null>;
  fileRef: RefObject<HTMLInputElement | null>;
  editMap: (patch: Record<string, string>) => void;
  choosePreset: (next: AtlasBase) => void;
  onDraft: (draft: null) => void;
  setSculptOps: Dispatch<SetStateAction<SculptOp[]>>;
  setSculptRedo: Dispatch<SetStateAction<SculptOp[][]>>;
  setPlaying: (next: boolean) => void;
  setCompare: Dispatch<SetStateAction<number | null>>;
  setList: (next: boolean) => void;
  setEntitlements: Dispatch<SetStateAction<AtlasEntitlements>>;
  setUnlockModal: Dispatch<SetStateAction<{ packId: string; onAfter?: () => void } | null>>;
}

export function AtlasSurfaceStudioHost(props: AtlasSurfaceStudioHostProps) {
  const {
    studio, map, desk, preset, seed, mapStyle, styleOptions, mapSetting, lightingMood,
    worldTheme, worldClimate, worldSeaLevel, layers, features, busy, temporal, list,
    markers, sculptOps, entitlements, unlockModal, stageRef: stage, fileRef: file,
    editMap, choosePreset, onDraft, setSculptOps, setSculptRedo, setPlaying, setCompare,
    setList, setEntitlements, setUnlockModal,
  } = props;
  const pins = useMemo(
    () =>
      markers
        .filter((m) => m.point.kind === "pin")
        .map((m) => ({ id: m.row.id, name: m.name, x: m.point.x, y: m.point.y })),
    [markers],
  );
  return (
    <>
        {studio ? <AtlasStudio preset={preset} seed={seed} style={mapStyle} styleOptions={styleOptions} setting={mapSetting} floor={Number(map.attrs.floor || 0)} lighting={lightingMood} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} layers={layers} features={features} busy={busy}
          readerVisible={map.attrs.reader_visible === "1"}
          temporal={temporal}
          listView={list}
          mapWidthKm={Math.max(10, Number.parseInt(map.attrs.width_km || "1000", 10) || 1000)}
          pins={pins}
          sculptOps={sculptOps}
          entitlements={entitlements}
          onLayer={(id, patch) => editMap({ layers: JSON.stringify({ ...layers, [id]: { ...layers[id], ...patch } }) })}
          onFeature={(id, enabled) => editMap({ features: JSON.stringify({ ...features, [id]: enabled }) })}
          onPreset={(nextPreset) => {
            if (!isPresetUnlocked(entitlements, nextPreset)) {
              const pid = packIdForPreset(nextPreset);
              if (pid) {
                setUnlockModal({ packId: pid, onAfter: () => choosePreset(nextPreset) });
                return;
              }
            }
            choosePreset(nextPreset);
          }}
          onStyle={(nextStyle) => {
            setSculptOps([]);
            setSculptRedo([]);
            editMap({ map_style: nextStyle, sculpt_ops: "" });
          }}
          onSetting={(nextSetting) => {
            if (!isSettingUnlocked(entitlements, nextSetting)) {
              const pid = packIdForSetting(nextSetting);
              if (pid) {
                setUnlockModal({ packId: pid, onAfter: () => editMap({ map_setting: nextSetting }) });
                return;
              }
            }
            editMap({ map_setting: nextSetting });
          }}
          onFloor={(nextFloor) => editMap({ floor: String(nextFloor) })}
          onLighting={(next) => editMap({ map_lighting: next })}
          onTheme={(next) => editMap({ map_theme: next })}
          onClimate={(next) => editMap({ climate: next })}
          onSeaLevel={(next) => editMap({ sea_level: next })}
          onSeed={(next) => editMap({ seed: next })}
          onToggleTemporal={() => {
            setPlaying(false); setCompare(null); onDraft(null);
            editMap({ temporal_enabled: temporal ? "0" : "1" });
          }}
          onToggleMarkers={() => setList(!list)}
          onNewSubmap={() => desk.patch({ atlasDraft: { parentId: map.id } })}
          onUpload={() => file.current?.click()}
          onReaderVisible={(visible) => editMap({ reader_visible: visible ? "1" : "0" })}
          onExportPrint={(opts) => {
            const runExport = () => {
              const canvas = stage.current?.querySelector("canvas.atlas-raster") as HTMLCanvasElement | null;
              if (!canvas) return;
              exportAtlasPrintPng({
                sourceCanvas: canvas,
                title: map.name || "HearthWrite Atlas",
                mapWidthKm: Math.max(10, Number.parseInt(map.attrs.width_km || "1000", 10) || 1000),
                ...opts,
              });
            };
            if (!isPrintExportUnlocked(entitlements)) {
              setUnlockModal({ packId: "atlas-print-lore", onAfter: runExport });
              return;
            }
            runExport();
          }} /> : null}
      {unlockModal ? (
        <AtlasPackModal
          boot={desk.boot}
          entitlements={entitlements}
          packId={unlockModal.packId}
          onUnlocked={(next) => {
            setEntitlements(next);
            Object.assign(desk.boot, { atlasEntitlements: next });
            const cb = unlockModal.onAfter;
            setUnlockModal(null);
            cb?.();
          }}
          onClose={() => setUnlockModal(null)}
        />
      ) : null}
    </>
  );
}
