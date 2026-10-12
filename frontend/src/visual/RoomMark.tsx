import type { RoomMarkName } from "./types";
import markDesk from "../../../wp-content/themes/kadence-child/assets/room/dist/partials/mark-desk.svg?raw";
import markDoor from "../../../wp-content/themes/kadence-child/assets/room/dist/partials/mark-door.svg?raw";
import markHearth from "../../../wp-content/themes/kadence-child/assets/room/dist/partials/mark-hearth.svg?raw";
import markLamp from "../../../wp-content/themes/kadence-child/assets/room/dist/partials/mark-lamp.svg?raw";
import markShelf from "../../../wp-content/themes/kadence-child/assets/room/dist/partials/mark-shelf.svg?raw";
import markVessel from "../../../wp-content/themes/kadence-child/assets/room/dist/partials/mark-vessel.svg?raw";

const MARKS: Record<RoomMarkName, string> = {
  vessel: markVessel,
  lamp: markLamp,
  shelf: markShelf,
  door: markDoor,
  hearth: markHearth,
  desk: markDesk,
};

/**
 * One Set 4b mark. The SVG is aria-hidden and 64 by 64.
 * Room CSS shows it only while the flag is on. Flag off keeps the motif.
 */
export function RoomMark({ name }: { name: RoomMarkName }) {
  return <span className="hw-room-mark-slot" dangerouslySetInnerHTML={{ __html: MARKS[name] }} />;
}
