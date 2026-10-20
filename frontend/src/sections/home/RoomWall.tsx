import { useId, type CSSProperties, type ReactNode } from "react";
import { RoomWallContext } from "./roomWallContext";

/**
 * Room Home lower half on the desk (mockup r11a): one library wall hung from a
 * crown moulding. Each level is a centre bay of shelving with walnut-panelled
 * side walls. Every side wall carries one dim, unique feature and keeps a clear
 * panel free. Decorative only: every node here is aria-hidden. Tokens only;
 * the --hw-wall-* aliases are colour-mixes of room tokens (room-wall.css).
 */

const INK = "var(--hw-wall-ink)";
const INK2 = "var(--hw-wall-ink2)";
const KICK = "var(--hw-wall-kick)";
const PA = "var(--hw-wall-paper-a)";
const PB = "var(--hw-wall-paper-b)";
const BRASS = "var(--hw-wall-brass)";
const BRASS_HI = "var(--hw-wall-brass-hi)";
const BRASS_LO = "var(--hw-wall-brass-lo)";
const W1 = "var(--hw-wall-1)";
const W2 = "var(--hw-wall-2)";
const W3 = "var(--hw-wall-3)";
const W4 = "var(--hw-wall-4)";
const CORE = "var(--hw-wall-core)";
const LAMP = "var(--hw-wall-lamp)";
const HI = "var(--hw-wall-hi)";

function useUid(prefix: string) {
  return `${prefix}${useId().replace(/[^a-zA-Z0-9]/g, "")}`;
}

/** Walnut moulded frame with a brass sight line; children draw in the inner box. */
function Frame({ w, h, mat = 8, children }: { w: number; h: number; mat?: number; children: ReactNode }) {
  const g = useUid("hwWallFr");
  return (
    <svg viewBox={`0 0 ${w} ${h}`} className="hw-room-wall__fx-svg hw-room-wall__fx-svg--framed">
      <defs>
        <linearGradient id={g} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor={W4} />
          <stop offset="0.5" stopColor={W2} />
          <stop offset="1" stopColor={W1} />
        </linearGradient>
      </defs>
      <rect width={w} height={h} rx="1.5" fill={`url(#${g})`} />
      <rect x="2" y="2" width={w - 4} height={h - 4} fill="none" stroke={HI} strokeOpacity="0.15" />
      <g transform={`translate(${mat},${mat})`}>{children}</g>
      <rect x={mat - 1.5} y={mat - 1.5} width={w - 2 * mat + 3} height={h - 2 * mat + 3} fill="none" stroke={BRASS} strokeWidth="1" opacity="0.7" />
    </svg>
  );
}

function MapFeature() {
  const w = 210;
  const h = 140;
  const iw = w - 16;
  const ih = h - 16;
  const g = useUid("hwWallMap");
  return (
    <Frame w={w} h={h}>
      <defs>
        <linearGradient id={g} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor={PA} />
          <stop offset="1" stopColor={PB} />
        </linearGradient>
      </defs>
      <rect width={iw} height={ih} fill={`url(#${g})`} />
      <rect width={iw} height={ih} fill={INK2} opacity="0.18" />
      <path
        d={`M14 ${ih * 0.62} C30 ${ih * 0.3} 58 ${ih * 0.22} 80 ${ih * 0.34} C96 ${ih * 0.18} 120 ${ih * 0.2} 132 ${ih * 0.36} C150 ${ih * 0.5} 140 ${ih * 0.7} 118 ${ih * 0.74} C96 ${ih * 0.92} 60 ${ih * 0.86} 44 ${ih * 0.78} C28 ${ih * 0.84} 12 ${ih * 0.76} 14 ${ih * 0.62}Z`}
        fill={INK2}
        fillOpacity="0.22"
        stroke={INK2}
        strokeWidth="1"
      />
      <path d={`M150 ${ih * 0.2} c10 -4 20 2 22 10 c-4 8 -14 10 -22 4z`} fill={INK2} fillOpacity="0.25" stroke={INK2} />
      <path d={`M36 ${ih * 0.66} Q70 ${ih * 0.4} 104 ${ih * 0.52} T164 ${ih * 0.32}`} fill="none" stroke={KICK} strokeWidth="1.4" strokeDasharray="3 3" />
      <path d={`M160 ${ih * 0.28} l8 8 m0 -8 l-8 8`} stroke={KICK} strokeWidth="1.6" />
      <g transform={`translate(${iw - 30},${ih - 28})`} stroke={INK} strokeWidth="0.8" opacity="0.7">
        <circle r="13" fill="none" />
        <path d="M0 -17 L3 0 L0 17 L-3 0Z M-17 0 L0 3 L17 0 L0 -3Z" fill={INK2} />
      </g>
      <path d={`M0 ${ih * 0.5} H${iw} M${iw * 0.5} 0 V${ih}`} stroke={INK2} strokeWidth="0.4" opacity="0.35" />
    </Frame>
  );
}

function ManuscriptFeature() {
  const w = 120;
  const h = 166;
  const iw = w - 18;
  const ih = h - 18;
  const g = useUid("hwWallMs");
  const rot = `rotate(-1.2 ${iw / 2} ${ih / 2})`;
  return (
    <Frame w={w} h={h} mat={9}>
      <defs>
        <linearGradient id={g} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor={PA} />
          <stop offset="1" stopColor={PB} />
        </linearGradient>
      </defs>
      <rect width={iw} height={ih} fill={W1} />
      <rect x="6" y="6" width={iw - 12} height={ih - 12} fill={`url(#${g})`} transform={rot} />
      <g transform={rot}>
        <text x="12" y="38" fontFamily="Georgia, serif" fontSize="26" fill={KICK}>
          T
        </text>
        {Array.from({ length: 13 }, (_, k) => (
          <rect
            key={k}
            x={k > 2 ? 12 : 34}
            y={16 + k * 9}
            width={k % 5 !== 4 ? iw - 24 - ((k * 13) % 28) : iw * 0.45}
            height="2.4"
            fill={INK2}
            opacity="0.55"
          />
        ))}
        <path d={`M14 ${16 + 6 * 9 + 1} H${iw - 30}`} stroke={KICK} strokeWidth="1.3" />
        <path d={`M${iw - 40} ${16 + 8 * 9 - 4} q8 -6 16 0`} stroke={KICK} fill="none" strokeWidth="1" />
      </g>
    </Frame>
  );
}

function NicheFeature() {
  const w = 110;
  const h = 170;
  const x = w / 2;
  const g = useUid("hwWallNi");
  const r = w / 2;
  return (
    <svg viewBox={`0 0 ${w} ${h}`} className="hw-room-wall__fx-svg">
      <defs>
        <linearGradient id={g} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="var(--hw-wall-0)" />
          <stop offset="1" stopColor={W1} />
        </linearGradient>
        <radialGradient id={`${g}l`} cx="0.5" cy="0" r="0.9">
          <stop offset="0" stopColor={CORE} stopOpacity="0.3" />
          <stop offset="0.5" stopColor={LAMP} stopOpacity="0.08" />
          <stop offset="1" stopColor={LAMP} stopOpacity="0" />
        </radialGradient>
      </defs>
      <path d={`M0 ${h} V${r} A${r} ${r} 0 0 1 ${w} ${r} V${h}Z`} fill={W2} />
      <path d={`M8 ${h - 10} V${r} A${r - 8} ${r - 8} 0 0 1 ${w - 8} ${r} V${h - 10}Z`} fill={`url(#${g})`} />
      <path d={`M8 ${h - 10} V${r} A${r - 8} ${r - 8} 0 0 1 ${w - 8} ${r} V${h - 10}Z`} fill={`url(#${g}l)`} />
      <path d={`M8 ${h - 10} V${r} A${r - 8} ${r - 8} 0 0 1 ${w - 8} ${r}`} fill="none" stroke="var(--hw-wall-0)" strokeOpacity="0.7" strokeWidth="6" />
      <ellipse cx={x} cy={h - 22} rx="26" ry="5" fill="var(--hw-wall-0)" opacity="0.6" />
      <path d={`M${x - 17} ${h - 24} Q${x - 21} ${h - 50} ${x - 10} ${h - 54} H${x + 10} Q${x + 21} ${h - 50} ${x + 17} ${h - 24}Z`} fill={W1} stroke={BRASS} strokeWidth="1" />
      <rect x={x - 8} y={h - 61} width="16" height="8" rx="2" fill={BRASS_LO} />
      <path d={`M${x - 3} ${h - 60} Q${x + 14} ${h - 110} ${x + 38} ${h - 136} Q${x + 28} ${h - 104} ${x + 4} ${h - 58}Z`} fill={PA} opacity="0.85" />
      <path d={`M${x - 2} ${h - 58} L${x + 34} ${h - 130}`} stroke={INK2} strokeWidth="1" />
      <rect x={x - 38} y={h - 30} width="22" height="6" fill={PB} opacity="0.7" transform={`rotate(-6 ${x - 27} ${h - 27})`} />
      <rect x="-4" y={h - 12} width={w + 8} height="12" fill={W3} />
      <rect x="-4" y={h - 12} width={w + 8} height="1.5" fill={HI} opacity="0.3" />
      <circle cx={x} cy={r - 18} r="2.5" fill={CORE} />
    </svg>
  );
}

function ClockFeature() {
  const d = 84;
  const r = d / 2;
  const g = useUid("hwWallCk");
  return (
    <svg viewBox={`0 0 ${d} ${d + 40}`} className="hw-room-wall__fx-svg hw-room-wall__fx-svg--framed">
      <defs>
        <radialGradient id={g}>
          <stop offset="0.7" stopColor={PA} />
          <stop offset="1" stopColor={PB} />
        </radialGradient>
      </defs>
      <path d={`M${r - 10} ${d - 4} L${r - 7} ${d + 34} H${r + 7} L${r + 10} ${d - 4}Z`} fill={W2} />
      <line x1={r} y1={d - 4} x2={r} y2={d + 18} stroke={BRASS} strokeWidth="1.5" />
      <circle cx={r} cy={d + 26} r="9" fill={BRASS_LO} stroke={BRASS_HI} strokeWidth="1" />
      <circle cx={r} cy={r} r={r} fill={W3} />
      <circle cx={r} cy={r} r={r - 5} fill={BRASS} />
      <circle cx={r} cy={r} r={r - 8} fill={`url(#${g})`} />
      {Array.from({ length: 12 }, (_, k) => (
        <line
          key={k}
          x1={r}
          y1={k % 3 === 0 ? 12 : 14}
          x2={r}
          y2="18"
          stroke={INK}
          strokeWidth={k % 3 === 0 ? 1.6 : 0.8}
          transform={`rotate(${k * 30} ${r} ${r})`}
        />
      ))}
      <path d={`M${r} ${r} L${r - 14} ${r - 18}`} stroke={INK} strokeWidth="2.4" strokeLinecap="round" />
      <path d={`M${r} ${r} L${r + 4} ${r - 30}`} stroke={INK} strokeWidth="1.5" strokeLinecap="round" />
      <circle cx={r} cy={r} r="2.5" fill={KICK} />
    </svg>
  );
}

function Profile({ w, h, flip }: { w: number; h: number; flip: boolean }) {
  const s = flip ? -1 : 1;
  const cx = w / 2;
  const d = `M${cx - 8 * s} ${h} C${cx - 12 * s} ${h * 0.78} ${cx - 14 * s} ${h * 0.62} ${cx - 6 * s} ${h * 0.56} C${cx - 14 * s} ${h * 0.5} ${cx - 16 * s} ${h * 0.3} ${cx - 2 * s} ${h * 0.22} C${cx + 10 * s} ${h * 0.16} ${cx + 14 * s} ${h * 0.3} ${cx + 12 * s} ${h * 0.4} L${cx + 16 * s} ${h * 0.48} L${cx + 11 * s} ${h * 0.5} L${cx + 12 * s} ${h * 0.58} C${cx + 8 * s} ${h * 0.64} ${cx + 4 * s} ${h * 0.66} ${cx + 6 * s} ${h * 0.74} C${cx + 18 * s} ${h * 0.8} ${cx + 24 * s} ${h * 0.9} ${cx + 24 * s} ${h}Z`;
  return <path d={d} fill={W1} />;
}

function OvalPortrait({ x, y, w, h, flip }: { x: number; y: number; w: number; h: number; flip: boolean }) {
  const c = useUid("hwWallOv");
  return (
    <g transform={`translate(${x},${y})`}>
      <defs>
        <clipPath id={c}>
          <ellipse cx={w / 2} cy={h / 2} rx={w / 2 - 7} ry={h / 2 - 7} />
        </clipPath>
      </defs>
      <ellipse cx={w / 2} cy={h / 2} rx={w / 2} ry={h / 2} fill={W2} />
      <ellipse cx={w / 2} cy={h / 2} rx={w / 2 - 4} ry={h / 2 - 4} fill="none" stroke={BRASS} strokeWidth="1.2" />
      <g clipPath={`url(#${c})`}>
        <rect width={w} height={h} fill={PB} />
        <Profile w={w} h={h - 6} flip={flip} />
      </g>
    </g>
  );
}

function SilhouettesFeature() {
  return (
    <svg viewBox="0 0 200 150" className="hw-room-wall__fx-svg hw-room-wall__fx-svg--framed">
      <OvalPortrait x={0} y={20} w={58} h={76} flip={false} />
      <g transform="translate(70,0)">
        <rect width="60" height="80" rx="1.5" fill={W3} />
        <rect x="6" y="6" width="48" height="68" fill={PB} />
        <rect x="4.5" y="4.5" width="51" height="71" fill="none" stroke={BRASS} opacity="0.7" />
        <g transform="translate(6,6)">
          <Profile w={48} h={68} flip />
        </g>
      </g>
      <OvalPortrait x={142} y={30} w={48} h={62} flip />
      <OvalPortrait x={84} y={94} w={42} h={52} flip={false} />
    </svg>
  );
}

function BookshelfFeature() {
  const books: Array<[number, number, number]> = [
    [14, 58, 0],
    [18, 66, 3],
    [12, 52, 7],
    [16, 62, 9],
    [20, 70, 5],
  ];
  let x = 10;
  const spines = books.map(([w, h, c]) => {
    const el = (
      <g key={`${x}-${c}`}>
        <rect x={x} y={96 - h} width={w} height={h} rx="1" fill={`var(--hw-spine-${c})`} />
        <rect x={x} y={100 - h} width={w} height="2" fill={BRASS} opacity="0.6" />
        <rect x={x} y={96 - h} width="2" height={h} fill={HI} opacity="0.15" />
      </g>
    );
    x += w + 1;
    return el;
  });
  return (
    <svg viewBox="0 0 200 122" className="hw-room-wall__fx-svg hw-room-wall__fx-svg--framed">
      {spines}
      <rect x={x + 4} y={32} width="15" height="64" rx="1" fill="var(--hw-spine-1)" transform={`rotate(14 ${x + 19} 96)`} />
      <path d="M150 96 L146 74 H170 L166 96Z" fill={BRASS_LO} />
      <rect x="144" y="70" width="28" height="6" fill={BRASS} />
      <path d="M158 70 C150 52 138 46 128 44 C142 40 154 50 158 66 C156 46 162 30 174 22 C168 38 164 52 160 70 C166 54 178 48 190 50 C178 54 168 62 160 70Z" fill="var(--hw-spine-7)" />
      <path d="M158 68 C152 58 146 54 140 52" stroke="var(--hw-spine-11)" strokeWidth="1" fill="none" />
      <rect x="0" y="96" width="200" height="10" fill={W3} />
      <rect x="0" y="96" width="200" height="1.5" fill={HI} opacity="0.3" />
      <path d="M20 106 V122 L38 106Z M180 106 V122 L162 106Z" fill={W1} />
    </svg>
  );
}

function LetterFeature() {
  const lens = [96, 88, 100, 70, 92, 60];
  return (
    <svg viewBox="0 0 150 140" className="hw-room-wall__fx-svg hw-room-wall__fx-svg--framed">
      <g transform="rotate(4 75 70)">
        <path d="M10 8 H136 V124 L126 132 H10Z" fill={PB} />
        <path d="M136 124 L126 124 V132Z" fill={INK2} opacity="0.5" />
        <path d="M10 50 H136" stroke={INK2} strokeWidth="0.5" opacity="0.4" />
        <text x="16" y="22" fontFamily="Georgia, serif" fontStyle="italic" fontSize="11" fill={INK}>
          My dear reader,
        </text>
        {lens.map((len, k) => (
          <rect key={k} x="16" y={30 + k * 9} width={len} height="2.2" fill={INK2} opacity="0.55" />
        ))}
        <text x="70" y="104" fontFamily="Georgia, serif" fontStyle="italic" fontSize="10" fill={INK2}>
          yours, by the fire
        </text>
        <circle cx="112" cy="118" r="13" fill="var(--hw-spine-4)" />
        <circle cx="112" cy="118" r="9" fill="none" stroke={W1} strokeOpacity="0.5" strokeWidth="1.5" />
        <path d="M112 111 Q116 117 112 124 Q108 117 112 111Z" fill={W1} opacity="0.4" />
      </g>
      <circle cx="74" cy="8" r="4.5" fill={BRASS} stroke={BRASS_HI} strokeWidth="1" />
    </svg>
  );
}

function GlobeFeature() {
  const g = useUid("hwWallGl");
  return (
    <svg viewBox="0 0 120 150" className="hw-room-wall__fx-svg hw-room-wall__fx-svg--framed">
      <defs>
        <radialGradient id={g} cx="0.38" cy="0.35" r="0.7">
          <stop offset="0" stopColor={PB} />
          <stop offset="0.7" stopColor="var(--hw-spine-6)" />
          <stop offset="1" stopColor={W3} />
        </radialGradient>
        <clipPath id={`${g}c`}>
          <circle cx="60" cy="58" r="38" />
        </clipPath>
      </defs>
      <circle cx="60" cy="58" r="38" fill={`url(#${g})`} />
      <g clipPath={`url(#${g}c)`} fill="var(--hw-spine-7)" opacity="0.55">
        <path d="M30 40 c10 -10 24 -8 28 2 c-2 10 -14 12 -16 22 c-8 4 -16 -10 -12 -24z" />
        <path d="M66 30 c12 -2 22 8 20 18 c-6 6 -16 2 -18 12 c4 10 -2 18 -8 20 c-6 -12 -2 -26 0 -34 c-4 -6 0 -14 6 -16z" />
      </g>
      <g clipPath={`url(#${g}c)`} stroke={INK2} strokeWidth="0.5" fill="none" opacity="0.6">
        <ellipse cx="60" cy="58" rx="38" ry="12" />
        <ellipse cx="60" cy="58" rx="14" ry="38" />
      </g>
      <path d="M18 58 A42 42 0 0 1 102 58" fill="none" stroke={BRASS} strokeWidth="3" transform="rotate(-20 60 58)" />
      <path d="M60 100 V122" stroke={BRASS_LO} strokeWidth="4" />
      <path d="M36 136 Q60 116 84 136Z" fill={W3} />
      <rect x="20" y="134" width="80" height="8" fill={W3} />
      <rect x="20" y="134" width="80" height="1.5" fill={HI} opacity="0.3" />
    </svg>
  );
}

function SconceFeature() {
  const g = useUid("hwWallSc");
  return (
    <svg viewBox="0 0 120 170" className="hw-room-wall__fx-svg hw-room-wall__fx-svg--lit">
      <defs>
        <radialGradient id={g} cx="0.5" cy="0.3" r="0.55">
          <stop offset="0" stopColor={CORE} stopOpacity="0.5" />
          <stop offset="0.3" stopColor={LAMP} stopOpacity="0.14" />
          <stop offset="1" stopColor={LAMP} stopOpacity="0" />
        </radialGradient>
      </defs>
      <ellipse cx="60" cy="50" rx="60" ry="80" fill={`url(#${g})`} />
      <path d="M52 130 Q60 112 68 130 V150 Q60 160 52 150Z" fill={BRASS_LO} />
      <path d="M60 128 Q60 96 60 86" stroke={BRASS} strokeWidth="3" />
      <path d="M60 128 C60 110 72 104 60 94" stroke={BRASS} strokeWidth="2" fill="none" />
      <path d="M44 86 H76 L70 92 H50Z" fill={BRASS} />
      <rect x="55" y="56" width="10" height="30" fill={PA} />
      <path d="M60 38 Q67 48 60 56 Q53 48 60 38Z" fill={CORE} />
      <path d="M44 30 Q60 16 76 30 L72 44 H48Z" fill={PA} opacity="0.18" />
    </svg>
  );
}

type FeatureKey = "map" | "clock" | "niche" | "sconce" | "bookshelf" | "letter" | "manuscript" | "silhouettes" | "globe";

const FEATURES: Record<FeatureKey, { el: () => ReactNode; w: number; dark?: boolean }> = {
  map: { el: () => <MapFeature />, w: 210, dark: true },
  clock: { el: () => <ClockFeature />, w: 84 },
  niche: { el: () => <NicheFeature />, w: 110 },
  sconce: { el: () => <SconceFeature />, w: 120 },
  bookshelf: { el: () => <BookshelfFeature />, w: 200 },
  letter: { el: () => <LetterFeature />, w: 150, dark: true },
  manuscript: { el: () => <ManuscriptFeature />, w: 120, dark: true },
  silhouettes: { el: () => <SilhouettesFeature />, w: 200 },
  globe: { el: () => <GlobeFeature />, w: 120 },
};

/** Panel rect and feature position, in mockup px on a 350px side wall of height H. */
type SideSpec = { panels: Array<[number, number, number, number]>; feature: FeatureKey; at: [number, number] };
type LevelSpec = { H: number; tall?: boolean; l: SideSpec; r: SideSpec };

/* r11a SP11 table. One side of each level is dressed high and the other low;
   no feature repeats on the same level, and each side keeps a clear panel. */
const LEVELS: Record<RoomWallName, LevelSpec> = {
  popular: {
    H: 380,
    l: { panels: [[60, 190, 260, 160]], feature: "map", at: [90, 30] },
    r: { panels: [[40, 28, 270, 190]], feature: "clock", at: [150, 232] },
  },
  latest: {
    H: 712,
    tall: true,
    l: { panels: [[40, 250, 270, 170], [40, 476, 270, 210]], feature: "niche", at: [130, 50] },
    r: { panels: [[30, 30, 240, 394], [40, 476, 270, 210]], feature: "sconce", at: [214, 60] },
  },
  pulse: {
    H: 470,
    l: { panels: [[50, 200, 270, 240]], feature: "bookshelf", at: [110, 50] },
    r: { panels: [[30, 28, 270, 250]], feature: "letter", at: [150, 300] },
  },
  classics: {
    H: 372,
    l: { panels: [[140, 28, 190, 316]], feature: "sconce", at: [10, 140] },
    r: { panels: [[20, 28, 170, 316]], feature: "manuscript", at: [206, 80] },
  },
  story: {
    H: 420,
    l: { panels: [[50, 190, 270, 206]], feature: "silhouettes", at: [100, 28] },
    r: { panels: [[30, 28, 250, 224]], feature: "globe", at: [180, 266] },
  },
};

export type RoomWallName = "popular" | "latest" | "pulse" | "classics" | "story";

const SIDE_W = 350;
const pct = (n: number, of: number) => `${((n / of) * 100).toFixed(3)}%`;

function Side({ spec, H, tall, side }: { spec: SideSpec; H: number; tall?: boolean; side: "l" | "r" }) {
  const feature = FEATURES[spec.feature];
  const featureStyle = {
    left: pct(spec.at[0], SIDE_W),
    top: pct(spec.at[1], H),
    width: pct(feature.w, SIDE_W),
  } as CSSProperties;
  return (
    <div className={`hw-room-wall__side hw-room-wall__side--${side}`} aria-hidden="true">
      {tall ? <i className="hw-room-wall__dado" style={{ top: pct(H * 0.64 - 14, H) }} /> : null}
      {spec.panels.map(([x, y, w, h]) => (
        <i
          key={`${x}-${y}`}
          className="hw-room-wall__panel"
          style={{ left: pct(x, SIDE_W), top: pct(y, H), width: pct(w, SIDE_W), height: pct(h, H) }}
        />
      ))}
      <span className={`hw-room-wall__fx hw-room-wall__fx--${spec.feature}${feature.dark ? " is-paper" : ""}`} style={featureStyle}>
        {feature.el()}
      </span>
    </div>
  );
}

export function RoomWallCrown() {
  return (
    <div className="hw-room-wall__crown" aria-hidden="true">
      <i className="hw-room-wall__crown-a" />
      <i className="hw-room-wall__crown-b" />
      <i className="hw-room-wall__crown-c" />
    </div>
  );
}

export function RoomWallBase() {
  return <div className="hw-room-wall__base" aria-hidden="true" />;
}

type RoomWallLevelProps = {
  name: RoomWallName;
  children: ReactNode;
};

/** One wall level: the rail (section headings sit on it), side walls, and the centre bay. */
export function RoomWallLevel({ name, children }: RoomWallLevelProps) {
  const spec = LEVELS[name];
  return (
    <div className={`hw-room-wall__level hw-room-wall__level--${name}`}>
      <i className="hw-room-wall__rail" aria-hidden="true" />
      <Side spec={spec.l} H={spec.H} tall={spec.tall} side="l" />
      <Side spec={spec.r} H={spec.H} tall={spec.tall} side="r" />
      <div className="hw-room-wall__bay">
        <RoomWallContext.Provider value>{children}</RoomWallContext.Provider>
      </div>
    </div>
  );
}

type CompartmentProps = {
  light?: "bar" | "pendant" | "none";
  className?: string;
  children: ReactNode;
};

/** A recessed compartment of the bay: dark back, soft top light, posts at its sides. */
export function RoomWallCompartment({ light = "bar", className = "", children }: CompartmentProps) {
  return (
    <div className={`hw-room-wall__cmp hw-room-wall__cmp--${light} ${className}`.trim()}>
      {light === "bar" ? <i className="hw-room-wall__plight" aria-hidden="true" /> : null}
      {light === "pendant" ? (
        <i className="hw-room-wall__pendant" aria-hidden="true">
          <b />
        </i>
      ) : null}
      {children}
    </div>
  );
}
