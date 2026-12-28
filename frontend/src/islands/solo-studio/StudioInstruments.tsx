export type StudioInstrumentSlug = "piece_distiller" | "remix_room" | "character_crucible" | "cut_room" | "epistolary_desk" | "flow_sprint";
export function StudioInstrument({ slug, sprintMinutes = 10, assetBase = "/wp-content/themes/kadence-child/assets/studio-instruments/" }: { slug: StudioInstrumentSlug; sprintMinutes?: number; assetBase?: string }) {
  const f = slug === "flow_sprint" ? "flow_sprint-" + ([3, 5, 10, 15, 25, 30].includes(sprintMinutes) ? sprintMinutes : 10) : slug;
  return <img className="hw-ss__inst" src={assetBase + f + ".svg"} alt="" aria-hidden="true" />;
}
