import type { DeskMode } from "./types";

const MODES: DeskMode[] = ["overview", "write", "outline", "timeline", "map"];

export type DeskLocation = {
  mode: DeskMode;
  chapterId: number | null;
  entryId: number | null;
  /** True when the URL named a mode. A bare chapter_id still opens Write. */
  modeExplicit: boolean;
  /** Old Records links open the codex rail instead of a center mode. */
  openCodex: boolean;
};

function positive(value: string | null): number | null {
  const n = Number(value || 0);
  return Number.isFinite(n) && n > 0 ? n : null;
}

export function parseDeskLocation(search: string): DeskLocation {
  const params = new URLSearchParams(search.startsWith("?") ? search.slice(1) : search);
  const raw = (params.get("mode") || "").toLowerCase();
  const modeExplicit = raw !== "" && raw !== "records";
  let mode: DeskMode = "overview";
  const openCodex = raw === "records";
  if (raw === "home" || raw === "overview" || raw === "records") mode = "overview";
  else if ((MODES as string[]).includes(raw)) mode = raw as DeskMode;
  const chapterId = positive(params.get("chapter_id") || params.get("chapter"));
  const entryId = positive(params.get("entry"));
  if (chapterId && !modeExplicit) mode = "write";
  return { mode, chapterId, entryId, modeExplicit, openCodex };
}

/** Keep every other query param (story_id, hw_dashboard). */
export function writeDeskLocation(
  search: string,
  loc: { mode: DeskMode; chapterId: number | null; entryId: number | null },
): string {
  const params = new URLSearchParams(search.startsWith("?") ? search.slice(1) : search);
  params.set("mode", loc.mode === "overview" ? "home" : loc.mode);
  if (loc.chapterId) params.set("chapter_id", String(loc.chapterId));
  else params.delete("chapter_id");
  params.delete("chapter");
  if (loc.entryId) params.set("entry", String(loc.entryId));
  else params.delete("entry");
  return params.toString();
}

export type PanePrefs = {
  railCollapsed: boolean;
  inspectorCollapsed: boolean;
  railWidth: number;
  inspectorWidth: number;
};

export function paneKey(storyId: number) {
  return `hw-sm-panes-${storyId}`;
}

function clampPane(value: unknown, fallback: number) {
  const n = Number(value);
  if (!Number.isFinite(n)) return fallback;
  return Math.min(420, Math.max(200, Math.round(n)));
}

export function readPanes(storyId: number, phone: boolean, embedded = false): PanePrefs {
  const fallback: PanePrefs = {
    railCollapsed: phone,
    inspectorCollapsed: phone || embedded,
    railWidth: 276,
    inspectorWidth: 300,
  };
  if (phone || storyId <= 0 || typeof window === "undefined") return fallback;
  try {
    const raw = JSON.parse(window.localStorage.getItem(paneKey(storyId)) || "");
    if (!raw || typeof raw !== "object") return fallback;
    return {
      railCollapsed: Boolean(raw.railCollapsed),
      inspectorCollapsed: Boolean(raw.inspectorCollapsed),
      railWidth: clampPane(raw.railWidth, fallback.railWidth),
      inspectorWidth: clampPane(raw.inspectorWidth, fallback.inspectorWidth),
    };
  } catch {
    return fallback;
  }
}
