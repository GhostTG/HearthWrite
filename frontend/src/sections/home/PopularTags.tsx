import { useId, useMemo } from "react";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import type { PopularTagDTO } from "../../types/home";
import "./popular-tags.css";

type PopularTagsProps = {
  tags?: PopularTagDTO[];
};

function formatCount(count: number): string {
  if (!Number.isFinite(count) || count <= 0) return "0";
  if (count >= 1000) return `${(count / 1000).toFixed(count >= 10000 ? 0 : 1)}k`;
  return String(Math.round(count));
}

export function PopularTags({ tags = [] }: PopularTagsProps) {
  const titleId = useId();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const items = useMemo(
    () =>
      (tags ?? [])
        .filter((tag) => tag?.name && tag?.slug)
        .slice(0, 24),
    [tags],
  );

  if (!items.length) return null;

  return (
    <section
      data-hw-section="home.popular-tags"
      className="hw-popular-tags"
      aria-labelledby={titleId}
    >
      <header className="hw-popular-tags__header">
        <Text variant="label" as="h2" id={titleId} className="hw-popular-tags__title">
          Popular tags
        </Text>
        <a className="hw-popular-tags__all" href={exploreUrl}>
          Explore →
        </a>
      </header>
      <ul className="hw-popular-tags__list">
        {items.map((tag) => (
          <li key={tag.slug}>
            <a className="hw-popular-tags__chip" href={tag.url || exploreUrl}>
              <span className="hw-popular-tags__name">{tag.name}</span>
              <span className="hw-popular-tags__count">{formatCount(tag.count)}</span>
            </a>
          </li>
        ))}
      </ul>
    </section>
  );
}
