import { memo, useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import type { AtlasBase } from "./presets";
import type { WorldSetting } from "./mapModel";
import {
  isPresetUnlocked,
  isSettingUnlocked,
  packIdForPreset,
  type AtlasEntitlements,
} from "./atlasPacks";
import { drawTier3Asset, onProceduralTier3Ready } from "./tier3Assets";
import { onPixelAtlasReady } from "./atlasPixelAtlasLoader";
import { defaultTier3AssetForBrush, getAllTier3VariantsForBrush } from "./tier3BrushMap";
import {
  BUILDER_TOOLS_BY_PRESET,
  SCULPT_BIOMES,
  type BuilderToolDef,
  type SculptBrush,
  type SculptOp,
} from "./worldSculpt";
import { AUTHOR_STAMP_KINDS, type StampKind } from "./worldStamps";
import { ToolIcon } from "./atlasSurfaceShared";
import { TOOLS, type Tool } from "./atlasSurfaceTypes";

export type EditMode = "select_obj" | "place" | "path" | "area" | "erase";

export interface OutlinerEntry {
  key: string;
  op: SculptOp;
  selectId: string | null;
  gid?: string;
  count: number;
  opIds: string[];
}

/** Group multi-dab terrain/area brush strokes by `gid` into a single Outliner row (newest first). */
// eslint-disable-next-line react-refresh/only-export-components
export function groupOutlinerOps(sculptOps: readonly SculptOp[]): OutlinerEntry[] {
  const entries: OutlinerEntry[] = [];
  const byGid = new Map<string, OutlinerEntry>();
  for (let i = sculptOps.length - 1; i >= 0; i--) {
    const op = sculptOps[i];
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (op.gid) {
      const existing = byGid.get(op.gid);
      if (existing) {
        existing.count += 1;
        if (op.id) existing.opIds.push(op.id);
        continue;
      }
      const entry: OutlinerEntry = { key: `gid:${op.gid}`, op, selectId: op.id ?? null, gid: op.gid, count: 1, opIds: op.id ? [op.id] : [] };
      byGid.set(op.gid, entry);
      entries.push(entry);
    } else {
      entries.push({ key: op.id || `${op.k}-${op.x}-${op.y}-${i}`, op, selectId: op.id ?? null, count: 1, opIds: op.id ? [op.id] : [] });
    }
  }
  return entries;
}

/** Remove an Outliner row cleanly: full `gid` stroke if grouped, or single op by id. */
// eslint-disable-next-line react-refresh/only-export-components
export function removeOutlinerEntry(sculptOps: readonly SculptOp[], entry: Pick<OutlinerEntry, "gid" | "selectId" | "count">): SculptOp[] {
  if (entry.gid && entry.count > 1) return sculptOps.filter((o) => o.gid !== entry.gid || o.k === "clear_zone");
  return entry.selectId ? sculptOps.filter((o) => o.id !== entry.selectId) : [...sculptOps];
}

/** Live mini Tier 3 procedural asset preview thumbnail for the Edit Asset Browser & Variation picker. */
const Tier3MiniThumb = memo(function Tier3MiniThumb({ assetId }: { assetId: string }) {
  const ref = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    const paint = () => {
      const canvas = ref.current;
      const ctx = canvas?.getContext("2d");
      if (!canvas || !ctx) return;
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      drawTier3Asset(ctx, assetId, canvas.width * 0.5, canvas.height * 0.5, canvas.width * 0.78, 0, `thumb:${assetId}`);
    };
    paint();
    const unsubAtlas = onPixelAtlasReady(paint);
    const unsubProc = onProceduralTier3Ready(paint);
    return () => {
      unsubAtlas();
      unsubProc();
    };
  }, [assetId]);
  return <canvas ref={ref} width={44} height={44} style={{ width: "28px", height: "28px", display: "block" }} aria-hidden="true" />;
});

/** Collapsed-by-default group for cross-preset assets so 40-80 <canvas> thumbnails are only mounted on demand. */
const CollapsiblePresetAssetGroup = memo(function CollapsiblePresetAssetGroup({
  groupLabel,
  items,
  activeBrush,
  activeVariantId,
  setting,
  locked = false,
  packId = null,
  onPickBrush,
  onRequestUnlock,
}: {
  groupLabel: string;
  items: BuilderToolDef[];
  activeBrush: SculptBrush;
  activeVariantId?: string;
  setting: WorldSetting;
  locked?: boolean;
  packId?: string | null;
  onPickBrush: (def: BuilderToolDef) => void;
  onRequestUnlock?: (packId: string) => void;
}) {
  const [open, setOpen] = useState(false);
  return (
    <details
      className="atlas-cat"
      open={open}
      onToggle={(e) => setOpen(e.currentTarget.open)}
    >
      <summary className="atlas-cat__title" style={{ cursor: "pointer", userSelect: "none" }}>
        {groupLabel} ({items.length}){locked ? " · 500 EMB" : ""}
      </summary>
      {open ? (
        <div className="atlas-asset-grid">
          {items.map((def) => {
            const active = !locked && activeBrush === def.id;
            const thumbAssetId = active && activeVariantId ? activeVariantId : defaultTier3AssetForBrush(def.id, setting);
            return (
              <button
                key={def.id}
                type="button"
                className={`atlas-asset-card${active ? " is-active" : ""}${locked ? " is-locked" : ""}`}
                aria-pressed={active}
                onClick={() => {
                  if (locked && packId) {
                    onRequestUnlock?.(packId);
                    return;
                  }
                  onPickBrush(def);
                }}
              >
                <span className="atlas-asset-card__thumb">
                  {thumbAssetId ? <Tier3MiniThumb assetId={thumbAssetId} /> : <AssetGlyph id={def.id} />}
                </span>
                <span className="atlas-asset-card__label">{def.label}</span>
              </button>
            );
          })}
        </div>
      ) : null}
    </details>
  );
});

/** Crisp inline SVG thumbnail preview for each builder tool/asset card in the Asset Browser. */
function AssetGlyph({ id }: { id: SculptBrush }) {
  switch (id) {
    case "city_house":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="5" y="9" width="18" height="11" rx="1.5" fill="currentColor" opacity="0.25" stroke="currentColor" strokeWidth="1.6"/><path d="M5 14.5h18" stroke="currentColor" strokeWidth="1.4"/></svg>;
    case "city_manor":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="3" y="7" width="22" height="14" rx="1.5" fill="currentColor" opacity="0.22" stroke="currentColor" strokeWidth="1.6"/><rect x="10" y="11" width="8" height="6" fill="none" stroke="currentColor" strokeWidth="1.3"/></svg>;
    case "city_tower":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="8" fill="currentColor" opacity="0.22" stroke="currentColor" strokeWidth="1.6"/><circle cx="14" cy="14" r="4" fill="currentColor" opacity="0.45"/></svg>;
    case "city_keep":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="6" y="6" width="16" height="16" fill="currentColor" opacity="0.2" stroke="currentColor" strokeWidth="1.5"/><circle cx="6" cy="6" r="2.6" fill="currentColor"/><circle cx="22" cy="6" r="2.6" fill="currentColor"/><circle cx="6" cy="22" r="2.6" fill="currentColor"/><circle cx="22" cy="22" r="2.6" fill="currentColor"/></svg>;
    case "city_gate":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="5" y="11" width="18" height="6" fill="currentColor" opacity="0.28"/><circle cx="7" cy="14" r="4.5" fill="currentColor" opacity="0.45" stroke="currentColor" strokeWidth="1.5"/><circle cx="21" cy="14" r="4.5" fill="currentColor" opacity="0.45" stroke="currentColor" strokeWidth="1.5"/></svg>;
    case "city_bridge":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M3 10h22M3 18h22" stroke="currentColor" strokeWidth="2"/><rect x="4" y="10" width="20" height="8" fill="currentColor" opacity="0.22"/></svg>;
    case "city_market":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="4" y="9" width="20" height="10" rx="1.5" fill="currentColor" opacity="0.22" stroke="currentColor" strokeWidth="1.5"/><path d="M9 9v10M14 9v10M19 9v10" stroke="currentColor" strokeWidth="1.4"/></svg>;
    case "city_dock":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="3" y="11" width="22" height="6" fill="currentColor" opacity="0.25" stroke="currentColor" strokeWidth="1.4"/><path d="M8 11v6M13 11v6M18 11v6M22 11v6" stroke="currentColor" strokeWidth="1.2"/></svg>;
    case "city_tree":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="7.5" fill="currentColor" opacity="0.28" stroke="currentColor" strokeWidth="1.5"/><circle cx="11" cy="12" r="4" fill="currentColor" opacity="0.35"/></svg>;
    case "city_road":
    case "city_dirt_road":
    case "world_road":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M4 22 C10 18, 12 10, 24 6" fill="none" stroke="currentColor" strokeWidth="4.5" strokeLinecap="round" opacity="0.45"/><path d="M4 22 C10 18, 12 10, 24 6" fill="none" stroke="currentColor" strokeWidth="1.4" strokeDasharray="3 3" strokeLinecap="round"/></svg>;
    case "city_wall":
    case "fp_wall":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M4 20 L14 8 L24 16" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" strokeLinejoin="round"/><circle cx="4" cy="20" r="2.8" fill="currentColor"/><circle cx="24" cy="16" r="2.8" fill="currentColor"/></svg>;
    case "city_canal":
    case "water":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M3 19 C9 12, 16 20, 25 9" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" opacity="0.55"/></svg>;
    case "city_park":
    case "city_plaza":
    case "fp_room":
    case "cave_chamber":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="4" y="6" width="20" height="16" rx="2" fill="currentColor" opacity="0.2" stroke="currentColor" strokeWidth="1.8"/></svg>;
    case "fp_corridor":
    case "cave_carve":
    case "cave_lava":
    case "orb_lane":
    case "orb_belt":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M4 20 L12 12 L24 12" fill="none" stroke="currentColor" strokeWidth="4.5" strokeLinecap="round" strokeLinejoin="round" opacity="0.45"/></svg>;
    case "fp_door":
    case "cave_door":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M6 20h16M8 20V8a12 12 0 0 1 12 12" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round"/></svg>;
    case "fp_stairs":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="6" y="5" width="16" height="18" fill="currentColor" opacity="0.16" stroke="currentColor" strokeWidth="1.5"/><path d="M6 9h16M6 13h16M6 17h16M14 20V8m-3 3 3-3 3 3" fill="none" stroke="currentColor" strokeWidth="1.3"/></svg>;
    case "fp_table":
    case "fp_pillar":
    case "cave_pillar":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="7" fill="currentColor" opacity="0.28" stroke="currentColor" strokeWidth="1.6"/></svg>;
    case "fp_bed":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="7" y="4" width="14" height="20" rx="1.5" fill="currentColor" opacity="0.26" stroke="currentColor" strokeWidth="1.5"/><rect x="9.5" y="6.5" width="9" height="4" rx="1" fill="currentColor" opacity="0.65"/></svg>;
    case "fp_hearth":
    case "cave_torch":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><path d="M14 5c3.5 4.2 5.5 7 5.5 10.5a5.5 5.5 0 1 1-11 0C8.5 12 10.5 9.2 14 5Z" fill="currentColor" opacity="0.35" stroke="currentColor" strokeWidth="1.5"/></svg>;
    case "fp_rug":
    case "fp_chest":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="4" y="8" width="20" height="12" rx="1.5" fill="currentColor" opacity="0.22" stroke="currentColor" strokeWidth="1.5"/><rect x="7" y="11" width="14" height="6" fill="none" stroke="currentColor" strokeWidth="1.2"/></svg>;
    case "cave_crystal":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><polygon points="14,4 21,14 14,24 7,14" fill="currentColor" opacity="0.32" stroke="currentColor" strokeWidth="1.6"/></svg>;
    case "orb_star":
    case "orb_planet":
    case "orb_ringed":
    case "orb_moon":
    case "orb_station":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="6" fill="currentColor" opacity="0.3" stroke="currentColor" strokeWidth="1.5"/><ellipse cx="14" cy="14" rx="11" ry="3.5" fill="none" stroke="currentColor" strokeWidth="1.3" transform="rotate(-18 14 14)"/></svg>;
    case "orb_blackhole":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="5" fill="currentColor"/><ellipse cx="14" cy="14" rx="11" ry="4" fill="none" stroke="currentColor" strokeWidth="1.6" transform="rotate(-15 14 14)"/></svg>;
    case "orb_wormhole":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="9" fill="none" stroke="currentColor" strokeWidth="1.4" strokeDasharray="3 2"/><circle cx="14" cy="14" r="5" fill="currentColor" opacity="0.3" stroke="currentColor" strokeWidth="1.4"/></svg>;
    case "orb_comet":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="19" cy="9" r="3.5" fill="currentColor" opacity="0.8"/><path d="M16 12 L5 23M18 13 L9 24M15 10 L4 19" stroke="currentColor" strokeWidth="1.4" strokeLinecap="round" opacity="0.65"/></svg>;
    case "orb_pulsar":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="4" fill="currentColor"/><path d="M4 4 L24 24M14 2v24M2 14h24" stroke="currentColor" strokeWidth="1.3" opacity="0.7"/></svg>;
    case "orb_warpgate":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><polygon points="14,3 24,9 24,19 14,25 4,19 4,9" fill="currentColor" opacity="0.18" stroke="currentColor" strokeWidth="1.6"/><circle cx="14" cy="14" r="4.5" fill="none" stroke="currentColor" strokeWidth="1.3"/></svg>;
    case "orb_shipyard":
      return <svg viewBox="0 0 28 28" aria-hidden="true"><rect x="4" y="10" width="20" height="8" rx="1" fill="currentColor" opacity="0.22" stroke="currentColor" strokeWidth="1.5"/><path d="M9 6v16M19 6v16" stroke="currentColor" strokeWidth="1.5"/></svg>;
    default:
      return <svg viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="8" fill="currentColor" opacity="0.22" stroke="currentColor" strokeWidth="1.6" strokeDasharray="3 2"/></svg>;
  }
}

export const AtlasToolRail = memo(function AtlasToolRail({
  canEditMap, sculptMode, activeToolKind, editMode, tool, panelsOpen = true,
  onSelectEditMode, onSelectAtlasTool, onTogglePanels,
}: {
  canEditMap: boolean; sculptMode: boolean; activeToolKind: "builder" | "atlas"; editMode: EditMode;
  tool: Tool; panelsOpen?: boolean; onSelectEditMode: (mode: EditMode) => void;
  onSelectAtlasTool: (t: Tool) => void; onTogglePanels?: () => void;
}) {
  const editItems: Array<{ id: EditMode; label: string; icon: ReactNode }> = [
    { id: "select_obj", label: "Select & Move", icon: <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 3l12 6.5-5.2 1.8L9 16.5 4 3Z" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinejoin="round"/></svg> },
    { id: "place", label: "Place Asset", icon: <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3l6.5 3.8v6.4L10 17l-6.5-3.8V6.8L10 3Z" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinejoin="round"/><path d="M10 10.2V17M10 10.2L3.5 6.8M10 10.2l6.5-3.4" fill="none" stroke="currentColor" strokeWidth="1.4"/></svg> },
    { id: "path", label: "Draw Path", icon: <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3.5 16C6 11 9 13 11.5 9S14.5 5 16.5 4" fill="none" stroke="currentColor" strokeWidth="2.1" strokeLinecap="round"/><circle cx="3.5" cy="16" r="1.8" fill="currentColor"/><circle cx="16.5" cy="4" r="1.8" fill="currentColor"/></svg> },
    { id: "area", label: "Paint / Sculpt Area", icon: <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M13.8 3.2l3 3-7.6 7.6c-.8.8-2 1.2-3.2 1.2H4v-2c0-1.2.4-2.4 1.2-3.2l8.6-6.6Z" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinejoin="round"/></svg> },
    { id: "erase", label: "Erase Object or Stroke", icon: <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M11.5 4.2l4.3 4.3-6.6 6.6H5.4L3.2 12.9l8.3-8.7ZM8.5 15.1h8" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round"/></svg> },
  ];

  const annotationTools = canEditMap ? TOOLS.filter(([id]) => id !== "select") : TOOLS;

  return (
    <aside className="atlas-rail" aria-label="Map editor tool rail">
      {canEditMap ? (
        <div className="atlas-rail__group" role="group" aria-label="Build tools">
          {editItems.map((it) => {
            const active = sculptMode ? (activeToolKind === "builder" && editMode === it.id) : (it.id === "select_obj" && tool === "select");
            return (
              <button
                key={it.id}
                type="button"
                className={`atlas-rail__btn${active ? " is-active" : ""}`}
                title={it.label}
                aria-label={it.label}
                aria-pressed={active}
                onClick={() => onSelectEditMode(it.id)}
              >
                {it.icon}
              </button>
            );
          })}
        </div>
      ) : null}
      {canEditMap ? <span className="atlas-rail__sep" aria-hidden="true" /> : null}
      <div className="atlas-rail__group" role="group" aria-label="Annotation tools">
        {annotationTools.map(([id, name]) => {
          const active = (!sculptMode || activeToolKind === "atlas") && tool === id;
          return (
            <button
              key={id}
              type="button"
              className={`atlas-rail__btn${active ? " is-active" : ""}`}
              title={name}
              aria-label={name}
              aria-pressed={active}
              onClick={() => onSelectAtlasTool(id)}
            >
              <ToolIcon id={id} />
            </button>
          );
        })}
      </div>
      {canEditMap && sculptMode && onTogglePanels ? (
        <>
          <span className="atlas-rail__sep" aria-hidden="true" />
          <button
            type="button"
            className={`atlas-rail__btn${panelsOpen ? " is-active" : ""}`}
            title={panelsOpen ? "Hide panels" : "Show panels"}
            aria-label={panelsOpen ? "Hide panels" : "Show panels"}
            aria-pressed={panelsOpen}
            onClick={onTogglePanels}
          >
            <svg viewBox="0 0 20 20" aria-hidden="true"><rect x="3" y="4" width="14" height="12" rx="1.8" fill="none" stroke="currentColor" strokeWidth="1.5"/><path d="M8 4v12" stroke="currentColor" strokeWidth="1.5"/></svg>
          </button>
        </>
      ) : null}
    </aside>
  );
});

export const AtlasAssetBrowser = memo(function AtlasAssetBrowser({
  preset,
  setting = "fantasy",
  entitlements,
  editMode,
  activeBrush,
  activeVariantId,
  autoCycleVariants = true,
  sculptOps,
  selectedOpId,
  onPickBrush,
  onPickVariant,
  onToggleAutoCycle,
  onSelectOp,
  onDeleteOp,
  onRequestUnlock,
  onClosePanels,
  onSwitchMobileSheet,
}: {
  preset: AtlasBase;
  setting?: WorldSetting;
  entitlements?: AtlasEntitlements;
  editMode: EditMode;
  activeBrush: SculptBrush;
  activeVariantId?: string;
  autoCycleVariants?: boolean;
  sculptOps: SculptOp[];
  selectedOpId: string | null;
  onPickBrush: (def: BuilderToolDef) => void;
  onPickVariant?: (variantIdx: number) => void;
  onToggleAutoCycle?: (enabled: boolean) => void;
  onSelectOp: (id: string | null) => void;
  onDeleteOp: (id: string) => void;
  onRequestUnlock?: (packId: string) => void;
  onClosePanels?: () => void;
  onSwitchMobileSheet?: (sheet: "assets" | "props") => void;
}) {
  const safeSetting: WorldSetting = entitlements && !isSettingUnlocked(entitlements, setting) ? "fantasy" : setting;
  const tools = BUILDER_TOOLS_BY_PRESET[preset] ?? BUILDER_TOOLS_BY_PRESET.world;
  const variantBundle = useMemo(
    () => getAllTier3VariantsForBrush(activeBrush, safeSetting),
    [activeBrush, safeSetting],
  );
  const activeVariants = variantBundle.all;

  const grouped = useMemo(() => {
    const filtered =
      editMode === "place"
        ? tools.filter((t) => t.mode === "asset")
        : editMode === "path"
          ? tools.filter((t) => t.mode === "path")
          : editMode === "area"
            ? tools.filter((t) => t.mode === "area" || t.mode === "room")
            : tools;
    const list = filtered.length ? filtered : tools;
    const map = new Map<string, BuilderToolDef[]>();
    for (const t of list) {
      const arr = map.get(t.category) ?? [];
      arr.push(t);
      map.set(t.category, arr);
    }
    return [...map.entries()];
  }, [tools, editMode]);

  const otherPresetGroups = useMemo(() => {
    if (editMode !== "place") return [] as Array<{ label: string; items: BuilderToolDef[]; locked: boolean; packId: string | null }>;
    const seen = new Set(tools.map((t) => t.id));
    const labels: Record<string, string> = {
      city: "City & Settlements",
      floorplan: "Interiors & Furnishings",
      dungeon: "Dungeon, Cavern & Wilds",
      world: "World & Landmarks",
      orbital: "Space & Orbital",
      planet: "Planetary & Orbital",
    };
    const groups: Array<{ label: string; items: BuilderToolDef[]; locked: boolean; packId: string | null }> = [];
    for (const [pKey, pTools] of Object.entries(BUILDER_TOOLS_BY_PRESET)) {
      if (pKey === preset) continue;
      const locked = Boolean(entitlements && !isPresetUnlocked(entitlements, pKey as AtlasBase));
      const packId = packIdForPreset(pKey as AtlasBase);
      if (locked && !onRequestUnlock) continue;
      const uniqueAssets = pTools.filter((t) => t.mode === "asset" && !seen.has(t.id));
      for (const t of uniqueAssets) seen.add(t.id);
      if (uniqueAssets.length) {
        groups.push({ label: labels[pKey] ?? pKey, items: uniqueAssets, locked, packId });
      }
    }
    return groups;
  }, [preset, tools, editMode, entitlements, onRequestUnlock]);

  const placedList = useMemo(() => groupOutlinerOps(sculptOps), [sculptOps]);

  const labelByKind = useMemo(() => {
    const m = new Map<string, string>();
    for (const t of tools) m.set(t.id, t.label);
    return m;
  }, [tools]);

  return (
    <aside className="atlas-sidebar atlas-sidebar--left" aria-label="Asset and tool browser">
      <div className="atlas-sidebar__head">
        <strong>
          {editMode === "select_obj"
            ? "Placed Objects"
            : editMode === "place"
              ? "Assets"
              : editMode === "path"
                ? "Paths & Strokes"
                : editMode === "area"
                  ? "Areas & Sculpt"
                  : "Eraser"}
        </strong>
        <div className="atlas-sidebar__head-actions">
          <span>{editMode === "select_obj" || editMode === "erase" ? placedList.length : preset}</span>
          {onSwitchMobileSheet ? (
            <button type="button" className="atlas-sidebar__mobile-tab" onClick={() => onSwitchMobileSheet("props")}>Props</button>
          ) : null}
          {onClosePanels ? (
            <button type="button" className="atlas-sidebar__close" aria-label="Hide panels" onClick={onClosePanels}>×</button>
          ) : null}
        </div>
      </div>

      {editMode === "select_obj" || editMode === "erase" ? (
        <div className="atlas-sidebar__body">
          {placedList.length === 0 ? (
            <p className="atlas-sidebar__empty">No placed assets or strokes yet.</p>
          ) : (
            <ul className="atlas-outliner">
              {placedList.map((entry) => {
                const { op } = entry;
                const isSel = Boolean(selectedOpId && (entry.selectId === selectedOpId || entry.opIds.includes(selectedOpId)));
                const baseName = labelByKind.get(op.k) ?? op.k;
                const deleteToken = entry.gid && entry.count > 1 ? `gid:${entry.gid}` : entry.selectId;
                return (
                  <li key={entry.key} className={isSel ? "is-selected" : undefined}>
                    <button type="button" className="atlas-outliner__pick" onClick={() => onSelectOp(entry.selectId)}>
                      <span className="atlas-outliner__ico"><AssetGlyph id={op.k} /></span>
                      <span className="atlas-outliner__name">{entry.count > 1 ? `${baseName} (${entry.count})` : baseName}</span>
                    </button>
                    {deleteToken ? (
                      <button type="button" className="atlas-outliner__del" aria-label={entry.count > 1 ? `Delete ${baseName} stroke` : "Delete item"} title={entry.count > 1 ? "Delete stroke" : "Delete"} onClick={() => onDeleteOp(deleteToken)}>×</button>
                    ) : null}
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      ) : (
        <div className="atlas-sidebar__body">
          {editMode === "place" && activeVariants.length > 1 ? (
            <section className="atlas-cat" aria-label="Asset variations">
              <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: "6px", marginBottom: "6px" }}>
                <h4 className="atlas-cat__title" style={{ margin: 0 }}>Variations ({activeVariants.length})</h4>
                {onToggleAutoCycle ? (
                  <label style={{ display: "inline-flex", alignItems: "center", gap: "4px", fontSize: "11px", cursor: "pointer" }}>
                    <input
                      type="checkbox"
                      checked={autoCycleVariants}
                      onChange={(e) => onToggleAutoCycle(e.target.checked)}
                    />
                    Auto-cycle
                  </label>
                ) : null}
              </div>
              <div className="atlas-asset-grid">
                {activeVariants.map((variant, idx) => {
                  const isActiveVar = variant.id === activeVariantId;
                  return (
                    <button
                      key={variant.id}
                      type="button"
                      className={`atlas-asset-card${isActiveVar ? " is-active" : ""}`}
                      aria-pressed={isActiveVar}
                      onClick={() => onPickVariant?.(idx)}
                    >
                      <span className="atlas-asset-card__thumb">
                        <Tier3MiniThumb assetId={variant.id} />
                      </span>
                      <span className="atlas-asset-card__label">{variant.label}</span>
                    </button>
                  );
                })}
              </div>
            </section>
          ) : null}
          {grouped.map(([cat, items]) => (
            <section key={cat} className="atlas-cat">
              <h4 className="atlas-cat__title">{cat}</h4>
              <div className="atlas-asset-grid">
                {items.map((def) => {
                  const active = activeBrush === def.id;
                  const thumbAssetId = active && activeVariantId ? activeVariantId : defaultTier3AssetForBrush(def.id, safeSetting);
                  return (
                    <button
                      key={def.id}
                      type="button"
                      className={`atlas-asset-card${active ? " is-active" : ""}`}
                      aria-pressed={active}
                      onClick={() => onPickBrush(def)}
                    >
                      <span className="atlas-asset-card__thumb">
                        {thumbAssetId ? <Tier3MiniThumb assetId={thumbAssetId} /> : <AssetGlyph id={def.id} />}
                      </span>
                      <span className="atlas-asset-card__label">{def.label}</span>
                    </button>
                  );
                })}
              </div>
            </section>
          ))}
          {otherPresetGroups.length > 0 ? (
            <div className="atlas-prop-divider" style={{ margin: "10px 0" }} />
          ) : null}
          {otherPresetGroups.map(({ label: groupLabel, items, locked, packId }) => (
            <CollapsiblePresetAssetGroup
              key={`other-${groupLabel}`}
              groupLabel={groupLabel}
              items={items}
              activeBrush={activeBrush}
              activeVariantId={activeVariantId}
              setting={safeSetting}
              locked={locked}
              packId={packId}
              onPickBrush={onPickBrush}
              onRequestUnlock={onRequestUnlock}
            />
          ))}
        </div>
      )}
    </aside>
  );
});

export const AtlasInspectorPanel = memo(function AtlasInspectorPanel({
  preset, editMode, activeDef, radius, rotation, snapGrid, sculptBiome, sculptRaiseBiome,
  sculptPicking, sculptStamp, selectedOp, canUndo, canRedo, hasOps,
  onRadius, onRotation, onSnapGrid, onSculptBiome, onSculptRaiseBiome, onSculptPicking,
  onSculptStamp, onUpdateSelected, onDuplicateSelected, onDeleteSelected, onUndo, onRedo,
  onStartBlank, onResetSeed, onClosePanels, onSwitchMobileSheet,
}: {
  preset: AtlasBase; editMode: EditMode; activeDef: BuilderToolDef; radius: number; rotation: number;
  snapGrid: boolean; sculptBiome: number; sculptRaiseBiome: number; sculptPicking: boolean;
  sculptStamp: StampKind; selectedOp: SculptOp | null; canUndo: boolean; canRedo: boolean; hasOps: boolean;
  onRadius: (r: number) => void; onRotation: (deg: number) => void; onSnapGrid: (next: boolean) => void;
  onSculptBiome: (b: number) => void; onSculptRaiseBiome: (b: number) => void;
  onSculptPicking: (next: boolean) => void; onSculptStamp: (st: StampKind) => void;
  onUpdateSelected: (patch: Partial<SculptOp>) => void; onDuplicateSelected: () => void;
  onDeleteSelected: () => void; onUndo: () => void; onRedo: () => void;
  onStartBlank: () => void; onResetSeed: () => void;
  onClosePanels?: () => void; onSwitchMobileSheet?: (sheet: "assets" | "props") => void;
}) {
  const [draftScale, setDraftScale] = useState<number | null>(null);
  const [draftRot, setDraftRot] = useState<number | null>(null);
  const [prevSelectedOpId, setPrevSelectedOpId] = useState(selectedOp?.id);
  const scaleCommitTimerRef = useRef<number>(0);
  const rotCommitTimerRef = useRef<number>(0);

  // Reset local slider drafts when selection changes
  if (prevSelectedOpId !== selectedOp?.id) {
    setPrevSelectedOpId(selectedOp?.id);
    setDraftScale(null);
    setDraftRot(null);
  }

  useEffect(() => {
    if (scaleCommitTimerRef.current) {
      window.clearTimeout(scaleCommitTimerRef.current);
      scaleCommitTimerRef.current = 0;
    }
    if (rotCommitTimerRef.current) {
      window.clearTimeout(rotCommitTimerRef.current);
      rotCommitTimerRef.current = 0;
    }
  }, [selectedOp?.id]);

  useEffect(() => () => {
    if (scaleCommitTimerRef.current) window.clearTimeout(scaleCommitTimerRef.current);
    if (rotCommitTimerRef.current) window.clearTimeout(rotCommitTimerRef.current);
  }, []);

  const commitDraftScale = (value: number | null) => {
    if (scaleCommitTimerRef.current) {
      window.clearTimeout(scaleCommitTimerRef.current);
      scaleCommitTimerRef.current = 0;
    }
    if (value === null) return;
    setDraftScale(null);
    onUpdateSelected({ r: value / 1000 });
  };

  const commitDraftRot = (value: number | null) => {
    if (rotCommitTimerRef.current) {
      window.clearTimeout(rotCommitTimerRef.current);
      rotCommitTimerRef.current = 0;
    }
    if (value === null) return;
    setDraftRot(null);
    onUpdateSelected({ rot: value % 360 });
  };

  const shownScale = draftScale ?? (selectedOp ? Math.round(selectedOp.r * 1000) : 50);
  const shownRot = draftRot ?? (selectedOp ? Math.round(((((selectedOp.rot || 0) % 360) + 360) % 360) / 45) % 8 * 45 : 0);

  return (
    <aside className="atlas-sidebar atlas-sidebar--right" aria-label="Tool and object properties">
      <div className="atlas-sidebar__head">
        <strong>{selectedOp && editMode === "select_obj" ? "Selected Object" : "Tool Properties"}</strong>
        <div className="atlas-sidebar__head-actions">
          {onSwitchMobileSheet ? (
            <button type="button" className="atlas-sidebar__mobile-tab" onClick={() => onSwitchMobileSheet("assets")}>Assets</button>
          ) : null}
          {onClosePanels ? (
            <button type="button" className="atlas-sidebar__close" aria-label="Hide panels" onClick={onClosePanels}>×</button>
          ) : null}
        </div>
      </div>
      <div className="atlas-sidebar__body">
        {selectedOp && editMode === "select_obj" ? (
          <div className="atlas-prop-group">
            <label className="atlas-prop">
              <span>Scale <b>{shownScale}</b></span>
              <input
                type="range"
                min={10}
                max={140}
                value={shownScale}
                onChange={(e) => {
                  const next = Number(e.target.value);
                  setDraftScale(next);
                  if (scaleCommitTimerRef.current) window.clearTimeout(scaleCommitTimerRef.current);
                  scaleCommitTimerRef.current = window.setTimeout(() => commitDraftScale(next), 260);
                }}
                onPointerUp={() => commitDraftScale(draftScale)}
                onBlur={() => commitDraftScale(draftScale)}
              />
            </label>
            <label className="atlas-prop">
              <span>Rotation <b>{(((Math.round(shownRot) % 360) + 360) % 360)}° {(["S","SE","E","NE","N","NW","W","SW"])[Math.round(((((shownRot) % 360) + 360) % 360) / 45) % 8]}</b></span>
              <input
                type="range"
                min={0}
                max={315}
                step={45}
                value={shownRot}
                onChange={(e) => {
                  const next = Number(e.target.value);
                  setDraftRot(next);
                  if (rotCommitTimerRef.current) window.clearTimeout(rotCommitTimerRef.current);
                  rotCommitTimerRef.current = window.setTimeout(() => commitDraftRot(next), 260);
                }}
                onPointerUp={() => commitDraftRot(draftRot)}
                onBlur={() => commitDraftRot(draftRot)}
              />
            </label>
            <div className="atlas-prop-row">
              <button type="button" className="btn sm" onClick={() => onUpdateSelected({ rot: ((((selectedOp.rot || 0) - 45) % 360) + 360) % 360 })}>−45°</button>
              <button type="button" className="btn sm" onClick={() => onUpdateSelected({ rot: (((selectedOp.rot || 0) + 45) % 360 + 360) % 360 })}>+45°</button>
              <button type="button" className="btn sm" onClick={() => onUpdateSelected({ rot: 0 })}>S</button>
            </div>
            <div className="atlas-prop-row">
              <button type="button" className="btn sm" onClick={onDuplicateSelected}>Duplicate</button>
              <button type="button" className="btn sm atlas-btn-danger" onClick={onDeleteSelected}>Delete</button>
            </div>
          </div>
        ) : (
          <div className="atlas-prop-group">
            <div className="atlas-prop-active">
              <span>Active</span>
              <b>{activeDef.label}</b>
            </div>
            <label className="atlas-prop">
              <span>{activeDef.mode === "path" ? "Width" : "Size"} <b>{Math.round(radius * 1000)}</b></span>
              <input
                type="range"
                min={8}
                max={120}
                value={Math.round(radius * 1000)}
                onChange={(e) => onRadius(Number(e.target.value) / 1000)}
              />
            </label>

            {activeDef.mode === "asset" || activeDef.rotatable ? (
              <>
                <label className="atlas-prop">
                  <span>Rotation <b>{(((rotation % 360) + 360) % 360)}° {(["S","SE","E","NE","N","NW","W","SW"])[Math.round((((rotation % 360) + 360) % 360) / 45) % 8]}</b></span>
                  <input
                    type="range"
                    min={0}
                    max={315}
                    step={45}
                    value={Math.round((((rotation % 360) + 360) % 360) / 45) % 8 * 45}
                    onChange={(e) => onRotation(Number(e.target.value) % 360)}
                  />
                </label>
                <div className="atlas-prop-row">
                  <button type="button" className="btn sm" onClick={() => onRotation((((rotation - 45) % 360) + 360) % 360)}>−45°</button>
                  <button type="button" className="btn sm" onClick={() => onRotation((((rotation + 45) % 360) + 360) % 360)}>+45°</button>
                  <button type="button" className="btn sm" onClick={() => onRotation(0)}>S</button>
                </div>
              </>
            ) : null}

            <label className="atlas-prop-check">
              <input type="checkbox" checked={snapGrid} onChange={(e) => onSnapGrid(e.target.checked)} />
              <span>Snap to grid</span>
            </label>

            {preset === "world" && activeDef.id === "raise" ? (
              <div className="atlas-prop-sub">
                <label className="atlas-prop">
                  <span>Raise Biome</span>
                  <select value={sculptRaiseBiome} onChange={(e) => onSculptRaiseBiome(Number(e.target.value))}>
                    <option value={-1}>Match Nearby</option>
                    {SCULPT_BIOMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                  </select>
                </label>
                <button type="button" className={`btn sm${sculptPicking ? " pri" : ""}`} onClick={() => onSculptPicking(!sculptPicking)}>
                  {sculptPicking ? "Click map..." : "Pick Terrain"}
                </button>
              </div>
            ) : null}

            {preset === "world" && activeDef.id === "biome" ? (
              <div className="atlas-prop-sub">
                <label className="atlas-prop">
                  <span>Biome</span>
                  <select value={sculptBiome} onChange={(e) => onSculptBiome(Number(e.target.value))}>
                    {SCULPT_BIOMES.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                  </select>
                </label>
                <button type="button" className={`btn sm${sculptPicking ? " pri" : ""}`} onClick={() => onSculptPicking(!sculptPicking)}>
                  {sculptPicking ? "Click map..." : "Pick Terrain"}
                </button>
              </div>
            ) : null}

            {preset === "world" && activeDef.id === "stamp" ? (
              <label className="atlas-prop">
                <span>Stamp Style</span>
                <select value={sculptStamp} onChange={(e) => onSculptStamp(e.target.value as StampKind)}>
                  {AUTHOR_STAMP_KINDS.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                </select>
              </label>
            ) : null}
          </div>
        )}

        <div className="atlas-prop-divider" />

        <div className="atlas-prop-group">
          <h4 className="atlas-cat__title">History & Canvas</h4>
          <div className="atlas-prop-row">
            <button type="button" className="btn sm" disabled={!canUndo} onClick={onUndo}>Undo</button>
            <button type="button" className="btn sm" disabled={!canRedo} onClick={onRedo}>Redo</button>
          </div>
          <div className="atlas-prop-row">
            <button type="button" className="btn sm" onClick={onStartBlank}>Start Blank</button>
            <button type="button" className="btn sm" disabled={!hasOps} onClick={onResetSeed}>Reset Seed</button>
          </div>
        </div>
      </div>
    </aside>
  );
});
