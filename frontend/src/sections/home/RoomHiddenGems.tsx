import { useId, useMemo } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import { RoomFollowButton } from "./RoomFollowButton";
import { formatCompact } from "./roomFormat";

type RoomHiddenGemsProps = {
  stories: CardDTO[];
};

const STARS: Array<[number, number, number]> = [
  [120, 48, 1.2],
  [180, 86, 0.8],
  [250, 36, 1.1],
  [310, 72, 0.7],
  [470, 42, 1],
  [610, 58, 1.3],
  [680, 28, 0.8],
  [150, 120, 0.7],
  [560, 110, 0.9],
  [720, 96, 0.7],
];

function spokePath(index: number, count: number): string {
  const t = Math.PI * (index / (count - 1));
  const x = 400 - 380 * Math.cos(t);
  const y = 200 - 190 * Math.sin(t);
  return `M400 200 L${x.toFixed(1)} ${y.toFixed(1)}`;
}

export function RoomHiddenGems({ stories }: RoomHiddenGemsProps) {
  const titleId = useId();
  const skyId = useId();
  const real = useMemo(() => stories.filter((story) => story && !story.is_dummy && story.id > 0).slice(0, 8), [stories]);
  const panes = Array.from({ length: 8 }, (_, index) => real[index] ?? null);
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/?sort_by=hidden_gem");
  const spokes = Array.from({ length: 9 }, (_, index) => spokePath(index, 9));

  return (
    <section className="hw-room-gems" data-hw-section="home.gems" aria-labelledby={titleId}>
      <header className="hw-room-gems__head">
        <div>
          <p className="hw-room-kicker">Quiet quality</p>
          <h2 id={titleId} className="hw-room-title">
            Hidden Gems
          </h2>
          <p className="hw-room-sub">One great window, a moonlit gem in every pane</p>
        </div>
        <a className="hw-room-viewall" href={exploreUrl}>
          View all
        </a>
      </header>
      {real.length === 0 ? <p className="hw-room-empty">Hidden gems are still warming. Explore while the window fills.</p> : null}

      <div className="hw-room-gems__window">
        <div className="hw-room-gems__lunette">
          <svg viewBox="0 0 800 200" preserveAspectRatio="xMidYMax meet" aria-hidden="true">
            <defs>
              <linearGradient id={skyId} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stopColor="var(--hw-room-sky0)" />
                <stop offset="0.55" stopColor="var(--hw-room-sky1)" />
                <stop offset="1" stopColor="var(--hw-room-sky2)" />
              </linearGradient>
            </defs>
            <path d="M20 200 A380 190 0 0 1 780 200 Z" fill={`url(#${skyId})`} />
            {spokes.map((d) => (
              <path key={d} d={d} fill="none" stroke="var(--hw-room-wood)" strokeWidth="2.5" opacity="0.85" />
            ))}
            {STARS.map(([cx, cy, r]) => (
              <circle key={`${cx}-${cy}`} cx={cx} cy={cy} r={r} fill="var(--hw-room-paper)" opacity="0.85" />
            ))}
            <g>
              <circle cx="560" cy="62" r="22" fill="var(--hw-room-shaft-col)" />
              <circle cx="572" cy="54" r="18" fill="var(--hw-room-sky0)" />
            </g>
            <path
              d="M20 200 A380 190 0 0 1 780 200"
              fill="none"
              stroke="var(--hw-room-paper)"
              strokeWidth="10"
              opacity="0.18"
            />
            <path d="M12 200 A392 198 0 0 1 788 200" fill="none" stroke="var(--hw-room-wood)" strokeWidth="18" />
            <path d="M28 200 A372 182 0 0 1 772 200" fill="none" stroke="var(--hw-room-wood-hi)" strokeWidth="2" opacity="0.65" />
          </svg>
        </div>
        <div className="hw-room-gems__body">
          <div className="hw-room-gems__panes">
            {panes.map((story, index) =>
              story ? (
                <article key={story.id} className="hw-room-gems__pane">
                  <a className="hw-room-gems__cover-link" href={story.url} aria-label={`Open ${story.title}`}>
                    {story.cover ? (
                      <img className="hw-room-gems__cover" src={story.cover} alt="" width={120} height={180} />
                    ) : (
                      <span className="hw-room-gems__cover hw-room-gems__cover--empty">No cover</span>
                    )}
                  </a>
                  <h3 className="hw-room-gems__name">{story.title}</h3>
                  <p className="hw-room-gems__meta">
                    {[
                      `${formatCompact(story.readers)} readers`,
                      story.rating > 0 ? story.rating.toFixed(1) : "",
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                  </p>
                  <RoomFollowButton storyId={story.id} title={story.title} />
                </article>
              ) : (
                <div key={`open-${index}`} className="hw-room-gems__pane hw-room-gems__pane--open" aria-hidden="true" />
              ),
            )}
          </div>
          <span className="hw-room-gems__frost" aria-hidden="true" />
        </div>
        <div className="hw-room-gems__sill" aria-hidden="true" />
      </div>
    </section>
  );
}
