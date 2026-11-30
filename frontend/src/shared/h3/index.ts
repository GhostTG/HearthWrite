export {
  Book,
  Caps,
  H3ShelfProvider,
  Lnk,
  Sh,
  Sh3,
  ShelfRail,
  SHELF_COVER_W,
  SHELF_VARS,
  type H3ShelfBoot,
} from "./shelf";
export {
  WantToReadKitProvider,
  WantToReadPin,
  useWantToReadKit,
  type WantToReadKitValue,
} from "./wantToReadKit";
export * from "./icons";
export * from "./footer";
/* CapStats / HwPackIcon: import from ./shelf or shared/hw-icons (barrel re-export bumps unused-export baseline). */
/* spine / follow-pill / reader-theme: import from their modules. */
