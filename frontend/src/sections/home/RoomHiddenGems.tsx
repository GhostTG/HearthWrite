import { useId, useMemo, type CSSProperties } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";
import { RoomTitleCover } from "./RoomTitleCover";
import { decodeTitle } from "./roomFormat";
import { useRoomWall } from "./roomWallContext";

type RoomHiddenGemsProps = {
  stories: CardDTO[];
};

type Geom = {
  W: number;
  H: number;
  boxH: number;
  G0: number;
  GW: number;
  RX: number;
  RY: number;
  SPR: number;
  GH: number;
  GB: number;
  MUL: number;
  CW: number;
  cols: number;
  rows: number;
  paneH: number;
  ring: number;
};

function windowGeom(phone: boolean, wall = false): Geom {
  const W = phone ? 358 : 764;
  const G0 = phone ? 26 : 34;
  const cols = phone ? 2 : 3;
  const rows = phone ? 4 : 3;
  /* Wall: taller panes so the larger cover and its title both fit. */
  const paneH = phone ? 236 : wall ? 282 : 214;
  const RY = phone ? 104 : 150;
  const ring = phone ? 12 : 16;
  const GW = W - 2 * G0;
  const RX = GW / 2;
  const SPR = G0 + RY;
  const MUL = phone ? 8 : 10;
  const CW = (GW - (cols - 1) * MUL) / cols;
  const GH = RY + MUL + paneH * rows + MUL * (rows - 1);
  const GB = G0 + GH;
  const H = GB + 18;
  /* The stone sill is drawn in the same SVG, under the bottom rail. */
  return { W, H, boxH: GB + 40, G0, GW, RX, RY, SPR, GH, GB, MUL, CW, cols, rows, paneH, ring };
}

/** Length class so long titles step down a size and wrap instead of clipping. */
function gemNameClass(title: string): string {
  const n = title.length;
  return n > 30 ? " hw-room-gems__name--xlong" : n > 18 ? " hw-room-gems__name--long" : "";
}

function arch(x0: number, x1: number, top: number, bot: number, spr: number): string {
  const rx = (x1 - x0) / 2;
  const ry = spr - top;
  return `M${x0} ${bot} V${spr} A${rx} ${ry} 0 0 1 ${x1} ${spr} V${bot} Z`;
}

function stars(seed: number, count: number) {
  let state = seed;
  const rnd = () => {
    state = (state * 16807) % 2147483647;
    return (state - 1) / 2147483646;
  };
  const scales = [0.6, 0.8, 1, 1, 1.4];
  return Array.from({ length: count }, (_, index) => ({
    id: `${seed}-${index}`,
    left: rnd() * 100,
    top: rnd() * 100,
    opacity: 0.25 + rnd() * 0.65,
    scale: scales[Math.floor(rnd() * scales.length)] ?? 1,
  }));
}

/**
 * Hidden Gems: a stone-surround arched window. Exactly eight panes
 * (two by four on the desk, two columns on the phone). Each real story
 * stands on a ledge; leftover panes stay empty night glass.
 */
export function RoomHiddenGems({ stories }: RoomHiddenGemsProps) {
  const titleId = useId();
  const uid = useId().replace(/:/g, "");
  const phone = usePhone();
  const wall = useRoomWall();
  const g = windowGeom(phone, wall);
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/?sort_by=hidden_gem");
  const real = useMemo(
    () => stories.filter((story) => story && !story.is_dummy && story.id > 0).slice(0, g.cols * g.rows),
    [stories, g.cols, g.rows],
  );
  const panes = Array.from({ length: g.cols * g.rows }, (_, index) => real[index] ?? null);
  const night = stars(5, phone ? 28 : 60);
  const far = stars(6, phone ? 14 : 26);

  const cx = g.W / 2;
  const id = (name: string) => `hwGem${name}${uid}`;
  const outer = arch(0, g.W, 0, g.H, g.SPR);
  const stoneInner = arch(g.ring, g.W - g.ring, g.ring, g.H, g.SPR);
  const woodInner = arch(g.G0, g.G0 + g.GW, g.G0, g.GB, g.SPR);

  const voussoirs: string[] = [];
  for (let k = 0; k < 15; k += 1) {
    const a = ((180 - (k * 180) / 14) * Math.PI) / 180;
    const x1 = cx + (g.RX + g.G0) * Math.cos(a);
    const y1 = g.SPR - (g.RY + g.G0) * Math.sin(a);
    const x2 = cx + (g.RX + g.G0 - g.ring) * Math.cos(a);
    const y2 = g.SPR - (g.RY + g.G0 - g.ring) * Math.sin(a);
    voussoirs.push(
      `M${x1.toFixed(1)} ${y1.toFixed(1)} L${x2.toFixed(1)} ${y2.toFixed(1)}`,
    );
  }

  const quoins: Array<{ x: number; y: number; w: number; h: number }> = [];
  let qy = g.SPR;
  let qi = 0;
  while (qy < g.H) {
    const hgt = Math.min(58, g.H - qy);
    const wid = qi % 2 ? g.ring + 6 : g.ring;
    quoins.push({ x: 0, y: qy, w: wid, h: hgt });
    quoins.push({ x: g.W - wid, y: qy, w: wid, h: hgt });
    qy += hgt;
    qi += 1;
  }

  const spokes = [22.5, 45, 67.5, 90, 112.5, 135, 157.5].map((deg) => {
    const a = (deg * Math.PI) / 180;
    const x2 = cx + g.RX * 1.2 * Math.cos(a);
    const y2 = g.SPR - g.RY * 1.2 * Math.sin(a);
    return `M${cx} ${g.SPR} L${x2.toFixed(1)} ${y2.toFixed(1)}`;
  });

  const vbars = Array.from({ length: g.cols - 1 }, (_, k) => g.G0 + g.CW * (k + 1) + g.MUL * k);
  const hbars = [g.SPR, ...Array.from({ length: g.rows - 1 }, (_, r) => g.SPR + g.MUL + g.paneH * (r + 1) + g.MUL * r)];

  const glassStyle = {
    left: `${(g.G0 / g.W) * 100}%`,
    top: `${(g.G0 / g.boxH) * 100}%`,
    width: `${(g.GW / g.W) * 100}%`,
    height: `${(g.GH / g.boxH) * 100}%`,
    borderRadius: `${(g.RX / g.GW) * 100}% ${(g.RX / g.GW) * 100}% 0 0 / ${(g.RY / g.GH) * 100}% ${(g.RY / g.GH) * 100}% 0 0`,
  } as CSSProperties;

  const paneStyle = {
    left: `${(g.G0 / g.W) * 100}%`,
    width: `${(g.GW / g.W) * 100}%`,
    top: `${((g.SPR + g.MUL + 2) / g.boxH) * 100}%`,
    height: `${((g.rows * g.paneH + (g.rows - 1) * g.MUL) / g.boxH) * 100}%`,
    columnGap: `${(g.MUL / g.GW) * 100}%`,
    rowGap: `${(g.MUL / g.GW) * 100}%`,
    gridTemplateColumns: `repeat(${g.cols}, minmax(0, 1fr))`,
    gridTemplateRows: `repeat(${g.rows}, minmax(0, 1fr))`,
  } as CSSProperties;

  const spill: string[] = [];
  for (let row = 0; row < 2; row += 1) {
    for (let c = 0; c < g.cols; c += 1) {
      const pw = g.GW / g.cols;
      const x0 = g.G0 + 14 + c * pw - row * pw * 0.4;
      const y0 = 8 + row * 70;
      spill.push(
        `M${x0.toFixed(0)} ${y0} L${(x0 + pw * 0.9).toFixed(0)} ${y0} L${(x0 + pw * 0.67).toFixed(0)} ${y0 + 62} L${(x0 - pw * 0.23).toFixed(0)} ${y0 + 62} Z`,
      );
    }
  }

  return (
    <section className="hw-room-gems hw-room-gems--covers" data-hw-section="home.gems" aria-labelledby={titleId}>
      <header className="hw-room-gems__head">
        <div>
          <p className="hw-room-kicker">Quiet quality</p>
          <h2 id={titleId} className="hw-room-title">
            Hidden Gems
          </h2>
          <p className="hw-room-sub">{wall ? "Nine quiet ones" : `${phone ? "Eight" : "Nine"} quiet ones, one in every pane`}</p>
        </div>
        <a className="hw-room-viewall" href={exploreUrl}>
          View all
        </a>
      </header>

      <div className="hw-room-gems__window">
        <div className="hw-room-gems__frame" style={{ aspectRatio: `${g.W} / ${g.boxH}` }}>
          <div className="hw-room-gems__glass" style={glassStyle}>
            {night.map((star) => (
              <i
                key={star.id}
                className="hw-room-gems__star"
                style={{ left: `${star.left}%`, top: `${star.top * 0.36}%`, opacity: star.opacity, transform: `scale(${star.scale})` }}
              />
            ))}
            {far.map((star) => (
              <i
                key={star.id}
                className="hw-room-gems__star"
                style={{ left: `${star.left}%`, top: `${18 + star.top * 0.7}%`, opacity: star.opacity, transform: `scale(${star.scale})` }}
              />
            ))}
            <svg className="hw-room-gems__moon" viewBox="0 0 220 220" aria-hidden="true">
              <defs>
                <radialGradient id={id("halo")}>
                  <stop offset="0" stopColor="var(--hw-room-paper)" stopOpacity="0.4" />
                  <stop offset="0.4" stopColor="var(--hw-room-shaft-col)" stopOpacity="0.12" />
                  <stop offset="1" stopColor="var(--hw-room-shaft-col)" stopOpacity="0" />
                </radialGradient>
                <mask id={id("moon")}>
                  <rect width="220" height="220" fill="var(--hw-room-paper)" />
                  <circle cx="124" cy="102" r="24" fill="var(--hw-room-near)" />
                </mask>
              </defs>
              <circle cx="110" cy="110" r="100" fill={`url(#${id("halo")})`} />
              <circle cx="110" cy="110" r="26" fill="var(--hw-room-paper)" mask={`url(#${id("moon")})`} />
            </svg>
            <svg className="hw-room-gems__hills" viewBox="0 0 672 140" preserveAspectRatio="none" aria-hidden="true">
              <path d="M0 70 C80 40 150 64 230 46 C320 28 380 60 470 40 C560 22 620 48 672 36 V140 H0 Z" fill="var(--hw-room-hill1)" opacity="0.9" />
              <path d="M0 100 C90 82 170 100 260 88 C360 74 430 98 520 86 C590 78 640 92 672 86 V140 H0 Z" fill="var(--hw-room-hill2)" />
            </svg>
            <svg className="hw-room-gems__beams" viewBox={`0 0 ${g.GW} ${g.GH}`} preserveAspectRatio="none" aria-hidden="true">
              <defs>
                <linearGradient id={id("beam")} x1="1" y1="0" x2="0" y2="1">
                  <stop offset="0" stopColor="var(--hw-room-shaft-col)" stopOpacity="0.16" />
                  <stop offset="1" stopColor="var(--hw-room-shaft-col)" stopOpacity="0" />
                </linearGradient>
                <filter id={id("beamBlur")}>
                  <feGaussianBlur stdDeviation="16" />
                </filter>
              </defs>
              <path d={`M${(g.GW * 0.65).toFixed(0)} 40 L${(g.GW * 0.77).toFixed(0)} 40 L${(g.GW * 0.36).toFixed(0)} ${g.GH} L${(g.GW * 0.09).toFixed(0)} ${g.GH} Z`} fill={`url(#${id("beam")})`} filter={`url(#${id("beamBlur")})`} />
              <path d={`M${(g.GW * 0.74).toFixed(0)} 40 L${(g.GW * 0.8).toFixed(0)} 40 L${(g.GW * 0.6).toFixed(0)} ${g.GH} L${(g.GW * 0.48).toFixed(0)} ${g.GH} Z`} fill={`url(#${id("beam")})`} filter={`url(#${id("beamBlur")})`} opacity="0.6" />
            </svg>
            <span className="hw-room-gems__glass-inset" aria-hidden="true" />
          </div>

          <div className="hw-room-gems__panes" style={paneStyle}>
            {panes.map((story, index) =>
              story ? (
                <article key={story.id} className="hw-room-gems__pane">
                  <a className="hw-room-gems__book" href={story.url} aria-label={decodeTitle(story.title)}>
                    {story.cover ? (
                      <img src={story.cover} alt="" width={120} height={180} />
                    ) : (
                      <RoomTitleCover title={story.title} genre={story.genre} />
                    )}
                  </a>
                  <span className="hw-room-gems__stand" aria-hidden="true" />
                  <div className="hw-room-gems__cap">
                    <h3 className={`hw-room-gems__name${gemNameClass(decodeTitle(story.title))}`}>{decodeTitle(story.title)}</h3>
                  </div>
                </article>
              ) : (
                <div key={`glass-${index}`} className="hw-room-gems__pane hw-room-gems__pane--glass" aria-hidden="true" />
              ),
            )}
          </div>

          <svg className="hw-room-gems__svg" viewBox={`0 0 ${g.W} ${g.boxH}`} preserveAspectRatio="none" aria-hidden="true">
            <defs>
              <linearGradient id={id("stone")} x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stopColor="var(--hw-room-stone-a)" />
                <stop offset="1" stopColor="var(--hw-room-stone-b)" />
              </linearGradient>
              <filter id={id("stoneN")} x="0" y="0" width="100%" height="100%">
                <feTurbulence type="fractalNoise" baseFrequency="0.055" numOctaves="4" seed="8" />
                <feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 1.3 -0.42" />
              </filter>
              <linearGradient id={id("wood")} x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stopColor="var(--hw-room-near)" />
                <stop offset="0.12" stopColor="var(--hw-room-wood)" />
                <stop offset="0.5" stopColor="var(--hw-room-desk-top)" />
                <stop offset="0.88" stopColor="var(--hw-room-wood)" />
                <stop offset="1" stopColor="var(--hw-room-near)" />
              </linearGradient>
              <linearGradient id={id("mullion")} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stopColor="var(--hw-room-wood)" />
                <stop offset="1" stopColor="var(--hw-room-near)" />
              </linearGradient>
              <linearGradient id={id("bar")} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stopColor="var(--hw-room-wood-hi)" />
                <stop offset="0.3" stopColor="var(--hw-room-wood)" />
                <stop offset="1" stopColor="var(--hw-room-near)" />
              </linearGradient>
              <linearGradient id={id("vert")} x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stopColor="var(--hw-room-near)" />
                <stop offset="0.5" stopColor="var(--hw-room-wood)" />
                <stop offset="1" stopColor="var(--hw-room-desk-body)" />
              </linearGradient>
              <filter id={id("shadow")}>
                <feGaussianBlur stdDeviation="6" />
              </filter>
              <mask id={id("ring")}>
                <path d={outer} fill="var(--hw-room-paper)" />
                <path d={stoneInner} fill="var(--hw-room-near)" />
              </mask>
              <mask id={id("woodM")}>
                <path d={stoneInner} fill="var(--hw-room-paper)" />
                <path d={woodInner} fill="var(--hw-room-near)" />
              </mask>
              <linearGradient id={id("sillTop")} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stopColor="var(--hw-room-stone-a)" />
                <stop offset="1" stopColor="var(--hw-room-stone-edge)" />
              </linearGradient>
              <mask id={id("glassM")}>
                <path d={woodInner} fill="var(--hw-room-paper)" />
              </mask>
            </defs>
            <g mask={`url(#${id("ring")})`}>
              <rect width={g.W} height={g.H} fill={`url(#${id("stone")})`} />
              <rect width={g.W} height={g.H} filter={`url(#${id("stoneN")})`} opacity="0.7" />
              {voussoirs.map((d) => (
                <path key={d} d={d} stroke="var(--hw-room-near)" strokeWidth="2.2" />
              ))}
              <path d={outer} fill="none" stroke="var(--hw-room-stone-edge)" strokeWidth="2" opacity="0.35" />
            </g>
            <path d={`M${cx - 26} 0 L${cx + 26} 0 L${cx + 20} 30 L${cx - 20} 30 Z`} fill={`url(#${id("stone")})`} stroke="var(--hw-room-near)" strokeWidth="1.5" />
            <path d={`M${cx - 26} 1 L${cx + 26} 1`} stroke="var(--hw-room-stone-edge)" strokeWidth="1.5" opacity="0.7" />
            {quoins.map((block) => (
              <g key={`${block.x}-${block.y}`}>
                <rect x={block.x} y={block.y} width={block.w} height={block.h} fill={`url(#${id("stone")})`} />
                <rect x={block.x} y={block.y} width={block.w} height={block.h} filter={`url(#${id("stoneN")})`} opacity="0.6" />
                <path d={`M${block.x} ${block.y + 0.5} H${block.x + block.w}`} stroke="var(--hw-room-near)" strokeWidth="2" />
              </g>
            ))}
            <g mask={`url(#${id("woodM")})`}>
              <rect width={g.W} height={g.H} fill={`url(#${id("wood")})`} />
            </g>
            <path d={stoneInner} fill="none" stroke="var(--hw-room-near)" strokeWidth="2" />
            <path d={arch(g.G0 - 4, g.G0 + g.GW + 4, g.G0 - 4, g.GB, g.SPR)} fill="none" stroke="var(--hw-room-lamp-hi)" strokeWidth="1.2" opacity="0.35" />
            <g mask={`url(#${id("glassM")})`}>
              <path d={woodInner} fill="none" stroke="var(--hw-room-near)" strokeWidth="22" filter={`url(#${id("shadow")})`} />
              {spokes.map((d) => (
                <path key={d} d={d} stroke={`url(#${id("mullion")})`} strokeWidth="7" />
              ))}
              <path d={`M${(cx - g.RX * 0.27).toFixed(0)} ${g.SPR} A${(g.RX * 0.27).toFixed(0)} ${(g.RY * 0.28).toFixed(0)} 0 0 1 ${(cx + g.RX * 0.27).toFixed(0)} ${g.SPR}`} fill="none" stroke={`url(#${id("mullion")})`} strokeWidth="8" />
              <path d={`M${cx - 34} ${g.SPR} A34 22 0 0 1 ${cx + 34} ${g.SPR} Z`} fill={`url(#${id("bar")})`} />
              {hbars.map((yy, index) => (
                <rect key={`h-${yy}`} x={g.G0} y={yy} width={g.GW} height={g.MUL + (index === 0 ? 2 : 0)} fill={`url(#${id("bar")})`} />
              ))}
              {vbars.map((x) => (
                <rect key={`v-${x}`} x={x} y={g.SPR} width={g.MUL} height={g.GB - g.SPR} fill={`url(#${id("vert")})`} />
              ))}
            </g>
            <g className="hw-room-gems__svgsill">
              <rect x={-8} y={g.GB + 34} width={g.W + 16} height={8} fill="var(--hw-room-near)" opacity="0.6" filter={`url(#${id("shadow")})`} />
              <path d={`M${g.ring - 2} ${g.GB + 10} H${g.W - g.ring + 2} L${g.W + 10} ${g.GB + 19} H-10 Z`} fill={`url(#${id("sillTop")})`} />
              <rect x={-10} y={g.GB + 19} width={g.W + 20} height={18} fill={`url(#${id("stone")})`} />
              <rect x={-10} y={g.GB + 19} width={g.W + 20} height={18} filter={`url(#${id("stoneN")})`} opacity="0.55" />
              {Array.from({ length: 7 }, (_, k) => (
                <path key={`sj-${k}`} d={`M${((g.W / 8) * (k + 1)).toFixed(0)} ${g.GB + 20} V${g.GB + 36}`} stroke="var(--hw-room-near)" strokeWidth="1.2" opacity="0.35" />
              ))}
              <path d={`M-10 ${g.GB + 19.5} H${g.W + 10}`} stroke="var(--hw-room-stone-edge)" strokeWidth="1.4" opacity="0.9" />
              <path d={`M${g.ring - 2} ${g.GB + 10.5} H${g.W - g.ring + 2}`} stroke="var(--hw-room-near)" strokeWidth="1.6" opacity="0.7" />
              <path d={`M-10 ${g.GB + 36.5} H${g.W + 10}`} stroke="var(--hw-room-near)" strokeWidth="2" />
            </g>
          </svg>
        </div>

        <div className="hw-room-gems__sill" aria-hidden="true">
          <span className="hw-room-gems__sill-lip" />
          <span className="hw-room-gems__sill-body" />
        </div>
        <svg className="hw-room-gems__spill" viewBox={`0 0 ${g.W} 200`} preserveAspectRatio="none" aria-hidden="true">
          <defs>
            <filter id={id("spill")}>
              <feGaussianBlur stdDeviation="5" />
            </filter>
            <linearGradient id={id("spillFade")} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stopColor="var(--hw-room-paper)" />
              <stop offset="1" stopColor="var(--hw-room-near)" />
            </linearGradient>
            <mask id={id("spillM")}>
              <rect width={g.W} height="200" fill={`url(#${id("spillFade")})`} />
            </mask>
          </defs>
          <g filter={`url(#${id("spill")})`} mask={`url(#${id("spillM")})`}>
            {spill.map((d, index) => (
              <path key={d} d={d} fill="var(--hw-room-shaft-col)" opacity={index < g.cols ? 0.22 : 0.12} />
            ))}
          </g>
        </svg>
      </div>
    </section>
  );
}
