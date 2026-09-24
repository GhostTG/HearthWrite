type ArtProps = { art: string };

/**
 * One poster per collection. Each scene owns its sky, light, and subject.
 * Nothing is shared: no common moon, flame, book, or ground.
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
    default:
      return <BingeScene id={id} />;
  }
}

function BestScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-sky`} x1="0.5" y1="0" x2="0.5" y2="1">
          <stop offset="0%" stopColor="#4a3024" />
          <stop offset="42%" stopColor="#1a120e" />
          <stop offset="100%" stopColor="#070605" />
        </linearGradient>
        <linearGradient id={`${id}-plinth`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#8a7564" />
          <stop offset="100%" stopColor="#2a2118" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <path d="M52 48 l6 1.6 -4 4.4 0.4 6 -5.4 3 -5.4-3 0.4-6 -4-4.4 z" fill="#fce6c0" />
      <path d="M64 292 H256 L278 338 H42 Z" fill="#140f0c" />
      <path d="M78 258 H242 L256 292 H64 Z" fill={`url(#${id}-plinth)`} />
      <path d="M128 96 H188 L206 78 V248 L188 266 H128 Z" fill="#241810" />
      <rect x="118" y="96" width="70" height="170" fill="#e7d3b8" />
      <rect x="118" y="96" width="10" height="170" fill="#8b3a16" />
      <path d="M148 96 H164 L158 214 L146 202 Z" fill="#c45a22" />
      <rect x="136" y="132" width="36" height="5" fill="#6a5344" />
      <rect x="136" y="146" width="24" height="4" fill="#6a5344" />
    </g>
  );
}

function PopularScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-sky`} cx="78%" cy="8%" r="75%">
          <stop offset="0%" stopColor="#3a342c" />
          <stop offset="55%" stopColor="#12100e" />
          <stop offset="100%" stopColor="#050403" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <ellipse cx="160" cy="318" rx="128" ry="18" fill="#0c0a08" />
      <path d="M48 300 C48 248 70 232 92 232 C114 232 128 252 128 300 Z" fill="#1c1814" />
      <circle cx="90" cy="214" r="18" fill="#2a241c" />
      <path d="M132 308 C132 236 162 214 196 214 C230 214 252 240 252 308 Z" fill="#3a342c" />
      <circle cx="194" cy="188" r="26" fill="#5c534a" />
      <ellipse cx="184" cy="180" rx="8" ry="5" fill="#d8c4a8" />
      <path d="M210 292 C214 214 236 186 268 186 C300 186 312 214 308 292 Z" fill="#241c16" />
      <circle cx="270" cy="162" r="22" fill="#1a1612" />
      <circle cx="194" cy="248" r="5" fill="#c45a22" />
    </g>
  );
}

function CadenceScene({ id }: { id: string }) {
  const ticks = [0, 45, 90, 135, 180, 225, 270, 315];
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-face`} cx="40%" cy="35%" r="70%">
          <stop offset="0%" stopColor="#2a261f" />
          <stop offset="100%" stopColor="#0a0908" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill="#07080c" />
      <circle cx="160" cy="188" r="112" fill="#3d3428" />
      <circle cx="160" cy="188" r="90" fill={`url(#${id}-face)`} />
      {ticks.map((deg) => (
        <rect
          key={deg}
          x="157"
          y="108"
          width={deg === 40 ? 6 : 5}
          height="18"
          rx="1"
          fill={deg === 315 ? "#e8a04a" : "#cbb89a"}
          transform={`rotate(${deg} 160 188)`}
        />
      ))}
      <rect x="156" y="118" width="8" height="74" rx="2" fill="#f4efe6" transform="rotate(318 160 188)" />
      <circle cx="160" cy="188" r="9" fill="#8b4518" />
      <circle cx="160" cy="188" r="4" fill="#fce6c0" />
    </g>
  );
}

function TrendingScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-sky`} x1="1" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#5a240e" />
          <stop offset="38%" stopColor="#1a0e0a" />
          <stop offset="100%" stopColor="#050302" />
        </linearGradient>
        <linearGradient id={`${id}-tail`} x1="1" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#fde68a" />
          <stop offset="40%" stopColor="#e07a2f" />
          <stop offset="100%" stopColor="#3a1208" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <path d="M18 70 h46 l-8 6 h-46 z" fill="rgba(252,230,192,0.28)" />
      <path d="M36 118 h62 l-8 6 h-62 z" fill="rgba(252,230,192,0.16)" />
      <path d="M8 166 h34 l-6 5 h-34 z" fill="rgba(252,230,192,0.1)" />
      <path d="M236 118 C150 150 70 210 28 292 L78 308 C112 230 176 176 248 140 Z" fill={`url(#${id}-tail)`} />
      <circle cx="248" cy="96" r="26" fill="#fde68a" />
      <circle cx="242" cy="90" r="12" fill="#fffaf3" />
    </g>
  );
}

function GemScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-shaft`} x1="0" y1="0" x2="0.2" y2="1">
          <stop offset="0%" stopColor="rgba(252,246,230,0.42)" />
          <stop offset="100%" stopColor="rgba(252,246,230,0)" />
        </linearGradient>
        <linearGradient id={`${id}-gem`} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#f4efe6" />
          <stop offset="45%" stopColor="#8a8074" />
          <stop offset="100%" stopColor="#1a1612" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill="#030302" />
      <path d="M18 0 H128 L210 360 H70 Z" fill={`url(#${id}-shaft)`} />
      <path d="M160 108 L248 156 L248 236 L160 292 L72 236 L72 156 Z" fill={`url(#${id}-gem)`} />
      <path d="M160 108 L248 156 L160 176 Z" fill="#fff6e8" />
      <path d="M248 156 L248 236 L160 292 L160 176 Z" fill="#9a3e16" />
      <path d="M160 150 L196 176 L160 236 L124 176 Z" fill="#2a241c" opacity="0.55" />
      <ellipse cx="160" cy="330" rx="90" ry="10" fill="#0c0a08" />
    </g>
  );
}

function AcclaimScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <radialGradient id={`${id}-glow`} cx="50%" cy="42%" r="42%">
          <stop offset="0%" stopColor="rgba(244,228,196,0.35)" />
          <stop offset="100%" stopColor="rgba(244,228,196,0)" />
        </radialGradient>
      </defs>
      <rect width="320" height="440" fill="#14110c" />
      <circle cx="160" cy="190" r="120" fill={`url(#${id}-glow)`} />
      <path d="M78 210 C62 160 88 118 124 108 C108 150 112 186 128 214 Z" fill="#5c4632" />
      <path d="M70 168 C88 150 112 158 124 176 C100 168 84 176 74 196 Z" fill="#cbb89a" />
      <path d="M92 132 C112 118 132 136 128 160 C112 142 96 140 82 156 Z" fill="#3a2e24" />
      <path d="M242 210 C258 160 232 118 196 108 C212 150 208 186 192 214 Z" fill="#7a5a3a" />
      <path d="M250 168 C232 150 208 158 196 176 C220 168 236 176 246 196 Z" fill="#e7d3b8" />
      <path d="M228 132 C208 118 188 136 192 160 C208 142 224 140 238 156 Z" fill="#2a2218" />
      <circle cx="160" cy="186" r="58" fill="#1c140e" />
      <circle cx="160" cy="186" r="46" fill="#b4531a" />
      <circle cx="160" cy="186" r="30" fill="#f6ead8" />
      <path d="M160 166 L172 186 L160 206 L148 186 Z" fill="#6a3a16" />
    </g>
  );
}

function BingeScene({ id }: { id: string }) {
  const slabs = [
    { x: 118, y: 96, w: 84, fill: "#2a2118", edge: "#d8c4a8" },
    { x: 102, y: 122, w: 116, fill: "#3a3028", edge: "#f4efe6" },
    { x: 86, y: 150, w: 148, fill: "#1c1612", edge: "#cbb89a" },
    { x: 70, y: 180, w: 180, fill: "#4a3c30", edge: "#efe4d4" },
    { x: 54, y: 212, w: 212, fill: "#241c16", edge: "#e7d3b8" },
    { x: 40, y: 246, w: 240, fill: "#120e0c", edge: "#fce6c0" },
  ];
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-wall`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor="#2a241c" />
          <stop offset="100%" stopColor="#0e0c0a" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-wall)`} />
      {slabs.map((slab) => (
        <g key={slab.y}>
          <rect x={slab.x} y={slab.y} width={slab.w} height="22" fill={slab.fill} />
          <rect x={slab.x + slab.w - 8} y={slab.y} width="8" height="22" fill={slab.edge} />
        </g>
      ))}
      <path d="M248 88 H262 V168 L255 160 Z" fill="#9a3412" />
    </g>
  );
}

function FreshScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-sky`} x1="0.5" y1="0" x2="0.5" y2="1">
          <stop offset="0%" stopColor="#3a342c" />
          <stop offset="28%" stopColor="#1c1814" />
          <stop offset="100%" stopColor="#0a0908" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill={`url(#${id}-sky)`} />
      <rect x="214" y="28" width="78" height="86" fill="#efe4d4" />
      <rect x="222" y="36" width="62" height="70" fill="#1a140e" />
      <rect x="250" y="36" width="6" height="70" fill="#efe4d4" />
      <rect x="222" y="68" width="62" height="6" fill="#efe4d4" />
      <path d="M48 250 H250 L270 300 H28 Z" fill="rgba(252,240,220,0.16)" />
      <path d="M78 196 H230 L246 248 H62 Z" fill="#2a2118" />
      <path d="M78 196 H230 L222 188 H86 Z" fill="#4a3c30" />
      <path d="M196 188 L214 196 L200 168 Z" fill="#c45a22" />
      <path d="M214 250 C250 210 268 150 236 108 C228 132 214 150 206 168 C224 176 230 210 214 250 Z" fill="#1c140e" />
      <path d="M206 168 L198 186 L214 176 Z" fill="#f6ead8" />
    </g>
  );
}

function LetterScene({ id }: { id: string }) {
  return (
    <g>
      <defs>
        <linearGradient id={`${id}-paper`} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#fffaf3" />
          <stop offset="100%" stopColor="#e4d2bc" />
        </linearGradient>
      </defs>
      <rect width="320" height="440" fill="#080604" />
      <rect x="0" y="0" width="22" height="440" fill="rgba(255,244,224,0.22)" />
      <path d="M118 150 H250 L268 292 H100 Z" fill="#1a120e" />
      <rect x="92" y="128" width="140" height="168" fill={`url(#${id}-paper)`} />
      <path d="M92 128 H232 L162 196 Z" fill="#d7c2a6" />
      <rect x="142" y="176" width="40" height="40" fill="#6a240e" />
      <rect x="150" y="184" width="24" height="24" fill="#e07a2f" />
      <rect x="158" y="192" width="8" height="8" fill="#fde68a" />
    </g>
  );
}
