import type { GenreBucket } from "../types/genre";

type ArtProps = { bucket: GenreBucket };

/**
 * Layered graphic-design stage art (SVG geometry + gradients).
 * Motifs stay readable at a glance: castle/wizard, hearts, clocks, etc.
 * Hearth Wash palette — charcoal, cream, ember, sage; no purple/neon.
 */
export function GenreStageArt({ bucket }: ArtProps) {
  switch (bucket) {
    case "fantasy":
      return <FantasyArt />;
    case "sci_fi":
      return <SciFiArt />;
    case "romance":
      return <RomanceArt />;
    case "mystery":
      return <MysteryArt />;
    case "thriller":
      return <ThrillerArt />;
    case "horror":
      return <HorrorArt />;
    case "adventure":
      return <AdventureArt />;
    case "action":
      return <ActionArt />;
    case "drama":
      return <DramaArt />;
    case "comedy":
      return <ComedyArt />;
    default:
      return <FantasyArt />;
  }
}

function FantasyArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-fan-sky" x1="0" y1="0" x2="0.25" y2="1">
          <stop offset="0%" stopColor="rgba(252,250,247,0.18)" />
          <stop offset="45%" stopColor="rgba(79,118,88,0.28)" />
          <stop offset="100%" stopColor="rgba(14,12,10,0.92)" />
        </linearGradient>
        <linearGradient id="hw-ge-fan-stone" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(48,42,36,0.95)" />
          <stop offset="100%" stopColor="rgba(12,10,9,0.98)" />
        </linearGradient>
        <radialGradient id="hw-ge-fan-glow" cx="68%" cy="26%" r="36%">
          <stop offset="0%" stopColor="rgba(252,250,247,0.4)" />
          <stop offset="40%" stopColor="rgba(196,90,34,0.16)" />
          <stop offset="100%" stopColor="rgba(196,90,34,0)" />
        </radialGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-fan-sky)" />
      <ellipse cx="440" cy="110" rx="150" ry="100" fill="url(#hw-ge-fan-glow)" />
      {/* Moon */}
      <circle cx="455" cy="100" r="42" fill="rgba(252,250,247,0.9)" />
      <circle cx="472" cy="90" r="36" fill="rgba(28,34,30,0.96)" />
      <g fill="rgba(252,250,247,0.5)">
        <circle cx="80" cy="60" r="1.5" />
        <circle cx="130" cy="44" r="1.2" />
        <circle cx="170" cy="78" r="1.6" />
        <circle cx="220" cy="38" r="1.1" />
        <circle cx="260" cy="66" r="1.3" />
      </g>
      {/* Hills */}
      <path d="M0 340 L120 270 L210 310 L310 240 L410 290 L520 230 L640 280 V480 H0 Z" fill="rgba(36,48,40,0.45)" />
      <path d="M0 380 L100 320 L190 355 L290 290 L390 340 L500 290 L640 340 V480 H0 Z" fill="rgba(18,16,14,0.82)" />
      {/* Castle — readable keep + towers */}
      <g fill="url(#hw-ge-fan-stone)">
        <rect x="300" y="168" width="120" height="172" />
        <rect x="268" y="210" width="40" height="130" />
        <rect x="412" y="222" width="44" height="118" />
        <rect x="288" y="148" width="28" height="42" />
        <rect x="404" y="156" width="24" height="50" />
        <rect x="348" y="132" width="22" height="44" />
        {/* Battlements */}
        <rect x="296" y="156" width="14" height="16" />
        <rect x="318" y="156" width="14" height="16" />
        <rect x="340" y="156" width="14" height="16" />
        <rect x="362" y="156" width="14" height="16" />
        <rect x="384" y="156" width="14" height="16" />
        <rect x="406" y="156" width="14" height="16" />
      </g>
      <g fill="rgba(252,220,170,0.45)">
        <rect x="324" y="210" width="14" height="20" rx="1" />
        <rect x="352" y="210" width="14" height="20" rx="1" />
        <rect x="380" y="210" width="14" height="20" rx="1" />
        <rect x="324" y="250" width="14" height="20" rx="1" />
        <rect x="352" y="250" width="14" height="20" rx="1" />
        <rect x="380" y="250" width="14" height="20" rx="1" />
        <rect x="278" y="248" width="12" height="16" rx="1" />
        <rect x="424" y="258" width="12" height="16" rx="1" />
      </g>
      <path d="M348 300 H372 V340 H348 Z" fill="rgba(8,7,6,0.9)" />
      {/* Wizard — pointed hat, cloak, staff */}
      <g fill="rgba(8,7,6,0.95)">
        <path d="M118 340 C112 300 118 270 138 255 C158 270 164 300 158 340 Z" />
        <path d="M138 255 L112 210 L164 210 Z" />
        <circle cx="138" cy="228" r="10" fill="rgba(252,236,210,0.35)" />
      </g>
      <path d="M168 210 V318" stroke="rgba(196,90,34,0.85)" strokeWidth="3.5" strokeLinecap="round" />
      <circle cx="168" cy="200" r="9" fill="rgba(252,230,180,0.75)" />
      <circle cx="168" cy="200" r="16" fill="none" stroke="rgba(252,230,180,0.28)" strokeWidth="2" />
      <ellipse cx="220" cy="370" rx="200" ry="24" fill="rgba(252,250,247,0.05)" />
      <rect x="0" y="420" width="640" height="60" fill="rgba(8,7,6,0.6)" />
    </svg>
  );
}

function SciFiArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-sf-sky" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="rgba(91,127,165,0.35)" />
          <stop offset="50%" stopColor="rgba(20,28,38,0.7)" />
          <stop offset="100%" stopColor="rgba(8,10,12,0.9)" />
        </linearGradient>
        <radialGradient id="hw-ge-sf-planet" cx="50%" cy="50%" r="50%">
          <stop offset="0%" stopColor="rgba(210,224,236,0.55)" />
          <stop offset="55%" stopColor="rgba(91,127,165,0.45)" />
          <stop offset="100%" stopColor="rgba(20,28,38,0.9)" />
        </radialGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-sf-sky)" />
      <g fill="rgba(252,250,247,0.45)">
        <circle cx="70" cy="60" r="1.2" />
        <circle cx="120" cy="90" r="1.5" />
        <circle cx="180" cy="40" r="1.1" />
        <circle cx="520" cy="70" r="1.4" />
        <circle cx="580" cy="110" r="1.2" />
        <circle cx="440" cy="48" r="1.6" />
      </g>
      {/* Orbital rings */}
      <ellipse cx="340" cy="230" rx="210" ry="72" fill="none" stroke="rgba(252,250,247,0.18)" strokeWidth="1.5" />
      <ellipse cx="340" cy="230" rx="168" ry="54" fill="none" stroke="rgba(91,127,165,0.35)" strokeWidth="1.2" />
      <ellipse cx="340" cy="230" rx="126" ry="38" fill="none" stroke="rgba(252,250,247,0.12)" strokeWidth="1" strokeDasharray="4 8" />
      {/* Planet */}
      <circle cx="340" cy="230" r="78" fill="url(#hw-ge-sf-planet)" />
      <path d="M270 210 C300 190 360 185 410 205" fill="none" stroke="rgba(252,250,247,0.2)" strokeWidth="6" strokeLinecap="round" />
      <path d="M268 250 C310 268 370 272 412 248" fill="none" stroke="rgba(20,28,38,0.35)" strokeWidth="8" strokeLinecap="round" />
      {/* Horizon instrument */}
      <path d="M40 390 H600" stroke="rgba(252,250,247,0.2)" strokeWidth="1.5" />
      <g stroke="rgba(252,250,247,0.35)" strokeWidth="1.5">
        <path d="M80 390 V378" />
        <path d="M160 390 V372" />
        <path d="M240 390 V378" />
        <path d="M320 390 V368" />
        <path d="M400 390 V378" />
        <path d="M480 390 V372" />
        <path d="M560 390 V378" />
      </g>
      <circle cx="520" cy="150" r="6" fill="rgba(252,250,247,0.75)" />
      <circle cx="520" cy="150" r="14" fill="none" stroke="rgba(252,250,247,0.25)" strokeWidth="1" />
      <rect x="0" y="420" width="640" height="60" fill="rgba(6,8,10,0.65)" />
    </svg>
  );
}

function RomanceArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-rom-sky" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(196,90,34,0.42)" />
          <stop offset="35%" stopColor="rgba(90,40,28,0.55)" />
          <stop offset="100%" stopColor="rgba(14,8,6,0.96)" />
        </linearGradient>
        <radialGradient id="hw-ge-rom-glow" cx="55%" cy="35%" r="48%">
          <stop offset="0%" stopColor="rgba(252,220,190,0.4)" />
          <stop offset="50%" stopColor="rgba(196,90,34,0.16)" />
          <stop offset="100%" stopColor="rgba(196,90,34,0)" />
        </radialGradient>
        <linearGradient id="hw-ge-rom-table" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(72,44,28,0.95)" />
          <stop offset="100%" stopColor="rgba(28,16,10,0.98)" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-rom-sky)" />
      <ellipse cx="340" cy="160" rx="220" ry="140" fill="url(#hw-ge-rom-glow)" />
      {/* Rain-streaked french doors behind the table */}
      <rect x="180" y="40" width="300" height="250" rx="4" fill="rgba(252,220,190,0.08)" stroke="rgba(252,250,247,0.28)" strokeWidth="3" />
      <path d="M330 40 V290 M180 140 H480" stroke="rgba(252,250,247,0.16)" strokeWidth="2" />
      <g stroke="rgba(252,250,247,0.12)" strokeWidth="1.5">
        <path d="M200 70 L230 110" />
        <path d="M250 55 L270 95" />
        <path d="M400 60 L430 105" />
        <path d="M440 80 L465 120" />
      </g>
      {/* Candlelit table for two — clear romance scene */}
      <ellipse cx="320" cy="360" rx="210" ry="48" fill="url(#hw-ge-rom-table)" />
      <ellipse cx="320" cy="352" rx="200" ry="36" fill="rgba(92,56,34,0.55)" />
      {/* Place settings */}
      <ellipse cx="250" cy="340" rx="28" ry="10" fill="rgba(252,240,220,0.2)" />
      <ellipse cx="390" cy="340" rx="28" ry="10" fill="rgba(252,240,220,0.2)" />
      {/* Wine glasses */}
      <g fill="none" stroke="rgba(252,240,220,0.75)" strokeWidth="2.5">
        <path d="M235 300 L235 320 C235 332 242 338 250 338 C258 338 265 332 265 320 L265 300" />
        <path d="M250 338 V352" />
        <path d="M240 352 H260" />
        <path d="M375 300 L375 320 C375 332 382 338 390 338 C398 338 405 332 405 320 L405 300" />
        <path d="M390 338 V352" />
        <path d="M380 352 H400" />
      </g>
      <path d="M238 318 H262" fill="none" stroke="rgba(196,90,34,0.45)" strokeWidth="6" strokeLinecap="round" />
      <path d="M378 318 H402" fill="none" stroke="rgba(196,90,34,0.45)" strokeWidth="6" strokeLinecap="round" />
      {/* Rose in a slim vase — centerpiece */}
      <path d="M318 352 V290" stroke="rgba(60,90,55,0.85)" strokeWidth="3" strokeLinecap="round" />
      <path d="M318 310 C300 300 298 280 312 275" fill="none" stroke="rgba(60,90,55,0.7)" strokeWidth="2" />
      <path d="M318 300 C336 292 340 274 326 270" fill="none" stroke="rgba(60,90,55,0.7)" strokeWidth="2" />
      <g fill="rgba(184,64,48,0.9)">
        <ellipse cx="318" cy="258" rx="16" ry="14" />
        <ellipse cx="308" cy="250" rx="10" ry="8" transform="rotate(-28 308 250)" />
        <ellipse cx="328" cy="250" rx="10" ry="8" transform="rotate(28 328 250)" />
        <ellipse cx="318" cy="244" rx="8" ry="10" />
      </g>
      {/* Candle + flame */}
      <rect x="314" y="292" width="10" height="28" rx="2" fill="rgba(252,240,220,0.85)" />
      <ellipse cx="319" cy="286" rx="7" ry="12" fill="rgba(252,200,120,0.9)" />
      <ellipse cx="319" cy="282" rx="3.5" ry="6" fill="rgba(252,240,200,0.95)" />
      <ellipse cx="319" cy="270" rx="28" ry="18" fill="rgba(252,210,140,0.18)" />
      {/* Chairs suggested */}
      <path d="M160 370 C170 320 190 310 210 320" fill="none" stroke="rgba(252,250,247,0.22)" strokeWidth="3" />
      <path d="M480 370 C470 320 450 310 430 320" fill="none" stroke="rgba(252,250,247,0.22)" strokeWidth="3" />
      <rect x="0" y="420" width="640" height="60" fill="rgba(10,6,4,0.65)" />
    </svg>
  );
}

function MysteryArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-mys-sky" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(70,78,92,0.4)" />
          <stop offset="100%" stopColor="rgba(10,10,12,0.92)" />
        </linearGradient>
        <linearGradient id="hw-ge-mys-beam" x1="0.5" y1="0" x2="0.5" y2="1">
          <stop offset="0%" stopColor="rgba(252,250,247,0.28)" />
          <stop offset="100%" stopColor="rgba(252,250,247,0)" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-mys-sky)" />
      {/* Fog */}
      <ellipse cx="180" cy="360" rx="200" ry="40" fill="rgba(252,250,247,0.05)" />
      <ellipse cx="420" cy="380" rx="240" ry="36" fill="rgba(252,250,247,0.04)" />
      {/* Lamp post */}
      <g fill="rgba(8,8,10,0.9)">
        <rect x="148" y="160" width="8" height="220" />
        <path d="M128 160 H176 L168 148 H136 Z" />
        <rect x="136" y="120" width="32" height="40" rx="2" />
      </g>
      <rect x="140" y="126" width="24" height="28" fill="rgba(252,236,210,0.55)" />
      <ellipse cx="152" cy="160" rx="48" ry="18" fill="rgba(252,236,210,0.12)" />
      {/* Door ajar + light wedge */}
      <path d="M360 140 V400 H520 V140 C520 110 490 90 440 90 C390 90 360 110 360 140 Z" fill="rgba(6,6,8,0.88)" />
      <path d="M360 140 V400 L420 380 V150 Z" fill="rgba(20,18,22,0.95)" />
      <path d="M420 150 L560 120 L580 400 L420 380 Z" fill="url(#hw-ge-mys-beam)" opacity="0.55" />
      <circle cx="408" cy="270" r="4" fill="rgba(252,250,247,0.35)" />
      <rect x="0" y="400" width="640" height="80" fill="rgba(6,6,8,0.7)" />
    </svg>
  );
}

function ThrillerArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-thr-bg" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(48,22,18,0.95)" />
          <stop offset="100%" stopColor="rgba(6,4,4,0.98)" />
        </linearGradient>
        <linearGradient id="hw-ge-thr-beam" x1="0" y1="0" x2="1" y2="0.2">
          <stop offset="0%" stopColor="rgba(252,230,180,0.45)" />
          <stop offset="100%" stopColor="rgba(252,230,180,0)" />
        </linearGradient>
        <radialGradient id="hw-ge-thr-hall" cx="70%" cy="45%" r="40%">
          <stop offset="0%" stopColor="rgba(252,220,170,0.22)" />
          <stop offset="100%" stopColor="rgba(252,220,170,0)" />
        </radialGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-thr-bg)" />
      {/* Long corridor perspective */}
      <path d="M0 80 L260 140 L260 360 L0 420 Z" fill="rgba(0,0,0,0.45)" />
      <path d="M640 60 L380 130 L380 350 L640 400 Z" fill="rgba(0,0,0,0.4)" />
      <path d="M260 140 H380 V360 H260 Z" fill="rgba(18,12,10,0.9)" />
      <ellipse cx="400" cy="220" rx="120" ry="90" fill="url(#hw-ge-thr-hall)" />
      {/* Door cracked open at the end — light spilling */}
      <path d="M360 150 V340 H420 V150 C420 130 400 120 390 120 C380 120 360 130 360 150 Z" fill="rgba(8,6,5,0.95)" />
      <path d="M420 150 L500 130 L510 360 L420 340 Z" fill="url(#hw-ge-thr-beam)" opacity="0.75" />
      <circle cx="412" cy="250" r="3.5" fill="rgba(252,250,247,0.45)" />
      {/* Wall clock — time running out */}
      <g transform="translate(148 120)">
        <circle r="46" fill="rgba(22,14,12,0.95)" stroke="rgba(252,250,247,0.4)" strokeWidth="3" />
        <circle r="38" fill="none" stroke="rgba(196,90,34,0.35)" strokeWidth="1.5" />
        <path d="M0 -32 V-26 M0 26 V32 M-32 0 H-26 M26 0 H32" stroke="rgba(252,250,247,0.55)" strokeWidth="2" strokeLinecap="round" />
        <path d="M0 0 L0 -24" stroke="rgba(252,250,247,0.9)" strokeWidth="3" strokeLinecap="round" />
        <path d="M0 0 L18 10" stroke="rgba(196,90,34,0.95)" strokeWidth="2.5" strokeLinecap="round" />
        <circle r="3" fill="rgba(252,250,247,0.95)" />
      </g>
      {/* Phone dangling off the hook — tension object */}
      <g transform="translate(520 280)">
        <rect x="-28" y="0" width="56" height="22" rx="4" fill="rgba(40,28,22,0.95)" stroke="rgba(252,250,247,0.25)" strokeWidth="1.5" />
        <path d="M0 22 C8 50 4 70 0 88" fill="none" stroke="rgba(252,250,247,0.35)" strokeWidth="2" strokeDasharray="3 4" />
        <rect x="-14" y="88" width="28" height="42" rx="6" fill="rgba(28,18,14,0.95)" stroke="rgba(252,250,247,0.35)" strokeWidth="1.5" />
        <circle cx="0" cy="108" r="6" fill="rgba(196,90,34,0.55)" />
      </g>
      {/* Figure frozen mid-turn in the light */}
      <g fill="rgba(6,4,3,0.96)">
        <ellipse cx="455" cy="210" rx="14" ry="16" />
        <path d="M440 224 C438 200 446 188 458 188 C470 188 478 202 474 228 L488 280 L468 278 L460 244 L454 292 L436 288 L444 244 Z" />
        <path d="M470 230 L498 218 L502 230 L476 242" />
      </g>
      {/* Floor boards / vanishing lines */}
      <g stroke="rgba(252,250,247,0.08)" strokeWidth="1.5">
        <path d="M260 360 L120 420" />
        <path d="M300 360 L280 430" />
        <path d="M340 360 L360 430" />
        <path d="M380 360 L500 420" />
      </g>
      <rect x="0" y="420" width="640" height="60" fill="rgba(4,2,2,0.78)" />
    </svg>
  );
}

function HorrorArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <radialGradient id="hw-ge-hor-void" cx="55%" cy="40%" r="55%">
          <stop offset="0%" stopColor="rgba(90,40,40,0.25)" />
          <stop offset="55%" stopColor="rgba(20,10,10,0.75)" />
          <stop offset="100%" stopColor="rgba(6,4,4,0.95)" />
        </radialGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-hor-void)" />
      {/* Pale moon */}
      <circle cx="470" cy="100" r="44" fill="rgba(232,228,220,0.55)" />
      <circle cx="486" cy="92" r="40" fill="rgba(20,10,10,0.65)" />
      {/* Window mullions */}
      <rect x="120" y="80" width="280" height="300" fill="none" stroke="rgba(252,250,247,0.22)" strokeWidth="3" />
      <path d="M260 80 V380 M120 200 H400" stroke="rgba(252,250,247,0.16)" strokeWidth="2" />
      {/* Crack */}
      <path d="M200 140 L230 190 L215 220 L250 280 L235 320" fill="none" stroke="rgba(252,250,247,0.35)" strokeWidth="1.5" />
      {/* Bare branches */}
      <g fill="none" stroke="rgba(8,6,6,0.85)" strokeWidth="2.5" strokeLinecap="round">
        <path d="M480 480 C470 360 520 300 560 240" />
        <path d="M520 320 C540 290 570 280 590 250" />
        <path d="M500 380 C460 350 450 320 430 300" />
        <path d="M40 480 C60 380 30 320 70 250" />
        <path d="M55 320 C80 300 90 270 110 250" />
      </g>
      <ellipse cx="260" cy="400" rx="160" ry="20" fill="rgba(252,250,247,0.04)" />
      <rect x="0" y="420" width="640" height="60" fill="rgba(4,2,2,0.75)" />
    </svg>
  );
}

function AdventureArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-adv-sky" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(252,230,200,0.28)" />
          <stop offset="40%" stopColor="rgba(184,92,58,0.28)" />
          <stop offset="100%" stopColor="rgba(40,22,14,0.88)" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-adv-sky)" />
      <circle cx="480" cy="110" r="48" fill="rgba(252,236,200,0.75)" />
      <circle cx="480" cy="110" r="68" fill="rgba(252,236,200,0.12)" />
      {/* Layered peaks */}
      <path d="M0 360 L100 240 L170 300 L260 180 L340 280 L430 150 L520 260 L600 200 L640 240 V480 H0 Z" fill="rgba(60,36,24,0.45)" />
      <path d="M0 400 L80 300 L150 350 L240 240 L320 330 L410 220 L500 320 L580 260 L640 300 V480 H0 Z" fill="rgba(28,16,10,0.75)" />
      {/* Trail */}
      <path d="M120 480 C180 420 220 400 260 360 C300 320 310 300 340 280" fill="none" stroke="rgba(252,230,200,0.35)" strokeWidth="4" strokeLinecap="round" strokeDasharray="10 12" />
      {/* Compass rose */}
      <g transform="translate(120 120)" stroke="rgba(252,250,247,0.45)" fill="none" strokeWidth="1.5">
        <circle r="36" />
        <circle r="26" opacity="0.6" />
        <path d="M0 -40 V40 M-40 0 H40" />
        <path d="M0 -18 L6 0 L0 18 L-6 0 Z" fill="rgba(252,250,247,0.55)" stroke="none" />
      </g>
      <rect x="0" y="430" width="640" height="50" fill="rgba(12,8,5,0.55)" />
    </svg>
  );
}

function ActionArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-act-bg" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(72,30,16,0.94)" />
          <stop offset="55%" stopColor="rgba(22,10,8,0.97)" />
          <stop offset="100%" stopColor="rgba(6,3,2,0.99)" />
        </linearGradient>
        <radialGradient id="hw-ge-act-burst" cx="68%" cy="46%" r="38%">
          <stop offset="0%" stopColor="rgba(252,236,200,0.55)" />
          <stop offset="40%" stopColor="rgba(196,90,34,0.32)" />
          <stop offset="100%" stopColor="rgba(196,90,34,0)" />
        </radialGradient>
        <linearGradient id="hw-ge-act-skin" x1="0.15" y1="0" x2="0.95" y2="1">
          <stop offset="0%" stopColor="#8a5a3a" />
          <stop offset="45%" stopColor="#5c3824" />
          <stop offset="100%" stopColor="#2e1a10" />
        </linearGradient>
        <linearGradient id="hw-ge-act-knuckle" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#a8744c" />
          <stop offset="55%" stopColor="#6e4228" />
          <stop offset="100%" stopColor="#3a2214" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-act-bg)" />
      <ellipse cx="430" cy="220" rx="190" ry="140" fill="url(#hw-ge-act-burst)" />
      {/* Glass shards from knuckle impact */}
      <g fill="rgba(252,240,220,0.2)" stroke="rgba(252,250,247,0.42)" strokeWidth="1.5">
        <path d="M455 205 L510 55 L555 80 Z" />
        <path d="M455 205 L580 145 L595 190 Z" />
        <path d="M455 205 L590 255 L565 305 Z" />
        <path d="M455 205 L520 365 L470 385 Z" />
      </g>
      <circle cx="455" cy="205" r="48" fill="none" stroke="rgba(252,250,247,0.22)" strokeWidth="2.5" />
      <circle cx="455" cy="205" r="78" fill="none" stroke="rgba(196,90,34,0.32)" strokeWidth="2" />
      {/* Comic punch fist — warm midtones + thick cream outline so it reads instantly */}
      <g stroke="#f5e6d0" strokeWidth="4" strokeLinejoin="round" strokeLinecap="round">
        {/* Forearm */}
        <path d="M48 175 C95 145 155 138 215 148 L222 228 C160 235 95 248 48 265 Z" fill="url(#hw-ge-act-skin)" />
        {/* Wrist band detail */}
        <path d="M200 150 C206 175 206 205 200 228" fill="none" stroke="#f5e6d0" strokeWidth="2.5" opacity="0.55" />
        {/* Thumb curled under the fist */}
        <path
          d="M230 230 C258 248 285 268 292 295 C296 308 282 316 268 308 C245 292 228 268 218 248 Z"
          fill="url(#hw-ge-act-skin)"
        />
        {/* Palm / fist body */}
        <path
          d="M215 142 C255 118 320 112 365 138 C395 158 408 198 392 235 C378 268 330 285 275 278 C245 274 220 250 215 220 Z"
          fill="url(#hw-ge-act-skin)"
        />
        {/* Four stacked fingers with round knuckles — unmistakable */}
        <g fill="url(#hw-ge-act-knuckle)">
          <path d="M340 128 C365 118 400 120 418 138 C428 148 424 162 410 168 L348 175 C338 155 336 138 340 128 Z" />
          <path d="M348 168 C378 158 412 162 430 182 C440 192 436 208 420 214 L352 220 C344 198 342 178 348 168 Z" />
          <path d="M350 212 C378 204 412 210 428 230 C436 242 430 258 414 262 L352 268 C346 246 344 224 350 212 Z" />
          <path d="M340 255 C365 248 395 256 410 275 C418 286 412 300 396 302 L338 305 C334 285 334 265 340 255 Z" />
        </g>
        {/* Knuckle shine dots */}
        <g fill="#fce6c0" stroke="none" opacity="0.75">
          <ellipse cx="405" cy="145" rx="7" ry="5" />
          <ellipse cx="418" cy="188" rx="7.5" ry="5" />
          <ellipse cx="416" cy="236" rx="7" ry="5" />
          <ellipse cx="398" cy="278" rx="6" ry="4.5" />
        </g>
        {/* Finger crease lines */}
        <g fill="none" stroke="#f5e6d0" strokeWidth="2.2" opacity="0.45">
          <path d="M360 150 C378 142 395 146 408 154" />
          <path d="M362 188 C382 178 400 184 416 194" />
          <path d="M360 232 C380 224 398 230 412 240" />
          <path d="M352 272 C370 264 386 270 398 280" />
        </g>
      </g>
      {/* Impact burst directly ahead of the knuckles */}
      <g>
        <circle cx="470" cy="205" r="28" fill="rgba(252,236,200,0.9)" />
        <circle cx="470" cy="205" r="16" fill="rgba(196,90,34,0.95)" />
        <circle cx="470" cy="205" r="7" fill="#fcfaf7" />
        <path d="M470 165 L476 195 L470 188 L464 195 Z" fill="#fcfaf7" opacity="0.85" />
        <path d="M510 205 L480 211 L487 205 L480 199 Z" fill="#fcfaf7" opacity="0.85" />
        <path d="M470 245 L464 215 L470 222 L476 215 Z" fill="#fcfaf7" opacity="0.85" />
      </g>
      {/* Motion streaks driving into the punch */}
      <g stroke="rgba(252,250,247,0.45)" strokeWidth="5" strokeLinecap="round">
        <path d="M20 165 H175" />
        <path d="M30 205 H195" />
        <path d="M22 245 H180" />
      </g>
      <g stroke="rgba(196,90,34,0.55)" strokeWidth="3.5" strokeLinecap="round">
        <path d="M40 145 H160" />
        <path d="M48 265 H170" />
      </g>
      <rect x="0" y="420" width="640" height="60" fill="rgba(6,3,2,0.75)" />
    </svg>
  );
}

function DramaArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-dra-bg" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(56,32,24,0.9)" />
          <stop offset="100%" stopColor="rgba(8,6,5,0.98)" />
        </linearGradient>
        <radialGradient id="hw-ge-dra-spot" cx="50%" cy="42%" r="38%">
          <stop offset="0%" stopColor="rgba(252,236,210,0.55)" />
          <stop offset="40%" stopColor="rgba(252,220,180,0.18)" />
          <stop offset="100%" stopColor="rgba(252,220,180,0)" />
        </radialGradient>
        <linearGradient id="hw-ge-dra-curtain" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="rgba(140,48,32,0.95)" />
          <stop offset="55%" stopColor="rgba(90,30,20,0.92)" />
          <stop offset="100%" stopColor="rgba(50,18,12,0.96)" />
        </linearGradient>
        <linearGradient id="hw-ge-dra-arch" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="rgba(72,52,36,0.95)" />
          <stop offset="100%" stopColor="rgba(28,18,12,0.98)" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-dra-bg)" />
      {/* Proscenium arch */}
      <path d="M80 40 H560 V120 C520 90 420 70 320 70 C220 70 120 90 80 120 Z" fill="url(#hw-ge-dra-arch)" />
      <path d="M100 52 H540" stroke="rgba(252,220,180,0.25)" strokeWidth="2" />
      <ellipse cx="320" cy="58" rx="18" ry="10" fill="rgba(196,90,34,0.55)" />
      {/* Curtains with deep folds */}
      <g fill="url(#hw-ge-dra-curtain)">
        <path d="M60 70 H170 C155 150 165 240 150 330 C135 400 140 450 130 480 H60 Z" />
        <path d="M580 70 H470 C485 150 475 240 490 330 C505 400 500 450 510 480 H580 Z" />
      </g>
      <g fill="none" stroke="rgba(252,210,180,0.2)" strokeWidth="2.5">
        <path d="M90 80 C100 200 80 320 95 450" />
        <path d="M130 80 C115 210 135 340 120 460" />
        <path d="M550 80 C540 200 560 320 545 450" />
        <path d="M510 80 C525 210 505 340 520 460" />
      </g>
      {/* Tassels */}
      <path d="M168 120 V160" stroke="rgba(196,90,34,0.65)" strokeWidth="2" />
      <circle cx="168" cy="166" r="5" fill="rgba(196,90,34,0.7)" />
      <path d="M472 120 V160" stroke="rgba(196,90,34,0.65)" strokeWidth="2" />
      <circle cx="472" cy="166" r="5" fill="rgba(196,90,34,0.7)" />
      {/* Spotlight cone */}
      <ellipse cx="320" cy="200" rx="140" ry="110" fill="url(#hw-ge-dra-spot)" />
      <path d="M280 40 L250 200 L390 200 L360 40" fill="rgba(252,236,210,0.06)" />
      {/* Solo performer under the light — posture, not a mask */}
      <g fill="rgba(8,6,5,0.96)">
        {/* head */}
        <ellipse cx="320" cy="188" rx="22" ry="26" />
        {/* neck / torso */}
        <path d="M300 210 C302 250 310 300 320 320 C330 300 338 250 340 210 Z" />
        {/* raised arm — monologue gesture */}
        <path d="M338 230 C370 210 390 180 398 150 C402 142 412 144 408 154 C398 188 378 220 348 242 Z" />
        {/* other arm at side */}
        <path d="M302 240 C280 270 270 310 268 340 C266 348 276 350 278 342 C282 312 290 278 308 252 Z" />
        {/* skirt / coat hem */}
        <path d="M298 318 C290 360 295 400 320 410 C345 400 350 360 342 318 Z" />
      </g>
      {/* Stage floor boards */}
      <path d="M120 380 H520 L580 480 H60 Z" fill="rgba(22,14,10,0.92)" />
      <path d="M120 380 H520" stroke="rgba(252,230,190,0.35)" strokeWidth="2.5" />
      <g stroke="rgba(252,250,247,0.08)" strokeWidth="1.5">
        <path d="M180 380 L140 480" />
        <path d="M260 380 L240 480" />
        <path d="M340 380 L360 480" />
        <path d="M420 380 L460 480" />
      </g>
      <ellipse cx="320" cy="400" rx="70" ry="10" fill="rgba(252,236,210,0.12)" />
      {/* Seat silhouettes in the dark house */}
      <g fill="rgba(0,0,0,0.55)">
        <rect x="40" y="430" width="70" height="28" rx="3" />
        <rect x="120" y="435" width="70" height="28" rx="3" />
        <rect x="450" y="435" width="70" height="28" rx="3" />
        <rect x="530" y="430" width="70" height="28" rx="3" />
      </g>
    </svg>
  );
}

function ComedyArt() {
  return (
    <svg className="hw-genre-stage-art__svg" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-ge-com-bg" x1="0" y1="0" x2="0.3" y2="1">
          <stop offset="0%" stopColor="rgba(184,140,50,0.4)" />
          <stop offset="45%" stopColor="rgba(70,48,22,0.7)" />
          <stop offset="100%" stopColor="rgba(14,10,6,0.96)" />
        </linearGradient>
        <radialGradient id="hw-ge-com-glow" cx="55%" cy="40%" r="45%">
          <stop offset="0%" stopColor="rgba(252,230,170,0.4)" />
          <stop offset="50%" stopColor="rgba(196,140,40,0.18)" />
          <stop offset="100%" stopColor="rgba(196,140,40,0)" />
        </radialGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-com-bg)" />
      <ellipse cx="360" cy="180" rx="210" ry="150" fill="url(#hw-ge-com-glow)" />
      {/* Giant comedy mask — unmistakable laugh */}
      <g transform="translate(250 70)">
        <ellipse cx="90" cy="120" rx="110" ry="130" fill="rgba(252,236,200,0.95)" stroke="rgba(60,40,18,0.5)" strokeWidth="4" />
        {/* Eyes squinted with mirth */}
        <path d="M40 95 C52 78 72 78 84 95" fill="none" stroke="rgba(40,26,12,0.9)" strokeWidth="7" strokeLinecap="round" />
        <path d="M96 95 C108 78 128 78 140 95" fill="none" stroke="rgba(40,26,12,0.9)" strokeWidth="7" strokeLinecap="round" />
        {/* Open laughing mouth */}
        <path d="M42 145 C58 200 122 200 138 145 C120 168 60 168 42 145 Z" fill="rgba(40,26,12,0.9)" />
        <path d="M55 152 C70 182 110 182 125 152" fill="none" stroke="rgba(252,220,180,0.35)" strokeWidth="3" />
        {/* Rosy cheeks */}
        <ellipse cx="38" cy="125" rx="16" ry="10" fill="rgba(196,90,34,0.35)" />
        <ellipse cx="142" cy="125" rx="16" ry="10" fill="rgba(196,90,34,0.35)" />
      </g>
      {/* Confetti / spark marks */}
      <g fill="rgba(252,230,180,0.7)">
        <rect x="120" y="90" width="14" height="6" transform="rotate(25 127 93)" />
        <rect x="500" y="110" width="16" height="6" transform="rotate(-30 508 113)" />
        <rect x="140" y="200" width="12" height="5" transform="rotate(-15 146 202)" />
        <rect x="520" y="220" width="14" height="5" transform="rotate(40 527 222)" />
        <circle cx="110" cy="160" r="5" />
        <circle cx="540" cy="170" r="5" />
        <circle cx="160" cy="300" r="4" />
        <circle cx="500" cy="300" r="4" />
      </g>
      <g fill="rgba(196,90,34,0.55)">
        <rect x="90" y="240" width="10" height="4" transform="rotate(55 95 242)" />
        <rect x="560" y="260" width="12" height="4" transform="rotate(-48 566 262)" />
      </g>
      <rect x="0" y="400" width="640" height="80" fill="rgba(10,8,5,0.6)" />
    </svg>
  );
}
