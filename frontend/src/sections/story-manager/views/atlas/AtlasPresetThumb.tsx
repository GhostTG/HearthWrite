import { memo } from "react";
import type { WorldSetting } from "./mapModel";
import type { Preset } from "./presets";

/**
 * Lightweight zero-canvas SVG preview thumbnails for the New Atlas Map picker.
 * Replaces 6 live `<AtlasCanvas preview />` instances (eliminating canvas allocations,
 * worker launches, and 4–7.6 MB spritesheet downloads on picker open).
 */
export const AtlasPresetThumb = memo(function AtlasPresetThumb({
  preset,
  setting,
}: {
  preset: Preset;
  setting: WorldSetting;
}) {
  const accent =
    setting === "scifi"
      ? "var(--info)"
      : setting === "post_apoc"
        ? "var(--gold)"
        : setting === "historical"
          ? "var(--clink)"
          : "var(--cbtn)";

  const secondary =
    setting === "scifi"
      ? "var(--cbtn)"
      : setting === "contemporary"
        ? "var(--muted)"
        : "var(--ok)";

  return (
    <svg
      className="atlas-preset-svg"
      viewBox="0 0 160 100"
      width="160"
      height="100"
      fill="none"
      aria-hidden="true"
    >
      <rect x="0" y="0" width="160" height="100" fill="var(--well)" />
      {preset === "world" ? (
        <>
          <rect x="0" y="0" width="160" height="100" fill="var(--info)" opacity="0.14" />
          <path
            d="M14 26 Q34 12 62 20 Q78 28 70 50 Q58 72 30 68 Q12 56 14 26 Z"
            fill="var(--surface)"
            stroke="var(--cline)"
            strokeWidth="1.6"
          />
          <path
            d="M88 22 Q116 14 142 30 Q148 58 124 76 Q98 80 88 54 Z"
            fill="var(--surface)"
            stroke="var(--cline)"
            strokeWidth="1.6"
          />
          <path d="M26 42 L34 32 L42 42 M38 42 L46 30 L54 42" stroke="var(--muted)" strokeWidth="1.4" strokeLinecap="round" strokeLinejoin="round" />
          <path d="M106 46 Q116 54 126 48" stroke={secondary} strokeWidth="1.4" strokeLinecap="round" />
          <path d="M44 50 Q80 34 114 54" stroke={accent} strokeWidth="1.8" strokeDasharray="4 3" />
          <circle cx="44" cy="50" r="4" fill={accent} stroke="var(--surface)" strokeWidth="1.4" />
          <circle cx="114" cy="54" r="4" fill="var(--gold)" stroke="var(--surface)" strokeWidth="1.4" />
          <path d="M140 12 L142.5 18 L148.5 20.5 L142.5 23 L140 29 L137.5 23 L131.5 20.5 L137.5 18 Z" fill="var(--gold)" opacity="0.78" />
        </>
      ) : preset === "city" ? (
        <>
          <path d="M0 74 Q54 64 108 78 T160 70 L160 100 L0 100 Z" fill="var(--info)" opacity="0.22" />
          <path d="M16 18 H144 M18 40 H142 M14 60 H146 M44 8 V74 M84 8 V76 M120 10 V72" stroke="var(--cline)" strokeWidth="2.2" />
          <rect x="22" y="22" width="16" height="12" rx="1.5" fill={accent} opacity="0.72" />
          <rect x="52" y="20" width="24" height="14" rx="1.5" fill="var(--gold)" opacity="0.58" />
          <rect x="92" y="22" width="20" height="13" rx="1.5" fill="var(--surface)" stroke="var(--cline)" />
          <rect x="126" y="22" width="16" height="12" rx="1.5" fill={secondary} opacity="0.5" />
          <rect x="50" y="45" width="26" height="11" rx="1.5" fill="var(--surface)" stroke="var(--cline)" />
          <rect x="92" y="45" width="22" height="11" rx="1.5" fill={accent} opacity="0.52" />
          <circle cx="84" cy="40" r="6" fill="var(--surface)" stroke={accent} strokeWidth="2" />
        </>
      ) : preset === "floorplan" ? (
        <>
          <rect x="20" y="14" width="120" height="72" rx="3" fill="var(--surface)" stroke="var(--muted)" strokeWidth="2" />
          <path d="M68 14 V86 M68 50 H140 M20 54 H58" stroke="var(--muted)" strokeWidth="1.8" />
          <path d="M58 54 A10 10 0 0 1 68 44" stroke={accent} strokeWidth="1.4" strokeDasharray="2 2" />
          <rect x="28" y="22" width="28" height="20" rx="2" fill="var(--gold)" opacity="0.32" />
          <rect x="78" y="22" width="52" height="20" rx="2" fill={accent} opacity="0.22" />
          <rect x="78" y="58" width="24" height="18" rx="2" fill="var(--info)" opacity="0.25" />
          <circle cx="104" cy="32" r="4" fill={accent} />
          <circle cx="42" cy="70" r="3.5" fill="var(--gold)" />
        </>
      ) : preset === "dungeon" ? (
        <>
          <path
            d="M24 32 Q42 14 70 24 T122 22 Q144 34 134 62 Q116 84 82 76 T30 74 Q14 58 24 32 Z"
            fill="var(--surface)"
            stroke="var(--cline)"
            strokeWidth="2"
          />
          <circle cx="48" cy="48" r="14" fill="var(--well)" stroke="var(--cline)" strokeWidth="1.4" />
          <circle cx="110" cy="48" r="16" fill="var(--well)" stroke="var(--cline)" strokeWidth="1.4" />
          <path d="M62 48 H94" stroke="var(--muted)" strokeWidth="5" strokeLinecap="round" />
          <path d="M48 48 H110" stroke={accent} strokeWidth="1.6" strokeDasharray="3 3" />
          <circle cx="48" cy="48" r="4" fill="var(--gold)" />
          <circle cx="110" cy="48" r="4.5" fill={accent} />
        </>
      ) : preset === "planet" ? (
        <>
          <circle cx="80" cy="50" r="34" fill="var(--info)" opacity="0.24" stroke="var(--cline)" strokeWidth="1.6" />
          <path d="M56 34 Q72 24 92 34 Q100 44 88 58 Q72 64 58 50 Z" fill={secondary} opacity="0.55" />
          <path d="M94 56 Q106 54 108 66 Q98 76 86 70 Z" fill="var(--gold)" opacity="0.5" />
          <ellipse cx="80" cy="50" rx="52" ry="13" transform="rotate(-16 80 50)" stroke={accent} strokeWidth="1.5" opacity="0.7" />
          <circle cx="126" cy="37" r="3.5" fill="var(--gold)" />
        </>
      ) : preset === "orbital" ? (
        <>
          <ellipse cx="80" cy="50" rx="64" ry="29" stroke="var(--cline)" strokeWidth="1.2" />
          <ellipse cx="80" cy="50" rx="44" ry="20" stroke="var(--cline)" strokeWidth="1.2" strokeDasharray="3 3" />
          <ellipse cx="80" cy="50" rx="24" ry="11" stroke="var(--cline)" strokeWidth="1.1" />
          <circle cx="80" cy="50" r="10" fill="var(--gold)" opacity="0.9" />
          <circle cx="122" cy="43" r="5" fill="var(--info)" />
          <circle cx="38" cy="60" r="4" fill={accent} />
          <circle cx="102" cy="24" r="3" fill={secondary} />
          <circle cx="24" cy="24" r="1.5" fill="var(--muted)" />
          <circle cx="142" cy="78" r="1.5" fill="var(--muted)" />
          <circle cx="136" cy="18" r="1.2" fill="var(--muted)" />
        </>
      ) : (
        <>
          <rect x="26" y="16" width="108" height="68" rx="6" fill="var(--surface)" stroke="var(--gold)" strokeWidth="1.8" strokeDasharray="5 4" />
          <path d="M80 62 V36 M68 48 L80 36 L92 48" stroke={accent} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
        </>
      )}
    </svg>
  );
});
