import { useRef, useState } from "react";
import { SwatchField, TextAreaField, TextField, ToggleField } from "../../../shared/h3/FieldSet";
import { Inspector } from "../../../shared/h3/Inspector";
import { flattenChapters, linkedTo } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { eventsAtLocation, locationForPin, whenLabel } from "../views/mapLinks";
import { mapMarkerAttrs, markerPoint, swatchOf } from "../views/mapMarkers";
import { LinkRows } from "./LinkRows";

export function MapInspector({ entity }: { entity: EntityRow }) {
  const desk = useDesk();
  const [name, setName] = useState(entity.name);
  const timer = useRef(0);
  function onName(next: string) {
    setName(next);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      void desk.saveEntity({ ...entity, name: next }, false).catch(desk.fail);
    }, 400);
  }
  return (
    <Inspector title={name || "Map"}>
      <TextField label="Name" value={name} onChange={onName} />
      <p className="empty-note">Author only. Readers do not see this map.</p>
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

export function PinInspector({ entity }: { entity: EntityRow }) {
  const desk = useDesk();
  const { entities, links, notes, tree } = desk.payload;
  const chapters = flattenChapters(tree);
  const point = markerPoint(entity);
  const place = locationForPin(links, entities, entity.id);
  const events = place ? eventsAtLocation(links, entities, place.id) : [];
  const chapterRefs = place ? linkedTo(links, "entity", place.id, chapters, entities, notes).filter((ref) => ref.kind === "chapter") : [];
  const locations = entities.filter((row) => row.entity_type === "location" && row.id !== place?.id);
  const eventOptions = entities
    .filter((row) => row.entity_type === "timeline_event" && row.attrs.kind !== "axis_scale" && !events.some((event) => event.id === row.id))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));
  const [name, setName] = useState(entity.name);
  const [summary, setSummary] = useState(entity.summary);

  function save(patch: Partial<{ swatch: string; onTimeline: boolean; x: number; y: number }>) {
    const next = { ...point, ...patch };
    void desk.saveEntity({
      ...entity,
      attrs: mapMarkerAttrs({
        kind: next.kind,
        x: next.x,
        y: next.y,
        points: next.points,
        swatch: next.swatch,
        label: place?.name || entity.attrs.label || "",
        onTimeline: next.onTimeline,
        attrs: entity.attrs,
      }),
    }, false).catch(desk.fail);
  }

  async function choosePlace(id: string) {
    const next = entities.find((row) => row.id === Number(id) && row.entity_type === "location");
    if (!next) return;
    for (const link of links) {
      if (link.link_role === "pin_of" && link.from_kind === "entity" && link.from_id === entity.id) {
        await desk.unlink(link.id);
      }
    }
    await desk.linkPair("entity", entity.id, "entity", next.id, "pin_of");
    await desk.saveEntity({ ...entity, name: next.name }, false);
  }

  return (
    <Inspector
      title={place?.name || entity.name || "Pin"}
      sections={[
        {
          id: "when",
          title: "When",
          children: (
            <>
              {events.length === 0 ? <p className="empty-note">None yet</p> : (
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
              )}
              {place && eventOptions.length > 0 ? (
                <label className="field">
                  <span>Place an event here</span>
                  <select aria-label="Place an event here" value="" onChange={(event) => {
                    const id = Number(event.target.value);
                    if (id) void desk.linkPair("entity", id, "entity", place.id, "placed").catch(desk.fail);
                  }}>
                    <option value="">Event</option>
                    {eventOptions.map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
                  </select>
                </label>
              ) : null}
            </>
          ),
        },
        {
          id: "chapters",
          title: "Chapters",
          children: place ? (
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
          ) : <p className="empty-note">Link a place to see its chapters.</p>,
        },
      ]}
    >
      <form onSubmit={(event) => {
        event.preventDefault();
        void desk.saveEntity({ ...entity, name: name.trim() || entity.name, summary, attrs: { ...entity.attrs, label: name.trim() || entity.name } }, false).catch(desk.fail);
      }}>
        <TextField label={point.kind === "region" ? "Region name" : "Pin name"} value={name} onChange={setName} />
        <TextAreaField label="Details" value={summary} onChange={setSummary} />
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={name === entity.name && summary === entity.summary}>Save details</button>
      </form>
      <ul className="links">
        <li>
          {place ? (
            <button type="button" className="link" onClick={() => desk.openRecord("location", place.id)}>{place.name}</button>
          ) : <span>No place yet</span>}
          <span className="kind">Index location</span>
        </li>
      </ul>
      {locations.length > 0 ? (
        <label className="field">
          <span>Location</span>
          <select aria-label="Location" value={place ? String(place.id) : ""} onChange={(event) => void choosePlace(event.target.value).catch(desk.fail)}>
            <option value="">Choose a place</option>
            {place ? <option value={place.id}>{place.name}</option> : null}
            {locations.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
          </select>
        </label>
      ) : null}
      <div className="field">
        <span>Colour</span>
        <SwatchField value={swatchOf(point.swatch)} onChange={(swatch) => save({ swatch })} />
      </div>
      <ToggleField label="Show on timeline" pressed={point.onTimeline} onChange={(onTimeline) => save({ onTimeline })} />
      <button
        type="button"
        className="hw-sm-btn hw-sm-btn--danger"
        onClick={() => {
          if (!window.confirm(`Delete “${place?.name || entity.name}”?`)) return;
          void desk.deleteEntity(entity.id).catch(desk.fail);
        }}
      >
        {point.kind === "region" ? "Delete region" : "Delete pin"}
      </button>
    </Inspector>
  );
}
