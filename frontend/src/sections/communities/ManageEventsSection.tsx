import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Text } from "../../primitives/Text";
import type { CommunityEventDTO } from "../../types/social";
import type { CommunityManageState } from "./useCommunityManage";

type Props = { events: CommunityEventDTO[]; m: CommunityManageState };

export function ManageEventsSection({ events, m }: Props) {
  const { busy, eventTitle, setEventTitle, eventDesc, setEventDesc, eventStarts, setEventStarts, eventEnds, setEventEnds, eventUrl, setEventUrl, saveEvent, setEventStatus } = m;
  return (
    <Stack gap="md" className="hw-communities-app__manage-section">
      <Stack gap="sm">
        <input
          value={eventTitle}
          onChange={(e) => setEventTitle(e.target.value)}
          placeholder="Event title"
        />
        <textarea
          value={eventDesc}
          onChange={(e) => setEventDesc(e.target.value)}
          rows={2}
          placeholder="Description"
        />
        <label>
          Starts
          <input type="datetime-local" value={eventStarts} onChange={(e) => setEventStarts(e.target.value)} />
        </label>
        <label>
          Ends (optional)
          <input type="datetime-local" value={eventEnds} onChange={(e) => setEventEnds(e.target.value)} />
        </label>
        <input
          value={eventUrl}
          onChange={(e) => setEventUrl(e.target.value)}
          placeholder="Location or link (optional)"
        />
        <Button variant="primary" size="small" disabled={busy} onClick={() => void saveEvent()}>
          Create event
        </Button>
      </Stack>
      {events.length === 0 ? (
        <Text variant="meta" as="p">
          No events yet.
        </Text>
      ) : (
        events.map((ev) => (
          <div key={ev.id} className="hw-communities-app__manage-item">
            <div>
              <strong>{ev.title}</strong>
              <em>{ev.status}</em>
              <p>{ev.starts_at}{ev.ends_at ? ` → ${ev.ends_at}` : ""}</p>
              {ev.description ? <p>{ev.description}</p> : null}
            </div>
            <Cluster gap="sm">
              {ev.status === "scheduled" ? (
                <>
                  <Button variant="ghost" size="small" disabled={busy} onClick={() => void setEventStatus(ev, "ended")}>
                    Mark ended
                  </Button>
                  <Button variant="ghost" size="small" disabled={busy} onClick={() => void setEventStatus(ev, "cancelled")}>
                    Cancel
                  </Button>
                </>
              ) : (
                <Button variant="ghost" size="small" disabled={busy} onClick={() => void setEventStatus(ev, "scheduled")}>
                  Restore
                </Button>
              )}
            </Cluster>
          </div>
        ))
      )}
    </Stack>
  );
}
