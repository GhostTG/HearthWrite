import { useDesk } from "../deskContext";
import type { EntityRow, StoryLink } from "../types";
import { eventsAtLocation, pinsForLocation, whenLabel } from "../views/mapLinks";
import { LinkPicker } from "./LinkRows";

export function LocationPins({ entityId, links, entities }: { entityId: number; links: StoryLink[]; entities: EntityRow[] }) {
  const desk = useDesk();
  const pins = pinsForLocation(links, entities, entityId);
  if (pins.length === 0) return <p className="empty-note">None yet</p>;
  return (
    <ul className="links">
      {pins.map((pin) => (
        <li key={pin.id}>
          <button type="button" className="link" onClick={() => desk.goMode("map", { entityId: pin.id, railTab: "codex" })}>{pin.name}</button>
          <span className="kind">Pin</span>
        </li>
      ))}
    </ul>
  );
}

export function LocationEvents({
  entityId,
  links,
  entities,
  onLink,
}: {
  entityId: number;
  links: StoryLink[];
  entities: EntityRow[];
  onLink: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => void;
}) {
  const desk = useDesk();
  const events = eventsAtLocation(links, entities, entityId);
  const options = entities
    .filter((row) => row.entity_type === "timeline_event" && row.attrs.kind !== "axis_scale")
    .filter((row) => !events.some((event) => event.id === row.id))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));
  return (
    <>
      {events.length === 0 ? <p className="empty-note">None yet</p> : (
        <ul className="links">
          {events.map((row) => (
            <li key={row.id}>
              <button type="button" className="link" onClick={() => desk.goMode("timeline", { entityId: row.id, railTab: "codex" })}>{row.name}</button>
              {whenLabel(row) ? <span className="kind">{whenLabel(row)}</span> : null}
            </li>
          ))}
        </ul>
      )}
      <LinkPicker label="Place an event here" options={options} onPick={(id) => onLink("entity", Number(id), "entity", entityId, "placed")} />
    </>
  );
}
