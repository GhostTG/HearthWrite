import { useId } from "react";
import type { GenreBucket } from "../types/genre";

type ArtProps = { bucket: GenreBucket };

/**
 * Genre posters v2: layered mini-scenes (back / mid / fore) in one 640x480 space.
 * Key light from the upper right in every scene; lit edges face right.
 * Hero cluster sits x 38–100%; the left third stays darker and quieter for copy.
 * Glow, haze and texture are gradients + one tiny speck pattern (no raster, no
 * filters), so tiles stay cheap to paint at Pulse size and crisp when large.
 */
export function GenreStageArt({ bucket }: ArtProps) {
  // Per-instance suffix so gradient/pattern ids never collide when the same genre
  // renders twice on one page. useId output is stripped to id-safe characters.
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

/** Deterministic speck field: "M x y h0" segments drawn with round caps. */
function specks(seed: number, n: number, x0: number, y0: number, w: number, h: number) {
  let s = seed;
  const r = () => ((s = (s * 16807) % 2147483647) / 2147483647);
  let d = "";
  for (let i = 0; i < n; i++) d += `M${Math.round(x0 + r() * w)} ${Math.round(y0 + r() * h)}h0`;
  return d;
}

/** Shared finishing layers: grain pattern, copy-side shade, edge vignette. */
function Finish({ p, ink = "#070404", lift = 1, grain = true }: { p: string; ink?: string; lift?: number; grain?: boolean }) {
  return (
    <>
      <defs>
        <pattern id={`${p}-gr`} width="48" height="48" patternUnits="userSpaceOnUse">
          <path d={specks(7, 16, 0, 0, 48, 48)} stroke="#fcfaf7" strokeWidth="1" strokeLinecap="round" opacity="0.05" />
          <path d={specks(19, 14, 0, 0, 48, 48)} stroke={ink} strokeWidth="1.1" strokeLinecap="round" opacity="0.07" />
        </pattern>
        <linearGradient id={`${p}-cs`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor={ink} stopOpacity={Math.round(62 * lift) / 100} />
          <stop offset="0.42" stopColor={ink} stopOpacity={Math.round(12 * lift) / 100} />
          <stop offset="0.6" stopColor={ink} stopOpacity="0" />
        </linearGradient>
        <radialGradient id={`${p}-vg`} cx="0.62" cy="0.4" r="0.78">
          <stop offset="0.55" stopColor={ink} stopOpacity="0" />
          <stop offset="1" stopColor={ink} stopOpacity={Math.round(70 * lift) / 100} />
        </radialGradient>
      </defs>
      {grain ? <rect width="640" height="480" fill={`url(#${p}-gr)`} /> : null}
      <rect width="640" height="480" fill={`url(#${p}-cs)`} />
      <rect width="640" height="480" fill={`url(#${p}-vg)`} />
    </>
  );
}

/** Soft radial glow stop pair (centre colour fading to nothing). */
function Glow({ id, c, o = 1, cx = "50%", cy = "50%" }: { id: string; c: string; o?: number; cx?: string; cy?: string }) {
  /* Slice 2: Pulse tiles read flatter — halve glow strength. */
  const soft = Math.round(o * 48) / 100;
  return (
    <radialGradient id={id} cx={cx} cy={cy} r="50%">
      <stop offset="0" stopColor={c} stopOpacity={soft} />
      <stop offset="0.35" stopColor={c} stopOpacity={Math.round(soft * 28) / 100} />
      <stop offset="1" stopColor={c} stopOpacity="0" />
    </radialGradient>
  );
}

function FantasyArt({ p }: { p: string }) {
  // Back: stars, moon halo, far range. Mid: keep on the hill in mist. Fore: ledge + mage.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-sky`} x1="0.3" y1="0" x2="0.5" y2="1">
          <stop offset="0" stopColor="#243028" />
          <stop offset="0.7" stopColor="#12180f" />
          <stop offset="1" stopColor="#080806" />
        </linearGradient>
        <Glow id={`${p}-moon`} c="#fcfaf7" o={0.42} />
        <Glow id={`${p}-win`} c="#fce6c0" o={0.5} />
        <Glow id={`${p}-orb`} c="#fce6c0" o={0.85} />
        <linearGradient id={`${p}-st`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#16120e" />
          <stop offset="0.62" stopColor="#3a342c" />
          <stop offset="1" stopColor="#7a7268" />
        </linearGradient>
        <linearGradient id={`${p}-rf`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#0c100e" />
          <stop offset="0.55" stopColor="#243028" />
          <stop offset="1" stopColor="#6a8a70" />
        </linearGradient>
        <linearGradient id={`${p}-mist`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#6a8a70" stopOpacity="0" />
          <stop offset="0.5" stopColor="#6a8a70" stopOpacity="0.26" />
          <stop offset="1" stopColor="#6a8a70" stopOpacity="0" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-sky)`} />
      <path d={specks(3, 46, 150, 6, 490, 200)} stroke="#fcfaf7" strokeWidth="1.6" strokeLinecap="round" opacity="0.5" />
      <path d={specks(11, 10, 260, 10, 380, 120)} stroke="#fcfaf7" strokeWidth="2.6" strokeLinecap="round" opacity="0.7" />
      <circle cx="560" cy="64" r="120" fill={`url(#${p}-moon)`} />
      <path d="M557.3 34.1 A30 30 0 1 0 587.4 76.3 A26 26 0 0 1 557.3 34.1 Z" fill="#fcfaf7" />
      <path d="M0 268 L70 238 L120 252 L190 206 L250 240 L300 222 L350 246 L640 196 V480 H0 Z" fill="#1a221c" opacity="0.7" />
      <path d="M0 300 L280 262 L420 254 L640 236 V480 H0 Z" fill="#1a221c" />

      <g transform="translate(-112 -72) scale(1.24)">
        <circle cx="470" cy="190" r="150" fill={`url(#${p}-win)`} opacity="0.5" />
        <path d="M380 196 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 V300 H380 Z" fill={`url(#${p}-st)`} />
        <path d="M380 196 H560 L572 190 H392 Z" fill="#3a342c" />
        <path d="M356 236 V218 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 v8 h10 v-8 h10 V300 H356 Z" fill={`url(#${p}-st)`} />
        <rect x="336" y="152" width="44" height="148" fill={`url(#${p}-st)`} />
        <path d="M330 154 L358 84 L386 154 Z" fill={`url(#${p}-rf)`} />
        <rect x="436" y="104" width="68" height="196" fill={`url(#${p}-st)`} />
        <path d="M428 108 L470 22 L512 108 Z" fill={`url(#${p}-rf)`} />
        <path d="M470 22 V6" stroke="#3a342c" strokeWidth="2" />
        <path d="M470 7 L496 13 L470 19 Z" fill="#c45a22" />
        <rect x="556" y="166" width="38" height="134" fill={`url(#${p}-st)`} />
        <path d="M550 168 L575 110 L600 168 Z" fill={`url(#${p}-rf)`} />
        <g fill="#fce6c0">
          <path d="M352 182 h10 v-10 a5 5 0 0 0 -10 0 Z M352 222 h10 v-10 a5 5 0 0 0 -10 0 Z" />
          <path d="M464 142 h12 v-12 a6 6 0 0 0 -12 0 Z M464 186 h12 v-12 a6 6 0 0 0 -12 0 Z M446 230 h8 v-8 a4 4 0 0 0 -8 0 Z" />
          <path d="M570 200 h10 v-10 a5 5 0 0 0 -10 0 Z M520 258 h8 v-8 a4 4 0 0 0 -8 0 Z M392 262 h8 v-8 a4 4 0 0 0 -8 0 Z M404 220 h8 v-8 a4 4 0 0 0 -8 0 Z M526 222 h8 v-8 a4 4 0 0 0 -8 0 Z M540 222 h8 v-8 a4 4 0 0 0 -8 0 Z" />
        </g>
        <path d="M408 300 V272 a14 14 0 0 1 28 0 V300 Z" fill="#080604" />
        <path d="M376 152 V300 M500 104 V300 M590 166 V300" stroke="#fcfaf7" strokeWidth="1.6" opacity="0.28" />
      </g>
      <rect x="0" y="248" width="640" height="90" fill={`url(#${p}-mist)`} />
      <path d="M0 360 L260 312 L420 304 L640 286 V480 H0 Z" fill="#12180f" />

      <circle cx="372" cy="292" r="80" fill={`url(#${p}-orb)`} opacity="0.55" />
      <path d="M150 480 C200 420 250 398 300 396 L420 392 C470 394 540 410 640 404 V480 Z" fill="#080806" />
      <path d="M300 396 L420 392 C470 394 540 410 640 404" fill="none" stroke="#6a8a70" strokeWidth="1.4" opacity="0.4" />
      <path d="M232 410 l4 -12 l3 12 M248 404 l-3 -14 l6 13 M520 408 l3 -10 l2 10 M540 410 l-2 -12 l5 12" stroke="#1a221c" strokeWidth="2" fill="none" />
      <g>
        <path d="M344 396 L352 334 Q356 312 366 312 Q376 312 380 334 L392 396 Z" fill="#0c0a08" />
        <path d="M366 312 Q376 312 380 334 L392 396 H382 L374 334 Q372 318 366 312 Z" fill="#2a241c" />
        <path d="M352 340 L338 364 L346 368 L358 346 Z" fill="#0c0a08" />
        <circle cx="366" cy="306" r="6.5" fill="#d8c4a8" />
        <ellipse cx="366" cy="300" rx="15" ry="3.4" fill="#0c0a08" />
        <path d="M358 300 L352 262 Q356 270 362 270 L374 300 Z" fill="#0c0a08" />
        <path d="M394 396 L380 278" stroke="#3a342c" strokeWidth="3" strokeLinecap="round" />
        <circle cx="379" cy="272" r="26" fill={`url(#${p}-orb)`} />
        <circle cx="379" cy="272" r="5" fill="#fcfaf7" />
        <path d="M374 300 L380 334 L392 396 M369 312 L376 334" fill="none" stroke="#fce6c0" strokeWidth="1.2" opacity="0.6" />
      </g>
      <ellipse cx="372" cy="398" rx="40" ry="5" fill="#fce6c0" opacity="0.14" />
      <Finish p={p} ink="#080806" />
    </svg>
  );
}

function SciFiArt({ p }: { p: string }) {
  // Back: stars + nebula. Mid: ringed planet (ring passes behind then in front). Fore: moon ridge + dome.
  const ring = "rotate(-14 470 232)";
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-sky`} x1="0.1" y1="0" x2="0.9" y2="1">
          <stop offset="0" stopColor="#1a2834" />
          <stop offset="1" stopColor="#06080c" />
        </linearGradient>
        <Glow id={`${p}-neb`} c="#5b7fa5" o={0.34} />
        <Glow id={`${p}-atm`} c="#8aabc4" o={0.5} />
        <radialGradient id={`${p}-pl`} cx="0.7" cy="0.26" r="0.82">
          <stop offset="0" stopColor="#f4f7fa" />
          <stop offset="0.2" stopColor="#8aabc4" />
          <stop offset="0.55" stopColor="#3a5870" />
          <stop offset="0.85" stopColor="#0c141c" />
          <stop offset="1" stopColor="#06080c" />
        </radialGradient>
        <radialGradient id={`${p}-mn`} cx="0.75" cy="0.3" r="0.8">
          <stop offset="0" stopColor="#d8e4ee" />
          <stop offset="0.6" stopColor="#3a5870" />
          <stop offset="1" stopColor="#0c141c" />
        </radialGradient>
        <linearGradient id={`${p}-eng`} x1="1" y1="0" x2="0" y2="0">
          <stop offset="0" stopColor="#d8e4ee" stopOpacity="0.9" />
          <stop offset="1" stopColor="#5b7fa5" stopOpacity="0" />
        </linearGradient>
        <linearGradient id={`${p}-term`} x1="0" y1="0.3" x2="1" y2="0.1">
          <stop offset="0.05" stopColor="#06080c" stopOpacity="0.75" />
          <stop offset="0.45" stopColor="#06080c" stopOpacity="0.15" />
          <stop offset="0.7" stopColor="#06080c" stopOpacity="0" />
        </linearGradient>
        <clipPath id={`${p}-body`}>
          <circle cx="470" cy="232" r="158" />
        </clipPath>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-sky)`} />
      <ellipse cx="250" cy="150" rx="260" ry="130" fill={`url(#${p}-neb)`} />
      <ellipse cx="560" cy="420" rx="200" ry="90" fill={`url(#${p}-neb)`} opacity="0.6" />
      <path d={specks(5, 70, 0, 0, 640, 400)} stroke="#d8e4ee" strokeWidth="1.3" strokeLinecap="round" opacity="0.55" />
      <path d={specks(23, 12, 120, 10, 520, 300)} stroke="#f4f7fa" strokeWidth="2.6" strokeLinecap="round" opacity="0.8" />

      <circle cx="470" cy="232" r="196" fill={`url(#${p}-atm)`} />
      <g transform={ring} fill="none">
        <path d="M190 232 A280 66 0 0 1 750 232" stroke="#5b7fa5" strokeWidth="18" opacity="0.3" />
        <path d="M206 232 A264 60 0 0 1 734 232" stroke="#d8e4ee" strokeWidth="3" opacity="0.32" />
      </g>
      <circle cx="470" cy="232" r="158" fill={`url(#${p}-pl)`} />
      <g clipPath={`url(#${p}-body)`} fill="none" strokeLinecap="round">
        <path d="M300 170 C400 140 540 140 660 176" stroke="#fcfaf7" strokeWidth="16" opacity="0.16" />
        <path d="M300 214 C410 196 540 196 660 222" stroke="#0c141c" strokeWidth="10" opacity="0.3" />
        <path d="M300 262 C420 290 540 292 660 256" stroke="#8aabc4" strokeWidth="12" opacity="0.18" />
        <path d="M300 300 C420 330 540 330 660 296" stroke="#0c141c" strokeWidth="20" opacity="0.3" />
        <g transform={ring}>
          <path d="M190 252 A280 66 0 0 0 750 252" stroke="#06080c" strokeWidth="14" opacity="0.5" />
        </g>
        <rect x="300" y="60" width="340" height="360" fill={`url(#${p}-term)`} />
      </g>
      <circle cx="470" cy="232" r="157" fill="none" stroke="#8aabc4" strokeWidth="2" opacity="0.5" strokeDasharray="420 600" strokeDashoffset="-60" />
      <g transform={ring} fill="none">
        <path d="M190 232 A280 66 0 0 0 750 232" stroke="#5b7fa5" strokeWidth="18" opacity="0.5" />
        <path d="M206 232 A264 60 0 0 0 734 232" stroke="#d8e4ee" strokeWidth="3" opacity="0.6" />
        <path d="M176 232 A294 72 0 0 0 764 232" stroke="#8aabc4" strokeWidth="2" opacity="0.4" />
      </g>

      <circle cx="196" cy="108" r="17" fill={`url(#${p}-mn)`} />
      <g transform="translate(292 66) rotate(-6) scale(1.5)">
        <path d="M-120 0 L-12 -3 L-12 3 Z" fill={`url(#${p}-eng)`} />
        <path d="M-14 -5 H18 L28 0 L18 5 H-14 Z" fill="#8aa4bc" />
        <path d="M-6 -5 L4 -14 H12 L8 -5 Z M-6 5 L4 14 H12 L8 5 Z" fill="#3a5870" />
        <path d="M-14 -5 H18 L28 0" fill="none" stroke="#f4f7fa" strokeWidth="1.2" />
        <circle cx="-14" cy="0" r="3.5" fill="#f4f7fa" />
      </g>

      <path d="M0 430 C120 404 260 396 380 404 C470 410 560 400 640 388 V480 H0 Z" fill="#06080c" />
      <path d="M200 400 C280 396 340 398 380 404 C470 410 560 400 640 388" fill="none" stroke="#8aabc4" strokeWidth="1.4" opacity="0.5" />
      <path d="M520 400 a26 22 0 0 1 52 0 Z" fill="#0c141c" />
      <path d="M548 378 a26 22 0 0 1 24 22 h-6 a22 20 0 0 0 -18 -18 Z" fill="#8aabc4" opacity="0.5" />
      <path d="M546 378 V362 M546 362 l8 -6" stroke="#3a5870" strokeWidth="2" />
      <rect x="538" y="390" width="10" height="5" fill="#fce6c0" />
      <Finish p={p} ink="#06080c" />
    </svg>
  );
}

function RomanceArt({ p }: { p: string }) {
  // Back: bokeh + string lights. Mid: chairs, clothed table. Fore: glasses, roses, candle glow.
  const glass = (x: number, y: number, k: number) => <use href={`#${p}-gl`} transform={`translate(${x} ${y}) scale(${k})`} />;
  const rose = (x: number, y: number, k: number) => <use href={`#${p}-ro`} transform={`translate(${x} ${y}) scale(${k})`} />;
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-sky`} x1="0.3" y1="0" x2="0.6" y2="1">
          <stop offset="0" stopColor="#4a1c24" />
          <stop offset="1" stopColor="#0c0606" />
        </linearGradient>
        <Glow id={`${p}-key`} c="#c45a22" o={0.4} />
        <Glow id={`${p}-fl`} c="#fce6c0" o={0.9} />
        <linearGradient id={`${p}-cl`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#6a4830" />
          <stop offset="0.6" stopColor="#d8b890" />
          <stop offset="0.85" stopColor="#f5e6d0" />
          <stop offset="1" stopColor="#c4a078" />
        </linearGradient>
        <linearGradient id={`${p}-fold`} x1="0" y1="0" x2="0.07" y2="0" spreadMethod="reflect">
          <stop offset="0" stopColor="#1c100c" stopOpacity="0.4" />
          <stop offset="1" stopColor="#1c100c" stopOpacity="0" />
        </linearGradient>
        <linearGradient id={`${p}-wine`} x1="0.3" y1="0" x2="0.7" y2="1">
          <stop offset="0" stopColor="#d48a96" />
          <stop offset="1" stopColor="#6a1828" />
        </linearGradient>
        <linearGradient id={`${p}-vase`} x1="1" y1="0" x2="0" y2="0.2">
          <stop offset="0" stopColor="#c4a078" />
          <stop offset="0.25" stopColor="#fcfaf7" />
          <stop offset="0.6" stopColor="#e8d2b4" />
          <stop offset="1" stopColor="#6a4830" />
        </linearGradient>
        <g id={`${p}-gl`}>
          <path d="M-11 18 H11 L9 34 C8 42 -8 42 -9 34 Z" fill={`url(#${p}-wine)`} />
          <path d="M-14 0 H14 L11 34 C10 46 -10 46 -11 34 Z" fill="#fcfaf7" fillOpacity="0.08" stroke="#f5e6d0" strokeWidth="1.8" />
          <path d="M8 4 L6 32" stroke="#fcfaf7" strokeWidth="2" strokeLinecap="round" opacity="0.7" />
          <path d="M0 44 V80" stroke="#f5e6d0" strokeWidth="2" />
          <ellipse cy="80" rx="11" ry="3" fill="#f5e6d0" opacity="0.8" />
        </g>
        <g id={`${p}-ro`}>
          <circle r="10" fill="#6a1828" />
          <circle cx="2" cy="-2" r="8.2" fill="#b83840" />
          <path d="M-5 0 a5 5 0 1 1 7 3 a3 3 0 1 1 -3 -4" fill="none" stroke="#6a1828" strokeWidth="1.3" />
          <path d="M2 -8 a8 8 0 0 1 6 6" fill="none" stroke="#d48a96" strokeWidth="1.5" strokeLinecap="round" />
        </g>
        <linearGradient id={`${p}-ch`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#1c100c" />
          <stop offset="1" stopColor="#4a2c20" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-sky)`} />
      <circle cx="540" cy="70" r="260" fill={`url(#${p}-key)`} />
      <path d="M160 30 Q300 92 420 54 T640 64" fill="none" stroke="#1c100c" strokeWidth="1.4" />
      <path d="M200 50h0M250 68h0M300 76h0M350 72h0M400 60h0M460 52h0M520 60h0M580 68h0" stroke="#fce6c0" strokeWidth="5" strokeLinecap="round" />
      <rect y="380" width="640" height="100" fill="#0c0606" opacity="0.7" />
      <rect width="640" height="480" fill={`url(#${p}-gr)`} />

      <g fill={`url(#${p}-ch)`}>
        <path d="M238 400 H250 L256 236 H242 Z M284 400 H296 L292 236 H280 Z" />
        <path d="M232 132 Q268 116 304 132 V236 H232 Z" />
        <path d="M584 400 H596 L600 228 H588 Z M622 400 H634 L630 228 H620 Z" />
        <path d="M576 120 Q612 104 648 120 V230 H576 Z" />
      </g>
      <path d="M250 140 V226 M268 136 V226 M286 140 V226 M594 128 V220 M612 124 V220 M630 128 V220" stroke="#0c0606" strokeWidth="4" />
      <path d="M302 132 V236 M646 120 V230" stroke="#c45a22" strokeWidth="1.4" opacity="0.5" />

      <ellipse cx="430" cy="388" rx="230" ry="16" fill="#0c0606" opacity="0.8" />
      <path id={`${p}-tc`} d="M224 232 C226 290 220 340 228 372 q23 13 45 0 23 13 45 0 23 13 45 0 23 13 45 0 23 13 45 0 23 13 45 0 23 13 45 0 23 13 45 0 23 13 45 0 C640 340 634 290 636 232 Z" fill={`url(#${p}-cl)`} />
      <use href={`#${p}-tc`} fill={`url(#${p}-fold)`} />
      <ellipse cx="430" cy="232" rx="206" ry="22" fill="#e8d2b4" />
      <ellipse cx="436" cy="230" rx="196" ry="18" fill="#f5e6d0" opacity="0.6" />
      <ellipse cx="510" cy="232" rx="90" ry="12" fill={`url(#${p}-fl)`} opacity="0.5" />

      {glass(320, 128, 1.32)}
      {glass(552, 124, 1.28)}
      

      <ellipse cx="428" cy="234" rx="24" ry="4" fill="#6a4830" opacity="0.35" />
      <path d="M402 230 C392 208 400 178 418 158 L418 122 H442 L442 158 C460 178 468 208 458 230 Z" fill={`url(#${p}-vase)`} />
      <ellipse cx="430" cy="120" rx="16" ry="5" fill="#c4a078" />
      <path d="M446 166 C456 180 460 200 454 222" fill="none" stroke="#fcfaf7" strokeWidth="2.4" strokeLinecap="round" opacity="0.7" />
      <g fill="none" stroke="#3d5c48" strokeLinecap="round" strokeWidth="3">
        <path d="M430 120 C426 100 418 86 408 74" />
        <path d="M430 120 C432 98 434 80 432 62" />
        <path d="M430 120 C438 100 448 88 458 80" />
      </g>
      <path d="M414 96 q-22 -6 -26 -20 q20 0 26 20 Z M440 100 q24 -2 32 -16 q-22 -2 -32 16 Z" fill="#4f7658" />
      <path d="M414 96 q-14 -8 -26 -20 M440 100 q16 -6 32 -16" stroke="#3d5c48" strokeWidth="1" fill="none" />
      {rose(406, 70, 1.3)}
      {rose(458, 76, 1.2)}
      {rose(432, 52, 1.5)}
      <path d="M372 238 q8 -8 16 -2 q-6 8 -16 2 Z" fill="#b83840" />

      <rect x="500" y="196" width="16" height="36" rx="2" fill="#f5e6d0" />
      <rect x="512" y="196" width="4" height="36" fill="#c4a078" opacity="0.7" />
      <circle cx="508" cy="182" r="52" fill={`url(#${p}-fl)`} />
      <path d="M508 168 C514 178 514 188 508 192 C502 188 502 178 508 168 Z" fill="#fce6c0" />
      <path d="M508 178 C510 184 510 188 508 190 C506 188 506 184 508 178 Z" fill="#c45a22" />
      <Finish p={p} ink="#0c0606" grain={false} />
    </svg>
  );
}

function MysteryArt({ p }: { p: string }) {
  // Back: panelled hall. Mid: door ajar, light spilling out. Fore: a stranger's long shadow in the spill.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-wall`} x1="0" y1="0" x2="1" y2="0.3">
          <stop offset="0" stopColor="#0a0a0e" />
          <stop offset="0.55" stopColor="#2a2a32" />
          <stop offset="1" stopColor="#4a4a54" />
        </linearGradient>
        <linearGradient id={`${p}-door`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#16161c" />
          <stop offset="0.8" stopColor="#4a4a54" />
          <stop offset="1" stopColor="#2a2a32" />
        </linearGradient>
        <linearGradient id={`${p}-spill`} x1="0.7" y1="0" x2="0.3" y2="1">
          <stop offset="0" stopColor="#fce6c0" stopOpacity="0.85" />
          <stop offset="1" stopColor="#fce6c0" stopOpacity="0" />
        </linearGradient>
        <linearGradient id={`${p}-beam`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#fce6c0" stopOpacity="0.5" />
          <stop offset="1" stopColor="#fce6c0" stopOpacity="0" />
        </linearGradient>
        <Glow id={`${p}-sc`} c="#fce6c0" o={0.75} />
        <Glow id={`${p}-gap`} c="#fce6c0" o={0.7} />
        <Glow id={`${p}-hz`} c="#6b5f8a" o={0.55} />
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-wall)`} />
      <circle cx="420" cy="180" r="300" fill={`url(#${p}-hz)`} />
      <g fill="none" stroke="#2a2a32" strokeWidth="2">
        <rect x="60" y="250" width="110" height="120" /><rect x="196" y="250" width="110" height="120" />
        <rect x="560" y="250" width="70" height="120" />
        <path d="M0 230 H640" stroke="#4a4a54" strokeWidth="3" opacity="0.6" />
      </g>
      <path d="M0 232 H640" stroke="#07070a" strokeWidth="2" />
      <rect y="396" width="640" height="84" fill="#0c0c10" />
      <path d="M0 396 H640" stroke="#4a4a54" strokeWidth="2" opacity="0.5" />
      <path d="M120 480 L240 396 M300 480 L340 396 M520 480 L490 396 M660 480 L580 396" stroke="#16161c" strokeWidth="2" />

      <circle cx="530" cy="230" r="230" fill={`url(#${p}-gap)`} />
      <path d="M364 46 H556 V398 H364 Z" fill="#16161c" />
      <path d="M372 54 H548 V398 H372 Z" fill="#08080c" />
      <path d="M508 54 H548 V398 H508 Z" fill="#fce6c0" />
      <path d="M508 54 H548 V398 H508 Z" fill="#c4a078" opacity="0.35" />
      <path d="M514 120 V398 M530 200 V398" stroke="#fcfaf7" strokeWidth="1.5" opacity="0.5" />
      <path d="M372 54 L508 70 V388 L372 398 Z" fill={`url(#${p}-door)`} />
      <g fill="none" stroke="rgb(122,132,142)" strokeWidth="1.6" opacity="0.4">
        <path d="M392 82 L486 92 V196 L392 192 Z" />
        <path d="M392 216 L486 218 V362 L392 370 Z" />
      </g>
      <path d="M486 92 V196 M486 218 V362" stroke="#fce6c0" strokeWidth="1.2" opacity="0.5" />
      <path d="M508 70 V388" stroke="#fce6c0" strokeWidth="2" opacity="0.8" />
      <circle cx="494" cy="232" r="5.5" fill="#c4a078" />
      <circle cx="495.5" cy="230.5" r="2" fill="#fce6c0" />
      <path d="M494 242 v7" stroke="#07070a" strokeWidth="2.4" strokeLinecap="round" />
      <path d="M364 46 H556" stroke="#4a4a54" strokeWidth="2" />
      <path d="M556 46 V398" stroke="#c4a078" strokeWidth="1.4" opacity="0.5" />

      <path d="M548 54 L640 20 V398 L548 398 Z" fill={`url(#${p}-beam)`} />
      <path d="M508 398 H548 L640 430 V480 H380 Z" fill={`url(#${p}-spill)`} />
      <path d="M520 400 H532 L516 434 L524 446 L510 462 L500 472 H462 L476 456 L474 444 L500 414 Z" fill="#07070a" opacity="0.8" />
      <ellipse cx="478" cy="470" rx="13" ry="8" fill="#07070a" opacity="0.8" />
      <path d={specks(31, 24, 540, 90, 100, 290)} stroke="#fce6c0" strokeWidth="1.6" strokeLinecap="round" opacity="0.5" />

      <circle cx="318" cy="168" r="110" fill={`url(#${p}-sc)`} />
      <path d="M314 196 h8 v14 h-8 Z" fill="#2a2a32" />
      <path d="M306 176 Q318 150 330 176 L326 196 H310 Z" fill="#1c1c24" />
      <path d="M311 186 Q318 164 325 186 Z" fill="#fce6c0" />
      <path d="M326 178 L326 196" stroke="#c4a078" strokeWidth="1.2" opacity="0.6" />
      <Finish p={p} ink="#07070a" lift={0.6} />
    </svg>
  );
}

function ThrillerArt({ p }: { p: string }) {
  // VP 336,190. Back: lit door. Mid: ceiling lights recede, figure backlit. Fore: long shadow, skewed clock.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-l`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#10060a" />
          <stop offset="1" stopColor="#4a1c24" />
        </linearGradient>
        <linearGradient id={`${p}-r`} x1="1" y1="0" x2="0" y2="0">
          <stop offset="0" stopColor="#14080c" />
          <stop offset="1" stopColor="#3a141c" />
        </linearGradient>
        <linearGradient id={`${p}-fl`} x1="0" y1="1" x2="0" y2="0">
          <stop offset="0" stopColor="#0c0508" />
          <stop offset="1" stopColor="#3a141c" />
        </linearGradient>
        <linearGradient id={`${p}-steel`} x1="0.15" y1="0" x2="0.9" y2="1">
          <stop offset="0" stopColor="#d0d6dc" />
          <stop offset="1" stopColor="#1c2226" />
        </linearGradient>
        <Glow id={`${p}-dr`} c="#fce6c0" o={0.6} />
        <linearGradient id={`${p}-sh`} x1="1" y1="0" x2="0.3" y2="1">
          <stop offset="0" stopColor="#fce6c0" stopOpacity="0.3" />
          <stop offset="1" stopColor="#fce6c0" stopOpacity="0.02" />
        </linearGradient>
        <Glow id={`${p}-red`} c="#8a3d45" o={0.5} />
        <linearGradient id={`${p}-spill`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#fce6c0" stopOpacity="0.4" />
          <stop offset="1" stopColor="#fce6c0" stopOpacity="0" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill="#0a0406" />
      <path d="M0 0 L292 132 L292 248 L0 480 Z" fill={`url(#${p}-l)`} />
      <path d="M640 0 L380 132 L380 248 L640 480 Z" fill={`url(#${p}-r)`} />
      <path d="M0 0 H640 L380 132 H292 Z" fill="#12080a" />
      <path d="M0 480 H640 L380 248 H292 Z" fill={`url(#${p}-fl)`} />
      <g fill="none" stroke="#fce6c0" strokeWidth="1.2" opacity="0.12">
        <path d="M292 248 L80 480 M314 248 L208 480 M336 248 L336 480 M358 248 L464 480 M380 248 L592 480" />
        <path d="M262 272 H410 M222 304 H450 M164 350 H508 M84 414 H588" />
      </g>
      <g fill="#fce6c0">
        <path d="M318 140 H354 L352 143 H320 Z" opacity="0.7" />
        <path d="M304 116 H368 L364 122 H308 Z" opacity="0.6" />
        <path d="M280 70 H392 L384 82 H288 Z" opacity="0.5" />
      </g>
      <g fill="#080304" opacity="0.8">
        <path d="M60 60 L140 98 V330 L60 400 Z" />
        <path d="M560 70 L500 100 V312 L560 362 Z" />
      </g>
      <path d="M140 98 V330 M500 100 V312" stroke="#8a3d45" strokeWidth="1.4" opacity="0.6" />
      <circle cx="96" cy="220" r="70" fill={`url(#${p}-red)`} />
      <rect x="86" y="196" width="18" height="10" fill="#8a3d45" />

      <circle cx="336" cy="190" r="130" fill={`url(#${p}-dr)`} />
      <rect x="292" y="132" width="88" height="116" fill="#080304" />
      <path d="M340 136 H376 V246 H340 Z" fill="#fce6c0" />
      <path d="M296 136 L340 136 V246 L296 246 Z" fill="#161012" />
      <path d="M340 136 V246" stroke="#fcfaf7" strokeWidth="2" />
      <path d="M340 246 H376 L460 360 H300 Z" fill={`url(#${p}-spill)`} />

      <g fill="#0c0608">
        <circle cx="352" cy="262" r="9" />
        <path d="M338 274 H366 L370 330 H334 Z" />
        <path d="M338 330 L336 378 H346 L350 330 M356 330 L358 378 H368 L366 330" />
        <path d="M338 280 L330 324 L337 326 L344 286 M366 280 L374 324 L367 326 L360 286" />
      </g>
      <path d="M359 254 a9 9 0 0 1 0 16 M364 274 L370 330" fill="none" stroke="#fce6c0" strokeWidth="1.4" opacity="0.7" />
      <path d="M336 378 H368 L300 480 H210 Z" fill="#080304" opacity="0.7" />

      <path d="M604 14 L640 -4 V70 L604 84 Z" fill="#fce6c0" opacity="0.85" />
      <path d="M622 5 V77 M604 49 L640 33" stroke="#14080c" strokeWidth="3" />
      <path d="M604 14 L640 -4 L640 70 L420 480 L250 480 L604 84 Z" fill={`url(#${p}-sh)`} />
      <circle cx="532" cy="112" r="70" fill={`url(#${p}-red)`} opacity="0.6" />
      <polygon points="490,92 572,40 572,142 490,160" fill="#161012" stroke={`url(#${p}-steel)`} strokeWidth="4" strokeLinejoin="round" />
      <g transform="translate(531 107) skewY(-24)" stroke="#d0d6dc" strokeWidth="2" opacity="0.6">
        <path d="M0 -40 v7 M0 40 v-7 M-34 0 h6 M34 0 h-6" />
      </g>
      <path d="M531 108 L531 76" stroke="#fcfaf7" strokeWidth="3" strokeLinecap="round" />
      <path d="M531 108 L556 112" stroke="#c45a22" strokeWidth="2.6" strokeLinecap="round" />
      <circle cx="531" cy="108" r="3" fill="#fcfaf7" />
      <path d="M572 40 V142" stroke="#fcfaf7" strokeWidth="1.4" opacity="0.5" />
      <Finish p={p} ink="#0a0406" />
    </svg>
  );
}

function HorrorArt({ p }: { p: string }) {
  // Back: moon + dead tree outside. Mid: cracked window, torn curtain. Fore: moonlit pane cast on the floor.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-bg`} x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0" stopColor="#3a2020" />
          <stop offset="1" stopColor="#0a0404" />
        </linearGradient>
        <linearGradient id={`${p}-out`} x1="0.9" y1="0" x2="0.2" y2="1">
          <stop offset="0" stopColor="#7a3d3d" />
          <stop offset="0.5" stopColor="#3a2020" />
          <stop offset="1" stopColor="#1a1010" />
        </linearGradient>
        <Glow id={`${p}-moon`} c="#e8e4dc" o={0.8} />
        <Glow id={`${p}-room`} c="#e8e4dc" o={0.16} />
        <linearGradient id={`${p}-fog`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#c8b8b0" stopOpacity="0" />
          <stop offset="1" stopColor="#c8b8b0" stopOpacity="0.22" />
        </linearGradient>
        <linearGradient id={`${p}-cast`} x1="1" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#e8e4dc" stopOpacity="0.5" />
          <stop offset="1" stopColor="#e8e4dc" stopOpacity="0" />
        </linearGradient>
        <linearGradient id={`${p}-cur`} x1="0" y1="0" x2="0.1" y2="0" spreadMethod="reflect">
          <stop offset="0" stopColor="#7a3d3d" />
          <stop offset="1" stopColor="#2a1c1c" />
        </linearGradient>
        <clipPath id={`${p}-gl`}>
          <rect x="300" y="40" width="300" height="320" />
        </clipPath>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-bg)`} />
      <circle cx="450" cy="200" r="340" fill={`url(#${p}-room)`} />
      <path d="M0 380 H640 V480 H0 Z" fill="#0a0404" />
      <path d="M0 380 H640" stroke="#3a2a28" strokeWidth="2" />

      <rect x="276" y="18" width="348" height="364" fill="#1a1010" />
      <path d="M276 382 H624 L640 398 H262 Z" fill="#2a1c1c" />
      <g clipPath={`url(#${p}-gl)`}>
        <rect x="300" y="40" width="300" height="320" fill={`url(#${p}-out)`} />
        <circle cx="524" cy="104" r="200" fill={`url(#${p}-moon)`} />
        <path d="M521.5 60.1 A44 44 0 1 0 561 127.8 A40 40 0 0 1 521.5 60.1 Z" fill="#e8e4dc" />
        <path d="M300 300 C360 290 420 300 600 280 V360 H300 Z" fill="#0a0404" />
        <g fill="none" stroke="#0c0707" strokeLinecap="round">
          <path d="M610 360 C590 280 600 220 560 160 C540 130 520 110 500 70" strokeWidth="10" />
          <path d="M574 190 C600 170 620 150 630 120 M556 156 C530 150 500 160 470 150 M520 112 C500 96 470 96 450 80 M530 128 C540 100 560 80 560 50" strokeWidth="5" />
          <path d="M470 150 C450 140 440 128 420 130 M450 80 C440 66 430 60 410 62 M560 50 L572 36 M470 150 L460 170 M500 70 L486 52" strokeWidth="2.4" />
        </g>
        <rect x="300" y="240" width="300" height="120" fill={`url(#${p}-fog)`} />
      </g>
      <path d="M450 40 V360 M300 196 H600" stroke="#d8c8b8" strokeWidth="9" />
      <path d="M454 40 V360 M300 200 H600" stroke="#3a2a28" strokeWidth="3" />
      <rect x="292" y="32" width="316" height="336" fill="none" stroke="#2a1c1c" strokeWidth="16" />
      <path d="M300 40 V360 M300 40 H600" stroke="#0a0404" strokeWidth="4" />
      <path d="M600 40 V360" stroke="#d8c8b8" strokeWidth="1.6" opacity="0.4" />

      <g fill="none" stroke="#c8b8b0" strokeLinecap="round" strokeLinejoin="round">
        <path d="M372 104 L388 140 L380 168 L410 196 M388 140 L420 130 L446 150 M380 168 L340 176" strokeWidth="1.8" />
        <path d="M410 196 L396 240 L428 290 M396 240 L350 250 M428 290 L446 300 M372 104 L360 80 M420 130 L436 108" strokeWidth="1.1" opacity="0.7" />
      </g>
      <circle cx="388" cy="140" r="3" fill="#e8e4dc" opacity="0.7" />

      <path d="M262 0 H330 C326 60 340 110 332 160 C326 200 344 230 336 270 L322 262 L328 300 L312 288 L306 330 L292 312 L284 360 L270 336 L262 380 Z" fill={`url(#${p}-cur)`} />
      <path d="M330 0 C326 60 340 110 332 160 C326 200 344 230 336 270" fill="none" stroke="#c8b8b0" strokeWidth="1.4" opacity="0.4" />
      <path d="M240 10 H640" stroke="#2a1c1c" strokeWidth="6" />

      <path d="M300 400 L600 400 L470 480 L80 480 Z" fill={`url(#${p}-cast)`} />
      <path d="M450 400 L276 480 M190 440 H535" stroke="#0a0404" strokeWidth="8" opacity="0.8" />
      <Finish p={p} ink="#070404" lift={0.6} />
    </svg>
  );
}

function AdventureArt({ p }: { p: string }) {
  // Back: sun + far ranges in haze. Mid: snow peak lit from the right, switchback trail. Fore: ledge + compass.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-sky`} x1="0.3" y1="0" x2="0.5" y2="1">
          <stop offset="0" stopColor="#2a4a40" />
          <stop offset="0.55" stopColor="#3a2c18" />
          <stop offset="1" stopColor="#100c08" />
        </linearGradient>
        <Glow id={`${p}-sun`} c="#fce6c0" o={0.6} />
        <linearGradient id={`${p}-lit`} x1="0" y1="0" x2="1" y2="0.6">
          <stop offset="0" stopColor="#2a1c12" />
          <stop offset="1" stopColor="#7a6850" />
        </linearGradient>
        <linearGradient id={`${p}-sh`} x1="1" y1="0" x2="0" y2="0.4">
          <stop offset="0" stopColor="#2a1c12" />
          <stop offset="1" stopColor="#0e0a08" />
        </linearGradient>
        <linearGradient id={`${p}-hz`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#c4a078" stopOpacity="0" />
          <stop offset="0.6" stopColor="#c4a078" stopOpacity="0.24" />
          <stop offset="1" stopColor="#c4a078" stopOpacity="0" />
        </linearGradient>
        <radialGradient id={`${p}-face`} cx="0.62" cy="0.3" r="0.8">
          <stop offset="0" stopColor="#3a2c18" />
          <stop offset="1" stopColor="#0e0a08" />
        </radialGradient>
        <linearGradient id={`${p}-brass`} x1="0.9" y1="0" x2="0.1" y2="1">
          <stop offset="0" stopColor="#fce6c0" />
          <stop offset="0.4" stopColor="#c4a078" />
          <stop offset="1" stopColor="#2a1c12" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-sky)`} />
      <circle cx="560" cy="92" r="170" fill={`url(#${p}-sun)`} />
      <circle cx="560" cy="92" r="30" fill="#fce6c0" />
      <path d="M0 250 L90 206 L150 226 L230 180 L300 214 L540 170 L600 196 L640 186 V480 H0 Z" fill="#2a4a40" opacity="0.55" />
      <path d="M380 70 l7 -4 l7 4 M402 92 l5 -3 l5 3 M470 130 l6 -3 l6 3" fill="none" stroke="#100c08" strokeWidth="1.6" />

      <path d="M120 480 L300 196 L400 44 L440 120 L476 150 L640 360 V480 Z" fill={`url(#${p}-lit)`} />
      <path d="M120 480 L300 196 L400 44 L380 180 L330 300 L260 480 Z" fill={`url(#${p}-sh)`} />
      <path d="M400 44 L452 136 L436 132 L424 152 L410 126 L392 140 L390 104 L372 118 Z" fill="#f0e4cc" />
      <path d="M400 44 L372 118 L360 124 L346 120 Z" fill="#f0e4cc" opacity="0.4" />
      <path d="M400 44 L380 180 L330 300 M440 120 L420 220 M476 150 L470 260" fill="none" stroke="#0e0a08" strokeWidth="2" opacity="0.6" />
      <path d="M452 136 L476 150 L560 250" fill="none" stroke="#f0e4cc" strokeWidth="1.6" opacity="0.5" />
      <path d="M352 360 L420 330 L380 300 L440 270 L410 240 L452 214" fill="none" stroke="#f5e6d0" strokeWidth="1.6" strokeDasharray="4 5" opacity="0.6" />
      <path d="M452 214 V198 l12 4 l-12 4" fill="#c45a22" stroke="#c45a22" strokeWidth="1.2" />
      <rect x="0" y="250" width="640" height="150" fill={`url(#${p}-hz)`} />
      <path d="M0 480 L0 340 L120 300 L210 320 L300 290 L428 340 L520 316 L640 300 V480 Z" fill="#14100c" />
      <path d="M300 290 L428 340 L520 316 L640 300" fill="none" stroke="#7a6850" strokeWidth="1.4" opacity="0.6" />

      <path d="M360 480 L400 380 L470 356 L600 352 L640 370 V480 Z" fill="#0e0a08" />
      <path d="M470 356 L600 352 L640 370" fill="none" stroke="#7a6850" strokeWidth="1.6" opacity="0.7" />
      <ellipse cx="526" cy="378" rx="96" ry="12" fill="#0e0a08" />
      <g transform="translate(526 302) scale(1.5)">
        <circle r="50" fill={`url(#${p}-brass)`} />
        <circle r="42" fill={`url(#${p}-face)`} />
        <circle r="34" fill="none" stroke="#c4a078" strokeWidth="1.2" opacity="0.7" />
        <circle r="38" fill="none" stroke="#f5e6d0" strokeWidth="3" strokeDasharray="1.4 8.55" opacity="0.8" />
        <path d="M0 -42 V-30 M0 42 V30 M-42 0 H-30 M42 0 H30" stroke="#f5e6d0" strokeWidth="2" />
        <path d="M0 -26 L8 0 L0 26 L-8 0 Z" fill="#f5e6d0" />
        <path d="M0 -26 L8 0 H-8 Z" fill="#c45a22" />
        <circle r="3.5" fill="#fcfaf7" />
        <path d="M-26 -30 A40 40 0 0 1 22 -34" fill="none" stroke="#fcfaf7" strokeWidth="3" strokeLinecap="round" opacity="0.35" />
        <path d="M-6 -50 a6 6 0 0 1 12 0" fill="none" stroke="#c4a078" strokeWidth="4" />
      </g>
      <Finish p={p} ink="#100c08" />
    </svg>
  );
}

function ActionArt({ p }: { p: string }) {
  // Back: dark alley glow. Mid: brick wall lit by the impact. Fore: fist mid-punch, debris, speed lines.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-bg`} x1="0.1" y1="0" x2="0.9" y2="1">
          <stop offset="0" stopColor="#3a160c" />
          <stop offset="1" stopColor="#080302" />
        </linearGradient>
        <linearGradient id={`${p}-wall`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#1c1210" />
          <stop offset="1" stopColor="#6a5040" />
        </linearGradient>
        <pattern id={`${p}-brk`} width="64" height="40" patternUnits="userSpaceOnUse" x="478" y="4">
          <path d="M0 19 H64 M0 39 H64 M20 0 V19 M52 20 V39" stroke="#120806" strokeWidth="3" />
          <path d="M2 2 H18 M22 22 H50" stroke="#e0b080" strokeWidth="1.2" opacity="0.18" />
        </pattern>
        <Glow id={`${p}-hit`} c="#fce6c0" o={0.95} />
        <Glow id={`${p}-emb`} c="#b85c28" o={0.6} />
        <linearGradient id={`${p}-arm`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#e0b080" />
          <stop offset="0.45" stopColor="#a06038" />
          <stop offset="1" stopColor="#4a2414" />
        </linearGradient>
        <linearGradient id={`${p}-fist`} x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0" stopColor="#e8b888" />
          <stop offset="0.5" stopColor="#c07848" />
          <stop offset="1" stopColor="#5a2c18" />
        </linearGradient>
        <linearGradient id={`${p}-spd`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#fce6c0" stopOpacity="0" />
          <stop offset="1" stopColor="#fce6c0" stopOpacity="0.6" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-bg)`} />
      <circle cx="500" cy="232" r="260" fill={`url(#${p}-emb)`} />
      <path d="M0 400 H640 V480 H0 Z" fill="#120806" />
      <path d="M478 0 H640 V400 H478 Z" fill={`url(#${p}-wall)`} />
      <path d="M478 0 H640 V400 H478 Z" fill={`url(#${p}-brk)`} />
      <path d="M478 0 V400" stroke="#080302" strokeWidth="4" />
      <ellipse cx="560" cy="414" rx="90" ry="10" fill="#080302" opacity="0.7" />

      <path d="M478 186 L520 200 L506 172 L540 190 L548 150 L556 196 L600 170 L572 214 L630 222 L572 236 L610 280 L556 252 L548 300 L528 256 L496 284 L506 248 L478 262 Z" fill="#120806" />
      <g fill="none" stroke="#120806" strokeWidth="2.4" strokeLinecap="round">
        <path d="M548 150 L560 100 L590 80 M600 170 L640 150 M610 280 L636 330 M548 300 L540 360 L556 392 M630 222 L640 224" />
      </g>
      <circle cx="500" cy="228" r="120" fill={`url(#${p}-hit)`} />
      <g fill="#6a5040">
        <path d="M440 150 l12 -6 l6 10 l-12 6 Z" /><path d="M416 280 l10 2 l-2 10 l-10 -3 Z" />
        <path d="M452 120 l6 -2 l3 6 l-6 2 Z" /><path d="M430 316 l7 0 l0 7 l-7 0 Z" />
        <path d="M400 190 l8 -4 l3 8 l-8 3 Z" />
      </g>
      <path d="M452 144 h6 M426 282 h-6 M408 188 h6" stroke="#fce6c0" strokeWidth="1.4" opacity="0.6" />

      <g stroke={`url(#${p}-spd)`} strokeWidth="3" strokeLinecap="round">
        <path d="M10 182 H140 M40 204 H150 M0 232 H146 M30 258 H150 M70 284 H150" />
      </g>
      <g transform="translate(-129 -58) scale(1.25)">
      <path d="M200 192 C260 186 300 186 340 194 L338 270 C300 276 260 278 200 272 Z" fill="#3a160c" />
      <path d="M200 192 C260 186 300 186 340 194" fill="none" stroke="#b85c28" strokeWidth="2" opacity="0.7" />
      <path d="M328 190 H352 V274 H328 Z" fill="#1c1210" />
      <path d="M352 196 C390 194 420 196 452 202 L454 260 C420 266 390 268 352 270 Z" fill={`url(#${p}-arm)`} />
      <g transform="translate(432 180) scale(1.12)">
        <path d="M0 10 C10 4 22 2 32 4 L36 78 C24 82 10 80 0 72 Z" fill={`url(#${p}-fist)`} />
        <path d="M24 10 H80 A10 10 0 0 1 80 30 H24 Z M22 30 H84 A10 10 0 0 1 84 50 H22 Z M24 50 H80 A9 9 0 0 1 80 68 H24 Z M28 68 H72 A7.5 7.5 0 0 1 72 83 H28 Z" fill={`url(#${p}-fist)`} stroke="#5a2c18" strokeWidth="2" />
        <path d="M84 14 a8 8 0 0 1 4 10 M90 34 a8 8 0 0 1 2 10 M86 54 a7 7 0 0 1 1 9 M76 71 a6 6 0 0 1 1 7" fill="none" stroke="#fce6c0" strokeWidth="2.6" strokeLinecap="round" />
        <path d="M28 16 q6 -3 10 2 q-2 7 -10 6 Z M26 36 q6 -3 10 2 q-2 7 -10 6 Z M28 55 q5 -3 9 2 q-2 6 -9 5 Z" fill="#e8b888" />
        <path d="M2 14 C18 10 40 18 60 30 C66 34 66 44 58 46 C40 46 18 36 2 34 Z" fill="#c07848" stroke="#5a2c18" strokeWidth="2" />
        <path d="M50 32 q8 2 8 9 q-6 2 -10 -3 Z" fill="#e8b888" />
        <path d="M6 15 C22 12 42 20 58 30 M26 11 H80" fill="none" stroke="#fce6c0" strokeWidth="1.6" opacity="0.7" />
      </g>
      <path d="M352 196 C390 194 420 196 440 198" fill="none" stroke="#fce6c0" strokeWidth="1.6" opacity="0.55" />

      </g>
      <g fill="none" stroke="#fce6c0" strokeWidth="3" strokeLinecap="round" opacity="0.7">
        <path d="M528 186 L560 140 M534 214 L600 196 M530 254 L590 290 M520 170 L524 120" />
      </g>
      <Finish p={p} ink="#080302" />
    </svg>
  );
}

function DramaArt({ p }: { p: string }) {
  // Back: proscenium + rear drape. Mid: spotlight cone from upper right, lone actor. Fore: boards + footlights.
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-bg`} x1="0.2" y1="0" x2="0.8" y2="1">
          <stop offset="0" stopColor="#1c100c" />
          <stop offset="1" stopColor="#080504" />
        </linearGradient>
        <linearGradient id={`${p}-wood`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#8a6240" />
          <stop offset="1" stopColor="#2a1810" />
        </linearGradient>
        <linearGradient id={`${p}-fold`} x1="0" y1="0" x2="0.07" y2="0" spreadMethod="reflect">
          <stop offset="0" stopColor="#c44a2c" />
          <stop offset="0.55" stopColor="#6a1c14" />
          <stop offset="1" stopColor="#2a0c0a" />
        </linearGradient>
        <linearGradient id={`${p}-shd`} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#080504" stopOpacity="0.7" />
          <stop offset="1" stopColor="#080504" stopOpacity="0" />
        </linearGradient>
        <linearGradient id={`${p}-cone`} x1="1" y1="0" x2="0.4" y2="1">
          <stop offset="0" stopColor="#fcfaf7" stopOpacity="0.4" />
          <stop offset="1" stopColor="#fcfaf7" stopOpacity="0.05" />
        </linearGradient>
        <Glow id={`${p}-pool`} c="#fce6c0" o={0.7} />
        <Glow id={`${p}-ft`} c="#c45a22" o={0.8} />
        <linearGradient id={`${p}-brd`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#3a2418" />
          <stop offset="1" stopColor="#1a100c" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-bg)`} />
      <path d="M90 40 H560 V250 H90 Z" fill={`url(#${p}-fold)`} opacity="0.28" />
      <path d="M90 40 H560 V250 H90 Z" fill={`url(#${p}-shd)`} />

      <path d="M120 252 H530 L630 480 H10 Z" fill={`url(#${p}-brd)`} />
      <g stroke="#080504" strokeWidth="1.6" opacity="0.7">
        <path d="M180 252 L100 480 M240 252 L190 480 M300 252 L280 480 M360 252 L370 480 M420 252 L460 480 M480 252 L550 480" />
      </g>
      <path d="M120 252 H530" stroke="#8a6240" strokeWidth="2" opacity="0.7" />
      <ellipse cx="340" cy="330" rx="130" ry="30" fill={`url(#${p}-pool)`} />
      <path d="M620 0 L560 0 L250 336 L440 336 Z" fill={`url(#${p}-cone)`} />
      <path d={specks(41, 26, 330, 60, 240, 260)} stroke="#fcfaf7" strokeWidth="1.6" strokeLinecap="round" opacity="0.45" />

      <path d="M346 334 L270 352 L196 380 L232 384 L300 362 Z" fill="#080504" opacity="0.6" />
      <g fill="#0c0806">
        <circle cx="344" cy="190" r="13" />
        <path d="M338 202 H352 L354 214 H336 Z" />
        <path d="M326 214 H364 L370 268 L384 334 H306 L318 268 Z" />
        <path d="M362 218 L392 188 L408 160 L414 164 L400 196 L372 232 Z" />
        <path d="M328 220 L310 252 L318 280 L326 278 L322 254 L338 232 Z" />
      </g>
      <path d="M352 180 a13 13 0 0 1 4 18 M364 216 L370 268 L384 334 M394 186 L410 160" fill="none" stroke="#fce6c0" strokeWidth="1.6" opacity="0.75" />

      <path d="M86 0 H246 C224 70 214 120 222 160 C230 200 214 220 206 240 C198 300 214 400 200 480 H86 Z" fill={`url(#${p}-fold)`} />
      <path d="M206 240 C218 236 230 244 230 256 C222 262 210 258 206 240 Z" fill="#c45a22" />
      <path d="M226 254 V290" stroke="#c45a22" strokeWidth="3" />
      <path d="M560 0 H430 C452 70 460 120 452 160 C444 200 458 220 466 240 C474 300 458 400 472 480 H560 Z" fill={`url(#${p}-fold)`} />
      <path d="M466 240 C454 236 442 244 442 256 C450 262 462 258 466 240 Z" fill="#c45a22" />
      <path d="M446 254 V290" stroke="#c45a22" strokeWidth="3" />
      <path d="M430 0 C452 70 460 120 452 160 C444 200 458 220 466 240 C474 300 458 400 472 480" fill="none" stroke="#fce6c0" strokeWidth="1.6" opacity="0.4" />
      <path d="M86 0 H560 V40 Q520 64 480 40 Q440 64 400 40 Q360 64 320 40 Q280 64 240 40 Q200 64 160 40 Q120 64 86 40 Z" fill="#6a1c14" />
      <path d="M86 40 Q120 64 160 40 Q200 64 240 40 Q280 64 320 40 Q360 64 400 40 Q440 64 480 40 Q520 64 560 40" fill="none" stroke="#c45a22" strokeWidth="2" strokeDasharray="2 3" />

      <rect x="40" y="0" width="48" height="480" fill={`url(#${p}-wood)`} />
      <rect x="558" y="0" width="48" height="480" fill={`url(#${p}-wood)`} />
      <path d="M86 0 V480 M604 0 V480" stroke="#fce6c0" strokeWidth="1.4" opacity="0.3" />
      <rect x="40" y="0" width="566" height="14" fill="#2a1810" />
      <ellipse cx="322" cy="8" rx="20" ry="8" fill="#c45a22" />

      <circle cx="592" cy="18" r="60" fill={`url(#${p}-pool)`} />
      <path d="M570 0 H620 L612 24 L580 30 Z" fill="#1c100c" />
      <path d="M580 30 L612 24" stroke="#fcfaf7" strokeWidth="3" strokeLinecap="round" />
      <path d="M0 440 H640 V480 H0 Z" fill="#080504" />
      <path d="M0 440 H640" stroke="#8a6240" strokeWidth="2" opacity="0.6" />
      <g>
        <ellipse cx="200" cy="440" rx="70" ry="20" fill={`url(#${p}-ft)`} />
        <ellipse cx="340" cy="440" rx="70" ry="20" fill={`url(#${p}-ft)`} />
        <ellipse cx="480" cy="440" rx="70" ry="20" fill={`url(#${p}-ft)`} />
      </g>
      <path d="M190 440 a10 6 0 0 1 20 0 Z M330 440 a10 6 0 0 1 20 0 Z M470 440 a10 6 0 0 1 20 0 Z" fill="#fce6c0" />
      <Finish p={p} ink="#080504" />
    </svg>
  );
}

function ComedyArt({ p }: { p: string }) {
  // Back: sunburst + confetti. Mid: lit comedy mask with ribbon. Fore: cast shadow, sparkle.
  const rays = Array.from({ length: 12 }, (_, i) => {
    const a = (i * Math.PI) / 6;
    const b = a + Math.PI / 14;
    const r = 520;
    return `M420 210 L${Math.round(420 + r * Math.cos(a))} ${Math.round(210 + r * Math.sin(a))} L${Math.round(420 + r * Math.cos(b))} ${Math.round(210 + r * Math.sin(b))} Z`;
  }).join("");
  return (
    <svg {...svgProps}>
      <defs>
        <linearGradient id={`${p}-bg`} x1="0.15" y1="0" x2="0.85" y2="1">
          <stop offset="0" stopColor="#3a2a10" />
          <stop offset="1" stopColor="#0c0804" />
        </linearGradient>
        <Glow id={`${p}-sp`} c="#9a7a3a" o={0.6} />
        <radialGradient id={`${p}-face`} cx="0.66" cy="0.26" r="0.85">
          <stop offset="0" stopColor="#fff6e4" />
          <stop offset="0.45" stopColor="#e8d2b4" />
          <stop offset="0.8" stopColor="#c4a070" />
          <stop offset="1" stopColor="#8a6840" />
        </radialGradient>
        <Glow id={`${p}-bl`} c="#c45a22" o={0.55} />
        <linearGradient id={`${p}-rb`} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#8f4027" />
          <stop offset="1" stopColor="#c9724f" />
        </linearGradient>
      </defs>
      <rect width="640" height="480" fill={`url(#${p}-bg)`} />
      <path d={rays} fill="#9a7a3a" opacity="0.14" />
      <circle cx="420" cy="210" r="250" fill={`url(#${p}-sp)`} />
      <g opacity="0.75">
        <path d="M210 90 l10 -4 l3 7 l-10 4 Z M600 340 l8 4 l-4 8 l-8 -4 Z M250 360 l9 2 l-2 9 l-9 -2 Z" fill="#b85c3a" />
        <path d="M580 70 l7 6 l-6 6 l-7 -6 Z M270 220 l7 -3 l3 7 l-7 3 Z M520 420 l8 0 l0 8 l-8 0 Z" fill="#c4a070" />
        <path d="M612 190 l6 -6 l5 5 l-6 6 Z M300 50 l7 2 l-2 7 l-7 -2 Z" fill="#4f7658" />
      </g>

      <path d="M424 34 C520 34 578 92 578 182 C578 290 510 384 432 388 C350 384 290 300 286 186 C284 98 340 34 424 34 Z" fill="#0c0804" opacity="0.45" transform="translate(-16 14)" />
      <path d="M296 160 C266 148 236 120 200 122 L214 140 L192 152 C226 156 258 176 294 182 Z M298 178 C276 206 262 246 230 266 L250 268 L242 288 C282 272 296 230 308 194 Z" fill={`url(#${p}-rb)`} />
      <path d="M296 160 C266 148 236 120 200 122 M298 178 C276 206 262 246 230 266" fill="none" stroke="#c9724f" strokeWidth="1.6" />
      <path d="M250 144 C246 154 240 158 232 160 M280 220 C274 230 268 238 262 244" fill="none" stroke="#8f4027" strokeWidth="2" strokeLinecap="round" />
      <ellipse cx="296" cy="172" rx="9" ry="12" fill="#8f4027" />
      <path d="M424 34 C520 34 578 92 578 182 C578 290 510 384 432 388 C350 384 290 300 286 186 C284 98 340 34 424 34 Z" fill={`url(#${p}-face)`} />
      <path d="M440 46 C520 54 566 110 566 190" fill="none" stroke="#fcfaf7" strokeWidth="5" strokeLinecap="round" opacity="0.7" />
      <path d="M330 136 C352 108 384 110 398 132 M454 132 C468 110 500 108 522 136" fill="none" stroke="#3a2814" strokeWidth="10" strokeLinecap="round" />
      <path d="M338 190 C352 160 384 160 396 190 C384 202 350 202 338 190 Z M456 190 C468 160 500 160 514 190 C502 202 468 202 456 190 Z" fill="#1c1208" />
      <path d="M318 248 C344 344 508 344 534 248 C500 268 352 268 318 248 Z" fill="#1c1208" />
      <path d="M338 258 C380 270 472 270 514 258 C506 270 346 270 338 258 Z" fill="#fcfaf7" opacity="0.9" />
      <path d="M380 306 C404 320 448 320 472 306 C452 296 400 296 380 306 Z" fill="#8f4027" />
      <circle cx="324" cy="232" r="32" fill={`url(#${p}-bl)`} />
      <circle cx="528" cy="232" r="32" fill={`url(#${p}-bl)`} />
      <path d="M418 196 C414 216 412 228 426 232" fill="none" stroke="#8a6840" strokeWidth="3" strokeLinecap="round" />
      <path d="M530 70 l4 12 l12 4 l-12 4 l-4 12 l-4 -12 l-12 -4 l12 -4 Z M590 130 l2 7 l7 2 l-7 2 l-2 7 l-2 -7 l-7 -2 l7 -2 Z" fill="#fff6e4" />
      <Finish p={p} ink="#0c0804" />
    </svg>
  );
}
