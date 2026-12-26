import { STUDIO_INSTRUMENT_COLORS } from "../../tokens/palettes/studioInstruments";
import { useId } from "react";

export type StudioInstrumentSlug =
  | "piece_distiller"
  | "remix_room"
  | "character_crucible"
  | "cut_room"
  | "epistolary_desk"
  | "flow_sprint";

interface StudioInstrumentProps {
  slug: StudioInstrumentSlug;
  sprintMinutes?: number;
}

function Rivet({ cx, cy, brassId, r = 2.4 }: { cx: number; cy: number; brassId: string; r?: number }) {
  return (
    <>
      <circle cx={cx} cy={cy} r={r + 0.8} fill={STUDIO_INSTRUMENT_COLORS.c01} />
      <circle cx={cx} cy={cy} r={r} fill={`url(#${brassId})`} />
      <circle cx={cx - r * 0.28} cy={cy - r * 0.28} r={r * 0.34} fill={STUDIO_INSTRUMENT_COLORS.c02} opacity="0.92" />
    </>
  );
}

/**
 * 6 Locked Museum-Grade 5-Plane Sculpted Heirloom Instruments for Solo Studio.
 * Built with the same material language as HeroWindowAlcove & HomeShelfSceneOverlay.
 */
export function StudioInstrument({ slug, sprintMinutes = 5 }: StudioInstrumentProps) {
  const rawId = useId().replace(/[^a-zA-Z0-9_-]/g, "");
  const id = (k: string) => `hw-inst-${rawId}-${k}`;

  if (slug === "flow_sprint") {
    const cx = 160;
    const cy = 172;
    const timeLabel = `${String(sprintMinutes).padStart(2, "0")}:00`;
    const ticks = Array.from({ length: 60 }, (_, i) => {
      const rad = ((i * 6 - 90) * Math.PI) / 180;
      const isCard = i % 15 === 0;
      const isMaj = i % 5 === 0;
      const rOut = 97;
      const rIn = isCard ? 80 : isMaj ? 86 : 92;
      return (
        <line
          key={i}
          x1={(cx + Math.cos(rad) * rIn).toFixed(1)}
          y1={(cy + Math.sin(rad) * rIn).toFixed(1)}
          x2={(cx + Math.cos(rad) * rOut).toFixed(1)}
          y2={(cy + Math.sin(rad) * rOut).toFixed(1)}
          stroke={isCard ? STUDIO_INSTRUMENT_COLORS.c03 : isMaj ? STUDIO_INSTRUMENT_COLORS.c04 : "rgba(255,244,230,0.22)"}
          strokeWidth={isCard ? 2.4 : isMaj ? 1.4 : 0.85}
          strokeLinecap="round"
        />
      );
    });
    const subTicks = Array.from({ length: 12 }, (_, i) => {
      const rad = ((i * 30 - 90) * Math.PI) / 180;
      return (
        <line
          key={i}
          x1={(cx + Math.cos(rad) * 14).toFixed(1)}
          y1={(124 + Math.sin(rad) * 14).toFixed(1)}
          x2={(cx + Math.cos(rad) * 19).toFixed(1)}
          y2={(124 + Math.sin(rad) * 19).toFixed(1)}
          stroke={i % 3 === 0 ? STUDIO_INSTRUMENT_COLORS.c04 : "rgba(255,244,230,0.28)"}
          strokeWidth={i % 3 === 0 ? 1.3 : 0.75}
        />
      );
    });

    return (
      <svg viewBox="0 0 320 320" width="308" height="308" fill="none" aria-hidden="true">
        <defs>
          <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} />
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c05} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c06} />
          </linearGradient>
          <linearGradient id={id("brassV")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="40%" stopColor={STUDIO_INSTRUMENT_COLORS.c07} />
            <stop offset="82%" stopColor={STUDIO_INSTRUMENT_COLORS.c08} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c09} />
          </linearGradient>
          <linearGradient id={id("copper")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c10} />
            <stop offset="35%" stopColor={STUDIO_INSTRUMENT_COLORS.c11} />
            <stop offset="72%" stopColor={STUDIO_INSTRUMENT_COLORS.c12} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c13} />
          </linearGradient>
          <linearGradient id={id("walnut")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c14} />
            <stop offset="48%" stopColor={STUDIO_INSTRUMENT_COLORS.c15} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c16} />
          </linearGradient>
          <linearGradient id={id("cove")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c17} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c18} />
          </linearGradient>
          <linearGradient id={id("glint")} x1="0.1" y1="0" x2="0.85" y2="0.9">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0.22" />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c20} stopOpacity="0.06" />
            <stop offset="52%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c20} stopOpacity="0.07" />
          </linearGradient>
          <radialGradient id={id("frost")} cx="50%" cy="50%" r="54%">
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c21} stopOpacity="0" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c22} stopOpacity="0.62" />
          </radialGradient>
          <filter id={id("sh")} x="-25%" y="-25%" width="150%" height="155%">
            <feGaussianBlur stdDeviation="5.5" />
          </filter>
          <filter id={id("gl")} x="-30%" y="-30%" width="160%" height="160%">
            <feGaussianBlur stdDeviation="3.2" result="b" />
            <feMerge>
              <feMergeNode in="b" />
              <feMergeNode in="SourceGraphic" />
            </feMerge>
          </filter>
        </defs>
        <ellipse cx="160" cy="298" rx="92" ry="12" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.72" filter={`url(#${id("sh")})`} />
        <circle cx="164" cy="178" r="118" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.58" filter={`url(#${id("sh")})`} />
        <path d="M 146 37 C 134 22 142 12 160 12 C 178 12 186 22 174 37" stroke={`url(#${id("brass")})`} strokeWidth="4.5" strokeLinecap="round" fill="none" />
        <rect x="153" y="40" width="14" height="18" fill={`url(#${id("brassV")})`} />
        <rect x="147" y="31" width="26" height="11" rx="3" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1" />
        <g transform={`rotate(34 ${cx} ${cy})`}>
          <rect x="152" y="37" width="16" height="11" rx="2.5" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="0.9" />
          <rect x="156" y="47" width="8" height="10" fill={`url(#${id("walnut")})`} />
        </g>
        <g transform={`rotate(-34 ${cx} ${cy})`}>
          <rect x="152" y="37" width="16" height="11" rx="2.5" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="0.9" />
          <rect x="156" y="47" width="8" height="10" fill={`url(#${id("walnut")})`} />
        </g>
        <circle cx={cx} cy={cy} r="120" fill={`url(#${id("brass")})`} />
        <circle cx={cx} cy={cy} r="118.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.48" strokeWidth="0.9" />
        <circle cx={cx} cy={cy} r="113" fill={`url(#${id("walnut")})`} stroke={STUDIO_INSTRUMENT_COLORS.c17} strokeWidth="1.5" />
        <circle cx={cx} cy={cy} r="106" fill={`url(#${id("brassV")})`} />
        <circle cx={cx} cy={cy} r="103" fill={`url(#${id("cove")})`} />
        <Rivet cx={cx - 80} cy={cy - 80} brassId={id("brass")} r={2.5} />
        <Rivet cx={cx + 80} cy={cy - 80} brassId={id("brass")} r={2.5} />
        <Rivet cx={cx - 80} cy={cy + 80} brassId={id("brass")} r={2.5} />
        <Rivet cx={cx + 80} cy={cy + 80} brassId={id("brass")} r={2.5} />
        <circle cx={cx} cy={cy} r="74" stroke={STUDIO_INSTRUMENT_COLORS.c04} strokeOpacity="0.16" strokeWidth="0.9" strokeDasharray="2 4" />
        <circle
          cx={cx}
          cy={cy}
          r="100.5"
          stroke={`url(#${id("copper")})`}
          strokeWidth="3.4"
          strokeDasharray="425 632"
          strokeLinecap="round"
          transform={`rotate(-90 ${cx} ${cy})`}
          filter={`url(#${id("gl")})`}
        />
        {ticks}
        <circle cx={cx} cy="124" r="22" fill={STUDIO_INSTRUMENT_COLORS.c23} stroke={`url(#${id("brass")})`} strokeWidth="1.2" />
        {subTicks}
        <line x1={cx} y1="124" x2={cx + 10} y2="115" stroke={STUDIO_INSTRUMENT_COLORS.c24} strokeWidth="1.8" strokeLinecap="round" />
        <circle cx={cx} cy="124" r="2.4" fill={`url(#${id("brass")})`} />
        <rect x="112" y="204" width="96" height="34" rx="6" fill={STUDIO_INSTRUMENT_COLORS.c25} stroke={`url(#${id("brass")})`} strokeWidth="1.3" />
        <text x="160" y="229" textAnchor="middle" fill={STUDIO_INSTRUMENT_COLORS.c20} fontFamily="var(--disp)" fontSize="25" fontWeight="600" letterSpacing="1.2">
          {timeLabel}
        </text>
        <g transform={`rotate(-48 ${cx} ${cy})`}>
          <polygon points="160,114 164,172 160,188 156,172" fill={`url(#${id("brass")})`} />
          <polygon points="160,114 160,188 156,172" fill={STUDIO_INSTRUMENT_COLORS.c02} opacity="0.55" />
        </g>
        <g transform={`rotate(42 ${cx} ${cy})`}>
          <polygon points="160,82 163.5,172 160,196 156.5,172" fill={`url(#${id("copper")})`} />
          <polygon points="160,82 160,196 156.5,172" fill={STUDIO_INSTRUMENT_COLORS.c03} opacity="0.75" />
          <circle cx="160" cy="188" r="4" fill={STUDIO_INSTRUMENT_COLORS.c16} stroke={`url(#${id("brass")})`} strokeWidth="1.5" />
        </g>
        <circle cx={cx} cy={cy} r="8" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1" />
        <circle cx={cx} cy={cy} r="3.5" fill={`url(#${id("copper")})`} />
        <circle cx={cx - 1.2} cy={cy - 1.2} r="1.2" fill={STUDIO_INSTRUMENT_COLORS.c02} />
        <circle cx={cx} cy={cy} r="102" fill={`url(#${id("frost")})`} />
        <path d="M 80 128 A 96 96 0 0 1 226 102 C 194 128 134 148 80 128 Z" fill={`url(#${id("glint")})`} />
        <path d="M 82 126 A 95 95 0 0 1 214 96" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.24" strokeWidth="1.1" strokeLinecap="round" />
      </svg>
    );
  }

  if (slug === "piece_distiller") {
    return (
      <svg viewBox="0 0 320 320" width="308" height="308" fill="none" aria-hidden="true">
        <defs>
          <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} />
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c05} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c06} />
          </linearGradient>
          <linearGradient id={id("copper")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c10} />
            <stop offset="35%" stopColor={STUDIO_INSTRUMENT_COLORS.c11} />
            <stop offset="72%" stopColor={STUDIO_INSTRUMENT_COLORS.c12} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c13} />
          </linearGradient>
          <linearGradient id={id("walnut")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c14} />
            <stop offset="48%" stopColor={STUDIO_INSTRUMENT_COLORS.c15} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c16} />
          </linearGradient>
          <linearGradient id={id("cove")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c17} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c18} />
          </linearGradient>
          <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c26} stopOpacity="0.95" />
            <stop offset="35%" stopColor={STUDIO_INSTRUMENT_COLORS.c27} stopOpacity="0.48" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c28} stopOpacity="0" />
          </radialGradient>
          <filter id={id("sh")} x="-25%" y="-25%" width="150%" height="155%">
            <feGaussianBlur stdDeviation="5.2" />
          </filter>
          <filter id={id("gl")} x="-30%" y="-30%" width="160%" height="160%">
            <feGaussianBlur stdDeviation="3" result="b" />
            <feMerge>
              <feMergeNode in="b" />
              <feMergeNode in="SourceGraphic" />
            </feMerge>
          </filter>
        </defs>
        <ellipse cx="160" cy="288" rx="102" ry="12" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.72" filter={`url(#${id("sh")})`} />
        <g transform="rotate(-14 160 220)">
          <rect x="86" y="64" width="148" height="196" rx="10" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.5" filter={`url(#${id("sh")})`} />
          <rect x="84" y="60" width="148" height="196" rx="10" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeOpacity="0.55" strokeWidth="1.4" />
          <rect x="94" y="70" width="128" height="176" rx="6" fill={`url(#${id("cove")})`} stroke={STUDIO_INSTRUMENT_COLORS.c04} strokeOpacity="0.22" strokeWidth="0.9" />
        </g>
        <g transform="rotate(13 160 220)">
          <rect x="88" y="64" width="148" height="196" rx="10" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.5" filter={`url(#${id("sh")})`} />
          <rect x="86" y="60" width="148" height="196" rx="10" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeOpacity="0.65" strokeWidth="1.4" />
          <rect x="96" y="70" width="128" height="176" rx="6" fill={`url(#${id("cove")})`} stroke={STUDIO_INSTRUMENT_COLORS.c04} strokeOpacity="0.24" strokeWidth="0.9" />
        </g>
        <rect x="85" y="54" width="154" height="208" rx="11" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.68" filter={`url(#${id("sh")})`} />
        <rect x="82" y="48" width="156" height="208" rx="11" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeWidth="2" />
        <path d="M 93 49.2 H 227" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.55" strokeWidth="0.9" />
        <rect x="93" y="59" width="134" height="186" rx="6" fill={`url(#${id("cove")})`} stroke={`url(#${id("brass")})`} strokeOpacity="0.48" strokeWidth="1" />
        <path d="M 83 78 V 58 A 9 9 0 0 1 92 49 H 112" stroke={`url(#${id("brass")})`} strokeWidth="3.2" />
        <path d="M 237 78 V 58 A 9 9 0 0 0 228 49 H 208" stroke={`url(#${id("brass")})`} strokeWidth="3.2" />
        <path d="M 83 226 V 246 A 9 9 0 0 0 92 255 H 112" stroke={`url(#${id("brass")})`} strokeWidth="3.2" />
        <path d="M 237 226 V 246 A 9 9 0 0 1 228 255 H 208" stroke={`url(#${id("brass")})`} strokeWidth="3.2" />
        <Rivet cx={92} cy={58} brassId={id("brass")} r={2.2} />
        <Rivet cx={228} cy={58} brassId={id("brass")} r={2.2} />
        <Rivet cx={92} cy={246} brassId={id("brass")} r={2.2} />
        <Rivet cx={228} cy={246} brassId={id("brass")} r={2.2} />
        <circle cx="160" cy="136" r="46" fill={`url(#${id("ember")})`} />
        <polygon points="160,96 190,136 160,176 130,136" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1.2" />
        <polygon points="160,96 160,176 130,136" fill={STUDIO_INSTRUMENT_COLORS.c03} opacity="0.45" />
        <polygon points="160,112 178,136 160,160 142,136" fill={`url(#${id("copper")})`} />
        <circle cx="160" cy="136" r="5" fill={STUDIO_INSTRUMENT_COLORS.c02} filter={`url(#${id("gl")})`} />
        <line x1="118" y1="196" x2="202" y2="196" stroke={`url(#${id("brass")})`} strokeOpacity="0.7" strokeWidth="1.4" />
        <line x1="128" y1="210" x2="192" y2="210" stroke={STUDIO_INSTRUMENT_COLORS.c29} strokeOpacity="0.45" strokeWidth="1.1" />
        <line x1="138" y1="222" x2="182" y2="222" stroke={STUDIO_INSTRUMENT_COLORS.c29} strokeOpacity="0.3" strokeWidth="1" />
      </svg>
    );
  }

  if (slug === "remix_room") {
    return (
      <svg viewBox="0 0 320 320" width="308" height="308" fill="none" aria-hidden="true">
        <defs>
          <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="32%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} />
            <stop offset="72%" stopColor={STUDIO_INSTRUMENT_COLORS.c05} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c06} />
          </linearGradient>
          <linearGradient id={id("walnut")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c30} />
            <stop offset="32%" stopColor={STUDIO_INSTRUMENT_COLORS.c14} />
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c15} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c31} />
          </linearGradient>
          <linearGradient id={id("inBeam")} x1="16" y1="184" x2="120" y2="152" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c32} stopOpacity="0" />
            <stop offset="45%" stopColor={STUDIO_INSTRUMENT_COLORS.c33} stopOpacity="0.65" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0.96" />
          </linearGradient>
          <linearGradient id={id("internal")} x1="118" y1="152" x2="196" y2="154" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0.92" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c34} stopOpacity="0.72" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c35} stopOpacity="0.88" />
          </linearGradient>
          <linearGradient id={id("sp1")} x1="188" y1="142" x2="310" y2="122" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c36} stopOpacity="0.95" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c37} stopOpacity="0.58" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c37} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("sp2")} x1="191" y1="148" x2="310" y2="140" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c38} stopOpacity="0.95" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c39} stopOpacity="0.62" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c39} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("sp3")} x1="194" y1="155" x2="310" y2="158" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c40} stopOpacity="0.92" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c41} stopOpacity="0.55" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c41} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("sp4")} x1="197" y1="162" x2="310" y2="177" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c42} stopOpacity="0.88" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c43} stopOpacity="0.52" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c43} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("sp5")} x1="200" y1="169" x2="310" y2="196" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c44} stopOpacity="0.90" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c45} stopOpacity="0.52" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c45} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("glassL")} x1="0.1" y1="0" x2="0.85" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0.28" />
            <stop offset="55%" stopColor={STUDIO_INSTRUMENT_COLORS.c20} stopOpacity="0.06" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c46} stopOpacity="0.45" />
          </linearGradient>
          <linearGradient id={id("glassR")} x1="0.8" y1="0" x2="0.15" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} stopOpacity="0.22" />
            <stop offset="60%" stopColor={STUDIO_INSTRUMENT_COLORS.c47} stopOpacity="0.52" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c48} stopOpacity="0.78" />
          </linearGradient>
          <filter id={id("sh")} x="-25%" y="-25%" width="150%" height="150%">
            <feGaussianBlur stdDeviation="5" />
          </filter>
          <filter id={id("gl")} x="-30%" y="-30%" width="160%" height="160%">
            <feGaussianBlur stdDeviation="4.5" result="b" />
            <feMerge>
              <feMergeNode in="b" />
              <feMergeNode in="SourceGraphic" />
            </feMerge>
          </filter>
        </defs>
        <ellipse cx="156" cy="252" rx="94" ry="11" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.74" filter={`url(#${id("sh")})`} />
        <path d="M 78 242 L 88 226 H 224 L 234 242 Z" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeWidth="1.4" />
        <line x1="90" y1="227.5" x2="222" y2="227.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.42" strokeWidth="0.8" />
        <polygon points="10,180 120.6,148.2 116.6,157.6 10,192" fill={`url(#${id("inBeam")})`} filter={`url(#${id("gl")})`} />
        <line x1="12" y1="186" x2="118.6" y2="152.9" stroke={STUDIO_INSTRUMENT_COLORS.c19} strokeOpacity="0.92" strokeWidth="2" strokeLinecap="round" />
        <g filter={`url(#${id("gl")})`} style={{ mixBlendMode: "screen" }}>
          <polygon points="188.6,141.8 310,115 310,130 191.2,147.8" fill={`url(#${id("sp1")})`} />
          <polygon points="191.2,147.8 310,130 310,147 193.8,153.8" fill={`url(#${id("sp2")})`} />
          <polygon points="193.8,153.8 310,147 310,165 196.4,159.9" fill={`url(#${id("sp3")})`} />
          <polygon points="196.4,159.9 310,165 310,184 199.0,166.0" fill={`url(#${id("sp4")})`} />
          <polygon points="199.0,166.0 310,184 310,204 201.6,172.0" fill={`url(#${id("sp5")})`} />
        </g>
        <polygon points="156,66 224,224 88,224" fill={STUDIO_INSTRUMENT_COLORS.c49} />
        <polygon points="120.6,148.2 188.6,141.8 201.6,172.0 116.6,157.6" fill={`url(#${id("internal")})`} filter={`url(#${id("gl")})`} opacity="0.88" />
        <polygon points="156,66 150,224 88,224" fill={`url(#${id("glassL")})`} />
        <polygon points="156,66 224,224 150,224" fill={`url(#${id("glassR")})`} />
        <polygon points="156,66 224,224 88,224" fill="none" stroke={`url(#${id("brass")})`} strokeWidth="2" strokeLinejoin="round" />
        <line x1="156" y1="68" x2="150" y2="222" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.58" strokeWidth="1" />
        <line x1="156" y1="68" x2="92" y2="221" stroke={STUDIO_INSTRUMENT_COLORS.c19} strokeOpacity="0.42" strokeWidth="0.9" />
        <circle cx="118.6" cy="152.9" r="3.5" fill={STUDIO_INSTRUMENT_COLORS.c19} filter={`url(#${id("gl")})`} />
      </svg>
    );
  }

  if (slug === "character_crucible") {
    const cx = 160;
    const cy = 172;
    const ticks = Array.from({ length: 72 }, (_, i) => {
      const deg = i * 5;
      const rad = ((deg - 90) * Math.PI) / 180;
      const isCard = deg % 90 === 0;
      const isInter = deg % 45 === 0 && !isCard;
      const isTen = deg % 10 === 0;
      const rOut = 97;
      const rIn = isCard ? 85 : isInter ? 88 : isTen ? 91 : 94;
      return (
        <line
          key={i}
          x1={(cx + Math.cos(rad) * rIn).toFixed(1)}
          y1={(cy + Math.sin(rad) * rIn).toFixed(1)}
          x2={(cx + Math.cos(rad) * rOut).toFixed(1)}
          y2={(cy + Math.sin(rad) * rOut).toFixed(1)}
          stroke={isCard ? STUDIO_INSTRUMENT_COLORS.c03 : isInter ? STUDIO_INSTRUMENT_COLORS.c04 : isTen ? "rgba(255,244,230,0.42)" : "rgba(255,244,230,0.18)"}
          strokeWidth={isCard ? 2 : isInter ? 1.4 : 0.85}
          strokeLinecap="round"
        />
      );
    });
    return (
      <svg viewBox="0 0 320 320" width="308" height="308" fill="none" aria-hidden="true">
        <defs>
          <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} />
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c05} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c06} />
          </linearGradient>
          <linearGradient id={id("brassV")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="40%" stopColor={STUDIO_INSTRUMENT_COLORS.c07} />
            <stop offset="82%" stopColor={STUDIO_INSTRUMENT_COLORS.c08} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c09} />
          </linearGradient>
          <linearGradient id={id("walnut")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c14} />
            <stop offset="48%" stopColor={STUDIO_INSTRUMENT_COLORS.c15} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c16} />
          </linearGradient>
          <radialGradient id={id("dial")} cx="50%" cy="40%" r="65%">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c50} />
            <stop offset="70%" stopColor={STUDIO_INSTRUMENT_COLORS.c51} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c52} />
          </radialGradient>
          <linearGradient id={id("north")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c53} />
            <stop offset="45%" stopColor={STUDIO_INSTRUMENT_COLORS.c54} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c55} />
          </linearGradient>
          <linearGradient id={id("south")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c56} />
            <stop offset="50%" stopColor={STUDIO_INSTRUMENT_COLORS.c57} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c58} />
          </linearGradient>
          <linearGradient id={id("glint")} x1="0.1" y1="0" x2="0.85" y2="0.9">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0.22" />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c20} stopOpacity="0.06" />
            <stop offset="54%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c20} stopOpacity="0.07" />
          </linearGradient>
          <radialGradient id={id("frost")} cx="50%" cy="50%" r="54%">
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c21} stopOpacity="0" />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c22} stopOpacity="0.62" />
          </radialGradient>
          <filter id={id("sh")} x="-25%" y="-25%" width="150%" height="155%">
            <feGaussianBlur stdDeviation="5.5" />
          </filter>
          <filter id={id("nsh")} x="-30%" y="-30%" width="160%" height="160%">
            <feGaussianBlur stdDeviation="2.4" />
          </filter>
        </defs>
        <ellipse cx="160" cy="298" rx="92" ry="12" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.74" filter={`url(#${id("sh")})`} />
        <circle cx="164" cy="178" r="118" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.56" filter={`url(#${id("sh")})`} />
        <path d="M 146 37 C 134 22 142 12 160 12 C 178 12 186 22 174 37" stroke={`url(#${id("brass")})`} strokeWidth="4.5" strokeLinecap="round" fill="none" />
        <path d="M 148 33 C 139 22 145 14 160 14 C 172 14 179 19 176 28" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.58" strokeWidth="1" strokeLinecap="round" fill="none" />
        <rect x="153" y="40" width="14" height="18" fill={`url(#${id("brassV")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="0.9" />
        <rect x="148" y="33" width="24" height="10" rx="3" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1" />
        <line x1="151" y1="35" x2="169" y2="35" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.55" strokeWidth="0.8" />
        <circle cx={cx} cy={cy} r="118" fill={`url(#${id("brass")})`} />
        <circle cx={cx} cy={cy} r="116.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.48" strokeWidth="0.9" />
        <circle cx={cx} cy={cy} r="111" fill={`url(#${id("walnut")})`} stroke={STUDIO_INSTRUMENT_COLORS.c17} strokeWidth="1.4" />
        <circle cx={cx} cy={cy} r="104" fill={`url(#${id("brassV")})`} />
        <circle cx={cx} cy={cy} r="100" fill={`url(#${id("dial")})`} />
        {ticks}
        <circle cx={cx} cy={cy} r="82" stroke={STUDIO_INSTRUMENT_COLORS.c04} strokeOpacity="0.22" strokeWidth="0.9" />
        <circle cx={cx} cy={cy} r="58" stroke={STUDIO_INSTRUMENT_COLORS.c04} strokeOpacity="0.14" strokeWidth="0.8" strokeDasharray="2 4" />
        <text x={cx} y={cy - 66} textAnchor="middle" fill={STUDIO_INSTRUMENT_COLORS.c03} fontFamily="var(--disp)" fontSize="16" fontWeight="700">N</text>
        <text x={cx} y={cy + 77} textAnchor="middle" fill={STUDIO_INSTRUMENT_COLORS.c29} fontFamily="var(--disp)" fontSize="14" fontWeight="600">S</text>
        <text x={cx + 71} y={cy + 5} textAnchor="middle" fill={STUDIO_INSTRUMENT_COLORS.c29} fontFamily="var(--disp)" fontSize="14" fontWeight="600">E</text>
        <text x={cx - 71} y={cy + 5} textAnchor="middle" fill={STUDIO_INSTRUMENT_COLORS.c29} fontFamily="var(--disp)" fontSize="14" fontWeight="600">W</text>
        <g opacity="0.65">
          <polygon points="160,172 132,144 152,164" fill={STUDIO_INSTRUMENT_COLORS.c05} />
          <polygon points="160,172 132,144 164,152" fill={STUDIO_INSTRUMENT_COLORS.c06} />
          <polygon points="160,172 188,144 168,164" fill={STUDIO_INSTRUMENT_COLORS.c04} />
          <polygon points="160,172 188,144 156,152" fill={STUDIO_INSTRUMENT_COLORS.c06} />
          <polygon points="160,172 188,200 168,180" fill={STUDIO_INSTRUMENT_COLORS.c05} />
          <polygon points="160,172 188,200 156,192" fill={STUDIO_INSTRUMENT_COLORS.c06} />
          <polygon points="160,172 132,200 152,180" fill={STUDIO_INSTRUMENT_COLORS.c04} />
          <polygon points="160,172 132,200 164,192" fill={STUDIO_INSTRUMENT_COLORS.c06} />
          <polygon points="160,116 167,165 160,172" fill={STUDIO_INSTRUMENT_COLORS.c05} />
          <polygon points="160,116 153,165 160,172" fill={STUDIO_INSTRUMENT_COLORS.c03} />
          <polygon points="160,228 167,179 160,172" fill={STUDIO_INSTRUMENT_COLORS.c03} />
          <polygon points="160,228 153,179 160,172" fill={STUDIO_INSTRUMENT_COLORS.c06} />
          <polygon points="216,172 167,165 160,172" fill={STUDIO_INSTRUMENT_COLORS.c03} />
          <polygon points="216,172 167,179 160,172" fill={STUDIO_INSTRUMENT_COLORS.c06} />
          <polygon points="104,172 153,165 160,172" fill={STUDIO_INSTRUMENT_COLORS.c04} />
          <polygon points="104,172 153,179 160,172" fill={STUDIO_INSTRUMENT_COLORS.c06} />
        </g>
        <g transform={`rotate(28 ${cx} ${cy})`}>
          <polygon points="163,98 171,175 163,250 155,175" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.68" filter={`url(#${id("nsh")})`} />
          <polygon points="160,94 168,172 160,172" fill={STUDIO_INSTRUMENT_COLORS.c59} />
          <polygon points="160,94 152,172 160,172" fill={`url(#${id("north")})`} />
          <line x1="160" y1="98" x2="155" y2="168" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.55" strokeWidth="0.9" />
          <polygon points="160,250 168,172 160,172" fill={STUDIO_INSTRUMENT_COLORS.c58} />
          <polygon points="160,250 152,172 160,172" fill={`url(#${id("south")})`} />
        </g>
        <circle cx={cx} cy={cy} r="9.5" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1.2" />
        <circle cx={cx} cy={cy} r="4.5" fill={STUDIO_INSTRUMENT_COLORS.c16} />
        <circle cx={cx} cy={cy} r="2.6" fill={`url(#${id("north")})`} />
        <circle cx={cx - 0.9} cy={cy - 0.9} r="0.9" fill={STUDIO_INSTRUMENT_COLORS.c02} />
        <circle cx={cx} cy={cy} r="100" fill={`url(#${id("frost")})`} />
        <path d="M 80 128 A 94 94 0 0 1 224 104 C 192 130 132 148 80 128 Z" fill={`url(#${id("glint")})`} />
        <path d="M 83 126 A 93 93 0 0 1 212 98" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.26" strokeWidth="1.1" strokeLinecap="round" />
      </svg>
    );
  }

  if (slug === "cut_room") {
    const rulerTicks = Array.from({ length: 27 }, (_, i) => {
      const x = 44 + i * 8.8;
      const isMaj = i % 4 === 0;
      const inTarget = i >= 12 && i <= 17;
      return (
        <line
          key={i}
          x1={x.toFixed(1)}
          y1="226"
          x2={x.toFixed(1)}
          y2={isMaj ? "243" : "235"}
          stroke={inTarget ? STUDIO_INSTRUMENT_COLORS.c70 : isMaj ? STUDIO_INSTRUMENT_COLORS.c03 : STUDIO_INSTRUMENT_COLORS.c05}
          strokeWidth={isMaj ? 1.5 : 0.85}
        />
      );
    });
    const renderHalf = (bladeGrad: string, flipY: number) => (
      <g transform={`scale(1, ${flipY})`}>
        <path
          fillRule="evenodd"
          d="M -4 -5.5 L -66 -5.5 C -76 -18 -96 -22 -112 -14 C -126 -7 -126 11 -112 19 C -96 27 -76 22 -64 6.5 L -4 6.5 Z M -105 -8 C -95 -13 -81 -10 -76 -1 C -72 6 -82 14 -95 14 C -108 14 -115 -3 -105 -8 Z"
          fill={`url(#${id("brass")})`}
          stroke={STUDIO_INSTRUMENT_COLORS.c18}
          strokeWidth="1.25"
          strokeLinejoin="round"
        />
        <line x1="-64" y1="-3.5" x2="-8" y2="-3.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.58" strokeWidth="0.95" />
        <path d="M -12 -6.5 L 124 -1.5 C 110 8 74 11 16 11 L -12 8.5 Z" fill={`url(#${bladeGrad})`} stroke={STUDIO_INSTRUMENT_COLORS.c60} strokeWidth="1.1" strokeLinejoin="round" />
        <line x1="6" y1="-4.5" x2="120" y2="-1.5" stroke={STUDIO_INSTRUMENT_COLORS.c19} strokeOpacity="0.78" strokeWidth="1.05" />
        <line x1="-12" y1="-6.5" x2="-12" y2="8.5" stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1.5" />
      </g>
    );
    return (
      <svg viewBox="0 0 320 320" width="308" height="308" fill="none" aria-hidden="true">
        <defs>
          <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} />
            <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c05} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c06} />
          </linearGradient>
          <linearGradient id={id("walnut")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c14} />
            <stop offset="48%" stopColor={STUDIO_INSTRUMENT_COLORS.c15} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c16} />
          </linearGradient>
          <linearGradient id={id("steel")} x1="0" y1="0" x2="1" y2="0.25">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c61} />
            <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c62} />
            <stop offset="52%" stopColor={STUDIO_INSTRUMENT_COLORS.c63} />
            <stop offset="76%" stopColor={STUDIO_INSTRUMENT_COLORS.c64} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c65} />
          </linearGradient>
          <linearGradient id={id("steelDark")} x1="0" y1="0" x2="1" y2="0.35">
            <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c66} />
            <stop offset="40%" stopColor={STUDIO_INSTRUMENT_COLORS.c67} />
            <stop offset="70%" stopColor={STUDIO_INSTRUMENT_COLORS.c68} />
            <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c69} />
          </linearGradient>
          <filter id={id("sh")} x="-25%" y="-25%" width="150%" height="155%">
            <feGaussianBlur stdDeviation="5.2" />
          </filter>
        </defs>
        <ellipse cx="160" cy="284" rx="124" ry="12" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.74" filter={`url(#${id("sh")})`} />
        <rect x="30" y="224" width="260" height="40" rx="6" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeWidth="1.8" />
        <line x1="36" y1="225.5" x2="284" y2="225.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.45" strokeWidth="0.9" />
        <rect x="148" y="225.5" width="48" height="37" fill="rgba(126,209,149,0.16)" />
        <line x1="148" y1="225.5" x2="148" y2="262.5" stroke={STUDIO_INSTRUMENT_COLORS.c70} strokeOpacity="0.65" strokeWidth="1" />
        <line x1="196" y1="225.5" x2="196" y2="262.5" stroke={STUDIO_INSTRUMENT_COLORS.c70} strokeOpacity="0.65" strokeWidth="1" />
        {rulerTicks}
        <Rivet cx={39} cy={255} brassId={id("brass")} r={2} />
        <Rivet cx={281} cy={255} brassId={id("brass")} r={2} />
        <g transform="translate(162, 138) rotate(-4)">
          <g opacity="0.55" filter={`url(#${id("sh")})`} transform="translate(2, 10)">
            <g transform="rotate(17)">
              <rect x="-118" y="-12" width="240" height="22" rx="10" fill={STUDIO_INSTRUMENT_COLORS.c22} />
            </g>
            <g transform="rotate(-17)">
              <rect x="-118" y="-12" width="240" height="22" rx="10" fill={STUDIO_INSTRUMENT_COLORS.c22} />
            </g>
          </g>
          <g transform="rotate(17)">{renderHalf(id("steelDark"), -1)}</g>
          <g transform="rotate(-17)">{renderHalf(id("steel"), 1)}</g>
          <circle cx="0" cy="0" r="10.5" fill={STUDIO_INSTRUMENT_COLORS.c01} />
          <circle cx="0" cy="0" r="8.8" fill={`url(#${id("brass")})`} />
          <line x1="-5.5" y1="-3.5" x2="5.5" y2="3.5" stroke={STUDIO_INSTRUMENT_COLORS.c71} strokeWidth="2" strokeLinecap="round" />
          <circle cx="-2.8" cy="-3" r="1.8" fill={STUDIO_INSTRUMENT_COLORS.c02} opacity="0.9" />
        </g>
      </svg>
    );
  }

  // epistolary_desk — Wax-Sealed Correspondence, Brass Inkpot & Dip Pen
  return (
    <svg viewBox="0 0 320 320" width="308" height="308" fill="none" aria-hidden="true">
      <defs>
        <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
          <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c04} />
          <stop offset="68%" stopColor={STUDIO_INSTRUMENT_COLORS.c05} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c06} />
        </linearGradient>
        <linearGradient id={id("brassH")} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c72} />
          <stop offset="28%" stopColor={STUDIO_INSTRUMENT_COLORS.c73} />
          <stop offset="56%" stopColor={STUDIO_INSTRUMENT_COLORS.c74} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c75} />
        </linearGradient>
        <linearGradient id={id("brassV")} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c03} />
          <stop offset="38%" stopColor={STUDIO_INSTRUMENT_COLORS.c07} />
          <stop offset="80%" stopColor={STUDIO_INSTRUMENT_COLORS.c08} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c09} />
        </linearGradient>
        <linearGradient id={id("copper")} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c10} />
          <stop offset="35%" stopColor={STUDIO_INSTRUMENT_COLORS.c11} />
          <stop offset="72%" stopColor={STUDIO_INSTRUMENT_COLORS.c12} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c13} />
        </linearGradient>
        <linearGradient id={id("walnut")} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c14} />
          <stop offset="48%" stopColor={STUDIO_INSTRUMENT_COLORS.c15} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c16} />
        </linearGradient>
        <linearGradient id={id("vellum")} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c76} />
          <stop offset="50%" stopColor={STUDIO_INSTRUMENT_COLORS.c77} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c78} />
        </linearGradient>
        <linearGradient id={id("cove")} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c17} />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c18} />
        </linearGradient>
        <linearGradient id={id("glint")} x1="0.1" y1="0" x2="0.85" y2="0.9">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0.24" />
          <stop offset="45%" stopColor={STUDIO_INSTRUMENT_COLORS.c19} stopOpacity="0" />
        </linearGradient>
        <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
          <stop offset="0%" stopColor={STUDIO_INSTRUMENT_COLORS.c26} stopOpacity="0.96" />
          <stop offset="35%" stopColor={STUDIO_INSTRUMENT_COLORS.c27} stopOpacity="0.46" />
          <stop offset="100%" stopColor={STUDIO_INSTRUMENT_COLORS.c28} stopOpacity="0" />
        </radialGradient>
        <filter id={id("sh")} x="-25%" y="-25%" width="150%" height="155%">
          <feGaussianBlur stdDeviation="5.2" />
        </filter>
        <filter id={id("tsh")} x="-20%" y="-20%" width="140%" height="140%">
          <feGaussianBlur stdDeviation="2.2" />
        </filter>
      </defs>
      <ellipse cx="160" cy="280" rx="116" ry="14" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.76" filter={`url(#${id("sh")})`} />
      <g transform="rotate(-7 150 176)">
        <rect x="52" y="88" width="184" height="122" rx="7" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.52" filter={`url(#${id("sh")})`} />
        <rect x="48" y="84" width="184" height="122" rx="7" fill={`url(#${id("vellum")})`} stroke={`url(#${id("brass")})`} strokeOpacity="0.55" strokeWidth="1.3" />
        <path d="M 50 88 L 140 146 L 230 88" stroke={`url(#${id("brass")})`} strokeOpacity="0.45" strokeWidth="1.2" fill="none" />
      </g>
      <rect x="68" y="114" width="196" height="132" rx="7" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.62" filter={`url(#${id("sh")})`} />
      <rect x="64" y="110" width="196" height="132" rx="7" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeWidth="1.6" />
      <path d="M 66 240 L 140 178 H 184 L 258 240" fill={`url(#${id("cove")})`} stroke={`url(#${id("brass")})`} strokeOpacity="0.35" strokeWidth="1" />
      <path d="M 65 112 L 162 184 L 259 112" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.45" filter={`url(#${id("tsh")})`} />
      <path d="M 65 111 L 162 180 L 259 111 Z" fill={`url(#${id("vellum")})`} stroke={`url(#${id("brass")})`} strokeWidth="1.4" />
      <line x1="72" y1="112.5" x2="252" y2="112.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.45" strokeWidth="0.9" />
      <circle cx="162" cy="182" r="26" fill={`url(#${id("ember")})`} opacity="0.65" />
      <path d="M 162 158 C 175 158 184 166 184 179 C 185 191 175 201 163 202 C 150 202 140 193 140 180 C 139 167 149 158 162 158 Z" fill={`url(#${id("copper")})`} stroke={STUDIO_INSTRUMENT_COLORS.c13} strokeWidth="1.2" />
      <circle cx="162" cy="180" r="15.5" fill="none" stroke={STUDIO_INSTRUMENT_COLORS.c10} strokeOpacity="0.62" strokeWidth="1.3" />
      <circle cx="162" cy="180" r="12" fill={STUDIO_INSTRUMENT_COLORS.c79} stroke={STUDIO_INSTRUMENT_COLORS.c80} strokeWidth="0.9" />
      <polygon points="162,172 169,180 162,188 155,180" fill={STUDIO_INSTRUMENT_COLORS.c10} opacity="0.88" />
      <circle cx="156" cy="172" r="2.2" fill={STUDIO_INSTRUMENT_COLORS.c02} opacity="0.5" />
      <ellipse cx="250" cy="128" rx="28" ry="8" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.65" filter={`url(#${id("tsh")})`} />
      <path d="M 228 96 H 272 L 278 122 C 278 128 222 128 222 122 Z" fill={`url(#${id("cove")})`} stroke={`url(#${id("brass")})`} strokeWidth="1.4" />
      <path d="M 225 110 H 275 L 277 121 C 277 126 223 126 223 121 Z" fill={`url(#${id("copper")})`} opacity="0.45" />
      <path d="M 230 97 H 244 L 240 124 H 225 Z" fill={`url(#${id("glint")})`} />
      <rect x="236" y="84" width="28" height="12" rx="3" fill={`url(#${id("brassH")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1" />
      <line x1="239" y1="86" x2="261" y2="86" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.6" strokeWidth="0.8" />
      <g transform="translate(154 246) rotate(-14)">
        <path d="M -112 6 H 66 L 106 3 L 66 0 H -112 Z" fill={STUDIO_INSTRUMENT_COLORS.c22} opacity="0.65" filter={`url(#${id("tsh")})`} />
        <path d="M -114 -3.5 C -82 -7 24 -7.5 54 -5.5 V 5.5 C 24 7.5 -82 7 -114 3.5 Z" fill={`url(#${id("walnut")})`} stroke={`url(#${id("brass")})`} strokeWidth="1.1" />
        <line x1="-98" y1="-3" x2="46" y2="-3.5" stroke={STUDIO_INSTRUMENT_COLORS.c02} strokeOpacity="0.32" strokeWidth="1" />
        <path d="M -114 -3.5 C -121 -2.5 -124 -1 -124 0 C -124 1 -121 2.5 -114 3.5 Z" fill={`url(#${id("brass")})`} />
        <rect x="52" y="-6.5" width="16" height="13" rx="2" fill={`url(#${id("brassV")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1" />
        <path d="M 68 -5.5 C 80 -5.5 92 -3 108 0 C 92 3 80 5.5 68 5.5 Z" fill={`url(#${id("brass")})`} stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="0.9" />
        <path d="M 68 -5.5 C 80 -5.5 92 -3 108 0 H 68 Z" fill={STUDIO_INSTRUMENT_COLORS.c02} opacity="0.45" />
        <line x1="82" y1="0" x2="108" y2="0" stroke={STUDIO_INSTRUMENT_COLORS.c18} strokeWidth="1" />
        <circle cx="82" cy="0" r="1.8" fill={STUDIO_INSTRUMENT_COLORS.c16} />
      </g>
    </svg>
  );
}
