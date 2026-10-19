export function formatCompact(n: number): string {
  if (!Number.isFinite(n) || n <= 0) return "0";
  if (n >= 1000) {
    const digits = n >= 10000 ? 0 : 1;
    return `${(n / 1000).toFixed(digits).replace(/\.0$/, "")}k`;
  }
  return String(Math.round(n));
}

export function shortDate(iso?: string, ts?: number): string {
  const date = iso ? new Date(iso) : ts ? new Date(ts * 1000) : null;
  if (!date || Number.isNaN(date.getTime())) return "";
  return date.toLocaleDateString(undefined, { month: "short", day: "numeric" });
}
