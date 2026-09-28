import { EmberField } from "../../components/EmberField";
import { Button } from "../../primitives/Button";
import { Stack } from "../../primitives/Stack";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { HomeCta } from "../../types/home";
import "./community-cta.css";

type CommunityCtaProps = {
  cta: HomeCta;
};

/** Soft geometry etched into the panel — not a logo sticker. */
function CommunityCtaTexture() {
  return (
    <div className="hw-home-cta__texture" aria-hidden="true">
      <svg
        className="hw-home-cta__geometry"
        viewBox="0 0 640 280"
        xmlns="http://www.w3.org/2000/svg"
        focusable="false"
        preserveAspectRatio="xMaxYMid slice"
      >
        <defs>
          <radialGradient id="hw-cta-glow" cx="78%" cy="48%" r="42%">
            <stop offset="0%" stopColor="rgba(196,90,34,0.22)" />
            <stop offset="55%" stopColor="rgba(196,90,34,0.08)" />
            <stop offset="100%" stopColor="rgba(196,90,34,0)" />
          </radialGradient>
        </defs>
        <ellipse cx="500" cy="140" rx="220" ry="160" fill="url(#hw-cta-glow)" />
        {/* Nested community rings */}
        <circle cx="520" cy="140" r="118" fill="none" stroke="rgba(196,90,34,0.16)" strokeWidth="1.25" />
        <circle cx="520" cy="140" r="86" fill="none" stroke="rgba(138,90,43,0.14)" strokeWidth="1" />
        <circle cx="520" cy="140" r="54" fill="none" stroke="rgba(196,90,34,0.2)" strokeWidth="1.25" />
        {/* Diamond lattice */}
        <g fill="none" stroke="rgba(196,90,34,0.18)" strokeWidth="1.1">
          <path d="M520 72 L552 104 L520 136 L488 104 Z" />
          <path d="M520 144 L544 168 L520 192 L496 168 Z" />
          <path d="M456 140 L476 160 L456 180 L436 160 Z" />
          <path d="M584 140 L604 160 L584 180 L564 160 Z" />
        </g>
        <g fill="rgba(196,90,34,0.12)">
          <path d="M520 118 L530 128 L520 138 L510 128 Z" />
          <path d="M420 86 L428 94 L420 102 L412 94 Z" />
          <path d="M610 188 L618 196 L610 204 L602 196 Z" />
        </g>
        {/* Soft arc guides */}
        <path
          d="M360 40 C430 70 470 110 490 160"
          fill="none"
          stroke="rgba(196,90,34,0.12)"
          strokeWidth="1.25"
          strokeLinecap="round"
        />
        <path
          d="M350 240 C420 210 470 180 500 150"
          fill="none"
          stroke="rgba(138,90,43,0.12)"
          strokeWidth="1.25"
          strokeLinecap="round"
        />
        {/* Corner ticks */}
        <path d="M24 24 H56 M24 24 V56" stroke="rgba(196,90,34,0.2)" strokeWidth="1.5" strokeLinecap="round" />
        <path d="M24 256 H56 M24 256 V224" stroke="rgba(196,90,34,0.16)" strokeWidth="1.5" strokeLinecap="round" />
      </svg>
    </div>
  );
}

export function CommunityCta({ cta }: CommunityCtaProps) {
  return (
    <section data-hw-section="home.cta" className="hw-motif-flow">
      <Surface tone="hearth" className="hw-home-cta">
        <CommunityCtaTexture />
        <EmberField density="dense" motion="hearth" className="hw-home-cta__embers" />
        <Stack gap="md" className="hw-home-cta__copy">
          <Text variant="title" as="h2" className="hw-home-cta__title">
            {cta.title}
          </Text>
          <Text variant="body" as="p" className="hw-home-cta__body">
            {cta.body}
          </Text>
        </Stack>
        <Button href={cta.action_url} size="lg" className="hw-home-cta__button">
          {cta.action_label}
        </Button>
      </Surface>
      <footer className="hw-home-footer">
        <Text variant="title" as="div" className="hw-home-footer__title">
          {cta.footer_title}
        </Text>
        <Text variant="meta" as="p" className="hw-home-footer__tagline">
          {cta.footer_tagline}
        </Text>
      </footer>
    </section>
  );
}
