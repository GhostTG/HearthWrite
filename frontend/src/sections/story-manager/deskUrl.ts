import type { DeskMode } from "./types";

const MODES: DeskMode[] = ["overview", "write", "outline", "timeline", "map", "pieces"];

export type DeskUtility = "details" | "import" | "library" | null;

export type DeskLocation = {
  mode: DeskMode;
  chapterId: number | null;
  entryId: number | null;
  utility: DeskUtility;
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
  else if (raw === "pieces" || raw === "library") mode = "pieces";
  else if ((MODES as string[]).includes(raw)) mode = raw as DeskMode;
  const chapterId = positive(params.get("chapter_id") || params.get("chapter"));
  const entryId = positive(params.get("entry"));
  const namedUtility = params.get("utility");
  const utility: DeskUtility = namedUtility === "details" || namedUtility === "import" ? namedUtility : null;
  if (chapterId && !modeExplicit) mode = "write";
  if (namedUtility === "library") mode = "pieces";
  return { mode, chapterId, entryId, utility, modeExplicit, openCodex };
}

/** Keep every other query param (story_id, hw_dashboard). */
export function writeDeskLocation(
  search: string,
  loc: { mode: DeskMode; chapterId: number | null; entryId: number | null; utility?: DeskUtility },
): string {
  const params = new URLSearchParams(search.startsWith("?") ? search.slice(1) : search);
  params.set("mode", loc.mode === "overview" ? "home" : loc.mode);
  if (loc.chapterId) params.set("chapter_id", String(loc.chapterId));
  else params.delete("chapter_id");
  params.delete("chapter");
  if (loc.entryId) params.set("entry", String(loc.entryId));
  else params.delete("entry");
  if (loc.utility) params.set("utility", loc.utility);
  else params.delete("utility");
  return params.toString();
}

/** Full-screen desk URL. Home stays on the Studio overview, so this never targets it. */
export function focusDeskHref(
  focusUrl: string,
  loc: { mode: DeskMode; chapterId: number | null; entryId: number | null; utility: DeskUtility },
): string {
  if (!focusUrl || typeof window === "undefined") return "";
  let url: URL;
  try {
    url = new URL(focusUrl, window.location.origin);
  } catch {
    return "";
  }
  const mode = loc.mode === "overview" ? "write" : loc.mode;
  const qs = writeDeskLocation(url.search, { ...loc, mode });
  return `${url.pathname}?${qs}${url.hash}`;
}

/** Where this shell should leave. Empty means stay and render. */
export function deskShellExit(input: {
  shell: string;
  focusEnabled: boolean;
  focusUrl: string;
  manageUrl: string;
  mode: DeskMode;
  chapterId: number | null;
  entryId: number | null;
  utility: string | null;
}): string {
  const embedded = input.shell !== "focus";
  const library = input.utility === "library";
  const utility: DeskUtility = input.utility === "details" || input.utility === "import" ? input.utility : null;
  const mode: DeskMode = library ? "pieces" : input.mode;
  let target = "";
  if (embedded && input.focusEnabled && input.focusUrl && (mode !== "overview" || utility)) {
    target = focusDeskHref(input.focusUrl, {
      mode,
      chapterId: input.chapterId,
      entryId: input.entryId,
      utility,
    });
  } else if (!embedded && input.mode === "overview" && !utility && input.manageUrl) {
    target = input.manageUrl;
  }
  if (!target || typeof window === "undefined") return target;
  try {
    const dest = new URL(target, window.location.origin);
    if (dest.pathname === window.location.pathname && dest.search === window.location.search) return "";
  } catch {
    return "";
  }
  return target;
}

export type PanePrefs = {
  railCollapsed: boolean;
  inspectorCollapsed: boolean;
  railWidth: number;
  inspectorWidth: number;
};

export function paneKey(storyId: number) {
  return `hw-sm-panes-desk-${storyId}`;
}

function clampPane(value: unknown, fallback: number) {
  const n = Number(value);
  if (!Number.isFinite(n)) return fallback;
  return Math.min(420, Math.max(200, Math.round(n)));
}

export function readPanes(storyId: number, phone: boolean, embedded = false): PanePrefs {
  const fallback: PanePrefs = {
    railCollapsed: phone,
    inspectorCollapsed: phone,
    railWidth: 276,
    inspectorWidth: 300,
  };
  // Home does not show the desk panes, so it must not read or become their saved widths.
  if (embedded) return { ...fallback, railCollapsed: true, inspectorCollapsed: true };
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
