import { useMemo, useState } from "react";
import { decode, type H3Genre, type H3Story } from "./h3data";
import { exploreUrl } from "./homeH3Urls";
import { Arrow } from "../../../shared/h3/icons";
import { CoverFace, formatCompact } from "../../../shared/h3/shelf";
import { openStoryPreview, useStoryModal } from "../../../shared/story-modal";

export function BrowseByGenre({ genres, stories }: { genres: H3Genre[]; stories: Record<string, H3Story> }) {
  const modal = useStoryModal();
  const tabs = useMemo(() => {
    const out: { genre: H3Genre; picks: H3Story[] }[] = [];
    const all = Object.values(stories);
    for (const g of genres) {
      const ids = g.ids?.length ? g.ids : [g.top, ...(g.flats || [])].filter((id) => id > 0);
      const picks = [...new Set(ids)].map((id) => stories[String(id)]).filter(Boolean).slice(0, 6);
      if (!picks.length) picks.push(...all.filter((s) => s.genres?.some((t) => t.slug === g.slug)).slice(0, 6));
      if (picks.length) out.push({ genre: g, picks });
      if (out.length >= 8) break;
    }
    return out;
  }, [genres, stories]);

  const [activeSlug, setActiveSlug] = useState("");
  const current = tabs.find((t) => t.genre.slug === activeSlug) ?? tabs[0];
  if (!current) return null;

  const base = exploreUrl();
  const exploreGenreHref = current.genre.url || `${base}${base.includes("?") ? "&" : "?"}genre=${encodeURIComponent(current.genre.slug)}`;

  return (
    <section className="sec bg-sec" aria-label="Browse by genre">
      <div className="sh">
        <h2 className="st">Browse by genre</h2>
      </div>
      <div className="bg-tabs-row" role="tablist" aria-label="Story genres">
        <div className="bg-tabs-scroll">
          {tabs.map(({ genre }) => {
            const on = genre.slug === current.genre.slug;
            return (
              <button
                key={genre.slug}
                type="button"
                role="tab"
                aria-selected={on}
                className={`bg-tab${on ? " on" : ""}`}
                onClick={() => setActiveSlug(genre.slug)}
              >
                {decode(genre.name)}
                <span>{genre.stories}</span>
              </button>
            );
          })}
        </div>
        <a className="bg-tab-go" href={exploreGenreHref}>
          Explore {decode(current.genre.name)}
          <Arrow />
        </a>
      </div>
      <div className="bg-strip-well" role="tabpanel" aria-label={`${decode(current.genre.name)} stories`}>
        <div className="bg-strip-row">
          {current.picks.map((s) => {
            const rating = Number(s.rating) || 0;
            const ch = Math.max(0, Math.round(Number(s.chapters) || 0));
            return (
              <a
                key={s.id}
                className="bg-scard"
                href={s.url}
                onClick={(e) => {
                  if (!openStoryPreview(modal, { ...s, rating, chapters: ch, genres: s.genres.map((g) => g.name) }, e.currentTarget)) return;
                  e.preventDefault();
                }}
              >
                <span className="bg-scov">
                  <CoverFace s={s} w={46} />
                </span>
                <span className="bg-stx">
                  <b>{decode(s.title)}</b>
                  {s.author ? <span className="au">{decode(s.author)}</span> : null}
                  <span className="st">
                    {rating > 0 ? <><i className="star" aria-hidden="true">★</i> {rating.toFixed(1)}</> : null}
                    {rating > 0 && ch > 0 ? " · " : ""}
                    {ch > 0 ? `${ch} ch` : rating <= 0 && s.views > 0 ? `${formatCompact(s.views)} views` : ""}
                  </span>
                </span>
              </a>
            );
          })}
        </div>
      </div>
    </section>
  );
}
