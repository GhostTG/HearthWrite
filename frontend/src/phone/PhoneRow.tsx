import type { ReactNode } from "react";

type PhoneRowProps = {
  href: string;
  title: string;
  meta?: string;
  cover?: ReactNode;
};

/** Cover, clamped title, one meta line. The whole row is the hit target. */
export function PhoneRow({ href, title, meta, cover }: PhoneRowProps) {
  return (
    <a className="hw-phone-row" href={href}>
      {cover ? <span className="hw-phone-row__cover">{cover}</span> : null}
      <span className="hw-phone-row__copy">
        <span className="hw-phone-row__title">{title}</span>
        {meta ? <span className="hw-phone-row__meta">{meta}</span> : null}
      </span>
    </a>
  );
}
