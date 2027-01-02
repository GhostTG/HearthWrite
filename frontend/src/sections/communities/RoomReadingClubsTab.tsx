import { useCallback, useEffect, useState } from "react";
import "./communities-expansion.css";
import { StoryTagPicker, type TaggedStoryOption } from "../../components/StoryTagPicker";
import {
  isCheckpointVeiled,
  revealCheckpointId,
  type WpCommunitiesBootstrap,
} from "../../islands/communities/bootstrap";
import { postAjax } from "../../lib/socialAjax";
import type { CommunityDTO } from "../../types/social";

type RawCheckpoint = {
  id?: number | string;
  club_id?: number | string;
  title?: string;
  label?: string;
  target_chapter?: number | string;
  target_chapter_number?: number | string;
  chapter_number?: number | string;
  due_at?: string | null;
  due_date?: string | null;
  post_id?: number | string | null;
  discussion_post_id?: number | string | null;
  thread_url?: string | null;
  post_url?: string | null;
  unlocked_by_progress?: boolean | number;
};

type RawClub = {
  id?: number | string;
  community_id?: number | string;
  story_id?: number | string;
  title?: string;
  name?: string;
  status?: string;
  story_title?: string;
  story_cover?: string;
  story_url?: string;
  story?: {
    id?: number | string;
    title?: string;
    cover?: string;
    url?: string;
  } | null;
  checkpoints?: RawCheckpoint[];
};

type ReadingClubCheckpoint = {
  id: number;
  club_id: number;
  title: string;
  target_chapter: number;
  due_at: string;
  post_id: number;
  thread_url: string;
  unlocked_by_progress: boolean;
};

type ReadingClubItem = {
  id: number;
  community_id: number;
  story_id: number;
  title: string;
  status: string;
  story_title: string;
  story_cover: string;
  story_url: string;
  checkpoints: ReadingClubCheckpoint[];
};

type ClubListPayload = {
  clubs?: RawClub[];
  items?: RawClub[];
};

type ClubSavePayload = {
  club_id?: number;
  id?: number;
  club?: RawClub;
};

type Props = {
  boot: WpCommunitiesBootstrap;
  community: CommunityDTO;
  canManageEvents: boolean;
  showToast: (message: string, tone?: "ok" | "err") => void;
};

function formatDueDate(raw: string): string {
  if (!raw) return "";
  const normalized = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(raw)
    ? `${raw.replace(" ", "T")}Z`
    : /^\d{4}-\d{2}-\d{2}$/.test(raw)
      ? `${raw}T00:00:00`
      : raw;
  const date = new Date(normalized);
  if (Number.isNaN(date.getTime())) return raw;
  return date.toLocaleDateString(undefined, { month: "short", day: "numeric" });
}

function normalizeClubs(
  rawList: RawClub[],
  communityId: number,
  communitySlug: string,
  communitiesUrl?: string,
): ReadingClubItem[] {
  const baseUrl = communitiesUrl || "/communities/";
  return rawList
    .map((raw) => {
      const id = Number(raw.id || 0);
      const storyId = Number(raw.story_id || raw.story?.id || 0);
      const storyTitle = String(raw.story_title || raw.story?.title || "").trim();
      const title = String(raw.title || raw.name || storyTitle || "").trim();
      const status = String(raw.status || "active").toLowerCase();
      const checkpoints: ReadingClubCheckpoint[] = (Array.isArray(raw.checkpoints) ? raw.checkpoints : [])
        .map((cp) => {
          const cpId = Number(cp.id || 0);
          const targetChapter = Number(
            cp.target_chapter ?? cp.target_chapter_number ?? cp.chapter_number ?? 0,
          );
          const postId = Number(cp.post_id ?? cp.discussion_post_id ?? 0);
          const explicitUrl = String(cp.thread_url || cp.post_url || "").trim();
          const fallbackUrl =
            postId > 0
              ? `${baseUrl}${baseUrl.includes("?") ? "&" : "?"}hw_community=${encodeURIComponent(communitySlug)}&hw_post=${postId}`
              : "";
          return {
            id: cpId,
            club_id: Number(cp.club_id || id),
            title: String(cp.title || cp.label || (targetChapter > 0 ? `Chapter ${targetChapter}` : "Checkpoint")).trim(),
            target_chapter: Number.isFinite(targetChapter) ? Math.max(0, Math.floor(targetChapter)) : 0,
            due_at: String(cp.due_at || cp.due_date || "").trim(),
            post_id: Number.isFinite(postId) ? Math.max(0, Math.floor(postId)) : 0,
            thread_url: explicitUrl || fallbackUrl,
            unlocked_by_progress: cp.unlocked_by_progress === true || cp.unlocked_by_progress === 1,
          };
        })
        .filter((cp) => cp.id > 0)
        .sort((a, b) => a.target_chapter - b.target_chapter || a.id - b.id);

      return {
        id,
        community_id: Number(raw.community_id || communityId),
        story_id: Number.isFinite(storyId) ? Math.max(0, Math.floor(storyId)) : 0,
        title: title || "Reading Club",
        status,
        story_title: storyTitle,
        story_cover: String(raw.story_cover || raw.story?.cover || "").trim(),
        story_url: String(raw.story_url || raw.story?.url || "").trim(),
        checkpoints,
      };
    })
    .filter((club) => club.id > 0 && club.status !== "archived" && club.status !== "deleted");
}

export function RoomReadingClubsTab({ boot, community, canManageEvents, showToast }: Props) {
  const [clubs, setClubs] = useState<ReadingClubItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [revealedIds, setRevealedIds] = useState<number[]>([]);

  const [createOpen, setCreateOpen] = useState(false);
  const [clubStory, setClubStory] = useState<TaggedStoryOption | null>(null);
  const [clubTitle, setClubTitle] = useState("");
  const [firstCpTitle, setFirstCpTitle] = useState("");
  const [firstCpChapter, setFirstCpChapter] = useState("1");
  const [firstCpDue, setFirstCpDue] = useState("");
  const [savingClub, setSavingClub] = useState(false);

  const [cpClubId, setCpClubId] = useState<number | null>(null);
  const [cpTitle, setCpTitle] = useState("");
  const [cpChapter, setCpChapter] = useState("");
  const [cpDue, setCpDue] = useState("");
  const [savingCp, setSavingCp] = useState(false);

  const loadClubs = useCallback(async () => {
    setError("");
    const result = await postAjax<ClubListPayload | RawClub[]>(
      "hw_community_club_list",
      { community_id: community.id },
      boot,
    );
    if (!result.ok) {
      setError(result.message || "Could not load reading clubs.");
      setLoading(false);
      return;
    }
    const rawList = Array.isArray(result.data)
      ? result.data
      : Array.isArray(result.data?.clubs)
        ? result.data.clubs
        : Array.isArray(result.data?.items)
          ? result.data.items
          : [];
    setClubs(normalizeClubs(rawList, community.id, community.slug, boot.communitiesUrl));
    setLoading(false);
  }, [boot, community.id, community.slug]);

  useEffect(() => {
    let cancelled = false;
    void postAjax<ClubListPayload | RawClub[]>(
      "hw_community_club_list",
      { community_id: community.id },
      boot,
    ).then((result) => {
      if (cancelled) return;
      if (!result.ok) {
        setError(result.message || "Could not load reading clubs.");
        setLoading(false);
        return;
      }
      const rawList = Array.isArray(result.data)
        ? result.data
        : Array.isArray(result.data?.clubs)
          ? result.data.clubs
          : Array.isArray(result.data?.items)
            ? result.data.items
            : [];
      setClubs(normalizeClubs(rawList, community.id, community.slug, boot.communitiesUrl));
      setError("");
      setLoading(false);
    });
    return () => {
      cancelled = true;
    };
  }, [boot, community.id, community.slug]);

  const handleCreateClub = async (event: React.FormEvent) => {
    event.preventDefault();
    const resolvedTitle = clubTitle.trim() || clubStory?.title || "";
    if (!resolvedTitle || !clubStory?.id) {
      showToast("Select a story and enter a club title.", "err");
      return;
    }
    setSavingClub(true);
    const saveRes = await postAjax<ClubSavePayload>(
      "hw_community_club_save",
      {
        community_id: community.id,
        story_id: clubStory.id,
        title: resolvedTitle,
        status: "active",
      },
      boot,
    );
    if (!saveRes.ok) {
      setSavingClub(false);
      showToast(saveRes.message || "Could not create reading club.", "err");
      return;
    }

    const newClubId = Number(saveRes.data?.club_id || saveRes.data?.id || saveRes.data?.club?.id || 0);
    const parsedChapter = Math.max(0, Math.floor(Number(firstCpChapter || 0)));
    if (newClubId > 0 && parsedChapter > 0) {
      const cpRes = await postAjax(
        "hw_community_club_checkpoint_save",
        {
          community_id: community.id,
          club_id: newClubId,
          title: firstCpTitle.trim() || `Chapter ${parsedChapter}`,
          target_chapter: parsedChapter,
          due_at: firstCpDue.trim() || undefined,
        },
        boot,
      );
      if (!cpRes.ok) {
        showToast(cpRes.message || "Club created, but checkpoint failed.", "err");
      }
    }

    setClubStory(null);
    setClubTitle("");
    setFirstCpTitle("");
    setFirstCpChapter("1");
    setFirstCpDue("");
    setCreateOpen(false);
    setSavingClub(false);
    showToast("Reading club created.");
    await loadClubs();
  };

  const handleAddCheckpoint = async (event: React.FormEvent, clubId: number) => {
    event.preventDefault();
    const parsedChapter = Math.max(0, Math.floor(Number(cpChapter || 0)));
    if (parsedChapter <= 0) {
      showToast("Enter a target chapter number.", "err");
      return;
    }
    setSavingCp(true);
    const res = await postAjax(
      "hw_community_club_checkpoint_save",
      {
        community_id: community.id,
        club_id: clubId,
        title: cpTitle.trim() || `Chapter ${parsedChapter}`,
        target_chapter: parsedChapter,
        due_at: cpDue.trim() || undefined,
      },
      boot,
    );
    setSavingCp(false);
    if (!res.ok) {
      showToast(res.message || "Could not save checkpoint.", "err");
      return;
    }
    setCpClubId(null);
    setCpTitle("");
    setCpChapter("");
    setCpDue("");
    showToast("Checkpoint saved.");
    await loadClubs();
  };

  return (
    <div className="hw-v2-clubs" data-hw-clubs-tab="true">
      <div className="hw-v2-clubs__head">
        <h2 className="hw-v2-clubs__title">Reading Clubs</h2>
        {canManageEvents ? (
          <button
            type="button"
            className={createOpen ? "cbtn sm on" : "cbtn pri sm"}
            aria-expanded={createOpen}
            onClick={() => setCreateOpen((prev) => !prev)}
          >
            {createOpen ? "Close form" : "New Reading Club"}
          </button>
        ) : null}
      </div>

      {canManageEvents && createOpen ? (
        <form className="hw-v2-club-form" onSubmit={(e) => void handleCreateClub(e)}>
          <div className="hw-v2-club-form__row">
            <label className="hw-v2-field">
              <span className="hw-v2-field__label">Story</span>
              <StoryTagPicker
                restUrl={boot.restUrl}
                value={clubStory}
                onChange={(story) => {
                  setClubStory(story);
                  if (story && !clubTitle.trim()) {
                    setClubTitle(story.title);
                  }
                }}
              />
            </label>
            <label className="hw-v2-field">
              <span className="hw-v2-field__label">Club title</span>
              <input
                type="text"
                className="e-in hw-v2-input"
                value={clubTitle}
                onChange={(e) => setClubTitle(e.target.value)}
                placeholder="Club title"
                maxLength={120}
              />
            </label>
          </div>
          <div className="hw-v2-club-form__row hw-v2-club-form__row--cp">
            <label className="hw-v2-field">
              <span className="hw-v2-field__label">First checkpoint</span>
              <input
                type="text"
                className="e-in hw-v2-input"
                value={firstCpTitle}
                onChange={(e) => setFirstCpTitle(e.target.value)}
                placeholder="Checkpoint title"
                maxLength={120}
              />
            </label>
            <label className="hw-v2-field hw-v2-field--narrow">
              <span className="hw-v2-field__label">Chapter</span>
              <input
                type="number"
                min={1}
                step={1}
                className="e-in hw-v2-input"
                value={firstCpChapter}
                onChange={(e) => setFirstCpChapter(e.target.value)}
              />
            </label>
            <label className="hw-v2-field">
              <span className="hw-v2-field__label">Due date</span>
              <input
                type="date"
                className="e-in hw-v2-input"
                value={firstCpDue}
                onChange={(e) => setFirstCpDue(e.target.value)}
              />
            </label>
          </div>
          <div className="hw-v2-club-form__actions">
            <button type="submit" className="cbtn pri sm" disabled={savingClub || !clubStory}>
              {savingClub ? "Saving…" : "Create club"}
            </button>
            <button
              type="button"
              className="cbtn sm"
              disabled={savingClub}
              onClick={() => setCreateOpen(false)}
            >
              Cancel
            </button>
          </div>
        </form>
      ) : null}

      {loading ? <p className="h-note hw-v2-status">Loading…</p> : null}
      {!loading && error ? <p className="h-note hw-v2-status">{error}</p> : null}
      {!loading && !error && clubs.length === 0 ? (
        <p className="h-note hw-v2-status">No active reading clubs.</p>
      ) : null}

      {!loading && clubs.length > 0 ? (
        <div className="hw-v2-club-list">
          {clubs.map((club) => (
            <article key={club.id} className="lib-slab hw-v2-club-card">
              <div className={`hw-v2-club-card__head${club.story_cover ? " has-cover" : ""}`}>
                {club.story_cover ? (
                  <img
                    className="hw-v2-club-card__cover"
                    src={club.story_cover}
                    alt={club.story_title || club.title}
                    loading="lazy"
                  />
                ) : null}
                <div className="hw-v2-club-card__meta">
                  <div className="hw-v2-club-card__title-row">
                    <h3 className="hw-v2-club-card__title">{club.title}</h3>
                    {canManageEvents ? (
                      <button
                        type="button"
                        className="cbtn sm"
                        aria-expanded={cpClubId === club.id}
                        onClick={() => {
                          setCpClubId((prev) => (prev === club.id ? null : club.id));
                          setCpTitle("");
                          setCpChapter("");
                          setCpDue("");
                        }}
                      >
                        {cpClubId === club.id ? "Close" : "Add checkpoint"}
                      </button>
                    ) : null}
                  </div>
                  {club.story_title && club.story_title !== club.title ? (
                    club.story_url ? (
                      <a className="hw-v2-club-card__story" href={club.story_url}>
                        {club.story_title}
                      </a>
                    ) : (
                      <span className="hw-v2-club-card__story">{club.story_title}</span>
                    )
                  ) : club.story_url ? (
                    <a className="hw-v2-club-card__story" href={club.story_url}>
                      Open story
                    </a>
                  ) : null}
                </div>
              </div>

              {canManageEvents && cpClubId === club.id ? (
                <form
                  className="hw-v2-cp-form"
                  onSubmit={(e) => void handleAddCheckpoint(e, club.id)}
                >
                  <input
                    type="text"
                    className="e-in hw-v2-input"
                    value={cpTitle}
                    onChange={(e) => setCpTitle(e.target.value)}
                    placeholder="Checkpoint title"
                    maxLength={120}
                  />
                  <input
                    type="number"
                    min={1}
                    step={1}
                    className="e-in hw-v2-input hw-v2-input--ch"
                    value={cpChapter}
                    onChange={(e) => setCpChapter(e.target.value)}
                    placeholder="Ch."
                    aria-label="Target chapter"
                  />
                  <input
                    type="date"
                    className="e-in hw-v2-input"
                    value={cpDue}
                    onChange={(e) => setCpDue(e.target.value)}
                    aria-label="Due date"
                  />
                  <button type="submit" className="cbtn pri sm" disabled={savingCp}>
                    {savingCp ? "Saving…" : "Save"}
                  </button>
                </form>
              ) : null}

              {club.checkpoints.length === 0 ? (
                <p className="h-note">No checkpoints scheduled.</p>
              ) : (
                <ol className="hw-v2-checkpoints">
                  {club.checkpoints.map((checkpoint) => {
                    const veiled = isCheckpointVeiled(checkpoint, revealedIds);
                    const dueLabel = formatDueDate(checkpoint.due_at);
                    return (
                      <li
                        key={checkpoint.id}
                        className={veiled ? "hw-v2-checkpoint is-veiled" : "hw-v2-checkpoint"}
                      >
                        <div className="hw-v2-checkpoint__badges">
                          {checkpoint.target_chapter > 0 ? (
                            <span className="md-chip hw-v2-chapter-pill">
                              Ch. {checkpoint.target_chapter}
                            </span>
                          ) : null}
                          {dueLabel ? (
                            <span className="hw-v2-checkpoint__due">{dueLabel}</span>
                          ) : null}
                        </div>

                        {veiled ? (
                          <div className="hw-v2-veil" role="region" aria-label="Spoiler veil">
                            <span className="hw-v2-veil__label">Spoiler veil</span>
                            <button
                              type="button"
                              className="cbtn sm hw-v2-veil__btn"
                              onClick={() =>
                                setRevealedIds((prev) => revealCheckpointId(prev, checkpoint.id))
                              }
                            >
                              Reveal anyway
                            </button>
                          </div>
                        ) : (
                          <div className="hw-v2-checkpoint__open">
                            <span className="hw-v2-checkpoint__name">{checkpoint.title}</span>
                            {checkpoint.thread_url ? (
                              <a className="cbtn sm hw-v2-checkpoint__link" href={checkpoint.thread_url}>
                                Discussion
                              </a>
                            ) : null}
                          </div>
                        )}
                      </li>
                    );
                  })}
                </ol>
              )}
            </article>
          ))}
        </div>
      ) : null}
    </div>
  );
}
