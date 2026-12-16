/** Parsed community timestamp. `mins` is unclamped so callers keep their own floors. */
export function parseCommunityTime(iso?: string): { mins: number; date: Date } | null {
  if (!iso) return null;
  const date = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return null;
  return { mins: Math.round((Date.now() - date.getTime()) / 60000), date };
}

export function communityShortDate(date: Date): string {
  return date.toLocaleDateString(undefined, { month: "short", day: "numeric" });
}

/** Relative last-active label for community cards and room docks. */
export function formatCommunityActivity(iso?: string): string {
  const parsed = parseCommunityTime(iso);
  if (!parsed) return "";
  const { mins, date } = parsed;
  if (mins < 2) return "Active now";
  if (mins < 60) return `Active ${mins}m ago`;
  const hours = Math.round(mins / 60);
  if (hours < 24) return `Active ${hours}h ago`;
  const days = Math.round(hours / 24);
  if (days < 14) return `Active ${days}d ago`;
  return `Active ${communityShortDate(date)}`;
}
