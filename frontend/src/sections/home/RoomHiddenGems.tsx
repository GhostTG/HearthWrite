import { useId, useMemo, type CSSProperties } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import { RoomFollowButton } from "./RoomFollowButton";
import { RoomTitleCover } from "./RoomTitleCover";
import { countLabel, decodeTitle } from "./roomFormat";

type RoomHiddenGemsProps = {
  stories: CardDTO[];
};

/** Fan mullions in the arch, from the transom centre out to the arch edge. */
const FAN = Array.from({ length: 7 }, (_, index) => {
  const t = Math.PI * ((index + 1) / 8);
  return `M500 300 L${(500 - 520 * Math.cos(t)).toFixed(1)} ${(300 - 320 * Math.sin(t)).toFixed(1)}`;
});

const STARS: Array<[number, number, number]> = [
  [140, 210, 2.2],
  [220, 140, 1.6],
  [300, 90, 2.4],
  [380, 170, 1.4],
  [460, 60, 1.8],
  [560, 130, 1.5],
  [820, 200, 2],
  [870, 250, 1.4],
  [260, 250, 1.3],
  [640, 70, 1.6],
];

/**
 * Hidden Gems: one great arched window at night. The arch, moon and fan mullions
 * are SVG; the panes are a CSS grid of glass with a story in each. The window
 * collapses to the stories that exist (max 4 per row); leftover panes in a
 * partial last row are plain night glass. Moonlight falls through onto the sill.
 */
export function RoomHiddenGems({ stories }: RoomHiddenGemsProps) {
  const titleId = useId();
  const skyId = useId();
  const haloId = useId();
  const real = useMemo(() => stories.filter((story) => story && !story.is_dummy && story.id > 0).slice(0, 8), [stories]);
  const cols = Math.max(1, Math.min(4, real.length));
  const paneCount = real.length ? Math.ceil(real.length / cols) * cols : 0;
  const panes = Array.from({ length: paneCount }, (_, index) => real[index] ?? null);
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/?sort_by=hidden_gem");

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

      <div className="hw-room-gems__window" style={{ ["--hw-room-gems-cols" as string]: cols } as CSSProperties}>
        <div className="hw-room-gems__casing">
          <svg className="hw-room-gems__arch" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-hidden="true">
            <defs>
              <linearGradient id={skyId} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stopColor="var(--hw-room-sky0)" />
                <stop offset="0.6" stopColor="var(--hw-room-sky1)" />
                <stop offset="1" stopColor="var(--hw-room-sky2)" />
              </linearGradient>
            </defs>
            <path d="M0 300 L0 290 A500 290 0 0 1 1000 290 L1000 300 Z" fill={`url(#${skyId})`} />
            {STARS.map(([cx, cy, r]) => (
              <ellipse key={`${cx}-${cy}`} cx={cx} cy={cy} rx={r} ry={r * 1.6} fill="var(--hw-room-paper)" opacity="0.8" />
            ))}
            {FAN.map((d) => (
              <path key={d} d={d} fill="none" stroke="var(--hw-room-wood)" strokeWidth="7" />
            ))}
            <path d="M440 300 A60 60 0 0 1 560 300" fill="var(--hw-room-wood)" />
          </svg>
          <svg className="hw-room-gems__moon" viewBox="0 0 120 120" aria-hidden="true">
            <defs>
              <radialGradient id={haloId}>
                <stop offset="0.3" stopColor="var(--hw-room-shaft-col)" stopOpacity="0.55" />
                <stop offset="1" stopColor="var(--hw-room-shaft-col)" stopOpacity="0" />
              </radialGradient>
            </defs>
            <circle cx="60" cy="60" r="58" fill={`url(#${haloId})`} />
            <circle cx="60" cy="60" r="20" fill="var(--hw-room-paper)" />
            <circle cx="70" cy="53" r="17" fill="var(--hw-room-sky0)" />
          </svg>
          <div className="hw-room-gems__panes">
            {panes.map((story, index) =>
              story ? (
                <article key={story.id} className="hw-room-gems__pane">
                  <a className="hw-room-gems__cover-link" href={story.url} aria-label={`Open ${decodeTitle(story.title)}`}>
                    {story.cover ? (
                      <img className="hw-room-gems__cover" src={story.cover} alt="" width={120} height={180} />
                    ) : (
                      <RoomTitleCover title={story.title} genre={story.genre} className="hw-room-gems__cover" />
                    )}
                  </a>
                  <h3 className="hw-room-gems__name" title={decodeTitle(story.title)}>
                    {decodeTitle(story.title)}
                  </h3>
                  <p className="hw-room-gems__meta">
                    {[countLabel(story.readers, "reader"), story.rating > 0 ? `${story.rating.toFixed(1)} ★` : ""]
                      .filter(Boolean)
                      .join(" · ")}
                  </p>
                  <RoomFollowButton storyId={story.id} title={story.title} />
                </article>
              ) : (
                <div key={`glass-${index}`} className="hw-room-gems__pane hw-room-gems__pane--glass" aria-hidden="true" />
              ),
            )}
          </div>
          <span className="hw-room-gems__beams" aria-hidden="true" />
        </div>
        <div className="hw-room-gems__sill" aria-hidden="true" />
        <div className="hw-room-gems__spill" aria-hidden="true" />
      </div>
    </section>
  );
}
