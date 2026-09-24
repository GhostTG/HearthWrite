import type { GenreBucket } from "../types/genre";

type ArtProps = { bucket: GenreBucket };

/**
 * Genre posters: mini-scenes in one space.
 * Hero cluster: x 38–100%, y 12–58%. Key light from upper-right.
 * One vanishing point per scene. Figures: fill + one-sided lit edge, no cream outline.
 * Charcoal / cream / ember. Left third stays quieter for copy.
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

const svgProps = {
  className: "hw-genre-stage-art__svg",
  viewBox: "0 0 640 480",
  xmlns: "http://www.w3.org/2000/svg",
  "aria-hidden": true as const,
  focusable: false as const,
  preserveAspectRatio: "xMidYMid slice",
};

function FantasyArt() {
  // VP 600, 80. One connected keep: towers share the keep walls and sit on the hill.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-fan-sky" x1="0.2" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#243028" />
          <stop offset="100%" stopColor="#080806" />
        </linearGradient>
        <linearGradient id="hw-ge-fan-face" x1="0.2" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#7a7268" />
          <stop offset="55%" stopColor="#3a342c" />
          <stop offset="100%" stopColor="#16120e" />
        </linearGradient>
        <linearGradient id="hw-ge-fan-side" x1="0" y1="0" x2="1" y2="0.15">
          <stop offset="0%" stopColor="#2a241c" />
          <stop offset="100%" stopColor="#0c0a08" />
        </linearGradient>
        <linearGradient id="hw-ge-fan-roof-l" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#6a8a70" />
          <stop offset="100%" stopColor="#243028" />
        </linearGradient>
        <linearGradient id="hw-ge-fan-roof-r" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#243028" />
          <stop offset="100%" stopColor="#0c100e" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-fan-sky)" />
      <circle cx="568" cy="44" r="34" fill="#fcfaf7" />
      <circle cx="584" cy="34" r="28" fill="#243028" />
      <path d="M0 300 L280 258 L420 248 L640 232 V480 H0 Z" fill="#1a221c" />
      <path d="M0 360 L260 310 L420 300 L640 280 V480 H0 Z" fill="#12180f" />

      <rect x="300" y="118" width="72" height="196" fill="url(#hw-ge-fan-face)" />
      <rect x="348" y="118" width="24" height="196" fill="url(#hw-ge-fan-side)" />
      <ellipse cx="336" cy="118" rx="36" ry="9" fill="#4a443c" />
      <path d="M298 118 L336 12 L374 118 Z" fill="url(#hw-ge-fan-roof-l)" />
      <path d="M336 12 L374 118 L386 118 Z" fill="url(#hw-ge-fan-roof-r)" />
      <rect x="328" y="148" width="12" height="22" fill="#fce6c0" />
      <rect x="328" y="184" width="12" height="22" fill="#fce6c0" />

      <path d="M348 108 H520 L576 72 V278 L520 314 H348 Z" fill="url(#hw-ge-fan-side)" />
      <rect x="348" y="108" width="172" height="206" fill="url(#hw-ge-fan-face)" />
      <path d="M348 108 H520 L576 72 H404 Z" fill="#3a342c" />
      <path d="M352 92 h14 v16 h-14 z M378 92 h14 v16 h-14 z M404 92 h14 v16 h-14 z M430 92 h14 v16 h-14 z M456 92 h14 v16 h-14 z M482 92 h14 v16 h-14 z M508 92 h12 v16 h-12 z" fill="#0c0a08" />
      <g fill="#fce6c0">
        <rect x="376" y="132" width="12" height="26" />
        <rect x="424" y="132" width="12" height="26" />
        <rect x="472" y="132" width="12" height="26" />
        <rect x="376" y="172" width="12" height="26" />
        <rect x="472" y="172" width="12" height="26" />
      </g>
      <path d="M412 200 C412 182 452 182 452 200 V314 H412 Z" fill="#080604" />
      <path d="M452 200 L462 194 V304 L452 314 Z" fill="#1c1410" />

      <rect x="508" y="78" width="80" height="236" fill="#3a342c" />
      <rect x="564" y="68" width="28" height="246" fill="url(#hw-ge-fan-side)" />
      <ellipse cx="548" cy="78" rx="40" ry="10" fill="#2a241c" />
      <path d="M500 78 L548 8 L596 78 Z" fill="url(#hw-ge-fan-roof-l)" />
      <path d="M548 8 L596 78 L612 78 Z" fill="url(#hw-ge-fan-roof-r)" />
      <rect x="536" y="112" width="14" height="24" fill="#fce6c0" />
      <rect x="536" y="152" width="14" height="24" fill="#fce6c0" />
      <rect x="536" y="192" width="14" height="24" fill="#fce6c0" />

      <g transform="translate(432 230)">
        <path d="M-10 16 L-12 70 H12 L10 16 Z" fill="#0c0a08" />
        <path d="M-9 22 L-16 48 L-10 50 L-5 28" fill="#0c0a08" />
        <path d="M9 20 L20 42 L15 46 L6 26" fill="#0c0a08" />
        <circle cx="0" cy="10" r="6" fill="#d8c4a8" />
        <ellipse cx="0" cy="6" rx="10" ry="2.6" fill="#0c0a08" />
        <path d="M-4 6 L0 -14 L4 6 Z" fill="#0c0a08" />
        <path d="M18 -6 V70" stroke="#c45a22" strokeWidth="3" strokeLinecap="round" />
        <circle cx="18" cy="-10" r="4.5" fill="#fce6c0" />
        <circle cx="18" cy="42" r="3" fill="#d8c4a8" />
        <path d="M4 -14 L4 6 M10 16 L12 70" fill="none" stroke="#fce6c0" strokeWidth="1.1" opacity="0.5" />
      </g>
    </svg>
  );
}

function SciFiArt() {
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-sf-sky" x1="0.05" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#1a2834" />
          <stop offset="100%" stopColor="#06080c" />
        </linearGradient>
        <radialGradient id="hw-ge-sf-planet" cx="62%" cy="32%" r="68%">
          <stop offset="0%" stopColor="#f4f7fa" />
          <stop offset="22%" stopColor="#8aabc4" />
          <stop offset="58%" stopColor="#3a5870" />
          <stop offset="100%" stopColor="#0c141c" />
        </radialGradient>
        <clipPath id="hw-ge-sf-body">
          <circle cx="500" cy="236" r="188" />
        </clipPath>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-sf-sky)" />
      <ellipse cx="500" cy="236" rx="292" ry="78" fill="none" stroke="#5b7fa5" strokeWidth="16" opacity="0.32" />
      <circle cx="500" cy="236" r="188" fill="url(#hw-ge-sf-planet)" />
      <g clipPath="url(#hw-ge-sf-body)">
        <ellipse cx="430" cy="250" rx="150" ry="188" fill="rgba(6,10,14,0.42)" />
        <path d="M340 200 C430 168 540 168 680 206" fill="none" stroke="rgba(252,250,247,0.3)" strokeWidth="20" strokeLinecap="round" />
        <path d="M330 278 C430 328 560 332 690 270" fill="none" stroke="rgba(8,12,18,0.4)" strokeWidth="24" strokeLinecap="round" />
      </g>
      <ellipse cx="500" cy="236" rx="292" ry="78" fill="none" stroke="#fcfaf7" strokeWidth="3" opacity="0.28" />
      <g transform="translate(176 88)" opacity="0.85">
        <rect x="-14" y="-6" width="28" height="12" rx="2" fill="#d8e4ee" />
        <rect x="-32" y="-3" width="16" height="6" fill="#8aa4bc" />
        <rect x="16" y="-3" width="16" height="6" fill="#8aa4bc" />
      </g>
    </svg>
  );
}

function RomanceArt() {
  // Shared table plane y=236. Legs, chairs, glasses, and vase all sit on it.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-rom-sky" x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0%" stopColor="#4a1c24" />
          <stop offset="100%" stopColor="#0c0606" />
        </linearGradient>
        <linearGradient id="hw-ge-rom-wood" x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0%" stopColor="#8a5840" />
          <stop offset="100%" stopColor="#1c100c" />
        </linearGradient>
        <linearGradient id="hw-ge-rom-wine" x1="0.3" y1="0" x2="0.7" y2="1">
          <stop offset="0%" stopColor="#d48a96" />
          <stop offset="100%" stopColor="#6a1828" />
        </linearGradient>
        <linearGradient id="hw-ge-rom-vase" x1="0.2" y1="0" x2="0.85" y2="1">
          <stop offset="0%" stopColor="#fcfaf7" />
          <stop offset="40%" stopColor="#e8d2b4" />
          <stop offset="100%" stopColor="#6a4830" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-rom-sky)" />
      <ellipse cx="430" cy="88" rx="160" ry="60" fill="rgba(196,90,34,0.2)" />

      <path d="M292 248 L278 400 H296 L308 248 Z" fill="#3a2418" />
      <path d="M548 248 L562 400 H544 L532 248 Z" fill="#3a2418" />
      <path d="M360 252 L352 400 H368 L376 252 Z" fill="#2a1812" />
      <path d="M500 252 L508 400 H492 L484 252 Z" fill="#2a1812" />

      <path d="M258 400 H272 L276 236 H254 Z" fill="#2a1812" />
      <path d="M298 400 H312 L308 236 H294 Z" fill="#2a1812" />
      <rect x="248" y="128" width="72" height="112" rx="3" fill="#3a2218" />
      <rect x="248" y="228" width="72" height="16" fill="#4a2c20" />
      <path d="M548 400 H562 L566 230 H546 Z" fill="#2a1812" />
      <path d="M588 400 H602 L598 230 H586 Z" fill="#2a1812" />
      <rect x="540" y="118" width="72" height="118" rx="3" fill="#3a2218" />
      <rect x="540" y="224" width="72" height="16" fill="#4a2c20" />

      <ellipse cx="430" cy="248" rx="200" ry="18" fill="#2a1810" />
      <ellipse cx="430" cy="236" rx="206" ry="24" fill="url(#hw-ge-rom-wood)" />
      <ellipse cx="430" cy="228" rx="186" ry="12" fill="#6a4030" />

      <g transform="translate(292 108)">
        <path d="M20 32 L40 32 L37 54 C36 64 24 64 23 54 Z" fill="url(#hw-ge-rom-wine)" />
        <path d="M16 4 H44 L39 54 C38 70 22 70 21 54 Z" fill="none" stroke="#f5e6d0" strokeWidth="2.4" />
        <path d="M30 70 V118" stroke="#f5e6d0" strokeWidth="2.4" />
        <ellipse cx="30" cy="118" rx="14" ry="3.5" fill="none" stroke="#f5e6d0" strokeWidth="2.4" />
      </g>
      <g transform="translate(528 102)">
        <path d="M20 28 L40 28 L37 54 C36 64 24 64 23 54 Z" fill="url(#hw-ge-rom-wine)" />
        <path d="M16 4 H44 L39 54 C38 70 22 70 21 54 Z" fill="none" stroke="#f5e6d0" strokeWidth="2.4" />
        <path d="M30 70 V124" stroke="#f5e6d0" strokeWidth="2.4" />
        <ellipse cx="30" cy="124" rx="14" ry="3.5" fill="none" stroke="#f5e6d0" strokeWidth="2.4" />
      </g>

      <ellipse cx="430" cy="236" rx="28" ry="6" fill="#1c100c" />
      <path d="M402 230 C392 208 400 178 418 158 L418 122 H442 L442 158 C460 178 468 208 458 230 Z" fill="url(#hw-ge-rom-vase)" />
      <path d="M442 158 L454 154 L458 230 L446 236 Z" fill="#6a4830" />
      <rect x="418" y="118" width="24" height="40" fill="#e8d2b4" />
      <ellipse cx="430" cy="118" rx="22" ry="7" fill="#c4a078" />
      <ellipse cx="430" cy="120" rx="14" ry="5" fill="#1a0c0a" />

      <g fill="none" stroke="#4f7658" strokeLinecap="round">
        <path d="M430 120 C428 96 422 80 414 68" strokeWidth="3.2" />
        <path d="M430 120 C432 94 434 78 430 62" strokeWidth="3.6" />
        <path d="M430 120 C436 98 444 82 450 70" strokeWidth="3.2" />
      </g>
      <ellipse cx="424" cy="78" rx="18" ry="8" fill="#3d5c48" transform="rotate(-28 424 78)" />
      <ellipse cx="442" cy="80" rx="16" ry="7" fill="#4f7658" transform="rotate(22 442 80)" />
      <g fill="#b83840">
        <path d="M414 68 C406 52 420 44 426 56 C432 44 442 54 434 68 C428 76 418 76 414 68 Z" />
        <path d="M430 58 C422 40 438 32 444 48 C452 34 464 46 452 60 C444 68 434 66 430 58 Z" />
        <path d="M448 70 C440 56 452 48 458 60 C466 50 476 62 466 74 C460 80 452 78 448 70 Z" />
      </g>
      <circle cx="422" cy="60" r="3.2" fill="#6a1828" />
      <circle cx="438" cy="50" r="4" fill="#6a1828" />
      <circle cx="458" cy="62" r="3" fill="#6a1828" />
      <path d="M418 158 H442 C438 170 422 170 418 158 Z" fill="#d8b890" />
    </svg>
  );
}

function MysteryArt() {
  // Door sits in a wall that meets the floor. Ajar leaf + jamb sconce. No floating lamp.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-mys-sky" x1="0.1" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#1c1e26" />
          <stop offset="100%" stopColor="#07070a" />
        </linearGradient>
        <linearGradient id="hw-ge-mys-wall" x1="0" y1="0" x2="1" y2="0.2">
          <stop offset="0%" stopColor="#1a1a22" />
          <stop offset="100%" stopColor="#0a0a0e" />
        </linearGradient>
        <linearGradient id="hw-ge-mys-door" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#4a4a54" />
          <stop offset="100%" stopColor="#16161c" />
        </linearGradient>
        <linearGradient id="hw-ge-mys-beam" x1="0" y1="0.1" x2="1" y2="0.5">
          <stop offset="0%" stopColor="rgba(252,236,210,0.82)" />
          <stop offset="100%" stopColor="rgba(252,236,210,0)" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-mys-sky)" />
      <path d="M0 400 H640 V480 H0 Z" fill="#0c0c10" />
      <path d="M280 400 L348 428 H572 L640 400" fill="#101014" />

      <path d="M300 0 H640 V400 H300 Z" fill="url(#hw-ge-mys-wall)" />
      <path d="M348 8 H560 L584 0 V400 L560 428 H348 Z" fill="#16161c" />
      <rect x="360" y="28" width="188" height="400" fill="#08080c" />

      <path d="M372 40 H536 V400 H372 Z" fill="#0c0c12" />
      <path d="M372 40 L388 28 V388 L372 400 Z" fill="#2a2a32" />
      <rect x="536" y="28" width="16" height="400" fill="#1c1c24" />

      <path d="M388 48 H420 L508 28 V372 L420 400 H388 Z" fill="url(#hw-ge-mys-door)" />
      <path d="M508 28 L524 20 V360 L508 372 Z" fill="#0c0c10" />
      <g fill="none" stroke="rgba(122,132,142,0.5)" strokeWidth="2">
        <rect x="404" y="72" width="48" height="80" />
        <rect x="404" y="168" width="48" height="108" />
      </g>
      <circle cx="496" cy="228" r="6" fill="#c4a078" />

      <path d="M524 36 L640 8 L640 400 L536 392 Z" fill="url(#hw-ge-mys-beam)" />

      <rect x="542" y="168" width="10" height="28" fill="#2a2a32" />
      <ellipse cx="547" cy="164" rx="14" ry="10" fill="#1c1c24" />
      <ellipse cx="547" cy="164" rx="8" ry="6" fill="#fce6c0" />
      <path d="M547 174 L520 400 L574 400 Z" fill="rgba(252,236,210,0.08)" />
    </svg>
  );
}

function ThrillerArt() {
  // VP 336, 190 — door is the back wall. Floor rays and clock edges share it.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-thr-l" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#14080c" />
          <stop offset="100%" stopColor="#4a1c24" />
        </linearGradient>
        <linearGradient id="hw-ge-thr-r" x1="1" y1="0" x2="0" y2="0">
          <stop offset="0%" stopColor="#10060a" />
          <stop offset="100%" stopColor="#3a141c" />
        </linearGradient>
        <linearGradient id="hw-ge-thr-steel" x1="0.15" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#d0d6dc" />
          <stop offset="100%" stopColor="#1c2226" />
        </linearGradient>
        <clipPath id="hw-ge-thr-clock">
          <polygon points="478,96 552,47 552,141 478,158" />
        </clipPath>
      </defs>
      <rect width="640" height="480" fill="#0a0406" />
      <path d="M0 0 L292 132 L292 248 L0 480 Z" fill="url(#hw-ge-thr-l)" />
      <path d="M640 0 L380 132 L380 248 L640 480 Z" fill="url(#hw-ge-thr-r)" />
      <path d="M0 0 H640 L380 132 H292 Z" fill="#12080a" />
      <path d="M0 480 H640 L380 248 H292 Z" fill="#0c0508" />
      <g fill="none" stroke="rgba(252,230,180,0.16)" strokeWidth="1.6">
        <path d="M292 248 L80 480" />
        <path d="M336 248 L336 480" />
        <path d="M380 248 L560 480" />
      </g>

      <rect x="292" y="132" width="88" height="116" fill="#080304" />
      <path d="M376 132 L384 128 V240 L376 248 Z" fill="#8a949c" />
      <path d="M372 136 V240" stroke="#fce6c0" strokeWidth="4" />
      <path d="M376 136 L456 124 L462 210 L376 240 Z" fill="rgba(252,230,180,0.16)" />

      <g fill="#0c0608">
        <circle cx="236" cy="160" r="10" />
        <path d="M220 172 H252 L254 232 H218 Z" />
        <path d="M222 232 L218 278 H226 L232 232" />
        <path d="M240 232 L238 278 H246 L248 232" />
        <path d="M220 178 L210 214 L218 216 L226 182" />
        <path d="M250 178 L260 214 L252 216 L244 182" />
      </g>
      <path d="M246 150 L246 172 L254 232 L248 232" fill="none" stroke="#fce6c0" strokeWidth="1.3" opacity="0.5" />
      <ellipse cx="236" cy="280" rx="16" ry="4" fill="rgba(8,4,4,0.45)" />

      <polygon
        points="478,96 552,47 552,141 478,158"
        fill="#161012"
        stroke="url(#hw-ge-thr-steel)"
        strokeWidth="4"
        strokeLinejoin="round"
      />
      <g clipPath="url(#hw-ge-thr-clock)">
        <ellipse cx="515" cy="110" rx="40" ry="26" transform="rotate(-28 515 110)" fill="#1c1012" />
      </g>
      <path d="M515 110 L515 82" stroke="#fcfaf7" strokeWidth="3" strokeLinecap="round" />
      <path d="M515 110 L538 120" stroke="#c45a22" strokeWidth="2.6" strokeLinecap="round" />
      <circle cx="515" cy="110" r="3" fill="#fcfaf7" />
    </svg>
  );
}

function HorrorArt() {
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-hor-bg" x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0%" stopColor="#221010" />
          <stop offset="100%" stopColor="#070404" />
        </linearGradient>
        <linearGradient id="hw-ge-hor-pane" x1="0.25" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#3a2020" />
          <stop offset="100%" stopColor="#0a0404" />
        </linearGradient>
        <clipPath id="hw-ge-hor-tr">
          <rect x="428" y="40" width="168" height="156" />
        </clipPath>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-hor-bg)" />
      <path d="M248 8 H620 L636 0 V456 L620 468 H248 Z" fill="#141010" />
      <rect x="248" y="8" width="372" height="448" fill="#1a1010" />
      <rect x="248" y="8" width="18" height="448" fill="#2a1c1c" />
      <rect x="270" y="32" width="328" height="400" fill="url(#hw-ge-hor-pane)" />
      <path d="M434 32 V432 M270 196 H598 M270 300 H598" stroke="#d8c8b8" strokeWidth="10" />
      <path d="M438 32 V432 M270 200 H598" stroke="#3a2a28" strokeWidth="3" />
      <g clipPath="url(#hw-ge-hor-tr)">
        <circle cx="552" cy="92" r="82" fill="#e8e4dc" />
        <circle cx="580" cy="74" r="68" fill="#1c1010" />
      </g>
      <path d="M304 80 L358 168 L338 220 L406 312 L380 400" fill="none" stroke="#c8b8b0" strokeWidth="2.4" strokeLinecap="round" />
      <g fill="none" stroke="#0c0707" strokeWidth="9" strokeLinecap="round">
        <path d="M620 468 C602 300 628 200 636 80" />
        <path d="M610 310 C636 250 636 210 636 160" />
      </g>
    </svg>
  );
}

function AdventureArt() {
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-adv-sky" x1="0.15" y1="0" x2="0.7" y2="1">
          <stop offset="0%" stopColor="#3a2c18" />
          <stop offset="42%" stopColor="#2a4a40" />
          <stop offset="100%" stopColor="#100c08" />
        </linearGradient>
        <linearGradient id="hw-ge-adv-lit" x1="0" y1="0.2" x2="1" y2="0.8">
          <stop offset="0%" stopColor="#7a6850" />
          <stop offset="100%" stopColor="#2a1c12" />
        </linearGradient>
        <linearGradient id="hw-ge-adv-shade" x1="0" y1="0" x2="1" y2="0.3">
          <stop offset="0%" stopColor="#2a1c12" />
          <stop offset="100%" stopColor="#0e0a08" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-adv-sky)" />
      <circle cx="400" cy="80" r="52" fill="#fce6c0" />
      <path d="M80 480 L300 176 L400 36 L428 176 L640 480 Z" fill="url(#hw-ge-adv-lit)" />
      <path d="M400 36 L640 480 L428 176 Z" fill="url(#hw-ge-adv-shade)" />
      <path d="M338 112 L400 36 L436 112 L400 84 Z" fill="#f0e4cc" />
      <path d="M0 480 L160 300 L300 176 L428 320 L640 280 V480 Z" fill="#14100c" />
      <ellipse cx="528" cy="318" rx="52" ry="10" fill="rgba(8,4,4,0.45)" />

      <g transform="translate(528 268)">
        <circle r="48" fill="#1a120c" />
        <circle r="48" fill="none" stroke="#f5e6d0" strokeWidth="3.2" />
        <circle r="34" fill="none" stroke="#c4a078" strokeWidth="1.8" />
        <path d="M0 -48 V48 M-48 0 H48" stroke="#f5e6d0" strokeWidth="1.8" />
        <path d="M0 -24 L10 0 L0 26 L-10 0 Z" fill="#f5e6d0" />
        <path d="M0 -24 L6 0 L0 8 L-6 0 Z" fill="#c45a22" />
        <circle r="4" fill="#fcfaf7" />
      </g>
    </svg>
  );
}

function ActionArt() {
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-act-bg" x1="0.1" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#3a160c" />
          <stop offset="100%" stopColor="#080302" />
        </linearGradient>
        <linearGradient id="hw-ge-act-arm" x1="0" y1="0" x2="1" y2="0.2">
          <stop offset="0%" stopColor="#e0b080" />
          <stop offset="55%" stopColor="#a06038" />
          <stop offset="100%" stopColor="#4a2414" />
        </linearGradient>
        <linearGradient id="hw-ge-act-fist" x1="0.15" y1="0" x2="0.9" y2="1">
          <stop offset="0%" stopColor="#d09058" />
          <stop offset="100%" stopColor="#3a1c10" />
        </linearGradient>
        <linearGradient id="hw-ge-act-wall" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#6a5040" />
          <stop offset="100%" stopColor="#1c1210" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-act-bg)" />
      <path d="M0 400 H640 V480 H0 Z" fill="#120806" />

      <path d="M500 0 H640 V480 H500 Z" fill="url(#hw-ge-act-wall)" />
      <g fill="#3a2a22">
        <rect x="508" y="24" width="52" height="28" />
        <rect x="568" y="24" width="60" height="28" />
        <rect x="508" y="64" width="40" height="28" />
        <rect x="556" y="64" width="72" height="28" />
        <rect x="508" y="104" width="56" height="28" />
        <rect x="572" y="104" width="56" height="28" />
        <rect x="508" y="144" width="44" height="28" />
        <rect x="560" y="144" width="68" height="28" />
        <rect x="508" y="184" width="60" height="28" />
        <rect x="576" y="184" width="52" height="28" />
        <rect x="508" y="224" width="48" height="28" />
        <rect x="564" y="224" width="64" height="28" />
        <rect x="508" y="264" width="56" height="28" />
        <rect x="572" y="264" width="56" height="28" />
      </g>
      <g stroke="rgba(12,6,4,0.55)" strokeWidth="2" fill="none">
        <path d="M500 52 H640 M500 92 H640 M500 132 H640 M500 172 H640 M500 212 H640 M500 252 H640 M500 292 H640" />
      </g>
      <path d="M500 148 L536 112 L572 168 L540 208 L508 196 Z" fill="#1a100c" />
      <path d="M500 160 L640 96 L640 260 L500 220 Z" fill="rgba(252,230,180,0.1)" />

      <ellipse cx="300" cy="228" rx="48" ry="56" fill="#c07848" />
      <ellipse cx="300" cy="246" rx="40" ry="34" fill="#6a381c" />
      <path d="M318 198 C360 178 410 176 452 192 C470 200 488 214 508 228 L490 270 C468 254 446 242 424 238 C382 230 348 232 318 248 Z" fill="url(#hw-ge-act-arm)" />
      <path d="M318 248 C348 232 382 230 424 238 C446 242 468 254 490 270 L480 292 C452 274 422 264 392 262 C352 260 328 270 318 280 Z" fill="#5a2c18" />

      <path d="M468 198 C492 178 528 176 548 198 C556 220 548 254 524 274 C498 286 470 274 456 250 Z" fill="url(#hw-ge-act-fist)" />
      <path d="M478 198 C500 184 528 186 546 198 C534 188 508 190 486 202 Z" fill="#e8b888" />
      <g>
        <ellipse cx="536" cy="204" rx="14" ry="16" fill="#8a4c2c" />
        <ellipse cx="548" cy="222" rx="15" ry="16" fill="#7a4024" />
        <ellipse cx="542" cy="242" rx="14" ry="16" fill="#6a381c" />
        <ellipse cx="522" cy="256" rx="13" ry="15" fill="#5a2e18" />
        <ellipse cx="546" cy="200" rx="7" ry="9" fill="#fce6c0" />
        <ellipse cx="560" cy="218" rx="7" ry="9" fill="#fce6c0" />
        <ellipse cx="554" cy="238" rx="7" ry="9" fill="#fce6c0" />
        <ellipse cx="534" cy="254" rx="6" ry="8" fill="#fce6c0" />
      </g>
      <path d="M456 250 C470 278 486 300 470 314 C452 320 434 298 432 276 C430 254 442 246 456 250 Z" fill="#7a4024" />

      <g fill="none" stroke="#fce6c0" strokeWidth="3" strokeLinecap="round" opacity="0.55">
        <path d="M548 198 L588 150" />
        <path d="M560 218 L620 198" />
        <path d="M546 240 L600 268" />
      </g>
      <ellipse cx="360" cy="286" rx="90" ry="14" fill="rgba(8,4,4,0.4)" />
    </svg>
  );
}

function DramaArt() {
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-dra-bg" x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0%" stopColor="#1c100c" />
          <stop offset="100%" stopColor="#080504" />
        </linearGradient>
        <linearGradient id="hw-ge-dra-wood" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#8a6240" />
          <stop offset="100%" stopColor="#2a1810" />
        </linearGradient>
        <linearGradient id="hw-ge-dra-cloth" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#c44a2c" />
          <stop offset="45%" stopColor="#6a1c14" />
          <stop offset="100%" stopColor="#2a0c0a" />
        </linearGradient>
        <radialGradient id="hw-ge-dra-spot" cx="50%" cy="35%" r="42%">
          <stop offset="0%" stopColor="rgba(252,236,210,0.65)" />
          <stop offset="100%" stopColor="rgba(252,236,210,0)" />
        </radialGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-dra-bg)" />

      <rect x="40" y="0" width="36" height="480" fill="url(#hw-ge-dra-wood)" />
      <rect x="564" y="0" width="36" height="480" fill="url(#hw-ge-dra-wood)" />
      <path d="M40 0 H600 V96 C520 52 400 28 320 28 C240 28 120 52 40 96 Z" fill="url(#hw-ge-dra-wood)" />
      <rect x="68" y="0" width="10" height="480" fill="#1c100c" />
      <rect x="562" y="0" width="10" height="480" fill="#1c100c" />
      <ellipse cx="320" cy="20" rx="16" ry="7" fill="#c45a22" />

      <path d="M76 32 H220 C198 150 206 280 200 480 H76 Z" fill="url(#hw-ge-dra-cloth)" />
      <path d="M108 40 C148 40 154 96 140 170 C126 270 146 380 134 480" fill="none" stroke="rgba(16,6,4,0.4)" strokeWidth="24" />
      <path d="M564 32 H420 C442 150 434 280 440 480 H564 Z" fill="url(#hw-ge-dra-cloth)" />
      <path d="M532 40 C492 40 486 96 500 170 C514 270 494 380 506 480" fill="none" stroke="rgba(16,6,4,0.4)" strokeWidth="24" />
      <path d="M220 32 Q320 80 420 32 L420 60 Q320 104 220 60 Z" fill="#6a1c14" />

      <ellipse cx="320" cy="168" rx="100" ry="80" fill="url(#hw-ge-dra-spot)" />
      <path d="M300 28 L272 176 H368 L340 28" fill="rgba(252,236,210,0.1)" />

      <path d="M76 236 H564 L620 480 H20 Z" fill="#1a100c" />
      <path d="M76 236 H564 L552 252 H88 Z" fill="#3a2418" />
      <g stroke="rgba(252,230,192,0.2)" strokeWidth="2">
        <path d="M160 236 L80 480" />
        <path d="M240 236 L200 480" />
        <path d="M400 236 L440 480" />
        <path d="M480 236 L560 480" />
      </g>

      <g fill="#0c0806">
        <ellipse cx="320" cy="108" rx="16" ry="18" />
        <path d="M304 108 C300 92 314 86 322 96 C330 86 344 94 336 110 Z" />
        <path d="M312 124 H328 L330 148 H310 Z" />
        <path d="M286 150 L310 148 L318 228 L300 236 Z" />
        <path d="M286 150 C268 148 254 168 250 188 L268 194 C272 176 280 162 292 160 Z" />
        <path d="M330 148 L354 150 L340 228 L322 232 Z" />
        <path d="M354 150 L392 118 L404 128 L368 164 L350 168 Z" />
        <path d="M292 228 C268 250 258 290 270 336 L370 336 C382 290 372 250 348 228 Z" />
        <ellipse cx="286" cy="336" rx="12" ry="6" />
        <ellipse cx="354" cy="336" rx="12" ry="6" />
      </g>
      <path d="M336 104 L338 150 L348 228 L360 336" fill="none" stroke="#fce6c0" strokeWidth="1.2" opacity="0.4" />
    </svg>
  );
}

function ComedyArt() {
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id="hw-ge-com-bg" x1="0.15" y1="0" x2="0.85" y2="1">
          <stop offset="0%" stopColor="#3a2a10" />
          <stop offset="100%" stopColor="#0c0804" />
        </linearGradient>
        <linearGradient id="hw-ge-com-face" x1="0.3" y1="0" x2="0.85" y2="1">
          <stop offset="0%" stopColor="#fff6e4" />
          <stop offset="100%" stopColor="#c4a070" />
        </linearGradient>
        <linearGradient id="hw-ge-com-side" x1="0" y1="0" x2="1" y2="0.2">
          <stop offset="0%" stopColor="#8a6840" />
          <stop offset="100%" stopColor="#3a2814" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="url(#hw-ge-com-bg)" />
      <ellipse cx="412" cy="188" rx="210" ry="150" fill="rgba(154,122,58,0.24)" />
      <ellipse cx="468" cy="220" rx="160" ry="186" fill="url(#hw-ge-com-side)" />
      <ellipse cx="400" cy="200" rx="160" ry="186" fill="url(#hw-ge-com-face)" />
      <path d="M400 14 A160 186 0 0 1 400 386 L468 386 A160 186 0 0 0 468 34 Z" fill="url(#hw-ge-com-side)" opacity="0.35" />
      <path d="M324 172 C344 142 376 142 392 172" fill="none" stroke="#2a1a0c" strokeWidth="11" strokeLinecap="round" />
      <path d="M412 172 C428 142 460 142 480 172" fill="none" stroke="#2a1a0c" strokeWidth="11" strokeLinecap="round" />
      <ellipse cx="356" cy="200" rx="18" ry="26" fill="#1c1208" />
      <ellipse cx="448" cy="200" rx="18" ry="26" fill="#1c1208" />
      <path d="M322 248 C348 332 456 332 480 248 C452 286 352 286 322 248 Z" fill="#2a1a0c" />
      <ellipse cx="318" cy="218" rx="24" ry="14" fill="rgba(196,90,34,0.32)" />
      <ellipse cx="486" cy="218" rx="24" ry="14" fill="rgba(196,90,34,0.32)" />
    </svg>
  );
}
