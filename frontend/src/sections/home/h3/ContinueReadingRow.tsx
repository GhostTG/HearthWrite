import { useRef } from "react";
import { decode, tidyCaps, type H3ContinueItem } from "./h3data";
import { Arrow } from "../../../shared/h3/icons";
import { CoverFace, Lnk } from "../../../shared/h3/shelf";

export function ContinueReadingRow({ items, libraryUrl }: { items: H3ContinueItem[]; libraryUrl: string }) {
  const trackRef = useRef<HTMLDivElement>(null);
  if (items.length < 2) return null;
  const step = (dir: -1 | 1) => trackRef.current?.scrollBy({ left: dir * 640, behavior: "smooth" });
  const multi = items.length > 4;

  return (
    <section className="sec first cr-sec" aria-label="Continue reading">
      <div className="sh">
        <h2 className="st">Continue reading</h2>
        <Lnk href={libraryUrl} label="Your library" />
      </div>
      <div className="shelf-band cr-band">
        {multi && (
          <button type="button" className="snav snav--prev" aria-label="Previous continue reading" onClick={() => step(-1)}>
            <Arrow />
          </button>
        )}
        <div className="cr-well">
          <div ref={trackRef} className="cr-track" tabIndex={0} aria-label="Continue reading list">
            {items.map((item) => {
              const pct = Math.max(0, Math.min(100, Math.round(Number(item.pct) || 0)));
              return (
                <a className="cr-card" href={item.read_url || item.url} key={item.id}>
                  <span className="cr-cov">
                    <CoverFace s={item} w={54} />
                    <span className="cr-rib" aria-hidden="true" />
                  </span>
                  <span className="cr-body">
                    <span className="cr-top">
                      <b>{decode(item.title)}</b>
                      {item.has_new ? <span className="cr-new">New</span> : null}
                    </span>
                    {item.chapter ? <span className="cr-ch">{tidyCaps(decode(item.chapter))}</span> : null}
                    <span className="cr-prog">
                      <span className="cr-bar" aria-hidden="true">
                        <i style={{ width: `${Math.max(4, pct)}%` }} />
                      </span>
                      <span className="cr-meta">
                        <em>{pct}%</em>
                        {item.left ? ` · ${item.left}` : ""}
                      </span>
                    </span>
                  </span>
                </a>
              );
            })}
          </div>
        </div>
        {multi && (
          <button type="button" className="snav snav--next" aria-label="Next continue reading" onClick={() => step(1)}>
            <Arrow />
          </button>
        )}
      </div>
    </section>
  );
}
