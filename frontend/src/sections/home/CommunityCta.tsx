import { useId } from "react";
import { Button } from "../../primitives/Button";
import { Stack } from "../../primitives/Stack";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import { roomUiEnabled } from "../../lib/roomUi";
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

function RoomHearth({ cta }: CommunityCtaProps) {
  const uid = useId().replace(/:/g, "");
  const stone = `hwHearthStone${uid}`;
  const glow = `hwHearthGlow${uid}`;
  const communities = hwBootUrl("communitiesUrl", "/communities/");
  return (
    <section data-hw-section="home.cta" className="hw-room-hearth">
      <div className="hw-room-hearth__fire" aria-hidden="true">
        <svg viewBox="0 0 440 340">
          <defs>
            <linearGradient id={stone} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stopColor="var(--hw-room-stone-a)" />
              <stop offset="1" stopColor="var(--hw-room-stone-b)" />
            </linearGradient>
            <radialGradient id={glow} cx="0.5" cy="0.85" r="0.7">
              <stop offset="0" stopColor="var(--hw-room-flame-4)" stopOpacity="0.95" />
              <stop offset="0.3" stopColor="var(--hw-room-flame-2)" stopOpacity="0.7" />
              <stop offset="0.7" stopColor="var(--hw-room-flame-0)" stopOpacity="0.25" />
              <stop offset="1" stopColor="var(--hw-room-near)" stopOpacity="0" />
            </radialGradient>
          </defs>
          {Array.from({ length: 9 }, (_, row) => {
            const y = 70 + row * 28;
            const off = row % 2 ? 0 : 26;
            return Array.from({ length: 8 }, (_, k) => (
              <rect
                key={`${row}-${k}`}
                x={60 + off + (k - 1) * 52}
                y={y}
                width="50"
                height="26"
                rx="3"
                fill={`url(#${stone})`}
                opacity={0.75 + ((row + k) % 3) * 0.08}
              />
            ));
          })}
          <rect x="40" y="52" width="360" height="22" rx="2" fill="var(--hw-room-stone-edge)" />
          <rect x="40" y="52" width="360" height="3" fill="var(--hw-room-wood-hi)" />
          <rect x="34" y="70" width="372" height="6" fill="var(--hw-room-near)" />
          <path d="M130 340 V190 Q130 130 220 130 Q310 130 310 190 V340 Z" fill="var(--hw-room-near)" />
          <path d="M130 340 V190 Q130 130 220 130 Q310 130 310 190 V340 Z" fill={`url(#${glow})`} />
          <path d="M176 330 C170 290 196 270 194 236 C214 262 210 280 222 290 C226 262 238 248 236 214 C262 250 270 290 262 330 Z" fill="var(--hw-room-flame-1)" />
          <path d="M192 330 C190 300 206 290 206 266 C220 286 220 300 226 306 C230 290 238 280 240 262 C254 290 254 312 248 330 Z" fill="var(--hw-room-flame-3)" />
          <path d="M206 330 C206 314 214 306 216 292 C224 306 226 318 232 330 Z" fill="var(--hw-room-flame-4)" />
          <rect x="70" y="18" width="10" height="34" fill="var(--hw-room-paper)" />
          <path d="M75 4 C79 10 79 14 75 18 C71 14 71 10 75 4 Z" fill="var(--hw-room-flame-3)" />
        </svg>
        <span className="hw-room-hearth__ember hw-room-hearth__ember--a" />
        <span className="hw-room-hearth__ember hw-room-hearth__ember--b" />
        <span className="hw-room-hearth__ember hw-room-hearth__ember--c" />
      </div>
      <div className="hw-room-hearth__copy">
        <p className="hw-room-kicker">Join the hearth</p>
        <h2 className="hw-room-hearth__title">{cta.title}</h2>
        <p className="hw-room-hearth__body">{cta.body}</p>
        <div className="hw-room-hearth__acts">
          <a className="hw-room-read" href={cta.action_url}>
            {cta.action_label}
          </a>
          <a className="hw-room-read hw-room-read--ol" href={communities}>
            Communities
          </a>
        </div>
      </div>
    </section>
  );
}

export function CommunityCta({ cta }: CommunityCtaProps) {
  if (roomUiEnabled()) return <RoomHearth cta={cta} />;
  return (
    <section data-hw-section="home.cta" className="hw-motif-flow">
      {/* Surface tone=hearth defaults to sparse hearth — no second EmberField */}
      <Surface tone="hearth" className="hw-home-cta">
        <CommunityCtaTexture />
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
