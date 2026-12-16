import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import "../../shared/h3/desk-kit.css";
import "./story-manager.css";
import { DeskLayout } from "./DeskLayout";
import { DeskProvider } from "./deskStore";
import type { StoryManagerPayload } from "./types";

type StoryManagerAppProps = {
  boot: StoryManagerBoot;
  initial: StoryManagerPayload;
};

export function StoryManagerApp({ boot, initial }: StoryManagerAppProps) {
  return (
    <DeskProvider boot={boot} initial={initial}>
      <DeskLayout />
    </DeskProvider>
  );
}
