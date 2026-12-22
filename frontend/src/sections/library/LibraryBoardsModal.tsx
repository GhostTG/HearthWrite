import { useEffect, useMemo, useState } from "react";
import { decode } from "../home/h3/h3data";
import type { CardDTO } from "../../types/card";
import type { LibraryActivityItemDTO, LibraryWeeklyStatsDTO } from "../../types/library";

type ActivityFilter = "all" | "review" | "post" | "comment" | "reading";

function formatDate(raw: string): string {
  if (!raw) return "";
  const d = new Date(raw.replace(" ", "T") + (raw.includes("Z") ? "" : "Z"));
  if (Number.isNaN(d.getTime())) return raw;
  return d.toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" });
}

function useModalEffects(onClose: () => void) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") onClose();
    };
    window.addEventListener("keydown", onKey);
    document.body.style.overflow = "hidden";
    return () => {
      window.removeEventListener("keydown", onKey);
      document.body.style.overflow = "";
    };
  }, [onClose]);
}

/** Dedicated Full Reading Stats modal: lifetime totals, most read stories & top genres. */
export function LibraryFullStatsModal({
  stats,
  onClose,
}: {
  stats?: LibraryWeeklyStatsDTO;
  onClose: () => void;
}) {
  useModalEffects(onClose);

  const mostRead = stats?.most_read ?? [];
  const topGenres = stats?.top_genres ?? [];
  const topTags = stats?.top_tags ?? [];
  const maxGenre = Math.max(1, ...topGenres.map((g) => g.count));
  const maxTag = Math.max(1, ...topTags.map((t) => t.count));

  return (
    <div className="hw-lib-board-modal" role="dialog" aria-modal="true" aria-label="Full Reading Stats">
      <div className="hw-lib-board-modal__backdrop" onClick={onClose} />
      <div className="hw-lib-board-modal__sheet">
        <header className="hw-lib-board-modal__head">
          <h2 className="hw-lib-board-modal__title">Reading Stats</h2>
          <button type="button" className="cbtn sm" onClick={onClose} aria-label="Close reading stats">
            Close
          </button>
        </header>

        <div className="hw-lib-board-modal__body">
          <div className="hw-lib-full-stats">
            <div className="hw-lib-full-kpis hw-lib-full-kpis--4">
              <article className="md-well hw-lib-kpi">
                <span>All-time minutes</span>
                <b>{(stats?.all_time_minutes ?? stats?.minutes_total ?? 0).toLocaleString()}</b>
              </article>
              <article className="md-well hw-lib-kpi">
                <span>All-time chapters</span>
                <b>{(stats?.all_time_chapters ?? stats?.chapters_week ?? 0).toLocaleString()}</b>
              </article>
              <article className="md-well hw-lib-kpi">
                <span>All-time words</span>
                <b>{(stats?.all_time_words ?? stats?.words_week ?? 0).toLocaleString()}</b>
              </article>
              <article className="md-well hw-lib-kpi">
                <span>Stories completed</span>
                <b>{(stats?.stories_completed ?? 0).toLocaleString()}</b>
              </article>
            </div>

            <div className="hw-lib-full-cols hw-lib-full-cols--2">
              <section className="md-well hw-lib-full-panel">
                <h3>Most Read Stories</h3>
                {mostRead.length ? (
                  <ol className="hw-lib-most-read">
                    {mostRead.map((item, idx) => (
                      <li key={item.id} className="hw-lib-mr-row">
                        <span className="hw-lib-mr-rank">{idx + 1}</span>
                        {item.cover ? (
                          <img className="hw-lib-mr-cov" src={item.cover} alt="" width="34" height="50" loading="lazy" />
                        ) : (
                          <span className="hw-lib-mr-cov hw-lib-mr-cov--empty" aria-hidden="true" />
                        )}
                        <div className="hw-lib-mr-info">
                          <a href={item.url || "#"}>{decode(item.title)}</a>
                          {item.author ? <span>by {decode(item.author)}</span> : null}
                        </div>
                        <div className="hw-lib-mr-stat">
                          <b>{item.minutes.toLocaleString()} min</b>
                          <span>{item.chapters} {item.chapters === 1 ? "ch" : "chs"}</span>
                        </div>
                      </li>
                    ))}
                  </ol>
                ) : (
                  <p className="hw-lib-empty-note">Read chapters to populate your most read shortlist.</p>
                )}
              </section>

              <div className="hw-lib-full-right-stack">
                <section className="md-well hw-lib-full-panel">
                  <h3>Top Genres</h3>
                  {topGenres.length ? (
                    <div className="hw-lib-full-bars">
                      {topGenres.map((g) => (
                        <div key={g.name} className="hw-lib-full-bar-row">
                          <span className="hw-lib-full-bar-lbl">{g.name}</span>
                          <div className="hw-lib-full-bar-track">
                            <i style={{ width: `${Math.max(10, Math.round((g.count / maxGenre) * 100))}%` }} />
                          </div>
                          <b>{g.count}</b>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <p className="hw-lib-empty-note">Shelve stories to build your genre breakdown.</p>
                  )}
                </section>

                <section className="md-well hw-lib-full-panel">
                  <h3>Top Tags</h3>
                  {topTags.length ? (
                    <div className="hw-lib-full-bars">
                      {topTags.map((t) => (
                        <div key={t.name} className="hw-lib-full-bar-row">
                          <span className="hw-lib-full-bar-lbl">{t.name}</span>
                          <div className="hw-lib-full-bar-track">
                            <i style={{ width: `${Math.max(10, Math.round((t.count / maxTag) * 100))}%` }} />
                          </div>
                          <b>{t.count}</b>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <p className="hw-lib-empty-note">Shelve tagged stories to see your favorite tropes and themes.</p>
                  )}
                </section>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

/** Dedicated Full Reading History modal opened from the Reading Streak card: compact responsive 26-week heatmap + streak stats. */
export function LibraryReadingHistoryModal({
  stats,
  onClose,
}: {
  stats?: LibraryWeeklyStatsDTO;
  onClose: () => void;
}) {
  useModalEffects(onClose);
  const heatmap = stats?.heatmap ?? [];
  const [hovered, setHovered] = useState<{ date: string; minutes: number } | null>(null);
  const activeDays = heatmap.filter((c) => c.minutes > 0).length;
  const totalWindowMinutes = heatmap.reduce((sum, c) => sum + c.minutes, 0);

  return (
    <div className="hw-lib-board-modal" role="dialog" aria-modal="true" aria-label="Full Reading History">
      <div className="hw-lib-board-modal__backdrop" onClick={onClose} />
      <div className="hw-lib-board-modal__sheet hw-lib-board-modal__sheet--history">
        <header className="hw-lib-board-modal__head">
          <h2 className="hw-lib-board-modal__title">Full Reading History</h2>
          <button type="button" className="cbtn sm" onClick={onClose} aria-label="Close full reading history">
            Close
          </button>
        </header>

        <div className="hw-lib-board-modal__body">
          <div className="hw-lib-full-stats">
            <div className="hw-lib-full-kpis hw-lib-full-kpis--4">
              <article className="md-well hw-lib-kpi">
                <span>Current streak</span>
                <b>{stats?.streak_current ?? 0}d</b>
              </article>
              <article className="md-well hw-lib-kpi">
                <span>Longest streak</span>
                <b>{stats?.streak_best ?? 0}d</b>
              </article>
              <article className="md-well hw-lib-kpi">
                <span>Active days (6 mo)</span>
                <b>{activeDays}</b>
              </article>
              <article className="md-well hw-lib-kpi">
                <span>Grace tokens</span>
                <b>{stats?.streak_freezes ?? 0}</b>
              </article>
            </div>

            <section className="md-well hw-lib-full-panel hw-lib-heatmap-panel">
              <div className="hw-lib-heatmap-head">
                <h3>26-Week Reading Heatmap</h3>
                <span className="hw-lib-heatmap-meta" aria-live="polite">
                  {hovered
                    ? `${formatDate(hovered.date)} · ${hovered.minutes} min read`
                    : `${activeDays} active days · ${totalWindowMinutes.toLocaleString()} min in the last 6 months`}
                </span>
              </div>

              <div className="hw-lib-heatmap-scroll">
                <div className="hw-lib-heatmap-wrap">
                  <div className="hw-lib-heatmap-days" aria-hidden="true">
                    <span>Mon</span>
                    <span>Wed</span>
                    <span>Fri</span>
                  </div>
                  <div
                    className="hw-lib-heatmap-grid hw-lib-heatmap-grid--compact"
                    role="img"
                    aria-label={`26-week reading heatmap: ${activeDays} active days`}
                    onMouseLeave={() => setHovered(null)}
                  >
                    {heatmap.map((cell) => (
                      <button
                        key={cell.date}
                        type="button"
                        className={`hw-lib-hm-cell hw-lib-hm-cell--compact hw-lib-hm-cell--l${cell.level}`}
                        title={`${cell.date}: ${cell.minutes} min`}
                        aria-label={`${cell.date}: ${cell.minutes} minutes read`}
                        onMouseEnter={() => setHovered({ date: cell.date, minutes: cell.minutes })}
                        onFocus={() => setHovered({ date: cell.date, minutes: cell.minutes })}
                      />
                    ))}
                  </div>
                </div>
              </div>

              <div className="hw-lib-heatmap-legend" aria-hidden="true">
                <span>Less</span>
                <i className="hw-lib-hm-cell hw-lib-hm-cell--compact hw-lib-hm-cell--l0" />
                <i className="hw-lib-hm-cell hw-lib-hm-cell--compact hw-lib-hm-cell--l1" />
                <i className="hw-lib-hm-cell hw-lib-hm-cell--compact hw-lib-hm-cell--l2" />
                <i className="hw-lib-hm-cell hw-lib-hm-cell--compact hw-lib-hm-cell--l3" />
                <i className="hw-lib-hm-cell hw-lib-hm-cell--compact hw-lib-hm-cell--l4" />
                <span>More</span>
              </div>
            </section>
          </div>
        </div>
      </div>
    </div>
  );
}

/** Dedicated Activity History modal: filterable chronological log of reviews, posts, comments & reading history. */
export function LibraryActivityModal({
  activity,
  readingHistory,
  onClose,
}: {
  activity: LibraryActivityItemDTO[];
  readingHistory: CardDTO[];
  onClose: () => void;
}) {
  const [filter, setFilter] = useState<ActivityFilter>("all");
  useModalEffects(onClose);

  const readingItems = useMemo<LibraryActivityItemDTO[]>(
    () =>
      readingHistory
        .filter((s) => s.id > 0 && !s.is_dummy)
        .map((s) => ({
          id: `read:${s.id}`,
          kind: "reading",
          title: decode(s.title),
          context: s.author ? `Read · by ${decode(s.author)}` : "Reading history",
          excerpt: s.genre ? `${s.genre}${s.chapters ? ` · ${s.chapters} chapters` : ""}` : "",
          rating: null,
          url: s.chapter_url || s.url || "",
          created_at: "",
        })),
    [readingHistory],
  );

  const combined = useMemo(() => [...activity, ...readingItems], [activity, readingItems]);
  const counts = useMemo(
    () => ({
      all: combined.length,
      review: activity.filter((i) => i.kind === "review").length,
      post: activity.filter((i) => i.kind === "post").length,
      comment: activity.filter((i) => i.kind === "comment").length,
      reading: readingItems.length,
    }),
    [activity, combined.length, readingItems.length],
  );

  const visibleActivity = useMemo(() => {
    if (filter === "all") return combined;
    if (filter === "reading") return readingItems;
    return activity.filter((i) => i.kind === filter);
  }, [activity, combined, filter, readingItems]);

  return (
    <div className="hw-lib-board-modal" role="dialog" aria-modal="true" aria-label="Activity History">
      <div className="hw-lib-board-modal__backdrop" onClick={onClose} />
      <div className="hw-lib-board-modal__sheet">
        <header className="hw-lib-board-modal__head">
          <h2 className="hw-lib-board-modal__title">Activity History</h2>
          <button type="button" className="cbtn sm" onClick={onClose} aria-label="Close activity history">
            Close
          </button>
        </header>

        <div className="hw-lib-board-modal__body">
          <div className="hw-lib-activity">
            <div className="hw-lib-activity__filters" role="tablist" aria-label="Filter activity history">
              {(
                [
                  ["all", "All"],
                  ["review", "Reviews"],
                  ["post", "Posts"],
                  ["comment", "Comments"],
                  ["reading", "Reading"],
                ] as const
              ).map(([id, label]) => (
                <button
                  key={id}
                  type="button"
                  role="tab"
                  aria-selected={filter === id}
                  className={`clay-pill hw-lib-act-pill${filter === id ? " is-active" : ""}`}
                  onClick={() => setFilter(id)}
                >
                  {label} <b>{counts[id]}</b>
                </button>
              ))}
            </div>

            {visibleActivity.length ? (
              <ul className="hw-lib-activity__list">
                {visibleActivity.map((item) => (
                  <li key={item.id} className="md-well hw-lib-act-row">
                    <div className="hw-lib-act-row__top">
                      <span className={`hw-lib-act-tag hw-lib-act-tag--${item.kind}`}>
                        {item.context}
                      </span>
                      {item.rating !== null && item.rating > 0 ? (
                        <span className="hw-lib-act-rating">{item.rating.toFixed(1)} / 5</span>
                      ) : null}
                      {item.created_at ? (
                        <time className="hw-lib-act-date">{formatDate(item.created_at)}</time>
                      ) : null}
                    </div>
                    <h4 className="hw-lib-act-title">
                      {item.url ? <a href={item.url}>{item.title}</a> : item.title}
                    </h4>
                    {item.excerpt ? <p className="hw-lib-act-excerpt">{item.excerpt}</p> : null}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="hw-lib-empty-note">No matching activity recorded yet.</p>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
