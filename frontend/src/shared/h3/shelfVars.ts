import type { CSSProperties } from "react";

export const SHELF_COVER_W = 144;
export const SHELF_VARS = {
  ["--cw" as string]: `${SHELF_COVER_W}px`,
  ["--sg" as string]: "30px",
  ["--sg-min" as string]: "24px",
  /*
   * Side pad must stay <= the carousel gap. fitShelfGap floors --sg at pad so
   * cover n+1 never peeks; a 48px pin forced ~48–70px gaps (Trending looked sparse).
   * 30px matches --sg and still clears most of the 36px overlay snav.
   */
  ["--pin" as string]: "30px",
} as CSSProperties;
