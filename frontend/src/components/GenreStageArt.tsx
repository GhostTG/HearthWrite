import { useId } from "react";
import type { GenreBucket } from "../types/genre";

type ArtProps = { bucket: GenreBucket };

/**
 * Slice 2b: flat geometric silhouettes only — solid fills, hard edges, no
 * painted gradients, gloss, glow, or soft vignette. Pulse tiles stay readable
 * at treemap size. Hex literals are budgets.json allow-list only.
 */
export function GenreStageArt({ bucket }: ArtProps) {
  const s = useId().replace(/[^A-Za-z0-9_-]/g, "");
  switch (bucket) {
    case "fantasy":
      return <FantasyArt p={`hw-ge-fan${s}`} />;
    case "sci_fi":
      return <SciFiArt p={`hw-ge-sf${s}`} />;
    case "romance":
      return <RomanceArt p={`hw-ge-rom${s}`} />;
    case "mystery":
      return <MysteryArt p={`hw-ge-mys${s}`} />;
    case "thriller":
      return <ThrillerArt p={`hw-ge-thr${s}`} />;
    case "horror":
      return <HorrorArt p={`hw-ge-hor${s}`} />;
    case "adventure":
      return <AdventureArt p={`hw-ge-adv${s}`} />;
    case "action":
      return <ActionArt p={`hw-ge-act${s}`} />;
    case "drama":
      return <DramaArt p={`hw-ge-dra${s}`} />;
    case "comedy":
      return <ComedyArt p={`hw-ge-com${s}`} />;
    default:
      return <FantasyArt p={`hw-ge-fan${s}`} />;
  }
}

const svgProps = {
  className: "hw-genre-stage-art__svg",
  viewBox: "0 0 640 480",
  xmlns: "http://www.w3.org/2000/svg",
  "aria-hidden": true as const,
  focusable: false as const,
  preserveAspectRatio: "xMidYMid slice",
};

/** Flat copy-side shade (hard cut, no soft gradient). */
function FlatShade({ ink = "#050302" }: { ink?: string }) {
  return <rect x="0" y="0" width="220" height="480" fill={ink} opacity="0.28" />;
}

function FantasyArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#1a0b06" />
      <rect x="0" y="300" width="640" height="180" fill="#120a07" />
      <path d="M360 300 L420 140 L480 300 Z" fill="#7a2e18" />
      <path d="M440 300 L520 90 L600 300 Z" fill="#4a2e18" />
      <rect x="470" y="200" width="18" height="36" fill="#ffd27a" />
      <circle cx="520" cy="70" r="28" fill="#fff4dc" />
      <FlatShade />
    </svg>
  );
}

function SciFiArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#0a1030" />
      <circle cx="520" cy="120" r="70" fill="#1c0e08" />
      <circle cx="540" cy="108" r="18" fill="#b9a278" />
      <rect x="300" y="260" width="260" height="40" fill="#1c0e08" />
      <path d="M280 280 L360 220 L560 220 L620 280 Z" fill="#120a07" />
      <rect x="400" y="236" width="50" height="12" fill="#b9a278" />
      <rect x="470" y="236" width="30" height="12" fill="#ffd27a" />
      <FlatShade ink="#050302" />
    </svg>
  );
}

function RomanceArt({ p }: { p: string }) {
  // Dinner for two: flat chairs, table, glasses, roses — no candle glow.
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#1a0b06" />
      <rect x="0" y="360" width="640" height="120" fill="#120a07" />
      <path d="M220 200 H300 V360 H280 V220 H240 V360 H220 Z" fill="#4a2e18" />
      <path d="M220 200 Q260 176 300 200" fill="#2a1810" />
      <path d="M480 190 H560 V360 H540 V210 H500 V360 H480 Z" fill="#4a2e18" />
      <path d="M480 190 Q520 166 560 190" fill="#2a1810" />
      <ellipse cx="390" cy="300" rx="200" ry="28" fill="#5c4a32" />
      <path d="M200 300 L210 360 Q390 390 570 360 L580 300 Z" fill="#b9a278" />
      <ellipse cx="390" cy="300" rx="190" ry="22" fill="#fff4dc" />
      <path d="M320 250 H350 L344 290 H326 Z" fill="#7a2e18" />
      <path d="M318 248 H352 L346 292 C344 300 328 300 326 292 Z" fill="none" stroke="#fff4dc" strokeWidth="2" />
      <line x1="335" y1="292" x2="335" y2="318" stroke="#fff4dc" strokeWidth="2" />
      <ellipse cx="335" cy="320" rx="10" ry="3" fill="#fff4dc" />
      <path d="M430 248 H460 L454 288 H436 Z" fill="#7a2e18" />
      <path d="M428 246 H462 L456 290 C454 298 438 298 436 290 Z" fill="none" stroke="#fff4dc" strokeWidth="2" />
      <line x1="445" y1="290" x2="445" y2="316" stroke="#fff4dc" strokeWidth="2" />
      <ellipse cx="445" cy="318" rx="10" ry="3" fill="#fff4dc" />
      <circle cx="390" cy="278" r="10" fill="#7a2e18" />
      <circle cx="404" cy="274" r="8" fill="#8f4027" />
      <circle cx="378" cy="274" r="7" fill="#8f4027" />
      <rect x="386" y="250" width="8" height="28" fill="#fff4dc" />
      <path d="M390 236 L396 250 L384 250 Z" fill="#b85c3a" />
      <FlatShade />
    </svg>
  );
}

function MysteryArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#120a07" />
      <rect x="340" y="80" width="200" height="320" fill="#1c0e08" />
      <rect x="400" y="200" width="28" height="60" fill="#e0c070" />
      <circle cx="420" cy="230" r="4" fill="#050302" />
      <path d="M300 400 H580 V420 H300 Z" fill="#050302" />
      <FlatShade />
    </svg>
  );
}

function ThrillerArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#050302" />
      <rect x="0" y="0" width="260" height="480" fill="#1a0b06" />
      <rect x="380" y="0" width="260" height="480" fill="#120a07" />
      <path d="M300 80 L360 400 L280 400 Z" fill="#7a2e18" />
      <rect x="330" y="160" width="14" height="180" fill="#b89c84" />
      <FlatShade />
    </svg>
  );
}

function HorrorArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#050302" />
      <path d="M280 420 L340 120 L400 120 L460 420 Z" fill="#1a0b06" />
      <rect x="360" y="200" width="24" height="36" fill="#fff4dc" />
      <circle cx="480" cy="80" r="36" fill="#fff4dc" />
      <rect x="0" y="380" width="640" height="100" fill="#120a07" />
      <FlatShade />
    </svg>
  );
}

function AdventureArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#1a0b06" />
      <path d="M0 280 L200 160 L360 260 L520 120 L640 220 V480 H0 Z" fill="#8a6a2a" />
      <path d="M0 340 L240 260 L400 320 L640 240 V480 H0 Z" fill="#4a2e18" />
      <circle cx="520" cy="90" r="32" fill="#ffd27a" />
      <FlatShade />
    </svg>
  );
}

function ActionArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#120a07" />
      <path d="M260 100 L420 200 L300 360 L180 240 Z" fill="#7a2e18" />
      <circle cx="360" cy="220" r="40" fill="#b85c3a" />
      <path d="M400 180 L560 120 L540 160 L600 200 Z" fill="#ffd27a" />
      <FlatShade />
    </svg>
  );
}

function DramaArt({ p }: { p: string }) {
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#1c0e08" />
      <rect x="280" y="60" width="280" height="360" fill="#2a1810" />
      <path d="M280 60 Q420 20 560 60" fill="#8a6a2a" />
      <rect x="390" y="200" width="60" height="220" fill="#3c261b" />
      <circle cx="420" cy="320" r="6" fill="#ffd27a" />
      <FlatShade />
    </svg>
  );
}

function ComedyArt({ p }: { p: string }) {
  // Twin comedy / tragedy masks: flat geometric silhouettes (no emoji face).
  void p;
  return (
    <svg {...svgProps}>
      <rect width="640" height="480" fill="#7a2e18" />
      <rect x="0" y="390" width="640" height="90" fill="#2a1810" />
      {/* comedy mask (left) */}
      <path
        d="M280 95 C210 95 175 165 175 230 C175 310 220 365 280 365 C340 365 385 310 385 230 C385 165 350 95 280 95 Z"
        fill="#ffd27a"
      />
      <ellipse cx="245" cy="205" rx="22" ry="28" fill="#1a0b06" />
      <ellipse cx="315" cy="205" rx="22" ry="28" fill="#1a0b06" />
      <path d="M235 275 C255 310 305 310 325 275 C305 295 255 295 235 275 Z" fill="#1a0b06" />
      <rect x="272" y="70" width="16" height="36" fill="#8a6a2a" />
      {/* tragedy mask (right, slightly behind) */}
      <path
        d="M455 110 C390 110 360 175 360 235 C360 310 400 360 455 360 C510 360 550 310 550 235 C550 175 520 110 455 110 Z"
        fill="#fff4dc"
      />
      <ellipse cx="422" cy="215" rx="20" ry="26" fill="#1a0b06" />
      <ellipse cx="488" cy="215" rx="20" ry="26" fill="#1a0b06" />
      <path d="M415 295 C435 265 475 265 495 295 C475 280 435 280 415 295 Z" fill="#1a0b06" />
      <path d="M400 175 C420 160 440 160 445 175" fill="none" stroke="#1a0b06" strokeWidth="8" strokeLinecap="round" />
      <path d="M465 175 C470 160 490 160 510 175" fill="none" stroke="#1a0b06" strokeWidth="8" strokeLinecap="round" />
      <rect x="447" y="82" width="16" height="36" fill="#8a6a2a" />
      <FlatShade />
    </svg>
  );
}
