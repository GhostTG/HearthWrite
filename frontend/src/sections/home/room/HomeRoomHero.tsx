import type { MouseEvent } from "react";
import { Button } from "../../../primitives/Button";
import { hwBootUrl } from "../../../lib/siteHref";
import { usePhone } from "../../../phone";
import { deriveBookPresentation } from "../../../visual/deriveBookPresentation";
import { StoryCover } from "../../../visual/StoryCover";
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
  const detail = prompt.has_active
    ? prompt.time_remaining?.trim() || prompt.excerpt?.trim() || ""
    : "A new Weekly Prompt will appear here soon.";
  const href = prompt.url || hwBootUrl("arenaUrl", "/writing-arena/");
  return (
    <aside
      className={`hw-home-room__prompt${flow ? " hw-home-room__prompt--flow" : ""}`}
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
          <span key={index} className={`hw-home-room__coal${mark ? " is-on" : ""}`} />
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

  const bookBlock = book ? (
    <div className="hw-home-room__book">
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
  ) : null;

  return (
    <section
      className={`hw-home-room${phone ? " hw-home-room--phone" : ""}`}
      data-hw-section="home.room-hero"
      data-hw-continue={book ? "1" : "0"}
      aria-label="Home"
    >
      <div className="hw-home-room__stage">
        <div className="hw-home-room__frame">
          <RoomScene scene={phone ? "home-phone" : "home"} />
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
        <div className="hw-home-room__fade" aria-hidden="true" />
      </div>
      {phone && book ? <DeskPlaque book={book} /> : null}
      {phone ? <PromptNote prompt={prompt} flow /> : null}
    </section>
  );
}

bindHomeRoomHero(HomeRoomHero);
