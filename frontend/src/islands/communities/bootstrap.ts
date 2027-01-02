export type WpSocialBootCommon = {
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  restNonce?: string;
  assetBase?: string;
  loggedIn?: number;
  userId?: number;
  loginUrl?: string;
  homeUrl?: string;
  profileUrl?: string;
  communitiesUrl?: string;
  feedUrl?: string;
  messagesUrl?: string;
  notificationsUrl?: string;
};

export type WpCommunitiesFeatures = {
  communitiesV2?: boolean;
};

export type WpCommunitiesBootstrap = WpSocialBootCommon & {
  restCommunities: string;
  restPosts?: string;
  communitySlug: string;
  postId?: number;
  features?: WpCommunitiesFeatures;
};

export function isCommunitiesV2Enabled(
  boot?: { features?: { communitiesV2?: boolean } } | null,
): boolean {
  return boot?.features?.communitiesV2 === true;
}

export type CheckpointSpoilerState = {
  id: number;
  unlocked_by_progress?: boolean;
};

export function isCheckpointVeiled(
  checkpoint: CheckpointSpoilerState,
  revealedIds: ReadonlySet<number> | readonly number[],
): boolean {
  if (checkpoint.unlocked_by_progress === true) return false;
  if (Array.isArray(revealedIds)) {
    return !revealedIds.includes(checkpoint.id);
  }
  return !(revealedIds as ReadonlySet<number>).has(checkpoint.id);
}

export function revealCheckpointId(
  revealedIds: readonly number[],
  checkpointId: number,
): number[] {
  if (!Number.isFinite(checkpointId) || checkpointId <= 0) return [...revealedIds];
  if (revealedIds.includes(checkpointId)) return [...revealedIds];
  return [...revealedIds, checkpointId];
}

export type SprintPhase = "scheduled" | "active" | "debrief" | "ended";

export type SprintTimingInput = {
  status?: string;
  starts_at?: string | null;
  ends_at?: string | null;
  debrief_ends_at?: string | null;
  duration_minutes?: number;
};

export function parseSprintTimestamp(raw?: string | null): number | null {
  if (!raw) return null;
  const trimmed = String(raw).trim();
  if (!trimmed) return null;
  const normalized = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(trimmed)
    ? `${trimmed.replace(" ", "T")}Z`
    : trimmed;
  const ms = Date.parse(normalized);
  return Number.isFinite(ms) ? ms : null;
}

export function getSprintPhase(sprint: SprintTimingInput, nowMs: number = Date.now()): SprintPhase {
  const explicit = String(sprint.status || "").toLowerCase();
  if (explicit === "ended" || explicit === "completed" || explicit === "cancelled") {
    return "ended";
  }
  const startMs = parseSprintTimestamp(sprint.starts_at);
  let endMs = parseSprintTimestamp(sprint.ends_at);
  if (endMs === null && startMs !== null && Number(sprint.duration_minutes) > 0) {
    endMs = startMs + Number(sprint.duration_minutes) * 60_000;
  }
  const debriefEndMs =
    parseSprintTimestamp(sprint.debrief_ends_at) ??
    (endMs !== null ? endMs + 15 * 60_000 : null);

  if (startMs !== null && nowMs < startMs) return "scheduled";
  if (endMs !== null && nowMs < endMs) return "active";
  if (explicit === "debrief") return "debrief";
  if (endMs !== null && debriefEndMs !== null && nowMs >= endMs && nowMs < debriefEndMs) {
    return "debrief";
  }
  if (endMs !== null && nowMs >= endMs) return "ended";
  if (explicit === "active" || explicit === "running") return "active";
  return "ended";
}

export function getSprintRemainingSeconds(
  sprint: SprintTimingInput,
  nowMs: number = Date.now(),
): number {
  const phase = getSprintPhase(sprint, nowMs);
  if (phase === "ended") return 0;
  const targetIso =
    phase === "scheduled"
      ? sprint.starts_at
      : phase === "active"
        ? sprint.ends_at
        : sprint.debrief_ends_at;
  let targetMs = parseSprintTimestamp(targetIso);
  if (targetMs === null && phase === "active") {
    const startMs = parseSprintTimestamp(sprint.starts_at);
    if (startMs !== null && Number(sprint.duration_minutes) > 0) {
      targetMs = startMs + Number(sprint.duration_minutes) * 60_000;
    }
  }
  if (targetMs === null && phase === "debrief") {
    const endMs = parseSprintTimestamp(sprint.ends_at);
    if (endMs !== null) targetMs = endMs + 15 * 60_000;
  }
  if (targetMs === null) return 0;
  return Math.max(0, Math.ceil((targetMs - nowMs) / 1000));
}

export function formatSprintCountdown(totalSeconds: number): string {
  const safe = Number.isFinite(totalSeconds) ? Math.max(0, Math.floor(totalSeconds)) : 0;
  const hours = Math.floor(safe / 3600);
  const mins = Math.floor((safe % 3600) / 60);
  const secs = safe % 60;
  const pad = (n: number) => String(n).padStart(2, "0");
  if (hours > 0) return `${hours}:${pad(mins)}:${pad(secs)}`;
  return `${pad(mins)}:${pad(secs)}`;
}

export function computeSprintWordDelta(startWords: number, endWords: number): number {
  const s = Number.isFinite(startWords) ? Math.max(0, Math.floor(startWords)) : 0;
  const e = Number.isFinite(endWords) ? Math.max(0, Math.floor(endWords)) : 0;
  return Math.max(0, e - s);
}

declare global {
  interface Window {
    HearthwriteCommunities?: Partial<WpCommunitiesBootstrap>;
    HearthwriteCore?: { ajaxUrl?: string; nonce?: string };
  }
}

export function getWpCommunitiesBootstrap(): WpCommunitiesBootstrap {
  const boot = window.HearthwriteCommunities || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const base = restUrl.replace(/\/?$/, "/");
  const opt = (value: unknown) => (value ? String(value) : undefined);
  return {
    restCommunities: String(boot.restCommunities || `${base}hw/v1/social/communities`),
    communitySlug: String(boot.communitySlug || ""),
    postId: boot.postId ? Number(boot.postId) : 0,
    restPosts: String(boot.restPosts || `${base}hw/v1/social/posts`),
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: opt(boot.restNonce),
    loggedIn: boot.loggedIn ? Number(boot.loggedIn) : 0,
    userId: boot.userId ? Number(boot.userId) : 0,
    loginUrl: opt(boot.loginUrl),
    homeUrl: opt(boot.homeUrl),
    profileUrl: opt(boot.profileUrl),
    communitiesUrl: opt(boot.communitiesUrl),
    feedUrl: opt(boot.feedUrl),
    messagesUrl: opt(boot.messagesUrl),
    features: {
      communitiesV2: Boolean(boot.features?.communitiesV2 === true),
    },
  };
}
