import { useEffect, type CSSProperties } from "react";
import { Stage } from "../../primitives/Stage";
import { CoverflowHero } from "./CoverflowHero";
import { ContinueSection } from "./ContinueSection";
import { WeeklyPromptPanel } from "./WeeklyPromptPanel";
import { ReadingStreakSection } from "./ReadingStreakSection";
import { LatestUpdates } from "./LatestUpdates";
import { GenreExplorer } from "./GenreExplorer";
import { CommunityCta } from "./CommunityCta";
import { StorySpineShelf } from "./StorySpineShelf";
import { fillHomeCardSlots } from "../../lib/fillHomeCardSlots";
import { getWpBootstrap } from "../../islands/home/bootstrap";
import type { HomePayload } from "../../types/home";
import paperGrain from "../../assets/textures/paper-grain.webp";
import "./home-app.css";

type HomeAppProps = {
  payload: HomePayload;
};

export function HomeApp({ payload }: HomeAppProps) {
  const view = fillHomeCardSlots(payload);
  const boot = getWpBootstrap();
  const grainStyle = {
    "--hw-paper-grain-url": `url("${paperGrain}")`,
  } as CSSProperties;

  useEffect(() => {
    const root = document.getElementById("hw-home-root");
    if (root) {
      root.style.setProperty("--hw-paper-grain-url", `url("${paperGrain}")`);
    }
  }, []);

  return (
    <div
      className="hw-home-app hw-home-app--coverflow hw-atmosphere-canvas hw-stage--ad-aware"
      data-hw-homepage="react"
      style={grainStyle}
    >
      <Stage density="wide" adAware pad={false} className="hw-home-app__stage">
        <div className="hw-home-first-view">
          <div className="hw-home-first-view__hero">
            <CoverflowHero slides={view.hero_slides ?? []} />
          </div>
          <ReadingStreakSection ritual={view.reading_ritual} />
          <div className="hw-home-first-view__mid">
            <ContinueSection
              item={view.continue}
              items={view.continue_items ?? []}
              ritual={view.reading_ritual}
            />
            <WeeklyPromptPanel prompt={view.prompt} />
          </div>
        </div>

        <div className="hw-home-below">
          <GenreExplorer genres={view.genres ?? []} />
          <LatestUpdates latest={view.latest} followed={view.followed_updates} />
        </div>

        <StorySpineShelf
          restSpine={String(boot.restSpine || `${boot.restHome.replace(/\/?$/, "")}/spine`)}
          restNonce={boot.restNonce}
        />

        <CommunityCta cta={view.cta} />
      </Stage>
    </div>
  );
}
