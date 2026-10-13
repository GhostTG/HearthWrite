import type { CSSProperties } from "react";
import { Button } from "../../../primitives/Button";
import { hwBootUrl } from "../../../lib/siteHref";
import { usePhone } from "../../../phone";
import { deriveBookPresentation } from "../../../visual/deriveBookPresentation";
import { StoryCover } from "../../../visual/StoryCover";
import type { ContinueDTO, PromptDTO, ReadingRitualDTO } from "../../../types/home";
import { bindHomeRoomHero, type HomeRoomHeroProps } from "./homeRoomRegistry";
import "./home-room.css";

const { RoomScene } = await import("../../../visual/room/RoomScene");

type Box = { w: number; h: number };
type Rect = { x: number; y: number; w: number; h: number };

/** Manifest `reserved` for scene-home (1440×900), plus the mockup desk book. */
const DESK: Box = { w: 1440, h: 900 };
const DESK_RECT = {
  greet: { x: 62, y: 116, w: 470, h: 150 },
  prompt: { x: 898, y: 118, w: 232, h: 220 },
  plaque: { x: 508, y: 700, w: 580, h: 134 },
  streak: { x: 62, y: 778, w: 330, h: 100 },
  book: { x: 566, y: 394, w: 158, h: 246 },
} as const;

/** Manifest `reserved` for scene-home-phone (390×844). No prompt rect. */
const PHONE: Box = { w: 390, h: 844 };
const PHONE_RECT = {
  greet: { x: 22, y: 92, w: 300, h: 120 },
  streak: { x: 22, y: 222, w: 250, h: 90 },
  plaque: { x: 14, y: 690, w: 362, h: 118 },
  book: { x: 44, y: 300, w: 112, h: 174 },
} as const;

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

function slotStyle(rect: Rect, box: Box): CSSProperties {
  return {
    left: `${(rect.x / box.w) * 100}%`,
    top: `${(rect.y / box.h) * 100}%`,
    width: `${(rect.w / box.w) * 100}%`,
    height: `${(rect.h / box.h) * 100}%`,
  };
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

function PromptNote({
  prompt,
  style,
  flow = false,
}: {
  prompt: PromptDTO;
  style?: CSSProperties;
  flow?: boolean;
}) {
  const title = prompt.has_active && prompt.title?.trim() ? prompt.title.trim() : "This week's invitation";
  const detail = prompt.has_active
    ? prompt.time_remaining?.trim() || prompt.excerpt?.trim() || ""
    : "A new Weekly Prompt will appear here soon.";
  const href = prompt.url || hwBootUrl("arenaUrl", "/writing-arena/");
  return (
    <aside
      className={`hw-home-room__prompt${flow ? " hw-home-room__prompt--flow" : ""}`}
      style={style}
      aria-label="Weekly prompt"
      data-hw-reserved={flow ? undefined : "prompt"}
    >
      <p className="hw-home-room__kicker">Weekly prompt</p>
      <h2 className="hw-home-room__prompt-title">{title}</h2>
      {detail ? <p className="hw-home-room__prompt-detail">{detail}</p> : null}
      <a className="hw-home-room__prompt-link" href={href}>
        Write your response
      </a>
    </aside>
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
  const box = phone ? PHONE : DESK;
  const rect = phone ? PHONE_RECT : DESK_RECT;
  const streakLabel = days <= 0 ? "Light a coal tonight" : days === 1 ? "1-night streak" : `${days}-night streak`;
  const sub = book ? (phone ? greet.phone : greet.sub) : "The desk is clear.";

  return (
    <section
      className={`hw-home-room${phone ? " hw-home-room--phone" : ""}`}
      data-hw-section="home.room-hero"
      data-hw-continue={book ? "1" : "0"}
      aria-label="Home"
    >
      <div className="hw-home-room__stage">
        <RoomScene scene={phone ? "home-phone" : "home"} />
        <div className="hw-home-room__layer">
          <div className="hw-home-room__greet" style={slotStyle(rect.greet, box)} data-hw-reserved="greet">
            <h1 className="hw-home-room__greet-title">{greet.title}</h1>
            <p className="hw-home-room__greet-sub">{sub}</p>
          </div>

          {book ? (
            <div className="hw-home-room__book" style={slotStyle(rect.book, box)}>
              <StoryCover
                href={book.url || "#"}
                title={book.title}
                cover={book.cover}
                presentation={deriveBookPresentation({
                  id: book.id ?? 0,
                  title: book.title,
                  dye: "var(--hw-room-wood)",
                })}
              />
            </div>
          ) : null}

          {book ? (
            <div
              className="hw-home-room__plaque hw-home-room__glass"
              style={slotStyle(rect.plaque, box)}
              data-hw-reserved="plaque"
            >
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
          ) : null}

          <div
            className="hw-home-room__streak hw-home-room__glass"
            style={slotStyle(rect.streak, box)}
            data-hw-reserved="streak"
          >
            <div className="hw-home-room__streak-row">
              <p className="hw-home-room__streak-label">{streakLabel}</p>
              {days > 0 ? <p className="hw-home-room__kicker">This week</p> : null}
            </div>
            <div className="hw-home-room__coals" aria-hidden="true">
              {marks.map((mark, index) => (
                <span key={index} className={`hw-home-room__coal${mark ? " is-on" : ""}`} />
              ))}
            </div>
            {days > 0 ? <p className="hw-home-room__streak-cap">Light a coal tonight</p> : null}
          </div>

          {phone ? null : <PromptNote prompt={prompt} style={slotStyle(DESK_RECT.prompt, DESK)} />}
        </div>
        <div className="hw-home-room__fade" aria-hidden="true" />
      </div>
      {phone ? <PromptNote prompt={prompt} flow /> : null}
    </section>
  );
}

bindHomeRoomHero(HomeRoomHero);
