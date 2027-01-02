import { useMemo, type RefObject, type Dispatch, type SetStateAction } from "react";
import { createPortal } from "react-dom";
import type { EntityRow } from "../../types";
import type { useDesk } from "../../deskContext";
import { markerPoint, parseSketch, type SketchShape } from "../mapMarkers";
import { AtlasStudio } from "./AtlasStudio";
import { AtlasPackModal } from "./AtlasPackModal";
import type { AtlasViewMode } from "./atlas3dMath";
import {
  exportAtlasPrintPng,
  exportAtlasWebSharePng,
  type AtlasExportMarker,
  type AtlasExportSceneSpec,
} from "./atlasExport";
import { exportAtlasSvg } from "./atlasExportSvg";
import {
  isPresetUnlocked,
  isPrintExportUnlocked,
  isSettingUnlocked,
  packIdForPreset,
  packIdForSetting,
  type AtlasEntitlements,
} from "./atlasPacks";
import type { AtlasBase, WorldClimate, WorldSeaLevel, WorldTheme } from "./presets";
import type { LightingMood, WorldSetting } from "./mapModel";
import type { SculptOp } from "./worldSculpt";

export interface PendingSculptWipe {
  title: string;
  body: string;
  actionLabel: string;
  run: () => void;
}

export interface AtlasSurfaceStudioHostProps {
  studio: boolean;
  viewMode?: AtlasViewMode;
  bookGutterPreview?: boolean;
  onBookGutterPreview?: (enabled: boolean) => void;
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
  markers: { row: EntityRow; name: string; point: ReturnType<typeof markerPoint>; shown?: boolean }[];
  sketches?: SketchShape[];
  sculptOps: SculptOp[];
  entitlements: AtlasEntitlements;
  unlockModal: { packId: string; onAfter?: (next: AtlasEntitlements) => void } | null;
  pendingWipe: PendingSculptWipe | null;
  stageRef: RefObject<HTMLDivElement | null>;
  fileRef: RefObject<HTMLInputElement | null>;
  editMap: (patch: Record<string, string>) => void;
  choosePreset: (next: AtlasBase) => void;
  onChangeStyle: (nextStyle: string) => void;
  onDraft: (draft: null) => void;
  setPlaying: (next: boolean) => void;
  setCompare: Dispatch<SetStateAction<number | null>>;
  setList: (next: boolean) => void;
  setEntitlements: Dispatch<SetStateAction<AtlasEntitlements>>;
  setUnlockModal: Dispatch<SetStateAction<{ packId: string; onAfter?: (next: AtlasEntitlements) => void } | null>>;
  setPendingWipe: Dispatch<SetStateAction<PendingSculptWipe | null>>;
}

export function AtlasSurfaceStudioHost(props: AtlasSurfaceStudioHostProps) {
  const {
    studio, viewMode = "2d", bookGutterPreview = false, onBookGutterPreview, map, desk, preset, seed, mapStyle, styleOptions, mapSetting, lightingMood,
    worldTheme, worldClimate, worldSeaLevel, layers, features, busy, temporal, list,
    markers, sketches, sculptOps, entitlements, unlockModal, pendingWipe, stageRef: stage, fileRef: file,
    editMap, choosePreset, onChangeStyle, onDraft, setPlaying, setCompare,
    setList, setEntitlements, setUnlockModal, setPendingWipe,
  } = props;

  const pins = useMemo(
    () =>
      markers
        .filter((m) => m.point.kind === "pin")
        .map((m) => ({ id: m.row.id, name: m.name, x: m.point.x, y: m.point.y })),
    [markers],
  );

  const exportMarkers = useMemo<AtlasExportMarker[]>(
    () =>
      markers.map(({ row, name, point, shown }) => ({
        id: row.id,
        name,
        kind: point.kind,
        x: point.x,
        y: point.y,
        points: point.points,
        swatch: point.swatch,
        customColor: row.attrs.custom_color || row.attrs.color,
        icon: point.icon,
        curve: point.curve,
        lineStyle: point.lineStyle,
        fontSize: point.fontSize,
        fontStyle: point.fontStyle,
        rotation: point.rotation,
        labelCurve: point.labelCurve,
        shown: shown !== false,
      })),
    [markers],
  );

  const resolvedSketches = useMemo(
    () => sketches ?? parseSketch(map.attrs.sketch),
    [sketches, map.attrs.sketch],
  );

  const rawWidthKm = Number(map.attrs.scale_km || map.attrs.width_km);
  const mapWidthKm = Number.isFinite(rawWidthKm) && rawWidthKm > 0 ? Math.max(0.01, rawWidthKm) : 1000;
  const floorVal = Number(map.attrs.floor ?? map.attrs.floor_level ?? 0) || 0;

  function buildSceneSpec(): AtlasExportSceneSpec {
    return {
      preset,
      seed,
      viewMode,
      style: mapStyle,
      setting: mapSetting,
      lighting: lightingMood,
      theme: worldTheme,
      climate: worldClimate,
      seaLevel: worldSeaLevel,
      scaleKm: mapWidthKm,
      floor: floorVal,
      layersJson: map.attrs.layers,
      featuresJson: map.attrs.features,
      sculptOps,
      imageUrl: map.media_url || map.attrs.image_url || "",
      hostElement: stage.current,
    };
  }

  return (
    <>
      {studio ? <AtlasStudio preset={preset} seed={seed} style={mapStyle} styleOptions={styleOptions} setting={mapSetting} floor={floorVal} lighting={lightingMood} theme={worldTheme} climate={worldClimate} seaLevel={worldSeaLevel} layers={layers} features={features} busy={busy}
        readerVisible={map.attrs.reader_visible === "1"}
        temporal={temporal}
        listView={list}
        mapWidthKm={mapWidthKm}
        pins={pins}
        sculptOps={sculptOps}
        entitlements={entitlements}
        bookGutterPreview={bookGutterPreview}
        onBookGutterPreview={onBookGutterPreview}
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
        onStyle={onChangeStyle}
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
        onFloor={(nextFloor) => editMap({ floor: String(nextFloor), floor_level: String(nextFloor) })}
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
        onExportWebShare={(opts) => {
          const canvas = stage.current?.querySelector("canvas.atlas-raster") as HTMLCanvasElement | null;
          void exportAtlasWebSharePng({
            sourceCanvas: canvas,
            sceneSpec: buildSceneSpec(),
            title: map.name || "HearthWrite Atlas",
            mapWidthKm,
            markers: exportMarkers,
            sketches: resolvedSketches,
            layers,
            cartouche: opts.cartouche,
          }).catch(desk.fail);
        }}
        onExportPrint={(opts) => {
          const runExport = () => {
            const canvas = stage.current?.querySelector("canvas.atlas-raster") as HTMLCanvasElement | null;
            void exportAtlasPrintPng({
              sourceCanvas: canvas,
              sceneSpec: buildSceneSpec(),
              title: map.name || "HearthWrite Atlas",
              mapWidthKm,
              markers: exportMarkers,
              sketches: resolvedSketches,
              layers,
              ...opts,
            }).catch(desk.fail);
          };
          if (!isPrintExportUnlocked(entitlements)) {
            setUnlockModal({ packId: "atlas-print-lore", onAfter: runExport });
            return;
          }
          runExport();
        }}
        onExportSvg={(opts) => {
          const runSvgExport = () => {
            const canvas = stage.current?.querySelector("canvas.atlas-raster") as HTMLCanvasElement | null;
            void exportAtlasSvg({
              sourceCanvas: canvas,
              sceneSpec: buildSceneSpec(),
              title: map.name || "HearthWrite Atlas",
              mapWidthKm,
              markers: exportMarkers,
              sketches: resolvedSketches,
              layers,
              ...opts,
            }).catch(desk.fail);
          };
          if (!isPrintExportUnlocked(entitlements)) {
            setUnlockModal({ packId: "atlas-print-lore", onAfter: runSvgExport });
            return;
          }
          runSvgExport();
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
            cb?.(next);
          }}
          onClose={() => setUnlockModal(null)}
        />
      ) : null}
      {pendingWipe && typeof document !== "undefined" ? createPortal(
        <div
          className="atlas-3d-warn-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="atlas-wipe-confirm-title"
          onClick={(event) => { if (event.target === event.currentTarget) setPendingWipe(null); }}
        >
          <div className="atlas-3d-warn-modal">
            <div className="atlas-3d-warn-head">
              <h3 id="atlas-wipe-confirm-title">{pendingWipe.title}</h3>
              <button type="button" className="atlas-3d-warn-close" aria-label="Cancel" onClick={() => setPendingWipe(null)}>×</button>
            </div>
            <p className="atlas-3d-warn-copy">{pendingWipe.body}</p>
            <div className="atlas-3d-warn-actions">
              <button type="button" className="atlas-3d-warn-btn" onClick={() => setPendingWipe(null)}>Cancel</button>
              <button
                type="button"
                className="atlas-3d-warn-btn is-primary"
                onClick={() => {
                  const action = pendingWipe.run;
                  setPendingWipe(null);
                  action();
                }}
              >
                {pendingWipe.actionLabel}
              </button>
            </div>
          </div>
        </div>,
        document.body,
      ) : null}
    </>
  );
}
