import { useId, useLayoutEffect, useMemo, useRef } from "react";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import { roomUiEnabled } from "../../lib/roomUi";
import { useRoomWall } from "./roomWallContext";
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
 * Never leaves zero visible when tags exist; does not grow the container.
 */
function fitVisibleTags(list: HTMLUListElement) {
  const items = Array.from(list.children) as HTMLElement[];
  if (!items.length) return;

  for (const li of items) {
    li.hidden = false;
  }

  // Phone/tablet uses horizontal scroll - never hide chips there.
  const style = getComputedStyle(list);
  const scrollX = style.overflowX === "auto" || style.overflowX === "scroll";
  if (scrollX) return;

  // Wait for a real layout box; leave all visible until then.
  const listRect = list.getBoundingClientRect();
  if (listRect.width < 8 || listRect.height < 8) return;

  let firstClip = -1;
  for (let i = 0; i < items.length; i++) {
    const r = items[i].getBoundingClientRect();
    // Compare to list box (not offsetParent) - offsetTop/Left were wrong and hid everything.
    if (r.bottom > listRect.bottom + 1 || r.right > listRect.right + 1) {
      firstClip = i;
      break;
    }
  }

  // Nothing overflows, or even the first chip would clip: keep all visible
  // (CSS overflow:hidden is the safety net; never show an empty list).
  if (firstClip <= 0) return;

  for (let i = firstClip; i < items.length; i++) {
    items[i].hidden = true;
  }
}

export function PopularTags({ tags = [] }: PopularTagsProps) {
  const titleId = useId();
  const room = roomUiEnabled();
  /* Wall: twelve drawers, two columns of six. */
  const wall = useRoomWall();
  const listRef = useRef<HTMLUListElement>(null);
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const items = useMemo(
    () =>
      (tags ?? [])
        .filter((tag) => tag?.name && tag?.slug)
        .slice(0, wall ? 12 : 24),
    [tags, wall],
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
      className={room ? `hw-popular-tags hw-room-tags${wall ? " hw-room-tags--drawers" : ""}` : "hw-popular-tags"}
      aria-labelledby={titleId}
    >
      <header className="hw-popular-tags__header">
        {wall ? <p className="hw-room-kicker">Find by feel</p> : null}
        <Text variant="label" as="h2" id={titleId} className="hw-popular-tags__title">
          Popular tags
        </Text>
        <a className="hw-popular-tags__all" href={exploreUrl}>
          {wall ? "All tags →" : room ? "All tags" : "Explore →"}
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
