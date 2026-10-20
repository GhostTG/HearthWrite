import { createContext, useContext } from "react";

/** True inside the desk Room library wall (RoomWallLevel). Sections switch to their wall layout. */
export const RoomWallContext = createContext(false);

export function useRoomWall(): boolean {
  return useContext(RoomWallContext);
}
