import type { CommunityEventDTO, CommunityRoomPayload } from "../../types/social";
import { eventWhen, type ManageSection } from "./communityRoomHelpers";

type Props = {
  room: CommunityRoomPayload;
  events: CommunityEventDTO[];
  canManage: boolean;
  onManage: (section?: ManageSection) => void;
};

export function RoomEventsTab({ room, events, canManage, onManage }: Props) {
  return (
    <>
              {canManage && room.permissions?.manage_events ? (
                <button type="button" className="cbtn" onClick={() => onManage("events")}>
                  Create event
                </button>
              ) : null}
              {events.length === 0 ? <p className="h-note">No events yet.</p> : null}
              {events.map((event: CommunityEventDTO) => {
                const when = eventWhen(event.starts_at);
                return (
                  <article key={event.id} className="lib-slab h-card">
                    <h3>{event.title}</h3>
                    <p className="m2f-prsrc">
                      {event.status}
                      {when ? ` · ${when.when}` : event.starts_at ? ` · ${event.starts_at}` : ""}
                      {event.ends_at ? ` → ${event.ends_at}` : ""}
                    </p>
                    {event.description ? <p>{event.description}</p> : null}
                    {event.location_url ? (
                      <a href={event.location_url} target="_blank" rel="noreferrer">
                        Event link
                      </a>
                    ) : null}
                  </article>
                );
              })}
    </>
  );
}
