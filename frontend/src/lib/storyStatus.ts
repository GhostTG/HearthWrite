/** Map story_status term label/slug to a status colour key. */
export type StoryStatusKey = "ongoing" | "completed" | "hiatus" | "dropped" | "unknown";

export function storyStatusKey(labelOrSlug: string | undefined | null): StoryStatusKey {
  const raw = (labelOrSlug || "").trim().toLowerCase();
  if (!raw) return "unknown";
  if (raw.includes("complet") || raw === "done" || raw === "finished") return "completed";
  if (raw.includes("hiatus") || raw.includes("hold") || raw.includes("paused")) return "hiatus";
  if (raw.includes("drop") || raw.includes("cancel") || raw.includes("abandon")) return "dropped";
  if (raw.includes("ongoing") || raw.includes("active") || raw.includes("serial")) return "ongoing";
  return "unknown";
}
