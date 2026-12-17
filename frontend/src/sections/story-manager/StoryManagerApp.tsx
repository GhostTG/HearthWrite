import { Component, type ReactNode } from "react";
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

class DeskBoundary extends Component<{ url: string; children: ReactNode }, { err: Error | null }> {
  state: { err: Error | null } = { err: null };
  static getDerivedStateFromError(err: Error) { return { err }; }
  componentDidCatch(err: Error) { console.error(err); }
  render() {
    if (!this.state.err) return this.props.children;
    return (
      <div className="hw-sm-boot-state" role="alert">
        <p className="hw-sm-boot-state__title">Could not open Story Editor.</p>
        <div className="hw-sm-boot-state__actions">
          <button type="button" className="hw-sm-btn" onClick={() => window.location.reload()}>Reload</button>
          {this.props.url ? <a className="hw-sm-btn" href={this.props.url}>Back to Studio</a> : null}
        </div>
      </div>
    );
  }
}

export function StoryManagerApp({ boot, initial }: StoryManagerAppProps) {
  return (
    <DeskBoundary url={boot.manageUrl || initial.exits?.manage || "/studio/"}>
      <DeskProvider boot={boot} initial={initial}>
        <DeskLayout />
      </DeskProvider>
    </DeskBoundary>
  );
}
