type ArtProps = { art: string };

/**
 * One poster per collection. Each scene owns its sky, light, and subject.
 * Nothing is shared: no common moon, flame, book, or ground.
 * Ivory / terracotta / deep-ember language matches HearthWrite FE tokens.
 */
export function CollectionsPhoneArt({ art }: ArtProps) {
  const id = `hw-cpa-${art.replace(/[^a-z0-9_-]/gi, "") || "mark"}`;
  return (
    <svg
      className="hw-collections-phone-art"
      viewBox="0 0 320 440"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
      focusable="false"
      preserveAspectRatio="xMidYMid slice"
    >
      <Scene art={art} id={id} />
    </svg>
  );
}

function Scene({ art, id }: { art: string; id: string }) {
  switch (art) {
    case "best":
      return <BestScene id={id} />;
    case "popular":
      return <PopularScene id={id} />;
    case "consistency":
      return <CadenceScene id={id} />;
    case "trending":
      return <TrendingScene id={id} />;
    case "hidden_gems":
      return <GemScene id={id} />;
    case "critically_acclaimed":
      return <AcclaimScene id={id} />;
    case "bingeable":
      return <BingeScene id={id} />;
    case "new_noteworthy":
      return <FreshScene id={id} />;
    case "most_recommended":
      return <LetterScene id={id} />;
    case "strongest_fans":
      return <FansScene id={id} />;
    default:
      return <BingeScene id={id} />;
  }
}

/** Best Story — award book on a stone plinth under a warm spotlight. */
function BestScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-sky`} x1="0.5" y1="0" x2="0.5" y2="1">
          <stop offset="0%" stopColor="#5a3a28" />
          <stop offset="35%" stopColor="#241810" />
          <stop offset="100%" stopColor="#060504" />
        </linearGradient>
        <radialGradient id={`${id}-spot`} cx="50%" cy="28%" r="42%">
          <stop offset="0%" stopColor="rgba(252,230,192,0.38)" />
          <stop offset="55%" stopColor="rgba(196,90,34,0.12)" />
          <stop offset="100%" stopColor="rgba(196,90,34,0)" />
        </radialGradient>
        <linearGradient id={`${id}-plinth`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#9a8672" />
          <stop offset="45%" stopColor="#5c4a3a" />
          <stop offset="100%" stopColor="#2a2118" />
        </linearGradient>
        <linearGradient id={`${id}-page`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#f6ead8" />
          <stop offset="100%" stopColor="#d8c4a8" />
        </linearGradient>
        <linearGradient id={`${id}-spine`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#6a240e" />
          <stop offset="100%" stopColor="#c45a22" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <ellipse cx="160" cy="150" rx="118" ry="150" fill={`url(#${id}-spot)`} />
      <path
        d="M54 52 l5.2 1.4 -3.4 3.8 0.3 5.2 -4.6 2.6 -4.6-2.6 0.3-5.2 -3.4-3.8 z"
        fill="#fce6c0"
        opacity="0.85"
      />
      <path d="M268 78 l3.2 0.8 -2.1 2.4 0.2 3.2 -2.8 1.6 -2.8-1.6 0.2-3.2 -2.1-2.4 z" fill="#fce6c0" opacity="0.45" />
      <ellipse cx="160" cy="336" rx="118" ry="16" fill="#0c0907" />
      <path d="M58 300 H262 L286 336 H34 Z" fill="#140f0c" />
      <path d="M74 262 H246 L262 300 H58 Z" fill={`url(#${id}-plinth)`} />
      <path d="M74 262 H246 L240 254 H80 Z" fill="#b8a48c" opacity="0.55" />
      <path d="M126 98 H190 L212 82 V246 L190 264 H126 Z" fill="#1a120e" />
      <rect x="114" y="98" width="76" height="166" rx="2" fill={`url(#${id}-page)`} />
      <rect x="114" y="98" width="12" height="166" fill={`url(#${id}-spine)`} />
      <path d="M150 98 H168 L160 214 L148 200 Z" fill="#c45a22" />
      <path d="M150 98 H168 L164 108 H152 Z" fill="#e07a2f" />
      <rect x="138" y="136" width="40" height="4" rx="1" fill="#6a5344" opacity="0.7" />
      <rect x="138" y="148" width="28" height="3.5" rx="1" fill="#6a5344" opacity="0.55" />
      <rect x="138" y="160" width="34" height="3.5" rx="1" fill="#6a5344" opacity="0.4" />
      <circle cx="158" cy="210" r="10" fill="#8b3a16" />
      <circle cx="158" cy="210" r="6" fill="#fce6c0" />
    </g>
  );
}

/** Popular — layered reader silhouettes around a shared ember. */
function PopularScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-sky`} cx="50%" cy="18%" r="78%">
          <stop offset="0%" stopColor="#3a3228" />
          <stop offset="48%" stopColor="#16120e" />
          <stop offset="100%" stopColor="#050403" />
        </radialGradient>
        <radialGradient id={`${id}-ember`} cx="50%" cy="50%" r="50%">
          <stop offset="0%" stopColor="#fde68a" />
          <stop offset="40%" stopColor="#e07a2f" />
          <stop offset="100%" stopColor="rgba(196,90,34,0)" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <ellipse cx="160" cy="248" rx="70" ry="48" fill={`url(#${id}-ember)`} opacity="0.55" />
      <ellipse cx="160" cy="328" rx="130" ry="20" fill="#0a0806" />
      <path d="M36 308 C40 248 58 228 78 228 C98 228 112 252 114 308 Z" fill="#14110e" />
      <ellipse cx="77" cy="214" rx="15" ry="17" fill="#1c1814" />
      <path d="M210 312 C214 250 232 230 252 230 C272 230 288 254 290 312 Z" fill="#12100d" />
      <ellipse cx="252" cy="216" rx="15" ry="16" fill="#1a1612" />
      <path d="M68 314 C72 236 98 210 124 210 C150 210 168 244 170 314 Z" fill="#221c16" />
      <ellipse cx="122" cy="192" rx="20" ry="22" fill="#2a241c" />
      <path d="M148 318 C152 228 186 198 220 198 C254 198 278 240 280 318 Z" fill="#2e2820" />
      <ellipse cx="218" cy="178" rx="24" ry="26" fill="#3a342c" />
      <path d="M96 322 C100 230 136 198 172 198 C208 198 236 238 238 322 Z" fill="#463c32" />
      <ellipse cx="170" cy="176" rx="26" ry="28" fill="#5c534a" />
      <ellipse cx="162" cy="168" rx="7" ry="4.5" fill="#d8c4a8" opacity="0.9" />
      <circle cx="176" cy="248" r="6" fill="#c45a22" />
      <circle cx="176" cy="248" r="2.5" fill="#fde68a" />
    </g>
  );
}

/** Consistently Updated — clock face with warm cadence hand. */
function CadenceScene({ id }: { id: string }) {
  const ticks = [0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300, 330];
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-face`} cx="42%" cy="36%" r="68%">
          <stop offset="0%" stopColor="#3a342c" />
          <stop offset="100%" stopColor="#0c0a08" />
        </radialGradient>
        <linearGradient id={`${id}-rim`} x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0%" stopColor="#cbb89a" />
          <stop offset="50%" stopColor="#6a5344" />
          <stop offset="100%" stopColor="#2a2118" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill="#07080c" />
      <circle cx="160" cy="196" r="118" fill={`url(#${id}-rim)`} />
      <circle cx="160" cy="196" r="104" fill="#1a1612" />
      <circle cx="160" cy="196" r="96" fill={`url(#${id}-face)`} />
      {ticks.map((deg) => (
        <rect
          key={deg}
          x="158"
          y="112"
          width={deg % 90 === 0 ? 5 : 3}
          height={deg % 90 === 0 ? 16 : 10}
          rx="1"
          fill={deg === 300 ? "#e8a04a" : "#cbb89a"}
          opacity={deg % 90 === 0 ? 1 : 0.65}
          transform={`rotate(${deg} 160 196)`}
        />
      ))}
      <rect x="157" y="128" width="6" height="72" rx="2" fill="#f4efe6" transform="rotate(-48 160 196)" />
      <rect x="158.5" y="116" width="3" height="86" rx="1.5" fill="#e07a2f" transform="rotate(18 160 196)" />
      <circle cx="160" cy="196" r="10" fill="#8b4518" />
      <circle cx="160" cy="196" r="4.5" fill="#fce6c0" />
    </g>
  );
}

/** Trending — comet cutting a warm arc across a dusk sky. */
function TrendingScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-sky`} x1="1" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#6a2a12" />
          <stop offset="32%" stopColor="#2a120c" />
          <stop offset="100%" stopColor="#050302" />
        </linearGradient>
        <linearGradient id={`${id}-tail`} x1="1" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#fff6e0" />
          <stop offset="18%" stopColor="#fde68a" />
          <stop offset="48%" stopColor="#e07a2f" />
          <stop offset="100%" stopColor="rgba(58,18,8,0)" />
        </linearGradient>
        <radialGradient id={`${id}-core`} cx="40%" cy="35%" r="60%">
          <stop offset="0%" stopColor="#fffaf3" />
          <stop offset="45%" stopColor="#fde68a" />
          <stop offset="100%" stopColor="#e07a2f" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <path d="M12 64 h52 l-10 5 h-52 z" fill="rgba(252,230,192,0.22)" />
      <path d="M28 108 h70 l-10 5 h-70 z" fill="rgba(252,230,192,0.12)" />
      <path d="M6 152 h40 l-8 4 h-40 z" fill="rgba(252,230,192,0.08)" />
      <path d="M248 128 C156 162 78 226 32 308 L86 328 C124 246 188 186 258 152 Z" fill={`url(#${id}-tail)`} />
      <circle cx="252" cy="108" r="34" fill={`url(#${id}-core)`} />
      <circle cx="244" cy="100" r="12" fill="#fffaf3" opacity="0.9" />
      <circle cx="258" cy="118" r="4" fill="#fffaf3" opacity="0.55" />
    </g>
  );
}

/** Hidden Gems — faceted crystal in a shaft of ivory light. */
function GemScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-shaft`} x1="0.15" y1="0" x2="0.55" y2="1">
          <stop offset="0%" stopColor="rgba(252,246,230,0.5)" />
          <stop offset="55%" stopColor="rgba(252,246,230,0.12)" />
          <stop offset="100%" stopColor="rgba(252,246,230,0)" />
        </linearGradient>
        <linearGradient id={`${id}-gem`} x1="0.2" y1="0" x2="0.85" y2="1">
          <stop offset="0%" stopColor="#fff6e8" />
          <stop offset="38%" stopColor="#cbb89a" />
          <stop offset="72%" stopColor="#6a5344" />
          <stop offset="100%" stopColor="#1a1612" />
        </linearGradient>
        <linearGradient id={`${id}-facet`} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#f4efe6" />
          <stop offset="100%" stopColor="#9a3e16" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill="#030302" />
      <path d="M24 0 H142 L218 380 H68 Z" fill={`url(#${id}-shaft)`} />
      <path d="M160 96 L252 152 L252 240 L160 304 L68 240 L68 152 Z" fill={`url(#${id}-gem)`} />
      <path d="M160 96 L252 152 L160 172 Z" fill="#fffaf3" />
      <path d="M160 96 L68 152 L160 172 Z" fill="#e7d3b8" opacity="0.85" />
      <path d="M252 152 L252 240 L160 304 L160 172 Z" fill={`url(#${id}-facet)`} opacity="0.9" />
      <path d="M68 152 L160 172 L160 304 L68 240 Z" fill="#2a241c" opacity="0.55" />
      <path d="M160 148 L200 178 L160 248 L120 178 Z" fill="#1a1612" opacity="0.35" />
      <path d="M236 118 l3 0.8 -2 2.2 0.15 3 -2.7 1.5 -2.7-1.5 0.15-3 -2-2.2 z" fill="#fce6c0" />
      <path d="M86 128 l2.2 0.55 -1.45 1.6 0.1 2.1 -1.95 1.1 -1.95-1.1 0.1-2.1 -1.45-1.6 z" fill="#fce6c0" opacity="0.7" />
      <ellipse cx="160" cy="338" rx="92" ry="11" fill="#0c0a08" />
    </g>
  );
}

/** Critically Acclaimed — laurel wreath cradling a warm seal. */
function AcclaimScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-glow`} cx="50%" cy="42%" r="46%">
          <stop offset="0%" stopColor="rgba(244,228,196,0.42)" />
          <stop offset="100%" stopColor="rgba(244,228,196,0)" />
        </radialGradient>
        <linearGradient id={`${id}-leafL`} x1="1" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#e7d3b8" />
          <stop offset="100%" stopColor="#5c4632" />
        </linearGradient>
        <linearGradient id={`${id}-leafR`} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#f4efe6" />
          <stop offset="100%" stopColor="#7a5a3a" />
        </linearGradient>
        <radialGradient id={`${id}-seal`} cx="40%" cy="35%" r="65%">
          <stop offset="0%" stopColor="#f6ead8" />
          <stop offset="55%" stopColor="#c45a22" />
          <stop offset="100%" stopColor="#6a240e" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill="#14110c" />
      <circle cx="160" cy="196" r="128" fill={`url(#${id}-glow)`} />
      <path d="M118 268 C72 230 62 168 96 118 C88 168 94 214 118 250 Z" fill={`url(#${id}-leafL)`} />
      <path d="M104 140 C118 128 132 142 128 160 C116 148 106 146 96 156 Z" fill="#3a2e24" />
      <path d="M90 176 C108 160 128 170 132 190 C112 176 96 180 84 198 Z" fill="#cbb89a" />
      <path d="M86 216 C104 198 126 210 128 232 C108 216 94 222 82 240 Z" fill="#5c4632" />
      <path d="M202 268 C248 230 258 168 224 118 C232 168 226 214 202 250 Z" fill={`url(#${id}-leafR)`} />
      <path d="M216 140 C202 128 188 142 192 160 C204 148 214 146 224 156 Z" fill="#2a2218" />
      <path d="M230 176 C212 160 192 170 188 190 C208 176 224 180 236 198 Z" fill="#e7d3b8" />
      <path d="M234 216 C216 198 194 210 192 232 C212 216 226 222 238 240 Z" fill="#7a5a3a" />
      <circle cx="160" cy="196" r="54" fill="#1c140e" />
      <circle cx="160" cy="196" r="44" fill={`url(#${id}-seal)`} />
      <path d="M160 174 L174 196 L160 218 L146 196 Z" fill="#6a3a16" />
      <path d="M160 182 L168 196 L160 210 L152 196 Z" fill="#fce6c0" opacity="0.85" />
    </g>
  );
}

/** Bingeable — cascading book stack with a terracotta bookmark. */
function BingeScene({ id }: { id: string }) {
  const slabs = [
    { x: 122, y: 92, w: 76, h: 24, fill: "#2a2118", edge: "#d8c4a8" },
    { x: 106, y: 120, w: 108, h: 26, fill: "#3a3028", edge: "#f4efe6" },
    { x: 88, y: 150, w: 144, h: 28, fill: "#1c1612", edge: "#cbb89a" },
    { x: 70, y: 182, w: 180, h: 30, fill: "#4a3c30", edge: "#efe4d4" },
    { x: 52, y: 216, w: 216, h: 32, fill: "#241c16", edge: "#e7d3b8" },
    { x: 36, y: 252, w: 248, h: 34, fill: "#120e0c", edge: "#fce6c0" },
  ];
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-wall`} x1="0" y1="0" x2="1" y2="0.3">
          <stop offset="0%" stopColor="#2a241c" />
          <stop offset="100%" stopColor="#0c0a08" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-wall)`} />
      <ellipse cx="160" cy="318" rx="140" ry="14" fill="#080604" opacity="0.7" />
      {slabs.map((slab) => (
        <g key={slab.y}>
          <rect x={slab.x} y={slab.y} width={slab.w} height={slab.h} rx="1.5" fill={slab.fill} />
          <rect x={slab.x + slab.w - 9} y={slab.y} width="9" height={slab.h} fill={slab.edge} />
          <rect
            x={slab.x + 10}
            y={slab.y + slab.h * 0.35}
            width={Math.max(24, slab.w * 0.28)}
            height="2.5"
            rx="1"
            fill={slab.edge}
            opacity="0.28"
          />
        </g>
      ))}
      <path d="M250 84 H266 V172 L258 162 L250 172 Z" fill="#9a3412" />
      <path d="M250 84 H266 V96 H250 Z" fill="#c45a22" />
    </g>
  );
}

/** New & Noteworthy — dawn window over a fresh writing desk. */
function FreshScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-sky`} x1="0.5" y1="0" x2="0.5" y2="1">
          <stop offset="0%" stopColor="#4a4036" />
          <stop offset="30%" stopColor="#1c1814" />
          <stop offset="100%" stopColor="#0a0908" />
        </linearGradient>
        <linearGradient id={`${id}-dawn`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#fce6c0" />
          <stop offset="100%" stopColor="#e07a2f" />
        </linearGradient>
        <linearGradient id={`${id}-desk`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#4a3c30" />
          <stop offset="100%" stopColor="#1a140e" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <rect x="208" y="24" width="88" height="100" rx="2" fill="#efe4d4" />
      <rect x="216" y="32" width="72" height="84" fill={`url(#${id}-dawn)`} />
      <rect x="250" y="32" width="5" height="84" fill="#efe4d4" />
      <rect x="216" y="70" width="72" height="5" fill="#efe4d4" />
      <path d="M42 258 H256 L278 312 H20 Z" fill="rgba(252,240,220,0.14)" />
      <path d="M70 188 H236 L254 252 H52 Z" fill={`url(#${id}-desk)`} />
      <path d="M70 188 H236 L228 178 H78 Z" fill="#6a5344" />
      <path d="M198 178 L218 188 L202 156 Z" fill="#c45a22" />
      <path d="M202 156 C228 118 252 96 268 88 C248 112 228 138 210 160 Z" fill="#1c140e" />
      <path d="M202 156 L194 176 L212 168 Z" fill="#f6ead8" />
      <path d="M96 200 H168 L176 236 H88 Z" fill="#e7d3b8" opacity="0.85" />
      <path d="M168 200 L176 208 L168 236 Z" fill="#cbb89a" />
    </g>
  );
}

/** Most Recommended — sealed letter with wax crest. */
function LetterScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-paper`} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#fffaf3" />
          <stop offset="55%" stopColor="#efe4d4" />
          <stop offset="100%" stopColor="#d8c4a8" />
        </linearGradient>
        <linearGradient id={`${id}-flap`} x1="0.5" y1="0" x2="0.5" y2="1">
          <stop offset="0%" stopColor="#e7d3b8" />
          <stop offset="100%" stopColor="#b8a48c" />
        </linearGradient>
        <radialGradient id={`${id}-wax`} cx="40%" cy="35%" r="65%">
          <stop offset="0%" stopColor="#fde68a" />
          <stop offset="45%" stopColor="#e07a2f" />
          <stop offset="100%" stopColor="#6a240e" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill="#080604" />
      <rect x="0" y="0" width="20" height="440" fill="rgba(255,244,224,0.18)" />
      <path d="M112 156 H258 L278 306 H96 Z" fill="#1a120e" />
      <rect x="86" y="128" width="152" height="176" rx="3" fill={`url(#${id}-paper)`} />
      <path d="M86 128 H238 L162 204 Z" fill={`url(#${id}-flap)`} />
      <path d="M86 128 L162 204 L86 304 Z" fill="#d7c2a6" opacity="0.35" />
      <path d="M238 128 L162 204 L238 304 Z" fill="#cbb89a" opacity="0.28" />
      <circle cx="162" cy="198" r="28" fill="#4a180c" opacity="0.35" />
      <circle cx="162" cy="194" r="24" fill={`url(#${id}-wax)`} />
      <circle cx="162" cy="194" r="12" fill="#6a240e" />
      <circle cx="162" cy="194" r="5" fill="#fde68a" />
    </g>
  );
}

/** Strongest Fans — devoted ring around a hearth flame. */
function FansScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-sky`} cx="50%" cy="42%" r="70%">
          <stop offset="0%" stopColor="#3a2418" />
          <stop offset="55%" stopColor="#140e0a" />
          <stop offset="100%" stopColor="#050302" />
        </radialGradient>
        <radialGradient id={`${id}-hearth`} cx="50%" cy="60%" r="50%">
          <stop offset="0%" stopColor="#fde68a" />
          <stop offset="35%" stopColor="#e07a2f" />
          <stop offset="70%" stopColor="#8b3a16" />
          <stop offset="100%" stopColor="rgba(58,18,8,0)" />
        </radialGradient>
        <linearGradient id={`${id}-flame`} x1="0.5" y1="1" x2="0.5" y2="0">
          <stop offset="0%" stopColor="#9a3412" />
          <stop offset="40%" stopColor="#e07a2f" />
          <stop offset="75%" stopColor="#fde68a" />
          <stop offset="100%" stopColor="#fffaf3" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <ellipse cx="160" cy="250" rx="100" ry="70" fill={`url(#${id}-hearth)`} opacity="0.55" />
      <path d="M48 300 C52 236 70 210 92 210 C114 210 126 244 128 300 Z" fill="#1a1410" />
      <ellipse cx="90" cy="196" rx="16" ry="18" fill="#241c16" />
      <path d="M78 210 C70 188 62 176 54 168" stroke="#5c534a" strokeWidth="5" fill="none" strokeLinecap="round" />
      <path d="M192 304 C196 240 214 214 236 214 C258 214 274 248 276 304 Z" fill="#181410" />
      <ellipse cx="236" cy="200" rx="16" ry="18" fill="#221c16" />
      <path d="M248 214 C258 190 268 176 278 166" stroke="#6a5344" strokeWidth="5" fill="none" strokeLinecap="round" />
      <path d="M100 318 C104 248 130 220 160 220 C190 220 212 252 214 318 Z" fill="#2a221c" />
      <ellipse cx="160" cy="204" rx="22" ry="24" fill="#3a3228" />
      <path d="M118 268 H202 L214 292 H106 Z" fill="#2a1810" />
      <path d="M124 268 H196 L190 258 H130 Z" fill="#5c4632" />
      <path
        d="M160 168 C148 196 138 220 148 248 C152 236 160 230 168 248 C178 220 172 196 160 168 Z"
        fill={`url(#${id}-flame)`}
      />
      <path d="M160 188 C154 204 150 220 156 236 C158 228 162 226 166 236 C170 220 166 204 160 188 Z" fill="#fffaf3" opacity="0.75" />
      <ellipse cx="160" cy="320" rx="110" ry="14" fill="#0a0806" />
    </g>
  );
}