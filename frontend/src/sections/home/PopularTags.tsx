import { useId, useLayoutEffect, useMemo, useRef } from "react";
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

/**
 * Cap chips to whole tags that fit inside the fixed list box.
 * Does not grow the container - hides any chip that would clip.
 */
function fitVisibleTags(list: HTMLUListElement) {
  const items = Array.from(list.children) as HTMLElement[];
  for (const li of items) {
    li.hidden = false;
  }

  // Phone/tablet uses horizontal scroll - never hide chips there.
  const style = getComputedStyle(list);
  const scrollX = style.overflowX === "auto" || style.overflowX === "scroll";
  if (scrollX) return;

  const maxBottom = list.clientHeight;
  const maxRight = list.clientWidth;
  if (maxBottom <= 0 || maxRight <= 0) return;

  let clipping = false;
  for (const li of items) {
    if (clipping) {
      li.hidden = true;
      continue;
    }
    // 1px tolerance for subpixel rounding
    const bottom = li.offsetTop + li.offsetHeight;
    const right = li.offsetLeft + li.offsetWidth;
    if (bottom > maxBottom + 1 || right > maxRight + 1) {
      li.hidden = true;
      clipping = true;
    }
  }
}

export function PopularTags({ tags = [] }: PopularTagsProps) {
  const titleId = useId();
  const listRef = useRef<HTMLUListElement>(null);
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const items = useMemo(
    () =>
      (tags ?? [])
        .filter((tag) => tag?.name && tag?.slug)
        .slice(0, 24),
    [tags],
  );

  useLayoutEffect(() => {
    const list = listRef.current;
    if (!list || !items.length) return;

    const run = () => fitVisibleTags(list);
    run();

    const ro = new ResizeObserver(run);
    ro.observe(list);
    window.addEventListener("resize", run);
    return () => {
      ro.disconnect();
      window.removeEventListener("resize", run);
    };
  }, [items]);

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
      <ul className="hw-popular-tags__list" ref={listRef}>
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
