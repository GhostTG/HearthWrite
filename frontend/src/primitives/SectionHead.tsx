import type { ReactNode } from "react";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";

type SectionHeadProps = {
  title: string;
  kicker?: string;
  meta?: ReactNode;
  className?: string;
  id?: string;
};

export function SectionHead({ title, kicker, meta, className = "", id }: SectionHeadProps) {
  return (
    <header className={["hw-pg-section-head", className].filter(Boolean).join(" ")}>
      {kicker ? <p className="hw-pg-section-head__kicker">{kicker}</p> : null}
      <h2 className="hw-pg-section-head__title" id={id}>
        {title}
      </h2>
      {meta ? <p className="hw-pg-section-head__meta">{meta}</p> : null}
    </header>
  );
}
