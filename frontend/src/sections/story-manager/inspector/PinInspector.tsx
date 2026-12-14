import { useState, type Dispatch, type SetStateAction } from "react";
import { Field, SwatchField, TextAreaField, TextField, ToggleField } from "../../../shared/h3/FieldSet";
import { Inspector } from "../../../shared/h3/Inspector";
import { flattenChapters, linkedTo } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { currentMap, eventsForMarker, locationForPin, storyMaps, whenLabel } from "../views/mapLinks";
import { MARKER_NAMES, markerPoint } from "../views/mapMarkers";
import { LinkRows } from "./LinkRows";
import { axisValue, MAX_KEYFRAMES, readKeyframes, resolveMarkerAtTime, type Keyframe, type TemporalDraft } from "../views/atlas/temporal";
import { parsePinPresets, routeDistanceKm, travelEstimates, validHexColor } from "../views/atlas/atlasMeasure";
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
      <button
        type="button"
        className="hw-sm-btn hw-sm-btn--danger"
        onClick={() => {
          if (!window.confirm(`Delete “${entity.name}”?`)) return;
          void desk.deleteEntity(entity.id).catch(desk.fail);
        }}
      >
        Delete map
      </button>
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
  const map = currentMap(entities, desk.entityId, desk.atlasMapId);
  const draft = temporalDraft?.id === entity.id && temporalDraft.frame.t === playhead ? temporalDraft : null;
  const state = playhead !== undefined && !desk.atlasDraft && map?.id === entity.parent_id && map.attrs.temporal_enabled === "1"
    ? resolveMarkerAtTime(entity, playhead, true, draft?.frame)
    : null;
  const frames = state ? readKeyframes(entity.attrs.keyframes) : [];
  const atKeyframe = frames.some(({ t }) => t === playhead);
  const kind = MARKER_NAMES[point.kind];

  function save(patch: Record<string, string>) {
    void desk.saveEntity({ ...entity, attrs: { ...entity.attrs, ...patch } }, false).catch(desk.fail);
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
      const { x, y, swatch, label, hidden } = state;
      next.push({ t: playhead, x, y, swatch, label, hidden });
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
      </ul> : null}
      {locations.length > 0 ? (
        <label className="field">
          <span>Index location</span>
          <select aria-label="Index location" value={place ? String(place.id) : ""} onChange={(event) => void choosePlace(event.target.value).catch(desk.fail)}>
            <option value="">None</option>
            {locations.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
          </select>
        </label>
      ) : null}
      <div className="field">
        <span>Colour</span>
        <SwatchField value={state?.swatch ?? point.swatch} onChange={(swatch) => state ? editFrame({ swatch }) : save({ swatch, custom_color: "" })} />
        <div className="atlas-custom-color">
          <input
            type="color"
            aria-label="Custom marker colour"
            value={validHexColor(entity.attrs.custom_color) || "#b85c3a"}
            onChange={(event) => save({ custom_color: event.target.value })}
          />
          {map && validHexColor(entity.attrs.custom_color) ? (
            <button
              type="button"
              className="hw-sm-btn"
              onClick={() => {
                const hex = validHexColor(entity.attrs.custom_color);
                if (!hex) return;
                const next = [...new Set([...parsePinPresets(map.attrs.pin_presets), hex])].slice(0, 12);
                void desk.saveEntity({ ...map, attrs: { ...map.attrs, pin_presets: next.join(",") } }, false).catch(desk.fail);
              }}
            >
              Save preset
            </button>
          ) : null}
          {validHexColor(entity.attrs.custom_color) ? (
            <button type="button" className="hw-sm-btn" onClick={() => save({ custom_color: "" })}>Reset</button>
          ) : null}
        </div>
        {map && parsePinPresets(map.attrs.pin_presets).length > 0 ? (
          <div className="atlas-pin-presets" role="group" aria-label="Saved colour presets">
            {parsePinPresets(map.attrs.pin_presets).map((hex) => (
              <button
                key={hex}
                type="button"
                className="atlas-preset-dot"
                aria-label={`Use preset ${hex}`}
                style={{ backgroundColor: hex }}
                onClick={() => save({ custom_color: hex })}
              />
            ))}
          </div>
        ) : null}
      </div>
      {point.kind === "route" ? (() => {
        const km = routeDistanceKm(point.points, Number(map?.attrs.scale_km || 1000) || 1000);
        const est = travelEstimates(km);
        return (
          <>
            <div className="field atlas-measure-box">
              <span>Distance &amp; travel</span>
              <strong>{km.toLocaleString()} km</strong>
              <small>Foot {est.footDays}d · Horse {est.horseDays}d · Ship {est.shipDays}d</small>
            </div>
            <label className="field">
              <span>Style</span>
              <select aria-label="Style" value={entity.attrs.style === "dashed" ? "dashed" : "solid"} onChange={(event) => save({ style: event.target.value })}>
                <option value="solid">Solid</option><option value="dashed">Dashed</option>
              </select>
            </label>
          </>
        );
      })() : state && point.kind === "pin" ? <ToggleField label="Include in trails" pressed={point.onTimeline} onChange={(onTimeline) => save({ on_timeline: onTimeline ? "1" : "0" })} /> : null}
      <ChildMaps parentId={entity.parent_id} portalId={entity.id} />
      <button
        type="button"
        className="hw-sm-btn hw-sm-btn--danger"
        onClick={() => {
          if (!window.confirm(`Delete “${entity.name}”?`)) return;
          void desk.deleteEntity(entity.id).catch(desk.fail);
        }}
      >
        Delete {kind.toLowerCase()}
      </button>
    </Inspector>
  );
}
