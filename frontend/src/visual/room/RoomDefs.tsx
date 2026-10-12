import { useSyncExternalStore } from "react";
import hwDefsSvg from "../../../../wp-content/themes/kadence-child/assets/room/dist/hw-defs.svg?raw";

function roomFlagOn(): boolean {
  return document.documentElement.getAttribute("data-hw-room") === "1";
}

function subscribeRoomFlag(onStoreChange: () => void): () => void {
  const observer = new MutationObserver(onStoreChange);
  observer.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ["data-hw-room"],
  });
  return () => observer.disconnect();
}

/**
 * True only while the Room flag is on. The server snapshot stays off.
 * Shared with the story so paper shapes follow the same gate as the sprite.
 */
// The hook and the component are one flag-gated module. A second file would be a second entry.
// eslint-disable-next-line react-refresh/only-export-components
export function useHwRoomFlag(): boolean {
  return useSyncExternalStore(subscribeRoomFlag, roomFlagOn, () => false);
}

/**
 * The shared hw-defs sprite, once, and only on the flag-on path.
 * Paper partials and other Room SVG reference these ids. Do not mount a second copy.
 */
export function RoomDefs() {
  const on = useHwRoomFlag();
  if (!on) return null;
  // The sprite is already 0×0 and aria-hidden. display:none would drop the filter ids.
  return <span className="hw-room-defs" dangerouslySetInnerHTML={{ __html: hwDefsSvg }} />;
}
