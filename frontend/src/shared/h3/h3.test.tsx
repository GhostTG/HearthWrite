import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { SiteFooterH3, SiteFooterH3Slot } from "./footer";
import { FollowPill } from "./follow-pill";
import { fitShelfGap } from "./shelfFit";
import { Book, CapStats, H3ShelfProvider, Lnk } from "./shelf";
import type { CardDTO } from "../../types/card";

const card: CardDTO = {
  id: 5,
  title: "Test story",
  url: "/stories/test/",
  cover: "",
  author: "Ada",
  genre: "",
  rating: 4.25,
  readers: 0,
  views: 1200,
  chapters: 3,
  excerpt: "",
};

describe("shared H3 components", () => {
  it("renders the site footer links and supplied year", () => {
    const markup = renderToStaticMarkup(
      <SiteFooterH3
        homeHref="/"
        year={2026}
        links={[{ label: "About", url: "/about/" }]}
      />,
    );

    expect(markup).toContain('aria-label="Footer"');
    expect(markup).toContain('href="/about/">About</a>');
    expect(markup).toContain("© 2026 Hearthwrite");
  });

  it("renders footer slots and hides non-followable entities", () => {
    expect(renderToStaticMarkup(<SiteFooterH3Slot><span>Custom footer</span></SiteFooterH3Slot>))
      .toContain("<span>Custom footer</span>");

    expect(renderToStaticMarkup(
      <FollowPill
        uid={7}
        name="Ada"
        followable={false}
        following={false}
        loggedIn={false}
        loginUrl="/login/"
        boot={{ ajaxUrl: "/ajax", nonce: "", restUrl: "/wp-json/" }}
      />,
    )).toBe("");
  });

  it("links guests to sign in and exposes the initial follow state", () => {
    const guest = renderToStaticMarkup(
      <FollowPill
        uid={7}
        name="Ada"
        followable
        following={false}
        loggedIn={false}
        loginUrl="/login/"
        boot={{ ajaxUrl: "/ajax", nonce: "", restUrl: "/wp-json/" }}
      />,
    );
    const following = renderToStaticMarkup(
      <FollowPill
        uid={7}
        name="Ada"
        followable
        following
        loggedIn
        loginUrl="/login/"
        boot={{ ajaxUrl: "/ajax", nonce: "", restUrl: "/wp-json/" }}
      />,
    );

    expect(guest).toContain('href="/login/"');
    expect(guest).toContain('aria-label="Follow Ada"');
    expect(following).toContain('aria-pressed="true"');
    expect(following).toContain('aria-label="Following Ada"');
  });

  it("fits whole covers without negative gaps when the track is narrow", () => {
    expect(fitShelfGap({ trackWidth: 500, coverW: 100, padL: 20, padR: 20, minGap: 10 }))
      .toEqual({ cols: 4, gap: 20, inner: 460 });
    expect(fitShelfGap({ trackWidth: 80, coverW: 100, padL: 20, padR: 20, minGap: 12 }))
      .toEqual({ cols: 1, gap: 12, inner: 40 });
  });

  it("renders a cover fallback, ranked marker, and optional overlay", () => {
    const markup = renderToStaticMarkup(
      <H3ShelfProvider value={{
        openPreview: () => {},
        boot: { ajaxUrl: "/ajax", nonce: "", restUrl: "/wp-json/" },
      }}>
        <Book card={card} w={144} rank={2} overlay={false} />
      </H3ShelfProvider>,
    );

    expect(markup).toContain('href="/stories/test/"');
    expect(markup).toContain("<b>Test story</b>");
    expect(markup).toContain('<span class="rk top">2</span>');
    expect(markup).not.toContain("View more");
    expect(renderToStaticMarkup(<Lnk href="" />)).toBe("");
  });

  it("formats stats and retains zero views and chapters without a rating", () => {
    const markup = renderToStaticMarkup(<CapStats card={card} />);
    expect(markup).toContain("4.3");
    expect(markup).toContain("1.2k");
    expect(markup).toContain('title="Chapters"');

    const noRating = renderToStaticMarkup(
      <CapStats card={{ ...card, rating: 0, views: 0, chapters: 0 }} />,
    );
    expect(noRating).not.toContain('title="Rating"');
    expect(noRating).toContain('title="Views"');
    expect(noRating).toContain('title="Chapters"');
  });
});
