import { useCallback, useEffect, useMemo, useRef, useState, type Dispatch, type SetStateAction } from "react";
import { Field, SwatchField, TextAreaField, TextField, ToggleField } from "../../../shared/h3/FieldSet";
import { Inspector } from "../../../shared/h3/Inspector";
import { flattenChapters, linkedTo } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { currentMap, eventsForMarker, locationForPin, storyMaps, whenLabel } from "../views/mapLinks";
import {
  LABEL_FONT_SIZES, LABEL_FONT_STYLES, MARKER_NAMES, markerPoint, PIN_ICONS, ROUTE_LINE_STYLES,
} from "../views/mapMarkers";
import { PinGlyph } from "../views/atlas/atlasSurfaceShared";
import { LinkRows } from "./LinkRows";
import { axisValue, MAX_KEYFRAMES, readKeyframes, resolveMarkerAtTime, type Keyframe, type TemporalDraft } from "../views/atlas/temporal";
import { parsePinPresets, routeTravelSummary, validHexColor } from "../views/atlas/atlasMeasure";
import { flattenStoryChapters, markerMentionToken } from "../views/atlas/atlasReaderPreview";
import { presetOf, styleOf, worldClimateOf, worldSeaLevelOf, type WorldStyle } from "../views/atlas/presets";
import { applySculptOps, parseSculptOps } from "../views/atlas/worldSculpt";
import { getCachedWorldSim } from "../views/atlas/worldWorkerClient";
import { ColorWheelPicker } from "../views/atlas/ColorWheelPicker";
import { tick } from "../views/chronology";

function ChildMaps({ parentId, portalId }: { parentId: number; portalId?: number }) {
  const desk = useDesk();
  const children = storyMaps(desk.payload.entities).filter((row) => row.parent_id === parentId
    && (!portalId || Number(row.attrs.portal_id) === portalId));
  return (
    <div className="field">
      <span>Child maps</span>
      {children.map((row) => <button type="button" key={row.id} className="hw-sm-btn" onClick={() => {
        if (desk.mode !== "map") desk.goMode("map");
        desk.openRecord("map", row.id);
        desk.patch({ atlasDraft: null });
      }}>Open {row.name}</button>)}
      <button type="button" className="hw-sm-btn" onClick={() => {
        if (desk.mode !== "map") desk.goMode("map");
        desk.patch({ atlasDraft: { parentId, portalId } });
      }}>New Child Map</button>
    </div>
  );
}

export function MapInspector({ entity }: { entity: EntityRow }) {
  const desk = useDesk();
  const [name, setName] = useState(entity.name);
  const [scaleKm, setScaleKm] = useState(entity.attrs.scale_km || "1000");
  const [confirmDelete, setConfirmDelete] = useState(false);
  return (
    <Inspector title={name || "Map"} badge="Map">
      <form onSubmit={(event) => {
        event.preventDefault();
        const km = Math.max(1, Math.min(1000000, Number(scaleKm) || 1000));
        if (name.trim()) {
          void desk.saveEntity({
            ...entity,
            name: name.trim(),
            attrs: { ...entity.attrs, scale_km: String(km) },
          }, false).catch(desk.fail);
        }
      }}>
        <TextField label="Name" value={name} onChange={setName} />
        <Field label="Map width (km)">
          <input type="number" min={1} max={1000000} value={scaleKm} onChange={(e) => setScaleKm(e.target.value)} />
        </Field>
        <button
          type="submit"
          className="hw-sm-btn hw-sm-btn--primary"
          disabled={!name.trim() || (name.trim() === entity.name && scaleKm === (entity.attrs.scale_km || "1000"))}
        >
          Save map
        </button>
      </form>
      <ChildMaps parentId={entity.id} />
      {confirmDelete ? (
        <div className="atlas-prop-row" role="group" aria-label={`Confirm delete ${entity.name}`}>
          <button
            type="button"
            className="hw-sm-btn hw-sm-btn--danger"
            onClick={() => {
              setConfirmDelete(false);
              void desk.deleteEntity(entity.id).catch(desk.fail);
            }}
          >
            Confirm delete
          </button>
          <button type="button" className="hw-sm-btn" onClick={() => setConfirmDelete(false)}>Cancel</button>
        </div>
      ) : (
        <button
          type="button"
          className="hw-sm-btn hw-sm-btn--danger"
          onClick={() => setConfirmDelete(true)}
        >
          Delete map
        </button>
      )}
    </Inspector>
  );
}

export function PinInspector({ entity, playhead, temporalDraft, onDraft }: {
  entity: EntityRow; playhead?: number; temporalDraft: TemporalDraft | null;
  onDraft: Dispatch<SetStateAction<TemporalDraft | null>>;
}) {
  const desk = useDesk();
  const { entities, links, notes, tree } = desk.payload;
  const chapters = flattenChapters(tree);
  const point = markerPoint(entity);
  const place = locationForPin(links, entities, entity.id);
  const events = eventsForMarker(links, entities, entity.id, place?.id);
  const chapterRefs = place ? linkedTo(links, "entity", place.id, chapters, entities, notes).filter((ref) => ref.kind === "chapter") : [];
  const locations = entities.filter((row) => row.entity_type === "location");
  const eventOptions = entities
    .filter((row) => row.entity_type === "timeline_event" && row.attrs.kind !== "axis_scale" && !events.some((event) => event.id === row.id))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));
  const [name, setName] = useState(entity.name);
  const [summary, setSummary] = useState(entity.summary);
  const [start, setStart] = useState(entity.attrs.lifespan_start || "");
  const [end, setEnd] = useState(entity.attrs.lifespan_end || "");
  const [busy, setBusy] = useState(false);
  const [confirmDelete, setConfirmDelete] = useState(false);
  const [copiedMention, setCopiedMention] = useState(false);
  const [draftRotation, setDraftRotation] = useState<number | null>(null);
  const [draftCurve, setDraftCurve] = useState<number | null>(null);
  const orderedChapters = useMemo(() => flattenStoryChapters(tree), [tree]);
  const entityRef = useRef(entity);
  const deskRef = useRef(desk);
  const pendingPatchRef = useRef<Record<string, string> | null>(null);
  const saveTimerRef = useRef<number>(0);

  useEffect(() => {
    entityRef.current = entity;
    deskRef.current = desk;
  });

  const flushDebouncedSave = useCallback(() => {
    if (saveTimerRef.current) {
      window.clearTimeout(saveTimerRef.current);
      saveTimerRef.current = 0;
    }
    const patch = pendingPatchRef.current;
    if (!patch) return;
    pendingPatchRef.current = null;
    const target = entityRef.current;
    const d = deskRef.current;
    void d.saveEntity({ ...target, attrs: { ...target.attrs, ...patch } }, false).catch(d.fail);
  }, []);

  useEffect(() => () => flushDebouncedSave(), [flushDebouncedSave]);

  const map = currentMap(entities, desk.entityId, desk.atlasMapId);
  const routeSim = useMemo(() => {
    if (point.kind !== "route" || !map || presetOf(map.attrs) !== "world") return null;
    const base = getCachedWorldSim(
      map.attrs.seed || String(map.id),
      styleOf(map.attrs.map_style, "world") as WorldStyle,
      worldClimateOf(map.attrs.climate),
      worldSeaLevelOf(map.attrs.sea_level),
    );
    if (!base) return null;
    const ops = parseSculptOps(map.attrs.sculpt_ops);
    return ops.length ? applySculptOps(base, ops) : base;
  }, [point.kind, map]);
  const kind = MARKER_NAMES[point.kind];
  const mentionToken = markerMentionToken(entity.attrs.label || entity.name || kind, entity.id);
  const revealVal = entity.attrs.reveal_chapter || "";
  const revealNum = Number(revealVal);
  const hasCustomReveal = Boolean(revealVal && Number.isFinite(revealNum) && revealNum > 0 && !orderedChapters.some((ch) => ch.order === Math.trunc(revealNum)));
  const draft = temporalDraft?.id === entity.id && temporalDraft.frame.t === playhead ? temporalDraft : null;
  const state = playhead !== undefined && !desk.atlasDraft && map?.id === entity.parent_id && map.attrs.temporal_enabled === "1"
    ? resolveMarkerAtTime(entity, playhead, true, draft?.frame)
    : null;
  const frames = state ? readKeyframes(entity.attrs.keyframes) : [];
  const atKeyframe = frames.some(({ t }) => t === playhead);

  function save(patch: Record<string, string>) {
    if (saveTimerRef.current) {
      window.clearTimeout(saveTimerRef.current);
      saveTimerRef.current = 0;
    }
    const merged = { ...(pendingPatchRef.current ?? {}), ...patch };
    pendingPatchRef.current = null;
    void desk.saveEntity({ ...entity, attrs: { ...entity.attrs, ...merged } }, false).catch(desk.fail);
  }

  function saveDebounced(patch: Record<string, string>) {
    pendingPatchRef.current = { ...(pendingPatchRef.current ?? {}), ...patch };
    if (saveTimerRef.current) window.clearTimeout(saveTimerRef.current);
    saveTimerRef.current = window.setTimeout(() => flushDebouncedSave(), 250);
  }

  function editFrame(patch: Partial<Keyframe>) {
    if (playhead === undefined) return;
    onDraft((previous) => ({
      id: entity.id,
      frame: { ...(previous?.id === entity.id && previous.frame.t === playhead ? previous.frame : {}), ...patch, t: playhead },
    }));
  }

  async function saveTemporal(patch: Record<string, string>, clearDraft = false) {
    setBusy(true);
    try {
      const saved = await desk.saveEntity({ ...entity, attrs: { ...entity.attrs, ...patch } }, false);
      if (!saved) throw new Error("Temporal state could not be saved.");
      if (clearDraft) onDraft((current) => current === draft ? null : current);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }

  function saveFrame(remove: boolean) {
    if (!state || playhead === undefined) return;
    const next = frames.filter((frame) => frame.t !== playhead);
    if (!remove) {
      if (next.length >= MAX_KEYFRAMES) {
        desk.fail(new Error(`A marker can have up to ${MAX_KEYFRAMES} keyframes.`));
        return;
      }
      const { x, y, swatch, label, hidden, points } = state;
      next.push({
        t: playhead,
        x,
        y,
        swatch,
        label,
        hidden,
        ...(point.kind === "region" && points.length >= 3 ? { points } : {}),
      });
    }
    void saveTemporal({ keyframes: JSON.stringify(next.sort((a, b) => a.t - b.t)) }, true);
  }

  async function choosePlace(id: string) {
    const next = locations.find((row) => row.id === Number(id));
    if (id && !next) return;
    for (const link of links) {
      if (link.link_role === "pin_of" && link.from_kind === "entity" && link.from_id === entity.id) {
        await desk.unlink(link.id);
      }
    }
    if (next) await desk.linkPair("entity", entity.id, "entity", next.id, "pin_of");
  }

  async function promoteToStoryBible() {
    if (busy || place) return;
    setBusy(true);
    try {
      const labelName = (name.trim() || entity.name || "Untitled Location").slice(0, 120);
      const mapName = map?.name ? `Mapped on ${map.name}` : "Mapped location";
      const geoSummary = summary.trim() || `${mapName} (${Math.round(point.x)}%, ${Math.round(point.y)}%).`;
      const created = await desk.saveEntity({
        entity_type: "location",
        name: labelName,
        summary: geoSummary,
        attrs: {
          source_map_id: String(entity.parent_id || ""),
          source_marker_kind: point.kind,
        },
      }, false);
      if (created?.id) {
        await desk.linkPair("entity", entity.id, "entity", created.id, "pin_of");
      }
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Inspector
      title={entity.name || kind}
      badge={kind}
      sections={[
        ...(state && playhead !== undefined ? [{
          id: "temporal",
          title: "Temporal State",
          children: (
            <>
              <form onSubmit={(event) => {
                event.preventDefault();
                const from = axisValue(start);
                const to = axisValue(end);
                if ((start && from === undefined) || (end && to === undefined) || (from ?? 0) > (to ?? 100)) {
                  desk.fail(new Error("Lifespan must be an ordered range from T0 to T100."));
                  return;
                }
                void saveTemporal({ lifespan_start: from === undefined ? "" : String(from), lifespan_end: to === undefined ? "" : String(to) });
              }}>
                <Field label="Lifespan start"><input type="number" min={0} max={axisValue(end) ?? 100} step={0.1}
                  value={start} onChange={(event) => setStart(event.target.value)} /></Field>
                <Field label="Lifespan end"><input type="number" min={axisValue(start) ?? 0} max={100} step={0.1}
                  value={end} onChange={(event) => setEnd(event.target.value)} /></Field>
                <button type="submit" className="hw-sm-btn" disabled={busy || (start === (entity.attrs.lifespan_start || "") && end === (entity.attrs.lifespan_end || ""))}>Save lifespan</button>
              </form>
              <Field label="Keyframe label"><input maxLength={80} value={state.label} onChange={(event) => editFrame({ label: event.target.value })} /></Field>
              <ToggleField label="Hidden at keyframe" pressed={state.hidden} onChange={(hidden) => editFrame({ hidden })} />
              <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={busy} onClick={() => saveFrame(false)}>Save Keyframe at {tick(playhead)}</button>
              {atKeyframe ? <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => saveFrame(true)}>Remove Keyframe at {tick(playhead)}</button> : null}
            </>
          ),
        }] : []),
        {
          id: "when",
          title: "Linked events",
          children: (
            <>
              {events.length > 0 ? (
                <ul className="links">
                  {events.map((row) => (
                    <li key={row.id}>
                      <button type="button" className="link" onClick={() => desk.goMode("timeline", { entityId: row.id, railTab: "codex" })}>
                        {row.name}
                      </button>
                      {whenLabel(row) ? <span className="kind">{whenLabel(row)}</span> : null}
                    </li>
                  ))}
                </ul>
              ) : null}
              {eventOptions.length > 0 ? (
                <label className="field">
                  <span>Link event</span>
                  <select aria-label="Link event" value="" onChange={(event) => {
                    const id = Number(event.target.value);
                    if (id) void desk.linkPair("entity", id, "entity", entity.id, "placed").catch(desk.fail);
                  }}>
                    <option value="">Event</option>
                    {eventOptions.map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
                  </select>
                </label>
              ) : null}
            </>
          ),
        },
        ...(place && chapterRefs.length ? [{
          id: "chapters",
          title: "Chapters",
          children: (
            <LinkRows
              ownerKind="entity"
              ownerId={place.id}
              items={chapterRefs.map((ref) => ({
                key: `chapter-${ref.id}`,
                label: ref.title,
                kind: ref.role === "appears" ? "Appears" : "Linked",
                mention: ref.role === "appears",
                openKind: "chapter",
                openId: ref.id,
                linkKind: "chapter",
              }))}
              links={links}
              onOpen={(kind, id) => {
                if (kind === "chapter") void desk.openChapter(id, { keepMode: true }).catch(desk.fail);
                else desk.openRecord(kind, id);
              }}
              onUnlink={(id) => void desk.unlink(id).catch(desk.fail)}
            />
          ),
        }] : []),
      ]}
    >
      <form onSubmit={(event) => {
        event.preventDefault();
        void desk.saveEntity({ ...entity, name: name.trim() || entity.name, summary, attrs: { ...entity.attrs, label: name.trim() || entity.name } }, false).catch(desk.fail);
      }}>
        <TextField label={`${kind} name`} value={name} onChange={setName} />
        <TextAreaField label="Summary" value={summary} onChange={setSummary} />
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={name === entity.name && summary === entity.summary}>Save details</button>
      </form>
      {place ? <ul className="links">
        <li>
          <button type="button" className="link" onClick={() => desk.openRecord("location", place.id)}>Open {place.name} in Index</button>
        </li>
      </ul> : (
        <div className="field">
          <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => void promoteToStoryBible()}>
            Promote to Story Bible
          </button>
        </div>
      )}
      {locations.length > 0 ? (
        <label className="field">
          <span>Index location</span>
          <select aria-label="Index location" value={place ? String(place.id) : ""} onChange={(event) => void choosePlace(event.target.value).catch(desk.fail)}>
            <option value="">None</option>
            {locations.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
          </select>
        </label>
      ) : null}
      <label className="field">
        <span>Reveal at chapter</span>
        <select
          aria-label="Reveal at chapter"
          value={revealVal}
          onChange={(event) => save({ reveal_chapter: event.target.value })}
        >
          <option value="">Always visible</option>
          {orderedChapters.map((ch) => (
            <option key={ch.id} value={String(ch.order)}>Ch. {ch.order} — {ch.title}</option>
          ))}
          {hasCustomReveal ? <option value={revealVal}>Ch. {Math.trunc(revealNum)}</option> : null}
        </select>
      </label>
      <div className="field">
        <span>Chapter mention</span>
        <div className="atlas-prop-row" style={{ display: "flex", alignItems: "center", gap: "6px" }}>
          <code style={{ flex: 1, overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap", fontSize: "0.75rem", padding: "4px 6px", borderRadius: "var(--r-sm)", background: "var(--well)", border: "1px solid var(--cline)" }}>
            {mentionToken}
          </code>
          <button
            type="button"
            className="hw-sm-btn"
            aria-label="Copy chapter mention"
            onClick={() => {
              void navigator.clipboard?.writeText(mentionToken).then(() => {
                setCopiedMention(true);
                window.setTimeout(() => setCopiedMention(false), 1400);
              }).catch(() => undefined);
            }}
          >
            {copiedMention ? "Copied" : "Copy"}
          </button>
        </div>
      </div>
      {point.kind === "pin" ? (
        <div className="field">
          <span>Icon</span>
          <div className="atlas-icon-grid" role="group" aria-label="Pin icon">
            {PIN_ICONS.map(({ id, label: iconLabel }) => (
              <button
                key={id}
                type="button"
                className={`atlas-icon-btn${point.icon === id ? " is-active" : ""}`}
                aria-pressed={point.icon === id}
                aria-label={iconLabel}
                title={iconLabel}
                onClick={() => save({ icon: id })}
              >
                <PinGlyph icon={id} />
              </button>
            ))}
          </div>
        </div>
      ) : null}
      <div className="field">
        <span>Colour</span>
        <SwatchField value={state?.swatch ?? point.swatch} onChange={(swatch) => state ? editFrame({ swatch }) : save({ swatch, custom_color: "", color: "" })} />
        <ColorWheelPicker
          value={entity.attrs.custom_color || entity.attrs.color || ""}
          presets={map ? parsePinPresets(map.attrs.pin_presets) : []}
          onChange={(hex) => save({ custom_color: hex, color: hex })}
          onSavePreset={map ? (hex) => {
            const valid = validHexColor(hex);
            if (!valid) return;
            const next = [...new Set([...parsePinPresets(map.attrs.pin_presets), valid])].slice(0, 12);
            void desk.saveEntity({ ...map, attrs: { ...map.attrs, pin_presets: next.join(",") } }, false).catch(desk.fail);
          } : undefined}
          onReset={() => save({ custom_color: "", color: "" })}
        />
      </div>
      {point.kind === "route" ? (() => {
        const widthKm = Number(map?.attrs.scale_km || map?.attrs.width_km || 1000) || 1000;
        const est = routeTravelSummary(point.points, widthKm, routeSim);
        const isSpace = map?.attrs.map_setting === "scifi" || map?.attrs.preset === "orbital" || map?.attrs.preset === "planet";
        return (
          <>
            <div className="field atlas-measure-box">
              <span>Distance &amp; travel</span>
              <strong>{est.distanceKm.toLocaleString()} km</strong>
              <small>
                Foot {est.footDays}d · Horse {est.horseDays}d · Ship {est.shipDays}d
                {isSpace ? ` · FTL ${est.ftlHours}h` : ""}
              </small>
              {est.terrainSampled ? (
                <small>Mtn {est.mountainPct}% · Forest {est.forestPct}% · Water {est.waterPct}%</small>
              ) : null}
              {est.warning ? <small style={{ color: "var(--bad)" }}>{est.warning}</small> : null}
            </div>
            <div className="field">
              <span>Path</span>
              <div className="seg atlas-seg-full" role="group" aria-label="Route path">
                <button type="button" className={point.curve ? "on" : undefined} aria-pressed={point.curve} onClick={() => save({ curve: "1" })}>Curved</button>
                <button type="button" className={!point.curve ? "on" : undefined} aria-pressed={!point.curve} onClick={() => save({ curve: "0" })}>Straight</button>
              </div>
            </div>
            <div className="field">
              <span>Line style</span>
              <div className="seg atlas-seg-full" role="group" aria-label="Line style">
                {ROUTE_LINE_STYLES.map(({ id, label: styleLabel }) => (
                  <button
                    key={id}
                    type="button"
                    className={point.lineStyle === id ? "on" : undefined}
                    aria-pressed={point.lineStyle === id}
                    onClick={() => save({ line_style: id, style: id === "dashed" ? "dashed" : "solid" })}
                  >
                    {styleLabel}
                  </button>
                ))}
              </div>
            </div>
          </>
        );
      })() : point.kind === "label" ? (
        <>
          <div className="field">
            <span>Size</span>
            <div className="seg atlas-seg-full" role="group" aria-label="Label size">
              {LABEL_FONT_SIZES.map(({ id, label: sizeLabel }) => (
                <button
                  key={id}
                  type="button"
                  className={point.fontSize === id ? "on" : undefined}
                  aria-pressed={point.fontSize === id}
                  onClick={() => save({ font_size: id })}
                >
                  {sizeLabel}
                </button>
              ))}
            </div>
          </div>
          <div className="field">
            <span>Style</span>
            <div className="seg atlas-seg-full" role="group" aria-label="Label style">
              {LABEL_FONT_STYLES.map(({ id, label: styleLabel }) => (
                <button
                  key={id}
                  type="button"
                  className={point.fontStyle === id ? "on" : undefined}
                  aria-pressed={point.fontStyle === id}
                  onClick={() => save({ font_style: id })}
                >
                  {styleLabel}
                </button>
              ))}
            </div>
          </div>
          <div className="field">
            <span className="atlas-rot-head">
              <span>Rotation</span>
              <strong>{draftRotation ?? point.rotation}°</strong>
              {(draftRotation ?? point.rotation) !== 0 ? (
                <button type="button" className="hw-sm-textbtn" onClick={() => { setDraftRotation(null); save({ rotation: "0" }); }}>Reset</button>
              ) : null}
            </span>
            <input
              className="atlas-rot-slider"
              type="range"
              aria-label="Label rotation"
              min={-45}
              max={45}
              step={1}
              value={draftRotation ?? point.rotation}
              onChange={(event) => {
                const next = Number(event.target.value);
                setDraftRotation(next);
                saveDebounced({ rotation: String(next) });
              }}
              onPointerUp={() => { flushDebouncedSave(); setDraftRotation(null); }}
              onBlur={() => { flushDebouncedSave(); setDraftRotation(null); }}
            />
          </div>
          <div className="field">
            <span className="atlas-rot-head">
              <span>Arc curve</span>
              <strong>{Math.round((draftCurve ?? point.labelCurve) * 100)}%</strong>
              {(draftCurve ?? point.labelCurve) !== 0 ? (
                <button type="button" className="hw-sm-textbtn" onClick={() => { setDraftCurve(null); save({ label_curve: "0" }); }}>Reset</button>
              ) : null}
            </span>
            <input
              className="atlas-rot-slider"
              type="range"
              aria-label="Label arc curve"
              min={-1}
              max={1}
              step={0.05}
              value={draftCurve ?? point.labelCurve}
              onChange={(event) => {
                const next = Number(event.target.value);
                setDraftCurve(next);
                saveDebounced({ label_curve: String(next) });
              }}
              onPointerUp={() => { flushDebouncedSave(); setDraftCurve(null); }}
              onBlur={() => { flushDebouncedSave(); setDraftCurve(null); }}
            />
          </div>
        </>
      ) : state && point.kind === "pin" ? <ToggleField label="Include in trails" pressed={point.onTimeline} onChange={(onTimeline) => save({ on_timeline: onTimeline ? "1" : "0" })} /> : null}
      <ChildMaps parentId={entity.parent_id} portalId={entity.id} />
      {confirmDelete ? (
        <div className="atlas-prop-row" role="group" aria-label={`Confirm delete ${entity.name}`}>
          <button
            type="button"
            className="hw-sm-btn hw-sm-btn--danger"
            onClick={() => {
              setConfirmDelete(false);
              void desk.deleteEntity(entity.id).catch(desk.fail);
            }}
          >
            Confirm delete
          </button>
          <button type="button" className="hw-sm-btn" onClick={() => setConfirmDelete(false)}>Cancel</button>
        </div>
      ) : (
        <button
          type="button"
          className="hw-sm-btn hw-sm-btn--danger"
          onClick={() => setConfirmDelete(true)}
        >
          Delete {kind.toLowerCase()}
        </button>
      )}
    </Inspector>
  );
}
