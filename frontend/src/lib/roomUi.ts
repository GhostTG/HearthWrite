/** True only while this document is painted with the Room flag. */
export function roomUiEnabled(): boolean {
  if (typeof document === "undefined") return false;
  return document.documentElement.getAttribute("data-hw-room") === "1";
}

/**
 * Explore dummy / pad modes. Under the Room these slots are vessels.
 * Flag off does not consult this helper.
 */
export function exploreRoomPadRequested(): boolean {
  if (!roomUiEnabled() || typeof window === "undefined") return false;
  const params = new URLSearchParams(window.location.search);
  if (params.get("hw_explore_dummy") === "1" || params.get("hw_explore_pad") === "1") {
    return true;
  }
  const boot = (
    window as Window & {
      HearthwriteExplore?: { visualDummyMode?: number | string; padEmptyGrid?: number | string };
    }
  ).HearthwriteExplore;
  return Boolean(Number(boot?.visualDummyMode) || Number(boot?.padEmptyGrid));
}
