/**
 * Hearthwrite visual object system — shared types.
 * Layer model (geometry → material → lighting → imprint → interaction)
 * is documented in docs/visual-object-system.md.
 */

export type BookMaterial = "cloth" | "hardback" | "paperback" | "vintage" | "minimal";

export type BookBinding = "plain" | "raised" | "banded" | "foil";

export type BookOrnament = "none" | "single-rule" | "double-band" | "corner-mark";

export type BookTypeTreatment = "imprint" | "foil" | "ink" | "quiet";

/** Deterministic presentation for one spine-facing book object. */
export type BookPresentation = {
  material: BookMaterial;
  binding: BookBinding;
  ornament: BookOrnament;
  typeTreatment: BookTypeTreatment;
  widthPx: number;
  heightPx: number;
  thicknessPx: number;
  rotateDeg: number;
  yOffsetPx: number;
  wear: number;
  shadowIntensity: number;
  /** CSS custom properties applied to the book root. */
  styleVars: Record<string, string>;
};

/** Minimal story fields needed to derive a book presentation. */
export type BookStorySeed = {
  id: number;
  title: string;
  /** Genre dye CSS color token, e.g. var(--hw-genre-fantasy). */
  dye: string;
  author?: string;
};

/**
 * Object kinds follow the same layer contract: geometry, edges, material,
 * lighting, imprint, state. Vessel is geometric empty-slot chrome (not a fake book).
 */
export type VisualObjectKind =
  | "book-spine"
  | "book-cover"
  | "shelf"
  | "vessel"
  | "ember"
  | "genre-seal"
  | "badge"
  | "bookmark";

export type VesselMotif = "diamond" | "orbit" | "ember" | "grid";

/** Set 4b tint-only marks. Each partial is 64 px and aria-hidden. */
export type RoomMarkName = "vessel" | "lamp" | "shelf" | "door" | "hearth" | "desk";
