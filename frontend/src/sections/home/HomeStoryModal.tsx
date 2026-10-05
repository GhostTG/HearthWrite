import type { CSSProperties } from "react";
import { createPortal } from "react-dom";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import type { CardDTO } from "../../types/card";
import "./popular-rail.css";

export type HomeStoryDetail = {
  story: CardDTO;
  origin: DOMRect;
};

type HomeStoryModalProps = {
  detail: HomeStoryDetail;
  entered: boolean;
  titleId: string;
  onClose: () => void;
};

/**
 * Home story-detail modal (cover, genre, title, meta, excerpt, Open story).
 * Shared by Popular rail and Hidden Gems so laptop/desktop click opens the
 * same detail surface as phone. Markup + classes unchanged from the original
 * Popular modal (popular-rail.css `.hw-home-popular-modal*`).
 */
export function HomeStoryModal({ detail, entered, titleId, onClose }: HomeStoryModalProps) {
  const story = detail.story;
  const bucket = genreBucketFromSlug(story.genre || "", undefined);
  const readUrl = story.chapter_url || story.url || "#";

  return createPortal(
    <div
      className={`hw-home-popular-modal${entered ? " hw-home-popular-modal--open" : ""}`}
      role="presentation"
      onClick={onClose}
    >
      <div
        className="hw-home-popular-modal__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        style={
          {
            "--hw-spine-origin-x": `${detail.origin.left + detail.origin.width / 2}px`,
            "--hw-spine-origin-y": `${detail.origin.top + detail.origin.height / 2}px`,
            "--hw-popular-modal-bg": genreColorToken(bucket),
          } as CSSProperties
        }
        onClick={(event) => event.stopPropagation()}
      >
        <button
          type="button"
          className="hw-home-popular-modal__close"
          onClick={onClose}
          aria-label="Close"
        >
          ×
        </button>
        <div className="hw-home-popular-modal__body">
          <div className="hw-home-popular-modal__cover-wrap" aria-hidden="true">
            {story.cover ? (
              <img
                className="hw-home-popular-modal__cover-img"
                src={story.cover}
                alt=""
                loading="lazy"
                decoding="async"
              />
            ) : (
              <div className="hw-home-popular-modal__cover-fallback" />
            )}
          </div>
          <div className="hw-home-popular-modal__copy">
            {story.genre ? (
              <Text variant="label" as="p" className="hw-home-popular-modal__genre">
                {story.genre}
              </Text>
            ) : null}
            <Text
              variant="title"
              as="h3"
              id={titleId}
              className="hw-home-popular-modal__story-title"
            >
              {story.title}
            </Text>
            <Text variant="meta" as="p" className="hw-home-popular-modal__meta">
              {[
                story.author,
                story.rating > 0 ? `★ ${story.rating.toFixed(1)}` : "",
                story.readers > 0 ? `${story.readers} readers` : "",
              ]
                .filter(Boolean)
                .join(" · ")}
            </Text>
            {story.excerpt ? (
              <Text variant="body" as="p" className="hw-home-popular-modal__excerpt">
                {story.excerpt}
              </Text>
            ) : null}
            <div className="hw-home-popular-modal__actions">
              <Button href={readUrl} variant="primary" size="small">
                Open story
                <Icon name="chevron" />
              </Button>
            </div>
          </div>
        </div>
      </div>
    </div>,
    document.body,
  );
}
