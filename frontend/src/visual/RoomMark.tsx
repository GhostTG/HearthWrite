import type { RoomMarkName } from "./types";

/**
 * The room mark sprites were retired with the room flag.
 * Callers still pass a name; nothing is painted.
 */
export function RoomMark({ name }: { name: RoomMarkName }) {
  void name;
  return null;
}
