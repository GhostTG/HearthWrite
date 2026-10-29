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
        <svg viewBox="0 -22 440 362" overflow="visible">
          <defs>
            <linearGradient id={stone} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stopColor="color-mix(in srgb, var(--hw-room-stone-edge) 62%, var(--hw-room-wood))" />
              <stop offset="1" stopColor="color-mix(in srgb, var(--hw-room-stone-a) 70%, var(--hw-room-wood))" />
            </linearGradient>
            <radialGradient id={glow} cx="0.5" cy="0.85" r="0.7">
              <stop offset="0" stopColor="var(--hw-room-flame-4)" stopOpacity="0.95" />
              <stop offset="0.3" stopColor="var(--hw-room-flame-2)" stopOpacity="0.7" />
              <stop offset="0.7" stopColor="var(--hw-room-flame-0)" stopOpacity="0.25" />
              <stop offset="1" stopColor="var(--hw-room-near)" stopOpacity="0" />
            </radialGradient>
            <linearGradient id={`${stone}M`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stopColor="var(--hw-room-wood-hi)" />
              <stop offset="0.22" stopColor="var(--hw-room-desk-top)" />
              <stop offset="0.7" stopColor="var(--hw-room-wood)" />
              <stop offset="1" stopColor="var(--hw-room-desk-body)" />
            </linearGradient>
            <radialGradient id={`${glow}H`} cx="0.5" cy="0.78" r="0.62">
              <stop offset="0" stopColor="var(--hw-room-flame-2)" stopOpacity="0.38" />
              <stop offset="0.55" stopColor="var(--hw-room-flame-0)" stopOpacity="0.12" />
              <stop offset="1" stopColor="var(--hw-room-flame-0)" stopOpacity="0" />
            </radialGradient>
            <linearGradient id={`${glow}S`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stopColor="var(--hw-room-near)" />
              <stop offset="0.6" stopColor="var(--hw-room-near)" stopOpacity="0.4" />
              <stop offset="1" stopColor="var(--hw-room-near)" stopOpacity="0" />
            </linearGradient>
          </defs>
          {/* Chimney breast: mortar behind, warm-stone bricks, firelight on the face. */}
          <rect x="52" y="74" width="336" height="250" fill="color-mix(in srgb, var(--hw-room-stone-a) 40%, var(--hw-room-wall-b, var(--hw-room-back)))" />
          <rect x="28" y="324" width="384" height="18" fill="var(--hw-room-wall-b, var(--hw-room-back))" />
          {Array.from({ length: 10 }, (_, row) => {
            const y = 76 + row * 26.4;
            const off = row % 2 ? 0 : 24;
            return Array.from({ length: 8 }, (_, k) => {
              const x = 30 + off + k * 48;
              const x0 = Math.max(54, x);
              const x1 = Math.min(386, x + 46);
              if (x1 - x0 < 6) return null;
              return (
                <rect
                  key={`${row}-${k}`}
                  x={x0}
                  y={y}
                  width={x1 - x0}
                  height="24"
                  rx="2"
                  fill={`url(#${stone})`}
                  opacity={0.78 + ((row * 3 + k) % 4) * 0.06}
                />
              );
            });
          })}
          <rect x="52" y="74" width="336" height="266" fill={`url(#${glow}H)`} />
          {/* Walnut mantel shelf with a brass bead, corbel under it. */}
          <rect x="44" y="71" width="352" height="6" fill="var(--hw-room-near)" opacity="0.45" />
          <rect x="28" y="44" width="384" height="16" rx="2" fill={`url(#${stone}M)`} />
          <rect x="28" y="44" width="384" height="1.6" fill="var(--hw-room-lamp-hi)" opacity="0.55" />
          <rect x="44" y="60" width="352" height="10" fill="var(--hw-room-wood)" />
          <rect x="44" y="69" width="352" height="2" fill="var(--hw-room-near)" opacity="0.8" />
          {/* Firebox: stone voussoir arch, soot falling into the opening, hearth slab. */}
          <path d="M120 340 V192 Q120 118 220 118 Q320 118 320 192 V340 Z" fill={`url(#${stone})`} />
          <path d="M120 340 V192 Q120 118 220 118 Q320 118 320 192 V340" fill="none" stroke="var(--hw-room-near)" strokeWidth="1.5" opacity="0.6" />
          <path d="M132 340 V194 Q132 132 220 132 Q308 132 308 194 V340 Z" fill="var(--hw-room-near)" />
          <path d="M132 340 V194 Q132 132 220 132 Q308 132 308 194 V340 Z" fill={`url(#${glow})`} />
          <path d="M132 260 V194 Q132 132 220 132 Q308 132 308 194 V260 Z" fill={`url(#${glow}S)`} />
          <path d="M176 330 C170 290 196 270 194 236 C214 262 210 280 222 290 C226 262 238 248 236 214 C262 250 270 290 262 330 Z" fill="var(--hw-room-flame-1)" />
          <path d="M192 330 C190 300 206 290 206 266 C220 286 220 300 226 306 C230 290 238 280 240 262 C254 290 254 312 248 330 Z" fill="var(--hw-room-flame-3)" />
          <path d="M206 330 C206 314 214 306 216 292 C224 306 226 318 232 330 Z" fill="var(--hw-room-flame-4)" />
          <rect x="168" y="326" width="104" height="8" rx="4" fill="var(--hw-room-desk-body)" />
          <rect x="182" y="320" width="80" height="7" rx="3.5" fill="var(--hw-room-wood)" transform="rotate(-4 222 324)" />
          <rect x="96" y="334" width="248" height="6" rx="1" fill="var(--hw-room-stone-edge)" opacity="0.8" />
          {/* Candle in a brass dish. */}
          <ellipse cx="75" cy="43" rx="11" ry="2.6" fill="var(--hw-spine-2)" />
          <rect x="70" y="14" width="10" height="28" rx="1" fill="var(--hw-room-paper)" />
          <path d="M75 0 C79 6 79 10 75 14 C71 10 71 6 75 0 Z" fill="var(--hw-room-flame-3)" />
          <circle cx="75" cy="8" r="12" fill="var(--hw-room-lamp-hi)" opacity="0.18" />
        </svg>
        <span className="hw-room-hearth__ember hw-room-hearth__ember--a" />
        <span className="hw-room-hearth__ember hw-room-hearth__ember--b" />
        <span className="hw-room-hearth__ember hw-room-hearth__ember--c" />
      </div>
      <div className="hw-room-hearth__copy">
        <h2 className="hw-room-hearth__title">Communities</h2>
        <div className="hw-room-hearth__acts">
          <a className="hw-room-read" href={cta.action_url || communities}>
            Join a community
          </a>
          <a className="hw-room-read hw-room-read--ol" href={communities}>
            Browse communities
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
