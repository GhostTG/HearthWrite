/** Relative last-active label for community cards and room docks. */
export function formatCommunityActivity(iso?: string): string {
  if (!iso) return "";
  const d = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return "";
  const diff = Date.now() - d.getTime();
  const mins = Math.round(diff / 60000);
  if (mins < 2) return "Active now";
  if (mins < 60) return `Active ${mins}m ago`;
  const hours = Math.round(mins / 60);
  if (hours < 24) return `Active ${hours}h ago`;
  const days = Math.round(hours / 24);
  if (days < 14) return `Active ${days}d ago`;
  return `Active ${d.toLocaleDateString(undefined, { month: "short", day: "numeric" })}`;
}
