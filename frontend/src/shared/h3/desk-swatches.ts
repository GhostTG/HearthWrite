export const DESK_SWATCHES = [
  { id: "accent", label: "Accent" },
  { id: "ok", label: "Published" },
  { id: "gold", label: "Mark" },
  { id: "info", label: "Note" },
] as const;

export type DeskSwatch = (typeof DESK_SWATCHES)[number]["id"];
