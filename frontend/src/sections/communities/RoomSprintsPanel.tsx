import { useCallback, useEffect, useState } from "react";
import "./communities-expansion.css";
import {
  computeSprintWordDelta,
  formatSprintCountdown,
  getSprintPhase,
  getSprintRemainingSeconds,
  type SprintPhase,
  type WpCommunitiesBootstrap,
} from "../../islands/communities/bootstrap";
import { postAjax } from "../../lib/socialAjax";
import type { CommunityDTO } from "../../types/social";

const SPRINT_DURATIONS = [15, 20, 30] as const;
type SprintDuration = (typeof SPRINT_DURATIONS)[number];

type RawSprintParticipant = {
  user_id?: number | string;
  id?: number | string;
  name?: string;
  display_name?: string;
  start_words?: number | string | null;
  end_words?: number | string | null;
  word_delta?: number | string | null;
  words_written?: number | string | null;
};

type RawSprint = {
  id?: number | string;
  community_id?: number | string;
  host_id?: number | string;
  host_name?: string;
  title?: string;
  duration_minutes?: number | string;
  status?: string;
  starts_at?: string | null;
  ends_at?: string | null;
  debrief_ends_at?: string | null;
  joined?: boolean | number;
  participant_count?: number | string;
  participants?: RawSprintParticipant[];
};

type SprintParticipant = {
  user_id: number;
  name: string;
  start_words: number | null;
  end_words: number | null;
  word_delta: number | null;
};

type HearthSprintItem = {
  id: number;
  community_id: number;
  duration_minutes: number;
  status: string;
  starts_at: string | null;
  ends_at: string | null;
  debrief_ends_at: string | null;
  joined: boolean;
  participant_count: number;
  participants: SprintParticipant[];
};

type SprintListPayload = {
  sprints?: RawSprint[];
  active?: RawSprint | null;
  recent?: RawSprint[];
  items?: RawSprint[];
};

type Props = {
  boot: WpCommunitiesBootstrap;
  community: CommunityDTO;
  loggedIn: boolean;
  loginUrl?: string;
  currentUserId: number;
  showToast: (message: string, tone?: "ok" | "err") => void;
};

function toOptionalNonNegInt(value: unknown): number | null {
  if (value === undefined || value === null || value === "") return null;
  const num = Number(value);
  if (!Number.isFinite(num)) return null;
  return Math.max(0, Math.floor(num));
}

function normalizeSprint(raw: RawSprint, communityId: number, currentUserId: number): HearthSprintItem {
  const participants: SprintParticipant[] = (Array.isArray(raw.participants) ? raw.participants : [])
    .map((p) => {
      const uid = Number(p.user_id ?? p.id ?? 0);
      const startWords = toOptionalNonNegInt(p.start_words);
      const endWords = toOptionalNonNegInt(p.end_words);
      const explicitDelta = toOptionalNonNegInt(p.word_delta ?? p.words_written);
      const wordDelta =
        explicitDelta !== null
          ? explicitDelta
          : startWords !== null && endWords !== null
            ? computeSprintWordDelta(startWords, endWords)
            : null;
      return {
        user_id: Number.isFinite(uid) ? Math.max(0, Math.floor(uid)) : 0,
        name: String(p.name || p.display_name || "Writer").trim(),
        start_words: startWords,
        end_words: endWords,
        word_delta: wordDelta,
      };
    })
    .filter((p) => p.user_id > 0);

  const joinedFromList =
    currentUserId > 0 && participants.some((participant) => participant.user_id === currentUserId);
  const count = Number(raw.participant_count ?? participants.length);

  return {
    id: Number(raw.id || 0),
    community_id: Number(raw.community_id || communityId),
    duration_minutes: Math.max(1, Math.floor(Number(raw.duration_minutes || 20))),
    status: String(raw.status || ""),
    starts_at: raw.starts_at ? String(raw.starts_at) : null,
    ends_at: raw.ends_at ? String(raw.ends_at) : null,
    debrief_ends_at: raw.debrief_ends_at ? String(raw.debrief_ends_at) : null,
    joined: raw.joined === true || raw.joined === 1 || joinedFromList,
    participant_count: Number.isFinite(count) ? Math.max(participants.length, Math.floor(count)) : participants.length,
    participants,
  };
}

function extractSprints(
  payload: SprintListPayload | RawSprint[] | null,
  communityId: number,
  currentUserId: number,
): HearthSprintItem[] {
  if (!payload) return [];
  let rawList: RawSprint[] = [];
  if (Array.isArray(payload)) {
    rawList = payload;
  } else if (Array.isArray(payload.sprints)) {
    rawList = payload.sprints;
  } else if (Array.isArray(payload.items)) {
    rawList = payload.items;
  } else {
    if (payload.active) rawList.push(payload.active);
    if (Array.isArray(payload.recent)) rawList.push(...payload.recent);
  }
  const seen = new Set<number>();
  const normalized: HearthSprintItem[] = [];
  for (const raw of rawList) {
    const item = normalizeSprint(raw, communityId, currentUserId);
    if (item.id > 0 && !seen.has(item.id)) {
      seen.add(item.id);
      normalized.push(item);
    }
  }
  return normalized;
}

function phaseLabel(phase: SprintPhase): string {
  if (phase === "active") return "Live";
  if (phase === "debrief") return "Debrief";
  if (phase === "scheduled") return "Starting";
  return "Ended";
}

function resolveFocusUrl(homeUrl?: string): string {
  if (!homeUrl) return "/studio/write/";
  return `${homeUrl.replace(/\/?$/, "")}/studio/write/`;
}

export function RoomSprintsPanel({
  boot,
  community,
  loggedIn,
  loginUrl,
  currentUserId,
  showToast,
}: Props) {
  const [sprints, setSprints] = useState<HearthSprintItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [selectedDuration, setSelectedDuration] = useState<SprintDuration>(20);
  const [busyAction, setBusyAction] = useState<string | null>(null);
  const [nowMs, setNowMs] = useState<number>(() => Date.now());
  const [startWords, setStartWords] = useState("");
  const [endWords, setEndWords] = useState("");

  const canParticipate = loggedIn && community.joined;
  const focusUrl = resolveFocusUrl(boot.homeUrl);

  const loadSprints = useCallback(async () => {
    const res = await postAjax<SprintListPayload | RawSprint[]>(
      "hw_community_sprint_list",
      { community_id: community.id },
      boot,
    );
    if (res.ok) {
      setSprints(extractSprints(res.data, community.id, currentUserId));
    }
    setLoading(false);
  }, [boot, community.id, currentUserId]);

  useEffect(() => {
    let cancelled = false;
    void postAjax<SprintListPayload | RawSprint[]>(
      "hw_community_sprint_list",
      { community_id: community.id },
      boot,
    ).then((res) => {
      if (cancelled) return;
      if (res.ok) {
        setSprints(extractSprints(res.data, community.id, currentUserId));
      }
      setLoading(false);
    });
    return () => {
      cancelled = true;
    };
  }, [boot, community.id, currentUserId]);

  const currentSprint =
    sprints.find((sprint) => {
      const phase = getSprintPhase(sprint, nowMs);
      return phase === "active" || phase === "scheduled" || phase === "debrief";
    }) || null;

  const currentPhase: SprintPhase | null = currentSprint
    ? getSprintPhase(currentSprint, nowMs)
    : null;

  const hasTickingSprint =
    currentPhase === "active" || currentPhase === "scheduled" || currentPhase === "debrief";

  useEffect(() => {
    if (!hasTickingSprint) return;
    const id = window.setInterval(() => {
      setNowMs(Date.now());
    }, 1000);
    return () => {
      window.clearInterval(id);
    };
  }, [hasTickingSprint]);

  const recentEnded = sprints
    .filter((sprint) => sprint.id !== currentSprint?.id)
    .slice(0, 3);

  const handleStartSprint = async () => {
    if (!canParticipate) return;
    setBusyAction("start");
    const res = await postAjax(
      "hw_community_sprint_start",
      {
        community_id: community.id,
        duration_minutes: selectedDuration,
      },
      boot,
    );
    setBusyAction(null);
    if (!res.ok) {
      showToast(res.message || "Could not start sprint.", "err");
      return;
    }
    setNowMs(Date.now());
    showToast(`${selectedDuration}-minute Hearth Sprint started.`);
    await loadSprints();
  };

  const handleJoinSprint = async (sprintId: number) => {
    if (!canParticipate) return;
    setBusyAction(`join:${sprintId}`);
    const res = await postAjax(
      "hw_community_sprint_join",
      {
        community_id: community.id,
        sprint_id: sprintId,
      },
      boot,
    );
    setBusyAction(null);
    if (!res.ok) {
      showToast(res.message || "Could not join sprint.", "err");
      return;
    }
    showToast("Joined Hearth Sprint.");
    await loadSprints();
  };

  const handleLogWords = async (event: React.FormEvent, sprintId: number) => {
    event.preventDefault();
    const s = Number(startWords);
    const e = Number(endWords);
    if (!Number.isFinite(s) || !Number.isFinite(e) || startWords.trim() === "" || endWords.trim() === "") {
      showToast("Enter starting and ending word counts.", "err");
      return;
    }
    setBusyAction(`log:${sprintId}`);
    const res = await postAjax(
      "hw_community_sprint_log",
      {
        community_id: community.id,
        sprint_id: sprintId,
        start_words: Math.max(0, Math.floor(s)),
        end_words: Math.max(0, Math.floor(e)),
      },
      boot,
    );
    setBusyAction(null);
    if (!res.ok) {
      showToast(res.message || "Could not log sprint words.", "err");
      return;
    }
    const delta = computeSprintWordDelta(s, e);
    setStartWords("");
    setEndWords("");
    showToast(`Logged +${delta.toLocaleString()} words.`);
    await loadSprints();
  };

  const remainingSeconds = currentSprint ? getSprintRemainingSeconds(currentSprint, nowMs) : 0;
  const countdownText = formatSprintCountdown(remainingSeconds);
  const previewDelta =
    startWords.trim() !== "" && endWords.trim() !== ""
      ? computeSprintWordDelta(Number(startWords), Number(endWords))
      : null;

  const loggedParticipants = (currentSprint?.participants || [])
    .filter((p) => p.word_delta !== null)
    .sort((a, b) => (b.word_delta || 0) - (a.word_delta || 0));

  return (
    <section className="lib-slab hw-v2-sprints" data-hw-sprints-panel="true">
      <header className="csh">
        <h2 className="cst">Hearth Sprints</h2>
        <div className="cshr">
          <span className={`clay-pill lib-count${currentPhase === "active" ? " is-live" : ""}`}>
            {currentPhase ? phaseLabel(currentPhase) : sprints.length.toLocaleString()}
          </span>
        </div>
      </header>

      <div className="md-well hw-v2-sprints__body">
        {loading ? <p className="h-note">Loading…</p> : null}

        {!loading && currentSprint && currentPhase ? (
          <div className="hw-v2-sprint-active">
            <div className="hw-v2-sprint-timer" aria-live="off">
              <span className="hw-v2-sprint-timer__clock">{countdownText}</span>
              <span className="hw-v2-sprint-timer__meta">
                {currentSprint.duration_minutes}m · {currentSprint.participant_count.toLocaleString()}{" "}
                {currentSprint.participant_count === 1 ? "writer" : "writers"}
              </span>
            </div>

            <div className="hw-v2-sprint-actions">
              {currentPhase === "active" || currentPhase === "scheduled" ? (
                <>
                  {canParticipate && !currentSprint.joined ? (
                    <button
                      type="button"
                      className="cbtn pri sm"
                      disabled={busyAction === `join:${currentSprint.id}`}
                      onClick={() => void handleJoinSprint(currentSprint.id)}
                    >
                      {busyAction === `join:${currentSprint.id}` ? "Joining…" : "Join sprint"}
                    </button>
                  ) : null}
                  {!loggedIn ? (
                    <a className="cbtn sm" href={loginUrl || "/wp-login.php"}>
                      Sign in to join
                    </a>
                  ) : null}
                  <a className="cbtn sm hw-v2-focus-link" href={focusUrl}>
                    Open Story Manager Focus
                  </a>
                </>
              ) : null}
            </div>

            {currentPhase === "debrief" && canParticipate ? (
              <form
                className="hw-v2-sprint-log"
                onSubmit={(e) => void handleLogWords(e, currentSprint.id)}
              >
                <div className="hw-v2-sprint-log__inputs">
                  <label className="hw-v2-field">
                    <span className="hw-v2-field__label">Start words</span>
                    <input
                      type="number"
                      min={0}
                      step={1}
                      className="e-in hw-v2-input"
                      value={startWords}
                      onChange={(e) => setStartWords(e.target.value)}
                      placeholder="0"
                    />
                  </label>
                  <label className="hw-v2-field">
                    <span className="hw-v2-field__label">End words</span>
                    <input
                      type="number"
                      min={0}
                      step={1}
                      className="e-in hw-v2-input"
                      value={endWords}
                      onChange={(e) => setEndWords(e.target.value)}
                      placeholder="0"
                    />
                  </label>
                </div>
                <div className="hw-v2-sprint-log__foot">
                  {previewDelta !== null ? (
                    <span className="hw-v2-sprint-delta">+{previewDelta.toLocaleString()} words</span>
                  ) : null}
                  <button
                    type="submit"
                    className="cbtn pri sm"
                    disabled={busyAction === `log:${currentSprint.id}`}
                  >
                    {busyAction === `log:${currentSprint.id}` ? "Logging…" : "Log words"}
                  </button>
                </div>
              </form>
            ) : null}

            {loggedParticipants.length > 0 ? (
              <ul className="hw-v2-sprint-board">
                {loggedParticipants.map((participant) => (
                  <li key={participant.user_id} className="hw-v2-sprint-board__row">
                    <span className="hw-v2-sprint-board__name">{participant.name}</span>
                    <b className="hw-v2-sprint-board__delta">
                      +{(participant.word_delta || 0).toLocaleString()} words
                    </b>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
        ) : null}

        {!loading && (!currentSprint || currentPhase === "ended") ? (
          canParticipate ? (
            <div className="hw-v2-sprint-launcher">
              <div className="hw-v2-sprint-durations" role="group" aria-label="Sprint duration">
                {SPRINT_DURATIONS.map((mins) => (
                  <button
                    key={mins}
                    type="button"
                    className={
                      selectedDuration === mins
                        ? "hw-v2-sprint-dur is-active"
                        : "hw-v2-sprint-dur"
                    }
                    aria-pressed={selectedDuration === mins}
                    onClick={() => setSelectedDuration(mins)}
                  >
                    {mins} min
                  </button>
                ))}
              </div>
              <button
                type="button"
                className="cbtn pri sm hw-v2-sprint-start"
                disabled={busyAction === "start"}
                onClick={() => void handleStartSprint()}
              >
                {busyAction === "start" ? "Starting…" : `Start ${selectedDuration} min sprint`}
              </button>
              <a className="cbtn sm hw-v2-focus-link" href={focusUrl}>
                Open Story Manager Focus
              </a>
            </div>
          ) : (
            <div className="hw-v2-sprint-launcher">
              <a className="cbtn sm hw-v2-focus-link" href={focusUrl}>
                Open Story Manager Focus
              </a>
            </div>
          )
        ) : null}

        {!loading && recentEnded.length > 0 ? (
          <ul className="hw-v2-sprint-recent">
            {recentEnded.map((sprint) => {
              const deltas = sprint.participants
                .filter((p) => p.word_delta !== null)
                .sort((a, b) => (b.word_delta || 0) - (a.word_delta || 0));
              const totalWords = deltas.reduce((sum, p) => sum + (p.word_delta || 0), 0);
              return (
                <li key={sprint.id} className="hw-v2-sprint-recent__item">
                  <div className="hw-v2-sprint-recent__top">
                    <b>{sprint.duration_minutes} min sprint</b>
                    <span>
                      {sprint.participant_count.toLocaleString()}{" "}
                      {sprint.participant_count === 1 ? "writer" : "writers"}
                      {totalWords > 0 ? ` · +${totalWords.toLocaleString()} words` : ""}
                    </span>
                  </div>
                  {deltas.length > 0 ? (
                    <ul className="hw-v2-sprint-board hw-v2-sprint-board--compact">
                      {deltas.slice(0, 4).map((participant) => (
                        <li key={participant.user_id} className="hw-v2-sprint-board__row">
                          <span className="hw-v2-sprint-board__name">{participant.name}</span>
                          <b className="hw-v2-sprint-board__delta">
                            +{(participant.word_delta || 0).toLocaleString()}
                          </b>
                        </li>
                      ))}
                    </ul>
                  ) : null}
                </li>
              );
            })}
          </ul>
        ) : null}

        {!loading && !currentSprint && recentEnded.length === 0 ? (
          <p className="h-note">No sprints yet.</p>
        ) : null}
      </div>
    </section>
  );
}
