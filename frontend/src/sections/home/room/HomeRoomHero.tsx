import type { MouseEvent } from "react";
import { StoryBook } from "../../../components/StoryBook";
import { Button } from "../../../primitives/Button";
import { hwBootUrl } from "../../../lib/siteHref";
import { usePhone } from "../../../phone";
import type { ContinueDTO, PromptDTO, ReadingRitualDTO } from "../../../types/home";
import { bindHomeRoomHero, type HomeRoomHeroProps } from "./homeRoomRegistry";
import "./home-room.css";

const { RoomScene } = await import("../../../visual/room/RoomScene");

const GREETING = {
  day: {
    title: "Good morning.",
    sub: "The window is open, and your story is waiting on the desk.",
    phone: "Your story is waiting on the desk.",
  },
  dusk: {
    title: "Good evening.",
    sub: "The lamp is lit, and your story is waiting on the desk.",
    phone: "The lamp is lit. Your story is waiting.",
  },
  night: {
    title: "Still up?",
    sub: "The fire is low, and your story is waiting on the desk.",
    phone: "The fire is low. Your story is waiting.",
  },
} as const;

function sceneTime(): keyof typeof GREETING {
  const raw = document.documentElement.getAttribute("data-hw-time");
  if (raw === "day" || raw === "dusk" || raw === "night") return raw;
  return "dusk";
}

/** A real in-progress story. Featured slides are not a stand-in book. */
function continueOnDesk(items: ContinueDTO[], one?: ContinueDTO | null): ContinueDTO | null {
  const queue = items.length ? items : one ? [one] : [];
  for (const item of queue) {
    if (!item || item.is_dummy || !item.id || item.id <= 0) continue;
    if (!item.title?.trim()) continue;
    if (item.progress > 0 || Boolean(item.last_chapter?.trim())) return item;
  }
  return null;
}

function weekMarks(ritual: ReadingRitualDTO | null | undefined, days: number): number[] {
  if (ritual?.week_marks?.length === 7) return ritual.week_marks.map((mark) => (mark ? 1 : 0));
  return Array.from({ length: 7 }, (_, index) => (index < Math.min(7, Math.max(0, days)) ? 1 : 0));
}

/**
 * Same seams as the built scene (`floorboards`, n=18): boards run away from
 * vanishing point 720. Extended below y 900 so the side bands stay continuous.
 * Drawn only in the bleed, behind the scene, so furniture covers them.
 */
function floorboardPath(): string {
  const vx = 720;
  const y0 = 690;
  const yScene = 900;
  const yEnd = 1300;
  const step = (1440 / 18) * 0.55;
  const span = yScene - y0;
  let d = "";
  for (let i = -18; i <= 18; i += 1) {
    const xScene = vx + i * step;
    const x0 = vx + (xScene - vx) * 0.38;
    const xEnd = xScene + (xScene - x0) * ((yEnd - yScene) / span);
    d += `M${x0.toFixed(0)} ${y0}L${xEnd.toFixed(0)} ${yEnd}`;
  }
  return d;
}

const FLOORBOARDS = floorboardPath();
/** One tile per scene width. Overlapping tiles double the soft-light grain into a vertical band. */
const BLEED_TILES = [-2880, -1440, 0, 1440, 2880];

/**
 * One soft ember lump for every coal: a smooth blob, two gentle facet planes,
 * and a warm core. Shared outline so the seven sit at one size on one baseline.
 */
const COAL_RIM = "M32 11C46 8 57 16 59 28C61 39 52 48 38 50C24 52 10 45 8 33C6 21 15 12 32 11Z";
const COAL_HI = "M14 32C16 16 32 12 50 22C44 30 30 36 18 34C14 33 12 33 14 32Z";
const COAL_LO = "M16 38C28 34 46 36 54 44C46 52 28 54 16 48C10 44 10 40 16 38Z";
const COAL_CORE = "M28 20C36 18 43 24 41 31C39 36 32 38 26 34C20 30 21 22 28 20Z";
const COAL_CLIP = "translate(33 31) scale(0.88) translate(-33 -31)";

/**
 * Wall, wallpaper, wainscot, floor, and light in the scene's own 1440×900
 * space, drawn past the viewBox so the sides match the built art. The frame
 * scales uniformly; this layer does not stretch the props.
 */
function RoomBleed() {
  return (
    <div className="hw-home-room__bleed" aria-hidden="true">
      <svg className="hw-home-room__bleed-art" viewBox="-2000 0 5440 1300" preserveAspectRatio="none">
        <defs>
          <linearGradient id="hw-home-bleed-wall" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="900">
            <stop offset="0" stopColor="var(--hw-room-wall-a)" />
            <stop offset="1" stopColor="var(--hw-room-wall-b)" />
          </linearGradient>
          <linearGradient id="hw-home-bleed-floor" gradientUnits="userSpaceOnUse" x1="0" y1="690" x2="0" y2="1300">
            <stop offset="0" stopColor="var(--hw-room-floor-a)" />
            <stop offset="0.42" stopColor="var(--hw-room-floor-b)" />
            <stop offset="1" stopColor="var(--hw-room-floor-b)" />
          </linearGradient>
          <pattern id="hw-home-bleed-pat" width="56" height="56" patternUnits="userSpaceOnUse">
            <g fill="none" stroke="var(--hw-room-pat)" strokeWidth="1" style={{ opacity: "var(--hw-pat-o)" }}>
              <path d="M28 2 L54 28 L28 54 L2 28Z" />
              <circle cx="28" cy="28" r="2" fill="var(--hw-room-pat)" />
              <path d="M0 0 L8 0 M0 0 L0 8 M56 0 L48 0 M56 0 L56 8 M0 56 L8 56 M0 56 L0 48 M56 56 L48 56 M56 56 L56 48" />
            </g>
          </pattern>
          <linearGradient id="hw-home-bleed-day" gradientUnits="userSpaceOnUse" x1="1440" y1="0" x2="0" y2="900">
            <stop offset="0" stopColor="var(--hw-room-topf-col)" stopOpacity="0.5" />
            <stop offset="1" stopColor="var(--hw-room-topf-col)" stopOpacity="0" />
          </linearGradient>
          <linearGradient id="hw-home-bleed-top" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="170">
            <stop offset="0" stopColor="var(--hw-room-topf-col)" />
            <stop offset="1" stopColor="var(--hw-room-topf-col)" stopOpacity="0" />
          </linearGradient>
          <radialGradient id="hw-home-bleed-fire" cx="50%" cy="50%" r="50%">
            <stop offset="0" stopColor="var(--hw-room-fg0)" stopOpacity="0.42" />
            <stop offset="0.35" stopColor="var(--hw-room-fg1)" stopOpacity="0.2" />
            <stop offset="1" stopColor="var(--hw-room-fg1)" stopOpacity="0" />
          </radialGradient>
          <radialGradient id="hw-home-bleed-lamp" cx="50%" cy="50%" r="50%">
            <stop offset="0" stopColor="var(--hw-room-glow)" stopOpacity="0.34" />
            <stop offset="0.5" stopColor="var(--hw-room-glow)" stopOpacity="0.1" />
            <stop offset="1" stopColor="var(--hw-room-glow)" stopOpacity="0" />
          </radialGradient>
          <radialGradient
            id="hw-home-bleed-vig"
            gradientUnits="userSpaceOnUse"
            cx="720"
            cy="414"
            r="702"
            gradientTransform="translate(720 414) scale(1.6 1) translate(-720 -414)"
          >
            <stop offset="0.45" stopColor="black" stopOpacity="0" />
            <stop offset="1" stopColor="var(--hw-room-vig-col)" />
          </radialGradient>
        </defs>
        <rect x="-2000" y="0" width="5440" height="900" fill="url(#hw-home-bleed-wall)" />
        <rect x="-2000" y="0" width="5440" height="690" fill="url(#hw-home-bleed-pat)" />
        {BLEED_TILES.map((x) => (
          <rect
            key={`plaster-${x}`}
            x={x}
            y="0"
            width="1440"
            height="690"
            filter="url(#hw-f-plaster)"
            style={{ mixBlendMode: "soft-light", opacity: 0.5 }}
          />
        ))}
        <rect
          x="-2000"
          y="672"
          width="5440"
          height="18"
          fill="color-mix(in srgb, var(--hw-room-wall-b), var(--hw-room-near) 35%)"
        />
        <rect x="-2000" y="672" width="5440" height="1.5" fill="var(--hw-room-wood-hi)" opacity="0.35" />
        <rect x="-2000" y="690" width="5440" height="610" fill="url(#hw-home-bleed-floor)" />
        {BLEED_TILES.map((x) => (
          <rect
            key={`wood-${x}`}
            x={x}
            y="690"
            width="1440"
            height="210"
            filter="url(#hw-f-wood)"
            style={{ mixBlendMode: "soft-light", opacity: 0.45 }}
          />
        ))}
        {BLEED_TILES.map((x) => (
          <rect
            key={`wood-ext-${x}`}
            x={x}
            y="900"
            width="1440"
            height="400"
            filter="url(#hw-f-wood)"
            style={{ mixBlendMode: "soft-light", opacity: 0.45 }}
          />
        ))}
        <g aria-hidden="true">
          <ellipse cx="262" cy="842" rx="330" ry="66" fill="color-mix(in srgb, var(--hw-room-floor-a), var(--hw-room-fg1) 40%)" />
          <ellipse cx="262" cy="842" rx="304" ry="61" fill="none" stroke="var(--hw-room-glow)" strokeWidth="2.2" opacity="0.45" />
          <ellipse cx="262" cy="842" rx="264" ry="53" fill="none" stroke="var(--hw-room-fg1)" strokeWidth="1.2" opacity="0.45" />
          <ellipse cx="262" cy="842" rx="205" ry="41" fill="none" stroke="var(--hw-room-glow)" strokeWidth="2.2" opacity="0.4" />
          <ellipse cx="262" cy="842" rx="132" ry="26" fill="none" stroke="var(--hw-room-fg1)" strokeWidth="1.2" opacity="0.4" />
        </g>
        <path d={FLOORBOARDS} fill="none" stroke="var(--hw-room-near)" strokeWidth="1.4" opacity="0.5" />
        <rect
          x="-2000"
          y="0"
          width="5440"
          height="900"
          fill="url(#hw-home-bleed-day)"
          style={{ mixBlendMode: "soft-light", opacity: "min(1, var(--hw-sun))" }}
        />
        <g style={{ mixBlendMode: "screen" }}>
          <ellipse cx="230" cy="640" rx="560" ry="420" fill="url(#hw-home-bleed-fire)" style={{ opacity: "min(1, var(--hw-fire))" }} />
          <ellipse cx="870" cy="330" rx="520" ry="420" fill="url(#hw-home-bleed-lamp)" style={{ opacity: "min(1, var(--hw-lamp))" }} />
        </g>
        <rect x="-2000" y="0" width="5440" height="1300" fill="url(#hw-home-bleed-vig)" style={{ opacity: "var(--hw-vig-o)" }} />
        <rect x="-2000" y="0" width="5440" height="170" fill="url(#hw-home-bleed-top)" style={{ opacity: "var(--hw-topf-o)" }} />
        <rect
          x="-2000"
          y="0"
          width="5440"
          height="1300"
          fill="var(--hw-room-sky1)"
          style={{ mixBlendMode: "multiply", opacity: "calc(var(--hw-stars) * 0.1)" }}
        />
      </svg>
    </div>
  );
}

function DeskBook({ book }: { book: ContinueDTO }) {
  return (
    <div className="hw-home-room__book">
      <StoryBook title={book.title} url={book.url || "#"} cover={book.cover} ctaLabel="Continue" />
    </div>
  );
}
function scrollToShelves(event: MouseEvent<HTMLButtonElement>) {
  event.preventDefault();
  const shelves = document.querySelector(".hw-home-popular");
  if (shelves instanceof HTMLElement) shelves.scrollIntoView({ behavior: "smooth", block: "start" });
}

function PromptNote({
  prompt,
  flow = false,
}: {
  prompt: PromptDTO;
  flow?: boolean;
}) {
  const title = prompt.has_active && prompt.title?.trim() ? prompt.title.trim() : "This week's invitation";
  const excerpt = prompt.has_active
    ? prompt.excerpt?.trim() || ""
    : "A new Weekly Prompt will appear here soon.";
  const timeLeft = prompt.has_active ? prompt.time_remaining?.trim() || "" : "";
  const body = excerpt || timeLeft;
  /* Second rule only when something sits between it and the title rule. */
  const timeRule = Boolean(excerpt && timeLeft);
  const href = prompt.url || hwBootUrl("arenaUrl", "/writing-arena/");
  return (
    <aside
      className={`hw-home-room__prompt${flow ? " hw-home-room__prompt--flow" : ""}`}
      aria-label="Weekly prompt"
      data-hw-reserved={flow ? undefined : "prompt"}
    >
      <p className="hw-home-room__kicker">Weekly prompt</p>
      <h2 className="hw-home-room__prompt-title">{title}</h2>
      {body ? <span className="hw-home-room__prompt-rule hw-home-room__prompt-rule--title" aria-hidden="true" /> : null}
      {excerpt ? <p className="hw-home-room__prompt-detail hw-home-room__prompt-excerpt">{excerpt}</p> : null}
      {timeRule ? <span className="hw-home-room__prompt-rule hw-home-room__prompt-rule--time" aria-hidden="true" /> : null}
      {timeLeft ? <p className="hw-home-room__prompt-detail hw-home-room__prompt-time">{timeLeft}</p> : null}
      <a className="hw-home-room__prompt-link" href={href}>
        Write your response
      </a>
    </aside>
  );
}

function Coal({ index, on }: { index: number; on: boolean }) {
  const clipId = `hw-home-coal-clip-${index}`;
  const softId = `hw-home-coal-soft-${index}`;
  return (
    <svg className={`hw-home-room__coal${on ? " is-on" : ""}`} viewBox="0 0 64 56" aria-hidden="true">
      <defs>
        <clipPath id={clipId}>
          <path d={COAL_RIM} transform={COAL_CLIP} />
        </clipPath>
        <filter id={softId} x="-40%" y="-40%" width="180%" height="180%">
          <feGaussianBlur stdDeviation="3" />
        </filter>
      </defs>
      <path className="hw-home-room__coal-rim" d={COAL_RIM} />
      <g clipPath={`url(#${clipId})`}>
        <path className="hw-home-room__coal-body" d={COAL_RIM} />
        <g filter={`url(#${softId})`}>
          <path className="hw-home-room__coal-lo" d={COAL_LO} />
          <path className="hw-home-room__coal-hi" d={COAL_HI} />
          <path className="hw-home-room__coal-core" d={COAL_CORE} />
        </g>
      </g>
    </svg>
  );
}

function StreakCard({
  days,
  marks,
  label,
}: {
  days: number;
  marks: number[];
  label: string;
}) {
  return (
    <div className="hw-home-room__streak hw-home-room__glass" data-hw-reserved="streak">
      <div className="hw-home-room__streak-row">
        <p className="hw-home-room__streak-label">{label}</p>
        {days > 0 ? <p className="hw-home-room__kicker">This week</p> : null}
      </div>
      <div className="hw-home-room__coals" aria-hidden="true">
        {marks.map((mark, index) => (
          <Coal key={index} index={index} on={mark === 1} />
        ))}
      </div>
      {days > 0 ? <p className="hw-home-room__streak-cap">Light a coal tonight</p> : null}
    </div>
  );
}

function DeskPlaque({ book }: { book: ContinueDTO }) {
  return (
    <div className="hw-home-room__plaque hw-home-room__glass" data-hw-reserved="plaque">
      <div className="hw-home-room__plaque-copy">
        <p className="hw-home-room__kicker">On the desk</p>
        <h2 className="hw-home-room__plaque-title">{book.title}</h2>
        {book.last_chapter ? <p className="hw-home-room__plaque-chapter">{book.last_chapter}</p> : null}
      </div>
      <div className="hw-home-room__plaque-actions">
        <Button href={book.url || "#"} size="small">
          Continue
        </Button>
        <span
          className="hw-home-room__prog"
          role="progressbar"
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={Math.max(0, Math.min(100, book.progress))}
          aria-label="Reading progress"
        >
          <span style={{ width: `${Math.max(0, Math.min(100, book.progress))}%` }} />
        </span>
      </div>
    </div>
  );
}

export function HomeRoomHero({
  prompt,
  ritual,
  continueItems,
  continueOne,
}: HomeRoomHeroProps) {
  const phone = usePhone();
  const time = sceneTime();
  const greet = GREETING[time];
  const book = continueOnDesk(continueItems, continueOne);
  const days = ritual?.streak_days ?? 0;
  const marks = weekMarks(ritual, days);
  const streakLabel = days <= 0 ? "Light a coal tonight" : days === 1 ? "1-night streak" : `${days}-night streak`;
  const sub = book ? (phone ? greet.phone : greet.sub) : "The desk is clear.";

  const greetBlock = (
    <div className="hw-home-room__greet" data-hw-reserved="greet">
      <h1 className="hw-home-room__greet-title">{greet.title}</h1>
      <p className="hw-home-room__greet-sub">{sub}</p>
    </div>
  );

  const bookBlock = book ? <DeskBook book={book} /> : null;

  return (
    <section
      className={`hw-home-room${phone ? " hw-home-room--phone" : ""}`}
      data-hw-section="home.room-hero"
      data-hw-continue={book ? "1" : "0"}
      aria-label="Home"
    >
      <div className="hw-home-room__stage">
        <div className="hw-home-room__frame">
          {phone ? null : <RoomBleed />}
          <RoomScene scene={phone ? "home-phone" : "home"} />
        </div>
        <div className="hw-home-room__fade" aria-hidden="true" />
        <div className="hw-home-room__layer">
            {greetBlock}
            {bookBlock}
            {phone ? null : <PromptNote prompt={prompt} />}
            <StreakCard days={days} marks={marks} label={streakLabel} />
            {phone || !book ? null : <DeskPlaque book={book} />}
            {phone ? null : (
              <button type="button" className="hw-home-room__shelves" onClick={scrollToShelves}>
                <span className="hw-home-room__shelves-mark" aria-hidden="true" />
                The shelves
              </button>
            )}
        </div>
      </div>
      {phone && book ? <DeskPlaque book={book} /> : null}
      {phone ? <PromptNote prompt={prompt} flow /> : null}
    </section>
  );
}

bindHomeRoomHero(HomeRoomHero);
