import weeklyPromptArt from "../../assets/promo/weekly-prompt-still-life.webp";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { PromptDTO } from "../../types/home";
import "./weekly-prompt-promo.css";

type WeeklyPromptPromoProps = {
  prompt: PromptDTO;
};

export function WeeklyPromptPromo({ prompt }: WeeklyPromptPromoProps) {
  if (!prompt) return null;

  const pastUrl = prompt.past_url || "/writing-arena/?hw_arena_view=leaderboard&hw_arena_lb=alltime";
  const timeLabel = prompt.time_remaining || "Open now";
  const writersLabel =
    prompt.participants > 0
      ? `${prompt.participants.toLocaleString()} writers joined`
      : "Be the first to write";

  return (
    <section data-hw-section="home.prompt">
      <Surface tone="hearth" className="hw-weekly-prompt-promo">
        <div className="hw-weekly-prompt-promo__layout">
          <div className="hw-weekly-prompt-promo__art" aria-hidden="true">
            <img src={weeklyPromptArt} alt="" className="hw-weekly-prompt-promo__art-img" />
          </div>

          <div className="hw-weekly-prompt-promo__copy">
            <Text variant="label" as="p" className="hw-weekly-prompt-promo__eyebrow">
              Weekly Writing Prompt
            </Text>
            <Text variant="title" as="h2" className="hw-weekly-prompt-promo__title">
              {prompt.title || "This week’s invitation"}
            </Text>
            <div className="hw-weekly-prompt-promo__meta">
              <span className="hw-weekly-prompt-promo__meta-item">
                <Icon name="clock" />
                {timeLabel}
              </span>
              <span className="hw-weekly-prompt-promo__meta-item">
                <Icon name="people" />
                {writersLabel}
              </span>
            </div>
          </div>

          <div className="hw-weekly-prompt-promo__actions">
            <Button href={prompt.url} variant="primary" size="lg" className="hw-weekly-prompt-promo__cta">
              Start Writing
            </Button>
            <a className="hw-weekly-prompt-promo__past" href={pastUrl}>
              View past prompts
              <span aria-hidden="true"> →</span>
            </a>
          </div>
        </div>
      </Surface>
    </section>
  );
}
