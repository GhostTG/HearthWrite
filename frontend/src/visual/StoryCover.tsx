import type { AnchorHTMLAttributes, ButtonHTMLAttributes, CSSProperties, ReactNode } from "react";
import type { BookPresentation } from "./types";
import "./tokens/object.css";
import "./lighting.css";
import "./story-cover.css";

type SharedCoverProps = {
  title: string;
  presentation: BookPresentation;
  cover?: string;
  priority?: boolean;
  className?: string;
  style?: CSSProperties;
  children?: ReactNode;
};

export type StoryCoverButtonProps = SharedCoverProps &
  Omit<ButtonHTMLAttributes<HTMLButtonElement>, "className" | "style" | "children"> & {
    href?: undefined;
  };

export type StoryCoverLinkProps = SharedCoverProps &
  Omit<AnchorHTMLAttributes<HTMLAnchorElement>, "className" | "style" | "children" | "href"> & {
    href: string;
  };

export type StoryCoverStaticProps = SharedCoverProps & {
  href?: undefined;
  type?: never;
  onClick?: never;
};

export type StoryCoverProps = StoryCoverButtonProps | StoryCoverLinkProps | StoryCoverStaticProps;

/**
 * Cover-facing book object — thickness, page peek, material dye, optional cover art.
 * Reuses `deriveBookPresentation` for dye/material. Home imports this from `visual/`.
 */
export function StoryCover(props: StoryCoverProps) {
  const { title, presentation, cover = "", priority = false, className = "", style, children, ...rest } = props;
  const p = presentation;
  const hasArt = Boolean(cover);
  const accessibleName = title;
  const rootClass = [
    "hw-story-cover",
    `hw-story-cover--${p.material}`,
    `hw-story-cover--binding-${p.binding}`,
    `hw-story-cover--ornament-${p.ornament}`,
    `hw-story-cover--type-${p.typeTreatment}`,
    hasArt ? "hw-story-cover--has-art" : "",
    className.trim(),
  ]
    .filter(Boolean)
    .join(" ");

  const mergedStyle = {
    ...p.styleVars,
    ...style,
  } as CSSProperties;

  const inner = (
    <span className="hw-story-cover__lift">
      <span className="hw-story-cover__shadow hw-object-contact-shadow" aria-hidden="true" />
      <span className="hw-story-cover__pages" aria-hidden="true" />
      <span className="hw-story-cover__body" aria-hidden={hasArt ? true : undefined}>
        {hasArt ? (
          <img
            className="hw-story-cover__art"
            src={cover}
            alt=""
            loading={priority ? "eager" : "lazy"}
            decoding="async"
            fetchPriority={priority ? "high" : undefined}
          />
        ) : null}
        <span className="hw-story-cover__grain" />
      </span>
      <span className="hw-story-cover__thickness" aria-hidden="true" />
      <span className="hw-story-cover__highlight hw-object-highlight" aria-hidden="true" />
      <span className="hw-story-cover__ao hw-object-ao" aria-hidden="true" />
      <span className="hw-story-cover__ornament" aria-hidden="true" />
      {!hasArt ? (
        <span className="hw-story-cover__imprint">
          {title}
        </span>
      ) : null}
      {children}
    </span>
  );

  if ("href" in rest && rest.href) {
    const { href, ...linkRest } = rest;
    return (
      <a className={rootClass} style={mergedStyle} href={href} aria-label={accessibleName} title={title} {...linkRest}>
        {inner}
      </a>
    );
  }

  if ("onClick" in rest && rest.onClick) {
    const buttonRest = rest as ButtonHTMLAttributes<HTMLButtonElement>;
    return (
      <button
        type={buttonRest.type ?? "button"}
        className={rootClass}
        style={mergedStyle}
        aria-label={accessibleName}
        title={title}
        {...buttonRest}
      >
        {inner}
      </button>
    );
  }

  return (
    <div className={rootClass} style={mergedStyle} aria-label={accessibleName} title={title}>
      {inner}
    </div>
  );
}
