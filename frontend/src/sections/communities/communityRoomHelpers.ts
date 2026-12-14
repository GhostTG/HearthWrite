import { parseCommunityTime } from "../../lib/formatCommunityActivity";

export type RoomTab = "discussion" | "prompts" | "events";
export type ManageSection = "settings" | "members" | "prompts" | "events";

export const TAB_LABELS: Record<RoomTab, string> = {
  discussion: "Discussion",
  prompts: "Prompts",
  events: "Events",
};

export function isCoverArt(url: string) {
  return url !== "" && !/\/hw-icons\/|\.svg(?:$|\?)/i.test(url);
}

export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "?";
  const first = parts[0] ?? "";
  if (parts.length === 1) return first.slice(0, 2).toUpperCase();
  const second = parts[1] ?? "";
  return `${first.slice(0, 1)}${second.slice(0, 1)}`.toUpperCase();
}

export function roleWord(role?: string | null): string {
  if (role === "owner") return "Owner";
  if (role === "moderator") return "Moderator";
  if (role === "member") return "Member";
  return "";
}

export function staffBadge(role?: string | null): string {
  if (role === "owner" || role === "moderator") return roleWord(role);
  return "";
}

export function closesIn(iso?: string | null): string {
  if (!iso) return "";
  const parsed = parseCommunityTime(iso);
  if (!parsed) return "";
  const ahead = -parsed.mins;
  if (ahead < 0) return "Closed";
  if (ahead < 60) return `Closes in ${Math.max(1, ahead)}m`;
  const hours = Math.round(ahead / 60);
  if (hours < 48) return `Closes in ${hours}h`;
  return `Closes in ${Math.round(hours / 24)}d`;
}

export function eventWhen(iso: string): { day: string; month: string; when: string } | null {
  if (!iso) return null;
  const date = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return null;
  return {
    day: String(date.getDate()),
    month: date.toLocaleString(undefined, { month: "short" }),
    when: date.toLocaleString(undefined, { weekday: "short", hour: "numeric", minute: "2-digit" }),
  };
}
