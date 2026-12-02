import type { ReactNode } from "react";
import { Flame } from "./icons";

export type FooterLink = { label: string; url: string };

export function SiteFooterH3({
  homeHref,
  links,
  year = new Date().getFullYear(),
}: {
  homeHref: string;
  links: FooterLink[];
  year?: number;
}) {
  return (
    <footer className="foot cfoot">
      <a className="flogo" href={homeHref}>
        <Flame />
        Hearthwrite
      </a>
      <nav aria-label="Footer">
        {links.map((l) => (
          <a key={l.label} href={l.url}>
            {l.label}
          </a>
        ))}
      </nav>
      <span className="meta">© {year} Hearthwrite</span>
    </footer>
  );
}

export function SiteFooterH3Slot({ children }: { children: ReactNode }) {
  return <footer className="foot cfoot">{children}</footer>;
}